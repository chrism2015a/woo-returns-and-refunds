# Returns & Refunds for WooCommerce

Process refunds from the order screen with a choice of destination: **store
credit / gift card balance** (via the *Gift Card & Store Credit* plugin) or the
**original payment method**.

## Requirements

- WordPress 6.4+
- WooCommerce 7.0+
- PHP 7.4+
- A license key from Mottershead IT Services (validated against
  `mottershead.it`; see *Licensing* below).
- Optional: [Gift Card & Store Credit for WooCommerce](https://github.com/chrism2015a/woo-gift-card-credit) 1.3.0+ for the "gift card / store credit" refund option.

## Features

- Per-order refund panel on the WooCommerce order admin screen — works with
  both the classic order screen and High-Performance Order Storage (HPOS).
- Refund destination options:
  - **Original payment method** – standard WooCommerce gateway refund.
  - **Gift card / store credit** – adds the refund amount to the customer's
    store credit balance through the Gift Card & Store Credit plugin, with a
    ledger entry referencing the order.
  - **Split** – part to gift card balance, part back to the payment method.
- Per-line-item refund with destination choice.
- Optional "restock items" checkbox.
- Settings page under *WooCommerce → Settings → Returns & Refunds* (with a
  standalone *WooCommerce → Returns & Refunds* fallback page and a Plugins
  action link, so it is always reachable):
  - Enable/disable each refund destination.
  - Default refund destination.
  - Minimum gift-card refund amount.
  - Custom note appended to refund line items.
- Email notification to the customer when a refund is issued as store credit.
- License validation against the Mottershead IT license store
  (`mottershead.it`), with 24h caching, daily cron re-check, a 7-day grace
  window for store outages, and refund processing gated on a valid license.
  The settings screen stays reachable when unlicensed so the key can always be
  replaced. See `LICENSING.md`.
- Filters for developers:
  - `wrr_refund_allowed_gateways` – gateways eligible for original-payment refunds.
  - `wrr_giftcard_refund_args` – extra args passed to the gift card credit ledger.

## Gift card integration

When the Gift Card & Store Credit plugin is active, refunding to "gift card /
store credit" calls `\GCC\Credit::add()` which updates the customer balance and
records a `refunded` ledger entry tied to the order id, so the refund is visible
in the gift card ledger screen. If that plugin is not active, the option is
hidden automatically.

## Installation

1. Upload the `woo-returns-and-refunds` folder to `/wp-content/plugins/`.
2. Activate through the *Plugins* screen.
3. Configure under *WooCommerce → Settings → Returns & Refunds* (or the
   *Returns & Refunds settings* link on the Plugins screen).

## Instructions

Full step-by-step usage guide: see [INSTRUCTIONS.md](INSTRUCTIONS.md).

## License

GPL-2.0-or-later
