/* Pix Gallery & Content Ratings — Custom Web UI Artwork Uploader */
(function () {
	'use strict';

	var ALLOWED_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

	function formatBytes(bytes) {
		if (!bytes || bytes <= 0) {
			return '0 B';
		}
		var units = ['B', 'KB', 'MB', 'GB'];
		var i = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
		return (bytes / Math.pow(1024, i)).toFixed(i === 0 ? 0 : 1) + ' ' + units[i];
	}

	function cleanTitleFromFilename(name) {
		var base = String(name || '').replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ').trim();
		if (!base) {
			return '';
		}
		return base.replace(/\b\w/g, function (c) { return c.toUpperCase(); });
	}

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

	// ---- Pure-JS SHA-256 + 8x8 perceptual dHash duplicate detection helpers ----
	function computeFileSha256(file) {
		if (!window.crypto || !window.crypto.subtle || !file || !file.arrayBuffer) {
			return Promise.resolve('');
		}
		return file.arrayBuffer().then(function (buf) {
			return window.crypto.subtle.digest('SHA-256', buf);
		}).then(function (digest) {
			var bytes = new Uint8Array(digest);
			var hex = '';
			for (var i = 0; i < bytes.length; i++) {
				hex += bytes[i].toString(16).padStart(2, '0');
			}
			return hex;
		}).catch(function () {
			return '';
		});
	}

	function computeImageDhash(objectUrl) {
		return new Promise(function (resolve) {
			var img = new Image();
			img.onload = function () {
				try {
					var canvas = document.createElement('canvas');
					canvas.width = 9;
					canvas.height = 8;
					var ctx = canvas.getContext('2d');
					ctx.drawImage(img, 0, 0, 9, 8);
					var data = ctx.getImageData(0, 0, 9, 8).data;
					var bits = '';
					for (var y = 0; y < 8; y++) {
						for (var x = 0; x < 8; x++) {
							var i1 = (y * 9 + x) * 4;
							var i2 = (y * 9 + x + 1) * 4;
							var l1 = 0.299 * data[i1] + 0.587 * data[i1 + 1] + 0.114 * data[i1 + 2];
							var l2 = 0.299 * data[i2] + 0.587 * data[i2 + 1] + 0.114 * data[i2 + 2];
							bits += (l1 > l2) ? '1' : '0';
						}
					}
					var hex = '';
					for (var b = 0; b < 64; b += 4) {
						hex += parseInt(bits.slice(b, b + 4), 2).toString(16);
					}
					resolve(hex);
				} catch (e) {
					resolve('');
				}
			};
			img.onerror = function () { resolve(''); };
			img.src = objectUrl;
		});
	}

	// ---- Pure-JS PNG AI metadata parser (tEXt, iTXt, zTXt) ----
	function readLatin1(bytes, start, end) {
		var out = '';
		for (var i = start; i < end; i++) {
			out += String.fromCharCode(bytes[i]);
		}
		return out;
	}

	function readUtf8(bytes, start, end) {
		if (typeof TextDecoder === 'function') {
			return new TextDecoder('utf-8', { fatal: false }).decode(bytes.subarray(start, end));
		}
		return readLatin1(bytes, start, end);
	}

	function inflateZlib(slice) {
		if (typeof DecompressionStream !== 'function') {
			return Promise.resolve('');
		}
		try {
			var ds = new DecompressionStream('deflate');
			var writer = ds.writable.getWriter();
			writer.write(slice);
			writer.close();
			return new Response(ds.readable).text().catch(function () { return ''; });
		} catch (e) {
			return Promise.resolve('');
		}
	}

	function extractA1111(raw) {
		var res = { generator: 'Automatic1111 / Forge', model: '', params: '', prompt: '', negative: '' };
		var text = String(raw || '').trim();
		if (!text) {
			return null;
		}
		var negIdx = text.indexOf('Negative prompt:');
		var stepsMatch = text.match(/\nSteps:\s*[\s\S]+$/);
		var paramsText = stepsMatch ? stepsMatch[0].trim() : '';
		var head = stepsMatch ? text.slice(0, stepsMatch.index).trim() : text;
		if (negIdx !== -1 && (!stepsMatch || negIdx < stepsMatch.index)) {
			res.prompt = head.slice(0, negIdx).trim();
			res.negative = head.slice(negIdx + 'Negative prompt:'.length).trim();
		} else {
			res.prompt = head;
		}
		if (paramsText) {
			res.params = paramsText;
			var mm = paramsText.match(/Model:\s*([^,\n]+)/i);
			if (mm) {
				res.model = mm[1].trim();
			}
		}
		return res.prompt || res.params ? res : null;
	}

	function extractComfy(raw) {
		try {
			var obj = JSON.parse(raw);
			if (!obj || typeof obj !== 'object') {
				return null;
			}
			var model = '';
			var positives = [];
			Object.keys(obj).forEach(function (k) {
				var node = obj[k];
				if (!node || typeof node !== 'object' || !node.inputs) {
					return;
				}
				var ct = String(node.class_type || '');
				if (!model && /CheckpointLoader|UNETLoader/i.test(ct)) {
					model = String(node.inputs.ckpt_name || node.inputs.unet_name || '').trim();
				}
				if (/CLIPTextEncode/i.test(ct) && typeof node.inputs.text === 'string' && node.inputs.text.trim()) {
					var title = String((node._meta && node._meta.title) || '').toLowerCase();
					if (title.indexOf('neg') === -1) {
						positives.push(node.inputs.text.trim());
					}
				}
			});
			return {
				generator: 'ComfyUI',
				model: model,
				params: '',
				prompt: positives[0] || String(raw).slice(0, 4000),
				negative: ''
			};
		} catch (e) {
			return null;
		}
	}

	function parsePngMetadata(file) {
		if (!file || file.type !== 'image/png') {
			return Promise.resolve(null);
		}
		return file.arrayBuffer().then(function (buf) {
			var bytes = new Uint8Array(buf);
			// Verify PNG signature.
			if (bytes.length < 33 || bytes[0] !== 137 || bytes[1] !== 80 || bytes[2] !== 78 || bytes[3] !== 71) {
				return null;
			}
			var view = new DataView(buf);
			var pos = 8;
			var kvPromises = [];
			while (pos + 8 <= bytes.length) {
				var len = view.getUint32(pos, false);
				var type = readLatin1(bytes, pos + 4, pos + 8);
				var dataStart = pos + 8;
				var dataEnd = dataStart + len;
				if (dataEnd > bytes.length || type === 'IEND') {
					break;
				}
				if (type === 'tEXt') {
					var nul = bytes.indexOf(0, dataStart);
					if (nul > dataStart && nul < dataEnd) {
						kvPromises.push(Promise.resolve([
							readLatin1(bytes, dataStart, nul),
							readUtf8(bytes, nul + 1, dataEnd)
						]));
					}
				} else if (type === 'zTXt') {
					var znul = bytes.indexOf(0, dataStart);
					if (znul > dataStart && znul + 2 <= dataEnd && bytes[znul + 1] === 0) {
						(function (k, slice) {
							kvPromises.push(inflateZlib(slice).then(function (val) { return [k, val]; }));
						})(readLatin1(bytes, dataStart, znul), bytes.subarray(znul + 2, dataEnd));
					}
				} else if (type === 'iTXt') {
					var inul = bytes.indexOf(0, dataStart);
					if (inul > dataStart && inul + 3 <= dataEnd) {
						var key = readLatin1(bytes, dataStart, inul);
						var compFlag = bytes[inul + 1];
						var p = bytes.indexOf(0, inul + 3); // end of language tag
						if (p !== -1 && p + 1 < dataEnd) {
							var p2 = bytes.indexOf(0, p + 1); // end of translated keyword
							if (p2 !== -1 && p2 + 1 <= dataEnd) {
								var payload = bytes.subarray(p2 + 1, dataEnd);
								if (compFlag === 1) {
									(function (k, slice) {
										kvPromises.push(inflateZlib(slice).then(function (val) { return [k, val]; }));
									})(key, payload);
								} else {
									kvPromises.push(Promise.resolve([key, readUtf8(bytes, p2 + 1, dataEnd)]));
								}
							}
						}
					}
				}
				pos = dataEnd + 4;
			}
			return Promise.all(kvPromises).then(function (pairs) {
				var map = {};
				pairs.forEach(function (pair) {
					if (pair && pair[0] && pair[1]) {
						map[pair[0].toLowerCase()] = pair[1];
					}
				});

				var gen = null;
				if (map.parameters) {
					gen = extractA1111(map.parameters);
				} else if (map.prompt) {
					gen = extractComfy(map.prompt);
				} else if (map.workflow) {
					gen = extractComfy(map.workflow);
				}

				var pix = null;
				if (map['pix:metadata']) {
					try {
						var parsedPix = JSON.parse(map['pix:metadata']);
						if (parsedPix && typeof parsedPix === 'object') {
							pix = parsedPix;
						}
					} catch (e) {}
				}
				if (!pix && (map['pix:age_rating'] || map['pix:ai_origin'] || map['pix:title'] || map['pix:tags'] || map['pix:categories'] || map['pix:series'])) {
					pix = {
						title: map['pix:title'] || map.title || '',
						caption: map['pix:description'] || map.description || '',
						age_rating: map['pix:age_rating'] || '',
						ai_origin: map['pix:ai_origin'] || '',
						categories: (map['pix:categories'] || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean),
						tags: (map['pix:tags'] || map.keywords || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean),
						series: (map['pix:series'] || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean)
					};
				}

				if (!gen && !pix) {
					return null;
				}
				return { gen: gen, pix: pix };
			});
		}).catch(function () {
			return null;
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		var cfg = window.pixUploadConfig;
		var root = document.querySelector('[data-pix-upload-app]');
		if (!cfg || !root || !cfg.uploadUrl) {
			return;
		}

		var opts = cfg.options || {};
		var maxFiles = parseInt(opts.maxFiles, 10) || 10;
		var maxBytes = parseInt(opts.maxFileSize, 10) || 0;
		var ratings = Array.isArray(opts.ratings) ? opts.ratings : [];
		var origins = Array.isArray(opts.origins) ? opts.origins : [];
		var categories = Array.isArray(opts.categories) ? opts.categories : [];
		var seriesList = Array.isArray(opts.series) ? opts.series : [];
		var popularTags = Array.isArray(opts.popularTags) ? opts.popularTags : [];
		var warnSlugs = Array.isArray(opts.aiWarnSlugs) ? opts.aiWarnSlugs : ['ma', 'ma-scat'];

		var items = []; // [{ id, file, url, width, height }]
		var nextItemId = 1;
		var selectedRating = ratings.length ? ratings[0].slug : 'g';
		var selectedOrigin = '';
		var selectedCatIds = [];
		var selectedStatus = 'pending';
		var busy = false;
		var pngParsedOnce = false;

		var els = {};

		function revokeAll() {
			items.forEach(function (it) {
				try { URL.revokeObjectURL(it.url); } catch (e) {}
			});
			items = [];
		}

		function showError(msg) {
			if (!els.error) {
				return;
			}
			els.error.textContent = msg || '';
			els.error.hidden = !msg;
		}

		function updateSubmitLabel() {
			if (!els.submitBtn) {
				return;
			}
			if (busy) {
				return;
			}
			if (selectedStatus === 'publish') {
				els.submitBtn.textContent = 'Upload & Publish Artwork';
			} else if (selectedStatus === 'draft') {
				els.submitBtn.textContent = 'Save as Draft';
			} else {
				els.submitBtn.textContent = 'Upload for Review';
			}
		}

		function renderPreviews() {
			els.previews.innerHTML = '';
			items.forEach(function (item, idx) {
				var card = el('div', 'pix-up-preview' + (idx === 0 ? ' is-cover' : ''));
				var media = el('div', 'pix-up-preview-media');
				var img = el('img');
				img.src = item.url;
				img.alt = item.file.name;
				media.appendChild(img);
				if (idx === 0) {
					media.appendChild(el('span', 'pix-up-cover-badge', 'Cover'));
				}
				card.appendChild(media);

				var body = el('div', 'pix-up-preview-body');
				body.appendChild(el('div', 'pix-up-preview-name', item.file.name));
				var metaText = formatBytes(item.file.size);
				if (item.width && item.height) {
					metaText = item.width + '×' + item.height + ' · ' + metaText;
				}
				body.appendChild(el('div', 'pix-up-preview-meta', metaText));

				var actions = el('div', 'pix-up-preview-actions');
				var moveWrap = el('div', '');
				moveWrap.style.display = 'flex';
				moveWrap.style.gap = '4px';

				var leftBtn = el('button', 'pix-up-mini-btn', '←');
				leftBtn.type = 'button';
				leftBtn.title = 'Move left';
				leftBtn.disabled = idx === 0;
				leftBtn.addEventListener('click', function () {
					var tmp = items[idx - 1];
					items[idx - 1] = items[idx];
					items[idx] = tmp;
					renderPreviews();
				});
				moveWrap.appendChild(leftBtn);

				var rightBtn = el('button', 'pix-up-mini-btn', '→');
				rightBtn.type = 'button';
				rightBtn.title = 'Move right';
				rightBtn.disabled = idx === items.length - 1;
				rightBtn.addEventListener('click', function () {
					var tmp = items[idx + 1];
					items[idx + 1] = items[idx];
					items[idx] = tmp;
					renderPreviews();
				});
				moveWrap.appendChild(rightBtn);
				actions.appendChild(moveWrap);

				var rmBtn = el('button', 'pix-up-mini-btn is-danger', 'Remove');
				rmBtn.type = 'button';
				rmBtn.addEventListener('click', function () {
					try { URL.revokeObjectURL(item.url); } catch (e) {}
					items.splice(idx, 1);
					if (items.length === 0) {
						pngParsedOnce = false;
						if (els.pngPill) {
							els.pngPill.hidden = true;
						}
					}
					renderPreviews();
				});
				actions.appendChild(rmBtn);
				body.appendChild(actions);
				card.appendChild(body);
				els.previews.appendChild(card);
			});
		}

		var lastAutoTitle = '';

		function applyPngMeta(parsed) {
			if (!parsed) {
				return;
			}
			var gen = parsed.gen || null;
			var pix = parsed.pix || null;
			var genApplied = false;
			var pixApplied = false;

			if (gen) {
				if (gen.generator && !els.genGenerator.value.trim()) {
					els.genGenerator.value = gen.generator;
					genApplied = true;
				}
				if (gen.model && !els.genModel.value.trim()) {
					els.genModel.value = gen.model;
					genApplied = true;
				}
				if (gen.params && !els.genParams.value.trim()) {
					els.genParams.value = gen.params;
					genApplied = true;
				}
				if (gen.prompt && !els.genPrompt.value.trim()) {
					els.genPrompt.value = gen.prompt;
					genApplied = true;
				}
				if (gen.negative && !els.genNegative.value.trim()) {
					els.genNegative.value = gen.negative;
					genApplied = true;
				}
				if (genApplied) {
					els.genDetails.open = true;
				}
			}

			if (pix) {
				var curTitle = els.title.value.trim();
				if (pix.title && (!curTitle || curTitle === lastAutoTitle)) {
					els.title.value = String(pix.title);
					lastAutoTitle = String(pix.title);
					pixApplied = true;
				}
				var desc = pix.caption || pix.alt_text || '';
				if (desc && !els.caption.value.trim()) {
					els.caption.value = String(desc);
					pixApplied = true;
				}
				if (pix.age_rating && ratings.some(function (r) { return r.slug === pix.age_rating; })) {
					selectedRating = pix.age_rating;
					syncRatingChips();
					pixApplied = true;
				}
				if (pix.ai_origin && origins.some(function (o) { return o.slug === pix.ai_origin; })) {
					selectedOrigin = pix.ai_origin;
					syncOriginChips();
					pixApplied = true;
				}
				if (Array.isArray(pix.categories) && pix.categories.length && categories.length && !selectedCatIds.length) {
					pix.categories.forEach(function (slug) {
						var match = categories.find(function (c) { return c.slug === slug; });
						if (match && selectedCatIds.indexOf(match.id) === -1) {
							selectedCatIds.push(match.id);
						}
					});
					if (selectedCatIds.length) {
						syncCatChips();
						pixApplied = true;
					}
				}
				if (Array.isArray(pix.tags) && pix.tags.length && !els.tags.value.trim()) {
					els.tags.value = pix.tags.join(', ');
					pixApplied = true;
				}
				if (Array.isArray(pix.series) && pix.series.length && !els.series.value.trim()) {
					els.series.value = pix.series.join(', ');
					pixApplied = true;
				}
			} else if (genApplied && !selectedOrigin && origins.some(function (o) { return o.slug === 'ai-generated'; })) {
				selectedOrigin = 'ai-generated';
				syncOriginChips();
			}

			if (genApplied || pixApplied) {
				if (genApplied && pixApplied) {
					els.pngPill.textContent = '✓ Extracted Pix catalog & AI generation metadata from PNG';
				} else if (pixApplied) {
					els.pngPill.textContent = '✓ Extracted Pix catalog metadata from PNG';
				} else {
					els.pngPill.textContent = '✓ Extracted AI generation metadata from PNG';
				}
				els.pngPill.hidden = false;
			}
		}

		function checkDuplicatesForItem(itemObj) {
			if (!cfg.duplicatesCheckUrl || !itemObj || !itemObj.file) {
				return;
			}
			Promise.all([computeFileSha256(itemObj.file), computeImageDhash(itemObj.url)])
				.then(function (pair) {
					var sha256 = pair[0] || '';
					var dhash = pair[1] || '';
					if (!sha256 && !dhash) {
						return null;
					}
					return fetch(cfg.duplicatesCheckUrl, {
						method: 'POST',
						credentials: 'same-origin',
						headers: {
							'Content-Type': 'application/json',
							'X-WP-Nonce': cfg.nonce
						},
						body: JSON.stringify({ name: itemObj.file.name, sha256: sha256, dhash: dhash })
					}).then(function (resp) { return resp.ok ? resp.json() : null; });
				})
				.then(function (data) {
					if (!data || !data.has_duplicates || !Array.isArray(data.results)) {
						return;
					}
					var matches = (data.results[0] && Array.isArray(data.results[0].matches)) ? data.results[0].matches : [];
					if (!matches.length || !els.dupBanner) {
						return;
					}
					renderDuplicateBanner(matches);
				})
				.catch(function () {
					// Duplicate pre-check is advisory; server also verifies on submit.
				});
		}

		function renderDuplicateBanner(matches) {
			if (!els.dupBanner) {
				return;
			}
			els.dupBanner.innerHTML = '';
			els.dupBanner.hidden = false;
			els.dupBanner.appendChild(el('strong', 'pix-up-dup-title', 'Possible duplicate detected'));
			var list = el('div', 'pix-up-dup-list');
			matches.slice(0, 4).forEach(function (m) {
				var row = el('div', 'pix-up-dup-row');
				if (m.thumbnail_url) {
					var img = el('img', 'pix-up-dup-thumb');
					img.src = m.thumbnail_url;
					img.alt = m.title || '';
					row.appendChild(img);
				}
				var info = el('div', 'pix-up-dup-info');
				var titleLink = el('a', '', m.title || ('Post #' + m.post_id));
				titleLink.href = m.url || m.edit_url || '#';
				titleLink.target = '_blank';
				titleLink.rel = 'noopener noreferrer';
				info.appendChild(titleLink);
				var badgeText = m.match_type === 'exact'
					? 'Exact Match · ' + (m.status || '')
					: 'Similar (dist ' + m.distance + ') · ' + (m.status || '');
				info.appendChild(el('span', 'pix-up-dup-badge', badgeText));
				row.appendChild(info);
				list.appendChild(row);
			});
			els.dupBanner.appendChild(list);

			var overrideLabel = el('label', 'pix-up-dup-override');
			var cb = document.createElement('input');
			cb.type = 'checkbox';
			cb.checked = Boolean(els.ignoreDuplicates && els.ignoreDuplicates.checked);
			els.ignoreDuplicates = cb;
			overrideLabel.appendChild(cb);
			overrideLabel.appendChild(el('span', '', 'Upload anyway (ignore duplicate warning)'));
			els.dupBanner.appendChild(overrideLabel);
		}

		function addFiles(fileList) {
			showError('');
			var incoming = Array.prototype.slice.call(fileList || []);
			if (!incoming.length) {
				return;
			}
			var skipped = [];
			incoming.forEach(function (file) {
				if (items.length >= maxFiles) {
					skipped.push(file.name + ' (max ' + maxFiles + ' files)');
					return;
				}
				if (ALLOWED_TYPES.indexOf(file.type) === -1) {
					skipped.push(file.name + ' (unsupported type)');
					return;
				}
				if (maxBytes > 0 && file.size > maxBytes) {
					skipped.push(file.name + ' (exceeds ' + formatBytes(maxBytes) + ')');
					return;
				}
				var obj = {
					id: nextItemId++,
					file: file,
					url: URL.createObjectURL(file),
					width: 0,
					height: 0
				};
				items.push(obj);

				var probe = new Image();
				probe.onload = function () {
					obj.width = probe.naturalWidth;
					obj.height = probe.naturalHeight;
					renderPreviews();
				};
				probe.src = obj.url;

				if (items.length === 1 && !els.title.value.trim()) {
					lastAutoTitle = cleanTitleFromFilename(file.name);
					els.title.value = lastAutoTitle;
				}
				if (!pngParsedOnce && file.type === 'image/png') {
					pngParsedOnce = true;
					parsePngMetadata(file).then(applyPngMeta);
				}
				checkDuplicatesForItem(obj);
			});
			renderPreviews();
			if (skipped.length) {
				showError('Skipped: ' + skipped.join(', '));
			}
		}

		function syncRatingChips() {
			els.ratingGroup.querySelectorAll('.pix-up-chip').forEach(function (c) {
				var active = c.getAttribute('data-value') === selectedRating;
				c.classList.toggle('is-active', active);
				c.setAttribute('aria-pressed', active ? 'true' : 'false');
			});
		}

		function syncOriginChips() {
			els.originGroup.querySelectorAll('.pix-up-chip').forEach(function (c) {
				var active = c.getAttribute('data-value') === selectedOrigin;
				c.classList.toggle('is-active', active);
				c.setAttribute('aria-pressed', active ? 'true' : 'false');
			});
		}

		function syncCatChips() {
			if (!els.catGroup) {
				return;
			}
			els.catGroup.querySelectorAll('.pix-up-chip').forEach(function (c) {
				var id = parseInt(c.getAttribute('data-value'), 10);
				var active = selectedCatIds.indexOf(id) !== -1;
				c.classList.toggle('is-active', active);
				c.setAttribute('aria-pressed', active ? 'true' : 'false');
			});
		}

		function syncStatusBtns() {
			els.statusGroup.querySelectorAll('.pix-up-seg-btn').forEach(function (b) {
				var active = b.getAttribute('data-value') === selectedStatus;
				b.classList.toggle('is-active', active);
				b.setAttribute('aria-pressed', active ? 'true' : 'false');
			});
			updateSubmitLabel();
		}

		function renderSuccess(data) {
			root.innerHTML = '';
			var card = el('div', 'pix-up-success');
			if (data.thumbnailUrl) {
				var thumb = el('div', 'pix-up-success-thumb');
				var img = el('img');
				img.src = data.thumbnailUrl;
				img.alt = data.title || '';
				thumb.appendChild(img);
				card.appendChild(thumb);
			}
			card.appendChild(el('span', 'pix-up-status-badge', data.status || 'pending'));
			card.appendChild(el('h2', '', data.title || 'Artwork Uploaded'));
			var countMsg = (data.imageCount || 1) === 1 ? '1 image uploaded' : (String(data.imageCount) + ' images uploaded');
			if (data.aiResult && data.aiResult.providerLabel) {
				countMsg += ' and reclassified by ' + data.aiResult.providerLabel;
			}
			card.appendChild(el('p', '', countMsg + '.'));
			if (data.aiWarning) {
				card.appendChild(el('div', 'pix-up-warn', data.aiWarning));
			}

			var actions = el('div', 'pix-up-success-actions');
			if (data.viewUrl) {
				var view = el('a', 'pix-btn pix-btn-primary', data.status === 'publish' ? 'View Artwork' : 'Preview Artwork');
				view.href = data.viewUrl;
				actions.appendChild(view);
			}
			if (data.status === 'pending' && (data.reviewUrl || cfg.reviewUrl)) {
				var rev = el('a', 'pix-btn pix-btn-secondary', 'Open Review Queue');
				rev.href = data.reviewUrl || cfg.reviewUrl;
				actions.appendChild(rev);
			}
			if (data.editUrl) {
				var edit = el('a', 'pix-btn pix-btn-secondary', 'Edit in wp-admin');
				edit.href = data.editUrl;
				actions.appendChild(edit);
			}
			var another = el('button', 'pix-btn pix-btn-secondary', 'Upload Another');
			another.type = 'button';
			another.addEventListener('click', function () {
				revokeAll();
				selectedCatIds = [];
				selectedOrigin = '';
				pngParsedOnce = false;
				build();
			});
			actions.appendChild(another);

			card.appendChild(actions);
			root.appendChild(card);
		}

		function setBusy(flag) {
			busy = flag;
			els.submitBtn.disabled = flag;
			els.fileInput.disabled = flag;
			els.progressWrap.hidden = !flag;
			if (flag) {
				els.submitBtn.textContent = 'Uploading…';
			} else {
				updateSubmitLabel();
			}
		}

		function handleSubmit(e) {
			e.preventDefault();
			if (busy) {
				return;
			}
			showError('');
			if (!items.length) {
				showError('Please select at least one image to upload.');
				return;
			}

			var runAi = Boolean(els.runAi && els.runAi.checked);
			var confirmExplicit = false;
			if (runAi && warnSlugs.indexOf(selectedRating) !== -1) {
				var provLabel = (opts.aiProvider && opts.aiProvider.label) || 'your AI agent';
				if (!window.confirm('This artwork is rated ' + selectedRating.toUpperCase() + '. Send it to ' + provLabel + ' for reclassification after upload?')) {
					runAi = false;
				} else {
					confirmExplicit = true;
				}
			}

			var fd = new FormData();
			items.forEach(function (it) {
				fd.append('files[]', it.file, it.file.name);
			});
			fd.append('title', els.title.value.trim());
			fd.append('caption', els.caption.value.trim());
			fd.append('age_rating', selectedRating);
			fd.append('ai_origin', selectedOrigin);
			fd.append('categories', JSON.stringify(selectedCatIds));
			fd.append('tags', els.tags.value.trim());
			fd.append('series', els.series.value.trim());
			fd.append('gen_generator', els.genGenerator.value.trim());
			fd.append('gen_model', els.genModel.value.trim());
			fd.append('gen_params', els.genParams.value.trim());
			fd.append('gen_prompt', els.genPrompt.value.trim());
			fd.append('gen_negative_prompt', els.genNegative.value.trim());
			fd.append('gen_show_prompt', els.genShowPrompt.checked ? '1' : '0');
			fd.append('status', selectedStatus);
			if (els.ignoreDuplicates && els.ignoreDuplicates.checked) {
				fd.append('ignore_duplicates', '1');
			}
			if (runAi) {
				fd.append('run_ai', '1');
				fd.append('confirm_explicit', confirmExplicit ? '1' : '0');
				if (els.aiProvider) {
					fd.append('ai_provider', els.aiProvider.value || '');
				}
			}

			setBusy(true);
			els.progressFill.style.width = '5%';

			var xhr = new XMLHttpRequest();
			xhr.open('POST', cfg.uploadUrl, true);
			xhr.withCredentials = true;
			xhr.setRequestHeader('X-WP-Nonce', cfg.nonce);

			xhr.upload.onprogress = function (ev) {
				if (ev.lengthComputable && ev.total > 0) {
					var pct = Math.min(95, Math.round((ev.loaded / ev.total) * 95));
					els.progressFill.style.width = pct + '%';
				}
			};

			xhr.onload = function () {
				var data = {};
				try {
					data = JSON.parse(xhr.responseText || '{}');
				} catch (err) {}
				if (xhr.status >= 200 && xhr.status < 300) {
					els.progressFill.style.width = '100%';
					revokeAll();
					renderSuccess(data);
				} else {
					setBusy(false);
					showError((data && data.message) || ('Upload failed (HTTP ' + xhr.status + ').'));
				}
			};

			xhr.onerror = function () {
				setBusy(false);
				showError('Network error during upload. Please try again.');
			};

			xhr.send(fd);
		}

		function field(labelText, control) {
			var wrap = el('div', 'pix-up-field');
			wrap.appendChild(el('label', 'pix-up-label', labelText));
			wrap.appendChild(control);
			return wrap;
		}

		function build() {
			root.innerHTML = '';

			// Header
			var header = el('div', 'pix-up-header');
			var hLeft = el('div');
			hLeft.appendChild(el('h1', '', 'Upload Artwork'));
			hLeft.appendChild(el('p', 'pix-up-header-sub', 'Drop single images or multi-image sets. PNG generation metadata is detected locally in your browser.'));
			header.appendChild(hLeft);

			var hLinks = el('div', 'pix-up-header-links');
			if (cfg.reviewUrl) {
				var rLink = el('a', 'pix-btn pix-btn-secondary', 'Review Queue');
				rLink.href = cfg.reviewUrl;
				hLinks.appendChild(rLink);
			}
			if (cfg.homeUrl) {
				var gLink = el('a', 'pix-btn pix-btn-secondary', 'Gallery');
				gLink.href = cfg.homeUrl;
				hLinks.appendChild(gLink);
			}
			header.appendChild(hLinks);
			root.appendChild(header);

			var form = el('form', 'pix-up-grid');
			form.addEventListener('submit', handleSubmit);

			// Left Column — Dropzone & Previews
			var left = el('div', 'pix-up-card');
			var dz = el('div', 'pix-up-dropzone');
			dz.tabIndex = 0;
			var icon = el('div', 'pix-up-dropzone-icon');
			icon.innerHTML = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>';
			dz.appendChild(icon);
			dz.appendChild(el('p', 'pix-up-dropzone-title', 'Drop artwork here or click to browse'));
			dz.appendChild(el('p', 'pix-up-dropzone-hint', 'PNG, JPEG, WebP, or GIF · Up to ' + maxFiles + ' images' + (maxBytes ? (' · Max ' + formatBytes(maxBytes) + ' each') : '') + ' · Paste from clipboard supported'));

			els.fileInput = el('input', 'pix-up-file-input');
			els.fileInput.type = 'file';
			els.fileInput.multiple = true;
			els.fileInput.accept = ALLOWED_TYPES.join(',');
			els.fileInput.addEventListener('change', function () {
				addFiles(els.fileInput.files);
				els.fileInput.value = '';
			});
			dz.appendChild(els.fileInput);

			['dragenter', 'dragover'].forEach(function (evName) {
				dz.addEventListener(evName, function (e) {
					e.preventDefault();
					dz.classList.add('is-dragover');
				});
			});
			['dragleave', 'drop'].forEach(function (evName) {
				dz.addEventListener(evName, function (e) {
					e.preventDefault();
					dz.classList.remove('is-dragover');
				});
			});
			dz.addEventListener('drop', function (e) {
				if (e.dataTransfer && e.dataTransfer.files) {
					addFiles(e.dataTransfer.files);
				}
			});
			left.appendChild(dz);

			els.pngPill = el('div', 'pix-up-png-pill', '✓ Extracted AI generation metadata from PNG');
			els.pngPill.hidden = true;
			left.appendChild(els.pngPill);

			els.dupBanner = el('div', 'pix-up-dup-banner');
			els.dupBanner.hidden = true;
			left.appendChild(els.dupBanner);

			els.previews = el('div', 'pix-up-previews');
			left.appendChild(els.previews);
			form.appendChild(left);

			// Right Column — Metadata & Submit
			var right = el('div', 'pix-up-card');

			els.title = el('input', 'pix-up-input');
			els.title.type = 'text';
			els.title.maxLength = 200;
			els.title.placeholder = 'Artwork title (defaults to filename)';
			right.appendChild(field('Title', els.title));

			els.caption = el('textarea', 'pix-up-textarea');
			els.caption.placeholder = 'Optional description or artist notes…';
			right.appendChild(field('Caption / Description', els.caption));

			// Age Rating
			els.ratingGroup = el('div', 'pix-up-chips');
			ratings.forEach(function (r) {
				var btn = el('button', 'pix-up-chip', r.label);
				btn.type = 'button';
				btn.title = r.name || r.label;
				btn.setAttribute('data-value', r.slug);
				btn.addEventListener('click', function () {
					selectedRating = r.slug;
					syncRatingChips();
				});
				els.ratingGroup.appendChild(btn);
			});
			right.appendChild(field('Age Rating', els.ratingGroup));
			syncRatingChips();

			// AI Origin
			els.originGroup = el('div', 'pix-up-chips');
			[{ slug: '', label: 'None' }].concat(origins).forEach(function (o) {
				var btn = el('button', 'pix-up-chip', o.label);
				btn.type = 'button';
				btn.setAttribute('data-value', o.slug);
				btn.addEventListener('click', function () {
					selectedOrigin = o.slug;
					syncOriginChips();
				});
				els.originGroup.appendChild(btn);
			});
			right.appendChild(field('AI Origin', els.originGroup));
			syncOriginChips();

			// Categories
			if (categories.length) {
				els.catGroup = el('div', 'pix-up-chips');
				categories.forEach(function (c) {
					var btn = el('button', 'pix-up-chip', c.name);
					btn.type = 'button';
					btn.setAttribute('data-value', String(c.id));
					btn.addEventListener('click', function () {
						var idx = selectedCatIds.indexOf(c.id);
						if (idx === -1) {
							selectedCatIds.push(c.id);
						} else {
							selectedCatIds.splice(idx, 1);
						}
						syncCatChips();
					});
					els.catGroup.appendChild(btn);
				});
				right.appendChild(field('Categories', els.catGroup));
				syncCatChips();
			}

			// Tags + Popular quick-add chips
			var tagWrap = el('div', '');
			tagWrap.style.display = 'flex';
			tagWrap.style.flexDirection = 'column';
			tagWrap.style.gap = '6px';
			els.tags = el('input', 'pix-up-input');
			els.tags.type = 'text';
			els.tags.placeholder = 'anime, portrait, sunset (comma-separated)';
			els.tags.setAttribute('data-pix-autocomplete', 'post_tag');
			els.tags.setAttribute('autocomplete', 'off');
			tagWrap.appendChild(els.tags);
			if (popularTags.length) {
				var qWrap = el('div', 'pix-up-quick-tags');
				popularTags.forEach(function (tagName) {
					var chip = el('button', 'pix-up-quick-tag', '+ ' + tagName);
					chip.type = 'button';
					chip.addEventListener('click', function () {
						var current = els.tags.value.split(',').map(function (t) { return t.trim(); }).filter(Boolean);
						if (current.map(function (t) { return t.toLowerCase(); }).indexOf(tagName.toLowerCase()) === -1) {
							current.push(tagName);
							els.tags.value = current.join(', ');
						}
					});
					qWrap.appendChild(chip);
				});
				tagWrap.appendChild(qWrap);
			}
			right.appendChild(field('Tags', tagWrap));

			// Series
			els.series = el('input', 'pix-up-input');
			els.series.type = 'text';
			els.series.placeholder = 'Optional series name (comma-separate for several)';
			els.series.setAttribute('data-pix-autocomplete', 'pix_series');
			els.series.setAttribute('autocomplete', 'off');
			if (seriesList.length) {
				var dl = el('datalist');
				dl.id = 'pix-up-series-list';
				seriesList.forEach(function (s) {
					var o = el('option');
					o.value = s.name;
					dl.appendChild(o);
				});
				els.series.setAttribute('list', dl.id);
				right.appendChild(dl);
			}
			right.appendChild(field('Series', els.series));

			// Generation Details (collapsible)
			els.genDetails = el('details', 'pix-up-details');
			els.genDetails.appendChild(el('summary', '', 'AI Generation Details (optional)'));
			var genBody = el('div', 'pix-up-details-body');

			var twoCol = el('div', 'pix-up-two-col');
			els.genGenerator = el('input', 'pix-up-input');
			els.genGenerator.type = 'text';
			els.genGenerator.placeholder = 'ComfyUI, Draw Things, A1111';
			twoCol.appendChild(field('Generator', els.genGenerator));

			els.genModel = el('input', 'pix-up-input');
			els.genModel.type = 'text';
			els.genModel.placeholder = 'SDXL, Flux, Illustrious';
			twoCol.appendChild(field('Model', els.genModel));
			genBody.appendChild(twoCol);

			els.genParams = el('input', 'pix-up-input');
			els.genParams.type = 'text';
			els.genParams.placeholder = 'Steps: 28, Sampler: Euler A, Seed: 12345';
			genBody.appendChild(field('Parameters', els.genParams));

			els.genPrompt = el('textarea', 'pix-up-textarea is-mono');
			els.genPrompt.placeholder = 'Positive prompt…';
			genBody.appendChild(field('Positive Prompt', els.genPrompt));

			els.genNegative = el('textarea', 'pix-up-textarea is-mono');
			els.genNegative.placeholder = 'Negative prompt…';
			genBody.appendChild(field('Negative Prompt', els.genNegative));

			var showLabel = el('label', 'pix-up-check');
			els.genShowPrompt = el('input');
			els.genShowPrompt.type = 'checkbox';
			els.genShowPrompt.checked = true;
			showLabel.appendChild(els.genShowPrompt);
			showLabel.appendChild(el('span', '', 'Show prompt & model publicly on artwork page'));
			genBody.appendChild(showLabel);

			els.genDetails.appendChild(genBody);
			right.appendChild(els.genDetails);

			// Optional AI Agent Reclassification
			if (opts.aiAvailable) {
				var aiBox = el('div', 'pix-up-ai-box');
				var aiLabel = el('label', 'pix-up-check');
				els.runAi = el('input');
				els.runAi.type = 'checkbox';
				aiLabel.appendChild(els.runAi);
				aiLabel.appendChild(el('span', '', 'Run AI Agent reclassification after upload'));
				aiBox.appendChild(aiLabel);

				if (Array.isArray(opts.aiProviders) && opts.aiProviders.length > 1) {
					els.aiProvider = el('select', 'pix-up-select');
					opts.aiProviders.forEach(function (prov) {
						var op = el('option', '', prov.label);
						op.value = prov.id;
						if (opts.aiProvider && opts.aiProvider.id === prov.id) {
							op.selected = true;
						}
						els.aiProvider.appendChild(op);
					});
					aiBox.appendChild(els.aiProvider);
				}
				right.appendChild(aiBox);
			}

			// Status Selector
			els.statusGroup = el('div', 'pix-up-segmented');
			var statuses = [{ value: 'pending', label: 'Send to Review' }];
			if (opts.canPublish) {
				statuses.push({ value: 'publish', label: 'Publish Now' });
			}
			statuses.push({ value: 'draft', label: 'Save Draft' });
			statuses.forEach(function (st) {
				var b = el('button', 'pix-up-seg-btn', st.label);
				b.type = 'button';
				b.setAttribute('data-value', st.value);
				b.addEventListener('click', function () {
					selectedStatus = st.value;
					syncStatusBtns();
				});
				els.statusGroup.appendChild(b);
			});
			right.appendChild(field('Destination', els.statusGroup));

			// Error, Progress, Submit
			els.error = el('div', 'pix-up-error');
			els.error.hidden = true;
			right.appendChild(els.error);

			els.progressWrap = el('div', 'pix-up-progress');
			els.progressWrap.hidden = true;
			els.progressFill = el('div', 'pix-up-progress-fill');
			els.progressWrap.appendChild(els.progressFill);
			right.appendChild(els.progressWrap);

			els.submitBtn = el('button', 'pix-up-submit-btn', 'Upload for Review');
			els.submitBtn.type = 'submit';
			right.appendChild(els.submitBtn);

			syncStatusBtns();
			form.appendChild(right);
			root.appendChild(form);
			window.dispatchEvent(new CustomEvent('pix:init-autocomplete', { detail: { root: root } }));
		}

		// Allow pasting images directly from clipboard anywhere on the upload page.
		document.addEventListener('paste', function (e) {
			if (!root.querySelector('form') || busy || !e.clipboardData || !e.clipboardData.files || !e.clipboardData.files.length) {
				return;
			}
			var imgFiles = Array.prototype.slice.call(e.clipboardData.files).filter(function (f) {
				return ALLOWED_TYPES.indexOf(f.type) !== -1;
			});
			if (imgFiles.length) {
				addFiles(imgFiles);
			}
		});

		build();
	});
})();
