<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * WordPress and WooCommerce Trigger Hook Adapters
 */
class ZapPress_Triggers {

	/**
	 * Constructor to initialize hooks.
	 */
	public function __construct() {
		// Core WP Triggers
		add_action( 'user_register', [ $this, 'wp_user_registered' ], 10, 1 );
		add_action( 'wp_login', [ $this, 'wp_user_login' ], 10, 2 );
		add_action( 'transition_post_status', [ $this, 'wp_post_status_transition' ], 10, 3 );
		add_action( 'post_updated', [ $this, 'wp_post_updated' ], 10, 3 );
		add_action( 'comment_post', [ $this, 'wp_comment_added' ], 10, 3 );

		// Contact Form 7 (the hook only fires when CF7 is active).
		// before_send_mail runs for every valid, non-spam submission, even if the site cannot send email.
		add_action( 'wpcf7_before_send_mail', [ $this, 'cf7_form_submitted' ], 10, 1 );

		// ZapPress internal workflow failure trigger.
		add_action( 'zappress_workflow_failed', [ $this, 'zappress_workflow_failed' ], 10, 4 );

		// WooCommerce Triggers (Condition Check)
		if ( class_exists( 'WooCommerce' ) ) {
			add_action( 'woocommerce_new_order', [ $this, 'wc_order_created' ], 10, 2 );
			add_action( 'woocommerce_payment_complete', [ $this, 'wc_order_paid' ], 10, 1 );
			add_action( 'woocommerce_order_status_completed', [ $this, 'wc_order_completed' ], 10, 1 );
			add_action( 'woocommerce_order_status_refunded', [ $this, 'wc_order_refunded' ], 10, 1 );
			add_action( 'woocommerce_new_product', [ $this, 'wc_product_created' ], 10, 2 );
			add_action( 'woocommerce_update_product', [ $this, 'wc_product_updated' ], 10, 2 );
			add_action( 'woocommerce_low_stock', [ $this, 'wc_low_stock' ], 10, 1 );
			add_action( 'woocommerce_no_stock', [ $this, 'wc_low_stock' ], 10, 1 );
			add_action( 'comment_post', [ $this, 'wc_product_review_added' ], 20, 3 );
		}
	}

	/**
	 * Only public post types fire post triggers (skips menu items, templates, etc.).
	 */
	private function is_public_post_type( $post_type ) {
		$obj = get_post_type_object( $post_type );
		return $obj && $obj->public;
	}

	/**
	 * Run workflows matching a specific trigger.
	 */
	private function trigger_workflows( $trigger_type, $context ) {
		$workflows = ZapPress_DB::get_active_workflows_by_trigger( $trigger_type );
		foreach ( $workflows as $w ) {
			ZapPress_Engine::execute_workflow( $w['id'], $context );
		}
	}

	/**
	 * ZapPress Workflow Failed trigger with strict recursion guard.
	 */
	public function zappress_workflow_failed( $workflow_id, $error_message = '', $step_id = '', $step_type = '' ) {
		static $in_failure_dispatch = false;
		if ( $in_failure_dispatch ) {
			return;
		}

		$workflow_id = intval( $workflow_id );
		$failed_wf   = ZapPress_DB::get_workflow( $workflow_id );
		if ( $failed_wf && 'zappress_workflow_failed' === (string) $failed_wf['trigger_type'] ) {
			return;
		}

		$in_failure_dispatch = true;
		try {
			$context = [
				'workflow_id'   => $workflow_id,
				'workflow_name' => $failed_wf ? (string) $failed_wf['name'] : ( 'Workflow #' . $workflow_id ),
				'step_id'       => (string) $step_id,
				'step_type'     => (string) $step_type,
				'error_message' => ZapPress_API_Action::sanitize_text( (string) $error_message ),
				'failed_at'     => current_time( 'mysql' ),
			];
			$workflows = ZapPress_DB::get_active_workflows_by_trigger( 'zappress_workflow_failed' );
			foreach ( $workflows as $w ) {
				if ( intval( $w['id'] ) === $workflow_id ) {
					continue;
				}
				ZapPress_Engine::execute_workflow( $w['id'], $context );
			}
		} finally {
			$in_failure_dispatch = false;
		}
	}

