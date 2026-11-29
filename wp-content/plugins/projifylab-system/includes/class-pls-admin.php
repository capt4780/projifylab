<?php
/**
 * Menu "Projifylab System" và trang System.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PLS_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_head', array( __CLASS__, 'menu_icon_css' ) );
	}

	/** Icon menu bên trái: tròn, đủ màu, trên mọi trang quản trị. */
	public static function menu_icon_css() {
		echo '<style>#adminmenu .toplevel_page_' . esc_attr( PLS_MENU_SLUG ) . ' .wp-menu-image img{width:20px;height:20px;padding:0;margin-top:7px;border-radius:50%;opacity:1;object-fit:cover;box-sizing:content-box}'
			. '#adminmenu .toplevel_page_' . esc_attr( PLS_MENU_SLUG ) . ' .wp-menu-image{display:flex;justify-content:center}</style>';
	}

	public static function menu() {
		add_menu_page(
			'Projifylab System',
			'Projifylab System',
			'manage_options',
			PLS_MENU_SLUG,
			array( __CLASS__, 'render_system' ),
			PLS_URL . 'assets/menu-icon.png',
			3
		);
		add_submenu_page( PLS_MENU_SLUG, 'System', 'System', 'manage_options', PLS_MENU_SLUG, array( __CLASS__, 'render_system' ) );

		/**
		 * Các tính năng khác đăng ký menu con tại đây (Website, Utilities, ...).
		 * Ví dụ: add_submenu_page( PLS_MENU_SLUG, ... ).
		 */
		do_action( 'projifylab_system_menu', PLS_MENU_SLUG );
	}

	/**
	 * Trang của Projifylab System đang mở?
	 */
	public static function is_pls_screen( $hook ) {
		return false !== strpos( (string) $hook, PLS_MENU_SLUG ) || false !== strpos( (string) $hook, 'projifylab-' );
	}

	public static function assets( $hook ) {
		if ( ! self::is_pls_screen( $hook ) ) {
			return;
		}
		wp_enqueue_style( 'pls-admin', PLS_URL . 'assets/admin.css', array(), PLS_VERSION );
	}

	/**
	 * Phần đầu trang dùng chung cho mọi trang trong Projifylab System.
	 */
	public static function header( $title ) {
		echo '<div class="pls-head">';
		echo '<img class="pls-head__logo" src="' . esc_url( PLS_URL . 'assets/logo.jpg' ) . '" alt="" width="56" height="56">';
		echo '<div class="pls-head__text"><span class="pls-head__eyebrow">Projifylab System</span><h1>' . esc_html( $title ) . '</h1></div>';
		echo '</div>';
	}

	public static function notice( $message, $type = 'success' ) {
		echo '<div class="pls-notice pls-notice--' . esc_attr( $type ) . '">' . wp_kses_post( $message ) . '</div>';
	}

	public static function render_system() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wp_version;

		$checks = array(
			array(
				'label' => 'PHP',
				'value' => PHP_VERSION,
				'ok'    => version_compare( PHP_VERSION, '7.4', '>=' ),
			),
			array(
				'label' => 'WordPress',
				'value' => $wp_version,
				'ok'    => version_compare( $wp_version, '5.8', '>=' ),
			),
			array(
				'label' => 'Chuyển ảnh WebP',
				'value' => PLS_WebP::supported() ? 'Hỗ trợ' : 'Không hỗ trợ',
				'ok'    => PLS_WebP::supported(),
			),
			array(
				'label' => 'Đường dẫn tĩnh',
				'value' => get_option( 'permalink_structure' ) ? 'Đã bật' : 'Chưa bật',
				'ok'    => (bool) get_option( 'permalink_structure' ),
			),
		);

		$modules = array(
			array(
				'name'   => 'Website',
				'active' => true,
				'url'    => admin_url( 'admin.php?page=projifylab-website' ),
			),
			array(
				'name'   => 'Utilities',
				'active' => defined( 'PLU_VERSION' ),
				'url'    => defined( 'PLU_VERSION' ) ? admin_url( 'admin.php?page=projifylab-utilities' ) : admin_url( 'plugins.php' ),
			),
		);
		/**
		 * Tính năng mới tự thêm vào danh sách.
		 * Mỗi phần tử: [ 'name' => '', 'active' => bool, 'url' => '' ].
		 */
		$modules = apply_filters( 'projifylab_system_modules', $modules );
		?>
		<div class="wrap pls-wrap">
			<?php self::header( 'System' ); ?>

			<div class="pls-grid pls-grid--2">
				<section class="pls-card">
					<h2>Tính năng</h2>
					<ul class="pls-list">
						<?php foreach ( $modules as $m ) : ?>
							<li class="pls-list__row">
								<span class="pls-list__name"><?php echo esc_html( $m['name'] ); ?></span>
								<?php if ( $m['active'] ) : ?>
									<span class="pls-badge pls-badge--ok">Đang bật</span>
								<?php else : ?>
									<span class="pls-badge pls-badge--off">Chưa cài</span>
								<?php endif; ?>
								<a class="pls-link" href="<?php echo esc_url( $m['url'] ); ?>">Mở</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>

				<section class="pls-card">
					<h2>Máy chủ</h2>
					<ul class="pls-list">
						<?php foreach ( $checks as $c ) : ?>
							<li class="pls-list__row">
								<span class="pls-list__name"><?php echo esc_html( $c['label'] ); ?></span>
								<span class="pls-list__value"><?php echo esc_html( $c['value'] ); ?></span>
								<span class="pls-dot <?php echo $c['ok'] ? 'pls-dot--ok' : 'pls-dot--warn'; ?>" aria-label="<?php echo $c['ok'] ? 'Đạt' : 'Cần kiểm tra'; ?>"></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			</div>

			<?php do_action( 'projifylab_system_page' ); ?>
		</div>
		<?php
	}
}
