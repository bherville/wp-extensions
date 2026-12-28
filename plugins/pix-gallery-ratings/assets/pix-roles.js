/* Pix Gallery & Content Ratings — Front-end Roles & Permissions Manager */
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var root = document.querySelector('[data-pix-roles-app]');
		var cfg = window.pixRolesConfig;
		if (!root || !cfg || !cfg.restBase) {
			return;
		}

		function el(tag, props, children) {
			var node = document.createElement(tag);
			if (props) {
				Object.keys(props).forEach(function (k) {
					var v = props[k];
					if (v === null || v === undefined || v === false) {
						return;
					}
					if (k === 'className') {
						node.className = v;
					} else if (k === 'text') {
						node.textContent = v;
					} else if (k.indexOf('on') === 0 && typeof v === 'function') {
						node.addEventListener(k.slice(2).toLowerCase(), v);
					} else if (v === true) {
						node.setAttribute(k, k === 'checked' || k === 'disabled' || k === 'selected' || k === 'open' ? '' : 'true');
						if (k === 'checked' || k === 'disabled' || k === 'selected' || k === 'open') {
							node[k] = true;
						}
					} else {
						node.setAttribute(k, String(v));
					}
				});
			}
			if (Array.isArray(children)) {
				children.forEach(function (c) {
					if (c === null || c === undefined || c === false) {
						return;
					}
					node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
				});
			}
			return node;
		}

		function slugify(str) {
			return String(str || '')
				.toLowerCase()
				.replace(/[^a-z0-9_]+/g, '_')
				.replace(/^_+|_+$/g, '')
				.replace(/_+/g, '_')
				.replace(/^[0-9_]+/, '')
				.slice(0, 40);
		}

		var state = {
			data: cfg.initialState || null,
			tab: 'roles', // 'roles' | 'caps' | 'users'
			selectedRoleSlug: '',
			draftCaps: {},
			draftName: '',
			dirty: false,
			roleSearch: '',
			autoSyncWp: true,
			wpAccordionOpen: false,
			busy: false,
			userSearch: '',
			userRoleFilter: '',
			userPage: 1,
			userDraftRoles: {},
			modal: null, // { type, ... }
			toast: null
		};

		var toastTimer = 0;
		var searchTimer = 0;
		var pendingFocus = null; // { id: 'role-search' | 'user-search', start: number, end: number }

		function ensureSelectedRole() {
			var roles = (state.data && state.data.roles) || [];
			if (!roles.length) {
				state.selectedRoleSlug = '';
				state.draftCaps = {};
				state.draftName = '';
				state.dirty = false;
				return;
			}
			var found = roles.filter(function (r) { return r.slug === state.selectedRoleSlug; })[0];
			if (!found) {
				found = roles.filter(function (r) { return r.slug === 'pix_reviewer'; })[0] || roles[0];
				selectRole(found.slug, true);
			}
		}

		function getRoleBySlug(slug) {
			var roles = (state.data && state.data.roles) || [];
			for (var i = 0; i < roles.length; i++) {
				if (roles[i].slug === slug) {
					return roles[i];
				}
			}
			return null;
		}

		function selectRole(slug, skipConfirm) {
			if (!skipConfirm && state.dirty) {
				if (!window.confirm('Discard unsaved changes to this role?')) {
					return;
				}
			}
			var role = getRoleBySlug(slug);
			if (!role) {
				return;
			}
			state.selectedRoleSlug = role.slug;
			state.draftCaps = Object.assign({}, role.caps || {});
			state.draftName = role.name || role.slug;
			state.dirty = false;
			render();
		}

		function showToast(msg, type) {
			window.clearTimeout(toastTimer);
			state.toast = { msg: msg, type: type || 'success' };
			renderToast();
			toastTimer = window.setTimeout(function () {
				state.toast = null;
				renderToast();
			}, 3200);
		}

		var toastEl = null;
		function renderToast() {
			if (!toastEl) {
				toastEl = el('div', { className: 'pix-roles-toast', role: 'status', 'aria-live': 'polite' });
				document.body.appendChild(toastEl);
			}
			if (!state.toast) {
				toastEl.classList.remove('is-visible');
				return;
			}
			toastEl.textContent = state.toast.msg;
			toastEl.className = 'pix-roles-toast is-visible ' + (state.toast.type === 'error' ? 'is-error' : 'is-success');
		}

		function apiFetch(path, options) {
			var url = String(cfg.restBase).replace(/\/$/, '') + path;
			var opts = Object.assign({
				method: 'GET',
				credentials: 'same-origin',
				headers: {
					'X-WP-Nonce': cfg.nonce || ''
				}
			}, options || {});
			if (opts.body && typeof opts.body !== 'string') {
				opts.headers['Content-Type'] = 'application/json';
				opts.body = JSON.stringify(opts.body);
			}
			return fetch(url, opts).then(function (resp) {
				return resp.json().catch(function () { return {}; }).then(function (data) {
					if (!resp.ok) {
						throw new Error((data && data.message) ? data.message : ('Request failed (HTTP ' + resp.status + ')'));
					}
					return data;
				});
			});
		}

		function refreshUsers(pageOverride) {
			var page = typeof pageOverride === 'number' ? pageOverride : state.userPage;
			var params = [];
			if (state.userSearch.trim()) {
				params.push('search=' + encodeURIComponent(state.userSearch.trim()));
			}
			if (state.userRoleFilter) {
				params.push('role=' + encodeURIComponent(state.userRoleFilter));
			}
			params.push('page=' + encodeURIComponent(String(page)));
			params.push('per_page=25');
			return apiFetch('/state?' + params.join('&'))
				.then(function (data) {
					state.data = data;
					state.userPage = data.usersPage || 1;
					state.userDraftRoles = {};
					render();
				})
				.catch(function (err) {
					showToast(err.message, 'error');
				});
		}

		function handleSaveRole() {
			var role = getRoleBySlug(state.selectedRoleSlug);
			if (!role || state.busy) {
				return;
			}
			state.busy = true;
			render();
			var payload = {
				role: role.slug,
				caps: Object.assign({}, state.draftCaps)
			};
			if (role.canRename && state.draftName.trim()) {
				payload.name = state.draftName.trim();
			}
			apiFetch('/save', { method: 'POST', body: payload })
				.then(function (res) {
					state.data = res.state;
					selectRole(role.slug, true);
					showToast('Saved permissions for ' + (payload.name || role.name) + '.', 'success');
				})
				.catch(function (err) {
					showToast(err.message, 'error');
				})
				.finally(function () {
					state.busy = false;
					render();
				});
		}

		function handleCreateRole(name, slug, cloneFrom) {
			if (state.busy) {
				return;
			}
			state.busy = true;
			render();
			apiFetch('/create', {
				method: 'POST',
				body: { name: name, slug: slug, clone_from: cloneFrom || '' }
			})
				.then(function (res) {
					state.data = res.state;
					state.modal = null;
					selectRole(res.created, true);
					showToast('Created role "' + name + '".', 'success');
				})
				.catch(function (err) {
					showToast(err.message, 'error');
				})
				.finally(function () {
					state.busy = false;
					render();
				});
		}

		function handleDeleteRole(roleSlug, reassignTo) {
			if (state.busy) {
				return;
			}
			state.busy = true;
			render();
			apiFetch('/delete', {
				method: 'POST',
				body: { role: roleSlug, reassign_to: reassignTo }
			})
				.then(function (res) {
					state.data = res.state;
					state.modal = null;
					state.selectedRoleSlug = '';
					state.dirty = false;
					ensureSelectedRole();
					selectRole(state.selectedRoleSlug, true);
					showToast('Deleted role' + (res.reassigned ? (' and reassigned ' + res.reassigned + ' user(s)') : '') + '.', 'success');
				})
				.catch(function (err) {
					showToast(err.message, 'error');
				})
				.finally(function () {
					state.busy = false;
					render();
				});
		}

		function handleResetDefaults() {
			if (state.busy) {
				return;
			}
			state.busy = true;
			render();
			apiFetch('/reset-defaults', { method: 'POST', body: {} })
				.then(function (res) {
					state.data = res.state;
					state.modal = null;
					selectRole(state.selectedRoleSlug || 'pix_reviewer', true);
					showToast('Restored default Pix roles and capabilities.', 'success');
				})
				.catch(function (err) {
					showToast(err.message, 'error');
				})
				.finally(function () {
					state.busy = false;
					render();
				});
		}

		function handleCreateCap(label, slug, description) {
			if (state.busy) {
				return;
			}
			state.busy = true;
			render();
			apiFetch('/capabilities/create', {
				method: 'POST',
				body: { label: label, slug: slug, description: description || '' }
			})
				.then(function (res) {
					state.data = res.state;
					if (state.selectedRoleSlug) {
						var r = getRoleBySlug(state.selectedRoleSlug);
						if (r && state.draftCaps[res.created] === undefined) {
							state.draftCaps[res.created] = false;
						}
					}
					showToast('Created custom permission "' + res.created + '".', 'success');
				})
				.catch(function (err) {
					showToast(err.message, 'error');
				})
				.finally(function () {
					state.busy = false;
					render();
				});
		}

		function handleDeleteCap(slug) {
			if (state.busy) {
				return;
			}
			state.busy = true;
			render();
			apiFetch('/capabilities/delete', {
				method: 'POST',
				body: { slug: slug }
			})
				.then(function (res) {
					state.data = res.state;
					state.modal = null;
					delete state.draftCaps[slug];
					showToast('Deleted custom permission "' + slug + '".', 'success');
				})
				.catch(function (err) {
					showToast(err.message, 'error');
				})
				.finally(function () {
					state.busy = false;
					render();
				});
		}

		function handleAssignUserRole(userId, newRole) {
			if (state.busy) {
				return;
			}
			state.busy = true;
			render();
			apiFetch('/users/assign', {
				method: 'POST',
				body: { user_id: userId, role: newRole }
			})
				.then(function () {
					return refreshUsers(state.userPage);
				})
				.then(function () {
					showToast('Updated user role.', 'success');
				})
				.catch(function (err) {
					showToast(err.message, 'error');
				})
				.finally(function () {
					state.busy = false;
					render();
				});
		}

		function renderToolbar() {
			var d = state.data || {};
			var rolesCount = (d.roles || []).length;
			var customCapsCount = (d.customCaps || []).length;
			var usersCount = d.totalUsers || 0;

			return el('div', { className: 'pix-roles-toolbar' }, [
				el('div', { className: 'pix-roles-toolbar-left' }, [
					el('h1', { className: 'pix-roles-title', text: 'Roles & Permissions' }),
					el('span', { className: 'pix-roles-stat-pill', text: rolesCount + ' roles' }),
					el('span', { className: 'pix-roles-stat-pill', text: customCapsCount + ' custom perms' }),
					el('span', { className: 'pix-roles-stat-pill', text: usersCount + ' users' })
				]),
				el('div', { className: 'pix-roles-tabs', role: 'tablist' }, [
					el('button', {
						type: 'button',
						role: 'tab',
						className: 'pix-roles-tab' + (state.tab === 'roles' ? ' is-active' : ''),
						'aria-selected': state.tab === 'roles' ? 'true' : 'false',
						text: 'Roles & Permissions',
						onClick: function () { state.tab = 'roles'; render(); }
					}),
					el('button', {
						type: 'button',
						role: 'tab',
						className: 'pix-roles-tab' + (state.tab === 'caps' ? ' is-active' : ''),
						'aria-selected': state.tab === 'caps' ? 'true' : 'false',
						text: 'Custom Permissions',
						onClick: function () { state.tab = 'caps'; render(); }
					}),
					el('button', {
						type: 'button',
						role: 'tab',
						className: 'pix-roles-tab' + (state.tab === 'users' ? ' is-active' : ''),
						'aria-selected': state.tab === 'users' ? 'true' : 'false',
						text: 'Users',
						onClick: function () {
							state.tab = 'users';
							render();
							refreshUsers(state.userPage);
						}
					})
				])
			]);
		}

		function renderRoleSidebar() {
			var allRoles = (state.data && state.data.roles) || [];
			var q = state.roleSearch.trim().toLowerCase();
			var filtered = allRoles.filter(function (r) {
				if (!q) {
					return true;
				}
				return r.name.toLowerCase().indexOf(q) !== -1 || r.slug.toLowerCase().indexOf(q) !== -1;
			});

			var pixRoles = filtered.filter(function (r) { return r.type === 'pix'; });
			var coreRoles = filtered.filter(function (r) { return r.type === 'core'; });
			var customRoles = filtered.filter(function (r) { return r.type === 'custom'; });

			function renderGroup(title, list) {
				if (!list.length) {
					return null;
				}
				return el('div', null, [
					el('div', { className: 'pix-roles-group-heading', text: title }),
					el('div', { className: 'pix-roles-list' }, list.map(function (r) {
						var badgeClass = 'pix-role-type-badge is-' + r.type;
						var badgeLabel = r.type === 'pix' ? 'Pix' : (r.type === 'core' ? 'Core' : 'Custom');
						return el('button', {
							type: 'button',
							className: 'pix-role-item' + (state.selectedRoleSlug === r.slug ? ' is-active' : ''),
							onClick: function () { selectRole(r.slug, false); }
						}, [
							el('div', { className: 'pix-role-item-main' }, [
								el('span', { className: 'pix-role-item-name', text: r.name }),
								el('span', { className: 'pix-role-item-slug', text: r.slug })
							]),
							el('div', { className: 'pix-role-item-meta' }, [
								el('span', { className: badgeClass, text: badgeLabel }),
								el('span', { className: 'pix-role-count', text: String(r.userCount || 0) })
							])
						]);
					}))
				]);
			}

			var searchInput = el('input', {
				type: 'search',
				className: 'pix-roles-input',
				'data-pix-focus-id': 'role-search',
				placeholder: 'Filter roles…',
				value: state.roleSearch,
				onInput: function (e) {
					state.roleSearch = e.target.value;
					pendingFocus = {
						id: 'role-search',
						start: e.target.selectionStart,
						end: e.target.selectionEnd
					};
					render();
				}
			});

			return el('aside', { className: 'pix-roles-sidebar' }, [
				el('div', { className: 'pix-roles-sidebar-head' }, [
					searchInput,
					el('button', {
						type: 'button',
						className: 'pix-roles-btn pix-roles-btn-primary pix-roles-btn-sm',
						text: '+ New Role',
						onClick: function () {
							state.modal = { type: 'create-role' };
							render();
						}
					})
				]),
				renderGroup('Pix Roles', pixRoles),
				renderGroup('Custom Roles', customRoles),
				renderGroup('WordPress Core', coreRoles),
				!filtered.length ? el('div', { className: 'pix-roles-empty', text: 'No matching roles.' }) : null,
				el('div', { className: 'pix-roles-sidebar-foot' }, [
					el('button', {
						type: 'button',
						className: 'pix-roles-btn pix-roles-btn-sm',
						disabled: state.busy,
						text: 'Reset Pix Defaults',
						onClick: function () {
							state.modal = { type: 'reset-defaults' };
							render();
						}
					})
				])
			]);
		}

		function renderCapRow(cap, role, extraOptions) {
			extraOptions = extraOptions || {};
			var isLocked = (role.lockedCaps || []).indexOf(cap.slug) !== -1;
			var isAdminOnlyLocked = Boolean(cap.admin_only) && !state.data.isAdmin;
			var isNonAdminEditingAdmin = !state.data.isAdmin && role.slug === 'administrator';
			var isChecked = Boolean(state.draftCaps[cap.slug]);
			var disabled = state.busy || isLocked || isAdminOnlyLocked || isNonAdminEditingAdmin;

			var missingWp = [];
			if (isChecked && Array.isArray(cap.requires_wp) && cap.requires_wp.length) {
				cap.requires_wp.forEach(function (wpCap) {
					if (!state.draftCaps[wpCap]) {
						missingWp.push(wpCap);
					}
				});
			}

			var labelChildren = [
				el('span', { className: 'pix-cap-label', text: cap.label }),
				el('span', { className: 'pix-cap-slug', text: cap.slug })
			];
			if (isLocked) {
				labelChildren.push(el('span', { className: 'pix-cap-lock-pill', text: 'Locked on Admin' }));
			} else if (isAdminOnlyLocked) {
				labelChildren.push(el('span', { className: 'pix-cap-lock-pill', text: 'Admin Only' }));
			}
			if (missingWp.length) {
				labelChildren.push(el('span', {
					className: 'pix-cap-warn-pill',
					text: 'Missing WP cap: ' + missingWp.join(', ')
				}));
			}

			var switchTitle = isLocked
				? 'Locked to prevent administrator lockout'
				: (isAdminOnlyLocked ? 'Only Administrators can toggle this capability' : cap.slug);

			return el('div', { className: 'pix-cap-row' + (isLocked || isAdminOnlyLocked ? ' is-locked' : '') }, [
				el('div', { className: 'pix-cap-info' }, [
					el('div', { className: 'pix-cap-label-row' }, labelChildren),
					cap.description ? el('div', { className: 'pix-cap-desc', text: cap.description }) : null
				]),
				el('label', { className: 'pix-switch', title: switchTitle }, [
					el('input', {
						type: 'checkbox',
						checked: isChecked,
						disabled: disabled,
						onChange: function (e) {
							var checked = Boolean(e.target.checked);
							state.draftCaps[cap.slug] = checked;
							if (checked && state.autoSyncWp && Array.isArray(cap.requires_wp)) {
								cap.requires_wp.forEach(function (wpCap) {
									state.draftCaps[wpCap] = true;
								});
							}
							state.dirty = true;
							render();
						}
					}),
					el('span', { className: 'pix-switch-track' })
				])
			]);
		}

		function renderRoleEditor() {
			var role = getRoleBySlug(state.selectedRoleSlug);
			if (!role) {
				return el('div', { className: 'pix-roles-empty', text: 'Select a role from the sidebar to edit permissions.' });
			}

			var d = state.data || {};
			var groups = d.builtinGroups || [];
			var customCaps = d.customCaps || [];
			var wpCoreCaps = d.wpCoreCaps || [];
			var badgeClass = 'pix-role-type-badge is-' + role.type;
			var badgeLabel = role.type === 'pix' ? 'Pix Default' : (role.type === 'core' ? 'WordPress Core' : 'Custom Role');

			var titleNode = role.canRename
				? el('input', {
					type: 'text',
					className: 'pix-roles-input pix-roles-rename-input',
					value: state.draftName,
					'aria-label': 'Custom role display name',
					onInput: function (e) {
						state.draftName = e.target.value;
						state.dirty = true;
						renderSaveBar();
					}
				})
				: el('h2', { className: 'pix-roles-editor-title', text: role.name });

			var isNonAdminEditingAdmin = !d.isAdmin && role.slug === 'administrator';

			var editorChildren = [
				el('div', { className: 'pix-roles-editor-head' }, [
					el('div', { className: 'pix-roles-editor-identity' }, [
						el('div', { className: 'pix-roles-editor-title-row' }, [
							titleNode,
							el('span', { className: badgeClass, text: badgeLabel }),
							el('span', { className: 'pix-roles-stat-pill', text: (role.userCount || 0) + ' user(s)' })
						]),
						el('div', { className: 'pix-roles-mono', text: 'Role slug: ' + role.slug }),
						role.description ? el('p', { className: 'pix-roles-editor-desc', text: role.description }) : null,
						isNonAdminEditingAdmin ? el('p', { className: 'pix-roles-editor-desc', text: 'Only Administrators can modify the Administrator role.' }) : null
					]),
					el('div', { className: 'pix-roles-editor-actions' }, [
						el('label', { className: 'pix-roles-autosync', title: 'Automatically enable required WordPress core capabilities when turning on a Pix capability.' }, [
							el('input', {
								type: 'checkbox',
								checked: state.autoSyncWp,
								onChange: function (e) {
									state.autoSyncWp = Boolean(e.target.checked);
								}
							}),
							el('span', { text: 'Auto-sync WP caps' })
						]),
						role.canDelete ? el('button', {
							type: 'button',
							className: 'pix-roles-btn pix-roles-btn-danger pix-roles-btn-sm',
							disabled: state.busy,
							text: 'Delete Role',
							onClick: function () {
								state.modal = { type: 'delete-role', role: role };
								render();
							}
						}) : null
					])
				])
			];

			groups.forEach(function (group) {
				editorChildren.push(el('section', { className: 'pix-cap-group' }, [
					el('div', { className: 'pix-cap-group-head' }, [
						el('div', null, [
							el('h3', { text: group.label }),
							el('p', { text: group.description })
						])
					]),
					el('div', { className: 'pix-cap-list' }, (group.capabilities || []).map(function (cap) {
						return renderCapRow(cap, role);
					}))
				]));
			});

			// Custom Permissions group inside the matrix.
			editorChildren.push(el('section', { className: 'pix-cap-group' }, [
				el('div', { className: 'pix-cap-group-head' }, [
					el('div', null, [
						el('h3', { text: 'Custom Permissions' }),
						el('p', { text: 'Site-specific capabilities defined in the Custom Permissions tab.' })
					]),
					el('button', {
						type: 'button',
						className: 'pix-roles-btn pix-roles-btn-sm',
						text: '+ Manage Custom',
						onClick: function () { state.tab = 'caps'; render(); }
					})
				]),
				customCaps.length
					? el('div', { className: 'pix-cap-list' }, customCaps.map(function (cap) {
						return renderCapRow(cap, role);
					}))
					: el('div', { className: 'pix-roles-empty', text: 'No custom permissions yet. Create one under the Custom Permissions tab.' })
			]));

			// Optional collapsible WP Core Post Capabilities accordion.
			var wpDetails = el('details', {
				className: 'pix-cap-group pix-cap-accordion',
				open: state.wpAccordionOpen,
				onToggle: function (e) {
					state.wpAccordionOpen = Boolean(e.target.open);
				}
			}, [
				el('summary', null, [
					el('div', { className: 'pix-cap-group-head' }, [
						el('div', null, [
							el('h3', { text: 'WordPress Core Capabilities' }),
							el('p', { text: 'Low-level WordPress post permissions paired with Pix capabilities.' })
						]),
						el('span', { className: 'pix-cap-accordion-chevron', text: state.wpAccordionOpen ? 'Hide ▲' : 'Show ▼' })
					])
				]),
				el('div', { className: 'pix-cap-list' }, wpCoreCaps.map(function (cap) {
					return renderCapRow(cap, role);
				}))
			]);
			editorChildren.push(wpDetails);

			var editor = el('section', { className: 'pix-roles-editor' }, editorChildren);
			return editor;
		}

		var saveBarHost = null;
		function renderSaveBar() {
			if (!saveBarHost) {
				return;
			}
			saveBarHost.innerHTML = '';
			if (!state.dirty || state.tab !== 'roles') {
				return;
			}
			var role = getRoleBySlug(state.selectedRoleSlug);
			saveBarHost.appendChild(el('div', { className: 'pix-roles-save-bar' }, [
				el('div', { className: 'pix-roles-dirty-indicator' }, [
					el('span', { className: 'pix-roles-dirty-dot' }),
					el('span', { text: 'Unsaved changes for ' + (role ? role.name : 'role') })
				]),
				el('div', { className: 'pix-roles-editor-actions' }, [
					el('button', {
						type: 'button',
						className: 'pix-roles-btn pix-roles-btn-sm',
						disabled: state.busy,
						text: 'Discard',
						onClick: function () {
							selectRole(state.selectedRoleSlug, true);
						}
					}),
					el('button', {
						type: 'button',
						className: 'pix-roles-btn pix-roles-btn-primary pix-roles-btn-sm',
						disabled: state.busy,
						text: state.busy ? 'Saving…' : 'Save Changes',
						onClick: handleSaveRole
					})
				])
			]));
		}

		function renderCustomCapsTab() {
			var d = state.data || {};
			var customCaps = d.customCaps || [];
			var roles = d.roles || [];

			var labelInput = el('input', { type: 'text', className: 'pix-roles-input', placeholder: 'e.g. Export Original PNGs' });
			var slugInput = el('input', { type: 'text', className: 'pix-roles-input pix-roles-mono', placeholder: 'e.g. pix_export_originals' });
			var descInput = el('input', { type: 'text', className: 'pix-roles-input', placeholder: 'Optional description of what this permission allows' });
			var slugTouched = false;

			labelInput.addEventListener('input', function () {
				if (!slugTouched) {
					var s = slugify(labelInput.value);
					slugInput.value = s ? ('pix_' + s.replace(/^pix_/, '')).slice(0, 48) : '';
				}
			});
			slugInput.addEventListener('input', function () {
				slugTouched = true;
			});

			var form = el('form', {
				className: 'pix-roles-form-grid',
				onSubmit: function (e) {
					e.preventDefault();
					handleCreateCap(labelInput.value.trim(), slugInput.value.trim().toLowerCase(), descInput.value.trim());
				}
			}, [
				el('div', { className: 'pix-roles-field' }, [
					el('label', { text: 'Display Label' }),
					labelInput
				]),
				el('div', { className: 'pix-roles-field' }, [
					el('label', { text: 'Capability Slug' }),
					slugInput,
					el('span', { className: 'pix-roles-field-hint', text: 'Lowercase letters, numbers, underscores' })
				]),
				el('div', { className: 'pix-roles-field pix-roles-field-wide' }, [
					el('label', { text: 'Description (optional)' }),
					descInput
				]),
				el('div', null, [
					el('button', {
						type: 'submit',
						className: 'pix-roles-btn pix-roles-btn-primary',
						disabled: state.busy,
						text: '+ Create Permission'
					})
				])
			]);

			var listNode = customCaps.length
				? el('div', { style: 'display:flex;flex-direction:column;gap:10px;' }, customCaps.map(function (cap) {
					var assignedRoles = roles.filter(function (r) { return Boolean(r.caps && r.caps[cap.slug]); });
					return el('div', { className: 'pix-custom-cap-card' }, [
						el('div', { style: 'min-width:0;flex:1;' }, [
							el('div', { className: 'pix-cap-label-row' }, [
								el('span', { className: 'pix-cap-label', text: cap.label }),
								el('span', { className: 'pix-cap-slug', text: cap.slug })
							]),
							cap.description ? el('div', { className: 'pix-cap-desc', text: cap.description }) : null,
							el('div', { className: 'pix-custom-cap-roles' }, assignedRoles.length
								? assignedRoles.map(function (r) {
									return el('span', { className: 'pix-custom-cap-role-pill', text: r.name });
								})
								: [el('span', { className: 'pix-cap-desc', text: 'Not assigned to any role yet' })])
						]),
						el('button', {
							type: 'button',
							className: 'pix-roles-btn pix-roles-btn-danger pix-roles-btn-sm',
							disabled: state.busy,
							text: 'Delete',
							onClick: function () {
								state.modal = { type: 'delete-cap', cap: cap };
								render();
							}
						})
					]);
				}))
				: el('div', { className: 'pix-roles-empty', text: 'No custom permissions created yet.' });

			return el('div', { className: 'pix-roles-panel' }, [
				el('div', { className: 'pix-roles-panel-head' }, [
					el('h2', { text: 'Custom Permissions' }),
					el('p', { text: 'Create reusable WordPress capability slugs and assign them to any role in the matrix.' })
				]),
				el('div', { className: 'pix-roles-tip' }, [
					'Developer note: Custom permissions are registered directly on WordPress roles and can be checked anywhere in themes, plugins, or snippets via ',
					el('code', { className: 'pix-roles-mono', text: "current_user_can('<slug>')" }),
					'.'
				]),
				form,
				listNode
			]);
		}

		function renderUsersTab() {
			var d = state.data || {};
			var users = d.users || [];
			var roles = d.roles || [];
			var totalPages = d.usersTotalPages || 1;
			var curPage = d.usersPage || 1;

			var searchInput = el('input', {
				type: 'search',
				className: 'pix-roles-input',
				'data-pix-focus-id': 'user-search',
				placeholder: 'Search users by name, username, or email…',
				value: state.userSearch,
				onInput: function (e) {
					state.userSearch = e.target.value;
					window.clearTimeout(searchTimer);
					searchTimer = window.setTimeout(function () {
						var active = document.activeElement;
						if (active && active.getAttribute('data-pix-focus-id') === 'user-search') {
							pendingFocus = {
								id: 'user-search',
								start: active.selectionStart,
								end: active.selectionEnd
							};
						}
						refreshUsers(1);
					}, 250);
				}
			});

			var roleFilter = el('select', {
				className: 'pix-roles-select',
				onChange: function (e) {
					state.userRoleFilter = e.target.value;
					refreshUsers(1);
				}
			}, [el('option', { value: '', text: 'All Roles' })].concat(roles.map(function (r) {
				return el('option', { value: r.slug, selected: state.userRoleFilter === r.slug, text: r.name + ' (' + (r.userCount || 0) + ')' });
			})));

			var listNode = users.length
				? el('div', { className: 'pix-users-list' }, users.map(function (u) {
					var chosen = state.userDraftRoles[u.id] !== undefined ? state.userDraftRoles[u.id] : u.role;
					var changed = chosen !== u.role;
					var isLocked = u.cannotEdit || (u.isSelf && u.role === 'administrator') || u.isLastAdmin;

					var roleSelect = el('select', {
						className: 'pix-roles-select',
						disabled: state.busy || isLocked,
						title: isLocked ? 'Protected to prevent lockout or unauthorized admin changes' : 'Assign role',
						onChange: function (e) {
							state.userDraftRoles[u.id] = e.target.value;
							render();
						}
					}, roles.map(function (r) {
						var optDisabled = !d.isAdmin && r.slug === 'administrator';
						return el('option', {
							value: r.slug,
							selected: chosen === r.slug,
							disabled: optDisabled,
							text: r.name
						});
					}));

					return el('div', { className: 'pix-user-row' }, [
						el('div', { className: 'pix-user-info' }, [
							el('img', { className: 'pix-user-avatar', src: u.avatarUrl || '', alt: '' }),
							el('div', { className: 'pix-user-names' }, [
								el('div', { className: 'pix-user-display' }, [
									el('span', { text: u.displayName || u.username }),
									u.isSelf ? el('span', { className: 'pix-role-type-badge is-pix', text: 'You' }) : null,
									u.isLastAdmin ? el('span', { className: 'pix-cap-lock-pill', text: 'Last Admin' }) : null
								]),
								el('div', { className: 'pix-user-sub', text: '@' + u.username + ' · ' + u.email })
							])
						]),
						el('div', { className: 'pix-user-controls' }, [
							roleSelect,
							el('button', {
								type: 'button',
								className: 'pix-roles-btn pix-roles-btn-primary pix-roles-btn-sm',
								disabled: state.busy || isLocked || !changed,
								text: 'Save',
								onClick: function () {
									handleAssignUserRole(u.id, chosen);
								}
							})
						])
					]);
				}))
				: el('div', { className: 'pix-roles-empty', text: 'No matching users found.' });

			return el('div', { className: 'pix-roles-panel' }, [
				el('div', { className: 'pix-roles-panel-head' }, [
					el('h2', { text: 'Users & Role Assignment' }),
					el('p', { text: 'Assign WordPress, Pix, or custom roles to accounts. Self-demotion and last-admin removal are blocked.' })
				]),
				el('div', { className: 'pix-users-toolbar' }, [searchInput, roleFilter]),
				listNode,
				totalPages > 1 ? el('div', { className: 'pix-users-pagination' }, [
					el('span', { text: 'Page ' + curPage + ' of ' + totalPages + ' (' + (d.filteredUsers || 0) + ' users)' }),
					el('div', { className: 'pix-roles-editor-actions' }, [
						el('button', {
							type: 'button',
							className: 'pix-roles-btn pix-roles-btn-sm',
							disabled: curPage <= 1 || state.busy,
							text: '← Prev',
							onClick: function () { refreshUsers(curPage - 1); }
						}),
						el('button', {
							type: 'button',
							className: 'pix-roles-btn pix-roles-btn-sm',
							disabled: curPage >= totalPages || state.busy,
							text: 'Next →',
							onClick: function () { refreshUsers(curPage + 1); }
						})
					])
				]) : null
			]);
		}

		function renderModal() {
			if (!state.modal) {
				return null;
			}
			var m = state.modal;
			var cardChildren = [];

			function closeModal() {
				if (!state.busy) {
					state.modal = null;
					render();
				}
			}

			if (m.type === 'create-role') {
				var nameInput = el('input', { type: 'text', className: 'pix-roles-input', placeholder: 'e.g. Junior Reviewer' });
				var slugInput = el('input', { type: 'text', className: 'pix-roles-input pix-roles-mono', placeholder: 'e.g. pix_junior_reviewer' });
				var cloneSelect = el('select', { className: 'pix-roles-select' }, [
					el('option', { value: '', text: '— Start minimal (Read only) —' })
				].concat(((state.data && state.data.roles) || []).map(function (r) {
					return el('option', { value: r.slug, text: 'Clone from: ' + r.name });
				})));
				var touched = false;
				nameInput.addEventListener('input', function () {
					if (!touched) {
						var s = slugify(nameInput.value);
						slugInput.value = s ? ('pix_' + s.replace(/^pix_/, '')).slice(0, 39) : '';
					}
				});
				slugInput.addEventListener('input', function () { touched = true; });

				cardChildren = [
					el('h3', { text: 'Create Custom Role' }),
					el('p', { text: 'Add a new WordPress role and optionally clone permissions from an existing role.' }),
					el('div', { className: 'pix-roles-field' }, [el('label', { text: 'Display Name' }), nameInput]),
					el('div', { className: 'pix-roles-field' }, [el('label', { text: 'Role Slug' }), slugInput]),
					el('div', { className: 'pix-roles-field' }, [el('label', { text: 'Initial Permissions' }), cloneSelect]),
					el('div', { className: 'pix-roles-modal-actions' }, [
						el('button', { type: 'button', className: 'pix-roles-btn', text: 'Cancel', onClick: closeModal }),
						el('button', {
							type: 'button',
							className: 'pix-roles-btn pix-roles-btn-primary',
							disabled: state.busy,
							text: 'Create Role',
							onClick: function () {
								handleCreateRole(nameInput.value.trim(), slugInput.value.trim().toLowerCase(), cloneSelect.value);
							}
						})
					])
				];
			} else if (m.type === 'delete-role' && m.role) {
				var targetRole = m.role;
				var fallbackOptions = ((state.data && state.data.roles) || []).filter(function (r) {
					if (r.slug === targetRole.slug) { return false; }
					if (!state.data.isAdmin && r.slug === 'administrator') { return false; }
					return true;
				});
				var reassignSelect = el('select', { className: 'pix-roles-select' }, fallbackOptions.map(function (r) {
					return el('option', { value: r.slug, selected: r.slug === 'subscriber', text: r.name });
				}));

				cardChildren = [
					el('h3', { text: 'Delete "' + targetRole.name + '"?' }),
					el('p', {
						text: targetRole.userCount > 0
							? ('This custom role has ' + targetRole.userCount + ' assigned user(s). Choose a fallback role for any user whose only role is being deleted.')
							: 'This custom role has no assigned users and will be permanently removed.'
					}),
					targetRole.userCount > 0 ? el('div', { className: 'pix-roles-field' }, [
						el('label', { text: 'Reassign affected users to:' }),
						reassignSelect
					]) : null,
					el('div', { className: 'pix-roles-modal-actions' }, [
						el('button', { type: 'button', className: 'pix-roles-btn', text: 'Cancel', onClick: closeModal }),
						el('button', {
							type: 'button',
							className: 'pix-roles-btn pix-roles-btn-danger-solid',
							disabled: state.busy,
							text: 'Delete Role',
							onClick: function () {
								handleDeleteRole(targetRole.slug, reassignSelect.value || 'subscriber');
							}
						})
					])
				];
			} else if (m.type === 'delete-cap' && m.cap) {
				cardChildren = [
					el('h3', { text: 'Delete "' + m.cap.label + '"?' }),
					el('p', { text: 'Removing custom capability "' + m.cap.slug + '" will also strip it from every role that currently holds it.' }),
					el('div', { className: 'pix-roles-modal-actions' }, [
						el('button', { type: 'button', className: 'pix-roles-btn', text: 'Cancel', onClick: closeModal }),
						el('button', {
							type: 'button',
							className: 'pix-roles-btn pix-roles-btn-danger-solid',
							disabled: state.busy,
							text: 'Delete Permission',
							onClick: function () {
								handleDeleteCap(m.cap.slug);
							}
						})
					])
				];
			} else if (m.type === 'reset-defaults') {
				cardChildren = [
					el('h3', { text: 'Restore default Pix roles?' }),
					el('p', { text: 'This resets Artwork Reviewer, Gallery Moderator, and Gallery Curator back to their default capabilities and restores default Pix caps on Administrator and Editor. Custom roles and custom permissions are not deleted.' }),
					el('div', { className: 'pix-roles-modal-actions' }, [
						el('button', { type: 'button', className: 'pix-roles-btn', text: 'Cancel', onClick: closeModal }),
						el('button', {
							type: 'button',
							className: 'pix-roles-btn pix-roles-btn-danger-solid',
							disabled: state.busy,
							text: 'Restore Defaults',
							onClick: handleResetDefaults
						})
					])
				];
			}

			return el('div', {
				className: 'pix-roles-modal-backdrop',
				role: 'dialog',
				'aria-modal': 'true',
				onClick: function (e) {
					if (e.target === e.currentTarget) {
						closeModal();
					}
				}
			}, [
				el('div', { className: 'pix-roles-modal' }, cardChildren)
			]);
		}

		function render() {
			ensureSelectedRole();
			root.innerHTML = '';

			root.appendChild(renderToolbar());

			if (state.tab === 'roles') {
				root.appendChild(el('div', { className: 'pix-roles-layout' }, [
					renderRoleSidebar(),
					renderRoleEditor()
				]));
			} else if (state.tab === 'caps') {
				root.appendChild(renderCustomCapsTab());
			} else {
				root.appendChild(renderUsersTab());
			}

			saveBarHost = el('div');
			root.appendChild(saveBarHost);
			renderSaveBar();

			var modalNode = renderModal();
			if (modalNode) {
				root.appendChild(modalNode);
			}

			if (pendingFocus) {
				var target = root.querySelector('[data-pix-focus-id="' + pendingFocus.id + '"]');
				if (target) {
					target.focus();
					if (typeof pendingFocus.start === 'number' && typeof target.setSelectionRange === 'function') {
						try {
							target.setSelectionRange(pendingFocus.start, pendingFocus.end);
						} catch (e) {}
					}
				}
				pendingFocus = null;
			}
		}

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && state.modal && !state.busy) {
				state.modal = null;
				render();
			}
		});

		if (state.data) {
			ensureSelectedRole();
			selectRole(state.selectedRoleSlug, true);
		} else {
			apiFetch('/state')
				.then(function (data) {
					state.data = data;
					ensureSelectedRole();
					selectRole(state.selectedRoleSlug, true);
				})
				.catch(function (err) {
					root.innerHTML = '';
					root.appendChild(el('div', { className: 'pix-roles-empty', text: 'Failed to load roles: ' + err.message }));
				});
		}
	});
})();
