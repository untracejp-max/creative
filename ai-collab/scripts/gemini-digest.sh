#!/usr/bin/env bash
# Gemini で要約(digest)を作り ai-collab/digests/ に保存する。
# 使い方:
#   gemini-digest.sh summary <file|dir>...   資料・コードの要約
#   gemini-digest.sh log <file>              ログの原因候補抽出
#   gemini-digest.sh research "<テーマ>"     調査
#   gemini-digest.sh pack <file|dir>...      CLI不要。デスクトップアプリ等に貼る用の
#                                            「指示＋入力」を digests/pack-*.md に作る
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
PROMPTS="$ROOT/ai-collab/prompts"
OUT_DIR="$ROOT/ai-collab/digests"
MAX_BYTES="${DIGEST_MAX_BYTES:-300000}"
SECRET_RE='sk_live_|sk_test_|AKIA[0-9A-Z]{16}|-----BEGIN [A-Z ]*PRIVATE KEY|ghp_[A-Za-z0-9]{20,}|xox[bp]-|AIza[0-9A-Za-z_-]{30,}|(password|secret|api[_-]?key)[[:space:]]*[:=][[:space:]]*[^[:space:]]{8,}'

die() { echo "エラー: $*" >&2; exit 1; }

mode="${1:-}"; shift || true
if [ "$mode" != "pack" ]; then
  command -v gemini >/dev/null 2>&1 || die "gemini CLI が見つかりません。インストール・ログイン後に再実行するか、pack モードを使ってください。"
fi
[ -n "$mode" ] || die "モードを指定してください: summary | log | research"
[ $# -ge 1 ] || die "引数がありません"

slug() { printf '%s' "$1" | tr -c 'A-Za-z0-9._-' '_' | cut -c1-40; }
stamp="$(date +%Y%m%d)"

collect_input() {
  local f
  for f in "$@"; do
    [ -e "$f" ] || die "存在しません: $f"
    if [ -d "$f" ]; then
      find "$f" -type f ! -path '*/.git/*' ! -name '*.png' ! -name '*.jpg' ! -name '*.webp' ! -name '*.gif' ! -name '*.mp4' | sort | while read -r p; do
        printf '\n===== %s =====\n' "$p"; cat "$p"
      done
    else
      printf '\n===== %s =====\n' "$f"; cat "$f"
    fi
  done
}

case "$mode" in
  summary|pack) tmpl="$PROMPTS/gemini-summary.md"; name="$(slug "$(basename "$1")")"; input="$(collect_input "$@")" ;;
  log)     tmpl="$PROMPTS/gemini-log.md";     name="$(slug "$(basename "$1")")"; input="$(tail -c "$MAX_BYTES" "$1")" ;;
  research) tmpl="$PROMPTS/gemini-research.md"; name="$(slug "$1")"; input="" ;;
  *) die "不明なモード: $mode" ;;
esac

if [ -n "$input" ]; then
  [ "${#input}" -le "$MAX_BYTES" ] || die "入力が ${MAX_BYTES} バイトを超えています。対象を絞るか DIGEST_MAX_BYTES を調整してください。"
  if printf '%s' "$input" | grep -Eiq "$SECRET_RE"; then
    die "秘密情報らしき文字列を検出したため送信を中止しました。取り除いてから再実行してください。"
  fi
fi

prompt="$(sed -e "s|{{NAME}}|$name|g" -e "s|{{THEME}}|${1//|/\\|}|g" "$tmpl")"
out="$OUT_DIR/${stamp}-${mode}-${name}.md"
mkdir -p "$OUT_DIR"

if [ "$mode" = "pack" ]; then
  out="$OUT_DIR/pack-${stamp}-${name}.md"
  mkdir -p "$OUT_DIR"
  printf '%s\n\n--- 入力 ---\n%s\n' "$prompt" "$input" > "$out"
  echo "作成: ${out#"$ROOT"/}（${#input} 文字の入力）"
  echo "次: この中身をデスクトップアプリに貼り、返答を ai-collab/digests/${stamp}-summary-${name}.md として保存してください。pack-*.md は保存後に削除してOKです。"
  exit 0
fi

if [ -n "$input" ]; then
  printf '%s\n\n--- 入力 ---\n%s\n' "$prompt" "$input" | gemini -p "指示と入力は標準入力にあります。指示に従って出力してください。" > "$out"
else
  gemini -p "$prompt" < /dev/null > "$out"
fi

echo "作成: ${out#"$ROOT"/}"
echo "次: Claude Code には STATUS.md と brief、この digest だけ渡してください。"
