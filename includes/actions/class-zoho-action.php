<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zoho CRM Upsert Lead Action & Regional OAuth 2.0 Provider (Template #10).
 */
class ZapPress_Zoho_Action {

	const API_VERSION = 'v6';

	/**
	 * Official Zoho regional data center endpoints.
	 *
	 * @return array<string, array{accounts: string, api: string}>
	 */
	public static function data_centers() {
		return [
			'zoho.com'    => [
				'accounts' => 'https://accounts.zoho.com',
				'api'      => 'https://www.zohoapis.com',
			],
			'zoho.eu'     => [
				'accounts' => 'https://accounts.zoho.eu',
				'api'      => 'https://www.zohoapis.eu',
			],
			'zoho.in'     => [
				'accounts' => 'https://accounts.zoho.in',
				'api'      => 'https://www.zohoapis.in',
			],
			'zoho.com.au' => [
				'accounts' => 'https://accounts.zoho.com.au',
				'api'      => 'https://www.zohoapis.com.au',
			],
		];
	}

	/**
	 * Register Zoho OAuth 2.0 provider filter.
	 */
	public static function init() {
		add_filter( 'zappress_oauth_providers', [ __CLASS__, 'register_oauth_provider' ], 10, 3 );
	}

	/**
	 * Validate and resolve a Zoho data center domain without silent fallback.
	 *
	 * @param string $data_center Configured data center domain.
	 * @return array|WP_Error     Regional endpoint map or WP_Error.
	 */
	public static function resolve_data_center( $data_center ) {
		$dc  = strtolower( trim( (string) $data_center ) );
		$dcs = self::data_centers();
		if ( '' === $dc || ! isset( $dcs[ $dc ] ) ) {
			return new WP_Error(
				'unsupported_zoho_data_center',
				'Missing or unsupported Zoho data center. Supported: zoho.com, zoho.eu, zoho.in, zoho.com.au.',
				[ 'status' => 400 ]
			);
		}
		return [
			'data_center' => $dc,
			'accounts'    => $dcs[ $dc ]['accounts'],
			'api'         => $dcs[ $dc ]['api'],
		];
	}

	/**
	 * Validate Zoho OAuth callback `location` and `accounts-server` parameters
	 * against the trusted regional allowlist and stored authorization region.
	 *
	 * @param array  $params      Callback query parameters.
	 * @param string $expected_dc Stored/configured Zoho data center domain.
	 * @return true|WP_Error
	 */
	public static function validate_callback_region( $params, $expected_dc ) {
		$dc_cfg = self::resolve_data_center( $expected_dc );
		if ( is_wp_error( $dc_cfg ) ) {
			return $dc_cfg;
		}

		$location_map = [
			'us' => 'zoho.com',
			'eu' => 'zoho.eu',
			'in' => 'zoho.in',
			'au' => 'zoho.com.au',
		];

		if ( isset( $params['location'] ) && '' !== trim( (string) $params['location'] ) ) {
			$loc = strtolower( trim( (string) $params['location'] ) );
			if ( ! isset( $location_map[ $loc ] ) || $location_map[ $loc ] !== $dc_cfg['data_center'] ) {
				return new WP_Error(
					'oauth_region_mismatch',
					'Zoho OAuth callback location does not match the connection data center.',
					[ 'status' => 400 ]
				);
			}
		}

		if ( isset( $params['accounts-server'] ) && '' !== trim( (string) $params['accounts-server'] ) ) {
			$raw_server = trim( (string) $params['accounts-server'] );
			$parsed     = wp_parse_url( $raw_server );
			if (
				! is_array( $parsed ) ||
				empty( $parsed['scheme'] ) || 'https' !== strtolower( $parsed['scheme'] ) ||
				empty( $parsed['host'] ) ||
				isset( $parsed['port'] ) ||
				isset( $parsed['user'] ) || isset( $parsed['pass'] ) ||
				isset( $parsed['query'] ) || isset( $parsed['fragment'] ) ||
				( isset( $parsed['path'] ) && '' !== $parsed['path'] && '/' !== $parsed['path'] )
			) {
				return new WP_Error(
					'invalid_oauth_accounts_server',
					'Invalid Zoho accounts-server callback parameter.',
					[ 'status' => 400 ]
				);
			}
			$normalized = 'https://' . strtolower( $parsed['host'] );
			if ( ! hash_equals( $dc_cfg['accounts'], $normalized ) ) {
				return new WP_Error(
					'oauth_region_mismatch',
					'Zoho accounts-server does not match the connection data center.',
					[ 'status' => 400 ]
				);
			}
		}

		return true;
	}

	/**
	 * Provide Zoho OAuth 2.0 configuration scoped to the connection's regional data center.
	 */
	public static function register_oauth_provider( $providers, $provider = '', $conn = null ) {
		if ( ! is_array( $providers ) ) {
			$providers = [];
		}
		if ( '' !== $provider && 'zoho' !== strtolower( (string) $provider ) ) {
			return $providers;
		}

		$raw_dc = '';
		if ( is_array( $conn ) && isset( $conn['credentials']['data_center'] ) ) {
			$raw_dc = (string) $conn['credentials']['data_center'];
		}
		$resolved = self::resolve_data_center( $raw_dc );
		if ( is_wp_error( $resolved ) ) {
			$providers['zoho'] = $resolved;
			return $providers;
		}

		$providers['zoho'] = [
			'authorize_url'     => $resolved['accounts'] . '/oauth/v2/auth',
			'token_url'         => $resolved['accounts'] . '/oauth/v2/token',
			'revoke_url'        => $resolved['accounts'] . '/oauth/v2/token/revoke',
			'scopes'            => [ 'ZohoCRM.modules.leads.ALL' ],
			'supports_refresh'  => true,
			'data_center'       => $resolved['data_center'],
			'api_domain'        => $resolved['api'],
			'extra_auth_params' => [
				'access_type' => 'offline',
				'prompt'      => 'consent',
			],
		];

		return $providers;
	}

	/**
	 * Upsert a Zoho CRM lead via POST {api_domain}/crm/v6/Leads/upsert.
	 *
	 * @param array $config  Step configuration (`connection_id`, `email`, `first_name`, `last_name`, `phone`, `lead_source`).
	 * @param array $context Workflow runtime context.
	 * @return array
	 */
	public static function execute( $config, $context = [] ) {
		$config        = is_array( $config ) ? $config : [];
		$connection_id = isset( $config['connection_id'] ) ? intval( $config['connection_id'] ) : 0;

		$conn = ZapPress_Engine::validate_connection_binding( $connection_id, 'zoho' );
		if ( is_wp_error( $conn ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $conn->get_error_message(),
			];
		}

		$creds  = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
		$raw_dc = isset( $creds['data_center'] ) ? (string) $creds['data_center'] : '';
		$dc_cfg = self::resolve_data_center( $raw_dc );
		if ( is_wp_error( $dc_cfg ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $dc_cfg->get_error_message(),
			];
		}

		$token = ZapPress_OAuth::ensure_fresh_token( $connection_id );
		if ( is_wp_error( $token ) ) {
			$code_str  = $token->get_error_code();
			$retryable = in_array( $code_str, [ 'oauth_token_request_failed' ], true );
			return [
				'success'   => false,
				'retryable' => $retryable,
				'error'     => $token->get_error_message(),
			];
		}

		$email = isset( $config['email'] ) ? strtolower( trim( (string) $config['email'] ) ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid or missing customer email address.',
			];
		}

		$first_name  = isset( $config['first_name'] ) ? trim( sanitize_text_field( (string) $config['first_name'] ) ) : '';
		$last_name   = isset( $config['last_name'] ) ? trim( sanitize_text_field( (string) $config['last_name'] ) ) : '';
		$phone       = isset( $config['phone'] ) ? trim( sanitize_text_field( (string) $config['phone'] ) ) : '';
		$lead_source = ! empty( $config['lead_source'] ) ? trim( sanitize_text_field( (string) $config['lead_source'] ) ) : 'WooCommerce';

		if ( '' === $last_name ) {
			$last_name = '' !== $first_name ? $first_name : 'Customer';
		}

		$record = [
			'Email'       => $email,
			'Last_Name'   => $last_name,
			'Lead_Source' => $lead_source,
		];
		if ( '' !== $first_name ) {
			$record['First_Name'] = $first_name;
		}
		if ( '' !== $phone ) {
			$record['Phone'] = $phone;
		}

		$payload = [
			'data'                   => [ $record ],
			'duplicate_check_fields' => [ 'Email' ],
		];

		$url = $dc_cfg['api'] . '/crm/' . self::API_VERSION . '/Leads/upsert';

		$result = ZapPress_API_Action::execute( [
			'method'  => 'POST',
			'url'     => $url,
			'headers' => [
				[ 'key' => 'Content-Type', 'value' => 'application/json' ],
				[ 'key' => 'Accept', 'value' => 'application/json' ],
				[ 'key' => 'Authorization', 'value' => 'Zoho-oauthtoken ' . $token ],
			],
			'body'    => wp_json_encode( $payload ),
		] );

		$code = isset( $result['response']['code'] ) ? intval( $result['response']['code'] ) : 0;

		if ( empty( $result['success'] ) ) {
			$retryable = ( 0 === $code || 429 === $code || $code >= 500 );
			if ( 401 === $code ) {
				$err = 'Zoho CRM OAuth token is invalid or expired (HTTP 401).';
			} elseif ( 403 === $code ) {
				$err = 'Zoho CRM permissions insufficient for Leads upsert (HTTP 403).';
			} elseif ( 404 === $code ) {
				$err = 'Zoho CRM endpoint not found for the selected data center (HTTP 404).';
			} elseif ( 400 === $code ) {
				$err = 'Zoho CRM rejected the lead payload (HTTP 400).';
			} elseif ( 429 === $code ) {
				$err = 'Zoho CRM API rate limit exceeded (HTTP 429).';
			} else {
				$err = ! empty( $result['error'] ) ? (string) $result['error'] : ( 'Zoho CRM API error (HTTP ' . $code . ').' );
			}
			$err = str_replace( [ $token, $email ], [ '[REDACTED]', '[REDACTED_EMAIL]' ], $err );
			return [
				'success'   => false,
				'retryable' => $retryable,
				'error'     => ZapPress_API_Action::sanitize_text( $err ),
			];
		}

		$decoded = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : [];
		if ( empty( $decoded['data'] ) && ! empty( $decoded['raw_body'] ) ) {
			$json_body = json_decode( (string) $decoded['raw_body'], true );
			if ( is_array( $json_body ) ) {
				$decoded = $json_body;
			}
		}

		$item    = ( isset( $decoded['data'][0] ) && is_array( $decoded['data'][0] ) ) ? $decoded['data'][0] : [];
		$lead_id = isset( $item['details']['id'] ) ? trim( (string) $item['details']['id'] ) : '';
		$status  = isset( $item['status'] ) ? strtolower( (string) $item['status'] ) : '';

		if ( 'success' !== $status || '' === $lead_id ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Zoho CRM API returned an unexpected response without a lead ID.',
			];
		}

		return [
			'success' => true,
			'data'    => [
				'lead_id'     => $lead_id,
				'action'      => isset( $item['action'] ) ? (string) $item['action'] : 'upsert',
				'status'      => $status,
				'data_center' => $dc_cfg['data_center'],
			],
		];
	}
}
