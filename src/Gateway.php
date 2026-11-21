<?php
/**
 * The WooCommerce payment gateway.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use WC_Admin_Settings;
use WC_Cart;
use WC_Order;
use WC_Payment_Gateway;
use WP_Error;

/**
 * "Qasimha — pay in instalments" as a WooCommerce payment method: settings, availability, place-order and refunds.
 */
final class Gateway extends WC_Payment_Gateway {

	public const ID           = 'qasimha';
	public const SECRET_FIELD = 'qasimha_secret';
	public const TEST_FIELD   = 'qasimha_test_connection';

	private const KEY_PATTERN = '/^sk_(test|live)_[A-Za-z0-9]+$/';
	private const PK_PATTERN  = '/^pk_(test|live)_[A-Za-z0-9]+$/';

	/**
	 * Typed view of the saved settings.
	 *
	 * @var Settings
	 */
	private Settings $config;

	/**
	 * Plugin logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * SDK client factory.
	 *
	 * @var ClientFactory
	 */
	private ClientFactory $clients;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = self::ID;
		$this->has_fields         = false;
		$this->method_title       = __( 'Qasimha', 'qasimha-payment-gateway' );
		$this->method_description = __( 'Lets shoppers split a purchase into interest-free instalments. Payment happens on the Qasimha hosted checkout; no card data touches your store.', 'qasimha-payment-gateway' );
		$this->supports           = array( 'products', 'refunds' );

		$this->init_form_fields();
		$this->init_settings();

		$this->config  = new Settings( is_array( $this->settings ) ? $this->settings : array(), SecretStore::from_wordpress() );
		$this->logger  = new Logger( $this->config->debug() );
		$this->clients = new ClientFactory( $this->config, $this->logger );

