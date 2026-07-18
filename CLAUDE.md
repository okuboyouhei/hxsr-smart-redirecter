# HXSR — Smart Redirecter: AI Reference

Part of the **HX Series** (WAHX stack: WordPress + Alpine.js + htmx + HX Series).

For full API reference, see `ai-reference.md`.
For LLM-optimized summary, see `llms.txt`.

## Architecture

Two custom tables:

| Table | Purpose |
|-------|---------|
| `{prefix}hxsr_links` | Slug definitions, redirect target (type + value), memo, access count |
| `{prefix}hxsr_schedules` | Scheduled redirect entries per link |

### redirect_type (core concept)

| type | stored value | resolved at runtime via |
|------|-------------|------------------------|
| `url` | absolute URL | as-is |
| `post` | post ID | `get_permalink()` |
| `media` | attachment ID | `wp_get_attachment_url()` |

`post` / `media` store IDs, not URLs — so links survive domain/path differences
between staging and production. Resolution happens in `hxsr_resolve_url()`.

## Key files

| File | Role |
|------|------|
| `hxsr-smart-redirecter.php` | Plugin entry, constants, activation, cron (init hook), db upgrade (plugins_loaded) |
| `includes/db.php` | All DB access + type sanitizers + URL resolution |
| `includes/redirect.php` | `template_redirect` hook — lazy schedule apply + 302 |
| `includes/admin.php` | Top-level admin menu (dashicons-randomize, position 31), script enqueue |
| `includes/ajax.php` | CRUD Ajax + post search |
| `includes/ajax-schedules.php` | Schedule list fetch (with display labels) |
| `includes/qr.php` | QR PNG generation (external API + GD serial overlay) |
| `includes/markdown.php` | Markdown export + `hxsr_after_save` action |
| `templates/admin-page.php` | Admin UI (Alpine.js) |
| `assets/js/admin.js` | Alpine.js component (`hxsrApp()`) |
| `uninstall.php` | Drops tables and options on uninstall |

## Redirect flow

1. `template_redirect` fires (priority 1)
2. Parse `REQUEST_URI` → match `/{prefix}/{slug}/`
3. Look up slug in `hxsr_links`
4. **Lazy schedule apply**: `hxsr_apply_due_schedules( $link_id )` — due schedules are applied on access, then link is re-fetched (hourly cron alone would lag up to 59 min)
5. Increment `access_count` (no IP stored) — skipped when the visitor is a logged-in admin (`manage_options`), so self-testing clicks don't pollute the count. Resettable via `hxsr_reset_count()`.
6. Resolve URL by `redirect_type` — unresolvable (deleted post etc.) → no redirect (404)
7. `wp_redirect( $url, 302 )` + `exit`

## Schedule flow

- Schedules stored in `hxsr_schedules` with `applied=0` and their own `redirect_type`
- Applied two ways: lazily on link access (accurate) + hourly cron backstop (`hxsr_cron_apply_scheduled`)
- Apply = copy `redirect_type` + `redirect_url` onto `hxsr_links`, set `applied=1`

## HX Bridge (HXMD)

HXSR fires `do_action( 'hxsr_after_save', $link, $schedules, $markdown )` on every link save.
HXMD subscribes to this hook via `class-hxmd-hxsr-bridge.php` (HXMD v1.5.0+) and calls `HXMD_DB::save_log()`.
Same direction as HXFE/HXRV bridges: **the producing plugin fires, HXMD listens.**
HXSR never calls HXMD functions directly. Standalone `.md` download works without HXMD.

## QR generation

Uses `api.qrserver.com` via `wp_remote_get()` — **admin-only, disclosed in readme.txt "External services"**.
Visitors never trigger external requests.
If serial requested and GD available: composite `SN:NNNNNN` text bar under the QR.
GD unavailable → plain PNG without serial.

## Categories (v0.2.0)

- Tag-style: multiple free-form categories per link, no separate table
- Stored in `hxsr_links.categories` as `,catA,catB,` — **leading/trailing commas are load-bearing**:
  they let `LIKE '%,春,%'` match "春" exactly without false-matching "春フェア"
- Commas are stripped from category names on save (they are the delimiter)
- **The column MUST be `TEXT NULL`, never `TEXT NOT NULL`.** Adding a NOT NULL column to an
  existing table fails with "Cannot add a NOT NULL column with default value NULL" on
  SQLite and MySQL strict mode — the upgrade silently doesn't add the column and the whole
  feature is dead for existing users. New installs would work, upgrades wouldn't. Caught in testing.
- Read side tolerates NULL: `hxsr_parse_categories( ?string )`, `$link->categories ?? ''`
- `hxsr_get_links()` uses **one fixed SQL string with flag guards** (`%d = 0 OR ...`), not a
  dynamically built WHERE clause. A string-concatenated WHERE — even when every fragment is a
  hardcoded literal — trips `InterpolatedNotPrepared` and `UnescapedDBParameter` in Plugin Check,
  and silencing a *security* sniff with phpcs:ignore looks bad to WP.org reviewers. With the flag
  pattern the SQL is literal, the placeholder count is constant, and unused conditions
  short-circuit to true. Verified identical behaviour across 10 filter combinations.
- Filter param is `hxsr_cat` (prefixed, per the reserved-param rule below)

## dbDelta rules (learned the hard way)

