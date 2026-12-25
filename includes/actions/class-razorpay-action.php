<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Razorpay Read-Only Fetch Payment Action (razorpay_fetch_payment).
 */
class ZapPress_Razorpay_Action {

	/**
	 * Fetch Razorpay payment details via GET https://api.razorpay.com/v1/payments/{payment_id}.
	 *
	 * @param array $config  Step configuration (`connection_id`, `payment_id`).
	 * @param array $context Workflow runtime context.
	 * @return array
	 */
	public static function execute( $config, $context = [] ) {
		$config        = is_array( $config ) ? $config : [];
		$connection_id = isset( $config['connection_id'] ) ? intval( $config['connection_id'] ) : 0;

		$conn = ZapPress_Engine::validate_connection_binding( $connection_id, 'razorpay' );
		if ( is_wp_error( $conn ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $conn->get_error_message(),
			];
		}

		$creds      = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
		$key_id     = '';
		$key_secret = '';

		if ( ! empty( $creds['username'] ) ) {
			$key_id = trim( (string) $creds['username'] );
		} elseif ( ! empty( $creds['key_id'] ) ) {
			$key_id = trim( (string) $creds['key_id'] );
		}

		if ( ! empty( $creds['password'] ) ) {
			$key_secret = trim( (string) $creds['password'] );
		} elseif ( ! empty( $creds['key_secret'] ) ) {
			$key_secret = trim( (string) $creds['key_secret'] );
		}

		if ( '' === $key_id || '' === $key_secret ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Missing Razorpay Key ID or Key Secret in the bound connection.',
			];
		}

		$payment_id = isset( $config['payment_id'] ) ? trim( (string) $config['payment_id'] ) : '';
		if ( '' === $payment_id || ! preg_match( '/^[A-Za-z0-9_]+$/', $payment_id ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing Razorpay payment ID.',
			];
		}

		$basic_auth = base64_encode( $key_id . ':' . $key_secret );
		$url        = 'https://api.razorpay.com/v1/payments/' . rawurlencode( $payment_id );

		$result = ZapPress_API_Action::execute( [
			'method'  => 'GET',
			'url'     => $url,
			'headers' => [
				[ 'key' => 'Accept', 'value' => 'application/json' ],
				[ 'key' => 'Authorization', 'value' => 'Basic ' . $basic_auth ],
			],
		] );

		$code = isset( $result['response']['code'] ) ? intval( $result['response']['code'] ) : 0;

		if ( empty( $result['success'] ) ) {
			$retryable = ( 0 === $code || 429 === $code || $code >= 500 );
			if ( 401 === $code ) {
				$err = 'Razorpay credentials are invalid or unauthorized (HTTP 401).';
			} elseif ( 403 === $code ) {
				$err = 'Razorpay permissions insufficient for this payment lookup (HTTP 403).';
			} elseif ( 404 === $code ) {
				$err = 'Razorpay payment ID not found (HTTP 404).';
			} elseif ( 400 === $code ) {
				$err = 'Razorpay rejected the payment lookup request (HTTP 400).';
			} elseif ( 429 === $code ) {
				$err = 'Razorpay API rate limit exceeded (HTTP 429).';
			} else {
				$err = ! empty( $result['error'] ) ? (string) $result['error'] : ( 'Razorpay API error (HTTP ' . $code . ').' );
			}
			$err = str_replace( [ $key_id, $key_secret, $basic_auth ], '[REDACTED]', $err );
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
				'error'     => 'Razorpay API returned an unexpected response without a payment ID.',
			];
		}

		return [
			'success' => true,
			'data'    => [
				'payment_id' => (string) $decoded['id'],
				'status'     => isset( $decoded['status'] ) ? (string) $decoded['status'] : '',
				'method'     => isset( $decoded['method'] ) ? (string) $decoded['method'] : '',
				'amount'     => isset( $decoded['amount'] ) ? intval( $decoded['amount'] ) : 0,
				'currency'   => isset( $decoded['currency'] ) ? (string) $decoded['currency'] : '',
				'captured'   => ! empty( $decoded['captured'] ),
				'order_id'   => isset( $decoded['order_id'] ) ? (string) $decoded['order_id'] : '',
			],
		];
	}
}
