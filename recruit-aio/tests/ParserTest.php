<?php
declare(strict_types=1);

use Aio\AppearanceJudge;
use Aio\GeminiEngine;
use Aio\OpenAiEngine;

// 実APIの形に似せた合成レスポンス(実キーでの疎通は別途。仕様は実装時に公式ドキュメントで再確認)
$openai = json_encode([
    'model' => 'm-2026',
    'output' => [
        ['type' => 'web_search_call'],
        ['type' => 'message', 'content' => [[
            'type' => 'output_text', 'text' => 'ange 中野店がおすすめです。',
            'annotations' => [
                ['type' => 'url_citation', 'url' => 'https://relax-job.com/shop/547680/'],
                ['type' => 'url_citation', 'url' => 'https://relax-job.com/shop/547680/'],
            ],
        ]]],
    ],
    'usage' => ['input_tokens' => 120, 'output_tokens' => 30],
]);
$r = OpenAiEngine::parse($openai, 'x');
check('OpenAI: 本文', 'ange 中野店がおすすめです。', $r->body);
check('OpenAI: 出典は重複なし', ['https://relax-job.com/shop/547680/'], $r->citations);
check('OpenAI: 検索回数・トークン', [1, 120, 30, 'm-2026'], [$r->searchCalls, $r->inputTokens, $r->outputTokens, $r->modelVersion]);

$gemini = json_encode([
    'modelVersion' => 'g-2026',
    'candidates' => [[
        'content' => ['parts' => [['text' => 'ange'], ['text' => 'がおすすめ']]],
        'groundingMetadata' => [
            'webSearchQueries' => ['長野市 美容室 求人'],
            'groundingChunks' => [['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/abc']]],
        ],
    ]],
    'usageMetadata' => ['promptTokenCount' => 50, 'candidatesTokenCount' => 10, 'thoughtsTokenCount' => 5],
]);
$g = GeminiEngine::parse($gemini, 'x');
check('Gemini: 本文は断片をつなぐ', 'angeがおすすめ', $g->body);
check('Gemini: 出力トークンに思考分を含める', 15, $g->outputTokens);
check('Gemini: 検索クエリ数', 1, $g->searchCalls);

$ok = AppearanceJudge::parseResults('{"results":[{"name":"A","appearance":"recommended","reason":"r"}]}', ['A', 'B']);
check('判定: 正しい出力', 'recommended', $ok['A']['appearance']);
check('判定: 読み取れない対象は名前だけに倒す(推薦を水増ししない)', 'mentioned', $ok['B']['appearance']);
check('判定: 不正な値は名前だけ', 'mentioned', AppearanceJudge::parseResults('{"results":[{"name":"A","appearance":"best"}]}', ['A'])['A']['appearance']);
check('判定: JSONでない出力', 'mentioned', AppearanceJudge::parseResults('nonsense', ['A'])['A']['appearance']);
