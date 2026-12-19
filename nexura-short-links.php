<?php
/**
 * Plugin Name:       Nexura Short Links – URL Shortener, Redirects, QR Codes & Link Analytics
 * Plugin URI:        https://wordpress.org/plugins/nexura-short-links/
 * Description:       Free URL shortener for WordPress: branded short links, 301/302/307 redirects, QR codes, link cloaking, UTM tags and click analytics.
 * Version:           1.0.2
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Nexura Security
 * Author URI:        https://nexurasecurity.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nexura-short-links
 * Domain Path:       /languages
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
// Define Plugin Constants
define( 'NEXURA_SHORT_LINKS_VERSION', '1.0.2' );
define( 'NEXURA_SHORT_LINKS_FILE', __FILE__ );
define( 'NEXURA_SHORT_LINKS_DIR', plugin_dir_path( __FILE__ ) );
define( 'NEXURA_SHORT_LINKS_URL', plugin_dir_url( __FILE__ ) );
/**
 * Main Plugin Class
 */
final class Nexura_Short_Links {
	/**
	 * Instance of this class.
	 */
	private static $instance = null;
	/**
	 * Return an instance of this class.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}
	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->includes();
		$this->init_hooks();
	}
	/**
	 * Include required files.
	 */
	private function includes() {
		// Shared helpers
		require_once NEXURA_SHORT_LINKS_DIR . 'includes/class-helpers.php';
		// Database Schema
		require_once NEXURA_SHORT_LINKS_DIR . 'includes/Database/class-db-schema.php';
		// Admin
		if ( is_admin() ) {
			require_once NEXURA_SHORT_LINKS_DIR . 'includes/Admin/class-admin-menu.php';
		}
		// Auto-Generator (the block editor, WP-Cron and WP-CLI publish posts outside wp-admin)
		require_once NEXURA_SHORT_LINKS_DIR . 'includes/Admin/class-auto-generator.php';
		// Email Digest (must also load on WP-Cron, where is_admin() is false)
		require_once NEXURA_SHORT_LINKS_DIR . 'includes/Admin/class-email-digest.php';
		// Frontend (Redirection Engine & Shortcodes)
		require_once NEXURA_SHORT_LINKS_DIR . 'includes/Frontend/class-redirect-engine.php';
		require_once NEXURA_SHORT_LINKS_DIR . 'includes/Frontend/class-shortcodes.php';
	}
	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		register_activation_hook( __FILE__, array( $this, 'activate' ) );
		register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );
		add_action( 'admin_init', array( $this, 'maybe_upgrade' ) );
	}
	/**
	 * Run database schema upgrade only when the plugin version changes.
	 */
	public function maybe_upgrade() {
		if ( NEXURA_SHORT_LINKS_VERSION !== get_option( 'nexura_db_version' ) ) {
			Nexura_Short_Links_DB_Schema::install();
			update_option( 'nexura_db_version', NEXURA_SHORT_LINKS_VERSION );
		}
	}
	/**
	 * Plugin activation hook.
	 */
	public function activate() {
		Nexura_Short_Links_DB_Schema::install();
		update_option( 'nexura_db_version', NEXURA_SHORT_LINKS_VERSION );
	}
	/**
	 * Plugin deactivation hook.
	 */
	public function deactivate() {
		wp_clear_scheduled_hook( Nexura_Short_Links_Email_Digest::CRON_HOOK );
	}
}
/**
 * Initialize the plugin.
 */
function nexura_short_links() {
	return Nexura_Short_Links::get_instance();
}
// Kick off the plugin
nexura_short_links();
