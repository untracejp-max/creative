<?php
declare(strict_types=1);

use Aio\{HttpClient, JobPage, MediaBoard, MediaCheck, MediaReader, Notifier, SalaryJudge, Tasks};

// 合成したHTML(実ページの保存ではない)。金額・店名は架空
$html = static fn (string $h1, string $body): string => "<html><script>月給1円</script><header>月給999,999円</header><h1>{$h1}</h1><p>{$body}</p></html>";
$salary = static fn (string $h1, string $body): ?array => JobPage::parse($html($h1, $body))->salary;

$p = JobPage::parse($html('テスト店の<br>スタイリスト求人(正社員)', '給与 <b>月給</b> ２９０，０００円 〜 400,000円 最終更新日:2026/12/1'));
check('求人ページ: 職種・形態・給与・更新日', ['stylist', 'full', ['unit' => '月給', 'min' => 290000, 'max' => 400000], '2026-12-01'], [$p->role, $p->emp, $p->salary, $p->updatedOn]);
check('求人ページ: 万円の書き方', [['unit' => '月給', 'min' => 255000, 'max' => null], ['unit' => '月給', 'min' => 250000, 'max' => 300000]], [
    $salary('アシスタント(正社員)', '月給25.5万円〜'), $salary('アシスタント(正社員)', '月給25〜30万円'),
]);
check('求人ページ: 金額でない数字を上限にしない', null, $salary('スタイリスト(正社員)', '月給300,000円〜 4か月目より歩合')['max']);
check('求人ページ: パートは時給を読む', 1300, $salary('スタイリスト(パート)', '社員登用後は月給300,000円 時給1,300円')['min']);
check('求人ページ: 合同求人・新卒・対象外', ['mixed', 'graduate', 'graduate_high', null], array_map(
    static fn (string $t): ?string => JobPage::parse($html($t, ''))->role,
    ['スタイリスト・アシスタント', '新卒アシスタント', '新卒アシスタント(高校)', 'アイリスト'],
));
check('求人ページ: 形態は単位から補う、h1なしは読めない', ['part', null], [JobPage::parse($html('スタイリスト', '時給1,300円'))->emp, JobPage::parse('<p>月給1円</p>')->title]);

$baseline = [
    ['role' => 'スタイリスト', 'emp' => '正社員', 'unit' => '月給', 'min' => 300000],
    ['role' => 'スタイリスト', 'emp' => 'パート', 'unit' => '時給', 'min' => 1300, 'max' => 1500],
    ['role' => 'アシスタント', 'emp' => '正社員', 'unit' => '月給', 'min' => 240000],
    ['role' => 'アシスタント', 'emp' => 'パート', 'unit' => '時給', 'min' => 1120, 'max' => 1400],
];
$judge = new SalaryJudge($baseline);
$keys = static fn (string $h1, string $body): array => array_column($judge->judge(JobPage::parse($html($h1, $body))), 'key');
check('判定: 基準ちょうどはずれなし', [], $keys('スタイリスト(正社員)', '月給300,000円〜'));
check('判定: 下限が低い', ['stylist|full|min|295000'], $keys('スタイリスト(正社員)', '月給295,000円〜'));
check('判定: 上限が高い', ['assistant|part|max|1450'], $keys('アシスタント(パート)', '時給1,120円〜1,450円'));
check('判定: 合同求人は下限をアシスタント、上限をスタイリストと比べる', [], $keys('スタイリスト・アシスタント(パート)', '時給1,120円〜1,500円'));
check('判定: 業務委託は対象外', false, $judge->covers(JobPage::parse($html('スタイリスト(業務委託)', '月給1円'))));

