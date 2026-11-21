<?php
/**
 * Webhook deliveries.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\QasimhaException;
use Qasimha\Exception\ValidationException;
use Qasimha\Exception\WebhookSignatureException;
use Qasimha\Model\WebhookEvent;
use WC_Order;

/**
 * Handles wc-api=qasimha_webhook: verify the signature, de-duplicate on the event id, re-read the order, apply the status rule.
 */
final class WebhookHandler {

	public const DEDUP_TTL = 7 * 24 * 60 * 60;

	/**
	 * Constructor.
	 *
	 * @param Settings      $settings Gateway settings.
	 * @param ClientFactory $clients  SDK client factory.
	 * @param Logger        $logger   Plugin logger.
	 * @param int|null      $now      Fixed clock for tests; null uses the current time.
	 */
	public function __construct( private Settings $settings, private ClientFactory $clients, private Logger $logger, private ?int $now = null ) {
	}

	/**
	 * Processes one delivery.
	 *
	 * @param string                $raw_body The body exactly as received.
	 * @param array<string, string> $headers  The X-Qasimha-* request headers.
	 */
	public function handle( string $raw_body, array $headers ): WebhookResponse {
		$secret = $this->settings->webhook_secret();
		if ( null === $secret ) {
			$this->logger->warning( '[webhook] no webhook secret configured' );

			return WebhookResponse::unauthorized( 'webhook_secret_not_configured' );
		}

		try {
			$client = $this->clients->create();
			$event  = $client->webhooks()->constructEvent(
				$raw_body,
				$headers,
				$secret,
				null === $this->now ? array() : array( 'now' => $this->now )
			);
		} catch ( WebhookSignatureException $exception ) {
			$this->logger->warning( '[webhook] signature rejected', array( 'reason' => $exception->reason ) );

			return WebhookResponse::unauthorized( 'signature_' . $exception->reason );
		} catch ( ConfigurationException $exception ) {
			$this->logger->warning( '[webhook] gateway not configured' );

			return WebhookResponse::unauthorized( 'not_configured' );
		} catch ( ValidationException $exception ) {
			$this->logger->warning( '[webhook] body rejected' );

			return WebhookResponse::bad_request( 'invalid_body' );
		}

		$event_id = $event->id;
		if ( null !== $event_id && $this->already_processed( $event_id ) ) {
			$this->logger->info( '[webhook] duplicate delivery', array( 'event_id' => $event_id ) );

			return WebhookResponse::ok( false, array( 'duplicate' => true ) );
		}

		$order = $this->find_order( $event );
		if ( null === $order ) {
			$this->logger->warning(
				'[webhook] no store order for delivery',
				array(
					'event_id'         => $event_id,
					'type'             => $event->type,
					'qasimha_order_id' => $event->orderId,
					'reference'        => $event->orderReferenceId,
				)
			);
			if ( null !== $event_id ) {
				$this->mark_processed( $event_id );
			}

			return WebhookResponse::ok( false, array( 'reason' => 'order_not_found' ) );
		}

		$qasimha_order_id = (string) $order->get_meta( OrderMeta::ORDER_ID );
		if ( '' === $qasimha_order_id ) {
			$qasimha_order_id = (string) $event->orderId;
		}
		try {
			$api_order = $this->clients->for_order( $order )->orders()->get( $qasimha_order_id );
		} catch ( QasimhaException $exception ) {
			$this->logger->error(
				'[webhook] could not read the order back',
				array(
					'event_id'         => $event_id,
					'order_id'         => $order->get_id(),
					'qasimha_order_id' => $qasimha_order_id,
					'code'             => $exception->errorCode,
					'status'           => $exception->httpStatus,
					'requestId'        => $exception->requestId,
				)
			);

			return WebhookResponse::retry_later( 'order_lookup_failed' );
		}

		$applied   = false;
		$reference = (string) $order->get_meta( OrderMeta::REFERENCE );
		if ( StatusRule::is_paid( $api_order, $reference, $order->get_total() ) ) {
			$applied = OrderPayment::mark_paid( $order, $api_order, 'webhook', $this->logger );
		}

		$type = strtolower( (string) $event->type );
		switch ( $type ) {
			case 'order.reversed':
			case 'order.refunded':
			case 'order.partially_refunded':
				$order->add_order_note(
					sprintf(
						/* translators: 1: refunded amount (formatted), 2: Qasimha order id, 3: event id */
						__( 'Qasimha reported a refund of %1$s on Qasimha order %2$s (event %3$s). Record a matching refund here if it was issued from the Merchant Portal.', 'qasimha-payment-gateway' ),
						wp_strip_all_tags( wc_price( (float) ( $event->amount ?? 0 ) ) ),
						$api_order->id,
						(string) $event_id
					)
				);
				$order->save();
				$applied = true;
				break;
			case 'order.voided':
				$applied = $this->cancel( $order, $type, $event_id ) || $applied;
				break;
			case 'order.cancelled':
			case 'order.expired':
				if ( ! $order->is_paid() ) {
					$applied = $this->cancel( $order, $type, $event_id ) || $applied;
				}
				break;
			case 'order.declined':
				if ( ! $order->is_paid() ) {
					$order->update_status(
						'failed',
						sprintf(
							/* translators: 1: Qasimha order id, 2: event id */
							__( 'Qasimha declined the order (Qasimha order %1$s, event %2$s).', 'qasimha-payment-gateway' ),
							$api_order->id,
							(string) $event_id
						)
					);
					$order->save();
					$applied = true;
				}
				break;
			default:
				break;
		}

		if ( null !== $event_id ) {
			$this->mark_processed( $event_id );
		}
		$this->logger->info(
			'[webhook] processed',
			array(
				'event_id'         => $event_id,
				'type'             => $type,
				'order_id'         => $order->get_id(),
				'qasimha_order_id' => $api_order->id,
				'api_status'       => $api_order->status,
				'applied'          => $applied,
			)
		);

		return WebhookResponse::ok( $applied );
	}

