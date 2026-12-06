<?php
/**
 * Integration tests for the settings passed to the front-end app.
 *
 * @package Automattic\Liveblog\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\Liveblog\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;
use WPCOM_Liveblog;

/**
 * Front-end settings integration test case.
 */
final class FrontEndSettingsTest extends TestCase {

	/**
	 * A stand-in for the built asset file, if CI hasn't built the app.
	 *
	 * @var string|null
	 */
	private $asset_file;

	/**
	 * Clear any post context an earlier test left in the plugin's static state.
	 */
	public function set_up(): void {
		parent::set_up();
		WPCOM_Liveblog::$post_id = null;
	}

	/**
	 * Reset the scripts registry and the plugin's static post context.
	 */
	public function tear_down(): void {
		if ( $this->asset_file ) {
			wp_delete_file( $this->asset_file );
		}
		$GLOBALS['wp_scripts']   = null;
		WPCOM_Liveblog::$post_id = null;
		parent::tear_down();
	}

	/**
	 * The app formats dates in the same locale WordPress translated the page in.
	 */
	public function test_locale_matches_the_page_translations(): void {
		$asset_file = dirname( __DIR__, 2 ) . '/build/app.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			wp_mkdir_p( dirname( $asset_file ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_put_contents -- Test fixture in the plugin's build directory.
			file_put_contents( $asset_file, '<?php return array();' );
			$this->asset_file = $asset_file;
		}

		add_filter(
			'determine_locale',
			static function () {
				return 'de_DE_formal';
			}
		);

		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, WPCOM_Liveblog::KEY, 'enable' );
		$this->go_to( get_permalink( $post_id ) );
		$GLOBALS['wp_scripts'] = null;

		WPCOM_Liveblog::handle_request();
		WPCOM_Liveblog::enqueue_scripts();

		$this->assertStringContainsString( '"locale":"de_DE_formal"', (string) wp_scripts()->get_data( WPCOM_Liveblog::KEY, 'data' ) );
	}
}
