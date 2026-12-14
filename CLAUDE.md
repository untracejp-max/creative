# Claude Code 向けルール（使用量を抑える運用）

詳細は [ai-collab/README.md](ai-collab/README.md)。

1. 作業前に、該当案件の `STATUS.md`（例: feather-guard/STATUS.md）と、`ai-collab/briefs/` の最新 brief だけ読む。リポジトリ全体の探索はしない。
2. 長い資料・ログ・調査は原文を読まず、`ai-collab/digests/` の要約を使う。無ければユーザーに「Gemini で digest を作ってください（ai-collab/scripts/gemini-digest.sh）」と依頼する。
   大きい資料を丸ごと Read しようとしてフックが案内したら、従って `/digest` を使う。
3. digest の「要確認」は、実装前に確認する。事実を断定しない。
4. 作業の区切りで `STATUS.md` の現在地・次の手順・連携ログを更新する（追記中心。他AIの記述は消さない）。
5. このリポジトリは公開。秘密情報・個人情報を書かない。
6. 料金が発生しそうな処理、サーバーへのアップロードは、実行前にユーザーへ確認する（アップロードはユーザーが手動）。
