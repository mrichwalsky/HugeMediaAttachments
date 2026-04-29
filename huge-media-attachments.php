<?php
/**
 * Plugin Name: Huge Media Attachments
 * Description: Find very large attachments in the WordPress media library.
 * Version: 0.2.0
 * Requires at least: 6.1
 * Requires PHP: 8.0
 * Author: Gas Mark 8, Ltd.
 * Author URI: https://gasmark8.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: huge-media-attachments
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HMA_VERSION', '0.2.0' );
define( 'HMA_PLUGIN_FILE', __FILE__ );
define( 'HMA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once HMA_PLUGIN_DIR . 'includes/class-hma-scanner.php';
require_once HMA_PLUGIN_DIR . 'includes/class-hma-plugin.php';

register_deactivation_hook(
	HMA_PLUGIN_FILE,
	static function (): void {
		HugeMediaAttachments\Plugin::deactivate();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		HugeMediaAttachments\Plugin::init();
	}
);
