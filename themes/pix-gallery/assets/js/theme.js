/* Pix Gallery theme interactions: Dark/Light toggle & Full-screen Lightbox */
(function () {
	'use strict';

	// Dark / Light mode toggle persisted in localStorage.
	document.addEventListener('DOMContentLoaded', function () {
		var toggleBtn = document.querySelector('[data-pix-theme-toggle]');
		if (toggleBtn) {
			toggleBtn.addEventListener('click', function () {
				var current = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
				var next = current === 'dark' ? 'light' : 'dark';
				document.documentElement.setAttribute('data-theme', next);
				try {
					localStorage.setItem('pix-theme', next);
				} catch (e) {
					// Ignore storage errors in private browsing.
				}
			});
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
