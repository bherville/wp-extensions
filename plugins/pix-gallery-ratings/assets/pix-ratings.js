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
			return;
		}

		// Collection picker popover trigger.
		var pickerBtn = event.target.closest('[data-pix-collection-picker]');
		if (pickerBtn) {
			event.preventDefault();
			event.stopPropagation();
			openCollectionPicker(pickerBtn);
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

	// --- Named Bookmark Collections Picker & Manager ---
	var userCollections = (window.pixRatingsData && Array.isArray(window.pixRatingsData.collections))
		? window.pixRatingsData.collections.slice()
		: [];
	var activePopover = null;

	function closeCollectionPopover() {
		if (activePopover && activePopover.parentNode) {
			activePopover.parentNode.removeChild(activePopover);
		}
		activePopover = null;
		document.querySelectorAll('[data-pix-collection-picker]').forEach(function (el) {
			el.setAttribute('aria-expanded', 'false');
		});
	}

	function apiJson(url, method, body) {
		var cfg = window.pixRatingsData || {};
		return fetch(url, {
			method: method || 'GET',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce || ''
			},
			body: body ? JSON.stringify(body) : undefined
		}).then(function (resp) {
			return resp.json().then(function (json) {
				if (!resp.ok) {
					throw new Error((json && json.message) || ('HTTP ' + resp.status));
				}
				return json;
			});
		});
	}

	function renderPopoverContent(pop, postId) {
		pop.innerHTML = '';
		var head = document.createElement('div');
		head.className = 'pix-col-pop-head';
		head.textContent = 'Save to Collections';
		pop.appendChild(head);

		var list = document.createElement('div');
		list.className = 'pix-col-pop-list';

		if (!userCollections.length) {
			var empty = document.createElement('div');
			empty.className = 'pix-col-pop-empty';
			empty.textContent = 'No collections yet. Create one below.';
			list.appendChild(empty);
		} else {
			userCollections.forEach(function (col) {
				var row = document.createElement('label');
				row.className = 'pix-col-pop-item';
				var cb = document.createElement('input');
				cb.type = 'checkbox';
				cb.value = col.id;
				cb.checked = Array.isArray(col.post_ids) && col.post_ids.indexOf(postId) !== -1;
				cb.addEventListener('change', function () {
					var selected = [];
					list.querySelectorAll('input[type="checkbox"]:checked').forEach(function (c) {
						selected.push(c.value);
					});
					apiJson(window.pixRatingsData.collectionsAssignUrl, 'POST', {
						post_id: postId,
						collection_ids: selected
					}).then(function (res) {
						if (Array.isArray(res.collections)) {
							userCollections = res.collections;
						}
						if (typeof res.bookmarked === 'boolean') {
							window.pixBookmarks.set(postId, res.bookmarked);
						}
					}).catch(function (err) {
						cb.checked = !cb.checked;
						window.alert(err.message || 'Could not update collection.');
					});
				});
				var nameSpan = document.createElement('span');
				nameSpan.textContent = col.name;
				var countSpan = document.createElement('small');
				countSpan.textContent = String(col.count || 0);
				row.appendChild(cb);
				row.appendChild(nameSpan);
				row.appendChild(countSpan);
				list.appendChild(row);
			});
		}
		pop.appendChild(list);

		var form = document.createElement('form');
		form.className = 'pix-col-pop-create';
		var input = document.createElement('input');
		input.type = 'text';
		input.placeholder = 'New collection name…';
		input.maxLength = 80;
		input.required = true;
		var addBtn = document.createElement('button');
		addBtn.type = 'submit';
		addBtn.className = 'pix-btn pix-btn-primary pix-btn-sm';
		addBtn.textContent = 'Add';
		form.appendChild(input);
		form.appendChild(addBtn);
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var name = input.value.trim();
			if (!name) {
				return;
			}
			addBtn.disabled = true;
			apiJson(window.pixRatingsData.collectionsUrl, 'POST', { name: name })
				.then(function (res) {
					var newCol = res.collection;
					var currentIds = userCollections.filter(function (c) {
						return Array.isArray(c.post_ids) && c.post_ids.indexOf(postId) !== -1;
					}).map(function (c) { return c.id; });
					if (newCol && newCol.id) {
						currentIds.push(newCol.id);
					}
					return apiJson(window.pixRatingsData.collectionsAssignUrl, 'POST', {
						post_id: postId,
						collection_ids: currentIds
					});
				})
				.then(function (res) {
					if (Array.isArray(res.collections)) {
						userCollections = res.collections;
					}
					if (typeof res.bookmarked === 'boolean') {
						window.pixBookmarks.set(postId, res.bookmarked);
					}
					renderPopoverContent(pop, postId);
				})
				.catch(function (err) {
					addBtn.disabled = false;
					window.alert(err.message || 'Could not create collection.');
				});
		});
		pop.appendChild(form);
	}

	function openCollectionPicker(btn) {
		var cfg = window.pixRatingsData || {};
		if (!cfg.isLoggedIn || !cfg.collectionsUrl) {
			return;
		}
		var postId = parseInt(btn.getAttribute('data-pix-collection-picker'), 10);
		if (!postId) {
			return;
		}
		if (activePopover && activePopover.getAttribute('data-post-id') === String(postId)) {
			closeCollectionPopover();
			return;
		}
		closeCollectionPopover();
		btn.setAttribute('aria-expanded', 'true');

		var pop = document.createElement('div');
		pop.className = 'pix-col-popover';
		pop.setAttribute('role', 'dialog');
		pop.setAttribute('data-post-id', String(postId));
		renderPopoverContent(pop, postId);
		document.body.appendChild(pop);

		var rect = btn.getBoundingClientRect();
		var popW = 260;
		var left = Math.max(12, Math.min(window.innerWidth - popW - 12, rect.right - popW));
		var top = rect.bottom + 8 + window.scrollY;
		pop.style.left = (left + window.scrollX) + 'px';
		pop.style.top = top + 'px';
		activePopover = pop;
	}

	document.addEventListener('click', function (e) {
		if (activePopover && !activePopover.contains(e.target) && !e.target.closest('[data-pix-collection-picker]')) {
			closeCollectionPopover();
		}
	});
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && activePopover) {
			closeCollectionPopover();
		}
	});

	function initCollectionsPageControls() {
		var cfg = window.pixRatingsData || {};
		var createBtn = document.querySelector('[data-pix-col-create-btn]');
		if (createBtn && cfg.collectionsUrl) {
			createBtn.addEventListener('click', function () {
				var name = window.prompt('New collection name:');
				if (!name || !name.trim()) {
					return;
				}
				apiJson(cfg.collectionsUrl, 'POST', { name: name.trim() })
					.then(function (res) {
						var base = window.location.pathname;
						if (res && res.collection && res.collection.id) {
							window.location.href = base + '?col=' + encodeURIComponent(res.collection.id);
						} else {
							window.location.reload();
						}
					})
					.catch(function (err) {
						window.alert(err.message || 'Could not create collection.');
					});
			});
		}

		var publicToggle = document.querySelector('[data-pix-col-public-toggle]');
		if (publicToggle && cfg.collectionsUrl) {
			publicToggle.addEventListener('change', function () {
				var colId = publicToggle.getAttribute('data-pix-col-public-toggle');
				var copyBtn = document.querySelector('[data-pix-col-copy-share]');
				apiJson(cfg.collectionsUrl + '/' + encodeURIComponent(colId), 'PATCH', {
					is_public: publicToggle.checked
				}).then(function (res) {
					var shareUrl = (res && res.collection && res.collection.share_url) || '';
					if (copyBtn) {
						copyBtn.setAttribute('data-pix-col-copy-share', shareUrl);
						copyBtn.hidden = !shareUrl;
					}
				}).catch(function (err) {
					publicToggle.checked = !publicToggle.checked;
					window.alert(err.message || 'Could not update share link.');
				});
			});
		}

		var copyShareBtn = document.querySelector('[data-pix-col-copy-share]');
		if (copyShareBtn) {
			copyShareBtn.addEventListener('click', function () {
				var url = copyShareBtn.getAttribute('data-pix-col-copy-share') || '';
				if (!url) {
					return;
				}
				var done = function () {
					copyShareBtn.textContent = 'Copied!';
					window.setTimeout(function () {
						copyShareBtn.textContent = 'Copy Link';
					}, 1800);
				};
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(url).then(done).catch(function () { fallbackCopy(url, done); });
				} else {
					fallbackCopy(url, done);
				}
			});
		}

		var renameBtn = document.querySelector('[data-pix-col-rename]');
		if (renameBtn && cfg.collectionsUrl) {
			renameBtn.addEventListener('click', function () {
				var colId = renameBtn.getAttribute('data-pix-col-rename');
				var curName = renameBtn.getAttribute('data-pix-col-current-name') || '';
				var nextName = window.prompt('Rename collection:', curName);
				if (!nextName || !nextName.trim() || nextName.trim() === curName) {
					return;
				}
				apiJson(cfg.collectionsUrl + '/' + encodeURIComponent(colId), 'PATCH', {
					name: nextName.trim()
				}).then(function () {
					window.location.reload();
				}).catch(function (err) {
					window.alert(err.message || 'Could not rename collection.');
				});
			});
		}

		var deleteBtn = document.querySelector('[data-pix-col-delete]');
		if (deleteBtn && cfg.collectionsUrl) {
			deleteBtn.addEventListener('click', function () {
				if (!window.confirm('Delete this collection? Your artworks will remain in All Saved bookmarks.')) {
					return;
				}
				var colId = deleteBtn.getAttribute('data-pix-col-delete');
				var redirect = deleteBtn.getAttribute('data-pix-col-redirect') || window.location.pathname;
				apiJson(cfg.collectionsUrl + '/' + encodeURIComponent(colId), 'DELETE')
					.then(function () {
						window.location.href = redirect;
					})
					.catch(function (err) {
						window.alert(err.message || 'Could not delete collection.');
					});
			});
		}
	}

	function initMutedTagsChips(container) {
		var input = container.querySelector('[data-pix-muted-tags-input]');
		var list = container.querySelector('[data-pix-muted-chip-list]');
		if (!input || !list) {
			return;
		}
		function parseCsv() {
			return input.value.split(',').map(function (s) {
				return s.trim().replace(/^#/, '');
			}).filter(Boolean);
		}
		function renderChips() {
			var tags = parseCsv();
			list.innerHTML = '';
			tags.forEach(function (t) {
				var chip = document.createElement('span');
				chip.className = 'pix-muted-chip';
				chip.textContent = '#' + t + ' ';
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'pix-muted-chip-remove';
				btn.setAttribute('aria-label', 'Remove ' + t);
				btn.innerHTML = '&times;';
				btn.addEventListener('click', function () {
					var remaining = parseCsv().filter(function (x) { return x !== t; });
					input.value = remaining.join(', ');
					renderChips();
				});
				chip.appendChild(btn);
				list.appendChild(chip);
			});
		}
		input.addEventListener('input', renderChips);
		input.addEventListener('change', renderChips);
		container.querySelectorAll('.pix-muted-cat-pill input[type="checkbox"]').forEach(function (cb) {
			cb.addEventListener('change', function () {
				var pill = cb.closest('.pix-muted-cat-pill');
				if (pill) {
					pill.classList.toggle('is-selected', cb.checked);
				}
			});
		});
		renderChips();
	}

	hydrateBookmarks(document);

	window.addEventListener('pix:gallery-rendered', function () {
		hydrateBookmarks(document);
	});

	document.addEventListener('DOMContentLoaded', function () {
		hydrateBookmarks(document);
		document.querySelectorAll('[data-pix-prefs-form]').forEach(function (el) {
			initPrefsForm(el);
			initMutedTagsChips(el);
		});
		initCollectionsPageControls();
	});
})();
