<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Outbound HTTP API Action Executor class
 */
class ZapPress_API_Action {

	/**
	 * Execute the HTTP request.
	 */
	public static function execute( $config ) {
		$method = isset( $config['method'] ) ? strtoupper( $config['method'] ) : 'GET';
		if ( ! in_array( $method, [ 'GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD' ], true ) ) {
			$method = 'GET';
		}
		$url = isset( $config['url'] ) ? esc_url_raw( $config['url'] ) : '';
		
		// Parse headers array
		$headers = [];
		if ( isset( $config['headers'] ) && is_array( $config['headers'] ) ) {
			foreach ( $config['headers'] as $header ) {
				if ( ! empty( $header['key'] ) ) {
					$headers[ $header['key'] ] = $header['value'];
				}
			}
		}

		$body = isset( $config['body'] ) ? $config['body'] : '';

		// If headers indicate JSON body but body is array, encode it
		foreach ( $headers as $h_name => $h_value ) {
			if ( 0 === strcasecmp( $h_name, 'Content-Type' ) && stripos( (string) $h_value, 'application/json' ) !== false && is_array( $body ) ) {
				$body = wp_json_encode( $body );
				break;
			}
		}

		$args = [
			'method'      => $method,
			'headers'     => $headers,
			'body'        => $body,
			'timeout'     => 30,
			'redirection' => 5,
			'httpversion' => '1.0',
			'blocking'    => true,
			'sslverify'   => apply_filters( 'zappress_sslverify', true ),
		];

		$use_safe = apply_filters( 'zappress_use_safe_http', true, $url );
		$url_check = self::validate_outbound_url( $url );
		if ( is_wp_error( $url_check ) ) {
			return [
				'success'  => false,
				'request'  => [
					'method'  => $method,
					'url'     => self::sanitize_url( $url ),
					'headers' => self::sanitize_headers( $headers ),
					'body'    => self::sanitize_body( $body ),
				],
				'response' => null,
				'data'     => [],
				'error'    => self::sanitize_text( $url_check->get_error_message() ),
			];
		}

		// Validate every redirect hop manually so 30x Location targets cannot bypass SSRF checks.
		$is_gas = 'script.google.com' === strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( $use_safe || $is_gas ) {
			$args['redirection'] = 0;
		}

		$response = $use_safe ? wp_safe_remote_request( $url, $args ) : wp_remote_request( $url, $args );

		$hops = 0;
		$current_url = $url;
		while ( ( $use_safe || $is_gas ) && ! is_wp_error( $response ) && in_array( (int) wp_remote_retrieve_response_code( $response ), [ 301, 302, 303, 307, 308 ], true ) && $hops < 5 ) {
			$location = (string) wp_remote_retrieve_header( $response, 'location' );
			if ( '' === $location ) {
				break;
			}
			// Resolve protocol-relative and root-relative redirects against current URL.
			if ( 0 === strpos( $location, '//' ) ) {
				$parts = wp_parse_url( $current_url );
				$location = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . ':' . $location;
			} elseif ( 0 === strpos( $location, '/' ) ) {
				$parts = wp_parse_url( $current_url );
				$port  = isset( $parts['port'] ) ? ':' . intval( $parts['port'] ) : '';
				$location = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . ( isset( $parts['host'] ) ? $parts['host'] : '' ) . $port . $location;
			}
			$loc_check = self::validate_outbound_url( $location );
			if ( is_wp_error( $loc_check ) ) {
				return [
					'success'  => false,
					'request'  => [
						'method'  => $method,
						'url'     => self::sanitize_url( $url ),
						'headers' => self::sanitize_headers( $headers ),
						'body'    => self::sanitize_body( $body ),
					],
					'response' => null,
					'data'     => [],
					'error'    => 'Redirect blocked: ' . self::sanitize_text( $loc_check->get_error_message() ),
				];
			}
			$hops++;
			$current_url = $location;
			$code = (int) wp_remote_retrieve_response_code( $response );
			// Google Apps Script & 301/302/303 switch to plain GET without original body/content-type.
			if ( $is_gas || in_array( $code, [ 301, 302, 303 ], true ) ) {
				$get_args = [ 'timeout' => 30, 'redirection' => 0, 'sslverify' => $args['sslverify'] ];
				$response = $use_safe ? wp_safe_remote_get( $location, $get_args ) : wp_remote_get( $location, $get_args );
			} else {
				$response = $use_safe ? wp_safe_remote_request( $location, $args ) : wp_remote_request( $location, $args );
			}
		}

		$request_log = [
			'method'  => $method,
			'url'     => self::sanitize_url( $url ),
			'headers' => self::sanitize_headers( $headers ),
			'body'    => self::sanitize_body( $body )
		];

		if ( is_wp_error( $response ) ) {
			return [
				'success'  => false,
				'request'  => $request_log,
				'response' => null,
				'data'     => [],
				'error'    => self::sanitize_text( $response->get_error_message() )
			];
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );
		$response_headers_raw = wp_remote_retrieve_headers( $response );
		$response_headers     = ( is_object( $response_headers_raw ) && method_exists( $response_headers_raw, 'getAll' ) )
			? $response_headers_raw->getAll()
			: (array) $response_headers_raw;

		$response_log = [
			'code'    => $response_code,
			'headers' => self::sanitize_headers( $response_headers ),
			'body'    => self::sanitize_body( $response_body )
		];

		$is_success = ( $response_code >= 200 && $response_code < 300 );
		$parsed_data = [];

		if ( ! empty( $response_body ) ) {
			$decoded = json_decode( $response_body, true );
			if ( json_last_error() === JSON_ERROR_NONE ) {
				$parsed_data = $decoded;
			} else {
				$parsed_data = [ 'raw_body' => $response_body ];
			}
		}

		$error = $is_success ? '' : 'HTTP status ' . $response_code;

		// Google Apps Script answers HTTP 200 even when the script fails, so look at the reply itself:
		// an HTML error page, or the JSON {"ok": false, "error": "..."} that our sheet script returns.
		if ( $is_success && 'script.google.com' === strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) ) {
			if ( preg_match( '/^\s*</', (string) $response_body ) ) {
				$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', '', $response_body ) ) ) );
				$is_success = false;
				$error      = 'Google Apps Script error: ' . ( '' !== $text ? substr( $text, 0, 200 ) : 'unexpected HTML reply' );
			} elseif ( is_array( $parsed_data ) && array_key_exists( 'ok', $parsed_data ) && false === $parsed_data['ok'] ) {
				$is_success = false;
				$error      = 'Google Apps Script error: ' . ( isset( $parsed_data['error'] ) ? substr( (string) $parsed_data['error'], 0, 200 ) : 'the script reported a problem' );
			}
		}

