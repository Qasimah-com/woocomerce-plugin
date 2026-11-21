<?php
/**
 * Plugin Name: Qasimha Payment Gateway
 * Description: Accept Qasimha — pay in instalments — on your WooCommerce store.
 * Version: 0.1.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * WC requires at least: 8.0
 * WC tested up to: 11.1
 * Author: Qasimha
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: qasimha-payment-gateway
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

define( 'QASIMHA_PG_VERSION', '0.1.0' );
define( 'QASIMHA_PG_FILE', __FILE__ );
define( 'QASIMHA_PG_DIR', plugin_dir_path( __FILE__ ) );
define( 'QASIMHA_PG_URL', plugin_dir_url( __FILE__ ) );

/**
 * Tells the admin that the plugin was installed from source without its dependencies.
 */
function qasimha_pg_missing_vendor_notice(): void {
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Qasimha Payment Gateway is missing its vendor directory. Install the release zip, or run "composer install --no-dev" in the plugin directory.', 'qasimha-payment-gateway' );
	echo '</p></div>';
}

/**
 * Declares HPOS and cart/checkout block compatibility.
 */
function qasimha_pg_declare_compatibility(): void {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}

$qasimha_pg_autoload = __DIR__ . '/vendor/autoload.php';
if ( ! is_readable( $qasimha_pg_autoload ) ) {
	add_action( 'admin_notices', 'qasimha_pg_missing_vendor_notice' );
	return;
}
require_once $qasimha_pg_autoload;

add_action( 'before_woocommerce_init', 'qasimha_pg_declare_compatibility' );
add_action( 'plugins_loaded', array( \Qasimha\WooCommerce\Plugin::class, 'boot' ) );
