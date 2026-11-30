<?php
namespace KnitPay\Gateways\MultiGateway;

use KnitPay\Gateways\Gateway as Core_Gateway;
use Pronamic\WordPress\Pay\Plugin;
use Pronamic\WordPress\Pay\Core\PaymentMethod;
use KnitPay\Gateways\PaymentMethods;
use Pronamic\WordPress\Pay\Payments\Payment;
use Pronamic\WordPress\Pay\Payments\PaymentStatus;
use Pronamic\WordPress\Pay\Payments\StatusChecker;
use WP_Post;
use Pronamic\WordPress\Number\Number;
use Pronamic\WordPress\Money\Money;

/**
 * Title: Multi Gateway Gateway
 * Copyright: 2020-2026 Knit Pay
 *
 * @author Knit Pay
 * @version 1.0.0
 * @since 4.0.0
 */
class Gateway extends Core_Gateway {
	/** @var Config */
	private $config;

	/**
	 * Constructs and initializes an Multi gateway
	 *
	 * @param Config $config
	 *            Config.
	 */
	public function __construct( Config $config ) {
		parent::__construct();
		
		$this->config = $config;

		$this->set_method( self::METHOD_HTML_FORM );

		$this->register_payment_methods();
		
		$this->payment_page_title       = 'Payment Method';
		$this->payment_page_description = 'Select the payment method using which you want to make the payment.';
	}
	
	/**
	 * Get supported payment methods
	 */
	private function register_payment_methods() {
		foreach ( PaymentMethods::get_active_payment_methods() as $payment_method ) {
			$this->register_payment_method( new PaymentMethod( $payment_method ) );
		}
	}
	
	/**
	 * Get available payment methods.
	 *
	 * @return array<int, string>
	 * @see Core_Gateway::get_available_payment_methods()
	 */
	public function get_available_payment_methods() {
		$available_payment_methods = [];
		
		if ( empty( $this->config->enabled_payment_gateways ) ) {
			return $available_payment_methods;
		}
		
		foreach ( $this->config->enabled_payment_gateways as $config_id ) {
			if ( $config_id instanceof WP_Post ) {
				$config_id = $config_id->ID;
			}
			
			$gateway = Plugin::get_gateway( $config_id );
			
			if ( ! $gateway ) {
				continue;
			}
			
			if ( ! method_exists( $gateway, 'get_supported_payment_methods' ) ) {
				continue;
			}
			
			try {
				$payment_methods = $gateway->get_transient_available_payment_methods( false );
			} catch ( \Exception $e ) {
				return $available_payment_methods;
			}
			
			if ( null === $payment_methods ) {
				$payment_methods = $gateway->get_supported_payment_methods();
			}
			
			$available_payment_methods = array_merge( $available_payment_methods, $payment_methods );
		}
		$available_payment_methods = array_unique( $available_payment_methods, SORT_STRING );

		return $available_payment_methods;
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
		$this->change_currency( $payment, $this->config->gateway_currency, $this->config->exchange_rate );

		$payment->set_transaction_id( $payment->key . '_' . $payment->get_id() );
		$payment->set_action_url( $payment->get_return_url() );
	}

	/**
	 * Update status of the specified payment.
	 *
	 * @param Payment $payment
	 *            Payment.
	 */
	public function update_status( Payment $payment ) {
		if ( ! isset( $_POST['child-config-id'] ) ) {
			return;
		}

		$child_config_id = absint( $_POST['child-config-id'] );

		if ( PaymentStatus::OPEN !== $payment->get_status() ) {
			return;
		}

		$enabled_config_ids = array_map( 'absint', (array) $this->config->enabled_payment_gateways );

		if ( ! in_array( $child_config_id, $enabled_config_ids, true ) ) {
			return;
		}

		return $this->start_payment( $payment, $child_config_id );
	}
	
	private function start_payment( Payment $payment, $child_config_id ) {
		$gateway = Plugin::get_gateway( $child_config_id );

		if ( ! $gateway ) {
			return;
		}

		$payment->add_note( '"' . get_the_title( $child_config_id ) . '" Payment Gateway Configuration selected from "' . get_the_title( $payment->get_config_id() ) . '".' );

		$payment->set_config_id( $child_config_id );
		
		// Mode.
		$payment->set_mode( $gateway->get_mode() );

		// Start payment at the gateway.
		// @see start_payment of "/wp-pay/core/src/Plugin.php".
		try {
			$gateway->start( $payment );

			$payment->save();
		} catch ( \Exception $exception ) {
			$message = $exception->getMessage();
			
			// Maybe include error code in message.
			$code = $exception->getCode();
			
			if ( $code > 0 ) {
				$message = \sprintf( '%s: %s', $code, $message );
			}
			
			$message = 'Error: ' . $message;

			$payment->add_note( $message );
			
			$payment->set_status( PaymentStatus::FAILURE );
			
			$payment->save();

			echo $message;
			echo '<br><br><a href="' . $payment->get_return_url() . '">Go Back</a>';
			exit;
		}
		
		// Schedule payment status check.
		if ( $gateway->supports( 'payment_status_request' ) ) {
			StatusChecker::schedule_event( $payment );
		}
		
		$gateway->redirect( $payment );
	}

	/**
	 * Redirect via HTML.
	 *
	 * @param Payment $payment The payment to redirect for.
	 * @return void
	 */
	public function redirect_via_html( Payment $payment ) {
		if ( Config::SELECTION_RANDOM_MODE == $this->config->gateway_selection_mode && ! empty( $this->config->enabled_payment_gateways ) ) {
			$config_id = array_rand( array_flip( $this->config->enabled_payment_gateways ), 1 );
			$this->start_payment( $payment, $config_id );
			return;
		}
		
		parent::redirect_via_html( $payment );
	}

	/**
	 * Output form.
	 *
	 * @param Payment $payment Payment.
	 * @return void
	 * @throws \Exception When payment action URL is empty.
	 */
	public function output_form(
		Payment $payment
	) {
		$form_inner = '<hr>';

		foreach ( $this->config->enabled_payment_gateways as $config_id ) {
			$form_inner .= '<label for="' . $config_id . '"><input type="radio" id="' . $config_id . '" name="child-config-id" value="' . $config_id . '" onclick="document.pronamic_ideal_form.submit()"> ' . get_the_title( $config_id ) . '</label>';
		}
		$form_inner .= '<hr>';

		$action_url = $payment->get_action_url();

		if ( empty( $action_url ) ) {
			throw new \Exception( 'Action URL is empty, can not get form HTML.' );
		}

		printf(
			'<form id="pronamic_ideal_form" name="pronamic_ideal_form" method="post" action="%s">%s</form>',
			esc_attr( $action_url ),
			$form_inner
		);
	}
}
