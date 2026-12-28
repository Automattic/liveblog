<?php
/**
 * Tests for the Liveblog Entry class.
 *
 * @package Automattic\Liveblog\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\Liveblog\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;
use WPCOM_Liveblog_Entry;
use WPCOM_Liveblog_Entry_Key_Events;
use WPCOM_Liveblog_Entry_Query;
use ReflectionProperty;

/**
 * Entry test case.
 */
final class EntryTest extends TestCase {

	/**
	 * Test that constructor sets replaces if there is replace meta.
	 */
	public function test_constructor_should_set_replace_if_there_is_replace_meta(): void {
		$comment = $this->create_and_get_comment_with_replaces( 5 );
		$entry   = new WPCOM_Liveblog_Entry( $comment );
		$this->assertEquals( 5, $entry->replaces );
	}

	/**
	 * Test that constructor sets replaces to false if no replace meta.
	 */
	public function test_constructor_should_set_replaces_to_false_if_no_replace_meta(): void {
		$comment = self::factory()->comment->create_and_get();
		$entry   = new WPCOM_Liveblog_Entry( $comment );
		$this->assertTrue( ! $entry->replaces );
	}

	/**
	 * Test that insert returns an entry.
	 */
	public function test_insert_should_return_entry(): void {
		$entry = $this->insert_entry();
		$this->assertInstanceOf( WPCOM_Liveblog_Entry::class, $entry );
	}

	/**
	 * Test that insert returns entry with type new.
	 */
	public function test_insert_should_return_entry_with_type_new(): void {
		$entry = $this->insert_entry();
		$this->assertEquals( 'new', $entry->get_type() );
	}

	/**
	 * Test that insert fires liveblog_insert_entry hook.
	 */
	public function test_insert_should_fire_liveblog_insert_entry(): void {
		unset( $GLOBALS['liveblog_hook_fired'] );
		add_action( 'liveblog_insert_entry', array( self::class, 'set_liveblog_hook_fired' ) );
		$this->insert_entry();
		$this->assertTrue( isset( $GLOBALS['liveblog_hook_fired'] ) );
	}

	/**
	 * Test that update replaces the content in the query.
	 */
	public function test_update_should_replace_the_content_in_the_query(): void {
		$entry        = $this->insert_entry();
		$update_entry = WPCOM_Liveblog_Entry::update(
			$this->build_entry_args(
				array(
					'entry_id' => $entry->get_id(),
					'content'  => 'updated',
				)
			)
		);
		$this->assertEquals( $entry->get_id(), $update_entry->replaces );
	}

	/**
	 * Test that update returns entry with type update.
	 */
	public function test_update_should_return_entry_with_type_update(): void {
		$entry        = $this->insert_entry();
		$update_entry = WPCOM_Liveblog_Entry::update(
			$this->build_entry_args(
				array(
					'entry_id' => $entry->get_id(),
					'content'  => 'updated',
				)
			)
		);
		$this->assertEquals( 'update', $update_entry->get_type() );
	}

	/**
	 * Test that update fires liveblog_update_entry hook.
	 */
	public function test_update_should_fire_liveblog_update_entry(): void {
		unset( $GLOBALS['liveblog_hook_fired'] );
		add_action( 'liveblog_update_entry', array( self::class, 'set_liveblog_hook_fired' ) );
		$entry = $this->insert_entry();
		WPCOM_Liveblog_Entry::update(
			$this->build_entry_args(
				array(
					'entry_id' => $entry->get_id(),
					'content'  => 'updated',
				)
			)
		);
		$this->assertTrue( isset( $GLOBALS['liveblog_hook_fired'] ) );
	}

	/**
	 * Test that update updates the original entry.
	 */
	public function test_update_should_update_original_entry(): void {
		$entry = $this->insert_entry();
		WPCOM_Liveblog_Entry::update(
			$this->build_entry_args(
				array(
					'entry_id' => $entry->get_id(),
					'content'  => 'updated',
				)
			)
		);
		$query = new WPCOM_Liveblog_Entry_Query( $entry->get_post_id(), 'liveblog' );
		$this->assertEquals( 'updated', $query->get_by_id( $entry->get_id() )->get_content() );
	}

	/**
	 * Test that update fires liveblog_update_entry after the replaces meta is stored.
	 */
	public function test_update_should_store_replaces_meta_before_firing_liveblog_update_entry(): void {
		$replaces = null;
		$callback = static function ( $id ) use ( &$replaces ) {
			$replaces = get_comment_meta( $id, WPCOM_Liveblog_Entry::REPLACES_META_KEY, true );
		};
		add_action( 'liveblog_update_entry', $callback );

		$entry = $this->insert_entry();
		WPCOM_Liveblog_Entry::update(
			$this->build_entry_args(
				array(
					'entry_id' => $entry->get_id(),
					'content'  => 'updated',
				)
			)
		);
		remove_action( 'liveblog_update_entry', $callback );

		$this->assertEquals( $entry->get_id(), $replaces );
	}

