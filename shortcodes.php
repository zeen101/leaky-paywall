<?php

/**
 * Leaky Paywall shortcodes
 *
 * @package zeen101's Leaky Paywall
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if (!function_exists('do_leaky_paywall_login')) {

	/**
	 * Shortcode for zeen101's Leaky Paywall
	 * Prints out the zeen101's Leaky Paywall
	 *
	 * @since 1.0.0
	 *
	 * @param array $atts Shortcode attributes.
	 */
	function do_leaky_paywall_login($atts)
	{
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.
		$settings = get_leaky_paywall_settings();

		$defaults = array(
			'heading'            => __('Email address:', 'leaky-paywall'),
			'description'        => __('Check your email for a link to log in.', 'leaky-paywall'),
			'email_sent'         => __('Email sent. Please check your email for the login link.', 'leaky-paywall'),
			'error_msg'          => __('Error sending login email, please try again later.', 'leaky-paywall'),
			'missing_email_msg'  => __('Please supply a valid email address.', 'leaky-paywall'),
			'login_redirect_url' => '',
		);

		// Merge defaults with passed atts.
		$args    = shortcode_atts($defaults, $atts);
		$results = '';

		if ($args['login_redirect_url']) {
			$page_link = $args['login_redirect_url'];
		} elseif (!empty($settings['page_for_profile'])) {
			$page_link = get_page_link($settings['page_for_profile']);
		} elseif (!empty($settings['page_for_subscription'])) {
			$page_link = get_page_link($settings['page_for_subscription']);
		} else {
			$page_link = home_url();
		}

		$results .= apply_filters('leaky_paywall_before_login_form', '');

		$results .= '<div id="leaky-paywall-login-form">';

		if (isset($_GET['login']) && 'failed' === $_GET['login']) {
			$results .= '<div class="leaky_paywall_message error"><p>' . esc_html__('Incorrect username or password.', 'leaky-paywall') . '</p></div>';
		}

		add_action('login_form_bottom', 'leaky_paywall_add_lost_password_link');

		$args     = array(
			'echo'     => false,
			'redirect' => $page_link,
		);

		$results .= wp_login_form(apply_filters('leaky_paywall_login_form_args', $args));

		$results .= '</div>';

		return $results;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	add_shortcode('leaky_paywall_login', 'do_leaky_paywall_login');
}

if (!function_exists('do_leaky_paywall_subscription')) {

	/**
	 * Shortcode for zeen101's Leaky Paywall
	 * Prints out the zeen101's Leaky Paywall
	 *
	 * @since 1.0.0
	 *
	 * @param array $atts Shortcode attributes.
	 */
	function do_leaky_paywall_subscription($atts)
	{
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.
		if (isset($_REQUEST['level_id'])) {
			return do_leaky_paywall_register_form($atts);
		}

		$settings = get_leaky_paywall_settings();
		$mode     = leaky_paywall_get_current_mode();

		$defaults = array(
			'login_heading' => __('Enter your email address to start your subscription:', 'leaky-paywall'),
			'login_desc'    => __('Check your email for a link to start your subscription.', 'leaky-paywall'),
		);

		$args = shortcode_atts($defaults, $atts);

		$results = '';

		if (is_user_logged_in()) {

			$sites = array('');
			if (is_multisite_premium()) {
				global $blog_id;
				if (!is_main_site($blog_id)) {
					$sites = array('_all', '_' . $blog_id);
				} else {
					$sites = array('_all', '_' . $blog_id, '');
				}
			}

			$user = wp_get_current_user();

			$results .= apply_filters('leaky_paywall_subscriber_info_start', '');

			$results .= '<div class="issuem-leaky-paywall-subscriber-info">';

			foreach ($sites as $site) {

				$expires = leaky_paywall_has_user_paid($user->user_email, $site);

				if (false !== $expires) {

					$results .= apply_filters('leaky_paywall_subscriber_info_paid_subscriber_start', '');

					$payment_gateway = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true);
					$subscriber_id   = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true);
					$plan            = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_plan' . $site, true);
					$status          = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site, true);

					if (empty($payment_gateway) && empty($subscriber_id)) {
						continue;
					}

					$results .= apply_filters('leaky_paywall_subscriber_info_paid_subscriber_end', '');

					$results .= '<p><a href="' . wp_logout_url(get_page_link($settings['page_for_login'])) . '">' . __('Log Out', 'leaky-paywall') . '</a></p>';

					break; // We only want one.

				}
			}

			$results .= '</div>';

			$results .= apply_filters('leaky_paywall_subscriber_info_end', '');
		}

		$results .= leaky_paywall_subscription_options();

		return $results;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	add_shortcode('leaky_paywall_subscription', 'do_leaky_paywall_subscription');
}


/**
 * Shortcode for zeen101's Leaky Paywall
 * Prints out the zeen101's Leaky Paywall
 *
 * @throws Exception Stripe error.
 */