	/**
	 * Finds the store order for an event: by Qasimha order id when the delivery carries it, else by reference.
	 *
	 * @param WebhookEvent $event The verified event.
	 */
	private function find_order( WebhookEvent $event ): ?WC_Order {
		$order = null;
		if ( null !== $event->orderId && '' !== $event->orderId ) {
			$order = OrderMeta::find_by_order_id( $event->orderId );
		}
		if ( null === $order && null !== $event->orderReferenceId && '' !== $event->orderReferenceId ) {
			$order = OrderMeta::find_by_reference( $event->orderReferenceId );
		}

		return $order;
	}

	/**
	 * Cancels a store order because Qasimha closed its order.
	 *
	 * @param WC_Order    $order    The store order.
	 * @param string      $type     The event type.
	 * @param string|null $event_id The event id.
	 */
	private function cancel( WC_Order $order, string $type, ?string $event_id ): bool {
		if ( $order->has_status( 'cancelled' ) ) {
			return false;
		}
		$order->update_status(
			'cancelled',
			sprintf(
				/* translators: 1: event type, 2: event id */
				__( 'Cancelled because Qasimha sent %1$s (event %2$s).', 'qasimha-payment-gateway' ),
				$type,
				(string) $event_id
			)
		);
		$order->save();

		return true;
	}

	/**
	 * Whether a delivery with this event id was already handled.
	 *
	 * @param string $event_id The event id.
	 */
	private function already_processed( string $event_id ): bool {
		return false !== get_transient( self::transient_key( $event_id ) );
	}

	/**
	 * Remembers a handled event id for a week.
	 *
	 * @param string $event_id The event id.
	 */
	private function mark_processed( string $event_id ): void {
		set_transient( self::transient_key( $event_id ), time(), self::DEDUP_TTL );
	}

	/**
	 * The transient name for an event id.
	 *
	 * @param string $event_id The event id.
	 */
	public static function transient_key( string $event_id ): string {
		return 'qasimha_evt_' . md5( $event_id );
	}
}
