#!/usr/bin/env bash
# Fail if the current agent branch touches protected paths, in either repo.
# Usage: bash harness/scripts/guard.sh   (both repos must have origin/main fetched)
set -euo pipefail
cd "$(dirname "$0")/../.."
fail=0
h=$(git diff --name-only origin/main...HEAD | grep -E '^(\.github/|harness/|CLAUDE\.md$|composer\.(json|lock)$|phpunit\.xml\.dist$|tests/_support/)' || true)
a=$(git -C app diff --name-only origin/main...HEAD | grep -E '^(Config/|Libraries/Secret/|Libraries/fpdf|ThirdParty/|AGENTS\.md$|\.gitignore$)' || true)
[ -z "$h" ] || { echo "::error::protected harness paths changed:"; echo "$h"; fail=1; }
[ -z "$a" ] || { echo "::error::protected fork paths changed:"; echo "$a"; fail=1; }
# The fork diff goes upstream; it must not carry tests or harness files.
t=$(git -C app diff --name-only origin/main...HEAD | grep -iE '(^|/)(tests?|harness|intents)/|CLAUDE\.md$' || true)
[ -z "$t" ] || { echo "::error::harness material in the fork diff:"; echo "$t"; fail=1; }
[ "$fail" = 0 ] && echo "ok: no protected paths touched"
exit "$fail"
