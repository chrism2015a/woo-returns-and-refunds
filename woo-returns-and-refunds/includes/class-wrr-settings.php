<?php
/**
 * Plugin settings, stored under WooCommerce > Settings > Returns & Refunds.
 *
 * @package WRR
 */

namespace WRR;

defined( 'ABSPATH' ) || exit;

/**
 * Settings storage and the WooCommerce settings tab.
 */
class Settings {

	const OPTION = 'wrr_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enable_giftcard'        => 1,
			'enable_payment'         => 1,
			'default_destination'    => 'giftcard',
			'min_giftcard_amount'    => 0,
			'refund_line_note'       => '',
			'notify_customer_credit' => 1,
		);
	}

	/**
	 * Get all settings merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );

		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback default.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$settings = self::all();

		return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
	}

	/**
	 * Register the settings tab and fields.
	 *
	 * The tab filter is attached when Plugin::init() runs (plugins_loaded),
	 * NOT on admin_init: WooCommerce latches the woocommerce_settings_tabs_array
	 * filter when it registers its own settings pages on admin_init priority
	 * 999, and a filter attached later on admin_init can be silently dropped,
	 * leaving the tab invisible on the Settings screen.
	 */
	public static function register() {
		add_filter( 'woocommerce_settings_tabs_array', array( __CLASS__, 'add_tab' ) );

		add_action( 'woocommerce_settings_tabs_wrr-refunds', array( __CLASS__, 'render_settings' ) );
		add_action( 'woocommerce_update_options_wrr-refunds', array( __CLASS__, 'maybe_save' ) );

		// Fallback: standalone settings page under the WooCommerce menu, used
		// only when the tab is not listed (e.g. filtered out by another plugin).
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_page' ), 20 );

		// Quick link on the Plugins screen so the settings are always reachable.
		add_filter(
			'plugin_action_links_' . plugin_basename( WRR_PLUGIN_FILE ),
			array( __CLASS__, 'plugin_action_links' )
		);
	}

	/**
	 * Add the settings tab.
	 *
	 * @param array $tabs Existing WooCommerce settings tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		if ( is_array( $tabs ) ) {
			$tabs['wrr-refunds'] = __( 'Returns & Refunds', 'woo-returns-and-refunds' );
		}

		return $tabs;
	}

	/**
	 * Whether our tab is present in the WooCommerce settings tabs array.
	 *
	 * @return bool
	 */
	public static function tab_is_listed() {
		$tabs = apply_filters( 'woocommerce_settings_tabs_array', array() );

		return is_array( $tabs ) && isset( $tabs['wrr-refunds'] );
	}

	/**
	 * Register the standalone fallback settings page (admin_menu, late).
	 */
	public static function register_admin_page() {
		if ( self::tab_is_listed() ) {
			return;
		}

		add_submenu_page(
			'wc-admin',
			__( 'Returns & Refunds', 'woo-returns-and-refunds' ),
			__( 'Returns & Refunds', 'woo-returns-and-refunds' ),
			'manage_woocommerce',
			'wrr-refunds',
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Render the standalone settings page (fallback when the tab is missing).
	 */
	public static function render_admin_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Returns & Refunds settings.', 'woo-returns-and-refunds' ) );
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Returns & Refunds', 'woo-returns-and-refunds' ) . '</h1>';

		if ( isset( $_GET['updated'] ) ) { // phpcs:disable WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'woo-returns-and-refunds' ) . '</p></div>';
		}

		$license_notice = get_transient( 'wrr_license_notice' );

		if ( $license_notice ) {
			delete_transient( 'wrr_license_notice' );
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>', // phpcs:ignore
				'wrr-license-valid' === $license_notice['class'] ? 'success' : 'error',
				esc_html( $license_notice['label'] )
			);
		}

		echo '<form method="post" action="">';

		self::render_form();

		submit_button( __( 'Save changes', 'woo-returns-and-refunds' ), 'primary' );
		wp_nonce_field( 'woocommerce-settings' );

		echo '</form></div>';
	}

	/**
	 * Plugin action link: direct path to these settings.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function plugin_action_links( $links ) {
		$url  = self::settings_url();
		$self = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Returns & Refunds settings', 'woo-returns-and-refunds' ) );

		return array_merge( array( $self ), (array) $links );
	}

	/**
	 * URL of the settings screen (WooCommerce tab when available, standalone page otherwise).
	 *
	 * @return string
	 */
	public static function settings_url() {
		if ( self::tab_is_listed() ) {
			return admin_url( 'admin.php?page=wc-settings&tab=wrr-refunds' );
		}

		return admin_url( 'admin.php?page=wrr-refunds' );
	}

	/**
	 * Save settings when the tab is submitted.
	 */
	public static function maybe_save() {
		// phpcs:disable WordPress.Security.NonceVerification
		$is_tab   = isset( $_REQUEST['tab'] ) && 'wrr-refunds' === $_REQUEST['tab'];
		$is_page  = isset( $_REQUEST['page'] ) && 'wrr-refunds' === $_REQUEST['page'];

		if ( ! $is_tab && ! $is_page ) {
			return;
		}
		// phpcs:enable

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( $is_page ) {
			check_admin_referer( 'woocommerce-settings' );
		}

		$settings = self::all();

		$settings['enable_giftcard']        = empty( $_POST['wrr_enable_giftcard'] ) ? 0 : 1; // phpcs:disable
		$settings['enable_payment']         = empty( $_POST['wrr_enable_payment'] ) ? 0 : 1;
		$settings['default_destination']    = isset( $_POST['wrr_default_destination'] ) ? sanitize_key( wp_unslash( $_POST['wrr_default_destination'] ) ) : 'giftcard'; // phpcs:disable
		$settings['min_giftcard_amount']    = isset( $_POST['wrr_min_giftcard_amount'] ) ? wc_format_decimal( wp_unslash( $_POST['wrr_min_giftcard_amount'] ) ) : 0; // phpcs:disable
		$settings['refund_line_note']       = isset( $_POST['wrr_refund_line_note'] ) ? sanitize_text_field( wp_unslash( $_POST['wrr_refund_line_note'] ) ) : ''; // phpcs:disable
		$settings['notify_customer_credit'] = empty( $_POST['wrr_notify_customer_credit'] ) ? 0 : 1;

		if ( ! in_array( $settings['default_destination'], array( 'giftcard', 'payment', 'split' ), true ) ) {
			$settings['default_destination'] = 'giftcard';
		}

		update_option( self::OPTION, $settings );

		// License key handling (never echo the key back; the form posts it once).
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the form nonce was verified above.
		$license_key  = isset( $_POST['wrr_license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['wrr_license_key'] ) ) : '';
		$deactivate   = ! empty( $_POST['wrr_license_deactivate'] );
		// phpcs:enable

		if ( $deactivate ) {
			License::deactivate();
			License::unschedule_recheck();
		} elseif ( '' !== $license_key ) {
			$result = License::activate( $license_key );

			if ( is_wp_error( $result ) ) {
				$status = array(
					'label' => $result->get_error_message(),
					'class' => 'wrr-license-invalid',
				);
			} elseif ( 'valid' === $result['status'] ) {
				$status = array(
					'label' => __( 'License activated for this site.', 'woo-returns-and-refunds' ),
					'class' => 'wrr-license-valid',
				);
			} else {
				$status = array(
					'label' => sprintf(
						/* translators: %s: failure message from the license store. */
						__( 'License not activated: %s', 'woo-returns-and-refunds' ),
						$result['message'] ? $result['message'] : $result['status']
					),
					'class' => 'wrr-license-invalid',
				);
			}

			set_transient( 'wrr_license_notice', $status, 60 );
		}

		if ( $is_page ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wrr-refunds&updated=1' ) );
			exit;
		}
	}

	/**
	 * Render the settings tab contents (inside WooCommerce's settings form).
	 */
	public static function render_settings() {
		self::render_form();
	}

	/**
	 * Render the settings fields as a standalone form (fallback page).
	 */
	public static function render_form() {
		$giftcard_on = wrr_gift_card_available();
		$settings    = self::all();

		if ( ! $giftcard_on ) {
			echo '<div class="notice inline notice-warning"><p>' .
				esc_html__( 'Install and activate the “Gift Card & Store Credit for WooCommerce” plugin (1.3.0 or newer) to enable refunds to gift card / store credit.', 'woo-returns-and-refunds' ) .
				'</p></div>';
		}

		echo '<table class="form-table" role="presentation">';

		self::row_checkbox(
			__( 'Gift card / store credit', 'woo-returns-and-refunds' ),
			$giftcard_on
				? __( 'Allow admins to refund amounts to the customer’s store credit balance.', 'woo-returns-and-refunds' )
				: __( 'Requires the Gift Card & Store Credit plugin.', 'woo-returns-and-refunds' ),
			'wrr_enable_giftcard',
			'1' === (string) $settings['enable_giftcard'],
			! $giftcard_on
		);

		self::row_checkbox(
			__( 'Original payment method', 'woo-returns-and-refunds' ),
			__( 'Allow admins to refund back through the gateway used on the order.', 'woo-returns-and-refunds' ),
			'wrr_enable_payment',
			'1' === (string) $settings['enable_payment'],
			false
		);

		$options = array();

		if ( $giftcard_on && '1' === (string) $settings['enable_giftcard'] ) {
			$options['giftcard'] = __( 'Gift card / store credit', 'woo-returns-and-refunds' );
		}

		if ( '1' === (string) $settings['enable_payment'] ) {
			$options['payment'] = __( 'Original payment method', 'woo-returns-and-refunds' );
		}

		if ( count( $options ) > 1 ) {
			$options['split'] = __( 'Split between the two', 'woo-returns-and-refunds' );
		}

		if ( ! isset( $options[ $settings['default_destination'] ] ) ) {
			$default = array_key_exists( 'giftcard', $options ) ? 'giftcard' : ( array_key_exists( 'payment', $options ) ? 'payment' : '' );
		} else {
			$default = $settings['default_destination'];
		}

		self::row_select(
			__( 'Default destination', 'woo-returns-and-refunds' ),
			__( 'Pre-selected refund destination on the order screen.', 'woo-returns-and-refunds' ),
			'wrr_default_destination',
			$options,
			$default
		);

		self::row_number(
			__( 'Minimum store credit refund', 'woo-returns-and-refunds' ),
			__( 'Minimum amount that can be refunded to store credit. Set 0 for no minimum.', 'woo-returns-and-refunds' ),
			'wrr_min_giftcard_amount',
			$settings['min_giftcard_amount']
		);

		self::row_text(
			__( 'Refund line note', 'woo-returns-and-refunds' ),
			__( 'Optional note added to the order when a refund is processed.', 'woo-returns-and-refunds' ),
			'wrr_refund_line_note',
			(string) $settings['refund_line_note']
		);

		self::row_checkbox(
			__( 'Notify customer of credit refunds', 'woo-returns-and-refunds' ),
			__( 'Send an email to the customer when money is refunded to store credit.', 'woo-returns-and-refunds' ),
			'wrr_notify_customer_credit',
			'1' === (string) $settings['notify_customer_credit'],
			false
		);

		self::row_license();

		echo '</table>';
	}

	/**
	 * Render the license key section.
	 *
	 * The admin UI and the key form stay visible even when unlicensed: gating
	 * them would make an expired key unrecoverable without database access.
	 * The key itself is never echoed back — only the masked form.
	 */
	protected static function row_license() {
		$status = License::status_display();
		$masked = License::masked_key();

		echo '<tr><th scope="row">' . esc_html__( 'License', 'woo-returns-and-refunds' ) . '</th><td>';
		echo '<p class="' . esc_attr( $status['class'] ) . '"><strong>' . esc_html( $status['label'] ) . '</strong></p>';

		if ( $masked ) {
			echo '<p><code>' . esc_html( $masked ) . '</code></p>';
		}

		echo '<p>';
		echo '<input type="text" class="regular-text" name="wrr_license_key" id="wrr_license_key" placeholder="WLM-XXXX-XXXX-XXXX-XXXX" autocomplete="off" />'; // phpcs:ignore
		echo '</p>';
		echo '<p class="description">';
		echo esc_html__( 'Enter your license key from mottershead.it. Saving a key activates it for this site; leave blank to keep the current key.', 'woo-returns-and-refunds' );
		echo '</p>';

		if ( $masked ) {
			echo '<p><label><input type="checkbox" name="wrr_license_deactivate" value="1" /> ' . esc_html__( 'Deactivate this license on this site', 'woo-returns-and-refunds' ) . '</label></p>';
		}

		echo '</td></tr>';
	}

	/**
	 * Render a checkbox settings row.
	 *
	 * @param string $label  Row label.
	 * @param string $desc   Description.
	 * @param string $name   Input name.
	 * @param bool   $checked Whether checked.
	 * @param bool   $disabled Whether disabled.
	 */
	protected static function row_checkbox( $label, $desc, $name, $checked, $disabled ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><label>';
		echo '<input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . ( $checked ? ' checked="checked"' : '' ) . ( $disabled ? ' disabled="disabled"' : '' ) . ' />'; // phpcs:ignore
		echo '<span class="description"> ' . esc_html( $desc ) . '</span></label></td></tr>';
	}

	/**
	 * Render a select settings row.
	 *
	 * @param string $label   Row label.
	 * @param string $desc    Description.
	 * @param string $name    Input name.
	 * @param array  $options Options.
	 * @param string $selected Selected value.
	 */
	protected static function row_select( $label, $desc, $name, array $options, $selected ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $name ) . '">';

		foreach ( $options as $value => $text ) {
			printf(
				'<option value="%s"%s>%s</option>', // phpcs:ignore
				esc_attr( $value ),
				selected( $selected, $value, false ),
				esc_html( $text )
			);
		}

		echo '</select><p class="description">' . esc_html( $desc ) . '</p></td></tr>';
	}

	/**
	 * Render a number settings row.
	 *
	 * @param string $label Row label.
	 * @param string $desc  Description.
	 * @param string $name  Input name.
	 * @param mixed  $value Current value.
	 */
	protected static function row_number( $label, $desc, $name, $value ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>';
		printf(
			'<input type="number" step="0.01" min="0" name="%s" id="%s" value="%s" class="small-text" />', // phpcs:ignore
			esc_attr( $name ),
			esc_attr( $name ),
			esc_attr( $value )
		);
		echo '<p class="description">' . esc_html( $desc ) . '</p></td></tr>';
	}

	/**
	 * Render a text settings row.
	 *
	 * @param string $label Row label.
	 * @param string $desc  Description.
	 * @param string $name  Input name.
	 * @param string $value Current value.
	 */
	protected static function row_text( $label, $desc, $name, $value ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>';
		printf(
			'<input type="text" class="regular-text" name="%s" id="%s" value="%s" />', // phpcs:ignore
			esc_attr( $name ),
			esc_attr( $name ),
			esc_attr( $value )
		);
		echo '<p class="description">' . esc_html( $desc ) . '</p></td></tr>';
	}
}