<?php
declare(strict_types=1);

namespace Aio;

/**
 * 応募の登録・進捗入力・集計。氏名などの個人情報は受け取らない(知らない項目が来たら断る)。
 * 進捗は段階ごとの日付で持ち、件数はすべてこの表から数える。
 */
final class Applications
{
    public const JOB_KINDS = ['new' => '新卒', 'mid' => '中途', 'part' => 'パート'];
    public const CHANNELS = [
        '自社サイト', 'リジョブ', 'ジョブメドレー', 'engage', 'リクエストQJ', 'ビューティーミライ', 'Indeed', '求人ボックス',
        'ハローワーク', 'SNS', '学校', '紹介', '電話・来店', 'その他',
    ];
    public const KNOWN_VIA = [
        'chatgpt' => 'ChatGPT', 'gemini' => 'Gemini', 'google_ai' => 'GoogleのAI概要', 'other_ai' => 'その他のAI',
        'search' => '検索', 'job_site' => '求人サイト', 'sns' => 'SNS', 'school' => '学校', 'referral' => '紹介', 'other' => 'その他',
    ];
    private const AI_VIA = ['chatgpt', 'gemini', 'google_ai', 'other_ai'];
    /** 段階の順。後の段階に日付があれば、前の段階も通ったものとして数える。 */
    public const STAGES = ['applied' => '応募', 'interviewed' => '面接', 'offered' => '内定', 'joined' => '入社', 'retained' => '定着'];
    public const OUTCOMES = ['withdrawn' => '辞退', 'rejected' => '不採用', 'left' => '退職'];
    private const FIELDS = [
        'job_kind', 'store_id', 'channel', 'known_via', 'applied_on', 'interviewed_on', 'offered_on', 'joined_on', 'retained_on', 'outcome', 'outcome_on',
    ];
    private const RETAIN_MONTHS = 3;
    private const PAGE_MAX = 200;
    private const RECEIPT_RETRIES = 5;
    private const DUPLICATE_KEY = 1062;

    public function __construct(private readonly \PDO $pdo, private readonly string $tenantId, private readonly ?string $today = null)
    {
    }

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $body
     * @return array<string,mixed>|null null は「見つからない」
     */
    public function handle(string $method, string $path, array $query, array $body, string $actor): ?array
    {
        if ($method === 'GET') {
            return match ($path) {
                '/applications' => $this->list($query),
                '/applications/options' => $this->options(),
                '/applications/summary' => $this->summary($query),
                default => null,
            };
        }
        if ($path === '/applications') {
            return $this->create($body, $actor);
        }
        if (preg_match('#^/applications/(\d{1,9})(/delete)?$#', $path, $m) !== 1) {
            return null;
        }
        return isset($m[2]) ? $this->delete((int)$m[1], $actor) : $this->update((int)$m[1], $body, $actor);
    }

    /** @return array<string,mixed> */
    private function options(): array
    {
        $st = $this->pdo->prepare("SELECT id, name FROM stores WHERE tenant_id=? AND kind='direct' AND active=1 ORDER BY id");
        $st->execute([$this->tenantId]);
        return [
            'job_kinds' => self::JOB_KINDS, 'channels' => self::CHANNELS, 'known_via' => self::KNOWN_VIA,
            'stages' => self::STAGES, 'outcomes' => self::OUTCOMES, 'stores' => $st->fetchAll(), 'today' => $this->today(),
        ];
    }

