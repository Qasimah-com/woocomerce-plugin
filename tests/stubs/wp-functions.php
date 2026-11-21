<?php

declare(strict_types=1);

/**
 * WordPress and WooCommerce functions the plugin calls, backed by tests/Support/State.
 */

use Qasimha\WooCommerce\Tests\Support\State;
use Qasimha\WooCommerce\Tests\Support\Terminated;

function __(string $text, string $domain = 'default'): string
{
    return $text;
}

function _e(string $text, string $domain = 'default'): void
{
    echo $text;
}

function esc_html__(string $text, string $domain = 'default'): string
{
    return esc_html($text);
}

function esc_html_e(string $text, string $domain = 'default'): void
{
    echo esc_html($text);
}

function esc_attr__(string $text, string $domain = 'default'): string
{
    return esc_attr($text);
}

function esc_html(mixed $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function esc_attr(mixed $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function esc_url(string $url): string
{
    return $url;
}

function esc_url_raw(string $url): string
{
    return $url;
}

function wp_kses_post(string $html): string
{
    return $html;
}

/** @param array<string, mixed> $allowed */
function wp_kses(string $html, array $allowed): string
{
    return $html;
}

function wp_strip_all_tags(string $text): string
{
    return trim(strip_tags($text));
}

function wpautop(string $text): string
{
    return '<p>' . $text . '</p>';
}

function wptexturize(string $text): string
{
    return $text;
}

function sanitize_text_field(mixed $value): string
{
    return trim(strip_tags((string) $value));
}

function sanitize_key(string $key): string
{
    return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower($key));
}

function sanitize_email(string $email): string
{
    return trim($email);
}

function is_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function wp_unslash(mixed $value): mixed
{
    if (is_array($value)) {
        return array_map('wp_unslash', $value);
    }

    return is_string($value) ? stripslashes($value) : $value;
}

function absint(mixed $value): int
{
    return abs((int) $value);
}

function get_option(string $key, mixed $default = false): mixed
{
    return array_key_exists($key, State::$options) ? State::$options[$key] : $default;
}

function update_option(string $key, mixed $value, mixed $autoload = null): bool
{
    State::$options[$key] = $value;

    return true;
}

function delete_option(string $key): bool
{
    unset(State::$options[$key]);

    return true;
}

function get_transient(string $key): mixed
{
    return State::$transients[$key] ?? false;
}

function set_transient(string $key, mixed $value, int $expiration = 0): bool
{
    State::$transients[$key] = $value;

    return true;
}

function delete_transient(string $key): bool
{
    unset(State::$transients[$key]);

    return true;
}

function wp_salt(string $scheme = 'auth'): string
{
    return 'stub-salt-' . $scheme;
}

function add_action(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): bool
{
    State::$actions[$hook][] = [$callback, $priority];

    return true;
}

function add_filter(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): bool
{
    State::$filters[$hook][] = $callback;

    return true;
}

function has_filter(string $hook): bool
{
    return isset(State::$filters[$hook]);
}

function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
    foreach (State::$filters[$hook] ?? [] as $callback) {
        $value = $callback($value, ...$args);
    }

    return $value;
}

function do_action(string $hook, mixed ...$args): void
{
    foreach (State::$actions[$hook] ?? [] as [$callback]) {
        $callback(...$args);
    }
}

function wp_json_encode(mixed $data, int $flags = 0): string|false
{
    return json_encode($data, $flags);
}

function home_url(string $path = ''): string
{
    return 'https://shop.example' . $path;
}

function admin_url(string $path = ''): string
{
    return 'https://shop.example/wp-admin/' . $path;
}

