jQuery(function ($) {
	'use strict';

	var $box = $('.jne-meta-box');
	if (!$box.length) return;

	var orderId = $box.data('order-id');

	function post(action, extra, $btn) {
		var data = $.extend({ action: action, nonce: JNEOrderMeta.nonce, order_id: orderId }, extra || {});
		if ($btn) $btn.prop('disabled', true);
		return $.post(JNEOrderMeta.ajax_url, data).always(function () {
			if ($btn) $btn.prop('disabled', false);
		});
	}

	function showResult(msg, ok) {
		var $r = $('#jne-awb-result');
		$r.text(msg).css('color', ok ? 'green' : 'red').show();
	}

	function currentWeight() {
		var w = parseFloat($('#jne_weight').val());
		return isNaN(w) || w < 1 ? 1 : w;
	}

	$('#jne_weight').on('change', function () {
		$(this).val(currentWeight());
	});

	// Address matched several JNE districts: picking one fills the code.
	$('#jne_destination_candidates').on('change', function () {
		var code = $(this).val();
		$('#jne_destination_code').val(code);
		$('#jne_destination_code_search').val(code ? $(this).find('option:selected').text() : '');
	});

	$('#jne-save-meta-btn').on('click', function () {
		var $btn = $(this);
		post('jne_shipment_save_meta', {
			destination_code: $('#jne_destination_code').val(),
			service_code: $('#jne_service_code').val(),
			weight: currentWeight()
		}, $btn).done(function (resp) {
			showResult(resp.data.message, resp.success);
			if (resp.success) setTimeout(function () { location.reload(); }, 800);
		});
	});

	$('#jne-save-awb-btn').on('click', function () {
		var $btn = $(this);
		var awb = $('#jne_awb').val();
		if (!awb) { showResult('Isi nomor AWB terlebih dahulu.', false); return; }
		post('jne_shipment_save_awb', { awb: awb }, $btn).done(function (resp) {
			showResult(resp.data.message, resp.success);
			if (resp.success) setTimeout(function () { location.reload(); }, 800);
		});
	});

	$('#jne-generate-awb-btn').on('click', function () {
		var $btn = $(this);
		if (!window.confirm(JNEOrderMeta.i18n.confirm)) return;
		showResult(JNEOrderMeta.i18n.sending, true);
		// Save the (possibly edited) form first so the AWB uses what is shown.
		post('jne_shipment_save_meta', {
			destination_code: $('#jne_destination_code').val(),
			service_code: $('#jne_service_code').val(),
			weight: currentWeight()
		}, $btn).then(function () {
			return post('jne_shipment_generate_awb', {}, $btn);
		}).done(function (resp) {
			showResult(resp.data.message, resp.success);
			if (resp.success) {
				$('#jne_awb').val(resp.data.awb);
				setTimeout(function () { location.reload(); }, 800);
			}
		});
	});

	$('#jne-track-now-btn').on('click', function () {
		var $btn = $(this);
		showResult('Mengecek status...', true);
		post('jne_shipment_track_now', {}, $btn).done(function (resp) {
			showResult(resp.data.message, resp.success);
			if (resp.success) {
				$('#jne-current-status').text(resp.data.status || '-');
				setTimeout(function () { location.reload(); }, 800);
			}
		});
	});

	$('#jne-view-full-log-btn').on('click', function () {
		window.location.href = ajaxurl.replace('admin-ajax.php', 'admin.php') + '?page=jne-shipment-log&order_id=' + orderId;
	});

	$('#jne-check-tariff-btn').on('click', function () {
		var $btn = $(this);
		var $box = $('#jne-tariff-options');
		var destination = $('#jne_destination_code').val();
		var weight = $('#jne_weight').val();

		$box.empty().html('<em>Mengecek tarif...</em>').show();
		$btn.prop('disabled', true);

		$.post(JNEOrderMeta.ajax_url, {
			action: 'jne_shipment_check_tariff_for_order',
			nonce: JNEOrderMeta.nonce,
			order_id: orderId,
			destination_code: destination,
			weight: weight
		}).done(function (resp) {
			if (!resp.success) {
				$box.html('<span style="color:red;">' + (resp.data.message || 'Gagal cek tarif.') + '</span>');
				return;
			}
			$box.empty();
			var $list = $('<ul style="list-style:disc;margin-left:16px;"></ul>');
			resp.data.prices.forEach(function (p) {
				var $li = $('<li style="cursor:pointer;margin-bottom:4px;"></li>')
					.html('<strong>' + p.service_display + '</strong> (' + p.service_code + ') - Rp' +
						Number(p.price).toLocaleString('id-ID') + ' - ' + p.etd_from + '-' + p.etd_thru + ' hari')
					.on('click', function () {
						$('#jne_service_code').val(p.service_code);
						$('.jne-badge-auto').remove();
						$box.hide();
					});
				$list.append($li);
			});
			$box.append($list);
		}).fail(function () {
			$box.html('<span style="color:red;">Request gagal.</span>');
		}).always(function () {
			$btn.prop('disabled', false);
		});
	});
});
