# Changelog — Tahhan Conflict Detective

All notable changes are documented here.  
Full developer changelog: [CHANGELOG.md](../CHANGELOG.md) at the repository root.

---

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
- `Error_Log::tail()` — `fread()` return value now checked; previously a read error returned `false`, which PHP coerced to the string `"false"` and prepended to the buffer, injecting garbage into parsed log entries.
- `Conflict_Scanner::get_recent_changes()` — `$wpdb->get_results()` can return `null` on DB failure; the `array` strict return type would throw a `TypeError`. Now guarded with `is_array() ?: array()`.
- `Dashboard::render_dashboard()` — `strtotime( $culprit['changed_at'] )` now guarded with `?: 0`; a corrupt timestamp would previously cause `date_i18n()` to display the Unix epoch date "01-01-1970".
- `Dashboard::render_scanner()` — same `strtotime()` false-guard added for `$suspect['changed_at']`.

### Performance
- `Dashboard::render_dashboard()` — `Error_Log::get_entries()` and `Change_History::get_recent()` were each called twice (once for 5 entries to display, once for 500 to count). Both are now called once for 500 entries; the first 5 are sliced for display. Eliminates one log-file parse and one DB query on every dashboard load.

---

## [2.6.5] — 2026-09-14

### Fixed
- `Safe_Mode::ajax_toggle_plugin()` — hardcoded `'Forbidden'` string now wrapped in `__()` for translatability; was missed in the v2.6.3 audit.
- `Dashboard::ajax_clear_log()` — added missing `return` after `wp_send_json_error()` when the log file does not exist; execution would otherwise fall through to `wp_send_json_success()`.
- `Dashboard::ajax_clear_log()` — added missing `return` after `wp_send_json_error()` when `put_contents()` fails.
- `Cron_Monitor::ajax_run_cron_event()` — added missing `return` after `wp_send_json_error()` for the unknown-hook validation path; without it `run_event()` would execute despite the error response already being sent.

---

## [2.6.4] — 2026-08-26

### Fixed
- `Database::install()` — `cd_ajax_log.created_at` schema now includes `DEFAULT CURRENT_TIMESTAMP`; a raw INSERT without an explicit timestamp value no longer fails under MySQL strict mode.
- `Database::install()` — `cd_conflicts.changed_at` changed from `NOT NULL` to `DEFAULT NULL`; prevents strict-mode INSERT failure when the column is omitted.
- `Database::drop_tables()` — now also deletes the `tahcd_main_table_exists` transient on uninstall, removing the orphaned option row that would otherwise linger in `wp_options`.
- `Database::tables_exist()` — now checks both `cd_plugin_changes` (schema v1) and `cd_ajax_log` (schema v3); previously only `cd_plugin_changes` was checked so a partial install where Phase 3 tables were missing went undetected.
- `Health_Scan::run()` — `$wpdb->insert()` return value is now checked; a `db_error` flag is set in the returned result array on failure instead of silently discarding the error.
- `Health_Scan::run()` — `scanned_at` in the returned result array now uses the same UTC timestamp written to the database; previously it used `current_time('mysql')` (local time) while the DB row held UTC, causing a timezone mismatch when callers compared the returned timestamp to stored records.
- `Health_Scan::scan_theme()` — `get_site_transient('update_themes')` return value now guarded with `is_object()` before property access, preventing a PHP warning when the transient is corrupt or not yet populated.
- `Health_Scan::scan_server()` — `get_site_transient('update_core')` return value now guarded with `is_object()` before property access.
- `Change_History::get_recent()` — returns an empty array instead of `null` when `$wpdb->get_results()` fails; prevents type errors in callers that iterate the result.
- `Change_History::on_update()` — option key for the previous-version baseline now uses `md5($plugin)` instead of `sanitize_key($plugin)`; `sanitize_key()` strips `/` and `.` from the plugin path, causing two different plugins to map to the same option key and corrupt each other's baseline.
- `Change_History::write()` — now returns `bool` (was `void`) so callers can check whether the DB insert actually succeeded.
- `Change_History::on_update()` — `update_option()` for the version baseline is now called only when `write()` returns `true`; previously the baseline was advanced even when the audit-log insert failed, leading to a missing record with an incorrect "previous version" on the next update.

