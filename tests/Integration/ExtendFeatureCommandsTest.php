<?php
/**
 * Tests for the Liveblog Entry Extend Feature Commands class.
 *
 * @package Automattic\Liveblog\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\Liveblog\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;
use WPCOM_Liveblog_Entry_Extend;
use WPCOM_Liveblog_Entry_Extend_Feature_Commands;

/**
 * Extend Feature Commands test case.
 */
final class ExtendFeatureCommandsTest extends TestCase {

	/**
	 * Checks get_commands returns an array.
	 *
	 * @covers WPCOM_Liveblog_Entry_Extend_Feature_Commands::get_commands()
	 */
	public function test_get_commands_returns_array(): void {
		$class = new WPCOM_Liveblog_Entry_Extend_Feature_Commands();
		$array = is_array( $class->get_commands() );
		$this->assertTrue( $array );
	}

	/**
	 * Tests the returned config includes the test filter injection and returns an array.
	 *
	 * @covers WPCOM_Liveblog_Entry_Extend_Feature_Commands::get_config()
	 */
	public function test_get_config_filter_executes(): void {
		add_filter( 'liveblog_command_config', array( $this, 'example_test_filter' ), 1, 10 );
		$class  = new WPCOM_Liveblog_Entry_Extend_Feature_Commands();
		$config = array();
		$test   = $class->get_config( $config );

		$this->assertTrue( is_array( $test ) );
		$this->assertArrayHasKey( 'testCase', $test[0] );
		$this->assertTrue( true === $test[0]['testCase'] );
	}

	/**
	 * The editor's autocomplete config must list the active commands. Commands
	 * are added on `after_setup_theme`, after the plugin loads, so a config
	 * built at load time always had an empty command list.
	 */
	public function test_autocomplete_config_lists_active_commands(): void {
		$commands = array_values(
			array_filter(
				WPCOM_Liveblog_Entry_Extend::get_autocomplete( self::factory()->post->create() ),
				static function ( $config ) {
					return isset( $config['trigger'] ) && '/' === $config['trigger'];
				}
			)
		);

		$this->assertCount( 1, $commands );
		$this->assertContains( 'key', $commands[0]['data'] );
	}

	/**
	 * A command's after action uses the full command name. The prefix used to
	 * be stripped with ltrim(), which also removed any of its characters from
	 * the start of the command, so /photo fired liveblog_command_hoto_after.
	 */
	public function test_after_action_uses_the_full_command_name(): void {
		$fired = array();
		add_action(
			'liveblog_command_photo_after',
			static function ( $content, $id ) use ( &$fired ) {
				$fired[] = $id;
			},
			10,
			2
		);

		$comment_id = $this->run_after_actions_for( 'photo' );

		$this->assertSame( array( $comment_id ), $fired );
	}

	/**
	 * Callbacks on the old, mangled action name still run, with a deprecation
	 * notice pointing at the correct name.
	 */
	public function test_after_action_still_fires_the_legacy_name(): void {
		$this->setExpectedDeprecated( 'liveblog_command_hoto_after' );

		$fired = 0;
		add_action(
			'liveblog_command_hoto_after',
			static function () use ( &$fired ) {
				++$fired;
			}
		);

		$this->run_after_actions_for( 'photo' );

		$this->assertSame( 1, $fired );
	}

	/**
	 * Save an entry that used a command and run its after actions.
	 *
	 * @param string $command The command name.
	 * @return int The entry's comment ID.
	 */
	private function run_after_actions_for( string $command ): int {
		$post_id    = self::factory()->post->create();
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_content' => '<span class="liveblog-command type-' . $command . '">' . $command . '</span> Entry text',
			)
		);

		$commands = new WPCOM_Liveblog_Entry_Extend_Feature_Commands();
		$commands->load();
		$commands->do_action_per_type( $comment_id, $post_id );

		return $comment_id;
	}

	/**
	 * Defines a test filter to check filters are being executed correctly.
	 *
	 * @param mixed $example The example value.
	 * @return mixed The modified value.
	 */
	public function example_test_filter( $example ) {
		if ( is_array( $example ) ) {
			$example['testCase'] = true;
		} elseif ( is_string( $example ) ) {
			$example = 'testCase';
		}
		return $example;
	}
}
