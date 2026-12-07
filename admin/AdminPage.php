<?php
/**
 * Admin settings page.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.3
 */

declare(strict_types=1);

namespace Bubuku\LiteShippingCounterNotice\Admin;

use Bubuku\LiteShippingCounterNotice\Settings;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class AdminPage
 *
 * Registers the WooCommerce submenu page, enqueues admin assets, and renders the React root.
 *
 * @since 1.0.3
 */
final class AdminPage {

	/**
	 * Hook suffix returned by add_submenu_page (used to scope asset loading).
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Register the WooCommerce submenu page.
	 *
	 * Stores the hook suffix so enqueue_assets() can limit loading to this page only.
	 *
	 * @since 1.0.3
	 */
	public function register_menu(): void {
		$this->hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'Free Shipping Notice', 'lite-shipping-counter-notice' ),
			__( 'Free Shipping Notice', 'lite-shipping-counter-notice' ),
			'manage_woocommerce',
			'lscn-settings',
			array( $this, 'render' )
		);
	}

	/**
	 * Register settings via WordPress Settings API (required for REST show_in_rest).
	 *
	 * @since 1.0.3
	 */
	public function register_settings(): void {
		register_setting(
			'lscn_settings_group',
			'lscn_settings',
			array(
				'type'              => 'object',
				'default'           => Settings::defaults(),
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
			)
		);
	}

	/**
	 * Enqueue admin scripts and styles (only on the plugin settings page).
	 *
	 * @since 1.0.3
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		$asset_file = LSCN_PATH . 'assets/build/admin.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			$asset = array(
				'dependencies' => array( 'wp-element', 'wp-components', 'wp-api-fetch' ),
				'version'      => LSCN_VERSION,
			);
		} else {
			$asset = include $asset_file;
		}

		wp_enqueue_script(
			'lscn-admin',
			LSCN_URL . 'assets/build/admin.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_set_script_translations( 'lscn-admin', 'lite-shipping-counter-notice', LSCN_PATH . 'languages' );

		wp_enqueue_style(
			'lscn-admin',
			LSCN_URL . 'assets/build/style-admin.css',
			array( 'wp-components' ),
			$asset['version']
		);

		wp_add_inline_script(
			'lscn-admin',
			'window.LscnAdmin = ' . wp_json_encode(
				array(
					'settings'     => Settings::get_all( false ),
					'defaults'     => Settings::defaults(),
					'rest_nonce'   => wp_create_nonce( 'wp_rest' ),
					'current_lang' => sanitize_key( lscn_get_current_language() ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Render the settings page container (React mounts into #lscn-app).
	 *
	 * @since 1.0.3
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		echo wp_kses_post( '<div id="lscn-app"></div>' );
	}
}
