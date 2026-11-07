<?php
/**
 * WooCommerce Blocks integration.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.3
 */

declare(strict_types=1);

namespace Bubuku\LiteShippingCounterNotice;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class BlocksIntegration
 *
 * Integrates the plugin with WooCommerce Blocks (cart and checkout block APIs).
 *
 * @since 1.0.3
 */
final class BlocksIntegration implements IntegrationInterface {

	/**
	 * Integration context.
	 *
	 * @var string
	 */
	private string $context;

	/**
	 * Whether frontend hooks have been registered for this request.
	 *
	 * @var bool
	 */
	private static bool $frontend_hooks_bootstrapped = false;

	/**
	 * Whether script handles have been registered for this request.
	 *
	 * @var bool
	 */
	private static bool $scripts_registered = false;

	/**
	 * Whether Store API extension data has been registered for this request.
	 *
	 * @var bool
	 */
	private static bool $store_api_extension_registered = false;

	/**
	 * Free shipping threshold cache for this request, keyed by shipping destination.
	 *
	 * The threshold only depends on the matched zone, so it is safe to reuse while
	 * the destination is unchanged. It must NOT be a single value: Store API batch
	 * requests can change the customer address between sub-responses.
	 *
	 * @var array<string,float|null>
	 */
	private static array $threshold_cache = array();

	/**
	 * Constructor.
	 *
	 * @param string $context Integration context (`cart` or `checkout`).
	 */
	public function __construct( string $context = 'checkout' ) {
		$this->context = 'cart' === $context ? 'cart' : 'checkout';
	}

	/**
	 * The name of the integration.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'lite-shipping-counter-notice-' . $this->context;
	}

	/**
	 * Initialization/setup for the integration.
	 */
	public function initialize(): void {
		self::bootstrap_frontend_hooks();
		self::register_frontend_scripts();
	}

