<?php
declare(strict_types=1);

use Aio\Api;
use Aio\Ledger;

$dsn = getenv('AIO_TEST_DSN');
if (!$dsn) {
    return;
}
$pdo = new PDO($dsn, getenv('AIO_TEST_USER') ?: '', getenv('AIO_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $pdo->exec("TRUNCATE TABLE `{$t}`");
}

$l = new Ledger($pdo, 't1');
$other = new Ledger($pdo, 'other');
$l->record('2026-12', 'measure', 'openai', 'm', 1500.0);
$l->record('2026-12', 'judge', 'openai', 'j', 100.0);
$l->record('2026-12', 'chat', 'anthropic', 'c', 400.0, 1000, 500);
$l->record('2027-01', 'chat', 'anthropic', 'c', 999.0);
$other->record('2026-12', 'chat', 'anthropic', 'c', 7777.0);   // 他テナント

check('月の合計は用途をまたいで合算', 2000.0, $l->monthTotal('2026-12'));
check('他の月・他テナントは混ざらない', 999.0, $l->monthTotal('2027-01'));
check('用途別', ['measure' => 1500.0, 'judge' => 100.0, 'chat' => 400.0, 'other' => 0.0], $l->byPurpose('2026-12'));

// 計測の予約(4,000円)を守る: 未完了の月、計測+判定で1,600使用済み → 予約の残り2,400
check('チャット可: 2,000 + 予約残2,400 < 10,000', true, $l->chatAllowed('2026-12', 10000.0, 4000.0, false));
$l->record('2026-12', 'chat', 'anthropic', 'c', 5700.0);   // 合計7,700
check('チャット不可: 7,700 + 予約残2,400 >= 10,000(計測の分を守る)', false, $l->chatAllowed('2026-12', 10000.0, 4000.0, false));
check('計測が完了していれば予約を解いてチャット可', true, $l->chatAllowed('2026-12', 10000.0, 4000.0, true));
$l->record('2026-12', 'chat', 'anthropic', 'c', 2300.0);   // 合計10,000
check('上限に達したら計測完了後でもチャット不可', false, $l->chatAllowed('2026-12', 10000.0, 4000.0, true));

try {
    $l->record('2026-12', 'chat', 'anthropic', 'c', -1.0);
    check('負の費用は拒否', true, false);
} catch (InvalidArgumentException) {
    check('負の費用は拒否', true, true);
}
try {
    $l->record('2026-12', 'unknown', 'x', null, 1.0);
    check('不明な用途は拒否', true, false);
} catch (InvalidArgumentException) {
    check('不明な用途は拒否', true, true);
}

// API: /usage
$pdo->prepare('INSERT INTO tenants (id,name,monthly_budget_yen) VALUES (?,?,?)')->execute(['t1', 'T', 10000]);
$pdo->prepare('INSERT INTO users (tenant_id,login_id,password_hash) VALUES (?,?,?)')->execute(['t1', 'admin', password_hash('correct-horse-battery', PASSWORD_DEFAULT)]);
$storage = sys_get_temp_dir() . '/aio_ledger_test_' . bin2hex(random_bytes(4));
mkdir($storage);
$api = new Api($pdo, 't1', $storage);
$s = [];
$api->handle('POST', '/login', [], ['login_id' => 'admin', 'password' => 'correct-horse-battery'], $s, '', '9.9.9.9');
$u = $api->handle('GET', '/usage', ['month' => '2026-12'], [], $s)['body']['data'];
check('usage: 上限と合計と用途別', [10000, 10000.0, 8400.0], [$u['limit_yen'], $u['total_yen'], $u['by_purpose']['chat']]);
check('usage: 不正な月は400', 400, $api->handle('GET', '/usage', ['month' => 'x'], [], $s)['status']);
array_map('unlink', glob($storage . '/*') ?: []);
rmdir($storage);
