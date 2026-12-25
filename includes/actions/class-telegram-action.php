<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Telegram Bot API Send Message Action (telegram_send_message).
 */
class ZapPress_Telegram_Action {

	/**
	 * Execute a Telegram Bot sendMessage call via POST https://api.telegram.org/bot<TOKEN>/sendMessage.
	 *
	 * @param array $config  Step configuration (`connection_id`, `chat_id`, `text`, optional `parse_mode`).
	 * @param array $context Workflow runtime context.
	 * @return array
	 */
	public static function execute( $config, $context = [] ) {
		$config        = is_array( $config ) ? $config : [];
		$connection_id = isset( $config['connection_id'] ) ? intval( $config['connection_id'] ) : 0;

		$conn = ZapPress_Engine::validate_connection_binding( $connection_id, 'telegram' );
		if ( is_wp_error( $conn ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $conn->get_error_message(),
			];
		}

		$creds     = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
		$bot_token = '';
		if ( ! empty( $creds['token'] ) ) {
			$bot_token = trim( (string) $creds['token'] );
		} elseif ( ! empty( $creds['api_key'] ) ) {
			$bot_token = trim( (string) $creds['api_key'] );
		}

		if ( '' === $bot_token || ! preg_match( '/^[0-9]+:[A-Za-z0-9_-]+$/', $bot_token ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing Telegram Bot Token in connection credentials.',
			];
		}

		$chat_id = isset( $config['chat_id'] ) ? trim( (string) $config['chat_id'] ) : '';
		if ( '' === $chat_id ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Telegram chat_id is required.',
			];
		}

		$text = isset( $config['text'] ) ? trim( (string) $config['text'] ) : '';
		if ( '' === $text ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Telegram message text cannot be empty.',
			];
		}

		$payload = [
			'chat_id' => $chat_id,
			'text'    => $text,
		];
		if ( ! empty( $config['parse_mode'] ) && in_array( $config['parse_mode'], [ 'HTML', 'MarkdownV2', 'Markdown' ], true ) ) {
			$payload['parse_mode'] = $config['parse_mode'];
		}

		$url = 'https://api.telegram.org/bot' . $bot_token . '/sendMessage';

		$result = ZapPress_API_Action::execute( [
			'method'  => 'POST',
			'url'     => $url,
			'headers' => [
				[ 'key' => 'Content-Type', 'value' => 'application/json' ],
			],
			'body'    => wp_json_encode( $payload ),
		] );

		$code = isset( $result['response']['code'] ) ? intval( $result['response']['code'] ) : 0;

		if ( empty( $result['success'] ) ) {
			$retryable = ( 0 === $code || 429 === $code || $code >= 500 );
			if ( 401 === $code || 404 === $code ) {
				$err = 'Telegram Bot Token was rejected (HTTP ' . $code . ').';
			} elseif ( 400 === $code ) {
				$err = 'Telegram rejected the message payload or chat_id (HTTP 400).';
			} elseif ( 429 === $code ) {
				$err = 'Telegram API rate limit exceeded (HTTP 429).';
			} else {
				$err = ! empty( $result['error'] ) ? (string) $result['error'] : ( 'Telegram API error (HTTP ' . $code . ').' );
			}
			$err = str_replace( $bot_token, '[REDACTED]', $err );
			return [
				'success'   => false,
				'retryable' => $retryable,
				'error'     => ZapPress_API_Action::sanitize_text( $err ),
			];
		}

		$data = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : [];
		if ( empty( $data['ok'] ) || empty( $data['result']['message_id'] ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Telegram API returned an unexpected response without a message_id.',
			];
		}

		return [
			'success' => true,
			'data'    => [
				'message_id' => intval( $data['result']['message_id'] ),
				'chat_id'    => $chat_id,
			],
		];
	}
}
