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
	 */
	public static function register() {
		add_filter(
			'woocommerce_settings_tabs_array',
			function ( $tabs ) {
				$tabs['wrr-refunds'] = __( 'Returns & Refunds', 'woo-returns-and-refunds' );
				return $tabs;
			}
		);

		add_action( 'woocommerce_settings_tabs_wrr-refunds', array( __CLASS__, 'render_settings' ) );
		add_action( 'woocommerce_update_options_wrr-refunds', array( __CLASS__, 'maybe_save' ) );
	}

	/**
	 * Save settings when the tab is submitted.
	 */
	public static function maybe_save() {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( ! isset( $_REQUEST['tab'] ) || 'wrr-refunds' !== $_REQUEST['tab'] ) {
			return;
		}
		// phpcs:enable

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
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
	}

	/**
	 * Render the settings tab.
	 */
	public static function render_settings() {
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

		echo '</table>';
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