<?php
/**
 * Plugin Name: Git Markdown Bridge
 * Description: Minimal bootstrap plugin for Git Markdown Bridge.
 * Version: 0.3.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: GitMD Bridge
 * License: GPL-2.0-or-later
 * Text Domain: gitmdbridge
 */

defined( 'ABSPATH' ) || exit;

define( 'GITMDBRIDGE_VERSION', '0.3.0' );
define( 'GITMDBRIDGE_FILE', __FILE__ );
define( 'GITMDBRIDGE_URL', plugin_dir_url( __FILE__ ) );

add_action( 'admin_enqueue_scripts', 'gitmdbridge_admin_enqueue' );
add_action( 'admin_footer', 'gitmdbridge_render_connect_modal' );
add_action( 'admin_post_gitmdbridge_github_oauth_callback', 'gitmdbridge_github_oauth_callback' );

add_action( 'wp_ajax_gitmdbridge_get_connection', 'gitmdbridge_ajax_get_connection' );
add_action( 'wp_ajax_gitmdbridge_set_connection', 'gitmdbridge_ajax_set_connection' );
add_action( 'wp_ajax_gitmdbridge_start_github_oauth', 'gitmdbridge_ajax_start_github_oauth' );
add_action( 'wp_ajax_gitmdbridge_set_personal_token', 'gitmdbridge_ajax_set_personal_token' );
add_action( 'wp_ajax_gitmdbridge_disconnect_personal_token', 'gitmdbridge_ajax_disconnect_personal_token' );
add_action( 'wp_ajax_gitmdbridge_list_repositories', 'gitmdbridge_ajax_list_repositories' );
add_action( 'wp_ajax_gitmdbridge_list_branches', 'gitmdbridge_ajax_list_branches' );
add_action( 'wp_ajax_gitmdbridge_list_folders', 'gitmdbridge_ajax_list_folders' );
add_action( 'wp_ajax_gitmdbridge_autodiscover_paths', 'gitmdbridge_ajax_autodiscover_paths' );
add_action( 'wp_ajax_gitmdbridge_import_minimal_posts', 'gitmdbridge_ajax_import_minimal_posts' );
add_filter( 'display_post_states', 'gitmdbridge_display_post_states', 10, 2 );
add_action( 'init', 'gitmdbridge_handle_language_switch' );
add_action( 'admin_bar_menu', 'gitmdbridge_add_language_switcher_to_admin_bar', 100 );
add_action( 'restrict_manage_posts', 'gitmdbridge_render_admin_language_filter' );
add_action( 'pre_get_posts', 'gitmdbridge_filter_query_by_language' );
add_action( 'wp_footer', 'gitmdbridge_render_frontend_language_switcher' );

/**
 * Load scripts only in the Posts list screen.
 */
function gitmdbridge_admin_enqueue( $hook_suffix ) {
	if ( 'edit.php' !== $hook_suffix ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || 'post' !== $screen->post_type ) {
		return;
	}

	add_thickbox();

	wp_enqueue_style(
		'gitmdbridge-admin',
		GITMDBRIDGE_URL . 'assets/admin.css',
		array(),
		GITMDBRIDGE_VERSION
	);

	wp_enqueue_script(
		'gitmdbridge-admin',
		GITMDBRIDGE_URL . 'assets/admin.js',
		array( 'jquery', 'thickbox' ),
		GITMDBRIDGE_VERSION,
		true
	);

	wp_localize_script(
		'gitmdbridge-admin',
		'gitmdbridgeAdmin',
		array(
			'ajaxUrl'                => admin_url( 'admin-ajax.php' ),
			'nonce'                  => wp_create_nonce( 'gitmdbridge_connect_nonce' ),
			'hasGithubClientConfig'  => gitmdbridge_has_github_client_config(),
			'postsListUrl'           => admin_url( 'edit.php' ),
			'oauthCallbackActionUrl' => admin_url( 'admin-post.php?action=gitmdbridge_github_oauth_callback' ),
		)
	);
}

/**
 * Print modal markup in admin footer only on post list.
 */
function gitmdbridge_render_connect_modal() {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-post' !== $screen->id ) {
		return;
	}
	?>
	<div id="gitmdbridge-connect-modal" style="display:none;">
		<div class="gitmdbridge-modal-inner">
			<div id="gitmdbridge-blockui" class="gitmdbridge-blockui is-hidden" aria-hidden="true">
				<div class="gitmdbridge-blockui-content">
					<span class="spinner is-active" aria-hidden="true"></span>
				</div>
			</div>

			<h2>Git connection</h2>

			<div class="gitmdbridge-provider-grid" role="radiogroup" aria-label="Git provider">
				<button type="button" class="gitmdbridge-provider" data-provider="github" aria-pressed="false">
					<span class="gitmdbridge-logo" aria-hidden="true">
						<img src="<?php echo esc_url( GITMDBRIDGE_URL . 'assets/logos/github.svg' ); ?>" alt="" />
					</span>
					<span>GitHub</span>
				</button>
				<button type="button" class="gitmdbridge-provider" data-provider="gitlab" aria-pressed="false">
					<span class="gitmdbridge-logo" aria-hidden="true">
						<img src="<?php echo esc_url( GITMDBRIDGE_URL . 'assets/logos/gitlab.svg' ); ?>" alt="" />
					</span>
					<span>GitLab</span>
				</button>
				<button type="button" class="gitmdbridge-provider" data-provider="bitbucket" aria-pressed="false">
					<span class="gitmdbridge-logo" aria-hidden="true">
						<img src="<?php echo esc_url( GITMDBRIDGE_URL . 'assets/logos/bitbucket.svg' ); ?>" alt="" />
					</span>
					<span>Bitbucket</span>
				</button>
				<button type="button" class="gitmdbridge-provider" data-provider="custom" aria-pressed="false">
					<span class="gitmdbridge-logo" aria-hidden="true">API</span>
					<span>Custom</span>
				</button>
			</div>

			<div class="gitmdbridge-auth-panel" aria-live="polite">
				<div class="gitmdbridge-auth-topbar">
					<a href="#" id="gitmdbridge-auth-toggle" class="gitmdbridge-link-toggle">Personal Access Token</a>
				</div>

				<div class="gitmdbridge-oauth-actions is-hidden">
					<button type="button" class="button button-primary" id="gitmdbridge-github-oauth-button">Connect GitHub with one click</button>
					<p id="gitmdbridge-oauth-status" class="gitmdbridge-status-text"></p>
				</div>

				<div class="gitmdbridge-token-actions is-hidden">
					<label>
						<span class="gitmdbridge-token-row">
							<span>Personal Access Token</span>
							<a href="#" id="gitmdbridge-token-disconnect" class="gitmdbridge-link-toggle is-hidden">Disconnect</a>
						</span>
						<input type="password" id="gitmdbridge-personal-token" placeholder="github_pat_..." autocomplete="off" />
					</label>
					<p class="components-base-control__help gitmdbridge-token-help">Get your token at <a id="gitmdbridge-token-help-link" class="components-external-link" href="https://github.com/settings/tokens" target="_blank" rel="external noreferrer noopener"><span id="gitmdbridge-token-help-link-text" class="components-external-link__contents">github.com/settings/tokens</span><span class="components-external-link__icon wp-exclude-emoji" aria-label="(opens in a new tab)">↗</span></a></p>
					<p id="gitmdbridge-token-status" class="gitmdbridge-status-text"></p>
				</div>

				<p id="gitmdbridge-loading" class="gitmdbridge-status-text is-hidden"></p>

				<div class="gitmdbridge-custom-config is-hidden">
					<label>
						<span>Custom API base URL</span>
						<input type="url" id="gitmdbridge-custom-api-base" placeholder="https://api.example.com" autocomplete="off" />
					</label>
				</div>

				<div class="gitmdbridge-repo-fields is-hidden">
					<label>
						<span>Repository</span>
						<input type="text" id="gitmdbridge-repository" list="gitmdbridge-repository-options" placeholder="owner/repo" autocomplete="off" />
						<datalist id="gitmdbridge-repository-options"></datalist>
					</label>
					<label>
						<span>Branch</span>
						<select id="gitmdbridge-branch">
							<option value="">Select branch</option>
						</select>
					</label>
					<label>
						<span>Content path</span>
						<select id="gitmdbridge-folder">
							<option value="">/ (root)</option>
						</select>
					</label>
				</div>

				<div class="gitmdbridge-discovery is-hidden">
					<label>
						<span>Default content language</span>
						<select id="gitmdbridge-default-language"></select>
					</label>
					<div class="gitmdbridge-languages-header">
						<span id="gitmdbridge-languages-label">Languages path (i18n)</span>
						<a href="#" id="gitmdbridge-force-edit" class="gitmdbridge-link-toggle">Change</a>
					</div>
					<div class="gitmdbridge-discovery-grid is-hidden">
						<label>
							<span class="screen-reader-text">Languages path</span>
							<select id="gitmdbridge-languages-path">
								<option value="">Select languages path</option>
							</select>
						</label>
						<p id="gitmdbridge-optional-help" class="gitmdbridge-optional-help">Optional, only if the repository has translated content.</p>
					</div>
					<a href="#" id="gitmdbridge-toggle-languages" class="gitmdbridge-link-toggle is-hidden">Show languages</a>
					<div id="gitmdbridge-language-options-wrap" class="is-hidden">
						<div class="gitmdbridge-language-options" id="gitmdbridge-language-options"></div>
					</div>
				</div>
			</div>

			<div class="gitmdbridge-actions">
				<p id="gitmdbridge-save-status" class="gitmdbridge-status-text"></p>
				<button type="button" class="button button-primary" id="gitmdbridge-connect-submit">Save</button>
				<button type="button" class="button" id="gitmdbridge-connect-cancel">Cancel</button>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Return current connection and OAuth status.
 */
