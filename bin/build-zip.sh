#!/usr/bin/env sh
# Builds build/qasimha-payment-gateway-<version>.zip, the installable plugin with the SDK in vendor/.
# Runs Composer in Docker when it is not installed. Run from anywhere.
set -eu

PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"
# The PHP SDK bundled in the zip: QASIMHA_PHP_SDK_DIR, sdks/php of a full checkout, or a php-sdk clone next to this repository.
SDK_DIR="${QASIMHA_PHP_SDK_DIR:-}"
if [ -z "$SDK_DIR" ]; then
    for d in "$PLUGIN_DIR/../../sdks/php" "$PLUGIN_DIR/../sparkhorizon.qasimha.php-sdk" "$PLUGIN_DIR/../php-sdk"; do
        if [ -f "$d/composer.json" ]; then SDK_DIR="$d"; break; fi
    done
fi
[ -f "$SDK_DIR/composer.json" ] || {
    echo "Qasimha PHP SDK not found. Clone it next to this repository or set QASIMHA_PHP_SDK_DIR to its folder." >&2
    exit 1
}
VERSION="$(sed -n 's/^ \* Version:[[:space:]]*//p' "$PLUGIN_DIR/qasimha-payment-gateway.php" | head -1)"
[ -n "$VERSION" ] || { echo "Could not read the plugin version." >&2; exit 1; }

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
SLUG=qasimha-payment-gateway

# Install production dependencies into a scratch copy so the developer's vendor/ (with dev tools) is untouched.
mkdir -p "$STAGE/src/plugins/woocommerce" "$STAGE/src/sdks"
mkdir "$STAGE/src/sdks/php"
(cd "$SDK_DIR" && tar cf - --exclude=./vendor --exclude=./.git .) | (cd "$STAGE/src/sdks/php" && tar xf -)
(cd "$PLUGIN_DIR" && tar cf - --exclude=./vendor --exclude=./build --exclude=./composer.lock .) | (cd "$STAGE/src/plugins/woocommerce" && tar xf -)
if command -v composer >/dev/null 2>&1; then
    (cd "$STAGE/src/plugins/woocommerce" && composer install --no-dev --optimize-autoloader --no-interaction --quiet)
else
    docker run --rm -v "$STAGE/src":/work -w /work/plugins/woocommerce composer:2 \
        composer install --no-dev --optimize-autoloader --no-interaction --quiet
fi

mkdir "$STAGE/$SLUG"
for f in qasimha-payment-gateway.php uninstall.php readme.txt LICENSE src assets languages vendor; do
    cp -R "$STAGE/src/plugins/woocommerce/$f" "$STAGE/$SLUG/"
done
mkdir -p "$PLUGIN_DIR/build"
OUT="$PLUGIN_DIR/build/$SLUG-$VERSION.zip"
rm -f "$OUT"
(cd "$STAGE" && zip -qr "$OUT" "$SLUG")
echo "$OUT"
