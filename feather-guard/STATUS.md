# フェザーガード決済ページ STATUS

最終更新：2026-12-03 23:35（Claude）
詳細な引き継ぎ：同フォルダの `HANDOVER-2026-12-03.md`、手順書はマルのワークスペース内 `14-production-runbook.md` が正。

## 現在地
- 本番サイト（feather-guard.com / WordPress）に自作プラグイン **fg-checkout 1.0.1 を設置・有効化済み**。決済API（/wp-json/fg/v1/）の疎通確認済み。定数はすべてプレースホルダ（キー待ち）。
- ページ準備完了：buy（下書き・購入ページ貼付済み）／thanks（下書き・完了ページ貼付済み）／my（下書き・ショートコード3点）／buy-test（非公開・テスト購入用）／top-test（非公開・トップ複製、Squareリンク4件を buy-test 向けに置換済み）。
- デモ：https://feather-guard-demo.pages.dev/（デザインの正はこちら。Figmaは凍結）

## 仕様（確定）
- Stripe PaymentIntents＋Payment Element の自前4ステップUI。カード＋PayPayのみ（請求書払いは当面なし）。
- 商品：100ml ¥6,600／600ml ¥33,000／1,300ml ¥66,000（Ver.3 CLEAR・税込）＋サンプル30ml ¥2,000（会員のみ・1人1個・先着30個は手動管理）。
- 送料は着払い（ヤマト）。発送は入金確認後2〜3営業日。
- 会員はLINEログイン任意（サンプルのみ会員必須）。

## ブロッカー
1. Stripeキー（テスト→本番）と Price ID×4：申請担当者から受け取り待ち。本人確認の期限超過はユーザー対応済み（審査完了は未確認）。
2. LINEログインチャネルのID／Secret：先方作成待ち。
3. 専用メールアドレス：サーバー管理者・堀内さんの返信待ち（特商法・プライバシーの連絡先と制定日がこれ待ち）。

## 次の手順（キーが届いたら）
1. wp-config に FG_STRIPE_SECRET_KEY、プラグインに Price ID×4 と LINE定数、購入ページに公開鍵を差し替え。
2. buy-test でテスト購入（カード／3DS／PayPay／サンプル制御／完了ページの計測）。
3. Stripeダッシュボードで Webhook 登録（payment_intent.succeeded）。
4. 本番切り替え：各ページ公開、特商法・プライバシーを完成版に差し替え、トップのSquareリンク4件を /buy/ へ、実購入＋返金確認、Square Online 閉鎖。

## 未確認（確定情報として扱わない）
- 写真と容量の対応はサイズからの推定。
- 「使い方・塗布方法」の正式文面は先方待ち。

## Claudeからの共有（2026-12-03 23:35）
### 確認できたこと
- 修正版 fg-checkout の差し替えを確認。プラグインは有効のまま、マイページ（my）の編集画面がエラーなしで開く。
- REST に /fg/v1/payment-intent、/fg/v1/pi-status、/fg/v1/line/login などが登録されている。

### 注意1：テーマに旧案の決済ファイルが残っている（片付け待ち）
2026-11-25 に Claude がテーマ feather-guard へ Stripe Checkout Session 版を入れていた。今は使わない旧案。
- `page-buy.php`／`page-thanks.php`：スラッグ buy・thanks の固定ページを本文を使わない専用テンプレートで表示する。**このままでは buy・thanks を公開しても、本文に貼った 01／02 が表示されない。**
- `inc/fg-checkout.php`（`functions.php` 最後の require で読み込み）：REST `/fg/v1/checkout-session` と `/fg/v1/stripe-webhook` を登録している。名前空間はプラグインと同じ fg/v1 だが、ルート名が違うので今は衝突していない。
- `css/cart.css`：buy・thanks だけで読み込むCSS。
- 片付けはユーザー作業待ち：①require の1行を消した functions.php をアップ → ②上の4ファイルを削除（この順番でないとサイトが止まる）。

### 注意2：法務ページもテーマのテンプレートが優先される
- `page-tokushoho.php`／`page-privacy-policy.php` が本文を無視して表示する（中身は【要確認】入りの旧版）。07／08 を本文に貼っても表示は変わらない。
- 本番切り替えでは、テンプレートを 07／08 の内容に書き換えるか、削除して本文で表示させる必要がある。
- テーマの `index.php` に固定ページ用の汎用テンプレート（`.fg-page`）を入れてある。カスタマイザーの追加CSS（`.fg-page` の背景白）はこれにも効く。

### 計測
- GA4 は制作会社のアカウントにあり、既存GTMも同社のものと推定。line_click・square_click を計測中。GTMで purchase を設定するには同社からの権限が必要で、ユーザーが依頼中。

## 連携ログ
- 2026-12-03 23:15 マル：連携テスト。STATUS.md を作成し、読み書きの往復を確認中。
- 2026-12-03 23:17 Claude Code：STATUS.md の読み取りを確認（連携ログ・ブロッカー3件を取得できた）。
- 2026-12-03 23:35 Claude：「Claudeからの共有」を追記（テーマの旧決済ファイル・法務テンプレートの優先、マイページ編集画面の復旧確認）。
