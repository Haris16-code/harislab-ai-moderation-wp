<?php
/**
 * Post & Media Moderation handler using HarisLab Connect API.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HarisLab_Post_Moderator {

	/**
	 * Recursion guard to prevent infinite loops when updating post status.
	 *
	 * @var bool
	 */
	private static $is_updating = false;

	/**
	 * Track whether the current save was held as pending for moderation.
	 *
	 * @var array
	 */
	private $held_post_titles = array();

	public function __construct() {
		add_action( 'init', array( $this, 'register_category_statuses' ) );
		add_filter( 'wp_insert_post_data', array( $this, 'hold_post_as_pending' ), 20, 2 );
		add_action( 'save_post', array( $this, 'moderate_on_save' ), 30, 3 );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'scan_media_upload' ) );

		// Admin UI integrations: meta box, list columns, bulk action, notices.
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'admin_notices', array( $this, 'render_admin_notices' ) );
		add_action( 'wp_ajax_harislab_rescan_post', array( $this, 'ajax_rescan_post' ) );
		add_action( 'wp_ajax_harislab_get_post_notice', array( $this, 'ajax_get_post_notice' ) );

		$settings   = harislab_mod_get_settings();
		$post_types = ! empty( $settings['post_types'] ) && is_array( $settings['post_types'] ) ? $settings['post_types'] : array( 'post' );
		foreach ( $post_types as $pt ) {
			add_filter( "views_edit-{$pt}", array( $this, 'add_category_views' ) );
			add_filter( "manage_{$pt}_posts_columns", array( $this, 'add_post_column' ) );
			add_action( "manage_{$pt}_posts_custom_column", array( $this, 'render_post_column' ), 10, 2 );
			add_filter( "bulk_actions-edit-{$pt}", array( $this, 'register_bulk_action' ) );
			add_filter( "handle_bulk_actions-edit-{$pt}", array( $this, 'handle_bulk_action' ), 10, 3 );
		}
	}

	/**
	 * Determine if a post should be moderated.
	 *
	 * @param string $post_type Post type slug.
	 * @return bool
	 */
	private function should_moderate_post_type( $post_type ) {
		$settings = harislab_mod_get_settings();
		if ( empty( $settings['post_enabled'] ) || ! HarisLab_Crypto::has_api_key() ) {
			return false;
		}
		if ( ! empty( $settings['post_bypass_admin'] ) && current_user_can( 'manage_options' ) ) {
			return false;
		}
		$allowed = ! empty( $settings['post_types'] ) && is_array( $settings['post_types'] ) ? $settings['post_types'] : array( 'post' );
		return false === array_search( $post_type, $allowed, true ) ? false : true;
	}

	/**
	 * Register custom WordPress post statuses for each HarisLab safety category.
	 */
	public function register_category_statuses() {
		foreach ( HarisLab_API_Client::category_statuses() as $slug => $label ) {
			register_post_status(
				$slug,
				array(
					'label'                     => $label,
					'public'                    => false,
					'exclude_from_search'       => true,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
					// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralSingular, WordPress.WP.I18n.NonSingularStringLiteralPlural
					'label_count'               => _n_noop(
						$label . ' <span class="count">(%s)</span>',
						$label . ' <span class="count">(%s)</span>',
						'harislab-ai-moderation'
					),
				)
			);
		}
	}

	/**
	 * Always display all 6 HarisLab category views in the Posts list filter bar, even at count 0.
	 *
	 * @param array $views Existing views.
	 * @return array
	 */
	public function add_category_views( $views ) {
		$screen    = get_current_screen();
		$post_type = ( $screen && ! empty( $screen->post_type ) ) ? $screen->post_type : 'post';
		$counts    = wp_count_posts( $post_type );
		$current   = isset( $_GET['post_status'] ) ? sanitize_key( $_GET['post_status'] ) : '';

		foreach ( HarisLab_API_Client::category_statuses() as $slug => $label ) {
			$count = isset( $counts->$slug ) ? (int) $counts->$slug : 0;
			$url   = add_query_arg(
				array(
					'post_type'   => $post_type,
					'post_status' => $slug,
				),
				admin_url( 'edit.php' )
			);
			$class = ( $current === $slug ) ? ' class="current" aria-current="page"' : '';

			$views[ $slug ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( $url ),
				$class,
				esc_html( $label ),
				$count
			);
		}

		return $views;
	}

	/**
	 * Resolve configured post action for a moderation result.
	 *
	 * @param array $result   Normalized API result.
	 * @param array $settings Plugin settings.
	 * @return string One of: publish, pending, draft, trash, block, default.
	 */
	public static function determine_action( $result, $settings ) {
		$mode = isset( $settings['post_decision_mode'] ) ? $settings['post_decision_mode'] : 'flagged';

		if ( 'category' === $mode ) {
			if ( empty( $result['flagged'] ) ) {
				return 'publish';
			}

			$flagged_cats = HarisLab_API_Client::resolve_flagged_categories( $result );
			foreach ( $flagged_cats as $cat_key ) {
				$enabled_key = 'post_cat_' . $cat_key . '_enabled';
				$action_key  = 'post_cat_' . $cat_key;
				if ( ! empty( $settings[ $enabled_key ] ) ) {
					return isset( $settings[ $action_key ] ) ? $settings[ $action_key ] : 'pending';
				}
			}

			// All detected categories are disabled by the user.
			return 'default';
		}

		if ( ! empty( $result['flagged'] ) ) {
			return isset( $settings['post_flagged_unsafe'] ) ? $settings['post_flagged_unsafe'] : 'pending';
		}

		return isset( $settings['post_flagged_safe'] ) ? $settings['post_flagged_safe'] : 'publish';
	}

	/**
	 * Hold newly published posts as 'pending' before DB write so AI moderation can gate publication.
	 *
	 * @param array $data    Slashed post data.
	 * @param array $postarr Raw post array.
	 * @return array
	 */
	public function hold_post_as_pending( $data, $postarr ) {
		if ( self::$is_updating ) {
			return $data;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return $data;
		}

		$post_type = isset( $data['post_type'] ) ? $data['post_type'] : '';
		if ( ! $this->should_moderate_post_type( $post_type ) ) {
			return $data;
		}

		$status = isset( $data['post_status'] ) ? $data['post_status'] : '';
		if ( in_array( $status, array( 'auto-draft', 'inherit', 'trash' ), true ) ) {
			return $data;
		}

		$settings = harislab_mod_get_settings();
		if ( ! empty( $settings['post_hold_pending'] ) && 'publish' === $status ) {
			$data['post_status']                               = 'pending';
			$this->held_post_titles[ (string) $data['post_title'] ] = true;
		}

		return $data;
	}

	/**
	 * Run AI moderation when a post is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an existing post being updated.
	 */
	/**
	 * Track post IDs already moderated in the current PHP request.
	 *
	 * @var array
	 */
	private static $moderated_in_request = array();

	public function moderate_on_save( $post_id, $post, $update ) {
		if ( self::$is_updating || isset( self::$moderated_in_request[ $post_id ] ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! $post instanceof WP_Post || ! $this->should_moderate_post_type( $post->post_type ) ) {
			return;
		}

		if ( in_array( $post->post_status, array( 'auto-draft', 'inherit', 'trash' ), true ) ) {
			return;
		}

		self::$moderated_in_request[ $post_id ] = true;
		$this->moderate_post( $post_id );
	}

	/**
	 * Collect local image paths and external image URLs associated with a post.
	 *
	 * @param WP_Post $post Post object.
	 * @return array{local: array, external: array}
	 */
	private function collect_post_images( $post ) {
		$local    = array();
		$external = array();
		$seen_ids = array();

		// 1. Featured image.
		$thumb_id = get_post_thumbnail_id( $post->ID );
		if ( $thumb_id ) {
			$path = get_attached_file( $thumb_id );
			if ( $path && file_exists( $path ) ) {
				$local[ $thumb_id ] = array(
					'path' => $path,
					'alt'  => get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ),
				);
				$seen_ids[ $thumb_id ] = true;
			}
		}

		// 2. Attached media images.
		$attachments = get_attached_media( 'image', $post->ID );
		if ( ! empty( $attachments ) ) {
			foreach ( $attachments as $att ) {
				if ( isset( $seen_ids[ $att->ID ] ) ) {
					continue;
				}
				$path = get_attached_file( $att->ID );
				if ( $path && file_exists( $path ) ) {
					$local[ $att->ID ] = array(
						'path' => $path,
						'alt'  => get_post_meta( $att->ID, '_wp_attachment_image_alt', true ),
					);
					$seen_ids[ $att->ID ] = true;
				}
			}
		}

		// 3. Inline <img> tags in post_content.
		if ( preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $matches ) ) {
			$upload_dir = wp_upload_dir();
			foreach ( $matches[1] as $src ) {
				$att_id = attachment_url_to_postid( $src );
				if ( $att_id && ! isset( $seen_ids[ $att_id ] ) ) {
					$path = get_attached_file( $att_id );
					if ( $path && file_exists( $path ) ) {
						$local[ $att_id ]     = array(
							'path' => $path,
							'alt'  => get_post_meta( $att_id, '_wp_attachment_image_alt', true ),
						);
						$seen_ids[ $att_id ] = true;
						continue;
					}
				}

				if ( ! empty( $upload_dir['baseurl'] ) && 0 === strpos( $src, $upload_dir['baseurl'] ) ) {
					$rel  = substr( $src, strlen( $upload_dir['baseurl'] ) );
					$path = $upload_dir['basedir'] . $rel;
					if ( file_exists( $path ) ) {
						$local[] = array(
							'path' => $path,
							'alt'  => '',
						);
						continue;
					}
				}

				if ( filter_var( $src, FILTER_VALIDATE_URL ) ) {
					$external[] = $src;
				}
			}
		}

		return array(
			'local'    => array_values( $local ),
			'external' => array_unique( $external ),
		);
	}

	/**
	 * Split text into chunks of at most $max_chars characters, preferring whitespace boundaries.
	 *
	 * @param string $text      Full text content.
	 * @param int    $max_chars Maximum characters per chunk.
	 * @return array<string>
	 */
	public static function split_text_into_chunks( $text, $max_chars ) {
		$text      = trim( (string) $text );
		$max_chars = max( 100, absint( $max_chars ) );
		if ( '' === $text ) {
			return array();
		}

		$use_mb = function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) && function_exists( 'mb_strrpos' );
		$len    = $use_mb ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		if ( $len <= $max_chars ) {
			return array( $text );
		}

		$chunks = array();
		$offset = 0;

		while ( $offset < $len ) {
			$remaining = $len - $offset;
			if ( $remaining <= $max_chars ) {
				$chunk = $use_mb ? mb_substr( $text, $offset, $remaining, 'UTF-8' ) : substr( $text, $offset, $remaining );
				$chunk = trim( $chunk );
				if ( '' !== $chunk ) {
					$chunks[] = $chunk;
				}
				break;
			}

			$slice = $use_mb ? mb_substr( $text, $offset, $max_chars, 'UTF-8' ) : substr( $text, $offset, $max_chars );

			// Try breaking at paragraph, newline, or space boundary in the second half of the slice.
			$break_pos = false;
			foreach ( array( "\n\n", "\n", ' ' ) as $sep ) {
				$pos = $use_mb ? mb_strrpos( $slice, $sep, 0, 'UTF-8' ) : strrpos( $slice, $sep );
				if ( false !== $pos && $pos > (int) ( $max_chars * 0.5 ) ) {
					$break_pos = $pos;
					break;
				}
			}

			if ( false !== $break_pos ) {
				$piece = $use_mb ? mb_substr( $slice, 0, $break_pos, 'UTF-8' ) : substr( $slice, 0, $break_pos );
				$step  = $break_pos + 1;
			} else {
				$piece = $slice;
				$step  = $max_chars;
			}

			$piece = trim( $piece );
			if ( '' !== $piece ) {
				$chunks[] = $piece;
			}
			$offset += $step;
		}

		return $chunks;
	}

	/**
	 * Moderate a post's text (plan-aware chunking) and images (only if text is SAFE), then update status and metadata.
	 *
	 * @param int $post_id Post ID.
	 * @return array|WP_Error
	 */
	public function moderate_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'harislab_invalid_post', __( 'Post not found.', 'harislab-ai-moderation' ) );
		}

		$settings = harislab_mod_get_settings();
		$client   = new HarisLab_API_Client();

		$title_text   = trim( html_entity_decode( wp_strip_all_tags( (string) $post->post_title ), ENT_QUOTES, 'UTF-8' ) );
		$excerpt_text = trim( html_entity_decode( wp_strip_all_tags( (string) $post->post_excerpt ), ENT_QUOTES, 'UTF-8' ) );
		$body_text    = trim( html_entity_decode( wp_strip_all_tags( (string) $post->post_content ), ENT_QUOTES, 'UTF-8' ) );

		$text_sections = array_values(
			array_filter(
				array( $title_text, $excerpt_text, $body_text ),
				function ( $s ) {
					return '' !== $s;
				}
			)
		);
		$combined_text = implode( "\n\n", $text_sections );

		$final_result   = null;
		$images_scanned = 0;

		// 1. Moderate Title, Excerpt & Content as separate items (using /v1/moderations/batch when > 1 item).
		if ( ! empty( $text_sections ) ) {
			$limits         = $client->get_plan_limits();
			$max_text_chars = $limits['max_text_chars'];
			$max_batch_size = $limits['max_batch_size'];

			$text_items = array();
			foreach ( $text_sections as $section ) {
				foreach ( self::split_text_into_chunks( $section, $max_text_chars ) as $chunk ) {
					$text_items[] = $chunk;
				}
			}

			if ( 1 === count( $text_items ) ) {
				$text_res = $client->moderate_text( $text_items[0] );
				if ( is_wp_error( $text_res ) ) {
					HarisLab_Logger::log(
						array(
							'item_type'    => 'post',
							'item_id'      => $post_id,
							'excerpt'      => $post->post_title,
							'verdict'      => 'API_ERROR: ' . $text_res->get_error_message(),
							'flagged'      => 0,
							'action_taken' => 'default',
						)
					);
					return $text_res;
				}
				$final_result = $text_res;
			} else {
				$batch_groups = array_chunk( $text_items, $max_batch_size );

				foreach ( $batch_groups as $group ) {
					$batch_results = $client->moderate_batch( $group, '', $max_batch_size );
					if ( is_wp_error( $batch_results ) ) {
						HarisLab_Logger::log(
							array(
								'item_type'    => 'post',
								'item_id'      => $post_id,
								'excerpt'      => $post->post_title,
								'verdict'      => 'API_ERROR: ' . $batch_results->get_error_message(),
								'flagged'      => 0,
								'action_taken' => 'default',
							)
						);
						return $batch_results;
					}

					foreach ( $batch_results as $chunk_res ) {
						$final_result = $chunk_res;
						// Fail-fast: if Title, Excerpt, or any Content chunk is flagged, block the whole post & skip images.
						if ( ! empty( $chunk_res['flagged'] ) ) {
							break 2;
						}
					}
				}
			}
		}

		// 2. Only scan images if text is SAFE (or empty). If text was flagged, skip image scanning.
		if ( ! empty( $settings['post_scan_images'] ) && ( null === $final_result || empty( $final_result['flagged'] ) ) ) {
			$images = $this->collect_post_images( $post );

			foreach ( $images['local'] as $img ) {
				$img_res = $client->moderate_upload( $img['path'], (string) $img['alt'], true );
				if ( ! is_wp_error( $img_res ) ) {
					$images_scanned++;
					if ( null === $final_result || ( ! empty( $img_res['flagged'] ) && empty( $final_result['flagged'] ) ) ) {
						$final_result = $img_res;
					}
					if ( ! empty( $img_res['flagged'] ) ) {
						break;
					}
				}
			}

			if ( ( null === $final_result || empty( $final_result['flagged'] ) ) && ! empty( $images['external'] ) ) {
				$batch_items = array();
				foreach ( $images['external'] as $url ) {
					$batch_items[] = array(
						'text'      => $post->post_title,
						'image_url' => $url,
					);
				}
				$ext_results = $client->moderate_batch( $batch_items );
				if ( ! is_wp_error( $ext_results ) ) {
					foreach ( $ext_results as $ext_res ) {
						$images_scanned++;
						if ( null === $final_result || ( ! empty( $ext_res['flagged'] ) && empty( $final_result['flagged'] ) ) ) {
							$final_result = $ext_res;
						}
						if ( ! empty( $ext_res['flagged'] ) ) {
							break;
						}
					}
				}
			}
		}

		if ( null === $final_result ) {
			$final_result = HarisLab_API_Client::normalize_result(
				array(
					'flagged' => false,
					'verdict' => 'SAFE',
				)
			);
		}

		$action = self::determine_action( $final_result, $settings );

		update_post_meta( $post_id, '_harislab_verdict', sanitize_text_field( $final_result['verdict'] ) );
		update_post_meta( $post_id, '_harislab_flagged', $final_result['flagged'] ? '1' : '0' );
		update_post_meta( $post_id, '_harislab_categories', $final_result['categories'] );
		update_post_meta( $post_id, '_harislab_images_scanned', $images_scanned );
		update_post_meta( $post_id, '_harislab_last_scan', current_time( 'mysql' ) );
		if ( ! empty( $final_result['detected_language'] ) ) {
			update_post_meta( $post_id, '_harislab_language', sanitize_text_field( $final_result['detected_language'] ) );
		}

		HarisLab_Logger::log(
			array(
				'item_type'         => 'post',
				'item_id'           => $post_id,
				'excerpt'           => $post->post_title ? $post->post_title : $combined_text,
				'verdict'           => $final_result['verdict'],
				'flagged'           => $final_result['flagged'] ? 1 : 0,
				'categories'        => $final_result['categories'],
				'detected_language' => $final_result['detected_language'],
				'action_taken'      => $action,
				'images_scanned'    => $images_scanned,
				'request_id'        => $final_result['id'],
			)
		);

		$statuses      = HarisLab_API_Client::category_statuses();
		$target_status = null;

		if ( isset( $statuses[ $action ] ) ) {
			$target_status = $action;
		} else {
			switch ( $action ) {
				case 'publish':
					$target_status = 'publish';
					break;
				case 'pending':
					$target_status = 'pending';
					break;
				case 'draft':
					$target_status = 'draft';
					break;
				case 'trash':
					$target_status = 'trash';
					break;
				case 'block':
					$target_status = 'draft';
					break;
			}
		}

		if ( ! empty( $settings['post_show_banner'] ) && ! empty( $final_result['flagged'] ) && 'publish' !== $target_status ) {
			$issue_label = HarisLab_API_Client::get_issue_label( $final_result );
			set_transient(
				'harislab_post_blocked_notice_' . get_current_user_id(),
				sprintf(
					/* translators: %s: Detected safety issue */
					__( 'Your post could not be published because it contains %s. Please revise the content and try again.', 'harislab-ai-moderation' ),
					$issue_label
				),
				60
			);
		}

		if ( null !== $target_status && $post->post_status !== $target_status ) {
			self::$is_updating = true;
			if ( 'trash' === $target_status ) {
				wp_trash_post( $post_id );
			} else {
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => $target_status,
					)
				);
			}
			self::$is_updating = false;
		}

		return array(
			'result'         => $final_result,
			'action'         => $action,
			'target_status'  => $target_status ? $target_status : $post->post_status,
			'images_scanned' => $images_scanned,
		);
	}

	/**
	 * Optionally scan every uploaded image file before it enters the Media Library.
	 *
	 * @param array $file Upload file array from wp_handle_upload_prefilter.
	 * @return array
	 */
	public function scan_media_upload( $file ) {
		$settings = harislab_mod_get_settings();
		if ( empty( $settings['post_enabled'] ) || empty( $settings['post_scan_on_media_upload'] ) || ! HarisLab_Crypto::has_api_key() ) {
			return $file;
		}

		if ( empty( $file['tmp_name'] ) || empty( $file['type'] ) ) {
			return $file;
		}

		if ( ! in_array( $file['type'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return $file;
		}

		$client = new HarisLab_API_Client();
		$res    = $client->moderate_upload( $file['tmp_name'], isset( $file['name'] ) ? $file['name'] : '' );
		if ( is_wp_error( $res ) ) {
			return $file;
		}

		HarisLab_Logger::log(
			array(
				'item_type'      => 'media',
				'item_id'        => 0,
				'excerpt'        => isset( $file['name'] ) ? $file['name'] : 'upload',
				'verdict'        => $res['verdict'],
				'flagged'        => $res['flagged'] ? 1 : 0,
				'categories'     => $res['categories'],
				'action_taken'   => ! empty( $res['flagged'] ) ? 'block' : 'approve',
				'images_scanned' => 1,
				'request_id'     => $res['id'],
			)
		);

		if ( ! empty( $res['flagged'] ) ) {
			$file['error'] = sprintf(
				/* translators: %s: HarisLab verdict */
				__( 'Image upload blocked by HarisLab AI Moderation (%s).', 'harislab-ai-moderation' ),
				$res['verdict']
			);
		}

		return $file;
	}

	/**
	 * Display admin notice if a post was blocked.
	 */
	public function render_admin_notices() {
		$settings = harislab_mod_get_settings();
		$key      = 'harislab_post_blocked_notice_' . get_current_user_id();
		$notice   = get_transient( $key );
		if ( $notice ) {
			delete_transient( $key );
			if ( ! empty( $settings['post_show_banner'] ) ) {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $notice ) . '</p></div>';
			}
		}
	}

	/**
	 * AJAX endpoint for Gutenberg Block Editor to fetch blocked post notices after REST save.
	 */
	public function ajax_get_post_notice() {
		check_ajax_referer( 'harislab_admin_ajax', 'nonce' );
		$settings = harislab_mod_get_settings();
		if ( empty( $settings['post_show_banner'] ) ) {
			wp_send_json_success( array( 'blocked' => false ) );
		}
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_success( array( 'blocked' => false ) );
		}

		$key    = 'harislab_post_blocked_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( $notice ) {
			delete_transient( $key );
			wp_send_json_success(
				array(
					'blocked' => true,
					'message' => $notice,
				)
			);
		}

		$flagged = get_post_meta( $post_id, '_harislab_flagged', true );
		$post    = get_post( $post_id );
		if ( '1' === $flagged && $post && 'publish' !== $post->post_status ) {
			$verdict     = get_post_meta( $post_id, '_harislab_verdict', true );
			$cats        = get_post_meta( $post_id, '_harislab_categories', true );
			$issue_label = HarisLab_API_Client::get_issue_label(
				array(
					'flagged'    => true,
					'verdict'    => $verdict,
					'categories' => is_array( $cats ) ? $cats : array(),
				)
			);
			wp_send_json_success(
				array(
					'blocked' => true,
					'message' => sprintf(
						/* translators: %s: Detected safety issue */
						__( 'Your post could not be published because it contains %s. Please revise the content and try again.', 'harislab-ai-moderation' ),
						$issue_label
					),
				)
			);
		}

		wp_send_json_success( array( 'blocked' => false ) );
	}

	/**
	 * Register meta box on moderated post types.
	 */
	public function register_meta_box() {
		$settings   = harislab_mod_get_settings();
		$post_types = ! empty( $settings['post_types'] ) && is_array( $settings['post_types'] ) ? $settings['post_types'] : array( 'post' );

		add_meta_box(
			'harislab_post_moderation_box',
			__( 'HarisLab AI Moderation', 'harislab-ai-moderation' ),
			array( $this, 'render_meta_box' ),
			$post_types,
			'side',
			'high'
		);
	}

	/**
	 * Render post editor meta box.
	 *
	 * @param WP_Post $post Current post.
	 */
	public function render_meta_box( $post ) {
		$verdict        = get_post_meta( $post->ID, '_harislab_verdict', true );
		$flagged        = get_post_meta( $post->ID, '_harislab_flagged', true );
		$lang           = get_post_meta( $post->ID, '_harislab_language', true );
		$images_scanned = (int) get_post_meta( $post->ID, '_harislab_images_scanned', true );
		$last_scan      = get_post_meta( $post->ID, '_harislab_last_scan', true );

		echo '<div class="harislab-metabox">';
		if ( '' === $verdict ) {
			echo '<p class="description">' . esc_html__( 'This post has not been scanned by HarisLab AI yet.', 'harislab-ai-moderation' ) . '</p>';
		} else {
			$badge_class = '1' === $flagged ? 'harislab-badge-danger' : 'harislab-badge-safe';
			echo '<p><strong>' . esc_html__( 'Verdict:', 'harislab-ai-moderation' ) . '</strong> <span class="harislab-badge ' . esc_attr( $badge_class ) . '">' . esc_html( $verdict ) . '</span></p>';
			if ( '1' === $flagged ) {
				$cats        = get_post_meta( $post->ID, '_harislab_categories', true );
				$issue_label = HarisLab_API_Client::get_issue_label(
					array(
						'flagged'    => true,
						'verdict'    => $verdict,
						'categories' => is_array( $cats ) ? $cats : array(),
					)
				);
				echo '<p style="padding:8px 10px;border-radius:6px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-size:12.5px;">';
				printf(
					/* translators: %s: Detected safety issue */
					esc_html__( 'This post was blocked from publishing because it contains %s.', 'harislab-ai-moderation' ),
					'<strong>' . esc_html( $issue_label ) . '</strong>'
				);
				echo '</p>';
			}
			if ( $lang ) {
				echo '<p><strong>' . esc_html__( 'Language:', 'harislab-ai-moderation' ) . '</strong> ' . esc_html( strtoupper( $lang ) ) . '</p>';
			}
			echo '<p><strong>' . esc_html__( 'Images Scanned:', 'harislab-ai-moderation' ) . '</strong> ' . esc_html( (string) $images_scanned ) . '</p>';
			if ( $last_scan ) {
				echo '<p class="description">' . esc_html__( 'Last scanned:', 'harislab-ai-moderation' ) . ' ' . esc_html( $last_scan ) . '</p>';
			}
		}

		if ( 'auto-draft' !== $post->post_status ) {
			$nonce = wp_create_nonce( 'harislab_rescan_post_' . $post->ID );
			echo '<button type="button" class="button harislab-rescan-post-btn" data-post-id="' . esc_attr( (string) $post->ID ) . '" data-nonce="' . esc_attr( $nonce ) . '">' . esc_html__( 'Re-scan with HarisLab AI', 'harislab-ai-moderation' ) . '</button>';
			echo '<span class="harislab-rescan-status"></span>';
		}
		echo '</div>';
	}

	/**
	 * AJAX handler to manually re-scan a post.
	 */
	public function ajax_rescan_post() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		check_ajax_referer( 'harislab_rescan_post_' . $post_id, 'nonce' );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'harislab-ai-moderation' ) ) );
		}

		$res = $this->moderate_post( $post_id );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'verdict'        => $res['result']['verdict'],
				'flagged'        => $res['result']['flagged'],
				'target_status'  => $res['target_status'],
				'images_scanned' => $res['images_scanned'],
			)
		);
	}

	/**
	 * Add HarisLab AI column to Posts list table.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function add_post_column( $columns ) {
		$columns['harislab_verdict'] = __( 'HarisLab AI', 'harislab-ai-moderation' );
		return $columns;
	}

	/**
	 * Render HarisLab AI column in Posts list table.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 */
	public function render_post_column( $column, $post_id ) {
		if ( 'harislab_verdict' !== $column ) {
			return;
		}
		$verdict = get_post_meta( $post_id, '_harislab_verdict', true );
		$flagged = get_post_meta( $post_id, '_harislab_flagged', true );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo HarisLab_Admin::render_status_badge( $verdict, $flagged );
	}

	/**
	 * Register bulk moderation action on Posts list table.
	 *
	 * @param array $actions Existing actions.
	 * @return array
	 */
	public function register_bulk_action( $actions ) {
		$actions['harislab_bulk_moderate_posts'] = __( 'Moderate with HarisLab AI', 'harislab-ai-moderation' );
		return $actions;
	}

	/**
	 * Handle bulk post moderation.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $doaction    Action name.
	 * @param array  $post_ids    Selected post IDs.
	 * @return string
	 */
	public function handle_bulk_action( $redirect_to, $doaction, $post_ids ) {
		if ( 'harislab_bulk_moderate_posts' !== $doaction || empty( $post_ids ) ) {
			return $redirect_to;
		}

		$count = 0;
		foreach ( $post_ids as $pid ) {
			$res = $this->moderate_post( (int) $pid );
			if ( ! is_wp_error( $res ) ) {
				$count++;
			}
		}

		return add_query_arg( 'harislab_bulk_moderated', $count, $redirect_to );
	}
}
