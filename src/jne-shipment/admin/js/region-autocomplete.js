jQuery(function ($) {
	'use strict';

	var ajaxUrl = (typeof JNERegionData !== 'undefined' && JNERegionData.ajax_url) ||
		(typeof JNEOrderMeta !== 'undefined' && JNEOrderMeta.ajax_url) ||
		(typeof ajaxurl !== 'undefined' ? ajaxurl : '');
	var nonce = (typeof JNERegionData !== 'undefined' && JNERegionData.nonce) ||
		(typeof JNEOrderMeta !== 'undefined' && JNEOrderMeta.nonce) || '';

	var debounceTimer = null;

	function closeSuggestions( $input ) {
		$input.closest('p, td').find('.jne-region-suggestions').hide().empty();
	}

	function bindAutocomplete() {
		$(document).on('input', '.jne-region-autocomplete', function () {
			var $input = $(this);
			var $suggestions = $input.closest('p, td').find('.jne-region-suggestions');
			var term = $input.val();
			var type = $input.data('region-type');
			var $target = $($input.data('target'));

			clearTimeout(debounceTimer);

			if (term.length < 2) {
				$suggestions.hide().empty();
				return;
			}

			debounceTimer = setTimeout(function () {
				$.post(ajaxUrl, {
					action: 'jne_shipment_search_region',
					nonce: nonce,
					region_type: type,
					term: term
				}).done(function (resp) {
					$suggestions.empty();
					if (!resp.success || !resp.data.results.length) {
						$suggestions.hide();
						return;
					}
					resp.data.results.forEach(function (item) {
						var $row = $('<div class="jne-region-suggestion-item"></div>')
							.text(item.label)
							.css({ padding: '6px 10px', cursor: 'pointer', borderBottom: '1px solid #eee' })
							.on('mousedown', function (e) {
								e.preventDefault();
								$input.val(item.label);
								$target.val(item.code).trigger('change');
								$suggestions.hide().empty();
							});
						$suggestions.append($row);
					});
					$suggestions.css({
						display: 'block',
						position: 'relative',
						background: '#fff',
						border: '1px solid #ccc',
						maxHeight: '220px',
						overflowY: 'auto',
						zIndex: 999
					}).show();
				});
			}, 300);
		});

		$(document).on('blur', '.jne-region-autocomplete', function () {
			var $input = $(this);
			setTimeout(function () { closeSuggestions($input); }, 150);
		});
	}

	function bindResolveFromAddress() {
		var $btn = $('#jne-resolve-from-address-btn');
		if (!$btn.length) return;

		$btn.on('click', function () {
			var orderId = $('.jne-meta-box').data('order-id');
			var $result = $('#jne-resolve-address-result');
			$btn.prop('disabled', true);
			$result.text('Mencari...').show();

			$.post(ajaxUrl, {
				action: 'jne_shipment_resolve_order_destination',
				nonce: nonce,
				order_id: orderId
			}).done(function (resp) {
				if (!resp.success) {
					$result.text(resp.data && resp.data.message ? resp.data.message : 'Gagal mencari.');
					return;
				}
				var data = resp.data;
				if (!data.candidates || !data.candidates.length) {
					$result.text('Tidak ditemukan kandidat kode tujuan dari alamat order ini. Coba cari manual.');
					return;
				}
				if (data.resolved && data.tariff_code) {
					var match = data.candidates.filter(function (c) { return c.tariff_code === data.tariff_code; })[0];
					$('#jne_destination_code_search').val(match ? match.label : data.tariff_code);
					$('#jne_destination_code').val(data.tariff_code).trigger('change');
					$result.text('Kode tujuan otomatis terisi: ' + data.tariff_code);
				} else {
					// Ambiguous: render inline picker.
					var $picker = $('<select style="margin-top:6px;width:100%;"><option value="">-- Pilih kecamatan/kelurahan tujuan --</option></select>');
					data.candidates.forEach(function (c) {
						$picker.append($('<option>').val(c.tariff_code).data('label', c.label).text(c.label));
					});
					$picker.on('change', function () {
						var val = $(this).val();
						var label = $(this).find('option:selected').text();
						if (val) {
							$('#jne_destination_code_search').val(label);
							$('#jne_destination_code').val(val).trigger('change');
						}
					});
					$result.empty().append('Ditemukan beberapa kandidat, silakan pilih:').append($picker);
				}
			}).fail(function () {
				$result.text('Request gagal.');
			}).always(function () {
				$btn.prop('disabled', false);
			});
		});
	}

	bindAutocomplete();
	bindResolveFromAddress();
});
