<?php
/*
Plugin Name: JPKCom Disable Comments
Plugin URI: https://github.com/JPKCom/jpkcom-disable-comments
Description: Globally disable comments functionality.
Version: 1.0.15
Author: Jean Pierre Kolb <jpk@jpkc.com>
Author URI: https://www.jpkc.com
Contributors: JPKCom
Tags: Comments, Plugin
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.0.15
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Update URI: https://github.com/JPKCom/jpkcom-disable-comments
*/

declare(strict_types=1);

if ( ! defined( constant_name: 'WPINC' ) ) {
  die;
}


/**
 * Plugin Constants
 *
 * @since 1.0.2
 */
if ( ! defined( 'JPKCOM_DISABLE_COMMENTS_VERSION' ) ) {
    define( 'JPKCOM_DISABLE_COMMENTS_VERSION', '1.0.15' );
}


/**
 * Initialize Plugin Updater
 *
 * Loads and initializes the GitHub-based plugin updater with SHA256 checksum verification.
 *
 * @since 1.0.2
 *
 * @return void
 */
add_action( 'init', static function (): void {
    $updater_file = plugin_dir_path( __FILE__ ) . 'includes/class-plugin-updater.php';

    if ( file_exists( $updater_file ) ) {
        require_once $updater_file;

        if ( class_exists( 'JPKComDisableCommentsGitUpdate\\JPKComGitPluginUpdater' ) ) {
            new \JPKComDisableCommentsGitUpdate\JPKComGitPluginUpdater(
                plugin_file: __FILE__,
                current_version: JPKCOM_DISABLE_COMMENTS_VERSION,
                manifest_url: 'https://jpkcom.github.io/jpkcom-disable-comments/plugin_jpkcom-disable-comments.json'
            );
        }
    }
}, 5 );

if ( ! function_exists( function: 'jpkcom_disable_comments_close_rest_status' ) ) {
    /**
     * Report comments and pings as closed in a REST post response.
     *
     * Removing post type support is not enough for `post`, `page` and
     * `attachment`: `WP_REST_Posts_Controller::get_item_schema()` carries a
     * hardcoded `$fixed_schemas` list for those three in which `comments` is
     * always present - the `post_type_supports()` check applies only to other
     * post types. The schema therefore keeps `comment_status` and `ping_status`,
     * and the response kept reporting the stored value, typically `open`, on a
     * site that refuses comments.
     *
     * The fields are rewritten rather than removed, so the block editor and any
     * other consumer keep the response shape they expect.
     *
     * A REST write can still store `comment_status: open` - the schema stays
     * writable - but the value is inert: `comments_open` is filtered to false,
     * and this filter reports the field as closed regardless.
     *
     * @since 1.0.9
     *
     * @param mixed $response Prepared response, a WP_REST_Response in practice.
     * @return mixed The response with both status fields set to closed.
     */
    function jpkcom_disable_comments_close_rest_status( $response ) {
        if ( ! $response instanceof WP_REST_Response ) {
            return $response;
        }

        $data = $response->get_data();

        if ( ! is_array( $data ) ) {
            return $response;
        }

        foreach ( array( 'comment_status', 'ping_status' ) as $field ) {
            if ( array_key_exists( $field, $data ) ) {
                $data[ $field ] = 'closed';
            }
        }

        $response->set_data( $data );

        return $response;
    }
}

if ( ! function_exists( function: 'jpkcom_disable_comments_note_types' ) ) {
    /**
     * The comment types that belong to block-editor Notes.
     *
     * `note` since WordPress 6.9. WordPress 7.2 adds `reaction`: an emoji
     * reaction on a note, created with POST `type=reaction` and removed with
     * DELETE on its item route. Like notes, reactions are left out of every
     * comment query that does not ask for them, of `comment_count` and of the
     * feeds, and core lets only users who can edit the post read or write them.
     * Before 7.2 core has no such type, so it is not let through there.
     *
     * @since 1.0.14
     *
     * @return list<string> Comment types the REST gate and the query
     *                      short-circuit let through.
     */
    function jpkcom_disable_comments_note_types(): array {
        return is_wp_version_compatible( '7.2' ) ? array( 'note', 'reaction' ) : array( 'note' );
    }
}

