#!/bin/sh
# Inside a disposable container. All changes are confined to a new tmpfs fixture.
set -eu
dir=$(mktemp -d /tmp/transfer.XXXXXX)
cp -R /release "$dir/candidate"
cd "$dir"
verify() {
    php /source/dev-only/release-tests/verify-transfer.php candidate /files.sha256 "$1"
}
reject() {
    status=0
    verify "$2" >/dev/null 2>&1 || status=$?
    test "$status" = 1
    echo "PASS rejected $1"
}
verify "$1"
reject wrong-manifest "$(printf '%064d' 0)"
mv candidate/public_html/.htaccess hidden
reject missing-dotfile "$1"
mv hidden candidate/public_html/.htaccess
ln -s ../private candidate/public_html/alias
reject linked-directory "$1"
mv candidate/public_html/alias outside
touch candidate/public_html/extra
reject unexpected-file "$1"
mv candidate/public_html/extra extra
ln candidate/private/schema.sql duplicate
reject hardlink "$1"
printf 'x' >> candidate/public_html/index.html
mv candidate/private/schema.sql original
cp original candidate/private/schema.sql
reject changed-content "$1"
