# Returns & Refunds for WooCommerce

**By [Mottershead IT Services](https://mottershead.it)**

Process refunds straight from the WooCommerce order screen with a choice of
destination: the customer's **store credit / gift card balance**, back to the
**original payment method**, or a **split** of the two. Works with both the
classic order screen and High-Performance Order Storage (HPOS).

---

## Features

- **Per-order refund panel** on the WooCommerce order admin screen, showing the
  remaining refundable amount.
- **Refund destinations**
  - *Gift card / store credit* — adds the amount to the customer's balance via
    the Gift Card & Store Credit plugin, with a `refunded` ledger entry tied to
    the order.
  - *Original payment method* — standard WooCommerce gateway refund
    (Stripe, PayPal, etc.).
  - *Split between the two* — part to store credit, part back through the
    gateway.
- **Per-line-item refunds** with automatic amount calculation, optional reason,
  and a "restock items" checkbox.
- **Customer email** when a refund is issued as store credit, showing the new
  balance (template overridable by your theme).
- **License validation** against the Mottershead IT license store
  (`mottershead.it`) — see [Licensing](#licensing) below.
- **Developer hooks** — filters and an action for gateway control, ledger
  args, email body, and post-refund integrations.

## Requirements

| Requirement | Version |
|---|---|
| WordPress | 6.4+ |
| WooCommerce | 7.0+ (HPOS compatible) |
| PHP | 7.4+ |
| License key | From Mottershead IT Services |
| Gift Card & Store Credit for WooCommerce *(optional)* | 1.3.0+ — only needed for store-credit refunds |

---

## Installation

### 1. Download

Grab the latest `woo-returns-and-refunds-x.x.x.zip` from the
[releases page](https://github.com/chrism2015a/woo-returns-and-refunds/releases).

### 2. Install

In wp-admin go to **Plugins → Add New → Upload Plugin**, choose the ZIP, click
**Install Now**, then **Activate**.

> Alternatively, upload the extracted `woo-returns-and-refunds` folder to
> `/wp-content/plugins/` via SFTP and activate it from the **Plugins** screen.

The plugin will not activate without WooCommerce — install and activate
WooCommerce first if you see an activation error.

### 3. (Optional) Gift card refunds

Install and activate **Gift Card & Store Credit for WooCommerce** 1.3.0+ if
you want to refund customers to store credit. Without it, only original-payment
refunds are available; the gift card option hides itself automatically.

### 4. Enter your license key

Go to **WooCommerce → Settings → Returns & Refunds** (see
[reaching the settings screen](#reaching-the-settings-screen)), paste your
license key into the **License** field and click **Save changes**. Saving
activates the key for this site.

Until a valid key is entered, refund submissions are refused with a "not
licensed" notice. The settings screen always stays reachable, so the key can be
replaced at any time.

---

## Configuration

### Reaching the settings screen

Any of these three routes opens the same screen:

1. **WooCommerce → Settings → Returns & Refunds** tab.
2. **Plugins → "Returns & Refunds for WooCommerce" → "Returns & Refunds
   settings"** action link.
3. **WooCommerce → Returns & Refunds** in the admin menu (built-in fallback
   page, shown only when the Settings tab is missing).

### Settings reference

| Setting | Default | What it does |
|---|---|---|
| **Gift card / store credit** | on | Enable/disable refunding to the customer's store credit balance. Greyed out when the gift card plugin is inactive. |
| **Original payment method** | on | Enable/disable refunding back through the order's payment gateway. |
| **Default destination** | gift card | Which option is pre-selected in the refund panel. |
| **Minimum store credit refund** | 0 | Smallest amount allowed to store credit. `0` = no minimum. |
| **Refund line note** | *(empty)* | Optional note added to the order when a refund is processed. |
| **Notify customer of credit refunds** | on | Email the customer when money is refunded to store credit. |
| **License** | *(empty)* | Your license key for this site (see [Licensing](#licensing)). |

### Licensing

- The plugin validates your key against the Mottershead IT license store at
  `mottershead.it` (WooCommerce License Manager).
- The key is re-checked automatically **once a day** (WordPress cron), so a
  revocation is noticed even on quiet sites.
- If the license store is unreachable, the plugin keeps working for a **7-day
  grace window** measured from the last successful check. A definite denial
  (revoked, expired, activation limit) stops refunds immediately.
- To move a license to another site, tick **Deactivate this license on this
  site** and save, then activate it on the new site.
- Keys are never displayed in full — only a masked form (`WLM-…-EFGH`).

See [LICENSING.md](LICENSING.md) for how the check works and how to reuse the
pattern in other plugins.

---

## Using the plugin

1. Open the order: **WooCommerce → Orders**, click an order.
2. Find the **Returns & Refunds** panel and choose the **Refund to** option.
3. Enter the amount (and, for splits, the store-credit portion), optionally
   tick specific line items, add a reason, and tick **Restock refunded items**
   if desired.
4. Click **Process refund**.

A WooCommerce refund record is created, an order note summarises the split,
store credit updates immediately, and (if enabled) the customer is emailed.

**Limits:** you cannot refund more than the remaining refundable amount or more
units than were purchased; fully refunded, cancelled, pending and failed orders
show no panel. The original-payment option only appears when the order's
gateway supports refunds.

Full step-by-step guide, troubleshooting and developer hooks:
[INSTRUCTIONS.md](INSTRUCTIONS.md).

---

## Uninstall

Deactivate and delete the plugin from **Plugins**. Store credit already issued
remains on customer accounts (it belongs to the gift card plugin's data). The
license cron event is cleared on deactivation.

## License

GPL-2.0-or-later. Plugin code by Mottershead IT Services.