	/**
	 * Test that update marks the original entry as a key event when /key is added.
	 */
	public function test_update_should_add_key_event_when_key_command_is_added(): void {
		$entry = $this->insert_entry();
		$this->assertFalse( WPCOM_Liveblog_Entry_Key_Events::is_key_event( $entry->get_id() ) );

		WPCOM_Liveblog_Entry::update(
			$this->build_entry_args(
				array(
					'entry_id' => $entry->get_id(),
					'content'  => '<span class="liveblog-command type-key">key</span> updated',
				)
			)
		);

		$this->assertTrue( WPCOM_Liveblog_Entry_Key_Events::is_key_event( $entry->get_id() ) );
		$this->assertCount( 1, get_comment_meta( $entry->get_id(), WPCOM_Liveblog_Entry_Key_Events::META_KEY, false ) );
	}

	/**
	 * Test that update does not add the key event meta twice.
	 */
	public function test_update_should_keep_single_key_event_meta_when_key_command_stays(): void {
		$entry = $this->insert_entry();
		add_comment_meta( $entry->get_id(), WPCOM_Liveblog_Entry_Key_Events::META_KEY, WPCOM_Liveblog_Entry_Key_Events::META_VALUE );

		WPCOM_Liveblog_Entry::update(
			$this->build_entry_args(
				array(
					'entry_id' => $entry->get_id(),
					'content'  => '<span class="liveblog-command type-key">key</span> updated',
				)
			)
		);

		$this->assertTrue( WPCOM_Liveblog_Entry_Key_Events::is_key_event( $entry->get_id() ) );
		$this->assertCount( 1, get_comment_meta( $entry->get_id(), WPCOM_Liveblog_Entry_Key_Events::META_KEY, false ) );
	}

	/**
	 * Test that delete_key removes the key event status even when the content has the rendered span.
	 */
	public function test_delete_key_should_remove_key_event_when_content_has_rendered_span(): void {
		$entry = $this->insert_entry();
		add_comment_meta( $entry->get_id(), WPCOM_Liveblog_Entry_Key_Events::META_KEY, WPCOM_Liveblog_Entry_Key_Events::META_VALUE );

		WPCOM_Liveblog_Entry::delete_key(
			$this->build_entry_args(
				array(
					'entry_id' => $entry->get_id(),
					'content'  => '<span class="liveblog-command type-key">key</span> updated',
				)
			)
		);

		$this->assertFalse( WPCOM_Liveblog_Entry_Key_Events::is_key_event( $entry->get_id() ) );
	}

	/**
	 * Test that update removes the key event status when /key is removed.
	 */
	public function test_update_should_remove_key_event_when_key_command_is_removed(): void {
		$entry = $this->insert_entry();
		add_comment_meta( $entry->get_id(), WPCOM_Liveblog_Entry_Key_Events::META_KEY, WPCOM_Liveblog_Entry_Key_Events::META_VALUE );

		WPCOM_Liveblog_Entry::update(
			$this->build_entry_args(
				array(
					'entry_id' => $entry->get_id(),
					'content'  => 'updated',
				)
			)
		);

		$this->assertFalse( WPCOM_Liveblog_Entry_Key_Events::is_key_event( $entry->get_id() ) );
	}

	/**
	 * Test that delete replaces the content in the query.
	 */
	public function test_delete_should_replace_the_content_in_the_query(): void {
		$entry        = $this->insert_entry();
		$update_entry = WPCOM_Liveblog_Entry::delete( $this->build_entry_args( array( 'entry_id' => $entry->get_id() ) ) );
		$this->assertEquals( $entry->get_id(), $update_entry->replaces );
		$this->assertEquals( '', $update_entry->get_content() );
	}

	/**
	 * Test that delete returns entry with type delete.
	 */
	public function test_delete_should_return_entry_with_type_delete(): void {
		$entry        = $this->insert_entry();
		$update_entry = WPCOM_Liveblog_Entry::delete( $this->build_entry_args( array( 'entry_id' => $entry->get_id() ) ) );
		$this->assertEquals( 'delete', $update_entry->get_type() );
	}

	/**
	 * Test that delete deletes the original entry.
	 */
	public function test_delete_should_delete_original_entry(): void {
		$entry = $this->insert_entry();
		WPCOM_Liveblog_Entry::delete( $this->build_entry_args( array( 'entry_id' => $entry->get_id() ) ) );
		$query = new WPCOM_Liveblog_Entry_Query( $entry->get_post_id(), 'liveblog' );
		$this->assertNull( $query->get_by_id( $entry->get_id() ) );
	}

