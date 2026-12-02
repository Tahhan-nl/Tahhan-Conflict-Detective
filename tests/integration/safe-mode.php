<?php
// Safe Mode end-to-end test across separate WordPress requests (one blueprint step per phase).
// Each phase appends PASS/FAIL lines to out/safe-mode.txt; integration.php folds them into the result.
$phase = (string) ( $GLOBALS['tahcd_it_phase'] ?? '' );
$log   = '/it/out/safe-mode.txt';
$token_file = '/it/out/safe-mode-token.txt';

$line = static function ( string $name, bool $ok ) use ( $log ): void {
	file_put_contents( $log, ( $ok ? 'PASS ' : 'FAIL ' ) . 'safe mode: ' . $name . "\n", FILE_APPEND );
};

if ( 'request' === $phase || 'visitor' === $phase || 'disable' === $phase ) {
	if ( 'visitor' !== $phase ) {
		$_COOKIE['tahcd_safe_mode'] = trim( (string) @file_get_contents( $token_file ) );
	}
}

require_once '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
use TahhanConflictDetective\Safe_Mode;

switch ( $phase ) {
	case 'enable':
		@unlink( $log );
		activate_plugin( 'tahhan-conflict-detective/tahhan-conflict-detective.php' );
		activate_plugin( 'hello.php' );
		wp_set_current_user( 1 );
		$res = Safe_Mode::enable();
		$line( 'enable succeeds', true === $res );
		$line( 'must-use loader written', Safe_Mode::loader_installed() );
		Safe_Mode::toggle_plugin( 'hello.php' );
		file_put_contents( $token_file, (string) get_user_meta( 1, '_tahcd_safe_token', true ) );
		break;

	case 'request':
		// A fresh request from the admin's browser (cookie set).
		$line( 'disabled plugin is NOT loaded for the admin', ! function_exists( 'hello_dolly' ) );
		$line( 'raw list still contains the plugin', in_array( 'hello.php', Safe_Mode::raw_active_plugins(), true ) );
		activate_plugin( 'akismet/akismet.php' );
		$stored = Safe_Mode::raw_active_plugins();
		$line( 'activating another plugin keeps the disabled one active for the site', in_array( 'hello.php', $stored, true ) && in_array( 'akismet/akismet.php', $stored, true ) );
		$before = Safe_Mode::raw_active_plugins();
		deactivate_plugins( 'akismet/akismet.php' );
		$after = Safe_Mode::raw_active_plugins();
		$line( 'deactivating another plugin keeps the disabled one active for the site', in_array( 'hello.php', $after, true ) );
		$line( 'stored plugin order otherwise unchanged', array_values( array_diff( $before, array( 'akismet/akismet.php' ) ) ) === $after );
		add_filter( 'wp_die_handler', static function () { return static function ( $m ) { throw new RuntimeException( 'blocked' ); }; } );
		// delete_plugins() needs the full admin UI (credentials form); exercise its two core hooks.
		$blocked = 0;
		try { uninstall_plugin( 'hello.php' ); } catch ( RuntimeException $e ) { $blocked++; }
		try { do_action( 'delete_plugin', 'hello.php' ); } catch ( RuntimeException $e ) { $blocked++; }
		$line( 'a plugin hidden by Safe Mode cannot be uninstalled or deleted', 2 === $blocked );
		break;

	case 'visitor':
		$line( 'visitors (no cookie) still load the plugin', function_exists( 'hello_dolly' ) );
		break;

	case 'disable':
		wp_set_current_user( 1 );
		$line( 'admin is in Safe Mode', Safe_Mode::is_active() );
		Safe_Mode::disable();
		$line( 'disable removes the loader', ! Safe_Mode::loader_installed() );
		$line( 'disable removes the token', '' === get_user_meta( 1, '_tahcd_safe_token', true ) );
		break;
}
