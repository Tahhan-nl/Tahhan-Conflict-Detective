<?php
// Integration test inside a real WordPress (WordPress Playground).
// Run: tests/integration/run.sh <wp-version> <php-version>  — writes tests/integration/out/result.txt
$out    = array();
$issues = array();
$fails  = 0;
$pass   = 0;

set_error_handler( static function ( $no, $str, $file, $line ) use ( &$issues ) {
	if ( false !== strpos( $file, 'tahhan-conflict-detective' ) ) {
		$issues[] = "PHP[$no] $str @ " . basename( $file ) . ":$line";
	}
	return false;
} );

function it_check( string $name, bool $ok ): void {
	global $out, $fails, $pass;
	$out[] = ( $ok ? 'PASS ' : 'FAIL ' ) . $name;
	$ok ? $pass++ : $fails++;
}

require_once '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
global $wp_version;
$out[] = "WordPress $wp_version / PHP " . PHP_VERSION;

$plugin = 'tahhan-conflict-detective/tahhan-conflict-detective.php';
$res    = activate_plugin( $plugin );
it_check( 'activate_plugin', ! is_wp_error( $res ) );
it_check( 'plugin active', is_plugin_active( $plugin ) );
it_check( 'version constant', defined( 'TAHCD_VERSION' ) );
$out[] = 'TAHCD_VERSION ' . ( defined( 'TAHCD_VERSION' ) ? TAHCD_VERSION : '-' );

use TahhanConflictDetective as T;

// The activation request does not run plugins_loaded for us; emulate a fresh request boot.
do_action( 'plugins_loaded' );
it_check( 'tables exist after activation', T\Database::tables_exist() );

wp_set_current_user( 1 );
set_current_screen( 'toplevel_page_tahhan-conflict-detective' );

// Assets on our page.
do_action( 'admin_enqueue_scripts', 'toplevel_page_tahhan-conflict-detective' );
it_check( 'admin css enqueued', wp_style_is( 'tahcd-admin', 'enqueued' ) );
it_check( 'admin js enqueued', wp_script_is( 'tahcd-admin', 'enqueued' ) );
$dash = in_array( 'dashicons', wp_styles()->registered['tahcd-admin']->deps ?? array(), true );
it_check( 'dashicons declared as dependency of our CSS', $dash );
$out[] = 'dashicons registered: ' . ( wp_style_is( 'dashicons', 'registered' ) ? 'yes' : 'no' ) . ', enqueued by core: ' . ( wp_style_is( 'dashicons', 'enqueued' ) ? 'yes' : 'no' );

// Seed some data: a plugin change + a health scan.
T\Change_History::on_activate( 'hello.php', false );
$scan = T\Health_Scan::run();
it_check( 'health scan ran', isset( $scan['issues_found'] ) && empty( $scan['db_error'] ) );
if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
	$theme_issue_types = array_column( $scan['theme']['issues'] ?? array(), 'type' );
	it_check( 'block theme: no false "missing file" issue', ! in_array( 'missing-file', $theme_issue_types, true ) );
}

// Render every tab.
foreach ( array( 'dashboard', 'scanner', 'wizard', 'errors', 'history', 'scan', 'safe-mode', 'performance', 'cron', 'ajax-monitor', 'interaction-map', 'report', 'agency' ) as $tab ) {
	$_GET['tab'] = $tab;
	$before      = count( $issues );
	ob_start();
	try {
		T\Dashboard::render_page();
		$html = (string) ob_get_clean();
		it_check( "render tab $tab", strlen( $html ) > 200 && count( $issues ) === $before );
	} catch ( \Throwable $e ) {
		ob_end_clean();
		it_check( "render tab $tab", false );
		$issues[] = "EXC $tab: " . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine();
	}
}
$_GET['tab'] = 'wizard'; $_GET['wizard_step'] = 2; $_GET['symptom'] = 'white-screen';
ob_start(); T\Dashboard::render_page(); ob_end_clean();
$_GET['wizard_step'] = 3;
ob_start(); T\Dashboard::render_page(); ob_end_clean();
unset( $_GET['wizard_step'], $_GET['symptom'] );

