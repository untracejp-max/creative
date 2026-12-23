<?php
declare(strict_types=1);

namespace Aio;

/** 改善タスクの登録・編集・状態の変更。「直す」は正しい情報に合わせるもの、「施策」は新しく足すもの。 */
final class Tasks
{
    public const KINDS = ['fix' => '直す', 'measure' => '施策'];
    public const PRIORITIES = ['high' => '高', 'mid' => '中', 'low' => '低'];
    public const STATUSES = [
        'fix' => self::OPEN_STATUSES + ['resolved' => '解決'],
        'measure' => self::OPEN_STATUSES + ['effective' => '効果あり', 'no_change' => '差なし', 'stop' => 'やめる'],
    ];
    /** ボードの列と、そこに入る状態。 */
    public const COLUMNS = [
        'open' => ['label' => '未対応', 'statuses' => ['open']],
        'doing' => ['label' => '対応中', 'statuses' => ['doing']],
        'waiting' => ['label' => '反映待ち', 'statuses' => ['waiting']],
        'done' => ['label' => '終わった', 'statuses' => self::DONE],
    ];
    private const OPEN_STATUSES = ['open' => '未対応', 'doing' => '対応中', 'waiting' => '反映待ち'];
    private const DONE = ['resolved', 'effective', 'no_change', 'stop'];
    private const TEXT_MAX = ['title' => 100, 'place' => 200, 'reason' => 500, 'effect' => 200];
    private const TEXT_LABELS = ['title' => 'やること', 'place' => '場所', 'reason' => '理由', 'effect' => '効果の見方'];
    private const FIELDS = ['kind', 'priority', 'title', 'place', 'reason', 'effect', 'store_id', 'due_on', 'status'];
    private const LIST_MAX = 500;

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
            return $path === '/tasks' ? $this->list() : null;
        }
        if ($path === '/tasks') {
            return $this->create($body, $actor);
        }
        if (preg_match('#^/tasks/(\d{1,9})(/delete)?$#', $path, $m) !== 1) {
            return null;
        }
        return isset($m[2]) ? $this->delete((int)$m[1], $actor) : $this->update((int)$m[1], $body, $actor);
    }

    /** @return array<string,mixed> */
    private function list(): array
    {
        $st = $this->pdo->prepare($this->select() . " ORDER BY t.priority, t.due_on IS NULL, t.due_on, t.id DESC LIMIT " . self::LIST_MAX);
        $st->execute([$this->tenantId]);
        $stores = $this->pdo->prepare("SELECT id, name FROM stores WHERE tenant_id=? AND kind='direct' AND active=1 ORDER BY id");
        $stores->execute([$this->tenantId]);
        return [
            'tasks' => array_map($this->present(...), $st->fetchAll()),
            'options' => [
                'kinds' => self::KINDS, 'priorities' => self::PRIORITIES, 'statuses' => self::STATUSES, 'columns' => self::COLUMNS,
                'stores' => $stores->fetchAll(), 'today' => $this->today(),
            ],
        ];
    }

    /** @param array<string,mixed> $body @return array<string,mixed> */
    private function create(array $body, string $actor): array
    {
        $row = $this->validate($body, null) + ['status_on' => $this->today()];
        $columns = implode(',', array_keys($row));
        $marks = implode(',', array_fill(0, count($row), '?'));
        $this->pdo->prepare("INSERT INTO tasks (tenant_id,{$columns}) VALUES (?,{$marks})")->execute([$this->tenantId, ...array_values($row)]);
        $id = (int)$this->pdo->lastInsertId();
        $this->audit($actor, 'task_create', $id, $row);
        return ['task' => $this->present((array)$this->find($id))];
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
            $before = array_intersect_key($current, $changes);
            $sets = isset($changes['status']) ? $changes + ['status_on' => $this->today()] : $changes;
            $set = implode(',', array_map(static fn (string $f): string => "{$f}=?", array_keys($sets)));
            $this->pdo->prepare("UPDATE tasks SET {$set} WHERE id=? AND tenant_id=?")->execute([...array_values($sets), $id, $this->tenantId]);
            $this->audit($actor, 'task_update', $id, ['before' => $before, 'after' => $changes]);
        }
        return ['task' => $this->present((array)$this->find($id))];
    }

    /** @return array<string,mixed>|null */
    private function delete(int $id, string $actor): ?array
    {
        $st = $this->pdo->prepare('UPDATE tasks SET deleted_at=NOW() WHERE id=? AND tenant_id=? AND deleted_at IS NULL');
        $st->execute([$id, $this->tenantId]);
        if ($st->rowCount() === 0) {
            return null;
        }
        $this->audit($actor, 'task_delete', $id, []);
        return ['deleted' => $id];
    }

    /**
     * 送られた項目だけを今の値に重ね、全体として正しいかを見る。
     * @param array<string,mixed> $body
     * @param array<string,mixed>|null $current
     * @return array<string,?string>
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
        $row['status'] ??= 'open';
        $this->requireKey($row['kind'], self::KINDS, '種類を選んでください');
        $this->requireKey($row['priority'], self::PRIORITIES, '優先度を選んでください');
        $this->requireKey($row['status'], self::STATUSES[$row['kind']], '状態を選び直してください');
        $this->checkTexts($row);
        if ($row['store_id'] !== null && $row['store_id'] !== (string)($current['store_id'] ?? '')) {
            $this->requireStore($row['store_id']);
        }
        if ($row['due_on'] !== null) {
            $this->checkDate($row['due_on']);
        }
        return $row;
    }

    /** @param array<string,string> $allowed */
    private function requireKey(?string $value, array $allowed, string $message): void
    {
        if ($value === null || !isset($allowed[$value])) {
            throw new \InvalidArgumentException($message);
        }
    }

    /** @param array<string,?string> $row */
    private function checkTexts(array $row): void
    {
        if ($row['title'] === null) {
            throw new \InvalidArgumentException('やることを入れてください');
        }
        foreach (self::TEXT_MAX as $f => $max) {
            // 改行は送信時に2文字(CRLF)になるので、1文字として数える
            if ($row[$f] !== null && mb_strlen(str_replace("\r\n", "\n", $row[$f]), 'UTF-8') > $max) {
                throw new \InvalidArgumentException(self::TEXT_LABELS[$f] . "は{$max}文字までです");
            }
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

    private function checkDate(string $date): void
    {
        if (preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', $date, $m) !== 1 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new \InvalidArgumentException('期限の日付が正しくありません');
        }
    }

    private function select(): string
    {
        return 'SELECT t.*, s.name AS store_name FROM tasks t
            LEFT JOIN stores s ON s.id=t.store_id AND s.tenant_id=t.tenant_id
            WHERE t.tenant_id=? AND t.deleted_at IS NULL';
    }

    /** @return array<string,mixed>|null */
    private function find(int $id): ?array
    {
        $st = $this->pdo->prepare($this->select() . ' AND t.id=?');
        $st->execute([$this->tenantId, $id]);
        return $st->fetch() ?: null;
    }

    /** @param array<string,mixed> $r @return array<string,mixed> */
    private function present(array $r): array
    {
        return ['id' => (int)$r['id'], 'done' => in_array($r['status'], self::DONE, true), 'store_name' => $r['store_name'], 'status_on' => $r['status_on']]
            + array_intersect_key($r, array_flip(self::FIELDS));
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
