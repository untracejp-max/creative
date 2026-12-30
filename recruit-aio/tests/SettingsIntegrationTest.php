<?php
declare(strict_types=1);

use Aio\Api;
use Aio\NameJudge;
use Aio\Seeder;
use Aio\Settings;

$dsn = getenv('AIO_TEST_DSN');
if (!$dsn) {
    return;
}
$pdo = new PDO($dsn, getenv('AIO_TEST_USER') ?: '', getenv('AIO_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $pdo->exec("TRUNCATE TABLE `{$t}`");
}
$pdo->exec("INSERT INTO tenants (id,name) VALUES ('t1','テストグループ'),('other','他社')");
$pdo->exec("INSERT INTO question_sets (id,tenant_id,version,kind) VALUES (1,'t1','v1','measure'),(2,'other','v1','measure')");
$pdo->exec("INSERT INTO questions (id,set_id,code,qtype,area,text) VALUES (1,1,'A1','美容学生','長野市','計測済みの質問'),(2,1,'A2','美容学生','長野市','まだの質問'),(3,2,'A1','共通','長野市','他社の質問')");
$pdo->exec("INSERT INTO runs (id,tenant_id,run_month,kind) VALUES (1,'t1','2026-12','measure')");
$pdo->exec("INSERT INTO answers (id,run_id,question_id,engine_id,attempt,body) VALUES (1,1,1,'chatgpt',1,'回答')");
$pdo->exec("INSERT INTO judgements (answer_id,subject_kind,subject_name,appearance,method) VALUES (1,'competitor','旧サロン','mentioned','llm')");
$pdo->exec("INSERT INTO metrics_monthly (tenant_id,run_month,metric,dimension,dim_key,numerator,denominator) VALUES ('t1','2026-12','presence','competitor','旧サロン',1,1)");
$pdo->exec("INSERT INTO own_url_rules (tenant_id,kind,media,pattern) VALUES ('t1','prefix','求人サイトA','jobs.example/corp/1/'),('t1','reprint','転載サイト','copy.example/')");

$settings = new Settings($pdo, 't1', '2026-12-30');
$post = static fn (string $path, array $body = []): ?array => $settings->handle('POST', "/settings/{$path}", $body, 'admin');
$get = static fn (string $section): array => array_column($settings->handle('GET', '/settings', [], 'admin')[$section], null, 'id');
$error = static function (callable $f): string {
    try {
        $f();
        return '(エラーなし)';
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
};

// プロンプト
$q = ['text' => '長野市で週休3日の美容室は?', 'qtype' => '中途スタイリスト', 'area' => '長野市'];
$new = $post('questions', $q);
check('足したプロンプトには番号がつき、計測の対象になる', ['U1', true, false], [$get('questions')[$new['id']]['code'], $get('questions')[$new['id']]['active'], $get('questions')[$new['id']]['answered']]);
check('同じプロンプトは足せない', '同じプロンプトがあります', $error(fn () => $post('questions', $q)));
check('空のプロンプトは足せない', 'プロンプトを入れてください', $error(fn () => $post('questions', ['text' => " \u{3000}"] + $q)));
$post('questions/2', ['text' => '直した質問']);
check('まだ計測していない文は、その番号のまま直す', ['A2', '直した質問', '長野市'], [$get('questions')[2]['code'], $get('questions')[2]['text'], $get('questions')[2]['area']]);
$r = $post('questions/1', ['text' => '書きかえた質問']);
check('計測済みの文を直すと、前の文は残して新しい番号にする', [true, '計測済みの質問', false, 'U2', '書きかえた質問', true], [
    $r['replaced'], $get('questions')[1]['text'], $get('questions')[1]['active'], $get('questions')[$r['id']]['code'], $get('questions')[$r['id']]['text'], $get('questions')[$r['id']]['active'],
]);
$post('questions/1/restore');
$post('questions/1', ['area' => '松本市']);
check('計測済みでも、文が同じなら番号は変わらない', ['松本市', true], [$get('questions')[1]['area'], $get('questions')[1]['active']]);
$post('questions/2/stop');
check('やめたプロンプトは残る', false, $get('questions')[2]['active']);
check('他社のプロンプトは見えず、直せない', [false, null], [isset($get('questions')[3]), $post('questions/3', ['text' => 'x'])]);
check('プロンプトは消せない', null, $post('questions/1/delete'));

// 候補 → 見直し → 固定
$c = $post('questions', ['text' => '候補の質問', 'qtype' => '共通', 'area' => '長野市', 'candidate' => '1']);
check('候補は、足しただけでは計測しない', [false, true], [$get('questions')[$c['id']]['active'], $get('questions')[$c['id']]['candidate']]);
check('候補と同じ文も足せない', '同じプロンプトがあります', $error(fn () => $post('questions', ['text' => '候補の質問', 'qtype' => '共通', 'area' => '長野市'])));
check('1問も選ばずには固定できない', '計測するプロンプトを選んでください', $error(fn () => $post('review', ['ids' => []])));
check('他社のプロンプトは固定できない', '見つからないプロンプトがあります。画面を読み直してください', $error(fn () => $post('review', ['ids' => [3]])));
$post('review', ['ids' => [1, $c['id']]]);
check('固定すると、選んだものだけを計測する', [1, $c['id']], array_values(array_keys(array_filter($get('questions'), fn ($q) => $q['active']))));
check('固定した候補は候補でなくなる', false, $get('questions')[$c['id']]['candidate']);
check('固定したものは消せない', null, $post("questions/{$c['id']}/delete"));
$c2 = $post('questions', ['text' => '要らない候補', 'qtype' => '共通', 'area' => '長野市', 'candidate' => '1']);
$post("questions/{$c2['id']}/delete");
check('候補は消せる', false, isset($get('questions')[$c2['id']]));

// 店舗
$s = $post('stores', ['name' => 'ange 新店', 'city' => '長野市', 'kana' => 'アンジュ、アンジュ新店']);
check('店舗を足せる。読み方は「、」で分ける', ['ange 新店', ['アンジュ', 'アンジュ新店'], true], [$get('stores')[$s['id']]['name'], $get('stores')[$s['id']]['kana'], $get('stores')[$s['id']]['active']]);
check('空白だけ違う店名は同じ店とみなす', '同じ名前の店舗があります', $error(fn () => $post('stores', ['name' => 'ange  新店', 'city' => '長野市'])));
check('ブランド名と店の名前を分けていない店名は断る', true, str_contains($error(fn () => $post('stores', ['name' => 'ange新店', 'city' => '長野市'])), '空白で分けて'));
$judge = fn (): array => (new NameJudge(Settings::storesForJudge($pdo, 't1', ['group_names' => ['テストグループ']])))->judge('ange 新店がおすすめです');
check('足した店舗は次の計測の名前判定に入る', true, $judge()['own']);
$post("stores/{$s['id']}/stop");
check('使わない店舗は名前判定に入らない', false, $judge()['own']);

// 競合
$c = $post('competitors', ['name' => '旧サロン', 'aliases' => "本店\n駅前店", 'sites' => 'https://www.salon.example/recruit/']);
check('競合のサイトはドメインにそろえる', [['本店', '駅前店'], ['salon.example']], [$get('competitors')[$c['id']]['aliases'], $get('competitors')[$c['id']]['sites']]);
$post("competitors/{$c['id']}", ['name' => '新サロン']);
check('競合の名前を直しても、過去の結果とつながる。ほかの項目は残る', ['新サロン', '新サロン', ['salon.example']], [
    $pdo->query('SELECT subject_name FROM judgements')->fetchColumn(), $pdo->query('SELECT dim_key FROM metrics_monthly')->fetchColumn(), $get('competitors')[$c['id']]['sites'],
]);
check('サイトの形でなければ断る', 'サイトは example.jp の形で入れてください', $error(fn () => $post('competitors', ['name' => '別サロン', 'sites' => 'なし'])));

// 自社URL
$url = ['kind' => 'prefix', 'media' => '自社サイト'];
$u = $post('urls', $url + ['pattern' => 'https://www.Own.example']);
check('URLは https や www を外し、ドメインだけなら / で終える', 'own.example/', $get('urls')[$u['id']]['pattern']);
check('同じURLは足せない', '同じURLが登録されています', $error(fn () => $post('urls', $url + ['pattern' => 'own.example/'])));
check('求人サイト全体は自社にできない', true, str_contains($error(fn () => $post('urls', $url + ['pattern' => 'jobs.example/'])), '他社のページ'));
check('URLの形でなければ断る', 'URLは example.jp/recruit/ の形で入れてください', $error(fn () => $post('urls', $url + ['pattern' => '採用ページ'])));
$post("urls/{$u['id']}/delete");
check('自社URLは消せる', false, isset($get('urls')[$u['id']]));

// グループ情報・採用目標・募集の状況
$profile = static fn (): array => json_decode(json_encode($settings->handle('GET', '/settings', [], 'admin')['profile']), true);
check('はじめは空で、入社は応募から数える', ['group' => null, 'goal' => null, 'recruit' => [], 'joined' => 0], $profile());
$post('group', ['name' => 'テスト', 'area' => '長野県', 'count_label' => '']);
$post('goal', ['target' => '36', 'hired' => '', 'due' => '2027-03']);
$post('recruit', ['store_id' => (string)$s['id'], 'role' => 'アイリスト', 'open' => '1']);
$post('recruit', ['store_id' => (string)$s['id'], 'role' => 'スタイリスト', 'open' => '1']);
$post('recruit', ['store_id' => (string)$s['id'], 'role' => 'アイリスト', 'open' => '0']);
check('それぞれ保存でき、ほかの設定を消さない', [['name' => 'テスト', 'area' => '長野県', 'count_label' => null], ['target' => 36, 'hired' => null, 'due' => '2027-03'], [$s['id'] => ['スタイリスト']]], [$profile()['group'], $profile()['goal'], $profile()['recruit']]);
check('エリアの形を確かめる', 'エリアは「長野県」の形で入れてください', $error(fn () => $post('group', ['name' => 'テスト', 'area' => '長野', 'count_label' => ''])));
check('人数は数字だけ', '採りたい人数は0〜9999の数字で入れてください', $error(fn () => $post('goal', ['target' => '-1', 'due' => '2027-03'])));
check('知らない店舗の募集は変えられない', '店舗と職種を選んでください', $error(fn () => $post('recruit', ['store_id' => '9999', 'role' => 'アイリスト', 'open' => '1'])));

// 地域
$g = $post('regions', ['name' => '北部', 'cities' => '長野市、千曲市', 'target' => 'salon', 'rivals' => '']);
$region = static fn (): array => $get('regions')[$g['id']];
check('地域を足せる。競合は空でもよい', ['北部', ['長野市', '千曲市'], 'salon', []], [$region()['name'], $region()['cities'], $region()['target'], $region()['rivals']]);
check('市町村が空の地域は足せない', '市町村を入れてください', $error(fn () => $post('regions', ['name' => '空', 'cities' => '', 'target' => 'salon'])));
check('市町村の形を確かめる', '市町村は「長野市」の形で入れてください', $error(fn () => $post('regions', ['name' => '中部', 'cities' => '松本', 'target' => 'salon'])));
check('1つの市町村は1つの地域にだけ入る', '長野市は「北部」に入っています', $error(fn () => $post('regions', ['name' => '別', 'cities' => '長野市', 'target' => 'eye'])));
check('同じ名前の地域は足せない', '同じ名前の地域があります', $error(fn () => $post('regions', ['name' => '北部', 'cities' => '松本市', 'target' => 'salon'])));
check('知らない相手は選べない', '比べる相手を選んでください', $error(fn () => $post('regions', ['name' => '中部', 'cities' => '松本市', 'target' => 'x'])));
check('地域の競合は3社まで', '競合は3社までです', $error(fn () => $post("regions/{$g['id']}", ['rivals' => 'A、B、C、D'])));
$rival = $post('competitors', ['name' => '地域サロン', 'aliases' => '', 'sites' => '']);
$post("regions/{$g['id']}", ['rivals' => '地域サロン、よその店']);
$post("competitors/{$rival['id']}", ['name' => '地域サロン改']);
check('競合の改名は地域にも及ぶ', ['地域サロン改', 'よその店'], $region()['rivals']);
$pdo->exec("INSERT INTO regions (id,tenant_id,name,cities_json) VALUES (900,'other','他社の地域','[]')");
check('他社の地域は見えず、消せない', [false, null], [isset($get('regions')[900]), $post('regions/900/delete')]);
$post("regions/{$g['id']}/delete");
check('地域は消せる', false, isset($get('regions')[$g['id']]));

// 採用の事実
$f = $post('facts', ['grp' => '新卒', 'topic' => '初任給', 'value' => '月給24万円', 'use_in_chat' => '0']);
check('確認済みにするまでチャットには使わない', false, $get('facts')[$f['id']]['use_in_chat']);
$post("facts/{$f['id']}", ['value' => '月給25万円', 'use_in_chat' => '1']);
check('確認済みにすると、確認日が入る', ['月給25万円', true, '2026-12-30'], [$get('facts')[$f['id']]['value'], $get('facts')[$f['id']]['use_in_chat'], $get('facts')[$f['id']]['checked_on']]);

$pdo->exec("INSERT INTO facts (tenant_id,code,grp,topic,value) VALUES ('t1','F37','定着','非公開の項目','x')");
check('公開しない情報は返さない', false, in_array('非公開の項目', array_column($get('facts'), 'topic'), true));

// 共通
check('知らない項目は断る', '登録できない項目が含まれています', $error(fn () => $post('stores', ['active' => 0])));
check('知らない設定は見つからない', [null, null], [$post('users', []), $post('stores/9999', ['name' => 'x'])]);
$log = $pdo->query("SELECT action, detail FROM audit_log ORDER BY id DESC LIMIT 1")->fetch();
check('変更の前後を記録する', ['settings_facts_update', '月給24万円', '月給25万円'], [$log['action'], json_decode($log['detail'], true)['before']['value'], json_decode($log['detail'], true)['after']['value']]);
$seedError = '';
try {
    (new Seeder($pdo, '/nonexistent'))->run('t1', 'テストグループ', 1, []);
} catch (RuntimeException $e) {
    $seedError = $e->getMessage();
}
check('画面で編集したあとは、seedで上書きしない', true, str_contains($seedError, '取り込みません'));

// API経由
$api = new Api($pdo, 't1', sys_get_temp_dir());
$session = ['user' => 'admin', 'csrf' => 'token'];
$none = [];
check('APIで読める', 200, $api->handle('GET', '/settings', [], [], $session)['status']);
check('ログインしていなければ読めない', 401, $api->handle('GET', '/settings', [], [], $none)['status']);
check('合言葉(CSRF)なしでは変えられない', 403, $api->handle('POST', '/settings/stores', [], [], $session)['status']);
check('入力の誤りは400', 400, $api->handle('POST', '/settings/stores', [], [], $session, 'token')['status']);
