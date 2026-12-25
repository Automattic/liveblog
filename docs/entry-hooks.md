# Hooking into entries

Five filters let you alter entries at different stages of their lifecycle. The [hooks reference](hooks.md) lists every other hook.

## Before inserting into the database

`$entry` is the array of entry arguments, including `content`, `post_id` and `user`.

```php
add_filter( 'liveblog_before_insert_entry', array( __CLASS__, 'filter' ), 10 );

public static function filter( $entry ) {
	return $entry;
}
```

## Before inserting an updated entry into the database

`$entry` is the same array, plus `entry_id`, the ID of the entry being replaced.

```php
add_filter( 'liveblog_before_update_entry', array( __CLASS__, 'filter' ), 10 );

public static function filter( $entry ) {
	return $entry;
}
```

## Before showing a preview

`$entry` is an array with a single `content` key. This is where `:emoji:` is converted to `<img>`:

```php
add_filter( 'liveblog_before_preview_entry', array( __CLASS__, 'filter' ), 10 );

public static function filter( $entry ) {
	return $entry;
}
```

## Before allowing an entry to be edited

`$content` is the entry content as a string. This is where `<img>` is converted back to `:emoji:`:

```php
add_filter( 'liveblog_before_edit_entry', array( __CLASS__, 'filter' ), 10 );

public static function filter( $content ) {
	return $content;
}
```

## Before the entry JSON is sent to the front end

`$entry` is the array sent to the front end, and `$object` is the `WPCOM_Liveblog_Entry` instance.

```php
add_filter( 'liveblog_entry_for_json', array( __CLASS__, 'filter' ), 10, 2 );

public static function filter( $entry, $object ) {
	return $entry;
}
```
