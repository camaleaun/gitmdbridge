(function ($) {
	'use strict';

	var state = {
		connected: false,
		provider: '',
		authMode: 'oauth',
		forceEditPaths: false,
		oauthUiUnlocked: false,
		oauthConnected: false,
		patConnected: false,
		oauthStatusMessage: '',
		patConnectedProviders: {},
		repository: '',
		branch: '',
		contentPath: '',
		languagesPath: '',
		defaultContentLanguage: '',
		wpDefaultLanguage: 'en',
		availableLanguages: {},
		customApiBase: '',
		languagePaths: [],
		languageOptions: [],
		selectedLanguages: [],
		repoDefaultBranches: {},
		folderOptions: [],
		languagesExpanded: false,
		isLoading: false,
		loadingCount: 0,
		loadingHideTimer: null
	};

	function hasOauthSuccessParam() {
		try {
			var params = new URLSearchParams(window.location.search || '');
			return params.get('gitmdbridge_oauth') === 'success';
		} catch (e) {
			return false;
		}
	}

	function getButtonLabel() {
		return 'Git connection';
	}

	function request(action, payload) {
		return $.post(gitmdbridgeAdmin.ajaxUrl, $.extend({
			action: action,
			nonce: gitmdbridgeAdmin.nonce
		}, payload || {}));
	}

	function ensureTopButton() {
		var $titleActions = $('.wrap h1.wp-heading-inline').nextAll('.page-title-action').first();
		if (!$titleActions.length) {
			$titleActions = $('.wrap .page-title-action').first();
		}
		if (!$titleActions.length || $('#gitmdbridge-connect-button').length) {
			return;
		}

		var $button = $('<a />', {
			id: 'gitmdbridge-connect-button',
			href: '#TB_inline?width=772&height=420&inlineId=gitmdbridge-connect-modal',
			class: 'page-title-action button-primary thickbox',
			text: getButtonLabel()
		});

		$titleActions.before($button);
	}

	function refreshTopButton() {
		var $button = $('#gitmdbridge-connect-button');
		if (!$button.length) {
			ensureTopButton();
			$button = $('#gitmdbridge-connect-button');
		}
		$button.text(getButtonLabel());
		$button.addClass('button-primary');
	}

	function applyProviderVisualState() {
		var selected = state.provider;
		$('.gitmdbridge-provider').each(function () {
			var $provider = $(this);
			var isSelected = $provider.data('provider') === selected;
			$provider.attr('aria-pressed', isSelected ? 'true' : 'false');
			$provider.toggleClass('is-selected', isSelected);
			$provider.toggleClass('is-faded', !isSelected && !!selected);
		});
	}

	function setAuthMode(mode) {
		state.authMode = mode === 'oauth' ? 'oauth' : 'token';
		updateAuthModeUI();
	}

	function providerLabel(provider) {
		if (provider === 'gitlab') {
			return 'GitLab';
		}
		if (provider === 'bitbucket') {
			return 'Bitbucket';
		}
		if (provider === 'custom') {
			return 'Custom';
		}
		return 'GitHub';
	}

	function providerTokenHelp(provider) {
		if (provider === 'gitlab') {
			return {
				url: 'https://gitlab.com/-/user_settings/personal_access_tokens',
				text: 'gitlab.com/-/user_settings/personal_access_tokens',
				placeholder: 'glpat-...'
			};
		}
		if (provider === 'bitbucket') {
			return {
				url: 'https://bitbucket.org/account/settings/app-passwords/',
				text: 'bitbucket.org/account/settings/app-passwords',
				placeholder: 'bitbucket token/app password'
			};
		}
		if (provider === 'custom') {
			return {
				url: '',
				text: 'Custom provider token',
				placeholder: 'token'
			};
		}
		return {
			url: 'https://github.com/settings/tokens',
			text: 'github.com/settings/tokens',
			placeholder: 'github_pat_...'
		};
	}

	function updateAuthModeUI() {
		var isOauth = state.authMode === 'oauth';
		var isGithub = state.provider === 'github';
		var canToggleOauth = isGithub && !!gitmdbridgeAdmin.hasGithubClientConfig;
		$('#gitmdbridge-auth-toggle').toggleClass('is-hidden', !canToggleOauth);
		$('#gitmdbridge-auth-toggle').text(isOauth ? 'Personal Access Token' : 'One-click OAuth');
		$('.gitmdbridge-oauth-actions').toggleClass('is-hidden', !isOauth || !isGithub);
		$('.gitmdbridge-token-actions').toggleClass('is-hidden', isOauth && isGithub);
		$('.gitmdbridge-custom-config').toggleClass('is-hidden', state.provider !== 'custom');
		updateConfigVisibility();
	}

	function updateConfigVisibility() {
		var oauthReady = !!state.oauthConnected && !!state.oauthUiUnlocked;
		var tokenReady = state.authMode === 'token' && !!state.patConnected;
		var shouldShowFields = !!state.connected || oauthReady || tokenReady;
		$('.gitmdbridge-repo-fields').toggleClass('is-hidden', !shouldShowFields);
		$('.gitmdbridge-discovery').toggleClass('is-hidden', !shouldShowFields);
	}

	function updateDiscoveryVisibility() {
		var hasLanguagesPath = !!state.languagesPath;
		var showGrid = state.forceEditPaths || !hasLanguagesPath;
		$('.gitmdbridge-discovery-grid').toggleClass('is-hidden', !showGrid);
		$('#gitmdbridge-optional-help').toggleClass('is-hidden', !showGrid);
		$('#gitmdbridge-languages-label').text(hasLanguagesPath ? 'Languages path (i18n)' : 'Languages path');

		if (!hasLanguagesPath) {
			$('#gitmdbridge-force-edit').addClass('is-hidden').text('Change');
		} else {
			$('#gitmdbridge-force-edit').removeClass('is-hidden').text(showGrid ? 'Done' : 'Change');
		}
	}

	function setControlsDisabled(disabled) {
		$('.gitmdbridge-modal-inner select').prop('disabled', !!disabled);
		$('.gitmdbridge-modal-inner input').prop('disabled', !!disabled);
		$('.gitmdbridge-modal-inner button').prop('disabled', !!disabled);
	}

	function clearUnavailableSelections() {
		$('.gitmdbridge-modal-inner select').each(function () {
			var $select = $(this);
			var value = $select.val() || '';
			if (!value) {
				return;
			}

			if (!$select.find('option[value="' + value.replace(/"/g, '\\"') + '"]').length) {
				$select.val('');
			}
		});
	}

	function clearLoading() {
		state.loadingCount = Math.max(0, state.loadingCount - 1);
		if (state.loadingCount > 0) {
			return;
		}

		if (state.loadingHideTimer) {
			clearTimeout(state.loadingHideTimer);
		}

		state.loadingHideTimer = setTimeout(function () {
			if (state.loadingCount > 0) {
				return;
			}
			state.isLoading = false;
			$('#gitmdbridge-blockui').addClass('is-hidden');
			setControlsDisabled(false);
			clearUnavailableSelections();
			fillFields();
		}, 180);
	}

	function setLoading() {
		state.loadingCount += 1;
		if (state.loadingHideTimer) {
			clearTimeout(state.loadingHideTimer);
			state.loadingHideTimer = null;
		}
		state.isLoading = true;
		setControlsDisabled(true);
		$('#gitmdbridge-blockui').removeClass('is-hidden');
	}

	function updateOauthButton() {
		var $btn = $('#gitmdbridge-github-oauth-button');
		if (!$btn.length) {
			return;
		}

		if (!gitmdbridgeAdmin.hasGithubClientConfig) {
			$btn.text('Connect GitHub with one click');
			$btn.prop('disabled', true);
			$('#gitmdbridge-oauth-status').text('OAuth not configured yet. Use Personal Access Token.');
			return;
		}

		if (state.oauthConnected) {
			$btn.text('GitHub connected');
			$btn.prop('disabled', true);
			return;
		}

		$btn.text('Connect GitHub with one click');
		$btn.prop('disabled', false);
	}

	function renderSelect($el, options, placeholder, selected) {
		$el.empty();
		$el.append($('<option/>', { value: '', text: placeholder }));
		options.forEach(function (item) {
			$el.append($('<option/>', { value: item.value, text: item.text }));
		});
		if (selected) {
			$el.val(selected);
		}
	}

	function normalizeLanguageKey(lang) {
		if (!lang) {
			return '';
		}
		return String(lang).toLowerCase().replace(/_/g, '-');
	}

	function normalizeLocaleKey(locale) {
		if (!locale) {
			return '';
		}
		var value = String(locale).replace(/-/g, '_').trim();
		var parts = value.split('_');
		if (!parts[0]) {
			return '';
		}
		var lang = parts[0].toLowerCase();
		if (parts.length > 1 && parts[1]) {
			return lang + '_' + parts[1].toUpperCase();
		}
		return lang;
	}

	function renderDefaultLanguageSelect() {
		var $select = $('#gitmdbridge-default-language');
		var $label = $select.closest('label');
		if (!$select.length) {
			return;
		}

		var map = state.availableLanguages || {};
		var keys = Object.keys(map).map(normalizeLocaleKey).filter(Boolean);
		if (!keys.length) {
			keys = [normalizeLocaleKey(state.wpDefaultLanguage || 'en_US') || 'en_US'];
		}

		keys.sort();
		$select.empty();
		$label.removeClass('is-hidden');

		keys.forEach(function (key) {
			var label = map[key] || key.toUpperCase();
			$select.append($('<option/>', { value: key, text: label }));
		});

		var selected = normalizeLocaleKey(state.defaultContentLanguage);
		if (!selected) {
			selected = normalizeLocaleKey(state.wpDefaultLanguage);
		}
		if (!selected || keys.indexOf(selected) === -1) {
			selected = keys[0];
		}

		state.defaultContentLanguage = selected;
		$select.val(selected);
	}

	function renderLanguageOptions(options) {
		var $wrap = $('#gitmdbridge-language-options');
		$wrap.empty();
		var hasAny = !!(options && options.length);
		var hasMultiple = !!(options && options.length > 1);
		if (hasAny && !state.languagesExpanded) {
			state.languagesExpanded = true;
		}
		$('#gitmdbridge-toggle-languages').toggleClass('is-hidden', !hasMultiple);
		$('#gitmdbridge-toggle-languages').text(state.languagesExpanded ? 'Hide languages' : 'Show languages');
		$('#gitmdbridge-language-options-wrap').toggleClass('is-hidden', !hasAny || !state.languagesExpanded);

		if (!options || !options.length) {
			return;
		}

		var selected = state.selectedLanguages || [];

		options.forEach(function (option) {
			var path = option.path || '';
			var id = 'gitmdbridge-lang-' + path.replace(/[^a-zA-Z0-9_-]/g, '-');
			var $label = $('<label/>', { class: 'gitmdbridge-lang-item', for: id });
			var $input = $('<input/>', {
				type: 'checkbox',
				id: id,
				value: path,
				'class': 'gitmdbridge-language-checkbox'
			});
			$input.prop('checked', selected.indexOf(path) !== -1);

			var shortLabel = option.label || option.locale || path;
			$label.append($input).append($('<span/>', { text: shortLabel }));
			$wrap.append($label);
		});
	}

	function collectSelectedLanguages() {
		var selected = [];
		$('.gitmdbridge-language-checkbox:checked').each(function () {
			selected.push($(this).val());
		});
		return selected;
	}

	function fillFields() {
		if (state.isLoading) {
			return;
		}
		var connectedByProvider = state.patConnectedProviders || {};
		var tokenConnected = !!connectedByProvider[state.provider];
		state.patConnected = tokenConnected;
		var $tokenActions = $('.gitmdbridge-token-actions');
		var $tokenInput = $('#gitmdbridge-personal-token');
		var tokenHelp = providerTokenHelp(state.provider);
		$tokenInput.val('');
		$tokenInput.prop('readonly', false);
		$tokenInput.prop('disabled', false);
		$tokenInput.attr('placeholder', tokenHelp.placeholder);
		$tokenInput.toggleClass('is-hidden', tokenConnected);
		$('#gitmdbridge-custom-api-base').val(state.customApiBase || '');
		$tokenActions.toggleClass('is-token-connected', tokenConnected);
		$('.gitmdbridge-token-help').toggleClass('is-hidden', tokenConnected);
		if (tokenHelp.url) {
			$('#gitmdbridge-token-help-link').attr('href', tokenHelp.url).removeClass('is-hidden');
			$('#gitmdbridge-token-help-link-text').text(tokenHelp.text);
		} else {
			$('#gitmdbridge-token-help-link').attr('href', '#').addClass('is-hidden');
			$('#gitmdbridge-token-help-link-text').text(tokenHelp.text);
		}
		$('#gitmdbridge-token-disconnect').toggleClass('is-hidden', !tokenConnected);
		$('#gitmdbridge-repository').val(state.repository || '');
		renderDefaultLanguageSelect();
		populateLanguagesPathSelect();
		$('#gitmdbridge-languages-path').val(state.languagesPath || '');
		$('#gitmdbridge-oauth-status').text(state.oauthStatusMessage || '');
		$('#gitmdbridge-token-status').text('');
		$('#gitmdbridge-save-status').text('');
		renderLanguageOptions(state.languageOptions || []);
		updateOauthButton();
		updateAuthModeUI();
		updateDiscoveryVisibility();
	}

	function ensureContentPathOption(value) {
		if (!value) {
			return;
		}
		var $folder = $('#gitmdbridge-folder');
		if ($folder.find('option[value="' + value.replace(/"/g, '\\"') + '"]').length) {
			return;
		}
		$folder.append($('<option/>', { value: value, text: value }));
	}

	function loadRepositories() {
		var $list = $('#gitmdbridge-repository-options');
		if (!$list.length) {
			return $.Deferred().resolve().promise();
		}

		setLoading();

		return request('gitmdbridge_list_repositories', {
			provider: state.provider,
			customApiBase: state.customApiBase || ''
		}).done(function (response) {
			if (!response || !response.success) {
				return;
			}
			state.repoDefaultBranches = {};
			var options = (response.data.repositories || []).map(function (repo) {
				if (repo.fullName) {
					state.repoDefaultBranches[repo.fullName] = repo.defaultBranch || '';
				}
				return { value: repo.fullName, text: repo.fullName + (repo.private ? ' (private)' : '') };
			});

			$list.empty();
			options.forEach(function (item) {
				$list.append($('<option/>', { value: item.value, text: item.text }));
			});

			if (!state.repository && options.length === 1) {
				state.repository = options[0].value;
				$('#gitmdbridge-repository').val(state.repository);
			}
		}).always(function () {
			clearLoading();
		});
	}

	function loadBranches() {
		if (!state.repository) {
			renderSelect($('#gitmdbridge-branch'), [], 'Select branch', '');
			return $.Deferred().resolve().promise();
		}
		setLoading();
		return request('gitmdbridge_list_branches', {
			repository: state.repository,
			provider: state.provider,
			customApiBase: state.customApiBase || ''
		}).done(function (response) {
			if (!response || !response.success) {
				showError((response && response.data && response.data.message) || 'Could not load branches.');
				return;
			}
			var options = (response.data.branches || []).map(function (branch) {
				return { value: branch, text: branch };
			});

			if (!state.branch) {
				var defaultBranch = state.repoDefaultBranches[state.repository] || '';
				var branchValues = options.map(function (item) {
					return item.value;
				});
				if (defaultBranch && branchValues.indexOf(defaultBranch) !== -1) {
					state.branch = defaultBranch;
				} else if (options.length === 1) {
					state.branch = options[0].value;
				}
			}
			renderSelect($('#gitmdbridge-branch'), options, 'Select branch', state.branch);
		}).always(function () {
			clearLoading();
		});
	}

	function loadFolders() {
		if (!state.repository || !state.branch) {
			renderSelect($('#gitmdbridge-folder'), [{ value: '', text: '/ (root)' }], '/ (root)', state.contentPath);
			return $.Deferred().resolve().promise();
		}
		setLoading();

		return request('gitmdbridge_list_folders', {
			provider: state.provider,
			repository: state.repository,
			branch: state.branch,
			customApiBase: state.customApiBase || ''
		}).done(function (response) {
			if (!response || !response.success) {
				showError((response && response.data && response.data.message) || 'Could not load content paths.');
				return;
			}
			state.folderOptions = response.data.folders || [];
			var options = state.folderOptions.map(function (folder) {
				return { value: folder, text: folder };
			});
			renderSelect($('#gitmdbridge-folder'), options, '/ (root)', state.contentPath);
			populateLanguagesPathSelect();
		}).always(function () {
			clearLoading();
		});
	}

	function populateLanguagesPathSelect() {
		var $select = $('#gitmdbridge-languages-path');
		if (!$select.length) {
			return;
		}

		var allFolders = state.folderOptions || [];
		var likely = allFolders.filter(function (path) {
			return /i18n|translation|translations|language|languages/i.test(path);
		});
		var source = likely.length ? likely : allFolders;

		var options = source.map(function (folder) {
			return { value: folder, text: folder };
		});

		renderSelect($select, options, 'Select languages path', state.languagesPath);
	}

	function autoDiscoverPaths() {
		if (!state.repository || !state.branch) {
			state.forceEditPaths = true;
			updateDiscoveryVisibility();
			return $.Deferred().resolve().promise();
		}

		setLoading();
		return request('gitmdbridge_autodiscover_paths', {
			provider: state.provider,
			repository: state.repository,
			branch: state.branch,
			customApiBase: state.customApiBase || ''
		}).done(function (response) {
			if (!response || !response.success) {
				state.forceEditPaths = true;
				updateDiscoveryVisibility();
				return;
			}

			state.contentPath = response.data.contentPath || state.contentPath || '';
			state.languagesPath = response.data.languagesPath || '';
			state.languagePaths = response.data.languagePaths || [];
			state.languageOptions = response.data.languageOptions || [];
			state.selectedLanguages = [];
			state.forceEditPaths = !response.data.autoDiscoverOk;

			ensureContentPathOption(state.contentPath);
			$('#gitmdbridge-folder').val(state.contentPath || '');
			fillFields();
		}).fail(function () {
			state.forceEditPaths = true;
			updateDiscoveryVisibility();
		}).always(function () {
			clearLoading();
		});
	}

	function extractAjaxErrorMessage(xhr, fallbackMessage) {
		if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
			return xhr.responseJSON.data.message;
		}
		return fallbackMessage;
	}

	function connectTokenIfNeeded() {
		var deferred = $.Deferred();
		if (state.authMode !== 'token' || state.patConnected) {
			deferred.resolve();
			return deferred.promise();
		}

		var token = $('#gitmdbridge-personal-token').val() || '';
		if (!token) {
			deferred.resolve();
			return deferred.promise();
		}

		request('gitmdbridge_set_personal_token', {
			token: token,
			provider: state.provider
		}).done(function (response) {
			if (!response || !response.success) {
				deferred.reject((response && response.data && response.data.message) || 'Could not connect token.');
				return;
			}
			state.patConnectedProviders[state.provider] = true;
			state.patConnected = true;
			fillFields();
			updateConfigVisibility();
			loadRepositories().then(function () {
				return loadBranches();
			}).then(function () {
				return loadFolders();
			}).then(function () {
				return autoDiscoverPaths();
			}).always(function () {
				deferred.resolve();
			});
		}).fail(function (xhr) {
			deferred.reject(extractAjaxErrorMessage(xhr, 'Could not connect token.'));
		});

		return deferred.promise();
	}

	function syncStateFromServer() {
		return request('gitmdbridge_get_connection').done(function (response) {
			if (response && response.success && response.data) {
				state = $.extend({}, state, response.data);
				refreshTopButton();
				applyProviderVisualState();
				fillFields();
				loadRepositories().then(function () {
					return loadBranches();
				}).then(function () {
					return loadFolders();
				}).then(function () {
					return autoDiscoverPaths();
				});
			}
		});
	}

	function showError(message) {
		window.alert(message || 'Could not connect right now.');
	}

	function showStatus(message, isError) {
		var $status = $('#gitmdbridge-save-status');
		$status.text(message || '');
		$status.toggleClass('is-error', !!isError);
		$status.toggleClass('is-success', !isError && !!message);
	}

	$(document).on('click', '.gitmdbridge-provider', function () {
		state.provider = $(this).data('provider');
		if (state.provider !== 'github') {
			setAuthMode('token');
		}
		applyProviderVisualState();
		updateAuthModeUI();
		loadRepositories();
	});

	$(document).on('click', '#gitmdbridge-auth-toggle', function (event) {
		event.preventDefault();
		setAuthMode(state.authMode === 'oauth' ? 'token' : 'oauth');
	});

	$(document).on('click', '#gitmdbridge-github-oauth-button', function () {
		if (state.provider !== 'github') {
			showError('Select GitHub provider for one-click OAuth.');
			return;
		}
		if (!gitmdbridgeAdmin.hasGithubClientConfig) {
			showError('OAuth not configured. Switch to Personal Access Token.');
			return;
		}

		request('gitmdbridge_start_github_oauth').done(function (response) {
			if (!response || !response.success || !response.data || !response.data.authorizeUrl) {
				showError((response && response.data && response.data.message) || 'Could not start OAuth.');
				return;
			}
			window.location.href = response.data.authorizeUrl;
		}).fail(function (xhr) {
			showError(extractAjaxErrorMessage(xhr, 'Could not start OAuth.'));
		});
	});

	$(document).on('click', '#gitmdbridge-connect-submit', function () {
		if (state.authMode === 'token' && !state.patConnected) {
			var draftToken = $('#gitmdbridge-personal-token').val() || '';
			if (!draftToken) {
				$('#gitmdbridge-token-status').text('Read-only mode (public repository) active.');
			}
		}

		if (state.authMode === 'oauth' && state.provider === 'github' && !state.oauthConnected) {
			showError('Connect GitHub OAuth first.');
			return;
		}

		setLoading();

		connectTokenIfNeeded().done(function () {
			state.repository = $('#gitmdbridge-repository').val() || '';
			state.branch = $('#gitmdbridge-branch').val() || '';
			state.contentPath = $('#gitmdbridge-folder').val() || state.contentPath || '';
			state.languagesPath = $('#gitmdbridge-languages-path').val() || '';
			state.defaultContentLanguage = normalizeLocaleKey($('#gitmdbridge-default-language').val() || state.defaultContentLanguage || state.wpDefaultLanguage || 'en_US');
			state.customApiBase = $('#gitmdbridge-custom-api-base').val() || '';
			state.selectedLanguages = collectSelectedLanguages();

			if (!state.repository || !state.branch || !state.contentPath) {
				$('#gitmdbridge-save-status').text('Select repository, branch and content path.').removeClass('is-success').addClass('is-error');
				clearLoading();
				return;
			}

			request('gitmdbridge_set_connection', {
				provider: state.provider,
				authMode: state.authMode,
				repository: state.repository,
				branch: state.branch,
				contentPath: state.contentPath,
				languagesPath: state.languagesPath,
				defaultContentLanguage: state.defaultContentLanguage,
				customApiBase: state.customApiBase,
				selectedLanguages: state.selectedLanguages
			}).done(function (response) {
				if (!response || !response.success) {
					showError((response && response.data && response.data.message) || 'Connection failed.');
					return;
				}

				state = $.extend({}, state, response.data);
				refreshTopButton();
				applyProviderVisualState();
				showStatus('Connection saved. Importing listing...', false);

				request('gitmdbridge_import_minimal_posts', {
					provider: state.provider,
					repository: state.repository,
					branch: state.branch,
					contentPath: state.contentPath,
					customApiBase: state.customApiBase
				}).done(function (importResponse) {
					if (!importResponse || !importResponse.success) {
						showStatus((importResponse && importResponse.data && importResponse.data.message) || 'Connection saved, but import failed.', true);
						clearLoading();
						return;
					}

					var data = importResponse.data || {};
					var created = typeof data.created === 'number' ? data.created : 0;
					var updated = typeof data.updated === 'number' ? data.updated : 0;
					showStatus('Saved and imported. Created: ' + created + ', updated: ' + updated + '.', false);
					clearLoading();
					setTimeout(function () {
						window.location.href = gitmdbridgeAdmin.postsListUrl || window.location.href;
					}, 450);
				}).fail(function (xhr) {
					showStatus(extractAjaxErrorMessage(xhr, 'Connection saved, but import failed.'), true);
					clearLoading();
				});
			}).fail(function (xhr) {
				clearLoading();
				showError(extractAjaxErrorMessage(xhr, 'Connection failed.'));
			});
		}).fail(function (message) {
			clearLoading();
			showError(message || 'Could not connect token.');
		});
	});

	$(document).on('click', '#gitmdbridge-token-disconnect', function (event) {
		event.preventDefault();
		request('gitmdbridge_disconnect_personal_token', { provider: state.provider }).done(function (response) {
			if (!response || !response.success) {
				showError((response && response.data && response.data.message) || 'Could not disconnect token.');
				return;
			}

			state.patConnectedProviders[state.provider] = false;
			state.patConnected = false;
			state.connected = false;
			state.repository = '';
			state.branch = '';
			state.contentPath = '';
			state.languagesPath = '';
			state.languagePaths = [];
			state.selectedLanguages = [];
			fillFields();
			refreshTopButton();
			updateConfigVisibility();
			$('#gitmdbridge-token-status').text('');
		}).fail(function (xhr) {
			showError(extractAjaxErrorMessage(xhr, 'Could not disconnect token.'));
		});
	});

	$(document).on('change blur', '#gitmdbridge-repository', function () {
		state.repository = $(this).val() || '';
		state.branch = '';
		state.contentPath = '';
		loadBranches().then(function () {
			return loadFolders();
		}).then(function () {
			return autoDiscoverPaths();
		});
	});

	$(document).on('change', '#gitmdbridge-branch', function () {
		state.branch = $(this).val() || '';
		state.contentPath = '';
		loadFolders().then(function () {
			return autoDiscoverPaths();
		});
	});

	$(document).on('change', '#gitmdbridge-folder', function () {
		state.contentPath = $(this).val() || '';
	});

	$(document).on('change', '#gitmdbridge-languages-path', function () {
		state.languagesPath = $(this).val() || '';
	});

	$(document).on('change', '#gitmdbridge-default-language', function () {
		state.defaultContentLanguage = normalizeLocaleKey($(this).val() || '');
	});

	$(document).on('change blur', '#gitmdbridge-custom-api-base', function () {
		state.customApiBase = $(this).val() || '';
	});

	$(document).on('click', '#gitmdbridge-toggle-languages', function (event) {
		event.preventDefault();
		state.languagesExpanded = !state.languagesExpanded;
		renderLanguageOptions(state.languageOptions || []);
	});

	$(document).on('click', '#gitmdbridge-force-edit', function (event) {
		event.preventDefault();
		state.forceEditPaths = !state.forceEditPaths;
		updateDiscoveryVisibility();
	});

	$(document).on('click', '#gitmdbridge-connect-cancel', function () {
		tb_remove();
	});

	$(function () {
		ensureTopButton();
		state.provider = 'github';
		state.oauthUiUnlocked = hasOauthSuccessParam();
		setAuthMode('token');
		applyProviderVisualState();
		syncStateFromServer();

		$(document).on('click', '#gitmdbridge-connect-button', function () {
			setTimeout(function () {
				$('#TB_window').addClass('plugin-details-modal');
			}, 0);
		});
	});
})(jQuery);
