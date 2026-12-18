<?php
declare(strict_types=1);

namespace Aio;

/**
 * 出典URLの自社/転載/FC/除外/不明の判定。
 * 判定順: 除外(検索一覧) → 自社の前方一致 → 自社の完全一致 → 転載 → FC → 不明
 * 台帳(own_urls.json)の形のまま受け取る。元URLは呼び出し側が保存し、再判定できる。
 */
final class UrlClassifier
{
    public const OWN = 'own';
    public const REPRINT = 'reprint';
    public const FC = 'fc';
    public const EXCLUDED = 'excluded';
    public const UNKNOWN = 'unknown';

    /** クエリを残すパスと、残すキー */
    private const KEEP_QUERY = ['mugen-group.co.jp/recruit_ryusei/' => ['id', 'job']];

    /** @var list<array<string,mixed>> */
    private array $prefix = [];
    /** @var array<string,string> 正規化済みURL => 媒体 */
    private array $exact = [];
    /** @var list<array{media:string,match:string}> */
    private array $reprint = [];
    /** @var list<string> */
    private array $exclude = [];
    /** @var list<string> */
    private array $fc = [];

    /** @param array<string,mixed> $ledger own_urls.json を decode した配列 */
    public function __construct(array $ledger)
    {
        foreach ($ledger['own_prefix'] ?? [] as $p) {
            $p['match'] = self::normalize((string)$p['match']);
            $this->prefix[] = $p;
        }
        foreach ($ledger['own_sns'] ?? [] as $s) {
            $this->prefix[] = ['media' => '自社SNS', 'match' => self::normalize((string)$s)];
        }
        foreach ($ledger['own_exact'] ?? [] as $media => $urls) {
            foreach ($urls as $u) {
                $this->exact[rtrim(self::normalize((string)$u), '/')] = (string)$media;
            }
        }
        foreach ($ledger['reprint'] ?? [] as $r) {
            $this->reprint[] = ['media' => (string)$r['media'], 'match' => self::normalize((string)$r['match'])];
            if (!empty($r['punycode'])) {
                $this->reprint[] = ['media' => (string)$r['media'], 'match' => self::normalize((string)$r['punycode'])];
            }
        }
        foreach ($ledger['exclude_list_pages'] ?? [] as $e) {
            $this->exclude[] = self::normalize((string)$e, true);
        }
        foreach ($ledger['fc'] ?? [] as $f) {
            $this->fc[] = self::normalize((string)$f);
        }
    }

    /** 小文字化、http(s)・www除去、utm等のクエリ除去、フラグメント除去(keepFragment=falseのとき)。 */
    public static function normalize(string $url, bool $keepFragment = false): string
    {
        $u = strtolower(trim($url));
        $u = (string)preg_replace('#^https?://#', '', $u);
        $u = (string)preg_replace('#^www\.#', '', $u);
        $fragment = '';
        if (($pos = strpos($u, '#')) !== false) {
            $fragment = substr($u, $pos);
            $u = substr($u, 0, $pos);
        }
        $query = '';
        if (($pos = strpos($u, '?')) !== false) {
            $query = substr($u, $pos + 1);
            $u = substr($u, 0, $pos);
        }
        foreach (self::KEEP_QUERY as $path => $keys) {
            if (str_starts_with($u, $path) && $query !== '') {
                parse_str($query, $params);
                $kept = array_intersect_key($params, array_flip($keys));
                if ($kept !== []) {
                    $u .= '?' . http_build_query($kept);
                }
            }
        }
        return $keepFragment ? $u . $fragment : $u;
    }

    /** @return array{verdict:string,media:?string} */
    public function classify(string $rawUrl): array
    {
        $withFragment = self::normalize($rawUrl, true);
        $u = self::normalize($rawUrl);

        foreach ($this->exclude as $e) {
            if (str_starts_with($withFragment, $e) || str_starts_with($u, $e)) {
                return ['verdict' => self::EXCLUDED, 'media' => null];
            }
        }
        foreach ($this->prefix as $p) {
            if ($this->matchesPrefix($u, $p)) {
                return ['verdict' => self::OWN, 'media' => (string)$p['media']];
            }
        }
        $bare = rtrim($u, '/');
        if (isset($this->exact[$bare])) {
            return ['verdict' => self::OWN, 'media' => $this->exact[$bare]];
        }
        foreach ($this->reprint as $r) {
            if (str_starts_with($u, $r['match'])) {
                return ['verdict' => self::REPRINT, 'media' => $r['media']];
            }
        }
        foreach ($this->fc as $f) {
            if (str_starts_with($u, $f)) {
                return ['verdict' => self::FC, 'media' => null];
            }
        }
        return ['verdict' => self::UNKNOWN, 'media' => null];
    }

    /** @param array<string,mixed> $p */
    private function matchesPrefix(string $u, array $p): bool
    {
        $match = (string)$p['match'];
        if (!str_starts_with($u, $match)) {
            return false;
        }
        if (!empty($p['shop_ids'])) {
            $rest = substr($u, strlen($match));
            $ok = false;
            foreach ($p['shop_ids'] as $id) {
                if (preg_match('#^' . preg_quote((string)$id, '#') . '(?![0-9])#', $rest) === 1) {
                    $ok = true;
                    break;
                }
            }
            if (!$ok) {
                return false;
            }
        }
        if (!empty($p['regex_tail'])) {
            return preg_match('#' . $p['regex_tail'] . '#', rtrim($u, '/')) === 1;
        }
        return true;
    }
}
