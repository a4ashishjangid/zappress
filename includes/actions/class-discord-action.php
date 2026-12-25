<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Discord Webhook Send Message Action (discord_send_message).
 */
class ZapPress_Discord_Action {

	/**
	 * Send a notification message to a Discord Incoming Webhook.
	 *
	 * @param array $config  Step configuration (`connection_id`, `content`, optional `username`).
	 * @param array $context Workflow runtime context.
	 * @return array
	 */
	public static function execute( $config, $context = [] ) {
		$config        = is_array( $config ) ? $config : [];
		$connection_id = isset( $config['connection_id'] ) ? intval( $config['connection_id'] ) : 0;

		$conn = ZapPress_Engine::validate_connection_binding( $connection_id, 'discord' );
		if ( is_wp_error( $conn ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $conn->get_error_message(),
			];
		}

		$creds       = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
		$webhook_url = '';
		if ( ! empty( $creds['webhook_url'] ) ) {
			$webhook_url = trim( (string) $creds['webhook_url'] );
		} elseif ( ! empty( $creds['token'] ) ) {
			$webhook_url = trim( (string) $creds['token'] );
		} elseif ( ! empty( $creds['api_key'] ) ) {
			$webhook_url = trim( (string) $creds['api_key'] );
		}

		if ( '' === $webhook_url || ! preg_match( '#^https://(discord\.com|discordapp\.com)/api/webhooks/[0-9]+/[A-Za-z0-9._-]+(\?.*)?$#i', $webhook_url ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing Discord Webhook URL in connection credentials.',
			];
		}

		$content = isset( $config['content'] ) ? trim( (string) $config['content'] ) : '';
		if ( '' === $content ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Discord message content cannot be empty.',
			];
		}
		if ( strlen( $content ) > 2000 ) {
			$content = substr( $content, 0, 1997 ) . '...';
		}

		$payload = [ 'content' => $content ];
		if ( ! empty( $config['username'] ) ) {
			$payload['username'] = sanitize_text_field( (string) $config['username'] );
		}

		$result = ZapPress_API_Action::execute( [
			'method'  => 'POST',
			'url'     => $webhook_url,
			'headers' => [
				[ 'key' => 'Content-Type', 'value' => 'application/json' ],
			],
			'body'    => wp_json_encode( $payload ),
		] );

		$code = isset( $result['response']['code'] ) ? intval( $result['response']['code'] ) : 0;

		if ( empty( $result['success'] ) ) {
			$retryable = ( 0 === $code || 429 === $code || $code >= 500 );
			if ( 401 === $code || 403 === $code || 404 === $code ) {
				$err = 'Discord Webhook URL was rejected or not found (HTTP ' . $code . ').';
			} elseif ( 400 === $code ) {
				$err = 'Discord rejected the message payload (HTTP 400).';
			} elseif ( 429 === $code ) {
				$err = 'Discord API rate limit exceeded (HTTP 429).';
			} else {
				$err = ! empty( $result['error'] ) ? (string) $result['error'] : ( 'Discord API error (HTTP ' . $code . ').' );
			}
			$err = str_replace( $webhook_url, '[REDACTED_DISCORD_WEBHOOK]', $err );
			return [
				'success'   => false,
				'retryable' => $retryable,
				'error'     => ZapPress_API_Action::sanitize_text( $err ),
			];
		}

		return [
			'success' => true,
			'data'    => [
				'status_code' => $code,
				'sent'        => true,
			],
		];
	}
}
