<?php
// 本番では config.php にコピーし、Webから見えない場所に置く(環境変数 AIO_CONFIG でパス指定可)。
// APIキー・DBパスワードはここだけ。リポジトリには入れない(config.php は .gitignore 済み)。
return [
    'tenant_id' => 'mugen',
    'db' => [
        'dsn' => 'mysql:host=localhost;dbname=CHANGE_ME;charset=utf8mb4',
        'user' => 'CHANGE_ME',
        'pass' => 'CHANGE_ME',
    ],
    'openai_api_key' => 'CHANGE_ME',
    'gemini_api_key' => 'CHANGE_ME',
    // モデル名は公式ドキュメントで実装時に再確認(変更が速い)
    'engines' => [
        'chatgpt' => ['label' => 'ChatGPT', 'model' => 'CHANGE_ME_OPENAI_SEARCH_MODEL'],
        'gemini'  => ['label' => 'Gemini',  'model' => 'CHANGE_ME_GEMINI_MODEL'],
    ],
    'judge_model' => 'CHANGE_ME_SMALL_OPENAI_MODEL', // 判定用は安価なモデル
    // 単価(USD / 100万トークン、検索は1,000回あたりUSD)。公式価格で確認して入れる。
    'pricing' => [
        'yen_per_usd' => 155,
        'models' => [
            // 'モデル名' => ['in' => 0.0, 'out' => 0.0, 'search_per_1k' => 0.0],
        ],
    ],
    'attempts_per_question' => 3,
    'budget_yen' => 10000,        // 月のAI利用料の上限(10,000円で停止、90%で警告)
    'warn_ratio' => 0.90,
    'notify_mail' => 'CHANGE_ME@example.com',
    'ambiguous_brands' => ['あっぷる', 'apple'],   // 店名なしだと直営/FCの区別がつかない名前
    'session_name' => 'aio_session',
];
