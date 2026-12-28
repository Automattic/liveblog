# Changelog

## [1.14.2] - 2026-12-28

**This release fixes a security issue. If you publish entries with the author field cleared, upgrade and then purge any page cache, because cached responses keep the old data until they expire.**

### Security

* Entries published with the author field cleared no longer name the account that posted them. The `css_classes` field in the public entry data included the account's `comment-author-<nicename>` class, and `WPCOM_Liveblog_Entry::get_fields_for_render()` also returned its avatar and author link by @GaryJones in https://github.com/Automattic/liveblog/pull/1090 (reported by foo121 via HackerOne #4377929)

### Maintenance

* Update development dependencies by @dependabot

## [1.14.1] - 2026-12-18

**This release completes a security fix from 1.14.0. If you deleted key events on an earlier version, upgrade to stop their edited text being readable.**

### Fixed

* `WPCOM_Liveblog_Entry_Query::get_by_id()` returns `null` for an entry that doesn't exist without also logging a PHP warning by @GaryJones in https://github.com/Automattic/liveblog/pull/1083

### Security

* Key events that were edited and then deleted before 1.14.0 no longer have their edited text served by the key events REST route, or passed to the template by the key events shortcode and widget by @GaryJones in https://github.com/Automattic/liveblog/pull/1083 (reported by @gravion-ux via HackerOne #4300291)

### Maintenance

* Mark the plugin as tested up to WordPress 7.2 by @GaryJones in https://github.com/Automattic/liveblog/pull/1084
* Update the Lexical editor packages from 0.53 to 0.54 by @dependabot in https://github.com/Automattic/liveblog/pull/1078
* Update development dependencies by @dependabot

## [1.14.0] - 2026-12-06

**This release fixes seven security issues. It also makes the whole plugin translatable and adds right-to-left support. After upgrading, the first daily auto-archive run may archive several older liveblogs at once, because until now it only ever checked the 10 oldest.**

### Changed

* `liveblog_extend_autocomplete`, the four `*_config` filters and `liveblog_emoji_map` are now applied on `wp_enqueue_scripts`, the first time the editor's settings are built, instead of while the plugin loads. A theme's `functions.php` can now use them. As a result, typing `/` in the editor suggests the active commands, such as `/key`, which it never did before by @GaryJones in https://github.com/Automattic/liveblog/pull/1066

### Deprecated

* `liveblog_command_{type}_after` now fires with the full command name. Before, commands starting with `t`, `y`, `p`, `e` or `-` lost those letters, so `/photo` fired `liveblog_command_hoto_after`. The old name still fires through `do_action_deprecated()` when it differs, so existing callbacks keep working and get a notice naming the correct hook by @GaryJones in https://github.com/Automattic/liveblog/pull/1071

### Removed

* The `liveblog-form.php` and `liveblog-single-entry.php` templates, the `liveblog_rich_text_editing_allowed` filter, the `liveblog_publisher_settings` script data and seven `liveblog_settings` keys (`delete_confirmation`, `delete_key_confirm`, `error_message_template`, `short_error_message_template`, `new_update`, `new_updates` and `create_link_prompt`). Nothing had used them since the React front end, so theme overrides of the templates already had no effect. The plugin also no longer adds its own `wp-plupload` settings, which the editor doesn't use by @GaryJones in https://github.com/Automattic/liveblog/pull/1063

### Fixed

* The whole plugin can be translated. The front-end app and the editor load their translations, and the remaining English text in the app, editor, author picker, AMP templates, key events options and hashtag admin screens is translatable, with proper plurals. Right-to-left sites get the right-to-left stylesheets on the front end, in the admin and on AMP by @GaryJones in https://github.com/Automattic/liveblog/pull/1069 and https://github.com/Automattic/liveblog/pull/1063
* Sites using a locale variant, such as `de_DE_formal` or `pt_PT_ao90`, show their liveblog entries again. Since 1.11 the app failed to render on them by @GaryJones in https://github.com/Automattic/liveblog/pull/1063
* Entries show the time of day as well as the date, formatted in the language of the page. AMP entry dates no longer shift by an hour across a clock change. The "First sentence" key event format recognizes Chinese, Japanese, Arabic and Hindi sentence endings, and the meta box shows the plugin's translated error messages by @GaryJones in https://github.com/Automattic/liveblog/pull/1063
* Auto-archiving and `wp liveblog fix-archive` cover every liveblog on every supported post type, not just the 10 oldest liveblogs of the `post` post type by @GaryJones in https://github.com/Automattic/liveblog/pull/1067
* AMP pages honor `liveblog_refresh_interval`, with amp-live-list's 15 second minimum, instead of always polling every 15 seconds by @GaryJones in https://github.com/Automattic/liveblog/pull/1068
* The legacy `<permalink>/liveblog/crud/` endpoint returns the saved entry instead of stopping with a fatal error after saving it by @GaryJones in https://github.com/Automattic/liveblog/pull/1065
* The hashtags REST route returns a `404` instead of a `500` when the hashtags feature is turned off by @GaryJones in https://github.com/Automattic/liveblog/pull/1070
* Legacy endpoint requests no longer clear the entries cache, and editing or deleting an entry clears it again once the write is finished, so a read in between can't leave a stale copy behind by @GaryJones in https://github.com/Automattic/liveblog/pull/1064
* Deleted entries whose original has been emptied from the comment trash no longer log a PHP warning on every poll or return `entry_time: false` by @faisalahammad in https://github.com/Automattic/liveblog/pull/1014