if ( ! function_exists( function: 'jpkcom_disable_comments_is_note_request' ) ) {
    /**
     * Whether a REST request on the comment routes is a block-editor Notes request.
     *
     * Notes (core since 6.9) are comments of type `note`, created and read
     * through `/wp/v2/comments`; since WordPress 7.2 their reactions (type
     * `reaction`) go through the same routes. The types come from
     * `jpkcom_disable_comments_note_types()`. A request counts as a note request
     * when
     *
     * - it targets the collection route and its `type` parameter is exactly one
     *   of those types - the same strict comparison core's controller makes
     *   (`in_array( $request['type'], array( 'note', 'reaction' ), true )`), for
     *   GET and POST alike;
     * - it targets the item route `/wp/v2/comments/<id>` and that comment exists
     *   and is of one of those types (any method; core refuses to change a
     *   comment's type on update).
     *
     * The route is read from `get_route()` and matched the way core matches it:
     * case-insensitively, against the same `[\d]+` item pattern, and with `$`
     * accepting a trailing newline as core's `@^…$@i` does. A trailing slash is
     * tolerated as well. The ID is taken from the route because the URL
     * parameters are not populated yet on `rest_pre_dispatch`: `dispatch()`
     * matches the route only after the filter, and a batch sub-request is passed
     * with its URL parameters cleared.
     *
     * The controller itself does not use the ID in the route: it reads
     * `$request['id']`, and `get_param()` prefers the JSON body, the form body
     * and the query string to the URL parameters. `/wp/v2/comments/<note>?id=<n>`
     * would therefore load comment `<n>`. An item request with an `id` parameter
     * is a note request only when that parameter is numeric and equal to the ID
     * in the route. Read here, before routing, `get_param( 'id' )` returns exactly
     * the value core will prefer later, since the URL parameters are still empty.
     *
     * Core's own permission checks still decide who may read or write notes.
     *
     * @since 1.0.11
     * @since 1.0.14 Reactions to notes (WordPress 7.2) count too.
     *
     * @param WP_REST_Request $request The request about to be dispatched.
     * @return bool True for a note request, false for anything else.
     */
    function jpkcom_disable_comments_is_note_request( WP_REST_Request $request ): bool {
        $route = (string) $request->get_route();

        if ( 1 === preg_match( '#^/wp/v2/comments/?$#i', $route ) ) {
            return in_array( $request->get_param( 'type' ), jpkcom_disable_comments_note_types(), true );
        }

        if ( 1 !== preg_match( '#^/wp/v2/comments/([\d]+)/?$#i', $route, $matches ) ) {
            return false;
        }

        $comment_id = (int) $matches[1];

        // get_comment() of an empty ID falls back to the global $comment.
        if ( $comment_id <= 0 ) {
            return false;
        }

        // The controller loads $request['id'], which a body or query `id` overrides.
        $param_id = $request->get_param( 'id' );

        if ( null !== $param_id && ( ! is_numeric( $param_id ) || (float) $param_id !== (float) $comment_id ) ) {
            return false;
        }

        $comment = get_comment( $comment_id );

        return $comment instanceof WP_Comment && in_array( $comment->comment_type, jpkcom_disable_comments_note_types(), true );
    }
}

if ( ! function_exists( function: 'jpkcom_disable_comments_is_note_query' ) ) {
    /**
     * Whether a comment query asks for notes and nothing else.
     *
     * Mirrors how `WP_Comment_Query::get_comment_ids()` reads the requested
     * types: `type` and `type__in` are merged, and an empty string means "all
     * types". The query counts as a note query only when, after dropping those
     * empty entries, something remains and all of it is a note type
     * (`jpkcom_disable_comments_note_types()`: `note`, and since WordPress 7.2
     * `reaction`). `all`, `comment`, an empty type, a mix such as
     * `[ 'note', 'comment' ]` or a spelling core would not treat as a note type
     * (`NOTE`, `note,comment`) do not qualify.
     *
     * WordPress 7.2 reads reactions with type-only queries: the duplicate check
     * on creating one, and the cascade that trashes or deletes a note's
     * reactions together with the note. Short-circuited, a reaction outlived its
     * trashed note, and a deleted note's reactions were reparented to the post.
     *
     * @since 1.0.11
     * @since 1.0.14 Reaction-only and note-plus-reaction queries count too.
     *
     * @param WP_Comment_Query $query The query about to run.
     * @return bool True when only notes are requested.
     */
    function jpkcom_disable_comments_is_note_query( WP_Comment_Query $query ): bool {
        $types = array_merge(
            (array) ( $query->query_vars['type'] ?? '' ),
            (array) ( $query->query_vars['type__in'] ?? '' )
        );

        $types = array_values(
            array_unique(
                array_filter( $types, static fn ( mixed $type ): bool => '' !== $type )
            )
        );

        if ( array() === $types ) {
            return false;
        }

        $note_types = jpkcom_disable_comments_note_types();

        foreach ( $types as $type ) {
            if ( ! in_array( $type, $note_types, true ) ) {
                return false;
            }
        }

        return true;
    }
}

