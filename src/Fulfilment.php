<?php
/**
 * Fulfilment, refunds and cancellation.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use Qasimha\Exception\QasimhaException;
use Qasimha\Model\Enum\OrderStatus;
use WC_Order;
use WP_Error;

/**
 * Reports the store order's lifecycle to Qasimha after payment: fulfil on completion, refund from the admin, cancel when unpaid.
 */
final class Fulfilment {

	/**
	 * Constructor.
	 *
	 * @param ClientFactory $clients SDK client factory.
	 * @param Logger        $logger  Plugin logger.
	 */
	public function __construct( private ClientFactory $clients, private Logger $logger ) {
	}

	/**
	 * Reports fulfilment when the store order is completed. Runs once per order.
	 *
	 * @param int $order_id The store order id.
	 */
	public function on_completed( int $order_id ): void {
		$order = $this->qasimha_order( $order_id );
		if ( null === $order ) {
			return;
		}
		if ( '' !== (string) $order->get_meta( OrderMeta::FULFILLED_AT ) ) {
			return;
		}
		$qasimha_order_id = (string) $order->get_meta( OrderMeta::ORDER_ID );

		try {
			$result = $this->clients->for_order( $order )->orders()->fulfill(
				$qasimha_order_id,
				array( 'shippedAmount' => StatusRule::two_decimals( $order->get_total() ) )
			);
		} catch ( QasimhaException $exception ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: API message, 2: API error code, 3: API request id */
					__( 'Qasimha fulfilment failed: %1$s (code %2$s, request %3$s).', 'qasimha-payment-gateway' ),
					$exception->getMessage(),
					(string) $exception->errorCode,
					(string) $exception->requestId
				)
			);
			$order->save();
			$this->logger->error(
				'[fulfil] failed',
				array(
					'order_id'         => $order->get_id(),
					'qasimha_order_id' => $qasimha_order_id,
					'code'             => $exception->errorCode,
					'status'           => $exception->httpStatus,
					'requestId'        => $exception->requestId,
				)
			);

