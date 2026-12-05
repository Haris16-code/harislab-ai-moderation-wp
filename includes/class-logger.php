<?php
/**
 * Moderation activity logger and dashboard statistics.
 */

if (!defined('ABSPATH')) {
	exit;
}

class HarisLab_Logger
{

	/**
	 * Get the custom log table name.
	 *
	 * @return string
	 */
	public static function table_name()
	{
		global $wpdb;
		return $wpdb->prefix . 'harislab_moderation_logs';
	}

	/**
	 * Create the moderation log table on plugin activation.
	 */
	public static function create_table()
	{
		global $wpdb;

		$table_name = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			item_type varchar(32) NOT NULL DEFAULT 'comment',
			item_id bigint(20) unsigned NOT NULL DEFAULT 0,
			excerpt text NOT NULL,
			verdict varchar(64) NOT NULL DEFAULT 'SAFE',
			flagged tinyint(1) NOT NULL DEFAULT 0,
			categories text NULL,
			detected_language varchar(16) NULL,
			action_taken varchar(32) NOT NULL DEFAULT 'approve',
			images_scanned int(11) unsigned NOT NULL DEFAULT 0,
			request_id varchar(64) NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY item_type_id (item_type, item_id),
			KEY created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta($sql);
	}

	/**
	 * Insert a moderation log entry.
	 *
	 * @param array $data Log entry fields.
	 */
	public static function log($data)
	{
		global $wpdb;

		$table = self::table_name();
		// Ensure table exists if plugin was copied without re-activating.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
			self::create_table();
		}

		$defaults = array(
			'item_type' => 'comment',
			'item_id' => 0,
			'excerpt' => '',
			'verdict' => 'SAFE',
			'flagged' => 0,
			'categories' => array(),
			'detected_language' => '',
			'action_taken' => 'approve',
			'images_scanned' => 0,
			'request_id' => '',
		);

		$row = wp_parse_args($data, $defaults);

		$excerpt = wp_strip_all_tags( wp_unslash( (string) $row['excerpt'] ) );
		if (function_exists('mb_substr')) {
			$excerpt = mb_substr($excerpt, 0, 180);
		} else {
			$excerpt = substr($excerpt, 0, 180);
		}

		$item_type    = sanitize_key( $row['item_type'] );
		$item_id      = absint( $row['item_id'] );
		$verdict      = sanitize_text_field( $row['verdict'] );
		$action_taken = sanitize_key( $row['action_taken'] );

		$payload = array(
			'item_type'         => $item_type,
			'item_id'           => $item_id,
			'excerpt'           => $excerpt,
			'verdict'           => $verdict,
			'flagged'           => ! empty( $row['flagged'] ) ? 1 : 0,
			'categories'        => wp_json_encode( $row['categories'] ),
			'detected_language' => sanitize_text_field( $row['detected_language'] ),
			'action_taken'      => $action_taken,
			'images_scanned'    => absint( $row['images_scanned'] ),
			'request_id'        => sanitize_text_field( $row['request_id'] ),
			'created_at'        => current_time( 'mysql' ),
		);
		$formats = array( '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s' );

		// Prevent duplicate log rows when an existing post/comment is edited with the same verdict & status/action.
		if ( $item_id > 0 && in_array( $item_type, array( 'post', 'comment' ), true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$existing = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, verdict, action_taken FROM {$table} WHERE item_type = %s AND item_id = %d ORDER BY id DESC LIMIT 1",
					$item_type,
					$item_id
				),
				ARRAY_A
			);

