# Customization

Hooks and extension points for theme and plugin developers.

## Entry features

The entry system supports `#hashtags`, `/commands`, `@authors` and `:emoji:` with autocomplete. These extensions are filtered on save. For example, a hashtag `#football` is saved as `<span class="liveblog-hash term-football">football</span>` so it can be styled. The container of the entry also receives the same `term-football` class.

### Commands

The command system has one built-in command:

* `/key` marks an entry as a key event. It adds the meta key `liveblog_key_entry` to the entry. A key event can be styled using the `.type-key` class.

To display a key event box you can add the `[liveblog_key_events]` shortcode in your theme (e.g. in the sidebar), or use the Liveblog key events widget. Entries used with `/key` are inserted into both this box and the main feed. The key events box also acts as an anchor system for jumping to parts of the main feed. The shortcode is not required for `/key` to work.

Example: an author writes the following in the "Add new entry" box:

```
New iPad announced, launching next week — more info to come. /key
```

You can add new commands easily with a filter. The simplest command adds a class to the entry, so you could implement `/highlight` which adds `type-highlight` to the entry container, letting you style the background color:

```php
add_filter( 'liveblog_active_commands', 'add_highlight_command', 10 );

function add_highlight_command( $commands ) {
	$commands[] = 'highlight';
	return $commands;
}
```

`liveblog_active_commands` runs on `after_setup_theme`, so add the filter from a plugin or your theme's `functions.php`, not from a later hook.

Each command gets a filter that runs on the entry content before the entry is saved, and an action that runs after a new entry is inserted:

```php
// $content is the entry content (a string). Return it.
add_filter( 'liveblog_command_highlight_before', function ( $content ) {
	return $content;
} );

// Runs after a new entry using /highlight is inserted. Not run on updates.
add_action( 'liveblog_command_highlight_after', function ( $content, $entry_id, $post_id ) {
	// ...
}, 10, 3 );
```

### Customizing the key events shortcode

You can change the shortcode title from the default "Key events":

```
[liveblog_key_events title="My New Title"]
```

To remove the title (useful when placing the shortcode in a widget):

```
[liveblog_key_events title="false"]
```

The Liveblog meta box on the Edit Post page has three key event settings: **Template**, **Format** and **Limit**. Since 1.7, the key events box is rendered by the front-end JavaScript, and only **Format** affects it: the box always lists every key event, whatever the limit.

#### Templates

The template setting has no effect on the output. The built-in templates, `timeline` and `list`, and any you add with the `liveblog_key_templates` filter, still appear in the meta box, but the template file, wrapper element and CSS class they name aren't used. To change how key events look, style the `#liveblog-key-events` container with CSS.

For reference, the filter takes an array of template name => `array( template file, wrapper element, CSS class )`:

```php
add_filter( 'liveblog_key_templates', 'add_template' );

function add_template( $templates ) {
	$templates['custom'] = array( 'key-events.php', 'div', 'liveblog-key-custom-css-class' );
	return $templates;
}
```

#### Formats

A format controls how each key event's text is shortened for the key events box. There are three built-in formats, and **First Linebreak** is the default:

* **Full** — shows content without filtering.
* **First Sentence** — returns everything up to the first `.`, `?` or `!`.
* **First Linebreak** — returns everything up to the first linebreak (Shift + Enter) or `<br />`.

Combining the `timeline` template with `First Sentence` for the entry:

```
New iPad announced. With plan to ship next month, pre-orders starting 23rd September retailing at $499 for 16gb $599 32gb. /key
```

The main feed shows the full text. The key events section shows only:

```
New iPad announced
```

You can add your own format with a filter:

```php
add_filter( 'liveblog_key_formats', 'add_format' );

function add_format( $formats ) {
	$formats['strip-tags'] = 'new_format';
	return $formats;
}

function new_format( $content ) {
	$content = strip_tags( $content );
	return $content;
}
```

The key is the format's name in the meta box, and the value is a callable that receives the entry content and returns the text to show. Both filters run on `init` at priority 11, so add them earlier than that.

The format is selected per post on the Edit Post page.

## Hashtags

Hashtags are managed in the admin area under Posts → Hashtags. Note that the hashtag's slug is matched, not its name.

## Emojis

When `:emoji:` is inserted into an entry it is converted to:

```html
<img src="//s.w.org/images/core/emoji/72x72/1f44d.png" class="liveblog-emoji emoji-+1" data-emoji="+1">
```

## Altering hashtags, commands, authors and emoji

You can change the symbol and class prefix for `#hashtags`, `/commands`, `@authors` and `:emoji:` via filters. The two sets of filter names differ: the prefix filters use the plural feature name, and the class filters use the singular.

