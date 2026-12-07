<?php
/**
 * Settings data class.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.3
 */

declare(strict_types=1);

namespace Bubuku\LiteShippingCounterNotice;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class Settings
 *
 * Handles plugin settings storage, retrieval, and sanitization.
 *
 * Storage schema (since 1.0.3 phase 4):
 *  - Default language → `lscn_settings`
 *  - Secondary lang XX → `lscn_settings_XX`
 *  - List of all configured langs → `lscn_languages`
 *
 * @since 1.0.3
 */
final class Settings {

	/**
	 * Base option name in database (used for default language).
	 *
	 * @var string
	 */
	private const OPTION_NAME = 'lscn_settings';

	/**
	 * Option that tracks which language keys have been written.
	 *
	 * @var string
	 */
	private const OPTION_LANGUAGES = 'lscn_languages';

	/**
	 * Option that stores the language code that `lscn_settings` belongs to.
	 *
	 * Keeps settings attached to the language they were saved for even if the
	 * site's default language changes later.
	 *
	 * @var string
	 */
	private const OPTION_BASE_LANG = 'lscn_default_lang';

	/**
	 * Default notice text. Stored in English; translated when displayed.
	 *
	 * @var string
	 */
	public const DEFAULT_NOTICE_TEXT = 'Add %%amount%% more to get free shipping.';

	/**
	 * Cached (unfiltered) settings per language per request.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private static array $cache = array();

	/**
	 * Build the wp_options key for a given language code.
	 *
	 * Default language → `lscn_settings`
	 * Any other lang   → `lscn_settings_{lang}`
	 *
	 * @since 1.0.3
	 *
	 * @param string $lang_code Language code.
	 * @return string Option key.
	 */
	private static function option_key( string $lang_code ): string {
		return self::base_language() === $lang_code
			? self::OPTION_NAME
			: self::OPTION_NAME . '_' . $lang_code;
	}

	/**
	 * Language code that the base `lscn_settings` option belongs to.
	 *
	 * Falls back to the site's default language until the value is persisted
	 * (first save or migration).
	 *
	 * @since 1.0.6
	 *
	 * @return string Language code.
	 */
	public static function base_language(): string {
		$stored = get_option( self::OPTION_BASE_LANG, '' );

		return is_string( $stored ) && '' !== $stored
			? sanitize_key( $stored )
			: lscn_get_default_language();
	}

	/**
	 * Default settings.
	 *
	 * @since 1.0.3
	 *
	 * @return array<string,mixed> Default settings array.
	 */
	public static function defaults(): array {
		return array(
			'enabled'           => false,
			'notice_text'       => self::DEFAULT_NOTICE_TEXT,
			'show_cart'         => true,
			'show_mini_cart'    => false,
			'show_checkout'     => true,
			'show_product_page' => false,
			'disable_styling'   => false,
			'bg_color'          => '#1a1a2e',
			'text_color'        => '#ffffff',
			'border_radius'     => 8,
		);
	}

	/**
	 * Get all settings merged with defaults for the current language (cached).
	 *
	 * The result goes through the `lscn_settings` filter, so it is meant for
	 * rendering. Admin screens and REST must use `$apply_filters = false`, otherwise
	 * filtered values would be shown in the editor and saved back.
	 *
	 * @since 1.0.3
	 *
	 * @param bool $apply_filters Whether to apply the `lscn_settings` filter.
	 * @return array<string,mixed> All settings.
	 */
	public static function get_all( bool $apply_filters = true ): array {
		$current_lang = lscn_get_current_language();

		if ( ! isset( self::$cache[ $current_lang ] ) ) {
			$settings = self::get_for_language( $current_lang );

			if ( null === $settings ) {
				// If current language has no explicit config yet, reuse base-language
				// settings so frontend/cart/checkout keep working out of the box.
				$base_lang = self::base_language();
				if ( $current_lang !== $base_lang ) {
					$settings = self::get_for_language( $base_lang );
				}

				if ( null === $settings ) {
					$settings            = self::defaults();
					$settings['enabled'] = false;
				}
			}

			self::$cache[ $current_lang ] = $settings;
		}

		$settings = self::$cache[ $current_lang ];

		if ( ! $apply_filters ) {
			return $settings;
		}

		/**
		 * Filters the plugin settings used for rendering.
		 *
		 * @since 1.0.7
		 *
		 * @param array<string,mixed> $settings Settings of the current language.
		 * @param string              $lang     Current language code.
		 */
		$filtered = apply_filters( 'lscn_settings', $settings, $current_lang );

		return is_array( $filtered ) ? $filtered : $settings;
	}

