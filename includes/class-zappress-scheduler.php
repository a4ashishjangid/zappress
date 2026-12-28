<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cron scheduler core manager
 */
class ZapPress_Scheduler {

	const LOCK_NAME           = 'zappress_cron_lock';
	const MAX_CATCHUP_SECONDS = 3600;
	const SLOT_RETENTION_SEC  = 10800;
	const MAX_RECENT_SLOTS    = 180;

	/**
	 * Supported scheduler interval values.
	 *
	 * @return string[]
	 */
	public static function supported_intervals() {
		return [ 'every_minute', 'every_5_minutes', 'hourly', 'daily', 'weekly', 'monthly', 'custom' ];
	}

	/**
	 * Validate a scheduler trigger_config array.
	 *
	 * @param mixed $config Trigger configuration.
	 * @return true|WP_Error
	 */
	public static function validate_trigger_config( $config ) {
		if ( ! is_array( $config ) ) {
			return new WP_Error( 'invalid_trigger_config', 'Scheduler trigger_config must be an object.', [ 'status' => 400 ] );
		}

		$interval = isset( $config['interval'] ) && '' !== (string) $config['interval']
			? (string) $config['interval']
			: 'hourly';

		if ( ! in_array( $interval, self::supported_intervals(), true ) ) {
			return new WP_Error(
				'invalid_schedule_interval',
				sprintf( 'Unsupported schedule interval "%s".', sanitize_text_field( $interval ) ),
				[ 'status' => 400 ]
			);
		}

		if ( 'custom' !== $interval ) {
			return true;
		}

		$cron_expr = isset( $config['cron_expression'] ) ? trim( (string) $config['cron_expression'] ) : '';
		if ( '' === $cron_expr ) {
			return new WP_Error( 'missing_cron_expression', 'Custom schedules require a 5-field cron_expression.', [ 'status' => 400 ] );
		}

		$cron_valid = self::validate_cron_expression( $cron_expr );
		if ( is_wp_error( $cron_valid ) ) {
			return $cron_valid;
		}

		if ( isset( $config['schedule'] ) ) {
			$sch = $config['schedule'];
			if ( ! is_array( $sch ) ) {
				return new WP_Error( 'invalid_schedule_object', 'Schedule configuration object must be an associative array.', [ 'status' => 400 ] );
			}
			$type = isset( $sch['type'] ) ? (string) $sch['type'] : '';
			if ( ! in_array( $type, [ 'daily', 'weekly', 'monthly' ], true ) ) {
				return new WP_Error( 'invalid_schedule_type', 'Schedule type must be daily, weekly, or monthly.', [ 'status' => 400 ] );
			}
			$hour   = self::parse_strict_int( isset( $sch['hour'] ) ? $sch['hour'] : null );
			$minute = self::parse_strict_int( isset( $sch['minute'] ) ? $sch['minute'] : null );
			if ( null === $hour || $hour < 0 || $hour > 23 ) {
				return new WP_Error( 'invalid_schedule_hour', 'Schedule hour must be an integer between 0 and 23.', [ 'status' => 400 ] );
			}
			if ( null === $minute || $minute < 0 || $minute > 59 ) {
				return new WP_Error( 'invalid_schedule_minute', 'Schedule minute must be an integer between 0 and 59.', [ 'status' => 400 ] );
			}

			if ( 'weekly' === $type ) {
				$weekday = self::parse_strict_int( isset( $sch['weekday'] ) ? $sch['weekday'] : null );
				if ( null === $weekday || $weekday < 0 || $weekday > 6 ) {
					return new WP_Error( 'invalid_schedule_weekday', 'Schedule weekday must be an integer between 0 and 6.', [ 'status' => 400 ] );
				}
				$expected_cron = sprintf( '%d %d * * %d', $minute, $hour, $weekday );
			} elseif ( 'monthly' === $type ) {
				$day = self::parse_strict_int( isset( $sch['day'] ) ? $sch['day'] : null );
				if ( null === $day || $day < 1 || $day > 28 ) {
					return new WP_Error( 'invalid_schedule_day', 'Schedule day must be an integer between 1 and 28.', [ 'status' => 400 ] );
				}
				$expected_cron = sprintf( '%d %d %d * *', $minute, $hour, $day );
			} else {
				$expected_cron = sprintf( '%d %d * * *', $minute, $hour );
			}

			$normalized_cron = preg_replace( '/\s+/', ' ', $cron_expr );
			if ( $normalized_cron !== $expected_cron ) {
				return new WP_Error(
					'inconsistent_schedule',
					sprintf( 'Schedule object does not match cron_expression (expected "%s").', $expected_cron ),
					[ 'status' => 400 ]
				);
			}
		}

		return true;
	}

