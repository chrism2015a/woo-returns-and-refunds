# Project Memory

## Repos & releases (user: chrism2015a on GitHub)
- Release policy: every change gets a GitHub release; bump Version in plugin header + version constant. x.x.1 = minor/bugfix, x.1.x = new feature, 1.x.x = breaking.
- `woo-returns-and-refunds` (v1.0.0, 2026-12-12): WooCommerce refunds to gift card/store credit or original payment method (or split). Integrates with `woo-gift-card-credit` via `\GCC\Credit::add()` with ledger type 'refunded'.
- `woo-gift-card-credit` (v1.3.0): store credit/gift cards for WooCommerce; API in GCC\Credit / GCC\Ledger.

## Environment quirks
- No PHP, no root/sudo, docker daemon unusable. For PHP lint: static CLI from https://dl.static-php.dev/static-php-cli/bulk/php-8.3.x-cli-linux-x86_64.tar.gz → /tmp/phpbin/php.
- No `zip` binary — use Python zipfile.
- GitHub release asset upload: POST to uploads.github.com/.../assets?name=...&label=... with single-part multipart body.
