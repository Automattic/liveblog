# Liveblog

Contributors: automattic, garyj, nbachiyski, batmoo, johnjamesjacoby, philipjohn  
Tags: liveblog, live blog, real-time, news, sports  
Requires at least: 6.4  
Requires PHP: 7.4  
Tested up to: 7.2  
Stable tag: 1.14.1  
License: GPLv2 or later  
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Adds a live blog to a post: short, timestamped updates that appear for readers without reloading the page.

## Description

Your readers want your updates as quickly as possible, and we think we provide the easiest and most flexible publishing environment to make that happen. Sometimes though, that's just not enough.

When you're covering a fast-paced event — the latest Apple unveiling, an F1 Grand Prix or the Super Bowl — a full blog post for each individual update is a poor experience for your authors and your audience.

The [WordPress.com VIP Liveblog Add-On](https://wpvip.com/) was purpose-built to address these issues.

Here's what makes it special:

* Post updates right from the front end of your site (no need to use the `/wp-admin` dashboard).
* Viewers of your liveblog get new entries served to them instantly and automatically, without needing to refresh.
* Authors can drag and drop photos straight into the liveblog area, without separate browser tabs or windows.
* No need for a separate site dedicated to liveblogging — every post can be a liveblog, even existing ones.

If you'd like to check out the code and contribute, [join us on GitHub](https://github.com/Automattic/liveblog) — pull requests are more than welcome.

## Installation

1. Upload the `liveblog` folder to your plugins directory (e.g. `/wp-content/plugins/`).
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Enable the liveblog on any post's edit page.

## Screenshots

1. The entry form is the simplest possible.
2. Writers can preview before posting.
3. New posts are highlighted.
4. Adding images is a matter of just drag and drop.
5. Dragged photos are automatically inserted.
6. Typical liveblog view.

## Documentation

Developer and end-user documentation lives in the [`docs/`](https://github.com/Automattic/liveblog/tree/main/docs) directory:

* [End user guide](https://github.com/Automattic/liveblog/blob/main/docs/end-user-guide.md) — for editors and site administrators.
* [Customization](https://github.com/Automattic/liveblog/blob/main/docs/customization.md) — entry features, key events, hashtags, commands, emoji, shortcodes, template overrides.
* [Hooks](https://github.com/Automattic/liveblog/blob/main/docs/hooks.md) — every action and filter.
* [REST API](https://github.com/Automattic/liveblog/blob/main/docs/rest-api.md) — the `liveblog/v1` routes and legacy polling endpoints.
* [WP-CLI commands](https://github.com/Automattic/liveblog/blob/main/docs/wp-cli.md)
* [Extending the admin meta box](https://github.com/Automattic/liveblog/blob/main/docs/admin-meta-box.md)
* [Hooking into entries](https://github.com/Automattic/liveblog/blob/main/docs/entry-hooks.md)
* [Auto-archiving](https://github.com/Automattic/liveblog/blob/main/docs/auto-archive.md)
* [WebSocket support](https://github.com/Automattic/liveblog/blob/main/docs/websockets.md) — not working since 1.7.

## Contributing

See [CONTRIBUTING.md](https://github.com/Automattic/liveblog/blob/main/CONTRIBUTING.md) for how to set up the development environment and submit changes.

## Changelog

The highlights of recent releases are below. Every change, including older releases, is listed in [CHANGELOG.md](https://github.com/Automattic/liveblog/blob/main/CHANGELOG.md).

### 1.14.2

- **Security:** Entries published with the author field cleared no longer name the account that posted them.

### 1.14.1

- **Security:** The text of key events that were edited and then deleted before 1.14.0 is no longer readable.

### 1.14.0

- **Security:** Seven security fixes covering liveblog reads, the entry editor and entry formatting.
- **New:** The whole plugin can be translated, and right-to-left languages are supported.
- **Fixed:** Liveblogs on sites using a language variant, such as German (formal), show their entries again.
- **Fixed:** Auto-archiving covers every liveblog, not just the 10 oldest. The first run after upgrading may archive several older liveblogs at once.
- **Fixed:** AMP pages use the configured refresh interval.
- **Fixed:** Typing `/` in the editor suggests commands such as `/key`.
- **Removed:** The unused `liveblog-form.php` and `liveblog-single-entry.php` templates and the `liveblog_rich_text_editing_allowed` filter, none of which had any effect.

### 1.13.0

- **Security:** Entries on password-protected posts are no longer readable through the legacy endpoints or AMP without the password.
- **Fixed:** The front-end editor no longer crashes, and image sizes set in the editor are kept.

## Upgrade Notice

### 1.14.2

Fixes a security issue that revealed who posted an entry published without an author. Purge any page cache after upgrading, because cached responses keep the old data until they expire.

### 1.14.1

Completes a security fix from 1.14.0. If you deleted key events on an earlier version, upgrade to stop their edited text being readable.

### 1.14.0

Fixes seven security issues. The first auto-archive run after upgrading may archive several older liveblogs at once.

### 1.13.0

Fixes a security issue that exposed entries on password-protected posts.
