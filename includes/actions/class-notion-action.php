<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notion Create Database Page Action (notion_create_page).
 */
class ZapPress_Notion_Action {

	const DEFAULT_NOTION_VERSION = '2022-06-28';

	/**
	 * Create a page inside a Notion database via POST https://api.notion.com/v1/pages.
	 *
	 * @param array $config  Step configuration (`connection_id`, `database_id`, `notion_version`, `title_property`, `title_value`, `email_property`, `email`, `message_property`, `message`, `properties_json`).
	 * @param array $context Workflow runtime context.
	 * @return array
	 */
	public static function execute( $config, $context = [] ) {
		$config        = is_array( $config ) ? $config : [];
		$connection_id = isset( $config['connection_id'] ) ? intval( $config['connection_id'] ) : 0;

		$conn = ZapPress_Engine::validate_connection_binding( $connection_id, 'notion' );
		if ( is_wp_error( $conn ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $conn->get_error_message(),
			];
		}

		$creds = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
		$token = '';
		if ( ! empty( $creds['token'] ) ) {
			$token = trim( (string) $creds['token'] );
		} elseif ( ! empty( $creds['api_key'] ) ) {
			$token = trim( (string) $creds['api_key'] );
		}

		if ( '' === $token ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Missing Notion Internal Integration Token in the bound connection.',
			];
		}

		$database_id = isset( $config['database_id'] ) ? trim( (string) $config['database_id'] ) : '';
		if ( '' === $database_id || false !== stripos( $database_id, 'YOUR_DATABASE_ID' ) || ! preg_match( '/^[A-Za-z0-9-]+$/', $database_id ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing Notion Database ID.',
			];
		}

		$notion_version = self::DEFAULT_NOTION_VERSION;
		if ( ! empty( $config['notion_version'] ) ) {
			$candidate = trim( (string) $config['notion_version'] );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $candidate ) ) {
				return [
					'success'   => false,
					'retryable' => false,
					'error'     => 'Invalid Notion-Version header format (expected YYYY-MM-DD).',
				];
			}
			$notion_version = $candidate;
		}

		$properties = [];

		$title_prop = ! empty( $config['title_property'] ) ? sanitize_text_field( (string) $config['title_property'] ) : 'Name';
		$title_val  = isset( $config['title_value'] ) ? trim( sanitize_text_field( (string) $config['title_value'] ) ) : '';
		if ( '' === $title_val ) {
			$title_val = 'Form Submission';
		}
		$properties[ $title_prop ] = [
			'title' => [
				[
					'text' => [
						'content' => function_exists( 'mb_substr' ) ? mb_substr( $title_val, 0, 2000 ) : substr( $title_val, 0, 2000 ),
					],
				],
			],
		];

		$email = isset( $config['email'] ) ? trim( (string) $config['email'] ) : '';
		if ( '' !== $email && is_email( $email ) ) {
			$email_prop                = ! empty( $config['email_property'] ) ? sanitize_text_field( (string) $config['email_property'] ) : 'Email';
			$properties[ $email_prop ] = [
				'email' => strtolower( $email ),
			];
		}

		$message = isset( $config['message'] ) ? trim( sanitize_textarea_field( (string) $config['message'] ) ) : '';
		if ( '' !== $message ) {
			$msg_prop                = ! empty( $config['message_property'] ) ? sanitize_text_field( (string) $config['message_property'] ) : 'Message';
			$properties[ $msg_prop ] = [
				'rich_text' => [
					[
						'text' => [
							'content' => function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 2000 ) : substr( $message, 0, 2000 ),
						],
					],
				],
			];
		}

		if ( ! empty( $config['properties_json'] ) ) {
			$custom_props = is_array( $config['properties_json'] )
				? $config['properties_json']
				: json_decode( (string) $config['properties_json'], true );
			if ( ! is_array( $custom_props ) ) {
				return [
					'success'   => false,
					'retryable' => false,
					'error'     => 'Invalid JSON in Notion properties_json.',
				];
			}
			$properties = array_merge( $properties, $custom_props );
		}

		$payload = [
			'parent'     => [
				'database_id' => $database_id,
			],
			'properties' => $properties,
		];

		$result = ZapPress_API_Action::execute( [
			'method'  => 'POST',
			'url'     => 'https://api.notion.com/v1/pages',
			'headers' => [
				[ 'key' => 'Content-Type', 'value' => 'application/json' ],
				[ 'key' => 'Accept', 'value' => 'application/json' ],
				[ 'key' => 'Authorization', 'value' => 'Bearer ' . $token ],
				[ 'key' => 'Notion-Version', 'value' => $notion_version ],
			],
			'body'    => wp_json_encode( $payload ),
		] );

		$code = isset( $result['response']['code'] ) ? intval( $result['response']['code'] ) : 0;

		if ( empty( $result['success'] ) ) {
			$retryable = ( 0 === $code || 429 === $code || $code >= 500 );
			if ( 401 === $code ) {
				$err = 'Notion integration token is invalid or unauthorized (HTTP 401).';
			} elseif ( 403 === $code ) {
				$err = 'Notion integration lacks access to this database (HTTP 403).';
			} elseif ( 404 === $code ) {
				$err = 'Notion database not found or not shared with the integration (HTTP 404).';
			} elseif ( 400 === $code ) {
				$err = 'Notion rejected the page properties payload (HTTP 400).';
			} elseif ( 429 === $code ) {
				$err = 'Notion API rate limit exceeded (HTTP 429).';
			} else {
				$err = ! empty( $result['error'] ) ? (string) $result['error'] : ( 'Notion API error (HTTP ' . $code . ').' );
			}
			$err = str_replace( [ $token, $email ], [ '[REDACTED]', '[REDACTED_EMAIL]' ], $err );
			return [
				'success'   => false,
				'retryable' => $retryable,
				'error'     => ZapPress_API_Action::sanitize_text( $err ),
			];
		}

		$decoded = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : [];
		if ( empty( $decoded['id'] ) && ! empty( $decoded['raw_body'] ) ) {
			$json_body = json_decode( (string) $decoded['raw_body'], true );
			if ( is_array( $json_body ) ) {
				$decoded = $json_body;
			}
		}

		if ( empty( $decoded['id'] ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Notion API returned an unexpected response without a page ID.',
			];
		}

		return [
			'success' => true,
			'data'    => [
				'page_id'     => (string) $decoded['id'],
				'url'         => isset( $decoded['url'] ) ? (string) $decoded['url'] : '',
				'database_id' => $database_id,
			],
		];
	}
}
