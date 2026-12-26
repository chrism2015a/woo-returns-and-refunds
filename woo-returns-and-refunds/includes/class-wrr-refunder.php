<?php
/**
 * Core refund processing.
 *
 * @package WRR
 */

namespace WRR;

defined( 'ABSPATH' ) || exit;

/**
 * Executes refunds to store credit and/or the original payment method.
 */
class Refunder {

	const NONCE_ACTION = 'wrr_process_refund';
	const NONCE_NAME   = 'wrr_refund_nonce';

	/**
	 * The order's gateway, if it can process refunds.
	 *
	 * @param \WC_Order $order Order.
	 * @return \WC_Payment_Gateway|null
	 */
	public static function refund_gateway( $order ) {
		$payment_method = $order->get_payment_method();

		if ( ! $payment_method ) {
			return null;
		}

		$gateways = WC_Payment_Gateways::instance()->payment_gateways();

		if ( ! isset( $gateways[ $payment_method ] ) ) {
			return null;
		}

		$gateway = $gateways[ $payment_method ];

		if ( ! $gateway instanceof \WC_Payment_Gateway ) {
			return null;
		}

		if ( ! method_exists( $gateway, 'process_refund' ) || ! method_exists( $gateway, 'supports_refund' ) || ! $gateway->supports( 'refunds' ) ) {
			return null;
		}

		/**
		 * Filter whether this gateway may receive an original-payment refund.
		 *
		 * Return false to block original-payment refunds for a specific gateway.
		 *
		 * @param bool      $allowed Whether refunds are allowed.
		 * @param object    $gateway Gateway instance.
		 * @param \WC_Order $order   Order being refunded.
		 */
		if ( ! apply_filters( 'wrr_refund_allowed_gateways', true, $gateway, $order ) ) {
			return null;
		}

		return $gateway;
	}

	/**
	 * Process a refund request submitted from the order admin screen.
	 *
	 * Expected POST fields:
	 *  - wrr_refund_nonce  (required)
	 *  - wrr_destination   giftcard | payment | split
	 *  - wrr_amount        refund total; for split, the payment portion
	 *  - wrr_credit_amount gift card portion of a split refund (optional)
	 *  - wrr_reason        refund reason
	 *  - wrr_restock       restock refunded items (checkbox)
	 *  - wrr_items[item_id] quantity of each line item to refund (optional)
	 *
	 * @param \WC_Order $order Order.
	 * @return array|\WP_Error Result summary or error.
	 */
	public static function process( $order ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below.
		if (
			! isset( $_POST[ self::NONCE_NAME ] ) ||
			! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION )
		) {
			return new \WP_Error( 'wrr_bad_nonce', __( 'Security check failed. Please try again.', 'woo-returns-and-refunds' ) );
		}

		if ( ! current_user_can( 'edit_post', $order->get_id() ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return new \WP_Error( 'wrr_forbidden', __( 'You are not allowed to refund this order.', 'woo-returns-and-refunds' ) );
		}

		// License gate: after the nonce and capability checks so the license
		// state cannot be used as an oracle (LICENSING.md §3d).
		if ( ! License::refund_gate() ) {
			return new \WP_Error( 'wrr_not_licensed', __( 'This site is not licensed. Enter a valid license key under WooCommerce → Settings → Returns & Refunds.', 'woo-returns-and-refunds' ) );
		}

		$destination     = isset( $_POST['wrr_destination'] ) ? sanitize_key( wp_unslash( $_POST['wrr_destination'] ) ) : '';
		$amount          = isset( $_POST['wrr_amount'] ) ? (float) wc_format_decimal( wp_unslash( $_POST['wrr_amount'] ) ) : 0.0;
		$credit_amount   = isset( $_POST['wrr_credit_amount'] ) ? (float) wc_format_decimal( wp_unslash( $_POST['wrr_credit_amount'] ) ) : 0.0;
		$reason          = isset( $_POST['wrr_reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wrr_reason'] ) ) : '';
		$restock         = ! empty( $_POST['wrr_restock'] );
		$item_quantities = isset( $_POST['wrr_items'] ) && is_array( $_POST['wrr_items'] )
			? array_map( 'intval', wp_unslash( $_POST['wrr_items'] ) )
			: array();
		// phpcs:enable

