<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provider-independent OAuth 2.0 foundation (OTD-08).
 *
 * Handles Authorization Code flow, CSRF state binding, exact redirect URI
 * validation, server-side token exchange, automatic refresh with rotation,
 * and disconnect/revoke without exposing secrets to the browser or logs.
 */
class ZapPress_OAuth {

	const STATE_TTL         = 600; // 10 minutes
	const REFRESH_SKEW      = 60;  // Refresh 60s before expiry
	const TOKEN_TIMEOUT     = 15;  // Strict HTTP timeout (seconds)

	/**
	 * Canonical OAuth callback URL.
	 */
	public static function get_redirect_uri() {
		return rest_url( 'zappress/v1/oauth/callback' );
	}

	/**
	 * Resolve provider OAuth 2.0 endpoints.
	 * Providers are supplied via `zappress_oauth_providers` filter.
	 */
	public static function get_provider_config( $provider, $conn = null ) {
		$key       = strtolower( trim( (string) $provider ) );
		$providers = apply_filters( 'zappress_oauth_providers', [], $key, $conn );
		if ( ! is_array( $providers ) || empty( $providers[ $key ] ) ) {
			return null;
		}
		if ( is_wp_error( $providers[ $key ] ) ) {
			return $providers[ $key ];
		}
		if ( ! is_array( $providers[ $key ] ) ) {
			return null;
		}
		$cfg = $providers[ $key ];
		if ( empty( $cfg['authorize_url'] ) || empty( $cfg['token_url'] ) ) {
			return null;
		}
		return $cfg;
	}

	/**
	 * Start OAuth 2.0 Authorization Code flow for an existing oauth2 connection.
	 *
	 * @param int $connection_id Connection ID.
	 * @param int $user_id       Initiating WordPress user ID.
	 * @return array|WP_Error    [ 'authorize_url' => string ] or WP_Error.
	 */
	public static function start_authorization( $connection_id, $user_id ) {
		$connection_id = intval( $connection_id );
		$user_id       = intval( $user_id );
		$conn          = ZapPress_DB::get_connection( $connection_id );

		if ( ! $conn || 'oauth2' !== $conn['auth_type'] ) {
			return new WP_Error( 'invalid_oauth_connection', 'Connection must exist and use oauth2 auth_type.', [ 'status' => 400 ] );
		}

		$provider = strtolower( (string) $conn['service'] );
		$p_cfg    = self::get_provider_config( $provider, $conn );
		if ( is_wp_error( $p_cfg ) ) {
			return $p_cfg;
		}
		if ( ! $p_cfg ) {
			return new WP_Error( 'unsupported_oauth_provider', 'OAuth 2.0 is not configured for this provider.', [ 'status' => 400 ] );
		}

		$creds = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
		if ( empty( $creds['client_id'] ) || empty( $creds['client_secret'] ) ) {
			return new WP_Error( 'missing_oauth_client', 'Client ID and Client Secret are required.', [ 'status' => 400 ] );
		}

		$auth_check = ZapPress_API_Action::validate_outbound_url( $p_cfg['authorize_url'] );
		if ( is_wp_error( $auth_check ) ) {
			return new WP_Error( 'invalid_authorize_url', $auth_check->get_error_message(), [ 'status' => 400 ] );
		}

		$state        = bin2hex( random_bytes( 32 ) );
		$state_hash   = hash( 'sha256', $state );
		$redirect_uri = self::get_redirect_uri();

		set_transient(
			'zappress_oauth_state_' . $state_hash,
			[
				'state_hash'    => $state_hash,
				'connection_id' => $connection_id,
				'provider'      => $provider,
				'data_center'   => isset( $p_cfg['data_center'] ) ? (string) $p_cfg['data_center'] : '',
				'user_id'       => $user_id,
				'redirect_uri'  => $redirect_uri,
				'created_at'    => time(),
			],
			self::STATE_TTL
		);

		$query = [
			'response_type' => 'code',
			'client_id'     => $creds['client_id'],
			'redirect_uri'  => $redirect_uri,
			'state'         => $state,
		];
		if ( ! empty( $p_cfg['scopes'] ) ) {
			$query['scope'] = is_array( $p_cfg['scopes'] ) ? implode( ' ', $p_cfg['scopes'] ) : (string) $p_cfg['scopes'];
		}
		if ( ! empty( $p_cfg['extra_auth_params'] ) && is_array( $p_cfg['extra_auth_params'] ) ) {
			foreach ( $p_cfg['extra_auth_params'] as $ek => $ev ) {
				$query[ $ek ] = $ev;
			}
		}

		$authorize_url = add_query_arg( $query, $p_cfg['authorize_url'] );

		return [ 'authorize_url' => $authorize_url ];
	}

