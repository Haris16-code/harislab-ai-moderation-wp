<?php
/**
 * WordPress Admin Sidebar & Modern UI for HarisLab AI Moderation.
 */

if (!defined('ABSPATH')) {
	exit;
}

class HarisLab_Admin
{

	const MENU_SLUG = 'harislab-ai-moderation';

	public function __construct()
	{
		add_action('admin_menu', array($this, 'register_menu'));
		add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
		add_action('admin_post_harislab_save_api_key', array($this, 'handle_save_api_key'));
		add_action('admin_post_harislab_delete_api_key', array($this, 'handle_delete_api_key'));
		add_action('admin_post_harislab_save_settings', array($this, 'handle_save_settings'));
		add_action('admin_post_harislab_clear_logs', array($this, 'handle_clear_logs'));
		add_action('wp_ajax_harislab_test_connection', array($this, 'ajax_test_connection'));
		add_action('wp_ajax_harislab_count_unscanned', array($this, 'ajax_count_unscanned'));
		add_action('wp_ajax_harislab_scan_existing_batch', array($this, 'ajax_scan_existing_batch'));
		add_action('wp_ajax_harislab_dismiss_announcement', array($this, 'ajax_dismiss_announcement'));
	}

	/**
	 * Register top-level sidebar menu in WordPress Admin.
	 */
	public function register_menu()
	{
		$svg_icon = 'data:image/svg+xml;base64,' . base64_encode(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>'
		);

		add_menu_page(
			__('HarisLab AI Moderation', 'harislab-ai-moderation'),
			__('HarisLab AI', 'harislab-ai-moderation'),
			'manage_options',
			self::MENU_SLUG,
			array($this, 'render_page'),
			$svg_icon,
			26
		);
	}

	/**
	 * Enqueue admin CSS & JS on plugin pages and post/comment screens.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets($hook)
	{
		$allowed = array(
			'toplevel_page_' . self::MENU_SLUG,
			'post.php',
			'post-new.php',
			'edit.php',
			'edit-comments.php',
		);

		if (!in_array($hook, $allowed, true)) {
			return;
		}

		wp_enqueue_style(
			'harislab-geist-font',
			'https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&display=swap',
			array(),
			null
		);

		wp_enqueue_style(
			'harislab-mod-admin',
			HARISLAB_MOD_URL . 'assets/css/admin.css',
			array('harislab-geist-font'),
			HARISLAB_MOD_VERSION
		);

		wp_enqueue_script(
			'harislab-mod-admin',
			HARISLAB_MOD_URL . 'assets/js/admin.js',
			array('jquery'),
			HARISLAB_MOD_VERSION,
			true
		);

		wp_localize_script(
			'harislab-mod-admin',
			'harislabModAdmin',
			array(
				'ajaxUrl' => admin_url('admin-ajax.php'),
				'nonce' => wp_create_nonce('harislab_admin_ajax'),
				'i18n' => array(
					'testing' => __('Testing connection...', 'harislab-ai-moderation'),
					'connected' => __('Connected to HarisLab Connect!', 'harislab-ai-moderation'),
					'failed' => __('Connection failed:', 'harislab-ai-moderation'),
					'rescanning' => __('Scanning with HarisLab AI...', 'harislab-ai-moderation'),
					'rescanDone' => __('Scan complete. Reloading...', 'harislab-ai-moderation'),
					'rescanFailed' => __('Scan failed:', 'harislab-ai-moderation'),
				),
			)
		);
	}

	/**
	 * Return crisp inline SVG icon by name (no emojis).
	 *
	 * @param string $name Icon identifier.
	 * @return string Safe SVG markup.
	 */
	public static function icon($name)
	{
		switch ($name) {
			case 'shield-brand':
				return '<svg class="hl-icon hl-icon-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>';
			case 'safe':
				return '<svg class="hl-status-svg hl-status-green" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>';
			case 'warn':
				return '<svg class="hl-status-svg hl-status-amber" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>';
			case 'danger':
				return '<svg class="hl-status-svg hl-status-red" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg>';
			case 'lock':
				return '<svg class="hl-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';
			case 'key':
				return '<svg class="hl-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></svg>';
			case 'comment':
				return '<svg class="hl-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';
			case 'post':
				return '<svg class="hl-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/><line x1="16" x2="8" y1="13" y2="13"/><line x1="16" x2="8" y1="17" y2="17"/></svg>';
			case 'activity':
				return '<svg class="hl-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>';
			case 'external':
				return '<svg class="hl-icon hl-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" x2="21" y1="14" y2="3"/></svg>';
			case 'image':
				return '<svg class="hl-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>';
			case 'help':
				return '<svg class="hl-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>';
			default:
				return '';
		}
	}

	/**
	 * Handle saving & encrypting the HarisLab API key.
	 */
	public function handle_save_api_key()
	{
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Unauthorized', 'harislab-ai-moderation'));
		}
		check_admin_referer('harislab_save_api_key');

		$raw_key = isset($_POST['harislab_api_key']) ? trim(wp_unslash($_POST['harislab_api_key'])) : '';
		$tab = 'api';

		if ('' === $raw_key) {
			wp_safe_redirect(add_query_arg(array('page' => self::MENU_SLUG, 'tab' => $tab, 'hl_notice' => 'empty_key'), admin_url('admin.php')));
			exit;
		}

		if (HarisLab_Crypto::save_api_key($raw_key)) {
			delete_transient('harislab_mod_usage_cache');
			wp_safe_redirect(add_query_arg(array('page' => self::MENU_SLUG, 'tab' => $tab, 'hl_notice' => 'key_saved'), admin_url('admin.php')));
			exit;
		}

