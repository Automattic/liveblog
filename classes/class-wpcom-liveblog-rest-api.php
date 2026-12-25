<?php
/**
 * REST API endpoints for Liveblog.
 *
 * @package Liveblog
 */

/**
 * Class WPCOM_Liveblog_Rest_Api
 *
 * This class integrates with the REST API framework added in WordPress 4.4
 * It registers endpoints matching the legacy functionality in the WPCOM_Liveblog ajax methods.
 */
class WPCOM_Liveblog_Rest_Api {

	/**
	 * API version.
	 *
	 * @var string
	 */
	private static $api_version;

	/**
	 * API namespace.
	 *
	 * @var string
	 */
	private static $api_namespace;

	/**
	 * Endpoint base URL.
	 *
	 * @var string
	 */
	public static $endpoint_base;

	/**
	 * Load everything the class needs.
	 *
	 * @return void
	 */
	public static function load() {

		self::$endpoint_base = self::build_endpoint_base();

		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Build the REST API endpoint base URL.
	 *
	 * @return string The endpoint base URL.
	 */
	public static function build_endpoint_base() {

		/**
		 * Filters whether to use the static cache for the REST API endpoint base URL.
		 *
		 * By default, the endpoint base URL is cached in a static variable for performance.
		 * This can cause issues on multi-domain sites where the endpoint URL needs to vary
		 * based on the current request context.
		 *
		 * Return false to disable the static cache and rebuild the endpoint base on each call.
		 *
		 * @since 1.10.0
		 *
		 * @param bool $cache_enabled Whether to enable static caching. Default true.
		 */
		if ( ! empty( self::$endpoint_base ) && apply_filters( 'liveblog_cache_endpoint_base', true ) ) {

			// @codeCoverageIgnoreStart
			return self::$endpoint_base;
			// @codeCoverageIgnoreEnd
		}

		self::$api_version   = '1';
		self::$api_namespace = 'liveblog/v' . self::$api_version;

		if ( get_option( 'permalink_structure' ) ) {
			// Pretty permalinks enabled.
			$base = '/' . rest_get_url_prefix() . '/' . self::$api_namespace . '/';
		} else {
			// Pretty permalinks not enabled.
			$base = '/?rest_route=/' . self::$api_namespace . '/';
		}

		return home_url( $base );
	}

	/**
	 * Register all of our endpoints.
	 * Any validation, sanitization, and permission checks can be done here using callbacks.
	 *
	 * Public read endpoints share the `can_read_liveblog` permission callback so that
	 * liveblog entries are not returned for posts the current request cannot otherwise
	 * read. Any new public read route should use the same callback.
	 *
	 * @return void
	 */
	public static function register_routes() {
		/*
		 * Get all entries for a post in between two timestamps.
		 *
		 * /<post_id>/entries/<start_time>/<end_time>
		 */
		register_rest_route(
			self::$api_namespace,
			'/(?P<post_id>\d+)/entries/(?P<start_time>\d+)/(?P<end_time>\d+)([/]*)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_entries' ),
				'args'                => array(
					'post_id'    => array(
						'required' => true,
					),
					'start_time' => array(
						'required' => true,
					),
					'end_time'   => array(
						'required' => true,
					),
				),
				'permission_callback' => array( __CLASS__, 'can_read_liveblog' ),
			)
		);

