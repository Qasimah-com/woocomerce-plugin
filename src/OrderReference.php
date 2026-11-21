<?php
/**
 * Order reference strategy.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use WC_Order;

/**
 * Builds the orderReferenceId for each checkout attempt: the order number, then "number-2", "number-3" on retries.
 */
final class OrderReference {

	/**
	 * Reserves the next reference for an order and records it in the order meta (unsaved).
	 *
	 * @param WC_Order $order The store order.
	 */
	public static function next( WC_Order $order ): string {
		$attempt = (int) $order->get_meta( OrderMeta::ATTEMPT ) + 1;
		$number  = preg_replace( '/\s+/', '', (string) $order->get_order_number() );
		$number  = '' === $number || null === $number ? (string) $order->get_id() : $number;

		$reference = 1 === $attempt ? $number : $number . '-' . $attempt;
		if ( strlen( $reference ) > 255 ) {
			$reference = substr( $reference, 0, 255 );
		}

		$order->update_meta_data( OrderMeta::ATTEMPT, $attempt );
		$order->update_meta_data( OrderMeta::REFERENCE, $reference );

		return $reference;
	}
}
