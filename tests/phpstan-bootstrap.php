<?php
/**
 * PHPStan bootstrap stubs.
 *
 * @package Cokama\Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}
if ( ! defined( 'COKAMA_MG_VERSION' ) ) {
	define( 'COKAMA_MG_VERSION', '1.2.21' );
}
if ( ! defined( 'COKAMA_MG_FILE' ) ) {
	define( 'COKAMA_MG_FILE', '/tmp/cokama-migrate/cokama-migrate.php' );
}
if ( ! defined( 'COKAMA_MG_PATH' ) ) {
	define( 'COKAMA_MG_PATH', '/tmp/cokama-migrate/' );
}
if ( ! defined( 'COKAMA_MG_URL' ) ) {
	define( 'COKAMA_MG_URL', 'https://example.com/wp-content/plugins/cokama-migrate/' );
}
if ( ! defined( 'COKAMA_MG_MIN_PHP' ) ) {
	define( 'COKAMA_MG_MIN_PHP', '7.4' );
}
if ( ! defined( 'COKAMA_MG_MIN_WP' ) ) {
	define( 'COKAMA_MG_MIN_WP', '6.5' );
}

if ( ! class_exists( '\Cokama\Migrate\Vendor\Cokama\Core\Core' ) && is_readable( dirname( __DIR__ ) . '/vendor-prefixed/autoload.php' ) ) {
	require_once dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';
}
