<?php
/**
 * Admin screens.
 *
 * @package Cokama\Migrate
 */

namespace Cokama\Migrate\Admin;

use Cokama\Migrate\Giver\KeyStore;
use Cokama\Migrate\Receiver\PullJob;
use Cokama\Migrate\Receiver\ReportBuilder;
use Cokama\Migrate\Support\MigrationKey;
use Cokama\Migrate\Vendor\Cokama\Core\Core;
use Cokama\Migrate\Vendor\Cokama\Core\UI;

/**
 * Renders the Copy, Give and Report tabs.
 */
final class Screens {

	/**
	 * @var Core
	 */
	private $core;

	/**
	 * @param Core $core Core.
	 */
	public function __construct( Core $core ) {
		$this->core = $core;
	}

	/**
	 * Menu callback.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'cokama-migrate' ) );
		}

		$this->core->page()->render(
			array(
				'title'   => (string) $this->core->config( 'name' ),
				'version' => (string) $this->core->config( 'version' ),
				'tagline' => (string) $this->core->config( 'tagline' ),
				'tabs'    => array(
					'receive' => __( 'Copy from another site', 'cokama-migrate' ),
					'give'    => __( 'Let another site copy this one', 'cokama-migrate' ),
					'report'  => __( 'Report', 'cokama-migrate' ),
				),
			),
			function ( $active ) {
				if ( 'give' === $active ) {
					$this->render_give();
				} elseif ( 'report' === $active ) {
					$this->render_report();
				} else {
					$this->render_receive();
				}
			}
		);
	}

	/**
	 * "Expires in 23 hours" / "Expired".
	 *
	 * @param int $expires Unix time.
	 * @return string
	 */
	public static function expires_label( $expires ) {
		if ( $expires <= time() ) {
			return __( 'Expired', 'cokama-migrate' );
		}
		/* translators: %s: human time difference, e.g. "23 hours" */
		return sprintf( __( 'Expires in %s', 'cokama-migrate' ), human_time_diff( time(), $expires ) );
	}

