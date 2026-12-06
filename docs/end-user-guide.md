# End user guide

Documentation for editors and site administrators using the Liveblog plugin.

## Creating a Liveblog

The liveblog lives inside of a regular WordPress post. First create a new post, complete with title, category, and maybe a short introduction. Once the liveblog plugin is installed, you will see a Liveblog box on your "Edit Post" page. Simply click "Enable" to activate it, and publish the post.

If you can't find the box, be sure that it is toggled on under "Screen Options" in the top right corner of the post editing page.

## Posting to the Liveblog

To post to the liveblog, navigate to the live post and start typing in the "Add New Entry" box. Click "Publish New Entry," and your readers will see the entry appear at the top of the liveblog. That's all there is to it.

## Adding a Photo

To add a photo to your entry, drag and drop it into the posting box from your desktop, or use the "Insert Image" button in the toolbar. The image uploads to the Media Library and appears in the entry. With "Insert Image" you can crop it first.

You can also add photos from the internet by pasting in the direct URL to the image.

## Embedding Media

To embed media, paste the URL into the posting box on its own line. WordPress's standard media embeds apply, so common providers (YouTube, Vimeo, Twitter, Instagram, Spotify, etc.) work without any extra configuration.

## Formatting a Post

The posting box has three tabs:

* **Visual** — format text with the toolbar: bold, italic, underline, ordered and unordered lists, and links. The usual shortcuts (Ctrl+B, Ctrl+I, Ctrl+U) work too.
* **Text** — edit the entry's HTML directly, for example `<strong>bold</strong>`.
* **Preview** — see the entry as readers will, with embeds and shortcodes rendered.

Links pasted directly into the posting box are automatically hyperlinked.

## Editing Previous Posts

While a liveblog is enabled, you can edit previous entries by clicking the "Edit" button next to the entry, then "Publish Update" to save the change. The "Delete" button removes an entry after you confirm.

## Archiving a Liveblog

Once the event has wrapped up, you can archive your liveblog. Visitors still see the entries, newest first as on a live liveblog, but the editing tools go away and the post stops polling for updates. You can archive and re-enable a liveblog from the Edit Post page.

When a liveblog is archived, editors see a notification that the liveblog must be enabled to accept new entries.

## Smart Updates

The liveblog uses smart updates to make following along easy without overwhelming the reader. If the reader's browser is at the top of the post, new entries appear automatically, briefly highlighted.

If the reader has scrolled down to catch up on previous updates, or is on a later page of entries, the liveblog waits before adding new entries. A button such as "3 new entries available" appears at the top of the liveblog instead. Clicking it loads the new entries and scrolls to them.

Entry times are shown relative to now ("2 minutes ago").

## Changing the Entry Order

By default the newest entry is shown first. To tell the story from the start instead, open the Liveblog box on the Edit Post page, set "Entry order" to "Oldest first" and click "Save". The setting is also saved when you click any other button in the box.

With "Oldest first", page 1 holds the first entries and the latest entries are on the last page. New entries appear at the bottom of the last page, and the posting box is shown there too. Readers on an earlier page see the notification bar instead, and clicking it takes them to the last page.

AMP pages always show the newest entry first.

## Where the Liveblog appears in your theme

The plugin does not provide a template tag for embedding a liveblog. Instead, it adds the liveblog to the post content automatically, through the `the_content` filter, on single views of a post where the liveblog is enabled. Your theme's single post template only needs to call `the_content()`.

By default, the liveblog appears after the post content. To show it before the post content instead:

```php
add_filter( 'liveblog_output_at_top', '__return_true' );
```

To change the markup around the liveblog, use the `liveblog_add_to_content` filter. It receives the liveblog HTML, the post content and the post ID. Keep the `<div id="wpcom-liveblog-container">` element in the returned HTML, because the liveblog loads into that element.

```php
add_filter(
	'liveblog_add_to_content',
	function ( $liveblog_output, $content, $post_id ) {
		return '<section class="my-liveblog">' . $liveblog_output . '</section>';
	},
	10,
	3
);
```
