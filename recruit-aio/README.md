# サロンリクルートAIエージェント 本番(P1:計測バッチ+API)

準備書 `本番化_実装準備書.md` の P1 に当たる部分。PHP 8 + MariaDB(Xserver想定)。依存パッケージなし。

## 構成
- `sql/schema.sql` … DB表(全表 `tenant_id`、個人情報なし)
- `seed/*.json` … 質問42問・確認用25問・事実・店舗・自社URL台帳(**公開リポジトリのためGit管理外**。実データは `recruit-ai-prod/seed/`、サーバーにだけ置く。正はjson。差し替えて `bin/seed.php` を再実行すれば更新)
- `src/` … 自社URL判定(`UrlClassifier`)、名前判定(`NameJudge`)、集計(`Metrics`)、上限額(`Budget`)、ChatGPT/Gemini取得、判定LLM、`Pipeline`(月次バッチ)、`Api`
- `bin/` … `install` `seed` `create_user` `run`(cron)
- `public/` … Webの公開ルート(`/api/*` と `assets/`)。`src` `seed` `config` はWebから見えない場所に置く

## 配置(FTP)
1. サブドメインの公開フォルダを `recruit-aio/public` に向ける(`src` `seed` `config` が公開されないようにする)
2. `config/config.sample.php` を `config/config.php` にコピーして値を入れる(**リポジトリには入れない**)。可能ならWebルート外に置き `AIO_CONFIG` で指定
3. `php bin/install.php` → `php bin/seed.php` → `AIO_NEW_PASSWORD='12文字以上' php bin/create_user.php 管理者ID`
4. 試し計測: `php bin/run.php 2026-12 --limit=10`(AIOを10回だけ呼ぶ)
5. cron(月1回の例): `0 3 1 * * php /path/recruit-aio/bin/run.php`(途中で止まっても再実行で続きから)

## 費用の安全装置
月の上限(`budget_yen`、既定10,000円)で停止して通知、90%で警告。単価(`pricing`)が未設定のモデルは費用を見積れないため**停止**する(上限管理を黙って外さない)。

## ログインの省略(完成までの間)
- `config/no_login` というファイルを置くと、ツールのログインを省く(`src/OpenAccess.php`)。消すと元に戻る。**完成したら必ず消す**
- サイト入口のBasic認証を通った人だけが対象。入口の認証がないサーバーでは効かない。記録(`audit_log`)の操作者は `no-login` になる

## 応募の登録と進捗
- 1件=1行(`applications`)。**氏名・連絡先・自由記入欄は持たない**。登録すると受付番号(例 `2026-001`)がつき、本人との対応はツールの外で管理する。削除した番号は使い回さない
- 進捗は段階ごとの日付(応募→面接→内定→入社→定着)。定着は入社から3か月以後に入れられる。途中の終わり方は辞退・不採用、入社後は退職
- 集計は応募した月で区切り、その応募がどこまで進んだかを数える。変更の前後は `audit_log` に残る
- 画面部品は `assets/applications.js` と `.css`。画面側が `window.AioApi`(`get(path, params)` と `post(path, body)`。失敗時は `Error`)を用意し、ログイン後に `AioApplications.mount(要素)` を呼ぶ
- 設置済みのサーバーには `applications` 表を足すだけ(`schema.sql` は何度流しても安全。以前の `applications_agg` は未使用)

## 改善タスク
- 1件=1行(`tasks`)。手で足す。種類は「直す」(正しい情報に合わせる)と「施策」(新しく足す)。画面は未対応・対応中・反映待ち・終わったの4列のボードで、終わったときの結果だけ種類で違う(`src/Tasks.php` の `STATUSES` と `COLUMNS`)
- 店舗が空なら全店共通。状態を変えた日は `status_on`、変更の前後は `audit_log` に残る。人の名前や連絡先は書かない
- 画面部品は `assets/tasks.js` と `.css`(入力の窓は `applications.css` を使う)。ログイン後に `AioTasks.mount(要素)`。ほかの画面は `AioTasks.list()` を読み、変更は window の `aio:tasks` で知る
- 設置済みのサーバーには `tasks` 表を足すだけ

## テスト
`php tests/run.php`(判定ロジックは常に実行)。DBが要る統合テストは
`AIO_TEST_DSN='mysql:host=127.0.0.1;dbname=テスト用DB' AIO_TEST_USER=.. AIO_TEST_PASS=.. php tests/run.php`(**テスト用DBの全表を空にする**ので本番DBに向けない)。

## 設定の編集とデータ検索チャット
- 設定(`src/Settings.php`、画面は `public/assets/settings.js`):プロンプト(候補 → 見直し → 固定)・店舗・競合・地域・自社URL・採用の情報・グループ情報・採用目標・募集の状況を画面から変える。1社に1つの設定は `src/TenantProfile.php`(tenants.settings)。保存するとDBが正になり、以後 `bin/seed.php` は上書きを避けるため止まる。計測済みのプロンプトの文を直すと新しい番号になる
- チャット(`public/assets/chat.js`):AIは使わず、保存したデータを探して答える。読み取れない質問には答えない。採用の情報は、設定で「確認済み」にしたものだけを使う。テストは `node --test tests/chat.test.js`
- 設置済みのサーバーでは、先に `sql/schema.sql` の末尾の ALTER 5本と regions の CREATE TABLE を流す

## 未確認・仮の点(実キーでの疎通前)
- OpenAI/GeminiのAPI形式・モデル名・単価は公式ドキュメントで再確認して `config.php` に入れる(合成レスポンスでのパース試験のみ済み)
- 3種目のAI(Google AI概要 or Copilot)は未実装。2種で開始
- 競合4社は未確定(`seed/competitors.json` を置けば取り込む。形: `{"competitors":[{"name":"..","aliases":[".."]}]}`)
- 判定の誤り許容は仮に90%以上(20件の抜き取り確認は人手)
- 確認用25問の実行・情報一致、GA4/GSC、他の画面のAPI接続は次段階
