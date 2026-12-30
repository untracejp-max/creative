<?php
declare(strict_types=1);

namespace Aio;

/**
 * 設定(プロンプト・店舗・競合・地域・自社URL・採用の事実)の一覧・追加・編集。
 * 過去の計測結果は変えない。プロンプトの文を変えたら新しい番号にし、店舗と競合は消さずに「使わない」にする。
 */
final class Settings
{
    /** 画面から編集したあとは、seed の取り込みで上書きしない(tenants.settings の印) */
    public const EDITED = 'edited_in_app';
    public const QUESTION_TYPES = [
        '美容学生', '高校生', '中途スタイリスト', '中途アシスタント', 'アイリスト', 'パート', 'ブランク', '業務委託', 'フリーランス', '共通',
    ];
    private const PRIVATE_FACTS = "'F37'"; // 担当者が公開を望んでいない情報。画面にもチャットにも出さない
    public const FACT_GROUPS = ['共通', '新卒', '中途', 'パート', '業務委託', 'アイリスト', '定着'];
    public const URL_KINDS = ['prefix' => '自社', 'exact' => '自社(完全一致)', 'reprint' => '転載(数えない)', 'exclude' => '一覧ページ(数えない)', 'fc' => 'FC店(数えない)'];
    public const REGION_TARGETS = ['salon' => '美容室', 'eye' => 'まつエク'];
    private const REGION_RIVALS_MAX = 3;
    private const SECTIONS = ['questions', 'stores', 'competitors', 'regions', 'urls', 'facts'];
    private const FIELDS = [
        'questions' => ['text', 'qtype', 'area', 'candidate'], 'stores' => ['name', 'city', 'kana'], 'competitors' => ['name', 'aliases', 'sites'],
        'regions' => ['name', 'cities', 'target', 'rivals'], 'urls' => ['kind', 'media', 'pattern'], 'facts' => ['grp', 'topic', 'value', 'use_in_chat'],
    ];
    private const NEW_CODE = 'U'; // 画面から足したプロンプトの番号(U1, U2, …)
    private const LIST_MAX = 20;

    public function __construct(private readonly \PDO $pdo, private readonly string $tenantId, private readonly ?string $today = null)
    {
    }

