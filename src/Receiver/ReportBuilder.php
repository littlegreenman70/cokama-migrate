<?php
/**
 * Plain-text / Markdown report for a finished copy.
 *
 * @package Cokama\Migrate
 */

namespace Cokama\Migrate\Receiver;

/**
 * Turns a PullJob summary into a readable report.
 */
final class ReportBuilder {

	/**
	 * Headline status for a summary.
	 *
	 * @param array<string,mixed> $summary Summary.
	 * @return string good|recommended|critical
	 */
	public static function status( array $summary ) {
		$c = isset( $summary['c'] ) ? (array) $summary['c'] : array();
		if ( '' !== (string) ( isset( $summary['failed'] ) ? $summary['failed'] : '' ) ) {
			return 'critical';
		}
		if ( ! empty( $c['mismatched'] ) || ! empty( $c['missing'] ) || ! empty( $c['errors'] ) ) {
			return 'recommended';
		}
		return 'good';
	}

	/**
	 * One-line outcome.
	 *
	 * @param array<string,mixed> $summary Summary.
	 * @return string
	 */
	public static function headline( array $summary ) {
		$c = isset( $summary['c'] ) ? (array) $summary['c'] : array();
		if ( '' !== (string) ( isset( $summary['failed'] ) ? $summary['failed'] : '' ) ) {
			return __( 'The copy stopped before it finished.', 'cokama-migrate' );
		}
		$copied        = (int) ( isset( $c['copied'] ) ? $c['copied'] : 0 );
		$same          = (int) ( isset( $c['same'] ) ? $c['same'] : 0 );
		$copied_phrase = sprintf(
			/* translators: 1: number of files, 2: total size */
			_n( 'Copied %1$s file (%2$s).', 'Copied %1$s files (%2$s).', $copied, 'cokama-migrate' ),
			number_format_i18n( $copied ),
			size_format( (int) ( isset( $c['copied_bytes'] ) ? $c['copied_bytes'] : 0 ), 1 )
		);
		$same_phrase = sprintf(
			/* translators: %s: number of files */
			_n( '%s file was already identical and was skipped.', '%s files were already identical and were skipped.', $same, 'cokama-migrate' ),
			number_format_i18n( $same )
		);
		$text = $copied_phrase . ' ' . $same_phrase;
		if ( ! empty( $summary['opts']['verify'] ) ) {
			$verified = (int) ( isset( $c['verified'] ) ? $c['verified'] : 0 );
			$problems = (int) ( isset( $c['mismatched'] ) ? $c['mismatched'] : 0 ) + (int) ( isset( $c['missing'] ) ? $c['missing'] : 0 );
			$text    .= ' ' . ( 0 === $problems
				? sprintf(
					/* translators: %s: number of files */
					_n( '%s file was verified against the other site.', 'All %s files were verified against the other site.', $verified, 'cokama-migrate' ),
					number_format_i18n( $verified )
				)
				: sprintf(
					/* translators: %s: number of files */
					_n( '%s file did not match the other site after copying.', '%s files did not match the other site after copying.', $problems, 'cokama-migrate' ),
					number_format_i18n( $problems )
				) );
		}
		return $text;
	}

	/**
	 * Human label for a skip reason.
	 *
	 * @param string $reason Reason key.
	 * @return string
	 */
	public static function reason_label( $reason ) {
		$labels = array(
			'executable'    => __( 'script file (never copied, for safety)', 'cokama-migrate' ),
			'server_config' => __( 'server config file such as .htaccess (never copied, for safety)', 'cokama-migrate' ),
			'part_file'     => __( 'unfinished download', 'cokama-migrate' ),
			'symlink'       => __( 'symbolic link', 'cokama-migrate' ),
			'hardlink'      => __( 'hard link (never copied, for safety)', 'cokama-migrate' ),
			'not_regular'   => __( 'not a regular file (skipped for safety)', 'cokama-migrate' ),
			'too_large'     => __( 'larger than this PHP build can address (needs 64-bit PHP for files over about 2 GB)', 'cokama-migrate' ),
			'unreadable'    => __( 'unreadable on the other site', 'cokama-migrate' ),
			'bad_name'      => __( 'unsupported file name', 'cokama-migrate' ),
			'backup'        => __( 'backup', 'cokama-migrate' ),
			'cache'         => __( 'cache', 'cokama-migrate' ),
			'vcs'           => __( 'development folder', 'cokama-migrate' ),
			'log'           => __( 'log file', 'cokama-migrate' ),
			'dump'          => __( 'database dump or archive', 'cokama-migrate' ),
		);
		return isset( $labels[ $reason ] ) ? $labels[ $reason ] : $reason;
	}