	/**
	 * Bootstrap frontend hooks for cart and checkout block pages.
	 *
	 * Safe to call multiple times — guarded by a static flag.
	 */
	public static function bootstrap_frontend_hooks(): void {
		if ( self::$frontend_hooks_bootstrapped ) {
			return;
		}

		self::$frontend_hooks_bootstrapped = true;

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_checkout_blocks_script' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_cart_blocks_script' ) );
	}

	/**
	 * Register Store API extension for real-time cart data.
	 *
	 * Safe to call multiple times — guarded by a static flag.
	 */
	public static function register_store_api_extension(): void {
		if ( self::$store_api_extension_registered ) {
			return;
		}

		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		self::$store_api_extension_registered = true;

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'cart',
				'namespace'       => 'lite-shipping-counter-notice',
				'data_callback'   => array( __CLASS__, 'get_cart_extension_data' ),
				'schema_callback' => array( __CLASS__, 'get_cart_extension_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * Extension data for the cart endpoint (zone-specific shipping info).
	 *
	 * @return array<string,mixed>
	 */
	public static function get_cart_extension_data(): array {
		$threshold = self::get_free_shipping_threshold_for_cart();
		$remaining = null;

		if ( null !== $threshold ) {
			$remaining = self::get_remaining_amount_for_threshold( $threshold );
		}

		return array(
			'threshold'            => $threshold,
			'remaining'            => $remaining,
			'hasFreeShippingSetup' => null !== $threshold,
		);
	}

	/**
	 * Schema for the cart extension data.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_cart_extension_schema(): array {
		return array(
			'threshold'            => array(
				'description' => 'Free shipping threshold for current zone',
				'type'        => array( 'number', 'null' ),
				'readonly'    => true,
			),
			'remaining'            => array(
				'description' => 'Remaining amount to reach free shipping threshold',
				'type'        => array( 'number', 'null' ),
				'readonly'    => true,
			),
			'hasFreeShippingSetup' => array(
				'description' => 'Whether free shipping with min amount is configured for current zone',
				'type'        => 'boolean',
				'readonly'    => true,
			),
		);
	}

	/**
	 * Settings data array for JS consumption.
	 *
	 * @since 1.0.3
	 *
	 * @return array<string,mixed>
	 */
	public static function get_settings_data(): array {
		$settings  = Settings::get_all();
		$zone_data = self::get_cart_extension_data();

		return array(
			'enabled'              => ! empty( $settings['enabled'] ),
			'showCart'             => ! empty( $settings['show_cart'] ),
			'showMiniCart'         => ! empty( $settings['show_mini_cart'] ),
			'showCheckout'         => ! empty( $settings['show_checkout'] ),
			'showProductPage'      => ! empty( $settings['show_product_page'] ),
			'noticeText'           => $settings['notice_text'] ?? '',
			'disableStyling'       => ! empty( $settings['disable_styling'] ),
			'bgColor'              => $settings['bg_color'] ?? '',
			'textColor'            => $settings['text_color'] ?? '',
			'borderRadius'         => (int) ( $settings['border_radius'] ?? 8 ),
			'threshold'            => $zone_data['threshold'] ?? null,
			'remaining'            => $zone_data['remaining'] ?? null,
			'hasFreeShippingSetup' => ! empty( $zone_data['hasFreeShippingSetup'] ),
		);
	}

	/**
	 * Script handles to enqueue in the frontend context.
	 *
	 * @return string[]
	 */
	public function get_script_handles(): array {
		if ( ! $this->is_active_for_context() ) {
			return array();
		}

		if ( 'cart' === $this->context ) {
			return array( 'lscn-cart-blocks' );
		}

		return array( 'lscn-blocks-frontend' );
	}

	/**
	 * Script handles to enqueue in the editor context.
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles(): array {
		return array();
	}

	/**
	 * Key-value data made available to the block on the client side.
	 *
	 * @return array<string,mixed>
	 */
	public function get_script_data(): array {
		if ( ! $this->is_active_for_context() ) {
			return array( 'enabled' => false );
		}

		return self::get_settings_data();
	}

	/**
	 * Whether the notice is enabled and shown in this integration's context.
	 *
	 * Avoids loading the bundle (and computing shipping data) when the setting is off.
	 *
	 * @return bool
	 */
	private function is_active_for_context(): bool {
		$settings = Settings::get_all();
		$location = 'cart' === $this->context ? 'show_cart' : 'show_checkout';

		return ! empty( $settings['enabled'] ) && ! empty( $settings[ $location ] );
	}

	/**
	 * Maybe enqueue the cart blocks script.
	 */
	public static function maybe_enqueue_cart_blocks_script(): void {
		self::register_frontend_scripts();

		$settings = Settings::get_all();

		if ( empty( $settings['enabled'] ) || empty( $settings['show_cart'] ) ) {
			return;
		}

		if ( ! wp_script_is( 'lscn-cart-blocks', 'registered' ) ) {
			return;
		}

		$should_enqueue = false;

		if ( function_exists( 'has_block' ) ) {
			global $post;
			if ( $post && has_block( 'woocommerce/cart', $post ) ) {
				$should_enqueue = true;
			}
		}

		if ( $should_enqueue ) {
			wp_enqueue_script( 'lscn-cart-blocks' );
			wp_localize_script( 'lscn-cart-blocks', 'lscnCartBlocksData', self::get_settings_data() );
		}
	}

	/**
	 * Maybe enqueue the checkout blocks script.
	 */
	public static function maybe_enqueue_checkout_blocks_script(): void {
		self::register_frontend_scripts();

		$settings = Settings::get_all();

		if ( empty( $settings['enabled'] ) || empty( $settings['show_checkout'] ) ) {
			return;
		}

		if ( ! wp_script_is( 'lscn-blocks-frontend', 'registered' ) ) {
			return;
		}

		$should_enqueue = false;

		if ( function_exists( 'has_block' ) ) {
			global $post;
			if ( $post && has_block( 'woocommerce/checkout', $post ) ) {
				$should_enqueue = true;
			}
		}

		if ( $should_enqueue ) {
			wp_enqueue_script( 'lscn-blocks-frontend' );
			wp_localize_script( 'lscn-blocks-frontend', 'lscnCheckoutBlocksData', self::get_settings_data() );
		}
	}

	/**
	 * Register frontend scripts (idempotent).
	 */
	private static function register_frontend_scripts(): void {
		if ( self::$scripts_registered ) {
			return;
		}

		self::$scripts_registered = true;

		self::register_checkout_blocks_script();
		self::register_cart_blocks_script();
	}

	/**
	 * Register the checkout blocks script handle.
	 */
	private static function register_checkout_blocks_script(): void {
		$asset_path = LSCN_PATH . 'assets/build/blocks-frontend.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset        = include $asset_path;
		$dependencies = $asset['dependencies'] ?? array();

		$dependencies[] = 'wc-blocks-checkout';
		$dependencies[] = 'wc-blocks-data-store';
		$dependencies[] = 'wc-price-format';
		$dependencies[] = 'wc-blocks-components';
		$dependencies[] = 'wc-settings';

		wp_register_script(
			'lscn-blocks-frontend',
			LSCN_URL . 'assets/build/blocks-frontend.js',
			array_unique( $dependencies ),
			$asset['version'] ?? LSCN_VERSION,
			true
		);
	}

	/**
	 * Register the cart blocks script handle.
	 */
	private static function register_cart_blocks_script(): void {
		$asset_path = LSCN_PATH . 'assets/build/cart-blocks.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset        = include $asset_path;
		$dependencies = $asset['dependencies'] ?? array();

		$dependencies[] = 'wc-blocks-data-store';
		$dependencies[] = 'wc-price-format';
		$dependencies[] = 'wc-blocks-components';
		$dependencies[] = 'wc-settings';

		wp_register_script(
			'lscn-cart-blocks',
			LSCN_URL . 'assets/build/cart-blocks.js',
			array_unique( $dependencies ),
			$asset['version'] ?? LSCN_VERSION,
			true
		);
	}

	/**
	 * Get free shipping threshold from the current cart's shipping packages.
	 *
	 * @return float|null Threshold or null if not available for this zone.
	 */
	private static function get_free_shipping_threshold_for_cart(): ?float {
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

		if ( array_key_exists( $cache_key, self::$threshold_cache ) ) {
			return self::$threshold_cache[ $cache_key ];
		}

		self::$threshold_cache[ $cache_key ] = null;

		foreach ( $packages as $package ) {
			$shipping_zone = \WC_Shipping_Zones::get_zone_matching_package( $package );
			$methods       = $shipping_zone->get_shipping_methods( true );

			foreach ( $methods as $method ) {
				if ( 'free_shipping' !== $method->id ) {
					continue;
				}

				$requires = $method->get_option( 'requires' );

				if ( ! in_array( $requires, array( 'min_amount', 'either', 'both' ), true ) ) {
					continue;
				}

				$min_amount = $method->get_option( 'min_amount' );

				if ( is_numeric( $min_amount ) && $min_amount > 0 ) {
					self::$threshold_cache[ $cache_key ] = (float) $min_amount;
					return self::$threshold_cache[ $cache_key ];
				}
			}
		}

		return null;
	}

	/**
	 * Calculate remaining amount for a given threshold.
	 *
	 * @param float $threshold Free shipping threshold.
	 * @return float Remaining amount (minimum 0).
	 */
	private static function get_remaining_amount_for_threshold( float $threshold ): float {
		$cart_total = self::get_cart_subtotal_for_threshold();
		$remaining  = $threshold - $cart_total;

		return max( 0.0, $remaining );
	}

	/**
	 * Get cart subtotal adjusted for tax and discounts (matches WC free shipping logic).
	 *
	 * @return float
	 */
	private static function get_cart_subtotal_for_threshold(): float {
		$cart = WC()->cart;

		if ( ! $cart ) {
			return 0.0;
		}

		$inc_tax = 'incl' === get_option( 'woocommerce_tax_display_cart' );

		if ( $inc_tax ) {
			$subtotal = $cart->get_subtotal() + $cart->get_subtotal_tax();
		} else {
			$subtotal = $cart->get_subtotal();
		}

		$subtotal -= $cart->get_discount_total();

		if ( $inc_tax ) {
			$subtotal -= $cart->get_discount_tax();
		}

		return max( 0.0, (float) $subtotal );
	}
}
