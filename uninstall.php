<?php
/**
 * Removes the plugin's options and webhook de-duplication transients. Order meta and notes are the merchant's records and stay.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'woocommerce_qasimha_settings' );

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transients keyed by webhook event id cannot be enumerated through the Options API.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_qasimha_evt_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_qasimha_evt_' ) . '%'
	)
);
