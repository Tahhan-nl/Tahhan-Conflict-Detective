# Changelog

All notable changes to **Tahhan Conflict Detective** are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).  
This project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [Unreleased]

---

## [2.9.1] — 2026-12-22

Rebrand and polish: one mark across WordPress.org, the admin menu and the plugin itself, real screenshots of every main tab, and the small UI bugs those screenshots exposed.

### Added
- **New brand mark** — a magnifying glass over a grid of plugin tiles with exactly one tile lit amber. Source SVGs and a render script live in `brand/` (`brand/build.sh` writes the WordPress.org PNGs to `.wordpress-org/`). New plugin icon (centred, no stray dot) and banner (no version number, so it cannot go stale).
- **Admin menu icon** is now the mark as a single-colour SVG (`Dashboard::MENU_ICON`); WordPress recolours it to the admin colour scheme. The page title shows the mark in colour instead of `dashicons-search`.
- **New screenshots** taken from a real WordPress 7.2 site with fictional demo data (`brand/screenshots/run.sh`) — nine in total, now including Report and Agency.

### Fixed
- **Health Scan false positive on block themes:** `index.php` was required for every theme, so every block theme (e.g. the default Twenty Twenty-* themes) got a critical "missing file" issue. Block themes now need `templates/index.html`, classic themes `index.php`; `functions.php` (optional in WordPress) is no longer required.
- Error Log times were shown as the raw UTC log timestamp; they now use the site timezone (`d-m-Y H:i:s`), like the rest of the plugin.
- Contrast: `pcd-confidence--warning` text uses `--pcd-amber-ink` (was ~2:1), Wizard timeline times use `--pcd-text-2` (was 2.5:1).
- Health Scan labels: `PHP`, `WordPress`, `Memory limit`, `Max execution time` (shows "No limit" instead of "0s") instead of `ucwords()` of the internal keys.
- Agency site table: headers ran into each other ("Fatal (24h)Critical health") because it inherited the key/value table style.
- Dashboard culprit banner started its second line with a dangling "—", and read "Updated · at".

### Changed
- `make-assets.py` is retired (it would overwrite the new assets with the old drawings); icon and banner come from `brand/build.sh`, screenshots from `brand/screenshots/run.sh`.

## [2.9.0] — 2026-12-02

Phase 4.3 (printable report), WordPress 7.2 readiness, a test suite with CI — and two important Safe Mode fixes found by this release's reviews.

### Added
- **Report tab** (`Report` class): client-ready report for the last 7/30/90 days — summary with overall status, recommended actions, detected conflicts, error counts per type and source (never log text), health scan, slow/heavy plugins and plugin changes. White label: agency name, logo from the media library, accent colour, footer (`tahcd_report_branding`). *Print / Save as PDF* with a print stylesheet that hides all admin chrome — no PDF library.
- **Agency site table:** search by name or URL, "needs attention" filter, "last OK" time for sites with problems.
- **Tests in the repository:** `tests/unit/run.php` (stub-based, 100 checks) and `tests/integration/` (runs inside real WordPress via WordPress Playground: every tab, REST endpoint, alerts, unsubscribe, report, encryption via sodium_compat, deactivation/uninstall, and a multi-request Safe Mode end-to-end test). GitHub Actions (`tests.yml`, read-only, SHA-pinned): lint + unit tests on PHP 7.4–8.4, integration on WordPress 5.8/PHP 7.4, 6.9/PHP 8.1, latest/PHP 8.3 and beta/PHP 8.4. Test dependencies locked (`package-lock.json`, `npm ci --ignore-scripts`).

### Compatibility
- Tested on WordPress 7.2 RC4 (PHP 8.3, 8.4, 8.5), 7.1, 6.9 and 5.8 (PHP 7.4): zero PHP notices from plugin code.
- `dashicons` declared as a dependency of the admin stylesheet (WordPress 7.2 replaced core menu Dashicons with inline SVG); `$(fn)` instead of `$(document).ready` (jQuery Migrate 3.6 / future jQuery 4).