		$this->enabled     = $this->config->is_enabled() ? 'yes' : 'no';
		$this->title       = $this->config->title();
		$this->description = $this->config->description();

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * The settings form.
	 */
	public function init_form_fields(): void {
		$webhook_url = function_exists( 'WC' ) ? WC()->api_request_url( 'qasimha_webhook' ) : '';

		$this->form_fields = array(
			'enabled'               => array(
				'title'   => __( 'Enable/Disable', 'qasimha-payment-gateway' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Qasimha', 'qasimha-payment-gateway' ),
				'default' => 'no',
			),
			'environment'           => array(
				'title'       => __( 'Environment', 'qasimha-payment-gateway' ),
				'type'        => 'select',
				'default'     => Settings::ENV_SANDBOX,
				'options'     => array(
					Settings::ENV_SANDBOX    => __( 'Sandbox (test keys)', 'qasimha-payment-gateway' ),
					Settings::ENV_PRODUCTION => __( 'Production (live keys)', 'qasimha-payment-gateway' ),
				),
				'desc_tip'    => true,
				'description' => __( 'Sandbox orders are not real. Switch to production only with live keys from the Merchant Portal.', 'qasimha-payment-gateway' ),
			),
			'sandbox_secret_key'    => array(
				'title'       => __( 'Sandbox secret key', 'qasimha-payment-gateway' ),
				'type'        => self::SECRET_FIELD,
				'description' => __( 'Starts with sk_test_. Stored encrypted; leave blank to keep the saved key.', 'qasimha-payment-gateway' ),
			),
			'production_secret_key' => array(
				'title'       => __( 'Production secret key', 'qasimha-payment-gateway' ),
				'type'        => self::SECRET_FIELD,
				'description' => __( 'Starts with sk_live_. Stored encrypted; leave blank to keep the saved key.', 'qasimha-payment-gateway' ),
			),
			'publishable_key'       => array(
				'title'       => __( 'Publishable key', 'qasimha-payment-gateway' ),
				'type'        => 'text',
				'description' => __( 'Starts with pk_test_ or pk_live_ and must match the environment. Used only by the on-site instalment widget.', 'qasimha-payment-gateway' ),
			),
			'webhook_secret'        => array(
				'title'       => __( 'Webhook secret', 'qasimha-payment-gateway' ),
				'type'        => self::SECRET_FIELD,
				'description' => sprintf(
					/* translators: %s: the webhook URL */
					__( 'From the Merchant Portal webhook settings. Set the webhook URL there to %s.', 'qasimha-payment-gateway' ),
					'<code>' . esc_html( $webhook_url ) . '</code>'
				),
			),
			'test_connection'       => array(
				'title'       => __( 'Connection', 'qasimha-payment-gateway' ),
				'type'        => self::TEST_FIELD,
				'description' => __( 'Save your changes first; the test uses the saved keys of the selected environment.', 'qasimha-payment-gateway' ),
			),
			'title_en'              => array(
				'title'       => __( 'Title (English)', 'qasimha-payment-gateway' ),
				'type'        => 'text',
				'default'     => '',
				'placeholder' => 'Qasimha — pay in instalments',
				'desc_tip'    => true,
				'description' => __( 'Shown at checkout when the shopper uses the store in English.', 'qasimha-payment-gateway' ),
			),
			'title_ar'              => array(
				'title'       => __( 'Title (Arabic)', 'qasimha-payment-gateway' ),
				'type'        => 'text',
				'default'     => '',
				'placeholder' => 'قسّمها — ادفع بالتقسيط',
				'desc_tip'    => true,
				'description' => __( 'Shown at checkout when the shopper uses the store in Arabic.', 'qasimha-payment-gateway' ),
			),
			'description_en'        => array(
				'title'       => __( 'Description (English)', 'qasimha-payment-gateway' ),
				'type'        => 'textarea',
				'default'     => '',
				'placeholder' => 'Split your purchase into interest-free monthly instalments. You will be redirected to Qasimha to complete the payment.',
				'desc_tip'    => true,
				'description' => __( 'Shown under the title at checkout, in English.', 'qasimha-payment-gateway' ),
			),
			'description_ar'        => array(
				'title'       => __( 'Description (Arabic)', 'qasimha-payment-gateway' ),
				'type'        => 'textarea',
				'default'     => '',
				'placeholder' => 'قسّم مشترياتك إلى دفعات شهرية بدون فوائد. سيتم تحويلك إلى قسّمها لإتمام الدفع.',
				'desc_tip'    => true,
				'description' => __( 'Shown under the title at checkout, in Arabic.', 'qasimha-payment-gateway' ),
			),
			'min_amount'            => array(
				'title'       => __( 'Minimum order amount', 'qasimha-payment-gateway' ),
				'type'        => 'text',
				'default'     => '',
				'placeholder' => '0.00',
				'desc_tip'    => true,
				'description' => __( 'Hide Qasimha when the order total is below this amount. Leave blank for no minimum.', 'qasimha-payment-gateway' ),
			),
			'max_amount'            => array(
				'title'       => __( 'Maximum order amount', 'qasimha-payment-gateway' ),
				'type'        => 'text',
				'default'     => '',
				'placeholder' => '0.00',
				'desc_tip'    => true,
				'description' => __( 'Hide Qasimha when the order total is above this amount. Leave blank for no maximum.', 'qasimha-payment-gateway' ),
			),
			'widget_product'        => array(
				'title'   => __( 'Product pages', 'qasimha-payment-gateway' ),
				'type'    => 'checkbox',
				'label'   => __( 'Show the instalment widget under the price', 'qasimha-payment-gateway' ),
				'default' => 'yes',
			),
			'widget_cart'           => array(
				'title'   => __( 'Cart page', 'qasimha-payment-gateway' ),
				'type'    => 'checkbox',
				'label'   => __( 'Show the instalment widget under the cart total', 'qasimha-payment-gateway' ),
				'default' => 'yes',
			),
			'debug'                 => array(
				'title'       => __( 'Debug log', 'qasimha-payment-gateway' ),
				'type'        => 'checkbox',
				'label'       => __( 'Write diagnostic entries to WooCommerce → Status → Logs (source "qasimha")', 'qasimha-payment-gateway' ),
				'default'     => 'no',
				'description' => __( 'Errors are always logged. Keys and customer data are never written.', 'qasimha-payment-gateway' ),
			),
		);
	}

	/**
	 * Whether the method can be offered for the current cart or order.
	 */
	public function is_available(): bool {
		if ( ! $this->config->is_enabled() || ! $this->config->is_configured() ) {
			return false;
		}
		if ( Settings::CURRENCY !== get_woocommerce_currency() ) {
			return false;
		}
		$amount = $this->current_amount();

		return null === $amount || $this->config->amount_in_range( $amount );
	}

	/**
	 * Creates the Qasimha checkout session and hands WooCommerce the redirect.
	 *
	 * @param int $order_id The store order id.
	 * @return array{result: string, redirect?: string}
	 */
	public function process_payment( $order_id ): array {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			wc_add_notice( Messages::not_completed(), 'error' );

			return array( 'result' => 'failure' );
		}

		return ( new PaymentProcessor( $this->config, $this->clients, $this->logger ) )->process( $order );
	}

