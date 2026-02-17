<?php
/**
 * Helper functions.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.0
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Check if WooCommerce is active.
 *
 * Helper function to check WooCommerce dependency.
 *
 * @since 1.0.0
 *
 * @return bool True if WooCommerce is active, false otherwise.
 */
function lscn_is_woocommerce_active(): bool {
	return class_exists( 'WooCommerce' );
}

/**
 * Validate hex color (#RRGGBB or #RGB).
 *
 * @since 1.0.0
 *
 * @param string $value The color value to validate.
 * @return bool True if valid hex color.
 */
function lscn_is_valid_hex_color( string $value ): bool {
	$value = trim( $value );
	return (bool) preg_match( '/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $value );
}

/**
 * Sanitize hex color.
 *
 * @since 1.0.0
 *
 * @param string $value   The color value to sanitize.
 * @param string $default Default color if invalid.
 * @return string Sanitized hex color.
 */
function lscn_sanitize_hex_color( string $value, string $default = '#FFFFFF' ): string {
	$value = trim( $value );

	// Add # if missing.
	if ( strpos( $value, '#' ) !== 0 ) {
		$value = '#' . $value;
	}

	return lscn_is_valid_hex_color( $value ) ? $value : $default;
}

/**
 * Get current language code.
 *
 * Supports WPML, Polylang, TranslatePress, qTranslate-X, Weglot, and WordPress locale.
 *
 * @since 1.1.0
 *
 * @return string Language code (e.g., 'en', 'es', 'fr').
 */
function lscn_get_current_language(): string {
	// Try WPML.
	if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
		return ICL_LANGUAGE_CODE;
	}

	// Try Polylang.
	if ( function_exists( 'pll_current_language' ) ) {
		$lang = pll_current_language();
		return $lang ? $lang : 'en';
	}

	// Try TranslatePress.
	if ( class_exists( 'TRP_Translate_Press' ) ) {
		global $TRP_LANGUAGE;
		if ( ! empty( $TRP_LANGUAGE ) ) {
			return substr( $TRP_LANGUAGE, 0, 2 );
		}
	}

	// Try qTranslate-X / qTranslate-XT.
	if ( function_exists( 'qtranxf_getLanguage' ) ) {
		return qtranxf_getLanguage();
	}

	// Try Weglot.
	if ( function_exists( 'weglot_get_current_language' ) ) {
		return weglot_get_current_language();
	}

	// Fallback: WordPress locale to language code.
	$locale = get_locale();
	return substr( $locale, 0, 2 );
}

/**
 * Get all available languages.
 *
 * Supports WPML, Polylang, TranslatePress, and WordPress locale.
 *
 * @since 1.1.0
 *
 * @return array<string,string> Array of language codes => names.
 */
function lscn_get_available_languages(): array {
	// Try WPML.
	if ( function_exists( 'icl_get_languages' ) ) {
		$languages = icl_get_languages( 'skip_missing=0' );
		$result    = array();
		foreach ( $languages as $lang ) {
			$result[ $lang['language_code'] ] = $lang['native_name'];
		}
		return $result;
	}

	// Try Polylang.
	if ( function_exists( 'pll_languages_list' ) ) {
		$codes = pll_languages_list( array( 'fields' => 'slug' ) );
		$names = pll_languages_list( array( 'fields' => 'name' ) );
		if ( is_array( $codes ) && is_array( $names ) && count( $codes ) === count( $names ) ) {
			return array_combine( $codes, $names );
		}
	}

	// Try TranslatePress.
	if ( class_exists( 'TRP_Translate_Press' ) ) {
		$trp      = \TRP_Translate_Press::get_trp_instance();
		$settings = $trp->get_component( 'settings' );
		if ( $settings ) {
			$trp_settings = $settings->get_settings();
			if ( isset( $trp_settings['publish-languages'] ) && is_array( $trp_settings['publish-languages'] ) ) {
				$result = array();
				foreach ( $trp_settings['publish-languages'] as $locale ) {
					$code           = substr( $locale, 0, 2 );
					$result[ $code ] = $locale;
				}
				return $result;
			}
		}
	}

	// Fallback: default site language.
	$locale = get_locale();
	$code   = substr( $locale, 0, 2 );
	$name   = get_bloginfo( 'language' );

	return array( $code => $name ? $name : $locale );
}

/**
 * Get default language code.
 *
 * Supports WPML, Polylang, TranslatePress, and WordPress locale.
 *
 * @since 1.1.0
 *
 * @return string Default language code.
 */
function lscn_get_default_language(): string {
	// Try WPML.
	if ( function_exists( 'icl_get_default_language' ) ) {
		return icl_get_default_language();
	}

	// Try Polylang.
	if ( function_exists( 'pll_default_language' ) ) {
		$default = pll_default_language();
		return $default ? $default : 'en';
	}

	// Try TranslatePress.
	if ( class_exists( 'TRP_Translate_Press' ) ) {
		$trp      = \TRP_Translate_Press::get_trp_instance();
		$settings = $trp->get_component( 'settings' );
		if ( $settings ) {
			$trp_settings = $settings->get_settings();
			if ( isset( $trp_settings['default-language'] ) ) {
				return substr( $trp_settings['default-language'], 0, 2 );
			}
		}
	}

	// Fallback: WordPress locale.
	$locale = get_locale();
	return substr( $locale, 0, 2 );
}
