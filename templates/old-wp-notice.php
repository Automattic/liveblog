<?php
/**
 * Template for old WordPress version notice.
 *
 * @package Liveblog
 */

?>
<div class="error">
<p>
<?php
	// translators: 1: current WordPress version, 2: minimum WordPress version, 3: update URL, 4: plugins page URL.
	$format_string = __( 'Your current WordPress is version %1$s, which is too old to run the Liveblog plugin. The minimum required version is %2$s. <a href="%3$s">Update WordPress</a>, or <a href="%4$s">deactivate the Liveblog plugin</a>.', 'liveblog' );
	echo wp_kses(
		sprintf( $format_string, $wp_version, $min_version, esc_url( admin_url( 'update-core.php' ) ), esc_url( admin_url( 'plugins.php#liveblog' ) ) ),
		array( 'a' => array( 'href' => array() ) )
	);
	?>
</p>
</div>
