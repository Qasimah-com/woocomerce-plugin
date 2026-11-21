<?php
/**
 * Cart and checkout blocks support.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Qasimha\Money;

/**
 * Registers the gateway with the block-based checkout.
 */
final class Blocks extends AbstractPaymentMethodType {

	public const HANDLE = 'qasimha-blocks';

	/**
	 * The payment method name.
	 *
	 * @var string
	 */
	protected $name = Gateway::ID;

	/**
	 * Typed view of the saved settings.
	 *
	 * @var Settings
	 */
	private Settings $config;

	/**
	 * Constructor.
	 *
	 * @param Settings $config Gateway settings.
	 */
	public function __construct( Settings $config ) {
		$this->config = $config;
	}

	/**
	 * Loads the raw settings the parent class expects.
	 */
	public function initialize(): void {
		$settings       = get_option( Settings::OPTION, array() );
		$this->settings = is_array( $settings ) ? $settings : array();
	}

	/**
	 * Whether the gateway is available for the current cart.
	 */
	public function is_active(): bool {
		$gateways = WC()->payment_gateways()->payment_gateways();
		$gateway  = $gateways[ Gateway::ID ] ?? null;

		return $gateway instanceof Gateway && $gateway->is_available();
	}

	/**
	 * Registers the block script.
	 *
	 * @return array<int, string>
	 */
	public function get_payment_method_script_handles(): array {
		wp_register_script(
			self::HANDLE,
			QASIMHA_PG_URL . 'assets/js/blocks/qasimha-blocks.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ),
			Plugin::VERSION,
			true
		);

		return array( self::HANDLE );
	}

	/**
	 * Data exposed to the block script.
	 *
	 * @return array<string, mixed>
	 */
	public function get_payment_method_data(): array {
		$min = $this->config->min_amount();
		$max = $this->config->max_amount();

		return array(
			'title'       => $this->config->title(),
			'description' => $this->config->description(),
			'supports'    => array( 'products', 'refunds' ),
			'showWidget'  => null !== $this->config->publishable_key(),
			'minAmount'   => null === $min ? null : Money::halalas( StatusRule::two_decimals( $min ) ),
			'maxAmount'   => null === $max ? null : Money::halalas( StatusRule::two_decimals( $max ) ),
		);
	}
}
