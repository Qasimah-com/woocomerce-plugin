<?php
/**
 * Admin-side hooks.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use Qasimha\Exception\QasimhaException;

/**
 * The "Test connection" action, the settings link and configuration warnings.
 */
final class Admin {

	public const TEST_ACTION = 'qasimha_test_connection';
	public const HANDLE      = 'qasimha-admin';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Gateway settings.
	 * @param Logger   $logger   Plugin logger.
	 */
	public function __construct( private Settings $settings, private Logger $logger ) {
	}

	/**
	 * Registers the hooks.
	 */
	public function register(): void {
		add_action( 'wp_ajax_' . self::TEST_ACTION, array( $this, 'test_connection' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( QASIMHA_PG_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Calls orders()->counts() with the saved keys and reports the outcome.
	 */
	public function test_connection(): void {
		check_ajax_referer( self::TEST_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'qasimha-payment-gateway' ) ), 403 );
		}

		$settings = Settings::load();
		try {
			$counts = ( new ClientFactory( $settings, $this->logger ) )->create()->orders()->counts();
		} catch ( QasimhaException $exception ) {
			$this->logger->warning(
				'[admin] test connection failed',
				array(
					'environment' => $settings->environment(),
					'code'        => $exception->errorCode,
					'status'      => $exception->httpStatus,
					'requestId'   => $exception->requestId,
				)
			);
			wp_send_json_error( array( 'message' => $exception->getMessage() ) );
		}

		$this->logger->info( '[admin] test connection ok', array( 'environment' => $settings->environment() ) );
		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: 1: sandbox or production, 2: number of orders */
					__( 'Connected to the %1$s environment: %2$d orders are visible to this key.', 'qasimha-payment-gateway' ),
					$settings->environment(),
					$counts->all
				),
			)
		);
	}

	/**
	 * Loads the settings-page script on the gateway's section only.
	 *
	 * @param string $hook The admin page hook.
	 */
	public function enqueue( string $hook ): void {
		if ( 'woocommerce_page_wc-settings' !== $hook ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of which settings section is open.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		if ( Gateway::ID !== $section ) {
			return;
		}
		wp_enqueue_script( self::HANDLE, QASIMHA_PG_URL . 'assets/js/admin.js', array(), Plugin::VERSION, true );
		wp_localize_script(
			self::HANDLE,
			'qasimhaAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::TEST_ACTION,
				'testing' => __( 'Testing…', 'qasimha-payment-gateway' ),
				'failed'  => __( 'Connection failed:', 'qasimha-payment-gateway' ),
			)
		);
	}

	/**
	 * Adds a Settings link on the plugins screen.
	 *
	 * @param array<int, string> $links Existing links.
	 * @return array<int, string>
	 */
	public function action_links( array $links ): array {
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . Gateway::ID );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'qasimha-payment-gateway' ) . '</a>' );

		return $links;
	}

	/**
	 * Warns about a configuration that will keep the method off the checkout.
	 */
	public function notices(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( null === $screen || 'woocommerce_page_wc-settings' !== $screen->id ) {
			return;
		}

		$messages = array();
		foreach ( array( 'sandbox_secret_key', 'production_secret_key', 'webhook_secret' ) as $key ) {
			if ( $this->settings->is_unreadable( $key ) ) {
				$messages[] = __( 'A saved Qasimha secret can no longer be decrypted because the site salts changed. Enter the keys again.', 'qasimha-payment-gateway' );
				break;
			}
		}
		if ( $this->settings->is_enabled() && ! $this->settings->is_configured() ) {
			$messages[] = sprintf(
				/* translators: %s: sandbox or production */
				__( 'Qasimha is enabled but has no %s secret key, so it will not show at checkout.', 'qasimha-payment-gateway' ),
				$this->settings->environment()
			);
		}
		if ( $this->settings->is_enabled() && Settings::CURRENCY !== get_woocommerce_currency() ) {
			$messages[] = __( 'Qasimha only takes payments in Saudi riyals; with another store currency the method will not show at checkout.', 'qasimha-payment-gateway' );
		}

		foreach ( $messages as $message ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $message ) . '</p></div>';
		}
	}
}