	/**
	 * Handle OAuth 2.0 callback, validate CSRF state/user/redirect URI, and exchange code.
	 *
	 * @param array $params  Query parameters from callback request.
	 * @param int   $user_id Current authenticated WordPress user ID.
	 * @return array|WP_Error Result array or WP_Error.
	 */
	public static function handle_callback( $params, $user_id ) {
		$allowed_keys = [ 'code', 'state', 'error', 'error_description', 'scope', 'rest_route', 'location', 'accounts-server' ];
		foreach ( array_keys( (array) $params ) as $k ) {
			if ( ! in_array( $k, $allowed_keys, true ) ) {
				return new WP_Error( 'unexpected_callback_param', 'Unexpected OAuth callback parameter.', [ 'status' => 400 ] );
			}
		}

		$state = isset( $params['state'] ) ? trim( (string) $params['state'] ) : '';
		if ( '' === $state || ! preg_match( '/^[a-f0-9]{64}$/', $state ) ) {
			return new WP_Error( 'invalid_oauth_state', 'Invalid or missing OAuth state.', [ 'status' => 403 ] );
		}

		$state_hash = hash( 'sha256', $state );
		$t_key      = 'zappress_oauth_state_' . $state_hash;
		$stored     = get_transient( $t_key );
		delete_transient( $t_key ); // Single-use enforcement.

		if ( ! is_array( $stored ) || empty( $stored['state_hash'] ) || ! hash_equals( $stored['state_hash'], $state_hash ) ) {
			return new WP_Error( 'invalid_oauth_state', 'OAuth state expired or already used.', [ 'status' => 403 ] );
		}

		if ( intval( $stored['user_id'] ) !== intval( $user_id ) ) {
			return new WP_Error( 'oauth_user_mismatch', 'OAuth callback user does not match initiating user.', [ 'status' => 403 ] );
		}

		if ( empty( $stored['redirect_uri'] ) || ! hash_equals( self::get_redirect_uri(), (string) $stored['redirect_uri'] ) ) {
			return new WP_Error( 'oauth_redirect_mismatch', 'OAuth redirect URI mismatch.', [ 'status' => 400 ] );
		}

		$connection_id = intval( $stored['connection_id'] );
		$conn          = ZapPress_DB::get_connection( $connection_id );
		if ( ! $conn || 'oauth2' !== $conn['auth_type'] || strtolower( (string) $conn['service'] ) !== $stored['provider'] ) {
			return new WP_Error( 'oauth_connection_mismatch', 'OAuth connection or provider mismatch.', [ 'status' => 400 ] );
		}

		if ( ! empty( $params['error'] ) ) {
			$safe_err = sanitize_text_field( (string) $params['error'] );
			$creds    = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
			$creds['last_error'] = 'Authorization denied: ' . $safe_err;
			ZapPress_DB::update_connection( $connection_id, [
				'status'      => 'failed',
				'credentials' => $creds,
			] );
			return new WP_Error( 'oauth_provider_error', 'OAuth authorization was denied by provider.', [ 'status' => 400 ] );
		}

		$code = isset( $params['code'] ) ? trim( (string) $params['code'] ) : '';
		if ( '' === $code ) {
			return new WP_Error( 'missing_oauth_code', 'Missing authorization code.', [ 'status' => 400 ] );
		}

		$p_cfg = self::get_provider_config( $stored['provider'], $conn );
		if ( is_wp_error( $p_cfg ) ) {
			return $p_cfg;
		}
		if ( ! $p_cfg ) {
			return new WP_Error( 'unsupported_oauth_provider', 'OAuth provider configuration missing.', [ 'status' => 400 ] );
		}

		if ( 'zoho' === $stored['provider'] && class_exists( 'ZapPress_Zoho_Action' ) ) {
			$expected_dc  = ! empty( $stored['data_center'] ) ? (string) $stored['data_center'] : ( isset( $p_cfg['data_center'] ) ? (string) $p_cfg['data_center'] : '' );
			$region_check = ZapPress_Zoho_Action::validate_callback_region( $params, $expected_dc );
			if ( is_wp_error( $region_check ) ) {
				return $region_check;
			}
		}

		$creds = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
		$token_res = self::request_token( $p_cfg['token_url'], [
			'grant_type'    => 'authorization_code',
			'code'          => $code,
			'redirect_uri'  => $stored['redirect_uri'],
			'client_id'     => isset( $creds['client_id'] ) ? $creds['client_id'] : '',
			'client_secret' => isset( $creds['client_secret'] ) ? $creds['client_secret'] : '',
		] );

		if ( is_wp_error( $token_res ) ) {
			$creds['last_error'] = 'Token exchange failed.';
			ZapPress_DB::update_connection( $connection_id, [
				'status'      => 'failed',
				'credentials' => $creds,
			] );
			return $token_res;
		}

		$creds['access_token']  = $token_res['access_token'];
		if ( ! empty( $token_res['refresh_token'] ) ) {
			$creds['refresh_token'] = $token_res['refresh_token'];
		}
		$creds['expires_at']    = ! empty( $token_res['expires_in'] ) ? time() + intval( $token_res['expires_in'] ) : 0;
		$creds['token_type']    = ! empty( $token_res['token_type'] ) ? sanitize_text_field( $token_res['token_type'] ) : 'Bearer';
		if ( ! empty( $token_res['scope'] ) ) {
			$creds['scope'] = sanitize_text_field( $token_res['scope'] );
		}
		if ( ! empty( $p_cfg['data_center'] ) ) {
			$creds['data_center'] = sanitize_text_field( (string) $p_cfg['data_center'] );
		}
		if ( ! empty( $p_cfg['api_domain'] ) ) {
			$creds['api_domain'] = esc_url_raw( (string) $p_cfg['api_domain'] );
		}
		$creds['redirect_uri']  = $stored['redirect_uri'];
		unset( $creds['last_error'] );

		if ( ! empty( $p_cfg['userinfo_url'] ) ) {
			$identity = self::fetch_member_identity( $p_cfg['userinfo_url'], $creds['access_token'], $stored['provider'] );
			if ( ! empty( $identity['account_label'] ) ) {
				$creds['account_label'] = $identity['account_label'];
			}
			if ( ! empty( $identity['author_urn'] ) ) {
				$creds['author_urn'] = $identity['author_urn'];
			}
		}

		ZapPress_DB::update_connection( $connection_id, [
			'status'      => 'connected',
			'credentials' => $creds,
		] );

		return [
			'connection_id' => $connection_id,
			'provider'      => $stored['provider'],
			'status'        => 'connected',
		];
	}

