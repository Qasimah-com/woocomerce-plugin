# Changelog

All notable changes to the Qasimha WooCommerce plugin are documented here. The format follows
Keep a Changelog; the project uses semantic versioning.

## [Unreleased]

## [0.1.0] - 2026-09-25

### Added

- `WC_Payment_Gateway` "Qasimha — pay in instalments" with sandbox/production environments,
  encrypted secret keys, publishable key, webhook secret, per-language title and description,
  amount range, widget switches, debug log and a Test-connection button.
- Checkout session creation from the WooCommerce order with both basket identities kept to the
  halala; per-attempt order reference suffix; redirect to the existing checkout on a duplicate
  reference; one neutral line on a decline.
- Return route (`wc-api=qasimha_return`) that reads the order back from the API and marks it paid
  only on `Confirmed` with a matching reference and total.
- Webhook route (`wc-api=qasimha_webhook`) with signature verification for both header formats,
  event-id de-duplication, order re-read, refund notes, void/expiry cancellation.
- Fulfilment on order completion (idempotent), refunds from the order screen with the API message
  shown verbatim, cancellation of open checkouts.
- Cart and checkout blocks support.
- Bundled instalment widget on product, cart and checkout pages.
- Arabic translation.
