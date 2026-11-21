<?php
/**
 * The shopper's return from the hosted checkout.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use Qasimha\Exception\QasimhaException;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Model\Order;
use WC_Order;

/**
 * Handles wc-api=qasimha_return. Nothing changes on the strength of the URL: the order is read back from the API first.
 */
final class ReturnHandler {

	/**
	 * Constructor.
	 *
	 * @param ClientFactory $clients SDK client factory.
	 * @param Logger        $logger  Plugin logger.
	 */
	public function __construct( private ClientFactory $clients, private Logger $logger ) {
	}

	/**
	 * Processes the return and gives the URL to send the shopper to.
	 *
	 * @param array<string, mixed> $query The request's query parameters (unslashed).
	 */
	public function handle( array $query ): string {
		$order_id = absint( $query[ PaymentProcessor::QUERY_ORDER ] ?? 0 );
		$token    = sanitize_text_field( (string) ( $query[ PaymentProcessor::QUERY_TOKEN ] ?? '' ) );
		$outcome  = sanitize_key( (string) ( $query[ PaymentProcessor::QUERY_OUTCOME ] ?? '' ) );

		$order = $order_id > 0 ? wc_get_order( $order_id ) : null;
		if ( ! $order instanceof WC_Order || '' === $token || ! hash_equals( (string) $order->get_meta( OrderMeta::RETURN_TOKEN ), $token ) ) {
			$this->logger->warning(
				'[return] rejected',
				array(
					'order_id' => $order_id,
					'reason'   => 'token',
				)
			);
			wc_add_notice( Messages::not_completed(), 'error' );

			return wc_get_checkout_url();
		}

		if ( $order->is_paid() ) {
			return $order->get_checkout_order_received_url();
		}

		$api_order = $this->read( $order );
		$reference = (string) $order->get_meta( OrderMeta::REFERENCE );
		if ( null !== $api_order && StatusRule::is_paid( $api_order, $reference, $order->get_total() ) ) {
			OrderPayment::mark_paid( $order, $api_order, 'return', $this->logger );

			return $order->get_checkout_order_received_url();
		}

		if ( 'cancel' === $outcome ) {
			$order->add_order_note( __( 'The shopper left the Qasimha checkout without paying.', 'qasimha-payment-gateway' ) );
			$order->save();
			$this->logger->info( '[return] cancelled', array( 'order_id' => $order->get_id() ) );
			wc_add_notice( Messages::cancelled(), 'notice' );

			return wc_get_cart_url();
		}

		if ( null !== $api_order && OrderStatus::DECLINED === $api_order->status ) {
			$order->update_status(
				'failed',
				sprintf(
					/* translators: 1: Qasimha order id, 2: API request id */
					__( 'Qasimha declined the order (Qasimha order %1$s, request %2$s).', 'qasimha-payment-gateway' ),
					$api_order->id,
					(string) $api_order->requestId
				)
			);
			$order->save();
			$this->logger->info(
				'[return] declined',
				array(
					'order_id'         => $order->get_id(),
					'qasimha_order_id' => $api_order->id,
				)
			);
			wc_add_notice( Messages::declined(), 'error' );

			return wc_get_checkout_url();
		}

		$order->add_order_note(
			sprintf(
				/* translators: %s: Qasimha order status, or "unknown" */
				__( 'The shopper returned from Qasimha but the payment is not confirmed (status %s).', 'qasimha-payment-gateway' ),
				null !== $api_order && null !== $api_order->status ? $api_order->status : 'unknown'
			)
		);
		$order->save();
		$this->logger->info(
			'[return] not completed',
			array(
				'order_id' => $order->get_id(),
				'status'   => $api_order?->status,
				'outcome'  => $outcome,
			)
		);
		wc_add_notice( Messages::not_completed(), 'error' );

		return wc_get_checkout_url();
	}

	/**
	 * Reads the Qasimha order back; null when there is none or the API cannot be reached.
	 *
	 * @param WC_Order $order The store order.
	 */
	private function read( WC_Order $order ): ?Order {
		$qasimha_order_id = (string) $order->get_meta( OrderMeta::ORDER_ID );
		if ( '' === $qasimha_order_id ) {
			return null;
		}
		try {
			return $this->clients->for_order( $order )->orders()->get( $qasimha_order_id );
		} catch ( QasimhaException $exception ) {
			$this->logger->error(
				'[return] could not read the order back',
				array(
					'order_id'         => $order->get_id(),
					'qasimha_order_id' => $qasimha_order_id,
					'code'             => $exception->errorCode,
					'status'           => $exception->httpStatus,
					'requestId'        => $exception->requestId,
				)
			);

			return null;
		}
	}
}
