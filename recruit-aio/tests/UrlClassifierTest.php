<?php
declare(strict_types=1);

use Aio\UrlClassifier;

if (!is_file(__DIR__ . '/../seed/own_urls.json')) {
    echo "(seedがないためURL判定テストを省略)\n";
    return;
}
$ledger = json_decode((string)file_get_contents(__DIR__ . '/../seed/own_urls.json'), true, 512, JSON_THROW_ON_ERROR);
$c = new UrlClassifier($ledger);

// 台帳のURL一覧 → 期待どおりに判定されるか(受け入れ基準P1の表)
$cases = [
    ['https://www.mugen-group.co.jp/recruit/', 'own'],
    ['https://mugen-group.co.jp/recruit_ryusei/?id=12&utm_source=x', 'own'],
    ['https://ange-mugen.net/shop/', 'own'],
    ['https://relax-job.com/shop/547680/', 'own'],
    ['https://relax-job.com/shop/999999/', 'unknown'],          // 台帳にない店舗ID
    ['https://relax-job.com/client/12270/', 'own'],
    ['https://relax-job.com/search/?area=nagano', 'excluded'],  // 検索一覧は数えない
    ['https://job-medley.com/hs/743631/', 'own'],               // 完全一致(求人ID)
    ['https://job-medley.com/hs/000000/', 'unknown'],
    ['https://job-medley.com/hs/search?x=1', 'excluded'],
    ['https://job-medley.com/facility/319439/', 'own'],
    ['https://qjnavi.jp/job/71300800012', 'own'],                // regex_tail
    ['https://qjnavi.jp/job/9990000012', 'unknown'],
    ['https://jp.indeed.com/viewjob?jk=abc', 'unknown'],        // indeed.com/ 前方一致のみ(jp.は別ホスト)
    ['https://indeed.com/viewjob?jk=abc', 'reprint'],
    ['https://hellowork.careers/x', 'reprint'],
    ['https://apple-biyou.com/staff', 'fc'],
    ['https://ange-recruit.jp/', 'unknown'],                    // 他社扱い
    ['https://example.com/', 'unknown'],
    ['https://instagram.com/mugen_group?igsh=1', 'own'],
];
foreach ($cases as [$url, $expected]) {
    check("classify {$url}", $expected, $c->classify($url)['verdict']);
}

check('media: relax-job', 'リジョブ', $c->classify('https://relax-job.com/client/12270/')['media']);
check('normalize: utm除去', 'mugen-group.co.jp/recruit/', UrlClassifier::normalize('HTTPS://WWW.Mugen-Group.co.jp/recruit/?utm_source=a'));
check('normalize: 求人のidとjobは残す', 'mugen-group.co.jp/recruit_ryusei/?id=3&job=5',
    UrlClassifier::normalize('https://mugen-group.co.jp/recruit_ryusei/?utm=x&id=3&job=5'));
