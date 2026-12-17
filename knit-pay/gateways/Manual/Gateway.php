<?php
namespace KnitPay\Gateways\Manual;

use KnitPay\Gateways\Gateway as Core_Gateway;
use Pronamic\WordPress\Pay\Payments\Payment;
use Pronamic\WordPress\Pay\Payments\PaymentStatus;


/**
 * Title: Manual Gateway
 * Copyright: 2020-2026 Knit Pay
 *
 * @author Knit Pay
 * @version 1.0.0
 * @since 4.5.0
 */
class Gateway extends Core_Gateway {
	/** @var Config */
	private $config;

	/**
	 * Constructs and initializes an Manual Gateway
	 *
	 * @param Config $config
	 *            Config.
	 */
	public function __construct( Config $config ) {
		parent::__construct();
		
		$this->config = $config;

		$this->set_method( self::METHOD_HTML_FORM );

		$this->payment_page_title       = $config->payment_page_title;
		$this->payment_page_description = $config->payment_page_description;
	}

	/**
	 * Start.
	 *
	 * @see Core_Gateway::start()
	 *
	 * @param Payment $payment
	 *            Payment.
	 */
	public function start( Payment $payment ) {
		$payment->set_transaction_id( $payment->get_id() );

		$payment->set_action_url( $payment->get_pay_redirect_url() );
	}

	/**
	 * Output form.
	 *
	 * @param Payment $payment Payment.
	 * @return void
	 * @throws \Exception When payment action URL is empty.
	 */
	public function output_form( Payment $payment ) {
		$account_detail_page = get_post( $this->config->account_details_page );

		$form_inner = '<hr>';

		$form_inner .= $account_detail_page->post_content;

		$form_inner .= '<hr>';

		$form_inner .= '<strong>Transaction Details</strong><br><br>';
		$form_inner .= '<table style="margin: auto;"';
		$form_inner .= '<tr><td><b>Payment Description:</b></td><td>' . esc_html( (string) $payment->get_description() ) . '</td></tr>';
		$form_inner .= '<tr><td><b>Transaction Reference:</b></td><td>' . esc_html( (string) $payment->get_transaction_id() ) . '</td></tr>';
		$form_inner .= '<tr><td><b>Amount:</b></td><td>' . esc_html( $payment->get_total_amount()->number_format( null, '.', '' ) ) . ' ' . esc_html( $payment->get_total_amount()->get_currency()->get_alphabetic_code() ) . '</td></tr>';
		$form_inner .= '</table><br><hr>';

		$form_inner .= sprintf(
			'<input class="pronamic-pay-btn" type="submit" name="pay" value="%s" />',
			esc_attr( __( 'Paid', 'knit-pay-lang' ) )
		);
		$form_inner .= '&nbsp;&nbsp;';
		$form_inner .= sprintf(
			'<input class="pronamic-pay-btn" type="submit" name="pay" value="%s" />',
			esc_attr( __( 'Cancel', 'knit-pay-lang' ) )
		);

		printf(
			'<form id="pronamic_ideal_form" name="pronamic_ideal_form" method="post" action="%s">%s</form>',
			esc_attr( $payment->get_return_url() ),
			$form_inner
		);
	}

	/**
	 * Check whether the payment page must not be shown for this payment.
	 *
	 * This gateway has no provider API to re-check or retry a payment. Only an
	 * OPEN payment can be confirmed or cancelled by the customer.
	 *
	 * @param Payment $payment Payment.
	 * @return bool
	 */
	protected function should_redirect_away_from_payment_page( $payment ) {
		return PaymentStatus::OPEN !== $payment->get_status();
	}

	/**
	 * Update status of the specified payment.
	 *
	 * @param Payment $payment
	 *            Payment.
	 */
	public function update_status( Payment $payment ) {
		if ( PaymentStatus::OPEN !== $payment->get_status() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Per-payment return key, not a form nonce.
		$key = isset( $_GET['key'] ) ? \sanitize_text_field( \wp_unslash( $_GET['key'] ) ) : '';

		if ( '' === $key || ! \hash_equals( (string) $payment->get_key(), $key ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the per-payment return key above.
		$pay_action = isset( $_POST['pay'] ) ? \sanitize_text_field( \wp_unslash( $_POST['pay'] ) ) : '';

		// A bare return or page refresh must not change the payment.
		if ( '' === $pay_action ) {
			return;
		}

		$new_status = [
			\__( 'Paid', 'knit-pay-lang' )   => PaymentStatus::ON_HOLD,
			\__( 'Cancel', 'knit-pay-lang' ) => PaymentStatus::CANCELLED,
		][ $pay_action ] ?? PaymentStatus::FAILURE;

		$payment->set_status( $new_status );
	}
}
