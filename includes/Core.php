<?php
/**
 * Plugin core orchestrator.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.3
 */

declare(strict_types=1);

namespace Bubuku\LiteShippingCounterNotice;

use Bubuku\LiteShippingCounterNotice\Admin\Admin;
use Bubuku\LiteShippingCounterNotice\Frontend\Notice;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class Core
 *
 * Registers all plugin hooks and boots subsystems.
 *
 * @since 1.0.3
 */
final class Core {

	/**
	 * Boot the plugin.
	 *
	 * @since 1.0.3
	 */
	public function run(): void {
		$this->register_rest_routes();
		$this->register_blocks_integration();

		if ( is_admin() ) {
			add_action( 'admin_init', array( Settings::class, 'maybe_migrate_settings' ) );
			( new Admin() )->register();
		} else {
			$this->maybe_init_frontend();
		}
	}

	/**
	 * Register REST API routes on rest_api_init.
	 *
	 * @since 1.0.3
	 */
	private function register_rest_routes(): void {
		add_action( 'rest_api_init', array( RestController::class, 'register_routes' ) );
	}

	/**
	 * Register WooCommerce Blocks integration hooks.
	 *
	 * @since 1.0.3
	 */
	private function register_blocks_integration(): void {
		add_action(
			'woocommerce_blocks_checkout_block_registration',
			static function ( $integration_registry ) {
				$integration_registry->register( new BlocksIntegration( 'checkout' ) );
			}
		);

		add_action(
			'woocommerce_blocks_cart_block_registration',
			static function ( $integration_registry ) {
				$integration_registry->register( new BlocksIntegration( 'cart' ) );
			}
		);

		// The top-level bootstrap registers on woocommerce_blocks_loaded early.
		// This direct call is a fallback for requests where Blocks are already
		// loaded before Core boots.
		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			BlocksIntegration::bootstrap_frontend_hooks();
			BlocksIntegration::register_store_api_extension();
		}
	}

	/**
	 * Initialize frontend notice hooks.
	 *
	 * The `enabled` setting is checked later (on `wp` / at render time): at
	 * `plugins_loaded` multilingual plugins have not resolved the language yet,
	 * so reading per-language settings here could pick the wrong language.
	 *
	 * @since 1.0.3
	 */
	private function maybe_init_frontend(): void {
		Notice::init_frontend();
	}
}
