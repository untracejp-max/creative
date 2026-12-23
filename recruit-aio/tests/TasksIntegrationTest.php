<?php
declare(strict_types=1);

use Aio\Api;
use Aio\Tasks;

$dsn = getenv('AIO_TEST_DSN');
if (!$dsn) {
    return;
}
$pdo = new PDO($dsn, getenv('AIO_TEST_USER') ?: '', getenv('AIO_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
foreach (['tasks', 'stores', 'audit_log'] as $t) {
    $pdo->exec("TRUNCATE TABLE `{$t}`");
}
$pdo->exec("INSERT INTO stores (id,tenant_id,name,kind) VALUES (1,'t1','テスト店','direct'),(2,'t1','FC店','fc'),(3,'other','他社店','direct')");

$tasks = new Tasks($pdo, 't1', '2026-12-23');
$later = new Tasks($pdo, 't1', '2027-01-05');
$other = new Tasks($pdo, 'other', '2026-12-23');
$post = static fn (string $path, array $body = [], ?Tasks $as = null): ?array => ($as ?? $tasks)->handle('POST', $path, $body, 'admin');
$list = static fn (?Tasks $as = null): array => ($as ?? $tasks)->handle('GET', '/tasks', [], 'admin')['tasks'];
$error = static function (callable $f): string {
    try {
        $f();
        return '(エラーなし)';
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
};
$base = ['kind' => 'fix', 'priority' => 'mid', 'title' => '給与の表記をそろえる'];

// 登録
$a = $post('/tasks', $base + ['store_id' => '1', 'place' => ' 採用ページ ', 'due_on' => '2027-01-10'])['task'];
check('登録直後は未対応、店名つき、前後の空白は除く', ['open', false, 'テスト店', '採用ページ', '2026-12-23'], [$a['status'], $a['done'], $a['store_name'], $a['place'], $a['status_on']]);
$b = $post('/tasks', ['kind' => 'measure', 'priority' => 'high'] + $base)['task'];
check('店舗・期限・場所は空でよい', [null, null, null], [$b['store_id'], $b['due_on'], $b['place']]);
$c = $post('/tasks', $base)['task'];
check('優先度の高い順、同じなら期限のあるものが先', [$b['id'], $a['id'], $c['id']], array_column($list(), 'id'));

// 状態
$u = $post("/tasks/{$a['id']}", ['status' => 'resolved'], $later)['task'];
check('状態だけ変えられ、日付が入り、ほかは残る', ['resolved', true, '2027-01-05', '採用ページ'], [$u['status'], $u['done'], $u['status_on'], $u['place']]);
check('状態以外を変えても状態の日付は変わらない', '2027-01-05', $post("/tasks/{$a['id']}", ['priority' => 'low'])['task']['status_on']);
check('施策に「解決」はない', '状態を選び直してください', $error(fn () => $post("/tasks/{$b['id']}", ['status' => 'resolved'])));
check('種類を変えるときは合う状態が要る', '状態を選び直してください', $error(fn () => $post("/tasks/{$a['id']}", ['kind' => 'measure'])));
check('反映待ちは終わった扱いにしない', false, $post("/tasks/{$b['id']}", ['status' => 'waiting'])['task']['done']);
check('差なしは終わった扱い', true, $post("/tasks/{$b['id']}", ['status' => 'no_change'])['task']['done']);
$inColumns = array_merge(...array_column(Tasks::COLUMNS, 'statuses'));
check('どの状態も必ず1つの列に入る', [true, true], [
    array_diff(array_merge(...array_map('array_keys', array_values(Tasks::STATUSES))), $inColumns) === [], count($inColumns) === count(array_unique($inColumns)),
]);

// 入力の検査
check('知らない項目は断る', '登録できない項目が含まれています', $error(fn () => $post('/tasks', $base + ['tenant_id' => 'other'])));
check('やることは必須', 'やることを入れてください', $error(fn () => $post('/tasks', ['title' => '  '] + $base)));
check('文字数の上限', 'やることは100文字までです', $error(fn () => $post('/tasks', ['title' => str_repeat('あ', 101)] + $base)));
check('上限ちょうどは通る', 100, mb_strlen($post('/tasks', ['title' => str_repeat('あ', 100)] + $base)['task']['title'], 'UTF-8'));
check('種類は選択肢だけ', '種類を選んでください', $error(fn () => $post('/tasks', ['kind' => 'x'] + $base)));
check('存在しない日付', '期限の日付が正しくありません', $error(fn () => $post('/tasks', $base + ['due_on' => '2026-02-30'])));
check('FC店・他社店は選べない', ['店舗を選び直してください', '店舗を選び直してください'], [$error(fn () => $post('/tasks', $base + ['store_id' => 2])), $error(fn () => $post('/tasks', $base + ['store_id' => 3]))]);
check('配列は断る', '入力の形式が正しくありません', $error(fn () => $post('/tasks', ['title' => ['x']] + $base)));

// ほかの会社のデータ・削除・記録
check('他社には見えず、変更も削除もできない', [[], null, null], [$list($other), $post("/tasks/{$a['id']}", ['title' => 'x'], $other), $post("/tasks/{$a['id']}/delete", [], $other)]);
check('削除すると一覧から消える', false, in_array($post("/tasks/{$c['id']}/delete")['deleted'], array_column($list(), 'id'), true));
check('削除後は変更も再削除もできない', [null, null], [$post("/tasks/{$c['id']}", ['title' => 'x']), $post("/tasks/{$c['id']}/delete")]);
$log = json_decode((string)$pdo->query("SELECT detail FROM audit_log WHERE action='task_update' ORDER BY id LIMIT 1")->fetchColumn(), true);
check('変更の前後が記録に残る', [['status' => 'open'], ['status' => 'resolved']], [$log['before'], $log['after']]);

// API 経由
$api = new Api($pdo, 't1', sys_get_temp_dir());
$none = [];
check('ログインなしは401', 401, $api->handle('GET', '/tasks', [], [], $none)['status']);
$session = ['user' => 'admin', 'csrf' => 'tok'];
check('CSRFなしの登録は403', 403, $api->handle('POST', '/tasks', [], $base, $session)['status']);
check('CSRFつきの登録は200', 200, $api->handle('POST', '/tasks', [], $base, $session, 'tok')['status']);
check('入力の誤りは400', 400, $api->handle('POST', '/tasks', [], ['title' => ''] + $base, $session, 'tok')['status']);
check('ないタスクは404', 404, $api->handle('POST', '/tasks/99999', [], ['title' => 'x'], $session, 'tok')['status']);
