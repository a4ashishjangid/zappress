<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * OpenAI AI Action Executor
 */
class ZapPress_AI_Actions {

	/**
	 * Execute the OpenAI completion task.
	 */
	public static function execute( $config ) {
		$connection_id = isset( $config['connection_id'] ) ? intval( $config['connection_id'] ) : 0;
		$prompt = isset( $config['prompt'] ) ? $config['prompt'] : '';
		$ai_task = isset( $config['ai_task'] ) ? $config['ai_task'] : 'summary';

		$max_tokens = 500;
		if ( $ai_task === 'blog' ) {
			$max_tokens = 1500;
		} elseif ( $ai_task === 'translate' ) {
			$max_tokens = 2000;
		} elseif ( $ai_task === 'social_drafts' ) {
			$max_tokens = 1200;
		} elseif ( $ai_task === 'review_analysis' ) {
			$max_tokens = 500;
		} elseif ( $ai_task === 'product_description' ) {
			$max_tokens = 700;
		} elseif ( $ai_task === 'tags' || $ai_task === 'description' ) {
			$max_tokens = 150;
		}

		// Retrieve OpenAI secure API connection credentials with explicit provider check (OTD-07)
		$connection = ZapPress_Engine::validate_connection_binding( $connection_id, 'openai' );
		if ( is_wp_error( $connection ) ) {
			return [
				'success' => false,
				'error'   => $connection->get_error_message()
			];
		}
		if ( empty( $connection['credentials']['token'] ) ) {
			return [
				'success' => false,
				'error'   => 'Missing valid OpenAI API Connection'
			];
		}

		$api_key = $connection['credentials']['token'];

		// Tailor prompts based on specific tasks
		$final_prompt = $prompt;
		if ( $ai_task === 'summary' ) {
			$final_prompt = "Provide a concise summary of the following content:\n\n" . $prompt;
		} elseif ( $ai_task === 'tags' ) {
			$final_prompt = "Generate a comma-separated list of 5 relevant tags for the following content. Output only the comma-separated list, nothing else:\n\n" . $prompt;
		} elseif ( $ai_task === 'description' ) {
			$final_prompt = "Provide a compelling search engine SEO meta description (under 160 characters) for the following content:\n\n" . $prompt;
		} elseif ( $ai_task === 'product_description' ) {
			$tone = ! empty( $config['tone'] ) ? sanitize_text_field( (string) $config['tone'] ) : 'Clear, helpful, and factual';
			$final_prompt = "Generate a WooCommerce product description and short_description in JSON format.\n"
				. "Tone: " . $tone . "\n"
				. "Rules:\n"
				. "- Return ONLY valid JSON with keys \"description\" and \"short_description\".\n"
				. "- Preserve useful existing product information.\n"
				. "- Do NOT invent specifications, materials, certifications, benefits, or claims not present in the input.\n\n"
				. "Product details:\n" . $prompt;
		} elseif ( $ai_task === 'translate' ) {
			$target_lang = ! empty( $config['target_language'] ) ? sanitize_text_field( (string) $config['target_language'] ) : 'Spanish';
			$final_prompt = "Translate the following WordPress post title and content into " . $target_lang . ".\n"
				. "Rules:\n"
				. "- Return ONLY valid JSON with keys \"title\" and \"content\".\n"
				. "- Preserve meaning, tone, headings, links, and HTML structure.\n"
				. "- Do NOT summarize, rewrite, or add unsupported information.\n"
				. "- Do NOT translate URLs, HTML attributes, shortcodes, or embedded code.\n\n"
				. $prompt;
		} elseif ( $ai_task === 'social_drafts' ) {
			$platforms = self::normalize_social_platforms( isset( $config['platforms'] ) ? $config['platforms'] : [] );
			if ( empty( $platforms ) ) {
				return [
					'success'   => false,
					'retryable' => false,
					'error'     => 'No supported social platforms selected (allowed: linkedin, facebook, x).',
				];
			}
			$final_prompt = "Generate separate social media post drafts for the following platforms: " . implode( ', ', $platforms ) . ".\n"
				. "Rules:\n"
				. "- Return ONLY valid JSON with one key per selected platform (" . implode( ', ', $platforms ) . ").\n"
				. "- Preserve the original article's facts and intent.\n"
				. "- Do NOT invent claims, statistics, or links.\n"
				. "- Include the original post URL where appropriate.\n"
				. "- Tailor tone and length per platform (professional for linkedin, conversational for facebook, concise <=280 chars for x).\n\n"
				. $prompt;
		} elseif ( $ai_task === 'review_analysis' ) {
			$final_prompt = "Analyze the following WooCommerce customer product review.\n"
				. "Rules:\n"
				. "- Return ONLY valid JSON with keys \"sentiment\", \"summary\", \"key_themes\", and \"suggested_reply\".\n"
				. "- \"sentiment\" must be exactly one of: \"positive\", \"neutral\", \"negative\".\n"
				. "- \"summary\" must be a concise 1-2 sentence summary.\n"
				. "- \"key_themes\" must be a short comma-separated list of themes.\n"
				. "- \"suggested_reply\" must be a polite, helpful customer reply without inventing unsupported facts.\n\n"
				. $prompt;
		}

		$url = 'https://api.openai.com/v1/chat/completions';
		$headers = [
			'Content-Type'  => 'application/json',
			'Authorization' => 'Bearer ' . $api_key,
		];

		$body = wp_json_encode( [
			'model'       => apply_filters( 'zappress_openai_model', 'gpt-4o-mini' ),
			'messages'    => [
				[ 'role' => 'user', 'content' => $final_prompt ]
			],
			'max_tokens'  => $max_tokens,
			'temperature' => 0.7,
		] );

		$response = wp_remote_post( $url, [
			'headers'   => $headers,
			'body'      => $body,
			'timeout'   => 45,
			'sslverify' => apply_filters( 'zappress_sslverify', true ),
		] );

		if ( is_wp_error( $response ) ) {
			return [
				'success' => false,
				'error'   => $response->get_error_message()
			];
		}

		$code = wp_remote_retrieve_response_code( $response );
		$res_body = wp_remote_retrieve_body( $response );

		if ( $code < 200 || $code >= 300 ) {
			$err_msg = 'OpenAI API returned status ' . $code;
			$decoded = json_decode( $res_body, true );
			if ( isset( $decoded['error']['message'] ) ) {
				$err_msg .= ': ' . $decoded['error']['message'];
			}
			return [
				'success' => false,
				'error'   => $err_msg
			];
		}

		$decoded = json_decode( $res_body, true );
		$ai_output = isset( $decoded['choices'][0]['message']['content'] ) ? trim( $decoded['choices'][0]['message']['content'] ) : '';

		if ( 'review_analysis' === $ai_task ) {
			$clean_json = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $ai_output );
			$parsed     = json_decode( (string) $clean_json, true );
			$sentiment  = is_array( $parsed ) && isset( $parsed['sentiment'] ) ? strtolower( trim( (string) $parsed['sentiment'] ) ) : '';
			$summary    = is_array( $parsed ) && isset( $parsed['summary'] ) ? trim( (string) $parsed['summary'] ) : '';
			$themes_raw = is_array( $parsed ) && isset( $parsed['key_themes'] ) ? $parsed['key_themes'] : '';
			$themes     = is_array( $themes_raw ) ? implode( ', ', array_map( 'strval', $themes_raw ) ) : trim( (string) $themes_raw );
			$reply      = is_array( $parsed ) && isset( $parsed['suggested_reply'] ) ? trim( (string) $parsed['suggested_reply'] ) : '';

			if ( ! in_array( $sentiment, [ 'positive', 'neutral', 'negative' ], true ) || '' === $summary || '' === $reply ) {
				return [
					'success'   => false,
					'retryable' => false,
					'error'     => 'OpenAI returned malformed or incomplete review analysis JSON.',
				];
			}

			return [
				'success' => true,
				'data'    => [
					'text'            => $ai_output,
					'sentiment'       => $sentiment,
					'summary'         => $summary,
					'key_themes'      => $themes,
					'suggested_reply' => $reply,
				],
			];
		}