    /**
     * @param array<string,mixed> $body
     * @return array<string,mixed>|null null は「見つからない」
     */
    public function handle(string $method, string $path, array $body, string $actor): ?array
    {
        if ($method === 'GET') {
            return $path === '/settings' ? $this->all() : null;
        }
        if (preg_match('#^/settings/(review|' . implode('|', TenantProfile::SECTIONS) . ')$#', $path, $m) === 1) {
            return $this->saveSingle($m[1], $body, $actor);
        }
        if (preg_match('#^/settings/([a-z]+)(?:/(\d{1,9})(?:/(stop|restore|delete))?)?$#', $path, $m) !== 1 || !in_array($m[1], self::SECTIONS, true)) {
            return null;
        }
        $id = isset($m[2]) ? (int)$m[2] : null;
        $this->pdo->beginTransaction();
        try {
            $current = $id === null ? null : $this->find($m[1], $id);
            $done = $id !== null && $current === null ? null : $this->change($m[1], $m[3] ?? 'save', $current, $body);
            if ($done === null) {
                $this->pdo->rollBack();
                return null;
            }
            $this->record($actor, $m[1] . '_' . ($m[3] ?? ($id === null ? 'create' : 'update')), ['id' => $id ?? $done['id'], 'before' => $current, 'after' => $body]);
            $this->pdo->commit();
            return $done;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * 一覧ではない設定(プロンプトの固定、グループ情報・採用目標・募集の状況)を保存する。
     * @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    private function saveSingle(string $section, array $body, string $actor): array
    {
        $this->pdo->beginTransaction();
        try {
            $done = $section === 'review' ? $this->fixQuestions($body) : (new TenantProfile($this->pdo, $this->tenantId))->save($section, $body);
            $this->record($actor, $section, ['before' => $done['before'], 'after' => $body]);
            $this->pdo->commit();
            return ['id' => $done['id']];
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** 「画面から編集した」印をつけ、変更の前後を残す。 @param array<string,mixed> $detail */
    private function record(string $actor, string $action, array $detail): void
    {
        $this->run("UPDATE tenants SET settings=JSON_SET(COALESCE(settings,'{}'), ?, TRUE) WHERE id=?", ['$.' . self::EDITED, $this->tenantId]);
        $this->run('INSERT INTO audit_log (tenant_id,actor,action,detail) VALUES (?,?,?,?)', [$this->tenantId, $actor, 'settings_' . $action, json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
    }

    /**
     * @param array<string,mixed>|null $current
     * @param array<string,mixed> $body
     * @return array<string,mixed>|null
     */
    private function change(string $section, string $action, ?array $current, array $body): ?array
    {
        if ($action === 'delete') {
            return match ($section) {
                'urls' => $this->delete('own_url_rules', (int)$current['id']),
                'regions' => $this->delete('regions', (int)$current['id']),
                'questions' => (bool)$current['candidate'] ? $this->deleteCandidate((int)$current['id']) : null,
                default => null,
            };
        }
        if ($action !== 'save') {
            return in_array($section, ['questions', 'stores', 'competitors'], true) ? $this->setActive($section, (int)$current['id'], $action === 'restore') : null;
        }
        if (array_diff(array_keys($body), self::FIELDS[$section]) !== []) {
            throw new \InvalidArgumentException('登録できない項目が含まれています');
        }
        return match ($section) {
            'questions' => $this->saveQuestion($body, $current),
            'stores' => $this->saveStore($body, $current),
            'competitors' => $this->saveCompetitor($body, $current),
            'regions' => $this->saveRegion($body, $current),
            'urls' => $this->saveUrl($body, $current),
            'facts' => $this->saveFact($body, $current),
        };
    }

    /** @return array<string,mixed> */
    private function all(): array
    {
        $rows = fn (string $sql): array => $this->rows($sql, [$this->tenantId]);
        $list = static fn (?string $json): array => $json ? (json_decode($json, true) ?: []) : [];
        return [
            'questions' => array_map(static fn (array $r): array => ['active' => (bool)$r['active'], 'candidate' => (bool)$r['candidate'], 'answered' => (bool)$r['answered']] + $r, $this->rows(
                'SELECT q.id, q.code, q.text, q.qtype, q.area, q.topic, q.active, q.candidate, EXISTS(SELECT 1 FROM answers a WHERE a.question_id=q.id) AS answered
                 FROM questions q WHERE q.set_id=? ORDER BY q.id', [$this->setId()])),
            'stores' => array_map(static fn (array $r): array => ['id' => $r['id'], 'name' => $r['name'], 'city' => $r['city'], 'kana' => $list($r['kana_json']), 'active' => (bool)$r['active']],
                $rows("SELECT id, name, city, kana_json, active FROM stores WHERE tenant_id=? AND kind='direct' ORDER BY id")),
            'competitors' => array_map(static fn (array $r): array => ['id' => $r['id'], 'name' => $r['name'], 'aliases' => $list($r['aliases_json']), 'sites' => $list($r['sites_json']), 'active' => (bool)$r['active']],
                $rows('SELECT id, name, aliases_json, sites_json, active FROM competitors WHERE tenant_id=? ORDER BY id')),
            'regions' => array_map(static fn (array $r): array => ['id' => $r['id'], 'name' => $r['name'], 'cities' => $list($r['cities_json']), 'target' => $r['target'], 'rivals' => $list($r['rivals_json'])],
                $rows('SELECT id, name, cities_json, target, rivals_json FROM regions WHERE tenant_id=? ORDER BY id')),
            'urls' => array_map(static fn (array $r): array => ['id' => $r['id'], 'kind' => $r['kind'], 'media' => $r['media'], 'pattern' => $r['pattern'], 'limited' => $r['extra_json'] !== null],
                $rows('SELECT id, kind, media, pattern, extra_json FROM own_url_rules WHERE tenant_id=? ORDER BY kind, id')),
            'facts' => array_map(static fn (array $r): array => ['use_in_chat' => (bool)$r['use_in_chat']] + $r,
                $rows('SELECT id, grp, topic, value, checked_on, use_in_chat FROM facts WHERE tenant_id=? AND code NOT IN (' . self::PRIVATE_FACTS . ') ORDER BY id')),
            'profile' => (new TenantProfile($this->pdo, $this->tenantId))->all(),
            'options' => ['roles' => TenantProfile::ROLES, 'qtypes' => self::QUESTION_TYPES, 'fact_groups' => self::FACT_GROUPS, 'url_kinds' => self::URL_KINDS, 'region_targets' => self::REGION_TARGETS],
        ];
    }

    // ---------- プロンプト ----------

    /** @param array<string,mixed> $b @param array<string,mixed>|null $cur @return array<string,mixed> */
    private function saveQuestion(array $b, ?array $cur): array
    {
        $text = $this->text($b, $cur, 'text', 'プロンプト', 300);
        $type = $this->text($b, $cur, 'qtype', '種類', 40);
        $area = $this->text($b, $cur, 'area', 'エリア', 40);
        if (!in_array($type, self::QUESTION_TYPES, true) && $type !== ($cur['qtype'] ?? null)) {
            throw new \InvalidArgumentException('種類を選んでください');
        }
        $set = $this->setId();
        if ($this->rows('SELECT 1 FROM questions WHERE set_id=? AND text=? AND (active=1 OR candidate=1) AND id<>?', [$set, $text, $cur['id'] ?? 0]) !== []) {
            throw new \InvalidArgumentException('同じプロンプトがあります');
        }
        // 計測済みの文を書きかえると、前の結果が別の質問の答えになる。前のものは残して、新しい番号で測る
        $measured = $cur !== null && $this->rows('SELECT 1 FROM answers WHERE question_id=? LIMIT 1', [$cur['id']]) !== [];
        if ($cur !== null && !($measured && $text !== $cur['text'])) {
            return $this->update('questions', $cur['id'], ['text' => $text, 'qtype' => $type, 'area' => $area]);
        }
        if ($cur !== null) {
            $this->update('questions', $cur['id'], ['active' => 0]);
        }
        $candidate = $cur === null && filter_var($b['candidate'] ?? false, FILTER_VALIDATE_BOOL);
        $code = $this->rows("SELECT COALESCE(MAX(CAST(SUBSTRING(code,2) AS UNSIGNED)),0)+1 AS n FROM questions WHERE set_id=? AND code REGEXP '^U[0-9]+$' FOR UPDATE", [$set])[0]['n'];
        return $this->insert('questions', ['set_id' => $set, 'code' => self::NEW_CODE . $code, 'text' => $text, 'qtype' => $type, 'area' => $area, 'topic' => $cur['topic'] ?? null, 'active' => (int)!$candidate, 'candidate' => (int)$candidate])
            + ['replaced' => $cur !== null];
    }

    /**
     * 見直しで選んだプロンプトを、次の計測から使うものとして固定する。選ばなかったものは停止、候補は候補のまま残す。
     * @param array<string,mixed> $b
     * @return array{id:int,before:list<int>}
     */
    private function fixQuestions(array $b): array
    {
        $ids = $b['ids'] ?? null;
        if (array_keys($b) !== ['ids'] || !is_array($ids) || $ids === [] || array_filter($ids, static fn (mixed $v): bool => !is_int($v)) !== []) {
            throw new \InvalidArgumentException('計測するプロンプトを選んでください');
        }
        $set = $this->setId();
        $all = $this->rows('SELECT id, active FROM questions WHERE set_id=? FOR UPDATE', [$set]);
        if (array_diff($ids, array_column($all, 'id')) !== []) {
            throw new \InvalidArgumentException('見つからないプロンプトがあります。画面を読み直してください');
        }
        foreach ($all as $q) {
            $on = in_array($q['id'], $ids, true);
            if ($on !== (bool)$q['active']) {
                $this->update('questions', $q['id'], ['active' => (int)$on] + ($on ? ['candidate' => 0] : []));
            }
        }
        return ['id' => $set, 'before' => array_column(array_filter($all, static fn (array $q): bool => (bool)$q['active']), 'id')];
    }

    /** @return array{id:int} */
    private function deleteCandidate(int $id): array
    {
        $this->run('DELETE FROM questions WHERE id=? AND set_id=? AND candidate=1', [$id, $this->setId()]);
        return ['id' => $id];
    }

    /** 計測(Pipeline)と同じ、いちばん新しい版のプロンプト一覧。 */
    private function setId(): int
    {
        $r = $this->rows("SELECT id FROM question_sets WHERE tenant_id=? AND kind='measure' ORDER BY version DESC LIMIT 1", [$this->tenantId]);
        return $r !== [] ? (int)$r[0]['id'] : throw new \InvalidArgumentException('プロンプトの一覧がまだありません');
    }

    // ---------- 店舗・競合 ----------

    /** @param array<string,mixed> $b @param array<string,mixed>|null $cur @return array<string,mixed> */
    private function saveStore(array $b, ?array $cur): array
    {
        $row = [
            'name' => $this->text($b, $cur, 'name', '店名', 100), 'city' => $this->text($b, $cur, 'city', '市区町村', 50),
            'kana_json' => $this->listOf($b, $cur, 'kana', 'kana_json', '読み方'),
        ];
        if (preg_match('/^\S+.*\s\S+$/u', $row['name']) !== 1) {
            throw new \InvalidArgumentException('店名は「ange 千曲店」のように、ブランド名と店の名前を空白で分けてください');
        }
        $this->requireUnique('stores', $row['name'], $cur, '同じ名前の店舗があります');
        return $cur === null ? $this->insert('stores', ['tenant_id' => $this->tenantId, 'kind' => 'direct'] + $row) : $this->update('stores', $cur['id'], $row);
    }

    /** @param array<string,mixed> $b @param array<string,mixed>|null $cur @return array<string,mixed> */
    private function saveCompetitor(array $b, ?array $cur): array
    {
        $row = [
            'name' => $this->text($b, $cur, 'name', '競合の名前', 100),
            'aliases_json' => $this->listOf($b, $cur, 'aliases', 'aliases_json', '店の名前'),
            'sites_json' => $this->listOf($b, $cur, 'sites', 'sites_json', 'サイト', static function (string $s): string {
                $host = explode('/', UrlClassifier::normalize($s))[0];
                return preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host) === 1 ? $host : throw new \InvalidArgumentException('サイトは example.jp の形で入れてください');
            }),
        ];
        $this->requireUnique('competitors', $row['name'], $cur, '同じ名前の競合があります');
        if ($cur === null) {
            return $this->insert('competitors', ['tenant_id' => $this->tenantId] + $row);
        }
        if ($row['name'] !== $cur['name']) { // 判定ずみの結果も新しい名前につなぐ
            $this->run("UPDATE judgements j JOIN answers a ON a.id=j.answer_id JOIN runs r ON r.id=a.run_id SET j.subject_name=?
                WHERE r.tenant_id=? AND j.subject_kind='competitor' AND j.subject_name=?", [$row['name'], $this->tenantId, $cur['name']]);
            $this->run("UPDATE metrics_monthly SET dim_key=? WHERE tenant_id=? AND dimension='competitor' AND dim_key=?", [$row['name'], $this->tenantId, $cur['name']]);
            foreach ($this->regionsWith('rivals_json', $cur['name']) as $r) {
                $names = array_map(static fn (string $n): string => $n === $cur['name'] ? $row['name'] : $n, json_decode($r['rivals_json'], true));
                $this->update('regions', $r['id'], ['rivals_json' => json_encode(array_values(array_unique($names)), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            }
        }
        return $this->update('competitors', $cur['id'], $row);
    }

    /** @param array<string,mixed>|null $cur */
    private function requireUnique(string $table, string $name, ?array $cur, string $message): void
    {
        $squash = static fn (string $s): string => mb_strtolower((string)preg_replace('/\s+/u', '', $s));
        foreach ($this->rows("SELECT id, name FROM {$table} WHERE tenant_id=?", [$this->tenantId]) as $r) {
            if ($r['id'] !== ($cur['id'] ?? null) && $squash($r['name']) === $squash($name)) {
                throw new \InvalidArgumentException($message);
            }
        }
    }

    /** @return array<string,mixed> */
    private function setActive(string $table, int $id, bool $active): array
    {
        return $this->update($table, $id, ['active' => (int)$active] + ($table === 'questions' ? ['candidate' => 0] : []));
    }

    // ---------- 地域 ----------

    /** @param array<string,mixed> $b @param array<string,mixed>|null $cur @return array<string,mixed> */
    private function saveRegion(array $b, ?array $cur): array
    {
        $target = $this->text($b, $cur, 'target', '比べる相手', 10);
        if (!isset(self::REGION_TARGETS[$target])) {
            throw new \InvalidArgumentException('比べる相手を選んでください');
        }
        $row = [
            'name' => $this->text($b, $cur, 'name', '地域の名前', 40),
            'cities_json' => $this->listOf($b, $cur, 'cities', 'cities_json', '市町村', static fn (string $s): string =>
                preg_match('/.[市区町村]$/u', $s) === 1 ? $s : throw new \InvalidArgumentException('市町村は「長野市」の形で入れてください')),
            'target' => $target,
            'rivals_json' => $this->listOf($b, $cur, 'rivals', 'rivals_json', '競合'),
        ];
        $cities = json_decode($row['cities_json'], true);
        if ($cities === []) {
            throw new \InvalidArgumentException('市町村を入れてください');
        }
        if (count(json_decode($row['rivals_json'], true)) > self::REGION_RIVALS_MAX) {
            throw new \InvalidArgumentException('競合は' . self::REGION_RIVALS_MAX . '社までです');
        }
        $this->requireUnique('regions', $row['name'], $cur, '同じ名前の地域があります');
        foreach ($cities as $city) { // 店舗の地域は市町村で決まるので、1つの市町村は1つの地域にだけ入れる
            foreach ($this->regionsWith('cities_json', $city) as $r) {
                if ($r['id'] !== ($cur['id'] ?? null)) {
                    throw new \InvalidArgumentException("{$city}は「{$r['name']}」に入っています");
                }
            }
        }
        return $cur === null ? $this->insert('regions', ['tenant_id' => $this->tenantId] + $row) : $this->update('regions', $cur['id'], $row);
    }

    /** @return list<array<string,mixed>> 一覧の列($column)に $value を含む地域 */
    private function regionsWith(string $column, string $value): array
    {
        return array_values(array_filter($this->rows('SELECT * FROM regions WHERE tenant_id=? FOR UPDATE', [$this->tenantId]),
            static fn (array $r): bool => in_array($value, json_decode((string)$r[$column], true) ?: [], true)));
    }

    // ---------- 自社URL ----------

    /** @param array<string,mixed> $b @param array<string,mixed>|null $cur @return array<string,mixed> */
    private function saveUrl(array $b, ?array $cur): array
    {
        $kind = $this->text($b, $cur, 'kind', '扱い', 10);
        if (!isset(self::URL_KINDS[$kind])) {
            throw new \InvalidArgumentException('扱いを選んでください');
        }
        $own = in_array($kind, ['prefix', 'exact'], true);
        $media = $this->text($b, $cur, 'media', '媒体', 60, $own || $kind === 'reprint');
        $pattern = UrlClassifier::normalize($this->text($b, $cur, 'pattern', 'URL', 500), $kind === 'exclude');
        if (preg_match('#^[^\s/.]+(\.[^\s/.]+)+(/\S*)?$#u', $pattern) !== 1) {
            throw new \InvalidArgumentException('URLは example.jp/recruit/ の形で入れてください');
        }
        // ドメインだけの「自社」は、うしろに / を付けて別のドメイン(example.jp.net など)に当たらないようにする
        if ($kind === 'prefix' && !str_contains($pattern, '/')) {
            $pattern .= '/';
        }
        $others = $this->rows('SELECT kind, media, pattern FROM own_url_rules WHERE tenant_id=? AND id<>?', [$this->tenantId, $cur['id'] ?? 0]);
        foreach ($others as $o) {
            $theirs = UrlClassifier::normalize((string)$o['pattern'], true);
            if ($o['kind'] === $kind && rtrim($theirs, '/') === rtrim($pattern, '/')) {
                throw new \InvalidArgumentException('同じURLが登録されています');
            }
            // 求人サイトのドメインだけを自社にすると、他社の求人も自社に数えてしまう
            if ($own && preg_match('#^[^/]+/?$#', $pattern) === 1 && str_starts_with($theirs, rtrim($pattern, '/') . '/') && $o['media'] !== $media) {
                throw new \InvalidArgumentException('このサイトには他社のページもあります。自社ページのURLまで入れてください');
            }
        }
        $row = ['kind' => $kind, 'media' => $media, 'pattern' => $pattern];
        return $cur === null ? $this->insert('own_url_rules', ['tenant_id' => $this->tenantId] + $row) : $this->update('own_url_rules', $cur['id'], $row);
    }

    /** @return array<string,mixed> */
    private function delete(string $table, int $id): array
    {
        $this->run("DELETE FROM {$table} WHERE id=? AND tenant_id=?", [$id, $this->tenantId]);
        return ['id' => $id];
    }

    // ---------- 採用の事実 ----------

    /** @param array<string,mixed> $b @param array<string,mixed>|null $cur @return array<string,mixed> */
    private function saveFact(array $b, ?array $cur): array
    {
        $group = $this->text($b, $cur, 'grp', '区分', 40);
        if (!in_array($group, self::FACT_GROUPS, true)) {
            throw new \InvalidArgumentException('区分を選んでください');
        }
        $use = filter_var($b['use_in_chat'] ?? $cur['use_in_chat'] ?? false, FILTER_VALIDATE_BOOL);
        $row = ['grp' => $group, 'topic' => $this->text($b, $cur, 'topic', '項目', 80), 'value' => $this->text($b, $cur, 'value', '内容', 500), 'use_in_chat' => (int)$use]
            + ($use ? ['confirmed' => 1, 'provisional' => 0, 'checked_on' => $this->today()] : []);
        if ($cur !== null) {
            return $this->update('facts', $cur['id'], $row);
        }
        $n = $this->rows("SELECT COALESCE(MAX(CAST(SUBSTRING(code,2) AS UNSIGNED)),0)+1 AS n FROM facts WHERE tenant_id=? AND code REGEXP '^F[0-9]+$' FOR UPDATE", [$this->tenantId])[0]['n'];
        return $this->insert('facts', ['tenant_id' => $this->tenantId, 'code' => sprintf('F%02d', $n)] + $row);
    }

    // ---------- 共通 ----------

    /** @param array<string,mixed> $b @param array<string,mixed>|null $cur */
    private function text(array $b, ?array $cur, string $field, string $label, int $max, bool $required = true): ?string
    {
        $v = array_key_exists($field, $b) ? $b[$field] : ($cur[$field] ?? null);
        if ($v !== null && !is_string($v)) {
            throw new \InvalidArgumentException('入力の形式が正しくありません');
        }
        $v = (string)preg_replace('/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', (string)$v);
        if ($v === '' && $required) {
            throw new \InvalidArgumentException("{$label}を入れてください");
        }
        if (mb_strlen($v, 'UTF-8') > $max) {
            throw new \InvalidArgumentException("{$label}は{$max}文字までです");
        }
        return $v === '' ? null : $v;
    }

    /**
     * 「、」や改行で区切った文字を一覧(JSON)にする。
     * @param array<string,mixed> $b @param array<string,mixed>|null $cur @param (callable(string):string)|null $clean
     */
    private function listOf(array $b, ?array $cur, string $field, string $column, string $label, ?callable $clean = null): string
    {
        if (!array_key_exists($field, $b)) {
            return (string)($cur[$column] ?? '[]');
        }
        $text = $this->text($b, null, $field, $label, 1000, false) ?? '';
        $items = array_values(array_unique(array_filter(array_map('trim', preg_split('/[、,\r\n]+/u', $text) ?: []), static fn (string $s): bool => $s !== '')));
        if (count($items) > self::LIST_MAX) {
            throw new \InvalidArgumentException("{$label}は" . self::LIST_MAX . '個までです');
        }
        return json_encode($clean === null ? $items : array_values(array_unique(array_map($clean, $items))), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @return array<string,mixed>|null */
    private function find(string $section, int $id): ?array
    {
        [$sql, $param] = match ($section) {
            'questions' => ['SELECT * FROM questions WHERE id=? AND set_id=? FOR UPDATE', $this->setId()],
            'stores' => ["SELECT * FROM stores WHERE id=? AND tenant_id=? AND kind='direct' FOR UPDATE", $this->tenantId],
            'competitors' => ['SELECT * FROM competitors WHERE id=? AND tenant_id=? FOR UPDATE', $this->tenantId],
            'regions' => ['SELECT * FROM regions WHERE id=? AND tenant_id=? FOR UPDATE', $this->tenantId],
            'urls' => ['SELECT * FROM own_url_rules WHERE id=? AND tenant_id=? FOR UPDATE', $this->tenantId],
            'facts' => ['SELECT * FROM facts WHERE id=? AND tenant_id=? FOR UPDATE', $this->tenantId],
        };
        return $this->rows($sql, [$id, $param])[0] ?? null;
    }

    /** @param array<string,mixed> $row @return array{id:int} */
    private function insert(string $table, array $row): array
    {
        $this->run("INSERT INTO {$table} (" . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
        return ['id' => (int)$this->pdo->lastInsertId()];
    }

    /** @param array<string,mixed> $row @return array{id:int} */
    private function update(string $table, int $id, array $row): array
    {
        $this->run("UPDATE {$table} SET " . implode(',', array_map(static fn (string $f): string => "{$f}=?", array_keys($row))) . ' WHERE id=?', [...array_values($row), $id]);
        return ['id' => $id];
    }

    /** @param list<mixed> $params */
    private function run(string $sql, array $params): void
    {
        $this->pdo->prepare($sql)->execute($params);
    }

    /** @param list<mixed> $params @return list<array<string,mixed>> */
    private function rows(string $sql, array $params): array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    private function today(): string
    {
        return $this->today ?? (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tokyo')))->format('Y-m-d');
    }

    /**
     * 名前の判定(NameJudge)に渡す店舗。グループ名など画面で編集しない項目は stores.json のまま使う。
     * @param array<string,mixed> $seed stores.json
     * @return array<string,mixed>
     */
    public static function storesForJudge(\PDO $pdo, string $tenantId, array $seed): array
    {
        $st = $pdo->prepare('SELECT name, kana_json, kind FROM stores WHERE tenant_id=? AND active=1 ORDER BY id');
        $st->execute([$tenantId]);
        $rows = $st->fetchAll();
        $of = static fn (string $kind): array => array_values(array_filter($rows, static fn (array $r): bool => $r['kind'] === $kind));
        return [
            'direct' => array_map(static fn (array $r): array => ['name' => $r['name'], 'kana' => json_decode((string)$r['kana_json'], true) ?: []], $of('direct')),
            'fc_excluded' => array_column($of('fc'), 'name'),
        ] + $seed;
    }
}
