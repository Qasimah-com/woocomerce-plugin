<?php
/**
 * Store order to checkout session request.
 *
 * @package Qasimha\WooCommerce
 */

declare( strict_types=1 );

namespace Qasimha\WooCommerce;

use Qasimha\Exception\ValidationException;
use Qasimha\Money;
use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;
use WC_Product;

/**
 * Maps a WooCommerce order to the CreateSessionRequest array, keeping both basket identities exact to the halala.
 *
 * Items carry tax-exclusive, pre-coupon prices. The unit price is the line subtotal divided by the quantity, rounded
 * up to the halala; the rounding residual goes into the item's discountAmount so quantity × unitPrice − discountAmount
 * equals the line subtotal. Coupon discounts (line subtotal − line total) and negative fees form the order-level
 * discountAmount; positive fees become digital items. taxAmount is derived as total − items − shipping + discount so
 * the order-level identity always reconciles with what the shopper pays.
 */
final class OrderMapper {

	/**
	 * Builds the session request.
	 *
	 * @param WC_Order                                                $order       The store order.
	 * @param string                                                  $reference   The orderReferenceId for this attempt.
	 * @param array{success: string, failure: string, cancel: string} $return_urls The plugin's return routes.
	 * @return array<string, mixed>
	 * @throws ValidationException When the order totals cannot be reconciled.
	 */
	public static function to_session_request( WC_Order $order, string $reference, array $return_urls ): array {
		$items     = array();
		$items_sum = 0;
		$discount  = 0;
		$digital   = true;

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$quantity   = max( 1, (int) $item->get_quantity() );
			$subtotal   = self::halalas( $item->get_subtotal() );
			$total      = self::halalas( $item->get_total() );
			$unit       = intdiv( $subtotal + $quantity - 1, $quantity );
			$product    = $item->get_product();
			$product    = $product instanceof WC_Product ? $product : null;
			$is_digital = null !== $product && ( $product->is_virtual() || $product->is_downloadable() );
			$digital    = $digital && $is_digital;

			$items[]    = array(
				'referenceId'    => self::item_reference( $item ),
				'name'           => self::text( $item->get_name(), 500 ),
				'type'           => $is_digital ? 'digital' : 'physical',
				'sku'            => null !== $product ? self::optional( $product->get_sku(), 255 ) : null,
				'quantity'       => $quantity,
				'unitPrice'      => Money::toAmount( $unit ),
				'totalAmount'    => Money::toAmount( $subtotal ),
				'taxAmount'      => Money::toAmount( self::halalas( $item->get_subtotal_tax() ) ),
				'discountAmount' => Money::toAmount( $unit * $quantity - $subtotal ),
				'imageUrl'       => self::image_url( $product ),
			);
			$items_sum += $subtotal;
			$discount  += max( 0, $subtotal - $total );
		}

		foreach ( $order->get_items( 'fee' ) as $fee ) {
			if ( ! $fee instanceof WC_Order_Item_Fee ) {
				continue;
			}
			$amount = self::halalas( $fee->get_total() );
			if ( $amount > 0 ) {
				$items[]    = array(
					'referenceId'    => 'fee-' . $fee->get_id(),
					'name'           => self::text( $fee->get_name(), 500 ),
					'type'           => 'digital',
					'sku'            => null,
					'quantity'       => 1,
					'unitPrice'      => Money::toAmount( $amount ),
					'totalAmount'    => Money::toAmount( $amount ),
					'taxAmount'      => Money::toAmount( self::halalas( $fee->get_total_tax() ) ),
					'discountAmount' => 0.0,
					'imageUrl'       => null,
				);
				$items_sum += $amount;
			} elseif ( $amount < 0 ) {
				$discount += -$amount;
			}
		}

		if ( array() === $items ) {
			throw ValidationException::forField( 'Items', 'the order has no purchasable lines' );
		}

		$shipping = self::halalas( $order->get_shipping_total() );
		$total    = self::halalas( $order->get_total() );
		$tax      = $total - $items_sum - $shipping + $discount;
		if ( $tax < 0 ) {
			throw ValidationException::forField(
				'TaxAmount',
				esc_html( sprintf( 'the order totals do not reconcile (total %s, items %s, shipping %s, discount %s)', Money::format( $total ), Money::format( $items_sum ), Money::format( $shipping ), Money::format( $discount ) ) )
			);
		}

