<?php
/**
 * Customer email: refund issued to store credit.
 *
 * Overrides: copy your override to yourtheme/woo-returns-and-refunds/emails/customer-credit-refund.php
 *
 * @package WRR
 * @var \WC_Order $order
 * @var float     $amount
 */

defined( 'ABSPATH' ) || exit;

if ( ! isset( $order ) || ! $order instanceof \WC_Order ) {
	return;
}

$wrr_heading = sprintf(
	/* translators: 1: order number, 2: credit amount. */
	__( 'Refund of %2$s for order #%1$s issued to your store credit', 'woo-returns-and-refunds' ),
	$order->get_order_number(),
	wp_strip_all_tags( wc_price( $amount ) )
);
?>
<h2><?php echo esc_html( $wrr_heading ); ?></h2>

<p>
	<?php
	printf(
		/* translators: %s customer name. */
		esc_html__( 'Hi %s,', 'woo-returns-and-refunds' ),
		esc_html( $order->get_billing_first_name() ? $order->get_billing_first_name() : $order->get_billing_email() )
	);
	?>
</p>

<p>
	<?php
	echo wp_kses_post(
		sprintf(
			/* translators: 1: credit amount, 2: site name. */
			__( 'A refund of %1$s for your order has been added to your store credit balance at %2$s. You can use it on your next purchase at checkout.', 'woo-returns-and-refunds' ),
			wp_strip_all_tags( wc_price( $amount ) ),
			esc_html( get_bloginfo( 'name' ) )
		)
	);
	?>
</p>

<p>
	<?php
	echo wp_kses_post(
		sprintf(
			/* translators: %s balance. */
			__( 'Your current store credit balance is %s.', 'woo-returns-and-refunds' ),
			wp_strip_all_tags( wc_price( \GCC\Credit::get_available_total( $order->get_customer_id() ) ) )
		)
	);
	?>
</p>

<p><?php esc_html_e( 'Thank you for shopping with us.', 'woo-returns-and-refunds' ); ?></p>