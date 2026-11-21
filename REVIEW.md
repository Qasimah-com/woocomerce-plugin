# Marketplace review checklist

How the plugin meets the WordPress.org plugin directory guidelines and the WooCommerce
marketplace requirements, item by item, with the evidence a reviewer can reproduce. The security
requirements every Qasimha package meets are in `../../SECURITY.md`.

## WordPress.org plugin directory

| Requirement | How it is met |
|---|---|
| GPL-compatible license | `LICENSE` is GPL-2.0-or-later; the plugin header and `readme.txt` say so. The bundled SDK (`vendor/qasimha/php-sdk`) and widget are MIT, which is GPL-compatible. The license choice is specific to this plugin (README, "License"). |
| No remote code / no remote scripts | The widget bundle is shipped in `assets/js/qasimha-widget.js`; the blocks script and the admin script are plain files. Nothing is loaded from a remote host; the only outbound traffic is the API calls made by the SDK and the widget's plan lookup. |
| Third-party service disclosure | `readme.txt`, "Third-party services": what is sent (order lines, totals, billing name/phone/email, shipping address, return URLs; the displayed amount and publishable key from the widget), to which hosts, and where the terms and privacy policy are. Before submission, add the terms-of-service and privacy-policy links there; the repository's hygiene check forbids hostnames in this file, so they are not in the source tree. |
| Sanitise input, escape output, prepare queries | Every `$_GET`/`$_SERVER` read goes through `wp_unslash` + `sanitize_*` (`Plugin::webhook_headers()`, `Admin::enqueue()`, `ReturnHandler::handle()`). Every echo is escaped or passes `wp_kses` with an allow-list (`Widget::allowed_html()`). The one direct query (`uninstall.php`) uses `$wpdb->prepare()` and `esc_like()`. PHPCS with `WordPress-Extra` + `WooCommerce-Core` is clean; the exclusions are listed below. |
| Nonces and capabilities | Settings are saved through WooCommerce's settings API (its nonce and `manage_woocommerce`). *Test connection* is an admin-ajax action with `check_ajax_referer()` and `current_user_can('manage_woocommerce')`. The return route is a `GET` that only selects an order and asks the API (documented exclusion); the webhook route is machine-to-machine and protected by the HMAC signature instead of a nonce. |
| No obfuscated code, readable source | PSR-4 classes under `src/`, no minified PHP. The widget bundle is minified for size (the source is in `../../widget`), not obfuscated. |
| Prefix everything | Functions `qasimha_pg_*`, constants `QASIMHA_PG_*`, namespace `Qasimha\WooCommerce`, option `woocommerce_qasimha_settings`, meta `_qasimha_*`, transients `qasimha_evt_*`, script handles `qasimha-*`, hooks `qasimha_*`. PHPCS `PrefixAllGlobals` enforces it. |
| Uninstall cleanly | `uninstall.php` deletes the settings option and the de-duplication transients. Order meta and notes are the merchant's records and stay (documented). |
| Text domain and translations | `Text Domain: qasimha-payment-gateway`, `Domain Path: /languages`, every string uses the domain (PHPCS `WordPress.WP.I18n`), `languages/qasimha-payment-gateway.pot` and an Arabic `.po`/`.mo` cover all 86 strings. |
| readme.txt | WordPress.org format with `Stable tag`, `Tested up to`, `Requires PHP`, FAQ, third-party services, changelog. |
| Requires Plugins header | `Requires Plugins: woocommerce`; a notice is shown when WooCommerce is missing, and one when `vendor/` is missing. |
| No tracking, no phoning home | Nothing is sent anywhere except the Qasimha API on the merchant's behalf. No cookies, no storage, no analytics. |
| Trademarks | The plugin is published by Qasimha under its own name. |

## WooCommerce marketplace / extension guidelines

