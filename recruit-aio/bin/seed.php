<?php
declare(strict_types=1);

// 使い方: php bin/seed.php   (seed/*.json を取り込む。jsonを差し替えて再実行すれば更新される)
require __DIR__ . '/bootstrap.php';

$cfg = Aio\Config::load();
$pdo = Aio\Db::connect($cfg);
$engines = $cfg->get('engines', []);
(new Aio\Seeder($pdo, __DIR__ . '/../seed'))->run(
    (string)$cfg->get('tenant_id'),
    (string)$cfg->get('tenant_name', 'MUGEN GROUP'),
    (int)$cfg->get('budget_yen'),
    $engines,
);
echo "seedを取り込みました\n";
