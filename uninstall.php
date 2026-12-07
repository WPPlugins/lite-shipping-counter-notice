<?php
/**
 * Uninstall script for Lite Shipping Counter & Notice.
 *
 * This file runs when the plugin is deleted from the WordPress admin.
 * It removes all plugin data from the database (every site on multisite).
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Exit if not called by WordPress uninstall process.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete all plugin options of the current site.
 *
 * @since 1.0.6
 */
function lscn_uninstall_current_site(): void {
	// Delete per-language settings options.
	$langs = get_option( 'lscn_languages', array() );
	if ( is_array( $langs ) ) {
		foreach ( $langs as $lang ) {
			if ( ! is_string( $lang ) ) {
				continue;
			}

			$lang = sanitize_key( $lang );

			if ( '' === $lang ) {
				continue;
			}

			delete_option( 'lscn_settings_' . $lang );
		}
	}

	// Delete base settings option, language index, base language and migration flags.
	delete_option( 'lscn_settings' );
	delete_option( 'lscn_languages' );
	delete_option( 'lscn_default_lang' );
	delete_option( 'lscn_settings_migrated' );    // flag v1.
	delete_option( 'lscn_settings_migrated_v2' ); // flag v2.
	delete_option( 'lscn_settings_migrated_v3' ); // flag v3.
	delete_option( 'lscn_settings_migrated_v4' ); // flag v4.
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $lscn_site_id ) {
		switch_to_blog( (int) $lscn_site_id );
		lscn_uninstall_current_site();
		restore_current_blog();
	}
} else {
	lscn_uninstall_current_site();
}
