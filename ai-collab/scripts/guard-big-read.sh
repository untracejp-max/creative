#!/usr/bin/env bash
# PreToolUse(Read) フック: 大きい文書/ログを丸ごと読もうとしたら digest を案内する。
# AI_COLLAB_HOOK_MODE=warn(既定: 案内のみ) | block(読み込みを止める) | off
# AI_COLLAB_BIG_BYTES=40000(既定) を超えたら対象。
set -u
mode="${AI_COLLAB_HOOK_MODE:-warn}"
[ "$mode" = "off" ] && exit 0
limit="${AI_COLLAB_BIG_BYTES:-40000}"

input="$(cat)"
file="$(printf '%s' "$input" | sed -n 's/.*"file_path"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' | head -1)"
[ -n "$file" ] && [ -f "$file" ] || exit 0

# 部分読み(offset/limit 指定)は許可
printf '%s' "$input" | grep -Eq '"(limit|offset)"[[:space:]]*:' && exit 0

# 対象は文書・ログ・データ。コードや digest/STATUS/brief/設定は対象外
case "$file" in
  */ai-collab/digests/*|*/ai-collab/briefs/*|*/STATUS.md|*/CLAUDE.md|*/.claude/*) exit 0 ;;
esac
case "$file" in
  *.md|*.txt|*.log|*.csv|*.json|*.html) ;;
  *) exit 0 ;;
esac

size="$(wc -c < "$file" | tr -d ' ')"
[ "$size" -gt "$limit" ] || exit 0

root="${CLAUDE_PROJECT_DIR:-$(pwd)}"
base="$(basename "$file")"; stem="${base%.*}"
existing="$(ls "$root"/ai-collab/digests/*"$stem"* 2>/dev/null | head -1)"
if [ -n "$existing" ]; then
  hint="既存の digest があります: ${existing#"$root"/} 。まずそれを読んでください。"
else
  hint="/digest ${file#"$root"/} で Gemini の要約を作り、その digest を読んでください（無理なら offset/limit で必要部分だけ読む）。"
fi
msg="${base} は ${size} バイトあります。丸ごと読むとトークンを多く使います。${hint}"

if [ "$mode" = "block" ]; then
  echo "$msg" >&2
  exit 2
fi
esc="$(printf '%s' "$msg" | sed 's/\\/\\\\/g; s/"/\\"/g')"
printf '{"hookSpecificOutput":{"hookEventName":"PreToolUse","additionalContext":"%s"}}\n' "$esc"
exit 0