	/**
	 * Refunds through Qasimha from the order screen.
	 *
	 * @param int        $order_id The store order id.
	 * @param float|null $amount   Amount to refund.
	 * @param string     $reason   Reason entered by the admin.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ): bool|WP_Error {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'qasimha_refund', __( 'Order not found.', 'qasimha-payment-gateway' ) );
		}

		return ( new Fulfilment( $this->clients, $this->logger ) )->refund( $order, (float) $amount, (string) $reason );
	}

	/**
	 * The description and the card snippet on the classic checkout.
	 */
	public function payment_fields(): void {
		$description = (string) $this->get_description();
		if ( '' !== $description ) {
			echo wp_kses_post( wpautop( wptexturize( $description ) ) );
		}
		if ( null !== $this->config->publishable_key() ) {
			echo '<qasimha-widget type="card-snippet"></qasimha-widget>';
		}
	}

	/**
	 * Saves the settings and warns about inconsistent ones.
	 */
	public function process_admin_options(): bool {
		$saved  = parent::process_admin_options();
		$config = Settings::load();

		if ( $config->is_enabled() && ! $config->is_configured() ) {
			$this->add_settings_error(
				sprintf(
					/* translators: %s: sandbox or production */
					__( 'Qasimha is enabled but no %s secret key is saved, so the method will not show at checkout.', 'qasimha-payment-gateway' ),
					$config->environment()
				)
			);
		}
		$publishable = $config->publishable_key();
		if ( null !== $publishable && $config->is_sandbox() !== str_starts_with( $publishable, 'pk_test_' ) ) {
			$this->add_settings_error( __( 'The publishable key does not match the selected environment (pk_test_ for sandbox, pk_live_ for production).', 'qasimha-payment-gateway' ) );
		}

		return $saved;
	}

	/**
	 * Renders a secret field: a blank password input whose placeholder shows the masked saved value.
	 *
	 * @param string               $key  Field key.
	 * @param array<string, mixed> $data Field definition.
	 */
	public function generate_qasimha_secret_html( string $key, array $data ): string {
		$field_key = $this->get_field_key( $key );
		$data      = wp_parse_args(
			$data,
			array(
				'title'       => '',
				'description' => '',
				'desc_tip'    => false,
				'class'       => '',
			)
		);
		$stored    = (string) $this->get_option( $key );
		$plain     = $this->config->reveal( $key );
		if ( '' === $stored ) {
			$status = __( 'Not set', 'qasimha-payment-gateway' );
		} elseif ( null === $plain ) {
			$status = __( 'Saved value unreadable — enter it again', 'qasimha-payment-gateway' );
		} else {
			/* translators: %s: masked secret */
			$status = sprintf( __( 'Saved: %s', 'qasimha-payment-gateway' ), SecretStore::mask( $plain ) );
		}

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo wp_kses_post( (string) $data['title'] ); ?> <?php echo $this->get_tooltip_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce helper returns escaped markup. ?></label>
			</th>
			<td class="forminp">
				<fieldset>
					<legend class="screen-reader-text"><span><?php echo wp_kses_post( (string) $data['title'] ); ?></span></legend>
					<input class="input-text regular-input <?php echo esc_attr( (string) $data['class'] ); ?>" type="password" name="<?php echo esc_attr( $field_key ); ?>" id="<?php echo esc_attr( $field_key ); ?>" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr( $status ); ?>" />
					<?php echo $this->get_description_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce helper returns escaped markup. ?>
				</fieldset>
			</td>
		</tr>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Validates and encrypts a secret field. A blank submission keeps the saved value.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Submitted value.
	 */
	public function validate_qasimha_secret_field( string $key, mixed $value ): string {
		$stored = (string) $this->get_option( $key );
		$value  = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return $stored;
		}
		$error = self::secret_error( $key, $value );
		if ( null !== $error ) {
			$this->add_settings_error( $error );

			return $stored;
		}

		return SecretStore::from_wordpress()->encrypt( $value );
	}

