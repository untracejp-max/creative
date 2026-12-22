<?php
declare(strict_types=1);

use Aio\Api;

$dsn = getenv('AIO_TEST_DSN');
if (!$dsn) {
    return;
}
$pdo = new PDO($dsn, getenv('AIO_TEST_USER') ?: '', getenv('AIO_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $pdo->exec("TRUNCATE TABLE `{$t}`");
}
$storage = sys_get_temp_dir() . '/aio_api_test_' . bin2hex(random_bytes(4));
mkdir($storage);

$pdo->prepare('INSERT INTO users (tenant_id,login_id,password_hash) VALUES (?,?,?)')->execute(['t1', 'admin', password_hash('correct-horse-battery', PASSWORD_DEFAULT)]);
$pdo->prepare('INSERT INTO users (tenant_id,login_id,password_hash) VALUES (?,?,?)')->execute(['other', 'admin', password_hash('other-tenant-pass', PASSWORD_DEFAULT)]);
$ins = $pdo->prepare("INSERT INTO metrics_monthly (tenant_id,run_month,metric,dimension,dim_key,numerator,denominator) VALUES (?,?,?,?,?,?,?)");
$ins->execute(['t1', '2026-12', 'presence', 'total', '', 30, 100]);
$ins->execute(['t1', '2026-11', 'presence', 'total', '', 20, 100]);
$ins->execute(['other', '2026-12', 'presence', 'total', '', 99, 100]);   // 他テナント(見えてはいけない)

$api = new Api($pdo, 't1', $storage);
$s = [];

check('未ログインは401', 401, $api->handle('GET', '/metrics', [], [], $s)['status']);
check('誤パスワードは401', 401, $api->handle('POST', '/login', [], ['login_id' => 'admin', 'password' => 'wrong-password-x'], $s, '', '1.1.1.1')['status']);
check('他テナントのパスワードでは入れない', 401, $api->handle('POST', '/login', [], ['login_id' => 'admin', 'password' => 'other-tenant-pass'], $s, '', '1.1.1.1')['status']);

$login = $api->handle('POST', '/login', [], ['login_id' => 'admin', 'password' => 'correct-horse-battery'], $s, '', '2.2.2.2');
check('ログイン成功', 200, $login['status']);
check('CSRFトークンが発行される', true, strlen((string)$login['body']['data']['csrf']) === 32);

$m = $api->handle('GET', '/metrics', ['month' => '2026-12'], [], $s);
check('指標は自テナントのみ', [30, 100], [$m['body']['data']['metrics'][0]['numerator'], $m['body']['data']['metrics'][0]['denominator']]);
check('前月も返る(母数つき)', 20, $m['body']['data']['previous'][0]['numerator']);
check('月省略は最新月', '2026-12', $api->handle('GET', '/metrics', [], [], $s)['body']['data']['month']);
check('月の形式が不正は400', 400, $api->handle('GET', '/metrics', ['month' => "2026-12' OR 1=1"], [], $s)['status']);

// パスワード変更
check('CSRFなしのパスワード変更は403', 403, $api->handle('POST', '/password', [], ['current_password' => 'correct-horse-battery', 'new_password' => 'new-password-1234'], $s, '')['status']);
check('現在のパスワードが違うと403', 403, $api->handle('POST', '/password', [], ['current_password' => 'wrong-password-x', 'new_password' => 'new-password-1234'], $s, $s['csrf'])['status']);
check('12文字未満は400', 400, $api->handle('POST', '/password', [], ['current_password' => 'correct-horse-battery', 'new_password' => 'short'], $s, $s['csrf'])['status']);
check('パスワード変更は成功', 200, $api->handle('POST', '/password', [], ['current_password' => 'correct-horse-battery', 'new_password' => 'new-password-1234'], $s, $s['csrf'])['status']);
$sx = [];
check('変更後、新パスワードでログインできる', 200, $api->handle('POST', '/login', [], ['login_id' => 'admin', 'password' => 'new-password-1234'], $sx, '', '5.5.5.5')['status']);
check('変更後、旧パスワードでは入れない', 401, $api->handle('POST', '/login', [], ['login_id' => 'admin', 'password' => 'correct-horse-battery'], $sx, '', '5.5.5.5')['status']);
$api->handle('POST', '/password', [], ['current_password' => 'new-password-1234', 'new_password' => 'correct-horse-battery'], $sx, $sx['csrf']);   // 以降のテストのため元に戻す

check('CSRFなしのログアウトは403', 403, $api->handle('POST', '/logout', [], [], $s, '')['status']);
check('CSRF付きのログアウトは成功しセッションが空', [200, []], (function () use ($api, &$s) {
    $r = $api->handle('POST', '/logout', [], [], $s, $s['csrf']);
    return [$r['status'], $s];
})());

// ロックアウト(5回失敗)
$s2 = [];
for ($i = 0; $i < 5; $i++) {
    $api->handle('POST', '/login', [], ['login_id' => 'admin', 'password' => 'wrong-password-x'], $s2, '', '3.3.3.3');
}
check('5回失敗するとロックされ、正しいパスワードでも429', 429, $api->handle('POST', '/login', [], ['login_id' => 'admin', 'password' => 'correct-horse-battery'], $s2, '', '3.3.3.3')['status']);
check('別のIPからは入れる', 200, $api->handle('POST', '/login', [], ['login_id' => 'admin', 'password' => 'correct-horse-battery'], $s2, '', '4.4.4.4')['status']);

array_map('unlink', glob($storage . '/*') ?: []);
rmdir($storage);
