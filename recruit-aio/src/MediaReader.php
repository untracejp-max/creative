<?php
declare(strict_types=1);

namespace Aio;

/**
 * 1つの媒体の自社求人を、会社ページからたどって読む。
 * 少しでも読めないところがあれば errors に入れる(「ずれなし」と取り違えないため)。
 */
final class MediaReader
{
    /** 媒体ごとの、会社ページにある求人リンクの形。ここにない媒体・ホストには行かない。 */
    private const MEDIA = [
        'job-medley' => ['label' => 'ジョブメドレー', 'host' => 'https://job-medley.com', 'link' => '#["\'](?:https://job-medley\.com)?(/hs/\d+)/?["\'?\#]#'],
        'engage' => ['label' => 'engage', 'host' => 'https://en-gage.net', 'link' => '#["\'](?:https://en-gage\.net)?(/[\w-]+/work_\d+)/?["\'?\#]#'],
    ];
    private const MAX_PAGES = 200;
    private const TIMEOUT_SECONDS = 30;

    /** @param \Closure(int):void $sleep */
    public function __construct(
        private readonly HttpClient $http,
        private readonly SalaryJudge $judge,
        private readonly \Closure $sleep,
        private readonly int $waitSeconds,
        private readonly string $userAgent,
    ) {
    }

    public static function label(string $media): string
    {
        return self::MEDIA[$media]['label'] ?? throw new \InvalidArgumentException("知らない媒体です: {$media}");
    }

    /**
     * @param list<string> $companyUrls
     * @return array{findings:array<string,array<string,mixed>>,errors:list<string>,pages:int,judged:int,skipped:int}
     */
    public function read(string $media, array $companyUrls, int $minPages): array
    {
        $result = ['findings' => [], 'errors' => [], 'pages' => 0, 'judged' => 0, 'skipped' => 0];
        try {
            $urls = $this->jobUrls($media, $companyUrls);
            $result['pages'] = count($urls);
            if (count($urls) < $minPages) {
                $result['errors'][] = '求人が' . count($urls) . "件しか見つかりません(想定は{$minPages}件以上)";
            }
            if (count($urls) > self::MAX_PAGES) {
                throw new \RuntimeException('求人が多すぎます(' . count($urls) . '件)');
            }
            foreach ($urls as $url) {
                $result = $this->readJob($url, $result);
            }
        } catch (\RuntimeException $e) {
            // 断られた・つながらないときは、その媒体への接続をそこでやめる
            $result['errors'][] = $e->getMessage();
        }
        if ($result['judged'] === 0 && $result['errors'] === []) {
            $result['errors'][] = '給与を比べられた求人が0件です';
        }
        return $result;
    }

    /** @param list<string> $companyUrls @return list<string> */
    private function jobUrls(string $media, array $companyUrls): array
    {
        self::label($media);
        ['host' => $host, 'link' => $link] = self::MEDIA[$media];
        $paths = [];
        foreach ($companyUrls as $url) {
            if (!str_starts_with($url, $host . '/')) {
                throw new \RuntimeException("会社ページのURLが媒体と合いません: {$url}");
            }
            preg_match_all($link, $this->get($url), $m);
            $paths = [...$paths, ...$m[1]];
        }
        return array_map(static fn (string $p): string => "{$host}{$p}/", array_values(array_unique($paths)));
    }

    /** @param array<string,mixed> $result @return array<string,mixed> */
    private function readJob(string $url, array $result): array
    {
        $page = JobPage::parse($this->get($url));
        if ($page->title === null) {
            return ['errors' => [...$result['errors'], "求人名が読めません: {$url}"]] + $result;
        }
        if (!$this->judge->covers($page)) {
            // 職種はわかるのに形態も給与も読めないのは、対象外ではなく読み取りの失敗
            return $page->role !== null && $page->emp === null
                ? ['errors' => [...$result['errors'], "給与が読めません: {$url}"]] + $result
                : ['skipped' => $result['skipped'] + 1] + $result;
        }
        if ($page->salary === null) {
            return ['errors' => [...$result['errors'], "給与が読めません: {$url}"]] + $result;
        }
        $findings = $result['findings'];
        foreach ($this->judge->judge($page) as $f) {
            $urls = [...($findings[$f['key']]['urls'] ?? []), $url];
            $findings = [$f['key'] => $f + ['urls' => $urls]] + $findings;
        }
        return ['findings' => $findings, 'judged' => $result['judged'] + 1] + $result;
    }

    private function get(string $url): string
    {
        ($this->sleep)($this->waitSeconds);
        $r = $this->http->request('GET', $url, ['User-Agent' => $this->userAgent], null, true, self::TIMEOUT_SECONDS);
        if ($r['status'] !== 200) {
            throw new \RuntimeException("ページを開けません(HTTP {$r['status']}): {$url}");
        }
        return $r['body'];
    }
}
