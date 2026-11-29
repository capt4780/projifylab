<?php
/**
 * Tính năng Website: ảnh nền trang chủ (ngang + dọc), tự chuyển WebP.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PLS_Website {

	const OPTION = 'pls_website';
	const SLUG   = 'projifylab-website';

	public static function init() {
		add_action( 'projifylab_system_menu', array( __CLASS__, 'menu' ), 10 );
		add_action( 'admin_post_pls_save_website', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function menu( $parent ) {
		add_submenu_page( $parent, 'Website', 'Website', 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'pls-website', PLS_URL . 'assets/website.js', array( 'jquery' ), PLS_VERSION, true );
	}

	public static function get_option() {
		$opt = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $opt ) ? $opt : array(), array(
			'landscape' => array(),
			'portrait'  => array(),
		) );
	}

	/**
	 * Dữ liệu cho theme. Trống nghĩa là theme dùng ảnh mặc định của theme.
	 */
	public static function get_background() {
		$opt = self::get_option();
		return array(
			'landscape' => self::clean( $opt['landscape'] ),
			'portrait'  => self::clean( $opt['portrait'] ),
		);
	}

	private static function clean( $item ) {
		if ( empty( $item['id'] ) || ! wp_attachment_is_image( (int) $item['id'] ) ) {
			return array();
		}
		return $item;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Không có quyền.' );
		}
		check_admin_referer( 'pls_save_website' );

		$opt    = self::get_option();
		$errors = array();

		foreach ( array( 'landscape', 'portrait' ) as $key ) {
			if ( isset( $_POST[ 'reset_' . $key ] ) ) {
				$opt[ $key ] = array();
				continue;
			}
			$id = isset( $_POST[ $key . '_id' ] ) ? absint( $_POST[ $key . '_id' ] ) : 0;
			if ( ! $id ) {
				continue;
			}
			$unchanged = ! empty( $opt[ $key ]['id'] ) && (int) $opt[ $key ]['id'] === $id && ! empty( $opt[ $key ]['sources'] );
			if ( $unchanged ) {
				continue;
			}
			if ( ! wp_attachment_is_image( $id ) ) {
				$errors[] = 'File đã chọn không phải ảnh.';
				continue;
			}
			$res = PLS_WebP::convert( $id, 'website', 'bg-' . $key );
			if ( is_wp_error( $res ) ) {
				$errors[] = $res->get_error_message();
				continue;
			}
			$opt[ $key ] = $res;
		}

		update_option( self::OPTION, $opt, false );

		$args = array( 'page' => self::SLUG, 'saved' => 1 );
		if ( $errors ) {
			$args['err'] = rawurlencode( implode( ' ', $errors ) );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function default_preview( $key ) {
		if ( function_exists( 'projifylab_theme_default_background' ) ) {
			$d = projifylab_theme_default_background( $key );
			if ( ! empty( $d['sources'] ) ) {
				return reset( $d['sources'] );
			}
		}
		return '';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$opt = self::get_option();
		?>
		<div class="wrap pls-wrap">
			<?php PLS_Admin::header( 'Website' ); ?>

			<?php
			if ( isset( $_GET['saved'] ) ) {
				PLS_Admin::notice( 'Đã lưu ảnh nền trang chủ.' );
			}
			if ( ! empty( $_GET['err'] ) ) {
				PLS_Admin::notice( esc_html( wp_unslash( rawurldecode( $_GET['err'] ) ) ), 'error' );
			}
			if ( ! PLS_WebP::supported() ) {
				PLS_Admin::notice( 'Máy chủ chưa hỗ trợ ghi WebP (cần GD hoặc Imagick có WebP). Ảnh sẽ dùng file gốc.', 'warning' );
			}
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="pls_save_website">
				<?php wp_nonce_field( 'pls_save_website' ); ?>

				<section class="pls-card">
					<h2>Ảnh nền trang chủ</h2>
					<div class="pls-grid pls-grid--bg">
						<?php
						self::picker( 'landscape', 'Màn hình ngang', 'PC, tablet ngang, TV', $opt['landscape'] );
						self::picker( 'portrait', 'Màn hình dọc', 'Điện thoại, tablet dọc', $opt['portrait'] );
						?>
					</div>
				</section>

				<div class="pls-actions">
					<button type="submit" class="pls-btn pls-btn--primary">Lưu thay đổi</button>
				</div>
			</form>
		</div>
		<?php
	}

	private static function picker( $key, $title, $hint, $item ) {
		$has     = ! empty( $item['id'] );
		$preview = '';
		if ( $has ) {
			$preview = ! empty( $item['sources'] ) ? reset( $item['sources'] ) : ( $item['fallback'] ?? '' );
		} else {
			$preview = self::default_preview( $key );
		}
		$ratio = 'landscape' === $key ? 'pls-bg--landscape' : 'pls-bg--portrait';
		?>
		<div class="pls-bg <?php echo esc_attr( $ratio ); ?>" data-key="<?php echo esc_attr( $key ); ?>">
			<div class="pls-bg__frame">
				<img class="pls-bg__img" src="<?php echo esc_url( $preview ); ?>" alt="" <?php echo $preview ? '' : 'hidden'; ?>>
			</div>
			<div class="pls-bg__meta">
				<strong><?php echo esc_html( $title ); ?></strong>
				<span><?php echo esc_html( $hint ); ?></span>
				<span class="pls-bg__info">
					<?php
					if ( $has ) {
						printf(
							'%d×%d px · %s',
							(int) $item['width'],
							(int) $item['height'],
							! empty( $item['webp'] ) ? count( $item['sources'] ) . ' bản WebP' : 'Ảnh gốc'
						);
					} else {
						echo 'Đang dùng ảnh mặc định';
					}
					?>
				</span>
			</div>
			<input type="hidden" name="<?php echo esc_attr( $key ); ?>_id" value="<?php echo esc_attr( $has ? (int) $item['id'] : '' ); ?>">
			<div class="pls-bg__buttons">
				<button type="button" class="pls-btn pls-js-pick">Chọn ảnh</button>
				<?php if ( $has ) : ?>
					<button type="submit" name="reset_<?php echo esc_attr( $key ); ?>" value="1" class="pls-btn pls-btn--ghost">Dùng ảnh mặc định</button>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
