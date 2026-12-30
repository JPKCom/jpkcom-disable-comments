# JPKCom Disable Comments – Developer Reference

## Plugin Overview

Globally disables WordPress comment functionality: removes comment and trackback support from all post types, closes comments and pings, hides the admin Comments screen plus the menu and admin-bar entries, keeps the dashboard free of comment counts and moderation lists, 404s the comment feeds, reports zero comments per post, answers the REST API comment endpoints with a 404 for everything except block-editor Notes, and reports `comment_status`/`ping_status` as closed in REST responses. Internal records other plugins store as comments (WooCommerce order notes) stay readable. Notes (comments of type `note`, WordPress 6.9+) and, from WordPress 7.2 on, their emoji reactions (type `reaction`) keep working.

- **Text Domain:** `jpkcom-disable-comments` (used by `esc_html__()` in the feed `wp_die()`; no header declared, defaults to slug)
- **Min PHP:** 8.3 | **Min WP:** 6.9
- **Network:** not network-only (no `Network:` header)

---

## Architecture

```
Main file (jpkcom-disable-comments.php)
├── declare(strict_types=1)
├── Plugin header
├── JPKCOM_DISABLE_COMMENTS_VERSION constant
├── init @ priority 5: boot JPKComGitPluginUpdater
├── jpkcom_disable_comments_close_rest_status()  ← named, function_exists-guarded
├── jpkcom_disable_comments_note_types()        ← named, function_exists-guarded: note (+ reaction on 7.2+)
├── jpkcom_disable_comments_is_note_request()   ← named, function_exists-guarded
├── jpkcom_disable_comments_is_note_query()     ← named, function_exists-guarded
├── jpkcom_disable_comments_public_types()      ← named, function_exists-guarded: types that stay hidden (filter of the same name)
├── jpkcom_disable_comments_is_internal_query() ← named, function_exists-guarded: only internal types named
├── jpkcom_disable_comments_open_internal_post_query() ← named, function_exists-guarded: no type, but a post of a non-viewable type
├── rest_api_init  → attach that filter to rest_prepare_<post_type> for all types
├── wp_loaded      → strip comments/trackbacks support from all post types
├── admin_init     → redirect edit-comments.php
├── comments_open / pings_open  → __return_false        (PHP_INT_MAX)
├── comments_array → __return_empty_array               (PHP_INT_MAX)
├── wp_count_comments   → zeroed count object           (PHP_INT_MAX)
├── comments_pre_query  → [] / 0, short-circuits every query for public comments
├── get_comments_number → __return_zero                   (PHP_INT_MAX)
├── feed_links_show_comments_feed → __return_false
├── template_redirect  → 404 for is_comment_feed() (prio 0)
├── admin_menu     → remove_menu_page( 'edit-comments.php' )
├── admin_bar_menu → remove_node( 'comments' ) (prio 999)
└── rest_pre_dispatch → 404 rest_no_route for non-note requests on /wp/v2/comments* (PHP_INT_MAX, 3 args)
```

---

## Behaviour

| Hook | Type | Effect |
|------|------|--------|
| `rest_api_init` | action | Attaches the REST status rewrite to `rest_prepare_<post_type>` for every post type |
| `wp_loaded` | action | Removes `comments` and `trackbacks` support from every post type, each checked independently |
| `admin_init` | action | Redirects the comments screen to the dashboard |
| `comments_open`, `pings_open` | filter (`PHP_INT_MAX`) | Force closed |
| `comments_array` | filter (`PHP_INT_MAX`) | Always returns an empty array |
| `wp_count_comments` | filter (`PHP_INT_MAX`) | Reports every bucket as zero |
| `comments_pre_query` | filter (`PHP_INT_MAX`, 2 args) | Short-circuits: `0` for counting queries, `[]` otherwise — except queries whose types are all note types (`note`; from WordPress 7.2 also `reaction`) or all internal types, which run untouched, and queries without a type for one post of a type visitors cannot view, which run with the public types added to `type__not_in` |
| `get_comments_number` | filter (`PHP_INT_MAX`) | `__return_zero` |
| `feed_links_show_comments_feed` | filter | Removes the comment feed discovery links |
| `template_redirect` | action (prio 0) | 404 for `is_comment_feed()` |
| `admin_menu` | action | Removes the Comments admin menu entry |
| `admin_bar_menu` | action (prio 999) | Removes the Comments node from the admin bar |
| `rest_pre_dispatch` | filter (`PHP_INT_MAX`, 3 args) | On `/wp/v2/comments` and everything below it (case-insensitive): a non-note request gets `rest_no_route` / 404 / core's message as a `WP_REST_Response`, overriding any earlier result; a note request gets the incoming value back |

