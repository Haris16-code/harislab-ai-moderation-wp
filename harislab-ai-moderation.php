<?php
/**
 * Plugin Name:       HarisLab AI Moderation
 * Plugin URI:        https://connect.harislab.tech
 * Description:       Real-time AI comment, posts and image moderation across 100+ languages.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            HarisLab
 * Author URI:        https://connect.harislab.tech
 * License:           GPL-3.0
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       harislab-ai-moderation
 */

if (!defined('ABSPATH')) {
	exit;
}

define('HARISLAB_MOD_VERSION', '1.0.0');
define('HARISLAB_MOD_FILE', __FILE__);
define('HARISLAB_MOD_DIR', plugin_dir_path(__FILE__));
define('HARISLAB_MOD_URL', plugin_dir_url(__FILE__));

require_once HARISLAB_MOD_DIR . 'includes/class-crypto.php';
require_once HARISLAB_MOD_DIR . 'includes/class-logger.php';
require_once HARISLAB_MOD_DIR . 'includes/class-api-client.php';
require_once HARISLAB_MOD_DIR . 'includes/class-comment-moderator.php';
require_once HARISLAB_MOD_DIR . 'includes/class-post-moderator.php';
require_once HARISLAB_MOD_DIR . 'includes/class-admin.php';

/**
 * Default plugin settings.
 *
 * @return array
 */
function harislab_mod_default_settings()
{
	return array(
		// Comment Moderation
		'comment_enabled' => 1,
		'comment_bypass_admin' => 0,
		'comment_show_banner' => 1,
		'comment_decision_mode' => 'category',
		'comment_flagged_safe' => 'approve',
		'comment_flagged_unsafe' => 'spam',
		'comment_cat_hate_harassment_enabled' => 1,
		'comment_cat_hate_harassment' => 'hl_hate',
		'comment_cat_nsfw_enabled' => 1,
		'comment_cat_nsfw' => 'hl_nsfw',
		'comment_cat_violence_gore_enabled' => 1,
		'comment_cat_violence_gore' => 'hl_violence',
		'comment_cat_weapons_drugs_enabled' => 1,
		'comment_cat_weapons_drugs' => 'hl_weapons',
		'comment_cat_self_harm_enabled' => 1,
		'comment_cat_self_harm' => 'hl_self_harm',
		'comment_cat_threat_illegal_enabled' => 1,
		'comment_cat_threat_illegal' => 'hl_threat',

		// Post & Media Moderation
		'post_enabled' => 1,
		'post_types' => array('post'),
		'post_bypass_admin' => 0,
		'post_show_banner' => 1,
		'post_hold_pending' => 1,
		'post_scan_images' => 1,
		'post_scan_on_media_upload' => 0,
		'post_decision_mode' => 'category',
		'post_flagged_safe' => 'publish',
		'post_flagged_unsafe' => 'pending',
		'post_cat_hate_harassment_enabled' => 1,
		'post_cat_hate_harassment' => 'hl_hate',
		'post_cat_nsfw_enabled' => 1,
		'post_cat_nsfw' => 'hl_nsfw',
		'post_cat_violence_gore_enabled' => 1,
		'post_cat_violence_gore' => 'hl_violence',
		'post_cat_weapons_drugs_enabled' => 1,
		'post_cat_weapons_drugs' => 'hl_weapons',
		'post_cat_self_harm_enabled' => 1,
		'post_cat_self_harm' => 'hl_self_harm',
		'post_cat_threat_illegal_enabled' => 1,
		'post_cat_threat_illegal' => 'hl_threat',
	);
}

/**
 * Retrieve merged plugin settings.
 *
 * @return array
 */
