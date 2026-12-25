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

		// Lightbox setup on single artwork pages.
		var lightbox = document.getElementById('pix-lightbox');
		var lbImg = document.getElementById('pix-lightbox-img');
		var lbCounter = document.getElementById('pix-lightbox-counter');
		var lbClose = lightbox ? lightbox.querySelector('[data-pix-lightbox-close]') : null;
		var lbPrev = lightbox ? lightbox.querySelector('[data-pix-lightbox-prev]') : null;
		var lbNext = lightbox ? lightbox.querySelector('[data-pix-lightbox-next]') : null;

		if (!lightbox || !lbImg) {
			return;
		}

		var stageImages = Array.prototype.slice.call(
			document.querySelectorAll('.pix-stage-img, .pix-stage-content img')
		);
		if (!stageImages.length) {
			return;
		}

		var activeIndex = 0;

		function getSrc(img) {
			return img.getAttribute('data-lightbox-src') || img.currentSrc || img.getAttribute('src') || '';
		}

		function showImage(index) {
			if (!stageImages.length) {
				return;
			}
			activeIndex = (index + stageImages.length) % stageImages.length;
			var target = stageImages[activeIndex];
			lbImg.setAttribute('src', getSrc(target));
			lbImg.setAttribute('alt', target.getAttribute('alt') || '');
			if (lbCounter) {
				lbCounter.textContent = (activeIndex + 1) + ' / ' + stageImages.length;
				lbCounter.style.display = stageImages.length > 1 ? 'block' : 'none';
			}
			if (lbPrev) {
				lbPrev.style.display = stageImages.length > 1 ? 'inline-flex' : 'none';
			}
			if (lbNext) {
				lbNext.style.display = stageImages.length > 1 ? 'inline-flex' : 'none';
			}
		}

		function openLightbox(index) {
			showImage(index);
			lightbox.hidden = false;
			document.body.style.overflow = 'hidden';
		}

		function closeLightbox() {
			lightbox.hidden = true;
			lbImg.setAttribute('src', '');
			document.body.style.overflow = '';
		}

		stageImages.forEach(function (img, idx) {
			img.addEventListener('click', function (event) {
				// Never open lightbox while an MA image is still blurred.
				var blurWrap = img.closest('.pix-blur-wrap');
				if (blurWrap && blurWrap.classList.contains('is-blurred')) {
					return;
				}
				event.preventDefault();
				openLightbox(idx);
			});
		});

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
			if (event.target === lightbox) {
				closeLightbox();
			}
		});

		document.addEventListener('keydown', function (event) {
			if (lightbox.hidden) {
				return;
			}
			if (event.key === 'Escape') {
				closeLightbox();
			} else if (event.key === 'ArrowLeft' && stageImages.length > 1) {
				showImage(activeIndex - 1);
			} else if (event.key === 'ArrowRight' && stageImages.length > 1) {
				showImage(activeIndex + 1);
			}
		});
	});
})();
