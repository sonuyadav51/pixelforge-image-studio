#!/usr/bin/env bash
# Stop: before Claude says "done", run the test suite if PHP code changed.
# Exit 2 sends the failure back to Claude so it fixes it first.
set -uo pipefail
cd "${CLAUDE_PROJECT_DIR:-.}"

input=$(cat)
# Avoid an endless loop: if we already sent Claude back once, let it stop.
[ "$(jq -r '.stop_hook_active // false' <<<"$input")" = "true" ] && exit 0

# Only when there are uncommitted PHP changes.
git status --porcelain -- '*.php' | grep -q . || exit 0

if ! output=$(php artisan test --compact 2>&1); then
  {
    echo "Tests are failing. Fix them before finishing:"
    tail -n 40 <<<"$output"
  } >&2
  exit 2
fi
exit 0
