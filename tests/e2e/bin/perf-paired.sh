#!/usr/bin/env bash
# PERF-07: measure the framework under test and a reference release, turn by turn, on this machine.
#
#   bash packages/framework/tests/e2e/bin/perf-paired.sh <reference> <output directory> <spec> [rounds]
#
# Run from the site's root, once the DDEV site is installed with packages/framework and the
# browser tests are installed (E2E_HOME_URL and E2E_SITE_DIR as for them). Both sides share
# the site, its database and its theme; only vendor/ is exchanged. The output directory gets
# current-<n>.json and reference-<n>.json for bin/perf-compare.ts.
#
# It rewrites vendor/: use a disposable site.
set -euo pipefail

reference=$1
out=$(realpath -m "$2")
spec=$3
rounds=${4:-5}
framework=packages/framework
work=.perf07

rm -rf "$work" packages/framework-reference
mkdir -p "$work" "$out" packages/framework-reference
git -C "$framework" archive "$reference" | tar -x -C packages/framework-reference

# Resolve the reference's own dependencies in a second vendor/, then put the first back
cp -a vendor "$work/current"
cp composer.json composer.lock "$work/"
ddev composer config repositories.framework '{"type": "path", "url": "packages/framework-reference", "options": {"symlink": false, "versions": {"pollora/framework": "13.998.0"}}}'
ddev composer require pollora/framework:13.998.0 --with-all-dependencies --no-interaction --no-progress
mv vendor "$work/reference"
mv "$work/current" vendor
cp "$work/composer.json" "$work/composer.lock" .
active=current

# Make one side the installed one, with nothing cached from the other
activate() {
    if [ "$1" != "$active" ]; then
        mv vendor "$work/$active"
        mv "$work/$1" vendor
        active=$1
    fi

    rm -f bootstrap/cache/*.php
    ddev exec php artisan package:discover
    ddev exec php artisan discovery:clear
    # A new PHP-FPM has an empty opcache: the same paths now hold other code
    ddev exec killall -USR2 php-fpm
    ddev exec curl --silent --show-error --fail --insecure --retry 10 --retry-delay 1 --retry-all-errors --output /dev/null "'${E2E_HOME_URL}/?rest_route=/'"

    local expected=13.999.0
    [ "$1" = current ] || expected=13.998.0

    if ! grep -q "'pretty_version' => '$expected'" vendor/composer/installed.php; then
        echo "The $1 side should have pollora/framework $expected installed" >&2
        exit 1
    fi
}

for round in $(seq 1 "$rounds"); do
    # Alternate which side goes first, so a machine that drifts does not favour one
    if [ $((round % 2)) -eq 1 ]; then
        sides="current reference"
    else
        sides="reference current"
    fi

    for side in $sides; do
        echo "::group::Round $round, $side"
        activate "$side"
        # A failure does not end the night: what was measured is in the file, and the
        # comparison fails on a metric or a pair that is not there
        (cd "$framework/tests/e2e" && E2E_PERF=1 E2E_PERF_OUT="$out/$side-$round.json" npx playwright test "$spec") \
            || echo "::warning::Playwright failed on round $round, $side side"
        echo "::endgroup::"
    done
done

activate current
