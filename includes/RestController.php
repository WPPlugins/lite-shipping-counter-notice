<?php
/**
 * REST API controller.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.3
 */

declare(strict_types=1);

namespace Bubuku\LiteShippingCounterNotice;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class RestController
 *
 * Registers and handles custom REST API routes for plugin settings.
 *
 * @since 1.0.3
 */
final class RestController {

	/**
	 * REST args schema for plugin settings.
	 *
	 * @since 1.0.3
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function get_settings_args(): array {
		$args = array(
			'enabled'           => array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'notice_text'       => array(
				'type'              => 'string',
				'required'          => false,
				'maxLength'         => 500,
				'sanitize_callback' => 'sanitize_textarea_field',
			),
			'show_cart'         => array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'show_mini_cart'    => array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'show_checkout'     => array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'show_product_page' => array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'disable_styling'   => array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'bg_color'          => array(
				'type'              => 'string',
				'required'          => false,
				'pattern'           => '^#?([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'text_color'        => array(
				'type'              => 'string',
				'required'          => false,
				'pattern'           => '^#?([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'rounded'           => array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'border_radius'     => array(
				'type'              => 'integer',
				'required'          => false,
				'minimum'           => 0,
				'maximum'           => 32,
				'sanitize_callback' => 'absint',
			),
		);

		// register_rest_route() does not validate against `type`/`pattern`/`minimum`
		// unless a validate_callback is declared.
		foreach ( $args as $key => $arg ) {
			$args[ $key ]['validate_callback'] = 'rest_validate_request_arg';
		}

		return $args;
	}

	/**
	 * Register REST API routes.
	 *
	 * @since 1.0.3
	 */
	public static function register_routes(): void {
		// Get/update settings for the current language.
		register_rest_route(
			'lscn/v1',
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get_settings' ),
					'permission_callback' => array( __CLASS__, 'check_permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'update_settings' ),
					'permission_callback' => array( __CLASS__, 'check_permission' ),
					'args'                => self::get_settings_args(),
				),
			)
		);

		// Get available languages.
		register_rest_route(
			'lscn/v1',
			'/languages',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_languages' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);

		// Get settings for all configured languages.
		register_rest_route(
			'lscn/v1',
			'/settings/all',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_all_languages_settings' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);
	}

	/**
	 * Check if user has permission to access settings.
	 *
	 * @since 1.0.3
	 *
	 * @return bool|\WP_Error True if user can manage WooCommerce, otherwise WP_Error.
	 */
	public static function check_permission(): bool|\WP_Error {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}

		return new \WP_Error(
			'lscn_rest_forbidden',
			__( 'You are not allowed to manage this plugin settings.', 'lite-shipping-counter-notice' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * GET /lscn/v1/settings — returns settings for the current language.
	 *
	 * @since 1.0.3
	 *
	 * @return \WP_REST_Response Settings response.
	 */
	public static function get_settings(): \WP_REST_Response {
		$current_lang = lscn_get_current_language();
		$settings     = Settings::get_all();

		return new \WP_REST_Response(
			array(
				'language' => $current_lang,
				'settings' => $settings,
			),
			200
		);
	}

	/**
	 * POST /lscn/v1/settings — updates settings for the current language.
	 *
	 * @since 1.0.3
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response Response object.
	 */
	public static function update_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$current_lang = lscn_get_current_language();

		// Only known keys; the args schema has already validated/sanitized them.
		$params = array();
		foreach ( array_keys( self::get_settings_args() ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$params[ $key ] = $request->get_param( $key );
			}
		}

		// Partial updates must not reset the settings that were not sent.
		$current = Settings::get_for_language( $current_lang ) ?? Settings::defaults();

		Settings::save_for_language( $current_lang, array_merge( $current, $params ) );

		$saved_settings = Settings::get_for_language( $current_lang );
		if ( null === $saved_settings ) {
			$saved_settings = Settings::defaults();
		}

		return new \WP_REST_Response(
			array(
				'language' => $current_lang,
				'settings' => $saved_settings,
			),
			200
		);
	}

	/**
	 * GET /lscn/v1/languages — returns available languages.
	 *
	 * @since 1.0.3
	 *
	 * @return \WP_REST_Response Languages response.
	 */
	public static function get_languages(): \WP_REST_Response {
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
	 * GET /lscn/v1/settings/all — returns settings for all configured languages.
	 *
	 * @since 1.0.3
	 *
	 * @return \WP_REST_Response Settings response.
	 */
	public static function get_all_languages_settings(): \WP_REST_Response {
		return new \WP_REST_Response( Settings::get_all_languages(), 200 );
	}
}
