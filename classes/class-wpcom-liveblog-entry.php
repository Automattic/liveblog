<?php
/**
 * Represents a liveblog entry.
 *
 * @package Liveblog
 */

/**
 * Represents a liveblog entry.
 */
class WPCOM_Liveblog_Entry {

	/**
	 * Default avatar size.
	 *
	 * @var int
	 */
	const DEFAULT_AVATAR_SIZE = 30;

	/**
	 * Meta key for storing the ID of the entry this one replaces.
	 *
	 * @var string
	 */
	const REPLACES_META_KEY = 'liveblog_replaces';

	/**
	 * Meta key for storing contributor IDs.
	 *
	 * @var string
	 */
	const CONTRIBUTORS_META_KEY = 'liveblog_contributors';

	/**
	 * Meta key for hiding authors on an entry.
	 *
	 * @var string
	 */
	const HIDE_AUTHORS_KEY = 'liveblog_hide_authors';

	/**
	 * The comment object.
	 *
	 * @var WP_Comment
	 */
	private $comment;

	/**
	 * The ID of the entry this one replaces, or an empty string if it replaces none.
	 *
	 * @var string|int
	 */
	public $replaces;

	/**
	 * The entry type (new, update, delete).
	 *
	 * @var string
	 */
	private $type = 'new';

	/**
	 * Allowed HTML tags for entry content.
	 *
	 * @var array
	 */
	private static $allowed_tags_for_entry;

	/**
	 * Define the Lookup array for any shortcodes that should be stripped and replaced
	 * upon new entry being posted or existing entry being updated.
	 *
	 * @var array|mixed|void
	 */
	public static $restricted_shortcodes = array(
		'liveblog_key_events' => '',
	);

	/**
	 * Constructor.
	 *
	 * @param WP_Comment $comment The comment object.
	 */
	public function __construct( $comment ) {
		$this->comment  = $comment;
		$this->replaces = get_comment_meta( $comment->comment_ID, self::REPLACES_META_KEY, true );
		if ( $this->replaces && $this->get_content() ) {
			$this->type = 'update';
		}
		if ( $this->replaces && ! $this->get_content() ) {
			$this->type = 'delete';
		}
	}

	/**
	 * Generate allowed HTML tags for entry content.
	 *
	 * @return void
	 */
	public static function generate_allowed_tags_for_entry() {
		// Use HTML tags allowed for post as a base.
		self::$allowed_tags_for_entry = wp_kses_allowed_html( 'post' );

		// Expand with additional tags that we want to allow.
		$additional_tags           = array();
		$additional_tags['iframe'] = array(
			'src'             => array(),
			'height'          => array(),
			'width'           => array(),
			'frameborder'     => array(),
			'allowfullscreen' => array(),
		);
		$additional_tags['source'] = array(
			'src'  => array(),
			'type' => array(),
		);

		self::$allowed_tags_for_entry = array_merge(
			$additional_tags,
			self::$allowed_tags_for_entry
		);
	}

	/**
	 * Create an entry from a comment.
	 *
	 * @param WP_Comment $comment The comment object.
	 * @return WPCOM_Liveblog_Entry The entry object.
	 */
	public static function from_comment( $comment ) {
		$entry = new WPCOM_Liveblog_Entry( $comment );
		return $entry;
	}

	/**
	 * Get the entry ID.
	 *
	 * @return int The entry ID.
	 */
	public function get_id() {
		return $this->comment->comment_ID;
	}

	/**
	 * Get the post ID.
	 *
	 * @return int The post ID.
	 */
	public function get_post_id() {
		return $this->comment->comment_post_ID;
	}

	/**
	 * Get the entry content.
	 *
	 * @return string The entry content.
	 */
	public function get_content() {
		return $this->comment->comment_content;
	}

	/**
	 * Get the entry type.
	 *
	 * @return string The entry type (new, update, delete).
	 */
	public function get_type() {
		return $this->type;
	}

	/**
	 * Get the GMT timestamp for the comment.
	 *
	 * @return string The timestamp.
	 */
	public function get_timestamp() {
		return mysql2date( 'G', $this->comment->comment_date_gmt );
	}


