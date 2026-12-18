<?php
declare(strict_types=1);

// CLI専用の共通起動。Webから実行されないようにする。
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../src/autoload.php';
