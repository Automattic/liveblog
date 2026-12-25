<?php
/**
 * Tests for the Liveblog REST API.
 *
 * @package Automattic\Liveblog\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\Liveblog\Tests\Integration;

use ReflectionClass;
use Yoast\WPTestUtils\WPIntegration\TestCase;
use WP_Comment;
use WP_REST_Request;
use WPCOM_Liveblog;
use WPCOM_Liveblog_Entry;
use WPCOM_Liveblog_Entry_Extend;
use WPCOM_Liveblog_Entry_Extend_Feature_Authors;
use WPCOM_Liveblog_Entry_Extend_Feature_Hashtags;
use WPCOM_Liveblog_Entry_Key_Events;
use WPCOM_Liveblog_Entry_Query;
use WPCOM_Liveblog_Rest_Api;

/**
 * REST API test case.
 */
final class RestApiTest extends TestCase {

	private const ENDPOINT_BASE = '/liveblog/v1';

	/**
	 * REST server instance.
	 *
	 * @var SpyRestServer
	 */
	protected SpyRestServer $server;

	/**
	 * Set up before each test.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->reset_liveblog_state();

		global $wp_rest_server;
		$wp_rest_server = new SpyRestServer();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );
	}

	/**
	 * Reset WPCOM_Liveblog static state that leaks between requests.
	 *
	 * The private $entry_query is cached on first use and bound to whatever
	 * $post_id was current at that moment, so later requests against a
	 * different post would otherwise see zero entries via the stale query.
	 */
	private function reset_liveblog_state(): void {
		$reflection  = new ReflectionClass( WPCOM_Liveblog::class );
		$entry_query = $reflection->getProperty( 'entry_query' );
		if ( PHP_VERSION_ID < 80100 ) {
			$entry_query->setAccessible( true );
		}
		$entry_query->setValue( null, null );

		WPCOM_Liveblog::$post_id          = null;
		WPCOM_Liveblog::$is_rest_api_call = false;
	}

	/**
	 * Tear down after each test.
	 */
	public function tear_down(): void {
		$this->reset_liveblog_state();

		parent::tear_down();

		global $wp_rest_server;
		$wp_rest_server = null;
	}

	/**
	 * Test does the class load correctly.
	 *
	 * @covers \WPCOM_Liveblog_Rest_Api::load()
	 */
	public function test_does_the_class_load_correctly(): void {
		WPCOM_Liveblog_Rest_Api::load();
		$base = WPCOM_Liveblog_Rest_Api::$endpoint_base;

		$this->assertNotNull( $base );
		$this->assertTrue( is_string( $base ) );

		$hook_name = 'rest_api_init';
		global $wp_filter;

		$collection = $wp_filter[ $hook_name ];

		$test_array = array();

		foreach ( $collection as $value ) {
			$test_array = array_merge( $test_array, $value );
		}

		$this->assertArrayHasKey( 'WPCOM_Liveblog_Rest_Api::register_routes', $test_array );

		// Let's test the existing endpoint base. Should return the same one as above.
		$existing_endpoint_base = WPCOM_Liveblog_Rest_Api::build_endpoint_base();
		$this->assertSame( $base, $existing_endpoint_base );
	}

	/**
	 * Test does the non pretty endpoint build correctly.
	 *
	 * @covers \WPCOM_Liveblog_Rest_Api::build_endpoint_base()
	 */
	public function test_does_the_non_pretty_endpoint_build_correctly(): void {
		// If the endpoint is empty.
		WPCOM_Liveblog_Rest_Api::$endpoint_base = null;
		$api_namespace                          = 'liveblog/v1';

		// Non Pretty Permalink Structure.
		$base = WPCOM_Liveblog_Rest_Api::build_endpoint_base();

		// Assert we have a return.
		$this->assertNotNull( $base );

		// Now assert the return matches the expected return.
		$expected = home_url( '/?rest_route=/' . $api_namespace . '/' );

		$this->assertSame( $expected, $base );
	}

	/**
	 * Test does the pretty endpoint build correctly.
	 *
	 * @covers \WPCOM_Liveblog_Rest_Api::build_endpoint_base()
	 */
	public function test_does_the_pretty_endpoint_build_correctly(): void {
		// Empty the base so we can generate one.
		WPCOM_Liveblog_Rest_Api::$endpoint_base = null;

		// Let's define the known API namespace.
		$api_namespace = 'liveblog/v1';

		// Let's set a pretty URL Permalink Structure.
		update_option( 'permalink_structure', '/%year%/%monthnum%/%day%/%postname%/' );

		// Now lest fire the method again and see what we get as the method should now detect the new permalink structure and return the pretty endpoint.
		$base = WPCOM_Liveblog_Rest_Api::build_endpoint_base();

		// Let's make sure something is returned.
		$this->assertNotNull( $base );

		// Now assert the return matches the expected return.
		$expected = home_url( '/' . rest_get_url_prefix() . '/' . $api_namespace . '/' );

		$this->assertSame( $expected, $base );
	}

	/**
	 * Test for the expected array structure when getting entries.
	 */
	public function test_get_entries_by_time_not_empty_response_structure(): void {
		$this->setup_entry_test_state();

		$start_time = strtotime( '-1 hour' );
		$end_time   = strtotime( '+1 hour' );

		$entries = WPCOM_Liveblog::get_entries_by_time( $start_time, $end_time );

		$this->assertArrayHasKey( 'entries', $entries );
		$this->assertArrayHasKey( 'latest_timestamp', $entries );
	}

	/**
	 * Test for a non-empty response when getting entries.
	 */
	public function test_get_entries_by_time_not_empty(): void {
		$this->setup_entry_test_state();

		// A time window with entries.
		$start_time = strtotime( '-1 hour' );
		$end_time   = strtotime( '+1 hour' );

		$entries = WPCOM_Liveblog::get_entries_by_time( $start_time, $end_time );

		$this->assertNotEmpty( $entries['entries'] );
		$this->assertNotNull( $entries['latest_timestamp'] );
	}

	/**
	 * Test for an empty response when getting entries.
	 */
	public function test_get_entries_by_time_is_empty(): void {
		$this->setup_entry_test_state();

		// A time window without entries.
		$start_time = strtotime( '-2 hour' );
		$end_time   = strtotime( '-1 hour' );

		$entries = WPCOM_Liveblog::get_entries_by_time( $start_time, $end_time );

		$this->assertEmpty( $entries['entries'] );
		$this->assertNull( $entries['latest_timestamp'] );
	}

	/**
	 * A window holding more entries than the cap (100) renders only the oldest
	 * ones, so a client that fell behind catches up over successive polls.
	 */
	public function test_get_entries_by_time_caps_entries_to_oldest(): void {
		$inserted = $this->setup_entry_test_state( 101 );

		$entries = WPCOM_Liveblog::get_entries_by_time( 0, strtotime( '+1 hour' ) );

		$this->assertSame(
			array_map(
				static function ( $entry ) {
					return (int) $entry->get_id();
				},
				array_slice( $inserted, 0, 100 )
			),
			array_map( 'intval', wp_list_pluck( $entries['entries'], 'id' ) )
		);
		$this->assertSame( $inserted[99]->get_timestamp(), $entries['latest_timestamp'] );
	}

	/**
	 * A window within the cap still returns every entry.
	 */
	public function test_get_entries_by_time_returns_all_entries_under_cap(): void {
		$this->setup_entry_test_state( 3 );

		$entries = WPCOM_Liveblog::get_entries_by_time( strtotime( '-1 hour' ), strtotime( '+1 hour' ) );

		$this->assertCount( 3, $entries['entries'] );
	}