		if ( ! in_array( $destination, array( 'giftcard', 'payment', 'split' ), true ) ) {
			return new \WP_Error( 'wrr_bad_destination', __( 'Unknown refund destination.', 'woo-returns-and-refunds' ) );
		}

		$decimals = wc_get_price_decimals();
		$gateway  = 0.0;
		$credit   = 0.0;

		switch ( $destination ) {
			case 'giftcard':
				$credit = round( $amount, $decimals );
				break;

			case 'payment':
				$gateway = round( $amount, $decimals );
				break;

			case 'split':
				$gateway = round( max( 0.0, $amount ), $decimals );
				$credit  = round( max( 0.0, $credit_amount ), $decimals );

				if ( $gateway + $credit <= 0 ) {
					return new \WP_Error( 'wrr_zero_amount', __( 'Enter a refund amount greater than zero.', 'woo-returns-and-refunds' ) );
				}
				break;
		}

		$total = round( $gateway + $credit, $decimals );

		// Validate selected line items and quantities.
		$line_items = array();

		foreach ( $item_quantities as $item_id => $qty ) {
			$item = $order->get_item( (int) $item_id );

			if ( ! $item instanceof \WC_Order_Item_Product || 'line_item' !== $item->get_type() ) {
				return new \WP_Error( 'wrr_bad_item', __( 'One of the selected items does not belong to this order.', 'woo-returns-and-refunds' ) );
			}

			if ( $qty <= 0 ) {
				continue;
			}

			$already  = self::previously_refunded_qty( $order, $item );
			$max_qty  = max( 0, (int) $item->get_quantity() - $already );

			if ( $qty > $max_qty ) {
				return new \WP_Error(
					'wrr_item_qty',
					sprintf(
						/* translators: 1: product name, 2: max quantity. */
						__( 'Only %2$d of “%1$s” can still be refunded.', 'woo-returns-and-refunds' ),
						$item->get_name(),
						$max_qty
					)
				);
			}

			$line_items[] = array(
				'qty'  => $qty,
				'item' => $item,
			);
		}

		if ( ! empty( $line_items ) ) {
			$items_sum = 0.0;

			foreach ( $line_items as $line ) {
				$items_sum += (float) $line['item']->get_total() + (float) $order->get_line_tax( $line['item'] );
			}

			$items_sum = round( $items_sum, $decimals );

			if ( abs( $items_sum - $total ) > 0.01 ) {
				return new \WP_Error(
					'wrr_items_mismatch',
					sprintf(
						/* translators: 1: items total, 2: refund total. */
						__( 'The selected items total %1$s but the refund amount is %2$s. Adjust the quantities or the amount.', 'woo-returns-and-refunds' ),
						wc_price( $items_sum ),
						wc_price( $total )
					)
				);
			}
		}

		$refundable = round( (float) $order->get_total() - (float) $order->get_total_refunded(), $decimals );

		if ( $total > $refundable + 0.001 ) {
			return new \WP_Error(
				'wrr_over_refund',
				sprintf(
					/* translators: %s remaining refundable amount. */
					__( 'The refund amount exceeds the remaining refundable amount of %s.', 'woo-returns-and-refunds' ),
					wc_price( $refundable )
				)
			);
		}

		if ( $credit > 0 ) {
			if ( ! wrr_gift_card_available() ) {
				return new \WP_Error( 'wrr_giftcard_missing', __( 'The Gift Card & Store Credit plugin is not active, so store credit refunds are unavailable.', 'woo-returns-and-refunds' ) );
			}

			$min = (float) Settings::get( 'min_giftcard_amount', 0 );

			if ( $credit < $min ) {
				return new \WP_Error(
					'wrr_credit_min',
					sprintf(
						/* translators: %s minimum amount. */
						__( 'Store credit refunds must be at least %s.', 'woo-returns-and-refunds' ),
						wc_price( $min )
					)
				);
			}

			if ( ! $order->get_customer_id() ) {
				return new \WP_Error( 'wrr_no_customer', __( 'This order has no registered customer to receive store credit.', 'woo-returns-and-refunds' ) );
			}
		}

