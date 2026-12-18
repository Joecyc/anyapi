# AnyAPI Changelog

All notable changes to this plugin will be documented in this file.

---

## [Unreleased]

---

## [2.1.0] (2026-12-18)

### Added
- Orders can now be logged to a connected Google spreadsheet from the Templates page.
- Email messages now have a ready-made Preset and a write-it-yourself Custom mode on Lite; Starter keeps the ready-made message and sees what Lite adds.
- Google connection layer for Starter: connect and disconnect a Google account through AnyAPI remote, with the connection credentials stored on the site.
- Slack connection for Starter: connect a Slack workspace from the settings page and disconnect it again, with the workspace name shown on the card. Disconnecting revokes the token with Slack and removes it from the site either way.
- Slack default channel: after connecting, pick a default channel from your workspace's public channels on the settings card, change it later, and refresh the list when you create a new channel. The list is kept for 12 hours, and a failed refresh leaves your connection untouched.
- The Slack channel list is now loaded as soon as you return from authorizing, so the default channel picker is already filled the first time you see it.
- Disconnecting Slack now also forgets the default channel and the cached channel list, so connecting a different workspace later never inherits a channel from the old one.
- Slack integrations can now pick a channel from a connected workspace instead of pasting a webhook URL. Pasting a webhook stays available for workspaces where app installs are blocked.
- Slack destination for order integrations: send each order's summary to a Slack incoming webhook (https only), set up from the Slack template.
- A Slack channel post that never reaches Slack (timeout, DNS or connection failure) is now retried once, as webhook posts already were.
- Slack refusals are now acted on: a revoked token clears the local connection, a channel that no longer exists is recorded on that integration, and any other error takes the single retry.
- A Slack integration stopped by a lost connection or a missing channel now shows a badge and the reason in the Order Integrations list.
- Channels saved under a workspace this site has left are dropped when a different workspace is connected, instead of failing as if they had been archived.
- Deleting the plugin now revokes the Slack token with Slack and removes it from the site.
- Spreadsheet and email integrations above the plan's limit, for example after a downgrade, are paused instead of fired, and the list shows them as paused and names the one that keeps running.
- Templates page: every template card is labelled Included and shows a usage chip against the plan's limit, with an over-limit state.
- Google connection card: links to up to five earlier spreadsheets are kept, each with the account that owns it; each spreadsheet is named with the moment it was created; a sign-in hint appears when a link may belong to another Google account.
- A spreadsheet that is unreachable or whose access was removed now stays flagged on the card until it is resolved, with the right fix for each: start a new spreadsheet, or reconnect.
### Changed
- AnyAPI now requires PHP 8.0 or later.
- One upgrade window now serves the API key, trigger, JSON filter, email and spreadsheet limits, with every number read from the plan table.
- The Slack connection card's buttons now keep their natural width like the Google card's, because both cards share one class for that rule; the Google card is unchanged.
- The notice on the Google and Slack connection cards now uses one neutral class name, so neither card depends on a class named for the other. The old class names still carry the same styling.
- Spreadsheet integrations now show the spreadsheet they write to, with its tab and columns, in the list instead of an empty endpoint; the filter column reads "—" for email and spreadsheets.
- Email placeholder help no longer claims other placeholders are not replaced, which was wrong on Lite.
- Spreadsheet integrations are now capped at save time by plan (1 on Starter), sharing one cap path with email integrations.
- On the free plan, the upgrade window for the email, spreadsheet and Slack limits now uses the same wording and numbers as the plan comparison.
- On Lite, reaching the email, spreadsheet or Slack integration limit now shows a short note in the wizard with your plan's number instead of an upgrade prompt.
- On Lite, reaching the API key limit now shows a short note with your plan's number on the API Keys page and in the wizard, instead of an upgrade prompt; Starter still opens the upgrade window on the API Keys page.
- The spreadsheet wizard now shows the Standard column set as full-width information instead of a half-width button that looked clickable.
- Orders written to a spreadsheet now record which spreadsheet and when, not just a row number.
- The destination is now decided by how an integration is started: New Integration is always URL / API, and a template brings its own destination, instead of a separate Destination Type choice in the wizard.
- Settings page: the Google connection date is shown in the site timezone and date/time format instead of raw UTC.
- Settings page: Disconnect uses a new reusable outlined button variant, and the Google notice shows distinct success and error states.
- Features list: added the Spreadsheet Log row and removed the stale template-count note from Integration Templates.
- Token exchange debug log: success records url, status and cache seconds (never the body); failure records url, status and the first 500 chars of the body, or the WP_Error code and message.
- Spreadsheet create debug log: success records url, status and the first 500 chars of the response.
- Spreadsheet create failure log row: http_code, api_url and payload now describe the create call instead of the append call; response body truncation raised from 300 to 500 chars.
- Spreadsheet append log row: api_url now includes the valueInputOption and insertDataOption query args that were actually sent.
- Spreadsheet destination debug log: the first-attempt Cron retry now writes the same 'Transient failure — scheduling retry' line as the HTTP path, with http_code and status so 429, 503 and sheet_busy can be told apart.
- With a version of AnyAPI Lite older than 2.0.6, the spreadsheet and Slack limits and the write-your-own-message option use the free plan's values (one spreadsheet, one Slack channel, the ready-made email and Slack messages) until Lite is updated. Email integration limits work as before.
- Debug Mode no longer writes the values of credential-style query parameters (names ending in token, key, secret, signature, sig, password, passwd, pass, pwd, auth or jwt) in destination and redirect URLs to the debug log; they appear as [REDACTED]. Query parameters are not masked in the API Log.
- Corrected the readme: the 2.0.0 changelog no longer lists "Custom HTTP headers per integration" and "HTTP method selection (POST, PUT, PATCH) per integration", which the integration wizard never offered, and three FAQ answers now say integrations send a JSON POST request with Basic Auth or Bearer Token in the standard Authorization header, instead of claiming any HTTP request or authentication method. The 2.0.4 entry about the request method now says it appears in the Dashboard's recent API calls; the API Log page has no method column.
- The Dashboard's first-run panel now shows all four destinations (API or webhook, Google Sheets, Slack, email), says which ones need a connection, and links to Settings and the quick-start guide.
- The fourth Dashboard card now shows your active integrations instead of the number of unique endpoint URLs.
- On the free plan, the Error Type Distribution chart now covers the last 10 calls, matching the log below it.
- The Dashboard header now shows the time the page was last updated.
- The Dashboard setup guide can now be hidden and shown again, and it stays up until your first successful call instead of disappearing as soon as an integration is saved.
- In the setup guide, the Google Sheets and Slack notes now reflect whether each is already connected.
- The Starter Error Type Distribution chart is labelled "Last 10 calls", and calls logged in the same second are now listed in a stable order.
### Fixed
- Google access tokens are now cached slightly shorter than their lifetime, and a rejected spreadsheet write is retried once with a fresh token so no order is skipped.
- Spreadsheet write errors only report the spreadsheet as unreachable when the response says the file is gone or access was removed; other failures show a neutral message.
- An order whose spreadsheet row number could not be read is now flagged so it can be traced.
- Order Integrations list: the row divider now lines up across the whole row instead of breaking into offset segments.
- The Slack settings card now starts on "Choose a channel…" until you save a default channel, so a channel is never shown as chosen when nothing has been saved.
- The AnyAPI menu no longer loads its translations too early, which removes a PHP notice on WordPress 6.7 and later.
- The Slack connection card now ignores a return from authorization that does not belong to the connection you started, so a stale or copied link cannot change the card.
- The Google connection card now ignores a return from authorization that does not belong to the connection you started, so a stale or copied link cannot change the card.
- Editing an integration created from a template no longer drops its template label.
- Editing an integration is no longer blocked by its destination limit; only creating one, or changing its destination, is checked.
- Integrations saved by older versions without a status, filter mode or creation time now fall back to active, basic filtering and an empty date instead of raising notices.
- The Order Integrations list redrawn after a save now matches the first page load (trigger detail line and toggle title).
- Slack webhooks used as a URL destination are now stored masked in the API Log, including when an expert-mode integration stops before sending. Existing log entries are not rewritten.
- In Basic mode with an empty payload, line items, shipping lines, tax lines, fees and coupons are now sent as lists with their details (for example name, quantity and totals for products, rate code and tax total for taxes, code and discount for coupons), including each line's custom fields (meta data). Before, these lines arrived as entries keyed by item ID with no details.
- Upgrade and other primary buttons in dark mode, and the API Log upgrade link, are now easier to read.
- Links in dark mode, such as the Google Sheets and Slack connection links, are now easier to read.
- Dashboard cards no longer report a percentage change when there were no calls yesterday, or 0 ms latency when no call was timed today.
- The Error Type Distribution chart now counts responses outside 2xx, 4xx and 5xx under "Other".
- Several grey, green and link colours on the Dashboard are now easier to read in light and dark mode.
- Dashboard: raised text contrast of the chart total pill, the Updated time, and the setup guide's main button in dark mode.

