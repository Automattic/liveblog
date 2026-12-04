<?php
/**
 * Tests that the entry extend regexes fail in linear time.
 *
 * @package Automattic\Liveblog\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\Liveblog\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Runs content through the real preview filter chain, which applies
 * fix_links_wrapped_in_div() and every enabled extend feature. Insert and
 * update use the same callbacks.
 *
 * @covers WPCOM_Liveblog_Entry_Extend::load
 * @covers WPCOM_Liveblog_Entry_Extend::fix_links_wrapped_in_div
 * @covers WPCOM_Liveblog_Entry_Extend_Feature_Emojis::set_regex
 */
final class ExtendRegexBacktrackingTest extends TestCase {

	/**
	 * Generous ceiling so slow CI runners don't flake. The fixed patterns take
	 * milliseconds; the old ones took several seconds on these inputs.
	 */
	private const MAX_SECONDS = 1.0;

	/**
	 * Applies the preview filters to some content.
	 *
	 * @param string $content Entry content.
	 * @return string Filtered content.
	 */
	private function preview( string $content ): string {
		$entry = apply_filters( 'liveblog_before_preview_entry', array( 'content' => $content ) );
		return $entry['content'];
	}

	/**
	 * Provides pathological inputs.
	 *
	 * @return array<string, array{string}>
	 */
	public function data_pathological_input(): array {
		return array(
			'unterminated emoji name' => array( ':' . str_repeat( 'a', 50000 ) ),
			'unclosed div tags'       => array( str_repeat( '<div ', 50000 ) . '></div>' ),
		);
	}

	/**
	 * Pathological input finishes quickly and comes back intact.
	 *
	 * @dataProvider data_pathological_input
	 *
	 * @param string $content Entry content.
	 */
	public function test_pathological_input_is_filtered_quickly( string $content ): void {
		$start   = microtime( true );
		$result  = $this->preview( $content );
		$elapsed = microtime( true ) - $start;

		$this->assertLessThan( self::MAX_SECONDS, $elapsed );
		$this->assertSame( $content, $result );
	}

	/**
	 * Emoji shortcodes still convert.
	 */
	public function test_emojis_still_convert(): void {
		$result = $this->preview( 'Nice :smile: and :+1:' );

		$this->assertStringContainsString( 'data-emoji="smile"', $result );
		$this->assertStringContainsString( 'data-emoji="+1"', $result );
		$this->assertStringNotContainsString( ':smile:', $result );
		$this->assertStringNotContainsString( ':+1:', $result );
	}

	/**
	 * Features using the shared regex still convert.
	 */
	public function test_commands_still_convert(): void {
		$this->assertStringContainsString( 'liveblog-command type-key', $this->preview( 'Big news /key' ) );
	}

	/**
	 * Links wrapped in divs, with or without attributes, still become paragraphs.
	 */
	public function test_links_wrapped_in_div_still_convert(): void {
		$this->assertSame( '<p>https://example.com/a</p>', $this->preview( '<div>https://example.com/a</div>' ) );
		$this->assertSame( '<p>https://example.com/a</p>', $this->preview( '<div class="x" data-y="1"> https://example.com/a </div>' ) );
	}
}