		wp_safe_redirect(add_query_arg(array('page' => self::MENU_SLUG, 'tab' => $tab, 'hl_notice' => 'key_error'), admin_url('admin.php')));
		exit;
	}

	/**
	 * Handle deleting the stored API key.
	 */
	public function handle_delete_api_key()
	{
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Unauthorized', 'harislab-ai-moderation'));
		}
		check_admin_referer('harislab_delete_api_key');
		HarisLab_Crypto::delete_api_key();
		delete_transient('harislab_mod_rate_limits');
		delete_transient('harislab_mod_usage_cache');

		wp_safe_redirect(add_query_arg(array('page' => self::MENU_SLUG, 'tab' => 'api', 'hl_notice' => 'key_deleted'), admin_url('admin.php')));
		exit;
	}

	/**
	 * Handle saving Comment Moderation or Post Moderation settings.
	 */
	public function handle_save_settings()
	{
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Unauthorized', 'harislab-ai-moderation'));
		}
		check_admin_referer('harislab_save_settings');

		$section = isset($_POST['hl_section']) ? sanitize_key($_POST['hl_section']) : 'comments';
		$settings = harislab_mod_get_settings();

		$cat_slugs = array_keys(HarisLab_API_Client::category_statuses());

		if ('comments' === $section) {
			$comment_allowed = array_merge($cat_slugs, array('pending', 'spam', 'trash', 'block'));
			$settings['comment_enabled'] = !empty($_POST['comment_enabled']) ? 1 : 0;
			$settings['comment_bypass_admin'] = !empty($_POST['comment_bypass_admin']) ? 1 : 0;
			$settings['comment_show_banner'] = !empty($_POST['comment_show_banner']) ? 1 : 0;
			$settings['comment_decision_mode'] = isset($_POST['comment_decision_mode']) && 'flagged' === $_POST['comment_decision_mode'] ? 'flagged' : 'category';
			$settings['comment_flagged_safe'] = $this->sanitize_choice($_POST['comment_flagged_safe'] ?? 'approve', array('approve', 'pending', 'default'), 'approve');
			$settings['comment_flagged_unsafe'] = $this->sanitize_choice($_POST['comment_flagged_unsafe'] ?? 'spam', array('pending', 'spam', 'trash', 'block'), 'spam');
			$settings['comment_cat_hate_harassment_enabled'] = !empty($_POST['comment_cat_hate_harassment_enabled']) ? 1 : 0;
			$settings['comment_cat_hate_harassment'] = $this->sanitize_choice($_POST['comment_cat_hate_harassment'] ?? 'hl_hate', $comment_allowed, 'hl_hate');
			$settings['comment_cat_nsfw_enabled'] = !empty($_POST['comment_cat_nsfw_enabled']) ? 1 : 0;
			$settings['comment_cat_nsfw'] = $this->sanitize_choice($_POST['comment_cat_nsfw'] ?? 'hl_nsfw', $comment_allowed, 'hl_nsfw');
			$settings['comment_cat_violence_gore_enabled'] = !empty($_POST['comment_cat_violence_gore_enabled']) ? 1 : 0;
			$settings['comment_cat_violence_gore'] = $this->sanitize_choice($_POST['comment_cat_violence_gore'] ?? 'hl_violence', $comment_allowed, 'hl_violence');
			$settings['comment_cat_weapons_drugs_enabled'] = !empty($_POST['comment_cat_weapons_drugs_enabled']) ? 1 : 0;
			$settings['comment_cat_weapons_drugs'] = $this->sanitize_choice($_POST['comment_cat_weapons_drugs'] ?? 'hl_weapons', $comment_allowed, 'hl_weapons');
			$settings['comment_cat_self_harm_enabled'] = !empty($_POST['comment_cat_self_harm_enabled']) ? 1 : 0;
			$settings['comment_cat_self_harm'] = $this->sanitize_choice($_POST['comment_cat_self_harm'] ?? 'hl_self_harm', $comment_allowed, 'hl_self_harm');
			$settings['comment_cat_threat_illegal_enabled'] = !empty($_POST['comment_cat_threat_illegal_enabled']) ? 1 : 0;
			$settings['comment_cat_threat_illegal'] = $this->sanitize_choice($_POST['comment_cat_threat_illegal'] ?? 'hl_threat', $comment_allowed, 'hl_threat');
		} elseif ('posts' === $section) {
			$post_allowed = array_merge($cat_slugs, array('pending', 'draft', 'trash', 'block'));
			$settings['post_enabled'] = !empty($_POST['post_enabled']) ? 1 : 0;
			$settings['post_bypass_admin'] = !empty($_POST['post_bypass_admin']) ? 1 : 0;
			$settings['post_show_banner'] = !empty($_POST['post_show_banner']) ? 1 : 0;
			$settings['post_hold_pending'] = !empty($_POST['post_hold_pending']) ? 1 : 0;
			$settings['post_scan_images'] = !empty($_POST['post_scan_images']) ? 1 : 0;
			$settings['post_scan_on_media_upload'] = !empty($_POST['post_scan_on_media_upload']) ? 1 : 0;

			$raw_types = isset($_POST['post_types']) && is_array($_POST['post_types']) ? array_map('sanitize_key', $_POST['post_types']) : array('post');
			$settings['post_types'] = !empty($raw_types) ? $raw_types : array('post');

			$settings['post_decision_mode'] = isset($_POST['post_decision_mode']) && 'flagged' === $_POST['post_decision_mode'] ? 'flagged' : 'category';
			$settings['post_flagged_safe'] = $this->sanitize_choice($_POST['post_flagged_safe'] ?? 'publish', array('publish', 'pending', 'draft', 'default'), 'publish');
			$settings['post_flagged_unsafe'] = $this->sanitize_choice($_POST['post_flagged_unsafe'] ?? 'pending', array('pending', 'draft', 'trash', 'block'), 'pending');
			$settings['post_cat_hate_harassment_enabled'] = !empty($_POST['post_cat_hate_harassment_enabled']) ? 1 : 0;
			$settings['post_cat_hate_harassment'] = $this->sanitize_choice($_POST['post_cat_hate_harassment'] ?? 'hl_hate', $post_allowed, 'hl_hate');
			$settings['post_cat_nsfw_enabled'] = !empty($_POST['post_cat_nsfw_enabled']) ? 1 : 0;
			$settings['post_cat_nsfw'] = $this->sanitize_choice($_POST['post_cat_nsfw'] ?? 'hl_nsfw', $post_allowed, 'hl_nsfw');
			$settings['post_cat_violence_gore_enabled'] = !empty($_POST['post_cat_violence_gore_enabled']) ? 1 : 0;
			$settings['post_cat_violence_gore'] = $this->sanitize_choice($_POST['post_cat_violence_gore'] ?? 'hl_violence', $post_allowed, 'hl_violence');
			$settings['post_cat_weapons_drugs_enabled'] = !empty($_POST['post_cat_weapons_drugs_enabled']) ? 1 : 0;
			$settings['post_cat_weapons_drugs'] = $this->sanitize_choice($_POST['post_cat_weapons_drugs'] ?? 'hl_weapons', $post_allowed, 'hl_weapons');
			$settings['post_cat_self_harm_enabled'] = !empty($_POST['post_cat_self_harm_enabled']) ? 1 : 0;
			$settings['post_cat_self_harm'] = $this->sanitize_choice($_POST['post_cat_self_harm'] ?? 'hl_self_harm', $post_allowed, 'hl_self_harm');
			$settings['post_cat_threat_illegal_enabled'] = !empty($_POST['post_cat_threat_illegal_enabled']) ? 1 : 0;
			$settings['post_cat_threat_illegal'] = $this->sanitize_choice($_POST['post_cat_threat_illegal'] ?? 'hl_threat', $post_allowed, 'hl_threat');
		}

		update_option('harislab_mod_settings', $settings);

		wp_safe_redirect(add_query_arg(array('page' => self::MENU_SLUG, 'tab' => $section, 'hl_notice' => 'settings_saved'), admin_url('admin.php')));
		exit;
	}

	/**
	 * Handle clearing moderation logs.
	 */
	public function handle_clear_logs()
	{
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Unauthorized', 'harislab-ai-moderation'));
		}
		check_admin_referer('harislab_clear_logs');
		HarisLab_Logger::clear();

		wp_safe_redirect(add_query_arg(array('page' => self::MENU_SLUG, 'tab' => 'logs', 'hl_notice' => 'logs_cleared'), admin_url('admin.php')));
		exit;
	}

	/**
	 * AJAX handler for testing the HarisLab API connection.
	 */
	public function ajax_test_connection()
	{
		check_ajax_referer('harislab_admin_ajax', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'harislab-ai-moderation')));
		}

		$override_key = isset($_POST['api_key']) ? trim(wp_unslash($_POST['api_key'])) : '';
		$client = new HarisLab_API_Client();
		$res = $client->test_connection($override_key);

		if (is_wp_error($res)) {
			wp_send_json_error(array('message' => $res->get_error_message()));
		}

		wp_send_json_success(
			array(
				'verdict' => $res['result']['verdict'],
				'rate_limits' => $res['rate_limits'],
			)
		);
	}

	/**
	 * Render a consistent Geist-styled status badge with an SVG icon.
	 *
	 * @param string $verdict Stored verdict string.
	 * @param string $flagged '1' or '0'.
	 * @return string HTML badge.
	 */
	public static function render_status_badge($verdict, $flagged)
	{
		if ('' === (string) $verdict) {
			return '<span class="harislab-badge harislab-badge-muted">'
				. '<svg class="hl-badge-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>'
				. '<span>' . esc_html__('Not scanned', 'harislab-ai-moderation') . '</span></span>';
		}

		if ('1' === (string) $flagged) {
			return '<span class="harislab-badge harislab-badge-danger">'
				. '<svg class="hl-badge-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg>'
				. '<span>' . esc_html($verdict) . '</span></span>';
		}

		return '<span class="harislab-badge harislab-badge-safe">'
			. '<svg class="hl-badge-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>'
			. '<span>' . esc_html($verdict) . '</span></span>';
	}

	/**
	 * Count unscanned existing comments or posts for the batch scanner modal.
	 */
	public function ajax_count_unscanned()
	{
		check_ajax_referer('harislab_admin_ajax', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'harislab-ai-moderation')));
		}

		if (!HarisLab_Crypto::has_api_key()) {
			wp_send_json_error(array('message' => __('Please save your HarisLab API key first.', 'harislab-ai-moderation')));
		}

		$type = isset($_POST['type']) ? sanitize_key($_POST['type']) : 'comments';

		if ('posts' === $type) {
			$settings = harislab_mod_get_settings();
			$post_types = !empty($settings['post_types']) && is_array($settings['post_types']) ? $settings['post_types'] : array('post');
			$query = new WP_Query(
				array(
					'post_type' => $post_types,
					'post_status' => array('publish', 'pending', 'draft', 'future', 'private'),
					'posts_per_page' => 1,
					'fields' => 'ids',
					'no_found_rows' => false,
					'meta_query' => array(
						array(
							'key' => '_harislab_verdict',
							'compare' => 'NOT EXISTS',
						),
					),
				)
			);
			wp_send_json_success(array('total' => (int) $query->found_posts));
		}

		$total = (int) get_comments(
			array(
				'status' => array('approve', 'hold'),
				'count' => true,
				'meta_query' => array(
					array(
						'key' => '_harislab_verdict',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		wp_send_json_success(array('total' => $total));
	}

	/**
	 * Scan a batch of unscanned existing comments or posts.
	 */
	public function ajax_scan_existing_batch()
	{
		check_ajax_referer('harislab_admin_ajax', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'harislab-ai-moderation')));
		}

		if (!HarisLab_Crypto::has_api_key()) {
			wp_send_json_error(array('message' => __('Please save your HarisLab API key first.', 'harislab-ai-moderation')));
		}

		$type = isset($_POST['type']) ? sanitize_key($_POST['type']) : 'comments';
		$settings = harislab_mod_get_settings();
		$counts = array(
			'processed' => 0,
			'safe' => 0,
			'pending' => 0,
			'spam' => 0,
			'blocked' => 0,
			'errors' => 0,
		);

		if ('posts' === $type) {
			$post_types = !empty($settings['post_types']) && is_array($settings['post_types']) ? $settings['post_types'] : array('post');
			$post_ids = get_posts(
				array(
					'post_type' => $post_types,
					'post_status' => array('publish', 'pending', 'draft', 'future', 'private'),
					'posts_per_page' => 2,
					'fields' => 'ids',
					'orderby' => 'ID',
					'order' => 'DESC',
					'meta_query' => array(
						array(
							'key' => '_harislab_verdict',
							'compare' => 'NOT EXISTS',
						),
					),
				)
			);

			if (empty($post_ids)) {
				wp_send_json_success(array_merge($counts, array('done' => true)));
			}

			$moderator = new HarisLab_Post_Moderator();
			foreach ($post_ids as $pid) {
				$res = $moderator->moderate_post((int) $pid);
				if (is_wp_error($res)) {
					$counts['errors']++;
					if ('harislab_rate_limited' === $res->get_error_code()) {
						wp_send_json_error(
							array(
								'message' => $res->get_error_message(),
								'rate_limited' => true,
							)
						);
					}
					// Mark as error so it does not loop indefinitely.
					update_post_meta($pid, '_harislab_verdict', 'API_ERROR');
					update_post_meta($pid, '_harislab_flagged', '0');
					$counts['processed']++;
					continue;
				}

				$counts['processed']++;
				$action = $res['action'];
				$statuses = HarisLab_API_Client::category_statuses();
				if ('publish' === $action || 'default' === $action) {
					$counts['safe']++;
				} elseif ('pending' === $action) {
					$counts['pending']++;
				} elseif ('draft' === $action || isset($statuses[$action])) {
					$counts['spam']++;
				} elseif ('trash' === $action || 'block' === $action) {
					$counts['blocked']++;
				}
			}

			wp_send_json_success(array_merge($counts, array('done' => false)));
		}

		// Comments batch (up to 16 per request).
		$comments = get_comments(
			array(
				'status' => array('approve', 'hold'),
				'number' => HarisLab_API_Client::MAX_BATCH_ITEMS,
				'orderby' => 'comment_ID',
				'order' => 'DESC',
				'meta_query' => array(
					array(
						'key' => '_harislab_verdict',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		if (empty($comments)) {
			wp_send_json_success(array_merge($counts, array('done' => true)));
		}

		$items = array();
		$valid_cids = array();
		foreach ($comments as $c) {
			$text = trim(wp_strip_all_tags((string) $c->comment_content));
			if ('' === $text) {
				update_comment_meta($c->comment_ID, '_harislab_verdict', 'SAFE');
				update_comment_meta($c->comment_ID, '_harislab_flagged', '0');
				$counts['processed']++;
				$counts['safe']++;
				continue;
			}
			$items[] = $text;
			$valid_cids[] = (int) $c->comment_ID;
		}

		if (!empty($items)) {
			$client = new HarisLab_API_Client();
			$results = $client->moderate_batch($items);
			if (is_wp_error($results)) {
				wp_send_json_error(
					array(
						'message' => $results->get_error_message(),
						'rate_limited' => 'harislab_rate_limited' === $results->get_error_code(),
					)
				);
			}

			foreach ($valid_cids as $idx => $cid) {
				if (!isset($results[$idx])) {
					$counts['errors']++;
					continue;
				}
				$res = $results[$idx];
				$action = HarisLab_Comment_Moderator::determine_action($res, $settings);

				update_comment_meta($cid, '_harislab_verdict', sanitize_text_field($res['verdict']));
				update_comment_meta($cid, '_harislab_flagged', $res['flagged'] ? '1' : '0');
				update_comment_meta($cid, '_harislab_categories', $res['categories']);
				if (!empty($res['detected_language'])) {
					update_comment_meta($cid, '_harislab_language', sanitize_text_field($res['detected_language']));
				}

				HarisLab_Comment_Moderator::apply_existing_status($cid, $action);

				$statuses = HarisLab_API_Client::category_statuses();
				if ('approve' === $action || 'default' === $action) {
					$counts['safe']++;
				} elseif ('pending' === $action) {
					$counts['pending']++;
				} elseif ('spam' === $action || isset($statuses[$action])) {
					$counts['spam']++;
				} elseif ('trash' === $action || 'block' === $action) {
					$counts['blocked']++;
				} else {
					$counts['safe']++;
				}

				HarisLab_Logger::log(
					array(
						'item_type' => 'comment',
						'item_id' => $cid,
						'excerpt' => $items[$idx],
						'verdict' => $res['verdict'],
						'flagged' => $res['flagged'] ? 1 : 0,
						'categories' => $res['categories'],
						'detected_language' => $res['detected_language'],
						'action_taken' => $action,
						'request_id' => $res['id'],
					)
				);
				$counts['processed']++;
			}
		}

		wp_send_json_success(array_merge($counts, array('done' => false)));
	}

	/**
	 * Sanitize a dropdown selection against allowed values.
	 */
	private function sanitize_choice($value, $allowed, $default)
	{
		$value = sanitize_key((string) $value);
		return in_array($value, $allowed, true) ? $value : $default;
	}

	/**
	 * Render the main plugin admin page.
	 */
	public function render_page()
	{
		if (!current_user_can('manage_options')) {
			return;
		}

		$has_key = HarisLab_Crypto::has_api_key();
		$default_tab = $has_key ? 'logs' : 'api';
		$active_tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : $default_tab;
		$valid_tabs = array('logs', 'usage', 'api', 'comments', 'posts', 'help');
		if (!in_array($active_tab, $valid_tabs, true)) {
			$active_tab = $default_tab;
		}

		$settings = harislab_mod_get_settings();
		$rate_limits = get_transient('harislab_mod_rate_limits');
		$notice = isset($_GET['hl_notice']) ? sanitize_key($_GET['hl_notice']) : '';
		?>
		<div class="wrap harislab-wrap">
			<header class="hl-header">
				<div class="hl-header-brand">
					<div class="hl-logo-box"><?php echo self::icon('shield-brand'); ?></div>
					<div>
						<h1><?php esc_html_e('HarisLab AI Moderation', 'harislab-ai-moderation'); ?></h1>
						<p class="hl-subtitle">
							<?php esc_html_e('Automated 7-class safety moderation for WordPress comments, posts & uploaded images.', 'harislab-ai-moderation'); ?>
						</p>
					</div>
				</div>
				<div class="hl-header-status">
					<?php if ($has_key): ?>
						<span class="hl-pill hl-pill-connected">
							<?php echo self::icon('safe'); ?>
							<span><?php esc_html_e('API Key Encrypted & Active', 'harislab-ai-moderation'); ?></span>
						</span>
					<?php else: ?>
						<span class="hl-pill hl-pill-disconnected">
							<?php echo self::icon('warn'); ?>
							<span><?php esc_html_e('API Key Required', 'harislab-ai-moderation'); ?></span>
						</span>
					<?php endif; ?>
				</div>
			</header>

			<?php $this->render_announcement_banner(); ?>

			<?php $this->render_notice_banner($notice); ?>

			<nav class="hl-tabs" aria-label="<?php esc_attr_e('HarisLab Navigation', 'harislab-ai-moderation'); ?>">
				<a href="<?php echo esc_url(admin_url('admin.php?page=' . self::MENU_SLUG . '&tab=logs')); ?>"
					class="hl-tab <?php echo 'logs' === $active_tab ? 'is-active' : ''; ?>">
					<?php echo self::icon('activity'); ?>
					<span><?php esc_html_e('Overview & Logs', 'harislab-ai-moderation'); ?></span>
				</a>
				<a href="<?php echo esc_url(admin_url('admin.php?page=' . self::MENU_SLUG . '&tab=usage')); ?>"
					class="hl-tab <?php echo 'usage' === $active_tab ? 'is-active' : ''; ?>">
					<?php echo self::icon('shield-brand'); ?>
					<span><?php esc_html_e('Account & Usage', 'harislab-ai-moderation'); ?></span>
				</a>
				<a href="<?php echo esc_url(admin_url('admin.php?page=' . self::MENU_SLUG . '&tab=comments')); ?>"
					class="hl-tab <?php echo 'comments' === $active_tab ? 'is-active' : ''; ?>">
					<?php echo self::icon('comment'); ?>
					<span><?php esc_html_e('Comment Moderation', 'harislab-ai-moderation'); ?></span>
				</a>
				<a href="<?php echo esc_url(admin_url('admin.php?page=' . self::MENU_SLUG . '&tab=posts')); ?>"
					class="hl-tab <?php echo 'posts' === $active_tab ? 'is-active' : ''; ?>">
					<?php echo self::icon('post'); ?>
					<span><?php esc_html_e('Post Moderation', 'harislab-ai-moderation'); ?></span>
				</a>
				<a href="<?php echo esc_url(admin_url('admin.php?page=' . self::MENU_SLUG . '&tab=api')); ?>"
					class="hl-tab <?php echo 'api' === $active_tab ? 'is-active' : ''; ?>">
					<?php echo self::icon('key'); ?>
					<span><?php esc_html_e('API Setup', 'harislab-ai-moderation'); ?></span>
				</a>
				<a href="<?php echo esc_url(admin_url('admin.php?page=' . self::MENU_SLUG . '&tab=help')); ?>"
					class="hl-tab <?php echo 'help' === $active_tab ? 'is-active' : ''; ?>">
					<?php echo self::icon('help'); ?>
					<span><?php esc_html_e('Help & FAQs', 'harislab-ai-moderation'); ?></span>
				</a>
			</nav>

			<main class="hl-main">
				<?php
				switch ($active_tab) {
					case 'api':
						$this->render_api_tab($has_key);
						break;
					case 'comments':
						$this->render_comments_tab($settings);
						break;
					case 'posts':
						$this->render_posts_tab($settings);
						break;
					case 'logs':
						$this->render_logs_tab();
						break;
					case 'usage':
						$this->render_usage_tab();
						break;
					case 'help':
						$this->render_help_tab();
						break;
				}
				?>
			</main>

			<!-- Existing Content Scan Progress Modal -->
			<div id="hl-scan-modal" class="hl-modal-overlay" style="display:none;" role="dialog" aria-modal="true"
				aria-labelledby="hl-scan-modal-title">
				<div class="hl-modal">
					<div class="hl-modal-header">
						<div class="hl-modal-title-wrap">
							<?php echo self::icon('shield-brand'); ?>
							<h3 id="hl-scan-modal-title">
								<?php esc_html_e('Scanning Existing Content', 'harislab-ai-moderation'); ?>
							</h3>
						</div>
						<button type="button" class="hl-modal-close" id="hl-scan-close-x"
							aria-label="<?php esc_attr_e('Close', 'harislab-ai-moderation'); ?>">&times;</button>
					</div>

					<div class="hl-modal-body">
						<p class="hl-modal-status-text" id="hl-scan-status-text">
							<?php esc_html_e('Checking unscanned items...', 'harislab-ai-moderation'); ?>
						</p>

						<div class="hl-progress-track">
							<div class="hl-progress-fill" id="hl-scan-progress-fill" style="width: 0%;"></div>
						</div>
						<div class="hl-progress-meta">
							<span id="hl-scan-progress-count">0 / 0</span>
							<span id="hl-scan-progress-pct">0%</span>
						</div>

						<div class="hl-scan-breakdown">
							<div class="hl-scan-stat hl-scan-stat-safe">
								<span><?php esc_html_e('Safe', 'harislab-ai-moderation'); ?></span>
								<strong id="hl-stat-safe">0</strong>
							</div>
							<div class="hl-scan-stat hl-scan-stat-pending">
								<span><?php esc_html_e('Pending', 'harislab-ai-moderation'); ?></span>
								<strong id="hl-stat-pending">0</strong>
							</div>
							<div class="hl-scan-stat hl-scan-stat-spam">
								<span
									id="hl-stat-spam-label"><?php esc_html_e('Spam / Draft', 'harislab-ai-moderation'); ?></span>
								<strong id="hl-stat-spam">0</strong>
							</div>
							<div class="hl-scan-stat hl-scan-stat-blocked">
								<span><?php esc_html_e('Trash / Blocked', 'harislab-ai-moderation'); ?></span>
								<strong id="hl-stat-blocked">0</strong>
							</div>
						</div>

						<div id="hl-scan-error-box" class="hl-alert hl-alert-error"
							style="display:none; margin-top: 14px; margin-bottom: 0;"></div>
					</div>

					<div class="hl-modal-footer">
						<button type="button" class="hl-btn hl-btn-secondary"
							id="hl-scan-cancel-btn"><?php esc_html_e('Cancel', 'harislab-ai-moderation'); ?></button>
						<button type="button" class="hl-btn hl-btn-primary" id="hl-scan-done-btn"
							style="display:none;"><?php esc_html_e('Done', 'harislab-ai-moderation'); ?></button>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Fetch and render remote announcement banner if enabled and not ignored.
	 */
	private function render_announcement_banner()
	{
		$response = wp_remote_get(
			'https://connect.harislab.tech/data/wp-plugin-announcement.json',
			array(
				'timeout' => 5,
				'headers' => array('Accept' => 'application/json'),
			)
		);

		if (is_wp_error($response) || 200 !== wp_remote_retrieve_response_code($response)) {
			return;
		}

		$data = json_decode(wp_remote_retrieve_body($response), true);
		if (!is_array($data) || empty($data['enabled'])) {
			return;
		}

		$public_key = isset($data['public_key']) ? sanitize_text_field((string) $data['public_key']) : '';
		$ignored_key = (string) get_user_meta(get_current_user_id(), 'harislab_ignored_announcement_key', true);
		if ('' !== $public_key && $public_key === $ignored_key) {
			return;
		}

		$title = isset($data['title']) ? (string) $data['title'] : '';
		$message = isset($data['message']) ? (string) $data['message'] : '';
		if ('' === $title && '' === $message) {
			return;
		}

		$type = isset($data['type']) ? sanitize_key((string) $data['type']) : 'info';
		if (!in_array($type, array('info', 'success', 'warning', 'danger'), true)) {
			$type = 'info';
		}

		$cta_enabled = !empty($data['cta']['enabled']) && !empty($data['cta']['label']) && !empty($data['cta']['url']);
		$cta_label = $cta_enabled ? (string) $data['cta']['label'] : '';
		$cta_url = $cta_enabled ? esc_url((string) $data['cta']['url']) : '';
		$icon_name = ('warning' === $type) ? 'warn' : ('danger' === $type ? 'danger' : ('success' === $type ? 'safe' : 'shield-brand'));
		?>
		<div class="hl-announcement hl-announcement-<?php echo esc_attr($type); ?>" id="hl-announcement-banner" role="region"
			aria-label="<?php esc_attr_e('Announcement', 'harislab-ai-moderation'); ?>">
			<div class="hl-announcement-content">
				<span class="hl-announcement-icon"><?php echo self::icon($icon_name); ?></span>
				<div class="hl-announcement-text">
					<?php if ('' !== $title): ?>
						<strong><?php echo esc_html($title); ?></strong>
					<?php endif; ?>
					<?php if ('' !== $message): ?>
						<p><?php echo esc_html($message); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="hl-announcement-actions">
				<?php if ($cta_enabled && '' !== $cta_url): ?>
					<a href="<?php echo esc_url($cta_url); ?>" target="_blank" rel="noopener noreferrer"
						class="hl-btn hl-btn-primary hl-btn-sm">
						<span><?php echo esc_html($cta_label); ?></span>
						<?php echo self::icon('external'); ?>
					</a>
				<?php endif; ?>
				<?php if ('' !== $public_key): ?>
					<button type="button" class="hl-btn hl-btn-secondary hl-btn-sm hl-announcement-dismiss"
						data-public-key="<?php echo esc_attr($public_key); ?>">
						<?php esc_html_e('Dismiss', 'harislab-ai-moderation'); ?>
					</button>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX handler to persist the ignored announcement public_key for the current user.
	 */
	public function ajax_dismiss_announcement()
	{
		check_ajax_referer('harislab_admin_ajax', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'harislab-ai-moderation')));
		}

		$public_key = isset($_POST['public_key']) ? sanitize_text_field(wp_unslash($_POST['public_key'])) : '';
		if ('' !== $public_key) {
			update_user_meta(get_current_user_id(), 'harislab_ignored_announcement_key', $public_key);
		}

		wp_send_json_success();
	}

	/**
	 * Render feedback notice banner.
	 *
	 * @param string $notice Notice code.
	 */
	private function render_notice_banner($notice)
	{
		if ('' === $notice) {
			return;
		}
		$messages = array(
			'key_saved' => array('success', __('API key encrypted with AES-256 and saved securely.', 'harislab-ai-moderation')),
			'key_deleted' => array('info', __('API key removed from this site.', 'harislab-ai-moderation')),
			'empty_key' => array('error', __('Please paste a valid HarisLab API key before saving.', 'harislab-ai-moderation')),
			'key_error' => array('error', __('Could not encrypt the API key. Check that PHP OpenSSL is enabled.', 'harislab-ai-moderation')),
			'settings_saved' => array('success', __('Moderation settings saved.', 'harislab-ai-moderation')),
			'logs_cleared' => array('info', __('Moderation logs cleared.', 'harislab-ai-moderation')),
		);
		if (!isset($messages[$notice])) {
			return;
		}
		list($type, $text) = $messages[$notice];
		echo '<div class="hl-alert hl-alert-' . esc_attr($type) . '">' . esc_html($text) . '</div>';
	}

	/**
	 * Render Tab 1: API Setup & Beginner Guide.
	 *
	 * @param bool $has_key Whether an encrypted key is stored.
	 */
	private function render_api_tab($has_key)
	{
		$hint = get_option('harislab_api_key_hint', '');
		?>
		<div class="hl-grid-2">
			<section class="hl-card">
				<div class="hl-card-header">
					<h2><?php echo self::icon('lock'); ?>
						<?php esc_html_e('HarisLab Connect API Key', 'harislab-ai-moderation'); ?>
					</h2>
					<p><?php esc_html_e('Your API key is encrypted with AES-256-GCM before being saved to the WordPress database and is never exposed in browser code.', 'harislab-ai-moderation'); ?>
					</p>
				</div>

				<?php if ($has_key): ?>
					<div class="hl-key-saved-box">
						<div class="hl-key-saved-info">
							<?php echo self::icon('safe'); ?>
							<div>
								<strong><?php esc_html_e('API Key Saved & Encrypted', 'harislab-ai-moderation'); ?></strong>
								<div class="hl-key-hint"><code><?php echo esc_html($hint); ?></code></div>
							</div>
						</div>
						<div class="hl-key-saved-actions">
							<button type="button" class="hl-btn hl-btn-secondary" id="hl-test-saved-key-btn">
								<?php esc_html_e('Test Connection', 'harislab-ai-moderation'); ?>
							</button>
							<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
								style="display:inline;">
								<input type="hidden" name="action" value="harislab_delete_api_key" />
								<?php wp_nonce_field('harislab_delete_api_key'); ?>
								<button type="submit" class="hl-btn hl-btn-danger-ghost"
									onclick="return confirm('<?php esc_attr_e('Remove the saved API key?', 'harislab-ai-moderation'); ?>');">
									<?php esc_html_e('Remove Key', 'harislab-ai-moderation'); ?>
								</button>
							</form>
						</div>
					</div>
					<div id="hl-test-result" class="hl-test-result" style="display:none;"></div>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hl-form">
					<input type="hidden" name="action" value="harislab_save_api_key" />
					<?php wp_nonce_field('harislab_save_api_key'); ?>

					<div class="hl-field">
						<label for="harislab_api_key">
							<?php echo $has_key ? esc_html__('Replace API Key', 'harislab-ai-moderation') : esc_html__('Paste Your HarisLab API Key', 'harislab-ai-moderation'); ?>
						</label>
						<input type="password" id="harislab_api_key" name="harislab_api_key" class="hl-input"
							placeholder="<?php esc_attr_e('Paste your HarisLab API key here', 'harislab-ai-moderation'); ?>"
							autocomplete="off" required />
						<p class="hl-help">
							<?php esc_html_e('Model: harislab-moderation-v1 Â· Endpoint: https://connect.harislab.tech/v1/moderations', 'harislab-ai-moderation'); ?>
						</p>
					</div>

					<div class="hl-form-actions">
						<button type="submit" class="hl-btn hl-btn-primary">
							<?php echo self::icon('lock'); ?>
							<span><?php esc_html_e('Encrypt & Save API Key', 'harislab-ai-moderation'); ?></span>
						</button>
					</div>
				</form>

				<hr class="hl-divider" />

				<div class="hl-features-block">
					<h3><?php esc_html_e('What HarisLab AI Moderation Can Do', 'harislab-ai-moderation'); ?></h3>
					<ul class="hl-features-list">
						<li>
							<span class="hl-feature-icon"><?php echo self::icon('comment'); ?></span>
							<div>
								<strong><?php esc_html_e('Real-Time Comment Moderation', 'harislab-ai-moderation'); ?></strong>
								<p><?php esc_html_e('Automatically approve, hold, mark as spam, trash, or block abusive comments before they hit your database.', 'harislab-ai-moderation'); ?>
								</p>
							</div>
						</li>
						<li>
							<span class="hl-feature-icon"><?php echo self::icon('post'); ?></span>
							<div>
								<strong><?php esc_html_e('Post & Pending-to-Publish Workflow', 'harislab-ai-moderation'); ?></strong>
								<p><?php esc_html_e('Hold new posts as Pending, scan titles and content across any language, and auto-publish when safe.', 'harislab-ai-moderation'); ?>
								</p>
							</div>
						</li>
						<li>
							<span class="hl-feature-icon"><?php echo self::icon('image'); ?></span>
							<div>
								<strong><?php esc_html_e('Uploaded & Inline Image Scanning', 'harislab-ai-moderation'); ?></strong>
								<p><?php esc_html_e('Scan featured images, attachments, and media uploads (JPEG/PNG/WEBP up to 15 MB) in memory.', 'harislab-ai-moderation'); ?>
								</p>
							</div>
						</li>
						<li>
							<span class="hl-feature-icon"><?php echo self::icon('shield-brand'); ?></span>
							<div>
								<strong><?php esc_html_e('7-Class Safety Detection & Bulk Scan', 'harislab-ai-moderation'); ?></strong>
								<p><?php esc_html_e('Detects NSFW, Violence, Hate/Harassment, Self-Harm, Weapons/Drugs, and Threats, plus 16-item bulk moderation.', 'harislab-ai-moderation'); ?>
								</p>
							</div>
						</li>
					</ul>
				</div>
			</section>

			<section class="hl-card hl-guide-card">
				<div class="hl-card-header">
					<h2><?php esc_html_e('Quick Start Guide (3 Easy Steps)', 'harislab-ai-moderation'); ?></h2>
					<p><?php esc_html_e('New to HarisLab Connect? Follow these steps to get your API key in under a minute.', 'harislab-ai-moderation'); ?>
					</p>
				</div>

				<ol class="hl-steps">
					<li>
						<span class="hl-step-num">1</span>
						<div>
							<strong><?php esc_html_e('Login to HarisLab Connect', 'harislab-ai-moderation'); ?></strong>
							<p><?php esc_html_e('Sign in to your HarisLab Connect account.', 'harislab-ai-moderation'); ?></p>
							<a href="https://connect.harislab.tech/auth/login?product=moderation" target="_blank" rel="noopener noreferrer"
								class="hl-btn hl-btn-primary hl-btn-sm">
								<span><?php esc_html_e('Open HarisLab Login', 'harislab-ai-moderation'); ?></span>
								<?php echo self::icon('external'); ?>
							</a>
						</div>
					</li>
					<li>
						<span class="hl-step-num">2</span>
						<div>
							<strong><?php esc_html_e('Go to Moderation API Section', 'harislab-ai-moderation'); ?></strong>
							<p><?php esc_html_e('Open the Moderation API dashboard to manage your keys.', 'harislab-ai-moderation'); ?>
							</p>
							<a href="https://connect.harislab.tech/moderation/keys" target="_blank"
								rel="noopener noreferrer" class="hl-btn hl-btn-primary hl-btn-sm">
								<span><?php esc_html_e('Open Moderation API Dashboard', 'harislab-ai-moderation'); ?></span>
								<?php echo self::icon('external'); ?>
							</a>
						</div>
					</li>
					<li>
						<span class="hl-step-num">3</span>
						<div>
							<strong><?php esc_html_e('Create API, Copy & Paste', 'harislab-ai-moderation'); ?></strong>
							<p><?php esc_html_e('Click "Create API", name it whatever you like (e.g. "My WordPress Site"), copy the generated key, and paste it into the form on the left.', 'harislab-ai-moderation'); ?>
							</p>
						</div>
					</li>
				</ol>
			</section>
		</div>
		<?php
	}

	/**
	 * Render Tab 2: Comment Moderation.
	 *
	 * @param array $settings Plugin settings.
	 */
	private function render_comments_tab($settings)
	{
		$mode = $settings['comment_decision_mode'];

		$cat_rows = array(
			array(
				'key' => 'comment_cat_hate_harassment',
				'enabled_key' => 'comment_cat_hate_harassment_enabled',
				'icon' => 'warn',
				'label' => __('Hate & Harassment', 'harislab-ai-moderation'),
				'options' => $this->unsafe_comment_options('hl_hate'),
			),
			array(
				'key' => 'comment_cat_nsfw',
				'enabled_key' => 'comment_cat_nsfw_enabled',
				'icon' => 'danger',
				'label' => __('NSFW (Sexual Content)', 'harislab-ai-moderation'),
				'options' => $this->unsafe_comment_options('hl_nsfw'),
			),
			array(
				'key' => 'comment_cat_violence_gore',
				'enabled_key' => 'comment_cat_violence_gore_enabled',
				'icon' => 'danger',
				'label' => __('Violence & Gore', 'harislab-ai-moderation'),
				'options' => $this->unsafe_comment_options('hl_violence'),
			),
			array(
				'key' => 'comment_cat_weapons_drugs',
				'enabled_key' => 'comment_cat_weapons_drugs_enabled',
				'icon' => 'danger',
				'label' => __('Weapons & Drugs', 'harislab-ai-moderation'),
				'options' => $this->unsafe_comment_options('hl_weapons'),
			),
			array(
				'key' => 'comment_cat_self_harm',
				'enabled_key' => 'comment_cat_self_harm_enabled',
				'icon' => 'danger',
				'label' => __('Self-Harm', 'harislab-ai-moderation'),
				'options' => $this->unsafe_comment_options('hl_self_harm'),
			),
			array(
				'key' => 'comment_cat_threat_illegal',
				'enabled_key' => 'comment_cat_threat_illegal_enabled',
				'icon' => 'danger',
				'label' => __('Threats & Illegal Activity', 'harislab-ai-moderation'),
				'options' => $this->unsafe_comment_options('hl_threat'),
			),
		);
		?>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<input type="hidden" name="action" value="harislab_save_settings" />
			<input type="hidden" name="hl_section" value="comments" />
			<?php wp_nonce_field('harislab_save_settings'); ?>

			<section class="hl-card">
				<div class="hl-card-header-flex">
					<div>
						<h2><?php echo self::icon('comment'); ?>
							<?php esc_html_e('Comment Moderation', 'harislab-ai-moderation'); ?>
						</h2>
						<p><?php esc_html_e('Automatically scan incoming WordPress comments before they are published or saved.', 'harislab-ai-moderation'); ?>
						</p>
					</div>
					<label class="hl-switch">
						<input type="checkbox" name="comment_enabled" value="1" <?php checked(1, (int) $settings['comment_enabled']); ?> />
						<span class="hl-slider"></span>
						<span
							class="hl-switch-label"><?php esc_html_e('Enable Comment Moderation', 'harislab-ai-moderation'); ?></span>
					</label>
				</div>

				<div class="hl-toggle-stack">
					<label class="hl-switch hl-switch-sm">
						<input type="checkbox" name="comment_show_banner" value="1" <?php checked(1, (int) $settings['comment_show_banner']); ?> />
						<span class="hl-slider"></span>
						<span
							class="hl-switch-label"><?php esc_html_e('Show inline notice banner on frontend when a comment is blocked', 'harislab-ai-moderation'); ?></span>
					</label>
					<label class="hl-switch hl-switch-sm">
						<input type="checkbox" name="comment_bypass_admin" value="1" <?php checked(1, (int) $settings['comment_bypass_admin']); ?> />
						<span class="hl-slider"></span>
						<span
							class="hl-switch-label"><?php esc_html_e('Bypass moderation for logged-in Administrators', 'harislab-ai-moderation'); ?></span>
					</label>
				</div>

				<hr class="hl-divider" />

				<div class="hl-section-head">
					<h3><?php esc_html_e('Decision Mode', 'harislab-ai-moderation'); ?></h3>
					<p><?php esc_html_e('Choose how the HarisLab API response determines WordPress comment actions.', 'harislab-ai-moderation'); ?>
					</p>
				</div>

				<div class="hl-radio-cards" data-mode-group="comments">
					<label class="hl-radio-card <?php echo 'category' === $mode ? 'is-selected' : ''; ?>">
						<input type="radio" name="comment_decision_mode" value="category" <?php checked('category', $mode); ?> />
						<div class="hl-radio-card-body">
							<div class="hl-radio-card-title">
								<strong><?php esc_html_e('Use category-based actions', 'harislab-ai-moderation'); ?></strong>
								<span class="hl-badge-rec"><?php esc_html_e('Recommended', 'harislab-ai-moderation'); ?></span>
							</div>
							<p><?php esc_html_e('Route comments into their matching HarisLab safety category or custom WordPress action.', 'harislab-ai-moderation'); ?>
							</p>
						</div>
					</label>

					<label class="hl-radio-card <?php echo 'flagged' === $mode ? 'is-selected' : ''; ?>">
						<input type="radio" name="comment_decision_mode" value="flagged" <?php checked('flagged', $mode); ?> />
						<div class="hl-radio-card-body">
							<div class="hl-radio-card-title">
								<strong><?php esc_html_e('Use flagged status', 'harislab-ai-moderation'); ?></strong>
							</div>
							<p><?php esc_html_e('Automatically route comments based on whether the API flags the content as unsafe.', 'harislab-ai-moderation'); ?>
							</p>
						</div>
					</label>
				</div>

				<!-- Action Mapping (Flagged Mode) -->
				<div class="hl-mode-panel" id="hl-comments-flagged-panel"
					style="<?php echo 'flagged' === $mode ? '' : 'display:none;'; ?>">
					<div class="hl-section-head">
						<h3><?php esc_html_e('Action Mapping', 'harislab-ai-moderation'); ?></h3>
						<p><?php esc_html_e('Map HarisLab API verdicts to WordPress comment statuses.', 'harislab-ai-moderation'); ?>
						</p>
					</div>

					<div class="hl-rules-table">
						<div class="hl-rule-row">
							<div class="hl-rule-label">
								<?php echo self::icon('safe'); ?>
								<span><?php esc_html_e('When content is SAFE (flagged: false)', 'harislab-ai-moderation'); ?></span>
							</div>
							<div class="hl-rule-control">
								<select name="comment_flagged_safe" class="hl-select">
									<option value="approve" <?php selected($settings['comment_flagged_safe'], 'approve'); ?>>
										<?php esc_html_e('Approve', 'harislab-ai-moderation'); ?>
									</option>
									<option value="pending" <?php selected($settings['comment_flagged_safe'], 'pending'); ?>>
										<?php esc_html_e('Pending for review', 'harislab-ai-moderation'); ?>
									</option>
									<option value="default" <?php selected($settings['comment_flagged_safe'], 'default'); ?>>
										<?php esc_html_e('Follow WordPress default', 'harislab-ai-moderation'); ?>
									</option>
								</select>
							</div>
						</div>

						<div class="hl-rule-row">
							<div class="hl-rule-label">
								<?php echo self::icon('danger'); ?>
								<span><?php esc_html_e('When content is UNSAFE (flagged: true)', 'harislab-ai-moderation'); ?></span>
							</div>
							<div class="hl-rule-control">
								<select name="comment_flagged_unsafe" class="hl-select">
									<?php foreach ($this->unsafe_comment_options() as $val => $label): ?>
										<option value="<?php echo esc_attr($val); ?>" <?php selected($settings['comment_flagged_unsafe'], $val); ?>><?php echo esc_html($label); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>
					</div>
				</div>

				<!-- Category Rules (Category Mode) -->
				<div class="hl-mode-panel" id="hl-comments-category-panel"
					style="<?php echo 'category' === $mode ? '' : 'display:none;'; ?>">
					<div class="hl-section-head">
						<h3><?php esc_html_e('Category Rules', 'harislab-ai-moderation'); ?></h3>
						<p><?php esc_html_e('Customize how each detected safety category is handled.', 'harislab-ai-moderation'); ?>
						</p>
					</div>

					<div class="hl-rules-table">
						<?php foreach ($cat_rows as $row): ?>
							<?php $is_cat_enabled = !empty($settings[$row['enabled_key']]); ?>
							<div class="hl-rule-row <?php echo $is_cat_enabled ? '' : 'is-disabled'; ?>">
								<div class="hl-rule-label">
									<label class="hl-switch hl-switch-sm"
										title="<?php esc_attr_e('Enable or disable this category', 'harislab-ai-moderation'); ?>">
										<input type="checkbox" class="hl-cat-toggle"
											name="<?php echo esc_attr($row['enabled_key']); ?>" value="1" <?php checked($is_cat_enabled); ?> />
										<span class="hl-slider"></span>
									</label>
									<?php echo self::icon($row['icon']); ?>
									<span><?php echo esc_html($row['label']); ?></span>
									<span class="hl-cat-disabled-tag" <?php echo $is_cat_enabled ? 'style="display:none;"' : ''; ?>><?php esc_html_e('Ignored', 'harislab-ai-moderation'); ?></span>
								</div>
								<div class="hl-rule-control">
									<select name="<?php echo esc_attr($row['key']); ?>" class="hl-select" <?php echo $is_cat_enabled ? '' : 'tabindex="-1"'; ?>>
										<?php foreach ($row['options'] as $val => $label): ?>
											<option value="<?php echo esc_attr($val); ?>" <?php selected($settings[$row['key']], $val); ?>><?php echo esc_html($label); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<p class="hl-note">
					<?php esc_html_e('Note: Safe comments are automatically approved. "Block immediately" stops submission via wp_die() without saving the comment to the WordPress database.', 'harislab-ai-moderation'); ?>
				</p>

				<div class="hl-form-actions">
					<button type="submit"
						class="hl-btn hl-btn-primary"><?php esc_html_e('Save Comment Settings', 'harislab-ai-moderation'); ?></button>
				</div>
			</section>
		</form>

		<section class="hl-card hl-scan-existing-card">
			<div class="hl-card-header-flex" style="margin-bottom: 0;">
				<div>
					<h2><?php echo self::icon('activity'); ?>
						<?php esc_html_e('Moderate Existing Comments', 'harislab-ai-moderation'); ?>
					</h2>
					<p><?php esc_html_e('Scan all existing approved and pending comments that have not been checked by HarisLab AI yet.', 'harislab-ai-moderation'); ?>
					</p>
				</div>
				<button type="button" class="hl-btn hl-btn-primary hl-start-existing-scan" data-scan-type="comments">
					<?php echo self::icon('shield-brand'); ?>
					<span><?php esc_html_e('Moderate Existing Comments', 'harislab-ai-moderation'); ?></span>
				</button>
			</div>
		</section>
		<?php
	}


	/**
	 * Render Tab 3: Post & Media Moderation.
	 *
	 * @param array $settings Plugin settings.
	 */
	private function render_posts_tab($settings)
	{
		$mode = $settings['post_decision_mode'];
		$post_types = get_post_types(array('public' => true), 'objects');
		$selected = !empty($settings['post_types']) && is_array($settings['post_types']) ? $settings['post_types'] : array('post');

		$cat_rows = array(
			array(
				'key' => 'post_cat_hate_harassment',
				'enabled_key' => 'post_cat_hate_harassment_enabled',
				'icon' => 'warn',
				'label' => __('Hate & Harassment', 'harislab-ai-moderation'),
				'options' => $this->unsafe_post_options('hl_hate'),
			),
			array(
				'key' => 'post_cat_nsfw',
				'enabled_key' => 'post_cat_nsfw_enabled',
				'icon' => 'danger',
				'label' => __('NSFW (Sexual Content)', 'harislab-ai-moderation'),
				'options' => $this->unsafe_post_options('hl_nsfw'),
			),
			array(
				'key' => 'post_cat_violence_gore',
				'enabled_key' => 'post_cat_violence_gore_enabled',
				'icon' => 'danger',
				'label' => __('Violence & Gore', 'harislab-ai-moderation'),
				'options' => $this->unsafe_post_options('hl_violence'),
			),
			array(
				'key' => 'post_cat_weapons_drugs',
				'enabled_key' => 'post_cat_weapons_drugs_enabled',
				'icon' => 'danger',
				'label' => __('Weapons & Drugs', 'harislab-ai-moderation'),
				'options' => $this->unsafe_post_options('hl_weapons'),
			),
			array(
				'key' => 'post_cat_self_harm',
				'enabled_key' => 'post_cat_self_harm_enabled',
				'icon' => 'danger',
				'label' => __('Self-Harm', 'harislab-ai-moderation'),
				'options' => $this->unsafe_post_options('hl_self_harm'),
			),
			array(
				'key' => 'post_cat_threat_illegal',
				'enabled_key' => 'post_cat_threat_illegal_enabled',
				'icon' => 'danger',
				'label' => __('Threats & Illegal Activity', 'harislab-ai-moderation'),
				'options' => $this->unsafe_post_options('hl_threat'),
			),
		);
		?>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<input type="hidden" name="action" value="harislab_save_settings" />
			<input type="hidden" name="hl_section" value="posts" />
			<?php wp_nonce_field('harislab_save_settings'); ?>

			<section class="hl-card">
				<div class="hl-card-header-flex">
					<div>
						<h2><?php echo self::icon('post'); ?>
							<?php esc_html_e('Post Moderation', 'harislab-ai-moderation'); ?>
						</h2>
						<p><?php esc_html_e('Hold new or updated posts as Pending, scan their text and uploaded images with HarisLab AI, and auto-publish if safe.', 'harislab-ai-moderation'); ?>
						</p>
					</div>
					<label class="hl-switch">
						<input type="checkbox" name="post_enabled" value="1" <?php checked(1, (int) $settings['post_enabled']); ?> />
						<span class="hl-slider"></span>
						<span
							class="hl-switch-label"><?php esc_html_e('Enable Post Moderation', 'harislab-ai-moderation'); ?></span>
					</label>
				</div>

				<div class="hl-post-options-grid">
					<div class="hl-option-box">
						<h4><?php esc_html_e('Post Types to Moderate', 'harislab-ai-moderation'); ?></h4>
						<div class="hl-checkbox-group">
							<?php foreach ($post_types as $pt): ?>
								<?php
								if ('attachment' === $pt->name) {
									continue;
								}
								?>
								<label class="hl-checkbox-label">
									<input type="checkbox" name="post_types[]" value="<?php echo esc_attr($pt->name); ?>" <?php checked(in_array($pt->name, $selected, true)); ?> />
									<span><?php echo esc_html($pt->labels->name); ?>
										<code>(<?php echo esc_html($pt->name); ?>)</code></span>
								</label>
							<?php endforeach; ?>
						</div>
					</div>

					<div class="hl-option-box">
						<h4><?php esc_html_e('Workflow & Image Scanning', 'harislab-ai-moderation'); ?></h4>
						<div class="hl-checkbox-group">
							<label class="hl-checkbox-label">
								<input type="checkbox" name="post_hold_pending" value="1" <?php checked(1, (int) $settings['post_hold_pending']); ?> />
								<span><?php esc_html_e('Default post status to Pending and auto-publish after moderation if SAFE', 'harislab-ai-moderation'); ?></span>
							</label>
							<label class="hl-checkbox-label">
								<input type="checkbox" name="post_scan_images" value="1" <?php checked(1, (int) $settings['post_scan_images']); ?> />
								<span><?php esc_html_e('Scan uploaded, featured & inline post images via /v1/moderate/upload', 'harislab-ai-moderation'); ?></span>
							</label>
							<label class="hl-checkbox-label">
								<input type="checkbox" name="post_scan_on_media_upload" value="1" <?php checked(1, (int) $settings['post_scan_on_media_upload']); ?> />
								<span><?php esc_html_e('Block unsafe images immediately during Media Library upload', 'harislab-ai-moderation'); ?></span>
							</label>
							<label class="hl-switch hl-switch-sm">
								<input type="checkbox" name="post_show_banner" value="1" <?php checked(1, (int) $settings['post_show_banner']); ?> />
								<span class="hl-slider"></span>
								<span
									class="hl-switch-label"><?php esc_html_e('Show blocked moderation notice banner in Post Editor', 'harislab-ai-moderation'); ?></span>
							</label>
							<label class="hl-switch hl-switch-sm">
								<input type="checkbox" name="post_bypass_admin" value="1" <?php checked(1, (int) $settings['post_bypass_admin']); ?> />
								<span class="hl-slider"></span>
								<span
									class="hl-switch-label"><?php esc_html_e('Bypass moderation for logged-in Administrators', 'harislab-ai-moderation'); ?></span>
							</label>
						</div>
					</div>
				</div>

				<hr class="hl-divider" />

				<div class="hl-section-head">
					<h3><?php esc_html_e('Decision Mode', 'harislab-ai-moderation'); ?></h3>
					<p><?php esc_html_e('Choose how the HarisLab API response determines WordPress post statuses.', 'harislab-ai-moderation'); ?>
					</p>
				</div>

				<div class="hl-radio-cards" data-mode-group="posts">
					<label class="hl-radio-card <?php echo 'category' === $mode ? 'is-selected' : ''; ?>">
						<input type="radio" name="post_decision_mode" value="category" <?php checked('category', $mode); ?> />
						<div class="hl-radio-card-body">
							<div class="hl-radio-card-title">
								<strong><?php esc_html_e('Use category-based actions', 'harislab-ai-moderation'); ?></strong>
								<span class="hl-badge-rec"><?php esc_html_e('Recommended', 'harislab-ai-moderation'); ?></span>
							</div>
							<p><?php esc_html_e('Route posts into their matching HarisLab safety category or custom WordPress post status.', 'harislab-ai-moderation'); ?>
							</p>
						</div>
					</label>

					<label class="hl-radio-card <?php echo 'flagged' === $mode ? 'is-selected' : ''; ?>">
						<input type="radio" name="post_decision_mode" value="flagged" <?php checked('flagged', $mode); ?> />
						<div class="hl-radio-card-body">
							<div class="hl-radio-card-title">
								<strong><?php esc_html_e('Use flagged status', 'harislab-ai-moderation'); ?></strong>
							</div>
							<p><?php esc_html_e('Automatically publish or hold posts based on whether the API flags the text or images as unsafe.', 'harislab-ai-moderation'); ?>
							</p>
						</div>
					</label>
				</div>

				<!-- Action Mapping (Flagged Mode) -->
				<div class="hl-mode-panel" id="hl-posts-flagged-panel"
					style="<?php echo 'flagged' === $mode ? '' : 'display:none;'; ?>">
					<div class="hl-section-head">
						<h3><?php esc_html_e('Action Mapping', 'harislab-ai-moderation'); ?></h3>
						<p><?php esc_html_e('Map HarisLab API verdicts to WordPress post statuses.', 'harislab-ai-moderation'); ?>
						</p>
					</div>

					<div class="hl-rules-table">
						<div class="hl-rule-row">
							<div class="hl-rule-label">
								<?php echo self::icon('safe'); ?>
								<span><?php esc_html_e('When content is SAFE (flagged: false)', 'harislab-ai-moderation'); ?></span>
							</div>
							<div class="hl-rule-control">
								<select name="post_flagged_safe" class="hl-select">
									<option value="publish" <?php selected($settings['post_flagged_safe'], 'publish'); ?>>
										<?php esc_html_e('Publish immediately', 'harislab-ai-moderation'); ?>
									</option>
									<option value="pending" <?php selected($settings['post_flagged_safe'], 'pending'); ?>>
										<?php esc_html_e('Keep as Pending review', 'harislab-ai-moderation'); ?>
									</option>
									<option value="draft" <?php selected($settings['post_flagged_safe'], 'draft'); ?>>
										<?php esc_html_e('Save as Draft', 'harislab-ai-moderation'); ?>
									</option>
									<option value="default" <?php selected($settings['post_flagged_safe'], 'default'); ?>>
										<?php esc_html_e('Follow WordPress default', 'harislab-ai-moderation'); ?>
									</option>
								</select>
							</div>
						</div>

						<div class="hl-rule-row">
							<div class="hl-rule-label">
								<?php echo self::icon('danger'); ?>
								<span><?php esc_html_e('When content is UNSAFE (flagged: true)', 'harislab-ai-moderation'); ?></span>
							</div>
							<div class="hl-rule-control">
								<select name="post_flagged_unsafe" class="hl-select">
									<?php foreach ($this->unsafe_post_options() as $val => $label): ?>
										<option value="<?php echo esc_attr($val); ?>" <?php selected($settings['post_flagged_unsafe'], $val); ?>><?php echo esc_html($label); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>
					</div>
				</div>

				<!-- Category Rules (Category Mode) -->
				<div class="hl-mode-panel" id="hl-posts-category-panel"
					style="<?php echo 'category' === $mode ? '' : 'display:none;'; ?>">
					<div class="hl-section-head">
						<h3><?php esc_html_e('Category Rules', 'harislab-ai-moderation'); ?></h3>
						<p><?php esc_html_e('Customize how each detected safety category is handled for posts.', 'harislab-ai-moderation'); ?>
						</p>
					</div>

					<div class="hl-rules-table">
						<?php foreach ($cat_rows as $row): ?>
							<?php $is_cat_enabled = !empty($settings[$row['enabled_key']]); ?>
							<div class="hl-rule-row <?php echo $is_cat_enabled ? '' : 'is-disabled'; ?>">
								<div class="hl-rule-label">
									<label class="hl-switch hl-switch-sm"
										title="<?php esc_attr_e('Enable or disable this category', 'harislab-ai-moderation'); ?>">
										<input type="checkbox" class="hl-cat-toggle"
											name="<?php echo esc_attr($row['enabled_key']); ?>" value="1" <?php checked($is_cat_enabled); ?> />
										<span class="hl-slider"></span>
									</label>
									<?php echo self::icon($row['icon']); ?>
									<span><?php echo esc_html($row['label']); ?></span>
									<span class="hl-cat-disabled-tag" <?php echo $is_cat_enabled ? 'style="display:none;"' : ''; ?>><?php esc_html_e('Ignored', 'harislab-ai-moderation'); ?></span>
								</div>
								<div class="hl-rule-control">
									<select name="<?php echo esc_attr($row['key']); ?>" class="hl-select" <?php echo $is_cat_enabled ? '' : 'tabindex="-1"'; ?>>
										<?php foreach ($row['options'] as $val => $label): ?>
											<option value="<?php echo esc_attr($val); ?>" <?php selected($settings[$row['key']], $val); ?>><?php echo esc_html($label); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="hl-form-actions">
					<button type="submit"
						class="hl-btn hl-btn-primary"><?php esc_html_e('Save Post Settings', 'harislab-ai-moderation'); ?></button>
				</div>
			</section>
		</form>

		<section class="hl-card hl-scan-existing-card">
			<div class="hl-card-header-flex" style="margin-bottom: 0;">
				<div>
					<h2><?php echo self::icon('activity'); ?>
						<?php esc_html_e('Moderate Existing Posts', 'harislab-ai-moderation'); ?>
					</h2>
					<p><?php esc_html_e('Scan all existing posts (including attached & uploaded images) that have not been checked by HarisLab AI yet.', 'harislab-ai-moderation'); ?>
					</p>
				</div>
				<button type="button" class="hl-btn hl-btn-primary hl-start-existing-scan" data-scan-type="posts">
					<?php echo self::icon('shield-brand'); ?>
					<span><?php esc_html_e('Moderate Existing Posts', 'harislab-ai-moderation'); ?></span>
				</button>
			</div>
		</section>
		<?php
	}


	/**
	 * Render Tab: Account Plan, Limits & Live Usage (0 credits via GET /v1/usage).
	 */
	private function render_usage_tab()
	{
		$base_url = admin_url('admin.php?page=' . self::MENU_SLUG . '&tab=usage');
		if (!HarisLab_Crypto::has_api_key()) {
			?>
			<section class="hl-card hl-usage-card" style="margin-bottom: 20px;">
				<div class="hl-card-header-flex" style="margin-bottom: 0;">
					<div>
						<h2><?php echo self::icon('key'); ?>
							<?php esc_html_e('Account Plan, Limits & Live Usage', 'harislab-ai-moderation'); ?></h2>
						<p><?php esc_html_e('Connect your HarisLab API key to view your active plan, monthly credits, and rate limits.', 'harislab-ai-moderation'); ?>
						</p>
					</div>
					<a href="<?php echo esc_url(admin_url('admin.php?page=' . self::MENU_SLUG . '&tab=api')); ?>"
						class="hl-btn hl-btn-primary">
						<?php esc_html_e('Go to API Setup', 'harislab-ai-moderation'); ?>
					</a>
				</div>
			</section>
			<?php
			return;
		}

		$force_refresh = !empty($_GET['refresh_usage']);
		$client = new HarisLab_API_Client();
		$data = $client->get_usage($force_refresh);
		$refresh_url = add_query_arg('refresh_usage', '1', $base_url);

		if (is_wp_error($data)) {
			?>
			<section class="hl-card hl-usage-card" style="margin-bottom: 20px;">
				<div class="hl-card-header-flex" style="margin-bottom: 0;">
					<div>
						<h2><?php echo self::icon('activity'); ?>
							<?php esc_html_e('Account Plan, Limits & Live Usage', 'harislab-ai-moderation'); ?></h2>
						<p class="hl-help" style="color:#b91c1c;"><?php echo esc_html($data->get_error_message()); ?></p>
					</div>
					<a href="<?php echo esc_url($refresh_url); ?>"
						class="hl-btn hl-btn-secondary"><?php esc_html_e('Retry', 'harislab-ai-moderation'); ?></a>
				</div>
			</section>
			<?php
			return;
		}

		$plan = isset($data['plan']) && is_array($data['plan']) ? $data['plan'] : array();
		$limits = isset($data['limits']) && is_array($data['limits']) ? $data['limits'] : array();
		$usage = isset($data['usage']) && is_array($data['usage']) ? $data['usage'] : array();

		$plan_key = isset($plan['key']) ? strtolower((string) $plan['key']) : '';
		$plan_name = isset($plan['name']) ? (string) $plan['name'] : __('Unknown', 'harislab-ai-moderation');
		$price_usd = isset($plan['price_monthly_usd']) ? (float) $plan['price_monthly_usd'] : 0;
		$features = isset($plan['features']) && is_array($plan['features']) ? $plan['features'] : array();
		$is_starter = ('starter' === $plan_key || 'free' === $plan_key || $price_usd <= 0 || false !== stripos($plan_name, 'starter') || false !== stripos($plan_name, 'free'));

		$monthly_credits = isset($limits['monthly_credits']) ? (int) $limits['monthly_credits'] : 0;
		$credits_used = isset($usage['credits_used']) ? (int) $usage['credits_used'] : 0;
		$credits_remaining = isset($usage['credits_remaining']) ? (int) $usage['credits_remaining'] : 0;
		$usage_pct = isset($usage['usage_percent']) ? min(100, max(0, (int) $usage['usage_percent'])) : 0;
		$total_requests = isset($usage['total_requests']) ? (int) $usage['total_requests'] : 0;
		$mod_requests = isset($usage['moderation_requests']) ? (int) $usage['moderation_requests'] : 0;
		$trans_requests = isset($usage['translation_requests']) ? (int) $usage['translation_requests'] : 0;
		$billing_period = isset($usage['billing_period']) ? (string) $usage['billing_period'] : 'monthly_utc';
		$period_start_raw = isset($usage['period_start']) ? (string) $usage['period_start'] : '';
		$period_start = $period_start_raw ? gmdate('M j, Y', strtotime($period_start_raw)) : '—';

		$bar_class = '';
		if ($usage_pct >= 90) {
			$bar_class = ' is-danger';
		} elseif ($usage_pct >= 75) {
			$bar_class = ' is-warn';
		}
		?>
		<section class="hl-card hl-usage-card">
			<div class="hl-card-header-flex">
				<div>
					<h2>
						<?php echo self::icon('shield-brand'); ?>
						<span><?php esc_html_e('Account Plan, Limits & Live Usage', 'harislab-ai-moderation'); ?></span>
						<?php
						$plan_label = $plan_name;
						if ($price_usd > 0) {
							$plan_label .= ' · $' . number_format_i18n($price_usd) . '/mo';
						} elseif (false === stripos($plan_name, 'free')) {
							$plan_label .= ' · ' . __('Free', 'harislab-ai-moderation');
						}
						?>
						<span class="hl-plan-pill"><?php echo esc_html($plan_label); ?></span>
					</h2>
				</div>
				<div class="hl-usage-header-actions">
					<a href="<?php echo esc_url($refresh_url); ?>" class="hl-btn hl-btn-secondary hl-btn-sm">
						<?php esc_html_e('Refresh Usage', 'harislab-ai-moderation'); ?>
					</a>
					<?php if ($is_starter): ?>
						<a href="https://connect.harislab.tech/moderation/plan" target="_blank" rel="noopener noreferrer"
							class="hl-btn hl-btn-primary hl-btn-sm">
							<span><?php esc_html_e('Upgrade to Pro or Business', 'harislab-ai-moderation'); ?></span>
							<?php echo self::icon('external'); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>

			<?php if ($is_starter): ?>
				<div class="hl-upgrade-banner">
					<div>
						<strong><?php esc_html_e('You are currently on the Starter (Free) plan.', 'harislab-ai-moderation'); ?></strong>
						<span><?php esc_html_e('Upgrade to Pro or Business for higher monthly credits, faster RPM limits, and priority throughput.', 'harislab-ai-moderation'); ?></span>
					</div>
					<a href="https://connect.harislab.tech/moderation/plan" target="_blank" rel="noopener noreferrer"
						class="hl-btn hl-btn-primary hl-btn-sm">
						<span><?php esc_html_e('View Plans', 'harislab-ai-moderation'); ?></span>
						<?php echo self::icon('external'); ?>
					</a>
				</div>
			<?php endif; ?>

			<div class="hl-usage-grid">
				<div class="hl-usage-box">
					<div class="hl-usage-box-head">
						<h4><?php esc_html_e('Monthly Credits', 'harislab-ai-moderation'); ?></h4>
						<span class="hl-usage-pct-badge"><?php echo esc_html($usage_pct . '%'); ?>
							<?php esc_html_e('used', 'harislab-ai-moderation'); ?></span>
					</div>
					<div class="hl-progress-track">
						<div class="hl-progress-fill<?php echo esc_attr($bar_class); ?>"
							style="width: <?php echo esc_attr((string) $usage_pct); ?>%;"></div>
					</div>
					<div class="hl-credits-numbers">
						<div>
							<span><?php esc_html_e('Used', 'harislab-ai-moderation'); ?></span>
							<strong><?php echo esc_html(number_format_i18n($credits_used)); ?></strong>
						</div>
						<div>
							<span><?php esc_html_e('Remaining', 'harislab-ai-moderation'); ?></span>
							<strong
								class="hl-text-primary"><?php echo esc_html(number_format_i18n($credits_remaining)); ?></strong>
						</div>
						<div>
							<span><?php esc_html_e('Monthly Limit', 'harislab-ai-moderation'); ?></span>
							<strong><?php echo esc_html(number_format_i18n($monthly_credits)); ?></strong>
						</div>
					</div>

					<div class="hl-requests-breakdown">
						<span><?php esc_html_e('Total Requests:', 'harislab-ai-moderation'); ?>
							<strong><?php echo esc_html(number_format_i18n($total_requests)); ?></strong></span>
						<span><?php esc_html_e('Moderation:', 'harislab-ai-moderation'); ?>
							<strong><?php echo esc_html(number_format_i18n($mod_requests)); ?></strong></span>
						<span><?php esc_html_e('Translation:', 'harislab-ai-moderation'); ?>
							<strong><?php echo esc_html(number_format_i18n($trans_requests)); ?></strong></span>
					</div>
				</div>

				<div class="hl-usage-box">
					<div class="hl-usage-box-head">
						<h4><?php esc_html_e('Rate & Payload Limits', 'harislab-ai-moderation'); ?></h4>
					</div>
					<div class="hl-limits-grid">
						<div class="hl-limit-item">
							<span><?php esc_html_e('Text Rate Limit', 'harislab-ai-moderation'); ?></span>
							<strong><?php echo esc_html(number_format_i18n((int) ($limits['text_rpm'] ?? 0))); ?> /
								min</strong>
						</div>
						<div class="hl-limit-item">
							<span><?php esc_html_e('Image Rate Limit', 'harislab-ai-moderation'); ?></span>
							<strong><?php echo esc_html(number_format_i18n((int) ($limits['image_rpm'] ?? 0))); ?> /
								min</strong>
						</div>
						<div class="hl-limit-item">
							<span><?php esc_html_e('Max Batch Size', 'harislab-ai-moderation'); ?></span>
							<strong><?php echo esc_html(number_format_i18n((int) ($limits['max_batch_size'] ?? 0))); ?>
								items</strong>
						</div>
						<div class="hl-limit-item">
							<span><?php esc_html_e('Max Text Length', 'harislab-ai-moderation'); ?></span>
							<strong><?php echo esc_html(number_format_i18n((int) ($limits['max_text_chars'] ?? 0))); ?>
								chars</strong>
						</div>
						<div class="hl-limit-item">
							<span><?php esc_html_e('Max Image Size', 'harislab-ai-moderation'); ?></span>
							<strong><?php echo esc_html(number_format_i18n((int) ($limits['max_image_mb'] ?? 0))); ?>
								MB</strong>
						</div>
						<div class="hl-limit-item">
							<span><?php esc_html_e('Max API Keys', 'harislab-ai-moderation'); ?></span>
							<strong><?php echo esc_html(number_format_i18n((int) ($limits['max_api_keys'] ?? 0))); ?></strong>
						</div>
					</div>
				</div>
			</div>

			<?php if (!empty($features)): ?>
				<div class="hl-plan-features">
					<strong><?php esc_html_e('Included Plan Features:', 'harislab-ai-moderation'); ?></strong>
					<ul>
						<?php foreach ($features as $feat): ?>
							<li><?php echo self::icon('safe'); ?> <span><?php echo esc_html($feat); ?></span></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Render Tab 4: Overview & Moderation Logs.
	 */
	private function render_logs_tab()
	{
		$stats = HarisLab_Logger::get_stats();
		$current_page = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
		$per_page = isset($_GET['per_page']) ? absint($_GET['per_page']) : 20;
		if (!in_array($per_page, array(20, 50, 100, 200), true)) {
			$per_page = 20;
		}
		$range = isset($_GET['range']) ? intval($_GET['range']) : -1;
		if (!in_array($range, array(-1, 0, 7, 30, 90), true)) {
			$range = -1;
		}

		$log_data = HarisLab_Logger::get_paginated($current_page, $per_page, $range);
		$logs = $log_data['items'];
		$total_items = $log_data['total'];
		$total_pages = $log_data['pages'];
		if ($current_page > $total_pages) {
			$current_page = $total_pages;
		}

		$base_url = admin_url('admin.php?page=' . self::MENU_SLUG . '&tab=logs&per_page=' . $per_page . '&range=' . $range);
		?>
		<div class="hl-stats-grid hl-stats-grid-3">
			<div class="hl-stat-card">
				<span class="hl-stat-label"><?php esc_html_e('Total Scanned', 'harislab-ai-moderation'); ?></span>
				<strong class="hl-stat-value"><?php echo esc_html(number_format_i18n($stats['total'])); ?></strong>
			</div>
			<div class="hl-stat-card hl-stat-safe">
				<span class="hl-stat-label"><?php esc_html_e('Verified Safe', 'harislab-ai-moderation'); ?></span>
				<strong class="hl-stat-value"><?php echo esc_html(number_format_i18n($stats['safe'])); ?></strong>
			</div>
			<div class="hl-stat-card hl-stat-warn">
				<span class="hl-stat-label"><?php esc_html_e('Flagged Unsafe', 'harislab-ai-moderation'); ?></span>
				<strong class="hl-stat-value"><?php echo esc_html(number_format_i18n($stats['flagged'])); ?></strong>
			</div>
		</div>

		<div class="hl-stats-grid hl-stats-grid-time">
			<div class="hl-stat-card hl-stat-time">
				<span class="hl-stat-label"><?php esc_html_e('Today Blocked', 'harislab-ai-moderation'); ?></span>
				<strong class="hl-stat-value"><?php echo esc_html(number_format_i18n($stats['blocked_today'])); ?></strong>
			</div>
			<div class="hl-stat-card hl-stat-time">
				<span class="hl-stat-label"><?php esc_html_e('Last 7 Days Blocked', 'harislab-ai-moderation'); ?></span>
				<strong class="hl-stat-value"><?php echo esc_html(number_format_i18n($stats['blocked_7d'])); ?></strong>
			</div>
			<div class="hl-stat-card hl-stat-time">
				<span class="hl-stat-label"><?php esc_html_e('Last 30 Days Blocked', 'harislab-ai-moderation'); ?></span>
				<strong class="hl-stat-value"><?php echo esc_html(number_format_i18n($stats['blocked_30d'])); ?></strong>
			</div>
			<div class="hl-stat-card hl-stat-time">
				<span class="hl-stat-label"><?php esc_html_e('Last 90 Days Blocked', 'harislab-ai-moderation'); ?></span>
				<strong class="hl-stat-value"><?php echo esc_html(number_format_i18n($stats['blocked_90d'])); ?></strong>
			</div>
		</div>

		<section class="hl-card">
			<div class="hl-card-header-flex">
				<div>
					<h2><?php echo self::icon('activity'); ?>
						<?php esc_html_e('Moderation Activity Log', 'harislab-ai-moderation'); ?>
					</h2>
					<p><?php esc_html_e('Paginated moderation checks across comments, posts, and media uploads.', 'harislab-ai-moderation'); ?>
					</p>
				</div>
				<div class="hl-log-controls">
					<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="hl-log-filter-form">
						<input type="hidden" name="page" value="<?php echo esc_attr(self::MENU_SLUG); ?>" />
						<input type="hidden" name="tab" value="logs" />
						<select name="range" class="hl-select hl-select-compact" onchange="this.form.submit();"
							aria-label="<?php esc_attr_e('Timeframe', 'harislab-ai-moderation'); ?>">
							<option value="-1" <?php selected($range, -1); ?>>
								<?php esc_html_e('All Time', 'harislab-ai-moderation'); ?></option>
							<option value="0" <?php selected($range, 0); ?>>
								<?php esc_html_e('Today', 'harislab-ai-moderation'); ?></option>
							<option value="7" <?php selected($range, 7); ?>>
								<?php esc_html_e('Last 7 Days', 'harislab-ai-moderation'); ?></option>
							<option value="30" <?php selected($range, 30); ?>>
								<?php esc_html_e('Last 30 Days', 'harislab-ai-moderation'); ?></option>
							<option value="90" <?php selected($range, 90); ?>>
								<?php esc_html_e('Last 90 Days', 'harislab-ai-moderation'); ?></option>
						</select>
						<select name="per_page" class="hl-select hl-select-compact" onchange="this.form.submit();"
							aria-label="<?php esc_attr_e('Rows per page', 'harislab-ai-moderation'); ?>">
							<option value="20" <?php selected($per_page, 20); ?>>
								<?php esc_html_e('20 / page', 'harislab-ai-moderation'); ?></option>
							<option value="50" <?php selected($per_page, 50); ?>>
								<?php esc_html_e('50 / page', 'harislab-ai-moderation'); ?></option>
							<option value="100" <?php selected($per_page, 100); ?>>
								<?php esc_html_e('100 / page', 'harislab-ai-moderation'); ?></option>
							<option value="200" <?php selected($per_page, 200); ?>>
								<?php esc_html_e('200 / page', 'harislab-ai-moderation'); ?></option>
						</select>
					</form>

					<?php if ($stats['total'] > 0): ?>
						<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
							<input type="hidden" name="action" value="harislab_clear_logs" />
							<?php wp_nonce_field('harislab_clear_logs'); ?>
							<button type="submit" class="hl-btn hl-btn-secondary"
								onclick="return confirm('<?php esc_attr_e('Clear all moderation logs?', 'harislab-ai-moderation'); ?>');">
								<?php esc_html_e('Clear Logs', 'harislab-ai-moderation'); ?>
							</button>
						</form>
					<?php endif; ?>
				</div>
			</div>

			<?php if (empty($logs)): ?>
				<div class="hl-empty-state">
					<?php echo self::icon('shield-brand'); ?>
					<p><?php esc_html_e('No moderation events found for this timeframe.', 'harislab-ai-moderation'); ?>
					</p>
				</div>
			<?php else: ?>
				<div class="hl-table-wrap">
					<table class="hl-table">
						<thead>
							<tr>
								<th><?php esc_html_e('Type', 'harislab-ai-moderation'); ?></th>
								<th><?php esc_html_e('Content Excerpt', 'harislab-ai-moderation'); ?></th>
								<th><?php esc_html_e('Verdict', 'harislab-ai-moderation'); ?></th>
								<th><?php esc_html_e('Lang', 'harislab-ai-moderation'); ?></th>
								<th><?php esc_html_e('Images', 'harislab-ai-moderation'); ?></th>
								<th><?php esc_html_e('Action', 'harislab-ai-moderation'); ?></th>
								<th><?php esc_html_e('Date', 'harislab-ai-moderation'); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($logs as $row): ?>
								<tr>
									<td><span class="hl-type-pill"><?php echo esc_html(ucfirst($row['item_type'])); ?></span></td>
									<td class="hl-excerpt-cell"><?php echo esc_html($row['excerpt'] ? wp_unslash($row['excerpt']) : '-'); ?>
									</td>
									<td>
										<span
											class="harislab-badge <?php echo !empty($row['flagged']) ? 'harislab-badge-danger' : 'harislab-badge-safe'; ?>">
											<?php echo esc_html($row['verdict']); ?>
										</span>
									</td>
									<td><?php echo $row['detected_language'] ? esc_html(strtoupper($row['detected_language'])) : '-'; ?>
									</td>
									<td><?php echo (int) $row['images_scanned']; ?></td>
									<td><code><?php echo esc_html($row['action_taken']); ?></code></td>
									<td><?php echo esc_html($row['created_at']); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<?php
				$start_item = (($current_page - 1) * $per_page) + 1;
				$end_item = min($total_items, $current_page * $per_page);
				?>
				<div class="hl-pagination-bar">
					<span class="hl-pagination-info">
						<?php
						printf(
							/* translators: 1: start index, 2: end index, 3: total items */
							esc_html__('Showing %1$d-%2$d of %3$d entries', 'harislab-ai-moderation'),
							(int) $start_item,
							(int) $end_item,
							(int) $total_items
						);
						?>
					</span>
					<?php if ($total_pages > 1): ?>
						<div class="hl-pagination-links">
							<?php if ($current_page > 1): ?>
								<a class="hl-page-btn"
									href="<?php echo esc_url($base_url . '&paged=' . ($current_page - 1)); ?>">&laquo;
									<?php esc_html_e('Previous', 'harislab-ai-moderation'); ?></a>
							<?php endif; ?>

							<?php
							$start_p = max(1, $current_page - 2);
							$end_p = min($total_pages, $current_page + 2);
							for ($p = $start_p; $p <= $end_p; $p++):
								$active_cls = ($p === $current_page) ? ' is-current' : '';
								?>
								<a class="hl-page-btn<?php echo esc_attr($active_cls); ?>"
									href="<?php echo esc_url($base_url . '&paged=' . $p); ?>"><?php echo (int) $p; ?></a>
							<?php endfor; ?>

							<?php if ($current_page < $total_pages): ?>
								<a class="hl-page-btn"
									href="<?php echo esc_url($base_url . '&paged=' . ($current_page + 1)); ?>"><?php esc_html_e('Next', 'harislab-ai-moderation'); ?>
									&raquo;</a>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Fetch FAQs from remote JSON with 5-minute cache and local fallback.
	 *
	 * @return array<int, array{q: string, a: string}>
	 */
	private function get_faqs() {
		$default_faqs = array(
			array(
				'q' => __( 'How do I get my HarisLab Connect API key?', 'harislab-ai-moderation' ),
				'a' => __( 'Register or log in to HarisLab Connect, open the Moderation API Keys dashboard, click "Create API", give it a name, and paste the key into the API Setup tab.', 'harislab-ai-moderation' ),
			),
			array(
				'q' => __( 'Is my API key stored securely?', 'harislab-ai-moderation' ),
				'a' => __( 'Yes. Your key is encrypted using AES-256-GCM derived from your WordPress authentication salts before it is saved in the database, and it is never exposed to browsers.', 'harislab-ai-moderation' ),
			),
			array(
				'q' => __( 'Which languages are supported?', 'harislab-ai-moderation' ),
				'a' => __( 'HarisLab AI Moderation supports 100+ languages with automatic language detection across comments, post titles, excerpts, and body content.', 'harislab-ai-moderation' ),
			),
			array(
				'q' => __( 'What happens when a comment or post is flagged?', 'harislab-ai-moderation' ),
				'a' => __( 'In Category-Based mode (Recommended), flagged items are automatically routed into their matching safety category (such as Hate & Harassment, NSFW, Violence & Gore, Weapons & Drugs, Self-Harm, or Threats & Illegal Activity) or your chosen WordPress status.', 'harislab-ai-moderation' ),
			),
			array(
				'q' => __( 'What image formats and sizes are supported?', 'harislab-ai-moderation' ),
				'a' => __( 'Direct image scanning supports JPEG, PNG, and WEBP files up to 15 MB. Uploaded images are processed in memory by HarisLab Connect and are never stored.', 'harislab-ai-moderation' ),
			),
			array(
				'q' => __( 'Are edited comments and posts re-moderated?', 'harislab-ai-moderation' ),
				'a' => __( 'Yes. Whenever an existing comment or post is edited, HarisLab AI automatically re-scans the updated content and updates its status.', 'harislab-ai-moderation' ),
			),
		);

		$cached = get_transient( 'harislab_mod_faqs_cache' );
		if ( is_array( $cached ) && ! empty( $cached ) ) {
			return $cached;
		}

		$response = wp_remote_get(
			'https://connect.harislab.tech/data/wp-plugin-faqs.json',
			array(
				'timeout' => 5,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			$raw  = isset( $data['faqs'] ) && is_array( $data['faqs'] ) ? $data['faqs'] : ( is_array( $data ) ? $data : array() );
			$list = array();
			foreach ( $raw as $item ) {
				if ( ! empty( $item['q'] ) && ! empty( $item['a'] ) ) {
					$list[] = array(
						'q' => (string) $item['q'],
						'a' => (string) $item['a'],
					);
				}
			}
			if ( ! empty( $list ) ) {
				set_transient( 'harislab_mod_faqs_cache', $list, 5 * MINUTE_IN_SECONDS );
				return $list;
			}
		}

		return $default_faqs;
	}

	/**
	 * Render Tab 5: Help, Use Cases & FAQs.
	 */
	private function render_help_tab()
	{
		$faqs = $this->get_faqs();
		?>
		<div class="hl-grid-2" style="margin-bottom: 20px;">
			<section class="hl-card">
				<div class="hl-card-header-flex" style="margin-bottom: 0;">
					<div>
						<h2><?php echo self::icon('help'); ?>
							<?php esc_html_e('Need Help? Contact HarisLab Support', 'harislab-ai-moderation'); ?></h2>
						<p><?php esc_html_e('Have questions about API limits, billing, or custom moderation rules? Reach out to our support team directly.', 'harislab-ai-moderation'); ?>
						</p>
					</div>
					<a href="https://connect.harislab.tech/moderation/support" target="_blank" rel="noopener noreferrer"
						class="hl-btn hl-btn-primary">
						<span><?php esc_html_e('Contact Support', 'harislab-ai-moderation'); ?></span>
						<?php echo self::icon('external'); ?>
					</a>
				</div>
			</section>

			<section class="hl-card">
				<div class="hl-card-header-flex" style="margin-bottom: 0;">
					<div>
						<h2><?php echo self::icon('warn'); ?>
							<?php esc_html_e('Found a Bug or Unexpected Issue?', 'harislab-ai-moderation'); ?></h2>
						<p><?php esc_html_e('Help us improve HarisLab AI Moderation by reporting bugs, compatibility issues, or feature requests on GitHub.', 'harislab-ai-moderation'); ?>
						</p>
					</div>
					<a href="https://github.com/Haris16-code/harislab-ai-moderation-wp/issues" target="_blank" rel="noopener noreferrer"
						class="hl-btn hl-btn-secondary">
						<span><?php esc_html_e('Report an Issue', 'harislab-ai-moderation'); ?></span>
						<?php echo self::icon('external'); ?>
					</a>
				</div>
			</section>
		</div>

		<section class="hl-card" style="margin-bottom: 20px;">
			<div class="hl-card-header">
				<h2><?php echo self::icon('shield-brand'); ?>
					<?php esc_html_e('Use Cases & Key Features', 'harislab-ai-moderation'); ?></h2>
				<p><?php esc_html_e('Real-time AI moderation tailored for WordPress comments, posts, and uploaded images across 100+ languages.', 'harislab-ai-moderation'); ?>
				</p>
			</div>

			<div class="hl-usecases-grid">
				<div class="hl-usecase-card">
					<div class="hl-usecase-head">
						<span class="hl-feature-icon"><?php echo self::icon('comment'); ?></span>
						<h3><?php esc_html_e('Comments Use Cases', 'harislab-ai-moderation'); ?></h3>
					</div>
					<ul>
						<li><?php esc_html_e('Screen incoming comments in real time before they appear on your site.', 'harislab-ai-moderation'); ?>
						</li>
						<li><?php esc_html_e('Automatically sort unsafe comments into dedicated admin categories (Hate & Harassment, NSFW, Violence & Gore, etc.).', 'harislab-ai-moderation'); ?>
						</li>
						<li><?php esc_html_e('Block severe violations immediately via wp_die() before saving to the database.', 'harislab-ai-moderation'); ?>
						</li>
						<li><?php esc_html_e('Re-moderate edited comments and batch-scan existing unscanned comments.', 'harislab-ai-moderation'); ?>
						</li>
					</ul>
				</div>

				<div class="hl-usecase-card">
					<div class="hl-usecase-head">
						<span class="hl-feature-icon"><?php echo self::icon('post'); ?></span>
						<h3><?php esc_html_e('Posts Use Cases', 'harislab-ai-moderation'); ?></h3>
					</div>
					<ul>
						<li><?php esc_html_e('Hold new or edited posts as Pending, scan them, and auto-publish when safe.', 'harislab-ai-moderation'); ?>
						</li>
						<li><?php esc_html_e('Protect multi-author blogs, guest submissions, and community forums across 100+ languages.', 'harislab-ai-moderation'); ?>
						</li>
						<li><?php esc_html_e('Show instant, clear issue notices in both Block Editor (Gutenberg) and Classic Editor.', 'harislab-ai-moderation'); ?>
						</li>
						<li><?php esc_html_e('Filter and review flagged posts directly from the Posts list category bar.', 'harislab-ai-moderation'); ?>
						</li>
					</ul>
				</div>

				<div class="hl-usecase-card">
					<div class="hl-usecase-head">
						<span class="hl-feature-icon"><?php echo self::icon('image'); ?></span>
						<h3><?php esc_html_e('Image & Media Use Cases', 'harislab-ai-moderation'); ?></h3>
					</div>
					<ul>
						<li><?php esc_html_e('Scan featured images, attached media, and inline post images (JPEG, PNG, WEBP up to 15 MB).', 'harislab-ai-moderation'); ?>
						</li>
						<li><?php esc_html_e('Optionally block unsafe images immediately during Media Library uploads.', 'harislab-ai-moderation'); ?>
						</li>
						<li><?php esc_html_e('Images are analyzed in memory by HarisLab Connect and never stored externally.', 'harislab-ai-moderation'); ?>
						</li>
					</ul>
				</div>
			</div>
		</section>

		<section class="hl-card">
			<div class="hl-card-header">
				<h2><?php echo self::icon('help'); ?>
					<?php esc_html_e('Frequently Asked Questions (FAQs)', 'harislab-ai-moderation'); ?></h2>
				<p><?php esc_html_e('Quick answers to common setup and moderation questions.', 'harislab-ai-moderation'); ?>
				</p>
			</div>

			<div class="hl-faq-list">
				<?php foreach ($faqs as $faq): ?>
					<div class="hl-faq-item">
						<button type="button" class="hl-faq-trigger" aria-expanded="false">
							<span><?php echo esc_html($faq['q']); ?></span>
							<span class="hl-faq-icon" aria-hidden="true">+</span>
						</button>
						<div class="hl-faq-body">
							<div class="hl-faq-body-inner">
								<p><?php echo esc_html($faq['a']); ?></p>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	/**
	 * Dropdown options for unsafe comment categories.
	 *
	 * @param string $category_slug Optional custom category status slug.
	 * @return array
	 */
	private function unsafe_comment_options($category_slug = '')
	{
		$options = array();
		$statuses = HarisLab_API_Client::category_statuses();
		if ('' !== $category_slug && isset($statuses[$category_slug])) {
			/* translators: %s: Category name */
			$options[$category_slug] = sprintf(__('By Default - Move to %s', 'harislab-ai-moderation'), $statuses[$category_slug]);
		}

		$options['pending'] = __('Pending for review', 'harislab-ai-moderation');
		$options['spam'] = __('Spam', 'harislab-ai-moderation');
		$options['trash'] = __('Trash', 'harislab-ai-moderation');
		$options['block'] = __('Block immediately', 'harislab-ai-moderation');

		return $options;
	}

	/**
	 * Dropdown options for unsafe post categories.
	 *
	 * @param string $category_slug Optional custom category status slug.
	 * @return array
	 */
	private function unsafe_post_options($category_slug = '')
	{
		$options = array();
		$statuses = HarisLab_API_Client::category_statuses();
		if ('' !== $category_slug && isset($statuses[$category_slug])) {
			/* translators: %s: Category name */
			$options[$category_slug] = sprintf(__('By Default - Move to %s', 'harislab-ai-moderation'), $statuses[$category_slug]);
		}

		$options['pending'] = __('Keep as Pending review', 'harislab-ai-moderation');
		$options['draft'] = __('Save as Draft', 'harislab-ai-moderation');
		$options['trash'] = __('Move to Trash', 'harislab-ai-moderation');
		$options['block'] = __('Block immediately', 'harislab-ai-moderation');

		return $options;
	}
}
