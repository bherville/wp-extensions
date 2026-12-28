/* Pix Gallery single-artwork Quick Edit drawer */
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var cfg = window.pixQuickEditConfig;
		var trigger = document.querySelector('[data-pix-quick-edit]');
		if (!cfg || !trigger) {
			return;
		}

		var opts = cfg.options || {};
		var post = cfg.post || {};
		var overlay = null;
		var form = null;
		var busy = false;
		var rating = String(post.rating || '');
		var origin = String(post.origin || '');
		var categories = (post.categories || []).slice();

		function el(tag, className, text) {
			var node = document.createElement(tag);
			if (className) {
				node.className = className;
			}
			if (text !== undefined && text !== null) {
				node.textContent = text;
			}
			return node;
		}

		function request(url, body) {
			return fetch(url, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
				body: JSON.stringify(body)
			}).then(function (resp) {
				return resp.json().catch(function () { return {}; }).then(function (data) {
					if (!resp.ok) {
						var err = new Error((data && data.message) || ('HTTP ' + resp.status));
						err.code = data && data.code;
						throw err;
					}
					return data;
				});
			});
		}

		function field(labelText, control) {
			var wrap = el('div', 'pix-qe-field');
			wrap.appendChild(el('label', 'pix-qe-label', labelText));
			wrap.appendChild(control);
			return wrap;
		}

		function chipGroup(items, isActive, onClick, extraClass) {
			var group = el('div', 'pix-qe-chips');
			items.forEach(function (item) {
				var chip = el('button', 'pix-qe-chip' + (extraClass ? ' ' + extraClass : ''), item.label);
				chip.type = 'button';
				chip.setAttribute('data-value', item.value);
				chip.classList.toggle('is-active', isActive(item.value));
				chip.addEventListener('click', function () {
					onClick(item.value);
					group.querySelectorAll('.pix-qe-chip').forEach(function (c) {
						c.classList.toggle('is-active', isActive(c.getAttribute('data-value')));
					});
				});
				group.appendChild(chip);
			});
			return group;
		}

		function setStatus(msg, isError) {
			var status = overlay.querySelector('[data-qe-status]');
			status.textContent = msg || '';
			status.classList.toggle('is-error', Boolean(isError));
		}

		function setBusy(flag) {
			busy = flag;
			overlay.querySelectorAll('button, input').forEach(function (n) {
				n.disabled = flag;
			});
		}

		function close() {
			if (busy || !overlay) {
				return;
			}
			overlay.hidden = true;
			document.body.classList.remove('pix-qe-open');
			trigger.focus();
		}

		function save() {
			var titleInput = form.querySelector('[name="title"]');
			var body = {
				post_id: post.postId,
				title: titleInput.value.trim(),
				tags: form.querySelector('[name="tags"]').value,
				series: form.querySelector('[name="series"]').value,
				categories: categories
			};
			if (rating) {
				body.rating = rating;
			}
			if ((opts.origins || []).length) {
				body.origin = origin;
			}
			var promptBox = form.querySelector('[name="show_prompt"]');
			if (promptBox) {
				body.show_prompt = promptBox.checked;
			}
			setBusy(true);
			setStatus('Saving…');
			request(cfg.updateUrl, body)
				.then(function () {
					setStatus('Saved — refreshing…');
					window.location.reload();
				})
				.catch(function (err) {
					setBusy(false);
					setStatus('Save failed: ' + err.message, true);
				});
		}

		function sendToAi() {
			var warn = Array.isArray(opts.aiWarnSlugs) ? opts.aiWarnSlugs : ['ma', 'ma-scat'];
			var providerLabel = (opts.aiProvider && opts.aiProvider.label) || 'your AI agent';
			var confirmExplicit = false;
			if (warn.indexOf(String(post.rating || '')) !== -1) {
				if (!window.confirm('This artwork is rated ' + String(post.rating).toUpperCase() + '. Send the image and its info to ' + providerLabel + ' for reclassification?')) {
					return;
				}
				confirmExplicit = true;
			}
			setBusy(true);
			setStatus('Asking ' + providerLabel + '…');
			request(cfg.reclassifyUrl, {
				post_id: post.postId,
				provider: (opts.aiProvider && opts.aiProvider.id) || '',
				confirm_explicit: confirmExplicit
			})
				.then(function () {
					setStatus('Reclassified — refreshing…');
					window.location.reload();
				})
				.catch(function (err) {
					setBusy(false);
					setStatus('AI request failed: ' + err.message, true);
				});
		}

		function build() {
			overlay = el('div', 'pix-qe-overlay');
			overlay.hidden = true;
			overlay.addEventListener('mousedown', function (e) {
				if (e.target === overlay) {
					close();
				}
			});

			var panel = el('aside', 'pix-qe-panel');
			panel.setAttribute('role', 'dialog');
			panel.setAttribute('aria-modal', 'true');
			panel.setAttribute('aria-label', 'Edit artwork');

			var head = el('div', 'pix-qe-head');
			head.appendChild(el('h2', 'pix-qe-title', 'Edit artwork'));
			var x = el('button', 'pix-qe-close', '×');
			x.type = 'button';
			x.setAttribute('aria-label', 'Close');
			x.addEventListener('click', close);
			head.appendChild(x);
			panel.appendChild(head);

			form = el('form', 'pix-qe-body');
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				save();
			});

			var title = el('input', 'pix-qe-input');
			title.type = 'text';
			title.name = 'title';
			title.value = post.title || '';
			title.maxLength = 200;
			form.appendChild(field('Title', title));

			if ((opts.ratings || []).length) {
				form.appendChild(field('Age rating', chipGroup(
					opts.ratings.map(function (r) { return { value: r.slug, label: r.label }; }),
					function (v) { return v === rating; },
					function (v) { rating = v; },
					'is-rating'
				)));
			}

			if ((opts.origins || []).length) {
				var originItems = [{ value: '', label: 'None' }].concat(opts.origins.map(function (o) { return { value: o.slug, label: o.label }; }));
				form.appendChild(field('AI origin', chipGroup(
					originItems,
					function (v) { return v === origin; },
					function (v) { origin = v; }
				)));
			}

			if ((opts.categories || []).length) {
				form.appendChild(field('Categories', chipGroup(
					opts.categories.map(function (c) { return { value: String(c.id), label: c.name }; }),
					function (v) { return categories.indexOf(parseInt(v, 10)) !== -1; },
					function (v) {
						var id = parseInt(v, 10);
						var idx = categories.indexOf(id);
						if (idx === -1) {
							categories.push(id);
						} else {
							categories.splice(idx, 1);
						}
					}
				)));
			}

			var tags = el('input', 'pix-qe-input');
			tags.type = 'text';
			tags.name = 'tags';
			tags.value = post.tags || '';
			tags.placeholder = 'comma, separated, tags';
			tags.setAttribute('data-pix-autocomplete', 'post_tag');
			tags.setAttribute('autocomplete', 'off');
			form.appendChild(field('Tags', tags));

			var series = el('input', 'pix-qe-input');
			series.type = 'text';
			series.name = 'series';
			series.value = post.series || '';
			series.placeholder = 'Series name (comma-separate for several)';
			series.setAttribute('data-pix-autocomplete', 'pix_series');
			series.setAttribute('autocomplete', 'off');
			if ((opts.series || []).length) {
				var list = el('datalist');
				list.id = 'pix-qe-series-list';
				opts.series.forEach(function (s) {
					var o = el('option');
					o.value = s.name;
					list.appendChild(o);
				});
				series.setAttribute('list', list.id);
				form.appendChild(list);
			}
			form.appendChild(field('Series', series));

			if (post.hasPrompt) {
				var showWrap = el('label', 'pix-qe-check');
				var box = el('input');
				box.type = 'checkbox';
				box.name = 'show_prompt';
				box.checked = Boolean(post.showPrompt);
				showWrap.appendChild(box);
				showWrap.appendChild(el('span', '', 'Show prompt & model publicly'));
				form.appendChild(showWrap);
			}

			panel.appendChild(form);

			var foot = el('div', 'pix-qe-foot');
			foot.appendChild(el('span', 'pix-qe-status')).setAttribute('data-qe-status', '');
			var actions = el('div', 'pix-qe-actions');
			if (opts.aiAvailable) {
				var ai = el('button', 'pix-btn pix-btn-secondary', 'Send to AI Agent');
				ai.type = 'button';
				ai.addEventListener('click', sendToAi);
				actions.appendChild(ai);
			}
			var cancel = el('button', 'pix-btn pix-btn-secondary', 'Cancel');
			cancel.type = 'button';
			cancel.addEventListener('click', close);
			actions.appendChild(cancel);
			var saveBtn = el('button', 'pix-btn pix-btn-primary', 'Save changes');
			saveBtn.type = 'button';
			saveBtn.addEventListener('click', save);
			actions.appendChild(saveBtn);
			foot.appendChild(actions);
			panel.appendChild(foot);

			overlay.appendChild(panel);
			document.body.appendChild(overlay);
		}

		trigger.addEventListener('click', function () {
			if (!overlay) {
				build();
			}
			overlay.hidden = false;
			document.body.classList.add('pix-qe-open');
			window.dispatchEvent(new CustomEvent('pix:init-autocomplete', { detail: { root: overlay } }));
			var first = overlay.querySelector('input[name="title"]');
			if (first) {
				first.focus();
			}
		});

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && overlay && !overlay.hidden) {
				close();
			}
		});
	});
})();
