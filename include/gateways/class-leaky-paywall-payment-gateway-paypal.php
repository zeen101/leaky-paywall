<?php
/**
 * Paypal Standard Payment Gateway Class
 *
 * @package     Leaky Paywall
 * @subpackage  Classes/Roles
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       4.0.0
 */

 /**
  * This class extends the gateway class for PayPal
  *
  * @since 1.0.0
  */
class Leaky_Paywall_Payment_Gateway_PayPal extends Leaky_Paywall_Payment_Gateway {

	/**
	 * The username
	 *
	 * @var string
	 */
	protected $username;

	/**
	 * The password
	 *
	 * @var string
	 */
	protected $password;

	/**
	 * The signature
	 *
	 * @var string
	 */
	protected $signature;

	/**
	 * The lp_transaction post created for this checkout, used to build a unique invoice ID.
	 *
	 * @var int
	 */
	protected $transaction_id = 0;

	/**
	 * Get things going
	 *
	 * @since  4.0.0
	 */
	public function init() {
		$settings = get_leaky_paywall_settings();

		$this->supports[] = 'one-time';
		$this->supports[] = 'recurring';

		$this->test_mode = 'off' === $settings['test_mode'] ? false : true;

	}

	/**
	 * Fields for the registration form
	 *
	 * @param integer $level_id The level id.
	 */
	public function fields( $level_id ) {

		$settings = get_leaky_paywall_settings();
		$level    = get_leaky_paywall_subscription_level( $level_id );

		if ( 0 == $level['price'] ) {
			return;
		}

		$paypal_button_text  = leaky_paywall_get_registration_checkout_button_text( 'paypal' );
		$default_button_text = leaky_paywall_get_registration_checkout_button_text();

		// Card is the default when it is also offered. PayPal renders after the
		// card option, so a checked PayPal radio would win the selection.
		$card_offered = array_key_exists( 'stripe', leaky_paywall_get_enabled_payment_gateways( $level_id ) );

		ob_start(); ?>

		<div class="leaky-paywall-payment-method-container">
			<input id="payment_method_paypal" class="input-radio" name="payment_method" value="paypal_standard" <?php checked( ! $card_offered ); ?> data-order_button_text="<?php echo esc_attr( $paypal_button_text ); ?>" type="radio">
			<label for="payment_method_paypal"><img class="leaky-paywall-payment-method-logo" src="<?php echo esc_url( LEAKY_PAYWALL_URL ); ?>images/PP_logo_h_150x38.png" width="79" height="20" alt="<?php esc_attr_e( 'PayPal', 'leaky-paywall' ); ?>"></label>
		</div>

		<script>
			jQuery(document).ready(function($) {

				var method = $('#leaky-paywall-payment-form').find('input[name="payment_method"]:checked').val();
				var button = $('#leaky-paywall-submit');

				if (method == 'paypal_standard') {
					$('.leaky-paywall-card-details').slideUp();
					button.text('<?php echo esc_js( $paypal_button_text ); ?>');
				}

				$('#leaky-paywall-payment-form input[name="payment_method"]').change(function() {

					var method = $('#leaky-paywall-payment-form').find('input[name="payment_method"]:checked').val();

					if (method == 'paypal_standard') {
						$('.leaky-paywall-card-details').slideUp();
						button.text(<?php echo wp_json_encode( wp_specialchars_decode( $paypal_button_text, ENT_QUOTES ) ); ?>);
					}

				});

				$('#leaky-paywall-payment-form').on('submit', function(e) {

					var method = $('#leaky-paywall-payment-form').find('input[name="payment_method"]:checked').val();

					if (method == 'paypal_standard') {
						// alert('save data and send to paypal');
						// e.preventDefault();
					}

				});


			});
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Load any scripts
	 */
	public function scripts() {

	}

	/**
	 * Process registration
	 *
	 * @since 4.0.0
	 */
	public function process_signup() {

		if ( ! isset( $_POST['leaky_paywall_register_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_key( $_POST['leaky_paywall_register_nonce'] ), 'leaky-paywall-register-nonce' ) ) {
			return;
		}

		$this->transaction_id = (int) $this->save_data_to_transaction();

		// https://developer.paypal.com/docs/classic/paypal-payments-standard/integration-guide/Appx_websitestandard_htmlvariables/ .
		$settings       = get_leaky_paywall_settings();
		$paypal_sandbox = 'off' === $settings['test_mode'] ? '' : 'sandbox';

		$paypal_args = http_build_query( $this->get_paypal_args(), '', '&' );

		if ( $paypal_sandbox ) {
			$url = 'https://www.sandbox.paypal.com/cgi-bin/webscr?test_ipn=1&' . $paypal_args;
		} else {
			$url = 'https://www.paypal.com/cgi-bin/webscr?' . $paypal_args;
		}

		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- sends the reader to PayPal's checkout, a fixed external host.
		exit;

		// send data to paypal.
	}

	/**
	 * Get PayPal args
	 */
	protected function get_paypal_args() {
		// documentation: https://developer.paypal.com/docs/classic/paypal-payments-standard/integration-guide/Appx_websitestandard_htmlvariables/ .
		$settings       = get_leaky_paywall_settings();
		$mode           = 'off' === $settings['test_mode'] ? 'live' : 'test';
		$paypal_sandbox = 'off' === $settings['test_mode'] ? '' : 'sandbox';
		$paypal_account = 'on' === $settings['test_mode'] ? $settings['paypal_sand_email'] : $settings['paypal_live_email'];
		$currency       = leaky_paywall_get_currency();
		$current_user   = wp_get_current_user();

		$level = get_leaky_paywall_subscription_level( $this->level_id );

		// PayPal can refuse a reused invoice ID ("block multiple payments per invoice"),
		// so it must be unique. The transaction ID is unique on this site; the random
		// suffix covers sites that share one PayPal account.
		$invoice = 'LP-' . $this->level_id . '-' . $this->transaction_id . '-' . wp_generate_password( 6, false );

		$args = array(
			'cmd'           => '_xclick',
			'business'      => $paypal_account,
			'no_note'       => 1,
			'currency_code' => $currency,
			'charset'       => 'utf-8',
			'rm'            => 2,
			'upload'        => 1,
			'return'        => esc_url_raw( add_query_arg( 'leaky-paywall-confirm', 'paypal_standard', get_page_link( $settings['page_for_after_subscribe'] ) ) ),
			'cancel_return' => esc_url_raw( add_query_arg( 'leaky-paywall-paypal-standard-cancel-return', '1', get_page_link( $settings['page_for_profile'] ) ) ),
			'page_style'    => 'paypal',
			'image_url'     => esc_url_raw( $settings['paypal_image_url'] ),
			'paymentaction' => 'sale',
			'bn'            => 'LeakyPaywall_AddToCart_WPS_US',
			'invoice'       => $invoice,
			'custom'        => $this->email,
			'notify_url'    => esc_url_raw( add_query_arg( 'listener', 'IPN', get_site_url() . '/' ) ),
			'first_name'    => $this->first_name,
			'last_name'     => $this->last_name,
			'email'         => $this->email,
			'amount'        => $this->amount,
			'quantity'      => 1,
			'item_name'     => preg_replace( '/[^A-Za-z0-9 ]/', '', $this->level_name ),
			'item_number'   => $this->level_id,
			'custom'        => $this->email,
			'no_shipping'   => 1,
		);

		if ( ! empty( $level['recurring'] ) && 'on' === $level['recurring'] ) {
			unset( $args['amount'] );
			$args['src']       = 1;
			$args['a3']        = $this->amount;
			$args['p3']        = $level['interval_count'];
			$args['t3']        = strtoupper( substr( $level['interval'], 0, 1 ) );
			$args['item_name'] = $this->level_name;
			$args['cmd']       = '_xclick-subscriptions';
			$args['bn']        = 'LeakyPaywall_Subscribe_WPS_US';
		}

		leaky_paywall_log( $args, 'paypal standard args' );

		return apply_filters( 'leaky_paywall_paypal_args', $args );
	}

	/**
	 * Process registration and payment confirmation after returning from PayPal
	 *
	 * @since 4.0.0
	 */
	public function process_confirmation() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.
		if ( empty( $_GET['leaky-paywall-confirm'] ) && 'paypal_standard' !== $_GET['leaky-paywall-confirm'] ) {
			return false;
		}

		leaky_paywall_log( $_REQUEST, 'paypal standard confirm data' );

		return; // everything will be handled with webhooks instead of here.

	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended


	/**
	 * Process PayPal IPN. This is also where Paypal Subscribe buttons are processed.
	 *
	 * @since 4.0.0
	 */
	public function process_webhooks() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.

		// A PayPal IPN is a server-to-server POST, so it carries no nonce. It is
		// acted on only when PayPal answers VERIFIED to the post-back below and
		// the payment went to this publisher's PayPal account.
		// phpcs:disable WordPress.Security.NonceVerification.Missing

		if ( ! isset( $_POST['txn_type'] ) ) {
			return;
		}

		leaky_paywall_log( $_POST, 'paypal standard ipn' );

		$site           = '';
		$settings       = get_leaky_paywall_settings();
		$mode           = 'off' === $settings['test_mode'] ? 'live' : 'test';
		$payload['cmd'] = '_notify-validate';

		foreach ( $_POST as $key => $value ) {
			// $payload[ $key ] = sanitize_text_field( wp_unslash( $value ) ); // this is breaking too many integrations
			// $payload[ $key ] = $value;
			$payload[$key] = stripslashes( $value );
		}

		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 'test' == $mode ) {
			$paypal_api_url = 'https://ipnpb.sandbox.paypal.com/cgi-bin/webscr';
		} else {
			$paypal_api_url = 'https://ipnpb.paypal.com/cgi-bin/webscr';
		}

		leaky_paywall_log( $payload, 'paypal standard ipn payload' );

		// PayPal verifies a message only when it is posted back exactly as it
		// arrived: same fields, same order, same encoding, after
		// cmd=_notify-validate. Rebuilding it from $_POST re-encodes it, which
		// is a known cause of INVALID, so the raw body goes first and the
		// rebuilt copy is the second try. Either way only PayPal's VERIFIED
		// counts.
		// https://developer.paypal.com/api/nvp-soap/ipn/IPNImplementation/
		$raw_body     = file_get_contents( 'php://input' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the raw IPN body, which PayPal requires posted back unchanged.
		$ipn_verified = false;

		if ( is_string( $raw_body ) && '' !== $raw_body ) {
			$ipn_verified = $this->paypal_verifies_ipn( $paypal_api_url, 'cmd=_notify-validate&' . $raw_body );
		}

		if ( ! $ipn_verified ) {
			$ipn_verified = $this->paypal_verifies_ipn( $paypal_api_url, $payload );
		}

		if ( ! $ipn_verified ) {
			leaky_paywall_log_error( 'PayPal did not verify this IPN, so it was ignored. txn_type: ' . ( isset( $_REQUEST['txn_type'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['txn_type'] ) ) : '' ), 'paypal standard ipn' );
			return;
		}

		// A genuine IPN can still be for a payment to someone else's account,
		// sent to this site's listener. Only act on payments to this publisher.
		if ( ! $this->ipn_is_for_this_account( $settings, $mode ) ) {
			return;
		}

		if ( $ipn_verified ) {

			if ( ! empty( $_REQUEST['txn_type'] ) ) {

				if ( isset( $_REQUEST['item_number'] ) ) {
					$level_id = sanitize_text_field( wp_unslash( $_REQUEST['item_number'] ) );
				} else if ( isset( $_REQUEST['item_number1'] ) ) {
					$level_id = sanitize_text_field( wp_unslash( $_REQUEST['item_number1'] ) );
				} else {
					$level_id = '';
				}

				if ( isset( $_REQUEST['item_name'] ) ) {
					$desc = sanitize_text_field( wp_unslash( $_REQUEST['item_name'] ) );
				} else if ( isset( $_REQUEST['item_name1'] ) ) {
					$desc = sanitize_text_field( wp_unslash( $_REQUEST['item_name1'] ) );
				} else {
					$desc = '';
				}

				$args = apply_filters(
					'leaky_paywall_paypal_verified_ipn_args',
					array(
						'level_id'        => $level_id, // should be universal for all PayPal IPNs we're capturing.
						'description'     => $desc, // should be universal for all PayPal IPNs we're capturing.
						'payment_gateway' => 'paypal_standard',
					)
				);

				$level = get_leaky_paywall_subscription_level( $args['level_id'] );

				leaky_paywall_log( $level, 'paypal standard ipn body verified level' );

				// if the level isn't found in Leaky Paywall, we don't want to do edit anything on the user.
				if ( ! $level ) {
					return;
				}

				$args['interval']       = $level['interval'];
				$args['interval_count'] = $level['interval_count'];
				$args['site']           = isset( $level['site'] ) ? $level['site'] : '';

				if ( is_multisite_premium() && ! empty( $level['site'] ) && ! is_main_site( $level['site'] ) ) {
					$site = '_' . $level['site'];
				} else {
					$site = '';
				}

				do_action( 'leaky_paywall_before_process_paypal_webhooks', $args );

				leaky_paywall_log( $args, 'paypal standard ipn before process webhooks' );

				switch ( sanitize_text_field( wp_unslash( $_REQUEST['txn_type'] ) ) ) {

					case 'web_accept':
						if ( isset( $_REQUEST['mc_gross'] ) ) { // subscr_payment.
							$args['price'] = sanitize_text_field( wp_unslash( $_REQUEST['mc_gross'] ) );
						} elseif ( isset( $_REQUEST['payment_gross'] ) ) { // subscr_payment.
							$args['price'] = sanitize_text_field( wp_unslash( $_REQUEST['payment_gross'] ) );
						}

						if ( isset( $_REQUEST['txn_id'] ) ) { // subscr_payment.
							$args['subscr_id'] = sanitize_text_field( wp_unslash( $_REQUEST['txn_id'] ) );
						}

						$args['plan'] = '';

						if ( isset( $_REQUEST['payment_status'] ) && 'completed' === strtolower( sanitize_text_field( wp_unslash( $_REQUEST['payment_status'] ) ) ) ) {
							$args['payment_status'] = 'active';
						} else {
							$args['payment_status'] = 'deactivated';
						}
						break;

					case 'cart':
						if ( isset( $_REQUEST['mc_gross1'] ) ) { // subscr_payment.
							$args['price'] = sanitize_text_field( wp_unslash( $_REQUEST['mc_gross1'] ) );
						} elseif ( isset( $_REQUEST['payment_gross'] ) ) { // subscr_payment.
							$args['price'] = sanitize_text_field( wp_unslash( $_REQUEST['payment_gross'] ) );
						}

						if ( isset( $_REQUEST['txn_id'] ) ) { // subscr_payment.
							$args['subscr_id'] = sanitize_text_field( wp_unslash( $_REQUEST['txn_id'] ) );
						}

						$args['plan'] = '';

						if ( isset( $_REQUEST['payment_status'] ) && 'completed' === strtolower( sanitize_text_field( wp_unslash( $_REQUEST['payment_status'] ) ) ) ) {
							$args['payment_status'] = 'active';
						} else {
							$args['payment_status'] = 'deactivated';
						}
						break;

					case 'subscr_signup':
						if ( isset( $_REQUEST['mc_amount3'] ) ) { // subscr_payment.
							$args['price'] = sanitize_text_field( wp_unslash( $_REQUEST['mc_amount3'] ) );
						} elseif ( isset( $_REQUEST['amount3'] ) ) { // subscr_payment.
							$args['price'] = sanitize_text_field( wp_unslash( $_REQUEST['amount3'] ) );
						}

						if ( isset( $_REQUEST['subscr_id'] ) ) { // subscr_payment.
							$args['subscr_id'] = sanitize_text_field( wp_unslash( $_REQUEST['subscr_id'] ) );
						}

						if ( isset( $_REQUEST['period3'] ) ) {
							$args['plan'] = sanitize_text_field( wp_unslash( $_REQUEST['period3'] ) );
							if ( isset( $_REQUEST['subscr_date'] ) ) {
								$new_expiration = date_i18n( 'Y-m-d 23:59:59', strtotime( '+' . str_replace( array( 'D', 'W', 'M', 'Y' ), array( 'Days', 'Weeks', 'Months', 'Years' ), $args['plan'] ), strtotime( sanitize_text_field( wp_unslash( $_REQUEST['subscr_date'] ) ) ) ) );
							} else {
								$new_expiration = '';
							}

							$args['expires'] = $new_expiration;
						}

						$args['payment_status'] = 'active'; // It's a signup, of course it's active!

						// create new subscriber here.
						break;

					case 'subscr_payment':
						if ( isset( $_REQUEST['mc_gross'] ) ) { // subscr_payment.
							$args['price'] = sanitize_text_field( wp_unslash( $_REQUEST['mc_gross'] ) );
						} elseif ( isset( $_REQUEST['payment_gross'] ) ) { // subscr_payment.
							$args['price'] = sanitize_text_field( wp_unslash( $_REQUEST['payment_gross'] ) );
						}

						if ( ! empty( $_REQUEST['subscr_id'] ) ) { // subscr_payment.
							$args['subscr_id'] = sanitize_text_field( wp_unslash( $_REQUEST['subscr_id'] ) );
						}

						if ( isset( $_REQUEST['payment_status'] ) && 'completed' === strtolower( sanitize_text_field( wp_unslash( $_REQUEST['payment_status'] ) ) ) ) {
							$args['payment_status'] = 'active';
						} else {
							$args['payment_status'] = 'deactivated';
						}

						$user = get_leaky_paywall_subscriber_by_subscriber_id( $args['subscr_id'], $mode );

						if ( is_multisite_premium() ) {
							$site_id = get_leaky_paywall_subscribers_site_id_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['subscr_id'] ) ) );
							if ( $site_id ) {
								$site = '_' . $site_id;
							}
						}

						if (
							! empty( $user ) && 0 !== $user->ID
							&& ( $plan = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_plan' . $site, true ) )
							&& isset( $_REQUEST['payment_status'] ) && 'completed' === strtolower( sanitize_text_field( wp_unslash( $_REQUEST['payment_status'] ) ) )
						) {
							$args['plan'] = $plan;
							if ( isset( $_REQUEST['payment_date'] ) ) {
								$new_expiration = date_i18n( 'Y-m-d 23:59:59', strtotime( '+' . str_replace( array( 'D', 'W', 'M', 'Y' ), array( 'Days', 'Weeks', 'Months', 'Years' ), $plan ), strtotime( sanitize_text_field( wp_unslash( $_REQUEST['payment_date'] ) ) ) ) );
							} else {
								$new_expiration = '';
							}
							$args['expires'] = $new_expiration;
						} else {
							$args['plan'] = $level['interval_count'] . ' ' . strtoupper( substr( $level['interval'], 0, 1 ) );
							if ( isset( $_REQUEST['payment_date'] ) ) {
								$new_expiration = date_i18n( 'Y-m-d 23:59:59', strtotime( '+' . str_replace( array( 'D', 'W', 'M', 'Y' ), array( 'Days', 'Weeks', 'Months', 'Years' ), $args['plan'] ), strtotime( sanitize_text_field( wp_unslash( $_REQUEST['payment_date'] ) ) ) ) );
							} else {
								$new_expiration = '';
							}

							$args['expires'] = $new_expiration;
						}
						break;

					case 'subscr_cancel':
						if ( isset( $_REQUEST['subscr_id'] ) ) { // subscr_payment.
							$user = get_leaky_paywall_subscriber_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['subscr_id'] ) ), $mode );
							if ( is_multisite_premium() ) {
								$site_id = get_leaky_paywall_subscribers_site_id_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['subscr_id'] ) ) );
								if ( $site_id ) {
									$site = '_' . $site_id;
								}
							}
							if ( ! empty( $user ) && 0 !== $user->ID ) {
								$expires = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, true );

								if ( ! empty( $expires ) && '0000-00-00 00:00:00' !== $expires && strtotime( $expires ) > time() ) {
									leaky_paywall_set_subscriber_status( $user->ID, 'pending_cancel', 'paypal_webhook' );
								} else {
									leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'paypal_webhook' );
								}

								do_action( 'leaky_paywall_cancelled_subscriber', $user, 'paypal' );
							}
						}
						return true; // We don't need to process anymore.

					case 'subscr_failed':
						if (isset($_REQUEST['subscr_id'])) { // subscr_payment.
							$user = get_leaky_paywall_subscriber_by_subscriber_id(sanitize_text_field(wp_unslash($_REQUEST['subscr_id'])), $mode);
							if (is_multisite_premium()) {
								$site_id = get_leaky_paywall_subscribers_site_id_by_subscriber_id(sanitize_text_field(wp_unslash($_REQUEST['subscr_id'])));
								if ($site_id) {
									$site = '_' . $site_id;
								}
							}
							if (!empty($user) && 0 !== $user->ID) {
								leaky_paywall_set_subscriber_status( $user->ID, 'deactivated', 'paypal_webhook' );
							}
						}
						return true; // We don't need to process anymore.

					case 'subscr_eot':
						if ( isset( $_REQUEST['subscr_id'] ) ) { // subscr_payment.
							$user = get_leaky_paywall_subscriber_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['subscr_id'] ) ), $mode );
							if ( is_multisite_premium() ) {
								$site_id = get_leaky_paywall_subscribers_site_id_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['subscr_id'] ) ) );
								if ( $site_id ) {
									$site = '_' . $site_id;
								}
							}
							if ( ! empty( $user ) && 0 !== $user->ID ) {
								leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'paypal_webhook' );
							}
						}
						return true; // We don't need to process anymore.

					case 'recurring_payment_suspended_due_to_max_failed_payment':
						if ( isset( $_REQUEST['recurring_payment_id'] ) ) { // subscr_payment.
							$user = get_leaky_paywall_subscriber_by_subscriber_id( $args['recurring_payment_id'], $mode );
							if ( is_multisite_premium() ) {
								$site_id = get_leaky_paywall_subscribers_site_id_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['recurring_payment_id'] ) ) );
								if ( $site_id ) {
									$site = '_' . $site_id;
								}
							}
							if ( ! empty( $user ) && 0 !== $user->ID ) {
								leaky_paywall_set_subscriber_status( $user->ID, 'deactivated', 'paypal_webhook' );
								do_action( 'leaky_paywall_failed_payment', $user );
							}
						}
						return true; // We don't need to process anymore.

					case 'recurring_payment_suspended':
						if ( isset( $_REQUEST['subscr_id'] ) ) { // subscr_payment.
							$user = get_leaky_paywall_subscriber_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['subscr_id'] ) ), $mode );
							if ( is_multisite_premium() ) {
								$site_id = get_leaky_paywall_subscribers_site_id_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['subscr_id'] ) ) );
								if ( $site_id ) {
									$site = '_' . $site_id;
								}
							}
							if ( ! empty( $user ) && 0 !== $user->ID ) {
								leaky_paywall_set_subscriber_status( $user->ID, 'suspended', 'paypal_webhook' );
							}
						} elseif ( isset( $_REQUEST['recurring_payment_id'] ) ) { // subscr_payment.
							$user = get_leaky_paywall_subscriber_by_subscriber_id( $args['recurring_payment_id'], $mode );
							if ( is_multisite_premium() ) {
								$site_id = get_leaky_paywall_subscribers_site_id_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['recurring_payment_id'] ) ) );
								if ( $site_id ) {
									$site = '_' . $site_id;
								}
							}
							if ( ! empty( $user ) && 0 !== $user->ID ) {
								leaky_paywall_set_subscriber_status( $user->ID, 'suspended', 'paypal_webhook' );
							}
						}
						return true; // We don't need to process anymore.
				}

				if ( ! empty( $_REQUEST['custom'] ) && is_email( wp_unslash( $_REQUEST['custom'] ) ) ) {
					$user  = get_user_by( 'email', sanitize_email( wp_unslash( $_REQUEST['custom'] ) ) );
					$email = sanitize_email( wp_unslash( $_REQUEST['custom'] ) );
					if ( empty( $user ) ) {
						$user = get_leaky_paywall_subscriber_by_subscriber_email( sanitize_email( wp_unslash( $_REQUEST['custom'] ) ), $mode );
						if ( is_multisite_premium() ) {
							$site_id = get_leaky_paywall_subscribers_site_id_by_subscriber_email( sanitize_email( wp_unslash( $_REQUEST['custom'] ) ) );
							if ( $site_id ) {
								$args['site'] = $site_id;
							}
						}
					}
				} elseif ( ! empty( $_REQUEST['payer_email'] ) && is_email( wp_unslash( $_REQUEST['payer_email'] ) ) ) {
					$user  = get_user_by( 'email', sanitize_email( wp_unslash( $_REQUEST['payer_email'] ) ) );
					$email = sanitize_email( wp_unslash( $_REQUEST['payer_email'] ) );
					if ( empty( $user ) ) {
						$user = get_leaky_paywall_subscriber_by_subscriber_email( sanitize_email( wp_unslash( $_REQUEST['payer_email'] ) ), $mode );
						if ( is_multisite_premium() ) {
							$site_id = get_leaky_paywall_subscribers_site_id_by_subscriber_email( sanitize_email( wp_unslash( $_REQUEST['payer_email'] ) ) );
							if ( $site_id ) {
								$args['site'] = $site_id;
							}
						}
					}
				}

				if ( empty( $user ) && ! empty( $_REQUEST['txn_id'] ) ) {
					$user = get_leaky_paywall_subscriber_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['txn_id'] ) ), $mode );
					if ( is_multisite_premium() ) {
						$site_id = get_leaky_paywall_subscribers_site_id_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['txn_id'] ) ) );
						if ( $site ) {
							$args['site'] = $site_id;
						}
					}
				}

				if ( empty( $user ) && ! empty( $_REQUEST['subscr_id'] ) ) {
					$user = get_leaky_paywall_subscriber_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['subscr_id'] ) ), $mode );
					if ( is_multisite_premium() ) {
						$site_id = get_leaky_paywall_subscribers_site_id_by_subscriber_id( sanitize_text_field( wp_unslash( $_REQUEST['subscr_id'] ) ) );
						if ( $site_id ) {
							$args['site'] = $site_id;
						}
					}
				}

				// get data submitted in registration form.
				$transaction_id = leaky_paywall_get_transaction_id_from_email( sanitize_email( wp_unslash( $_REQUEST['custom'] ) ) );

				if ( $transaction_id ) {
					// Only a hash of the password chosen at checkout is kept. A
					// transaction saved before 5.3.3 may still hold it in plain text.
					$args['password_hash'] = get_post_meta( $transaction_id, '_password_hash', true );
					$legacy_password       = get_post_meta( $transaction_id, '_password', true );

					if ( ! $args['password_hash'] && $legacy_password ) {
						$args['password_hash'] = wp_hash_password( $legacy_password );
					}

					delete_post_meta( $transaction_id, '_password_hash' );
					delete_post_meta( $transaction_id, '_password' );
					$args['first_name']     = get_post_meta( $transaction_id, '_first_name', true );
					$args['last_name']      = get_post_meta( $transaction_id, '_last_name', true );
					$args['login']          = get_post_meta( $transaction_id, '_login', true );
					$args['transaction_id'] = $transaction_id;

					if ( 'cart' == $_REQUEST['txn_type'] || 'web_accept' == $_REQUEST['txn_type'] || 'subscr_signup' == $_REQUEST['txn_type'] ) {
						update_post_meta( $transaction_id, '_paypal_request', json_encode( $_REQUEST ) );
						update_post_meta( $transaction_id, '_transaction_status', 'complete' );
						leaky_paywall_set_payment_transaction_id( $transaction_id, sanitize_text_field( wp_unslash( $_REQUEST['txn_id'] ) ) );
					}
				} else {
					// create a transaction after clicking the paypal button on the subscribe card.
					// one time payment uses txn_type web_accept.
					// recurring subscription uses txn_type subscr_signup.
					if ( 'cart' == $_REQUEST['txn_type'] || 'web_accept' == $_REQUEST['txn_type'] || 'subscr_signup' == $_REQUEST['txn_type'] ) {
						$transaction_id = $this->save_data_to_transaction( $email );
						leaky_paywall_set_payment_transaction_id( $transaction_id, sanitize_text_field( wp_unslash( $_REQUEST['txn_id'] ) ) );
					}
				}

				$args['transaction_id'] = $transaction_id;
				$user_exists            = get_user_by( 'email', sanitize_email( wp_unslash( $_REQUEST['custom'] ) ) );

				if ( ! empty( $user_exists ) ) {
					// WordPress user exists.
					$args['subscriber_email'] = is_email( sanitize_email( wp_unslash( $_REQUEST['custom'] ) ) ) ? sanitize_email( wp_unslash( $_REQUEST['custom'] ) ) : $user->user_email;

					leaky_paywall_log( $args, 'before paypal standard update existing user' );

					$user_id = leaky_paywall_update_subscriber( null, $args['subscriber_email'], $args['subscr_id'], $args );
				} else {
					// Need to create a new user.
					$args['subscriber_email'] = is_email( sanitize_email( wp_unslash( $_REQUEST['custom'] ) ) ) ? sanitize_email( wp_unslash( $_REQUEST['custom'] ) ) : sanitize_text_field( wp_unslash( $_REQUEST['payer_email'] ) );

					leaky_paywall_log( $args, 'before paypal standard create new user: args' );

					$user_id = leaky_paywall_new_subscriber( null, $args['subscriber_email'], $args['subscr_id'], $args );

					// Only a hash of the password was kept, so the welcome email
					// can't repeat it.
					if ( empty( $args['password'] ) ) {
						$args['password'] = leaky_paywall_password_chosen_label();
					}

					// send new user the welcome email.
					leaky_paywall_email_subscription_status( $user_id, 'new', $args );
				}

				leaky_paywall_cleanup_incomplete_user( $args['subscriber_email'] );

				leaky_paywall_log( $args, 'after paypal standard ipn' );

				do_action( 'leaky_paywall_after_process_paypal_webhooks', $_REQUEST, $args, $user_id );
			}
		} else {
			leaky_paywall_log_error(
				isset( $_REQUEST['txn_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['txn_id'] ) ) : 'no txn_id',
				'Invalid IPN sent from PayPal'
			);
			leaky_paywall_log( $payload, 'Invalid IPN sent from PayPal - payload' );
		}

		return true;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	/**
	 * Post an IPN back to PayPal and report whether PayPal says VERIFIED.
	 *
	 * @param string       $url  PayPal's IPN verification endpoint.
	 * @param string|array $body The message, prefixed with cmd=_notify-validate.
	 * @return bool
	 */
	private function paypal_verifies_ipn( $url, $body ) {

		$args = array(
			'body'        => $body,
			'httpversion' => '1.1',
			'timeout'     => 30,
			'user-agent'  => 'Leaky Paywall IPN verification',
		);

		if ( is_string( $body ) ) {
			$args['headers'] = array( 'Content-Type' => 'application/x-www-form-urlencoded' );
		}

		$response = wp_remote_post( $url, $args );

		if ( is_wp_error( $response ) ) {
			leaky_paywall_log_error( $response->get_error_message(), 'paypal standard ipn - verification request failed' );
			return false;
		}

		$reply = trim( wp_remote_retrieve_body( $response ) );

		leaky_paywall_log( $reply, 'paypal standard ipn body' );

		return 'VERIFIED' === $reply;
	}

	/**
	 * Was this IPN's payment made to this publisher's PayPal account?
	 *
	 * The account in Leaky Paywall's settings is what checkout sends PayPal as
	 * `business`, an email address or a merchant ID, so it is matched against
	 * the IPN's receiver_email, business and receiver_id.
	 *
	 * @param array  $settings LP settings.
	 * @param string $mode     'live' or 'test'.
	 * @return bool
	 */
	private function ipn_is_for_this_account( $settings, $mode ) {
		// phpcs:disable WordPress.Security.NonceVerification -- reads a PayPal-verified IPN; see process_webhooks().
		$configured = 'test' === $mode ? $settings['paypal_sand_email'] : $settings['paypal_live_email'];

		/**
		 * Filters the PayPal accounts (emails or merchant IDs) whose IPNs are
		 * accepted. Add an old address here if subscriptions were set up before
		 * the account in the settings was changed.
		 *
		 * @since 5.3.3
		 *
		 * @param array  $accounts Accepted accounts.
		 * @param string $mode     'live' or 'test'.
		 */
		$accounts = (array) apply_filters( 'leaky_paywall_paypal_ipn_accounts', array_filter( array( $configured ) ), $mode );
		$accounts = array_filter( array_map( 'strtolower', array_map( 'trim', $accounts ) ) );

		$received = array();

		foreach ( array( 'receiver_email', 'business', 'receiver_id' ) as $field ) {
			if ( ! empty( $_REQUEST[ $field ] ) ) {
				$received[] = strtolower( trim( sanitize_text_field( wp_unslash( $_REQUEST[ $field ] ) ) ) );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification

		if ( $accounts && array_intersect( $accounts, $received ) ) {
			return true;
		}

		leaky_paywall_log_error( 'Verified PayPal IPN ignored: it is for ' . implode( ' / ', $received ) . ', not the PayPal account in Leaky Paywall settings (' . implode( ', ', $accounts ) . ').', 'paypal standard ipn' );

		return false;
	}

	/**
	 * Save paypal data to a transaction
	 *
	 * @param string $email The email address
	 */
	public function save_data_to_transaction( $email = '' ) {
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.

		if ( $email ) {
			$transaction_email = $email;
		} else {
			$transaction_email = $this->email;
		}

		$transaction = array(
			'post_title'   => 'Transaction for ' . $transaction_email,
			'post_content' => '',
			'post_status'  => 'publish',
			'post_author'  => 1,
			'post_type'    => 'lp_transaction',
		);

		// Insert the post into the database.
		$transaction_id = wp_insert_post( $transaction );

		// Called from process_signup(), after leaky_paywall_process_registration()
		// has verified the registration nonce.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['password'] ) ) {
			$transaction_password = sanitize_text_field( wp_unslash( $_POST['password'] ) );
		} else {
			$transaction_password = '';
		}

		if ( isset( $_POST['username'] ) ) {
			$username = sanitize_text_field( wp_unslash( $_POST['username'] ) );
		} else {
			$username = '';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( isset( $this->first_name ) ) {
			$first_name = $this->first_name;
		} elseif ( isset( $_REQUEST['first_name'] ) ) {
			$first_name = sanitize_text_field( wp_unslash( $_REQUEST['first_name'] ) );
		} else {
			$first_name = '';
		}

		if ( isset( $this->last_name ) ) {
			$last_name = $this->last_name;
		} elseif ( isset( $_REQUEST['last_name'] ) ) {
			$last_name = sanitize_text_field( wp_unslash( $_REQUEST['last_name'] ) );
		} else {
			$last_name = '';
		}

		if ( isset( $_REQUEST['item_number'] ) ) {
			$level_id = sanitize_text_field( wp_unslash( $_REQUEST['item_number'] ) );
		} else {
			$level_id = $this->level_id;
		}

		if ( isset( $this->currency ) ) {
			$currency = $this->currency;
		} else {
			if ( isset( $_REQUEST['mc_currency'] ) ) {
				$currency = sanitize_text_field( wp_unslash( $_REQUEST['mc_currency'] ) );
			}
		}

		if ( isset( $_REQUEST['mc_amount3'] ) ) { // subscr_payment.
			$price = sanitize_text_field( wp_unslash( $_REQUEST['mc_amount3'] ) );
		} elseif ( isset( $_REQUEST['amount3'] ) ) { // subscr_payment.
			$price = sanitize_text_field( wp_unslash( $_REQUEST['amount3'] ) );
		} elseif ( isset( $_REQUEST['mc_gross'] ) ) { // subscr_payment.
			$price = sanitize_text_field( wp_unslash( $_REQUEST['mc_gross'] ) );
		} elseif ( isset( $this->amount ) ) {
			$price = $this->amount;
		} else {
			$price = '';
		}

		update_post_meta( $transaction_id, '_email', $transaction_email );
		// Only a hash, used to create the account when PayPal's IPN arrives.
		if ( '' !== $transaction_password ) {
			update_post_meta( $transaction_id, '_password_hash', wp_hash_password( $transaction_password ) );
		}
		update_post_meta( $transaction_id, '_first_name', $first_name );
		update_post_meta( $transaction_id, '_last_name', $last_name );
		update_post_meta( $transaction_id, '_login', $username );
		update_post_meta( $transaction_id, '_level_id', $level_id );
		update_post_meta( $transaction_id, '_gateway', 'paypal' );
		update_post_meta( $transaction_id, '_price', $price );
		update_post_meta( $transaction_id, '_currency', $currency );
		update_post_meta( $transaction_id, '_transaction_status', 'incomplete' );

		if ( isset( $_REQUEST['txn_type'] ) ) {
			update_post_meta( $transaction_id, '_paypal_request', array_map( 'sanitize_text_field', wp_unslash( $_REQUEST ) ) );
			update_post_meta( $transaction_id, '_transaction_status', 'complete' );
		}

		do_action( 'leaky_paywall_save_data_to_paypal_transaction', $transaction_id );

		return $transaction_id;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}
