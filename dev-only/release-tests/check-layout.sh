#!/bin/sh
# Run inside the isolated PHP image with the extracted archive at /release.
set -eu
cd /source
testfile=dev-only/release-tests/preflight.php
php "$testfile" /release /release/public_html
reject() {
    status=0
    php "$testfile" /release "$@" >/dev/null || status=$?
    test "$status" = 1
    echo "PASS rejected root(s): $*"
}
php "$testfile" /release /release/public_html /source >/dev/null
echo "PASS unrelated public root"
reject /release/public_html /release/public_html
reject /release/public_html /release/public_html/assets
reject /release/public_html /release/public_html/assets/..
reject /release
reject /release/public_html /
reject /release/public_html /release/private
reject /release/public_html /missing
reject /release/private
reject /release/public_html /release/public_html/..
php -r '
require "/release/private/bootstrap.php";
requireOutsideRoot("/release/public_html", "/release/private");
requireOutsideRoot("/release/public_html", "/release/private/config.example.json");
foreach (["/release/public_html", "/release/public_html/index.html", "/release/private/../public_html", "/missing"] as $p) {
    try { requireOutsideRoot("/release/public_html", $p); }
    catch (RuntimeException $e) { continue; }
    exit(1);
}
echo "PASS runtime path guards\n";'
find /release -name '*.php' -exec php -l {} \; > /tmp/lint
test "$(grep -c 'No syntax errors' /tmp/lint)" = "$(find /release -name '*.php' | wc -l)"
echo "PASS PHP lint $(wc -l < /tmp/lint)"
php dev-only/inquiry/tests/run_offline_tests.php
