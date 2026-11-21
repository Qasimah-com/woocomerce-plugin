=== Qasimha Payment Gateway ===
Contributors: qasimha
Tags: payments, instalments, bnpl, woocommerce, checkout
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept Qasimha — pay in instalments — on your WooCommerce store.

== Description ==

Qasimha lets your shoppers split a purchase into interest-free, Sharia-compliant monthly instalments while you are paid in full. This plugin adds "Qasimha — pay in instalments" as a WooCommerce payment method:

* The shopper picks Qasimha at checkout and completes the payment on the Qasimha hosted checkout. No card data touches your store.
* The order is marked paid only after the plugin has confirmed the payment with the Qasimha API — never on the strength of a redirect alone.
* Signed webhooks keep the order in step with Qasimha (confirmation, refunds, voids), with replay protection.
* Marking an order *Completed* reports fulfilment; refunds from the order screen are sent to Qasimha; cancelling an unpaid order closes the open checkout.
* An instalment widget shows the plan under the price on product pages and under the cart total, in Arabic or English, following the store language.
* Works with the classic checkout and the cart/checkout blocks, and with High-Performance Order Storage.
* Secret keys are stored encrypted and shown masked; nothing sensitive is written to the logs.

The store currency must be Saudi riyal (SAR).

== Installation ==

The plugin is not yet listed in the WordPress.org directory. Build the plugin zip as described in README.md ("Install"), then:

1. Upload the zip through *Plugins → Add New Plugin → Upload Plugin*, or unzip it into `wp-content/plugins/`.
2. Activate *Qasimha Payment Gateway*. WooCommerce 8.0 or newer must be active.
3. Go to *WooCommerce → Settings → Payments → Qasimha*.
4. Choose the environment (Sandbox for testing, Production for live orders) and enter the matching secret key and the publishable key from your Qasimha Merchant Portal (*Settings → API Keys*).
5. In the Merchant Portal (*Settings → Webhooks*) register the webhook URL shown under the webhook secret field, and paste the signing secret into the webhook secret field.
6. Save, press *Test connection*, then enable the method.

== Frequently Asked Questions ==

= Where do I get my keys? =

From the Qasimha Merchant Portal of each environment: *Settings → API Keys* for the secret and publishable keys, *Settings → Webhooks* for the webhook secret. Sandbox keys start with `sk_test_` / `pk_test_`, production keys with `sk_live_` / `pk_live_`.

= The method does not show at checkout =

Check that it is enabled, that a secret key is saved for the selected environment, that the store currency is SAR, that the order total is inside the minimum/maximum you configured, and that your store is served over HTTPS.

= What does the shopper see when Qasimha declines? =

One neutral line, the same for every decline. The reason is never shown; the order note records the Qasimha order id and request id for your records.

= Does the plugin handle card data? =

No. Payment happens on the Qasimha hosted checkout. Your store stays in PCI DSS SAQ-A scope.

= Can I test without real orders? =

Yes. Select the Sandbox environment with `sk_test_` / `pk_test_` keys. Sandbox orders are not real.

= How do I go live? =

Create `sk_live_` / `pk_live_` keys in the production Merchant Portal, enter them, register the webhook URL there and paste its secret, set the environment to Production, save and press *Test connection*.

== Third-party services ==

This plugin connects to the Qasimha merchant API to create checkout sessions, read the order status, report fulfilment, send refunds and cancel open checkouts. Production requests go to api.qasimha.com and sandbox requests to api-uat.qasimha.com; the host is chosen from the key prefix.

When a shopper chooses Qasimha, the plugin sends the order lines (name, SKU, quantity, prices), the totals, the billing name, phone number and email, and the shipping address, together with the return URLs of your store. The instalment widget sends the displayed amount and your publishable key from the shopper's browser to fetch the available plans.

Qasimha's terms of service and privacy policy apply to this data; both are available from the Qasimha Merchant Portal.

== Changelog ==

= 0.1.0 =
* First release: gateway, return route, webhooks, fulfilment, refunds, cancellation, blocks support, instalment widget, Arabic translation.

== Upgrade Notice ==

= 0.1.0 =
First release.
