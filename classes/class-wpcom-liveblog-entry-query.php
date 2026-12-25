<?php
/**
 * Responsible for querying the Liveblog entries.
 *
 * @package Liveblog
 */

/**
 * Responsible for querying the Liveblog entries.
 *
 * Much of the work is currently done by WordPress's comments API.
 */
class WPCOM_Liveblog_Entry_Query {

	/**
	 * The liveblog post ID.
	 *
	 * @var int
	 */
	public $post_id;

	/**
	 * The comment type and status key of the entries.
	 *
	 * @var string
	 */
	public $key;

	/**
	 * Constructor.
	 *
	 * The post ID is cast so the entries cache key is always built from an
	 * integer, whatever the caller passes.
	 *
	 * @param int    $post_id The post ID.
	 * @param string $key     The comment type key.
	 */
	public function __construct( $post_id, $key ) {
		$this->post_id = absint( $post_id );
		$this->key     = $key;
	}

	/**
	 * Query the database for specific liveblog entries.
	 *
	 * @param array $args The same args for the core `get_comments()`.
	 * @return array Array of `WPCOM_Liveblog_Entry` objects with the found entries.
	 */
	public function get( $args = array() ) {
		$defaults = array(
			'post_id' => $this->post_id,
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
			'type'    => $this->key,
			'status'  => $this->key,
		);

		$args     = wp_parse_args( $args, $defaults );
		$comments = get_comments( $args );

		return $this->remove_updates_of_deleted_entries( self::entries_from_comments( $comments ) );
	}

	/**
	 * Query the database for all edited liveblog entries associated with $post_id.
	 *
	 * @param array $args The same args for the core `get_comments()`.
	 * @return array Array of `WPCOM_Liveblog_Entry` objects with the found entries.
	 */
	public function get_all_edits( $args = array() ) {
		$defaults = array(
			'orderby'  => 'comment_date_gmt',
			'order'    => 'ASC',
			'meta_key' => 'liveblog_replaces', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'status'   => 'liveblog',
		);

		$args     = wp_parse_args( $args, $defaults );
		$comments = get_comments( $args );

		return self::entries_from_comments( $comments );
	}

	/**
	 * Get all of the liveblog entries.
	 *
	 * @param array $args The same args for the core `get_comments()`.
	 * @return array Array of entries.
	 */
	public function get_all( $args = array() ) {
		// Due to liveblog lazy loading, duplicate entries may be displayed
		// if we actually pass the 'number' argument to get_comments
		// in this class.
		//
		// We don't want to remove the parameter entirely for backwards compatibility
		// since this is a public method, but we need instead to handle it as part
		// of remove_replaced_entries after we retrieve the entire result set.
		$number = 0;
		if ( isset( $args['number'] ) ) {
			$number = intval( $args['number'] );
			unset( $args['number'] );
		}

		return self::remove_replaced_entries( $this->get( $args ), $number );
	}

	/**
	 * Count all entries.
	 *
	 * @param array $args The same args for the core `get_comments()`.
	 * @return int Number of entries.
	 */
	public function count( $args = array() ) {
		$entries = $this->get_all( $args );
		return is_array( $entries ) ? count( $entries ) : 0;
	}

	/**
	 * Get an entry by ID.
	 *
	 * @param int $id The entry ID.
	 * @return WPCOM_Liveblog_Entry|null The entry or null if not found.
	 */
	public function get_by_id( $id ) {
		$comment = get_comment( $id );

		/*
		 * When running tests, WP_Comment's comment_ID and comment_post_ID return strings. However, post_id
		 * returns a string (test_update_should_update_original_entry) or
		 * an integer (test_get_by_id_should_return_the_entry). For this to pass, coerce comment_post_ID to
		 * an integer before using a strict comparison.
		 */
		if ( ! $comment || intval( $comment->comment_post_ID ) !== intval( $this->post_id ) || $comment->comment_type !== $this->key || $comment->comment_approved !== $this->key ) {
			return null;
		}
		$entries = $this->remove_updates_of_deleted_entries( self::entries_from_comments( array( $comment ) ) );
		return $entries[0] ?? null;
	}

	/**
	 * Get the latest entry.
	 *
	 * @return WPCOM_Liveblog_Entry|null The latest entry or null if none found.
	 */
	public function get_latest() {

		$entries = $this->get( array( 'number' => 1 ) );

		if ( empty( $entries ) ) {
			return null;
		}

		return reset( $entries );
	}

	/**
	 * Returns latest entry id.
	 *
	 * @return int
	 */
	public function get_latest_id() {

		$latest = $this->get_latest();

		if ( is_null( $latest ) ) {
			return null;
		}

		if ( ! is_a( $latest, 'WPCOM_Liveblog_Entry' ) ) {
			return null;
		}

		return $latest->get_id();
	}

