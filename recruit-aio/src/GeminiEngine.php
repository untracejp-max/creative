<?php
declare(strict_types=1);

namespace Aio;

/** Gemini(Google検索連携)。出典はリダイレクトURLなので実URLへ展開する。 */
final class GeminiEngine implements Engine
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $id = 'gemini',
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function ask(string $question): EngineResult
    {
        $payload = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $question]]]],
            'tools' => [['google_search' => new \stdClass()]],
        ];
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($this->model) . ':generateContent';
        $res = $this->http->request('POST', $url, [
            'x-goog-api-key' => $this->apiKey,
            'Content-Type' => 'application/json',
        ], json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        if ($res['status'] >= 400) {
            throw new \RuntimeException("Gemini {$res['status']}: " . mb_substr($res['body'], 0, 300));
        }
        $parsed = self::parse($res['body'], $this->model);
        return new EngineResult(
            $parsed->body,
            array_map(fn (string $u) => $this->resolveRedirect($u), $parsed->citations),
            $parsed->modelVersion,
            $parsed->inputTokens,
            $parsed->outputTokens,
            $parsed->searchCalls,
            $parsed->rawJson,
        );
    }

    public static function parse(string $json, string $fallbackModel): EngineResult
    {
        $d = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $cand = $d['candidates'][0] ?? [];
        $text = '';
        foreach ($cand['content']['parts'] ?? [] as $p) {
            $text .= (string)($p['text'] ?? '');
        }
        $urls = [];
        foreach ($cand['groundingMetadata']['groundingChunks'] ?? [] as $ch) {
            if (!empty($ch['web']['uri'])) {
                $urls[] = (string)$ch['web']['uri'];
            }
        }
        $queries = $cand['groundingMetadata']['webSearchQueries'] ?? [];
        return new EngineResult(
            $text,
            array_values(array_unique($urls)),
            (string)($d['modelVersion'] ?? $fallbackModel),
            (int)($d['usageMetadata']['promptTokenCount'] ?? 0),
            (int)($d['usageMetadata']['candidatesTokenCount'] ?? 0) + (int)($d['usageMetadata']['thoughtsTokenCount'] ?? 0),
            count($queries),
            $json,
        );
    }

    /** vertexaisearch のリダイレクトURLを実URLに展開。失敗時は元のURLを残す(再判定できるように)。 */
    private function resolveRedirect(string $url): string
    {
        if (!str_contains($url, 'vertexaisearch.cloud.google.com')) {
            return $url;
        }
        try {
            $r = $this->http->request('GET', $url, [], null, false, 20);
        } catch (\Throwable) {
            return $url;
        }
        return ($r['status'] >= 300 && $r['status'] < 400 && !empty($r['headers']['location'])) ? $r['headers']['location'] : $url;
    }
}
