<?php
/**
 * WooCommerce log wrapper.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use Closure;

/**
 * Writes to the WooCommerce log under the "qasimha" source. Keys and customer data are never passed in.
 */
final class Logger {

	public const SOURCE = 'qasimha';

	private const ALWAYS = array( 'emergency', 'alert', 'critical', 'error', 'warning' );

	/**
	 * The WooCommerce logger, resolved lazily.
	 *
	 * @var object|null
	 */
	private ?object $wc_logger = null;

	/**
	 * Constructor.
	 *
	 * @param bool $debug Whether info and debug entries are written too.
	 */
	public function __construct( private bool $debug ) {
	}

	/**
	 * Writes an error entry.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Structured fields.
	 */
	public function error( string $message, array $context = array() ): void {
		$this->log( 'error', $message, $context );
	}

	/**
	 * Writes a warning entry.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Structured fields.
	 */
	public function warning( string $message, array $context = array() ): void {
		$this->log( 'warning', $message, $context );
	}

	/**
	 * Writes an info entry (debug setting on).
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Structured fields.
	 */
	public function info( string $message, array $context = array() ): void {
		$this->log( 'info', $message, $context );
	}

	/**
	 * Writes a debug entry (debug setting on).
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Structured fields.
	 */
	public function debug( string $message, array $context = array() ): void {
		$this->log( 'debug', $message, $context );
	}

	/**
	 * Writes an entry at a PSR-3 level.
	 *
	 * @param string               $level   PSR-3 level.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Structured fields.
	 */
	public function log( string $level, string $message, array $context = array() ): void {
		if ( ! $this->debug && ! in_array( $level, self::ALWAYS, true ) ) {
			return;
		}
		if ( null === $this->wc_logger ) {
			if ( ! function_exists( 'wc_get_logger' ) ) {
				return;
			}
			$this->wc_logger = wc_get_logger();
		}
		$this->wc_logger->log( $level, $message, array( 'source' => self::SOURCE ) + $context );
	}

	/**
	 * The callback handed to the SDK; its fields are method, path, status, requestId and code only.
	 */
	public function sdk_callback(): Closure {
		return function ( string $level, string $message, array $fields ): void {
			$this->log( 'warn' === $level ? 'warning' : $level, '[sdk] ' . $message, $fields );
		};
	}
}
