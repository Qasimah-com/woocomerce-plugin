<?php
/**
 * The on-site instalment widget.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use WC_Cart;
use WC_Product;

/**
 * Loads the bundled widget script with the publishable key and prints the elements. The amount is always the displayed
 * price; the widget fetches the plans and never computes an instalment here.
 */
final class Widget {

	public const HANDLE = 'qasimha-widget';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Gateway settings.
	 */
	public function __construct( private Settings $settings ) {
	}

	/**
	 * Registers the front-end hooks.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'woocommerce_single_product_summary', array( $this, 'product_summary' ), 11 );
		add_action( 'woocommerce_cart_totals_after_order_total', array( $this, 'cart_totals' ) );
	}

	/**
	 * Enqueues the widget script where an element will be printed.
	 */
	public function enqueue(): void {
		if ( ! $this->should_load() ) {
			return;
		}
		wp_register_script(
			self::HANDLE,
			QASIMHA_PG_URL . 'assets/js/qasimha-widget.js',
			array(),
			Plugin::VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( self::HANDLE, 'window.qasimhaWidgetConfig = ' . wp_json_encode( $this->config() ) . ';', 'before' );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * The widget configuration: publishable key, language and country only.
	 *
	 * @return array<string, string>
	 */
	public function config(): array {
		return array(
			'publicKey' => (string) $this->settings->publishable_key(),
			'lang'      => Settings::language(),
			'country'   => 'SA',
		);
	}

	/**
	 * Prints the summary badge under the product price.
	 */
	public function product_summary(): void {
		global $product;
		if ( ! $this->settings->show_widget_on_product() || ! $this->enabled() ) {
			return;
		}
		if ( ! $product instanceof WC_Product || ! $product->is_purchasable() ) {
			return;
		}
		$amount = self::amount( wc_get_price_to_display( $product ) );
		if ( null === $amount ) {
			return;
		}
		echo wp_kses( self::element( 'summary', $amount ), self::allowed_html() );
	}

	/**
	 * Prints the summary badge under the cart total.
	 */
	public function cart_totals(): void {
		if ( ! $this->settings->show_widget_on_cart() || ! $this->enabled() ) {
			return;
		}
		$cart = function_exists( 'WC' ) ? WC()->cart : null;
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}
		$amount = self::amount( $cart->get_total( 'edit' ) );
		if ( null === $amount ) {
			return;
		}
		echo '<tr class="qasimha-instalments"><th></th><td data-title="Qasimha">' . wp_kses( self::element( 'summary', $amount ), self::allowed_html() ) . '</td></tr>';
	}

	/**
	 * Formats a displayed price as the widget's amount attribute, or null when it cannot be shown.
	 *
	 * @param mixed $value The displayed price.
	 */
	public static function amount( mixed $value ): ?string {
		if ( ! is_numeric( $value ) ) {
			return null;
		}
		$amount = (float) $value;
		if ( $amount <= 0 || $amount >= 1000000000 ) {
			return null;
		}

		return number_format( $amount, 2, '.', '' );
	}

	/**
	 * The element markup.
	 *
	 * @param string      $type   summary or card-snippet.
	 * @param string|null $amount The amount attribute.
	 */
	public static function element( string $type, ?string $amount = null ): string {
		$html = '<qasimha-widget type="' . esc_attr( $type ) . '"';
		if ( null !== $amount ) {
			$html .= ' amount="' . esc_attr( $amount ) . '"';
		}

		return $html . '></qasimha-widget>';
	}

	/**
	 * The kses allow-list for the element.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		return array(
			'qasimha-widget' => array(
				'type'        => true,
				'amount'      => true,
				'inline-type' => true,
				'lang'        => true,
			),
		);
	}

	/**
	 * Whether the widget can run at all: gateway on, publishable key set, store in riyals.
	 */
	private function enabled(): bool {
		return $this->settings->is_enabled()
			&& null !== $this->settings->publishable_key()
			&& Settings::CURRENCY === get_woocommerce_currency();
	}

	/**
	 * Whether the current page prints an element.
	 */
	private function should_load(): bool {
		if ( ! $this->enabled() ) {
			return false;
		}

		return ( is_product() && $this->settings->show_widget_on_product() )
			|| ( is_cart() && $this->settings->show_widget_on_cart() )
			|| is_checkout();
	}
}