### Security

* The REST read routes build their entries cache key from the authorized post ID only, so a crafted request can no longer read or overwrite another liveblog's cached entries by @GaryJones in https://github.com/Automattic/liveblog/pull/1059
* The editor's author and hashtag autocomplete only searches for text the user types, and encodes it in the request, so a crafted entry can no longer make an editor's browser send requests to other REST routes by @GaryJones in https://github.com/Automattic/liveblog/pull/1053
* The entry editor keeps only safe attributes on images, so pasting content from another site can no longer run script in the editor by @GaryJones in https://github.com/Automattic/liveblog/pull/1054
* Restricted shortcodes are stripped after kses and blocked when entries are displayed, including on AMP, so a restricted shortcode can no longer be smuggled into an entry by @GaryJones in https://github.com/Automattic/liveblog/pull/1055
* Deleting an edited entry removes its edits, and reads hide the edits of entries deleted before this release, so the deleted text is no longer served by @GaryJones in https://github.com/Automattic/liveblog/pull/1057
* The patterns that format entry content no longer backtrack on long input, which let a user who can edit posts tie up the server by @GaryJones in https://github.com/Automattic/liveblog/pull/1058
* One request for the entries between two timestamps renders at most 100 entries, so anonymous requests for a very wide window can no longer tie up the server. Clients that fall behind catch up over the following polls by @GaryJones in https://github.com/Automattic/liveblog/pull/1056

### Maintenance

* Add reference pages for the hooks, the REST API and the WP-CLI command, and correct the guides that contradicted the code by @GaryJones in https://github.com/Automattic/liveblog/pull/1060, https://github.com/Automattic/liveblog/pull/1072, https://github.com/Automattic/liveblog/pull/1041, https://github.com/Automattic/liveblog/pull/1039, and https://github.com/Automattic/liveblog/pull/1038
* Add a security policy and tell contributors that commits must be signed by @GaryJones in https://github.com/Automattic/liveblog/pull/1011 and https://github.com/Automattic/liveblog/pull/1009
* Test on WordPress 7.1 and PHP 8.6, run integration tests on each job's PHP version, and fix a test broken by the kses changes in WordPress trunk by @GaryJones in https://github.com/Automattic/liveblog/pull/1040, https://github.com/Automattic/liveblog/pull/1046, https://github.com/Automattic/liveblog/pull/1047, https://github.com/Automattic/liveblog/pull/1037, and https://github.com/Automattic/liveblog/pull/1010
* Pin wp-env as a dev dependency and run it as one environment against WordPress master by @GaryJones in https://github.com/Automattic/liveblog/pull/1043, https://github.com/Automattic/liveblog/pull/1044, and https://github.com/Automattic/liveblog/pull/1045
* Publish the GitHub Release and the WordPress.org deploy from the tag push, and keep contributor files out of the plugin ZIP by @GaryJones in https://github.com/Automattic/liveblog/pull/1006 and https://github.com/Automattic/liveblog/pull/1007
* Add the license headers to the main plugin file by @GaryJones in https://github.com/Automattic/liveblog/pull/1042
* Remove the unused Button component by @GaryJones in https://github.com/Automattic/liveblog/pull/1005
* Update dependencies, including Lexical 0.53 by @dependabot

## [1.13.0] - 2026-10-06

### Security

* fix: gate legacy AJAX and AMP reads on the post password by @GaryJones in https://github.com/Automattic/liveblog/pull/992 (reported by lbao47 via HackerOne #3784474 / CWE-862 / CWE-200)

### Fixed

* fix: prevent a fatal error when previewing unpublished liveblog posts by @GaryJones in https://github.com/Automattic/liveblog/pull/921
* fix: deduplicate pending polling entries by ID by @lstamellos in https://github.com/Automattic/liveblog/pull/959
* fix: keep queued entries when an editor publishes, and simplify polling dedup by @GaryJones in https://github.com/Automattic/liveblog/pull/978
* fix: resolve the front-end editor crash caused by mixed Lexical versions by @GaryJones in https://github.com/Automattic/liveblog/pull/980
* fix: resolve editor regressions ahead of the Lexical 0.52 upgrade by @GaryJones in https://github.com/Automattic/liveblog/pull/986
* fix: keep image sizes set in the editor when rendering entries by @GaryJones in https://github.com/Automattic/liveblog/pull/987
* fix: correct typos in comments and the strike-through label by @Avicennasis in https://github.com/Automattic/liveblog/pull/969
* fix(entry): hide authors on new entries posted without an author by @faisalahammad in https://github.com/Automattic/liveblog/pull/1001 (integrations that call `WPCOM_Liveblog_Entry::insert()` or the CRUD endpoints without an `author_id` now get an entry with hidden authors rather than one attributed to the inserting user)

