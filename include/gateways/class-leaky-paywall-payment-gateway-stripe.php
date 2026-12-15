<?php

/**
 * Stripe Payment Gateway Class
 *
 * @package     Leaky Paywall
 * @subpackage  Classes/Roles
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       4.0.0
 */

/**
 * This class extends the gateway class for Stripe
 *
 * @since 1.0.0
 */
class Leaky_Paywall_Payment_Gateway_Stripe extends Leaky_Paywall_Payment_Gateway
{

	/**
	 * The secret key
	 *
	 * @var string
	 */
	private $secret_key;

	/**
	 * The publishable key
	 *
	 * @var string
	 */
	protected $publishable_key;

	/**
	 * Get things going
	 *
	 * @since  4.0.0
	 */
	public function init()
	{
		$settings = get_leaky_paywall_settings();

		$this->supports[] = 'one-time';
		$this->supports[] = 'recurring';
		// $this->supports[]	= 'fees';

		$this->test_mode = 'off' === $settings['test_mode'] ? false : true;

		if ($this->test_mode) {

			$this->secret_key      = isset($settings['test_secret_key']) ? trim($settings['test_secret_key']) : '';
			$this->publishable_key = isset($settings['test_publishable_key']) ? trim($settings['test_publishable_key']) : '';
		} else {

			$this->secret_key      = isset($settings['live_secret_key']) ? trim($settings['live_secret_key']) : '';
			$this->publishable_key = isset($settings['live_publishable_key']) ? trim($settings['live_publishable_key']) : '';
		}

		if (!class_exists('Stripe') && !class_exists('Stripe\Stripe')) {
			require_once LEAKY_PAYWALL_PATH . 'include/stripe/init.php';
		}
	}