	/**
	 * Validates the publishable key.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Submitted value.
	 */
	public function validate_publishable_key_field( string $key, mixed $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return '';
		}
		if ( 1 !== preg_match( self::PK_PATTERN, $value ) ) {
			$this->add_settings_error( __( 'The publishable key must look like pk_test_… or pk_live_… (letters and digits only).', 'qasimha-payment-gateway' ) );

			return (string) $this->get_option( $key );
		}

		return $value;
	}

	/**
	 * Validates the minimum amount.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Submitted value.
	 */
	public function validate_min_amount_field( string $key, mixed $value ): string {
		return $this->validate_amount( $key, $value );
	}

	/**
	 * Validates the maximum amount.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Submitted value.
	 */
	public function validate_max_amount_field( string $key, mixed $value ): string {
		return $this->validate_amount( $key, $value );
	}

	/**
	 * Renders the "Test connection" button.
	 *
	 * @param string               $key  Field key.
	 * @param array<string, mixed> $data Field definition.
	 */
	public function generate_qasimha_test_connection_html( string $key, array $data ): string {
		$data = wp_parse_args(
			$data,
			array(
				'title'       => '',
				'description' => '',
				'desc_tip'    => false,
			)
		);

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo wp_kses_post( (string) $data['title'] ); ?></th>
			<td class="forminp">
				<button type="button" class="button" id="qasimha-test-connection" data-nonce="<?php echo esc_attr( wp_create_nonce( Admin::TEST_ACTION ) ); ?>"><?php esc_html_e( 'Test connection', 'qasimha-payment-gateway' ); ?></button>
				<span id="qasimha-test-connection-result" class="description" aria-live="polite"></span>
				<?php echo $this->get_description_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce helper returns escaped markup. ?>
			</td>
		</tr>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * The test button stores nothing.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Submitted value.
	 */
	public function validate_qasimha_test_connection_field( string $key, mixed $value ): string {
		return '';
	}

	/**
	 * Why a submitted secret is refused, or null when it is acceptable.
	 *
	 * @param string $key   Field key.
	 * @param string $value Submitted value.
	 */
	public static function secret_error( string $key, string $value ): ?string {
		if ( 1 === preg_match( '/\s/', $value ) ) {
			return __( 'Secrets cannot contain spaces.', 'qasimha-payment-gateway' );
		}
		if ( 'sandbox_secret_key' === $key && ! str_starts_with( $value, 'sk_test_' ) ) {
			return __( 'The sandbox secret key must start with sk_test_.', 'qasimha-payment-gateway' );
		}
		if ( 'production_secret_key' === $key && ! str_starts_with( $value, 'sk_live_' ) ) {
			return __( 'The production secret key must start with sk_live_.', 'qasimha-payment-gateway' );
		}
		if ( str_ends_with( $key, '_secret_key' ) && 1 !== preg_match( self::KEY_PATTERN, $value ) ) {
			return __( 'Secret keys contain letters and digits only.', 'qasimha-payment-gateway' );
		}

		return null;
	}

	/**
	 * Validates an amount field: blank, or a non-negative decimal.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Submitted value.
	 */
	private function validate_amount( string $key, mixed $value ): string {
		$value = is_scalar( $value ) ? str_replace( ',', '.', trim( (string) $value ) ) : '';
		if ( '' === $value ) {
			return '';
		}
		if ( ! is_numeric( $value ) || (float) $value < 0 ) {
			$this->add_settings_error( __( 'Minimum and maximum amounts must be numbers.', 'qasimha-payment-gateway' ) );

			return (string) $this->get_option( $key );
		}

		return StatusRule::two_decimals( $value );
	}

	/**
	 * Queues a settings error for the admin screen.
	 *
	 * @param string $message The message.
	 */
	private function add_settings_error( string $message ): void {
		if ( class_exists( WC_Admin_Settings::class ) ) {
			WC_Admin_Settings::add_error( $message );
		}
	}

	/**
	 * The amount the shopper is about to pay, when there is one.
	 */
	private function current_amount(): ?float {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return null;
		}
		$pay_for_order = absint( get_query_var( 'order-pay' ) );
		if ( $pay_for_order > 0 ) {
			$order = wc_get_order( $pay_for_order );

			return $order instanceof WC_Order ? (float) $order->get_total() : null;
		}
		if ( function_exists( 'WC' ) && WC()->cart instanceof WC_Cart ) {
			return (float) WC()->cart->get_total( 'edit' );
		}

		return null;
	}
}
