<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_List_Builder
{
    public function run()
    {
        self::includes();

        // The modal runs when either part is on. With only the upgrade
        // modal on, it is shown to every reader who hits the paywall,
        // logged in or not, and the email signup is left out.
        if (!self::is_signup_enabled() && !self::is_upgrade_enabled()) {
            return;
        }

        add_action('wp_footer', [$this, 'output_slider']);
        add_action('wp_enqueue_scripts', array($this, 'load_scripts'), 5);

        // Signup creates subscriber accounts; nothing else uses these.
        if (self::is_signup_enabled()) {
            add_action('rest_api_init', [$this, 'register_routes']);
            add_action('after_setup_theme', [$this, 'maybe_hide_admin_bar']);
        }
    }

    /**
     * Whether the email signup modal for logged-out readers is on.
     *
     * @return bool
     */
    public static function is_signup_enabled()
    {
        $settings = get_option('lp-listbuilder', []);

        return !empty($settings['enabled']) && 'on' === $settings['enabled'];
    }

    /**
     * Whether the upgrade modal is on.
     *
     * @return bool
     */
    public static function is_upgrade_enabled()
    {
        $settings = get_option('lp-listbuilder', []);

        return !empty($settings['upgrade_enabled']) && 'on' === $settings['upgrade_enabled'];
    }

    /**
     * Inline HTML allowed in the modal's subheading and terms text: line
     * breaks, bold, italics and links. Used both when the settings are saved
     * and when they are printed.
     *
     * @return array wp_kses() allowed-tags list.
     */
    public static function allowed_text_html()
    {
        return array(
            'br'     => array(),
            'strong' => array(),
            'b'      => array(),
            'em'     => array(),
            'i'      => array(),
            'a'      => array(
                'href'   => true,
                'target' => true,
                'rel'    => true,
            ),
        );
    }

    public function maybe_hide_admin_bar()
    {
        if (!is_user_logged_in()) {
            return;
        }

        $user = wp_get_current_user();

        if (in_array('subscriber', (array) $user->roles, true)) {
            show_admin_bar(false);
        }
    }

    public function output_slider()
    {
        $settings = get_option('lp-listbuilder', []);
        $heading = !empty($settings['heading']) ? $settings['heading'] : 'Enter your email to read this article';
        $subheading = !empty($settings['subheading']) ? $settings['subheading'] : 'Gain access to free articles and additional content.';
        $terms_and_conditions = !empty($settings['terms_and_conditions']) ? $settings['terms_and_conditions'] : 'Yes, I would like to receive top content, special offers, and other updates.';

        $bg_color = !empty($settings['background_color']) ? $settings['background_color'] : '#000000';
        $text_color = !empty($settings['text_color']) ? $settings['text_color'] : '#ffffff';
        $button_color = !empty($settings['button_color']) ? $settings['button_color'] : '#E45637';
        $button_text_color = !empty($settings['button_text_color']) ? $settings['button_text_color'] : '#ffffff';

        $upgrade_heading = !empty($settings['upgrade_heading']) ? $settings['upgrade_heading'] : 'Upgrade your subscription';
        $upgrade_subheading = !empty($settings['upgrade_subheading']) ? $settings['upgrade_subheading'] : 'Get full access to all content.';
        $upgrade_button_text = !empty($settings['upgrade_button_text']) ? $settings['upgrade_button_text'] : 'Upgrade Now';

        $lp_settings = get_leaky_paywall_settings();
        $subscribe_url = ! empty( $lp_settings['page_for_subscription'] ) ? get_permalink( $lp_settings['page_for_subscription'] ) : '';
        $subscribe_url = apply_filters( 'lp_list_builder_upgrade_url', $subscribe_url );

        $signup_enabled = self::is_signup_enabled();

        // Logged-out readers get the upgrade panel with the signup off, or on
        // a post only paid levels can read, and some of them already subscribe.
        $login_url = '';

        $paid_only = is_singular() && leaky_paywall_post_is_paid_only( get_queried_object_id() );

        if ( ( ! $signup_enabled || $paid_only ) && ! is_user_logged_in() ) {
            $login_url = ! empty( $lp_settings['page_for_login'] ) ? get_permalink( $lp_settings['page_for_login'] ) : wp_login_url();
        }

?>

        <style>
            :root {
                --lplb-bg-color: <?php echo esc_attr($bg_color); ?>;
                --lplb-text-color: <?php echo esc_attr($text_color); ?>;
                --lplb-button-color: <?php echo esc_attr($button_color); ?>;
                --lplb-button-text-color: <?php echo esc_attr($button_text_color); ?>;
            }

            /* Inline so the overlay stays hidden even when a performance plugin defers lp-list-builder.css. */
            #lplb-mask, #lplb-portal { visibility: hidden; pointer-events: none; }
            #lplb-mask.is-visible, #lplb-portal.is-visible { visibility: visible; pointer-events: auto; }
        </style>

        <div id="lplb-mask"></div>


        <div id="lplb-portal">
            <div class="Slider__Container">
                <div class="Slider Slider--scrolled">

                    <?php if ( $signup_enabled ) : ?>
                    <div id="lplb-subscribe-panel" class="Slider__InnerContainer Slider__InnerContainer--scrolled">
                        <h2 class="Slider__ExpandedHeader"><?php echo esc_html($heading); ?></h2>
                        <div class="Slider__ExpandedSubHeader"><?php echo wp_kses($subheading, self::allowed_text_html()); ?></div>
                        <div class="Form__Container" data-lp-list-builder>

                            <form class="lp-list-builder__form" data-step="email">
                                <div class="Slider__InputGroup">
                                    <div class="Slider__InputRow">
                                        <label><?php esc_html_e( 'Email Address', 'leaky-paywall' ); ?></label>
                                        <div class="TextField Slider__EmailAddressField">
                                            <input type="email" name="email" value="" required autocomplete="email" placeholder="<?php esc_attr_e( 'Enter your email', 'leaky-paywall' ); ?>" />
                                        </div>
                                    </div>
                                    <button type="submit" class="Slider__ExpandedButton" tabindex="0">
                                        <?php esc_html_e( 'Continue', 'leaky-paywall' ); ?>
                                    </button>
                                    <div class="Slider__Policy">
                                        <p><?php echo wp_kses($terms_and_conditions, self::allowed_text_html()); ?></p>
                                    </div>
                                </div>
                            </form>

                            <div class="lp-list-builder__msg" aria-live="polite"></div>

                        </div>
                    </div>
                    <?php endif; ?>

                    <?php echo self::get_upgrade_panel( $upgrade_heading, $upgrade_subheading, $upgrade_button_text, $subscribe_url, $login_url, $paid_only ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>

                </div>
            </div>
        </div>

    <?php
    }

    /**
     * Build the upgrade panel shown to readers who need a paid level.
     *
     * The wrapper keeps its id and Slider classes so the slide-up and the
     * show/hide in lp-list-builder.js keep working whatever goes inside.
     * Links inside with the Slider__ExpandedButton class record where the
     * nag was shown before navigating (js/script.js).
     *
     * @param string $heading     Upgrade heading from the settings.
     * @param string $subheading  Upgrade subheading from the settings.
     * @param string $button_text Upgrade button text from the settings.
     * @param string $subscribe_url Subscribe page URL, filtered.
     * @param string $login_url   Login URL; empty when the reader is logged in.
     * @param bool   $paid_only   Whether the current post is paid-only.
     * @return string Panel HTML.
     */
    public static function get_upgrade_panel( $heading, $subheading, $button_text, $subscribe_url, $login_url, $paid_only )
    {
        ob_start();
        ?>
                        <h2 class="Slider__ExpandedHeader"><?php echo esc_html($heading); ?></h2>
                        <div class="Slider__ExpandedSubHeader"><?php echo wp_kses($subheading, self::allowed_text_html()); ?></div>
                        <?php if ( $subscribe_url ) : ?>
                            <a href="<?php echo esc_url($subscribe_url); ?>" class="Slider__ExpandedButton" style="display:inline-block;text-align:center;text-decoration:none;">
                                <?php echo esc_html($button_text); ?>
                            </a>
                        <?php endif; ?>
                        <?php if ( $login_url ) : ?>
                            <p class="lplb-upgrade-login" style="margin:12px 0 0;font-size:14px;text-align:center;">
                                <?php esc_html_e( 'Already a subscriber?', 'leaky-paywall' ); ?>
                                <a href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Log in here', 'leaky-paywall' ); ?></a>
                            </p>
                        <?php endif; ?>
        <?php
        $content = ob_get_clean();

        $context = array(
            'heading'       => $heading,
            'subheading'    => $subheading,
            'button_text'   => $button_text,
            'subscribe_url' => $subscribe_url,
            'login_url'     => $login_url,
            'paid_only'     => $paid_only,
        );

        /**
         * Filters the inner HTML of the List Builder upgrade panel.
         *
         * @param string $content Default panel HTML.
         * @param array  $context Heading, subheading, button_text, subscribe_url,
         *                        login_url (empty when logged in) and paid_only.
         */
        $content = apply_filters( 'lp_list_builder_upgrade_panel_html', $content, $context );

        /**
         * Filters the CSS classes on the List Builder upgrade panel wrapper.
         *
         * @param string[] $classes Wrapper classes.
         * @param array    $context Same as lp_list_builder_upgrade_panel_html.
         */
        $classes = (array) apply_filters( 'lp_list_builder_upgrade_panel_classes', array( 'Slider__InnerContainer', 'Slider__InnerContainer--scrolled' ), $context );

        return '<div id="lplb-upgrade-panel" class="' . esc_attr( implode( ' ', array_map( 'sanitize_html_class', $classes ) ) ) . '" style="display:none;">'
            . wp_kses_post( $content )
            . '</div>';
    }

    /**
     * Check whether DOI OTP mode is active for List Builder signups.
     *
     * @return bool
     */
    public static function is_otp_mode_enabled()
    {
        if ( ! class_exists( 'LP_DOI_OTP_Service' ) ) {
            return false;
        }

        $lb_settings = get_option( 'lp-listbuilder', array() );

        return ! empty( $lb_settings['require_email_verification'] ) && 'on' === $lb_settings['require_email_verification'];
    }

    /**
     * Minimum password length for List Builder signups and password resets.
     *
     * @return int
     */
    public static function get_min_password_length()
    {
        return max( 1, absint( apply_filters( 'lp_list_builder_min_password_length', 4 ) ) );
    }

    /**
     * REST handler: request an OTP code for the given email.
     *
     * Intentionally returns the same success response regardless of whether
     * the email is already registered, to prevent enumeration.
     */
    public static function handle_request_otp( $request )
    {
        if ( ! self::is_otp_mode_enabled() ) {
            return new WP_REST_Response( array(
                'ok'    => false,
                'error' => 'otp_disabled',
                'message' => __( 'Email verification is not enabled.', 'leaky-paywall' ),
            ), 400 );
        }

        $email = sanitize_email( $request->get_param( 'email' ) );

        if ( empty( $email ) || ! is_email( $email ) ) {
            return new WP_REST_Response( array(
                'ok'    => false,
                'error' => 'invalid_email',
                'message' => __( 'Please enter a valid email address.', 'leaky-paywall' ),
            ), 400 );
        }

        // Always send a code, even if the email is already registered.
        // The signup endpoint will handle the "already registered" case
        // after the code is verified — this prevents email enumeration.
        $result = LP_DOI_OTP_Service::request_code( $email );

        if ( ! $result['success'] ) {
            return new WP_REST_Response( array(
                'ok'    => false,
                'error' => 'request_failed',
                'message' => $result['message'],
            ), 429 );
        }

        return new WP_REST_Response( array(
            'ok'    => true,
            'message' => $result['message'],
        ), 200 );
    }

    /**
     * REST handler: verify an OTP code for the given email.
     */
    public static function handle_verify_otp( $request )
    {
        if ( ! self::is_otp_mode_enabled() ) {
            return new WP_REST_Response( array(
                'ok'    => false,
                'error' => 'otp_disabled',
                'message' => __( 'Email verification is not enabled.', 'leaky-paywall' ),
            ), 400 );
        }

        $email = sanitize_email( $request->get_param( 'email' ) );
        $code  = sanitize_text_field( $request->get_param( 'code' ) );

        if ( empty( $email ) || ! is_email( $email ) ) {
            return new WP_REST_Response( array(
                'ok'    => false,
                'error' => 'invalid_email',
                'message' => __( 'Please enter a valid email address.', 'leaky-paywall' ),
            ), 400 );
        }

        $result = LP_DOI_OTP_Service::verify_code( $email, $code );

        if ( ! $result['success'] ) {
            return new WP_REST_Response( array(
                'ok'    => false,
                'error' => 'verify_failed',
                'message' => $result['message'],
            ), 400 );
        }

        return new WP_REST_Response( array(
            'ok'    => true,
            'message' => $result['message'],
        ), 200 );
    }

    public static function handle_flow($request)
    {

        $email = sanitize_email($request->get_param('email'));

        if (empty($email) || ! is_email($email)) {
            return new WP_REST_Response([
                'ok'    => false,
                'error' => 'invalid_email',
                'message' => __( 'Please enter a valid email address.', 'leaky-paywall' ),
            ], 400);
        }

        $user = get_user_by('email', $email);

        // FLOW A: existing user -> show a password field so they can log in
        if ($user instanceof WP_User) {
            return new WP_REST_Response([
                'ok'    =>  true,
                'step'  =>  'password',
                'email' =>  $email,
                'heading' => __( 'Welcome back', 'leaky-paywall' ),
                'subheading' => __( 'Enter your password to log in.', 'leaky-paywall' ),
                'form_html' => self::render_password_step_form($email)
            ], 200);
        }

        // FLOW B: user does not exist -> show a password field so they can sign up
        return new WP_REST_Response([
            'ok'    =>  true,
            'step'  => 'signup',
            'email' => $email,
            'heading' => __( 'Create a password', 'leaky-paywall' ),
            'subheading' => '',
            'form_html' => self::render_signup_step_form($email)
        ]);
    }

    public static function handle_signup($request)
    {

        $email = sanitize_email($request->get_param('email'));
        $password = $request->get_param('password');
        $current_url = $request->get_param('current_url');

        if (empty($email) || ! is_email($email)) {
            return new WP_REST_Response([
                'ok'    => false,
                'error' => 'invalid_email',
                'message' => __( 'Please enter a valid email address.', 'leaky-paywall' ),
            ], 400);
        }

        $min_length = self::get_min_password_length();

        if (strlen((string) $password) < $min_length) {
            return new WP_REST_Response([
                'ok'    => false,
                'error' => 'weak_password',
                /* translators: %d: minimum password length */
                'message'   => sprintf( __( 'Password must be at least %d characters.', 'leaky-paywall' ), $min_length ),
            ]);
        }

        if ( ! empty( $request->get_param('website') ) ) {
            return new WP_REST_Response([
                'ok'      => false,
                'error'   => 'honeypot',
                'message' => __( 'Registration could not be completed.', 'leaky-paywall' ),
            ], 400);
        }

        $validation_error = apply_filters( 'lp_list_builder_signup_validation', '', $request );
        if ( ! empty( $validation_error ) ) {
            return new WP_REST_Response([
                'ok'      => false,
                'error'   => 'validation_failed',
                'message' => $validation_error,
            ], 400);
        }

        // When OTP mode is on, require a valid verification flag before creating the user.
        // This check runs before the email_exists() check so enumeration is still blocked
        // (attackers can't learn if an email is registered without first verifying it).
        if ( self::is_otp_mode_enabled() ) {
            if ( ! LP_DOI_OTP_Service::is_email_verified( $email ) ) {
                return new WP_REST_Response( array(
                    'ok'    => false,
                    'error' => 'email_not_verified',
                    'message' => __( 'Please verify your email address first.', 'leaky-paywall' ),
                ), 400 );
            }
        }

        if (email_exists($email)) {
            return new WP_REST_Response([
                'ok'    => false,
                'error' => 'email_exists',
                'message'   => __( 'An account with that email already exists. Please sign in instead.', 'leaky-paywall' ),
            ], 409);
        }

        $username = self::generate_unique_username_from_email($email);

        $lb_settings = get_option('lp-listbuilder', []);
        $level_id = isset($lb_settings['level_id']) ? absint($lb_settings['level_id']) : 0;
        $level = get_leaky_paywall_subscription_level($level_id);

        $subscriber_data = array(
            'email' => $email,
            'login' => $username,
            'password'  => $password,
            'first_name' => '',
            'last_name'    => '',
            'level_id'    => $level_id,
            'description' => '',
            'created'    => gmdate('Y-m-d H:i:s'),
            'price'    => 0,
            'interval_count' => isset($level['subscription_length_type']) && 'unlimited' === $level['subscription_length_type'] ? 0 : $level['interval_count'],
            'interval'    => isset($level['subscription_length_type']) && 'unlimited' === $level['subscription_length_type'] ? '' : $level['interval'],
            'new_user'    => true,
            'payment_gateway'    => 'Free Registration',
            'payment_status'    => 'active',
            'site'    => leaky_paywall_get_current_site(),
            'mode' => leaky_paywall_get_current_mode()
        );

        $user_id = leaky_paywall_new_subscriber(NULL, $email, '', $subscriber_data);

        if (is_wp_error($user_id)) {
            return new WP_REST_Response([
                'ok'    => false,
                'error' => 'user_create_failed',
                'message'   => $user_id->get_error_message()
            ], 400);
        }

        $subscriber_data['user_id'] = $user_id;

        $transaction                       = new LP_Transaction($subscriber_data);
        $transaction_id                    = $transaction->create();
        $subscriber_data['transaction_id'] = $transaction_id;

        // Attribute the conversion to the post the user was on when they signed up,
        // so it appears in the dashboard's Top Content — Free Conversions report.
        // Prefer the post ID sent straight from the page; fall back to resolving
        // the URL with its query string stripped, since url_to_postid() returns 0
        // for tagged links (e.g. ?utm_source=...), which loses attribution for
        // traffic arriving from social and newsletters.
        $nag_location_id = absint( $request->get_param( 'nag_loc' ) );

        if ( ! $nag_location_id || ! get_post( $nag_location_id ) ) {
            $nag_location_id = 0;
            if ( ! empty( $current_url ) ) {
                $clean_url       = strtok( $current_url, '?' );
                $nag_location_id = url_to_postid( $clean_url );
            }
        }

        if ( $nag_location_id ) {
            update_post_meta( $transaction_id, '_nag_location_id', $nag_location_id );
        }

        leaky_paywall_cleanup_incomplete_user($subscriber_data['email']);

        // Consume the OTP verification flag (if any) so it can't be reused.
        if ( self::is_otp_mode_enabled() ) {
            LP_DOI_OTP_Service::consume_verification( $email );
        }

        // Send email notifications.
        leaky_paywall_email_subscription_status($user_id, 'new', $subscriber_data);

        wp_set_current_user($user_id);
        wp_set_auth_cookie($user_id, true);

        do_action('leaky_paywall_after_process_registration', $subscriber_data);

        $restrictions = new Leaky_Paywall_Restrictions();
        $restrictions->clear_cookie();

        $redirect = esc_url_raw($current_url);

        return new WP_REST_Response([
            'ok'    => true,
            'user_id'   => $user_id,
            'redirect'  => $redirect
        ]);
    }

    public static function handle_login($request)
    {

        $email = sanitize_email($request->get_param('email'));
        $password = $request->get_param('password');
        $current_url = $request->get_param('current_url');

        if (empty($email) || ! is_email($email)) {
            return new WP_REST_Response([
                'ok'    => false,
                'error' => 'invalid_email',
                'message' => __( 'Please enter a valid email address.', 'leaky-paywall' ),
            ], 400);
        }

        $user = get_user_by('email', $email);

        if (! ($user instanceof WP_User)) {
            return new WP_REST_Response([
                'ok' => false,
                'error' => 'no_user',
                'message' => __( 'No account found for that email. Please create an account.', 'leaky-paywall' ),
            ], 404);
        }

        $creds = [
            'user_login'    => $user->user_login,
            'user_password' => $password,
            'remember'  => true,
        ];

        $logged_in = wp_signon($creds, is_ssl());

        if (is_wp_error($logged_in)) {
            return new WP_REST_Response([
                'ok' => false,
                'error' => 'invalid_credentials',
                'message' => __( 'Incorrect email or password.', 'leaky-paywall' ),
            ], 401);
        }

        wp_set_current_user($logged_in->ID);
        wp_set_auth_cookie($logged_in->ID, true, is_ssl());

        $redirect = esc_url_raw($current_url);

        return new WP_REST_Response([
            'ok'    => true,
            'user_id'   => $logged_in->ID,
            'redirect'  => $redirect
        ], 200);
    }

    public function handle_password_reset_request($request)
    {

        $email_param = $request->get_param('email');
        $email = sanitize_email($email_param);

        $heading = __( 'Check your email', 'leaky-paywall' );
        $subheading = __( 'If an account exists for that email, we sent a 6-digit verification code.', 'leaky-paywall' );

        $generic_ok = new WP_REST_Response([
            'ok'         => true,
            'step'       => 'reset_code',
            'heading'    => $heading,
            'subheading' => $subheading,
            'form_html'  => $this->render_reset_code_form($email),
        ], 200);

        if (empty($email) || !is_email($email)) {
            return $generic_ok;
        }

        $user = get_user_by('email', $email);

        if (!($user instanceof WP_User)) {
            return $generic_ok;
        }

        /* translators: %s: email address */
        $subheading = sprintf( __( 'We sent a 6-digit code to %s (expires in 10 minutes).', 'leaky-paywall' ), $email );

        $user_id = $user->ID;

        $state_key = $this->reset_state_key($user_id);
        $existing = get_transient($state_key);
        if (is_array($existing) && !empty($existing['sent_at']) && (time() - (int)$existing['sent_at'] < 30)) {
            $subheading = __( 'Please wait a moment before requesting another code.', 'leaky-paywall' );
            return new WP_REST_Response([
                'ok'         => true,
                'step'       => 'reset_code',
                'heading'    => $heading,
                'subheading' => $subheading,
                'form_html'  => $this->render_reset_code_form($email),
            ], 200);
        }

        $code = $this->generate_6_digit_code();

        $hash = wp_hash_password($code);

        set_transient($state_key, [
            'code_hash' => $hash,
            'expires'   => time() + 10 * MINUTE_IN_SECONDS,
            'attempts'  => 0,
            'sent_at'   => time(),
        ], 10 * MINUTE_IN_SECONDS);

        $subject = __( 'Your Verification Code', 'leaky-paywall' );
        /* translators: %s: 6-digit verification code */
        $message = sprintf( __( "Your verification code is: %s\n\nThis code expires in 10 minutes.", 'leaky-paywall' ), $code );

        wp_mail($email, $subject, $message);

        /* translators: %s: email address */
        $subheading = sprintf( __( 'We sent a 6-digit code to %s (expires in 10 minutes).', 'leaky-paywall' ), $email );

        return new WP_REST_Response([
            'ok'         => true,
            'step'       => 'reset_code',
            'heading'    => $heading,
            'subheading' => $subheading,
            'form_html'  => $this->render_reset_code_form($email),
        ], 200);
    }

    public function handle_password_reset_verify($request)
    {
        $email_param = $request->get_param('email');
        $email = sanitize_email($email_param);

        $code_param = $request->get_param('code');
        $code = preg_replace('/\D+/', '', $code_param);

        if (empty($email) || !is_email($email) || strlen($code) !== 6) {
            return new WP_REST_Response([
                'ok' => false,
                'message' => __( 'Invalid code.', 'leaky-paywall' ),
            ], 400);
        }

        $user = get_user_by('email', $email);

        if (!($user instanceof WP_User)) {
            return new WP_REST_Response(['ok' => false, 'message' => __( 'Invalid code.', 'leaky-paywall' )], 400);
        }

        $user_id = (int) $user->ID;
        $state_key = $this->reset_state_key($user_id);
        $state = get_transient($state_key);

        if (!is_array($state) || empty($state['code_hash']) || empty($state['expires']) || time() > (int)$state['expires']) {
            return new WP_REST_Response(['ok' => false, 'message' => __( 'Code expired. Please request a new one.', 'leaky-paywall' )], 400);
        }

        $attempts = (int)($state['attempts'] ?? 0);
        if ($attempts >= 8) {
            return new WP_REST_Response(['ok' => false, 'message' => __( 'Too many attempts. Request a new code.', 'leaky-paywall' )], 429);
        }

        $state['attempts'] = $attempts + 1;
        set_transient($state_key, $state, max(60, (int)$state['expires'] - time()));

        if (!wp_check_password($code, (string)$state['code_hash'], $user_id)) {
            return new WP_REST_Response(['ok' => false, 'message' => __( 'Invalid code.', 'leaky-paywall' )], 400);
        }

        $token = wp_generate_password(32, false, false);
        set_transient($this->reset_token_key($user_id), [
            'token'   => $token,
            'expires' => time() + 10 * MINUTE_IN_SECONDS,
        ], 10 * MINUTE_IN_SECONDS);

        // Clear the code state
        delete_transient($state_key);

        $heading = __( 'Set a new password', 'leaky-paywall' );
        $subheading = __( 'Choose a new password for your account.', 'leaky-paywall' );

        return new WP_REST_Response([
            'ok'         => true,
            'step'       => 'reset_new_password',
            'heading'    => $heading,
            'subheading' => $subheading,
            'form_html'  => $this->render_reset_new_password_form($email, $token),
        ], 200);
    }

    public function handle_password_reset_confirm($request)
    {
        $email_param = $request->get_param('email');
        $email = sanitize_email((string) $email_param);

        $token_param = $request->get_param('token');
        $token = (string) $token_param;

        $pass_param = $request->get_param('password');
        $password = (string) $pass_param;

        if (empty($email) || !is_email($email) || empty($token) || strlen($password) < self::get_min_password_length()) {
            return new WP_REST_Response(['ok' => false, 'message' => __( 'Invalid request.', 'leaky-paywall' )], 400);
        }

        $user = get_user_by('email', $email);
        if (!($user instanceof WP_User)) {
            return new WP_REST_Response(['ok' => false, 'message' => __( 'Invalid request.', 'leaky-paywall' )], 400);
        }

        $user_id = (int) $user->ID;
        $stored = get_transient($this->reset_token_key($user_id));

        if (!is_array($stored) || empty($stored['token']) || empty($stored['expires']) || time() > (int)$stored['expires']) {
            return new WP_REST_Response(['ok' => false, 'message' => __( 'Reset session expired. Please request a new code.', 'leaky-paywall' )], 400);
        }

        if (!hash_equals((string)$stored['token'], $token)) {
            return new WP_REST_Response(['ok' => false, 'message' => __( 'Invalid reset session.', 'leaky-paywall' )], 400);
        }

        wp_set_password($password, $user_id);

        wp_set_current_user($user_id);
        wp_set_auth_cookie($user_id, true, is_ssl());

        delete_transient($this->reset_token_key($user_id));

        $heading = __( 'All set', 'leaky-paywall' );
        $subheading = __( 'Your password has been updated.', 'leaky-paywall' );

        $success_html = '<div class="lp-inline-auth__success" aria-live="polite"><p><strong>' . esc_html__( 'Password updated.', 'leaky-paywall' ) . '</strong></p><p>' . esc_html__( 'You can continue.', 'leaky-paywall' ) . '</p></div>';

        return new WP_REST_Response([
            'ok'         => true,
            'step'       => 'reset_done',
            'heading'    => $heading,
            'subheading' => $subheading,
            'form_html'  => $success_html,
        ], 200);
    }

    private static function generate_unique_username_from_email($email)
    {
        $base = sanitize_user(preg_replace('/@.+$/', '', $email), true);

        if (empty($base)) {
            $base = 'user';
        }

        $username = $base;
        $i = 0;

        while (username_exists($username)) {
            $i++;
            $username = $base . $i;
            if ($i > 1000) {
                $username = $base . '_' . wp_generate_password(6, false, false);
                break;
            }
        }

        return $username;
    }

    public static function render_password_step_form($email)
    {
        ob_start(); ?>

        <form class="lp-list-builder-auth__form" data-step="password">

            <div class="Slider__InputRow">
                <label><?php esc_html_e( 'Email Address', 'leaky-paywall' ); ?></label>
                <div class="TextField Slider__EmailAddressField">
                    <input type="email" name="email" required autocomplete="email" value="<?php echo esc_attr($email); ?>" />
                </div>
            </div>

            <div class="Slider__InputRow">
                <label><?php esc_html_e( 'Password', 'leaky-paywall' ); ?></label>
                <div class="TextField Slider__PasswordField">
                    <input type="password" name="password" required autocomplete="current-password" />
                </div>
            </div>

            <p class="lp-list-builder__subtle">
                <a href="#" data-action="forgot-password"><?php esc_html_e( 'Forgot your password?', 'leaky-paywall' ); ?></a>
            </p>

            <button type="submit" class="Slider__ExpandedButton"><?php esc_html_e( 'Log in', 'leaky-paywall' ); ?></button>
        </form>

    <?php
        return ob_get_clean();
    }

    public static function render_signup_step_form($email)
    {
        ob_start(); ?>

        <form class="lp-list-builder-auth__form" data-step="signup">
            <div class="Slider__InputRow">
                <label><?php esc_html_e( 'Email Address', 'leaky-paywall' ); ?></label>
                <div class="TextField Slider__EmailAddressField">
                    <input type="email" name="email" required autocomplete="email" value="<?php echo esc_attr($email); ?>" />
                </div>
            </div>

            <div class="Slider__InputRow">
                <label><?php esc_html_e( 'Password', 'leaky-paywall' ); ?></label>
                <div class="TextField Slider__PasswordField">
                    <input type="password" name="password" required autocomplete="new-password" minlength="<?php echo esc_attr( self::get_min_password_length() ); ?>" />
                </div>
            </div>

            <?php
            /**
             * Fires after the password field, before the terms text, for
             * fields readers fill in. Widgets that belong next to the
             * button, such as captchas, use lp_list_builder_signup_form_fields.
             *
             * @since 5.3.11
             *
             * @param string $email The reader's email address.
             */
            do_action( 'lp_list_builder_signup_form_before_terms', $email );

            $lp_settings     = get_leaky_paywall_settings();
            $tc_enabled      = ! empty( $lp_settings['enable_terms_and_conditions'] ) && 'on' === $lp_settings['enable_terms_and_conditions'];
            $signup_tc_text  = '';

            if ( $tc_enabled && ! empty( $lp_settings['terms_and_conditions_text'] ) ) {
                $tc_text    = $lp_settings['terms_and_conditions_text'];
                $tc_page_id = ! empty( $lp_settings['page_for_terms'] ) ? $lp_settings['page_for_terms'] : 0;

                if ( $tc_page_id ) {
                    $tc_url         = get_permalink( $tc_page_id );
                    $signup_tc_text = preg_replace(
                        '/\[(.+?)\]/',
                        '<a href="' . esc_url( $tc_url ) . '" target="_blank">$1</a>',
                        esc_html( $tc_text )
                    );
                } else {
                    $signup_tc_text = esc_html( preg_replace( '/\[(.+?)\]/', '$1', $tc_text ) );
                }
            } else {
                $signup_tc_text = esc_html__( 'By creating an account, you agree to the Terms of Sale, Terms of Service, and Privacy Policy.', 'leaky-paywall' );
            }

            $signup_tc_text = apply_filters( 'lp_list_builder_signup_terms_text', $signup_tc_text );
            ?>
            <p><?php echo wp_kses( $signup_tc_text, array( 'a' => array( 'href' => array(), 'target' => array() ) ) ); ?></p>

            <input name="website" type="text" value="" autocomplete="off" tabindex="-1" style="display:none !important; position:absolute; left:-9999px;" />

            <?php do_action( 'lp_list_builder_signup_form_fields', $email ); ?>

            <button type="submit" class="Slider__ExpandedButton"><?php esc_html_e( 'Create account', 'leaky-paywall' ); ?></button>

        </form>

    <?php
        return ob_get_clean();
    }

    public static function render_reset_code_form($email)
    {
        ob_start(); ?>

        <form class="lp-list-builder-auth__form" data-step="reset-code">

            <input type="hidden" name="email" value="<?php echo esc_attr($email); ?>" />

            <div class="Slider__InputRow">
                <label>
                    <?php esc_html_e( 'Verification code', 'leaky-paywall' ); ?>
                </label>
                <div class="TextField Slider__VerficationField">
                    <input type="text"
                        name="code"
                        inputmode="numeric"
                        pattern="\d{6}"
                        maxlength="6"
                        required
                        autocomplete="one-time-code" />
                </div>
            </div>

            <button type="submit" class="Slider__ExpandedButton"><?php esc_html_e( 'Verify code', 'leaky-paywall' ); ?></button>

        </form>

    <?php
        return ob_get_clean();
    }

    public function render_reset_new_password_form($email, $token)
    {
        ob_start(); ?>
        <form class="lp-list-builder-auth__form" data-step="reset-new-password">
            <input type="hidden" name="email" value="<?php echo esc_attr($email); ?>" />
            <input type="hidden" name="token" value="<?php echo esc_attr($token); ?>" />

            <div class="Slider__InputRow">
                <label>
                    <?php esc_html_e( 'New password', 'leaky-paywall' ); ?>
                </label>
                <div class="TextField Slider__ResetNewField">
                    <input type="password"
                        name="password"
                        minlength="<?php echo esc_attr( self::get_min_password_length() ); ?>"
                        required
                        autocomplete="new-password" />
                </div>
            </div>

            <button type="submit" class="Slider__ExpandedButton"><?php esc_html_e( 'Set new password', 'leaky-paywall' ); ?></button>
        </form>
<?php
        return (string) ob_get_clean();
    }

    public function load_scripts()
    {

        wp_enqueue_style('lp-list-builder', LEAKY_PAYWALL_URL . 'css/lp-list-builder.css', array(), LEAKY_PAYWALL_VERSION);

        wp_register_script(
            'lp-list-builder',
            LEAKY_PAYWALL_URL . 'js/lp-list-builder.js',
            [],
            LEAKY_PAYWALL_VERSION,
            true
        );

        $lp_settings = get_leaky_paywall_settings();
        $subscribe_page_url = ! empty( $lp_settings['page_for_subscription'] ) ? get_permalink( $lp_settings['page_for_subscription'] ) : '';

        wp_add_inline_script('lp-list-builder', 'window.LP_LIST_BUILDER = ' . wp_json_encode([
            'flowUrl'   => esc_url_raw(rest_url('lp-list-builder/v1/flow')),
            'signupUrl' => esc_url_raw(rest_url('lp-list-builder/v1/signup')),
            'loginUrl'  => esc_url_raw(rest_url('lp-list-builder/v1/login')),
            'requestOtpUrl'    => esc_url_raw(rest_url('lp-list-builder/v1/request-otp')),
            'verifyOtpUrl'     => esc_url_raw(rest_url('lp-list-builder/v1/verify-otp')),
            'pwResetRequestUrl' => esc_url_raw(rest_url('lp-list-builder/v1/password-reset/request')),
            'pwResetVerifyUrl'  => esc_url_raw(rest_url('lp-list-builder/v1/password-reset/verify')),
            'pwResetConfirmUrl' => esc_url_raw(rest_url('lp-list-builder/v1/password-reset/confirm')),
            'subscribeUrl'     => esc_url_raw( $subscribe_page_url ),
            'upgradeEnabled'   => self::is_upgrade_enabled(),
            'signupEnabled'    => self::is_signup_enabled(),
            'otpEnabled'       => self::is_otp_mode_enabled(),
        ]) . ';', 'before');

        wp_enqueue_script('lp-list-builder');
    }


    public function register_routes()
    {

        // handle beginning of the journey
        register_rest_route('lp-list-builder/v1', '/flow', [
            'methods'   =>  'POST',
            'callback'  =>  [$this, 'handle_flow'],
            'permission_callback'   =>  '__return_true',
            'args'  => [
                'email' =>  [
                    'type'  => 'string',
                    'required'  => true,
                ]
            ]
        ]);

        // handle new signups
        register_rest_route('lp-list-builder/v1', '/signup', [
            'methods'   =>  'POST',
            'callback'  =>  [$this, 'handle_signup'],
            'permission_callback'   => '__return_true',
            'args'  => [
                'email' => [
                    'type'  => 'string',
                    'required'  => true,
                ],
                'password' => [
                    'type'  => 'string',
                    'required'  => true,
                ],
                'current_url'   => [
                    'type'  => 'string',
                    'required'  => true
                ],
                'nag_loc'   => [
                    'type'      => 'integer',
                    'required'  => false,
                    'sanitize_callback' => 'absint',
                ]
            ]
        ]);

        // handle login
        register_rest_route('lp-list-builder/v1', '/login', [
            'methods'   =>  'POST',
            'callback'  => [$this, 'handle_login'],
            'permission_callback'   => '__return_true',
            'args'  =>  [
                'email' => [
                    'type'  => 'string',
                    'required'  => true,
                ],
                'password' => [
                    'type'  => 'string',
                    'required'  => true,
                ],
                'current_url'   => [
                    'type'  => 'string',
                    'required'  => true,
                ]
            ]
        ]);

        register_rest_route('lp-list-builder/v1', '/request-otp', [
            'methods'   => 'POST',
            'callback'  => [$this, 'handle_request_otp'],
            'permission_callback'   => '__return_true',
            'args'  => [
                'email' => ['required' => true]
            ]
        ]);

        register_rest_route('lp-list-builder/v1', '/verify-otp', [
            'methods'   => 'POST',
            'callback'  => [$this, 'handle_verify_otp'],
            'permission_callback'   => '__return_true',
            'args'  => [
                'email' => ['required' => true],
                'code'  => ['required' => true]
            ]
        ]);

        register_rest_route('lp-list-builder/v1', '/password-reset/request', [
            'methods'   => 'POST',
            'callback'  => [$this, 'handle_password_reset_request'],
            'permission_callback'   => '__return_true',
            'args'  => [
                'email' => ['required' => true]
            ]
        ]);

        register_rest_route('lp-list-builder/v1', '/password-reset/verify', [
            'methods'   => 'POST',
            'callback'  => [$this, 'handle_password_reset_verify'],
            'permission_callback'   => '__return_true',
            'args'  => [
                'email' => ['required'  => true],
                'code'  => ['required'  => true]
            ]
        ]);

        register_rest_route('lp-list-builder/v1', '/password-reset/confirm', [
            'methods'   => 'POST',
            'callback'  => [$this, 'handle_password_reset_confirm'],
            'permission_callback'   => '__return_true',
            'args'  => [
                'email' => ['required' => true],
                'token' => ['required' => true],
                'password'  => ['required' => true]
            ]
        ]);
    }

    private function reset_state_key($user_id)
    {
        return 'lplb_pwreset_state_' . $user_id;
    }

    private function reset_token_key($user_id)
    {
        return 'lplb_pwreset_token_' . $user_id;
    }

    private function generate_6_digit_code()
    {
        return str_pad(wp_rand(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function includes()
    {
        require_once LEAKY_PAYWALL_PATH . 'include/list-builder/settings.php';
    }
}

$lp_list_builder = new LP_List_Builder();
$lp_list_builder->run();