function gitmdbridge_ajax_get_connection() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
	}

	check_ajax_referer( 'gitmdbridge_connect_nonce', 'nonce' );

	$state      = get_option( 'gitmdbridge_connection_state', array() );
	$oauth      = get_option( 'gitmdbridge_github_oauth', array() );
	$provider   = isset( $state['provider'] ) ? sanitize_key( $state['provider'] ) : 'github';
	$oauth_ok   = ! empty( $oauth['access_token'] );
	$pat_map    = gitmdbridge_get_personal_token_states();
	$pat_ok     = ! empty( $pat_map[ $provider ] );
	$status_msg = $oauth_ok ? 'GitHub connected.' : '';
	$wp_lang_locale = str_replace( '-', '_', get_locale() );
	$available_language_locales = gitmdbridge_wordpress_available_locales();

	wp_send_json_success(
		array(
			'connected'          => ! empty( $state['connected'] ),
			'provider'           => $provider,
			'repository'         => isset( $state['repository'] ) ? sanitize_text_field( $state['repository'] ) : '',
			'branch'             => isset( $state['branch'] ) ? sanitize_text_field( $state['branch'] ) : '',
			'contentPath'        => isset( $state['content_path'] ) ? sanitize_text_field( $state['content_path'] ) : ( isset( $state['folder'] ) ? sanitize_text_field( $state['folder'] ) : '' ),
			'languagesPath'      => isset( $state['languages_path'] ) ? sanitize_text_field( $state['languages_path'] ) : ( isset( $state['i18n_path'] ) ? sanitize_text_field( $state['i18n_path'] ) : '' ),
			'customApiBase'      => isset( $state['custom_api_base'] ) ? esc_url_raw( $state['custom_api_base'] ) : '',
			'selectedLanguages'  => isset( $state['selected_languages'] ) && is_array( $state['selected_languages'] ) ? array_values( array_map( 'sanitize_text_field', $state['selected_languages'] ) ) : array(),
			'availableLanguages' => $available_language_locales,
			'wpDefaultLanguage'  => $wp_lang_locale,
			'defaultContentLanguage' => $wp_lang_locale,
			'oauthConnected'     => $oauth_ok,
			'oauthStatusMessage' => $status_msg,
			'patConnected'       => $pat_ok,
			'patConnectedProviders' => $pat_map,
		)
	);
}

/**
 * Save personal access token for API requests.
 */
function gitmdbridge_ajax_set_personal_token() {
	gitmdbridge_require_admin_ajax();
	$provider = isset( $_POST['provider'] ) ? gitmdbridge_normalize_provider( wp_unslash( $_POST['provider'] ) ) : 'github';

	$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	if ( '' === $token ) {
		wp_send_json_error( array( 'message' => 'Token is required.' ), 400 );
	}
	$tokens              = get_option( 'gitmdbridge_provider_tokens', array() );
	$tokens[ $provider ] = array(
		'token'  => $token,
		'set_at' => time(),
	);

	update_option( 'gitmdbridge_provider_tokens', $tokens, false );

	wp_send_json_success(
		array(
			'provider'     => $provider,
			'patConnected' => true,
		)
	);
}

/**
 * Disconnect personal access token.
 */
function gitmdbridge_ajax_disconnect_personal_token() {
	gitmdbridge_require_admin_ajax();
	$provider = isset( $_POST['provider'] ) ? gitmdbridge_normalize_provider( wp_unslash( $_POST['provider'] ) ) : 'github';
	$tokens   = get_option( 'gitmdbridge_provider_tokens', array() );
	if ( isset( $tokens[ $provider ] ) ) {
		unset( $tokens[ $provider ] );
		update_option( 'gitmdbridge_provider_tokens', $tokens, false );
	}

	wp_send_json_success(
		array(
			'provider'     => $provider,
			'patConnected' => false,
		)
	);
}

/**
 * Persist selected provider/repository settings.
 */
function gitmdbridge_ajax_set_connection() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
	}

	check_ajax_referer( 'gitmdbridge_connect_nonce', 'nonce' );

	$provider   = isset( $_POST['provider'] ) ? sanitize_text_field( wp_unslash( $_POST['provider'] ) ) : '';
	$repository = isset( $_POST['repository'] ) ? sanitize_text_field( wp_unslash( $_POST['repository'] ) ) : '';
	$branch     = isset( $_POST['branch'] ) ? sanitize_text_field( wp_unslash( $_POST['branch'] ) ) : '';
	$content_path   = isset( $_POST['contentPath'] ) ? sanitize_text_field( wp_unslash( $_POST['contentPath'] ) ) : '';
	$languages_path = isset( $_POST['languagesPath'] ) ? sanitize_text_field( wp_unslash( $_POST['languagesPath'] ) ) : '';
	$custom_api_base = isset( $_POST['customApiBase'] ) ? esc_url_raw( wp_unslash( $_POST['customApiBase'] ) ) : '';
	$default_content_language = isset( $_POST['defaultContentLanguage'] ) ? gitmdbridge_wp_locale_to_language( wp_unslash( $_POST['defaultContentLanguage'] ) ) : '';
	$selected_languages = array();
	if ( isset( $_POST['selectedLanguages'] ) ) {
		$selected_languages = wp_unslash( $_POST['selectedLanguages'] );
	} elseif ( isset( $_POST['languages'] ) ) {
		$selected_languages = wp_unslash( $_POST['languages'] );
	}
	if ( ! is_array( $selected_languages ) ) {
		$selected_languages = array();
	}
	$selected_languages = array_values( array_filter( array_map( 'sanitize_text_field', $selected_languages ) ) );

	if ( '' === $provider ) {
		wp_send_json_error( array( 'message' => 'Select a provider first.' ), 400 );
	}

	if ( '' === $repository || '' === $branch || '' === $content_path ) {
		wp_send_json_error( array( 'message' => 'Select repository, branch and content path.' ), 400 );
	}

	$state = array(
		'connected'      => true,
		'provider'       => gitmdbridge_normalize_provider( $provider ),
		'repository'     => $repository,
		'branch'         => $branch,
		'content_path'   => $content_path,
		'languages_path' => $languages_path,
		'custom_api_base' => $custom_api_base,
		'default_content_language' => '' !== $default_content_language ? $default_content_language : gitmdbridge_default_language(),
		'selected_languages' => $selected_languages,
	);

	update_option( 'gitmdbridge_connection_state', $state, false );
	wp_send_json_success( $state );
}

/**
 * Convert internal language key (e.g. pt-br) to WP locale value (e.g. pt_BR).
 */
function gitmdbridge_language_to_wp_locale( $lang ) {
	$lang = gitmdbridge_normalize_language( $lang );
	if ( '' === $lang ) {
		return str_replace( '-', '_', get_locale() );
	}

	if ( 'pt-br' === $lang ) {
		return 'pt_BR';
	}

	$parts = explode( '-', $lang, 2 );
	if ( count( $parts ) === 2 ) {
		return strtolower( $parts[0] ) . '_' . strtoupper( $parts[1] );
	}

	$default_lang = gitmdbridge_default_language();
	$default_bits = explode( '-', $default_lang, 2 );
	if ( isset( $default_bits[0] ) && $default_bits[0] === strtolower( $parts[0] ) && isset( $default_bits[1] ) ) {
		return strtolower( $default_bits[0] ) . '_' . strtoupper( $default_bits[1] );
	}

	return strtolower( $parts[0] ) . '_' . strtoupper( $parts[0] );
}

/**
 * Convert WP locale value (e.g. pt_BR) to internal language key (e.g. pt-br).
 */
function gitmdbridge_wp_locale_to_language( $locale ) {
	$locale = sanitize_text_field( (string) $locale );
	$locale = str_replace( '-', '_', $locale );
	$locale = preg_replace( '/[^A-Za-z_]/', '', $locale );
	if ( '' === $locale ) {
		return '';
	}

	$parts = explode( '_', $locale );
	if ( empty( $parts[0] ) ) {
		return '';
	}

	$lang = strtolower( $parts[0] );
	if ( isset( $parts[1] ) && '' !== $parts[1] ) {
		$lang .= '-' . strtolower( $parts[1] );
	}

	return gitmdbridge_normalize_language( $lang );
}

/**
 * Return all available WordPress locales with human-readable labels.
 */
function gitmdbridge_wordpress_available_locales() {
	$locales = array();
	if ( function_exists( 'get_available_languages' ) ) {
		$locales = get_available_languages();
	}

	if ( ! function_exists( 'wp_get_available_translations' ) ) {
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
	}

	if ( function_exists( 'wp_get_available_translations' ) ) {
		$translations = wp_get_available_translations();
		if ( is_array( $translations ) ) {
			foreach ( $translations as $locale => $info ) {
				if ( is_string( $locale ) && '' !== $locale ) {
					$locales[] = $locale;
				}
			}
		}
	}

	$current = str_replace( '-', '_', get_locale() );
	$locales[] = $current;
	$locales[] = 'en_US';
	$locales = array_values( array_unique( array_filter( $locales ) ) );
	sort( $locales );

	$admin_locale = str_replace( '-', '_', determine_locale() );
	$options = array();
	foreach ( $locales as $locale ) {
		$label = str_replace( '_', '-', $locale );
		if ( class_exists( 'Locale' ) ) {
			$display = Locale::getDisplayName( $locale, $admin_locale );
			if ( is_string( $display ) && '' !== trim( $display ) ) {
				$label = sanitize_text_field( $display );
			}
		}

		$options[ $locale ] = $label;
	}

	return $options;
}

