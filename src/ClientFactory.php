<?php
/**
 * Builds SDK clients from the gateway settings.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use Qasimha\Client;
use Qasimha\Exception\ConfigurationException;
use WC_Order;

/**
 * Creates a Qasimha\Client for the selected environment, or for the environment an order was created in.
 */
final class ClientFactory {

	private const FILTERABLE_OPTIONS = array( 'baseUrl', 'timeout', 'maxRetries' );

	/**
	 * Constructor.
	 *
	 * @param Settings             $settings  Gateway settings.
	 * @param Logger               $logger    Plugin logger.
	 * @param array<string, mixed> $overrides Extra SDK options (tests inject a transport here).
	 */
	public function __construct( private Settings $settings, private Logger $logger, private array $overrides = array() ) {
	}

	/**
	 * Creates a client for an environment.
	 *
	 * @param string|null $environment sandbox or production; defaults to the selected one.
	 * @throws ConfigurationException When no secret key is configured for the environment.
	 */
	public function create( ?string $environment = null ): Client {
		$environment ??= $this->settings->environment();
		$key           = $this->settings->secret_key( $environment );
		if ( null === $key ) {
			throw new ConfigurationException( sprintf( 'No %s secret key is configured', esc_html( $environment ) ) );
		}

		$options = array(
			'environment'     => $environment,
			'language'        => Settings::language(),
			'userAgentSuffix' => self::user_agent_suffix(),
			'logger'          => $this->logger->sdk_callback(),
		);
		$secret  = $this->settings->webhook_secret();
		if ( null !== $secret ) {
			$options['webhookSecret'] = $secret;
		}

		/**
		 * Filters the SDK options for developers pointing the plugin at a local API: baseUrl, timeout and maxRetries only.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, mixed> $options     Extra options, empty by default.
		 * @param string               $environment sandbox or production.
		 */
		$filtered = apply_filters( 'qasimha_client_options', array(), $environment );
		$filtered = is_array( $filtered ) ? array_intersect_key( $filtered, array_flip( self::FILTERABLE_OPTIONS ) ) : array();

		return Client::create( $key, $this->overrides + $filtered + $options );
	}

	/**
	 * Creates a client for the environment an order was created in.
	 *
	 * @param WC_Order $order The store order.
	 */
	public function for_order( WC_Order $order ): Client {
		$environment = (string) $order->get_meta( OrderMeta::ENVIRONMENT );

		return $this->create( '' === $environment ? null : $environment );
	}

	/**
	 * The plugin and platform versions sent in the User-Agent.
	 */
	public static function user_agent_suffix(): string {
		$woocommerce = defined( 'WC_VERSION' ) ? WC_VERSION : 'unknown';

		return sprintf( 'woocommerce/%s wc/%s', Plugin::VERSION, $woocommerce );
	}
}