	/**
	 * Parse an integer strictly (rejecting floats/non-numeric strings).
	 *
	 * @param mixed $val Raw value.
	 * @return int|null
	 */
	private static function parse_strict_int( $val ) {
		if ( is_int( $val ) ) {
			return $val;
		}
		if ( is_string( $val ) && preg_match( '/^-?\d+$/', trim( $val ) ) ) {
			return intval( trim( $val ) );
		}
		return null;
	}

	/**
	 * Validate a standard 5-field cron expression.
	 *
	 * @param string $cron_expression Raw 5-field cron string.
	 * @return true|WP_Error
	 */
	public static function validate_cron_expression( $cron_expression ) {
		$parts = preg_split( '/\s+/', trim( (string) $cron_expression ) );
		if ( ! is_array( $parts ) || 5 !== count( $parts ) ) {
			return new WP_Error( 'invalid_cron_fields', 'Cron expression must have exactly five fields (minute hour day month weekday).', [ 'status' => 400 ] );
		}

		$months = [ 'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12 ];
		$days   = [ 'sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6 ];

		$specs = [
			[ 'minute', $parts[0], 0, 59, [] ],
			[ 'hour', $parts[1], 0, 23, [] ],
			[ 'day of month', $parts[2], 1, 31, [] ],
			[ 'month', $parts[3], 1, 12, $months ],
			[ 'day of week', $parts[4], 0, 7, $days ],
		];

		foreach ( $specs as $spec ) {
			list( $label, $field, $min, $max, $names ) = $spec;
			if ( ! self::is_valid_cron_field( $field, $min, $max, $names ) ) {
				return new WP_Error(
					'invalid_cron_syntax',
					sprintf( 'Invalid %s field "%s" in cron expression.', $label, sanitize_text_field( $field ) ),
					[ 'status' => 400 ]
				);
			}
		}

		return true;
	}

	/**
	 * Validate a single cron field against bounds and optional named tokens.
	 */
	private static function is_valid_cron_field( $field, $min, $max, $names = [] ) {
		if ( '' === $field ) {
			return false;
		}
		$to_int = function ( $token ) use ( $names ) {
			$token = strtolower( $token );
			if ( isset( $names[ $token ] ) ) {
				return $names[ $token ];
			}
			return ctype_digit( $token ) ? intval( $token ) : null;
		};

		foreach ( explode( ',', $field ) as $part ) {
			if ( '' === $part ) {
				return false;
			}
			if ( false !== strpos( $part, '/' ) ) {
				$step_parts = explode( '/', $part );
				if ( 2 !== count( $step_parts ) ) {
					return false;
				}
				list( $part, $step_raw ) = $step_parts;
				if ( '' === $part || ! ctype_digit( $step_raw ) || intval( $step_raw ) < 1 ) {
					return false;
				}
			}

			if ( '*' === $part ) {
				continue;
			}
			if ( false !== strpos( $part, '-' ) ) {
				$range_parts = explode( '-', $part );
				if ( 2 !== count( $range_parts ) ) {
					return false;
				}
				$lo = $to_int( $range_parts[0] );
				$hi = $to_int( $range_parts[1] );
				if ( null === $lo || null === $hi || $lo < $min || $hi > $max || $lo > $hi ) {
					return false;
				}
			} else {
				$val = $to_int( $part );
				if ( null === $val || $val < $min || $val > $max ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Hook scheduler actions.
	 */
	public static function init() {
		add_filter( 'cron_schedules', [ __CLASS__, 'add_cron_intervals' ] );
		add_action( 'zappress_scheduler_cron_event', [ __CLASS__, 'run_scheduler_jobs' ] );

		// Hook cron activation helper
		add_action( 'init', [ __CLASS__, 'schedule_heartbeat' ] );
	}

	/**
	 * Add custom intervals to WordPress schedules.
	 */
	public static function add_cron_intervals( $schedules ) {
		$schedules['zappress_minute'] = [
			'interval' => 60,
			'display'  => esc_html__( 'Every Minute (ZapPress)', 'zappress' ),
		];
		$schedules['zappress_5_minutes'] = [
			'interval' => 300,
			'display'  => esc_html__( 'Every 5 Minutes (ZapPress)', 'zappress' ),
		];
		return $schedules;
	}

	/**
	 * Register recurring event if not registered.
	 */
	public static function schedule_heartbeat() {
		if ( ! wp_next_scheduled( 'zappress_scheduler_cron_event' ) ) {
			wp_schedule_event( time(), 'zappress_minute', 'zappress_scheduler_cron_event' );
		}
	}

	/**
	 * Run due scheduler jobs.
	 */
	public static function run_scheduler_jobs() {
		// Prevent overlapping cron runs from executing the same workflow or retry twice.
		$token = self::acquire_lock( self::LOCK_NAME, 5 * MINUTE_IN_SECONDS );
		if ( false === $token ) {
			return;
		}
		try {
			self::do_scheduler_jobs();
		} finally {
			self::release_lock( self::LOCK_NAME, $token );
		}
	}

	/**
	 * Atomic token-owned lock via add_option() + conditional SQL CAS stale-lock reclamation.
	 *
	 * @param string   $name Lock option name.
	 * @param int      $ttl  Lock TTL in seconds.
	 * @param int|null $now  Optional timestamp override for deterministic tests.
	 * @return string|false Unique ownership token on success, false if held.
	 */
	public static function acquire_lock( $name, $ttl, $now = null ) {
		global $wpdb;
		$now   = null === $now ? time() : intval( $now );
		$token = wp_generate_password( 16, false, false );
		$value = ( $now + intval( $ttl ) ) . '|' . $token;

		if ( add_option( $name, $value, '', false ) ) {
			return $token;
		}

		// Reclaim only if the stored expiry prefix is strictly older than $now.
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
				$value,
				$name,
				$now
			)
		);
		if ( 1 === intval( $updated ) ) {
			wp_cache_delete( $name, 'options' );
			return $token;
		}

		return false;
	}

	/**
	 * Release a lock only if its stored ownership token still matches $token.
	 *
	 * @param string $name  Lock option name.
	 * @param string $token Ownership token returned by acquire_lock().
	 * @return bool True if released, false if already reclaimed or missing.
	 */
	public static function release_lock( $name, $token ) {
		global $wpdb;
		if ( '' === (string) $token ) {
			return false;
		}
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name = %s AND SUBSTRING_INDEX(option_value, '|', -1) = %s",
				$name,
				(string) $token
			)
		);
		if ( 1 === intval( $deleted ) ) {
			wp_cache_delete( $name, 'options' );
			return true;
		}
		return false;
	}

	/**
	 * Execute due scheduler workflows, pending retries, and daily maintenance.
	 *
	 * @param int|null          $now Optional Unix timestamp for deterministic testing.
	 * @param DateTimeZone|null $tz  Optional timezone for deterministic testing.
	 */
	public static function do_scheduler_jobs( $now = null, $tz = null ) {
		$now = null === $now ? time() : intval( $now );
		$tz  = ( $tz instanceof DateTimeZone )
			? $tz
			: ( function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );

		$workflows = ZapPress_DB::get_active_workflows_by_trigger( 'scheduler' );
		if ( ! empty( $workflows ) ) {
			foreach ( $workflows as $w ) {
				$config    = isset( $w['trigger_config'] ) && is_array( $w['trigger_config'] ) ? $w['trigger_config'] : [];
				$interval  = isset( $config['interval'] ) && '' !== (string) $config['interval'] ? $config['interval'] : 'hourly';
				$cron_expr = isset( $config['cron_expression'] ) ? $config['cron_expression'] : '';

				$last_run   = intval( get_option( 'zappress_workflow_last_run_' . $w['id'], 0 ) );
				$matched_ts = null;

				switch ( $interval ) {
					case 'every_minute':
						if ( $now - $last_run >= 58 ) {
							$matched_ts = $now;
						}
						break;
					case 'every_5_minutes':
						if ( $now - $last_run >= 295 ) {
							$matched_ts = $now;
						}
						break;
					case 'hourly':
						if ( $now - $last_run >= 3590 ) {
							$matched_ts = $now;
						}
						break;
					case 'daily':
						if ( $now - $last_run >= 86350 ) {
							$matched_ts = $now;
						}
						break;
					case 'weekly':
						if ( $now - $last_run >= 604750 ) {
							$matched_ts = $now;
						}
						break;
					case 'monthly':
						if ( $now - $last_run >= 2591900 ) {
							$matched_ts = $now;
						}
						break;
					case 'custom':
						if ( ! empty( $cron_expr ) ) {
							$sched_state  = get_option( 'zappress_workflow_last_sched_' . $w['id'], [] );
							$last_ts      = isset( $sched_state['last_ts'] ) ? intval( $sched_state['last_ts'] ) : 0;
							$recent_slots = ( isset( $sched_state['recent_slots'] ) && is_array( $sched_state['recent_slots'] ) )
								? $sched_state['recent_slots']
								: [];

							$matched_ts = self::find_due_cron_occurrence( $cron_expr, $last_run, $last_ts, $recent_slots, $now, $tz );
							if ( null !== $matched_ts ) {
								$parts            = preg_split( '/\s+/', trim( (string) $cron_expr ) );
								$is_interval_hour = isset( $parts[1] ) && self::is_interval_hour_field( $parts[1] );
								if ( ! $is_interval_hour ) {
									$dt_matched                = ( new DateTimeImmutable( '@' . $matched_ts ) )->setTimezone( $tz );
									$recent_slots[ $dt_matched->format( 'Y-m-d H:i' ) ] = $matched_ts;
								}
								$recent_slots = self::prune_recent_slots( $recent_slots, $now );
								update_option(
									'zappress_workflow_last_sched_' . $w['id'],
									[
										'last_ts'      => $matched_ts,
										'recent_slots' => $recent_slots,
									],
									false
								);
							}
						}
						break;
				}

				if ( null !== $matched_ts ) {
					update_option( 'zappress_workflow_last_run_' . $w['id'], $now );
					$dt_now   = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz );
					$dt_sched = ( new DateTimeImmutable( '@' . $matched_ts ) )->setTimezone( $tz );
					$context  = [
						'timestamp'    => $now,
						'date'         => gmdate( 'Y-m-d H:i:s', $now ),
						'local_date'   => $dt_now->format( 'Y-m-d H:i:s' ),
						'timezone'     => $tz->getName(),
						'scheduled_at' => $dt_sched->format( DateTimeInterface::ATOM ),
					];
					ZapPress_Engine::execute_workflow( $w['id'], $context );
				}
			}
		}

		// Process pending retries
		self::process_pending_retries();

		// Run periodic log cleanup maintenance once per day
		self::maybe_run_daily_maintenance();
	}

	/**
	 * Run daily maintenance tasks (log pruning, legacy files cleanup).
	 */
	public static function maybe_run_daily_maintenance() {
		$last_purge = intval( get_option( 'zappress_last_daily_purge', 0 ) );
		if ( time() - $last_purge >= DAY_IN_SECONDS ) {
			update_option( 'zappress_last_daily_purge', time(), false );
			ZapPress_DB::purge_expired_logs( 30 );
			// Prune expired dedup locks; failure must not interrupt other maintenance.
			try {
				ZapPress_DB::purge_expired_dedup_locks();
			} catch ( \Throwable $e ) {
				// Non-fatal: continue maintenance.
			}
			// Don't wipe logs the site owner has deliberately enabled.
			if ( ! apply_filters( 'zappress_enable_file_logging', false ) ) {
				ZapPress_DB::cleanup_legacy_log_files();
			}
		}
	}

	/**
	 * Process execution retries that are due.
	 */
	public static function process_pending_retries() {
		global $wpdb;
		$table_retries = $wpdb->prefix . 'zappress_retries';
		$now_utc = gmdate( 'Y-m-d H:i:s' );

		$retries = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM $table_retries WHERE status = 'pending' AND next_run <= %s", $now_utc ),
			ARRAY_A
		);

		foreach ( $retries as $r ) {
			$execution_state = json_decode( $r['execution_state'], true ) ?: [];
			$workflow_id = intval( $r['workflow_id'] );
			$attempt = intval( $r['attempt_count'] ) + 1;
			$max = intval( $r['max_retries'] );

			// Try resuming the workflow
			$success = ZapPress_Engine::resume_workflow( $workflow_id, $execution_state );

			if ( $success ) {
				$wpdb->update( $table_retries, [ 'status' => 'completed', 'attempt_count' => $attempt ], [ 'id' => $r['id'] ] );
			} else {
				if ( $attempt >= $max ) {
					$wpdb->update( $table_retries, [ 'status' => 'failed', 'attempt_count' => $attempt ], [ 'id' => $r['id'] ] );
					self::trigger_failure_notifications( $workflow_id, "Max retry limit reached ($max attempts)." );
				} else {
					$interval_str = $r['retry_interval'];
					$minutes = 5;
					if ( $interval_str === '1m' ) {
						$minutes = 1;
					} elseif ( $interval_str === '1h' ) {
						$minutes = 60;
					}

					$next_run = gmdate( 'Y-m-d H:i:s', time() + ( $minutes * 60 ) );
					$wpdb->update( $table_retries, [
						'attempt_count'   => $attempt,
						'next_run'        => $next_run,
						'execution_state' => wp_json_encode( $execution_state ),
					], [ 'id' => $r['id'] ] );
				}
			}
		}
	}

