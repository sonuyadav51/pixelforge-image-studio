#!/usr/bin/env bash
# PreToolUse (Edit|Write):
# 1. No em or en dashes in anything we write (house style, they read as AI text).
# 2. Never touch real .env files: secrets live there, edit .env.example instead.
set -euo pipefail

input=$(cat)
file=$(jq -r '.tool_input.file_path // empty' <<<"$input")

case "$(basename "$file")" in
  .env.example) ;;
  .env|.env.*)
    echo "Blocked by text-guard: do not edit $file (it holds secrets). Change .env.example and tell the developer." >&2
    exit 2 ;;
esac

text=$(jq -r '[.tool_input.content, .tool_input.new_string] | map(select(. != null)) | join("\n")' <<<"$input")
if hits=$(grep -n $'\xe2\x80\x94\|\xe2\x80\x93' <<<"$text"); then
  {
    echo "Blocked by text-guard: em or en dash found. Use ' - ', a comma or a full stop, and a plain hyphen in ranges."
    echo "$hits"
  } >&2
  exit 2
fi
exit 0