---

## [2.0.6] (2026-09-17)

### Added
- Settings page now shows Lite's changelog when a Lite update is available.
### Changed
- Upgrade prompts now explain what you gain, instead of naming plan limits.
- Feature list no longer references plans that are not yet available.
### Fixed
- Upgrade links across the plugin now behave consistently.
- Removed an unused internal message that described monthly call limits inaccurately.

---

## [2.0.5] (2026-08-22)

### Added
- New: Integration Templates — pick the Email template to open a prefilled integration wizard right on the Templates page. Slack, Google Sheets and Courier/Logistics API templates available on Lite. (F-11)
- New: failed order integrations now automatically retry once after transient errors (HTTP 429/502/503/504 or connection failures), honoring Retry-After when present. (F-14)
- The API Key form now warns when a value resembling an AnyAPI license key is entered in the token field, pointing users to the License page to reduce activation mis-paste (INC-9 follow-up).
- Order Integrations list: added a Key column and an in-place expandable row per integration showing details (method, auth, full endpoint, filter content); Toggle, Edit, Delete and expand-caret stay in the main row's Actions column. Integrations created from a template are now labeled. (U-12)
- Added: creation timestamp shown in the expanded row (U-12).
### Changed
- Settings: Features list now shows Integration Templates (Starter: 1, Lite+: all 4); added Templates to Quick Navigation. Webhook Receiver hidden until built.
- Settings: Features list now also shows Email Destinations (Starter: 1, Lite: 3, Plus/Agency: unlimited).
- Dashboard: new users now see a "Set up your first integration" panel with a template CTA when they have zero integrations configured; the API log empty state links to Templates too.
- Settings: the Plugin Info card now shows AnyAPI Lite's version and update status when Lite is active.
- Admin header: replaced the text wordmark with the brand icon (red-dot detail, light/dark mode aware); the branded header now appears on every AnyAPI admin page, not just Dashboard.
- Reordered row actions to Toggle/Edit/Delete/Expand (U-12).
- Email destination body now interpolates an allow-listed token map ({{order_summary}}, {{order_id}}), extensible by Lite via the anyapi_email_tokens filter. The order summary is no longer appended unconditionally. (D-33)
- Free plan: email integrations are now created from the Email template; the manual wizard's Email destination opens an upgrade modal offering the template path. (D-33)
- Upgrade modal supports an optional primary action button. (D-33)
- API Log page: rewrote the Starter upgrade prompts (page description, stats blur CTA, search lock, nudge bar) around what Lite unlocks rather than what's missing. (205)
- API Keys page: added a note explaining the key limit when hit, pointing to editing the existing key instead of only upgrading. (205)
- Order integrations: the email destination limit message now mentions editing or removing the existing integration, not just upgrading. (205)
- Settings: Integration Templates note now says the Slack, Google Sheets and Courier API templates are coming soon. (205)
- Dashboard log widget now uses the same upgrade wording as the API Log page. (205)
- Reworked upgrade prompts across Order Integrations, Integration Templates, JSON Filter and API Keys: plainer wording, added email destination limits to the plan comparison, and repositioned unbuilt templates as "coming soon". (205)
- Trigger-locked upgrade modal message now breaks onto two lines for readability. (205)
- API Keys page: replaced the disabled Add button with the shared locked-button pattern; clicking it while at the key limit now opens an upgrade modal instead of doing nothing.
### Fixed
- Hide unbuilt Slack, Google Sheets and Courier API template cards from the Starter Templates page and Settings until they ship (compliance).
- PCP compliance: add direct-file-access (ABSPATH) guard to inc/PlanHelper.php; bump readme.txt "Tested up to" to 7.1.
- Dark mode: Dashboard and Integration Templates page titles are now readable.
- U-8: Dark mode no longer flashes the light theme on page load.
- Expert-mode integrations no longer silently send an empty {} payload when the advanced filter fails to apply; such fires are now logged as errors instead of a false success (F-20).
- Email template: choose Default or Custom inside the wizard; Step 1 now shows email-specific guidance; removed a misleading {{order_id}} hint on the recipient field. (F-11)
- Simplified the Email template to a single one-click prefill (removed the Default/Custom toggle). (F-11)
- Edit button moved back to the main row's Actions column — no longer requires expanding the row first (U-12).
- Fixed: basic-mode filter payload was not displaying in the expanded row (U-12).
- [T-1] Route plugins-list "Get AnyAPI Lite" and "Docs" links through anyapi_utm_url() (new utm_medium=plugins_list).
- [T-1] Fix redirect loop on documentation links: anyapi_utm_url() now normalises the base URL with a trailing slash (also fixes the Dashboard and Settings docs links shipped in 2.0.4).
- [T-1] Fix dead changelog link in the Dashboard version card's version-check-failed state; now points to the wordpress.org changelog.
- [T-1] Fix Docs link being injected into the AnyAPI Lite plugin row; plugin_row_meta now matches on the plugin file instead of meta text.
- Fixed three "API Keys" links using the wrong page slug (anyapi-apikey instead of anyapi_apikey) in the order wizard, Settings, and REST API tester. (205)
- Corrected the upgrade modal's Lite plan comparison: 3 Email Destinations, not unlimited. (205)

