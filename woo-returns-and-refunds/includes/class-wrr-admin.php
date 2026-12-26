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
		// Per-screen hooks so the metabox is not attempted on unrelated screens.
		foreach ( self::screen_ids() as $screen_id ) {
			add_action( 'add_meta_boxes_' . $screen_id, array( __CLASS__, 'add_metabox' ), 20, 2 );
		}

		add_action( 'admin_post_wrr_process_refund', array( __CLASS__, 'handle_request' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Order edit screen ids the metabox can appear on.
	 *
	 * Covers the classic shop_order post type screen, the
	 * High-Performance Order Storage screens (woocommerce_page_wc-orders and
	 * admin_page_wc-orders), and any registered order types and their
	 * per-type HPOS screens.
	 *
	 * @return string[]
	 */
	public static function screen_ids() {
		$screens = array( 'shop_order', 'woocommerce_page_wc-orders', 'admin_page_wc-orders' );

		$prefixes    = array( 'woocommerce_page_wc-orders', 'admin_page_wc-orders' );
		$order_types = self::order_types();

		foreach ( array_unique( array_merge( $order_types, array( 'shop_order' ) ) ) as $type ) {
			if ( ! $type ) {
				continue;
			}

			$screens[] = $type;

			foreach ( $prefixes as $prefix ) {
				$screens[] = 'shop_order' === $type ? $prefix : $prefix . '--' . $type;
			}
		}

		return array_values( array_unique( array_filter( $screens ) ) );
	}

	/**
	 * All registered order type slugs.
	 *
	 * @return string[]
	 */
	protected static function order_types() {
		global $wc_order_types;

		if ( ! is_array( $wc_order_types ) ) {
			return array();
		}

		return array_keys( $wc_order_types );
	}

	/**
	 * Whether the current admin page is a shop order edit screen.
	 *
	 * @return bool
	 */
	protected static function is_order_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && in_array( $screen->id, self::screen_ids(), true );
	}

	/**
	 * Whether the current user may view and use the refund panel.
	 *
	 * @return bool
	 */
	protected static function user_can_view_panel() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'edit_shop_orders' );
	}

	/**
	 * Edit screen URL for an order, HPOS-aware.
	 *
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	public static function order_edit_url( $order ) {
		if ( self::hpos_enabled() && class_exists( '\Automattic\WooCommerce\Internal\Admin\Orders\PageController' ) ) {
			$url = wc_get_container()->get( '\Automattic\WooCommerce\Internal\Admin\Orders\PageController' )->get_edit_url( $order->get_id() );

			if ( $url ) {
				return $url;
			}
		}

		return admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' );
	}

	/**
	 * Whether High-Performance Order Storage is in use for orders.
	 *
	 * @return bool
	 */
	protected static function hpos_enabled() {
		if ( ! class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) ) {
			return false;
		}

		try {
			return (bool) wc_get_container()->get( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' )->custom_orders_table_usage_is_enabled();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Enqueue panel styles on the order screen only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( $hook ) {
		if ( ! self::is_order_screen() ) {
			return;
		}

		wp_enqueue_style( 'wrr-admin', WRR_PLUGIN_URL . 'assets/css/admin.css', array(), WRR_VERSION );
		wp_enqueue_script( 'wrr-admin', WRR_PLUGIN_URL . 'assets/js/admin.js', array(), WRR_VERSION, true );
	}

	/**
	 * Register the metabox for the current order screen.
	 *
	 * @param string                    $screen_id Screen id passed by the add_meta_boxes_{screen} hook.
	 * @param \WP_Post|\WC_Order|null   $post      Post or order being edited, when provided.
	 */
	public static function add_metabox( $screen_id = '', $post = null ) {
		if ( ! in_array( $screen_id, self::screen_ids(), true ) ) {
			return;
		}

		if ( ! self::user_can_view_panel() ) {
			return;
		}

		if ( ! wrr_gift_card_available() && '1' !== (string) Settings::get( 'enable_payment' ) ) {
			return;
		}

		add_meta_box(
			'wrr-refund-panel',
			__( 'Returns & Refunds', 'woo-returns-and-refunds' ),
			array( __CLASS__, 'render_metabox' ),
			$screen_id,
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
	 * @param \WP_Post|\WC_Order $data Post or order object.
	 */
	public static function render_metabox( $data ) {
		if ( ! License::is_licensed() ) {
			echo '<div class="notice inline notice-warning"><p>' .
				esc_html__( 'This site is not licensed — refunds are disabled. Enter a valid license key under WooCommerce → Settings → Returns & Refunds.', 'woo-returns-and-refunds' ) .
				'</p></div>';
		}

		$order = $data instanceof \WC_Order ? $data : wc_get_order( $data->ID ?? 0 );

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

		if ( ! $order instanceof \WC_Order ) {
			wp_die( esc_html__( 'Invalid order.', 'woo-returns-and-refunds' ) );
		}

		if ( ! current_user_can( 'edit_post', $order->get_id() ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to refund this order.', 'woo-returns-and-refunds' ) );
		}

		check_admin_referer( Refunder::NONCE_ACTION, Refunder::NONCE_NAME );

		// License gate: placed after the nonce and capability checks so the
		// license state cannot be used as an oracle (LICENSING.md §3d).
		if ( ! License::refund_gate() ) {
			wp_die(
				esc_html__( 'This site is not licensed. Enter a valid license key under WooCommerce → Settings → Returns & Refunds.', 'woo-returns-and-refunds' ),
				esc_html__( 'License required', 'woo-returns-and-refunds' ),
				array( 'back_link' => true )
			);
		}

		$result = Refunder::process( $order );

		$back      = wp_get_referer();
		$redirect  = $back ? $back : self::order_edit_url( $order );
		$redirect  = add_query_arg(
			is_wp_error( $result )
				? array( 'wrr_error' => rawurlencode( $result->get_error_message() ) )
				: array( 'wrr_msg' => 'done' ),
			$redirect
		);

		wp_safe_redirect( $redirect );
		exit;
	}
}