### Fixed
- **Safe Mode never took effect on single sites.** `pre_option_active_plugins` was registered when this plugin loaded, but WordPress reads `active_plugins` once *before* loading normal plugins, so "disabled" plugins kept running. Safe Mode now installs a must-use loader (`wp-content/mu-plugins/tahcd-safe-mode-loader.php`, written via WP_Filesystem with the direct method only) that registers the filter in time; it is removed when no admin uses Safe Mode, on logout, on expiry, on plugin deactivation and on uninstall. Enabling fails with a clear message when the folder is not writable.
- **Plugin (de)activation during Safe Mode deactivated the test-disabled plugins for everyone** — core saved the filtered list. `pre_update_option_active_plugins` now re-adds them.
- Safe Mode read `active_plugins` from a separate object-cache entry that went stale with persistent caches; it now reads the autoload cache. The Safe Mode list, Wizard, Dashboard, Health Scan, Interaction Map and Report use the real (unfiltered) plugin list.
- Safe Mode tokens expire server-side after 8 hours, are cleared on logout and when the user loses `manage_options`, are found for super admins on multisite (`blog_id => 0`), and are ignored on `wp-login.php`.
- A plugin hidden by Safe Mode could be uninstalled/deleted from the Plugins screen (core treated it as inactive) while still live for visitors; this is now blocked until Safe Mode is stopped. Plugin changes during Safe Mode keep the stored plugin order intact. The hidden-plugin list is tracked per site, so `switch_to_blog()` cannot leak it into another site.
- Dates were shown in UTC on many screens (`date_i18n()` with a Unix timestamp); all now use `wp_date()` (site timezone).
- Cron Monitor "Run Now" fired the hook without arguments; it now runs the exact event (hook + argument signature) with `do_action_ref_array()`.
- Error log: relative `error_log` settings are resolved against both the site root and `wp-admin/`; a custom `WP_DEBUG_LOG` path is used for reading and clearing.
- Report: conflicts limited to the chosen period; a note when error counts hit the 500-entry read limit; "last OK" only counts the OK state.

### Performance
- AJAX monitor attaches its `all` listener only to AJAX requests (it ran on every hook of every page) and registers one shutdown callback per request; REST timing ignores embedded/preloaded sub-requests.

### Security
- Multisite: conflict scores count errors from the network-wide log, so the Conflict Scanner tab, the dashboard culprit banner, Wizard suspects and Report conflicts are limited to network administrators.
- Multisite: Safe Mode sessions are network-wide, so Safe Mode is limited to network administrators (also enforced inside the early filter with `is_super_admin()`).
- Report branding: colour trimmed and validated with `sanitize_hex_color`, logo must be an image the user can read (`read_post`), all output escaped.

---

## [2.8.0] — 2026-11-10

Phase 4 continued: hub alerts, digests, webhooks and private unsubscribe.

### Added
- **Hub alerts** (`Agency::record()` → `Alerts::notify_hub()`): a monitored site that is critical or unreachable for 2 consecutive polls triggers one alert; recovery is announced after 2 good polls; API keys expiring within 14 days are reported. Hub alerts bypass the digest. If every site is unreachable in one run, the message notes that the hub's own connection may be down.
- **Digest mode** — immediate (hourly check), daily or weekly. New items are queued in `tahcd_alert_state` (max 50 per section; overflow counted).
- **Webhooks** — Slack/Mattermost, Discord, Microsoft Teams Workflows (Adaptive Card) and generic JSON. URL encrypted at rest, never sent back to the browser, last delivery status shown (`tahcd_alert_webhook_status`).
- **Unsubscribe** — personal HMAC link in every email (`admin-post.php?action=tahcd_unsubscribe`), RFC 8058 `List-Unsubscribe` / `List-Unsubscribe-Post` headers. GET shows a confirmation; only POST (form or one-click) removes the address.
- **Agency tab** — overview stat bar (critical / unreachable / warning / all clear / pending), sites sorted by severity, "critical / total" health column, API-key expiry warning per site.
- REST status payload gains `key.expires` and `health.critical`; `Api_Keys::days_left()`; key-expiry notice on the monitored site's own plugin pages.
- `Safe_Http` (SSRF-hardened outbound requests) and `Secret_Box` (libsodium at rest, per-purpose keys) extracted from `Agency` and shared with webhooks. Keys stored by 2.7.0 keep decrypting (same derivation for context `tahcd-remote-keys`).