A **note request** is the collection route with `type` exactly `note` — or, from WordPress 7.2 on, exactly `reaction` — (GET and POST), or the item route `/wp/v2/comments/<id>` for an existing comment of one of those types (any method) whose request carries no `id` parameter naming a different comment: an `id` in the query string, JSON body or form body must be numeric and equal to the route ID. Everything else — no `type`, `type=comment`/`pingback`/`all`, `NOTE`, `note,comment`, `type[]=note`, a regular, pingback or unknown ID, ID 0, a note's route with `?id=<other comment>` (or that `id` in the body), sub-routes, `OPTIONS` — gets the 404. Core's own permission checks still decide who may read or write notes.

**Internal records (owner decision 2026-12-22):** public comments and product reviews stay hidden, internal comment types (order notes) and the customer's order notes stay visible, identical in JPKCom Harden & Trim (`comments` switch).

- `jpkcom_disable_comments_is_internal_query()`: every requested type (`type` + `type__in`) is a type of its own and none is public. Public are core's types (always), `review`, `tutor_course_rating`, `ld_review`, `cr_qna`, `tutor_q_and_a`, `wpdiscuz_sticky` (the list was checked against the source of 22 popular plugins on 2026-12-22; an unknown type counts as internal and becomes visible, so a new public one belongs in here) and the ActivityPub/webmention types; filter `jpkcom_disable_comments_public_types`. Compared in lower case, and only `[A-Za-z0-9_-]+` qualifies, because the database collation ignores case, accents and trailing spaces: with WooCommerce 11.4.1 in the lab `type => 'Review'`, `'comment '` and `'cómment'` returned the real rows. A mix with a public type, `all`, `NOTE` and comma strings stay closed.
- `jpkcom_disable_comments_open_internal_post_query()`: `WC_Order::get_customer_order_notes()` passes `type => ''` and the order's `post_id`, nothing else. A query without a type (or `all`) runs when `post_id` names an existing post whose type is not viewable (`is_post_type_viewable()`; `shop_order`, `shop_order_placehold`). The public types go into `type__not_in`, so a plain comment on such a post stays hidden. `post__in` alone does not qualify.
- The REST gate is unchanged: `/wp/v2/comments` serves notes and reactions only, never `order_note`. WooCommerce has its own routes.
- Measured 2026-12-22 on WordPress 7.2 with WooCommerce 11.4.1, order tables on and off: order screen, REST order notes v1 to v4, My account and order tracking (guest and customer) show the notes; product page, review screen, WooCommerce and Store API reviews, dashboard, feeds, `/wp/v2/comments` stay empty. The same answers from Harden & Trim and with both active.

**Deliberate, documented:**
- **Stored status:** with support removed, `get_default_comment_status()` returns `closed` for a new post, and Quick Edit has no comment fields and stores `closed`. The posts stay closed after deactivation. Kept on purpose and documented in the README (decision 2026-12-22): storing `open` meanwhile would open every post written in that time to comments and spam at once.
- **Query-string comment feeds** (`?feed=comments-rss2`, `?p=N&feed=rss2`) are answered with the 404 by the `template_redirect` guard at priority 0, before `redirect_canonical()` (priority 10) would 301 them to the pretty URL — which would 404 too. Owner decision 2026-10-20: keep.
- **Route discovery:** the REST index at `/wp-json/` lists the comment routes again since 1.0.11. That is inherent to keeping them registered for Notes; every non-note request on them still gets the 404.
- **`OPTIONS`** on the comment routes answers the 404 since 1.0.11. With the routes removed (≤ 1.0.10) core's OPTIONS handler (`rest_handle_options_request()`, `rest_pre_dispatch` priority 10) found no route and answered 200 with an empty body.

---

## Core details this plugin exists around