### Changed

* perf: lazy-load social SDKs only when an embed is present by @GaryJones in https://github.com/Automattic/liveblog/pull/928

### Maintenance

* refactor: remove the dead archived-liveblog output path by @faisalahammad in https://github.com/Automattic/liveblog/pull/998 (drops the `liveblog_display_archive_query_args` and `liveblog_number_of_default_entries` filters and the `liveblog-loop.php` template, none of which had been reached since 2017)
* chore(deps): replace deprecated redux-devtools-extension with @redux-devtools/extension by @faisalahammad in https://github.com/Automattic/liveblog/pull/996
* build: remove the unused moment IgnorePlugin from the webpack config by @faisalahammad in https://github.com/Automattic/liveblog/pull/991
* ci: fix JS lint errors and enforce JS linting in CI by @GaryJones in https://github.com/Automattic/liveblog/pull/990
* test: fix JS unit tests broken by the Vitest migration race by @GaryJones in https://github.com/Automattic/liveblog/pull/985
* ci: group Lexical packages in Dependabot updates by @GaryJones in https://github.com/Automattic/liveblog/pull/981
* build: upgrade @wordpress/scripts to 36 and move JS tests to Vitest by @GaryJones in https://github.com/Automattic/liveblog/pull/979
* refactor(react): migrate PaginationContainer and PreviewContainer to hooks by @faisalahammad in https://github.com/Automattic/liveblog/pull/932
* test(epics): add unit tests for redux-observable epics by @faisalahammad in https://github.com/Automattic/liveblog/pull/931
* style: make `npm run lint:js` pass across ./src by @GaryJones in https://github.com/Automattic/liveblog/pull/930
* chore(deps): routine npm and GitHub Actions dependency updates by @dependabot (including the Lexical 0.44 → 0.52 upgrade)

### Documentation

* docs: replace nonexistent embed function in end-user guide by @faisalahammad in https://github.com/Automattic/liveblog/pull/994
* docs: sync AGENTS.md with current tooling and code by @faisalahammad in https://github.com/Automattic/liveblog/pull/995

## [1.12.2] - 2026-06-03

### Security

* fix: gate liveblog reads on the post password requirement by @GaryJones in https://github.com/Automattic/liveblog/pull/910 (CWE-639 / CWE-200)

## [1.12.1] - 2026-06-02

### Security

* fix: bind liveblog entry CRUD to the authorised post by @GaryJones in https://github.com/Automattic/liveblog/pull/895 (CWE-639 IDOR)
* fix: bind the post_state write route to the URL post by @GaryJones in https://github.com/Automattic/liveblog/pull/896 (CWE-639 IDOR)
* fix: stop the author autocomplete matching on email by @GaryJones in https://github.com/Automattic/liveblog/pull/897 (CWE-203 information exposure)
* fix: strip nested restricted shortcodes idempotently by @GaryJones in https://github.com/Automattic/liveblog/pull/898 (CWE-94 via CWE-185)
* fix: coerce REST entry content to a string by @GaryJones in https://github.com/Automattic/liveblog/pull/899 (CWE-20)

### Maintenance

* npm(deps): bump qs and express by @dependabot in https://github.com/Automattic/liveblog/pull/893
* npm(deps): bump js-cookie from 3.0.5 to 3.0.7 by @dependabot in https://github.com/Automattic/liveblog/pull/892
* Actions(deps): bump shivammathur/setup-php from 2.37.0 to 2.37.1 in the actions group by @dependabot in https://github.com/Automattic/liveblog/pull/891
* npm(deps-dev): bump axios from 1.15.0 to 1.16.1 by @dependabot in https://github.com/Automattic/liveblog/pull/890
* npm(deps-dev): bump @babel/plugin-transform-modules-systemjs from 7.28.5 to 7.29.4 by @dependabot in https://github.com/Automattic/liveblog/pull/888
* npm(deps-dev): bump fast-uri from 3.1.0 to 3.1.2 by @dependabot in https://github.com/Automattic/liveblog/pull/887
* npm(deps-dev): bump ip-address from 10.1.0 to 10.2.0 by @dependabot in https://github.com/Automattic/liveblog/pull/885
* npm(deps): bump @lexical/list from 0.43.0 to 0.44.0 by @dependabot in https://github.com/Automattic/liveblog/pull/884
* npm(deps-dev): bump the dev-dependencies group with 2 updates by @dependabot in https://github.com/Automattic/liveblog/pull/883
* npm(deps): bump @lexical/rich-text from 0.43.0 to 0.44.0 by @dependabot in https://github.com/Automattic/liveblog/pull/882
* npm(deps): bump @lexical/link from 0.43.0 to 0.44.0 by @dependabot in https://github.com/Automattic/liveblog/pull/881
* npm(deps): bump lexical from 0.43.0 to 0.44.0 by @dependabot in https://github.com/Automattic/liveblog/pull/880
* npm(deps): bump @lexical/react from 0.43.0 to 0.44.0 by @dependabot in https://github.com/Automattic/liveblog/pull/879
* npm(deps): bump @lexical/html from 0.43.0 to 0.44.0 by @dependabot in https://github.com/Automattic/liveblog/pull/878
* npm(deps-dev): bump postcss from 8.5.6 to 8.5.12 by @dependabot in https://github.com/Automattic/liveblog/pull/877

