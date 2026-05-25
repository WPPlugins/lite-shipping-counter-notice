<?php
/**
 * Helper functions.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.0
 */

declare(strict_types=1);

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
 * @param string $fallback Default color if invalid.
 * @return string Sanitized hex color.
 */
function lscn_sanitize_hex_color( string $value, string $fallback = '#FFFFFF' ): string {
	$value = trim( $value );

	// Add # if missing.
	if ( strpos( $value, '#' ) !== 0 ) {
		$value = '#' . $value;
	}

	return lscn_is_valid_hex_color( $value ) ? $value : $fallback;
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
		return sanitize_key( (string) ICL_LANGUAGE_CODE );
	}

	// Try WPML filter (works in more contexts, including some REST requests).
	$wpml_lang = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- External WPML hook name.
	if ( is_string( $wpml_lang ) && '' !== $wpml_lang && 'all' !== $wpml_lang ) {
		return sanitize_key( $wpml_lang );
	}

	// Try Polylang.
	if ( function_exists( 'pll_current_language' ) ) {
		$lang = pll_current_language();
		return $lang ? sanitize_key( (string) $lang ) : 'en';
	}

	// Try TranslatePress.
	if ( class_exists( 'TRP_Translate_Press' ) ) {
		global $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		$trp_language = is_string( $TRP_LANGUAGE ) ? $TRP_LANGUAGE : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		if ( '' !== $trp_language ) {
			return sanitize_key( substr( $trp_language, 0, 2 ) );
		}
	}

	// Try qTranslate-X / qTranslate-XT.
	if ( function_exists( 'qtranxf_getLanguage' ) ) {
		return sanitize_key( (string) qtranxf_getLanguage() );
	}

	// Try Weglot.
	if ( function_exists( 'weglot_get_current_language' ) ) {
		return sanitize_key( (string) weglot_get_current_language() );
	}

	// Fallback: WordPress site locale to avoid admin user-locale mismatch.
	$locale = function_exists( 'get_site_locale' ) ? get_site_locale() : get_locale();
	if ( empty( $locale ) ) {
		$locale = 'en_US';
	}
	return sanitize_key( substr( (string) $locale, 0, 2 ) );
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
					$code            = substr( $locale, 0, 2 );
					$result[ $code ] = $locale;
				}
				return $result;
			}
		}
	}

	// Fallback: default site language.
	$locale = function_exists( 'get_site_locale' ) ? get_site_locale() : get_locale();
	if ( empty( $locale ) ) {
		$locale = 'en_US';
	}
	$code = substr( $locale, 0, 2 );
	$name = get_bloginfo( 'language' );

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
	// Try WPML filter.
	$wpml_default = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- External WPML hook name.
	if ( is_string( $wpml_default ) && '' !== $wpml_default && 'all' !== $wpml_default ) {
		return sanitize_key( $wpml_default );
	}

	// Try WPML.
	if ( function_exists( 'icl_get_default_language' ) ) {
		return sanitize_key( (string) icl_get_default_language() );
	}

	// Try Polylang.
	if ( function_exists( 'pll_default_language' ) ) {
		$default = pll_default_language();
		return $default ? sanitize_key( (string) $default ) : 'en';
	}

	// Try TranslatePress.
	if ( class_exists( 'TRP_Translate_Press' ) ) {
		$trp      = \TRP_Translate_Press::get_trp_instance();
		$settings = $trp->get_component( 'settings' );
		if ( $settings ) {
			$trp_settings = $settings->get_settings();
			if ( isset( $trp_settings['default-language'] ) ) {
				return sanitize_key( substr( (string) $trp_settings['default-language'], 0, 2 ) );
			}
		}
	}

	// Fallback: WordPress site locale to avoid admin user-locale mismatch.
	$locale = function_exists( 'get_site_locale' ) ? get_site_locale() : get_locale();
	if ( empty( $locale ) ) {
		$locale = 'en_US';
	}
	return sanitize_key( substr( (string) $locale, 0, 2 ) );
}