The first four were measured against a running WordPress 7.0.2 for 1.0.9. The other three (Notes through the gate, the 404 bytes, the feed counts) were read in the WordPress 7.1.3 source and then measured on a running WordPress 7.1.3 for 1.0.11 (2026-10-20): on the test site harden-trim.ddev.site, block-editor Notes over REST as admin and as an editor (create 201, list `?post=<id>&type=note&status=all&context=edit` 200, reply 201, get 200, resolve/update, delete) and in the block editor itself (headless Chromium: note added through the Notes UI, still listed after reload); anonymous note access refused by core (401); every non-note request on `/wp/v2/comments*` answered with a 404 byte-identical to core's missing-route answer; `/feed/` and Atom without `<comments>`, `<wfw:commentRss>`, `<slash:comments>`, `rel=replies`, `<thr:total>`; `get_comments_number()` 0 while the stored `comment_count` is 1; `debug.log` empty. The note-route `id` override was attacked anonymously after the fix (`?id=<regular comment>` via the pretty route and `?rest_route=`, JSON body `id`, form body `id`): all 404 with 1.0.11, while the same requests without any gate returned the regular comment with 200. The wrong assumption is noted so it is not reintroduced.

**`comments_array` does not cover the feeds.** Comment feeds are assembled by `WP_Query` straight through `$wpdb` (`class-wp-query.php`, the `is_comment_feed` branches around lines 2815 and 3475) and only expose the `comment_feed_*` filters. Up to 1.0.8 `/comments/feed/` and `<post>/feed/` therefore kept serving approved comments — 200 with the comment text in the body — while the theme showed none. The feeds are now 404'd outright; `/feed/` is untouched because `is_comment_feed()` is false there.

**`dashboard_recent_comments` is not a widget.** It has not been one since WordPress 3.8 — `wp_dashboard_setup()` registers `dashboard_activity`, and recent comments are rendered inside it by `wp_dashboard_recent_comments()`. On top of that, `admin_init` (`wp-admin/admin.php:180`) runs before `wp_dashboard_setup()` (`wp-admin/index.php:15`), so calling `remove_meta_box()` there only plants `false` markers at all four priorities. The dashboard is cleared instead by zeroing `wp_count_comments()` (which "At a Glance" reads) and short-circuiting `comments_pre_query` (which the Activity widget uses).

**Support removal belongs on `wp_loaded`, not `admin_init`.** `wp-settings.php` fires `init` (771) then `wp_loaded` (793); `admin_init` and `rest_api_init` — the latter via `parse_request` — both come later. Bound to `admin_init` the removal never reached REST or front-end requests.

**Removing support does not clean up the REST schema for `post`, `page` and `attachment`.** `WP_REST_Posts_Controller::get_item_schema()` holds a hardcoded `$fixed_schemas` list for those three in which `comments` is always present; the `post_type_supports()` check applies only to *other* post types (the `elseif` branch). So `comment_status`/`ping_status` stay in the schema and remain writable no matter what. `jpkcom_disable_comments_close_rest_status()` therefore rewrites the *response* to `closed`. The stored value is deliberately left alone — a REST write can still set `open`, but it is inert, because `comments_open` is filtered false and the response reports closed regardless.

**Notes need the comment routes, not open comments.** Notes are comments of type `note`, created and read through `/wp/v2/comments` by logged-in users who can edit the post. Core lets them bypass `comments_open()` — `create_item_permissions_check()` returns for a note (7.1.3 `class-wp-rest-comments-controller.php:595`) before the `comments_open` check (`:633`) — and gates them on the post type's `editor` support with `notes` (`check_post_type_supports_notes()`, `:2173`), not on `comments` support. Up to 1.0.10 they broke only because `rest_endpoints` removed the routes and `comments_pre_query` emptied every query, note queries included. `WP_Comment_Query` leaves notes out of every query that does not request `all` or `note` (`class-wp-comment-query.php:782-789`), so passing note-only queries through exposes nothing else.

