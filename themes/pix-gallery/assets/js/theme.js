/* Pix Gallery theme interactions: System/Light/Dark mode switcher & Full-screen Lightbox */
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var mediaQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
		var themeButtons = Array.prototype.slice.call(document.querySelectorAll('.pix-theme-opt[data-theme-value]'));

		function getSavedPref() {
			try {
				var saved = localStorage.getItem('pix-theme');
				if (saved === 'light' || saved === 'dark' || saved === 'system') {
					return saved;
				}
			} catch (e) {
				// Ignore storage errors in private browsing.
			}
			return 'system';
		}

		function resolveTheme(pref) {
			if (pref === 'light' || pref === 'dark') {
				return pref;
			}
			return mediaQuery && mediaQuery.matches ? 'dark' : 'light';
		}

		function applyThemePref(pref, persist) {
			var valid = pref === 'light' || pref === 'dark' || pref === 'system' ? pref : 'system';
			var resolved = resolveTheme(valid);

			document.documentElement.setAttribute('data-theme-pref', valid);
			document.documentElement.setAttribute('data-theme', resolved);

			if (persist) {
				try {
					localStorage.setItem('pix-theme', valid);
				} catch (e) {
					// Ignore storage errors in private browsing.
				}
			}

			themeButtons.forEach(function (btn) {
				var isActive = btn.getAttribute('data-theme-value') === valid;
				btn.classList.toggle('is-active', isActive);
				btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
			});
		}

		applyThemePref(getSavedPref(), false);

		themeButtons.forEach(function (btn) {
			btn.addEventListener('click', function () {
				applyThemePref(btn.getAttribute('data-theme-value') || 'system', true);
			});
		});

		if (mediaQuery) {
			var onSystemChange = function () {
				if (getSavedPref() === 'system') {
					applyThemePref('system', false);
				}
			};
			if (typeof mediaQuery.addEventListener === 'function') {
				mediaQuery.addEventListener('change', onSystemChange);
			} else if (typeof mediaQuery.addListener === 'function') {
				mediaQuery.addListener(onSystemChange);
			}
		}

		// Single-artwork keyboard shortcuts (←/→ prev/next artwork, B bookmark).
		document.addEventListener('keydown', function (event) {
			if (document.querySelector('[data-pix-review-app]')) {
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
			var ss = document.getElementById('pix-slideshow');
			if (ss && !ss.hidden) {
				return;
			}
			if (event.key === 'ArrowLeft') {
				var prevLink = document.querySelector('.pix-post-nav a[rel="prev"]');
				if (prevLink && prevLink.href) {
					window.location.href = prevLink.href;
				}
			} else if (event.key === 'ArrowRight') {
				var nextLink = document.querySelector('.pix-post-nav a[rel="next"]');
				if (nextLink && nextLink.href) {
					window.location.href = nextLink.href;
				}
			} else if (event.key === 'b' || event.key === 'B') {
				var bmBtn = document.querySelector('.pix-sidebar-card .pix-bookmark-btn[data-pix-bookmark-post]');
				if (bmBtn) {
					bmBtn.click();
				}
			}
		});

		// Lightbox setup on single artwork pages.
		var lightbox = document.getElementById('pix-lightbox');
		var lbImg = document.getElementById('pix-lightbox-img');
		var lbCounter = document.getElementById('pix-lightbox-counter');
		var lbStage = lightbox ? lightbox.querySelector('[data-pix-lightbox-stage]') : null;
		var lbZoom = lightbox ? lightbox.querySelector('[data-pix-lightbox-zoom]') : null;
		var lbOpen = lightbox ? lightbox.querySelector('[data-pix-lightbox-open]') : null;
		var lbClose = lightbox ? lightbox.querySelector('[data-pix-lightbox-close]') : null;
		var lbPrev = lightbox ? lightbox.querySelector('[data-pix-lightbox-prev]') : null;
		var lbNext = lightbox ? lightbox.querySelector('[data-pix-lightbox-next]') : null;

		if (!lightbox || !lbImg) {
			return;
		}

		var stageImages = Array.prototype.slice.call(
			document.querySelectorAll('.pix-stage-img, .pix-stage-content img')
		);
		var customItems = null;
		var activeIndex = 0;
		var isZoomed = false;

		function getCurrentItems() {
			if (customItems && customItems.length) {
				return customItems;
			}
			return stageImages.map(function (img) {
				return {
					src: img.getAttribute('data-lightbox-src') || img.currentSrc || img.getAttribute('src') || '',
					alt: img.getAttribute('alt') || ''
				};
			});
		}

		function setZoom(zoomed) {
			isZoomed = Boolean(zoomed);
			lightbox.classList.toggle('is-zoomed', isZoomed);
			if (lbZoom) {
				lbZoom.setAttribute('aria-pressed', isZoomed ? 'true' : 'false');
				lbZoom.textContent = isZoomed ? 'Fit' : 'Zoom 1×';
			}
			if (lbStage && !isZoomed) {
				lbStage.scrollTop = 0;
				lbStage.scrollLeft = 0;
			}
		}

		function showImage(index) {
			var items = getCurrentItems();
			if (!items.length) {
				return;
			}
			setZoom(false);
			activeIndex = (index + items.length) % items.length;
			var target = items[activeIndex];
			var src = target.src || '';
			lbImg.setAttribute('src', src);
			lbImg.setAttribute('alt', target.alt || '');
			if (lbOpen) {
				lbOpen.setAttribute('href', src || '#');
			}
			if (lbCounter) {
				lbCounter.textContent = (activeIndex + 1) + ' / ' + items.length;
				lbCounter.style.display = items.length > 1 ? 'block' : 'none';
			}
			if (lbPrev) {
				lbPrev.style.display = items.length > 1 ? 'inline-flex' : 'none';
			}
			if (lbNext) {
				lbNext.style.display = items.length > 1 ? 'inline-flex' : 'none';
			}
		}

		function openLightbox(index, items) {
			customItems = Array.isArray(items) && items.length ? items : null;
			showImage(index || 0);
			lightbox.hidden = false;
			document.body.style.overflow = 'hidden';
		}

		function closeLightbox() {
			setZoom(false);
			lightbox.hidden = true;
			lbImg.setAttribute('src', '');
			customItems = null;
			document.body.style.overflow = '';
		}

		window.pixThemeLightbox = {
			open: function (items, startIndex) {
				if (Array.isArray(items) && items.length) {
					openLightbox(startIndex || 0, items);
				}
			},
			close: closeLightbox
		};

		stageImages.forEach(function (img, idx) {
			img.addEventListener('click', function (event) {
				// Never open lightbox while an MA image is still blurred.
				var blurWrap = img.closest('.pix-blur-wrap');
				if (blurWrap && blurWrap.classList.contains('is-blurred')) {
					return;
				}
				event.preventDefault();
				openLightbox(idx, null);
			});
		});

		lbImg.addEventListener('click', function (e) {
			e.stopPropagation();
			setZoom(!isZoomed);
		});

		if (lbZoom) {
			lbZoom.addEventListener('click', function (e) {
				e.stopPropagation();
				setZoom(!isZoomed);
			});
		}

		if (lbClose) {
			lbClose.addEventListener('click', closeLightbox);
		}
		if (lbPrev) {
			lbPrev.addEventListener('click', function (e) {
				e.stopPropagation();
				showImage(activeIndex - 1);
			});
		}
		if (lbNext) {
			lbNext.addEventListener('click', function (e) {
				e.stopPropagation();
				showImage(activeIndex + 1);
			});
		}

		lightbox.addEventListener('click', function (event) {
			if (event.target === lightbox || event.target === lbStage) {
				closeLightbox();
			}
		});

		document.addEventListener('keydown', function (event) {
			if (lightbox.hidden) {
				return;
			}
			var items = getCurrentItems();
			if (event.key === 'Escape') {
				closeLightbox();
			} else if (event.key === 'z' || event.key === 'Z') {
				setZoom(!isZoomed);
			} else if (event.key === 'ArrowLeft' && items.length > 1) {
				showImage(activeIndex - 1);
			} else if (event.key === 'ArrowRight' && items.length > 1) {
				showImage(activeIndex + 1);
			}
		});
	});
})();