### Security
- Anti-flood for hub alerts: per-site 6-hour cooldown for problem alerts, recovery only after 2 good polls, key-expiry warning rate-limited by time (a remote site cannot trigger it by changing `key.expires`; past dates are ignored), global cap of 6 hub deliveries per hour with skipped alerts summarised in the next message.
- Mentions neutralised: zero-width space after `@` for Slack/Mattermost/Teams, `<`/`>`/`&` escaped for Slack, `allowed_mentions: {parse: []}` for Discord.
- Text reported by a monitored site is labelled as such in alerts, and every `word.word` pattern in it is defanged.
- `Safe_Http::request()` sends the exact URL it validated.
- Webhook hint shows the host only for well-known services; for other endpoints the host is masked too.
- Array input for `webhook_url`, `recipients` and the unsubscribe token is rejected instead of throwing a `TypeError`; invalid unsubscribe tokens return 404.

### Fixed
- **Privacy:** alert emails were sent as one message with all recipients in the `To:` header, so recipients (e.g. different clients) saw each other's addresses. Each recipient now gets an individual email.
- The status endpoint's 60-second cache is flushed when the API key is rotated or revoked.
- Bare domain names in log excerpts are defanged (mail clients auto-link them).
- Upgrade from 2.7.0: stored site statuses without hub-alert state are treated as the baseline, so sites that were already down do not cause an alert burst.
- Switching alerts off and on (or narrowing the severity) clears the digest queue, so old items are not sent later.
- The webhook delivery status is stored separately, so a webhook sent during a poll can no longer overwrite the digest queue.

---

## [2.7.0] — 2026-10-20

Phase 4 — Agency Edition (4.1 Multi-site Dashboard, 4.2 Email Alerts, 4.4 API Key Management).

### Added
- `Api_Keys` — one read-only API key per site: `tahcd_` + 64 hex chars from `random_bytes(32)`. Only the SHA-256 hash is stored (`tahcd_api_key`, autoload off); the plaintext is shown once. Expiry of 30/90/365 days or never, rotation and revocation. `last_used` lives in a separate option so a verification can never rewrite (and thereby resurrect) a revoked or rotated key.
- `Rest_Api` — `GET /wp-json/tahhan-cd/v1/status`. The key is accepted only in the `X-Tahcd-Key` header. Returns counts and plugin names only (conflicts, fatal errors in 24 h, health issues, last change, versions); no paths or log text. Cached 60 s, `Cache-Control: no-store`. Failed attempts are throttled per IP (per /64 for IPv6) in a fixed 15-minute window; a valid key is always accepted, so a shared proxy IP cannot lock out the hub. "No key configured" and "wrong key" both return 401.
- `Agency` — hub for up to 50 remote sites with a new **Agency** tab. Polls every 5/15/60 minutes (`tahcd_agency_poll`) or on demand; status, conflicts, fatal errors, health issues and last check per site.
- `Alerts` — hourly digest emails (`tahcd_alerts_check`) for new fatal errors, conflicts ≥ 50 % and critical health issues; severity levels critical/high/all; up to 10 recipients; test email.
- `Health_Scan::CRITICAL_TYPES` / `count_critical()` and `Conflict_Scanner::CONFLICT_THRESHOLD` / `CRITICAL_THRESHOLD` as single sources of truth.

### Security
- SSRF hardening for the hub: every A and AAAA record is resolved and the host is refused if any address is loopback, private, link-local (incl. 169.254.169.254 cloud metadata), CGNAT, reserved, multicast or IPv4-mapped/6to4/NAT64. The connection is pinned to the vetted IP with `CURLOPT_RESOLVE` (no DNS-rebinding window) and restricted to HTTPS; requests that do not go through cURL fail closed. HTTPS on port 443 only, no redirects, 64 KB response cap, re-validated on every poll.
- Remote API keys encrypted at rest with libsodium `secretbox` (key derived from the AUTH salt). No plaintext fallback.
- Remote responses reduced to a fixed, typed, length-limited structure before storage and escaped again on output.
- Email: recipients validated, control characters stripped, links in log excerpts defanged, test email throttled to one per 5 minutes.
- Multisite: the shared error log (tab, dashboard card, Wizard timeline, clear action), email alerts and the agency hub require `manage_network_options`.
- Hub requests fail closed while an outbound HTTP proxy is configured (the proxy would resolve DNS, bypassing the IP pin). Remote sites need an IPv4 (A) record.