| Feature | Symbol filter | Class prefix filter | Default class prefix |
|---------|---------------|---------------------|----------------------|
| `#hashtags` | `liveblog_hashtags_prefixes` | `liveblog_hashtag_class` | `term-` |
| `/commands` | `liveblog_commands_prefixes` | `liveblog_command_class` | `type-` |
| `@authors` | `liveblog_authors_prefixes` | `liveblog_author_class` | `author-` |
| `:emoji:` | `liveblog_emojis_prefixes` | `liveblog_emoji_class` | `emoji-` |

These filters are applied while Liveblog's main file loads, so add them before Liveblog loads: from an mu-plugin, or before the `wpcom_vip_load_plugin()` call or other code that loads Liveblog. A theme's `functions.php`, or a plugin that loads after Liveblog, is too late. See [When hooks are applied](hooks.md#when-hooks-are-applied).

For example, to use `!` instead of `#` for hashtags so they become `!hashtag`:

```php
add_filter( 'liveblog_hashtags_prefixes', array( __CLASS__, 'filter' ) );

public static function filter( $prefixes ) {
	$prefixes = array( '!', '\x{21}' );
	return $prefixes;
}
```

To change the class prefix for hashtags from `term-` to `hashtag-`:

```php
add_filter( 'liveblog_hashtag_class', array( __CLASS__, 'filter' ) );

public static function filter( $class_prefix ) {
	$class_prefix = 'hashtag-';
	return $class_prefix;
}
```

## Restricting shortcodes in entries

You can exclude shortcodes from being used within the content of a live entry. Restricted shortcodes are replaced when an entry is saved. Since 1.14.0 they're also blocked when an entry is displayed, so entries saved earlier can't run them either. By default the built-in `[liveblog_key_events]` shortcode is excluded. Add others from your theme's `functions.php`:

```php
function liveblog_entry_add_restricted_shortcodes() {
	add_filter( 'liveblog_entry_restrict_shortcodes', 'add_shortcode_restriction', 10, 1 );

	function add_shortcode_restriction( $restricted_shortcodes ) {
		$restricted_shortcodes['my-shortcode']       = 'This Text Will Be Inserted Instead Of The Shortcode!';
		$restricted_shortcodes['my-other-shortcode'] = '<h1>Here is a Markup Shortcode Replacement</h1>';
		return $restricted_shortcodes;
	}
}

add_action( 'init', 'liveblog_entry_add_restricted_shortcodes' );
```

The function takes an associative array where the key is the shortcode and the value is the replacement string.

Given the example above, an editor adding any of these forms:

```
[my-shortcode]
[my-shortcode][/my-shortcode]
[my-shortcode arg="20"][/my-shortcode]
```

would see `This Text Will Be Inserted Instead Of The Shortcode!` rendered on the live entry. On AMP pages, since 1.14.0, a restricted shortcode left in an entry shows as plain text instead of the replacement.

By default the built-in `[liveblog_key_events]` shortcode is replaced with an empty string, so it's removed.

To override this default:

```php
$restricted_shortcodes['liveblog_key_events'] = 'Here is my alternative output for the shortcode! <a href="/">Click Here to Find Out More!</a>';
```

## Pagination

By default readers move through older entries with First, Prev, Next and Last buttons. To show a single "Load more" button that adds the next batch of older entries below the ones already on the page, add this to your theme's `functions.php`:

```php
add_filter( 'liveblog_pagination_type', function () {
	return 'load-more';
} );
```

Accepted values are `page` (the default) and `load-more`. The number of entries added per click comes from the `liveblog_number_of_entries` filter.

Clicking a key event that is already loaded scrolls to it. If it is not loaded yet, the liveblog shows the page that holds it with the normal page buttons, and the First button takes the reader back to the "Load more" view.

## Overriding default templates

Templates used by the plugin live in the [`templates/` directory](../templates).

You can override these files in an upgrade-safe way: copy the files you want to change into a directory named `liveblog/` within the root of your theme, keeping the same filename.

For example, to override how each key event appears in the timeline, copy [`templates/liveblog-key-single-timeline.php`](../templates/liveblog-key-single-timeline.php) to `yourtheme/liveblog/liveblog-key-single-timeline.php`. The copied file overrides the plugin's default. The entries themselves are rendered by the plugin's JavaScript, so there is no entry template to override.

Liveblog looks for a template in the child theme's `liveblog/` directory first, then the parent theme's, then the custom location below, and falls back to its own copy. A template only receives the variables Liveblog passes to it.

### Custom location for Liveblog templates

If `liveblog/` in the root of your theme doesn't suit your needs, use the `liveblog_template_path` filter to pass the absolute path of an existing directory. The filter receives the current path (`null` by default) and the post ID. It applies on the front end of liveblog posts, not in the admin, and the theme directories still take precedence.
