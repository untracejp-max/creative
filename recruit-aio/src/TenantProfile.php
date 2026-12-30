<?php
declare(strict_types=1);

namespace Aio;

/** 設定のうち、1社に1つだけのもの(グループ情報・採用目標・募集の状況)。tenants.settings(JSON)に持つ。 */
final class TenantProfile
{
    public const ROLES = ['スタイリスト', 'アシスタント', 'アイリスト'];
    public const SECTIONS = ['group', 'goal', 'recruit'];
    private const COUNT_MAX = 9999;

    public function __construct(private readonly \PDO $pdo, private readonly string $tenantId)
    {
    }

    /** @return array{group:?array<string,?string>,goal:?array<string,mixed>,recruit:array<string,list<string>>|\stdClass,joined:int} */
    public function all(): array
    {
        $s = $this->read(false);
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM applications WHERE tenant_id=? AND joined_on IS NOT NULL AND deleted_at IS NULL');
        $st->execute([$this->tenantId]);
        return ['group' => $s['group'] ?? null, 'goal' => $s['goal'] ?? null, 'recruit' => ($s['recruit'] ?? []) ?: new \stdClass(), 'joined' => (int)$st->fetchColumn()];
    }

    /**
     * 呼び出し側のトランザクションの中で保存する。
     * @param array<string,mixed> $body
     * @return array{id:string,before:mixed}
     */
    public function save(string $section, array $body): array
    {
        $s = $this->read(true);
        $value = match ($section) {
            'group' => self::group($body),
            'goal' => self::goal($body),
            'recruit' => $this->recruit($body, $s['recruit'] ?? []),
        };
        $this->pdo->prepare('UPDATE tenants SET settings=? WHERE id=?')
            ->execute([json_encode([$section => $value] + $s, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $this->tenantId]);
        return ['id' => $section, 'before' => $s[$section] ?? null];
    }

    /** @return array<string,mixed> */
    private function read(bool $lock): array
    {
        $st = $this->pdo->prepare('SELECT settings FROM tenants WHERE id=?' . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([$this->tenantId]);
        return json_decode((string)$st->fetchColumn(), true) ?: [];
    }

    /** @param array<string,mixed> $b @return array{name:string,area:string,count_label:?string} */
    private static function group(array $b): array
    {
        self::only($b, ['name', 'area', 'count_label']);
        $name = self::text($b, 'name', 'グループ名', 60);
        $area = self::text($b, 'area', 'エリア', 10);
        $label = self::text($b, 'count_label', '店舗数の正式表記', 40);
        if ($name === '') {
            throw new \InvalidArgumentException('グループ名を入れてください');
        }
        if (preg_match('/.[都道府県]$/u', $area) !== 1) {
            throw new \InvalidArgumentException('エリアは「長野県」の形で入れてください');
        }
        return ['name' => $name, 'area' => $area, 'count_label' => $label === '' ? null : $label];
    }

    /** @param array<string,mixed> $b @return array{target:int,hired:?int,due:string} hired が null なら応募の入社数を使う */
    private static function goal(array $b): array
    {
        self::only($b, ['target', 'hired', 'due']);
        $due = self::text($b, 'due', 'いつまでに', 7);
        if (preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $due) !== 1) {
            throw new \InvalidArgumentException('いつまでにを選んでください');
        }
        return [
            'target' => self::count($b, 'target', '採りたい人数') ?? throw new \InvalidArgumentException('採りたい人数を入れてください'),
            'hired' => self::count($b, 'hired', 'もう採った人数'), 'due' => $due,
        ];
    }

    /** @param array<string,mixed> $b @param array<string,list<string>> $all @return array<string,list<string>> 店舗ID => 募集中の職種 */
    private function recruit(array $b, array $all): array
    {
        self::only($b, ['store_id', 'role', 'open']);
        $id = is_scalar($b['store_id'] ?? null) ? (string)$b['store_id'] : '';
        $st = $this->pdo->prepare("SELECT 1 FROM stores WHERE id=? AND tenant_id=? AND kind='direct'");
        $st->execute([$id, $this->tenantId]);
        if (!ctype_digit($id) || $st->fetchColumn() === false || !in_array($b['role'] ?? null, self::ROLES, true)) {
            throw new \InvalidArgumentException('店舗と職種を選んでください');
        }
        $on = $all[$id] ?? [];
        $open = filter_var($b['open'] ?? false, FILTER_VALIDATE_BOOL);
        $next = array_values(array_filter(self::ROLES, static fn (string $r): bool => $r === $b['role'] ? $open : in_array($r, $on, true)));
        return [$id => $next] + $all;
    }

    /** @param array<string,mixed> $b @param list<string> $fields */
    private static function only(array $b, array $fields): void
    {
        if (array_diff(array_keys($b), $fields) !== []) {
            throw new \InvalidArgumentException('登録できない項目が含まれています');
        }
    }

    /** @param array<string,mixed> $b */
    private static function text(array $b, string $field, string $label, int $max): string
    {
        $v = $b[$field] ?? '';
        if (!is_string($v)) {
            throw new \InvalidArgumentException('入力の形式が正しくありません');
        }
        $v = (string)preg_replace('/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', $v);
        return mb_strlen($v, 'UTF-8') <= $max ? $v : throw new \InvalidArgumentException("{$label}は{$max}文字までです");
    }

    /** @param array<string,mixed> $b */
    private static function count(array $b, string $field, string $label): ?int
    {
        $v = $b[$field] ?? '';
        if ($v === '') {
            return null;
        }
        if (!is_scalar($v) || !ctype_digit((string)$v) || (int)$v > self::COUNT_MAX) {
            throw new \InvalidArgumentException("{$label}は0〜" . self::COUNT_MAX . 'の数字で入れてください');
        }
        return (int)$v;
    }
}
