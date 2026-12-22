<?php
// Demo data for WordPress.org screenshots. Everything here is fictional.
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
use TahhanConflictDetective as T;
global $wpdb;
wp_set_current_user( 1 );
update_option( 'blogname', 'Studio Noord' );
update_option( 'timezone_string', 'Europe/Amsterdam' );

$plugins = array(
	'shop-booster'         => array( 'Shop Booster', '1.5.0', 'Cart upsells, free-shipping bar and quick checkout tweaks.' ),
	'speedy-page-cache'    => array( 'Speedy Page Cache', '3.2.1', 'Static page caching with automatic purge.' ),
	'seo-assistant'        => array( 'SEO Assistant', '4.0.2', 'Meta titles, sitemaps and readability hints.' ),
	'simple-contact-forms' => array( 'Simple Contact Forms', '2.7.4', 'Drag-and-drop contact forms with spam protection.' ),
	'image-gallery-grid'   => array( 'Image Gallery Grid', '1.9.0', 'Responsive masonry galleries and lightbox.' ),
	'social-share-bar'     => array( 'Social Share Bar', '2.3.3', 'Floating share buttons for posts and pages.' ),
	'backup-buddy-lite'    => array( 'Site Backup Lite', '5.1.0', 'Scheduled database and file backups.' ),
);
foreach ( $plugins as $slug => $p ) {
	$dir = WP_PLUGIN_DIR . "/$slug";
	wp_mkdir_p( $dir . '/includes' );
	file_put_contents( "$dir/$slug.php", "<?php\n/**\n * Plugin Name: {$p[0]}\n * Version: {$p[1]}\n * Description: {$p[2]}\n * Author: Demo\n */\n" );
	file_put_contents( "$dir/includes/class-main.php", "<?php\n" );
}
wp_cache_delete( 'plugins', 'plugins' );
foreach ( array_keys( $plugins ) as $slug ) {
	$r = activate_plugin( "$slug/$slug.php", '', false, true );
	if ( is_wp_error( $r ) ) { file_put_contents( '/shots/seed-error.txt', $slug . ': ' . $r->get_error_message() . "\n", FILE_APPEND ); }
}
deactivate_plugins( array( 'image-gallery-grid/image-gallery-grid.php' ), true );
deactivate_plugins( array( 'hello.php', 'akismet/akismet.php' ), true );

// Change history (UTC).
$wpdb->query( "TRUNCATE {$wpdb->prefix}cd_plugin_changes" );
$t = static function ( $sec ) { return gmdate( 'Y-m-d H:i:s', time() - $sec ); };
$changes = array(
	array( 'shop-booster/shop-booster.php', 'Shop Booster', 'updated', '1.5.0', '1.4.2', 3 * HOUR_IN_SECONDS + 600 ),
	array( 'speedy-page-cache/speedy-page-cache.php', 'Speedy Page Cache', 'activated', '3.2.1', '', 27 * HOUR_IN_SECONDS ),
	array( 'seo-assistant/seo-assistant.php', 'SEO Assistant', 'updated', '4.0.2', '3.9.8', 2 * DAY_IN_SECONDS + 4000 ),
	array( 'image-gallery-grid/image-gallery-grid.php', 'Image Gallery Grid', 'deactivated', '1.9.0', '', 4 * DAY_IN_SECONDS ),
	array( 'social-share-bar/social-share-bar.php', 'Social Share Bar', 'updated', '2.3.3', '2.3.1', 6 * DAY_IN_SECONDS ),
	array( 'image-gallery-grid/image-gallery-grid.php', 'Image Gallery Grid', 'installed', '1.9.0', '', 9 * DAY_IN_SECONDS ),
	array( 'old-slider/old-slider.php', 'Old Slider', 'deleted', '2.0.1', '', 12 * DAY_IN_SECONDS ),
	array( 'simple-contact-forms/simple-contact-forms.php', 'Simple Contact Forms', 'updated', '2.7.4', '2.7.0', 15 * DAY_IN_SECONDS ),
);
foreach ( $changes as $c ) {
	$wpdb->insert( $wpdb->prefix . 'cd_plugin_changes', array( 'plugin_slug' => $c[0], 'plugin_name' => $c[1], 'action' => $c[2], 'plugin_version' => $c[3], 'previous_version' => $c[4], 'changed_at' => $t( $c[5] ) ) );
}

