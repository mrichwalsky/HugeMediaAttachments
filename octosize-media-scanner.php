<?php
/**
 * Plugin Name: OctoSize Media Scanner
 * Description: Find oversized images, large uploads, and heavy media in your WordPress media library. 
 * Version: 0.2.0
 * Requires at least: 6.1
 * Requires PHP: 8.0
 * Author: Gas Mark 8, Ltd.
 * Author URI: https://gasmark8.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: octosize-media-scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OCTOSIZE_MEDIA_SCANNER_VERSION', '0.2.0' );
define( 'OCTOSIZE_MEDIA_SCANNER_PLUGIN_FILE', __FILE__ );
define( 'OCTOSIZE_MEDIA_SCANNER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once OCTOSIZE_MEDIA_SCANNER_PLUGIN_DIR . 'includes/class-hma-scanner.php';
require_once OCTOSIZE_MEDIA_SCANNER_PLUGIN_DIR . 'includes/class-hma-plugin.php';

register_deactivation_hook(
	OCTOSIZE_MEDIA_SCANNER_PLUGIN_FILE,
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
