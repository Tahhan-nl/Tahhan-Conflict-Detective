<?php
// Unit tests for the Agency Edition classes against minimal WordPress stubs.
// Run: php tests/unit/run.php   (no WordPress install needed)
declare( strict_types=1 );

namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'WPINC', 'wp-includes' );
	define( 'MINUTE_IN_SECONDS', 60 );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'DAY_IN_SECONDS', 86400 );
	define( 'WEEK_IN_SECONDS', 604800 );
	define( 'TAHCD_VERSION', 'test' );

	$GLOBALS['opts'] = array(); $GLOBALS['trans'] = array(); $GLOBALS['filters'] = array();
	$GLOBALS['mails'] = array(); $GLOBALS['http'] = array(); $GLOBALS['http_response'] = null;

	class WPDieException extends \Exception { public $title; public $args; }
	class WP_Error {
		public $code; public $msg; public $data;
		public function __construct( $c = '', $m = '', $d = '' ) { $this->code = $c; $this->msg = $m; $this->data = $d; }
		public function get_error_message() { return $this->msg; }
		public function get_error_code() { return $this->code; }
	}
	class WP_REST_Request {
		private $h;
		public function __construct( array $h ) { $this->h = $h; }
		public function get_header( $k ) { $k = strtolower( str_replace( '-', '_', $k ) ); return $this->h[ $k ] ?? null; }
	}
	class WP_REST_Server { const READABLE = 'GET'; }
	class WP_HTTP_Proxy { public function is_enabled() { return false; } public function send_through_proxy( $u ) { return false; } }

	function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
	function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
	function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
	function get_transient( $k ) { return $GLOBALS['trans'][ $k ] ?? false; }
	function set_transient( $k, $v, $t = 0 ) { $GLOBALS['trans'][ $k ] = $v; return true; }
	function delete_transient( $k ) { unset( $GLOBALS['trans'][ $k ] ); return true; }
	function __( $s, $d = null ) { return $s; }
	function _n( $a, $b, $n, $d = null ) { return 1 === $n ? $a : $b; }
	function apply_filters( $h, $v, ...$args ) { return $GLOBALS['filters'][ $h ] ?? $v; }
	function add_action( ...$a ) {} function remove_action( ...$a ) {}
	function wp_unslash( $v ) { return $v; }
	function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
	function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
	function sanitize_email( $s ) { return preg_replace( '/[^a-zA-Z0-9.!#$%&\'*+\/=?^_`{|}~@-]/', '', (string) $s ); }
	function is_email( $s ) { return ( false !== filter_var( $s, FILTER_VALIDATE_EMAIL ) && false !== strpos( (string) substr( (string) strrchr( (string) $s, '@' ), 1 ), '.' ) ) ? $s : false; }
	function wp_salt( $s = 'auth' ) { return 'test-salt-' . $s; }
	function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
	function wp_check_invalid_utf8( $s, $strip = false ) { return mb_check_encoding( (string) $s, 'UTF-8' ) ? (string) $s : ( $strip ? mb_convert_encoding( (string) $s, 'UTF-8', 'UTF-8' ) : '' ); }
	function wp_specialchars_decode( $s, $f = 0 ) { return $s; }
	function get_bloginfo( $k ) { return 'Site'; }
	function home_url( $p = '' ) { return 'https://site.test/'; }
	function admin_url( $p = '' ) { return 'https://site.test/wp-admin/' . $p; }
	function add_query_arg( $a, $b = null, $c = null ) {
		if ( is_array( $a ) ) { $url = $b; $args = $a; } else { $url = $c; $args = array( $a => $b ); }
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
	}
	function wp_mail( $to, $subject, $body, $h = array() ) { $GLOBALS['mails'][] = compact( 'to', 'subject', 'body', 'h' ); return true; }
	function wp_next_scheduled( $h ) { return false; }
	function wp_schedule_event( ...$a ) { return true; } function wp_clear_scheduled_hook( ...$a ) { return 0; }
	function date_i18n( $f, $ts ) { return gmdate( $f, (int) $ts ); }
	function wp_date( $f, $ts = null ) { return gmdate( $f, null === $ts ? time() : (int) $ts ); }
	function wp_json_encode( $d ) { return json_encode( $d ); }
	function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
	function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
	function esc_url( $s ) { return (string) $s; }
	function esc_html__( $s, $d = null ) { return esc_html( $s ); }
	function esc_url_raw( $s, $p = null ) { return filter_var( $s, FILTER_VALIDATE_URL ) ? $s : ''; }
	function sanitize_hex_color( $c ) { return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $c ) ? $c : null; }
	function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
	function is_wp_error( $x ) { return $x instanceof WP_Error; }
	function wp_die( $m = '', $t = '', $a = array() ) { $e = new WPDieException( (string) $m ); $e->title = $t; $e->args = $a; throw $e; }
	function wp_safe_remote_request( $url, $args ) { $GLOBALS['http'][] = compact( 'url', 'args' ); return $GLOBALS['http_response'] ?? array( 'response' => array( 'code' => 200 ), 'body' => '' ); }
	function wp_remote_retrieve_response_code( $r ) { return $r['response']['code'] ?? 0; }
	function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
}

