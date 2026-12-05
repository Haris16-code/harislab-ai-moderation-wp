<?php
/**
 * Comment Moderation handler using HarisLab Connect API.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HarisLab_Comment_Moderator {

	/**
	 * Temporary per-request moderation result between preprocess_comment and comment_post.
	 *
	 * @var array|null
	 */
	private $last_result = null;

	/**
	 * Action resolved for the current comment.
	 *
	 * @var string
	 */
	private $last_action = 'default';

	/**
	 * Recursion guard to prevent infinite loops when updating comment status on edit.
	 *
	 * @var bool
	 */
	private static $is_updating = false;

	/**
	 * Track flagged category key for frontend redirect notice.
	 *
	 * @var string
	 */
	private $last_flagged_issue_key = '';

	public function __construct() {
		add_filter( 'preprocess_comment', array( $this, 'moderate_before_insert' ), 20 );
		add_filter( 'pre_comment_approved', array( $this, 'apply_comment_status' ), 99, 2 );
		add_action( 'comment_post', array( $this, 'save_comment_metadata' ), 10, 3 );
		add_filter( 'comment_post_redirect', array( $this, 'append_flagged_redirect_notice' ), 10, 2 );
		add_action( 'comment_form_top', array( $this, 'render_frontend_comment_notice' ) );
		add_action( 'edit_comment', array( $this, 'moderate_on_edit' ), 20, 2 );

		// Comments list table views, filtering, column & bulk action.
		add_filter( 'views_edit-comments', array( $this, 'add_category_views' ) );
		add_action( 'pre_get_comments', array( $this, 'filter_comments_by_category' ) );
		add_filter( 'manage_edit-comments_columns', array( $this, 'add_comment_column' ) );
		add_action( 'manage_comments_custom_column', array( $this, 'render_comment_column' ), 10, 2 );
		add_filter( 'bulk_actions-edit-comments', array( $this, 'register_bulk_action' ) );
		add_filter( 'handle_bulk_actions-edit-comments', array( $this, 'handle_bulk_action' ), 10, 3 );
	}

	/**
	 * Resolve the configured action for a moderation result.
	 *
	 * @param array $result   Normalized API result.
	 * @param array $settings Plugin settings.
	 * @return string One of: approve, pending, spam, trash, block, default.
	 */
	public static function determine_action( $result, $settings ) {
		$mode = isset( $settings['comment_decision_mode'] ) ? $settings['comment_decision_mode'] : 'flagged';

		if ( 'category' === $mode ) {
			if ( empty( $result['flagged'] ) ) {
				return 'approve';
			}

			$flagged_cats = HarisLab_API_Client::resolve_flagged_categories( $result );
			foreach ( $flagged_cats as $cat_key ) {
				$enabled_key = 'comment_cat_' . $cat_key . '_enabled';
				$action_key  = 'comment_cat_' . $cat_key;
				if ( ! empty( $settings[ $enabled_key ] ) ) {
					return isset( $settings[ $action_key ] ) ? $settings[ $action_key ] : 'pending';
				}
			}

			// All detected categories are disabled by the user.
			return 'default';
		}

		if ( ! empty( $result['flagged'] ) ) {
			return isset( $settings['comment_flagged_unsafe'] ) ? $settings['comment_flagged_unsafe'] : 'spam';
		}

		return isset( $settings['comment_flagged_safe'] ) ? $settings['comment_flagged_safe'] : 'approve';
	}

	/**
	 * Moderate incoming comment before it is saved to the database.
	 *
	 * @param array $commentdata Comment data.
	 * @return array
	 */
	public function moderate_before_insert( $commentdata ) {
		$this->last_result = null;
		$this->last_action = 'default';

		$settings = harislab_mod_get_settings();
		if ( empty( $settings['comment_enabled'] ) || ! HarisLab_Crypto::has_api_key() ) {
			return $commentdata;
		}

		if ( ! empty( $settings['comment_bypass_admin'] ) && current_user_can( 'manage_options' ) ) {
			return $commentdata;
		}

		// Skip pingbacks/trackbacks if content is empty.
		$content = isset( $commentdata['comment_content'] ) ? trim( wp_strip_all_tags( wp_unslash( (string) $commentdata['comment_content'] ) ) ) : '';
		if ( '' === $content ) {
			return $commentdata;
		}

		$client = new HarisLab_API_Client();
		$result = $client->moderate_text( $content );

		if ( is_wp_error( $result ) ) {
			HarisLab_Logger::log(
				array(
					'item_type'    => 'comment',
					'item_id'      => 0,
					'excerpt'      => $content,
					'verdict'      => 'API_ERROR: ' . $result->get_error_message(),
					'flagged'      => 0,
					'action_taken' => 'default',
				)
			);
			return $commentdata;
		}

		$action                       = self::determine_action( $result, $settings );
		$this->last_result            = $result;
		$this->last_action            = $action;
		$this->last_flagged_issue_key = ! empty( $result['flagged'] ) ? HarisLab_API_Client::resolve_category_key( $result ) : '';

		if ( 'block' === $action ) {
			$issue_label = HarisLab_API_Client::get_issue_label( $result );
			HarisLab_Logger::log(
				array(
					'item_type'         => 'comment',
					'item_id'           => 0,
					'excerpt'           => $content,
					'verdict'           => $result['verdict'],
					'flagged'           => $result['flagged'] ? 1 : 0,
					'categories'        => $result['categories'],
					'detected_language' => $result['detected_language'],
					'action_taken'      => 'block',
					'request_id'        => $result['id'],
				)
			);

			wp_die(
				sprintf(
					/* translators: %s: Detected safety issue */
					esc_html__( 'Your comment has been blocked because it contains %s. Please revise your comment to comply with our community guidelines.', 'harislab-ai-moderation' ),
					'<strong>' . esc_html( $issue_label ) . '</strong>'
				),
				esc_html__( 'Comment Blocked', 'harislab-ai-moderation' ),
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}

		return $commentdata;
	}

	/**
	 * Map the HarisLab action to WordPress comment approval status.
	 *
	 * @param int|string|WP_Error $approved    Current approval status.
	 * @param array               $commentdata Comment data.
	 * @return int|string|WP_Error
	 */
	public function apply_comment_status( $approved, $commentdata ) {
		if ( null === $this->last_result || 'default' === $this->last_action ) {
			return $approved;
		}

		$statuses = HarisLab_API_Client::category_statuses();
		if ( isset( $statuses[ $this->last_action ] ) ) {
			return $this->last_action;
		}

		switch ( $this->last_action ) {
			case 'approve':
				return 1;
			case 'pending':
				return 0;
			case 'spam':
				return 'spam';
			case 'trash':
				return 'trash';
			default:
				return $approved;
		}
	}

	/**
	 * Apply a resolved moderation status to an existing comment in the database.
	 *
	 * @param int    $comment_id Comment ID.
	 * @param string $action     Resolved action/status.
	 */
	public static function apply_existing_status( $comment_id, $action ) {
		$statuses = HarisLab_API_Client::category_statuses();
		if ( isset( $statuses[ $action ] ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$wpdb->comments,
				array( 'comment_approved' => $action ),
				array( 'comment_ID' => (int) $comment_id ),
				array( '%s' ),
				array( '%d' )
			);
			clean_comment_cache( $comment_id );
			return;
		}

		if ( 'approve' === $action ) {
			wp_set_comment_status( $comment_id, 'approve' );
		} elseif ( 'pending' === $action ) {
			wp_set_comment_status( $comment_id, 'hold' );
		} elseif ( 'spam' === $action ) {
			wp_set_comment_status( $comment_id, 'spam' );
		} elseif ( 'trash' === $action || 'block' === $action ) {
			wp_set_comment_status( $comment_id, 'trash' );
		}
	}

	/**
	 * Add HarisLab category filter links to the Comments admin filter bar.
	 *
	 * @param array $views Existing views (All, Mine, Pending, Approved, Spam, Trash).
	 * @return array
	 */
	public function add_category_views( $views ) {
		global $wpdb;

		$statuses = HarisLab_API_Client::category_statuses();
		$slugs    = array_keys( $statuses );
		$in_sql   = "'" . implode( "','", array_map( 'esc_sql', $slugs ) ) . "'";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows   = $wpdb->get_results( "SELECT comment_approved, COUNT(*) AS cnt FROM {$wpdb->comments} WHERE comment_approved IN ({$in_sql}) GROUP BY comment_approved", ARRAY_A );
		$counts = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$counts[ $row['comment_approved'] ] = (int) $row['cnt'];
			}
		}

		$current = isset( $_REQUEST['comment_status'] ) ? sanitize_key( $_REQUEST['comment_status'] ) : '';
		if ( isset( $statuses[ $current ] ) && isset( $views['all'] ) ) {
			$views['all'] = str_replace( array( ' class="current"', ' aria-current="page"' ), '', $views['all'] );
		}

		foreach ( $statuses as $slug => $label ) {
			$count = isset( $counts[ $slug ] ) ? $counts[ $slug ] : 0;
			$url   = add_query_arg( 'comment_status', $slug, admin_url( 'edit-comments.php' ) );
			$class = ( $current === $slug ) ? ' class="current" aria-current="page"' : '';

			$views[ $slug ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(<span class="harislab-cat-count">%d</span>)</span></a>',
				esc_url( $url ),
				$class,
				esc_html( $label ),
				$count
			);
		}

		return $views;
	}

	/**
	 * Filter the WordPress Comments list table when a HarisLab category view is selected.
	 *
	 * @param WP_Comment_Query $query Comment query instance.
	 */
	public function filter_comments_by_category( $query ) {
		if ( ! is_admin() ) {
			return;
		}

		$requested = isset( $_REQUEST['comment_status'] ) ? sanitize_key( $_REQUEST['comment_status'] ) : '';
		$statuses  = HarisLab_API_Client::category_statuses();
		if ( isset( $statuses[ $requested ] ) ) {
			$query->query_vars['status'] = $requested;
		}
	}

	/**
	 * Persist moderation metadata and log entry after comment insertion.
	 *
	 * @param int        $comment_id       Comment ID.
	 * @param int|string $comment_approved Approval status.
	 * @param array      $commentdata      Comment data.
	 */
	public function save_comment_metadata( $comment_id, $comment_approved, $commentdata ) {
		if ( null === $this->last_result ) {
			return;
		}

		$result = $this->last_result;
		update_comment_meta( $comment_id, '_harislab_verdict', sanitize_text_field( $result['verdict'] ) );
		update_comment_meta( $comment_id, '_harislab_flagged', $result['flagged'] ? '1' : '0' );
		update_comment_meta( $comment_id, '_harislab_categories', $result['categories'] );
		if ( ! empty( $result['detected_language'] ) ) {
			update_comment_meta( $comment_id, '_harislab_language', sanitize_text_field( $result['detected_language'] ) );
		}

		HarisLab_Logger::log(
			array(
				'item_type'         => 'comment',
				'item_id'           => $comment_id,
				'excerpt'           => isset( $commentdata['comment_content'] ) ? $commentdata['comment_content'] : '',
				'verdict'           => $result['verdict'],
				'flagged'           => $result['flagged'] ? 1 : 0,
				'categories'        => $result['categories'],
				'detected_language' => $result['detected_language'],
				'action_taken'      => $this->last_action,
				'request_id'        => $result['id'],
			)
		);

		$this->last_result = null;
		$this->last_action = 'default';
	}

	/**
	 * Append detected issue key to redirect URL when a submitted comment is held/categorized.
	 *
	 * @param string     $location Redirect URL.
	 * @param WP_Comment $comment  Comment object.
	 * @return string
	 */
	public function append_flagged_redirect_notice( $location, $comment ) {
		$settings = harislab_mod_get_settings();
		if ( ! empty( $settings['comment_show_banner'] ) && '' !== $this->last_flagged_issue_key && $comment && '1' !== (string) $comment->comment_approved ) {
			$location = preg_replace( '/#.*$/', '', $location );
			$location = add_query_arg( 'harislab_issue', $this->last_flagged_issue_key, $location ) . '#harislab-comment-notice';
		}
		$this->last_flagged_issue_key = '';
		return $location;
	}

	/**
	 * Render a professional notice above the frontend comment form and auto-scroll to it.
	 */
	public function render_frontend_comment_notice() {
		$settings = harislab_mod_get_settings();
		if ( empty( $settings['comment_show_banner'] ) || empty( $_GET['harislab_issue'] ) ) {
			return;
		}

		$issue_key   = sanitize_key( wp_unslash( $_GET['harislab_issue'] ) );
		$issue_label = HarisLab_API_Client::get_issue_label_by_key( $issue_key );
		$message     = sprintf(
			/* translators: %s: Detected safety issue */
			esc_html__( 'Your comment was blocked from publishing because it contains %s. Please revise your comment to comply with our community guidelines.', 'harislab-ai-moderation' ),
			'<strong>' . esc_html( $issue_label ) . '</strong>'
		);

		echo '<div id="harislab-comment-notice" class="harislab-frontend-notice" role="alert" style="padding:14px 18px;margin-bottom:18px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-size:14px;line-height:1.5;">' . wp_kses_post( $message ) . '</div>';
		echo '<script>(function(){function scrollToNotice(){var el=document.getElementById("harislab-comment-notice");if(el){el.scrollIntoView({behavior:"smooth",block:"center"});}}if(document.readyState==="complete"){setTimeout(scrollToNotice,80);}else{window.addEventListener("load",function(){setTimeout(scrollToNotice,80);});}})();</script>';
	}

	/**
	 * Re-moderate an existing comment whenever it is edited.
	 *
	 * @param int   $comment_id Comment ID.
	 * @param array $data       Updated comment data.
	 */
	public function moderate_on_edit( $comment_id, $data = array() ) {
		if ( self::$is_updating ) {
			return;
		}

		$settings = harislab_mod_get_settings();
		if ( empty( $settings['comment_enabled'] ) || ! HarisLab_Crypto::has_api_key() ) {
			return;
		}

		if ( ! empty( $settings['comment_bypass_admin'] ) && current_user_can( 'manage_options' ) ) {
			return;
		}

		$comment = get_comment( $comment_id );
		if ( ! $comment ) {
			return;
		}

		// Skip re-moderation if comment is currently being trashed or marked spam manually without content.
		if ( in_array( $comment->comment_approved, array( 'trash', 'post-trashed' ), true ) ) {
			return;
		}

		$raw_content = isset( $data['comment_content'] ) ? $data['comment_content'] : $comment->comment_content;
		$content     = trim( wp_strip_all_tags( (string) $raw_content ) );
		if ( '' === $content ) {
			return;
		}

		$client = new HarisLab_API_Client();
		$result = $client->moderate_text( $content );
		if ( is_wp_error( $result ) ) {
			HarisLab_Logger::log(
				array(
					'item_type'    => 'comment',
					'item_id'      => $comment_id,
					'excerpt'      => $content,
					'verdict'      => 'API_ERROR: ' . $result->get_error_message(),
					'flagged'      => 0,
					'action_taken' => 'default',
				)
			);
			return;
		}

		$action = self::determine_action( $result, $settings );

		update_comment_meta( $comment_id, '_harislab_verdict', sanitize_text_field( $result['verdict'] ) );
		update_comment_meta( $comment_id, '_harislab_flagged', $result['flagged'] ? '1' : '0' );
		update_comment_meta( $comment_id, '_harislab_categories', $result['categories'] );
		if ( ! empty( $result['detected_language'] ) ) {
			update_comment_meta( $comment_id, '_harislab_language', sanitize_text_field( $result['detected_language'] ) );
		}

		self::$is_updating = true;
		self::apply_existing_status( $comment_id, $action );
		self::$is_updating = false;

		HarisLab_Logger::log(
			array(
				'item_type'         => 'comment',
				'item_id'           => $comment_id,
				'excerpt'           => $content,
				'verdict'           => $result['verdict'],
				'flagged'           => $result['flagged'] ? 1 : 0,
				'categories'        => $result['categories'],
				'detected_language' => $result['detected_language'],
				'action_taken'      => $action,
				'request_id'        => $result['id'],
			)
		);
	}

	/**
	 * Add AI Verdict column to Comments list table.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function add_comment_column( $columns ) {
		$columns['harislab_verdict'] = __( 'HarisLab AI', 'harislab-ai-moderation' );
		return $columns;
	}

	/**
	 * Render AI Verdict column for each comment.
	 *
	 * @param string $column     Column name.
	 * @param int    $comment_id Comment ID.
	 */
	public function render_comment_column( $column, $comment_id ) {
		if ( 'harislab_verdict' !== $column ) {
			return;
		}

		$verdict = get_comment_meta( $comment_id, '_harislab_verdict', true );
		$flagged = get_comment_meta( $comment_id, '_harislab_flagged', true );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo HarisLab_Admin::render_status_badge( $verdict, $flagged );
	}

	/**
	 * Register bulk moderation action on Comments screen.
	 *
	 * @param array $actions Existing bulk actions.
	 * @return array
	 */
	public function register_bulk_action( $actions ) {
		$actions['harislab_bulk_moderate'] = __( 'Moderate with HarisLab AI', 'harislab-ai-moderation' );
		return $actions;
	}

	/**
	 * Handle bulk moderation via /v1/moderations/batch.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $doaction    Action name.
	 * @param array  $comment_ids Selected comment IDs.
	 * @return string
	 */
	public function handle_bulk_action( $redirect_to, $doaction, $comment_ids ) {
		if ( 'harislab_bulk_moderate' !== $doaction || empty( $comment_ids ) ) {
			return $redirect_to;
		}

		if ( ! HarisLab_Crypto::has_api_key() ) {
			return add_query_arg( 'harislab_bulk_error', 'no_key', $redirect_to );
		}

		$settings = harislab_mod_get_settings();
		$items    = array();
		$ids      = array();

		foreach ( $comment_ids as $cid ) {
			$comment = get_comment( $cid );
			if ( $comment ) {
				$items[] = wp_strip_all_tags( $comment->comment_content );
				$ids[]   = (int) $cid;
			}
		}

		if ( empty( $items ) ) {
			return $redirect_to;
		}

		$client  = new HarisLab_API_Client();
		$results = $client->moderate_batch( $items );
		if ( is_wp_error( $results ) ) {
			return add_query_arg( 'harislab_bulk_error', urlencode( $results->get_error_message() ), $redirect_to );
		}

		$count = 0;
		foreach ( $ids as $idx => $cid ) {
			if ( ! isset( $results[ $idx ] ) ) {
				continue;
			}
			$res    = $results[ $idx ];
			$action = self::determine_action( $res, $settings );

			update_comment_meta( $cid, '_harislab_verdict', sanitize_text_field( $res['verdict'] ) );
			update_comment_meta( $cid, '_harislab_flagged', $res['flagged'] ? '1' : '0' );
			update_comment_meta( $cid, '_harislab_categories', $res['categories'] );

			self::apply_existing_status( $cid, $action );

			HarisLab_Logger::log(
				array(
					'item_type'         => 'comment',
					'item_id'           => $cid,
					'excerpt'           => $items[ $idx ],
					'verdict'           => $res['verdict'],
					'flagged'           => $res['flagged'] ? 1 : 0,
					'categories'        => $res['categories'],
					'detected_language' => $res['detected_language'],
					'action_taken'      => $action,
					'request_id'        => $res['id'],
				)
			);
			$count++;
		}

		return add_query_arg( 'harislab_bulk_moderated', $count, $redirect_to );
	}
}
