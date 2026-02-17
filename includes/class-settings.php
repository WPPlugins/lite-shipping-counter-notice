<?php
/**
 * Settings class.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.0
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class LSCN_Settings
 *
 * Handles plugin settings registration, REST API, and admin page.
 *
 * @since 1.0.0
 */
final class LSCN_Settings {

	/**
	 * Option name in database.
	 *
	 * @var string
	 */
	private const OPTION_NAME = 'lscn_settings';

	/**
	 * Cached settings per language per request.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private static array $cache = array();

	/**
	 * Default settings.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,mixed> Default settings array.
	 */
	public static function defaults(): array {
		return array(
			'enabled'         => false, // Disabled by default for new languages.
			'notice_text'     => 'Add %%amount%% more to get free shipping.',
			'show_cart'       => true,
			'show_checkout'   => true,
			'disable_styling' => false,
			'bg_color'        => '#DCFBFB',
			'text_color'      => '#333333',
			'rounded'         => true,
		);
	}

	/**
	 * Get all settings merged with defaults (cached).
	 *
	 * Returns settings for the current language.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,mixed> All settings.
	 */
	public static function get_all(): array {
		$current_lang = lscn_get_current_language();

		// Return from cache if available for this language.
		if ( isset( self::$cache[ $current_lang ] ) ) {
			return self::$cache[ $current_lang ];
		}

		$settings = self::get_for_language( $current_lang );

		// If no settings for current language, return disabled defaults.
		if ( null === $settings ) {
			$settings             = self::defaults();
			$settings['enabled'] = false;
		}

		// Cache for this language.
		self::$cache[ $current_lang ] = $settings;

		return $settings;
	}

	/**
	 * Get a single setting.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value if key not found.
	 * @return mixed Setting value.
	 */
	public static function get( string $key, $default = null ) {
		$all = self::get_all();
		return $all[ $key ] ?? $default;
	}

