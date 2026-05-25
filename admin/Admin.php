<?php
/**
 * Admin bootstrap class.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.3
 */

declare(strict_types=1);

namespace Bubuku\LiteShippingCounterNotice\Admin;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class Admin
 *
 * Wires up AdminPage hooks (menu, settings, assets) on admin_init / admin_menu.
 *
 * @since 1.0.3
 */
final class Admin {

	/**
	 * @var AdminPage
	 */
	private AdminPage $page;

	public function __construct() {
		$this->page = new AdminPage();
	}

	/**
	 * Register all admin hooks.
	 *
	 * @since 1.0.3
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this->page, 'register_menu' ) );
		add_action( 'admin_init', array( $this->page, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this->page, 'enqueue_assets' ) );
	}
}
