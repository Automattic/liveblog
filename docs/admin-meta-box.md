# Extending the admin meta box

The Liveblog meta box on the Edit Post page has a filter for adding your own markup and an action that runs when one of its buttons is clicked.

> **Limitation:** custom field values don't reach your code. The meta box saves through the `liveblog/v1/<post_id>/post_state` REST route, which only sends the button's value and the key event settings. Your action can tell which button was clicked, but it can't read your inputs. Store custom per-post settings another way, such as a separate meta box or a field in the block editor sidebar.

## Adding fields

Use the `liveblog_admin_add_settings` filter to add markup. It receives an array of HTML strings and the post ID:

```php
add_filter( 'liveblog_admin_add_settings', 'myplugin_liveblog_settings', 10, 2 );

function myplugin_liveblog_settings( $extra_fields, $post_id ) {
	$extra_fields[] = WPCOM_Liveblog::get_template_part(
		'myplugin-settings.php',
		array(
			'new_label'  => __( 'My new field', 'myplugin' ),
			'new_button' => __( 'Save', 'myplugin' ),
		)
	);

	return $extra_fields;
}
```

`WPCOM_Liveblog::get_template_part()` looks for the file in the `liveblog/` directory of the child theme, then the parent theme, then the plugin's `templates/` directory. It only passes variables whose names are on its allowlist; `new_label` and `new_button` are there for this purpose. Any other name is dropped, so build your markup yourself if you need more.

Template (`yourtheme/liveblog/myplugin-settings.php`):

```php
<hr/>
<p>
	<label for="myplugin-liveblog-input"><?php echo esc_html( $new_label ); ?></label>
	<input id="myplugin-liveblog-input" name="myplugin-liveblog-input" type="text" value="" />
	<button type="button" class="button button-primary" value="myplugin-liveblog-save"><?php echo esc_html( $new_button ); ?></button>
</p>
```

Every `<button>` in the meta box sends its `value` as the new liveblog state. Values other than `enable`, `archive` and `disable` leave the state unchanged.

## Handling the button

The `liveblog_admin_settings_update` action receives the request variables and the post ID, before the state changes:

```php
add_action( 'liveblog_admin_settings_update', 'myplugin_liveblog_save', 10, 2 );

function myplugin_liveblog_save( $request_vars, $post_id ) {
	if ( 'myplugin-liveblog-save' !== $request_vars['state'] ) {
		return;
	}

	// The button was clicked. $request_vars only holds `state`,
	// `liveblog-key-template-name`, `liveblog-key-template-format`
	// and `liveblog-key-limit`, so the input's value isn't available.
}
```

The user has already passed the meta box's permission check (see [REST API](rest-api.md)) when the action runs.
