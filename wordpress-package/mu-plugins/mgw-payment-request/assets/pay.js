(function () {
	'use strict';

	function billingWrap() {
		return document.querySelector('.mgw-pr-billing');
	}

	function val(id) {
		var el = document.getElementById(id);
		if (!el) {
			return '';
		}
		return String(el.value || '').trim();
	}

	function rowFor(el) {
		return el ? el.closest('.form-row') : null;
	}

	function clearField(el) {
		if (!el) {
			return;
		}
		var row = rowFor(el);
		if (row) {
			row.classList.remove('woocommerce-invalid', 'woocommerce-invalid-required-field');
			var old = row.querySelector('.mgw-pr-field-error');
			if (old) {
				old.remove();
			}
		}
		el.removeAttribute('aria-invalid');
	}

	function markField(el, message) {
		if (!el) {
			return;
		}
		var row = rowFor(el) || el.parentElement;
		if (row) {
			row.classList.add('woocommerce-invalid', 'woocommerce-invalid-required-field');
			var old = row.querySelector('.mgw-pr-field-error');
			if (old) {
				old.remove();
			}
			var span = document.createElement('span');
			span.className = 'mgw-pr-field-error';
			span.setAttribute('role', 'alert');
			span.textContent = message;
			row.appendChild(span);
		}
		el.setAttribute('aria-invalid', 'true');
	}

	function showBanner(messages) {
		var wrap = billingWrap();
		if (!wrap) {
			return;
		}
		var existing = wrap.querySelector('.mgw-pr-alert');
		if (existing) {
			existing.remove();
		}
		var box = document.createElement('div');
		box.className = 'mgw-pr-alert';
		box.setAttribute('role', 'alert');
		box.setAttribute('tabindex', '-1');
		var title = document.createElement('strong');
		title.textContent = 'Please correct the highlighted fields before paying.';
		box.appendChild(title);
		var list = document.createElement('ul');
		messages.forEach(function (msg) {
			var li = document.createElement('li');
			li.textContent = msg;
			list.appendChild(li);
		});
		box.appendChild(list);
		wrap.insertBefore(box, wrap.firstChild);
		box.focus();
	}

	function hideBanner() {
		var wrap = billingWrap();
		if (!wrap) {
			return;
		}
		var existing = wrap.querySelector('.mgw-pr-alert');
		if (existing) {
			existing.remove();
		}
	}

	function checks() {
		return [
			{ id: 'billing_first_name', label: 'First name', required: true },
			{ id: 'billing_last_name', label: 'Last name', required: true },
			{ id: 'billing_address_1', label: 'Street address', required: true },
			{ id: 'billing_city', label: 'City', required: true },
			{ id: 'billing_state', label: 'State', required: true },
			{ id: 'billing_postcode', label: 'ZIP Code', required: true, zip: true },
			{ id: 'billing_email', label: 'Email address', required: true, email: true },
			{ id: 'epx-card-number', label: 'Card number', required: true, card: true },
			{ id: 'epx-card-expiry', label: 'Card expiry', required: true, expiry: true },
			{ id: 'epx-card-cvc', label: 'Card CVC', required: true, cvc: true }
		];
	}

	function validateOne(spec) {
		var el = document.getElementById(spec.id);
		if (!el) {
			return '';
		}
		clearField(el);
		var value = val(spec.id);
		if (spec.required && !value) {
			markField(el, spec.label + ' is required.');
			return spec.label + ' is required.';
		}
		if (!value) {
			return '';
		}
		if (spec.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
			markField(el, 'Enter a valid email address.');
			return 'Enter a valid email address.';
		}
		if (spec.zip && !/^\d{5}(?:-\d{4})?$/.test(value)) {
			markField(el, 'Enter a 5-digit ZIP Code.');
			return 'Enter a 5-digit ZIP Code.';
		}
		if (spec.card) {
			var digits = value.replace(/\s/g, '');
			if (!/^\d{13,19}$/.test(digits)) {
				markField(el, 'Enter a complete card number.');
				return 'Enter a complete card number.';
			}
		}
		if (spec.expiry && !/^\d{2}\s*\/\s*\d{2}$/.test(value)) {
			markField(el, 'Enter expiry as MM / YY.');
			return 'Enter expiry as MM / YY.';
		}
		if (spec.cvc && !/^\d{3,4}$/.test(value)) {
			markField(el, 'Enter the 3- or 4-digit CVC.');
			return 'Enter the 3- or 4-digit CVC.';
		}
		return '';
	}

	function validateAll() {
		var messages = [];
		checks().forEach(function (spec) {
			var msg = validateOne(spec);
			if (msg) {
				messages.push(msg);
			}
		});
		var terms = document.querySelector('#order_review input[name="terms"]');
		if (terms && !terms.checked) {
			var termsRow = terms.closest('.form-row') || terms.parentElement;
			if (termsRow) {
				var old = termsRow.querySelector('.mgw-pr-field-error');
				if (old) {
					old.remove();
				}
				var span = document.createElement('span');
				span.className = 'mgw-pr-field-error';
				span.setAttribute('role', 'alert');
				span.textContent = 'Please agree to the terms and conditions.';
				termsRow.appendChild(span);
			}
			messages.push('Please agree to the terms and conditions.');
		}
		return messages;
	}

	function firstInvalid() {
		return document.querySelector('.mgw-pr-billing .woocommerce-invalid, #payment .woocommerce-invalid, .mgw-pr-field-error');
	}

	function onSubmit(event) {
		if (!billingWrap()) {
			return;
		}
		var form = event.target;
		if (!form || form.id !== 'order_review') {
			return;
		}
		var messages = validateAll();
		if (!messages.length) {
			hideBanner();
			return;
		}
		event.preventDefault();
		event.stopImmediatePropagation();
		showBanner(messages);
		var target = firstInvalid();
		if (target) {
			target.scrollIntoView({ behavior: 'smooth', block: 'center' });
			var input = target.matches('input, select, textarea') ? target : target.querySelector('input, select, textarea');
			if (input) {
				try {
					input.focus();
				} catch (err) {
					/* ignore */
				}
			}
		}
	}

	function bindLiveClear() {
		checks().forEach(function (spec) {
			var el = document.getElementById(spec.id);
			if (!el) {
				return;
			}
			el.addEventListener('input', function () {
				clearField(el);
			});
			el.addEventListener('change', function () {
				validateOne(spec);
				if (!document.querySelector('.mgw-pr-billing .woocommerce-invalid, #payment .woocommerce-invalid')) {
					hideBanner();
				}
			});
			el.addEventListener('blur', function () {
				validateOne(spec);
			});
		});
	}

	function ready(fn) {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', fn);
		} else {
			fn();
		}
	}

	ready(function () {
		if (!billingWrap()) {
			return;
		}
		var form = document.getElementById('order_review');
		if (form) {
			form.setAttribute('novalidate', 'novalidate');
		}
		document.addEventListener('submit', onSubmit, true);
		bindLiveClear();
	});
})();