			if ( is_array( $existing ) && $existing['verdict'] === $verdict && $existing['action_taken'] === $action_taken ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					$payload,
					array( 'id' => absint( $existing['id'] ) ),
					$formats,
					array( '%d' )
				);
				return;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $table, $payload, $formats );
	}

	/**
	 * Fetch paginated log entries with optional timeframe filter.
	 *
	 * @param int $page     1-based page number.
	 * @param int $per_page Rows per page (20, 50, 100, 200).
	 * @param int $days     -1 for all time, 0 for today, or 7/30/90.
	 * @return array{items: array, total: int, pages: int}
	 */
	public static function get_paginated($page = 1, $per_page = 20, $days = -1)
	{
		global $wpdb;
		$table = self::table_name();

		$empty = array(
			'items' => array(),
			'total' => 0,
			'pages' => 1,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
			return $empty;
		}

		$page = max(1, absint($page));
		$per_page = max(1, min(200, absint($per_page)));
		$offset = ($page - 1) * $per_page;

		$where_sql = '';
		$now_ts = current_time('timestamp');
		if (0 === (int) $days) {
			$today_start = gmdate('Y-m-d 00:00:00', $now_ts);
			$where_sql = $wpdb->prepare(' WHERE created_at >= %s', $today_start);
		} elseif (in_array((int) $days, array(7, 30, 90), true)) {
			$since = gmdate('Y-m-d H:i:s', $now_ts - ((int) $days * DAY_IN_SECONDS));
			$where_sql = $wpdb->prepare(' WHERE created_at >= %s', $since);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}{$where_sql}");
		$pages = max(1, (int) ceil($total / $per_page));

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$items = $wpdb->get_results(
			$wpdb->prepare("SELECT * FROM {$table}{$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset),
			ARRAY_A
		);

		return array(
			'items' => is_array($items) ? $items : array(),
			'total' => $total,
			'pages' => $pages,
		);
	}

	/**
	 * Compute summary statistics for the Overview tab.
	 *
	 * @return array
	 */
	public static function get_stats()
	{
		global $wpdb;
		$table = self::table_name();

		$empty = array(
			'total' => 0,
			'safe' => 0,
			'flagged' => 0,
			'blocked' => 0,
			'blocked_today' => 0,
			'blocked_7d' => 0,
			'blocked_30d' => 0,
			'blocked_90d' => 0,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
			return $empty;
		}

		$now_ts = current_time('timestamp');
		$today_start = gmdate('Y-m-d 00:00:00', $now_ts);
		$d7_start = gmdate('Y-m-d H:i:s', $now_ts - (7 * DAY_IN_SECONDS));
		$d30_start = gmdate('Y-m-d H:i:s', $now_ts - (30 * DAY_IN_SECONDS));
		$d90_start = gmdate('Y-m-d H:i:s', $now_ts - (90 * DAY_IN_SECONDS));

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS total,
					SUM(CASE WHEN flagged = 0 THEN 1 ELSE 0 END) AS safe,
					SUM(CASE WHEN flagged = 1 THEN 1 ELSE 0 END) AS flagged,
					SUM(CASE WHEN action_taken = 'block' THEN 1 ELSE 0 END) AS blocked,
					SUM(CASE WHEN flagged = 1 AND created_at >= %s THEN 1 ELSE 0 END) AS blocked_today,
					SUM(CASE WHEN flagged = 1 AND created_at >= %s THEN 1 ELSE 0 END) AS blocked_7d,
					SUM(CASE WHEN flagged = 1 AND created_at >= %s THEN 1 ELSE 0 END) AS blocked_30d,
					SUM(CASE WHEN flagged = 1 AND created_at >= %s THEN 1 ELSE 0 END) AS blocked_90d
				FROM {$table}",
				$today_start,
				$d7_start,
				$d30_start,
				$d90_start
			),
			ARRAY_A
		);

		if (!is_array($row)) {
			return $empty;
		}

		return array(
			'total' => absint($row['total']),
			'safe' => absint($row['safe']),
			'flagged' => absint($row['flagged']),
			'blocked' => absint($row['blocked']),
			'blocked_today' => absint($row['blocked_today']),
			'blocked_7d' => absint($row['blocked_7d']),
			'blocked_30d' => absint($row['blocked_30d']),
			'blocked_90d' => absint($row['blocked_90d']),
		);
	}

	/**
	 * Clear all moderation logs.
	 */
	public static function clear()
	{
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query("TRUNCATE TABLE {$table}");
	}
}
