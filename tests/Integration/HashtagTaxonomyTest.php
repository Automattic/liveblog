<?php
/**
 * Integration tests for the hashtag taxonomy.
 *
 * @package Automattic\Liveblog\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\Liveblog\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Hashtag taxonomy integration test case.
 */
final class HashtagTaxonomyTest extends TestCase {

	/**
	 * The hashtag screens don't fall back to core's wording for tags.
	 */
	public function test_labels_name_hashtags_not_tags(): void {
		$labels = get_taxonomy_labels( get_taxonomy( 'hashtags' ) );

		foreach ( (array) $labels as $key => $label ) {
			$this->assertStringNotContainsStringIgnoringCase( 'tag', str_ireplace( 'hashtag', '', (string) $label ), $key );
		}
	}
}
