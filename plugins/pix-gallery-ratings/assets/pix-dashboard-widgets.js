/* Pix Gallery Dashboard Widgets actions (one-click Approve & Cache Purge) */
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var cfg = window.pixDashboardConfig;
		if (!cfg || !cfg.nonce) {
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

		function formatRemaining(n) {
			return n.toLocaleString() + ' awaiting review';
		}

		function updateOverviewPending(nextCount) {
			var pendingVal = document.querySelector('[data-pix-dw-pending]');
			var pendingTile = document.querySelector('[data-pix-dw-pending-tile]');
			if (pendingVal) {
				pendingVal.textContent = nextCount.toLocaleString();
			}
			if (pendingTile) {
				pendingTile.classList.toggle('is-attention', nextCount > 0);
			}
		}

		function bumpOverviewPublished(delta) {
			var pubVal = document.querySelector('[data-pix-dw-published]');
			if (!pubVal) {
				return;
			}
			var current = parseInt(String(pubVal.textContent || '0').replace(/[^0-9]/g, ''), 10);
			if (!isNaN(current)) {
				pubVal.textContent = (current + delta).toLocaleString();
			}
		}

		// One-click Approve inside the Review Queue widget.
		if (cfg.approveUrl) {
			document.addEventListener('click', function (e) {
				var btn = e.target.closest('[data-pix-dw-approve]');
				if (!btn || btn.disabled) {
					return;
				}
				var postId = parseInt(btn.getAttribute('data-post-id'), 10);
				if (!postId) {
					return;
				}
				var widget = btn.closest('[data-pix-dw-review]');
				var status = widget ? widget.querySelector('[data-pix-dw-review-status]') : null;
				var remainingEl = widget ? widget.querySelector('[data-pix-dw-remaining]') : null;
				var row = btn.closest('[data-pix-dw-row]');

				btn.disabled = true;
				var prevText = btn.textContent;
				btn.textContent = 'Approving…';

				fetch(cfg.approveUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cfg.nonce
					},
					body: JSON.stringify({ post_ids: [postId] })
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
						var failed = Array.isArray(data.failed) ? data.failed : [];
						if (failed.length && !(data.approved && data.approved.length)) {
							throw new Error(failed[0].reason || 'Approval failed.');
						}
						btn.textContent = 'Approved';
						if (row) {
							row.classList.add('is-approved');
						}
						if (typeof data.remaining_count === 'number') {
							if (remainingEl) {
								remainingEl.textContent = formatRemaining(data.remaining_count);
								remainingEl.setAttribute('data-count', String(data.remaining_count));
							}
							updateOverviewPending(data.remaining_count);
						}
						bumpOverviewPublished(1);
						showStatus(status, 'Artwork approved and published.', false);
					})
					.catch(function (err) {
						btn.disabled = false;
						btn.textContent = prevText;
						showStatus(status, 'Approve failed: ' + err.message, true);
					});
			});
		}

		// One-click Cache Purge inside the Cache & Performance widget.
		if (cfg.purgeUrl) {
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
		}
	});
})();
