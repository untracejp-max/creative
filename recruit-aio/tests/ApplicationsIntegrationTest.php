<?php
declare(strict_types=1);

use Aio\Api;
use Aio\Applications;

$dsn = getenv('AIO_TEST_DSN');
if (!$dsn) {
    return;
}
$pdo = new PDO($dsn, getenv('AIO_TEST_USER') ?: '', getenv('AIO_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
foreach (['applications', 'stores', 'audit_log'] as $t) {
    $pdo->exec("TRUNCATE TABLE `{$t}`");
}
$pdo->exec("INSERT INTO stores (id,tenant_id,name,kind) VALUES (1,'t1','テスト店','direct'),(2,'t1','FC店','fc'),(3,'other','他社店','direct')");

$apps = new Applications($pdo, 't1', '2026-12-22');
$post = static fn (string $path, array $body = []): ?array => $apps->handle('POST', $path, [], $body, 'admin');
$get = static fn (string $path, array $q = []): ?array => $apps->handle('GET', $path, $q, [], 'admin');
$error = static function (callable $f): string {
    try {
        $f();
        return '(エラーなし)';
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
};
$base = ['job_kind' => 'new', 'channel' => '自社サイト', 'applied_on' => '2026-08-01'];

// 登録と受付番号
$a = $post('/applications', $base + ['store_id' => 1, 'known_via' => 'chatgpt'])['application'];
check('最初の受付番号', '2026-001', $a['receipt_no']);
check('登録直後は応募段階で店名つき', ['applied', 'テスト店'], [$a['stage'], $a['store_name']]);
$b = $post('/applications', $base)['application'];
check('番号は連番、きっかけと店舗は空でよい', ['2026-002', null, null], [$b['receipt_no'], $b['known_via'], $b['store_id']]);
check('削除できる', $b['id'], $post("/applications/{$b['id']}/delete")['deleted']);
check('削除後の再削除は見つからない', null, $post("/applications/{$b['id']}/delete"));
$c = $post('/applications', ['channel' => 'Indeed'] + $base)['application'];
check('削除した番号は使い回さない', '2026-003', $c['receipt_no']);
check('年が違えば001から', '2025-001', $post('/applications', ['applied_on' => '2025-12-31'] + $base)['application']['receipt_no']);

// 入力の検査
check('氏名など知らない項目は断る', '登録できない項目が含まれています', $error(fn () => $post('/applications', $base + ['name' => 'x'])));
check('区分は必須', '区分を選んでください', $error(fn () => $post('/applications', ['job_kind' => ''] + $base)));
check('経路は選択肢だけ', '応募経路を選んでください', $error(fn () => $post('/applications', ['channel' => 'なにか'] + $base)));
check('FC店は選べない', '店舗を選び直してください', $error(fn () => $post('/applications', $base + ['store_id' => 2])));
check('他テナントの店は選べない', '店舗を選び直してください', $error(fn () => $post('/applications', $base + ['store_id' => 3])));
check('存在しない日付', '応募の日付が正しくありません', $error(fn () => $post('/applications', ['applied_on' => '2026-02-30'] + $base)));
check('未来の日付', '応募の日付が未来になっています', $error(fn () => $post('/applications', ['applied_on' => '2026-12-23'] + $base)));
check('配列は断る', '入力の形式が正しくありません', $error(fn () => $post('/applications', ['channel' => ['x']] + $base)));

// 進捗
$path = "/applications/{$a['id']}";
check('面接へ進む(送らない項目はそのまま)', ['interviewed', 'chatgpt'], (function () use ($post, $path) {
    $r = $post($path, ['interviewed_on' => '2026-08-10'])['application'];
    return [$r['stage'], $r['known_via']];
})());
check('段階の前後が逆', '内定の日付が面接より前になっています', $error(fn () => $post($path, ['offered_on' => '2026-08-09'])));
check('定着は入社が先', '定着を入れる前に入社日を入れてください', $error(fn () => $post($path, ['retained_on' => '2026-12-01'])));
check('入社前の退職は不可', '退職は入社日が入っているときに選べます', $error(fn () => $post($path, ['outcome' => 'left', 'outcome_on' => '2026-09-01'])));
check('終了日は必須', '辞退の日付を入れてください', $error(fn () => $post($path, ['outcome' => 'withdrawn'])));
check('終了日は最後の進捗以後', '辞退の日付が最後の進捗より前になっています', $error(fn () => $post($path, ['outcome' => 'withdrawn', 'outcome_on' => '2026-08-09'])));
$post($path, ['offered_on' => '2026-08-20', 'joined_on' => '2026-08-31']);
check('入社後の辞退は不可', '入社後は辞退ではなく退職を選んでください', $error(fn () => $post($path, ['outcome' => 'withdrawn', 'outcome_on' => '2026-09-01'])));
check('3か月たつ前の定着は不可', '定着は入社から3か月たってから入れられます', $error(fn () => $post($path, ['retained_on' => '2026-11-29'])));
check('8/31入社は11/30で3か月(月末をまたがない)', 'retained', $post($path, ['retained_on' => '2026-11-30'])['application']['stage']);
check('空にすれば段階を戻せる', 'joined', $post($path, ['retained_on' => ''])['application']['stage']);
$post($path, ['retained_on' => '2026-11-30']);

// 面接日なしで入社(パートなど)、不採用
$post("/applications/{$c['id']}", ['joined_on' => '2026-08-15']);
$d = $post('/applications', ['applied_on' => '2026-09-05'] + $base)['application'];
check('不採用を記録しても段階は残る', ['applied', 'rejected'], (function () use ($post, $d) {
    $r = $post("/applications/{$d['id']}", ['outcome' => 'rejected', 'outcome_on' => '2026-09-06'])['application'];
    return [$r['stage'], $r['outcome']];
})());

// 集計
$s = $get('/applications/summary', ['from' => '2026-08', 'to' => '2026-09']);
check('後の段階に進んだ人は前の段階にも数える(削除・期間外は除く)', ['applied' => 3, 'interviewed' => 2, 'offered' => 2, 'joined' => 2, 'retained' => 1], $s['total']);
check('AIで知った応募', ['applied' => 1, 'interviewed' => 1, 'offered' => 1, 'joined' => 1, 'retained' => 1], $s['ai']);
check('経路別', [['自社サイト', 2], ['Indeed', 1]], array_map(fn ($r) => [$r['channel'], $r['applied']], $s['by_channel']));
check('応募がない月は0', 0, $get('/applications/summary', ['from' => '2026-01', 'to' => '2026-01'])['total']['joined']);
check('一覧は新しい順', ['2026-004', '2026-003', '2026-001'], array_column($get('/applications', ['from' => '2026-01'])['applications'], 'receipt_no'));
check('一覧の総数とページ', [4, 1], (function () use ($get) {
    $r = $get('/applications', ['limit' => '1', 'offset' => '1']);
    return [$r['total'], count($r['applications'])];
})());
check('月の形式', '月は YYYY-MM で指定してください', $error(fn () => $get('/applications', ['from' => '2026-13'])));
check('選択肢の店舗は自社の直営だけ', ['テスト店'], array_column($get('/applications/options')['stores'], 'name'));

// 他テナントからは見えない・変えられない
$other = new Applications($pdo, 'other', '2026-12-22');
check('他テナントの一覧は空', 0, $other->handle('GET', '/applications', [], [], 'x')['total']);
check('他テナントからの更新は見つからない', null, $other->handle('POST', $path, [], ['channel' => 'SNS'], 'x'));
check('他テナントからの削除は見つからない', null, $other->handle('POST', "{$path}/delete", [], [], 'x'));

// 記録
$log = $pdo->query("SELECT detail FROM audit_log WHERE action='application_update' ORDER BY id LIMIT 1")->fetchColumn();
check('変更の前後が残る', ['id' => $a['id'], 'before' => ['interviewed_on' => null], 'after' => ['interviewed_on' => '2026-08-10']], json_decode((string)$log, true));

// API経由(ログインとCSRF)
$api = new Api($pdo, 't1', sys_get_temp_dir());
$none = [];
$in = ['user' => 'admin', 'csrf' => 'tok'];
check('未ログインは401', 401, $api->handle('GET', '/applications', [], [], $none)['status']);
check('CSRFなしの登録は403', 403, $api->handle('POST', '/applications', [], $base, $in)['status']);
check('登録は200', 200, $api->handle('POST', '/applications', [], $base, $in, 'tok')['status']);
check('入力誤りは400', 400, $api->handle('POST', '/applications', [], [], $in, 'tok')['status']);
check('ない応募は404', 404, $api->handle('POST', '/applications/99999', [], [], $in, 'tok')['status']);
check('ないパスは404', 404, $api->handle('GET', '/applicationsx', [], [], $in)['status']);
