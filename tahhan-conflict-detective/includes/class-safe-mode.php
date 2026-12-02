<?php
/**
 * Safe Testing Mode — disables selected plugins for the admin only.
 * Visitors are completely unaffected.
 *
 * @package TahhanConflictDetective
 * @since   2.0.0
 */

declare( strict_types=1 );

namespace TahhanConflictDetective;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How Safe Mode works
 * --------------------
 * 1. Admin enables Safe Mode → a random token is stored in user meta (with an
 *    expiry) and set as a secure HTTP-only cookie, and a tiny must-use plugin
 *    ("loader") is written to wp-content/mu-plugins.
 * 2. WordPress reads the active-plugins list ONCE, before any normal plugin is
 *    loaded — too early for a filter registered by this plugin itself. The
 *    loader runs before that read and registers the pre_option_active_plugins
 *    filter, which removes the admin's "disabled" plugins from the list for
 *    requests that carry a valid cookie. (Same technique as the Health Check &
 *    Troubleshooting plugin.)
 * 3. Visitors have no cookie, so they load the site completely normally.
 * 4. Plugin (de)activations during Safe Mode would otherwise save the filtered
 *    list and really deactivate the test-disabled plugins for everyone, so
 *    pre_update_option_active_plugins puts them back before the list is saved.
 * 5. Disabling Safe Mode (or logout, a role change, expiry, deactivating this
 *    plugin) removes the token; the loader is deleted when no admin uses it.
 *
 * Plugins that are network-activated on multisite are not affected.
 *
 * @since 2.0.0
 */
final class Safe_Mode {

	const COOKIE_NAME   = 'tahcd_safe_mode';
	const META_TOKEN    = '_tahcd_safe_token';
	const META_EXPIRES  = '_tahcd_safe_expires';
	const META_DISABLED = '_tahcd_disabled_plugins';
	const COOKIE_EXPIRY = HOUR_IN_SECONDS * 8;
	const LOADER_FILE   = 'tahcd-safe-mode-loader.php';

	/** @var array<int, string[]> Plugins hidden in this request, per site ID (switch_to_blog safe). */
	private static $hidden = array();

	// -------------------------------------------------------------------------
	// Boot
	// -------------------------------------------------------------------------

	/**
	 * Registered from the must-use loader (before plugins load) and again from
	 * the main plugin file; WordPress de-duplicates identical callbacks.
	 */
	public static function init(): void {
		add_filter( 'pre_option_active_plugins', array( __CLASS__, 'maybe_filter_active_plugins' ) );
		add_filter( 'pre_update_option_active_plugins', array( __CLASS__, 'preserve_disabled' ), 10, 2 );

		// A plugin that is only hidden for this admin is still live for visitors:
		// it must not be uninstalled or deleted from inside Safe Mode.
		add_action( 'pre_uninstall_plugin', array( __CLASS__, 'block_hidden_removal' ) );
		add_action( 'delete_plugin', array( __CLASS__, 'block_hidden_removal' ) );
		add_action( 'admin_init', array( __CLASS__, 'cleanup_expired' ) );

		add_action( 'wp_logout', array( __CLASS__, 'on_logout' ) );
		add_action( 'set_user_role', array( __CLASS__, 'on_role_change' ) );
		add_action( 'remove_user_role', array( __CLASS__, 'on_role_change' ) );

		add_action( 'wp_ajax_tahcd_safe_mode_toggle', array( __CLASS__, 'ajax_toggle_mode' ) );
		add_action( 'wp_ajax_tahcd_safe_mode_toggle_plugin', array( __CLASS__, 'ajax_toggle_plugin' ) );
	}

	// -------------------------------------------------------------------------
	// Active-plugins filter (runs on every request, front + back end)
	// -------------------------------------------------------------------------

	/**
	 * Filters the active_plugins option for the admin in Safe Mode.
	 * Returns $pre_option unchanged for all other visitors.
	 *
	 * @param  mixed $pre_option Passed-through by WP filter chain (usually false).
	 * @return mixed
	 */
	public static function maybe_filter_active_plugins( $pre_option ) {
		if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) || ! is_string( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return $pre_option;
		}