/**
 * Start OAuth authorization flow for GitHub.
 */
function gitmdbridge_ajax_start_github_oauth() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
	}

	check_ajax_referer( 'gitmdbridge_connect_nonce', 'nonce' );

	if ( ! gitmdbridge_has_github_client_config() ) {
		wp_send_json_error(
			array( 'message' => 'Missing GitHub OAuth credentials. Define GITMDBRIDGE_GITHUB_CLIENT_ID and GITMDBRIDGE_GITHUB_CLIENT_SECRET.' ),
			400
		);
	}

	$state_key = wp_generate_password( 24, false, false );
	set_transient( 'gitmdbridge_oauth_state_' . get_current_user_id(), $state_key, 10 * MINUTE_IN_SECONDS );

	$url = add_query_arg(
		array(
			'client_id'    => GITMDBRIDGE_GITHUB_CLIENT_ID,
			'redirect_uri' => admin_url( 'admin-post.php?action=gitmdbridge_github_oauth_callback' ),
			'scope'        => 'repo read:org',
			'state'        => $state_key,
		),
		'https://github.com/login/oauth/authorize'
	);

	wp_send_json_success( array( 'authorizeUrl' => esc_url_raw( $url ) ) );
}

/**
 * Handle OAuth callback and store access token.
 */
function gitmdbridge_github_oauth_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized', 'gitmdbridge' ) );
	}

	$state      = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
	$code       = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
	$stored_key = get_transient( 'gitmdbridge_oauth_state_' . get_current_user_id() );

	if ( '' === $code || '' === $state || ! $stored_key || ! hash_equals( $stored_key, $state ) ) {
		wp_safe_redirect( admin_url( 'edit.php?post_type=post&gitmdbridge_oauth=error' ) );
		exit;
	}

	delete_transient( 'gitmdbridge_oauth_state_' . get_current_user_id() );

	$response = wp_remote_post(
		'https://github.com/login/oauth/access_token',
		array(
			'timeout' => 20,
			'headers' => array(
				'Accept' => 'application/json',
			),
			'body'    => array(
				'client_id'     => GITMDBRIDGE_GITHUB_CLIENT_ID,
				'client_secret' => GITMDBRIDGE_GITHUB_CLIENT_SECRET,
				'code'          => $code,
				'redirect_uri'  => admin_url( 'admin-post.php?action=gitmdbridge_github_oauth_callback' ),
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		wp_safe_redirect( admin_url( 'edit.php?post_type=post&gitmdbridge_oauth=error' ) );
		exit;
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( empty( $body['access_token'] ) ) {
		wp_safe_redirect( admin_url( 'edit.php?post_type=post&gitmdbridge_oauth=error' ) );
		exit;
	}

	update_option(
		'gitmdbridge_github_oauth',
		array(
			'access_token' => sanitize_text_field( $body['access_token'] ),
			'token_type'   => isset( $body['token_type'] ) ? sanitize_text_field( $body['token_type'] ) : 'bearer',
			'set_at'       => time(),
		),
		false
	);

	wp_safe_redirect( admin_url( 'edit.php?post_type=post&gitmdbridge_oauth=success' ) );
	exit;
}

/**
 * List GitHub repositories for current token.
 */
function gitmdbridge_ajax_list_repositories() {
	gitmdbridge_require_admin_ajax();
	$provider        = isset( $_POST['provider'] ) ? gitmdbridge_normalize_provider( wp_unslash( $_POST['provider'] ) ) : 'github';
	$custom_api_base = isset( $_POST['customApiBase'] ) ? esc_url_raw( wp_unslash( $_POST['customApiBase'] ) ) : '';

	if ( 'github' !== $provider ) {
		wp_send_json_success( array( 'repositories' => array() ) );
	}

	$response = gitmdbridge_provider_request( $provider, '/user/repos?per_page=100&sort=updated', array(), true, $custom_api_base );
	if ( is_wp_error( $response ) ) {
		// Public-read mode without token: repo list is empty and repository can be typed manually.
		if ( 'gitmdbridge_missing_token' === $response->get_error_code() ) {
			wp_send_json_success( array( 'repositories' => array() ) );
		}
		wp_send_json_error( array( 'message' => $response->get_error_message() ), 400 );
	}

	$repos = array();
	foreach ( $response as $repo ) {
		if ( empty( $repo['full_name'] ) ) {
			continue;
		}

		$repos[] = array(
			'fullName'      => sanitize_text_field( $repo['full_name'] ),
			'defaultBranch' => isset( $repo['default_branch'] ) ? sanitize_text_field( $repo['default_branch'] ) : 'main',
			'private'       => ! empty( $repo['private'] ),
		);
	}

	wp_send_json_success( array( 'repositories' => $repos ) );
}

/**
 * List branches for repository.
 */
function gitmdbridge_ajax_list_branches() {
	gitmdbridge_require_admin_ajax();
	$provider        = isset( $_POST['provider'] ) ? gitmdbridge_normalize_provider( wp_unslash( $_POST['provider'] ) ) : 'github';
	$custom_api_base = isset( $_POST['customApiBase'] ) ? esc_url_raw( wp_unslash( $_POST['customApiBase'] ) ) : '';

	$repo = isset( $_POST['repository'] ) ? sanitize_text_field( wp_unslash( $_POST['repository'] ) ) : '';
	if ( '' === $repo ) {
		wp_send_json_error( array( 'message' => 'Repository is required.' ), 400 );
	}

	$response = gitmdbridge_provider_list_branches( $provider, $repo, $custom_api_base );
	if ( is_wp_error( $response ) ) {
		wp_send_json_error( array( 'message' => $response->get_error_message() ), 400 );
	}

	$branches = array();
	foreach ( $response as $branch ) {
		if ( is_string( $branch ) && '' !== $branch ) {
			$branches[] = sanitize_text_field( $branch );
		}
	}

	wp_send_json_success( array( 'branches' => $branches ) );
}

/**
 * List folders from repository tree.
 */
function gitmdbridge_ajax_list_folders() {
	gitmdbridge_require_admin_ajax();
	$provider        = isset( $_POST['provider'] ) ? gitmdbridge_normalize_provider( wp_unslash( $_POST['provider'] ) ) : 'github';
	$custom_api_base = isset( $_POST['customApiBase'] ) ? esc_url_raw( wp_unslash( $_POST['customApiBase'] ) ) : '';

	$repo   = isset( $_POST['repository'] ) ? sanitize_text_field( wp_unslash( $_POST['repository'] ) ) : '';
	$branch = isset( $_POST['branch'] ) ? sanitize_text_field( wp_unslash( $_POST['branch'] ) ) : '';

	if ( '' === $repo || '' === $branch ) {
		wp_send_json_error( array( 'message' => 'Repository and branch are required.' ), 400 );
	}

	$folders = gitmdbridge_fetch_repository_folders( $provider, $repo, $branch, $custom_api_base );
	if ( is_wp_error( $folders ) ) {
		wp_send_json_error( array( 'message' => $folders->get_error_message() ), 400 );
	}

	wp_send_json_success( array( 'folders' => $folders ) );
}

/**
 * Auto-discover docs and i18n paths.
 */
function gitmdbridge_ajax_autodiscover_paths() {
	gitmdbridge_require_admin_ajax();
	$provider        = isset( $_POST['provider'] ) ? gitmdbridge_normalize_provider( wp_unslash( $_POST['provider'] ) ) : 'github';
	$custom_api_base = isset( $_POST['customApiBase'] ) ? esc_url_raw( wp_unslash( $_POST['customApiBase'] ) ) : '';

	$repo   = isset( $_POST['repository'] ) ? sanitize_text_field( wp_unslash( $_POST['repository'] ) ) : '';
	$branch = isset( $_POST['branch'] ) ? sanitize_text_field( wp_unslash( $_POST['branch'] ) ) : '';

	if ( '' === $repo || '' === $branch ) {
		wp_send_json_error( array( 'message' => 'Repository and branch are required.' ), 400 );
	}

	$folders = gitmdbridge_fetch_repository_folders( $provider, $repo, $branch, $custom_api_base );
	if ( is_wp_error( $folders ) ) {
		wp_send_json_error( array( 'message' => $folders->get_error_message() ), 400 );
	}

	$guess = gitmdbridge_autodiscover_paths_from_folders( $folders );
	wp_send_json_success( $guess );
}

/**
 * Shared guard for AJAX endpoints.
 */
function gitmdbridge_require_admin_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
	}

	check_ajax_referer( 'gitmdbridge_connect_nonce', 'nonce' );
}

/**
 * Query GitHub API and return decoded JSON.
 */