	/**
	 * Get the comment date in GMT.
	 *
	 * @param string $d          Optional. PHP date format. Default empty, uses date_format option.
	 * @param int    $comment_id Optional. Comment ID. Default 0.
	 * @return string|int The formatted date string, or Unix timestamp if format is 'U' or 'G'.
	 */
	public function get_comment_date_gmt( $d = '', $comment_id = 0 ) {
		$comment = get_comment( $comment_id );

		// The referenced comment can be gone. For example, the original of a deleted entry
		// is removed for good once the comment trash is emptied. Use this entry's own date then.
		if ( ! $comment ) {
			$comment = $this->comment;
		}

		// For Unix timestamp format, use DateTimeImmutable to avoid timezone issues with mysql2date.
		// Fall through to mysql2date if the date is empty or malformed.
		if ( 'U' === $d || 'G' === $d ) {
			$datetime = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $comment->comment_date_gmt, new DateTimeZone( 'UTC' ) );
			if ( false !== $datetime ) {
				return $datetime->getTimestamp();
			}
		}

		if ( '' === $d ) {
			$date = mysql2date( get_option( 'date_format' ), $comment->comment_date_gmt );
		} else {
			$date = mysql2date( $d, $comment->comment_date_gmt );
		}

		return $date;
	}

	/**
	 * Get entry data for JSON output.
	 *
	 * @return object Entry data object.
	 */
	public function for_json() {
		$entry_id    = $this->replaces ? $this->replaces : $this->get_id();
		$css_classes = implode( ' ', get_comment_class( '', $entry_id, $this->comment->comment_post_ID ) );
		$share_link  = get_permalink( $this->get_post_id() ) . '#' . $entry_id;

		$entry = array(
			'id'          => $entry_id,
			'type'        => $this->get_type(),
			'render'      => self::render_content( $this->get_content(), $this->comment ),
			'content'     => apply_filters( 'liveblog_before_edit_entry', $this->get_content() ),
			'css_classes' => $css_classes,
			'timestamp'   => $this->get_timestamp(),
			'authors'     => self::get_authors( $entry_id ),
			'entry_time'  => $this->get_comment_date_gmt( 'U', $entry_id ),
			'share_link'  => $share_link,
		);
		$entry = apply_filters( 'liveblog_entry_for_json', $entry, $this );
		return (object) $entry;
	}

	/**
	 * Get fields for rendering the entry.
	 *
	 * @return array Entry fields for rendering.
	 */
	public function get_fields_for_render() {
		$entry_id     = $this->replaces ? $this->replaces : $this->comment->comment_ID;
		$post_id      = $this->comment->comment_post_ID;
		$avatar_size  = apply_filters( 'liveblog_entry_avatar_size', self::DEFAULT_AVATAR_SIZE );
		$comment_text = get_comment_text( $entry_id );
		$css_classes  = implode( ' ', get_comment_class( '', $entry_id, $post_id ) );
		$hide_authors = self::are_authors_hidden( $entry_id );
		$entry        = array(
			'entry_id'               => $entry_id,
			'post_id'                => $post_id,
			'css_classes'            => $css_classes,
			'content'                => self::render_content( $comment_text, $this->comment ),
			'original_content'       => apply_filters( 'liveblog_before_edit_entry', $comment_text ),
			'avatar_size'            => $avatar_size,
			'avatar_img'             => $hide_authors ? '' : WPCOM_Liveblog::get_avatar( $this->comment->comment_author_email, $avatar_size ),
			'author_link'            => $hide_authors ? '' : get_comment_author_link( $entry_id ),
			'entry_date'             => get_comment_date( get_option( 'date_format' ), $entry_id ),
			'entry_time'             => get_comment_date( get_option( 'time_format' ), $entry_id ),
			'timestamp'              => $this->get_timestamp(),
			'is_liveblog_editable'   => WPCOM_Liveblog::is_liveblog_editable(),
			'allowed_tags_for_entry' => self::$allowed_tags_for_entry,
		);

		return $entry;
	}

	/**
	 * Render entry content.
	 *
	 * @param string          $content The content to render.
	 * @param WP_Comment|bool $comment The comment object or false.
	 * @return string Rendered content.
	 */
	public static function render_content( $content, $comment = false ) {
		// Enforce the restricted list at render time too, so entries stored
		// before the save-time strip was hardened cannot run a restricted
		// shortcode. Short-circuiting the tag through core's parser catches every
		// form do_shortcode() would otherwise execute.
		$block_restricted = static function ( $output, $tag ) {
			$restricted = apply_filters( 'liveblog_entry_restrict_shortcodes', self::$restricted_shortcodes );

			if ( is_array( $restricted ) && array_key_exists( $tag, $restricted ) ) {
				return (string) $restricted[ $tag ];
			}

			return $output;
		};
		add_filter( 'pre_do_shortcode_tag', $block_restricted, 10, 2 );

		if ( apply_filters( 'liveblog_entry_enable_embeds', true ) ) {
			if ( get_option( 'embed_autourls' ) ) {
				$wpcom_liveblog_entry_embed = new WPCOM_Liveblog_Entry_Embed();
				$content                    = $wpcom_liveblog_entry_embed->autoembed( $content, $comment );
			}
			$content = do_shortcode( $content );
		}

		// Filter image attributes based on allowed list.
		$content = self::filter_image_attributes( $content );

		$content = apply_filters( 'comment_text', $content, $comment ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WP filter.

		remove_filter( 'pre_do_shortcode_tag', $block_restricted, 10 );

		return $content;
	}

	/**
	 * Filter image attributes based on an allowed list.
	 *
	 * By default, 'src', 'alt', 'width' and 'height' are preserved on <img> tags,
	 * so sizes set by resizing an image in the editor are honoured.
	 * Developers can change this using the 'liveblog_image_allowed_attributes' filter.
	 *
	 * @param string $content The HTML content to filter.
	 * @return string The filtered HTML content.
	 *
	 * @example
	 * // Allow additional attributes:
	 * add_filter( 'liveblog_image_allowed_attributes', function( $attrs ) {
	 *     return array_merge( $attrs, [ 'class', 'loading', 'data-*' ] );
	 * } );
	 *
	 * @example
	 * // Ignore sizes set in the editor:
	 * add_filter( 'liveblog_image_allowed_attributes', fn() => [ 'src', 'alt' ] );
	 *
	 * @example
	 * // Allow all attributes:
	 * add_filter( 'liveblog_image_allowed_attributes', fn() => [ '*' ] );
	 */
	public static function filter_image_attributes( $content ) {
		$allowed_attributes = apply_filters( 'liveblog_image_allowed_attributes', array( 'src', 'alt', 'width', 'height' ) );

		// If wildcard is present, return content unchanged.
		if ( in_array( '*', $allowed_attributes, true ) ) {
			return $content;
		}

		// Use regex to find and process img tags.
		return preg_replace_callback(
			'/<img\s+([^>]*)>/i',
			function ( $matches ) use ( $allowed_attributes ) {
				$attrs_string = $matches[1];

				// Parse attributes from the img tag.
				$parsed_attrs = array();
				if ( preg_match_all( '/(\w[\w-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|(\S+))/', $attrs_string, $attr_matches, PREG_SET_ORDER ) ) {
					foreach ( $attr_matches as $attr_match ) {
						$name                  = strtolower( $attr_match[1] );
						$value                 = $attr_match[2] ?? $attr_match[3] ?? $attr_match[4] ?? '';
						$parsed_attrs[ $name ] = $value;
					}
				}

				// Filter to only allowed attributes.
				$filtered_attrs = array();
				foreach ( $parsed_attrs as $name => $value ) {
					if ( self::is_attribute_allowed( $name, $allowed_attributes ) ) {
						$filtered_attrs[ $name ] = $value;
					}
				}

				// Rebuild the img tag.
				$new_attrs = array();
				foreach ( $filtered_attrs as $name => $value ) {
					$new_attrs[] = sprintf( '%s="%s"', esc_attr( $name ), esc_attr( $value ) );
				}

				return '<img ' . implode( ' ', $new_attrs ) . '>';
			},
			$content
		);
	}

	/**
	 * Check if an attribute name is allowed based on the allowed list.
	 * Supports exact matches and wildcard patterns like 'data-*'.
	 *
	 * @param string $name       The attribute name to check.
	 * @param array  $allowed    The list of allowed attribute patterns.
	 * @return bool Whether the attribute is allowed.
	 */
	private static function is_attribute_allowed( $name, $allowed ) {
		foreach ( $allowed as $pattern ) {
			// Exact match.
			if ( $pattern === $name ) {
				return true;
			}
			// Wildcard pattern (e.g., 'data-*').
			if ( str_ends_with( $pattern, '*' ) ) {
				$prefix = substr( $pattern, 0, -1 );
				if ( str_starts_with( $name, $prefix ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Inserts a new entry.
	 *
	 * @param array $args The entry properties: content, post_id, user (current user object).
	 * @return WPCOM_Liveblog_Entry|WP_Error The newly inserted entry.
	 */
	public static function insert( $args ) {
		$args = apply_filters( 'liveblog_before_insert_entry', $args );

		$author = self::get_selected_author( $args );
		if ( $author ) {
			$args['user'] = $author;
		}

		$comment = self::insert_comment( $args );
		if ( is_wp_error( $comment ) ) {
			return $comment;
		}

		// A comment must have a user, so an entry without a selected author is
		// stored as the inserting user and its authors are hidden.
		if ( ! $author ) {
			add_comment_meta( $comment->comment_ID, self::HIDE_AUTHORS_KEY, true );
		}

		if ( isset( $args['contributor_ids'] ) ) {
			self::add_contributors( $comment->comment_ID, $args['contributor_ids'] );
		}

		do_action( 'liveblog_insert_entry', $comment->comment_ID, $args['post_id'] );
		$entry = self::from_comment( $comment );
		return $entry;
	}

	/**
	 * Updates an existing entry.
	 *
	 * Inserts a new entry, which replaces the original entry.
	 *
	 * @param array $args The entry properties: entry_id (which entry to update), content, post_id.
	 * @return WPCOM_Liveblog_Entry|WP_Error The newly inserted entry, which replaces the original.
	 */
	public static function update( $args ) {
		if ( ! $args['entry_id'] ) {
			return new WP_Error( 'entry-delete', __( 'Missing entry ID', 'liveblog' ) );
		}

		$entry_post_check = self::validate_entry_belongs_to_post( $args );
		if ( is_wp_error( $entry_post_check ) ) {
			return $entry_post_check;
		}

		// Always use the original author for the update entry, otherwise until refresh
		// users will see the user who edited the entry as the author.
		$args['user'] = self::user_object_from_comment_id( $args['entry_id'] );
		if ( is_wp_error( $args['user'] ) ) {
			return $args['user'];
		}

		$args['user'] = self::handle_author_select( $args, $args['entry_id'] );

		if ( isset( $args['contributor_ids'] ) ) {
			self::add_contributors( $args['entry_id'], $args['contributor_ids'] );
		}

		$args = apply_filters( 'liveblog_before_update_entry', $args );

		$comment = self::insert_comment( $args );
		if ( is_wp_error( $comment ) ) {
			return $comment;
		}

		// Store which entry this replaces before firing the action, so
		// listeners can find the original entry.
		add_comment_meta( $comment->comment_ID, self::REPLACES_META_KEY, $args['entry_id'] );

		// wp_update_comment() runs `pre_comment_content`, which for users without
		// unfiltered_html is a stricter kses that can itself reassemble a
		// restricted shortcode, so filter last, after it and any other filter.
		$filter_content = static function ( $content ) {
			return self::filter_entry_content( $content );
		};
		add_filter( 'pre_comment_content', $filter_content, PHP_INT_MAX );
		do_action( 'liveblog_update_entry', $comment->comment_ID, $args['post_id'] );
		wp_update_comment(
			array(
				'comment_ID'      => $args['entry_id'],
				'comment_content' => $args['content'],
			)
		);
		remove_filter( 'pre_comment_content', $filter_content, PHP_INT_MAX );

		// The original entry changed after insert_comment() cleared the cache,
		// so clear it again in case a read rebuilt it in between.
		wp_cache_delete( 'liveblog_entries_asc_' . $args['post_id'], 'liveblog' );

		$entry = self::from_comment( $comment );
		return $entry;
	}

	/**
	 * Deletes an existing entry.
	 *
	 * Inserts a new entry, which replaces the original entry.
	 *
	 * @param array $args The entry properties: entry_id (which entry to delete), post_id, user (current user object).
	 * @return WPCOM_Liveblog_Entry|WP_Error The newly inserted entry, which replaces the original.
	 */
	public static function delete( $args ) {
		if ( ! $args['entry_id'] ) {
			return new WP_Error( 'entry-delete', __( 'Missing entry ID', 'liveblog' ) );
		}

		$entry_post_check = self::validate_entry_belongs_to_post( $args );
		if ( is_wp_error( $entry_post_check ) ) {
			return $entry_post_check;
		}

		$args['content'] = '';
		$comment         = self::insert_comment( $args );
		if ( is_wp_error( $comment ) ) {
			return $comment;
		}
		do_action( 'liveblog_delete_entry', $comment->comment_ID, $args['post_id'] );
		add_comment_meta( $comment->comment_ID, self::REPLACES_META_KEY, $args['entry_id'] );

		// Delete any orphaned update entries that reference this entry.
		// These would otherwise cause issues during lazy-loading.
		$orphaned_updates = get_comments(
			array(
				'post_id'         => $args['post_id'],
				// Entries use a custom status, which the default 'all' status excludes.
				'status'          => 'liveblog',
				'type'            => 'liveblog',
				'meta_key'        => self::REPLACES_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'      => $args['entry_id'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'comment__not_in' => array( $comment->comment_ID ), // Exclude the delete entry we just created.
			)
		);
		foreach ( $orphaned_updates as $orphaned ) {
			wp_delete_comment( $orphaned->comment_ID, true );
		}

		wp_delete_comment( $args['entry_id'] );

		// Entries were removed after insert_comment() cleared the cache, so
		// clear it again in case a read rebuilt it in between.
		wp_cache_delete( 'liveblog_entries_asc_' . $args['post_id'], 'liveblog' );

		$entry = self::from_comment( $comment );
		return $entry;
	}

	/**
	 * Delete a key event from an entry.
	 *
	 * @param array $args The entry properties.
	 * @return WPCOM_Liveblog_Entry|WP_Error The updated entry.
	 */
	public static function delete_key( $args ) {
		if ( ! $args['entry_id'] ) {
			return new WP_Error( 'entry-delete', __( 'Missing entry ID', 'liveblog' ) );
		}

		// Guard before remove_key_action() runs: it deletes comment meta on the
		// referenced entry, so the post-binding check must happen first.
		$entry_post_check = self::validate_entry_belongs_to_post( $args );
		if ( is_wp_error( $entry_post_check ) ) {
			return $entry_post_check;
		}

		$args['content'] = WPCOM_Liveblog_Entry_Key_Events::remove_key_action( $args['content'], $args['entry_id'] );

		$entry = self::update( $args );
		return $entry;
	}

	/**
	 * Verify that the entry being mutated belongs to the authorised post.
	 *
	 * The CRUD entry points authorise the caller against the post id taken from
	 * the route URL (REST) or the permalink (admin-ajax), but the entry id
	 * arrives separately in the request body and is not re-validated against
	 * that post. Without binding the two together, a caller authorised to edit
	 * their own liveblog can pass the entry id of an entry belonging to another
	 * user's post and have the update/delete sink mutate it (CWE-639 IDOR,
	 * HackerOne #3742849, an incomplete-fix follow-up to the 1.12.0 post-scoped
	 * authorisation work).
	 *
	 * The entry must exist, be a liveblog entry (so the endpoint cannot be used
	 * to trash arbitrary non-liveblog comments), and be attached to the
	 * authorised post. The error message is deliberately generic so the endpoint
	 * cannot be used to probe for entries on other posts.
	 *
	 * @param array $args The entry properties. Requires `entry_id` and `post_id`.
	 * @return true|WP_Error True when the entry belongs to the post, otherwise an error.
	 */
	private static function validate_entry_belongs_to_post( $args ) {
		$post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
		$comment = get_comment( $args['entry_id'] );

		if (
			$comment instanceof WP_Comment
			&& 'liveblog' === $comment->comment_type
			&& (int) $comment->comment_post_ID === $post_id
		) {
			return true;
		}

		return new WP_Error( 'entry-not-found', __( 'Entry not found in this liveblog.', 'liveblog' ) );
	}

	/**
	 * Insert a comment for the entry.
	 *
	 * @param array $args The entry arguments.
	 * @return WP_Comment|WP_Error The comment or error.
	 */
	private static function insert_comment( $args ) {
		$valid_args = self::validate_args( $args );
		if ( is_wp_error( $valid_args ) ) {
			return $valid_args;
		}
		$new_comment_id = wp_insert_comment(
			array(
				'comment_post_ID'      => $args['post_id'],
				'comment_content'      => self::filter_entry_content( $args['content'] ),
				'comment_approved'     => 'liveblog',
				'comment_type'         => 'liveblog',
				'user_id'              => $args['user']->ID,

				'comment_author'       => $args['user']->display_name,
				'comment_author_email' => $args['user']->user_email,
				'comment_author_url'   => $args['user']->user_url,
			)
		);
		wp_cache_delete( 'liveblog_entries_asc_' . $args['post_id'], 'liveblog' );
		if ( empty( $new_comment_id ) || is_wp_error( $new_comment_id ) ) {
			return new WP_Error( 'comment-insert', __( 'Error posting entry', 'liveblog' ) );
		}
		$comment = get_comment( $new_comment_id );
		if ( ! $comment ) {
			return new WP_Error( 'get-comment', __( 'Error retrieving entry', 'liveblog' ) );
		}
		return $comment;
	}

	/**
	 * Validate entry arguments.
	 *
	 * @param array $args The entry arguments.
	 * @return true|WP_Error True if valid, or error.
	 */
	private static function validate_args( $args ) {
		$required_keys = array( 'post_id', 'user' );
		foreach ( $required_keys as $key ) {
			if ( ! isset( $args[ $key ] ) || ! $args[ $key ] ) {
				// translators: 1: argument.
				return new WP_Error( 'entry-invalid-args', sprintf( __( 'Missing entry argument: %s', 'liveblog' ), $key ) );
			}
		}
		return true;
	}

	/**
	 * Get a user object from a comment ID.
	 *
	 * @param int $comment_id The comment ID.
	 * @return WP_User|WP_Error The user object or error.
	 */
	private static function user_object_from_comment_id( $comment_id ) {
		$original_comment = get_comment( $comment_id );
		if ( ! $original_comment ) {
			return new WP_Error( 'get-comment', __( 'Error retrieving entry', 'liveblog' ) );
		}
		$user_object = get_userdata( $original_comment->user_id );
		if ( ! $user_object ) {
			return new WP_Error( 'get-userdata', __( 'Error retrieving user', 'liveblog' ) );
		}
		return $user_object;
	}

	/**
	 * Handles stripping out any Restricted Shortcodes and replacing them with the
	 * preconfigured string entry.
	 *
	 * @param array $args The new Live blog Entry.
	 * @return mixed
	 */
	public static function handle_restricted_shortcodes( $args ) {

		// Runs the restricted shortcode array through the filter before being applied.
		self::$restricted_shortcodes = apply_filters( 'liveblog_entry_restrict_shortcodes', self::$restricted_shortcodes );

		// Strip every restricted shortcode, re-applying the whole set until the
		// content stabilises. A single pass is bypassable by nesting a restricted
		// shortcode inside fragments of a tag name, so that removing the inner
		// match reconstructs a working shortcode. That happens both within one tag
		// (`[liveblog_key[liveblog_key_events]_events]` -> `[liveblog_key_events]`)
		// and across tags when more than one is restricted (removing `[embed]`
		// from `[gall[embed]ery]` reconstructs `[gallery]`). Looping the whole set
		// rather than each tag in isolation removes the order dependence between
		// tags. The loop only continues while the content strictly shrinks, so a
		// replacement that is the same length or longer than the match (an unusual
		// configuration) cannot make it spin.
		if ( is_array( self::$restricted_shortcodes ) ) {
			do {
				$previous = $args['content'];

				foreach ( self::$restricted_shortcodes as $key => $value ) {
					$pattern         = '/' . get_shortcode_regex( array( $key ) ) . '/s';
					$args['content'] = preg_replace( $pattern, $value, $args['content'] );
				}

				$shrank = ( null !== $args['content'] && strlen( $args['content'] ) < strlen( $previous ) );
			} while ( $shrank );
		}

		// Return the original entry arguments with any modifications.
		return $args;
	}

	/**
	 * Sanitize entry content for storage and strip restricted shortcodes from
	 * the sanitized value.
	 *
	 * The `liveblog_before_*_entry` strip runs before kses, but kses can itself
	 * reassemble a restricted shortcode by removing a disallowed tag or a
	 * backslash from inside it, so the strip must also run on its output. The
	 * strip can in turn unbalance attribute quoting in the sanitized markup, so
	 * kses runs again on anything it changed, until both are stable.
	 *
	 * @param string $content Entry content, as accepted by wp_filter_post_kses().
	 * @return string Sanitized content, slashed as wp_filter_post_kses() returns it.
	 */
	private static function filter_entry_content( $content ) {
		$content = wp_filter_post_kses( $content );

		// Capped so a replacement that itself contains a restricted tag cannot
		// loop forever; render_content() still blocks anything that survives.
		for ( $i = 0; $i < 5; $i++ ) {
			$stripped = self::handle_restricted_shortcodes( array( 'content' => $content ) );
			if ( $stripped['content'] === $content ) {
				break;
			}
			$content = wp_filter_post_kses( (string) $stripped['content'] );
		}

		return $content;
	}

	/**
	 * Return the user selected as the entry's author.
	 *
	 * @param array $args The entry arguments.
	 * @return WP_User|false The selected author, or false when `author_id` is
	 *                       empty or not an assignable user.
	 */
	private static function get_selected_author( $args ) {
		if ( empty( $args['author_id'] ) || ! self::is_user_assignable_as_author( (int) $args['author_id'] ) ) {
			return false;
		}

		return self::get_userdata_with_filter( $args['author_id'] );
	}

	/**
	 * Apply the selected author to the original entry being updated, which is
	 * the entry used for displaying author information.
	 *
	 * When no author is selected the original author is kept, as a comment must
	 * have one, and a meta flag is stored to hide the entry's authors.
	 *
	 * @param array $args     The entry arguments.
	 * @param int   $entry_id The ID of the original entry.
	 * @return WP_User The user to insert the replacement entry as.
	 */
	private static function handle_author_select( $args, $entry_id ) {
		$author = self::get_selected_author( $args );
		if ( ! $author ) {
			update_comment_meta( $entry_id, self::HIDE_AUTHORS_KEY, true );
			return $args['user'];
		}

		wp_update_comment(
			array(
				'comment_ID'           => $entry_id,
				'user_id'              => $author->ID,
				'comment_author'       => $author->display_name,
				'comment_author_email' => $author->user_email,
				'comment_author_url'   => $author->user_url,
			)
		);

		update_comment_meta( $entry_id, self::HIDE_AUTHORS_KEY, false );

		return $author;
	}

	/**
	 * Whether a supplied user id may be set as an entry's author or contributor.
	 *
	 * The author/contributor pickers in the editor only suggest users who hold
	 * the `edit_posts` capability — that is the data set returned by the
	 * autocomplete endpoint. The back end did not previously enforce that
	 * boundary, so a malicious editor could pass any user id (including a
	 * subscriber's) and have the resulting comment attributed to them, leaking
	 * `comment_author_email` for that user and breaking the audit trail.
	 *
	 * @param int $user_id Candidate user id.
	 * @return bool True when the candidate is a real user with `edit_posts`.
	 */
	private static function is_user_assignable_as_author( $user_id ) {
		if ( $user_id <= 0 ) {
			return false;
		}

		// `user_can()` handles a non-existent user id by returning false; no
		// additional `get_userdata()` round trip is needed.
		return user_can( $user_id, 'edit_posts' );
	}

	/**
	 * Store the contributors as comment meta.
	 *
	 * @param int   $comment_id   The comment ID for the meta we should update.
	 * @param array $contributors Array of IDs to store as meta.
	 * @return void
	 */
	private static function add_contributors( $comment_id, $contributors ) {
		if ( ! $contributors ) {
			delete_comment_meta( $comment_id, self::CONTRIBUTORS_META_KEY );
		}

		if ( is_array( $contributors ) ) {
			// The REST and legacy AJAX entry points do not guarantee this array
			// contains integers. Coerce to positive integers here so arbitrary
			// strings cannot be persisted to comment meta.
			$contributors = array_values( array_filter( array_map( 'absint', $contributors ) ) );

			// Keep only users who could legitimately appear in the contributor
			// picker (those with `edit_posts`). Without this filter a malicious
			// editor could attribute an entry to any user id, including
			// subscribers, leaking the assigned user's display name and avatar
			// onto the post.
			$assignable = array();
			foreach ( $contributors as $contributor_id ) {
				if ( self::is_user_assignable_as_author( $contributor_id ) ) {
					$assignable[] = $contributor_id;
				}
			}
			$contributors = $assignable;

			if ( metadata_exists( 'comment', $comment_id, self::CONTRIBUTORS_META_KEY ) ) {
				update_comment_meta( $comment_id, self::CONTRIBUTORS_META_KEY, $contributors );
				return;
			}

			add_comment_meta( $comment_id, self::CONTRIBUTORS_META_KEY, $contributors, true );
		}
	}

	/**
	 * Returns a list of contributor user objects.
	 *
	 * @param int $comment_id The comment ID to retrieve the metadata.
	 * @return array The contributor data.
	 */
	private static function get_contributors_for_json( $comment_id ) {
		$contributors = get_comment_meta( $comment_id, self::CONTRIBUTORS_META_KEY, true );

		if ( ! $contributors ) {
			return array();
		}

		return array_map(
			function ( $contributor ) {
					$user_object = self::get_userdata_with_filter( $contributor );
					return self::get_user_data_for_json( $user_object );
			},
			$contributors
		);
	}

	/**
	 * Get user data with filter applied.
	 *
	 * @param int $author_id The author ID.
	 * @return WP_User|false The user data or false.
	 */
	public static function get_userdata_with_filter( $author_id ) {
		return apply_filters( 'liveblog_userdata', get_userdata( $author_id ), $author_id );
	}

	/**
	 * Returns a formatted array of user data.
	 *
	 * @param object $user The user object.
	 * @return array The formatted user data.
	 */
	private static function get_user_data_for_json( $user ) {
		if ( is_wp_error( $user ) || ! is_object( $user ) ) {
			return array();
		}

		$avatar_size = apply_filters( 'liveblog_entry_avatar_size', self::DEFAULT_AVATAR_SIZE );
		return array(
			'id'     => $user->ID,
			'key'    => strtolower( $user->user_nicename ),
			'name'   => $user->display_name,
			'avatar' => WPCOM_Liveblog::get_avatar( $user->ID, $avatar_size ),
		);
	}

	/**
	 * Whether an entry was saved without a selected author, so nothing sent to
	 * readers may identify the user it is stored as.
	 *
	 * @param int $comment_id The ID of the original entry, not of an update that replaces it.
	 * @return bool True when the entry's authors are hidden.
	 */
	public static function are_authors_hidden( $comment_id ) {
		return (bool) get_comment_meta( $comment_id, self::HIDE_AUTHORS_KEY, true );
	}

	/**
	 * Return an array of authors, based on the original comment author and its contributors.
	 *
	 * @param int $comment_id The ID of the comment.
	 * @return array The authors.
	 */
	public static function get_authors( $comment_id ) {
		if ( self::are_authors_hidden( $comment_id ) ) {
			return array();
		}

		$author       = array( self::get_user_data_for_json( self::user_object_from_comment_id( $comment_id ) ) );
		$contributors = self::get_contributors_for_json( $comment_id );

		return array_merge( $author, $contributors );
	}

	/**
	 * Work out Entry title
	 *
	 * @param  object $entry Entry.
	 * @return string        Title
	 */
	public static function get_entry_title( $entry ) {
		return wp_trim_words( $entry->content, 10, '…' );
	}
}

WPCOM_Liveblog_Entry::generate_allowed_tags_for_entry();