---

## [2.0.4] (2026-07-27)

### Architecture

### Added
- API log now stores and displays the response body (first 2KB) for each call, on both the API Log page and the Dashboard's Real-Time API Log widget, making failed integrations self-diagnosable.
- F-17 (backend): Email destination type for Order Integrations — wp_mail dispatch, `{{order_id}}` in To/Subject, preamble + live-order summary (incl. per-item weight/dimensions), Starter cap 1 via `email_destinations`.
- F-17 (UI): Email destination in the integration wizard — destination selector, recipient/subject/preamble fields, email-aware Step 3/summary.
- F-16 (Lite): styles for the response block in the API Log expandable row.

### Changed
- Expanded API log response now caps at 200px with a scrollable box, so long response bodies no longer stretch the table row.

### Removed

### Fixed
- LG-5: Dashboard log widget now shows the real HTTP method (was hardcoded POST).
- F-16 (Lite widget): Dashboard log widget shows Response instead of Payload.
- Order integrations now follow HTTP 3xx redirects correctly, converting to GET on 301/302/303 as required by the HTTP spec. Previously the original method and body were reused on redirect, causing endpoints such as Google Apps Script Web Apps to return a false 400 in the API log even though the request had succeeded.
- F-17 (UI polish): email integrations show recipient in list; summary hides URL-only cards for email; Step 3 description hidden for email; Preamble label renamed to "Intro Message".
- F-17 (UI): email summary now hides URL-only cards ([hidden] vs display:flex).
- F-17: email body decodes HTML entities ($, ×) from WooCommerce formatted totals/dimensions; log shows mailto: recipient instead of an http:// prefix.
- F-17: server-rendered integration list now shows recipient for email destinations after refresh; log stores mailto: recipient.
- F-17: dimensions fallback now shows "—" (was "N/A") to match the weight fallback.

