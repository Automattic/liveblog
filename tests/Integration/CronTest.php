<?php
/**
 * Integration tests for liveblog auto-archiving.
 *
 * @package Automattic\Liveblog\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\Liveblog\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;
use WPCOM_Liveblog;
use WPCOM_Liveblog_Cron;

/**
 * Auto-archive cron test case.
 */
final class CronTest extends TestCase {

	/**
	 * Original auto-archive days.
	 *
	 * @var int|null
	 */
	private $auto_archive_days;

	/**
	 * Original supported post types.
	 *
	 * @var string[]
	 */
	private $supported_post_types;

	/**
	 * Turn auto-archiving on and support pages as well as posts.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->auto_archive_days    = WPCOM_Liveblog::$auto_archive_days;
		$this->supported_post_types = WPCOM_Liveblog::$supported_post_types;

		WPCOM_Liveblog::$auto_archive_days    = 7;
		WPCOM_Liveblog::$supported_post_types = array( 'post', 'page' );
	}

	/**
	 * Restore the static settings.
	 */
	public function tear_down(): void {
		WPCOM_Liveblog::$auto_archive_days    = $this->auto_archive_days;
		WPCOM_Liveblog::$supported_post_types = $this->supported_post_types;

		parent::tear_down();
	}

	/**
	 * Every expired liveblog is archived, however many there are and whatever
	 * supported post type it uses. The query used to take the default 10
	 * oldest posts, so newer liveblogs and other post types were never
	 * archived.
	 */
	public function test_archives_every_expired_liveblog(): void {
		$expired   = $this->create_liveblogs( 12, 'post', 'enable', time() - DAY_IN_SECONDS );
		$expired[] = $this->create_liveblogs( 1, 'page', 'enable', time() - DAY_IN_SECONDS )[0];

		WPCOM_Liveblog_Cron::execute_auto_archive_housekeeping();

		foreach ( $expired as $post_id ) {
			$this->assertSame( 'archive', get_post_meta( $post_id, WPCOM_Liveblog::KEY, true ), "Liveblog $post_id was not archived." );
		}
	}

	/**
	 * Liveblogs that haven't expired, or have no expiry date, stay enabled.
	 */
	public function test_leaves_unexpired_liveblogs_enabled(): void {
		$future    = $this->create_liveblogs( 1, 'post', 'enable', time() + DAY_IN_SECONDS );
		$no_expiry = $this->create_liveblogs( 1, 'post', 'enable', null );

		WPCOM_Liveblog_Cron::execute_auto_archive_housekeeping();

		$this->assertSame( 'enable', get_post_meta( $future[0], WPCOM_Liveblog::KEY, true ) );
		$this->assertSame( 'enable', get_post_meta( $no_expiry[0], WPCOM_Liveblog::KEY, true ) );
	}

	/**
	 * The lookup returns every match, past the first page of results.
	 */
	public function test_get_liveblog_post_ids_returns_more_than_one_page(): void {
		$post_ids = $this->create_liveblogs( 101, 'post', 'archive', null );

		$found = WPCOM_Liveblog::get_liveblog_post_ids(
			array(
				array(
					'key'     => WPCOM_Liveblog::KEY,
					'compare' => 'EXISTS',
				),
			)
		);

		$this->assertSame( $post_ids, $found );
	}

	/**
	 * Create liveblog posts.
	 *
	 * @param int      $count     How many to create.
	 * @param string   $post_type The post type.
	 * @param string   $state     The liveblog state.
	 * @param int|null $expiry    The auto-archive expiry timestamp, or null for none.
	 * @return int[] The post IDs, oldest first.
	 */
	private function create_liveblogs( int $count, string $post_type, string $state, ?int $expiry ): array {
		$post_ids = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$post_id = self::factory()->post->create( array( 'post_type' => $post_type ) );
			update_post_meta( $post_id, WPCOM_Liveblog::KEY, $state );

			if ( null !== $expiry ) {
				update_post_meta( $post_id, WPCOM_Liveblog::$auto_archive_expiry_key, $expiry );
			}

			$post_ids[] = $post_id;
		}

		return $post_ids;
	}
}
