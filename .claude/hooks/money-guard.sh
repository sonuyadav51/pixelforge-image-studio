#!/usr/bin/env bash
# PreToolUse (Edit|Write): keep floating point maths out of money code.
# Money is stored as integer nanodollars. Floats drift, so one stray
# (float) or round() can make our costs differ from Pixelforge's.
# Exit 2 blocks the edit and tells Claude why.
set -euo pipefail

input=$(cat)
file=$(jq -r '.tool_input.file_path // empty' <<<"$input")

case "$file" in
  */app/Pricing/*|*/app/Billing/*|*/app/Support/Nanodollars.php|*/app/Actions/ApplyGenerationUpdate.php) ;;
  *) exit 0 ;;
esac

# New text written by Write (content) or Edit (new_string).
text=$(jq -r '[.tool_input.content, .tool_input.new_string] | map(select(. != null)) | join("\n")' <<<"$input")

pattern='\(float\)|floatval\(|\bfloat \$|: ?float\b|\bround\(|\bfloor\(|\bceil\(|number_format\(|\bfdiv\('
if hits=$(grep -nE "$pattern" <<<"$text"); then
  {
    echo "Blocked by money-guard: float maths in money code ($file)."
    echo "Use integer nanodollars, intdiv() and Brick\\Math\\BigDecimal for parsing. See CLAUDE.md 'Money rules'."
    echo "$hits"
  } >&2
  exit 2
fi
exit 0
