/* Utilities – quản trị */
(function ($) {
	'use strict';
	var seq = 0;

	$(document).on('click', '.plu-js-add', function () {
		var tpl = document.getElementById($(this).data('tpl'));
		if (!tpl) { return; }
		var key = 'n' + Date.now().toString(36) + (seq++);
		var html = tpl.innerHTML.replace(/__i__/g, key);
		var $row = $(html);
		$($(this).data('target')).append($row);
		$('.plu-empty').remove();
		$row.find('input[type=text],input[type=url]').first().trigger('focus');
	});

	$(document).on('click', '.plu-js-remove', function () {
		var $row = $(this).closest('.pls-row');
		var name = $.trim($row.find('.plu-head-name').text()) || 'mục này';
		if (window.confirm('Xoá ' + name + '?')) {
			$row.remove();
		}
	});

	$(document).on('click', '.plu-js-up', function () {
		var $row = $(this).closest('.pls-row');
		$row.prev('.pls-row').before($row);
	});

	$(document).on('click', '.plu-js-down', function () {
		var $row = $(this).closest('.pls-row');
		$row.next('.pls-row').after($row);
	});

	$(document).on('click', '.plu-js-toggle', function () {
		var $row = $(this).closest('.pls-row').toggleClass('is-collapsed');
		$(this).toggleClass('is-active', !$row.hasClass('is-collapsed'));
		if (!$row.hasClass('is-collapsed')) { $row.find('.pls-row__body input[type=text]').first().trigger('focus'); }
	});

	// Tên file APK đã chọn.
	$(document).on('change', '.plu-js-file', function () {
		var f = this.files && this.files[0];
		var $form = $(this).closest('form');
		$form.toggleClass('has-file', !!f);
		$form.find('.plu-js-file-name').text(f ? f.name : 'Chọn file APK');
	});

	// Đang xử lý (server tải file từ Drive có thể mất một lúc).
	$(document).on('submit', 'form', function (e) {
		var $b = $(this).find('.plu-js-busy, button[type=submit].pls-btn--primary');
		setTimeout(function () {
			if (!e.isDefaultPrevented()) { $b.addClass('is-busy').prop('disabled', true); }
		}, 0);
	});

	$(document).on('submit', '.plu-js-confirm', function (e) {
		var name = $.trim($(this).closest('.pls-row').find('.pls-row__title strong').first().text()) || 'mục này';
		if (!window.confirm('Xoá ' + name + '?')) { e.preventDefault(); e.stopImmediatePropagation(); }
	});

	$(document).on('input', '.plu-js-name', function () {
		var v = $.trim($(this).val());
		$(this).closest('.pls-row').find('.plu-head-name').text(v || '…');
	});

	$(document).on('click', '.plu-js-icon', function (e) {
		e.preventDefault();
		var $box = $(this).closest('.plu-icon');
		var frame = wp.media({
			title: 'Chọn icon',
			library: { type: 'image' },
			button: { text: 'Dùng ảnh này' },
			multiple: false
		});
		frame.on('select', function () {
			var a = frame.state().get('selection').first().toJSON();
			var url = (a.sizes && a.sizes.thumbnail) ? a.sizes.thumbnail.url : a.url;
			$box.find('input[type=hidden]').val(a.id);
			$box.find('.plu-icon__img').attr('src', url).prop('hidden', false);
			$box.find('.plu-js-icon-clear').prop('hidden', false);
			$box.closest('.pls-row').find('.plu-head-icon').attr('src', url);
		});
		frame.open();
	});

	$(document).on('click', '.plu-js-icon-clear', function () {
		var $box = $(this).closest('.plu-icon');
		$box.find('input[type=hidden]').val('');
		$box.find('.plu-icon__img').attr('src', '').prop('hidden', true);
		$(this).prop('hidden', true);
		$box.closest('.pls-row').find('.plu-head-icon').attr('src', '');
	});

	// Mục đang thu gọn có ô bắt buộc trống: mở ra để người dùng thấy.
	$(document).on('invalid', '.plu-form :input', function () {
		$(this).closest('.pls-row').removeClass('is-collapsed');
	});
	$('.plu-form').each(function () {
		this.addEventListener('invalid', function (ev) {
			$(ev.target).closest('.pls-row').removeClass('is-collapsed');
		}, true);
	});
})(jQuery);
