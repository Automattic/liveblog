<?php
/**
 * Template for AMP liveblog pagination.
 *
 * @package Liveblog
 */

?>
<div pagination>
	<nav aria-label="<?php esc_attr_e( 'Liveblog pages', 'liveblog' ); ?>" class="liveblog-pagination">
			<div>
			<?php $links = $this->get( 'links' ); ?>

			<?php if ( $links->prev ) : ?>
				<a href="<?php echo esc_url( $links->first ); ?>" class="liveblog-btn liveblog-pagination-btn" data-link-name=""><?php echo esc_html_x( 'First', 'pagination', 'liveblog' ); ?></a>
				<a href="<?php echo esc_url( $links->prev ); ?>" class="liveblog-btn liveblog-pagination-btn liveblog-pagination-prev" data-link-name=""><?php echo esc_html_x( 'Previous', 'pagination', 'liveblog' ); ?></a>
			<?php endif; ?>
			</div>

			<span class="liveblog-pagination-pages">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: current page number, 2: total number of pages */
					__( '%1$d of %2$d', 'liveblog' ),
					$this->get( 'page' ),
					$this->get( 'pages' )
				)
			);
			?>
			</span>
			<div>
			<?php if ( $links->next ) : ?>
				<a href="<?php echo esc_url( $links->next ); ?>" class="liveblog-btn liveblog-pagination-btn liveblog-pagination-next" data-link-name=""><?php echo esc_html_x( 'Next', 'pagination', 'liveblog' ); ?></a>
				<a href="<?php echo esc_url( $links->last ); ?>" class="liveblog-btn liveblog-pagination-btn liveblog-pagination-next" data-link-name=""><?php echo esc_html_x( 'Last', 'pagination', 'liveblog' ); ?></a>
			<?php endif; ?>
			</div>
	</nav>
</div>
