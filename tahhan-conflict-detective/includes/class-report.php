<?php
/**
 * Printable site report with agency branding.
 *
 * @package TahhanConflictDetective
 * @since   2.9.0
 */

declare( strict_types=1 );

namespace TahhanConflictDetective;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a client-ready health report for a chosen period. The browser's
 * "Print → Save as PDF" turns it into a PDF: a print stylesheet hides the
 * WordPress admin chrome. No PDF library, no external service.
 *
 * Branding (agency name, logo from the media library, accent colour, footer
 * text) is stored per site in the tahcd_report_branding option.
 *
 * @since 2.9.0
 */
final class Report {

	const OPTION        = 'tahcd_report_branding';
	const PERIODS       = array( 7, 30, 90 );
	const DEFAULT_COLOR = '#2271b1';

	public static function init(): void {
		add_action( 'wp_ajax_tahcd_report_save', array( __CLASS__, 'ajax_save' ) );
	}

	/**
	 * @return array{name: string, logo_id: int, color: string, footer: string}
	 */
	public static function get_branding(): array {
		$raw   = get_option( self::OPTION );
		$raw   = is_array( $raw ) ? $raw : array();
		$color = sanitize_hex_color( trim( (string) ( $raw['color'] ?? '' ) ) );

		return array(
			'name'    => isset( $raw['name'] ) ? (string) $raw['name'] : '',
			'logo_id' => isset( $raw['logo_id'] ) ? absint( $raw['logo_id'] ) : 0,
			'color'   => $color ? $color : self::DEFAULT_COLOR,
			'footer'  => isset( $raw['footer'] ) ? (string) $raw['footer'] : '',
		);
	}

	// -------------------------------------------------------------------------
	// Data
	// -------------------------------------------------------------------------

	/**
	 * Collects everything the report shows for the last $days days.
	 *
	 * @return array<string, mixed>
	 */
	public static function collect( int $days, bool $include_log ): array {
		$cutoff    = time() - $days * DAY_IN_SECONDS;
		$fatal_24h = 0;

		// Error log: counts per type and per plugin, never message text.
		$error_types   = array( 'fatal' => 0, 'warning' => 0, 'notice' => 0, 'deprecated' => 0 );
		$error_plugins = array();
		$log_capped    = false;
		if ( $include_log ) {
			$entries = Error_Log::get_entries( 500 );
			// Only the newest 500 entries are read; say so when older ones may be missing.
			$oldest     = $entries ? strtotime( (string) end( $entries )['time'] ) : false;
			$log_capped = count( $entries ) >= 500 && false !== $oldest && $oldest > $cutoff;
			foreach ( $entries as $entry ) {
				$ts = '' !== $entry['time'] ? strtotime( $entry['time'] ) : false;
				if ( false === $ts || $ts < $cutoff ) {
					continue;
				}
				$type                   = isset( $error_types[ $entry['type'] ] ) ? $entry['type'] : 'notice';
				$error_types[ $type ]++;
				if ( 'fatal' === $type && $ts >= time() - DAY_IN_SECONDS ) {
					$fatal_24h++;
				}
				$plugin                 = '' !== $entry['plugin_name'] ? $entry['plugin_name'] : __( 'WordPress core / unknown', 'tahhan-conflict-detective' );
				$error_plugins[ $plugin ] = ( $error_plugins[ $plugin ] ?? 0 ) + 1;
			}
			arsort( $error_plugins );
		}

		$changes = array_values( array_filter(
			Change_History::get_recent( 500 ),
			static function ( $row ) use ( $cutoff ) {
				$ts = strtotime( (string) ( $row->changed_at ?? '' ) . ' UTC' );
				return false !== $ts && $ts >= $cutoff;
			}
		) );

		// Conflict scores count errors from the error log (shared on multisite), so
		// they follow the same visibility rule. Scanner looks back 30 days at most.
		$conflicts = ! $include_log ? array() : array_values( array_filter(
			Conflict_Scanner::analyse( 10 ),
			static function ( $s ) use ( $cutoff ) {
				$ts = strtotime( (string) $s['changed_at'] . ' UTC' );
				return (int) $s['confidence'] >= Conflict_Scanner::CONFLICT_THRESHOLD && false !== $ts && $ts >= $cutoff;
			}
		) );

		$scan          = Health_Scan::get_last_scan();
		$health_issues = array();
		if ( $scan ) {
			foreach ( array( 'plugins', 'theme', 'server' ) as $section ) {
				foreach ( $scan[ $section ]['issues'] ?? array() as $issue ) {
					$health_issues[] = array(
						'type'     => (string) ( $issue['type'] ?? '' ),
						'message'  => (string) ( $issue['message'] ?? '' ),
						'critical' => in_array( $issue['type'] ?? '', Health_Scan::CRITICAL_TYPES, true ),
					);
				}
			}
			// Critical issues first.
			usort( $health_issues, static fn( $a, $b ) => (int) $b['critical'] <=> (int) $a['critical'] );
		}

		$heavy = array_filter(
			Performance::get_data(),
			static fn( $row ) => in_array( $row['status'] ?? '', array( 'slow', 'heavy' ), true )
		);

		// Same rules as the remote status endpoint, applied only to data this user may see.
		$critical_health = count( array_filter( $health_issues, static fn( $i ) => $i['critical'] ) );
		$top             = $conflicts ? (int) $conflicts[0]['confidence'] : 0;
		if ( $fatal_24h > 0 || $top >= Conflict_Scanner::CRITICAL_THRESHOLD ) {
			$status = 'critical';
		} elseif ( $conflicts || $critical_health > 0 ) {
			$status = 'warning';
		} else {
			$status = 'ok';
		}

		$data = array(
			'days'          => $days,
			'status'        => $status,
			'conflicts'     => $conflicts,
			'error_types'   => $error_types,
			'log_capped'    => $log_capped,
			'error_plugins' => array_slice( $error_plugins, 0, 5, true ),
			'include_log'   => $include_log,
			'changes'       => $changes,
			'health'        => $health_issues,
			'scanned_at'    => $scan ? (string) $scan['scanned_at'] : '',
			'heavy'         => array_slice( $heavy, 0, 10, true ),
			'active'        => count( Safe_Mode::raw_active_plugins() ),
		);
		$data['recommendations'] = self::recommendations( $data );

		return $data;
	}

