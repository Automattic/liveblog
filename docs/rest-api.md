# REST API

Liveblog registers eleven routes under the `liveblog/v1` namespace. The React front end and the admin meta box use them to poll for entries, page through them, and write new ones. The plugin also still answers its older `<permalink>/liveblog/...` URLs and three admin-ajax actions, covered under [Legacy endpoints](#legacy-endpoints).

## Overview

### Base URL

`WPCOM_Liveblog_Rest_Api::build_endpoint_base()` builds the base URL from `home_url()`:

| Permalinks | Base URL |
|------------|----------|
| Pretty permalinks | `https://example.com/wp-json/liveblog/v1/` |
| Plain permalinks | `https://example.com/?rest_route=/liveblog/v1/` |

The `wp-json` segment comes from `rest_get_url_prefix()`, so it follows the core `rest_url_prefix` filter. The base is built with `home_url()`, not `rest_url()`, so the core `rest_url` filter doesn't change it.

The base is built once, when the plugin loads, and cached in a static property. On a site that serves more than one domain, return `false` from the `liveblog_cache_endpoint_base` filter (added in 1.10.0) to rebuild it on every call:

```php
add_filter( 'liveblog_cache_endpoint_base', '__return_false' );
```

Every route starts with the post ID. The front end receives the base plus the post ID (for example `https://example.com/wp-json/liveblog/v1/123/`) as `liveblog_settings.endpoint_url`, which you can change with the `liveblog_endpoint_url` filter.

The post ID always comes from the URL path. A `post_id` in the query string or request body is ignored, including the `post_id` the front end sends in `crud` request bodies.

Path parameters are matched by regular expression (`\d+` for IDs, page numbers and timestamps). A value that doesn't match returns core's `rest_no_route` 404. The routes declare no `type` for their arguments, so handlers receive the values as strings. Core strips a trailing slash before matching, so one is optional on every route.

### Permissions

Each route uses one of two permission callbacks. Both read the post ID from the URL path only.

#### Read routes: `can_read_liveblog()`

Used by `entries`, `lazyload`, `entry`, `get-entries`, `get-key-events` and `jump-to-key-event`. The request is allowed when all of these hold:

* The post exists.
* Liveblog is enabled or archived on the post (`liveblog` post meta is set).
* The post is published, or the current user has `read_post` for it.
* The post isn't password protected, or the request carries the post password cookie (`post_password_required()` returns false).

Every failure returns the same `404` with the code `rest_liveblog_not_found`, so the routes can't be used to find out whether a post exists or what its status is.

Change the result with the `liveblog_rest_read_permission` filter (added in 1.11.1). It receives the computed boolean, the post ID (0 when missing), and the `WP_REST_Request`:

```php
add_filter( 'liveblog_rest_read_permission', function ( $allowed, $post_id, $request ) {
	return $allowed;
}, 10, 3 );
```

#### Write routes: `can_edit_liveblog_entries()`

Used by `crud`, `preview`, `authors`, `hashtags` and `post_state`. The current user must have the `edit_post` capability on the post in the URL. It doesn't check whether liveblog is enabled on that post.

The result passes through the `liveblog_current_user_can_edit_liveblog` filter, which receives only the boolean, not the post ID. On failure the route returns `rest_forbidden` with `401` for logged-out requests and `403` for logged-in ones.

The `liveblog_edit_cap` filter (default `publish_posts`) doesn't apply to the REST routes. It decides whether the front end shows the editor to the current user (`WPCOM_Liveblog::current_user_can_edit_liveblog()`), not whether a write is allowed.

#### Nonces

Neither callback checks a nonce itself. Core's cookie authentication does: a request authenticated by the login cookie runs as a logged-out user unless it sends a `wp_rest` nonce, in the `X-WP-Nonce` header or a `_wpnonce` parameter. Without the nonce, write routes fail with `401`, and read routes treat the caller as anonymous.

Liveblog puts a `wp_rest` nonce in `liveblog_settings.nonce` on the front end and `liveblog_admin_settings.nonce` in the admin. The front end sends it as `X-WP-Nonce` on `crud`, `preview`, `authors` and `hashtags`, and the admin meta box sends it as `_wpnonce` on `post_state`. Requests authenticated another way, such as application passwords, don't need it.

### Caching

Entries are never edited in place from a reader's point of view: each insert, update or delete adds a new entry. A request for a window of time that has already passed always gets the same answer, so a CDN or page cache can keep it.

Read handlers call `WPCOM_Liveblog::prevent_caching_if_needed()` before returning. It does one of two things:

* If the handler marked the response as uncacheable, it sends core's `nocache_headers()`.
* Otherwise, if the `entries` route was asked for a window that ends in the future, it sends `Cache-control: max-age=<seconds until end_time>` and a matching `Expires` header.

| Route | Headers set by Liveblog |
|-------|-------------------------|
| `entries` | `max-age` until `end_time` if it's in the future. None otherwise. |
| `entry`, `lazyload`, `get-entries`, `jump-to-key-event` | No-cache headers when the response has at least one entry. None otherwise. |
| `get-key-events` | None. |
| `crud`, `preview`, `post_state`, `authors`, `hashtags` | None. |

Core adds its own no-cache headers to every REST response for logged-in users (the `rest_send_nocache_headers` filter).

The front end rounds both polling timestamps down to a multiple of the refresh interval, so visitors on the same liveblog request the same URLs and share cache entries.

## The entry object

Every route that returns entries uses the shape built by `WPCOM_Liveblog_Entry::for_json()`:

```json
{
  "id": "456",
  "type": "new",
  "render": "<p>Kick-off at Wembley.</p>",
  "content": "Kick-off at Wembley.",
  "css_classes": "liveblog byuser comment-author-editor even thread-even depth-1 liveblog-entry liveblog-entry-class-456",
  "timestamp": 1764849600,
  "authors": [
    { "id": 2, "key": "editor", "name": "Ed Itor", "avatar": "<img … />" }
  ],
  "entry_time": 1764849600,
  "share_link": "https://example.com/2026/12/04/match-report/#456",
  "key_event": false
}
```

| Field | Type | Description |
|-------|------|-------------|
| `id` | string | The entry ID. For an update or delete, the ID of the original entry it replaces, so the client can find the entry to change. |
| `type` | string | `new`, `update` or `delete`. A `delete` entry has empty `render` and `content`. |
| `render` | string | The content rendered as HTML, with embeds and shortcodes processed. Restricted shortcodes are blocked. |
| `content` | string | The stored content, passed through `liveblog_before_edit_entry` (for example, emoji images turned back into `:emoji:`). This is what the editor loads. |
| `css_classes` | string | Space-separated classes from `get_comment_class()` for the original entry. When the entry's authors are hidden, the classes that identify its user (`comment-author-*`, `byuser` and `bypostauthor`) are left out. |
| `timestamp` | integer | Unix timestamp (GMT) of this entry, or of this edit for an update or delete. |
| `authors` | array | The entry author followed by any contributors, each with `id`, `key` (lowercase nicename), `name` and `avatar` (an `<img>` tag). Empty when the entry was saved without a selected author. |
| `entry_time` | integer | Unix timestamp (GMT) of the original entry. If the original has been deleted for good, the entry's own time. |
| `share_link` | string | The post permalink with `#<id>` appended. |
| `key_event` | boolean | Whether the entry is a key event. |
| `key_event_content` | string | Present only when `key_event` is true. The content formatted by the post's key event format. |

`key_event` and `key_event_content` are added by `WPCOM_Liveblog_Entry_Key_Events` through the `liveblog_entry_for_json` filter. Use the same filter to add your own fields; see [Hooking into entries](entry-hooks.md).

## Routes

Paths below are relative to the base URL.

### `GET /{post_id}/entries/{start_time}/{end_time}`

Returns entries whose timestamp falls between two Unix timestamps, inclusive. This is the polling route: the client asks for everything since the newest entry it has.

**Permission:** [read](#read-routes-can_read_liveblog).

**Parameters**

| Name | In | Type | Required | Description |
|------|----|------|----------|-------------|
| `post_id` | path | integer | yes | The liveblog post. |
| `start_time` | path | integer | yes | Start of the window, Unix timestamp. |
| `end_time` | path | integer | yes | End of the window, Unix timestamp. |

**Response**

| Key | Type | Description |
|-----|------|-------------|
| `entries` | array | [Entry objects](#the-entry-object) in the window, oldest first. Includes `update` and `delete` entries so the client can apply them. |
| `latest_timestamp` | integer or null | The newest `timestamp` among the returned entries. `null` when there are none. |
| `refresh_interval` | integer | Seconds the client should wait before polling again. 10 by default, 2 when `WP_DEBUG` is on. Filter with `liveblog_refresh_interval` or `liveblog_post_{post_id}_refresh_interval`. |
| `pages` | integer or false | The number of pages the whole liveblog fills at the lazy-loading page size. `false` when the window has no entries. |

Since 1.14.0, one request returns at most 100 entries (`WPCOM_Liveblog::MAX_ENTRIES_PER_REQUEST`), the oldest 100 in the window. The client moves its start time on from the last entry it receives and gets the rest on later polls. Only a burst of more than 100 entries within one refresh interval stops a client from catching up without a page reload. The same limit applies to the legacy `<permalink>/liveblog/<start>/<end>/` endpoint.

**Caching:** if `end_time` is in the future, the response carries `max-age` set to the seconds until `end_time`.

### `POST /{post_id}/crud`

Inserts, updates or deletes an entry, or removes the key event flag from one.

**Permission:** [write](#write-routes-can_edit_liveblog_entries).

**Parameters**

Send the body as JSON with `Content-Type: application/json`. `crud_action` is read from any part of the request, but the other fields are read from the JSON body only, so form-encoded values for them are ignored.

| Name | Type | Required | Description |
|------|------|----------|-------------|
| `crud_action` | string | yes | One of `insert`, `update`, `delete` or `delete_key` (`WPCOM_Liveblog::is_valid_crud_action()`). Anything else returns `400 rest_invalid_param`. |
| `content` | string | no | The entry content. Non-string values become an empty string. Sanitized with `wp_filter_post_kses()` before it's stored, and restricted shortcodes are removed. |
| `entry_id` | integer | for `update`, `delete`, `delete_key` | The entry to change. It must be a liveblog entry on this post. |
| `author_id` | integer | no | The user to show as the entry's author. The user must have `edit_posts`. If it's missing or not allowed, the entry is stored as the current user (for `insert`) or the original author (for `update`) and its authors are hidden. |
| `contributor_ids` | array of integers | no | Extra users to show with the author. Users without `edit_posts` are dropped. Omitting the field, or sending an empty value, clears the contributors. |

What each action does:

* `insert` adds a new entry.
* `update` adds an entry that replaces `entry_id`, and updates the original entry's content.
* `delete` adds an empty entry that replaces `entry_id`, deletes that entry's earlier edits for good, and moves the original to the trash.
* `delete_key` removes the key event flag from `entry_id`, removes `/key` from `content`, then runs `update`. Send the entry's current content, or the update replaces it with an empty string.

**Response**

```json
{
  "entries": [ { "id": "456", "type": "update", "…": "…" } ],
  "latest_timestamp": null
}
```

`entries` holds the one [entry object](#the-entry-object) just written. `latest_timestamp` is always `null`, so the client doesn't skip entries other people posted in the meantime.

**Errors:** a failed action returns a `WP_Error` with status `500`. Codes are `entry-delete` (missing `entry_id`), `entry-not-found` (the entry doesn't exist, isn't a liveblog entry, or belongs to another post), `entry-invalid-args`, `comment-insert`, `get-comment` and `get-userdata`.

### `GET /{post_id}/lazyload/{max_time}/{min_time}`

Returns older entries for lazy loading as the reader scrolls down.

**Permission:** [read](#read-routes-can_read_liveblog).

**Parameters**

| Name | In | Type | Required | Description |
|------|----|------|----------|-------------|
| `post_id` | path | integer | yes | The liveblog post. |
| `max_time` | path | integer | yes | Return entries older than this Unix timestamp (exclusive). `0` turns off both bounds. |
| `min_time` | path | integer | yes | Return entries newer than this Unix timestamp (exclusive). `0` means no lower bound. Ignored when `max_time` is `0`. |
| `index` | query | integer | no | Echoed back in the response. |

**Response**

| Key | Type | Description |
|-----|------|-------------|
| `entries` | array | Up to one page of [entry objects](#the-entry-object), newest first. An edited entry appears once, as the original with its latest content. A deleted entry can appear as a `delete` entry. |
| `index` | integer | The `index` query parameter, or `0`. |

The page size is 5 by default. Change it with the `liveblog_number_of_entries` filter; values above 100 are capped at 100.

### `GET /{post_id}/entry/{entry_id}`

Returns one entry, with the timestamps of its neighbors.

**Permission:** [read](#read-routes-can_read_liveblog).

**Parameters**

| Name | In | Type | Required | Description |
|------|----|------|----------|-------------|
| `post_id` | path | integer | yes | The liveblog post. |
| `entry_id` | path | integer | yes | The entry ID (the original ID, for an edited entry). |
| `index` | query | integer | no | Echoed back in the response. |

**Response**

When the entry exists on this post:

| Key | Type | Description |
|-----|------|-------------|
| `entries` | array | One [entry object](#the-entry-object). |
| `index` | integer | The `index` query parameter, or `0`. |
| `nextTimestamp` | integer | Timestamp of the next newer entry, or `0` if this is the newest. |
| `previousTimestamp` | integer | Timestamp of the next older entry, or `0` if this is the oldest. |

When it doesn't, the response is `{ "entries": [] }` with status `200`.

### `POST /{post_id}/preview`

Renders entry content as it would appear once published, without saving it.

**Permission:** [write](#write-routes-can_edit_liveblog_entries).

**Parameters**

| Name | Type | Required | Description |
|------|------|----------|-------------|
| `entry_content` | string | yes | The content to render. Send it in a JSON body with `Content-Type: application/json`: the handler reads only the JSON body, so a form-encoded value passes the required check but renders as empty. |

The content goes through `wp_filter_post_kses()`, the `liveblog_before_preview_entry` filter (which strips restricted shortcodes and runs the entry features), and the same rendering as a saved entry. Hashtags in the content are created as terms in the `hashtags` taxonomy if they don't exist yet.

**Response**

```json
{ "html": "<p>Rendered entry content</p>" }
```

### `GET /{post_id}/authors/{term}`

Searches for users to suggest when an editor types `@`.

**Permission:** [write](#write-routes-can_edit_liveblog_entries). Before 1.12.0 the route was `/authors/{term}` and had no post ID; that form no longer exists.

**Parameters**

| Name | In | Type | Required | Description |
|------|----|------|----------|-------------|
| `post_id` | path | integer | yes | The liveblog post. Used only for the permission check. |
| `term` | path | string | no | The search text. Everything after `/authors/` is used. An empty term returns the first 10 users. |

**Response**

An array of up to 10 users with the `edit_posts` capability whose login, nicename or display name starts with `term`. Email addresses aren't searched.

```json
[
  { "id": 2, "key": "editor", "name": "Ed Itor", "avatar": "<img … />" }
]
```

`avatar` is a 20 pixel `get_avatar()` image. Change the user list with the `liveblog_author_list` filter, which receives the `get_users()` result and the term.

### `GET /{post_id}/hashtags/{term}`

Searches existing hashtags to suggest when an editor types `#`.

**Permission:** [write](#write-routes-can_edit_liveblog_entries).

**Parameters**

| Name | In | Type | Required | Description |
|------|----|------|----------|-------------|
| `post_id` | path | integer | yes | The liveblog post. Used only for the permission check. |
| `term` | path | string | no | The search text. Everything after `/hashtags/` is used. An empty term returns the first 10 hashtags. |

**Response**

An array of up to 10 `WP_Term` objects from the `hashtags` taxonomy whose slug contains `term`, including hashtags that no entry uses any more. Each has the standard term fields (`term_id`, `name`, `slug`, `term_group`, `term_taxonomy_id`, `taxonomy`, `description`, `parent`, `count`, `filter`).

The route is only registered when the hashtags feature is on. If it's turned off with the `liveblog_features` filter, requests get a `404`. Before 1.14.0 the route was registered anyway and returned a `500` with an `invalid_taxonomy` error.

### `POST /{post_id}/post_state`

Enables, archives or disables liveblog on a post, and saves the key events settings. The admin meta box uses it.

**Permission:** [write](#write-routes-can_edit_liveblog_entries).

**Parameters**

The parameters can be sent as JSON, form fields or query string. All four are required: a missing one returns `400 rest_missing_callback_param`, but an empty value is accepted.

| Name | Type | Required | Description |
|------|------|----------|-------------|
| `state` | string | yes | `enable`, `archive` or `disable`. Any other value leaves the liveblog state alone. The meta box sends `liveblog-key-template-save` to save only the key events settings. |
| `template_name` | string | yes | Key events template: `timeline`, `list` or a template added with the `liveblog_key_templates` filter. Unknown names fall back to `timeline`. Saved only when `state` is `liveblog-key-template-save`. |
| `template_format` | string | yes | Key events format: `first-linebreak`, `first-sentence`, `full` or a format added with the `liveblog_key_formats` filter. Unknown formats fall back to `first-linebreak`. Saved only when `state` is `liveblog-key-template-save`. |
| `limit` | integer | yes | Maximum number of key events to show. `0` shows all. Saved only when `state` is `liveblog-key-template-save`. |

The route fires `liveblog_admin_settings_update` with an array of exactly these keys, and the post ID:

```php
array(
	'state'                        => $state,
	'liveblog-key-template-name'   => $template_name,
	'liveblog-key-template-format' => $template_format,
	'liveblog-key-limit'           => $limit,
)
```

Fields that other code adds to the meta box with `liveblog_admin_add_settings` never reach this array through the REST route. See [Extending the admin meta box](admin-meta-box.md).

Changing the state also fires `liveblog_enable_post`, `liveblog_archive_post` or `liveblog_disable_post`, and, when auto-archiving is on, sets a new auto-archive date when a liveblog is enabled for the first time or re-enabled from archive. See [Auto-archiving](auto-archive.md).

**Response**

A JSON string holding the meta box HTML, rendered for the new state. The response is `false` if the post is a revision.

### `GET /{post_id}/get-entries/{page}/{last_known_entry}`

Returns one page of current entries. The front end uses it for the first page and for pagination.

**Permission:** [read](#read-routes-can_read_liveblog).

**Parameters**

| Name | In | Type | Required | Description |
|------|----|------|----------|-------------|
| `post_id` | path | integer | yes | The liveblog post. |
| `page` | path | integer | yes | The page number, starting at 1. |
| `last_known_entry` | path | string | yes | `<entry_id>-<timestamp>` of the newest entry the client has. Pages are counted from that entry, so entries added since don't shift later pages. Any value without a hyphen (the front end sends `latest` for page 1) counts from the newest entry. |

**Response**

| Key | Type | Description |
|-----|------|-------------|
| `entries` | array | Up to one page of current [entry objects](#the-entry-object), newest first. |
| `page` | integer | The page returned. |
| `pages` | integer | Total number of pages. |
| `total` | integer | Total number of entries counted from `last_known_entry`. |

The page size is the lazy-loading page size: 5 by default, set with `liveblog_number_of_entries`. If `last_known_entry` names an entry that doesn't exist, counting starts from the newest entry.

### `GET /{post_id}/get-key-events/{last_known_entry}`

Returns every entry marked as a key event.

**Permission:** [read](#read-routes-can_read_liveblog).

**Parameters**

| Name | In | Type | Required | Description |
|------|----|------|----------|-------------|
| `post_id` | path | integer | yes | The liveblog post. |
| `last_known_entry` | path | string | yes | Not used by the handler. The front end sends `<entry_id>-<timestamp>` of its newest entry, so the URL, and any cached copy of it, changes when new entries arrive. |

**Response**

A bare array (not wrapped in an object) of [entry objects](#the-entry-object) for all key events, newest first. The key events limit set in the meta box applies to the `[liveblog_key_events]` shortcode, not to this route.

### `GET /{post_id}/jump-to-key-event/{id}/{last_known_entry}`

Returns the page that contains a given entry, so the front end can jump to a key event.

**Permission:** [read](#read-routes-can_read_liveblog).

**Parameters**

| Name | In | Type | Required | Description |
|------|----|------|----------|-------------|
| `post_id` | path | integer | yes | The liveblog post. |
| `id` | path | integer | yes | The entry to find. |
| `last_known_entry` | path | string | yes | `<entry_id>-<timestamp>` of the newest entry the client has, as for `get-entries`. |

**Response**

The same shape as [`get-entries`](#get-post_idget-entriespagelast_known_entry), for the page that holds `id`.

If `id` isn't a current entry on the post, the response has `page` set to `0` and holds the oldest page of entries.

## Legacy endpoints

Before the REST routes existed, the front end called URLs under the post's permalink. `WPCOM_Liveblog::USE_REST_API` is `true`, so the front end now uses REST on every supported WordPress version. The old URLs are still registered and still answer.

`add_rewrite_endpoint()` adds a `liveblog` endpoint to post permalinks. On a liveblog post, `WPCOM_Liveblog::handle_request()` (on `template_redirect`) passes any request with that endpoint to `handle_ajax_request()`, which picks a handler from the start of the suffix:

| URL | Method | Handler |
|-----|--------|---------|
| `<permalink>/liveblog/<start>/<end>/` | GET | `ajax_entries_between()` |
| `<permalink>/liveblog/entry/<entry_id>/` | GET | `ajax_single_entry()` |
| `<permalink>/liveblog/lazyload/<max>/<min>/` | GET | `ajax_lazyload_entries()` |
| `<permalink>/liveblog/preview/` | POST | `ajax_preview_entry()` |
| `<permalink>/liveblog/crud/` | POST | `ajax_crud_entry()` |
| `<permalink>/liveblog/<anything else>` | any | `ajax_unknown()` |

With plain permalinks the same suffixes go in the query string, for example `?p=123&liveblog=1764849600/1764849610`. A request to `<permalink>/liveblog/` with no suffix redirects to the permalink.

The handlers return the same data as their REST counterparts, built by the same `WPCOM_Liveblog` methods:

* `<start>/<end>/` returns the same shape as [`entries`](#get-post_identriesstart_timeend_time), including the 100-entry limit. Both timestamps are required; without them the response is `406`.
* `entry/<entry_id>/` returns the same shape as [`entry`](#get-post_identryentry_id), and accepts `?index=`.
* `lazyload/<max>/<min>/` returns the same shape as [`lazyload`](#get-post_idlazyloadmax_timemin_time). Both timestamps are optional and default to `0`.
* `preview/` takes `entry_content` from the request and returns `{ "html": "…" }`.
* `crud/` takes `crud_action`, `content`, `entry_id`, `author_id` and `contributor_ids` as POST fields. It returns the same shape as the REST [`crud`](#post-post_idcrud) route. Before 1.14.0 a successful request saved the change but then stopped with a PHP fatal error before it responded.

How they differ from REST:

* **Permissions.** The read handlers need the post to be viewable on the front end, because WordPress has to resolve the permalink as a singular liveblog post first. They also refuse password-protected posts until the password cookie is set, with a `403`. `preview/` and `crud/` need `edit_post` on the permalink's post (through `liveblog_current_user_can_edit_liveblog`) and a `wp_rest` nonce in a `_wpnonce` parameter. Both failures return `403`.
* **Sanitizing.** `preview/` and `crud/` pass `content` and `entry_content` through `sanitize_text_field()`, which strips all HTML tags.
* **Errors.** Errors set the HTTP status and put the message in the status line, with an empty body: `403` for permission and nonce failures, `406` for bad input, `500` for a failed write.
* **Caching.** Responses send `Cache-Control: max-age=86400` unless the handler marks them uncacheable or the `entries` window ends in the future, as described under [Caching](#caching). Change the default with the `liveblog_json_return_args` filter, which receives `array( 'cache' => 86400 )` and the response data; set `cache` to `false` to send no-cache headers.
* **Hooks.** `liveblog_ajax_request` fires before each handler, with the handler's method name.

### admin-ajax actions

Three admin-ajax actions remain. All are `wp_ajax_` actions, so they need a logged-in user.

#### `set_liveblog_state_for_post`

`/wp-admin/admin-ajax.php?action=set_liveblog_state_for_post`, handled by `WPCOM_Liveblog::admin_ajax_set_liveblog_state_for_post()`. The meta box used it before the `post_state` route.

| Name | Required | Description |
|------|----------|-------------|
| `post_id` | yes | The post to change. |
| `state` | yes | `enable`, `archive`, `disable`, or another value to leave the state alone. |
| `_wpnonce` | yes | A `wp_rest` nonce. |

It needs `edit_post` on `post_id` (through `liveblog_current_user_can_edit_liveblog`) and the nonce; either failure returns `403`. A revision returns `406`.

Unlike the REST route, it passes the whole of `$_REQUEST` to `liveblog_admin_settings_update`, so custom meta box fields do arrive. It returns the meta box HTML as a JSON string.

#### `liveblog_authors` and `liveblog_terms`

`/wp-admin/admin-ajax.php?action=liveblog_authors&post_id=<id>&autocomplete=<term>` and `?action=liveblog_terms&post_id=<id>&autocomplete=<term>` return the same arrays as the [`authors`](#get-post_idauthorsterm) and [`hashtags`](#get-post_idhashtagsterm) routes. They need `edit_post` on `post_id` and don't check a nonce. A failed permission check returns `403` with `{"success":false,"data":null}`.

They're registered only while the authors or hashtags feature is enabled.

## See also

* [Hooking into entries](entry-hooks.md): filters that change entries before they're saved, previewed or returned.
* [Extending the admin meta box](admin-meta-box.md): adding fields to the meta box and handling them.
* [WebSocket support](websockets.md): pushing new entries to readers instead of polling.