---

## [2.0.3] (2026-07-10)

### Architecture

### Added

- (T-1) UTM tracking on Starter outbound links to anyapiplugin.com — central `anyapi_utm_url()` helper tags PlanHelper's shared upgrade URL (inherited site-wide by the Order API upgrade badge and Upgrade submenu link), the Settings page docs link, and the dashboard.js hardcoded fallback; readme.txt homepage/docs/pricing links tagged; new `settings` UTM medium added. WordPress.org listing links, `admin_url()` links, and remote server calls are excluded by design; plugin-list screen and changelog links deferred to a follow-up.

### Changed

- (U-7) Review banner stat now shows successful automations in the last 7 days instead of cumulative log count.
- (U-7) `shouldShowBanner()` reads the precomputed `should_show` condition from `anyapi_review_conditions` instead of recomputing on every check.
- (U-7) Review banner layout: added top spacing, aligned left/right edges with the header.

### Removed

### Fixed

- (U-7) Review banner now gates on recent success (last 7 days) and a healthy last-24h window, instead of cumulative log count; days-used counts from the first successful call, not plugin activation.
- (U-7) Review banner close button no longer overlaps banner action buttons.
- (U-9) Success Rate Today card shows a neutral state when there are no calls yet today, instead of a false "danger"/red "Check errors" state.

