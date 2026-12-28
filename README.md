# Qasimha Payment Gateway for WooCommerce

New to Qasimha? Start with [Getting started](../../docs/getting-started.md). [Installation](../../docs/installation.md)
compares every package, and [Configuration](../../docs/configuration.md) explains keys and environments.

Accept Qasimha — pay in instalments — on a WooCommerce store. The plugin uses the Qasimha PHP SDK
(`qasimha/sdk`) for every API call, stores the merchant's secret key encrypted in the WordPress
options table, and does nothing in the shopper's browser except load the bundled instalment widget
with the publishable key.

- Plugin slug: `qasimha-payment-gateway` · text domain `qasimha-payment-gateway`
- Requires PHP 8.1, WordPress 6.4, WooCommerce 8.0; HPOS and cart/checkout blocks compatible
- Store currency `SAR`; store served over HTTPS
- License: GPL-2.0-or-later (see [License](#license))

## Minimum setup

These four steps are all that is **Required** to take a first payment in the sandbox. The level
of every other setting is in the settings table below; the labels (Required, Conditional,
Recommended, Optional) are defined in [Integration requirements](../../docs/integration-requirements.md).

1. A store on WooCommerce 8.0 or later, with currency `SAR`, served over HTTPS.
2. Create a secret key (`sk_test_…`) with the `orders:write` scope in the sandbox Merchant Portal,
   **Settings → API Keys**.
3. [Install](#install) and activate the plugin.
4. In **WooCommerce → Settings → Payments → Qasimha**, paste the key into *Sandbox secret key*, tick
   *Enable Qasimha* and save. *Environment* is already *Sandbox*.

| You can skip this for a first payment | Required |
|---|---|
| Register the webhook and save the webhook secret | **Recommended**: do it before go-live. Without it, an order whose shopper closes the browser before returning is never marked paid |
| Publishable key | **Conditional**: required only if you show the instalment widget |
| Titles, descriptions, amount limits, widget switches, debug log, *Test connection* | **Optional** |

## Install

The plugin is **not yet on the WordPress.org plugin directory or the WooCommerce Marketplace**, and
there is no prebuilt release zip. Build the zip from your copy of this repository, then upload it.

### 1. Build the installable zip

The quickest way is the script, which also works in a clone of this repository on its own:

```sh
git clone https://dev.azure.com/SmartAppHolding/Qasimha/_git/sparkhorizon.qasimha.php-sdk ../sparkhorizon.qasimha.php-sdk
sh bin/build-zip.sh
```

It takes the PHP SDK from the clone next to this one, or from the folder in `QASIMHA_PHP_SDK_DIR`,
and writes `build/qasimha-payment-gateway-<version>.zip`. To build by hand instead:

You need Composer 2 (or Docker) and `zip`. Run Composer inside `plugins/woocommerce` of a complete
copy of this repository: `composer.json` takes the SDK from `../../sdks/php` (a path repository),
so `composer install` fails if the plugin folder is copied out on its own. Composer copies the SDK
into `vendor/`, so the zip is self-contained.

```sh
cd plugins/woocommerce
composer install --no-dev --optimize-autoloader
# without local PHP/Composer:
# docker run --rm -v "$PWD/../..":/work -w /work/plugins/woocommerce composer:2 \
#   composer install --no-dev --optimize-autoloader

STAGE="$(mktemp -d)"
mkdir "$STAGE/qasimha-payment-gateway"
cp -R qasimha-payment-gateway.php uninstall.php readme.txt LICENSE src assets languages vendor \
   "$STAGE/qasimha-payment-gateway/"
(cd "$STAGE" && zip -qr qasimha-payment-gateway.zip qasimha-payment-gateway)
echo "$STAGE/qasimha-payment-gateway.zip"
```

The folder inside the zip must be named `qasimha-payment-gateway`.

### 2. Install in WordPress

1. *Plugins → Add New Plugin → Upload Plugin*, choose `qasimha-payment-gateway.zip`, *Install Now*.
   (Or unzip it into `wp-content/plugins/`.)
2. Activate *Qasimha Payment Gateway*. WooCommerce must be active. If `vendor/` is missing the
   plugin shows an admin notice and does nothing.
3. Configure it as below.

## Configure

Settings are in **WooCommerce → Settings → Payments → Qasimha**.

| Setting | Required | Default | Notes |
|---|---|---|---|
| Enable/Disable | **Required** | Off | Tick *Enable Qasimha*. |
| Environment | **Required** (default *Sandbox*) | Sandbox (test keys) | *Sandbox (test keys)* or *Production (live keys)*. Selects which of the two secret keys below is used. Change it only to go live. |
| Sandbox secret key | **Conditional**: required when *Environment* is *Sandbox* | Empty | `sk_test_…`, scope `orders:write`. Stored encrypted; the screen shows it masked (`sk_test_…AbCd`). Leave the field blank to keep the saved key. |
| Production secret key | **Conditional**: required when *Environment* is *Production* | Empty | `sk_live_…`. Same handling. |
| Webhook secret | **Recommended** | Empty | `whsec_…` of the webhook endpoint you registered (see below). Stored encrypted. The webhook URL to register is printed under this field. Empty: payments still work; webhook deliveries are answered `401`. |
| Publishable key | **Conditional**: required when you show the instalment widget | Empty | `pk_test_…` or `pk_live_…`; must match the environment. Used only by the on-site widget. Empty: no widget. |
| Connection → Test connection | **Optional** | — | Calls the API with the saved keys of the selected environment. Save first. |
| Title / Description (English, Arabic) | **Optional** | Empty (default text) | Shown at checkout; the shopper's language decides which. Blank uses the default text. |
| Minimum / Maximum order amount | **Optional** | Empty (no limit) | Hide the method outside the range. Blank means no limit. |
| Product pages / Cart page | **Optional** | On | Show the instalment widget under the price / under the cart total. Needs the publishable key. |
| Debug log | **Optional** | Off | Extra entries in *WooCommerce → Status → Logs*, source `qasimha`. Errors are always logged; keys and customer data never. |

### Environments and keys

The plugin has no host setting. The SDK picks the API host from the key prefix:

| Keys | Environment | API host |
|---|---|---|
| `sk_test_…` / `pk_test_…` | Sandbox (no real money) | `https://api-uat.qasimha.com` |
| `sk_live_…` / `pk_live_…` | Production | `https://api.qasimha.com` |

Get the keys in the Qasimha Merchant Portal for that environment: **Settings → API Keys**
(create a *secret* key with the `orders:write` scope, and a *publishable* key if you show the widget; a new key is shown once, so copy it then). See
[Configuration](../../docs/configuration.md) for the portal of each environment.

### Webhook

**Recommended.** Payments work without it; it confirms an order when the shopper closes the browser
before returning.

Register the URL shown under *Webhook secret* in the Merchant Portal, **Settings → Webhooks**, and
paste the signing secret it shows (`whsec_…`, shown once) into *Webhook secret*. The URL is
`https://<your-store>/wc-api/qasimha_webhook/` with pretty permalinks, or
`https://<your-store>/?wc-api=qasimha_webhook` without. Use *Send test event* in the portal to
check delivery.

### Return URLs

Nothing to configure. For each payment the plugin sends Qasimha its own return URLs,
`https://<your-store>/wc-api/qasimha_return/` (or `?wc-api=qasimha_return`) with the order, a
one-time token and the outcome. The store must be on HTTPS; the API refuses `http` return URLs
except on `localhost`.

### Switching to production

Steps are **Required** unless marked.

1. In the production Merchant Portal create an `sk_live_` secret key (and a `pk_live_` publishable
   key if you show the widget).
2. Enter them in *Production secret key* and *Publishable key*.
3. (Recommended) Register the store's webhook URL in the production Merchant Portal and replace *Webhook secret*
   with the production `whsec_…` secret.
4. Set *Environment* to *Production (live keys)*, save, and press *Test connection*.
5. Check the store currency is `SAR` and the site is on HTTPS.
6. (Recommended) Place one small real order, complete it, refund it, and check the order notes.

### Why the method does not show

It is hidden when it is disabled, when no secret key is saved for the selected environment, when
the store currency is not `SAR`, or when the order total is outside the minimum/maximum. The
settings screen warns when the method is enabled without a key, when the publishable key belongs
to the other environment, and when the currency is not `SAR`.

## How it works

1. **Place order.** `Gateway::process_payment()` builds a `CreateSessionRequest` from the
   `WC_Order` (see [Basket mapping](#basket-mapping)), calls `checkout()->createSession()`, stores
   the Qasimha order id in `_qasimha_order_id`, and returns the `paymentUrl` for the redirect.
   - `DuplicateOrderReferenceException` → the shopper is sent to the existing `paymentUrl`.
   - `OrderDeclinedException` → the order is marked failed with a private note, and the shopper
     sees one neutral line — the same line for every decline, never a reason.
   - Anything else → a private note with the error code and request id, and a "payment not
     completed" notice.
2. **Return.** The hosted checkout sends the shopper to `/wc-api/qasimha_return` with the plugin's
   own parameters (`qasimha_order`, `qasimha_token`, `qasimha_outcome`). The handler checks the
   token against the order meta, reads the order back with `orders()->get()`, and marks the order
   paid only when the Qasimha order is `Confirmed`, its `orderReferenceId` matches, and its
   `totalAmount` equals the store total to the halala. Anything else leaves the order pending
   (cancel → back to the cart with a notice; declined → the neutral decline line). Nothing changes
   on the strength of URL parameters alone.
3. **Webhook.** `/wc-api/qasimha_webhook` reads the raw body, verifies the signature with
   `webhooks()->constructEvent()` (both the `sha256=` and the `t=,v1=` formats), de-duplicates on
   the event id (a one-week transient), finds the order by Qasimha order id or reference, reads it
   back from the API, and applies the same rule. `order.reversed` adds a note; `order.voided`
   cancels; `order.declined` fails an unpaid order. Answers `200` (received), `400` (bad body),
   `401` (bad signature or no secret) or `503` (API unreachable — please retry) as JSON.
4. **Fulfilment.** When the store order becomes *Completed*, `orders()->fulfill()` is called with
   the order total. `_qasimha_fulfilled` makes it run once; a failure is noted and tried again on
   the next completion.
5. **Refund.** A refund from the order screen calls `orders()->refund()`. WooCommerce keeps the
   refund record only when the API accepted it; `AMOUNT_EXCEEDED` (and any other API message) is
   shown verbatim in the refund dialog.
6. **Cancel.** Cancelling an unpaid order calls `orders()->cancel()` when the Qasimha order is
   still `AwaitingCheckout`.

Each step writes a private order note with the Qasimha order id, the reference and the API
request id, and a structured log line.

## Basket mapping

The API enforces two identities to the halala:

```
item.totalAmount == quantity × unitPrice − item.discountAmount
totalAmount      == Σ item.totalAmount + taxAmount + shippingAmount − discountAmount
```

`OrderMapper` keeps both exact whatever WooCommerce rounded:

- Items carry tax-exclusive, pre-coupon prices. `unitPrice` is the line subtotal ÷ quantity,
  rounded **up** to the halala; the rounding residual goes into the item's `discountAmount`, so
  `3 × 33.34 − 0.02 = 100.00`.
- The order-level `discountAmount` is the coupon discount (Σ line subtotal − line total) plus any
  negative fee. Positive fees become digital items.
- `taxAmount` is derived as `total − Σ items − shipping + discount`, so the request always
  reconciles with what the shopper pays. It equals WooCommerce's total tax except for its own
  halala rounding. A negative result means the order cannot be expressed and the payment is
  refused before anything is sent.
- The SDK validates the request client-side and names the failing field; the plugin writes those
  field names (never values) to a private note.

Consumer: billing name, phone (Saudi mobiles normalised to `+9665…`), email when present.
Shipping address: the shipping address when the order has one, else billing. `riskAssessment`
carries only `orderIsDigital`, `isExistingCustomer` and `totalOrderCount`.

## Order reference strategy

`orderReferenceId` is the WooCommerce order number on the first attempt and `number-2`,
`number-3`, … on each later attempt (`_qasimha_attempt`). A declined or expired Qasimha order
keeps its reference, so a shopper who comes back to retry never hits
`DUPLICATE_ORDER_REFERENCE`; when the API does answer 409 (for example two stores sharing one
sandbox account), the plugin redirects to the existing checkout if the API returns its URL. The
exact reference sent is stored in `_qasimha_order_reference` and is what the return route and the
webhook compare.

## Widget

`assets/js/qasimha-widget.js` is the `@qasimha/widget` bundle, shipped inside the plugin because
WordPress.org does not allow remote scripts. It is enqueued on product, cart and checkout pages
with

```js
window.qasimhaWidgetConfig = { publicKey: "pk_…", lang: "ar" | "en", country: "SA" };
```

The amount attribute is the displayed price (`wc_get_price_to_display()` on products, the cart
total on the cart page). The widget fetches the plans from the API and renders the riyal symbol to
the left of every number; the plugin never computes an instalment and never prints an amount with
currency text. To refresh the widget bundle: `npm run build` in `../../widget` and copy
`dist/qasimha-widget.js`.

## Blocks checkout

`Blocks` extends `AbstractPaymentMethodType`; `assets/js/blocks/qasimha-blocks.js` registers the
method with `wc.wcBlocksRegistry.registerPaymentMethod` (plain JavaScript, no build step), renders
the title, description and the card snippet, and hides the method outside the configured amount
range.

## Security

- CSRF: WooCommerce's settings nonce and the `manage_woocommerce` capability guard the settings
  form; the Test-connection action checks its own nonce and the capability. The return route is
  a `GET` that only selects an order and asks the API; the webhook route is exempt from nonces and
  protected by the HMAC signature (constant-time compare, 5-minute tolerance, rotated secrets).
- Secrets: encrypted at rest, masked on screen, never logged; the SDK masks the key in its own
  output. The webhook secret and the API key never leave the server.
- Output is escaped, input sanitised, the one direct database query (uninstall) is prepared.
- PCI DSS: no card data touches the store; the merchant stays in SAQ-A scope.
- Hostnames: none in the plugin. The SDK chooses `api.qasimha.com` or
  `api-uat.qasimha.com` from the key prefix. The `qasimha_client_options` filter can pass
  `baseUrl`, `timeout` and `maxRetries` for a developer pointing at a local API.

Report vulnerabilities privately to Qasimha Integration Support (customercare@qasimha.com, see `../../SECURITY.md`); do
not open a public issue.

## Logging

`wc_get_logger()` with source `qasimha`. Fields are order ids, Qasimha order ids, references,
statuses, error codes and request ids. The SDK's own callback logs method, path, status, duration,
attempt and code. Debug off: errors and warnings only.

## Development

PHP and Composer are not required locally; run them in Docker from `plugins/woocommerce`. The
mount is the repository root so the SDK path repository (`../../sdks/php`) resolves.

```sh
docker run --rm -v "$PWD/../..":/work -w /work/plugins/woocommerce composer:2 composer install
docker run --rm -v "$PWD/../..":/work -w /work/plugins/woocommerce composer:2 composer test   # PHPUnit 10
docker run --rm -v "$PWD/../..":/work -w /work/plugins/woocommerce composer:2 composer cs     # PHPCS: WordPress-Extra + WooCommerce-Core
```

Tests stub WordPress and WooCommerce with hand-written classes and functions
(`tests/stubs/`), script the SDK's transport (`tests/Support/FakeTransport.php`), and cover the
order → request mapping, the status rule, the return and webhook routes (with the shared
`contract/fixtures/webhook-signature.json` vectors), duplicate and declined sessions, the secret
store, fulfilment idempotency, refunds, settings and the widget.

`dev/docker-compose.yml` starts a disposable WordPress + MySQL store at `http://localhost:8080`
(admin / admin; set `QASIMHA_DEV_PORT` for another port). `dev/install.sh` installs WooCommerce
and the plugin zip from `build/qasimha-payment-gateway-<version>.zip` through WP-CLI and confirms
the gateway is registered, so copy the zip from [Install](#install) there first:

```sh
mkdir -p build && cp "$STAGE/qasimha-payment-gateway.zip" build/qasimha-payment-gateway-0.1.0.zip
dev/install.sh
docker compose -f dev/docker-compose.yml down -v
```

## License

WordPress.org requires plugins to be GPL-compatible, so **this plugin** is released under
GPL-2.0-or-later (`LICENSE`). That choice is specific to the plugin; the SDKs and the widget keep
their own MIT license, and a copy of the MIT-licensed SDK inside `vendor/` is GPL-compatible.
