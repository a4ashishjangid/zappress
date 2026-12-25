<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce Product Update Action (wc_update_product).
 *
 * Updates only `description` and `short_description` via WooCommerce CRUD APIs.
 */
class ZapPress_WC_Product_Action {

	const ALLOWED_FIELDS = [ 'description', 'short_description' ];

	/**
	 * Execute the WooCommerce product update action.
	 *
	 * @param array $config  Step configuration (`product_id`, `description`, `short_description`).
	 * @param array $context Workflow runtime context.
	 * @return array
	 */
	public static function execute( $config, $context = [] ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'WooCommerce is not active or wc_get_product() is unavailable.',
			];
		}

		$config = is_array( $config ) ? $config : [];

		$raw_id     = isset( $config['product_id'] ) ? trim( (string) $config['product_id'] ) : '';
		$product_id = ( '' !== $raw_id && ctype_digit( $raw_id ) ) ? intval( $raw_id ) : 0;
		if ( $product_id <= 0 ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Invalid product_id. A positive integer product ID is required.',
			];
		}

		// Reject unsupported fields explicitly instead of silently ignoring them.
		$unsupported = [];
		foreach ( array_keys( $config ) as $key ) {
			if ( 'product_id' === $key ) {
				continue;
			}
			if ( ! in_array( $key, self::ALLOWED_FIELDS, true ) ) {
				$unsupported[] = sanitize_text_field( (string) $key );
			}
		}
		if ( ! empty( $unsupported ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Unsupported product update field(s): ' . implode( ', ', $unsupported ) . '. Only description and short_description are supported.',
			];
		}

		$updates = [];
		foreach ( self::ALLOWED_FIELDS as $field ) {
			if ( array_key_exists( $field, $config ) && null !== $config[ $field ] ) {
				$val = trim( (string) $config[ $field ] );
				if ( '' !== $val ) {
					$updates[ $field ] = wp_kses_post( (string) $config[ $field ] );
				}
			}
		}

		if ( empty( $updates ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'At least one supported field (description or short_description) must be provided.',
			];
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! is_object( $product ) || ( class_exists( 'WC_Product' ) && ! ( $product instanceof WC_Product ) ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'WooCommerce product not found.',
			];
		}

		if ( ! method_exists( $product, 'set_description' ) || ! method_exists( $product, 'set_short_description' ) || ! method_exists( $product, 'save' ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Retrieved product object does not support WooCommerce CRUD updates.',
			];
		}

		if ( array_key_exists( 'description', $updates ) ) {
			$product->set_description( $updates['description'] );
		}
		if ( array_key_exists( 'short_description', $updates ) ) {
			$product->set_short_description( $updates['short_description'] );
		}

		$saved = $product->save();
		if ( is_wp_error( $saved ) ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => $saved->get_error_message(),
			];
		}
		if ( ! $saved || intval( $saved ) <= 0 ) {
			return [
				'success'   => false,
				'retryable' => false,
				'error'     => 'Failed to save WooCommerce product.',
			];
		}

		$resolved_id = method_exists( $product, 'get_id' ) && intval( $product->get_id() ) > 0
			? intval( $product->get_id() )
			: intval( $saved );

		return [
			'success' => true,
			'data'    => [
				'product_id'     => $resolved_id,
				'updated_fields' => array_keys( $updates ),
			],
		];
	}
}