if ( ! function_exists( function: 'jpkcom_disable_comments_public_types' ) ) {
    /**
     * The comment types that count as public discussion and therefore stay hidden.
     *
     * WordPress plugins also keep internal records as comments: WooCommerce
     * stores order notes as type `order_note`, Action Scheduler its log as
     * `action_log`. Those are not comments anybody posted on the site, so a query
     * that names only such types runs. The types listed here never do:
     *
     * - WordPress' own: `comment`, `comments`, `pings`, `pingback`, `trackback`.
     *   They are always part of the list.
     * - Product and course reviews: `review` (WooCommerce), `tutor_course_rating`
     *   (Tutor LMS), `ld_review` (LearnDash).
     * - Questions and answers: `cr_qna` (Customer Reviews for WooCommerce),
     *   `tutor_q_and_a` (Tutor LMS), and the sticky comments of wpDiscuz
     *   (`wpdiscuz_sticky`).
     * - Reactions from other sites, stored by ActivityPub and webmention plugins:
     *   `like`, `repost`, `quote`, `mention`, `webmention`, `bookmark`, `favorite`.
     *
     * @since 1.0.15
     *
     * @return list<string> Lower-case comment types.
     */
    function jpkcom_disable_comments_public_types(): array {
        $default = array( 'review', 'tutor_course_rating', 'ld_review', 'cr_qna', 'tutor_q_and_a', 'wpdiscuz_sticky', 'like', 'repost', 'quote', 'mention', 'webmention', 'bookmark', 'favorite' );

        /**
         * Filters the comment types that are hidden in addition to WordPress' own.
         *
         * Add a type here when a plugin shows public comments of its own under it.
         * WordPress' own types cannot be removed; without `review` product reviews
         * can be queried again.
         *
         * @since 1.0.15
         *
         * @param list<string> $types Comment types treated as public discussion.
         */
        $types = apply_filters( 'jpkcom_disable_comments_public_types', $default );
        $types = array_filter( is_array( $types ) ? $types : $default, static fn ( mixed $type ): bool => is_string( $type ) && '' !== $type );

        return array_values( array_unique( array_merge( array( 'comment', 'comments', 'pings', 'pingback', 'trackback' ), array_map( 'strtolower', $types ) ) ) );
    }
}

if ( ! function_exists( function: 'jpkcom_disable_comments_is_internal_query' ) ) {
    /**
     * Whether a comment query names only internal comment types.
     *
     * `type` and `type__in` are merged as `WP_Comment_Query::get_comment_ids()`
     * does, and empty entries are dropped. The query qualifies when something
     * remains and every entry is a type of its own: not a public one
     * (`jpkcom_disable_comments_public_types()`), not `all`, and not another spelling
     * of a note type (`jpkcom_disable_comments_is_note_query()` decides about those).
     * A mix such as `[ 'order_note', 'comment' ]` stays closed.
     *
     * The database compares types without regard to case, accents and trailing
     * spaces, so `Comment` finds comments as well. Hence the comparison in lower
     * case, and anything but letters, digits, `_` and `-` does not qualify; that
     * covers a comma-separated string, too.
     *
     * @since 1.0.15
     *
     * @param WP_Comment_Query $query The query about to run.
     * @return bool True when only internal types are requested.
     */
    function jpkcom_disable_comments_is_internal_query( WP_Comment_Query $query ): bool {
        $types = array_filter(
            array_merge(
                (array) ( $query->query_vars['type'] ?? '' ),
                (array) ( $query->query_vars['type__in'] ?? '' )
            ),
            static fn ( mixed $type ): bool => '' !== $type
        );

        if ( array() === $types ) {
            return false;
        }

        $closed = array_merge( jpkcom_disable_comments_public_types(), array( 'all', 'note', 'reaction' ) );

        foreach ( $types as $type ) {
            if ( in_array( $type, jpkcom_disable_comments_note_types(), true ) ) {
                continue;
            }

            if ( ! is_string( $type ) || 1 !== preg_match( '/\A[A-Za-z0-9_-]+\z/', $type ) || in_array( strtolower( $type ), $closed, true ) ) {
                return false;
            }
        }

        return true;
    }
}

