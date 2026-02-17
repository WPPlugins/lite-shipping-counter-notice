<?php
/**
 * WooCommerce Blocks Integration class.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.0
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * Class LSCN_Blocks_Integration
 *
 * Integrates the plugin with WooCommerce Blocks.
 *
 * @since 1.0.0
 */
final class LSCN_Blocks_Integration implements IntegrationInterface {

	/**
	 * The name of the integration.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'lite-shipping-counter-notice';
	}

	/**
	 * When called invokes any initialization/setup for the integration.
	 */
	public function initialize(): void {
		$this->register_block_frontend_scripts();
	}

	/**
	 * Register the Store API extension.
	 *
	 * This is called via woocommerce_blocks_loaded hook to ensure
	 * the extension is available for all Store API requests.
	 *
	 * @return void
	 */
	public static function register_store_api_extension(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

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
	 * Get extension data for the cart endpoint.
	 *
	 * This is called on every cart request and returns zone-specific data.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_cart_extension_data(): array {
		$threshold = self::get_free_shipping_threshold_for_customer();

		return array(
			'threshold'            => $threshold,
			'hasFreeShippingSetup' => null !== $threshold,
		);
	}

	/**
	 * Get schema for the cart extension data.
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
			'hasFreeShippingSetup' => array(
				'description' => 'Whether free shipping with min amount is configured for current zone',
				'type'        => 'boolean',
				'readonly'    => true,
			),
		);
	}

	/**
	 * Get free shipping threshold for the current customer's zone.
	 *
	 * @return float|null Threshold or null if not available for this zone.
	 */
	private static function get_free_shipping_threshold_for_customer(): ?float {
		if ( ! WC()->cart || ! WC()->customer ) {
			return null;
		}

		// Build package from current customer data to ensure we get the correct zone.
		$customer = WC()->customer;

		$destination = array(
			'country'   => $customer->get_shipping_country(),
			'state'     => $customer->get_shipping_state(),
			'postcode'  => $customer->get_shipping_postcode(),
			'city'      => $customer->get_shipping_city(),
			'address'   => $customer->get_shipping_address(),
			'address_2' => $customer->get_shipping_address_2(),
		);

		// If no country set, try billing address.
		if ( empty( $destination['country'] ) ) {
			$destination['country']  = $customer->get_billing_country();
			$destination['state']    = $customer->get_billing_state();
			$destination['postcode'] = $customer->get_billing_postcode();
		}

		// Still no country? Can't determine zone.
		if ( empty( $destination['country'] ) ) {
			return null;
		}

		// Create a package to match against shipping zones.
		$package = array(
			'destination' => $destination,
			'contents'    => WC()->cart->get_cart(),
		);

		// Get the zone matching this package.
		$zone   = WC_Shipping_Zones::get_zone_matching_package( $package );
		$methods = $zone->get_shipping_methods( true );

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
				return (float) $min_amount;
			}
		}