---

## [2.6.3] — 2026-08-03

### Fixed
- `Health_Scan::scan_plugins()` — `get_site_transient('update_plugins')` return value now guarded with `is_object()` before property access, preventing a PHP 8.x warning when the transient is not yet populated.
- `Dashboard::ajax_clear_log()` — `WP_Filesystem()` return value checked before calling `put_contents()`; returns a JSON error on FTP/SSH filesystem environments instead of a fatal error.
- `Ajax_Monitor::insert_log()` — `created_at` now stored as UTC via `current_time('mysql', true)`; was using local WordPress time, causing time-correlation errors on non-UTC sites.
- `Safe_Mode::verify_token()` — result cached with a static variable to prevent a duplicate DB query when both `maybe_filter_active_plugins()` and `is_active()` run in the same request.
- `Change_History::on_delete()` — now reads plugin name and version before deletion (`delete_plugin` fires before files are removed); was incorrectly falling back to `basename()` with a wrong comment.
- `Change_History::read_plugin_data()` — path is validated via `realpath()` to ensure it remains within `WP_PLUGIN_DIR`; prevents path-traversal on plugins with unusual relative paths.
- `Error_Log::attribute_to_plugin()` — `get_plugins()` call cached with a static variable; eliminates N+1 calls when the method is invoked once per log entry.
- `Conflict_Scanner::score_plugin()` — `strtotime()` return value validated; an invalid timestamp now returns zero confidence instead of polluting the score with epoch-based arithmetic.
- `Conflict_Scanner::build_reason()` — `strtotime()` call guarded with `?: 0` fallback.
- `Ajax_Monitor::on_ajax_shutdown()` — `$ajax_start` reset to `null` after logging to prevent a duplicate entry if the shutdown function fires more than once.
- `Database::maybe_upgrade()` — `SHOW TABLES` existence check cached with a 1-hour transient, eliminating a raw DB query on every page load during normal operation.
- `uninstall.php` — multisite installations now iterate all sub-sites via `switch_to_blog()` / `restore_current_blog()` so tables on sub-sites are also removed on plugin delete.
- `Cron_Monitor::get_events()` — `$schedules[$key]['display']` access guarded with `isset()` to handle custom schedules that omit the `display` key.
- `Interaction_Map::slug_from_basename()` — `str_replace('.php', …)` replaced with a trailing-extension-only removal to handle plugin filenames that contain `.php` mid-name.
- `Wizard::render_step2()` — `usort` comparator now uses `<=>` spaceship operator instead of integer subtraction, preventing overflow on 32-bit PHP.

### Security
- `Wizard::get_advice()` — plugin name interpolated into HTML advice string now escaped with `esc_html()` before `sprintf()`.
- All AJAX handlers — hard-coded `'Forbidden'`, `'Invalid plugin.'`, `'Unknown plugin.'` error strings now passed through `__()` for consistency and translatability.
- All AJAX capability-check guards — explicit `return` added after `wp_send_json_error()` for code-flow clarity.

---

## [2.6.2] — 2026-06-16

### Security
- Safe Mode plugin path now validated with `plugin_basename()` (was `sanitize_text_field()`) — prevents path traversal before the `get_plugins()` whitelist check.
- AJAX monitor reads action from `$_POST` instead of `$_REQUEST` — prevents a crafted cookie from affecting log entries.
- All early-exit AJAX error responses now include explicit `return` statements.

### Fixed
- `filemtime()` for CSS/JS assets wrapped in `file_exists()` guard.
- Change History DB row properties use null-coalescing to prevent PHP notices.
- `strtok()` replaced with stateless `explode()` in Error Log file attribution.
- Health Scan issue count guards against non-array scan section returns.

### Changed
- Wizard symptom labels are now translatable (moved to `symptoms()` method).
- "Plugin:" label in Error Log Viewer is now translatable.

---

## [2.6.1] — 2026-06-16

### Changed
- `Tested up to` bumped to WordPress 7.0.

---

## [2.6.0] — 2026-06-16