function gitmdbridge_provider_request( $provider, $path, $args = array(), $require_token = true, $custom_api_base = '' ) {
	$provider = gitmdbridge_normalize_provider( $provider );
	$token    = gitmdbridge_get_provider_token( $provider );

	if ( $require_token && '' === $token ) {
		return new WP_Error( 'gitmdbridge_missing_token', 'Token not connected for this provider.' );
	}

	$headers = array(
		'User-Agent' => 'GitMDBridge/' . GITMDBRIDGE_VERSION,
	);

	$base_url = 'https://api.github.com';
	if ( 'gitlab' === $provider ) {
		$base_url          = 'https://gitlab.com/api/v4';
		$headers['Accept'] = 'application/json';
		if ( '' !== $token ) {
			$headers['PRIVATE-TOKEN'] = $token;
		}
	} elseif ( 'bitbucket' === $provider ) {
		$base_url          = 'https://api.bitbucket.org/2.0';
		$headers['Accept'] = 'application/json';
		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
	} elseif ( 'custom' === $provider ) {
		$base_url          = '' !== $custom_api_base ? untrailingslashit( $custom_api_base ) : 'https://api.github.com';
		$headers['Accept'] = 'application/json';
		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
	} else {
		$headers['Accept']               = 'application/vnd.github+json';
		$headers['X-GitHub-Api-Version'] = '2022-11-28';
		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
	}

	$request = wp_remote_get(
		$base_url . $path,
		wp_parse_args(
			$args,
			array(
				'timeout' => 20,
				'headers' => $headers,
			)
		)
	);

	if ( is_wp_error( $request ) ) {
		return $request;
	}

	$status = wp_remote_retrieve_response_code( $request );
	$body   = json_decode( wp_remote_retrieve_body( $request ), true );

	if ( $status < 200 || $status > 299 ) {
		$message = isset( $body['message'] ) ? $body['message'] : 'Provider API request failed.';
		return new WP_Error( 'gitmdbridge_provider_error', sanitize_text_field( $message ) );
	}

	return is_array( $body ) ? $body : array();
}

/**
 * Normalize provider key.
 */
function gitmdbridge_normalize_provider( $provider ) {
	$provider = sanitize_key( $provider );
	$allowed  = array( 'github', 'gitlab', 'bitbucket', 'custom' );

	if ( ! in_array( $provider, $allowed, true ) ) {
		return 'github';
	}

	return $provider;
}

/**
 * Return provider token map from options.
 */
function gitmdbridge_get_personal_token_states() {
	$tokens = get_option( 'gitmdbridge_provider_tokens', array() );
	if ( ! is_array( $tokens ) ) {
		$tokens = array();
	}

	$legacy = get_option( 'gitmdbridge_github_pat', array() );
	if ( ! empty( $legacy['token'] ) && empty( $tokens['github'] ) ) {
		$tokens['github'] = array(
			'token'  => sanitize_text_field( $legacy['token'] ),
			'set_at' => ! empty( $legacy['set_at'] ) ? (int) $legacy['set_at'] : time(),
		);
		update_option( 'gitmdbridge_provider_tokens', $tokens, false );
	}

	return array(
		'github'    => ! empty( $tokens['github']['token'] ),
		'gitlab'    => ! empty( $tokens['gitlab']['token'] ),
		'bitbucket' => ! empty( $tokens['bitbucket']['token'] ),
		'custom'    => ! empty( $tokens['custom']['token'] ),
	);
}

/**
 * Return actual token string for provider.
 */
function gitmdbridge_get_provider_token( $provider ) {
	$provider = gitmdbridge_normalize_provider( $provider );

	if ( 'github' === $provider ) {
		$oauth_data = get_option( 'gitmdbridge_github_oauth', array() );
		if ( ! empty( $oauth_data['access_token'] ) ) {
			return sanitize_text_field( $oauth_data['access_token'] );
		}
	}

	$tokens = get_option( 'gitmdbridge_provider_tokens', array() );
	if ( ! is_array( $tokens ) || empty( $tokens[ $provider ]['token'] ) ) {
		return '';
	}

	return sanitize_text_field( $tokens[ $provider ]['token'] );
}

/**
 * List branches by provider.
 */
function gitmdbridge_provider_list_branches( $provider, $repository, $custom_api_base = '' ) {
	$provider = gitmdbridge_normalize_provider( $provider );
	$parts    = gitmdbridge_parse_repository_full_name( $repository );
	if ( is_wp_error( $parts ) ) {
		return $parts;
	}

	if ( 'gitlab' === $provider ) {
		$project  = rawurlencode( $parts['owner'] . '/' . $parts['repo'] );
		$response = gitmdbridge_provider_request( $provider, '/projects/' . $project . '/repository/branches?per_page=100', array(), false, $custom_api_base );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$branches = array();
		foreach ( $response as $branch ) {
			if ( ! empty( $branch['name'] ) ) {
				$branches[] = sanitize_text_field( $branch['name'] );
			}
		}
		return $branches;
	}

	if ( 'bitbucket' === $provider ) {
		$path     = sprintf( '/repositories/%s/%s/refs/branches?pagelen=100', rawurlencode( $parts['owner'] ), rawurlencode( $parts['repo'] ) );
		$response = gitmdbridge_provider_request( $provider, $path, array(), false, $custom_api_base );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$branches = array();
		$values   = isset( $response['values'] ) && is_array( $response['values'] ) ? $response['values'] : array();
		foreach ( $values as $branch ) {
			if ( ! empty( $branch['name'] ) ) {
				$branches[] = sanitize_text_field( $branch['name'] );
			}
		}
		return $branches;
	}

	$path     = sprintf( '/repos/%s/%s/branches?per_page=100', rawurlencode( $parts['owner'] ), rawurlencode( $parts['repo'] ) );
	$response = gitmdbridge_provider_request( $provider, $path, array(), false, $custom_api_base );
	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$branches = array();
	foreach ( $response as $branch ) {
		if ( ! empty( $branch['name'] ) ) {
			$branches[] = sanitize_text_field( $branch['name'] );
		}
	}

	return $branches;
}

/**
 * Parse owner/repo format.
 */
function gitmdbridge_parse_repository_full_name( $full_name ) {
	$parts = explode( '/', $full_name );
	if ( 2 !== count( $parts ) ) {
		return new WP_Error( 'gitmdbridge_repo_format', 'Repository must be in owner/repo format.' );
	}

	$owner = sanitize_text_field( $parts[0] );
	$repo  = sanitize_text_field( $parts[1] );

	if ( '' === $owner || '' === $repo ) {
		return new WP_Error( 'gitmdbridge_repo_format', 'Invalid repository format.' );
	}

	return array(
		'owner' => $owner,
		'repo'  => $repo,
	);
}

/**
 * Fetch all folders from a branch tree.
 */
function gitmdbridge_fetch_repository_folders( $provider, $repository, $branch, $custom_api_base = '' ) {
	$parts = gitmdbridge_parse_repository_full_name( $repository );
	if ( is_wp_error( $parts ) ) {
		return $parts;
	}

	$tree = gitmdbridge_fetch_repository_tree( $provider, $repository, $branch, $custom_api_base );
	if ( is_wp_error( $tree ) ) {
		return $tree;
	}

	$folders = array();
	foreach ( $tree as $item ) {
		if ( empty( $item['path'] ) || empty( $item['type'] ) ) {
			continue;
		}

		if ( 'tree' !== $item['type'] && 'commit_directory' !== $item['type'] ) {
			continue;
		}

		$folders[] = sanitize_text_field( $item['path'] );
	}

	$folders = array_values( array_unique( $folders ) );
	sort( $folders );

	return $folders;
}

/**
 * Guess docs and translation paths from folder list.
 */
function gitmdbridge_autodiscover_paths_from_folders( $folders ) {
	$content_path   = '';
	$languages_path = '';

	$posts_candidates = array(
		'posts',
		'content/posts',
		'src/content/posts',
	);

	$docs_candidates = array(
		'docs',
		'content/docs',
		'src/content/docs',
	);

	foreach ( $posts_candidates as $candidate ) {
		if ( in_array( $candidate, $folders, true ) ) {
			$content_path = $candidate;
			break;
		}
	}

	if ( '' === $content_path ) {
		foreach ( $docs_candidates as $candidate ) {
			if ( in_array( $candidate, $folders, true ) ) {
				$content_path = $candidate;
				break;
			}
		}
	}

	if ( '' === $content_path ) {
		foreach ( $folders as $folder ) {
			if ( false !== strpos( $folder, '/posts' ) || 'posts' === $folder ) {
				$content_path = $folder;
				break;
			}
		}
	}

	if ( '' === $content_path ) {
		foreach ( $folders as $folder ) {
			if ( false !== strpos( $folder, '/docs' ) || 'docs' === $folder ) {
				$content_path = $folder;
				break;
			}
		}
	}

	foreach ( $folders as $folder ) {
		if ( false !== stripos( $folder, 'i18n' ) || false !== stripos( $folder, 'translations' ) || false !== stripos( $folder, 'languages' ) ) {
			$languages_path = $folder;
			break;
		}
	}

	$language_paths = gitmdbridge_direct_children_paths( $folders, $languages_path );

	return array(
		'contentPath'      => $content_path,
		'languagesPath'    => $languages_path,
		'languagePaths'    => $language_paths,
		'languageOptions'  => gitmdbridge_locale_options_from_paths( $language_paths ),
		'autoDiscoverOk'   => ( '' !== $content_path || '' !== $languages_path ),
	);
}

/**
 * Return direct child directories of a base path.
 */
