/* Pix Gallery dynamic zero-reload filtering, live search, pagination, and history sync */
(function () {
	'use strict';

	var CACHE_LIMIT = 25;
	var SEARCH_DEBOUNCE_MS = 300;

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

		function normalizeState(raw) {
			raw = raw || {};
			var sortVal = String(raw.sort || 'newest');
			if (sortVal !== 'newest' && sortVal !== 'oldest' && sortVal !== 'title') {
				sortVal = 'newest';
			}
			return {
				origin: String(raw.origin || ''),
				rating: String(raw.rating || ''),
				sort: sortVal,
				category: String(raw.category || ''),
				tag: String(raw.tag || ''),
				series: String(raw.series || ''),
				s: String(raw.s || '').trim(),
				author: Math.max(0, parseInt(raw.author, 10) || 0),
				year: Math.max(0, parseInt(raw.year, 10) || 0),
				monthnum: Math.max(0, parseInt(raw.monthnum, 10) || 0),
				day: Math.max(0, parseInt(raw.day, 10) || 0),
				paged: Math.max(1, parseInt(raw.paged, 10) || 1)
			};
		}

		function cloneObj(obj) {
			var copy = {};
			Object.keys(obj || {}).forEach(function (k) {
				copy[k] = obj[k];
			});
			return copy;
		}

		function stateCacheKey(st) {
			return JSON.stringify([
				st.origin,
				st.rating,
				st.sort,
				st.category,
				st.tag,
				st.series,
				st.s,
				st.author,
				st.year,
				st.monthnum,
				st.day,
				st.paged
			]);
		}

		var state = normalizeState(cfg.initialState);
		var labels = cloneObj(cfg.labels);
		var totalPosts = Math.max(0, parseInt(cfg.totalPosts, 10) || 0);
		var isRestricted = Boolean(cfg.isRestricted);
		var defaultAiFilter = String(cfg.defaultAiFilter || 'all');
		var cache = new Map();
		var activeController = null;
		var searchTimer = 0;

		function seedLabelsFromDom() {
			elFilterBar.querySelectorAll('[data-filter-type][data-filter-value][data-filter-label]').forEach(function (el) {
				var type = el.getAttribute('data-filter-type');
				var val = el.getAttribute('data-filter-value');
				var label = el.getAttribute('data-filter-label');
				if (type && val && val !== 'all' && label && state[type] === val && !labels[type]) {
					labels[type] = label;
				}
			});
		}

		function clearCache() {
			cache.clear();
		}

		function setCache(key, data) {
			if (cache.has(key)) {
				cache.delete(key);
			} else if (cache.size >= CACHE_LIMIT) {
				var firstKey = cache.keys().next().value;
				cache.delete(firstKey);
			}
			cache.set(key, data);
		}

		function formatCount(n) {
			return n === 1 ? '1 artwork' : String(n) + ' artworks';
		}

		function buildRestUrl(st) {
			var params = new URLSearchParams();
			params.set('paged', String(st.paged || 1));
			if (st.origin) {
				params.set('origin', st.origin);
			}
			if (st.rating) {
				params.set('rating', st.rating);
			}
			if (st.sort && st.sort !== 'newest') {
				params.set('sort', st.sort);
			}
			if (st.category) {
				params.set('category', st.category);
			}
			if (st.tag) {
				params.set('tag', st.tag);
			}
			if (st.series) {
				params.set('series', st.series);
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
			return String(cfg.restUrl) + sep + params.toString();
		}

		function buildFallbackUrl(st) {
			var base = String(cfg.homeUrl || '/');
			var params = new URLSearchParams();
			if (st.category) {
				params.set('category_name', st.category);
			}
			if (st.tag) {
				params.set('tag', st.tag);
			}
			if (st.series) {
				params.set('pix_series', st.series);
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
			if (st.origin && (st.origin !== 'all' || defaultAiFilter !== 'all')) {
				params.set('origin', st.origin);
			}
			if (st.rating) {
				params.set('rating', st.rating);
			}
			if (st.sort && st.sort !== 'newest') {
				params.set('sort', st.sort);
			}
			if (st.paged > 1) {
				params.set('paged', String(st.paged));
			}
			var qs = params.toString();
			if (!qs) {
				return base;
			}
			return base + (base.indexOf('?') === -1 ? '?' : '&') + qs;
		}

		function hasActiveFilters(st) {
			return Boolean(
				(st.origin && st.origin !== 'all') ||
				st.rating ||
				st.category ||
				st.series ||
				st.tag ||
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
			if (state.origin && state.origin !== 'all') {
				pills.push({ key: 'origin', text: labels.origin || state.origin });
			}
			if (state.rating) {
				pills.push({ key: 'rating', text: labels.rating || state.rating.toUpperCase() });
			}
			if (state.category) {
				pills.push({ key: 'category', text: labels.category || state.category });
			}
			if (state.series) {
				pills.push({ key: 'series', text: labels.series || state.series });
			}
			if (state.tag) {
				pills.push({ key: 'tag', text: '#' + (labels.tag || state.tag) });
			}
			if (state.s) {
				pills.push({ key: 's', text: '"' + state.s + '"' });
			}
			if (state.author > 0) {
				pills.push({ key: 'author', text: labels.author || ('Author #' + state.author) });
			}
			if (state.year > 0) {
				var dateStr = String(state.year);
				if (state.monthnum > 0) {
					dateStr += '-' + (state.monthnum < 10 ? '0' : '') + String(state.monthnum);
					if (state.day > 0) {
						dateStr += '-' + (state.day < 10 ? '0' : '') + String(state.day);
					}
				}
				pills.push({ key: 'date', text: dateStr });
			}
			if (state.sort && state.sort !== 'newest') {
				pills.push({ key: 'sort', text: state.sort === 'oldest' ? 'Oldest' : 'Title A–Z' });
			}

			pills.forEach(function (pill) {
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'pix-active-pill';
				btn.setAttribute('data-pix-remove-filter', pill.key);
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
		}

		function syncFilterBarUI() {
			var effOrigin = state.origin || 'all';
			elFilterBar.querySelectorAll('[data-filter-type]').forEach(function (el) {
				var type = el.getAttribute('data-filter-type');
				var val = el.getAttribute('data-filter-value') || '';
				var isActive = false;

				if (type === 'origin') {
					isActive = effOrigin === val;
				} else if (type === 'rating') {
					isActive = state.rating === val;
				} else if (type === 'category') {
					isActive = state.category === val;
				} else if (type === 'series') {
					isActive = state.series === val;
				} else if (type === 'tag') {
					isActive = state.tag === val;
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

		function applyResponse(data, opts) {
			opts = opts || {};
			if (data.filters) {
				state = normalizeState(data.filters);
			}
			if (data.labels && typeof data.labels === 'object') {
				labels = cloneObj(data.labels);
			}
			totalPosts = Math.max(0, parseInt(data.totalPosts, 10) || 0);
			isRestricted = Boolean(data.isRestricted);

			if (elArchiveHeader && typeof data.archiveHeaderHtml === 'string') {
				elArchiveHeader.innerHTML = data.archiveHeaderHtml;
			}
			if (typeof data.gridHtml === 'string') {
				elResults.innerHTML = data.gridHtml;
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

			var targetUrl = data.url || buildFallbackUrl(state);
			if (!opts.skipPush && window.history && typeof window.history.pushState === 'function') {
				window.history.pushState({ pixFilters: cloneObj(state), pixLabels: cloneObj(labels) }, '', targetUrl);
			}

			if (opts.scroll) {
				scrollToFilterBar();
			}
		}

		function navigate(nextState, opts) {
			opts = opts || {};
			state = normalizeState(nextState);
			syncFilterBarUI();

			var key = stateCacheKey(state);
			if (cache.has(key) && !opts.skipCache) {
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
					setCache(key, data);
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
			labels = {};
			if (elSearchInput) {
				elSearchInput.value = '';
			}
			navigate({
				origin: '',
				rating: '',
				sort: 'newest',
				category: '',
				tag: '',
				series: '',
				s: '',
				author: 0,
				year: 0,
				monthnum: 0,
				day: 0,
				paged: 1
			}, { scroll: false });
		}

		function removeSingleFilter(key) {
			var next = cloneObj(state);
			next.paged = 1;
			if (key === 'date') {
				next.year = 0;
				next.monthnum = 0;
				next.day = 0;
			} else if (key === 'sort') {
				next.sort = 'newest';
			} else if (key === 'author') {
				next.author = 0;
				delete labels.author;
			} else {
				next[key] = '';
				delete labels[key];
				if (key === 's' && elSearchInput) {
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

		// Delegated click handler inside the gallery app.
		app.addEventListener('click', function (e) {
			if (isModifiedClick(e)) {
				return;
			}

			// Invalidate cached responses whenever user toggles a bookmark.
			if (e.target.closest('.pix-bookmark-btn')) {
				clearCache();
				return;
			}

			var removeBtn = e.target.closest('[data-pix-remove-filter]');
			if (removeBtn) {
				e.preventDefault();
				removeSingleFilter(removeBtn.getAttribute('data-pix-remove-filter'));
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
				var type = chip.getAttribute('data-filter-type');
				var val = chip.getAttribute('data-filter-value') || '';
				var label = chip.getAttribute('data-filter-label') || '';
				var next = cloneObj(state);
				next.paged = 1;

				if (type === 'origin') {
					next.origin = val;
					if (val && val !== 'all') {
						labels.origin = label;
					} else {
						delete labels.origin;
					}
				} else if (type === 'rating') {
					next.rating = val;
					if (val) {
						labels.rating = label;
					} else {
						delete labels.rating;
					}
				} else if (type === 'category' || type === 'series' || type === 'tag') {
					if (val && next[type] === val) {
						next[type] = '';
						delete labels[type];
					} else {
						next[type] = val;
						if (val) {
							labels[type] = label;
						} else {
							delete labels[type];
						}
					}
				}

				navigate(next, { scroll: false });
				return;
			}

			var cardTag = e.target.closest('.pix-card-tag[data-pix-card-tag]');
			if (cardTag && elResults.contains(cardTag)) {
				e.preventDefault();
				var tagSlug = cardTag.getAttribute('data-pix-card-tag') || '';
				var tagLabel = cardTag.getAttribute('data-pix-card-tag-label') || tagSlug;
				var nextFromCard = cloneObj(state);
				nextFromCard.paged = 1;
				if (tagSlug && nextFromCard.tag === tagSlug) {
					nextFromCard.tag = '';
					delete labels.tag;
				} else {
					nextFromCard.tag = tagSlug;
					if (tagSlug) {
						labels.tag = tagLabel;
					}
				}
				navigate(nextFromCard, { scroll: true });
				return;
			}

			var pageLink = e.target.closest('[data-pix-page]');
			if (pageLink && elResults.contains(pageLink)) {
				e.preventDefault();
				var nextPage = Math.max(1, parseInt(pageLink.getAttribute('data-pix-page'), 10) || 1);
				if (nextPage === state.paged) {
					return;
				}
				var nextPaged = cloneObj(state);
				nextPaged.paged = nextPage;
				navigate(nextPaged, { scroll: true });
			}
		});

		// Sort selector.
		if (elSortSelect) {
			elSortSelect.addEventListener('change', function () {
				var next = cloneObj(state);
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
				var next = cloneObj(state);
				next.s = elSearchInput.value.trim();
				next.paged = 1;
				navigate(next, { scroll: false });
			});

			elSearchInput.addEventListener('input', function () {
				window.clearTimeout(searchTimer);
				var q = elSearchInput.value.trim();
				if (q === '') {
					if (state.s !== '') {
						var cleared = cloneObj(state);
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
					var next = cloneObj(state);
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
				labels = cloneObj(event.state.pixLabels);
			} else {
				restored = parseStateFromUrl();
				labels = {};
			}
			if (elSearchInput) {
				elSearchInput.value = restored.s || '';
			}
			navigate(restored, { skipPush: true, scroll: false });
		});

		// Replace initial history entry with canonical filter state so popstate back to page 1 works cleanly.
		seedLabelsFromDom();
		syncFilterBarUI();
		if (window.history && typeof window.history.replaceState === 'function') {
			window.history.replaceState({ pixFilters: cloneObj(state), pixLabels: cloneObj(labels) }, '', window.location.href);
		}
	});
})();