	/**
	 * Ensure an OAuth 2.0 connection has a fresh access token, refreshing if expired or near expiry.
	 *
	 * @param int $connection_id Connection ID.
	 * @return string|WP_Error   Valid access token or WP_Error.
	 */
	public static function ensure_fresh_token( $connection_id ) {
		$connection_id = intval( $connection_id );
		$conn          = ZapPress_DB::get_connection( $connection_id );
		if ( ! $conn || 'oauth2' !== $conn['auth_type'] ) {
			return new WP_Error( 'invalid_oauth_connection', 'Invalid OAuth 2.0 connection.', [ 'status' => 400 ] );
		}

		$creds = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
		if ( empty( $creds['access_token'] ) ) {
			return new WP_Error( 'oauth_not_connected', 'OAuth 2.0 connection is not authorized.', [ 'status' => 401 ] );
		}

		$expires_at = isset( $creds['expires_at'] ) ? intval( $creds['expires_at'] ) : 0;
		if ( 0 === $expires_at || time() < ( $expires_at - self::REFRESH_SKEW ) ) {
			return $creds['access_token'];
		}

		$lock_name = 'zappress_oauth_refresh_lock_' . $connection_id;
		add_option( $lock_name, time() + 30, '', false );
		try {
			// Re-read after lock in case another process already refreshed.
			$conn  = ZapPress_DB::get_connection( $connection_id );
			$creds = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
			$expires_at = isset( $creds['expires_at'] ) ? intval( $creds['expires_at'] ) : 0;
			if ( ! empty( $creds['access_token'] ) && ( 0 === $expires_at || time() < ( $expires_at - self::REFRESH_SKEW ) ) ) {
				return $creds['access_token'];
			}

			if ( empty( $creds['refresh_token'] ) ) {
				$creds['last_error'] = 'Access token expired and no refresh token is available.';
				ZapPress_DB::update_connection( $connection_id, [ 'status' => 'failed', 'credentials' => $creds ] );
				return new WP_Error( 'oauth_refresh_unavailable', 'OAuth access token expired and cannot be refreshed.', [ 'status' => 401 ] );
			}

			$p_cfg = self::get_provider_config( $conn['service'], $conn );
			if ( is_wp_error( $p_cfg ) ) {
				return $p_cfg;
			}
			if ( ! $p_cfg ) {
				return new WP_Error( 'unsupported_oauth_provider', 'OAuth provider configuration missing.', [ 'status' => 400 ] );
			}

			$token_res = self::request_token( $p_cfg['token_url'], [
				'grant_type'    => 'refresh_token',
				'refresh_token' => $creds['refresh_token'],
				'client_id'     => isset( $creds['client_id'] ) ? $creds['client_id'] : '',
				'client_secret' => isset( $creds['client_secret'] ) ? $creds['client_secret'] : '',
			] );

			if ( is_wp_error( $token_res ) ) {
				$creds['last_error'] = 'Token refresh failed.';
				ZapPress_DB::update_connection( $connection_id, [ 'status' => 'failed', 'credentials' => $creds ] );
				return $token_res;
			}

			$creds['access_token'] = $token_res['access_token'];
			if ( ! empty( $token_res['refresh_token'] ) ) {
				// Support refresh-token rotation.
				$creds['refresh_token'] = $token_res['refresh_token'];
			}
			$creds['expires_at'] = ! empty( $token_res['expires_in'] ) ? time() + intval( $token_res['expires_in'] ) : 0;
			unset( $creds['last_error'] );

			ZapPress_DB::update_connection( $connection_id, [ 'status' => 'connected', 'credentials' => $creds ] );

			return $creds['access_token'];
		} finally {
			delete_option( $lock_name );
		}
	}

