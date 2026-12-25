<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API Controller for React admin page
 */
class ZapPress_API extends WP_REST_Controller {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'zappress/v1';
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register routes.
	 */
	public function register_routes() {
		// Workflows
		register_rest_route( $this->namespace, '/workflows', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_workflows' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'create_workflow' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
		] );

		register_rest_route( $this->namespace, '/workflows/(?P<id>\d+)', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_workflow' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
			[
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'update_workflow' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
			[
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'delete_workflow' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
		] );

		register_rest_route( $this->namespace, '/workflows/(?P<id>\d+)/run', [
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'run_workflow_now' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
		] );

		register_rest_route( $this->namespace, '/workflows/(?P<id>\d+)/last-trigger', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_last_trigger' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
		] );

		register_rest_route( $this->namespace, '/cf7/forms', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_cf7_forms' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
		] );

		// Connections
		register_rest_route( $this->namespace, '/connections', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_connections' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'create_connection' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
		] );

		register_rest_route( $this->namespace, '/connections/(?P<id>\d+)', [
			[
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'update_connection' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
			[
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'delete_connection' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
		] );

		register_rest_route( $this->namespace, '/connections/(?P<id>\d+)/test', [
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'test_connection' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
		] );

		// Logs
		register_rest_route( $this->namespace, '/logs', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_logs' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			]
		] );

		// Stats
		register_rest_route( $this->namespace, '/stats', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_stats' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			]
		] );

		// API Tester
		register_rest_route( $this->namespace, '/api/test', [
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'test_api_call' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			]
		] );

		// Google Sheets setup check
		register_rest_route( $this->namespace, '/google-sheet/test', [
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'test_google_sheet' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			]
		] );

		// Templates
		register_rest_route( $this->namespace, '/templates', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_templates' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			]
		] );

		// Registered Native Integrations (OTD-10)
		register_rest_route( $this->namespace, '/integrations', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_integrations' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			]
		] );

		// Template Import with Duplicate Detection (OTD-06)
		register_rest_route( $this->namespace, '/templates/import', [
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'import_template' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			]
		] );

		// OAuth 2.0 Endpoints (OTD-08)
		register_rest_route( $this->namespace, '/oauth/connections/(?P<id>\d+)/authorize', [
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'oauth_authorize' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			]
		] );

		register_rest_route( $this->namespace, '/oauth/callback', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'oauth_callback' ],
				'permission_callback' => [ $this, 'oauth_callback_permissions_check' ],
			]
		] );

		register_rest_route( $this->namespace, '/oauth/connections/(?P<id>\d+)/disconnect', [
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'oauth_disconnect' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			]
		] );

		// Settings
		register_rest_route( $this->namespace, '/settings', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_settings' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'update_settings' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			],
		] );

		// Webhook Token Generator (Secure Server-Side Token Generation)
		register_rest_route( $this->namespace, '/webhook/generate-token', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'generate_webhook_token' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			]
		] );

		// Webhook Receiver (Public Access)
		register_rest_route( $this->namespace, '/webhook/(?P<token>[a-zA-Z0-9_-]+)', [
			[
				'methods'             => WP_REST_Server::ALLMETHODS,
				'callback'            => [ $this, 'handle_webhook' ],
				'permission_callback' => '__return_true',
			]
		] );
	}

	const MASK = '********';

	/**
	 * Contact Form 7 forms for the trigger's form picker.
	 */
	public function get_cf7_forms() {
		$active = post_type_exists( 'wpcf7_contact_form' );
		$forms  = [];
		if ( $active ) {
			foreach ( get_posts( [ 'post_type' => 'wpcf7_contact_form', 'numberposts' => 200, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ] ) as $p ) {
				$forms[] = [ 'id' => $p->ID, 'title' => $p->post_title ];
			}
		}
		return new WP_REST_Response( [ 'active' => $active, 'forms' => $forms ], 200 );
	}

	/**
	 * Supported connection auth types.
	 */
	private static function auth_types() {
		return apply_filters( 'zappress_auth_types', [ 'apikey', 'bearer', 'basic', 'custom', 'oauth2' ] );
	}

	/**
	 * Supported workflow trigger types.
	 */
	private static function trigger_types() {
		return apply_filters( 'zappress_trigger_types', [
			'wp_user_registered', 'wp_user_login', 'wp_post_published', 'wp_post_updated', 'wp_comment_added',
			'wc_order_created', 'wc_order_paid', 'wc_order_completed', 'wc_order_refunded', 'wc_product_created', 'wc_product_updated', 'wc_product_review_added', 'wc_low_stock',
			'cf7_form_submitted', 'webhook', 'scheduler', 'zappress_workflow_failed',
		] );
	}

	/**
	 * Validate workflow fields that are present. Returns a WP_Error, or null when valid.
	 */
	private static function validate_workflow_params( $params, $existing_workflow = null ) {
		if ( isset( $params['status'] ) && ! in_array( $params['status'], [ 'active', 'paused' ], true ) ) {
			return new WP_Error( 'invalid_status', 'Status must be "active" or "paused".', [ 'status' => 400 ] );
		}
		if ( isset( $params['trigger_type'] ) && ! in_array( $params['trigger_type'], self::trigger_types(), true ) ) {
			return new WP_Error( 'invalid_trigger', 'Unsupported trigger type.', [ 'status' => 400 ] );
		}
		if ( isset( $params['steps'] ) ) {
			if ( ! is_array( $params['steps'] ) ) {
				return new WP_Error( 'invalid_steps', 'Steps must be a list.', [ 'status' => 400 ] );
			}
			$known = apply_filters( 'zappress_step_types', [ 'api_call', 'openai_ai_action', 'condition', 'send_email', 'create_post', 'response_mapping' ] );
			foreach ( $params['steps'] as $i => $step ) {
				if ( ! is_array( $step ) || empty( $step['type'] ) || ( ! in_array( $step['type'], $known, true ) && null === ZapPress_Integration_Registry::get_action( $step['type'] ) ) ) {
					return new WP_Error( 'invalid_step', sprintf( 'Step %d has an unsupported or missing type.', $i + 1 ), [ 'status' => 400 ] );
				}
				if ( isset( $step['config'] ) && ! is_array( $step['config'] ) ) {
					return new WP_Error( 'invalid_step', sprintf( 'Step %d has an invalid configuration.', $i + 1 ), [ 'status' => 400 ] );
				}
				if ( isset( $step['config']['connection_id'] ) && '' !== (string) $step['config']['connection_id'] ) {
					$expected_service = ZapPress_Integration_Registry::get_action_provider( $step['type'] );
					$conn_check = ZapPress_Engine::validate_connection_binding( $step['config']['connection_id'], $expected_service );
					if ( is_wp_error( $conn_check ) ) {
						return $conn_check;
					}
				}
			}
		}
		if ( isset( $params['trigger_config'] ) && ! is_array( $params['trigger_config'] ) ) {
			return new WP_Error( 'invalid_trigger_config', 'Trigger config must be an object.', [ 'status' => 400 ] );
		}
		$effective_trigger_type = isset( $params['trigger_type'] )
			? $params['trigger_type']
			: ( is_array( $existing_workflow ) && isset( $existing_workflow['trigger_type'] ) ? $existing_workflow['trigger_type'] : '' );
		if ( 'scheduler' === $effective_trigger_type ) {
			$should_validate_sched = ! is_array( $existing_workflow ) || isset( $params['trigger_config'] ) || isset( $params['trigger_type'] );
			if ( $should_validate_sched ) {
				$sched_config = isset( $params['trigger_config'] )
					? $params['trigger_config']
					: ( is_array( $existing_workflow ) && isset( $existing_workflow['trigger_config'] ) ? $existing_workflow['trigger_config'] : [] );
				$sched_check = ZapPress_Scheduler::validate_trigger_config( $sched_config );
				if ( is_wp_error( $sched_check ) ) {
					return $sched_check;
				}
			}
		}
		if ( isset( $params['trigger_config']['signature_mode'] ) ) {
			$sig_mode = sanitize_text_field( $params['trigger_config']['signature_mode'] );
			if ( ! in_array( $sig_mode, [ 'none', 'hmac_sha256' ], true ) ) {
				return new WP_Error( 'invalid_signature_mode', 'Unsupported webhook signature_mode. Supported: none, hmac_sha256.', [ 'status' => 400 ] );
			}
			if ( 'hmac_sha256' === $sig_mode ) {
				$secret_cid = isset( $params['trigger_config']['secret_connection_id'] ) ? $params['trigger_config']['secret_connection_id'] : 0;
				$sec_check  = ZapPress_Engine::validate_connection_binding( $secret_cid );
				if ( is_wp_error( $sec_check ) ) {
					return $sec_check;
				}
			}
		}
		return null;
	}

	/**
	 * Replace secret values with a mask. Structure and header names are kept so the UI
	 * can still show which fields exist, but secret values never leave the server.
	 */
	private static function mask_credentials( $creds ) {
		if ( ! is_array( $creds ) ) {
			return [];
		}
		$public_fields = [ 'client_id', 'data_center', 'api_domain', 'expires_at', 'token_type', 'scope', 'account_label', 'author_urn', 'redirect_uri', 'last_error' ];
		$out = [];
		foreach ( $creds as $key => $val ) {
			if ( 'access_token' === $key || 'refresh_token' === $key ) {
				// Never expose OAuth access or refresh tokens to the browser.
				continue;
			}
			if ( in_array( $key, $public_fields, true ) ) {
				$out[ $key ] = $val;
			} elseif ( is_array( $val ) ) {
				$out[ $key ] = self::mask_credentials( $val );
			} else {
				$out[ $key ] = ( '' === (string) $val || 'key' === $key ) ? $val : self::MASK;
			}
		}
		return $out;
	}

	/**
	 * On update, any value still equal to the mask keeps its stored secret.
	 */
	private static function merge_masked_credentials( $new, $old ) {
		$old = is_array( $old ) ? $old : [];
		foreach ( $new as $key => $val ) {
			if ( is_array( $val ) ) {
				$old_child = isset( $old[ $key ] ) && is_array( $old[ $key ] ) ? $old[ $key ] : [];
				// Header lists: match entries by header name rather than position.
				if ( 'headers' === $key ) {
					$by_name = [];
					foreach ( $old_child as $h ) {
						if ( isset( $h['key'] ) ) {
							$by_name[ $h['key'] ] = isset( $h['value'] ) ? $h['value'] : '';
						}
					}
					foreach ( $val as $i => $h ) {
						if ( isset( $h['value'], $h['key'] ) && self::MASK === $h['value'] ) {
							$val[ $i ]['value'] = isset( $by_name[ $h['key'] ] ) ? $by_name[ $h['key'] ] : '';
						}
					}
					$new[ $key ] = $val;
				} else {
					$new[ $key ] = self::merge_masked_credentials( $val, $old_child );
				}
			} elseif ( self::MASK === $val ) {
				$new[ $key ] = isset( $old[ $key ] ) ? $old[ $key ] : '';
			}
		}
		return $new;
	}

	/**
	 * Webhook tokens must be long enough to be unguessable.
	 */
	private static function is_valid_webhook_token( $token ) {
		return (bool) preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $token );
	}

	/**
	 * Permission check callback.
	 */
	public function permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Permission check for OAuth 2.0 browser redirects (no REST nonce on provider callback).
	 */
	public function oauth_callback_permissions_check( $request ) {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			$uid = (int) wp_validate_auth_cookie( '', 'logged_in' );
		}
		return $uid > 0 && user_can( $uid, 'manage_options' );
	}

	/**
	 * Get Workflows list.
	 */
	public function get_workflows( $request ) {
		$workflows = ZapPress_DB::get_workflows();
		return new WP_REST_Response( $workflows, 200 );
	}

	/**
	 * Get single workflow.
	 */
	public function get_workflow( $request ) {
		$id = intval( $request['id'] );
		$workflow = ZapPress_DB::get_workflow( $id );
		if ( ! $workflow ) {
			return new WP_Error( 'not_found', 'Workflow not found', [ 'status' => 404 ] );
		}
		return new WP_REST_Response( $workflow, 200 );
	}

	/**
	 * Create workflow.
	 */
	public function create_workflow( $request ) {
		$params = $request->get_json_params();
		if ( empty( $params['name'] ) || empty( $params['trigger_type'] ) ) {
			return new WP_Error( 'missing_fields', 'Name and Trigger Type are required', [ 'status' => 400 ] );
		}

		$invalid = self::validate_workflow_params( $params, $workflow );
		if ( $invalid ) {
			return $invalid;
		}

		// Ensure cryptographically secure token and uniqueness for webhook triggers
		if ( $params['trigger_type'] === 'webhook' ) {
			if ( ! isset( $params['trigger_config'] ) || ! is_array( $params['trigger_config'] ) ) {
				$params['trigger_config'] = [];
			}
			if ( empty( $params['trigger_config']['webhook_token'] ) ) {
				$params['trigger_config']['webhook_token'] = wp_generate_password( 32, false, false );
			} else {
				$token = sanitize_text_field( $params['trigger_config']['webhook_token'] );
				if ( ! self::is_valid_webhook_token( $token ) ) {
					return new WP_Error( 'weak_token', 'Webhook token must be 16-64 characters (letters, numbers, - or _).', [ 'status' => 400 ] );
				}
				$existing = ZapPress_DB::get_active_workflow_by_webhook_token( $token, false );
				if ( $existing ) {
					return new WP_Error( 'duplicate_token', 'Webhook token is already in use by another workflow.', [ 'status' => 400 ] );
				}
			}
		}

		$workflow_id = ZapPress_DB::create_workflow( $params );
		if ( ! $workflow_id ) {
			return new WP_Error( 'db_error', 'Failed to create workflow', [ 'status' => 500 ] );
		}

		return new WP_REST_Response( [ 'id' => $workflow_id, 'message' => 'Workflow created successfully' ], 201 );
	}

	/**
	 * Update workflow.
	 */
	public function update_workflow( $request ) {
		$id = intval( $request['id'] );
		$params = $request->get_json_params();

		$workflow = ZapPress_DB::get_workflow( $id );
		if ( ! $workflow ) {
			return new WP_Error( 'not_found', 'Workflow not found', [ 'status' => 404 ] );
		}

		$invalid = self::validate_workflow_params( $params, $workflow );
		if ( $invalid ) {
			return $invalid;
		}

		// Validate webhook token uniqueness on update
		$trigger_type = isset( $params['trigger_type'] ) ? $params['trigger_type'] : $workflow['trigger_type'];
		if ( $trigger_type === 'webhook' && isset( $params['trigger_config']['webhook_token'] ) ) {
			$token = sanitize_text_field( $params['trigger_config']['webhook_token'] );
			if ( ! empty( $token ) ) {
				if ( ! self::is_valid_webhook_token( $token ) ) {
					return new WP_Error( 'weak_token', 'Webhook token must be 16-64 characters (letters, numbers, - or _).', [ 'status' => 400 ] );
				}
				$existing = ZapPress_DB::get_active_workflow_by_webhook_token( $token, false );
				if ( $existing && intval( $existing['id'] ) !== $id ) {
					return new WP_Error( 'duplicate_token', 'Webhook token is already in use by another workflow.', [ 'status' => 400 ] );
				}
			} else {
				$params['trigger_config']['webhook_token'] = wp_generate_password( 32, false, false );
			}
		}

		$updated = ZapPress_DB::update_workflow( $id, $params );
		if ( ! $updated ) {
			return new WP_Error( 'db_error', 'Failed to update workflow or no changes made', [ 'status' => 500 ] );
		}

		return new WP_REST_Response( [ 'message' => 'Workflow updated successfully' ], 200 );
	}

	/**
	 * Delete workflow.
	 */
	public function delete_workflow( $request ) {
		$id = intval( $request['id'] );
		$workflow = ZapPress_DB::get_workflow( $id );
		if ( ! $workflow ) {
			return new WP_Error( 'not_found', 'Workflow not found', [ 'status' => 404 ] );
		}

		$deleted = ZapPress_DB::delete_workflow( $id );
		if ( ! $deleted ) {
			return new WP_Error( 'db_error', 'Failed to delete workflow', [ 'status' => 500 ] );
		}

		return new WP_REST_Response( [ 'message' => 'Workflow deleted successfully' ], 200 );
	}

	/**
	 * Get Connections list.
	 */
	public function get_connections( $request ) {
		$connections = ZapPress_DB::get_connections();
		foreach ( $connections as &$connection ) {
			$connection['credentials'] = self::mask_credentials( $connection['credentials'] );
		}
		unset( $connection );
		return new WP_REST_Response( $connections, 200 );
	}

	/**
	 * Create Connection.
	 */
	public function create_connection( $request ) {
		$params = $request->get_json_params();
		if ( empty( $params['name'] ) || empty( $params['service'] ) || empty( $params['auth_type'] ) ) {
			return new WP_Error( 'missing_fields', 'Name, Service, and Auth Type are required', [ 'status' => 400 ] );
		}

		if ( ! in_array( $params['auth_type'], self::auth_types(), true ) ) {
			return new WP_Error( 'invalid_auth_type', 'Unsupported auth type.', [ 'status' => 400 ] );
		}

		$connection_id = ZapPress_DB::create_connection( $params );
		if ( ! $connection_id ) {
			return new WP_Error( 'db_error', 'Failed to save connection', [ 'status' => 500 ] );
		}

		return new WP_REST_Response( [ 'id' => $connection_id, 'message' => 'Connection added successfully' ], 201 );
	}

	/**
	 * Update Connection.
	 */
	public function update_connection( $request ) {
		$id = intval( $request['id'] );
		$params = $request->get_json_params();

		$connection = ZapPress_DB::get_connection( $id );
		if ( ! $connection ) {
			return new WP_Error( 'not_found', 'Connection not found', [ 'status' => 404 ] );
		}

		if ( isset( $params['auth_type'] ) && ! in_array( $params['auth_type'], self::auth_types(), true ) ) {
			return new WP_Error( 'invalid_auth_type', 'Unsupported auth type.', [ 'status' => 400 ] );
		}

		$same_auth_type = ! isset( $params['auth_type'] ) || $params['auth_type'] === $connection['auth_type'];
		if ( isset( $params['credentials'] ) && is_array( $params['credentials'] ) ) {
			$params['credentials'] = self::merge_masked_credentials( $params['credentials'], $connection['credentials'] );
			if ( $same_auth_type && is_array( $connection['credentials'] ) ) {
				// Preserve existing secrets/tokens (e.g. blank client_secret or OAuth tokens) omitted on edit.
				foreach ( $connection['credentials'] as $k => $v ) {
					if ( ! array_key_exists( $k, $params['credentials'] ) ) {
						$params['credentials'][ $k ] = $v;
					}
				}
				// If Zoho data center changed, clear tokens from the previous region.
				if (
					'zoho' === strtolower( (string) $connection['service'] ) &&
					isset( $params['credentials']['data_center'], $connection['credentials']['data_center'] ) &&
					$params['credentials']['data_center'] !== $connection['credentials']['data_center']
				) {
					unset(
						$params['credentials']['access_token'],
						$params['credentials']['refresh_token'],
						$params['credentials']['expires_at'],
						$params['credentials']['api_domain'],
						$params['credentials']['last_error']
					);
					$params['status'] = 'disconnected';
				}
			}
		}

		$updated = ZapPress_DB::update_connection( $id, $params );
		if ( ! $updated ) {
			return new WP_Error( 'db_error', 'Failed to update connection', [ 'status' => 500 ] );
		}

		return new WP_REST_Response( [ 'message' => 'Connection updated successfully' ], 200 );
	}

	/**
	 * Delete Connection.
	 */
	public function delete_connection( $request ) {
		$id = intval( $request['id'] );
		$connection = ZapPress_DB::get_connection( $id );
		if ( ! $connection ) {
			return new WP_Error( 'not_found', 'Connection not found', [ 'status' => 404 ] );
		}

		$force = $request->get_param( 'force' ) === 'true';

		if ( ! $force ) {
			$slug_legacy = strtolower( str_replace( ' ', '_', $connection['name'] ) );
			$slug        = trim( preg_replace( '/[^a-z0-9]+/', '_', strtolower( $connection['name'] ) ), '_' );
			$service     = strtolower( (string) $connection['service'] );
			$slugs       = array_unique( array_filter( [ $slug, $slug_legacy, $service ] ) );

			$workflows = ZapPress_DB::get_workflows();
			$used_in = [];
			foreach ( $workflows as $w ) {
				$steps = isset( $w['steps'] ) ? $w['steps'] : [];
				foreach ( $steps as $step ) {
					if ( isset( $step['config']['connection_id'] ) && intval( $step['config']['connection_id'] ) === $id ) {
						$used_in[] = $w['name'];
						break;
					}
					$step_json = wp_json_encode( $step );
					$matched_legacy = false;
					foreach ( $slugs as $s ) {
						if ( preg_match( '/\{\{\s*(?:connections|credentials)\.' . preg_quote( $s, '/' ) . '(?:\.|\s*\}\})/i', (string) $step_json ) ) {
							$matched_legacy = true;
							break;
						}
					}
					if ( $matched_legacy ) {
						$used_in[] = $w['name'];
						break;
					}
				}
			}

			if ( ! empty( $used_in ) ) {
				return new WP_REST_Response( [
					'status'    => 'conflict',
					'message'   => 'This connection is currently in use.',
					'workflows' => $used_in
				], 200 );
			}
		}

		$deleted = ZapPress_DB::delete_connection( $id );
		if ( ! $deleted ) {
			return new WP_Error( 'db_error', 'Failed to delete connection', [ 'status' => 500 ] );
		}

		return new WP_REST_Response( [ 'status' => 'success', 'message' => 'Connection deleted successfully' ], 200 );
	}

	/**
	 * Get Logs list.
	 */
	public function get_logs( $request ) {
		$workflow_id = $request->get_param( 'workflow_id' );
		$status = $request->get_param( 'status' );
		$limit = $request->get_param( 'limit' ) ? min( 200, max( 1, intval( $request->get_param( 'limit' ) ) ) ) : 50;
		$page = $request->get_param( 'page' ) ? max( 1, intval( $request->get_param( 'page' ) ) ) : 1;
		$offset = ( $page - 1 ) * $limit;

		$filters = [];
		if ( ! empty( $workflow_id ) ) {
			$filters['workflow_id'] = intval( $workflow_id );
		}
		if ( ! empty( $status ) ) {
			$filters['status'] = sanitize_text_field( $status );
		}

		$logs = ZapPress_DB::get_logs( $filters, $limit, $offset );
		return new WP_REST_Response( $logs, 200 );
	}

	/**
	 * Get Stats summary.
	 */
	public function get_stats( $request ) {
		$stats = ZapPress_DB::get_workflow_stats();
		return new WP_REST_Response( $stats, 200 );
	}

	/**
	 * Test API Call (synchronous sandbox run).
	 */
	public function test_api_call( $request ) {
		$params = $request->get_json_params();
		// New shape: { config, workflow_id?, sample? }. A bare step config is still accepted.
		$config = ( isset( $params['config'] ) && is_array( $params['config'] ) ) ? $params['config'] : $params;
		if ( empty( $config['url'] ) ) {
			return new WP_Error( 'missing_url', 'API URL is required', [ 'status' => 400 ] );
		}

		// Sample trigger data: explicit sample, else the workflow's last real trigger.
		$sample = [];
		if ( isset( $params['sample'] ) && is_array( $params['sample'] ) ) {
			$sample = $params['sample'];
		} elseif ( ! empty( $params['workflow_id'] ) ) {
			$last   = ZapPress_Engine::get_last_trigger( intval( $params['workflow_id'] ) );
			$sample = $last ? $last['data'] : [];
		}

		$prepared = ZapPress_Engine::prepare_api_request( $config, $sample );
		if ( is_wp_error( $prepared ) ) {
			return new WP_REST_Response( [
				'success'     => false,
				'error'       => $prepared->get_error_message(),
				'used_sample' => ! empty( $sample ),
			], 200 );
		}
		$result   = ZapPress_API_Action::execute( $prepared );
		$result['used_sample'] = ! empty( $sample );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Guided setup: send one clearly labelled test row to the user's Google Apps Script web app
	 * and explain, in plain words, what to fix when it does not work.
	 */
	public function test_google_sheet( $request ) {
		$params = $request->get_json_params();
		$url    = isset( $params['url'] ) ? trim( (string) $params['url'] ) : '';
		$fail   = function ( $message ) {
			return new WP_REST_Response( [ 'success' => false, 'message' => $message ], 200 );
		};

		if ( ! preg_match( '#^https://script\.google\.com/macros/s/[A-Za-z0-9_-]+/(exec|dev)$#', $url, $m ) ) {
			return $fail( 'That does not look like a Google web app address. It should start with https://script.google.com/macros/s/ and end with /exec. Copy it from the final screen of the Deploy step.' );
		}
		if ( 'dev' === $m[1] ) {
			return $fail( 'That is the test address (it ends with /dev) and only works for you while signed in. Use the Web app URL that ends with /exec.' );
		}

		$result = ZapPress_API_Action::execute( [
			'method'  => 'POST',
			'url'     => $url,
			'headers' => [ [ 'key' => 'Content-Type', 'value' => 'application/json' ] ],
			'body'    => wp_json_encode( [
				'ZapPress test' => 'Connection test - you can delete this row',
				'Sent at'       => current_time( 'mysql' ),
				'Site'          => home_url(),
			] ),
		] );

		if ( ! empty( $result['success'] ) ) {
			return new WP_REST_Response( [ 'success' => true, 'message' => 'Connected! A test row was added to your sheet. You can delete that row now.' ], 200 );
		}

		$err = (string) ( isset( $result['error'] ) ? $result['error'] : '' );
		if ( false !== stripos( $err, 'doPost' ) || false !== stripos( $err, 'function not found' ) ) {
			$msg = 'Google reached your script, but it has no ZapPress code. Paste the whole script (step 3), click Save, then choose Deploy > Manage deployments > pencil icon > Version: New version > Deploy.';
		} elseif ( preg_match( '/status (302|401|403)|sign in|accounts\.google|authoriz|permission/i', $err ) ) {
			$msg = 'Google is asking for a sign-in. Deploy the web app again and set "Who has access" to Anyone (and "Execute as" to Me), then finish the authorization pop-up.';
		} elseif ( preg_match( '/status 404|not found|unable to open/i', $err ) ) {
			$msg = 'Google could not find that web app. Check the address was copied completely, and that the deployment still exists under Deploy > Manage deployments.';
		} elseif ( false !== stripos( $err, 'Google Apps Script error' ) ) {
			$msg = 'Your script reported a problem: ' . trim( preg_replace( '/^.*Google Apps Script error:\s*/i', '', $err ) ) . ' Open Apps Script > Executions to see details.';
		} else {
			$msg = 'The test did not go through (' . ( '' !== $err ? $err : 'no reply' ) . '). Check the address and your internet connection, then try again.';
		}
		return $fail( $msg );
	}

	/**
	 * Run a workflow immediately using supplied or last-seen trigger data.
	 */
	public function run_workflow_now( $request ) {
		$id       = intval( $request['id'] );
		$workflow = ZapPress_DB::get_workflow( $id );
		if ( ! $workflow ) {
			return new WP_Error( 'not_found', 'Workflow not found', [ 'status' => 404 ] );
		}

		$params = $request->get_json_params();
		if ( isset( $params['sample'] ) && is_array( $params['sample'] ) ) {
			$sample = $params['sample'];
			$source = 'provided';
		} else {
			$last   = ZapPress_Engine::get_last_trigger( $id );
			$sample = $last ? $last['data'] : [];
			$source = $last ? 'last_run' : 'none';
		}

		$ok   = ZapPress_Engine::execute_workflow( $id, $sample, [ 'bypass_dedup' => true ] );
		$logs = ZapPress_DB::get_logs( [ 'workflow_id' => $id ], 1, 0 );
		$log  = $logs ? $logs[0] : null;

		return new WP_REST_Response( [
			'success'     => (bool) $ok,
			'sample'      => $source,
			'error'       => $log ? $log['error_message'] : '',
			'duration_ms' => $log ? intval( $log['duration_ms'] ) : 0,
		], 200 );
	}

	/**
	 * Last real trigger data a workflow received (masked), for sample data and the variable picker.
	 */
	public function get_last_trigger( $request ) {
		$last = ZapPress_Engine::get_last_trigger( intval( $request['id'] ) );
		return new WP_REST_Response( [
			'time' => $last ? intval( $last['time'] ) : null,
			'data' => $last ? $last['data'] : null,
		], 200 );
	}

	/**
	 * Check a saved credential against the service and record the result as its status.
	 */
	public function test_connection( $request ) {
		$id   = intval( $request['id'] );
		$conn = ZapPress_DB::get_connection( $id );
		if ( ! $conn ) {
			return new WP_Error( 'not_found', 'Connection not found', [ 'status' => 404 ] );
		}

		$params = $request->get_json_params();
		$creds  = $conn['credentials'];
		$url    = isset( $params['url'] ) ? esc_url_raw( trim( $params['url'] ) ) : '';

		if ( '' === $url ) {
			$registry_url = ZapPress_Integration_Registry::get_test_url( $conn['service'] );
			$defaults = [
				'stripe'  => 'https://api.stripe.com/v1/balance',
				'hubspot' => 'https://api.hubapi.com/crm/v3/owners?limit=1',
			];
			if ( '' !== $registry_url ) {
				$url = $registry_url;
			} elseif ( isset( $defaults[ $conn['service'] ] ) ) {
				$url = $defaults[ $conn['service'] ];
			} elseif ( 'twilio' === $conn['service'] && ! empty( $creds['username'] ) ) {
				$url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode( $creds['username'] ) . '.json';
			} elseif ( 'zoho' === $conn['service'] && class_exists( 'ZapPress_Zoho_Action' ) ) {
				$dc = isset( $creds['data_center'] ) ? (string) $creds['data_center'] : '';
				$dc_cfg = ZapPress_Zoho_Action::resolve_data_center( $dc );
				if ( is_wp_error( $dc_cfg ) ) {
					return $dc_cfg;
				}
				$url = $dc_cfg['api'] . '/crm/' . ZapPress_Zoho_Action::API_VERSION . '/Leads?per_page=1';
			}
		}
		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
			return new WP_Error( 'needs_url', 'Enter an https:// URL that returns data when the credential is valid (for example a "who am I" or "list" endpoint).', [ 'status' => 400 ] );
		}

		$prepared = ZapPress_Engine::inject_connection_auth( [
			'connection_id' => $id,
			'method'        => 'GET',
			'url'           => $url,
			'headers'       => [],
		] );
		if ( is_wp_error( $prepared ) ) {
			return new WP_REST_Response( [
				'success' => false,
				'status'  => $conn['status'],
				'message' => $prepared->get_error_message(),
			], 200 );
		}
		$result = ZapPress_API_Action::execute( $prepared );
		$code   = isset( $result['response']['code'] ) ? intval( $result['response']['code'] ) : 0;

		if ( $result['success'] ) {
			ZapPress_DB::update_connection( $id, [ 'status' => 'connected' ] );
			return new WP_REST_Response( [ 'success' => true, 'status' => 'connected', 'message' => 'Connection works (HTTP ' . $code . ').' ], 200 );
		}

		if ( 401 === $code || 403 === $code ) {
			ZapPress_DB::update_connection( $id, [ 'status' => 'failed' ] );
			return new WP_REST_Response( [ 'success' => false, 'status' => 'failed', 'message' => 'The service rejected these credentials (HTTP ' . $code . '). Check the key or token.' ], 200 );
		}

		// Network error or an unrelated status: the credential itself isn't proven bad.
		$why = $code ? 'HTTP ' . $code : $result['error'];
		return new WP_REST_Response( [ 'success' => false, 'status' => $conn['status'], 'message' => 'Could not verify: ' . $why . '. If this test URL does not suit the service, try a different one.' ], 200 );
	}

	/**
	 * Generate a cryptographically secure token for incoming webhooks.
	 */
	public function generate_webhook_token( $request ) {
		$token = wp_generate_password( 32, false, false );
		return new WP_REST_Response( [ 'token' => $token ], 200 );
	}

	/**
	 * Handle incoming webhook calls and execute matching active workflows.
	 */
	public function handle_webhook( $request ) {
		$token = sanitize_text_field( $request['token'] );
		$matched_workflow = ZapPress_DB::get_active_workflow_by_webhook_token( $token );

		if ( ! $matched_workflow ) {
			return new WP_Error( 'not_found', 'Invalid or inactive webhook token', [ 'status' => 404 ] );
		}

		$raw_body = (string) $request->get_body();
		$t_cfg    = isset( $matched_workflow['trigger_config'] ) && is_array( $matched_workflow['trigger_config'] ) ? $matched_workflow['trigger_config'] : [];
		$sig_mode = isset( $t_cfg['signature_mode'] ) ? $t_cfg['signature_mode'] : 'none';

		if ( 'hmac_sha256' === $sig_mode ) {
			$secret_cid = isset( $t_cfg['secret_connection_id'] ) ? intval( $t_cfg['secret_connection_id'] ) : 0;
			$conn       = $secret_cid > 0 ? ZapPress_DB::get_connection( $secret_cid ) : null;
			$secret     = '';
			if ( $conn && ! empty( $conn['credentials'] ) ) {
				foreach ( [ 'token', 'api_key', 'secret', 'password' ] as $k ) {
					if ( ! empty( $conn['credentials'][ $k ] ) ) {
						$secret = (string) $conn['credentials'][ $k ];
						break;
					}
				}
			}
			if ( '' === $secret ) {
				return new WP_Error( 'webhook_verification_failed', 'Webhook signature verification failed.', [ 'status' => 401 ] );
			}

			$header_name = ! empty( $t_cfg['signature_header'] ) ? (string) $t_cfg['signature_header'] : 'X-ZapPress-Signature';
			$provided    = trim( (string) $request->get_header( $header_name ) );
			if ( '' === $provided ) {
				return new WP_Error( 'missing_signature', 'Missing webhook signature.', [ 'status' => 401 ] );
			}

			if ( preg_match( '/^(?:sha256=)?([a-f0-9]{64})$/i', $provided, $m ) ) {
				$provided_hex = strtolower( $m[1] );
			} else {
				return new WP_Error( 'invalid_signature', 'Invalid webhook signature.', [ 'status' => 403 ] );
			}

			$expected_hex = hash_hmac( 'sha256', $raw_body, $secret );
			if ( ! hash_equals( $expected_hex, $provided_hex ) ) {
				return new WP_Error( 'invalid_signature', 'Invalid webhook signature.', [ 'status' => 403 ] );
			}
		}

		// Compile incoming webhook parameters context
		$context = [
			'headers' => $request->get_headers(),
			'query'   => $request->get_query_params(),
			'body'    => $request->get_json_params() ?: ( $request->get_body_params() ?: $raw_body ),
		];

		$idem_header = trim( (string) ( $request->get_header( 'X-Idempotency-Key' ) ?: $request->get_header( 'Idempotency-Key' ) ) );

		// Trigger workflow execution with explicit outcome propagation (no log-query race)
		$outcome = null;
		$success = ZapPress_Engine::execute_workflow( $matched_workflow['id'], $context, [
			'idempotency_key' => $idem_header,
			'raw_body'        => $raw_body,
		], $outcome );

		if ( $success ) {
			return new WP_REST_Response( [
				'status'  => 'success',
				'message' => 'Workflow triggered successfully.'
			], 200 );
		}
		if ( 'suppressed' === $outcome ) {
			return new WP_REST_Response( [
				'status'  => 'suppressed',
				'message' => 'Duplicate webhook delivery ignored.'
			], 200 );
		}
		return new WP_REST_Response( [
			'status'  => 'failed',
			'message' => 'Workflow execution encountered errors.'
		], 500 );
	}

	/**
	 * Start OAuth 2.0 authorization for a connection.
	 */
	public function oauth_authorize( $request ) {
		$res = ZapPress_OAuth::start_authorization( intval( $request['id'] ), get_current_user_id() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( $res, 200 );
	}

	/**
	 * Handle OAuth 2.0 callback and redirect back to ZapPress Connections page.
	 */
	public function oauth_callback( $request ) {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			$uid = (int) wp_validate_auth_cookie( '', 'logged_in' );
		}
		$res = ZapPress_OAuth::handle_callback( $request->get_query_params(), $uid );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$redirect = add_query_arg(
			[
				'page'         => 'zappress-platform',
				'tab'          => 'connections',
				'oauth_status' => 'connected',
				'connection'   => intval( $res['connection_id'] ),
			],
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Disconnect an OAuth 2.0 connection.
	 */
	public function oauth_disconnect( $request ) {
		$res = ZapPress_OAuth::disconnect( intval( $request['id'] ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( $res, 200 );
	}

	/**
	 * Get registered native integrations metadata.
	 */
	public function get_integrations( $request ) {
		return new WP_REST_Response( array_values( ZapPress_Integration_Registry::all() ), 200 );
	}

	/**
	 * Recursively normalize associative array key order and strip volatile fields for template comparison.
	 */
	private static function normalize_for_signature( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$volatile = [ 'webhook_token', '_template_id', '_template_version', 'created_at', 'updated_at' ];
		$is_list  = array_keys( $value ) === range( 0, count( $value ) - 1 );
		if ( $is_list ) {
			return array_map( [ __CLASS__, 'normalize_for_signature' ], $value );
		}
		$out = [];
		foreach ( $value as $k => $v ) {
			if ( in_array( $k, $volatile, true ) ) {
				continue;
			}
			$out[ $k ] = self::normalize_for_signature( $v );
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Deterministic structural signature for a workflow's trigger, config, and steps.
	 */
	private static function template_structure_signature( $trigger_type, $trigger_config, $steps ) {
		$payload = [
			'trigger_type'   => strtolower( (string) $trigger_type ),
			'trigger_config' => self::normalize_for_signature( is_array( $trigger_config ) ? $trigger_config : [] ),
			'steps'          => self::normalize_for_signature( is_array( $steps ) ? $steps : [] ),
		];
		return hash( 'sha256', (string) wp_json_encode( $payload ) );
	}

	/**
	 * Find an existing workflow that matches a template by _template_id or normalized config (OTD-06).
	 *
	 * @param string $template_id    Template identifier.
	 * @param string $trigger_type   Trigger type.
	 * @param array  $trigger_config Trigger config.
	 * @param array  $steps          Step definitions.
	 * @return array|null Matching workflow row or null.
	 */
	public static function find_duplicate_template_workflow( $template_id, $trigger_type, $trigger_config, $steps ) {
		$tid        = sanitize_text_field( (string) $template_id );
		$target_sig = self::template_structure_signature( $trigger_type, $trigger_config, $steps );
		foreach ( ZapPress_DB::get_workflows() as $w ) {
			$tcfg = isset( $w['trigger_config'] ) && is_array( $w['trigger_config'] ) ? $w['trigger_config'] : [];
			if ( '' !== $tid && isset( $tcfg['_template_id'] ) && $tcfg['_template_id'] === $tid ) {
				return $w;
			}
			$w_sig = self::template_structure_signature(
				isset( $w['trigger_type'] ) ? $w['trigger_type'] : '',
				$tcfg,
				isset( $w['steps'] ) ? $w['steps'] : []
			);
			if ( $w_sig === $target_sig ) {
				return $w;
			}
		}
		return null;
	}

	/**
	 * Import a workflow template safely (paused by default, with duplicate detection).
	 */
	public function import_template( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) || empty( $params['name'] ) || empty( $params['trigger_type'] ) ) {
			return new WP_Error( 'missing_fields', 'Template name and trigger_type are required.', [ 'status' => 400 ] );
		}

		$template_id = isset( $params['template_id'] ) ? sanitize_text_field( (string) $params['template_id'] ) : '';
		$force       = ! empty( $params['force'] );
		$steps       = isset( $params['steps'] ) && is_array( $params['steps'] ) ? $params['steps'] : [];

		$invalid = self::validate_workflow_params( [
			'name'           => $params['name'],
			'trigger_type'   => $params['trigger_type'],
			'trigger_config' => isset( $params['trigger_config'] ) && is_array( $params['trigger_config'] ) ? $params['trigger_config'] : [],
			'steps'          => $steps,
			'status'         => 'paused',
		] );
		if ( $invalid ) {
			return $invalid;
		}

		if ( ! $force ) {
			$tcfg_in  = isset( $params['trigger_config'] ) && is_array( $params['trigger_config'] ) ? $params['trigger_config'] : [];
			$existing = self::find_duplicate_template_workflow( $template_id, $params['trigger_type'], $tcfg_in, $steps );
			if ( $existing ) {
				return new WP_REST_Response( [
					'status'            => 'duplicate',
					'message'           => sprintf( 'An equivalent workflow ("%s") already exists.', $existing['name'] ),
					'existing_workflow' => [
						'id'     => intval( $existing['id'] ),
						'name'   => $existing['name'],
						'status' => $existing['status'],
					],
				], 200 );
			}
		}

		$trigger_config = isset( $params['trigger_config'] ) && is_array( $params['trigger_config'] ) ? $params['trigger_config'] : [];
		if ( '' !== $template_id ) {
			$trigger_config['_template_id'] = $template_id;
		}
		$trigger_config['_template_version'] = isset( $params['template_version'] ) ? sanitize_text_field( (string) $params['template_version'] ) : '1.0.0';

		if ( 'webhook' === $params['trigger_type'] && empty( $trigger_config['webhook_token'] ) ) {
			$trigger_config['webhook_token'] = wp_generate_password( 32, false, false );
		}

		$wf_id = ZapPress_DB::create_workflow( [
			'name'           => sanitize_text_field( $params['name'] ),
			'description'    => isset( $params['description'] ) ? sanitize_textarea_field( $params['description'] ) : '',
			'trigger_type'   => sanitize_text_field( $params['trigger_type'] ),
			'trigger_config' => $trigger_config,
			'steps'          => $steps,
			'status'         => 'paused', // Always paused on import.
		] );

		if ( ! $wf_id ) {
			return new WP_Error( 'db_error', 'Failed to import template.', [ 'status' => 500 ] );
		}

		return new WP_REST_Response( [
			'status'  => 'created',
			'id'      => $wf_id,
			'message' => 'Template imported as paused workflow.',
		], 201 );
	}

	/**
	 * Canonical workflow template categories (stable ID => display label).
	 *
	 * @return array<string, array{id: string, label: string, description: string}>
	 */
	public static function template_categories() {
		return [
			'ai_content' => [
				'id'          => 'ai_content',
				'label'       => __( 'AI & Content Automation', 'zappress' ),
				'description' => __( 'AI writing, summarization, translation, SEO, social drafting, and review analysis.', 'zappress' ),
			],
			'woocommerce' => [
				'id'          => 'woocommerce',
				'label'       => __( 'WooCommerce & E-commerce', 'zappress' ),
				'description' => __( 'Order confirmations, payments, refunds, inventory alerts, and VIP customer tracking.', 'zappress' ),
			],
			'crm_leads' => [
				'id'          => 'crm_leads',
				'label'       => __( 'CRM & Lead Management', 'zappress' ),
				'description' => __( 'Sync customers, leads, and form submissions to HubSpot, Brevo, and Zoho CRM.', 'zappress' ),
			],
			'marketing_social' => [
				'id'          => 'marketing_social',
				'label'       => __( 'Marketing & Social Media', 'zappress' ),
				'description' => __( 'Social sharing and email audience marketing automation.', 'zappress' ),
			],
			'communication' => [
				'id'          => 'communication',
				'label'       => __( 'Communication & Notifications', 'zappress' ),
				'description' => __( 'Team alerts and notifications via Telegram, Slack, and Discord.', 'zappress' ),
			],
			'forms_data' => [
				'id'          => 'forms_data',
				'label'       => __( 'Forms & Data Management', 'zappress' ),
				'description' => __( 'Log forms, webhooks, and orders into Google Sheets, Airtable, and Notion.', 'zappress' ),
			],
		];
	}

	/**
	 * Get prebuilt templates library.
	 */
	public function get_templates( $request ) {
		$templates = [
			[
				'id'             => 'woocommerce_hubspot_sync',
				'name'           => __( 'WooCommerce to HubSpot CRM Sync', 'zappress' ),
				'description'    => __( 'Automatically push WooCommerce new order details to HubSpot CRM contacts database in real time.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'Database',
				'color'          => 'from-orange-500 to-amber-600',
				'requires'       => [ [ 'slug' => 'hubspot', 'label' => 'HubSpot credential (Bearer token)' ] ],
				'trigger_type'   => 'wc_order_created',
				'trigger_config' => (object) [],
				'steps'          => [
					[
						'id'     => 'step_crm_post',
						'type'   => 'api_call',
						'config' => [
							'method'  => 'POST',
							'url'     => 'https://api.hubapi.com/crm/v3/objects/contacts/batch/upsert',
							'headers' => [
								[ 'key' => 'Content-Type', 'value' => 'application/json' ],
								[ 'key' => 'Authorization', 'value' => 'Bearer {{connections.hubspot.token}}' ]
							],
							'body'    => "{\n  \"inputs\": [\n    {\n      \"id\": \"{{trigger.billing_email}}\",\n      \"idProperty\": \"email\",\n      \"properties\": {\n        \"email\": \"{{trigger.billing_email}}\",\n        \"firstname\": \"{{trigger.billing_first_name}}\",\n        \"lastname\": \"{{trigger.billing_last_name}}\"\n      }\n    }\n  ]\n}"
						]
					],
					[
						'id'     => 'step_map_meta',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'      => '{{steps.step_crm_post.results.0.id}}',
							'destination_type'  => 'post_meta',
							'destination_key'   => '_hubspot_contact_id',
							'target_id'         => '{{trigger.order_id}}',
							'require_non_empty' => true
						]
					]
				]
			],
			[
				'id'             => 'post_linkedin_ai_share',
				'name'           => __( 'WordPress Post Auto-Summarize & Share', 'zappress' ),
				'description'    => __( 'Generate an AI summary of a newly published WordPress post using OpenAI, then automatically post it to LinkedIn.', 'zappress' ),
				'category'       => 'AI & Social',
				'icon'           => 'Sparkles',
				'color'          => 'from-blue-500 to-indigo-600',
				'requires'       => [
					[ 'slug' => 'openai', 'label' => 'OpenAI credential (Bearer token)' ],
					[ 'slug' => 'linkedin', 'label' => 'a credential named "LinkedIn" (Bearer token)' ],
				],
				'trigger_type'   => 'wp_post_published',
				'trigger_config' => (object) [],
				'steps'          => [
					[
						'id'     => 'step_ai_summary',
						'type'   => 'openai_ai_action',
						'config' => [
							'connection_id' => '',
							'ai_task'       => 'summary',
							'prompt'        => "Title: {{trigger.post_title}}\nContent: {{trigger.post_content}}"
						]
					],
					[
						'id'     => 'step_linkedin_share',
						'type'   => 'linkedin_create_post',
						'config' => [
							'connection_id' => '',
							'author'        => 'urn:li:person:YOUR_PERSON_ID',
							'visibility'    => 'PUBLIC',
							'text'          => '{{steps.step_ai_summary.text}} - Read more at {{trigger.post_url}}'
						]
					]
				]
			],
			[
				'id'             => 'webhook_google_sheets_lead',
				'name'           => __( 'Contact Lead Webhook to Google Sheets', 'zappress' ),
				'description'    => __( 'Receive custom inbound webhook payloads and write details straight to a Google Spreadsheet row.', 'zappress' ),
				'category'       => 'Lead Gen',
				'icon'           => 'FileSpreadsheet',
				'color'          => 'from-emerald-500 to-teal-600',
				'requires'       => [],
				'trigger_type'   => 'webhook',
				// Empty on purpose: a unique random token is generated when the workflow is created.
				'trigger_config' => [
					'webhook_token' => ''
				],
				'steps'          => [
					[
						'id'     => 'step_gsheet_post',
						'type'   => 'api_call',
						'config' => [
							'method'  => 'POST',
							'url'     => 'https://script.google.com/macros/s/YOUR_MACRO_ID/exec',
							'headers' => [
								[ 'key' => 'Content-Type', 'value' => 'application/json' ]
							],
							'body'    => "{\n  \"name\": \"{{trigger.body.name}}\",\n  \"email\": \"{{trigger.body.email}}\",\n  \"message\": \"{{trigger.body.message}}\",\n  \"site_url\": \"{{site.url}}\"\n}"
						]
					]
				]
			],
			[
				'id'             => 'cf7_google_sheets',
				'name'           => __( 'Contact Form 7 to Google Sheets', 'zappress' ),
				'description'    => __( 'Add a new row to a Google Sheet every time someone submits a Contact Form 7 form.', 'zappress' ),
				'category'       => 'Lead Gen',
				'icon'           => 'FileSpreadsheet',
				'color'          => 'from-emerald-500 to-teal-600',
				'requires'       => [],
				// form_id 0 = any form. Pick a specific form in the workflow editor.
				'trigger_type'   => 'cf7_form_submitted',
				'trigger_config' => [ 'form_id' => 0 ],
				'steps'          => [
					[
						'id'     => 'step_cf7_sheet',
						'type'   => 'api_call',
						'config' => [
							'method'  => 'POST',
							// Replace with your Google Apps Script web app URL.
							'url'     => 'https://script.google.com/macros/s/YOUR_MACRO_ID/exec',
							'headers' => [
								[ 'key' => 'Content-Type', 'value' => 'application/json' ]
							],
							'body'    => "{\n  \"Submitted at\": \"{{trigger.submitted_at}}\",\n  \"Form\": \"{{trigger.form_title}}\",\n  \"Name\": \"{{trigger.fields.your-name}}\",\n  \"Email\": \"{{trigger.fields.your-email}}\",\n  \"Subject\": \"{{trigger.fields.your-subject}}\",\n  \"Message\": \"{{trigger.fields.your-message}}\",\n  \"Page\": \"{{trigger.page_url}}\"\n}"
						]
					]
				]
			],
			[
				'id'             => 'openai_auto_seo_description',
				'name'           => __( 'Auto-Generate SEO Title & Meta Description', 'zappress' ),
				'description'    => __( 'Leverage OpenAI to review new post content, generate an SEO description, and store it in post metadata.', 'zappress' ),
				'category'       => 'AI & Social',
				'icon'           => 'Sparkles',
				'color'          => 'from-purple-500 to-pink-600',
				'requires'       => [ [ 'slug' => 'openai', 'label' => 'OpenAI credential (Bearer token)' ] ],
				'trigger_type'   => 'wp_post_published',
				'trigger_config' => (object) [],
				'steps'          => [
					[
						'id'     => 'step_ai_meta',
						'type'   => 'openai_ai_action',
						'config' => [
							'connection_id' => '',
							'ai_task'       => 'description',
							'prompt'        => "Content: {{trigger.post_content}}"
						]
					],
					[
						'id'     => 'step_store_seo',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'     => '{{steps.step_ai_meta.text}}',
							'destination_type' => 'post_meta',
							'destination_key'  => '_yoast_wpseo_metadesc',
							'target_id'        => '{{trigger.post_id}}'
						]
					]
				]
			],
			[
				'id'             => 'webhook_openai_blog_post',
				'name'           => __( 'AI Blog Post Generator from Webhook', 'zappress' ),
				'description'    => __( 'Receive a topic or brief via inbound webhook, generate a full article with OpenAI, and save it as a WordPress draft.', 'zappress' ),
				'category'       => 'AI & Social',
				'icon'           => 'Sparkles',
				'color'          => 'from-purple-500 to-indigo-600',
				'requires'       => [ [ 'slug' => 'openai', 'label' => 'OpenAI credential (Bearer token)' ] ],
				'trigger_type'   => 'webhook',
				// Empty on purpose: a unique random token is generated when the workflow is created.
				'trigger_config' => [
					'webhook_token' => ''
				],
				'steps'          => [
					[
						'id'     => 'step_ai_blog',
						'type'   => 'openai_ai_action',
						'config' => [
							'connection_id' => '',
							'ai_task'       => 'blog',
							'prompt'        => "Write a well-structured blog post.\nTopic: {{trigger.topic}}\nOutline: {{trigger.outline}}\nTone: {{trigger.tone}}"
						]
					],
					[
						'id'     => 'step_create_draft',
						'type'   => 'create_post',
						'config' => [
							'title'       => '{{trigger.topic}}',
							'content'     => '{{steps.step_ai_blog.text}}',
							'post_type'   => 'post',
							'post_status' => 'draft'
						]
					],
					[
						'id'     => 'step_map_topic',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'     => '{{trigger.topic}}',
							'destination_type' => 'post_meta',
							'destination_key'  => '_zappress_ai_topic',
							'target_id'        => '{{steps.step_create_draft.post_id}}'
						]
					]
				]
			],
			[
				'id'             => 'woocommerce_ai_product_description',
				'name'           => __( 'AI Product Description Generator', 'zappress' ),
				'description'    => __( 'Automatically generate a factual full description and short description for newly created WooCommerce products using OpenAI.', 'zappress' ),
				'category'       => 'AI & Social',
				'icon'           => 'Sparkles',
				'color'          => 'from-purple-500 to-amber-500',
				'requires'       => [ [ 'slug' => 'openai', 'label' => 'OpenAI credential (Bearer token)' ] ],
				'trigger_type'   => 'wc_product_created',
				'trigger_config' => (object) [],
				'steps'          => [
					[
						'id'     => 'step_ai_product_desc',
						'type'   => 'openai_ai_action',
						'config' => [
							'connection_id' => '',
							'ai_task'       => 'product_description',
							'tone'          => 'Clear, helpful, and factual',
							'prompt'        => "Product ID: {{trigger.product_id}}\nProduct Name: {{trigger.product_name}}\nPrice: {{trigger.price}}\nSKU: {{trigger.sku}}\nExisting Description: {{trigger.description}}\nExisting Short Description: {{trigger.short_description}}"
						]
					],
					[
						'id'     => 'step_wc_update_product',
						'type'   => 'wc_update_product',
						'config' => [
							'product_id'        => '{{trigger.product_id}}',
							'description'       => '{{steps.step_ai_product_desc.description}}',
							'short_description' => '{{steps.step_ai_product_desc.short_description}}'
						]
					]
				]
			],
			[
				'id'             => 'wordpress_ai_blog_translator',
				'name'           => __( 'AI Blog Content Translator', 'zappress' ),
				'description'    => __( 'Translate newly published WordPress posts into a target language using OpenAI and save the translation as a separate draft.', 'zappress' ),
				'category'       => 'AI & Social',
				'icon'           => 'Sparkles',
				'color'          => 'from-indigo-500 to-purple-600',
				'requires'       => [ [ 'slug' => 'openai', 'label' => 'OpenAI credential (Bearer token)' ] ],
				'trigger_type'   => 'wp_post_published',
				'trigger_config' => (object) [],
				'steps'          => [
					[
						'id'     => 'step_ai_translate',
						'type'   => 'openai_ai_action',
						'config' => [
							'connection_id'   => '',
							'ai_task'         => 'translate',
							'target_language' => 'Spanish',
							'prompt'          => "Title: {{trigger.post_title}}\nContent: {{trigger.post_content}}"
						]
					],
					[
						'id'     => 'step_create_translated_draft',
						'type'   => 'create_post',
						'config' => [
							'title'       => '{{steps.step_ai_translate.title}}',
							'content'     => '{{steps.step_ai_translate.content}}',
							'post_type'   => '{{trigger.post_type}}',
							'post_status' => 'draft'
						]
					]
				]
			],
			[
				'id'             => 'wordpress_ai_social_drafts',
				'name'           => __( 'AI Blog Post to Social Media Draft', 'zappress' ),
				'description'    => __( 'Generate platform-specific LinkedIn, Facebook, and X social media drafts for newly published posts using OpenAI and save them as WordPress drafts.', 'zappress' ),
				'category'       => 'AI & Social',
				'icon'           => 'Sparkles',
				'color'          => 'from-blue-500 to-purple-600',
				'requires'       => [ [ 'slug' => 'openai', 'label' => 'OpenAI credential (Bearer token)' ] ],
				'trigger_type'   => 'wp_post_published',
				'trigger_config' => (object) [],
				'steps'          => [
					[
						'id'     => 'step_ai_social_drafts',
						'type'   => 'openai_ai_action',
						'config' => [
							'connection_id' => '',
							'ai_task'       => 'social_drafts',
							'platforms'     => [ 'linkedin', 'facebook', 'x' ],
							'prompt'        => "Title: {{trigger.post_title}}\nURL: {{trigger.post_url}}\nContent: {{trigger.post_content}}"
						]
					],
					[
						'id'     => 'step_draft_linkedin',
						'type'   => 'create_post',
						'config' => [
							'title'       => '[LinkedIn Draft] {{trigger.post_title}}',
							'content'     => '{{steps.step_ai_social_drafts.linkedin}}',
							'post_type'   => 'post',
							'post_status' => 'draft'
						]
					],
					[
						'id'     => 'step_meta_linkedin_source',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'     => '{{trigger.post_id}}',
							'destination_type' => 'post_meta',
							'destination_key'  => '_zappress_source_post_id',
							'target_id'        => '{{steps.step_draft_linkedin.post_id}}'
						]
					],
					[
						'id'     => 'step_meta_linkedin_platform',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'     => 'linkedin',
							'destination_type' => 'post_meta',
							'destination_key'  => '_zappress_social_platform',
							'target_id'        => '{{steps.step_draft_linkedin.post_id}}'
						]
					],
					[
						'id'     => 'step_draft_facebook',
						'type'   => 'create_post',
						'config' => [
							'title'       => '[Facebook Draft] {{trigger.post_title}}',
							'content'     => '{{steps.step_ai_social_drafts.facebook}}',
							'post_type'   => 'post',
							'post_status' => 'draft'
						]
					],
					[
						'id'     => 'step_meta_facebook_source',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'     => '{{trigger.post_id}}',
							'destination_type' => 'post_meta',
							'destination_key'  => '_zappress_source_post_id',
							'target_id'        => '{{steps.step_draft_facebook.post_id}}'
						]
					],
					[
						'id'     => 'step_meta_facebook_platform',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'     => 'facebook',
							'destination_type' => 'post_meta',
							'destination_key'  => '_zappress_social_platform',
							'target_id'        => '{{steps.step_draft_facebook.post_id}}'
						]
					],
					[
						'id'     => 'step_draft_x',
						'type'   => 'create_post',
						'config' => [
							'title'       => '[X Draft] {{trigger.post_title}}',
							'content'     => '{{steps.step_ai_social_drafts.x}}',
							'post_type'   => 'post',
							'post_status' => 'draft'
						]
					],
					[
						'id'     => 'step_meta_x_source',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'     => '{{trigger.post_id}}',
							'destination_type' => 'post_meta',
							'destination_key'  => '_zappress_source_post_id',
							'target_id'        => '{{steps.step_draft_x.post_id}}'
						]
					],
					[
						'id'     => 'step_meta_x_platform',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'     => 'x',
							'destination_type' => 'post_meta',
							'destination_key'  => '_zappress_social_platform',
							'target_id'        => '{{steps.step_draft_x.post_id}}'
						]
					]
				]
			],
			[
				'id'             => 'wc_ai_review_analyzer',
				'name'           => __( 'AI Customer Review Analyzer', 'zappress' ),
				'description'    => __( 'Analyze new WooCommerce product reviews with OpenAI for sentiment, summary, and a suggested reply, store insights on the product, and notify the site admin.', 'zappress' ),
				'category'       => 'AI & Social',
				'icon'           => 'Sparkles',
				'color'          => 'from-amber-500 to-rose-500',
				'requires'       => [ [ 'slug' => 'openai', 'label' => 'OpenAI credential (Bearer token)' ] ],
				'trigger_type'   => 'wc_product_review_added',
				'trigger_config' => (object) [],
				'steps'          => [
					[
						'id'     => 'step_ai_review_analysis',
						'type'   => 'openai_ai_action',
						'config' => [
							'connection_id' => '',
							'ai_task'       => 'review_analysis',
							'prompt'        => "Product: {{trigger.product_name}} (ID: {{trigger.product_id}})\nRating: {{trigger.rating}}/5\nReviewer: {{trigger.reviewer_name}}\nReview: {{trigger.review_text}}"
						]
					],
					[
						'id'     => 'step_map_sentiment',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'     => '{{steps.step_ai_review_analysis.sentiment}}',
							'destination_type' => 'post_meta',
							'destination_key'  => '_zappress_review_sentiment',
							'target_id'        => '{{trigger.product_id}}'
						]
					],
					[
						'id'     => 'step_map_summary',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'     => '{{steps.step_ai_review_analysis.summary}}',
							'destination_type' => 'post_meta',
							'destination_key'  => '_zappress_last_review_summary',
							'target_id'        => '{{trigger.product_id}}'
						]
					],
					[
						'id'     => 'step_notify_admin',
						'type'   => 'send_email',
						'config' => [
							'to'      => '{{site.admin_email}}',
							'subject' => 'New {{trigger.rating}}/5 Review ({{steps.step_ai_review_analysis.sentiment}}): {{trigger.product_name}}',
							'message' => "Product: {{trigger.product_name}}\nRating: {{trigger.rating}}/5\nSentiment: {{steps.step_ai_review_analysis.sentiment}}\nSummary: {{steps.step_ai_review_analysis.summary}}\nKey Themes: {{steps.step_ai_review_analysis.key_themes}}\n\nReview:\n{{trigger.review_text}}\n\nSuggested Reply:\n{{steps.step_ai_review_analysis.suggested_reply}}"
						]
					]
				]
			],
			[
				'id'             => 'wc_order_telegram_alert',
				'name'           => __( 'WooCommerce New Order Alert via Telegram', 'zappress' ),
				'description'    => __( 'Send an instant Telegram Bot notification whenever a new WooCommerce order is created.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'Send',
				'color'          => 'from-sky-500 to-blue-600',
				'requires'       => [ [ 'slug' => 'telegram', 'label' => 'Telegram Bot Token credential (Bearer / API Key)' ] ],
				'trigger_type'   => 'wc_order_created',
				'trigger_config' => (object) [],
				'steps'          => [
					[
						'id'     => 'step_telegram_alert',
						'type'   => 'telegram_send_message',
						'config' => [
							'connection_id' => '',
							'chat_id'       => '',
							'text'          => "New WooCommerce Order #{{trigger.order_number}}\nCustomer: {{trigger.billing_name}} ({{trigger.billing_email}})\nTotal: {{trigger.total}}\nStatus: {{trigger.status}}"
						]
					]
				]
			],
			[
				'id'             => 'wc_order_whatsapp_confirmation',
				'name'           => __( 'WooCommerce Payment Confirmation via WhatsApp Cloud API', 'zappress' ),
				'description'    => __( 'Send an approved WhatsApp Cloud API template message to the customer when a WooCommerce order is paid.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'MessageSquare',
				'color'          => 'from-emerald-500 to-green-600',
				'requires'       => [ [ 'slug' => 'whatsapp', 'label' => 'WhatsApp Cloud API credential (Meta Bearer token)' ] ],
				'trigger_type'   => 'wc_order_paid',
				'trigger_config' => (object) [],
				'steps'          => [
					[
						'id'     => 'step_whatsapp_confirm',
						'type'   => 'whatsapp_send_template',
						'config' => [
							'connection_id'   => '',
							'phone_number_id' => '',
							'to'              => '{{trigger.billing_phone}}',
							'template_name'   => 'order_payment_confirmation',
							'language_code'   => 'en_US',
							'body_params'     => [
								'{{trigger.billing_first_name}}',
								'{{trigger.order_number}}',
								'{{trigger.total}}',
							]
						]
					]
				]
			],
			[
				'id'             => 'wp_new_user_slack_alert',
				'name'           => __( 'WordPress New User Alert via Slack', 'zappress' ),
				'description'    => __( 'Send a Slack channel notification whenever a new WordPress user registers.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'Bell',
				'color'          => 'from-purple-500 to-fuchsia-600',
				'requires'       => [ [ 'slug' => 'slack', 'label' => 'Slack Bot Token credential (Bearer)' ] ],
				'trigger_type'   => 'wp_user_registered',
				'trigger_config' => (object) [],
				'steps'          => [
					[
						'id'     => 'step_slack_alert',
						'type'   => 'slack_post_message',
						'config' => [
							'connection_id' => '',
							'channel'       => '#general',
							'text'          => "New WordPress User Registered:\nName: {{trigger.display_name}}\nUsername: {{trigger.user_login}}\nEmail: {{trigger.user_email}} (ID: {{trigger.user_id}})"
						]
					]
				]
			],
			[
				'id'             => 'zappress_failure_discord_alert',
				'name'           => __( 'Workflow Failure Notification via Discord', 'zappress' ),
				'description'    => __( 'Automatically post a Discord alert via webhook whenever a ZapPress workflow fails.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'AlertTriangle',
				'color'          => 'from-indigo-500 to-rose-600',
				'requires'       => [ [ 'slug' => 'discord', 'label' => 'Discord Webhook URL credential (Bearer / API Key)' ] ],
				'trigger_type'   => 'zappress_workflow_failed',
				'trigger_config' => (object) [],
				'steps'          => [
					[
						'id'     => 'step_discord_alert',
						'type'   => 'discord_send_message',
						'config' => [
							'connection_id' => '',
							'content'       => "**ZapPress Workflow Failed**\nWorkflow: {{trigger.workflow_name}} (ID: {{trigger.workflow_id}})\nStep: {{trigger.step_id}} ({{trigger.step_type}})\nError: {{trigger.error_message}}\nTime: {{trigger.failed_at}}"
						]
					]
				]
			],
			[
				'id'             => 'wc_low_stock_email_alert',
				'name'           => __( 'WooCommerce Low Stock Alert via Email', 'zappress' ),
				'description'    => __( 'Send an email notification to the store admin whenever a WooCommerce product reaches low stock or out-of-stock.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'Mail',
				'color'          => 'from-amber-500 to-orange-600',
				'requires'       => [],
				'trigger_type'   => 'wc_low_stock',
				'trigger_config' => [ 'dedup_window' => 300 ],
				'steps'          => [
					[
						'id'     => 'step_low_stock_email',
						'type'   => 'send_email',
						'config' => [
							'to'      => '{{site.admin_email}}',
							'subject' => 'Low Stock Alert: {{trigger.product_name}} (SKU: {{trigger.sku}})',
							'message' => "A WooCommerce product is running low on stock.\n\nProduct: {{trigger.product_name}} (ID: {{trigger.product_id}})\nSKU: {{trigger.sku}}\nRemaining Stock: {{trigger.stock_quantity}}"
						]
					]
				]
			],
			[
				'id'             => 'wc_refund_google_sheets',
				'name'           => __( 'WooCommerce Refund to Google Sheets', 'zappress' ),
				'description'    => __( 'Log refunded WooCommerce order details straight to a Google Spreadsheet row via Apps Script.', 'zappress' ),
				'category'       => 'Lead Gen',
				'icon'           => 'FileSpreadsheet',
				'color'          => 'from-emerald-500 to-teal-600',
				'requires'       => [],
				'trigger_type'   => 'wc_order_refunded',
				'trigger_config' => [ 'dedup_window' => 300 ],
				'steps'          => [
					[
						'id'     => 'step_wc_refund_sheet',
						'type'   => 'api_call',
						'config' => [
							'method'  => 'POST',
							// Replace with your Google Apps Script web app URL.
							'url'     => 'https://script.google.com/macros/s/YOUR_MACRO_ID/exec',
							'headers' => [
								[ 'key' => 'Content-Type', 'value' => 'application/json' ]
							],
							'body'    => "{\n  \"order_id\": \"{{trigger.order_id}}\",\n  \"order_number\": \"{{trigger.order_number}}\",\n  \"customer_name\": \"{{trigger.billing_name}}\",\n  \"customer_email\": \"{{trigger.billing_email}}\",\n  \"order_total\": \"{{trigger.total}}\",\n  \"refund_amount\": \"{{trigger.refund_amount}}\",\n  \"currency\": \"{{trigger.currency}}\",\n  \"status\": \"{{trigger.status}}\"\n}"
						]
					]
				]
			],
			[
				'id'             => 'wc_order_airtable',
				'name'           => __( 'WooCommerce Order to Airtable', 'zappress' ),
				'description'    => __( 'Create a new Airtable record whenever a WooCommerce order is created.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'Database',
				'color'          => 'from-amber-500 to-yellow-500',
				'requires'       => [ [ 'slug' => 'airtable', 'label' => 'Airtable Personal Access Token (Bearer)' ] ],
				'trigger_type'   => 'wc_order_created',
				'trigger_config' => [ 'dedup_window' => 300 ],
				'steps'          => [
					[
						'id'     => 'step_airtable_record',
						'type'   => 'airtable_create_record',
						'config' => [
							'connection_id' => '',
							'base_id'       => 'YOUR_BASE_ID',
							'table_name'    => 'Orders',
							'fields'        => [
								'Order ID'       => '{{trigger.order_id}}',
								'Order Number'   => '{{trigger.order_number}}',
								'Customer Name'  => '{{trigger.billing_name}}',
								'Customer Email' => '{{trigger.billing_email}}',
								'Total'          => '{{trigger.total}}',
								'Currency'       => '{{trigger.currency}}',
								'Status'         => '{{trigger.status}}',
							]
						]
					]
				]
			],
			[
				'id'             => 'wc_new_customer_mailchimp',
				'name'           => __( 'WooCommerce New Customer to Mailchimp', 'zappress' ),
				'description'    => __( 'Sync WooCommerce order customers to a Mailchimp audience using idempotent email upsert with double opt-in (pending) by default.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'Mail',
				'color'          => 'from-amber-500 to-yellow-500',
				'requires'       => [ [ 'slug' => 'mailchimp', 'label' => 'Mailchimp API Key credential (with -dc suffix)' ] ],
				'trigger_type'   => 'wc_order_created',
				'trigger_config' => [ 'dedup_window' => 300 ],
				'steps'          => [
					[
						'id'     => 'step_mailchimp_upsert',
						'type'   => 'mailchimp_add_subscriber',
						'config' => [
							'connection_id' => '',
							'list_id'       => 'YOUR_LIST_ID',
							'email'         => '{{trigger.billing_email}}',
							'first_name'    => '{{trigger.billing_first_name}}',
							'last_name'     => '{{trigger.billing_last_name}}',
							'status_if_new' => 'pending',
						]
					]
				]
			],
			[
				'id'             => 'wc_order_google_sheets',
				'name'           => __( 'WooCommerce Order to Google Sheets', 'zappress' ),
				'description'    => __( 'Append a new row to a Google Sheet via Apps Script whenever a WooCommerce order is created.', 'zappress' ),
				'category'       => 'Lead Gen',
				'icon'           => 'FileSpreadsheet',
				'color'          => 'from-emerald-500 to-teal-600',
				'requires'       => [],
				'trigger_type'   => 'wc_order_created',
				'trigger_config' => [ 'dedup_window' => 300 ],
				'steps'          => [
					[
						'id'     => 'step_wc_order_sheet',
						'type'   => 'api_call',
						'config' => [
							'method'  => 'POST',
							// Replace with your Google Apps Script web app URL.
							'url'     => 'https://script.google.com/macros/s/YOUR_MACRO_ID/exec',
							'headers' => [
								[ 'key' => 'Content-Type', 'value' => 'application/json' ]
							],
							'body'    => "{\n  \"order_id\": \"{{trigger.order_id}}\",\n  \"order_number\": \"{{trigger.order_number}}\",\n  \"customer_name\": \"{{trigger.billing_name}}\",\n  \"customer_email\": \"{{trigger.billing_email}}\",\n  \"customer_phone\": \"{{trigger.billing_phone}}\",\n  \"total\": \"{{trigger.total}}\",\n  \"currency\": \"{{trigger.currency}}\",\n  \"status\": \"{{trigger.status}}\"\n}"
						]
					]
				]
			],
			[
				'id'             => 'wp_user_hubspot_sync',
				'name'           => __( 'WordPress Registration to HubSpot', 'zappress' ),
				'description'    => __( 'Automatically create or update a HubSpot CRM contact whenever a new WordPress user registers.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'Database',
				'color'          => 'from-orange-500 to-amber-600',
				'requires'       => [ [ 'slug' => 'hubspot', 'label' => 'HubSpot credential (Bearer token)' ] ],
				'trigger_type'   => 'wp_user_registered',
				'trigger_config' => [ 'dedup_window' => 300 ],
				'steps'          => [
					[
						'id'     => 'step_hubspot_upsert',
						'type'   => 'api_call',
						'config' => [
							'method'  => 'POST',
							'url'     => 'https://api.hubapi.com/crm/v3/objects/contacts/batch/upsert',
							'headers' => [
								[ 'key' => 'Content-Type', 'value' => 'application/json' ],
								[ 'key' => 'Authorization', 'value' => 'Bearer {{connections.hubspot.token}}' ]
							],
							'body'    => "{\n  \"inputs\": [\n    {\n      \"id\": \"{{trigger.user_email}}\",\n      \"idProperty\": \"email\",\n      \"properties\": {\n        \"email\": \"{{trigger.user_email}}\",\n        \"firstname\": \"{{trigger.first_name}}\",\n        \"lastname\": \"{{trigger.last_name}}\"\n      }\n    }\n  ]\n}"
						]
					],
					[
						'id'     => 'step_map_user_hubspot_id',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'      => '{{steps.step_hubspot_upsert.results.0.id}}',
							'destination_type'  => 'user_meta',
							'destination_key'   => '_hubspot_contact_id',
							'target_id'         => '{{trigger.user_id}}',
							'require_non_empty' => true
						]
					]
				]
			],
			[
				'id'             => 'cf7_brevo_sync',
				'name'           => __( 'Contact Form 7 to Brevo', 'zappress' ),
				'description'    => __( 'Create or update a Brevo CRM contact whenever someone submits a Contact Form 7 form.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'Mail',
				'color'          => 'from-emerald-500 to-green-600',
				'requires'       => [ [ 'slug' => 'brevo', 'label' => 'Brevo API Key credential (api-key header)' ] ],
				// form_id 0 = any form. Pick a specific form in the workflow editor.
				'trigger_type'   => 'cf7_form_submitted',
				'trigger_config' => [ 'form_id' => 0 ],
				'steps'          => [
					[
						'id'     => 'step_brevo_contact',
						'type'   => 'brevo_create_contact',
						'config' => [
							'connection_id'  => '',
							'email'          => '{{trigger.fields.your-email}}',
							'first_name'     => '{{trigger.fields.your-name}}',
							'last_name'      => '',
							'list_ids'       => '',
							'update_enabled' => true,
						]
					]
				]
			],
			[
				'id'             => 'wc_order_razorpay_tracking',
				'name'           => __( 'WooCommerce Payment to Razorpay Tracking', 'zappress' ),
				'description'    => __( 'Fetch verified Razorpay payment status and method when a WooCommerce order is paid and store them in order metadata.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'CreditCard',
				'color'          => 'from-blue-600 to-indigo-700',
				'requires'       => [ [ 'slug' => 'razorpay', 'label' => 'Razorpay Basic Auth credential (Key ID & Key Secret)' ] ],
				'trigger_type'   => 'wc_order_paid',
				'trigger_config' => [ 'dedup_window' => 300 ],
				'steps'          => [
					[
						'id'     => 'step_check_razorpay_gateway',
						'type'   => 'condition',
						'config' => [
							'field_value'   => '{{trigger.payment_method}}',
							'operator'      => 'equals',
							'compare_value' => 'razorpay',
						]
					],
					[
						'id'     => 'step_razorpay_fetch',
						'type'   => 'razorpay_fetch_payment',
						'config' => [
							'connection_id' => '',
							'payment_id'    => '{{trigger.transaction_id}}',
						]
					],
					[
						'id'     => 'step_map_razorpay_status',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'      => '{{steps.step_razorpay_fetch.status}}',
							'destination_type'  => 'wc_order_meta',
							'destination_key'   => '_razorpay_payment_status',
							'target_id'         => '{{trigger.order_id}}',
							'require_non_empty' => true,
						]
					],
					[
						'id'     => 'step_map_razorpay_method',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'      => '{{steps.step_razorpay_fetch.method}}',
							'destination_type'  => 'wc_order_meta',
							'destination_key'   => '_razorpay_payment_method',
							'target_id'         => '{{trigger.order_id}}',
							'require_non_empty' => true,
						]
					]
				]
			],
			[
				'id'             => 'cf7_notion_database',
				'name'           => __( 'WordPress Form to Notion Database', 'zappress' ),
				'description'    => __( 'Create a new page in a Notion database whenever someone submits a Contact Form 7 form.', 'zappress' ),
				'category'       => 'Lead Gen',
				'icon'           => 'Database',
				'color'          => 'from-slate-700 to-slate-900',
				'requires'       => [ [ 'slug' => 'notion', 'label' => 'Notion Internal Integration Token (Bearer)' ] ],
				// form_id 0 = any form. Pick a specific form in the workflow editor.
				'trigger_type'   => 'cf7_form_submitted',
				'trigger_config' => [ 'form_id' => 0 ],
				'steps'          => [
					[
						'id'     => 'step_notion_create_page',
						'type'   => 'notion_create_page',
						'config' => [
							'connection_id'    => '',
							'database_id'      => 'YOUR_DATABASE_ID',
							'title_property'   => 'Name',
							'title_value'      => '{{trigger.fields.your-name}} — {{trigger.form_title}}',
							'email_property'   => 'Email',
							'email'            => '{{trigger.fields.your-email}}',
							'message_property' => 'Message',
							'message'          => '{{trigger.fields.your-message}}',
						]
					]
				]
			],
			[
				'id'             => 'wc_vip_spending_alert',
				'name'           => __( 'WooCommerce Customer Spending VIP Alert', 'zappress' ),
				'description'    => __( 'Send an email alert to the store admin when a completed WooCommerce order pushes a customer total spend above your VIP threshold.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'Mail',
				'color'          => 'from-amber-500 to-yellow-600',
				'requires'       => [],
				'trigger_type'   => 'wc_order_completed',
				'trigger_config' => [ 'dedup_window' => 300 ],
				'steps'          => [
					[
						'id'     => 'step_vip_threshold',
						'type'   => 'condition',
						'config' => [
							'field_value'   => '{{trigger.customer_total_spent}}',
							'operator'      => 'greater_than',
							'compare_value' => '500',
						]
					],
					[
						'id'     => 'step_vip_email',
						'type'   => 'send_email',
						'config' => [
							'to'      => '{{site.admin_email}}',
							'subject' => 'VIP Customer Alert: {{trigger.billing_name}} (Total Spent: {{trigger.customer_total_spent}} {{trigger.currency}})',
							'message' => "A WooCommerce customer has exceeded the VIP spending threshold.\n\nCustomer: {{trigger.billing_name}} ({{trigger.billing_email}})\nOrder: #{{trigger.order_number}} ({{trigger.total}} {{trigger.currency}})\nLifetime Total Spent: {{trigger.customer_total_spent}} {{trigger.currency}}",
						]
					]
				]
			],
			[
				'id'             => 'wc_customer_zoho_crm',
				'name'           => __( 'WooCommerce Customer to Zoho CRM', 'zappress' ),
				'description'    => __( 'Create or update a Zoho CRM lead whenever a WooCommerce order is created using regional OAuth 2.0.', 'zappress' ),
				'category'       => 'CRM',
				'icon'           => 'Database',
				'color'          => 'from-red-500 to-orange-600',
				'requires'       => [ [ 'slug' => 'zoho', 'label' => 'Zoho CRM OAuth 2.0 connection' ] ],
				'trigger_type'   => 'wc_order_created',
				'trigger_config' => [ 'dedup_window' => 300 ],
				'steps'          => [
					[
						'id'     => 'step_zoho_upsert_lead',
						'type'   => 'zoho_crm_upsert_lead',
						'config' => [
							'connection_id' => '',
							'email'         => '{{trigger.billing_email}}',
							'first_name'    => '{{trigger.billing_first_name}}',
							'last_name'     => '{{trigger.billing_last_name}}',
							'phone'         => '{{trigger.billing_phone}}',
							'lead_source'   => 'WooCommerce',
						]
					],
					[
						'id'     => 'step_map_zoho_lead_id',
						'type'   => 'response_mapping',
						'config' => [
							'source_value'      => '{{steps.step_zoho_upsert_lead.lead_id}}',
							'destination_type'  => 'wc_order_meta',
							'destination_key'   => '_zoho_lead_id',
							'target_id'         => '{{trigger.order_id}}',
							'require_non_empty' => true,
						]
					]
				]
			]
		];

		$cats         = self::template_categories();
		$category_map = [
			'openai_auto_seo_description'        => 'ai_content',
			'webhook_openai_blog_post'           => 'ai_content',
			'woocommerce_ai_product_description' => 'ai_content',
			'wordpress_ai_blog_translator'       => 'ai_content',
			'wordpress_ai_social_drafts'         => 'ai_content',
			'wc_ai_review_analyzer'              => 'ai_content',
			'wc_order_whatsapp_confirmation'     => 'woocommerce',
			'wc_low_stock_email_alert'           => 'woocommerce',
			'wc_refund_google_sheets'            => 'woocommerce',
			'wc_order_razorpay_tracking'         => 'woocommerce',
			'wc_vip_spending_alert'              => 'woocommerce',
			'woocommerce_hubspot_sync'           => 'crm_leads',
			'wp_user_hubspot_sync'               => 'crm_leads',
			'cf7_brevo_sync'                     => 'crm_leads',
			'wc_customer_zoho_crm'               => 'crm_leads',
			'post_linkedin_ai_share'             => 'marketing_social',
			'wc_new_customer_mailchimp'          => 'marketing_social',
			'wc_order_telegram_alert'            => 'communication',
			'wp_new_user_slack_alert'            => 'communication',
			'zappress_failure_discord_alert'     => 'communication',
			'webhook_google_sheets_lead'         => 'forms_data',
			'cf7_google_sheets'                  => 'forms_data',
			'wc_order_google_sheets'             => 'forms_data',
			'wc_order_airtable'                  => 'forms_data',
			'cf7_notion_database'                => 'forms_data',
		];

		foreach ( $templates as &$tpl ) {
			$tid = isset( $tpl['id'] ) ? $tpl['id'] : '';
			if ( isset( $category_map[ $tid ], $cats[ $category_map[ $tid ] ] ) ) {
				$cat_id             = $category_map[ $tid ];
				$tpl['category_id'] = $cat_id;
				$tpl['category']    = $cats[ $cat_id ]['label'];
			}
		}
		unset( $tpl );

		return new WP_REST_Response( $templates, 200 );
	}

	/**
	 * Get Plugin Settings.
	 */
	public function get_settings( $request ) {
		$settings = [
			'retry_interval' => get_option( 'zappress_settings_retry_interval', '5m' ),
			'max_retries'    => intval( get_option( 'zappress_settings_max_retries', 3 ) ),
			'notify_email'   => get_option( 'zappress_settings_notify_email', 'yes' ) === 'yes',
			'notify_webhook' => get_option( 'zappress_settings_notify_webhook', 'no' ) === 'yes',
			'webhook_url'    => get_option( 'zappress_settings_webhook_url', '' ),
		];
		return new WP_REST_Response( $settings, 200 );
	}

	/**
	 * Update Plugin Settings.
	 */
	public function update_settings( $request ) {
		$params = $request->get_json_params();

		if ( isset( $params['retry_interval'] ) ) {
			$retry_interval = sanitize_text_field( $params['retry_interval'] );
			if ( in_array( $retry_interval, [ '1m', '5m', '1h' ], true ) ) {
				update_option( 'zappress_settings_retry_interval', $retry_interval );
			}
		}

		if ( isset( $params['max_retries'] ) ) {
			$max_retries = intval( $params['max_retries'] );
			if ( $max_retries >= 0 && $max_retries <= 10 ) {
				update_option( 'zappress_settings_max_retries', $max_retries );
			}
		}

		if ( isset( $params['notify_email'] ) ) {
			update_option( 'zappress_settings_notify_email', $params['notify_email'] ? 'yes' : 'no' );
		}

		if ( isset( $params['notify_webhook'] ) ) {
			update_option( 'zappress_settings_notify_webhook', $params['notify_webhook'] ? 'yes' : 'no' );
		}

		if ( isset( $params['webhook_url'] ) ) {
			$webhook_url = esc_url_raw( trim( (string) $params['webhook_url'] ) );
			if ( '' !== $webhook_url ) {
				$url_check = ZapPress_API_Action::validate_outbound_url( $webhook_url );
				if ( is_wp_error( $url_check ) ) {
					return new WP_Error( 'invalid_webhook_url', $url_check->get_error_message(), [ 'status' => 400 ] );
				}
			}
			update_option( 'zappress_settings_webhook_url', $webhook_url );
		}

		return new WP_REST_Response( [
			'status'  => 'success',
			'message' => __( 'Settings updated successfully.', 'zappress' )
		], 200 );
	}
}
