<?php
/**
 * Plugin bootstrap.
 *
 * @package WRR
 */

namespace WRR;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress and WooCommerce.
 */
class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	protected static $instance = null;

	/**
	 * Get the singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function init() {
		// Register the settings hooks immediately (plugins_loaded), not on
		// admin_init: WooCommerce latches the woocommerce_settings_tabs_array
		// filter on admin_init priority 999, so a filter attached later on
		// admin_init can be silently dropped and the tab never appears.
		Settings::register();

		// Admin::init() hooks add_meta_boxes_{screen}, which fires later in the
		// request, so it can run immediately rather than on admin_init.
		Admin::init();

		// License: daily re-check cron, queued from both the admin and the front
		// end ('wp' does not fire in admin, so an admin-only site would never
		// schedule it otherwise).
		add_action( 'admin_init', array( License::class, 'schedule_recheck' ) );
		add_action( 'wp', array( License::class, 'schedule_recheck' ) );
		add_action( License::CRON_HOOK, array( License::class, 'recheck' ) );
	}
}
