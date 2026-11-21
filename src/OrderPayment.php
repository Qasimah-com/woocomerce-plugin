<?php
/**
 * Marks a store order as paid.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use Qasimha\Model\Order;
use WC_Order;

/**
 * The single place that completes payment on a store order, shared by the return route and the webhook.
 */
final class OrderPayment {

	/**
	 * Completes payment once; later calls are no-ops.
	 *
	 * @param WC_Order $order     The store order.
	 * @param Order    $api_order The confirmed Qasimha order.
	 * @param string   $via       "return" or "webhook", for the note.
	 * @param Logger   $logger    Plugin logger.
	 */
	public static function mark_paid( WC_Order $order, Order $api_order, string $via, Logger $logger ): bool {
		if ( $order->is_paid() || '' !== (string) $order->get_meta( OrderMeta::PAID_AT ) ) {
			return false;
		}
		$order->update_meta_data( OrderMeta::PAID_AT, gmdate( 'c' ) );
		$order->update_meta_data( OrderMeta::ORDER_ID, $api_order->id );
		$order->add_order_note(
			sprintf(
				/* translators: 1: return or webhook, 2: Qasimha order id, 3: order reference, 4: API request id */
				__( 'Payment confirmed by Qasimha via %1$s (Qasimha order %2$s, reference %3$s, request %4$s).', 'qasimha-payment-gateway' ),
				$via,
				$api_order->id,
				(string) $api_order->orderReferenceId,
				(string) $api_order->requestId
			)
		);
		$order->payment_complete( $api_order->id );
		$order->save();
		$logger->info(
			'[order] paid',
			array(
				'order_id'         => $order->get_id(),
				'qasimha_order_id' => $api_order->id,
				'reference'        => $api_order->orderReferenceId,
				'via'              => $via,
				'requestId'        => $api_order->requestId,
			)
		);

		return true;
	}
}