	/**
	 * Test that get_entries_paged returns entries sliced to the requested page.
	 */
	public function test_get_entries_paged_returns_requested_page(): void {
		// Default page size is 5, so 7 entries span 2 pages.
		$this->setup_entry_test_state( 7 );

		$page_one = WPCOM_Liveblog::get_entries_paged( 1 );

		$this->assertCount( 5, $page_one['entries'] );
		$this->assertSame( 1, $page_one['page'] );
		$this->assertSame( 2, $page_one['pages'] );
		$this->assertSame( 7, $page_one['total'] );

		$page_two = WPCOM_Liveblog::get_entries_paged( 2 );

		$this->assertCount( 2, $page_two['entries'] );
	}

	/**
	 * Test that get_entries_paged returns an empty result when there are no entries.
	 */
	public function test_get_entries_paged_is_empty(): void {
		$this->set_liveblog_vars();

		$result = WPCOM_Liveblog::get_entries_paged( 1 );

		$this->assertEmpty( $result['entries'] );
		$this->assertSame( 0, $result['total'] );
	}

	/**
	 * Test that get_entries_paged excludes entries removed via the delete CRUD action.
	 */
	public function test_get_entries_paged_excludes_deleted_entries(): void {
		$entries = $this->setup_entry_test_state( 3 );

		WPCOM_Liveblog::do_crud_entry( 'delete', $this->build_entry_args( array( 'entry_id' => $entries[0]->get_id() ) ) );

		$result = WPCOM_Liveblog::get_entries_paged( 1 );

		$this->assertSame( 2, $result['total'] );
	}

	/**
	 * Test for valid return values when getting a single entry.
	 */
	public function test_get_single_entry_not_empty(): void {
		$new_entry = $this->setup_entry_test_state();

		$entry = WPCOM_Liveblog::get_single_entry( $new_entry[0]->get_id() );

		$this->assertNotEmpty( $entry['entries'] );
		$this->assertIsInt( $entry['index'] );
		$this->assertIsInt( $entry['nextTimestamp'] );
		$this->assertIsInt( $entry['previousTimestamp'] );
	}

	/**
	 * Test for valid return values when getting a single entry that doesn't exist.
	 */
	public function test_get_single_entry_is_empty(): void {
		$this->setup_entry_test_state();

		$entry = WPCOM_Liveblog::get_single_entry( 1010 );

		$this->assertEmpty( $entry['entries'] );
	}

	/**
	 * Test for a non-empty response when getting entries for lazyloading.
	 */
	public function test_get_lazyload_entries_by_time_not_empty(): void {
		// Create multiple entries.
		$this->setup_entry_test_state( 3 );

		// A time window with entries.
		$max_timestamp = strtotime( '+1 day' );
		$min_timestamp = 0;

		$entries = WPCOM_Liveblog::get_lazyload_entries( $max_timestamp, $min_timestamp );

		$this->assertNotEmpty( $entries['entries'] );
		$this->assertIsInt( $entries['index'] );
	}

	/**
	 * Test for an empty response when getting entries for lazyloading.
	 */
	public function test_get_lazyload_entries_by_time_is_empty(): void {
		$this->setup_entry_test_state();

		// A time window without entries.
		$max_timestamp = strtotime( '-1 day' );
		$min_timestamp = 0;

		$entries = WPCOM_Liveblog::get_lazyload_entries( $max_timestamp, $min_timestamp );

		$this->assertEmpty( $entries['entries'] );
		$this->assertIsInt( $entries['index'] );
	}

	/**
	 * Test the insert CRUD action.
	 */
	public function test_crud_action_insert(): void {
		$user  = self::factory()->user->create_and_get();
		$args  = array( 'user' => $user );
		$entry = WPCOM_Liveblog::do_crud_entry( 'insert', $this->build_entry_args( $args ) );

		$this->assertIsArray( $entry );
		$this->assertNotEmpty( $entry['entries'] );
		$this->assertNull( $entry['latest_timestamp'] ); // Should this always be null?
	}

	/**
	 * Test the update CRUD action.
	 */
	public function test_crud_action_update(): void {
		$new_entry = $this->setup_entry_test_state();
		$args      = array(
			'entry_id' => $new_entry[0]->get_id(),
			'content'  => 'Updated Test Liveblog entry',
		);
		$entry     = WPCOM_Liveblog::do_crud_entry( 'update', $this->build_entry_args( $args ) );

		$this->assertIsArray( $entry );
		$this->assertNotEmpty( $entry['entries'] );
		$this->assertNull( $entry['latest_timestamp'] );
	}

	/**
	 * Test the delete CRUD action.
	 */
	public function test_crud_action_delete(): void {
		// First create an entry.
		$new_entry = $this->setup_entry_test_state();

		$this->assertIsArray( $new_entry );
		$this->assertInstanceOf( WPCOM_Liveblog_Entry::class, $new_entry[0] );

		$new_entry_id = $new_entry[0]->get_id();

		// Then delete it.
		$args = array( 'entry_id' => $new_entry_id );
		WPCOM_Liveblog::do_crud_entry( 'delete', $this->build_entry_args( $args ) );

		// Check that it was sent to the trash.
		$deleted_entry = get_comment( $new_entry_id );

		$this->assertEquals( 'trash', $deleted_entry->comment_approved );
	}

	/**
	 * Test the delete_key CRUD action.
	 */
	public function test_crud_action_delete_key(): void {
		// First create an entry with a key.
		$new_entry    = $this->setup_entry_test_state( 1, array( 'content' => 'Test Liveblog entry with /key' ) );
		$new_entry_id = $new_entry[0]->get_id();

		// Then delete the key.
		$args  = array( 'entry_id' => $new_entry_id );
		$entry = WPCOM_Liveblog::do_crud_entry( 'delete_key', $this->build_entry_args( $args ) );

		// $entry will be an instance of WP_Error if the entry didn't contain a key or there was another error.
		$this->assertNotInstanceOf( 'WP_Error', $entry );
	}

	/**
	 * Test getting a preview of an entry.
	 */
	public function test_preview_entry(): void {
		// Get entry preview.
		$preview = WPCOM_Liveblog::format_preview_entry( 'Test Liveblog entry with /key' );

		$this->assertIsArray( $preview );
		$this->assertNotEmpty( $preview['html'] );
	}

	/**
	 * Test getting list of authors from a string.
	 */
	public function test_get_authors(): void {
		// Get a list of authors.
		$liveblog_authors = new WPCOM_Liveblog_Entry_Extend_Feature_Authors();

		$authors_not_empty = $liveblog_authors->get_authors( 'adm' ); // Should return admin.
		$authors_is_empty  = $liveblog_authors->get_authors( 'fakeauthor' ); // Non-existent user.

		$this->assertIsArray( $authors_not_empty );
		$this->assertIsArray( $authors_is_empty );
		$this->assertNotEmpty( $authors_not_empty );
		$this->assertEmpty( $authors_is_empty );
	}

	/**
	 * Test getting list of hashtags from a string.
	 */
	public function test_get_hashtags(): void {
		// Get a list of hashtags.
		$liveblog_hashtags = new WPCOM_Liveblog_Entry_Extend_Feature_Hashtags();

		// Create a temporary hashtag.
		self::factory()->term->create(
			array(
				'name'     => 'coolhashtag',
				'taxonomy' => 'hashtags',
				'slug'     => 'coolhashtag',
			)
		);

		$hashtags_not_empty = $liveblog_hashtags->get_hashtag_terms( 'cool' ); // Should return coolhashtag.
		$hashtags_is_empty  = $liveblog_hashtags->get_hashtag_terms( 'fakehashtag' ); // Non-existent hashtag.

		$this->assertIsArray( $hashtags_not_empty );
		$this->assertIsArray( $hashtags_is_empty );
		$this->assertNotEmpty( $hashtags_not_empty );
		$this->assertEmpty( $hashtags_is_empty );
	}

