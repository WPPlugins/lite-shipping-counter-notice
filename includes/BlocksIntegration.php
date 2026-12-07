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
		$state = ShippingData::get_state();

		return array(
			'threshold'            => $state['threshold'],
			'remaining'            => $state['remaining'],
			'hasFreeShippingSetup' => null !== $state['threshold'],
			'needsCoupon'          => $state['needs_coupon'],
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
			'needsCoupon'          => array(
				'description' => 'Whether a free shipping coupon is required (and not applied yet) besides the minimum amount',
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
			'noticeText'           => Settings::get_notice_text( $settings ),
			'disableStyling'       => ! empty( $settings['disable_styling'] ),
			'bgColor'              => $settings['bg_color'] ?? '',
			'textColor'            => $settings['text_color'] ?? '',
			'borderRadius'         => (int) ( $settings['border_radius'] ?? 8 ),
			'threshold'            => $zone_data['threshold'] ?? null,
			'remaining'            => $zone_data['remaining'] ?? null,
			'hasFreeShippingSetup' => ! empty( $zone_data['hasFreeShippingSetup'] ),
			'needsCoupon'          => ! empty( $zone_data['needsCoupon'] ),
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

		wp_set_script_translations( 'lscn-blocks-frontend', 'lite-shipping-counter-notice', LSCN_PATH . 'languages' );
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

		wp_set_script_translations( 'lscn-cart-blocks', 'lite-shipping-counter-notice', LSCN_PATH . 'languages' );
	}
}