function harislab_mod_get_settings()
{
	$saved = get_option('harislab_mod_settings', array());
	$defaults = harislab_mod_default_settings();
	if (!is_array($saved)) {
		$saved = array();
	}

	// One-time upgrade to v2 defaults: Category-based mode & custom category routing.
	if ((int) get_option('harislab_mod_schema_version', 1) < 2) {
		$saved['comment_decision_mode'] = 'category';
		$saved['post_decision_mode'] = 'category';
		$saved['comment_cat_hate_harassment'] = 'hl_hate';
		$saved['comment_cat_nsfw'] = 'hl_nsfw';
		$saved['comment_cat_violence_gore'] = 'hl_violence';
		$saved['comment_cat_weapons_drugs'] = 'hl_weapons';
		$saved['comment_cat_self_harm'] = 'hl_self_harm';
		$saved['comment_cat_threat_illegal'] = 'hl_threat';
		$saved['post_cat_hate_harassment'] = 'hl_hate';
		$saved['post_cat_nsfw'] = 'hl_nsfw';
		$saved['post_cat_violence_gore'] = 'hl_violence';
		$saved['post_cat_weapons_drugs'] = 'hl_weapons';
		$saved['post_cat_self_harm'] = 'hl_self_harm';
		$saved['post_cat_threat_illegal'] = 'hl_threat';
		update_option('harislab_mod_settings', wp_parse_args($saved, $defaults));
		update_option('harislab_mod_schema_version', 2);
	}

	return wp_parse_args($saved, $defaults);
}

/**
 * Plugin activation hook.
 */
function harislab_mod_activate()
{
	HarisLab_Logger::create_table();
	if (false === get_option('harislab_mod_settings', false)) {
		add_option('harislab_mod_settings', harislab_mod_default_settings());
	}
}
register_activation_hook(__FILE__, 'harislab_mod_activate');

/**
 * Initialize plugin components.
 */
function harislab_mod_init()
{
	new HarisLab_Comment_Moderator();
	new HarisLab_Post_Moderator();

	if (is_admin()) {
		new HarisLab_Admin();
		add_action('admin_init', 'harislab_mod_sync_existing_flagged_to_categories');
	}
}
add_action('plugins_loaded', 'harislab_mod_init');

/**
 * One-time migration: route any previously flagged comments/posts into their registered category status.
 */
function harislab_mod_sync_existing_flagged_to_categories()
{
	if ((int) get_option('harislab_mod_schema_version', 1) >= 3) {
		return;
	}

	$settings = harislab_mod_get_settings();
	$statuses = HarisLab_API_Client::category_statuses();

	// 1. Sync previously flagged comments.
	$flagged_comments = get_comments(
		array(
			'status' => array('approve', 'hold', 'spam'),
			'number' => 200,
			'meta_query' => array(
				array(
					'key' => '_harislab_flagged',
					'value' => '1',
				),
			),
		)
	);
	foreach ($flagged_comments as $c) {
		$verdict = get_comment_meta($c->comment_ID, '_harislab_verdict', true);
		$cats = get_comment_meta($c->comment_ID, '_harislab_categories', true);
		$action = HarisLab_Comment_Moderator::determine_action(
			array(
				'flagged' => true,
				'verdict' => $verdict,
				'categories' => is_array($cats) ? $cats : array(),
			),
			$settings
		);
		if (isset($statuses[$action])) {
			HarisLab_Comment_Moderator::apply_existing_status($c->comment_ID, $action);
		}
	}

	// 2. Sync previously flagged posts.
	$post_types = !empty($settings['post_types']) && is_array($settings['post_types']) ? $settings['post_types'] : array('post');
	$flagged_posts = get_posts(
		array(
			'post_type' => $post_types,
			'post_status' => array('publish', 'pending', 'draft'),
			'posts_per_page' => 200,
			'fields' => 'ids',
			'meta_query' => array(
				array(
					'key' => '_harislab_flagged',
					'value' => '1',
				),
			),
		)
	);
	foreach ($flagged_posts as $pid) {
		$verdict = get_post_meta($pid, '_harislab_verdict', true);
		$cats = get_post_meta($pid, '_harislab_categories', true);
		$action = HarisLab_Post_Moderator::determine_action(
			array(
				'flagged' => true,
				'verdict' => $verdict,
				'categories' => is_array($cats) ? $cats : array(),
			),
			$settings
		);
		if (isset($statuses[$action])) {
			wp_update_post(
				array(
					'ID' => $pid,
					'post_status' => $action,
				)
			);
		}
	}

	update_option('harislab_mod_schema_version', 3);
}
