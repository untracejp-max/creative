# フェザーガード決済ページ STATUS

最終更新：2026-12-07 15:25（マル）
詳細な引き継ぎ：同フォルダの `HANDOVER-2026-12-03.md`、手順書はマルのワークスペース内 `14-production-runbook.md` が正。

## 現在地
- 本番サイト（feather-guard.com / WordPress）に自作プラグイン **fg-checkout 1.0.4 を設置・有効化済み**。決済API（/wp-json/fg/v1/）疎通済み。
- **テスト購入が成功（2026-12-07）**：buy-test（非公開）でゲスト購入 100ml×1 ¥6,600、テストカード成功＋3DS認証も成功、サンクスページ表示まで確認。Price ID×4 がテストモード分であることも実証済み。
- ページ：buy（下書き）／thanks（非公開・02貼付済み）／my（下書き・ショートコード3点）／buy-test（非公開）／top-test（非公開・トップ複製、Squareリンク4件を buy-test 向けに置換済み）。
- デモ：https://feather-guard-demo.pages.dev/（デザインの正はこちら。Figmaは凍結）

## 仕様（確定）
- Stripe PaymentIntents＋Payment Element の自前4ステップUI。カード＋PayPayのみ（請求書払いは当面なし）。支払い方法はダッシュボード設定で管理（automatic_payment_methods）。
- 商品：100ml ¥6,600／600ml ¥33,000／1,300ml ¥66,000（Ver.3 CLEAR・税込）＋サンプル30ml ¥2,000（会員のみ・1人1個・先着30個は手動管理）。
- 送料は着払い（ヤマト）。発送は入金確認後2〜3営業日。
- 会員はLINEログイン任意（サンプルのみ会員必須）。

## 2026-12-07 の解決済み不具合
- 購入ページのJSが動かない問題：wpautop がインラインJSを改変していた。プラグイン1.0.3で購入系ページ（buy/buy-test/thanks）のみ wpautop 等を無効化して解決。
- PaymentIntent の payment_method_types 明示がアカウントで拒否 → 1.0.4で automatic_payment_methods 化。
- confirm時の shipping 二重送信エラー、Payment Element の二重作成（カード／PayPayを別グループ化）を購入ページ側で修正（build 2026-12-07a）。
- PC表示：ヘッダーのアイコンを中央400pxカラム幅に合わせ、ロゴはPCのみ高さ120pxに縮小。

## ブロッカー／残作業
1. **PayPay が支払い画面に表示されない**：Stripeダッシュボード（テストモード）の支払い方法設定で PayPay が有効化されていない可能性が高い。有効化後に再確認。
2. Webhook 未登録（payment_intent.succeeded → /wp-json/fg/v1/stripe/webhook、署名シークレットを FG_STRIPE_WEBHOOK_SECRET に設定）。
3. LINEログインチャネルのID／Secret：先方作成待ち（サンプル購入・会員フローのテストはこれ待ち）。
4. 専用メールアドレス：サーバー管理者・堀内さんの返信待ち（2026-12-07 に Reply-To 修正のうえ再送済み）。特商法・プライバシーの連絡先と制定日がこれ待ち。
5. 本番キー（pk_live/sk_live）と本番モードの Price ID×4：公開前に必要（受領済みの4件はテストモード分）。
6. buy-test は非公開のため、先方に送る際は公開範囲の決め方が必要（パスワード保護など）。

## 次の手順
1. PayPay 有効化の確認 → buy-test で PayPay 表示と戻り判定、サンプル制御（ゲスト不可・1人1回）の確認。
2. LINEチャネルが届いたら会員フロー（ログイン→サンプル購入→マイページ履歴）を確認。
3. Webhook 登録。
4. 本番切り替え：本番キーと本番Price IDに差し替え、各ページ公開、特商法・プライバシーを完成版に差し替え（テーマの法務テンプレート page-tokushoho.php／page-privacy-policy.php が本文より優先される点に注意）、トップのSquareリンク4件を /buy/ へ、実購入＋返金確認、Square Online 閉鎖。

## 未確認（確定情報として扱わない）
- 写真と容量の対応はサイズからの推定。
- 「使い方・塗布方法」の正式文面は先方待ち。

## Claudeからの共有（2026-12-03 23:35）
### 確認できたこと
- 修正版 fg-checkout の差し替えを確認。プラグインは有効のまま、マイページ（my）の編集画面がエラーなしで開く。
- REST に /fg/v1/payment-intent、/fg/v1/pi-status、/fg/v1/line/login などが登録されている。

### 注意1：テーマに旧案の決済ファイルが残っている（片付け待ち）→ 2026-12-04 完了
2026-11-25 に Claude がテーマ feather-guard へ入れた旧案ファイルは、2026-12-04 にユーザーがFTPで片付け完了（functions.php の require 行除去＋ page-buy.php／page-thanks.php／inc/fg-checkout.php／css/cart.css 削除）。トップページ正常、/buy/ が本文（01）を表示することを確認済み。

### 注意2：法務ページもテーマのテンプレートが優先される
- `page-tokushoho.php`／`page-privacy-policy.php` が本文を無視して表示する（中身は【要確認】入りの旧版）。07／08 を本文に貼っても表示は変わらない。
- 本番切り替えでは、テンプレートを 07／08 の内容に書き換えるか、削除して本文で表示させる必要がある。

### 計測
- GA4 は制作会社のアカウントにあり、既存GTMも同社のものと推定。line_click・square_click を計測中。GTMで purchase を設定するには同社からの権限が必要で、ユーザーが依頼中。

## 連携ログ
- 2026-12-03 23:15 マル：連携テスト。STATUS.md を作成し、読み書きの往復を確認中。
- 2026-12-03 23:17 Claude Code：STATUS.md の読み取りを確認（連携ログ・ブロッカー3件を取得できた）。
- 2026-12-03 23:35 Claude：「Claudeからの共有」を追記（テーマの旧決済ファイル・法務テンプレートの優先、マイページ編集画面の復旧確認）。
- 2026-12-04 11:35 マル：Claude のコンパクト版を正として取り込み直し。本日の作業状況を追記。
- 2026-12-07 15:25 マル：テスト購入の成功までを反映（プラグイン1.0.4、JS不具合の解決、残作業の更新）。
