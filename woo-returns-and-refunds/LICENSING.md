# Licensing, and how to reuse this in another plugin

How the Returns & Refunds license check is built, so the same thing can be dropped into another plugin
without rediscovering the traps.

Reference implementation: `includes/class-wrr-license.php` (one file, no dependencies beyond WordPress),
wired into `woo-returns-and-refunds.php`. Tests: `test_license.php`.

---

## 1. What it does

A site owner enters a license key in the plugin's settings. The plugin asks a license store whether that key
is still good. Until it is good, the plugin's paid functionality stays off. The check is cached so it does not
hammer the store, re-checked daily by cron so a revocation is noticed, and given a grace window so an outage
does not break a working site.

---

## 2. The endpoint contract

The store is [WooCommerce License Manager](https://github.com/chrism2015a/woocommerce-license-manager).

```
GET https://mottershead.it/wp-json/wclm/v1/validate?license_key=WLM-XXXX-XXXX-XXXX-XXXX&domain=example.com
```

Response on success:

```json
{ "success": true, "data": { "status": "valid", "expires": "", "is_lifetime": true } }
```

Response on failure:

```json
{ "success": false, "code": "revoked", "message": "License revoked" }
```

Arguments, confirmed against the live route on 2026-12-25:

| Argument      | Required | Meaning                                               |
|---------------|----------|-------------------------------------------------------|
| `license_key` | yes      | The key                                               |
| `domain`      | no       | **Presence of this argument registers an activation**  |
| `product_id`  | no       | Restrict the key to one product                       |

Failure codes: `not_found`, `inactive`, `revoked`, `expired`, `activation_limit`, `product_mismatch`.

Verify the contract yourself before relying on it:

```sh
curl -s "https://mottershead.it/wp-json/wclm/v1/validate?license_key=WLM-TEST"
curl -s "https://mottershead.it/wp-json/wclm/v1" | python3 -m json.tool
```

---

## 3. The four decisions that matter

These are the parts that are easy to get wrong. Everything else is ordinary WordPress.

### a) Do not send `domain` on every request

The single most important detail. `wclm/v1/validate` **registers an activation whenever the `domain` argument
is present**, whether or not it is a new domain. Send it on every page view and a single-site license is
exhausted within a handful of visits, locking out the customer who paid you.

So the plugin sends `domain` exactly once, from the deliberate activation the site owner performs in the admin.
Every later re-check omits it.

```php
$args = array(
    'license_key' => $key,
    // Only claim a slot when the user is deliberately activating.
    'domain'      => $claim_slot ? self::site_domain() : '',
);
```

### b) Cache the result, and let the cache do the load-shedding

A fresh success needs no network call, so page views cost nothing and the store is not hit on every request:

```php
if ( ! $force && 'valid' === $s['status'] && self::cache_is_fresh( $s ) ) {
    return true;   // no network call
}
```

`CACHE_TTL` is 24 hours. The TTL and the re-check interval are separate concerns and both matter: the cache
stops *page loads* from calling home; the cron stops a *quiet site* from never being re-checked.

### c) Only a transport failure earns the grace period

This is the subtle one. It is tempting to "keep working if anything goes wrong", and it is wrong: a revoked
license — a refund, an abuse takedown — would then keep working for the whole grace window.

Branch on the error code, not on "did it fail":

```php
if ( is_wp_error( $result ) ) {
    // Only a transport problem earns the grace period. A definite "no" from the
    // store — revoked, expired, over the activation limit — is an answer, not an
    // outage, so it stops the plugin immediately.
    if ( 'error' === $result->get_error_code()
            && 'valid' === $s['status']
            && self::within_grace( $s ) ) {
        return true;
    }
    self::record_failure( $result );
    return false;
}
```

`GRACE_PERIOD` is 7 days, measured from the last **successful** check (`checked_at`), which `record_failure()`
deliberately leaves untouched — otherwise a flapping store could never exit the window.

Also: an unrecognised failure code is collapsed to `not_found` rather than trusted. Never let an unknown string
from the wire drive a decision.

### d) Gate at the endpoints, not in the UI

Hiding the shortcode is not gating. A cached page, a cached shortcode render, or a bookmarked AJAX URL will all
still serve video. Every endpoint that produces value re-checks:

```php
if ( ! License::refund_gate() ) {
    return new \WP_Error( 'wrr_not_licensed', __( 'This site is not licensed', 'woo-returns-and-refunds' ) );
}
```

In this plugin it guards `Admin::handle_request()` and `Refunder::process()` — placed *after* each
endpoint's own nonce and capability checks, so an unauthenticated caller cannot use the license state
as an oracle.

---

## 4. Two admin rules

**The admin UI and the key form must load even when unlicensed.** If gating hides the settings screen, an
expired key can never be replaced and the plugin is unrecoverable without database access.
`Settings::register()` and the settings screens stay registered unconditionally; only the *refund* side sits behind `License::refund_gate()`.

**Never echo the key back.** Mask it (`WLM-…-MNOP`). The full key lives in the option; the UI shows the masked
form, and the activation redirect strips the key from the query string so it does not land in browser history
or a `Referer` header.

---

## 5. The cron re-check

The plugin re-verifies daily so a revocation is caught even on a site with no traffic. Three things are needed,
and two of them were real bugs in the first version:

```php
// 1. Queue it from admin AND the front end. 'wp' does not fire in admin, so an
//    admin-only site would never schedule the check at all.
add_action( 'admin_init', array( License::class, 'schedule_recheck' ) );
add_action( 'wp',         array( License::class, 'schedule_recheck' ) );

// 2. Schedule on a real interval. A constant that is declared but never referenced
//    is a tell that the wiring is incomplete.
if ( ! wp_next_scheduled( 'wrr_license_recheck' ) ) {
    wp_schedule_single_event( time() + License::RECHECK_INTERVAL, 'wrr_license_recheck' );
}

// 3. Re-queue from inside the callback. wp_schedule_single_event fires ONCE. Without
//    this the license is verified exactly once and never again — the check silently
//    stops working a day after install, with no error anywhere.
public static function recheck() {
    License::is_licensed( true );
    wp_clear_scheduled_hook( 'wrr_license_recheck' );
    if ( License::has_key() ) {
        wp_schedule_single_event( time() + License::RECHECK_INTERVAL, 'wrr_license_recheck' );
    }
}
```

Pass `true` to force a real check — but note it still omits `domain`, so the cron never burns an activation slot.
Clear the event on deactivation too, alongside the plugin's other cron.

Show the owner when it last succeeded (`last_checked_at()`); a silent daily job is indistinguishable from a
broken one.

---

## 6. Porting checklist

Copy `class-wrr-license.php` and re-point it. Then:

1. **Set the plugin's identity.** `LICENSE_SERVER` (fixed — see below), `PRODUCT_ID` if the store sells several
   products, and the `wpml` slug in `check()`.
2. **Rename the option** (`License::OPTION`) so two plugins do not share one key.
3. **Move the gate** onto whatever produces your plugin's value: the shortcode, the REST routes, the cron that
   does the work, anything that sends a customer-facing message.
4. **Keep the admin reachable** when unlicensed, with a masked key field.
5. **Wire the cron** — all three points in §5.
6. **Port the tests.** `test_license.php` stubs `wp_remote_get` with a swappable response and asserts on the
   request URL as well as the outcome. The valuable cases: `domain` absent on re-check, grace on transport
   failure, **no** grace on revocation, unrecognised codes collapsed.

### Why the server is not configurable

The store URL is a constant, not a setting. A configurable URL is a way to get the setup wrong, and worse, it
lets a site point validation at a server it controls and self-approve any key. If you need a separate store for
a customer, change the constant for that build rather than adding a field.

---

## 7. What the tests cover

`test_license.php`, 86 checks:

| Section | Covers |
|---|---|
| A | A fresh install is not licensed, and makes no network call |
| B–C | Activation, and the exact request shape |
| D | A bad key is stored but never treated as valid |
| E | `domain` is sent only when claiming a slot |
| F–G | Every failure code; unrecognised codes collapsed |
| H–I | Cache reuse; no request while fresh |
| J–L | Grace on transport failure, expiry of the grace window, **no** grace on a definite denial |
| M–N | Deactivation, blank keys, no network call for empty input |
| O | The server is fixed and not this site; stale stored values ignored |
| P | The cron re-queues itself, does not burn slots, and catches a revocation |

To check a test is not vacuous, break the thing it guards and confirm it fails. Section P was written that way:
an earlier version matched a string anywhere in the file, which passed even with the re-queue deleted, because
`schedule_recheck()` contains the same string.