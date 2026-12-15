jQuery(function ($) {
	'use strict';

	var $detail = $('.jne-tracking-detail');
	if (!$detail.length) return;

	var orderId = $detail.data('order-id');

	function showResult(msg, ok) {
		var $r = $('#jne-customer-result');
		$r.text(msg).css('color', ok ? 'green' : '#a94442').show();
	}

	function renderHistory(history) {
		var $list = $('#jne-customer-history');
		$list.empty();
		if (!history || !history.length) {
			$list.append('<li>Belum ada riwayat tracking.</li>');
			return;
		}
		history.forEach(function (item) {
			$list.append(
				$('<li>').append(
					$('<span class="jne-history-date">').text(item.date || ''),
					' ',
					$('<span class="jne-history-desc">').text(item.desc || '')
				)
			);
		});
	}

	$('#jne-customer-track-btn').on('click', function () {
		var $btn = $(this);
		$btn.prop('disabled', true);
		showResult('Memperbarui status...', true);

		$.post(JNEMyAccount.ajax_url, {
			action: 'jne_shipment_customer_track',
			nonce: JNEMyAccount.nonce,
			order_id: orderId
		}).done(function (resp) {
			if (resp.success) {
				$('#jne-customer-status').text(resp.data.status);
				if (resp.data.desc) {
					if (!$('#jne-customer-last-desc').length) {
						$('<p id="jne-customer-last-desc"><em></em></p>').insertAfter('#jne-customer-status').parent();
					}
					$('#jne-customer-last-desc em').text(resp.data.desc);
				}
				renderHistory(resp.data.history);
				showResult('Status berhasil diperbarui.', true);
				if (resp.data.is_delivered) {
					$('#jne-customer-receive-btn').remove();
				}
			} else {
				showResult(resp.data.message || 'Gagal memperbarui status.', false);
			}
		}).fail(function () {
			showResult('Request gagal, coba lagi.', false);
		}).always(function () {
			$btn.prop('disabled', false);
		});
	});

	$('#jne-customer-receive-btn').on('click', function () {
		if (!window.confirm(JNEMyAccount.i18n.confirm_receive)) return;

		var $btn = $(this);
		$btn.prop('disabled', true);
		showResult('Memproses konfirmasi...', true);

		$.post(JNEMyAccount.ajax_url, {
			action: 'jne_shipment_customer_receive',
			nonce: JNEMyAccount.nonce,
			order_id: orderId
		}).done(function (resp) {
			if (resp.success) {
				$('#jne-customer-status').text(resp.data.status);
				showResult(resp.data.message, true);
				$btn.remove();
			} else {
				showResult(resp.data.message || 'Gagal mengonfirmasi.', false);
				$btn.prop('disabled', false);
			}
		}).fail(function () {
			showResult('Request gagal, coba lagi.', false);
			$btn.prop('disabled', false);
		});
	});
});
