<?php
/**
 * Free shipping data (threshold, subtotal, remaining amount).
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.7
 */

declare(strict_types=1);

namespace Bubuku\LiteShippingCounterNotice;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class ShippingData
 *
 * Single source of truth for the free shipping calculation. Shared by the classic
 * notice (`Frontend\Notice`) and the Blocks Store API extension (`BlocksIntegration`).
 * Mirrors `WC_Shipping_Free_Shipping::is_available()`.
 *
 * @since 1.0.7
 */
final class ShippingData {

	/**
	 * Zone rule cache for this request, keyed by shipping destination.
	 *
	 * The rule only depends on the matched zone, so it is safe to reuse while the
	 * destination is unchanged. It must NOT be a single value: Store API batch
	 * requests (`/wc/store/v1/batch`) can change the customer address between
	 * sub-responses. The remaining amount is never cached.
	 *
	 * @var array<string,array{threshold:float,requires:string,ignore_discounts:bool}|null>
	 */
	private static array $rule_cache = array();

	/**
	 * Get the full free shipping state for the current cart.
	 *
	 * - `threshold`    Free shipping minimum amount (null = nothing to show).
	 * - `remaining`    Amount left to unlock free shipping; 0.0 if already unlocked;
	 *                  null if it cannot be determined or must not be shown.
	 * - `subtotal`     Cart amount compared against the threshold.
	 * - `needs_coupon` The method requires a free shipping coupon AND the minimum
	 *                  amount (`both`) and no such coupon is applied yet.
	 *
	 * @since 1.0.7
	 *
	 * @return array{threshold:float|null,remaining:float|null,subtotal:float,needs_coupon:bool}
	 */
	public static function get_state(): array {
		$state = array(
			'threshold'    => null,
			'remaining'    => null,
			'subtotal'     => 0.0,
			'needs_coupon' => false,
		);

		if ( ! WC()->cart ) {
			return $state;
		}

		$rule = self::get_zone_rule();

		/**
		 * Filters the free shipping threshold.
		 *
		 * @since 1.0.7
		 *
		 * @param float|null $threshold Threshold detected in the shipping zone, or null.
		 */
		$threshold = apply_filters( 'lscn_free_shipping_threshold', $rule['threshold'] ?? null );

		if ( ! is_numeric( $threshold ) || (float) $threshold <= 0 ) {
			return $state;
		}

		$threshold  = (float) $threshold;
		$requires   = $rule['requires'] ?? 'min_amount';
		$subtotal   = self::get_cart_subtotal( $rule['ignore_discounts'] ?? false );
		$has_coupon = self::has_free_shipping_coupon();

		$state['threshold'] = $threshold;
		$state['subtotal']  = $subtotal;

		// `both`: the amount alone does not unlock free shipping, so no counter until the coupon is in.
		if ( 'both' === $requires && ! $has_coupon ) {
			$state['needs_coupon'] = true;
			return $state;
		}

		// `either`: a free shipping coupon already unlocks it.
		if ( 'either' === $requires && $has_coupon ) {
			$remaining = 0.0;
		} else {
			$remaining = max( 0.0, round( $threshold - $subtotal, wc_get_price_decimals() ) );
		}

		/**
		 * Filters the amount remaining to unlock free shipping.
		 *
		 * @since 1.0.7
		 *
		 * @param float $remaining Remaining amount (0 when already unlocked).
		 * @param float $threshold Free shipping threshold.
		 * @param float $subtotal  Cart amount compared against the threshold.
		 */
		$remaining = apply_filters( 'lscn_remaining_amount', $remaining, $threshold, $subtotal );

		$state['remaining'] = is_numeric( $remaining ) ? max( 0.0, (float) $remaining ) : 0.0;

		return $state;
	}

	/**
	 * Cart amount compared against the free shipping minimum.
	 *
	 * Same maths as `WC_Shipping_Free_Shipping::is_available()`: displayed subtotal,
	 * minus the discount tax when prices include tax, minus the discounts unless the
	 * method ignores them, rounded to the store's price decimals.
	 *
	 * @since 1.0.7
	 *
	 * @param bool $ignore_discounts Whether the method's "apply minimum order rule before coupon discount" is on.
	 * @return float Cart amount (never negative).
	 */
	public static function get_cart_subtotal( bool $ignore_discounts = false ): float {
		$cart = WC()->cart;

		if ( ! $cart ) {
			return 0.0;
		}

		$inc_tax = method_exists( $cart, 'display_prices_including_tax' )
			? (bool) $cart->display_prices_including_tax()
			: 'incl' === get_option( 'woocommerce_tax_display_cart' );

		$total = (float) $cart->get_subtotal();

		if ( $inc_tax ) {
			$total += (float) $cart->get_subtotal_tax();
			$total -= (float) $cart->get_discount_tax();
		}

		if ( ! $ignore_discounts ) {
			$total -= (float) $cart->get_discount_total();
		}

		return max( 0.0, round( $total, wc_get_price_decimals() ) );
	}

	/**
	 * Whether a coupon granting free shipping is applied to the cart.
	 *
	 * @since 1.0.7
	 *
	 * @return bool
	 */
	public static function has_free_shipping_coupon(): bool {
		$cart = WC()->cart;

		if ( ! $cart ) {
			return false;
		}

		foreach ( (array) $cart->get_coupons() as $coupon ) {
			if ( is_object( $coupon ) && method_exists( $coupon, 'get_free_shipping' ) && $coupon->get_free_shipping() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Free shipping rule of the zone matched by the current shipping packages.
	 *
	 * @since 1.0.7
	 *
	 * @return array{threshold:float,requires:string,ignore_discounts:bool}|null Null when no usable method.
	 */
	private static function get_zone_rule(): ?array {
		if ( ! WC()->cart || ! WC()->shipping() ) {
			return null;
		}

		$packages  = lscn_get_shipping_packages();
		$cache_key = md5(
			(string) wp_json_encode(
				array_map(
					static fn( $package ) => $package['destination'] ?? array(),
					$packages
				)
			)
		);

		if ( ! array_key_exists( $cache_key, self::$rule_cache ) ) {
			self::$rule_cache[ $cache_key ] = self::find_zone_rule( $packages );
		}

		return self::$rule_cache[ $cache_key ];
	}

	/**
	 * Find the first free shipping method with a minimum amount in the matched zone.
	 *
	 * @since 1.0.7
	 *
	 * @param array[] $packages Shipping packages.
	 * @return array{threshold:float,requires:string,ignore_discounts:bool}|null
	 */
	private static function find_zone_rule( array $packages ): ?array {
		foreach ( $packages as $package ) {
			$shipping_zone = \WC_Shipping_Zones::get_zone_matching_package( $package );
			$methods       = $shipping_zone->get_shipping_methods( true );

			foreach ( $methods as $method ) {
				if ( 'free_shipping' !== $method->id ) {
					continue;
				}

				$requires = (string) $method->get_option( 'requires' );

				// `coupon` only: there is no amount to count towards.
				if ( ! in_array( $requires, array( 'min_amount', 'either', 'both' ), true ) ) {
					continue;
				}

				$min_amount = $method->get_option( 'min_amount' );

				if ( is_numeric( $min_amount ) && $min_amount > 0 ) {
					return array(
						'threshold'        => (float) $min_amount,
						'requires'         => $requires,
						'ignore_discounts' => 'yes' === $method->get_option( 'ignore_discounts' ),
					);
				}
			}
		}

		return null;
	}
}
