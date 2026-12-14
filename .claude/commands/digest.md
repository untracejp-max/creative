---
description: 大きい資料・ログを Gemini で要約(digest)して使う（Claude の読み込みトークン節約）
argument-hint: <ファイルまたはディレクトリ>...  （ログは "log <ファイル>"、調査は 'research "<テーマ>"'）
allowed-tools: Bash(ai-collab/scripts/gemini-digest.sh:*)
---

大きい資料を原文で読まず、Gemini の digest で済ませる。

1. 引数が `log` / `research` で始まればそのモード、そうでなければ `summary` として実行する:
   `ai-collab/scripts/gemini-digest.sh <mode> $ARGUMENTS`
2. エラー（gemini 未導入・未ログイン・秘密情報検出）はそのまま報告して止める。回避のため原文を読まない。
3. 成功したら、出力された digest ファイルだけを読む（原文は開かない）。
4. ユーザーには次の3点だけ短く伝える: 要点、「要確認」の項目、digest のパス。
5. digest は Gemini の出力で誤りを含みうる。事実・禁止事項を実装に使う前に、必要なら該当箇所だけ原文で確認する。