- `PRIMARY KEY  (id)` — TWO spaces required between PRIMARY KEY and definition
- No `DEFAULT CURRENT_TIMESTAMP` / `ON UPDATE` on DATETIME — timestamps set in PHP via `current_time('mysql')`
- Schema upgrades: `hxsr_maybe_upgrade()` on `plugins_loaded` compares `hxsr_db_version` option (HXMD pattern)

## Plugin Check learnings (v0.1.0)

- Table names in queries: use `%i` identifier placeholder (WP 6.2+) — silences `PluginCheck.Security.DirectDB.UnescapedDBParameter` the right way, no phpcs:disable needed
- `wp_redirect` (not `wp_safe_redirect`) is intentional: external URLs are the core feature; justified with phpcs:ignore + comment. Destinations are admin-only (`manage_options`) and sanitized at save
- No `Domain Path` header, no `load_plugin_textdomain()` — WP.org auto-loads translations since 4.6
- `Requires at least: 6.3` — floor set by `'strategy' => 'defer'` in script registration (6.3) and `%i` placeholder (6.2)
- `unexpected_markdown_file` WARNINGs for CLAUDE.md / ai-reference.md are accepted — AI docs bundling is an HX Series signature (all prior HX plugins passed review with them)
- Template vars assigned inside included templates need the `hxsr_` prefix (PrefixAllGlobals sees them as global scope)

## wpdb error output vs AJAX JSON (v0.1.10 — learned the hard way)

- On `WP_DEBUG_DISPLAY`-enabled sites (common on local dev like Local by Flywheel), a
  failed query (e.g. UNIQUE constraint on slug) makes `$wpdb` `echo` a raw HTML error
  block immediately, BEFORE `wp_send_json_error()` runs. That HTML prepends the JSON
  body, so `res.json()` on the frontend throws and the error message never renders —
  looks like "nothing happens" to the user with no visible cause.
- Any DB write path that can fail on an EXPECTED condition (duplicate key, etc., not a
  real bug) should wrap the query in `$wpdb->suppress_errors( true )` / restore-after,
  so the AJAX JSON response stays clean. Real bugs still surface via debug.log
  (suppress_errors doesn't disable logging, only the direct echo).
- Symptom signature to watch for: "form validation ran, values look right in devtools,
  but the error message just doesn't show" → check for a wpdb echo racing the JSON.

## Inline styles vs stylesheet (v0.1.8 — learned the hard way)

- Never mix `style=""` attributes with CSS-class-based layout fixes on the same elements.
  v0.1.7 fixed `.hxsr-sched-row { align-items }` in the stylesheet but individual child
  divs still carried inline `style="display:flex; gap:4px"` etc. — competing sources of
  truth meant CSS-only fixes had inconsistent, hard-to-predict effect.
- Rule going forward: ALL layout in `templates/admin-page.php` goes through `.hxsr-*`
  classes in `admin.css`. Zero `style=""` attributes in the template. If a one-off
  width/margin is needed, add a small utility class (`.hxsr-mt-8`, `.hxsr-input-slug`, …)
  rather than reaching for inline style.

## GD compositing (v0.1.4 — broke once, fixed)

- Allocate colors on the DESTINATION image (truecolor), never the source: `imagecolorallocate()` on a palette PNG returns a palette index, which read as a truecolor int ≈ black → "black bar, black text" = invisible serial
- api.qrserver.com returns palette PNGs, so this bites exactly here

## Alpine loading (v0.1.0 — broke once, fixed)

- **Alpine MUST depend on the plugin JS, not the other way around** (HXMD-proven pattern):
  `hxsr-admin` (defer, no deps) → `hxsr-alpine` (defer, deps: `hxsr-admin`)
- Inverted deps (admin.js depends on alpine) break: WP's strategy resolver strips `defer` from a deferred script when a blocking dependent exists → Alpine initializes before `hxsrApp` is defined → every `x-show` renders `display:none`, every `x-text` is empty (whole admin page appears blank)
- Symptom signature: Alpine ran (radio `name` attrs auto-added) but component scope is empty → check script order first
- htmx is NOT bundled: HXSR's admin uses plain `fetch()`, visitors get zero JS (redirects are server-side)

## Options

| Option | Default | Description |
|--------|---------|-------------|
| `hxsr_prefix` | `go` | URL prefix segment |
| `hxsr_db_version` | (version) | Schema version for dbDelta re-run |

## Security checklist

- All Ajax handlers: `check_ajax_referer()` + `current_user_can('manage_options')` (media helper: `upload_files`)
- Input: `sanitize_text_field`, `esc_url_raw`, `sanitize_textarea_field`, `absint` for IDs
- Output: `esc_html`, `esc_url`, `esc_attr` — JSON in HTML attributes uses `esc_attr( wp_json_encode() )`, NEVER `esc_js`
- Slug/prefix validation: `/^[a-zA-Z0-9\-_]+$/`
- redirect_type allowlist: `url` / `post` / `media`
- No IP logging
- Uninstall drops all data (tables + options)

## Release procedure

1. Bump version in: `hxsr-smart-redirecter.php` (header + `HXSR_VERSION`), `readme.txt` (Stable tag + changelog)
2. Update `ai-reference.md`, `llms.txt`, `CLAUDE.md` if needed
3. Run Plugin Check (target: 0 ERRORs)
4. Build ZIP (exclude: `.git`, `node_modules`, `tests/`)
5. SVN: `cp -r ~/Downloads/hxsr-smart-redirecter/* ~/hxsr-svn/trunk/`
6. `svn add trunk/* --force && svn copy trunk tags/x.x.x && svn commit -m "Release vx.x.x" --username youheiokubo`
7. GitHub: push + tag