	/**
	 * Deleting an edited entry must remove every edit revision of that entry.
	 *
	 * Each edit is stored as a separate `liveblog` comment that replaces the
	 * original. If those revisions survive the delete, the public read routes
	 * keep serving the edited text.
	 */
	public function test_delete_should_remove_edit_revisions_of_the_entry(): void {
		$entry    = $this->insert_entry();
		$revision = array();
		foreach ( array( 'first edit', 'second edit' ) as $content ) {
			$revision[] = WPCOM_Liveblog_Entry::update(
				$this->build_entry_args(
					array(
						'entry_id' => $entry->get_id(),
						'content'  => $content,
					)
				)
			);
		}

		$delete_marker = WPCOM_Liveblog_Entry::delete( $this->build_entry_args( array( 'entry_id' => $entry->get_id() ) ) );

		foreach ( $revision as $update ) {
			$this->assertNull( get_comment( $update->get_id() ), 'Edit revision should be deleted.' );
		}
		$this->assertNotNull( get_comment( $delete_marker->get_id() ), 'Delete marker should remain.' );
	}

	/**
	 * The update() method must reject an entry that belongs to a different post.
	 *
	 * Defence-in-depth at the mutation sink for HackerOne #3742849 (CWE-639
	 * IDOR): the CRUD permission check authorises a post id, but the entry id is
	 * supplied separately and must be bound to that post before wp_update_comment()
	 * runs.
	 */
	public function test_update_rejects_entry_belonging_to_another_post(): void {
		$entry            = WPCOM_Liveblog_Entry::insert( $this->build_entry_args( array( 'post_id' => 100 ) ) );
		$entry_id         = (int) $entry->get_id();
		$original_content = get_comment( $entry_id )->comment_content;

		$result = WPCOM_Liveblog_Entry::update(
			$this->build_entry_args(
				array(
					'post_id'  => 200,
					'entry_id' => $entry_id,
					'content'  => 'tampered',
				)
			)
		);

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertEquals( $original_content, get_comment( $entry_id )->comment_content );
	}

	/**
	 * The delete() method must reject an entry that belongs to a different post.
	 */
	public function test_delete_rejects_entry_belonging_to_another_post(): void {
		$entry    = WPCOM_Liveblog_Entry::insert( $this->build_entry_args( array( 'post_id' => 100 ) ) );
		$entry_id = (int) $entry->get_id();

		$result = WPCOM_Liveblog_Entry::delete(
			$this->build_entry_args(
				array(
					'post_id'  => 200,
					'entry_id' => $entry_id,
				)
			)
		);

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertNotEquals( 'trash', get_comment( $entry_id )->comment_approved );
	}

	/**
	 * The delete_key() method must reject an entry that belongs to a different
	 * post before it strips the key-event comment meta. remove_key_action()
	 * mutates the referenced entry, so the post-binding guard has to run first.
	 */
	public function test_delete_key_rejects_entry_belonging_to_another_post(): void {
		$entry    = WPCOM_Liveblog_Entry::insert( $this->build_entry_args( array( 'post_id' => 100 ) ) );
		$entry_id = (int) $entry->get_id();
		add_comment_meta( $entry_id, WPCOM_Liveblog_Entry_Key_Events::META_KEY, WPCOM_Liveblog_Entry_Key_Events::META_VALUE );

		$result = WPCOM_Liveblog_Entry::delete_key(
			$this->build_entry_args(
				array(
					'post_id'  => 200,
					'entry_id' => $entry_id,
					'content'  => 'tampered',
				)
			)
		);

		$this->assertInstanceOf( 'WP_Error', $result );
		// The key-event meta on the foreign entry must be untouched.
		$this->assertEquals(
			WPCOM_Liveblog_Entry_Key_Events::META_VALUE,
			get_comment_meta( $entry_id, WPCOM_Liveblog_Entry_Key_Events::META_KEY, true )
		);
	}

	/**
	 * A legitimate update on an entry that belongs to the supplied post is
	 * still allowed. Guards against the post-binding check over-reaching.
	 */
	public function test_update_allows_entry_belonging_to_the_same_post(): void {
		$entry    = WPCOM_Liveblog_Entry::insert( $this->build_entry_args( array( 'post_id' => 100 ) ) );
		$entry_id = (int) $entry->get_id();

		$result = WPCOM_Liveblog_Entry::update(
			$this->build_entry_args(
				array(
					'post_id'  => 100,
					'entry_id' => $entry_id,
					'content'  => 'legitimately updated',
				)
			)
		);

		$this->assertInstanceOf( WPCOM_Liveblog_Entry::class, $result );
		$this->assertEquals( 'legitimately updated', get_comment( $entry_id )->comment_content );
	}

