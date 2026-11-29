/* ProjifyLab System – chọn ảnh nền trang chủ */
(function ($) {
	'use strict';
	$(document).on('click', '.pls-js-pick', function (e) {
		e.preventDefault();
		var $box = $(this).closest('.pls-bg');
		var key = $box.data('key');
		var frame = wp.media({
			title: key === 'landscape' ? 'Ảnh nền màn hình ngang' : 'Ảnh nền màn hình dọc',
			library: { type: 'image' },
			button: { text: 'Dùng ảnh này' },
			multiple: false
		});
		frame.on('select', function () {
			var a = frame.state().get('selection').first().toJSON();
			$box.find('input[type=hidden]').val(a.id);
			var url = (a.sizes && a.sizes.large) ? a.sizes.large.url : a.url;
			$box.find('.pls-bg__img').attr('src', url).prop('hidden', false);
			$box.find('.pls-bg__info').text(a.width + '×' + a.height + ' px · Bấm “Lưu thay đổi” để chuyển WebP');
		});
		frame.open();
	});
})(jQuery);