	/**
	 * Get the latest entry timestamp.
	 *
	 * @return int|null The latest timestamp or null if none found.
	 */
	public function get_latest_timestamp() {

		$latest = $this->get_latest();

		if ( is_null( $latest ) ) {
			return null;
		}

		if ( ! is_a( $latest, 'WPCOM_Liveblog_Entry' ) ) {
			return null;
		}

		return $latest->get_timestamp();
	}

	/**
	 * Get entries between two timestamps from a list of entries supplied.
	 *
	 * @param array $entries         The entries to filter.
	 * @param int   $start_timestamp The start timestamp.
	 * @param int   $end_timestamp   The end timestamp.
	 * @return array Filtered entries.
	 */
	public function find_between_timestamps( $entries, $start_timestamp, $end_timestamp ) {
		$entries_between = array();

		foreach ( (array) $entries as $entry ) {
			if ( $entry->get_timestamp() >= $start_timestamp && $entry->get_timestamp() <= $end_timestamp ) {
				$entries_between[] = $entry;
			}
		}

		return self::remove_replaced_entries( $entries_between );
	}

	/**
	 * Get entries between two timestamps, queried directly from the database.
	 *
	 * Replaces the old approach of caching the full list of entries and
	 * slicing out the requested range in PHP. That breaks down on large
	 * Liveblog posts, since the cached list can exceed the memcache object
	 * size limit and gets dropped on every write.
	 *
	 * @param int $start_timestamp The start timestamp.
	 * @param int $end_timestamp   The end timestamp.
	 * @return array Filtered entries.
	 */
	public function get_between_timestamps( $start_timestamp, $end_timestamp ) {
		$args = array(
			'order'      => 'ASC',
			'date_query' => array(
				'column'    => 'comment_date_gmt',
				'after'     => gmdate( 'Y-m-d H:i:s', $start_timestamp ),
				'before'    => gmdate( 'Y-m-d H:i:s', $end_timestamp ),
				'inclusive' => true,
			),
		);

		$entries = $this->get( $args );

		return self::remove_replaced_entries( $entries );
	}

	/**
	 * Check if there are any entries.
	 *
	 * @return bool True if entries exist.
	 */
	public function has_any() {
		return (bool) $this->get();
	}

	/**
	 * Get the total number of entries for a Liveblog post.
	 *
	 * This matches what WPCOM_Liveblog::flatten_entries() would count: an
	 * update or delete inserts a new comment that "replaces" the original,
	 * so an entry and its updates count once, and a deleted entry and the
	 * delete's own (empty content) tombstone comment don't count at all.
	 *
	 * @return int Number of entries.
	 */
	public function count_entries() {
		global $wpdb;

		// Check the cached count against the highest comment ID rather than the
		// latest timestamp: IDs are strictly monotonic, so this can't collide when
		// several entries land within the same second. Updates and deletes also
		// clear the cache, see WPCOM_Liveblog_Entry.
		$latest_id = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- result only used to check the cache.
			$wpdb->prepare(
				"SELECT MAX(comment_ID) FROM $wpdb->comments WHERE comment_post_ID = %d AND comment_type = %s",
				$this->post_id,
				$this->key
			)
		);

		$cache_key = $this->key . '_entries_count_' . $this->post_id;
		$cached    = wp_cache_get( $cache_key, 'liveblog' );

		if ( isset( $cached['latest_id'], $cached['count'] ) && $latest_id === $cached['latest_id'] ) {
			return $cached['count'];
		}

