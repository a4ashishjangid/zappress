<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Minimal static registry of genuinely implemented native integrations.
 *
 * Generic HTTP actions (`api_call`), HTTP templates, and planned/deferred
 * providers are intentionally excluded.
 */
class ZapPress_Integration_Registry {

	/**
	 * Static definitions for implemented native integrations.
	 *
	 * @return array<string, array>
	 */
	private static function definitions() {
		return [
			'openai' => [
				'id'        => 'openai',
				'name'      => 'OpenAI',
				'service'   => 'openai',
				'auth_type' => 'bearer',
				'test_url'  => 'https://api.openai.com/v1/models',
				'actions'   => [
					'openai_ai_action' => [
						'label'               => 'OpenAI AI Action',
						'handler'             => [ 'ZapPress_AI_Actions', 'execute' ],
						'retryable'           => true,
						'requires_connection' => true,
						'outputs'             => [ 'text', 'description', 'short_description', 'title', 'content', 'target_language', 'linkedin', 'facebook', 'x', 'platforms', 'sentiment', 'summary', 'key_themes', 'suggested_reply' ],
					],
				],
			],
			'linkedin' => [
				'id'        => 'linkedin',
				'name'      => 'LinkedIn',
				'service'   => 'linkedin',
				'auth_type' => 'oauth2',
				'test_url'  => 'https://api.linkedin.com/v2/userinfo',
				'actions'   => [
					'linkedin_create_post' => [
						'label'               => 'LinkedIn Create Post',
						'handler'             => [ 'ZapPress_LinkedIn_Action', 'execute' ],
						'retryable'           => true,
						'requires_connection' => true,
						'outputs'             => [ 'post_id', 'author', 'visibility' ],
					],
				],
			],
			'woocommerce' => [
				'id'        => 'woocommerce',
				'name'      => 'WooCommerce',
				'service'   => 'woocommerce',
				'auth_type' => 'none',
				'test_url'  => '',
				'actions'   => [
					'wc_update_product' => [
						'label'               => 'WooCommerce Update Product',
						'handler'             => [ 'ZapPress_WC_Product_Action', 'execute' ],
						'retryable'           => false,
						'requires_connection' => false,
						'outputs'             => [ 'product_id', 'updated_fields' ],
					],
				],
			],
			'telegram' => [
				'id'        => 'telegram',
				'name'      => 'Telegram',
				'service'   => 'telegram',
				'auth_type' => 'bearer',
				'test_url'  => '',
				'actions'   => [
					'telegram_send_message' => [
						'label'               => 'Telegram Send Message',
						'handler'             => [ 'ZapPress_Telegram_Action', 'execute' ],
						'retryable'           => true,
						'requires_connection' => true,
						'outputs'             => [ 'message_id', 'chat_id' ],
					],
				],
			],
			'whatsapp' => [
				'id'        => 'whatsapp',
				'name'      => 'WhatsApp Cloud API',
				'service'   => 'whatsapp',
				'auth_type' => 'bearer',
				'test_url'  => '',
				'actions'   => [
					'whatsapp_send_template' => [
						'label'               => 'WhatsApp Send Template Message',
						'handler'             => [ 'ZapPress_WhatsApp_Action', 'execute' ],
						'retryable'           => true,
						'requires_connection' => true,
						'outputs'             => [ 'message_id', 'to' ],
					],
				],
			],
			'slack' => [
				'id'        => 'slack',
				'name'      => 'Slack',
				'service'   => 'slack',
				'auth_type' => 'bearer',
				'test_url'  => '',
				'actions'   => [
					'slack_post_message' => [
						'label'               => 'Slack Post Message',
						'handler'             => [ 'ZapPress_Slack_Action', 'execute' ],
						'retryable'           => true,
						'requires_connection' => true,
						'outputs'             => [ 'channel', 'ts' ],
					],
				],
			],
			'discord' => [
				'id'        => 'discord',
				'name'      => 'Discord',
				'service'   => 'discord',
				'auth_type' => 'bearer',
				'test_url'  => '',
				'actions'   => [
					'discord_send_message' => [
						'label'               => 'Discord Send Message',
						'handler'             => [ 'ZapPress_Discord_Action', 'execute' ],
						'retryable'           => true,
						'requires_connection' => true,
						'outputs'             => [ 'status_code', 'sent' ],
					],
				],
			],
			'airtable' => [
				'id'        => 'airtable',
				'name'      => 'Airtable',
				'service'   => 'airtable',
				'auth_type' => 'bearer',
				'test_url'  => '',
				'actions'   => [
					'airtable_create_record' => [
						'label'               => 'Airtable Create Record',
						'handler'             => [ 'ZapPress_Airtable_Action', 'execute' ],
						'retryable'           => true,
						'requires_connection' => true,
						'outputs'             => [ 'record_id', 'created_time' ],
					],
				],
			],
			'mailchimp' => [
				'id'        => 'mailchimp',
				'name'      => 'Mailchimp',
				'service'   => 'mailchimp',
				'auth_type' => 'bearer',
				'test_url'  => '',
				'actions'   => [
					'mailchimp_add_subscriber' => [
						'label'               => 'Mailchimp Upsert Subscriber',
						'handler'             => [ 'ZapPress_Mailchimp_Action', 'execute' ],
						'retryable'           => true,
						'requires_connection' => true,
						'outputs'             => [ 'subscriber_id', 'status', 'list_id' ],
					],
				],
			],
			'brevo' => [
				'id'        => 'brevo',
				'name'      => 'Brevo',
				'service'   => 'brevo',
				'auth_type' => 'apikey',
				'test_url'  => '',
				'actions'   => [
					'brevo_create_contact' => [
						'label'               => 'Brevo Create or Update Contact',
						'handler'             => [ 'ZapPress_Brevo_Action', 'execute' ],
						'retryable'           => true,
						'requires_connection' => true,
						'outputs'             => [ 'contact_id', 'email', 'updated' ],
					],
				],
			],
			'razorpay' => [
				'id'        => 'razorpay',
				'name'      => 'Razorpay',
				'service'   => 'razorpay',
				'auth_type' => 'basic',
				'test_url'  => '',
				'actions'   => [
					'razorpay_fetch_payment' => [
						'label'               => 'Razorpay Fetch Payment',
						'handler'             => [ 'ZapPress_Razorpay_Action', 'execute' ],
						'retryable'           => true,
						'requires_connection' => true,
						'outputs'             => [ 'payment_id', 'status', 'method', 'amount', 'currency', 'captured', 'order_id' ],
					],
				],
			],
			'notion' => [
				'id'        => 'notion',
				'name'      => 'Notion',
				'service'   => 'notion',
				'auth_type' => 'bearer',
				'test_url'  => '',
				'actions'   => [
					'notion_create_page' => [
						'label'               => 'Notion Create Database Page',
						'handler'             => [ 'ZapPress_Notion_Action', 'execute' ],
						'retryable'           => true,
						'requires_connection' => true,
						'outputs'             => [ 'page_id', 'url', 'database_id' ],
					],
				],
			],
			'zoho' => [
				'id'        => 'zoho',
				'name'      => 'Zoho CRM',
				'service'   => 'zoho',
				'auth_type' => 'oauth2',
				'test_url'  => '',
				'actions'   => [
					'zoho_crm_upsert_lead' => [
						'label'               => 'Zoho CRM Upsert Lead',
						'handler'             => [ 'ZapPress_Zoho_Action', 'execute' ],
						'retryable'           => true,
						'requires_connection' => true,
						'outputs'             => [ 'lead_id', 'action', 'status', 'data_center' ],
					],
				],
			],
		];
	}

