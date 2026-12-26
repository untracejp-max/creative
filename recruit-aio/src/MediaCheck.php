<?php
declare(strict_types=1);

namespace Aio;

/** 媒体のずれの自動チェック全体。基準が今も正しいかを確かめ、規約を確認した媒体だけを読む。 */
final class MediaCheck
{
    /** @param array<string,mixed> $settings seed/media_check.json */
    public function __construct(
        private readonly array $settings,
        private readonly HttpClient $http,
        private readonly MediaReader $reader,
        private readonly ?MediaBoard $board,
        private readonly Notifier $notifier,
    ) {
    }

    /** @return array<string,mixed> board が null のときは読むだけで、ボードには書かない */
    public function run(): array
    {
        $targets = array_filter($this->settings['media'], static fn (array $m): bool => ($m['terms_checked_on'] ?? null) !== null);
        $summary = ['status' => 'ok', 'not_allowed_yet' => array_keys(array_diff_key($this->settings['media'], $targets)), 'media' => []];
        if ($targets === []) {
            return ['status' => 'nothing_to_do'] + $summary;
        }
        $stale = $this->staleBaseline();
        if ($stale !== null) {
            $this->notifier->notify('媒体チェック:読み取りエラー', $stale);
            return ['status' => 'failed', 'error' => $stale] + $summary;
        }
        $errors = [];
        foreach ($targets as $media => $m) {
            $result = $this->reader->read($media, $m['company_urls'], (int)$m['min_pages']);
            $board = $this->board?->apply($media, $m['company_urls'][0], $result);
            $summary['media'][$media] = ['board' => $board] + $result;
            foreach ($result['errors'] as $e) {
                $errors[] = MediaReader::label($media) . ':' . $e;
            }
        }
        if ($errors !== []) {
            $this->notifier->notify('媒体チェック:読み取りエラー', "読めなかったところがあります。媒体の画面が変わった可能性があります。\n\n" . implode("\n", $errors));
            return ['status' => 'failed'] + $summary;
        }
        return $summary;
    }

    /** 自社の募集要項に基準の金額が載っていなければ、古い基準で比べないように止める。 */
    private function staleBaseline(): ?string
    {
        $url = (string)$this->settings['baseline']['source'];
        try {
            $r = $this->http->request('GET', $url);
        } catch (\RuntimeException $e) {
            return "自社の募集要項を開けません: {$e->getMessage()}";
        }
        if ($r['status'] !== 200) {
            return "自社の募集要項を開けません(HTTP {$r['status']}): {$url}";
        }
        $text = JobPage::text($r['body']);
        foreach ($this->settings['baseline']['salary'] as $b) {
            foreach (array_intersect_key($b, ['min' => 1, 'max' => 1]) as $yen) {
                if (preg_match('/' . $b['unit'] . ' ?' . number_format((int)$yen) . '円/u', $text) !== 1) {
                    return "基準の{$b['role']}({$b['emp']}) {$b['unit']}" . number_format((int)$yen) . '円が、自社の募集要項に見つかりません。募集要項が変わったなら seed/media_check.json を直してください。';
                }
            }
        }
        return null;
    }
}
