<?php
declare(strict_types=1);

// 使い方: AIO_NEW_PASSWORD='...' php bin/create_user.php ログインID
// パスワードは引数にせず環境変数で渡す(シェル履歴・プロセス一覧に残さない)。12文字以上。
require __DIR__ . '/bootstrap.php';

$loginId = $argv[1] ?? '';
$password = (string)getenv('AIO_NEW_PASSWORD');
if ($loginId === '' || strlen($password) < 12) {
    fwrite(STDERR, "ログインIDと、環境変数 AIO_NEW_PASSWORD(12文字以上)が必要です\n");
    exit(1);
}
$cfg = Aio\Config::load();
$pdo = Aio\Db::connect($cfg);
$pdo->prepare('INSERT INTO users (tenant_id,login_id,password_hash) VALUES (?,?,?) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)')
    ->execute([$cfg->get('tenant_id'), $loginId, password_hash($password, PASSWORD_DEFAULT)]);
echo "ユーザー {$loginId} を登録しました\n";