		if ( $gateway > 0 && null === self::refund_gateway( $order ) ) {
			return new \WP_Error( 'wrr_gateway_unsupported', __( 'The payment method used on this order cannot be refunded.', 'woo-returns-and-refunds' ) );
		}

		$refund = wc_create_refund(
			array(
				'order_id'   => $order->get_id(),
				'amount'     => $total,
				'reason'     => $reason,
				'line_items' => $line_items,
			)
		);

		if ( is_wp_error( $refund ) ) {
			return $refund;
		}

		if ( $gateway > 0 ) {
			$result = self::refund_gateway( $order )->process_refund( $order->get_id(), $gateway, $reason );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( $restock ) {
			foreach ( $line_items as $line ) {
				$product = $line['item']->get_product();

				if ( $product && $product->managing_stock() ) {
					wc_update_product_stock( $product, $line['qty'], 'increase' );
				}
			}
		}

		if ( $credit > 0 ) {
			$credited = self::credit_customer( $order, $credit, $reason );

			if ( is_wp_error( $credited ) ) {
				return $credited;
			}
		}

		$note = sprintf(
			/* translators: 1: credit amount, 2: gateway amount. */
			__( 'Refund processed with Returns & Refunds: %1$s to store credit, %2$s to the original payment method.', 'woo-returns-and-refunds' ),
			$credit > 0 ? wc_price( $credit ) : __( 'none', 'woo-returns-and-refunds' ),
			$gateway > 0 ? wc_price( $gateway ) : __( 'none', 'woo-returns-and-refunds' )
		);

		if ( '' !== $reason ) {
			$note = $reason . ' — ' . $note;
		}

		if ( '' !== (string) Settings::get( 'refund_line_note' ) ) {
			$note .= ' — ' . (string) Settings::get( 'refund_line_note' );
		}

		$order->add_order_note( $note );

		if ( $credit > 0 && Settings::get( 'notify_customer_credit' ) ) {
			Emails::send_credit_notice( $order, $credit );
		}

		$result = array(
			'refund_id' => $refund->get_id(),
			'total'     => $total,
			'credit'    => $credit,
			'gateway'   => $gateway,
			'restock'   => $restock,
		);

		/**
		 * Fires after a refund completes.
		 *
		 * @param array     $result Summary of what was refunded.
		 * @param \WC_Order $order  Order.
		 */
		do_action( 'wrr_refund_processed', $result, $order );

		return $result;
	}

	/**
	 * Quantity of an item already covered by earlier refunds.
	 *
	 * @param \WC_Order              $order Order.
	 * @param \WC_Order_Item_Product $item  Item.
	 * @return int
	 */
	protected static function previously_refunded_qty( $order, $item ) {
		$refunded = 0;

		foreach ( $order->get_refunds() as $refund ) {
			foreach ( $refund->get_items() as $refund_item ) {
				if ( $refund_item->get_parent_id() === $item->get_id() ) {
					$refunded += (int) $refund_item->get_quantity();
				}
			}
		}

		return $refunded;
	}

	/**
	 * Add store credit through the Gift Card & Store Credit plugin.
	 *
	 * @param \WC_Order $order  Order.
	 * @param float     $amount Amount to credit.
	 * @param string    $reason Refund reason.
	 * @return true|\WP_Error
	 */
	public static function credit_customer( $order, $amount, $reason = '' ) {
		$args = array(
			'type'       => 'refunded',
			'order_id'   => $order->get_id(),
			'reference'  => sprintf( 'Order #%d refund', $order->get_id() ),
			'created_by' => get_current_user_id(),
			'notes'      => '' !== $reason ? $reason : sprintf( __( 'Refund for order #%d', 'woo-returns-and-refunds' ), $order->get_id() ),
		);

		/**
		 * Filter args passed to \GCC\Credit::add() for a store credit refund.
		 *
		 * @param array     $args  Ledger args.
		 * @param \WC_Order $order Order.
		 */
		$args = apply_filters( 'wrr_giftcard_refund_args', $args, $order );

		\GCC\Credit::add( $order->get_customer_id(), $amount, $args );

		return true;
	}
}