		return array(
			'orderReferenceId' => $reference,
			'totalAmount'      => Money::toAmount( $total ),
			'taxAmount'        => Money::toAmount( $tax ),
			'shippingAmount'   => Money::toAmount( $shipping ),
			'discountAmount'   => Money::toAmount( $discount ),
			'currencyCode'     => $order->get_currency(),
			'countryCode'      => 'SA',
			'description'      => self::text( sprintf( '%s - order %s', get_bloginfo( 'name' ), $order->get_order_number() ), 1000 ),
			'items'            => $items,
			'consumer'         => self::consumer( $order ),
			'shippingAddress'  => self::address( $order, $order->has_shipping_address() ? 'shipping' : 'billing' ),
			'billingAddress'   => self::address( $order, 'billing' ),
			'riskAssessment'   => self::risk_assessment( $order, $digital ),
			'merchantUrl'      => $return_urls,
		);
	}

	/**
	 * Converts a store amount to whole halalas after rounding it to two decimals.
	 *
	 * @param float|int|string|null $value The store amount.
	 */
	public static function halalas( float|int|string|null $value ): int {
		return Money::halalas( StatusRule::two_decimals( (float) ( $value ?? 0 ) ) );
	}

	/**
	 * Normalises a Saudi mobile number towards E.164; other numbers are passed through.
	 *
	 * @param string $phone The number as entered.
	 */
	public static function phone( string $phone ): string {
		$digits = preg_replace( '/\D+/', '', $phone ) ?? '';
		if ( '' === $digits ) {
			return '';
		}
		if ( str_starts_with( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		}
		if ( 10 === strlen( $digits ) && str_starts_with( $digits, '05' ) ) {
			return '+966' . substr( $digits, 1 );
		}
		if ( 9 === strlen( $digits ) && str_starts_with( $digits, '5' ) ) {
			return '+966' . $digits;
		}

		return '+' . $digits;
	}

	/**
	 * The consumer block from the billing details.
	 *
	 * @param WC_Order $order The store order.
	 * @return array<string, mixed>
	 */
	private static function consumer( WC_Order $order ): array {
		$email = trim( (string) $order->get_billing_email() );

		return array(
			'firstName'   => self::text( $order->get_billing_first_name(), 100 ),
			'lastName'    => self::text( $order->get_billing_last_name(), 100 ),
			'phoneNumber' => self::phone( (string) $order->get_billing_phone() ),
			'email'       => '' === $email ? null : self::text( $email, 255 ),
			'nationalId'  => null,
		);
	}

	/**
	 * An address block.
	 *
	 * @param WC_Order $order The store order.
	 * @param string   $type  shipping or billing.
	 * @return array<string, mixed>
	 */
	private static function address( WC_Order $order, string $type ): array {
		$get = static fn ( string $field ): string => (string) $order->{ 'get_' . $type . '_' . $field }();

		return array(
			'firstName'   => self::text( $get( 'first_name' ), 100 ),
			'lastName'    => self::text( $get( 'last_name' ), 100 ),
			'line1'       => self::text( $get( 'address_1' ), 255 ),
			'line2'       => self::optional( $get( 'address_2' ), 255 ),
			'city'        => self::text( $get( 'city' ), 100 ),
			'region'      => self::optional( $get( 'state' ), 100 ),
			'postalCode'  => self::optional( $get( 'postcode' ), 20 ),
			'countryCode' => '' !== $get( 'country' ) ? $get( 'country' ) : 'SA',
			'phoneNumber' => self::optional( self::phone( 'shipping' === $type ? (string) $order->get_shipping_phone() : (string) $order->get_billing_phone() ), 20 ),
		);
	}

	/**
	 * Non-identifying signals for the decision.
	 *
	 * @param WC_Order $order   The store order.
	 * @param bool     $digital Whether every line is digital.
	 * @return array<string, mixed>
	 */
	private static function risk_assessment( WC_Order $order, bool $digital ): array {
		$risk        = array( 'orderIsDigital' => $digital );
		$customer_id = (int) $order->get_customer_id();
		if ( $customer_id > 0 && function_exists( 'wc_get_customer_order_count' ) ) {
			$count                      = (int) wc_get_customer_order_count( $customer_id );
			$risk['isExistingCustomer'] = $count > 1;
			$risk['totalOrderCount']    = $count;
		}

		return $risk;
	}

	/**
	 * The product or variation id as the item reference.
	 *
	 * @param WC_Order_Item_Product $item The line.
	 */
	private static function item_reference( WC_Order_Item_Product $item ): string {
		$id = (int) $item->get_variation_id();
		if ( $id <= 0 ) {
			$id = (int) $item->get_product_id();
		}

		return $id > 0 ? (string) $id : 'line-' . $item->get_id();
	}

	/**
	 * The product thumbnail, when there is one.
	 *
	 * @param WC_Product|null $product The product.
	 */
	private static function image_url( ?WC_Product $product ): ?string {
		if ( null === $product || ! function_exists( 'wp_get_attachment_image_url' ) ) {
			return null;
		}
		$image_id = (int) $product->get_image_id();
		if ( $image_id <= 0 ) {
			return null;
		}
		$url = wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' );

		return is_string( $url ) && '' !== $url ? self::optional( $url, 2048 ) : null;
	}

	/**
	 * A trimmed, length-bounded string; an empty input stays empty so the SDK names the missing field.
	 *
	 * @param mixed $value  The value.
	 * @param int   $length Maximum length.
	 */
	private static function text( mixed $value, int $length ): string {
		$text = trim( is_scalar( $value ) ? (string) $value : '' );

		return mb_strlen( $text ) > $length ? mb_substr( $text, 0, $length ) : $text;
	}

	/**
	 * Like text(), but null when empty.
	 *
	 * @param mixed $value  The value.
	 * @param int   $length Maximum length.
	 */
	private static function optional( mixed $value, int $length ): ?string {
		$text = self::text( $value, $length );

		return '' === $text ? null : $text;
	}
}