// debug.log
$P = '/wordpress/wp-content/plugins';
$L = static function ( $sec, $txt ) { return '[' . gmdate( 'd-M-Y H:i:s', time() - $sec ) . ' UTC] ' . $txt; };
$lines = array();
$lines[] = $L( 2 * DAY_IN_SECONDS + 3000, "PHP Deprecated:  Creation of dynamic property SEO_Assistant_Meta::\$schema is deprecated in $P/seo-assistant/includes/class-meta.php on line 88" );
$lines[] = $L( 2 * DAY_IN_SECONDS + 2000, "PHP Deprecated:  Creation of dynamic property SEO_Assistant_Meta::\$schema is deprecated in $P/seo-assistant/includes/class-meta.php on line 88" );
$lines[] = $L( 26 * HOUR_IN_SECONDS, "PHP Warning:  filemtime(): stat failed for $P/speedy-page-cache/cache/index-https.html in $P/speedy-page-cache/includes/class-purge.php on line 142" );
$lines[] = $L( 20 * HOUR_IN_SECONDS, "PHP Warning:  filemtime(): stat failed for $P/speedy-page-cache/cache/shop-https.html in $P/speedy-page-cache/includes/class-purge.php on line 142" );
$lines[] = $L( 8 * HOUR_IN_SECONDS, "PHP Notice:  Function wp_enqueue_script was called incorrectly. Scripts and styles should not be registered or enqueued until the wp_enqueue_scripts hook. in /wordpress/wp-includes/functions.php on line 6131" );
$fat = array( 9000, 7400, 6100, 4300, 2500, 1300, 700, 240 );
foreach ( $fat as $i => $s ) {
	$lines[] = $L( $s, "PHP Fatal error:  Uncaught Error: Call to undefined method WC_Cart::get_cart_hash_legacy() in $P/shop-booster/includes/class-cart-upsell.php on line 214" );
	if ( $i % 2 ) {
		$lines[] = $L( $s - 30, "PHP Warning:  Undefined array key \"shipping_threshold\" in $P/shop-booster/includes/class-free-shipping-bar.php on line 57" );
	}
}
$lines[] = $L( 1800, "PHP Warning:  Cannot modify header information - headers already sent by (output started at $P/shop-booster/includes/class-cart-upsell.php:9) in /wordpress/wp-includes/pluggable.php on line 1450" );
file_put_contents( WP_CONTENT_DIR . '/debug.log', implode( "\n", $lines ) . "\n" );

// Slow AJAX / REST calls.
$wpdb->query( "TRUNCATE {$wpdb->prefix}cd_ajax_log" );
$ajax = array(
	array( 'ajax', 'shop_booster_refresh_cart', 2140, 500, 600 ), array( 'ajax', 'shop_booster_refresh_cart', 1980, 500, 2600 ),
	array( 'rest', '/seo-assistant/v1/analyze', 1650, 200, 5200 ), array( 'ajax', 'scf_submit_form', 920, 200, 9100 ),
	array( 'rest', '/wp/v2/posts', 610, 200, 12000 ), array( 'ajax', 'heartbeat', 540, 200, 15000 ),
	array( 'rest', '/speedy-cache/v1/purge', 1210, 200, 30000 ),
);
foreach ( $ajax as $a ) {
	$wpdb->insert( $wpdb->prefix . 'cd_ajax_log', array( 'type' => $a[0], 'action' => $a[1], 'duration_ms' => $a[2], 'status_code' => $a[3], 'user_id' => 1, 'created_at' => $t( $a[4] ) ) );
}