	/**
	 * Test that dangerous script tags are stripped by wp_filter_post_kses().
	 */
	public function test_user_input_sanity_check(): void {
		// Test that dangerous script tags are stripped by wp_filter_post_kses()
		// Note: embed and object tags are allowed in WordPress 'post' context.
		$user_input      = '<script>alert("xss")</script>';
		$user_input     .= '<applet code="malicious"></applet>';
		$user_input     .= '<form><input name="test"></form>';
		$content         = array(
			'post_id' => 1,
			'content' => $user_input,
		);
		$live_blog_entry = $this->insert_entry( $content );
		// Content should be empty or significantly sanitized (scripts/applets/forms removed).
		$sanitized_content = $live_blog_entry->get_content();
		$this->assertStringNotContainsString( '<script', $sanitized_content );
		$this->assertStringNotContainsString( '<applet', $sanitized_content );
		$this->assertStringNotContainsString( '<form', $sanitized_content );
	}

	/**
	 * Test that shortcodes are excluded from entry.
	 *
	 * Test to ensure that all [shortcode] formats are stripped.
	 * Uses the default exclusion [liveblog_key_events] which should
	 * be replaced with "We Are Blogging Live! Check Out The Key Events in The Sidebar"
	 * if successful.
	 *
	 * @author  Olly Warren, Big Bite Creative
	 */
	public function test_shortcode_excluded_from_entry(): void {
		// Insert a new entries with a shortcode body content to test each type of shortcode format.
		$formats = array(
			'[liveblog_key_events]',
			'[liveblog_key_events][/liveblog_key_events]',
			'[liveblog_key_events arg="30"]',
			'[liveblog_key_events arg="30"][/liveblog_key_events]',
			'[liveblog_key_events]Test Input Inbetween Tags[/liveblog_key_events]',
			'[liveblog_key_events arg="30"]Test Input Inbetween Tags[/liveblog_key_events]',
		);

		// Loop through each format and create a new comment to check if it gets stripped before hitting the DB.
		foreach ( $formats as $shortcode ) {
			// Create a new entry.
			$entry = $this->insert_entry( array( 'content' => $shortcode ) );

			// Let's set up a Reflection class so we can access the private object properties and check our comment body.
			$comment = new ReflectionProperty( $entry, 'comment' );
			if ( PHP_VERSION_ID < 80100 ) {
				$comment->setAccessible( true );
			}
			$comment_content = $comment->getValue( $entry );

			// Define a check variable and see if the returned object content has been set as the default string replacement.
			$check = '' === $comment_content->comment_content;

			// Assert we have a match. If we do then the shortcode was successfully stripped.
			$this->assertTrue( $check );
		}
	}

	/**
	 * Restricted shortcodes nested inside fragments of their own tag must be
	 * stripped, not reconstructed.
	 *
	 * A single replacement pass is bypassable: removing the inner match from
	 * `[liveblog_key[liveblog_key_events]_events]` leaves a working
	 * `[liveblog_key_events]` behind, which `do_shortcode()` would then execute
	 * at render time. The strip must repeat until no valid restricted shortcode
	 * remains (CWE-94 via CWE-185).
	 */
	public function test_nested_restricted_shortcodes_are_fully_stripped(): void {
		$key     = 'liveblog_key_events';
		$pattern = '/' . get_shortcode_regex( array( $key ) ) . '/s';

		$cases = array(
			'[liveblog_key[liveblog_key_events]_events]',
			'prefix [liveblog_key[liveblog_key_events]_events] suffix',
			'[liveblog_key[liveblog_key[liveblog_key_events]_events]_events]',
		);

		foreach ( $cases as $input ) {
			$result = WPCOM_Liveblog_Entry::handle_restricted_shortcodes( array( 'content' => $input ) );

			$this->assertSame(
				0,
				preg_match( $pattern, $result['content'] ),
				sprintf( 'A valid [%s] shortcode survived stripping of: %s', $key, $input )
			);
		}
	}

	/**
	 * Removing one restricted shortcode must not reconstruct a different
	 * restricted shortcode.
	 *
	 * When more than one shortcode is restricted, removing the inner one can
	 * join the surrounding fragments into the other — e.g. stripping [embed]
	 * from [gall[embed]ery] yields [gallery]. Stripping must therefore re-apply
	 * the whole restricted set until the content stabilises, independently of the
	 * order the tags appear in. The order here ('gallery' before 'embed') is the
	 * one that a per-tag strip would fail to clean.
	 */
	public function test_cross_tag_restricted_shortcode_reconstruction_is_stripped(): void {
		$original = WPCOM_Liveblog_Entry::$restricted_shortcodes;

		$filter = static function () {
			return array(
				'gallery' => '',
				'embed'   => '',
			);
		};
		add_filter( 'liveblog_entry_restrict_shortcodes', $filter );

		$result = WPCOM_Liveblog_Entry::handle_restricted_shortcodes( array( 'content' => 'before [gall[embed]ery] after' ) );

		remove_filter( 'liveblog_entry_restrict_shortcodes', $filter );
		WPCOM_Liveblog_Entry::$restricted_shortcodes = $original;

		$this->assertSame(
			0,
			preg_match( '/' . get_shortcode_regex( array( 'gallery' ) ) . '/s', $result['content'] ),
			'A restricted [gallery] reconstructed from a different restricted tag survived stripping.'
		);
	}

