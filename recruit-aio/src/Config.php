<?php
declare(strict_types=1);

namespace Aio;

final class Config
{
    /** @param array<string,mixed> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function load(?string $path = null): self
    {
        $path ??= getenv('AIO_CONFIG') ?: __DIR__ . '/../config/config.php';
        if (!is_file($path)) {
            throw new \RuntimeException("設定ファイルがありません: {$path}");
        }
        $values = require $path;
        $cfg = new self($values);
        $cfg->requireKeys(['tenant_id', 'db', 'budget_yen']);
        return $cfg;
    }

    /** @param array<string,mixed> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    /** 起動時に必須の設定がそろっているか確認する(秘密情報の欠落は即エラー)。 */
    public function requireKeys(array $keys): void
    {
        foreach ($keys as $k) {
            $v = $this->values[$k] ?? null;
            if ($v === null || $v === '' || (is_string($v) && str_starts_with($v, 'CHANGE_ME'))) {
                throw new \RuntimeException("設定 {$k} が未設定です");
            }
        }
    }
}
