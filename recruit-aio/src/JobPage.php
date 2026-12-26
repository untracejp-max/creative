<?php
declare(strict_types=1);

namespace Aio;

/** 媒体の求人ページ1枚から、求人名・職種・形態・給与・更新日を読み取る。読めない項目は null にする。 */
final class JobPage
{
    private const FULL = '/正社員|正職員/u';
    private const PART = '/パート|アルバイト/u';
    private const OTHER_EMP = '/業務委託|契約社員|契約職員|フリーランス/u';

    /** @param array{unit:string,min:int,max:?int}|null $salary */
    private function __construct(
        public readonly ?string $title,
        public readonly ?string $role,
        public readonly ?string $emp,
        public readonly ?array $salary,
        public readonly ?string $updatedOn,
    ) {
    }

    public static function parse(string $html): self
    {
        $title = self::title($html);
        if ($title === null) {
            return new self(null, null, null, null, null);
        }
        $all = self::text($html);
        // 求人名より前(ヘッダーや検索欄)の金額を拾わない
        $at = mb_strpos($all, $title, 0, 'UTF-8');
        $body = $at === false ? $all : mb_substr($all, $at, null, 'UTF-8');
        $emp = self::emp($title);
        $salary = self::salary($body, $emp);
        return new self($title, self::role($title), $emp ?? self::empFromUnit($salary), $salary, self::updatedOn($body));
    }

    /** 全角の数字・記号・空白を半角にそろえた本文。 */
    public static function text(string $html): string
    {
        $s = (string)preg_replace('#<(script|style|noscript)\b.*?</\1\s*>#isu', ' ', $html);
        $s = html_entity_decode((string)preg_replace('/<[^>]*>/u', ' ', $s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return self::normalize($s);
    }

    private static function normalize(string $s): string
    {
        return trim((string)preg_replace('/[\s\x{00A0}]+/u', ' ', mb_convert_kana($s, 'as', 'UTF-8')));
    }

    private static function title(string $html): ?string
    {
        if (preg_match('#<h1\b[^>]*>(.*?)</h1>#isu', $html, $m) !== 1) {
            return null;
        }
        $title = self::text($m[1]);
        return $title === '' ? null : $title;
    }

    private static function role(string $title): ?string
    {
        if (str_contains($title, '新卒')) {
            return str_contains($title, '高校') ? 'graduate_high' : 'graduate';
        }
        $stylist = str_contains($title, 'スタイリスト');
        $assistant = str_contains($title, 'アシスタント');
        return match (true) {
            $stylist && $assistant => 'mixed',
            $stylist => 'stylist',
            $assistant => 'assistant',
            default => null,
        };
    }

    private static function emp(string $title): ?string
    {
        return match (true) {
            preg_match(self::OTHER_EMP, $title) === 1 => 'other',
            preg_match(self::PART, $title) === 1 => 'part',
            preg_match(self::FULL, $title) === 1 => 'full',
            default => null,
        };
    }

    /** @param array{unit:string}|null $salary */
    private static function empFromUnit(?array $salary): ?string
    {
        return $salary === null ? null : ($salary['unit'] === '時給' ? 'part' : 'full');
    }

    /** @return array{unit:string,min:int,max:?int}|null */
    private static function salary(string $text, ?string $emp): ?array
    {
        $unit = match ($emp) {
            'part' => '時給',
            'full' => '月給',
            default => '月給|時給',
        };
        $num = '(\d[\d,]*(?:\.\d+)?) ?(万)? ?円?';
        if (preg_match("/({$unit})[ :]*{$num}(?: ?[~〜～\-–―] ?{$num})?/u", $text, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }
        // 「25〜30万円」のように、単位が後ろにだけつく書き方
        $man = $m[3] ?? (isset($m[4]) && (float)$m[2] < 1000 ? ($m[5] ?? null) : null);
        $min = self::yen($m[2], $man);
        $max = isset($m[4]) ? self::yen($m[4], $m[5] ?? null) : null;
        // 「300,000円〜 4か月目より歩合」の4のような、金額でない数字は上限にしない
        return ['unit' => $m[1], 'min' => $min, 'max' => $max !== null && $max >= $min ? $max : null];
    }

    private static function yen(string $number, ?string $man): int
    {
        return (int)round((float)str_replace(',', '', $number) * ($man === null ? 1 : 10000));
    }

    private static function updatedOn(string $text): ?string
    {
        if (preg_match('#最終更新日 ?: ?(20\d{2})[/年.\-](\d{1,2})[/月.\-](\d{1,2})#u', $text, $m) !== 1) {
            return null;
        }
        return sprintf('%s-%02d-%02d', $m[1], $m[2], $m[3]);
    }
}