	/**
	 * Disconnect (and revoke if supported by provider) an OAuth 2.0 connection.
	 */
	public static function disconnect( $connection_id ) {
		$connection_id = intval( $connection_id );
		$conn          = ZapPress_DB::get_connection( $connection_id );
		if ( ! $conn || 'oauth2' !== $conn['auth_type'] ) {
			return new WP_Error( 'invalid_oauth_connection', 'Invalid OAuth 2.0 connection.', [ 'status' => 400 ] );
		}

		$creds = isset( $conn['credentials'] ) && is_array( $conn['credentials'] ) ? $conn['credentials'] : [];
		$p_cfg = self::get_provider_config( $conn['service'], $conn );
		if ( is_wp_error( $p_cfg ) ) {
			$p_cfg = null;
		}

		if ( $p_cfg && ! empty( $p_cfg['revoke_url'] ) ) {
			$token_to_revoke = ! empty( $creds['refresh_token'] ) ? $creds['refresh_token'] : ( ! empty( $creds['access_token'] ) ? $creds['access_token'] : '' );
			if ( '' !== $token_to_revoke && true === ZapPress_API_Action::validate_outbound_url( $p_cfg['revoke_url'] ) ) {
				wp_safe_remote_post( $p_cfg['revoke_url'], [
					'timeout'     => 10,
					'redirection' => 0,
					'sslverify'   => apply_filters( 'zappress_sslverify', true ),
					'body'        => [
						'token'         => $token_to_revoke,
						'client_id'     => isset( $creds['client_id'] ) ? $creds['client_id'] : '',
						'client_secret' => isset( $creds['client_secret'] ) ? $creds['client_secret'] : '',
					],
				] );
			}
		}

		unset( $creds['access_token'], $creds['refresh_token'], $creds['expires_at'], $creds['scope'], $creds['account_label'], $creds['author_urn'], $creds['last_error'] );

		ZapPress_DB::update_connection( $connection_id, [
			'status'      => 'disconnected',
			'credentials' => $creds,
		] );

		return [ 'status' => 'disconnected' ];
	}