		// Never on the login screen: Safe Mode must not weaken login plugins (2FA etc.).
		if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
			return $pre_option;
		}

		$user_id = self::verify_token( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) ) );
		// Multisite: the session is network-wide, so only network admins may use it.
		if ( ! $user_id || ( is_multisite() && ! is_super_admin( $user_id ) ) ) {
			return $pre_option;
		}

		$disabled = get_user_meta( $user_id, self::META_DISABLED, true );
		if ( empty( $disabled ) || ! is_array( $disabled ) ) {
			return $pre_option;
		}

		$active = self::raw_active_plugins();
		self::$hidden[ get_current_blog_id() ] = array_values( array_intersect( $active, $disabled ) );

		return array_values( array_diff( $active, $disabled ) );
	}

	/**
	 * Re-adds the test-disabled plugins before WordPress saves active_plugins.
	 * Without this, activating or deactivating any plugin while in Safe Mode
	 * would persist the filtered list and switch the hidden plugins off for
	 * every visitor.
	 *
	 * @param  mixed $value     New value about to be saved.
	 * @param  mixed $old_value Previous (filtered) value.
	 * @return mixed
	 */
	public static function preserve_disabled( $value, $old_value ) {
		$hidden = self::$hidden[ get_current_blog_id() ] ?? array();
		if ( empty( $hidden ) || ! is_array( $value ) ) {
			return $value;
		}
		$missing = array_diff( $hidden, $value );
		// Append only what is missing; keep the order other code may rely on.
		return $missing ? array_merge( $value, array_values( $missing ) ) : $value;
	}

	/**
	 * @param string $plugin_file Plugin about to be uninstalled or deleted.
	 */
	public static function block_hidden_removal( $plugin_file ): void {
		if ( in_array( (string) $plugin_file, self::$hidden[ get_current_blog_id() ] ?? array(), true ) ) {
			wp_die(
				esc_html__( 'This plugin is only switched off for you by Safe Mode — it is still active for your visitors. Stop Safe Mode before deleting it.', 'tahhan-conflict-detective' ),
				esc_html__( 'Safe Mode is active', 'tahhan-conflict-detective' ),
				array( 'response' => 409, 'back_link' => true )
			);
		}
	}

	/** Removes a leftover loader once every session has expired (at most hourly). */
	public static function cleanup_expired(): void {
		if ( self::loader_installed() && false === get_transient( 'tahcd_safe_mode_cleanup' ) ) {
			set_transient( 'tahcd_safe_mode_cleanup', 1, HOUR_IN_SECONDS );
			self::maybe_remove_loader();
		}
	}

	/** Multisite: Safe Mode affects every site the user visits, so network admins only. */
	public static function user_can_use(): bool {
		return current_user_can( Dashboard::sensitive_cap() );
	}

	/**
	 * The stored active_plugins value without running option filters.
	 * Reads the autoload cache (kept current by update_option) and falls back
	 * to the database; never writes a separate cache entry that could go stale.
	 *
	 * @return string[]
	 */
	public static function raw_active_plugins(): array {
		$all = wp_load_alloptions();
		if ( array_key_exists( 'active_plugins', $all ) ) {
			$raw = $all['active_plugins'];
		} else {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- get_option() would re-enter this filter; non-autoloaded fallback only.
			$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'active_plugins' ) );
		}
		$active = maybe_unserialize( $raw );
		return is_array( $active ) ? array_values( array_filter( $active, 'is_string' ) ) : array();
	}

	// -------------------------------------------------------------------------
	// Public state helpers
	// -------------------------------------------------------------------------

	/**
	 * Returns true if the current user has Safe Mode active.
	 */
	public static function is_active(): bool {
		if ( ! is_user_logged_in() || ! self::user_can_use() ) {
			return false;
		}
		if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) || ! is_string( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return false;
		}
		$user_id = self::verify_token( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) ) );
		return $user_id === get_current_user_id();
	}

	/**
	 * Returns the list of plugins disabled for the current admin in Safe Mode.
	 *
	 * @return string[]
	 */
	public static function get_disabled_plugins(): array {
		if ( ! self::is_active() ) {
			return array();
		}
		$disabled = get_user_meta( get_current_user_id(), self::META_DISABLED, true );
		return is_array( $disabled ) ? $disabled : array();
	}

	/**
	 * True when the must-use loader is in place, i.e. Safe Mode can take effect.
	 */
	public static function loader_installed(): bool {
		return file_exists( self::loader_path() );
	}

	// -------------------------------------------------------------------------
	// Enable / Disable
	// -------------------------------------------------------------------------

	/**
	 * Enables Safe Mode for the current user.
	 *
	 * @return true|\WP_Error
	 */
	public static function enable() {
		if ( ! self::user_can_use() ) {
			return new \WP_Error( 'tahcd_forbidden', __( 'Forbidden', 'tahhan-conflict-detective' ) );
		}

		$token   = bin2hex( random_bytes( 32 ) );
		$user_id = get_current_user_id();

		// Session first, then the loader: a concurrent "disable" by another admin
		// then sees this session and keeps the loader.
		update_user_meta( $user_id, self::META_TOKEN, $token );
		update_user_meta( $user_id, self::META_EXPIRES, time() + self::COOKIE_EXPIRY );
		update_user_meta( $user_id, self::META_DISABLED, array() );

		$installed = self::install_loader();
		if ( is_wp_error( $installed ) ) {
			self::clear_user( $user_id );
			return $installed;
		}

		self::set_cookie( $token );

		return true;
	}

	/**
	 * Disables Safe Mode for the current user and clears all test data.
	 */
	public static function disable(): void {
		self::clear_user( get_current_user_id() );
		self::clear_cookie();
		self::maybe_remove_loader();
	}

	/**
	 * Toggles a single plugin in the disabled list.
	 *
	 * @param  string $plugin_file Relative path (e.g. woocommerce/woocommerce.php).
	 * @return bool   True = now disabled, false = now enabled.
	 */
	public static function toggle_plugin( string $plugin_file ): bool {
		$user_id  = get_current_user_id();
		$disabled = get_user_meta( $user_id, self::META_DISABLED, true );
		$disabled = is_array( $disabled ) ? $disabled : array();

		if ( in_array( $plugin_file, $disabled, true ) ) {
			$disabled = array_values( array_diff( $disabled, array( $plugin_file ) ) );
			$result   = false;
		} else {
			$disabled[] = $plugin_file;
			$result     = true;
		}

		update_user_meta( $user_id, self::META_DISABLED, $disabled );
		return $result;
	}

	/**
	 * @param int $user_id Passed by WordPress 5.5+; 0 on older versions.
	 */
	public static function on_logout( $user_id = 0 ): void {
		$user_id = (int) $user_id ?: get_current_user_id();
		if ( $user_id && get_user_meta( $user_id, self::META_TOKEN, true ) ) {
			self::clear_user( $user_id );
			self::clear_cookie();
			self::maybe_remove_loader();
		}
	}

	/**
	 * A user who loses admin rights must not keep Safe Mode.
	 *
	 * @param int $user_id User whose role changed.
	 */
	public static function on_role_change( $user_id ): void {
		$user_id = (int) $user_id;
		if ( $user_id && get_user_meta( $user_id, self::META_TOKEN, true ) && ! user_can( $user_id, 'manage_options' ) ) {
			self::clear_user( $user_id );
			self::maybe_remove_loader();
		}
	}

	/**
	 * Removes every Safe Mode session and the loader (plugin deactivation/uninstall).
	 */
	public static function reset_all(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bulk cleanup; delete_metadata() needs a user ID.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM `{$wpdb->usermeta}` WHERE `meta_key` IN (%s, %s, %s)",
				self::META_TOKEN,
				self::META_EXPIRES,
				self::META_DISABLED
			)
		);
		self::remove_loader();
	}

	private static function clear_user( int $user_id ): void {
		delete_user_meta( $user_id, self::META_TOKEN );
		delete_user_meta( $user_id, self::META_EXPIRES );
		delete_user_meta( $user_id, self::META_DISABLED );
	}

	// -------------------------------------------------------------------------
	// Must-use loader
	// -------------------------------------------------------------------------

	private static function loader_path(): string {
		return trailingslashit( WPMU_PLUGIN_DIR ) . self::LOADER_FILE;
	}

	/**
	 * @return true|\WP_Error
	 */
	private static function install_loader() {
		$fs = self::filesystem();
		if ( null === $fs ) {
			return new \WP_Error(
				'tahcd_no_fs',
				__( 'Safe Mode needs to write a small helper file to wp-content/mu-plugins, but this server does not allow direct file writes. Ask your host to make wp-content writable for WordPress.', 'tahhan-conflict-detective' )
			);
		}

		$class_file = TAHCD_PLUGIN_DIR . 'includes/class-safe-mode.php';
		$code       = "<?php\n"
			. "/**\n"
			. " * Plugin Name: Conflict Detective — Safe Mode loader\n"
			. " * Description: Lets Conflict Detective's Safe Testing Mode skip plugins for one admin before they load. Removed automatically when Safe Mode is no longer in use.\n"
			. " */\n"
			. "defined( 'ABSPATH' ) || exit;\n"
			. '$tahcd_safe_mode_file = ' . var_export( $class_file, true ) . ";\n" // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- writes a PHP string literal into the generated loader.
			. "if ( is_readable( \$tahcd_safe_mode_file ) && ! class_exists( 'TahhanConflictDetective\\\\Safe_Mode', false ) ) {\n"
			. "\trequire_once \$tahcd_safe_mode_file;\n"
			. "\t\\TahhanConflictDetective\\Safe_Mode::init();\n"
			. "}\n"
			. "unset( \$tahcd_safe_mode_file );\n";

		if ( ! $fs->is_dir( WPMU_PLUGIN_DIR ) && ! $fs->mkdir( WPMU_PLUGIN_DIR, FS_CHMOD_DIR ) ) {
			return new \WP_Error( 'tahcd_mkdir', __( 'Could not create the wp-content/mu-plugins folder needed by Safe Mode.', 'tahhan-conflict-detective' ) );
		}
		if ( $fs->exists( self::loader_path() ) && $fs->get_contents( self::loader_path() ) === $code ) {
			return true;
		}
		if ( ! $fs->put_contents( self::loader_path(), $code, FS_CHMOD_FILE ) ) {
			return new \WP_Error( 'tahcd_write', __( 'Could not write the Safe Mode helper file to wp-content/mu-plugins.', 'tahhan-conflict-detective' ) );
		}
		return true;
	}

	/** Deletes the loader when no admin has an unexpired Safe Mode token left. */
	private static function maybe_remove_loader(): void {
		$users = get_users( array(
			'blog_id'    => 0,
			'meta_key'   => self::META_EXPIRES, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value' => time(),             // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_compare' => '>',
			'meta_type'  => 'NUMERIC',
			'number'     => 1,
			'fields'     => 'ID',
		) );
		if ( empty( $users ) ) {
			self::remove_loader();
		}
	}

	private static function remove_loader(): void {
		if ( file_exists( self::loader_path() ) ) {
			wp_delete_file( self::loader_path() );
		}
	}

	/**
	 * WP_Filesystem with the "direct" method only: an AJAX request cannot ask
	 * for FTP credentials.
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	private static function filesystem() {
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( 'direct' !== get_filesystem_method( array(), WP_CONTENT_DIR ) || ! WP_Filesystem() ) {
			return null;
		}
		global $wp_filesystem;
		return $wp_filesystem instanceof \WP_Filesystem_Base ? $wp_filesystem : null;
	}

	// -------------------------------------------------------------------------
	// AJAX handlers
	// -------------------------------------------------------------------------

	public static function ajax_toggle_mode(): void {
		check_ajax_referer( 'tahcd_nonce', 'nonce' );

		if ( ! self::user_can_use() ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'tahhan-conflict-detective' ) ), 403 );
			return;
		}

		if ( self::is_active() ) {
			self::disable();
			wp_send_json_success( array( 'active' => false, 'message' => __( 'Safe Mode disabled. All plugins are active again.', 'tahhan-conflict-detective' ) ) );
			return;
		}

		$enabled = self::enable();
		if ( is_wp_error( $enabled ) ) {
			wp_send_json_error( array( 'message' => $enabled->get_error_message() ) );
			return;
		}
		wp_send_json_success( array( 'active' => true, 'message' => __( 'Safe Mode enabled. You can now disable plugins for testing.', 'tahhan-conflict-detective' ) ) );
	}

	public static function ajax_toggle_plugin(): void {
		check_ajax_referer( 'tahcd_nonce', 'nonce' );

		if ( ! self::user_can_use() ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'tahhan-conflict-detective' ) ), 403 );
			return;
		}

		if ( ! self::is_active() ) {
			wp_send_json_error( array( 'message' => __( 'Safe Mode is not active.', 'tahhan-conflict-detective' ) ) );
			return;
		}

		// plugin_basename() normalises separators and removes traversal sequences.
		// The get_plugins() whitelist check below is the definitive security gate.
		$plugin_file = isset( $_POST['plugin'] ) && is_string( $_POST['plugin'] )
			? plugin_basename( sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) )
			: '';

		if ( empty( $plugin_file ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid plugin.', 'tahhan-conflict-detective' ) ) );
			return;
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! array_key_exists( $plugin_file, get_plugins() ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown plugin.', 'tahhan-conflict-detective' ) ) );
			return;
		}

		$now_disabled = self::toggle_plugin( $plugin_file );
		wp_send_json_success( array(
			'disabled' => $now_disabled,
			'message'  => $now_disabled
				/* translators: %s: plugin name */
				? sprintf( __( '"%s" disabled for your session.', 'tahhan-conflict-detective' ), $plugin_file )
				/* translators: %s: plugin name */
				: sprintf( __( '"%s" re-enabled.', 'tahhan-conflict-detective' ), $plugin_file ),
		) );
	}

	// -------------------------------------------------------------------------
	// Cookie helpers
	// -------------------------------------------------------------------------

	private static function set_cookie( string $token ): void {
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie
		setcookie(
			self::COOKIE_NAME,
			$token,
			array(
				'expires'  => time() + self::COOKIE_EXPIRY,
				'path'     => COOKIEPATH,
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Strict',
			)
		);
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- our own freshly generated hex token.
		$_COOKIE[ self::COOKIE_NAME ] = $token;
	}

	private static function clear_cookie(): void {
		if ( ! headers_sent() ) {
			// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie
			setcookie( self::COOKIE_NAME, '', array(
				'expires'  => time() - HOUR_IN_SECONDS,
				'path'     => COOKIEPATH,
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Strict',
			) );
		}
		unset( $_COOKIE[ self::COOKIE_NAME ] );
	}

	/**
	 * Verifies a cookie token and returns the owning user ID, or 0 on failure
	 * (unknown token, or expired server-side).
	 */
	private static function verify_token( string $token ): int {
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
			return 0;
		}

		// verify_token() runs more than once per request; avoid repeat queries.
		static $cache = array();
		if ( isset( $cache[ $token ] ) ) {
			return $cache[ $token ];
		}

		$users = get_users( array(
			'blog_id'    => 0, // Multisite: also super admins who are not members of this site.
			'meta_key'   => self::META_TOKEN, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value' => $token,           // phpcs:ignore WordPress.DB.SlowDBQuery
			'number'     => 1,
			'fields'     => 'ID',
		) );

		$user_id = empty( $users ) ? 0 : (int) $users[0];
		if ( $user_id && (int) get_user_meta( $user_id, self::META_EXPIRES, true ) < time() ) {
			$user_id = 0; // Tokens from before 2.9.0 have no expiry and are treated as expired.
		}

		$cache[ $token ] = $user_id;
		return $user_id;
	}
}
