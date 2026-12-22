# JPKCom Disable Comments

**Plugin Name:** JPKCom Disable Comments  
**Plugin URI:** https://github.com/JPKCom/jpkcom-disable-comments  
**Description:** Globally disable comments functionality.  
**Version:** 1.0.14  
**Author:** Jean Pierre Kolb <jpk@jpkc.com>  
**Author URI:** https://www.jpkc.com  
**Contributors:** JPKCom  
**Tags:** Comments, Plugin  
**Requires at least:** 6.9  
**Tested up to:** 7.2  
**Requires PHP:** 8.3  
**Stable tag:** 1.0.14  
**License:** GPL-2.0-or-later  
**License URI:** https://www.gnu.org/licenses/gpl-2.0.html  
**Update URI:** https://github.com/JPKCom/jpkcom-disable-comments

Globally disable comments functionality.


## Description

Disables the WordPress core functionality for comments for the whole site.

Comment and trackback support is removed from every post type, comments and pings are forced closed, and the Comments screen, admin menu entry and admin-bar node are gone. Beyond that, the plugin closes the routes through which comments otherwise remain visible or reachable: the dashboard shows no comment count and no moderation list, the comment feeds (`/comments/feed/` and `<post>/feed/`) return 404 instead of serving stored comments, every post reports zero comments (so `/feed/` and the Atom feed carry no comment links or counts and themes print no "N comments"), the REST comment endpoints answer 404, and REST post responses report `comment_status` and `ping_status` as `closed`.

Block-editor Notes keep working. Notes (WordPress 6.9+) are stored as comments of type `note` and travel through the same REST routes, so the routes stay registered: a request for notes — the collection with `type=note`, or an existing note by its ID — is handed to WordPress, whose own permission checks decide who may read or write them. From WordPress 7.2 on the same holds for emoji reactions to notes (`type=reaction`, or an existing reaction by its ID). Every other request on those routes gets the same `rest_no_route` 404 a missing route returns, including a note's route whose `id` parameter names a different comment (`/wp/v2/comments/<note ID>?id=<comment ID>`, or that `id` in the request body, which WordPress would load instead). Because the routes stay registered, the REST index at `/wp-json/` lists them.

Query-string spellings of the comment feeds (`?feed=comments-rss2`, `?p=123&feed=rss2`) are answered with the 404 directly rather than with WordPress' canonical redirect to a pretty URL that would 404 as well. This is deliberate.

Existing comments are not deleted — they stay in the database, out of reach of the front end, the feeds and the REST API. Deactivating the plugin makes them visible again.

**What stays closed on single posts:** posts created while the plugin is active, and posts saved with Quick Edit, are stored with comments and pings closed, whatever the discussion settings say. They stay closed after the plugin is deactivated, so old posts do not start to collect comments and spam unnoticed. To reopen them, select the posts in the post list and choose Bulk actions → Edit → Comments: Allow. Posts saved in the block editor keep the value they had.


### WooCommerce and other plugins that store records as comments

Some plugins keep internal records in the comments table. WooCommerce stores **order notes** there: status changes, payment confirmations and messages to the customer. These are not public comments and stay visible: on the order screen, in WooCommerce's REST API, and for the customer in My account and order tracking.

**Product reviews are public comments and disappear** together with all others: on the product page, in the review list in wp-admin and in the REST API. Nothing is deleted.

In detail: a comment query runs when it names only types that are not public, such as `order_note` or `action_log`, or when it names no type (or `all`) but one post whose post type visitors cannot view, such as an order; public types are left out of that result. Every other query stays empty: no type or `all` without such a post, a public type, or a mix of public and internal types.

Public types are WordPress' own (`comment`, `pingback`, `trackback`), reviews (`review`, `tutor_course_rating`, `ld_review`), questions and answers (`cr_qna`, `tutor_q_and_a`), wpDiscuz' sticky comments (`wpdiscuz_sticky`) and reactions from other sites (`like`, `repost`, `quote`, `mention`, `webmention`, `bookmark`, `favorite`). If another plugin shows public comments under a type of its own, add that type:

```php
add_filter( 'jpkcom_disable_comments_public_types', function ( array $types ): array {
	$types[] = 'my_public_type';
	return $types;
} );
```

WordPress' own types cannot be removed from the list.


### Documentation

**API Documentation:** Complete PHPDoc-generated API documentation is available at:
[https://jpkcom.github.io/jpkcom-disable-comments/docs/](https://jpkcom.github.io/jpkcom-disable-comments/docs/)


## Installation

1. In your admin panel, go to 'Plugins' > and click the 'Add New' button.
2. Click Upload Plugin and 'Choose File', then select the Plugin's .zip file. Click 'Install Now'.
3. Click 'Activate' to use the plugin right away.


## Changelog

### 1.0.15 (unreleased)
* Fixed: WooCommerce order notes were missing on the order screen, in WooCommerce's REST API, in My account and in order tracking, because the plugin emptied every comment query. The notes were never deleted and are back after the update. The same goes for other plugins that keep internal records as comments. Public comments and product reviews stay hidden
* Added: filter `jpkcom_disable_comments_public_types` to hide the public comment types of another plugin
* Docs: posts created or saved with Quick Edit while the plugin is active stay closed for comments after it is deactivated, and how to reopen them
* Fixed: every JPKCom plugin looked up the address of the update server on every page view. That normally takes milliseconds, but while the name service (DNS) of the server did not answer, each plugin delayed every page by up to ten seconds. The lookup now only happens when updates are actually requested (updater 1.5.2)
* Fixed: after a failed request to the update server, "View details" and a clicked update of a JPKCom plugin were refused for up to an hour with a message about a failed security verification, and `wp plugin update <plugin>` answered "already updated". All three now ask the server again, and say that the update information is not available if that is the reason; `wp plugin update <plugin>` then ends with an error (exit code 1) instead of success. The checksum check of every package is unchanged
* Added: "Check again" on the Updates screen now also asks for new versions of the JPKCom plugins. Until now a new release could take up to 30 hours to appear there

### 1.0.14
* Fixed: on WordPress 7.2 emoji reactions to block editor Notes did not work. WordPress 7.2 stores a reaction as a comment of type `reaction` on the same REST routes as notes; the plugin answered every reaction request with its 404 and emptied WordPress's own reaction queries, so adding and removing a reaction failed, and when a note was trashed or deleted its reactions stayed behind (a deleted note's reaction was moved to the post). From WordPress 7.2 on reactions are treated like notes: requests for them reach WordPress, whose own permission checks decide. Every other request on the comment routes still gets the 404
* Fixed: a JPKCom plugin installed as a Git worktree or submodule, where `.git` is a file rather than a folder, is now recognised as a version-control checkout and is no longer offered the release package, which would have replaced the working tree. WordPress 7.2's own automatic updater checks the same way (updater 1.5.1)
* Changed: `Tested up to` raised to WordPress 7.2 (tested against 7.2-RC6), and tested with WP-CLI 3.0.1

### 1.0.13
* Added: updates for inactive JPKCom plugins. WordPress never runs the code of a deactivated plugin, so its own updater never ran and it was never offered an update. Every JPKCom plugin now ships updater 1.5.0; one copy answers for all installed JPKCom plugins, active or not, with the update row, the icon and "View details". The SHA-256 check applies to an inactive plugin exactly as to an active one. On multisite, at least one JPKCom plugin must be network-active or active on the main site
* Security: the stored list of plugin updates no longer contains JPKCom download URLs; they are added back only while a JPKCom updater is loaded, so a request without one cannot install an unverified package. The checksum check now also verifies a package another plugin supplied instead of accepting it, and recognises every GitHub address of a release file
* Changed: plugins installed as a Git (or other version-control) checkout or in a renamed folder are told about a new release but never updated automatically, because an update would delete the checkout or the renamed folder. Update information is fetched only for users who can update plugins, in WordPress's update cron and in WP-CLI, never for anonymous visitors