	/**
	 * Prioritised, plain-language action list.
	 *
	 * @param  array<string, mixed> $data
	 * @return string[]
	 */
	public static function recommendations( array $data ): array {
		$out = array();

		if ( $data['include_log'] && $data['error_types']['fatal'] > 0 ) {
			/* translators: %d: number of fatal errors */
			$out[] = sprintf( _n( 'Investigate %d fatal error from this period in the Error Log — fatal errors break pages for visitors.', 'Investigate %d fatal errors from this period in the Error Log — fatal errors break pages for visitors.', $data['error_types']['fatal'], 'tahhan-conflict-detective' ), $data['error_types']['fatal'] );
		}

		foreach ( array_slice( $data['conflicts'], 0, 3 ) as $conflict ) {
			/* translators: 1: plugin name, 2: confidence percentage */
			$out[] = sprintf( __( 'Test "%1$s" with Safe Mode — it is a likely cause of recent errors (%2$d%% confidence).', 'tahhan-conflict-detective' ), (string) $conflict['plugin_name'], (int) $conflict['confidence'] );
		}

		$updates = 0;
		foreach ( $data['health'] as $issue ) {
			if ( $issue['critical'] ) {
				$out[] = $issue['message'];
			} elseif ( in_array( $issue['type'], array( 'update-available', 'wp-update', 'outdated' ), true ) ) {
				$updates++;
			}
		}
		if ( $updates > 0 ) {
			/* translators: %d: number of update-related findings */
			$out[] = sprintf( _n( 'Review %d pending update or outdated component.', 'Review %d pending updates or outdated components.', $updates, 'tahhan-conflict-detective' ), $updates );
		}

		foreach ( array_slice( $data['heavy'], 0, 3 ) as $row ) {
			/* translators: 1: plugin name, 2: load time in ms, 3: number of queries */
			$out[] = sprintf( __( 'Check whether "%1$s" is needed on every page — it added %2$s ms and %3$d database queries to the load.', 'tahhan-conflict-detective' ), (string) $row['name'], number_format_i18n( (float) $row['time_ms'], 0 ), (int) $row['queries'] );
		}

		if ( '' === $data['scanned_at'] ) {
			$out[] = __( 'Run a Health Scan so the next report includes plugin, theme and server checks.', 'tahhan-conflict-detective' );
		}

		return $out;
	}