**WordPress 7.2 adds reactions to notes, and they broke with 1.0.13** (measured on 7.2-RC6, 2026-12-08). A reaction is a comment of type `reaction` whose parent is a note: the editor adds one with POST `/wp/v2/comments` `type=reaction`, removes it with DELETE on its item route (core trashes it), and lists them only as the `reaction_summary` field of a note, computed by a direct SQL query. Core treats them like notes: excluded from every comment query that does not ask for them (`class-wp-comment-query.php:784-789`), from `comment_count` and from the feeds, writable only by users who can edit the post (`create_item_permissions_check()` treats `note` and `reaction` alike, `:546`). With 1.0.13 the gate answered every reaction request with the 404, and `comments_pre_query` emptied core's own reaction queries: the duplicate check (`:855`), and the cascades in `wp_delete_comment()` (`comment.php:1612`) and `wp_trash_comment()` (`:1753`) that remove a note's reactions with it - measured: a trashed note's reaction stayed approved, a deleted note's reaction was reparented to the post (`comment_parent` 0). Without the plugin all of it works (201, 409 for the duplicate, summary, trash, cascade). `jpkcom_disable_comments_note_types()` adds `reaction` from 7.2 on (`is_wp_version_compatible( '7.2' )`, which ignores the `-RC` suffix); before 7.2 core has no such type, and a `reaction` request or query is closed as before.

**`rest_pre_dispatch` sees the request before routing.** `dispatch()` applies the filter (`class-wp-rest-server.php:1079`) and only then calls `match_request_to_handler()` (`:1096`), so URL parameters such as `id` are not set yet; a batch sub-request is even passed with them cleared (`:1860-1866`). The gate therefore parses `get_route()` itself, the way core matches it: `@^…$@i` — case-insensitive, and `$` also matches before a trailing newline, so `/wp/v2/comments\n` reaches the controller and has to be gated too. `get_comment()` of an empty ID falls back to the global `$comment`, hence the `id > 0` check. The route ID is not the ID the controller uses, though: it reads `$request['id']` (`class-wp-rest-comments-controller.php:435`, `:480`, `:873`, `:918`, `:1042`, `:1066`), and `WP_REST_Request::get_param()` takes the JSON body, then the form body (POST, PUT, PATCH, DELETE), then the query string, and the URL parameters only last (`class-wp-rest-request.php:362-384`, `:408-418`). `/wp/v2/comments/<note>?id=<comment>` — or `rest_route=` with that `id`, or `{"id":…}` as the body — would pass a route-only check and load the other comment, which an anonymous visitor may read when it is approved on a public post (`check_read_permission()`, `:1944-1951`), and which the post's author or an administrator may update or delete. The gate therefore also reads `get_param( 'id' )`: before routing the URL parameters are empty, so this is exactly the value core will prefer later. Absent, or numeric and equal to the route ID, it passes; anything else gets the 404. The error goes out as `rest_convert_error_to_response()`, not as a `WP_Error`: in a batch the pre-dispatch result is passed to `rest_post_dispatch` unconverted (`:1894`), where `rest_send_allow_header()` calls `get_matched_route()` on it — a fatal on `WP_Error`. The message uses core's string in the default text domain, so it is byte-identical to the missing-route answer in every locale.

**Comment counts reach the feeds through `get_comments_number()`.** `/feed/` prints `<comments>`, `<wfw:commentRss>` and `<slash:comments>` when `get_comments_number() || comments_open()` (7.1.3 `feed-rss2.php:91`, `:112-114`), Atom the `replies` links and `<thr:total>` (`feed-atom.php:98-102`). With comments closed, a post with old approved comments kept all of them, pointing at comment feeds that answer 404. Filtering `get_comments_number` to `0` removes them and the themes' "N comments". Notes are unaffected — core excludes them from `comment_count` (`comment.php:3138`).

---

## Constants

| Constant | Value | Purpose |
|----------|-------|---------|
| `JPKCOM_DISABLE_COMMENTS_VERSION` | matches the header `Version:` | Plugin version (sync with header/README/phpdoc.xml) |

---

## File Structure

```
jpkcom-disable-comments/
├── jpkcom-disable-comments.php   ← Main: header, constant, filters/actions, updater bootstrap
├── includes/
│   └── class-plugin-updater.php  ← GitHub auto-updater (namespace: JPKComDisableCommentsGitUpdate)
├── .github/workflows/release.yml ← Build ZIP, manifest, PHPDoc, deploy to gh-pages (on tag push)
├── tests/
│   ├── test-hooks.php            ← Standalone hook/callback suite
│   └── test-claims.php           ← Re-measures the suite figures stated in CLAUDE.md
├── phpdoc.xml                    ← phpDocumentor config
├── README.md                     ← Public readme (source for the WP plugin modal)
├── CLAUDE.md                     ← This file
├── LICENSE                       ← GPL-2.0-or-later
└── .gitignore
```

