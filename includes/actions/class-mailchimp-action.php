<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mailchimp Add/Upsert Subscriber Action (mailchimp_add_subscriber).
 */
class ZapPress_Mailchimp_Action {

	/**
	 * Upsert a Mailchimp list member via PUT https://{dc}.api.mailchimp.com/3.0/lists/{list_id}/members/{md5(email)}.
	 *
	 * @param array $config  Step configuration (`connection_id`, `list_id`, `email`, `first_name`, `last_name`, `status_if_new`).
	 * @param array $context Workflow runtime context.
	 * @return array
	 */
	public static function execute( $config, $context = [] ) {
		$config        = is_array( $config ) ? $config : [];
		$connection_id = isset( $config['connection_id'] ) ? intval( $config['connection_id'] ) : 0;

		$conn = ZapPress_Engine::validate_connection_binding( $connection_id, 'mailchimp' );
		if ( is_wp_error( $conn ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $conn->get_error_message(),
			];
		}

		$creds   = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
		$api_key = '';
		if ( ! empty( $creds['token'] ) ) {
			$api_key = trim( (string) $creds['token'] );
		} elseif ( ! empty( $creds['api_key'] ) ) {
			$api_key = trim( (string) $creds['api_key'] );
		} elseif ( ! empty( $creds['password'] ) ) {
			$api_key = trim( (string) $creds['password'] );
		}

		if ( '' === $api_key || ! preg_match( '/^[A-Za-z0-9]+-([a-z]{2}[0-9]{1,3})$/i', $api_key, $dc_match ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing Mailchimp API Key (expected <key>-<dc>, e.g. ...-us21).',
			];
		}
		$dc = strtolower( $dc_match[1] );

		$list_id = isset( $config['list_id'] ) ? trim( (string) $config['list_id'] ) : '';
		if ( '' === $list_id || false !== stripos( $list_id, 'YOUR_LIST_ID' ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $list_id ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing Mailchimp Audience/List ID.',
			];
		}

		$raw_email = isset( $config['email'] ) ? trim( (string) $config['email'] ) : '';
		$email     = strtolower( $raw_email );
		if ( '' === $email || ! is_email( $email ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing customer email address.',
			];
		}

		// Default to double opt-in ('pending') so creating an order never auto-subscribes without consent.
		$status_if_new = isset( $config['status_if_new'] ) ? strtolower( trim( (string) $config['status_if_new'] ) ) : 'pending';
		if ( ! in_array( $status_if_new, [ 'pending', 'subscribed', 'transactional', 'unsubscribed' ], true ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid Mailchimp status_if_new. Supported: pending, subscribed, transactional, unsubscribed.',
			];
		}

		$merge_fields = [];
		if ( ! empty( $config['first_name'] ) ) {
			$merge_fields['FNAME'] = sanitize_text_field( (string) $config['first_name'] );
		}
		if ( ! empty( $config['last_name'] ) ) {
			$merge_fields['LNAME'] = sanitize_text_field( (string) $config['last_name'] );
		}

		$payload = [
			'email_address' => $email,
			'status_if_new' => $status_if_new,
		];
		if ( ! empty( $merge_fields ) ) {
			$payload['merge_fields'] = $merge_fields;
		}

		$subscriber_hash = md5( $email );
		$url             = 'https://' . $dc . '.api.mailchimp.com/3.0/lists/' . rawurlencode( $list_id ) . '/members/' . $subscriber_hash;

		$result = ZapPress_API_Action::execute( [
			'method'  => 'PUT',
			'url'     => $url,
			'headers' => [
				[ 'key' => 'Content-Type', 'value' => 'application/json' ],
				[ 'key' => 'Authorization', 'value' => 'Basic ' . base64_encode( 'anystring:' . $api_key ) ],
			],
			'body'    => wp_json_encode( $payload ),
		] );

		$code = isset( $result['response']['code'] ) ? intval( $result['response']['code'] ) : 0;

		if ( empty( $result['success'] ) ) {
			$retryable = ( 0 === $code || 429 === $code || $code >= 500 );
			if ( 401 === $code ) {
				$err = 'Mailchimp API key is invalid or disabled (HTTP 401).';
			} elseif ( 403 === $code ) {
				$err = 'Mailchimp permissions insufficient for this audience (HTTP 403).';
			} elseif ( 404 === $code ) {
				$err = 'Mailchimp audience/list not found (HTTP 404).';
			} elseif ( 400 === $code ) {
				$err = 'Mailchimp rejected the subscriber payload (HTTP 400).';
			} elseif ( 429 === $code ) {
				$err = 'Mailchimp API rate limit exceeded (HTTP 429).';
			} else {
				$err = ! empty( $result['error'] ) ? (string) $result['error'] : ( 'Mailchimp API error (HTTP ' . $code . ').' );
			}
			$err = str_replace( [ $api_key, $email ], [ '[REDACTED]', '[REDACTED_EMAIL]' ], $err );
			return [
				'success'   => false,
				'retryable' => $retryable,
				'error'     => ZapPress_API_Action::sanitize_text( $err ),
			];
		}

		$data      = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : [];
		$member_id = isset( $data['id'] ) ? trim( (string) $data['id'] ) : '';
		if ( '' === $member_id || empty( $data['status'] ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Mailchimp API returned an unexpected response without member ID or status.',
			];
		}

		return [
			'success' => true,
			'data'    => [
				'subscriber_id' => $member_id,
				'status'        => sanitize_text_field( (string) $data['status'] ),
				'list_id'       => $list_id,
			],
		];
	}
}
