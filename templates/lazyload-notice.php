<?php
/**
 * Template for lazyload plugin conflict notice.
 *
 * @package Liveblog
 */

?>
<div class="error">
<p>
<?php
echo wp_kses_post(
	sprintf(
		/* translators: 1: plugin name, 2: plugins page URL */
		__( '<a href="%2$s">Deactivate the %1$s plugin</a>. Liveblog now has lazy loading built in.', 'liveblog' ),
		$plugin,
		admin_url( 'plugins.php?plugin_status=active' )
	)
);
?>
</p>
</div>
