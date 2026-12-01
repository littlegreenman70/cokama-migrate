<?php
/**
 * Uninstall cleanup for Cokama Migrate.
 *
 * @package Cokama\Migrate
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$cokama_mg_prefix = 'cokama_mg_';

// Remove a half-downloaded file left by an unfinished copy.
$cokama_mg_job = get_option( 'cokama_mg_job_migrate_pull' );
if ( is_array( $cokama_mg_job ) && ! empty( $cokama_mg_job['cur']['p'] ) && is_string( $cokama_mg_job['cur']['p'] ) ) {
	$cokama_mg_uploads = wp_upload_dir( null, false );
	$cokama_mg_rel     = $cokama_mg_job['cur']['p'];
	if ( empty( $cokama_mg_uploads['error'] ) && false === strpos( $cokama_mg_rel, '..' ) && false === strpos( $cokama_mg_rel, "\0" ) ) {
		$cokama_mg_part = trailingslashit( $cokama_mg_uploads['basedir'] ) . $cokama_mg_rel . '.cokama-mg-part';
		if ( file_exists( $cokama_mg_part ) ) {
			wp_delete_file( $cokama_mg_part );
		}
	}
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$cokama_mg_options = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( $cokama_mg_prefix ) . '%'
	)
);

if ( is_array( $cokama_mg_options ) ) {
	foreach ( $cokama_mg_options as $cokama_mg_option ) {
		delete_option( $cokama_mg_option );
	}
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$cokama_mg_transients = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_' . $cokama_mg_prefix ) . '%',
		$wpdb->esc_like( '_transient_timeout_' . $cokama_mg_prefix ) . '%'
	)
);

if ( is_array( $cokama_mg_transients ) ) {
	foreach ( $cokama_mg_transients as $cokama_mg_transient_option ) {
		if ( 0 === strpos( $cokama_mg_transient_option, '_transient_timeout_' ) ) {
			$cokama_mg_key = substr( $cokama_mg_transient_option, strlen( '_transient_timeout_' ) );
			delete_transient( $cokama_mg_key );
			continue;
		}
		if ( 0 === strpos( $cokama_mg_transient_option, '_transient_' ) ) {
			$cokama_mg_key = substr( $cokama_mg_transient_option, strlen( '_transient_' ) );
			delete_transient( $cokama_mg_key );
		}
	}
}

if ( is_multisite() ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$cokama_mg_site_options = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( $cokama_mg_prefix ) . '%'
		)
	);
	if ( is_array( $cokama_mg_site_options ) ) {
		foreach ( $cokama_mg_site_options as $cokama_mg_site_option ) {
			delete_site_option( $cokama_mg_site_option );
		}
	}
}
