<?php
/**
 * Plugin bootstrap.
 *
 * @package Cokama\Migrate
 */

namespace Cokama\Migrate;

use Cokama\Migrate\Admin\Ajax;
use Cokama\Migrate\Admin\Screens;
use Cokama\Migrate\Cli\Command;
use Cokama\Migrate\Giver\Api;
use Cokama\Migrate\Receiver\PullJob;
use Cokama\Migrate\Vendor\Cokama\Core\Core;

/**
 * Singleton plugin entry.
 */
final class Plugin {

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @var Core|null
	 */
	private $core = null;

	/**
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * @return Core|null
	 */
	public function core() {
		return $this->core;
	}

	/**
	 * Boot core, REST API, job, menu.
	 *
	 * @return void
	 */
	public function boot() {
		if ( null !== $this->core ) {
			return;
		}

		$this->core = Core::boot(
			array(
				'plugin_file'   => COKAMA_MG_FILE,
				'slug'          => 'cokama-migrate',
				'prefix'        => 'cokama_mg',
				'name'          => __( 'Migrate', 'cokama-migrate' ),
				'version'       => COKAMA_MG_VERSION,
				'text_domain'   => 'cokama-migrate',
				'capability'    => 'manage_options',
				'wporg_url'     => 'https://wordpress.org/plugins/cokama-migrate/',
				'description'   => __( 'Copy the Media Library straight from one site to another: no archive, no third party, resumable, verified.', 'cokama-migrate' ),
				'icon'          => 'dashicons-migrate',
				'tagline'       => __( 'Site to site, no archive, no third party. Never overwrites files unless you ask.', 'cokama-migrate' ),
				'site_page_url' => 'https://iworks.ie/wp-tools/migrate/',
				'service_line'  => __( 'Moving a whole site? iWorks Ireland can run the full migration for you →', 'cokama-migrate' ),
			)
		);

		$this->core->jobs()->add( new PullJob() );

		$screens = new Screens( $this->core );
		$this->core->menu()->add_submenu(
			__( 'Migrate', 'cokama-migrate' ),
			__( 'Migrate', 'cokama-migrate' ),
			'cokama-migrate',
			array( $screens, 'render' )
		);

		$api = new Api();
		$api->hooks();

		$ajax = new Ajax();
		$ajax->hooks();

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		Command::register();
	}

	/**
	 * Plugin JS/CSS on our screen only.
	 *
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( null === $this->core || false === strpos( (string) $hook, 'cokama-migrate' ) ) {
			return;
		}
		wp_enqueue_script(
			'cokama-mg-admin',
			COKAMA_MG_URL . 'assets/js/admin.js',
			array( 'cokama_mg-iwt-core' ),
			COKAMA_MG_VERSION,
			true
		);
		wp_localize_script(
			'cokama-mg-admin',
			'cokama_mgAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( Ajax::NONCE ),
				'jobsNonce' => wp_create_nonce( 'cokama_mg_jobs' ),
				'jobId'     => PullJob::ID,
				'strings'   => array(
					'checking'      => __( 'Checking…', 'cokama-migrate' ),
					'check'         => __( 'Check connection', 'cokama-migrate' ),
					'pasteKey'      => __( 'Paste the key from the other site first.', 'cokama-migrate' ),
					'failedRequest' => __( 'The request to this site failed. Reload the page and try again.', 'cokama-migrate' ),
					'creating'      => __( 'Creating…', 'cokama-migrate' ),
					'createKey'     => __( 'Create key', 'cokama-migrate' ),
					'replaceKey'    => __( 'Replace key', 'cokama-migrate' ),
					'keyActive'     => __( 'A key is active.', 'cokama-migrate' ),
					'keyRevoked'    => __( 'Key revoked. Nobody can copy this site until you create a new one.', 'cokama-migrate' ),
					'confirmRevoke' => __( 'Revoke the key? Any copy in progress on the other site will stop.', 'cokama-migrate' ),
					'confirmCancel' => __( 'Cancel the copy? Files already copied stay; running it again skips them.', 'cokama-migrate' ),
					'paused'        => __( 'Paused because the other site stopped answering. Press Resume to carry on where it left off.', 'cokama-migrate' ),
					'cancelled'     => __( 'Cancelled. Files already copied stay in place.', 'cokama-migrate' ),
					'starting'      => __( 'Starting…', 'cokama-migrate' ),
					'viewReport'    => __( 'View full report', 'cokama-migrate' ),
				),
			)
		);
		wp_enqueue_style(
			'cokama-mg-admin',
			COKAMA_MG_URL . 'assets/css/admin.css',
			array( 'cokama_mg-iwt-core' ),
			COKAMA_MG_VERSION
		);
	}
}
