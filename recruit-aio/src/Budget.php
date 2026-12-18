<?php
declare(strict_types=1);

namespace Aio;

/**
 * 月のAI利用額のハード上限。警告ライン(既定90%)で通知、上限で停止。
 * 費用は呼び出しごとに加算する(トークン数×単価は CostCalculator が円に換算)。
 */
final class Budget
{
    private float $spent;
    private bool $warned = false;

    public function __construct(
        private readonly float $limitYen,
        float $alreadySpentYen = 0.0,
        private readonly float $warnRatio = 0.90,
    ) {
        $this->spent = $alreadySpentYen;
    }

    public function spent(): float
    {
        return $this->spent;
    }

    public function add(float $yen): void
    {
        $this->spent += $yen;
    }

    /** 次の呼び出し(見込み $nextYen)を実行してよいか。上限を超える見込みなら停止。 */
    public function canSpend(float $nextYen = 0.0): bool
    {
        return $this->spent + $nextYen < $this->limitYen;
    }

    /** 警告ラインを初めて超えたとき1回だけ true。 */
    public function shouldWarn(): bool
    {
        if (!$this->warned && $this->spent >= $this->limitYen * $this->warnRatio) {
            $this->warned = true;
            return true;
        }
        return false;
    }
}