## [1.12.0] - 2026-04-27

**Breaking change (security fix):** The pre-1.12.0 `/liveblog/v1/authors/<term>` and `/liveblog/v1/hashtags/<term>` REST routes, and the matching admin-ajax `liveblog_authors` and `liveblog_terms` actions, only checked a global capability. That allowed any user holding `publish_posts` to enumerate every editor on the site and every entry in the `hashtags` taxonomy, regardless of which post — if any — they were editing (CWE-863). Closing that gap requires scoping the permission check to a specific post, which forces the post id to appear in the URL or the query string. The new shapes are `/liveblog/v1/<post_id>/authors/<term>`, `/liveblog/v1/<post_id>/hashtags/<term>`, and `admin-ajax.php?action=liveblog_authors&post_id=…` (likewise for `liveblog_terms`). The bundled JavaScript client has been updated. Anything else calling these endpoints — bespoke integrations, custom blocks, headless clients — needs to be updated to include the target post id.

### Security

* fix: scope liveblog write authorisation to the target post by @GaryJones in https://github.com/Automattic/liveblog/pull/870 (CWE-285 BAC)
* fix: harden preview CSRF, autocomplete post-scoping, attribute escaping, and author/contributor validation by @GaryJones in https://github.com/Automattic/liveblog/pull/873 (CWE-352, CWE-863, CWE-79, CWE-639)
* fix: cap checks, ID sanitisation, and safer JSON-LD and AMP output by @GaryJones in https://github.com/Automattic/liveblog/pull/867 (CWE-285, CWE-20, CWE-79)

### Documentation

* docs: restructure documentation around audience by @GaryJones in https://github.com/Automattic/liveblog/pull/872

### Maintenance

* npm(deps): bump @lexical/react from 0.40.0 to 0.43.0 by @dependabot in https://github.com/Automattic/liveblog/pull/866
* npm(deps): bump @lexical/rich-text from 0.39.0 to 0.43.0 by @dependabot in https://github.com/Automattic/liveblog/pull/865
* npm(deps-dev): bump the dev-dependencies group with 2 updates by @dependabot in https://github.com/Automattic/liveblog/pull/864
* Actions(deps): bump actions/setup-node from 6.3.0 to 6.4.0 in the actions group by @dependabot in https://github.com/Automattic/liveblog/pull/863

## [1.11.1] - 2026-04-20

### Security

* fix: require post read permission on public Liveblog REST endpoints by @GaryJones in https://github.com/Automattic/liveblog/pull/857 (CWE-639 IDOR)

### Fixed

* fix: improve schema.org LiveBlogPosting structured data output by @GaryJones in https://github.com/Automattic/liveblog/pull/816
* fix: handle malformed comment_date_gmt in entry timestamp by @Ritesh-patel in https://github.com/Automattic/liveblog/pull/829

### Maintenance

* chore: clean up distribution and remove non-functional Behat workflow by @GaryJones in https://github.com/Automattic/liveblog/pull/802
* fix: suppress duplicate class name PHPCS warning in test stub by @GaryJones in https://github.com/Automattic/liveblog/pull/851
* npm(deps): bump @lexical/html, @lexical/link, @lexical/list, @lexical/react, lexical from 0.39.0 to 0.40.0 by @dependabot in https://github.com/Automattic/liveblog/pull/831, https://github.com/Automattic/liveblog/pull/832, https://github.com/Automattic/liveblog/pull/833, https://github.com/Automattic/liveblog/pull/834, https://github.com/Automattic/liveblog/pull/835
* npm(deps): bump lodash, lodash-es from 4.17.21 to 4.18.1 by @dependabot in https://github.com/Automattic/liveblog/pull/826, https://github.com/Automattic/liveblog/pull/827, https://github.com/Automattic/liveblog/pull/849, https://github.com/Automattic/liveblog/pull/850
* npm(deps-dev): bump axios from 1.13.2 to 1.15.0 by @dependabot in https://github.com/Automattic/liveblog/pull/853
* npm(deps-dev): bump basic-ftp from 5.1.0 to 5.2.2 by @dependabot in https://github.com/Automattic/liveblog/pull/852
* npm(deps-dev): bump brace-expansion from 1.1.12 to 1.1.13 by @dependabot in https://github.com/Automattic/liveblog/pull/848
* npm(deps-dev): bump flatted from 3.3.3 to 3.4.2 by @dependabot in https://github.com/Automattic/liveblog/pull/844
* npm(deps-dev): bump follow-redirects from 1.15.11 to 1.16.0 by @dependabot in https://github.com/Automattic/liveblog/pull/855
* npm(deps-dev): bump immutable from 5.1.4 to 5.1.5 by @dependabot in https://github.com/Automattic/liveblog/pull/840
* npm(deps-dev): bump node-forge from 1.3.3 to 1.4.0 by @dependabot in https://github.com/Automattic/liveblog/pull/847
* npm(deps-dev): bump qs from 6.14.1 to 6.14.2 by @dependabot in https://github.com/Automattic/liveblog/pull/836
* npm(deps-dev): bump svgo from 3.3.2 to 3.3.3 by @dependabot in https://github.com/Automattic/liveblog/pull/841
* npm(deps): bump picomatch by @dependabot in https://github.com/Automattic/liveblog/pull/846
* npm(deps): bump yaml from 1.10.2 to 1.10.3 by @dependabot in https://github.com/Automattic/liveblog/pull/845
* Actions(deps): bump actions/checkout, actions/setup-node, softprops/action-gh-release by @dependabot in https://github.com/Automattic/liveblog/pull/821, https://github.com/Automattic/liveblog/pull/828, https://github.com/Automattic/liveblog/pull/843, https://github.com/Automattic/liveblog/pull/854

