<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Airtable Create Record Action (airtable_create_record).
 */
class ZapPress_Airtable_Action {

	/**
	 * Create a record in an Airtable base table via POST https://api.airtable.com/v0/{baseId}/{tableName}.
	 *
	 * @param array $config  Step configuration (`connection_id`, `base_id`, `table_name`, `fields`).
	 * @param array $context Workflow runtime context.
	 * @return array
	 */
	public static function execute( $config, $context = [] ) {
		$config        = is_array( $config ) ? $config : [];
		$connection_id = isset( $config['connection_id'] ) ? intval( $config['connection_id'] ) : 0;

		$conn = ZapPress_Engine::validate_connection_binding( $connection_id, 'airtable' );
		if ( is_wp_error( $conn ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $conn->get_error_message(),
			];
		}

		$base_id = isset( $config['base_id'] ) ? trim( (string) $config['base_id'] ) : '';
		if ( '' === $base_id || false !== stripos( $base_id, 'YOUR_BASE_ID' ) || ! preg_match( '/^app[A-Za-z0-9_-]+$/', $base_id ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing Airtable base_id (expected an Airtable Base ID starting with "app").',
			];
		}

		$table_name = isset( $config['table_name'] ) ? trim( (string) $config['table_name'] ) : '';
		if ( '' === $table_name || false !== stripos( $table_name, 'YOUR_TABLE' ) || false !== strpos( $table_name, '..' ) || false !== strpos( $table_name, '/' ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing Airtable table_name.',
			];
		}

		$fields = isset( $config['fields'] ) ? $config['fields'] : [];
		if ( is_string( $fields ) ) {
			$decoded_fields = json_decode( $fields, true );
			$fields         = is_array( $decoded_fields ) ? $decoded_fields : [];
		}
		if ( ! is_array( $fields ) || empty( $fields ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Airtable fields must be a non-empty key-value map.',
			];
		}

		$url = 'https://api.airtable.com/v0/' . rawurlencode( $base_id ) . '/' . rawurlencode( $table_name );

		$auth_cfg = ZapPress_Engine::inject_connection_auth( [
			'connection_id' => $connection_id,
			'method'        => 'POST',
			'url'           => $url,
			'headers'       => [
				[ 'key' => 'Content-Type', 'value' => 'application/json' ],
			],
			'body'          => wp_json_encode( [
				'fields' => $fields,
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
				$err = 'Airtable Personal Access Token is invalid or expired (HTTP 401).';
			} elseif ( 403 === $code ) {
				$err = 'Airtable permissions insufficient for this base or table (HTTP 403).';
			} elseif ( 404 === $code ) {
				$err = 'Airtable base or table not found (HTTP 404).';
			} elseif ( 422 === $code ) {
				$err = 'Airtable rejected the record fields payload (HTTP 422).';
			} elseif ( 429 === $code ) {
				$err = 'Airtable API rate limit exceeded (HTTP 429).';
			} else {
				$err = ! empty( $result['error'] ) ? (string) $result['error'] : ( 'Airtable API error (HTTP ' . $code . ').' );
			}
			return [
				'success'   => false,
				'retryable' => $retryable,
				'error'     => ZapPress_API_Action::sanitize_text( $err ),
			];
		}

		$data      = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : [];
		$record_id = isset( $data['id'] ) ? trim( (string) $data['id'] ) : '';
		if ( '' === $record_id ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Airtable API returned an unexpected response without a record ID.',
			];
		}

		return [
			'success' => true,
			'data'    => [
				'record_id'    => $record_id,
				'created_time' => isset( $data['createdTime'] ) ? (string) $data['createdTime'] : '',
			],
		];
	}
}
