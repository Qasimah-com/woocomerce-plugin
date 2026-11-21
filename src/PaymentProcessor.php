<?php
/**
 * Checkout session creation.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\DuplicateOrderReferenceException;
use Qasimha\Exception\OrderDeclinedException;
use Qasimha\Exception\QasimhaException;
use Qasimha\Exception\ValidationException;
use WC_Order;

/**
 * What happens on "place order": build the session, store the Qasimha order id, hand back the redirect.
 */
final class PaymentProcessor {

	public const QUERY_ORDER   = 'qasimha_order';
	public const QUERY_TOKEN   = 'qasimha_token';
	public const QUERY_OUTCOME = 'qasimha_outcome';

	/**
	 * Constructor.
	 *
	 * @param Settings      $settings Gateway settings.
	 * @param ClientFactory $clients  SDK client factory.
	 * @param Logger        $logger   Plugin logger.
	 */
	public function __construct( private Settings $settings, private ClientFactory $clients, private Logger $logger ) {
	}

	/**
	 * Creates the checkout session for an order.
	 *
	 * @param WC_Order $order The store order.
	 * @return array{result: string, redirect?: string}
	 */
	public function process( WC_Order $order ): array {
		try {
			$client = $this->clients->create();
		} catch ( ConfigurationException $exception ) {
			$this->logger->error(
				'[checkout] gateway not configured',
				array(
					'order_id' => $order->get_id(),
					'error'    => $exception->getMessage(),
				)
			);
			wc_add_notice( Messages::unavailable(), 'error' );

			return array( 'result' => 'failure' );
		}

		$reference = OrderReference::next( $order );
		$token     = self::token();
		$order->update_meta_data( OrderMeta::RETURN_TOKEN, $token );
		$order->update_meta_data( OrderMeta::ENVIRONMENT, $this->settings->environment() );
		$order->save();

		try {
			$request = OrderMapper::to_session_request( $order, $reference, self::return_urls( $order, $token ) );
			$session = $client->checkout()->createSession( $request );
		} catch ( DuplicateOrderReferenceException $exception ) {
			return $this->duplicate( $order, $reference, $exception );
		} catch ( OrderDeclinedException $exception ) {
			return $this->declined( $order, $reference, $exception );
		} catch ( ValidationException $exception ) {
			$fields = array_map( static fn ( $error ): string => $error->field, $exception->errors );
			$order->add_order_note(
				sprintf(
					/* translators: %s: comma-separated field names */
					__( 'Qasimha refused the order before sending: %s.', 'qasimha-payment-gateway' ),
					implode( ', ', $fields )
				)
			);
			$order->save();
			$this->logger->warning(
				'[checkout] request refused locally',
				array(
					'order_id'  => $order->get_id(),
					'reference' => $reference,
					'fields'    => $fields,
				)
			);
			wc_add_notice( Messages::not_completed(), 'error' );

			return array( 'result' => 'failure' );
		} catch ( QasimhaException $exception ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: API error code, 2: API request id */
					__( 'Qasimha could not create the checkout session (code %1$s, request %2$s).', 'qasimha-payment-gateway' ),
					(string) $exception->errorCode,
					(string) $exception->requestId
				)
			);
			$order->save();
			$this->logger->error(
				'[checkout] session creation failed',
				array(
					'order_id'  => $order->get_id(),
					'reference' => $reference,
					'code'      => $exception->errorCode,
					'status'    => $exception->httpStatus,
					'requestId' => $exception->requestId,
				)
			);
			wc_add_notice( Messages::not_completed(), 'error' );

