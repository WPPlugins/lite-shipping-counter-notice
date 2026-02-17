<?php
/**
 * Notice class.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.0
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class LSCN_Notice
 *
 * Handles frontend notice rendering.
 *
 * @since 1.0.0
 */
final class LSCN_Notice {

	/**
	 * Cached remaining amount per request.
	 *
	 * @var float|null|false Null = not calculated, false = no free shipping available.
	 */
	private static $remaining_cache = null;

	/**
	 * Initialize frontend hooks.
	 *
	 * Handles shortcode checkout only. Blocks checkout is handled
	 * by LSCN_Blocks_Integration via WooCommerce Blocks API.
	 *
	 * @since 1.0.0
	 */
	public static function init_frontend(): void {
		add_action( 'wp', array( __CLASS__, 'maybe_hook' ), 20 );

		// Modify checkout payment fragment to include notice (shortcode checkout).
		add_filter( 'woocommerce_update_order_review_fragments', array( __CLASS__, 'inject_notice_in_payment_fragment' ) );
	}

	/**
	 * Conditionally add render hooks based on current page.
	 *
	 * @since 1.0.0
	 */
	public static function maybe_hook(): void {
		if ( ! function_exists( 'is_cart' ) || ! function_exists( 'is_checkout' ) ) {
			return;
		}

		$settings = LSCN_Settings::get_all();

		// Cart page hook.
		if ( ! empty( $settings['show_cart'] ) && is_cart() ) {
			add_action( 'woocommerce_proceed_to_checkout', array( __CLASS__, 'render' ), 10 );
		}

		// Checkout page hook (not on order received page).
		// Hook inside .woocommerce-checkout-payment which is updated via AJAX fragment.
		if ( ! empty( $settings['show_checkout'] ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' ) ) {
			add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'render' ), 10 );
		}
	}

	/**
	 * Inject notice into the payment fragment for AJAX updates.
	 *
	 * @since 1.0.0
	 *
	 * @param array $fragments Existing fragments.
	 * @return array Modified fragments.
	 */
	public static function inject_notice_in_payment_fragment( array $fragments ): array {
		$settings = LSCN_Settings::get_all();

		// Only modify if checkout notice is enabled.
		if ( empty( $settings['show_checkout'] ) || empty( $settings['enabled'] ) ) {
			return $fragments;
		}

		// Check if payment fragment exists.
		if ( ! isset( $fragments['.woocommerce-checkout-payment'] ) ) {
			return $fragments;
		}

		// Generate notice HTML.
		ob_start();
		self::render();
		$notice_html = ob_get_clean();

		// If no notice to show, return unchanged.
		if ( empty( $notice_html ) ) {
			return $fragments;
		}

		// Inject notice before the place order button.
		$payment_html = $fragments['.woocommerce-checkout-payment'];
		$fragments['.woocommerce-checkout-payment'] = str_replace(
			'<button type="submit" class="button alt"',
			$notice_html . '<button type="submit" class="button alt"',
			$payment_html
		);

		return $fragments;
	}

	/**
	 * Render the notice if conditions are met.
	 *
	 * @since 1.0.0
	 */
	public static function render(): void {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$settings = LSCN_Settings::get_all();

		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$remaining = self::get_remaining_amount();

		// Don't render if free shipping is available or cannot be determined.
		if ( null === $remaining || $remaining <= 0 ) {
			return;
		}

		$amount_html = wp_kses_post( wc_price( $remaining ) );

		$text = (string) ( $settings['notice_text'] ?? '' );
		if ( '' === $text ) {
			$text = 'Add %%amount%% more to get free shipping.';
		}

		// Replace placeholder and escape text (allow only <b>).
		$message = str_replace( '%%amount%%', '<b>' . $amount_html . '</b>', esc_html( $text ) );
		$message = wp_kses( $message, array( 'b' => array() ) );

		// Build inline styles if styling is enabled.
		$style_attr = '';
		if ( empty( $settings['disable_styling'] ) ) {
			$styles = array();

			$bg = isset( $settings['bg_color'] ) ? (string) $settings['bg_color'] : '';
			$tc = isset( $settings['text_color'] ) ? (string) $settings['text_color'] : '';

			if ( $bg && lscn_is_valid_hex_color( $bg ) ) {
				$styles[] = 'background:' . $bg;
			}
			if ( $tc && lscn_is_valid_hex_color( $tc ) ) {
				$styles[] = 'color:' . $tc;
			}

			$styles[] = 'padding:12px 16px';
			$styles[] = 'margin:0 0 20px 0';

			if ( ! empty( $settings['rounded'] ) ) {
				$styles[] = 'border-radius:8px';
			}

			if ( ! empty( $styles ) ) {
				$style_attr = implode( ';', $styles );
			}
		}

		printf(
			'<div class="lscn-notice" data-remaining="%s"%s>%s</div>',
			esc_attr( number_format( $remaining, 2, '.', '' ) ),
			$style_attr ? sprintf( ' style="%s"', esc_attr( $style_attr ) ) : '',
			wp_kses_post( $message )
		);
	}

	/**
	 * Calculate remaining amount to reach free shipping threshold.
	 *
	 * @since 1.0.0
	 *
	 * @return float|null Remaining amount, 0 if free shipping available, null if cannot determine.
	 */
	private static function get_remaining_amount(): ?float {
		// Return cached value if already calculated.
		if ( null !== self::$remaining_cache ) {
			return false === self::$remaining_cache ? null : self::$remaining_cache;
		}

		if ( ! WC()->cart || ! WC()->customer ) {
			self::$remaining_cache = false;
			return null;
		}

		$threshold = self::get_free_shipping_threshold();

		if ( null === $threshold ) {
			self::$remaining_cache = false;
			return null;
		}

		// Get cart subtotal for threshold calculation.
		// Use subtotal excluding tax for consistency with WooCommerce free shipping.
		$cart_total = self::get_cart_subtotal_for_threshold();

		$remaining = $threshold - $cart_total;
		$remaining = max( 0.0, $remaining );

		self::$remaining_cache = $remaining;

		return $remaining;
	}

	/**
	 * Get the free shipping threshold from shipping methods.
	 *
	 * @since 1.0.0
	 *
	 * @return float|null Threshold amount or null if not found.
	 */
	private static function get_free_shipping_threshold(): ?float {
		$packages = WC()->shipping()->get_packages();

		if ( empty( $packages ) ) {
			// Force calculate shipping if packages are empty.
			WC()->cart->calculate_shipping();
			$packages = WC()->shipping()->get_packages();
		}

		foreach ( $packages as $package ) {
			$shipping_zone = WC_Shipping_Zones::get_zone_matching_package( $package );
			$methods       = $shipping_zone->get_shipping_methods( true );

			foreach ( $methods as $method ) {
				if ( 'free_shipping' !== $method->id ) {
					continue;
				}

				// Check if method requires minimum amount.
				$requires = $method->get_option( 'requires' );

				if ( ! in_array( $requires, array( 'min_amount', 'either', 'both' ), true ) ) {
					continue;
				}

				$min_amount = $method->get_option( 'min_amount' );

				if ( is_numeric( $min_amount ) && $min_amount > 0 ) {
					return (float) $min_amount;
				}
			}
		}

		return null;
	}

	/**
	 * Get cart subtotal for threshold calculation.
	 *
	 * Matches WooCommerce free shipping calculation logic.
	 *
	 * @since 1.0.0
	 *
	 * @return float Cart subtotal.
	 */
	private static function get_cart_subtotal_for_threshold(): float {
		$cart = WC()->cart;

		// Check if prices include tax.
		$inc_tax = 'incl' === get_option( 'woocommerce_tax_display_cart' );

		if ( $inc_tax ) {
			$subtotal = $cart->get_subtotal() + $cart->get_subtotal_tax();
		} else {
			$subtotal = $cart->get_subtotal();
		}

		// Apply discount if coupons are applied.
		$subtotal -= $cart->get_discount_total();

		if ( $inc_tax ) {
			$subtotal -= $cart->get_discount_tax();
		}

		return max( 0.0, (float) $subtotal );
	}
}