	/**
	 * Trigger email notifications on fatal workflow failures.
	 */
	public static function trigger_failure_notifications( $workflow_id, $reason ) {
		$workflow = ZapPress_DB::get_workflow( $workflow_id );
		$name = $workflow ? $workflow['name'] : 'Unknown Workflow';

		// Email notification
		if ( get_option( 'zappress_settings_notify_email', 'yes' ) === 'yes' ) {
			$to = get_option( 'admin_email' );
			$subject = sprintf( '[Alert] Workflow Execution Failed: %s', $name );
			$message = sprintf(
				'<p>The workflow <strong>%s</strong> (ID: %d) has reached the maximum retry limit and failed.</p><p>Reason: %s</p><p>Please inspect logs in the ZapPress dashboard.</p>',
				esc_html( $name ),
				$workflow_id,
				esc_html( $reason )
			);
			wp_mail( $to, $subject, $message, [ 'Content-Type: text/html; charset=UTF-8' ] );
		}

		// Webhook notification
		if ( get_option( 'zappress_settings_notify_webhook', 'no' ) === 'yes' ) {
			$webhook_url = get_option( 'zappress_settings_webhook_url', '' );
			if ( ! empty( $webhook_url ) && true === ZapPress_API_Action::validate_outbound_url( $webhook_url ) ) {
				wp_safe_remote_post( $webhook_url, [
					'headers'  => [ 'Content-Type' => 'application/json' ],
					'body'     => wp_json_encode( [
						'text' => sprintf( "🚨 [ZapPress Alert] Workflow execution failed for '%s' (ID: %d).\nReason: %s", $name, $workflow_id, $reason )
					] ),
					'blocking' => false,
				] );
			}
		}
	}