	/**
	 * Process registration
	 *
	 * @since 4.0.0
	 */
	public function process_signup()
	{

		if (
			!isset($_POST['leaky_paywall_register_nonce'])
			|| !wp_verify_nonce(sanitize_key(wp_unslash($_POST['leaky_paywall_register_nonce'])), 'leaky-paywall-register-nonce')
		) {
			leaky_paywall_log_error('nonce error for ' . $this->email . ' with nonce ' . sanitize_key(wp_unslash($_POST['leaky_paywall_register_nonce'])) . ' and verified ' . wp_verify_nonce(sanitize_key(wp_unslash($_POST['leaky_paywall_register_nonce'])), 'leaky-paywall-register-nonce'), 'stripe signup - error 1');
			leaky_paywall_errors()->add('nonce_error', __('An error occurred, please try again.', 'leaky-paywall'), 'register');
			return;

			// wp_die(
			// 	esc_html__('An error occurred, please contact the site administrator: ', 'leaky-paywall') . esc_html(get_bloginfo('admin_email')),
			// 	esc_html__('Error', 'leaky-paywall'),
			// 	array('response' => '401')
			// );
		}

		$level = get_leaky_paywall_subscription_level($this->level_id);

		$incomplete_user = get_posts(
			array(
				'post_type'      => 'lp_incomplete_user',
				'posts_per_page' => 1,
				'meta_key'       => '_email',
				'meta_value'     => $this->email,
			)
		);

		if (empty($incomplete_user)) {

			// The Stripe webhook may have finished this signup while the form was
			// still on its way, which removes the incomplete user. The reader has
			// paid and has an account, so log them in rather than send them back
			// to the form with an error.
			$completed = $this->find_signup_completed_by_webhook();

			if ($completed) {

				if ($completed['verified']) {
					$this->finish_signup_completed_by_webhook($completed);
				}

				leaky_paywall_log_error('signup already completed by the webhook for ' . $this->email . ', reader could not be verified', 'stripe signup - error 2');
				leaky_paywall_errors()->add(
					'signup_already_completed',
					wp_kses_post(sprintf(
						/* Translators: %s - login url */
						__('Your payment was received and your account is ready. Please <a href="%s">log in</a>.', 'leaky-paywall'),
						esc_url(get_page_link(get_leaky_paywall_settings()['page_for_login']))
					)),
					'register'
				);
				return;
			}

			leaky_paywall_log_error('incomplete user error for ' . $this->email, 'stripe signup - error 2');
			leaky_paywall_errors()->add('incomplete_user_error', __('An error occurred, please try again.', 'leaky-paywall'), 'register');
			return;

			// wp_die(
			// 	esc_html__('An error occurred, please contact the site administrator: ', 'leaky-paywall') . esc_html(get_bloginfo('admin_email')),
			// 	esc_html__('Error', 'leaky-paywall'),
			// 	array('response' => '401')
			// );
		}

		$customer_data = get_post_meta($incomplete_user[0]->ID, '_customer_data', true);
		$customer_id   = $customer_data->id;

		$user = get_user_by('email', $this->email);

		if ($user) {
			$existing_customer = true;
		} else {
			$existing_customer = false;
		}

		if (!$customer_id) {
			leaky_paywall_log_error('customer id error for ' . $this->email, 'stripe signup - error 3');
			leaky_paywall_errors()->add('customer_id_error', __('An error occurred, please try again.', 'leaky-paywall'), 'register');
			return;

			// wp_die(
			// 	esc_html__('An error occurred, please contact the site administrator: ', 'leaky-paywall') . esc_html(get_bloginfo('admin_email')),
			// 	esc_html__('Error', 'leaky-paywall'),
			// 	array('response' => '401')
			// );
		}

		$payment_intent_id = isset($_POST['payment-intent-id']) ? sanitize_text_field(wp_unslash($_POST['payment-intent-id'])) : '';

		// A plan switch is completed by the form rather than by a PaymentIntent
		// confirmed in the browser, so the id of the charge it generated is stored
		// on the pending registration instead of posted back. Without it the
		// transaction is saved with no gateway transaction id, which is what made
		// a mid-trial upgrade look like a payment that Stripe has no record of.
		//
		// Deliberately kept out of $payment_intent_id: that drives the access gate
		// below, and holding back an existing subscriber because their switch
		// invoice is still settling would revoke access they already have. An
		// unpaid switch invoice is left to dunning, like any other renewal.
		$switch_txn_id = (string) get_post_meta( $incomplete_user[0]->ID, '_stripe_switch_txn_id', true );

		// An existing subscriber moving to another level is a level change, not a
		// first payment, and the transaction is labelled from this.
		$is_level_change = (bool) get_post_meta( $incomplete_user[0]->ID, '_stripe_level_change', true );

		// Use the actual Stripe amount if a subscription change stored it.
		$stripe_amount = get_post_meta( $incomplete_user[0]->ID, '_stripe_amount_paid', true );
		$price = '' !== $stripe_amount ? $stripe_amount : $this->level_price;

		// Only grant access up front when the payment is actually confirmed (or genuinely
		// in-flight). Historically this defaulted to 'active' and relied on a
		// payment_intent.payment_failed webhook to clean up, but an abandoned or
		// unconfirmed PaymentIntent doesn't fail cleanly — Stripe can leave it pending for
		// days before firing payment_intent.canceled, during which the subscriber had free
		// access they never paid for. When we have a PaymentIntent whose status is not yet
		// confirmed, start the subscriber as 'pending' (no access) and let the existing
		// payment_intent.succeeded / invoice.payment_succeeded webhook flip them to active
		// the moment payment actually lands. Falls back to 'active' when there is no
		// PaymentIntent (free levels, trials) or the lookup fails, except for a paid
		// one-time level, below.
		$payment_status = 'active';

		// A paid one-time level is paid through the PaymentIntent the form posts, so
		// access waits until that PaymentIntent is confirmed for this customer. The
		// posted id is visitor controlled: a missing id, a failed lookup or another
		// customer's PaymentIntent start the subscriber pending, and the
		// payment_intent.succeeded webhook activates them once a real payment lands.
		// Uses the stored level price, never a posted one. A fully discounted coupon
		// goes through free registration, not this gateway.
		$is_paid_one_time = ! $is_level_change
			&& ( ! isset( $level['recurring'] ) || 'on' !== $level['recurring'] )
			&& isset( $level['price'] ) && (float) $level['price'] >= 0.5;

		if ( $payment_intent_id ) {
			try {
				$stripe = leaky_paywall_initialize_stripe_api();
				$intent = $stripe->paymentIntents->retrieve( $payment_intent_id, array(), leaky_paywall_get_stripe_connect_params() );
				$confirmed_statuses = array( 'succeeded', 'processing', 'requires_capture' );
				if ( is_object( $intent ) && ! in_array( $intent->status, $confirmed_statuses, true ) ) {
					$payment_status = 'pending';
				}

				if ( $is_paid_one_time && ( ! is_object( $intent ) || empty( $intent->customer ) || $intent->customer !== $customer_id ) ) {
					leaky_paywall_log_error( $payment_intent_id, 'stripe signup - payment intent does not belong to customer ' . $customer_id . ' for ' . $this->email );
					$payment_status = 'pending';
				}

				// The amount was changed after LP created the PaymentIntent, so what
				// the reader paid is not the price of this level.
				if ( leaky_paywall_payment_intent_amount_changed( $intent ) ) {
					leaky_paywall_log_error( $payment_intent_id, 'stripe signup - payment intent amount ' . $intent->amount . ' differs from the ' . leaky_paywall_payment_intent_recorded_amount( $intent ) . ' it was created for, ' . $this->email . ' starts pending' );
					$payment_status = 'pending';
				}
			} catch ( \Throwable $e ) {
				leaky_paywall_log_error( $e->getMessage(), 'stripe signup - payment intent status check failed for ' . $this->email );

				if ( $is_paid_one_time ) {
					$payment_status = 'pending';
				}
			}
		} elseif ( $is_paid_one_time ) {
			// The automatic tax flow pays through an invoice and posts no id. Look
			// for the payment on the customer instead of trusting the form.
			$payment_intent_id = leaky_paywall_stripe_find_unused_one_time_payment( $customer_id );

			if ( ! $payment_intent_id ) {
				leaky_paywall_log_error( $this->email, 'stripe signup - no confirmed payment found for a paid one-time level' );
				$payment_status = 'pending';
			}
		} elseif ( isset( $level['recurring'] ) && 'on' === $level['recurring'] ) {
			// A recurring signup posts no PaymentIntent (the payment belongs to the
			// subscription's first invoice), so the check above never ran for one and
			// any form that reached here was activated. Check the subscription instead.
			// Keyed off the level rather than the posted 'recurring' field, which the
			// visitor controls.
			//
			// Not for a plan switch: that was a paid-up subscription, and a switch
			// invoice that fails can leave it past_due, which is dunning's to handle
			// (see $switch_txn_id above). The flag is only ever set server side.
			//
			// The subscription checked is the one this signup created, not any the
			// customer holds: a logged-in reader who already subscribes and signs
			// up again without a plan switch (the automatic tax flow) had their
			// existing subscription vouch for the new, unpaid one. A registration
			// started before that subscription was recorded falls back to the
			// customer's subscriptions created since it began.
			if ( ! $is_level_change ) {
				$signup_subscription_id = (string) get_post_meta( $incomplete_user[0]->ID, '_stripe_subscription_id', true );

				if ( $signup_subscription_id ) {
					$confirmed = leaky_paywall_stripe_signup_subscription_is_confirmed( $signup_subscription_id, $customer_id );
				} else {
					// A few minutes' allowance for the site's clock against Stripe's.
					$started   = strtotime( $incomplete_user[0]->post_date_gmt . ' UTC' ) - 5 * MINUTE_IN_SECONDS;
					$confirmed = leaky_paywall_stripe_customer_has_confirmed_subscription( $customer_id, $started );
				}

				if ( ! $confirmed ) {
					leaky_paywall_log_error( $this->email . ( $signup_subscription_id ? ' (' . $signup_subscription_id . ')' : '' ), 'stripe signup - subscription not paid, subscriber starts pending' );
					$payment_status = 'pending';
				}
			}

			if ( 'active' === $payment_status ) {
				leaky_paywall_stripe_retire_replaced_subscriptions( $customer_id );
			}
		}

		$gateway_data = array(
			'level_id'               => $this->level_id,
			'subscriber_id'          => $customer_id,
			'subscriber_email'       => $this->email,
			'existing_customer'      => $existing_customer,
			'price'                  => $price,
			'description'            => $this->level_name,
			'payment_gateway'        => 'stripe',
			'payment_status'         => $payment_status, // 'active' only when the PaymentIntent is confirmed; otherwise 'pending' until the success webhook.
			'interval'               => $this->length_unit,
			'interval_count'         => $this->length,
			'site'                   => !empty($level['site']) ? $level['site'] : '',
			'plan'                   => $this->plan_id,
			'recurring'              => $this->recurring,
			'currency'               => $this->currency,
			'payment_gateway_txn_id' => $payment_intent_id ? $payment_intent_id : $switch_txn_id,
			'payment_type'           => $is_level_change ? 'level_change' : '',
		);

		do_action('leaky_paywall_stripe_signup', $gateway_data);

		return apply_filters('leaky_paywall_stripe_gateway_data', $gateway_data, $this, $customer_data);
	}

