<?php
/**
 * Frontend notice class.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.3
 */

declare(strict_types=1);

namespace Bubuku\LiteShippingCounterNotice\Frontend;

use Bubuku\LiteShippingCounterNotice\Settings;
use Bubuku\LiteShippingCounterNotice\ShippingData;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class Notice
 *
 * Handles frontend notice rendering for shortcode cart/checkout pages.
 *
 * @since 1.0.3
 */
final class Notice {

	/**
	 * Initialize frontend hooks.
	 *
	 * Handles shortcode checkout only. Blocks checkout is handled
	 * by BlocksIntegration via WooCommerce Blocks API.
	 *
	 * @since 1.0.3
	 */
	public static function init_frontend(): void {
		add_action( 'wp', array( __CLASS__, 'maybe_hook' ), 20 );
		add_filter( 'woocommerce_update_order_review_fragments', array( __CLASS__, 'inject_notice_in_payment_fragment' ) );
	}

	/**
	 * Conditionally add render hooks based on current page.
	 *
	 * @since 1.0.3
	 */
	public static function maybe_hook(): void {
		if ( ! function_exists( 'is_cart' ) || ! function_exists( 'is_checkout' ) ) {
			return;
		}

		$settings = Settings::get_all();

		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		if ( ! empty( $settings['show_cart'] ) && is_cart() ) {
			add_action( 'woocommerce_proceed_to_checkout', array( __CLASS__, 'render' ), 10 );
		}

		// Hook inside .woocommerce-checkout-payment which is updated via AJAX fragment.
		if ( ! empty( $settings['show_checkout'] ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' ) ) {
			add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'render' ), 10 );
		}
	}

	/**
	 * Inject notice into the payment fragment for AJAX updates (shortcode checkout).
	 *
	 * @since 1.0.3
	 *
	 * @param array $fragments Existing fragments.
	 * @return array Modified fragments.
	 */
	public static function inject_notice_in_payment_fragment( array $fragments ): array {
		$settings = Settings::get_all();

		if ( empty( $settings['show_checkout'] ) || empty( $settings['enabled'] ) ) {
			return $fragments;
		}

		if ( ! isset( $fragments['.woocommerce-checkout-payment'] ) ) {
			return $fragments;
		}

		ob_start();
		self::render();
		$notice_html = ob_get_clean();

		if ( empty( $notice_html ) ) {
			return $fragments;
		}

		// Insert before the place-order button, whatever other attributes/classes it has.
		$updated_fragment = preg_replace_callback(
			'/<button\b[^>]*\bid=["\']place_order["\']/i',
			static fn( array $matches ): string => $notice_html . $matches[0],
			$fragments['.woocommerce-checkout-payment'],
			1
		);

		if ( ! is_string( $updated_fragment ) ) {
			return $fragments;
		}

		if ( $updated_fragment === $fragments['.woocommerce-checkout-payment'] ) {
			return $fragments;
		}

		$fragments['.woocommerce-checkout-payment'] = $updated_fragment;

		return $fragments;
	}

	/**
	 * Render the notice if conditions are met.
	 *
	 * @since 1.0.3
	 */
	public static function render(): void {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$settings = Settings::get_all();

		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$remaining = ShippingData::get_state()['remaining'];

		if ( null === $remaining || $remaining <= 0 ) {
			return;
		}

		$amount_html = wc_price( $remaining );

		/**
		 * Filters the notice text before `%%amount%%` is replaced.
		 *
		 * @since 1.0.7
		 *
		 * @param string              $text     Notice text (translated default if none was saved).
		 * @param array<string,mixed> $settings Plugin settings.
		 */
		$text = (string) apply_filters( 'lscn_notice_text', Settings::get_notice_text( $settings ), $settings );

		// Text is escaped first; only the wc_price() markup is injected afterwards.
		$message = str_replace( '%%amount%%', '<b>' . $amount_html . '</b>', esc_html( $text ) );

		// --- DESIGN ZONE ---
		// Este bloque define el estilo visual del notice clásico (shortcode).
		// Cualquier cambio de diseño (colores, padding, border-radius, SVG arrow)
		// debe replicarse también en los dos componentes de bloques Gutenberg:
		//   - assets/src/js/public/blocks-frontend/index.js  (checkout block)
		//   - assets/src/js/public/cart-blocks/index.js      (cart block)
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

			// Icon on the left, text on the right (themes may make svg display:block).
			$styles[] = 'display:flex';
			$styles[] = 'align-items:center';
			$styles[] = 'padding:10px 18px';
			$styles[] = 'margin:0 0 20px 0';

			$border_radius = isset( $settings['border_radius'] ) ? (int) $settings['border_radius'] : 0;
			if ( $border_radius > 0 ) {
				$styles[] = 'border-radius:' . $border_radius . 'px';
			}

			if ( ! empty( $styles ) ) {
				$style_attr = implode( ';', $styles );
			}
		}

		$arrow_svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1" aria-hidden="true" style="display:inline-block;width:1.5rem;height:1.5rem;margin-right:6px;vertical-align:middle;flex-shrink:0"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M6.5 7.5a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M3 6v5.172a2 2 0 0 0 .586 1.414l7.71 7.71a2.41 2.41 0 0 0 3.408 0l5.592 -5.592a2.41 2.41 0 0 0 0 -3.408l-7.71 -7.71a2 2 0 0 0 -1.414 -.586h-5.172a3 3 0 0 0 -3 3"/></svg>';

		$allowed_svg = array(
			'svg'  => array(
				'viewbox'         => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'stroke-width'    => true,
				'aria-hidden'     => true,
				'style'           => true,
			),
			'path' => array(
				'stroke' => true,
				'd'      => true,
				'fill'   => true,
			),
		);

		$html = sprintf(
			'<div class="lscn-notice" role="status" data-remaining="%s"%s>%s<span class="lscn-notice__text">%s</span></div>',
			esc_attr( number_format( $remaining, 2, '.', '' ) ),
			$style_attr ? sprintf( ' style="%s"', esc_attr( $style_attr ) ) : '',
			wp_kses( $arrow_svg, $allowed_svg ),
			wp_kses(
				$message,
				array(
					'b'    => array(),
					'bdi'  => array(),
					'span' => array( 'class' => true ),
				)
			)
		);

		/**
		 * Filters the final HTML of the classic notice.
		 *
		 * The returned markup is printed as is: escape anything you add.
		 *
		 * @since 1.0.7
		 *
		 * @param string              $html      Notice HTML.
		 * @param array<string,mixed> $settings  Plugin settings.
		 * @param float               $remaining Amount left to unlock free shipping.
		 */
		$html = (string) apply_filters( 'lscn_notice_html', $html, $settings, $remaining );

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts; filter output is the developer's responsibility.
	}
}
