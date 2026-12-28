<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Slack Web API Post Message Action (slack_post_message).
 */
class ZapPress_Slack_Action {

	const POST_MESSAGE_ENDPOINT = 'https://slack.com/api/chat.postMessage';

	/**
	 * Send a message to a Slack channel via POST https://slack.com/api/chat.postMessage.
	 *
	 * @param array $config  Step configuration (`connection_id`, `channel`, `text`).
	 * @param array $context Workflow runtime context.
	 * @return array
	 */
	public static function execute( $config, $context = [] ) {
		$config        = is_array( $config ) ? $config : [];
		$connection_id = isset( $config['connection_id'] ) ? intval( $config['connection_id'] ) : 0;

		$conn = ZapPress_Engine::validate_connection_binding( $connection_id, 'slack' );
		if ( is_wp_error( $conn ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $conn->get_error_message(),
			];
		}

		$channel = isset( $config['channel'] ) ? trim( (string) $config['channel'] ) : '';
		if ( '' === $channel ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Slack channel is required.',
			];
		}

		$text = isset( $config['text'] ) ? trim( (string) $config['text'] ) : '';
		if ( '' === $text ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Slack message text cannot be empty.',
			];
		}

		$auth_cfg = ZapPress_Engine::inject_connection_auth( [
			'connection_id' => $connection_id,
			'method'        => 'POST',
			'url'           => self::POST_MESSAGE_ENDPOINT,
			'headers'       => [
				[ 'key' => 'Content-Type', 'value' => 'application/json; charset=utf-8' ],
			],
			'body'          => wp_json_encode( [
				'channel' => $channel,
				'text'    => $text,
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
				$err = 'Slack Bot Token is invalid or expired (HTTP 401).';
			} elseif ( 403 === $code ) {
				$err = 'Slack permissions insufficient (HTTP 403).';
			} elseif ( 429 === $code ) {
				$err = 'Slack API rate limit exceeded (HTTP 429).';
			} else {
				$err = ! empty( $result['error'] ) ? (string) $result['error'] : ( 'Slack API error (HTTP ' . $code . ').' );
			}
			return [
				'success'   => false,
				'retryable' => $retryable,
				'error'     => ZapPress_API_Action::sanitize_text( $err ),
			];
		}

		$data = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : [];
		if ( empty( $data['ok'] ) ) {
			$slack_err = isset( $data['error'] ) ? sanitize_text_field( (string) $data['error'] ) : 'unknown_error';
			$retryable = ( 'ratelimited' === $slack_err || 'internal_error' === $slack_err || 'service_unavailable' === $slack_err );
			return [
				'success'   => false,
				'retryable' => $retryable,
				'error'     => 'Slack API rejected message: ' . $slack_err . '.',
			];
		}

		$ts = isset( $data['ts'] ) ? trim( (string) $data['ts'] ) : '';
		if ( '' === $ts ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Slack API returned an unexpected response without a message timestamp (ts).',
			];
		}

		return [
			'success' => true,
			'data'    => [
				'channel' => isset( $data['channel'] ) ? (string) $data['channel'] : $channel,
				'ts'      => $ts,
			],
		];
	}
}