| Requirement | How it is met |
|---|---|
| `WC_Payment_Gateway` implementation | `src/Gateway.php`: `init_form_fields`, `is_available`, `process_payment`, `process_refund`, `payment_fields`, `supports = ['products', 'refunds']`. |
| HPOS compatibility | `FeaturesUtil::declare_compatibility('custom_order_tables', …, true)`; every order access goes through `wc_get_order`, `WC_Order::get_meta/update_meta_data/save`, `wc_get_orders` with `meta_query`. No direct `postmeta` access. |
| Cart/checkout blocks | `FeaturesUtil::declare_compatibility('cart_checkout_blocks', …, true)`; `src/Blocks.php` extends `AbstractPaymentMethodType`; `assets/js/blocks/qasimha-blocks.js` registers the method with `wc.wcBlocksRegistry`. |
| Refunds through the gateway | `process_refund` → `orders()->refund()`; WooCommerce keeps the refund record only when the API accepted it; the API message (e.g. `AMOUNT_EXCEEDED`) is shown verbatim. |
| Order notes and logging | Every step writes a private order note with the Qasimha order id, reference and request id, and a structured line to `wc_get_logger()` (source `qasimha`). Keys and customer data are never logged. |
| Payment confirmation is server-side | Return route and webhook both re-read the order with `orders()->get()` and apply one rule (`StatusRule`): `Confirmed` + matching `orderReferenceId` + matching `totalAmount` to the halala. |
| Idempotency | Webhooks de-duplicate on the event id; fulfilment runs once (`_qasimha_fulfilled`); `payment_complete()` is guarded; the SDK sends an `Idempotency-Key` on every POST. |
| Currency and amounts | The method is only available in `SAR`; amounts are formatted with `wc_price()` in admin notes and never printed with currency text by the plugin; the widget renders the riyal symbol to the left of every number. |
| Settings UX | Environment switch, masked secrets, per-language title/description, amount range, widget switches, debug log, Test connection. Warnings when enabled without a key, when the publishable key belongs to the other environment, when the currency is not SAR, and when saved secrets can no longer be decrypted. |

## Security review (SECURITY.md §1–§5)

| Item | Where |
|---|---|
| Secret key held only in the platform's protected settings, encrypted | `SecretStore` (libsodium secretbox with a key derived from `wp_salt('auth')`, AES-256-GCM fallback); `Gateway::validate_qasimha_secret_field()`. Ciphertexts are versioned (`$qs1$`, `$qo1$`); plaintext is never accepted as a secret. |
| No consumer PII beyond the Qasimha order id and reference | Order meta holds `_qasimha_order_id`, `_qasimha_order_reference`, the attempt counter, the return token, the environment, and timestamps. |
| Keys never in logs or on screen | `SecretStore::mask()` (`sk_live_…AbCd`) on the settings screen; the SDK's logger fields carry no key; `PaymentProcessorTest` asserts the key and the shopper's name never reach the log. |
| CSRF | Settings nonce + capability; ajax nonce + capability; return route reads only; webhook signed. |
| Webhook signature | Constant-time compare, 300 s tolerance, both header formats, rotated secrets (`WebhookHandlerTest`, using the shared `webhook-signature.json` vectors). |
| TLS only, no hostnames | The SDK picks the host by key prefix; there is no hostname and no "disable SSL verification" option in the plugin. |
| Widget | Bundled, loaded with the publishable key only; strict amount attribute; renders nothing when the API gives nothing. |

## PHPCS exclusions (`phpcs.xml.dist`)

| Sniff | Reason |
|---|---|
| `WordPress.Files.FileName.InvalidClassFileName`, `.NotHyphenatedLowercase` | Classes are PSR-4 autoloaded (`src/ClassName.php`), the layout the SDK and marketplace reviewers expect. |
| `WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase` | The SDK's models expose the API contract's camelCase members (`orderReferenceId`, `totalAmount`). |
| Inline `phpcs:ignore` (each carries its reason) | `NonceVerification` on the return route and on the read-only settings-section check; `file_get_contents('php://input')` for the raw webhook body; `base64_*` for ciphertext; `meta_query` for the one order lookup; `DirectDatabaseQuery` in `uninstall.php`; `OutputNotEscaped` for WooCommerce's own `get_tooltip_html()` / `get_description_html()` helpers, which return escaped markup. |
| `WordPress.WP.Capabilities` custom capability | `manage_woocommerce` is registered by WooCommerce. |

## Evidence

| Check | Result |
|---|---|
| PHPUnit 10 (`composer test`, PHP 8.1) | `OK (125 tests, 481 assertions)` |
| PHPCS (`composer cs`: WordPress-Extra + WooCommerce-Core + PHPCompatibilityWP, `testVersion 8.1-`) | 22 files, 0 errors, 0 warnings |
| `php -l` on every PHP file (PHP 8.1) | 41 files, no syntax errors |
| Release zip (built as in README, "Install") | `qasimha-payment-gateway.zip`, production `vendor/` only (`psr/*`, `qasimha/php-sdk`) |
| Activation on a disposable store (`dev/install.sh`, WordPress 7.1.2, WooCommerce 11.1.2, PHP 8.2) | plugin active; gateway class and SDK class loaded; gateway `qasimha` registered; settings page renders; webhook URL `/?wc-api=qasimha_webhook` |
| Hostnames and amounts | No hostname other than the two API hosts; no currency code or word next to an amount |

## Before submission

- Run the end-to-end checkout against the sandbox with a sandbox key on the disposable store and
  record the screenshot set here (settings screen, product widget, checkout method, hosted
  checkout, thank-you page, order notes, refund dialog).
- Add the terms-of-service and privacy-policy links to `readme.txt`, "Third-party services".
- Provide the WordPress.org assets (icon, banner, screenshots) in the SVN `assets/` directory.
