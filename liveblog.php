<?php
/**
 * Plugin Name: Liveblog
 * Plugin URI: http://wordpress.org/extend/plugins/liveblog/
 * Description: Adds a live blog to a post: short, timestamped updates that appear for readers without reloading the page.
 * Version:     1.13.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author:      WordPress.com VIP, Big Bite Creative and contributors
 * Author URI: https://github.com/Automattic/liveblog/graphs/contributors
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: liveblog
 *
 * @package Liveblog
 */

if ( ! class_exists( 'WPCOM_Liveblog' ) ) :

	/**
	 * The main Liveblog class used to setup everything this plugin needs.
	 *
	 * Liveblog currently uses a custom comment-type to circumvent post cache
	 * issues frequently experienced by other live-blog implimentations. It comes
	 * with a simple and effective templating mechanism, complete with all of the
	 * CSS, JS, and AJAX needed to make this a turn-key installation.
	 *
	 * This class is a big container for a bunch of static methods, similar to a
	 * factory but without object inheritance or instantiation.
	 */
	final class WPCOM_Liveblog {

		/**
		 * Plugin version.
		 *
		 * @var string
		 */
		const VERSION = '1.13.0';

		/**
		 * Rewrites version for flushing rewrite rules.
		 *
		 * @var int
		 */
		const REWRITES_VERSION = 1;

		/**
		 * Minimum WordPress version required.
		 *
		 * @var string
		 */
		const MIN_WP_VERSION = '4.4';

		/**
		 * Minimum WordPress REST API version required.
		 *
		 * @var string
		 */
		const MIN_WP_REST_API_VERSION = '4.4';

		/**
		 * Meta key for liveblog state.
		 *
		 * @var string
		 */
		const KEY = 'liveblog';

		/**
		 * Meta key for the entry display order.
		 *
		 * @since 1.13.0
		 *
		 * @var string
		 */
		const ENTRY_ORDER_META_KEY = '_liveblog_entry_order';

		/**
		 * URL endpoint for liveblog.
		 *
		 * @var string
		 */
		const URL_ENDPOINT = 'liveblog';

		/**
		 * Capability required to edit liveblog entries.
		 *
		 * @var string
		 */
		const EDIT_CAP = 'publish_posts';

		/**
		 * Nonce key. Using these strings since they're hard coded in the REST API.
		 *
		 * @var string
		 */
		const NONCE_KEY = '_wpnonce';

		/**
		 * Nonce action for REST API requests.
		 *
		 * @var string
		 */
		const NONCE_ACTION = 'wp_rest';

		/**
		 * How often to refresh in seconds.
		 *
		 * @var int
		 */
		const REFRESH_INTERVAL = 10;

		/**
		 * How often to refresh in development mode in seconds.
		 *
		 * @var int
		 */
		const DEBUG_REFRESH_INTERVAL = 2;

		/**
		 * Maximum number of entries rendered by one entries-between-timestamps request.
		 *
		 * @var int
		 */
		private const MAX_ENTRIES_PER_REQUEST = 100;

		/**
		 * How often to refresh when window not in focus in seconds.
		 *
		 * @var int
		 */
		const FOCUS_REFRESH_INTERVAL = 30;

		/**
		 * Max number of failed tries before polling is disabled.
		 *
		 * @var int
		 */
		const MAX_CONSECUTIVE_RETRIES = 100;

		/**
		 * How often we change the entry human timestamps in seconds.
		 *
		 * @var int
		 */
		const HUMAN_TIME_DIFF_UPDATE_INTERVAL = 60;

		/**
		 * How many failed tries after which we should increase the refresh interval.
		 *
		 * @var int
		 */
		const DELAY_THRESHOLD = 5;

		/**
		 * By how much to increase the refresh interval.
		 *
		 * @var int
		 */
		const DELAY_MULTIPLIER = 2;

		/**
		 * How much time fading out the background of new entries should take.
		 *
		 * @var int
		 */
		const FADE_OUT_DURATION = 5;

		/**
		 * Cache-Control max-age value for cacheable JSON responses.
		 *
		 * @var int
		 */
		const RESPONSE_CACHE_MAX_AGE = DAY_IN_SECONDS;

		/**
		 * Whether to use the REST API.
		 *
		 * @var bool
		 */
		const USE_REST_API = true;

		/**
		 * The default image size to use when inserting media from the media library.
		 *
		 * @var string
		 */
		const DEFAULT_IMAGE_SIZE = 'full';

		/**
		 * Time in ms to debounce the async author list.
		 *
		 * @var int
		 */
		const AUTHOR_LIST_DEBOUNCE_TIME = 500;

		/**
		 * Current post ID.
		 *
		 * @var int|null
		 */
		public static $post_id = null;

		/**
		 * Entry query instance.
		 *
		 * @var WPCOM_Liveblog_Entry_Query|null
		 */
		private static $entry_query = null;

		/**
		 * Flag to prevent caching response.
		 *
		 * @var bool
		 */
		private static $do_not_cache_response = false;

		/**
		 * Cache control max age value.
		 *
		 * @var int|null
		 */
		private static $cache_control_max_age = null;

		/**
		 * Custom template path.
		 *
		 * @var string|null
		 */
		private static $custom_template_path = null;

		/**
		 * Flag indicating if this is a REST API call.
		 *
		 * @var bool
		 */
		public static $is_rest_api_call = false;

		/**
		 * Number of days for auto-archive.
		 *
		 * @var int|null
		 */
		public static $auto_archive_days = null;

		/**
		 * Meta key for auto-archive expiry date.
		 *
		 * @var string
		 */
		public static $auto_archive_expiry_key = 'liveblog_autoarchive_expiry_date';

		/**
		 * Latest entry timestamp.
		 *
		 * @var int|false
		 */
		public static $latest_timestamp = false;

		/**
		 * Supported post types for liveblog.
		 *
		 * @var array
		 */
		public static $supported_post_types = array();

		/**
		 * Load the plugin by setting up hooks and dependencies.
		 *
		 * @uses add_action() To hook methods into WordPress actions.
		 * @uses add_filter() To hook methods into WordPress filters.
		 */
		public static function load() {
			load_plugin_textdomain( 'liveblog', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' );

			if ( self::is_wp_too_old() ) {
				self::add_old_wp_notice();
				return;
			}
			self::includes();
			self::add_actions();
			self::add_filters();
			self::add_admin_actions();
			self::add_admin_filters();
			self::register_embed_handlers();

			WPCOM_Liveblog_Entry_Key_Events::load();
			WPCOM_Liveblog_Entry_Key_Events_Widget::load();
			WPCOM_Liveblog_Entry_Extend::load();
			WPCOM_Liveblog_Lazyloader::load();
			WPCOM_Liveblog_Socketio_Loader::load();
			WPCOM_Liveblog_Entry_Embed_SDKs::load();
			WPCOM_Liveblog_AMP::load();

			if ( self::use_rest_api() ) {
				WPCOM_Liveblog_Rest_Api::load();
			}

			// Activate the WP CRON Hooks.
			WPCOM_Liveblog_Cron::load();
		}

		/**
		 * Add support for custom post types to liveblog queries.
		 *
		 * @param WP_Query $query The query object.
		 */
		public static function add_custom_post_type_support( $query ) {
			if ( ! self::is_entries_ajax_request() ) {
				return;
			}

			$post_types = array_filter( get_post_types(), array( __CLASS__, 'liveblog_post_type' ) );
			$query->set( 'post_type', $post_types );
		}

		/**
		 * Check if a post type supports liveblog.
		 *
		 * @param string $post_type The post type to check.
		 * @return bool Whether the post type supports liveblog.
		 */
		public static function liveblog_post_type( $post_type ) {
			return post_type_supports( $post_type, self::KEY );
		}

		/**
		 * Add admin notice for old WordPress version.
		 */
		private static function add_old_wp_notice() {
			add_action( 'admin_notices', array( 'WPCOM_Liveblog', 'show_old_wp_notice' ) );
		}

		/**
		 * Display admin notice for old WordPress version.
		 */
		public static function show_old_wp_notice() {
			global $wp_version;
			$min_version = self::MIN_WP_VERSION;
			echo self::get_template_part( 'old-wp-notice.php', compact( 'wp_version', 'min_version' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		/**
		 * Include the necessary files
		 */
		private static function includes() {
			require __DIR__ . '/classes/class-wpcom-liveblog-entry.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-entry-query.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-entry-key-events.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-entry-key-events-widget.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-entry-extend.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-entry-extend-feature.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-entry-extend-feature-hashtags.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-entry-extend-feature-commands.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-entry-extend-feature-emojis.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-entry-extend-feature-authors.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-lazyloader.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-socketio-loader.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-entry-embed.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-entry-embed-sdks.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-amp.php';
			require __DIR__ . '/classes/class-wpcom-liveblog-amp-template.php';

			if ( self::use_rest_api() ) {
				require __DIR__ . '/classes/class-wpcom-liveblog-rest-api.php';
			}

			// Manually include ms.php theme-side in multisite environments because
			// we need its filesize and available space functions.
			if ( ! is_admin() && is_multisite() ) {
				require_once ABSPATH . 'wp-admin/includes/ms.php';
			}

			if ( defined( 'WP_CLI' ) && WP_CLI ) {
				require __DIR__ . '/classes/class-wpcom-liveblog-wp-cli.php';
			}

			require __DIR__ . '/classes/class-wpcom-liveblog-cron.php';
		}

		/**
		 * Hook actions in that run on every page-load
		 *
		 * @uses add_action()
		 */
		private static function add_actions() {
			add_action( 'init', array( __CLASS__, 'init' ) );
			add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ) );
			add_action( 'permalink_structure_changed', array( __CLASS__, 'add_rewrite_rules' ) );
			// Flush the rewrite rules a lot later so that we don't interfere with other plugins using rewrite rules.
			add_action( 'init', array( __CLASS__, 'flush_rewrite_rules' ), 1000 );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_scripts' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_enqueue_scripts' ) );
			add_action( 'wp_ajax_set_liveblog_state_for_post', array( __CLASS__, 'admin_ajax_set_liveblog_state_for_post' ) );
			add_action( 'after_setup_theme', array( __CLASS__, 'add_custom_post_type_support' ) );
			add_action( 'wp_head', array( __CLASS__, 'print_liveblog_metadata' ) );
		}

		/**
		 * Hook filters in that run on every page-load
		 *
		 * @uses add_filter()
		 */
		private static function add_filters() {
			add_action( 'template_redirect', array( __CLASS__, 'handle_request' ), 9 );
			add_filter( 'comment_class', array( __CLASS__, 'add_comment_class' ), 10, 3 );
			add_filter( 'is_protected_meta', array( __CLASS__, 'protect_liveblog_meta_key' ), 10, 2 );

			// Add In the Filter hooks to Strip any Restricted Shortcodes before a new post or updating a post.
			// Called from the WPCOM_Liveblog_Entry Class. Preview is included so the
			// rendered preview matches what would be stored, and so the restriction
			// cannot be sidestepped by rendering through the preview endpoint.
			add_filter( 'liveblog_before_insert_entry', array( 'WPCOM_Liveblog_Entry', 'handle_restricted_shortcodes' ), 10, 1 );
			add_filter( 'liveblog_before_update_entry', array( 'WPCOM_Liveblog_Entry', 'handle_restricted_shortcodes' ), 10, 1 );
			add_filter( 'liveblog_before_preview_entry', array( 'WPCOM_Liveblog_Entry', 'handle_restricted_shortcodes' ), 10, 1 );

			// We need to check the Liveblog autoarchive date on each time a new entry is added or updated to
			// ensure we extend the date out correctly to the next archive point based on the configured offset.
			add_filter( 'liveblog_before_insert_entry', array( __CLASS__, 'update_autoarchive_expiry' ), 10, 1 );
		}

		/**
		 * Hook actions in that run on every admin page-load
		 *
		 * @uses add_action()
		 * @uses is_admin()
		 */
		private static function add_admin_actions() {

			// Bail if not in admin area.
			if ( ! is_admin() ) {
				return;
			}

			add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
			add_action( 'restrict_manage_posts', array( __CLASS__, 'add_post_filtering_dropdown_to_manage_posts' ) );
			add_action( 'pre_get_posts', array( __CLASS__, 'handle_query_vars_for_post_filtering' ) );
		}

		/**
		 * Hook filters in that run on every admin page-load
		 *
		 * @uses add_filter()
		 * @uses is_admin()
		 */
		private static function add_admin_filters() {

			// Bail if not in admin area.
			if ( ! is_admin() ) {
				return;
			}

			add_filter( 'display_post_states', array( __CLASS__, 'add_display_post_state' ), 10, 2 );
			add_filter( 'query_vars', array( __CLASS__, 'add_query_var_for_post_filtering' ) );
		}

		/**
		 * Register embed handlers for liveblog.
		 */
		private static function register_embed_handlers() {
			// Register it to run later, because the regex is pretty general and we don't want it to prevent more specific handlers from running.
			wp_embed_register_handler( 'liveblog_image', '/\.(png|jpe?g|gif)(\?.*)?$/', array( 'WPCOM_Liveblog', 'image_embed_handler' ), 99 );
		}

		/** Public Methods ********************************************************/

		/**
		 * Liveblog initialization functions.
		 *
		 * This is where Liveblog sets up any additional things it needs to run
		 * inside of WordPress. Where some plugins would register post types or
		 * taxonomies, we modify endpoints and add post type support for Liveblog.
		 */
		public static function init() {
			/**
			 * Add liveblog support to the 'post' post type. This is done here so
			 * we can possibly introduce this to other post types later.
			 */
			$post_types = array( 'post' );

			/**
			 * Filters the post types that support liveblog functionality.
			 *
			 * By default, only the 'post' post type supports liveblog. Use this filter
			 * to add support for pages, custom post types, or other post types.
			 *
			 * @since 1.10.0
			 *
			 * @param string[] $post_types Array of post type names. Default array( 'post' ).
			 */
			self::$supported_post_types = apply_filters( 'liveblog_supported_post_types', $post_types );

			foreach ( self::$supported_post_types as $post_type ) {
				add_post_type_support( $post_type, self::KEY );
			}

			/**
			 * Apply a Filter to Setup our Auto Archive Days.
			 * NULL is classed as disabled.
			 */
			self::$auto_archive_days = apply_filters( 'liveblog_auto_archive_days', self::$auto_archive_days );

			do_action( 'after_liveblog_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy hook name.
		}

		/**
		 * Add rewrite rules for liveblog endpoints.
		 */
		public static function add_rewrite_rules() {
			add_rewrite_endpoint( self::URL_ENDPOINT, EP_PERMALINK );
		}

		/**
		 * Flush rewrite rules if version has changed.
		 */
		public static function flush_rewrite_rules() {
			$rewrites_version = (int) get_option( 'liveblog_rewrites_version' );
			if ( self::REWRITES_VERSION !== $rewrites_version ) {
				flush_rewrite_rules(); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.flush_rewrite_rules_flush_rewrite_rules
				update_option( 'liveblog_rewrites_version', self::REWRITES_VERSION );
			}
		}

		/**
		 * Returns the ID of the Liveblog post.
		 *
		 * @throws Exception When called before post ID is set.
		 * @return int Liveblog post ID.
		 */
		public static function get_post_id() {
			if ( is_null( self::$post_id ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message for developers.
				throw new Exception( __( 'No Liveblog post ID is set yet', 'liveblog' ) );
			}

			return self::$post_id;
		}

		/**
		 * Returns the avatar for a user.
		 *
		 * @param int        $user_id Author ID.
		 * @param int|string $size    Size, in pixels or named size.
		 * @return string HTML for avatar.
		 */
		public static function get_avatar( $user_id, $size ) {
			return apply_filters( 'liveblog_author_avatar', get_avatar( $user_id, $size ), $user_id, $size );
		}

		/**
		 * Get current user
		 */
		public static function get_current_user() {
			if ( ! self::is_liveblog_editable() ) {
				return false;
			}

			$user = wp_get_current_user();

			return array(
				'id'     => $user->ID,
				'key'    => strtolower( $user->user_nicename ),
				'name'   => $user->display_name,
				'avatar' => self::get_avatar( $user->ID, 20 ),
			);
		}

		/**
		 * This is where a majority of the magic happens.
		 *
		 * Hooked to template_redirect, this method tries to add anything it can to
		 * the current post output. If nothing needs to be added, we redirect back
		 * to the permalink.
		 *
		 * @return void
		 */
		public static function handle_request() {

			if ( ! self::is_viewing_liveblog_post() ) {
				return;
			}

			self::$post_id = get_the_ID();

			self::$custom_template_path = apply_filters( 'liveblog_template_path', self::$custom_template_path, self::$post_id );
			if ( ! is_string( self::$custom_template_path ) || ! is_dir( self::$custom_template_path ) ) {
				self::$custom_template_path = null;
			} else {
				// Realpath is used here to ensure we have an absolute path which is necessary to avoid APC related bugs.
				self::$custom_template_path = untrailingslashit( realpath( self::$custom_template_path ) );
			}

			self::$entry_query = new WPCOM_Liveblog_Entry_Query( self::$post_id, self::KEY );

			if ( self::is_initial_page_request() ) {
				// We need to add the liveblog after the shortcodes are run, because we already
				// process shortcodes in the comment contents and if we left any (like in the original content)
				// we wouldn't like them to be processed.
				add_filter( 'the_content', array( __CLASS__, 'add_liveblog_to_content' ), 20 );
			} else {
				self::handle_ajax_request();
			}
		}

		/**
		 * Handle AJAX requests for liveblog entries.
		 */
		private static function handle_ajax_request() {

			$endpoint_suffix = get_query_var( self::URL_ENDPOINT );

			if ( ! $endpoint_suffix ) {
				// We redirect, because if somebody accessed <permalink>/liveblog
				// they probably did that in the URL bar, not via AJAX.
				wp_safe_redirect( get_permalink() );
				exit();
			}
			$suffix_to_method = array(
				'\d+/\d+'  => 'ajax_entries_between',
				'crud'     => 'ajax_crud_entry',
				'entry'    => 'ajax_single_entry',
				'lazyload' => 'ajax_lazyload_entries',
				'preview'  => 'ajax_preview_entry',
			);

			$response_method = 'ajax_unknown';

			foreach ( $suffix_to_method as $suffix_re => $method ) {
				if ( preg_match( "%^$suffix_re/?%", $endpoint_suffix ) ) {
					$response_method = $method;
					break;
				}
			}

			// A password-protected post must not disclose its liveblog entries through
			// the legacy AJAX/permalink JSON endpoints until the visitor has satisfied
			// the post password. Deny any request that has not cleared the gate before
			// it is announced, dispatched, or has any entry data fetched or returned.
			if ( ! self::ajax_request_passes_password_gate( $response_method ) ) {
				self::send_forbidden_error( __( 'This liveblog is password protected. Enter the post password to view its entries.', 'liveblog' ) );
			}

			/**
			 * Fires just before the Liveblog's ajax request is handled by one of the methods
			 *
			 * @param string $response_method The name of the method used for handling the request.
			 */
			do_action( 'liveblog_ajax_request', $response_method );

			self::$response_method();
		}

		/**
		 * Whether a legacy AJAX request clears the post-password gate.
		 *
		 * The legacy permalink/AJAX JSON read endpoints (entries-between, single
		 * entry, lazyload, and any future read handler) return liveblog entry
		 * content, so they must not disclose it for a password-protected post until
		 * the visitor has satisfied the password. This mirrors the REST read gate
		 * (WPCOM_Liveblog_Rest_Api::can_read_liveblog) and core's own front-end
		 * content gating via post_password_required(), which also honours the
		 * `post_password_required` filter so any site-level policy stays consistent.
		 *
		 * The write endpoints (crud, preview) run their own capability and nonce
		 * checks downstream and legitimately operate on protected posts, so they are
		 * exempt from this gate. Every other handler is subject to the password
		 * requirement by default, so a newly added read handler stays protected even
		 * if a developer forgets to revisit this method (fail closed).
		 *
		 * @param string $response_method The resolved AJAX handler method name.
		 * @return bool True when the request may proceed past the password gate.
		 */
		public static function ajax_request_passes_password_gate( $response_method ) {
			// Write endpoints authorise themselves via capability and nonce checks
			// and may legitimately operate on password-protected posts.
			$self_authorizing_methods = array( 'ajax_crud_entry', 'ajax_preview_entry' );

			if ( in_array( $response_method, $self_authorizing_methods, true ) ) {
				return true;
			}

			return ! post_password_required( self::$post_id );
		}

		/**
		 * Look for any new Liveblog entries, and return them via JSON.
		 * Legacy endpoint for pre 4.4 installs.
		 */
		public static function ajax_entries_between() {
			$response_args = array();

			// Look for entry boundaries.
			list( $start_timestamp, $end_timestamp ) = self::get_timestamps_from_query();

			// Bail if there is no end timestamp.
			if ( empty( $end_timestamp ) ) {
				self::send_user_error( __( 'A timestamp is missing. Correct URL: <permalink>/liveblog/<from>/</to>/', 'liveblog' ) );
			}

			// Get liveblog entries within the start and end boundaries.
			$result_for_json = self::get_entries_by_time( $start_timestamp, $end_timestamp );

			self::json_return( $result_for_json );
		}

		/**
		 * Get Liveblog entries between a start and end time for a post.
		 *
		 * @param int $start_timestamp The start time boundary.
		 * @param int $end_timestamp   The end time boundary.
		 *
		 * @return array An array of Liveblog entries, possibly empty.
		 */
		public static function get_entries_by_time( $start_timestamp, $end_timestamp ) {

			// Set some defaults.
			$latest_timestamp = null;
			$entries_for_json = array();

			$now = time();

			// If end timestamp is in future, set a cache TTL until it's not.
			if ( $end_timestamp > $now ) {
				self::$cache_control_max_age = $end_timestamp - $now;
			}

			if ( empty( self::$entry_query ) ) {
				self::$entry_query = new WPCOM_Liveblog_Entry_Query( self::$post_id, self::KEY );
			}

			// Get liveblog entries within the start and end boundaries.
			$all_entries = self::$entry_query->get_all_entries_asc();
			$entries     = self::$entry_query->find_between_timestamps( $all_entries, $start_timestamp, $end_timestamp );

			// Render at most MAX_ENTRIES_PER_REQUEST entries, oldest first. A client
			// that has fallen behind advances its newest timestamp from the last
			// entry it receives, so it catches up over successive polls. Only a
			// burst of more entries than the cap inside one refresh interval would
			// keep a client from catching up without a reload.
			$entries = array_slice( $entries, 0, self::MAX_ENTRIES_PER_REQUEST );

			$pages    = false;
			$per_page = WPCOM_Liveblog_Lazyloader::get_number_of_entries();

			if ( ! empty( $entries ) ) {
				/**
				 * Loop through each liveblog entry, set the most recent timestamp, and
				 * put the JSON data for each entry into a neat little array.
				 */
				foreach ( $entries as $entry ) {
					$latest_timestamp   = max( $latest_timestamp, $entry->get_timestamp() );
					$entries_for_json[] = $entry->for_json();
				}

				$pages = ceil( count( self::flatten_entries( $all_entries ) ) / $per_page );
			}

			// Create the result array.
			$result = array(
				'entries'          => $entries_for_json,
				'latest_timestamp' => $latest_timestamp,
				'refresh_interval' => self::get_refresh_interval(),
				'pages'            => $pages,
			);

			if ( ! empty( $entries_for_json ) ) {
				do_action( 'liveblog_entry_request', $result );
			} else {
				do_action( 'liveblog_entry_request_empty' );
			}

			return $result;
		}

		/**
		 * Is a given post_id a liveblog enabled post?
		 *
		 * @global WP_Post $post
		 * @param int|null $post_id The post ID to check.
		 * @return bool
		 */
		public static function is_liveblog_post( $post_id = null ) {
			$state = self::get_liveblog_state( $post_id );
			return (bool) $state;
		}

		/**
		 * Are we viewing a liveblog post?
		 *
		 * @uses is_single()
		 * @uses is_liveblog_post()
		 * @return bool
		 */
		public static function is_viewing_liveblog_post() {
			return (bool) ( is_singular( self::$supported_post_types ) && self::is_liveblog_post() );
		}

		/**
		 * Get the IDs of every liveblog post matching a meta query.
		 *
		 * Covers every supported post type and fetches in pages, so callers
		 * that change liveblog state can work through the whole list without
		 * the results shifting under them.
		 *
		 * @since 1.13.1
		 *
		 * @param array $meta_query A WP_Query meta query.
		 * @return int[] Post IDs, oldest first.
		 */
		public static function get_liveblog_post_ids( $meta_query ) {
			$post_ids = array();
			$page     = 1;

			do {
				$query = new WP_Query(
					array(
						'post_type'      => self::$supported_post_types,
						'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						'order'          => 'ASC',
						'orderby'        => 'ID',
						'fields'         => 'ids',
						'posts_per_page' => 100,
						'paged'          => $page,
						'no_found_rows'  => true,
					)
				);

				$post_ids = array_merge( $post_ids, array_map( 'intval', $query->posts ) );
				$fetched  = count( $query->posts );
				++$page;
			} while ( 100 === $fetched );

			return $post_ids;
		}

		/**
		 * Get the liveblog state for a post.
		 *
		 * @param int|null $post_id The post ID to check.
		 * @return string|false One of: 'enable', 'archive', false.
		 */
		public static function get_liveblog_state( $post_id = null ) {
			if ( ! is_singular( self::$supported_post_types ) && ! is_admin() && ! self::$is_rest_api_call ) {
				return false;
			}
			if ( empty( $post_id ) ) {
				if ( ! empty( self::$post_id ) ) {
					$post_id = self::$post_id;
				} else {
					global $post;
					if ( ! $post ) {
						return false;
					}
					$post_id = $post->ID;
				}
			}
			$state = get_post_meta( $post_id, self::KEY, true );
			// Backwards compatibility with older values.
			if ( 1 === $state ) {
				$state = 'enable';
			}

			return $state;
		}

		/**
		 * Get the order entries are displayed in for a post.
		 *
		 * @since 1.13.0
		 *
		 * @param int|null $post_id The post ID. Defaults to the current liveblog post.
		 * @return string Either 'asc' (oldest first) or 'desc' (newest first).
		 */
		public static function get_entry_order( $post_id = null ) {
			if ( empty( $post_id ) ) {
				$post_id = self::$post_id ? self::$post_id : get_the_ID();
			}

			$order = get_post_meta( $post_id, self::ENTRY_ORDER_META_KEY, true );
			if ( in_array( $order, array( 'asc', 'desc' ), true ) ) {
				return $order;
			}

			/**
			 * Filters the default entry order for posts that have no order saved.
			 *
			 * @since 1.13.0
			 *
			 * @param string $order   Either 'desc' (newest first) or 'asc' (oldest first).
			 * @param int    $post_id The post ID.
			 */
			$order = apply_filters( 'liveblog_default_entry_order', 'desc', $post_id );

			return 'asc' === $order ? 'asc' : 'desc';
		}

		/**
		 * Is this the initial page request?
		 *
		 * Note that we do not use get_query_var() - it returns '' for all requests,
		 * which is valid for /post-name/liveblog/
		 *
		 * @global WP_Query $wp_query
		 * @return bool
		 */
		private static function is_initial_page_request() {
			global $wp_query;

			return (bool) ! isset( $wp_query->query_vars[ self::KEY ] );
		}

		/**
		 * Is this an ajax request for the entries?
		 *
		 * @uses get_query_var() to check for the URL_ENDPOINT
		 * @return bool
		 */
		private static function is_entries_ajax_request() {
			return (bool) get_query_var( self::URL_ENDPOINT );
		}

		/**
		 * Get timestamps from the current WP_Query
		 *
		 * Ensures that two timestamps exist, and returns a properly formatted empty
		 * array if not.
		 *
		 * @return array
		 */
		private static function get_timestamps_from_query() {

			// Look for timestamps and bail if none.
			$stamps = rtrim( get_query_var( self::URL_ENDPOINT ), '/' );
			if ( empty( $stamps ) ) {
				return array( false, false );
			}

			// Get timestamps from the query variable.
			$timestamps = explode( '/', $stamps );

			// Bail if there are not 2 timestamps.
			if ( 2 !== count( $timestamps ) ) {
				return array( false, false );
			}

			// Return integer timestamps in an array.
			return array_map( 'intval', $timestamps );
		}

		/**
		 * Handle CRUD actions for liveblog entries.
		 */
		public static function ajax_crud_entry() {
			// The URL post (set by handle_request() from the permalink) is the
			// authoritative target so a body parameter cannot redirect the action
			// at a post the caller is not permitted to edit.
			$post_id = (int) self::$post_id;

			self::ajax_current_user_can_edit_liveblog_for_post( $post_id );
			self::ajax_check_nonce();

			$args = array();

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in ajax_check_nonce().
			$crud_action = isset( $_POST['crud_action'] ) ? sanitize_text_field( wp_unslash( $_POST['crud_action'] ) ) : 0;
			// phpcs:enable

			if ( ! self::is_valid_crud_action( $crud_action ) ) {
				// translators: 1: crud action.
				self::send_user_error( sprintf( __( 'Invalid entry crud_action: %s', 'liveblog' ), $crud_action ) );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in ajax_check_nonce().
			$args['post_id']         = $post_id;
			$args['content']         = isset( $_POST['content'] ) ? sanitize_text_field( wp_unslash( $_POST['content'] ) ) : '';
			$args['entry_id']        = isset( $_POST['entry_id'] ) ? intval( $_POST['entry_id'] ) : 0;
			$args['author_id']       = isset( $_POST['author_id'] ) ? intval( $_POST['author_id'] ) : false;
			$args['contributor_ids'] = isset( $_POST['contributor_ids'] ) ? sanitize_text_field( wp_unslash( $_POST['contributor_ids'] ) ) : false;
			// phpcs:enable

			$entry = self::do_crud_entry( $crud_action, $args );

			if ( is_wp_error( $entry ) ) {
				self::send_server_error( $entry->get_error_message() );
			}

			// do_crud_entry() has already built the response, with the entry
			// converted for JSON.
			if ( WPCOM_Liveblog_Socketio_Loader::is_enabled() ) {
				WPCOM_Liveblog_Socketio::emit(
					'liveblog entry',
					$entry['entries'][0]
				);
			} else {
				self::json_return( $entry, array( 'cache' => false ) );
			}
		}

		/**
		 * Perform a specific CRUD action on an entry for a post.
		 *
		 * @param string $crud_action Allowed actions are insert|update|delete|delete_key.
		 * @param array  $args        An array of data to be passed to the crud method.
		 *
		 * @return mixed The result of the crud method.
		 */
		public static function do_crud_entry( $crud_action, $args ) {

			$args['user'] = wp_get_current_user();
			$entry        = call_user_func( array( 'WPCOM_Liveblog_Entry', $crud_action ), $args );
			if ( ! is_wp_error( $entry ) ) {
				// Do not send latest_timestamp. If we send it the client won't get
				// older entries. Since we send only the new one, we don't know if there
				// weren't any entries in between.
				$entry = array(
					'entries'          => array( $entry->for_json() ),
					'latest_timestamp' => null,
				);
			}

			return $entry;
		}

		/**
		 * Fetches the Liveblog entry with the ID given in the $_GET superglobal, and returns it via JSON.
		 */
		public static function ajax_single_entry() {

			// The URL is of the form "entry/entry_id".
			$fragments = explode( '/', get_query_var( self::URL_ENDPOINT ) );

			$entry_id = isset( $fragments[1] ) ? $fragments[1] : '';

			$result_for_json = self::get_single_entry( $entry_id );

			self::json_return( $result_for_json );
		}

		/**
		 * Get a single Liveblog entry for a post by entry ID.
		 *
		 * @param int $entry_id The ID of the entry.
		 *
		 * @return array An array of entry data.
		 */
		public static function get_single_entry( $entry_id ) {

			$entries            = array();
			$previous_timestamp = 0;
			$next_timestamp     = 0;

			if ( empty( self::$entry_query ) ) {
				self::$entry_query = new WPCOM_Liveblog_Entry_Query( self::$post_id, self::KEY );
			}

			// Why not just get the single entry rather than all?
			$all_entries = array_values( self::$entry_query->get_all() );

			foreach ( $all_entries as $key => $entry ) {
				if ( $entry_id !== $entry->get_id() ) {
					continue;
				}

				$entries = array( $entry );

				if ( isset( $all_entries[ $key - 1 ] ) ) {
					$previous_entry = $all_entries[ $key - 1 ];
					$next_timestamp = $previous_entry->get_timestamp();
				}

				if ( isset( $all_entries[ $key + 1 ] ) ) {
					$next_entry         = $all_entries[ $key + 1 ];
					$previous_timestamp = $next_entry->get_timestamp();
				}

				break;
			}

			$entries_for_json = array();

			// Set up an array containing the JSON data for Liveblog entry.
			foreach ( $entries as $entry ) {
				$entries_for_json[] = $entry->for_json();
			}

			// Set up the data to be returned via JSON.
			$result_for_json = array(
				'entries' => $entries_for_json,
			);

			if ( ! empty( $entries_for_json ) ) {
				// Entries found.
				$result_for_json['index']             = (int) filter_input( INPUT_GET, 'index', FILTER_SANITIZE_NUMBER_INT );
				$result_for_json['nextTimestamp']     = $next_timestamp;
				$result_for_json['previousTimestamp'] = $previous_timestamp;

				do_action( 'liveblog_entry_request', $result_for_json );
				self::$do_not_cache_response = true;
			} else {
				// No entries.
				do_action( 'liveblog_entry_request_empty' );
			}

			return $result_for_json;
		}

		/**
		 * Fetches all Liveblog entries that are to be lazyloaded, and returns them via JSON.
		 */
		public static function ajax_lazyload_entries() {

			// The URL is of the form "lazyload/optional_max_timestamp/optional_min_timestamp".
			$fragments = explode( '/', get_query_var( self::URL_ENDPOINT ) );

			// Get all Liveblog entries that are to be lazyloaded.
			$result_for_json = self::get_lazyload_entries(
				isset( $fragments[1] ) ? (int) $fragments[1] : 0,
				isset( $fragments[2] ) ? (int) $fragments[2] : 0
			);

			self::json_return( $result_for_json );
		}

		/**
		 * Get all Liveblog entries that are to be lazyloaded.
		 *
		 * @param int $max_timestamp Maximum timestamp for the Liveblog entries.
		 * @param int $min_timestamp Minimum timestamp for the Liveblog entries.
		 *
		 * @return array An array of json encoded results
		 */
		public static function get_lazyload_entries( $max_timestamp, $min_timestamp ) {

			if ( empty( self::$entry_query ) ) {
				self::$entry_query = new WPCOM_Liveblog_Entry_Query( self::$post_id, self::KEY );
			}

			// Get all Liveblog entries that are to be lazyloaded.
			$entries = self::$entry_query->get_for_lazyloading( $max_timestamp, $min_timestamp );

			$entries_for_json = array();

			if ( ! empty( $entries ) ) {
				$entries = array_slice( $entries, 0, WPCOM_Liveblog_Lazyloader::get_number_of_entries() );

				// Populate an array containing the JSON data for all Liveblog entries.
				foreach ( $entries as $entry ) {
					$entries_for_json[] = $entry->for_json();
				}
			}

			$result = array(
				'entries' => $entries_for_json,
				'index'   => (int) filter_input( INPUT_GET, 'index', FILTER_SANITIZE_NUMBER_INT ),
			);

			if ( ! empty( $entries_for_json ) ) {
				do_action( 'liveblog_entry_request', $result );
				self::$do_not_cache_response = true;
			} else {
				do_action( 'liveblog_entry_request_empty' );
			}

			return $result;
		}

		/**
		 * Get single entry.
		 *
		 * @param int|false $id Entry ID.
		 * @return array|false An array of json encoded results or false.
		 */
		public static function get_single_liveblog_entry( $id = false ) {
			if ( empty( self::$entry_query ) ) {
				self::$entry_query = new WPCOM_Liveblog_Entry_Query( self::$post_id, self::KEY );
			}

			return self::$entry_query->get_by_id( $id );
		}

		/**
		 * Get all entries for specific page.
		 *
		 * @param int          $page             Requested page.
		 * @param string|false $last_known_entry ID-timestamp of the last rendered entry.
		 * @param int|false    $id               Entry ID.
		 * @param string|null  $order            'asc' or 'desc'. Defaults to the post's entry order.
		 * @return array An array of json encoded results.
		 */
		public static function get_entries_paged( $page, $last_known_entry = false, $id = false, $order = null ) {

			if ( empty( self::$entry_query ) ) {
				self::$entry_query = new WPCOM_Liveblog_Entry_Query( self::$post_id, self::KEY );
			}

			$per_page = WPCOM_Liveblog_Lazyloader::get_number_of_entries();

			$entries = self::$entry_query->get_all_entries_asc();
			$entries = self::flatten_entries( $entries );

			if ( $last_known_entry ) {
				$last_known_entry = explode( '-', $last_known_entry );
				if ( isset( $last_known_entry[0], $last_known_entry[1] ) ) {
					$last_entry_id = (int) $last_known_entry[0];
					$index         = array_search( $last_entry_id, array_keys( $entries ), true );
					$entries       = array_slice( $entries, $index, null, true );
				}
			}

			if ( null === $order ) {
				$order = self::get_entry_order();
			}

			// Entries are newest first here, so the anchor above still drops anything newer than it.
			if ( 'asc' === $order ) {
				$entries = array_reverse( $entries, true );
			}

			$total = count( $entries );
			$pages = ceil( $total / $per_page );

			// If no page is passed but entry id is, we search for the correct page.
			if ( false === $page && false !== $id ) {
				$index = array_search( (int) $id, array_keys( $entries ), true );
				++$index;
				$page = ceil( $index / $per_page );
			}

			$offset  = $per_page * ( $page - 1 );
			$entries = array_slice( $entries, $offset, $per_page );
			$entries = self::entries_for_json( $entries );

			$result = array(
				'entries' => $entries,
				'page'    => (int) $page,
				'pages'   => (int) $pages,
				'total'   => (int) $total,
			);

			if ( ! empty( $entries ) ) {
				do_action( 'liveblog_entry_request', $result );
				self::$do_not_cache_response = true;
			} else {
				do_action( 'liveblog_entry_request_empty' );
			}

			return $result;
		}

		/**
		 * Convert array of entries to their json response.
		 *
		 * @param array $entries Array of entry objects.
		 * @return array Array of entries formatted for JSON.
		 */
		public static function entries_for_json( $entries ) {
			$entries_for_json = array();
			foreach ( $entries as $entry ) {
				$entries_for_json[] = $entry->for_json();
			}
			return $entries_for_json;
		}


		/**
		 * Flattens entries by running updates and deletes to get actual list of entries.
		 *
		 * @param array $entries Array of entry objects.
		 * @return array Flattened array of entries.
		 */
		public static function flatten_entries( $entries ) {
			if ( empty( $entries ) || ! is_array( $entries ) ) {
				return array();
			}
			$flatten = array();
			foreach ( $entries as $entry ) {
				$type = $entry->get_type();
				$id   = $entry->get_id();

				if ( ! empty( $entry->replaces ) ) {
					$id = $entry->replaces;
				}

				switch ( $type ) {
					case 'new':
						$flatten[ $id ] = $entry;
						break;
					case 'update':
						$flatten[ $id ] = $entry;
						break;
					case 'delete':
						unset( $flatten[ $id ] );
						break;
				}
			}

			return array_reverse( $flatten, true );
		}

		/**
		 * Handle AJAX preview entry request.
		 *
		 * @return void
		 */
		public static function ajax_preview_entry() {
			self::ajax_current_user_can_edit_liveblog_for_post( (int) self::$post_id );

			// Preview runs the same `liveblog_before_preview_entry` filter chain as the
			// editor. Feature filters (notably hashtags) call wp_insert_term() on any
			// new tag in the content, so an unauthenticated POST can pollute the
			// hashtag taxonomy. Require the standard liveblog nonce here.
			self::ajax_check_nonce();

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in ajax_check_nonce().
			$entry_content = isset( $_REQUEST['entry_content'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['entry_content'] ) ) : '';
			$entry_content = self::format_preview_entry( $entry_content );

			self::json_return( $entry_content );
		}

		/**
		 * Format the passed in content and give it back in an array.
		 *
		 * @param string $entry_content The entry content to be previewed.
		 *
		 * @return array The entry content wrapped in HTML elements.
		 */
		public static function format_preview_entry( $entry_content ) {
			$entry_content = stripslashes( wp_filter_post_kses( $entry_content ) );
			$entry_content = apply_filters( 'liveblog_before_preview_entry', array( 'content' => $entry_content ) );
			$entry_content = $entry_content['content'];
			$entry_content = WPCOM_Liveblog_Entry::render_content( $entry_content );

			do_action( 'liveblog_preview_entry', $entry_content );

			return array( 'html' => $entry_content );
		}

		/**
		 * Handle unknown AJAX action.
		 *
		 * @return void
		 */
		public static function ajax_unknown() {
			self::send_user_error( __( 'Unknown liveblog action', 'liveblog' ) );
		}


		/** Comment Methods *******************************************************/

		/**
		 * Add a liveblog class to each comment, so they can be styled.
		 *
		 * @param array  $classes    The existing classes.
		 * @param string $css_class  The class name.
		 * @param int    $comment_id The comment ID.
		 * @return array Modified classes.
		 */
		public static function add_comment_class( $classes, $css_class, $comment_id ) {
			if ( self::KEY === get_comment_type( $comment_id ) ) {
				$classes[] = 'liveblog-entry';
				$classes[] = 'liveblog-entry-class-' . $comment_id;
			}
			return $classes;
		}

		/**
		 * Enqueue admin scripts and styles.
		 *
		 * @param string $hook_suffix The current admin page.
		 * @return void
		 */
		public static function admin_enqueue_scripts( $hook_suffix ) {
			global $post;

			// Enqueue admin scripts only if adding or editing a supported post type.
			if ( in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) && post_type_supports( get_post_type(), self::KEY ) ) {
				$endpoint_url = '';
				$use_rest_api = 0;

				if ( self::use_rest_api() ) {
					$endpoint_url = WPCOM_Liveblog_Rest_Api::build_endpoint_base() . $post->ID . '/post_state';
					$use_rest_api = 1;
				}

				// Load dependencies from .asset.php file generated by @wordpress/scripts.
				$asset_file   = include plugin_dir_path( __FILE__ ) . 'build/admin.asset.php';
				$dependencies = isset( $asset_file['dependencies'] ) ? $asset_file['dependencies'] : array();
				$version      = isset( $asset_file['version'] ) ? $asset_file['version'] : self::VERSION;

				wp_enqueue_style( self::KEY, plugins_url( 'build/admin.css', __FILE__ ), array(), $version );
				wp_enqueue_script( 'liveblog-admin', plugins_url( 'build/admin.js', __FILE__ ), $dependencies, $version, false );
				wp_localize_script(
					'liveblog-admin',
					'liveblog_admin_settings',
					array(
						'nonce_key'                    => self::NONCE_KEY,
						'nonce'                        => wp_create_nonce( self::NONCE_ACTION ),
						'error_message_template'       => __( 'Error {error-code}: {error-message}', 'liveblog' ),
						'short_error_message_template' => __( 'Error: {error-message}', 'liveblog' ),
						'use_rest_api'                 => $use_rest_api,
						'endpoint_url'                 => $endpoint_url,
					)
				);
				// Also set liveblog_settings for admin context (needed by webpack_public_path).
				wp_localize_script(
					'liveblog-admin',
					'liveblog_settings',
					array(
						'plugin_dir' => plugin_dir_url( __FILE__ ),
					)
				);
			}
		}

		/**
		 * Enqueue the necessary CSS and JS that liveblog needs to function.
		 *
		 * @return If not a liveblog post
		 */
		public static function enqueue_scripts() {

			if ( ! self::is_viewing_liveblog_post() ) {
				return;
			}

			// Load dependencies from .asset.php file generated by @wordpress/scripts.
			$asset_file   = include plugin_dir_path( __FILE__ ) . 'build/app.asset.php';
			$dependencies = isset( $asset_file['dependencies'] ) ? $asset_file['dependencies'] : array();
			$version      = isset( $asset_file['version'] ) ? $asset_file['version'] : self::VERSION;

			/**
			 * Filter whether to load Liveblog's default frontend styles.
			 *
			 * Themes can use this filter to disable the plugin's default CSS
			 * and provide their own styling for better theme integration.
			 *
			 * This filter applies to frontend and AMP styles only, not admin styles.
			 *
			 * @since 1.11.0
			 *
			 * @param bool $load_styles Whether to load default styles. Default true.
			 */
			if ( apply_filters( 'liveblog_load_default_styles', true ) ) {
				wp_enqueue_style( self::KEY, plugins_url( 'build/app.css', __FILE__ ), array(), $version );
			}

			// Load client scripts.
			wp_enqueue_script( self::KEY, plugins_url( 'build/app.js', __FILE__ ), $dependencies, $version, true );
			wp_set_script_translations( self::KEY, 'liveblog' );

			if ( self::is_liveblog_editable() ) {
				self::add_default_plupload_settings();
			}

			self::$latest_timestamp = self::$entry_query->get_latest_timestamp();

			wp_localize_script(
				self::KEY,
				'liveblog_settings',
				apply_filters(
					'liveblog_settings',
					array(
						'permalink'                    => get_permalink(),
						'plugin_dir'                   => plugin_dir_url( __FILE__ ),
						'post_id'                      => get_the_ID(),
						'state'                        => self::get_liveblog_state(),
						'is_liveblog_editable'         => self::is_liveblog_editable(),
						'current_user'                 => self::get_current_user(),
						'socketio_enabled'             => WPCOM_Liveblog_Socketio_Loader::is_enabled(),

						'key'                          => self::KEY,
						'nonce_key'                    => self::NONCE_KEY,
						'nonce'                        => wp_create_nonce( self::NONCE_ACTION ),

						'image_nonce'                  => wp_create_nonce( 'media-form' ),
						'default_image_size'           => apply_filters( 'liveblog_default_image_size', self::DEFAULT_IMAGE_SIZE ),

						'latest_entry_timestamp'       => self::$latest_timestamp,
						'latest_entry_id'              => self::$entry_query->get_latest_id(),
						'timestamp'                    => time(),
						'utc_offset'                   => get_option( 'gmt_offset' ) * 60, // In minutes.
						'timezone_string'              => wp_timezone_string(),
						'locale'                       => get_locale(),
						'date_format'                  => get_option( 'date_format' ),
						'time_format'                  => get_option( 'time_format' ),
						'entries_per_page'             => WPCOM_Liveblog_Lazyloader::get_number_of_entries(),
						'entry_order'                  => self::get_entry_order(),

						'refresh_interval'             => self::get_refresh_interval(),
						'focus_refresh_interval'       => self::FOCUS_REFRESH_INTERVAL,
						'max_consecutive_retries'      => self::MAX_CONSECUTIVE_RETRIES,
						'delay_threshold'              => self::DELAY_THRESHOLD,
						'delay_multiplier'             => self::DELAY_MULTIPLIER,
						'fade_out_duration'            => self::FADE_OUT_DURATION,

						'use_rest_api'                 => intval( self::use_rest_api() ),
						'endpoint_url'                 => self::get_entries_endpoint_url(),
						'cross_domain'                 => false,

						'features'                     => WPCOM_Liveblog_Entry_Extend::get_enabled_features(),
						'autocomplete'                 => WPCOM_Liveblog_Entry_Extend::get_autocomplete( get_the_ID() ),
						'command_class'                => apply_filters( 'liveblog_command_class', WPCOM_Liveblog_Entry_Extend_Feature_Commands::$class_prefix ),

						// Internationalization strings.
						'delete_confirmation'          => __( 'Do you really want to delete this entry? There is no way back.', 'liveblog' ),
						'delete_key_confirm'           => __( 'Do you want to delete this key entry?', 'liveblog' ),
						'error_message_template'       => __( 'Error {error-code}: {error-message}', 'liveblog' ),
						'short_error_message_template' => __( 'Error: {error-message}', 'liveblog' ),
						'new_update'                   => __( 'Liveblog: {number} new update', 'liveblog' ),
						'new_updates'                  => __( 'Liveblog: {number} new updates', 'liveblog' ),
						'create_link_prompt'           => __( 'Provide URL for link:', 'liveblog' ),

						// CSS class names.
						'class_term_prefix'            => __( 'term-', 'liveblog' ),
						'class_alert'                  => __( 'type-alert', 'liveblog' ),
						'class_key'                    => __( 'type-key', 'liveblog' ),

						/**
						 * Filters the Author list debounce time, defaults to 500ms.
						 *
						 * @since 1.9.2
						 *
						 * @param int $time Author list debounce time.
						 */
						'author_list_debounce_time'    => apply_filters( 'liveblog_author_list_debounce_time', self::AUTHOR_LIST_DEBOUNCE_TIME ),
					)
				)
			);
			wp_localize_script(
				'liveblog-publisher',
				'liveblog_publisher_settings',
				array(
					'loading_preview'         => __( 'Loading preview…', 'liveblog' ),
					'new_entry_tab_label'     => __( 'New Entry', 'liveblog' ),
					'new_entry_submit_label'  => __( 'Publish Update', 'liveblog' ),
					'edit_entry_tab_label'    => __( 'Edit Entry', 'liveblog' ),
					'edit_entry_submit_label' => __( 'Update', 'liveblog' ),
				)
			);
		}

		/**
		 * Sets up some default Plupload settings so we can upload meda theme-side
		 *
		 * @global type $wp_scripts
		 */
		private static function add_default_plupload_settings() {
			global $wp_scripts;

			$defaults = array(
				'runtimes'            => 'html5,silverlight,flash,html4',
				'file_data_name'      => 'async-upload',
				'multiple_queues'     => true,
				'max_file_size'       => wp_max_upload_size() . 'b',
				'url'                 => admin_url( 'admin-ajax.php', 'relative' ),
				'flash_swf_url'       => includes_url( 'js/plupload/plupload.flash.swf' ),
				'silverlight_xap_url' => includes_url( 'js/plupload/plupload.silverlight.xap' ),
				'filters'             => array(
					array(
						'title'      => __( 'Allowed Files', 'liveblog' ),
						'extensions' => '*',
					),
				),
				'multipart'           => true,
				'urlstream_upload'    => true,
				'multipart_params'    => array(
					'action'   => 'upload-attachment',
					'_wpnonce' => wp_create_nonce( 'media-form' ),
				),
			);

			$settings = array(
				'defaults' => $defaults,
				'browser'  => array(
					'mobile'    => ( function_exists( 'jetpack_is_mobile' ) ? jetpack_is_mobile() : wp_is_mobile() ), // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_is_mobile_wp_is_mobile -- Fallback when Jetpack is not available.
					'supported' => _device_can_upload(),
				),
			);

			$script = 'var _wpPluploadSettings = ' . wp_json_encode( $settings ) . ';';
			$data   = $wp_scripts->get_data( 'wp-plupload', 'data' );

			if ( ! empty( $data ) ) {
				$script = "$data\n$script";
			}

			$wp_scripts->add_data( 'wp-plupload', 'data', $script );
		}

		/**
		 * Get the URL of a specific liveblog entry.
		 *
		 * @return string
		 */
		private static function get_entries_endpoint_url() {
			if ( self::use_rest_api() ) {
				$url = WPCOM_Liveblog_Rest_Api::build_endpoint_base() . self::$post_id . '/';
			} else {
				$post_permalink = get_permalink( self::$post_id );
				if ( false !== strpos( $post_permalink, '?p=' ) ) {
					$url = add_query_arg( self::URL_ENDPOINT, '', $post_permalink ) . '='; // Returns something like ?p=1&liveblog=.
				} else {
					$url = trailingslashit( trailingslashit( $post_permalink ) . self::URL_ENDPOINT ); // Returns something like /2012/01/01/post/liveblog/.
				}
			}

			return apply_filters( 'liveblog_endpoint_url', $url, self::$post_id );
		}

		/** Display Methods *******************************************************/

		/**
		 * Filter the_content and add the liveblog theme-side UI above the normal
		 * content area.
		 *
		 * @param string $content The post content.
		 * @return string Modified content.
		 */
		public static function add_liveblog_to_content( $content ) {

			// We don't want to add the liveblog to other loops on the same page.
			if ( ! self::is_viewing_liveblog_post() ) {
				return $content;
			}

			$liveblog_output = '<div id="wpcom-liveblog-container" class="' . self::$post_id . '"></div>';

			$liveblog_output = apply_filters( 'liveblog_add_to_content', $liveblog_output, $content, self::$post_id );

			/**
			 * Filters whether the liveblog output should appear at the top of the post content.
			 *
			 * By default, the liveblog container is appended after the post content.
			 * Return true to prepend the liveblog before the post content instead.
			 *
			 * @since 1.10.0
			 *
			 * @param bool $at_top Whether to display the liveblog at the top. Default false.
			 */
			if ( true === apply_filters( 'liveblog_output_at_top', false ) ) {
				return wp_kses_post( $liveblog_output ) . $content;
			}

			return $content . wp_kses_post( $liveblog_output );
		}

		/**
		 * Get the template part in an output buffer and return it.
		 *
		 * @param string $template_name      Template file name.
		 * @param array  $template_variables Variables to pass to the template.
		 * @return string Template output.
		 */
		public static function get_template_part( $template_name, $template_variables = array() ) {
			ob_start();

			$allowed_variables = array(
				'wp_version',
				'min_version',
				'entries',
				'active_text',
				'buttons',
				'update_text',
				'extra_fields',
				'options',
				'message',
				'plugin',
				'current_key_template',
				'current_key_format',
				'current_key_limit',
				'key_name',
				'key_format_name',
				'key_description',
				'key_limit',
				'key_button',
				'templates',
				'formats',
				'title',
				'template',
				'wrap',
				'class',
				'new_label',
				'new_button',
				'entry_order',
			);

			foreach ( $template_variables as $key => $value ) {
				// Only allow variables from the allowlist.
				if ( in_array( $key, $allowed_variables, true ) ) {
					${$key} = $value;
				}
			}
			$theme_template       = get_template_directory() . '/liveblog/' . ltrim( $template_name, '/' );
			$child_theme_template = get_stylesheet_directory() . '/liveblog/' . ltrim( $template_name, '/' );
			if ( file_exists( $child_theme_template ) ) {
				include $child_theme_template; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.IncludingFile
			} elseif ( file_exists( $theme_template ) ) {
				include $theme_template; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.IncludingFile
			} elseif ( self::$custom_template_path && file_exists( self::$custom_template_path . '/' . $template_name ) ) {
				include self::$custom_template_path . '/' . $template_name; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.IncludingFile
			} else {
				include __DIR__ . '/templates/' . $template_name;
			}
			return ob_get_clean();
		}

		/** Admin Methods *********************************************************/

		/**
		 * Register the metabox with the supporting post-type.
		 *
		 * @param string $post_type The post type.
		 * @return void
		 */
		public static function add_meta_box( $post_type ) {

			// Bail if not supported.
			if ( ! post_type_supports( $post_type, self::KEY ) ) {
				return;
			}

			add_meta_box( self::KEY, __( 'Liveblog', 'liveblog' ), array( __CLASS__, 'display_meta_box' ) );
		}

		/**
		 * Handle image embed for liveblog entries.
		 *
		 * @param array  $matches  Regex matches.
		 * @param array  $attr     Shortcode attributes.
		 * @param string $url      The URL.
		 * @param array  $rawattr  Raw shortcode attributes.
		 * @return string The embed HTML.
		 */
		public static function image_embed_handler( $matches, $attr, $url, $rawattr ) {
			$embed = sprintf( '<img src="%s" alt="" />', esc_url( $url ) );
			return apply_filters( 'embed_liveblog_image', $embed, $matches, $attr, $url, $rawattr ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy hook name.
		}

		/**
		 * Output the metabox.
		 *
		 * @param WP_Post $post The post object.
		 * @return void
		 */
		public static function display_meta_box( $post ) {

			// Get and display the metabox content.
			echo self::get_meta_box( $post ); // @codingStandardsIgnoreLine
		}

		/**
		 * Get the metabox for outputting.
		 *
		 * @param WP_Post $post The post object.
		 *
		 * @return string The metabox markup.
		 */
		public static function get_meta_box( $post ) {
			$current_state  = self::get_liveblog_state( $post->ID );
			$is_published   = 'publish' === $post->post_status;
			$permalink_link = $is_published
				? sprintf( ' <a href="%s">%s</a>', esc_url( get_permalink( $post ) ), __( 'Visit the liveblog &rarr;', 'liveblog' ) )
				: '';

			$buttons = array(
				'enable'  => array(
					'value'       => 'enable',
					'text'        => __( 'Enable', 'liveblog' ),
					'description' => __( 'Enables liveblog on this post. Posting tools are enabled for editors, visitors get the latest updates.', 'liveblog' ),
					'active-text' => sprintf(
						/* translators: %s: optional link to view the liveblog */
						__( 'There is an <strong>enabled</strong> liveblog on this post.%s', 'liveblog' ),
						$permalink_link
					),
					'primary'     => true,
					'disabled'    => false,
				),
				'archive' => array(
					'value'       => 'archive',
					'text'        => __( 'Archive', 'liveblog' ),
					'description' => __( 'Archives the liveblog on this post. Visitors still see the liveblog entries, but posting tools are hidden.', 'liveblog' ),
					'active-text' => sprintf(
						/* translators: %s: optional link to view the liveblog archive */
						__( 'There is an <strong>archived</strong> liveblog on this post.%s', 'liveblog' ),
						$permalink_link
					),
					'primary'     => false,
					'disabled'    => false,
				),
				'disable' => array(
					'value'       => 'disable',
					'text'        => __( 'Disable', 'liveblog' ),
					'description' => __( 'Removes liveblog from this post. Existing entries are kept as comments.', 'liveblog' ),
					'active-text' => '',
					'primary'     => false,
					'disabled'    => false,
				),
			);
			if ( $current_state ) {
				$active_text                           = $buttons[ $current_state ]['active-text'];
				$buttons[ $current_state ]['disabled'] = true;
			} else {
				$active_text                    = __( 'This is a normal WordPress post, without a liveblog.', 'liveblog' );
				$buttons['archive']['disabled'] = true;
				$buttons['disable']['disabled'] = true;
			}
			$update_text  = __( 'Settings have been successfully updated.', 'liveblog' );
			$extra_fields = array(
				self::get_template_part(
					'liveblog-entry-order-admin.php',
					array(
						'entry_order' => self::get_entry_order( $post->ID ),
					)
				),
			);
			$extra_fields = apply_filters( 'liveblog_admin_add_settings', $extra_fields, $post->ID );

			return self::get_template_part( 'meta-box.php', compact( 'active_text', 'buttons', 'update_text', 'extra_fields' ) );
		}

		/**
		 * Handle AJAX request to set liveblog state for a post.
		 *
		 * @return void
		 */
		public static function admin_ajax_set_liveblog_state_for_post() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified in ajax_check_nonce().
			$post_id   = isset( $_REQUEST['post_id'] ) ? (int) $_REQUEST['post_id'] : 0;
			$new_state = isset( $_REQUEST['state'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['state'] ) ) : '';
			// phpcs:enable

			self::ajax_current_user_can_edit_liveblog_for_post( $post_id );
			self::ajax_check_nonce();

			$meta_box = self::admin_set_liveblog_state_for_post( $post_id, $new_state, $_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified above.

			if ( ! $meta_box ) {
				if ( wp_is_post_revision( $post_id ) ) {
					// translators: 1: post ID.
					self::send_user_error( sprintf( __( 'The post is a revision: %s', 'liveblog' ), $post_id ) );
				}

				// translators: 1: post ID.
				self::send_user_error( sprintf( __( 'Non-existing post ID: %s', 'liveblog' ), $post_id ) );
			}

			self::json_return( $meta_box );
		}

		/**
		 * Update the Liveblog state and return the metabox to be displayed.
		 *
		 * @param int    $post_id      Post ID.
		 * @param string $new_state    The new state to give the Liveblog post. One of enable|archive|disable.
		 * @param array  $request_vars Request variables.
		 *
		 * @return string|false The metabox markup or false on failure.
		 */
		public static function admin_set_liveblog_state_for_post( $post_id, $new_state, $request_vars ) {

			$post = get_post( $post_id );

			if ( empty( $post ) || wp_is_post_revision( $post_id ) ) {
				return false;
			}

			do_action( 'liveblog_admin_settings_update', $request_vars, $post_id );

			// The order select is sent with every metabox button, so save it on any click.
			if ( isset( $request_vars['liveblog-entry-order'] ) && in_array( $request_vars['liveblog-entry-order'], array( 'asc', 'desc' ), true ) ) {
				update_post_meta( $post_id, self::ENTRY_ORDER_META_KEY, $request_vars['liveblog-entry-order'] );
			}

			self::set_liveblog_state( $post_id, $new_state );

			return self::get_meta_box( $post );
		}

		/**
		 * Sets the status of the Liveblog.
		 *
		 * Integrates with the Auto Archive feature to check
		 * archive date and update where required. Means a liveblog
		 * can be auto archived and re-enabled extending the auto archive
		 * forward by the pre-determined amount of days from the re-enable
		 * date.
		 *
		 * @param int    $post_id   The post ID.
		 * @param string $new_state The new state.
		 *
		 * @return bool|void False on invalid state, void otherwise.
		 */
		public static function set_liveblog_state( $post_id, $new_state ) {

			// If the auto_archive feature is not disabled.
			if ( null !== self::$auto_archive_days ) {
				// Get the current state.
				$current_state = get_post_meta( $post_id, self::KEY, false );

				// Instantiate an entry query object.
				$query            = new WPCOM_Liveblog_Entry_Query( $post_id, self::KEY );
				$latest_timestamp = ( null !== $query->get_latest_timestamp() ) ? $query->get_latest_timestamp() : strtotime( gmdate( 'Y-m-d H:i:s' ) );

				// Set autoarchive date based on latest timestamp.
				$autoarchive_date = strtotime( ' + ' . self::$auto_archive_days . ' days', $latest_timestamp );

				// If the old state is archive and the new state is active or there is no current state and the new state is enable.
				if ( ( 0 === count( $current_state ) && 'enable' === $new_state ) || ( 'archive' === $current_state[0] && 'enable' === $new_state ) ) {

					// Then the live blog is being setup for the first time or is being reactivated.
					update_post_meta( $post_id, self::$auto_archive_expiry_key, $autoarchive_date );
				}
			}

			// Let's update the post_meta state as per usual.
			if ( in_array( $new_state, array( 'enable', 'archive' ), true ) ) {
				update_post_meta( $post_id, self::KEY, $new_state );
				do_action( "liveblog_{$new_state}_post", $post_id );
			} elseif ( 'disable' === $new_state ) {
				delete_post_meta( $post_id, self::KEY );

				// Let's remove the autoarchive meta data too.
				delete_post_meta( $post_id, self::$auto_archive_expiry_key );

				do_action( 'liveblog_disable_post', $post_id );
			} else {
				return false;
			}
		}

		/**
		 * Hooks in and updates the autoarchive date if not disabled.
		 *
		 * Means that any update moving forward pushes the auto archive date
		 * in turn.
		 *
		 * @param array $args Passed in arguments.
		 * @return array Post filtered arguments.
		 */
		public static function update_autoarchive_expiry( $args ) {
			if ( null !== self::$auto_archive_days ) {
				// Instantiate an entry query object.
				$query = new WPCOM_Liveblog_Entry_Query( $args['post_id'], self::KEY );

				// Set autoarchive date based on latest timestamp.
				$autoarchive_date = strtotime( ' + ' . self::$auto_archive_days . ' days', $query->get_latest_timestamp() );

				// Update the Post Meta the extend the AutoArchive Date.
				update_post_meta( $args['post_id'], self::$auto_archive_expiry_key, $autoarchive_date );
			}

			return $args;
		}

		/**
		 * Indicate in the post list that a post is a liveblog.
		 *
		 * @param array        $post_states Array of post states.
		 * @param WP_Post|null $post        The post object.
		 * @return array Modified post states.
		 * @filter display_post_states
		 */
		public static function add_display_post_state( $post_states, $post = null ) {
			if ( is_null( $post ) ) {
				$post = get_post();
			}
			if ( self::is_liveblog_post( $post->ID ) ) {
				$liveblog_state = self::get_liveblog_state( $post->ID );
				if ( 'enable' === $liveblog_state ) {
					$post_states[] = __( 'Liveblog', 'liveblog' );
				} elseif ( 'archive' === $liveblog_state ) {
					$post_states[] = __( 'Liveblog (archived)', 'liveblog' );
				}
			}
			return $post_states;
		}

		/**
		 * Register the query_var for filtering posts by liveblog state.
		 *
		 * @param array $query_vars Array of query variables.
		 * @return array Modified query variables.
		 * @filter query_vars
		 */
		public static function add_query_var_for_post_filtering( $query_vars ) {
			$query_vars[] = 'liveblog_state';
			return $query_vars;
		}

		/**
		 * Render the liveblog state select to filter posts in the post table.
		 *
		 * @action restrict_manage_posts
		 * @return void
		 */
		public static function add_post_filtering_dropdown_to_manage_posts() {
			$current_screen = get_current_screen();
			if ( ! post_type_supports( $current_screen->post_type, self::KEY ) ) {
				return;
			}

			$options = array(
				''        => __( 'Filter liveblogs', 'liveblog' ),
				'any'     => __( 'Any liveblogs', 'liveblog' ),
				'enable'  => __( 'Enabled liveblogs', 'liveblog' ),
				'archive' => __( 'Archived liveblogs', 'liveblog' ),
				'none'    => __( 'No liveblogs', 'liveblog' ),
			);
			echo self::get_template_part( 'restrict-manage-posts.php', compact( 'options' ) ); // @codingStandardsIgnoreLine
		}

		/**
		 * Translate the liveblog_state query_var into a meta_query.
		 *
		 * @param WP_Query $query The query object.
		 * @return void
		 */
		public static function handle_query_vars_for_post_filtering( $query ) {
			if ( ! $query->is_main_query() ) {
				return;
			}
			$state = $query->get( 'liveblog_state' );
			if ( 'any' === $state ) {
				$new_meta_query_clause = array(
					'key'     => self::KEY,
					'compare' => 'EXISTS',
				);
			} elseif ( 'none' === $state ) {
				$new_meta_query_clause = array(
					'key'     => self::KEY,
					'compare' => 'NOT EXISTS',
				);
			} elseif ( in_array( $state, array( 'enable', 'archive' ), true ) ) {
				$new_meta_query_clause = array(
					'key'   => self::KEY,
					'value' => $state,
				);
			}

			if ( isset( $new_meta_query_clause ) ) {
				$meta_query = $query->get( 'meta_query' );
				if ( empty( $meta_query ) ) {
					$meta_query = array();
				}
				array_push( $meta_query, $new_meta_query_clause );
				$query->set( 'meta_query', $meta_query );
			}
		}

		/** Error Methods *********************************************************/

		/**
		 * Can the current user edit liveblog data (non-ajax).
		 *
		 * @return bool
		 */
		public static function current_user_can_edit_liveblog() {
			$retval = current_user_can( apply_filters( 'liveblog_edit_cap', self::EDIT_CAP ) );
			return (bool) apply_filters( 'liveblog_current_user_can_edit_liveblog', $retval );
		}

		/**
		 * Check if the liveblog is editable by the current user.
		 *
		 * @return bool
		 */
		public static function is_liveblog_editable() {
			return self::current_user_can_edit_liveblog() && 'enable' === self::get_liveblog_state();
		}

		/**
		 * Can the current user edit liveblog data (ajax).
		 *
		 * Sends an error if not.
		 *
		 * @return void
		 */
		public static function ajax_current_user_can_edit_liveblog() {
			if ( ! self::current_user_can_edit_liveblog() ) {
				self::send_forbidden_error( __( "Cheatin', uh?", 'liveblog' ) );
			}
		}

		/**
		 * Can the current user edit liveblog entries on a specific post.
		 *
		 * Post-scoped variant of `current_user_can_edit_liveblog()`. Checks the
		 * `edit_post` meta capability on the supplied post so that holding only a
		 * global capability such as `publish_posts` does not authorise mutation of
		 * another user's liveblog.
		 *
		 * @param int $post_id The target post ID.
		 * @return bool
		 */
		public static function current_user_can_edit_liveblog_for_post( $post_id ) {
			$post_id = (int) $post_id;
			$post    = $post_id > 0 ? get_post( $post_id ) : null;
			$retval  = ( $post instanceof \WP_Post && current_user_can( 'edit_post', $post_id ) );

			/** This filter is documented above in current_user_can_edit_liveblog(). */
			return (bool) apply_filters( 'liveblog_current_user_can_edit_liveblog', $retval );
		}

		/**
		 * Post-scoped ajax permission gate.
		 *
		 * Sends a 403 error response if the current user cannot edit liveblog
		 * entries on the supplied post.
		 *
		 * @param int $post_id The target post ID.
		 * @return void
		 */
		public static function ajax_current_user_can_edit_liveblog_for_post( $post_id ) {
			if ( ! self::current_user_can_edit_liveblog_for_post( $post_id ) ) {
				self::send_forbidden_error( __( "Cheatin', uh?", 'liveblog' ) );
			}
		}

		/**
		 * Check for valid intention, and send an error if there is none.
		 *
		 * @param string $action The nonce action to check.
		 * @return void
		 */
		public static function ajax_check_nonce( $action = self::NONCE_ACTION ) {
			if ( ! isset( $_REQUEST[ self::NONCE_KEY ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST[ self::NONCE_KEY ] ) ), $action ) ) { // Input var ok.
				self::send_forbidden_error( __( 'Sorry, we could not authenticate you.', 'liveblog' ) );
			}
		}

		/** Feedback **************************************************************/

		/**
		 * Send a server error message.
		 *
		 * @param string $message The error message.
		 * @return void
		 */
		private static function send_server_error( $message ) {
			self::status_header_with_message( 500, $message );
			exit();
		}

		/**
		 * Send a user error message.
		 *
		 * @param string $message The error message.
		 * @return void
		 */
		private static function send_user_error( $message ) {
			self::status_header_with_message( 406, $message );
			exit();
		}

		/**
		 * Send a forbidden error message.
		 *
		 * @param string $message The error message.
		 * @return void
		 */
		private static function send_forbidden_error( $message ) {
			self::status_header_with_message( 403, $message );
			exit();
		}

		/**
		 * Encode some data and echo it (possibly without cached headers).
		 *
		 * @param array $data The data to return.
		 * @param array $args Optional arguments.
		 * @return void
		 */
		private static function json_return( $data, $args = array() ) {
			$args = wp_parse_args(
				$args,
				array(
					// Set false for nocache; set int for Cache-control+max-age.
					'cache' => self::RESPONSE_CACHE_MAX_AGE,
				)
			);
			$args = apply_filters( 'liveblog_json_return_args', $args, $data );

			// Send cache headers, where appropriate.
			if ( false === $args['cache'] ) {
				nocache_headers();
			} elseif ( is_numeric( $args['cache'] ) ) {
				header( sprintf( 'Cache-Control: max-age=%d', $args['cache'] ) );
			}

			header( 'Content-Type: application/json' );
			self::prevent_caching_if_needed();
			echo wp_json_encode( $data );
			exit();
		}

		/**
		 * Modify the header and description in the global array.
		 *
		 * @global array $wp_header_to_desc
		 * @param int    $status  HTTP status code.
		 * @param string $message Status message.
		 * @return void
		 */
		private static function status_header_with_message( $status, $message ) {
			global $wp_header_to_desc;

			$status                       = absint( $status );
			$official_message             = isset( $wp_header_to_desc[ $status ] ) ? $wp_header_to_desc[ $status ] : '';
			$wp_header_to_desc[ $status ] = self::sanitize_http_header( $message ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Temporarily modifying for custom status message.

			status_header( $status );

			$wp_header_to_desc[ $status ] = $official_message; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring original value.
		}

		/**
		 * Removes newlines from headers.
		 *
		 * The only forbidden value in a header is a newline. PHP has a safe
		 * guard against header splitting, but it doesn't set the header at all.
		 *
		 * @param string $text The header text to sanitize.
		 * @return string Sanitized header text.
		 */
		public static function sanitize_http_header( $text ) {
			return str_replace( array( "\n", "\r", chr( 0 ) ), '', $text );
		}

		/**
		 * Hide meta key from being edited from users.
		 *
		 * @param bool   $is_protected Whether the meta key is protected.
		 * @param string $meta_key     The meta key.
		 * @return bool Whether the meta key is protected.
		 */
		public static function protect_liveblog_meta_key( $is_protected, $meta_key ) {
			if ( self::KEY === $meta_key ) {
				return true;
			}

			return $is_protected;
		}

		/**
		 * Tells browsers to not cache the response if $do_not_cache_response is true.
		 *
		 * @return void
		 */
		public static function prevent_caching_if_needed() {
			if ( self::$do_not_cache_response ) {
				nocache_headers();
			} elseif ( self::$cache_control_max_age && ! headers_sent() ) {
				header( 'Cache-control: max-age=' . self::$cache_control_max_age );
				header( 'Expires: ' . gmdate( 'D, d M Y H:i:s \G\M\T', time() + self::$cache_control_max_age ) );
			}
		}

		/**
		 * Checks to see if the current WordPress version has REST API support.
		 *
		 * @return bool True if supported, false otherwise.
		 */
		public static function can_use_rest_api() {
			global $wp_version;
			return version_compare( $wp_version, self::MIN_WP_REST_API_VERSION, '>=' );
		}

		/**
		 * Checks if use_rest_api is on and the WordPress version supports it.
		 *
		 * @return bool
		 */
		public static function use_rest_api() {
			return ( self::USE_REST_API && self::can_use_rest_api() );
		}

		/**
		 * Check for allowed crud action.
		 *
		 * @param string $action The CRUD action to check.
		 * @return bool True if $action is one of insert|update|delete|delete_key. False otherwise.
		 */
		public static function is_valid_crud_action( $action ) {
			return in_array( $action, array( 'insert', 'update', 'delete', 'delete_key' ), true );
		}


		/** Plupload Helpers ******************************************************/

		/**
		 * Convert human-readable size to bytes.
		 *
		 * @param string $size Human-readable size (e.g., '1K', '2M', '3G').
		 * @return int Size in bytes.
		 */
		private static function convert_hr_to_bytes( $size ) {
			$size  = strtolower( $size );
			$bytes = (int) $size;

			if ( strpos( $size, 'k' ) !== false ) {
				$bytes = intval( $size ) * 1024;
			} elseif ( strpos( $size, 'm' ) !== false ) {
				$bytes = intval( $size ) * 1024 * 1024;
			} elseif ( strpos( $size, 'g' ) !== false ) {
				$bytes = intval( $size ) * 1024 * 1024 * 1024;
			}

			return $bytes;
		}

		/**
		 * Check if the current WordPress version is too old for liveblog.
		 *
		 * @return bool Whether the WordPress version is too old.
		 */
		private static function is_wp_too_old() {
			global $wp_version;
			// If WordPress is loaded in a function the version variables aren't globalized.
			// See: http://core.trac.wordpress.org/ticket/17749#comment:40.
			if ( ! isset( $wp_version ) || ! $wp_version ) {
				return false;
			}
			return version_compare( $wp_version, self::MIN_WP_VERSION, '<' );
		}

		/**
		 * Returns refresh interval after filters have been run.
		 *
		 * @return int
		 */
		public static function get_refresh_interval() {
			$refresh_interval = WP_DEBUG ? self::DEBUG_REFRESH_INTERVAL : self::REFRESH_INTERVAL;
			$refresh_interval = apply_filters( 'liveblog_refresh_interval', $refresh_interval );
			$refresh_interval = apply_filters( 'liveblog_post_' . self::$post_id . '_refresh_interval', $refresh_interval );
			return $refresh_interval;
		}

		/**
		 * Generates metadata for a single liveblog.
		 *
		 * @param array   $metadata Metadata.
		 * @param WP_Post $post     Current Post.
		 * @return array Updated Meta.
		 */
		public static function get_liveblog_metadata( $metadata, $post ) {

			// If we are not viewing a liveblog post then exit the filter.
			if ( self::is_liveblog_post( $post->ID ) === false ) {
				return $metadata;
			}

			// Do not expose entry bodies for a password-protected post until the password
			// has been supplied. WordPress renders the password form (not the content) to
			// such visitors, so the JSON-LD/AMP metadata must not become a side channel that
			// discloses the protected entries.
			if ( post_password_required( $post ) ) {
				return $metadata;
			}

			$request = self::get_request_data();

			// Schema should list the latest updates, and AMP pages newest first too.
			$entries = self::get_entries_paged( $request->page, $request->last, false, 'desc' );

			$blog_updates = array();

			if ( ! isset( $entries['entries'] ) || ! is_array( $entries['entries'] ) ) {
				return $metadata;
			}

			foreach ( $entries['entries'] as $entry ) {
				// Process content for schema output.
				$content = $entry->content;

				// Strip /key command (plain and span versions) from content.
				$content = preg_replace( '/<span[^>]*class="[^"]*type-key[^"]*"[^>]*>[^<]*<\/span>\s*/i', '', $content );
				$content = preg_replace( '/(^|[>\s])\/key\s*/i', '$1', $content );

				// Replace HTML tags with spaces to preserve word boundaries, then strip.
				$article_body = preg_replace( '/<[^>]+>/', ' ', $content );
				$article_body = html_entity_decode( $article_body, ENT_QUOTES, 'UTF-8' );
				$article_body = preg_replace( '/\s+/', ' ', $article_body ); // Collapse multiple spaces.
				$article_body = trim( $article_body );

				// Skip entries with no meaningful content.
				if ( empty( $article_body ) ) {
					continue;
				}

				// Generate headline from cleaned content.
				$headline = wp_trim_words( $article_body, 10, '…' );

				$blog_item = array(
					'@type'            => 'BlogPosting',
					'headline'         => $headline,
					'url'              => $entry->share_link,
					'mainEntityOfPage' => $entry->share_link,
					'datePublished'    => gmdate( 'c', $entry->entry_time ),
					'dateModified'     => gmdate( 'c', $entry->timestamp ),
					'articleBody'      => $article_body,
				);

				// Add authors if available.
				// Google recommends listing all authors separately.
				if ( ! empty( $entry->authors ) ) {
					$authors = array();
					foreach ( $entry->authors as $author ) {
						if ( ! empty( $author['name'] ) ) {
							$author_data = array(
								'@type' => 'Person',
								'name'  => $author['name'],
							);
							// Add author URL if available for better disambiguation.
							if ( ! empty( $author['link'] ) ) {
								$author_data['url'] = $author['link'];
							}
							$authors[] = $author_data;
						}
					}
					// Use single object for one author, array for multiple.
					if ( count( $authors ) === 1 ) {
						$blog_item['author'] = $authors[0];
					} elseif ( count( $authors ) > 1 ) {
						$blog_item['author'] = $authors;
					}
				}

				if ( isset( $metadata['publisher'] ) ) {
					$blog_item['publisher'] = $metadata['publisher'];
				}

				$blog_updates[] = json_decode( wp_json_encode( $blog_item ) );
			}

			$metadata['@context'] = 'https://schema.org';
			$metadata['@type']    = 'LiveBlogPosting';
			$metadata['headline'] = get_the_title( $post );
			$metadata['url']      = get_permalink( $post );
			// Unpublished posts (drafts, pending, auto-drafts) store a `0000-00-00 00:00:00`
			// GMT date, for which get_post_datetime() returns false. Guard against calling
			// format() on false to avoid a fatal when such a post is previewed.
			$published_datetime = get_post_datetime( $post, 'date', 'gmt' );
			if ( false !== $published_datetime ) {
				$metadata['datePublished'] = $published_datetime->format( 'c' );

				// Add coverage times for LiveBlogPosting (helps with Google's "LIVE" badge).
				$metadata['coverageStartTime'] = $metadata['datePublished'];
			}

			$modified_datetime = get_post_datetime( $post, 'modified', 'gmt' );
			if ( false !== $modified_datetime ) {
				$metadata['dateModified'] = $modified_datetime->format( 'c' );

				// Add coverageEndTime only if the liveblog is archived.
				if ( 'archive' === self::get_liveblog_state( $post->ID ) ) {
					$metadata['coverageEndTime'] = $metadata['dateModified'];
				}
			}

			$metadata['liveBlogUpdate'] = $blog_updates;

			/**
			 * Filters the Liveblog metadata.
			 *
			 * Allows plugins and themes to adapt the metadata printed by the
			 * liveblog into the head, describing the liveblog and it's entries.
			 *
			 * @since 1.9
			 *
			 * @param array $metadata An array of metadata.
			 */
			$metadata = apply_filters( 'liveblog_metadata', $metadata, $post );

			return $metadata;
		}

		/**
		 * Print liveblog metadata as JSON-LD script.
		 *
		 * @return void
		 */
		public static function print_liveblog_metadata() {

			// Bail if we are not viewing a liveblog.
			if ( self::is_liveblog_post( get_the_ID() ) === false ) {
				return;
			}

			$metadata = self::get_liveblog_metadata( array(), get_post() );
			if ( empty( $metadata ) ) {
				return;
			}

			// Entry content is html_entity_decoded inside `get_liveblog_metadata()`, so a
			// user-supplied `&lt;/script&gt;` in an entry becomes a literal `</script>` in the
			// encoded payload. PHP's default slash escaping saves us from breakout today, but
			// JSON_HEX_TAG explicitly escapes `<` and `>` so the JSON-LD block is safe by
			// construction regardless of future json_encode default changes.
			?>
			<script type="application/ld+json"><?php echo wp_json_encode( $metadata, JSON_HEX_TAG ); ?></script>
			<?php
		}

		/**
		 * Get Page and Last known entry from the request.
		 *
		 * @return object Request Data.
		 */
		public static function get_request_data() {
			return (object) array(
				'page' => get_query_var( 'liveblog_page', 1 ),
				'last' => get_query_var( 'liveblog_last', false ),
				'id'   => get_query_var( 'liveblog_id', false ),
			);
		}
	}
	WPCOM_Liveblog::load();

	/** Plupload Helpers */
	if ( ! function_exists( 'wp_convert_hr_to_bytes' ) ) {
		require_once ABSPATH . 'wp-includes/load.php';
	}

	if ( ! function_exists( 'size_format' ) ) {
		require_once ABSPATH . 'wp-includes/functions.php';
	}

	if ( ! function_exists( 'wp_max_upload_size' ) ) {
		require_once ABSPATH . 'wp-includes/media.php';
	}
endif;
