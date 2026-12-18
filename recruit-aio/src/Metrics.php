<?php
declare(strict_types=1);

namespace Aio;

/**
 * 月次指標の集計(純粋関数)。分子・分母は必ず返す(画面に母数nを出すため)。
 *
 * 入力は回答ごとの記録:
 *  engine, own(bool), ambiguous(bool), appearance(own: recommended|mentioned|cautioned|absent),
 *  citations: list<{verdict, media}>, competitors: array<name, appearance>
 */
final class Metrics
{
    /**
     * @param list<array<string,mixed>> $records
     * @return list<array{metric:string,dimension:string,dim_key:string,numerator:int,denominator:int}>
     */
    public static function compute(array $records): array
    {
        // 判定不能(店名なしの曖昧ブランドだけ)は表示率から外す
        $valid = array_values(array_filter($records, static fn (array $r) => !$r['ambiguous']));
        $rows = [];
        $rows = array_merge($rows, self::group($valid, 'total', static fn () => ['']));
        $rows = array_merge($rows, self::group($valid, 'engine', static fn (array $r) => [(string)$r['engine']]));
        $rows = array_merge($rows, self::competitorRows($valid));
        $rows = array_merge($rows, self::sourceRows($valid));
        return $rows;
    }

    /**
     * @param list<array<string,mixed>> $valid
     * @param callable(array<string,mixed>):list<string> $keyFn
     * @return list<array{metric:string,dimension:string,dim_key:string,numerator:int,denominator:int}>
     */
    private static function group(array $valid, string $dimension, callable $keyFn): array
    {
        $buckets = [];
        foreach ($valid as $r) {
            foreach ($keyFn($r) as $key) {
                $buckets[$key][] = $r;
            }
        }
        $rows = [];
        ksort($buckets);
        foreach ($buckets as $key => $rs) {
            $rows[] = self::row('presence', $dimension, (string)$key, self::count($rs, static fn ($r) => $r['own']), count($rs));
            $rows[] = self::row('recommend', $dimension, (string)$key, self::count($rs, static fn ($r) => $r['appearance'] === 'recommended'), count($rs));
            [$num, $den] = self::citation($rs);
            $rows[] = self::row('citation', $dimension, (string)$key, $num, $den);
        }
        return $rows;
    }

    /**
     * AI引用: 自社名が出て、判定できる出典(自社/転載/FC)が1つ以上ある回答のうち、自社URLを含む割合。
     * 不明・除外(検索一覧)の出典は数えない。
     * @param list<array<string,mixed>> $rs
     * @return array{0:int,1:int}
     */
    private static function citation(array $rs): array
    {
        $num = 0;
        $den = 0;
        foreach ($rs as $r) {
            if (!$r['own']) {
                continue;
            }
            $decidable = array_filter($r['citations'], static fn ($c) => in_array($c['verdict'], ['own', 'reprint', 'fc'], true));
            if ($decidable === []) {
                continue;
            }
            $den++;
            if (array_filter($decidable, static fn ($c) => $c['verdict'] === 'own') !== []) {
                $num++;
            }
        }
        return [$num, $den];
    }

    /**
     * 競合別: 表示率と推薦(同じ質問の母数で比べる)。
     * @param list<array<string,mixed>> $valid
     * @return list<array{metric:string,dimension:string,dim_key:string,numerator:int,denominator:int}>
     */
    private static function competitorRows(array $valid): array
    {
        $names = [];
        foreach ($valid as $r) {
            foreach (array_keys($r['competitors']) as $n) {
                $names[$n] = true;
            }
        }
        ksort($names);
        $rows = [];
        foreach (array_keys($names) as $n) {
            $rows[] = self::row('presence', 'competitor', (string)$n, self::count($valid, static fn ($r) => isset($r['competitors'][$n]) && $r['competitors'][$n] !== 'absent'), count($valid));
            $rows[] = self::row('recommend', 'competitor', (string)$n, self::count($valid, static fn ($r) => ($r['competitors'][$n] ?? 'absent') === 'recommended'), count($valid));
        }
        return $rows;
    }

    /**
     * 出典別: 自社名が出た回答のうち、その媒体の自社URLが出典に入った回答数。
     * @param list<array<string,mixed>> $valid
     * @return list<array{metric:string,dimension:string,dim_key:string,numerator:int,denominator:int}>
     */
    private static function sourceRows(array $valid): array
    {
        $ownAnswers = array_values(array_filter($valid, static fn ($r) => $r['own']));
        $medias = [];
        foreach ($ownAnswers as $r) {
            foreach ($r['citations'] as $c) {
                if ($c['verdict'] === 'own' && $c['media'] !== null) {
                    $medias[(string)$c['media']] = true;
                }
            }
        }
        ksort($medias);
        $rows = [];
        foreach (array_keys($medias) as $m) {
            $num = self::count($ownAnswers, static function ($r) use ($m) {
                foreach ($r['citations'] as $c) {
                    if ($c['verdict'] === 'own' && $c['media'] === $m) {
                        return true;
                    }
                }
                return false;
            });
            $rows[] = self::row('citation', 'source', (string)$m, $num, count($ownAnswers));
        }
        return $rows;
    }

    /**
     * 情報一致: 一致 ÷ (一致+ずれ+事実と違う)。「知らない」は分母から外す。
     * @param list<string> $verdicts match|gap|wrong|unknown
     * @return array{metric:string,dimension:string,dim_key:string,numerator:int,denominator:int}
     */
    public static function factMatch(array $verdicts): array
    {
        $match = count(array_filter($verdicts, static fn ($v) => $v === 'match'));
        $den = count(array_filter($verdicts, static fn ($v) => in_array($v, ['match', 'gap', 'wrong'], true)));
        return self::row('fact_match', 'total', '', $match, $den);
    }

    /** 差10pt未満は差なし。 */
    public static function judgeDelta(float $currentRate, float $previousRate, float $thresholdPt = 10.0): string
    {
        $diff = ($currentRate - $previousRate) * 100;
        if (abs($diff) < $thresholdPt) {
            return 'same';
        }
        return $diff > 0 ? 'up' : 'down';
    }

    /** @param list<array<string,mixed>> $rs */
    private static function count(array $rs, callable $pred): int
    {
        return count(array_filter($rs, $pred));
    }

    /** @return array{metric:string,dimension:string,dim_key:string,numerator:int,denominator:int} */
    private static function row(string $metric, string $dimension, string $key, int $num, int $den): array
    {
        return ['metric' => $metric, 'dimension' => $dimension, 'dim_key' => $key, 'numerator' => $num, 'denominator' => $den];
    }
}
