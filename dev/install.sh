#!/usr/bin/env sh
# Starts the disposable store, installs WooCommerce and the built plugin zip, and confirms the gateway is registered.
# Run bin/build-zip.sh first. Store: http://localhost:8080 (admin / admin); set QASIMHA_DEV_PORT to use another port.
set -eu

DEV_DIR="$(cd "$(dirname "$0")" && pwd)"
PORT="${QASIMHA_DEV_PORT:-8080}"
export QASIMHA_DEV_PORT="$PORT"
COMPOSE="docker compose -f $DEV_DIR/docker-compose.yml"
ZIP="$(ls "$DEV_DIR"/../build/qasimha-payment-gateway-*.zip 2>/dev/null | head -1 || true)"
if [ -z "$ZIP" ]; then
    echo "No zip in build/. Run bin/build-zip.sh first." >&2
    exit 1
fi

wp() { $COMPOSE run --rm -T cli wp "$@"; }

$COMPOSE up -d db wordpress

printf 'Waiting for the WordPress files (the database is gated by its own healthcheck)'
attempt=0
until wp core version >/dev/null 2>&1; do
    attempt=$((attempt + 1))
    if [ "$attempt" -gt 60 ]; then
        echo; echo "WordPress did not come up." >&2
        exit 1
    fi
    printf '.'
    sleep 3
done
echo

if ! wp core is-installed >/dev/null 2>&1; then
    wp core install --url=http://localhost:$PORT --title="Qasimha Dev Store" \
        --admin_user=admin --admin_password=admin --admin_email=admin@localhost.test --skip-email
fi

wp plugin is-installed woocommerce >/dev/null 2>&1 || wp plugin install woocommerce
wp plugin activate woocommerce
wp option update woocommerce_currency SAR >/dev/null
wp option update woocommerce_default_country SA >/dev/null

wp plugin install "/build/$(basename "$ZIP")" --force
wp plugin activate qasimha-payment-gateway

echo "--- activation check ---"
wp plugin is-active qasimha-payment-gateway && echo "plugin active: yes"
wp eval '
$gateways = WC()->payment_gateways()->payment_gateways();
echo "WordPress " . get_bloginfo( "version" ) . ", WooCommerce " . WC()->version . ", PHP " . PHP_VERSION . "\n";
echo "gateway class: " . ( class_exists( "Qasimha\\WooCommerce\\Gateway" ) ? "loaded" : "MISSING" ) . "\n";
echo "sdk class: " . ( class_exists( "Qasimha\\Client" ) ? "loaded" : "MISSING" ) . "\n";
echo "gateway registered: " . ( isset( $gateways["qasimha"] ) ? "yes" : "NO" ) . "\n";
if ( isset( $gateways["qasimha"] ) ) {
    ob_start();
    $gateways["qasimha"]->admin_options();
    $html = (string) ob_get_clean();
    echo "settings page renders: " . ( str_contains( $html, "woocommerce_qasimha_sandbox_secret_key" ) ? "yes" : "NO" ) . "\n";
}
echo "webhook url: " . WC()->api_request_url( "qasimha_webhook" ) . "\n";
'