	/**
	 * Notice text ready to display: the stored one, or the translated default.
	 *
	 * The default text is stored in English and translated here, at display time
	 * (never before `init`), so it follows the visitor's language.
	 *
	 * @since 1.0.7
	 *
	 * @param array<string,mixed> $settings Settings (as returned by `get_all()`).
	 * @return string Notice text containing the `%%amount%%` placeholder.
	 */
	public static function get_notice_text( array $settings ): string {
		$text = (string) ( $settings['notice_text'] ?? '' );

		if ( '' !== $text && self::DEFAULT_NOTICE_TEXT !== $text ) {
			return $text;
		}

		return did_action( 'init' )
			? __( 'Add %%amount%% more to get free shipping.', 'lite-shipping-counter-notice' )
			: self::DEFAULT_NOTICE_TEXT;
	}

	/**
	 * Get a single setting.
	 *
	 * @since 1.0.3
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Default value if key not found.
	 * @return mixed Setting value.
	 */
	public static function get( string $key, $fallback = null ) {
		$all = self::get_all();
		return $all[ $key ] ?? $fallback;
	}

	/**
	 * Get settings for a specific language, merged with defaults.
	 *
	 * Returns null if no settings have been saved for this language yet.
	 *
	 * @since 1.0.3
	 *
	 * @param string $lang_code Language code.
	 * @return array<string,mixed>|null Settings for language or null if not configured.
	 */
	public static function get_for_language( string $lang_code ): ?array {
		$stored = get_option( self::option_key( $lang_code ), null );

		if ( ! is_array( $stored ) ) {
			return null;
		}

		return array_merge( self::defaults(), self::drop_legacy_rounded( $stored ) );
	}

	/**
	 * Remove the legacy `rounded` key (dropped in 1.0.7), keeping its visual effect.
	 *
	 * `rounded = false` used to mean "square corners", so it becomes `border_radius = 0`.
	 *
	 * @since 1.0.7
	 *
	 * @param array<string,mixed> $stored Stored settings.
	 * @return array<string,mixed> Settings without `rounded`.
	 */
	private static function drop_legacy_rounded( array $stored ): array {
		if ( ! array_key_exists( 'rounded', $stored ) ) {
			return $stored;
		}

		$border_radius = (int) ( $stored['border_radius'] ?? self::defaults()['border_radius'] );

		if ( false === $stored['rounded'] && $border_radius > 0 ) {
			$stored['border_radius'] = 0;
		}

		unset( $stored['rounded'] );

		return $stored;
	}

	/**
	 * Get raw settings for all languages that have been saved.
	 *
	 * @since 1.0.3
	 *
	 * @return array<string,array<string,mixed>> Settings indexed by language code.
	 */
	public static function get_all_languages(): array {
		$langs  = get_option( self::OPTION_LANGUAGES, array() );
		$result = array();

		if ( ! is_array( $langs ) ) {
			return $result;
		}

		foreach ( $langs as $lang_code ) {
			$stored = get_option( self::option_key( $lang_code ), null );
			if ( is_array( $stored ) ) {
				$result[ $lang_code ] = self::drop_legacy_rounded( $stored );
			}
		}

		return $result;
	}