function do_leaky_paywall_profile()
{
	$settings = get_leaky_paywall_settings();
	$mode     = leaky_paywall_get_current_mode();
	$site     = leaky_paywall_get_current_site();

	$update_billing_address_success = '';
	$update_billing_address_error   = '';

	if ( isset( $_POST['lp_update_billing_address_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['lp_update_billing_address_nonce'] ) ), 'lp_update_billing_address' ) ) {

		$current_user      = wp_get_current_user();
		$profile_sub_id    = get_user_meta( $current_user->ID, '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true );
		$profile_pay_gw    = get_user_meta( $current_user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true );

		if ( $profile_sub_id && 'stripe' === $profile_pay_gw ) {

			$billing_address = array(
				'name'        => isset( $_POST['lp_billing_name'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_name'] ) ) : '',
				'line1'       => isset( $_POST['lp_billing_line1'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_line1'] ) ) : '',
				'line2'       => isset( $_POST['lp_billing_line2'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_line2'] ) ) : '',
				'city'        => isset( $_POST['lp_billing_city'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_city'] ) ) : '',
				'state'       => isset( $_POST['lp_billing_state'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_state'] ) ) : '',
				'postal_code' => isset( $_POST['lp_billing_postal_code'] ) ? sanitize_text_field( wp_unslash( $_POST['lp_billing_postal_code'] ) ) : '',
				'country'     => isset( $_POST['lp_billing_country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['lp_billing_country'] ) ) ) : '',
			);

			update_user_meta( $current_user->ID, '_lp_billing_address', $billing_address );

			try {
				$stripe = leaky_paywall_initialize_stripe_api();
				leaky_paywall_stripe_update_billing_address( $stripe, $profile_sub_id, $billing_address );
				$update_billing_address_success = __( 'Your billing address has been updated.', 'leaky-paywall' );
			} catch ( \Stripe\Exception\ApiErrorException $e ) {
				$body                         = $e->getJsonBody();
				$update_billing_address_error = $body['error']['message'];
			}
		}
	}

	ob_start();

	if (!is_user_logged_in()) {
		echo do_leaky_paywall_login(array()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the login form markup, escaped where it is built.
		$content = ob_get_contents();
		ob_end_clean();
		return $content;
	}

	$user = wp_get_current_user();
	leaky_paywall_sync_stripe_subscription( $user );

	$status = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site, true);

	if (leaky_paywall_user_has_access()) {
		$has_access = __('Yes', 'leaky-paywall');
	} else {
		$has_access = __('No', 'leaky-paywall');
	}

	$level_id = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_level_id' . $site, true);
	$level_id = apply_filters('get_leaky_paywall_users_level_id', $level_id, $user, $mode, $site);
	$level_id = apply_filters('get_leaky_paywall_subscription_level_level_id', $level_id);
	if (false === $level_id || empty($settings['levels'][$level_id]['label'])) {
		$level_name = __('Undefined', 'leaky-paywall');
	} else {
		$level_name = stripcslashes($settings['levels'][$level_id]['label']);
	}

	$payment_gateway = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true);

	$expires = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, true);
	$expires = apply_filters('do_leaky_paywall_profile_shortcode_expiration_column', $expires, $user, $mode, $site, $level_id);
	if (empty($expires) || '0000-00-00 00:00:00' === $expires) {
		$expires = __('Never', 'leaky-paywall');
	} else {
		$date_format = 'F j, Y';
		$expires     = mysql2date($date_format, $expires);
	}

	$plan = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_plan' . $site, true);
	if (!empty($plan) && 'Canceled' !== $plan && 'Never' !== $expires) {

		if ('canceled' === $status) {
			/* Translators: %s - expiration date */
			$expires = sprintf(__('Ends on %s', 'leaky-paywall'), $expires);
		} elseif ('pending_cancel' === $status) {
			/* Translators: %s - expiration date */
			$expires = sprintf(__('Expires on %s', 'leaky-paywall'), $expires);
		} elseif (!leaky_paywall_user_has_access()) {
			/* Translators: %s - expiration date */
			$expires = sprintf(__('Expired on %s', 'leaky-paywall'), $expires);
		} else {
			/* Translators: %s - recurrs on date */
			$expires = sprintf(__('Recurs on %s', 'leaky-paywall'), $expires);
		}
	}

	/**
	 * Filter the Expiration column of the subscriber's account page.
	 *
	 * @since 5.3.12
	 *
	 * @param string  $expires Expiration text, such as "Recurs on March 16, 2027".
	 * @param string  $status  Subscriber payment status.
	 * @param WP_User $user    Subscriber.
	 */
	$expires = apply_filters('leaky_paywall_profile_expiration_text', $expires, $status, $user);

	$expiration = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, true);
	$cancel     = '';

	if (empty($expires) || '0000-00-00 00:00:00' === $expiration) {
		$cancel = '';
	} elseif (strcasecmp('active', $status) === 0 && $plan && 'Canceled' !== $plan) {
		$subscriber_id   = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true);
		$payment_gateway = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true);

		if ('free_registration' === $payment_gateway) {
			$cancel = '';
		} else {
			/* Translators: %s - cancel url */
			$cancel = sprintf(__('<a href="%s">Cancel your subscription</a>', 'leaky-paywall'), '?cancel&payment_gateway=' . $payment_gateway . '&subscriber_id=' . $subscriber_id);
		}
	} elseif (!empty($plan) && 'Canceled' === $plan) {
		/* Translators: %s - subscription url */
		$cancel .= '<p>' . sprintf(__('You have canceled your subscription, but your account will remain active until your expiration date. To reactivate your subscription, please visit our <a href="%s">Subscription page</a>.', 'leaky-paywall'), get_page_link($settings['page_for_subscription'])) . '</p>';
	}

	if ('stripe' === $payment_gateway) {
		$profile_payment = __('Credit Card', 'leaky-paywall');
	} else {
		$profile_payment = leaky_paywall_translate_payment_gateway_slug_to_name($payment_gateway);
	}

	if (strcasecmp('active', $status) === 0 && !leaky_paywall_user_has_access()) {
		$status_name = __('Expired', 'leaky-paywall');
	} else {
		$status_name = ucfirst($status);

		if ('Active' === $status_name) {
			$status_name = esc_html__('Active', 'leaky-paywall');
		}

		if ('Trial' === $status_name) {
			$status_name = esc_html__('Trial', 'leaky-paywall');
		}

		if ('pending_cancel' === $status) {
			$status_name = esc_html__('Cancels Soon', 'leaky-paywall');
		}

		if ('paused' === $status) {
			$status_name = esc_html__('Paused', 'leaky-paywall');
		}
	}

	/**
	 * Filter the Status column of the subscriber's account page.
	 *
	 * @since 5.3.12
	 *
	 * @param string  $status_name Status shown, such as "Active" or "Cancels Soon".
	 * @param string  $status      Subscriber payment status.
	 * @param WP_User $user        Subscriber.
	 */
	$status_name = apply_filters('leaky_paywall_profile_status_name', $status_name, $status, $user);

	/* Translators: %1$s - user login, %2$s - logout url */
	echo '<p class="leaky-paywall-logout-link">' . sprintf(wp_kses_post(__('Welcome %1$s, you are currently logged in. <a href="%2$s">Click here to log out.</a>', 'leaky-paywall')) . '</p>', esc_html($user->user_login), esc_url(wp_logout_url(get_page_link($settings['page_for_login']))));

	$lp_show_subscription_table = leaky_paywall_show_subscription_table($user);

	if ($lp_show_subscription_table) {
		echo '<h2 class="leaky-paywall-profile-subscription-title">' . esc_html__('Your Subscription', 'leaky-paywall') . '</h2>';
	} else {
		// A free registration only ever reads "active, never expires", which
		// tells the reader they are already done. Recognize them instead.
		echo wp_kses_post(leaky_paywall_subscriber_since_notice($user));
	}

	do_action('leaky_paywall_profile_your_subscription_start');

	$profile_table = '<table class="leaky-paywall-profile-subscription-details">';
	$profile_table .= '<thead>';
	$profile_table .= '<tr>';
	$profile_table .= '	<th>' . __('Have Access', 'leaky-paywall') . '</th>';
	$profile_table .= '	<th>' . __('Status', 'leaky-paywall') . '</th>';
	$profile_table .= '	<th>' . __('Type', 'leaky-paywall') . '</th>';
	$profile_table .= '	<th>' . __('Payment Method', 'leaky-paywall') . '</th>';
	$profile_table .= '	<th>' . __('Expiration', 'leaky-paywall') . '</th>';
	$profile_table .= '</tr>';
	$profile_table .= '</thead>';

	if (!empty($status) && !empty($level_name) && !empty($payment_gateway) && !empty($expires)) {
		$profile_table .= '<tbody>';
		$profile_table .= ' <td>' . $has_access . '</td>';
		$profile_table .= '	<td>' . $status_name . '</td>';
		$profile_table .= '	<td>' . $level_name . '</td>';
		$profile_table .= '	<td>' . $profile_payment . '</td>';
		$profile_table .= '	<td>' . $expires . '</td>';
		$profile_table .= '</tbody>';
	}

	$profile_table .= '</table>';

	if ($lp_show_subscription_table) {
		echo wp_kses_post(apply_filters('leaky_paywall_profile_table', $profile_table, $user, $site, $mode, $settings));
	}

	do_action('leaky_paywall_profile_your_subscription_end');

	echo '<div class="leaky-paywall-subscriber-info">';

	do_action('leaky_paywall_profile_your_payment_info_start');

	if ( 'stripe' === $payment_gateway && 'on' === $settings['stripe_billing_address'] ) {

		$billing_address = get_user_meta( $user->ID, '_lp_billing_address', true );
		if ( ! is_array( $billing_address ) ) {
			$billing_address = array();
		}
		$billing_address = wp_parse_args( $billing_address, array(
			'name'        => '',
			'line1'       => '',
			'line2'       => '',
			'city'        => '',
			'state'       => '',
			'postal_code' => '',
			'country'     => '',
		) );

		echo '<h2 class="leaky-paywall-your-billing-address-header">' . esc_html__( 'Billing Address', 'leaky-paywall' ) . '</h2>';

		if ( $update_billing_address_success ) {
			echo '<div class="leaky_paywall_message success"><p>' . esc_html( $update_billing_address_success ) . '</p></div>';
		}
		if ( $update_billing_address_error ) {
			echo '<div class="leaky_paywall_message error"><p>' . esc_html( $update_billing_address_error ) . '</p></div>';
		}

		echo '<form id="leaky-paywall-billing-address-form" action="" method="post">';

		echo '<p><label class="leaky-paywall-field-label" for="lp-billing-name">' . esc_html__( 'Name on Card', 'leaky-paywall' ) . '</label>';
		echo '<input type="text" class="issuem-leaky-paywall-field-input" id="lp-billing-name" name="lp_billing_name" value="' . esc_attr( $billing_address['name'] ) . '" /></p>';

		echo '<p><label class="leaky-paywall-field-label" for="lp-billing-line1">' . esc_html__( 'Address Line 1', 'leaky-paywall' ) . '</label>';
		echo '<input type="text" class="issuem-leaky-paywall-field-input" id="lp-billing-line1" name="lp_billing_line1" value="' . esc_attr( $billing_address['line1'] ) . '" /></p>';

		echo '<p><label class="leaky-paywall-field-label" for="lp-billing-line2">' . esc_html__( 'Address Line 2', 'leaky-paywall' ) . '</label>';
		echo '<input type="text" class="issuem-leaky-paywall-field-input" id="lp-billing-line2" name="lp_billing_line2" value="' . esc_attr( $billing_address['line2'] ) . '" /></p>';

		echo '<p><label class="leaky-paywall-field-label" for="lp-billing-city">' . esc_html__( 'City', 'leaky-paywall' ) . '</label>';
		echo '<input type="text" class="issuem-leaky-paywall-field-input" id="lp-billing-city" name="lp_billing_city" value="' . esc_attr( $billing_address['city'] ) . '" /></p>';

		echo '<p><label class="leaky-paywall-field-label" for="lp-billing-state">' . esc_html__( 'State / Province', 'leaky-paywall' ) . '</label>';
		echo '<input type="text" class="issuem-leaky-paywall-field-input" id="lp-billing-state" name="lp_billing_state" value="' . esc_attr( $billing_address['state'] ) . '" /></p>';

		echo '<p><label class="leaky-paywall-field-label" for="lp-billing-postal-code">' . esc_html__( 'Postal Code', 'leaky-paywall' ) . '</label>';
		echo '<input type="text" class="issuem-leaky-paywall-field-input" id="lp-billing-postal-code" name="lp_billing_postal_code" value="' . esc_attr( $billing_address['postal_code'] ) . '" /></p>';

		echo '<p><label class="leaky-paywall-field-label" for="lp-billing-country">' . esc_html__( 'Country (2-letter code)', 'leaky-paywall' ) . '</label>';
		echo '<input type="text" class="issuem-leaky-paywall-field-input" id="lp-billing-country" name="lp_billing_country" maxlength="2" value="' . esc_attr( $billing_address['country'] ) . '" placeholder="US" /></p>';

		wp_nonce_field( 'lp_update_billing_address', 'lp_update_billing_address_nonce', true );

		echo '<p class="submit"><input type="submit" class="button button-primary" value="' . esc_attr__( 'Update Billing Address', 'leaky-paywall' ) . '" /></p>';
		echo '</form>';

		echo '<hr>';
	}

	do_action('leaky_paywall_subscriber_info_paid_subscriber_start');

	echo '</div>';

	do_action('leaky_paywall_profile_your_payment_info_end');

	echo '<hr>';

	do_action('leaky_paywall_profile_your_profile_start');

	echo '<h2 class="leaky-paywall-your-profile-header">' . esc_html__('Your Profile', 'leaky-paywall') . '</h2>';

	if (!empty($_POST['leaky-paywall-profile-nonce'])) {

		if (wp_verify_nonce(sanitize_key(wp_unslash($_POST['leaky-paywall-profile-nonce'])), 'leaky-paywall-profile')) {

			try {
				$userdata = get_userdata($user->ID);
				$args     = array(
					'ID'           => $user->ID,
					'user_login'   => $userdata->user_login,
					'display_name' => $userdata->display_name,
					'user_email'   => $userdata->user_email,
				);

				if (!empty($_POST['username'])) {
					$args['user_login'] = sanitize_text_field(wp_unslash($_POST['username']));
				}

				if (!empty($_POST['displayname'])) {
					$args['display_name'] = sanitize_text_field(wp_unslash($_POST['displayname']));
				}

				if (!empty($_POST['email'])) {
					if (is_email(wp_unslash($_POST['email']))) {
						$args['user_email'] = sanitize_email(wp_unslash($_POST['email']));
					} else {
						throw new Exception(__('Invalid email address.', 'leaky-paywall'));
					}
				}

				if (!empty($_POST['password1']) && !empty($_POST['password2'])) {
					if ($_POST['password1'] === $_POST['password2']) {
						wp_set_password(sanitize_text_field(wp_unslash(($_POST['password1']))), $user->ID);
					} else {
						throw new Exception(__('Passwords do not match.', 'leaky-paywall'));
					}
				}

				$user_id = wp_update_user($args);

				if (is_wp_error($user_id)) {
					throw new Exception($user_id->get_error_message());
				} else {
					$user     = get_userdata($user_id); // Refresh the user object.
					echo '<div class="leaky_paywall_message success"><p>' . esc_html__('Profile Changes Saved.', 'leaky-paywall') . '</p></div>';

					do_action('leaky_paywall_after_profile_changes_saved', $user_id, $args, $userdata);
				}
			} catch (Exception $e) {
				echo '<div class="leaky_paywall_message error"><p class="error">' . esc_html($e->getMessage()) . '</p></div>';
			}
		}
	}

	echo '<form id="leaky-paywall-profile" action="" method="post">';

	echo '<p>';
	echo '<label class="leaky-paywall-field-label" for="leaky-paywall-username">' . esc_html__('Username', 'leaky-paywall') . '</label>';
	echo '<input type="text" class="issuem-leaky-paywall-field-input" id="leaky-paywall-username" name="username" value="' . esc_attr($user->user_login) . '" disabled="disabled" readonly="readonly" />';
	echo '</p>';

	echo '<p>';
	echo '<label class="leaky-paywall-field-label" for="leaky-paywall-display-name">' . esc_html__('Display Name', 'leaky-paywall') . '</label>';
	echo '<input type="text" class="issuem-leaky-paywall-field-input" id="leaky-paywall-display-name" name="displayname" value="' . esc_attr($user->display_name) . '" />';
	echo '</p>';

	echo '<p>';
	echo '<label class="leaky-paywall-field-label" for="leaky-paywall-email">' . esc_html__('Email', 'leaky-paywall') . '</label>';
	echo '<input type="text" class="issuem-leaky-paywall-field-input" id="leaky-paywall-email" name="email" value="' . esc_attr($user->user_email) . '" />';
	echo '</p>';

	echo '<p>';
	echo '<label class="leaky-paywall-field-label" for="leaky-paywall-password1">' . esc_html__('New Password', 'leaky-paywall') . '</label>';
	echo '<input type="password" class="issuem-leaky-paywall-field-input" id="leaky-paywall-password1" name="password1" value="" />';
	echo '</p>';

	echo '<p>';
	echo '<label class="leaky-paywall-field-label" for="leaky-paywall-gift-subscription-password2">' . esc_html__('New Password (again)', 'leaky-paywall') . '</label>';
	echo '<input type="password" class="issuem-leaky-paywall-field-input" id="leaky-paywall-gift-subscription-password2" name="password2" value="" />';
	echo '</p>';

	do_action('leaky_paywall_profile_your_profile_before_submit');

	wp_nonce_field('leaky-paywall-profile', 'leaky-paywall-profile-nonce', true);

	echo '<p class="submit"><input type="submit" id="submit" class="button button-primary" value="' . esc_attr__('Save Profile Changes', 'leaky-paywall') . '"  /></p>';
	echo '</form>';

	echo wp_kses_post(leaky_paywall_upgrade_prompt($user));

	$_lp_delete_gateway = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true );
	if ( 'stripe' === $_lp_delete_gateway ) {
		$delete_message = __( 'Deleting your account will delete your access and all your information on this site. Your active subscription will be cancelled automatically. Are you sure you want to continue?', 'leaky-paywall' );
	} else {
		$delete_message = __( 'Deleting your account will delete your access and all your information on this site. If you have a recurring subscription, you must cancel that separately to stop future payments. Are you sure you want to continue?', 'leaky-paywall' );
	}

	if ('on' === $settings['enable_user_delete_account']) {
		echo '<form id="leaky-paywall-delete-account" action="" method="post">';
		echo '<p><button type="submit" onclick="return confirm(\'' . esc_attr( esc_js( $delete_message ) ) . '\')">' . esc_html__('Delete Account', 'leaky-paywall') . '</button></p>';
		wp_nonce_field('leaky-paywall-delete-account', 'leaky-paywall-delete-account-nonce', true);
		echo '</form>';
	}

	do_action('leaky_paywall_profile_your_profile_end');

	$content = ob_get_contents();
	ob_end_clean();

	return $content;
}
add_shortcode('leaky_paywall_profile', 'do_leaky_paywall_profile');


/**
 * Outputs the default Leaky Paywall register form
 *
 * @since 3.7.0
 *
 * @param array $atts Shortcode attributes.
 */
function do_leaky_paywall_register_form($atts)
{
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.
	$a = shortcode_atts(
		array(
			'level_id' => '',
		),
		$atts
	);

	$settings = get_leaky_paywall_settings();

	if (is_numeric($a['level_id'])) {
		$level_id = $a['level_id'];
	} else {
		$level_id = isset($_GET['level_id']) ? sanitize_text_field(wp_unslash($_GET['level_id'])) : null;
	}

	$level = get_leaky_paywall_subscription_level($level_id);

	if (is_null($level_id) || !$level || is_level_deleted($level_id)) {
		$content = '<p>' . __('Please', 'leaky-paywall') . ' <a href="' . get_page_link($settings['page_for_subscription']) . '">' . __('go to the subscribe page', 'leaky-paywall') . '</a> ' . __('to choose a subscription level.', 'leaky-paywall') . '</p>';
		return $content;
	}

	// Prevent duplicate subscriptions: if a logged-in user already has an active
	// subscription at the requested level, don't show the checkout form.
	if ( is_user_logged_in() && leaky_paywall_user_has_active_subscription_at_level( null, $level_id ) ) {
		$account_url = ! empty( $settings['page_for_profile'] ) ? get_page_link( $settings['page_for_profile'] ) : home_url();
		$content  = '<p>' . __( 'You are already subscribed to this level.', 'leaky-paywall' ) . ' ';
		$content .= '<a href="' . esc_url( $account_url ) . '">' . __( 'Visit your account', 'leaky-paywall' ) . '</a> ';
		$content .= __( 'to manage your subscription.', 'leaky-paywall' ) . '</p>';

		/**
		 * Filter the message shown when a logged-in user tries to subscribe to a
		 * level they already have an active subscription on. Lets extensions render
		 * alternative content — e.g. a "Resume Billing" CTA for pending_cancel
		 * subscribers, where "already subscribed" is the wrong mental model.
		 *
		 * @since 5.1.0
		 *
		 * @param string  $content  Default already-subscribed message HTML.
		 * @param int     $level_id Level ID the user is trying to subscribe to.
		 * @param WP_User $user     Current user.
		 */
		return apply_filters( 'leaky_paywall_already_subscribed_at_level_content', $content, $level_id, wp_get_current_user() );
	}

	if (is_level_hidden($level)) {
		$content = '<p>' . __('This level is not available. Please', 'leaky-paywall') . ' <a href="' . get_page_link($settings['page_for_subscription']) . '">' . __('go to the subscribe page', 'leaky-paywall') . '</a> ' . __('to choose a different subscription level.', 'leaky-paywall') . '</p>';
		return $content;
	}

	$site = leaky_paywall_get_current_site();
	$currency = leaky_paywall_get_currency();
	$userdata = wp_get_current_user();

	if (!empty($userdata)) {
		$email    = $userdata->user_email;
		$username = $userdata->user_login;
		$first    = $userdata->first_name ? $userdata->first_name : leaky_paywall_old_form_value('first_name', false);
		$last     = $userdata->last_name ? $userdata->last_name : leaky_paywall_old_form_value('last_name', false);
	} else {
		$email    = leaky_paywall_old_form_value('email_address', false);
		$username = leaky_paywall_old_form_value('username', false);
		$first    = leaky_paywall_old_form_value('first_name', false);
		$last     = leaky_paywall_old_form_value('last_name', false);
	}

	$gateways = leaky_paywall_get_enabled_payment_gateways($level_id);

	if (array_key_exists('stripe', $gateways) && !array_key_exists('stripe_checkout', $gateways)) {
		$one_page_form = false;
	} else {
		$one_page_form = true;
	}

	ob_start();

	// show any error messages after form submission.
	leaky_paywall_show_error_messages('register');
?>

	<div class="leaky-paywall-subscription-details-wrapper">

		<h3 class="leaky-paywall-subscription-details-title"><?php printf(esc_html__('Order Summary', 'leaky-paywall')); ?></h3>

		<?php if (!is_user_logged_in()) {
		?>
			<div class="leaky-paywall-form-login-toggle" style="background: #E4F8FF; border-top: 5px solid #016B83; padding: 10px 20px; margin-bottom: 20px;">
				<p style="padding: 0; margin: 0; color: #000;"><?php esc_html_e('Already have an account?', 'leaky-paywall'); ?> <a style="color: #016B83;" href="#" class="lpshowlogin"><?php esc_html_e('Click here to login', 'leaky-paywall'); ?></a></p>
			</div>

			<div class="leaky-paywall-form-login" style="border: 1px solid #ddd; padding: 20px; margin-bottom: 20px;">
				<p><?php esc_html_e('If you already have an account on this site, please login below. Otherwise, please proceed to the Details section.', 'leaky-paywall'); ?></p>
				<?php wp_login_form(); ?>

				<p><a href="<?php echo esc_url(wp_lostpassword_url()); ?>"><?php esc_html_e('Lost your password?', 'leaky-paywall'); ?></a></p>
			</div>

			<style>
				.leaky-paywall-form-login {
					display: none;
				}

				.leaky-paywall-form-login label {
					display: block;
				}
			</style>

		<?php
		} ?>

		<ul class="leaky-paywall-subscription-details">
			<li class="leaky-paywall-subscription-details-subscription-name"><strong><?php printf(esc_attr__('Your Order:', 'leaky-paywall')); ?></strong> <?php echo wp_kses_post(apply_filters('leaky_paywall_registration_level_name', $level['label'])); ?></li>
			<li class="leaky-paywall-subscription-details-subscription-length"><strong><?php printf(esc_attr__('Subscription Length:', 'leaky-paywall')); ?></strong> <?php echo 'unlimited' === $level['subscription_length_type'] ? esc_attr__('Forever', 'leaky-paywall') : esc_html($level['interval_count'] . ' ' . leaky_paywall_get_interval_text($level['interval'], $level['interval_count'])); ?></li>
			<li class="leaky-paywall-subscription-details-recurring"><strong><?php printf(esc_attr__('Recurring:', 'leaky-paywall')); ?> </strong> <?php echo !empty($level['recurring']) && 'on' === $level['recurring'] ? esc_attr__('Yes', 'leaky-paywall') : esc_attr__('No', 'leaky-paywall'); ?></li>
			<li class="leaky-paywall-subscription-details-content-access"><strong><?php printf(esc_attr__('Content Access:', 'leaky-paywall')); ?></strong>

				<?php
				$content_access_description = '';
				$i                          = 0;

				if (!empty($level['post_types']) && empty($level['registration_form_description'])) {
					foreach ($level['post_types'] as $type) {
						if ($i > 0) {
							$content_access_description .= ', ';
						}

						$post_type = get_post_type_object($type['post_type']);

						if (null == $post_type) {
							continue;
						}

						if ('unlimited' === $type['allowed']) {
							$content_access_description .= ucfirst($type['allowed']) . ' ' . $post_type->labels->name;
						} else {
							$post_type_label             = '1' === $type['allowed_value'] ? $post_type->labels->singular_name : $post_type->labels->name;
							$content_access_description .= $type['allowed_value'] . ' ' . $post_type_label;
						}

						$i++;
					}
				} else {
					$content_access_description = stripslashes($level['registration_form_description'] ?? '');
				}

				echo wp_kses_post(apply_filters('leaky_paywall_content_access_description', $content_access_description, $level, $level_id));
				?>

			</li>

		</ul>

		<p class="leaky-paywall-subscription-total">

			<?php $display_price = leaky_paywall_get_level_display_price($level); ?>

			<strong><?php echo esc_html__('Total:', 'leaky-paywall'); ?></strong> <?php echo esc_html(apply_filters('leaky_paywall_your_subscription_total', $display_price, $level)); ?>
		</p>

	</div>

	<?php
	// Show subscription change notice with proration preview for logged-in subscribers.
	if ( is_user_logged_in() ) {
		$lp_current_user   = wp_get_current_user();
		$lp_mode           = leaky_paywall_get_current_mode();
		$lp_site           = leaky_paywall_get_current_site();
		$lp_current_plan   = get_user_meta( $lp_current_user->ID, '_issuem_leaky_paywall_' . $lp_mode . '_plan' . $lp_site, true );
		$lp_current_status = get_user_meta( $lp_current_user->ID, '_issuem_leaky_paywall_' . $lp_mode . '_payment_status' . $lp_site, true );
		$lp_subscriber_id  = get_user_meta( $lp_current_user->ID, '_issuem_leaky_paywall_' . $lp_mode . '_subscriber_id' . $lp_site, true );
		$lp_gateway        = get_user_meta( $lp_current_user->ID, '_issuem_leaky_paywall_' . $lp_mode . '_payment_gateway' . $lp_site, true );

		if ( ! empty( $lp_current_plan ) && ! empty( $lp_subscriber_id )
			&& in_array( $lp_current_status, array( 'active', 'trial' ), true )
			&& in_array( $lp_gateway, array( 'stripe', 'stripe_checkout' ), true )
			&& isset( $level['recurring'] ) && 'on' === $level['recurring'] ) {

			$lp_current_level_id   = leaky_paywall_subscriber_current_level_id();
			$lp_current_level      = get_leaky_paywall_subscription_level( $lp_current_level_id );
			$lp_current_level_name = isset( $lp_current_level['label'] ) ? $lp_current_level['label'] : '';

			// Get prorated cost and card on file from Stripe.
			$lp_proration_message = '';
			$lp_card_message      = '';
			try {
				$lp_stripe = leaky_paywall_initialize_stripe_api();
				$lp_subscriptions = $lp_stripe->subscriptions->all(
					array( 'customer' => $lp_subscriber_id, 'limit' => 1 ),
					leaky_paywall_get_stripe_connect_params()
				);

				// Get card on file.
				$lp_methods = $lp_stripe->paymentMethods->all(
					array( 'customer' => $lp_subscriber_id, 'type' => 'card' ),
					leaky_paywall_get_stripe_connect_params()
				);
				if ( ! empty( $lp_methods->data ) && isset( $lp_methods->data[0]->card ) ) {
					$lp_card = $lp_methods->data[0]->card;
					$lp_card_message = sprintf(
						/* translators: %1$s: card brand, %2$s: last 4 digits */
						__( 'Your %1$s ending in %2$s will be used for payment.', 'leaky-paywall' ),
						'<strong>' . esc_html( ucwords( $lp_card->brand ) ) . '</strong>',
						'<strong>' . esc_html( $lp_card->last4 ) . '</strong>'
					);
				}

				if ( ! empty( $lp_subscriptions->data ) ) {
					$lp_current_sub = $lp_subscriptions->data[0];

					$lp_stripe_price = number_format( (float) $level['price'], 2, '', '' );
					$lp_plan_args = array(
						'stripe_price' => $lp_stripe_price,
						'currency'     => leaky_paywall_get_currency(),
						'secret_key'   => leaky_paywall_get_stripe_secret_key(),
					);
					$lp_new_plan = leaky_paywall_get_stripe_plan( $level, $level_id, $lp_plan_args );

					if ( $lp_new_plan ) {
						$lp_upcoming = $lp_stripe->invoices->upcoming(
							array(
								'customer'                          => $lp_subscriber_id,
								'subscription'                      => $lp_current_sub->id,
								'subscription_items'                => array(
									array(
										'id'    => $lp_current_sub->items->data[0]->id,
										'price' => $lp_new_plan->id,
									),
								),
								'subscription_proration_behavior' => 'always_invoice',
							),
							leaky_paywall_get_stripe_connect_params()
						);

						$lp_proration_total = $lp_upcoming->amount_due;
						$lp_currency_symbol = html_entity_decode( leaky_paywall_get_current_currency_symbol() );

						if ( $lp_proration_total > 0 ) {
							$lp_proration_message = sprintf(
								/* translators: %s: prorated charge amount */
								__( 'A prorated charge of %s will be applied immediately.', 'leaky-paywall' ),
								'<strong>' . esc_html( $lp_currency_symbol . number_format( $lp_proration_total / 100, 2 ) ) . '</strong>'
							);
						} elseif ( $lp_proration_total < 0 ) {
							$lp_proration_message = sprintf(
								/* translators: %s: credit amount */
								__( 'A credit of %s will be applied to your next billing cycle.', 'leaky-paywall' ),
								'<strong>' . esc_html( $lp_currency_symbol . number_format( abs( $lp_proration_total ) / 100, 2 ) ) . '</strong>'
							);
						} else {
							$lp_proration_message = __( 'No additional charges will apply.', 'leaky-paywall' );
						}
					}
				}
			} catch ( \Throwable $th ) {
				leaky_paywall_log_error( $th->getMessage(), 'proration preview error' );
			}
			?>
			<div class="leaky-paywall-subscription-change-notice" style="background: #FEF9E7; border-left: 4px solid #F0C929; padding: 12px 16px; margin-bottom: 20px; font-size: 14px;">
				<p style="margin: 0 0 8px 0;">
					<strong><?php esc_html_e( 'Subscription Change:', 'leaky-paywall' ); ?></strong>
					<?php
					printf(
						/* translators: %1$s: current level name, %2$s: new level name */
						esc_html__( 'You currently have an active %1$s subscription. Completing this form will change your subscription to %2$s.', 'leaky-paywall' ),
						'<strong>' . esc_html( $lp_current_level_name ) . '</strong>',
						'<strong>' . esc_html( $level['label'] ) . '</strong>'
					);
					if ( $lp_proration_message ) {
						echo ' ' . wp_kses_post( $lp_proration_message );
					}
					?>
				</p>
				<?php if ( $lp_card_message ) : ?>
				<p style="margin: 0; color: #666;">
					<?php echo wp_kses_post( $lp_card_message ); ?>
				</p>
				<?php endif; ?>
			</div>
			<script>
			document.addEventListener('DOMContentLoaded', function() {
				var label = '<?php echo esc_js( __( 'Change Subscription', 'leaky-paywall' ) ); ?>';
				var nextBtn = document.getElementById('leaky-paywall-registration-next');
				if (nextBtn) nextBtn.textContent = label;
				var checkoutBtn = document.getElementById('checkout');
				if (checkoutBtn) checkoutBtn.textContent = label;
			});
			</script>
			<?php
		}
	}
	?>

	<?php do_action('leaky_paywall_before_registration_form', $level); ?>

	<?php
	if ($level['price'] > 0 && !$one_page_form) {
	?>
		<div class="leaky-paywall-form-steps">
			<div class="leaky-paywall-form-account-setup-step leaky-paywall-form-step active">
				<span class="step-number">1</span>
				<span class="step-title"><?php esc_html_e('Account Setup', 'leaky-paywall'); ?></span>
			</div>
			<div class="leaky-paywall-form-payment-setup-step leaky-paywall-form-step">
				<span class="step-number">2</span>
				<span class="step-title"><?php esc_html_e('Payment', 'leaky-paywall'); ?></span>
			</div>
		</div>
	<?php
	}
	?>



	<form action="" method="POST" name="payment-form" id="leaky-paywall-payment-form" class="leaky-paywall-payment-form">
		<span class="payment-errors"></span>

		<div id="leaky-paywall-registration-errors"></div>

		<div class="leaky-paywall-registration-user-container">

			<?php do_action('leaky_paywall_before_registration_form_user_fields', $level); ?>

			<div class="leaky-paywall-user-fields">

				<h3><?php printf(esc_attr__('Your Details', 'leaky-paywall')); ?></h3>

				<p class="form-row first-name">
					<label for="first_name"><?php printf(esc_attr__('First Name', 'leaky-paywall')); ?> <i class="required">*</i></label>
					<input type="text" size="20" id="first_name" name="first_name" required value="<?php echo esc_attr($first); ?>" />
				</p>

				<p class="form-row last-name">
					<label for="last_name"><?php printf(esc_attr__('Last Name', 'leaky-paywall')); ?> <i class="required">*</i></label>
					<input type="text" size="20" id="last_name" name="last_name" required value="<?php echo esc_attr($last); ?>" />
				</p>

				<p class="form-row email-address">
					<label for="email_address"><?php printf(esc_attr__('Email Address', 'leaky-paywall')); ?> <i class="required">*</i></label>
					<input type="email" size="20" id="email_address" name="email_address" required value="<?php echo esc_attr($email); ?>" <?php echo !empty($email) && !empty($userdata) ? 'disabled="disabled"' : ''; ?> />
				</p>

			</div>

			<?php do_action('leaky_paywall_before_registration_form_account_fields', $level); ?>

			<div class="leaky-paywall-account-fields">

				<?php
				// A logged-in reader has no password to set, and with the username
				// field removed this section is empty. The bare heading above the
				// Next button looked like the form had stalled.
				if ( 'off' === $settings['remove_username_field'] || ! is_user_logged_in() ) :
				?>
					<h3><?php printf(esc_attr__('Account Details', 'leaky-paywall')); ?></h3>
				<?php endif; ?>

				<?php
				if ('off' === $settings['remove_username_field']) {
				?>
					<p class="form-row username">
						<label for="username"><?php printf(esc_attr__('Username', 'leaky-paywall')); ?> <i class="required">*</i></label>
						<input type="text" size="20" name="username" id="username" required value="<?php echo esc_attr($username); ?>" <?php echo !empty($username) && !empty($userdata) ? 'disabled="disabled"' : ''; ?> />
					</p>
				<?php
				}
				?>



				<?php if (!is_user_logged_in()) { ?>

					<p class="form-row password">
						<label for="password"><?php printf(esc_attr__('Password', 'leaky-paywall')); ?> <i class="required">*</i></label>
						<input type="password" size="20" id="password" required name="password" />
					</p>

					<p class="form-row confirm-password">
						<label for="confirm_password"><?php printf(esc_attr__('Confirm Password', 'leaky-paywall')); ?> <i class="required">*</i></label>
						<input type="password" size="20" id="confirm_password" required name="confirm_password" />
					</p>

				<?php } ?>

			</div>

			<?php do_action('leaky_paywall_after_password_registration_field', $level_id, $level); ?>

			<?php
			$tc_settings = get_leaky_paywall_settings();
			if ( 'on' === $tc_settings['enable_terms_and_conditions'] && 0 != $level['price'] && ! $one_page_form ) :
				$tc_text    = $tc_settings['terms_and_conditions_text'];
				$tc_page_id = $tc_settings['page_for_terms'];

				if ( $tc_page_id ) {
					$tc_url  = get_permalink( $tc_page_id );
					$tc_label = preg_replace(
						'/\[(.+?)\]/',
						'<a href="' . esc_url( $tc_url ) . '" target="_blank">$1</a>',
						esc_html( $tc_text )
					);
				} else {
					$tc_label = esc_html( preg_replace( '/\[(.+?)\]/', '$1', $tc_text ) );
				}
			?>
				<div class="leaky-paywall-terms-and-conditions">
					<label>
						<input type="checkbox" name="terms_and_conditions" value="1" />
						<?php echo wp_kses( $tc_label, array( 'a' => array( 'href' => array(), 'target' => array() ) ) ); ?>
					</label>
				</div>
			<?php endif; ?>

			<?php
			if (0 != $level['price'] && !$one_page_form) {
			?>
				<p>
					<button id="leaky-paywall-registration-next" type="button"><?php echo esc_html(leaky_paywall_get_registration_next_text($level)); ?></button>
				</p>
			<?php
			}
			?>


		</div> <!-- leaky-paywall-registration-user-container -->

		<?php
		/**
		 * Filters whether the payment method selector is shown.
		 *
		 * With a single payment method there is nothing to choose, so the
		 * selector is hidden. Its radio stays in the form, checked, so the
		 * method is still submitted and gateway scripts can read it.
		 *
		 * @since 5.3.6
		 *
		 * @param bool  $show     Whether to show the selector.
		 * @param array $gateways Enabled gateways for this level.
		 * @param mixed $level_id The level id.
		 */
		$show_method_selector = apply_filters( 'leaky_paywall_show_payment_method_selector', count( (array) $gateways ) > 1, $gateways, $level_id );
		?>

		<div class="leaky-paywall-registration-payment-container<?php echo $show_method_selector ? '' : ' leaky-paywall-single-payment-method'; ?>">

			<?php

			if ($gateways && 0 != $level['price']) {

				foreach ($gateways as $key => $gateway) {

					echo '<input type="hidden" name="gateway" value="' . esc_attr($key) . '" />';
				}
			} else {
				echo '<input type="hidden" name="gateway" value="free_registration" />';
			}

			?>

			<?php
			if ($level['price'] > 0) {
				$total_price = str_replace(',', '', number_format((float) $level['price'], 2));
			} else {
				$total_price = 0;
			}

			if ($total_price > 0) {
			?>
				<h3><?php printf(esc_attr__('Payment Information', 'leaky-paywall')); ?></h3>
			<?php } ?>

			<?php
			if (leaky_paywall_get_current_mode() === 'test') {
			?>
				<div class="leaky-paywall-test-mode-wrapper">
					<p class="leaky-paywall-test-mode-text">The site is currently in test mode.</p>
				<?php
			}
				?>

				<?php do_action('leaky_paywall_before_registration_submit_field', $gateways, $level_id); ?>

				<?php
				if (leaky_paywall_get_current_mode() === 'test') {
				?>
				</div>
			<?php } ?>

			<?php
			// Show terms here only for free levels or one-page forms (otherwise it's already in step 1).
			$tc_settings = get_leaky_paywall_settings();
			if ( 'on' === $tc_settings['enable_terms_and_conditions'] && ( 0 == $level['price'] || $one_page_form ) ) :
				$tc_text    = $tc_settings['terms_and_conditions_text'];
				$tc_page_id = $tc_settings['page_for_terms'];

				if ( $tc_page_id ) {
					$tc_url  = get_permalink( $tc_page_id );
					$tc_label = preg_replace(
						'/\[(.+?)\]/',
						'<a href="' . esc_url( $tc_url ) . '" target="_blank">$1</a>',
						esc_html( $tc_text )
					);
				} else {
					$tc_label = esc_html( preg_replace( '/\[(.+?)\]/', '$1', $tc_text ) );
				}
			?>
				<div class="leaky-paywall-terms-and-conditions">
					<label>
						<input type="checkbox" name="terms_and_conditions" value="1" />
						<?php echo wp_kses( $tc_label, array( 'a' => array( 'href' => array(), 'target' => array() ) ) ); ?>
					</label>
				</div>
			<?php endif; ?>

			<?php
			$lp_settings = get_leaky_paywall_settings();
			if ( 'on' === $lp_settings['stripe_automatic_tax'] && 'on' === $lp_settings['stripe_billing_address'] ) : ?>
			<div id="lp-order-summary" style="display: none;">
				<div class="lp-order-line lp-order-subtotal">
					<span><?php esc_html_e( 'Subtotal', 'leaky-paywall' ); ?></span>
					<span id="lp-order-subtotal-amount"></span>
				</div>
				<div class="lp-order-line lp-order-tax">
					<span><?php esc_html_e( 'Tax', 'leaky-paywall' ); ?></span>
					<span id="lp-order-tax-amount"></span>
				</div>
				<div class="lp-order-line lp-order-total">
					<span><?php esc_html_e( 'Total', 'leaky-paywall' ); ?></span>
					<span id="lp-order-total-amount"></span>
				</div>
			</div>
			<?php endif; ?>

			<div class="leaky-paywall-checkout-button">
				<button id="leaky-paywall-submit" type="submit"><?php echo esc_html(leaky_paywall_get_registration_checkout_button_text()); ?></button>
			</div>

			<?php do_action('leaky_paywall_after_registration_submit_field', $gateways, $level_id); ?>

		</div> <!-- .leaky-paywall-registration-payment-container -->

		<input type="hidden" name="level_price" value="<?php echo esc_attr($total_price); ?>" />
		<input type="hidden" name="currency" value="<?php echo esc_attr($currency); ?>" />
		<input type="hidden" name="description" value="<?php echo esc_attr($level['label']); ?>" />
		<input type="hidden" name="level_id" id="level-id" value="<?php echo esc_attr($level_id); ?>" />
		<input type="hidden" name="interval" value="<?php echo esc_attr($level['interval']); ?>" />
		<input type="hidden" name="interval_count" value="<?php echo esc_attr($level['interval_count']); ?>" />
		<input type="hidden" name="recurring" value="<?php echo empty($level['recurring']) ? '' : esc_attr($level['recurring']); ?>" />
		<input type="hidden" name="site" value="<?php echo esc_attr($site); ?>" />
		<input type="hidden" name="idem_key" value="<?php echo esc_attr(uniqid()); ?>" />

		<input type="hidden" name="leaky_paywall_register_nonce" value="<?php echo esc_attr(wp_create_nonce('leaky-paywall-register-nonce')); ?>" />

	</form>

	<?php
	if (0 != $level['price'] && !$one_page_form) {
	?>
		<style>
			.leaky-paywall-registration-payment-container {
				display: none;
			}
		</style>
	<?php
	}
	?>

	<style>
		#leaky-paywall-registration-errors {
			display: none;
			padding: .75rem 1.25rem;
			margin: 1rem 0;
			border-radius: .25rem;
			color: #772b35;
			background: #fadddd;
			border: 1px solid #f8cfcf;
		}

		#leaky-paywall-registration-errors p {
			margin: 0;
			font-size: .75em;
		}
	</style>

	<?php do_action('leaky_paywall_after_registration_form', $gateways); ?>

<?php

	$content = ob_get_contents();
	ob_end_clean();

	return $content;
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended
add_shortcode('leaky_paywall_register_form', 'do_leaky_paywall_register_form');

/**
 * Shortcode to show/hide content to an active user, optionally filtered by a comma separated list of level ids
 *
 * @since 4.14.6
 *
 * @param array  $atts Shortcode attributes.
 * @param string $content The content.
 */
function do_leaky_paywall_subscriber_shortcode($atts, $content = null)
{
	$a = shortcode_atts(
		array(
			'levels'  => '',
		),
		$atts
	);

	if (!is_user_logged_in()) {
		$content = '';
	}

	$user     = wp_get_current_user();
	$mode     = leaky_paywall_get_current_mode();
	$site     = leaky_paywall_get_current_site();

	if (leaky_paywall_user_can_bypass_paywall_by_role($user)) {
		return do_shortcode($content);
	}

	$level_id = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_level_id' . $site, true);

	if (!is_numeric($level_id)) {
		$content = '';
	}

	if (!leaky_paywall_user_has_access($user)) {
		$content = '';
	}

	if (!empty($a['levels'])) {

		$match            = false;
		$shortcode_levels = explode(',', $a['levels']);

		foreach ($shortcode_levels as $level) {
			if ($level === $level_id) {
				$match = true;
				break;
			}
		}

		if (!$match) {
			$content = '';
		}
	}

	return do_shortcode($content);
}
add_shortcode('leaky_paywall_subscriber', 'do_leaky_paywall_subscriber_shortcode');


/**
 * Shortcode to show content to a user who isn't an active subscriber
 *
 * @param array  $atts Shortcode attributes.
 * @param string $content The content.
 * @since 4.14.6
 *
 * @return string new content
 */
function do_leaky_paywall_not_subscriber_shortcode($atts, $content = null)
{
	$a = shortcode_atts(
		array(
			'levels'  => '',
		),
		$atts
	);

	if (!is_user_logged_in()) {
		return do_shortcode( $content );
	}

	$user     = wp_get_current_user();
	$mode     = leaky_paywall_get_current_mode();
	$site     = leaky_paywall_get_current_site();

	$level_id = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_level_id' . $site, true);


	if (leaky_paywall_user_can_bypass_paywall_by_role($user)) {
		return;
	}

	if (!is_numeric($level_id)) {
		return do_shortcode( $content );
	}

	if (!leaky_paywall_user_has_access($user)) {
		return do_shortcode( $content );
	}

	if (!empty($a['levels'])) {

		$match            = false;
		$shortcode_levels = explode(',', $a['levels']);

		foreach ($shortcode_levels as $level) {
			if ($level === $level_id) {
				$match = true;
				break;
			}
		}

		if ($match) {
			return do_shortcode($content);
		}
	}
}

add_shortcode('leaky_paywall_not_subscriber', 'do_leaky_paywall_not_subscriber_shortcode');

/**
 * Profile Editor Shortcode
 *
 * Outputs the Leaky Paywall Profile Editor to allow users to amend their details from the
 * front-end.
 *
 * @since 4.14.5
 *
 * @param array  $atts Shortcode attributes.
 * @param string $content The content.
 * @return string Output generated from the profile editor
 */
function leaky_paywall_account_shortcode($atts, $content = null)
{
	ob_start();

	if (is_user_logged_in()) {
		leaky_paywall_get_template('shortcode-account.php');
	} else {
		echo do_shortcode('[leaky_paywall_login]');
	}

	$display = ob_get_clean();

	return $display;
}
add_shortcode('leaky_paywall_account', 'leaky_paywall_account_shortcode');


/**
 * Process a user editing their profile
 *
 * @since 4.14.5
 * @throws Exception The exception message.
 */
function leaky_paywall_process_profile_edit()
{
	if (
		!isset($_POST['leaky_paywall_profile_edit_nonce'])
		|| !wp_verify_nonce(sanitize_key($_POST['leaky_paywall_profile_edit_nonce']), 'leaky_paywall_profile_edit')
	) {
		return;
	}

	$user = wp_get_current_user();

	try {

		$args = array(
			'ID'           => $user->ID,
			'user_login'   => $user->user_login,
			'display_name' => $user->display_name,
			'user_email'   => $user->user_email,
		);

		if (isset($_POST['displayname'])) {
			$args['display_name'] = sanitize_text_field(wp_unslash($_POST['displayname']));
		}

		if (isset($_POST['firstname'])) {
			$args['first_name'] = sanitize_text_field(wp_unslash($_POST['firstname']));
		}

		if (isset($_POST['lastname'])) {
			$args['last_name'] = sanitize_text_field(wp_unslash($_POST['lastname']));
		}

		if (isset($_POST['email'])) {
			if (is_email(wp_unslash($_POST['email']))) {
				$args['user_email'] = sanitize_email(wp_unslash($_POST['email']));
			} else {
				throw new Exception(__('Invalid email address.', 'leaky-paywall'));
			}
		}

		if (!empty($_POST['password1']) && !empty($_POST['password2'])) {
			if ($_POST['password1'] === $_POST['password2']) {
				wp_set_password(sanitize_text_field(wp_unslash($_POST['password1'])), $user->ID);
			} else {
				throw new Exception(__('Passwords do not match.', 'leaky-paywall'));
			}
		}

		$userdata = get_userdata($user->ID);
		$user_id  = wp_update_user($args);

		if (is_wp_error($user_id)) {
			throw new Exception($user_id->get_error_message());
		} else {
			$user = get_userdata($user_id);
			do_action('leaky_paywall_after_profile_changes_saved', $user_id, $args, $userdata);

			if ( $userdata->user_email !== $args['user_email'] ) {
				do_action( 'leaky_paywall_subscriber_email_changed', $user_id, $userdata->user_email, $args['user_email'] );
			}
		}
	} catch (Exception $e) {
		$results = '<div class="leaky_paywall_message error"><p class="error">' . $e->getMessage() . '</p></div>';
	}

	$referrer = isset($_POST['_wp_http_referer']) ? esc_url_raw(wp_unslash($_POST['_wp_http_referer'])) : '';

	wp_safe_redirect(home_url() . $referrer);
	exit();
}
add_action('init', 'leaky_paywall_process_profile_edit');
