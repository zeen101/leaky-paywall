<?php
/**
 * All helper functions used with Leaky Paywall and Stripe
 *
 * @package Leaky Paywall
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Check whether a recent duplicate signup attempt exists for this email + plan.
 *
 * Searches Stripe for any OTHER customer with the same email who has a subscription
 * on the same plan/price created within the dedup window. Returns true if found.
 *
 * Prevents the "I hit submit, saw an error, hit submit again, got charged twice" trap
 * — common on ACH where the post-payment feedback lag tempts subscribers to retry.
 *
 * An incomplete subscription only counts once its payment is under way. One whose
 * card was never confirmed is an abandoned attempt, and counting it locked the
 * reader out of checkout for the whole window with nothing to show for it.
 *
 * Filterable window via leaky_paywall_duplicate_signup_window_minutes (default 60).
 * Set the filter to 0 to disable the check entirely.
 *
 * Fails open: if the Stripe lookup throws, allows the signup. Better to risk a rare
 * duplicate than block a legitimate signup on a transient API error.
 *
 * @since 5.x
 *
 * @param string                $email             Subscriber email.
 * @param string                $plan_id           Stripe price/plan ID being purchased.
 * @param string                $skip_customer_id  Customer ID to ignore (the one this attempt is using).
 * @param \Stripe\StripeClient  $stripe            Initialized Stripe client.
 *
 * @return bool True if a duplicate was found in the dedup window.
 */
function leaky_paywall_check_recent_duplicate_signup( $email, $plan_id, $skip_customer_id, $stripe ) {

	if ( empty( $email ) || empty( $plan_id ) ) {
		return false;
	}

	$window_minutes = (int) apply_filters( 'leaky_paywall_duplicate_signup_window_minutes', 60 );
	if ( $window_minutes <= 0 ) {
		return false;
	}

	$threshold = time() - ( $window_minutes * 60 );

	try {
		$connect_params = leaky_paywall_get_stripe_connect_params();

		// Deliberately the list endpoint, not customers->search(). Search is backed
		// by an index that does not see newly created objects for a minute or more,
		// so it returns nothing for the double-submit this guard exists to catch and
		// the check silently passes. /v1/customers with an exact email filter is
		// strongly consistent and sees a customer created moments earlier.
		$search = $stripe->customers->all(
			array(
				'email' => $email,
				'limit' => 100,
			),
			$connect_params
		);

		if ( empty( $search->data ) ) {
			return false;
		}

		foreach ( $search->data as $existing_customer ) {
			if ( ! empty( $skip_customer_id ) && $existing_customer->id === $skip_customer_id ) {
				continue;
			}

			$subs = $stripe->subscriptions->all(
				array(
					'customer' => $existing_customer->id,
					'status'   => 'all',
					'limit'    => 100,
					'expand'   => array( 'data.latest_invoice.payment_intent' ),
				),
				$connect_params
			);

			foreach ( $subs->data as $sub ) {
				if ( ! isset( $sub->created ) || $sub->created < $threshold ) {
					continue;
				}
				if ( in_array( $sub->status, array( 'canceled', 'incomplete_expired' ), true ) ) {
					continue;
				}
				// Processing is ACH in flight, the double charge this check exists for.
				if ( 'incomplete' === $sub->status ) {
					$intent = isset( $sub->latest_invoice->payment_intent ) ? $sub->latest_invoice->payment_intent : null;
					if ( ! is_object( $intent ) || ! in_array( $intent->status, array( 'succeeded', 'processing', 'requires_capture' ), true ) ) {
						continue;
					}
				}
				$price_id = isset( $sub->items->data[0]->price->id )
					? $sub->items->data[0]->price->id
					: ( isset( $sub->items->data[0]->plan->id ) ? $sub->items->data[0]->plan->id : '' );
				if ( $price_id === $plan_id ) {
					leaky_paywall_log_error( $sub->id . ' on ' . $existing_customer->id . ', status ' . $sub->status, 'stripe signup - blocked as a duplicate of a recent signup' );
					return true;
				}
			}
		}
	} catch ( \Throwable $e ) {
		leaky_paywall_log_error( $e->getMessage(), 'duplicate signup check failed' );
		return false;
	}

	return false;
}

/**
 * Add the subscribe link to the subscribe cards.
 *
 * @since 4.0.0
 *
 * @param string  $payment_options Payment options.
 * @param array   $level The level details.
 * @param integer $level_id The level id.
 */
function leaky_paywall_stripe_subscription_cards( $payment_options, $level, $level_id ) {

	if ( 0 == $level['price'] ) {
		return $payment_options;
	}

	$output = '';

	$gateways         = new Leaky_Paywall_Payment_Gateways();
	$enabled_gateways = $gateways->enabled_gateways;

	$settings = get_leaky_paywall_settings();

	if ( in_array( 'stripe', array_keys( $enabled_gateways ) ) ) {
		$output = '<div class="leaky-paywall-payment-button"><a href="' . get_page_link( $settings['page_for_register'] ) . '?level_id=' . $level_id . '">' . __( 'Subscribe', 'leaky-paywall' ) . '</a></div>';
	}

	if ( in_array( 'stripe_checkout', array_keys( $enabled_gateways ) ) ) {
		$output .= leaky_paywall_stripe_checkout_button( $level, $level_id );
	}

	return $payment_options . $output;
}
add_filter( 'leaky_paywall_subscription_options_payment_options', 'leaky_paywall_stripe_subscription_cards', 7, 3 );


/**
 * Add the Stripe subscribe popup button to the subscribe cards.
 *
 * @since 4.0.0
 *
 * @param array   $level The level.
 * @param integer $level_id The level id.
 */
function leaky_paywall_stripe_checkout_button( $level, $level_id ) {

	// This used to build a legacy Stripe Checkout (checkout.js v2) form, then
	// replace it with this button before returning, so only the button was
	// ever output. The unused form, and the Stripe plan lookup it made on
	// every render, are gone.
	return '<div class="leaky-paywall-stripe-button leaky-paywall-payment-button"><button class="lp-stripe-checkout-button" data-level-id="' . esc_attr( $level_id ) . '">' . esc_html__( 'Subscribe', 'leaky-paywall' ) . '</button></div>';
}

/**
 * Loading arguments for Stripe.js and the scripts that depend on it.
 *
 * Stripe.js is deferred so it no longer holds up the first paint of every page. Deferred scripts run in
 * order before the page's ready event, so Stripe() is defined by the time LP's checkout code (and any
 * extension code in a ready handler) uses it. WordPress only defers a script when every script that depends
 * on it is deferred too, so LP's own dependents use these same arguments. Async is not used: it can finish
 * after the ready event, and checkout would then report that Stripe was blocked.
 *
 * On WordPress before 6.3, which has no loading strategies, the array is read as "load in the footer".
 *
 * @since 5.3.10
 *
 * @param bool $in_footer Whether the script belongs in the footer.
 * @return array|bool Arguments for wp_enqueue_script()'s fifth parameter.
 */
function leaky_paywall_stripe_script_args( $in_footer ) {
	/**
	 * Filters how Stripe.js and LP's Stripe checkout script load.
	 *
	 * Return '' to load them as blocking scripts again, for example when a theme or custom snippet calls
	 * Stripe() as soon as it runs rather than in a ready handler.
	 *
	 * @since 5.3.10
	 *
	 * @param string $strategy 'defer' (default) or ''.
	 */
	$strategy = apply_filters( 'leaky_paywall_stripe_script_strategy', 'defer' );

	if ( 'defer' !== $strategy ) {
		return (bool) $in_footer;
	}

	return array(
		'in_footer' => (bool) $in_footer,
		'strategy'  => 'defer',
	);
}

/**
 * Get stripe public key
 */
function leaky_paywall_get_stripe_public_key() {
	$settings = get_leaky_paywall_settings();
	$mode     = leaky_paywall_get_current_mode();

	if ( 'test' === $mode ) {
		$public_key = isset( $settings['test_publishable_key'] ) ? trim( $settings['test_publishable_key'] ) : '';
	} else {
		$public_key = isset( $settings['live_publishable_key'] ) ? trim( $settings['live_publishable_key'] ) : '';
	}

	return $public_key;
}

/**
 * Get stripe secret key
 */
function leaky_paywall_get_stripe_secret_key() {
	$settings = get_leaky_paywall_settings();
	$mode     = leaky_paywall_get_current_mode();

	if ( 'test' === $mode ) {
		$secret_key = isset( $settings['test_secret_key'] ) ? trim( $settings['test_secret_key'] ) : '';
	} else {
		$secret_key = isset( $settings['live_secret_key'] ) ? trim( $settings['live_secret_key'] ) : '';
	}

	return $secret_key;
}

/**
 * Whether the site takes live payments with its own Stripe keys rather than Connect.
 *
 * True when live keys are saved and no Connect account is. Such a site must never
 * be offered Connect: completing it replaces the publisher's keys with the platform's.
 *
 * @param array|null $settings Leaky Paywall settings; loaded when omitted.
 * @return bool
 */
function leaky_paywall_has_own_live_stripe_keys( $settings = null ) {
	if ( null === $settings ) {
		$settings = get_leaky_paywall_settings();
	}

	if ( ! empty( $settings['connected_account_id'] ) ) {
		return false;
	}

	return ! empty( $settings['live_secret_key'] ) || ! empty( $settings['live_publishable_key'] );
}


add_action( 'wp_ajax_nopriv_leaky_paywall_process_apple_pay', 'leaky_paywall_process_apple_pay' );
add_action( 'wp_ajax_leaky_paywall_process_apple_pay', 'leaky_paywall_process_apple_pay' );

/**
 * Create a stripe payment intent (used with Apple Pay)
 */
function leaky_paywall_process_apple_pay() {

	if (
		! isset( $_POST['register_nonce'] )
		|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['register_nonce'] ) ), 'lp_register_nonce' )
	) {
		wp_send_json(
			array(
				'error' => __( 'There was an error. Please try again.', 'leaky-paywall' )
			)
		);
	}

	$level_id = isset( $_POST['level_id'] ) ? sanitize_text_field( wp_unslash( $_POST['level_id'] ) ) : '';
	$email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
	$cus_id = isset($_POST['cusId']) ? sanitize_text_field(wp_unslash($_POST['cusId'])) : '';
	$level    = get_leaky_paywall_subscription_level( $level_id );

	$stripe = leaky_paywall_initialize_stripe_api();

	// one time. No setup_future_usage: the card is never charged again, and
	// saving it adds Stripe's "future payments" mandate text to the form.
	$data = apply_filters('leaky_paywall_stripe_payment_intent_args', array(
		'amount'   => leaky_paywall_get_stripe_amount($level['price']),
		'currency' => strtolower(leaky_paywall_get_currency()),
		'receipt_email' => $email,
	));

	if ( $cus_id ) {
		$data['customer'] = $cus_id;
	}

	$data = leaky_paywall_add_customer_ip_to_stripe_metadata( $data );
	$data = leaky_paywall_stamp_payment_intent_amount( $data );

	try {
		$payment_intent = $stripe->paymentIntents->create(
			$data
		);

	} catch (\Throwable $th) {
		leaky_paywall_log_error($th->getMessage(), 'stripe payment intent error');

		wp_send_json(
			array(
				'error' => $th->getMessage(),
			)
		);
	}

	wp_send_json( array( 'clientSecret' => $payment_intent->client_secret ) );
}


/**
 * Build the args for switching an existing Stripe subscription onto a new plan.
 *
 * A subscription that is still trialing needs its trial ended as part of the
 * switch. Stripe does not prorate during a trial and swapping a subscription
 * item does not end one, so without this the price change is a billing no-op:
 * the subscriber is moved onto the new plan but keeps free access until the
 * original trial end, and their first real charge lands on that old date. A
 * mid-trial upgrade then looks like a surprise duplicate charge months later,
 * because the site recorded a payment on the day of the upgrade.
 *
 * The trial is only ended when nothing else has claimed it. Extensions filter
 * these args, and a target level that carries its own trial (a free trial, a
 * delayed billing start, a delay coupon) sets trial_end or trial_period_days
 * itself; ending the trial here would bill immediately for a level meant to
 * bill later.
 *
 * @since 5.2.0
 *
 * @param object $existing_sub The subscription being switched.
 * @param string $plan_id      Stripe price id to switch to.
 * @param array  $level        Target subscription level.
 * @param array  $overrides    Args to override the defaults with, merged before
 *                             the filter runs so extensions see real values.
 *                             Recurring Payments passes the publisher's
 *                             proration setting this way.
 * @param array  $fields       The registration form, when the switch comes from
 *                             one, so extensions can act on what the reader
 *                             entered (a coupon, say). Empty otherwise.
 * @return array
 */
function leaky_paywall_get_stripe_subscription_switch_args( $existing_sub, $plan_id, $level, $overrides = array(), $fields = array() ) {

	$defaults = array(
		'items'              => array(
			array(
				'id'    => $existing_sub->items->data[0]->id,
				'price' => $plan_id,
			),
		),
		'proration_behavior' => 'always_invoice',
	);

	if ( ! empty( $overrides ) && is_array( $overrides ) ) {
		$defaults = array_merge( $defaults, $overrides );
	}

	$update_args = apply_filters( 'leaky_paywall_before_update_stripe_subscription_args', $defaults, $level, is_array( $fields ) ? $fields : array() );

	// Both keys count as a claim on the trial: the Trials extension sets
	// trial_end, the Coupons extension sets trial_period_days for a delay coupon,
	// and Stripe rejects a request carrying trial_end alongside it.
	$trial_claimed = isset( $update_args['trial_end'] ) || isset( $update_args['trial_period_days'] );

	if ( isset( $existing_sub->status ) && 'trialing' === $existing_sub->status && ! $trial_claimed ) {
		$update_args['trial_end'] = 'now';
	}

	// If the sub was set to cancel, clear that so the plan switch doesn't
	// inherit the cancellation intent. The two fields can't be sent together,
	// and clearing cancel_at_period_end also clears the cancel_at Stripe
	// derived from it, so only unset cancel_at when it was set on its own.
	if ( ! empty( $existing_sub->cancel_at_period_end ) ) {
		$update_args['cancel_at_period_end'] = false;
	} elseif ( ! empty( $existing_sub->cancel_at ) ) {
		$update_args['cancel_at'] = '';
	}

	// Set after the filter so the invoice is always available to read back.
	$update_args['expand'] = array( 'latest_invoice.payment_intent' );

	return $update_args;
}

/**
 * Pull the invoice a plan switch generated off the updated subscription.
 *
 * A trialing subscription already carries a zero-amount invoice, so the invoice
 * id is compared against the pre-update one: if the switch didn't generate a
 * new invoice there is nothing to record.
 *
 * @since 5.2.0
 *
 * @param object $sub              Updated Stripe Subscription, latest_invoice expanded.
 * @param string $previous_invoice Invoice id the subscription carried before the switch.
 * @return object|null
 */
function leaky_paywall_get_stripe_switch_invoice( $sub, $previous_invoice = '' ) {

	$invoice = isset( $sub->latest_invoice ) ? $sub->latest_invoice : null;

	if ( ! is_object( $invoice ) || ! isset( $invoice->id ) ) {
		return null;
	}

	if ( $previous_invoice && $invoice->id === $previous_invoice ) {
		return null;
	}

	return $invoice;
}

/**
 * Record what Stripe actually invoiced for a plan switch on the pending
 * registration, so the transaction reflects the real invoice rather than the
 * level's list price.
 *
 * A switch is completed by the registration form rather than by a PaymentIntent
 * confirmed in the browser, so without this the transaction is written from the
 * level price with no gateway transaction id: a full-price payment on the
 * subscriber's record that never happened in Stripe.
 *
 * @since 5.2.0
 *
 * Also flags the registration as a level change so the transaction is labelled
 * as one instead of an initial subscription payment.
 *
 * @param object|null $invoice Invoice the switch generated, null if it made none.
 * @param string      $email   Registering email address.
 * @return void
 */
