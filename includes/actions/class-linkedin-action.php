<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LinkedIn Posts API Action & OAuth Provider Registration (OTD-12).
 */
class ZapPress_LinkedIn_Action {

	const POSTS_ENDPOINT = 'https://api.linkedin.com/rest/posts';
	const DEFAULT_API_VERSION = '202609';

	/**
	 * Register LinkedIn OAuth 2.0 provider endpoints.
	 */
	public static function init() {
		add_filter( 'zappress_oauth_providers', [ __CLASS__, 'register_oauth_provider' ] );
	}

	/**
	 * Provide LinkedIn OAuth 2.0 configuration (Authorization Code flow).
	 * Note: Standard LinkedIn apps do not issue refresh tokens by default.
	 */
	public static function register_oauth_provider( $providers ) {
		if ( ! is_array( $providers ) ) {
			$providers = [];
		}
		$providers['linkedin'] = [
			'authorize_url'    => 'https://www.linkedin.com/oauth/v2/authorization',
			'token_url'        => 'https://www.linkedin.com/oauth/v2/accessToken',
			'userinfo_url'     => 'https://api.linkedin.com/v2/userinfo',
			'scopes'           => [ 'openid', 'profile', 'w_member_social' ],
			'supports_refresh' => false,
		];
		return $providers;
	}

	/**
	 * Execute a LinkedIn text post via POST https://api.linkedin.com/rest/posts.
	 *
	 * @param array $config  Step configuration (connection_id, author, text/commentary, visibility).
	 * @param array $context Workflow runtime context.
	 * @return array
	 */
	public static function execute( $config, $context = [] ) {
		$connection_id = isset( $config['connection_id'] ) ? intval( $config['connection_id'] ) : 0;
		$conn          = ZapPress_Engine::validate_connection_binding( $connection_id, 'linkedin' );
		if ( is_wp_error( $conn ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $conn->get_error_message(),
			];
		}

		$author = isset( $config['author'] ) ? trim( (string) $config['author'] ) : '';
		if ( '' === $author || false !== strpos( $author, 'YOUR_PERSON_ID' ) ) {
			$conn_author = isset( $conn['credentials']['author_urn'] ) ? trim( (string) $conn['credentials']['author_urn'] ) : '';
			if ( '' !== $conn_author && preg_match( '/^urn:li:(person|organization):[A-Za-z0-9_-]+$/', $conn_author ) ) {
				$author = $conn_author;
			}
		}
		if ( '' === $author || false !== strpos( $author, 'YOUR_PERSON_ID' ) || ! preg_match( '/^urn:li:(person|organization):[A-Za-z0-9_-]+$/', $author ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid LinkedIn author URN. Expected urn:li:person:<id> or urn:li:organization:<id>.',
			];
		}

		$text = '';
		if ( isset( $config['text'] ) && '' !== trim( (string) $config['text'] ) ) {
			$text = trim( (string) $config['text'] );
		} elseif ( isset( $config['commentary'] ) && '' !== trim( (string) $config['commentary'] ) ) {
			$text = trim( (string) $config['commentary'] );
		}
		if ( '' === $text ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'LinkedIn post text (commentary) cannot be empty.',
			];
		}

		$visibility = isset( $config['visibility'] ) ? strtoupper( trim( (string) $config['visibility'] ) ) : 'PUBLIC';
		if ( ! in_array( $visibility, [ 'PUBLIC', 'CONNECTIONS' ], true ) ) {
			$visibility = 'PUBLIC';
		}

		$version = preg_replace( '/[^0-9]/', '', (string) apply_filters( 'zappress_linkedin_api_version', self::DEFAULT_API_VERSION ) );
		if ( strlen( $version ) !== 6 ) {
			$version = self::DEFAULT_API_VERSION;
		}

		$auth_cfg = ZapPress_Engine::inject_connection_auth( [
			'connection_id' => $connection_id,
			'method'        => 'POST',
			'url'           => self::POSTS_ENDPOINT,
			'headers'       => [
				[ 'key' => 'Content-Type', 'value' => 'application/json' ],
				[ 'key' => 'LinkedIn-Version', 'value' => $version ],
				[ 'key' => 'X-Restli-Protocol-Version', 'value' => '2.0.0' ],
			],
			'body'          => wp_json_encode( [
				'author'                    => $author,
				'commentary'                => $text,
				'visibility'                => $visibility,
				'distribution'              => [
					'feedDistribution'               => 'MAIN_FEED',
					'targetEntities'                 => [],
					'thirdPartyDistributionChannels' => [],
				],
				'lifecycleState'            => 'PUBLISHED',
				'isReshareDisabledByAuthor' => false,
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
				$err = 'LinkedIn access token is expired or invalid (HTTP 401).';
			} elseif ( 403 === $code ) {
				$err = 'LinkedIn permissions insufficient (HTTP 403; ensure w_member_social scope).';
			} elseif ( 422 === $code ) {
				$err = 'LinkedIn rejected the post payload or author URN (HTTP 422).';
			} elseif ( 429 === $code ) {
				$err = 'LinkedIn API rate limit exceeded (HTTP 429).';
			} else {
				$err = ! empty( $result['error'] ) ? $result['error'] : ( 'LinkedIn API error (HTTP ' . $code . ').' );
			}
			return [
				'success'   => false,
				'retryable' => $retryable,
				'error'     => ZapPress_API_Action::sanitize_text( $err ),
			];
		}

		// LinkedIn returns the created post URN in the x-restli-id response header.
		$post_id     = '';
		$res_headers = isset( $result['response']['headers'] ) && is_array( $result['response']['headers'] ) ? $result['response']['headers'] : [];
		foreach ( $res_headers as $hk => $hv ) {
			if ( 0 === strcasecmp( (string) $hk, 'x-restli-id' ) ) {
				$post_id = is_array( $hv ) ? trim( (string) reset( $hv ) ) : trim( (string) $hv );
				break;
			}
		}
		if ( '' === $post_id && isset( $result['data']['id'] ) ) {
			$post_id = trim( (string) $result['data']['id'] );
		}

		if ( '' === $post_id ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'LinkedIn API returned an unexpected response without a post ID.',
			];
		}

		return [
			'success' => true,
			'data'    => [
				'post_id'    => $post_id,
				'author'     => $author,
				'visibility' => $visibility,
			],
		];
	}
}
