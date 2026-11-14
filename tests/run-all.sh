#!/usr/bin/env bash
# Everything in one go: PHP syntax of every file, the push-crypto test, then the end-to-end and feature tests
# against a running install. Prints one line per suite and exits non-zero if anything failed.
#
#   BASE_URL=http://localhost/aqarat APP_DIR=/path/to/aqarat [PHP_AS=www-data] tests/run-all.sh
#
# The e2e and feature suites expect a FRESH demo install (tests/reset-demo.sh makes one).
set -u
cd "$(dirname "$0")/.."
: "${BASE_URL:?set BASE_URL, e.g. http://localhost/aqarat}"
: "${APP_DIR:?set APP_DIR, the folder the site runs from}"
fail=0
bad=$(find app bin index.php -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v '^No syntax errors' || true)
if [ -n "$bad" ]; then echo "php -l      FAIL"; echo "$bad"; fail=1; else echo "php -l      ok"; fi
if php bin/version-assets.php --check >/dev/null 2>&1; then echo "versions    ok"; else echo "versions    FAIL (run: php bin/version-assets.php)"; fail=1; fi
out=$(php tests/push_test.php 2>&1); n=$(grep -c '^FAIL' <<<"$out" || true)
echo "push        $n failure(s)"; [ "$n" = 0 ] || { grep '^FAIL' <<<"$out"; fail=1; }
for suite in e2e features_test; do
    out=$(BASE_URL="$BASE_URL" APP_DIR="$APP_DIR" PHP_AS="${PHP_AS:-}" timeout 900 python3 "tests/$suite.py" 2>&1)
    n=$(grep -c '^FAIL' <<<"$out" || true)
    printf '%-11s %s failure(s)\n' "$suite" "$n"
    if [ "$n" != 0 ] || ! grep -q '0 failure(s)' <<<"$out"; then grep -E '^FAIL|Error|Traceback' <<<"$out" | head -20; fail=1; fi
done
exit $fail
