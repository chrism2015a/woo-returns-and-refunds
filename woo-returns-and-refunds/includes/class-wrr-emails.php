<?php
/**
 * Customer notification for store credit refunds.
 *
 * @package WRR
 */

namespace WRR;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the "refunded to store credit" notice.
 */
class Emails {

	/**
	 * Send the credit refund notice.
	 *
	 * @param \WC_Order $order  Order.
	 * @param float     $amount Credit amount refunded.
	 */
	public static function send_credit_notice( $order, $amount ) {
		$recipient = $order->get_billing_email();

		if ( ! $recipient ) {
			return;
		}

		$subject = sprintf(
			/* translators: %s blog name. */
			__( 'Your refund to store credit at %s', 'woo-returns-and-refunds' ),
			sanitize_text_field( wp_specialchars_decode( get_bloginfo( 'name', 'display' ) ) )
		);

		$message = self::get_message( $order, $amount );

		if ( function_exists( 'WC' ) && WC() && WC()->mailer() ) {
			WC()->mailer()->send( $recipient, $subject, $message );
			return;
		}

		wp_mail( $recipient, $subject, $message );
	}

	/**
	 * Render the email body from the plugin template.
	 *
	 * @param \WC_Order $order  Order.
	 * @param float     $amount Credit amount.
	 * @return string
	 */
	protected static function get_message( $order, $amount ) {
		$loader = new \WC_Templating_Locals_Template_Loader( WRR_PLUGIN_DIR . 'templates/', 'wrr' );
		$loader->set_plugin_name( 'Returns & Refunds for WooCommerce' );

		ob_start();

		$loader->template(
			'emails/customer-credit-refund.php',
			array(
				'order' => $order,
				'amount' => $amount,
			)
		);

		return apply_filters( 'wrr_credit_refund_email_message', ob_get_clean(), $order, $amount );
	}
}