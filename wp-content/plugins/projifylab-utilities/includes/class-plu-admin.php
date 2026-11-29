<?php
/**
 * Menu con "Utilities" trong Projifylab System: Cập nhật app · Kho APK · Tiện ích.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PLU_Admin {

	const SLUG = 'projifylab-utilities';

	public static function init() {
		add_action( 'projifylab_system_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_plu_release_upload', array( __CLASS__, 'release_upload' ) );
		add_action( 'admin_post_plu_release_use', array( __CLASS__, 'release_use' ) );
		add_action( 'admin_post_plu_release_force', array( __CLASS__, 'release_force' ) );
		add_action( 'admin_post_plu_app_add', array( __CLASS__, 'app_add' ) );
		add_action( 'admin_post_plu_app_op', array( __CLASS__, 'app_op' ) );
		add_action( 'admin_post_plu_app_edit', array( __CLASS__, 'app_edit' ) );
		add_action( 'admin_post_plu_utilities_save', array( __CLASS__, 'utilities_save' ) );
	}

	public static function menu( $parent ) {
		add_submenu_page( $parent, 'Utilities', 'Utilities', 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'plu-admin', PLU_URL . 'assets/utilities.js', array( 'jquery' ), PLU_VERSION, true );
	}

	private static function tabs() {
		return array(
			'update'    => 'Cập nhật app',
			'apps'      => 'Kho APK',
			'utilities' => 'Tiện ích',
		);
	}

	private static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'update'; // phpcs:ignore
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'update';
	}

	private static function page_url( $tab, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
	}

	private static function guard( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Không có quyền.' );
		}
		check_admin_referer( $nonce );
	}

	private static function back( $tab, $msg, $type = 'success' ) {
		set_transient( 'plu_msg_' . get_current_user_id(), array( 'm' => $msg, 't' => $type ), 120 );
		wp_safe_redirect( self::page_url( $tab ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Biểu tượng                                                          */
	/* ------------------------------------------------------------------ */

	private static function svg( $name ) {
		$p = array(
			'up'     => '<path d="M12 19V5M6 11l6-6 6 6"/>',
			'down'   => '<path d="M12 5v14M6 13l6 6 6-6"/>',
			'eye'    => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			'eyeoff' => '<path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.6 6.6C3.9 8.4 2 12 2 12s3.6 7 10 7a9.6 9.6 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
			'edit'   => '<path d="M4 20h4L19 9l-4-4L4 16v4z"/><path d="M13.5 6.5l4 4"/>',
			'trash'  => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
			'file'   => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
			'down2'  => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
			'plus'   => '<path d="M12 5v14M5 12h14"/>',
			'refresh'=> '<path d="M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7"/>',
		);
		return '<svg class="plu-svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $p[ $name ] ?? '' ) . '</svg>';
	}

	private static function apk_icon() {
		return '<span class="plu-apk-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/></svg><b>APK</b></span>';
	}

	private static function size( $b ) {
		$b = (int) $b;
		if ( $b <= 0 ) {
			return '';
		}
		return $b >= 1048576 ? number_format_i18n( $b / 1048576, 1 ) . ' MB' : number_format_i18n( $b / 1024, 0 ) . ' KB';
	}

	private static function when( $t ) {
		return $t ? wp_date( 'd/m/Y H:i', (int) $t ) : '';
	}

	/* ------------------------------------------------------------------ */
	/* Cập nhật app                                                        */
	/* ------------------------------------------------------------------ */

	public static function release_upload() {
		self::guard( 'plu_release_upload' );
		$f = $_FILES['apk'] ?? null; // phpcs:ignore
		if ( ! $f || ! empty( $f['error'] ) ) {
			$code = $f['error'] ?? UPLOAD_ERR_NO_FILE;
			if ( UPLOAD_ERR_INI_SIZE === $code || UPLOAD_ERR_FORM_SIZE === $code ) {
				self::back( 'update', 'File lớn hơn giới hạn tải lên của hosting (' . size_format( wp_max_upload_size() ) . ').', 'error' );
			}
			self::back( 'update', 'Chưa chọn file APK.', 'error' );
		}
		if ( ! is_uploaded_file( $f['tmp_name'] ) ) {
			self::back( 'update', 'Không nhận được file.', 'error' );
		}
		$tmp = wp_tempnam( 'plu-manual.apk' );
		if ( ! @move_uploaded_file( $f['tmp_name'], $tmp ) ) { // phpcs:ignore
			self::back( 'update', 'Không nhận được file.', 'error' );
		}
		$r = PLU_Releases::add( $tmp, 'manual' );
		if ( file_exists( $tmp ) ) {
			@unlink( $tmp ); // phpcs:ignore
		}
		if ( is_wp_error( $r ) ) {
			self::back( 'update', $r->get_error_message(), 'error' );
		}
		if ( ! empty( $r['existed'] ) ) {
			self::back( 'update', 'Bản ' . $r['version_name'] . ' (' . $r['version_code'] . ') đã có sẵn.', 'warning' );
		}
		self::back( 'update', 'Đang phát hành ' . $r['version_name'] . ' (' . $r['version_code'] . ').' );
	}

	public static function release_use() {
		self::guard( 'plu_release_use' );
		$code = absint( $_POST['code'] ?? 0 ); // phpcs:ignore
		if ( PLU_Releases::use_version( $code ) ) {
			$r = PLU_Releases::current();
			self::back( 'update', 'Đang phát hành ' . $r['version_name'] . ' (' . $r['version_code'] . ').' );
		}
		self::back( 'update', 'Không tìm thấy bản này.', 'error' );
	}

	public static function release_force() {
		self::guard( 'plu_release_force' );
		PLU_Releases::set_force( ! empty( $_POST['force'] ) ); // phpcs:ignore
		self::back( 'update', PLU_Releases::force() ? 'Đã bật bắt buộc cập nhật.' : 'Đã tắt bắt buộc cập nhật.' );
	}

	private static function tab_update() {
		$cur  = PLU_Releases::current();
		$all  = PLU_Releases::all();
		$gh   = PLU_Releases::github_last();
		$post = esc_url( admin_url( 'admin-post.php' ) );
		?>
		<div class="pls-grid pls-grid--2">
			<section class="pls-card">
				<h2>Đang phát hành</h2>
				<?php if ( $cur ) : ?>
					<div class="plu-release">
						<img class="plu-release__icon" src="<?php echo esc_url( PLU_URL . 'assets/app-icon.jpg' ); ?>" alt="" width="56" height="56">
						<div class="plu-release__text">
							<strong>Utilities <?php echo esc_html( $cur['version_name'] ); ?></strong>
							<span><?php echo esc_html( implode( ' · ', array_filter( array( 'versionCode ' . $cur['version_code'], self::size( $cur['size'] ), self::when( $cur['time'] ) ) ) ) ); ?></span>
						</div>
						<span class="pls-badge <?php echo 'github' === $cur['source'] ? 'pls-badge--blue' : 'pls-badge--off'; ?>"><?php echo 'github' === $cur['source'] ? 'GitHub' : 'Thủ công'; ?></span>
					</div>
					<form method="post" action="<?php echo $post; // phpcs:ignore ?>" class="plu-force">
						<input type="hidden" name="action" value="plu_release_force">
						<?php wp_nonce_field( 'plu_release_force' ); ?>
						<label class="plu-switch">
							<input type="checkbox" name="force" value="1" <?php checked( PLU_Releases::force() ); ?> onchange="this.form.submit()">
							<span class="plu-switch__track" aria-hidden="true"></span>
							<span>Bắt buộc cập nhật</span>
						</label>
						<noscript><button type="submit" class="pls-btn">Lưu</button></noscript>
					</form>
				<?php else : ?>
					<p class="pls-empty">Chưa có bản nào</p>
				<?php endif; ?>
			</section>

			<section class="pls-card">
				<h2>Cập nhật thủ công</h2>
				<form method="post" action="<?php echo $post; // phpcs:ignore ?>" enctype="multipart/form-data" class="plu-upload">
					<input type="hidden" name="action" value="plu_release_upload">
					<?php wp_nonce_field( 'plu_release_upload' ); ?>
					<label class="pls-btn plu-upload__pick">
						<?php echo self::svg( 'file' ); // phpcs:ignore ?>
						<span class="plu-js-file-name">Chọn file APK</span>
						<input type="file" name="apk" accept=".apk,application/vnd.android.package-archive" required class="plu-js-file">
					</label>
					<button type="submit" class="pls-btn pls-btn--primary">Cập nhật</button>
				</form>
			</section>
		</div>

		<section class="pls-card">
			<div class="plu-card-head">
				<h2>Tự động từ GitHub</h2>
				<?php if ( $gh ) : ?>
					<span class="pls-badge pls-badge--ok">Đang hoạt động</span>
				<?php else : ?>
					<span class="pls-badge pls-badge--off">Chưa nhận bản nào</span>
				<?php endif; ?>
			</div>
			<ul class="pls-list">
				<li class="pls-list__row"><span class="pls-list__name">Lần cuối</span><span class="pls-list__value"><?php echo $gh ? esc_html( self::when( $gh ) ) : '—'; ?></span></li>
				<li class="pls-list__row"><span class="pls-list__name">Địa chỉ nhận</span><span class="pls-list__value"><code><?php echo esc_html( rest_url( 'projifylab/v1/utilities/release' ) ); ?></code></span></li>
			</ul>
		</section>

		<section class="pls-card">
			<h2>Các bản trước</h2>
			<?php if ( ! $all ) : ?>
				<p class="pls-empty">Chưa có bản nào</p>
			<?php else : ?>
				<ul class="pls-list">
					<?php foreach ( $all as $r ) : $is_cur = $cur && (int) $cur['version_code'] === (int) $r['version_code']; ?>
						<li class="pls-list__row">
							<span class="pls-list__name"><?php echo esc_html( $r['version_name'] ); ?> <span class="plu-dim">(<?php echo (int) $r['version_code']; ?>)</span></span>
							<span class="pls-list__value plu-hide-sm"><?php echo esc_html( implode( ' · ', array_filter( array( self::size( $r['size'] ), self::when( $r['time'] ) ) ) ) ); ?></span>
							<span class="pls-badge <?php echo 'github' === $r['source'] ? 'pls-badge--blue' : 'pls-badge--off'; ?>"><?php echo 'github' === $r['source'] ? 'GitHub' : 'Thủ công'; ?></span>
							<a class="pls-btn pls-btn--icon" href="<?php echo esc_url( PLU_Releases::url( $r ) ); ?>" aria-label="Tải về" title="Tải về"><?php echo self::svg( 'down2' ); // phpcs:ignore ?></a>
							<?php if ( $is_cur ) : ?>
								<span class="pls-badge pls-badge--ok">Đang phát hành</span>
							<?php else : ?>
								<form method="post" action="<?php echo $post; // phpcs:ignore ?>">
									<input type="hidden" name="action" value="plu_release_use">
									<input type="hidden" name="code" value="<?php echo (int) $r['version_code']; ?>">
									<?php wp_nonce_field( 'plu_release_use' ); ?>
									<button type="submit" class="pls-btn">Dùng lại</button>
								</form>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Kho APK                                                             */
	/* ------------------------------------------------------------------ */

	private static function save_apps( $apps ) {
		update_option( PLU_Data::OPT_APPS, array_values( $apps ), false );
	}

	/** Đọc thông tin APK từ Drive và ghi vào mục. Lỗi thì vẫn giữ mục. */
	private static function fill_info( &$a ) {
		$info = PLU_Data::fetch_apk_info( $a['drive_url'] );
		if ( is_wp_error( $info ) ) {
			$a['info_ok'] = 0;
			return false;
		}
		$a['package']      = $info['package'];
		$a['version_code'] = (int) $info['version_code'];
		$a['version_name'] = $info['version_name'];
		$a['size']         = (int) $info['size'];
		$a['sha256']       = $info['sha256'];
		$a['info_ok']      = 1;
		return true;
	}

	public static function app_add() {
		self::guard( 'plu_app_add' );
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ); // phpcs:ignore
		$url  = esc_url_raw( trim( wp_unslash( $_POST['drive_url'] ?? '' ) ) ); // phpcs:ignore
		if ( '' === $name || '' === $url ) {
			self::back( 'apps', 'Thiếu tên hoặc link.', 'error' );
		}
		$a = array(
			'id'        => strtolower( wp_generate_password( 10, false, false ) ),
			'name'      => $name,
			'drive_url' => $url,
			'enabled'   => 1,
		);
		$ok     = self::fill_info( $a );
		$apps   = PLU_Data::get_apps();
		$apps[] = $a;
		self::save_apps( $apps );
		if ( $ok ) {
			self::back( 'apps', 'Đã thêm ' . $name . ' ' . $a['version_name'] . '.' );
		}
		self::back( 'apps', 'Đã thêm ' . $name . '. Chưa đọc được thông tin APK từ link.', 'warning' );
	}

	public static function app_edit() {
		self::guard( 'plu_app_edit' );
		$id   = sanitize_key( $_POST['id'] ?? '' ); // phpcs:ignore
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ); // phpcs:ignore
		$url  = esc_url_raw( trim( wp_unslash( $_POST['drive_url'] ?? '' ) ) ); // phpcs:ignore
		$apps = PLU_Data::get_apps();
		foreach ( $apps as &$a ) {
			if ( $a['id'] !== $id ) {
				continue;
			}
			if ( '' !== $name ) {
				$a['name'] = $name;
			}
			$changed = '' !== $url && $url !== ( $a['drive_url'] ?? '' );
			if ( '' !== $url ) {
				$a['drive_url'] = $url;
			}
			$ok = true;
			if ( $changed || empty( $a['info_ok'] ) ) {
				$ok = self::fill_info( $a );
			}
			self::save_apps( $apps );
			self::back( 'apps', $ok ? 'Đã lưu ' . $a['name'] . '.' : 'Đã lưu ' . $a['name'] . '. Chưa đọc được thông tin APK từ link.', $ok ? 'success' : 'warning' );
		}
		self::back( 'apps', 'Không tìm thấy mục này.', 'error' );
	}

	public static function app_op() {
		self::guard( 'plu_app_op' );
		$id   = sanitize_key( $_POST['id'] ?? '' ); // phpcs:ignore
		$op   = sanitize_key( $_POST['op'] ?? '' ); // phpcs:ignore
		$apps = PLU_Data::get_apps();
		$i    = null;
		foreach ( $apps as $k => $a ) {
			if ( ( $a['id'] ?? '' ) === $id ) {
				$i = $k;
				break;
			}
		}
		if ( null === $i ) {
			self::back( 'apps', 'Không tìm thấy mục này.', 'error' );
		}
		$msg = '';
		switch ( $op ) {
			case 'up':
				if ( $i > 0 ) {
					$t = $apps[ $i - 1 ]; $apps[ $i - 1 ] = $apps[ $i ]; $apps[ $i ] = $t;
				}
				break;
			case 'down':
				if ( $i < count( $apps ) - 1 ) {
					$t = $apps[ $i + 1 ]; $apps[ $i + 1 ] = $apps[ $i ]; $apps[ $i ] = $t;
				}
				break;
			case 'toggle':
				$apps[ $i ]['enabled'] = empty( $apps[ $i ]['enabled'] ) ? 1 : 0;
				$msg = ( $apps[ $i ]['enabled'] ? 'Đã hiện ' : 'Đã ẩn ' ) . $apps[ $i ]['name'] . '.';
				break;
			case 'refresh':
				$ok  = self::fill_info( $apps[ $i ] );
				$msg = $ok ? 'Đã đọc lại ' . $apps[ $i ]['name'] . ' ' . $apps[ $i ]['version_name'] . '.' : 'Chưa đọc được thông tin APK từ link.';
				self::save_apps( $apps );
				self::back( 'apps', $msg, $ok ? 'success' : 'warning' );
				break;
			case 'delete':
				$msg = 'Đã xoá ' . $apps[ $i ]['name'] . '.';
				unset( $apps[ $i ] );
				break;
		}
		self::save_apps( $apps );
		if ( '' === $msg ) {
			wp_safe_redirect( self::page_url( 'apps' ) );
			exit;
		}
		self::back( 'apps', $msg );
	}

	private static function op_button( $id, $op, $icon, $label, $class = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( 'delete' === $op ? ' class="plu-js-confirm"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="plu_app_op"><input type="hidden" name="id" value="' . esc_attr( $id ) . '"><input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
		wp_nonce_field( 'plu_app_op' );
		echo '<button type="submit" class="pls-btn pls-btn--icon ' . esc_attr( $class ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">' . self::svg( $icon ) . '</button>'; // phpcs:ignore
		echo '</form>';
	}

	private static function tab_apps() {
		$apps = PLU_Data::get_apps();
		$post = esc_url( admin_url( 'admin-post.php' ) );
		?>
		<section class="pls-card">
			<h2>Thêm ứng dụng</h2>
			<form method="post" action="<?php echo $post; // phpcs:ignore ?>" class="plu-add">
				<input type="hidden" name="action" value="plu_app_add">
				<?php wp_nonce_field( 'plu_app_add' ); ?>
				<div class="pls-field plu-add__name">
					<label for="plu-add-name">Tên</label>
					<input id="plu-add-name" type="text" name="name" required>
				</div>
				<div class="pls-field plu-add__url">
					<label for="plu-add-url">Link Google Drive</label>
					<input id="plu-add-url" type="url" name="drive_url" required>
				</div>
				<button type="submit" class="pls-btn pls-btn--primary plu-add__btn plu-js-busy"><?php echo self::svg( 'plus' ); // phpcs:ignore ?>Thêm</button>
			</form>
		</section>

		<section class="pls-card">
			<div class="plu-card-head">
				<h2>Kho APK <span class="pls-badge pls-badge--blue"><?php echo count( $apps ); ?></span></h2>
			</div>
			<?php if ( ! $apps ) : ?>
				<p class="pls-empty">Chưa có ứng dụng nào</p>
			<?php else : ?>
				<div class="pls-rows">
					<?php foreach ( $apps as $a ) :
						$a    = wp_parse_args( $a, array( 'id' => '', 'name' => '', 'drive_url' => '', 'package' => '', 'version_name' => '', 'size' => 0, 'size_mb' => '', 'enabled' => 1 ) );
						$size = $a['size'] ? self::size( $a['size'] ) : ( $a['size_mb'] ? $a['size_mb'] . ' MB' : '' );
						$meta = implode( ' · ', array_filter( array( $a['package'], $a['version_name'], $size ) ) );
						?>
						<div class="pls-row is-collapsed<?php echo $a['enabled'] ? '' : ' is-off'; ?>">
							<div class="pls-row__head">
								<?php echo self::apk_icon(); // phpcs:ignore ?>
								<div class="pls-row__title">
									<strong><?php echo esc_html( $a['name'] ); ?></strong>
									<span><?php echo '' !== $meta ? esc_html( $meta ) : '—'; ?></span>
								</div>
								<?php if ( ! $a['enabled'] ) : ?><span class="pls-badge pls-badge--off">Đang ẩn</span><?php endif; ?>
								<div class="pls-row__tools">
									<?php
									self::op_button( $a['id'], 'up', 'up', 'Lên trên' );
									self::op_button( $a['id'], 'down', 'down', 'Xuống dưới' );
									self::op_button( $a['id'], 'toggle', $a['enabled'] ? 'eye' : 'eyeoff', $a['enabled'] ? 'Ẩn' : 'Hiện' );
									?>
									<button type="button" class="pls-btn pls-btn--icon plu-js-toggle" aria-label="Sửa" title="Sửa"><?php echo self::svg( 'edit' ); // phpcs:ignore ?></button>
									<?php self::op_button( $a['id'], 'delete', 'trash', 'Xoá', 'pls-btn--danger' ); ?>
								</div>
							</div>
							<div class="pls-row__body">
								<form method="post" action="<?php echo $post; // phpcs:ignore ?>" class="plu-add">
									<input type="hidden" name="action" value="plu_app_edit">
									<input type="hidden" name="id" value="<?php echo esc_attr( $a['id'] ); ?>">
									<?php wp_nonce_field( 'plu_app_edit' ); ?>
									<div class="pls-field plu-add__name">
										<label>Tên</label>
										<input type="text" name="name" value="<?php echo esc_attr( $a['name'] ); ?>" required>
									</div>
									<div class="pls-field plu-add__url">
										<label>Link Google Drive</label>
										<input type="url" name="drive_url" value="<?php echo esc_attr( $a['drive_url'] ); ?>" required>
									</div>
									<button type="submit" class="pls-btn pls-btn--primary plu-add__btn plu-js-busy">Lưu</button>
								</form>
								<div class="plu-row-extra">
									<?php self::op_button( $a['id'], 'refresh', 'refresh', 'Đọc lại thông tin' ); ?>
									<?php if ( ! empty( $a['sha256'] ) ) : ?><code class="plu-dim">SHA-256 <?php echo esc_html( substr( $a['sha256'], 0, 16 ) ); ?>…</code><?php endif; ?>
								</div>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Tiện ích                                                            */
	/* ------------------------------------------------------------------ */

	public static function utilities_save() {
		self::guard( 'plu_utilities_save' );
		$post   = wp_unslash( $_POST ); // phpcs:ignore
		$native = PLU_Data::native_utilities();
		$out    = array();
		foreach ( (array) ( $post['utilities'] ?? array() ) as $t ) {
			if ( ! is_array( $t ) ) {
				continue;
			}
			$key = sanitize_key( $t['key'] ?? '' );
			if ( '' === $key ) {
				$key = 'web-' . strtolower( wp_generate_password( 6, false, false ) );
			}
			$is_native = isset( $native[ $key ] );
			$url       = esc_url_raw( trim( $t['url'] ?? '' ) );
			if ( ! $is_native && '' === $url ) {
				continue;
			}
			$out[] = array(
				'key'     => $key,
				'name'    => sanitize_text_field( $t['name'] ?? '' ),
				'enabled' => empty( $t['enabled'] ) ? 0 : 1,
				'url'     => $is_native ? '' : $url,
				'icon_id' => $is_native ? 0 : absint( $t['icon_id'] ?? 0 ),
			);
		}
		update_option( PLU_Data::OPT_UTILITIES, $out, false );
		self::back( 'utilities', 'Đã lưu.' );
	}

	private static function utility_row( $i, $t ) {
		$t         = wp_parse_args( $t, array( 'key' => '', 'type' => 'web', 'name' => '', 'enabled' => 1, 'url' => '', 'icon_id' => 0 ) );
		$is_native = 'native' === $t['type'];
		$p         = 'utilities[' . $i . ']';
		$new       = ! $is_native && '' === $t['url'];
		$icon      = ( ! $is_native && $t['icon_id'] ) ? wp_get_attachment_image_url( (int) $t['icon_id'], 'thumbnail' ) : '';
		?>
		<div class="pls-row<?php echo $new ? '' : ' is-collapsed'; ?>">
			<div class="pls-row__head">
				<label class="plu-switch" title="Bật/tắt">
					<input type="checkbox" name="<?php echo esc_attr( $p ); ?>[enabled]" value="1" <?php checked( ! empty( $t['enabled'] ) ); ?> aria-label="Bật">
					<span class="plu-switch__track" aria-hidden="true"></span>
				</label>
				<?php if ( ! $is_native ) : ?><img class="pls-row__icon plu-head-icon" src="<?php echo esc_url( (string) $icon ); ?>" alt=""><?php endif; ?>
				<div class="pls-row__title">
					<strong class="plu-head-name"><?php echo esc_html( $t['name'] ? $t['name'] : '…' ); ?></strong>
					<span><?php echo $is_native ? 'Có sẵn' : esc_html( $t['url'] ? $t['url'] : 'Web' ); ?></span>
				</div>
				<div class="pls-row__tools">
					<button type="button" class="pls-btn pls-btn--icon plu-js-up" aria-label="Lên trên" title="Lên trên"><?php echo self::svg( 'up' ); // phpcs:ignore ?></button>
					<button type="button" class="pls-btn pls-btn--icon plu-js-down" aria-label="Xuống dưới" title="Xuống dưới"><?php echo self::svg( 'down' ); // phpcs:ignore ?></button>
					<button type="button" class="pls-btn pls-btn--icon plu-js-toggle" aria-label="Sửa" title="Sửa"><?php echo self::svg( 'edit' ); // phpcs:ignore ?></button>
					<?php if ( ! $is_native ) : ?>
						<button type="button" class="pls-btn pls-btn--icon pls-btn--danger plu-js-remove" aria-label="Xoá" title="Xoá"><?php echo self::svg( 'trash' ); // phpcs:ignore ?></button>
					<?php endif; ?>
				</div>
			</div>
			<div class="pls-row__body">
				<input type="hidden" name="<?php echo esc_attr( $p ); ?>[key]" value="<?php echo esc_attr( $t['key'] ); ?>">
				<div class="pls-fields">
					<div class="pls-field">
						<label>Tên</label>
						<input type="text" name="<?php echo esc_attr( $p ); ?>[name]" value="<?php echo esc_attr( $t['name'] ); ?>" class="plu-js-name">
					</div>
					<?php if ( ! $is_native ) : ?>
						<div class="pls-field">
							<label>Link</label>
							<input type="url" name="<?php echo esc_attr( $p ); ?>[url]" value="<?php echo esc_attr( $t['url'] ); ?>" required>
						</div>
						<div class="pls-field plu-icon">
							<span class="pls-label">Icon</span>
							<div class="plu-icon__row">
								<img class="pls-row__icon plu-icon__img" src="<?php echo esc_url( (string) $icon ); ?>" alt=""<?php echo $icon ? '' : ' hidden'; ?>>
								<input type="hidden" name="<?php echo esc_attr( $p ); ?>[icon_id]" value="<?php echo esc_attr( $t['icon_id'] ? $t['icon_id'] : '' ); ?>">
								<button type="button" class="pls-btn plu-js-icon">Chọn icon</button>
								<button type="button" class="pls-btn pls-btn--icon pls-btn--ghost plu-js-icon-clear" aria-label="Bỏ icon" title="Bỏ icon"<?php echo $icon ? '' : ' hidden'; ?>><?php echo self::svg( 'trash' ); // phpcs:ignore ?></button>
							</div>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	private static function tab_utilities() {
		$items = PLU_Data::get_utilities();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="plu-form">
			<input type="hidden" name="action" value="plu_utilities_save">
			<?php wp_nonce_field( 'plu_utilities_save' ); ?>
			<section class="pls-card">
				<div class="plu-card-head">
					<h2>Tiện ích</h2>
					<button type="button" class="pls-btn plu-js-add" data-tpl="plu-tpl-utility" data-target="#plu-utilities"><?php echo self::svg( 'plus' ); // phpcs:ignore ?>Tiện ích web</button>
				</div>
				<div class="pls-rows" id="plu-utilities">
					<?php
					foreach ( $items as $i => $t ) {
						self::utility_row( $i, $t );
					}
					?>
				</div>
				<div class="pls-card__foot">
					<button type="submit" class="pls-btn pls-btn--primary">Lưu</button>
				</div>
			</section>
			<template id="plu-tpl-utility"><?php self::utility_row( '__i__', array() ); ?></template>
		</form>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Trang                                                               */
	/* ------------------------------------------------------------------ */

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab = self::current_tab();
		$msg = get_transient( 'plu_msg_' . get_current_user_id() );
		if ( $msg ) {
			delete_transient( 'plu_msg_' . get_current_user_id() );
		}
		?>
		<div class="wrap pls-wrap plu-wrap">
			<?php PLS_Admin::header( 'Utilities' ); ?>

			<nav class="pls-tabs" aria-label="Utilities">
				<?php foreach ( self::tabs() as $key => $label ) : ?>
					<a class="pls-tab <?php echo $key === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( self::page_url( $key ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php
			if ( is_array( $msg ) ) {
				PLS_Admin::notice( esc_html( $msg['m'] ), $msg['t'] );
			}
			call_user_func( array( __CLASS__, 'tab_' . $tab ) );
			?>
		</div>
		<?php
	}
}