	/**
	 * Test updating the state of a post for Liveblog.
	 */
	public function test_update_post_state(): void {
		// Create a test post.
		$post  = self::factory()->post->create_and_get();
		$state = 'enable';

		// Additional request variables used in the liveblog_admin_settings_update action.
		$request_vars = array(
			'state'                        => $state,
			'liveblog-key-template-name'   => 'list',
			'liveblog-key-template-format' => 'full',
			'liveblog-key-limit'           => '5',
		);

		// Save post state and return the metabox markup.
		$meta_box = WPCOM_Liveblog::admin_set_liveblog_state_for_post( $post->ID, $state, $request_vars );

		// TODO: Possibly test for something more specific.
		$this->assertIsString( $meta_box );
		$this->assertNotEmpty( $meta_box );
	}

	/**
	 * The public entries route renders at most 100 entries for an unbounded window.
	 */
	public function test_endpoint_get_entries_caps_entries(): void {
		$post_id = $this->create_liveblog_post();
		$this->insert_entries( 101, array( 'post_id' => $post_id ) );

		$request  = new WP_REST_Request( 'GET', self::ENDPOINT_BASE . '/' . $post_id . '/entries/0/' . strtotime( '+1 hour' ) );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertCount( 100, $response->get_data()['entries'] );
	}

	/**
	 * Integration test - Test accessing the get entries endpoint.
	 */
	public function test_endpoint_get_entries(): void {
		$post_id = $this->create_liveblog_post();
		$this->insert_entries( 1, array( 'post_id' => $post_id ) );

		// A time window with entries.
		$start_time = strtotime( '-1 hour' );
		$end_time   = strtotime( '+1 hour' );

		// Try to access the endpoint.
		$request  = new WP_REST_Request( 'GET', self::ENDPOINT_BASE . '/' . $post_id . '/entries/' . $start_time . '/' . $end_time );
		$response = $this->server->dispatch( $request );

		// Assert successful response.
		$this->assertEquals( 200, $response->get_status() );

		$entries = $response->get_data();

		// The array should contain 1 entry.
		$this->assertCount( 1, $entries['entries'] );
	}