---

## Plugin Updater

**Family updates (updater 1.5.0).** WordPress only runs the code of active plugins, so the updater copy inside an inactive JPKCom plugin never runs and that plugin was never offered an update. Since 1.5.0 every copy registers in a shared registry (`$GLOBALS['jpkcom_git_updater_registry']`); the copy with the highest `UPDATER_VERSION` is elected leader (ties: the first registered) and serves every installed JPKCom plugin, active or inactive. A plugin counts as JPKCom when its Plugin URI is `https://github.com/JPKCom/<slug>` and it sits in the canonical `<slug>/<slug>.php` layout. The leader provides the update rows with icons, "View details" and the SHA-256 gate (`upgrader_pre_download` at priority `PHP_INT_MAX - 100`, which also hashes a package an earlier filter supplied instead of trusting it). All other 1.5+ copies stay passive; a plugin whose pre-1.5 copy is loaded keeps serving itself and the leader leaves it alone.
- Package URLs are removed before the update transient is stored (`pre_set_site_transient_update_plugins`) and re-injected on read. A request in which no 1.5+ copy is loaded therefore finds an empty package and core refuses the update ("Update package not available") instead of installing an unverified ZIP.
- Version-control checkouts (`.git`, `.svn`, `.hg`, `.bzr` as a directory **or a file** - in a Git worktree or submodule `.git` is a file; since updater 1.5.1, like WordPress 7.2's automatic updater; only the plugin's own directory, not its parents; core's `automatic_updates_is_vcs_checkout` filter applies) and renamed folders (e.g. `<slug>-main`) are told about a new release but never get a package (core shows "Automatic update is unavailable for this plugin", and the gate refuses an update through a stale row with core's `no_package` error): an update would wipe the working tree, or unpack into `<slug>/` and orphan the active plugin.
- Installs without a plugin name (`wp plugin install <url>`, the details modal) are claimed by the asset's file name `<slug>.zip`, as in 1.4, so every URL GitHub serves for a release asset (`releases/latest/download/`, any case, `www.`, `http`, a query string) must match the manifest checksum.
- Manifests are fetched while rendering update data only for users with `update_plugins`, in cron and in WP-CLI; an interactive request fetches at most 5 uncached manifests, and a host breaker (`jpk_git_update_host_fail`, 15 min) stops further reads after a transport error, a 429/5xx or a fetch slower than 3 s. Installs, updates and the details modal always may fetch: since 1.5.2 also within the hour after a failed fetch (`…_fail` holds back reads only), and an unreachable manifest is reported neutrally, not as a security problem. Core deletes the stored update data after a failed update, too, so a second click would find no row and answer "The plugin is at the latest version", and `wp plugin update <plugin>` "already updated"; for the plugin an update request or that command names (`is_update_requested()`; not `--all`, `--dry-run`, `--version`) the read may therefore ask like an action, and without an answer it adds a row without package for this request only. After an action got no answer from the host, the rest of that request does not ask again. The manifest cache (`jpk_git_update_<md5(slug)>`, shared with older copies) lives 24–30 h, spread per plugin.
- Multisite: at least one JPKCom plugin with updater 1.5+ must be network-active or active on the main site. A plugin that is active only on a subsite cannot serve updates (nothing is offered; nothing unverified is installed).
- **No DNS lookup outside a real request (1.5.2).** `wp_http_validate_url()` calls `gethostbyname()`, which PHP does not cache; the constructor used it in every request, so ten plugins cost ten lookups per page view and about 10 s each with a dead resolver, and then no copy registered - no checksum gate either. The constructor compares the manifest URL with `https://jpkcom.github.io/<slug>/plugin_<slug>.json` as text; package, banner and icon URLs are checked by pattern. The resolved address is still checked by `wp_safe_remote_get()` and `download_url()` at the moment of the request. Do not bring `wp_http_validate_url()` back into the class.
- **"Check again" (1.5.2)** (`load-update-core.php` with `force-check=1`, `update_plugins`, at most once a minute because the link has no nonce) lifts the failure markers and replaces every member's cached manifest in that request, starts no fetch after 12 s and stops at the host breaker. Slugs not reached stay in the site transient `jpk_git_update_recheck` (`at`, `due`); normal reads and cron fetch them under their usual limits, and the next click starts with them. A cached manifest is replaced, never deleted: a known update stays on offer when the host is down. A plugin whose loaded copy is older than 1.5 is not covered.
- Covered by `tests/test-updater-family.php`, identical in every JPKCom plugin (272 checks, red against 1.4.0; the three Git-worktree checks are red against 1.5.0, the sections marked 1.5.2 against 1.5.1; `UPDATER_OLD_FILE=<older updater>` also runs a real older copy beside it, in both load orders). Measured live on WordPress 7.1.3, single site and multisite.