	// -------------------------------------------------------------------------
	// AJAX
	// -------------------------------------------------------------------------

	public static function ajax_save(): void {
		check_ajax_referer( 'tahcd_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'tahhan-conflict-detective' ) ), 403 );
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$field = static function ( string $name ): string {
			return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
		};
		// phpcs:enable

		$logo_id = absint( $field( 'logo_id' ) );
		if ( $logo_id > 0 && ( ! wp_attachment_is_image( $logo_id ) || ! current_user_can( 'read_post', $logo_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'The selected logo is not an image.', 'tahhan-conflict-detective' ) ) );
			return;
		}
		$color = sanitize_hex_color( $field( 'color' ) );

		update_option(
			self::OPTION,
			array(
				'name'    => mb_substr( $field( 'name' ), 0, 80 ),
				'logo_id' => $logo_id,
				'color'   => $color ? $color : self::DEFAULT_COLOR,
				'footer'  => mb_substr( $field( 'footer' ), 0, 200 ),
			),
			false
		);

		wp_send_json_success( array( 'message' => __( 'Report branding saved.', 'tahhan-conflict-detective' ) ) );
	}

	// -------------------------------------------------------------------------
	// Render
	// -------------------------------------------------------------------------

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'tahhan-conflict-detective' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter.
		$days = isset( $_GET['period'] ) ? absint( $_GET['period'] ) : 30;
		$days = in_array( $days, self::PERIODS, true ) ? $days : 30;

		$branding = self::get_branding();
		// The error log is shared by all sites of a network: only network admins may see it.
		$data = self::collect( $days, current_user_can( Dashboard::sensitive_cap() ) );

