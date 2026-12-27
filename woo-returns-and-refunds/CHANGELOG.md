# Changelog

All notable changes to **Returns & Refunds for WooCommerce** are documented
here. Versions follow [semantic versioning](https://semver.org/): `x.x.1` for
minor changes and bug fixes, `x.1.x` for new features, `1.x.x` for breaking
changes.

## [1.1.2] — 2026-12-12

### Changed
- README rewritten as a capability-focused description: leads with what the
  plugin can do (refund destinations and their use cases, per-item control and
  guard rails, customer email, defaults, integrator hooks, licensing in plain
  terms). Installation and configuration kept as concise sections.

## [1.1.1] — 2026-12-12

### Changed
- README rewritten as a standalone landing page with complete installation and
  configuration instructions.
- INSTRUCTIONS.md: license key added to requirements, license-key step added
  to installation, two new troubleshooting rows ("This site is not licensed",
  "Activation limit reached").

## [1.1.0] — 2026-12-12

### Added
- **License validation** against the Mottershead IT license store
  (`https://mottershead.it/wp-json/wclm/v1/validate`, WooCommerce License
  Manager). Enter a key under *WooCommerce → Settings → Returns & Refunds →
  License*; saving activates it for the site.
  - `domain` sent only on deliberate activation (presence registers an
    activation slot); omitted entirely on re-checks.
  - 24-hour result cache; daily cron re-check queued from `admin_init` and
    `wp`, re-queued inside the callback, cleared on deactivation.
  - 7-day grace window from the last successful check, earned only by
    transport failures; definite denials (revoked, expired, activation limit)
    stop refunds immediately.
  - Unrecognised failure codes collapsed to `not_found`; keys only ever
    displayed masked.
- **Refund gates**: `Admin::handle_request()` and `Refunder::process()` refuse
  when unlicensed, after their own nonce and capability checks. Settings screen
  stays reachable when unlicensed so the key can always be replaced.
- `LICENSING.md` added; `test_license.php` with 37 standalone checks.

### Changed
- Plugin author changed to **Mottershead IT Services** (Author URI
  `https://mottershead.it`).

## [1.0.3] — 2026-12-12

### Fixed
- Missing **Returns & Refunds** settings tab on some installs. Settings now
  register on `plugins_loaded` (previously too early on some load orders),
  plus a standalone **WooCommerce → Returns & Refunds** fallback page and a
  "Returns & Refunds settings" link on the Plugins screen, so the settings are
  always reachable.

## [1.0.2] — 2026-12-12

### Fixed
- Returns & Refunds panel missing on **High-Performance Order Storage (HPOS)**
  order screens. The panel is now registered on both the classic post-based
  order screen and the HPOS screen (`admin.php?page=wc-orders`).

## [1.0.1] — 2026-12-12

### Added
- `INSTRUCTIONS.md`: step-by-step guide covering installation, settings, the
  refund workflow, email customisation, developer filters/actions, and
  troubleshooting. Linked from the README.

## [1.0.0] — 2026-12-12

### Added
- Initial release.
- Per-order **Returns & Refunds panel** on the WooCommerce order admin screen
  showing the remaining refundable amount.
- Refund destinations: **gift card / store credit** (via the Gift Card & Store
  Credit plugin, with a `refunded` ledger entry tied to the order), **original
  payment method** (standard gateway refund), or a **split** of the two.
- Per-line-item refunds with automatic amount calculation, optional reason,
  and a restock checkbox.
- Settings under *WooCommerce → Settings → Returns & Refunds*: destination
  toggles, default destination, minimum store credit refund, custom refund
  note, customer notification for credit refunds.
- Customer email when a refund is issued as store credit (theme-overridable
  template).
- Developer hooks: `wrr_refund_allowed_gateways`, `wrr_giftcard_refund_args`,
  `wrr_credit_refund_email_message` filters; `wrr_refund_processed` action.

[1.1.2]: https://github.com/chrism2015a/woo-returns-and-refunds/compare/v1.1.1...v1.1.2
[1.1.1]: https://github.com/chrism2015a/woo-returns-and-refunds/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/chrism2015a/woo-returns-and-refunds/compare/v1.0.3...v1.1.0
[1.0.3]: https://github.com/chrism2015a/woo-returns-and-refunds/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/chrism2015a/woo-returns-and-refunds/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/chrism2015a/woo-returns-and-refunds/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/chrism2015a/woo-returns-and-refunds/releases/tag/v1.0.0