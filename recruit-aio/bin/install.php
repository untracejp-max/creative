<?php
declare(strict_types=1);

// 使い方: php bin/install.php   (スキーマを作る。何度流しても安全)
require __DIR__ . '/bootstrap.php';

$cfg = Aio\Config::load();
$pdo = Aio\Db::connect($cfg);
$sql = (string)file_get_contents(__DIR__ . '/../sql/schema.sql');
foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
    $pdo->exec($stmt);
}
echo "スキーマを作成しました\n";