		// An entry and its updates count once, under the original entry's ID.
		// Updates of a deleted entry can still be stored, so skip those too.
		$count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- result is cached below.
			$wpdb->prepare(
				"SELECT COUNT( DISTINCT COALESCE( cm.meta_value, c.comment_ID ) )
				FROM $wpdb->comments c
				LEFT JOIN $wpdb->commentmeta cm ON cm.comment_id = c.comment_ID AND cm.meta_key = %s
				WHERE c.comment_post_ID = %d AND c.comment_type = %s AND c.comment_approved = %s AND c.comment_content != ''
				AND COALESCE( cm.meta_value, c.comment_ID ) NOT IN (
					SELECT dm.meta_value
					FROM $wpdb->comments d
					INNER JOIN $wpdb->commentmeta dm ON dm.comment_id = d.comment_ID AND dm.meta_key = %s
					WHERE d.comment_post_ID = %d AND d.comment_type = %s AND d.comment_approved = %s AND d.comment_content = '' AND dm.meta_value IS NOT NULL
				)",
				WPCOM_Liveblog_Entry::REPLACES_META_KEY,
				$this->post_id,
				$this->key,
				$this->key,
				WPCOM_Liveblog_Entry::REPLACES_META_KEY,
				$this->post_id,
				$this->key,
				$this->key
			)
		);

		wp_cache_set( $cache_key, compact( 'latest_id', 'count' ), 'liveblog' );

		return $count;
	}

	/**
	 * Convert comments to entry objects.
	 *
	 * @param array $comments The comments to convert.
	 * @return array Array of WPCOM_Liveblog_Entry objects.
	 */
	public static function entries_from_comments( $comments = array() ) {

		if ( empty( $comments ) ) {
			return array();
		}

		return array_map( array( 'WPCOM_Liveblog_Entry', 'from_comment' ), $comments );
	}

	/**
	 * Remove replaced entries from the list.
	 *
	 * @param array $entries The entries to filter.
	 * @param int   $number  Maximum number of entries to return.
	 * @return array Filtered entries.
	 */
	public static function remove_replaced_entries( $entries = array(), $number = 0 ) {
		if ( empty( $entries ) ) {
			return $entries;
		}

		$entries_by_id = self::assoc_array_by_id( $entries );

		foreach ( (array) $entries_by_id as $id => $entry ) {
			if ( ! empty( $entry->replaces ) && isset( $entries_by_id[ $entry->replaces ] ) ) {
				unset( $entries_by_id[ $id ] );
			}
		}

		// If a number of entries is set and we have more than that amount of entries,
		// return just that slice.
		if ( $number > 0 && count( $entries_by_id ) > $number ) {
			$entries_by_id = array_slice( $entries_by_id, 0, $number );
		}

		return $entries_by_id;
	}

	/**
	 * Remove edits of entries that have since been deleted.
	 *
	 * Before 1.14.0, deleting an edited entry left its edit revisions in
	 * place, so stored data can hold edits whose original entry is gone. A
	 * delete marker for the same original means those edits must not be served.
	 *
	 * The marker may be missing from the entries passed in, for example when
	 * they were queried by key event meta, which markers do not carry. So for
	 * an edit whose original is not among them either, look the markers up.
	 *
	 * @param array $entries The entries to filter.
	 * @return array Filtered entries, reindexed.
	 */
	private function remove_updates_of_deleted_entries( $entries ) {
		$present = array();
		$deleted = array();
		foreach ( (array) $entries as $entry ) {
			$present[ $entry->get_id() ] = true;
			if ( 'delete' === $entry->get_type() ) {
				$deleted[ $entry->replaces ] = true;
			}
		}

		$unresolved = array();
		foreach ( (array) $entries as $entry ) {
			if ( 'update' === $entry->get_type() && ! isset( $present[ $entry->replaces ] ) && ! isset( $deleted[ $entry->replaces ] ) ) {
				$unresolved[] = $entry->replaces;
			}
		}

		if ( $unresolved ) {
			$markers = get_comments(
				array(
					'post_id'    => $this->post_id,
					'type'       => $this->key,
					'status'     => $this->key,
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'     => WPCOM_Liveblog_Entry::REPLACES_META_KEY,
							'value'   => array_unique( $unresolved ),
							'compare' => 'IN',
						),
					),
				)
			);
			foreach ( self::entries_from_comments( $markers ) as $marker ) {
				if ( 'delete' === $marker->get_type() ) {
					$deleted[ $marker->replaces ] = true;
				}
			}
		}

		if ( empty( $deleted ) ) {
			return $entries;
		}

		return array_values(
			array_filter(
				$entries,
				static function ( $entry ) use ( $deleted ) {
					return 'update' !== $entry->get_type() || ! isset( $deleted[ $entry->replaces ] );
				}
			)
		);
	}

	/**
	 * Create an associative array of entries keyed by ID.
	 *
	 * @param array $entries The entries to convert.
	 * @return array Associative array of entries.
	 */
	public static function assoc_array_by_id( $entries ) {
		$result = array();

		foreach ( (array) $entries as $entry ) {
			$result[ $entry->get_id() ] = $entry;
		}

		return $result;
	}

	/**
	 * Returns the Liveblog entries between the two given (optional) timestamps.
	 *
	 * @param int $max_timestamp Maximum timestamp for the Liveblog entries.
	 * @param int $min_timestamp Minimum timestamp for the Liveblog entries.
	 *
	 * @return WPCOM_Liveblog_Entry[]
	 */
	public function get_for_lazyloading( $max_timestamp, $min_timestamp ) {

		$entries = $this->get_all();
		if ( ! $entries ) {
			return array();
		}

		if ( $max_timestamp ) {
			foreach ( $entries as $key => $entry ) {
				$timestamp = $entry->get_timestamp();

				if (
					( $max_timestamp && $timestamp >= $max_timestamp )
					|| ( $min_timestamp && $timestamp <= $min_timestamp )
				) {
					unset( $entries[ $key ] );
				}
			}
		}

		return $entries;
	}
}