---

## [2.0.2] (2026-06-26)

### Added

- (F-7/P1) `inc/AnyapiDebug.php` — static debug logger class, guarded by `anyapi_debug_mode` option
- (F-7/P1) Settings page: Debug Mode toggle with save/load via `update_option()`
- (F-7/P2) L1–L4 debug log points in `OrderIntegrations::onStatusChange()` (Starter+)
- (F-7/P3) L5–L8 debug log points in `OrderIntegrations::fireIntegration()` (Lite+)
- (F-8) Order API: static payload override — empty payload field sends full WooCommerce order data; a populated payload field sends it as a static JSON string (no variable substitution).

### Changed

- Stripped internal task ID tags ([NEW], [F-7]) from inline comments per Comment Rules.
- Removed wp_options option name references from comments (Rule 1 compliance).

### Fixed

- Order API: page scrolls to top after save; JSON preview refreshes on mode switch.
- Order API: API Logs breadcrumb link corrected to use the right page slug.

### Architecture

- Debug log scope: Starter L1–L4 (trigger/gate/usage); Lite+ adds L5–L10 (payload/filter/HTTP)
- `AnyapiDebug::log( $context, $message, $data )` — token/password excluded; payload/response body truncated 300–500 chars
- F-8 Starter payload override (Design A): empty payload field triggers full WooCommerce order data send; populated payload is sent as static JSON without {{variable}} interpolation. Affects `OrderIntegrations::fireIntegration()` Basic mode path.

---

## [2.0.1] (2026-06-08)

### Added

- Debug Mode toggle in Settings — enable detailed logging for troubleshooting API integrations.
- Debug log points covering the full integration lifecycle: status change detection, trigger matching, authentication, payload building, JSON filtering, and HTTP response.

---

## [2.0.0] (2026-05-03)

### Architecture

- Scheme C separation: Starter PlanHelper = stub (no HMAC); Lite = full PlanHelper + LiteIntegrations filter hooks
- Filter hook system: `anyapi_allowed_triggers`, `anyapi_apply_json_filter`, `anyapi_json_filter_enabled`, `anyapi_render_log_ui`
- PlanHelper load order: Lite priority 5 → Starter priority 10 (class_exists guard)
- Dark mode applies `body.dark-mode` class via `dashboard.js` toggle; all pages share `--anyapi-*` design tokens defined in `dashboard.scss :root`
- `order-api.scss` inherits `--anyapi-*` tokens from `dashboard.scss` only — no local `:root` redeclaration (ensures dark mode propagates when `body.dark-mode` is set)
- Throttle alert bar uses violet/indigo to convey "still running via WP Cron", not orange which implies an error state
- `restapi.js` v2 and `settings.js` v3 had no PHP or JS logic changes; dark mode is CSS-only via `body.dark-mode`
- `apikey.scss` v2 complete token migration — all legacy colour tokens removed, fully `--anyapi-*`
- `settings.scss` v3 complete token migration to `--anyapi-*` system; added `is-throttling` meter state

### Breaking Changes

- `api_key` → `api_key_id` (stores `ak_xxx` reference, NOT raw token)
- Log table unified: `wp_anyapi_log_lite` → `wp_anyapi_log_anyapi`

### Added

- (T1) WP Cron throttle retry: `PlanHelper::canFire()` schedules `anyapi_throttled_fire` when monthly cap exceeded
- (T4c) `isProActivate()` detects both anyapi-lite and anyapi-plus (dual-plugin architecture)
- (T8a) `getRecentLogs()`: Starter static 10-row direct DB query, no anyapi-lite class dependency
- (T8c) `enqueueFiles()`: `anyapi-logs.min.js` enqueued by Lite+ only; Starter uses static PHP log render
- (T8d) `ajaxGetLogs()`: Starter gate returns `upgrade_required`
- (ApiKeyHandler v2) `updated_at` field on all API key records
- (ApiKeyHandler v2) `ajaxList()` — returns safe key list for Order wizard dropdown
- (OrderIntegrationHandler v3) `name`, `http_method`, `headers` fields on integration records
- (OrderIntegrationHandler v3) `migrateRecord()` — auto-upgrades v1 records (`api_key` → `api_key_id`) on read
- (OrderIntegrationHandler v3) `ajaxList()` returns `api_key_id` instead of `api_key`
- (PlanHelper v5) `canFire()` WP Cron throttle, `getJsData()`
- (PlanHelper v6) `allPlans()`, `usedApiKeys()`, `canAccessLogs()`, `canUseJsonFilter()`, `canAddApiKey()`

