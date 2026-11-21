<?php
/**
 * Plugin bootstrap.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;

/**
 * Wires the gateway, the two wc-api routes, the order lifecycle hooks, the widget and the admin screen.
 */
final class Plugin {

	public const VERSION = '0.1.0';

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Lazily loaded settings.
	 *
	 * @var Settings|null
	 */
	private ?Settings $settings = null;

	/**
	 * Lazily created logger.
	 *
	 * @var Logger|null
	 */
	private ?Logger $logger = null;

	/**
	 * Lazily created client factory.
	 *
	 * @var ClientFactory|null
	 */
	private ?ClientFactory $clients = null;

	/**
	 * Constructor.
	 */
	private function __construct() {
	}

	/**
	 * Boots the plugin on plugins_loaded.
	 */
	public static function boot(): void {
		self::instance()->init();
	}

	/**
	 * The singleton.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers every hook.
	 */
	private function init(): void {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );

			return;
		}

		load_plugin_textdomain( 'qasimha-payment-gateway', false, dirname( plugin_basename( QASIMHA_PG_FILE ) ) . '/languages' );

		add_filter( 'woocommerce_payment_gateways', array( $this, 'register_gateway' ) );
		add_action( 'woocommerce_api_qasimha_return', array( $this, 'handle_return' ) );
		add_action( 'woocommerce_api_qasimha_webhook', array( $this, 'handle_webhook' ) );
		add_action( 'woocommerce_order_status_completed', array( $this, 'on_order_completed' ) );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'on_order_cancelled' ) );
		add_action( 'woocommerce_blocks_loaded', array( $this, 'register_blocks' ) );

		( new Widget( $this->settings() ) )->register();
		if ( is_admin() ) {
			( new Admin( $this->settings(), $this->logger() ) )->register();
		}
	}

	/**
	 * The saved settings.
	 */
	public function settings(): Settings {
		if ( null === $this->settings ) {
			$this->settings = Settings::load();
		}

		return $this->settings;
	}

	/**
	 * The plugin logger.
	 */
	public function logger(): Logger {
		if ( null === $this->logger ) {
			$this->logger = new Logger( $this->settings()->debug() );
		}

		return $this->logger;
	}

	/**
	 * The SDK client factory.
	 */
	public function clients(): ClientFactory {
		if ( null === $this->clients ) {
			$this->clients = new ClientFactory( $this->settings(), $this->logger() );
		}

		return $this->clients;
	}

	/**
	 * Adds the gateway class to WooCommerce.
	 *
	 * @param array<int, mixed> $gateways Registered gateways.
	 * @return array<int, mixed>
	 */
	public function register_gateway( array $gateways ): array {
		$gateways[] = Gateway::class;

		return $gateways;
	}

	/**
	 * Handles wc-api=qasimha_return: the shopper is back from the hosted checkout.
	 */
	public function handle_return(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the shopper is redirected here by the hosted checkout; the parameters only select the order and nothing changes without the API confirming it.
		$query = wp_unslash( $_GET );
		$url   = ( new ReturnHandler( $this->clients(), $this->logger() ) )->handle( is_array( $query ) ? $query : array() );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Handles wc-api=qasimha_webhook: a signed delivery from Qasimha.
	 */
	public function handle_webhook(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the raw body is what the HMAC signature covers.
		$raw      = file_get_contents( 'php://input' );
		$response = ( new WebhookHandler( $this->settings(), $this->clients(), $this->logger() ) )->handle(
			false === $raw ? '' : $raw,
			self::webhook_headers()
		);
		wp_send_json( $response->body, $response->status );
	}

	/**
	 * The X-Qasimha-* headers of the current request.
	 *
	 * @return array<string, string>
	 */
	public static function webhook_headers(): array {
		$headers = array();
		foreach ( array( 'signature', 'timestamp', 'event-id', 'event', 'delivery-attempt' ) as $name ) {
			$server_key = 'HTTP_X_QASIMHA_' . strtoupper( str_replace( '-', '_', $name ) );
			if ( isset( $_SERVER[ $server_key ] ) ) {
				$headers[ 'x-qasimha-' . $name ] = sanitize_text_field( wp_unslash( (string) $_SERVER[ $server_key ] ) );
			}
		}

		return $headers;
	}

	/**
	 * Reports fulfilment when an order is completed.
	 *
	 * @param int|string $order_id The store order id.
	 */
	public function on_order_completed( $order_id ): void {
		( new Fulfilment( $this->clients(), $this->logger() ) )->on_completed( (int) $order_id );
	}

	/**
	 * Cancels the open Qasimha order when an unpaid order is cancelled.
	 *
	 * @param int|string $order_id The store order id.
	 */
	public function on_order_cancelled( $order_id ): void {
		( new Fulfilment( $this->clients(), $this->logger() ) )->on_cancelled( (int) $order_id );
	}

	/**
	 * Registers the block checkout integration.
	 */
	public function register_blocks(): void {
		if ( ! class_exists( AbstractPaymentMethodType::class ) ) {
			return;
		}
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( PaymentMethodRegistry $registry ): void {
				$registry->register( new Blocks( $this->settings() ) );
			}
		);
	}

	/**
	 * Shown when WooCommerce is not active.
	 */
	public function woocommerce_missing_notice(): void {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Qasimha Payment Gateway needs WooCommerce 8.0 or newer to be active.', 'qasimha-payment-gateway' ) . '</p></div>';
	}
}
