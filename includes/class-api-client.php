<?php
/**
 * HarisLab Connect Moderation API client.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HarisLab_API_Client {

	const BASE_URL        = 'https://connect.harislab.tech';
	const MODEL           = 'harislab-moderation-v1';
	const MAX_UPLOAD_SIZE = 15728640; // 15 MB in bytes.
	const MAX_BATCH_ITEMS = 16;

	/**
	 * Resolve the API key to use for a request.
	 *
	 * @param string $override_key Optional explicit key (e.g. during connection test).
	 * @return string|WP_Error
	 */
	private function resolve_key( $override_key = '' ) {
		$key = '' !== $override_key ? trim( (string) $override_key ) : HarisLab_Crypto::get_api_key();
		if ( '' === $key ) {
			return new WP_Error( 'harislab_no_key', __( 'HarisLab API key is not configured.', 'harislab-ai-moderation' ) );
		}
		return $key;
	}

	/**
	 * Store rate-limit headers from an API response in a transient.
	 *
	 * @param array $headers Normalized lowercase header map.
	 */
	private function record_rate_limits( $headers ) {
		$limit     = isset( $headers['x-ratelimit-limit'] ) ? (int) $headers['x-ratelimit-limit'] : null;
		$remaining = isset( $headers['x-ratelimit-remaining'] ) ? (int) $headers['x-ratelimit-remaining'] : null;
		$reset     = isset( $headers['x-ratelimit-reset'] ) ? (int) $headers['x-ratelimit-reset'] : null;

		if ( null !== $limit || null !== $remaining ) {
			set_transient(
				'harislab_mod_rate_limits',
				array(
					'limit'      => $limit,
					'remaining'  => $remaining,
					'reset'      => $reset,
					'updated_at' => time(),
				),
				HOUR_IN_SECONDS
			);
		}
	}

	/**
	 * Perform a JSON POST request to HarisLab Connect.
	 *
	 * @param string $endpoint     Relative path (e.g. /v1/moderations).
	 * @param array  $payload      Request body array.
	 * @param string $override_key Optional API key.
	 * @return array|WP_Error
	 */
	private function post_json( $endpoint, $payload, $override_key = '' ) {
		$api_key = $this->resolve_key( $override_key );
		if ( is_wp_error( $api_key ) ) {
			return $api_key;
		}

		$response = wp_remote_post(
			self::BASE_URL . $endpoint,
			array(
				'timeout' => 25,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code        = wp_remote_retrieve_response_code( $response );
		$raw_headers = wp_remote_retrieve_headers( $response );
		$headers     = array();
		foreach ( $raw_headers as $k => $v ) {
			$headers[ strtolower( $k ) ] = is_array( $v ) ? end( $v ) : $v;
		}
		$this->record_rate_limits( $headers );

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 429 === $code ) {
			$retry_after = isset( $headers['retry-after'] ) ? (int) $headers['retry-after'] : 15;
			if ( isset( $body['error']['retry_after_seconds'] ) ) {
				$retry_after = (int) $body['error']['retry_after_seconds'];
			}
			$msg = isset( $body['error']['message'] )
				? $body['error']['message']
				: sprintf( __( 'Rate limit exceeded. Retry after %d seconds.', 'harislab-ai-moderation' ), $retry_after );
			return new WP_Error( 'harislab_rate_limited', $msg, array( 'retry_after' => $retry_after, 'status' => 429 ) );
		}

		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$msg = isset( $body['error']['message'] )
				? $body['error']['message']
				: sprintf( __( 'HarisLab API returned HTTP %d.', 'harislab-ai-moderation' ), $code );
			return new WP_Error( 'harislab_api_error', $msg, array( 'status' => $code ) );
		}

		return $body;
	}

	/**
	 * Normalize a single moderation result into a predictable structure.
	 *
	 * @param array  $item       Single result object.
	 * @param string $request_id Optional top-level request ID.
	 * @return array
	 */
	public static function normalize_result( $item, $request_id = '' ) {
		$categories = isset( $item['categories'] ) && is_array( $item['categories'] ) ? $item['categories'] : array();
		$flagged    = ! empty( $item['flagged'] );
		$verdict    = isset( $item['verdict'] ) ? (string) $item['verdict'] : ( $flagged ? 'UNSAFE' : 'SAFE' );

		return array(
			'id'                => isset( $item['id'] ) ? (string) $item['id'] : (string) $request_id,
			'flagged'           => $flagged,
			'verdict'           => $verdict,
			'categories'        => $categories,
			'detected_language' => isset( $item['detected_language'] ) ? (string) $item['detected_language'] : '',
			'translated_text'   => isset( $item['translated_text'] ) ? (string) $item['translated_text'] : '',
		);
	}

	/**
	 * Moderate text or OpenAI-compatible multimodal input.
	 *
	 * @param string|array $input        Text or multimodal payload.
	 * @param string       $override_key Optional API key.
	 * @return array|WP_Error Normalized result.
	 */
	public function moderate_text( $input, $override_key = '' ) {
		$body = $this->post_json(
			'/v1/moderations',
			array(
				'model' => self::MODEL,
				'input' => $input,
			),
			$override_key
		);

		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$request_id = isset( $body['id'] ) ? (string) $body['id'] : '';
		if ( ! empty( $body['results'][0] ) && is_array( $body['results'][0] ) ) {
			return self::normalize_result( $body['results'][0], $request_id );
		}

		return self::normalize_result( $body, $request_id );
	}

	/**
	 * Moderate a local image file via multipart/form-data upload.
	 *
	 * @param string $file_path    Absolute local path to JPEG/PNG/WEBP file.
	 * @param string $text         Optional caption/alt text.
	 * @param bool   $translate    Whether to translate non-English caption.
	 * @param string $override_key Optional API key.
	 * @return array|WP_Error Normalized result.
	 */
	public function moderate_upload( $file_path, $text = '', $translate = true, $override_key = '' ) {
		$api_key = $this->resolve_key( $override_key );
		if ( is_wp_error( $api_key ) ) {
			return $api_key;
		}

		if ( ! is_string( $file_path ) || ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return new WP_Error( 'harislab_file_missing', __( 'Image file not found or unreadable.', 'harislab-ai-moderation' ) );
		}

		$size = filesize( $file_path );
		if ( false === $size || $size > self::MAX_UPLOAD_SIZE ) {
			return new WP_Error( 'harislab_file_too_large', __( 'Image exceeds the 15 MB HarisLab upload limit.', 'harislab-ai-moderation' ) );
		}

		$filetype = wp_check_filetype( $file_path );
		$mime     = ! empty( $filetype['type'] ) ? $filetype['type'] : '';
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return new WP_Error( 'harislab_unsupported_mime', __( 'Only JPEG, PNG, and WEBP images are supported.', 'harislab-ai-moderation' ) );
		}

		if ( ! function_exists( 'curl_init' ) || ! class_exists( 'CURLFile' ) ) {
			return new WP_Error( 'harislab_no_curl', __( 'PHP cURL extension is required for direct image uploads.', 'harislab-ai-moderation' ) );
		}

		$post_fields = array(
			'file' => new CURLFile( $file_path, $mime, basename( $file_path ) ),
		);
		if ( '' !== trim( (string) $text ) ) {
			$post_fields['text']      = (string) $text;
			$post_fields['translate'] = $translate ? 'true' : 'false';
		}

		$headers_map = array();
		$ch          = curl_init( self::BASE_URL . '/v1/moderate/upload' );
		curl_setopt_array(
			$ch,
			array(
				CURLOPT_POST           => true,
				CURLOPT_POSTFIELDS     => $post_fields,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT        => 35,
				CURLOPT_HTTPHEADER     => array(
					'Authorization: Bearer ' . $api_key,
					'Accept: application/json',
				),
				CURLOPT_HEADERFUNCTION => function ( $curl, $header_line ) use ( &$headers_map ) {
					$len   = strlen( $header_line );
					$parts = explode( ':', $header_line, 2 );
					if ( count( $parts ) === 2 ) {
						$headers_map[ strtolower( trim( $parts[0] ) ) ] = trim( $parts[1] );
					}
					return $len;
				},
			)
		);

		$raw_body = curl_exec( $ch );
		$curl_err = curl_error( $ch );
		$code     = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
		curl_close( $ch );

		if ( false === $raw_body ) {
			return new WP_Error( 'harislab_curl_error', $curl_err );
		}

		$this->record_rate_limits( $headers_map );
		$body = json_decode( $raw_body, true );

		if ( 429 === $code ) {
			$retry_after = isset( $headers_map['retry-after'] ) ? (int) $headers_map['retry-after'] : 15;
			return new WP_Error( 'harislab_rate_limited', sprintf( __( 'Image rate limit exceeded. Retry after %d seconds.', 'harislab-ai-moderation' ), $retry_after ) );
		}

		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$msg = isset( $body['error']['message'] )
				? $body['error']['message']
				: sprintf( __( 'HarisLab upload API returned HTTP %d.', 'harislab-ai-moderation' ), $code );
			return new WP_Error( 'harislab_api_error', $msg );
		}

		$request_id = isset( $body['id'] ) ? (string) $body['id'] : '';
		if ( ! empty( $body['results'][0] ) && is_array( $body['results'][0] ) ) {
			return self::normalize_result( $body['results'][0], $request_id );
		}

		return self::normalize_result( $body, $request_id );
	}

	/**
	 * Bulk moderate items in batches (respecting plan max_batch_size or default 16).
	 *
	 * @param array  $items        Array of strings or ['text' => ..., 'image_url' => ...].
	 * @param string $override_key Optional API key.
	 * @param int    $batch_size   Optional batch size override (e.g. from plan limits).
	 * @return array|WP_Error Array of normalized results indexed sequentially.
	 */
	public function moderate_batch( $items, $override_key = '', $batch_size = 0 ) {
		if ( empty( $items ) || ! is_array( $items ) ) {
			return array();
		}

		$size    = $batch_size > 0 ? max( 1, absint( $batch_size ) ) : self::MAX_BATCH_ITEMS;
		$results = array();
		$chunks  = array_chunk( array_values( $items ), $size );

		foreach ( $chunks as $chunk ) {
			$body = $this->post_json(
				'/v1/moderations/batch',
				array( 'items' => $chunk ),
				$override_key
			);

			if ( is_wp_error( $body ) ) {
				return $body;
			}

			$request_id = isset( $body['id'] ) ? (string) $body['id'] : '';
			$batch_list = isset( $body['results'] ) && is_array( $body['results'] ) ? $body['results'] : array();
			foreach ( $batch_list as $item ) {
				$results[] = self::normalize_result( $item, $request_id );
			}
		}

		return $results;
	}

	/**
	 * Test API connectivity and return normalized result + rate limit info.
	 *
	 * @param string $override_key Optional key to test before saving.
	 * @return array|WP_Error
	 */
	public function test_connection( $override_key = '' ) {
		$res = $this->moderate_text( 'Hello, is this message safe to publish?', $override_key );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'result'      => $res,
			'rate_limits' => get_transient( 'harislab_mod_rate_limits' ),
		);
	}

	/**
	 * Fetch account plan, limits, and live monthly usage (0 credits consumed).
	 *
	 * @param bool   $force_refresh Bypass short transient cache.
	 * @param string $override_key  Optional API key.
	 * @return array|WP_Error
	 */
	public function get_usage( $force_refresh = false, $override_key = '' ) {
		if ( ! $force_refresh && '' === $override_key ) {
			$cached = get_transient( 'harislab_mod_usage_cache' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$api_key = $this->resolve_key( $override_key );
		if ( is_wp_error( $api_key ) ) {
			return $api_key;
		}

		$response = wp_remote_get(
			self::BASE_URL . '/v1/usage',
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Accept'        => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$msg = isset( $body['error']['message'] )
				? $body['error']['message']
				: sprintf( __( 'HarisLab usage API returned HTTP %d.', 'harislab-ai-moderation' ), $code );
			return new WP_Error( 'harislab_usage_error', $msg, array( 'status' => $code ) );
		}

		if ( '' === $override_key ) {
			set_transient( 'harislab_mod_usage_cache', $body, 60 );
		}

		return $body;
	}

	/**
	 * Retrieve active plan text & batch limits (uses 60s cached usage, 0 credits).
	 *
	 * @return array{max_text_chars: int, max_batch_size: int}
	 */
	public function get_plan_limits() {
		$defaults = array(
			'max_text_chars' => 5000,
			'max_batch_size' => self::MAX_BATCH_ITEMS,
		);

		$usage = $this->get_usage( false );
		if ( is_wp_error( $usage ) || ! is_array( $usage ) ) {
			return $defaults;
		}

		$limits = isset( $usage['limits'] ) && is_array( $usage['limits'] ) ? $usage['limits'] : array();
		return array(
			'max_text_chars' => ! empty( $limits['max_text_chars'] ) ? max( 200, absint( $limits['max_text_chars'] ) ) : $defaults['max_text_chars'],
			'max_batch_size' => ! empty( $limits['max_batch_size'] ) ? max( 1, absint( $limits['max_batch_size'] ) ) : $defaults['max_batch_size'],
		);
	}

	/**
	 * Map a normalized API result to one of the 7 standardized category keys.
	 *
	 * @param array $result Normalized API result.
	 * @return string One of: safe, hate_harassment, nsfw, violence_gore, weapons_drugs, self_harm, threat_illegal.
	 */
	public static function resolve_category_key( $result ) {
		if ( empty( $result['flagged'] ) ) {
			return 'safe';
		}

		$verdict = strtoupper( (string) ( $result['verdict'] ?? '' ) );
		if ( false !== strpos( $verdict, 'THREAT_ILLEGAL' ) ) {
			return 'threat_illegal';
		}
		if ( false !== strpos( $verdict, 'SELF_HARM' ) ) {
			return 'self_harm';
		}
		if ( false !== strpos( $verdict, 'VIOLENCE' ) || false !== strpos( $verdict, 'GORE' ) ) {
			return 'violence_gore';
		}
		if ( false !== strpos( $verdict, 'WEAPONS' ) || false !== strpos( $verdict, 'DRUGS' ) ) {
			return 'weapons_drugs';
		}
		if ( false !== strpos( $verdict, 'NSFW' ) || false !== strpos( $verdict, 'SEXUAL' ) ) {
			return 'nsfw';
		}
		if ( false !== strpos( $verdict, 'HATE' ) || false !== strpos( $verdict, 'HARASSMENT' ) ) {
			return 'hate_harassment';
		}

		$cats = isset( $result['categories'] ) && is_array( $result['categories'] ) ? $result['categories'] : array();
		if ( ! empty( $cats['threat_illegal'] ) ) {
			return 'threat_illegal';
		}
		if ( ! empty( $cats['self-harm'] ) || ! empty( $cats['self_harm'] ) ) {
			return 'self_harm';
		}
		if ( ! empty( $cats['violence'] ) ) {
			return 'violence_gore';
		}
		if ( ! empty( $cats['weapons_drugs'] ) ) {
			return 'weapons_drugs';
		}
		if ( ! empty( $cats['sexual'] ) ) {
			return 'nsfw';
		}
		if ( ! empty( $cats['harassment'] ) ) {
			return 'hate_harassment';
		}

		return 'hate_harassment';
	}

	/**
	 * Return all unsafe category keys triggered in a normalized API result, ordered by priority.
	 *
	 * @param array $result Normalized API result.
	 * @return array List of unsafe category keys.
	 */
	public static function resolve_flagged_categories( $result ) {
		if ( empty( $result['flagged'] ) ) {
			return array();
		}

		$found   = array();
		$primary = self::resolve_category_key( $result );
		if ( 'safe' !== $primary ) {
			$found[] = $primary;
		}

		$cats = isset( $result['categories'] ) && is_array( $result['categories'] ) ? $result['categories'] : array();
		$map  = array(
			'threat_illegal' => ! empty( $cats['threat_illegal'] ),
			'self_harm'      => ! empty( $cats['self-harm'] ) || ! empty( $cats['self_harm'] ),
			'violence_gore'  => ! empty( $cats['violence'] ),
			'weapons_drugs'  => ! empty( $cats['weapons_drugs'] ),
			'nsfw'           => ! empty( $cats['sexual'] ),
			'hate_harassment'=> ! empty( $cats['harassment'] ),
		);

		foreach ( $map as $key => $is_set ) {
			if ( $is_set && ! in_array( $key, $found, true ) ) {
				$found[] = $key;
			}
		}

		return $found;
	}

	/**
	 * Map of HarisLab custom category status slugs to human-readable labels.
	 *
	 * @return array<string, string>
	 */
	public static function category_statuses() {
		return array(
			'hl_hate'      => __( 'Hate & Harassment', 'harislab-ai-moderation' ),
			'hl_nsfw'      => __( 'NSFW (Sexual Content)', 'harislab-ai-moderation' ),
			'hl_violence'  => __( 'Violence & Gore', 'harislab-ai-moderation' ),
			'hl_weapons'   => __( 'Weapons & Drugs', 'harislab-ai-moderation' ),
			'hl_self_harm' => __( 'Self-Harm', 'harislab-ai-moderation' ),
			'hl_threat'    => __( 'Threats & Illegal Activity', 'harislab-ai-moderation' ),
		);
	}

	/**
	 * Return a human-readable issue label for a category key.
	 *
	 * @param string $cat_key Category key (e.g. nsfw, hate_harassment).
	 * @return string
	 */
	public static function get_issue_label_by_key( $cat_key ) {
		$map = array(
			'hate_harassment' => __( 'Hate & Harassment', 'harislab-ai-moderation' ),
			'nsfw'            => __( 'NSFW (Sexual Content)', 'harislab-ai-moderation' ),
			'violence_gore'   => __( 'Violence & Gore', 'harislab-ai-moderation' ),
			'weapons_drugs'   => __( 'Weapons & Drugs', 'harislab-ai-moderation' ),
			'self_harm'       => __( 'Self-Harm', 'harislab-ai-moderation' ),
			'threat_illegal'  => __( 'Threats & Illegal Activity', 'harislab-ai-moderation' ),
		);
		return isset( $map[ $cat_key ] ) ? $map[ $cat_key ] : __( 'inappropriate content', 'harislab-ai-moderation' );
	}

	/**
	 * Return a human-readable issue label for a normalized moderation result.
	 *
	 * @param array $result Normalized API result.
	 * @return string
	 */
	public static function get_issue_label( $result ) {
		$cat_key = self::resolve_category_key( $result );
		return self::get_issue_label_by_key( $cat_key );
	}
}