		return [
			'success'  => $is_success,
			'request'  => $request_log,
			'response' => $response_log,
			'data'     => $parsed_data,
			'error'    => self::sanitize_text( $error )
		];
	}

	/**
	 * Validate an outbound URL against SSRF (HTTPS default, private/loopback/link-local/metadata IPs, DNS).
	 *
	 * @param string $url Outbound URL.
	 * @return true|WP_Error True if allowed, WP_Error if blocked.
	 */
	public static function validate_outbound_url( $url ) {
		$parts = wp_parse_url( (string) $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new WP_Error( 'invalid_url', 'Outbound URL must include a valid scheme and host.' );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return new WP_Error( 'url_credentials_blocked', 'Outbound URLs with embedded credentials are not permitted.' );
		}

		$scheme = strtolower( $parts['scheme'] );
		$allow_insecure = apply_filters( 'zappress_allow_insecure_http', false, $url );
		if ( 'https' !== $scheme ) {
			if ( ! ( $allow_insecure && 'http' === $scheme ) ) {
				return new WP_Error( 'insecure_url', 'Only HTTPS outbound URLs are permitted.' );
			}
		}

		if ( ! apply_filters( 'zappress_use_safe_http', true, $url ) ) {
			return true;
		}

		$host = strtolower( trim( $parts['host'], '[]' ) );
		if ( 'localhost' === $host || substr( $host, -6 ) === '.local' || substr( $host, -9 ) === '.internal' ) {
			return new WP_Error( 'ssrf_blocked', 'Outbound requests to local/internal hostnames are blocked.' );
		}

		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			if ( ! self::is_public_ip( $host ) ) {
				return new WP_Error( 'ssrf_blocked', 'Outbound requests to private, loopback, or metadata IP addresses are blocked.' );
			}
			return true;
		}

		$resolved = apply_filters( 'zappress_dns_resolve', null, $host );
		if ( null === $resolved ) {
			$resolved = [];
			if ( function_exists( 'dns_get_record' ) ) {
				$records = @dns_get_record( $host, DNS_A + DNS_AAAA );
				if ( is_array( $records ) ) {
					foreach ( $records as $rec ) {
						if ( ! empty( $rec['ip'] ) ) {
							$resolved[] = $rec['ip'];
						} elseif ( ! empty( $rec['ipv6'] ) ) {
							$resolved[] = $rec['ipv6'];
						}
					}
				}
			}
			if ( empty( $resolved ) && function_exists( 'gethostbynamel' ) ) {
				$v4 = @gethostbynamel( $host );
				if ( is_array( $v4 ) ) {
					$resolved = $v4;
				}
			}
		}

		foreach ( (array) $resolved as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return new WP_Error( 'ssrf_blocked', 'Outbound host resolved to a private, loopback, or metadata IP address.' );
			}
		}

		return true;
	}

	/**
	 * Check whether an IPv4 or IPv6 address is publicly routable.
	 */
	private static function is_public_ip( $ip ) {
		if ( 0 === stripos( $ip, '::ffff:' ) ) {
			$mapped = substr( $ip, 7 );
			if ( filter_var( $mapped, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
				$ip = $mapped;
			}
		}
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Redact sensitive query parameters and path-embedded tokens from URLs in logs.
	 */
	public static function sanitize_url( $url ) {
		if ( empty( $url ) || ! is_string( $url ) ) {
			return $url;
		}
		$url = preg_replace( '~^(https?://)[^/@\s]+@~i', '$1[REDACTED]@', $url );
		$url = preg_replace( '~([?&](?:api_key|apikey|token|key|secret|client_secret|password|access_token|refresh_token|auth)=)[^&#]+~i', '$1[REDACTED]', $url );
		$url = preg_replace( '~/bot[0-9]+:[A-Za-z0-9_-]+(?=/|$)~', '/bot[REDACTED]', $url );
		$url = preg_replace( '~/api/webhooks/[0-9]+/[A-Za-z0-9._-]+~i', '/api/webhooks/[REDACTED]', $url );
		$url = preg_replace( '~/(token|api_key|apikey|secret|access_token)/[^/?#]+~i', '/$1/[REDACTED]', $url );
		return apply_filters( 'zappress_sanitize_url', $url );
	}

	/**
	 * Redact URLs, Bearer/Basic credentials, and key=value secrets from plain-text strings (e.g., error messages).
	 */
	public static function sanitize_text( $text ) {
		if ( empty( $text ) || ! is_string( $text ) ) {
			return $text;
		}
		$text = preg_replace_callback( '#https?://[^\s"\'<>]+#i', function ( $m ) {
			return self::sanitize_url( $m[0] );
		}, $text );
		$text = preg_replace( '/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]{8,}/i', '$1 [REDACTED]', $text );
		$text = preg_replace( '/(^|[&\s,;:(])(token|access_token|refresh_token|id_token|auth_token|api_key|apikey|password|passwd|secret|client_secret|private_key)=([^\s&;,"\']+)/i', '$1$2=[REDACTED]', $text );
		return $text;
	}

	/**
	 * Redact sensitive headers for execution logging.
	 */
	public static function sanitize_headers( $headers ) {
		if ( ! is_array( $headers ) ) {
			return $headers;
		}
		$redacted = [];
		$sensitive_keys = [
			'authorization',
			'proxy-authorization',
			'x-api-key',
			'api-key',
			'apikey',
			'token',
			'x-auth-token',
			'secret',
			'cookie',
			'set-cookie'
		];
		foreach ( $headers as $key => $val ) {
			$lower = strtolower( trim( (string) $key ) );
			$is_sensitive = in_array( $lower, $sensitive_keys, true )
				|| strpos( $lower, 'auth' ) !== false
				|| strpos( $lower, 'token' ) !== false
				|| strpos( $lower, 'secret' ) !== false
				|| strpos( $lower, 'password' ) !== false
				|| strpos( $lower, 'signature' ) !== false;
			$redacted[ $key ] = $is_sensitive ? '[REDACTED]' : $val;
		}
		return $redacted;
	}

	/**
	 * Mask sensitive fields in body before logging.
	 */
	public static function sanitize_body( $body ) {
		if ( empty( $body ) ) {
			return $body;
		}

		$sensitive_keys = [
			'token',
			'access_token',
			'refresh_token',
			'id_token',
			'auth_token',
			'api_key',
			'apikey',
			'password',
			'passwd',
			'secret',
			'client_secret',
			'authorization',
			'private_key',
		];

		if ( is_string( $body ) ) {
			$decoded = json_decode( $body, true );
			if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) {
				return wp_json_encode( self::sanitize_body( $decoded ) );
			}
			// Fallback regex for raw or partial JSON string payloads
			$pattern = '/"(token|access_token|refresh_token|id_token|auth_token|api_key|apikey|password|passwd|secret|client_secret|authorization|private_key)"\s*:\s*(?:"[^"]*"|[^\s,}]+)/i';
			$body = preg_replace( $pattern, '"$1":"[REDACTED]"', $body );
			// Redact form-urlencoded / plain-text key=value secrets and Bearer/Basic tokens while preserving debug prose.
			return self::sanitize_text( $body );
		}

		if ( is_array( $body ) ) {
			$sanitized = [];
			foreach ( $body as $k => $v ) {
				$lower = strtolower( trim( (string) $k ) );
				if ( in_array( $lower, $sensitive_keys, true ) ) {
					$sanitized[ $k ] = '[REDACTED]';
				} else {
					$sanitized[ $k ] = is_array( $v ) ? self::sanitize_body( $v ) : $v;
				}
			}
			return $sanitized;
		}

		return $body;
	}
}
