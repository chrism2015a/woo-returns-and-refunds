# Returns & Refunds for WooCommerce — Instructions

A step-by-step guide to installing, configuring, and using the plugin.

---

## 1. Requirements

| Requirement | Version |
|---|---|
| WordPress | 6.4 or newer |
| WooCommerce | 7.0 or newer |
| PHP | 7.4 or newer |
| License key from Mottershead IT Services | — |
| Gift Card & Store Credit for WooCommerce (optional) | 1.3.0 or newer |

The **Gift Card & Store Credit** plugin (`woo-gift-card-credit`) is optional but
required if you want to refund customers to **gift card / store credit**. Without
it, only refunds to the original payment method are available.

---

## 2. Installation

1. Download `woo-returns-and-refunds.zip` from the
   [releases page](https://github.com/chrism2015a/woo-returns-and-refunds/releases).
2. In wp-admin go to **Plugins → Add New → Upload Plugin**.
3. Choose the ZIP file and click **Install Now**, then **Activate**.
   - Alternatively upload the `woo-returns-and-refunds` folder to
     `/wp-content/plugins/` and activate it from the **Plugins** screen.
4. If you need gift card refunds, make sure **Gift Card & Store Credit for
   WooCommerce** is also installed and active.
5. Enter your license key: **WooCommerce → Settings → Returns & Refunds →
   License**, paste the key, click **Save changes** (see section 3a).

> The plugin will not activate without WooCommerce. If you see an activation
> error, install WooCommerce first.

---

## 3. Settings

Go to **WooCommerce → Settings → Returns & Refunds**.

Three ways to reach the same screen (all equivalent):

1. **WooCommerce → Settings**, then click the **Returns & Refunds** tab
   (alongside General, Products, Shipping, …).
2. **Plugins → "Returns & Refunds for WooCommerce" → "Returns & Refunds
   settings"** link.
3. **WooCommerce → Returns & Refunds** in the wp-admin menu — this appears
   only if the Settings tab is missing (it is a built-in fallback page).

| Setting | What it does |
|---|---|
| **Gift card / store credit** | Enables (or disables) refunding to the customer's store credit balance. Greyed out if the gift card plugin is not active. |
| **Original payment method** | Enables (or disables) refunding back through the gateway used on the order. |
| **Default destination** | Which option is pre-selected in the refund panel on the order screen. |
| **Minimum store credit refund** | Smallest amount allowed to be refunded to store credit. Set `0` for no minimum. |
| **Refund line note** | Optional text appended to the order note when a refund is processed. |
| **Notify customer of credit refunds** | Sends the customer an email whenever money is refunded to store credit. |
| **License** | The license key for this site (see section 3a below). |

Click **Save changes** when done.

---

## 3a. Licensing

The plugin checks its license against the Mottershead IT license store
(`mottershead.it`). Refunds are only processed while the site holds a valid
license.

1. Obtain a license key for your site from Mottershead IT Services.
2. Paste it into **License** on the settings screen and click **Save changes**.
   Saving the key activates it for this site (one activation per site license).
3. The key is re-checked automatically once a day. If the license store is
   unreachable, the plugin keeps working for a 7-day grace window measured from
   the last successful check.
4. To remove the license from a site, tick **Deactivate this license on this
   site** and save.

Until a valid key is entered (or the grace window applies), the refund panel
shows a "not licensed" warning and refund submissions are refused. The settings
screen itself stays available so the key can always be replaced.

See `LICENSING.md` for how the check works and how to reuse the pattern in
other plugins.

---

## 4. Processing a refund

1. Open the order: **WooCommerce → Orders**, then click an order to open it.
2. Find the **Returns & Refunds** panel (right-hand side on the classic order
   screen). It shows the **remaining refundable amount**.
3. Choose the **Refund to** option:
   - **Gift card / store credit** — the amount is added to the customer's
     balance. It appears in their store credit and in the gift card plugin's
     ledger (type "refunded", linked to the order).
   - **Original payment method** — the amount goes back through the payment
     gateway used on the order (Stripe, PayPal, etc.).
   - **Split between the two** — enter the total in *Amount* and the portion
     for the gift card in the *"…of which to gift card"* field. The rest goes
     back to the payment method.
4. (Optional) Enter quantities next to specific line items to refund only
   part of the order. The Amount field updates automatically to match.
5. (Optional) Add a **Reason**.
6. (Optional) Tick **Restock refunded items** to return quantities to stock.
7. Click **Process refund**.

### What happens after

- A WooCommerce refund record is created (visible under the order's *Refunds*
  tab) and an order note summarises the split between store credit and payment.
- Store credit refunds update the customer's balance immediately.
- If enabled, the customer receives a "refund to store credit" email showing
  their new balance.

### Notes and limits

- You cannot refund more than the order total minus what was already refunded.
- You cannot refund more units of an item than were purchased (minus any
  already refunded).
- The **Original payment method** option only appears when the order's gateway
  supports refunds. Cash delivery / check orders can still be refunded to
  store credit.
- Split refunds only send the payment-method portion back through the gateway;
  the credit portion never touches it.
- Fully refunded, cancelled, pending or failed orders show no refund panel.

### I don't see the Returns & Refunds panel

The panel appears on **both** order screen layouts: the classic post-based
screen (`post.php?post=…`) and the High-Performance Order Storage (HPOS)
screen (`admin.php?page=wc-orders`). If it is missing, check the following
in order:

1. **Plugin active?** WooCommerce → Plugins — "Returns & Refunds for
   WooCommerce" must be active. If it shows "Deactivated due to plugin
   errors", check **Tools → Site Health** for the fatal error message.
2. **Update to 1.0.3 or newer.** Version 1.0.1 only registered the panel on
   the classic order screen, so it was invisible when HPOS ("High-Performance
   order storage" under WooCommerce → Settings → Advanced) was enabled.
   If the **Returns & Refunds** *tab* is missing from WooCommerce → Settings
   (a problem 1.0.2 could not fully fix on some installs), update to 1.0.3 —
   or use **Plugins → Returns & Refunds settings** / **WooCommerce → Returns
   & Refunds** in the meantime.
3. **Screen Options.** Click the **Screen Options** tab at the top right of
   the order screen and make sure **Returns & Refunds** is ticked.
4. **Settings.** Under WooCommerce → Settings → Returns & Refunds (or
   WooCommerce → Returns & Refunds), at least
   one destination must be enabled. The whole panel is hidden when *both*
   "Gift card / store credit" and "Original payment method" are disabled —
   and the gift card option is disabled automatically while the Gift Card &
   Store Credit plugin is inactive.
5. **Permissions.** You need the capability to edit orders
   (`manage_woocommerce`).
6. **Order status.** Panels are hidden for fully refunded, cancelled,
   pending, failed and trashed orders — but the plugin then shows a short
   notice instead of the form, so an empty panel area usually means the
   points above rather than the status.

If it still does not appear, deactivate and reactivate the plugin (this
re-runs its hooks), then hard-refresh the order screen (Ctrl/Cmd+Shift+R).

---

## 5. Customising the customer email

The store credit refund email template lives at:

```
templates/emails/customer-credit-refund.php
```

To customise it without editing the plugin, copy it to your theme:

```
your-theme/woo-returns-and-refunds/emails/customer-credit-refund.php
```

WooCommerce template overrides apply automatically.

---

## 6. For developers

### Filters

| Filter | Purpose |
|---|---|
| `wrr_refund_allowed_gateways` | Return `false` to block original-payment refunds for a specific gateway. Args: `$allowed (bool)`, `$gateway`, `$order`. |
| `wrr_giftcard_refund_args` | Modify the ledger args passed to `\GCC\Credit::add()` for credit refunds. Args: `$args (array)`, `$order`. |
| `wrr_credit_refund_email_message` | Replace the customer email body. Args: `$message (string)`, `$order`, `$amount`. |

### Actions

| Action | Fires |
|---|---|
| `wrr_refund_processed` | After a refund completes. Args: `$result (array with refund_id, total, credit, gateway, restock)`, `$order`. |

### Programmatic refunds

Credit a customer directly (used internally by the plugin):

```php
\WRR\Refunder::credit_customer( $order, 25.00, 'Damaged item' );
```

### Settings storage

Settings live in the `wrr_settings` WordPress option. Access them with:

```php
$settings = \WRR\Settings::all();      // all settings
$min      = \WRR\Settings::get( 'min_giftcard_amount' );
```

---

## 7. Troubleshooting

| Problem | Fix |
|---|---|
| "Gift card / store credit" option missing on the order screen | Activate the Gift Card & Store Credit plugin, and check the destination is enabled in WooCommerce → Settings → Returns & Refunds. |
| "Original payment method" option missing | The order's gateway doesn't support refunds (e.g. cash on delivery), or the destination is disabled in settings. |
| "Refund amount exceeds the remaining refundable amount" | The order was already partially refunded. Check the *Refunds* tab on the order. |
| Customer email not arriving | Check the notification setting is on, and that the order has a billing email. Also check your site's deliverability / SMTP setup. |
| Panel not showing at all | Make sure the order is paid (not pending/cancelled/failed/refunded) and not fully refunded. |
| "This site is not licensed" when processing a refund | Enter a valid license key under WooCommerce → Settings → Returns & Refunds → License and save. If the store was just unreachable, wait for the 7-day grace window to apply or check `mottershead.it` is reachable from the site. |
| "Activation limit reached" | The license's activation slots are used up. Deactivate it on an old site (License → Deactivate this license on this site) or contact Mottershead IT Services for more slots. |

---

## 8. Uninstall

Deactivate and delete the plugin from **Plugins**. Settings are stored in the
`wrr_settings` option and are removed automatically on deletion only if you
also remove them; store credit already issued to customers remains on their
accounts (it is part of the gift card plugin's data).