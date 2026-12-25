<?php
/**
 * Plugin Name:     Converseo - Topical Authority
 * Plugin URI:      https://converseo.ai/
 * Description:     AI-powered topical authority suggestions for comprehensive content creation.
 * Author:          Converseo
 * Author URI:      https://converseo.ai/
 * Text Domain:     converseo
 * Domain Path:     /languages/
 * Version:         1.2.0
 * Requires PHP:    8.0
 * Requires at least: 6.0
 * License:         GPL-2.0-or-later
 * License URI:     https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Converseo
 */

namespace Converseo;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin constants.
 */
define( 'CONVERSEO_VERSION', '1.2.0' );
define( 'CONVERSEO_FILE', __FILE__ );
define( 'CONVERSEO_PATH', untrailingslashit( plugin_dir_path( __FILE__ ) ) );
define( 'CONVERSEO_URL', untrailingslashit( plugin_dir_url( __FILE__ ) ) );
define( 'CONVERSEO_BUILD_PATH', CONVERSEO_PATH . '/assets/build' );
define( 'CONVERSEO_BUILD_URL', CONVERSEO_URL . '/assets/build' );
define( 'CONVERSEO_INCLUDES_PATH', CONVERSEO_PATH . '/includes' );

/**
 * Load the autoloader.
 */
require_once CONVERSEO_INCLUDES_PATH . '/class-autoloader.php';

$converseo_autoloader = new Autoloader( CONVERSEO_PATH );
$converseo_autoloader->register();

/**
 * Initialize the plugin.
 *
 * @return Plugin
 */
function converseo_init(): Plugin {
	return Plugin::get_instance();
}

// Initialize the plugin.
add_action( 'plugins_loaded', __NAMESPACE__ . '\\converseo_init' );