### Changed

- (T1) `handleOrderStatus()`: per-integration loop delegates monthly cap check to `PlanHelper::canFire()`
- (T1) Throttle loop: `return` → `continue` so remaining integrations are still evaluated independently
- (T1) Removed inline batch throttle block from `handleOrderStatus()`
- (Dashboard v3) `versionCard()` reworked to full-width inline bar (sidebar removed); shown only when new version detected
- (dashboard.js v4) `tableBody` guard moved after dark mode and banner init sections
- (order-api.js v3) Config object renamed: `anyapiIntegration` → `anyapiOrder`
- (order-api.js v3) Form field `api_key` renamed to `api_key_id`
- (order-api.js v3) `state.apiKeyId` now tracks `ak_xxx` reference

### Removed

- (Anyapi.php v2) `setSections()`, `setSettings()`, `loadAddOns()`, `keyInput()`, `restApiInput()`, `restApiRespond()`, `executeRequest()` — legacy methods with no callers
- (Anyapi.php v2) `Views\OrderApi`, `Views\RestApi`, `Views\ApiLog` use statements — classes do not exist in codebase
- (Anyapi.php v2) `$orderApi`, `$restApi`, `$apiLog` instance vars — Views no longer instantiated in Anyapi
- (Anyapi.php v2) Demo sub-pages: Settings UI DEMO, API Key UI DEMO, Order API UI Demo, REST API UI Demo, API Log UI Demo
- (Admin.php) `addAdminNotice()` / `adminMessage()` — decommissioned
- (Admin.php) `getConfig()` message array — only served `addAdminNotice()`, removed with it
- (Dashboard.php v3) `dashboardSideBar()` / `quickLinksCard()` / `documentCard()` / `upgradeCard()` — right column removed
- (Dashboard.php v3) `bottomCard()` / `featureCard()` / `setupKeyTab()` / `keySetting()` / `inputFields()` / `apiKeyTab()` / `orderAPIContent()` / `apiLogContent()` — deprecated methods removed

### Fixed

- (Admin.php) `anyapiReview` nonce moved to `anyapi-dashboard` handle (`anyapi-admin` was not enqueued)
- (Admin.php) `check_ajax_referer`: added required second argument `'nonce'`
- (Anyapi.php v2) `setSubPages()`: removed duplicate `menu_slug` collisions (`_restapi`, `_apilog` were registered twice)
- (Anyapi.php v2) `setSubPages()`: Settings page now uses `'_settings'` slug (was `'_settingspage'`)
- (dashboard.js v4) Dark mode broken on Starter — `tableBody` guard was before dark mode init; Starter has no `#anyapi-logs-body` in DOM
- (OrderIntegrations.php) `handleOrderStatus()`: defensive `WC_Order` instance check for WC versions that may not pass the order object

---

## File-level Version History

### inc/Admin.php

| Tag | Description                                                                               |
| --- | ----------------------------------------------------------------------------------------- |
| T1  | `throttledFire()` — WP Cron hook for throttle retry; `canFire()` queues when cap exceeded |
| T4c | `isProActivate()` — detects anyapi-lite AND anyapi-plus                                   |
| T8a | `getRecentLogs()` — Starter 10-row direct DB query (no anyapi-lite dependency)            |
| T8c | `enqueueFiles()` — `anyapi-logs.min.js` enqueued by Lite+ only                            |
| T8d | `ajaxGetLogs()` — Starter gate returns `upgrade_required`                                 |
| FIX | `anyapiReview` nonce moved to `anyapi-dashboard` handle                                   |
| FIX | `check_ajax_referer` second param `'nonce'` added                                         |
| DEL | `addAdminNotice()` / `adminMessage()` removed                                             |
| DEL | `getConfig()` message array removed                                                       |

### inc/PlanHelper.php (Starter Stub)

**v6** (2026-04-26): Added `allPlans()`, `usedApiKeys()` to fix fatal errors on Settings, API Keys, and Order API pages.

