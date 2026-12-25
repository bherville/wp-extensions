/* Pix Gallery & Content Ratings — Click-to-unblur & Preferences Form Sync */
(function () {
	'use strict';

	// Delegated click handler to reveal blurred MA artwork without triggering parent link navigation.
	document.addEventListener('click', function (event) {
		var overlay = event.target.closest('.pix-blur-overlay');
		if (overlay) {
			event.preventDefault();
			event.stopPropagation();

			var wrap = overlay.closest('.pix-blur-wrap');
			if (wrap) {
				wrap.classList.remove('is-blurred');
				wrap.classList.add('is-revealed');
				overlay.setAttribute('aria-pressed', 'true');
			}
			return;
		}

		var reblurBtn = event.target.closest('.pix-reblur-btn');
		if (reblurBtn) {
			event.preventDefault();
			event.stopPropagation();

			var targetWrap = reblurBtn.closest('.pix-blur-wrap');
			if (targetWrap) {
				targetWrap.classList.remove('is-revealed');
				targetWrap.classList.add('is-blurred');
				var btn = targetWrap.querySelector('.pix-blur-overlay');
				if (btn) {
					btn.setAttribute('aria-pressed', 'false');
				}
			}
		}
	});

	// Front-end preferences form synchronization & live preview update.
	function initPrefsForm(container) {
		var ratingInputs = container.querySelectorAll('input[data-rating-input]');
		var maModeInputs = container.querySelectorAll('input[data-ma-mode-input]');
		var allRadios = container.querySelectorAll('input[type="radio"]');
		var previewWrap = container.querySelector('[data-pix-blur-preview]');

		function syncSelectedStyles() {
			allRadios.forEach(function (input) {
				var card = input.closest('.pix-radio-card');
				if (card) {
					card.classList.toggle('is-selected', input.checked);
				}
			});
		}

		function syncPreview() {
			if (!previewWrap) {
				return;
			}
			var checkedMode = container.querySelector('input[data-ma-mode-input]:checked');
			var mode = checkedMode ? checkedMode.value : 'disabled';
			var overlay = previewWrap.querySelector('.pix-blur-overlay');

			if (mode === 'show') {
				previewWrap.classList.remove('is-blurred');
				previewWrap.classList.add('is-revealed');
				if (overlay) {
					overlay.setAttribute('aria-pressed', 'true');
				}
			} else {
				previewWrap.classList.remove('is-revealed');
				previewWrap.classList.add('is-blurred');
				if (overlay) {
					overlay.setAttribute('aria-pressed', 'false');
				}
			}
		}

		ratingInputs.forEach(function (input) {
			input.addEventListener('change', function () {
				if (input.checked && input.value !== 'ma') {
					maModeInputs.forEach(function (m) {
						m.checked = (m.value === 'disabled');
					});
				} else if (input.checked && input.value === 'ma') {
					var checkedMode = container.querySelector('input[data-ma-mode-input]:checked');
					if (!checkedMode || checkedMode.value === 'disabled') {
						maModeInputs.forEach(function (m) {
							m.checked = (m.value === 'blur');
						});
					}
				}
				syncSelectedStyles();
				syncPreview();
			});
		});

		maModeInputs.forEach(function (input) {
			input.addEventListener('change', function () {
				if (input.checked && (input.value === 'blur' || input.value === 'show')) {
					ratingInputs.forEach(function (r) {
						r.checked = (r.value === 'ma');
					});
				} else if (input.checked && input.value === 'disabled') {
					var checkedRating = container.querySelector('input[data-rating-input]:checked');
					if (checkedRating && checkedRating.value === 'ma') {
						ratingInputs.forEach(function (r) {
							r.checked = (r.value === 'r');
						});
					}
				}
				syncSelectedStyles();
				syncPreview();
			});
		});

		allRadios.forEach(function (input) {
			input.addEventListener('change', syncSelectedStyles);
		});

		syncSelectedStyles();
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('[data-pix-prefs-form]').forEach(initPrefsForm);
	});
})();
