<?php
/**
 * Menu con "Utilities" trong Projifylab System.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PLU_Admin {

	const SLUG = 'projifylab-utilities';

	public static function init() {
		add_action( 'projifylab_system_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_plu_save', array( __CLASS__, 'save' ) );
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
			'browser'   => 'Trình duyệt',
			'connect'   => 'Kết nối',
		);
	}

	private static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'update';
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'update';
	}

	/* ------------------------------------------------------------------ */
	/* Lưu                                                                 */
	/* ------------------------------------------------------------------ */

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Không có quyền.' );
		}
		check_admin_referer( 'plu_save' );
		$tab  = isset( $_POST['tab'] ) ? sanitize_key( $_POST['tab'] ) : 'update';
		$post = wp_unslash( $_POST );

		switch ( $tab ) {
			case 'update':
				$u = isset( $post['update'] ) && is_array( $post['update'] ) ? $post['update'] : array();
				update_option( PLU_Data::OPT_UPDATE, array(
					'version_code' => absint( $u['version_code'] ?? 0 ) ?: '',
					'version_name' => sanitize_text_field( $u['version_name'] ?? '' ),
					'drive_url'    => esc_url_raw( trim( $u['drive_url'] ?? '' ) ),
					'mirror_url'   => esc_url_raw( trim( $u['mirror_url'] ?? '' ) ),
					'size_mb'      => sanitize_text_field( $u['size_mb'] ?? '' ),
					'sha256'       => preg_replace( '/[^a-fA-F0-9]/', '', (string) ( $u['sha256'] ?? '' ) ),
					'changelog'    => sanitize_textarea_field( $u['changelog'] ?? '' ),
					'force'        => empty( $u['force'] ) ? 0 : 1,
				), false );
				break;

			case 'apps':
				$out = array();
				foreach ( (array) ( $post['apps'] ?? array() ) as $a ) {
					if ( ! is_array( $a ) ) {
						continue;
					}
					$name = sanitize_text_field( $a['name'] ?? '' );
					if ( '' === $name ) {
						continue;
					}
					$out[] = array(
						'id'           => sanitize_key( $a['id'] ?? '' ) ?: wp_generate_password( 10, false, false ),
						'name'         => $name,
						'package'      => preg_replace( '/[^A-Za-z0-9_.]/', '', (string) ( $a['package'] ?? '' ) ),
						'icon_id'      => absint( $a['icon_id'] ?? 0 ),
						'version_code' => absint( $a['version_code'] ?? 0 ) ?: '',
						'version_name' => sanitize_text_field( $a['version_name'] ?? '' ),
						'size_mb'      => sanitize_text_field( $a['size_mb'] ?? '' ),
						'drive_url'    => esc_url_raw( trim( $a['drive_url'] ?? '' ) ),
						'mirror_url'   => esc_url_raw( trim( $a['mirror_url'] ?? '' ) ),
						'sha256'       => preg_replace( '/[^a-fA-F0-9]/', '', (string) ( $a['sha256'] ?? '' ) ),
						'changelog'    => sanitize_textarea_field( $a['changelog'] ?? '' ),
						'enabled'      => empty( $a['enabled'] ) ? 0 : 1,
					);
				}
				update_option( PLU_Data::OPT_APPS, $out, false );
				break;

			case 'utilities':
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
				break;

			case 'browser':
				$out = array();
				foreach ( (array) ( $post['bookmarks'] ?? array() ) as $b ) {
					$url = esc_url_raw( trim( $b['url'] ?? '' ) );
					if ( '' === $url ) {
						continue;
					}
					$out[] = array(
						'title' => sanitize_text_field( $b['title'] ?? '' ),
						'url'   => $url,
					);
				}
				update_option( PLU_Data::OPT_BOOKMARKS, $out, false );
				break;
		}

		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'tab' => $tab, 'saved' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Giao diện                                                           */
	/* ------------------------------------------------------------------ */

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab = self::current_tab();
		?>
		<div class="wrap pls-wrap">
			<?php PLS_Admin::header( 'Utilities' ); ?>

			<nav class="pls-tabs" aria-label="Mục quản lý">
				<?php foreach ( self::tabs() as $key => $label ) : ?>
					<a class="pls-tab <?php echo $key === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => $key ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php
			if ( isset( $_GET['saved'] ) ) {
				PLS_Admin::notice( 'Đã lưu. App sẽ nhận thay đổi ở lần mở tiếp theo.' );
			}

			if ( 'connect' === $tab ) {
				self::tab_connect();
			} else {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="plu-form">';
				echo '<input type="hidden" name="action" value="plu_save">';
				echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
				wp_nonce_field( 'plu_save' );
				call_user_func( array( __CLASS__, 'tab_' . $tab ) );
				echo '<div class="pls-sticky-save"><button type="submit" class="pls-btn pls-btn--primary">Lưu thay đổi</button></div>';
				echo '</form>';
			}
			?>
		</div>
		<?php
	}

	private static function field( $label, $name, $value, $type = 'text', $attrs = array(), $help = '', $full = false ) {
		$id = 'plu-' . trim( preg_replace( '/[^A-Za-z0-9_]+/', '-', $name ), '-' );
		echo '<div class="pls-field' . ( $full ? ' pls-field--full' : '' ) . '">';
		echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		$extra = '';
		foreach ( $attrs as $k => $v ) {
			$extra .= ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
		}
		if ( 'textarea' === $type ) {
			echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $extra . '>' . esc_textarea( $value ) . '</textarea>';
		} else {
			echo '<input id="' . esc_attr( $id ) . '" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . $extra . '>';
		}
		if ( $help ) {
			echo '<small>' . esc_html( $help ) . '</small>';
		}
		echo '</div>';
	}

	private static function tab_update() {
		$u = PLU_Data::get_update();
		?>
		<section class="pls-card">
			<h2>Bản cập nhật Utilities</h2>
			<div class="pls-fields">
				<?php
				self::field( 'Mã phiên bản (versionCode)', 'update[version_code]', $u['version_code'], 'number', array( 'min' => 1, 'step' => 1 ), 'Số nguyên, bản sau lớn hơn bản trước.' );
				self::field( 'Tên phiên bản', 'update[version_name]', $u['version_name'], 'text', array( 'placeholder' => '1.0.0' ) );
				self::field( 'Link Google Drive', 'update[drive_url]', $u['drive_url'], 'url', array( 'placeholder' => 'https://drive.google.com/file/d/…/view' ), 'File để chế độ “Bất kỳ ai có đường liên kết”.', true );
				self::field( 'Link dự phòng', 'update[mirror_url]', $u['mirror_url'], 'url', array(), 'Dùng khi Google Drive lỗi hoặc bị giới hạn lượt tải.', true );
				self::field( 'Dung lượng (MB)', 'update[size_mb]', $u['size_mb'], 'text', array( 'inputmode' => 'decimal' ) );
				self::field( 'SHA-256', 'update[sha256]', $u['sha256'], 'text', array( 'spellcheck' => 'false' ), 'Không bắt buộc. Có thì app kiểm tra file sau khi tải.' );
				self::field( 'Có gì mới', 'update[changelog]', $u['changelog'], 'textarea', array( 'rows' => 4 ), '', true );
				?>
				<div class="pls-field pls-field--full">
					<label class="pls-check"><input type="checkbox" name="update[force]" value="1" <?php checked( $u['force'] ); ?>> Bắt buộc cập nhật</label>
				</div>
			</div>
		</section>
		<?php
	}

	private static function icon_picker( $name, $id ) {
		$src = $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		echo '<div class="pls-field plu-icon">';
		echo '<span class="pls-label">Icon</span>';
		echo '<div class="plu-icon__row"><img class="pls-row__icon plu-icon__img" src="' . esc_url( (string) $src ) . '" alt=""' . ( $src ? '' : ' hidden' ) . '>';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $id ? $id : '' ) . '">';
		echo '<button type="button" class="pls-btn plu-js-icon">Chọn icon</button>';
		echo '<button type="button" class="pls-btn pls-btn--ghost plu-js-icon-clear"' . ( $src ? '' : ' hidden' ) . '>Bỏ</button></div>';
		echo '</div>';
	}

	private static function row_tools( $removable = true, $collapsible = true ) {
		echo '<div class="pls-row__tools">';
		echo '<button type="button" class="pls-btn pls-btn--icon plu-js-up" aria-label="Lên trên">&#8593;</button>';
		echo '<button type="button" class="pls-btn pls-btn--icon plu-js-down" aria-label="Xuống dưới">&#8595;</button>';
		if ( $collapsible ) {
			echo '<button type="button" class="pls-btn plu-js-toggle">Sửa</button>';
		}
		if ( $removable ) {
			echo '<button type="button" class="pls-btn pls-btn--danger plu-js-remove">Xoá</button>';
		}
		echo '</div>';
	}

	private static function app_row( $i, $a ) {
		$a = wp_parse_args( $a, array(
			'id' => '', 'name' => '', 'package' => '', 'icon_id' => 0, 'version_code' => '', 'version_name' => '',
			'size_mb' => '', 'drive_url' => '', 'mirror_url' => '', 'sha256' => '', 'changelog' => '', 'enabled' => 1,
		) );
		$p     = 'apps[' . $i . ']';
		$icon  = $a['icon_id'] ? wp_get_attachment_image_url( (int) $a['icon_id'], 'thumbnail' ) : '';
		$new   = '' === $a['name'];
		$sub   = trim( ( $a['version_name'] ? 'v' . $a['version_name'] : '' ) . ( $a['size_mb'] ? ' · ' . $a['size_mb'] . ' MB' : '' ), ' ·' );
		?>
		<div class="pls-row<?php echo $new ? '' : ' is-collapsed'; ?>">
			<div class="pls-row__head">
				<img class="pls-row__icon plu-head-icon" src="<?php echo esc_url( (string) $icon ); ?>" alt="">
				<div class="pls-row__title">
					<strong class="plu-head-name"><?php echo esc_html( $a['name'] ? $a['name'] : 'Ứng dụng mới' ); ?></strong>
					<span><?php echo esc_html( $sub ); ?><?php echo empty( $a['enabled'] ) ? ' · Đang ẩn' : ''; ?></span>
				</div>
				<?php self::row_tools(); ?>
			</div>
			<div class="pls-row__body">
				<input type="hidden" name="<?php echo esc_attr( $p ); ?>[id]" value="<?php echo esc_attr( $a['id'] ); ?>">
				<div class="pls-fields">
					<?php
					self::field( 'Tên ứng dụng', $p . '[name]', $a['name'], 'text', array( 'class' => 'plu-js-name', 'required' => 'required' ) );
					self::field( 'Package', $p . '[package]', $a['package'], 'text', array( 'placeholder' => 'com.vidu.app', 'spellcheck' => 'false' ), 'Để app nhận biết đã cài và có bản mới.' );
					self::icon_picker( $p . '[icon_id]', (int) $a['icon_id'] );
					?>
					<div class="pls-field">
						<span class="pls-label">Hiển thị</span>
						<label class="pls-check"><input type="checkbox" name="<?php echo esc_attr( $p ); ?>[enabled]" value="1" <?php checked( ! empty( $a['enabled'] ) ); ?>> Hiện trong Kho APK</label>
					</div>
					<?php
					self::field( 'Mã phiên bản (versionCode)', $p . '[version_code]', $a['version_code'], 'number', array( 'min' => 0, 'step' => 1 ) );
					self::field( 'Tên phiên bản', $p . '[version_name]', $a['version_name'] );
					self::field( 'Link Google Drive', $p . '[drive_url]', $a['drive_url'], 'url', array( 'placeholder' => 'https://drive.google.com/file/d/…/view' ), '', true );
					self::field( 'Link dự phòng', $p . '[mirror_url]', $a['mirror_url'], 'url', array(), '', true );
					self::field( 'Dung lượng (MB)', $p . '[size_mb]', $a['size_mb'], 'text', array( 'inputmode' => 'decimal' ) );
					self::field( 'SHA-256', $p . '[sha256]', $a['sha256'], 'text', array( 'spellcheck' => 'false' ) );
					self::field( 'Ghi chú phiên bản', $p . '[changelog]', $a['changelog'], 'textarea', array( 'rows' => 3 ), '', true );
					?>
				</div>
			</div>
		</div>
		<?php
	}

	private static function tab_apps() {
		$apps = PLU_Data::get_apps();
		?>
		<section class="pls-card">
			<div class="plu-card-head">
				<h2>Kho APK <span class="pls-badge pls-badge--blue"><?php echo count( $apps ); ?></span></h2>
				<button type="button" class="pls-btn pls-btn--primary plu-js-add" data-tpl="plu-tpl-app" data-target="#plu-apps">Thêm ứng dụng</button>
			</div>
			<div class="pls-rows" id="plu-apps">
				<?php
				foreach ( $apps as $i => $a ) {
					self::app_row( $i, $a );
				}
				?>
			</div>
			<?php if ( ! $apps ) : ?>
				<p class="pls-empty plu-empty">Chưa có ứng dụng nào.</p>
			<?php endif; ?>
			<template id="plu-tpl-app"><?php self::app_row( '__i__', array() ); ?></template>
		</section>
		<?php
	}

	private static function utility_row( $i, $t ) {
		$t         = wp_parse_args( $t, array( 'key' => '', 'type' => 'web', 'name' => '', 'enabled' => 1, 'url' => '', 'icon_id' => 0 ) );
		$is_native = 'native' === $t['type'];
		$p         = 'utilities[' . $i . ']';
		$new       = ! $is_native && '' === $t['url'];
		?>
		<div class="pls-row<?php echo $new ? '' : ' is-collapsed'; ?>">
			<div class="pls-row__head">
				<label class="pls-check plu-util-check"><input type="checkbox" name="<?php echo esc_attr( $p ); ?>[enabled]" value="1" <?php checked( ! empty( $t['enabled'] ) ); ?> aria-label="Bật tiện ích"></label>
				<div class="pls-row__title">
					<strong class="plu-head-name"><?php echo esc_html( $t['name'] ? $t['name'] : 'Tiện ích web mới' ); ?></strong>
					<span><?php echo $is_native ? 'Có sẵn trong app' : esc_html( $t['url'] ? $t['url'] : 'Tiện ích web' ); ?></span>
				</div>
				<?php self::row_tools( ! $is_native ); ?>
			</div>
			<div class="pls-row__body">
				<input type="hidden" name="<?php echo esc_attr( $p ); ?>[key]" value="<?php echo esc_attr( $t['key'] ); ?>">
				<div class="pls-fields">
					<?php
					self::field( 'Tên hiển thị', $p . '[name]', $t['name'], 'text', array( 'class' => 'plu-js-name' ) );
					if ( ! $is_native ) {
						self::field( 'Địa chỉ trang web', $p . '[url]', $t['url'], 'url', array( 'placeholder' => 'https://', 'required' => 'required' ) );
						self::icon_picker( $p . '[icon_id]', (int) $t['icon_id'] );
					}
					?>
				</div>
			</div>
		</div>
		<?php
	}

	private static function tab_utilities() {
		$items = PLU_Data::get_utilities();
		?>
		<section class="pls-card">
			<div class="plu-card-head">
				<h2>Tiện ích trên trang chủ app</h2>
				<button type="button" class="pls-btn plu-js-add" data-tpl="plu-tpl-utility" data-target="#plu-utilities">Thêm tiện ích web</button>
			</div>
			<div class="pls-rows" id="plu-utilities">
				<?php
				foreach ( $items as $i => $t ) {
					self::utility_row( $i, $t );
				}
				?>
			</div>
			<template id="plu-tpl-utility"><?php self::utility_row( '__i__', array() ); ?></template>
		</section>
		<?php
	}

	private static function bookmark_row( $i, $b ) {
		$b = wp_parse_args( $b, array( 'title' => '', 'url' => '' ) );
		$p = 'bookmarks[' . $i . ']';
		?>
		<div class="pls-row">
			<div class="pls-row__head plu-bookmark">
				<div class="pls-fields plu-bookmark__fields">
					<?php
					self::field( 'Tên', $p . '[title]', $b['title'] );
					self::field( 'Địa chỉ', $p . '[url]', $b['url'], 'url', array( 'placeholder' => 'https://' ) );
					?>
				</div>
				<?php self::row_tools( true, false ); ?>
			</div>
		</div>
		<?php
	}

	private static function tab_browser() {
		$items = PLU_Data::get_bookmarks();
		?>
		<section class="pls-card">
			<div class="plu-card-head">
				<h2>Trang ghim thêm</h2>
				<button type="button" class="pls-btn plu-js-add" data-tpl="plu-tpl-bookmark" data-target="#plu-bookmarks">Thêm trang</button>
			</div>
			<div class="pls-rows" id="plu-bookmarks">
				<?php
				foreach ( $items as $i => $b ) {
					self::bookmark_row( $i, $b );
				}
				?>
			</div>
			<p class="plu-note">App luôn ghim sẵn <strong>ProjifyLab</strong> và <strong>Google</strong>; các trang dưới đây hiện tiếp theo sau.</p>
			<template id="plu-tpl-bookmark"><?php self::bookmark_row( '__i__', array() ); ?></template>
		</section>
		<?php
	}

	private static function tab_connect() {
		$url      = PLU_Endpoint::url();
		$manifest = PLU_Data::manifest();
		?>
		<div class="pls-grid pls-grid--2">
			<section class="pls-card">
				<h2>Địa chỉ app kết nối</h2>
				<p class="plu-endpoint"><code><?php echo esc_html( $url ); ?></code></p>
				<div class="pls-actions">
					<a class="pls-btn" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener">Xem dữ liệu</a>
				</div>
			</section>
			<section class="pls-card">
				<h2>Dữ liệu đang gửi cho app</h2>
				<ul class="pls-list">
					<li class="pls-list__row"><span class="pls-list__name">Bản cập nhật</span><span class="pls-list__value"><?php echo $manifest['update'] ? esc_html( $manifest['update']['versionName'] . ' (' . $manifest['update']['versionCode'] . ')' ) : 'Chưa có'; ?></span></li>
					<li class="pls-list__row"><span class="pls-list__name">Kho APK</span><span class="pls-list__value"><?php echo (int) count( $manifest['apps'] ); ?> ứng dụng</span></li>
					<li class="pls-list__row"><span class="pls-list__name">Tiện ích đang bật</span><span class="pls-list__value"><?php echo (int) count( $manifest['utilities'] ); ?></span></li>
					<li class="pls-list__row"><span class="pls-list__name">Trang ghim</span><span class="pls-list__value">2 cố định + <?php echo (int) count( $manifest['bookmarks'] ); ?></span></li>
				</ul>
			</section>
		</div>
		<?php
	}
}
