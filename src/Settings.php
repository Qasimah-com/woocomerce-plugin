<?php
/**
 * Typed access to the gateway settings.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

/**
 * Reads the gateway's saved options and decrypts the secrets on demand.
 */
final class Settings {

	public const OPTION         = 'woocommerce_qasimha_settings';
	public const ENV_SANDBOX    = 'sandbox';
	public const ENV_PRODUCTION = 'production';
	public const CURRENCY       = 'SAR';

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $options The saved gateway options.
	 * @param SecretStore          $secrets Decrypts the stored secrets.
	 */
	public function __construct( private array $options, private SecretStore $secrets ) {
	}

	/**
	 * Loads the saved options.
	 *
	 * @param SecretStore|null $secrets Secret store; defaults to the site's.
	 */
	public static function load( ?SecretStore $secrets = null ): self {
		$options = get_option( self::OPTION, array() );

		return new self( is_array( $options ) ? $options : array(), $secrets ?? SecretStore::from_wordpress() );
	}

	/**
	 * Whether the gateway is switched on.
	 */
	public function is_enabled(): bool {
		return 'yes' === $this->raw( 'enabled', 'no' );
	}

	/**
	 * The selected environment.
	 */
	public function environment(): string {
		return self::ENV_PRODUCTION === $this->raw( 'environment', self::ENV_SANDBOX ) ? self::ENV_PRODUCTION : self::ENV_SANDBOX;
	}

	/**
	 * Whether the sandbox environment is selected.
	 */
	public function is_sandbox(): bool {
		return self::ENV_SANDBOX === $this->environment();
	}

	/**
	 * The decrypted secret key for an environment; null when missing or unreadable.
	 *
	 * @param string|null $environment sandbox or production; defaults to the selected one.
	 */
	public function secret_key( ?string $environment = null ): ?string {
		return $this->reveal( ( $environment ?? $this->environment() ) . '_secret_key' );
	}

	/**
	 * The publishable key used by the on-site widget.
	 */
	public function publishable_key(): ?string {
		$key = trim( $this->raw( 'publishable_key' ) );

		return 1 === preg_match( '/^pk_(test|live)_[A-Za-z0-9]+$/', $key ) ? $key : null;
	}

	/**
	 * The decrypted webhook secret.
	 */
	public function webhook_secret(): ?string {
		return $this->reveal( 'webhook_secret' );
	}

	/**
	 * Decrypts a stored secret by option key.
	 *
	 * @param string $key The option key.
	 */
	public function reveal( string $key ): ?string {
		$stored = $this->raw( $key );
		if ( '' === $stored ) {
			return null;
		}
		$plain = $this->secrets->decrypt( $stored );

		return null === $plain || '' === $plain ? null : $plain;
	}

	/**
	 * Whether a stored secret exists but cannot be decrypted with the current salts.
	 *
	 * @param string $key The option key.
	 */
	public function is_unreadable( string $key ): bool {
		return '' !== $this->raw( $key ) && null === $this->reveal( $key );
	}

	/**
	 * Whether a secret key exists for the selected environment.
	 */
	public function is_configured(): bool {
		return null !== $this->secret_key();
	}

	/**
	 * The checkout title in the shopper's language.
	 *
	 * @param string|null $language ar or en; defaults to the current locale.
	 */
	public function title( ?string $language = null ): string {
		$custom = trim( $this->raw( 'title_' . ( $language ?? self::language() ) ) );

		return '' !== $custom ? $custom : self::default_title();
	}

	/**
	 * The checkout description in the shopper's language.
	 *
	 * @param string|null $language ar or en; defaults to the current locale.
	 */
	public function description( ?string $language = null ): string {
		$custom = trim( $this->raw( 'description_' . ( $language ?? self::language() ) ) );

		return '' !== $custom ? $custom : self::default_description();
	}

	/**
	 * The default checkout title.
	 */
	public static function default_title(): string {
		return __( 'Qasimha — pay in instalments', 'qasimha-payment-gateway' );
	}

	/**
	 * The default checkout description.
	 */
	public static function default_description(): string {
		return __( 'Split your purchase into interest-free monthly instalments. You will be redirected to Qasimha to complete the payment.', 'qasimha-payment-gateway' );
	}

	/**
	 * Minimum order amount for the method to show; null for no minimum.
	 */
	public function min_amount(): ?float {
		return $this->amount( 'min_amount' );
	}

	/**
	 * Maximum order amount for the method to show; null for no maximum.
	 */
	public function max_amount(): ?float {
		return $this->amount( 'max_amount' );
	}

	/**
	 * Whether an amount is inside the configured range.
	 *
	 * @param float $amount The order or cart total.
	 */
	public function amount_in_range( float $amount ): bool {
		$min = $this->min_amount();
		$max = $this->max_amount();

		return ( null === $min || $amount >= $min ) && ( null === $max || $amount <= $max );
	}

	/**
	 * Whether the instalment widget shows on single product pages.
	 */
	public function show_widget_on_product(): bool {
		return 'yes' === $this->raw( 'widget_product', 'yes' );
	}

	/**
	 * Whether the instalment widget shows on the cart page.
	 */
	public function show_widget_on_cart(): bool {
		return 'yes' === $this->raw( 'widget_cart', 'yes' );
	}

	/**
	 * Whether diagnostic logging is on.
	 */
	public function debug(): bool {
		return 'yes' === $this->raw( 'debug', 'no' );
	}

	/**
	 * The shopper's language, ar or en, from the current locale.
	 */
	public static function language(): string {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();

		return str_starts_with( strtolower( (string) $locale ), 'ar' ) ? 'ar' : 'en';
	}

	/**
	 * Reads a scalar option as a string.
	 *
	 * @param string $key      The option key.
	 * @param string $fallback Value when unset.
	 */
	private function raw( string $key, string $fallback = '' ): string {
		$value = $this->options[ $key ] ?? null;

		return is_scalar( $value ) ? (string) $value : $fallback;
	}

	/**
	 * Reads a positive amount option.
	 *
	 * @param string $key The option key.
	 */
	private function amount( string $key ): ?float {
		$value = str_replace( ',', '.', trim( $this->raw( $key ) ) );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return null;
		}
		$amount = (float) $value;

		return $amount > 0 ? $amount : null;
	}
}
