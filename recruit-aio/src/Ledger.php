<?php
declare(strict_types=1);

namespace Aio;

/**
 * 使用額の台帳。計測・判定・チャットの費用を円で1つに合算し、月の上限(Budget)の元データにする。
 * 計測は月初に走るので優先して守る: チャットは「上限 − 計測の予約分の残り」の範囲でだけ動く。
 */
final class Ledger
{
    public const PURPOSES = ['measure', 'judge', 'chat', 'other'];

    public function __construct(
        private readonly \PDO $pdo,
        private readonly string $tenantId,
    ) {
    }

    public function record(
        string $month,
        string $purpose,
        string $provider,
        ?string $model,
        float $yen,
        int $inputTokens = 0,
        int $outputTokens = 0,
        int $searchCalls = 0,
        ?int $runId = null,
    ): void {
        if (!in_array($purpose, self::PURPOSES, true)) {
            throw new \InvalidArgumentException("不明な用途: {$purpose}");
        }
        if ($yen < 0) {
            throw new \InvalidArgumentException('費用が負の値です');
        }
        $this->pdo->prepare('INSERT INTO usage_ledger (tenant_id,month,purpose,provider,model,input_tokens,output_tokens,search_calls,yen,run_id) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$this->tenantId, $month, $purpose, $provider, $model, $inputTokens, $outputTokens, $searchCalls, $yen, $runId]);
    }

    /** 月の合計(全用途)。 */
    public function monthTotal(string $month): float
    {
        $st = $this->pdo->prepare('SELECT COALESCE(SUM(yen),0) FROM usage_ledger WHERE tenant_id=? AND month=?');
        $st->execute([$this->tenantId, $month]);
        return (float)$st->fetchColumn();
    }

    /** @return array<string,float> 用途別(全用途のキーを必ず持つ) */
    public function byPurpose(string $month): array
    {
        $out = array_fill_keys(self::PURPOSES, 0.0);
        $st = $this->pdo->prepare('SELECT purpose, SUM(yen) AS y FROM usage_ledger WHERE tenant_id=? AND month=? GROUP BY purpose');
        $st->execute([$this->tenantId, $month]);
        foreach ($st->fetchAll() as $r) {
            $out[$r['purpose']] = (float)$r['y'];
        }
        return $out;
    }

    /**
     * チャットを動かしてよいか。
     * 全体が上限未満で、かつ計測の予約分(まだ使っていない分)を除いても上限を超えない場合だけ true。
     * 計測が完了した月は予約を解く。
     */
    public function chatAllowed(string $month, float $limitYen, float $measureReserveYen, bool $measureDone): bool
    {
        $total = $this->monthTotal($month);
        if ($total >= $limitYen) {
            return false;
        }
        if ($measureDone) {
            return true;
        }
        $used = $this->byPurpose($month);
        $reserveLeft = max(0.0, $measureReserveYen - ($used['measure'] + $used['judge']));
        return $total + $reserveLeft < $limitYen;
    }
}
