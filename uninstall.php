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

// Exit if not called by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete plugin options.
delete_option( 'lscn_settings' );