### Fixed
- Activation/deactivation hooks were registered inside `plugins_loaded`, which has already fired during an activation request, so `Database::install()` never ran on activation (tables were only created on the next request by `maybe_upgrade()`). Both hooks are now registered at file load.
- `Error_Log` skipped log files larger than 50 MB entirely, so a flooded log hid all new errors. `tail()` reads from the end anyway; the size check is replaced by a 2 MB read cap.
- `Database::on_deactivate()` now clears the plugin's cron events (on every site for network deactivation); they are restored on the next admin request after reactivation. `drop_tables()` removes all new options, transients and cron events.

---

## [2.6.6] — 2026-10-14

### Fixed
- `Error_Log::tail()` — `fread()` return value now checked; a read error returned `false`, which PHP coerced to the string `"false"` and prepended to the buffer, injecting garbage into parsed log entries.
- `Conflict_Scanner::get_recent_changes()` — `$wpdb->get_results()` can return `null` on DB failure; the declared `array` strict return type would throw a `TypeError`. Now guarded with `is_array() ?: array()`.
- `Dashboard::render_dashboard()` — `strtotime( $culprit['changed_at'] )` now guarded with `?: 0`; a corrupt or missing timestamp would cause `date_i18n()` to show the Unix epoch date "01-01-1970".
- `Dashboard::render_scanner()` — same `strtotime()` false-guard applied to `$suspect['changed_at']`.

### Performance
- `Dashboard::render_dashboard()` — `Error_Log::get_entries()` and `Change_History::get_recent()` were each called twice (once for 5 display rows, once for 500 to count). Both now called once; first 5 sliced for display. Eliminates one redundant log-file parse and one extra DB query on every dashboard load.

---

## [2.6.5] — 2026-09-14

### Fixed
- `Safe_Mode::ajax_toggle_plugin()` — hardcoded `'Forbidden'` string now wrapped in `__()` for translatability; missed in the v2.6.3 audit.
- `Dashboard::ajax_clear_log()` — missing `return` after `wp_send_json_error()` when log file does not exist; execution fell through to `wp_send_json_success()`.
- `Dashboard::ajax_clear_log()` — missing `return` after `wp_send_json_error()` when `put_contents()` fails.
- `Cron_Monitor::ajax_run_cron_event()` — missing `return` after `wp_send_json_error()` on unknown-hook validation; `run_event()` would fire even after the error response was sent.

---

## [2.6.4] — 2026-08-26

### Fixed
- `Database::install()` — `cd_ajax_log.created_at` schema now includes `DEFAULT CURRENT_TIMESTAMP`; prevents INSERT failure under MySQL strict mode.
- `Database::install()` — `cd_conflicts.changed_at` changed from `NOT NULL` to `DEFAULT NULL`; prevents strict-mode INSERT failure when the column is omitted.
- `Database::drop_tables()` — now also deletes `tahcd_main_table_exists` transient on uninstall; no orphaned wp_options row.
- `Database::tables_exist()` — now checks both `cd_plugin_changes` (schema v1) and `cd_ajax_log` (schema v3); a partial install was previously undetected.
- `Health_Scan::run()` — `$wpdb->insert()` return value now checked; sets `db_error` flag in result on failure.
- `Health_Scan::run()` — `scanned_at` in returned array now matches the UTC timestamp stored in the database (was returning local time while the DB held UTC).
- `Health_Scan::scan_theme()` — `get_site_transient('update_themes')` guarded with `is_object()` before property access.
- `Health_Scan::scan_server()` — `get_site_transient('update_core')` guarded with `is_object()` before property access.
- `Change_History::get_recent()` — returns empty array on DB error instead of propagating `null`.
- `Change_History::on_update()` — option key for previous-version tracking now uses `md5($plugin)` instead of `sanitize_key($plugin)`; `sanitize_key()` strips `/` and `.`, causing different plugin paths to collide on the same option key.
- `Change_History::write()` — now returns `bool`; callers can detect DB insert failures.
- `Change_History::on_update()` — version baseline (`update_option`) only advanced when the audit-log write succeeded.

---

## [2.6.3] — 2026-08-03