	/**
	 * Determine whether a cron hour field is interval-style (wildcard or stepped wildcard).
	 * Fixed hours, lists, ranges, and restricted stepped ranges (e.g. 1-5/2) are wall-clock.
	 */
	public static function is_interval_hour_field( $hour_field ) {
		$hour_field = trim( (string) $hour_field );
		return '*' === $hour_field || 1 === preg_match( '/^\*\/[1-9][0-9]*$/', $hour_field );
	}

	/**
	 * Prune recent_slots to 0 <= ($reference_ts - slot_ts) <= SLOT_RETENTION_SEC and cap at MAX_RECENT_SLOTS.
	 *
	 * @param array<string, int> $recent_slots Map of 'Y-m-d H:i' => Unix timestamp.
	 * @param int                $reference_ts Reference Unix timestamp.
	 * @return array<string, int>
	 */
	public static function prune_recent_slots( $recent_slots, $reference_ts ) {
		if ( ! is_array( $recent_slots ) ) {
			return [];
		}
		$reference_ts = intval( $reference_ts );
		$kept         = [];
		foreach ( $recent_slots as $slot => $ts ) {
			$ts  = intval( $ts );
			$age = $reference_ts - $ts;
			if ( $age >= 0 && $age <= self::SLOT_RETENTION_SEC ) {
				$kept[ (string) $slot ] = $ts;
			}
		}
		if ( count( $kept ) > self::MAX_RECENT_SLOTS ) {
			asort( $kept );
			$kept = array_slice( $kept, -self::MAX_RECENT_SLOTS, self::MAX_RECENT_SLOTS, true );
		}
		return $kept;
	}