function leaky_paywall_store_stripe_switch_payment( $invoice, $email ) {

	$incomplete_id = leaky_paywall_get_incomplete_user_from_email( $email );

	if ( ! $incomplete_id ) {
		return;
	}

	// Recorded even when the switch generated no invoice, so the transaction is
	// still labelled a level change rather than an initial payment.
	update_post_meta( $incomplete_id, '_stripe_level_change', 1 );

	if ( ! is_object( $invoice ) ) {
		return;
	}

	// amount_paid is zero while an invoice is still open (off-session charge
	// needing authentication, or a declined card), so fall back to what is owed
	// rather than recording a free upgrade.
	$amount = ! empty( $invoice->amount_paid )
		? $invoice->amount_paid
		: ( isset( $invoice->amount_due ) ? $invoice->amount_due : 0 );

	update_post_meta( $incomplete_id, '_stripe_amount_paid', number_format( $amount / 100, 2, '.', '' ) );

	$intent_id = leaky_paywall_get_stripe_invoice_payment_intent_id( $invoice );

	if ( $intent_id ) {
		update_post_meta( $incomplete_id, '_stripe_switch_txn_id', $intent_id );
	}
}

/**
 * Read the PaymentIntent id off an invoice, expanded or not.
 *
 * @since 5.2.0
 *
 * @param object $invoice Stripe Invoice.
 * @return string
 */
function leaky_paywall_get_stripe_invoice_payment_intent_id( $invoice ) {

	if ( ! isset( $invoice->payment_intent ) ) {
		return '';
	}

	if ( is_object( $invoice->payment_intent ) ) {
		return isset( $invoice->payment_intent->id ) ? $invoice->payment_intent->id : '';
	}

	return is_string( $invoice->payment_intent ) ? $invoice->payment_intent : '';
}

/**
 * Client secret for an incomplete subscription's first payment, if it can still be confirmed.
 *
 * @since 5.2.1
 *
 * @param string               $subscription_id Stripe Subscription id.
 * @param \Stripe\StripeClient $stripe          Initialized Stripe client.
 * @return string Empty when the payment can no longer be confirmed or the lookup fails.
 */
function leaky_paywall_get_stripe_incomplete_subscription_client_secret( $subscription_id, $stripe ) {

	try {
		$subscription = $stripe->subscriptions->retrieve(
			$subscription_id,
			array( 'expand' => array( 'latest_invoice.payment_intent' ) ),
			leaky_paywall_get_stripe_connect_params()
		);
	} catch ( \Throwable $th ) {
		leaky_paywall_log_error( $th->getMessage(), 'stripe subscription - could not retrieve incomplete subscription ' . $subscription_id );
		return '';
	}

	$intent = isset( $subscription->latest_invoice->payment_intent ) ? $subscription->latest_invoice->payment_intent : null;

	if ( 'incomplete' !== $subscription->status || ! is_object( $intent ) || empty( $intent->client_secret ) ) {
		return '';
	}

	$confirmable_statuses = array( 'requires_payment_method', 'requires_confirmation', 'requires_action' );

	return in_array( $intent->status, $confirmable_statuses, true ) ? $intent->client_secret : '';
}

/**
 * Whether a recurring signup's subscription has been paid for, or is being paid.
 *
 * Confirmed when the customer has an active or trialing subscription, or an
 * incomplete one whose first payment succeeded or is in flight (ACH), so trials,
 * full-discount coupons, plan switches and in-flight ACH payments are activated
 * as before. Unpaid first invoices and delinquent (past_due, unpaid) earlier
 * subscriptions do not count. A failed lookup is treated as confirmed.
 *
 * Matched on status rather than price, because the Coupons extension swaps the
 * price the subscription is created with.
 *
 * @since 5.2.1
 *
 * @param string $customer_id Stripe Customer id.
 * @param int    $since       Ignore subscriptions created before this Unix time.
 * @return bool
 */
function leaky_paywall_stripe_customer_has_confirmed_subscription( $customer_id, $since = 0 ) {

	if ( ! $customer_id ) {
		return true;
	}

	$stripe = leaky_paywall_initialize_stripe_api();

	try {
		$subscriptions = $stripe->subscriptions->all(
			array(
				'customer' => $customer_id,
				'limit'    => 10,
				'expand'   => array( 'data.latest_invoice.payment_intent' ),
			),
			leaky_paywall_get_stripe_connect_params()
		);
	} catch ( \Throwable $th ) {
		leaky_paywall_log_error( $th->getMessage(), 'stripe signup - subscription status check failed for ' . $customer_id );
		return true;
	}

	if ( empty( $subscriptions->data ) ) {
		return false;
	}

	$confirmed_statuses = array( 'succeeded', 'processing', 'requires_capture' );

	foreach ( $subscriptions->data as $subscription ) {

		// A subscription from before this signup started can't be its payment.
		// A reader with one already active, signing up again where no plan
		// switch happens (automatic tax), had the old one vouch for the new
		// one and got the new level unpaid.
		if ( $since && isset( $subscription->created ) && $subscription->created < $since ) {
			continue;
		}

		if ( in_array( $subscription->status, array( 'active', 'trialing' ), true ) ) {
			return true;
		}

		// A delinquent subscription is an earlier one that stopped being paid,
		// not this signup's. Counting it let a lapsed reader's resubscribe through
		// unpaid.
		if ( 'incomplete' !== $subscription->status ) {
			continue;
		}

		// ACH leaves the subscription incomplete while the payment is processing,
		// and a confirmed card can land here before Stripe flips it to active.
		$intent = isset( $subscription->latest_invoice->payment_intent ) ? $subscription->latest_invoice->payment_intent : null;

		if ( is_object( $intent ) && in_array( $intent->status, $confirmed_statuses, true ) ) {
			return true;
		}
	}

	// Only unpaid first invoices or delinquent subscriptions left.
	return false;
}

/**
 * Whether the subscription created for one signup has been paid, or is being paid.
 *
 * The same test as leaky_paywall_stripe_customer_has_confirmed_subscription(),
 * applied to the one subscription this signup made rather than to anything the
 * customer holds. A failed lookup is treated as confirmed, as there.
 *
 * @since 5.3.1
 *
 * @param string $subscription_id Stripe Subscription id recorded for the signup.
 * @param string $customer_id     Stripe Customer the signup belongs to.
 * @return bool
 */
function leaky_paywall_stripe_signup_subscription_is_confirmed( $subscription_id, $customer_id ) {

	$stripe = leaky_paywall_initialize_stripe_api();

	try {
		$subscription = $stripe->subscriptions->retrieve(
			$subscription_id,
			array( 'expand' => array( 'latest_invoice.payment_intent' ) ),
			leaky_paywall_get_stripe_connect_params()
		);
	} catch ( \Throwable $th ) {
		leaky_paywall_log_error( $th->getMessage(), 'stripe signup - subscription status check failed for ' . $subscription_id );
		return true;
	}

	// Recorded server side, but never accept another customer's subscription.
	if ( empty( $subscription->customer ) || $subscription->customer !== $customer_id ) {
		return false;
	}

	if ( in_array( $subscription->status, array( 'active', 'trialing' ), true ) ) {
		return true;
	}

	if ( 'incomplete' !== $subscription->status ) {
		return false;
	}

	$intent = isset( $subscription->latest_invoice->payment_intent ) ? $subscription->latest_invoice->payment_intent : null;

	return is_object( $intent ) && in_array( $intent->status, array( 'succeeded', 'processing', 'requires_capture' ), true );
}

/**
 * Record which Stripe subscription a signup created, on its pending registration.
 *
 * The form is checked against this subscription when it is submitted, so
 * another subscription the customer already holds can't stand in for it.
 *
 * @since 5.3.1
 *
 * @param int    $incomplete_id   Incomplete user (pending registration) id.
 * @param string $subscription_id Stripe Subscription id.
 */
function leaky_paywall_stripe_remember_signup_subscription( $incomplete_id, $subscription_id ) {

	if ( ! $incomplete_id || ! $subscription_id ) {
		return;
	}

	update_post_meta( $incomplete_id, '_stripe_subscription_id', $subscription_id );
}

/**
 * Find the pending registration for a Stripe customer.
 *
 * For the automatic tax step, which posts the customer but not the email.
 *
 * @since 5.3.1
 *
 * @param string $customer_id Stripe Customer id.
 * @return int Incomplete user id, or 0.
 */
function leaky_paywall_get_incomplete_user_from_customer( $customer_id ) {

	if ( ! $customer_id ) {
		return 0;
	}

	$incompletes = get_posts(
		array(
			'post_type'      => 'lp_incomplete_user',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'date_query'     => array(
				array( 'after' => (int) apply_filters( 'leaky_paywall_incomplete_user_max_age_hours', 24 * 14 ) . ' hours ago' ),
			),
			'meta_key'       => '_customer_id',
			'meta_value'     => $customer_id,
		)
	);

	return ! empty( $incompletes ) ? (int) $incompletes[0] : 0;
}

/**
 * Whether a Stripe customer belongs to a signup in progress on this site.
 *
 * Step one records the customer it creates or reuses on the pending
 * registration, so a customer with no recent one isn't anybody's checkout.
 * The logged-in reader's own customer always counts.
 *
 * @since 5.3.2
 *
 * @param string $customer_id Stripe Customer id.
 * @return bool
 */
function leaky_paywall_stripe_customer_is_in_signup( $customer_id ) {

	if ( ! $customer_id ) {
		return false;
	}

	if ( is_user_logged_in() ) {
		$mode = leaky_paywall_get_current_mode();
		$site = leaky_paywall_get_current_site();
		$own  = get_user_meta( get_current_user_id(), '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true );

		if ( $own && $own === $customer_id ) {
			return true;
		}
	}

	return (bool) leaky_paywall_get_incomplete_user_from_customer( $customer_id );
}

/**
 * The client secret the payment form confirms for a new subscription.
 *
 * The first invoice's PaymentIntent, or, when nothing is due yet (a delayed
 * start), the SetupIntent that saves the card for later.
 *
 * @since 5.3.2
 *
 * @param object $subscription Stripe Subscription, latest_invoice.payment_intent and pending_setup_intent expanded.
 * @return string
 */
function leaky_paywall_stripe_subscription_client_secret( $subscription ) {

	if ( isset( $subscription->latest_invoice->payment_intent->client_secret ) ) {
		return $subscription->latest_invoice->payment_intent->client_secret;
	}

	if ( isset( $subscription->pending_setup_intent->client_secret ) ) {
		return $subscription->pending_setup_intent->client_secret;
	}

	return '';
}

/**
 * Whether a reader's subscription is one a new level should switch, not replace.
 *
 * The same rule leaky_paywall_create_stripe_subscription() applies: an unpaid
 * first attempt (incomplete) is not a plan, and a delinquent one is replaced by
 * a new subscription rather than switched onto the card that is failing.
 *
 * @since 5.3.2
 *
 * @param object $subscription Stripe Subscription.
 * @return bool
 */
function leaky_paywall_stripe_subscription_is_switchable( $subscription ) {

	if ( ! is_object( $subscription ) || in_array( $subscription->status, array( 'incomplete', 'incomplete_expired', 'canceled' ), true ) ) {
		return false;
	}

	return ! leaky_paywall_stripe_subscription_is_delinquent( $subscription );
}

/**
 * Whether buying a level switches the reader's existing subscription.
 *
 * On by default: a reader who already subscribes and picks another level has
 * that subscription moved to the new price. A site where one reader holds a
 * subscription per publication turns it off, and every purchase then starts
 * a subscription of its own.
 *
 * @since 5.3.2
 *
 * @param string     $customer_id Stripe Customer id.
 * @param string|int $level_id    Level being bought.
 * @return bool
 */
function leaky_paywall_stripe_switches_existing_subscription( $customer_id = '', $level_id = '' ) {

	/**
	 * Filters whether buying a level switches the reader's existing subscription.
	 *
	 * @since 5.3.2
	 *
	 * @param bool       $switch      True to switch it (default), false to add a new subscription.
	 * @param string     $customer_id Stripe Customer id.
	 * @param string|int $level_id    Level being bought.
	 */
	return (bool) apply_filters( 'leaky_paywall_stripe_switch_existing_subscription', true, $customer_id, $level_id );
}

/**
 * The subscription a customer's change of level should switch, if any.
 *
 * @since 5.3.2
 *
 * @param string     $customer_id Stripe Customer id.
 * @param string|int $level_id    Level being bought.
 * @return object|null Stripe Subscription, or null.
 */
function leaky_paywall_stripe_find_switchable_subscription( $customer_id, $level_id = '' ) {

	if ( ! $customer_id || ! leaky_paywall_stripe_switches_existing_subscription( $customer_id, $level_id ) ) {
		return null;
	}

	$stripe = leaky_paywall_initialize_stripe_api();

	try {
		$subscriptions = $stripe->subscriptions->all(
			array( 'customer' => $customer_id, 'limit' => 10 ),
			leaky_paywall_get_stripe_connect_params()
		);
	} catch ( \Throwable $th ) {
		leaky_paywall_log_error( $th->getMessage(), 'stripe subscription - could not list subscriptions for ' . $customer_id );
		return null;
	}

	foreach ( $subscriptions->data as $subscription ) {
		if ( leaky_paywall_stripe_subscription_is_switchable( $subscription ) ) {
			return $subscription;
		}
	}

	return null;
}

/**
 * Whether automatic tax can work out where a customer is from what Stripe holds.
 *
 * @since 5.3.2
 *
 * @param object $customer Stripe Customer.
 * @return bool
 */
function leaky_paywall_stripe_customer_has_tax_address( $customer ) {

	if ( ! is_object( $customer ) || empty( $customer->address ) || empty( $customer->address->country ) ) {
		return false;
	}

	return ! empty( $customer->address->postal_code ) || ! empty( $customer->address->line1 );
}

/**
 * Whether the site charges Stripe automatic tax at checkout.
 *
 * @since 5.3.2
 *
 * @return bool
 */
function leaky_paywall_stripe_automatic_tax_enabled() {

	$settings = get_leaky_paywall_settings();

	return 'on' === $settings['stripe_automatic_tax'] && 'on' === $settings['stripe_billing_address'];
}

/**
 * Find a confirmed one-time payment from this customer that no signup has used yet.
 *
 * For a paid one-time signup that posted no PaymentIntent id. The automatic tax
 * flow pays through an invoice created in step 2, so its form never carries the
 * id. The customer id comes from the stored registration, not the request.
 *
 * @since 5.2.1
 *
 * @param string $customer_id Stripe Customer id.
 * @return string PaymentIntent id, or '' when there is none or the lookup fails.
 */
function leaky_paywall_stripe_find_unused_one_time_payment( $customer_id ) {

	if ( ! $customer_id ) {
		return '';
	}

	$stripe = leaky_paywall_initialize_stripe_api();

	try {
		$intents = $stripe->paymentIntents->all(
			array(
				'customer' => $customer_id,
				'limit'    => 5,
				'created'  => array( 'gte' => time() - DAY_IN_SECONDS ),
			),
			leaky_paywall_get_stripe_connect_params()
		);
	} catch ( \Throwable $th ) {
		leaky_paywall_log_error( $th->getMessage(), 'stripe signup - one-time payment lookup failed for ' . $customer_id );
		return '';
	}

	$confirmed_statuses = array( 'succeeded', 'processing', 'requires_capture' );

	foreach ( $intents->data as $intent ) {

		if ( ! in_array( $intent->status, $confirmed_statuses, true ) ) {
			continue;
		}

		$used = get_posts(
			array(
				'post_type'      => 'lp_transaction',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array( 'key' => '_gateway_txn_id', 'value' => $intent->id ),
				),
			)
		);

		if ( empty( $used ) ) {
			return $intent->id;
		}
	}

	return '';
}

/**
 * Whether a Stripe subscription has stopped being paid.
 *
 * @since 5.2.1
 *
 * @param object $subscription Stripe Subscription.
 * @return bool
 */