	/**
	 * `author_id` for a user with `edit_posts` is accepted and the resulting
	 * comment is attributed to that user. This is the legitimate co-author
	 * flow and must keep working.
	 */
	public function test_insert_with_author_id_for_editable_user_attributes_entry_to_them(): void {
		$inserter_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$author_id   = self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Picked Author',
			)
		);

		$entry = WPCOM_Liveblog_Entry::insert(
			$this->build_entry_args(
				array(
					'user'      => get_userdata( $inserter_id ),
					'author_id' => $author_id,
				)
			)
		);

		$comment = get_comment( $entry->get_id() );
		$this->assertEquals( $author_id, (int) $comment->user_id );
		$this->assertEquals( 'Picked Author', $comment->comment_author );
	}

	/**
	 * `author_id` pointing at a user without `edit_posts` (e.g. a
	 * subscriber) must be rejected silently and the entry must remain
	 * attributed to the inserting user. Otherwise an editor could spoof
	 * arbitrary site users — including subscribers, leaking their email —
	 * through a pure server-side input the autocomplete UI would never have
	 * suggested.
	 */
	public function test_insert_with_author_id_for_subscriber_keeps_inserter_as_author(): void {
		$inserter_id   = self::factory()->user->create(
			array(
				'role'         => 'editor',
				'display_name' => 'Real Editor',
			)
		);
		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$entry = WPCOM_Liveblog_Entry::insert(
			$this->build_entry_args(
				array(
					'user'      => get_userdata( $inserter_id ),
					'author_id' => $subscriber_id,
				)
			)
		);

		$comment = get_comment( $entry->get_id() );
		$this->assertEquals( $inserter_id, (int) $comment->user_id );
		$this->assertEquals( 'Real Editor', $comment->comment_author );
	}

	/**
	 * `contributor_ids` containing users without `edit_posts` are dropped
	 * before they are persisted to comment meta. The contributor picker
	 * surfaces only `edit_posts` users; the back end must not accept ids
	 * outside that set.
	 */
	public function test_insert_with_contributor_ids_filters_out_subscribers(): void {
		$inserter_id     = self::factory()->user->create( array( 'role' => 'editor' ) );
		$valid_author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$subscriber_id   = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$entry = WPCOM_Liveblog_Entry::insert(
			$this->build_entry_args(
				array(
					'user'            => get_userdata( $inserter_id ),
					'contributor_ids' => array( $valid_author_id, $subscriber_id ),
				)
			)
		);

		$stored = get_comment_meta( $entry->get_id(), 'liveblog_contributors', true );

		$this->assertEquals( array( $valid_author_id ), $stored );
	}

	/**
	 * A new entry posted with an empty author field hides its authors. The
	 * comment still falls back to the inserting user, because a comment must
	 * have one, but that user is not shown as the entry's author.
	 */
	public function test_insert_without_author_id_hides_authors(): void {
		$entry = $this->insert_entry( array( 'author_id' => false ) );

		$this->assertSame( array(), WPCOM_Liveblog_Entry::get_authors( $entry->get_id() ) );
	}

	/**
	 * Clearing the author field on an existing entry hides its authors.
	 */
	public function test_update_without_author_id_hides_authors(): void {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$entry     = $this->insert_entry( array( 'author_id' => $author_id ) );

		WPCOM_Liveblog_Entry::update(
			$this->build_entry_args(
				array(
					'entry_id'  => $entry->get_id(),
					'author_id' => false,
				)
			)
		);

		$this->assertSame( array(), WPCOM_Liveblog_Entry::get_authors( $entry->get_id() ) );
	}

	/**
	 * A new entry posted with an author shows that author.
	 */
	public function test_insert_with_author_id_shows_author(): void {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$entry     = $this->insert_entry( array( 'author_id' => $author_id ) );

		$authors = WPCOM_Liveblog_Entry::get_authors( $entry->get_id() );

		$this->assertCount( 1, $authors );
		$this->assertSame( $author_id, $authors[0]['id'] );
	}

	/**
	 * An entry with hidden authors must not identify the user it is stored as
	 * through its CSS classes, avatar or author link, whether the authors were
	 * hidden on insert or by a later update, or the entry has been deleted.
	 */
	public function test_hidden_authors_are_not_identified_by_entry_fields(): void {
		$user    = self::factory()->user->create_and_get(
			array(
				'role'          => 'author',
				'user_nicename' => 'jane-reporter',
				'display_name'  => 'Jane Reporter',
			)
		);
		$post_id = self::factory()->post->create( array( 'post_author' => $user->ID ) );
		$args    = array(
			'post_id' => $post_id,
			'user'    => $user,
		);

		$inserted = $this->insert_entry( $args );
		$visible  = $this->insert_entry( array_merge( $args, array( 'author_id' => $user->ID ) ) );

		// Control: the same user is identified while the authors are shown.
		$this->assertStringContainsString( 'byuser comment-author-jane-reporter bypostauthor', $visible->for_json()->css_classes );
		$fields = $visible->get_fields_for_render();
		$this->assertStringContainsString( 'comment-author-jane-reporter', $fields['css_classes'] );
		$this->assertStringContainsString( '<img', $fields['avatar_img'] );
		$this->assertStringContainsString( 'Jane Reporter', $fields['author_link'] );

		$target  = array_merge( $args, array( 'entry_id' => $visible->get_id() ) );
		$updated = WPCOM_Liveblog_Entry::update( $this->build_entry_args( $target ) );
		$this->assert_entry_does_not_identify_user( $inserted );
		$this->assert_entry_does_not_identify_user( $updated );

		$deleted = WPCOM_Liveblog_Entry::delete( $this->build_entry_args( $target ) );
		$this->assert_entry_does_not_identify_user( $deleted );
	}

	/**
	 * Assert that neither set of entry fields identifies the entry's user.
	 *
	 * @param WPCOM_Liveblog_Entry $entry The entry to check.
	 */
	private function assert_entry_does_not_identify_user( WPCOM_Liveblog_Entry $entry ): void {
		$fields = $entry->get_fields_for_render();

		foreach ( array( $entry->for_json()->css_classes, $fields['css_classes'] ) as $css_classes ) {
			$this->assertDoesNotMatchRegularExpression( '/comment-author-|byuser|bypostauthor/', $css_classes );
			$this->assertStringContainsString( 'liveblog-entry', $css_classes );
		}
		$this->assertSame( '', $fields['avatar_img'] );
		$this->assertSame( '', $fields['author_link'] );
	}

	/**
	 * Set liveblog hook fired global.
	 */
	public static function set_liveblog_hook_fired(): void {
		$GLOBALS['liveblog_hook_fired'] = true;
	}

	/**
	 * A read that rebuilds the entries cache while an update is in progress
	 * must not leave the cache holding the original entry's old content.
	 */
	public function test_update_clears_entries_cache_rebuilt_mid_write(): void {
		$entry = $this->insert_entry();
		$key   = 'liveblog_entries_asc_' . $entry->get_post_id();

		$rebuild = static function () use ( $entry ) {
			( new WPCOM_Liveblog_Entry_Query( $entry->get_post_id(), 'liveblog' ) )->get_all_entries_asc();
		};
		add_action( 'liveblog_update_entry', $rebuild );

		WPCOM_Liveblog_Entry::update(
			$this->build_entry_args(
				array(
					'entry_id' => $entry->get_id(),
					'content'  => 'updated',
				)
			)
		);
		remove_action( 'liveblog_update_entry', $rebuild );

		$this->assertFalse( wp_cache_get( $key, 'liveblog' ) );
	}

	/**
	 * A read that rebuilds the entries cache while a delete is in progress
	 * must not leave the deleted entry in the cache.
	 */
	public function test_delete_clears_entries_cache_rebuilt_mid_write(): void {
		$entry = $this->insert_entry();
		$key   = 'liveblog_entries_asc_' . $entry->get_post_id();

		$rebuild = static function () use ( $entry ) {
			( new WPCOM_Liveblog_Entry_Query( $entry->get_post_id(), 'liveblog' ) )->get_all_entries_asc();
		};
		add_action( 'liveblog_delete_entry', $rebuild );

		WPCOM_Liveblog_Entry::delete( $this->build_entry_args( array( 'entry_id' => $entry->get_id() ) ) );
		remove_action( 'liveblog_delete_entry', $rebuild );

		$this->assertFalse( wp_cache_get( $key, 'liveblog' ) );
	}

	/**
	 * Insert a liveblog entry.
	 *
	 * @param array $args Arguments for entry.
	 * @return WPCOM_Liveblog_Entry
	 */
	private function insert_entry( array $args = array() ): WPCOM_Liveblog_Entry {
		$entry = WPCOM_Liveblog_Entry::insert( $this->build_entry_args( $args ) );
		return $entry;
	}

	/**
	 * Build entry args.
	 *
	 * @param array $args Arguments to merge.
	 * @return array
	 */
	private function build_entry_args( array $args = array() ): array {
		$user     = self::factory()->user->create_and_get();
		$defaults = array(
			'post_id' => 1,
			'content' => 'baba',
			'user'    => $user,
		);
		return array_merge( $defaults, $args );
	}

	/**
	 * Test that get_comment_date_gmt returns correct Unix timestamp.
	 *
	 * This tests the timezone fix where mysql2date() was replaced with
	 * DateTimeImmutable to avoid timezone conversion issues.
	 */
	public function test_get_comment_date_gmt_returns_correct_unix_timestamp(): void {
		// Create a comment with a known GMT date.
		$gmt_date = '2024-06-15 14:30:00';
		$comment  = self::factory()->comment->create_and_get(
			array(
				'comment_date_gmt' => $gmt_date,
			)
		);

		$entry = new WPCOM_Liveblog_Entry( $comment );

		// Get the Unix timestamp.
		$timestamp = $entry->get_comment_date_gmt( 'U', $comment->comment_ID );

		// The expected timestamp for 2024-06-15 14:30:00 UTC.
		$expected = ( new \DateTimeImmutable( $gmt_date, new \DateTimeZone( 'UTC' ) ) )->getTimestamp();

		$this->assertEquals( $expected, $timestamp );
	}

	/**
	 * Test that get_comment_date_gmt with 'G' format returns correct timestamp.
	 */
	public function test_get_comment_date_gmt_with_g_format_returns_correct_timestamp(): void {
		$gmt_date = '2024-12-25 08:00:00';
		$comment  = self::factory()->comment->create_and_get(
			array(
				'comment_date_gmt' => $gmt_date,
			)
		);

		$entry     = new WPCOM_Liveblog_Entry( $comment );
		$timestamp = $entry->get_comment_date_gmt( 'G', $comment->comment_ID );

		$expected = ( new \DateTimeImmutable( $gmt_date, new \DateTimeZone( 'UTC' ) ) )->getTimestamp();

		$this->assertEquals( $expected, $timestamp );
	}

	/**
	 * Test that get_comment_date_gmt falls back to mysql2date when date is empty.
	 *
	 * Regression test for https://github.com/Automattic/liveblog/pull/829 — an empty
	 * comment_date_gmt caused a fatal error when passed to
	 * DateTimeImmutable::createFromFormat(). The DB schema coerces empty values
	 * back to '0000-00-00 00:00:00', so the scenario is forced via the get_comment
	 * filter instead.
	 */
	public function test_get_comment_date_gmt_falls_back_when_date_is_empty(): void {
		$comment    = self::factory()->comment->create_and_get();
		$comment_id = (int) $comment->comment_ID;

		$blank_date = function ( $fetched ) use ( $comment_id ) {
			if ( $fetched && (int) $fetched->comment_ID === $comment_id ) {
				$fetched->comment_date_gmt = '';
			}
			return $fetched;
		};
		add_filter( 'get_comment', $blank_date );

		try {
			// The important assertion is that this does not fatal. mysql2date() returns
			// false for an empty input.
			$timestamp = ( new WPCOM_Liveblog_Entry( get_comment( $comment_id ) ) )
				->get_comment_date_gmt( 'U', $comment_id );

			$this->assertFalse( $timestamp );
		} finally {
			remove_filter( 'get_comment', $blank_date );
		}
	}

	/**
	 * A delete entry whose original comment has been removed for good (for example
	 * after the comment trash is emptied) must still report an integer entry_time.
	 *
	 * @see https://github.com/Automattic/liveblog/issues/859
	 */
	public function test_for_json_entry_time_uses_delete_entry_date_when_original_is_gone(): void {
		$entry        = $this->insert_entry();
		$delete_entry = WPCOM_Liveblog_Entry::delete( $this->build_entry_args( array( 'entry_id' => $entry->get_id() ) ) );

		// Simulate the trash being emptied.
		wp_delete_comment( $entry->get_id(), true );
		$this->assertNull( get_comment( $entry->get_id() ) );

		$json     = $delete_entry->for_json();
		$expected = ( new \DateTimeImmutable( get_comment( $delete_entry->get_id() )->comment_date_gmt, new \DateTimeZone( 'UTC' ) ) )->getTimestamp();

		$this->assertSame( 'delete', $json->type );
		$this->assertSame( $expected, $json->entry_time );
	}

	/**
	 * Test that get_comment_date_gmt still works with other formats.
	 */
	public function test_get_comment_date_gmt_with_date_format_returns_formatted_string(): void {
		$gmt_date = '2024-06-15 14:30:00';
		$comment  = self::factory()->comment->create_and_get(
			array(
				'comment_date_gmt' => $gmt_date,
			)
		);

		$entry = new WPCOM_Liveblog_Entry( $comment );
		$date  = $entry->get_comment_date_gmt( 'Y-m-d', $comment->comment_ID );

		$this->assertEquals( '2024-06-15', $date );
	}

	/**
	 * Test that filter_image_attributes preserves src, alt and dimensions by default.
	 */
	public function test_filter_image_attributes_default(): void {
		$content  = '<p>Text</p><img src="test.jpg" alt="Test" class="wp-image" width="100" height="50" data-id="123">';
		$filtered = WPCOM_Liveblog_Entry::filter_image_attributes( $content );

		$this->assertStringContainsString( 'src="test.jpg"', $filtered );
		$this->assertStringContainsString( 'alt="Test"', $filtered );
		$this->assertStringContainsString( 'width="100"', $filtered );
		$this->assertStringContainsString( 'height="50"', $filtered );
		$this->assertStringNotContainsString( 'class=', $filtered );
		$this->assertStringNotContainsString( 'data-id=', $filtered );
		$this->assertStringContainsString( '<p>Text</p>', $filtered );
	}

	/**
	 * Test that filter_image_attributes allows additional attributes via filter.
	 */
	public function test_filter_image_attributes_with_filter(): void {
		add_filter(
			'liveblog_image_allowed_attributes',
			function ( $attrs ) {
				return array_merge( $attrs, array( 'class' ) );
			}
		);

		$content  = '<img src="test.jpg" alt="Test" class="wp-image" width="100" height="50" data-id="123">';
		$filtered = WPCOM_Liveblog_Entry::filter_image_attributes( $content );

		$this->assertStringContainsString( 'src="test.jpg"', $filtered );
		$this->assertStringContainsString( 'alt="Test"', $filtered );
		$this->assertStringContainsString( 'class="wp-image"', $filtered );
		$this->assertStringContainsString( 'width="100"', $filtered );
		$this->assertStringContainsString( 'height="50"', $filtered );
		$this->assertStringNotContainsString( 'data-id=', $filtered );

		remove_all_filters( 'liveblog_image_allowed_attributes' );
	}

	/**
	 * Test that filter_image_attributes supports wildcard patterns.
	 */
	public function test_filter_image_attributes_with_wildcard_pattern(): void {
		add_filter(
			'liveblog_image_allowed_attributes',
			function () {
				return array( 'src', 'alt', 'data-*' );
			}
		);

		$content  = '<img src="test.jpg" alt="Test" class="wp-image" data-id="123" data-size="large">';
		$filtered = WPCOM_Liveblog_Entry::filter_image_attributes( $content );

		$this->assertStringContainsString( 'src="test.jpg"', $filtered );
		$this->assertStringContainsString( 'alt="Test"', $filtered );
		$this->assertStringContainsString( 'data-id="123"', $filtered );
		$this->assertStringContainsString( 'data-size="large"', $filtered );
		$this->assertStringNotContainsString( 'class=', $filtered );

		remove_all_filters( 'liveblog_image_allowed_attributes' );
	}

	/**
	 * Test that filter_image_attributes allows all attributes with wildcard.
	 */
	public function test_filter_image_attributes_allow_all(): void {
		add_filter( 'liveblog_image_allowed_attributes', fn() => array( '*' ) );

		$content  = '<img src="test.jpg" alt="Test" class="wp-image" width="100" data-id="123">';
		$filtered = WPCOM_Liveblog_Entry::filter_image_attributes( $content );

		// Content should be unchanged.
		$this->assertEquals( $content, $filtered );

		remove_all_filters( 'liveblog_image_allowed_attributes' );
	}

	/**
	 * Test that filter_image_attributes handles multiple images.
	 */
	public function test_filter_image_attributes_multiple_images(): void {
		$content  = '<img src="one.jpg" alt="One" class="first"><p>Text</p><img src="two.jpg" alt="Two" width="200">';
		$filtered = WPCOM_Liveblog_Entry::filter_image_attributes( $content );

		$this->assertStringContainsString( 'src="one.jpg"', $filtered );
		$this->assertStringContainsString( 'alt="One"', $filtered );
		$this->assertStringContainsString( 'src="two.jpg"', $filtered );
		$this->assertStringContainsString( 'alt="Two"', $filtered );
		$this->assertStringContainsString( 'width="200"', $filtered );
		$this->assertStringNotContainsString( 'class=', $filtered );
	}

	/**
	 * Test that sites can still drop dimensions via the filter.
	 */
	public function test_filter_image_attributes_can_remove_dimensions(): void {
		add_filter( 'liveblog_image_allowed_attributes', fn() => array( 'src', 'alt' ) );

		$filtered = WPCOM_Liveblog_Entry::filter_image_attributes( '<img src="test.jpg" alt="Test" width="100" height="50">' );

		$this->assertSame( '<img src="test.jpg" alt="Test">', $filtered );

		remove_all_filters( 'liveblog_image_allowed_attributes' );
	}

	/**
	 * Create and get a comment with replaces meta.
	 *
	 * @param int   $replaces The replaces value.
	 * @param array $args     Arguments for comment.
	 * @return object
	 */
	private function create_and_get_comment_with_replaces( int $replaces, array $args = array() ): object {
		$comment = self::factory()->comment->create_and_get( $args );
		add_comment_meta( $comment->comment_ID, WPCOM_Liveblog_Entry::REPLACES_META_KEY, $replaces );
		return $comment;
	}
}
