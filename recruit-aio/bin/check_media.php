<?php
declare(strict_types=1);

/**
 * 媒体の給与が自社の募集要項とずれていないかを見て、改善タスクのボードに出す(月1回、cronから)。
 * 使い方: php bin/check_media.php [--dry-run]   (--dry-run は読むだけで、ボードにもメールにも出さない)
 * seed/media_check.json の terms_checked_on(規約を確認した日)が空の媒体には接続しない。
 */
require __DIR__ . '/bootstrap.php';

use Aio\{Config, Db, Http, MailNotifier, MediaBoard, MediaCheck, MediaReader, Notifier, SalaryJudge};

const DEFAULT_WAIT_SECONDS = 5;

$dryRun = in_array('--dry-run', $argv, true);
$settings = json_decode((string)file_get_contents(__DIR__ . '/../seed/media_check.json'), true, 512, JSON_THROW_ON_ERROR);
$http = new Http();
$reader = new MediaReader(
    $http,
    new SalaryJudge($settings['baseline']['salary']),
    static function (int $seconds): void { sleep($seconds); },
    max(1, (int)($settings['wait_seconds'] ?? DEFAULT_WAIT_SECONDS)),
    'recruit-aio-media-check/1.0',
);
if ($dryRun) {
    $board = null;
    $notifier = new class () implements Notifier {
        public function notify(string $subject, string $message): void
        {
            fwrite(STDERR, "{$subject}\n{$message}\n");
        }
    };
} else {
    $cfg = Config::load();
    $cfg->requireKeys(['notify_mail']);
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Tokyo')))->format('Y-m-d');
    $board = new MediaBoard(Db::connect($cfg), (string)$cfg->get('tenant_id'), $today);
    $notifier = new MailNotifier((string)$cfg->get('notify_mail'));
}
$r = (new MediaCheck($settings, $http, $reader, $board, $notifier))->run();
echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
exit($r['status'] === 'failed' ? 1 : 0);
