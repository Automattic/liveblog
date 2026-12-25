<?php
/**
 * Plugin Name: Liveblog
 * Plugin URI: http://wordpress.org/extend/plugins/liveblog/
 * Description: Adds a live blog to a post: short, timestamped updates that appear for readers without reloading the page.
 * Version:     1.14.1
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author:      WordPress.com VIP, Big Bite Creative and contributors
 * Author URI: https://github.com/Automattic/liveblog/graphs/contributors
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: liveblog
 *
 * @package Liveblog
 */

if ( ! class_exists( 'WPCOM_Liveblog' ) ) :
	define( 'LIVEBLOG_PLUGIN_FILE', __FILE__ );

	require __DIR__ . '/classes/class-wpcom-liveblog.php';

	WPCOM_Liveblog::load();
endif;