/** @param array<string, mixed>|string $args */
function add_query_arg(array|string $args, ?string $url = null): string
{
    if (!is_array($args)) {
        throw new LogicException('stub supports the array form only');
    }
    $url ??= '';
    $parts = parse_url($url);
    $query = [];
    if (isset($parts['query'])) {
        parse_str($parts['query'], $query);
    }
    foreach ($args as $key => $value) {
        $query[$key] = $value;
    }
    $base = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . ($parts['path'] ?? '');

    return $base . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

function determine_locale(): string
{
    return State::$locale;
}

function get_locale(): string
{
    return State::$locale;
}

function get_bloginfo(string $show = ''): string
{
    return $show === 'name' ? 'Demo Store' : '';
}

function is_wp_error(mixed $thing): bool
{
    return $thing instanceof WP_Error;
}

function wp_safe_redirect(string $location, int $status = 302): bool
{
    State::$redirects[] = $location;

    return true;
}

function wp_send_json(mixed $response, ?int $status_code = null): never
{
    State::$json[] = [$response, $status_code];
    throw new Terminated('wp_send_json');
}

function wp_send_json_success(mixed $data = null, ?int $status_code = null): never
{
    wp_send_json(['success' => true, 'data' => $data], $status_code);
}

function wp_send_json_error(mixed $data = null, ?int $status_code = null): never
{
    wp_send_json(['success' => false, 'data' => $data], $status_code);
}

function plugin_dir_path(string $file): string
{
    return dirname($file) . '/';
}

function plugin_dir_url(string $file): string
{
    return QASIMHA_PG_URL;
}

function plugin_basename(string $file): string
{
    return 'qasimha-payment-gateway/' . basename($file);
}

/** @param list<string> $deps */
function wp_register_script(string $handle, string $src, array $deps = [], mixed $ver = false, mixed $args = false): bool
{
    State::$scripts[$handle] = ['src' => $src, 'deps' => $deps, 'ver' => $ver, 'args' => $args, 'enqueued' => false];

    return true;
}

function wp_enqueue_script(string $handle, string $src = '', array $deps = [], mixed $ver = false, mixed $args = false): void
{
    if (!isset(State::$scripts[$handle])) {
        wp_register_script($handle, $src, $deps, $ver, $args);
    }
    State::$scripts[$handle]['enqueued'] = true;
}

function wp_add_inline_script(string $handle, string $data, string $position = 'after'): bool
{
    State::$inline_scripts[$handle][] = $data;

    return true;
}

/** @param array<string, mixed> $l10n */
function wp_localize_script(string $handle, string $object_name, array $l10n): bool
{
    State::$inline_scripts[$handle][] = 'var ' . $object_name . ' = ' . json_encode($l10n) . ';';

    return true;
}

function current_user_can(string $capability): bool
{
    return State::$can_manage;
}

function wp_create_nonce(string $action): string
{
    return 'nonce-' . $action;
}

function wp_verify_nonce(string $nonce, string $action): bool
{
    return $nonce === 'nonce-' . $action;
}

function check_ajax_referer(string $action, string $query_arg = 'nonce'): bool
{
    return true;
}

/** @param array<string, mixed>|object $args */
/** @param array<string, mixed> $defaults */
function wp_parse_args(array|object $args, array $defaults = []): array
{
    return array_merge($defaults, (array) $args);
}

function is_admin(): bool
{
    return State::$is_admin;
}

function wp_doing_ajax(): bool
{
    return false;
}

function get_query_var(string $var, mixed $default = ''): mixed
{
    return State::$query_vars[$var] ?? $default;
}

function is_product(): bool
{
    return State::$is_product;
}

function is_cart(): bool
{
    return State::$is_cart;
}

function is_checkout(): bool
{
    return State::$is_checkout;
}

function load_plugin_textdomain(string $domain, mixed $deprecated = false, mixed $path = false): bool
{
    return true;
}

function get_current_screen(): ?object
{
    return null;
}

function wp_get_attachment_image_url(int $attachment_id, string $size = 'thumbnail'): string|false
{
    return $attachment_id > 0 ? 'https://shop.example/media/' . $attachment_id . '.jpg' : false;
}

function wc_get_logger(): WC_Logger
{
    return new WC_Logger();
}

function wc_get_order(mixed $id): WC_Order|false
{
    return State::$orders[(int) $id] ?? false;
}

/**
 * @param array<string, mixed> $args
 * @return list<WC_Order>
 */
function wc_get_orders(array $args): array
{
    $found = [];
    foreach (State::$orders as $order) {
        $match = true;
        foreach ($args['meta_query'] ?? [] as $clause) {
            if ((string) $order->get_meta($clause['key']) !== (string) $clause['value']) {
                $match = false;
            }
        }
        if ($match) {
            $found[] = $order;
        }
    }

    return array_slice($found, 0, (int) ($args['limit'] ?? 10));
}

function wc_add_notice(string $message, string $type = 'notice'): void
{
    State::$notices[] = [$message, $type];
}

function wc_get_cart_url(): string
{
    return 'https://shop.example/cart/';
}

function wc_get_checkout_url(): string
{
    return 'https://shop.example/checkout/';
}

/** @param array<string, mixed> $args */
function wc_price(mixed $amount, array $args = []): string
{
    return '<span class="woocommerce-Price-amount amount">' . number_format((float) $amount, 2, '.', ',') . '</span>';
}

function wc_format_decimal(mixed $number, mixed $dp = false, bool $trim_zeros = false): string
{
    $value = (float) str_replace(',', '', (string) $number);

    return $dp === false ? (string) $value : number_format($value, (int) $dp, '.', '');
}

function get_woocommerce_currency(): string
{
    return State::$currency;
}

function wc_get_customer_order_count(int $customer_id): int
{
    return State::$customer_order_counts[$customer_id] ?? 0;
}

function wc_get_price_to_display(WC_Product $product): string
{
    return $product->get_price();
}