function gitmdbridge_direct_children_paths( $folders, $base_path ) {
	if ( '' === $base_path ) {
		return array();
	}

	$children = array();
	$prefix   = trailingslashit( $base_path );

	foreach ( $folders as $folder ) {
		if ( 0 !== strpos( $folder, $prefix ) ) {
			continue;
		}

		$relative = substr( $folder, strlen( $prefix ) );
		if ( '' === $relative ) {
			continue;
		}

		$parts = explode( '/', $relative );
		if ( empty( $parts[0] ) ) {
			continue;
		}

		$child_path          = $prefix . $parts[0];
		$children[ $child_path ] = $child_path;
	}

	$children = array_values( $children );
	sort( $children );

	// Fallback: if base path itself is a locale folder and has no direct child.
	if ( empty( $children ) ) {
		$base_leaf = basename( str_replace( '\\', '/', $base_path ) );
		if ( gitmdbridge_is_locale_slug( $base_leaf ) ) {
			$children[] = $base_path;
		}
	}

	return $children;
}

/**
 * Build locale option labels from folder paths.
 */
function gitmdbridge_locale_options_from_paths( $paths ) {
	$options = array();
	foreach ( $paths as $path ) {
		$locale = gitmdbridge_locale_from_path( $path );
		$label  = gitmdbridge_locale_display_name( $locale );
		$options[] = array(
			'path'   => $path,
			'locale' => $locale,
			'label'  => $label,
		);
	}

	return $options;
}

/**
 * Extract locale-like leaf from path.
 */
function gitmdbridge_locale_from_path( $path ) {
	$leaf = basename( str_replace( '\\', '/', $path ) );
	return sanitize_text_field( str_replace( '_', '-', $leaf ) );
}

/**
 * Detect locale-like slug (e.g. pt-BR, en, fr_FR).
 */
function gitmdbridge_is_locale_slug( $slug ) {
	$normalized = str_replace( '-', '_', $slug );
	return (bool) preg_match( '/^[a-z]{2,3}(_[A-Za-z]{2})?$/', $normalized );
}

/**
 * Locale display name localized to current WP admin locale.
 */
function gitmdbridge_locale_display_name( $locale ) {
	$normalized = str_replace( '-', '_', $locale );
	$admin_loc  = str_replace( '-', '_', determine_locale() );

	if ( class_exists( 'Locale' ) ) {
		$display = Locale::getDisplayName( $normalized, $admin_loc );
		if ( is_string( $display ) && '' !== trim( $display ) ) {
			return sanitize_text_field( $display );
		}
	}

	if ( 'pt_BR' === $normalized ) {
		return 'Portuguese (Brazil)';
	}

	return sanitize_text_field( str_replace( '_', '-', $normalized ) );
}

/**
 * Verify if OAuth constants exist.
 */
function gitmdbridge_has_github_client_config() {
	return defined( 'GITMDBRIDGE_GITHUB_CLIENT_ID' )
		&& defined( 'GITMDBRIDGE_GITHUB_CLIENT_SECRET' )
		&& '' !== GITMDBRIDGE_GITHUB_CLIENT_ID
		&& '' !== GITMDBRIDGE_GITHUB_CLIENT_SECRET;
}

/**
 * Known multilingual plugins that should take precedence.
 */
function gitmdbridge_is_external_translation_active() {
	return function_exists( 'pll_current_language' )
		|| defined( 'POLYLANG_VERSION' )
		|| function_exists( 'icl_object_id' )
		|| class_exists( 'SitePress' )
		|| function_exists( 'trp_translate' )
		|| defined( 'TRP_PLUGIN_VERSION' )
		|| class_exists( 'WeglotWP' );
}

/**
 * Built-in language fallback only runs when no known translation plugin is active.
 */
function gitmdbridge_is_builtin_translation_enabled() {
	return ! gitmdbridge_is_external_translation_active();
}

/**
 * Supported fallback languages.
 */
function gitmdbridge_supported_languages() {
	$languages = array();

	global $wpdb;
	$rows = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''",
			'_gitmdbridge_lang'
		)
	);

	if ( is_array( $rows ) ) {
		foreach ( $rows as $lang ) {
			$normalized = gitmdbridge_normalize_language( $lang );
			if ( '' === $normalized ) {
				continue;
			}

			$default_lang = gitmdbridge_default_language();
			if ( preg_match( '/^[a-z]{2,3}$/', $normalized ) ) {
				$default_bits = explode( '-', $default_lang, 2 );
				if ( isset( $default_bits[0] ) && $default_bits[0] === $normalized ) {
					$normalized = $default_lang;
				}
			}

			$languages[ $normalized ] = gitmdbridge_language_display_label( $normalized );
		}
	}

	if ( empty( $languages ) ) {
		$default_lang = gitmdbridge_default_language();
		$languages[ $default_lang ] = gitmdbridge_language_display_label( $default_lang );
	}

	ksort( $languages );

	return $languages;
}

/**
 * Default language from current WordPress locale.
 */
function gitmdbridge_default_language() {
	$locale = strtolower( str_replace( '_', '-', get_locale() ) );
	$lang   = gitmdbridge_normalize_language( $locale );

	return '' !== $lang ? $lang : 'en';
}

/**
 * Format language key for UI labels.
 */
function gitmdbridge_format_language_label( $lang ) {
	$lang = gitmdbridge_normalize_language( $lang );
	if ( '' === $lang ) {
		return 'EN';
	}

	$parts = explode( '-', $lang, 2 );
	if ( count( $parts ) === 2 ) {
		return strtoupper( $parts[0] ) . '-' . strtoupper( $parts[1] );
	}

	return strtoupper( $parts[0] );
}

/**
 * Human-friendly language label from locale metadata.
 */
function gitmdbridge_language_display_label( $lang ) {
	$wp_locale   = gitmdbridge_language_to_wp_locale( $lang );
	$admin_locale = str_replace( '-', '_', determine_locale() );

	if ( class_exists( 'Locale' ) ) {
		$display = Locale::getDisplayName( $wp_locale, $admin_locale );
		if ( is_string( $display ) && '' !== trim( $display ) ) {
			return sanitize_text_field( $display );
		}
	}

	return gitmdbridge_format_language_label( str_replace( '_', '-', $wp_locale ) );
}

/**
 * Normalize language key.
 */
function gitmdbridge_normalize_language( $lang ) {
	$lang = strtolower( str_replace( '_', '-', sanitize_text_field( (string) $lang ) ) );
	if ( '' === $lang ) {
		return '';
	}

	if ( preg_match( '/^[a-z]{2,3}(?:-[a-z]{2})?$/', $lang ) ) {
		$parts = explode( '-', $lang, 2 );
		if ( isset( $parts[1] ) ) {
			return $parts[0] . '-' . $parts[1];
		}
		return $parts[0];
	}

	return '';
}

/**
 * Determine currently selected language.
 */
function gitmdbridge_get_current_language() {
	$languages = gitmdbridge_supported_languages();
	if ( count( $languages ) <= 1 ) {
		$only = array_keys( $languages );
		if ( ! empty( $only[0] ) ) {
			return gitmdbridge_normalize_language( $only[0] );
		}
	}

	$lang = '';

	if ( isset( $_GET['lang'] ) ) {
		$lang = gitmdbridge_normalize_language( wp_unslash( $_GET['lang'] ) );
	} elseif ( isset( $_GET['gitmd_lang'] ) ) {
		$lang = gitmdbridge_normalize_language( wp_unslash( $_GET['gitmd_lang'] ) );
	}

	if ( '' === $lang && isset( $_COOKIE['gitmdbridge_lang'] ) ) {
		$lang = gitmdbridge_normalize_language( wp_unslash( $_COOKIE['gitmdbridge_lang'] ) );
	}

	if ( '' === $lang && is_user_logged_in() ) {
		$pref = get_user_meta( get_current_user_id(), '_gitmdbridge_lang_pref', true );
		if ( is_string( $pref ) && '' !== $pref ) {
			$lang = gitmdbridge_normalize_language( $pref );
		}
	}

	if ( '' === $lang ) {
		$lang = gitmdbridge_default_language();
	}

	$lang = gitmdbridge_normalize_language( $lang );
	return '' !== $lang ? $lang : gitmdbridge_default_language();
}

/**
 * Persist selected language through query string.
 */
function gitmdbridge_handle_language_switch() {
	if ( ! gitmdbridge_is_builtin_translation_enabled() ) {
		return;
	}

	$incoming = '';
	if ( isset( $_GET['lang'] ) ) {
		$incoming = wp_unslash( $_GET['lang'] );
	} elseif ( isset( $_GET['gitmd_lang'] ) ) {
		$incoming = wp_unslash( $_GET['gitmd_lang'] );
	}

	if ( '' === $incoming ) {
		return;
	}

	$lang = gitmdbridge_normalize_language( $incoming );
	setcookie( 'gitmdbridge_lang', $lang, time() + ( 30 * DAY_IN_SECONDS ), COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );

	if ( is_user_logged_in() ) {
		update_user_meta( get_current_user_id(), '_gitmdbridge_lang_pref', $lang );
	}
}

/**
 * Admin bar language switcher (admin + frontend).
 */
