# Auto-archiving live blog posts

This feature was added at the request of the community. It solves the issue of editors forgetting to archive old liveblogs and leaving them live indefinitely.

## How it works

Auto-archive sets an expiry on the post meta for liveblog posts. The expiry is calculated from the date of the latest liveblog entry plus the configured number of days.

A daily WP-Cron event archives every enabled liveblog whose expiry date has passed, on any supported post type. Before 1.13.1 it only checked the 10 oldest liveblogs of the `post` post type, so the first run after upgrading may archive several older liveblogs at once.

You can re-enable an auto-archived post: clicking "Enable" in the Liveblog meta box extends the expiry by the configured number of days from the latest entry. Auto-archive will then re-archive the post at the new expiry date.

## Configuration

The number of days is configured via a filter. The default value is `null`, which disables the feature. To enable it, return a value:

```php
add_filter( 'liveblog_auto_archive_days', function( $auto_archive_days ) {
	return 50;
}, 10, 1 );
```