		if ( 'social_drafts' === $ai_task ) {
			$platforms  = self::normalize_social_platforms( isset( $config['platforms'] ) ? $config['platforms'] : [] );
			$clean_json = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $ai_output );
			$parsed     = json_decode( (string) $clean_json, true );

			if ( empty( $platforms ) || ! is_array( $parsed ) ) {
				return [
					'success'   => false,
					'retryable' => false,
					'error'     => 'OpenAI returned malformed social draft JSON.',
				];
			}

			$data = [
				'text'      => $ai_output,
				'platforms' => $platforms,
			];
			foreach ( $platforms as $plat ) {
				$val = isset( $parsed[ $plat ] ) ? trim( (string) $parsed[ $plat ] ) : '';
				if ( '' === $val ) {
					return [
						'success'   => false,
						'retryable' => false,
						'error'     => 'OpenAI returned incomplete social draft JSON (missing ' . $plat . ').',
					];
				}
				$data[ $plat ] = $val;
			}

			return [
				'success' => true,
				'data'    => $data,
			];
		}

		if ( 'translate' === $ai_task ) {
			$clean_json  = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $ai_output );
			$parsed      = json_decode( (string) $clean_json, true );
			$tr_title    = is_array( $parsed ) && isset( $parsed['title'] ) ? trim( (string) $parsed['title'] ) : '';
			$tr_content  = is_array( $parsed ) && isset( $parsed['content'] ) ? trim( (string) $parsed['content'] ) : '';
			$target_lang = ! empty( $config['target_language'] ) ? sanitize_text_field( (string) $config['target_language'] ) : 'Spanish';

			if ( '' === $tr_title || '' === $tr_content ) {
				return [
					'success'   => false,
					'retryable' => false,
					'error'     => 'OpenAI returned malformed or incomplete translation JSON.',
				];
			}

			return [
				'success' => true,
				'data'    => [
					'text'            => $ai_output,
					'title'           => $tr_title,
					'content'         => $tr_content,
					'target_language' => $target_lang,
				],
			];
		}

		if ( 'product_description' === $ai_task ) {
			$clean_json = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $ai_output );
			$parsed     = json_decode( (string) $clean_json, true );
			$desc       = is_array( $parsed ) && isset( $parsed['description'] ) ? trim( (string) $parsed['description'] ) : '';
			$short_desc = is_array( $parsed ) && isset( $parsed['short_description'] ) ? trim( (string) $parsed['short_description'] ) : '';

			if ( '' === $desc || '' === $short_desc ) {
				return [
					'success'   => false,
					'retryable' => false,
					'error'     => 'OpenAI returned malformed or incomplete product description JSON.',
				];
			}

			return [
				'success' => true,
				'data'    => [
					'text'              => $ai_output,
					'description'       => $desc,
					'short_description' => $short_desc,
				],
			];
		}

		return [
			'success' => true,
			'data'    => [
				'text' => $ai_output
			]
		];
	}

	/**
	 * Normalize configured social draft platforms (defaults to linkedin, facebook, x).
	 *
	 * @param mixed $raw Array or comma-separated list of platform slugs.
	 * @return array<string>
	 */
	private static function normalize_social_platforms( $raw ) {
		$allowed = [ 'linkedin', 'facebook', 'x' ];
		if ( empty( $raw ) ) {
			return $allowed;
		}
		$items = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		$out   = [];
		foreach ( $items as $item ) {
			$slug = strtolower( trim( (string) $item ) );
			if ( 'twitter' === $slug ) {
				$slug = 'x';
			}
			if ( in_array( $slug, $allowed, true ) && ! in_array( $slug, $out, true ) ) {
				$out[] = $slug;
			}
		}
		return $out;
	}
}
