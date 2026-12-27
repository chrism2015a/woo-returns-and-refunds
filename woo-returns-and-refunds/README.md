# Returns & Refunds for WooCommerce

**By [Mottershead IT Services](https://mottershead.it)**

WooCommerce refunds normally go back through the payment gateway and nothing
else. This plugin adds a **Returns & Refunds panel** to the order screen so you
can decide *where* the money goes: straight back to the customer's card, onto
their **store credit / gift card balance**, or split between the two — from
inside the order you're already looking at, without touching WooCommerce's
native refund screen.

---

## What it does

### Refund anywhere, not just back to the gateway

WooCommerce's built-in refund pushes money back through the original payment
method — or, if the gateway can't, forces you to handle it manually. This
plugin gives you three destinations on every order:

- **Store credit / gift card balance** — the refund is added instantly to the
  customer's balance through the *Gift Card & Store Credit* plugin, with a
  `refunded` ledger entry tied to the order so the money trail is visible in
  the gift card ledger screen. Great for customers who will shop again, and
  for gateways that don't support refunds (cash on delivery, bank transfer,
  cheques).
- **Original payment method** — a standard WooCommerce gateway refund back to
  the customer's card or account (Stripe, PayPal, etc.), with the usual
  per-item and per-amount control.
- **Split** — part of the refund to store credit, the rest back through the
  gateway. Useful when a customer wants most of the value as credit but a
  small amount returned to their card.

### Full control over what's refunded

- **Whole orders or single line items** — tick the items to refund and the
  amount updates automatically; you can also just type an amount.
- **Remaining refundable amount** is always shown, and the plugin refuses
  over-refunds (amount or quantity) so staff can't make mistakes.
- **Reason field** and an order note that summarises exactly how the refund
  was split between credit and gateway.
- **Restock checkbox** — return refunded quantities to stock in one click.
- Works on **both order screen layouts**: the classic post-based screen and
  High-Performance Order Storage (HPOS).

### Keeps the customer in the loop

- Optional **email to the customer** when a refund is issued as store credit,
  showing the new balance — no more "where did my refund go?" tickets. The
  email template can be overridden by your theme without editing the plugin.

### Sensible defaults and guard rails

- Enable or disable each destination, set a **default pre-selected option**,
  a **minimum store credit refund**, and a **custom note** added to every
  refund — all from *WooCommerce → Settings → Returns & Refunds*.
- The gift card option hides itself automatically when the Gift Card & Store
  Credit plugin isn't active, so there are no broken choices on the order
  screen.
- Panels are hidden on fully refunded, cancelled, pending and failed orders,
  with a short notice explaining why.
- Permissions follow WooCommerce: only staff who can edit orders see and use
  the panel.

### Built for integrators

- **Filters** to block specific gateways from original-payment refunds,
  modify the ledger args sent to the gift card plugin, or replace the customer
  email body.
- **`wrr_refund_processed` action** with the full refund result (refund id,
  totals, split, restock flag) for wiring into analytics, accounting or
  fulfilment systems.
- **Programmatic credit refunds** via `\WRR\Refunder::credit_customer()` —
  the same code path the panel uses.

### Licensed, not locked in

- The plugin checks a **license key** against the Mottershead IT license
  store (`mottershead.it`) so refunds only run on licensed sites. The check
  is cached for 24 hours, re-checked daily by cron, and tolerates store
  outages with a 7-day grace window — a revoked or expired key stops refunds
  immediately, but a temporary outage never breaks a working site.
- The settings screen and key form stay reachable even when unlicensed, so a
  key can always be replaced without database access. Keys are only ever
  shown masked.

---

## Requirements

| Requirement | Version |
|---|---|
| WordPress | 6.4+ |
| WooCommerce | 7.0+ (HPOS compatible) |
| PHP | 7.4+ |
| License key | From Mottershead IT Services |
| Gift Card & Store Credit for WooCommerce *(optional)* | 1.3.0+ — only needed for store-credit refunds |

## Installation

1. Download the latest `woo-returns-and-refunds-x.x.x.zip` from the
   [releases page](https://github.com/chrism2015a/woo-returns-and-refunds/releases).
2. In wp-admin go to **Plugins → Add New → Upload Plugin**, choose the ZIP,
   click **Install Now**, then **Activate**.
3. (Optional) Install and activate **Gift Card & Store Credit for WooCommerce**
   1.3.0+ for store-credit refunds.
4. Enter your license key under **WooCommerce → Settings → Returns & Refunds →
   License** and click **Save changes** — this activates it for the site.

The plugin will not activate without WooCommerce. Until a valid license key is
entered, refund submissions are refused with a "not licensed" notice.

## Configuration

The settings screen is reachable three equivalent ways: the **Returns &
Refunds** tab under *WooCommerce → Settings*, the **"Returns & Refunds
settings"** link on the Plugins screen, or the **WooCommerce → Returns &
Refunds** fallback menu page.

| Setting | Default | What it does |
|---|---|---|
| **Gift card / store credit** | on | Enable/disable refunding to the customer's store credit balance. |
| **Original payment method** | on | Enable/disable refunding back through the order's payment gateway. |
| **Default destination** | gift card | Which option is pre-selected in the refund panel. |
| **Minimum store credit refund** | 0 | Smallest amount allowed to store credit. `0` = no minimum. |
| **Refund line note** | *(empty)* | Optional note added to the order when a refund is processed. |
| **Notify customer of credit refunds** | on | Email the customer when money is refunded to store credit. |
| **License** | *(empty)* | Your license key for this site. |

Licensing details (daily re-check, grace window, moving a key between sites)
are covered in [LICENSING.md](LICENSING.md).

## Documentation

- [ABOUT.md](ABOUT.md) — what the plugin is, who makes it, and a capability
  summary.
- [INSTRUCTIONS.md](INSTRUCTIONS.md) — step-by-step usage guide, troubleshooting
  ("I don't see the panel", licensing errors), email customisation and the
  full developer hook reference.
- [CHANGELOG.md](CHANGELOG.md) — release history.
- [LICENSING.md](LICENSING.md) — how the license check works and how to reuse
  the pattern in other plugins.

## Uninstall

Deactivate and delete the plugin from **Plugins**. Store credit already issued
remains on customer accounts (it belongs to the gift card plugin's data). The
license cron event is cleared on deactivation.

## License

GPL-2.0-or-later. Plugin code by Mottershead IT Services.