**v5**: Added `canFire()` WP Cron throttle, `getJsData()`.

Stub behavior:

- `currentPlan()` → always `'starter'`
- `currentLimits()` → hardcoded starter limits
- `usedCallsThisMonth()` → DB count from log table
- `setPlan()` / `clearPlan()` → no-op (Lite handles these)
- `canFire()` → monthly limit check only

Filter hooks (registered by Lite when active):

- `anyapi_allowed_triggers` — extends trigger whitelist
- `anyapi_apply_json_filter` — applies advanced/expert filter
- `anyapi_json_filter_enabled` — enables advanced/expert save
- `anyapi_render_log_ui` — renders full AJAX log UI

### inc/AnyapiDebug.php

**v1** (2026-06-05, F-7):

- Static debug logger: `AnyapiDebug::log( $context, $message, $data )`
- Guarded by `get_option( 'anyapi_debug_mode' )` — disabled by default
- L1–L4 log points in `OrderIntegrations::onStatusChange()` (Starter+)
- L5–L8 log points in `OrderIntegrations::fireIntegration()` (Lite+)
- Token/password excluded from log output; payload/response body truncated 300–500 chars

### inc/Anyapi.php

**v2** deletions:

| Method                               | Reason                                                                      |
| ------------------------------------ | --------------------------------------------------------------------------- |
| `setSections()`                      | All callbacks pointed to legacy View methods that no longer exist           |
| `setSettings()`                      | `register_setting()` no longer used; templates use direct PHP render + AJAX |
| `loadAddOns()`                       | Callback for deleted `setSettings()`                                        |
| `keyInput()`                         | Fully commented-out in original; no callers                                 |
| `restApiInput()`                     | Fully commented-out in original; no callers                                 |
| `restApiRespond()`                   | Superseded by `RestApiHandler::ajaxRequest()`                               |
| `executeRequest()`                   | Private helper for `restApiRespond()`; removed with it                      |
| Views `use` statements               | `Anyapi\Views\OrderApi` / `RestApi` / `ApiLog` do not exist in codebase     |
| `$orderApi` / `$restApi` / `$apiLog` | Views no longer instantiated in Anyapi                                      |
| Demo sub-pages                       | 5 demo pages removed from production menu                                   |

Fixes:

- `setSubPages()`: removed duplicate `menu_slug` collisions (`_restapi`, `_apilog` were registered twice)
- `setSubPages()`: Settings now uses `'_settings'` slug (was `'_settingspage'`)

### inc/Controller/ApiKeyHandler.php

**v2** additions vs v1:

- `updated_at` field on every record
- `ajaxList()` — returns safe key list for Order wizard dropdown
- `ajaxSave()` saves `updated_at` on update

Key data structure (`anyapi_wc_apikey`, keyed by `ak_xxx`):

| Field        | Type   | Notes                         |
| ------------ | ------ | ----------------------------- |
| `id`         | string | `'ak_' + uniqid()`            |
| `name`       | string |                               |
| `type`       | string | `'bearer'` \| `'basic'`       |
| `key`        | string | Bearer token; empty for basic |
| `username`   | string | Basic auth only               |
| `password`   | string | Basic auth only               |
| `status`     | string | `'active'` \| `'inactive'`    |
| `created_at` | string | MySQL datetime UTC            |
| `updated_at` | string | MySQL datetime UTC            |

### inc/Controller/OrderIntegrationHandler.php

**v3** breaking change: `api_key` → `api_key_id` (stores `ak_xxx` reference, NOT raw token).

New fields added in v3:

- `name` — integration display name
- `http_method` — `POST` | `PUT` | `PATCH` (default `POST`)
- `headers` — custom header array `[{key, value}]`

New methods in v3:

- `migrateRecord()` — auto-upgrades old records on read
- `ajaxList()` now returns `api_key_id` (not `api_key`)

Integration data structure (`anyapi_wc_orderapi`, keyed by int ID):