if ( ! function_exists( function: 'jpkcom_disable_comments_open_internal_post_query' ) ) {
    /**
     * Let a query without a type run for a post that visitors cannot view, minus public types.
     *
     * WooCommerce reads the notes a customer sees (My account, order tracking)
     * with an empty `type` and only the order's ID
     * (`WC_Order::get_customer_order_notes()`), so no type tells them from a query
     * for comments. The post does: orders belong to a post type that is not
     * publicly viewable (`shop_order`, or `shop_order_placehold` with WooCommerce's
     * own order tables). Such a query runs, but the public types are added to its
     * `type__not_in`, so an ordinary comment on such a post stays hidden.
     *
     * A query without `post_id`, for an unknown post or for a post of a viewable
     * type stays closed, whatever that post's status is.
     *
     * @since 1.0.15
     *
     * @param WP_Comment_Query $query The query about to run; `type__not_in` is extended.
     * @return bool True when the query may run.
     */
    function jpkcom_disable_comments_open_internal_post_query( WP_Comment_Query $query ): bool {
        foreach ( array( 'type', 'type__in' ) as $key ) {
            foreach ( (array) ( $query->query_vars[ $key ] ?? '' ) as $type ) {
                if ( '' !== $type && 'all' !== $type ) {
                    return false;
                }
            }
        }

        // Read as WP_Comment_Query reads it.
        $post_id   = absint( $query->query_vars['post_id'] ?? 0 );
        $post_type = $post_id > 0 ? get_post_type( $post_id ) : false;

        if ( ! is_string( $post_type ) || '' === $post_type || is_post_type_viewable( $post_type ) ) {
            return false;
        }

        $query->query_vars['type__not_in'] = array_values(
            array_unique( array_merge( array_filter( (array) ( $query->query_vars['type__not_in'] ?? '' ) ), jpkcom_disable_comments_public_types() ) )
        );

        return true;
    }
}

/**
 * Apply the REST status rewrite to every post type.
 *
 * Registered on rest_api_init because the filter name is per post type and all
 * post types are registered by then.
 *
 * @since 1.0.9
 *
 * @return void
 */
add_action( 'rest_api_init', static function (): void {
    foreach ( get_post_types() as $post_type ) {
        add_filter( 'rest_prepare_' . $post_type, 'jpkcom_disable_comments_close_rest_status', PHP_INT_MAX );
    }
} );

/**
 * Remove comment and trackback support from every post type.
 *
 * Bound to `wp_loaded`, not `admin_init`. Every post type is registered by then
 * because `init` has completed (`wp-settings.php` fires `init`, then
 * `wp_loaded`), while both `admin_init` and `rest_api_init` fire later. On
 * `admin_init` the removal never reached REST requests, so `/wp/v2/posts` kept
 * reporting `comment_status: open` and the REST schema kept accepting writes to
 * it - the runtime block came solely from the `comments_open` filter below.
 *
 * The two supports are checked independently: a post type may declare
 * `trackbacks` without `comments`, and nesting the second check inside the
 * first left those untouched.
 *
 * @since 1.0.0
 * @since 1.0.9 Moved from admin_init to wp_loaded; supports checked separately.
 *
 * @return void
 */
add_action( 'wp_loaded', static function (): void {
    foreach ( get_post_types() as $post_type ) {
        if ( post_type_supports( $post_type, 'comments' ) ) {
            remove_post_type_support( $post_type, 'comments' );
        }

        if ( post_type_supports( $post_type, 'trackbacks' ) ) {
            remove_post_type_support( $post_type, 'trackbacks' );
        }
    }
} );

/**
 * Redirect the comments screen to the dashboard.
 *
 * @since 1.0.0
 *
 * @return void
 */
