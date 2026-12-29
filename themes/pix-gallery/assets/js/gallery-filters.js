/* Pix Gallery dynamic zero-reload multi-select filtering, live search, pagination, and history sync */
(function () {
	'use strict';

	var CACHE_LIMIT = 25;
	var SESSION_CACHE_LIMIT = 20;
	var STORAGE_KEY = 'pix_gallery_filter_cache_v1';
	var FILTERS_PANEL_STORAGE_KEY = 'pix_gallery_filters_panel_open';
	var PREFETCH_DELAY_MS = 90;
	var SEARCH_DEBOUNCE_MS = 300;
	var MULTI_KEYS = ['origin', 'rating', 'category', 'series', 'tag'];

	document.addEventListener('DOMContentLoaded', function () {
		var cfg = window.pixGalleryConfig;
		var app = document.querySelector('[data-pix-gallery-app]');
		if (!cfg || !app || !cfg.restUrl) {
			return;
		}

		var elFilterBar = app.querySelector('[data-pix-filter-bar]');
		var elArchiveHeader = app.querySelector('[data-pix-archive-header]');
		var elResults = app.querySelector('[data-pix-gallery-results]');
		var elResultCount = app.querySelector('[data-pix-result-count]');
		var elActivePills = app.querySelector('[data-pix-active-pills]');
		var elClearBtn = app.querySelector('[data-pix-clear-filters]');
		var elActiveBar = app.querySelector('[data-pix-active-bar]');
		var elFiltersToggle = app.querySelector('[data-pix-filters-toggle]');
		var elFiltersPanel = app.querySelector('[data-pix-filters-panel]');
		var elFilterCount = app.querySelector('[data-pix-filter-count]');
		var elSortSelect = app.querySelector('[data-pix-sort-select]');
		var elSlideshowBtn = app.querySelector('[data-pix-slideshow-trigger]');
		var elSearchForm = document.querySelector('.pix-search-form');
		var elSearchInput = document.getElementById('pix-header-search');

		if (!elFilterBar || !elResults) {
			return;
		}

		// Disable inline onchange submit so JS handles sort without double navigation.
		if (elSortSelect) {
			elSortSelect.removeAttribute('onchange');
		}

		function toList(raw) {
			var arr = Array.isArray(raw) ? raw : (raw ? String(raw).split(',') : []);
			var out = [];
			var seen = Object.create(null);
			arr.forEach(function (item) {
				var val = String(item || '').trim();
				if (!val || seen[val]) {
					return;
				}
				seen[val] = true;
				out.push(val);
			});
			return out;
		}

		function normalizeState(raw) {
			raw = raw || {};
			var sortVal = String(raw.sort || 'newest');
			var validSorts = cfg.sortLabels && typeof cfg.sortLabels === 'object' ? Object.keys(cfg.sortLabels) : ['newest', 'oldest', 'title'];
			if (validSorts.indexOf(sortVal) === -1) {
				sortVal = 'newest';
			}
			return {
				origin: toList(raw.origin),
				rating: toList(raw.rating),
				sort: sortVal,
				category: toList(raw.category),
				tag: toList(raw.tag),
				series: toList(raw.series),
				s: String(raw.s || '').trim(),
				author: Math.max(0, parseInt(raw.author, 10) || 0),
				year: Math.max(0, parseInt(raw.year, 10) || 0),
				monthnum: Math.max(0, parseInt(raw.monthnum, 10) || 0),
				day: Math.max(0, parseInt(raw.day, 10) || 0),
				paged: Math.max(1, parseInt(raw.paged, 10) || 1)
			};
		}

		function cloneState(st) {
			return {
				origin: st.origin.slice(),
				rating: st.rating.slice(),
				sort: st.sort,
				category: st.category.slice(),
				tag: st.tag.slice(),
				series: st.series.slice(),
				s: st.s,
				author: st.author,
				year: st.year,
				monthnum: st.monthnum,
				day: st.day,
				paged: st.paged
			};
		}

		function normalizeLabels(raw) {
			raw = raw || {};
			var out = {
				origin: {},
				rating: {},
				category: {},
				series: {},
				tag: {},
				author: typeof raw.author === 'string' ? raw.author : ''
			};
			MULTI_KEYS.forEach(function (k) {
				if (raw[k] && typeof raw[k] === 'object' && !Array.isArray(raw[k])) {
					Object.keys(raw[k]).forEach(function (slug) {
						out[k][slug] = String(raw[k][slug]);
					});
				}
			});
			return out;
		}

		function cloneLabels(lbl) {
			return normalizeLabels(lbl);
		}

		function stateCacheKey(st) {
			return JSON.stringify([
				st.origin.join(','),
				st.rating.join(','),
				st.sort,
				st.category.join(','),
				st.tag.join(','),
				st.series.join(','),
				st.s,
				st.author,
				st.year,
				st.monthnum,
				st.day,
				st.paged
			]);
		}

		var state = normalizeState(cfg.initialState);
		var labels = normalizeLabels(cfg.labels);
		var totalPosts = Math.max(0, parseInt(cfg.totalPosts, 10) || 0);
		var isRestricted = Boolean(cfg.isRestricted);
		var defaultAiFilter = String(cfg.defaultAiFilter || 'all');
		var cacheEnabled = cfg.cacheEnabled !== false;
		var clientStorageEnabled = cacheEnabled && cfg.clientStorageEnabled !== false;
		var hoverPrefetchEnabled = cacheEnabled && cfg.hoverPrefetchEnabled !== false;
		var parsedLimit = parseInt(cfg.clientCacheLimit, 10);
		var effectiveLimit = isNaN(parsedLimit) ? SESSION_CACHE_LIMIT : Math.max(5, Math.min(50, parsedLimit));
		var memCacheLimit = Math.max(CACHE_LIMIT, effectiveLimit);
		var parsedDelay = parseInt(cfg.prefetchDelayMs, 10);
		var prefetchDelayMs = isNaN(parsedDelay) ? PREFETCH_DELAY_MS : Math.max(40, Math.min(500, parsedDelay));
		var cacheScope = String(cfg.cacheGeneration || '0') + ':' + String(cfg.viewerBucket || 'anon');
		var cache = new Map();
		var activeController = null;
		var prefetchTimer = 0;
		var prefetchInFlight = Object.create(null);
		var searchTimer = 0;

		function restoreSessionCache() {
			if (!clientStorageEnabled) {
				try {
					window.sessionStorage.removeItem(STORAGE_KEY);
				} catch (e) {
					// Ignore storage errors.
				}
				return;
			}
			try {
				var raw = window.sessionStorage.getItem(STORAGE_KEY);
				if (!raw) {
					return;
				}
				var parsed = JSON.parse(raw);
				if (!parsed || parsed.scope !== cacheScope || !Array.isArray(parsed.entries)) {
					window.sessionStorage.removeItem(STORAGE_KEY);
					return;
				}
				parsed.entries.forEach(function (pair) {
					if (Array.isArray(pair) && pair.length === 2 && typeof pair[0] === 'string' && pair[1]) {
						cache.set(pair[0], pair[1]);
					}
				});
			} catch (e) {
				// Ignore malformed or restricted sessionStorage.
			}
		}

		function persistSessionCache() {
			if (!clientStorageEnabled) {
				return;
			}
			try {
				var entries = [];
				cache.forEach(function (value, key) {
					entries.push([key, value]);
				});
				if (entries.length > effectiveLimit) {
					entries = entries.slice(entries.length - effectiveLimit);
				}
				window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
					scope: cacheScope,
					entries: entries
				}));
			} catch (e) {
				// Ignore quota errors in private browsing.
			}
		}

		function seedLabelsFromDom() {
			elFilterBar.querySelectorAll('[data-filter-type][data-filter-value][data-filter-label]').forEach(function (el) {
				var type = el.getAttribute('data-filter-type');
				var val = el.getAttribute('data-filter-value');
				var label = el.getAttribute('data-filter-label');
				if (MULTI_KEYS.indexOf(type) !== -1 && val && val !== 'all' && label && !labels[type][val]) {
					labels[type][val] = label;
				}
			});
		}

		function clearCache() {
			cache.clear();
			try {
				window.sessionStorage.removeItem(STORAGE_KEY);
			} catch (e) {
				// Ignore storage errors.
			}
		}

		function setCache(key, data) {
			if (!cacheEnabled) {
				return;
			}
			if (cache.has(key)) {
				cache.delete(key);
			} else if (cache.size >= memCacheLimit) {
				var firstKey = cache.keys().next().value;
				cache.delete(firstKey);
			}
			cache.set(key, data);
			persistSessionCache();
		}

		function formatCount(n) {
			return n === 1 ? '1 artwork' : String(n) + ' artworks';
		}

		function buildRestUrl(st) {
			var params = new URLSearchParams();
			params.set('paged', String(st.paged || 1));
			MULTI_KEYS.forEach(function (key) {
				if (st[key] && st[key].length) {
					params.set(key, st[key].join(','));
				}
			});
			if (st.sort && st.sort !== 'newest') {
				params.set('sort', st.sort);
			}
			if (st.s) {
				params.set('s', st.s);
			}
			if (st.author > 0) {
				params.set('author', String(st.author));
			}
			if (st.year > 0) {
				params.set('year', String(st.year));
				if (st.monthnum > 0) {
					params.set('monthnum', String(st.monthnum));
					if (st.day > 0) {
						params.set('day', String(st.day));
					}
				}
			}
			var sep = String(cfg.restUrl).indexOf('?') === -1 ? '?' : '&';
			return String(cfg.restUrl) + sep + params.toString().replace(/%2C/gi, ',');
		}

		function buildFallbackUrl(st) {
			var base = String(cfg.homeUrl || '/');
			var params = new URLSearchParams();
			if (st.category.length) {
				params.set('category_name', st.category.join(','));
			}
			if (st.tag.length) {
				params.set('tag', st.tag.join(','));
			}
			if (st.series.length) {
				params.set('pix_series', st.series.join(','));
			}
			if (st.s) {
				params.set('s', st.s);
			}
			if (st.author > 0) {
				params.set('author', String(st.author));
			}
			if (st.year > 0) {
				params.set('year', String(st.year));
				if (st.monthnum > 0) {
					params.set('monthnum', String(st.monthnum));
					if (st.day > 0) {
						params.set('day', String(st.day));
					}
				}
			}
			if (st.origin.length && !(st.origin.length === 1 && st.origin[0] === 'all' && defaultAiFilter === 'all')) {
				params.set('origin', st.origin.join(','));
			}
			if (st.rating.length) {
				params.set('rating', st.rating.join(','));
			}
			if (st.sort && st.sort !== 'newest') {
				params.set('sort', st.sort);
			}
			if (st.paged > 1) {
				params.set('paged', String(st.paged));
			}
			var qs = params.toString().replace(/%2C/gi, ',');
			if (!qs) {
				return base;
			}
			return base + (base.indexOf('?') === -1 ? '?' : '&') + qs;
		}

		function hasActiveFilters(st) {
			var hasOrigin = st.origin.some(function (v) { return v !== 'all'; });
			return Boolean(
				hasOrigin ||
				st.rating.length ||
				st.category.length ||
				st.series.length ||
				st.tag.length ||
				st.s ||
				st.author > 0 ||
				st.year > 0 ||
				(st.sort && st.sort !== 'newest')
			);
		}

		function renderActivePills() {
			if (!elActivePills) {
				return;
			}
			while (elActivePills.firstChild) {
				elActivePills.removeChild(elActivePills.firstChild);
			}

			var pills = [];
			state.origin.forEach(function (slug) {
				if (slug === 'all') {
					return;
				}
				pills.push({ key: 'origin', value: slug, text: labels.origin[slug] || slug });
			});
			state.rating.forEach(function (slug) {
				pills.push({ key: 'rating', value: slug, text: labels.rating[slug] || slug.toUpperCase() });
			});
			state.category.forEach(function (slug) {
				pills.push({ key: 'category', value: slug, text: labels.category[slug] || slug });
			});
			state.series.forEach(function (slug) {
				pills.push({ key: 'series', value: slug, text: labels.series[slug] || slug });
			});
			state.tag.forEach(function (slug) {
				pills.push({ key: 'tag', value: slug, text: '#' + (labels.tag[slug] || slug) });
			});
			if (state.s) {
				pills.push({ key: 's', value: '', text: '"' + state.s + '"' });
			}
			if (state.author > 0) {
				pills.push({ key: 'author', value: '', text: labels.author || ('Author #' + state.author) });
			}
			if (state.year > 0) {
				var dateStr = String(state.year);
				if (state.monthnum > 0) {
					dateStr += '-' + (state.monthnum < 10 ? '0' : '') + String(state.monthnum);
					if (state.day > 0) {
						dateStr += '-' + (state.day < 10 ? '0' : '') + String(state.day);
					}
				}
				pills.push({ key: 'date', value: '', text: dateStr });
			}
			if (state.sort && state.sort !== 'newest') {
				var sortText = (cfg.sortLabels && cfg.sortLabels[state.sort]) || (state.sort === 'oldest' ? 'Oldest' : 'Title A–Z');
				pills.push({ key: 'sort', value: '', text: sortText });
			}

			pills.forEach(function (pill) {
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'pix-active-pill';
				btn.setAttribute('data-pix-remove-filter', pill.key);
				if (pill.value) {
					btn.setAttribute('data-pix-remove-value', pill.value);
				}
				btn.setAttribute('aria-label', 'Remove filter ' + pill.text);

				var span = document.createElement('span');
				span.textContent = pill.text;
				btn.appendChild(span);

				var x = document.createElement('span');
				x.className = 'pix-active-pill-x';
				x.setAttribute('aria-hidden', 'true');
				x.textContent = '×';
				btn.appendChild(x);

				elActivePills.appendChild(btn);
			});

			if (elClearBtn) {
				elClearBtn.hidden = !hasActiveFilters(state);
			}

			var panelCount = state.origin.filter(function (slug) { return slug !== 'all'; }).length
				+ state.rating.length
				+ state.category.length
				+ state.series.length
				+ state.tag.length;
			if (elFilterCount) {
				elFilterCount.textContent = String(panelCount);
				elFilterCount.hidden = panelCount === 0;
			}
			if (elFiltersToggle) {
				elFiltersToggle.classList.toggle('has-active', panelCount > 0);
			}
			if (elActiveBar) {
				elActiveBar.hidden = pills.length === 0;
			}
		}

		function setFiltersPanelOpen(open, persist) {
			if (!elFiltersPanel || !elFiltersToggle) {
				return;
			}
			var isOpen = Boolean(open);
			elFiltersPanel.hidden = !isOpen;
			elFiltersToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
			elFiltersToggle.classList.toggle('is-open', isOpen);
			if (persist) {
				try {
					localStorage.setItem(FILTERS_PANEL_STORAGE_KEY, isOpen ? '1' : '0');
				} catch (e) {
					// Ignore storage errors in private browsing.
				}
			}
		}

		if (elFiltersToggle && elFiltersPanel) {
			try {
				if (localStorage.getItem(FILTERS_PANEL_STORAGE_KEY) === '1') {
					setFiltersPanelOpen(true, false);
				}
			} catch (e) {
				// Ignore storage errors in private browsing.
			}
			elFiltersToggle.addEventListener('click', function () {
				setFiltersPanelOpen(elFiltersPanel.hidden, true);
			});
		}

		function syncFilterBarUI() {
			var originIsAll = state.origin.length === 0 || (state.origin.length === 1 && state.origin[0] === 'all');

			elFilterBar.querySelectorAll('[data-filter-type]').forEach(function (el) {
				var type = el.getAttribute('data-filter-type');
				var val = el.getAttribute('data-filter-value') || '';
				var isActive = false;

				if (type === 'origin' && val === 'all') {
					isActive = originIsAll;
				} else if (val === '') {
					isActive = Array.isArray(state[type]) && state[type].length === 0;
				} else if (Array.isArray(state[type])) {
					isActive = state[type].indexOf(val) !== -1;
				}

				el.classList.toggle('is-active', isActive);
				el.setAttribute('aria-pressed', isActive ? 'true' : 'false');
			});

			if (elSortSelect) {
				elSortSelect.value = state.sort || 'newest';
			}

			if (elSearchInput && document.activeElement !== elSearchInput) {
				elSearchInput.value = state.s || '';
			}

			if (elResultCount) {
				elResultCount.textContent = formatCount(totalPosts);
			}

			if (elSlideshowBtn) {
				elSlideshowBtn.hidden = totalPosts <= 0 || isRestricted;
			}

			renderActivePills();
		}

		function setLoading(loading) {
			elFilterBar.classList.toggle('is-loading', Boolean(loading));
			elResults.classList.toggle('is-loading', Boolean(loading));
		}

		function animateCards() {
			var cards = elResults.querySelectorAll('.pix-card');
			cards.forEach(function (card, idx) {
				card.classList.add('pix-card-enter');
				if (idx < 12) {
					card.style.animationDelay = (idx * 22) + 'ms';
				}
			});
		}

		function scrollToFilterBar() {
			var header = document.querySelector('.pix-header');
			var offset = (header ? header.offsetHeight : 64) + 12;
			var top = elFilterBar.getBoundingClientRect().top + window.scrollY - offset;
			window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
		}

		function mergeServerLabels(serverLabels) {
			var normalized = normalizeLabels(serverLabels);
			MULTI_KEYS.forEach(function (k) {
				Object.keys(normalized[k]).forEach(function (slug) {
					labels[k][slug] = normalized[k][slug];
				});
			});
			if (normalized.author) {
				labels.author = normalized.author;
			}
		}

		// ---- "Load more" / infinite scroll pagination (theme setting) ----
		var paginationMode = String(cfg.paginationMode || 'numbered');
		var totalPages = Math.max(1, parseInt(cfg.totalPages, 10) || 1);
		var loadedPage = state.paged;
		var loadingMore = false;
		var elMore = null;
		var moreObserver = null;

		function teardownLoadMore() {
			if (moreObserver) {
				moreObserver.disconnect();
				moreObserver = null;
			}
			if (elMore && elMore.parentNode) {
				elMore.parentNode.removeChild(elMore);
			}
			elMore = null;
		}

		function loadMore() {
			if (loadingMore || loadedPage >= totalPages || !elMore) {
				return;
			}
			var btn = elMore.querySelector('button');
			loadingMore = true;
			if (btn) {
				btn.disabled = true;
				btn.textContent = 'Loading…';
			}
			var next = cloneState(state);
			next.paged = loadedPage + 1;
			var headers = {};
			if (cfg.nonce) {
				headers['X-WP-Nonce'] = cfg.nonce;
			}
			fetch(buildRestUrl(next), { method: 'GET', credentials: 'same-origin', headers: headers })
				.then(function (resp) {
					if (!resp.ok) {
						throw new Error('HTTP ' + resp.status);
					}
					return resp.json();
				})
				.then(function (data) {
					var tmp = document.createElement('div');
					tmp.innerHTML = typeof data.gridHtml === 'string' ? data.gridHtml : '';
					var newGrid = tmp.querySelector('.pix-grid');
					var grid = elResults.querySelector('.pix-grid');
					if (newGrid && grid) {
						Array.prototype.slice.call(newGrid.children).forEach(function (card, idx) {
							card.classList.add('pix-card-enter');
							card.style.animationDelay = (idx < 12 ? idx * 22 : 0) + 'ms';
							grid.appendChild(card);
						});
						if (window.pixBookmarks && typeof window.pixBookmarks.hydrate === 'function') {
							window.pixBookmarks.hydrate(grid);
						}
						if (window.pixGalleryLayout && typeof window.pixGalleryLayout.refresh === 'function') {
							window.pixGalleryLayout.refresh(grid);
						}
					}
					loadedPage = next.paged;
					totalPages = Math.max(1, parseInt(data.totalPages, 10) || totalPages);
					loadingMore = false;
					if (loadedPage >= totalPages) {
						teardownLoadMore();
					} else if (btn) {
						btn.disabled = false;
						btn.textContent = 'Load more';
						if (moreObserver && elMore) {
							moreObserver.unobserve(elMore);
							moreObserver.observe(elMore);
						}
					}
					window.dispatchEvent(new CustomEvent('pix:gallery-rendered'));
				})
				.catch(function () {
					loadingMore = false;
					if (btn) {
						btn.disabled = false;
						btn.textContent = 'Load more';
					}
				});
		}

		function setupLoadMore() {
			teardownLoadMore();
			if (paginationMode === 'numbered' || isRestricted) {
				return;
			}
			var grid = elResults.querySelector('.pix-grid');
			var nav = elResults.querySelector('.pix-pagination');
			if (!grid || !nav) {
				return;
			}
			nav.style.display = 'none';
			loadedPage = state.paged;
			if (loadedPage >= totalPages) {
				return;
			}
			elMore = document.createElement('div');
			elMore.className = 'pix-load-more';
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'pix-btn pix-btn-secondary pix-load-more-btn';
			btn.textContent = 'Load more';
			btn.addEventListener('click', loadMore);
			elMore.appendChild(btn);
			nav.parentNode.insertBefore(elMore, nav);

			if (paginationMode === 'infinite' && 'IntersectionObserver' in window) {
				moreObserver = new IntersectionObserver(function (entries) {
					if (entries.some(function (e) { return e.isIntersecting; })) {
						loadMore();
					}
				}, { rootMargin: '600px 0px' });
				moreObserver.observe(elMore);
			}
		}

		function applyResponse(data, opts) {
			opts = opts || {};
			if (data.filters) {
				state = normalizeState(data.filters);
			}
			if (data.labels && typeof data.labels === 'object') {
				mergeServerLabels(data.labels);
			}
			totalPosts = Math.max(0, parseInt(data.totalPosts, 10) || 0);
			totalPages = Math.max(1, parseInt(data.totalPages, 10) || 1);
			isRestricted = Boolean(data.isRestricted);

			if (elArchiveHeader && typeof data.archiveHeaderHtml === 'string') {
				elArchiveHeader.innerHTML = data.archiveHeaderHtml;
			}
			if (typeof data.gridHtml === 'string') {
				elResults.innerHTML = data.gridHtml;
				if (window.pixBookmarks && typeof window.pixBookmarks.hydrate === 'function') {
					window.pixBookmarks.hydrate(elResults);
				}
				if (window.pixGalleryLayout && typeof window.pixGalleryLayout.refresh === 'function') {
					window.pixGalleryLayout.refresh(elResults);
				}
				animateCards();
			}

			syncFilterBarUI();

			if (data.documentTitle) {
				document.title = data.documentTitle;
			}

			if (data.slideshow) {
				window.pixSlideshowConfig = Object.assign({}, window.pixSlideshowConfig || {}, data.slideshow);
				window.dispatchEvent(new CustomEvent('pix:gallery-updated', { detail: data.slideshow }));
			}

			var targetUrl = (data.url || buildFallbackUrl(state)).replace(/%2C/gi, ',');
			if (!opts.skipPush && window.history && typeof window.history.pushState === 'function') {
				window.history.pushState({ pixFilters: cloneState(state), pixLabels: cloneLabels(labels) }, '', targetUrl);
			}

			if (opts.scroll) {
				scrollToFilterBar();
			}

			setupLoadMore();
			window.dispatchEvent(new CustomEvent('pix:gallery-rendered'));
		}

		function navigate(nextState, opts) {
			opts = opts || {};
			state = normalizeState(nextState);
			syncFilterBarUI();

			var key = stateCacheKey(state);
			var cacheable = state.sort !== 'random';
			if (cacheable && cache.has(key) && !opts.skipCache) {
				if (activeController) {
					activeController.abort();
					activeController = null;
				}
				setLoading(false);
				applyResponse(cache.get(key), opts);
				return;
			}

			if (activeController) {
				activeController.abort();
			}
			activeController = typeof AbortController === 'function' ? new AbortController() : null;
			setLoading(true);

			var headers = {};
			if (cfg.nonce) {
				headers['X-WP-Nonce'] = cfg.nonce;
			}

			var fetchOpts = {
				method: 'GET',
				credentials: 'same-origin',
				headers: headers
			};
			if (opts.skipCache) {
				fetchOpts.cache = 'no-cache';
			}
			if (activeController) {
				fetchOpts.signal = activeController.signal;
			}

			var fallbackUrl = buildFallbackUrl(state);

			fetch(buildRestUrl(state), fetchOpts)
				.then(function (resp) {
					if (!resp.ok) {
						throw new Error('HTTP ' + resp.status);
					}
					return resp.json();
				})
				.then(function (data) {
					activeController = null;
					setLoading(false);
					if (data && data.cacheGeneration) {
						cacheScope = String(data.cacheGeneration) + ':' + String(cfg.viewerBucket || 'anon');
					}
					if (cacheable) {
						setCache(key, data);
					}
					applyResponse(data, opts);
				})
				.catch(function (err) {
					if (err && err.name === 'AbortError') {
						return;
					}
					activeController = null;
					setLoading(false);
					window.location.href = fallbackUrl;
				});
		}

		function clearAllFilters() {
			labels.author = '';
			if (elSearchInput) {
				elSearchInput.value = '';
			}
			navigate({
				origin: [],
				rating: [],
				sort: 'newest',
				category: [],
				tag: [],
				series: [],
				s: '',
				author: 0,
				year: 0,
				monthnum: 0,
				day: 0,
				paged: 1
			}, { scroll: false });
		}

		function removeSingleFilter(key, value) {
			var next = cloneState(state);
			next.paged = 1;
			if (MULTI_KEYS.indexOf(key) !== -1) {
				if (value) {
					next[key] = next[key].filter(function (item) { return item !== value; });
				} else {
					next[key] = [];
				}
			} else if (key === 'date') {
				next.year = 0;
				next.monthnum = 0;
				next.day = 0;
			} else if (key === 'sort') {
				next.sort = 'newest';
			} else if (key === 'author') {
				next.author = 0;
				labels.author = '';
			} else if (key === 's') {
				next.s = '';
				if (elSearchInput) {
					elSearchInput.value = '';
				}
			}
			navigate(next, { scroll: false });
		}

		function parseStateFromUrl() {
			var url = new URL(window.location.href);
			var p = url.searchParams;
			var path = url.pathname || '';
			var category = p.get('category_name') || '';
			var tag = p.get('tag') || '';
			var series = p.get('pix_series') || '';

			var mCat = path.match(/\/category\/([^/]+)\/?/);
			if (!category && mCat) {
				category = decodeURIComponent(mCat[1]);
			}
			var mTag = path.match(/\/tag\/([^/]+)\/?/);
			if (!tag && mTag) {
				tag = decodeURIComponent(mTag[1]);
			}
			var mSer = path.match(/\/series\/([^/]+)\/?/);
			if (!series && mSer) {
				series = decodeURIComponent(mSer[1]);
			}

			return normalizeState({
				origin: p.get('origin') || '',
				rating: p.get('rating') || '',
				sort: p.get('sort') || 'newest',
				category: category,
				tag: tag,
				series: series,
				s: p.get('s') || '',
				author: p.get('author') || 0,
				year: p.get('year') || 0,
				monthnum: p.get('monthnum') || 0,
				day: p.get('day') || 0,
				paged: p.get('paged') || 1
			});
		}

		function isModifiedClick(e) {
			return e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0;
		}

		function toggleGroupValue(list, val, stripAll) {
			var copy = list.filter(function (item) {
				return !(stripAll && item === 'all');
			});
			var idx = copy.indexOf(val);
			if (idx !== -1) {
				copy.splice(idx, 1);
			} else {
				copy.push(val);
			}
			return copy;
		}

		function computeNextStateForChip(chip) {
			var type = chip.getAttribute('data-filter-type');
			var val = chip.getAttribute('data-filter-value') || '';
			var next = cloneState(state);
			next.paged = 1;

			if (type === 'origin' && val === 'all') {
				next.origin = defaultAiFilter !== 'all' ? ['all'] : [];
			} else if (val === '') {
				next[type] = [];
			} else if (MULTI_KEYS.indexOf(type) !== -1) {
				next[type] = toggleGroupValue(next[type], val, type === 'origin');
			}
			return next;
		}

		function computeNextStateForPage(pageLink) {
			var nextPage = Math.max(1, parseInt(pageLink.getAttribute('data-pix-page'), 10) || 1);
			if (nextPage === state.paged) {
				return null;
			}
			var nextPaged = cloneState(state);
			nextPaged.paged = nextPage;
			return nextPaged;
		}

		function canPrefetch() {
			if (!hoverPrefetchEnabled || activeController) {
				return false;
			}
			if (navigator.connection && navigator.connection.saveData) {
				return false;
			}
			return true;
		}

		function schedulePrefetch(nextState) {
			window.clearTimeout(prefetchTimer);
			if (!nextState || !canPrefetch()) {
				return;
			}
			var normalized = normalizeState(nextState);
			var key = stateCacheKey(normalized);
			if (key === stateCacheKey(state) || cache.has(key) || prefetchInFlight[key]) {
				return;
			}
			prefetchTimer = window.setTimeout(function () {
				if (!canPrefetch() || cache.has(key) || prefetchInFlight[key]) {
					return;
				}
				prefetchInFlight[key] = true;
				var headers = {};
				if (cfg.nonce) {
					headers['X-WP-Nonce'] = cfg.nonce;
				}
				fetch(buildRestUrl(normalized), {
					method: 'GET',
					credentials: 'same-origin',
					headers: headers
				})
					.then(function (resp) {
						if (!resp.ok) {
							return null;
						}
						return resp.json();
					})
					.then(function (data) {
						delete prefetchInFlight[key];
						if (data && typeof data.gridHtml === 'string') {
							setCache(key, data);
						}
					})
					.catch(function () {
						delete prefetchInFlight[key];
					});
			}, prefetchDelayMs);
		}

		function cancelPrefetch() {
			window.clearTimeout(prefetchTimer);
			prefetchTimer = 0;
		}

		// Delegated hover/focus intent prefetch on filter chips and pagination links.
		function handlePrefetchIntent(e) {
			var chip = e.target.closest('[data-filter-type]');
			if (chip && elFilterBar.contains(chip)) {
				schedulePrefetch(computeNextStateForChip(chip));
				return;
			}
			var pageLink = e.target.closest('[data-pix-page]');
			if (pageLink && elResults.contains(pageLink)) {
				schedulePrefetch(computeNextStateForPage(pageLink));
			}
		}

		app.addEventListener('mouseover', handlePrefetchIntent);
		app.addEventListener('focusin', handlePrefetchIntent);
		app.addEventListener('mouseout', cancelPrefetch);
		app.addEventListener('focusout', cancelPrefetch);

		// Delegated click handler inside the gallery app.
		app.addEventListener('click', function (e) {
			if (isModifiedClick(e)) {
				return;
			}

			// Bookmarks hydrate client-side; keep cached gallery responses intact.
			if (e.target.closest('.pix-bookmark-btn')) {
				return;
			}

			var removeBtn = e.target.closest('[data-pix-remove-filter]');
			if (removeBtn) {
				e.preventDefault();
				removeSingleFilter(
					removeBtn.getAttribute('data-pix-remove-filter'),
					removeBtn.getAttribute('data-pix-remove-value') || ''
				);
				return;
			}

			var clearBtn = e.target.closest('[data-pix-clear-filters]');
			if (clearBtn) {
				e.preventDefault();
				clearAllFilters();
				return;
			}

			var chip = e.target.closest('[data-filter-type]');
			if (chip) {
				e.preventDefault();
				cancelPrefetch();
				var type = chip.getAttribute('data-filter-type');
				var val = chip.getAttribute('data-filter-value') || '';
				var label = chip.getAttribute('data-filter-label') || '';
				var next = computeNextStateForChip(chip);
				if (val && MULTI_KEYS.indexOf(type) !== -1 && label) {
					labels[type][val] = label;
				}
				navigate(next, { scroll: false });
				return;
			}

			var cardTag = e.target.closest('.pix-card-tag[data-pix-card-tag]');
			if (cardTag && elResults.contains(cardTag)) {
				e.preventDefault();
				var tagSlug = cardTag.getAttribute('data-pix-card-tag') || '';
				var tagLabel = cardTag.getAttribute('data-pix-card-tag-label') || tagSlug;
				var nextFromCard = cloneState(state);
				nextFromCard.paged = 1;
				if (tagSlug) {
					nextFromCard.tag = toggleGroupValue(nextFromCard.tag, tagSlug, false);
					labels.tag[tagSlug] = tagLabel;
				}
				navigate(nextFromCard, { scroll: true });
				return;
			}

			var pageLink = e.target.closest('[data-pix-page]');
			if (pageLink && elResults.contains(pageLink)) {
				e.preventDefault();
				cancelPrefetch();
				var nextPaged = computeNextStateForPage(pageLink);
				if (!nextPaged) {
					return;
				}
				navigate(nextPaged, { scroll: true });
			}
		});

		// Sort selector.
		if (elSortSelect) {
			elSortSelect.addEventListener('change', function () {
				var next = cloneState(state);
				next.sort = elSortSelect.value || 'newest';
				next.paged = 1;
				navigate(next, { scroll: false });
			});
		}

		// Live header search (submit + debounced input).
		if (elSearchForm && elSearchInput) {
			elSearchForm.addEventListener('submit', function (e) {
				e.preventDefault();
				window.clearTimeout(searchTimer);
				var next = cloneState(state);
				next.s = elSearchInput.value.trim();
				next.paged = 1;
				navigate(next, { scroll: false });
			});

			elSearchInput.addEventListener('input', function () {
				window.clearTimeout(searchTimer);
				var q = elSearchInput.value.trim();
				if (q === '') {
					if (state.s !== '') {
						var cleared = cloneState(state);
						cleared.s = '';
						cleared.paged = 1;
						navigate(cleared, { scroll: false });
					}
					return;
				}
				searchTimer = window.setTimeout(function () {
					if (q === state.s) {
						return;
					}
					var next = cloneState(state);
					next.s = q;
					next.paged = 1;
					navigate(next, { scroll: false });
				}, SEARCH_DEBOUNCE_MS);
			});
		}

		// Browser Back / Forward history sync.
		window.addEventListener('popstate', function (event) {
			var restored;
			if (event.state && event.state.pixFilters) {
				restored = normalizeState(event.state.pixFilters);
				mergeServerLabels(event.state.pixLabels || {});
			} else {
				restored = parseStateFromUrl();
			}
			if (elSearchInput) {
				elSearchInput.value = restored.s || '';
			}
			navigate(restored, { skipPush: true, scroll: false });
		});

		// Sync UI and invalidate cache when an artwork is trashed from the slideshow viewer.
		window.addEventListener('pix:artwork-trashed', function (event) {
			clearCache();
			var postId = event && event.detail ? parseInt(event.detail.postId, 10) : 0;
			if (postId > 0) {
				var card = elResults.querySelector('#post-' + postId);
				if (card && card.parentNode) {
					card.parentNode.removeChild(card);
				}
				totalPosts = Math.max(0, totalPosts - 1);
				syncFilterBarUI();
			}
		});

		// Refresh current filtered view cleanly after Bulk Edit updates/trashes/reclassifies artworks.
		window.addEventListener('pix:gallery-refresh', function () {
			clearCache();
			navigate(state, { skipPush: true, skipCache: true, scroll: false });
		});

		// Replace initial history entry with canonical filter state so popstate back to page 1 works cleanly.
		restoreSessionCache();
		seedLabelsFromDom();
		syncFilterBarUI();
		setupLoadMore();
		if (window.history && typeof window.history.replaceState === 'function') {
			window.history.replaceState({ pixFilters: cloneState(state), pixLabels: cloneLabels(labels) }, '', window.location.href);
		}
	});
})();
