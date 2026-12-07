<?php
/**
 * Plugin Name:       Lite Shipping Counter & Notice
 * Plugin URI:        https://wordpress.org/plugins/lite-shipping-counter-notice/
 * Description:       Lightweight notice for WooCommerce that shows how much is left to unlock free shipping.
 * Version:           1.0.7
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * Author:            Bubuku
 * Author URI:        https://www.bubuku.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lite-shipping-counter-notice
 * Domain Path:       /languages
 *
 * WC requires at least: 7.0
 * WC tested up to:      11.2
 *
 * @package LiteShippingCounterNotice
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Plugin constants.
 */
define( 'LSCN_VERSION', '1.0.7' );
define( 'LSCN_FILE', __FILE__ );
define( 'LSCN_PATH', plugin_dir_path( __FILE__ ) );
define( 'LSCN_URL', plugin_dir_url( __FILE__ ) );
define( 'LSCN_BASENAME', plugin_basename( __FILE__ ) );
define( 'LSCN_PLUGIN_NAME', 'Lite Shipping Counter & Notice' );
define( 'LSCN_MIN_WC_VERSION', '7.0.0' );

/**
 * PSR-4 autoloader.
 *
 * Namespace root: Bubuku\LiteShippingCounterNotice
 *   Admin\*    → admin/
 *   Frontend\* → public/
 *   *          → includes/
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Bubuku\\LiteShippingCounterNotice\\';
		$len    = strlen( $prefix );

		if ( strncmp( $class_name, $prefix, $len ) !== 0 ) {
			return;
		}

		$relative = substr( $class_name, $len );

		if ( strncmp( $relative, 'Admin\\', 6 ) === 0 ) {
			$base = LSCN_PATH . 'admin/';
			$file = str_replace( '\\', '/', substr( $relative, 6 ) ) . '.php';
		} elseif ( strncmp( $relative, 'Frontend\\', 9 ) === 0 ) {
			$base = LSCN_PATH . 'public/';
			$file = str_replace( '\\', '/', substr( $relative, 9 ) ) . '.php';
		} else {
			$base = LSCN_PATH . 'includes/';
			$file = str_replace( '\\', '/', $relative ) . '.php';
		}

		$path = $base . $file;

		if ( file_exists( $path ) ) {
			require $path;
		}
	}
);

/**
 * Declare HPOS (High-Performance Order Storage) compatibility.
 *
 * This must be registered before WooCommerce fires before_woocommerce_init.
 *
 * @since 1.0.3
 */
function lscn_declare_hpos_compatibility(): void {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LSCN_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'lscn_declare_hpos_compatibility' );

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
 */
function lscn_runtime_check(): void {
	if ( lscn_wc_meets_requirements() ) {
		return;
	}

	// Never deactivate from background requests (e.g. mid-update of WooCommerce).
	if ( wp_doing_ajax() ) {
		return;
	}

	// Deactivate only when WooCommerce is missing; if it is merely too old, just warn.
	if ( ! class_exists( 'WooCommerce' ) && current_user_can( 'activate_plugins' ) ) {
		deactivate_plugins( LSCN_BASENAME );
		unset( $_GET['activate'] );
	}

	add_action( 'admin_notices', 'lscn_woocommerce_missing_notice' );
}
add_action( 'admin_init', 'lscn_runtime_check' );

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

/**
 * Bootstrap WooCommerce Blocks hooks as soon as Blocks are available.
 *
 * WooCommerce Blocks fires woocommerce_blocks_loaded during plugins_loaded at
 * priority 5, before this plugin's full runtime bootstrap at priority 20.
 *
 * @since 1.0.3
 */
function lscn_bootstrap_blocks_integration(): void {
	if ( ! lscn_wc_meets_requirements() ) {
		return;
	}

	Bubuku\LiteShippingCounterNotice\BlocksIntegration::bootstrap_frontend_hooks();
	Bubuku\LiteShippingCounterNotice\BlocksIntegration::register_store_api_extension();
}
add_action( 'woocommerce_blocks_loaded', 'lscn_bootstrap_blocks_integration' );

/**
 * Boot the plugin after all plugins are loaded.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! lscn_wc_meets_requirements() ) {
			return;
		}

		require_once LSCN_PATH . 'includes/helpers.php';

		( new Bubuku\LiteShippingCounterNotice\Core() )->run();
	},
	20
);
