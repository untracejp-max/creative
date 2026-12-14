# AI連携スキーム（Muse × Gemini × Claude Code）

目的：**Claude Code のトークン消費を減らす**。重い「読む・調べる・考える」を Muse / Gemini に回し、Claude Code には**確定した指示と要約だけ**を渡す。

> このリポジトリは公開です。秘密情報・個人情報・顧客の非公開情報は書かない。

## 役割

| 担当 | 得意 | 任せる仕事 | 出力先 |
|---|---|---|---|
| **Muse（マル）** | ユーザーとの対話、動画・資料の把握、企画 | 要件整理、案出し、確認事項の洗い出し、進捗の記録 | `<案件>/STATUS.md`、`ai-collab/briefs/` |
| **Gemini** | 長文・大量ファイルの読み込み、調査 | リポジトリ/ログ/資料の要約、ライブラリ・仕様の下調べ | `ai-collab/digests/` |
| **Claude Code** | 編集・実行・検証 | 実装、修正、テスト、コミット | コード、`STATUS.md` の更新 |

原則：**Claude Code は「読む前に要約を探す」。要約があれば原文を開かない。**

## 流れ

```
ユーザー ─ 依頼 ─▶ Muse：要件を整理し brief を書く（templates/BRIEF.md）
                      │
                      ▼
          大量の資料・ログ・調査が必要？
             yes ─▶ Gemini：digest を作る（scripts/gemini-digest.sh）
                      │
                      ▼
          Claude Code：STATUS.md ＋ brief ＋ digest だけ読んで実装
                      │
                      ▼
          Claude Code：STATUS.md を更新（現在地・次の手順）→ Muse が引き継ぐ
```

## Claude Code に渡すもの（これだけ）

1. `<案件>/STATUS.md`（現在地・ブロッカー）
2. `ai-collab/briefs/<日付>-<案件>.md`（今回やること。`templates/BRIEF.md` から作る）
3. 必要なら `ai-collab/digests/<名前>.md`（Gemini の要約）

## Gemini の使い方

```bash
# 例：ファイル/ディレクトリを要約して digests/ に保存
ai-collab/scripts/gemini-digest.sh summary miraie/ README.md
# 例：ログから原因候補だけ抜く
ai-collab/scripts/gemini-digest.sh log build.log
# 例：調査（ファイル入力なし、テーマを引数で）
ai-collab/scripts/gemini-digest.sh research "Stripe PayPay の有効化手順"
```

- CLI を使わず**デスクトップアプリ／Webアプリ**で行う場合：
  ```bash
  ai-collab/scripts/gemini-digest.sh pack miraie/
  ```
  できた `ai-collab/digests/pack-*.md`（指示＋入力）をアプリに貼り、返答を `ai-collab/digests/<日付>-summary-<名前>.md` に保存する（pack は git 管理外）。
- 前提：`gemini` CLI がインストール済みでログイン済み。無ければスクリプトが案内を出して止まる。
- 秘密情報らしき文字列（`sk_live`、`AKIA…`、`-----BEGIN` など）を検出したら送信しない。
- Gemini の出力は誤りを含みうる。**事実・数値・仕様は digest 末尾の「要確認」を確認してから実装する。**
- Gemini が使えない環境（Claude Code のクラウド実行など）では、ユーザーか Muse が手元で実行し、できた digest をコミットする。

## 自動化（Mac の Claude Code で使う）

前提：Mac で `gemini` を一度起動し、「Login with Google」でログインしておく（API キー不要）。

- **`/digest <パス>`**：Claude Code のスラッシュコマンド（`.claude/commands/digest.md`）。Gemini で digest を作り、digest だけ読んで要点と「要確認」を返す。ログは `/digest log <ファイル>`、調査は `/digest research "<テーマ>"`。
- **大きいファイルのガード**（`ai-collab/scripts/guard-big-read.sh`、`.claude/settings.json` の PreToolUse フック）：40,000 バイト超の `.md/.txt/.log/.csv/.json/.html` を丸ごと Read しようとすると、digest を案内する。部分読み（offset/limit）、digest・STATUS・brief・設定は対象外。
  - 既定は**案内のみ**（`warn`）。環境変数で切り替え：`AI_COLLAB_HOOK_MODE=block`（読み込みを止める）／`off`、`AI_COLLAB_BIG_BYTES=<バイト数>`（しきい値）。
- Gemini が使えない環境（クラウド実行など）では `/digest` は失敗する。その場合は上の `pack` を使う。

## 使用量を減らす運用ルール（Claude Code 側）

- 先に `STATUS.md` と brief を読む。リポジトリ全体の探索はしない。
- 長いログ・大きな出力は読まず、digest か `tail`/`grep` で必要部分だけ見る。
- 軽い作業（文言修正、定型編集）は小さいモデルに切り替える（`/model`）。
- 区切りごとに `/compact` または `/clear`。作業の区切りでは必ず `STATUS.md` を更新してから切る。
- サブエージェントの多用、画像・巨大ファイルの読み込みは避ける。
- 並行編集の事故防止：編集前に最新ファイルを確認し、`STATUS.md` の更新は追記中心にする。

## ファイル構成

```
ai-collab/
  README.md            このファイル
  templates/           STATUS / BRIEF / DIGEST のひな形
  prompts/             Gemini / Muse に渡すプロンプト
  scripts/gemini-digest.sh
  briefs/              Muse が書く「今回やること」
  digests/             Gemini が書く要約
```
