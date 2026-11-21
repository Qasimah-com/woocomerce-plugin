<?php
/**
 * The one rule that marks a store order as paid.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use Qasimha\Exception\ValidationException;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Model\Order;
use Qasimha\Money;

/**
 * A Qasimha order pays a store order only when it is Confirmed, carries the same reference and the same total, to the halala.
 */
final class StatusRule {

	/**
	 * Applies the rule.
	 *
	 * @param Order            $api_order          The order as read back from the API.
	 * @param string           $expected_reference The reference the store sent.
	 * @param float|int|string $expected_total     The store order total.
	 */
	public static function is_paid( Order $api_order, string $expected_reference, float|int|string $expected_total ): bool {
		if ( OrderStatus::CONFIRMED !== $api_order->status ) {
			return false;
		}
		if ( '' === $expected_reference || $api_order->orderReferenceId !== $expected_reference ) {
			return false;
		}
		if ( null === $api_order->totalAmount ) {
			return false;
		}
		try {
			return Money::halalas( $api_order->totalAmount ) === Money::halalas( self::two_decimals( $expected_total ) );
		} catch ( ValidationException ) {
			return false;
		}
	}

	/**
	 * Formats a store amount with exactly two decimals.
	 *
	 * @param float|int|string $amount The amount.
	 */
	public static function two_decimals( float|int|string $amount ): string {
		return number_format( (float) $amount, 2, '.', '' );
	}
}