## [1.11.0] - 2026-01-14

### Added

* feat: add Disable button to liveblog metabox by @GaryJones in https://github.com/Automattic/liveblog/pull/809 (fixes #807)
* feat: add filter to disable default Liveblog styles by @GaryJones in https://github.com/Automattic/liveblog/pull/810

### Fixed

* fix: restore metabox JavaScript and rename dashboard to admin by @GaryJones in https://github.com/Automattic/liveblog/pull/805 (fixes #804)
* fix: prevent 404 errors from metabox links on unpublished posts by @GaryJones in https://github.com/Automattic/liveblog/pull/808 (fixes #806)
* fix: strip all HTML from key event titles by @cnaples79 in https://github.com/Automattic/liveblog/pull/785 (fixes #464)

## [1.10.0] - 2026-01-06

### Added

* Replace Draft.js with Lexical editor for improved stability and maintenance by @GaryJones in https://github.com/Automattic/liveblog/pull/766
* Add image cropping and resizing to Lexical editor by @GaryJones in https://github.com/Automattic/liveblog/pull/782
* Add keyboard shortcut (Ctrl+Enter / Cmd+Enter) and auto-focus for entry publishing by @GaryJones in https://github.com/Automattic/liveblog/pull/792 (fixes #181)
* Add i18n support to React components by @GaryJones in https://github.com/Automattic/liveblog/pull/784
* Pre-load authors in dropdown for better discoverability by @GaryJones in https://github.com/Automattic/liveblog/pull/793
* Display total updates count in editor by @GaryJones in https://github.com/Automattic/liveblog/pull/777 (fixes #520)
* Add VIP edge cache purging when liveblog entries change by @GaryJones in https://github.com/Automattic/liveblog/pull/763
* Add `liveblog_facebook_app_id` filter for AMP sharing by @GaryJones in https://github.com/Automattic/liveblog/pull/756

### Fixed

* Fix accessibility: WCAG AA contrast for placeholders, 16px font size, aria-labels by @GaryJones in https://github.com/Automattic/liveblog/pull/793
* Fix author selection keyboard navigation for react-select v5 by @GaryJones in https://github.com/Automattic/liveblog/pull/793
* Prevent orphaned entry updates from breaking lazy-loading by @GaryJones in https://github.com/Automattic/liveblog/pull/787 (fixes #478)
* Use add_action for template_redirect hook by @GaryJones in https://github.com/Automattic/liveblog/pull/788 (fixes #620)
* Fix Facebook embed parsing for legacy XFBML format by @GaryJones in https://github.com/Automattic/liveblog/pull/761 (fixes #306)
* Fix crash when editing entries containing timestamp-like text by @GaryJones in https://github.com/Automattic/liveblog/pull/762
* Correct timezone handling in time ago display by @GaryJones in https://github.com/Automattic/liveblog/pull/770
* Use DST-aware timezone offset for entry timestamps by @GaryJones in https://github.com/Automattic/liveblog/pull/774
* Honour site locale in entry timestamps by @GaryJones in https://github.com/Automattic/liveblog/pull/775
* Resolve stale JSON data on initial cached page load by @GaryJones in https://github.com/Automattic/liveblog/pull/772
* Round both polling timestamps for cache efficiency by @GaryJones in https://github.com/Automattic/liveblog/pull/771
* Stop polling on archived liveblogs and enforce AMP refresh minimum by @GaryJones in https://github.com/Automattic/liveblog/pull/768
* Support drag-and-drop of multiple images by @GaryJones in https://github.com/Automattic/liveblog/pull/767
* Reset Preview tab when publishing a new entry by @GaryJones in https://github.com/Automattic/liveblog/pull/765
* Preserve image attributes with filterable render output by @GaryJones in https://github.com/Automattic/liveblog/pull/773
* Use add_action for template_redirect hook in AMP class by @GaryJones in https://github.com/Automattic/liveblog/pull/776
* Replace prohibited use of extract() by @psorensen in https://github.com/Automattic/liveblog/pull/760 (fixes #361)
* Check template part variable names against allow list by @psorensen in https://github.com/Automattic/liveblog/pull/764

### Maintenance

