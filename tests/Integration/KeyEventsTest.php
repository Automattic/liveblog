<?php
/**
 * Integration tests for key events.
 *
 * @package Automattic\Liveblog\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\Liveblog\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;
use WPCOM_Liveblog;
use WPCOM_Liveblog_Entry_Key_Events;

/**
 * Key events integration test case.
 */
final class KeyEventsTest extends TestCase {

	/**
	 * Translate every liveblog string by wrapping it in brackets.
	 */
	public function set_up(): void {
		parent::set_up();
		add_filter(
			'gettext_liveblog',
			static function ( $translation ) {
				return '[' . $translation . ']';
			}
		);
		add_filter(
			'gettext_with_context_liveblog',
			static function ( $translation ) {
				return '[' . $translation . ']';
			}
		);
	}

	/**
	 * The template and format options in the meta box are translated.
	 */
	public function test_admin_options_are_translated(): void {
		$post_id = self::factory()->post->create();

		$html = implode( '', WPCOM_Liveblog_Entry_Key_Events::add_admin_options( array(), $post_id ) );

		$this->assertStringContainsString( '[Timeline]', $html );
		$this->assertStringContainsString( '[First sentence]', $html );
	}

	/**
	 * The key events shortcode's default title is translated.
	 */
	public function test_shortcode_default_title_is_translated(): void {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, WPCOM_Liveblog::KEY, 'enable' );
		$this->go_to( get_permalink( $post_id ) );
		$GLOBALS['post'] = get_post( $post_id );

		$this->assertStringContainsString( '[Key events]', (string) WPCOM_Liveblog_Entry_Key_Events::shortcode( array() ) );
	}
}