### 1.0.12
* Added: a plugin icon. The update manifest now points WordPress to the JPKCom logo, so the Updates screen (Dashboard → Updates) shows it next to this plugin instead of the generic pattern wordpress.org generates from the slug

### 1.0.11
* Fixed: block-editor Notes stopped working with this plugin active. Notes are comments of type `note`, read and written through `/wp/v2/comments`, and both the removal of those routes and the short-circuit of every comment query took them down. The routes now stay registered and a `rest_pre_dispatch` gate answers every request that is not a note request — no `type`, `type=comment` or any other type, a regular or unknown comment ID — exactly as a missing route does (`rest_no_route`, 404, WordPress' own message). Note requests reach WordPress, whose permission checks are unchanged, and comment queries asking for notes alone are no longer short-circuited. Public comments, pings, the comment feeds, the dashboard and the admin screens stay disabled
* Security: with the comment routes registered again for Notes, the gate checks the comment WordPress will actually load, not just the ID in the URL. WordPress' comment endpoint takes the ID from an `id` parameter in the query string or the request body before the one in the URL, so a request on a note's route whose `id` parameter names a different comment (`/wp/v2/comments/<note ID>?id=<comment ID>`) gets the 404 as well. A regular comment cannot be read, changed or deleted through a note's route
* Changed: every post now reports zero comments (`get_comments_number`). A post with old approved comments kept `<comments>`, `<wfw:commentRss>` and `<slash:comments>` in `/feed/`, the `replies` links and `<thr:total>` in the Atom feed — pointing at comment feeds that answer 404 — and themes kept printing "N comments". Notes are not part of that count
* Changed: the REST index at `/wp-json/` lists the comment routes again, a side effect of keeping them for Notes; every non-note request on them still answers 404. An `OPTIONS` request on them now answers that 404 too, where the removed route used to yield an empty 200
* Docs: the query-string comment feeds (`?feed=comments-rss2`, `?p=123&feed=rss2`) answering 404 directly instead of WordPress' canonical redirect is documented as deliberate

### 1.0.10
* Security: the plugin header now carries `Update URI: https://github.com/JPKCom/jpkcom-disable-comments`. Without it, WordPress also asks wordpress.org for updates under this plugin's slug, so a same-named plugin published there with a higher version would be offered as an update of this one. With the header, wordpress.org answers nothing for this plugin and updates come only from this repository
* Changed: the updater keeps its manifest cache, its failure marker and its fetch lock in site transients. On multisite the network now fetches the manifest once instead of once per site; on a single site nothing changes. The old per-site entries expire on their own within a day
* Changed: the release workflow downloads phpDocumentor from a fixed GitHub release and verifies its SHA-256 before running it, instead of executing whatever phpdoc.org serves that day. No effect on the shipped plugin

### 1.0.9
* Fixed: existing comments were still publicly readable through the comment feeds. `/comments/feed/` and `<post>/feed/` are built by `WP_Query` directly via `$wpdb` and bypass the `comments_array` filter this plugin relied on, so approved comments stayed retrievable after comments had been switched off. Both now return 404 and the feed discovery links are gone; the regular post feed at `/feed/` is unaffected
* Fixed: the dashboard kept showing comments. `remove_meta_box( 'dashboard_recent_comments', … )` had no effect for two reasons — no widget of that name has existed since WordPress 3.8 (recent comments live inside the Activity widget), and `admin_init` runs before `wp_dashboard_setup()` anyway. "At a Glance" therefore still linked a comment count to the redirected comments screen, and the Activity widget still rendered the full moderation list. Replaced by zeroing `wp_count_comments()` and short-circuiting `comments_pre_query`
* Fixed: comment and trackback support is now removed on `wp_loaded` instead of `admin_init`, so it applies to REST and front-end requests too, not just wp-admin. The two supports are also checked independently — a post type declaring `trackbacks` without `comments` previously kept them
* Fixed: REST responses reported the stored `comment_status`, typically `open`, on a site that refuses comments. Removing post type support cannot change this for `post`, `page` and `attachment`: `WP_REST_Posts_Controller::get_item_schema()` carries a hardcoded `$fixed_schemas` list in which `comments` is always present. `comment_status` and `ping_status` are now reported as `closed`. The stored value is left alone, and the fields keep their place in the response so the block editor sees the shape it expects
* Changed: `comments_open`, `pings_open` and `comments_array` are filtered at `PHP_INT_MAX` instead of priority 20/10, so a theme or plugin hooking in later cannot re-open them
* Added: `tests/test-hooks.php` covers the hook surface and the new callbacks; CI runs it on every pull request and push to `main`

### 1.0.8
* Fixed: the update manifest no longer reports `network: true` for this plugin. The generator defaulted a missing `Network:` header to true, while WordPress' own default for a missing header is "not network-only". Metadata only — WordPress derives network-only from the plugin header via `is_network_only_plugin()`, not from the update manifest
* CI: the lint and guard workflow now also runs on pushes to `main`. It only covered pull requests, so a direct push with bypass rights skipped every check
* Changed: comments, workflow step names and CI output across the repository are now English throughout, and the developer notes in `CLAUDE.md` were translated and trimmed. No effect on the shipped plugin

### 1.0.7
* Changed: `Tested up to` raised to WordPress 7.1
* Changed: the bundled updater's runtime floor now matches the plugin's own minimum. It bailed out below WordPress 6.8 while the plugin header has required 6.9 for several releases, so the check could never fire on a supported installation
* CI: the release manifest's fallback values for `requires` and `tested` now say 6.9 and 7.1. They only apply when the README metadata cannot be read, but a stale fallback would have published a minimum the plugin no longer supports

### 1.0.6
* Added: plugin banners (`assets/banner-1544x500.avif`, `assets/banner-772x250.avif`) — a plain `#3c4955` surface with no lettering. The update manifest already advertised these two URLs, but nothing was published under them, so the plugin card in wp-admin had a broken banner

### 1.0.5
* CI: the release step no longer copies the staging directory into itself, so the ZIP has no empty `jpkcom-disable-comments/jpkcom-disable-comments/` folder
* CI: bumped the pinned GitHub Actions (checkout v7.0.1, setup-python v7.0.0, action-gh-release v3.0.2, fetch-metadata v3.1.0), still pinned to full commit SHAs
* CI: the release ZIP now excludes the development-only `tests/` and `tools/` directories
* CI: security and regression tests now run on every pull request, where a plugin has them

### 1.0.4
* Security: update packages are now verified *before* installation — the verified file is handed to WordPress instead of being downloaded a second time, so the bytes that were checked are the bytes that get installed
* Security: a missing or unfetchable SHA-256 checksum now aborts the update instead of installing unverified code (previously it silently skipped verification)
* Security: pinned every GitHub Action to a full commit SHA and added Dependabot with a 7-day cooldown, so a moved tag can no longer change the release build
* Security: tightened which download the updater claims, so sibling plugins cannot match each other's package
* Fixed: `sprintf()` calls in the updater bound named arguments to a variadic parameter, which raises `ArgumentCountError` on PHP 8.3
* Fixed: the "View Details" modal could fail with a `TypeError` when the manifest omitted `requires_plugins`
* Performance: a failed manifest fetch is now cached for an hour instead of being retried on every admin request
* Added: CI workflow on every pull request (PHP lint, named-argument check, YAML validation, action-pinning guard)

### 1.0.3
* Docs: linked the published PHPDoc API documentation

### 1.0.2
* Added secure self-hosted plugin updates via GitHub with SHA256 checksum verification
* Added an automated release workflow (builds the ZIP, generates the manifest and deploys to gh-pages on tag push)
* Raised the minimum WordPress version to 6.9 and "Tested up to" to WordPress 7.0
* Switched license metadata to the SPDX identifier `GPL-2.0-or-later` with the HTTPS license URI
* Added PHPDoc-generated API documentation, built and deployed to gh-pages on release
* Hardening: enabled `declare(strict_types=1)` and tidied the REST endpoint loop

### 1.0.1
* Removed REST API endpoint for comments

### 1.0.0
* Initial Release