function gitmdbridge_add_language_switcher_to_admin_bar( $wp_admin_bar ) {
	if ( ! gitmdbridge_is_builtin_translation_enabled() || ! is_object( $wp_admin_bar ) ) {
		return;
	}

	$languages = gitmdbridge_supported_languages();
	if ( count( $languages ) <= 1 ) {
		return;
	}

	$current   = gitmdbridge_get_current_language();
	$current_label = isset( $languages[ $current ] ) ? $languages[ $current ] : strtoupper( $current );

	$wp_admin_bar->add_node(
		array(
			'id'    => 'gitmdbridge-lang',
			'title' => 'Language: ' . esc_html( $current_label ),
		)
	);

	foreach ( $languages as $lang => $label ) {
		$link = add_query_arg( 'lang', rawurlencode( $lang ) );
		$wp_admin_bar->add_node(
			array(
				'parent' => 'gitmdbridge-lang',
				'id'     => 'gitmdbridge-lang-' . $lang,
				'title'  => esc_html( $label ),
				'href'   => esc_url( $link ),
			)
		);
	}
}

/**
 * Dropdown filter in Posts/Media list screens.
 */
function gitmdbridge_render_admin_language_filter( $post_type ) {
	if ( ! gitmdbridge_is_builtin_translation_enabled() ) {
		return;
	}

	if ( ! in_array( $post_type, array( 'post', 'attachment' ), true ) ) {
		return;
	}

	$languages = gitmdbridge_supported_languages();
	if ( count( $languages ) <= 1 ) {
		return;
	}

	$current   = gitmdbridge_get_current_language();

	echo '<label for="gitmdbridge-lang-filter" class="screen-reader-text">Language</label>';
	echo '<select id="gitmdbridge-lang-filter" name="lang">';
	foreach ( $languages as $lang => $label ) {
		echo '<option value="' . esc_attr( $lang ) . '"' . selected( $current, $lang, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
}

/**
 * Apply language filter to admin/frontend post and media queries.
 */
function gitmdbridge_filter_query_by_language( $query ) {
	if ( ! gitmdbridge_is_builtin_translation_enabled() || ! $query instanceof WP_Query || ! $query->is_main_query() ) {
		return;
	}

	$languages = gitmdbridge_supported_languages();
	if ( count( $languages ) <= 1 ) {
		return;
	}

	$post_type = $query->get( 'post_type' );
	if ( is_admin() ) {
		if ( '' === $post_type || null === $post_type ) {
			$post_type = isset( $_GET['post_type'] ) ? sanitize_text_field( wp_unslash( $_GET['post_type'] ) ) : 'post';
		}
	} else {
		if ( '' === $post_type || null === $post_type ) {
			$post_type = 'post';
		}
	}

	if ( is_array( $post_type ) ) {
		$allowed = array_intersect( $post_type, array( 'post', 'attachment' ) );
		if ( empty( $allowed ) ) {
			return;
		}
	} elseif ( ! in_array( $post_type, array( 'post', 'attachment' ), true ) ) {
		return;
	}

	$lang = gitmdbridge_get_current_language();
	$default_lang = gitmdbridge_default_language();
	$meta = $query->get( 'meta_query' );
	if ( ! is_array( $meta ) ) {
		$meta = array();
	}

	if ( $default_lang === $lang ) {
		$default_bits  = explode( '-', $default_lang, 2 );
		$default_short = isset( $default_bits[0] ) ? $default_bits[0] : $default_lang;

		$meta[] = array(
			'relation' => 'OR',
			array(
				'key'   => '_gitmdbridge_lang',
				'value' => $default_lang,
				'compare' => '=',
			),
			array(
				'key'   => '_gitmdbridge_lang',
				'value' => $default_short,
				'compare' => '=',
			),
			array(
				'key'     => '_gitmdbridge_lang',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'   => '_gitmdbridge_lang',
				'value' => '',
				'compare' => '=',
			),
		);
	} else {
		$meta[] = array(
			'key'   => '_gitmdbridge_lang',
			'value' => $lang,
			'compare' => '=',
		);
	}

	$query->set( 'meta_query', $meta );
}

/**
 * Frontend visitor switcher for EN/PT-BR.
 */
function gitmdbridge_render_frontend_language_switcher() {
	if ( is_admin() || ! gitmdbridge_is_builtin_translation_enabled() ) {
		return;
	}

	$languages = gitmdbridge_supported_languages();
	if ( count( $languages ) <= 1 ) {
		return;
	}

	$current   = gitmdbridge_get_current_language();

	echo '<div style="position:fixed;right:12px;bottom:12px;z-index:9999;padding:8px 10px;background:#111;color:#fff;border-radius:8px;font:12px/1.2 sans-serif;">';
	echo '<span style="margin-right:8px;opacity:0.85;">Language:</span>';
	foreach ( $languages as $lang => $label ) {
		$link = add_query_arg( 'lang', rawurlencode( $lang ) );
		$style = $current === $lang ? 'font-weight:700;text-decoration:underline;' : 'opacity:0.85;';
		echo '<a href="' . esc_url( $link ) . '" style="color:#fff;margin-right:8px;' . esc_attr( $style ) . '">' . esc_html( $label ) . '</a>';
	}
	echo '</div>';
}

/**
 * Infer language from repository path.
 */
function gitmdbridge_language_from_path( $path, $default_language = '' ) {
	$normalized = strtolower( str_replace( '\\', '/', (string) $path ) );

	if ( false !== strpos( $normalized, '/pt-br/' ) || false !== strpos( $normalized, '/pt_br/' ) ) {
		return 'pt-br';
	}

	if ( false !== strpos( $normalized, '/es/' ) || false !== strpos( $normalized, '/es-es/' ) ) {
		return 'es';
	}

	if ( preg_match( '#(^|/)i18n/([a-z]{2}(?:[-_][a-z]{2})?)/#', $normalized, $matches ) ) {
		return gitmdbridge_normalize_language( $matches[2] );
	}

	$fallback = '' !== $default_language ? gitmdbridge_normalize_language( $default_language ) : '';
	if ( '' === $fallback ) {
		$fallback = gitmdbridge_default_language();
	}

	return $fallback;
}

/**
 * Import minimal post listing from selected content path.
 */
function gitmdbridge_ajax_import_minimal_posts() {
	gitmdbridge_require_admin_ajax();

	$provider     = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : 'github';
	$repository   = isset( $_POST['repository'] ) ? sanitize_text_field( wp_unslash( $_POST['repository'] ) ) : '';
	$branch       = isset( $_POST['branch'] ) ? sanitize_text_field( wp_unslash( $_POST['branch'] ) ) : '';
	$content_path = isset( $_POST['contentPath'] ) ? sanitize_text_field( wp_unslash( $_POST['contentPath'] ) ) : '';
	$custom_api_base = isset( $_POST['customApiBase'] ) ? esc_url_raw( wp_unslash( $_POST['customApiBase'] ) ) : '';

	if ( '' === $repository || '' === $branch || '' === $content_path ) {
		wp_send_json_error( array( 'message' => 'Repository, branch and content path are required.' ), 400 );
	}

	$tree = gitmdbridge_fetch_repository_tree( $provider, $repository, $branch, $custom_api_base );
	if ( is_wp_error( $tree ) ) {
		wp_send_json_error( array( 'message' => $tree->get_error_message() ), 400 );
	}

	$state = get_option( 'gitmdbridge_connection_state', array() );
	$import_paths = array( $content_path );
	if ( isset( $state['selected_languages'] ) && is_array( $state['selected_languages'] ) ) {
		foreach ( $state['selected_languages'] as $lang_path ) {
			$lang_path = sanitize_text_field( $lang_path );
			if ( '' !== $lang_path ) {
				$import_paths[] = $lang_path;
			}
		}
	}
	$import_paths = array_values( array_unique( $import_paths ) );

	$entries = array();
	foreach ( $import_paths as $path ) {
		$path_entries = gitmdbridge_collect_post_entries( $tree, $path );
		if ( empty( $path_entries ) ) {
			continue;
		}
		$entries = array_merge( $entries, $path_entries );
	}

	if ( ! empty( $entries ) ) {
		$by_path = array();
		foreach ( $entries as $entry ) {
			if ( empty( $entry['postPath'] ) ) {
				continue;
			}
			$by_path[ $entry['postPath'] ] = $entry;
		}
		$entries = array_values( $by_path );
	}
	if ( empty( $entries ) ) {
		wp_send_json_success(
			array(
				'created' => 0,
				'updated' => 0,
				'failed'  => 0,
				'message' => 'No post.md files found in selected content/language paths.',
			)
		);
	}

	$created = 0;
	$updated = 0;
	$failed  = 0;
	$default_content_language = isset( $state['default_content_language'] ) ? gitmdbridge_normalize_language( $state['default_content_language'] ) : '';
	if ( '' === $default_content_language ) {
		$default_content_language = gitmdbridge_default_language();
	}

	foreach ( $entries as $index => $entry ) {
		$markdown = gitmdbridge_fetch_markdown_file( $provider, $repository, $branch, $entry['postPath'], $custom_api_base );
		if ( is_wp_error( $markdown ) ) {
			$entries[ $index ]['prefetch_error'] = true;
			continue;
		}

		$meta = gitmdbridge_parse_frontmatter_minimal( $markdown );
		$entries[ $index ]['prefetched_markdown'] = $markdown;
		$entries[ $index ]['prefetched_meta'] = $meta;
		$entries[ $index ]['sort_timestamp'] = gitmdbridge_post_timestamp_from_meta( $meta, $markdown );
	}

	usort(
		$entries,
		static function ( $a, $b ) {
			$ta = isset( $a['sort_timestamp'] ) ? (int) $a['sort_timestamp'] : PHP_INT_MAX;
			$tb = isset( $b['sort_timestamp'] ) ? (int) $b['sort_timestamp'] : PHP_INT_MAX;

			if ( $ta === $tb ) {
				$sa = isset( $a['slug'] ) ? (string) $a['slug'] : '';
				$sb = isset( $b['slug'] ) ? (string) $b['slug'] : '';
				return strcmp( $sa, $sb );
			}

			return $ta <=> $tb;
		}
	);

	foreach ( $entries as $entry ) {
		if ( ! empty( $entry['prefetch_error'] ) ) {
			$failed++;
			continue;
		}

		$post_id = gitmdbridge_upsert_minimal_post_from_entry( $provider, $repository, $branch, $entry, $custom_api_base, $default_content_language );
		if ( is_wp_error( $post_id ) ) {
			$failed++;
			continue;
		}

		if ( ! empty( $entry['was_update'] ) ) {
			$updated++;
		} else {
			$created++;
		}
	}

	wp_send_json_success(
		array(
			'created' => $created,
			'updated' => $updated,
			'failed'  => $failed,
			'message' => sprintf( 'Import finished. Created: %d, Updated: %d, Failed: %d.', $created, $updated, $failed ),
		)
	);
}

/**
 * Build a stable source key for an imported markdown entry.
 */
function gitmdbridge_build_source_key( $provider, $repository, $branch, $path ) {
	$base = strtolower( trim( $provider ) ) . '|' . strtolower( trim( $repository ) ) . '|' . trim( $branch ) . '|' . trim( $path );
	return sha1( $base );
}

/**
 * Resolve post timestamp from frontmatter metadata.
 */
function gitmdbridge_post_timestamp_from_meta( $meta, $markdown = '' ) {
	$timestamp_raw = '';
	if ( ! empty( $meta['timestamp'] ) ) {
		$timestamp_raw = (string) $meta['timestamp'];
	} elseif ( '' !== $markdown && preg_match( '/^\s*timestamp\s*:\s*["\']?([0-9]{10,17})["\']?\s*$/mi', $markdown, $matches ) ) {
		$timestamp_raw = (string) $matches[1];
	}

	if ( '' !== $timestamp_raw ) {
		$raw = preg_replace( '/\D+/', '', $timestamp_raw );
		if ( 14 === strlen( $raw ) ) {
			$dt = DateTimeImmutable::createFromFormat( 'YmdHis', $raw, new DateTimeZone( 'UTC' ) );
			if ( $dt instanceof DateTimeImmutable ) {
				return (int) $dt->getTimestamp();
			}
		}

		if ( ctype_digit( $raw ) && strlen( $raw ) >= 10 && strlen( $raw ) <= 13 ) {
			$epoch = (int) $raw;
			if ( strlen( $raw ) > 10 ) {
				$epoch = (int) floor( $epoch / 1000 );
			}
			if ( $epoch > 0 ) {
				return $epoch;
			}
		}
	}

	$date_raw = '';
	if ( ! empty( $meta['pubDate'] ) ) {
		$date_raw = $meta['pubDate'];
	} elseif ( ! empty( $meta['pubdate'] ) ) {
		$date_raw = $meta['pubdate'];
	} elseif ( ! empty( $meta['date'] ) ) {
		$date_raw = $meta['date'];
	} elseif ( '' !== $markdown && preg_match( '/^\s*(pubDate|pubdate|date)\s*:\s*["\']?([^"\'\r\n]+)["\']?\s*$/mi', $markdown, $matches ) ) {
		$date_raw = trim( (string) $matches[2] );
	}

	if ( '' === $date_raw ) {
		return false;
	}

	$timestamp = strtotime( $date_raw );
	return false !== $timestamp ? (int) $timestamp : false;
}

/**
 * Resolve post_date_gmt from frontmatter, preferring pubDate.
 */
function gitmdbridge_post_date_gmt_from_meta( $meta, $markdown = '' ) {
	$date_raw = '';
	if ( ! empty( $meta['pubDate'] ) ) {
		$date_raw = $meta['pubDate'];
	} elseif ( ! empty( $meta['pubdate'] ) ) {
		$date_raw = $meta['pubdate'];
	} elseif ( ! empty( $meta['date'] ) ) {
		$date_raw = $meta['date'];
	} elseif ( '' !== $markdown && preg_match( '/^\s*(pubDate|pubdate|date)\s*:\s*["\']?([^"\'\r\n]+)["\']?\s*$/mi', $markdown, $matches ) ) {
		$date_raw = trim( (string) $matches[2] );
	}

	if ( '' !== $date_raw ) {
		$timestamp = strtotime( $date_raw );
		if ( false !== $timestamp ) {
			return gmdate( 'Y-m-d H:i:s', $timestamp );
		}
	}

	$fallback_ts = gitmdbridge_post_timestamp_from_meta( $meta, $markdown );
	if ( false !== $fallback_ts ) {
		return gmdate( 'Y-m-d H:i:s', $fallback_ts );
	}

	return current_time( 'mysql', true );
}

/**
 * Fetch full repository tree for a branch.
 */
function gitmdbridge_fetch_repository_tree( $provider, $repository, $branch, $custom_api_base = '' ) {
	$provider = gitmdbridge_normalize_provider( $provider );
	$parts = gitmdbridge_parse_repository_full_name( $repository );
	if ( is_wp_error( $parts ) ) {
		return $parts;
	}

	if ( 'gitlab' === $provider ) {
		$project  = rawurlencode( $parts['owner'] . '/' . $parts['repo'] );
		$path     = '/projects/' . $project . '/repository/tree?ref=' . rawurlencode( $branch ) . '&recursive=true&per_page=100';
		$response = gitmdbridge_provider_request( $provider, $path, array(), false, $custom_api_base );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$tree = array();
		foreach ( $response as $item ) {
			if ( empty( $item['path'] ) || empty( $item['type'] ) ) {
				continue;
			}
			$type = 'tree' === $item['type'] ? 'tree' : 'blob';
			$tree[] = array(
				'path' => sanitize_text_field( $item['path'] ),
				'type' => $type,
			);
		}
		return $tree;
	}

	if ( 'bitbucket' === $provider ) {
		$path     = sprintf( '/repositories/%s/%s/src/%s/?pagelen=100&max_depth=999', rawurlencode( $parts['owner'] ), rawurlencode( $parts['repo'] ), rawurlencode( $branch ) );
		$response = gitmdbridge_provider_request( $provider, $path, array(), false, $custom_api_base );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$values = isset( $response['values'] ) && is_array( $response['values'] ) ? $response['values'] : array();
		$tree   = array();
		foreach ( $values as $item ) {
			if ( empty( $item['path'] ) || empty( $item['type'] ) ) {
				continue;
			}
			$type = 'commit_directory' === $item['type'] ? 'tree' : 'blob';
			$tree[] = array(
				'path' => sanitize_text_field( $item['path'] ),
				'type' => $type,
			);
		}
		return $tree;
	}

	$path = sprintf(
		'/repos/%s/%s/git/trees/%s?recursive=1',
		rawurlencode( $parts['owner'] ),
		rawurlencode( $parts['repo'] ),
		rawurlencode( $branch )
	);

	$response = gitmdbridge_provider_request( $provider, $path, array(), false, $custom_api_base );
	if ( is_wp_error( $response ) ) {
		return $response;
	}

	return isset( $response['tree'] ) && is_array( $response['tree'] ) ? $response['tree'] : array();
}

/**
 * Build post entries from post.md files under content path.
 */
function gitmdbridge_collect_post_entries( $tree, $content_path ) {
	$entries = array();
	$prefix  = trailingslashit( $content_path );

	foreach ( $tree as $item ) {
		if ( empty( $item['path'] ) || empty( $item['type'] ) || 'blob' !== $item['type'] ) {
			continue;
		}

		$path = $item['path'];
		if ( 0 !== strpos( $path, $prefix ) ) {
			continue;
		}

		if ( ! preg_match( '#^' . preg_quote( $prefix, '#' ) . '([^/]+)/post\.md$#', $path, $matches ) ) {
			continue;
		}

		$slug = sanitize_title( $matches[1] );
		if ( '' === $slug ) {
			continue;
		}

		$entries[ $slug ] = array(
			'slug'          => $slug,
			'postPath'      => $path,
			'thumbnailPath' => '',
			'was_update'    => false,
		);
	}

	if ( empty( $entries ) ) {
		return array();
	}

	foreach ( $tree as $item ) {
		if ( empty( $item['path'] ) || empty( $item['type'] ) || 'blob' !== $item['type'] ) {
			continue;
		}

		$path = $item['path'];
		if ( 0 !== strpos( $path, $prefix ) ) {
			continue;
		}

		if ( ! preg_match( '#^' . preg_quote( $prefix, '#' ) . '([^/]+)/thumbnail\.(jpg|jpeg|png)$#i', $path, $matches ) ) {
			continue;
		}

		$slug = sanitize_title( $matches[1] );
		if ( isset( $entries[ $slug ] ) ) {
			$entries[ $slug ]['thumbnailPath'] = $path;
		}
	}

	return array_values( $entries );
}

/**
 * Create or update minimal WP post from repository entry.
 */
function gitmdbridge_upsert_minimal_post_from_entry( $provider, $repository, $branch, &$entry, $custom_api_base = '', $default_content_language = '' ) {
	$markdown = isset( $entry['prefetched_markdown'] ) ? $entry['prefetched_markdown'] : gitmdbridge_fetch_markdown_file( $provider, $repository, $branch, $entry['postPath'], $custom_api_base );
	if ( is_wp_error( $markdown ) ) {
		return $markdown;
	}

	$source_key = gitmdbridge_build_source_key( $provider, $repository, $branch, $entry['postPath'] );

	$meta = isset( $entry['prefetched_meta'] ) && is_array( $entry['prefetched_meta'] ) ? $entry['prefetched_meta'] : gitmdbridge_parse_frontmatter_minimal( $markdown );
	$title = ! empty( $meta['title'] ) ? $meta['title'] : ucwords( str_replace( '-', ' ', $entry['slug'] ) );
	$lang  = gitmdbridge_language_from_path( $entry['postPath'], $default_content_language );
	if ( ! empty( $meta['lang'] ) ) {
		$lang = gitmdbridge_normalize_language( $meta['lang'] );
	}

	$translation_group = '';
	if ( ! empty( $meta['sourceid'] ) ) {
		$translation_group = sanitize_text_field( strtolower( $provider ) . '|' . strtolower( $repository ) . '|src:' . $meta['sourceid'] );
	} elseif ( ! empty( $meta['timestamp'] ) ) {
		$translation_group = sanitize_text_field( strtolower( $provider ) . '|' . strtolower( $repository ) . '|ts:' . $meta['timestamp'] );
	}
	$date_local = current_time( 'mysql' );
	$date_gmt   = gitmdbridge_post_date_gmt_from_meta( $meta, $markdown );
	$date_local = get_date_from_gmt( $date_gmt, 'Y-m-d H:i:s' );

	$existing = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'   => '_gitmdbridge_source_key',
					'value' => $source_key,
				),
			),
		)
	);

	if ( empty( $existing ) ) {
		$existing = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'any',
			'name'           => $entry['slug'],
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
		);
	}

	$postarr = array(
		'post_title'   => $title,
		'post_name'    => $entry['slug'],
		'post_status'  => 'publish',
		'post_type'    => 'post',
		'post_content' => '',
		'post_date'    => $date_local,
		'post_date_gmt'=> $date_gmt,
	);

	if ( ! empty( $existing ) ) {
		$postarr['ID'] = (int) $existing[0];
		$postarr['edit_date'] = true;
		$post_id       = wp_update_post( $postarr, true );
		$entry['was_update'] = true;
	} else {
		$post_id = wp_insert_post( $postarr, true );
	}

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	if ( ! empty( $entry['thumbnailPath'] ) ) {
		gitmdbridge_import_thumbnail_for_post( $provider, $repository, $branch, $entry['thumbnailPath'], (int) $post_id, $custom_api_base, $lang );
	}

	update_post_meta( (int) $post_id, '_gitmdbridge_source_key', $source_key );
	update_post_meta( (int) $post_id, '_gitmdbridge_source_provider', sanitize_key( $provider ) );
	update_post_meta( (int) $post_id, '_gitmdbridge_source_repository', sanitize_text_field( $repository ) );
	update_post_meta( (int) $post_id, '_gitmdbridge_source_branch', sanitize_text_field( $branch ) );
	update_post_meta( (int) $post_id, '_gitmdbridge_source_path', sanitize_text_field( $entry['postPath'] ) );
	update_post_meta( (int) $post_id, '_gitmdbridge_lang', $lang );
	if ( '' !== $translation_group ) {
		update_post_meta( (int) $post_id, '_gitmdbridge_translation_group', $translation_group );
	}

	return (int) $post_id;
}