	/**
	 * Find the latest eligible cron occurrence within the bounded 60-minute catch-up window.
	 * On first activation ($last_run <= 0), evaluates only the current minute (no historical catch-up).
	 *
	 * @param string             $cron_expression 5-field cron expression.
	 * @param int                $last_run        Last execution timestamp (0 if never run).
	 * @param int                $last_ts         Last scheduled occurrence timestamp.
	 * @param array<string, int> $recent_slots    Processed wall-clock slots.
	 * @param int                $now             Current Unix timestamp.
	 * @param DateTimeZone       $tz              Site timezone.
	 * @return int|null Matched scheduled occurrence timestamp, or null if not due.
	 */
	public static function find_due_cron_occurrence( $cron_expression, $last_run, $last_ts, $recent_slots, $now, $tz ) {
		$parts = preg_split( '/\s+/', trim( (string) $cron_expression ) );
		if ( ! is_array( $parts ) || 5 !== count( $parts ) ) {
			return null;
		}
		$is_interval_hour = self::is_interval_hour_field( $parts[1] );
		$current_minute   = intval( floor( intval( $now ) / 60 ) * 60 );
		$last_run         = intval( $last_run );
		$last_ts          = intval( $last_ts );
		$min_ts           = ( $last_run <= 0 ) ? $current_minute : ( $current_minute - self::MAX_CATCHUP_SECONDS );

		for ( $candidate = $current_minute; $candidate >= $min_ts; $candidate -= 60 ) {
			if ( $last_run > 0 && $candidate <= $last_run ) {
				break;
			}
			if ( $last_ts > 0 && $candidate <= $last_ts ) {
				break;
			}
			if ( ! self::cron_matches_timestamp( $cron_expression, $candidate, $tz ) ) {
				continue;
			}
			if ( ! $is_interval_hour ) {
				$dt_cand  = ( new DateTimeImmutable( '@' . $candidate ) )->setTimezone( $tz );
				$slot_key = $dt_cand->format( 'Y-m-d H:i' );
				if ( isset( $recent_slots[ $slot_key ] ) ) {
					continue;
				}
			}
			return $candidate;
		}

		return null;
	}