		return null;
	}

	/**
	 * Returns an array of script handles to enqueue in the frontend context.
	 *
	 * @return string[]
	 */
	public function get_script_handles(): array {
		return array( 'lscn-blocks-frontend' );
	}

	/**
	 * Returns an array of script handles to enqueue in the editor context.
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles(): array {
		return array();
	}

	/**
	 * An array of key, value pairs of data made available to the block on the client side.
	 *
	 * @return array<string,mixed>
	 */
	public function get_script_data(): array {
		return self::get_settings_data();
	}

	/**
	 * Get settings data for current language.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,mixed>
	 */
	public static function get_settings_data(): array {
		$settings = LSCN_Settings::get_all();

		return array(
			'enabled'        => ! empty( $settings['enabled'] ),
			'showCart'       => ! empty( $settings['show_cart'] ),
			'showCheckout'   => ! empty( $settings['show_checkout'] ),
			'noticeText'     => $settings['notice_text'] ?? '',
			'disableStyling' => ! empty( $settings['disable_styling'] ),
			'bgColor'        => $settings['bg_color'] ?? '',
			'textColor'      => $settings['text_color'] ?? '',
			'rounded'        => ! empty( $settings['rounded'] ),
		);
	}

	/**
	 * Register scripts for blocks frontend.
	 *
	 * @return void
	 */
	private function register_block_frontend_scripts(): void {
		// Register checkout blocks script (existing).
		$this->register_checkout_blocks_script();
		
		// Register cart blocks script (new).
		$this->register_cart_blocks_script();
	}

	/**
	 * Register script for checkout blocks.
	 *
	 * @return void
	 */
	private function register_checkout_blocks_script(): void {
		$asset_path = LSCN_PLUGIN_DIR . 'assets/build/blocks-frontend.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset = include $asset_path;

		// Add WooCommerce Blocks dependencies (externals in webpack).
		$dependencies   = $asset['dependencies'] ?? array();
		$dependencies[] = 'wc-blocks-checkout';
		$dependencies[] = 'wc-blocks-data-store';
		$dependencies[] = 'wc-price-format';
		$dependencies[] = 'wc-blocks-components';
		$dependencies[] = 'wc-settings';

		wp_register_script(
			'lscn-blocks-frontend',
			LSCN_PLUGIN_URL . 'assets/build/blocks-frontend.js',
			array_unique( $dependencies ),
			$asset['version'] ?? LSCN_VERSION,
			true
		);

		// Enqueue checkout blocks script when needed.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_checkout_blocks_script' ) );
	}

	/**
	 * Register script for cart blocks.
	 *
	 * @return void
	 */
	private function register_cart_blocks_script(): void {
		$asset_path = LSCN_PLUGIN_DIR . 'assets/build/cart-blocks.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset = include $asset_path;

		// Add WooCommerce Blocks dependencies.
		$dependencies   = $asset['dependencies'] ?? array();
		$dependencies[] = 'wc-blocks-data-store';
		$dependencies[] = 'wc-price-format';
		$dependencies[] = 'wc-blocks-components';
		$dependencies[] = 'wc-settings';

		wp_register_script(
			'lscn-cart-blocks',
			LSCN_PLUGIN_URL . 'assets/build/cart-blocks.js',
			array_unique( $dependencies ),
			$asset['version'] ?? LSCN_VERSION,
			true
		);

		// Enqueue cart blocks script when needed.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_cart_blocks_script' ) );
	}

	/**
	 * Maybe enqueue cart blocks script.
	 *
	 * @since 1.0.0
	 */
	public static function maybe_enqueue_cart_blocks_script(): void {
		$settings = LSCN_Settings::get_all();
		
		// Only enqueue if cart blocks are enabled.
		if ( empty( $settings['enabled'] ) || empty( $settings['show_cart'] ) ) {
			return;
		}

		$should_enqueue = false;

		// Check if we're on a page with cart block.
		if ( function_exists( 'has_block' ) ) {
			global $post;
			if ( $post && has_block( 'woocommerce/cart', $post ) ) {
				$should_enqueue = true;
			}
		}
		
		// Also check if we're on the cart page (fallback).
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			$should_enqueue = true;
		}

		if ( $should_enqueue ) {
			wp_enqueue_script( 'lscn-cart-blocks' );
			
			// Localize script data for cart blocks.
			wp_localize_script(
				'lscn-cart-blocks',
				'lscnCartBlocksData',
				self::get_settings_data()
			);
		}
		}

	/**
	 * Maybe enqueue checkout blocks script.
	 *
	 * @since 1.0.0
	 */
	public static function maybe_enqueue_checkout_blocks_script(): void {
		$settings = LSCN_Settings::get_all();
		
		// Only enqueue if checkout blocks are enabled.
		if ( empty( $settings['enabled'] ) || empty( $settings['show_checkout'] ) ) {
			return;
		}

		$should_enqueue = false;

		// Check if we're on a page with checkout block.
		if ( function_exists( 'has_block' ) ) {
			global $post;
			if ( $post && has_block( 'woocommerce/checkout', $post ) ) {
				$should_enqueue = true;
			}
		}
		
		// Also check if we're on the checkout page (fallback).
		if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' ) ) {
			$should_enqueue = true;
		}

		if ( $should_enqueue ) {
			wp_enqueue_script( 'lscn-blocks-frontend' );
			
			// Localize script data for checkout blocks.
			wp_localize_script(
				'lscn-blocks-frontend',
				'lscnCheckoutBlocksData',
				self::get_settings_data()
			);
		}
	}
}
