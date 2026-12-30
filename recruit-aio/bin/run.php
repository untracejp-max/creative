<?php
declare(strict_types=1);

/**
 * 月次の計測(cronから)。使い方: php bin/run.php [YYYY-MM] [--limit=N]
 * 月を省略すると今月。--limit は試し計測用(その回数だけAIを呼んで止まる)。
 * 失敗・上限到達は設定の通知先にメールする。再実行は続きから(二重に数えない)。
 */
require __DIR__ . '/bootstrap.php';

use Aio\{AppearanceJudge, Config, CostCalculator, Db, GeminiEngine, Http, MailNotifier, NameJudge, OpenAiEngine, Pipeline, Seeder, Settings, UrlClassifier};

$cfg = Config::load();
$cfg->requireKeys(['openai_api_key', 'gemini_api_key', 'judge_model', 'notify_mail', 'pricing']);
$month = date('Y-m');
$limit = null;
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--limit=')) {
        $limit = (int)substr($a, 8);
    } else {
        $month = $a;
    }
}

$pdo = Db::connect($cfg);
$tenant = (string)$cfg->get('tenant_id');
$http = new Http();
$engCfg = $cfg->get('engines');
$engines = [
    new OpenAiEngine($http, (string)$cfg->get('openai_api_key'), $engCfg['chatgpt']['model']),
    new GeminiEngine($http, (string)$cfg->get('gemini_api_key'), $engCfg['gemini']['model']),
];
$stores = json_decode((string)file_get_contents(__DIR__ . '/../seed/stores.json'), true, 512, JSON_THROW_ON_ERROR);
$comp = [];
foreach ($pdo->query("SELECT name, aliases_json FROM competitors WHERE active=1 AND tenant_id=" . $pdo->quote($tenant))->fetchAll() as $c) {
    $comp[$c['name']] = json_decode((string)$c['aliases_json'], true) ?: [];
}
$pipeline = new Pipeline(
    $pdo, $tenant, $engines,
    new AppearanceJudge($http, (string)$cfg->get('openai_api_key'), (string)$cfg->get('judge_model')),
    new CostCalculator($cfg->get('pricing')),
    (string)$cfg->get('judge_model'),
    new MailNotifier((string)$cfg->get('notify_mail')),
    new UrlClassifier(Seeder::ledgerFromDb($pdo, $tenant)),
    new NameJudge(Settings::storesForJudge($pdo, $tenant, $stores), (array)$cfg->get('ambiguous_brands', []), $comp),
    (int)$cfg->get('attempts_per_question', 3),
);
$r = $pipeline->runMeasure($month, $limit);
echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
exit($r['status'] === 'failed' ? 1 : 0);
