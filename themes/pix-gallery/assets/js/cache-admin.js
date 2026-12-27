/* Pix Gallery — Cache & Performance Dashboard Controller */
(function () {
	'use strict';

	var RING_CIRCUMFERENCE = 2 * Math.PI * 36;

	function formatNum(n) {
		try {
			return Number(n || 0).toLocaleString();
		} catch (e) {
			return String(n || 0);
		}
	}

	function formatUptime(sec) {
		sec = parseInt(sec, 10) || 0;
		if (sec <= 0) {
			return '—';
		}
		var d = Math.floor(sec / 86400);
		var h = Math.floor((sec % 86400) / 3600);
		var m = Math.floor((sec % 3600) / 60);
		if (d > 0) {
			return d + 'd ' + h + 'h';
		}
		if (h > 0) {
			return h + 'h ' + m + 'm';
		}
		return Math.max(1, m) + 'm';
	}

	function formatRelative(unixSec) {
		unixSec = parseInt(unixSec, 10) || 0;
		if (unixSec <= 0) {
			return '—';
		}
		var diff = Math.max(0, Math.floor(Date.now() / 1000) - unixSec);
		if (diff < 60) {
			return diff + 's ago';
		}
		if (diff < 3600) {
			return Math.floor(diff / 60) + 'm ago';
		}
		if (diff < 86400) {
			return Math.floor(diff / 3600) + 'h ago';
		}
		return Math.floor(diff / 86400) + 'd ago';
	}

	function formatSavedMs(ms) {
		ms = Number(ms || 0);
		if (ms >= 1000) {
			return (ms / 1000).toFixed(2) + ' s';
		}
		return ms.toFixed(1) + ' ms';
	}

	document.addEventListener('DOMContentLoaded', function () {
		var cfg = window.pixCacheAdminConfig;
		var root = document.querySelector('[data-pix-cache-dashboard]');
		if (!cfg || !root || !cfg.restBase) {
			return;
		}

		var elToast = root.querySelector('[data-pix-ca-toast]');
		var elForm = root.querySelector('[data-pix-ca-settings-form]');
		var elMaster = root.querySelector('[data-pix-ca-master-checkbox]');
		var elTtlInput = document.getElementById('pix_cache_ttl_seconds');
		var elRefresh = root.querySelector('[data-pix-cache-refresh]');
		var elPurge = root.querySelector('[data-pix-cache-purge]');
		var elReset = root.querySelector('[data-pix-cache-reset]');
		var elToggle = root.querySelector('[data-pix-cache-toggle]');
		var toastTimer = 0;

		function showToast(msg, isError) {
			if (!elToast) {
				return;
			}
			window.clearTimeout(toastTimer);
			elToast.textContent = msg;
			elToast.classList.toggle('is-error', Boolean(isError));
			elToast.hidden = false;
			toastTimer = window.setTimeout(function () {
				elToast.hidden = true;
			}, 2600);
		}

		function setText(sel, text) {
			var el = root.querySelector(sel);
			if (el) {
				el.textContent = text;
			}
		}

		function applySnapshot(snap) {
			if (!snap || !snap.config || !snap.stats) {
				return;
			}
			var c = snap.config;
			var s = snap.stats;
			var oc = snap.object_cache || {};
			var enabled = Boolean(c.enabled);

			var statusPill = root.querySelector('[data-pix-ca-status-pill]');
			if (statusPill) {
				statusPill.classList.remove('is-enabled', 'is-guests', 'is-disabled');
				if (!enabled) {
					statusPill.classList.add('is-disabled');
					statusPill.textContent = 'Disabled';
				} else if (c.audience === 'guests') {
					statusPill.classList.add('is-guests');
					statusPill.textContent = 'Guests Only';
				} else {
					statusPill.classList.add('is-enabled');
					statusPill.textContent = 'Enabled';
				}
			}

			if (elToggle && !c.enabled_locked) {
				elToggle.textContent = enabled ? 'Disable Caching' : 'Enable Caching';
				elToggle.classList.toggle('pix-ca-btn-danger', enabled);
				elToggle.classList.toggle('pix-ca-btn-enable', !enabled);
			}

			if (elMaster && !c.enabled_locked) {
				elMaster.checked = enabled;
			}
			if (elForm) {
				elForm.classList.toggle('is-master-disabled', !enabled);
			}

			setText('[data-pix-ca-backend-chip]', oc.connected ? ('Redis ' + (oc.version ? 'v' + oc.version : '')).trim() : (oc.engine || 'In-Request Memory'));
			setText('[data-pix-ca-gen-chip]', 'Generation #' + snap.generation);
			setText('[data-pix-ca-since-chip]', 'Tracking since ' + formatRelative(s.since));
			setText('[data-pix-ca-gen-big]', '#' + snap.generation);

			var hitRate = Math.max(0, Math.min(100, Number(s.hit_rate_pct || 0)));
			setText('[data-pix-ca-hit-rate]', hitRate.toFixed(1) + '%');
			var ring = root.querySelector('[data-pix-ca-ring]');
			if (ring) {
				ring.setAttribute('stroke-dashoffset', (RING_CIRCUMFERENCE * (1 - hitRate / 100)).toFixed(2));
			}

			setText('[data-pix-ca-hits]', formatNum(s.hits));
			setText('[data-pix-ca-misses]', formatNum(s.misses));
			setText('[data-pix-ca-rest304]', formatNum(s.rest_304));
			setText('[data-pix-ca-bypasses]', formatNum(s.bypasses));
			setText('[data-pix-ca-writes]', formatNum(s.writes));
			setText('[data-pix-ca-purges-auto]', formatNum(s.purges_auto));
			setText('[data-pix-ca-purges-manual]', formatNum(s.purges_manual));
			setText('[data-pix-ca-saved]', formatSavedMs(s.time_saved_ms));

			var avgHit = Number(s.avg_hit_ms || 0);
			var avgMiss = Number(s.avg_miss_ms || 0);
			var maxLat = Math.max(1, avgHit, avgMiss);
			setText('[data-pix-ca-avg-hit]', avgHit.toFixed(2) + ' ms');
			setText('[data-pix-ca-avg-miss]', avgMiss.toFixed(2) + ' ms');
			var hitBar = root.querySelector('[data-pix-ca-hit-bar]');
			var missBar = root.querySelector('[data-pix-ca-miss-bar]');
			if (hitBar) {
				hitBar.style.width = Math.min(100, (avgHit / maxLat) * 100).toFixed(1) + '%';
			}
			if (missBar) {
				missBar.style.width = Math.min(100, (avgMiss / maxLat) * 100).toFixed(1) + '%';
			}

			if (s.last_purge_at > 0) {
				setText('[data-pix-ca-last-purge]', 'Last purge: ' + formatRelative(s.last_purge_at) + ' (' + (s.last_purge_reason || 'Purged') + ')');
			} else {
				setText('[data-pix-ca-last-purge]', 'No invalidations recorded yet');
			}

			if (oc.connected) {
				setText('[data-pix-ca-oc-mem]', oc.used_memory_human || '—');
				setText('[data-pix-ca-oc-max]', '/ ' + (oc.maxmemory_human || 'Unlimited'));
				var memBar = root.querySelector('[data-pix-ca-oc-mem-bar]');
				if (memBar && oc.memory_pct !== null && oc.memory_pct !== undefined) {
					memBar.style.width = Math.min(100, Number(oc.memory_pct || 0)).toFixed(1) + '%';
				}
				var keysEl = root.querySelector('[data-pix-ca-oc-keys]');
				if (keysEl) {
					keysEl.textContent = '';
					keysEl.appendChild(document.createTextNode(formatNum(oc.db_keys || 0) + ' '));
					var sm = document.createElement('small');
					sm.textContent = '(' + formatNum(oc.db_expires || 0) + ' TTL)';
					keysEl.appendChild(sm);
				}
				setText('[data-pix-ca-oc-ratio]', oc.server_hit_ratio !== null && oc.server_hit_ratio !== undefined ? Number(oc.server_hit_ratio).toFixed(1) + '%' : '—');
				setText('[data-pix-ca-oc-policy]', (oc.eviction_policy || '—') + ' / ' + formatNum(oc.evicted_keys || 0));
				setText('[data-pix-ca-oc-uptime]', formatUptime(oc.uptime_seconds));
			}

			// Rebuild per-channel table safely using textContent.
			var tbody = root.querySelector('[data-pix-ca-channels-body]');
			if (tbody && s.channels) {
				while (tbody.firstChild) {
					tbody.removeChild(tbody.firstChild);
				}
				Object.keys(s.channels).forEach(function (key) {
					var ch = s.channels[key];
					var tr = document.createElement('tr');

					var tdName = document.createElement('td');
					var strong = document.createElement('strong');
					strong.textContent = ch.label || key;
					tdName.appendChild(strong);
					var desc = document.createElement('div');
					desc.className = 'pix-ca-row-desc';
					desc.textContent = ch.description || '';
					tdName.appendChild(desc);
					tr.appendChild(tdName);

					var tdStatus = document.createElement('td');
					var pill = document.createElement('span');
					pill.className = 'pix-ca-mini-pill ' + (ch.enabled ? 'is-on' : 'is-off');
					pill.textContent = ch.enabled ? 'On' : 'Off';
					tdStatus.appendChild(pill);
					tr.appendChild(tdStatus);

					['hits', 'misses', 'writes'].forEach(function (m) {
						var td = document.createElement('td');
						td.className = 'num';
						td.textContent = formatNum(ch[m]);
						tr.appendChild(td);
					});

					var tdRate = document.createElement('td');
					tdRate.className = 'pix-ca-rate-cell';
					var track = document.createElement('div');
					track.className = 'pix-ca-bar-track is-inline';
					var fill = document.createElement('div');
					fill.className = 'pix-ca-bar-fill is-hit';
					fill.style.width = (ch.hit_rate !== null && ch.hit_rate !== undefined ? Number(ch.hit_rate) : 0).toFixed(1) + '%';
					track.appendChild(fill);
					tdRate.appendChild(track);
					var spanRate = document.createElement('span');
					spanRate.textContent = ch.hit_rate !== null && ch.hit_rate !== undefined ? Number(ch.hit_rate).toFixed(1) + '%' : '—';
					tdRate.appendChild(spanRate);
					tr.appendChild(tdRate);

					tbody.appendChild(tr);
				});
			}

			// Rebuild recent invalidations log.
			var log = root.querySelector('[data-pix-ca-purge-log]');
			if (log && Array.isArray(s.recent_purges)) {
				while (log.firstChild) {
					log.removeChild(log.firstChild);
				}
				if (!s.recent_purges.length) {
					var empty = document.createElement('li');
					empty.className = 'pix-ca-log-empty';
					empty.textContent = 'No invalidations logged yet.';
					log.appendChild(empty);
				} else {
					s.recent_purges.forEach(function (entry) {
						var li = document.createElement('li');
						li.className = 'pix-ca-log-item';
						var badge = document.createElement('span');
						badge.className = 'pix-ca-mini-pill ' + (entry.automatic ? 'is-auto' : 'is-manual');
						badge.textContent = entry.automatic ? 'Auto' : 'Manual';
						li.appendChild(badge);
						var body = document.createElement('div');
						body.className = 'pix-ca-log-body';
						var gen = document.createElement('strong');
						gen.textContent = '#' + (entry.gen || 0);
						body.appendChild(gen);
						var reason = document.createElement('span');
						reason.textContent = entry.reason || '';
						body.appendChild(reason);
						li.appendChild(body);
						var tm = document.createElement('time');
						tm.textContent = formatRelative(entry.time);
						li.appendChild(tm);
						log.appendChild(li);
					});
				}
			}
		}

		function callApi(path, method, body, btn, okMsg) {
			if (btn) {
				btn.disabled = true;
			}
			var opts = {
				method: method,
				credentials: 'same-origin',
				headers: {
					'X-WP-Nonce': cfg.nonce || ''
				}
			};
			if (body) {
				opts.headers['Content-Type'] = 'application/json';
				opts.body = JSON.stringify(body);
			}
			return fetch(cfg.restBase + path, opts)
				.then(function (resp) {
					if (!resp.ok) {
						return resp.json().catch(function () { return {}; }).then(function (err) {
							throw new Error(err && err.message ? err.message : ('HTTP ' + resp.status));
						});
					}
					return resp.json();
				})
				.then(function (data) {
					applySnapshot(data);
					if (okMsg) {
						showToast(okMsg, false);
					}
				})
				.catch(function (err) {
					showToast(err && err.message ? err.message : 'Request failed', true);
				})
				.finally(function () {
					if (btn) {
						btn.disabled = false;
					}
				});
		}

		if (elRefresh) {
			elRefresh.addEventListener('click', function () {
				callApi('/stats', 'GET', null, elRefresh, 'Stats refreshed');
			});
		}
		if (elPurge) {
			elPurge.addEventListener('click', function () {
				callApi('/purge', 'POST', null, elPurge, 'Cache purged');
			});
		}
		if (elReset) {
			elReset.addEventListener('click', function () {
				if (!window.confirm('Reset all collected cache hit/miss statistics and invalidation logs?')) {
					return;
				}
				callApi('/reset-stats', 'POST', null, elReset, 'Cache statistics reset');
			});
		}
		if (elToggle) {
			elToggle.addEventListener('click', function () {
				callApi('/toggle', 'POST', null, elToggle, 'Cache state updated');
			});
		}
		if (elMaster && elForm) {
			elMaster.addEventListener('change', function () {
				elForm.classList.toggle('is-master-disabled', !elMaster.checked);
			});
		}

		root.querySelectorAll('[data-pix-ca-ttl-preset]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				if (elTtlInput && !elTtlInput.disabled) {
					elTtlInput.value = btn.getAttribute('data-pix-ca-ttl-preset') || '3600';
				}
			});
		});
	});
})();