/**
 * Show source repository near title in Posts list.
 */
function gitmdbridge_display_post_states( $post_states, $post ) {
	if ( ! is_admin() || ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
		return $post_states;
	}

	$repository = get_post_meta( $post->ID, '_gitmdbridge_source_repository', true );
	if ( '' === $repository ) {
		return $post_states;
	}

	$provider = get_post_meta( $post->ID, '_gitmdbridge_source_provider', true );
	if ( '' === $provider ) {
		$provider = 'github';
	}

	$provider_label = 'GitHub';
	if ( 'gitlab' === strtolower( $provider ) ) {
		$provider_label = 'GitLab';
	} elseif ( 'bitbucket' === strtolower( $provider ) ) {
		$provider_label = 'Bitbucket';
	} elseif ( 'custom' === strtolower( $provider ) ) {
		$provider_label = 'Custom';
	}

	$post_states['gitmdbridge_source'] = sprintf( '%s: %s', $provider_label, sanitize_text_field( $repository ) );

	return $post_states;
}

/**
 * Fetch markdown file content from GitHub contents API.
 */
function gitmdbridge_fetch_markdown_file( $provider, $repository, $branch, $path, $custom_api_base = '' ) {
	$provider = gitmdbridge_normalize_provider( $provider );
	$parts = gitmdbridge_parse_repository_full_name( $repository );
	if ( is_wp_error( $parts ) ) {
		return $parts;
	}

	if ( 'gitlab' === $provider ) {
		$project  = rawurlencode( $parts['owner'] . '/' . $parts['repo'] );
		$file     = rawurlencode( $path );
		$api_path = '/projects/' . $project . '/repository/files/' . $file . '?ref=' . rawurlencode( $branch );
		$response = gitmdbridge_provider_request( $provider, $api_path, array(), false, $custom_api_base );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['content'] ) ) {
			return new WP_Error( 'gitmdbridge_content_empty', 'File content is empty.' );
		}

		$decoded = base64_decode( str_replace( array( "\n", "\r" ), '', $response['content'] ), true );
		if ( false === $decoded ) {
			return new WP_Error( 'gitmdbridge_content_decode', 'Could not decode file content.' );
		}

		return $decoded;
	}

	if ( 'bitbucket' === $provider ) {
		$api_path = sprintf(
			'/repositories/%s/%s/src/%s/%s',
			rawurlencode( $parts['owner'] ),
			rawurlencode( $parts['repo'] ),
			rawurlencode( $branch ),
			str_replace( '%2F', '/', rawurlencode( $path ) )
		);
		$raw = wp_remote_get(
			'https://api.bitbucket.org/2.0' . $api_path,
			array(
				'timeout' => 20,
				'headers' => array(
					'User-Agent' => 'GitMDBridge/' . GITMDBRIDGE_VERSION,
				),
			)
		);
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}

		$status = wp_remote_retrieve_response_code( $raw );
		if ( $status < 200 || $status > 299 ) {
			return new WP_Error( 'gitmdbridge_content_fetch', 'Could not fetch file from Bitbucket.' );
		}

		return wp_remote_retrieve_body( $raw );
	}

	$api_path = sprintf(
		'/repos/%s/%s/contents/%s?ref=%s',
		rawurlencode( $parts['owner'] ),
		rawurlencode( $parts['repo'] ),
		str_replace( '%2F', '/', rawurlencode( $path ) ),
		rawurlencode( $branch )
	);

	$response = gitmdbridge_provider_request( $provider, $api_path, array(), false, $custom_api_base );
	if ( is_wp_error( $response ) ) {
		return $response;
	}

	if ( empty( $response['content'] ) ) {
		return new WP_Error( 'gitmdbridge_content_empty', 'File content is empty.' );
	}

	$decoded = base64_decode( str_replace( array( "\n", "\r" ), '', $response['content'] ), true );
	if ( false === $decoded ) {
		return new WP_Error( 'gitmdbridge_content_decode', 'Could not decode markdown content.' );
	}

	return $decoded;
}