- **Namespace:** `JPKComDisableCommentsGitUpdate\JPKComGitPluginUpdater`
- **Manifest URL:** `https://jpkcom.github.io/jpkcom-disable-comments/plugin_jpkcom-disable-comments.json`
- Shared JPKCom updater (downstream copy of upstream `jpkcom-post-filter`; do not edit per-plugin). SHA256 verification, `wp_safe_remote_get()`, URL validation, race-condition lock, 24 h cache, timing-safe `hash_equals()`. Checksum verification is **mandatory**: a missing or unfetchable `checksum_sha256` aborts the update instead of installing unverified code. The verified temp file is returned from `upgrader_pre_download`, so WordPress installs exactly the bytes that were hashed (no second download). Failed manifest fetches are negatively cached for 1 h.
- Hooks: `plugins_api`, `site_transient_update_plugins`, `pre_set_site_transient_update_plugins` (priority `PHP_INT_MAX`), `upgrader_process_complete`, `deleted_plugin`, `upgrader_pre_download` (priority `PHP_INT_MAX - 100`).

---

## Release Workflow

**Actions are pinned to commit SHAs.** Every `uses:` line in `.github/workflows/` references a 40-character commit SHA instead of a tag (`@v4`), with the version as a trailing comment. A tag is a movable pointer and can be repointed; a SHA cannot. Since the release workflow builds the plugin ZIP **and** the SHA256 checksum the auto-updater trusts, a compromised action would ship a tampered ZIP together with a matching checksum — the checksum secures the transport, the pinning secures the build. `.github/dependabot.yml` keeps the pins current weekly in one combined PR; when updating, always change the SHA *and* the version comment together.

**CI** (`.github/workflows/ci.yml`) runs on every pull request *and* on every push to `main` — a required status check only covers pull requests, so a direct push with bypass rights would otherwise skip the checks entirely. It runs `php -l` over all PHP files; flags invalid named arguments to internal PHP functions (catches `sprintf(format:, values:)` → `ArgumentCountError`, which `php -l` does not see); validates the YAML of every `.github` file; asserts every action is pinned to a 40-character commit SHA; and executes `tests/test-*.php` where present. It also checks that the version is the same everywhere (`.github/check-versions.sh`, identical in every JPKCom plugin). **A tag is built only after these checks:** `release.yml` calls this workflow first (`workflow_call`), and its build stops before anything is published unless the tag equals all version places and the changelog has no "unreleased" heading left. **Everything is built and checked before anything is published:** `.github/release-manifest.py` reads the metadata only above the first `## ` heading of `README.md`, writes all JSON with `json.dumps()` and compares the finished manifest with the tag and the ZIP; only the upload and the deployment follow. Until December 2026 the manifest was put together as text after the release was public, and one double quote in a `**Word:** text` line anywhere in the README would have left a public version that no site is ever offered. If the upload or the deployment fails, "Re-run failed jobs" on that run completes the release, no new version needed: the same commit gives the same ZIP and checksum. Do that only for the newest tag; the run of an older one would deploy the older manifest. Covered by `tests/test-release-checks.php`, identical in every JPKCom plugin. The checkout fetches the full history with tags (`fetch-depth: 0`), because `tests/test-claims.php` re-measures the suite against the release tags named in **Tests**.

**Dependabot auto-merge** (`.github/workflows/dependabot-auto-merge.yml`) merges only `semver-patch` and `semver-minor`, and only PRs from `dependabot[bot]` in this repo — never from forks. Major updates get a comment and stay manual. Two repo settings are prerequisites, otherwise this is useless or outright dangerous: "Allow auto-merge" must be enabled, and branch protection must list `CI / Lint & Guards` as a **required status check** — without it `gh pr merge --auto` merges *immediately*, since there is nothing left to wait for. Together with `cooldown: default-days: 7` no action release is adopted during its first week.

