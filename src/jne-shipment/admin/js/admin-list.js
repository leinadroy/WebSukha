jQuery(function ($) {
	'use strict';

	$('.jne-list-action').on('click', function () {
		var $btn = $(this);
		var $row = $btn.closest('tr');
		var orderId = $row.data('order-id');
		var action = $btn.data('action');

		if (action === 'cancel' && !window.confirm(JNEAdminList.i18n.confirm_cancel)) return;
		if (action === 'finish' && !window.confirm(JNEAdminList.i18n.confirm_finish)) return;

		$btn.prop('disabled', true);

		$.post(JNEAdminList.ajax_url, {
			action: 'jne_shipment_order_action',
			nonce: JNEAdminList.nonce,
			order_id: orderId,
			jne_action: action
		}).done(function (resp) {
			if (resp.success) {
				location.reload();
			} else {
				window.alert(resp.data && resp.data.message ? resp.data.message : 'Gagal memproses aksi.');
				$btn.prop('disabled', false);
			}
		}).fail(function () {
			window.alert('Request gagal.');
			$btn.prop('disabled', false);
		});
	});
});