* Migrate assets from `assets/` to `build/` directory and automate builds in deploy workflow by @GaryJones in https://github.com/Automattic/liveblog/pull/781 (fixes #461)
* Remove redundant polyfills and add build CI step by @GaryJones in https://github.com/Automattic/liveblog/pull/752 (fixes #661)
* Resolve all PHPCS coding standards violations by @GaryJones in https://github.com/Automattic/liveblog/pull/778
* Enable PHPCS code style checks in CI by @GaryJones in https://github.com/Automattic/liveblog/pull/779
* Add concurrency controls to GitHub Actions workflows by @GaryJones in https://github.com/Automattic/liveblog/pull/790
* Modernise SCSS: @use/@forward syntax, CSS custom properties, and code consolidation by @GaryJones in https://github.com/Automattic/liveblog/pull/736
* Migrate PHPUnit test infrastructure to yoast/wp-test-utils by @GaryJones in https://github.com/Automattic/liveblog/pull/737
* Separate unit tests from integration tests by @GaryJones in https://github.com/Automattic/liveblog/pull/738
* Add JavaScript unit tests for React reducers and utilities by @GaryJones in https://github.com/Automattic/liveblog/pull/741
* Standardise workflows, harden security with SHA-pinned actions by @GaryJones in https://github.com/Automattic/liveblog/pull/747
* Add Dependabot configuration with CODEOWNERS for reviewers by @GaryJones in https://github.com/Automattic/liveblog/pull/720, https://github.com/Automattic/liveblog/pull/748
* Standardise test matrix and update readme by @GaryJones in https://github.com/Automattic/liveblog/pull/749
* Resolve webpack-dev-server security vulnerabilities by @GaryJones in https://github.com/Automattic/liveblog/pull/719
* Actions(deps): Bump softprops/action-gh-release in the actions group by @dependabot in https://github.com/Automattic/liveblog/pull/783
* npm(deps): Bump @babel/runtime and @wordpress/i18n by @dependabot in https://github.com/Automattic/liveblog/pull/786
* npm(deps-dev): Bump qs from 6.14.0 to 6.14.1 by @dependabot in https://github.com/Automattic/liveblog/pull/791

## [1.9.7] - 2024-06-07