// Report: every period, branding applied, hostile colour value neutralised.
update_option( T\Report::OPTION, array( 'name' => 'Agency <b>X</b>', 'color' => 'red;}</style><script>alert(1)</script>', 'footer' => 'Call us', 'logo_id' => 999999 ) );
$b = T\Report::get_branding();
it_check( 'report: invalid colour falls back to default', T\Report::DEFAULT_COLOR === $b['color'] );
foreach ( array( 7, 30, 90 ) as $period ) {
	$_GET['tab'] = 'report'; $_GET['period'] = $period;
	$before = count( $issues );
	ob_start(); T\Dashboard::render_page(); $html = (string) ob_get_clean();
	it_check( "report renders ($period days)", false !== strpos( $html, 'id="tahcd-report"' ) && count( $issues ) === $before );
}
it_check( 'report: branding escaped', false !== strpos( $html, 'Agency &lt;b&gt;X&lt;/b&gt;' ) && false === strpos( $html, '<script>alert' ) );
it_check( 'report: has recommendations section', false !== strpos( $html, 'Recommended actions' ) );
unset( $_GET['period'] );
$data = T\Report::collect( 30, true );
it_check( 'report: change from this run listed', count( $data['changes'] ) >= 1 );

// Agency table: search/filter attributes on site rows.
update_option( T\Agency::SITES_OPTION, array( 'abc123' => array( 'label' => 'Client <i>A</i>', 'url' => 'https://client-a.example/', 'key' => 'v1:x', 'added' => time() ) ) );
update_option( T\Agency::STATUS_OPTION, array( 'abc123' => array( 'checked_at' => time(), 'ok' => false, 'error' => 'timeout', 'data' => array(), 'state' => 'unreachable', 'last_ok' => time() - 3600 ) ) );
$_GET['tab'] = 'agency';
ob_start(); T\Dashboard::render_page(); $html = (string) ob_get_clean();
it_check( 'agency: filter controls + row data attributes', false !== strpos( $html, 'id="tahcd-site-search"' ) && false !== strpos( $html, 'data-state="problem"' ) );
it_check( 'agency: last OK shown for a site with problems', false !== strpos( $html, 'last OK' ) );
it_check( 'agency: label escaped', false !== strpos( $html, 'Client &lt;i&gt;A&lt;/i&gt;' ) );
delete_option( T\Agency::SITES_OPTION ); delete_option( T\Agency::STATUS_OPTION );

// REST endpoint.
do_action( 'rest_api_init' );
$req  = new WP_REST_Request( 'GET', '/tahhan-cd/v1/status' );
$resp = rest_do_request( $req );
it_check( 'REST without key → 401', 401 === $resp->get_status() );
$key = T\Api_Keys::generate( 30 );
$req = new WP_REST_Request( 'GET', '/tahhan-cd/v1/status' );
$req->set_header( 'X-Tahcd-Key', $key );
$resp = rest_do_request( $req );
$data = $resp->get_data();
it_check( 'REST with key → 200', 200 === $resp->get_status() );
it_check( 'REST payload shape', isset( $data['status'], $data['conflicts'], $data['errors'], $data['health'], $data['key']['expires'] ) && $data['plugin_version'] === TAHCD_VERSION );
it_check( 'REST no-store header', false !== strpos( (string) ( $resp->get_headers()['Cache-Control'] ?? '' ), 'no-store' ) );
$req = new WP_REST_Request( 'GET', '/tahhan-cd/v1/status' );
$req->set_header( 'X-Tahcd-Key', 'tahcd_' . str_repeat( '0', 64 ) );
it_check( 'REST wrong key → 401', 401 === rest_do_request( $req )->get_status() );

