<?php
declare(strict_types=1);

namespace Aio;

/** 求人の給与を自社の募集要項(基準)と比べ、下限が低い・上限が高いものを「ずれ」とする。 */
final class SalaryJudge
{
    /** 職種ごとに、下限と上限をどの基準と比べるか。合同求人は下限=アシスタント、上限=スタイリスト。 */
    private const ROLES = [
        'stylist' => ['label' => 'スタイリスト', 'min' => 'スタイリスト', 'max' => 'スタイリスト'],
        'assistant' => ['label' => 'アシスタント', 'min' => 'アシスタント', 'max' => 'アシスタント'],
        'mixed' => ['label' => 'スタイリスト+アシスタント', 'min' => 'アシスタント', 'max' => 'スタイリスト'],
        'graduate' => ['label' => '新卒(美容専門)', 'min' => '新卒アシスタント(美容専門)', 'max' => '新卒アシスタント(美容専門)'],
        'graduate_high' => ['label' => '新卒(高校)', 'min' => '新卒アシスタント(高校)', 'max' => '新卒アシスタント(高校)'],
    ];
    private const EMPS = ['full' => '正社員', 'part' => 'パート'];

    /** @param list<array<string,mixed>> $baseline baseline.json の salary */
    public function __construct(private readonly array $baseline)
    {
    }

    /** 基準のある職種・形態か。まつエクや業務委託などは比べない。 */
    public function covers(JobPage $page): bool
    {
        return $page->role !== null && isset(self::EMPS[$page->emp]) && $this->base($page->role, (string)$page->emp, 'min') !== null;
    }

    /** @return list<array{key:string,title:string,shown:string,expected:string}> covers() が true で給与が読めたページだけに使う */
    public function judge(JobPage $page): array
    {
        $role = (string)$page->role;
        $emp = (string)$page->emp;
        $salary = $page->salary ?? throw new \LogicException('給与のないページは判定できません');
        $low = $this->base($role, $emp, 'min');
        $high = $this->base($role, $emp, 'max');
        $found = [];
        if ($low !== null && $salary['min'] < $low['min']) {
            $found[] = $this->finding($role, $emp, 'min', $salary, (int)$low['min']);
        }
        if (isset($high['max']) && $salary['max'] !== null && $salary['max'] > $high['max']) {
            $found[] = $this->finding($role, $emp, 'max', $salary, (int)$high['max']);
        }
        return $found;
    }

    /** @return array<string,mixed>|null */
    private function base(string $role, string $emp, string $side): ?array
    {
        $name = self::ROLES[$role][$side];
        $label = str_starts_with($role, 'graduate') ? '新卒' : self::EMPS[$emp];
        foreach ($this->baseline as $b) {
            if ($b['role'] === $name && $b['emp'] === $label && $b['unit'] === ($emp === 'part' ? '時給' : '月給')) {
                return $b;
            }
        }
        return null;
    }

    /**
     * キーに表示額を含める。金額が変わったら別のずれとして出し直し、前のものは直ったと扱う。
     * @param array{unit:string,min:int,max:?int} $salary
     * @return array{key:string,title:string,shown:string,expected:string}
     */
    private function finding(string $role, string $emp, string $side, array $salary, int $expected): array
    {
        $mark = static fn (int $yen): string => $salary['unit'] . number_format($yen) . '円' . ($side === 'min' ? '〜' : 'まで');
        return [
            'key' => implode('|', [$role, $emp, $side, $salary[$side]]),
            'title' => self::ROLES[$role]['label'] . self::EMPS[$emp] . ($side === 'min' ? 'の下限が基準より低い' : 'の上限が基準より高い'),
            'shown' => $mark((int)$salary[$side]),
            'expected' => $mark($expected),
        ];
    }
}
