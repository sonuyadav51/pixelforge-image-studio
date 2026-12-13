#!/usr/bin/env bash
# PostToolUse (Edit|Write): format the file Claude just changed,
# so every diff is already in the project's style.
set -euo pipefail
cd "${CLAUDE_PROJECT_DIR:-.}"

file=$(jq -r '.tool_input.file_path // empty')
[ -f "$file" ] || exit 0

case "$file" in
  */vendor/*|*/node_modules/*) exit 0 ;;
  *.php)                       vendor/bin/pint --quiet "$file" >/dev/null 2>&1 || true ;;
  *.vue|*.ts)                  npx --no-install vp fmt "$file" >/dev/null 2>&1 || true ;;
esac
exit 0
