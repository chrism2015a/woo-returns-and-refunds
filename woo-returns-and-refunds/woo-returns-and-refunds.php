<?php
/**
 * Plugin Name:       Returns & Refunds for WooCommerce
 * Plugin URI:        https://github.com/chrism2015a/woo-returns-and-refunds
 * Description:       Refund orders to a gift card / store credit balance or back to the original payment method, individually or in split. Integrates with Gift Card & Store Credit.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Mottershead IT Services
 * Author URI:        https://mottershead.it
 * Text Domain:       woo-returns-and-refunds
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 */

defined( 'ABSPATH' ) || exit;

define( 'WRR_VERSION', '1.1.0' );
define( 'WRR_PLUGIN_FILE', __FILE__ );
define( 'WRR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WRR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WRR_MIN_GIFTCARD_VERSION', '1.3.0' );

spl_autoload_register(
	function ( $class ) {
		if ( 0 !== strpos( $class, 'WRR\\' ) ) {
			return;
		}

		$segments = explode( '\\', substr( $class, 4 ) );
		$file     = 'class-wrr-' . str_replace( '_', '-', strtolower( array_pop( $segments ) ) ) . '.php';
		$path     = WRR_PLUGIN_DIR . 'includes/' . $file;

		if ( file_exists( $path ) ) {
			require_once $path;
		}
	}
);

/**
 * Whether the Gift Card & Store Credit plugin's API is usable.
 *
 * @return bool
 */
function wrr_gift_card_available() {
	return class_exists( '\GCC\Credit' ) && class_exists( '\GCC\Ledger' );
}

/**
 * Kick the plugin off once WooCommerce is loaded.
 */
function wrr_bootstrap() {
	if ( ! class_exists( '\WooCommerce' ) ) {
		return;
	}

	WRR\Plugin::instance()->init();
}
add_action( 'plugins_loaded', 'wrr_bootstrap', 20 );

/**
 * Declare compatibility with WooCommerce HPOS and the block cart/checkout.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Activation check: warn (but allow) without WooCommerce.
 */
register_activation_hook(
	__FILE__,
	function () {
		if ( ! class_exists( '\WooCommerce' ) ) {
			deactivate_plugins( plugin_basename( WRR_PLUGIN_FILE ) );
			wp_die(
				esc_html__( 'Returns & Refunds for WooCommerce requires WooCommerce to be installed and active.', 'woo-returns-and-refunds' ),
				esc_html__( 'Plugin activation error', 'woo-returns-and-refunds' ),
				array( 'back_link' => true )
			);
		}
	}
);

/**
 * Deactivation check: clear the license cron event.
 */
register_deactivation_hook(
	__FILE__,
	function () {
		if ( class_exists( '\WRR\License' ) ) {
			\WRR\License::unschedule_recheck();
		}
	}
);
