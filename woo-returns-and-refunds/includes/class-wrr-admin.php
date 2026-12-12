<?php
/**
 * Order screen refund panel and request handling.
 *
 * @package WRR
 */

namespace WRR;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Returns & Refunds metabox on the order edit screen.
 */
class Admin {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_metabox' ), 20 );
		add_action( 'admin_post_wrr_process_refund', array( __CLASS__, 'handle_request' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Enqueue panel styles on the order screen only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'edit.php' ), true ) || ! isset( $_GET['post_type'] ) || 'shop_order' !== $_GET['post_type'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		wp_enqueue_style( 'wrr-admin', WRR_PLUGIN_URL . 'assets/css/admin.css', array(), WRR_VERSION );
		wp_enqueue_script( 'wrr-admin', WRR_PLUGIN_URL . 'assets/js/admin.js', array(), WRR_VERSION, true );
	}

	/**
	 * Register the metabox.
	 */
	public static function add_metabox() {
		if ( ! wrr_gift_card_available() && '1' !== (string) Settings::get( 'enable_payment' ) ) {
			return;
		}

		add_meta_box(
			'wrr-refund-panel',
			__( 'Returns & Refunds', 'woo-returns-and-refunds' ),
			array( __CLASS__, 'render_metabox' ),
			'shop_order',
			'side',
			'default'
		);
	}

	/**
	 * Whether the gift card destination is available for use.
	 *
	 * @return bool
	 */
	protected static function giftcard_enabled() {
		return wrr_gift_card_available() && '1' === (string) Settings::get( 'enable_giftcard' );
	}

	/**
	 * Whether original-payment refunds are available.
	 *
	 * @return bool
	 */
	protected static function payment_enabled() {
		return '1' === (string) Settings::get( 'enable_payment' );
	}