	/**
	 * Full Markdown report.
	 *
	 * @param array<string,mixed> $summary Summary.
	 * @return string
	 */
	public static function markdown( array $summary ) {
		$c     = isset( $summary['c'] ) ? (array) $summary['c'] : array();
		$t     = isset( $summary['t'] ) ? (array) $summary['t'] : array();
		$lists = isset( $summary['lists'] ) ? (array) $summary['lists'] : array();
		$opts  = isset( $summary['opts'] ) ? (array) $summary['opts'] : array();
		$num   = static function ( $key ) use ( $c ) {
			return number_format_i18n( (int) ( isset( $c[ $key ] ) ? $c[ $key ] : 0 ) );
		};

		$lines   = array();
		$lines[] = '# ' . __( 'Cokama Migrate report', 'cokama-migrate' );
		$lines[] = '';
		$lines[] = '- ' . __( 'From:', 'cokama-migrate' ) . ' ' . ( isset( $summary['giver'] ) ? (string) $summary['giver'] : '' );
		$lines[] = '- ' . __( 'To:', 'cokama-migrate' ) . ' ' . ( isset( $summary['receiver'] ) ? (string) $summary['receiver'] : '' );
		if ( ! empty( $summary['started'] ) ) {
			$lines[] = '- ' . __( 'Started:', 'cokama-migrate' ) . ' ' . wp_date( 'Y-m-d H:i:s T', (int) $summary['started'] );
		}
		if ( ! empty( $summary['finished'] ) ) {
			$lines[] = '- ' . __( 'Finished:', 'cokama-migrate' ) . ' ' . wp_date( 'Y-m-d H:i:s T', (int) $summary['finished'] );
		}
		$lines[] = '- ' . __( 'Options:', 'cokama-migrate' ) . ' '
			. ( ! empty( $opts['replace'] ) ? __( 'replace different files', 'cokama-migrate' ) : __( 'keep different files already here', 'cokama-migrate' ) ) . ', '
			. ( ! empty( $opts['skip_dead_weight'] ) ? __( 'skip backups/caches/logs', 'cokama-migrate' ) : __( 'include backups/caches/logs', 'cokama-migrate' ) ) . ', '
			. ( ! empty( $opts['verify'] ) ? __( 'verify', 'cokama-migrate' ) : __( 'no verification', 'cokama-migrate' ) );
		$lines[] = '';
		$lines[] = '## ' . __( 'Result', 'cokama-migrate' );
		$lines[] = '';
		$lines[] = self::headline( $summary );
		if ( ! empty( $summary['failed'] ) ) {
			$lines[] = '';
			$lines[] = '**' . __( 'Stopped:', 'cokama-migrate' ) . '** ' . (string) $summary['failed'];
			if ( ! empty( $summary['failed_fix'] ) ) {
				$lines[] = '**' . __( 'What to do:', 'cokama-migrate' ) . '** ' . (string) $summary['failed_fix'];
			}
		}
		$nfc = isset( $summary['nfc_names'] ) ? (int) $summary['nfc_names'] : 0;
		if ( $nfc > 0 ) {
			$lines[] = '';
			$lines[] = sprintf(
				/* translators: %s: number of file names */
				_n(
					'%s file name uses a different Unicode form (common when files were uploaded from a Mac). It was copied with its exact name.',
					'%s file names use a different Unicode form (common when files were uploaded from a Mac). They were copied with their exact names.',
					$nfc,
					'cokama-migrate'
				),
				number_format_i18n( $nfc )
			);
		}
		$lines[] = '';
		$lines[] = '| | ' . __( 'Files', 'cokama-migrate' ) . ' |';
		$lines[] = '|---|---|';
		$lines[] = '| ' . __( 'On the other site (after skips)', 'cokama-migrate' ) . ' | ' . number_format_i18n( (int) ( isset( $t['files'] ) ? $t['files'] : 0 ) ) . ' (' . size_format( (int) ( isset( $t['bytes'] ) ? $t['bytes'] : 0 ), 1 ) . ') |';
		$lines[] = '| ' . __( 'Copied', 'cokama-migrate' ) . ' | ' . $num( 'copied' ) . ' |';
		$lines[] = '| ' . __( 'Of which replaced a different file', 'cokama-migrate' ) . ' | ' . $num( 'replaced' ) . ' |';
		$lines[] = '| ' . __( 'Already identical, skipped', 'cokama-migrate' ) . ' | ' . $num( 'same' ) . ' |';
		$lines[] = '| ' . __( 'Different file already here, kept', 'cokama-migrate' ) . ' | ' . $num( 'kept' ) . ' |';
		$lines[] = '| ' . __( 'Skipped (safety / dead weight)', 'cokama-migrate' ) . ' | ' . $num( 'skipped' ) . ' |';
		$lines[] = '| ' . __( 'Errors', 'cokama-migrate' ) . ' | ' . $num( 'errors' ) . ' |';
		if ( ! empty( $opts['verify'] ) ) {
			$lines[] = '| ' . __( 'Verified (SHA-1 match)', 'cokama-migrate' ) . ' | ' . $num( 'verified' ) . ' |';
			$lines[] = '| ' . __( 'Did not match', 'cokama-migrate' ) . ' | ' . $num( 'mismatched' ) . ' |';
			$lines[] = '| ' . __( 'Missing after copy', 'cokama-migrate' ) . ' | ' . $num( 'missing' ) . ' |';
		}

		$sections = array(
			'errors'     => __( 'Errors', 'cokama-migrate' ),
			'mismatched' => __( 'Did not match after copying', 'cokama-migrate' ),
			'missing'    => __( 'Missing after copying', 'cokama-migrate' ),
			'kept'       => __( 'Different file already on this site (kept; tick "Replace" and run again to overwrite)', 'cokama-migrate' ),
			'replaced'   => __( 'Replaced', 'cokama-migrate' ),
			'skipped'    => __( 'Skipped', 'cokama-migrate' ),
		);
		foreach ( $sections as $key => $title ) {
			$items = isset( $lists[ $key ] ) && is_array( $lists[ $key ] ) ? $lists[ $key ] : array();
			if ( empty( $items ) ) {
				continue;
			}
			$lines[] = '';
			$lines[] = '## ' . $title;
			$lines[] = '';
			foreach ( $items as $item ) {
				$line = '- ' . ( isset( $item['p'] ) ? (string) $item['p'] : '' );
				if ( ! empty( $item['dir'] ) ) {
					$line .= '/';
				}
				if ( isset( $item['r'] ) ) {
					$line .= ' (' . self::reason_label( (string) $item['r'] );
					if ( isset( $item['s'] ) && (int) $item['s'] >= 0 && empty( $item['dir'] ) ) {
						$line .= ', ' . size_format( (int) $item['s'], (int) $item['s'] >= 1024 ? 1 : 0 );
					}
					$line .= ')';
				}
				if ( isset( $item['e'] ) ) {
					$line .= ': ' . (string) $item['e'];
				}
				$lines[] = $line;
			}
			$total = (int) ( isset( $c[ $key ] ) ? $c[ $key ] : count( $items ) );
			if ( $total > count( $items ) ) {
				/* translators: %s: number of further items */
				$lines[] = '- ' . sprintf( __( '…and %s more', 'cokama-migrate' ), number_format_i18n( $total - count( $items ) ) );
			}
		}

		$lines[] = '';
		$lines[] = '## ' . __( 'Next steps', 'cokama-migrate' );
		$lines[] = '';
		$lines[] = '- ' . __( 'This copies files only. Media Library entries live in the database: move the database first (or afterwards) with your usual tool.', 'cokama-migrate' );
		$lines[] = '- ' . __( 'If the site address changed, update old URLs in the database, for example with the free Cokama Search & Replace plugin ("Change domain").', 'cokama-migrate' );
		$lines[] = '- ' . __( 'Delete or let expire the migration key on the other site when you are done.', 'cokama-migrate' );
		$lines[] = '';
		$lines[] = '_' . __( 'Generated by Cokama Migrate. Need a custom plugin? iWorks Ireland builds them: https://cokama.com/contact-us', 'cokama-migrate' ) . '_';

		return implode( "\n", $lines ) . "\n";
	}
}