### Added
- **Performance Monitor** tab — per-plugin load time, memory delta, DB query count. Fast / Slow / Heavy badges. 5-minute transient cache, refreshable on demand.
- **Cron Monitor** tab — full WP-Cron event list with next run time, overdue detection (red), and a validated **Run Now** button per event.
- **AJAX / REST Monitor** tab — logs slow calls (> 500 ms) to `{prefix}cd_ajax_log`. Filter: All / AJAX / REST / Slow. Auto-trims to 500 rows.
- **Plugin Interaction Map** tab — ecosystem clusters (WooCommerce, Elementor, Yoast SEO, Jetpack, ACF, Gravity Forms, and more) plus `Requires Plugins` dependency reading.
- New database table `{prefix}cd_ajax_log`. Schema version → 3.
- Professional banner redesign.

### Security
- Cron Run Now validates hook against live schedule before execution.
- AJAX monitor reads `$_SERVER` directly (not `$GLOBALS['_SERVER']`).
- `get_entries()` selects only required columns (no `SELECT *`).
- All new `render()` methods guarded by `current_user_can('manage_options')`.

---

## [2.5.2] — 2026-06-11

### Fixed
- `Safe_Mode::maybe_filter_active_plugins()` direct DB query now wrapped in `wp_cache_get / wp_cache_set` — resolves Plugin Check `DirectDatabaseQuery.NoCaching` warning.
- Raw SQL replaced with `$wpdb->prepare()` for the `active_plugins` lookup.

---

## [2.5.1] — 2026-06-11

### Fixed
- Uninstall routine now correctly deletes `tahcd_prev_version_*` options (was using the stale `pcd_prev_version_` prefix, leaving orphaned rows in `wp_options`).
- Safe Mode plugin list no longer shows Conflict Detective itself (self-exclusion filter was checking the old slug `conflict-detective/conflict-detective.php`).

---

## [2.5.0] — 2026-06-04

### Changed
- All plugin-specific prefixes standardised to `tahcd_` / `TAHCD_` (constants, AJAX actions, nonce, user meta, cookie, option keys, script handle, JS data object).

---

## [2.4.0] — 2026-06-04

### Changed
- Plugin renamed to **Tahhan Conflict Detective** (slug: `tahhan-conflict-detective`).
- Namespace → `TahhanConflictDetective`. Text domain → `tahhan-conflict-detective`.
- Debug log clear handler uses `WP_Filesystem()->put_contents()` instead of `file_put_contents()`.

---

## [2.3.1] — 2026-06-03

### Fixed
- Critical infinite recursion crash in `maybe_filter_active_plugins()` — calling `get_option()` inside `pre_option_active_plugins` caused a stack overflow. Fixed by reading directly from `$wpdb`.

---

## [2.3.0] — 2026-06-03

### Changed
- GitHub Actions: all action references pinned to immutable SHA digests.
- Code cleanup in `class-dashboard.php` and `class-error-log.php`.

---

## [2.2.0] — 2026-06-03

### Added
- Safe Mode Start / Stop fully functional via AJAX.
- Redesigned Safe Mode UI: inactive card + active amber banner.

### Fixed
- Safe Mode AJAX handler and `Database::maybe_upgrade()` were never registered (wrong `plugins_loaded` priority). Both now called at file-load time.

---

## [2.1.1] — 2026-06-03

### Fixed
- Plugin slug validated against `get_plugins()` before storing in user meta.
- All JS UI strings moved to `wp_localize_script`.
- Menu position `65` → `65.1` (avoids collision with WordPress core Plugins menu).

---

## [2.0.0] — 2026-06-02

### Added
- Conflict Scanner with confidence percentage (0–100 %) and one-click Mark Resolved.
- Safe Testing Mode — cookie-isolated admin-only plugin toggle; visitors unaffected.
- Conflict Wizard — 7 symptom categories, automatic analysis, tailored action plan.
- Database table `{prefix}cd_conflicts`. Schema version → 2.

---

## [1.0.0] — 2026-06-02

### Added
- Dashboard — system overview, active plugins, recent changes, recent errors.
- Error Log Viewer — reads `debug.log` + server `error_log`; plugin attribution; filter bar.
- Plugin Change History — full audit trail with version diffs.
- Health Scan — duplicate plugins, incompatibilities, outdated plugins, theme + server checks.
- Database tables: `{prefix}cd_plugin_changes`, `{prefix}cd_errors`, `{prefix}cd_scans`. Schema version 1.