// 媒体の読み取り(通信は差し替え)
$fakeHttp = static fn (array $pages): HttpClient => new class ($pages) implements HttpClient {
    public array $seen = [];
    public function __construct(private readonly array $pages)
    {
    }
    public function request(string $method, string $url, array $headers = [], ?string $body = null, bool $followRedirects = true, int $timeout = 90): array
    {
        $this->seen[] = $url;
        return ['status' => isset($this->pages[$url]) ? 200 : 403, 'body' => $this->pages[$url] ?? '', 'headers' => []];
    }
};
$company = 'https://job-medley.com/corporation/1/';
$job = static fn (int $id): string => "https://job-medley.com/hs/{$id}/";
$good = [
    $company => '<a href="/hs/1/">a</a><a href="/hs/1/?x=1">a</a><a href="https://job-medley.com/hs/2/">b</a><a href="/hs/3/">c</a><a href="https://example.com/hs/9/">x</a>',
    $job(1) => $html('スタイリスト(正社員)', '月給295,000円〜'), $job(2) => $html('スタイリスト(正社員)', '月給295,000円〜'), $job(3) => $html('アイリスト(正社員)', ''),
];
$waits = 0;
$sleep = static function (int $s) use (&$waits): void { $waits += $s; };
$read = static fn (HttpClient $http, int $min = 1): array => (new MediaReader($http, $judge, $sleep, 5, 'test'))->read('job-medley', [$company], $min);
$http = $fakeHttp($good);
$r = $read($http);
check('媒体: 同じずれは1件にまとめ、対象外は数だけ残す', [['stylist|full|min|295000'], [$job(1), $job(2)], [], 3, 2, 1], [array_keys($r['findings']), $r['findings']['stylist|full|min|295000']['urls'], $r['errors'], $r['pages'], $r['judged'], $r['skipped']]);
check('媒体: 重複と他サイトには行かず、毎回待つ', [[$company, $job(1), $job(2), $job(3)], 20], [$http->seen, $waits]);
check('媒体: 給与が空なら読み取りエラー', ["給与が読めません: {$job(1)}"], $read($fakeHttp([$job(1) => $html('スタイリスト(正社員)', '')] + $good))['errors']);
check('媒体: 形態も給与も読めないのもエラー', ["給与が読めません: {$job(1)}"], $read($fakeHttp([$job(1) => $html('スタイリスト', '')] + $good))['errors']);
check('媒体: 求人名が空なら読み取りエラー', ["求人名が読めません: {$job(1)}"], $read($fakeHttp([$job(1) => ''] + $good))['errors']);
check('媒体: 会社ページが空でも「ずれなし」にしない', ['求人が0件しか見つかりません(想定は1件以上)'], $read($fakeHttp([$company => '']))['errors']);
$denied = $fakeHttp([$company => $good[$company]]);
check('媒体: 断られたらそこでやめる', [["ページを開けません(HTTP 403): {$job(1)}"], 2], [$read($denied)['errors'], count($denied->seen)]);
check('媒体: 比べられた求人が0件ならエラー', ['給与を比べられた求人が0件です'], $read($fakeHttp([$company => '<a href="/hs/3/">', $job(3) => $good[$job(3)]]))['errors']);

// 全体: 規約の確認前・基準が古いとき
$notifier = new class () implements Notifier {
    public array $sent = [];
    public function notify(string $subject, string $message): void
    {
        $this->sent[] = $message;
    }
};
$source = 'https://example.jp/requirement/';
$run = static function (?string $checked, array $pages) use ($baseline, $source, $company, $fakeHttp, $judge, $sleep, $notifier): array {
    $settings = ['baseline' => ['source' => $source, 'salary' => $baseline], 'media' => ['job-medley' => ['company_urls' => [$company], 'min_pages' => 1, 'terms_checked_on' => $checked]]];
    $http = $fakeHttp($pages);
    $r = (new MediaCheck($settings, $http, new MediaReader($http, $judge, $sleep, 5, 'test'), null, $notifier))->run();
    return [$r['status'], count($http->seen), count($notifier->sent)];
};
$requirement = '月給300,000円～ 時給1,300円～ 時給1,500円 月給　240,000円～ 時給1,120円～';
check('全体: 規約の確認前はどこにも接続しない', ['nothing_to_do', 0, 0], $run(null, $good));
check('全体: 募集要項の金額が基準と違えば、比べずに知らせる', ['failed', 1, 1], $run('2026-12-26', $good + [$source => $requirement]));
$full = $requirement . ' 時給1,400円';
check('全体: そろっていれば読む', ['ok', 5, 1], $run('2026-12-26', $good + [$source => $full]));
check('全体: 読めなければ通知する', ['failed', 2, 2], $run('2026-12-26', [$source => $full]));