### Fixed
- `Health_Scan::scan_plugins()` — `get_site_transient('update_plugins')` return value now guarded with `is_object()` before property access, preventing a PHP 8.x warning when the transient is not yet populated.
- `Dashboard::ajax_clear_log()` — `WP_Filesystem()` return value checked before calling `put_contents()`; returns a JSON error on FTP/SSH filesystem environments instead of a fatal error.
- `Ajax_Monitor::insert_log()` — `created_at` now stored as UTC (`current_time('mysql', true)`); was using local WordPress time, causing time-correlation errors on non-UTC sites.
- `Safe_Mode::verify_token()` — result cached with a static variable; eliminates a duplicate DB query per request when Safe Mode is active.
- `Change_History::on_delete()` — now reads plugin name and version before deletion (`delete_plugin` fires before files are removed).
- `Change_History::read_plugin_data()` — path validated with `realpath()` to stay within `WP_PLUGIN_DIR`; path-traversal hardening.
- `Error_Log::attribute_to_plugin()` — `get_plugins()` cached with a static variable; eliminates N+1 calls when attributing each log entry.
- `Conflict_Scanner::score_plugin()` — `strtotime()` return value validated; invalid timestamps now return zero confidence.
- `Ajax_Monitor::on_ajax_shutdown()` — `$ajax_start` reset after logging to prevent duplicate entries.
- `Database::maybe_upgrade()` — `SHOW TABLES` existence check cached with a 1-hour transient; eliminates a raw DB query on every page load.
- `uninstall.php` — multisite installations now iterate all sub-sites so tables on sub-sites are removed on plugin delete.
- `Cron_Monitor::get_events()` — `$schedules[$key]['display']` access guarded with `isset()`.
- `Interaction_Map::slug_from_basename()` — trailing-extension-only `.php` removal (no mid-name replacement).
- `Wizard::render_step2()` — `usort` comparator uses `<=>` to prevent integer overflow on 32-bit PHP.

### Security
- `Wizard::get_advice()` — plugin name escaped with `esc_html()` before interpolation into HTML advice string.
- All AJAX handlers — `'Forbidden'`, `'Invalid plugin.'`, `'Unknown plugin.'` error messages now translatable via `__()`.
- All AJAX capability-check guards — explicit `return` added after `wp_send_json_error()` for clarity.

---

## [2.6.2] — 2026-06-16

### Security
- `Safe_Mode::ajax_toggle_plugin()` — input now sanitized with `plugin_basename()` instead of `sanitize_text_field()`, preventing path traversal attempts before the `get_plugins()` whitelist check.
- `Ajax_Monitor` — AJAX action name now read from `$_POST` instead of `$_REQUEST`, preventing a crafted cookie named `action` from affecting log entries.
- All early-exit `wp_send_json_error()` calls in `Safe_Mode` AJAX handlers now followed by explicit `return` statements.

### Fixed
- `Dashboard::enqueue_assets()` — `filemtime()` calls for CSS/JS assets wrapped in `file_exists()` guard; falls back to `TAHCD_VERSION` to prevent PHP warnings on incomplete deployments.
- `Dashboard` Change History table — DB result properties accessed via null-coalescing (`?? ''`) to prevent PHP notices on corrupt or mid-migration rows.
- `Error_Log::get_plugin_for_file()` — replaced stateful `strtok()` with stateless `explode()` to prevent token state leaking into other callers.
- `Health_Scan::run()` — issue-count map callback now guards against non-array scan section returns (`is_array()` check).

### Changed
- `Wizard` — symptom labels moved from a class constant to a `symptoms()` static method so all seven user-visible strings pass through `__()` and are translatable.
- `Dashboard` Error Log Viewer — `'Plugin:'` label is now translatable via `esc_html__()`.
- `Ajax_Monitor::trim_table()` — added `WordPress.DB.PreparedSQL.InterpolatedNotPrepared` phpcs:ignore with justification comment (`$table` is a controlled constant).

---

## [2.6.1] — 2026-06-16

### Changed
- `Tested up to` bumped to WordPress 7.0.

---

## [2.6.0] — 2026-06-16

### Added
- **Performance Monitor** tab — hooks `plugin_loaded` to capture a before/after snapshot of PHP execution time, memory usage, and DB query count per plugin. Results color-coded Fast / Slow / Heavy. Stored in a 5-minute transient; refreshable on demand.
- **Cron Monitor** tab — lists all scheduled WP-Cron events (from `_get_cron_array()`) with next run time, interval, and overdue detection (red highlight + summary badge). Manual **Run Now** button per event; hook name validated against the live schedule before `do_action()` fires.
- **AJAX / REST Monitor** tab — automatically logs slow AJAX and REST API calls (> 500 ms) to a new dedicated database table. Filter bar: All / AJAX / REST / Slow. Auto-trims to the most recent 500 entries.
- **Plugin Interaction Map** tab — groups all installed plugins into known ecosystem clusters (WooCommerce, Elementor, Yoast SEO, Jetpack, ACF, Gravity Forms, Contact Form 7, WPML, LearnDash, Divi, WP Rocket, and more). Reads the `Requires Plugins` header (WordPress 6.5+) for explicit declared dependencies. Standalone plugins listed separately.
- New database table `{prefix}cd_ajax_log` (columns: id, type, action, duration_ms, status_code, user_id, created_at). Schema version bumped to **3**.
- Professional banner redesign: two-tone gradient background, mini UI card with live stat preview, feature pills, bullet-point summary, author credit.

