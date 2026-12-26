<?php
declare(strict_types=1);

namespace Aio;

/**
 * 見つかったずれを改善タスクのボードに反映する。どのずれがどのタスクかは media_findings で覚える。
 * - 初めてのずれ、いったん直ってまた出たずれ → 未対応に足す
 * - 続いているずれ → 何もしない(人が終わらせた・消したタスクを毎月出し直さない)
 * - 消えたずれ → 終わったに移す(その媒体を全部読めたときだけ)
 */
final class MediaBoard
{
    public const ACTOR = 'media-check';
    /** 手で確認した結果の取り込み。自動チェックの対象外なので、自動では終わらせない。 */
    private const MANUAL = 'manual';
    private const SEVERITIES = ['高' => 'high', '中' => 'mid', '低' => 'low'];
    private const URLS_SHOWN = 3;

    public function __construct(private readonly \PDO $pdo, private readonly string $tenantId, private readonly string $today)
    {
    }

    /**
     * @param array{findings:array<string,array<string,mixed>>,errors:list<string>} $result MediaReader::read の結果
     * @return array{added:int,resolved:int,ongoing:int}
     */
    public function apply(string $media, string $place, array $result): array
    {
        return $this->transaction(function () use ($media, $place, $result): array {
            $added = 0;
            foreach ($result['findings'] as $key => $f) {
                $added += $this->register($media, (string)$key, $this->task($media, $place, $f)) ? 1 : 0;
            }
            $resolved = $result['errors'] === [] ? $this->resolveMissing($media, array_map(strval(...), array_keys($result['findings']))) : 0;
            return ['added' => $added, 'resolved' => $resolved, 'ongoing' => count($result['findings']) - $added];
        });
    }

    /**
     * board-import-v1 の取り込み。同じファイルを2回流しても増えない。
     * @param array<string,mixed> $data
     * @return array{added:int,existing:int}
     */
    public function import(array $data): array
    {
        if (($data['format'] ?? null) !== 'board-import-v1' || !is_array($data['tasks'] ?? null)) {
            throw new \InvalidArgumentException('取り込めない形式です(board-import-v1 が必要)');
        }
        return $this->transaction(function () use ($data): array {
            $added = 0;
            foreach ($data['tasks'] as $t) {
                $row = [
                    'kind' => 'fix', 'title' => $t['title'] ?? null, 'reason' => $t['body'] ?? null, 'place' => $t['source'] ?? null,
                    'priority' => self::SEVERITIES[$t['severity'] ?? ''] ?? null,
                    'status' => array_search($t['column'] ?? '', array_map(static fn (array $c): string => $c['label'], Tasks::COLUMNS), true) ?: null,
                ];
                $added += $this->register($t['media'] ?? self::MANUAL, $t['key'] ?? hash('sha256', (string)$row['title']), $row) ? 1 : 0;
            }
            return ['added' => $added, 'existing' => count($data['tasks']) - $added];
        });
    }

    /** @param array<string,mixed> $f @return array<string,mixed> */
    private function task(string $media, string $place, array $f): array
    {
        $count = count($f['urls']);
        $urls = implode("\n", array_slice($f['urls'], 0, self::URLS_SHOWN)) . ($count > self::URLS_SHOWN ? "\nほか" . ($count - self::URLS_SHOWN) . '件' : '');
        return [
            'kind' => 'fix', 'priority' => 'mid', 'place' => $place,
            'title' => MediaReader::label($media) . ':' . $f['title'],
            'reason' => "表示={$f['shown']} / 基準={$f['expected']}。{$count}件。意図した金額か管理画面で確認。\n{$urls}",
        ];
    }

    /** @param array<string,mixed> $task */
    private function register(string $media, string $key, array $task): bool
    {
        $st = $this->pdo->prepare('SELECT fixed_on FROM media_findings WHERE tenant_id=? AND media=? AND finding_key=? FOR UPDATE');
        $st->execute([$this->tenantId, $media, $key]);
        $known = $st->fetch();
        if ($known !== false && $known['fixed_on'] === null) {
            $this->pdo->prepare('UPDATE media_findings SET seen_on=? WHERE tenant_id=? AND media=? AND finding_key=?')
                ->execute([$this->today, $this->tenantId, $media, $key]);
            return false;
        }
        $id = $this->tasks()->handle('POST', '/tasks', $task, self::ACTOR)['task']['id'];
        $this->pdo->prepare('REPLACE INTO media_findings (tenant_id,media,finding_key,task_id,found_on,seen_on) VALUES (?,?,?,?,?,?)')
            ->execute([$this->tenantId, $media, $key, $id, $this->today, $this->today]);
        return true;
    }

    /** @param list<string> $seenKeys */
    private function resolveMissing(string $media, array $seenKeys): int
    {
        $st = $this->pdo->prepare('SELECT f.finding_key, f.task_id, t.status, t.kind, t.deleted_at FROM media_findings f
            JOIN tasks t ON t.id=f.task_id AND t.tenant_id=f.tenant_id WHERE f.tenant_id=? AND f.media=? AND f.fixed_on IS NULL');
        $st->execute([$this->tenantId, $media]);
        $resolved = 0;
        foreach ($st->fetchAll() as $r) {
            if (in_array($r['finding_key'], $seenKeys, true)) {
                continue;
            }
            $this->pdo->prepare('UPDATE media_findings SET fixed_on=? WHERE tenant_id=? AND media=? AND finding_key=?')
                ->execute([$this->today, $this->tenantId, $media, $r['finding_key']]);
            // 人が消した・終わらせた・施策に変えたタスクには触らない
            if ($r['deleted_at'] === null && $r['kind'] === 'fix' && $r['status'] !== 'resolved') {
                $this->tasks()->handle('POST', "/tasks/{$r['task_id']}", ['status' => 'resolved'], self::ACTOR);
                $resolved++;
            }
        }
        return $resolved;
    }

    private function tasks(): Tasks
    {
        return new Tasks($this->pdo, $this->tenantId, $this->today);
    }

    /** @template T @param \Closure():T $work @return T */
    private function transaction(\Closure $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $out = $work();
            $this->pdo->commit();
            return $out;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
