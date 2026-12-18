<?php
declare(strict_types=1);

namespace Aio;

/**
 * ルールによる名前判定(AIの答えに自社・FC・競合の名前が出たか)。
 * 店名なしの曖昧なブランド名(例:「あっぷる」)は判定不能として分けて返す。
 */
final class NameJudge
{
    /** @var list<string> 自社に数える名前(正規化済み) */
    private array $ownNames = [];
    /** @var list<string> */
    private array $fcNames = [];
    /** @var list<string> 店名なしだと直営/FCの区別がつかない名前 */
    private array $ambiguousBrands = [];
    /** @var array<string,list<string>> 競合名 => 別名(正規化済み) */
    private array $competitors = [];

    /**
     * @param array{direct:list<array<string,mixed>>,group_names?:list<string>,fc_excluded?:list<string>} $stores stores.json
     * @param list<string> $ambiguousBrands 例: ['あっぷる','apple']
     * @param array<string,list<string>> $competitors 競合名 => 別名
     */
    public function __construct(array $stores, array $ambiguousBrands = [], array $competitors = [])
    {
        foreach ($stores['direct'] as $s) {
            $this->ownNames[] = self::norm((string)$s['name']);
            $brand = self::brandOf((string)$s['name']);
            if ($brand !== '' && !in_array(self::norm($brand), array_map([self::class, 'norm'], $ambiguousBrands), true)) {
                $this->ownNames[] = self::norm($brand);
            }
            foreach ($s['kana'] ?? [] as $k) {
                $this->ownNames[] = self::norm((string)$k);
            }
        }
        foreach ($stores['group_names'] ?? [] as $g) {
            $this->ownNames[] = self::norm((string)$g);
        }
        foreach ($stores['fc_excluded'] ?? [] as $f) {
            $this->fcNames[] = self::norm((string)$f);
        }
        $this->ambiguousBrands = array_map([self::class, 'norm'], $ambiguousBrands);
        foreach ($competitors as $name => $aliases) {
            $this->competitors[$name] = array_map([self::class, 'norm'], [$name, ...$aliases]);
        }
        $this->ownNames = array_values(array_unique(array_filter($this->ownNames, static fn ($n) => $n !== '')));
    }

    /** @return array{own:bool,fc:bool,ambiguous:bool,competitors:list<string>} */
    public function judge(string $answer): array
    {
        $text = self::norm($answer);
        $fc = $this->containsAny($text, $this->fcNames);
        $own = $this->containsAny($text, $this->ownNames);
        // FC店名(例:あっぷる 田中店)を含む場合、そのブランド語は自社に数えない
        $ambiguous = !$own && $this->containsAny($text, $this->ambiguousBrands);
        $comps = [];
        foreach ($this->competitors as $name => $aliases) {
            if ($this->containsAny($text, $aliases)) {
                $comps[] = $name;
            }
        }
        return ['own' => $own, 'fc' => $fc, 'ambiguous' => $ambiguous, 'competitors' => $comps];
    }

    /** 全角半角・大文字小文字・空白をそろえる。 */
    public static function norm(string $s): string
    {
        $s = mb_convert_kana($s, 'KVas', 'UTF-8');   // 半角カナ→全角、全角英数→半角
        $s = mb_strtolower($s, 'UTF-8');
        return (string)preg_replace('/[\s\x{3000}・\-ー]+/u', '', $s);
    }

    private static function brandOf(string $storeName): string
    {
        $parts = preg_split('/\s+/u', trim($storeName)) ?: [];
        array_pop($parts);   // 末尾(店舗名)を除く
        return implode(' ', $parts);
    }

    /** @param list<string> $needles */
    private function containsAny(string $text, array $needles): bool
    {
        foreach ($needles as $n) {
            if ($n !== '' && str_contains($text, $n)) {
                return true;
            }
        }
        return false;
    }
}
