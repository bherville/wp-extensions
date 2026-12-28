/* Pix Gallery — Reusable comma-separated tag / series / category autocomplete */
(function () {
	'use strict';

	var activeDropdown = null;
	var activeInput = null;
	var activeIndex = -1;
	var activeItems = [];

	function getCfg() {
		return window.pixAutocompleteConfig || {};
	}

	function closeDropdown() {
		if (activeDropdown && activeDropdown.parentNode) {
			activeDropdown.parentNode.removeChild(activeDropdown);
		}
		activeDropdown = null;
		activeInput = null;
		activeIndex = -1;
		activeItems = [];
	}

	function getCurrentToken(input) {
		var val = input.value || '';
		var caret = typeof input.selectionStart === 'number' ? input.selectionStart : val.length;
		var before = val.slice(0, caret);
		var lastComma = before.lastIndexOf(',');
		var token = (lastComma === -1 ? before : before.slice(lastComma + 1)).trim().replace(/^#/, '');
		return { token: token, start: lastComma + 1, end: caret };
	}

	function applyToken(input, name) {
		var val = input.value || '';
		var info = getCurrentToken(input);
		var prefix = val.slice(0, info.start);
		var after = val.slice(info.end);
		var leadSpace = prefix.length > 0 && !/\s$/.test(prefix) ? ' ' : '';
		var rest = after.replace(/^\s*,?\s*/, '');
		var next = prefix + leadSpace + name + ', ' + rest;
		input.value = next;
		var cursor = (prefix + leadSpace + name + ', ').length;
		try {
			input.setSelectionRange(cursor, cursor);
		} catch (e) {
			// Ignore on inputs that do not support setSelectionRange.
		}
		input.dispatchEvent(new Event('input', { bubbles: true }));
		input.dispatchEvent(new Event('change', { bubbles: true }));
		closeDropdown();
	}

	function positionDropdown(input, dd) {
		var rect = input.getBoundingClientRect();
		dd.style.minWidth = Math.max(180, rect.width) + 'px';
		dd.style.left = (rect.left + window.scrollX) + 'px';
		dd.style.top = (rect.bottom + 4 + window.scrollY) + 'px';
	}

	function renderDropdown(input, terms) {
		closeDropdown();
		if (!terms || !terms.length) {
			return;
		}
		var dd = document.createElement('div');
		dd.className = 'pix-ac-dropdown';
		dd.setAttribute('role', 'listbox');

		activeItems = terms.map(function (term, idx) {
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'pix-ac-item';
			btn.setAttribute('role', 'option');
			var nameSpan = document.createElement('span');
			nameSpan.textContent = term.name;
			var countSpan = document.createElement('span');
			countSpan.className = 'pix-ac-count';
			countSpan.textContent = String(term.count || 0);
			btn.appendChild(nameSpan);
			btn.appendChild(countSpan);
			btn.addEventListener('mousedown', function (e) {
				e.preventDefault();
				applyToken(input, term.name);
			});
			btn.addEventListener('mouseenter', function () {
				setActiveIndex(idx);
			});
			dd.appendChild(btn);
			return btn;
		});

		document.body.appendChild(dd);
		positionDropdown(input, dd);
		activeDropdown = dd;
		activeInput = input;
		activeIndex = -1;
	}

	function setActiveIndex(idx) {
		activeItems.forEach(function (el, i) {
			el.classList.toggle('is-active', i === idx);
		});
		activeIndex = idx;
	}

	function attach(input) {
		if (!input || input.getAttribute('data-pix-ac-bound') === '1') {
			return;
		}
		var taxonomy = input.getAttribute('data-pix-autocomplete');
		if (!taxonomy) {
			return;
		}
		input.setAttribute('data-pix-ac-bound', '1');
		var timer = 0;

		function requestSuggestions() {
			var cfg = getCfg();
			if (!cfg.suggestUrl) {
				return;
			}
			var info = getCurrentToken(input);
			if (info.token.length < 1) {
				closeDropdown();
				return;
			}
			var url = cfg.suggestUrl
				+ (cfg.suggestUrl.indexOf('?') === -1 ? '?' : '&')
				+ 'taxonomy=' + encodeURIComponent(taxonomy)
				+ '&q=' + encodeURIComponent(info.token)
				+ '&limit=12';

			fetch(url, {
				method: 'GET',
				credentials: 'same-origin',
				headers: cfg.nonce ? { 'X-WP-Nonce': cfg.nonce } : {}
			})
				.then(function (resp) {
					return resp.ok ? resp.json() : null;
				})
				.then(function (data) {
					if (!data || !Array.isArray(data.terms)) {
						return;
					}
					if (document.activeElement === input) {
						renderDropdown(input, data.terms);
					}
				})
				.catch(function () {
					// Ignore transient autocomplete errors.
				});
		}

		input.addEventListener('input', function () {
			window.clearTimeout(timer);
			timer = window.setTimeout(requestSuggestions, 150);
		});

		input.addEventListener('keydown', function (e) {
			if (!activeDropdown || activeInput !== input || !activeItems.length) {
				return;
			}
			if (e.key === 'ArrowDown') {
				e.preventDefault();
				setActiveIndex((activeIndex + 1) % activeItems.length);
			} else if (e.key === 'ArrowUp') {
				e.preventDefault();
				setActiveIndex((activeIndex - 1 + activeItems.length) % activeItems.length);
			} else if (e.key === 'Enter' || e.key === 'Tab') {
				if (activeIndex >= 0 && activeItems[activeIndex]) {
					e.preventDefault();
					activeItems[activeIndex].dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
				}
			} else if (e.key === 'Escape') {
				closeDropdown();
			}
		});

		input.addEventListener('blur', function () {
			window.setTimeout(function () {
				if (activeInput === input) {
					closeDropdown();
				}
			}, 120);
		});
	}

	function scan(root) {
		var scope = root && root.querySelectorAll ? root : document;
		scope.querySelectorAll('input[data-pix-autocomplete]').forEach(attach);
	}

	document.addEventListener('click', function (e) {
		if (activeDropdown && !activeDropdown.contains(e.target) && e.target !== activeInput) {
			closeDropdown();
		}
	});

	window.addEventListener('pix:init-autocomplete', function (e) {
		scan(e && e.detail && e.detail.root ? e.detail.root : document);
	});

	document.addEventListener('DOMContentLoaded', function () {
		scan(document);
	});

	window.pixAutocomplete = { scan: scan, attach: attach };
})();