Triggered by **pushing a `v*` tag**; the workflow creates the GitHub release automatically. Pipeline: setup PHP/Python/Pandoc/GraphViz → README metadata → slug-named ZIP → SHA256 → `plugin_<slug>.json` manifest → PHPDoc → check of the finished manifest against the tag and the ZIP → upload ZIP + `.sha256` → deploy to `gh-pages`. The documentation page (`index.html` there) is README.md through `.github/docs-page.html` and `.github/docs-page.lua`, styled by [JPKCSS](https://jpkcom.github.io/jpkcss/); both files are identical in every JPKCom plugin.

---

## Security Checklist

- `declare(strict_types=1)` in every PHP file
- Typed closures throughout; `wp_safe_redirect()` for the admin redirect
- Comment feeds return 404 rather than serving stored comments — the data path that mattered
- The REST gate fails closed: anything on `/wp/v2/comments*` that is not provably a note request gets the 404; the note decision uses core's own strict comparison (`'note'`, and `'reaction'` only from WordPress 7.2 on) and the stored `comment_type` of the comment core will actually load: the controller reads `$request['id']`, which an `id` in the query string, JSON body or form body overrides, so an item request whose `id` parameter is not numeric and equal to the route ID gets the 404
- Updater: SHA256 verification + URL validation (audited separately)

---

## Tests

`tests/test-hooks.php` runs standalone: it stubs the WordPress functions the main file touches at load time, requires the plugin, then invokes the recorded callbacks. It asserts the hook names and priorities plus the behaviour of `jpkcom_disable_comments_close_rest_status()`, the `wp_count_comments` and `comments_pre_query` callbacks (including the note-only pass-through, from WordPress 7.2 on reaction-only and note-plus-reaction queries, internal types such as `order_note`, orders queried without a type, public types in other spellings, mixes, and the filter), the `get_comments_number` filter, the support-removal loop (including a post type with `trackbacks` but no `comments`) and the `rest_pre_dispatch` gate — note and non-note requests, reactions to notes on WordPress 7.2 and before it (the stubbed `is_wp_version_compatible()` switches the version), an `id` parameter in the query string, JSON body or form body that overrides the route ID (the stubbed `WP_REST_Request::get_param()` follows core's precedence), the 404's exact shape, case, trailing-slash and trailing-newline spellings. 165 cases. Measured with this suite against the released files: against 1.0.8, 22 of the 165 cases run and 18 fail; against 1.0.10, 94 of the 165 cases run and 27 fail. A case that exercises a hook or function the release does not register is skipped there and counts in neither figure: in both releases the 70 gate-behaviour cases (no `rest_pre_dispatch` gate) and the `get_comments_number` value, against 1.0.8 also the `wp_count_comments`, `comments_pre_query` and REST-rewrite behaviour.

`tests/test-claims.php` keeps those figures true. It re-runs the suite (once as is, once with the `rest_pre_dispatch` registration dropped, and once against the files of each `v*` tag named above) and fails when a stated figure no longer matches, or when this section or the header of `tests/test-hooks.php` contains any other number (code, versions and the HTTP status 404 aside). The release comparisons need the tags: CI checks out the full history (`fetch-depth: 0`) and fails when a named tag is missing; a local clone without the tags reports them as skipped. CI runs both files on every pull request and push to `main`.

```bash
php tests/test-hooks.php    # exit 0 = green
php tests/test-claims.php   # the figures above still hold
```

The plugin is a pure set of hook registrations, so the suite covers the registration surface and the callback logic. What it cannot cover — that WordPress calls these hooks where expected — was verified by hand against a WordPress 7.0.2 instance for 1.0.9. The 1.0.11 changes were verified on a running WordPress 7.1.3: see "Core details this plugin exists around" for what was measured.

---

## Release Checklist

1. Bump version in: header `Version:` + `Stable tag:`, `JPKCOM_DISABLE_COMMENTS_VERSION`, `README.md`, `phpdoc.xml`
2. Add a `### x.y.z` block to `## Changelog` in `README.md`
3. Run `php tests/test-hooks.php` and `php tests/test-claims.php` (after adding cases, update the figures in **Tests**)
4. Commit, tag `vx.y.z`, push the tag → the workflow builds and publishes everything
