<?php
/**
 * Integration tests for restricted shortcode enforcement.
 *
 * @package Automattic\Liveblog\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\Liveblog\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;
use ReflectionClass;
use WP_REST_Request;
use WPCOM_Liveblog;
use WPCOM_Liveblog_AMP;
use WPCOM_Liveblog_Entry;
use WPCOM_Liveblog_Entry_Key_Events;

/**
 * Restricted shortcodes must never run for readers, whatever form they arrive
 * in and whichever path renders them.
 *
 * Stripping only before kses is not enough: kses removes disallowed tags and
 * backslashes, which can join the fragments of a split tag back into a working
 * shortcode after the strip has run.
 */
final class RestrictedShortcodeTest extends TestCase {

	private const TAG = 'liveblog_test_restricted';

	private const MARKER = 'RESTRICTED_SHORTCODE_RAN';

	/**
	 * The restricted list before the test changed it.
	 *
	 * @var mixed
	 */
	private $original_restricted;

	/**
	 * Restrict the test shortcode and register it so it would visibly run.
	 */
	public function set_up(): void {
		parent::set_up();

		$reflection  = new ReflectionClass( WPCOM_Liveblog::class );
		$entry_query = $reflection->getProperty( 'entry_query' );
		if ( PHP_VERSION_ID < 80100 ) {
			$entry_query->setAccessible( true );
		}
		$entry_query->setValue( null, null );
		WPCOM_Liveblog::$post_id          = null;
		WPCOM_Liveblog::$is_rest_api_call = false;

		$this->original_restricted = WPCOM_Liveblog_Entry::$restricted_shortcodes;

		add_shortcode(
			self::TAG,
			static function () {
				return self::MARKER;
			}
		);
		add_filter( 'liveblog_entry_restrict_shortcodes', array( $this, 'restrict_test_tag' ) );

		global $wp_rest_server;
		$wp_rest_server = new SpyRestServer();
		do_action( 'rest_api_init' );

		// An author lacks unfiltered_html, so core's comment kses applies too.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
	}

	/**
	 * Undo the shortcode, filter and global state.
	 */
	public function tear_down(): void {
		remove_filter( 'liveblog_entry_restrict_shortcodes', array( $this, 'restrict_test_tag' ) );
		remove_shortcode( self::TAG );
		WPCOM_Liveblog_Entry::$restricted_shortcodes = $this->original_restricted;
		unset( $GLOBALS['post'] );

		global $wp_rest_server;
		$wp_rest_server = null;

		parent::tear_down();
	}

	/**
	 * Add the test tag to the restricted list.
	 *
	 * @param array $tags Restricted tags and their replacements.
	 * @return array
	 */
	public function restrict_test_tag( $tags ): array {
		$tags              = (array) $tags;
		$tags[ self::TAG ] = '';
		return $tags;
	}

	/**
	 * Forms of the restricted tag that kses or a single strip pass could
	 * reassemble.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_payloads(): array {
		return array(
			'plain'                         => array( '[liveblog_test_restricted]' ),
			'split by a disallowed tag'     => array( '[liveblog_test<x>_restricted]' ),
			'split by a backslash'          => array( '[liveblog_test\\_restricted]' ),
			'nested inside its own tag'     => array( '[liveblog_test[liveblog_test_restricted]_restricted]' ),
			'split by a comment-only strip' => array( '[liveblog_test<p>_restricted]' ),
		);
	}

	/**
	 * Inserting an entry must not store or render a restricted shortcode.
	 *
	 * @dataProvider data_payloads
	 *
	 * @param string $payload Entry content.
	 */
	public function test_insert_does_not_store_or_render_restricted_shortcode( string $payload ): void {
		$post_id = $this->create_liveblog_post();

		$entry = WPCOM_Liveblog_Entry::insert( $this->entry_args( $post_id, $payload ) );

		$this->assert_not_runnable( get_comment( $entry->get_id() )->comment_content, 'stored entry' );
		$this->assertStringNotContainsString( self::MARKER, $entry->for_json()->render );
	}

	/**
	 * Updating an entry must not store or render a restricted shortcode, on the
	 * update entry or on the original entry it rewrites.
	 *
	 * @dataProvider data_payloads
	 *
	 * @param string $payload Entry content.
	 */
	public function test_update_does_not_store_or_render_restricted_shortcode( string $payload ): void {
		$post_id  = $this->create_liveblog_post();
		$original = WPCOM_Liveblog_Entry::insert( $this->entry_args( $post_id, 'original' ) );

		$update = WPCOM_Liveblog_Entry::update(
			array_merge( $this->entry_args( $post_id, $payload ), array( 'entry_id' => $original->get_id() ) )
		);

		$original_comment = get_comment( $original->get_id() );
		$this->assert_not_runnable( get_comment( $update->get_id() )->comment_content, 'update entry' );
		$this->assert_not_runnable( $original_comment->comment_content, 'original entry' );
		$this->assertStringNotContainsString( self::MARKER, $update->for_json()->render );
		$this->assertStringNotContainsString( self::MARKER, ( new WPCOM_Liveblog_Entry( $original_comment ) )->for_json()->render );
	}

