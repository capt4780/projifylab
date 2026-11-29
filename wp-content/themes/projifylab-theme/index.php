<?php
/**
 * Trang và bài viết thông thường.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();
?>
<main class="pl-main" id="main">
	<?php if ( have_posts() ) : ?>
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'pl-entry' ); ?>>
				<?php if ( is_singular() ) : ?>
					<h1 class="pl-entry__title"><?php the_title(); ?></h1>
				<?php else : ?>
					<h2 class="pl-entry__title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
				<?php endif; ?>
				<?php if ( 'post' === get_post_type() ) : ?>
					<div class="pl-entry__meta"><?php echo esc_html( get_the_date() ); ?></div>
				<?php endif; ?>
				<div class="pl-entry__content">
					<?php is_singular() ? the_content() : the_excerpt(); ?>
				</div>
			</article>
		<?php endwhile; ?>
		<nav class="pl-pagination" aria-label="Phân trang"><?php echo paginate_links(); // phpcs:ignore ?></nav>
	<?php else : ?>
		<article class="pl-entry">
			<h1 class="pl-entry__title">Không tìm thấy nội dung</h1>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Về trang chủ</a></p>
		</article>
	<?php endif; ?>
</main>
<?php
get_footer();
