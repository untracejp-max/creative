<?php
declare(strict_types=1);

// 実DBが要るテスト(PipelineIntegrationTest と同じ条件)。質問・台帳はテスト内で用意する。
use Aio\Api;
use Aio\ManualImport;

$dsn = getenv('AIO_TEST_DSN');
if (!$dsn) {
    echo "(手動取り込みのテストは AIO_TEST_DSN 未設定のため省略)\n";
    return;
}
$pdo = new PDO($dsn, getenv('AIO_TEST_USER') ?: '', getenv('AIO_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $pdo->exec("TRUNCATE TABLE `{$t}`");
}
$pdo->exec("INSERT INTO tenants (id,name) VALUES ('m1','見本グループ')");
$pdo->exec("INSERT INTO question_sets (id,tenant_id,version,kind) VALUES (1,'m1','v1','measure')");
$pdo->exec("INSERT INTO questions (set_id,code,text) VALUES (1,'A1','質問1'),(1,'A2','質問2')");
$pdo->exec("INSERT INTO facts (tenant_id,code,value) VALUES ('m1','F1','月給20万円')");
$pdo->exec("INSERT INTO own_url_rules (tenant_id,kind,media,pattern) VALUES ('m1','prefix','自社サイト','own.example/')");

$answer = static fn (string $engine, string $q, array $over = []) => $over + ['engine' => $engine, 'question' => $q, 'text' => $q === 'A1' ? '質問1' : '質問2',
    'body' => '本文', 'fetched_on' => '2026-12-28', 'urls' => ['https://own.example/a', 'https://other.example/b'], 'appearance' => 'recommended',
    'competitors' => [['name' => '他社X', 'appearance' => 'mentioned']], 'facts' => [['code' => 'F1', 'verdict' => 'gap', 'reason' => '古い']]];
$data = ['month' => '2026-12', 'note' => '見本', 'engines' => ['chatgpt' => 'ChatGPT', 'muse' => 'Muse'], 'answers' => [
    $answer('chatgpt', 'A1'),
    $answer('chatgpt', 'A2', ['appearance' => 'absent', 'facts' => []]),
    $answer('muse', 'A1', ['urls' => ['https://other.example/b'], 'appearance' => 'mentioned']),
]];
$count = static fn (string $sql) => (int)$pdo->query($sql)->fetchColumn();
$metric = static fn (string $m, string $d, string $k) => array_map('intval', $pdo->query("SELECT numerator, denominator FROM metrics_monthly WHERE metric='{$m}' AND dimension='{$d}' AND dim_key='{$k}'")->fetch(PDO::FETCH_NUM) ?: []);
$fails = static function (callable $f): bool { try { $f(); return false; } catch (RuntimeException | InvalidArgumentException) { return true; } };

$import = new ManualImport($pdo, 'm1');
check('手動: 取り込んだ件数', 3, $import->import($data));
check('手動: 2回流しても増えない', [3, 3], [$import->import($data), $count('SELECT COUNT(*) FROM answers')]);
check('手動: runにテストの印', 1, $count("SELECT COUNT(*) FROM runs WHERE note LIKE 'TEST:manual%' AND status='done' AND cost_yen=0"));
check('手動: 回答すべてに印', 3, $count("SELECT COUNT(*) FROM answers WHERE model_version='manual-test'"));
check('手動: 表示率', [2, 3], $metric('presence', 'total', ''));
check('手動: 推薦', [1, 3], $metric('recommend', 'total', ''));
check('手動: 引用率は出典のある回答が分母', [1, 2], $metric('citation', 'total', ''));
check('手動: 引用率(AI別)', [0, 1], $metric('citation', 'engine', 'muse'));
check('手動: 不明URLのタスクは増やさない', 0, $count('SELECT COUNT(*) FROM unknown_urls'));
$session = ['user' => 'u', 'csrf' => 'c'];
$res = (new Api($pdo, 'm1', sys_get_temp_dir()))->handle('GET', '/answers', ['month' => '2026-12'], [], $session);
check('手動: APIで回答が読める', 3, count($res['body']['data']['answers']));

check('手動: 質問文が違えば止まり、前の結果は残る', [true, 3], [$fails(fn () => $import->import(['answers' => [$answer('chatgpt', 'A1', ['text' => '別の文'])]] + $data)), $count('SELECT COUNT(*) FROM answers')]);
check('手動: まとめて消せる', [3, 0, 0, 0, 0, 0], [$import->remove('2026-12'), $count('SELECT COUNT(*) FROM answers'), $count('SELECT COUNT(*) FROM citations'), $count('SELECT COUNT(*) FROM judgements'), $count('SELECT COUNT(*) FROM metrics_monthly'), $count('SELECT COUNT(*) FROM runs')]);

$pdo->exec("INSERT INTO runs (tenant_id,run_month,kind,status) VALUES ('m1','2026-12','measure','done')");
check('手動: 自動計測の月は上書きも削除もしない', [true, true, 1], [$fails(fn () => $import->import($data)), $fails(fn () => $import->remove('2026-12')), $count('SELECT COUNT(*) FROM runs')]);
