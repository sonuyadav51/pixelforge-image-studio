#!/usr/bin/env bash
# Fails if any tracked text file contains an em or en dash.
# House style: use " - ", a comma or a full stop instead.
set -euo pipefail
cd "$(dirname "$0")/.."

if git grep -n -I $'\xe2\x80\x94\|\xe2\x80\x93' -- . ':!vendor' ':!node_modules' ':!package-lock.json' ':!composer.lock' ':!scripts/check-dashes.sh'; then
  echo "Found em or en dashes above. Replace them with ' - ', a comma or a full stop." >&2
  exit 1
fi
echo "No em or en dashes."
