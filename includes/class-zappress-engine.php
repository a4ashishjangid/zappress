<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Workflow execution engine core class
 */
class ZapPress_Engine {

	/**
	 * Step types whose failures are transient and worth retrying. Deterministic
	 * failures (bad mapping target, invalid post data) would just fail again.
	 */
	const RETRYABLE_STEPS  = [ 'api_call', 'openai_ai_action', 'send_email' ];
	const MAX_DEDUP_WINDOW = 86400;

	/**
	 * Normalize a deduplication window (0 = disabled, max 86400s).
	 */
	public static function normalize_dedup_window( $raw ) {
		if ( ! is_numeric( $raw ) ) {
			return 0;
		}
		$val = intval( $raw );
		if ( $val <= 0 ) {
			return 0;
		}
		return min( self::MAX_DEDUP_WINDOW, $val );
	}

	/**
	 * Run a workflow by ID.
	 *
	 * @param int         $workflow_id     Workflow ID.
	 * @param array       $initial_context Trigger payload.
	 * @param array       $options         Optional execution flags (e.g. 'bypass_dedup' => true).
	 * @param string|null $outcome         Optional by-ref outcome: 'success'|'suppressed'|'failed'.
	 * @return bool
	 */
	public static function execute_workflow( $workflow_id, $initial_context = [], $options = [], &$outcome = null ) {
		static $running = [];
		$workflow_id = intval( $workflow_id );
		$outcome     = 'failed';

		// Guard against workflows re-triggering themselves (or each other) in a loop.
		if ( isset( $running[ $workflow_id ] ) || count( $running ) >= 3 ) {
			return false;
		}
		$running[ $workflow_id ] = true;
		try {
			$workflow = ZapPress_DB::get_workflow( $workflow_id );
			if ( ! $workflow ) {
				return false;
			}

			// Event deduplication / webhook idempotency (bypassed for manual Run Now).
			if ( empty( $options['bypass_dedup'] ) ) {
				$dedup_check = self::acquire_event_dedup_lock( $workflow, $initial_context, $options );
				if ( is_wp_error( $dedup_check ) ) {
					$outcome = 'suppressed';
					ZapPress_DB::create_log( [
						'workflow_id'           => $workflow_id,
						'status'                => 'suppressed',
						'duration_ms'           => 0,
						'context_snapshot'      => self::sanitize_context_for_logging( [ 'trigger' => $initial_context ] ),
						'request_response_data' => [],
						'error_message'         => $dedup_check->get_error_message(),
					] );
					return false;
				}
			}

			$context = self::new_context( $initial_context );

			$ok      = self::run_and_log( $workflow_id, $workflow['steps'], 0, $context, true );
			$outcome = $ok ? 'success' : 'failed';
			return $ok;
		} finally {
			unset( $running[ $workflow_id ] );
		}
	}