	/**
	 * Render the metabox contents.
	 *
	 * @param \WP_Post|\WC_Order $post Order post.
	 */
	public static function render_metabox( $post ) {
		$order = wc_get_order( $post->ID );

		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$remaining = round( (float) $order->get_total() - (float) $order->get_total_refunded(), wc_get_price_decimals() );
		$status    = $order->get_status();

		if ( in_array( $status, array( 'refunded', 'cancelled', 'pending', 'failed', 'trash' ), true ) ) {
			printf(
				'<p class="wrr-notice">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s order status. */
						__( 'This order is %s. Refunds are only available for paid orders.', 'woo-returns-and-refunds' ),
						wc_get_order_status_name( $status )
					)
				)
			);
			return;
		}

		if ( $remaining <= 0 ) {
			echo '<p class="wrr-notice">' . esc_html__( 'This order has been fully refunded.', 'woo-returns-and-refunds' ) . '</p>';
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$flash = isset( $_GET['wrr_msg'] ) ? sanitize_key( $_GET['wrr_msg'] ) : '';
		$error = isset( $_GET['wrr_error'] ) ? sanitize_text_field( wp_unslash( $_GET['wrr_error'] ) ) : '';
		// phpcs:enable

		if ( 'done' === $flash ) {
			echo '<div class="notice notice-success wrr-inline"><p>' . esc_html__( 'Refund processed.', 'woo-returns-and-refunds' ) . '</p></div>';
		}

		if ( '' !== $error ) {
			echo '<div class="notice notice-error wrr-inline"><p>' . esc_html( $error ) . '</p></div>';
		}

		$giftcard_on = self::giftcard_enabled();
		$payment_on  = self::payment_enabled() && null !== Refunder::refund_gateway( $order );
		$default     = (string) Settings::get( 'default_destination', 'giftcard' );

		if ( 'giftcard' === $default && ! $giftcard_on ) {
			$default = $payment_on ? 'payment' : 'giftcard';
		}

		if ( 'payment' === $default && ! $payment_on ) {
			$default = $giftcard_on ? 'giftcard' : 'payment';
		}

		$currency = get_woocommerce_currency_symbol();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wrr-refund-form">
			<input type="hidden" name="action" value="wrr_process_refund" />
			<input type="hidden" name="order_id" value="<?php echo esc_attr( $order->get_id() ); ?>" />
			<?php wp_nonce_field( Refunder::NONCE_ACTION, Refunder::NONCE_NAME ); ?>

			<p class="wrr-remaining">
				<?php
				echo wp_kses_post(
					sprintf(
						/* translators: %s refundable amount. */
						__( 'Remaining refundable: <strong>%s</strong>', 'woo-returns-and-refunds' ),
						wp_strip_all_tags( wc_price( $remaining ) )
					)
				);
				?>
			</p>

			<?php if ( $giftcard_on ) : ?>
				<?php
				$balance = \GCC\Credit::get_available_total( $order->get_customer_id() );
				if ( $order->get_customer_id() && $balance > 0 ) :
					?>
					<p class="description">
						<?php
						echo wp_kses_post(
							sprintf(
								/* translators: %s customer balance. */
								__( 'Customer currently holds %s in store credit / gift cards.', 'woo-returns-and-refunds' ),
								wp_strip_all_tags( wc_price( $balance ) )
							)
						);
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $giftcard_on || $payment_on ) : ?>
				<p>
					<label for="wrr_destination"><strong><?php esc_html_e( 'Refund to', 'woo-returns-and-refunds' ); ?></strong></label><br />
					<select name="wrr_destination" id="wrr_destination" data-default="<?php echo esc_attr( $default ); ?>">
						<?php if ( $giftcard_on ) : ?>
							<option value="giftcard" <?php selected( $default, 'giftcard' ); ?>><?php esc_html_e( 'Gift card / store credit', 'woo-returns-and-refunds' ); ?></option>
						<?php endif; ?>
						<?php if ( $payment_on ) : ?>
							<option value="payment" <?php selected( $default, 'payment' ); ?>><?php esc_html_e( 'Original payment method', 'woo-returns-and-refunds' ); ?></option>
						<?php endif; ?>
						<?php if ( $giftcard_on && $payment_on ) : ?>
							<option value="split" <?php selected( $default, 'split' ); ?>><?php esc_html_e( 'Split between the two', 'woo-returns-and-refunds' ); ?></option>
						<?php endif; ?>
					</select>
				</p>

				<p class="wrr-amount-field">
					<label for="wrr_amount"><strong><?php esc_html_e( 'Amount', 'woo-returns-and-refunds' ); ?></strong> (<?php echo esc_html( $currency ); ?>)</label><br />
					<input type="number" step="0.01" min="0.01" max="<?php echo esc_attr( $remaining ); ?>" name="wrr_amount" id="wrr_amount" value="<?php echo esc_attr( $remaining ); ?>" />
				</p>

				<p class="wrr-credit-field <?php echo 'split' === $default ? '' : 'wrr-hidden'; ?>">
					<label for="wrr_credit_amount"><strong><?php esc_html_e( '…of which to gift card / store credit', 'woo-returns-and-refunds' ); ?></strong> (<?php echo esc_html( $currency ); ?>)</label><br />
					<input type="number" step="0.01" min="0" max="<?php echo esc_attr( $remaining ); ?>" name="wrr_credit_amount" id="wrr_credit_amount" value="0.00" />
				</p>

				<?php if ( $order->get_items() ) : ?>
					<p><strong><?php esc_html_e( 'Refund specific items (optional)', 'woo-returns-and-refunds' ); ?></strong></p>
					<ul class="wrr-items">
						<?php foreach ( $order->get_items() as $item_id => $item ) : ?>
							<?php
							$qty        = (int) $item->get_quantity();
							$line_total = (float) $item->get_total() + (float) $order->get_line_tax( $item );
							$line_name  = $item->get_name();
							$line_price = wc_price( $line_total );
							?>
							<li>
								<label>
									<input type="number" class="wrr-item-qty" min="0" max="<?php echo esc_attr( $qty ); ?>"
										name="wrr_items[<?php echo esc_attr( $item_id ); ?>]"
										data-line-total="<?php echo esc_attr( $line_total ); ?>"
										value="0" />
									<span class="wrr-item-name"><?php echo esc_html( $line_name ); ?></span>
									<span class="wrr-item-total"><?php echo wp_kses_post( $line_price ); ?></span>
								</label>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<p>
					<label for="wrr_reason"><strong><?php esc_html_e( 'Reason', 'woo-returns-and-refunds' ); ?></strong></label><br />
					<textarea name="wrr_reason" id="wrr_reason" rows="2" class="widefat"></textarea>
				</p>

				<p>
					<label>
						<input type="checkbox" name="wrr_restock" value="1" />
						<?php esc_html_e( 'Restock refunded items', 'woo-returns-and-refunds' ); ?>
					</label>
				</p>

				<p>
					<button type="submit" class="button button-primary">
						<?php esc_html_e( 'Process refund', 'woo-returns-and-refunds' ); ?>
					</button>
				</p>
			<?php else : ?>
				<p class="description">
					<?php esc_html_e( 'No refund destinations are enabled. Check WooCommerce → Settings → Returns & Refunds.', 'woo-returns-and-refunds' ); ?>
				</p>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * Handle a refund submission and redirect back with feedback.
	 */
	public static function handle_request() {
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : null;
		$back     = $order ? wp_get_referer() : '';

		if ( ! $order instanceof \WC_Order ) {
			wp_die( esc_html__( 'Invalid order.', 'woo-returns-and-refunds' ) );
		}

		if ( ! current_user_can( 'edit_post', $order->get_id() ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to refund this order.', 'woo-returns-and-refunds' ) );
		}

		check_admin_referer( Refunder::NONCE_ACTION, Refunder::NONCE_NAME );

		$result = Refunder::process( $order );

		if ( is_wp_error( $result ) ) {
			$redirect = add_query_arg(
				array(
					'post'       => $order->get_id(),
					'wrr_error'  => rawurlencode( $result->get_error_message() ),
				),
				admin_url( 'post.php' )
			);
		} else {
			$redirect = add_query_arg(
				array(
					'post'    => $order->get_id(),
					'wrr_msg' => 'done',
				),
				admin_url( 'post.php' )
			);
		}

		wp_safe_redirect( $redirect );
		exit;
	}
}