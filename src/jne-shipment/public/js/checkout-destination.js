jQuery(function ($) {
	'use strict';

	if (typeof JNECheckoutDestination === 'undefined') return;

	var $wrapper = $('#order_review, .woocommerce-checkout-review-order').first();
	var $picker = null;
	var lastKey = '';
	var debounceTimer = null;

	function getFieldVal(names) {
		for (var i = 0; i < names.length; i++) {
			var $el = $('#' + names[i]);
			if ($el.length && $el.val()) return $el.val();
		}
		return '';
	}

	function getStateName(code) {
		// WooCommerce exposes country/state select text via the selected option label.
		var $stateSelect = $('#shipping_state').length && $('#shipping_state').is(':visible') ? $('#shipping_state') : $('#billing_state');
		if ($stateSelect.length) {
			var $opt = $stateSelect.find('option:selected');
			if ($opt.length && $opt.text()) return $opt.text();
		}
		return code || '';
	}

	function ensurePicker() {
		if ($picker) return $picker;
		$picker = $('<p class="form-row form-row-wide jne-destination-picker" style="display:none;">' +
			'<label>' + JNECheckoutDestination.i18n.choose_label + '</label>' +
			'<select class="jne-destination-select" style="width:100%;"><option value="">' + JNECheckoutDestination.i18n.placeholder + '</option></select>' +
			'<span class="jne-destination-note" style="display:block;font-size:12px;color:#2e7d32;margin-top:4px;"></span>' +
			'</p>');

		var $target = $('#order_review').length ? $('#order_review') : $wrapper;
		$target.before($picker);
		return $picker;
	}

	function applyDestination(tariffCode, note) {
		$.ajax({
			url: JNECheckoutDestination.rest_url + '/checkout-destination',
			method: 'POST',
			data: { tariff_code: tariffCode },
			beforeSend: function (xhr) {
				xhr.setRequestHeader('X-WP-Nonce', JNECheckoutDestination.nonce);
			}
		}).done(function () {
			$(document.body).trigger('update_checkout');
			if (note) {
				ensurePicker().find('.jne-destination-note').text(note);
			}
		});
	}

	function resolve() {
		var isShipDifferent = $('#ship-to-different-address-checkbox').is(':checked');
		var prefix = isShipDifferent ? 'shipping_' : 'billing_';

		var city = getFieldVal([prefix + 'city']);
		var postcode = getFieldVal([prefix + 'postcode']);
		var province = getStateName();

		if (!city && !postcode) return;

		var key = province + '|' + city + '|' + postcode;
		if (key === lastKey) return;
		lastKey = key;

		$.ajax({
			url: JNECheckoutDestination.rest_url + '/resolve-destination',
			method: 'GET',
			data: { province: province, city: city, postcode: postcode },
			beforeSend: function (xhr) {
				xhr.setRequestHeader('X-WP-Nonce', JNECheckoutDestination.nonce);
			}
		}).done(function (resp) {
			if (!resp || !resp.candidates || !resp.candidates.length) {
				if ($picker) $picker.hide();
				return;
			}

			if (resp.resolved && resp.tariff_code) {
				if ($picker) $picker.hide();
				applyDestination(resp.tariff_code, JNECheckoutDestination.i18n.resolved);
				return;
			}

			// Ambiguous: let the customer pick.
			var $p = ensurePicker();
			var $select = $p.find('.jne-destination-select');
			$select.find('option:not(:first)').remove();

			resp.candidates.forEach(function (c) {
				$select.append($('<option>').val(c.tariff_code).text(c.label));
			});

			$p.show();
		});
	}

	$(document.body).on('change', '#billing_city, #billing_postcode, #billing_state, #shipping_city, #shipping_postcode, #shipping_state', function () {
		clearTimeout(debounceTimer);
		debounceTimer = setTimeout(resolve, 600);
	});

	$(document.body).on('change', '.jne-destination-select', function () {
		var val = $(this).val();
		if (val) {
			applyDestination(val, '');
		}
	});

	// Attempt resolve once on load in case fields are pre-filled (logged-in customers).
	setTimeout(resolve, 1200);
});
