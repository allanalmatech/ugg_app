#!/bin/sh
# Runs every test file, a few at a time, each in its own database, and fails if any fails.
# Needs a database account allowed to create databases named ugg_..._test (see docs/testing.md).
cd "$(dirname "$0")/../.." || exit 1
out=$(mktemp -d)
export out
find web/tests -name '*Test.php' | xargs -P "$(nproc)" -I{} sh -c '
  name=$(basename {} .php | tr A-Z a-z)
  UGG_TEST_DB="ugg_${name}_test" vendor/bin/phpunit --do-not-cache-result {} > "$out/$name.log" 2>&1 || touch "$out/failed"'
for log in "$out"/*.log; do echo "== $(basename "$log" .log)"; tail -n +6 "$log"; done
if [ -e "$out/failed" ]; then rm -r "$out"; exit 1; fi
rm -r "$out"