### Security
- Cron **Run Now** AJAX handler validates the hook name against the live WP-Cron schedule before execution — prevents arbitrary `do_action()` dispatch via this interface.
- AJAX/REST monitor timing reads from `$_SERVER` directly (was mistakenly using the non-standard `$GLOBALS['_SERVER']`).
- `Ajax_Monitor::get_entries()` selects only required columns — no `SELECT *`.
- `Ajax_Monitor::insert_log()` includes a table-existence guard (`SHOW TABLES LIKE`) to fail safely on fresh installs before the first upgrade run.
- `Interaction_Map::build_map()` returns empty arrays early when `get_plugins()` returns nothing.
- `Error_Log::parse_file()` skips files larger than 50 MB to prevent out-of-memory errors on large logs.
- All four new `render()` methods (Performance, Cron, AJAX Monitor, Interaction Map) guarded by `current_user_can('manage_options')` with `wp_die()`.

---

## [2.5.2] — 2026-06-11

### Fixed
- `Safe_Mode::maybe_filter_active_plugins()` direct DB query now uses object cache (`wp_cache_get` / `wp_cache_set`) to satisfy the WordPress.org Plugin Check `DirectDatabaseQuery.NoCaching` warning. The direct query is unavoidable because calling `get_option()` inside `pre_option_active_plugins` would cause infinite recursion; an inline `phpcs:ignore` comment explains this.
- Raw SQL in the `active_plugins` lookup replaced with `$wpdb->prepare()`.

---

## [2.5.1] — 2026-06-11

### Fixed
- `Database::drop_tables()` now deletes option rows using the current `tahcd_prev_version_` prefix — was hardcoded to the stale `pcd_prev_version_` prefix since the v2.5.0 rename, leaving orphaned rows in `wp_options` on uninstall. Also switched to `$wpdb->prepare()` + `$wpdb->esc_like()`.
- `Dashboard::render_safe_mode()` self-exclusion filter now correctly matches `tahhan-conflict-detective/tahhan-conflict-detective.php` — was checking the old slug `conflict-detective/conflict-detective.php`, causing Conflict Detective itself to appear in the Safe Mode plugin toggle list.

### Changed
- `readme.txt` changelog updated with condensed entries for v2.2.0 through v2.5.0 to keep the WordPress.org plugin page in sync.

---

## [2.5.0] — 2026-06-04

### Changed
- All plugin-specific prefixes standardised to `tahcd_` / `TAHCD_` to satisfy WordPress.org uniqueness requirements:
  - Constants: `CD_VERSION` → `TAHCD_VERSION`, `CD_PLUGIN_DIR` → `TAHCD_PLUGIN_DIR`, `CD_PLUGIN_URL` → `TAHCD_PLUGIN_URL`, `CD_PLUGIN_FILE` → `TAHCD_PLUGIN_FILE`, `CD_MIN_PHP` → `TAHCD_MIN_PHP`, `CD_MIN_WP` → `TAHCD_MIN_WP`
  - AJAX action hooks: `pcd_run_scan`, `pcd_clear_log`, `pcd_safe_mode_toggle`, `pcd_safe_mode_toggle_plugin` → `tahcd_*`
  - Nonce action: `pcd_nonce` → `tahcd_nonce`
  - User meta keys: `_pcd_safe_token`, `_pcd_disabled_plugins` → `_tahcd_safe_token`, `_tahcd_disabled_plugins`
  - Cookie name: `pcd_safe_mode` → `tahcd_safe_mode`
  - DB option keys: `pcd_db_version`, `pcd_prev_version_` → `tahcd_db_version`, `tahcd_prev_version_`
  - Script/style handle: `pcd-admin` → `tahcd-admin`
  - Localised JS data object: `pcdData` → `tahcdData`
  - All `phpcs:ignore NonPrefixedConstantFound` comments removed — now properly prefixed.