	/**
	 * Find a signup for this form that the Stripe webhook already completed
	 *
	 * The webhook finishes a signup on its own when the form is slow to
	 * arrive (it waits a few seconds first), creating the account with the
	 * password the reader chose at step one and removing the incomplete
	 * user. The form then has nothing to finish.
	 *
	 * Matched on a Stripe transaction for this email and level from the last
	 * hour. The reader is verified by the password they just submitted, or by
	 * being logged in as that account, which is what logging in would ask of
	 * them anyway.
	 *
	 * @since 5.2.2
	 *
	 * @return array|false The user, transaction and whether the reader was verified, or false.
	 */
	private function find_signup_completed_by_webhook()
	{

		$user = get_user_by('email', $this->email);

		if (!$user) {
			return false;
		}

		$transactions = get_posts(
			array(
				'post_type'      => 'lp_transaction',
				'posts_per_page' => 1,
				'post_status'    => 'publish',
				'date_query'     => array(
					array(
						'column' => 'post_date_gmt',
						'after'  => gmdate('Y-m-d H:i:s', time() - HOUR_IN_SECONDS),
					),
				),
				'meta_query'     => array(
					array(
						'key'   => '_email',
						'value' => $user->user_email,
					),
					array(
						'key'   => '_level_id',
						'value' => $this->level_id,
					),
					array(
						'key'   => '_gateway',
						'value' => 'stripe',
					),
				),
			)
		);

		if (empty($transactions)) {
			return false;
		}

		if (is_user_logged_in()) {
			$verified = get_current_user_id() === $user->ID;
		} else {
			// Compared as typed: the step one password was stored unsanitized, and
			// sanitizing would change some valid passwords. Checked through
			// wp_authenticate() so login limiters count a wrong guess here too.
			$password = isset($_POST['password']) ? wp_unslash($_POST['password']) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in process_signup(); a password is never sanitized.
			$verified = false;

			if ('' !== $password) {
				$authenticated = wp_authenticate($user->user_login, $password);
				$verified      = !is_wp_error($authenticated) && $authenticated->ID === $user->ID;
			}
		}

		return array(
			'user'        => $user,
			'transaction' => $transactions[0],
			'verified'    => $verified,
		);
	}

	/**
	 * Log the reader in and send them on, as a completed signup would
	 *
	 * @since 5.2.2
	 *
	 * @param array $completed From find_signup_completed_by_webhook().
	 */
	private function finish_signup_completed_by_webhook($completed)
	{

		$user           = $completed['user'];
		$transaction_id = $completed['transaction']->ID;

		leaky_paywall_log($user->user_email . ' (transaction ' . $transaction_id . ')', 'stripe signup - already completed by the webhook, logging the reader in');

		leaky_paywall_log_in_user($user->ID);

		$restrictions = new Leaky_Paywall_Restrictions();
		$restrictions->clear_cookie();

		$subscriber_data = array(
			'user_id'          => $user->ID,
			'email'            => $user->user_email,
			'subscriber_email' => $user->user_email,
			'level_id'         => $this->level_id,
			'transaction_id'   => $transaction_id,
		);

		wp_safe_redirect(leaky_paywall_get_redirect_url(get_leaky_paywall_settings(), $subscriber_data));
		exit;
	}