/**
 * Parse simple frontmatter key values.
 */
function gitmdbridge_parse_frontmatter_minimal( $markdown ) {
	$meta = array();
	if ( ! preg_match( '/^\xEF\xBB\xBF?---\s*\R(.*?)\R---(?:\s*\R|$)/s', $markdown, $matches ) ) {
		return $meta;
	}

	$lines = preg_split( '/\r\n|\r|\n/', $matches[1] );
	foreach ( $lines as $line ) {
		if ( false === strpos( $line, ':' ) ) {
			continue;
		}
		list( $key, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );
		$key = sanitize_key( $key );
		$value = trim( $value, "\"'" );
		if ( '' !== $key ) {
			$meta[ $key ] = sanitize_text_field( $value );
		}
	}

	return $meta;
}

/**
 * Import jpg/png thumbnail and set as featured image.
 */
function gitmdbridge_import_thumbnail_for_post( $provider, $repository, $branch, $thumb_path, $post_id, $custom_api_base = '', $lang = 'en' ) {
	$binary = gitmdbridge_fetch_markdown_file( $provider, $repository, $branch, $thumb_path, $custom_api_base );
	if ( is_wp_error( $binary ) ) {
		return;
	}

	$filename = basename( $thumb_path );
	$tmp      = wp_tempnam( $filename );
	if ( ! $tmp ) {
		return;
	}

	file_put_contents( $tmp, $binary );

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$file = array(
		'name'     => $filename,
		'tmp_name' => $tmp,
	);

	$attachment_id = media_handle_sideload( $file, $post_id );
	if ( is_wp_error( $attachment_id ) ) {
		@unlink( $tmp );
		return;
	}

	update_post_meta( (int) $attachment_id, '_gitmdbridge_lang', gitmdbridge_normalize_language( $lang ) );
	set_post_thumbnail( $post_id, (int) $attachment_id );
}