// Agency: monitored client sites (fictional .example domains).
$enc = new ReflectionMethod( T\Agency::class, 'encrypt' );
$enc->setAccessible( true );
$key = $enc->invoke( null, 'tahcd_' . str_repeat( 'a1', 32 ) );
$sites = array(); $status = array(); $now = time();
$demo = array(
	array( 'Bakery Jansen', 'https://bakery-jansen.example', 'critical', array( 'fatal_24h' => 14, 'conflicts' => 2, 'top_plugin' => 'Shop Booster', 'top_confidence' => 92, 'health_issues' => 5, 'health_crit' => 1, 'errors_total' => 61, 'last_change' => 'Shop Booster — updated' ), $now - 3 * DAY_IN_SECONDS ),
	array( 'Fysio Centrum West', 'https://fysio-west.example', 'warning', array( 'fatal_24h' => 0, 'conflicts' => 1, 'top_plugin' => 'SEO Assistant', 'top_confidence' => 55, 'health_issues' => 3, 'health_crit' => 0, 'errors_total' => 9, 'last_change' => 'SEO Assistant — updated' ), $now - 7200 ),
	array( 'Studio Noord', 'https://studio-noord.example', 'ok', array( 'fatal_24h' => 0, 'conflicts' => 0, 'health_issues' => 1, 'health_crit' => 0, 'errors_total' => 2, 'last_change' => 'Social Share Bar — updated' ), $now - 600 ),
	array( 'Garden Centre De Linde', 'https://delinde.example', 'ok', array( 'fatal_24h' => 0, 'conflicts' => 0, 'health_issues' => 0, 'health_crit' => 0, 'errors_total' => 0, 'last_change' => '' ), $now - 600 ),
	array( 'Bike Repair Utrecht', 'https://bikerepair.example', 'ok', array( 'fatal_24h' => 0, 'conflicts' => 0, 'health_issues' => 2, 'health_crit' => 0, 'errors_total' => 4, 'last_change' => 'Site Backup Lite — updated' ), $now - 600 ),
	array( 'Law Office Visser', 'https://visser-law.example', 'unreachable', array(), $now - 5 * HOUR_IN_SECONDS ),
);
foreach ( $demo as $i => $d ) {
	$id = 'demo' . $i;
	$sites[ $id ] = array( 'label' => $d[0], 'url' => $d[1], 'key' => $key, 'added' => $now - 40 * DAY_IN_SECONDS );
	$ok = 'unreachable' !== $d[2];
	$status[ $id ] = array(
		'checked_at' => $now - 300 - $i * 20, 'ok' => $ok,
		'error' => $ok ? '' : 'cURL error 28: Operation timed out after 10001 milliseconds',
		'data'  => $ok ? array_merge( array( 'status' => $d[2], 'site_name' => $d[0], 'plugin_version' => TAHCD_VERSION, 'wp' => $i % 2 ? '7.1.5' : '7.2', 'php' => $i % 3 ? '8.3.14' : '8.2.27', 'top_plugin' => '', 'top_confidence' => 0, 'key_expires' => 0 ), $d[3] ) : array(),
		'last_ok' => $d[4], 'state' => $d[2], 'streak' => 3, 'alerted' => in_array( $d[2], array( 'critical', 'unreachable' ), true ) ? $d[2] : '', 'alert_at' => $now - 3600, 'key_warned_at' => 0,
	);
}
update_option( T\Agency::SITES_OPTION, $sites, false );
update_option( T\Agency::STATUS_OPTION, $status, false );

T\Health_Scan::run();
file_put_contents( '/shots/seed.txt', 'seeded ' . count( T\Error_Log::get_entries( 500 ) ) . ' log entries; suspects: ' . wp_json_encode( array_map( static function ( $s ) { return $s['plugin_name'] . ' ' . $s['confidence']; }, T\Conflict_Scanner::analyse( 5 ) ) ) );
