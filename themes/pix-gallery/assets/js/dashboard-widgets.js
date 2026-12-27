/* Pix Gallery Standalone Dashboard Widget actions (zero-reload Cache Purge) */
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var cfg = window.pixDashboardConfig;
		if (!cfg || !cfg.nonce || !cfg.purgeUrl) {
			return;
		}

		function showStatus(el, msg, isError) {
			if (!el) {
				return;
			}
			el.textContent = msg;
			el.classList.toggle('is-error', Boolean(isError));
			el.hidden = false;
		}

		document.addEventListener('click', function (e) {
			var trigger = e.target.closest('[data-pix-dw-purge]');
			if (!trigger || trigger.getAttribute('aria-busy') === 'true') {
				return;
			}
			e.preventDefault();

			var widget = trigger.closest('[data-pix-dw-cache]');
			var status = widget ? widget.querySelector('[data-pix-dw-cache-status]') : null;
			var genEl = widget ? widget.querySelector('[data-pix-dw-gen]') : null;
			var lastPurgeEl = widget ? widget.querySelector('[data-pix-dw-last-purge]') : null;
			var prevText = trigger.textContent;

			trigger.setAttribute('aria-busy', 'true');
			trigger.classList.add('disabled');
			trigger.textContent = 'Purging…';

			fetch(cfg.purgeUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'X-WP-Nonce': cfg.nonce
				}
			})
				.then(function (resp) {
					return resp.json().catch(function () { return {}; }).then(function (data) {
						if (!resp.ok) {
							throw new Error((data && data.message) || ('HTTP ' + resp.status));
						}
						return data;
					});
				})
				.then(function (data) {
					var gen = data && data.generation ? data.generation : null;
					if (gen !== null && genEl) {
						genEl.textContent = '#' + String(gen);
					}
					if (lastPurgeEl) {
						lastPurgeEl.textContent = 'just now · Manual purge';
					}
					showStatus(status, gen !== null ? ('Purged — generation #' + gen) : 'Cache purged.', false);
				})
				.catch(function (err) {
					showStatus(status, 'Purge failed: ' + err.message, true);
				})
				.finally(function () {
					trigger.removeAttribute('aria-busy');
					trigger.classList.remove('disabled');
					trigger.textContent = prevText;
				});
		});
	});
})();