	/**
	 * WordPress Triggers
	 */
	public function wp_user_registered( $user_id ) {
		$user = get_userdata( $user_id );
		if ( $user ) {
			$context = [
				'user_id'      => $user_id,
				'user_login'   => $user->user_login,
				'user_email'   => $user->user_email,
				'display_name' => $user->display_name,
				'first_name'   => (string) $user->first_name,
				'last_name'    => (string) $user->last_name,
			];
			$this->trigger_workflows( 'wp_user_registered', $context );
		}
	}

	public function wp_user_login( $user_login, $user ) {
		if ( $user ) {
			$context = [
				'user_id'      => $user->ID,
				'user_login'   => $user->user_login,
				'user_email'   => $user->user_email,
				'display_name' => $user->display_name,
			];
			$this->trigger_workflows( 'wp_user_login', $context );
		}
	}

	/**
	 * Trigger workflow only when a post transitions from a non-published state to published.
	 */
	public function wp_post_status_transition( $new_status, $old_status, $post ) {
		// Only trigger when moving from a non-published status to published
		if ( 'publish' !== $new_status || 'publish' === $old_status ) {
			return;
		}
		if ( ! $post || ! isset( $post->ID ) || ! $this->is_public_post_type( $post->post_type ) ) {
			return;
		}
		// Ignore revisions & autosaves
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}
		$context = [
			'post_id'      => $post->ID,
			'post_title'   => $post->post_title,
			'post_content' => $post->post_content,
			'post_type'    => $post->post_type,
			'post_url'     => get_permalink( $post->ID ),
			'author_email' => get_the_author_meta( 'user_email', $post->post_author ),
		];
		$this->trigger_workflows( 'wp_post_published', $context );
	}

	public function wp_post_updated( $post_id, $post_after, $post_before ) {
		if ( ! $this->is_public_post_type( $post_after->post_type ) ) {
			return;
		}
		// Ignore revisions & autosaves
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$context = [
			'post_id'      => $post_id,
			'post_title'   => $post_after->post_title,
			'post_content' => $post_after->post_content,
			'post_url'     => get_permalink( $post_id ),
			'author_email' => get_the_author_meta( 'user_email', $post_after->post_author ),
		];
		$this->trigger_workflows( 'wp_post_updated', $context );
	}

	public function wp_comment_added( $comment_id, $comment_approved, $commentdata ) {
		$context = [
			'comment_id'           => $comment_id,
			'comment_author'       => isset( $commentdata['comment_author'] ) ? $commentdata['comment_author'] : '',
			'comment_author_email' => isset( $commentdata['comment_author_email'] ) ? $commentdata['comment_author_email'] : '',
			'comment_content'      => isset( $commentdata['comment_content'] ) ? $commentdata['comment_content'] : '',
		];
		$this->trigger_workflows( 'wp_comment_added', $context );
	}

	/**
	 * WooCommerce Product Review Added trigger.
	 */
	public function wc_product_review_added( $comment_id, $comment_approved, $commentdata = [] ) {
		if ( 'spam' === $comment_approved || 'trash' === $comment_approved ) {
			return;
		}
		$comment = get_comment( $comment_id );
		if ( ! $comment || empty( $comment->comment_post_ID ) ) {
			return;
		}
		$product_id = intval( $comment->comment_post_ID );
		if ( 'product' !== get_post_type( $product_id ) ) {
			return;
		}
		$rating       = get_comment_meta( $comment_id, 'rating', true );
		$comment_type = isset( $comment->comment_type ) ? (string) $comment->comment_type : '';
		if ( 'review' !== $comment_type && '' === (string) $rating ) {
			return;
		}

		$product_name = '';
		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product && is_object( $product ) && method_exists( $product, 'get_name' ) ) {
				$product_name = (string) $product->get_name();
			}
		}
		if ( '' === $product_name ) {
			$product_name = (string) get_the_title( $product_id );
		}

		$context = [
			'comment_id'     => intval( $comment_id ),
			'product_id'     => $product_id,
			'product_name'   => $product_name,
			'rating'         => '' !== (string) $rating ? intval( $rating ) : 0,
			'review_text'    => (string) $comment->comment_content,
			'reviewer_name'  => (string) $comment->comment_author,
			'reviewer_email' => (string) $comment->comment_author_email,
		];
		$this->trigger_workflows( 'wc_product_review_added', $context );
	}

	/**
	 * Contact Form 7: a visitor submitted a form.
	 * Fields are available as {{trigger.fields.your-email}} etc. (checkbox lists become "a, b").
	 */
	public function cf7_form_submitted( $contact_form ) {
		if ( ! class_exists( 'WPCF7_Submission' ) || ! is_object( $contact_form ) ) {
			return;
		}
		$submission = WPCF7_Submission::get_instance();
		if ( ! $submission ) {
			return;
		}

		$fields = [];
		foreach ( (array) $submission->get_posted_data() as $name => $value ) {
			if ( 0 === strpos( (string) $name, '_' ) ) {
				continue; // CF7 internals such as _wpcf7_*.
			}
			if ( is_array( $value ) ) {
				$value = implode( ', ', array_filter( $value, 'is_scalar' ) );
			}
			if ( is_scalar( $value ) ) {
				$fields[ $name ] = (string) $value;
			}
		}

		$context = [
			'form_id'      => (int) $contact_form->id(),
			'form_title'   => $contact_form->title(),
			'submitted_at' => current_time( 'mysql' ),
			'page_url'     => (string) $submission->get_meta( 'url' ),
			'fields'       => $fields,
		];

		foreach ( ZapPress_DB::get_active_workflows_by_trigger( 'cf7_form_submitted' ) as $w ) {
			$only = isset( $w['trigger_config']['form_id'] ) ? intval( $w['trigger_config']['form_id'] ) : 0;
			if ( $only && $only !== $context['form_id'] ) {
				continue; // This workflow listens to a different form.
			}
			ZapPress_Engine::execute_workflow( $w['id'], $context );
		}
	}

	/**
	 * WooCommerce Triggers
	 */
	public function wc_order_created( $order_id, $order ) {
		if ( ! $order ) {
			$order = wc_get_order( $order_id );
		}
		if ( $order ) {
			$context = $this->get_wc_order_context( $order );
			$this->trigger_workflows( 'wc_order_created', $context );
		}
	}

	public function wc_order_paid( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$context = $this->get_wc_order_context( $order );
			$this->trigger_workflows( 'wc_order_paid', $context );
		}
	}

	public function wc_order_completed( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$context = $this->get_wc_order_context( $order );
			$this->trigger_workflows( 'wc_order_completed', $context );
		}
	}

	public function wc_order_refunded( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$context = $this->get_wc_order_context( $order );
			$this->trigger_workflows( 'wc_order_refunded', $context );
		}
	}

	public function wc_product_created( $product_id, $product ) {
		if ( ! $product ) {
			$product = wc_get_product( $product_id );
		}
		if ( $product ) {
			$context = [
				'product_id'        => $product_id,
				'product_name'      => $product->get_name(),
				'price'             => $product->get_price(),
				'sku'               => $product->get_sku(),
				'description'       => method_exists( $product, 'get_description' ) ? $product->get_description() : '',
				'short_description' => method_exists( $product, 'get_short_description' ) ? $product->get_short_description() : '',
			];
			$this->trigger_workflows( 'wc_product_created', $context );
		}
	}

	public function wc_product_updated( $product_id, $product ) {
		if ( ! $product ) {
			$product = wc_get_product( $product_id );
		}
		if ( $product ) {
			$context = [
				'product_id'        => $product_id,
				'product_name'      => $product->get_name(),
				'price'             => $product->get_price(),
				'sku'               => $product->get_sku(),
				'description'       => method_exists( $product, 'get_description' ) ? $product->get_description() : '',
				'short_description' => method_exists( $product, 'get_short_description' ) ? $product->get_short_description() : '',
			];
			$this->trigger_workflows( 'wc_product_updated', $context );
		}
	}

	/**
	 * WooCommerce Low Stock / Out of Stock trigger.
	 */
	public function wc_low_stock( $product ) {
		static $dispatched = [];

		if ( is_numeric( $product ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( intval( $product ) );
		}
		if ( ! $product || ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return;
		}

		$product_id     = intval( $product->get_id() );
		$stock_quantity = method_exists( $product, 'get_stock_quantity' ) ? intval( $product->get_stock_quantity() ) : 0;
		$dedup_sig      = $product_id . ':' . $stock_quantity;
		if ( isset( $dispatched[ $dedup_sig ] ) ) {
			return;
		}
		$dispatched[ $dedup_sig ] = true;

		$context = [
			'product_id'     => $product_id,
			'product_name'   => method_exists( $product, 'get_name' ) ? (string) $product->get_name() : '',
			'sku'            => method_exists( $product, 'get_sku' ) ? (string) $product->get_sku() : '',
			'stock_quantity' => $stock_quantity,
		];
		$this->trigger_workflows( 'wc_low_stock', $context );
	}

	/**
	 * Helper to convert WC_Order into flat array scope.
	 */
	private function get_wc_order_context( $order ) {
		$customer_total_spent = 0.0;
		$customer_id          = method_exists( $order, 'get_customer_id' ) ? intval( $order->get_customer_id() ) : 0;
		if ( $customer_id > 0 ) {
			if ( function_exists( 'wc_get_customer_total_spent' ) ) {
				// WooCommerce clears wc_money_spent before woocommerce_order_status_completed,
				// so wc_get_customer_total_spent() already includes the just-completed order.
				$customer_total_spent = floatval( wc_get_customer_total_spent( $customer_id ) );
			} elseif ( class_exists( 'WC_Customer' ) ) {
				try {
					$customer             = new WC_Customer( $customer_id );
					$customer_total_spent = floatval( $customer->get_total_spent() );
				} catch ( \Throwable $e ) {
					$customer_total_spent = 0.0;
				}
			}
		}
		// Guest orders (customer_id <= 0) remain 0.0 because WooCommerce does not track
		// verified lifetime spending for guests; never substitute single-order total.

		return [
			'id'                   => $order->get_id(),
			'order_id'             => $order->get_id(),
			'order_number'         => $order->get_order_number(),
			'total'                => $order->get_total(),
			'customer_total_spent' => (string) round( $customer_total_spent, 2 ),
			'billing_name'         => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
			'billing_first_name'   => $order->get_billing_first_name(),
			'billing_last_name'    => $order->get_billing_last_name(),
			'billing_email'        => $order->get_billing_email(),
			'billing_phone'        => method_exists( $order, 'get_billing_phone' ) ? $order->get_billing_phone() : '',
			'currency'             => method_exists( $order, 'get_currency' ) ? (string) $order->get_currency() : '',
			'refund_amount'        => method_exists( $order, 'get_total_refunded' ) ? (string) $order->get_total_refunded() : '0',
			'transaction_id'       => method_exists( $order, 'get_transaction_id' ) ? (string) $order->get_transaction_id() : '',
			'payment_method'       => method_exists( $order, 'get_payment_method' ) ? (string) $order->get_payment_method() : '',
			'status'               => $order->get_status(),
		];
	}
}

// Initialize Triggers adapter instance
new ZapPress_Triggers();
