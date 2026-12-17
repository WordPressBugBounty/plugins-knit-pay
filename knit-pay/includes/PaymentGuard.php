<?php
/**
 * Payment Guard.
 *
 * Shared gateway-ownership checks for public return and webhook handlers.
 *
 * Copyright: 2020-2026 Knit Pay
 *
 * @author Knit Pay
 * @version 1.0.0
 * @since 9.6.8.3
 */

namespace KnitPay;

use Pronamic\WordPress\Pay\Payments\Payment;

/**
 * Class PaymentGuard.
 */
class PaymentGuard {
	/**
	 * Get the gateway ID of the configuration the payment belongs to.
	 *
	 * @param Payment $payment Payment.
	 * @return string|null
	 */
	private static function get_payment_gateway_id( Payment $payment ) {
		$config_id = $payment->get_config_id();

		if ( empty( $config_id ) ) {
			return null;
		}

		$gateway_id = \get_post_meta( $config_id, '_pronamic_gateway_id', true );

		return empty( $gateway_id ) ? null : (string) $gateway_id;
	}

	/**
	 * Check whether the payment belongs to one of the allowed gateway configurations.
	 *
	 * Some integrations change their ID at runtime (for example Cashfree uses
	 * `cashfree-pro`, Razorpay uses `razorpay-pro` and Stripe uses
	 * `stripe-connect`), so handlers must allow every valid ID.
	 *
	 * @param Payment $payment     Payment.
	 * @param array   $gateway_ids Allowed gateway IDs.
	 * @return bool
	 */
	public static function is_from_allowed_gateway( Payment $payment, array $gateway_ids ) {
		$payment_gateway_id = self::get_payment_gateway_id( $payment );

		if ( null === $payment_gateway_id ) {
			return false;
		}

		return \in_array( $payment_gateway_id, $gateway_ids, true );
	}
}
