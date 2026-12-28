# Liveblog documentation

Start with the [README](../README.md) for what Liveblog does and how to install it. These pages cover the rest.

## End users and editors

* [End user guide](end-user-guide.md) — creating, editing, archiving and styling liveblog posts.

## Extending

* [Customization](customization.md) — entry features (`#hashtags`, `/commands`, `@authors`, `:emoji:`), key event templates and formats, restricting shortcodes, overriding templates, disabling AMP support.
* [Extending the admin meta box](admin-meta-box.md) — adding markup to the meta box and reacting to its buttons.
* [Hooking into entries](entry-hooks.md) — filters for the entry lifecycle (insert, update, preview, edit, JSON output).

## Reference

* [Hooks](hooks.md) — every action and filter, with its parameters and defaults.
* [REST API](rest-api.md) — the `liveblog/v1` routes, their permissions and responses, and the legacy polling endpoints.
* [WP-CLI commands](wp-cli.md) — `wp liveblog fix-archive`.

## Site administration

* [Auto-archiving](auto-archive.md) — configuring automatic archival of stale liveblogs.
* [WebSocket support](websockets.md) — real-time entry delivery via Socket.IO and Redis. Not working since 1.7.

## Contributing

See [CONTRIBUTING.md](../CONTRIBUTING.md) in the repository root for development setup, code organization, design decisions and how to submit changes.