	/**
	 * Get settings for a specific language.
	 *
	 * @since 1.1.0
	 *
	 * @param string $lang_code Language code.
	 * @return array<string,mixed>|null Settings for language or null if not configured.
	 */
	public static function get_for_language( string $lang_code ): ?array {
		$all_settings = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $all_settings ) || ! isset( $all_settings[ $lang_code ] ) ) {
			return null;
		}

		return array_merge( self::defaults(), $all_settings[ $lang_code ] );
	}

	/**
	 * Get settings for all languages.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string,array<string,mixed>> Settings per language.
	 */
	public static function get_all_languages(): array {
		$stored = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		return $stored;
	}

	/**
	 * Save settings for a specific language.
	 *
	 * @since 1.1.0
	 *
	 * @param string $lang_code Language code.
	 * @param array  $settings  Settings array.
	 * @return bool True on success.
	 */
	public static function save_for_language( string $lang_code, array $settings ): bool {
		$all_settings = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $all_settings ) ) {
			$all_settings = array();
		}

		$all_settings[ $lang_code ] = self::sanitize_single_language( $settings );
		$result                     = update_option( self::OPTION_NAME, $all_settings );

		// Clear cache for this language.
		unset( self::$cache[ $lang_code ] );

		return $result;
	}

	/**
	 * Initialize admin hooks.
	 *
	 * @since 1.0.0
	 */
	public static function init_admin(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
	}

	/**
	 * Register admin menu.
	 *
	 * @since 1.0.0
	 */
	public static function register_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Free Shipping Notice', 'lite-shipping-counter-notice' ),
			__( 'Free Shipping Notice', 'lite-shipping-counter-notice' ),
			'manage_woocommerce',
			'lscn-settings',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register settings for REST API.
	 *
	 * @since 1.0.0
	 */
	public static function register_settings(): void {
		register_setting(
			'lscn_settings_group',
			self::OPTION_NAME,
			array(
				'type'              => 'object',
				'show_in_rest'      => array(
					'schema' => array(
						'type'       => 'object',
						'properties' => array(
							'enabled'         => array( 'type' => 'boolean' ),
							'notice_text'     => array( 'type' => 'string' ),
							'show_cart'       => array( 'type' => 'boolean' ),
							'show_checkout'   => array( 'type' => 'boolean' ),
							'disable_styling' => array( 'type' => 'boolean' ),
							'bg_color'        => array( 'type' => 'string' ),
							'text_color'      => array( 'type' => 'string' ),
							'rounded'         => array( 'type' => 'boolean' ),
						),
					),
				),
				'default'           => self::defaults(),
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public static function enqueue_admin_assets( string $hook_suffix ): void {
		// Only load on our settings page.
		if ( 'woocommerce_page_lscn-settings' !== $hook_suffix ) {
			return;
		}

		$asset_file = LSCN_PATH . 'assets/build/admin.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			// Fallback if build not available.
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

		wp_enqueue_style(
			'lscn-admin',
			LSCN_URL . 'assets/build/style-admin.css',
			array( 'wp-components' ),
			$asset['version']
		);

		wp_localize_script(
			'lscn-admin',
			'lscnAdmin',
			array(
				'settings' => self::get_all(),
				'defaults' => self::defaults(),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Sanitize settings array.
	 *
	 * Handles multilanguage data structure.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Raw input data.
	 * @return array<string,mixed> Sanitized settings.
	 */
	public static function sanitize( $input ): array {
		if ( ! is_array( $input ) ) {
			return array();
		}

		$output = array();

		// Sanitize each language.
		foreach ( $input as $lang_code => $settings ) {
			if ( ! is_array( $settings ) ) {
				continue;
			}
			$output[ sanitize_key( $lang_code ) ] = self::sanitize_single_language( $settings );
		}

		// Clear all cache after saving.
		self::$cache = array();

		return $output;
	}

	/**
	 * Sanitize settings for a single language.
	 *
	 * @since 1.1.0
	 *
	 * @param array $input Raw settings.
	 * @return array<string,mixed> Sanitized settings.
	 */
	private static function sanitize_single_language( array $input ): array {
		$defaults = self::defaults();
		$out      = array();

		$out['enabled']         = ! empty( $input['enabled'] );
		$out['notice_text']     = isset( $input['notice_text'] )
			? sanitize_textarea_field( (string) $input['notice_text'] )
			: $defaults['notice_text'];
		$out['show_cart']       = ! empty( $input['show_cart'] );
		$out['show_checkout']   = ! empty( $input['show_checkout'] );
		$out['disable_styling'] = ! empty( $input['disable_styling'] );

		$out['bg_color']   = isset( $input['bg_color'] )
			? lscn_sanitize_hex_color( (string) $input['bg_color'], $defaults['bg_color'] )
			: $defaults['bg_color'];
		$out['text_color'] = isset( $input['text_color'] )
			? lscn_sanitize_hex_color( (string) $input['text_color'], $defaults['text_color'] )
			: $defaults['text_color'];
		$out['rounded']    = ! empty( $input['rounded'] );

		return $out;
	}

	/**
	 * Render the settings page container.
	 *
	 * @since 1.0.0
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Free Shipping Notice Settings', 'lite-shipping-counter-notice' ) . '</h1>';
		echo '<div id="lscn-settings-root"></div>';
		echo '</div>';
	}

	/**
	 * Register custom REST API routes.
	 *
	 * @since 1.0.0
	 */
	public static function register_rest_routes(): void {
		// Get/update current language settings.
		register_rest_route(
			'lscn/v1',
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_get_settings' ),
					'permission_callback' => array( __CLASS__, 'rest_permission_check' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_update_settings' ),
					'permission_callback' => array( __CLASS__, 'rest_permission_check' ),
				),
			)
		);

		// Get available languages.
		register_rest_route(
			'lscn/v1',
			'/languages',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_get_languages' ),
				'permission_callback' => array( __CLASS__, 'rest_permission_check' ),
			)
		);

		// Get all language configurations.
		register_rest_route(
			'lscn/v1',
			'/settings/all',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_get_all_languages_settings' ),
				'permission_callback' => array( __CLASS__, 'rest_permission_check' ),
			)
		);
	}

	/**
	 * Check if user has permission to access settings.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if user can manage WooCommerce.
	 */
	public static function rest_permission_check(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * REST callback to get settings.
	 *
	 * Returns settings for the current language.
	 *
	 * @since 1.0.0
	 *
	 * @return \WP_REST_Response Settings response.
	 */
	public static function rest_get_settings(): \WP_REST_Response {
		$current_lang = lscn_get_current_language();
		$settings     = self::get_for_language( $current_lang );

		if ( null === $settings ) {
			$settings             = self::defaults();
			$settings['enabled'] = false;
		}

		return new \WP_REST_Response(
			array(
				'language' => $current_lang,
				'settings' => $settings,
			),
			200
		);
	}

	/**
	 * REST callback to update settings.
	 *
	 * Updates settings for the current language.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response Response object.
	 */
	public static function rest_update_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$params       = $request->get_json_params();
		$current_lang = lscn_get_current_language();

		$sanitized = self::sanitize_single_language( $params );
		self::save_for_language( $current_lang, $sanitized );

		return new \WP_REST_Response(
			array(
				'language' => $current_lang,
				'settings' => $sanitized,
			),
			200
		);
	}

	/**
	 * REST callback to get available languages.
	 *
	 * @since 1.1.0
	 *
	 * @return \WP_REST_Response Languages response.
	 */
	public static function rest_get_languages(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'available' => lscn_get_available_languages(),
				'current'   => lscn_get_current_language(),
				'default'   => lscn_get_default_language(),
			),
			200
		);
	}

	/**
	 * REST callback to get settings for all languages.
	 *
	 * @since 1.1.0
	 *
	 * @return \WP_REST_Response Settings response.
	 */
	public static function rest_get_all_languages_settings(): \WP_REST_Response {
		return new \WP_REST_Response( self::get_all_languages(), 200 );
	}

	/**
	 * Migrate old settings to multilanguage structure.
	 *
	 * @since 1.1.0
	 */
	public static function migrate_to_multilanguage(): void {
		// Check if already migrated.
		if ( get_option( self::OPTION_NAME . '_migrated', false ) ) {
			return;
		}

		$stored = get_option( self::OPTION_NAME, array() );

		// Check if already migrated (has language codes as keys).
		if ( is_array( $stored ) && ! empty( $stored ) ) {
			$first_key = array_key_first( $stored );
			// If first key is a language code (2-3 chars), already migrated.
			if ( is_string( $first_key ) && strlen( $first_key ) <= 3 ) {
				update_option( self::OPTION_NAME . '_migrated', true );
				return;
			}
		}

		// Old format detected, migrate to new.
		if ( is_array( $stored ) && ! empty( $stored ) ) {
			$default_lang  = lscn_get_default_language();
			$new_structure = array(
				$default_lang => array_merge( self::defaults(), $stored ),
			);

			update_option( self::OPTION_NAME, $new_structure );
		}

		update_option( self::OPTION_NAME . '_migrated', true );
	}
}