add_action( 'admin_init', static function (): void {
    global $pagenow;

    if ( $pagenow === 'edit-comments.php' ) {
        wp_safe_redirect( admin_url() );
        exit;
    }
} );

/**
 * Force comments and pings closed and return an empty comments array.
 *
 * PHP_INT_MAX so that a theme or plugin registering a later filter cannot
 * re-open them.
 *
 * @since 1.0.0
 * @since 1.0.9 Raised from priority 20 to PHP_INT_MAX.
 */
add_filter( 'comments_open', '__return_false', PHP_INT_MAX, 2 );
add_filter( 'pings_open', '__return_false', PHP_INT_MAX, 2 );
add_filter( 'comments_array', '__return_empty_array', PHP_INT_MAX, 2 );

/**
 * Report zero comments everywhere.
 *
 * The dashboard's "At a Glance" widget builds its comment line from
 * `wp_count_comments()`; with a non-zero count it rendered a link to
 * `edit-comments.php`, which this plugin redirects away - a dead end.
 *
 * @since 1.0.9
 *
 * @param array|object $counts  Counts assembled so far, empty by default.
 * @param int|string   $post_id Post ID the counts were requested for.
 * @return object Zeroed count object in the shape core expects.
 */
add_filter( 'wp_count_comments', static function ( $counts, $post_id ): object {
    return (object) array(
        'approved'       => 0,
        'moderated'      => 0,
        'spam'           => 0,
        'trash'          => 0,
        'post-trashed'   => 0,
        'total_comments' => 0,
    );
}, PHP_INT_MAX, 2 );

/**
 * Short-circuit every query for public comments.
 *
 * `comments_array` only covers the template path. The dashboard Activity widget
 * queries comments straight through `WP_Comment_Query`, which is why the full
 * moderation list - including the all/pending/approved/spam/trash filter bar -
 * still appeared there while comments were supposedly disabled.
 *
 * Returns `0` for counting queries and an empty array otherwise, which is what
 * `WP_Comment_Query` expects from this filter.
 *
 * Queries for block-editor Notes and nothing else pass through untouched (see
 * `jpkcom_disable_comments_is_note_query()`), so the Notes panel can list notes
 * and core gets the real note count. Notes are not public: core excludes them
 * from every query that does not ask for them, and from `comment_count`.
 *
 * Internal records other plugins store as comments pass as well, such as
 * WooCommerce's order notes: a query that names only internal types
 * (`jpkcom_disable_comments_is_internal_query()`), and a query without a type for
 * a post visitors cannot view (`jpkcom_disable_comments_open_internal_post_query()`).
 * Emptied, an order looked as if it had no history although every note was still
 * written.
 *
 * @since 1.0.9
 * @since 1.0.11 Note-only queries pass through.
 * @since 1.0.15 Queries for internal comment types pass through.
 *
 * @param array|int|null   $comment_data Short-circuit value, null by default.
 * @param WP_Comment_Query $query        The query instance.
 * @return array|int|null Empty result set, or the incoming value for a query that may run.
 */
add_filter( 'comments_pre_query', static function ( $comment_data, WP_Comment_Query $query ) {
    if (
        jpkcom_disable_comments_is_note_query( $query )
        || jpkcom_disable_comments_is_internal_query( $query )
        || jpkcom_disable_comments_open_internal_post_query( $query )
    ) {
        return $comment_data;
    }

    return empty( $query->query_vars['count'] ) ? array() : 0;
}, PHP_INT_MAX, 2 );

/**
 * Report zero comments for every post.
 *
 * The feeds print their comment elements only when `get_comments_number() ||
 * comments_open()` (7.1.3 `feed-rss2.php:91`, `:112-114`; `feed-atom.php:98-102`),
 * so with comments closed a post that still has old approved comments kept
 * `<comments>`, `<wfw:commentRss>` and `<slash:comments>` in `/feed/` and the
 * `replies` links plus `<thr:total>` in the Atom feed - pointing at comment feeds
 * that answer 404. Themes likewise kept printing "N comments".
 *
 * Notes are unaffected: core leaves them out of `comment_count`
 * (`wp_update_comment_count_now()`, `comment.php:3138`).
 *
 * @since 1.0.11
 */
add_filter( 'get_comments_number', '__return_zero', PHP_INT_MAX );

