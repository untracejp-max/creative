<?php
declare(strict_types=1);

use Aio\Budget;
use Aio\Metrics;
use Aio\NameJudge;

// --- NameJudge ---
$stores = ['direct' => [['name' => 'ange 中野店', 'kana' => ['アンジュ']], ['name' => 'VAN COUNCIL 川中島店', 'kana' => ['ヴァンカウンシル']]],
    'group_names' => ['MUGEN GROUP'], 'fc_excluded' => ['あっぷる 田中店']];
$j = new NameJudge($stores, ['あっぷる', 'apple'], ['サンプルA' => ['サンプル・エー']]);

check('店名フル一致', true, $j->judge('長野市ならange 中野店がおすすめです')['own']);
check('表記ゆれ(全角・空白)', true, $j->judge('ＶＡＮ　ＣＯＵＮＣＩＬ川中島店は人気')['own']);
check('グループ名', true, $j->judge('MUGEN GROUPは長野県に展開')['own']);
check('カナ表記', true, $j->judge('アンジュで働く')['own']);
check('出ていない', false, $j->judge('他の美容室を探しましょう')['own']);
check('店名なしのあっぷる=判定不能', ['own' => false, 'amb' => true], (function () use ($j) {
    $r = $j->judge('あっぷるという美容室もあります');
    return ['own' => $r['own'], 'amb' => $r['ambiguous']];
})());
check('FC店名は自社に数えない', ['own' => false, 'fc' => true], (function () use ($j) {
    $r = $j->judge('あっぷる 田中店が候補です');
    return ['own' => $r['own'], 'fc' => $r['fc']];
})());
check('競合の別名', ['サンプルA'], $j->judge('サンプル・エーも比べてみて')['competitors']);

// --- Metrics ---
function rec(string $engine, bool $own, string $appearance, array $cites, array $comps = [], bool $amb = false): array
{
    return ['engine' => $engine, 'own' => $own, 'ambiguous' => $amb, 'appearance' => $appearance, 'citations' => $cites, 'competitors' => $comps];
}
$own = ['verdict' => 'own', 'media' => 'リジョブ'];
$other = ['verdict' => 'reprint', 'media' => 'Indeed'];
$unk = ['verdict' => 'unknown', 'media' => null];

$rows = Metrics::compute([
    rec('chatgpt', true, 'recommended', [$own, $other], ['サンプルA' => 'mentioned']),
    rec('chatgpt', true, 'mentioned', [$other], ['サンプルA' => 'recommended']),
    rec('gemini', false, 'absent', [], ['サンプルA' => 'absent']),
    rec('gemini', true, 'mentioned', [$unk]),          // 出典が不明のみ → 引用の分母から外す
    rec('gemini', false, 'absent', [], [], true),       // 判定不能 → 全体から外す
]);
$get = static function (string $m, string $d, string $k) use ($rows): ?array {
    foreach ($rows as $r) {
        if ($r['metric'] === $m && $r['dimension'] === $d && $r['dim_key'] === $k) {
            return [$r['numerator'], $r['denominator']];
        }
    }
    return null;
};
check('表示率 total', [3, 4], $get('presence', 'total', ''));
check('推薦 total', [1, 4], $get('recommend', 'total', ''));
check('引用 total(不明のみは分母外)', [1, 2], $get('citation', 'total', ''));
check('表示率 gemini', [1, 2], $get('presence', 'engine', 'gemini'));
check('競合 表示率', [2, 4], $get('presence', 'competitor', 'サンプルA'));
check('出典別 リジョブ', [1, 3], $get('citation', 'source', 'リジョブ'));

check('情報一致は知らないを分母から外す', [2, 3], (function () {
    $r = Metrics::factMatch(['match', 'match', 'gap', 'unknown', 'unknown']);
    return [$r['numerator'], $r['denominator']];
})());
check('差10pt未満は差なし', 'same', Metrics::judgeDelta(0.50, 0.42));
check('10pt以上で上昇', 'up', Metrics::judgeDelta(0.60, 0.45));

// --- Budget ---
$b = new Budget(10000.0, 8900.0, 0.9);
check('上限内は実行可', true, $b->canSpend(50.0));
check('警告ライン未満', false, $b->shouldWarn());
$b->add(200.0);
check('警告ラインを超えたら1回だけ', [true, false], [$b->shouldWarn(), $b->shouldWarn()]);
check('上限を超える見込みは停止', false, $b->canSpend(1000.0));