* Adds a capability check to the preview, authors and hashtag endpoint to prevent unauthenticated calls (#685)

## [1.9.6] - 2021-09-29

* Revert #597, restoring `get_fields_for_render()` that is being used in some implementations (#639)
* Harden check when rendering media library (#652)
* Clean comment cache after direct SQL queries (#658)
* REST API routes require a permission_callback (#669)
* Load CPT support later to avoid fatals with early use of WP_Query (#672)

props [anigeluk], [david-binda], [GaryJones], [jeffersonrabb], [mslinnea], [philipjohn], [rebeccahum]

## [1.9.5] - 2019-01-23

* Fix PHP 7.3 continue switch warning (#617)
* Remove unused get_fields_for_render() (#597)

## [1.9.4] - 2018-12-07

* Send the correct data to get_liveblog_metadata() (#558)
* Render AMP css safe without using esc_html to pass AMP validation (#586)
* Don't run WPCOM_Liveblog_AMP::setup() on non-live posts. (#593)

## [1.9.3] - 2018-11-09

* Improve caching by setting a short TTL on future timestamps (#542)

## [1.9.2] - 2018-10-26

* Fix for overzealous API requests in author list (#417)
* Prevent empty entries (#475)
* Restored customisable Key Events widget title (#372)
* Restore deletion confirmation for entries (#482)
* Performance improvements to the build (#495)

props [cain], [GaryJones], [jasonagnew], [kevinlisota], [lidocaine], [maxhartshorn], [no-sws], [paulschreiber], [philipjohn], [sathyapulse], [scottblackburn], [sboisvert], [tomjn]

## [1.9.1] - 2018-10-17

* Multiple coding standards fixes
* Removes unused debug code
* Fix rendering embeds upon entry updates
* Avoid null dereference in `get_user_data_for_json()`
* Improvements to code review process

props, [cain], [GaryJones], [maevelander], [paulschreiber], [philipjohn], [rgllm], [rogertheriault]

## [1.9] - 2018-09-27

* Round out polling timestamp for improved performance (#496)
* Use the new core jshint rules, instead of ours (#120)
* Add LiveBlogPosting Schema (#337)
* AMP Support (#450)
* Move is_robot function to javascript (#266)
* JS api actions can now be configured to send cross domain requests (#463)
* Fix deprecated notice about non-static function (#484)
* Remove deprecated lazyload JS (#498)
* Readme updates (#512)

props [david-binda], [GaryJones], [jacklenox], [jasonagnew], [joshbetz], [justnorris], [jvpcode], [lovestulip], [maevelander], [maxhartshorn], [mjangda], [mikeselander], [nb], [paulschreiber], [philipjohn], [rogertheriault], [sboisvert], [scottblackburn], [tessaneedham]

## [1.8.2] - 2018-05-11

* Fix issue with time format (#424)
* Adds check around the jetpack is_mobile flag (#428)
* Restore current user back in to localised scripts (#430)
* Cast liveblog rewrite version before checks (#439)
* Document the minimum PHP version (#447)
* Fix bug where pagination did not update (#433)
* Fix GMT offsets in entry times (#432)

props [justnorris], [mjangda], [paulschreiber], [philipjohn], [scottblackburn]

## [1.8.1] - 2018-05-01

* Fix bug with changing contributors
* Fix multiple PHP Coding Standards issues

props [paulschreiber]

## [1.8] - 2018-04-22

* New: Allow multiple authors for each Liveblog entry
* New: Entries no longer have to have an author
* New: Share entries with entry-specific permalinks
* New: Media library integration in the entry editor
* New: Edit entry HTML within the editor
* Fixed: Bug with some installs using the correct REST API base URL
* Fixed: Various coding standards issues

props [jasonagnew], [liam-defty], [paulschreiber], [philipjohn], [sboisvert]

## [1.7.1] - 2018-02-02

* Fix bug with REST endpoints in Multisite
* Fix for some failing unit tests due to core changes
* Fix for bug where shortcodes would be removed completely
* Fixed some pagination issues in relatively unique circumstances
* Fixed a bug that failed to correctly handle avatars
* Made sure we handle timezones in entries properly

props [jasonagnew], [justnorris], [liam-defty]

## [1.7] - 2018-01-10

* New: Mobile-friendly React-based frontend UI for a better editing experience across devices.
* Various UI bugfixes thanks to the new frontend.
* Fix for incorrect use of `defined()`

props [jasonagnew], [jrmd], [kevinfodness], [liam-defty]

## [1.6.1] - 2017-10-26

* Remove support for Flash + Silverlight which are no longer supported in WP 4.9, see https://core.trac.wordpress.org/ticket/41755#no0
* Bugfix for WPCOM: Don't force an AJAX URL if we're using the REST API.
* Bugfix WPCOM: Retain SA access for A12s

## [1.6] - 2017-09-26

* REST API support
* Performance improvements to lazy loading
* Auto-archiving of Liveblogs
* Removed copied core functions
* Improved test coverage
* Bugfix for edited comments appearing on archived Liveblogs
* Bugfix for multiple edits issue
* Bugfix for deleted key events appearing after edits
* Bugfix for shortcodes within key events
* Bugfix to allow editing entries more than once

Thanks to [mjangda], [jasonagnew], Max Katz, Olly Warren, [rebeccahum], [travisw]

## [1.5] - 2015-12-06

* New "Key Events" feature
* New "Lazyloading" feature
* Improved escaping

People who helped make this happen: [jasonagnew], [joshbetz], [sarahblackstock], [sboisvert], [iandunn], [scottsweb], [tfrommen], [markgoodyear], [ChrisHardie], [philipjohn], [pkevan], Connor Parks

## [1.4.1] - 2015-06-12

* Bump tested tag to 4.2.2.
* Added Composer support!

## [1.4] - 2015-04-22

* Rich-text editing!
* Archived liveblogs now display in chronological order (live ones show reverse chron)
* New and udpated translations
* Bump to fix SVN sync issues (thanks [kevinlisota])

## [1.3.1] - 2015-03-01

* Fixed a bug where liveblog would show up in secondary loops

## [1.3] - 2013-01-23

**The liveblog plugin now requires WordPress 3.5.**

New functionality:

* Liveblog archiving
* Shows automatically new entries, with a slick notification bar if we have scrolled out of view. With the help of [borkweb] and [zbtirrell]
* Front-end editing
* Pasting an image URL embeds the image

Translations:

* German by [cfoellmann]
* Spanish by [elarequi]

Also a lot of internal improvements and bug fixes. See the [full list of
closed issues](https://github.com/Automattic/liveblog/issues?milestone=3&state=closed).

## [1.2] - 2012-12-13

New functionality:

* Introduce many new hooks and filters, which help customization without changing the plugin code.
* Allow shortcodes and OEmbed in liveblog entries
* Translations:
	- Spanish by [elarequi]
	- Dutch by [defries]
	- Catalan by [gasparappa]
	- German by [cfoellmann]
* Add github-friendly version of `readme.txt`
* Optimize PNG files

Fixed problems:

* Fix JavaScript errors on IE8, props [pippercameron]
* Fix preview tab
* Compatibility with plupload 1.5.4, props [borkweb]

## [1.1] - 2012-09-04

* Backwards compatibility for 3.4
* Support for non-pretty permalinks
* Support for permalinks without trailing slashes
* Fix preview tab

## [1.0] - 2012-09-04

* Initial release


[1.14.2]: https://github.com/Automattic/liveblog/compare/1.14.1...1.14.2
[1.14.1]: https://github.com/Automattic/liveblog/compare/1.14.0...1.14.1
[1.14.0]: https://github.com/Automattic/liveblog/compare/1.13.0...1.14.0
[1.13.0]: https://github.com/Automattic/liveblog/compare/1.12.2...1.13.0
[1.12.2]: https://github.com/Automattic/liveblog/compare/1.12.1...1.12.2
[1.12.1]: https://github.com/Automattic/liveblog/compare/1.12.0...1.12.1
[1.12.0]: https://github.com/Automattic/liveblog/compare/1.11.1...1.12.0
[1.11.1]: https://github.com/Automattic/liveblog/compare/1.11.0...1.11.1
[1.11.0]: https://github.com/Automattic/liveblog/compare/1.10.0...1.11.0
[1.10.0]: https://github.com/Automattic/liveblog/compare/1.9.7...1.10.0
[1.9.7]: https://github.com/Automattic/liveblog/compare/1.9.6...1.9.7
[1.9.6]: https://github.com/Automattic/liveblog/compare/1.9.5...1.9.6
[1.9.5]: https://github.com/Automattic/liveblog/compare/1.9.4...1.9.5
[1.9.4]: https://github.com/Automattic/liveblog/compare/1.9.3...1.9.4
[1.9.3]: https://github.com/Automattic/liveblog/compare/1.9.2...1.9.3
[1.9.2]: https://github.com/Automattic/liveblog/compare/1.9.1...1.9.2
[1.9.1]: https://github.com/Automattic/liveblog/compare/1.9...1.9.1
[1.9]: https://github.com/Automattic/liveblog/compare/1.8.2...1.9
[1.8.2]: https://github.com/Automattic/liveblog/compare/1.8.1...1.8.2
[1.8.1]: https://github.com/Automattic/liveblog/compare/1.8.0...1.8.1
[1.8]: https://github.com/Automattic/liveblog/compare/1.7.1...1.8.0
[1.7.1]: https://github.com/Automattic/liveblog/compare/1.7...1.7.1
[1.7]: https://github.com/Automattic/liveblog/compare/1.6.1...1.7
[1.6.1]: https://github.com/Automattic/liveblog/compare/1.6...1.6.1
[1.6]: https://github.com/Automattic/liveblog/compare/1.5...1.6
[1.5]: https://github.com/Automattic/liveblog/compare/1.4.1...1.5
[1.4.1]: https://github.com/Automattic/liveblog/compare/v1.4.0...1.4.1
[1.4]: https://github.com/Automattic/liveblog/compare/1.3.1...v1.4.0
[1.3.1]: https://github.com/Automattic/liveblog/compare/v1.3.0...1.3.1
[1.3]: https://github.com/Automattic/liveblog/compare/v1.2.0...v1.3.0
[1.2]: https://github.com/Automattic/liveblog/compare/v1.1.0...v1.2.0
[1.1]: https://github.com/Automattic/liveblog/compare/v1.0.0...v1.1.0
[1.0]: https://github.com/Automattic/liveblog/releases/tag/v1.0.0

[anigeluk]: https://github.com/anigeluk
[borkweb]: https://github.com/borkweb
[cain]: https://github.com/cain
[cfoellmann]: https://github.com/cfoellmann
[ChrisHardie]: https://github.com/ChrisHardie
[cnaples79]: https://github.com/cnaples79
[david-binda]: https://github.com/david-binda
[defries]: https://github.com/defries
[elarequi]: http://profiles.wordpress.org/elarequi
[GaryJones]: https://github.com/GaryJones
[gasparappa]: https://github.com/gasparappa
[iandunn]: https://github.com/iandunn
[jacklenox]: https://github.com/jacklenox
[jasonagnew]: https://github.com/jasonagnew
[jeffersonrabb]: https://github.com/jeffersonrabb
[joshbetz]: https://github.com/joshbetz
[jrmd]: https://github.com/jrmd
[justnorris]: https://github.com/justnorris
[jvpcode]: https://github.com/jvpcode
[kevinfodness]: https://github.com/kevinfodness
[kevinlisota]: https://github.com/kevinlisota
[liam-defty]: https://github.com/liam-defty
[lidocaine]: https://github.com/lidocaine
[lovestulip]: https://github.com/lovestulip
[maevelander]: https://github.com/maevelander
[markgoodyear]: https://github.com/markgoodyear
[maxhartshorn]: https://github.com/maxhartshorn
[mikeselander]: https://github.com/mikeselander
[mjangda]: https://github.com/mjangda
[mslinnea]: https://github.com/mslinnea
[nb]: https://github.com/nb
[no-sws]: https://github.com/no-sws
[paulschreiber]: https://github.com/paulschreiber
[philipjohn]: https://github.com/philipjohn
[pippercameron]: https://github.com/pippercameron
[pkevan]: https://github.com/pkevan
[psorensen]: https://github.com/psorensen
[rebeccahum]: https://github.com/rebeccahum
[rgllm]: https://github.com/rgllm
[rogertheriault]: https://github.com/rogertheriault
[sarahblackstock]: https://github.com/sarahblackstock
[sathyapulse]: https://github.com/sathyapulse
[sboisvert]: https://github.com/sboisvert
[scottblackburn]: https://github.com/scottblackburn
[scottsweb]: https://github.com/scottsweb
[tessaneedham]: https://github.com/tessaneedham
[tfrommen]: https://github.com/tfrommen
[tomjn]: https://github.com/tomjn
[travisw]: https://github.com/travisw
[zbtirrell]: https://github.com/zbtirrell
