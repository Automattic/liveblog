<?php
/**
 * Integration tests for the front-end app's JavaScript translations.
 *
 * @package Automattic\Liveblog\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\Liveblog\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;
use WPCOM_Liveblog;

/**
 * Script translations integration test case.
 */
final class ScriptTranslationsTest extends TestCase {

	/**
	 * A stand-in for a lazy-loaded webpack chunk, since CI runs without a build.
	 *
	 * @var string
	 */
	private $chunk;

	/**
	 * Register the app script and create the stand-in chunk.
	 */
	public function set_up(): void {
		parent::set_up();

		$GLOBALS['wp_scripts'] = null;

		$plugin_file = dirname( __DIR__, 2 ) . '/liveblog.php';
		wp_register_script( WPCOM_Liveblog::KEY, plugins_url( 'build/app.js', $plugin_file ), array(), WPCOM_Liveblog::VERSION, true );

		$build = dirname( $plugin_file ) . '/build';
		wp_mkdir_p( $build );
		$this->chunk = $build . '/liveblog-test.bundle.js';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_put_contents -- Test fixture in the plugin's build directory.
		file_put_contents( $this->chunk, '' );
	}

	/**
	 * Remove the stand-in chunk and reset the scripts registry.
	 */
	public function tear_down(): void {
		wp_delete_file( $this->chunk );
		$GLOBALS['wp_scripts'] = null;
		parent::tear_down();
	}

	/**
	 * The app script is registered for the liveblog text domain.
	 */
	public function test_app_script_is_registered_for_translations(): void {
		WPCOM_Liveblog::set_script_translations();

		$this->assertSame( 'liveblog', wp_scripts()->registered[ WPCOM_Liveblog::KEY ]->textdomain );
	}

	/**
	 * A chunk's translations are passed to the app script, which loads the chunk.
	 */
	public function test_chunk_translations_are_added_to_app_script(): void {
		$json = '{"locale_data":{"messages":{"":{"domain":"messages"},"Publish Update":["Publicar"]}}}';

		add_filter(
			'pre_load_script_translations',
			static function ( $translations, $file, $handle ) use ( $json ) {
				return 'liveblog-chunk-liveblog-test' === $handle && $file ? $json : $translations;
			},
			10,
			3
		);

		WPCOM_Liveblog::set_script_translations();

		$before = implode( "\n", (array) wp_scripts()->get_data( WPCOM_Liveblog::KEY, 'before' ) );
		$this->assertStringContainsString( '( "liveblog", ' . $json . ' );', $before );
		$this->assertArrayNotHasKey( 'liveblog-chunk-liveblog-test', wp_scripts()->registered, 'The chunk handle is only needed to look up its translations.' );
	}

	/**
	 * Without translations for a chunk, nothing is added to the app script.
	 */
	public function test_chunk_without_translations_adds_nothing(): void {
		WPCOM_Liveblog::set_script_translations();

		$this->assertEmpty( wp_scripts()->get_data( WPCOM_Liveblog::KEY, 'before' ) );
	}
}