	/**
	 * Save settings for a specific language.
	 *
	 * Also registers the language in the `lscn_languages` index.
	 *
	 * @since 1.0.3
	 *
	 * @param string               $lang_code Language code.
	 * @param array<string,mixed>  $settings  Settings array (already sanitized).
	 * @return bool True on success.
	 */
	public static function save_for_language( string $lang_code, array $settings ): bool {
		$lang_code = sanitize_key( $lang_code );
		if ( '' === $lang_code ) {
			$lang_code = lscn_get_default_language();
		}

		if ( '' === get_option( self::OPTION_BASE_LANG, '' ) ) {
			add_option( self::OPTION_BASE_LANG, self::base_language() );
		}

		$sanitized = self::sanitize_single_language( $settings );
		// Autoloaded: these settings are read on every frontend request.
		$result = update_option( self::option_key( $lang_code ), $sanitized, true );

		// Keep the languages index up-to-date.
		$langs = get_option( self::OPTION_LANGUAGES, array() );
		if ( ! is_array( $langs ) ) {
			$langs = array();
		}
		if ( ! in_array( $lang_code, $langs, true ) ) {
			$langs[] = $lang_code;
			update_option( self::OPTION_LANGUAGES, $langs );
		}

		unset( self::$cache[ $lang_code ] );

		return $result;
	}

	/**
	 * Sanitize a flat settings array for a single language.
	 *
	 * Used as the sanitize_callback in register_setting() (lscn_settings option)
	 * and called directly from RestController::update_settings().
	 *
	 * @since 1.0.3
	 *
	 * @param mixed $input Raw input data.
	 * @return array<string,mixed> Sanitized settings.
	 */
	public static function sanitize( $input ): array {
		if ( ! is_array( $input ) ) {
			return array();
		}

		self::$cache = array();

		return self::sanitize_single_language( $input );
	}

	/**
	 * Sanitize settings for a single language.
	 *
	 * @since 1.0.3
	 *
	 * @param array<string,mixed> $input Raw settings.
	 * @return array<string,mixed> Sanitized settings.
	 */
	public static function sanitize_single_language( array $input ): array {
		$defaults = self::defaults();
		$out      = array();

		$out['enabled']           = ! empty( $input['enabled'] );
		$out['notice_text']       = isset( $input['notice_text'] )
			? sanitize_textarea_field( (string) $input['notice_text'] )
			: $defaults['notice_text'];
		$out['show_cart']         = ! empty( $input['show_cart'] );
		$out['show_mini_cart']    = ! empty( $input['show_mini_cart'] );
		$out['show_checkout']     = ! empty( $input['show_checkout'] );
		$out['show_product_page'] = ! empty( $input['show_product_page'] );
		$out['disable_styling']   = ! empty( $input['disable_styling'] );

		$out['bg_color']      = isset( $input['bg_color'] )
			? lscn_sanitize_hex_color( (string) $input['bg_color'], $defaults['bg_color'] )
			: $defaults['bg_color'];
		$out['text_color']    = isset( $input['text_color'] )
			? lscn_sanitize_hex_color( (string) $input['text_color'], $defaults['text_color'] )
			: $defaults['text_color'];
		$out['border_radius'] = isset( $input['border_radius'] )
			? max( 0, min( 32, (int) $input['border_radius'] ) )
			: $defaults['border_radius'];

		return $out;
	}

	/**
	 * Migrate settings from the legacy nested format to the per-language key format.
	 *
	 * Legacy format (pre-1.0.3 phase 4):
	 *   lscn_settings = [ 'en' => [...], 'es' => [...] ]
	 *
	 * New format:
	 *   lscn_settings    = [...flat settings...]   ← default language
	 *   lscn_settings_es = [...flat settings...]   ← secondary language
	 *
	 * Runs once per installation, guarded by `lscn_settings_migrated_v2` flag.
	 *
	 * @since 1.0.3
	 */
	public static function maybe_migrate_settings(): void {
		self::migrate_v2();
		self::migrate_v3();
		self::migrate_v4();
	}

