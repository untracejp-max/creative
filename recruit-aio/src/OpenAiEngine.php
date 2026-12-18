<?php
declare(strict_types=1);

namespace Aio;

/** ChatGPT(検索ツール付きResponses API)。利用者の地域は日本に固定する。 */
final class OpenAiEngine implements Engine
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $id = 'chatgpt',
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
            'model' => $this->model,
            'input' => $question,
            'tools' => [[
                'type' => 'web_search',
                'user_location' => ['type' => 'approximate', 'country' => 'JP', 'region' => 'Nagano', 'city' => 'Nagano'],
            ]],
        ];
        $res = $this->http->request('POST', 'https://api.openai.com/v1/responses', [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json',
        ], json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        if ($res['status'] >= 400) {
            throw new \RuntimeException("OpenAI {$res['status']}: " . mb_substr($res['body'], 0, 300));
        }
        return self::parse($res['body'], $this->model);
    }

    public static function parse(string $json, string $fallbackModel): EngineResult
    {
        $d = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $text = '';
        $urls = [];
        $searches = 0;
        foreach ($d['output'] ?? [] as $item) {
            if (($item['type'] ?? '') === 'web_search_call') {
                $searches++;
            }
            if (($item['type'] ?? '') !== 'message') {
                continue;
            }
            foreach ($item['content'] ?? [] as $c) {
                if (($c['type'] ?? '') !== 'output_text') {
                    continue;
                }
                $text .= (string)($c['text'] ?? '');
                foreach ($c['annotations'] ?? [] as $a) {
                    if (($a['type'] ?? '') === 'url_citation' && !empty($a['url'])) {
                        $urls[] = (string)$a['url'];
                    }
                }
            }
        }
        return new EngineResult(
            $text,
            array_values(array_unique($urls)),
            (string)($d['model'] ?? $fallbackModel),
            (int)($d['usage']['input_tokens'] ?? 0),
            (int)($d['usage']['output_tokens'] ?? 0),
            $searches,
            $json,
        );
    }
}
