/* Pix Gallery & Content Ratings — Artwork Review Queue & Approval Wizard */
(function () {
	'use strict';

	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (k) {
				var v = attrs[k];
				if (v === null || v === undefined || v === false) {
					return;
				}
				if (k === 'className') {
					node.className = v;
				} else if (k === 'text') {
					node.textContent = String(v);
				} else if (k === 'dataset' && typeof v === 'object') {
					Object.keys(v).forEach(function (dk) {
						node.dataset[dk] = String(v[dk]);
					});
				} else if (k.indexOf('on') === 0 && typeof v === 'function') {
					node.addEventListener(k.slice(2).toLowerCase(), v);
				} else if (v === true) {
					node.setAttribute(k, '');
				} else {
					node.setAttribute(k, String(v));
				}
			});
		}
		if (Array.isArray(children)) {
			children.forEach(function (c) {
				if (c === null || c === undefined || c === false) {
					return;
				}
				node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
			});
		}
		return node;
	}

	function parseTagsInput(str) {
		var seen = {};
		var out = [];
		String(str || '').split(',').forEach(function (raw) {
			var clean = raw.trim().replace(/^#+/, '');
			var key = clean.toLowerCase();
			if (clean && !seen[key]) {
				seen[key] = true;
				out.push(clean);
			}
		});
		return out;
	}

	function initReviewApp(root) {
		var cfg = window.pixReviewConfig || {};
		var initial = cfg.initialQueue || {};

		function defaultBulkDraft() {
			return {
				rating: '',
				origin: '',
				categories_mode: 'keep',
				categories: [],
				tags_add: '',
				tags_remove: '',
				series_mode: 'keep',
				series: '',
				show_prompt: 'keep'
			};
		}

		var state = {
			mode: 'wizard',
			items: Array.isArray(initial.items) ? initial.items.slice() : [],
			taxonomies: initial.taxonomies || { ratings: [], origins: [], categories: [], series: [] },
			pendingTotal: typeof initial.pending_total === 'number' ? initial.pending_total : 0,
			filters: {
				rating: 'all',
				origin: 'all',
				order: 'asc'
			},
			blurMa: Boolean(cfg.defaultBlurMa),
			revealedIds: {},
			activeIndex: 0,
			activeImageIndex: 0,
			selectedIds: {},
			lastSelectedIndex: -1,
			bulkEditOpen: false,
			bulkDraft: defaultBulkDraft(),
			draft: null,
			draftItemId: 0,
			dirty: false,
			busy: false,
			loading: false,
			selectedProvider: (cfg.aiProvider && cfg.aiProvider.id) ? cfg.aiProvider.id : 'auto',
			aiProgress: null,
			explicitModal: null
		};

		function hasBulkDraftChanges() {
			var b = state.bulkDraft;
			if (!b) {
				return false;
			}
			if (b.rating !== '' || b.origin !== '' || b.show_prompt !== 'keep') {
				return true;
			}
			if (b.categories_mode === 'replace' || (b.categories_mode === 'add' && b.categories.length > 0)) {
				return true;
			}
			if (String(b.tags_add || '').trim() !== '' || String(b.tags_remove || '').trim() !== '') {
				return true;
			}
			if (b.series_mode === 'clear' || (b.series_mode === 'set' && String(b.series || '').trim() !== '')) {
				return true;
			}
			return false;
		}

		function getActiveProviderLabel() {
			var list = Array.isArray(cfg.aiProviders) ? cfg.aiProviders : [];
			for (var i = 0; i < list.length; i++) {
				if (list[i].id === state.selectedProvider) {
					return list[i].label || list[i].id;
				}
			}
			if (cfg.aiProvider && cfg.aiProvider.label) {
				return cfg.aiProvider.label;
			}
			return 'AI Agent';
		}

		var toastContainer = el('div', { className: 'pix-review-toasts', 'aria-live': 'polite' });
		document.body.appendChild(toastContainer);

		function showToast(message, type, linkObj) {
			var children = [el('span', { text: message })];
			if (linkObj && linkObj.url) {
				children.push(el('a', { href: linkObj.url, target: '_blank', rel: 'noopener noreferrer', text: linkObj.label || 'View →' }));
			}
			var toast = el('div', { className: 'pix-review-toast is-' + (type || 'success') }, children);
			toastContainer.appendChild(toast);
			window.setTimeout(function () {
				if (toast.parentNode) {
					toast.parentNode.removeChild(toast);
				}
			}, 4500);
		}

		function syncHeaderCount(count) {
			state.pendingTotal = Math.max(0, parseInt(count, 10) || 0);
			document.querySelectorAll('[data-pix-review-count]').forEach(function (badge) {
				badge.textContent = String(state.pendingTotal);
				if (state.pendingTotal <= 0) {
					badge.setAttribute('hidden', '');
				} else {
					badge.removeAttribute('hidden');
				}
			});
		}

		function apiRequest(path, method, body) {
			var url = (cfg.restBase || '') + path;
			var opts = {
				method: method || 'GET',
				credentials: 'same-origin',
				headers: {
					'X-WP-Nonce': cfg.nonce || ''
				}
			};
			if (body !== undefined) {
				opts.headers['Content-Type'] = 'application/json';
				opts.body = JSON.stringify(body);
			}
			return fetch(url, opts).then(function (resp) {
				return resp.json().catch(function () { return {}; }).then(function (data) {
					if (!resp.ok) {
						throw new Error((data && data.message) || ('HTTP ' + resp.status));
					}
					return data;
				});
			});
		}

		function buildDraftFromItem(item) {
			if (!item) {
				return null;
			}
			return {
				title: item.title || '',
				age_rating: (item.rating && item.rating.slug) || 'g',
				ai_origin: (item.origin && item.origin.slug) || '',
				categories: Array.isArray(item.categories) ? item.categories.map(function (c) { return Number(c.id); }) : [],
				tagsText: Array.isArray(item.tags) ? item.tags.join(', ') : '',
				seriesText: Array.isArray(item.series) ? item.series.join(', ') : '',
				show_prompt: item.gen_meta ? Boolean(item.gen_meta.show_prompt) : true
			};
		}

		function ensureDraft(forceReset) {
			var item = state.items[state.activeIndex] || null;
			if (!item) {
				state.draft = null;
				state.draftItemId = 0;
				state.dirty = false;
				return;
			}
			if (forceReset || state.draftItemId !== item.id) {
				state.draft = buildDraftFromItem(item);
				state.draftItemId = item.id;
				state.activeImageIndex = 0;
				state.dirty = false;
			}
		}

		function draftToEditsPayload() {
			if (!state.draft) {
				return {};
			}
			return {
				title: state.draft.title,
				age_rating: state.draft.age_rating,
				ai_origin: state.draft.ai_origin,
				categories: state.draft.categories.slice(),
				tags: parseTagsInput(state.draft.tagsText),
				series: parseTagsInput(state.draft.seriesText),
				show_prompt: Boolean(state.draft.show_prompt)
			};
		}

		function fetchQueue() {
			state.loading = true;
			render();
			var qs = '?rating=' + encodeURIComponent(state.filters.rating)
				+ '&origin=' + encodeURIComponent(state.filters.origin)
				+ '&order=' + encodeURIComponent(state.filters.order)
				+ '&per_page=50&page=1';
			return apiRequest('/queue' + qs, 'GET')
				.then(function (data) {
					state.items = Array.isArray(data.items) ? data.items : [];
					if (data.taxonomies) {
						state.taxonomies = data.taxonomies;
					}
					syncHeaderCount(data.pending_total);
					state.selectedIds = {};
					state.lastSelectedIndex = -1;
					if (state.activeIndex >= state.items.length) {
						state.activeIndex = Math.max(0, state.items.length - 1);
					}
					ensureDraft(true);
				})
				.catch(function (err) {
					showToast('Failed to load queue: ' + err.message, 'error');
				})
				.finally(function () {
					state.loading = false;
					render();
				});
		}

		function handleSaveDraft(onSaved) {
			var item = state.items[state.activeIndex];
			if (!item || state.busy) {
				return;
			}
			state.busy = true;
			render();
			apiRequest('/update', 'POST', { post_id: item.id, edits: draftToEditsPayload() })
				.then(function (data) {
					if (data && data.item) {
						state.items[state.activeIndex] = data.item;
					}
					if (data && data.taxonomies) {
						state.taxonomies = data.taxonomies;
					}
					if (data && typeof data.remaining_count === 'number') {
						syncHeaderCount(data.remaining_count);
					}
					ensureDraft(true);
					showToast('Saved changes for "' + (data.item ? data.item.title : item.title) + '".', 'success');
					if (typeof onSaved === 'function') {
						onSaved();
					}
				})
				.catch(function (err) {
					showToast('Save failed: ' + err.message, 'error');
				})
				.finally(function () {
					state.busy = false;
					render();
				});
		}

		function removeItemsFromState(ids) {
			var removedSet = {};
			ids.forEach(function (id) {
				removedSet[id] = true;
				delete state.selectedIds[id];
			});
			state.items = state.items.filter(function (it) { return !removedSet[it.id]; });
			if (state.activeIndex >= state.items.length) {
				state.activeIndex = Math.max(0, state.items.length - 1);
			}
			ensureDraft(true);
		}

		function handleBulkUpdate(ids, andApprove) {
			if (!ids.length || state.busy || !hasBulkDraftChanges()) {
				return;
			}
			var b = state.bulkDraft;
			var payload = {
				post_ids: ids.slice(),
				rating: b.rating,
				origin: b.origin,
				categories_mode: b.categories_mode,
				categories: b.categories.slice(),
				tags_add: b.tags_add,
				tags_remove: b.tags_remove,
				series_mode: b.series_mode,
				series: b.series,
				show_prompt: b.show_prompt
			};
			var filterChanged = (state.filters.rating !== 'all' && b.rating && b.rating !== state.filters.rating)
				|| (state.filters.origin !== 'all' && b.origin && b.origin !== state.filters.origin);

			state.busy = true;
			render();
			apiRequest('/bulk-update', 'POST', payload)
				.then(function (data) {
					var updated = Array.isArray(data.updated) ? data.updated : [];
					var failed = Array.isArray(data.failed) ? data.failed : [];
					if (data && data.taxonomies) {
						state.taxonomies = data.taxonomies;
					}
					if (data && typeof data.remaining_count === 'number') {
						syncHeaderCount(data.remaining_count);
					}
					if (updated.length) {
						var byId = {};
						updated.forEach(function (it) { byId[it.id] = it; });
						for (var i = 0; i < state.items.length; i++) {
							if (byId[state.items[i].id]) {
								state.items[i] = byId[state.items[i].id];
							}
						}
						ensureDraft(true);
						state.bulkDraft = defaultBulkDraft();
						if (!andApprove) {
							showToast('Updated ' + updated.length + ' pending artwork' + (updated.length === 1 ? '' : 's') + '!', 'success');
						}
					}
					if (failed.length) {
						showToast('Failed to update ' + failed.length + ' item(s): ' + (failed[0].reason || 'Unknown error'), 'error');
					}
					state.busy = false;
					if (andApprove && updated.length) {
						state.bulkEditOpen = false;
						handleApprove(updated.map(function (it) { return it.id; }), null);
						return;
					}
					if (filterChanged && updated.length) {
						fetchQueue();
						return;
					}
					render();
				})
				.catch(function (err) {
					state.busy = false;
					showToast('Bulk update failed: ' + err.message, 'error');
					render();
				});
		}

		function handleApprove(ids, editsPayload) {
			if (!ids.length || state.busy) {
				return;
			}
			state.busy = true;
			render();
			var body = { post_ids: ids };
			if (editsPayload) {
				body.edits = editsPayload;
			}
			apiRequest('/approve', 'POST', body)
				.then(function (data) {
					var approved = Array.isArray(data.approved) ? data.approved : [];
					var failed = Array.isArray(data.failed) ? data.failed : [];
					if (typeof data.remaining_count === 'number') {
						syncHeaderCount(data.remaining_count);
					}
					if (approved.length) {
						removeItemsFromState(approved.map(function (a) { return a.id; }));
						if (approved.length === 1) {
							showToast('Published "' + (approved[0].title || 'Artwork') + '"!', 'success', { url: approved[0].url, label: 'View →' });
						} else {
							showToast('Approved and published ' + approved.length + ' artworks!', 'success');
						}
					}
					if (failed.length) {
						showToast('Failed to approve ' + failed.length + ' item(s): ' + (failed[0].reason || 'Unknown error'), 'error');
					}
				})
				.catch(function (err) {
					showToast('Approve failed: ' + err.message, 'error');
				})
				.finally(function () {
					state.busy = false;
					render();
				});
		}

		function handleTrash(ids) {
			if (!ids.length || state.busy) {
				return;
			}
			var msg = ids.length === 1
				? 'Move this artwork to WordPress Trash?'
				: 'Move ' + ids.length + ' selected artworks to WordPress Trash?';
			if (!window.confirm(msg)) {
				return;
			}
			state.busy = true;
			render();
			apiRequest('/trash', 'POST', { post_ids: ids })
				.then(function (data) {
					var trashed = Array.isArray(data.trashed) ? data.trashed : [];
					var failed = Array.isArray(data.failed) ? data.failed : [];
					if (typeof data.remaining_count === 'number') {
						syncHeaderCount(data.remaining_count);
					}
					if (trashed.length) {
						removeItemsFromState(trashed);
						showToast('Moved ' + trashed.length + ' artwork(s) to Trash.', 'success');
					}
					if (failed.length) {
						showToast('Could not trash ' + failed.length + ' item(s): ' + (failed[0].reason || 'Unknown error'), 'error');
					}
				})
				.catch(function (err) {
					showToast('Trash failed: ' + err.message, 'error');
				})
				.finally(function () {
					state.busy = false;
					render();
				});
		}

		function getItemEffectiveRatingSlug(item) {
			if (state.mode === 'wizard' && state.draft && item && state.draftItemId === item.id && state.draft.age_rating) {
				return state.draft.age_rating;
			}
			return (item && item.rating && item.rating.slug) || 'g';
		}

		function getRatingMetaBySlug(slug) {
			var list = (state.taxonomies && Array.isArray(state.taxonomies.ratings)) ? state.taxonomies.ratings : [];
			for (var i = 0; i < list.length; i++) {
				if (list[i].slug === slug) {
					return list[i];
				}
			}
			return { slug: slug, label: String(slug || '').toUpperCase(), name: String(slug || '').toUpperCase(), is_explicit: slug === 'ma' || slug === 'ma-scat' };
		}

		function isItemExplicit(item) {
			if (!item || !item.rating) {
				return false;
			}
			return Boolean(item.rating.is_explicit || item.rating.slug === 'ma' || item.rating.slug === 'ma-scat');
		}

		function requiresAiWarning(item) {
			if (!item) {
				return false;
			}
			var warnSlugs = Array.isArray(cfg.aiWarnSlugs) ? cfg.aiWarnSlugs : ['ma', 'ma-scat'];
			if (!warnSlugs.length) {
				return false;
			}
			var slug = getItemEffectiveRatingSlug(item);
			return warnSlugs.indexOf(slug) !== -1;
		}

		function requestAiReclassify(targetItems) {
			if (state.busy || !Array.isArray(targetItems) || !targetItems.length) {
				return;
			}
			if (!cfg.aiAvailable) {
				showToast('No AI provider is active. Configure a provider in WP Admin → Settings → Connectors.', 'error');
				return;
			}

			var explicitItems = [];
			var safeItems = [];
			targetItems.forEach(function (it) {
				if (requiresAiWarning(it)) {
					explicitItems.push(it);
				} else {
					safeItems.push(it);
				}
			});

			if (explicitItems.length > 0) {
				state.explicitModal = {
					targetItems: targetItems.slice(),
					explicitItems: explicitItems,
					safeItems: safeItems
				};
				render();
				return;
			}

			runAiReclassify(targetItems, false);
		}

		function runAiReclassify(items, confirmExplicit) {
			if (!items.length || state.busy) {
				return;
			}
			state.explicitModal = null;
			state.busy = true;
			var providerLabel = getActiveProviderLabel();
			var updatedCount = 0;
			var errors = [];

			function processNext(idx) {
				if (idx >= items.length) {
					state.busy = false;
					state.aiProgress = null;
					if (updatedCount > 0) {
						showToast('Reclassified ' + updatedCount + ' artwork' + (updatedCount === 1 ? '' : 's') + ' with ' + providerLabel + '!', 'success');
					}
					if (errors.length > 0) {
						var firstErr = errors[0];
						showToast(
							errors.length === 1
								? (providerLabel + ' failed for "' + (firstErr.title || 'artwork') + '": ' + firstErr.reason)
								: (errors.length + ' failed — ' + firstErr.reason),
							'error'
						);
					}
					render();
					return;
				}

				var currentItem = items[idx];
				state.aiProgress = {
					current: idx + 1,
					total: items.length,
					label: currentItem.title || ('Post #' + currentItem.id),
					providerLabel: providerLabel
				};
				render();

				apiRequest('/reclassify', 'POST', {
					post_ids: [currentItem.id],
					confirm_explicit: Boolean(confirmExplicit),
					provider: state.selectedProvider || 'auto'
				})
					.then(function (data) {
						if (data && data.provider_label) {
							providerLabel = data.provider_label;
						}
						if (data && typeof data.remaining_count === 'number') {
							syncHeaderCount(data.remaining_count);
						}
						if (data && Array.isArray(data.updated) && data.updated.length) {
							var refreshed = data.updated[0];
							for (var i = 0; i < state.items.length; i++) {
								if (state.items[i].id === refreshed.id) {
									state.items[i] = refreshed;
									if (state.activeIndex === i) {
										ensureDraft(true);
									}
									break;
								}
							}
							updatedCount += 1;
						}
						if (data && Array.isArray(data.failed) && data.failed.length) {
							errors.push(data.failed[0]);
						}
					})
					.catch(function (err) {
						errors.push({ id: currentItem.id, title: currentItem.title || '', reason: err.message });
					})
					.then(function () {
						processNext(idx + 1);
					});
			}

			processNext(0);
		}

		function openGalleryLightbox(item, startIdx) {
			var list = [];
			if (item.full_url || item.stage_url) {
				list.push({ src: item.full_url || item.stage_url, alt: item.title || '' });
			}
			if (Array.isArray(item.extra_images)) {
				item.extra_images.forEach(function (img) {
					if (img && img.url) {
						list.push({ src: img.url, alt: img.alt || item.title || '' });
					}
				});
			}
			if (!list.length) {
				return;
			}
			if (window.pixThemeLightbox && typeof window.pixThemeLightbox.open === 'function') {
				window.pixThemeLightbox.open(list, startIdx || 0);
			} else if (list[startIdx || 0]) {
				window.open(list[startIdx || 0].src, '_blank', 'noopener,noreferrer');
			}
		}

		function isItemBlurred(item) {
			if (!state.blurMa || state.revealedIds[item.id]) {
				return false;
			}
			return isItemExplicit(item);
		}

		function navigateWizard(delta) {
			if (!state.items.length) {
				return;
			}
			var next = state.activeIndex + delta;
			if (next < 0) {
				next = state.items.length - 1;
			} else if (next >= state.items.length) {
				next = 0;
			}
			state.activeIndex = next;
			ensureDraft(true);
			render();
		}

		function renderToolbar() {
			var ratingSelect = el('select', {
				className: 'pix-review-select',
				'aria-label': 'Filter by rating',
				onChange: function (e) {
					state.filters.rating = e.target.value;
					fetchQueue();
				}
			}, [el('option', { value: 'all', text: 'All Ratings', selected: state.filters.rating === 'all' })].concat(
				(state.taxonomies.ratings || []).map(function (r) {
					return el('option', { value: r.slug, text: r.label, selected: state.filters.rating === r.slug });
				})
			));

			var originSelect = el('select', {
				className: 'pix-review-select',
				'aria-label': 'Filter by AI origin',
				onChange: function (e) {
					state.filters.origin = e.target.value;
					fetchQueue();
				}
			}, [el('option', { value: 'all', text: 'All Origins', selected: state.filters.origin === 'all' })].concat(
				(state.taxonomies.origins || []).map(function (o) {
					return el('option', { value: o.slug, text: o.name, selected: state.filters.origin === o.slug });
				})
			));

			var orderSelect = el('select', {
				className: 'pix-review-select',
				'aria-label': 'Sort order',
				onChange: function (e) {
					state.filters.order = e.target.value;
					fetchQueue();
				}
			}, [
				el('option', { value: 'asc', text: 'Oldest First', selected: state.filters.order === 'asc' }),
				el('option', { value: 'desc', text: 'Newest First', selected: state.filters.order === 'desc' })
			]);

			var canUseAi = cfg.canUseAi !== false;
			var availableProviders = (canUseAi && Array.isArray(cfg.aiProviders)) ? cfg.aiProviders : [];
			var providerSelect = availableProviders.length >= 2
				? el('select', {
					className: 'pix-review-select',
					'aria-label': 'AI classification agent',
					title: 'Choose AI provider for reclassification',
					onChange: function (e) {
						state.selectedProvider = e.target.value;
						render();
					}
				}, [el('option', { value: 'auto', text: 'AI: Auto', selected: state.selectedProvider === 'auto' })].concat(
					availableProviders.map(function (p) {
						return el('option', { value: p.id, text: 'AI: ' + p.label, selected: state.selectedProvider === p.id });
					})
				))
				: null;

			return el('div', { className: 'pix-review-toolbar' }, [
				el('div', { className: 'pix-review-toolbar-left' }, [
					el('h1', { className: 'pix-review-title' }, [
						el('span', { text: 'Review Queue' }),
						el('span', { className: 'pix-review-count-pill', text: state.pendingTotal + ' pending' })
					]),
					el('div', { className: 'pix-review-mode-toggle', role: 'group', 'aria-label': 'Queue layout' }, [
						el('button', {
							type: 'button',
							className: 'pix-review-mode-btn' + (state.mode === 'wizard' ? ' is-active' : ''),
							'aria-pressed': state.mode === 'wizard' ? 'true' : 'false',
							text: 'Wizard',
							onClick: function () {
								state.mode = 'wizard';
								ensureDraft(false);
								render();
							}
						}),
						el('button', {
							type: 'button',
							className: 'pix-review-mode-btn' + (state.mode === 'grid' ? ' is-active' : ''),
							'aria-pressed': state.mode === 'grid' ? 'true' : 'false',
							text: 'Bulk Grid',
							onClick: function () {
								state.mode = 'grid';
								render();
							}
						})
					])
				]),
				el('div', { className: 'pix-review-toolbar-right' }, [
					providerSelect,
					ratingSelect,
					originSelect,
					orderSelect,
					el('label', { className: 'pix-review-toggle-label' }, [
						el('input', {
							type: 'checkbox',
							checked: state.blurMa,
							onChange: function (e) {
								state.blurMa = Boolean(e.target.checked);
								if (state.blurMa) {
									state.revealedIds = {};
								}
								render();
							}
						}),
						el('span', { text: 'Blur MA' })
					]),
					el('button', {
						type: 'button',
						className: 'pix-review-icon-btn',
						disabled: state.busy || state.loading,
						text: '↻ Refresh',
						onClick: function () { fetchQueue(); }
					})
				])
			]);
		}

		function renderEmpty() {
			var filtered = state.filters.rating !== 'all' || state.filters.origin !== 'all';
			return el('div', { className: 'pix-review-empty' }, [
				el('div', { className: 'pix-review-empty-icon', text: '✓' }),
				el('h2', { text: filtered ? 'No matching pending artworks' : 'All caught up!' }),
				el('p', {
					text: filtered
						? 'Try clearing your rating or origin filters to see other artworks awaiting review.'
						: 'There are currently no pending artworks waiting for final approval.'
				}),
				el('div', { className: 'pix-prefs-actions', style: 'justify-content:center;' }, [
					filtered ? el('button', {
						type: 'button',
						className: 'pix-btn pix-btn-primary',
						text: 'Clear Filters',
						onClick: function () {
							state.filters.rating = 'all';
							state.filters.origin = 'all';
							fetchQueue();
						}
					}) : null,
					el('a', { className: 'pix-btn pix-btn-secondary', href: cfg.homeUrl || '/', text: 'Back to Gallery' }),
					cfg.adminPendingUrl ? el('a', { className: 'pix-btn pix-btn-secondary', href: cfg.adminPendingUrl, text: 'WP Pending List ↗' }) : null
				])
			]);
		}

		function renderAiMetaCard(item) {
			var gm = item.gen_meta;
			if (!gm) {
				return null;
			}

			var badges = [];
			if (gm.generator) {
				badges.push(el('span', { className: 'pix-gen-badge', text: gm.generator }));
			}
			if (gm.model) {
				badges.push(el('span', { className: 'pix-gen-badge is-model', text: gm.model }));
			}
			if (!gm.show_prompt) {
				badges.push(el('span', { className: 'pix-review-hidden-flag', text: 'Hidden from public' }));
			}

			var bodyChildren = [];
			if (gm.prompt) {
				var promptCopyBtn = el('button', {
					type: 'button',
					className: 'pix-copy-prompt-btn',
					'data-copy-text': gm.prompt,
					text: 'Copy Prompt'
				});
				bodyChildren.push(el('div', null, [
					el('div', { className: 'pix-review-ai-prompt-head' }, [
						el('span', { className: 'pix-gen-label', text: 'Positive Prompt' }),
						promptCopyBtn
					]),
					el('pre', { className: 'pix-review-ai-pre', text: gm.prompt })
				]));
			}
			if (gm.negative_prompt) {
				bodyChildren.push(el('div', null, [
					el('div', { className: 'pix-review-ai-prompt-head' }, [
						el('span', { className: 'pix-gen-label', text: 'Negative Prompt' }),
						el('button', {
							type: 'button',
							className: 'pix-copy-prompt-btn',
							'data-copy-text': gm.negative_prompt,
							text: 'Copy'
						})
					]),
					el('pre', { className: 'pix-review-ai-pre', text: gm.negative_prompt })
				]));
			}
			if (Array.isArray(gm.param_chips) && gm.param_chips.length) {
				bodyChildren.push(el('div', { className: 'pix-review-param-row' }, gm.param_chips.map(function (c) {
					return el('span', { className: 'pix-review-param-chip' }, [
						el('strong', { text: c.label + ': ' }),
						document.createTextNode(c.value)
					]);
				})));
			} else if (gm.params) {
				bodyChildren.push(el('div', { className: 'pix-review-param-row' }, [
					el('span', { className: 'pix-review-param-chip', text: gm.params })
				]));
			}

			return el('details', { className: 'pix-review-ai-card', open: true }, [
				el('summary', null, [
					el('span', { text: 'AI Generation Details' }),
					el('span', { className: 'pix-review-ai-badges' }, badges)
				]),
				el('div', { className: 'pix-review-ai-body' }, bodyChildren)
			]);
		}

		function renderWizard() {
			ensureDraft(false);
			var item = state.items[state.activeIndex];
			if (!item || !state.draft) {
				return renderEmpty();
			}

			var total = state.items.length;
			var pct = Math.round(((state.activeIndex + 1) / total) * 100);

			// Build primary action buttons before progress & sidebar so markDirty() can update saveBtn in place.
			var saveBtn = el('button', {
				type: 'button',
				className: 'pix-review-btn pix-review-btn-save pix-review-btn-sm' + (state.dirty ? ' is-dirty' : ''),
				disabled: !state.dirty || state.busy,
				text: state.dirty ? 'Save Changes' : 'Saved',
				onClick: function () { handleSaveDraft(); }
			});

			var canUseAi = cfg.canUseAi !== false;
			var activeLabel = getActiveProviderLabel();
			var aiBtn = canUseAi ? el('button', {
				type: 'button',
				className: 'pix-review-btn pix-review-btn-gemini pix-review-btn-sm',
				disabled: state.busy || !cfg.aiAvailable,
				title: cfg.aiAvailable
					? ('Send image and metadata to ' + activeLabel + ' to reclassify')
					: 'Install and configure an AI provider in Settings → Connectors to enable',
				text: state.aiProgress ? 'Classifying…' : '✨ Send to AI Agent',
				onClick: function () {
					requestAiReclassify([item]);
				}
			}) : null;

			var approveBtn = el('button', {
				type: 'button',
				className: 'pix-review-btn pix-review-btn-approve pix-review-btn-sm',
				disabled: state.busy,
				text: state.busy ? 'Working…' : '✓ Approve & Publish',
				onClick: function () {
					handleApprove([item.id], state.dirty ? draftToEditsPayload() : null);
				}
			});

			function markDirty() {
				if (!state.dirty) {
					state.dirty = true;
					saveBtn.disabled = false;
					saveBtn.classList.add('is-dirty');
					saveBtn.textContent = 'Save Changes';
				}
			}

			var progress = el('div', { className: 'pix-review-progress' }, [
				el('div', { className: 'pix-review-progress-left' }, [
					el('span', { className: 'pix-review-progress-label', text: 'Item ' + (state.activeIndex + 1) + ' of ' + total }),
					el('div', { className: 'pix-review-progress-track' }, [
						el('div', { className: 'pix-review-progress-fill', style: 'width:' + pct + '%' })
					]),
					el('div', { className: 'pix-review-progress-nav' }, [
						el('button', {
							type: 'button',
							className: 'pix-review-btn pix-review-btn-sm',
							disabled: total <= 1 || state.busy,
							text: '← Prev',
							onClick: function () { navigateWizard(-1); }
						}),
						el('button', {
							type: 'button',
							className: 'pix-review-btn pix-review-btn-sm',
							disabled: total <= 1 || state.busy,
							text: 'Next →',
							onClick: function () { navigateWizard(1); }
						})
					])
				]),
				el('div', { className: 'pix-review-progress-actions' }, [
					item.edit_url ? el('a', {
						className: 'pix-review-btn pix-review-btn-sm',
						href: item.edit_url,
						target: '_blank',
						rel: 'noopener noreferrer',
						text: 'WP Editor ↗'
					}) : null,
					el('button', {
						type: 'button',
						className: 'pix-review-btn pix-review-btn-sm pix-review-btn-danger',
						disabled: state.busy,
						text: 'Trash',
						onClick: function () { handleTrash([item.id]); }
					}),
					saveBtn,
					aiBtn,
					approveBtn
				])
			]);

			// Build image gallery list (featured + any extra images in post_content).
			var allImages = [];
			if (item.stage_url || item.full_url) {
				allImages.push({
					thumb: item.thumb_url || item.stage_url || item.full_url,
					stage: item.stage_url || item.full_url,
					full: item.full_url || item.stage_url,
					alt: item.title || ''
				});
			}
			if (Array.isArray(item.extra_images)) {
				item.extra_images.forEach(function (ex) {
					if (ex && ex.url) {
						allImages.push({ thumb: ex.url, stage: ex.url, full: ex.url, alt: ex.alt || item.title || '' });
					}
				});
			}
			if (state.activeImageIndex >= allImages.length) {
				state.activeImageIndex = 0;
			}
			var currentImg = allImages[state.activeImageIndex] || null;
			var blurred = isItemBlurred(item);

			var canvasContent;
			if (currentImg) {
				canvasContent = el('div', { className: 'pix-review-stage-img-wrap' + (blurred ? ' is-blurred' : '') }, [
					el('img', {
						className: 'pix-review-stage-img',
						src: currentImg.stage,
						alt: currentImg.alt,
						onClick: function () {
							if (blurred) {
								return;
							}
							openGalleryLightbox(item, state.activeImageIndex);
						}
					}),
					blurred ? el('button', {
						type: 'button',
						className: 'pix-review-blur-btn',
						onClick: function () {
							state.revealedIds[item.id] = true;
							render();
						}
					}, [
						el('span', { className: 'pix-blur-pill', text: ((item.rating && item.rating.label) || 'MA').toUpperCase() + ' · EXPLICIT' }),
						el('span', { className: 'pix-blur-cta', text: 'Click to reveal' })
					]) : null
				]);
			} else {
				canvasContent = el('div', { className: 'pix-review-no-thumb', text: 'No featured image attached to this post.' });
			}

			var thumbsRow = allImages.length > 1
				? el('div', { className: 'pix-review-thumbs' }, allImages.map(function (img, idx) {
					return el('button', {
						type: 'button',
						className: 'pix-review-thumb-btn' + (idx === state.activeImageIndex ? ' is-active' : ''),
						'aria-label': 'View image ' + (idx + 1),
						onClick: function () {
							state.activeImageIndex = idx;
							render();
						}
					}, [el('img', { src: img.thumb, alt: '' })]);
				}))
				: null;

			var aiCard = renderAiMetaCard(item);
			var stageBodyChildren = [];
			if (item.caption) {
				stageBodyChildren.push(el('p', { className: 'pix-review-caption', text: item.caption }));
			}
			if (aiCard) {
				stageBodyChildren.push(aiCard);
			}

			var stageCard = el('div', { className: 'pix-review-stage-card' }, [
				el('div', { className: 'pix-review-canvas' }, [canvasContent]),
				thumbsRow,
				stageBodyChildren.length ? el('div', { className: 'pix-review-stage-body' }, stageBodyChildren) : null
			]);

			// Sidebar Quick Edit Form
			var titleInput = el('input', {
				type: 'text',
				className: 'pix-review-input',
				value: state.draft.title,
				onInput: function (e) {
					state.draft.title = e.target.value;
					markDirty();
				}
			});

			var ratingGroup = el('div', { className: 'pix-review-pill-group' }, (state.taxonomies.ratings || []).map(function (r) {
				var selected = state.draft.age_rating === r.slug;
				return el('button', {
					type: 'button',
					className: 'pix-review-choice-pill pix-rating-' + r.slug + (selected ? ' is-selected' : ''),
					'aria-pressed': selected ? 'true' : 'false',
					text: r.label,
					onClick: function () {
						state.draft.age_rating = r.slug;
						state.dirty = true;
						render();
					}
				});
			}));

			var originChoices = [{ slug: '', label: 'None' }].concat(state.taxonomies.origins || []);
			var originGroup = el('div', { className: 'pix-review-pill-group' }, originChoices.map(function (o) {
				var selected = state.draft.ai_origin === o.slug;
				return el('button', {
					type: 'button',
					className: 'pix-review-choice-pill' + (o.slug ? ' pix-origin-' + o.slug : '') + (selected ? ' is-selected' : ''),
					'aria-pressed': selected ? 'true' : 'false',
					text: o.slug ? (o.name || o.label) : 'None',
					onClick: function () {
						state.draft.ai_origin = o.slug;
						state.dirty = true;
						render();
					}
				});
			}));

			var catChoices = (state.taxonomies.categories || []).length
				? el('div', { className: 'pix-review-pill-group' }, state.taxonomies.categories.map(function (c) {
					var cid = Number(c.id);
					var selected = state.draft.categories.indexOf(cid) !== -1;
					return el('button', {
						type: 'button',
						className: 'pix-review-choice-pill' + (selected ? ' is-selected' : ''),
						'aria-pressed': selected ? 'true' : 'false',
						text: c.name,
						onClick: function () {
							var idx = state.draft.categories.indexOf(cid);
							if (idx === -1) {
								state.draft.categories.push(cid);
							} else {
								state.draft.categories.splice(idx, 1);
							}
							state.dirty = true;
							render();
						}
					});
				}))
				: el('span', { className: 'pix-review-meta-date', text: 'No categories configured.' });

			var tagPreview = el('div', { className: 'pix-review-tag-preview' });
			function updateTagPreview() {
				while (tagPreview.firstChild) {
					tagPreview.removeChild(tagPreview.firstChild);
				}
				parseTagsInput(state.draft.tagsText).slice(0, 20).forEach(function (t) {
					tagPreview.appendChild(el('span', { className: 'pix-review-tag-chip', text: '#' + t }));
				});
			}
			updateTagPreview();

			var tagsInput = el('textarea', {
				className: 'pix-review-textarea',
				rows: 2,
				placeholder: 'portrait, anime, glowing-eyes',
				onInput: function (e) {
					state.draft.tagsText = e.target.value;
					updateTagPreview();
					markDirty();
				}
			});
			tagsInput.value = state.draft.tagsText;

			var datalistId = 'pix-review-series-list';
			var seriesDatalist = el('datalist', { id: datalistId }, (state.taxonomies.series || []).map(function (s) {
				return el('option', { value: s.name });
			}));
			var seriesInput = el('input', {
				type: 'text',
				className: 'pix-review-input',
				list: datalistId,
				'data-pix-autocomplete': 'pix_series',
				autocomplete: 'off',
				value: state.draft.seriesText,
				placeholder: 'Optional series name',
				onInput: function (e) {
					state.draft.seriesText = e.target.value;
					markDirty();
				}
			});
			window.setTimeout(function () {
				window.dispatchEvent(new CustomEvent('pix:init-autocomplete', { detail: { root: document } }));
			}, 0);

			var dimsPill = item.dimensions
				? el('span', { className: 'pix-review-dims-pill' }, [
					el('span', { text: item.dimensions.width + ' × ' + item.dimensions.height }),
					item.full_url ? document.createTextNode(' · ') : null,
					item.full_url ? el('a', { href: item.full_url, target: '_blank', rel: 'noopener noreferrer', text: 'Full Res ↗' }) : null
				])
				: (item.full_url ? el('span', { className: 'pix-review-dims-pill' }, [
					el('a', { href: item.full_url, target: '_blank', rel: 'noopener noreferrer', text: 'Full Res ↗' })
				]) : null);

			var sidebar = el('aside', { className: 'pix-review-sidebar' }, [
				el('div', { className: 'pix-review-meta-row' }, [
					el('div', { className: 'pix-review-meta-user' }, [
						item.author_avatar ? el('img', { className: 'pix-review-avatar', src: item.author_avatar, alt: '' }) : null,
						el('div', null, [
							el('div', { className: 'pix-review-meta-author', text: item.author_name || 'Unknown' }),
							el('div', { className: 'pix-review-meta-date', text: item.date_formatted || '' })
						])
					]),
					dimsPill
				]),
				el('div', { className: 'pix-review-field' }, [
					el('label', { className: 'pix-review-label', text: 'Title' }),
					titleInput
				]),
				el('div', { className: 'pix-review-field' }, [
					el('span', { className: 'pix-review-label', text: 'Age Rating' }),
					ratingGroup
				]),
				el('div', { className: 'pix-review-field' }, [
					el('span', { className: 'pix-review-label', text: 'AI Origin' }),
					originGroup
				]),
				el('div', { className: 'pix-review-field' }, [
					el('span', { className: 'pix-review-label', text: 'Categories' }),
					catChoices
				]),
				el('div', { className: 'pix-review-field' }, [
					el('label', { className: 'pix-review-label', text: 'Tags (comma-separated)' }),
					tagsInput,
					tagPreview
				]),
				el('div', { className: 'pix-review-field' }, [
					el('label', { className: 'pix-review-label', text: 'Series' }),
					seriesInput,
					seriesDatalist
				]),
				item.gen_meta ? el('label', { className: 'pix-review-checkbox-row' }, [
					el('input', {
						type: 'checkbox',
						checked: state.draft.show_prompt,
						onChange: function (e) {
							state.draft.show_prompt = Boolean(e.target.checked);
							markDirty();
						}
					}),
					el('span', { text: 'Show AI Generation Details publicly' })
				]) : null,
				el('div', { className: 'pix-review-kbd', text: 'A approve · ←/→ prev/next · Click image to zoom' })
			]);

			return el('div', { className: 'pix-review-wizard-shell' }, [
				progress,
				el('div', { className: 'pix-review-wizard' }, [
					el('div', { className: 'pix-review-stage-col' }, [stageCard]),
					sidebar
				])
			]);
		}

		function renderBulkEditorPanel(selectedList) {
			var b = state.bulkDraft;
			var count = selectedList.length;

			var applyBtn = el('button', {
				type: 'button',
				className: 'pix-review-btn pix-review-btn-save pix-review-btn-sm' + (hasBulkDraftChanges() ? ' is-dirty' : ''),
				disabled: state.busy || !hasBulkDraftChanges(),
				text: 'Apply Changes (' + count + ')',
				onClick: function () { handleBulkUpdate(selectedList, false); }
			});

			var applyApproveBtn = el('button', {
				type: 'button',
				className: 'pix-review-btn pix-review-btn-approve pix-review-btn-sm',
				disabled: state.busy || !hasBulkDraftChanges(),
				text: '✓ Apply & Approve (' + count + ')',
				onClick: function () { handleBulkUpdate(selectedList, true); }
			});

			function syncApplyButtons() {
				var ready = !state.busy && hasBulkDraftChanges();
				applyBtn.disabled = !ready;
				applyApproveBtn.disabled = !ready;
				if (hasBulkDraftChanges()) {
					applyBtn.classList.add('is-dirty');
				} else {
					applyBtn.classList.remove('is-dirty');
				}
			}

			var ratingPills = el('div', { className: 'pix-review-pill-group' },
				[{ slug: '', label: 'Keep' }].concat(state.taxonomies.ratings || []).map(function (r) {
					var selected = b.rating === r.slug;
					return el('button', {
						type: 'button',
						className: 'pix-review-choice-pill' + (r.slug ? ' pix-rating-' + r.slug : '') + (selected ? ' is-selected' : ''),
						'aria-pressed': selected ? 'true' : 'false',
						text: r.label,
						onClick: function () {
							b.rating = r.slug;
							render();
						}
					});
				})
			);

			var originPills = el('div', { className: 'pix-review-pill-group' },
				[{ slug: '', label: 'Keep' }, { slug: '__clear__', label: 'Clear' }].concat(state.taxonomies.origins || []).map(function (o) {
					var selected = b.origin === o.slug;
					var clsSlug = (o.slug && o.slug !== '__clear__') ? ' pix-origin-' + o.slug : '';
					return el('button', {
						type: 'button',
						className: 'pix-review-choice-pill' + clsSlug + (selected ? ' is-selected' : ''),
						'aria-pressed': selected ? 'true' : 'false',
						text: o.name || o.label,
						onClick: function () {
							b.origin = o.slug;
							render();
						}
					});
				})
			);

			var catModeSelect = el('select', {
				className: 'pix-review-select',
				'aria-label': 'Categories bulk edit mode',
				onChange: function (e) {
					b.categories_mode = e.target.value;
					if (b.categories_mode === 'keep') {
						b.categories = [];
					}
					render();
				}
			}, [
				el('option', { value: 'keep', text: 'Keep existing', selected: b.categories_mode === 'keep' }),
				el('option', { value: 'add', text: 'Add to existing', selected: b.categories_mode === 'add' }),
				el('option', { value: 'replace', text: 'Replace existing', selected: b.categories_mode === 'replace' })
			]);

			var catPills = (b.categories_mode !== 'keep' && (state.taxonomies.categories || []).length)
				? el('div', { className: 'pix-review-pill-group' }, state.taxonomies.categories.map(function (c) {
					var cid = Number(c.id);
					var selected = b.categories.indexOf(cid) !== -1;
					return el('button', {
						type: 'button',
						className: 'pix-review-choice-pill' + (selected ? ' is-selected' : ''),
						'aria-pressed': selected ? 'true' : 'false',
						text: c.name,
						onClick: function () {
							var idx = b.categories.indexOf(cid);
							if (idx === -1) {
								b.categories.push(cid);
							} else {
								b.categories.splice(idx, 1);
							}
							render();
						}
					});
				}))
				: null;

			var tagsAddInput = el('input', {
				type: 'text',
				className: 'pix-review-input',
				'data-pix-autocomplete': 'post_tag',
				autocomplete: 'off',
				placeholder: 'e.g. sunset, mountain',
				value: b.tags_add,
				onInput: function (e) {
					b.tags_add = e.target.value;
					syncApplyButtons();
				}
			});

			var tagsRemoveInput = el('input', {
				type: 'text',
				className: 'pix-review-input',
				'data-pix-autocomplete': 'post_tag',
				autocomplete: 'off',
				placeholder: 'e.g. solo, wrong-tag',
				value: b.tags_remove,
				onInput: function (e) {
					b.tags_remove = e.target.value;
					syncApplyButtons();
				}
			});

			var seriesModeSelect = el('select', {
				className: 'pix-review-select',
				'aria-label': 'Series bulk edit mode',
				onChange: function (e) {
					b.series_mode = e.target.value;
					if (b.series_mode !== 'set') {
						b.series = '';
					}
					render();
				}
			}, [
				el('option', { value: 'keep', text: 'Keep existing', selected: b.series_mode === 'keep' }),
				el('option', { value: 'set', text: 'Set series', selected: b.series_mode === 'set' }),
				el('option', { value: 'clear', text: 'Clear series', selected: b.series_mode === 'clear' })
			]);

			var seriesInput = b.series_mode === 'set'
				? el('input', {
					type: 'text',
					className: 'pix-review-input',
					'data-pix-autocomplete': 'pix_series',
					autocomplete: 'off',
					placeholder: 'Series name(s), comma-separated',
					value: b.series,
					onInput: function (e) {
						b.series = e.target.value;
						syncApplyButtons();
					}
				})
				: null;

			var promptPills = el('div', { className: 'pix-review-pill-group' }, [
				{ v: 'keep', l: 'Keep' },
				{ v: 'show', l: 'Show Publicly' },
				{ v: 'hide', l: 'Hide Publicly' }
			].map(function (opt) {
				var selected = b.show_prompt === opt.v;
				return el('button', {
					type: 'button',
					className: 'pix-review-choice-pill' + (selected ? ' is-selected' : ''),
					'aria-pressed': selected ? 'true' : 'false',
					text: opt.l,
					onClick: function () {
						b.show_prompt = opt.v;
						render();
					}
				});
			}));

			window.setTimeout(function () {
				window.dispatchEvent(new CustomEvent('pix:init-autocomplete', { detail: { root: document } }));
			}, 0);

			return el('div', { className: 'pix-review-bulk-editor', role: 'region', 'aria-label': 'Bulk edit pending artworks' }, [
				el('div', { className: 'pix-review-bulk-editor-head' }, [
					el('div', null, [
						el('h3', { text: 'Bulk Edit ' + count + ' Selected Pending Artwork' + (count === 1 ? '' : 's') }),
						el('p', { text: 'Only fields you change will be updated. Selected posts stay pending unless you click Apply & Approve.' })
					]),
					el('div', { className: 'pix-review-bulk-right' }, [
						el('button', {
							type: 'button',
							className: 'pix-review-btn pix-review-btn-sm',
							disabled: state.busy || !hasBulkDraftChanges(),
							text: 'Reset',
							onClick: function () {
								state.bulkDraft = defaultBulkDraft();
								render();
							}
						}),
						el('button', {
							type: 'button',
							className: 'pix-review-btn pix-review-btn-sm',
							text: 'Close',
							onClick: function () {
								state.bulkEditOpen = false;
								render();
							}
						})
					])
				]),
				el('div', { className: 'pix-review-bulk-grid' }, [
					el('div', { className: 'pix-review-bulk-field' }, [
						el('span', { className: 'pix-review-label', text: 'Age Rating' }),
						ratingPills
					]),
					el('div', { className: 'pix-review-bulk-field' }, [
						el('span', { className: 'pix-review-label', text: 'AI Origin' }),
						originPills
					]),
					el('div', { className: 'pix-review-bulk-field' }, [
						el('span', { className: 'pix-review-label', text: 'Categories' }),
						catModeSelect,
						catPills
					]),
					el('div', { className: 'pix-review-bulk-field' }, [
						el('span', { className: 'pix-review-label', text: 'AI Prompt Visibility' }),
						promptPills
					]),
					el('div', { className: 'pix-review-bulk-field' }, [
						el('label', { className: 'pix-review-label', text: 'Add Tags (comma-separated)' }),
						tagsAddInput
					]),
					el('div', { className: 'pix-review-bulk-field' }, [
						el('label', { className: 'pix-review-label', text: 'Remove Tags (comma-separated)' }),
						tagsRemoveInput
					]),
					el('div', { className: 'pix-review-bulk-field pix-review-bulk-span' }, [
						el('span', { className: 'pix-review-label', text: 'Series' }),
						el('div', { className: 'pix-review-bulk-inline' }, [seriesModeSelect, seriesInput])
					])
				]),
				el('div', { className: 'pix-review-bulk-footer' }, [
					el('span', { className: 'pix-review-meta-date', text: 'Tip: Shift+Click checkboxes to select a range of artworks.' }),
					el('div', { className: 'pix-review-bulk-right' }, [applyBtn, applyApproveBtn])
				])
			]);
		}

		function renderBulkGrid() {
			if (!state.items.length) {
				return renderEmpty();
			}

			var selectedItems = state.items.filter(function (it) { return Boolean(state.selectedIds[it.id]); });
			var selectedList = selectedItems.map(function (it) { return it.id; });
			var allSelected = selectedList.length === state.items.length && state.items.length > 0;

			var bulkBar = el('div', { className: 'pix-review-bulk-bar' }, [
				el('div', { className: 'pix-review-bulk-left' }, [
					el('label', { className: 'pix-review-toggle-label' }, [
						el('input', {
							type: 'checkbox',
							checked: allSelected,
							onChange: function (e) {
								state.selectedIds = {};
								if (e.target.checked) {
									state.items.forEach(function (it) { state.selectedIds[it.id] = true; });
								}
								render();
							}
						}),
						el('span', { text: 'Select All (' + state.items.length + ')' })
					]),
					el('span', {
						className: 'pix-review-progress-label',
						text: selectedList.length ? selectedList.length + ' selected' : 'None selected'
					})
				]),
				el('div', { className: 'pix-review-bulk-right' }, [
					el('button', {
						type: 'button',
						className: 'pix-review-btn pix-review-btn-sm' + (state.bulkEditOpen ? ' is-active' : ''),
						disabled: !selectedList.length || state.busy,
						'aria-pressed': state.bulkEditOpen ? 'true' : 'false',
						text: '✎ Bulk Edit (' + selectedList.length + ')',
						onClick: function () {
							state.bulkEditOpen = !state.bulkEditOpen;
							render();
						}
					}),
					cfg.canUseAi !== false ? el('button', {
						type: 'button',
						className: 'pix-review-btn pix-review-btn-gemini pix-review-btn-sm',
						disabled: !selectedList.length || state.busy || !cfg.aiAvailable,
						title: cfg.aiAvailable
							? ('Send selected artwork(s) to ' + getActiveProviderLabel() + ' to reclassify')
							: 'Install and configure an AI provider in Settings → Connectors to enable',
						text: '✨ Send to AI Agent (' + selectedList.length + ')',
						onClick: function () { requestAiReclassify(selectedItems); }
					}) : null,
					el('button', {
						type: 'button',
						className: 'pix-review-btn pix-review-btn-approve pix-review-btn-sm',
						disabled: !selectedList.length || state.busy,
						text: '✓ Approve & Publish (' + selectedList.length + ')',
						onClick: function () { handleApprove(selectedList, null); }
					}),
					el('button', {
						type: 'button',
						className: 'pix-review-btn pix-review-btn-danger pix-review-btn-sm',
						disabled: !selectedList.length || state.busy,
						text: 'Trash (' + selectedList.length + ')',
						onClick: function () { handleTrash(selectedList); }
					})
				])
			]);

			var grid = el('div', { className: 'pix-review-grid' }, state.items.map(function (item, idx) {
				var isSel = Boolean(state.selectedIds[item.id]);
				var blurred = isItemBlurred(item);
				var ratingSlug = (item.rating && item.rating.slug) || 'g';
				var ratingLabel = (item.rating && item.rating.label) || 'G';
				var originSlug = item.origin && item.origin.slug;
				var originLabel = item.origin && item.origin.label;

				var aiPills = [];
				if (item.gen_meta && item.gen_meta.generator) {
					aiPills.push(el('span', { className: 'pix-gen-badge', text: item.gen_meta.generator }));
				}
				if (item.gen_meta && item.gen_meta.model) {
					aiPills.push(el('span', { className: 'pix-gen-badge is-model', text: item.gen_meta.model }));
				}

				var tagList = Array.isArray(item.tags) ? item.tags : [];
				var tagPreview = el('div', { className: 'pix-review-tag-preview' }, tagList.slice(0, 4).map(function (t) {
					return el('span', { className: 'pix-review-tag-chip', text: '#' + t });
				}).concat(tagList.length > 4 ? [el('span', { className: 'pix-review-tag-chip', text: '+' + (tagList.length - 4) })] : []));

				var promptPreview = (item.gen_meta && item.gen_meta.prompt)
					? el('div', { className: 'pix-review-card-prompt', title: item.gen_meta.prompt }, [
						el('span', { className: 'pix-review-card-prompt-lbl', text: 'Prompt: ' }),
						document.createTextNode(item.gen_meta.prompt)
					])
					: null;

				return el('article', { className: 'pix-review-card' + (isSel ? ' is-selected' : '') }, [
					el('div', { className: 'pix-review-card-media' + (blurred ? ' is-blurred' : '') }, [
						el('input', {
							type: 'checkbox',
							className: 'pix-review-card-check',
							'aria-label': 'Select ' + (item.title || 'artwork'),
							checked: isSel,
							onClick: function (e) {
								var checked = Boolean(e.target.checked);
								if (e.shiftKey && state.lastSelectedIndex >= 0 && state.lastSelectedIndex < state.items.length) {
									var start = Math.min(state.lastSelectedIndex, idx);
									var end = Math.max(state.lastSelectedIndex, idx);
									for (var k = start; k <= end; k++) {
										var rangeId = state.items[k].id;
										if (checked) {
											state.selectedIds[rangeId] = true;
										} else {
											delete state.selectedIds[rangeId];
										}
									}
								} else if (checked) {
									state.selectedIds[item.id] = true;
								} else {
									delete state.selectedIds[item.id];
								}
								state.lastSelectedIndex = idx;
								render();
							}
						}),
						el('div', { className: 'pix-review-card-badges' }, [
							el('span', { className: 'pix-badge pix-badge-rating pix-rating-' + ratingSlug, text: ratingLabel }),
							originSlug ? el('span', { className: 'pix-badge pix-badge-origin pix-origin-' + originSlug, text: originLabel }) : null
						]),
						item.thumb_url ? el('img', {
							src: item.thumb_url,
							alt: item.title || '',
							loading: 'lazy',
							onClick: function () {
								if (blurred) {
									state.revealedIds[item.id] = true;
									render();
								} else {
									openGalleryLightbox(item, 0);
								}
							}
						}) : null
					]),
					el('div', { className: 'pix-review-card-body' }, [
						el('h3', { className: 'pix-review-card-title', title: item.title || '', text: item.title || '(Untitled)' }),
						el('div', { className: 'pix-review-card-meta', text: (item.author_name || '') + (item.date_formatted ? ' · ' + item.date_formatted : '') }),
						aiPills.length ? el('div', { className: 'pix-review-card-ai' }, aiPills) : null,
						promptPreview,
						tagPreview
					]),
					el('div', { className: 'pix-review-card-actions' }, [
						el('button', {
							type: 'button',
							className: 'pix-review-btn pix-review-btn-sm',
							text: 'Review',
							onClick: function () {
								state.activeIndex = idx;
								state.mode = 'wizard';
								ensureDraft(true);
								render();
							}
						}),
						cfg.canUseAi !== false ? el('button', {
							type: 'button',
							className: 'pix-review-btn pix-review-btn-gemini pix-review-btn-sm',
							disabled: state.busy || !cfg.aiAvailable,
							title: cfg.aiAvailable
								? ('Reclassify with ' + getActiveProviderLabel())
								: 'Configure an AI provider in Settings → Connectors to enable',
							text: '✨ AI Agent',
							onClick: function () { requestAiReclassify([item]); }
						}) : null,
						el('button', {
							type: 'button',
							className: 'pix-review-btn pix-review-btn-approve pix-review-btn-sm',
							disabled: state.busy,
							text: 'Approve',
							onClick: function () { handleApprove([item.id], null); }
						})
					])
				]);
			}));

			var bulkEditor = (state.bulkEditOpen && selectedList.length > 0)
				? renderBulkEditorPanel(selectedList)
				: null;

			return el('div', { style: 'display:flex;flex-direction:column;gap:14px;' }, [bulkBar, bulkEditor, grid]);
		}

		function renderAiBanner() {
			if (!state.aiProgress) {
				return null;
			}
			var p = state.aiProgress;
			var pct = Math.round((p.current / Math.max(1, p.total)) * 100);
			return el('div', { className: 'pix-review-gemini-banner', role: 'status' }, [
				el('span', {
					className: 'pix-review-gemini-banner-text',
					text: '✨ Sending to ' + (p.providerLabel || getActiveProviderLabel()) + ' (' + p.current + ' of ' + p.total + '): ' + p.label + '…'
				}),
				el('div', { className: 'pix-review-progress-track' }, [
					el('div', { className: 'pix-review-progress-fill is-gemini', style: 'width:' + pct + '%' })
				])
			]);
		}

		function renderExplicitModal() {
			if (!state.explicitModal) {
				return null;
			}
			var modal = state.explicitModal;
			var flaggedCount = modal.explicitItems.length;
			var totalCount = modal.targetItems.length;
			var safeCount = modal.safeItems.length;
			var providerLabel = getActiveProviderLabel();
			var thresholdMeta = getRatingMetaBySlug(cfg.aiWarnMinRating || 'ma');
			var badgeText = (thresholdMeta.label || 'MA').toUpperCase() + '+';

			var heading = flaggedCount === 1
				? ('Send sensitive artwork to ' + providerLabel + '?')
				: ('Send ' + flaggedCount + ' sensitive artworks to ' + providerLabel + '?');

			var description = totalCount === 1
				? ('This artwork is rated at or above your warning threshold (' + (thresholdMeta.label || 'MA') + '). Sending it to ' + providerLabel + ' may trigger safety blocks or violate provider content policies.')
				: (flaggedCount + ' of the ' + totalCount + ' selected artworks are rated at or above your warning threshold (' + (thresholdMeta.label || 'MA') + '). Sending them to ' + providerLabel + ' may trigger safety blocks or violate provider content policies.');

			var listNodes = modal.explicitItems.slice(0, 5).map(function (it) {
				var slug = getItemEffectiveRatingSlug(it);
				var meta = getRatingMetaBySlug(slug);
				return el('li', { text: (it.title || ('Post #' + it.id)) + ' (' + (meta.label || slug.toUpperCase()) + ')' });
			});
			if (flaggedCount > 5) {
				listNodes.push(el('li', { className: 'is-more', text: '…and ' + (flaggedCount - 5) + ' more' }));
			}

			var closeModal = function () {
				state.explicitModal = null;
				render();
			};

			return el('div', {
				className: 'pix-review-modal-backdrop',
				role: 'dialog',
				'aria-modal': 'true',
				'aria-labelledby': 'pix-explicit-modal-title',
				onClick: function (e) {
					if (e.target === e.currentTarget) {
						closeModal();
					}
				}
			}, [
				el('div', { className: 'pix-review-modal' }, [
					el('span', { className: 'pix-blur-pill', text: badgeText }),
					el('h2', { id: 'pix-explicit-modal-title', text: heading }),
					el('p', { text: description }),
					el('ul', { className: 'pix-review-modal-list' }, listNodes),
					el('div', { className: 'pix-review-modal-actions' }, [
						el('button', {
							type: 'button',
							className: 'pix-review-btn pix-review-btn-sm',
							text: 'Cancel',
							onClick: closeModal
						}),
						safeCount > 0 ? el('button', {
							type: 'button',
							className: 'pix-review-btn pix-review-btn-gemini pix-review-btn-sm',
							text: 'Skip Flagged & Send Others (' + safeCount + ')',
							onClick: function () { runAiReclassify(modal.safeItems, false); }
						}) : null,
						el('button', {
							type: 'button',
							className: 'pix-review-btn pix-review-btn-danger pix-review-btn-sm',
							text: safeCount > 0
								? 'Send All (' + totalCount + ')'
								: 'Send to AI Agent Anyway',
							onClick: function () { runAiReclassify(modal.targetItems, true); }
						})
					])
				])
			]);
		}

		function render() {
			while (root.firstChild) {
				root.removeChild(root.firstChild);
			}
			root.appendChild(renderToolbar());
			var banner = renderAiBanner();
			if (banner) {
				root.appendChild(banner);
			}
			if (state.loading) {
				root.appendChild(el('div', { className: 'pix-review-loading', text: 'Loading review queue…' }));
			} else {
				root.appendChild(state.mode === 'grid' ? renderBulkGrid() : renderWizard());
			}
			var modal = renderExplicitModal();
			if (modal) {
				root.appendChild(modal);
			}
		}

		document.addEventListener('keydown', function (event) {
			if (state.explicitModal) {
				if (event.key === 'Escape') {
					event.preventDefault();
					state.explicitModal = null;
					render();
				}
				return;
			}
			if (state.mode !== 'wizard' || !state.items.length || state.busy) {
				return;
			}
			if (event.metaKey || event.ctrlKey || event.altKey) {
				return;
			}
			var target = event.target;
			if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT' || target.isContentEditable)) {
				return;
			}
			var lb = document.getElementById('pix-lightbox');
			if (lb && !lb.hidden) {
				return;
			}
			if (event.key === 'a' || event.key === 'A') {
				var item = state.items[state.activeIndex];
				if (item) {
					event.preventDefault();
					handleApprove([item.id], state.dirty ? draftToEditsPayload() : null);
				}
			} else if (event.key === 'ArrowRight') {
				event.preventDefault();
				navigateWizard(1);
			} else if (event.key === 'ArrowLeft') {
				event.preventDefault();
				navigateWizard(-1);
			}
		});

		ensureDraft(true);
		render();
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('[data-pix-review-app]').forEach(initReviewApp);
	});
})();
