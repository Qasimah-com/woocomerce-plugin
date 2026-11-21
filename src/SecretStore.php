<?php
/**
 * Encrypted storage for API secrets kept in the options table.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use RuntimeException;

/**
 * Encrypts secrets with libsodium (AES-256-GCM through OpenSSL as the fallback) using a key derived from the site's auth salt.
 */
final class SecretStore {

	private const PREFIX_SODIUM  = '$qs1$';
	private const PREFIX_OPENSSL = '$qo1$';
	private const OPENSSL_CIPHER = 'aes-256-gcm';
	private const OPENSSL_IV     = 12;
	private const OPENSSL_TAG    = 16;

	/**
	 * Constructor.
	 *
	 * @param string $key        32-byte encryption key.
	 * @param bool   $use_sodium Whether libsodium is used for new ciphertexts.
	 * @throws RuntimeException When the key is not 32 bytes.
	 */
	public function __construct( private string $key, private bool $use_sodium ) {
		if ( 32 !== strlen( $key ) ) {
			throw new RuntimeException( 'The secret store key must be 32 bytes' );
		}
	}

	/**
	 * Builds a store keyed from the site's auth salt.
	 */
	public static function from_wordpress(): self {
		return self::from_material( wp_salt( 'auth' ) );
	}

	/**
	 * Builds a store from arbitrary key material.
	 *
	 * @param string    $material   Key material; hashed to 32 bytes.
	 * @param bool|null $use_sodium Force the cipher; null picks libsodium when available.
	 */
	public static function from_material( string $material, ?bool $use_sodium = null ): self {
		return new self(
			hash( 'sha256', $material, true ),
			$use_sodium ?? function_exists( 'sodium_crypto_secretbox' )
		);
	}

	/**
	 * Encrypts a secret for storage. An empty secret stays empty.
	 *
	 * @param string $plain The secret.
	 * @throws RuntimeException When OpenSSL fails to encrypt.
	 */
	public function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		if ( $this->use_sodium ) {
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plain, $nonce, $this->key );

			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- ciphertext encoding for the options table.
			return self::PREFIX_SODIUM . base64_encode( $nonce . $cipher );
		}

		$iv     = random_bytes( self::OPENSSL_IV );
		$tag    = '';
		$cipher = openssl_encrypt( $plain, self::OPENSSL_CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag, '', self::OPENSSL_TAG );
		if ( false === $cipher ) {
			throw new RuntimeException( 'OpenSSL could not encrypt the secret' );
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- ciphertext encoding for the options table.
		return self::PREFIX_OPENSSL . base64_encode( $iv . $tag . $cipher );
	}

	/**
	 * Decrypts a stored value. Anything that is not a valid ciphertext for this key decrypts to null.
	 *
	 * @param string $stored The stored value.
	 */
	public function decrypt( string $stored ): ?string {
		if ( str_starts_with( $stored, self::PREFIX_SODIUM ) ) {
			return $this->decrypt_sodium( substr( $stored, strlen( self::PREFIX_SODIUM ) ) );
		}
		if ( str_starts_with( $stored, self::PREFIX_OPENSSL ) ) {
			return $this->decrypt_openssl( substr( $stored, strlen( self::PREFIX_OPENSSL ) ) );
		}

		return null;
	}

	/**
	 * Whether a stored value carries one of this store's ciphertext prefixes.
	 *
	 * @param string $value The stored value.
	 */
	public static function is_encrypted( string $value ): bool {
		return str_starts_with( $value, self::PREFIX_SODIUM ) || str_starts_with( $value, self::PREFIX_OPENSSL );
	}

	/**
	 * Masks a secret for display: the key prefix, an ellipsis and the last four characters.
	 *
	 * @param string $secret The plaintext secret.
	 */
	public static function mask( string $secret ): string {
		if ( '' === $secret ) {
			return '';
		}
		if ( 1 === preg_match( '/^((?:sk|pk)_(?:test|live)_|whsec_)/', $secret, $match ) ) {
			$tail = substr( $secret, strlen( $match[1] ) );

			return $match[1] . '…' . substr( $tail, -min( 4, strlen( $tail ) ) );
		}

		return '…' . substr( $secret, -min( 4, strlen( $secret ) ) );
	}

	/**
	 * Opens a libsodium secretbox.
	 *
	 * @param string $encoded Base64 nonce + ciphertext.
	 */
	private function decrypt_sodium( string $encoded ): ?string {
		if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return null;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- ciphertext decoding.
		$raw = base64_decode( $encoded, true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		try {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, $this->key );
		} catch ( \SodiumException ) {
			return null;
		}

		return false === $plain ? null : $plain;
	}

	/**
	 * Opens an AES-256-GCM ciphertext.
	 *
	 * @param string $encoded Base64 iv + tag + ciphertext.
	 */
	private function decrypt_openssl( string $encoded ): ?string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- ciphertext decoding.
		$raw = base64_decode( $encoded, true );
		if ( false === $raw || strlen( $raw ) <= self::OPENSSL_IV + self::OPENSSL_TAG ) {
			return null;
		}
		$iv     = substr( $raw, 0, self::OPENSSL_IV );
		$tag    = substr( $raw, self::OPENSSL_IV, self::OPENSSL_TAG );
		$cipher = substr( $raw, self::OPENSSL_IV + self::OPENSSL_TAG );
		$plain  = openssl_decrypt( $cipher, self::OPENSSL_CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag );

		return false === $plain ? null : $plain;
	}
}
