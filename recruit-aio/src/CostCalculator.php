<?php
declare(strict_types=1);

namespace Aio;

/** トークン数・検索回数 → 円。単価は設定(pricing)から。未設定のモデルは見積れないので例外にして止める。 */
final class CostCalculator
{
    /** @param array{yen_per_usd:float|int,models:array<string,array{in:float|int,out:float|int,search_per_1k?:float|int}>} $pricing */
    public function __construct(private readonly array $pricing)
    {
    }

    public function yen(string $model, int $inTokens, int $outTokens, int $searchCalls = 0): float
    {
        $p = $this->pricing['models'][$model] ?? null;
        if ($p === null) {
            throw new \RuntimeException("モデル {$model} の単価が設定にありません(費用の上限管理ができないため停止)");
        }
        $usd = $inTokens / 1_000_000 * $p['in'] + $outTokens / 1_000_000 * $p['out']
            + $searchCalls / 1000 * ($p['search_per_1k'] ?? 0);
        return $usd * $this->pricing['yen_per_usd'];
    }
}
