<?php
/**
 * Integration tests for the main Liveblog class.
 *
 * @package Automattic\Liveblog\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\Liveblog\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;
use WPCOM_Liveblog;

/**
 * Liveblog integration test case.
 */
final class LiveblogTest extends TestCase {

	/**
	 * Reset the shared static post context mutated by the password-gate tests so
	 * it cannot bleed into other cases.
	 */
	public function tear_down(): void {
		WPCOM_Liveblog::$post_id = null;
		parent::tear_down();
	}

	/**
	 * Test that liveblog meta is protected.
	 */
	public function test_protected_liveblog_meta_should_return_true(): void {
		$this->assertTrue( is_protected_meta( WPCOM_Liveblog::KEY ) );
	}

	/**
	 * An Author who owns the post is permitted to edit its liveblog.
	 */
	public function test_current_user_can_edit_liveblog_for_post_allows_post_owner(): void {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );

		wp_set_current_user( $author_id );

		$this->assertTrue( WPCOM_Liveblog::current_user_can_edit_liveblog_for_post( $post_id ) );
	}

	/**
	 * An Author who does not own the post cannot edit its liveblog, even when
	 * they hold a global capability such as `publish_posts`.
	 */
	public function test_current_user_can_edit_liveblog_for_post_denies_non_owner_author(): void {
		$owner_id  = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $owner_id ) );
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );

		wp_set_current_user( $author_id );

		$this->assertFalse( WPCOM_Liveblog::current_user_can_edit_liveblog_for_post( $post_id ) );
	}

	/**
	 * Editors hold `edit_others_posts` and may edit any post's liveblog.
	 */
	public function test_current_user_can_edit_liveblog_for_post_allows_editor_on_others_post(): void {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );

		wp_set_current_user( $editor_id );

		$this->assertTrue( WPCOM_Liveblog::current_user_can_edit_liveblog_for_post( $post_id ) );
	}

	/**
	 * The check is capability-driven, not role-driven: a user without
	 * `edit_others_posts` is denied write access to another user's liveblog,
	 * even if they hold the Editor role by name.
	 *
	 * This protects against drift if a site customises the default role caps —
	 * the fix follows whatever WordPress maps `edit_post` to in the current
	 * environment, rather than hard-coding role names.
	 */
	public function test_current_user_can_edit_liveblog_for_post_follows_capability_not_role(): void {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );

		wp_set_current_user( $editor_id );

		// Baseline: a default Editor can edit another user's post.
		$this->assertTrue( WPCOM_Liveblog::current_user_can_edit_liveblog_for_post( $post_id ) );

		// Strip `edit_others_posts` from this user via the user_has_cap filter.
		// This is per-request and does not mutate the shared role definition.
		$strip_cap = static function ( $allcaps ) {
			unset( $allcaps['edit_others_posts'] );
			return $allcaps;
		};
		add_filter( 'user_has_cap', $strip_cap );

		try {
			$this->assertFalse( WPCOM_Liveblog::current_user_can_edit_liveblog_for_post( $post_id ) );
		} finally {
			remove_filter( 'user_has_cap', $strip_cap );
		}
	}

	/**
	 * Anonymous callers cannot edit liveblog content.
	 */
	public function test_current_user_can_edit_liveblog_for_post_denies_anonymous(): void {
		$post_id = self::factory()->post->create();

		wp_set_current_user( 0 );

		$this->assertFalse( WPCOM_Liveblog::current_user_can_edit_liveblog_for_post( $post_id ) );
	}

	/**
	 * A non-existent post cannot be edited regardless of capability.
	 */
	public function test_current_user_can_edit_liveblog_for_post_denies_missing_post(): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$this->assertFalse( WPCOM_Liveblog::current_user_can_edit_liveblog_for_post( 0 ) );
		$this->assertFalse( WPCOM_Liveblog::current_user_can_edit_liveblog_for_post( 999999 ) );
	}

	/**
	 * The `liveblog_current_user_can_edit_liveblog` filter can deny an otherwise
	 * permitted caller, preserving the existing extension point.
	 */
	public function test_current_user_can_edit_liveblog_for_post_filter_can_deny(): void {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id   = self::factory()->post->create();

		wp_set_current_user( $editor_id );

		add_filter( 'liveblog_current_user_can_edit_liveblog', '__return_false' );
		$result = WPCOM_Liveblog::current_user_can_edit_liveblog_for_post( $post_id );
		remove_filter( 'liveblog_current_user_can_edit_liveblog', '__return_false' );

		$this->assertFalse( $result );
	}

	/**
	 * A password-protected post must not disclose its liveblog entries through the
	 * legacy AJAX/permalink JSON read endpoints until the password is satisfied,
	 * while the self-authorising write endpoints stay reachable so authoring a
	 * protected post's liveblog still works.
	 *
	 * Covers GHSA-w34c-54x5-vm9p (CWE-862 / CWE-200, legacy read-path disclosure).
	 */
	public function test_password_gate_denies_legacy_reads_for_password_protected_post(): void {
		WPCOM_Liveblog::$post_id = $this->create_liveblog_post( array( 'post_password' => 'secret-w34c' ) );

		foreach ( array( 'ajax_entries_between', 'ajax_single_entry', 'ajax_lazyload_entries', 'ajax_unknown' ) as $method ) {
			$this->assertFalse(
				WPCOM_Liveblog::ajax_request_passes_password_gate( $method ),
				sprintf( '%s must be blocked on a password-protected post', $method )
			);
		}

		foreach ( array( 'ajax_crud_entry', 'ajax_preview_entry' ) as $method ) {
			$this->assertTrue(
				WPCOM_Liveblog::ajax_request_passes_password_gate( $method ),
				sprintf( '%s self-authorises and must remain reachable', $method )
			);
		}
	}

	/**
	 * Once the post password requirement is satisfied for the request, the legacy
	 * read endpoints are permitted again. The `post_password_required` filter
	 * stands in for a visitor who has supplied the correct password (the same
	 * mechanism WordPress core consults), keeping the test independent of
	 * cookie-hashing internals.
	 */
	public function test_password_gate_allows_legacy_reads_once_password_satisfied(): void {
		WPCOM_Liveblog::$post_id = $this->create_liveblog_post( array( 'post_password' => 'secret-w34c' ) );

		add_filter( 'post_password_required', '__return_false' );

		try {
			$this->assertTrue( WPCOM_Liveblog::ajax_request_passes_password_gate( 'ajax_entries_between' ) );
			$this->assertTrue( WPCOM_Liveblog::ajax_request_passes_password_gate( 'ajax_single_entry' ) );
			$this->assertTrue( WPCOM_Liveblog::ajax_request_passes_password_gate( 'ajax_lazyload_entries' ) );
		} finally {
			remove_filter( 'post_password_required', '__return_false' );
		}
	}

	/**
	 * A liveblog post with no password is unaffected: the legacy read endpoints
	 * remain reachable, so the fix does not regress ordinary public liveblogs.
	 */
	public function test_password_gate_allows_legacy_reads_for_unprotected_post(): void {
		WPCOM_Liveblog::$post_id = $this->create_liveblog_post();

		$this->assertTrue( WPCOM_Liveblog::ajax_request_passes_password_gate( 'ajax_entries_between' ) );
		$this->assertTrue( WPCOM_Liveblog::ajax_request_passes_password_gate( 'ajax_single_entry' ) );
		$this->assertTrue( WPCOM_Liveblog::ajax_request_passes_password_gate( 'ajax_lazyload_entries' ) );
	}

	/**
	 * A legacy endpoint request must leave the entries cache alone. Anyone can
	 * send one, so clearing the cache here let any visitor force a full
	 * rebuild on every request.
	 */
	public function test_legacy_request_keeps_entries_cache(): void {
		WPCOM_Liveblog::$post_id = $this->create_liveblog_post();
		$key                     = 'liveblog_entries_asc_' . WPCOM_Liveblog::$post_id;
		wp_cache_set( $key, array( 'cached' ), 'liveblog' );
		set_query_var( WPCOM_Liveblog::URL_ENDPOINT, '1/2' );

		// Stop before the handler sends its response and exits.
		$stop = static function () {
			throw new \RuntimeException( 'dispatched' );
		};
		add_action( 'liveblog_ajax_request', $stop );

		$method = new \ReflectionMethod( WPCOM_Liveblog::class, 'handle_ajax_request' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		try {
			$method->invoke( null );
			$this->fail( 'The legacy request was not dispatched.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'dispatched', $e->getMessage() );
		} finally {
			remove_action( 'liveblog_ajax_request', $stop );
			set_query_var( WPCOM_Liveblog::URL_ENDPOINT, '' );
		}

		$this->assertSame( array( 'cached' ), wp_cache_get( $key, 'liveblog' ) );
	}

	/**
	 * The legacy crud endpoint must return the saved entry as JSON. It used to
	 * save the entry and then fatal by calling for_json() on the array
	 * do_crud_entry() had already built.
	 */
	public function test_legacy_crud_returns_the_saved_entry(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		WPCOM_Liveblog::$post_id = $this->create_liveblog_post();

		$_POST['crud_action'] = 'insert';
		$_POST['content']     = 'Legacy crud entry';
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'wp_rest' );

		// Capture the response instead of letting json_return() exit.
		$response = null;
		$capture  = static function ( $args, $data ) use ( &$response ) {
			$response = $data;
			throw new \RuntimeException( 'responded' );
		};
		add_filter( 'liveblog_json_return_args', $capture, 10, 2 );

		try {
			WPCOM_Liveblog::ajax_crud_entry();
			$this->fail( 'The legacy crud endpoint sent no response.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'responded', $e->getMessage() );
		} finally {
			remove_filter( 'liveblog_json_return_args', $capture, 10 );
			unset( $_POST['crud_action'], $_POST['content'], $_REQUEST['_wpnonce'] );
		}

		$this->assertCount( 1, $response['entries'] );
		$this->assertStringContainsString( 'Legacy crud entry', $response['entries'][0]->content );
	}

	/**
	 * Create a published post with liveblog enabled and return its ID.
	 *
	 * @param array<string, mixed> $post_args Optional overrides for the created post.
	 * @return int The new post ID.
	 */
	private function create_liveblog_post( array $post_args = array() ): int {
		$post_id = self::factory()->post->create( $post_args );

		WPCOM_Liveblog::admin_set_liveblog_state_for_post( $post_id, 'enable', array( 'state' => 'enable' ) );

		return $post_id;
	}

	/**
	 * The front end uses page links unless a site opts in to load more.
	 */
	public function test_pagination_type_defaults_to_page(): void {
		$this->assertSame( 'page', WPCOM_Liveblog::get_pagination_type() );
	}

	/**
	 * The liveblog_pagination_type filter can switch to load more.
	 */
	public function test_pagination_type_filter_can_enable_load_more(): void {
		$load_more = static function () {
			return 'load-more';
		};
		add_filter( 'liveblog_pagination_type', $load_more );

		$this->assertSame( 'load-more', WPCOM_Liveblog::get_pagination_type() );

		remove_filter( 'liveblog_pagination_type', $load_more );
	}

	/**
	 * An unknown pagination type falls back to page links.
	 */
	public function test_pagination_type_falls_back_to_page_for_unknown_values(): void {
		$unknown = static function () {
			return 'infinite';
		};
		add_filter( 'liveblog_pagination_type', $unknown );

		$this->assertSame( 'page', WPCOM_Liveblog::get_pagination_type() );

		remove_filter( 'liveblog_pagination_type', $unknown );
	}
}