    /** @param array<string,mixed> $q @return array<string,mixed> */
    private function list(array $q): array
    {
        [$where, $params] = $this->filter($q);
        $limit = max(1, min(self::PAGE_MAX, (int)($q['limit'] ?? 50)));
        $offset = max(0, (int)($q['offset'] ?? 0));
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM applications a WHERE {$where}");
        $count->execute($params);
        $st = $this->pdo->prepare("SELECT a.*, s.name AS store_name FROM applications a
            LEFT JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id
            WHERE {$where} ORDER BY a.applied_on DESC, a.id DESC LIMIT {$limit} OFFSET {$offset}");
        $st->execute($params);
        return ['total' => (int)$count->fetchColumn(), 'limit' => $limit, 'offset' => $offset, 'applications' => array_map($this->present(...), $st->fetchAll())];
    }

    /**
     * 応募した月で区切り、その応募がどこまで進んだかを数える(月ごとの出来事の数ではない)。
     * @param array<string,mixed> $q
     * @return array<string,mixed>
     */
    private function summary(array $q): array
    {
        [$where, $params] = $this->filter($q);
        $reached = "COUNT(*) AS applied,
            COALESCE(SUM(COALESCE(a.interviewed_on, a.offered_on, a.joined_on, a.retained_on) IS NOT NULL), 0) AS interviewed,
            COALESCE(SUM(COALESCE(a.offered_on, a.joined_on, a.retained_on) IS NOT NULL), 0) AS offered,
            COALESCE(SUM(COALESCE(a.joined_on, a.retained_on) IS NOT NULL), 0) AS joined,
            COALESCE(SUM(a.retained_on IS NOT NULL), 0) AS retained";
        $run = function (string $select, string $group = '') use ($where, $params): array {
            $st = $this->pdo->prepare("SELECT {$select} FROM applications a WHERE {$where} {$group}");
            $st->execute($params);
            return array_map($this->intCounts(...), $st->fetchAll());
        };
        $byVia = $run("a.known_via, {$reached}", 'GROUP BY a.known_via ORDER BY applied DESC, a.known_via');
        $aiRows = array_filter($byVia, static fn (array $r): bool => in_array($r['known_via'], self::AI_VIA, true));
        $ai = [];
        foreach (array_keys(self::STAGES) as $stage) {
            $ai[$stage] = array_sum(array_column($aiRows, $stage));
        }
        return [
            'total' => $run($reached)[0],
            'ai' => $ai,
            'by_channel' => $run("a.channel, {$reached}", 'GROUP BY a.channel ORDER BY applied DESC, a.channel'),
            'by_known_via' => $byVia,
        ];
    }

    /** @param array<string,mixed> $body @return array<string,mixed> */
    private function create(array $body, string $actor): array
    {
        $row = $this->validate($body, null);
        $year = (int)substr((string)$row['applied_on'], 0, 4);
        $columns = implode(',', self::FIELDS);
        $marks = implode(',', array_fill(0, count(self::FIELDS), '?'));
        // 番号は削除済みも含めた最大+1(一度使った番号は再利用しない)。同時登録で重なったら取り直す
        $next = $this->pdo->prepare('SELECT COALESCE(MAX(receipt_seq),0)+1 FROM applications WHERE tenant_id=? AND receipt_year=?');
        $insert = $this->pdo->prepare("INSERT INTO applications (tenant_id,receipt_year,receipt_seq,{$columns}) VALUES (?,?,?,{$marks})");
        for ($try = 1; ; $try++) {
            $next->execute([$this->tenantId, $year]);
            $seq = (int)$next->fetchColumn();
            try {
                $insert->execute([$this->tenantId, $year, $seq, ...array_values($row)]);
                break;
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? 0) !== self::DUPLICATE_KEY || $try >= self::RECEIPT_RETRIES) {
                    throw $e;
                }
            }
        }
        $id = (int)$this->pdo->lastInsertId();
        $this->audit($actor, 'application_create', $id, $row);
        return ['application' => $this->present((array)$this->find($id))];
    }

    /** @param array<string,mixed> $body @return array<string,mixed>|null */
    private function update(int $id, array $body, string $actor): ?array
    {
        $current = $this->find($id);
        if ($current === null) {
            return null;
        }
        $row = $this->validate($body, $current);
        $changes = array_filter($row, static fn (mixed $v, string $k): bool => (string)$v !== (string)$current[$k], ARRAY_FILTER_USE_BOTH);
        if ($changes !== []) {
            $set = implode(',', array_map(static fn (string $f): string => "{$f}=?", array_keys($changes)));
            $this->pdo->prepare("UPDATE applications SET {$set} WHERE id=? AND tenant_id=?")->execute([...array_values($changes), $id, $this->tenantId]);
            $before = array_intersect_key($current, $changes);
            $this->audit($actor, 'application_update', $id, ['before' => $before, 'after' => $changes]);
        }
        return ['application' => $this->present((array)$this->find($id))];
    }

    /** @return array<string,mixed>|null */
    private function delete(int $id, string $actor): ?array
    {
        $st = $this->pdo->prepare('UPDATE applications SET deleted_at=NOW() WHERE id=? AND tenant_id=? AND deleted_at IS NULL');
        $st->execute([$id, $this->tenantId]);
        if ($st->rowCount() === 0) {
            return null;
        }
        $this->audit($actor, 'application_delete', $id, []);
        return ['deleted' => $id];
    }

    /**
     * 送られた項目だけを今の値に重ね、全体として正しいかを見る。
     * @param array<string,mixed> $body
     * @param array<string,mixed>|null $current
     * @return array<string,mixed> FIELDS の順に並んだ値
     */
    private function validate(array $body, ?array $current): array
    {
        if (array_diff(array_keys($body), self::FIELDS) !== []) {
            throw new \InvalidArgumentException('登録できない項目が含まれています');
        }
        $row = [];
        foreach (self::FIELDS as $f) {
            $v = array_key_exists($f, $body) ? $body[$f] : ($current[$f] ?? null);
            if ($v !== null && !is_scalar($v)) {
                throw new \InvalidArgumentException('入力の形式が正しくありません');
            }
            $row[$f] = $v === null || trim((string)$v) === '' ? null : trim((string)$v);
        }
        $this->requireOption($row['job_kind'], array_keys(self::JOB_KINDS), '区分を選んでください');
        $this->requireOption($row['channel'], self::CHANNELS, '応募経路を選んでください');
        if ($row['known_via'] !== null) {
            $this->requireOption($row['known_via'], array_keys(self::KNOWN_VIA), 'きっかけを選び直してください');
        }
        if ($row['store_id'] !== null && $row['store_id'] !== (string)($current['store_id'] ?? '')) {
            $this->requireStore($row['store_id']);
        }
        $this->checkDates($row);
        $this->checkOutcome($row);
        return $row;
    }

    /** @param list<string> $allowed */
    private function requireOption(?string $value, array $allowed, string $message): void
    {
        if ($value === null || !in_array($value, $allowed, true)) {
            throw new \InvalidArgumentException($message);
        }
    }

    private function requireStore(string $id): void
    {
        $st = $this->pdo->prepare("SELECT 1 FROM stores WHERE id=? AND tenant_id=? AND kind='direct' AND active=1");
        $st->execute([ctype_digit($id) ? $id : 0, $this->tenantId]);
        if ($st->fetchColumn() === false) {
            throw new \InvalidArgumentException('店舗を選び直してください');
        }
    }

    /** @param array<string,?string> $row */
    private function checkDates(array $row): void
    {
        if ($row['applied_on'] === null) {
            throw new \InvalidArgumentException('応募日を入れてください');
        }
        $previous = null;
        $previousLabel = '';
        foreach (self::STAGES as $stage => $label) {
            $date = $row["{$stage}_on"];
            if ($date === null) {
                continue;
            }
            $this->checkDate($date, $label);
            if ($previous !== null && $date < $previous) {
                throw new \InvalidArgumentException("{$label}の日付が{$previousLabel}より前になっています");
            }
            [$previous, $previousLabel] = [$date, $label];
        }
        if ($row['retained_on'] === null) {
            return;
        }
        if ($row['joined_on'] === null) {
            throw new \InvalidArgumentException('定着を入れる前に入社日を入れてください');
        }
        if ($row['retained_on'] < self::addMonths($row['joined_on'], self::RETAIN_MONTHS)) {
            throw new \InvalidArgumentException('定着は入社から' . self::RETAIN_MONTHS . 'か月たってから入れられます');
        }
    }

    /** @param array<string,?string> $row */
    private function checkOutcome(array $row): void
    {
        if ($row['outcome'] === null) {
            if ($row['outcome_on'] !== null) {
                throw new \InvalidArgumentException('終了の理由を選んでください');
            }
            return;
        }
        $this->requireOption($row['outcome'], array_keys(self::OUTCOMES), '終了の理由を選び直してください');
        $label = self::OUTCOMES[$row['outcome']];
        if ($row['outcome_on'] === null) {
            throw new \InvalidArgumentException("{$label}の日付を入れてください");
        }
        $this->checkDate($row['outcome_on'], $label);
        $joined = $row['joined_on'] !== null;
        if ($row['outcome'] === 'left' && !$joined) {
            throw new \InvalidArgumentException('退職は入社日が入っているときに選べます');
        }
        if ($row['outcome'] !== 'left' && $joined) {
            throw new \InvalidArgumentException("入社後は{$label}ではなく退職を選んでください");
        }
        $dates = array_filter(array_map(static fn (string $s): ?string => $row["{$s}_on"], array_keys(self::STAGES)));
        if ($row['outcome_on'] < max($dates)) {
            throw new \InvalidArgumentException("{$label}の日付が最後の進捗より前になっています");
        }
    }

    private function checkDate(string $date, string $label): void
    {
        if (preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', $date, $m) !== 1 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new \InvalidArgumentException("{$label}の日付が正しくありません");
        }
        if ($date > $this->today()) {
            throw new \InvalidArgumentException("{$label}の日付が未来になっています");
        }
    }

    /** 月末を越えないように月を足す(11/30 の3か月後は 2/28)。 */
    private static function addMonths(string $date, int $months): string
    {
        $first = new \DateTimeImmutable(substr($date, 0, 7) . '-01');
        $target = $first->modify("+{$months} months");
        $day = min((int)substr($date, 8, 2), (int)$target->format('t'));
        return $target->format('Y-m-') . sprintf('%02d', $day);
    }

    /** @param array<string,mixed> $q @return array{0:string,1:list<string>} */
    private function filter(array $q): array
    {
        $where = 'a.tenant_id=? AND a.deleted_at IS NULL';
        $params = [$this->tenantId];
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            $month = $q[$key] ?? '';
            if ($month === '') {
                continue;
            }
            if (!is_string($month) || preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) !== 1) {
                throw new \InvalidArgumentException('月は YYYY-MM で指定してください');
            }
            $where .= " AND a.applied_on {$op} ?";
            $params[] = $key === 'from' ? "{$month}-01" : (new \DateTimeImmutable("{$month}-01"))->format('Y-m-t');
        }
        return [$where, $params];
    }

    /** @return array<string,mixed>|null */
    private function find(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT a.*, s.name AS store_name FROM applications a
            LEFT JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id
            WHERE a.id=? AND a.tenant_id=? AND a.deleted_at IS NULL');
        $st->execute([$id, $this->tenantId]);
        return $st->fetch() ?: null;
    }

    /** @param array<string,mixed> $r @return array<string,mixed> */
    private function present(array $r): array
    {
        $stage = 'applied';
        foreach (array_keys(self::STAGES) as $s) {
            $stage = $r["{$s}_on"] !== null ? $s : $stage;
        }
        return [
            'id' => (int)$r['id'],
            'receipt_no' => sprintf('%d-%03d', $r['receipt_year'], $r['receipt_seq']),
            'stage' => $stage,
            'store_name' => $r['store_name'],
        ] + array_intersect_key($r, array_flip(self::FIELDS));
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function intCounts(array $row): array
    {
        $counts = array_map('intval', array_intersect_key($row, self::STAGES));
        return $counts + $row;
    }

    private function today(): string
    {
        return $this->today ?? (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tokyo')))->format('Y-m-d');
    }

    /** @param array<string,mixed> $detail */
    private function audit(string $actor, string $action, int $id, array $detail): void
    {
        $this->pdo->prepare('INSERT INTO audit_log (tenant_id,actor,action,detail) VALUES (?,?,?,?)')
            ->execute([$this->tenantId, $actor, $action, json_encode(['id' => $id] + $detail, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
    }
}