	/**
	 * Evaluate standard 5-field cron syntax (minute hour day-of-month month day-of-week)
	 * in the site's timezone. Supports wildcards, lists, ranges and steps (for example 1-30/5 or 10/15),
	 * month/day names and 7 as Sunday. As in standard cron, when both day-of-month and
	 * day-of-week are restricted, either one matching is enough.
	 */
	public static function is_cron_due( $cron_expression, $last_run_time, $now = null, $tz = null ) {
		$now = null === $now ? time() : intval( $now );
		if ( $now - intval( $last_run_time ) < 59 ) {
			return false;
		}
		$tz = ( $tz instanceof DateTimeZone )
			? $tz
			: ( function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );

		return self::cron_matches_timestamp( $cron_expression, $now, $tz );
	}

	/**
	 * Check whether a 5-field cron expression matches a specific Unix timestamp in $tz.
	 */
	public static function cron_matches_timestamp( $cron_expression, $timestamp, $tz ) {
		$parts = preg_split( '/\s+/', trim( (string) $cron_expression ) );
		if ( ! is_array( $parts ) || count( $parts ) < 5 ) {
			return false;
		}
		list( $min, $hour, $dom, $mon, $dow ) = $parts;

		$dt = ( new DateTimeImmutable( '@' . intval( $timestamp ) ) )->setTimezone( $tz );

		$months = [ 'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12 ];
		$days   = [ 'sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6 ];

		$current_dow = intval( $dt->format( 'w' ) );
		$dow_ok      = self::cron_field_matches( $dow, $current_dow, 0, 7, $days )
			|| ( 0 === $current_dow && self::cron_field_matches( $dow, 7, 0, 7, $days ) );
		$dom_ok      = self::cron_field_matches( $dom, intval( $dt->format( 'j' ) ), 1, 31 );

		if ( '*' !== $dom[0] && '*' !== $dow[0] ) {
			$day_ok = $dom_ok || $dow_ok;
		} else {
			$day_ok = $dom_ok && $dow_ok;
		}

		return self::cron_field_matches( $min, intval( $dt->format( 'i' ) ), 0, 59 )
			&& self::cron_field_matches( $hour, intval( $dt->format( 'G' ) ), 0, 23 )
			&& $day_ok
			&& self::cron_field_matches( $mon, intval( $dt->format( 'n' ) ), 1, 12, $months );
	}

	/**
	 * Match one cron field (for example a list such as 1-5,10) against a value.
	 */
	private static function cron_field_matches( $field, $value, $min, $max, $names = [] ) {
		$to_int = function ( $token ) use ( $names ) {
			$token = strtolower( $token );
			if ( isset( $names[ $token ] ) ) {
				return $names[ $token ];
			}
			return ctype_digit( $token ) ? intval( $token ) : null;
		};

		foreach ( explode( ',', $field ) as $part ) {
			$step = 1;
			if ( false !== strpos( $part, '/' ) ) {
				list( $part, $step_raw ) = explode( '/', $part, 2 );
				if ( ! ctype_digit( $step_raw ) || intval( $step_raw ) < 1 ) {
					continue;
				}
				$step = intval( $step_raw );
			}

			if ( '*' === $part || '' === $part ) {
				$lo = $min;
				$hi = $max;
			} elseif ( false !== strpos( $part, '-' ) ) {
				list( $a, $b ) = explode( '-', $part, 2 );
				$lo = $to_int( $a );
				$hi = $to_int( $b );
			} else {
				$lo = $to_int( $part );
				$hi = ( $step > 1 ) ? $max : $lo; // "10/15" means 10-max every 15.
			}

			if ( null === $lo || null === $hi ) {
				continue;
			}
			if ( $value >= $lo && $value <= $hi && 0 === ( $value - $lo ) % $step ) {
				return true;
			}
		}
		return false;
	}
}
