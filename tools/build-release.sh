#!/usr/bin/env bash
# Build the wordpress.org release zip: itsmanzur-docs-<version>.zip
#
# Usage: tools/build-release.sh [composer-command]
#
# Same package as "npm run package", under a versioned name. Pass the composer
# command when it is not simply "composer"; use an absolute path for a .phar.
set -euo pipefail

cd "$(dirname "$0")/.."

SLUG="itsmanzur-docs"
VERSION="$(sed -n "s/^ \* Version:[[:space:]]*//p" "$SLUG.php" | tr -d '\r')"

ITSDZ_COMPOSER="${1:-composer}" npm run package
mv -f "$SLUG.zip" "$SLUG-$VERSION.zip"
echo "OK: $PWD/$SLUG-$VERSION.zip"