| Field               | Type   | Notes                                          |
| ------------------- | ------ | ---------------------------------------------- |
| `id`                | int    | auto-incremented                               |
| `name`              | string | display name                                   |
| `api_url`           | string | HTTPS endpoint                                 |
| `api_key_id`        | string | `ak_xxx` reference or empty                    |
| `payload`           | string | JSON template with `{{variable}}` placeholders |
| `trigger`           | string | watch_orders \| watch_new_orders \| etc.       |
| `http_method`       | string | `POST` \| `PUT` \| `PATCH`                     |
| `headers`           | array  | `[{key: string, value: string}]`               |
| `filter_mode`       | string | `'basic'` \| `'advanced'` \| `'expert'`        |
| `selected_fields`   | array  | field paths for advanced filter                |
| `field_order`       | array  | field display order for advanced filter        |
| `raw_json_override` | string | raw JSON template for expert mode              |
| `status`            | string | `'active'` \| `'inactive'`                     |
| `created_at`        | string | MySQL datetime UTC                             |
| `updated_at`        | string | MySQL datetime UTC                             |

Plan gates:

- Starter: 3 triggers only · 500 calls/month · no JSON filter
- Lite+: all triggers · unlimited · JSON filter OK

### inc/Controller/OrderIntegrations.php

**Changes (T1 task)**:

- `handleOrderStatus()` — removed inline batch throttle block (was lines 95–105)
- `handleOrderStatus()` — per-integration loop delegates to `PlanHelper::canFire()` which handles cap check and Cron retry scheduling
- Loop throttle changed from `return` to `continue` so remaining integrations are still evaluated independently

Supported triggers (9 total):

| Trigger                  | WC Status         | Starter |
| ------------------------ | ----------------- | ------- |
| `watch_orders`           | any status change | ✓       |
| `watch_new_orders`       | pending           | ✓       |
| `watch_pending_order`    | pending (alias)   | —       |
| `watch_processing_order` | processing        | ✓       |
| `watch_on_hold_order`    | on-hold           | —       |
| `watch_completed_order`  | completed         | —       |
| `watch_cancelled_order`  | cancelled         | —       |
| `watch_refunded_order`   | refunded          | —       |
| `watch_failed_order`     | failed            | —       |

### inc/Views/Dashboard.php

**v3** changes:

- (T8b) `logSection()`: Starter static 10 rows + stats blur + Upgrade CTA; Lite+ AJAX UI unchanged
- (FIX) `versionCard()`: full-width inline bar (sidebar removed); shown only when new version detected

Removals:

- `dashboardSideBar()` / `quickLinksCard()` / `documentCard()` / `upgradeCard()` — right column removed
- `bottomCard()` / `featureCard()` / `setupKeyTab()` / `keySetting()` / `inputFields()` / `apiKeyTab()` / `orderAPIContent()` / `apiLogContent()` — deprecated

Retained: `fields()` / `getAuth()` — still called by `settings-apikey.php`

### src/js/dashboard.js

**v4** fix: Dark mode broken on Starter — `if (!tableBody) return` was before dark mode init. Starter's static PHP render has no `#anyapi-logs-body` in DOM, so entire JS bailed out. Fixed by moving `tableBody` guard after dark mode + banner sections.

**v3.1** (T8 Starter Gate): Search/filter disabled for Starter, inline upgrade CTA shown. Backend `ajaxGetLogs()` also gates (double protection).

**v3** core features:

- Dark Mode Toggle — pill v2, `localStorage` persist, `body.dark-mode` class
- Banner Dismiss — close/later/review, AJAX `anyapi_dismiss_review`
- Last Updated — `#update-time` stamp refreshed after every `fetchLogs()`

### src/js/order-api.js

**v4**: Dark mode is CSS-only (`body.dark-mode`), no JS changes. Version bump to track `ui-orderapi.scss` v4.

**v3** changes vs v2:

- Config object: `anyapiIntegration` → `anyapiOrder`
- `api-key-select` value is now `ak_xxx` ID (not raw name string)
- FormData field: `api_key` → `api_key_id`
- Edit mode: `loadIntegration()` fills all form fields back
- Integration list: toggle, delete, edit wired up
- Wizard open/close with cancel guard
- `renderSummary()` shows key name (looked up from `anyapiOrder.api_keys`)
- `state.apiKeyId` tracks selected `ak_xxx` ID

### src/js/apikey.js

**v2**: Dark mode is CSS-only (`body.dark-mode`), no JS changes. Version bumped to track scss v2 update.

### src/js/api-logs.js

**v2.1**: Starter guard in place (`wrap.dataset.plan === 'starter'` returns early). Dark mode is CSS-only. Version bump to track `apilog-v2.php` T8 update.
