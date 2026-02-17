<?php
/**
 * Plugin Name:       Lite Shipping Counter & Notice
 * Plugin URI:        https://wordpress.org/plugins/lite-shipping-counter-notice/
 * Description:       Lightweight notice for WooCommerce that shows how much is left to unlock free shipping.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Bubuku
 * Author URI:        https://www.bubuku.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lite-shipping-counter-notice
 * Domain Path:       /languages
 *
 * WC requires at least: 7.0
 * WC tested up to:      9.5
 *
 * @package LiteShippingCounterNotice
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Plugin constants.
 */
define( 'LSCN_VERSION', '1.0.1' );
define( 'LSCN_FILE', __FILE__ );
define( 'LSCN_PATH', plugin_dir_path( __FILE__ ) );
define( 'LSCN_URL', plugin_dir_url( __FILE__ ) );
define( 'LSCN_BASENAME', plugin_basename( __FILE__ ) );
define( 'LSCN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LSCN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'LSCN_PLUGIN_NAME', 'Lite Shipping Counter & Notice' );
define( 'LSCN_MIN_WC_VERSION', '7.0.0' );

/**
 * Check WooCommerce requirements.
 *
 * @since 1.0.0
 *
 * @return bool Whether requirements are met.
 */
function lscn_wc_meets_requirements(): bool {
	return class_exists( 'WooCommerce' )
		&& defined( 'WC_VERSION' )
		&& version_compare( WC_VERSION, LSCN_MIN_WC_VERSION, '>=' );
}

/**
 * Get WooCommerce requirement message.
 *
 * @since 1.0.0
 *
 * @return string Safe HTML message.
 */
function lscn_get_wc_requirement_message(): string {
	$install_url = admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' );
	$plugins_url = admin_url( 'plugins.php' );

	$message = sprintf(
		/* translators: 1: plugin name, 2: WooCommerce, 3: minimum WooCommerce version. */
		__( '%1$s requires %2$s version %3$s or higher to be installed and active.', 'lite-shipping-counter-notice' ),
		'<strong>' . esc_html( LSCN_PLUGIN_NAME ) . '</strong>',
		'<strong>' . esc_html__( 'WooCommerce', 'lite-shipping-counter-notice' ) . '</strong>',
		esc_html( LSCN_MIN_WC_VERSION )
	);

	$links = sprintf(
		'<a href="%1$s">%2$s</a> | <a href="%3$s">%4$s</a>',
		esc_url( $install_url ),
		esc_html__( 'Install WooCommerce', 'lite-shipping-counter-notice' ),
		esc_url( $plugins_url ),
		esc_html__( 'Return to Plugins', 'lite-shipping-counter-notice' )
	);

	return wp_kses(
		$message . ' ' . $links,
		array(
			'strong' => array(),
			'a'      => array(
				'href' => array(),
			),
		)
	);
}

/**
 * Activation hook: block activation without WooCommerce.
 *
 * @since 1.0.0
 *
 * @return void
 */
function lscn_activate(): void {
	if ( lscn_wc_meets_requirements() ) {
		return;
	}

	wp_die(
		wp_kses_post( lscn_get_wc_requirement_message() ),
		esc_html__( 'Plugin activation failed', 'lite-shipping-counter-notice' ),
		array( 'back_link' => true )
	);
}
register_activation_hook( __FILE__, 'lscn_activate' );

/**
 * Runtime check: deactivate if WooCommerce is missing.
 *
 * @since 1.0.0
 *
 * @return void
 */
function lscn_runtime_check(): void {
	if ( lscn_wc_meets_requirements() ) {
		return;
	}

	if ( current_user_can( 'activate_plugins' ) ) {
		deactivate_plugins( LSCN_BASENAME );
		unset( $_GET['activate'] );
	}

	add_action( 'admin_notices', 'lscn_woocommerce_missing_notice' );
}
add_action( 'admin_init', 'lscn_runtime_check' );

/**
 * Load plugin functionality when requirements are met.
 *
 * @since 1.0.0
 *
 * @return void
 */
function lscn_load_plugin(): void {
	if ( ! lscn_wc_meets_requirements() ) {
		return;
	}

	// Declare HPOS compatibility.
	add_action(
		'before_woocommerce_init',
		function () {
			if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			}
		}
	);

	// Load plugin files.
	require_once LSCN_PATH . 'includes/helpers.php';
	require_once LSCN_PATH . 'includes/class-settings.php';
	require_once LSCN_PATH . 'includes/class-notice.php';

	/**
	 * Register WooCommerce Blocks integration.
	 *
	 * @since 1.0.0
	 */
	add_action(
		'woocommerce_blocks_checkout_block_registration',
		function ( $integration_registry ) {
			require_once LSCN_PATH . 'includes/class-blocks-integration.php';
			$integration_registry->register( new LSCN_Blocks_Integration() );
		}
	);

	/**
	 * Register Store API extension for cart endpoint.
	 *
	 * This must be registered early via woocommerce_blocks_loaded hook,
	 * not inside the IntegrationInterface which only runs on block render.
	 *
	 * @since 1.0.0
	 */
	add_action(
		'woocommerce_blocks_loaded',
		function () {
			require_once LSCN_PATH . 'includes/class-blocks-integration.php';
			LSCN_Blocks_Integration::register_store_api_extension();
		}
	);

	// Run migration on admin init.
	if ( is_admin() ) {
		add_action( 'admin_init', array( 'LSCN_Settings', 'migrate_to_multilanguage' ) );
	}

	// Register REST API routes (must be available for AJAX requests).
	add_action( 'rest_api_init', array( 'LSCN_Settings', 'register_rest_routes' ) );

	// Admin hooks.
	if ( is_admin() ) {
		LSCN_Settings::init_admin();
	}

	// Frontend hooks only when enabled.
	$settings = LSCN_Settings::get_all();

	if ( ! empty( $settings['enabled'] ) && ! is_admin() ) {
		LSCN_Notice::init_frontend();
	}
}
add_action( 'plugins_loaded', 'lscn_load_plugin', 20 );

/**
 * Display admin notice when WooCommerce is not active.
 *
 * @since 1.0.0
 */
function lscn_woocommerce_missing_notice(): void {
	?>
	<div class="notice notice-error">
		<p>
			<?php
			echo wp_kses_post( lscn_get_wc_requirement_message() );
			?>
		</p>
	</div>
	<?php
}

/**
 * Add settings link to plugin actions.
 *
 * @since 1.0.0
 *
 * @param array $links Plugin action links.
 * @return array Modified plugin action links.
 */
function lscn_plugin_action_links( array $links ): array {
	if ( ! lscn_wc_meets_requirements() ) {
		return $links;
	}

	$settings_link = sprintf(
		'<a href="%1$s">%2$s</a>',
		esc_url( admin_url( 'admin.php?page=lscn-settings' ) ),
		esc_html__( 'Settings', 'lite-shipping-counter-notice' )
	);

	array_unshift( $links, $settings_link );

	return $links;
}
add_filter( 'plugin_action_links_' . LSCN_BASENAME, 'lscn_plugin_action_links' );