			return array( 'result' => 'failure' );
		}

		$order->update_meta_data( OrderMeta::ORDER_ID, $session->orderId );
		$order->update_meta_data( OrderMeta::PAYMENT_URL, (string) $session->paymentUrl );
		$order->add_order_note(
			sprintf(
				/* translators: 1: Qasimha order id, 2: order reference, 3: API request id */
				__( 'Qasimha checkout session created (Qasimha order %1$s, reference %2$s, request %3$s).', 'qasimha-payment-gateway' ),
				$session->orderId,
				$reference,
				(string) $session->requestId
			)
		);
		$order->save();
		$this->logger->info(
			'[checkout] session created',
			array(
				'order_id'         => $order->get_id(),
				'qasimha_order_id' => $session->orderId,
				'reference'        => $reference,
				'requestId'        => $session->requestId,
			)
		);

		if ( null === $session->paymentUrl || '' === $session->paymentUrl ) {
			wc_add_notice( Messages::not_completed(), 'error' );

			return array( 'result' => 'failure' );
		}

		return array(
			'result'   => 'success',
			'redirect' => $session->paymentUrl,
		);
	}

	/**
	 * The three return routes, carrying the order id and its one-time token.
	 *
	 * @param WC_Order $order The store order.
	 * @param string   $token The token stored on the order.
	 * @return array{success: string, failure: string, cancel: string}
	 */
	public static function return_urls( WC_Order $order, string $token ): array {
		$base = WC()->api_request_url( 'qasimha_return' );
		$make = static fn ( string $outcome ): string => add_query_arg(
			array(
				self::QUERY_ORDER   => $order->get_id(),
				self::QUERY_TOKEN   => $token,
				self::QUERY_OUTCOME => $outcome,
			),
			$base
		);

		return array(
			'success' => $make( 'success' ),
			'failure' => $make( 'failure' ),
			'cancel'  => $make( 'cancel' ),
		);
	}

	/**
	 * A fresh return token.
	 */
	public static function token(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * The reference is already taken: send the shopper to the existing checkout when the API gives it.
	 *
	 * @param WC_Order                         $order     The store order.
	 * @param string                           $reference The reference that was sent.
	 * @param DuplicateOrderReferenceException $exception The 409.
	 * @return array{result: string, redirect?: string}
	 */
	private function duplicate( WC_Order $order, string $reference, DuplicateOrderReferenceException $exception ): array {
		$order->add_order_note(
			sprintf(
				/* translators: 1: order reference, 2: Qasimha order id, 3: API request id */
				__( 'Qasimha already holds reference %1$s as order %2$s (request %3$s).', 'qasimha-payment-gateway' ),
				$reference,
				(string) $exception->existingOrderId,
				(string) $exception->requestId
			)
		);
		$this->logger->warning(
			'[checkout] duplicate order reference',
			array(
				'order_id'          => $order->get_id(),
				'reference'         => $reference,
				'existing_order_id' => $exception->existingOrderId,
				'requestId'         => $exception->requestId,
			)
		);
		if ( null !== $exception->existingPaymentUrl && '' !== $exception->existingPaymentUrl ) {
			if ( null !== $exception->existingOrderId ) {
				$order->update_meta_data( OrderMeta::ORDER_ID, $exception->existingOrderId );
			}
			$order->update_meta_data( OrderMeta::PAYMENT_URL, $exception->existingPaymentUrl );
			$order->save();

			return array(
				'result'   => 'success',
				'redirect' => $exception->existingPaymentUrl,
			);
		}
		$order->save();
		wc_add_notice( Messages::not_completed(), 'error' );

		return array( 'result' => 'failure' );
	}

	/**
	 * The order was declined: one neutral line for the shopper, a note for the merchant.
	 *
	 * @param WC_Order               $order     The store order.
	 * @param string                 $reference The reference that was sent.
	 * @param OrderDeclinedException $exception The 422.
	 * @return array{result: string}
	 */
	private function declined( WC_Order $order, string $reference, OrderDeclinedException $exception ): array {
		if ( null !== $exception->orderId ) {
			$order->update_meta_data( OrderMeta::ORDER_ID, $exception->orderId );
		}
		$order->update_status(
			'failed',
			sprintf(
				/* translators: 1: Qasimha order id, 2: order reference, 3: API request id */
				__( 'Qasimha declined the order (Qasimha order %1$s, reference %2$s, request %3$s).', 'qasimha-payment-gateway' ),
				(string) $exception->orderId,
				$reference,
				(string) $exception->requestId
			)
		);
		$order->save();
		$this->logger->info(
			'[checkout] declined',
			array(
				'order_id'         => $order->get_id(),
				'qasimha_order_id' => $exception->orderId,
				'reference'        => $reference,
				'requestId'        => $exception->requestId,
			)
		);
		wc_add_notice( Messages::declined(), 'error' );

		return array( 'result' => 'failure' );
	}
}