	/**
	 * Acquire an atomic DB-backed deduplication lock for an event or webhook delivery.
	 * Returns true if allowed, or WP_Error if suppressed as a duplicate.
	 */
	private static function acquire_event_dedup_lock( $workflow, $trigger, $options = [] ) {
		global $wpdb;
		$cfg          = isset( $workflow['trigger_config'] ) && is_array( $workflow['trigger_config'] ) ? $workflow['trigger_config'] : [];
		$trigger_type = isset( $workflow['trigger_type'] ) ? (string) $workflow['trigger_type'] : '';

		if ( 'webhook' === $trigger_type ) {
			$window   = isset( $cfg['webhook_idempotency_window'] ) ? self::normalize_dedup_window( $cfg['webhook_idempotency_window'] ) : 0;
			$idem_key = isset( $options['idempotency_key'] ) ? trim( (string) $options['idempotency_key'] ) : '';
			if ( '' === $idem_key && $window <= 0 ) {
				return true;
			}
			if ( '' !== $idem_key ) {
				$window    = $window > 0 ? $window : 300;
				$event_key = 'webhook_key:' . $idem_key;
			} else {
				$raw_body  = isset( $options['raw_body'] ) ? (string) $options['raw_body'] : wp_json_encode( isset( $trigger['body'] ) ? $trigger['body'] : '' );
				$event_key = 'webhook_body:' . hash( 'sha256', $raw_body );
			}
		} else {
			$window = isset( $cfg['dedup_window'] )
				? self::normalize_dedup_window( $cfg['dedup_window'] )
				: self::normalize_dedup_window( get_option( 'zappress_settings_dedup_window', 0 ) );
			if ( $window <= 0 ) {
				return true;
			}
			$event_key = self::extract_event_entity_key( $trigger_type, $trigger );
			if ( '' === $event_key ) {
				return true;
			}
		}

		$lock_name = 'zappress_dedup_' . md5( intval( $workflow['id'] ) . '|' . $trigger_type . '|' . $event_key );
		$now       = time();
		$expires   = $now + $window;

		if ( add_option( $lock_name, $expires, '', false ) ) {
			return true;
		}

		// Atomic conditional CAS update: only reclaim if the stored expiry is strictly older than $now.
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
				(string) $expires,
				$lock_name,
				$now
			)
		);
		if ( 1 === intval( $updated ) ) {
			wp_cache_delete( $lock_name, 'options' );
			return true;
		}

		return new WP_Error(
			'duplicate_event_suppressed',
			sprintf( 'Duplicate %s event suppressed within %ds window.', $trigger_type, $window )
		);
	}

	/**
	 * Extract an event-specific identifier for WP/WC/CF7/Scheduler triggers.
	 */
	private static function extract_event_entity_key( $trigger_type, $trigger ) {
		if ( ! is_array( $trigger ) ) {
			return '';
		}
		if ( 0 === strpos( $trigger_type, 'wc_order_' ) && ( ! empty( $trigger['order_id'] ) || ! empty( $trigger['id'] ) ) ) {
			return 'order:' . intval( ! empty( $trigger['order_id'] ) ? $trigger['order_id'] : $trigger['id'] );
		}
		if ( ( 0 === strpos( $trigger_type, 'wc_product_' ) || 'wc_low_stock' === $trigger_type ) && ! empty( $trigger['product_id'] ) ) {
			return 'product:' . intval( $trigger['product_id'] );
		}
		if ( 0 === strpos( $trigger_type, 'wp_post_' ) && ! empty( $trigger['post_id'] ) ) {
			return 'post:' . intval( $trigger['post_id'] );
		}
		if ( 0 === strpos( $trigger_type, 'wp_user_' ) && ! empty( $trigger['user_id'] ) ) {
			return 'user:' . intval( $trigger['user_id'] );
		}
		if ( 'wp_comment_added' === $trigger_type && ! empty( $trigger['comment_id'] ) ) {
			return 'comment:' . intval( $trigger['comment_id'] );
		}
		if ( 'cf7_form_submitted' === $trigger_type && ! empty( $trigger['form_id'] ) ) {
			return 'cf7:' . intval( $trigger['form_id'] ) . ':' . md5( wp_json_encode( $trigger ) );
		}
		if ( 'scheduler' === $trigger_type && ! empty( $trigger['timestamp'] ) ) {
			return 'sched:' . intval( $trigger['timestamp'] );
		}
		return '';
	}

	/**
	 * Fresh execution context: site info, decrypted connections (memory only) and trigger data.
	 */
	private static function new_context( $trigger ) {
		$context = [
			'site'        => [
				'name'        => get_bloginfo( 'name' ),
				'url'         => get_bloginfo( 'url' ),
				'admin_email' => get_option( 'admin_email' ),
			],
			'connections' => [],
			'credentials' => [],
			'trigger'     => $trigger,
		];
		self::attach_connections( $context );
		return $context;
	}

	/**
	 * Resolve placeholders and attach connection auth for an API step, exactly as a real run
	 * would, so "Test API" shows what will really be sent.
	 */
	public static function prepare_api_request( $config, $trigger_sample = [] ) {
		$context = self::new_context( is_array( $trigger_sample ) ? $trigger_sample : [] );
		$cfg     = self::resolve_config_variables( $config, $context );
		return self::inject_connection_auth( $cfg );
	}

	/**
	 * Last real trigger data seen by a workflow (secrets masked, long values shortened).
	 */
	public static function get_last_trigger( $workflow_id ) {
		$stored = get_option( 'zappress_last_trigger_' . intval( $workflow_id ) );
		return ( is_array( $stored ) && isset( $stored['data'] ) ) ? $stored : null;
	}

	private static function remember_trigger( $workflow_id, $trigger ) {
		if ( ! is_array( $trigger ) || empty( $trigger ) ) {
			return;
		}
		if ( isset( $trigger['headers'] ) && is_array( $trigger['headers'] ) ) {
			$trigger['headers'] = ZapPress_API_Action::sanitize_headers( $trigger['headers'] );
		}
		foreach ( [ 'body', 'query' ] as $key ) {
			if ( isset( $trigger[ $key ] ) ) {
				$trigger[ $key ] = ZapPress_API_Action::sanitize_body( $trigger[ $key ] );
			}
		}
		update_option(
			'zappress_last_trigger_' . intval( $workflow_id ),
			[ 'time' => time(), 'data' => self::shorten( $trigger ) ],
			false
		);
	}

	private static function shorten( $value, $depth = 0 ) {
		if ( is_string( $value ) ) {
			return strlen( $value ) > 300 ? substr( $value, 0, 300 ) . '...' : $value;
		}
		if ( is_array( $value ) ) {
			if ( $depth >= 6 ) {
				return '...';
			}
			$out = [];
			foreach ( array_slice( $value, 0, 50, true ) as $k => $v ) {
				$out[ $k ] = self::shorten( $v, $depth + 1 );
			}
			return $out;
		}
		return $value;
	}

	/**
	 * Resume a partially executed workflow from a context snapshot.
	 * Failures are not re-scheduled here: the scheduler owns attempt counting.
	 */
	public static function resume_workflow( $workflow_id, $state ) {
		$workflow = ZapPress_DB::get_workflow( $workflow_id );
		if ( ! $workflow ) {
			return false;
		}

		$steps = $workflow['steps'];
		$start = isset( $state['next_step_index'] ) ? intval( $state['next_step_index'] ) : 0;

		// Locate the step by id so edits to the workflow since the failure don't shift it.
		if ( ! empty( $state['next_step_id'] ) ) {
			$found = null;
			foreach ( $steps as $i => $step ) {
				if ( isset( $step['id'] ) && $step['id'] === $state['next_step_id'] ) {
					$found = $i;
					break;
				}
			}
			if ( null === $found ) {
				ZapPress_DB::create_log( [
					'workflow_id'   => $workflow_id,
					'status'        => 'failed',
					'error_message' => 'Retry aborted: step "' . $state['next_step_id'] . '" no longer exists in this workflow.',
				] );
				return false;
			}
			$start = $found;
		}

		$context = $state;
		unset( $context['next_step_index'], $context['next_step_id'] );
		if ( empty( $context['connections'] ) ) {
			self::attach_connections( $context );
		}

		return self::run_and_log( $workflow_id, $steps, $start, $context, false );
	}

	/**
	 * Build the connections/credentials placeholder scope (decrypted, in memory only).
	 */
	private static function attach_connections( &$context ) {
		$scope = [];
		foreach ( ZapPress_DB::get_connections() as $conn ) {
			$slug_legacy = strtolower( str_replace( ' ', '_', $conn['name'] ) );
			$slug        = trim( preg_replace( '/[^a-z0-9]+/', '_', strtolower( $conn['name'] ) ), '_' );
			$service     = strtolower( $conn['service'] );
			$creds       = isset( $conn['credentials'] ) ? $conn['credentials'] : [];

			// Flat-map custom headers so they are reachable as placeholders.
			if ( 'custom' === $conn['auth_type'] && isset( $creds['headers'] ) && is_array( $creds['headers'] ) ) {
				foreach ( $creds['headers'] as $header ) {
					if ( ! empty( $header['key'] ) ) {
						$creds[ strtolower( str_replace( '-', '_', $header['key'] ) ) ] = $header['value'];
					}
				}
			}

			$scope[ $slug ] = $creds;
			if ( $slug_legacy !== $slug ) {
				$scope[ $slug_legacy ] = $creds;
			}
			$scope[ $service ] = $creds;
		}
		$context['connections'] = $scope;
		$context['credentials'] = $scope;
	}

	/**
	 * Execute steps from $start, write the execution log and optionally queue a retry.
	 */
	private static function run_and_log( $workflow_id, $steps, $start, $context, $schedule_retry ) {
		$start_time    = microtime( true );
		if ( $schedule_retry && isset( $context['trigger'] ) ) {
			self::remember_trigger( $workflow_id, $context['trigger'] );
		}
		$status         = 'success';
		$error_message  = '';
		$failed_step_id = '';
		$failed_type    = '';
		$step_logs      = [];

		for ( $index = $start, $total = count( $steps ); $index < $total; $index++ ) {
			$step    = $steps[ $index ];
			$step_id = isset( $step['id'] ) ? $step['id'] : 'step_' . $index;
			$type    = isset( $step['type'] ) ? $step['type'] : '';

			$result      = self::run_step( $step_id, $type, isset( $step['config'] ) ? $step['config'] : [], $context );
			$step_logs[] = $result['log'];

			if ( 'halt' === $result['outcome'] ) {
				break; // Failed condition: normal termination.
			}
			if ( 'failed' === $result['outcome'] ) {
				$status         = 'failed';
				$error_message  = $result['error'];
				$failed_step_id = $step_id;
				$failed_type    = $type;
				$can_retry = ! array_key_exists( 'retryable', $result ) || ! empty( $result['retryable'] );
				if ( $schedule_retry && $can_retry && ( in_array( $type, self::RETRYABLE_STEPS, true ) || ZapPress_Integration_Registry::is_retryable_action( $type ) ) ) {
					self::schedule_step_retry( $workflow_id, $index, $context, $step_id );
				}
				break;
			}
		}

		$sanitized_error = ZapPress_API_Action::sanitize_text( $error_message );

		ZapPress_DB::create_log( [
			'workflow_id'           => $workflow_id,
			'status'                => $status,
			'duration_ms'           => round( ( microtime( true ) - $start_time ) * 1000 ),
			'context_snapshot'      => self::sanitize_context_for_logging( $context ),
			'request_response_data' => $step_logs,
			'error_message'         => $sanitized_error,
		] );

		if ( 'failed' === $status ) {
			do_action( 'zappress_workflow_failed', $workflow_id, $sanitized_error, $failed_step_id, $failed_type );
		}

		return 'success' === $status;
	}

	/**
	 * Execute one step. Returns [ 'outcome' => ok|failed|halt, 'log' => array, 'error' => string ].
	 * Step output is stored in $context['steps'][ $step_id ].
	 */
	private static function run_step( $step_id, $type, $config, &$context ) {
		$cfg = self::resolve_config_variables( $config, $context );

		switch ( $type ) {
			case 'response_mapping':
				$source_val = isset( $cfg['source_value'] ) ? $cfg['source_value'] : '';
				$dest_type  = isset( $cfg['destination_type'] ) ? $cfg['destination_type'] : 'user_meta';
				$dest_key   = isset( $cfg['destination_key'] ) ? $cfg['destination_key'] : '';
				$target_id  = intval( isset( $cfg['target_id'] ) ? $cfg['target_id'] : 0 );

				if ( ! $target_id && isset( $context['trigger']['user_id'] ) ) {
					$target_id = intval( $context['trigger']['user_id'] );
				}
				if ( ! $target_id && isset( $context['trigger']['order_id'] ) ) {
					$target_id = intval( $context['trigger']['order_id'] );
				}
				if ( ! $target_id && isset( $context['trigger']['id'] ) ) {
					$target_id = intval( $context['trigger']['id'] );
				}
				if ( ! $target_id && isset( $context['trigger']['post_id'] ) ) {
					$target_id = intval( $context['trigger']['post_id'] );
				}

				if ( ! empty( $cfg['require_non_empty'] ) && '' === trim( (string) $source_val ) ) {
					return [
						'outcome' => 'failed',
						'error'   => 'Response Mapping Failed: missing non-empty value for key ' . $dest_key,
						'log'     => [
							'step'             => $step_id,
							'type'             => $type,
							'status'           => 'failed',
							'destination_type' => $dest_type,
							'destination_key'  => $dest_key,
							'target_id'        => $target_id,
							'value'            => '',
						],
					];
				}

				$ok = self::apply_mapping( $dest_type, $dest_key, $target_id, $source_val, $context );
				return [
					'outcome' => $ok ? 'ok' : 'failed',
					'error'   => 'Response Mapping Failed for key: ' . $dest_key,
					'log'     => [
						'step'             => $step_id,
						'type'             => $type,
						'status'           => $ok ? 'success' : 'failed',
						'destination_type' => $dest_type,
						'destination_key'  => $dest_key,
						'target_id'        => $target_id,
						'value'            => $source_val,
					],
				];

			case 'condition':
				$passed = self::evaluate_condition( $cfg, $context );
				return [
					'outcome' => $passed ? 'ok' : 'halt',
					'error'   => '',
					'log'     => [
						'step'   => $step_id,
						'type'   => $type,
						'status' => $passed ? 'passed' : 'failed',
						'config' => $cfg,
					],
				];

			case 'api_call':
				$cfg = self::inject_connection_auth( $cfg );
				if ( is_wp_error( $cfg ) ) {
					$err = $cfg->get_error_message();
					return [
						'outcome' => 'failed',
						'error'   => 'API Call Failed: ' . $err,
						'log'     => [
							'step'   => $step_id,
							'type'   => $type,
							'status' => 'failed',
							'error'  => $err,
						],
					];
				}
				$response = ZapPress_API_Action::execute( $cfg );
				$ok       = ! empty( $response['success'] );
				if ( $ok ) {
					$context['steps'][ $step_id ] = $response['data'];
				}
				return [
					'outcome' => $ok ? 'ok' : 'failed',
					'error'   => 'API Call Failed: ' . $response['error'],
					'log'     => [
						'step'     => $step_id,
						'type'     => $type,
						'status'   => $ok ? 'success' : 'failed',
						'request'  => $response['request'],
						'response' => $response['response'],
						'error'    => $response['error'],
					],
				];

			case 'openai_ai_action':
				$response = ZapPress_AI_Actions::execute( $cfg );
				$ok       = ! empty( $response['success'] );
				if ( $ok ) {
					$context['steps'][ $step_id ] = $response['data'];
				}
				$err = isset( $response['error'] ) ? $response['error'] : '';
				return [
					'outcome' => $ok ? 'ok' : 'failed',
					'error'   => 'OpenAI AI Action Failed: ' . $err,
					'log'     => [
						'step'   => $step_id,
						'type'   => $type,
						'status' => $ok ? 'success' : 'failed',
						'prompt' => isset( $cfg['prompt'] ) ? $cfg['prompt'] : '',
						'task'   => isset( $cfg['ai_task'] ) ? $cfg['ai_task'] : 'summary',
						'error'  => $err,
					],
				];

			case 'send_email':
				// A blank recipient (e.g. an unresolved placeholder) falls back to the site admin.
				$to      = ! empty( trim( (string) ( isset( $cfg['to'] ) ? $cfg['to'] : '' ) ) ) ? trim( $cfg['to'] ) : get_option( 'admin_email' );
				$subject = isset( $cfg['subject'] ) ? $cfg['subject'] : 'Notification';
				$message = isset( $cfg['message'] ) ? $cfg['message'] : '';
				$sent    = wp_mail( $to, $subject, $message, [ 'Content-Type: text/html; charset=UTF-8' ] );
				return [
					'outcome' => $sent ? 'ok' : 'failed',
					'error'   => 'Failed to send email to ' . $to,
					'log'     => [
						'step'    => $step_id,
						'type'    => $type,
						'status'  => $sent ? 'success' : 'failed',
						'to'      => $to,
						'subject' => $subject,
					],
				];

			case 'create_post':
				$post_id = wp_insert_post( [
					'post_title'   => wp_strip_all_tags( isset( $cfg['title'] ) ? $cfg['title'] : '' ),
					'post_content' => wp_kses_post( isset( $cfg['content'] ) ? $cfg['content'] : '' ),
					'post_type'    => self::safe_post_type( isset( $cfg['post_type'] ) ? $cfg['post_type'] : 'post' ),
					'post_status'  => self::safe_post_status( isset( $cfg['post_status'] ) ? $cfg['post_status'] : 'draft' ),
				] );
				$ok  = ! is_wp_error( $post_id ) && $post_id > 0;
				$err = is_wp_error( $post_id ) ? $post_id->get_error_message() : ( $ok ? '' : 'Failed to create post' );
				if ( $ok ) {
					$context['steps'][ $step_id ] = [ 'post_id' => $post_id ];
				}
				return [
					'outcome' => $ok ? 'ok' : 'failed',
					'error'   => $err,
					'log'     => [
						'step'    => $step_id,
						'type'    => $type,
						'status'  => $ok ? 'success' : 'failed',
						'post_id' => $ok ? $post_id : null,
						'error'   => $err,
					],
				];

			default:
				$registered = ZapPress_Integration_Registry::get_action( $type );
				if ( $registered && is_callable( $registered['handler'] ) ) {
					if ( ! empty( $registered['requires_connection'] ) ) {
						$cid   = isset( $cfg['connection_id'] ) ? $cfg['connection_id'] : 0;
						$check = self::validate_connection_binding( $cid, $registered['service'] );
						if ( is_wp_error( $check ) ) {
							$err = $check->get_error_message();
							return [
								'outcome' => 'failed',
								'error'   => $registered['label'] . ' Failed: ' . $err,
								'log'     => [
									'step'   => $step_id,
									'type'   => $type,
									'status' => 'failed',
									'error'  => $err,
								],
							];
						}
					}
					$response = call_user_func( $registered['handler'], $cfg, $context );
					$ok       = ! empty( $response['success'] );
					if ( $ok && isset( $response['data'] ) ) {
						$context['steps'][ $step_id ] = $response['data'];
					}
					$err       = isset( $response['error'] ) ? $response['error'] : '';
					$retryable = array_key_exists( 'retryable', $response ) ? (bool) $response['retryable'] : true;
					return [
						'outcome'   => $ok ? 'ok' : 'failed',
						'retryable' => $retryable,
						'error'     => $ok ? '' : $registered['label'] . ' Failed: ' . $err,
						'log'       => [
							'step'   => $step_id,
							'type'   => $type,
							'status' => $ok ? 'success' : 'failed',
							'error'  => $err,
						],
					];
				}
				return [
					'outcome' => 'ok',
					'error'   => '',
					'log'     => [
						'step'   => $step_id,
						'type'   => $type,
						'status' => 'ignored',
						'error'  => 'Unknown action step type',
					],
				];
		}
	}

	/**
	 * Add auth headers / query args from a selected saved connection to an api_call config.
	 */
	public static function inject_connection_auth( $cfg ) {
		$connection_id = isset( $cfg['connection_id'] ) ? intval( $cfg['connection_id'] ) : 0;
		if ( $connection_id <= 0 ) {
			return $cfg;
		}
		$conn = self::validate_connection_binding( $connection_id );
		if ( is_wp_error( $conn ) ) {
			return $conn;
		}
		if ( empty( $conn['credentials'] ) ) {
			return new WP_Error( 'empty_connection_credentials', 'Referenced connection has no usable credentials.', [ 'status' => 400 ] );
		}

		$creds = $conn['credentials'];
		if ( ! isset( $cfg['headers'] ) || ! is_array( $cfg['headers'] ) ) {
			$cfg['headers'] = [];
		}

		switch ( $conn['auth_type'] ) {
			case 'bearer':
				if ( ! empty( $creds['token'] ) ) {
					$cfg['headers'][] = [ 'key' => 'Authorization', 'value' => 'Bearer ' . $creds['token'] ];
				}
				break;
			case 'apikey':
				if ( ! empty( $creds['api_key'] ) ) {
					$cfg['url'] = add_query_arg( 'api_key', $creds['api_key'], $cfg['url'] );
				}
				break;
			case 'basic':
				if ( ! empty( $creds['username'] ) ) {
					$pass             = isset( $creds['password'] ) ? $creds['password'] : '';
					$cfg['headers'][] = [ 'key' => 'Authorization', 'value' => 'Basic ' . base64_encode( $creds['username'] . ':' . $pass ) ];
				}
				break;
			case 'custom':
				if ( isset( $creds['headers'] ) && is_array( $creds['headers'] ) ) {
					foreach ( $creds['headers'] as $h ) {
						if ( ! empty( $h['key'] ) ) {
							$cfg['headers'][] = [ 'key' => $h['key'], 'value' => $h['value'] ];
						}
					}
				}
				break;
			case 'oauth2':
				$token = ZapPress_OAuth::ensure_fresh_token( $connection_id );
				if ( is_wp_error( $token ) ) {
					return $token;
				}
				$scheme = ( 'zoho' === strtolower( (string) $conn['service'] ) ) ? 'Zoho-oauthtoken' : 'Bearer';
				$cfg['headers'][] = [ 'key' => 'Authorization', 'value' => $scheme . ' ' . $token ];
				break;
		}
		return $cfg;
	}

	/**
	 * Evaluate condition configuration.
	 */
	public static function evaluate_condition( $config, $context ) {
		$field_value = isset( $config['field_value'] ) ? $config['field_value'] : '';
		$operator = isset( $config['operator'] ) ? $config['operator'] : 'equals';
		$compare_value = isset( $config['compare_value'] ) ? $config['compare_value'] : '';

		switch ( $operator ) {
			case 'equals':
				return strval( $field_value ) === strval( $compare_value );
			case 'not_equals':
				return strval( $field_value ) !== strval( $compare_value );
			case 'contains':
				return stripos( strval( $field_value ), strval( $compare_value ) ) !== false;
			case 'starts_with':
				return strpos( strval( $field_value ), strval( $compare_value ) ) === 0;
			case 'ends_with':
				$len = strlen( $compare_value );
				if ( $len === 0 ) {
					return true;
				}
				return substr( strval( $field_value ), -$len ) === strval( $compare_value );
			case 'greater_than':
				return floatval( $field_value ) > floatval( $compare_value );
			case 'less_than':
				return floatval( $field_value ) < floatval( $compare_value );
			case 'empty':
				return empty( $field_value );
			case 'not_empty':
				return ! empty( $field_value );
			default:
				return false;
		}
	}

	/**
	 * Resolve variables in config array/string recursively.
	 */
	public static function resolve_config_variables( $config, $context ) {
		if ( is_string( $config ) ) {
			return self::resolve_variables( $config, $context );
		} elseif ( is_array( $config ) ) {
			foreach ( $config as $key => $val ) {
				if ( 'body' === $key && is_string( $val ) && preg_match( '/^\s*[\{\[]/', $val ) ) {
					// JSON body: escape substituted values so webhook data cannot inject keys.
					$config[ $key ] = self::resolve_variables( $val, $context, true );
					continue;
				}
				$config[ $key ] = self::resolve_config_variables( $val, $context );
			}
		}
		return $config;
	}

	/**
	 * Resolve dynamic curly brace tags with context dot-notation paths.
	 */
	public static function resolve_variables( $string, $context, $json_escape = false ) {
		return preg_replace_callback( '/\{\{([^}]+)\}\}/', function( $matches ) use ( $context, $json_escape ) {
			$path = explode( '.', trim( $matches[1] ) );
			$value = $context;
			foreach ( $path as $key ) {
				if ( is_array( $value ) && isset( $value[ $key ] ) ) {
					$value = $value[ $key ];
				} elseif ( is_object( $value ) && isset( $value->$key ) ) {
					$value = $value->$key;
				} else {
					return ''; // Return empty string if key not found
				}
			}
			$out = is_string( $value ) || is_numeric( $value ) ? (string) $value : wp_json_encode( $value );
			if ( $json_escape ) {
				$out = substr( wp_json_encode( $out ), 1, -1 );
			}
			return $out;
		}, $string );
	}

	/**
	 * Schedule retry record in custom retries table.
	 */
	public static function schedule_step_retry( $workflow_id, $next_step_index, $context, $next_step_id = '' ) {
		global $wpdb;
		$table_retries = $wpdb->prefix . 'zappress_retries';

		$interval    = get_option( 'zappress_settings_retry_interval', '5m' );
		$max_retries = intval( get_option( 'zappress_settings_max_retries', 3 ) );

		if ( $max_retries < 1 ) {
			return; // Retries disabled.
		}

		$minutes = 5;
		if ( '1m' === $interval ) {
			$minutes = 1;
		} elseif ( '1h' === $interval ) {
			$minutes = 60;
		}

		// Never persist decrypted credentials; they are rebuilt on resume.
		// Caller headers (auth/cookies) are not needed to resume either.
		unset( $context['connections'], $context['credentials'], $context['trigger']['headers'] );

		// Remember where to resume (by id, so later workflow edits don't shift it).
		$context['next_step_index'] = $next_step_index;
		$context['next_step_id']    = $next_step_id;

		$wpdb->insert(
			$table_retries,
			[
				'log_id'          => 0,
				'workflow_id'     => $workflow_id,
				'attempt_count'   => 0,
				'max_retries'     => $max_retries,
				'retry_interval'  => $interval,
				'next_run'        => gmdate( 'Y-m-d H:i:s', time() + ( $minutes * 60 ) ),
				'execution_state' => wp_json_encode( $context ),
				'status'          => 'pending',
			]
		);
	}

	/**
	 * Validate an explicit connection_id binding and optional expected service/provider.
	 *
	 * @param int|string $connection_id    Connection ID.
	 * @param string     $expected_service Optional expected service slug.
	 * @return array|WP_Error Connection row on success, WP_Error on failure.
	 */
	public static function validate_connection_binding( $connection_id, $expected_service = '' ) {
		$id = intval( $connection_id );
		if ( $id <= 0 ) {
			return new WP_Error( 'invalid_connection_id', 'Connection ID must be a positive integer.', [ 'status' => 400 ] );
		}
		$conn = ZapPress_DB::get_connection( $id );
		if ( ! $conn ) {
			return new WP_Error( 'connection_not_found', 'Referenced connection does not exist.', [ 'status' => 400 ] );
		}
		if ( '' !== $expected_service && strtolower( (string) $conn['service'] ) !== strtolower( (string) $expected_service ) ) {
			return new WP_Error(
				'connection_provider_mismatch',
				sprintf( 'Connection belongs to "%s", expected "%s".', $conn['service'], $expected_service ),
				[ 'status' => 400 ]
			);
		}
		return $conn;
	}

	/**
	 * Write a mapped value to user/post/WC-order meta or ACF, refusing sensitive keys.
	 * An unchanged value counts as success (update_*_meta returns false for no-ops).
	 */
	private static function apply_mapping( $dest_type, $dest_key, $target_id, $value, $context ) {
		if ( ! $target_id || ! $dest_key || self::is_protected_meta_key( $dest_key ) ) {
			return false;
		}

		if ( 'user_meta' === $dest_type ) {
			$prev = get_user_meta( $target_id, $dest_key, true );
			return false !== update_user_meta( $target_id, $dest_key, $value ) || (string) $prev === (string) $value;
		}

		if ( 'wc_order_meta' === $dest_type ) {
			if ( ! function_exists( 'wc_get_order' ) ) {
				return false;
			}
			$order = wc_get_order( $target_id );
			if ( ! $order || ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) || ! method_exists( $order, 'save' ) ) {
				return false;
			}
			$order->update_meta_data( $dest_key, $value );
			$order->save();
			return true;
		}

		if ( 'post_meta' === $dest_type || ( 'acf' === $dest_type && ! function_exists( 'update_field' ) ) ) {
			// Route WooCommerce orders through WC CRUD APIs (supports Legacy CPT, HPOS-only, and HPOS sync).
			if ( function_exists( 'wc_get_order' ) ) {
				$order = wc_get_order( $target_id );
				if ( $order && is_object( $order ) && method_exists( $order, 'update_meta_data' ) && method_exists( $order, 'save' ) ) {
					$order->update_meta_data( $dest_key, $value );
					$order->save();
					return true;
				}
			}
			$prev = get_post_meta( $target_id, $dest_key, true );
			return false !== update_post_meta( $target_id, $dest_key, $value ) || (string) $prev === (string) $value;
		}

		if ( 'acf' === $dest_type ) {
			$is_user = isset( $context['trigger']['user_id'] ) && $target_id === intval( $context['trigger']['user_id'] );
			$selector = $is_user ? 'user_' . $target_id : $target_id;
			return (bool) update_field( $dest_key, $value, $selector );
		}

		return false;
	}

	/**
	 * Meta keys that must never be written from workflow data (privilege escalation).
	 */
	private static function is_protected_meta_key( $key ) {
		global $wpdb;
		$key = strtolower( (string) $key );
		$blocked = [ 'capabilities', 'user_level', 'session_tokens', 'user_pass', 'user_activation_key', 'default_password_nag' ];
		foreach ( $blocked as $b ) {
			if ( false !== strpos( $key, $b ) ) {
				return true;
			}
		}
		return 0 === strpos( $key, strtolower( $wpdb->get_blog_prefix() ) ) && false !== strpos( $key, 'capabilit' );
	}

	private static function safe_post_type( $type ) {
		$allowed = get_post_types( [ 'show_ui' => true ] );
		unset( $allowed['attachment'], $allowed['wp_block'], $allowed['wp_template'], $allowed['wp_template_part'], $allowed['wp_navigation'] );
		return in_array( $type, $allowed, true ) ? $type : 'post';
	}

	private static function safe_post_status( $status ) {
		return in_array( $status, [ 'draft', 'pending', 'private', 'publish' ], true ) ? $status : 'draft';
	}

	/**
	 * Sanitize context before saving to execution logs to prevent credential leakage.
	 *
	 * @param array $context Runtime execution context.
	 * @return array Sanitized context without decrypted credentials.
	 */
	public static function sanitize_context_for_logging( $context ) {
		if ( ! is_array( $context ) ) {
			return [];
		}
		$sanitized = $context;
		unset( $sanitized['credentials'] );
		unset( $sanitized['connections'] );

		// Inbound webhook data may carry caller auth headers, cookies or secrets.
		if ( isset( $sanitized['trigger']['headers'] ) && is_array( $sanitized['trigger']['headers'] ) ) {
			$sanitized['trigger']['headers'] = ZapPress_API_Action::sanitize_headers( $sanitized['trigger']['headers'] );
		}
		if ( isset( $sanitized['trigger']['body'] ) ) {
			$sanitized['trigger']['body'] = ZapPress_API_Action::sanitize_body( $sanitized['trigger']['body'] );
		}
		if ( isset( $sanitized['trigger']['query'] ) && is_array( $sanitized['trigger']['query'] ) ) {
			$sanitized['trigger']['query'] = ZapPress_API_Action::sanitize_body( $sanitized['trigger']['query'] );
		}
		if ( isset( $sanitized['steps'] ) && is_array( $sanitized['steps'] ) ) {
			foreach ( $sanitized['steps'] as $step_id => $step_data ) {
				if ( is_array( $step_data ) ) {
					$sanitized['steps'][ $step_id ] = ZapPress_API_Action::sanitize_body( $step_data );
					if ( isset( $sanitized['steps'][ $step_id ]['raw_body'] ) && is_string( $sanitized['steps'][ $step_id ]['raw_body'] ) ) {
						$sanitized['steps'][ $step_id ]['raw_body'] = ZapPress_API_Action::sanitize_body( $sanitized['steps'][ $step_id ]['raw_body'] );
					}
				}
			}
		}
		return $sanitized;
	}
}
