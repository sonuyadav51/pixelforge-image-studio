#!/usr/bin/env bash
# SessionStart: give a new session the current state of the work.
cd "${CLAUDE_PROJECT_DIR:-.}"
echo "Branch: $(git branch --show-current)"
echo "Uncommitted changes:"; git status --short | head -20
if [ -f PROGRESS.md ]; then
  echo; echo "PROGRESS.md (top):"; head -n 40 PROGRESS.md
fi
exit 0
