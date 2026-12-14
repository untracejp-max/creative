# Muse（マル）向け：brief 作成の依頼文

ユーザーの依頼を、Claude Code が読むだけで着手できる brief にしてください。
- `ai-collab/templates/BRIEF.md` の形式で `ai-collab/briefs/<日付>-<案件>.md` を作る。
- 「参照」には Claude Code が読むべきファイルだけを書く（読まなくてよいものは書かない）。
- 長い資料・動画・ログは自分で要約するか、Gemini の digest にして参照させる。
- 秘密情報・個人情報は書かない（公開リポジトリ）。
- 作成後、案件の STATUS.md の「連携ログ」に1行追記する。
