<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Support;

use WC_Cart;
use WC_Order;

/**
 * Everything the WordPress/WooCommerce stubs remember between calls.
 */
final class State
{
    /** @var array<string, mixed> */
    public static array $options = [];

    /** @var array<string, mixed> */
    public static array $transients = [];

    /** @var list<array{0: string, 1: string}> */
    public static array $notices = [];

    /** @var array<int, WC_Order> */
    public static array $orders = [];

    /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> */
    public static array $logs = [];

    /** @var array<string, list<callable>> */
    public static array $filters = [];

    /** @var array<string, list<array{0: callable, 1: int}>> */
    public static array $actions = [];

    /** @var list<string> */
    public static array $redirects = [];

    /** @var list<array{0: mixed, 1: int|null}> */
    public static array $json = [];

    /** @var list<string> */
    public static array $admin_errors = [];

    /** @var array<string, array<string, mixed>> */
    public static array $scripts = [];

    /** @var array<string, list<string>> */
    public static array $inline_scripts = [];

    /** @var array<int, int> */
    public static array $customer_order_counts = [];

    public static string $locale = 'en_US';

    public static string $currency = 'SAR';

    public static ?WC_Cart $cart = null;

    public static bool $is_product = false;

    public static bool $is_cart = false;

    public static bool $is_checkout = false;

    public static bool $is_admin = false;

    public static bool $can_manage = true;

    /** @var array<string, mixed> */
    public static array $query_vars = [];

    /** @var array<string, mixed> */
    public static array $payment_gateways = [];

    public static function reset(): void
    {
        self::$options = [];
        self::$transients = [];
        self::$notices = [];
        self::$orders = [];
        self::$logs = [];
        self::$filters = [];
        self::$actions = [];
        self::$redirects = [];
        self::$json = [];
        self::$admin_errors = [];
        self::$scripts = [];
        self::$inline_scripts = [];
        self::$customer_order_counts = [];
        self::$locale = 'en_US';
        self::$currency = 'SAR';
        self::$cart = null;
        self::$is_product = false;
        self::$is_cart = false;
        self::$is_checkout = false;
        self::$is_admin = false;
        self::$can_manage = true;
        self::$query_vars = [];
        self::$payment_gateways = [];
        $GLOBALS['product'] = null;
    }

    /** @return list<string> */
    public static function noticeMessages(?string $type = null): array
    {
        $messages = [];
        foreach (self::$notices as [$message, $noticeType]) {
            if ($type === null || $type === $noticeType) {
                $messages[] = $message;
            }
        }

        return $messages;
    }
}
