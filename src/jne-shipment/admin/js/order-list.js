jQuery(function ($) {
	'use strict';

	if (typeof JNEOrderMeta === 'undefined') return;

	var i18n = JNEOrderMeta.i18n || {};

	function post(action, orderId) {
		return $.post(JNEOrderMeta.ajax_url, { action: action, nonce: JNEOrderMeta.nonce, order_id: orderId });
	}

	// "Kirim JNE" (truck) button in the WooCommerce order list Actions column.
	$(document).on('click', 'a.wc-action-button-jne_ship', function (e) {
		e.preventDefault();
		e.stopPropagation();

		var $btn = $(this);
		if ($btn.hasClass('jne-busy')) return;

		var orderId = new URL($btn.attr('href'), window.location.href).searchParams.get('order_id');
		if (!orderId) return;

		$btn.addClass('jne-busy').attr('title', i18n.loading);

		post('jne_shipment_preview_shipment', orderId).done(function (resp) {
			if (!resp.success) {
				window.alert(i18n.failed + (resp.data && resp.data.message ? resp.data.message : ''));
				$btn.removeClass('jne-busy');
				return;
			}

			var d = resp.data;
			var summary = i18n.confirm + '\n\n' +
				'Order #' + d.order_number + '\n' +
				'Penerima: ' + d.receiver + ' (' + d.city + ')\n' +
				'Kode Tujuan: ' + d.destination + '\n' +
				'Layanan: ' + d.service + '\n' +
				'Berat: ' + d.weight + ' kg';

			if (!window.confirm(summary)) {
				$btn.removeClass('jne-busy');
				return;
			}

			$btn.attr('title', i18n.sending);
			post('jne_shipment_generate_awb', orderId).done(function (res) {
				if (res.success) {
					window.alert(i18n.success + res.data.awb);
					window.location.reload();
				} else {
					window.alert(i18n.failed + (res.data && res.data.message ? res.data.message : ''));
					$btn.removeClass('jne-busy');
				}
			}).fail(function () {
				window.alert(i18n.request_fail);
				$btn.removeClass('jne-busy');
			});
		}).fail(function () {
			window.alert(i18n.request_fail);
			$btn.removeClass('jne-busy');
		});
	});
});
