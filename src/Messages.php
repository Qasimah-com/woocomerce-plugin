<?php
/**
 * Shopper-facing notices.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

/**
 * The notices the shopper can see. A decline is always the same one line and never carries a reason.
 */
final class Messages {

	/**
	 * The one decline line, used for every rejection.
	 */
	public static function declined(): string {
		return __( 'Payment with Qasimha was not approved due to financial ineligibility. Please choose another payment method.', 'qasimha-payment-gateway' );
	}

	/**
	 * Shown when the payment did not finish, whatever the cause.
	 */
	public static function not_completed(): string {
		return __( 'Your Qasimha payment was not completed. Please try again or choose another payment method.', 'qasimha-payment-gateway' );
	}

	/**
	 * Shown when the shopper left the Qasimha checkout.
	 */
	public static function cancelled(): string {
		return __( 'You cancelled the Qasimha payment. Your cart has been kept.', 'qasimha-payment-gateway' );
	}

	/**
	 * Shown when the gateway is not configured or the API cannot be reached.
	 */
	public static function unavailable(): string {
		return __( 'Qasimha is not available right now. Please choose another payment method.', 'qasimha-payment-gateway' );
	}
}