/**
 * Drop the comment feeds.
 *
 * Comment feeds are assembled by `WP_Query` directly via `$wpdb` (only the
 * `comment_feed_*` filters apply), so they bypass both `comments_array` and
 * `comments_pre_query`. Approved comments therefore stayed publicly readable at
 * `/comments/feed/` and `<post>/feed/` after comments had been switched off.
 *
 * `feed_links_show_comments_feed` removes the discovery links, the
 * `template_redirect` guard stops the URLs from being served at all. The regular
 * post feed at `/feed/` is unaffected - `is_comment_feed()` is false there.
 *
 * @since 1.0.9
 *
 * @return void
 */
add_filter( 'feed_links_show_comments_feed', '__return_false' );

add_action( 'template_redirect', static function (): void {
    if ( is_comment_feed() ) {
        wp_die(
            esc_html__( 'Comments are disabled.', 'jpkcom-disable-comments' ),
            esc_html__( 'Not Found', 'jpkcom-disable-comments' ),
            array( 'response' => 404 )
        );
    }
}, 0 );

/**
 * Remove the Comments entry from the admin menu.
 *
 * @since 1.0.0
 *
 * @return void
 */
add_action( 'admin_menu', static function (): void {
    remove_menu_page( 'edit-comments.php' );
} );

/**
 * Remove the Comments node from the admin bar.
 *
 * @since 1.0.0
 *
 * @param WP_Admin_Bar $wp_admin_bar The admin bar instance.
 * @return void
 */
add_action( 'admin_bar_menu', static function ( WP_Admin_Bar $wp_admin_bar ): void {
    $wp_admin_bar->remove_node( 'comments' );
}, 999 );

/**
 * Close the REST comment routes to everything except block-editor Notes.
 *
 * Up to 1.0.10 the `/wp/v2/comments` routes were removed on `rest_endpoints`.
 * That also broke Notes, which core reads and writes through exactly those
 * routes. The routes now stay registered, and this gate answers every request
 * on them that is not a note request (see
 * `jpkcom_disable_comments_is_note_request()`) the way a missing route is
 * answered: `rest_no_route`, core's own message (default text domain, so the
 * translation is core's too) and status 404.
 *
 * A request is on the comment routes when its route is `/wp/v2/comments` or
 * lies below `/wp/v2/comments/`, compared case-insensitively as core does;
 * `?rest_route=` requests arrive with the same route. `/wp/v2/commentsfoo` and
 * other namespaces are not touched.
 *
 * PHP_INT_MAX, and a non-note request is answered even when an earlier filter
 * already produced a result - that includes core's OPTIONS handler at priority
 * 10, which would otherwise describe the route. For a note request the
 * incoming value is returned unchanged.
 *
 * The error is returned as a response, not as a `WP_Error`: in a batch request
 * core passes a `rest_pre_dispatch` result straight on to `rest_post_dispatch`,
 * where `rest_send_allow_header()` calls `get_matched_route()` on it, which a
 * `WP_Error` does not have. In a single request `dispatch()` returns the
 * response as is - the same bytes as core's own missing-route answer.
 *
 * Side effect: the route index at `/wp-json/` lists the comment routes again;
 * that is inherent to keeping them for Notes.
 *
 * @since 1.0.0
 * @since 1.0.11 Replaces the rest_endpoints removal; Notes requests pass.
 *
 * @param mixed                 $result  Response from an earlier filter, null by default.
 * @param WP_REST_Server|mixed  $server  Server instance.
 * @param WP_REST_Request|mixed $request The request about to be dispatched.
 * @return mixed The incoming value, or the 404 response.
 */
add_filter( 'rest_pre_dispatch', static function ( $result, $server, $request ) {
    if ( ! $request instanceof WP_REST_Request ) {
        return $result;
    }

    if ( 1 !== preg_match( '#^/wp/v2/comments(?:/|$)#i', (string) $request->get_route() ) ) {
        return $result;
    }

    if ( jpkcom_disable_comments_is_note_request( $request ) ) {
        return $result;
    }

    return rest_convert_error_to_response(
        new WP_Error(
            'rest_no_route',
            // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core's own string and domain, so the answer matches core's missing-route answer in every locale.
            __( 'No route was found matching the URL and request method.' ),
            array( 'status' => 404 )
        )
    );
}, PHP_INT_MAX, 3 );
