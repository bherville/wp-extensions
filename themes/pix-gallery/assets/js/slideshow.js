/* Pix Gallery fullscreen slideshow controller */
(function () {
	'use strict';

	var STORAGE_INTERVAL = 'pix-slideshow-interval';
	var STORAGE_LOOP = 'pix-slideshow-loop';
	var STORAGE_FIT = 'pix-slideshow-fit';
	var AUTO_HIDE_MS = 3500;
	var CURSOR_HIDE_DELAY_MS = 800;
	var PREFETCH_THRESHOLD = 8;
	var SHUFFLE_MAX_BATCHES = 6;
	var FETCH_PER_PAGE = 40;
	var VALID_INTERVALS = [3, 5, 8, 12, 20];

	function readStorage(key, fallback) {
		try {
			var v = localStorage.getItem(key);
			return v === null ? fallback : v;
		} catch (e) {
			return fallback;
		}
	}

	function writeStorage(key, val) {
		try {
			localStorage.setItem(key, String(val));
		} catch (e) {
			// Ignore storage errors in private browsing.
		}
	}

	function getFullscreenElement() {
		return document.fullscreenElement || document.webkitFullscreenElement || null;
	}

	function requestFullscreenSafe(el) {
		if (!el) {
			return;
		}
		try {
			var fn = el.requestFullscreen || el.webkitRequestFullscreen;
			if (typeof fn === 'function') {
				var res = fn.call(el);
				if (res && typeof res.catch === 'function') {
					res.catch(function () {});
				}
			}
		} catch (e) {
			// Ignore fullscreen rejections and fall back to full-viewport overlay.
		}
	}

	function exitFullscreenSafe() {
		if (!getFullscreenElement()) {
			return;
		}
		try {
			var fn = document.exitFullscreen || document.webkitExitFullscreen;
			if (typeof fn === 'function') {
				var res = fn.call(document);
				if (res && typeof res.catch === 'function') {
					res.catch(function () {});
				}
			}
		} catch (e) {
			// Ignore exit errors.
		}
	}

	function slideKey(slide) {
		return String(slide.postId) + '|' + String(slide.src || '');
	}

	function fisherYates(arr) {
		for (var i = arr.length - 1; i > 0; i--) {
			var j = Math.floor(Math.random() * (i + 1));
			var tmp = arr[i];
			arr[i] = arr[j];
			arr[j] = tmp;
		}
		return arr;
	}

	document.addEventListener('DOMContentLoaded', function () {
		var cfg = window.pixSlideshowConfig;
		var root = document.getElementById('pix-slideshow');

		if (!cfg || !root) {
			return;
		}

		// DOM refs.
		var elTitle = root.querySelector('[data-pix-ss-title]');
		var elBadges = root.querySelector('[data-pix-ss-badges]');
		var elFilter = root.querySelector('[data-pix-ss-filter]');
		var elCounter = root.querySelector('[data-pix-ss-counter]');
		var elBookmark = root.querySelector('[data-pix-ss-bookmark]');
		var elFit = root.querySelector('[data-pix-ss-fit]');
		var elFullres = root.querySelector('[data-pix-ss-fullres]');
		var elInfoToggle = root.querySelector('[data-pix-ss-info-toggle]');
		var elHudToggle = root.querySelector('[data-pix-ss-hud-toggle]');
		var elFullscreen = root.querySelector('[data-pix-ss-fullscreen]');
		var elTrashBtn = root.querySelector('[data-pix-ss-trash]');
		var elConfirm = root.querySelector('[data-pix-ss-confirm]');
		var elConfirmDesc = root.querySelector('[data-pix-ss-confirm-desc]');
		var elConfirmCancel = root.querySelector('[data-pix-ss-confirm-cancel]');
		var elConfirmOk = root.querySelector('[data-pix-ss-confirm-ok]');
		var elClose = root.querySelector('[data-pix-ss-close]');
		var elStage = root.querySelector('[data-pix-ss-stage]');
		var elFrame = root.querySelector('[data-pix-ss-frame]');
		var elImg = root.querySelector('[data-pix-ss-img]');
		var elBlurVeil = root.querySelector('[data-pix-ss-blur-veil]');
		var elBlurLabel = root.querySelector('[data-pix-ss-blur-label]');
		var elUnblurBtn = root.querySelector('[data-pix-ss-unblur-btn]');
		var elLoader = root.querySelector('[data-pix-ss-loader]');
		var elInfoPanel = root.querySelector('[data-pix-ss-info-panel]');
		var elProgress = root.querySelector('[data-pix-ss-progress]');
		var elPlay = root.querySelector('[data-pix-ss-play]');
		var elInterval = root.querySelector('[data-pix-ss-interval]');
		var elShuffle = root.querySelector('[data-pix-ss-shuffle]');
		var elLoop = root.querySelector('[data-pix-ss-loop]');
		var elMaSegmented = root.querySelector('[data-pix-ss-ma-segmented]');
		var elMaModeBtns = Array.prototype.slice.call(root.querySelectorAll('[data-pix-ss-ma-mode]'));
		var elReblurBtn = root.querySelector('[data-pix-ss-reblur-btn]');
		var elEmpty = root.querySelector('[data-pix-ss-empty]');
		var elEmptyMaBtns = Array.prototype.slice.call(root.querySelectorAll('[data-pix-ss-empty-ma-mode]'));
		var elToast = root.querySelector('[data-pix-ss-toast]');
		var elHudRegions = Array.prototype.slice.call(root.querySelectorAll('[data-pix-ss-hud]'));
		var elPrevBtns = Array.prototype.slice.call(root.querySelectorAll('[data-pix-ss-prev]'));
		var elNextBtns = Array.prototype.slice.call(root.querySelectorAll('[data-pix-ss-next]'));
		var elIconPlay = elPlay ? elPlay.querySelector('.pix-ss-icon-play') : null;
		var elIconPause = elPlay ? elPlay.querySelector('.pix-ss-icon-pause') : null;

		var ctx = cfg.context || {};
		var initialSlides = Array.isArray(cfg.initialSlides) ? cfg.initialSlides : [];

		// State.
		var slides = [];
		var seenKeys = Object.create(null);
		var order = [];
		var orderPos = 0;

		var isOpen = false;
		var isPlaying = false;
		var wasPlayingBeforeHidden = false;
		var rawDefaultInterval = parseInt(cfg.defaultInterval, 10);
		var fallbackInterval = VALID_INTERVALS.indexOf(rawDefaultInterval) !== -1 ? rawDefaultInterval : 5;
		var savedInterval = parseInt(readStorage(STORAGE_INTERVAL, String(fallbackInterval)), 10);
		var intervalSec = VALID_INTERVALS.indexOf(savedInterval) !== -1 ? savedInterval : fallbackInterval;
		var isShuffle = false;
		var isLoop = readStorage(STORAGE_LOOP, 'true') !== 'false';
		var fitMode = readStorage(STORAGE_FIT, 'contain') === 'cover' ? 'cover' : 'contain';
		var isHudLockedHidden = false;
		var isHudAutoHidden = false;
		var isInfoOpen = false;
		var isPointerOverHud = false;
		var canViewExplicit = Boolean(cfg.canViewExplicit);
		var defaultMaMode = canViewExplicit ? (cfg.maMode === 'show' ? 'show' : 'blur') : 'hide';
		var sessionMaMode = defaultMaMode;
		var revealedKeys = Object.create(null);
		var isBookmarkPending = false;
		var isConfirmOpen = false;
		var wasPlayingBeforeConfirm = false;
		var pendingTrashSlide = null;
		var isTrashing = false;

		// Pagination state.
		var initialOffset = Math.max(0, parseInt(ctx.initialOffset, 10) || 0);
		var totalPosts = Math.max(0, parseInt(ctx.totalPosts, 10) || 0);
		var nextOffset = Math.max(0, parseInt(ctx.nextOffset, 10) || 0);
		var beforeOffset = 0;
		var hasMoreAfter = totalPosts > nextOffset;
		var hasMoreBefore = initialOffset > 0;
		var fetchedOffsets = Object.create(null);
		var isFetching = false;
		var shuffleFetchCount = 0;

		// Timers & animation.
		var rafId = 0;
		var slideStartMs = 0;
		var elapsedMs = 0;
		var autoHideTimer = 0;
		var cursorTimer = 0;
		var toastTimer = 0;
		var touchStartX = null;
		var touchStartY = null;
		var preloaded = Object.create(null);
		var lastFocusedEl = null;

		function resolveSlideBookmarked(slide) {
			if (slide && window.pixBookmarks && typeof window.pixBookmarks.has === 'function') {
				return window.pixBookmarks.has(slide.postId);
			}
			return Boolean(slide && slide.bookmarked);
		}

		function loadSlideshowPayload(payload) {
			payload = payload || {};
			ctx = payload.context || {};
			initialSlides = Array.isArray(payload.initialSlides) ? payload.initialSlides : [];
			slides = [];
			seenKeys = Object.create(null);
			order = [];
			orderPos = 0;
			revealedKeys = Object.create(null);
			preloaded = Object.create(null);
			fetchedOffsets = Object.create(null);
			isFetching = false;
			shuffleFetchCount = 0;

			initialOffset = Math.max(0, parseInt(ctx.initialOffset, 10) || 0);
			totalPosts = Math.max(0, parseInt(ctx.totalPosts, 10) || 0);
			nextOffset = Math.max(0, parseInt(ctx.nextOffset, 10) || 0);
			beforeOffset = 0;
			hasMoreAfter = totalPosts > nextOffset;
			hasMoreBefore = initialOffset > 0;

			if (initialSlides.length) {
				initialSlides.forEach(function (item) {
					var k = slideKey(item);
					if (!seenKeys[k]) {
						seenKeys[k] = true;
						item.bookmarked = resolveSlideBookmarked(item);
						slides.push(item);
						order.push(slides.length - 1);
					}
				});
			}
			fetchedOffsets[String(initialOffset)] = true;

			if (elFilter) {
				elFilter.textContent = ctx.filterSummary || '';
				elFilter.style.display = ctx.filterSummary ? '' : 'none';
			}

			if (isOpen) {
				rebuildOrder(isShuffle);
				resetProgress();
				renderSlide();
			}
		}

		// Seed initial slides and mark initial offset range as fetched.
		loadSlideshowPayload({ context: ctx, initialSlides: initialSlides });

		window.addEventListener('pix:gallery-updated', function (event) {
			if (event && event.detail) {
				loadSlideshowPayload(event.detail);
			}
		});

		window.addEventListener('pix:bookmark-changed', function (event) {
			if (!event || !event.detail) {
				return;
			}
			var pid = parseInt(event.detail.postId, 10);
			var saved = Boolean(event.detail.bookmarked);
			if (!pid) {
				return;
			}
			slides.forEach(function (s) {
				if (s.postId === pid) {
					s.bookmarked = saved;
				}
			});
			var cur = getCurrentSlide();
			if (cur && cur.postId === pid) {
				updateBookmarkUI(saved);
			}
		});
		if (elInterval) {
			elInterval.value = String(intervalSec);
		}

		function isSlideExplicit(slide) {
			return Boolean(slide && (slide.isExplicit || slide.shouldBlur));
		}

		function isSlideIncluded(slide) {
			return Boolean(slide && (sessionMaMode !== 'hide' || !isSlideExplicit(slide)));
		}

		function updateMaModeUI() {
			if (elMaSegmented) {
				elMaSegmented.hidden = !canViewExplicit;
			}
			elMaModeBtns.forEach(function (btn) {
				var isActive = btn.getAttribute('data-pix-ss-ma-mode') === sessionMaMode;
				btn.classList.toggle('is-active', isActive);
				btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
			});
			if (sessionMaMode !== 'blur' && elReblurBtn) {
				elReblurBtn.hidden = true;
			}
		}

		updateMaModeUI();

		function showToast(msg, durationMs) {
			if (!elToast || !msg) {
				return;
			}
			window.clearTimeout(toastTimer);
			elToast.textContent = msg;
			elToast.hidden = false;
			elToast.classList.add('is-visible');
			toastTimer = window.setTimeout(function () {
				elToast.classList.remove('is-visible');
				toastTimer = window.setTimeout(function () {
					elToast.hidden = true;
				}, 220);
			}, durationMs || 2000);
		}

		function getCurrentSlide() {
			if (!order.length) {
				return null;
			}
			return slides[order[orderPos]] || null;
		}

		function updatePlayUI() {
			if (elIconPlay) {
				elIconPlay.style.display = isPlaying ? 'none' : '';
			}
			if (elIconPause) {
				elIconPause.style.display = isPlaying ? '' : 'none';
			}
			if (elPlay) {
				elPlay.setAttribute('aria-label', isPlaying ? 'Pause slideshow (Space)' : 'Play slideshow (Space)');
				elPlay.setAttribute('aria-pressed', isPlaying ? 'true' : 'false');
			}
		}

		function updateShuffleUI() {
			if (!elShuffle) {
				return;
			}
			elShuffle.classList.toggle('is-active', isShuffle);
			elShuffle.setAttribute('aria-pressed', isShuffle ? 'true' : 'false');
		}

		function updateLoopUI() {
			if (!elLoop) {
				return;
			}
			elLoop.classList.toggle('is-active', isLoop);
			elLoop.setAttribute('aria-pressed', isLoop ? 'true' : 'false');
		}

		function updateFitUI() {
			var isCover = fitMode === 'cover';
			if (elImg) {
				elImg.classList.toggle('is-cover', isCover);
			}
			if (elFit) {
				elFit.textContent = isCover ? 'Fill' : 'Fit';
				elFit.setAttribute('aria-pressed', isCover ? 'true' : 'false');
				elFit.classList.toggle('is-active', isCover);
			}
		}

		function updateFullscreenUI() {
			if (!elFullscreen) {
				return;
			}
			var active = Boolean(getFullscreenElement());
			elFullscreen.classList.toggle('is-active', active);
			elFullscreen.setAttribute('aria-pressed', active ? 'true' : 'false');
		}

		function updateBookmarkUI(bookmarked) {
			if (!elBookmark) {
				return;
			}
			var saved = Boolean(bookmarked);
			elBookmark.classList.toggle('is-bookmarked', saved);
			elBookmark.setAttribute('aria-pressed', saved ? 'true' : 'false');
			var svg = elBookmark.querySelector('svg');
			if (svg) {
				svg.setAttribute('fill', saved ? 'currentColor' : 'none');
			}
		}

		function syncPageBookmarkButtons(postId, isSaved) {
			var btns = document.querySelectorAll('.pix-bookmark-btn[data-pix-bookmark-post="' + postId + '"]');
			btns.forEach(function (btn) {
				btn.classList.toggle('is-bookmarked', isSaved);
				btn.setAttribute('aria-pressed', isSaved ? 'true' : 'false');
				var label = isSaved ? 'Remove bookmark' : 'Bookmark artwork';
				btn.setAttribute('aria-label', label);
				if (btn.classList.contains('pix-bookmark-context-card')) {
					btn.setAttribute('title', label);
				}
				var svg = btn.querySelector('svg');
				if (svg) {
					svg.setAttribute('fill', isSaved ? 'currentColor' : 'none');
				}
				var textEl = btn.querySelector('.pix-bookmark-label');
				if (textEl) {
					textEl.textContent = isSaved ? 'Saved' : 'Bookmark';
				}
			});
		}

		function setProgressRatio(ratio) {
			if (!elProgress) {
				return;
			}
			var clamped = Math.max(0, Math.min(1, ratio));
			elProgress.style.transform = 'scaleX(' + clamped.toFixed(4) + ')';
		}

		function stopTimerLoop() {
			if (rafId) {
				window.cancelAnimationFrame(rafId);
				rafId = 0;
			}
		}

		function tick(now) {
			if (!isOpen || !isPlaying) {
				stopTimerLoop();
				return;
			}
			var durationMs = intervalSec * 1000;
			elapsedMs = Math.max(0, now - slideStartMs);
			var ratio = elapsedMs / durationMs;
			setProgressRatio(ratio);

			if (elapsedMs >= durationMs) {
				elapsedMs = 0;
				slideStartMs = now;
				advanceSlide(1, true);
				if (!isPlaying) {
					stopTimerLoop();
					return;
				}
			}
			rafId = window.requestAnimationFrame(tick);
		}

		function startTimerLoop() {
			stopTimerLoop();
			if (!isOpen || !isPlaying) {
				return;
			}
			slideStartMs = performance.now() - elapsedMs;
			rafId = window.requestAnimationFrame(tick);
		}

		function resetProgress() {
			elapsedMs = 0;
			slideStartMs = performance.now();
			setProgressRatio(0);
		}

		// HUD visibility management.
		function applyHudClasses() {
			root.classList.toggle('is-hud-locked-hidden', isHudLockedHidden);
			root.classList.toggle('is-hud-auto-hidden', !isHudLockedHidden && isHudAutoHidden);
			if (elHudToggle) {
				elHudToggle.classList.toggle('is-active', isHudLockedHidden);
				elHudToggle.setAttribute('aria-pressed', isHudLockedHidden ? 'true' : 'false');
			}
		}

		function clearHudTimers() {
			window.clearTimeout(autoHideTimer);
			window.clearTimeout(cursorTimer);
			autoHideTimer = 0;
			cursorTimer = 0;
		}

		function scheduleAutoHide() {
			window.clearTimeout(autoHideTimer);
			autoHideTimer = 0;
			if (!isOpen || isHudLockedHidden || !isPlaying || isInfoOpen || isPointerOverHud) {
				return;
			}
			autoHideTimer = window.setTimeout(function () {
				if (!isOpen || isHudLockedHidden || !isPlaying || isInfoOpen || isPointerOverHud) {
					return;
				}
				isHudAutoHidden = true;
				root.classList.add('is-cursor-hidden');
				applyHudClasses();
			}, AUTO_HIDE_MS);
		}

		function wakeAutoHud() {
			if (isHudLockedHidden) {
				return;
			}
			isHudAutoHidden = false;
			root.classList.remove('is-cursor-hidden');
			applyHudClasses();
			scheduleAutoHide();
		}

		function setHudLockedHidden(locked) {
			isHudLockedHidden = Boolean(locked);
			clearHudTimers();

			if (isHudLockedHidden) {
				isHudAutoHidden = false;
				if (isInfoOpen) {
					setInfoOpen(false);
				}
				applyHudClasses();
				cursorTimer = window.setTimeout(function () {
					if (isOpen && isHudLockedHidden) {
						root.classList.add('is-cursor-hidden');
					}
				}, CURSOR_HIDE_DELAY_MS);
				showToast('HUD hidden — press H or click image to show', 2200);
			} else {
				root.classList.remove('is-cursor-hidden');
				isHudAutoHidden = false;
				applyHudClasses();
				scheduleAutoHide();
			}
		}

		function setInfoOpen(open) {
			isInfoOpen = Boolean(open);
			if (elInfoPanel) {
				elInfoPanel.hidden = !isInfoOpen;
			}
			if (elInfoToggle) {
				elInfoToggle.classList.toggle('is-active', isInfoOpen);
				elInfoToggle.setAttribute('aria-pressed', isInfoOpen ? 'true' : 'false');
			}
			if (isInfoOpen) {
				renderInfoPanel(getCurrentSlide());
				clearHudTimers();
				isHudAutoHidden = false;
				root.classList.remove('is-cursor-hidden');
				applyHudClasses();
			} else {
				scheduleAutoHide();
			}
		}

		function renderBadges(slide) {
			if (!elBadges) {
				return;
			}
			while (elBadges.firstChild) {
				elBadges.removeChild(elBadges.firstChild);
			}
			if (!slide) {
				return;
			}
			if (slide.rating && slide.rating.label) {
				var rSpan = document.createElement('span');
				rSpan.className = 'pix-badge pix-badge-rating pix-rating-' + slide.rating.slug;
				rSpan.title = slide.rating.name || slide.rating.label;
				rSpan.textContent = slide.rating.label;
				elBadges.appendChild(rSpan);
			}
			if (slide.origin && slide.origin.label) {
				var oSpan = document.createElement('span');
				oSpan.className = 'pix-badge pix-badge-origin pix-origin-' + slide.origin.slug;
				oSpan.title = slide.origin.name || slide.origin.label;
				oSpan.textContent = slide.origin.label;
				elBadges.appendChild(oSpan);
			}
		}

		function renderInfoPanel(slide) {
			if (!elInfoPanel) {
				return;
			}
			while (elInfoPanel.firstChild) {
				elInfoPanel.removeChild(elInfoPanel.firstChild);
			}
			if (!slide) {
				return;
			}

			var heading = document.createElement('h3');
			heading.className = 'pix-ss-info-title';
			heading.textContent = slide.title || 'Untitled';
			elInfoPanel.appendChild(heading);

			var meta = document.createElement('div');
			meta.className = 'pix-ss-info-meta';
			var metaParts = [];
			if (slide.author) {
				metaParts.push(slide.author);
			}
			if (slide.date) {
				metaParts.push(slide.date);
			}
			meta.textContent = metaParts.join(' · ');
			elInfoPanel.appendChild(meta);

			if (slide.dims && slide.dims.width && slide.dims.height) {
				var dimsRow = document.createElement('div');
				dimsRow.className = 'pix-ss-info-row';
				dimsRow.textContent = slide.dims.width + ' × ' + slide.dims.height + (slide.dims.ratio ? ' (' + slide.dims.ratio + ')' : '');
				elInfoPanel.appendChild(dimsRow);
			}

			if (slide.imageCount > 1) {
				var setRow = document.createElement('div');
				setRow.className = 'pix-ss-info-row';
				setRow.textContent = 'Image ' + slide.imageIndex + ' of ' + slide.imageCount + ' in set';
				elInfoPanel.appendChild(setRow);
			}

			if (Array.isArray(slide.tags) && slide.tags.length) {
				var tagWrap = document.createElement('div');
				tagWrap.className = 'pix-ss-info-tags';
				slide.tags.forEach(function (t) {
					var a = document.createElement('a');
					a.className = 'pix-ss-info-tag';
					a.href = t.url || '#';
					a.target = '_blank';
					a.rel = 'noopener noreferrer';
					a.textContent = '#' + t.name;
					tagWrap.appendChild(a);
				});
				elInfoPanel.appendChild(tagWrap);
			}

			if (slide.permalink) {
				var openLink = document.createElement('a');
				openLink.className = 'pix-ss-info-link';
				openLink.href = slide.permalink;
				openLink.target = '_blank';
				openLink.rel = 'noopener noreferrer';
				openLink.textContent = 'Open Artwork Page ↗';
				elInfoPanel.appendChild(openLink);
			}
		}

		function applyBlurState(slide) {
			if (!slide || !elFrame || !elBlurVeil) {
				return;
			}
			var key = slideKey(slide);
			var explicit = isSlideExplicit(slide);
			var needsBlur = Boolean(explicit && sessionMaMode === 'blur' && !revealedKeys[key]);
			var isRevealedWhileBlurMode = Boolean(explicit && sessionMaMode === 'blur' && revealedKeys[key]);

			elFrame.classList.toggle('is-blurred', needsBlur);
			elBlurVeil.hidden = !needsBlur;
			if (elBlurLabel) {
				elBlurLabel.textContent = slide.blurLabel || 'MA · Explicit';
			}
			if (elReblurBtn) {
				elReblurBtn.hidden = !isRevealedWhileBlurMode;
			}
		}

		function preloadNeighbors() {
			if (!order.length) {
				return;
			}
			var offsets = [1, 2, -1];
			offsets.forEach(function (delta) {
				var pos = (orderPos + delta + order.length) % order.length;
				var s = slides[order[pos]];
				if (!s || !s.src || preloaded[s.src]) {
					return;
				}
				preloaded[s.src] = true;
				var img = new Image();
				img.src = s.src;
			});
		}

		function renderCounter() {
			if (!elCounter) {
				return;
			}
			var totalLoaded = order.length;
			if (!totalLoaded) {
				elCounter.textContent = '0 / 0';
				return;
			}
			var hasUnloaded = hasMoreAfter || hasMoreBefore;
			elCounter.textContent = (orderPos + 1) + ' / ' + totalLoaded + (hasUnloaded ? '+' : '');
		}

		function renderSlide() {
			var slide = getCurrentSlide();
			if (!slide) {
				if (elEmpty) {
					elEmpty.hidden = false;
				}
				if (elFrame) {
					elFrame.hidden = true;
					elFrame.classList.remove('is-blurred');
				}
				if (elBlurVeil) {
					elBlurVeil.hidden = true;
				}
				if (elLoader) {
					elLoader.hidden = true;
				}
				if (elReblurBtn) {
					elReblurBtn.hidden = true;
				}
				if (elImg) {
					elImg.setAttribute('src', '');
					elImg.setAttribute('alt', '');
					elImg.classList.remove('is-loading');
				}
				if (elTitle) {
					elTitle.textContent = '';
					elTitle.href = '#';
				}
				if (elFullres) {
					elFullres.href = '#';
				}
				renderBadges(null);
				updateBookmarkUI(false);
				renderCounter();
				setPlaying(false);
				if (hasMoreAfter || hasMoreBefore) {
					fetchNextBatch(false);
				}
				return;
			}

			if (elEmpty) {
				elEmpty.hidden = true;
			}
			if (elFrame) {
				elFrame.hidden = false;
			}
			if (elTitle) {
				elTitle.textContent = slide.title || 'Untitled';
				elTitle.href = slide.permalink || '#';
			}
			if (elFullres) {
				elFullres.href = slide.fullUrl || slide.src || '#';
			}
			renderBadges(slide);
			slide.bookmarked = resolveSlideBookmarked(slide);
			updateBookmarkUI(slide.bookmarked);
			renderCounter();
			applyBlurState(slide);
			if (isInfoOpen) {
				renderInfoPanel(slide);
			}

			if (elImg) {
				var targetSrc = slide.src || slide.fullUrl || '';
				if (elImg.getAttribute('src') !== targetSrc) {
					if (elLoader) {
						elLoader.hidden = false;
					}
					elImg.classList.add('is-loading');
					elImg.setAttribute('alt', slide.title || '');
					elImg.setAttribute('src', targetSrc);
				} else {
					if (elLoader) {
						elLoader.hidden = true;
					}
					elImg.classList.remove('is-loading');
				}
			}

			preloadNeighbors();
			maybePrefetch();
		}

		function setPlaying(play) {
			isPlaying = Boolean(play);
			updatePlayUI();
			if (isPlaying) {
				startTimerLoop();
				scheduleAutoHide();
			} else {
				stopTimerLoop();
				clearHudTimers();
				if (!isHudLockedHidden) {
					isHudAutoHidden = false;
					root.classList.remove('is-cursor-hidden');
					applyHudClasses();
				}
			}
		}

		function advanceSlide(delta, fromAutoplay) {
			if (!order.length) {
				return;
			}
			var nextPos = orderPos + delta;

			if (nextPos >= order.length) {
				if (hasMoreAfter || hasMoreBefore) {
					fetchNextBatch(false);
				}
				if (!isLoop && fromAutoplay) {
					setPlaying(false);
					setProgressRatio(1);
					showToast('End of slideshow', 2200);
					return;
				}
				if (!isLoop && !fromAutoplay) {
					return;
				}
				nextPos = 0;
			} else if (nextPos < 0) {
				if (!isLoop) {
					return;
				}
				nextPos = order.length - 1;
			}

			orderPos = nextPos;
			resetProgress();
			renderSlide();
			if (isPlaying && !fromAutoplay) {
				startTimerLoop();
			}
		}

		function rebuildOrder(shuffle) {
			var prevPos = orderPos;
			var curSlideIdx = order.length ? order[orderPos] : -1;
			var curIncluded = curSlideIdx !== -1 && isSlideIncluded(slides[curSlideIdx]);
			var nextOrder = [];
			for (var i = 0; i < slides.length; i++) {
				if (!isSlideIncluded(slides[i])) {
					continue;
				}
				if (shuffle && curIncluded && i === curSlideIdx) {
					continue;
				}
				nextOrder.push(i);
			}
			if (shuffle) {
				fisherYates(nextOrder);
				if (curIncluded) {
					nextOrder.unshift(curSlideIdx);
					order = nextOrder;
					orderPos = 0;
				} else {
					order = nextOrder;
					orderPos = order.length ? Math.min(prevPos, order.length - 1) : 0;
				}
			} else {
				order = nextOrder;
				if (curIncluded) {
					orderPos = Math.max(0, order.indexOf(curSlideIdx));
				} else {
					orderPos = order.length ? Math.min(prevPos, order.length - 1) : 0;
				}
			}
			renderCounter();
		}

		function integrateNewSlides(newItems) {
			var wasEmpty = order.length === 0;
			var visibleAddedIndices = [];
			newItems.forEach(function (item) {
				var k = slideKey(item);
				if (seenKeys[k]) {
					return;
				}
				seenKeys[k] = true;
				item.bookmarked = resolveSlideBookmarked(item);
				slides.push(item);
				if (isSlideIncluded(item)) {
					visibleAddedIndices.push(slides.length - 1);
				}
			});

			if (!visibleAddedIndices.length) {
				return;
			}

			if (isShuffle) {
				// Splice newly arrived slides randomly into the upcoming tail without disturbing current slide.
				visibleAddedIndices.forEach(function (idx) {
					var minPos = Math.min(orderPos + 1, order.length);
					var insertAt = minPos + Math.floor(Math.random() * (order.length - minPos + 1));
					order.splice(insertAt, 0, idx);
				});
			} else {
				visibleAddedIndices.forEach(function (idx) {
					order.push(idx);
				});
			}

			renderCounter();
			preloadNeighbors();

			if (wasEmpty && order.length > 0 && isOpen) {
				orderPos = 0;
				resetProgress();
				renderSlide();
			}
		}

		function buildRestUrl(offset, perPage) {
			var params = new URLSearchParams();
			params.set('offset', String(offset));
			params.set('per_page', String(perPage));

			['origin', 'rating', 'sort', 's', 'category', 'tag', 'series'].forEach(function (key) {
				if (ctx[key] !== undefined && ctx[key] !== null && String(ctx[key]) !== '') {
					params.set(key, String(ctx[key]));
				}
			});
			['author', 'year', 'monthnum', 'day'].forEach(function (key) {
				var num = parseInt(ctx[key], 10) || 0;
				if (num > 0) {
					params.set(key, String(num));
				}
			});

			var sep = String(cfg.restUrl || '').indexOf('?') === -1 ? '?' : '&';
			return cfg.restUrl + sep + params.toString();
		}

		function fetchNextBatch(forShuffle) {
			if (isFetching || !cfg.restUrl) {
				return;
			}

			var targetOffset = -1;
			var targetPerPage = FETCH_PER_PAGE;
			var fetchingBefore = false;

			if (hasMoreAfter) {
				targetOffset = nextOffset;
			} else if (hasMoreBefore) {
				targetOffset = beforeOffset;
				targetPerPage = Math.min(FETCH_PER_PAGE, initialOffset - beforeOffset);
				fetchingBefore = true;
			}

			if (targetOffset < 0 || targetPerPage <= 0 || fetchedOffsets[String(targetOffset)]) {
				if (fetchingBefore) {
					hasMoreBefore = false;
				} else {
					hasMoreAfter = false;
				}
				renderCounter();
				return;
			}

			isFetching = true;
			fetchedOffsets[String(targetOffset)] = true;
			if (forShuffle) {
				shuffleFetchCount += 1;
			}

			var headers = {};
			if (cfg.nonce) {
				headers['X-WP-Nonce'] = cfg.nonce;
			}

			fetch(buildRestUrl(targetOffset, targetPerPage), {
				method: 'GET',
				credentials: 'same-origin',
				headers: headers
			})
				.then(function (resp) {
					if (!resp.ok) {
						throw new Error('HTTP ' + resp.status);
					}
					return resp.json();
				})
				.then(function (data) {
					isFetching = false;
					if (typeof data.totalPosts === 'number') {
						totalPosts = data.totalPosts;
					}
					if (Array.isArray(data.slides) && data.slides.length) {
						integrateNewSlides(data.slides);
					}

					var returned = parseInt(data.returnedPosts, 10) || 0;
					var newOffset = parseInt(data.nextOffset, 10) || (targetOffset + returned);

					if (fetchingBefore) {
						beforeOffset = newOffset;
						hasMoreBefore = returned > 0 && beforeOffset < initialOffset;
					} else {
						nextOffset = newOffset;
						hasMoreAfter = Boolean(data.hasMore) && nextOffset < totalPosts;
					}

					renderCounter();

					if (isShuffle && (hasMoreAfter || hasMoreBefore) && shuffleFetchCount < SHUFFLE_MAX_BATCHES && isOpen) {
						fetchNextBatch(true);
					}
				})
				.catch(function () {
					isFetching = false;
				});
		}

		function maybePrefetch() {
			if (!hasMoreAfter && !hasMoreBefore) {
				return;
			}
			var remaining = order.length - orderPos - 1;
			if (remaining <= PREFETCH_THRESHOLD) {
				fetchNextBatch(false);
			}
		}

		function toggleShuffle() {
			isShuffle = !isShuffle;
			rebuildOrder(isShuffle);
			updateShuffleUI();
			showToast(isShuffle ? 'Shuffle On' : 'Shuffle Off', 1500);
			if (isShuffle && (hasMoreAfter || hasMoreBefore) && shuffleFetchCount < SHUFFLE_MAX_BATCHES) {
				fetchNextBatch(true);
			}
		}

		function toggleLoop() {
			isLoop = !isLoop;
			writeStorage(STORAGE_LOOP, isLoop);
			updateLoopUI();
			showToast(isLoop ? 'Loop On' : 'Loop Off', 1500);
		}

		function toggleFit() {
			fitMode = fitMode === 'cover' ? 'contain' : 'cover';
			writeStorage(STORAGE_FIT, fitMode);
			updateFitUI();
			showToast(fitMode === 'cover' ? 'Fill Screen' : 'Fit Image', 1400);
		}

		function toggleFullscreen() {
			if (getFullscreenElement()) {
				exitFullscreenSafe();
			} else {
				requestFullscreenSafe(root);
			}
		}

		function setSessionMaMode(nextMode, silent) {
			if (!canViewExplicit) {
				return;
			}
			if (nextMode !== 'hide' && nextMode !== 'blur' && nextMode !== 'show') {
				return;
			}
			var prevMode = sessionMaMode;
			var wasEmpty = order.length === 0;
			if (nextMode === 'blur') {
				revealedKeys = Object.create(null);
			}
			sessionMaMode = nextMode;
			updateMaModeUI();
			rebuildOrder(isShuffle);

			var inclusionChanged = (prevMode === 'hide') !== (nextMode === 'hide');
			if (inclusionChanged || wasEmpty) {
				resetProgress();
				renderSlide();
				if (isPlaying && order.length) {
					startTimerLoop();
				}
				if (!order.length && (hasMoreAfter || hasMoreBefore)) {
					fetchNextBatch(false);
				}
			} else {
				applyBlurState(getCurrentSlide());
			}

			if (!silent) {
				var msg = nextMode === 'hide' ? 'MA+: Hidden' : (nextMode === 'blur' ? 'MA+: Blurred' : 'MA+: Unblurred');
				showToast(msg, 1500);
			}
		}

		function toggleCurrentSlideBlur() {
			var slide = getCurrentSlide();
			if (!slide || !isSlideExplicit(slide) || sessionMaMode !== 'blur') {
				return;
			}
			var k = slideKey(slide);
			if (revealedKeys[k]) {
				delete revealedKeys[k];
			} else {
				revealedKeys[k] = true;
			}
			applyBlurState(slide);
		}

		function toggleBookmark() {
			var slide = getCurrentSlide();
			if (!slide || !cfg.isLoggedIn || !cfg.bookmarkUrl || isBookmarkPending) {
				return;
			}
			var postId = slide.postId;
			var prev = resolveSlideBookmarked(slide);
			var next = !prev;

			isBookmarkPending = true;
			slides.forEach(function (s) {
				if (s.postId === postId) {
					s.bookmarked = next;
				}
			});
			updateBookmarkUI(next);
			if (window.pixBookmarks && typeof window.pixBookmarks.set === 'function') {
				window.pixBookmarks.set(postId, next);
			} else {
				syncPageBookmarkButtons(postId, next);
			}

			var headers = { 'Content-Type': 'application/json' };
			if (cfg.nonce) {
				headers['X-WP-Nonce'] = cfg.nonce;
			}

			fetch(cfg.bookmarkUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: headers,
				body: JSON.stringify({ post_id: postId })
			})
				.then(function (resp) {
					if (!resp.ok) {
						throw new Error('HTTP ' + resp.status);
					}
					return resp.json();
				})
				.then(function (data) {
					isBookmarkPending = false;
					var confirmed = Boolean(data && data.bookmarked);
					slides.forEach(function (s) {
						if (s.postId === postId) {
							s.bookmarked = confirmed;
						}
					});
					var current = getCurrentSlide();
					if (current && current.postId === postId) {
						updateBookmarkUI(confirmed);
					}
					if (window.pixBookmarks && typeof window.pixBookmarks.set === 'function') {
						window.pixBookmarks.set(postId, confirmed);
					} else {
						syncPageBookmarkButtons(postId, confirmed);
					}
					showToast(confirmed ? 'Saved to Bookmarks' : 'Removed from Bookmarks', 1500);
				})
				.catch(function () {
					isBookmarkPending = false;
					slides.forEach(function (s) {
						if (s.postId === postId) {
							s.bookmarked = prev;
						}
					});
					var current = getCurrentSlide();
					if (current && current.postId === postId) {
						updateBookmarkUI(prev);
					}
					if (window.pixBookmarks && typeof window.pixBookmarks.set === 'function') {
						window.pixBookmarks.set(postId, prev);
					} else {
						syncPageBookmarkButtons(postId, prev);
					}
					showToast('Could not update bookmark', 1800);
				});
		}

		function openTrashConfirm() {
			var slide = getCurrentSlide();
			if (!slide || !cfg.canTrash || !cfg.trashUrl || isTrashing || !elConfirm) {
				return;
			}
			wasPlayingBeforeConfirm = isPlaying;
			setPlaying(false);
			pendingTrashSlide = slide;
			if (elConfirmDesc) {
				var t = slide.title || 'Untitled';
				elConfirmDesc.textContent = '“' + t + '” will be moved to WordPress Trash. You can restore it later from WP Admin.';
			}
			isConfirmOpen = true;
			elConfirm.hidden = false;
			if (elConfirmOk) {
				elConfirmOk.disabled = false;
				elConfirmOk.textContent = 'Move to Trash';
				elConfirmOk.focus();
			}
			if (elConfirmCancel) {
				elConfirmCancel.disabled = false;
			}
		}

		function closeTrashConfirm(resumePlay) {
			if (elConfirm) {
				elConfirm.hidden = true;
			}
			isConfirmOpen = false;
			pendingTrashSlide = null;
			if (resumePlay && wasPlayingBeforeConfirm && isOpen && order.length) {
				setPlaying(true);
			}
		}

		function confirmTrash() {
			if (!pendingTrashSlide || isTrashing || !cfg.trashUrl) {
				return;
			}
			var target = pendingTrashSlide;
			var targetPostId = target.postId;
			var prevPos = orderPos;
			isTrashing = true;
			if (elConfirmOk) {
				elConfirmOk.disabled = true;
				elConfirmOk.textContent = 'Moving…';
			}
			if (elConfirmCancel) {
				elConfirmCancel.disabled = true;
			}

			var headers = { 'Content-Type': 'application/json' };
			if (cfg.nonce) {
				headers['X-WP-Nonce'] = cfg.nonce;
			}

			fetch(cfg.trashUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: headers,
				body: JSON.stringify({ post_id: targetPostId })
			})
				.then(function (resp) {
					if (!resp.ok) {
						throw new Error('HTTP ' + resp.status);
					}
					return resp.json();
				})
				.then(function () {
					isTrashing = false;
					slides = slides.filter(function (s) {
						if (s.postId === targetPostId) {
							delete seenKeys[slideKey(s)];
							return false;
						}
						return true;
					});
					totalPosts = Math.max(0, totalPosts - 1);
					nextOffset = Math.max(0, nextOffset - 1);

					order = [];
					orderPos = prevPos;
					rebuildOrder(isShuffle);
					if (order.length && orderPos >= order.length) {
						orderPos = order.length - 1;
					}

					var shouldResume = wasPlayingBeforeConfirm;
					closeTrashConfirm(false);

					window.dispatchEvent(new CustomEvent('pix:artwork-trashed', { detail: { postId: targetPostId } }));
					showToast('Moved to Trash', 1800);

					if (order.length) {
						resetProgress();
						renderSlide();
						if (shouldResume) {
							setPlaying(true);
						}
					} else if (hasMoreAfter || hasMoreBefore) {
						fetchNextBatch(false);
					} else {
						closeSlideshow();
					}
				})
				.catch(function () {
					isTrashing = false;
					closeTrashConfirm(true);
					showToast('Could not move artwork to Trash', 2200);
				});
		}

		function openSlideshow() {
			if (!slides.length || isOpen) {
				return;
			}
			lastFocusedEl = document.activeElement;
			isOpen = true;
			sessionMaMode = defaultMaMode;
			revealedKeys = Object.create(null);
			orderPos = 0;
			isHudLockedHidden = false;
			isHudAutoHidden = false;
			isInfoOpen = false;
			if (elInfoPanel) {
				elInfoPanel.hidden = true;
			}
			if (elInfoToggle) {
				elInfoToggle.classList.remove('is-active');
				elInfoToggle.setAttribute('aria-pressed', 'false');
			}
			root.classList.remove('is-cursor-hidden');
			root.hidden = false;
			document.body.style.overflow = 'hidden';

			updateMaModeUI();
			rebuildOrder(isShuffle);
			applyHudClasses();
			updateFitUI();
			updateLoopUI();
			updateShuffleUI();
			updateFullscreenUI();
			resetProgress();
			renderSlide();
			if (order.length) {
				setPlaying(true);
			}

			if (hasMoreAfter) {
				fetchNextBatch(false);
			}
			requestFullscreenSafe(root);
		}

		function closeSlideshow() {
			if (!isOpen) {
				return;
			}
			closeTrashConfirm(false);
			isOpen = false;
			setPlaying(false);
			clearHudTimers();
			root.classList.remove('is-cursor-hidden', 'is-hud-locked-hidden', 'is-hud-auto-hidden');
			root.hidden = true;
			document.body.style.overflow = '';
			if (elImg) {
				elImg.setAttribute('src', '');
			}
			exitFullscreenSafe();
			if (lastFocusedEl && typeof lastFocusedEl.focus === 'function') {
				try {
					lastFocusedEl.focus();
				} catch (e) {
					// Ignore focus restore issues.
				}
			}
		}

		// Image load handlers.
		if (elImg) {
			elImg.addEventListener('load', function () {
				elImg.classList.remove('is-loading');
				if (elLoader) {
					elLoader.hidden = true;
				}
			});
			elImg.addEventListener('error', function () {
				elImg.classList.remove('is-loading');
				if (elLoader) {
					elLoader.hidden = true;
				}
			});
		}

		// Delegated trigger handler so dynamically swapped filter bars keep working.
		document.addEventListener('click', function (e) {
			if (e.target.closest('[data-pix-slideshow-trigger]')) {
				openSlideshow();
			}
		});

		// Controls.
		if (elTrashBtn) {
			elTrashBtn.addEventListener('click', function (e) {
				e.stopPropagation();
				openTrashConfirm();
			});
		}
		if (elConfirmCancel) {
			elConfirmCancel.addEventListener('click', function () {
				closeTrashConfirm(true);
			});
		}
		if (elConfirmOk) {
			elConfirmOk.addEventListener('click', confirmTrash);
		}
		if (elConfirm) {
			elConfirm.addEventListener('click', function (e) {
				if (e.target === elConfirm && !isTrashing) {
					closeTrashConfirm(true);
				}
			});
		}
		if (elClose) {
			elClose.addEventListener('click', closeSlideshow);
		}
		if (elPlay) {
			elPlay.addEventListener('click', function () {
				setPlaying(!isPlaying);
			});
		}
		elPrevBtns.forEach(function (btn) {
			btn.addEventListener('click', function (e) {
				e.stopPropagation();
				advanceSlide(-1, false);
				wakeAutoHud();
			});
		});
		elNextBtns.forEach(function (btn) {
			btn.addEventListener('click', function (e) {
				e.stopPropagation();
				advanceSlide(1, false);
				wakeAutoHud();
			});
		});
		if (elInterval) {
			elInterval.addEventListener('change', function () {
				var val = parseInt(elInterval.value, 10);
				if (VALID_INTERVALS.indexOf(val) !== -1) {
					intervalSec = val;
					writeStorage(STORAGE_INTERVAL, val);
					resetProgress();
					if (isPlaying) {
						startTimerLoop();
					}
					showToast('Interval: ' + val + 's', 1300);
				}
			});
		}
		if (elShuffle) {
			elShuffle.addEventListener('click', toggleShuffle);
		}
		if (elLoop) {
			elLoop.addEventListener('click', toggleLoop);
		}
		if (elFit) {
			elFit.addEventListener('click', toggleFit);
		}
		if (elFullscreen) {
			elFullscreen.addEventListener('click', toggleFullscreen);
		}
		if (elHudToggle) {
			elHudToggle.addEventListener('click', function () {
				setHudLockedHidden(!isHudLockedHidden);
			});
		}
		if (elInfoToggle) {
			elInfoToggle.addEventListener('click', function () {
				setInfoOpen(!isInfoOpen);
			});
		}
		if (elBookmark) {
			elBookmark.addEventListener('click', toggleBookmark);
		}
		elMaModeBtns.forEach(function (btn) {
			btn.addEventListener('click', function () {
				setSessionMaMode(btn.getAttribute('data-pix-ss-ma-mode'), false);
				btn.blur();
			});
		});
		elEmptyMaBtns.forEach(function (btn) {
			btn.addEventListener('click', function (e) {
				e.stopPropagation();
				setSessionMaMode(btn.getAttribute('data-pix-ss-empty-ma-mode'), false);
			});
		});
		if (elReblurBtn) {
			elReblurBtn.addEventListener('click', function () {
				toggleCurrentSlideBlur();
			});
		}
		if (elUnblurBtn) {
			elUnblurBtn.addEventListener('click', function (e) {
				e.stopPropagation();
				toggleCurrentSlideBlur();
			});
		}

		// Stage click & touch swipe.
		if (elStage) {
			elStage.addEventListener('click', function (e) {
				if (e.target.closest('[data-pix-ss-unblur-btn]') || e.target.closest('[data-pix-ss-prev]') || e.target.closest('[data-pix-ss-next]') || e.target.closest('[data-pix-ss-empty]')) {
					return;
				}
				if (isHudLockedHidden) {
					setHudLockedHidden(false);
					return;
				}
				if (isInfoOpen) {
					setInfoOpen(false);
					return;
				}
				if (isHudAutoHidden) {
					wakeAutoHud();
				}
			});

			elStage.addEventListener('touchstart', function (e) {
				if (!e.touches || e.touches.length !== 1) {
					return;
				}
				touchStartX = e.touches[0].clientX;
				touchStartY = e.touches[0].clientY;
			}, { passive: true });

			elStage.addEventListener('touchend', function (e) {
				if (touchStartX === null || !e.changedTouches || !e.changedTouches.length) {
					return;
				}
				var dx = e.changedTouches[0].clientX - touchStartX;
				var dy = e.changedTouches[0].clientY - touchStartY;
				touchStartX = null;
				touchStartY = null;
				if (Math.abs(dx) >= 48 && Math.abs(dx) > Math.abs(dy)) {
					if (dx < 0) {
						advanceSlide(1, false);
					} else {
						advanceSlide(-1, false);
					}
				}
			}, { passive: true });
		}

		// Hovering over HUD keeps it visible during auto-hide.
		elHudRegions.forEach(function (region) {
			region.addEventListener('mouseenter', function () {
				isPointerOverHud = true;
				window.clearTimeout(autoHideTimer);
			});
			region.addEventListener('mouseleave', function () {
				isPointerOverHud = false;
				scheduleAutoHide();
			});
		});

		// Mouse move wakes auto-hidden HUD (ignored while HUD is locked hidden).
		root.addEventListener('mousemove', wakeAutoHud, { passive: true });
		root.addEventListener('pointermove', wakeAutoHud, { passive: true });

		// Fullscreen state sync.
		document.addEventListener('fullscreenchange', updateFullscreenUI);
		document.addEventListener('webkitfullscreenchange', updateFullscreenUI);

		// Auto-pause when tab is hidden.
		document.addEventListener('visibilitychange', function () {
			if (!isOpen) {
				return;
			}
			if (document.hidden) {
				wasPlayingBeforeHidden = isPlaying;
				if (isPlaying) {
					stopTimerLoop();
				}
			} else if (wasPlayingBeforeHidden && isPlaying) {
				startTimerLoop();
			}
		});

		// Keyboard shortcuts while slideshow is open.
		document.addEventListener('keydown', function (event) {
			if (!isOpen) {
				return;
			}
			if (event.metaKey || event.ctrlKey || event.altKey) {
				return;
			}
			var target = event.target;
			if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT' || target.isContentEditable)) {
				if (event.key !== 'Escape') {
					return;
				}
			}

			var key = event.key;
			if (isConfirmOpen) {
				if (key === 'Escape') {
					event.preventDefault();
					if (!isTrashing) {
						closeTrashConfirm(true);
					}
				} else if (key === 'Enter') {
					event.preventDefault();
					confirmTrash();
				}
				return;
			}
			if (key === 'Escape') {
				event.preventDefault();
				if (getFullscreenElement()) {
					exitFullscreenSafe();
				} else {
					closeSlideshow();
				}
			} else if (key === 'Delete') {
				if (cfg.canTrash) {
					event.preventDefault();
					openTrashConfirm();
				}
			} else if (key === ' ') {
				event.preventDefault();
				setPlaying(!isPlaying);
			} else if (key === 'ArrowRight') {
				event.preventDefault();
				advanceSlide(1, false);
			} else if (key === 'ArrowLeft') {
				event.preventDefault();
				advanceSlide(-1, false);
			} else if (key === 'h' || key === 'H') {
				event.preventDefault();
				setHudLockedHidden(!isHudLockedHidden);
			} else if (key === 'f' || key === 'F') {
				event.preventDefault();
				toggleFullscreen();
			} else if (key === 's' || key === 'S') {
				event.preventDefault();
				toggleShuffle();
			} else if (key === 'l' || key === 'L') {
				event.preventDefault();
				toggleLoop();
			} else if (key === 'z' || key === 'Z') {
				event.preventDefault();
				toggleFit();
			} else if (key === 'i' || key === 'I') {
				event.preventDefault();
				setInfoOpen(!isInfoOpen);
			} else if (key === 'b' || key === 'B') {
				if (cfg.isLoggedIn) {
					event.preventDefault();
					toggleBookmark();
				}
			} else if (key === 'm' || key === 'M') {
				if (canViewExplicit) {
					event.preventDefault();
					var nextCycle = sessionMaMode === 'blur' ? 'show' : (sessionMaMode === 'show' ? 'hide' : 'blur');
					setSessionMaMode(nextCycle, false);
				}
			} else if (key === 'u' || key === 'U') {
				event.preventDefault();
				toggleCurrentSlideBlur();
			}
		});
	});
})();
