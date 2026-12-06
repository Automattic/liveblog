<?php
/**
 * Cron functionality for liveblog auto-archiving.
 *
 * @package Liveblog
 */

/**
 * Class WPCOM_Liveblog_Cron
 *
 * This class integrates with the WP CRON API to handle Housekeeping for the plugin.
 * It registers hooks to handle automated tasks across the plugin.
 */
class WPCOM_Liveblog_Cron {

	/**
	 * Sets up the class.
	 */
	public static function load() {
		self::configure_autoarchive_cron();
	}

	/**
	 * Configures the CRON Entry to Check for the Auto Archive Expiry on all Live Blogs.
	 *
	 * @return mixed
	 */
	private static function configure_autoarchive_cron() {

		if ( ! wp_next_scheduled( 'auto_archive_check_hook' ) ) {
			wp_schedule_event( strtotime( 'today midnight' ), 'daily', 'auto_archive_check_hook' );
		}

		add_action( 'auto_archive_check_hook', array( __CLASS__, 'execute_auto_archive_housekeeping' ) );
	}

	/**
	 * The method that details the housekeepng to undertake during the execution of the CRON
	 * task.
	 *
	 * @return mixed
	 */
	public static function execute_auto_archive_housekeeping() {

		// If Auto Archive is enabled.
		if ( null !== WPCOM_Liveblog::$auto_archive_days ) {
			// Archive every enabled liveblog whose expiry date has passed.
			$post_ids = WPCOM_Liveblog::get_liveblog_post_ids(
				array(
					array(
						'key'   => WPCOM_Liveblog::KEY,
						'value' => 'enable',
					),
					array(
						'key'     => WPCOM_Liveblog::$auto_archive_expiry_key,
						'value'   => time(),
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				)
			);

			foreach ( $post_ids as $post_id ) {
				WPCOM_Liveblog::set_liveblog_state( $post_id, 'archive' );
			}
		}
	}
}
