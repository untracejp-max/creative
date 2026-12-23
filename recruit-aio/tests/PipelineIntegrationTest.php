<?php
declare(strict_types=1);

// 実DB(MariaDB)が要るテスト。AIO_TEST_DSN / AIO_TEST_USER / AIO_TEST_PASS がなければ飛ばす。
use Aio\AppearanceJudge;
use Aio\CostCalculator;
use Aio\Engine;
use Aio\EngineResult;
use Aio\HttpClient;
use Aio\NameJudge;
use Aio\Notifier;
use Aio\Pipeline;
use Aio\Seeder;
use Aio\UrlClassifier;

$dsn = getenv('AIO_TEST_DSN');
if (!$dsn || !is_file(__DIR__ . '/../seed/own_urls.json')) {
    echo "(統合テストは AIO_TEST_DSN 未設定のため省略)\n";
    return;
}
$pdo = new PDO($dsn, getenv('AIO_TEST_USER') ?: '', getenv('AIO_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $pdo->exec("TRUNCATE TABLE `{$t}`");
}

final class FakeEngine implements Engine
{
    public int $calls = 0;
    public function __construct(private string $id) {}
    public function id(): string { return $this->id; }
    public function model(): string { return 'fake'; }
    public function ask(string $question): EngineResult
    {
        $this->calls++;
        // 質問文の長さで答えを変える(決定的)。偶数なら自社名あり
        $own = strlen($question) % 2 === 0;
        $body = $own ? 'ange 中野店がおすすめです。' : '他の美容室を探しましょう。';
        $cites = $own ? ['https://relax-job.com/shop/547680/', 'https://jp.indeed.com/x'] : ['https://example.com/a'];
        return new EngineResult($body, $cites, 'fake-1', 1000, 500, 1, '{}');
    }
}
final class FakeJudgeHttp implements HttpClient
{
    public function request(string $method, string $url, array $headers = [], ?string $body = null, bool $followRedirects = true, int $timeout = 90): array
    {
        $payload = json_encode(['results' => [['name' => 'サンプル', 'appearance' => 'recommended', 'reason' => 'おすすめと明記']]], JSON_UNESCAPED_UNICODE);
        return ['status' => 200, 'headers' => [], 'body' => json_encode(['output' => [['content' => [['text' => $payload]]]], 'usage' => ['input_tokens' => 100, 'output_tokens' => 20]])];
    }
}
final class NullNotifier implements Notifier
{
    public array $sent = [];
    public function notify(string $subject, string $message): void { $this->sent[] = $subject; }
}

$seed = __DIR__ . '/../seed';
(new Seeder($pdo, $seed))->run('t1', 'サンプル', 10000, ['chatgpt' => ['label' => 'ChatGPT', 'model' => 'fake'], 'gemini' => ['label' => 'Gemini', 'model' => 'fake']]);
check('seed: 質問42問', 42, (int)$pdo->query("SELECT COUNT(*) FROM questions q JOIN question_sets s ON s.id=q.set_id WHERE s.kind='measure'")->fetchColumn());
check('seed: 台帳の再取り込みで重複しない', true, (function () use ($pdo, $seed) {
    $before = (int)$pdo->query('SELECT COUNT(*) FROM own_url_rules')->fetchColumn();
    (new Seeder($pdo, $seed))->run('t1', 'サンプル', 10000, []);
    return $before === (int)$pdo->query('SELECT COUNT(*) FROM own_url_rules')->fetchColumn() && $before > 100;
})());

$ledger = Seeder::ledgerFromDb($pdo, 't1');
$classifier = new UrlClassifier($ledger);
check('DB台帳から判定できる', 'own', $classifier->classify('https://relax-job.com/shop/547680/')['verdict']);

$stores = json_decode((string)file_get_contents($seed . '/stores.json'), true);
$notifier = new NullNotifier();
$engines = [new FakeEngine('chatgpt'), new FakeEngine('gemini')];
$make = static fn (array $e) => new Pipeline(
    $pdo, 't1', $e, new AppearanceJudge(new FakeJudgeHttp(), 'k', 'judge'),
    new CostCalculator(['yen_per_usd' => 150, 'models' => ['fake' => ['in' => 3, 'out' => 15, 'search_per_1k' => 10], 'judge' => ['in' => 0.5, 'out' => 2]]]),
    'judge', $notifier, $classifier, new NameJudge($stores, ['あっぷる']), 2, 0,
);

// 1) 通しで実行
$r = $make($engines)->runMeasure('2026-12');
check('実行が完了', 'done', $r['status']);
check('42問×2種×2回=168回答', 168, $r['answers']);
$totalRow = $pdo->query("SELECT numerator, denominator FROM metrics_monthly WHERE metric='presence' AND dimension='total'")->fetch();
check('母数(n)が保存される', 168, (int)$totalRow['denominator']);
check('出典URLの元が残る', true, (int)$pdo->query("SELECT COUNT(*) FROM citations WHERE url LIKE 'https://jp.indeed.com/%'")->fetchColumn() > 0);
check('不明URLがタスク元に入る', true, (int)$pdo->query('SELECT COUNT(*) FROM unknown_urls')->fetchColumn() >= 1);

// 2) 再実行しても二重に数えない
$callsBefore = $engines[0]->calls + $engines[1]->calls;
$cost1 = (float)$pdo->query('SELECT cost_yen FROM runs')->fetchColumn();
$r2 = $make($engines)->runMeasure('2026-12');
check('再実行で回答は増えない', 168, (int)$pdo->query('SELECT COUNT(*) FROM answers')->fetchColumn());
check('再実行でAIを呼ばない', $callsBefore, $engines[0]->calls + $engines[1]->calls);
check('再実行で費用が増えない', $cost1, (float)$pdo->query('SELECT cost_yen FROM runs')->fetchColumn());

// 3) 上限額で停止し、上限を上げると続きから(二重にならない)
$pdo->exec("UPDATE tenants SET monthly_budget_yen=2 WHERE id='t1'");
$e2 = [new FakeEngine('chatgpt'), new FakeEngine('gemini')];
$r3 = $make($e2)->runMeasure('2027-01');
check('上限で停止', 'stopped_budget', $r3['status']);
check('停止時に通知', true, in_array('月の上限に達したため停止', $notifier->sent, true));
$partial = (int)$pdo->query("SELECT COUNT(*) FROM answers a JOIN runs r ON r.id=a.run_id WHERE r.run_month='2027-01'")->fetchColumn();
check('停止時点の回答は保存されている', true, $partial > 0 && $partial < 168);
$pdo->exec("UPDATE tenants SET monthly_budget_yen=10000 WHERE id='t1'");
$r4 = $make($e2)->runMeasure('2027-01');
check('上限を上げると続きから完了', ['done', 168], [$r4['status'], $r4['answers']]);
check('続きからでも重複なし', 168, (int)$pdo->query("SELECT COUNT(*) FROM answers a JOIN runs r ON r.id=a.run_id WHERE r.run_month='2027-01'")->fetchColumn());

// 4) 台帳: 回答ごとの費用が計測+判定で台帳に入り、合計は runs と一致する
$ledger = new Aio\Ledger($pdo, 't1');
$by = $ledger->byPurpose('2026-12');
check('台帳: 計測と判定の費用が入る', true, $by['measure'] > 0 && $by['judge'] > 0);
check('台帳の合計 = 実行の費用合計', round((float)$pdo->query("SELECT cost_yen FROM runs WHERE run_month='2026-12'")->fetchColumn(), 2), round($ledger->monthTotal('2026-12'), 2));
// チャットの使用額も同じ上限に合算され、計測が上限で止まる
$ledger->record('2027-02', 'chat', 'anthropic', 'c', 9999.0);
$r5 = $make([new FakeEngine('chatgpt'), new FakeEngine('gemini')])->runMeasure('2027-02');
check('チャットで上限近くまで使うと計測は停止', 'stopped_budget', $r5['status']);
