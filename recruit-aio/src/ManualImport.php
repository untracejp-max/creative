<?php
declare(strict_types=1);

namespace Aio;

/**
 * 人が各AIのアプリで聞いた回答(手動計測)を、テストの印を付けて取り込む。まとめて消せる。
 * 印: runs.note が MARK で始まる / answers.model_version が MODEL / judgements.method が manual。
 * 自動計測のある月には入れない。入れた月は run が done になるので、消すまで自動計測はその月を測らない。
 */
final class ManualImport
{
    public const MARK = 'TEST:manual';
    public const MODEL = 'manual-test';
    private const APPEARANCES = ['recommended', 'mentioned', 'cautioned', 'absent'];

    public function __construct(private readonly \PDO $pdo, private readonly string $tenantId)
    {
    }

    /**
     * 同じ月のテストデータは入れ替える(何度流しても同じ結果)。
     * @param array<string,mixed> $data {month, note, engines:{id:label}, answers:[{engine,question,text,body,fetched_on,urls,appearance,competitors,facts}]}
     * @return int 取り込んだ回答の数
     */
    public function import(array $data): int
    {
        $month = self::month((string)($data['month'] ?? ''));
        $answers = $data['answers'] ?? [];
        if (!is_array($answers) || $answers === []) {
            throw new \InvalidArgumentException('回答がありません');
        }
        $name = (string)$this->value('SELECT name FROM tenants WHERE id=?', [$this->tenantId]);
        $urls = new UrlClassifier(Seeder::ledgerFromDb($this->pdo, $this->tenantId));

        $this->pdo->beginTransaction();
        try {
            $this->deleteMonth($month);
            foreach ($data['engines'] ?? [] as $id => $label) {
                $this->pdo->prepare('INSERT IGNORE INTO engines (id,label,model) VALUES (?,?,?)')->execute([$id, $label, self::MODEL]);
            }
            $this->pdo->prepare("INSERT INTO runs (tenant_id,run_month,kind,status,finished_at,note) VALUES (?,?,'measure','done',NOW(),?)")
                ->execute([$this->tenantId, $month, mb_substr(self::MARK . ' ' . ($data['note'] ?? ''), 0, 255)]);
            $runId = (int)$this->pdo->lastInsertId();
            $records = [];
            $verdicts = [];
            foreach ($answers as $a) {
                $records[] = $this->saveAnswer($runId, $a, $name, $urls);
                $verdicts = array_merge($verdicts, array_column($a['facts'] ?? [], 'verdict'));
            }
            $this->saveMetrics($month, $records, $verdicts);
            $this->audit('manual_import ' . $month);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return count($answers);
    }

    /** その月のテストデータだけを消す。自動計測の月なら止まる。 @return int 消した回答の数 */
    public function remove(string $month): int
    {
        $month = self::month($month);
        $this->pdo->beginTransaction();
        try {
            $deleted = $this->deleteMonth($month);
            $this->pdo->prepare('DELETE e FROM engines e LEFT JOIN answers a ON a.engine_id=e.id WHERE e.model=? AND a.id IS NULL')->execute([self::MODEL]);
            $this->audit('manual_remove ' . $month);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return $deleted;
    }

    private function deleteMonth(string $month): int
    {
        $st = $this->pdo->prepare("SELECT id, note FROM runs WHERE tenant_id=? AND run_month=? AND kind='measure'");
        $st->execute([$this->tenantId, $month]);
        $run = $st->fetch();
        if ($run === false) {
            return 0;
        }
        if (!str_starts_with((string)$run['note'], self::MARK)) {
            throw new \RuntimeException("{$month} には自動計測の結果があるため、手動のデータは扱いません");
        }
        foreach (['fact_checks', 'judgements', 'citations'] as $table) {
            $this->pdo->prepare("DELETE t FROM {$table} t JOIN answers a ON a.id=t.answer_id WHERE a.run_id=?")->execute([$run['id']]);
        }
        $del = $this->pdo->prepare('DELETE FROM answers WHERE run_id=?');
        $del->execute([$run['id']]);
        $this->pdo->prepare('DELETE FROM runs WHERE id=?')->execute([$run['id']]);
        $this->pdo->prepare('DELETE FROM metrics_monthly WHERE tenant_id=? AND run_month=?')->execute([$this->tenantId, $month]);
        return $del->rowCount();
    }

    /**
     * @param array<string,mixed> $a
     * @return array<string,mixed> Metrics::compute に渡す記録(引用元の有無 cited を足したもの)
     */
    private function saveAnswer(int $runId, array $a, string $tenantName, UrlClassifier $urls): array
    {
        $questionId = $this->questionId((string)$a['question'], (string)$a['text']);
        $own = self::appearance((string)$a['appearance']);
        $this->pdo->prepare('INSERT INTO answers (run_id,question_id,engine_id,attempt,body,model_version,raw_json,fetched_at) VALUES (?,?,?,1,?,?,?,?)')
            ->execute([$runId, $questionId, $a['engine'], $a['body'], self::MODEL, '{"test":true,"source":"manual"}', $a['fetched_on'] . ' 00:00:00']);
        $answerId = (int)$this->pdo->lastInsertId();

        $citations = [];
        $insertUrl = $this->pdo->prepare('INSERT INTO citations (answer_id,url,domain,verdict,media) VALUES (?,?,?,?,?)');
        foreach ($a['urls'] ?? [] as $url) {
            $c = $urls->classify($url);
            $insertUrl->execute([$answerId, $url, parse_url($url, PHP_URL_HOST) ?: null, $c['verdict'], $c['media']]);
            $citations[] = ['verdict' => $c['verdict'], 'media' => $c['media']];
        }
        $competitors = [];
        $insertJudge = $this->pdo->prepare("INSERT INTO judgements (answer_id,subject_kind,subject_name,appearance,reason,method) VALUES (?,?,?,?,?,'manual')");
        $insertJudge->execute([$answerId, 'own', $tenantName, $own, $own === 'absent' ? '名前が出ていない' : '']);
        foreach ($a['competitors'] ?? [] as $c) {
            $competitors[$c['name']] = self::appearance((string)$c['appearance']);
            $insertJudge->execute([$answerId, 'competitor', $c['name'], $competitors[$c['name']], '']);
        }
        foreach ($a['facts'] ?? [] as $f) {
            $factId = $this->value('SELECT id FROM facts WHERE tenant_id=? AND code=?', [$this->tenantId, $f['code']]);
            $this->pdo->prepare('INSERT INTO fact_checks (answer_id,fact_id,verdict,reason) VALUES (?,?,?,?)')
                ->execute([$answerId, $factId, $f['verdict'], $f['reason'] ?? null]);
        }
        return ['engine' => $a['engine'], 'own' => $own !== 'absent', 'ambiguous' => false, 'appearance' => $own,
            'citations' => $citations, 'competitors' => $competitors];
    }

    /**
     * 自社引用率は、画面の説明と同じ「名前が出て引用元も示された回答のうち、自社のページがあった割合」で数える。
     * 手動計測は出典を人が全部見ており、台帳にないURLは「自社ではない」と確かめてあるため、不明も分母に入れる。
     * @param list<array<string,mixed>> $records
     * @param list<string> $verdicts
     */
    private function saveMetrics(string $month, array $records, array $verdicts): void
    {
        $rows = array_filter(Metrics::compute($records), static fn (array $m) => !($m['metric'] === 'citation' && in_array($m['dimension'], ['total', 'engine'], true)));
        $groups = ['total' => ['' => $records], 'engine' => []];
        foreach ($records as $r) {
            $groups['engine'][$r['engine']][] = $r;
        }
        foreach ($groups as $dimension => $byKey) {
            foreach ($byKey as $key => $rs) {
                $cited = array_filter($rs, static fn (array $r) => $r['own'] && $r['citations'] !== []);
                $hit = array_filter($cited, static fn (array $r) => in_array(UrlClassifier::OWN, array_column($r['citations'], 'verdict'), true));
                $rows[] = ['metric' => 'citation', 'dimension' => $dimension, 'dim_key' => (string)$key, 'numerator' => count($hit), 'denominator' => count($cited)];
            }
        }
        if ($verdicts !== []) {
            $rows[] = Metrics::factMatch($verdicts);
        }
        $ins = $this->pdo->prepare('INSERT INTO metrics_monthly (tenant_id,run_month,metric,dimension,dim_key,numerator,denominator) VALUES (?,?,?,?,?,?,?)');
        foreach ($rows as $m) {
            $ins->execute([$this->tenantId, $month, $m['metric'], $m['dimension'], $m['dim_key'], $m['numerator'], $m['denominator']]);
        }
    }

    private function questionId(string $code, string $text): int
    {
        $st = $this->pdo->prepare("SELECT q.id, q.text FROM questions q JOIN question_sets s ON s.id=q.set_id WHERE s.tenant_id=? AND s.kind='measure' AND q.code=? ORDER BY s.version DESC LIMIT 1");
        $st->execute([$this->tenantId, $code]);
        $q = $st->fetch();
        if ($q === false || $q['text'] !== $text) {
            throw new \RuntimeException("質問 {$code} が登録済みの文と一致しません");
        }
        return (int)$q['id'];
    }

    private static function appearance(string $v): string
    {
        return in_array($v, self::APPEARANCES, true) ? $v : throw new \InvalidArgumentException("出方の値が不正です: {$v}");
    }

    private static function month(string $m): string
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) === 1 ? $m : throw new \InvalidArgumentException('月は YYYY-MM で指定してください');
    }

    /** @param list<mixed> $params */
    private function value(string $sql, array $params): mixed
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $v = $st->fetchColumn();
        return $v !== false ? $v : throw new \RuntimeException('登録が見つかりません: ' . implode(',', array_map('strval', $params)));
    }

    private function audit(string $action): void
    {
        $this->pdo->prepare('INSERT INTO audit_log (tenant_id,actor,action) VALUES (?,?,?)')->execute([$this->tenantId, 'manual-import', $action]);
    }
}
