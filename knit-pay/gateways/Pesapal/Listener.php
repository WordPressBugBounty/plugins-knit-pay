<?php

namespace KnitPay\Gateways\Pesapal;

use KnitPay\PaymentGuard;
use Pronamic\WordPress\Pay\Plugin;

/**
 * Title: Pesapal Webhook Listener
 * Copyright: 2020-2025 Knit Pay
 *
 * @author  Knit Pay
 * @version 9.2.0.0
 * @since   9.2.0.0
 */
class Listener {
	/**
	 * Integration instance
	 * 
	 * @var Integration
	 */
	private $integration;

	/**
	 * Constructor
	 * 
	 * @param Integration $integration Integration instance
	 */
	public function __construct( Integration $integration ) {
		$this->integration = $integration;
	}

	/**
	 * Listen for webhook requests from Pesapal
	 * 
	 * Pesapal sends IPN notifications via GET request with orderTrackingId and orderMerchantReference
	 */
	public function listen() {
		// Pesapal sends webhooks via GET request
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External payment gateway webhook via GET; no WordPress nonce available.
		if ( ! isset( $_REQUEST['OrderTrackingId'] ) ) {
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External payment gateway webhook via GET; no WordPress nonce available.
		$order_tracking_id = \sanitize_text_field( \wp_unslash( $_REQUEST['OrderTrackingId'] ) );

		if ( empty( $order_tracking_id ) ) {
			exit;
		}

		// Get Payment from Order Tracking ID.
		$payment = get_pronamic_payment_by_transaction_id( $order_tracking_id );

		if ( null === $payment ) {
			exit;
		}

		// This listener must only update Pesapal payments.
		if ( ! PaymentGuard::is_from_allowed_gateway( $payment, [ Integration::GATEWAY_ID ] ) ) {
			exit;
		}

		// Add note.
		$note = sprintf(
		/* translators: %s: Cashfree */
			__( 'Webhook requested by %s.', 'knit-pay-lang' ),
			__( 'Pesapal', 'knit-pay-lang' )
		);

		$payment->add_note( $note );

		// Log webhook request.
		do_action( 'pronamic_pay_webhook_log_payment', $payment );

		// Update payment.
		Plugin::update_payment( $payment, false );
		exit;
	}
}
