#!/bin/sh
# Runs the three suites side by side, each in its own database, and fails if any fails.
# Needs ugg_unit_test, ugg_integration_test and ugg_http_test, and UGG_TEST_DB_PASSWORD (see docs/testing.md).
cd "$(dirname "$0")/../.." || exit 1
out=$(mktemp -d)
for suite in unit integration http; do
  (UGG_TEST_DB="ugg_${suite}_test" vendor/bin/phpunit --do-not-cache-result --testsuite "$(echo "$suite" | sed 's/^./\U&/')" > "$out/$suite.log" 2>&1; echo $? > "$out/$suite.exit") &
done
wait
failed=0
for suite in unit integration http; do
  echo "== $suite"; tail -n +6 "$out/$suite.log"
  [ "$(cat "$out/$suite.exit")" = 0 ] || failed=1
done
rm -r "$out"
exit $failed