	/**
	 * Integration test - Test accessing the crud endpoint with an insert action.
	 */
	public function test_endpoint_crud_action(): void {
		// Create an author and set as the current user.
		$author_id = $this->set_author_user();

		// Create a post owned by the author so the post-scoped permission check passes.
		$post_id = self::factory()->post->create( array( 'post_author' => $author_id ) );

		// The POST data to insert.
		$post_vars = $this->build_entry_args(
			array(
				'crud_action' => 'insert',
				'post_id'     => $post_id,
			)
		);

		// Try to access the endpoint and insert an entry.
		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $post_id . '/crud' );
		$request->add_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $post_vars ) );
		$response = $this->server->dispatch( $request );

		// Assert successful response.
		$this->assertEquals( 200, $response->get_status() );

		$entries = $response->get_data();

		// The array should contain the newly inserted entry.
		$this->assertCount( 1, $entries['entries'] );
	}

	/**
	 * Integration test - Test accessing the lazyload endpoint.
	 */
	public function test_endpoint_lazyload(): void {
		$post_id = $this->create_liveblog_post();
		$this->insert_entries( 1, array( 'post_id' => $post_id ) );

		// A time window with entries.
		$max_timestamp = strtotime( '+1 day' );
		$min_timestamp = 0;

		// Try to access the endpoint.
		$request  = new WP_REST_Request( 'GET', self::ENDPOINT_BASE . '/' . $post_id . '/lazyload/' . $max_timestamp . '/' . $min_timestamp );
		$response = $this->server->dispatch( $request );

		// Assert successful response.
		$this->assertEquals( 200, $response->get_status() );

		$entries = $response->get_data();

		// The array should contain 1 entry.
		$this->assertCount( 1, $entries['entries'] );
	}

	/**
	 * Integration test - Test accessing the get single entry endpoint.
	 */
	public function test_endpoint_get_single_entry(): void {
		$post_id     = $this->create_liveblog_post();
		$new_entries = $this->insert_entries( 1, array( 'post_id' => $post_id ) );

		// Try to access the endpoint.
		$request  = new WP_REST_Request( 'GET', self::ENDPOINT_BASE . '/' . $post_id . '/entry/' . $new_entries[0]->get_id() );
		$response = $this->server->dispatch( $request );

		// Assert successful response.
		$this->assertEquals( 200, $response->get_status() );

		$entries = $response->get_data();

		// The array should contain 1 entry.
		$this->assertCount( 1, $entries['entries'] );
	}

	/**
	 * Integration test - Test accessing the entry preview endpoint.
	 */
	public function test_endpoint_entry_preview(): void {
		// Create an author and set as the current user.
		$author_id = $this->set_author_user();

		// Create a post owned by the author so the post-scoped permission check passes.
		$post_id = self::factory()->post->create( array( 'post_author' => $author_id ) );

		// The POST data to preview.
		$post_vars = array( 'entry_content' => 'Test Liveblog entry with /key' );

		// Try to access the endpoint.
		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $post_id . '/preview' );
		$request->add_header( 'content-type', 'application/x-www-form-urlencoded' );
		$request->set_body_params( $post_vars );
		$response = $this->server->dispatch( $request );

		// Assert successful response.
		$this->assertEquals( 200, $response->get_status() );

		// The result should be an array with an "html" key.
		$this->assertArrayHasKey( 'html', $response->get_data() );
	}

	/**
	 * Integration test - Test accessing the get authors endpoint.
	 */
	public function test_endpoint_get_authors(): void {
		// Create an author and set as the current user.
		$author_id = $this->set_author_user();

		// Create a post owned by the author so the post-scoped permission check passes.
		$post_id = self::factory()->post->create( array( 'post_author' => $author_id ) );

		// Create 2 authors.
		self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Josh Smith',
			)
		);

		self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'John Doe',
			)
		);

		$request  = new WP_REST_Request( 'GET', self::ENDPOINT_BASE . '/' . $post_id . '/authors/jo' );
		$response = $this->server->dispatch( $request );

		// Assert successful response.
		$this->assertEquals( 200, $response->get_status() );

		// The array should contain 2 authors.
		$this->assertCount( 2, $response->get_data() );
	}

	/**
	 * Integration test - The authors endpoint must require edit_post on the
	 * supplied post. A user without that capability is denied even if they
	 * hold a global capability such as `publish_posts`.
	 */
	public function test_endpoint_get_authors_denies_user_without_edit_post(): void {
		// Author A owns the post.
		$post_owner_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id       = self::factory()->post->create( array( 'post_author' => $post_owner_id ) );

		// Author B is logged in and has `publish_posts` but no `edit_post` on
		// the post owned by Author A.
		$other_author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $other_author_id );

		$request  = new WP_REST_Request( 'GET', self::ENDPOINT_BASE . '/' . $post_id . '/authors/jo' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 403, $response->get_status() );
	}

	/**
	 * Integration test - Test accessing the get hashtags endpoint.
	 */
	public function test_endpoint_get_hashtags(): void {
		// Create an author and set as the current user.
		$author_id = $this->set_author_user();

		// Create a post owned by the author so the post-scoped permission check passes.
		$post_id = self::factory()->post->create( array( 'post_author' => $author_id ) );

		// Create 2 hashtags.
		self::factory()->term->create(
			array(
				'name'     => 'coolhashtag',
				'taxonomy' => 'hashtags',
				'slug'     => 'coolhashtag',
			)
		);
		self::factory()->term->create(
			array(
				'name'     => 'coolhashtag2',
				'taxonomy' => 'hashtags',
				'slug'     => 'coolhashtag2',
			)
		);

		$request  = new WP_REST_Request( 'GET', self::ENDPOINT_BASE . '/' . $post_id . '/hashtags/cool' );
		$response = $this->server->dispatch( $request );

		// Assert successful response.
		$this->assertEquals( 200, $response->get_status() );

		// The array should contain 2 authors.
		$this->assertCount( 2, $response->get_data() );
	}

	/**
	 * Integration test - The hashtags endpoint must require edit_post on the
	 * supplied post. A user without that capability is denied even if they
	 * hold a global capability such as `publish_posts`.
	 */
	public function test_endpoint_get_hashtags_denies_user_without_edit_post(): void {
		// Author A owns the post.
		$post_owner_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id       = self::factory()->post->create( array( 'post_author' => $post_owner_id ) );

		// Author B is logged in and has `publish_posts` but no `edit_post` on
		// the post owned by Author A.
		$other_author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $other_author_id );

		$request  = new WP_REST_Request( 'GET', self::ENDPOINT_BASE . '/' . $post_id . '/hashtags/cool' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 403, $response->get_status() );
	}

	/**
	 * Integration test - With the hashtags feature off, the hashtags endpoint
	 * isn't registered. It used to be registered anyway and returned a 500,
	 * because its taxonomy doesn't exist without the feature.
	 */
	public function test_endpoint_get_hashtags_is_not_registered_when_feature_is_off(): void {
		global $wp_rest_server, $wp_taxonomies;

		$features = new \ReflectionProperty( WPCOM_Liveblog_Entry_Extend::class, 'features' );
		if ( PHP_VERSION_ID < 80100 ) {
			$features->setAccessible( true );
		}
		$original_features = $features->getValue();
		$original_taxonomy = $wp_taxonomies['hashtags'];

		$features->setValue( null, array_diff( $original_features, array( 'hashtags' ) ) );
		unset( $wp_taxonomies['hashtags'] );

		try {
			$wp_rest_server = new SpyRestServer();
			do_action( 'rest_api_init' );

			wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
			$post_id  = self::factory()->post->create();
			$request  = new WP_REST_Request( 'GET', self::ENDPOINT_BASE . '/' . $post_id . '/hashtags/cool' );
			$response = $wp_rest_server->dispatch( $request );

			$this->assertSame( 404, $response->get_status() );
		} finally {
			$features->setValue( null, $original_features );
			$wp_taxonomies['hashtags'] = $original_taxonomy;
		}
	}

	/**
	 * Integration test - Test accessing the update post state endpoint.
	 */
	public function test_endpoint_update_post_state(): void {
		// Create an author and set as the current user.
		$author_id = $this->set_author_user();

		// Create a post owned by the author so the post-scoped permission check passes.
		$post = self::factory()->post->create_and_get( array( 'post_author' => $author_id ) );

		// The POST data.
		$post_vars = array(
			'state'           => 'enable',
			'template_name'   => 'list',
			'template_format' => 'full',
			'limit'           => '5',
		);

		// Try to access the endpoint.
		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $post->ID . '/post_state' );
		$request->add_header( 'content-type', 'application/x-www-form-urlencoded' );
		$request->set_body_params( $post_vars );
		$response = $this->server->dispatch( $request );

		// Assert successful response.
		$this->assertEquals( 200, $response->get_status() );

		// The result should be an non-empty string.
		$this->assertNotEmpty( $response->get_data() );
	}

	/**
	 * Integration test - Test accessing the update post state endpoint when not logged in as an author. Should be forbidden.
	 */
	public function test_endpoint_update_post_state_forbidden(): void {
		// Create a post.
		$post = self::factory()->post->create_and_get();

		// The POST data.
		$post_vars = array(
			'state'           => 'enable',
			'template_name'   => 'list',
			'template_format' => 'full',
			'limit'           => '5',
		);

		// Try to access the endpoint to set the post as a liveblog.
		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $post->ID . '/post_state' );
		$request->add_header( 'content-type', 'application/x-www-form-urlencoded' );
		$request->set_body_params( $post_vars );
		$response = $this->server->dispatch( $request );

		// Assert forbidden response.
		$this->assertTrue( $response->get_status() === 403 || $response->get_status() === 401 );
	}

	/**
	 * Integration test - Test inserting an entry when not logged in as an author. Should be forbidden.
	 */
	public function test_endpoint_crud_insert_forbidden(): void {
		// Create a liveblog post.
		$post_id = $this->create_liveblog_post();

		// The POST data to insert.
		$post_vars = $this->build_entry_args(
			array(
				'crud_action' => 'insert',
				'post_id'     => $post_id,
			)
		);

		// Try to access the endpoint and insert an entry.
		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $post_id . '/crud' );
		$request->add_header( 'content-type', 'application/x-www-form-urlencoded' );
		$request->set_body_params( $post_vars );
		$response = $this->server->dispatch( $request );

		// Assert forbidden response.
		$this->assertTrue( $response->get_status() === 403 || $response->get_status() === 401 );
	}

	/**
	 * Integration test - Test for a proper 404 not found status code when requesting a bad endpoint URL.
	 */
	public function test_endpoint_not_found(): void {
		// Try to access the endpoint.
		$request  = new WP_REST_Request( 'GET', self::ENDPOINT_BASE . '/bad/url' );
		$response = $this->server->dispatch( $request );

		// Assert not found response.
		$this->assertEquals( 404, $response->get_status() );
	}

	/**
	 * Integration test - Test accessing the entry preview endpoint without the required post data.
	 */
	public function test_endpoint_entry_preview_bad_request(): void {
		// The "entry_content" POST data is required for the preview endpoint.
		// Let's leave it out and expect a 400 bad request response.

		// Create an author and set as the current user so the post-scoped permission
		// check passes and the request is evaluated against argument validation.
		$author_id = $this->set_author_user();

		// Create a liveblog post owned by the author.
		$post_id = $this->create_liveblog_post( array( 'post_author' => $author_id ) );

		// Try to access the endpoint.
		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $post_id . '/preview' );
		$request->add_header( 'content-type', 'application/x-www-form-urlencoded' );
		$response = $this->server->dispatch( $request );

		// Assert bad request response.
		$this->assertEquals( 400, $response->get_status() );
	}

	/**
	 * Setup entry test state.
	 *
	 * @param int   $number_of_entries Number of entries to create.
	 * @param array $args              Arguments.
	 * @return array Array of entries.
	 */
	private function setup_entry_test_state( int $number_of_entries = 1, array $args = array() ): array {
		$entries = $this->insert_entries( $number_of_entries, $args );

		$this->set_liveblog_vars();

		return $entries;
	}

	/**
	 * Set liveblog vars.
	 */
	private function set_liveblog_vars(): void {
		WPCOM_Liveblog::$is_rest_api_call = true;
		WPCOM_Liveblog::$post_id          = 1;
	}

	/**
	 * Insert entries.
	 *
	 * @param int   $number_of_entries Number of entries to create.
	 * @param array $args              Arguments.
	 * @return array Array of entries.
	 */
	private function insert_entries( int $number_of_entries = 1, array $args = array() ): array {
		$entries = array();

		$user         = self::factory()->user->create_and_get();
		$args['user'] = $user;

		for ( $i = 0; $i < $number_of_entries; $i++ ) {
			$entries[] = WPCOM_Liveblog_Entry::insert( $this->build_entry_args( $args ) );
		}

		return $entries;
	}

	/**
	 * Build entry args.
	 *
	 * @param array $args Arguments.
	 * @return array Merged arguments.
	 */
	private function build_entry_args( array $args = array() ): array {
		$defaults = array(
			'post_id' => 1,
			'content' => 'Test Liveblog entry',
		);
		return array_merge( $defaults, $args );
	}

	/**
	 * Create an author and set it as the current user.
	 *
	 * @return int The new author's user ID.
	 */
	private function set_author_user(): int {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );

		wp_set_current_user( $author_id );

		return $author_id;
	}

	/**
	 * Create a new post and make it a liveblog.
	 *
	 * @param array $post_args Optional post arguments to override the defaults (e.g. post_status).
	 * @return int The ID of the new liveblog post.
	 */
	private function create_liveblog_post( array $post_args = array() ): int {
		// Create a new post.
		$post_id = self::factory()->post->create( $post_args );

		// Make the new post a liveblog.
		$state        = 'enable';
		$request_vars = array( 'state' => $state );
		WPCOM_Liveblog::admin_set_liveblog_state_for_post( $post_id, $state, $request_vars );

		return $post_id;
	}

	/**
	 * Public REST read routes must not serve the text of a deleted entry's edits.
	 *
	 * Covers VIPPLUG-521: the edit revisions of a deleted entry used to survive
	 * the delete, so the entries-by-time, lazyload and single-entry routes kept
	 * returning the edited text.
	 */
	public function test_rest_reads_serve_only_delete_marker_after_deleting_edited_entry(): void {
		$this->assert_rest_reads_serve_only_delete_marker( ...$this->create_deleted_edited_entry() );
	}

	/**
	 * Sites that deleted edited entries before the fix still store the orphaned
	 * edit revisions. The REST read routes must not serve those either.
	 */
	public function test_rest_reads_hide_orphaned_edit_revisions_left_by_earlier_deletes(): void {
		$this->assert_rest_reads_serve_only_delete_marker( ...$this->create_deleted_edited_entry( true ) );
	}

	/**
	 * Sites that deleted edited entries before the fix still store the orphaned
	 * edit revisions. The legacy read endpoints must not serve those either.
	 */
	public function test_legacy_reads_hide_orphaned_edit_revisions_left_by_earlier_deletes(): void {
		$this->assert_legacy_reads_serve_only_delete_marker( ...$this->create_deleted_edited_entry( true ) );
	}

	/**
	 * Key-event reads query by key meta, which the delete marker does not
	 * carry, so they must find the marker themselves to hide an orphaned edit
	 * of a deleted key event. Covers VIPPLUG-576.
	 */
	public function test_key_event_reads_hide_orphaned_edit_revisions_left_by_earlier_deletes(): void {
		list( $post_id, $revision_id ) = $this->create_deleted_edited_entry( true );
		add_comment_meta( (int) $revision_id, WPCOM_Liveblog_Entry_Key_Events::META_KEY, WPCOM_Liveblog_Entry_Key_Events::META_VALUE );

		$key_events = $this->server->dispatch( new WP_REST_Request( 'GET', self::ENDPOINT_BASE . '/' . $post_id . '/get-key-events/0' ) )->get_data();
		$this->assertNotContains( 'update', wp_list_pluck( $key_events, 'type' ), 'get-key-events should not serve an edit of the deleted key event.' );

		$query     = new WPCOM_Liveblog_Entry_Query( $post_id, WPCOM_Liveblog::KEY );
		$shortcode = $query->get_all(
			array(
				'meta_key'   => WPCOM_Liveblog_Entry_Key_Events::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => WPCOM_Liveblog_Entry_Key_Events::META_VALUE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$this->assertSame( array(), $shortcode, 'The key events shortcode and widget should not get the deleted key event.' );
		$this->assertNull( $query->get_by_id( $revision_id ), 'get_by_id() should not return an edit of a deleted entry.' );
	}

	/**
	 * Assert that the REST read routes serve only the delete marker.
	 *
	 * @param int    $post_id     The liveblog post ID.
	 * @param string $revision_id The comment ID of the deleted entry's edit revision.
	 */
	private function assert_rest_reads_serve_only_delete_marker( int $post_id, string $revision_id ): void {
		$base      = self::ENDPOINT_BASE . '/' . $post_id;
		$by_time   = $this->server->dispatch( new WP_REST_Request( 'GET', $base . '/entries/' . strtotime( '-1 hour' ) . '/' . strtotime( '+1 hour' ) ) )->get_data();
		$lazyload  = $this->server->dispatch( new WP_REST_Request( 'GET', $base . '/lazyload/' . strtotime( '+1 day' ) . '/0' ) )->get_data();
		$single    = $this->server->dispatch( new WP_REST_Request( 'GET', $base . '/entry/' . $revision_id ) )->get_data();
		$paged     = $this->server->dispatch( new WP_REST_Request( 'GET', $base . '/get-entries/1/0' ) )->get_data();
		$responses = compact( 'by_time', 'lazyload', 'single', 'paged' );

		$this->assert_only_delete_markers( $responses );
		$this->assertCount( 1, $by_time['entries'], 'Entries by time should hold only the delete marker.' );
		$this->assertSame( array(), $single['entries'], 'The edit revision should not be readable by ID.' );
	}

	/**
	 * The legacy permalink read endpoints must not serve the text of a deleted
	 * entry's edits either. They build their JSON with the same WPCOM_Liveblog
	 * methods that the ajax_* handlers pass to json_return().
	 */
	public function test_legacy_reads_serve_only_delete_marker_after_deleting_edited_entry(): void {
		$this->assert_legacy_reads_serve_only_delete_marker( ...$this->create_deleted_edited_entry() );
	}

	/**
	 * Assert that the legacy read endpoints serve only the delete marker.
	 *
	 * @param int    $post_id     The liveblog post ID.
	 * @param string $revision_id The comment ID of the deleted entry's edit revision.
	 */
	private function assert_legacy_reads_serve_only_delete_marker( int $post_id, string $revision_id ): void {
		WPCOM_Liveblog::$post_id = $post_id;

		$responses = array(
			'by_time'  => WPCOM_Liveblog::get_entries_by_time( strtotime( '-1 hour' ), strtotime( '+1 hour' ) ),
			'lazyload' => WPCOM_Liveblog::get_lazyload_entries( strtotime( '+1 day' ), 0 ),
			'single'   => WPCOM_Liveblog::get_single_entry( $revision_id ),
		);

		$this->assert_only_delete_markers( $responses );
		$this->assertCount( 1, $responses['by_time']['entries'], 'Entries by time should hold only the delete marker.' );
		$this->assertSame( array(), $responses['single']['entries'], 'The edit revision should not be readable by ID.' );
	}

	/**
	 * Create a liveblog post with one entry that was edited and then deleted.
	 *
	 * @param bool $keep_revision Recreate data from before the fix, where the
	 *                            delete left the edit revision in place.
	 * @return array{0: int, 1: string} The post ID and the edit revision's comment ID.
	 */
	private function create_deleted_edited_entry( bool $keep_revision = false ): array {
		$post_id = $this->create_liveblog_post();
		$user    = self::factory()->user->create_and_get();
		$entry   = $this->insert_entries( 1, array( 'post_id' => $post_id ) )[0];
		$args    = array(
			'post_id'  => $post_id,
			'entry_id' => $entry->get_id(),
			'user'     => $user,
		);

		$revision = WPCOM_Liveblog_Entry::update( array_merge( $args, array( 'content' => 'Edited text that was later deleted' ) ) );

		// Hide the revision from the orphan lookup, as the pre-fix query did.
		$hide_revision = static function ( $query ) use ( $revision ) {
			$query->query_vars['comment__not_in'] = array_merge( wp_parse_id_list( $query->query_vars['comment__not_in'] ), array( (int) $revision->get_id() ) );
		};
		if ( $keep_revision ) {
			add_action( 'pre_get_comments', $hide_revision );
		}
		WPCOM_Liveblog_Entry::delete( array_merge( $args, array( 'content' => '' ) ) );
		remove_action( 'pre_get_comments', $hide_revision );

		$this->assertSame( $keep_revision, get_comment( $revision->get_id() ) instanceof WP_Comment, 'The edit revision should survive only in pre-fix data.' );

		return array( $post_id, $revision->get_id() );
	}

	/**
	 * Assert that every entry in the read responses is an empty delete marker.
	 *
	 * @param array<string, array> $responses Read responses keyed by route name.
	 */
	private function assert_only_delete_markers( array $responses ): void {
		foreach ( $responses as $route => $response ) {
			foreach ( $response['entries'] as $entry ) {
				$this->assertSame( 'delete', $entry->type, "{$route} should not serve an edit of a deleted entry." );
				$this->assertSame( '', $entry->content, "{$route} should not serve the deleted text." );
			}
		}
	}

	/**
	 * Data provider for non-public liveblog posts.
	 *
	 * Each entry is a post_status that should not expose liveblog entries to anonymous
	 * callers of the public read endpoints.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function non_public_post_statuses(): array {
		return array(
			'draft'   => array( 'draft' ),
			'private' => array( 'private' ),
			'future'  => array( 'future' ),
			'trash'   => array( 'trash' ),
		);
	}

	/**
	 * Anonymous requests must not retrieve liveblog entries for non-public posts.
	 *
	 * Covers HackerOne reports #3683538 and #3615321 (CWE-639, IDOR).
	 *
	 * @dataProvider non_public_post_statuses
	 *
	 * @param string $post_status Post status to test.
	 */
	public function test_public_read_endpoints_deny_anonymous_for_non_public_posts( string $post_status ): void {
		// Create as a published liveblog post with entries, then transition to the target
		// status. This avoids WordPress rewriting the status during insert (e.g. future
		// posts with no future date, or liveblog enablement refusing non-publish states).
		$post_id = $this->create_liveblog_post();
		$entry   = $this->insert_entries( 1, array( 'post_id' => $post_id ) )[0];

		$update = array(
			'ID'          => $post_id,
			'post_status' => $post_status,
		);
		if ( 'future' === $post_status ) {
			$update['post_date']     = gmdate( 'Y-m-d H:i:s', strtotime( '+1 day' ) );
			$update['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', strtotime( '+1 day' ) );
		}
		wp_update_post( $update );

		foreach ( $this->public_read_urls_for_post( $post_id, (int) $entry->get_id() ) as $url ) {
			$response = $this->server->dispatch( new WP_REST_Request( 'GET', $url ) );

			$this->assertEquals(
				404,
				$response->get_status(),
				sprintf( 'Expected 404 on %s for post_status=%s', $url, $post_status )
			);
		}
	}

	/**
	 * Anonymous requests for a post that does not exist must receive a 404.
	 */
	public function test_public_read_endpoints_deny_anonymous_for_missing_post(): void {
		$missing_post_id = 999999;

		foreach ( $this->public_read_urls_for_post( $missing_post_id, 1 ) as $url ) {
			$response = $this->server->dispatch( new WP_REST_Request( 'GET', $url ) );
			$this->assertEquals( 404, $response->get_status(), sprintf( 'Expected 404 on %s', $url ) );
		}
	}

	/**
	 * Anonymous requests for a published post that is not a liveblog must receive a 404.
	 *
	 * This prevents the endpoints from being used as an oracle to distinguish liveblog
	 * posts from regular posts.
	 */
	public function test_public_read_endpoints_deny_anonymous_for_non_liveblog_post(): void {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		foreach ( $this->public_read_urls_for_post( $post_id, 1 ) as $url ) {
			$response = $this->server->dispatch( new WP_REST_Request( 'GET', $url ) );
			$this->assertEquals( 404, $response->get_status(), sprintf( 'Expected 404 on %s', $url ) );
		}
	}

	/**
	 * Anonymous requests must not retrieve liveblog entries for a password-protected post.
	 *
	 * A password-protected post keeps post_status = 'publish', so the status gate alone
	 * lets it through. Covers HackerOne report #3710276 (CWE-639/CWE-200, password
	 * boundary bypass via the public read routes).
	 */
	public function test_public_read_endpoints_deny_anonymous_for_password_protected_post(): void {
		$post_id = $this->create_liveblog_post( array( 'post_password' => 'secret-3710276' ) );
		$entry   = $this->insert_entries( 1, array( 'post_id' => $post_id ) )[0];

		foreach ( $this->public_read_urls_for_post( $post_id, (int) $entry->get_id() ) as $url ) {
			$response = $this->server->dispatch( new WP_REST_Request( 'GET', $url ) );

			$this->assertEquals(
				404,
				$response->get_status(),
				sprintf( 'Expected 404 on %s for a password-protected post', $url )
			);
		}
	}

	/**
	 * A logged-in subscriber must not read entries for a password-protected post.
	 *
	 * `read_post` resolves to the bare `read` capability for published posts, so a
	 * subscriber would bypass the password boundary if the gate relied on capability
	 * alone. Access must require the password, not merely being logged in.
	 */
	public function test_public_read_endpoints_deny_subscriber_for_password_protected_post(): void {
		$post_id = $this->create_liveblog_post( array( 'post_password' => 'secret-3710276' ) );
		$entry   = $this->insert_entries( 1, array( 'post_id' => $post_id ) )[0];

		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber_id );

		foreach ( $this->public_read_urls_for_post( $post_id, (int) $entry->get_id() ) as $url ) {
			$response = $this->server->dispatch( new WP_REST_Request( 'GET', $url ) );

			$this->assertEquals(
				404,
				$response->get_status(),
				sprintf( 'Expected 404 on %s for a logged-in subscriber without the password', $url )
			);
		}
	}

	/**
	 * Satisfying the post password requirement unlocks the public read routes.
	 *
	 * Confirms the gate does not permanently lock out legitimate readers once the password
	 * boundary is satisfied. The `post_password_required` filter stands in for a visitor who
	 * has supplied the correct password (the same mechanism WordPress core consults), which
	 * keeps the test independent of cookie-hashing internals. The permission callback is
	 * exercised directly so the assertion focuses on the gate rather than the route handler.
	 */
	public function test_can_read_liveblog_allows_when_password_satisfied(): void {
		$post_id = $this->create_liveblog_post( array( 'post_password' => 'secret-3710276' ) );
		$this->insert_entries( 1, array( 'post_id' => $post_id ) );

		// Without the password satisfied, the gate denies (404).
		$request = new WP_REST_Request( 'GET', self::ENDPOINT_BASE . '/' . $post_id . '/entry/1' );
		$request->set_url_params( array( 'post_id' => (string) $post_id ) );
		$this->assertWPError( WPCOM_Liveblog_Rest_Api::can_read_liveblog( $request ) );

		// With the password satisfied, the gate allows.
		add_filter( 'post_password_required', '__return_false' );
		$allowed = WPCOM_Liveblog_Rest_Api::can_read_liveblog( $request );
		remove_filter( 'post_password_required', '__return_false' );

		$this->assertTrue( $allowed );
	}

	/**
	 * An editor user can read liveblog entries on a draft post they have permission to read.
	 */
	public function test_public_read_endpoints_allow_editor_on_draft_post(): void {
		$post_id = $this->create_liveblog_post();
		$entry   = $this->insert_entries( 1, array( 'post_id' => $post_id ) )[0];
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'draft',
			)
		);

		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		$request  = new WP_REST_Request(
			'GET',
			self::ENDPOINT_BASE . '/' . $post_id . '/entries/' . strtotime( '-1 hour' ) . '/' . strtotime( '+1 hour' )
		);
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertCount( 1, $response->get_data()['entries'] );
	}

	/**
	 * The liveblog_rest_read_permission filter can override the default denial.
	 *
	 * Useful for headless setups that want to expose entries for drafts without granting
	 * `read_post` to the anonymous caller.
	 */
	public function test_liveblog_rest_read_permission_filter_can_allow(): void {
		$post_id = $this->create_liveblog_post();
		$this->insert_entries( 1, array( 'post_id' => $post_id ) );
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'draft',
			)
		);

		add_filter( 'liveblog_rest_read_permission', '__return_true' );

		$url      = self::ENDPOINT_BASE . '/' . $post_id . '/entries/' . strtotime( '-1 hour' ) . '/' . strtotime( '+1 hour' );
		$response = $this->server->dispatch( new WP_REST_Request( 'GET', $url ) );

		remove_filter( 'liveblog_rest_read_permission', '__return_true' );

		$this->assertEquals( 200, $response->get_status() );
	}

	/**
	 * An Author must not insert liveblog entries on a post owned by another user.
	 *
	 * Covers HackerOne report (CWE-285): the CRUD endpoint previously relied on the
	 * global `publish_posts` capability, which allowed an Author to tamper with
	 * another user's liveblog. The permission check is now scoped to `edit_post`
	 * on the target post.
	 */
	public function test_endpoint_crud_insert_denied_for_non_owner_author(): void {
		// Victim post owned by a different Author.
		$victim_author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$victim_post_id   = $this->create_liveblog_post( array( 'post_author' => $victim_author_id ) );

		// Attacker: a different Author.
		$this->set_author_user();

		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $victim_post_id . '/crud' );
		$request->add_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				$this->build_entry_args(
					array(
						'crud_action' => 'insert',
						'post_id'     => $victim_post_id,
						'content'     => 'Unauthorised attacker entry.',
					)
				)
			)
		);
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 403, $response->get_status() );
	}

	/**
	 * An Author must not delete a liveblog entry on a post owned by another user.
	 */
	public function test_endpoint_crud_delete_denied_for_non_owner_author(): void {
		$victim_author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$victim_post_id   = $this->create_liveblog_post( array( 'post_author' => $victim_author_id ) );
		$victim_entry     = $this->insert_entries( 1, array( 'post_id' => $victim_post_id ) )[0];

		$this->set_author_user();

		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $victim_post_id . '/crud' );
		$request->add_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'crud_action' => 'delete',
					'post_id'     => $victim_post_id,
					'entry_id'    => $victim_entry->get_id(),
				)
			)
		);
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 403, $response->get_status() );

		// Verify the entry is still present and not trashed.
		$comment = get_comment( $victim_entry->get_id() );
		$this->assertNotEquals( 'trash', $comment->comment_approved );
	}

	/**
	 * An Editor (who has `edit_others_posts`) may write to any liveblog post.
	 */
	public function test_endpoint_crud_insert_allowed_for_editor_on_others_post(): void {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );

		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $post_id . '/crud' );
		$request->add_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				$this->build_entry_args(
					array(
						'crud_action' => 'insert',
						'post_id'     => $post_id,
						'content'     => 'Editor intervention.',
					)
				)
			)
		);
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );
	}

	/**
	 * A JSON body `post_id` must not override the URL post_id for the permission
	 * check or the action target. An attacker cannot trick the endpoint into
	 * writing against a post different from the one authorised by the route.
	 */
	public function test_endpoint_crud_json_body_post_id_cannot_override_url(): void {
		// Victim post owned by another user.
		$victim_author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$victim_post_id   = $this->create_liveblog_post( array( 'post_author' => $victim_author_id ) );

		// Attacker with their own liveblog post.
		$attacker_id      = $this->set_author_user();
		$attacker_post_id = $this->create_liveblog_post( array( 'post_author' => $attacker_id ) );

		// URL path targets the attacker's own post (permission passes); JSON body tries
		// to redirect the write at the victim post.
		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $attacker_post_id . '/crud' );
		$request->add_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'crud_action' => 'insert',
					'post_id'     => $victim_post_id,
					'content'     => 'Body-override attacker entry.',
				)
			)
		);
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );

		$entries = $response->get_data()['entries'] ?? array();
		$this->assertNotEmpty( $entries, 'Expected an inserted entry in the response.' );

		$inserted = (array) $entries[0];

		// The inserted entry must be attached to the URL post, not the JSON body post.
		$comment = get_comment( $inserted['id'] );
		$this->assertEquals( (int) $attacker_post_id, (int) $comment->comment_post_ID );
		$this->assertNotEquals( (int) $victim_post_id, (int) $comment->comment_post_ID );
	}

	/**
	 * An Author authorised on their own liveblog must not update an entry that
	 * belongs to another user's post by supplying that entry's id in the body.
	 *
	 * Covers HackerOne report #3742849 (CWE-639 IDOR): an incomplete-fix
	 * follow-up to the 1.12.0 post-scoped authorisation. The permission check
	 * passes against the attacker-owned URL post, but the entry id must still be
	 * bound to that post before the update sink runs.
	 */
	public function test_endpoint_crud_update_denied_for_entry_on_another_post(): void {
		// Victim post (owned by another author) with a seeded entry.
		$victim_author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$victim_post_id   = $this->create_liveblog_post( array( 'post_author' => $victim_author_id ) );
		$victim_entry     = $this->insert_entries( 1, array( 'post_id' => $victim_post_id ) )[0];
		$victim_entry_id  = (int) $victim_entry->get_id();
		$original_content = get_comment( $victim_entry_id )->comment_content;

		// Attacker authorises against their own liveblog post.
		$attacker_id      = $this->set_author_user();
		$attacker_post_id = $this->create_liveblog_post( array( 'post_author' => $attacker_id ) );

		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $attacker_post_id . '/crud' );
		$request->add_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'crud_action' => 'update',
					'entry_id'    => $victim_entry_id,
					'content'     => 'Tampered by attacker.',
				)
			)
		);
		$response = $this->server->dispatch( $request );

		// The request must not succeed in mutating the victim entry.
		$this->assertNotEquals( 200, $response->get_status() );

		// The victim entry content is unchanged and it has not been replaced.
		$this->assertEquals( $original_content, get_comment( $victim_entry_id )->comment_content );
		$replacements = get_comments(
			array(
				'meta_key'   => WPCOM_Liveblog_Entry::REPLACES_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $victim_entry_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$this->assertEmpty( $replacements, 'No replacement entry should have been created for the victim entry.' );
	}

	/**
	 * An Author authorised on their own liveblog must not delete an entry that
	 * belongs to another user's post by supplying that entry's id in the body.
	 *
	 * Covers HackerOne report #3742849 (CWE-639 IDOR).
	 */
	public function test_endpoint_crud_delete_denied_for_entry_on_another_post(): void {
		$victim_author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$victim_post_id   = $this->create_liveblog_post( array( 'post_author' => $victim_author_id ) );
		$victim_entry     = $this->insert_entries( 1, array( 'post_id' => $victim_post_id ) )[0];
		$victim_entry_id  = (int) $victim_entry->get_id();

		$attacker_id      = $this->set_author_user();
		$attacker_post_id = $this->create_liveblog_post( array( 'post_author' => $attacker_id ) );

		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $attacker_post_id . '/crud' );
		$request->add_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'crud_action' => 'delete',
					'entry_id'    => $victim_entry_id,
				)
			)
		);
		$response = $this->server->dispatch( $request );

		$this->assertNotEquals( 200, $response->get_status() );

		// The victim entry must still be present and not trashed.
		$this->assertNotEquals( 'trash', get_comment( $victim_entry_id )->comment_approved );
	}

	/**
	 * The update_post_state route must be denied for an Author who does not own the post.
	 */
	public function test_endpoint_update_post_state_denied_for_non_owner_author(): void {
		$victim_author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$victim_post_id   = self::factory()->post->create( array( 'post_author' => $victim_author_id ) );

		$this->set_author_user();

		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $victim_post_id . '/post_state' );
		$request->add_header( 'content-type', 'application/x-www-form-urlencoded' );
		$request->set_body_params(
			array(
				'state'           => 'enable',
				'template_name'   => 'list',
				'template_format' => 'full',
				'limit'           => '5',
			)
		);
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 403, $response->get_status() );
	}

	/**
	 * A request body `post_id` must not override the URL post_id for the
	 * post_state route.
	 *
	 * The permission callback authorises against the URL post, so the state change
	 * must land on that post — never on a victim post supplied in the request body
	 * or query string. Covers a cross-post IDOR (CWE-639) analogous to HackerOne
	 * #3742849: an Author authorised on their own liveblog could otherwise enable,
	 * archive, or disable the liveblog on any post by passing its id in the body.
	 */
	public function test_endpoint_update_post_state_body_post_id_cannot_override_url(): void {
		// Victim post owned by another author, with an enabled liveblog.
		$victim_author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$victim_post_id   = $this->create_liveblog_post( array( 'post_author' => $victim_author_id ) );

		// Attacker authorises against their own enabled liveblog post.
		$attacker_id      = $this->set_author_user();
		$attacker_post_id = $this->create_liveblog_post( array( 'post_author' => $attacker_id ) );

		// URL path targets the attacker's own post (permission passes); the body
		// tries to redirect the state change at the victim post.
		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $attacker_post_id . '/post_state' );
		$request->add_header( 'content-type', 'application/x-www-form-urlencoded' );
		$request->set_body_params(
			array(
				'post_id'         => $victim_post_id,
				'state'           => 'archive',
				'template_name'   => 'list',
				'template_format' => 'full',
				'limit'           => '5',
			)
		);
		$response = $this->server->dispatch( $request );

		// The request is authorised against the attacker's own post, so it succeeds.
		$this->assertEquals( 200, $response->get_status() );

		// The victim's liveblog state is untouched (still 'enable', not 'archive').
		$this->assertEquals( 'enable', get_post_meta( $victim_post_id, WPCOM_Liveblog::KEY, true ) );

		// The state change landed on the URL post (the attacker's own post).
		$this->assertEquals( 'archive', get_post_meta( $attacker_post_id, WPCOM_Liveblog::KEY, true ) );
	}

	/**
	 * A non-string `content` value in the JSON body must be handled gracefully.
	 *
	 * The REST handlers read content straight from the decoded JSON body. An
	 * array value would otherwise reach wp_filter_post_kses() unscalarised and
	 * raise a PHP TypeError (HTTP 500) on PHP 8 (CWE-20). It must be coerced to a
	 * string and the request handled without a server error.
	 */
	public function test_endpoint_crud_insert_with_array_content_does_not_error(): void {
		$author_id = $this->set_author_user();
		$post_id   = $this->create_liveblog_post( array( 'post_author' => $author_id ) );

		$request = new WP_REST_Request( 'POST', self::ENDPOINT_BASE . '/' . $post_id . '/crud' );
		$request->add_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'crud_action' => 'insert',
					'content'     => array( '<p>array content</p>' ),
				)
			)
		);
		$response = $this->server->dispatch( $request );

		// The malformed content is coerced to a string rather than fatally
		// erroring; the insert succeeds with empty content.
		$this->assertEquals( 200, $response->get_status() );
	}

	/**
	 * Data provider for malformed `post_id` query values.
	 *
	 * Each value is a sprintf() pattern applied to the public post ID, so the
	 * value int-casts to that post but differs from it as a string. The array
	 * case is passed as a one-element array of that pattern.
	 *
	 * @return array<string, array{0: string|string[]}>
	 */
	public static function malformed_post_id_query_values(): array {
		return array(
			'space and digits' => array( '%d 3' ),
			'trailing newline' => array( "%d\n" ),
			'trailing tab'     => array( "%d\t" ),
			'decimal'          => array( '%d.3' ),
			'array'            => array( array( '%d' ) ),
		);
	}

	/**
	 * A query-string `post_id` must not reach the entries cache key on read routes.
	 *
	 * The read routes authorise the URL path post ID. A query `post_id` that
	 * int-casts to the same post but differs as a string (for example `<id> 3`)
	 * must not be used to build the `liveblog_entries_count_*` cache key: an
	 * object cache that strips whitespace from keys would map it onto another
	 * post's slot, letting an anonymous caller read or overwrite that slot.
	 *
	 * The whitespace-stripping cache is simulated by pre-seeding both the raw
	 * and the stripped keys with a draft liveblog's entries.
	 *
	 * @dataProvider malformed_post_id_query_values
	 *
	 * @param string|string[] $pattern Query value pattern for `post_id`.
	 */
	public function test_read_endpoints_ignore_query_post_id_for_cache_key( $pattern ): void {
		$public_id = $this->create_liveblog_post();
		$entry     = $this->insert_entries( 1, array( 'post_id' => $public_id ) )[0];

		$draft_id = $this->create_liveblog_post();
		$this->insert_entries(
			1,
			array(
				'post_id' => $draft_id,
				'content' => 'Draft liveblog entry',
			)
		);
		wp_update_post(
			array(
				'ID'          => $draft_id,
				'post_status' => 'draft',
			)
		);

		$query_value = is_array( $pattern )
			? array( sprintf( $pattern[0], $public_id ) )
			: sprintf( $pattern, $public_id );
		$raw_suffix  = is_array( $query_value ) ? 'Array' : $query_value;

		// Stripping trailing whitespace maps onto the public post's own slot,
		// which is harmless, so only seed keys that belong to no real post.
		$draft_entries = ( new \WPCOM_Liveblog_Entry_Query( $draft_id, WPCOM_Liveblog::KEY ) )->get( array( 'order' => 'ASC' ) );
		$seeded_keys   = array_diff(
			array_unique(
				array(
					WPCOM_Liveblog::KEY . '_entries_count_' . $raw_suffix,
					WPCOM_Liveblog::KEY . '_entries_count_' . preg_replace( '/\s+/', '', $raw_suffix ),
				)
			),
			array( WPCOM_Liveblog::KEY . '_entries_count_' . $public_id )
		);
		foreach ( $seeded_keys as $key ) {
			wp_cache_set( $key, $draft_entries, 'liveblog' );
		}

		wp_set_current_user( 0 );

		foreach ( $this->public_read_urls_for_post( $public_id, (int) $entry->get_id() ) as $url ) {
			$this->reset_liveblog_state();

			$request = new WP_REST_Request( 'GET', $url );
			$request->set_query_params( array( 'post_id' => $query_value ) );
			$response = $this->server->dispatch( $request );

			$this->assertSame( 200, $response->get_status(), $url );
			$this->assertSame( $public_id, WPCOM_Liveblog::$post_id, $url );
			$this->assertStringNotContainsString(
				'Draft liveblog entry',
				wp_json_encode( $response->get_data() ),
				$url . ' returned an entry from the draft liveblog.'
			);
		}

		$url     = self::ENDPOINT_BASE . '/' . $public_id . '/entries/' . strtotime( '-1 hour' ) . '/' . strtotime( '+1 hour' );
		$request = new WP_REST_Request( 'GET', $url );
		$request->set_query_params( array( 'post_id' => $query_value ) );
		$this->reset_liveblog_state();
		$entries = $this->server->dispatch( $request )->get_data()['entries'];
		$this->assertSame( array( $entry->get_id() ), wp_list_pluck( $entries, 'id' ) );

		foreach ( $seeded_keys as $key ) {
			$this->assertSame( $draft_entries, wp_cache_get( $key, 'liveblog' ), "Cache slot {$key} was modified." );
		}
	}

	/**
	 * Build the list of public read endpoint URLs that accept a post_id for testing.
	 *
	 * @param int $post_id  Post ID to embed.
	 * @param int $entry_id Entry ID to embed for routes that accept one.
	 * @return string[]
	 */
	private function public_read_urls_for_post( int $post_id, int $entry_id ): array {
		$base    = self::ENDPOINT_BASE . '/' . $post_id;
		$start   = strtotime( '-1 hour' );
		$end     = strtotime( '+1 hour' );
		$max_ts  = strtotime( '+1 day' );
		$min_ts  = 0;
		$last_id = 0;

		return array(
			$base . '/entries/' . $start . '/' . $end,
			$base . '/lazyload/' . $max_ts . '/' . $min_ts,
			$base . '/entry/' . $entry_id,
			$base . '/get-entries/1/' . $last_id,
			$base . '/get-key-events/' . $last_id,
			$base . '/jump-to-key-event/' . $entry_id . '/' . $last_id,
		);
	}
}
