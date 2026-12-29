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
			var fallback = window.pixThemeConfig && window.pixThemeConfig.defaultThemeMode;
			if (fallback === 'light' || fallback === 'dark' || fallback === 'system') {
				return fallback;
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

		var themeCfg = window.pixThemeConfig || {};

		// Header MA+ Hide / Blur / Show switcher.
		var maSwitcher = document.querySelector('[data-pix-ma-switcher]');
		if (maSwitcher && themeCfg.maModeUrl) {
			var maButtons = Array.prototype.slice.call(maSwitcher.querySelectorAll('[data-pix-ma-mode]'));
			maButtons.forEach(function (btn) {
				btn.addEventListener('click', function () {
					if (btn.classList.contains('is-active') || maSwitcher.classList.contains('is-saving')) {
						return;
					}
					var mode = btn.getAttribute('data-pix-ma-mode');
					if (!mode) {
						return;
					}
					maSwitcher.classList.add('is-saving');
					maButtons.forEach(function (b) { b.disabled = true; });
					var headers = { 'Content-Type': 'application/json' };
					if (themeCfg.nonce) {
						headers['X-WP-Nonce'] = themeCfg.nonce;
					}
					fetch(themeCfg.maModeUrl, {
						method: 'POST',
						credentials: 'same-origin',
						headers: headers,
						body: JSON.stringify({ ma_mode: mode })
					})
						.then(function (resp) {
							if (!resp.ok) {
								throw new Error('HTTP ' + resp.status);
							}
							return resp.json();
						})
						.then(function () {
							maButtons.forEach(function (b) {
								var active = b.getAttribute('data-pix-ma-mode') === mode;
								b.classList.toggle('is-active', active);
								b.setAttribute('aria-pressed', active ? 'true' : 'false');
							});
							try {
								sessionStorage.removeItem('pix_gallery_filter_cache_v1');
							} catch (e) {
								// Ignore storage errors in private browsing.
							}
							window.location.reload();
						})
						.catch(function (err) {
							maSwitcher.classList.remove('is-saving');
							maButtons.forEach(function (b) { b.disabled = false; });
							if (window.console && typeof window.console.error === 'function') {
								window.console.error('Failed to update MA+ display mode:', err);
							}
						});
				});
			});
		}

		function trashPost(postId) {
			if (!themeCfg.canTrash || !themeCfg.trashUrl || !postId) {
				return Promise.reject(new Error('Trash unavailable'));
			}
			var headers = { 'Content-Type': 'application/json' };
			if (themeCfg.nonce) {
				headers['X-WP-Nonce'] = themeCfg.nonce;
			}
			return fetch(themeCfg.trashUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: headers,
				body: JSON.stringify({ post_id: postId })
			}).then(function (resp) {
				if (!resp.ok) {
					throw new Error('HTTP ' + resp.status);
				}
				return resp.json();
			});
		}

		// Single-artwork sidebar Move to Trash button.
		var singleTrashBtn = document.querySelector('[data-pix-single-trash]');
		if (singleTrashBtn) {
			singleTrashBtn.addEventListener('click', function () {
				var postId = parseInt(singleTrashBtn.getAttribute('data-post-id'), 10);
				var title = singleTrashBtn.getAttribute('data-post-title') || 'this artwork';
				var redirectUrl = singleTrashBtn.getAttribute('data-redirect-url') || themeCfg.homeUrl || '/';
				if (!postId || !window.confirm('Move "' + title + '" to Trash? You can restore it later from WordPress Trash.')) {
					return;
				}
				var labelSpan = singleTrashBtn.querySelector('span');
				var origLabel = labelSpan ? labelSpan.textContent : 'Move to Trash';
				singleTrashBtn.disabled = true;
				if (labelSpan) {
					labelSpan.textContent = 'Moving…';
				}
				trashPost(postId)
					.then(function () {
						window.location.href = redirectUrl;
					})
					.catch(function () {
						singleTrashBtn.disabled = false;
						if (labelSpan) {
							labelSpan.textContent = origLabel;
						}
						window.alert('Could not move artwork to Trash.');
					});
			});
		}

		// Lightbox setup on single artwork pages.
		var lightbox = document.getElementById('pix-lightbox');
		var lbImg = document.getElementById('pix-lightbox-img');
		var lbCounter = document.getElementById('pix-lightbox-counter');
		var lbStage = lightbox ? lightbox.querySelector('[data-pix-lightbox-stage]') : null;
		var lbZoom = lightbox ? lightbox.querySelector('[data-pix-lightbox-zoom]') : null;
		var lbOpen = lightbox ? lightbox.querySelector('[data-pix-lightbox-open]') : null;
		var lbTrash = lightbox ? lightbox.querySelector('[data-pix-lightbox-trash]') : null;
		var lbConfirm = lightbox ? lightbox.querySelector('[data-pix-lb-confirm]') : null;
		var lbConfirmDesc = lightbox ? lightbox.querySelector('[data-pix-lb-confirm-desc]') : null;
		var lbConfirmCancel = lightbox ? lightbox.querySelector('[data-pix-lb-confirm-cancel]') : null;
		var lbConfirmOk = lightbox ? lightbox.querySelector('[data-pix-lb-confirm-ok]') : null;
		var lbClose = lightbox ? lightbox.querySelector('[data-pix-lightbox-close]') : null;
		var lbPrev = lightbox ? lightbox.querySelector('[data-pix-lightbox-prev]') : null;
		var lbNext = lightbox ? lightbox.querySelector('[data-pix-lightbox-next]') : null;

		if (!lightbox || !lbImg) {
			return;
		}

		var singleArticle = document.querySelector('[data-pix-single-post-id]');
		var isLbConfirmOpen = false;
		var isLbTrashing = false;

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

		function closeLbConfirm() {
			if (lbConfirm) {
				lbConfirm.hidden = true;
			}
			isLbConfirmOpen = false;
		}

		function openLbConfirm() {
			if (!singleArticle || !lbConfirm || !themeCfg.canTrash || isLbTrashing) {
				return;
			}
			var title = singleArticle.getAttribute('data-pix-single-title') || 'Untitled';
			if (lbConfirmDesc) {
				lbConfirmDesc.textContent = '“' + title + '” will be moved to WordPress Trash. You can restore it later from WP Admin.';
			}
			if (lbConfirmOk) {
				lbConfirmOk.disabled = false;
				lbConfirmOk.textContent = 'Move to Trash';
			}
			if (lbConfirmCancel) {
				lbConfirmCancel.disabled = false;
			}
			isLbConfirmOpen = true;
			lbConfirm.hidden = false;
			if (lbConfirmOk) {
				lbConfirmOk.focus();
			}
		}

		function confirmLbTrash() {
			if (!singleArticle || isLbTrashing) {
				return;
			}
			var postId = parseInt(singleArticle.getAttribute('data-pix-single-post-id'), 10);
			var redirectUrl = singleArticle.getAttribute('data-pix-single-trash-redirect') || themeCfg.homeUrl || '/';
			if (!postId) {
				return;
			}
			isLbTrashing = true;
			if (lbConfirmOk) {
				lbConfirmOk.disabled = true;
				lbConfirmOk.textContent = 'Moving…';
			}
			if (lbConfirmCancel) {
				lbConfirmCancel.disabled = true;
			}
			trashPost(postId)
				.then(function () {
					window.location.href = redirectUrl;
				})
				.catch(function () {
					isLbTrashing = false;
					closeLbConfirm();
					window.alert('Could not move artwork to Trash.');
				});
		}

		function openLightbox(index, items) {
			customItems = Array.isArray(items) && items.length ? items : null;
			if (lbTrash) {
				lbTrash.hidden = !(!customItems && singleArticle && themeCfg.canTrash);
			}
			closeLbConfirm();
			showImage(index || 0);
			lightbox.hidden = false;
			document.body.style.overflow = 'hidden';
		}

		function closeLightbox() {
			closeLbConfirm();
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

		if (lbTrash) {
			lbTrash.addEventListener('click', function (e) {
				e.stopPropagation();
				openLbConfirm();
			});
		}
		if (lbConfirmCancel) {
			lbConfirmCancel.addEventListener('click', closeLbConfirm);
		}
		if (lbConfirmOk) {
			lbConfirmOk.addEventListener('click', confirmLbTrash);
		}
		if (lbConfirm) {
			lbConfirm.addEventListener('click', function (e) {
				if (e.target === lbConfirm && !isLbTrashing) {
					closeLbConfirm();
				}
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
			if (isLbConfirmOpen) {
				if (event.key === 'Escape') {
					event.preventDefault();
					if (!isLbTrashing) {
						closeLbConfirm();
					}
				} else if (event.key === 'Enter') {
					event.preventDefault();
					confirmLbTrash();
				}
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

	// Gallery Layout (Grid / Masonry) & Card Density (Compact / Cozy / Large) controller.
	(function initGalleryLayoutController() {
		var masonryRaf = 0;
		var masonryObserver = null;

		function getLayout() {
			try {
				var saved = localStorage.getItem('pix-layout');
				if (saved === 'grid' || saved === 'masonry') {
					return saved;
				}
			} catch (e) {
				// Ignore storage errors.
			}
			var attr = document.documentElement.getAttribute('data-gallery-layout');
			return attr === 'masonry' ? 'masonry' : 'grid';
		}

		function getDensity() {
			try {
				var saved = localStorage.getItem('pix-density');
				if (saved === 'compact' || saved === 'cozy' || saved === 'large') {
					return saved;
				}
			} catch (e) {
				// Ignore storage errors.
			}
			var attr = document.documentElement.getAttribute('data-gallery-density');
			return (attr === 'compact' || attr === 'large') ? attr : 'cozy';
		}

		function syncButtons() {
			var layout = getLayout();
			var density = getDensity();
			Array.prototype.slice.call(document.querySelectorAll('[data-pix-layout]')).forEach(function (btn) {
				var active = btn.getAttribute('data-pix-layout') === layout;
				btn.classList.toggle('is-active', active);
				btn.setAttribute('aria-pressed', active ? 'true' : 'false');
			});
			Array.prototype.slice.call(document.querySelectorAll('[data-pix-density]')).forEach(function (btn) {
				var active = btn.getAttribute('data-pix-density') === density;
				btn.classList.toggle('is-active', active);
				btn.setAttribute('aria-pressed', active ? 'true' : 'false');
			});
		}

		function syncImages(root, layout) {
			var scope = root && root.querySelectorAll ? root : document;
			var imgs = Array.prototype.slice.call(scope.querySelectorAll('.pix-card-img[data-pix-masonry-src]'));
			imgs.forEach(function (img) {
				if (layout === 'masonry') {
					var mSrc = img.getAttribute('data-pix-masonry-src');
					var mSset = img.getAttribute('data-pix-masonry-srcset');
					if (mSrc && img.getAttribute('src') !== mSrc) {
						img.setAttribute('src', mSrc);
					}
					if (mSset) {
						img.setAttribute('srcset', mSset);
					} else if (mSrc) {
						img.removeAttribute('srcset');
					}
				} else {
					var gSrc = img.getAttribute('data-pix-grid-src');
					var gSset = img.getAttribute('data-pix-grid-srcset');
					if (gSrc && img.getAttribute('src') !== gSrc) {
						img.setAttribute('src', gSrc);
					}
					if (gSset) {
						img.setAttribute('srcset', gSset);
					}
				}
			});
		}

		function layoutGridMasonry(grid) {
			if (!grid) {
				return;
			}
			var isMasonry = document.documentElement.getAttribute('data-gallery-layout') === 'masonry';
			var cards = Array.prototype.slice.call(grid.children).filter(function (el) {
				return el.classList && el.classList.contains('pix-card');
			});
			if (!isMasonry) {
				cards.forEach(function (card) {
					card.style.gridRowEnd = '';
				});
				return;
			}
			var styles = window.getComputedStyle(grid);
			var rowHeight = parseFloat(styles.gridAutoRows) || 4;
			var gap = parseFloat(styles.columnGap) || parseFloat(styles.gap) || 16;
			cards.forEach(function (card) {
				var rect = card.getBoundingClientRect();
				if (rect.height > 0) {
					var span = Math.ceil((rect.height + gap) / rowHeight);
					card.style.gridRowEnd = 'span ' + span;
				}
			});
		}

		function scheduleMasonryLayout() {
			if (masonryRaf) {
				return;
			}
			masonryRaf = window.requestAnimationFrame(function () {
				masonryRaf = 0;
				Array.prototype.slice.call(document.querySelectorAll('.pix-grid')).forEach(layoutGridMasonry);
			});
		}

		function observeGrids() {
			if (typeof ResizeObserver === 'undefined') {
				return;
			}
			if (masonryObserver) {
				masonryObserver.disconnect();
			}
			masonryObserver = new ResizeObserver(function () {
				scheduleMasonryLayout();
			});
			Array.prototype.slice.call(document.querySelectorAll('.pix-grid')).forEach(function (grid) {
				masonryObserver.observe(grid);
			});
		}

		function applyLayout(layout, persist) {
			var valid = layout === 'masonry' ? 'masonry' : 'grid';
			document.documentElement.setAttribute('data-gallery-layout', valid);
			if (persist) {
				try {
					localStorage.setItem('pix-layout', valid);
				} catch (e) {
					// Ignore storage errors.
				}
			}
			syncButtons();
			syncImages(document, valid);
			scheduleMasonryLayout();
		}

		function applyDensity(density, persist) {
			var valid = (density === 'compact' || density === 'large') ? density : 'cozy';
			document.documentElement.setAttribute('data-gallery-density', valid);
			if (persist) {
				try {
					localStorage.setItem('pix-density', valid);
				} catch (e) {
					// Ignore storage errors.
				}
			}
			syncButtons();
			scheduleMasonryLayout();
		}

		function refresh(container) {
			var layout = document.documentElement.getAttribute('data-gallery-layout') === 'masonry' ? 'masonry' : 'grid';
			syncImages(container || document, layout);
			observeGrids();
			scheduleMasonryLayout();
		}

		window.pixGalleryLayout = {
			applyLayout: applyLayout,
			applyDensity: applyDensity,
			refresh: refresh,
			relayout: scheduleMasonryLayout
		};

		document.addEventListener('click', function (e) {
			var layoutBtn = e.target.closest('[data-pix-layout]');
			if (layoutBtn) {
				e.preventDefault();
				applyLayout(layoutBtn.getAttribute('data-pix-layout'), true);
				return;
			}
			var densityBtn = e.target.closest('[data-pix-density]');
			if (densityBtn) {
				e.preventDefault();
				applyDensity(densityBtn.getAttribute('data-pix-density'), true);
			}
		});

		document.addEventListener('DOMContentLoaded', function () {
			syncButtons();
			refresh(document);
			window.addEventListener('resize', scheduleMasonryLayout, { passive: true });
			window.addEventListener('pix:gallery-rendered', function () {
				refresh(document);
			});
			document.addEventListener('load', function (e) {
				if (e.target && e.target.classList && e.target.classList.contains('pix-card-img')) {
					scheduleMasonryLayout();
				}
			}, true);
		});
	})();
})();
