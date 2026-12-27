/* Pix Gallery admin/approver Bulk Edit Mode controller */
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var cfg = window.pixBulkEditConfig;
		var app = document.querySelector('[data-pix-gallery-app]');
		var toolbar = app ? app.querySelector('[data-pix-bulk-toolbar]') : null;
		var results = app ? app.querySelector('[data-pix-gallery-results]') : null;

		if (!cfg || !app || !toolbar || !results || !cfg.restBase) {
			return;
		}

		var opts = cfg.options || {};
		var elToggleBtn = app.querySelector('[data-pix-bulk-toggle]');
		var elSelectAll = toolbar.querySelector('[data-pix-bulk-select-all]');
		var elCount = toolbar.querySelector('[data-pix-bulk-count]');
		var elClearSel = toolbar.querySelector('[data-pix-bulk-clear-sel]');
		var elDrawerToggle = toolbar.querySelector('[data-pix-bulk-drawer-toggle]');
		var elDrawer = toolbar.querySelector('[data-pix-bulk-drawer]');
		var elAiProvider = toolbar.querySelector('[data-pix-bulk-ai-provider]');
		var elAiBtn = toolbar.querySelector('[data-pix-bulk-ai]');
		var elPendingBtn = toolbar.querySelector('[data-pix-bulk-pending]');
		var elTrashBtn = toolbar.querySelector('[data-pix-bulk-trash]');
		var elExitBtn = toolbar.querySelector('[data-pix-bulk-exit]');
		var elProgress = toolbar.querySelector('[data-pix-bulk-progress]');
		var elApplyBtn = toolbar.querySelector('[data-pix-bulk-apply]');
		var elResetBtn = toolbar.querySelector('[data-pix-bulk-reset-fields]');

		var elRating = toolbar.querySelector('[data-pix-bulk-rating]');
		var elOrigin = toolbar.querySelector('[data-pix-bulk-origin]');
		var elSeriesMode = toolbar.querySelector('[data-pix-bulk-series-mode]');
		var elSeriesInput = toolbar.querySelector('[data-pix-bulk-series-input]');
		var elCatMode = toolbar.querySelector('[data-pix-bulk-cat-mode]');
		var elCatChips = Array.prototype.slice.call(toolbar.querySelectorAll('[data-pix-bulk-cat-chip]'));
		var elTagsAdd = toolbar.querySelector('[data-pix-bulk-tags-add]');
		var elTagsRemove = toolbar.querySelector('[data-pix-bulk-tags-remove]');

		var elModal = document.querySelector('[data-pix-bulk-modal]');
		var elModalTitle = elModal ? elModal.querySelector('[data-pix-bulk-modal-title]') : null;
		var elModalDesc = elModal ? elModal.querySelector('[data-pix-bulk-modal-desc]') : null;
		var elModalCancel = elModal ? elModal.querySelector('[data-pix-bulk-modal-cancel]') : null;
		var elModalAlt = elModal ? elModal.querySelector('[data-pix-bulk-modal-alt]') : null;
		var elModalOk = elModal ? elModal.querySelector('[data-pix-bulk-modal-ok]') : null;
		var elToast = document.querySelector('[data-pix-bulk-toast]');

		var isActive = false;
		var isDrawerOpen = false;
		var isBusy = false;
		var selected = Object.create(null);
		var lastClickedIndex = -1;
		var selectedCatIds = [];
		var modalCallbacks = null;
		var toastTimer = 0;

		function showToast(msg, type) {
			if (!elToast || !msg) {
				return;
			}
			window.clearTimeout(toastTimer);
			elToast.textContent = msg;
			elToast.classList.remove('is-error', 'is-success');
			if (type === 'error' || type === 'success') {
				elToast.classList.add('is-' + type);
			}
			elToast.hidden = false;
			elToast.classList.add('is-visible');
			toastTimer = window.setTimeout(function () {
				elToast.classList.remove('is-visible');
				toastTimer = window.setTimeout(function () {
					elToast.hidden = true;
				}, 220);
			}, 2800);
		}

		function setProgress(text) {
			if (!elProgress) {
				return;
			}
			if (text) {
				elProgress.textContent = text;
				elProgress.hidden = false;
			} else {
				elProgress.textContent = '';
				elProgress.hidden = true;
			}
		}

		function syncHeaderPendingCount(count) {
			if (typeof count !== 'number') {
				return;
			}
			document.querySelectorAll('[data-pix-review-count]').forEach(function (badge) {
				badge.textContent = String(count);
				badge.hidden = count <= 0;
			});
		}

		function getVisibleCards() {
			return Array.prototype.slice.call(results.querySelectorAll('.pix-card[data-pix-post-id]'));
		}

		function getSelectedItems() {
			return Object.keys(selected).map(function (k) { return selected[k]; });
		}

		function getSelectedIds() {
			return getSelectedItems().map(function (item) { return item.id; });
		}

		function getActiveProviderLabel() {
			if (elAiProvider && elAiProvider.options && elAiProvider.selectedIndex >= 0) {
				return elAiProvider.options[elAiProvider.selectedIndex].text || 'AI Agent';
			}
			return (opts.aiProvider && opts.aiProvider.label) ? opts.aiProvider.label : 'AI Agent';
		}

		function getActiveProviderId() {
			if (elAiProvider && elAiProvider.value) {
				return elAiProvider.value;
			}
			return '';
		}

		function syncCardUI() {
			var cards = getVisibleCards();
			var visibleSelected = 0;

			cards.forEach(function (card) {
				var id = parseInt(card.getAttribute('data-pix-post-id'), 10);
				var isSel = Boolean(id && selected[id]);
				card.classList.toggle('is-selected', isSel);
				var btn = card.querySelector('[data-pix-card-select]');
				if (btn) {
					btn.setAttribute('aria-pressed', isSel ? 'true' : 'false');
				}
				if (isSel) {
					visibleSelected += 1;
				}
			});

			var count = getSelectedIds().length;
			if (elCount) {
				elCount.textContent = String(count) + ' selected';
			}
			if (elClearSel) {
				elClearSel.hidden = count === 0;
			}
			if (elSelectAll) {
				elSelectAll.disabled = isBusy || cards.length === 0;
				elSelectAll.checked = cards.length > 0 && visibleSelected === cards.length;
				elSelectAll.indeterminate = visibleSelected > 0 && visibleSelected < cards.length;
			}

			var disableActions = isBusy || count === 0;
			if (elAiBtn) {
				elAiBtn.disabled = disableActions;
			}
			if (elPendingBtn) {
				elPendingBtn.disabled = disableActions;
			}
			if (elTrashBtn) {
				elTrashBtn.disabled = disableActions;
			}
			if (elApplyBtn) {
				elApplyBtn.disabled = disableActions;
			}
			if (elDrawerToggle) {
				elDrawerToggle.disabled = isBusy;
			}
			if (elExitBtn) {
				elExitBtn.disabled = isBusy;
			}
		}

		function clearSelection() {
			selected = Object.create(null);
			lastClickedIndex = -1;
			syncCardUI();
		}

		function pruneSelectionToVisible() {
			var visibleMap = Object.create(null);
			getVisibleCards().forEach(function (card) {
				var id = parseInt(card.getAttribute('data-pix-post-id'), 10);
				if (id > 0) {
					visibleMap[id] = true;
				}
			});
			Object.keys(selected).forEach(function (key) {
				if (!visibleMap[key]) {
					delete selected[key];
				}
			});
			lastClickedIndex = -1;
			syncCardUI();
		}

		function setDrawerOpen(open) {
			isDrawerOpen = Boolean(open);
			if (elDrawer) {
				elDrawer.hidden = !isDrawerOpen;
			}
			if (elDrawerToggle) {
				elDrawerToggle.classList.toggle('is-active', isDrawerOpen);
				elDrawerToggle.setAttribute('aria-expanded', isDrawerOpen ? 'true' : 'false');
			}
		}

		function resetDrawerFields() {
			if (elRating) { elRating.value = ''; }
			if (elOrigin) { elOrigin.value = ''; }
			if (elSeriesMode) { elSeriesMode.value = 'keep'; }
			if (elSeriesInput) { elSeriesInput.value = ''; elSeriesInput.hidden = true; }
			if (elCatMode) { elCatMode.value = 'keep'; }
			if (elTagsAdd) { elTagsAdd.value = ''; }
			if (elTagsRemove) { elTagsRemove.value = ''; }
			selectedCatIds = [];
			elCatChips.forEach(function (chip) {
				chip.classList.remove('is-active');
				chip.setAttribute('aria-pressed', 'false');
			});
		}

		function setBulkMode(active) {
			isActive = Boolean(active);
			app.classList.toggle('is-bulk-mode', isActive);
			toolbar.hidden = !isActive;

			if (elToggleBtn) {
				elToggleBtn.classList.toggle('is-active', isActive);
				elToggleBtn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
				var labelSpan = elToggleBtn.querySelector('span');
				if (labelSpan) {
					labelSpan.textContent = isActive ? 'Exit Bulk Edit' : 'Bulk Edit';
				}
			}

			if (!isActive) {
				clearSelection();
				setDrawerOpen(false);
				setProgress('');
			} else {
				syncCardUI();
			}
		}

		function openModal(config) {
			if (!elModal) {
				if (window.confirm(config.desc || config.title || 'Continue?')) {
					config.onConfirm();
				}
				return;
			}
			modalCallbacks = config;
			if (elModalTitle) { elModalTitle.textContent = config.title || ''; }
			if (elModalDesc) { elModalDesc.textContent = config.desc || ''; }
			if (elModalOk) {
				elModalOk.textContent = config.okLabel || 'Confirm';
				elModalOk.classList.toggle('pix-ss-btn-danger-solid', config.danger !== false);
			}
			if (elModalAlt) {
				if (config.altLabel && typeof config.onAlt === 'function') {
					elModalAlt.textContent = config.altLabel;
					elModalAlt.hidden = false;
				} else {
					elModalAlt.hidden = true;
				}
			}
			elModal.hidden = false;
			if (elModalOk) {
				elModalOk.focus();
			}
		}

		function closeModal() {
			if (elModal) {
				elModal.hidden = true;
			}
			modalCallbacks = null;
		}

		function postJson(path, body) {
			return fetch(String(cfg.restBase).replace(/\/$/, '') + path, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.nonce || ''
				},
				body: JSON.stringify(body)
			}).then(function (resp) {
				return resp.json().catch(function () { return {}; }).then(function (data) {
					if (!resp.ok) {
						var err = new Error((data && data.message) ? data.message : ('HTTP ' + resp.status));
						err.code = data && data.code ? data.code : '';
						err.status = resp.status;
						throw err;
					}
					return data;
				});
			});
		}

		function selectCardElement(card) {
			var id = parseInt(card.getAttribute('data-pix-post-id'), 10);
			if (!id) {
				return null;
			}
			return {
				id: id,
				title: card.getAttribute('data-pix-title') || 'Untitled',
				rating: card.getAttribute('data-pix-rating') || 'g'
			};
		}

		function handleApplyMetadata() {
			var ids = getSelectedIds();
			if (!ids.length || isBusy || opts.canEdit === false) {
				return;
			}

			var payload = { post_ids: ids };
			var hasChange = false;

			if (elRating && elRating.value) {
				payload.rating = elRating.value;
				hasChange = true;
			}
			if (elOrigin && elOrigin.value) {
				payload.origin = elOrigin.value;
				hasChange = true;
			}
			if (elCatMode && elCatMode.value !== 'keep') {
				if (elCatMode.value === 'add' && !selectedCatIds.length) {
					showToast('Select at least one category to add.', 'error');
					return;
				}
				payload.categories_mode = elCatMode.value;
				payload.categories = selectedCatIds.slice();
				hasChange = true;
			}
			if (elTagsAdd && elTagsAdd.value.trim()) {
				payload.tags_add = elTagsAdd.value.trim();
				hasChange = true;
			}
			if (elTagsRemove && elTagsRemove.value.trim()) {
				payload.tags_remove = elTagsRemove.value.trim();
				hasChange = true;
			}
			if (elSeriesMode && elSeriesMode.value !== 'keep') {
				if (elSeriesMode.value === 'set' && (!elSeriesInput || !elSeriesInput.value.trim())) {
					showToast('Enter a series name or choose Clear.', 'error');
					return;
				}
				payload.series_mode = elSeriesMode.value;
				payload.series = elSeriesInput ? elSeriesInput.value.trim() : '';
				hasChange = true;
			}

			if (!hasChange) {
				showToast('Choose at least one field to update.', 'error');
				return;
			}

			isBusy = true;
			setProgress('Updating ' + ids.length + ' artwork(s)…');
			syncCardUI();

			postJson('/update', payload)
				.then(function (data) {
					var updated = Array.isArray(data.updated) ? data.updated : [];
					var failed = Array.isArray(data.failed) ? data.failed : [];
					syncHeaderPendingCount(data.pendingCount);
					resetDrawerFields();
					clearSelection();
					if (failed.length) {
						showToast('Updated ' + updated.length + ', failed ' + failed.length + '.', 'error');
					} else {
						showToast('Updated ' + updated.length + ' artwork(s).', 'success');
					}
					window.dispatchEvent(new CustomEvent('pix:gallery-refresh'));
				})
				.catch(function (err) {
					showToast('Update failed: ' + err.message, 'error');
				})
				.finally(function () {
					isBusy = false;
					setProgress('');
					syncCardUI();
				});
		}

		function handleMoveToPending() {
			var ids = getSelectedIds();
			if (!ids.length || isBusy || opts.canUnapprove === false) {
				return;
			}
			openModal({
				title: 'Move to Pending Review?',
				desc: 'Move ' + ids.length + ' selected artwork(s) back to Pending Review? They will be hidden from the public gallery until re-approved.',
				okLabel: 'Move to Pending',
				danger: false,
				onConfirm: function () {
					isBusy = true;
					setProgress('Moving ' + ids.length + ' artwork(s) to Pending…');
					syncCardUI();
					postJson('/update', { post_ids: ids, status: 'pending' })
						.then(function (data) {
							var moved = Array.isArray(data.movedToPending) ? data.movedToPending : [];
							syncHeaderPendingCount(data.pendingCount);
							clearSelection();
							showToast('Moved ' + moved.length + ' artwork(s) to Pending Review.', 'success');
							window.dispatchEvent(new CustomEvent('pix:gallery-refresh'));
						})
						.catch(function (err) {
							showToast('Failed: ' + err.message, 'error');
						})
						.finally(function () {
							isBusy = false;
							setProgress('');
							syncCardUI();
						});
				}
			});
		}

		function handleBulkTrash() {
			var ids = getSelectedIds();
			if (!ids.length || isBusy || opts.canTrash === false) {
				return;
			}
			openModal({
				title: 'Move selected artworks to Trash?',
				desc: ids.length === 1
					? '1 selected artwork will be moved to WordPress Trash. You can restore it later from WP Admin.'
					: ids.length + ' selected artworks will be moved to WordPress Trash. You can restore them later from WP Admin.',
				okLabel: 'Move to Trash',
				danger: true,
				onConfirm: function () {
					isBusy = true;
					setProgress('Trashing ' + ids.length + ' artwork(s)…');
					syncCardUI();
					postJson('/trash', { post_ids: ids })
						.then(function (data) {
							var trashed = Array.isArray(data.trashed) ? data.trashed : [];
							var failed = Array.isArray(data.failed) ? data.failed : [];
							syncHeaderPendingCount(data.pendingCount);
							clearSelection();
							if (failed.length) {
								showToast('Trashed ' + trashed.length + ', failed ' + failed.length + '.', 'error');
							} else {
								showToast('Moved ' + trashed.length + ' artwork(s) to Trash.', 'success');
							}
							window.dispatchEvent(new CustomEvent('pix:gallery-refresh'));
						})
						.catch(function (err) {
							showToast('Trash failed: ' + err.message, 'error');
						})
						.finally(function () {
							isBusy = false;
							setProgress('');
							syncCardUI();
						});
				}
			});
		}

		function runBulkAi(items, confirmExplicit) {
			if (!items.length || isBusy) {
				return;
			}
			isBusy = true;
			syncCardUI();

			var providerId = getActiveProviderId();
			var providerLabel = getActiveProviderLabel();
			var okCount = 0;
			var failCount = 0;
			var lastErr = '';
			var idx = 0;

			function next() {
				if (idx >= items.length) {
					isBusy = false;
					setProgress('');
					clearSelection();
					if (failCount > 0) {
						showToast('Reclassified ' + okCount + '/' + items.length + ' with ' + providerLabel + ' (' + failCount + ' failed' + (lastErr ? ': ' + lastErr : '') + ').', 'error');
					} else {
						showToast('Reclassified ' + okCount + ' artwork(s) with ' + providerLabel + '!', 'success');
					}
					window.dispatchEvent(new CustomEvent('pix:gallery-refresh'));
					syncCardUI();
					return;
				}

				var item = items[idx];
				idx += 1;
				setProgress('Reclassifying ' + idx + ' / ' + items.length + ' with ' + providerLabel + '…');

				postJson('/reclassify', {
					post_id: item.id,
					confirm_explicit: Boolean(confirmExplicit),
					provider: providerId
				})
					.then(function () {
						okCount += 1;
					})
					.catch(function (err) {
						failCount += 1;
						lastErr = err.message || 'Error';
					})
					.finally(next);
			}

			next();
		}

		function handleBulkAi() {
			var items = getSelectedItems();
			if (!items.length || isBusy || !opts.aiAvailable || opts.canAi === false) {
				return;
			}
			var warnSlugs = Array.isArray(opts.aiWarnSlugs) ? opts.aiWarnSlugs : ['ma', 'ma-scat'];
			var flagged = [];
			var safe = [];

			items.forEach(function (item) {
				if (warnSlugs.length && warnSlugs.indexOf(item.rating) !== -1) {
					flagged.push(item);
				} else {
					safe.push(item);
				}
			});

			if (flagged.length > 0) {
				var providerLabel = getActiveProviderLabel();
				var modalCfg = {
					title: 'Send flagged artworks to ' + providerLabel + '?',
					desc: flagged.length + ' of ' + items.length + ' selected artwork(s) are rated at or above your warning threshold. Confirm to send them to ' + providerLabel + ' for reclassification.',
					okLabel: 'Send All (' + items.length + ')',
					danger: true,
					onConfirm: function () {
						runBulkAi(items, true);
					}
				};
				if (safe.length > 0) {
					modalCfg.altLabel = 'Skip Flagged & Send Others (' + safe.length + ')';
					modalCfg.onAlt = function () {
						runBulkAi(safe, false);
					};
				}
				openModal(modalCfg);
				return;
			}

			runBulkAi(items, false);
		}

		// Events.
		if (elToggleBtn) {
			elToggleBtn.addEventListener('click', function () {
				setBulkMode(!isActive);
			});
		}
		if (elExitBtn) {
			elExitBtn.addEventListener('click', function () {
				if (!isBusy) {
					setBulkMode(false);
				}
			});
		}
		if (elDrawerToggle) {
			elDrawerToggle.addEventListener('click', function () {
				setDrawerOpen(!isDrawerOpen);
			});
		}
		if (elClearSel) {
			elClearSel.addEventListener('click', clearSelection);
		}
		if (elSelectAll) {
			elSelectAll.addEventListener('change', function () {
				var cards = getVisibleCards();
				if (elSelectAll.checked) {
					cards.forEach(function (card) {
						var meta = selectCardElement(card);
						if (meta) {
							selected[meta.id] = meta;
						}
					});
				} else {
					cards.forEach(function (card) {
						var id = parseInt(card.getAttribute('data-pix-post-id'), 10);
						if (id) {
							delete selected[id];
						}
					});
				}
				syncCardUI();
			});
		}
		if (elSeriesMode && elSeriesInput) {
			elSeriesMode.addEventListener('change', function () {
				elSeriesInput.hidden = elSeriesMode.value !== 'set';
			});
		}
		elCatChips.forEach(function (chip) {
			chip.addEventListener('click', function () {
				var cid = parseInt(chip.getAttribute('data-pix-bulk-cat-chip'), 10);
				if (!cid) {
					return;
				}
				var idx = selectedCatIds.indexOf(cid);
				if (idx !== -1) {
					selectedCatIds.splice(idx, 1);
					chip.classList.remove('is-active');
					chip.setAttribute('aria-pressed', 'false');
				} else {
					selectedCatIds.push(cid);
					chip.classList.add('is-active');
					chip.setAttribute('aria-pressed', 'true');
				}
				if (elCatMode && elCatMode.value === 'keep' && selectedCatIds.length) {
					elCatMode.value = 'add';
				}
			});
		});
		if (elApplyBtn) {
			elApplyBtn.addEventListener('click', handleApplyMetadata);
		}
		if (elResetBtn) {
			elResetBtn.addEventListener('click', resetDrawerFields);
		}
		if (elAiBtn) {
			elAiBtn.addEventListener('click', handleBulkAi);
		}
		if (elPendingBtn) {
			elPendingBtn.addEventListener('click', handleMoveToPending);
		}
		if (elTrashBtn) {
			elTrashBtn.addEventListener('click', handleBulkTrash);
		}

		// Modal events.
		if (elModalCancel) {
			elModalCancel.addEventListener('click', closeModal);
		}
		if (elModalOk) {
			elModalOk.addEventListener('click', function () {
				var cb = modalCallbacks && modalCallbacks.onConfirm;
				closeModal();
				if (cb) { cb(); }
			});
		}
		if (elModalAlt) {
			elModalAlt.addEventListener('click', function () {
				var cb = modalCallbacks && modalCallbacks.onAlt;
				closeModal();
				if (cb) { cb(); }
			});
		}
		if (elModal) {
			elModal.addEventListener('click', function (e) {
				if (e.target === elModal) {
					closeModal();
				}
			});
		}

		// Intercept card clicks while Bulk Edit mode is active (capture phase so card links never navigate).
		results.addEventListener('click', function (e) {
			if (!isActive) {
				return;
			}
			// Let blur/unblur, re-blur, bookmark, pagination, and modified new-tab clicks behave normally.
			if (e.target.closest('.pix-blur-overlay') || e.target.closest('.pix-reblur-btn') || e.target.closest('.pix-bookmark-btn') || e.target.closest('[data-pix-page]') || e.target.closest('[data-pix-clear-filters]')) {
				return;
			}
			if (e.metaKey || e.ctrlKey || e.altKey || e.button !== 0) {
				return;
			}
			var card = e.target.closest('.pix-card[data-pix-post-id]');
			if (!card) {
				return;
			}

			e.preventDefault();
			e.stopPropagation();

			var cards = getVisibleCards();
			var clickedIdx = cards.indexOf(card);
			var meta = selectCardElement(card);
			if (!meta) {
				return;
			}

			if (e.shiftKey && lastClickedIndex !== -1 && clickedIdx !== -1) {
				var start = Math.min(lastClickedIndex, clickedIdx);
				var end = Math.max(lastClickedIndex, clickedIdx);
				for (var i = start; i <= end; i++) {
					var rangeMeta = selectCardElement(cards[i]);
					if (rangeMeta) {
						selected[rangeMeta.id] = rangeMeta;
					}
				}
			} else {
				if (selected[meta.id]) {
					delete selected[meta.id];
				} else {
					selected[meta.id] = meta;
				}
				lastClickedIndex = clickedIdx;
			}

			syncCardUI();
		}, true);

		// Re-sync selections whenever dynamic filters swap the grid HTML.
		window.addEventListener('pix:gallery-rendered', function () {
			if (isActive) {
				pruneSelectionToVisible();
			}
		});

		// Escape closes modal or exits Bulk Edit mode.
		document.addEventListener('keydown', function (e) {
			if (e.key !== 'Escape') {
				return;
			}
			if (modalCallbacks) {
				e.preventDefault();
				closeModal();
				return;
			}
			if (!isActive || isBusy) {
				return;
			}
			var target = e.target;
			if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT')) {
				return;
			}
			var ss = document.getElementById('pix-slideshow');
			if (ss && !ss.hidden) {
				return;
			}
			setBulkMode(false);
		});
	});
})();
