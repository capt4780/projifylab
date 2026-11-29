<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
	<footer class="pl-footer">
		<div class="pl-footer__inner">&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?></div>
	</footer>
</div>
<?php wp_footer(); ?>
</body>
</html>
