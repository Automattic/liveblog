# Hooks reference

Every action and filter that Liveblog fires, with its parameters, defaults and when it runs.

File paths are relative to the plugin root. For task-based examples, see [Customization](customization.md), [Hooking into entries](entry-hooks.md) and [Extending the admin meta box](admin-meta-box.md).

Core WordPress hooks that Liveblog only re-applies (`comment_text`, `embed_handler_html`, `embed_oembed_html`, `embed_oembed_discover`, `oembed_ttl` and `widget_title`) are not listed. Neither is `auto_archive_check_hook`, the WP-Cron event Liveblog schedules for [auto-archiving](auto-archive.md).

* [When hooks are applied](#when-hooks-are-applied)
* [Setup and post types](#setup-and-post-types)
* [Output and templates](#output-and-templates)
* [Entries lifecycle](#entries-lifecycle)
* [Entry rendering and embeds](#entry-rendering-and-embeds)
* [Entry features: hashtags, commands, authors and emoji](#entry-features-hashtags-commands-authors-and-emoji)
* [Key events](#key-events)
* [Lazy loading and polling](#lazy-loading-and-polling)
* [REST and permissions](#rest-and-permissions)
* [Admin meta box and liveblog state](#admin-meta-box-and-liveblog-state)
* [AMP](#amp)
* [WebSocket](#websocket)
* [Schema metadata](#schema-metadata)

## When hooks are applied

Most hooks run during a request, so a callback added from a plugin or a theme's `functions.php` works. Some are applied earlier than you might expect:

* **While Liveblog's main file loads.** `WPCOM_Liveblog::load()` runs as soon as `liveblog.php` is included, and it applies `liveblog_features`, `liveblog_{$feature}_prefixes`, `liveblog_{$feature}_regex`, the four class prefix filters, the four `*_revert_regex` filters, `liveblog_active_emojis`, `liveblog_cdn_emojis` and `liveblog_embed_sdks` there and then. Callbacks for these must be added before Liveblog loads: from an mu-plugin, or before the code that loads Liveblog. A theme's `functions.php` or a plugin that loads after Liveblog is too late.
* **On `after_setup_theme` (priority 10).** `liveblog_active_commands`.
* **When the front-end settings are built.** Since 1.14.0, `liveblog_extend_autocomplete`, the four `*_config` filters and `liveblog_emoji_map` are applied the first time the autocomplete config is needed, on `wp_enqueue_scripts` for a liveblog post. Before 1.14.0 they were applied while the main file loaded. `liveblog_emoji_map` is also applied each time an entry with an emoji is saved.
* **On `init` (priority 10).** `liveblog_supported_post_types`, `liveblog_auto_archive_days` and `after_liveblog_init`.
* **On `init` (priority 11).** `liveblog_key_templates` and `liveblog_key_formats`.

## Setup and post types

### `liveblog_supported_post_types`

The post types that can be liveblogs. Liveblog adds `liveblog` post type support to each one, which controls where the meta box appears and which posts load the liveblog on the front end. Applied on `init`.

* **Type:** filter
* **Parameters:** `string[] $post_types`
* **Default:** `array( 'post' )`
* **Since:** 1.10.0
* **File:** `classes/class-wpcom-liveblog.php`

```php
add_filter(
	'liveblog_supported_post_types',
	function ( $post_types ) {
		$post_types[] = 'page';
		return $post_types;
	}
);
```

### `after_liveblog_init`

Fires at the end of `WPCOM_Liveblog::init()`, after supported post types and the auto-archive setting have been read. The name has no `liveblog_` prefix for historical reasons.

* **Type:** action
* **Parameters:** none
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_auto_archive_days`

The number of days after the latest entry at which a liveblog is archived automatically. `null` turns auto-archiving off. Applied on `init`. See [Auto-archiving](auto-archive.md).

* **Type:** filter
* **Parameters:** `int|null $days`
* **Default:** `null` (off)
* **File:** `classes/class-wpcom-liveblog.php`

## Output and templates

### `liveblog_add_to_content`

The markup Liveblog adds to the post content for the React app to render into. Applied on `the_content` (priority 20) on the initial page request for a liveblog post. The result is passed through `wp_kses_post()`. AMP pages don't use it.

* **Type:** filter
* **Parameters:** `string $liveblog_output`, `string $content` (the post content), `int $post_id`
* **Default:** `<div id="wpcom-liveblog-container" class="{$post_id}"></div>`
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_output_at_top`

Whether the liveblog goes before the post content instead of after it. Only a strict `true` moves it.

* **Type:** filter
* **Parameters:** `bool $at_top`
* **Default:** `false`
* **Since:** 1.10.0
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_load_default_styles`

Whether to load Liveblog's front-end stylesheet (`build/app.css`). On AMP pages it also controls `build/amp.css`, but only when the theme declares `amp` support. In AMP Reader mode the AMP styles are printed whatever this filter returns. Admin styles are not affected.

* **Type:** filter
* **Parameters:** `bool $load_styles`
* **Default:** `true`
* **Since:** 1.11.0
* **Files:** `classes/class-wpcom-liveblog.php`, `classes/class-wpcom-liveblog-amp.php`

### `liveblog_template_path`

An extra directory to look for Liveblog's PHP templates in. Applied on `template_redirect` for a liveblog post. Templates are looked up in the child theme's `liveblog/` directory first, then the parent theme's, then this path, then the plugin's `templates/` directory. A value that isn't an existing directory is ignored. See [Overriding default templates](customization.md#overriding-default-templates).

* **Type:** filter
* **Parameters:** `string|null $path` (absolute, without a trailing slash), `int $post_id`
* **Default:** `null`
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_settings`

The settings passed to the front-end app as `window.liveblog_settings`. Applied on `wp_enqueue_scripts` for a liveblog post (not on AMP pages). The array includes the post ID and state, the current user, nonces, the entries endpoint URL, timestamps, date and time formats, polling settings, the enabled features, autocomplete config and translated strings. Liveblog itself adds an `embed_sdks` key at priority 10 (see [`liveblog_embed_sdks`](#liveblog_embed_sdks)).

* **Type:** filter
* **Parameters:** `array $settings`
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_default_image_size`

The image size the editor inserts after an upload. The front end picks this size from the uploaded attachment's sizes. Passed to the front end as `default_image_size`.

* **Type:** filter
* **Parameters:** `string $size`
* **Default:** `'full'`
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_author_list_debounce_time`

The debounce time, in milliseconds, for the author list. It is passed to the front end as `author_list_debounce_time`, but the current React app doesn't read that setting, so changing it has no visible effect.

* **Type:** filter
* **Parameters:** `int $time`
* **Default:** `500`
* **Since:** 1.9.2
* **File:** `classes/class-wpcom-liveblog.php`

## Entries lifecycle

Each entry is a comment. An update or a delete inserts a new comment that replaces the original, so the comment ID passed to the actions below is the ID of that new comment. See [Hooking into entries](entry-hooks.md) for examples.

### `liveblog_before_insert_entry`

The arguments for a new entry, before it is saved. Content has not been sanitized yet; `wp_filter_post_kses()` runs after this filter. Liveblog's own callbacks run here too: `#hashtag`, `/command`, `@author` and `:emoji:` conversion (priority 10), restricted shortcode stripping (10) and the auto-archive expiry update (10).

* **Type:** filter
* **Parameters:** `array $args`, with the keys `post_id`, `content`, `entry_id`, `author_id`, `contributor_ids` and `user` (the current `WP_User`)
* **Return:** `array`
* **File:** `classes/class-wpcom-liveblog-entry.php`

### `liveblog_insert_entry`

Fires after a new entry is saved, and after its contributors are stored. Command `_after` actions run from here (see [`liveblog_command_{$type}_after`](#liveblog_command_type_after)).

* **Type:** action
* **Parameters:** `int $comment_id`, `int $post_id`
* **File:** `classes/class-wpcom-liveblog-entry.php`

### `liveblog_before_update_entry`

The arguments for an edited entry, before the replacement is saved. `user` is the original author, or the author picked in the editor. Removing a key event (`delete_key`) also goes through this filter.

* **Type:** filter
* **Parameters:** `array $args`, with the same keys as [`liveblog_before_insert_entry`](#liveblog_before_insert_entry)
* **Return:** `array`
* **File:** `classes/class-wpcom-liveblog-entry.php`

### `liveblog_update_entry`

Fires after the replacement entry is saved. It fires before the replacement is linked to the original entry and before the original's content is updated.

* **Type:** action
* **Parameters:** `int $comment_id` (the new comment), `int $post_id`
* **File:** `classes/class-wpcom-liveblog-entry.php`

### `liveblog_delete_entry`

Fires after the empty comment that marks an entry as deleted is saved, and before the original entry is deleted. There is no `before` filter for deletes.

* **Type:** action
* **Parameters:** `int $comment_id` (the new delete marker), `int $post_id`
* **File:** `classes/class-wpcom-liveblog-entry.php`

### `liveblog_before_preview_entry`

The content of an entry being previewed in the editor. The content has already been through `wp_filter_post_kses()`. The array has no `post_id`, unlike the insert and update filters. The feature conversions and restricted shortcode stripping run here as well, so the preview matches what would be saved.

* **Type:** filter
* **Parameters:** `array $entry`, with the single key `content`
* **Return:** `array`
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_preview_entry`

Fires after a preview has been rendered, before it is returned.

* **Type:** action
* **Parameters:** `string $html` (the rendered preview)
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_before_edit_entry`

The stored content of an entry, converted back to what the editor shows. This is where the feature `revert` methods turn generated markup back into `#hashtag`, `/command`, `@author` and `:emoji:`. The result becomes the `content` key of the entry JSON.

* **Type:** filter
* **Parameters:** `string $content`
* **Return:** `string`
* **File:** `classes/class-wpcom-liveblog-entry.php`

### `liveblog_entry_for_json`

The data for one entry, as sent to the front end. Applied to every entry in every response: REST, legacy endpoints, AMP and the JSON-LD metadata. The default keys are `id`, `type` (`new`, `update` or `delete`), `render` (rendered HTML), `content` (editable content), `css_classes`, `timestamp`, `authors`, `entry_time` and `share_link`. Key events add `key_event` and `key_event_content` at priority 10.

* **Type:** filter
* **Parameters:** `array $entry`, `WPCOM_Liveblog_Entry $entry_object`
* **Return:** `array` (cast to an object afterwards)
* **File:** `classes/class-wpcom-liveblog-entry.php`

### `liveblog_entry_request`

Fires when a set of entries is fetched and the set is not empty. It runs for the REST read routes and legacy endpoints that fetch entries by time range, page, lazy-load window or ID. Because AMP pages and the JSON-LD metadata fetch entries the same way, it also fires while those are built.

* **Type:** action
* **Parameters:** `array $result` (the response data, with an `entries` key and, depending on the request, `latest_timestamp`, `refresh_interval`, `pages`, `page`, `total`, `index`, `nextTimestamp` and `previousTimestamp`)
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_entry_request_empty`

Fires instead of `liveblog_entry_request` when the fetched set is empty.

* **Type:** action
* **Parameters:** none
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_userdata`

The user object Liveblog uses for an author picked in the editor and for each contributor. It is not applied to the entry's stored author when building the entry JSON.

* **Type:** filter
* **Parameters:** `WP_User|false $user`, `int $user_id`
* **Default:** `get_userdata( $user_id )`
* **File:** `classes/class-wpcom-liveblog-entry.php`

### `liveblog_author_avatar`

The avatar HTML for a user. Used for entry authors and contributors, and for the current user in the front-end settings (at 20px). The author autocomplete list calls `get_avatar()` directly and does not use this filter.

* **Type:** filter
* **Parameters:** `string $avatar`, `int|string $id_or_email`, `int $size`
* **Default:** `get_avatar( $id_or_email, $size )`
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_entry_avatar_size`

The avatar size, in pixels, for entry authors and contributors.

* **Type:** filter
* **Parameters:** `int $size`
* **Default:** `30`
* **File:** `classes/class-wpcom-liveblog-entry.php`

## Entry rendering and embeds

### `liveblog_entry_restrict_shortcodes`

Shortcodes that can't be used in entries. Keys are shortcode tags; values are the text that replaces them.

* **Type:** filter
* **Parameters:** `array $restricted`
* **Default:** `array( 'liveblog_key_events' => '' )`, so `[liveblog_key_events]` is removed and replaced with nothing
* **Files:** `classes/class-wpcom-liveblog-entry.php`, `classes/class-wpcom-liveblog-amp.php`

The list is applied in three places:

* **On save and preview.** Matching shortcodes are replaced with their value before the entry is stored, and again after kses. This runs on `liveblog_before_insert_entry`, `liveblog_before_update_entry` and `liveblog_before_preview_entry`.
* **On render.** Since 1.14.0, a restricted tag that survives in stored content returns its replacement value instead of running, via `pre_do_shortcode_tag` in `WPCOM_Liveblog_Entry::render_content()`. Shortcodes only run there when [`liveblog_entry_enable_embeds`](#liveblog_entry_enable_embeds) is `true`.
* **On AMP pages.** Since 1.14.0, restricted tags are escaped, so they show as text instead of running. The replacement value is not used on AMP.

The filter runs several times per request, and the save-time result is stored back on `WPCOM_Liveblog_Entry::$restricted_shortcodes` and passed to the next call. Keep callbacks idempotent: set keys rather than appending to values. See [Restricting shortcodes in entries](customization.md#restricting-shortcodes-in-entries).

```php
add_filter(
	'liveblog_entry_restrict_shortcodes',
	function ( $restricted ) {
		$restricted['gallery'] = '';
		return $restricted;
	}
);
```

### `liveblog_entry_enable_embeds`

Whether to auto-embed URLs and run shortcodes when an entry is rendered. Returning `false` skips both. Liveblog's auto-embedding also only runs when the `embed_autourls` option is set.

* **Type:** filter
* **Parameters:** `bool $enable`
* **Default:** `true`
* **File:** `classes/class-wpcom-liveblog-entry.php`

### `liveblog_image_allowed_attributes`

The attributes kept on `<img>` tags when an entry is rendered. Every other attribute is removed. An entry ending in `*` matches a prefix (`data-*`), and `*` on its own keeps every attribute.

* **Type:** filter
* **Parameters:** `string[] $attributes`
* **Default:** `array( 'src', 'alt', 'width', 'height' )`
* **Since:** 1.10.0
* **File:** `classes/class-wpcom-liveblog-entry.php`

### `embed_liveblog_image`

The markup for an image URL that WordPress auto-embeds. Liveblog registers an embed handler (priority 99) for URLs ending in `.png`, `.jpg`, `.jpeg` or `.gif`, optionally followed by a query string. The handler is registered site-wide, so it applies wherever WordPress auto-embeds, not just in entries. The name has no `liveblog_` prefix for historical reasons.

* **Type:** filter
* **Parameters:** `string $embed`, `array $matches`, `array $attr`, `string $url`, `array $rawattr`
* **Default:** `<img src="{$url}" alt="" />`
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_embed_sdks`

The provider SDK scripts the front end may load. The app loads a provider's SDK only when an entry with that provider's embed markup is rendered. Only the keys `facebook`, `twitter`, `instagram` and `reddit` are recognized: you can change a URL, or remove a key to never load that SDK, but a new key has no effect. Applied while the plugin loads.

* **Type:** filter
* **Parameters:** `array $sdks` (provider name => script URL)
* **Default:** the Facebook, Twitter, Instagram and Reddit SDK URLs
* **File:** `classes/class-wpcom-liveblog-entry-embed-sdks.php`

## Entry features: hashtags, commands, authors and emoji

Entries support `#hashtags`, `/commands`, `@authors` and `:emoji:`. When an entry is saved, each feature converts what it recognizes into markup; when it is edited, the feature converts the markup back. See [Customization](customization.md#entry-features).

Feature names are plural (`commands`, `emojis`, `hashtags`, `authors`) and are used in the dynamic hook names. The other feature filters use singular names (`liveblog_hashtag_class`, `liveblog_command_config`). The table shows which name each hook uses.

| Feature | `$feature` (dynamic hooks) | Class prefix filter | Config filter | Revert regex filter |
|---|---|---|---|---|
| Hashtags | `hashtags` | `liveblog_hashtag_class` | `liveblog_hashtag_config` | `liveblog_hashtag_revert_regex` |
| Commands | `commands` | `liveblog_command_class` | `liveblog_command_config` | `liveblog_command_revert_regex` |
| Emoji | `emojis` | `liveblog_emoji_class` | `liveblog_emoji_config` | `liveblog_emoji_revert_regex` |
| Authors | `authors` | `liveblog_author_class` | `liveblog_author_config` | `liveblog_author_revert_regex` |

There is no `liveblog_hashtags_class` (plural) filter. Earlier versions of these docs used that name.

All the hooks in this section, apart from `liveblog_active_commands`, `liveblog_command_type`, `liveblog_author`, `liveblog_author_list` and the command `_before` and `_after` hooks, are applied while the plugin loads. See [When hooks are applied](#when-hooks-are-applied).

### `liveblog_features`

The features to enable. Each name loads the class `WPCOM_Liveblog_Entry_Extend_Feature_{Name}`, so an unknown name causes a fatal error. The front end reads the autocomplete config by position (commands, emoji, hashtags, authors), so removing or reordering features breaks autocomplete for the features that move.

* **Type:** filter
* **Parameters:** `string[] $features`
* **Default:** `array( 'commands', 'emojis', 'hashtags', 'authors' )`
* **File:** `classes/class-wpcom-liveblog-entry-extend.php`

### `liveblog_{$feature}_prefixes`

The characters that start a feature, for example `#` for hashtags. Values are inserted into a regular expression without escaping, so escape regex special characters yourself. This changes what the server converts on save; the editor's autocomplete triggers (`@`, `#`, `/`, `:`) are fixed in the front end.

* **Type:** filter
* **Hook names:** `liveblog_commands_prefixes`, `liveblog_emojis_prefixes`, `liveblog_hashtags_prefixes`, `liveblog_authors_prefixes`
* **Parameters:** `string[] $prefixes`
* **Defaults:** commands `array( '/', '\x{002f}' )`, emoji `array( ':', '\x{003a}' )`, hashtags `array( '#', '\x{ff03}' )`, authors `array( '@', '\x{0040}' )`
* **File:** `classes/class-wpcom-liveblog-entry-extend.php`

```php
// In an mu-plugin: use ! instead of # for hashtags.
add_filter(
	'liveblog_hashtags_prefixes',
	function () {
		return array( '!' );
	}
);
```

### `liveblog_{$feature}_regex`

The regular expression a feature uses to find matches, built from its prefixes. Group 1 must match the whole token (prefix and name) and group 2 the name alone.

* **Type:** filter
* **Hook names:** `liveblog_commands_regex`, `liveblog_emojis_regex`, `liveblog_hashtags_regex`, `liveblog_authors_regex`
* **Parameters:** `string $regex`
* **File:** `classes/class-wpcom-liveblog-entry-extend.php`

Two features change the value afterwards. The emoji feature inserts its prefixes and widens the allowed characters in whatever this filter returns. The hashtag feature replaces the regex with its own when it loads, so `liveblog_hashtags_regex` has no effect.

### `liveblog_extend_autocomplete`

The autocomplete config sent to the front end as `autocomplete` in [`liveblog_settings`](#liveblog_settings). Each feature appends its config at priority 10, in the order of [`liveblog_features`](#liveblog_features). The front end reads the entries by position, so append rather than prepend.

* **Type:** filter
* **Parameters:** `array $config`
* **Default:** `array()`, then one entry per feature
* **File:** `classes/class-wpcom-liveblog-entry-extend.php`

### `liveblog_hashtag_class`

The class prefix for hashtags. A hashtag is saved as a link (or a `<span>` if the term link fails) with the classes `liveblog-hash {$prefix}{$slug}`, and the entry container gets the `{$prefix}{$slug}` class too.

* **Type:** filter
* **Parameters:** `string $prefix`
* **Default:** `'term-'`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-hashtags.php`

### `liveblog_hashtag_config`

The hashtag autocomplete config. The front end uses its `url` to search hashtags; the URL is built with a `%POST_ID%` placeholder that is replaced with the current post ID when the page loads.

* **Type:** filter
* **Parameters:** `array $config`, with the keys `type`, `cache`, `regex`, `replacement`, `trigger`, `displayKey`, `name`, `template`, `replaceText` and `url`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-hashtags.php`

### `liveblog_hashtag_revert_regex`

The pattern used to turn saved hashtag markup back into `#hashtag` when an entry is edited. The default matches the `<span class="liveblog-hash {$prefix}…">…</span>` form.

* **Type:** filter
* **Parameters:** `string $regex` (without delimiters)
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-hashtags.php`

### `liveblog_active_commands`

The commands that are recognized in entries. Applied on `after_setup_theme` (priority 10), so add callbacks before then. Liveblog adds `key` at priority 10. A matched command is saved as `<span class="liveblog-command type-{$command}">{$command}</span>`, and the entry container gets the `type-{$command}` class.

* **Type:** filter
* **Parameters:** `string[] $commands`
* **Default:** `array()`, then `array( 'key' )`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-commands.php`

```php
add_filter(
	'liveblog_active_commands',
	function ( $commands ) {
		$commands[] = 'breaking';
		return $commands;
	}
);

add_action(
	'liveblog_command_breaking_after',
	function ( $content, $entry_id, $post_id ) {
		update_post_meta( $post_id, 'latest_breaking_entry', $entry_id );
	},
	10,
	3
);
```

### `liveblog_command_type`

A matched command name, before it is checked against [`liveblog_active_commands`](#liveblog_active_commands). Use it to map aliases to a command.

* **Type:** filter
* **Parameters:** `string $type`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-commands.php`

### `liveblog_command_{$type}_before`

Filters an entry's content when it contains the command `$type`, after the command has been turned into markup. Applied on insert, update and preview, once for each time the command appears.

* **Type:** filter
* **Hook names:** for example `liveblog_command_key_before`
* **Parameters:** `string $content`
* **Return:** `string`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-commands.php`

### `liveblog_command_{$type}_after`

Fires after a new entry containing the command `$type` is saved. It runs from `liveblog_insert_entry`, so it does not fire when an existing entry is edited. Liveblog uses `liveblog_command_key_after` to mark key events.

* **Type:** action
* **Hook names:** for example `liveblog_command_key_after`
* **Parameters:** `string $content` (the saved content), `int $entry_id`, `int $post_id`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-commands.php`

Before 1.14.0 the command name was read back with `ltrim()`, which strips any of the characters in the class prefix rather than the prefix itself. With the default `type-` prefix, a command whose name started with `t`, `y`, `p`, `e` or `-` lost those letters: `/photo` fired `liveblog_command_hoto_after`. Since 1.14.0 the full name is used, and the old name still fires through `do_action_deprecated()` when it differs, so existing callbacks keep working with a deprecation notice. `key` was never affected.

### `liveblog_command_class`

The class prefix for commands. Applied while the plugin loads, and again when the front-end settings are built (as `command_class`).

* **Type:** filter
* **Parameters:** `string $prefix`
* **Default:** `'type-'`
* **Files:** `classes/class-wpcom-liveblog-entry-extend-feature-commands.php`, `classes/class-wpcom-liveblog.php`

### `liveblog_command_config`

The command autocomplete config. Its `data` key is the list of commands from [`liveblog_active_commands`](#liveblog_active_commands). Before 1.14.0 the config was built while the plugin loaded, before that filter was applied, so `data` was always empty and typing `/` suggested nothing.

* **Type:** filter
* **Parameters:** `array $config`, with the keys `trigger`, `data`, `displayKey`, `regex`, `replacement`, `replaceText`, `name` and `template`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-commands.php`

### `liveblog_command_revert_regex`

The pattern used to turn saved command markup back into `/command` when an entry is edited.

* **Type:** filter
* **Parameters:** `string $regex` (without delimiters)
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-commands.php`

### `liveblog_author_class`

The class prefix for author mentions. A mention is saved as a link to the author's posts with the classes `liveblog-author {$prefix}{$nicename}`, and the entry container gets the `{$prefix}{$nicename}` class too.

* **Type:** filter
* **Parameters:** `string $prefix`
* **Default:** `'author-'`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-authors.php`

### `liveblog_author_config`

The author autocomplete config. The front end uses its `url` to search authors; the URL contains a `%POST_ID%` placeholder that is replaced with the current post ID.

* **Type:** filter
* **Parameters:** `array $config`, with the keys `type`, `cache`, `url`, `displayKey`, `search`, `regex`, `replacement`, `template`, `trigger`, `name` and `replaceText`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-authors.php`

### `liveblog_author_list`

The users that can be mentioned. Applied in two places, with different user fields:

* When an entry is saved or previewed, to decide which `@name` mentions are real. `$term` is `''`, and each user object has only `user_nicename`.
* When the editor searches authors, through the REST `authors` route or the `liveblog_authors` admin-ajax action. Up to 10 users with `ID`, `user_nicename` and `display_name`.

* **Type:** filter
* **Parameters:** `array $users`, `string $term`
* **Default:** users with the `edit_posts` capability
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-authors.php`

### `liveblog_author`

A matched `@name`, before it is checked against the lowercased nicenames from [`liveblog_author_list`](#liveblog_author_list).

* **Type:** filter
* **Parameters:** `string $author`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-authors.php`

### `liveblog_author_revert_regex`

The pattern used to turn saved author links back into `@name` when an entry is edited.

* **Type:** filter
* **Parameters:** `string $regex` (without delimiters)
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-authors.php`

### `liveblog_emoji_class`

The class prefix for emoji. An emoji is saved as an `<img>` with the classes `liveblog-emoji {$prefix}{$name}`, and the entry container gets the `{$prefix}{$name}` class too.

* **Type:** filter
* **Parameters:** `string $prefix`
* **Default:** `'emoji-'`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-emojis.php`

### `liveblog_active_emojis`

The emoji that are recognized, as name => Unicode code point (hexadecimal). The image file name is the lowercased code point plus `.png`.

* **Type:** filter
* **Parameters:** `array $emojis`
* **Default:** a built-in list, for example `'+1' => '1F44D'`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-emojis.php`

### `liveblog_cdn_emojis`

The base URL for emoji images.

* **Type:** filter
* **Parameters:** `string $url` (with a trailing slash)
* **Default:** `'//s.w.org/images/core/emoji/72x72/'`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-emojis.php`

### `liveblog_emoji_map`

One emoji, as used for autocomplete and when an emoji is saved. `image` is the file name without `.png`.

* **Type:** filter
* **Parameters:** `array $emoji`, with the keys `key`, `name` and `image`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-emojis.php`

### `liveblog_emoji_config`

The emoji autocomplete config. Its `data` key holds every emoji from [`liveblog_emoji_map`](#liveblog_emoji_map).

* **Type:** filter
* **Parameters:** `array $config`, with the keys `type`, `data`, `search`, `replacement`, `displayKey`, `replaceText`, `trigger`, `name`, `cdn` and `template`
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-emojis.php`

### `liveblog_emoji_revert_regex`

The pattern used to turn saved emoji images back into `:name:` when an entry is edited.

* **Type:** filter
* **Parameters:** `string $regex` (without delimiters)
* **File:** `classes/class-wpcom-liveblog-entry-extend-feature-emojis.php`

## Key events

An entry containing `/key` is a key event. Key events are listed by the `[liveblog_key_events]` shortcode and the Liveblog key events widget. See [Customizing the key events shortcode](customization.md#customizing-the-key-events-shortcode).

### `liveblog_key_templates`

The key event templates offered in the meta box. Applied on `init` (priority 11). Each value is `array( $template_file, $wrapper_element, $css_class )`.

Since 1.7 the React front end renders key events, so the template file, wrapper element and CSS class have no effect on the output. Only the key (the template name) is used: it appears in the meta box dropdown, and a saved choice must be one of the keys. The three values are still passed to `liveblog-key-events.php` as `$template`, `$wrap` and `$class`, so only a theme that overrides that template can use them.

* **Type:** filter
* **Parameters:** `array $templates`
* **Default:** `timeline` and `list`
* **File:** `classes/class-wpcom-liveblog-entry-key-events.php`

### `liveblog_key_formats`

The key event formats offered in the meta box. Applied on `init` (priority 11). Each value is a callable that receives the entry content and returns the text to show, or `false` to show the content unchanged. The format chosen for the post builds the `key_event_content` of each key event in the entry JSON. A post with no format saved uses `first-linebreak`.

* **Type:** filter
* **Parameters:** `array $formats` (name => callable or `false`)
* **Default:** `first-linebreak`, `first-sentence` and `full` (`false`)
* **File:** `classes/class-wpcom-liveblog-entry-key-events.php`

```php
add_filter(
	'liveblog_key_formats',
	function ( $formats ) {
		$formats['plain-text'] = 'wp_strip_all_tags';
		return $formats;
	}
);
```

## Lazy loading and polling

### `liveblog_number_of_entries`

The number of entries per page or lazy-load batch. Used for the initial page, the paged REST route, lazy loading and AMP pages. Values above 100 are capped at 100, and values below 1 are ignored. Read once per request.

* **Type:** filter
* **Parameters:** `int $number`
* **Default:** `5`
* **File:** `classes/class-wpcom-liveblog-lazyloader.php`

### `liveblog_enable_lazyloader`

Meant to turn lazy loading on or off. Nothing calls the method that applies it, so it has no effect.

* **Type:** filter
* **Parameters:** `bool $enabled`
* **Default:** `true`
* **File:** `classes/class-wpcom-liveblog-lazyloader.php`

### `liveblog_refresh_interval`

How often, in seconds, the front end polls for new entries. Sent in the front-end settings and in each time-range response.

On AMP pages the value is converted to milliseconds and raised to amp-live-list's 15 second minimum if it's lower. Before 1.14.0 it was compared with the 15,000 millisecond minimum without converting it, so AMP always polled every 15 seconds.

* **Type:** filter
* **Parameters:** `int $seconds`
* **Default:** `10`, or `2` when `WP_DEBUG` is on
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_post_{$post_id}_refresh_interval`

The same as [`liveblog_refresh_interval`](#liveblog_refresh_interval) for one post, applied after it.

* **Type:** filter
* **Hook names:** for example `liveblog_post_123_refresh_interval`
* **Parameters:** `int $seconds`
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_endpoint_url`

The base URL the front end uses for entry requests. Sent in the front-end settings as `endpoint_url`.

* **Type:** filter
* **Parameters:** `string $url`, `int $post_id`
* **Default:** `{REST base}/liveblog/v1/{$post_id}/`
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_ajax_request`

Fires before one of the legacy `<permalink>/liveblog/…` endpoints handles a request, after the password check. The React front end uses the REST API, so this only fires for direct requests to the legacy endpoints.

* **Type:** action
* **Parameters:** `string $method`, one of `ajax_entries_between`, `ajax_crud_entry`, `ajax_single_entry`, `ajax_lazyload_entries`, `ajax_preview_entry` or `ajax_unknown`
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_json_return_args`

The arguments for a JSON response from a legacy endpoint or the `set_liveblog_state_for_post` admin-ajax action. REST responses don't use it. `cache` is the `Cache-Control` max-age in seconds, or `false` to send no-cache headers.

* **Type:** filter
* **Parameters:** `array $args`, `mixed $data` (the response data)
* **Default:** `array( 'cache' => DAY_IN_SECONDS )`; entry changes pass `false`
* **File:** `classes/class-wpcom-liveblog.php`

## REST and permissions

Liveblog has two kinds of permission check. The [REST API](rest-api.md#permissions) page lists which routes use each one.

* **Read routes** use [`liveblog_rest_read_permission`](#liveblog_rest_read_permission). The edit filters below don't affect them.
* **Write routes and actions** need the `edit_post` capability on the post, then apply [`liveblog_current_user_can_edit_liveblog`](#liveblog_current_user_can_edit_liveblog). This covers the REST write routes, the legacy `crud` and `preview` endpoints and the `set_liveblog_state_for_post`, `liveblog_authors` and `liveblog_terms` admin-ajax actions. [`liveblog_edit_cap`](#liveblog_edit_cap) is not checked.

### `liveblog_edit_cap`

The capability a user needs for the front-end editor to appear. It does not authorize writes: since 1.12.0 every write checks `edit_post` on the post instead. Raising it hides the editor, but doesn't stop a user who can edit the post from posting entries through the REST API.

The result passes through [`liveblog_current_user_can_edit_liveblog`](#liveblog_current_user_can_edit_liveblog). Together they decide whether the editor is shown (when the liveblog is also enabled), whether the current user is sent to the front end, and whether the legacy key event templates show edit controls.

* **Type:** filter
* **Parameters:** `string $capability`
* **Default:** `'publish_posts'` (`WPCOM_Liveblog::EDIT_CAP`)
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_current_user_can_edit_liveblog`

Whether the current user can edit the liveblog. Applied in two contexts, and the callback can't tell them apart because it doesn't receive a post ID:

* For the editor UI, `$can_edit` is the result of `current_user_can()` with [`liveblog_edit_cap`](#liveblog_edit_cap).
* For every write route and action, `$can_edit` is whether the user has `edit_post` on the target post. The value the filter returns is final: returning `true` lets the user change the liveblog on any post.

Use it to take permission away rather than to grant it.

* **Type:** filter
* **Parameters:** `bool $can_edit`
* **Files:** `classes/class-wpcom-liveblog.php`, `classes/class-wpcom-liveblog-rest-api.php`

```php
add_filter(
	'liveblog_current_user_can_edit_liveblog',
	function ( $can_edit ) {
		return $can_edit && current_user_can( 'edit_liveblogs' );
	}
);
```

### `liveblog_rest_read_permission`

Whether a request can read a post's entries through the REST read routes. The default requires the post to exist, to be a liveblog (enabled or archived), to be published or readable by the current user, and its password (if any) to have been entered. Returning `false` sends a 404. It does not apply to the legacy endpoints, AMP pages or the JSON-LD metadata.

* **Type:** filter
* **Parameters:** `bool $allowed`, `int $post_id` (`0` if missing), `WP_REST_Request $request`
* **Since:** 1.11.1
* **File:** `classes/class-wpcom-liveblog-rest-api.php`

### `liveblog_cache_endpoint_base`

Whether to reuse the REST base URL once it has been built in a request. Return `false` on multi-domain sites where the URL must follow the current request.

* **Type:** filter
* **Parameters:** `bool $cache`
* **Default:** `true`
* **Since:** 1.10.0
* **File:** `classes/class-wpcom-liveblog-rest-api.php`

## Admin meta box and liveblog state

See [Extending the admin meta box](admin-meta-box.md).

### `liveblog_admin_add_settings`

Extra HTML for the Liveblog meta box, one string per field. Key events add their template, format and limit fields at priority 10. The markup is passed through `wp_kses()`, which keeps only `select`, `option`, `label`, `input` and `button` tags and a few attributes on each. Other tags, such as `p` or `textarea`, are removed.

* **Type:** filter
* **Parameters:** `string[] $extra_fields`, `int $post_id`
* **Default:** `array()`
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_admin_settings_update`

Fires when any button in the meta box is clicked, before the liveblog state is changed.

* **Type:** action
* **Parameters:** `array $request_vars`, `int $post_id`
* **File:** `classes/class-wpcom-liveblog.php`

The meta box always saves through the REST `post_state` route (`WPCOM_Liveblog::USE_REST_API` is `true`), and that route only puts four keys in `$request_vars`:

* `state`: the `value` of the clicked button
* `liveblog-key-template-name`
* `liveblog-key-template-format`
* `liveblog-key-limit`

Values from your own meta box inputs never arrive. Check `state` to find out which button was clicked, and save other values another way.

### `liveblog_{$new_state}_post`

Fires after a post's liveblog state is set to `enable` or `archive`. It fires each time the state is set, even if it was already that state, including when auto-archive archives a post.

* **Type:** action
* **Hook names:** `liveblog_enable_post`, `liveblog_archive_post`
* **Parameters:** `int $post_id`
* **File:** `classes/class-wpcom-liveblog.php`

### `liveblog_disable_post`

Fires after liveblog is turned off for a post and its state and auto-archive date are deleted. The entries are kept.

* **Type:** action
* **Parameters:** `int $post_id`
* **File:** `classes/class-wpcom-liveblog.php`

## AMP

These run only when the AMP plugin is active.

### `liveblog_amp_theme_template_path`

Where to look for AMP template overrides, relative to the child and parent theme directories.

* **Type:** filter
* **Parameters:** `string $path`
* **Default:** `'/liveblog/amp/'`
* **Since:** 1.9
* **File:** `classes/class-wpcom-liveblog-amp-template.php`

### `liveblog_amp_plugin_template_path`

Where the default AMP templates are, relative to the plugin directory. Used when no theme override exists.

* **Type:** filter
* **Parameters:** `string $path`
* **Default:** `'/templates/amp/'`
* **Since:** 1.9
* **File:** `classes/class-wpcom-liveblog-amp-template.php`

### `liveblog_amp_social_share_platforms`

The share buttons on AMP entries.

* **Type:** filter
* **Parameters:** `string[] $platforms`
* **Default:** `array( 'twitter', 'pinterest', 'email' )`, plus `facebook` when [`liveblog_amp_facebook_share_app_id`](#liveblog_amp_facebook_share_app_id) returns an App ID
* **Since:** 1.9
* **File:** `classes/class-wpcom-liveblog-amp.php`

### `liveblog_amp_facebook_share_app_id`

The Facebook App ID for AMP sharing. Facebook sharing needs one, so an empty value leaves Facebook out.

* **Type:** filter
* **Parameters:** `string $app_id`
* **Default:** `''`
* **Since:** 1.10.0
* **Files:** `classes/class-wpcom-liveblog-amp.php`, `templates/amp/entry.php`

## WebSocket

WebSocket support has not worked since 1.7, when its client scripts were removed. These filters are still applied when `LIVEBLOG_USE_SOCKETIO` is `true` and the dependencies are installed. See [WebSocket support](websockets.md).

### `liveblog_socketio_post_key`

The key that lets a browser receive a post's entries from the Socket.IO server.

* **Type:** filter
* **Parameters:** `string $post_key`, `int $post_id`
* **Default:** `wp_hash()` of the post ID and post status
* **File:** `classes/class-wpcom-liveblog-socketio.php`

### `liveblog_socketio_settings`

The settings passed to the WebSocket client script as `liveblog_socketio_settings`.

* **Type:** filter
* **Parameters:** `array $settings`, with the keys `url` and `post_key`
* **File:** `classes/class-wpcom-liveblog-socketio.php`

## Schema metadata

### `liveblog_metadata`

The schema.org `LiveBlogPosting` data for a liveblog post, printed as JSON-LD in `wp_head` and added to the AMP plugin's metadata. It includes `headline`, `url`, dates, coverage times and a `liveBlogUpdate` list of `BlogPosting` items for the current page of entries. It is not applied for password-protected posts until the password has been entered.

* **Type:** filter
* **Parameters:** `array $metadata`, `WP_Post $post`
* **Since:** 1.9
* **File:** `classes/class-wpcom-liveblog.php`