			return;
		}

		$order->update_meta_data( OrderMeta::FULFILLED_AT, gmdate( 'c' ) );
		$order->add_order_note(
			sprintf(
				/* translators: 1: Qasimha order status, 2: API request id */
				__( 'Fulfilment reported to Qasimha (status %1$s, request %2$s).', 'qasimha-payment-gateway' ),
				(string) $result->status,
				(string) $result->requestId
			)
		);
		$order->save();
		$this->logger->info(
			'[fulfil] reported',
			array(
				'order_id'         => $order->get_id(),
				'qasimha_order_id' => $qasimha_order_id,
				'api_status'       => $result->status,
				'requestId'        => $result->requestId,
			)
		);
	}

	/**
	 * Cancels the Qasimha order when an unpaid store order is cancelled and the checkout is still open.
	 *
	 * @param int $order_id The store order id.
	 */
	public function on_cancelled( int $order_id ): void {
		$order = $this->qasimha_order( $order_id );
		if ( null === $order || $order->is_paid() || '' !== (string) $order->get_meta( OrderMeta::PAID_AT ) ) {
			return;
		}
		$qasimha_order_id = (string) $order->get_meta( OrderMeta::ORDER_ID );

		try {
			$client    = $this->clients->for_order( $order );
			$api_order = $client->orders()->get( $qasimha_order_id );
			if ( OrderStatus::AWAITING_CHECKOUT !== $api_order->status ) {
				return;
			}
			$result = $client->orders()->cancel( $qasimha_order_id );
		} catch ( QasimhaException $exception ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: API message, 2: API error code, 3: API request id */
					__( 'Qasimha cancellation failed: %1$s (code %2$s, request %3$s).', 'qasimha-payment-gateway' ),
					$exception->getMessage(),
					(string) $exception->errorCode,
					(string) $exception->requestId
				)
			);
			$order->save();
			$this->logger->error(
				'[cancel] failed',
				array(
					'order_id'         => $order->get_id(),
					'qasimha_order_id' => $qasimha_order_id,
					'code'             => $exception->errorCode,
					'requestId'        => $exception->requestId,
				)
			);

			return;
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: Qasimha order status, 2: API request id */
				__( 'Qasimha order cancelled (status %1$s, request %2$s).', 'qasimha-payment-gateway' ),
				(string) $result->status,
				(string) $result->requestId
			)
		);
		$order->save();
		$this->logger->info(
			'[cancel] done',
			array(
				'order_id'         => $order->get_id(),
				'qasimha_order_id' => $qasimha_order_id,
				'requestId'        => $result->requestId,
			)
		);
	}

	/**
	 * Refunds through Qasimha. WooCommerce keeps the refund record only when this returns true.
	 *
	 * @param WC_Order $order  The store order.
	 * @param float    $amount Amount to refund.
	 * @param string   $reason Reason entered by the admin.
	 * @return true|WP_Error
	 */
	public function refund( WC_Order $order, float $amount, string $reason ): bool|WP_Error {
		$qasimha_order_id = (string) $order->get_meta( OrderMeta::ORDER_ID );
		if ( '' === $qasimha_order_id ) {
			return new WP_Error( 'qasimha_refund', __( 'This order has no Qasimha payment to refund.', 'qasimha-payment-gateway' ) );
		}
		if ( $amount <= 0 ) {
			return new WP_Error( 'qasimha_refund', __( 'Enter a refund amount greater than zero.', 'qasimha-payment-gateway' ) );
		}

		$request = array( 'amount' => StatusRule::two_decimals( $amount ) );
		$reason  = trim( $reason );
		if ( '' !== $reason ) {
			$request['reason'] = mb_substr( $reason, 0, 500 );
		}

		try {
			$result = $this->clients->for_order( $order )->orders()->refund( $qasimha_order_id, $request );
		} catch ( QasimhaException $exception ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: refund amount (formatted), 2: API message, 3: API error code, 4: API request id */
					__( 'Qasimha refused a refund of %1$s: %2$s (code %3$s, request %4$s).', 'qasimha-payment-gateway' ),
					wp_strip_all_tags( wc_price( $amount ) ),
					$exception->getMessage(),
					(string) $exception->errorCode,
					(string) $exception->requestId
				)
			);
			$order->save();
			$this->logger->error(
				'[refund] refused',
				array(
					'order_id'         => $order->get_id(),
					'qasimha_order_id' => $qasimha_order_id,
					'code'             => $exception->errorCode,
					'status'           => $exception->httpStatus,
					'requestId'        => $exception->requestId,
				)
			);

			return new WP_Error( 'qasimha_refund', $exception->getMessage() );
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: refund amount (formatted), 2: total refunded so far (formatted), 3: Qasimha order status, 4: API request id */
				__( 'Refund of %1$s sent to Qasimha (refunded so far %2$s, status %3$s, request %4$s).', 'qasimha-payment-gateway' ),
				wp_strip_all_tags( wc_price( $amount ) ),
				wp_strip_all_tags( wc_price( (float) ( $result->refundedAmount ?? 0 ) ) ),
				(string) $result->status,
				(string) $result->requestId
			)
		);
		$order->save();
		$this->logger->info(
			'[refund] sent',
			array(
				'order_id'         => $order->get_id(),
				'qasimha_order_id' => $qasimha_order_id,
				'api_status'       => $result->status,
				'requestId'        => $result->requestId,
			)
		);

		return true;
	}

	/**
	 * Loads a store order paid through this gateway that holds a Qasimha order id.
	 *
	 * @param int $order_id The store order id.
	 */
	private function qasimha_order( int $order_id ): ?WC_Order {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || Gateway::ID !== $order->get_payment_method() ) {
			return null;
		}

		return '' === (string) $order->get_meta( OrderMeta::ORDER_ID ) ? null : $order;
	}
}
