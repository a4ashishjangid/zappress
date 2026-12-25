<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WhatsApp Cloud API Send Template Action (whatsapp_send_template).
 */
class ZapPress_WhatsApp_Action {

	const DEFAULT_GRAPH_VERSION = 'v26.0';

	/**
	 * Send a Meta pre-approved WhatsApp template message via Graph API.
	 *
	 * @param array $config  Step configuration (`connection_id`, `phone_number_id`, `to`, `template_name`, `language_code`, `body_params`).
	 * @param array $context Workflow runtime context.
	 * @return array
	 */
	public static function execute( $config, $context = [] ) {
		$config        = is_array( $config ) ? $config : [];
		$connection_id = isset( $config['connection_id'] ) ? intval( $config['connection_id'] ) : 0;

		$conn = ZapPress_Engine::validate_connection_binding( $connection_id, 'whatsapp' );
		if ( is_wp_error( $conn ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $conn->get_error_message(),
			];
		}

		$phone_number_id = isset( $config['phone_number_id'] ) ? trim( (string) $config['phone_number_id'] ) : '';
		if ( '' === $phone_number_id || ! ctype_digit( $phone_number_id ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing WhatsApp phone_number_id (numeric Meta Phone Number ID required).',
			];
		}

		$raw_to = isset( $config['to'] ) ? trim( (string) $config['to'] ) : '';
		$to     = preg_replace( '/[^0-9]/', '', $raw_to );
		if ( strlen( $to ) < 7 || strlen( $to ) > 15 ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing recipient phone number (expected E.164 digits).',
			];
		}

		$template_name = isset( $config['template_name'] ) ? trim( (string) $config['template_name'] ) : '';
		if ( '' === $template_name || ! preg_match( '/^[a-zA-Z0-9_.-]+$/', $template_name ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing Meta pre-approved template_name.',
			];
		}

		$language_code = ! empty( $config['language_code'] ) ? sanitize_text_field( (string) $config['language_code'] ) : 'en_US';

		$template = [
			'name'     => $template_name,
			'language' => [ 'code' => $language_code ],
		];

		$body_params = [];
		if ( ! empty( $config['body_params'] ) ) {
			$raw_params = is_array( $config['body_params'] ) ? $config['body_params'] : explode( ',', (string) $config['body_params'] );
			foreach ( $raw_params as $param ) {
				$body_params[] = [
					'type' => 'text',
					'text' => (string) $param,
				];
			}
		}
		if ( ! empty( $body_params ) ) {
			$template['components'] = [
				[
					'type'       => 'body',
					'parameters' => $body_params,
				],
			];
		}

		$version = preg_replace( '/[^a-zA-Z0-9.]/', '', (string) apply_filters( 'zappress_whatsapp_graph_version', self::DEFAULT_GRAPH_VERSION ) );
		if ( '' === $version ) {
			$version = self::DEFAULT_GRAPH_VERSION;
		}

		$url = 'https://graph.facebook.com/' . $version . '/' . $phone_number_id . '/messages';

		$auth_cfg = ZapPress_Engine::inject_connection_auth( [
			'connection_id' => $connection_id,
			'method'        => 'POST',
			'url'           => $url,
			'headers'       => [
				[ 'key' => 'Content-Type', 'value' => 'application/json' ],
			],
			'body'          => wp_json_encode( [
				'messaging_product' => 'whatsapp',
				'to'                => $to,
				'type'              => 'template',
				'template'          => $template,
			] ),
		] );

		if ( is_wp_error( $auth_cfg ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $auth_cfg->get_error_message(),
			];
		}

		$result = ZapPress_API_Action::execute( $auth_cfg );
		$code   = isset( $result['response']['code'] ) ? intval( $result['response']['code'] ) : 0;

		if ( empty( $result['success'] ) ) {
			$retryable = ( 0 === $code || 429 === $code || $code >= 500 );
			if ( 401 === $code ) {
				$err = 'WhatsApp Cloud API access token is expired or invalid (HTTP 401).';
			} elseif ( 403 === $code ) {
				$err = 'WhatsApp Cloud API permissions insufficient (HTTP 403).';
			} elseif ( 400 === $code ) {
				$err = 'WhatsApp Cloud API rejected the template message payload (HTTP 400).';
			} elseif ( 429 === $code ) {
				$err = 'WhatsApp Cloud API rate limit exceeded (HTTP 429).';
			} else {
				$err = ! empty( $result['error'] ) ? (string) $result['error'] : ( 'WhatsApp Cloud API error (HTTP ' . $code . ').' );
			}
			return [
				'success'   => false,
				'retryable' => $retryable,
				'error'     => ZapPress_API_Action::sanitize_text( $err ),
			];
		}

		$data       = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : [];
		$message_id = isset( $data['messages'][0]['id'] ) ? trim( (string) $data['messages'][0]['id'] ) : '';
		if ( '' === $message_id ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'WhatsApp Cloud API returned an unexpected response without a message ID.',
			];
		}

		return [
			'success' => true,
			'data'    => [
				'message_id' => $message_id,
				'to'         => $to,
			],
		];
	}
}