// Alerts: settings + cron + one-click unsubscribe via real wp_die handler.
update_option( T\Alerts::OPTION, array( 'enabled' => true, 'recipients' => array( 'a@example.com', 'b@example.com' ), 'severity' => 'high' ) );
T\Alerts::sync_schedule();
it_check( 'alerts cron scheduled', false !== wp_next_scheduled( T\Alerts::CRON_HOOK ) );
$mails = array();
add_filter( 'pre_wp_mail', static function ( $null, $atts ) use ( &$mails ) { $mails[] = $atts; return true; }, 10, 2 );
T\Alerts::notify_hub( array( array( 'type' => 'unreachable', 'label' => 'C', 'url' => 'https://c.example/', 'detail' => 'timeout' ) ), 1 );
it_check( 'hub alert → one mail per recipient', 2 === count( $mails ) && 'a@example.com' === ( is_array( $mails[0]['to'] ) ? $mails[0]['to'][0] : $mails[0]['to'] ) );
$hdrs = implode( "\n", (array) ( $mails[0]['headers'] ?? array() ) );
it_check( 'List-Unsubscribe header present', false !== strpos( $hdrs, 'List-Unsubscribe-Post' ) );

add_filter( 'wp_die_handler', static function () { return static function ( $m, $t, $a ) { throw new RuntimeException( (string) ( is_array( $a ) ? ( $a['response'] ?? '' ) : '' ) . '|' . ( is_string( $m ) ? $m : '' ) ); }; } );
$_REQUEST = array( 't' => T\Alerts::unsubscribe_token( 'b@example.com' ) );
$_SERVER['REQUEST_METHOD'] = 'POST';
try { T\Alerts::handle_unsubscribe(); } catch ( RuntimeException $e ) { $msg = $e->getMessage(); }
it_check( 'unsubscribe POST removes address', array( 'a@example.com' ) === T\Alerts::get_settings()['recipients'] && 0 === strpos( (string) $msg, '200|' ) );

// Encryption at rest through WordPress (uses bundled sodium_compat when ext-sodium is missing).
$secret = 'tahcd_' . bin2hex( random_bytes( 32 ) );
$enc    = T\Secret_Box::encrypt( $secret, 'tahcd-remote-keys' );
it_check( 'Secret_Box available in WordPress', T\Secret_Box::available() && is_string( $enc ) && 0 === strpos( $enc, 'v1:' ) );
it_check( 'Secret_Box round-trip', $secret === T\Secret_Box::decrypt( (string) $enc, 'tahcd-remote-keys' ) );
$out[] = 'ext-sodium: ' . ( extension_loaded( 'sodium' ) ? 'yes' : 'no (sodium_compat)' );

// Agency URL validation (no network needed for IP literals).
$r = T\Agency::validate_url( 'https://169.254.169.254/' );
it_check( 'SSRF: metadata IP refused', is_wp_error( $r ) );
$r = T\Agency::validate_url( 'http://8.8.8.8/' );
it_check( 'SSRF: plain http refused', is_wp_error( $r ) );

// Cron schedules + deactivation cleanup.
$schedules = wp_get_schedules();
it_check( 'custom cron intervals registered', isset( $schedules['tahcd_5min'], $schedules['tahcd_15min'] ) );
deactivate_plugins( $plugin );
do_action( 'deactivate_' . $plugin, false );
it_check( 'deactivation clears alert cron', false === wp_next_scheduled( T\Alerts::CRON_HOOK ) );

// Uninstall cleanup.
T\Database::drop_tables();
it_check( 'uninstall drops tables', ! T\Database::tables_exist() );
it_check( 'uninstall removes options', false === get_option( T\Alerts::OPTION ) && false === get_option( T\Api_Keys::OPTION ) && false === get_option( T\Report::OPTION ) );

// Results of the multi-request Safe Mode phases (earlier blueprint steps).
$sm = is_readable( '/it/out/safe-mode.txt' ) ? file( '/it/out/safe-mode.txt', FILE_IGNORE_NEW_LINES ) : array();
it_check( 'safe mode phases ran', count( $sm ) >= 12 );
foreach ( $sm as $line ) {
	$out[] = $line;
	0 === strpos( $line, 'PASS' ) ? $pass++ : $fails++;
}

$out[] = '';
$out[] = 'PHP notices/warnings from plugin code: ' . count( $issues );
foreach ( array_slice( array_unique( $issues ), 0, 40 ) as $i ) {
	$out[] = '  ' . $i;
}
$out[] = "$pass passed, $fails failed";
file_put_contents( '/it/out/result.txt', implode( "\n", $out ) . "\n" );
