<?php
/**
 * Plugin Name:       Cokama Migrate
 * Plugin URI:        https://iworks.ie/wp-tools/migrate/
 * Description:       Copy your Media Library straight from one WordPress site to another. No archive, no third party, resumable, with a verification report.
 * Version:           1.2.20
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            iWorks Ireland
 * Author URI:        https://iworks.ie/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cokama-migrate
 * Domain Path:       /languages
 *
 * @package Cokama\Migrate
 */

defined( 'ABSPATH' ) || exit;

define( 'COKAMA_MG_VERSION', '1.2.20' );
define( 'COKAMA_MG_FILE', __FILE__ );
define( 'COKAMA_MG_PATH', plugin_dir_path( __FILE__ ) );
define( 'COKAMA_MG_URL', plugin_dir_url( __FILE__ ) );
define( 'COKAMA_MG_MIN_PHP', '7.4' );
define( 'COKAMA_MG_MIN_WP', '6.5' );

/**
 * Admin notice when requirements are not met.
 *
 * @param string $message Notice text.
 * @return void
 */
function cokama_mg_requirements_notice( $message ) {
	add_action(
		'admin_notices',
		static function () use ( $message ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
		}
	);
}

if ( version_compare( PHP_VERSION, COKAMA_MG_MIN_PHP, '<' ) ) {
	cokama_mg_requirements_notice(
		sprintf(
			/* translators: 1: required PHP version, 2: current PHP version */
			__( 'Cokama Migrate requires PHP %1$s or higher. This site is running PHP %2$s.', 'cokama-migrate' ),
			COKAMA_MG_MIN_PHP,
			PHP_VERSION
		)
	);
	return;
}

global $wp_version;
if ( isset( $wp_version ) && version_compare( $wp_version, COKAMA_MG_MIN_WP, '<' ) ) {
	cokama_mg_requirements_notice(
		sprintf(
			/* translators: 1: required WordPress version, 2: current WordPress version */
			__( 'Cokama Migrate requires WordPress %1$s or higher. This site is running WordPress %2$s.', 'cokama-migrate' ),
			COKAMA_MG_MIN_WP,
			$wp_version
		)
	);
	return;
}

$cokama_mg_prefixed = COKAMA_MG_PATH . 'vendor-prefixed/autoload.php';
if ( ! is_readable( $cokama_mg_prefixed ) ) {
	cokama_mg_requirements_notice(
		__( 'Cokama Migrate is missing its vendor-prefixed library. Run composer install, or install the release zip from wordpress.org.', 'cokama-migrate' )
	);
	return;
}
require_once $cokama_mg_prefixed;

$cokama_mg_autoload = COKAMA_MG_PATH . 'vendor/autoload.php';
if ( is_readable( $cokama_mg_autoload ) ) {
	require_once $cokama_mg_autoload;
} else {
	spl_autoload_register(
		static function ( $class_name ) {
			$prefix = 'Cokama\\Migrate\\';
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				return;
			}
			$relative = substr( $class_name, strlen( $prefix ) );
			$file     = COKAMA_MG_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( '\Cokama\Migrate\Vendor\Cokama\Core\Core' ) ) {
			cokama_mg_requirements_notice(
				__( 'Cokama Migrate could not load its shared tools library.', 'cokama-migrate' )
			);
			return;
		}
		if ( is_multisite() ) {
			cokama_mg_requirements_notice(
				__( 'Cokama Migrate does not support multisite networks yet, so it has not loaded. It works on single WordPress sites.', 'cokama-migrate' )
			);
			return;
		}
		// Boot after init so __() / translate() are not called too early (WP 6.7+).
		add_action(
			'init',
			static function () {
				\Cokama\Migrate\Plugin::instance()->boot();
			},
			5
		);
	},
	5
);