$dsn = getenv('AIO_TEST_DSN');
if (!$dsn) {
    return;
}
$pdo = new PDO($dsn, getenv('AIO_TEST_USER') ?: '', getenv('AIO_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
foreach (['tasks', 'media_findings', 'stores', 'audit_log'] as $t) {
    $pdo->exec("TRUNCATE TABLE `{$t}`");
}
$board = static fn (string $today = '2026-12-26'): MediaBoard => new MediaBoard($pdo, 't1', $today);
$apply = static fn (array $result, string $today): array => $board($today)->apply('job-medley', $company, $result);
$tasks = static fn (): array => (new Tasks($pdo, 't1'))->handle('GET', '/tasks', [], 'x')['tasks'];
$none = ['findings' => [], 'errors' => []];

check('ボード: 初めてのずれを未対応に足す', ['added' => 1, 'resolved' => 0, 'ongoing' => 0], $apply($r, '2026-12-26'));
check('ボード: 件名と状態', ['ジョブメドレー:スタイリスト正社員の下限が基準より低い', 'open'], [$tasks()[0]['title'], $tasks()[0]['status']]);
check('ボード: 翌月も同じなら増やさない', [['added' => 0, 'resolved' => 0, 'ongoing' => 1], 1], [$apply($r, '2027-01-26'), count($tasks())]);
check('ボード: 読めなかった月は終わらせない', 0, $apply(['errors' => ['x']] + $none, '2027-02-26')['resolved']);
check('ボード: 直ったら終わったに移す', [1, 'resolved', '2027-03-26'], [$apply($none, '2027-03-26')['resolved'], $tasks()[0]['status'], $tasks()[0]['status_on']]);
check('ボード: 直ったあとにまた出たら新しく足す', [1, 2], [$apply($r, '2027-04-26')['added'], count($tasks())]);
$open = array_values(array_filter($tasks(), static fn (array $t): bool => !$t['done']))[0]['id'];
(new Tasks($pdo, 't1'))->handle('POST', "/tasks/{$open}/delete", [], 'admin');
check('ボード: 人が消したずれは出し直さない', [0, 1], [$apply($r, '2027-05-26')['added'], count($tasks())]);

$file = ['format' => 'board-import-v1', 'tasks' => [
    ['title' => '手で確認した件', 'body' => '本文', 'column' => '未対応', 'source' => 'example.com', 'severity' => '高'],
    ['title' => '自動でも見つかる件', 'body' => '本文', 'column' => '未対応', 'source' => 'example.com', 'severity' => '中', 'media' => 'engage', 'key' => 'stylist|full|min|295000'],
]];
check('取り込み: 2回流しても増えない', [['added' => 2, 'existing' => 0], ['added' => 0, 'existing' => 2]], [$board()->import($file), $board()->import($file)]);
check('取り込み: 重要度は優先度になる', 'high', array_column($tasks(), 'priority', 'title')['手で確認した件']);
check('取り込み: キーのある件は自動チェックと二重にならない', 0, $board()->apply('engage', $company, $r)['added']);
$bad = ['format' => 'board-import-v1', 'tasks' => [$file['tasks'][0], ['title' => '列が違う', 'column' => 'なし', 'severity' => '?']]];
$bad['tasks'][0]['title'] = '一緒に取り消される件';
$before = count($tasks());
try {
    $board()->import($bad);
    $message = '(エラーなし)';
} catch (InvalidArgumentException $e) {
    $message = $e->getMessage();
}
check('取り込み: 途中で誤りがあれば1件も入れない', ['優先度を選んでください', $before], [$message, count($tasks())]);
