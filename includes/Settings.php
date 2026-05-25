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
	 * Cached settings per language per request.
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
		return lscn_get_default_language() === $lang_code
			? self::OPTION_NAME
			: self::OPTION_NAME . '_' . $lang_code;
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
			'notice_text'       => 'Add %%amount%% more to get free shipping.',
			'show_cart'         => true,
			'show_mini_cart'    => false,
			'show_checkout'     => true,
			'show_product_page' => false,
			'disable_styling'   => false,
			'bg_color'          => '#1a1a2e',
			'text_color'        => '#ffffff',
			'rounded'           => true,
			'border_radius'     => 8,
		);
	}

	/**
	 * Get all settings merged with defaults for the current language (cached).
	 *
	 * @since 1.0.3
	 *
	 * @return array<string,mixed> All settings.
	 */
	public static function get_all(): array {
		$current_lang = lscn_get_current_language();
		$default_lang = lscn_get_default_language();

		if ( isset( self::$cache[ $current_lang ] ) ) {
			return self::$cache[ $current_lang ];
		}

		$settings = self::get_for_language( $current_lang );

		if ( null === $settings ) {
			// If current language has no explicit config yet, reuse default-language
			// settings so frontend/cart/checkout keep working out of the box.
			if ( $current_lang !== $default_lang ) {
				$settings = self::get_for_language( $default_lang );
			}

			if ( null === $settings ) {
				$settings            = self::defaults();
				$settings['enabled'] = false;
			}
		}

		self::$cache[ $current_lang ] = $settings;

		return $settings;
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

		return array_merge( self::defaults(), $stored );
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
				$result[ $lang_code ] = $stored;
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

		$sanitized = self::sanitize_single_language( $settings );
		$result    = update_option( self::option_key( $lang_code ), $sanitized, false );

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
		$out['rounded']       = ! empty( $input['rounded'] );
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
