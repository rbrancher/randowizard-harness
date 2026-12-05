#!/usr/bin/env bash
# Syntax-check every PHP file in the fork and in tests/. Fails on the first parse error.
set -euo pipefail
cd "$(dirname "$0")/../.."
fail=0
while IFS= read -r -d '' f; do
  out=$(php -l "$f" 2>&1) || { echo "$out"; fail=1; }
done < <(find app tests -name '*.php' \
           -not -path 'app/Config/*' -not -path 'app/Libraries/fpdf/*' \
           -not -path 'app/Libraries/fpdf186/*' -not -path 'app/ThirdParty/*' -print0)
[ "$fail" = 0 ] && echo "ok: php -l clean"
exit "$fail"
