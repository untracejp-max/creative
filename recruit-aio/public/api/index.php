<?php
declare(strict_types=1);

require __DIR__ . '/../../src/autoload.php';

use Aio\Api;
use Aio\Config;
use Aio\Db;
use Aio\OpenAccess;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

try {
    $cfg = Config::load();
    $pdo = Db::connect($cfg);
    $storage = __DIR__ . '/../../storage';

    session_name((string)$cfg->get('session_name', 'aio_session'));
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']),
        'samesite' => 'Strict',
        'path' => '/',
    ]);
    session_start();
    $_SESSION = OpenAccess::apply($_SESSION, is_file(__DIR__ . '/../../config/no_login'), $_SERVER);

    $path = '/' . trim((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH)), '/');
    $path = preg_replace('#^.*?/api(?=/)#', '', $path) ?: '/';
    $raw = file_get_contents('php://input') ?: '';
    $body = $raw !== '' ? (json_decode($raw, true) ?? []) : [];
    if (!is_array($body)) {
        $body = [];
    }

    $api = new Api($pdo, (string)$cfg->get('tenant_id'), $storage);
    $res = $api->handle(
        $_SERVER['REQUEST_METHOD'] ?? 'GET', $path, $_GET, $body, $_SESSION,
        (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''), (string)($_SERVER['REMOTE_ADDR'] ?? ''),
    );
    if (!empty($res['body']['data']['regenerate'])) {
        session_regenerate_id(true);   // 認証後はセッションIDを作り直す(固定化対策)
        unset($res['body']['data']['regenerate']);
    }
    http_response_code($res['status']);
    echo json_encode($res['body'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[aio-api] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'サーバーでエラーが起きました'], JSON_UNESCAPED_UNICODE);
}
