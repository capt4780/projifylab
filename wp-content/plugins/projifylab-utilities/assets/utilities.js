/* ProjifyLab Utilities – quản trị */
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
		if (window.confirm('Xoá ' + name + '? Thay đổi có hiệu lực sau khi bấm “Lưu thay đổi”.')) {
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
		$(this).text($row.hasClass('is-collapsed') ? 'Sửa' : 'Thu gọn');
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