	/**
	 * Migrate to v4 (1.0.7): drop the unused `rounded` setting.
	 *
	 * `rounded = false` with `border_radius > 0` becomes `border_radius = 0`.
	 * Runs once, guarded by `lscn_settings_migrated_v4`.
	 *
	 * @since 1.0.7
	 */
	private static function migrate_v4(): void {
		if ( get_option( self::OPTION_NAME . '_migrated_v4' ) ) {
			return;
		}

		$option_names = array( self::OPTION_NAME );
		$langs        = get_option( self::OPTION_LANGUAGES, array() );

		if ( is_array( $langs ) ) {
			foreach ( $langs as $lang_code ) {
				if ( is_string( $lang_code ) && '' !== $lang_code ) {
					$option_names[] = self::OPTION_NAME . '_' . sanitize_key( $lang_code );
				}
			}
		}

		foreach ( array_unique( $option_names ) as $option_name ) {
			$value = get_option( $option_name, null );

			if ( is_array( $value ) && array_key_exists( 'rounded', $value ) ) {
				// Autoload flag is preserved by update_option().
				update_option( $option_name, self::drop_legacy_rounded( $value ) );
			}
		}

		self::$cache = array();

		update_option( self::OPTION_NAME . '_migrated_v4', true );
	}

	/**
	 * Migrate to v3 (1.0.6): persist the base language and autoload the settings.
	 *
	 * Runs once, guarded by `lscn_settings_migrated_v3`.
	 *
	 * @since 1.0.6
	 */
	private static function migrate_v3(): void {
		if ( get_option( self::OPTION_NAME . '_migrated_v3' ) ) {
			return;
		}

		if ( '' === get_option( self::OPTION_BASE_LANG, '' ) ) {
			add_option( self::OPTION_BASE_LANG, lscn_get_default_language() );
		}

		$option_names = array( self::OPTION_NAME );
		$langs        = get_option( self::OPTION_LANGUAGES, array() );

		if ( is_array( $langs ) ) {
			foreach ( $langs as $lang_code ) {
				if ( is_string( $lang_code ) && '' !== $lang_code ) {
					$option_names[] = self::OPTION_NAME . '_' . sanitize_key( $lang_code );
				}
			}
		}

		foreach ( array_unique( $option_names ) as $option_name ) {
			$value = get_option( $option_name, null );

			if ( ! is_array( $value ) ) {
				continue;
			}

			if ( function_exists( 'wp_set_option_autoload' ) ) {
				wp_set_option_autoload( $option_name, true );
			} else {
				// WP < 6.4: re-create the option with autoload enabled.
				delete_option( $option_name );
				add_option( $option_name, $value, '', 'yes' );
			}
		}

		update_option( self::OPTION_NAME . '_migrated_v3', true );
	}

	/**
	 * Migrate settings from nested to per-language format (v2).
	 *
	 * @since 1.0.3
	 */
	private static function migrate_v2(): void {
		if ( get_option( self::OPTION_NAME . '_migrated_v2' ) ) {
			return;
		}

		$stored = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $stored ) || empty( $stored ) ) {
			update_option( self::OPTION_NAME . '_migrated_v2', true );
			return;
		}

		$first_value = reset( $stored );

		if ( ! is_array( $first_value ) ) {
			// Already in flat (per-key) format — register default lang in index and bail.
			$default_lang = lscn_get_default_language();
			$langs        = get_option( self::OPTION_LANGUAGES, array() );
			if ( ! is_array( $langs ) ) {
				$langs = array();
			}
			if ( ! in_array( $default_lang, $langs, true ) ) {
				$langs[] = $default_lang;
				update_option( self::OPTION_LANGUAGES, $langs );
			}
			update_option( self::OPTION_NAME . '_migrated_v2', true );
			return;
		}

		// Nested format detected: rewrite each language to its own option key.
		$default_lang = lscn_get_default_language();
		$langs        = array();

		foreach ( $stored as $lang_code => $settings ) {
			if ( ! is_array( $settings ) ) {
				continue;
			}
			$lang_code = sanitize_key( $lang_code );
			if ( $lang_code === $default_lang ) {
				update_option( self::OPTION_NAME, $settings, false );
			} else {
				update_option( self::OPTION_NAME . '_' . $lang_code, $settings, false );
			}
			$langs[] = $lang_code;
		}

		update_option( self::OPTION_LANGUAGES, $langs );
		update_option( self::OPTION_NAME . '_migrated_v2', true );
	}
}