	/**
	 * Perform server-side OAuth token endpoint request with strict timeout and SSRF check.
	 */
	private static function request_token( $token_url, $body ) {
		$check = ZapPress_API_Action::validate_outbound_url( $token_url );
		if ( is_wp_error( $check ) ) {
			return new WP_Error( 'invalid_token_url', $check->get_error_message(), [ 'status' => 400 ] );
		}

		$response = wp_safe_remote_post( $token_url, [
			'timeout'     => self::TOKEN_TIMEOUT,
			'redirection' => 0,
			'sslverify'   => apply_filters( 'zappress_sslverify', true ),
			'headers'     => [ 'Accept' => 'application/json' ],
			'body'        => $body,
		] );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'oauth_token_request_failed', 'OAuth token request failed.', [ 'status' => 502 ] );
		}

		$code = intval( wp_remote_retrieve_response_code( $response ) );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 || ! is_array( $data ) || empty( $data['access_token'] ) ) {
			return new WP_Error( 'oauth_token_exchange_failed', 'OAuth provider rejected token request (HTTP ' . $code . ').', [ 'status' => 401 ] );
		}

		return $data;
	}

	/**
	 * Fetch non-secret authenticated member identity from an OIDC userinfo endpoint.
	 *
	 * @param string $userinfo_url Provider userinfo endpoint.
	 * @param string $access_token OAuth access token.
	 * @param string $provider     Provider slug.
	 * @return array{account_label?: string, author_urn?: string}
	 */
	private static function fetch_member_identity( $userinfo_url, $access_token, $provider ) {
		if ( true !== ZapPress_API_Action::validate_outbound_url( $userinfo_url ) ) {
			return [];
		}

		$response = wp_safe_remote_get( $userinfo_url, [
			'timeout'     => self::TOKEN_TIMEOUT,
			'redirection' => 0,
			'sslverify'   => apply_filters( 'zappress_sslverify', true ),
			'headers'     => [
				'Authorization' => 'Bearer ' . $access_token,
				'Accept'        => 'application/json',
			],
		] );

		if ( is_wp_error( $response ) ) {
			return [];
		}

		$code = intval( wp_remote_retrieve_response_code( $response ) );
		if ( $code < 200 || $code >= 300 ) {
			return [];
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return [];
		}

		$out = [];
		$sub = isset( $data['sub'] ) ? trim( (string) $data['sub'] ) : '';
		if ( '' !== $sub && preg_match( '/^[A-Za-z0-9_-]+$/', $sub ) ) {
			$label = ! empty( $data['name'] ) ? (string) $data['name'] : $sub;
			$out['account_label'] = sanitize_text_field( $label );
			if ( 'linkedin' === strtolower( (string) $provider ) ) {
				$out['author_urn'] = 'urn:li:person:' . $sub;
			}
		} elseif ( ! empty( $data['name'] ) ) {
			$out['account_label'] = sanitize_text_field( (string) $data['name'] );
		}

		return $out;
	}
}
