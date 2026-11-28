#!/bin/sh
# Sets version.json's build number (commits so far + 1) and date before each commit, and stages it.
# Installed as .git/hooks/pre-commit (see docs/HANDOFF.md). Release numbers in version.json are set by hand.
root=$(git rev-parse --show-toplevel) || exit 0
f="$root/version.json"
[ -f "$f" ] || exit 0
n=$(( $(git rev-list --count HEAD 2>/dev/null || echo 0) + 1 ))
d=$(date +%Y-%m-%d)
sed -i.bak -E "s/\"build\": *[0-9]+/\"build\": $n/; s/\"date\": *\"[0-9-]*\"/\"date\": \"$d\"/" "$f" && rm -f "$f.bak"
git add "$f"
exit 0