	/**
	 * Inserting and updating through the REST CRUD route must not store a
	 * restricted shortcode.
	 *
	 * @dataProvider data_payloads
	 *
	 * @param string $payload Entry content.
	 */
	public function test_rest_crud_does_not_store_restricted_shortcode( string $payload ): void {
		$post_id = self::factory()->post->create( array( 'post_author' => get_current_user_id() ) );

		$inserted = $this->crud(
			$post_id,
			array(
				'crud_action' => 'insert',
				'content'     => $payload,
			) 
		);
		$entry_id = (int) $inserted['entries'][0]->id;
		$this->assert_not_runnable( get_comment( $entry_id )->comment_content, 'REST insert' );
		$this->assertStringNotContainsString( self::MARKER, $inserted['entries'][0]->render );

		$updated = $this->crud(
			$post_id,
			array(
				'crud_action' => 'update',
				'entry_id'    => $entry_id,
				'content'     => $payload,
			)
		);
		$this->assert_not_runnable( get_comment( $entry_id )->comment_content, 'REST update, original entry' );
		$this->assertStringNotContainsString( self::MARKER, $updated['entries'][0]->render );
	}

	/**
	 * The preview must not run a restricted shortcode.
	 *
	 * @dataProvider data_payloads
	 *
	 * @param string $payload Entry content.
	 */
	public function test_preview_does_not_render_restricted_shortcode( string $payload ): void {
		$preview = WPCOM_Liveblog::format_preview_entry( $payload );

		$this->assertStringNotContainsString( self::MARKER, $preview['html'] );
	}

	/**
	 * An entry stored before the save-time strip was hardened must not run a
	 * restricted shortcode through any read path.
	 */
	public function test_stored_restricted_shortcode_is_not_rendered_on_any_path(): void {
		$post_id  = $this->create_liveblog_post();
		$entry_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'user_id'          => get_current_user_id(),
				'comment_content'  => 'before [' . self::TAG . '] after',
				'comment_type'     => WPCOM_Liveblog::KEY,
				'comment_approved' => WPCOM_Liveblog::KEY,
			)
		);
		add_comment_meta( $entry_id, WPCOM_Liveblog_Entry_Key_Events::META_KEY, WPCOM_Liveblog_Entry_Key_Events::META_VALUE );

		$this->assertStringNotContainsString( self::MARKER, WPCOM_Liveblog_Entry::render_content( 'before [' . self::TAG . '] after' ), 'render_content()' );

		// The shortcode still runs outside entry rendering.
		$this->assertSame( self::MARKER, do_shortcode( '[' . self::TAG . ']' ) );

		$from = strtotime( '-1 day' );
		$to   = strtotime( '+1 day' );

		$rest = rest_do_request( new WP_REST_Request( 'GET', '/liveblog/v1/' . $post_id . '/entries/' . $from . '/' . $to ) );
		$this->assertStringNotContainsString( self::MARKER, wp_json_encode( $rest->get_data() ), 'REST entries' );

		$key_events = rest_do_request( new WP_REST_Request( 'GET', '/liveblog/v1/' . $post_id . '/get-key-events/0-0' ) );
		$this->assertNotEmpty( $key_events->get_data(), 'The entry is a key event.' );
		$this->assertStringNotContainsString( self::MARKER, wp_json_encode( $key_events->get_data() ), 'REST key events' );

		WPCOM_Liveblog::$post_id = $post_id;
		$legacy                  = WPCOM_Liveblog::get_entries_by_time( $from, $to );
		$this->assertStringNotContainsString( self::MARKER, wp_json_encode( $legacy ), 'legacy AJAX entries' );

		$this->stub_amp_permalink();
		$GLOBALS['post'] = get_post( $post_id );
		$amp             = apply_filters( 'the_content', WPCOM_Liveblog_AMP::append_liveblog_to_content( '' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WP filter.
		$this->assertStringContainsString( 'before', $amp, 'The AMP render includes the entry.' );
		$this->assertStringNotContainsString( self::MARKER, $amp, 'AMP' );
	}

	/**
	 * Assert content holds no restricted shortcode that do_shortcode() would run.
	 *
	 * @param string $content Content to check.
	 * @param string $context Where the content came from.
	 */
	private function assert_not_runnable( string $content, string $context ): void {
		$this->assertSame(
			0,
			preg_match( '/' . get_shortcode_regex( array( self::TAG ) ) . '/s', $content ),
			sprintf( 'A runnable restricted shortcode was stored (%s): %s', $context, $content )
		);
	}

	/**
	 * Dispatch a REST CRUD request as the current user.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $body    Request body.
	 * @return array Response data.
	 */
	private function crud( int $post_id, array $body ): array {
		$request = new WP_REST_Request( 'POST', '/liveblog/v1/' . $post_id . '/crud' );
		$request->add_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( array_merge( array( 'post_id' => $post_id ), $body ) ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return $response->get_data();
	}

	/**
	 * Build entry arguments for the current user.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content Entry content.
	 * @return array
	 */
	private function entry_args( int $post_id, string $content ): array {
		return array(
			'post_id' => $post_id,
			'content' => $content,
			'user'    => wp_get_current_user(),
		);
	}

	/**
	 * Create a published post with liveblog enabled.
	 *
	 * @return int Post ID.
	 */
	private function create_liveblog_post(): int {
		$post_id = self::factory()->post->create();
		WPCOM_Liveblog::admin_set_liveblog_state_for_post( $post_id, 'enable', array( 'state' => 'enable' ) );
		return $post_id;
	}

	/**
	 * The AMP plugin is not loaded in tests; define the one function the AMP
	 * render path needs from it.
	 */
	private function stub_amp_permalink(): void {
		if ( ! function_exists( 'amp_get_permalink' ) ) {
			eval( 'function amp_get_permalink( $post_id ) { return get_permalink( $post_id ); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Test-only stub for an optional plugin.
		}
	}
}