		/*
		 * Perform a specific CRUD action on an entry
		 * Allowed actions are 'insert', 'update', 'delete', 'delete_key'
		 *
		 * /<post_id>/crud
		 *
		 */
		register_rest_route(
			self::$api_namespace,
			'/(?P<post_id>\d+)/crud([/]*)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'crud_entry' ),
				'permission_callback' => array( __CLASS__, 'can_edit_liveblog_entries' ),
				'args'                => array(
					'crud_action' => array(
						'required'          => true,
						'validate_callback' => array( __CLASS__, 'validate_crud_action' ),
					),
					'post_id'     => array(
						'required'          => false,
						'sanitize_callback' => array( __CLASS__, 'sanitize_numeric' ),
					),
					'content'     => array(
						'required' => false,
					),
					'entry_id'    => array(
						'required'          => false,
						'sanitize_callback' => array( __CLASS__, 'sanitize_numeric' ),
					),
				),
			)
		);

		/*
		 * Get entries for a post for lazyloading on the page
		 *
		 * /<post_id>/lazyload/<max_time>/<min_time>
		 *
		 */
		register_rest_route(
			self::$api_namespace,
			'/(?P<post_id>\d+)/lazyload/(?P<max_time>\d+)/(?P<min_time>\d+)([/]*)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_lazyload_entries' ),
				'args'                => array(
					'post_id'  => array(
						'required' => true,
					),
					'max_time' => array(
						'required' => true,
					),
					'min_time' => array(
						'required' => true,
					),
				),
				'permission_callback' => array( __CLASS__, 'can_read_liveblog' ),
			)
		);

		/*
		 * Get a single entry for a post by entry ID
		 *
		 * /<post_id>/entry/<entry_id>
		 *
		 */
		register_rest_route(
			self::$api_namespace,
			'/(?P<post_id>\d+)/entry/(?P<entry_id>\d+)([/]*)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_single_entry' ),
				'args'                => array(
					'post_id'  => array(
						'required' => true,
					),
					'entry_id' => array(
						'required' => true,
					),
				),
				'permission_callback' => array( __CLASS__, 'can_read_liveblog' ),
			)
		);

		/*
		 * Take entry content and return it with pretty formatting
		 *
		 * /<post_id>/preview
		 *
		 */
		register_rest_route(
			self::$api_namespace,
			'/(?P<post_id>\d+)/preview([/]*)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'format_preview_entry' ),
				'permission_callback' => array( __CLASS__, 'can_edit_liveblog_entries' ),
				'args'                => array(
					'entry_content' => array(
						'required' => true,
					),
				),
			)
		);

		/*
		 * Get a list of authors matching a search term.
		 * Used to autocomplete @ mentions.
		 *
		 * The route is post-scoped so the permission check can require
		 * `edit_post` on the target post rather than relying on a global
		 * capability such as `publish_posts`. Pre-1.12.0 callers using the
		 * legacy `/authors/<term>` shape are no longer accepted; the post
		 * id is now mandatory.
		 *
		 * /<post_id>/authors/<term>
		 */
		register_rest_route(
			self::$api_namespace,
			'/(?P<post_id>\d+)/authors([/]*)(?P<term>.*)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_authors' ),
				'permission_callback' => array( __CLASS__, 'can_edit_liveblog_entries' ),
				'args'                => array(
					'post_id' => array(
						'required' => true,
					),
					'term'    => array(
						'required' => false,
					),
				),
			)
		);

		/*
		 * Get a list of hashtags matching a search term.
		 * Used to autocomplete previously used #hashtags.
		 *
		 * Post-scoped for the same reason as the authors route. Only registered
		 * when the hashtags feature is on, since its taxonomy doesn't exist
		 * otherwise.
		 *
		 * /<post_id>/hashtags/<term>
		 */
		if ( in_array( 'hashtags', WPCOM_Liveblog_Entry_Extend::get_enabled_features(), true ) ) {
			register_rest_route(
				self::$api_namespace,
				'/(?P<post_id>\d+)/hashtags([/]*)(?P<term>.*)',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_hashtag_terms' ),
					'permission_callback' => array( __CLASS__, 'can_edit_liveblog_entries' ),
					'args'                => array(
						'post_id' => array(
							'required' => true,
						),
						'term'    => array(
							'required' => false,
						),
					),
				)
			);
		}

		/*
		 * Save and retrieve Liveblog post state and meta-data
		 *
		 * /<post_id>/post_state
		 *
		 */
		register_rest_route(
			self::$api_namespace,
			'/(?P<post_id>\d+)/post_state([/]*)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'update_post_state' ),
				'permission_callback' => array( __CLASS__, 'can_edit_liveblog_entries' ),
				'args'                => array(
					'post_id'         => array(
						'required' => true,
					),
					'state'           => array(
						'required' => true,
					),
					'template_name'   => array(
						'required' => true,
					),
					'template_format' => array(
						'required' => true,
					),
					'limit'           => array(
						'required' => true,
					),
				),
			)
		);

		/*
		 * Get entries for a post in paged format
		 *
		 * /<post_id>/get-entries/<page>/<last_known_entry>
		 *
		 */
		register_rest_route(
			self::$api_namespace,
			'/(?P<post_id>\d+)/get-entries/(?P<page>\d+)/(?P<last_known_entry>[^\/]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_entries_paged' ),
				'args'                => array(
					'post_id'          => array(
						'required' => true,
					),
					'page'             => array(
						'required' => true,
					),
					'last_known_entry' => array(
						'required' => true,
					),
				),
				'permission_callback' => array( __CLASS__, 'can_read_liveblog' ),
			)
		);

		/*
		 * Get key events
		 *
		 * /<post_id>/get-key-events
		 *
		 */
		register_rest_route(
			self::$api_namespace,
			'/(?P<post_id>\d+)/get-key-events/(?P<last_known_entry>[^\/]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_key_events' ),
				'args'                => array(
					'last_known_entry' => array(
						'required' => true,
					),
				),
				'permission_callback' => array( __CLASS__, 'can_read_liveblog' ),
			)
		);

		/*
		 * Returns page and its entries which contains key entry
		 *
		 * /<post_id>/jump-to-key-event/<id>/<last_known_entry>
		 *
		 */
		register_rest_route(
			self::$api_namespace,
			'/(?P<post_id>\d+)/jump-to-key-event/(?P<id>\d+)/(?P<last_known_entry>[^\/]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'jump_to_key_event' ),
				'args'                => array(
					'post_id'          => array(
						'required' => true,
					),
					'id'               => array(
						'required' => true,
					),
					'last_known_entry' => array(
						'required' => true,
					),
				),
				'permission_callback' => array( __CLASS__, 'can_read_liveblog' ),
			)
		);
	}

	/**
	 * Permission callback for public liveblog read endpoints.
	 *
	 * Liveblog entries inherit their access rules from the parent post. To avoid leaking
	 * entries that belong to draft, private, scheduled, trashed, or otherwise non-public
	 * posts, this callback requires:
	 *
	 * - The referenced post to exist.
	 * - Liveblog to be enabled (or archived) on the post.
	 * - The post to be published, or the current user to have the `read_post` capability
	 *   for it.
	 * - The post password requirement to be satisfied for the current request, so that
	 *   password-protected published posts do not leak their entries.
	 *
	 * All failure paths return a 404 so the endpoint cannot be used as an oracle for
	 * post existence or status.
	 *
	 * @since 1.11.1
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return true|WP_Error True when the request is permitted, otherwise a 404 error.
	 */
	public static function can_read_liveblog( WP_REST_Request $request ) {
		// Flag the REST API context before calling is_liveblog_post(). Without this,
		// WPCOM_Liveblog::get_liveblog_state() short-circuits to false because none
		// of is_singular(), is_admin() or $is_rest_api_call is truthy yet at
		// permission-callback time (set_liveblog_vars() only runs inside the route
		// callback, after the permission check has already passed).
		WPCOM_Liveblog::$is_rest_api_call = true;

		$post_id = self::get_authorised_post_id( $request );
		$post    = $post_id > 0 ? get_post( $post_id ) : null;

		// The post-status gate is necessary but not sufficient: a password-protected post
		// keeps post_status = 'publish', and `read_post` resolves to the bare `read`
		// capability for published posts, so both anonymous and logged-in callers would
		// otherwise bypass the password boundary. Require the password to be satisfied for
		// the current request as well, mirroring core's front-end content gating via
		// post_password_required() (which also honours the `post_password_required` filter).
		$status_allowed = (
			$post instanceof WP_Post
			&& ( 'publish' === $post->post_status || current_user_can( 'read_post', $post_id ) )
		);

		$allowed = (
			$post instanceof WP_Post
			&& WPCOM_Liveblog::is_liveblog_post( $post_id )
			&& $status_allowed
			&& ! post_password_required( $post )
		);

		/**
		 * Filters whether the current request may read liveblog entries for a given post.
		 *
		 * Default behaviour requires that the post exists, has liveblog enabled, and is
		 * either published or readable by the current user. Filter to loosen or tighten.
		 *
		 * @since 1.11.1
		 *
		 * @param bool            $allowed Whether the request is allowed.
		 * @param int             $post_id The post ID being queried (0 when not supplied).
		 * @param WP_REST_Request $request The current REST request.
		 */
		$allowed = (bool) apply_filters( 'liveblog_rest_read_permission', $allowed, $post_id, $request );

		if ( $allowed ) {
			return true;
		}

		return new WP_Error(
			'rest_liveblog_not_found',
			__( 'Liveblog not found.', 'liveblog' ),
			array( 'status' => 404 )
		);
	}

	/**
	 * Permission callback for liveblog write routes scoped to a specific post.
	 *
	 * Enforces a post-scoped capability check so that users holding only a global
	 * capability such as `publish_posts` cannot modify another user's liveblog.
	 * The caller must have `edit_post` on the target post identified by the URL
	 * path parameter (JSON body values are deliberately ignored here so the body
	 * cannot override the route's target post).
	 *
	 * @since 1.12.0
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return true|WP_Error True when the request is permitted, otherwise a 403 error.
	 */
	public static function can_edit_liveblog_entries( WP_REST_Request $request ) {
		$post_id = self::get_authorised_post_id( $request );
		$post    = $post_id > 0 ? get_post( $post_id ) : null;

		$allowed = ( $post instanceof WP_Post && current_user_can( 'edit_post', $post_id ) );

		/** This filter is documented in liveblog.php */
		$allowed = (bool) apply_filters( 'liveblog_current_user_can_edit_liveblog', $allowed );

		if ( $allowed ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to edit this liveblog.', 'liveblog' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Get the authorised target post ID for a request from the URL path.
	 *
	 * Read and write routes are scoped to the post in the route URL, and their
	 * permission callbacks ({@see can_read_liveblog()} and
	 * {@see can_edit_liveblog_entries()}) authorise against that same value.
	 * Handlers must therefore read the post ID from the URL path parameters and
	 * never from get_param(): WP_REST_Request::get_param() resolves JSON body,
	 * POST body, and query-string parameters ahead of URL path parameters, so a
	 * body or query `post_id` could otherwise re-target the request at a post the
	 * caller is not authorised for (CWE-639). The value is cast to an integer so
	 * the entries cache key always matches the post that was authorised.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return int The post ID from the URL path, or 0 when absent.
	 */
	private static function get_authorised_post_id( WP_REST_Request $request ) {
		$url_params = $request->get_url_params();
		return isset( $url_params['post_id'] ) ? absint( $url_params['post_id'] ) : 0;
	}

	/**
	 * Get all entries for a post in between two timestamps.
	 *
	 * @param WP_REST_Request $request A REST request object.
	 *
	 * @return array An array of entries.
	 */
	public static function get_entries( WP_REST_Request $request ) {

		// Get required parameters from the request.
		$post_id         = self::get_authorised_post_id( $request );
		$start_timestamp = $request->get_param( 'start_time' );
		$end_timestamp   = $request->get_param( 'end_time' );

		self::set_liveblog_vars( $post_id );

		// Get liveblog entries within the start and end boundaries.
		$entries = WPCOM_Liveblog::get_entries_by_time( $start_timestamp, $end_timestamp );

		// Possibly do not cache the response.
		WPCOM_Liveblog::prevent_caching_if_needed();

		return $entries;
	}

	/**
	 * Perform a specific CRUD action on an entry.
	 * Allowed actions are 'insert', 'update', 'delete', 'delete_key'.
	 *
	 * @param WP_REST_Request $request A REST request object.
	 *
	 * @return mixed The result of the CRUD operation.
	 */
	public static function crud_entry( WP_REST_Request $request ) {

		// Get the required parameters from the request.
		$crud_action = $request->get_param( 'crud_action' );
		$json        = $request->get_json_params();

		// The URL path post_id is authoritative for the target post; the permission
		// callback uses the same source. JSON body `post_id` is ignored so a caller
		// cannot target a different post than the one authorised by the route.
		$post_id = self::get_authorised_post_id( $request );

		$args = array(
			'post_id'         => $post_id,
			'content'         => self::coerce_content_to_string( self::get_json_param( 'content', $json ) ),
			'entry_id'        => self::get_json_param( 'entry_id', $json ),
			'author_id'       => self::get_json_param( 'author_id', $json ),
			'contributor_ids' => self::get_json_param( 'contributor_ids', $json ),
		);

		self::set_liveblog_vars( $args['post_id'] );

		// Attempt to perform the requested action.
		$entry = WPCOM_Liveblog::do_crud_entry( $crud_action, $args );

		// Possibly do not cache the response.
		WPCOM_Liveblog::prevent_caching_if_needed();

		return $entry;
	}

	/**
	 * Get entries for a post for lazyloading on the page.
	 *
	 * @param WP_REST_Request $request A REST request object.
	 *
	 * @return array An array of entries.
	 */
	public static function get_lazyload_entries( WP_REST_Request $request ) {

		// Get required parameters from the request.
		$post_id       = self::get_authorised_post_id( $request );
		$max_timestamp = $request->get_param( 'max_time' );
		$min_timestamp = $request->get_param( 'min_time' );

		self::set_liveblog_vars( $post_id );

		// Get liveblog entries to be lazyloaded.
		$entries = WPCOM_Liveblog::get_lazyload_entries( $max_timestamp, $min_timestamp );

		// Possibly do not cache the response.
		WPCOM_Liveblog::prevent_caching_if_needed();

		return $entries;
	}

	/**
	 * Get a single entry for a post by entry ID.
	 *
	 * @param WP_REST_Request $request A REST request object.
	 *
	 * @return array An array containing the entry if found.
	 */
	public static function get_single_entry( WP_REST_Request $request ) {

		// Get required parameters from the request.
		$post_id  = self::get_authorised_post_id( $request );
		$entry_id = $request->get_param( 'entry_id' );

		self::set_liveblog_vars( $post_id );

		// Get liveblog entry.
		$entries = WPCOM_Liveblog::get_single_entry( $entry_id );

		// Possibly do not cache the response.
		WPCOM_Liveblog::prevent_caching_if_needed();

		return $entries;
	}

	/**
	 * Take entry content and return it with pretty formatting.
	 *
	 * @param WP_REST_Request $request A REST request object.
	 *
	 * @return array The entry content wrapped in HTML elements.
	 */
	public static function format_preview_entry( WP_REST_Request $request ) {

		// The URL path post_id is authoritative; read it from the same source as the
		// permission callback so a body/query value cannot change the post context.
		$post_id       = self::get_authorised_post_id( $request );
		$json          = $request->get_json_params();
		$entry_content = self::coerce_content_to_string( self::get_json_param( 'entry_content', $json ) );

		self::set_liveblog_vars( $post_id );

		// Get entry preview.
		$preview = WPCOM_Liveblog::format_preview_entry( $entry_content );

		// Possibly do not cache the response.
		WPCOM_Liveblog::prevent_caching_if_needed();

		return $preview;
	}

	/**
	 * Get a list of authors matching a search term.
	 *
	 * @param WP_REST_Request $request A REST request object.
	 *
	 * @return array An array of authors on the site.
	 */
	public static function get_authors( WP_REST_Request $request ) {

		// Get required parameters from the request.
		$term = $request->get_param( 'term' );

		// Get a list of authors.
		$liveblog_authors = new WPCOM_Liveblog_Entry_Extend_Feature_Authors();
		$authors          = $liveblog_authors->get_authors( $term );

		return $authors;
	}

	/**
	 * Get a list of hashtags matching a search term.
	 *
	 * @param WP_REST_Request $request A REST request object.
	 *
	 * @return array An array of matching hashtags.
	 */
	public static function get_hashtag_terms( WP_REST_Request $request ) {

		// Get required parameters from the request.
		$term = $request->get_param( 'term' );

		// Get a list of hashtags.
		$liveblog_hashtags = new WPCOM_Liveblog_Entry_Extend_Feature_Hashtags();
		$hashtags          = $liveblog_hashtags->get_hashtag_terms( $term );

		return $hashtags;
	}

	/**
	 * Set the Liveblog state of a post.
	 *
	 * @param WP_REST_Request $request A REST request object.
	 *
	 * @return string The metabox markup to be displayed.
	 */
	public static function update_post_state( WP_REST_Request $request ) {

		// The URL path post_id is authoritative for the target post; the permission
		// callback authorises against the same source. Reading it from get_param()
		// would let a JSON body or query `post_id` re-target the state change at a
		// post the caller is not authorised to edit (CWE-639).
		$post_id = self::get_authorised_post_id( $request );
		$state   = $request->get_param( 'state' );

		// Additional request variables used in the liveblog_admin_settings_update action.
		$request_vars = array(
			'state'                        => $state,
			'liveblog-key-template-name'   => $request->get_param( 'template_name' ),
			'liveblog-key-template-format' => $request->get_param( 'template_format' ),
			'liveblog-key-limit'           => $request->get_param( 'limit' ),
			'liveblog-entry-order'         => $request->get_param( 'entry_order' ),
		);

		self::set_liveblog_vars( $post_id );

		// Save post state.
		$meta_box = WPCOM_Liveblog::admin_set_liveblog_state_for_post( $post_id, $state, $request_vars );

		// Possibly do not cache the response.
		WPCOM_Liveblog::prevent_caching_if_needed();

		return $meta_box;
	}

	/**
	 * Get entries for a post in paged format.
	 *
	 * @param WP_REST_Request $request A REST request object.
	 *
	 * @return array An array of entries.
	 */
	public static function get_entries_paged( WP_REST_Request $request ) {

		// Get required parameters from the request.
		$post_id          = self::get_authorised_post_id( $request );
		$page             = $request->get_param( 'page' );
		$last_known_entry = $request->get_param( 'last_known_entry' );

		self::set_liveblog_vars( $post_id );

		$entries = WPCOM_Liveblog::get_entries_paged( $page, $last_known_entry );

		// Possibly do not cache the response.
		WPCOM_Liveblog::prevent_caching_if_needed();

		return $entries;
	}


	/**
	 * Get key events.
	 *
	 * @param WP_REST_Request $request A REST request object.
	 *
	 * @return array An array of key events.
	 */
	public static function get_key_events( WP_REST_Request $request ) {

		// Get required parameters from the request.
		$post_id = self::get_authorised_post_id( $request );

		self::set_liveblog_vars( $post_id );

		$key_events = WPCOM_Liveblog_Entry_Key_Events::all();
		$key_events = WPCOM_Liveblog::entries_for_json( $key_events );

		// Possibly do not cache the response.
		WPCOM_Liveblog::prevent_caching_if_needed();

		return $key_events;
	}

	/**
	 * Jump to page for key event.
	 *
	 * @param WP_REST_Request $request A REST request object.
	 *
	 * @return array An array of entries.
	 */
	public static function jump_to_key_event( WP_REST_Request $request ) {

		// Get required parameters from the request.
		$post_id          = self::get_authorised_post_id( $request );
		$id               = $request->get_param( 'id' );
		$last_known_entry = $request->get_param( 'last_known_entry' );

		self::set_liveblog_vars( $post_id );

		$entries = WPCOM_Liveblog::get_entries_paged( false, $last_known_entry, $id );

		// Possibly do not cache the response.
		WPCOM_Liveblog::prevent_caching_if_needed();

		return $entries;
	}

	/**
	 * Set a few static variables in the WPCOM_Liveblog class needed for some callbacks to work.
	 *
	 * @param int $post_id The post ID for the current request.
	 * @return void
	 */
	private static function set_liveblog_vars( $post_id ) {
		WPCOM_Liveblog::$is_rest_api_call = true;
		WPCOM_Liveblog::$post_id          = absint( $post_id );
	}

	/**
	 * Validation callback to check for allowed crud action.
	 *
	 * @param string          $param   The parameter value.
	 * @param WP_REST_Request $request The REST request.
	 * @param string          $key     The parameter key.
	 * @return bool True if $param is one of insert|update|delete|delete_key.
	 */
	public static function validate_crud_action( $param, $request, $key ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by REST API validate_callback signature.
		return WPCOM_Liveblog::is_valid_crud_action( $param );
	}

	/**
	 * Sanitization callback to ensure an integer value.
	 *
	 * @param mixed           $param   The parameter value.
	 * @param WP_REST_Request $request The REST request.
	 * @param string          $key     The parameter key.
	 * @return int The param as an integer. 0 if $param is not numeric.
	 */
	public static function sanitize_numeric( $param, $request, $key ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by REST API sanitize_callback signature.
		return ( ! empty( $param ) && is_numeric( $param ) ? intval( $param ) : 0 );
	}

	/**
	 * Get parameter from JSON.
	 *
	 * Returns the value as supplied by the client. Per-field sanitisation is
	 * applied downstream (`wp_filter_post_kses` for content, `absint` for the
	 * contributor IDs), and that is the right place for it. Decoding HTML
	 * entities here would silently undo any encoding the client applied,
	 * weaken defence in depth, and trigger PHP 8.1+ deprecation warnings when
	 * the value is non-string (e.g. integer contributor IDs).
	 *
	 * @param string $param The parameter name.
	 * @param array  $json  The JSON data.
	 * @return mixed The parameter value or false if not found.
	 */
	public static function get_json_param( $param, $json ) {
		if ( isset( $json[ $param ] ) ) {
			return $json[ $param ];
		}
		return false;
	}

	/**
	 * Coerce a free-form entry content value from the JSON body to a string.
	 *
	 * The `content` and `entry_content` parameters are read straight from the
	 * decoded JSON body, which can supply an array or object. Such a value would
	 * otherwise flow unchanged into `wp_filter_post_kses()` and raise a TypeError
	 * (HTTP 500) on PHP 8. Casting non-scalars to an empty string mirrors the
	 * coercion the legacy admin-ajax path performs via `sanitize_text_field()`,
	 * so both entry points behave the same. A missing value (`get_json_param()`
	 * returns false) likewise becomes an empty string.
	 *
	 * @param mixed $content The raw content value from the JSON body.
	 * @return string The content as a string.
	 */
	private static function coerce_content_to_string( $content ) {
		return is_scalar( $content ) ? (string) $content : '';
	}
}
