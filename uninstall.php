<?php
/**
 * Uninstall script for Lite Shipping Counter & Notice.
 *
 * This file runs when the plugin is deleted from the WordPress admin.
 * It removes all plugin data from the database.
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

// Delete per-language settings options.
$lscn_langs = get_option( 'lscn_languages', array() );
if ( is_array( $lscn_langs ) ) {
	foreach ( $lscn_langs as $lscn_lang ) {
		if ( ! is_string( $lscn_lang ) ) {
			continue;
		}

		$lscn_lang = sanitize_key( $lscn_lang );

		if ( '' === $lscn_lang ) {
			continue;
		}

		delete_option( 'lscn_settings_' . $lscn_lang );
	}
}

// Delete base settings option (default language), language index, and migration flags.
delete_option( 'lscn_settings' );
delete_option( 'lscn_languages' );
delete_option( 'lscn_settings_migrated' );    // flag v1
delete_option( 'lscn_settings_migrated_v2' ); // flag v2
