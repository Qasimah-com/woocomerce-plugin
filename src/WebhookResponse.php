<?php
/**
 * Webhook route response.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

/**
 * The HTTP status and JSON body the webhook route answers with.
 */
final class WebhookResponse {

	/**
	 * Constructor.
	 *
	 * @param int                  $status HTTP status.
	 * @param array<string, mixed> $body   JSON body.
	 */
	public function __construct( public readonly int $status, public readonly array $body ) {
	}

	/**
	 * A 200 answer.
	 *
	 * @param bool                 $applied Whether the delivery changed the store order.
	 * @param array<string, mixed> $extra   Extra fields.
	 */
	public static function ok( bool $applied, array $extra = array() ): self {
		return new self(
			200,
			array(
				'received' => true,
				'applied'  => $applied,
			) + $extra
		);
	}

	/**
	 * A 400 answer.
	 *
	 * @param string $error Short error token.
	 */
	public static function bad_request( string $error ): self {
		return new self(
			400,
			array(
				'received' => false,
				'error'    => $error,
			)
		);
	}

	/**
	 * A 401 answer.
	 *
	 * @param string $error Short error token.
	 */
	public static function unauthorized( string $error ): self {
		return new self(
			401,
			array(
				'received' => false,
				'error'    => $error,
			)
		);
	}

	/**
	 * A 503 answer, asking for the delivery to be retried.
	 *
	 * @param string $error Short error token.
	 */
	public static function retry_later( string $error ): self {
		return new self(
			503,
			array(
				'received' => false,
				'error'    => $error,
			)
		);
	}
}