function leaky_paywall_stripe_subscription_is_delinquent( $subscription ) {
	return isset( $subscription->status ) && in_array( $subscription->status, array( 'past_due', 'unpaid' ), true );
}

/**
 * Whether a customer has a live subscription other than the given one.
 *
 * The webhook resolves the subscriber from the Stripe customer, not the
 * subscription, so an event about one subscription can otherwise act on a
 * subscriber whose access comes from another.
 *
 * @since 5.2.1
 *
 * @param string $customer_id     Stripe Customer id.
 * @param string $subscription_id Subscription to leave out.
 * @param array  $statuses        Statuses that count as live.
 * @return bool True when one exists, or when Stripe cannot be reached.
 */
function leaky_paywall_stripe_customer_has_other_live_subscription( $customer_id, $subscription_id, $statuses = array( 'active', 'trialing' ) ) {

	$stripe = leaky_paywall_initialize_stripe_api();

	try {
		$customer_subscriptions = $stripe->subscriptions->all(
			array(
				'customer' => $customer_id,
				'status'   => 'all',
				'limit'    => 100,
			),
			leaky_paywall_get_stripe_connect_params()
		);
	} catch ( \Throwable $th ) {
		leaky_paywall_log_error( $th->getMessage(), 'lp stripe - error listing subscriptions for ' . $customer_id );
		return true;
	}

	foreach ( $customer_subscriptions->data as $customer_subscription ) {
		if ( $customer_subscription->id === $subscription_id ) {
			continue;
		}

		if ( in_array( $customer_subscription->status, $statuses, true ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Cancel the delinquent subscriptions a customer's paid resubscribe replaced.
 *
 * A lapsed reader who resubscribes gets a new subscription carrying the id of
 * the past_due one in lp_replaces_subscription metadata (see
 * leaky_paywall_create_stripe_subscription()). Once the new one is live the old
 * one is left with nothing to collect for, and would otherwise keep retrying
 * its open invoice and could charge the reader twice. Its open invoices are
 * voided and it is canceled.
 *
 * Safe to call repeatedly: only a replaced subscription that is still
 * delinquent is touched.
 *
 * @since 5.2.1
 *
 * @param string $customer_id Stripe Customer id.
 * @return void
 */
function leaky_paywall_stripe_retire_replaced_subscriptions( $customer_id ) {

	if ( ! $customer_id ) {
		return;
	}

	$stripe         = leaky_paywall_initialize_stripe_api();
	$connect_params = leaky_paywall_get_stripe_connect_params();

	try {
		$subscriptions = $stripe->subscriptions->all(
			array(
				'customer' => $customer_id,
				'limit'    => 10,
			),
			$connect_params
		);
	} catch ( \Throwable $th ) {
		leaky_paywall_log_error( $th->getMessage(), 'stripe subscription - could not list subscriptions to retire for ' . $customer_id );
		return;
	}

	foreach ( $subscriptions->data as $subscription ) {

		if ( ! in_array( $subscription->status, array( 'active', 'trialing' ), true ) ) {
			continue;
		}

		$replaced_id = isset( $subscription->metadata->lp_replaces_subscription ) ? $subscription->metadata->lp_replaces_subscription : '';

		if ( ! $replaced_id || $replaced_id === $subscription->id ) {
			continue;
		}

		try {
			$replaced = $stripe->subscriptions->retrieve( $replaced_id, array(), $connect_params );

			if ( $replaced->customer !== $customer_id || ! leaky_paywall_stripe_subscription_is_delinquent( $replaced ) ) {
				continue;
			}

			// Voided first so a retry can't land between the cancel and the void.
			$open_invoices = $stripe->invoices->all(
				array(
					'subscription' => $replaced_id,
					'status'       => 'open',
					'limit'        => 100,
				),
				$connect_params
			);

			foreach ( $open_invoices->data as $open_invoice ) {
				$stripe->invoices->voidInvoice( $open_invoice->id, array(), $connect_params );
			}

			$stripe->subscriptions->cancel( $replaced_id, array(), $connect_params );

			leaky_paywall_log( $replaced_id, 'stripe subscription - delinquent subscription retired, replaced by ' . $subscription->id );
		} catch ( \Throwable $th ) {
			leaky_paywall_log_error( $th->getMessage(), 'stripe subscription - could not retire replaced subscription ' . $replaced_id );
		}
	}
}

function leaky_paywall_create_stripe_subscription( $cu, $fields ) {

	$level_id          = $fields['level_id'];
	$level             = get_leaky_paywall_subscription_level($level_id);
	$customer_id       = $cu->id;
	$plan_id           = leaky_paywall_get_level_stripe_plan_id( $level_id );

	$stripe = leaky_paywall_initialize_stripe_api();

	do_action( 'leaky_paywall_before_create_stripe_subscription', $cu, $fields );

	$subscription_array = array(
		'customer' => $customer_id,
		'items'    => array(
			array(
				'price' => $plan_id,
			),
		),
		'payment_behavior' => 'default_incomplete',
		'payment_settings' => ['save_default_payment_method' => 'on_subscription'],
		'expand' => ['latest_invoice.payment_intent'],
	);

	// With automatic tax on, step one only gets here for a reader whose address
	// Stripe already holds, so the switch (or, if their subscription went away
	// meanwhile, the new subscription) is taxed like any other.
	$tax_args = leaky_paywall_stripe_automatic_tax_enabled() ? array( 'automatic_tax' => array( 'enabled' => true ) ) : array();
	$subscription_array = array_merge( $subscription_array, $tax_args );

	try {
		leaky_paywall_log('before get subs', 'stripe subscription for ' . $customer_id);
		leaky_paywall_log($cu, 'stripe subscription for ' . $customer_id);
		$customer_subscriptions = $stripe->subscriptions->all(array('limit' => '10', 'customer' => $customer_id), leaky_paywall_get_stripe_connect_params());
		leaky_paywall_log('after get subs', 'stripe subscription for ' . $customer_id);

		// An incomplete subscription never collected a payment, so it is not a
		// plan to switch. Treating one as a switch returned 'subscription_updated',
		// which submits the form without the card ever being confirmed: a visitor
		// who went back and resubmitted the first step was activated without
		// paying. Only paid-for subscriptions are switched. An abandoned attempt at
		// the same price is picked up again so the card form confirms that same
		// invoice; any other is left for Stripe to expire.
		//
		// A past_due or unpaid subscription is not switched either. The switch
		// invoice is charged off-session to the card that is already failing, the
		// form submits without the reader paying anything, and a lapsed reader got
		// their access back for free. They start a new subscription instead and pay
		// for it here; the delinquent one is recorded on it and retired once the
		// new one is paid (leaky_paywall_stripe_retire_replaced_subscriptions()), so
		// abandoning the form leaves their existing dunning untouched.
		//
		// With switching turned off, each level is a subscription of its own: no
		// subscription is switched, and only a delinquent one at this same price
		// counts as replaced. A lapsed subscription to another publication is
		// left to its own dunning rather than canceled once this one is paid.
		$switch_existing         = leaky_paywall_stripe_switches_existing_subscription( $customer_id, $level_id );
		$switchable_subscription = null;
		$incomplete_subscription = null;
		$replaced_subscription   = null;

		foreach ( $customer_subscriptions->data as $customer_subscription ) {
			if ( in_array( $customer_subscription->status, array( 'incomplete', 'incomplete_expired' ), true ) ) {
				$incomplete_price = isset( $customer_subscription->items->data[0]->price->id ) ? $customer_subscription->items->data[0]->price->id : '';
				if ( ! $incomplete_subscription && 'incomplete' === $customer_subscription->status && $incomplete_price === $plan_id ) {
					$incomplete_subscription = $customer_subscription;
				}
				continue;
			}

			if ( leaky_paywall_stripe_subscription_is_delinquent( $customer_subscription ) ) {
				$delinquent_price = isset( $customer_subscription->items->data[0]->price->id ) ? $customer_subscription->items->data[0]->price->id : '';
				if ( ! $replaced_subscription && ( $switch_existing || $delinquent_price === $plan_id ) ) {
					$replaced_subscription = $customer_subscription;
				}
				continue;
			}

			if ( $switch_existing && ! $switchable_subscription ) {
				$switchable_subscription = $customer_subscription;
			}
		}

		$subscriptions       = new stdClass();
		$subscriptions->data = $switchable_subscription ? array( $switchable_subscription ) : array();

		if ( empty( $subscriptions->data ) && $incomplete_subscription ) {
			$client_secret = leaky_paywall_get_stripe_incomplete_subscription_client_secret( $incomplete_subscription->id, $stripe );

			if ( $client_secret ) {
				leaky_paywall_log( $incomplete_subscription->id, 'stripe subscription - reusing incomplete subscription for ' . $customer_id );

				leaky_paywall_stripe_remember_signup_subscription( leaky_paywall_get_incomplete_user_from_customer( $customer_id ), $incomplete_subscription->id );

				// An attempt started before this release carries no replacement marker.
				// Not worth failing the signup over: without it the old subscription
				// is only left to its own dunning.
				if ( $replaced_subscription && empty( $incomplete_subscription->metadata->lp_replaces_subscription ) ) {
					try {
						$stripe->subscriptions->update(
							$incomplete_subscription->id,
							array( 'metadata' => array( 'lp_replaces_subscription' => $replaced_subscription->id ) ),
							leaky_paywall_get_stripe_connect_params()
						);
					} catch ( \Throwable $th ) {
						leaky_paywall_log_error( $th->getMessage(), 'stripe subscription - could not mark ' . $incomplete_subscription->id . ' as replacing ' . $replaced_subscription->id );
					}
				}

				return $client_secret;
			}
		}

		if (empty($subscriptions->data)) {
			leaky_paywall_log('empty sub data', 'stripe subscription for ' . $customer_id);

			if ( $replaced_subscription ) {
				$subscription_array['metadata']['lp_replaces_subscription'] = $replaced_subscription->id;
				leaky_paywall_log( $replaced_subscription->id, 'stripe subscription - delinquent subscription not switched, new subscription replaces it for ' . $customer_id );
			}

			$subscription = $stripe->subscriptions->create(apply_filters('leaky_paywall_stripe_subscription_args', $subscription_array, $level, $fields), leaky_paywall_get_stripe_connect_params() );

			leaky_paywall_stripe_remember_signup_subscription( leaky_paywall_get_incomplete_user_from_customer( $customer_id ), $subscription->id );
		} else {
			// Update existing subscription to new plan with immediate proration.
			foreach ( $subscriptions->data as $existing_sub ) {
				$update_args = leaky_paywall_get_stripe_subscription_switch_args( $existing_sub, $plan_id, $level, $tax_args, $fields );

				// Clearing a pending cancellation is a resubscribe, so restore access.
				if ( leaky_paywall_stripe_subscription_cancels( $existing_sub ) ) {
					$switching_user = get_user_by( 'email', $fields['email_address'] );
					if ( $switching_user ) {
						leaky_paywall_set_subscriber_status( $switching_user->ID, 'active', 'plan_switch' );
					}
				}

				// Unexpanded on the list response, so this is the invoice id.
				$previous_invoice = isset( $existing_sub->latest_invoice ) && is_string( $existing_sub->latest_invoice )
					? $existing_sub->latest_invoice
					: '';

				$sub = $stripe->subscriptions->update(
					$existing_sub->id,
					$update_args,
					leaky_paywall_get_stripe_connect_params()
				);

				$switch_invoice = leaky_paywall_get_stripe_switch_invoice( $sub, $previous_invoice );

				// Record what Stripe actually invoiced so the transaction isn't
				// written from the level's list price with no transaction id.
				leaky_paywall_store_stripe_switch_payment( $switch_invoice, $fields['email_address'] );

				// The switch invoice is charged off-session, so it can land
				// unpaid (declined card, or one that needs authentication). That
				// is the same position a failed renewal leaves a subscriber in,
				// so it is left to Stripe dunning and the invoice webhooks rather
				// than blocking the switch here. Logged because the transaction
				// records the amount owed, not an amount collected.
				if ( $switch_invoice && empty( $switch_invoice->amount_paid ) && ! empty( $switch_invoice->amount_due ) ) {
					leaky_paywall_log( $switch_invoice->id, 'stripe subscription - plan switch invoice not paid yet for ' . $customer_id );
				}

				do_action( 'leaky_paywall_after_update_stripe_subscription', $cu, $sub, $level );
			}

			return 'subscription_updated';
		}
	} catch (\Throwable $th) {
		leaky_paywall_log_error($th->getMessage(), 'stripe subscription - error 2');
		leaky_paywall_log($fields, 'stripe subscription form data error 2');
		return false;
	}

	if ( isset($subscription->latest_invoice->payment_intent->client_secret)) {
		return $subscription->latest_invoice->payment_intent->client_secret;
	}

	if (isset($subscription->pending_setup_intent->client_secret)) {
		return $subscription->pending_setup_intent->client_secret;
	}

	if ( isset( $subscription->pending_setup_intent)) {
		// get setup intent client secret
		$intent = $stripe->setupIntents->retrieve( $subscription->pending_setup_intent, [], leaky_paywall_get_stripe_connect_params() );
		return $intent->client_secret;
	}

}


/**
 * The Stripe price a recurring level is billed at.
 *
 * Worked out on the server from the level, the same way the registration form
 * renders its plan_id field. The posted plan_id is not trusted: the level came
 * from level_id and the price from plan_id with nothing checking they matched,
 * so a form that changed one without the other (a theme script switching the
 * level by country, or anyone editing the hidden field) bought one level at
 * another level's price.
 *
 * @since 5.3.1
 *
 * @param int|string $level_id The level id.
 * @return string Stripe price id, or '' for a free or one time level, or when no price could be found.
 */
function leaky_paywall_get_level_stripe_plan_id( $level_id ) {

	// Step one of the form needs it more than once, and each lookup is a Stripe request.
	static $plan_ids = array();

	$level = get_leaky_paywall_subscription_level( $level_id );

	if ( ! is_array( $level ) || ! isset( $level['recurring'] ) || 'on' !== $level['recurring'] || 0 == $level['price'] ) {
		return '';
	}

	$plan_args = array(
		'stripe_price' => number_format( (float) $level['price'], 2, '', '' ),
		'currency'     => leaky_paywall_get_currency(),
		'secret_key'   => leaky_paywall_get_stripe_secret_key(),
	);

	// Keyed on the price as well, since a coupon can change the level's price.
	$key = $level_id . ':' . $plan_args['stripe_price'] . ':' . $plan_args['currency'];

	if ( ! isset( $plan_ids[ $key ] ) ) {
		$stripe_plan      = leaky_paywall_get_stripe_plan( $level, $level_id, $plan_args );
		$plan_ids[ $key ] = is_object( $stripe_plan ) ? $stripe_plan->id : '';
	}

	return $plan_ids[ $key ];
}

/**
 * Get Stripe Plan
 *
 * Gets the stripe plan associated with the level, and creates one if it doesn't exist
 *
 * @since       4.0.0
 * @param       array $level - the Leaky Paywall level.
 * @param       int   $level_id - the Leaky Paywall level id.
 * @param       array $plan_args - the arguements for the plan.
 * @return      obj - Stripe Plan object
 */
function leaky_paywall_get_stripe_plan( $level, $level_id, $plan_args ) {

	$settings    = get_leaky_paywall_settings();
	$stripe_plan = false;
	$match       = false;

	if ( ! isset( $level['plan_id'] ) ) {
		$level['plan_id'] = array();
	}

	$stripe = leaky_paywall_initialize_stripe_api();

	if ( ! is_array( $level['plan_id'] ) ) {
		$plan_temp                                  = $level['plan_id'];
		$settings['levels'][ $level_id ]['plan_id'] = array( $plan_temp );
		update_leaky_paywall_settings( $settings );
	}

	if ( ! empty( $level['plan_id'] ) ) {

		$reversed_plans = array_reverse( $level['plan_id'] );

		foreach ( $reversed_plans as $plan_id ) {

			if ( !$plan_id ) {
				continue; // fixes null or whitespace error
			}

			// Cached ids from before this moved to the Prices API are legacy Plan ids
			// (custom, non-"price_" strings). Stripe's Prices API can retrieve one and
			// report matching amount/interval on request, but Subscriptions API rejects
			// it when used as items[].price ("You may only specify one of these
			// parameters: plan, price"). Skip straight to minting a real price instead
			// of reusing a legacy id that will look like a match forever.
			if ( 0 !== strpos( $plan_id, 'price_' ) ) {
				continue;
			}

			// We need to verify that the plan_id matches the level details, otherwise we need to update it.
			// Retrieved via the Prices API (not Plans) since every legacy plan has a
			// same-ID shadow price, and new plan_ids are created as prices below.
			try {
			//	$plan_params = apply_filters('leaky_paywall_stripe_plan_params', [], $level, $plan_args);
				$stripe_plan = $stripe->prices->retrieve($plan_id, [], leaky_paywall_get_stripe_connect_params() );
			} catch ( \Throwable $th ) {
				leaky_paywall_log_error($th->getMessage(), 'lp - error retrieving stripe plan for ' . $plan_id);
				$stripe_plan = false;
			}

			if (
				! is_object( $stripe_plan ) || // If we don't have a stripe plan.
				( // or the stripe plan doesn't match...
					$plan_args['stripe_price'] != $stripe_plan->unit_amount
					|| $level['interval'] != $stripe_plan->recurring->interval
					|| $level['interval_count'] != $stripe_plan->recurring->interval_count )
			) {
				// does not match.
			} else {
				$match = $stripe_plan; // this plan matches, so send it back.
				break;
			}
		}
	}

	if ( ! $match ) {
		$stripe_plan = leaky_paywall_create_stripe_plan( $level, $level_id, $plan_args );

		$settings['levels'][ $level_id ]['plan_id'][] = is_object( $stripe_plan ) ? $stripe_plan->id : false;
		update_leaky_paywall_settings( $settings );
	} else {
		$stripe_plan = $match;
	}

	return $stripe_plan;
}


/**
 * Create a stripe plan
 *
 * @since 4.9.3
 *
 * @param array   $level The level.
 * @param integer $level_id The level id.
 * @param array   $plan_args The plan details.
 */
function leaky_paywall_create_stripe_plan( $level, $level_id, $plan_args ) {

	$stripe = leaky_paywall_initialize_stripe_api();

	$time = time();

	// Created via the Prices API (not the legacy Plans API) so the resulting id is a
	// native price, matching what leaky_paywall_create_stripe_subscription() sends as
	// items[].price. A Plan-created id mixed into that call trips Stripe's "You may
	// only specify one of these parameters: plan, price" error. Prices don't take a
	// custom id, so the product name carries the timestamp for uniqueness instead.
	$args = array(
		'unit_amount'   => intval( $plan_args['stripe_price'] ),
		'currency'      => esc_js( $plan_args['currency'] ),
		'recurring'     => array(
			'interval'       => esc_js( $level['interval'] ),
			'interval_count' => esc_js( $level['interval_count'] ),
		),
		'product_data'  => array(
			'name' => esc_js( leaky_paywall_normalize_chars( $level['label'] ) ) . ' ' . $time,
		),
	);

	// $plan_params = apply_filters( 'leaky_paywall_stripe_plan_params', [], $level, $plan_args );

	$args = apply_filters( 'leaky_paywall_create_stripe_plan', $args, $level, $level_id );

	// Older Recurring Payments / Stripe Plan Fix builds hook that filter to
	// rewrite the legacy Plans arg 'name' into an inline 'product' array. The
	// Prices API rejects a request carrying both 'product' and the 'product_data'
	// core sends ("You may only specify one of these parameters: product,
	// product_data"), and a top-level 'name' is not a valid Prices arg. Core owns
	// product_data, so drop what those legacy filters leave behind.
	if ( isset( $args['product'] ) && is_array( $args['product'] ) && isset( $args['product_data'] ) ) {
		unset( $args['product'] );
	}
	unset( $args['name'] );

	try {
		$stripe_plan = $stripe->prices->create( $args, leaky_paywall_get_stripe_connect_params() );
		leaky_paywall_log( $args, 'lp create stripe plan success' );
	} catch ( \Throwable $th ) {
		leaky_paywall_log( $args, 'lp create stripe plan error' );
		leaky_paywall_log_error( $th->getMessage(), 'lp create stripe plan error' );
		$stripe_plan = false;
	}

	return $stripe_plan;
}

/**
 * Check if the status of a subscription is valid
 *
 * @since 4.10.3
 *
 * @param object $subscription The subscription object.
 */
function leaky_paywall_is_valid_stripe_subscription( $subscription ) {

	$valid_status = apply_filters( 'leaky_paywall_valid_stripe_subscription_status', array( 'active' ) );

	if ( in_array( $subscription->status, $valid_status ) ) {
		return true;
	}

	return false;
}

/**
 * Decide whether an invoice.payment_succeeded / invoice.paid webhook represents
 * a billing period the subscriber actually paid for, and so should activate
 * them and move their expiration date.
 *
 * Stripe fires these events for invoices where no money changed hands:
 *
 *   - A plan change (billing_reason "subscription_update") produces a proration
 *     invoice. It is a mid-cycle adjustment, not a new period. After a failed
 *     renewal Stripe credits the unused portion of the unpaid term, and that
 *     credit then covers the proration, so amount_paid is 0. The old handler
 *     activated the subscriber and pushed their expiration to
 *     current_period_end, so switching plans while a renewal was unpaid handed
 *     out a free paid term.
 *   - A renewal (billing_reason "subscription_cycle") can be covered entirely
 *     by an accumulated credit balance, so amount_paid is 0 while total > 0.
 *     That credit is legitimate when it came from a term the reader paid for
 *     (annual paid, then switched to monthly: Stripe credits the unused part
 *     and spends it on the monthly renewals). It is not legitimate when it
 *     came from switching plans while a renewal was unpaid. The two are told
 *     apart by whether the customer still has an unpaid (open or
 *     uncollectible) invoice: a credit-covered renewal counts as paid only
 *     when nothing is owed.
 *
 * A genuine free period (100%-off coupon) has total 0 and still passes, as does
 * a payment made outside Stripe (paid_out_of_band).
 *
 * @since 5.2.0
 *
 * @param object $invoice The Stripe invoice object from the webhook event.
 * @return bool True if the invoice should drive access; false if it was settled
 *              from credit balance / proration and should be ignored.
 */
function leaky_paywall_stripe_invoice_collected_payment( $invoice ) {

	$amount_paid      = isset( $invoice->amount_paid ) ? (int) $invoice->amount_paid : 0;
	$total            = isset( $invoice->total ) ? (int) $invoice->total : 0;
	$billing_reason   = isset( $invoice->billing_reason ) ? $invoice->billing_reason : '';
	$starting_balance = isset( $invoice->starting_balance ) ? (int) $invoice->starting_balance : 0;

	$collected = true;

	if ( $amount_paid > 0 || ! empty( $invoice->paid_out_of_band ) ) {
		$collected = true;
	} elseif ( 'subscription_update' === $billing_reason ) {
		// Plan-change proration that collected nothing: never a new paid period.
		$collected = false;
	} elseif ( $total > 0 && $starting_balance < 0 ) {
		// A billed period covered entirely by an existing credit balance rather
		// than a charge. Credit left over from a paid term is a real payment;
		// credit minted by a plan switch over an unpaid renewal is not, and
		// that case always leaves the unpaid invoice open or uncollectible.
		// A real free period (coupon) has total <= 0 and never gets here.
		$customer_id = isset( $invoice->customer ) ? $invoice->customer : '';
		if ( is_object( $customer_id ) ) {
			$customer_id = isset( $customer_id->id ) ? $customer_id->id : '';
		}

		$collected = 'subscription_cycle' === $billing_reason
			&& $customer_id
			&& ! leaky_paywall_stripe_customer_has_unpaid_invoice( $customer_id, isset( $invoice->id ) ? $invoice->id : '' );
	}

	return apply_filters( 'leaky_paywall_stripe_invoice_collected_payment', $collected, $invoice );
}

/**
 * Whether a Stripe customer has an invoice they still owe.
 *
 * Used to decide if a renewal paid from credit balance can be trusted: credit
 * created by switching plans over an unpaid renewal leaves that renewal's
 * invoice open (or uncollectible once Stripe gives up retrying).
 *
 * Fails closed: if Stripe can't be reached the customer is treated as owing,
 * so a credit-covered renewal does not extend access. The admin Stripe sync
 * still restores it on the next subscriber view.
 *
 * @since 5.3.6
 *
 * @param string $customer_id       Stripe customer id.
 * @param string $exclude_invoice_id Invoice to ignore (the one being processed).
 * @return bool True if an open or uncollectible invoice exists.
 */
function leaky_paywall_stripe_customer_has_unpaid_invoice( $customer_id, $exclude_invoice_id = '' ) {

	$stripe = leaky_paywall_initialize_stripe_api();

	if ( ! $stripe ) {
		return true;
	}

	foreach ( array( 'open', 'uncollectible' ) as $status ) {
		try {
			$invoices = $stripe->invoices->all(
				array(
					'customer' => $customer_id,
					'status'   => $status,
					'limit'    => 10,
				),
				leaky_paywall_get_stripe_connect_params()
			);
		} catch ( \Throwable $th ) {
			leaky_paywall_log_error( $th->getMessage(), 'lp stripe - error listing ' . $status . ' invoices for ' . $customer_id );
			return true;
		}

		foreach ( $invoices->data as $unpaid ) {
			if ( $unpaid->id !== $exclude_invoice_id ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Initialize a call to the Stripe API with Leaky Paywall App Info
 *
 * @since 4.15.4
 */
function leaky_paywall_initialize_stripe_api() {

	$secret_key = leaky_paywall_get_stripe_secret_key();

	if ( !$secret_key ) {
		return false;
	}

	$stripe = new \Stripe\StripeClient(leaky_paywall_get_stripe_secret_key());

	\Stripe\Stripe::setApiKey( leaky_paywall_get_stripe_secret_key() );
	\Stripe\Stripe::setApiVersion( LEAKY_PAYWALL_STRIPE_API_VERSION );
	\Stripe\Stripe::setAppInfo(
		'WordPress Leaky Paywall',
		LEAKY_PAYWALL_VERSION,
		esc_url( site_url() ),
		LEAKY_PAYWALL_STRIPE_PARTNER_ID
	);

	return $stripe;
}

/**
 * Get a stripe formatted price
 *
 * @since 4.16.2
 *
 * @param string $amount The amount.
 */
function leaky_paywall_get_stripe_amount( $amount ) {

	if ( in_array( strtoupper( leaky_paywall_get_currency() ), array( 'BIF', 'DJF', 'JPY', 'KRW', 'PYG', 'VND', 'XAF', 'XPF', 'CLP', 'GNF', 'KMF', 'MGA', 'RWF', 'VUV', 'XOF' ) ) ) {
		// Zero-Decimal Currencies.
		// https://support.stripe.com/questions/which-zero-decimal-currencies-does-stripe-support .
		$stripe_price = number_format( (float) $amount, '0', '', '' );
	} else {
		$stripe_price = number_format( (float) $amount, '2', '', '' ); // no decimals.
	}

	return $stripe_price;
}

/**
 * Attach the customer's IP to a Stripe args array via `metadata.customer_ip`.
 *
 * Applied at every PaymentIntent + Checkout Session creation site so the IP
 * lands on the Stripe object itself — visible in the Stripe Dashboard on
 * each transaction, returned in webhook payloads, available for chargeback
 * dispute evidence. Does not directly affect Stripe Radar (Radar gets its IP
 * signal from Stripe.js on the client side); this is for LP-side audit and
 * publisher-side operations.
 *
 * Preserves any existing `metadata` set upstream by callers or by filters
 * so this is safe to call anywhere in the arg-build pipeline. Only writes
 * when the LP core helper resolves a valid IP.
 *
 * @since 5.x
 *
 * @param array $args Stripe API args (paymentIntents->create, checkout->sessions->create, etc.).
 * @return array The args with `metadata.customer_ip` added when detectable.
 */
function leaky_paywall_add_customer_ip_to_stripe_metadata( array $args ) {

	if ( ! function_exists( 'leaky_paywall_get_customer_ip' ) ) {
		return $args;
	}

	$ip = leaky_paywall_get_customer_ip();
	if ( ! $ip ) {
		return $args;
	}

	if ( ! isset( $args['metadata'] ) || ! is_array( $args['metadata'] ) ) {
		$args['metadata'] = array();
	}

	$args['metadata']['customer_ip'] = $ip;

	return $args;
}

/**
 * Record the amount a signup PaymentIntent was created for, in its metadata.
 *
 * Access for a one-time level is granted from the PaymentIntent, so its amount
 * must be the one LP set. Any code holding the secret key can update a
 * PaymentIntent's amount after it is made, and an extension endpoint that did
 * so for a visitor sold a $55 level for $2.20. Call this last, after the
 * args filters, so coupons and other extensions that set the price are
 * included. leaky_paywall_payment_intent_amount_changed() compares against it.
 *
 * @since 5.3.11
 *
 * @param array $args Args for paymentIntents->create.
 * @return array The args with `metadata.lp_amount` added.
 */
function leaky_paywall_stamp_payment_intent_amount( array $args ) {

	if ( ! isset( $args['amount'] ) ) {
		return $args;
	}

	if ( ! isset( $args['metadata'] ) || ! is_array( $args['metadata'] ) ) {
		$args['metadata'] = array();
	}

	$args['metadata']['lp_amount'] = (string) (int) $args['amount'];

	return $args;
}

/**
 * The amount LP recorded on a PaymentIntent when it created it.
 *
 * Read as a property: a PaymentIntent from the API is a StripeObject, but one
 * from a webhook event is a plain object, and only the first can be read as
 * an array.
 *
 * @since 5.3.11
 *
 * @param object $pi Stripe PaymentIntent.
 * @return string The recorded amount, or '' when none was recorded.
 */
function leaky_paywall_payment_intent_recorded_amount( $pi ) {

	if ( ! is_object( $pi ) || ! isset( $pi->metadata ) || ! is_object( $pi->metadata ) || ! isset( $pi->metadata->lp_amount ) ) {
		return '';
	}

	return (string) $pi->metadata->lp_amount;
}

/**
 * Whether a PaymentIntent's amount differs from the one LP created it for.
 *
 * PaymentIntents made before 5.3.11, or by an extension or an invoice, carry
 * no recorded amount and are not checked.
 *
 * @since 5.3.11
 *
 * @param object $pi Stripe PaymentIntent.
 * @return bool True when an amount was recorded and the PaymentIntent no longer matches it.
 */
function leaky_paywall_payment_intent_amount_changed( $pi ) {

	$recorded = leaky_paywall_payment_intent_recorded_amount( $pi );

	if ( '' === $recorded || ! ctype_digit( $recorded ) ) {
		return false;
	}

	return (int) $pi->amount !== (int) $recorded;
}


/**
 * Whether a Stripe subscription is set to cancel, by either field Stripe uses.
 *
 * The customer portal and API can schedule a cancel with `cancel_at` (a
 * timestamp) while leaving `cancel_at_period_end` false, so checking only the
 * boolean misses those cancels.
 *
 * @param object $subscription Stripe Subscription.
 * @return bool
 */
function leaky_paywall_stripe_subscription_cancels( $subscription ) {
	return ! empty( $subscription->cancel_at_period_end ) || ! empty( $subscription->cancel_at );
}

/**
 * The LP status for a subscriber whose Stripe subscription is trialing.
 *
 * Stripe reports any subscription with a trial_end as trialing, including a
 * paid subscription whose billing date was moved with trial_end. Only a
 * subscriber on a level with trials enabled (Trials extension) is a real
 * trial. Everyone else is a paying subscriber and stays active.
 *
 * @param WP_User $user Subscriber.
 * @return string 'trial' or 'active'.
 */
function leaky_paywall_stripe_trialing_status( $user ) {

	$status = 'active';

	if ( function_exists( 'leaky_paywall_trials_is_enabled' ) ) {
		$level_id = lp_get_subscriber_meta( 'level_id', $user );
		$level    = ( '' !== $level_id && false !== $level_id ) ? get_leaky_paywall_subscription_level( $level_id ) : false;

		if ( is_array( $level ) && leaky_paywall_trials_is_enabled( $level ) ) {
			$status = 'trial';
		}
	}

	return $status;
}

/**
 * The timestamp a canceled Stripe subscription is paid through, or 0 for none.
 *
 * A canceled subscription keeps access until current_period_end only when the
 * subscriber chose to cancel AND that period was actually paid for. Stripe
 * leaves current_period_end on the next billing period even when its invoice
 * was never paid, so a voluntary cancel of a past_due subscription (a failed
 * renewal, or a migration schedule that restarted a canceled reader) would
 * otherwise grant up to a year of free access.
 *
 * @param object $subscription Stripe Subscription (latest_invoice may be an id or expanded).
 * @return int Unix timestamp, or 0 when access should end now.
 */
function leaky_paywall_stripe_canceled_paid_through( $subscription ) {
	$period_end = ! empty( $subscription->current_period_end ) ? (int) $subscription->current_period_end : 0;

	if ( ! $period_end || $period_end <= time() ) {
		return 0;
	}

	$voluntary = leaky_paywall_stripe_subscription_cancels( $subscription )
		|| ( isset( $subscription->cancellation_details->reason ) && 'cancellation_requested' === $subscription->cancellation_details->reason );

	if ( ! $voluntary ) {
		return 0;
	}

	$invoice = isset( $subscription->latest_invoice ) ? $subscription->latest_invoice : null;

	if ( empty( $invoice ) ) {
		return 0;
	}

	if ( is_string( $invoice ) ) {
		try {
			$stripe  = leaky_paywall_initialize_stripe_api();
			$invoice = $stripe->invoices->retrieve( $invoice, [], leaky_paywall_get_stripe_connect_params() );
		} catch ( \Throwable $th ) {
			// Can't confirm payment. Keep the pre-check behavior rather than cut
			// off a subscriber who may well have paid.
			leaky_paywall_log_error( $th->getMessage(), 'lp stripe - could not retrieve latest invoice for canceled subscription ' . $subscription->id );
			return $period_end;
		}
	}

	if ( ! isset( $invoice->status ) || 'paid' !== $invoice->status ) {
		return 0;
	}

	// A refunded invoice stays "paid", but the period wasn't paid for.
	return leaky_paywall_stripe_invoice_refunded( $invoice ) ? 0 : $period_end;
}

/**
 * Whether the payment for a Stripe invoice was fully refunded.
 *
 * A refund leaves the invoice "paid" and the subscription active, so only the
 * charge shows the money went back. A partial refund keeps access. An invoice
 * with no charge (covered by credit, or $0) was never refunded.
 *
 * @param object|string|null $invoice Stripe Invoice (charge may be an id or expanded), or its id.
 * @return bool
 */
function leaky_paywall_stripe_invoice_refunded( $invoice ) {
	if ( empty( $invoice ) ) {
		return false;
	}

	try {
		$stripe = leaky_paywall_initialize_stripe_api();

		if ( is_string( $invoice ) ) {
			$invoice = $stripe->invoices->retrieve( $invoice, array( 'expand' => array( 'charge' ) ), leaky_paywall_get_stripe_connect_params() );
		}

		$charge = isset( $invoice->charge ) ? $invoice->charge : null;

		if ( is_string( $charge ) && '' !== $charge ) {
			$charge = $stripe->charges->retrieve( $charge, [], leaky_paywall_get_stripe_connect_params() );
		}
	} catch ( \Throwable $th ) {
		// Can't tell. Treat it as not refunded rather than cut off a reader
		// who may well have paid.
		leaky_paywall_log_error( $th->getMessage(), 'lp stripe - could not check invoice refund' );
		return false;
	}

	return is_object( $charge ) && ! empty( $charge->refunded );
}

function leaky_paywall_sync_stripe_subscription( $user ) {

	// Allow the Stripe->LP sync to be suppressed. Needed during migrations or
	// bulk corrections where the Stripe subscriptions are temporarily in a
	// known-bad state (e.g. anchored to the wrong date, past_due after a mass
	// refund) and mirroring them back into LP would undo a deliberate LP-side
	// fix. Default false preserves existing behavior.
	if ( apply_filters( 'leaky_paywall_skip_stripe_sync', false, $user ) ) {
		return;
	}

	$mode     = leaky_paywall_get_current_mode();
	$site     = leaky_paywall_get_current_site();
	$subscriber_id = lp_get_subscriber_meta('subscriber_id', $user);

	if (!$subscriber_id) {
		return;
	}

	$stripe = leaky_paywall_initialize_stripe_api();

	try {
		$cus = $stripe->customers->retrieve( $subscriber_id, [], leaky_paywall_get_stripe_connect_params() );

		if ( !is_object( $cus ) ) {
			return;
		}

		// Prefer the meaningful subscription over "the most recently created."
		// A customer with cancel-and-resubscribe history can have a canceled
		// subscription created after their current active one — defaulting to
		// status=all + limit=1 was returning that stale canceled sub and flipping
		// the user to expired even though they're paying right now. Try active,
		// then trialing; only fall back to status=all if nothing's live.
		$subscriptions = null;
		foreach ( array( 'active', 'trialing' ) as $status_filter ) {
			$subscriptions = $stripe->subscriptions->all( array(
				'customer' => $cus->id,
				'limit'    => '1',
				'status'   => $status_filter,
				'expand'   => array( 'data.latest_invoice.charge' ),
			), leaky_paywall_get_stripe_connect_params() );

			if ( ! empty( $subscriptions->data ) ) {
				break;
			}
		}

		// No live subscription. Before falling back to status=all (which
		// would pick up a dead sub and flip the user to expired/deactivated),
		// check if the customer has a not_started SubscriptionSchedule queued
		// for a future date. If so, treat them as pending activation and
		// leave their LP meta alone — the schedule's first invoice will fire
		// the normal activation webhook when it starts. Otherwise a pushed-
		// schedule cohort (e.g. the Point Magazine 2026-07 migration where
		// SubscriptionSchedules were shifted to a later start date) gets
		// flipped back to deactivated every time an admin views their
		// subscriber page.
		if ( empty( $subscriptions->data ) ) {
			try {
				$schedules = $stripe->subscriptionSchedules->all(
					array( 'customer' => $cus->id, 'limit' => 10 ),
					leaky_paywall_get_stripe_connect_params()
				);
				foreach ( $schedules->data as $sched ) {
					if ( 'not_started' === $sched->status
						&& ! empty( $sched->phases[0]->start_date )
						&& (int) $sched->phases[0]->start_date > time() ) {
						return;
					}
				}
			} catch ( \Throwable $th ) {
				// Schedule check failed. Don't block sync silently — fall
				// through to the historical all-status path so behavior on
				// a Stripe hiccup matches pre-fix behavior.
				leaky_paywall_log_error( $th->getMessage(), 'lp stripe sync - schedule pre-check failed' );
			}

			// No pending schedule — historical fallback.
			$subscriptions = $stripe->subscriptions->all( array(
				'customer' => $cus->id,
				'limit'    => '1',
				'status'   => 'all',
				'expand'   => array( 'data.latest_invoice.charge' ),
			), leaky_paywall_get_stripe_connect_params() );
		}

		if ( empty( $subscriptions->data ) ) {
			return;
		}

		foreach ($subscriptions->data as $subscription) {

			// A refund leaves the subscription active, so this sync would put a
			// refunded reader back to active / pending_cancel on their next
			// account page view. The charge.refunded webhook deactivated them;
			// keep it that way.
			if ( 'active' === $subscription->status && leaky_paywall_stripe_invoice_refunded( isset( $subscription->latest_invoice ) ? $subscription->latest_invoice : null ) ) {
				leaky_paywall_set_subscriber_status( $user->ID, 'deactivated', 'stripe_sync' );
				continue;
			}

			$current_period_end = $subscription->current_period_end;
			$plan = isset( $subscription->plan->id ) ? $subscription->plan->id : '';

			// Only advance the expiration date for subscription statuses that
			// indicate a valid, paid billing cycle. Stripe advances
			// current_period_end when a renewal invoice is generated, even if
			// the charge fails — so past_due/unpaid subscriptions would otherwise
			// get their expiration pushed forward without a successful payment.
			$is_payment_valid = in_array( $subscription->status, array( 'active', 'trialing' ), true );

			// A subscription with collection paused stays "active" and Stripe
			// keeps rolling current_period_end forward, but nothing is charged.
			// Publishers pause collection to bill a reader by separate invoice
			// and set the LP expiration by hand; mirroring Stripe's date would
			// overwrite that on every subscriber page view.
			if ( ! empty( $subscription->pause_collection ) ) {
				$is_payment_valid = false;
			}

			if ( $current_period_end && $is_payment_valid ) {
				$expires = date_i18n('Y-m-d 23:59:59', $current_period_end);
				update_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, $expires);
			}

			if ( $plan ) {
				update_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_plan' . $site, $plan);
			}

			if ( $subscription->status == 'active' && leaky_paywall_stripe_subscription_cancels( $subscription ) ) {
				leaky_paywall_set_subscriber_status( $user->ID, 'pending_cancel', 'stripe_sync' );
			} elseif ( $subscription->status == 'active' ) {
				leaky_paywall_set_subscriber_status( $user->ID, 'active', 'stripe_sync' );
			} elseif ( $subscription->status == 'trialing' && leaky_paywall_stripe_subscription_cancels( $subscription ) ) {
				// Stripe keeps a canceled trial as trialing until the trial ends.
				leaky_paywall_set_subscriber_status( $user->ID, 'pending_cancel', 'stripe_sync' );
			} elseif ( $subscription->status == 'trialing' ) {
				leaky_paywall_set_subscriber_status( $user->ID, leaky_paywall_stripe_trialing_status( $user ), 'stripe_sync' );
			} elseif ( $subscription->status == 'canceled' ) {
				// Keep access to current_period_end only for a voluntary cancel of a
				// period that was actually paid. Stripe leaves current_period_end on
				// the NEXT billing cycle even when that renewal was never paid, and
				// trusting it gave subscribers up to a year of free access.
				$paid_through = leaky_paywall_stripe_canceled_paid_through( $subscription );

				$expires_key = '_issuem_leaky_paywall_' . $mode . '_expires' . $site;

				if ( $paid_through ) {
					leaky_paywall_set_subscriber_status( $user->ID, 'pending_cancel', 'stripe_sync' );
					update_user_meta( $user->ID, $expires_key, date_i18n( 'Y-m-d 23:59:59', $paid_through ) );
				} else {
					leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'stripe_sync' );
					// Clamp expires to NOW so a stale future date from an unpaid
					// renewal period doesn't keep granting access.
					$current_expires    = get_user_meta( $user->ID, $expires_key, true );
					$current_expires_ts = $current_expires ? strtotime( $current_expires ) : 0;
					if ( ! $current_expires_ts || $current_expires_ts > time() ) {
						update_user_meta( $user->ID, $expires_key, date_i18n( 'Y-m-d 23:59:59', time() ) );
					}
				}
			} elseif ( 'past_due' === $subscription->status ) {
				leaky_paywall_set_subscriber_status( $user->ID, 'past_due', 'stripe_sync' );
			} elseif ( in_array( $subscription->status, array( 'incomplete_expired', 'unpaid' ), true ) ) {
				leaky_paywall_set_subscriber_status( $user->ID, 'deactivated', 'stripe_sync' );
			}
		}

	} catch (\Throwable $th) {
		leaky_paywall_log_error($th->getMessage(), 'leaky paywall - stripe sync error');
		return;
	}
}


add_action( 'leaky_paywall_before_process_stripe_webhook', 'leaky_paywall_process_stripe_checkout_webhook' );
/**
* Process a Stripe Checkout successful webhook
*
* @since 4.18.0
*
* @param object stripe_event
*/
function leaky_paywall_process_stripe_checkout_webhook( $stripe_event ) {

	if ($stripe_event->type != 'checkout.session.completed') {
		return;
	}

	$stripe_object = $stripe_event->data->object;

	leaky_paywall_log( $stripe_object->customer, 'stripe checkout event customer' );

	// Dedup by checkout session ID. cs_xxx IDs are unique per checkout in
	// Stripe, so a prior transaction stamped with this session is a duplicate
	// webhook delivery (Stripe retries) or a re-submission of the same flow.
	$existing_transaction = get_posts( array(
		'post_type'      => 'lp_transaction',
		'posts_per_page' => 1,
		'post_status'    => 'publish',
		'meta_query'     => array(
			array( 'key' => '_gateway_txn_id', 'value' => $stripe_object->id ),
		),
	) );

	if ( ! empty( $existing_transaction ) ) {
		leaky_paywall_log( $stripe_object->id, 'stripe checkout - transaction already exists for session, skipping' );
		return;
	}

	$incomplete_id = leaky_paywall_get_incomplete_user_from_email($stripe_object->customer_details->email);

	if (!$incomplete_id) {
		leaky_paywall_log_error($stripe_object->customer, 'stripe checkout event no incomplete found');
		return;
	}

	// leaky_paywall_create_subscriber_from_incomplete_user( $email );


	$user_data = get_post_meta($incomplete_id, '_user_data', true);
	$field_data = get_post_meta($incomplete_id, '_field_data', true);

	// Clean up incomplete user immediately to prevent the redirect handler from racing.
	leaky_paywall_cleanup_incomplete_user($user_data['email']);

	$user = get_user_by('email', $user_data['email']);
	$level = get_leaky_paywall_subscription_level($user_data['level_id']);
	$plan_id = '';

	if ($user) {
		$existing_customer = true;
		$status = 'update';
	} else {
		$existing_customer = false;
		$status = 'new';
	}

	if (isset($level['recurring']) && 'on' == $level['recurring']) {

		$plan_args = array(
			'stripe_price'	=> $stripe_object->amount_total,
			'currency'		=> leaky_paywall_get_currency(),
			'secret_key'	=> leaky_paywall_get_stripe_secret_key()
		);

		$stripe_plan = leaky_paywall_get_stripe_plan($level, $user_data['level_id'], $plan_args);

		if ($stripe_plan) {
			$plan_id = $stripe_plan->id;
		}

	}

	$subscriber_data = array(
		'email' => $user_data['email'],
		'password' => isset( $user_data['password'] ) ? $user_data['password'] : '',
		'first_name'	=> $user_data['first_name'],
		'last_name'	=> $user_data['last_name'],
		'level_id'	=> $user_data['level_id'],
		'description' => $level['label'],
		'subscriber_id'	=> $stripe_object->customer,
		'payment_gateway_txn_id' => $stripe_object->id,
		'created'	=> gmdate('Y-m-d H:i:s'),
		'price'	=> $stripe_object->amount_total / 100,
		'plan'	=> $plan_id,
		'interval_count' => $level['interval_count'],
		'interval'	=> $level['interval'],
		'recurring'	=> false,
		'currency' => leaky_paywall_get_currency(),
		'new_user'	=> true,
		'payment_gateway'	=> 'stripe',
		'payment_status'	=> 'active',
		'site'	=> leaky_paywall_get_current_site(),
		'mode' => leaky_paywall_get_current_mode(),
	);

	if ( $existing_customer ) {
		$subscriber_data['need_new'] = false;
	} else {
		$subscriber_data['need_new'] = true;
	}

	if (apply_filters('leaky_paywall_use_alternative_subscriber_registration', false, $subscriber_data, $level)) {
		do_action('leaky_paywall_alternative_subscriber_registration', $subscriber_data, $level);
	} else {

		if ($existing_customer) {
			$user_id = leaky_paywall_update_subscriber(NULL, $user_data['email'], $stripe_object->customer, $subscriber_data);
		} else {
			$user_id = leaky_paywall_new_subscriber(NULL, $user_data['email'], $stripe_object->customer, $subscriber_data);
		}

		$subscriber_data['user_id'] = $user_id;

		$transaction = new LP_Transaction($subscriber_data);
		$transaction_id = $transaction->create();
		$subscriber_data['transaction_id'] = $transaction_id;

		update_post_meta( $transaction_id, '_field_data', $field_data );

		if (isset($field_data['lp_nag_loc'])) {
			update_post_meta($transaction_id, '_nag_location_id', $field_data['lp_nag_loc']);
		}

		do_action('leaky_paywall_after_stripe_checkout_completed', $subscriber_data);

		// Send email notifications
		leaky_paywall_email_subscription_status($user_id, $status, $subscriber_data);

	}

}

add_action( 'leaky_paywall_before_process_stripe_webhook', 'leaky_paywall_process_stripe_subscription_payment_element_webhook' );

/**
 * Webhook fallback for the Payment Element flow.
 *
 * Catches payment_intent.succeeded events when the browser-side redirect
 * handler didn't run — typically because the user paid with Stripe Link
 * (or another inline-completing method) and the JS confirmation callback
 * never reached the form.submit() that finalizes registration server-side,
 * or because the user closed the tab before being redirected back.
 */
function leaky_paywall_process_stripe_subscription_payment_element_webhook( $stripe_event ) {

	if ( 'payment_intent.succeeded' !== $stripe_event->type ) {
		return;
	}

	$pi     = $stripe_event->data->object;
	$stripe = leaky_paywall_initialize_stripe_api();

	// Give the browser's form POST a head start before finalizing here. With
	// Stripe Link the payment confirms inline and this webhook can arrive ~1s
	// before the browser submits the registration form. Without this delay the
	// data-poor webhook path wins the race (no $_POST = no shipping address or
	// form-driven custom fields), deletes the incomplete-user record, and the
	// browser POST then errors out in process_signup(). Letting the browser
	// finalize first means it captures the full form data, and finalize() below
	// then bails on its existing-transaction / incomplete-user checks. Mirrors
	// the sleep already used in the charge.succeeded / invoice.paid path.
	//
	// Skip the wait when this PaymentIntent has already been finalized (browser
	// path already done, or a webhook retry) so legitimate fallbacks and retries
	// aren't delayed.
	$already_finalized = get_posts( array(
		'post_type'      => 'lp_transaction',
		'posts_per_page' => 1,
		'fields'         => 'ids',
		'post_status'    => 'publish',
		'meta_query'     => array(
			array( 'key' => '_gateway_txn_id', 'value' => $pi->id ),
		),
	) );

	if ( empty( $already_finalized ) ) {
		$delay = (int) apply_filters( 'leaky_paywall_stripe_webhook_finalize_delay', 5, $pi );
		if ( $delay > 0 ) {
			sleep( $delay );
		}
	}

	leaky_paywall_finalize_subscription_from_payment_intent( $pi, $stripe, 'webhook' );
}

/**
 * Finalize a subscription from a successful Stripe Payment Intent.
 *
 * Shared by the browser redirect handler (leaky_paywall_maybe_process_payment_intent_redirect_url)
 * and the payment_intent.succeeded webhook handler. Either path can win the
 * race; the 60-second dedup at the top stops the loser from creating a
 * second transaction.
 *
 * Does NOT log the user in or redirect — the redirect handler does both
 * after this returns; the webhook handler does neither (no browser context).
 *
 * @param object $pi     Stripe PaymentIntent object (status must be 'succeeded').
 * @param object $stripe Initialized Stripe client.
 * @param string $source 'redirect' or 'webhook' — for logging only.
 * @return array|null    Subscriber + transaction info on success, null if the function bailed.
 */
function leaky_paywall_finalize_subscription_from_payment_intent( $pi, $stripe, $source ) {

	if ( ! isset( $pi->status ) || 'succeeded' !== $pi->status ) {
		return null;
	}

	if ( empty( $pi->customer ) ) {
		return null;
	}

	if ( leaky_paywall_payment_intent_amount_changed( $pi ) ) {
		leaky_paywall_log_error( $pi->id, "stripe {$source} - PI amount {$pi->amount} differs from the " . leaky_paywall_payment_intent_recorded_amount( $pi ) . " it was created for, not finalized" );
		return null;
	}

	// Bail if this PaymentIntent is for a subscription renewal. This function
	// runs initial-signup logic; if it fires for a renewal, an orphan
	// lp_incomplete_user record for the subscriber's email causes every
	// renewal to create a duplicate "Initial Subscription Payment" transaction
	// and send a new-subscriber admin email. Renewal PIs always have an
	// associated invoice with billing_reason=subscription_cycle.
	if ( ! empty( $pi->invoice ) ) {
		try {
			$invoice = $stripe->invoices->retrieve( $pi->invoice, [], leaky_paywall_get_stripe_connect_params() );
			if ( isset( $invoice->billing_reason ) && 'subscription_cycle' === $invoice->billing_reason ) {
				leaky_paywall_log( $pi->customer, "stripe {$source} - PI is a subscription_cycle renewal, skipping initial-signup finalize" );
				return null;
			}
		} catch ( \Throwable $th ) {
			leaky_paywall_log_error( $th->getMessage(), "stripe {$source} - could not retrieve invoice for renewal gate" );
		}
	}

	// Dedup by PaymentIntent ID. PI IDs are unique forever in Stripe, so any
	// prior transaction stamped with this PI is a duplicate finalize attempt
	// regardless of how much time has passed. Catches:
	//   - browser redirect + payment_intent.succeeded webhook racing
	//   - user re-submitting the form (same customer, same PI re-confirmed)
	//   - user reloading or back-buttoning the redirect URL
	$existing_transaction = get_posts( array(
		'post_type'      => 'lp_transaction',
		'posts_per_page' => 1,
		'post_status'    => 'publish',
		'meta_query'     => array(
			array( 'key' => '_gateway_txn_id', 'value' => $pi->id ),
		),
	) );

	if ( ! empty( $existing_transaction ) ) {
		leaky_paywall_log( $pi->id, "stripe {$source} - transaction already exists for PI, skipping" );
		return null;
	}

	try {
		$cu = $stripe->customers->retrieve( $pi->customer, [], leaky_paywall_get_stripe_connect_params() );
	} catch ( \Throwable $th ) {
		leaky_paywall_log_error( $th->getMessage(), "lp error - retrieving customer in {$source} flow" );
		return null;
	}

	if ( ! isset( $cu->email ) ) {
		return null;
	}

	$incomplete_id = leaky_paywall_get_incomplete_user_from_email( $cu->email );

	if ( ! $incomplete_id ) {
		// A recurring signup is finished by the form, which removes the pending
		// registration, and its transaction carries no PaymentIntent id for the
		// dedup above to match. The payment_intent.succeeded webhook that follows
		// lands here with nothing left to do, so only log an error when no
		// subscriber holds this Stripe customer either.
		if ( get_leaky_paywall_subscriber_by_subscriber_id( $pi->customer ) ) {
			leaky_paywall_log( $pi->customer, "stripe {$source} - signup already completed for {$cu->email}, nothing to finalize" );
			return null;
		}

		leaky_paywall_log_error( $pi->customer, "stripe {$source} - no incomplete user found for {$cu->email}" );
		return null;
	}

	$user_data  = get_post_meta( $incomplete_id, '_user_data', true );
	$field_data = get_post_meta( $incomplete_id, '_field_data', true );

	if ( empty( $user_data['email'] ) ) {
		leaky_paywall_log_error( $pi->customer, "stripe {$source} - incomplete user has no email" );
		return null;
	}

	// Single atomic claim, keyed on the PaymentIntent and shared with the
	// charge.succeeded / invoice.paid webhook path, so only one finalize runs
	// per payment regardless of which path wins the race.
	if ( ! leaky_paywall_claim_registration( $pi->id ) ) {
		leaky_paywall_log( $pi->id, "stripe {$source} - registration already claimed, skipping" );
		return null;
	}

	$user    = get_user_by( 'email', $user_data['email'] );
	$level      = get_leaky_paywall_subscription_level( $user_data['level_id'] );
	$plan_id    = '';
	$sub_status = '';

	$existing_customer = (bool) $user;
	$status            = $existing_customer ? 'update' : 'new';

	if ( isset( $level['recurring'] ) && 'on' === $level['recurring'] ) {
		try {
			$subscriptions = $stripe->subscriptions->all(
				array( 'customer' => $cu->id, 'limit' => '1' ),
				leaky_paywall_get_stripe_connect_params()
			);
			foreach ( $subscriptions->data as $subscription ) {
				$plan_id    = $subscription->plan->id;
				$sub_status = $subscription->status;
			}
		} catch ( \Throwable $th ) {
			// Non-fatal — proceed without plan_id.
		}
	}

	$subscriber_data = array(
		'email'                  => $user_data['email'],
		'password'               => isset( $user_data['password'] ) ? $user_data['password'] : '',
		'first_name'             => isset( $user_data['first_name'] ) ? $user_data['first_name'] : '',
		'last_name'              => isset( $user_data['last_name'] ) ? $user_data['last_name'] : '',
		'level_id'               => $user_data['level_id'],
		'description'            => isset( $level['label'] ) ? $level['label'] : '',
		'subscriber_id'          => $pi->customer,
		'payment_gateway_txn_id' => $pi->id,
		'created'                => gmdate( 'Y-m-d H:i:s' ),
		'price'                  => $pi->amount / 100,
		'plan'                   => $plan_id,
		'interval_count'         => isset( $level['interval_count'] ) ? $level['interval_count'] : 0,
		'interval'               => isset( $level['interval'] ) ? $level['interval'] : '',
		'recurring'              => false,
		'currency'               => leaky_paywall_get_currency(),
		'new_user'               => true,
		'payment_gateway'        => 'stripe',
		'payment_status'         => 'active',
		'site'                   => leaky_paywall_get_current_site(),
		'mode'                   => leaky_paywall_get_current_mode(),
		'need_new'               => ! $existing_customer,
	);

	if ( $existing_customer ) {
		$user_id = leaky_paywall_update_subscriber( null, $user_data['email'], $pi->customer, $subscriber_data );
	} else {
		$user_id = leaky_paywall_new_subscriber( null, $user_data['email'], $pi->customer, $subscriber_data );
	}

	// The incomplete user is only removed once the account exists. Removing it
	// first meant one refused account creation (a security plugin, the host)
	// consumed the registration: the reader had paid, no path could retry, and
	// nobody was told. The claim above still keeps the other paths out.
	if ( leaky_paywall_subscriber_account_failed( $user_id ) ) {
		leaky_paywall_release_registration_claim( $pi->id );
		leaky_paywall_notify_account_creation_failed( $user_data['email'], $user_id, $pi->customer, "stripe {$source}" );
		return null;
	}

	leaky_paywall_cleanup_incomplete_user( $cu->email );

	// A delayed trial with a setup fee pays on this PaymentIntent but its
	// subscription is trialing. Label it the way the account-page sync does.
	if ( 'trialing' === $sub_status ) {
		leaky_paywall_set_subscriber_status( $user_id, leaky_paywall_stripe_trialing_status( get_userdata( $user_id ) ), 'stripe_webhook' );
	}

	$subscriber_data['user_id'] = $user_id;

	$transaction    = new LP_Transaction( $subscriber_data );
	$transaction_id = $transaction->create();

	if ( ! $transaction_id ) {
		leaky_paywall_log_error( $pi->customer, "stripe {$source} - failed to create LP transaction" );
		return null;
	}

	$subscriber_data['transaction_id'] = $transaction_id;

	update_post_meta( $transaction_id, '_field_data', $field_data );

	if ( isset( $field_data['lp_nag_loc'] ) ) {
		update_post_meta( $transaction_id, '_nag_location_id', $field_data['lp_nag_loc'] );
	}

	leaky_paywall_email_subscription_status( $user_id, $status, $subscriber_data );

	do_action( 'leaky_paywall_after_process_registration', $subscriber_data );

	leaky_paywall_log( $pi->customer, "stripe {$source} - subscription finalized for {$user_data['email']}" );

	return array(
		'user_id'         => $user_id,
		'subscriber_data' => $subscriber_data,
		'field_data'      => $field_data,
		'status'          => $status,
		'transaction_id'  => $transaction_id,
	);
}

add_action( 'init', 'leaky_paywall_maybe_process_payment_intent_redirect_url' );

function leaky_paywall_maybe_process_payment_intent_redirect_url() {
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.

	if ( ! isset( $_GET['payment_intent'] ) ) {
		return;
	}

	$settings = get_leaky_paywall_settings();
	$pi_id    = sanitize_text_field( wp_unslash( $_GET['payment_intent'] ) );
	$stripe   = leaky_paywall_initialize_stripe_api();

	try {
		$pi = $stripe->paymentIntents->retrieve( $pi_id, [], leaky_paywall_get_stripe_connect_params() );
	} catch ( \Throwable $th ) {
		leaky_paywall_log_error( $th->getMessage(), 'lp error - retrieving payment intent from redirect url' );
		return;
	}

	$result = leaky_paywall_finalize_subscription_from_payment_intent( $pi, $stripe, 'redirect' );

	if ( ! $result ) {
		return;
	}

	// Browser-only tail: log the user in, clear paywall state, redirect them.
	$user_id         = $result['user_id'];
	$subscriber_data = $result['subscriber_data'];
	$transaction_id  = $result['transaction_id'];

	leaky_paywall_log_in_user( $user_id );

	$restrictions = new Leaky_Paywall_Restrictions();
	$restrictions->clear_cookie();

	if ( isset( $_COOKIE['lp_nag_loc'] ) ) {
		update_post_meta( $transaction_id, '_nag_location_id', absint( $_COOKIE['lp_nag_loc'] ) );
	}

	wp_safe_redirect( leaky_paywall_get_redirect_url( $settings, $subscriber_data ) );
	exit;
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended

function leaky_paywall_get_stripe_checkout_success_url() {

    $settings = get_leaky_paywall_settings();

	if ( ! empty( $settings['page_for_after_subscribe'] ) ) {
		$redirect_url = get_page_link( $settings['page_for_after_subscribe'] );
	} elseif ( ! empty( $settings['page_for_profile'] ) ) {
		$redirect_url = get_page_link( $settings['page_for_profile'] );
	} elseif ( ! empty( $settings['page_for_login'] ) ) {
		$redirect_url = get_page_link( $settings['page_for_login'] );
	} else {
		$redirect_url = home_url();
	}

	return apply_filters( 'leaky_paywall_stripe_checkout_success_url', $redirect_url );

}


add_action( 'init', 'leaky_paywall_maybe_generate_stripe_customer_portal' );

function leaky_paywall_maybe_generate_stripe_customer_portal() {

	if (

		! isset( $_POST['stripe_customer_portal_field'] )

		|| ! wp_verify_nonce( sanitize_key( $_POST['stripe_customer_portal_field'] ), 'stripe_customer_portal_submit' )

	) {

		return;

	}

	$mode     = leaky_paywall_get_current_mode();
	$site     = leaky_paywall_get_current_site();
	$settings = get_leaky_paywall_settings();
	$subscriber_id    = get_user_meta( get_current_user_id(), '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true );

	if ( !$subscriber_id ) {
		return;
	}

	$stripe = leaky_paywall_initialize_stripe_api();

	try {
		$session = $stripe->billingPortal->sessions->create([
			'customer' => $subscriber_id,
			'return_url' => get_page_link( $settings['page_for_profile'] ),
		], leaky_paywall_get_stripe_connect_params());
	} catch (\Throwable $th) {
		leaky_paywall_log_error($th->getMessage(), 'lp error - generate stripe customer portal session');
	}

	// Redirect to the customer portal.
	header("Location: " . $session->url);
	exit();

}

add_action('admin_init', 'leaky_paywall_connect_maybe_process_refresh');

function leaky_paywall_connect_maybe_process_refresh()
{
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.

	if (!isset($_GET['connect_refresh'])) {
		return;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ('true' == $_GET['connect_refresh']) {
		// Redirect to the payments tab so the admin can re-initiate Stripe Connect.
		wp_safe_redirect( admin_url( 'admin.php?page=leaky-paywall-settings&tab=payments' ) );
		exit;
	}
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended


add_action('admin_init', 'leaky_paywall_connect_maybe_process_return');

function leaky_paywall_connect_maybe_process_return()
{
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.

	if (!isset($_GET['connected_account_id'])) {
		return;
	}

	if (! is_user_logged_in()) {
		wp_safe_redirect(wp_login_url(admin_url()));
		exit;
	}

	if (! current_user_can(apply_filters('manage_leaky_paywall_settings', 'manage_options'))) {
		wp_die(esc_html__('Insufficient permissions.', 'leaky-paywall'), 403);
	}

	$incoming_state = isset($_GET['lp_connect_state']) ? sanitize_text_field(wp_unslash($_GET['lp_connect_state'])) : '';
	$stored_state = get_transient('lp_connect_state_' . get_current_user_id());

	if (empty($incoming_state) || empty($stored_state) || ! hash_equals($stored_state, $incoming_state)) {
		wp_die(esc_html__('Invalid or expired connect session.', 'leaky-paywall'), 400);
	}

	$settings = get_leaky_paywall_settings();
	$connected_account_id = sanitize_text_field(wp_unslash($_GET['connected_account_id']));

	if (! preg_match('/^acct_[A-Za-z0-9]+$/', $connected_account_id)) {
		wp_die(esc_html__('Invalid account id.', 'leaky-paywall'), 400);
	}

	// Never let Connect replace a publisher's own live keys, whatever link got
	// them here (a stale settings page, the setup wizard, a saved URL).
	if ( leaky_paywall_has_own_live_stripe_keys( $settings ) ) {
		delete_transient( 'lp_connect_state_' . get_current_user_id() );
		leaky_paywall_log_error( $connected_account_id, 'stripe connect refused - site already has its own live keys' );
		wp_safe_redirect( admin_url( 'admin.php?page=leaky-paywall-settings&tab=payments&lp_connect_refused=1' ) );
		exit;
	}

	$settings['connected_account_id'] = $connected_account_id;

	$onboarding_completed = true;

	if ( $onboarding_completed ) {

		$base_url = apply_filters( 'leaky_paywall_app_url', 'https://app.leakypaywall.com' );

		$lp_credentials_url = add_query_arg(
			array(
				'api_key'    => $settings['lp_app_api_key'],
				'account_id' => $connected_account_id,
			),
			$base_url . '/api/v1/connect/credentials'
		);

		$response = wp_remote_get(esc_url_raw($lp_credentials_url), ['timeout' => 15]);

		if (is_wp_error($response)) {
			wp_die(esc_html($response->get_error_message()), 502);
		}

		$code = wp_remote_retrieve_response_code($response);
		$body = wp_remote_retrieve_body($response);

		if ($code < 200 || $code >= 300 || empty($body)) {
			wp_die(esc_html__('Failed to retrieve credentials.', 'leaky-paywall'), 502);
		}

		$data = json_decode($body);

		if (! is_object($data)) {
			wp_die(esc_html__('Invalid credentials response.', 'leaky-paywall'), 502);
		}

		if ( isset( $data->public_key ) ) {
			$settings['live_publishable_key'] = $data->public_key;
			// Remember which keys Connect installed, so Disconnect can tell them
			// apart from the publisher's own.
			$settings['connect_publishable_key'] = $data->public_key;
		}

		if ( isset( $data->secret_key ) ) {
			$settings['live_secret_key'] = $data->secret_key;
		}

		$settings['test_mode'] = 'off';

		// Cache the display name so test mode can show it without a Stripe call —
		// test API keys can't access a live connected account.
		if ( ! empty( $settings['live_secret_key'] ) ) {
			try {
				$temp_client = new \Stripe\StripeClient( $settings['live_secret_key'] );
				$account     = $temp_client->accounts->retrieve( $connected_account_id );
				if ( isset( $account->settings->dashboard->display_name ) ) {
					$settings['connected_account_display_name'] = $account->settings->dashboard->display_name;
				}
			} catch ( \Throwable $th ) {
				leaky_paywall_log( $th->getMessage(), 'leaky paywall - could not cache connected account display name' );
			}
		}

		update_leaky_paywall_settings($settings);

		delete_transient('lp_connect_state_' . get_current_user_id());
	}

	wp_safe_redirect(admin_url('admin.php?page=leaky-paywall-settings&tab=payments'));
	exit;
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended

/**
 * Sync email change to Stripe customer.
 *
 * @since 5.0.1
 *
 * @param int    $user_id   WordPress user ID.
 * @param string $old_email The previous email address.
 * @param string $new_email The new email address.
 */
function leaky_paywall_stripe_sync_email_change( $user_id, $old_email, $new_email ) {

	$user = get_userdata( $user_id );

	if ( ! $user ) {
		return;
	}

	$mode = leaky_paywall_get_current_mode();
	$site = leaky_paywall_get_current_site();

	$gateway = get_user_meta( $user_id, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true );

	if ( false === stripos( $gateway, 'stripe' ) ) {
		return;
	}

	$customer_id = get_user_meta( $user_id, '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true );

	if ( empty( $customer_id ) ) {
		return;
	}

	try {
		$stripe = leaky_paywall_initialize_stripe_api();
		$stripe->customers->update(
			$customer_id,
			array( 'email' => $new_email ),
			leaky_paywall_get_stripe_connect_params()
		);
		leaky_paywall_log( $new_email, 'stripe email sync: updated customer ' . $customer_id );
	} catch ( \Exception $e ) {
		leaky_paywall_log_error( $e->getMessage(), 'stripe email sync: error for customer ' . $customer_id );
	}
}
add_action( 'leaky_paywall_subscriber_email_changed', 'leaky_paywall_stripe_sync_email_change', 10, 3 );

/**
 * Update billing address on both the Stripe customer and their default payment method.
 *
 * @param \Stripe\StripeClient $stripe
 * @param string               $customer_id  Stripe customer ID.
 * @param array                $billing      Keys: name, line1, line2, city, state, postal_code, country.
 */
function leaky_paywall_stripe_update_billing_address( $stripe, $customer_id, $billing ) {
	$address = array(
		'line1'       => $billing['line1'] ?? '',
		'line2'       => $billing['line2'] ?? '',
		'city'        => $billing['city'] ?? '',
		'state'       => $billing['state'] ?? '',
		'postal_code' => $billing['postal_code'] ?? '',
		'country'     => $billing['country'] ?? '',
	);
	$name = $billing['name'] ?? '';

	$update_args = array( 'address' => $address );
	if ( $name ) {
		$update_args['name'] = $name;
	}
	$stripe->customers->update( $customer_id, $update_args, leaky_paywall_get_stripe_connect_params() );

	// Also update the billing details on all payment methods attached to the customer.
	$billing_details = array( 'address' => $address );
	if ( $name ) {
		$billing_details['name'] = $name;
	}

	$payment_methods = $stripe->paymentMethods->all(
		array( 'customer' => $customer_id ),
		leaky_paywall_get_stripe_connect_params()
	);

	foreach ( $payment_methods->data as $pm ) {
		$stripe->paymentMethods->update(
			$pm->id,
			array( 'billing_details' => $billing_details ),
			leaky_paywall_get_stripe_connect_params()
		);
	}
}

/**
 * After registration, sync the billing address captured by Stripe's Address Element
 * to the Stripe customer record and to user meta.
 *
 * @param array $subscriber_data
 */
function leaky_paywall_stripe_sync_billing_address( $subscriber_data ) {
	$settings = get_leaky_paywall_settings();

	if ( 'on' !== $settings['stripe_billing_address'] ) {
		return;
	}

	if ( empty( $subscriber_data['payment_gateway'] ) || 'stripe' !== $subscriber_data['payment_gateway'] ) {
		return;
	}

	$customer_id = isset( $subscriber_data['subscriber_id'] ) ? $subscriber_data['subscriber_id'] : '';
	$user_id     = isset( $subscriber_data['user_id'] ) ? absint( $subscriber_data['user_id'] ) : 0;

	if ( empty( $customer_id ) || empty( $user_id ) ) {
		return;
	}

	$billing_name        = isset( $_POST['lp_billing_name'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$billing_line1       = isset( $_POST['lp_billing_line1'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_line1'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$billing_line2       = isset( $_POST['lp_billing_line2'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_line2'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$billing_city        = isset( $_POST['lp_billing_city'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_city'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$billing_state       = isset( $_POST['lp_billing_state'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$billing_postal_code = isset( $_POST['lp_billing_postal_code'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_postal_code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$billing_country     = isset( $_POST['lp_billing_country'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_country'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

	if ( empty( $billing_line1 ) && empty( $billing_postal_code ) ) {
		return;
	}

	$address = array(
		'line1'       => $billing_line1,
		'line2'       => $billing_line2,
		'city'        => $billing_city,
		'state'       => $billing_state,
		'postal_code' => $billing_postal_code,
		'country'     => $billing_country,
	);

	update_user_meta( $user_id, '_lp_billing_address', array_merge( array( 'name' => $billing_name ), $address ) );

	try {
		$stripe      = leaky_paywall_initialize_stripe_api();
		$update_args = array( 'address' => $address );
		if ( ! empty( $billing_name ) ) {
			$update_args['name'] = $billing_name;
		}
		$stripe->customers->update( $customer_id, $update_args, leaky_paywall_get_stripe_connect_params() );
		leaky_paywall_log( $customer_id, 'stripe billing address sync: updated customer' );
	} catch ( \Exception $e ) {
		leaky_paywall_log_error( $e->getMessage(), 'stripe billing address sync: error for customer ' . $customer_id );
	}
}
add_action( 'leaky_paywall_after_process_registration', 'leaky_paywall_stripe_sync_billing_address', 10, 1 );

/**
 * Capture Stripe Tax data on a transaction after it is created.
 *
 * Looks up the most recent invoice for the Stripe customer and stores
 * the tax and subtotal amounts on the transaction post meta.
 *
 * @since 5.1.0
 */
function leaky_paywall_stripe_capture_tax_on_transaction( $transaction_id, $user ) {
	$settings = get_leaky_paywall_settings();

	if ( 'on' !== $settings['stripe_automatic_tax'] ) {
		return;
	}

	$gateway = get_post_meta( $transaction_id, '_gateway', true );

	if ( ! in_array( $gateway, array( 'stripe', 'stripe_checkout' ), true ) ) {
		return;
	}

	$customer_id = get_post_meta( $transaction_id, '_subscriber_id', true );

	if ( empty( $customer_id ) ) {
		return;
	}

	$stripe = leaky_paywall_initialize_stripe_api();

	if ( ! $stripe ) {
		return;
	}

	try {
		$invoices = $stripe->invoices->all(
			array( 'customer' => $customer_id, 'limit' => 1 ),
			leaky_paywall_get_stripe_connect_params()
		);

		if ( ! empty( $invoices->data ) ) {
			$invoice = $invoices->data[0];

			if ( isset( $invoice->tax ) && $invoice->tax > 0 ) {
				update_post_meta( $transaction_id, '_tax_amount', $invoice->tax / 100 );
				update_post_meta( $transaction_id, '_subtotal', $invoice->subtotal / 100 );
			}
		}
	} catch ( \Exception $e ) {
		leaky_paywall_log_error( $e->getMessage(), 'stripe tax capture on transaction' );
	}
}
add_action( 'leaky_paywall_after_create_transaction', 'leaky_paywall_stripe_capture_tax_on_transaction', 10, 2 );

/**
 * AJAX handler for Stripe Tax preview via Invoice Preview API.
 *
 * @since 5.1.0
 */
function leaky_paywall_stripe_tax_preview() {
	check_ajax_referer( 'lp_tax_preview', 'nonce' );

	// Level ID 0 is a real level, so a missing ID is rejected rather than
	// read as 0.
	if ( ! isset( $_POST['level_id'] ) || '' === $_POST['level_id'] ) {
		wp_send_json_error( 'Invalid level.' );
	}

	$settings = get_leaky_paywall_settings();
	$level_id = absint( wp_unslash( $_POST['level_id'] ) );
	$level    = get_leaky_paywall_subscription_level( $level_id );

	if ( ! $level ) {
		wp_send_json_error( 'Invalid level.' );
	}

	$address = array();

	foreach ( array( 'line1', 'city', 'state', 'postal_code', 'country' ) as $field ) {
		$address[ $field ] = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
	}

	$stripe = leaky_paywall_initialize_stripe_api();

	if ( ! $stripe ) {
		wp_send_json_error( 'Stripe API could not be initialized.' );
	}

	$customer_id   = isset( $_POST['customer_id'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_id'] ) ) : '';
	$client_secret = '';
	$first_invoice = null;

	// The registration form, read the way step one reads it, so extensions
	// such as Coupons shape the subscription made here as they do one made
	// there. The level is the one this request is for, whatever the form says.
	$form_data = isset( $_POST['form_data'] ) ? wp_unslash( $_POST['form_data'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized below, after decoding.
	parse_str( (string) $form_data, $fields );
	$fields             = leaky_paywall_sanitize_registration_fields( $fields );
	$fields['level_id'] = (string) $level_id;

	// The customer id comes from the browser, and logged-out visitors can call
	// this, so anyone who had a customer's id could rewrite their billing
	// address and create subscriptions on them. Only a customer a signup in
	// progress is using, or the logged-in reader's own, is accepted.
	if ( ! empty( $customer_id ) && ! leaky_paywall_stripe_customer_is_in_signup( $customer_id ) ) {
		leaky_paywall_log_error( $customer_id, 'stripe tax preview - customer does not belong to a signup in progress' );
		wp_send_json_error( 'Invalid customer.' );
	}

	// Update the Stripe customer's address so automatic_tax can resolve their location
	// when the subscription or payment intent is created/confirmed.
	if ( ! empty( $customer_id ) ) {
		try {
			$customer = $stripe->customers->update(
				$customer_id,
				array( 'address' => $address ),
				leaky_paywall_get_stripe_connect_params()
			);
		} catch ( \Exception $e ) {
			leaky_paywall_log_error( $e->getMessage(), 'stripe tax preview: could not update customer address' );
			wp_send_json_error( 'Could not update billing address.' );
		}

		// A reader who already subscribes is switched, never given a second
		// subscription. The switch charges their card on file at once, so it
		// can't happen here, while they are still typing an address: show what
		// it will charge today, with tax and proration, create nothing, and
		// leave the switch to step one when they confirm.
		$switchable = ( isset( $level['recurring'] ) && 'on' === $level['recurring'] ) ? leaky_paywall_stripe_find_switchable_subscription( $customer_id, $level_id ) : null;

		if ( $switchable ) {
			try {
				$stripe_plan = leaky_paywall_get_stripe_plan(
					$level,
					$level_id,
					array(
						'stripe_price' => number_format( (float) $level['price'], 2, '', '' ),
						'currency'     => leaky_paywall_get_currency(),
						'secret_key'   => leaky_paywall_get_stripe_secret_key(),
					)
				);

				if ( ! $stripe_plan ) {
					wp_send_json_error( 'Could not retrieve Stripe plan.' );
				}

				// Run through the same filter as the switch itself, so a coupon's
				// price or delay shows here as it will be charged.
				$switch_args = apply_filters(
					'leaky_paywall_before_update_stripe_subscription_args',
					array(
						'items'              => array(
							array(
								'id'    => $switchable->items->data[0]->id,
								'price' => $stripe_plan->id,
							),
						),
						'proration_behavior' => 'always_invoice',
					),
					$level,
					$fields
				);

				$upcoming_args = array(
					'customer'                        => $customer_id,
					'subscription'                    => $switchable->id,
					'subscription_items'              => $switch_args['items'],
					'subscription_proration_behavior' => 'always_invoice',
					'automatic_tax'                   => array( 'enabled' => true ),
				);

				if ( ! empty( $switch_args['trial_end'] ) ) {
					$upcoming_args['subscription_trial_end'] = $switch_args['trial_end'];
				}

				$preview = $stripe->invoices->upcoming( $upcoming_args, leaky_paywall_get_stripe_connect_params() );

				wp_send_json_success(
					array(
						'subtotal' => $preview->subtotal,
						'tax'      => $preview->tax,
						'total'    => $preview->total,
						'currency' => strtoupper( $preview->currency ),
						'switch'   => true,
					)
				);
			} catch ( \Exception $e ) {
				leaky_paywall_log_error( $e->getMessage(), 'stripe tax preview: could not preview plan switch' );
				wp_send_json_error( $e->getMessage() );
			}
		}

		// Create the subscription now that the customer has an address.
		// Subscription creation was deferred from step 1 so automatic_tax can resolve the location.
		// Only create if one doesn't already exist (address may change multiple times).
		if ( isset( $level['recurring'] ) && 'on' === $level['recurring'] ) {
			$existing_subs = $stripe->subscriptions->all(
				array( 'customer' => $customer_id, 'status' => 'incomplete', 'limit' => 1 ),
				leaky_paywall_get_stripe_connect_params()
			);

			if ( empty( $existing_subs->data ) ) {
				try {
					$stripe_price = number_format( (float) $level['price'], 2, '', '' );
					$plan_args    = array(
						'stripe_price' => $stripe_price,
						'currency'     => leaky_paywall_get_currency(),
						'secret_key'   => leaky_paywall_get_stripe_secret_key(),
					);

					$stripe_plan = leaky_paywall_get_stripe_plan( $level, $level_id, $plan_args );

					if ( ! $stripe_plan ) {
						wp_send_json_error( 'Could not retrieve Stripe plan.' );
					}

					$subscription_args = array(
						'customer'         => $customer_id,
						'items'            => array( array( 'price' => $stripe_plan->id ) ),
						'automatic_tax'    => array( 'enabled' => true ),
						'payment_behavior' => 'default_incomplete',
						'payment_settings' => array( 'save_default_payment_method' => 'on_subscription' ),
						'expand'           => array( 'latest_invoice.payment_intent', 'pending_setup_intent' ),
					);

					// The hooks a subscription made at step one goes through, so a
					// coupon (a first payment credit, a discounted price, a delayed
					// start) and the Stripe Connect fee apply here too. Without them
					// every coupon was dropped once automatic tax was on.
					do_action( 'leaky_paywall_before_create_stripe_subscription', $customer, $fields );

					$subscription_args = apply_filters( 'leaky_paywall_stripe_subscription_args', $subscription_args, $level, $fields );

					// A lapsed reader resubscribing: mark the delinquent subscription so
					// it is retired once this one is paid, as in
					// leaky_paywall_create_stripe_subscription(). Otherwise it keeps
					// retrying its open invoice alongside the new subscription.
					$customer_subscriptions = $stripe->subscriptions->all(
						array( 'customer' => $customer_id, 'limit' => 10 ),
						leaky_paywall_get_stripe_connect_params()
					);

					foreach ( $customer_subscriptions->data as $customer_subscription ) {
						if ( leaky_paywall_stripe_subscription_is_delinquent( $customer_subscription ) ) {
							$subscription_args['metadata'] = array( 'lp_replaces_subscription' => $customer_subscription->id );
							break;
						}
					}

					$subscription = $stripe->subscriptions->create(
						$subscription_args,
						leaky_paywall_get_stripe_connect_params()
					);

					// A delayed start (a delay coupon or a trial) has nothing to pay
					// now, so the card is saved through the setup intent instead.
					$client_secret = leaky_paywall_stripe_subscription_client_secret( $subscription );
					$first_invoice = is_object( $subscription->latest_invoice ) ? $subscription->latest_invoice : null;

					leaky_paywall_stripe_remember_signup_subscription( leaky_paywall_get_incomplete_user_from_customer( $customer_id ), $subscription->id );
				} catch ( \Exception $e ) {
					leaky_paywall_log_error( $e->getMessage(), 'stripe tax preview: could not create subscription' );
					wp_send_json_error( 'Could not create subscription.' );
				}
			} else {
				// Subscription already exists — retrieve its client_secret for the payment form.
				$existing_sub = $stripe->subscriptions->retrieve(
					$existing_subs->data[0]->id,
					array( 'expand' => array( 'latest_invoice.payment_intent', 'pending_setup_intent' ) ),
					leaky_paywall_get_stripe_connect_params()
				);

				$client_secret = leaky_paywall_stripe_subscription_client_secret( $existing_sub );
				$first_invoice = is_object( $existing_sub->latest_invoice ) ? $existing_sub->latest_invoice : null;

				leaky_paywall_stripe_remember_signup_subscription( leaky_paywall_get_incomplete_user_from_customer( $customer_id ), $existing_sub->id );
			}
		}
	}

	try {
		$preview_args = array(
			'automatic_tax' => array( 'enabled' => true ),
		);

		if ( ! empty( $customer_id ) ) {
			$preview_args['customer'] = $customer_id;
		} else {
			$preview_args['customer_details'] = array(
				'address'    => $address,
				'tax_exempt' => 'none',
			);
		}

		if ( isset( $level['recurring'] ) && 'on' === $level['recurring'] ) {
			$stripe_price = number_format( (float) $level['price'], 2, '', '' );
			$plan_args    = array(
				'stripe_price' => $stripe_price,
				'currency'     => leaky_paywall_get_currency(),
				'secret_key'   => leaky_paywall_get_stripe_secret_key(),
			);

			$stripe_plan = leaky_paywall_get_stripe_plan( $level, $level_id, $plan_args );

			if ( ! $stripe_plan ) {
				wp_send_json_error( 'Could not retrieve Stripe plan.' );
			}

			$preview_args['subscription_items'] = array(
				array( 'price' => $stripe_plan->id, 'quantity' => 1 ),
			);
		} else {
			$stripe_price = number_format( (float) $level['price'], 2, '', '' );
			$currency     = leaky_paywall_get_currency();
			$tax_behavior = isset( $settings['stripe_tax_behavior'] ) ? $settings['stripe_tax_behavior'] : 'exclusive';

			$preview_args['invoice_items'] = array(
				array(
					'amount'       => (int) $stripe_price,
					'currency'     => $currency,
					'tax_behavior' => $tax_behavior,
					'description'  => $level['label'],
				),
			);
		}

		// Once the subscription exists its first invoice is what the reader pays,
		// coupon and tax included, so show that rather than a preview of the
		// level's list price.
		$preview = $first_invoice ? $first_invoice : $stripe->invoices->upcoming(
			$preview_args,
			leaky_paywall_get_stripe_connect_params()
		);

		// For non-recurring levels, create an invoice with automatic_tax so Stripe
		// records the tax breakdown. The invoice generates a payment intent we can confirm.
		// Only create if one doesn't already exist (address may change multiple times).
		if ( empty( $client_secret ) && ( ! isset( $level['recurring'] ) || 'on' !== $level['recurring'] ) && ! empty( $customer_id ) ) {

			// Check for an existing open/draft invoice for this customer.
			$existing_invoices = $stripe->invoices->all(
				array( 'customer' => $customer_id, 'status' => 'open', 'limit' => 1 ),
				leaky_paywall_get_stripe_connect_params()
			);

			if ( ! empty( $existing_invoices->data ) ) {
				// Invoice already exists — return its payment intent client_secret.
				$existing_invoice = $existing_invoices->data[0];
				if ( ! empty( $existing_invoice->payment_intent ) ) {
					$pi = $stripe->paymentIntents->retrieve(
						$existing_invoice->payment_intent,
						[],
						leaky_paywall_get_stripe_connect_params()
					);
					$client_secret = $pi->client_secret;
				}
			} else {
				$stripe_price = number_format( (float) $level['price'], 2, '', '' );
				$currency     = leaky_paywall_get_currency();
				$tax_behavior = isset( $settings['stripe_tax_behavior'] ) ? $settings['stripe_tax_behavior'] : 'exclusive';

				// Create a draft invoice with automatic tax.
				$invoice = $stripe->invoices->create(
					array(
						'customer'      => $customer_id,
						'automatic_tax' => array( 'enabled' => true ),
						'currency'      => $currency,
						'description'   => $level['label'],
					),
					leaky_paywall_get_stripe_connect_params()
				);

				// Add a line item to the invoice.
				$stripe->invoiceItems->create(
					array(
						'customer'     => $customer_id,
						'invoice'      => $invoice->id,
						'amount'       => (int) $stripe_price,
						'currency'     => $currency,
						'description'  => $level['label'],
						'tax_behavior' => $tax_behavior,
					),
					leaky_paywall_get_stripe_connect_params()
				);

				// Finalize the invoice to generate the payment intent.
				$finalized = $stripe->invoices->finalizeInvoice(
					$invoice->id,
					array( 'expand' => array( 'payment_intent' ) ),
					leaky_paywall_get_stripe_connect_params()
				);

				if ( ! empty( $finalized->payment_intent ) ) {
					$client_secret = $finalized->payment_intent->client_secret;
				}
			}
		}

		$response = array(
			'subtotal' => $preview->subtotal,
			'tax'      => $preview->tax,
			'total'    => $preview->total,
			'currency' => strtoupper( $preview->currency ),
		);

		if ( ! empty( $client_secret ) ) {
			$response['client_secret'] = $client_secret;
		}

		wp_send_json_success( $response );

	} catch ( \Exception $e ) {
		leaky_paywall_log_error( $e->getMessage(), 'stripe tax preview error' );
		wp_send_json_error( $e->getMessage() );
	}
}
add_action( 'wp_ajax_nopriv_leaky_paywall_stripe_tax_preview', 'leaky_paywall_stripe_tax_preview' );
add_action( 'wp_ajax_leaky_paywall_stripe_tax_preview', 'leaky_paywall_stripe_tax_preview' );

function leaky_paywall_ensure_app_api_key() {
	$settings = get_leaky_paywall_settings();

	if ( ! empty( $settings['lp_app_api_key'] ) ) {
		return $settings['lp_app_api_key'];
	}

	$base_url = apply_filters( 'leaky_paywall_app_url', 'https://app.leakypaywall.com' );

	$response = wp_remote_post(
		$base_url . '/api/v1/register',
		array(
			'timeout' => 15,
			'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
			'body'    => wp_json_encode( array( 'site_url' => home_url() ) ),
		)
	);

	if ( is_wp_error( $response ) ) {
		return '';
	}

	$data = json_decode( wp_remote_retrieve_body( $response ) );

	if ( isset( $data->api_key ) ) {
		$settings['lp_app_api_key'] = sanitize_text_field( $data->api_key );
		update_leaky_paywall_settings( $settings );
		return $settings['lp_app_api_key'];
	}

	return '';
}

function leaky_paywall_get_stripe_connect_params() {

	$params   = [];
	$settings = get_leaky_paywall_settings();

	if ( 'live' === leaky_paywall_get_current_mode()
		&& ! empty( $settings['connected_account_id'] ) ) {
		$params['stripe_account'] = $settings['connected_account_id'];
	}

	return apply_filters( 'leaky_paywall_stripe_connect_params', $params );
}

add_filter('leaky_paywall_payment_intent_params', 'leaky_paywall_connect_adjust_intent_params', 50, 2);

function leaky_paywall_connect_adjust_intent_params( $params, $level ) {
	$settings = get_leaky_paywall_settings();
	if ( 'live' === leaky_paywall_get_current_mode() && ! empty( $settings['connected_account_id'] ) ) {
		$params['stripe_account'] = $settings['connected_account_id'];
	}

	return $params;
}

add_filter('leaky_paywall_payment_intent_args', 'leaky_paywall_connect_adjust_intent_args', 50, 2);

function leaky_paywall_connect_adjust_intent_args($args, $level)
{
	$settings = get_leaky_paywall_settings();
	if ( 'live' === leaky_paywall_get_current_mode() && ! empty( $settings['connected_account_id'] ) ) {
		$fee = round( $level['price'] * 0.1, 2 ) * 100;
		$args['application_fee_amount'] = $fee;
	}

	return $args;
}

add_filter('leaky_paywall_process_stripe_payment_customer_params', 'leaky_paywall_connect_adjust_customer_params', 99, 2 );

function leaky_paywall_connect_adjust_customer_params($params, $fields) {

	$settings = get_leaky_paywall_settings();
	if ( ! empty( $settings['connected_account_id'] ) ) {
		$params['stripe_account'] = $settings['connected_account_id'];
	}
	return $params;
}


add_filter('leaky_paywall_stripe_subscription_params', 'leaky_paywall_connect_adjust_subscription_params', 99, 3 );

function leaky_paywall_connect_adjust_subscription_params( $params, $level, $fields ) {
	$settings = get_leaky_paywall_settings();

	if ( isset($settings['connected_account_id'] )) {
		if ($settings['connected_account_id']) {
			$params['stripe_account'] = $settings['connected_account_id'];
		}
	}

	return $params;
}

add_filter('leaky_paywall_stripe_plan_params', 'leaky_paywall_connect_adjust_plan_params', 99, 3 );

function leaky_paywall_connect_adjust_plan_params( $params, $level, $plan_args ) {
	$settings = get_leaky_paywall_settings();

	if ( isset($settings['connected_account_id']) ) {
		if ($settings['connected_account_id']) {
			$params['stripe_account'] = $settings['connected_account_id'];
		}
	}

	return $params;
}


add_filter('leaky_paywall_stripe_subscription_args', 'leaky_paywall_connect_adjust_subscription_args', 99, 3 );

function leaky_paywall_connect_adjust_subscription_args($subscription_array, $level, $fields) {
	$settings = get_leaky_paywall_settings();

	if ( 'live' === leaky_paywall_get_current_mode() && ! empty( $settings['connected_account_id'] ) ) {
		$subscription_array['application_fee_percent'] = 10;
	}

	return $subscription_array;
}

add_action( 'admin_init', 'leaky_paywall_stripe_disconnect');

function leaky_paywall_stripe_disconnect() {

	if (! isset($_GET['action']) ) {
		return;
	}

	if ( sanitize_text_field( wp_unslash($_GET['action']) ) != 'lp_stripe_disconnect' ) {
		return;
	}

	if (
		! isset($_GET['_wpnonce']) ||
		! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'lp_stripe_disconnect_action' )
	) {
		return;
	}

	$settings = get_leaky_paywall_settings();

	// Clear the live keys only when Connect installed them: those are the
	// platform's keys, and left in place they would charge the platform account.
	// Keys that differ from what Connect installed are the publisher's own, put
	// back after connecting, and are kept. Sites connected before Connect
	// recorded its key have no record, so their keys are cleared as before.
	$connect_key       = isset( $settings['connect_publishable_key'] ) ? $settings['connect_publishable_key'] : '';
	$current_key       = isset( $settings['live_publishable_key'] ) ? $settings['live_publishable_key'] : '';
	$keys_from_connect = '' === $connect_key || $current_key === $connect_key;

	$settings['connected_account_id']           = '';
	$settings['connected_account_display_name'] = '';
	$settings['connect_publishable_key']        = '';

	if ( $keys_from_connect ) {
		$settings['live_secret_key']      = '';
		$settings['live_publishable_key'] = '';
	}

	update_leaky_paywall_settings( $settings );

	wp_safe_redirect( admin_url( 'admin.php?page=leaky-paywall-settings&tab=payments&lp_stripe_disconnected=1' ) );
	exit;
}

add_action('admin_init', 'leaky_paywall_manually_process_incomplete_user');

function leaky_paywall_manually_process_incomplete_user()
{
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.

	if (!isset($_GET['lp_iu_email'])) {
		return;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$email = sanitize_email(wp_unslash($_GET['lp_iu_email']));

	if ( !is_email( $email ) ) {
		return;
	}

	leaky_paywall_create_subscriber_from_incomplete_user( $email );
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended