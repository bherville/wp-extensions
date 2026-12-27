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
			return;
		}

		// Copy prompt button handler.
		var copyBtn = event.target.closest('.pix-copy-prompt-btn');
		if (copyBtn) {
			event.preventDefault();
			event.stopPropagation();
			var textToCopy = copyBtn.getAttribute('data-copy-text') || '';
			var targetId = copyBtn.getAttribute('data-copy-target');
			if (!textToCopy && targetId) {
				var targetEl = document.getElementById(targetId);
				textToCopy = targetEl ? (targetEl.textContent || '') : '';
			}
			if (!textToCopy) {
				return;
			}
			var origLabel = copyBtn.getAttribute('data-orig-label') || copyBtn.textContent;
			copyBtn.setAttribute('data-orig-label', origLabel);

			var showCopied = function () {
				copyBtn.textContent = 'Copied!';
				copyBtn.classList.add('is-copied');
				window.setTimeout(function () {
					copyBtn.textContent = origLabel;
					copyBtn.classList.remove('is-copied');
				}, 1800);
			};

			if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
				navigator.clipboard.writeText(textToCopy).then(showCopied).catch(function () {
					fallbackCopy(textToCopy, showCopied);
				});
			} else {
				fallbackCopy(textToCopy, showCopied);
			}
			return;
		}

		// Bookmark toggle button handler.
		var bookmarkBtn = event.target.closest('.pix-bookmark-btn[data-pix-bookmark-post]');
		if (bookmarkBtn) {
			event.preventDefault();
			event.stopPropagation();
			handleBookmarkToggle(bookmarkBtn);
		}
	});

	function fallbackCopy(text, onDone) {
		var ta = document.createElement('textarea');
		ta.value = text;
		ta.setAttribute('readonly', '');
		ta.style.position = 'fixed';
		ta.style.opacity = '0';
		document.body.appendChild(ta);
		ta.select();
		try {
			document.execCommand('copy');
			if (onDone) {
				onDone();
			}
		} catch (e) {
			// Ignore copy failures.
		}
		document.body.removeChild(ta);
	}

	function setBookmarkButtonState(btn, isSaved) {
		btn.classList.toggle('is-bookmarked', isSaved);
		btn.setAttribute('aria-pressed', isSaved ? 'true' : 'false');
		var ariaLabel = isSaved ? 'Remove bookmark' : 'Bookmark artwork';
		btn.setAttribute('aria-label', ariaLabel);
		if (btn.classList.contains('pix-bookmark-context-card')) {
			btn.setAttribute('title', ariaLabel);
		}
		var svg = btn.querySelector('svg');
		if (svg) {
			svg.setAttribute('fill', isSaved ? 'currentColor' : 'none');
		}
		var labelEl = btn.querySelector('.pix-bookmark-label');
		if (labelEl) {
			labelEl.textContent = isSaved ? 'Saved' : 'Bookmark';
		}
	}

	var savedMap = Object.create(null);
	if (window.pixRatingsData && Array.isArray(window.pixRatingsData.bookmarkedIds)) {
		window.pixRatingsData.bookmarkedIds.forEach(function (rawId) {
			var parsed = parseInt(rawId, 10);
			if (parsed > 0) {
				savedMap[String(parsed)] = true;
			}
		});
	}

	function hydrateBookmarks(root) {
		var scope = root && typeof root.querySelectorAll === 'function' ? root : document;
		var btns = scope.querySelectorAll('.pix-bookmark-btn[data-pix-bookmark-post]');
		btns.forEach(function (btn) {
			var pid = parseInt(btn.getAttribute('data-pix-bookmark-post'), 10);
			if (pid > 0) {
				setBookmarkButtonState(btn, Boolean(savedMap[String(pid)]));
			}
		});
	}

	window.pixBookmarks = {
		has: function (postId) {
			var pid = parseInt(postId, 10);
			return pid > 0 ? Boolean(savedMap[String(pid)]) : false;
		},
		set: function (postId, isSaved) {
			var pid = parseInt(postId, 10);
			if (!pid) {
				return;
			}
			var saved = Boolean(isSaved);
			if (saved) {
				savedMap[String(pid)] = true;
			} else {
				delete savedMap[String(pid)];
			}
			var matching = document.querySelectorAll('.pix-bookmark-btn[data-pix-bookmark-post="' + pid + '"]');
			matching.forEach(function (el) {
				setBookmarkButtonState(el, saved);
			});
			window.dispatchEvent(new CustomEvent('pix:bookmark-changed', {
				detail: { postId: pid, bookmarked: saved }
			}));
		},
		hydrate: hydrateBookmarks
	};

	function handleBookmarkToggle(btn) {
		var cfg = window.pixRatingsData || {};
		if (!cfg.isLoggedIn || !cfg.toggleUrl) {
			if (cfg.loginUrl) {
				window.location.href = cfg.loginUrl;
			}
			return;
		}
		if (btn.disabled) {
			return;
		}

		var postId = parseInt(btn.getAttribute('data-pix-bookmark-post'), 10);
		if (!postId) {
			return;
		}

		var wasSaved = window.pixBookmarks.has(postId) || btn.classList.contains('is-bookmarked');
		var nextSaved = !wasSaved;
		var matching = document.querySelectorAll('.pix-bookmark-btn[data-pix-bookmark-post="' + postId + '"]');

		matching.forEach(function (el) {
			el.disabled = true;
		});
		window.pixBookmarks.set(postId, nextSaved);

		fetch(cfg.toggleUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce || ''
			},
			body: JSON.stringify({ post_id: postId })
		})
			.then(function (resp) {
				if (!resp.ok) {
					throw new Error('Request failed: ' + resp.status);
				}
				return resp.json();
			})
			.then(function (data) {
				var confirmed = Boolean(data && data.bookmarked);
				matching = document.querySelectorAll('.pix-bookmark-btn[data-pix-bookmark-post="' + postId + '"]');
				matching.forEach(function (el) {
					el.disabled = false;
				});
				window.pixBookmarks.set(postId, confirmed);

				if (!confirmed) {
					var bmPage = btn.closest('[data-pix-bookmarks-page="1"]');
					if (bmPage) {
						var card = btn.closest('article');
						if (card && card.parentNode) {
							card.parentNode.removeChild(card);
						}
						var remaining = bmPage.querySelectorAll('article').length;
						if (remaining === 0) {
							var grid = bmPage.querySelector('.pix-grid');
							if (grid) {
								grid.hidden = true;
							}
							var empty = bmPage.querySelector('[data-pix-bookmarks-empty]');
							if (empty) {
								empty.hidden = false;
							}
						}
					}
				}
			})
			.catch(function () {
				matching = document.querySelectorAll('.pix-bookmark-btn[data-pix-bookmark-post="' + postId + '"]');
				matching.forEach(function (el) {
					el.disabled = false;
				});
				window.pixBookmarks.set(postId, wasSaved);
			});
	}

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

		function isInputExplicit(input) {
			return Boolean(input && (input.getAttribute('data-rating-explicit') === '1' || input.value === 'ma' || input.value === 'ma-scat'));
		}

		ratingInputs.forEach(function (input) {
			input.addEventListener('change', function () {
				if (input.checked && !isInputExplicit(input)) {
					maModeInputs.forEach(function (m) {
						m.checked = (m.value === 'disabled');
					});
				} else if (input.checked && isInputExplicit(input)) {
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
				var checkedRating = container.querySelector('input[data-rating-input]:checked');
				if (input.checked && (input.value === 'blur' || input.value === 'show')) {
					if (!isInputExplicit(checkedRating)) {
						ratingInputs.forEach(function (r) {
							r.checked = (r.value === 'ma');
						});
					}
				} else if (input.checked && input.value === 'disabled') {
					if (isInputExplicit(checkedRating)) {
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

	hydrateBookmarks(document);

	window.addEventListener('pix:gallery-rendered', function () {
		hydrateBookmarks(document);
	});

	document.addEventListener('DOMContentLoaded', function () {
		hydrateBookmarks(document);
		document.querySelectorAll('[data-pix-prefs-form]').forEach(initPrefsForm);
	});
})();