	/**
	 * Process incoming webhooks
	 *
	 * @since 4.0.0
	 */
	public function process_webhooks()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.
		if (!isset($_GET['listener']) || strtolower(sanitize_text_field(wp_unslash($_GET['listener']))) != 'stripe') {
			return;
		}

		// phpcs:ignore
		$body         = @file_get_contents('php://input');
		$stripe_event = json_decode($body);
		$settings     = get_leaky_paywall_settings();
		$user         = '';

		if (false == $stripe_event->livemode) {
			$mode = 'test';
			$endpoint_secret = $settings['test_signing_secret'];
		} else {
			$mode = 'live';
			$endpoint_secret = $settings['live_signing_secret'];
		}

		if (!isset($stripe_event->type)) {
			return;
		}

		$stripe = leaky_paywall_initialize_stripe_api();

		if ($endpoint_secret) {

			$sig_header = isset($_SERVER['HTTP_STRIPE_SIGNATURE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_STRIPE_SIGNATURE'])) : '';

			try {
				$event = \Stripe\Webhook::constructEvent(
					$body,
					$sig_header,
					$endpoint_secret
				);
			} catch (\UnexpectedValueException $e) {
				// Invalid payload
				leaky_paywall_log_error($e->getMessage(), 'stripe webhook - invalid payload');
				wp_send_json(['leaky paywall webhook received - invalid payload'], 400);
			} catch (\Stripe\Exception\SignatureVerificationException $e) {
				// Invalid signature
				leaky_paywall_log_error($e->getMessage(), 'stripe webhook - invalid signature');
				wp_send_json(['leaky paywall webhook received - invalid signature'], 400);
			}
		}

		// Drop replays before doing any work. Stripe retries any delivery it does
		// not get a timely 2xx for, and this handler sleeps 3 seconds and makes API
		// calls, so retries are realistic under load. Not everything downstream is
		// idempotent: the SimpleCirc renewal handler adds issues on every
		// invoice.paid. The claim is network-wide, so it also covers the case of one
		// event reaching more than one site's endpoint.
		$event_id = isset($stripe_event->id) ? $stripe_event->id : '';

		if ( ! leaky_paywall_claim_gateway_event( $event_id ) ) {
			leaky_paywall_log( $event_id, 'stripe webhook - duplicate event ignored' );
			wp_send_json(['leaky paywall webhook received - duplicate event ignored'], 200);
		}

		$stripe_object = $stripe_event->data->object;

		do_action('leaky_paywall_before_process_stripe_webhook', $stripe_event);

		$site     = '';
		$switched = false;

		// On multisite, work out which site in the network owns this customer and
		// switch to it before doing anything else.
		//
		// This has to be a real switch, not just a suffix carried around:
		//   - get_leaky_paywall_subscriber_by_subscriber_id() runs a WP_User_Query,
		//     which on multisite is scoped to the current blog's members, so a
		//     subscriber belonging to another site is invisible until we switch.
		//   - leaky_paywall_set_subscriber_status() derives its own suffix from
		//     get_current_blog_id(), so without the switch the status write lands on
		//     the receiving site while the expiration write lands on the owning one.
		//   - Extensions hooked to leaky_paywall_stripe_* read per-site settings and
		//     per-site meta (the SimpleCirc renewal handler needs the owning site's
		//     publication id and its _simplecirc_account_id suffix).
		//
		// With this in place a network needs one endpoint, not one per site.
		if ( ! empty( $stripe_object->customer ) && is_multisite_premium() ) {

			$owner_blog_id = leaky_paywall_get_subscriber_blog_id_by_subscriber_id( $stripe_object->customer, $mode );

			if ( $owner_blog_id && get_current_blog_id() !== $owner_blog_id ) {
				switch_to_blog( $owner_blog_id );
				$switched = true;

				leaky_paywall_log(
					$stripe_object->customer . ' -> blog ' . $owner_blog_id,
					'stripe webhook - switched to owning site'
				);
			}
		}

		leaky_paywall_log($stripe_object, 'stripe webhook - ' . $stripe_event->type);

		// Pin the mode to the one the event itself declares. Without this,
		// leaky_paywall_set_subscriber_status() and every extension re-derive the mode
		// from the owning site's test_mode setting, which can disagree with the meta
		// keys this handler writes directly.
		add_filter(
			'leaky_paywall_current_mode',
			function () use ( $mode ) {
				return $mode;
			},
			99
		);

		if ( $switched ) {
			// Re-key the client so API calls use the owning site's credentials and
			// Stripe Connect account rather than the site that received the request.
			$stripe = leaky_paywall_initialize_stripe_api();
		}

		if (!empty($stripe_object->customer)) {
			$user = get_leaky_paywall_subscriber_by_subscriber_id($stripe_object->customer, $mode);
		}

		if (empty($user)) {

			if ($stripe_event->type == 'charge.succeeded' || $stripe_event->type == 'invoice.paid') {
				$is_incomplete = false;

				// Check and see if they have an incomplete user.  This can happen if the user leaves the registration page before it finishes reloading.  If one time (not recurring), there is only a charge event.  Recurring payments have an invoice.paid event

				sleep(3);  // Stripe webhooks can be fast.  This gives the registration form more time to process.

				// do not create if they have not paid
				if ( isset($stripe_object->amount_paid ) && $stripe_object->amount_paid > 0) {

					$emails = array();

					if ( isset( $stripe_object->customer_email ) ) {
						$emails[] = $stripe_object->customer_email;
					}

					if ( isset( $stripe_object->receipt_email ) ) {
						$emails[] = $stripe_object->receipt_email;
					}

					// The lp_incomplete_user record lives on the site the reader
					// registered on, which is not necessarily the site serving this
					// endpoint. Locate it before claiming, so the claim transient is set
					// on the same site the redirect finalize path would claim on.
					if ( ! $switched && is_multisite_premium() ) {

						foreach ( $emails as $email ) {
							$incomplete_blog_id = leaky_paywall_get_incomplete_user_blog_id( $email );

							if ( $incomplete_blog_id && get_current_blog_id() !== $incomplete_blog_id ) {
								switch_to_blog( $incomplete_blog_id );
								$switched = true;

								leaky_paywall_log(
									$email . ' -> blog ' . $incomplete_blog_id,
									'stripe webhook - switched to incomplete user site'
								);
								break;
							}
						}
					}

					// Claim the registration on the PaymentIntent — the same key the
					// redirect / payment_intent.succeeded finalize uses — so only one
					// path finalizes per payment. Skip if the other path already claimed it.
					$pi_id = isset( $stripe_object->payment_intent ) ? $stripe_object->payment_intent : '';

					if ( $pi_id && ! leaky_paywall_claim_registration( $pi_id ) ) {
						leaky_paywall_log( $pi_id, 'stripe webhook - registration already claimed, skipping incomplete-user finalize' );
					} else {

						foreach ( $emails as $email ) {
							// Keep a success sticky. The first call consumes the incomplete
							// record, so a second lookup legitimately returns false and must
							// not clear the result.
							$is_incomplete = leaky_paywall_create_subscriber_from_incomplete_user( $email ) || $is_incomplete;
						}

						// Nothing was finalized (no incomplete user, or the account
						// could not be created), so don't hold the payment against the
						// payment_intent.succeeded path.
						if ( ! $is_incomplete ) {
							leaky_paywall_release_registration_claim( $pi_id );
						}
					}

				}

				if ($is_incomplete) {
					leaky_paywall_complete_gateway_event( $event_id );
					wp_send_json(['leaky paywall webhook received - subscriber created from incomplete user 2'], 200);
				}
			}

			// Deliberately not completed. We could not act on this event yet, so let
			// the short in-flight claim lapse and allow Stripe's retry to try again
			// once the subscriber record it was waiting for exists.
			wp_send_json(['leaky paywall webhook received - no user found'], 200);

		}

		if (is_multisite_premium()) {
			// Correct for the owning site after the switch above, and correctly empty
			// for a main-site subscriber, whose meta carries no suffix.
			$site = leaky_paywall_get_current_site();
		}

		// https://stripe.com/docs/api#event_types .
		switch ($stripe_event->type) {

			case 'charge.succeeded':
				leaky_paywall_set_subscriber_status( $user->ID, 'active', 'stripe_webhook' );

				$transaction_id = leaky_paywall_get_transaction_id_from_email($user->user_email);

				if ($stripe_object->description) {
					// only recurring payments will include the word "Invoice" or "Subscription update"
					if (strpos($stripe_object->description, 'Invoice') === false && strpos($stripe_object->description, 'Subscription update') === false) {
						leaky_paywall_set_payment_transaction_id($transaction_id, $stripe_object->id);
					}
				} else {
					// if the description is null it isn't recurring so set the transaction id
					leaky_paywall_set_payment_transaction_id($transaction_id, $stripe_object->id);
				}

				break;
			case 'charge.failed':
			case 'payment_intent.payment_failed':
				leaky_paywall_set_subscriber_status( $user->ID, 'deactivated', 'stripe_webhook' );
				do_action( 'leaky_paywall_failed_payment', $user, $stripe_object );
				break;
			case 'charge.refunded':
				// Stripe sends this for partial refunds too. Only a full refund
				// ends access; a partial one is a goodwill credit on a paid period.
				if ( ! empty( $stripe_object->refunded ) ) {
					leaky_paywall_set_subscriber_status( $user->ID, 'deactivated', 'stripe_webhook' );
				} else {
					leaky_paywall_log( $stripe_object->id, 'stripe webhook - partial refund, subscriber keeps access' );
				}

				// Record the refund as a negative-amount transaction.
				$charge_id            = $stripe_object->id;
				$total_refunded_cents = isset( $stripe_object->amount_refunded ) ? $stripe_object->amount_refunded : 0;

				if ( $total_refunded_cents > 0 ) {
					$total_refunded = $total_refunded_cents / 100;

					// Find the original transaction by charge ID or payment intent.
					$original_txn_id = leaky_paywall_find_transaction_by_gateway_id( $charge_id );

					if ( ! $original_txn_id && ! empty( $stripe_object->payment_intent ) ) {
						$original_txn_id = leaky_paywall_find_transaction_by_gateway_id( $stripe_object->payment_intent );
					}

					// Sum existing refund transactions for this charge to handle partial/duplicate webhooks.
					$existing_refund_total = leaky_paywall_get_existing_refund_total( $charge_id );
					$refund_amount         = round( $total_refunded - $existing_refund_total, 2 );

					if ( $refund_amount > 0 ) {
						leaky_paywall_create_refund_transaction( $original_txn_id, $user, $charge_id, $refund_amount );
					}
				}

				do_action( 'leaky_paywall_stripe_refund', $user, $stripe_object );
				break;
			case 'charge.dispute.created':
			case 'charge.dispute.updated':
			case 'charge.dispute.closed':
			case 'customer.created':
			case 'customer.updated':
			case 'customer.source.created':
			case 'invoice.created':
			case 'invoice.updated':
				break;
			case 'customer.deleted':
				leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'stripe_webhook' );
				break;

			case 'invoice.payment_succeeded':
				// Ignore invoices that collected no money (a plan-change
				// proration or a renewal covered entirely by credit balance).
				// Activating and extending the term on these hands a subscriber
				// free paid time whenever they switch plans while a renewal is
				// unpaid. The leaky_paywall_stripe_invoice_payment_succeeded
				// action below still fires for extensions.
				if ( ! leaky_paywall_stripe_invoice_collected_payment( $stripe_object ) ) {
					leaky_paywall_log( $stripe_object->id, 'stripe webhook - invoice.payment_succeeded ignored, no payment collected (credit/proration)' );
					break;
				}

				leaky_paywall_set_subscriber_status( $user->ID, 'active', 'stripe_webhook' );

				// Covers a resubscribe whose browser never got back to the form.
				leaky_paywall_stripe_retire_replaced_subscriptions( $stripe_object->customer );

				if ($stripe_object->subscription !== null ) {
					// get the subscription and sync expiration date
					try {
						$sub = $stripe->subscriptions->retrieve($stripe_object->subscription, [], leaky_paywall_get_stripe_connect_params());
						$expires = date_i18n('Y-m-d 23:59:59', $sub->current_period_end);
						update_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, $expires);
					} catch (\Throwable $th) {
						leaky_paywall_log_error( $th->getMessage(), 'lp stripe - error retrieving subscription 1' );
					}

				}

				if ($stripe_object->parent->subscription_details->subscription !== null) {
					// get the subscription and sync expiration date
					try {
						$sub = $stripe->subscriptions->retrieve($stripe_object->parent->subscription_details->subscription, [], leaky_paywall_get_stripe_connect_params());
						$expires = date_i18n('Y-m-d 23:59:59', $sub->current_period_end);
						update_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, $expires);
					} catch (\Throwable $th) {
						leaky_paywall_log_error($th->getMessage(), 'lp stripe - error retrieving subscription 2');
					}
				}

				break;
			case 'invoice.paid':
				// See invoice.payment_succeeded above: a credit-covered
				// proration or renewal is not a payment and must not activate.
				if ( ! leaky_paywall_stripe_invoice_collected_payment( $stripe_object ) ) {
					leaky_paywall_log( $stripe_object->id, 'stripe webhook - invoice.paid ignored, no payment collected (credit/proration)' );
					break;
				}

				leaky_paywall_set_subscriber_status( $user->ID, 'active', 'stripe_webhook' );
				break;

			case 'invoice.payment_failed':
				leaky_paywall_set_subscriber_status( $user->ID, 'past_due', 'stripe_webhook' );
				do_action( 'leaky_paywall_failed_payment', $user, $stripe_object );
				break;

			case 'customer.subscription.updated':

				if ( 'canceled' === $stripe_object->status && leaky_paywall_stripe_customer_has_other_live_subscription( $stripe_object->customer, $stripe_object->id ) ) {
					// See customer.subscription.deleted.
					leaky_paywall_log( $stripe_object->id, 'stripe webhook - canceled subscription ignored, customer has another live subscription' );
				} elseif ( 'canceled' === $stripe_object->status ) {
					// Only respect current_period_end as a grace window for a voluntary
					// cancel of a paid period. For failed-payment / admin / fraud
					// cancellations, or an unpaid renewal, current_period_end points at
					// a billing period the subscriber never paid for.
					$paid_through = leaky_paywall_stripe_canceled_paid_through( $stripe_object );

					$expires_key = '_issuem_leaky_paywall_' . $mode . '_expires' . $site;

					do_action( 'leaky_paywall_stripe_subscription_ended', $user, $stripe_object );

					if ( $paid_through ) {
						leaky_paywall_set_subscriber_status( $user->ID, 'pending_cancel', 'stripe_webhook' );
						update_user_meta( $user->ID, $expires_key, date_i18n( 'Y-m-d 23:59:59', $paid_through ) );
					} else {
						leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'stripe_webhook' );
						$current_expires    = get_user_meta( $user->ID, $expires_key, true );
						$current_expires_ts = $current_expires ? strtotime( $current_expires ) : 0;
						if ( ! $current_expires_ts || $current_expires_ts > time() ) {
							update_user_meta( $user->ID, $expires_key, date_i18n( 'Y-m-d 23:59:59', time() ) );
						}
					}
				} elseif ('past_due' == $stripe_object->status) {
					leaky_paywall_set_subscriber_status( $user->ID, 'past_due', 'stripe_webhook' );
				} elseif ('incomplete_expired' == $stripe_object->status) {
					// An incomplete_expired subscription never collected a payment, so it
					// must never be the reason a subscriber loses access.
					//
					// This handler resolves the user from the Stripe *customer*, not the
					// subscription, so a visitor who submits the registration form twice
					// ends up with two subscriptions on one customer: the abandoned
					// attempt and the one they actually paid for. Stripe expires the
					// abandoned one roughly a day later, and that event used to deactivate
					// a fully paid-up subscriber, whose card had been charged and who then
					// found themselves locked out with no failure anywhere to point at.
					//
					// So only deactivate when this customer has no other live subscription.
					// If Stripe cannot be reached, leave the status alone: leaving an
					// abandoned stub marked active is far cheaper than cutting off someone
					// who paid.
					$has_live_subscription = false;

					try {
						$customer_subscriptions = $stripe->subscriptions->all(
							array(
								'customer' => $stripe_object->customer,
								'status'   => 'all',
								'limit'    => 100,
							),
							leaky_paywall_get_stripe_connect_params()
						);

						foreach ( $customer_subscriptions->data as $customer_subscription ) {
							// The subscription this event is about is the dead one.
							if ( $customer_subscription->id === $stripe_object->id ) {
								continue;
							}

							if ( in_array( $customer_subscription->status, array( 'active', 'trialing', 'past_due' ), true ) ) {
								$has_live_subscription = true;
								break;
							}
						}
					} catch ( \Throwable $th ) {
						leaky_paywall_log_error( $th->getMessage(), 'lp stripe - error listing subscriptions before incomplete_expired deactivate' );
						$has_live_subscription = true;
					}

					if ( $has_live_subscription ) {
						leaky_paywall_log( $stripe_object->id, 'stripe webhook - incomplete_expired ignored, customer has another live subscription' );
					} else {
						leaky_paywall_set_subscriber_status( $user->ID, 'deactivated', 'stripe_webhook' );
					}
				} elseif ( leaky_paywall_stripe_subscription_cancels( $stripe_object ) ) {
					// cancel_at_period_end or cancel_at: user keeps access until period ends.
					leaky_paywall_set_subscriber_status( $user->ID, 'pending_cancel', 'stripe_webhook' );
					do_action('leaky_paywall_cancelled_subscriber', $user, 'stripe');
				}

				break;

			case 'customer.subscription.created':
				// Stripe fires subscription.created the moment a Subscription
				// exists, even if the initial PaymentIntent hasn't been
				// collected (status: incomplete). Without this gate, an
				// abandoned/unpaid signup would silently activate the user
				// and extend their expiration. invoice.payment_succeeded is
				// the proper activation path for paid subs.
				if ( in_array( $stripe_object->status, array( 'active', 'trialing' ), true ) ) {
					$expires = date_i18n('Y-m-d 23:59:59', $stripe_object->current_period_end);
					update_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, $expires);
					leaky_paywall_set_subscriber_status( $user->ID, 'active', 'stripe_webhook' );
				}
				break;

			case 'customer.subscription.deleted':
				// A retired subscription (a lapsed reader's old one, canceled once
				// their resubscribe was paid) must not expire the reader who just paid.
				if ( leaky_paywall_stripe_customer_has_other_live_subscription( $stripe_object->customer, $stripe_object->id ) ) {
					leaky_paywall_log( $stripe_object->id, 'stripe webhook - subscription.deleted ignored, customer has another live subscription' );
					break;
				}

				leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'stripe_webhook' );

				do_action( 'leaky_paywall_stripe_subscription_ended', $user, $stripe_object );

				// Only honor current_period_end as a grace window for a voluntary
				// cancel of a paid period. Involuntary deletions (payment_failed
				// dunning, admin/fraud cancel) and unpaid renewals leave
				// current_period_end set to a future billing period the subscriber
				// never paid for; honoring it gave them up to a year of free access.
				$paid_through = leaky_paywall_stripe_canceled_paid_through( $stripe_object );

				$expires_key = '_issuem_leaky_paywall_' . $mode . '_expires' . $site;

				if ( $paid_through ) {
					update_user_meta( $user->ID, $expires_key, date_i18n( 'Y-m-d 23:59:59', $paid_through ) );
				} else {
					$current_expires    = get_user_meta( $user->ID, $expires_key, true );
					$current_expires_ts = $current_expires ? strtotime( $current_expires ) : 0;
					if ( ! $current_expires_ts || $current_expires_ts > time() ) {
						update_user_meta( $user->ID, $expires_key, date_i18n( 'Y-m-d 23:59:59', time() ) );
					}
				}

				break;

			case 'payment_intent.canceled':
				// Voiding an invoice cancels its PaymentIntent, which is how a lapsed
				// reader's old subscription is retired once their resubscribe is paid
				// (leaky_paywall_stripe_retire_replaced_subscriptions()). An abandoned
				// payment can't take away access a live subscription is paying for.
				if ( leaky_paywall_stripe_customer_has_other_live_subscription( $stripe_object->customer, '' ) ) {
					leaky_paywall_log( $stripe_object->id, 'stripe webhook - payment_intent.canceled ignored, customer has a live subscription' );
					break;
				}

				leaky_paywall_set_subscriber_status( $user->ID, 'deactivated', 'stripe_webhook' );
				break;

			case 'payment_intent.succeeded':
				// An invoice's payment is settled by invoice.payment_succeeded, which
				// also moves a trial to active when it converts. A delayed trial's
				// setup fee would otherwise end the trial the moment it is paid.
				if ( ! empty( $stripe_object->invoice ) && 'trial' === lp_get_subscriber_meta( 'payment_status', $user ) ) {
					break;
				}

				// A signup held pending because its amount was changed stays pending.
				if ( leaky_paywall_payment_intent_amount_changed( $stripe_object ) ) {
					leaky_paywall_log_error( $stripe_object->id, 'stripe webhook - payment_intent.succeeded amount differs from the one it was created for, subscriber not activated' );
					break;
				}

				leaky_paywall_set_subscriber_status( $user->ID, 'active', 'stripe_webhook' );
				break;

			default:
				break;
		};

		// create an action for each event fired by stripe.
		$action = str_replace('.', '_', $stripe_event->type);
		do_action('leaky_paywall_stripe_' . $action, $user, $stripe_object);

		leaky_paywall_complete_gateway_event( $event_id );

		// Deliberately no restore_current_blog() here. wp_send_json() ends the
		// request, and shutdown handlers still need the owning site's context: the
		// Insights tracker flushes its queued events on 'shutdown' using the current
		// site's credentials, so restoring first would attribute them to whichever
		// site happened to receive the webhook.
		wp_send_json(['leaky paywall webhook received - success'], 200);
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	/**
	 * Add credit card fields
	 *
	 * @since 4.0.0
	 *
	 * @param integer $level_id The level id.
	 */
	public function fields($level_id)
	{
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.

		if (is_numeric($level_id)) {
			$level_id = $level_id;
		} else if (isset($_GET['level_id'])) {
			$level_id = sanitize_text_field(wp_unslash($_GET['level_id']));
		}

		$level    = get_leaky_paywall_subscription_level($level_id);

		if (0 == $level['price']) {
			return;
		}

		$content = $this->stripe_elements($level_id);

		return $content;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	/**
	 * Add Stripe elements
	 *
	 * @param integer $level_id The level id.
	 */
	public function stripe_elements($level_id)
	{

		$settings    = get_leaky_paywall_settings();
		$level       = get_leaky_paywall_subscription_level($level_id);

		if (0 == $level['price']) {
			return;
		}

		// The server works this out again when the form is submitted, so this
		// field only has to match it; it is never trusted.
		$plan_id = leaky_paywall_get_level_stripe_plan_id($level_id);

		ob_start();
?>

		<div class="leaky-paywall-payment-method-container">

			<input id="payment_method_stripe" class="input-radio" name="payment_method" value="stripe" checked="checked" data-order_button_text="" type="radio">

			<label for="payment_method_stripe"><?php esc_html_e('Credit Card', 'leaky-paywall'); ?> <svg class="leaky-paywall-payment-method-icon" width="28" height="20" viewBox="0 0 28 20" aria-hidden="true" focusable="false"><rect x="1" y="1" width="26" height="18" rx="3" fill="none" stroke="currentColor" stroke-width="1.5"/><rect x="1" y="5" width="26" height="3" fill="currentColor"/><rect x="4" y="13" width="7" height="2" rx="1" fill="currentColor"/></svg></label>

		</div>

		<div class="leaky-paywall-card-details">

			<input type="hidden" id="plan-id" name="plan_id" value="<?php echo esc_attr($plan_id); ?>" />
			<input type="hidden" id="stripe-customer-id" value="">
			<input type="hidden" id="payment-intent-client" value="">
			<input type="hidden" id="payment-intent-id" name="payment-intent-id" value="">

			<?php
			if (!is_ssl()) {
				echo '<div class="leaky_paywall_message error"><p>' . esc_html__('This page is unsecured. Do not enter a real credit card number. Use this field only for testing purposes.', 'leaky-paywall') . '</p></div>';
			}
			?>

			<?php if ('on' == $settings['stripe_billing_address']) {
			?>
				<div class="form-row" style="margin-bottom: 20px;">
					<label><?php esc_html_e('Billing Address', 'leaky-paywall'); ?></label>
					<div id="address-element">
						<!-- Elements will create form elements here -->
					</div>
					<input type="hidden" name="lp_billing_name" value="" />
					<input type="hidden" name="lp_billing_line1" value="" />
					<input type="hidden" name="lp_billing_line2" value="" />
					<input type="hidden" name="lp_billing_city" value="" />
					<input type="hidden" name="lp_billing_state" value="" />
					<input type="hidden" name="lp_billing_postal_code" value="" />
					<input type="hidden" name="lp_billing_country" value="" />
				</div>
			<?php
			} ?>

			<div class="form-row">

				<div id="payment-element">
					<!--Stripe.js injects the Payment Element-->
				</div>

				<div id="payment-message" class="hidden" style="color: red; margin-top: 10px;"></div>
			</div>



		</div>

		<?php
		$default_button_text = leaky_paywall_get_registration_checkout_button_text();
		?>

		<script>
			(function($) {

				$(document).ready(function() {

					$('#leaky-paywall-payment-form input[name="payment_method"]').change(function() {

						var method = $('#leaky-paywall-payment-form').find('input[name="payment_method"]:checked').val();
						var button = $('#leaky-paywall-submit');

						if (method == 'stripe') {
							$('.leaky-paywall-card-details').slideDown();
							button.text(<?php echo wp_json_encode( wp_specialchars_decode( $default_button_text, ENT_QUOTES ) ); ?>);
						}

					});

				});

			})(jQuery);
		</script>

		<style>
			#payment-message.hidden {
				display: none;
			}
		</style>

		<!-- stripe javascript -->

<?php

		return ob_get_clean();
	}


	/**
	 * Validate additional fields during registration submission
	 *
	 * @since 4.0.0
	 */
	public function validate_fields()
	{
	}


	/**
	 * Load Stripe JS. Need to load it on every page for Stripe Radar rules. Deferred so it doesn't block
	 * the page from drawing; see leaky_paywall_stripe_script_args().
	 *
	 * @since  4.0.0
	 */
	public function scripts()
	{

		$settings = get_leaky_paywall_settings();

		$load_on = apply_filters('leaky_stripe_assets_load_on', array(
			$settings['page_for_register'],
			$settings['page_for_profile']
		));

		if ('off' == $settings['stripe_restrict_assets'] || in_array(get_the_ID(), $load_on)) {
			wp_enqueue_script('stripe', 'https://js.stripe.com/v3/', array('jquery'), LEAKY_PAYWALL_VERSION, leaky_paywall_stripe_script_args(false));
		}
	}
}