	/**
	 * Get all registered native integrations (public metadata only, no PHP callables).
	 *
	 * @return array<string, array>
	 */
	public static function all() {
		$out = [];
		foreach ( self::definitions() as $id => $def ) {
			$actions = [];
			foreach ( $def['actions'] as $action_type => $action_def ) {
				$actions[ $action_type ] = [
					'label'               => $action_def['label'],
					'retryable'           => ! empty( $action_def['retryable'] ),
					'requires_connection' => ! empty( $action_def['requires_connection'] ),
					'outputs'             => isset( $action_def['outputs'] ) ? $action_def['outputs'] : [],
				];
			}
			$out[ $id ] = [
				'id'        => $def['id'],
				'name'      => $def['name'],
				'service'   => $def['service'],
				'auth_type' => $def['auth_type'],
				'actions'   => $actions,
			];
		}
		return $out;
	}

	/**
	 * Get a single registered native integration definition by ID, or null if unsupported.
	 */
	public static function get( $id ) {
		$all = self::all();
		$key = strtolower( trim( (string) $id ) );
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Whether an integration ID is registered as a supported native integration.
	 */
	public static function is_supported( $id ) {
		return null !== self::get( $id );
	}

	/**
	 * Get the default connection test URL for a registered native integration, if any.
	 */
	public static function get_test_url( $service ) {
		$defs = self::definitions();
		$key  = strtolower( trim( (string) $service ) );
		return isset( $defs[ $key ]['test_url'] ) ? $defs[ $key ]['test_url'] : '';
	}

	/**
	 * Look up a registered action definition (including internal handler) by step type.
	 */
	public static function get_action( $step_type ) {
		$type = trim( (string) $step_type );
		if ( '' === $type ) {
			return null;
		}
		foreach ( self::definitions() as $provider_id => $def ) {
			if ( isset( $def['actions'][ $type ] ) ) {
				$action                = $def['actions'][ $type ];
				$action['provider_id'] = $provider_id;
				$action['service']     = $def['service'];
				return $action;
			}
		}
		return null;
	}

	/**
	 * Get the expected service/provider slug for a registered action step type, or '' if generic/unknown.
	 */
	public static function get_action_provider( $step_type ) {
		$action = self::get_action( $step_type );
		return $action ? $action['service'] : '';
	}

	/**
	 * Whether a registered action step type is marked retryable.
	 */
	public static function is_retryable_action( $step_type ) {
		$action = self::get_action( $step_type );
		return $action ? ! empty( $action['retryable'] ) : false;
	}
}
