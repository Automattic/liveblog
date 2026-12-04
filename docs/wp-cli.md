# WP-CLI commands

Liveblog registers one command under `wp liveblog`. It loads only when WP-CLI is running.

## `wp liveblog fix-archive`

Repairs edited entries on archived liveblogs that show the wrong text. The command was added in 1.6 to fix liveblogs damaged by an earlier bug.

Each edit to an entry is stored as a new comment whose `liveblog_replaces` comment meta points at the entry it replaces. When that meta points at the wrong comment, an archived liveblog shows the wrong text for edited entries. The command:

1. Finds posts with `liveblog` post meta (enabled or archived liveblogs).
2. For each edited entry whose `liveblog_replaces` value doesn't match an original entry, rewrites the meta to point at the right comment.
3. Where the number of entries to repair matches the number of duplicated entry texts it finds, copies the text onto the replaced comments.

It writes directly to the `comments` and `commentmeta` tables, then clears the affected caches. Back up the database first, and run it with `--dryrun` to see what it would change.

### Options

| Option | Description |
|--------|-------------|
| `--dryrun` | Report what the command would change, without writing anything. |

### Examples

```bash
# See what would change.
wp liveblog fix-archive --dryrun

# Apply the fixes.
wp liveblog fix-archive
```

### Limitations

* It only finds liveblogs of the `post` post type, and only as many as the site's "Blog pages show at most" setting (10 by default), because its query sets neither `post_type` nor `posts_per_page`. Liveblogs on other post types, or beyond that number, aren't processed.
* Step 3 matches entries to text by sorting comment IDs, not by checking which edit belongs to which entry. Review the `--dryrun` output before running it on a liveblog with many edits.
