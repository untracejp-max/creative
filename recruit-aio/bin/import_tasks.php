<?php
declare(strict_types=1);

// 使い方: php bin/import_tasks.php ファイル.json   (board-import-v1 を改善タスクのボードに取り込む。2回流しても増えない)
require __DIR__ . '/bootstrap.php';

use Aio\{Config, Db, MediaBoard};

$file = $argv[1] ?? '';
if (!is_file($file)) {
    fwrite(STDERR, "取り込むファイルを指定してください\n");
    exit(1);
}
$cfg = Config::load();
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Tokyo')))->format('Y-m-d');
$board = new MediaBoard(Db::connect($cfg), (string)$cfg->get('tenant_id'), $today);
$r = $board->import(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
echo "追加 {$r['added']}件、取り込み済み {$r['existing']}件\n";
