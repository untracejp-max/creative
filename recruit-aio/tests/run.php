<?php
declare(strict_types=1);

// 依存なしの簡易テスト実行: php tests/run.php
require __DIR__ . '/../src/autoload.php';

$failures = 0;
$total = 0;

function check(string $name, mixed $expected, mixed $actual): void
{
    global $failures, $total;
    $total++;
    if ($expected !== $actual) {
        $failures++;
        fwrite(STDERR, "NG  {$name}\n    期待: " . json_encode($expected, JSON_UNESCAPED_UNICODE)
            . "\n    実際: " . json_encode($actual, JSON_UNESCAPED_UNICODE) . "\n");
    }
}

foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    require $file;
}

echo ($failures === 0 ? 'OK' : 'FAILED') . " {$total} checks, {$failures} failures\n";
exit($failures === 0 ? 0 : 1);
