<?php
declare(strict_types=1);

namespace Aio;

/**
 * 名前が出た対象について、出方(すすめられた/名前だけ/注意つき)を小さなLLMで分類し、判定理由を残す。
 * 名前が出ていない対象は呼ばずに absent(ルール判定)。
 */
final class AppearanceJudge
{
    public const VALUES = ['recommended', 'mentioned', 'cautioned'];

    public function __construct(
        private readonly HttpClient $http,
        private readonly string $apiKey,
        private readonly string $model,
    ) {
    }

    /**
     * @param list<string> $subjects 名前が出た対象(自社名の代表語・競合名)
     * @return array{results:array<string,array{appearance:string,reason:string}>,inputTokens:int,outputTokens:int}
     */
    public function classify(string $question, string $answer, array $subjects): array
    {
        if ($subjects === []) {
            return ['results' => [], 'inputTokens' => 0, 'outputTokens' => 0];
        }
        $prompt = "求職者の質問に対するAIの回答を読み、次の各対象が回答中でどう扱われているかを分類してください。\n"
            . "recommended=応募先・就職先の候補としてすすめている\n"
            . "mentioned=名前が出るだけ、または比較で触れただけ(すすめてはいない)\n"
            . "cautioned=注意点・否定的な文脈が中心\n"
            . "出力はJSONのみ: {\"results\":[{\"name\":\"対象名\",\"appearance\":\"recommended|mentioned|cautioned\",\"reason\":\"回答の該当箇所に基づく一文\"}]}\n\n"
            . "対象: " . implode('、', $subjects) . "\n\n質問:\n{$question}\n\n回答:\n{$answer}";
        $res = $this->http->request('POST', 'https://api.openai.com/v1/responses', [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json',
        ], json_encode(['model' => $this->model, 'input' => $prompt, 'text' => ['format' => ['type' => 'json_object']]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        if ($res['status'] >= 400) {
            throw new \RuntimeException("判定LLM {$res['status']}: " . mb_substr($res['body'], 0, 300));
        }
        $d = json_decode($res['body'], true, 512, JSON_THROW_ON_ERROR);
        $text = '';
        foreach ($d['output'] ?? [] as $item) {
            foreach ($item['content'] ?? [] as $c) {
                $text .= (string)($c['text'] ?? '');
            }
        }
        return [
            'results' => self::parseResults($text, $subjects),
            'inputTokens' => (int)($d['usage']['input_tokens'] ?? 0),
            'outputTokens' => (int)($d['usage']['output_tokens'] ?? 0),
        ];
    }

    /**
     * 不正な出力は mentioned(推薦に数えない側)に倒す。判定漏れで推薦を水増ししない。
     * @param list<string> $subjects
     * @return array<string,array{appearance:string,reason:string}>
     */
    public static function parseResults(string $text, array $subjects): array
    {
        $out = [];
        $data = json_decode($text, true);
        foreach ((is_array($data) ? ($data['results'] ?? []) : []) as $r) {
            $name = (string)($r['name'] ?? '');
            $app = (string)($r['appearance'] ?? '');
            if (in_array($name, $subjects, true) && in_array($app, self::VALUES, true)) {
                $out[$name] = ['appearance' => $app, 'reason' => (string)($r['reason'] ?? '')];
            }
        }
        foreach ($subjects as $s) {
            $out[$s] ??= ['appearance' => 'mentioned', 'reason' => '判定結果を読み取れず「名前だけ」に倒した'];
        }
        return $out;
    }
}
