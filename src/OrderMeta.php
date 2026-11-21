<?php
/**
 * Order meta keys and lookups.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use WC_Order;

/**
 * The order meta the plugin writes, and the lookups the webhook needs.
 */
final class OrderMeta {

	public const ORDER_ID     = '_qasimha_order_id';
	public const REFERENCE    = '_qasimha_order_reference';
	public const ATTEMPT      = '_qasimha_attempt';
	public const RETURN_TOKEN = '_qasimha_return_token';
	public const ENVIRONMENT  = '_qasimha_environment';
	public const PAYMENT_URL  = '_qasimha_payment_url';
	public const PAID_AT      = '_qasimha_paid_at';
	public const FULFILLED_AT = '_qasimha_fulfilled';

	/**
	 * Finds the store order that sent a given order reference.
	 *
	 * @param string $reference The orderReferenceId sent to Qasimha.
	 */
	public static function find_by_reference( string $reference ): ?WC_Order {
		return '' === $reference ? null : self::find( self::REFERENCE, $reference );
	}

	/**
	 * Finds the store order holding a given Qasimha order id.
	 *
	 * @param string $qasimha_order_id The Qasimha order id.
	 */
	public static function find_by_order_id( string $qasimha_order_id ): ?WC_Order {
		return '' === $qasimha_order_id ? null : self::find( self::ORDER_ID, $qasimha_order_id );
	}

	/**
	 * Looks an order up by one meta value.
	 *
	 * @param string $key   Meta key.
	 * @param string $value Meta value.
	 */
	private static function find( string $key, string $value ): ?WC_Order {
		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'type'       => 'shop_order',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the only lookup by Qasimha reference; one row, indexed by WooCommerce.
				'meta_query' => array(
					array(
						'key'   => $key,
						'value' => $value,
					),
				),
			)
		);
		if ( ! is_array( $orders ) ) {
			return null;
		}
		$order = reset( $orders );

		return $order instanceof WC_Order ? $order : null;
	}
}
