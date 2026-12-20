#!/usr/bin/env sh
# Builds build/qasimha-payment-gateway-<version>.zip, the installable plugin with the SDK in vendor/.
# Runs Composer in Docker when it is not installed. Run from anywhere inside a full repository checkout.
set -eu

PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"
REPO_DIR="$(cd "$PLUGIN_DIR/../.." && pwd)"
VERSION="$(sed -n 's/^ \* Version:[[:space:]]*//p' "$PLUGIN_DIR/qasimha-payment-gateway.php" | head -1)"
[ -n "$VERSION" ] || { echo "Could not read the plugin version." >&2; exit 1; }

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
SLUG=qasimha-payment-gateway

# Install production dependencies into a scratch copy so the developer's vendor/ (with dev tools) is untouched.
mkdir -p "$STAGE/src/plugins/woocommerce" "$STAGE/src/sdks"
cp -R "$REPO_DIR/sdks/php" "$STAGE/src/sdks/php"
rm -rf "$STAGE/src/sdks/php/vendor"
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