---

## [2.4.0] — 2026-06-04

### Changed
- Plugin renamed to **Tahhan Conflict Detective** (slug: `tahhan-conflict-detective`) for WordPress.org compliance.
- PHP namespace changed from `PluginConflictDetector` to `TahhanConflictDetective` across all files.
- Text domain changed from `conflict-detective` to `tahhan-conflict-detective` throughout.
- `Contributors` field updated to `mustafatahhan` in `readme.txt`.
- Debug log clear handler switched from `file_put_contents()` to `WP_Filesystem()->put_contents()`.

---

## [2.3.1] — 2026-06-03

### Fixed
- **Critical — infinite recursion crash:** `Safe_Mode::maybe_filter_active_plugins()` called `get_option('active_plugins')` which re-triggered the `pre_option_active_plugins` filter it was already inside, causing a stack overflow that crashed the entire site. Fixed by reading directly from `$wpdb` instead of `get_option()`.

---

## [2.3.0] — 2026-06-03

### Changed
- GitHub Actions workflow: all third-party action references pinned to immutable SHA digests (supply-chain security hardening).
- Code cleanup: removed orphan comments, fixed `usort` indentation in `class-dashboard.php` and `class-error-log.php`.

---

## [2.2.0] — 2026-06-03

### Added
- Safe Mode tab fully functional: **Start / Stop** button now triggers AJAX and reloads the page on success.
- Safe Mode inactive state: card with header, description, numbered how-to steps, and a **Start Safe Mode** button.
- Safe Mode active state: amber banner outside the card showing disabled-plugin count and a **Stop Safe Mode** button, followed by the plugin toggle list.
- `safeModeLoading` and `safeModeStop` localised JavaScript strings for button feedback during AJAX calls.
- CSS: `.pcd-safe-mode-banner`, `.pcd-safe-mode-banner__body`, `.pcd-btn-stop`, `.pcd-safe-mode-steps`, `.pcd-safe-mode-count`.

### Fixed
- **Architecture: Safe Mode AJAX handler never registered** — `Safe_Mode::init()` was registered via `plugins_loaded` at priority 1 inside `Plugin::init()`, which itself ran at priority 5. By the time `Plugin::init()` ran, priority 1 had already fired. Fixed by calling `Safe_Mode::init()` directly at file-load time outside the Plugin class.
- **Architecture: `Database::maybe_upgrade()` never ran** — same root cause. Now registered at priority 0 at file-load time.

---

## [2.1.4] — 2026-06-03

*Superseded by v2.2.0 the same day — all fixes are included in v2.2.0.*

---

## [2.1.3] — 2026-06-03

### Fixed
- Translators comment moved inside `sprintf()` call to sit directly above `_n()` in `class-conflict-scanner.php` (WordPress.WP.I18n.MissingTranslatorsComment).
- `phpcs:ignore` for `EscapeOutput.OutputNotEscaped` corrected to the full sniff name with double-dash separator in `class-dashboard.php`.
- All `phpcs:ignore` annotations for `$wpdb->query()` `DROP TABLE` consolidated onto the same line in `class-database.php`.

---

## [2.1.2] — 2026-06-03

### Fixed
- Translators comments added to all `__()` and `_n()` calls with placeholders (WordPress.WP.I18n).
- Ordered placeholders `%s` → `%1$s`, `%2$s`, `%3$s` in `class-health-scan.php`.
- Unescaped integers wrapped with `absint()` in `class-dashboard.php` and `class-wizard.php`.
- `phpcs:ignore` sniff names corrected for WP_Filesystem bypass in `class-error-log.php`.
- Direct `$wpdb` query `phpcs:ignore` comments added with justification throughout.

---

## [2.1.1] — 2026-06-03

### Added
- `languages/index.php` — standard WordPress silent-guard file; replaces hidden `.gitkeep` (not permitted by WordPress.org).
- GitHub Actions workflow for automatic WordPress.org SVN deployment on release (strips `v` prefix from tag via `${GITHUB_REF_NAME#v}`).
- `.wordpress-org/` directory for plugin page assets (banner, icon, screenshots).

### Changed
- Plugin renamed **Conflict Detective → Tahhan Conflict Detective** for WordPress.org uniqueness compliance.
- Menu position changed from `65` to `65.1` to avoid collision with the WordPress core Plugins menu.
- `Tested up to` set to `6.7` at initial WordPress.org submission.