	/**
	 * Receiving side.
	 *
	 * @return void
	 */
	private function render_receive() {
		$status     = Ajax::status_payload();
		$stored     = MigrationKey::decode( (string) get_option( PullJob::KEY_OPTION, '' ) );
		$running    = ! empty( $status['exists'] ) && empty( $status['done'] ) && empty( $status['cancelled'] );
		$show_step2 = null !== $stored || $running;

		echo '<div class="cokama-mg-intro">';
		echo '<p>' . esc_html__( 'Copies the Media Library files (everything in wp-content/uploads) from another WordPress site straight to this one. Nothing is zipped up first and nothing goes through a third-party server, so it works even when the other site is nearly out of disk space or has a small upload limit.', 'cokama-migrate' ) . '</p>';
		echo '<ol class="cokama-mg-steps">';
		echo '<li>' . esc_html__( 'Install Cokama Migrate on both sites.', 'cokama-migrate' ) . '</li>';
		echo '<li>' . esc_html__( 'On the site you are copying from, open "Let another site copy this one" and create a key.', 'cokama-migrate' ) . '</li>';
		echo '<li>' . esc_html__( 'Paste the key below, check the connection, then start copying. You can close the tab and resume later.', 'cokama-migrate' ) . '</li>';
		echo '</ol>';
		echo '</div>';

		// Step 1.
		echo '<section class="cokama-mg-card" aria-labelledby="cokama-mg-step1-title">';
		echo '<h2 id="cokama-mg-step1-title">' . esc_html__( '1. Connect to the other site', 'cokama-migrate' ) . '</h2>';
		if ( null !== $stored ) {
			echo '<p class="cokama-mg-connected" data-cokama-mg-connected>';
			/* translators: %s: other site's address */
			echo esc_html( sprintf( __( 'Using the key for %s.', 'cokama-migrate' ), $stored['h'] ) ) . ' ';
			echo '<button type="button" class="button-link" data-cokama-mg-forget>' . esc_html__( 'Use a different key', 'cokama-migrate' ) . '</button>';
			echo '</p>';
		} elseif (
			! empty( $status['done'] )
			&& empty( $status['cancelled'] )
			&& ! empty( $status['exists'] )
			&& isset( $status['status'] )
			&& 'critical' !== $status['status']
		) {
			// Successful run cleared the key: prompt for a fresh paste to copy again.
			echo '<p class="cokama-mg-done-hint" data-cokama-mg-done-hint>' . esc_html__( 'Done. To copy again (for example, to pick up new uploads), paste a fresh key.', 'cokama-migrate' ) . '</p>';
		}
		echo '<div class="cokama-mg-key-form"' . ( null !== $stored ? ' hidden' : '' ) . ' data-cokama-mg-key-form>';
		echo '<label for="cokama-mg-key" class="cokama-mg-label">' . esc_html__( 'Migration key from the other site', 'cokama-migrate' ) . '</label>';
		echo '<textarea id="cokama-mg-key" class="large-text code" rows="3" spellcheck="false" autocomplete="off" placeholder="cokama_mg1.…"></textarea>';
		echo '<p><button type="button" class="button button-primary" data-cokama-mg-preflight>' . esc_html__( 'Check connection', 'cokama-migrate' ) . '</button></p>';
		echo '</div>';
		echo '<div class="cokama-mg-preflight" data-cokama-mg-preflight-results aria-live="polite"></div>';
		echo '</section>';

		// Step 2.
		echo '<section class="cokama-mg-card" aria-labelledby="cokama-mg-step2-title" data-cokama-mg-step2' . ( $show_step2 ? '' : ' hidden' ) . '>';
		echo '<h2 id="cokama-mg-step2-title">' . esc_html__( '2. Copy the files', 'cokama-migrate' ) . '</h2>';
		echo '<fieldset class="cokama-mg-options" data-cokama-mg-options' . ( $running ? ' disabled' : '' ) . '>';
		echo '<legend class="screen-reader-text">' . esc_html__( 'Copy options', 'cokama-migrate' ) . '</legend>';
		echo '<p><label><input type="checkbox" name="skip_dead_weight" value="1" checked> ' . esc_html__( 'Skip backups, caches, logs and database dumps (recommended)', 'cokama-migrate' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="replace" value="1"> ' . esc_html__( 'Replace files that already exist here but are different', 'cokama-migrate' ) . '</label><br><span class="description">' . esc_html__( 'Off by default, so nothing on this site is overwritten. Files that are already identical are always skipped, so running the copy again only fetches what changed.', 'cokama-migrate' ) . '</span></p>';
		echo '<p><label><input type="checkbox" name="verify" value="1" checked> ' . esc_html__( 'Verify every file against the other site when finished (SHA-1)', 'cokama-migrate' ) . '</label></p>';
		echo '</fieldset>';

		$mode = 'idle';
		if ( $running ) {
			$mode = 'resume';
		}
		echo '<div class="iwt-toolbar" data-cokama-mg-toolbar data-mode="' . esc_attr( $mode ) . '">';
		echo '<button type="button" class="button button-primary" data-cokama-mg-start' . ( 'idle' === $mode ? '' : ' hidden' ) . '>' . esc_html__( 'Start copying', 'cokama-migrate' ) . '</button>';
		echo '<button type="button" class="button button-primary" data-cokama-mg-resume' . ( 'resume' === $mode ? '' : ' hidden' ) . '>' . esc_html__( 'Resume', 'cokama-migrate' ) . '</button>';
		echo '<button type="button" class="button" data-cokama-mg-cancel' . ( 'resume' === $mode ? '' : ' hidden' ) . '>' . esc_html__( 'Cancel', 'cokama-migrate' ) . '</button>';
		echo '</div>';

		$progress = UI::progress( 'cokama-mg-pull' );
		if ( ! $running ) {
			$progress = str_replace( 'class="iwt-progress"', 'class="iwt-progress is-idle"', $progress );
		}
		echo wp_kses( $progress, UI::allowed_html() );

		$stats = isset( $status['stats'] ) ? (array) $status['stats'] : array();
		echo '<dl class="cokama-mg-stats" data-cokama-mg-stats' . ( ! empty( $status['exists'] ) && empty( $status['cancelled'] ) ? '' : ' hidden' ) . '>';
		$labels = array(
			'copied'  => __( 'Copied', 'cokama-migrate' ),
			'bytes'   => __( 'Size copied', 'cokama-migrate' ),
			'same'    => __( 'Already identical', 'cokama-migrate' ),
			'kept'    => __( 'Kept (different here)', 'cokama-migrate' ),
			'skipped' => __( 'Skipped', 'cokama-migrate' ),
			'errors'  => __( 'Errors', 'cokama-migrate' ),
		);
		foreach ( $labels as $key => $label ) {
			echo '<div><dt>' . esc_html( $label ) . '</dt><dd data-stat="' . esc_attr( $key ) . '">' . esc_html( isset( $stats[ $key ] ) ? (string) $stats[ $key ] : '0' ) . '</dd></div>';
		}
		echo '</dl>';

		echo '<div class="cokama-mg-outcome" data-cokama-mg-outcome aria-live="polite">';
		if ( ! empty( $status['done'] ) && empty( $status['cancelled'] ) && isset( $status['headline'] ) ) {
			$this->echo_outcome( (string) $status['status'], (string) $status['headline'], isset( $status['failed'] ) ? (string) $status['failed'] : '' );
		}
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Outcome box after a run.
	 *
	 * @param string $status   good|recommended|critical.
	 * @param string $headline Text.
	 * @param string $fix      What to do (failures).
	 * @return void
	 */
	private function echo_outcome( $status, $headline, $fix ) {
		echo '<div class="cokama-mg-outcome__box cokama-mg-outcome__box--' . esc_attr( $status ) . '">';
		echo wp_kses( UI::status_badge( $status ) . ' ', UI::allowed_html() );
		echo '<strong>' . esc_html( $headline ) . '</strong>';
		if ( '' !== $fix ) {
			echo '<p>' . esc_html( $fix ) . '</p>';
		}
		$url = add_query_arg( 'tab', 'report' );
		echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'View full report', 'cokama-migrate' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Giving side.
	 *
	 * @return void
	 */
	private function render_give() {
		$stored = KeyStore::stored();
		$active = KeyStore::active();

		echo '<p>' . esc_html__( 'Create a key to let another site copy this site\'s Media Library files. The other site can only read files in wp-content/uploads; it cannot change anything here, see your database or reach any other folder. Script files and server config files (.php, .htaccess and similar) are never sent.', 'cokama-migrate' ) . '</p>';

		echo '<section class="cokama-mg-card" aria-labelledby="cokama-mg-give-title">';
		echo '<h2 id="cokama-mg-give-title">' . esc_html__( 'Migration key', 'cokama-migrate' ) . '</h2>';

		echo '<p class="cokama-mg-key-status" data-cokama-mg-key-status>';
		if ( null !== $active ) {
			echo wp_kses( UI::status_badge( 'good' ) . ' ', UI::allowed_html() );
			echo esc_html( __( 'A key is active.', 'cokama-migrate' ) . ' ' . self::expires_label( (int) $active['expires'] ) . '.' );
			if ( ! empty( $active['last_used'] ) ) {
				/* translators: %s: human time difference */
				echo ' ' . esc_html( sprintf( __( 'Last used %s ago.', 'cokama-migrate' ), human_time_diff( (int) $active['last_used'], time() ) ) );
			}
		} elseif ( null !== $stored ) {
			echo esc_html__( 'The last key has expired. Nobody can copy this site until you create a new one.', 'cokama-migrate' );
		} else {
			echo esc_html__( 'No key yet. Nobody can copy this site until you create one.', 'cokama-migrate' );
		}
		echo '</p>';

		echo '<div class="cokama-mg-key-create">';
		echo '<label for="cokama-mg-lifetime">' . esc_html__( 'Key works for', 'cokama-migrate' ) . '</label> ';
		echo '<select id="cokama-mg-lifetime">';
		echo '<option value="1h">' . esc_html__( '1 hour', 'cokama-migrate' ) . '</option>';
		echo '<option value="24h" selected>' . esc_html__( '24 hours', 'cokama-migrate' ) . '</option>';
		echo '<option value="7d">' . esc_html__( '7 days', 'cokama-migrate' ) . '</option>';
		echo '</select> ';
		echo '<button type="button" class="button button-primary" data-cokama-mg-key-create>' . esc_html( null === $active ? __( 'Create key', 'cokama-migrate' ) : __( 'Replace key', 'cokama-migrate' ) ) . '</button> ';
		echo '<button type="button" class="button" data-cokama-mg-key-revoke' . ( null === $stored ? ' hidden' : '' ) . '>' . esc_html__( 'Revoke key', 'cokama-migrate' ) . '</button>';
		echo '</div>';

		echo '<div class="cokama-mg-key-output" data-cokama-mg-key-output hidden>';
		echo '<p><strong>' . esc_html__( 'Copy this key now and paste it into the site you are copying to. For security it is only shown once.', 'cokama-migrate' ) . '</strong></p>';
		echo '<pre id="cokama-mg-key-value" class="cokama-mg-key-value" tabindex="0"></pre>';
		echo wp_kses( UI::copy_button( 'cokama-mg-key-value' ), UI::allowed_html() );
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Last report.
	 *
	 * @return void
	 */
	private function render_report() {
		$summary = get_option( 'cokama_mg_last_report', null );
		if ( ! is_array( $summary ) ) {
			echo '<div class="iwt-empty">';
			echo '<h2 class="iwt-empty__title">' . esc_html__( 'No copy has run on this site yet', 'cokama-migrate' ) . '</h2>';
			echo '<p class="iwt-empty__body">' . esc_html__( 'After a copy finishes, its full report (what was copied, skipped, kept and verified) appears here.', 'cokama-migrate' ) . '</p>';
			echo '</div>';
			return;
		}
		$markdown = ReportBuilder::markdown( $summary );
		$this->echo_outcome_simple( ReportBuilder::status( $summary ), ReportBuilder::headline( $summary ) );
		echo '<div class="iwt-toolbar">';
		echo wp_kses( UI::copy_button( 'cokama-mg-report' ), UI::allowed_html() );
		echo ' <a class="button" href="' . esc_url( $this->core->report()->store_for_download( $markdown ) ) . '">' . esc_html__( 'Download report', 'cokama-migrate' ) . '</a>';
		echo '</div>';
		echo '<pre id="cokama-mg-report" class="cokama-mg-report">' . esc_html( $markdown ) . '</pre>';
	}

	/**
	 * Outcome line without the report button.
	 *
	 * @param string $status   Status.
	 * @param string $headline Text.
	 * @return void
	 */
	private function echo_outcome_simple( $status, $headline ) {
		echo '<div class="cokama-mg-outcome__box cokama-mg-outcome__box--' . esc_attr( $status ) . '">';
		echo wp_kses( UI::status_badge( $status ) . ' ', UI::allowed_html() );
		echo '<strong>' . esc_html( $headline ) . '</strong>';
		echo '</div>';
	}
}
