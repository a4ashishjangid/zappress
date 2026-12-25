<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Brevo Create/Update Contact Action (brevo_create_contact).
 */
class ZapPress_Brevo_Action {

	/**
	 * Create or update a Brevo contact via POST https://api.brevo.com/v3/contacts.
	 *
	 * @param array $config  Step configuration (`connection_id`, `email`, `first_name`, `last_name`, `list_ids`, `update_enabled`).
	 * @param array $context Workflow runtime context.
	 * @return array
	 */
	public static function execute( $config, $context = [] ) {
		$config        = is_array( $config ) ? $config : [];
		$connection_id = isset( $config['connection_id'] ) ? intval( $config['connection_id'] ) : 0;

		$conn = ZapPress_Engine::validate_connection_binding( $connection_id, 'brevo' );
		if ( is_wp_error( $conn ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $conn->get_error_message(),
			];
		}

		$creds   = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
		$api_key = '';
		if ( ! empty( $creds['api_key'] ) ) {
			$api_key = trim( (string) $creds['api_key'] );
		} elseif ( ! empty( $creds['token'] ) ) {
			$api_key = trim( (string) $creds['token'] );
		} elseif ( ! empty( $creds['password'] ) ) {
			$api_key = trim( (string) $creds['password'] );
		}

		if ( '' === $api_key ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Missing Brevo API key in the bound connection.',
			];
		}

		$raw_email = isset( $config['email'] ) ? trim( (string) $config['email'] ) : '';
		$email     = strtolower( $raw_email );
		if ( '' === $email || ! is_email( $email ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing contact email address.',
			];
		}

		$update_enabled = array_key_exists( 'update_enabled', $config ) ? (bool) $config['update_enabled'] : true;

		$attributes = [];
		if ( ! empty( $config['first_name'] ) ) {
			$attributes['FIRSTNAME'] = sanitize_text_field( (string) $config['first_name'] );
		}
		if ( ! empty( $config['last_name'] ) ) {
			$attributes['LASTNAME'] = sanitize_text_field( (string) $config['last_name'] );
		}

		$list_ids = [];
		if ( ! empty( $config['list_ids'] ) ) {
			$raw_lists = is_array( $config['list_ids'] )
				? $config['list_ids']
				: explode( ',', (string) $config['list_ids'] );
			foreach ( $raw_lists as $raw_id ) {
				$id = intval( trim( (string) $raw_id ) );
				if ( $id > 0 ) {
					$list_ids[] = $id;
				}
			}
			$list_ids = array_values( array_unique( $list_ids ) );
		}

		$payload = [
			'email'         => $email,
			'updateEnabled' => $update_enabled,
		];
		if ( ! empty( $attributes ) ) {
			$payload['attributes'] = $attributes;
		}
		if ( ! empty( $list_ids ) ) {
			$payload['listIds'] = $list_ids;
		}

		$result = ZapPress_API_Action::execute( [
			'method'  => 'POST',
			'url'     => 'https://api.brevo.com/v3/contacts',
			'headers' => [
				[ 'key' => 'Content-Type', 'value' => 'application/json' ],
				[ 'key' => 'Accept', 'value' => 'application/json' ],
				[ 'key' => 'api-key', 'value' => $api_key ],
			],
			'body'    => wp_json_encode( $payload ),
		] );

		$code = isset( $result['response']['code'] ) ? intval( $result['response']['code'] ) : 0;

		if ( empty( $result['success'] ) ) {
			$retryable = ( 0 === $code || 429 === $code || $code >= 500 );
			if ( 401 === $code ) {
				$err = 'Brevo API key is invalid or unauthorized (HTTP 401).';
			} elseif ( 403 === $code ) {
				$err = 'Brevo API permissions insufficient for this action (HTTP 403).';
			} elseif ( 404 === $code ) {
				$err = 'Brevo endpoint or list not found (HTTP 404).';
			} elseif ( 400 === $code ) {
				$err = 'Brevo rejected the contact payload (HTTP 400).';
			} elseif ( 429 === $code ) {
				$err = 'Brevo API rate limit exceeded (HTTP 429).';
			} else {
				$err = ! empty( $result['error'] ) ? (string) $result['error'] : ( 'Brevo API error (HTTP ' . $code . ').' );
			}
			$err = str_replace( [ $api_key, $email ], [ '[REDACTED]', '[REDACTED_EMAIL]' ], $err );
			return [
				'success'   => false,
				'retryable' => $retryable,
				'error'     => ZapPress_API_Action::sanitize_text( $err ),
			];
		}

		// Brevo returns 201 with {"id": <int>} for new contacts, or 204 (empty body) when updateEnabled updates an existing contact.
		$raw_body   = isset( $result['response']['raw_body'] ) ? (string) $result['response']['raw_body'] : '';
		$decoded    = '' !== trim( $raw_body ) ? json_decode( $raw_body, true ) : [];
		$contact_id = ( is_array( $decoded ) && isset( $decoded['id'] ) ) ? intval( $decoded['id'] ) : 0;

		if ( 204 !== $code && ( ! is_array( $decoded ) || $contact_id <= 0 ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Brevo API returned an unexpected response without a contact ID.',
			];
		}

		return [
			'success' => true,
			'data'    => [
				'contact_id' => $contact_id,
				'email'      => $email,
				'updated'    => ( 204 === $code ),
			],
		];
	}
}
