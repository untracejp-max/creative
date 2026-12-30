<?php
declare(strict_types=1);

namespace Aio;

/** seed/*.json を DB に取り込む。何度流しても同じ結果(upsert)。更新はjsonを差し替えて再実行するだけ。 */
final class Seeder
{
    public function __construct(private readonly \PDO $pdo, private readonly string $seedDir)
    {
    }

    /** @param array<string,array{label:string,model:string}> $engines */
    public function run(string $tenantId, string $tenantName, int $budgetYen, array $engines): void
    {
        $st = $this->pdo->prepare("SELECT JSON_VALUE(settings, ?) FROM tenants WHERE id=?");
        $st->execute(['$.' . Settings::EDITED, $tenantId]);
        if ((int)$st->fetchColumn() === 1) {
            throw new \RuntimeException('設定が画面から編集されているため、seedは取り込みません(編集した内容が消えるため)');
        }
        $this->pdo->beginTransaction();
        try {
            $this->tenant($tenantId, $tenantName, $budgetYen);
            $this->stores($tenantId);
            $this->questions($tenantId, 'measure_questions.json', 'measure');
            $this->questions($tenantId, 'check_questions.json', 'check');
            $this->facts($tenantId);
            $this->ownUrlRules($tenantId);
            $this->competitors($tenantId);
            foreach ($engines as $id => $e) {
                $this->pdo->prepare('INSERT INTO engines (id,label,model) VALUES (?,?,?) ON DUPLICATE KEY UPDATE label=VALUES(label), model=VALUES(model)')
                    ->execute([$id, $e['label'], $e['model']]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    private function json(string $file): array
    {
        $path = $this->seedDir . '/' . $file;
        if (!is_file($path)) {
            return [];
        }
        return json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    private function tenant(string $id, string $name, int $budget): void
    {
        $this->pdo->prepare('INSERT INTO tenants (id,name,monthly_budget_yen) VALUES (?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name), monthly_budget_yen=VALUES(monthly_budget_yen)')
            ->execute([$id, $name, $budget]);
    }

    private function stores(string $t): void
    {
        $s = $this->json('stores.json');
        $st = $this->pdo->prepare('INSERT INTO stores (tenant_id,name,kana_json,city,kind) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE kana_json=VALUES(kana_json), city=VALUES(city), kind=VALUES(kind)');
        foreach ($s['direct'] ?? [] as $d) {
            $st->execute([$t, $d['name'], json_encode($d['kana'] ?? [], JSON_UNESCAPED_UNICODE), $d['city'] ?? null, 'direct']);
        }
        foreach ($s['fc_excluded'] ?? [] as $name) {
            $st->execute([$t, $name, '[]', null, 'fc']);
        }
    }

    private function questions(string $t, string $file, string $kind): void
    {
        $q = $this->json($file);
        if ($q === []) {
            return;
        }
        $version = (string)($q['version'] ?? 'v1');
        $this->pdo->prepare('INSERT INTO question_sets (tenant_id,version,kind,status) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE status=status')
            ->execute([$t, $version, $kind, 'draft']);
        $setId = (int)$this->pdo->query(sprintf("SELECT id FROM question_sets WHERE tenant_id=%s AND version=%s AND kind=%s",
            $this->pdo->quote($t), $this->pdo->quote($version), $this->pdo->quote($kind)))->fetchColumn();
        $st = $this->pdo->prepare('INSERT INTO questions (set_id,code,qtype,area,topic,text,store_name,fact_codes_json) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE qtype=VALUES(qtype), area=VALUES(area), topic=VALUES(topic), text=VALUES(text), store_name=VALUES(store_name), fact_codes_json=VALUES(fact_codes_json)');
        foreach ($q['questions'] as $x) {
            $st->execute([$setId, $x['id'], $x['type'] ?? null, $x['area'] ?? null, $x['topic'] ?? null, $x['text'],
                $x['store'] ?? null, isset($x['facts']) ? json_encode($x['facts']) : null]);
        }
    }

    private function facts(string $t): void
    {
        $f = $this->json('facts.json');
        $st = $this->pdo->prepare('INSERT INTO facts (tenant_id,code,grp,topic,value,provisional,source_url,checked_on,confirmed) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE grp=VALUES(grp), topic=VALUES(topic), value=VALUES(value), provisional=VALUES(provisional), source_url=VALUES(source_url), checked_on=VALUES(checked_on), confirmed=VALUES(confirmed)');
        foreach ($f['facts'] ?? [] as $x) {
            $st->execute([$t, $x['id'], $x['group'] ?? null, $x['topic'] ?? null, $x['value'], (int)($x['provisional'] ?? 0),
                $x['source'] ?? null, $x['checked'] ?? null, (int)($x['confirmed'] ?? 0)]);
        }
    }

    /** 台帳jsonを3列(種類・媒体・パターン)で読み込む。全置換(差し替えて再取り込み)。 */
    private function ownUrlRules(string $t): void
    {
        $l = $this->json('own_urls.json');
        if ($l === []) {
            return;
        }
        $this->pdo->prepare('DELETE FROM own_url_rules WHERE tenant_id=?')->execute([$t]);
        $st = $this->pdo->prepare('INSERT INTO own_url_rules (tenant_id,kind,media,pattern,extra_json,note) VALUES (?,?,?,?,?,?)');
        $put = static function (string $kind, ?string $media, string $pattern, array $extra, ?string $note) use ($st, $t): void {
            $st->execute([$t, $kind, $media, $pattern, $extra === [] ? null : json_encode($extra, JSON_UNESCAPED_UNICODE), $note]);
        };
        foreach ($l['own_prefix'] ?? [] as $p) {
            $put('prefix', $p['media'], $p['match'], array_intersect_key($p, array_flip(['shop_ids', 'regex_tail'])), $p['note'] ?? null);
        }
        foreach ($l['own_sns'] ?? [] as $s) {
            $put('prefix', '自社SNS', $s, [], null);
        }
        foreach ($l['own_exact'] ?? [] as $media => $urls) {
            foreach ($urls as $u) {
                $put('exact', $media, $u, [], null);
            }
        }
        foreach ($l['reprint'] ?? [] as $r) {
            $put('reprint', $r['media'], $r['match'], [], null);
            if (!empty($r['punycode'])) {
                $put('reprint', $r['media'], $r['punycode'], [], null);
            }
        }
        foreach ($l['exclude_list_pages'] ?? [] as $e) {
            $put('exclude', null, $e, [], null);
        }
        foreach ($l['fc'] ?? [] as $f) {
            $put('fc', null, $f, [], null);
        }
    }

    private function competitors(string $t): void
    {
        $c = $this->json('competitors.json');   // 競合4社は未確定。ファイルが置かれたら取り込む
        $st = $this->pdo->prepare('INSERT INTO competitors (tenant_id,name,aliases_json) VALUES (?,?,?) ON DUPLICATE KEY UPDATE aliases_json=VALUES(aliases_json)');
        foreach ($c['competitors'] ?? [] as $x) {
            $st->execute([$t, $x['name'], json_encode($x['aliases'] ?? [], JSON_UNESCAPED_UNICODE)]);
        }
    }

    /** DBの台帳行から UrlClassifier 用の台帳配列を組み立てる(seedのjsonと同じ形)。 */
    public static function ledgerFromDb(\PDO $pdo, string $tenantId): array
    {
        $st = $pdo->prepare('SELECT kind,media,pattern,extra_json FROM own_url_rules WHERE tenant_id=? ORDER BY id');
        $st->execute([$tenantId]);
        $l = ['own_prefix' => [], 'own_exact' => [], 'reprint' => [], 'exclude_list_pages' => [], 'fc' => []];
        foreach ($st->fetchAll() as $r) {
            $extra = $r['extra_json'] ? json_decode($r['extra_json'], true) : [];
            switch ($r['kind']) {
                case 'prefix':
                    $l['own_prefix'][] = ['media' => $r['media'], 'match' => $r['pattern']] + $extra;
                    break;
                case 'exact':
                    $l['own_exact'][$r['media']][] = $r['pattern'];
                    break;
                case 'reprint':
                    $l['reprint'][] = ['media' => $r['media'], 'match' => $r['pattern']];
                    break;
                case 'exclude':
                    $l['exclude_list_pages'][] = $r['pattern'];
                    break;
                case 'fc':
                    $l['fc'][] = $r['pattern'];
                    break;
            }
        }
        return $l;
    }
}