		self::render_toolbar( $days );
		self::render_branding_form( $branding );
		self::render_report( $data, $branding );
	}

	private static function render_toolbar( int $days ): void {
		echo '<div class="tahcd-report-toolbar pcd-card pcd-card--full">';
		echo '<div id="tahcd-report-notice" aria-live="polite"></div>';
		echo '<div class="tahcd-form-row">';
		echo '<span>' . esc_html__( 'Period:', 'tahhan-conflict-detective' ) . '</span>';
		foreach ( self::PERIODS as $period ) {
			printf(
				'<a href="%s" class="button%s"%s>%s</a>',
				esc_url( add_query_arg( array( 'page' => Dashboard::PAGE_SLUG, 'tab' => 'report', 'period' => $period ), admin_url( 'admin.php' ) ) ),
				$period === $days ? ' button-primary' : '',
				$period === $days ? ' aria-current="true"' : '',
				/* translators: %d: number of days */
				esc_html( sprintf( _n( 'Last %d day', 'Last %d days', $period, 'tahhan-conflict-detective' ), $period ) )
			);
		}
		echo '<button type="button" id="tahcd-report-print" class="button button-primary"><span class="dashicons dashicons-printer" aria-hidden="true"></span> ' . esc_html__( 'Print / Save as PDF', 'tahhan-conflict-detective' ) . '</button>';
		echo '</div>';
		echo '<p class="tahcd-hint">' . esc_html__( 'In the print dialog choose "Save as PDF" as the destination. Only the report is printed — the WordPress menus are hidden automatically.', 'tahhan-conflict-detective' ) . '</p>';
		echo '</div>';
	}

	/**
	 * @param array{name: string, logo_id: int, color: string, footer: string} $branding
	 */
	private static function render_branding_form( array $branding ): void {
		$logo_url = $branding['logo_id'] ? (string) wp_get_attachment_image_url( $branding['logo_id'], 'medium' ) : '';

		echo '<details class="tahcd-report-branding pcd-card pcd-card--full">';
		echo '<summary class="pcd-card__title">' . esc_html__( 'Branding (white label)', 'tahhan-conflict-detective' ) . '</summary>';
		echo '<form id="tahcd-report-branding" class="tahcd-form-stack">';
		printf(
			'<label>%s<input type="text" name="name" maxlength="80" value="%s" placeholder="%s"></label>',
			esc_html__( 'Agency or company name', 'tahhan-conflict-detective' ),
			esc_attr( $branding['name'] ),
			esc_attr__( 'e.g. Your Agency', 'tahhan-conflict-detective' )
		);
		echo '<div class="tahcd-form-row">';
		echo '<input type="hidden" name="logo_id" value="' . esc_attr( (string) $branding['logo_id'] ) . '">';
		// A plain <img> on purpose: the media-library picker swaps its src in JS.
		echo '<img class="tahcd-logo-preview" alt="" src="' . esc_url( $logo_url ) . '"' . ( '' === $logo_url ? ' hidden' : '' ) . '>'; // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage -- live preview updated by the media picker.
		echo '<button type="button" id="tahcd-logo-select" class="button">' . esc_html__( 'Choose logo', 'tahhan-conflict-detective' ) . '</button>';
		echo '<button type="button" id="tahcd-logo-remove" class="button"' . ( '' === $logo_url ? ' hidden' : '' ) . '>' . esc_html__( 'Remove logo', 'tahhan-conflict-detective' ) . '</button>';
		echo '</div>';
		printf(
			'<label class="tahcd-check">%s <input type="color" name="color" value="%s"></label>',
			esc_html__( 'Accent colour', 'tahhan-conflict-detective' ),
			esc_attr( $branding['color'] )
		);
		printf(
			'<label>%s<input type="text" name="footer" maxlength="200" value="%s" placeholder="%s"></label>',
			esc_html__( 'Footer text', 'tahhan-conflict-detective' ),
			esc_attr( $branding['footer'] ),
			esc_attr__( 'e.g. Questions? Contact support@your-agency.example', 'tahhan-conflict-detective' )
		);
		echo '<div class="tahcd-form-row"><button type="submit" class="button button-primary">' . esc_html__( 'Save branding', 'tahhan-conflict-detective' ) . '</button></div>';
		echo '</form>';
		echo '</details>';
	}

	/**
	 * @param array<string, mixed>                                              $data
	 * @param array{name: string, logo_id: int, color: string, footer: string} $branding
	 */
	private static function render_report( array $data, array $branding ): void {
		$site_name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$labels    = array(
			'ok'       => array( 'pcd-badge--ok', __( 'All clear', 'tahhan-conflict-detective' ) ),
			'warning'  => array( 'pcd-badge--warning', __( 'Needs attention', 'tahhan-conflict-detective' ) ),
			'critical' => array( 'pcd-badge--error', __( 'Critical', 'tahhan-conflict-detective' ) ),
		);
		$badge = $labels[ $data['status'] ] ?? $labels['ok'];

		// The colour is validated by sanitize_hex_color(); esc_attr() for the attribute context.
		echo '<article id="tahcd-report" class="tahcd-report pcd-card pcd-card--full" style="--tahcd-accent:' . esc_attr( $branding['color'] ) . '">';

		echo '<header class="tahcd-report__header">';
		echo '<div>';
		if ( $branding['logo_id'] ) {
			echo wp_get_attachment_image( $branding['logo_id'], 'medium', false, array( 'class' => 'tahcd-report__logo', 'alt' => $branding['name'] ) );
		}
		if ( '' !== $branding['name'] ) {
			echo '<p class="tahcd-report__agency">' . esc_html( $branding['name'] ) . '</p>';
		}
		echo '</div>';
		echo '<div class="tahcd-report__meta">';
		echo '<h2 class="tahcd-report__title">' . esc_html__( 'Website health report', 'tahhan-conflict-detective' ) . '</h2>';
		echo '<p><strong>' . esc_html( $site_name ) . '</strong><br>' . esc_html( home_url( '/' ) ) . '</p>';
		echo '<p>' . esc_html( sprintf(
			/* translators: 1: number of days, 2: start date, 3: end date */
			__( 'Last %1$d days: %2$s – %3$s', 'tahhan-conflict-detective' ),
			$data['days'],
			wp_date( get_option( 'date_format' ), time() - $data['days'] * DAY_IN_SECONDS ),
			wp_date( get_option( 'date_format' ) )
		) ) . '</p>';
		echo '</div>';
		echo '</header>';

		// Executive summary.
		echo '<section class="tahcd-report__section">';
		echo '<h3>' . esc_html__( 'Summary', 'tahhan-conflict-detective' ) . '</h3>';
		echo '<p class="tahcd-report__status">' . esc_html__( 'Overall status:', 'tahhan-conflict-detective' ) . ' <span class="pcd-badge ' . esc_attr( $badge[0] ) . '">' . esc_html( $badge[1] ) . '</span></p>';
		$critical = count( array_filter( $data['health'], static fn( $i ) => $i['critical'] ) );
		echo '<div class="pcd-stats-bar">';
		Dashboard::stat_card( (string) count( $data['conflicts'] ), __( 'Likely conflicts', 'tahhan-conflict-detective' ), 'scan', $data['conflicts'] ? 'warning' : 'ok' );
		if ( $data['include_log'] ) {
			Dashboard::stat_card( (string) $data['error_types']['fatal'], __( 'Fatal errors', 'tahhan-conflict-detective' ), 'error', $data['error_types']['fatal'] ? 'danger' : 'ok' );
		}
		Dashboard::stat_card( (string) $critical, __( 'Critical health issues', 'tahhan-conflict-detective' ), 'site', $critical ? 'danger' : 'ok' );
		Dashboard::stat_card( (string) count( $data['changes'] ), __( 'Plugin changes', 'tahhan-conflict-detective' ), 'history', 'neutral' );
		echo '</div>';
		echo '</section>';

		// Recommendations.
		echo '<section class="tahcd-report__section">';
		echo '<h3>' . esc_html__( 'Recommended actions', 'tahhan-conflict-detective' ) . '</h3>';
		if ( empty( $data['recommendations'] ) ) {
			echo '<p>' . esc_html__( 'No action needed — no problems were detected in this period.', 'tahhan-conflict-detective' ) . '</p>';
		} else {
			echo '<ol class="tahcd-report__list">';
			foreach ( $data['recommendations'] as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ol>';
		}
		echo '</section>';

		// Conflicts.
		echo '<section class="tahcd-report__section">';
		echo '<h3>' . esc_html__( 'Detected conflicts', 'tahhan-conflict-detective' ) . '</h3>';
		if ( ! $data['include_log'] ) {
			echo '<p>' . esc_html__( 'On a multisite network conflict scores are based on the shared error log, so they are only shown to network administrators.', 'tahhan-conflict-detective' ) . '</p>';
		} elseif ( empty( $data['conflicts'] ) ) {
			echo '<p>' . esc_html__( 'No likely plugin conflicts.', 'tahhan-conflict-detective' ) . '</p>';
		} else {
			self::table(
				array( __( 'Plugin', 'tahhan-conflict-detective' ), __( 'Confidence', 'tahhan-conflict-detective' ), __( 'Last change', 'tahhan-conflict-detective' ), __( 'Errors', 'tahhan-conflict-detective' ) ),
				array_map( static fn( $c ) => array(
					(string) $c['plugin_name'],
					(int) $c['confidence'] . '%',
					wp_date( 'd-m-Y H:i', (int) strtotime( (string) $c['changed_at'] . ' UTC' ) ),
					(string) (int) $c['error_count'],
				), $data['conflicts'] )
			);
		}
		echo '</section>';

		// Errors.
		if ( $data['include_log'] ) {
			echo '<section class="tahcd-report__section">';
			echo '<h3>' . esc_html__( 'Errors in this period', 'tahhan-conflict-detective' ) . '</h3>';
			$t = $data['error_types'];
			echo '<p>' . esc_html( sprintf(
				/* translators: 1: fatal count, 2: warning count, 3: notice count, 4: deprecated count */
				__( 'Fatal: %1$d · Warnings: %2$d · Notices: %3$d · Deprecated: %4$d', 'tahhan-conflict-detective' ),
				$t['fatal'], $t['warning'], $t['notice'], $t['deprecated']
			) ) . '</p>';
			if ( $data['log_capped'] ) {
				echo '<p class="tahcd-hint">' . esc_html__( 'Counts are based on the newest 500 log entries; older entries in this period are not included.', 'tahhan-conflict-detective' ) . '</p>';
			}
			if ( $data['error_plugins'] ) {
				self::table(
					array( __( 'Source', 'tahhan-conflict-detective' ), __( 'Log entries', 'tahhan-conflict-detective' ) ),
					array_map( null, array_keys( $data['error_plugins'] ), array_map( 'strval', array_values( $data['error_plugins'] ) ) )
				);
			}
			echo '</section>';
		}

		// Health.
		echo '<section class="tahcd-report__section">';
		echo '<h3>' . esc_html__( 'Health scan', 'tahhan-conflict-detective' ) . '</h3>';
		if ( '' === $data['scanned_at'] ) {
			echo '<p>' . esc_html__( 'No health scan has been run yet.', 'tahhan-conflict-detective' ) . '</p>';
		} else {
			echo '<p class="tahcd-hint">' . esc_html( sprintf(
				/* translators: %s: date and time of the last scan */
				__( 'Last scan: %s', 'tahhan-conflict-detective' ),
				wp_date( 'd-m-Y H:i', (int) strtotime( $data['scanned_at'] . ' UTC' ) )
			) ) . '</p>';
			if ( empty( $data['health'] ) ) {
				echo '<p>' . esc_html__( 'No issues found.', 'tahhan-conflict-detective' ) . '</p>';
			} else {
				echo '<ul class="tahcd-report__list">';
				foreach ( $data['health'] as $issue ) {
					echo '<li>' . ( $issue['critical'] ? '<strong>' . esc_html__( 'Critical:', 'tahhan-conflict-detective' ) . '</strong> ' : '' ) . esc_html( $issue['message'] ) . '</li>';
				}
				echo '</ul>';
			}
		}
		echo '</section>';

		// Performance.
		echo '<section class="tahcd-report__section">';
		echo '<h3>' . esc_html__( 'Performance', 'tahhan-conflict-detective' ) . '</h3>';
		if ( empty( $data['heavy'] ) ) {
			echo '<p>' . esc_html__( 'No slow or heavy plugins were measured.', 'tahhan-conflict-detective' ) . '</p>';
		} else {
			self::table(
				array( __( 'Plugin', 'tahhan-conflict-detective' ), __( 'Load time (ms)', 'tahhan-conflict-detective' ), __( 'Memory (KB)', 'tahhan-conflict-detective' ), __( 'DB queries', 'tahhan-conflict-detective' ) ),
				array_map( static fn( $r ) => array(
					(string) $r['name'],
					number_format_i18n( (float) $r['time_ms'], 1 ),
					number_format_i18n( (float) $r['memory_kb'], 0 ),
					(string) (int) $r['queries'],
				), array_values( $data['heavy'] ) )
			);
		}
		echo '</section>';

		// Change history.
		echo '<section class="tahcd-report__section">';
		echo '<h3>' . esc_html__( 'Plugin changes', 'tahhan-conflict-detective' ) . '</h3>';
		if ( empty( $data['changes'] ) ) {
			echo '<p>' . esc_html__( 'No plugin changes in this period.', 'tahhan-conflict-detective' ) . '</p>';
		} else {
			self::table(
				array( __( 'Date', 'tahhan-conflict-detective' ), __( 'Plugin', 'tahhan-conflict-detective' ), __( 'Action', 'tahhan-conflict-detective' ), __( 'Version', 'tahhan-conflict-detective' ) ),
				array_map( static fn( $c ) => array(
					wp_date( 'd-m-Y H:i', (int) strtotime( (string) $c->changed_at . ' UTC' ) ),
					(string) $c->plugin_name,
					self::action_label( (string) $c->action ),
					( 'updated' === $c->action && '' !== (string) $c->previous_version )
						? $c->previous_version . ' → ' . $c->plugin_version
						: (string) $c->plugin_version,
				), array_slice( $data['changes'], 0, 50 ) )
			);
		}
		echo '</section>';

		echo '<footer class="tahcd-report__footer">';
		echo '<span>' . esc_html( '' !== $branding['footer'] ? $branding['footer'] : $branding['name'] ) . '</span>';
		echo '<span>' . esc_html( sprintf(
			/* translators: %s: date and time the report was generated */
			__( 'Generated %s', 'tahhan-conflict-detective' ),
			wp_date( 'd-m-Y H:i' )
		) ) . '</span>';
		echo '</footer>';

		echo '</article>';
	}

	private static function action_label( string $action ): string {
		$labels = array(
			'activated'   => __( 'Activated', 'tahhan-conflict-detective' ),
			'deactivated' => __( 'Deactivated', 'tahhan-conflict-detective' ),
			'updated'     => __( 'Updated', 'tahhan-conflict-detective' ),
			'deleted'     => __( 'Deleted', 'tahhan-conflict-detective' ),
		);
		return $labels[ $action ] ?? $action;
	}

	/**
	 * @param string[]          $headings
	 * @param array<int, array> $rows     Plain-text cells (escaped here).
	 */
	private static function table( array $headings, array $rows ): void {
		echo '<table class="pcd-table tahcd-report__table"><thead><tr>';
		foreach ( $headings as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $row as $cell ) {
				echo '<td>' . esc_html( (string) $cell ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
}