### Fixed
- Safe Mode AJAX: `plugin_file` validated against `get_plugins()` before storing in user meta.
- JavaScript: all UI strings moved to `tahcdData` via `wp_localize_script` — no hardcoded English in JS.
- Conflict Wizard: last emoji replaced with `dashicons-warning`.
- LICENSE: full GPL-2.0-or-later text with "or any later version" clause.
- Navigation docs: corrected to reflect top-level admin menu (not under Tools).

---

## [2.1.0] — 2026-06-03

### Added
- WordPress Dashicons throughout the entire admin UI — no emoji, no custom icon fonts.
- `Database::tables_exist()` helper for lightweight DB guard.
- Self-repair guard in `render_dashboard()` — missing tables are recreated automatically on every request.
- Automatic CSS & JS cache-busting via `filemtime()`.

### Changed
- Full-width layout — `.pcd-wrap` fills the entire `#wpcontent` area (no max-width constraint).
- Dashboard grid — single `.pcd-dash-grid` container; fixes the half-empty page layout bug.
- Stat card icons — per-state dashicon with correct brand colour; background box removed.
- Tab navigation — underline style with per-tab dashicon.
- Conflict Wizard — dashicons replace emoji; CSS `::before` dots replace inline emoji.
- `plugins_loaded` priority for `Database::maybe_upgrade()` lowered to `0`.

### Fixed
- `SHOW TABLES LIKE` uses `$wpdb->prepare()` + `$wpdb->esc_like()` — prevents SQL wildcard issues.
- Database tables auto-created on FTP / manual deployments (no activation hook required).

---

## [2.0.0] — 2026-06-02

### Added
- **Conflict Scanner** — confidence score 0–100 %; detected conflicts stored in `{prefix}cd_conflicts`; one-click **Mark Resolved**.
- **Safe Testing Mode** — cookie-isolated admin-only plugin toggle; visitors are completely unaffected; 32-byte signed token stored in user meta.
- **Conflict Wizard** — 7 symptom categories; automatic analysis of recent changes and error log; tailored action plan.
- New database table `{prefix}cd_conflicts`; `SCHEMA_VERSION` bumped to `2`.

---

## [1.0.0] — 2026-06-02

### Added
- **Dashboard** — system overview, active plugins, recent changes, recent errors (top-level admin menu `Conflict Detective`).
- **Error Log Viewer** — reads `debug.log` + server `error_log`; plugin attribution per entry; filter bar (Fatal / Warning / Notice / Deprecated).
- **Change History** — audit trail for every plugin activation, deactivation, update, and deletion; version diffs.
- **Health Scan** — duplicate functionality detection, known incompatibilities, outdated plugins, theme file checks, server configuration checks.
- Database tables: `{prefix}cd_plugin_changes`, `{prefix}cd_errors`, `{prefix}cd_scans`. Schema version `1`.
- Clean uninstall via `uninstall.php`; PHP version guard; `declare(strict_types=1)` throughout.

---

[Unreleased]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.9.0...HEAD
[2.9.0]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.8.0...v2.9.0
[2.8.0]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.7.0...v2.8.0
[2.7.0]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.6.6...v2.7.0
[2.6.6]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.6.5...v2.6.6
[2.6.5]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.6.4...v2.6.5
[2.6.4]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.6.3...v2.6.4
[2.6.3]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.6.2...v2.6.3
[2.6.2]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.6.1...v2.6.2
[2.6.1]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.6.0...v2.6.1
[2.6.0]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.5.2...v2.6.0
[2.5.2]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.5.1...v2.5.2
[2.5.1]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.5.0...v2.5.1
[2.5.0]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.4.0...v2.5.0
[2.4.0]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.3.1...v2.4.0
[2.3.1]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.3.0...v2.3.1
[2.3.0]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.2.0...v2.3.0
[2.2.0]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.1.4...v2.2.0
[2.1.4]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.1.3...v2.1.4
[2.1.3]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.1.2...v2.1.3
[2.1.2]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.1.1...v2.1.2
[2.1.1]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.1.0...v2.1.1
[2.1.0]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/compare/v1.0.0...v2.0.0
[1.0.0]: https://github.com/Tahhan-nl/Tahhan-Conflict-Detective/releases/tag/v1.0.0