namespace TahhanConflictDetective {
	final class Dashboard { const PAGE_SLUG = 'x'; public static function sensitive_cap() { return 'manage_options'; } }
	final class Error_Log { public static $entries = array(); public static function get_entries( int $n ): array { return self::$entries; } }
	final class Conflict_Scanner {
		const CONFLICT_THRESHOLD = 50; const CRITICAL_THRESHOLD = 70;
		public static $suspects = array();
		public static function analyse( int $n ): array { return self::$suspects; }
	}
	final class Health_Scan {
		const CRITICAL_TYPES = array( 'php-version', 'memory-low' );
		public static $scan = null;
		public static function get_last_scan(): ?array { return self::$scan; }
		public static function count_critical( array $s ): int { return 0; }
	}
	final class Change_History { public static function get_recent( int $n ): array { return array(); } }

	$base = dirname( __DIR__, 2 ) . '/tahhan-conflict-detective/includes/';
	foreach ( array( 'secret-box', 'safe-http', 'api-keys', 'rest-api', 'alerts', 'agency' ) as $f ) {
		require $base . 'class-' . $f . '.php';
	}

	$fails = 0; $passes = 0;
	function check( string $name, bool $ok ): void {
		global $fails, $passes;
		if ( $ok ) { $passes++; } else { echo "FAIL $name\n"; $fails++; }
	}
	function priv( string $class, string $method, ...$args ) {
		$m = new \ReflectionMethod( $class, $method );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true ); // Required before PHP 8.1; deprecated (no-op) since.
		}
		return $m->invoke( null, ...$args );
	}
	function reset_world(): void {
		$GLOBALS['opts'] = array(); $GLOBALS['trans'] = array(); $GLOBALS['mails'] = array(); $GLOBALS['http'] = array();
		$GLOBALS['http_response'] = null;
		Error_Log::$entries = array(); Conflict_Scanner::$suspects = array(); Health_Scan::$scan = null;
	}

	// ===== Api_Keys =====================================================
	reset_world();
	$key = Api_Keys::generate( 90 );
	check( 'key format', 1 === preg_match( Api_Keys::PATTERN, $key ) );
	check( 'plaintext never stored', false === strpos( serialize( $GLOBALS['opts'] ), substr( $key, 6 ) ) );
	check( 'verify ok', Api_Keys::verify( $key ) );
	check( 'verify wrong', ! Api_Keys::verify( 'tahcd_' . str_repeat( 'a', 64 ) ) );
	check( 'trailing newline rejected', ! Api_Keys::verify( $key . "\n" ) );
	$before = $GLOBALS['opts']['tahcd_api_key'];
	Api_Keys::verify( $key );
	check( 'verify never rewrites key option', $before === $GLOBALS['opts']['tahcd_api_key'] );
	check( 'days_left ~89', in_array( Api_Keys::days_left(), array( 89, 90 ), true ) );
	$GLOBALS['trans']['tahcd_status_cache'] = array( 'x' );
	Api_Keys::generate( 0 );
	check( 'rotation flushes status cache', ! isset( $GLOBALS['trans']['tahcd_status_cache'] ) );
	check( 'never-expiring key → days_left null', null === Api_Keys::days_left() );
	Api_Keys::revoke();
	check( 'revoked', null === Api_Keys::get_info() && null === Api_Keys::days_left() );

	// ===== Rest_Api =====================================================
	reset_world();
	$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
	$r = Rest_Api::check_permission( new \WP_REST_Request( array() ) );
	check( 'no key → 401', $r instanceof \WP_Error && 401 === $r->data['status'] );
	$key = Api_Keys::generate( 30 );
	$GLOBALS['trans'] = array();
	for ( $i = 0; $i < 12; $i++ ) { $r = Rest_Api::check_permission( new \WP_REST_Request( array( 'x_tahcd_key' => 'tahcd_' . str_repeat( 'b', 64 ) ) ) ); }
	check( 'throttle 429', $r instanceof \WP_Error && 429 === $r->data['status'] );
	check( 'valid key bypasses throttle', true === Rest_Api::check_permission( new \WP_REST_Request( array( 'x_tahcd_key' => $key ) ) ) );
	$_SERVER['REMOTE_ADDR'] = '::ffff:198.51.100.7';
	check( '::ffff mapped', '198.51.100.7' === priv( Rest_Api::class, 'client_bucket' ) );
	$_SERVER['REMOTE_ADDR'] = '2001:db8:aaaa:bbbb:1::1';
	$b1 = priv( Rest_Api::class, 'client_bucket' );
	$_SERVER['REMOTE_ADDR'] = '2001:db8:aaaa:bbbb:ffff::9';
	check( 'IPv6 bucketed per /64', $b1 === priv( Rest_Api::class, 'client_bucket' ) );

	// ===== Safe_Http ====================================================
	foreach ( array( '127.0.0.1', '10.1.2.3', '172.20.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '224.0.0.1', '::1', '::', 'fd00::1', 'fe80::1', '::ffff:127.0.0.1', '::7f00:1', 'fec0::1', '64:ff9b::7f00:1', '2002:7f00:1::1', 'x' ) as $bad ) {
		check( "blocked $bad", ! Safe_Http::is_public_ip( $bad ) );
	}
	foreach ( array( '8.8.8.8', '1.1.1.1', '172.15.255.255', '172.32.0.1', '2606:4700:4700::1111' ) as $good ) {
		check( "allowed $good", Safe_Http::is_public_ip( $good ) );
	}
	$e = Safe_Http::check_url( 'http://8.8.8.8/' );
	check( 'http rejected', $e instanceof \WP_Error && 'tahcd_https_required' === $e->code );
	$e = Safe_Http::check_url( 'https://8.8.8.8:8443/' );
	check( 'port 8443 rejected', $e instanceof \WP_Error && 'tahcd_port_blocked' === $e->code );
	$e = Safe_Http::check_url( 'https://169.254.169.254/latest/' );
	check( 'metadata IP rejected', $e instanceof \WP_Error && 'tahcd_url_blocked' === $e->code );
	$ok = Safe_Http::check_url( 'https://8.8.8.8/hook?x=1' );
	check( 'public https accepted, query kept', is_array( $ok ) && '8.8.8.8' === $ok['ip'] && false !== strpos( $ok['url'], 'x=1' ) );
	$r = Safe_Http::request( 'https://8.8.8.8/hook', array() );
	check( 'request fails closed when not pinned', $r instanceof \WP_Error && 'tahcd_not_pinned' === $r->code );
	check( 'redirection forced to 0', 0 === ( $GLOBALS['http'][0]['args']['redirection'] ?? null ) );

	// ===== Secret_Box / Agency crypto ===================================
	// Needs ext-sodium here (WordPress's bundled sodium_compat is covered by the integration test).
	$has_sodium = function_exists( 'sodium_crypto_secretbox' );
	if ( ! $has_sodium ) {
		echo "SKIP crypto checks: ext-sodium not available\n";
		check( 'encryption fails closed without sodium', null === Secret_Box::encrypt( 'x', 'a' ) );
	}
	$k   = 'tahcd_' . bin2hex( random_bytes( 32 ) );
	if ( $has_sodium ) {
	$enc = priv( Agency::class, 'encrypt', $k );
	check( 'agency encrypt v1', 0 === strpos( (string) $enc, 'v1:' ) );
	check( 'agency decrypt round-trip', $k === priv( Agency::class, 'decrypt', $enc ) );
	$nonce  = random_bytes( 24 );
	$legacy = 'v1:' . base64_encode( $nonce . sodium_crypto_secretbox( $k, $nonce, sodium_crypto_generichash( wp_salt( 'auth' ) . '|tahcd-remote-keys', '', 32 ) ) );
	check( '2.7.0 stored keys still decrypt', $k === priv( Agency::class, 'decrypt', $legacy ) );
	check( 'context separation', null === Secret_Box::decrypt( (string) Secret_Box::encrypt( 'x', 'a' ), 'b' ) );
	check( 'tamper rejected', null === Secret_Box::decrypt( 'v1:' . base64_encode( str_repeat( 'x', 60 ) ), 'a' ) );
	check( 'no plaintext fallback', null === priv( Agency::class, 'decrypt', 'v0:' . base64_encode( $k ) ) );
	}

	// ===== Agency sanitize_remote ======================================
	$s = priv( Agency::class, 'sanitize_remote', array(
		'status' => '<x>', 'conflicts' => array( 'count' => '-5', 'top' => array( 'plugin' => '<b>E</b>', 'confidence' => 999 ) ),
		'errors' => array( 'total' => 1e30 ), 'health' => array( 'critical' => 3 ), 'key' => array( 'expires' => '1e40' ),
		'last_change' => array( 'plugin' => array( 'x' ), 'action' => 'updated' ),
	) );
	check( 'status whitelisted', 'unknown' === $s['status'] );
	check( 'counts clamped', 0 === $s['conflicts'] && 100 === $s['top_confidence'] && $s['errors_total'] <= 1000000 );
	check( 'tags stripped', false === strpos( $s['top_plugin'], '<' ) );
	check( 'health_crit read', 3 === $s['health_crit'] );
	check( 'key_expires clamped', $s['key_expires'] <= 4102444800 );
	check( 'array in last_change handled', 'updated' === $s['last_change'] );

	// ===== Agency hub transitions =======================================
	reset_world();
	$GLOBALS['opts']['tahcd_remote_sites'] = array( 's1' => array( 'label' => 'Client', 'url' => 'https://client.example/', 'key' => 'v1:x', 'added' => 1 ) );
	$site  = Agency::get_sites()['s1'];
	$down  = array( 'checked_at' => time(), 'ok' => false, 'error' => 'timeout', 'data' => array() );
	$crit  = array( 'checked_at' => time(), 'ok' => true, 'error' => '', 'data' => array( 'status' => 'critical', 'fatal_24h' => 2, 'top_plugin' => 'Woo', 'top_confidence' => 80 ) );
	$fine  = array( 'checked_at' => time(), 'ok' => true, 'error' => '', 'data' => array( 'status' => 'ok' ) );
	$rec   = static fn( array $r ) => priv( Agency::class, 'record', 's1', $site, $r );
	$cool  = static function (): void { $st = get_option( 'tahcd_remote_status' ); $st['s1']['alert_at'] = time() - 7 * HOUR_IN_SECONDS; update_option( 'tahcd_remote_status', $st ); };

	check( 'no alert on first failure', array() === $rec( $down ) );
	$ev = $rec( $down );
	check( 'alert on 2nd consecutive failure', 1 === count( $ev ) && 'unreachable' === $ev[0]['type'] );
	check( 'no repeat while still down', array() === $rec( $down ) );
	check( 'recovery needs 2 good polls (1st)', array() === $rec( $fine ) );
	$ev = $rec( $fine );
	check( 'recovery sent on 2nd good poll', 'recovered' === ( $ev[0]['type'] ?? '' ) );
	check( 'last OK recorded', (int) ( Agency::get_statuses()['s1']['last_ok'] ?? 0 ) >= time() - 5 );
	$rec( $crit ); $ev = $rec( $crit );
	check( 'cooldown blocks re-alert within 6h (flapping)', array() === $ev );
	$cool(); $ev = $rec( $crit );
	check( 'alert again after cooldown', 'critical' === ( $ev[0]['type'] ?? '' ) && false !== strpos( $ev[0]['detail'], 'reported by the site' ) );
	check( 'last OK kept while critical', (int) ( Agency::get_statuses()['s1']['last_ok'] ?? 0 ) > 0 );

	$n = 0;
	for ( $i = 1; $i <= 6; $i++ ) { $k = $fine; $k['data']['key_expires'] = time() + DAY_IN_SECONDS + $i; foreach ( $rec( $k ) as $e ) { $n += 'key_expiring' === $e['type'] ? 1 : 0; } }
	check( 'key-expiry warning rate-limited despite changing value', 1 === $n );
	$k = $fine; $k['data']['key_expires'] = time() - 100;
	$st = get_option( 'tahcd_remote_status' ); $st['s1']['key_warned_at'] = 0; update_option( 'tahcd_remote_status', $st );
	check( 'past expiry date ignored', array() === array_filter( $rec( $k ), static fn( $e ) => 'key_expiring' === $e['type'] ) );

	$GLOBALS['opts']['tahcd_remote_status'] = array( 's1' => array( 'checked_at' => time() - 600, 'ok' => false, 'error' => 'x', 'data' => array() ) );
	check( 'upgrade baseline: no alert (1st)', array() === $rec( $down ) );
	check( 'upgrade baseline: no alert (2nd)', array() === $rec( $down ) );
	check( 'state stored', 'unreachable' === Agency::get_statuses()['s1']['state'] );

	// ===== Alerts =======================================================
	$fmt = static fn( int $ts ): string => gmdate( 'd-M-Y H:i:s', $ts ) . ' UTC';
	reset_world();
	Conflict_Scanner::$suspects = array( array( 'plugin_slug' => 'woo', 'plugin_name' => 'Woo', 'changed_at' => '2026-10-01', 'confidence' => 80 ) );
	Health_Scan::$scan = array( 'server' => array( 'issues' => array( array( 'type' => 'memory-low', 'message' => 'Memory low' ) ) ) );
	Error_Log::$entries = array( array( 'time' => $fmt( time() - 7200 ), 'type' => 'fatal', 'message' => 'old', 'plugin_name' => '' ) );
	$GLOBALS['opts']['tahcd_alert_settings'] = array( 'enabled' => true, 'recipients' => array( 'a@example.com', 'b@example.com' ), 'severity' => 'high' );
	priv( Alerts::class, 'prime_state', 'high', 'immediate' );
	Alerts::run_check();
	check( 'backlog not mailed on enable', 0 === count( $GLOBALS['mails'] ) );

	Error_Log::$entries[] = array( 'time' => $fmt( time() + 1 ), 'type' => 'fatal', 'message' => 'see http://evil.example and bad.com now', 'plugin_name' => 'Bad' );
	Alerts::run_check();
	$m = $GLOBALS['mails'];
	check( 'one mail per recipient', 2 === count( $m ) && 'a@example.com' === $m[0]['to'] && 'b@example.com' === $m[1]['to'] );
	check( 'recipients never see each other', false === strpos( $m[0]['body'], 'b@example.com' ) );
	check( 'List-Unsubscribe headers', in_array( 'List-Unsubscribe-Post: List-Unsubscribe=One-Click', $m[0]['h'], true ) && false !== strpos( implode( "\n", $m[0]['h'] ), Alerts::unsubscribe_token( 'a@example.com' ) ) );
	check( 'unsubscribe URL has no address', false === strpos( Alerts::unsubscribe_url( 'a@example.com' ), 'a@example' ) );
	check( 'links and bare domains defanged', false !== strpos( $m[0]['body'], 'http[:]//evil' ) && false !== strpos( $m[0]['body'], 'bad[.]com' ) );

	$GLOBALS['mails'] = array();
	$GLOBALS['opts']['tahcd_alert_settings']['frequency'] = 'daily';
	$st = get_option( 'tahcd_alert_state' ); $st['next_digest'] = time() + 3600; update_option( 'tahcd_alert_state', $st );
	Error_Log::$entries[] = array( 'time' => $fmt( time() + 2 ), 'type' => 'fatal', 'message' => 'digest me', 'plugin_name' => '' );
	Alerts::run_check();
	check( 'daily: not sent before due', 0 === count( $GLOBALS['mails'] ) && ! empty( get_option( 'tahcd_alert_state' )['pending']['fatal'] ) );
	$st = get_option( 'tahcd_alert_state' ); $st['next_digest'] = time() - 1; update_option( 'tahcd_alert_state', $st );
	Error_Log::$entries = array();
	Alerts::run_check();
	check( 'daily: sent when due with queued item', 2 === count( $GLOBALS['mails'] ) && false !== strpos( $GLOBALS['mails'][0]['subject'], 'daily digest' ) && false !== strpos( $GLOBALS['mails'][0]['body'], 'digest me' ) );
	check( 'queue cleared, next scheduled', empty( get_option( 'tahcd_alert_state' )['pending'] ) && get_option( 'tahcd_alert_state' )['next_digest'] > time() );

	$GLOBALS['mails'] = array();
	Alerts::notify_hub( array( array( 'type' => 'unreachable', 'label' => 'C', 'url' => 'https://c.example/', 'detail' => 'timeout' ) ), 1 );
	check( 'hub alert sent immediately in digest mode', 2 === count( $GLOBALS['mails'] ) && false !== strpos( $GLOBALS['mails'][0]['body'], 'UNREACHABLE' ) );
	$GLOBALS['mails'] = array();
	$all = array();
	foreach ( array( 'a', 'b', 'c' ) as $n ) { $all[] = array( 'type' => 'unreachable', 'label' => $n, 'url' => "https://$n.example/", 'detail' => 'x' ); }
	Alerts::notify_hub( $all, 3 );
	check( 'all-down note added', false !== strpos( $GLOBALS['mails'][0]['body'], 'network connection of the monitoring site' ) );
	$GLOBALS['mails'] = array();
	$GLOBALS['opts']['tahcd_alert_settings']['hub'] = false;
	Alerts::notify_hub( $all, 3 );
	check( 'hub toggle off → nothing', 0 === count( $GLOBALS['mails'] ) );
	$GLOBALS['opts']['tahcd_alert_settings']['hub'] = true;

	$p = Alerts::webhook_payload( 'slack', 'S', '<!channel> a & b', array() );
	check( 'slack escapes <!channel>', false === strpos( $p['text'], '<!channel>' ) && false !== strpos( $p['text'], '&lt;!channel&gt;' ) );
	$p = Alerts::webhook_payload( 'slack', 'S', 'ping @channel and @all', array() );
	check( '@channel neutralised (zero-width space)', false === strpos( $p['text'], '@channel' ) && false !== strpos( $p['text'], "@\u{200B}channel" ) );
	$p = Alerts::webhook_payload( 'discord', 'S', '@everyone ' . str_repeat( 'x', 3000 ), array() );
	check( 'discord: no mentions, length capped', array() === $p['allowed_mentions']['parse'] && mb_strlen( $p['content'] ) <= 2000 );
	$p = Alerts::webhook_payload( 'teams', 'S', 'T', array() );
	check( 'teams adaptive card', 'AdaptiveCard' === $p['attachments'][0]['content']['type'] );
	$p = Alerts::webhook_payload( 'json', 'S', 'T', array( 'fatal' => array( 'x' ) ) );
	check( 'json structured', 'tahcd_alert' === $p['event'] && array( 'x' ) === $p['sections']['fatal'] );

	$GLOBALS['opts']['tahcd_alert_settings']['webhook']    = (string) Secret_Box::encrypt( 'https://8.8.8.8/hook', 'tahcd-webhook' );
	$GLOBALS['opts']['tahcd_alert_settings']['recipients'] = array();
	$GLOBALS['http'] = array();
	Alerts::notify_hub( array( array( 'type' => 'recovered', 'label' => 'C', 'url' => 'https://c.example/', 'detail' => 'ok' ) ), 1 );
	$ws = get_option( 'tahcd_alert_webhook_status' );
	if ( $has_sodium ) {
		check( 'webhook routed via Safe_Http, status recorded separately', 1 === count( $GLOBALS['http'] ) && false === $ws['ok'] && '' !== $ws['error'] );
		check( 'webhook POST json', 'POST' === $GLOBALS['http'][0]['args']['method'] && null !== json_decode( $GLOBALS['http'][0]['args']['body'] ) );
	} else {
		check( 'no webhook stored without encryption → nothing sent', 0 === count( $GLOBALS['http'] ) && false === $ws );
	}

	$GLOBALS['opts']['tahcd_alert_settings']['recipients'] = array( 'a@example.com', 'b@example.com' );
	$token = Alerts::unsubscribe_token( 'b@example.com' );
	$_REQUEST = array( 't' => $token ); $_SERVER['REQUEST_METHOD'] = 'GET';
	try { Alerts::handle_unsubscribe(); } catch ( \WPDieException $e ) { $get = $e; }
	check( 'GET only shows confirmation', 2 === count( Alerts::get_settings()['recipients'] ) && false !== strpos( $get->getMessage(), '<form method="post"' ) && 200 === $get->args['response'] );
	check( 'GET masks the address', false !== strpos( $get->getMessage(), 'b***@example.com' ) );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	try { Alerts::handle_unsubscribe(); } catch ( \WPDieException $e ) { $post = $e; }
	check( 'POST removes only that address', array( 'a@example.com' ) === Alerts::get_settings()['recipients'] && 200 === $post->args['response'] );
	$_REQUEST = array( 't' => str_repeat( 'a', 32 ) );
	try { Alerts::handle_unsubscribe(); } catch ( \WPDieException $e ) { $bad = $e; }
	check( 'invalid token changes nothing, 404', array( 'a@example.com' ) === Alerts::get_settings()['recipients'] && 404 === $bad->args['response'] );
	$_REQUEST = array( 't' => array( 'x' ) );
	try { Alerts::handle_unsubscribe(); } catch ( \WPDieException $e ) { $arr = $e; }
	check( 'array token handled without TypeError', isset( $arr ) && 404 === $arr->args['response'] );

	reset_world();
	$GLOBALS['opts']['tahcd_alert_settings'] = array( 'enabled' => true, 'recipients' => array( 'a@example.com' ), 'severity' => 'high' );
	$one = array( array( 'type' => 'critical', 'label' => 'C', 'url' => 'https://c.example/', 'detail' => 'd' ) );
	for ( $i = 0; $i < 10; $i++ ) { Alerts::notify_hub( $one, 1 ); }
	check( 'hub cap: 6 deliveries per hour', 6 === count( $GLOBALS['mails'] ) );
	$t = get_transient( 'tahcd_hub_alert_rate' ); $t['until'] = time() - 1; set_transient( 'tahcd_hub_alert_rate', $t );
	Alerts::notify_hub( $one, 1 );
	check( 'after window: delivered again with skipped count', 7 === count( $GLOBALS['mails'] ) && false !== strpos( end( $GLOBALS['mails'] )['body'], '4 earlier site alerts were not sent' ) );
	check( 'neutral hub subject', false !== strpos( $GLOBALS['mails'][0]['subject'], 'monitored-site alert' ) );
	$GLOBALS['trans'] = array();
	Alerts::notify_hub( array( array( 'type' => 'critical', 'label' => 'C', 'url' => 'https://c.example/', 'detail' => 'login at agency-login.support/fix now' ) ), 1 );
	check( 'remote detail strictly defanged', false === strpos( end( $GLOBALS['mails'] )['body'], 'agency-login.support' ) );

	$GLOBALS['opts']['tahcd_alert_state'] = array( 'pending' => array( 'fatal' => array( 'old' ) ), 'next_digest' => time() - 10 );
	priv( Alerts::class, 'prime_state', 'high', 'daily' );
	$st = get_option( 'tahcd_alert_state' );
	check( 'prime clears queue and restarts digest period', empty( $st['pending'] ) && $st['next_digest'] > time() + 80000 );

	$GLOBALS['opts']['tahcd_alert_settings'] = array( 'enabled' => true, 'recipients' => array( 'a@example.com' ), 'severity' => 'high' );
	$s = Alerts::get_settings();
	check( '2.7.0 settings upgrade defaults', 'immediate' === $s['frequency'] && true === $s['hub'] && '' === $s['webhook'] && 'slack' === $s['webhook_format'] );

	echo "\n$passes passed, $fails failed\n";
	exit( $fails ? 1 : 0 );
}
