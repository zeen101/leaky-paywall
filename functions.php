<?php

/**
 * All helper functions used with Leaky Paywall
 *
 * @package Leaky Paywall
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if (!function_exists('get_leaky_paywall_settings')) {

	/**
	 * Helper function to get Leaky Paywall settings for current site
	 *
	 * @since 1.0.0
	 *
	 * @return mixed Value set for the Leaky paywall settings.
	 */
	function get_leaky_paywall_settings()
	{
		$settings = new Leaky_Paywall_Settings();
		return $settings->get_settings();
	}
}

if (!function_exists('update_leaky_paywall_settings')) {

	/**
	 * Helper function to save zeen101's Leaky Paywall settings for current site
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings The settings array.
	 * @return mixed Value set for the issuem options.
	 */
	function update_leaky_paywall_settings($settings)
	{

		$lp_settings = new Leaky_Paywall_Settings();
		$lp_settings->update_settings($settings);
	}
}

if (!function_exists('is_multisite_premium')) {
	/**
	 * Check if multisite
	 */
	function is_multisite_premium()
	{
		if (is_multisite()) {
			return true;
		}
		return false;
	}
}



if (!function_exists('is_level_deleted')) {
	/**
	 * Check if a level is deleted
	 *
	 * @param integer $level_id The level id.
	 * @return bool
	 */
	function is_level_deleted($level_id)
	{

		$level = get_leaky_paywall_subscription_level($level_id);

		if (isset($level['deleted']) && $level['deleted'] > 0) {
			return true;
		}

		return false;
	}
}

function is_level_hidden($level)
{
	if (isset($level['hide_registration_form']) && $level['hide_registration_form'] == 'on') {
		return true;
	}
	return false;
}

if (!function_exists('get_leaky_paywall_subscribers_site_id_by_subscriber_id')) {
	/**
	 * Get subscriber's site id by their subscriber id
	 *
	 * @param string $subscriber_id The subscriber's subscriber id.
	 * @param string $mode The payment mode.
	 * @return string The site id
	 */
	function get_leaky_paywall_subscribers_site_id_by_subscriber_id($subscriber_id, $mode = false)
	{
		$site_id = '';
		if (empty($mode)) {
			$settings = get_leaky_paywall_settings();
			$mode     = leaky_paywall_get_current_mode();
		}

		if (is_multisite_premium()) {
			global $wpdb;
			$results = $wpdb->get_col(
				$wpdb->prepare(
					"
					SELECT      $wpdb->usermeta.meta_key
					FROM        $wpdb->usermeta
					WHERE       $wpdb->usermeta.meta_key LIKE %s
					            AND $wpdb->usermeta.meta_value = %s
					",
					'_issuem_leaky_paywall_' . $mode . '_subscriber_id%',
					$subscriber_id
				)
			);
			if (!empty($results)) {
				foreach ($results as $result) {
					if (preg_match('/_issuem_leaky_paywall_' . $mode . '_subscriber_id(_(.+))/', $result, $matches)) {
						return $matches[2]; // should be the site ID that matches for this subscriber_id.
					}
				}
			}
		}

		return $site_id;
	}
}

if (!function_exists('leaky_paywall_get_subscriber_blog_id_by_subscriber_id')) {
	/**
	 * Get the blog id of the site that owns a gateway customer.
	 *
	 * Unlike get_leaky_paywall_subscribers_site_id_by_subscriber_id(), this can
	 * report the main site. The main site stores its subscriber meta without a
	 * site suffix, so the suffixed scan cannot see it and returns an empty string
	 * both for "main site" and for "not found".
	 *
	 * Used by inbound handlers (gateway webhooks and anything else without an
	 * ambient site) that need to switch to the owning site before doing work.
	 *
	 * @since 5.1.x
	 *
	 * @param string $subscriber_id The gateway customer id (e.g. a Stripe cus_ id).
	 * @param string $mode          The payment mode. Defaults to the current mode.
	 * @return int Blog id, or 0 if no site in the network has this customer.
	 */
	function leaky_paywall_get_subscriber_blog_id_by_subscriber_id($subscriber_id, $mode = '')
	{
		if (!is_multisite_premium() || empty($subscriber_id)) {
			return 0;
		}

		if (empty($mode)) {
			$mode = leaky_paywall_get_current_mode();
		}

		$site_id = get_leaky_paywall_subscribers_site_id_by_subscriber_id($subscriber_id, $mode);

		if ($site_id) {
			return (int) $site_id;
		}

		// Fall back to the unsuffixed key, which only the main site uses. Query
		// usermeta directly rather than via get_users(): on multisite WP_User_Query
		// is scoped to the current blog's members, so it would miss a subscriber
		// who belongs to a different site.
		global $wpdb;

		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT user_id FROM $wpdb->usermeta WHERE meta_key = %s AND meta_value = %s LIMIT 1",
				'_issuem_leaky_paywall_' . $mode . '_subscriber_id',
				$subscriber_id
			)
		);

		return $found ? (int) get_main_site_id() : 0;
	}
}

if (!function_exists('get_leaky_paywall_subscribers_site_id_by_subscriber_email')) {
	/**
	 * Get subscriber's site id by their email
	 *
	 * @param string $subscriber_email The subscriber's email.
	 * @param string $mode The payment mode.
	 * @return string The site id
	 */
	function get_leaky_paywall_subscribers_site_id_by_subscriber_email($subscriber_email, $mode = false)
	{
		$site_id = '';
		if (empty($mode)) {
			$settings = get_leaky_paywall_settings();
			$mode     = 'off' === $settings['test_mode'] ? 'live' : 'test';
		}

		if (is_multisite_premium()) {
			global $wpdb;
			$results = $wpdb->get_col(
				$wpdb->prepare(
					"
					SELECT      $wpdb->usermeta.meta_key
					FROM        $wpdb->usermeta
					WHERE       $wpdb->usermeta.meta_key LIKE %s
					            AND $wpdb->usermeta.meta_value = %s
					",
					'_issuem_leaky_paywall_' . $mode . '_subscriber_email%',
					$subscriber_email
				)
			);
			if (!empty($results)) {
				foreach ($results as $result) {
					if (preg_match('/_issuem_leaky_paywall_' . $mode . '_subscriber_email(_(.+))/', $result, $matches)) {
						return $matches[2]; // should be the site ID that matches for this subscriber_id.
					}
				}
			}
		}

		return $site_id;
	}
}

if (!function_exists('get_leaky_paywall_subscriber_by_subscriber_id')) {

	/**
	 * Get a subscriber by subscriber id
	 *
	 * @param string  $subscriber_id The subscriber id.
	 * @param string  $mode The payment mode.
	 * @param integer $blog_id The blog id.
	 * @return object The subscriber
	 */
	function get_leaky_paywall_subscriber_by_subscriber_id($subscriber_id, $mode = false, $blog_id = false)
	{
		$site = '';

		if (empty($mode)) {
			$settings = get_leaky_paywall_settings();
			$mode     = 'off' === $settings['test_mode'] ? 'live' : 'test';
		}

		if (is_multisite_premium()) {
			if (empty($blog_id)) {
				$blog_id = get_leaky_paywall_subscribers_site_id_by_subscriber_id($subscriber_id);
				if ($blog_id) {
					$site = '_' . $blog_id;
				}
			} else {
				$site = '_' . $blog_id;
			}
		}

		$args  = array(
			'meta_key'   => '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site,
			'meta_value' => $subscriber_id,
		);
		$users = get_users($args);

		if (!empty($users)) {
			foreach ($users as $user) {
				return $user;
			}
		}

		return false;
	}
}

if (!function_exists('get_leaky_paywall_subscriber_by_subscriber_email')) {

	function get_leaky_paywall_subscriber_by_subscriber_email($subscriber_email, $mode = false, $blog_id = false)
	{
		$site = '';

		if (is_email($subscriber_email)) {
			if (empty($mode)) {
				$settings = get_leaky_paywall_settings();
				$mode     = 'off' === $settings['test_mode'] ? 'live' : 'test';
			}

			if (is_multisite_premium()) {
				if (empty($blog_id)) {
					$blog_id = get_leaky_paywall_subscribers_site_id_by_subscriber_email($subscriber_email);
					if ($blog_id) {
						$site = '_' . $blog_id;
					}
				} else {
					$site = '_' . $blog_id;
				}
			}

			$args  = array(
				'meta_key'   => '_issuem_leaky_paywall_' . $mode . '_subscriber_email' . $site,
				'meta_value' => $subscriber_email,
			);
			$users = get_users($args);

			if (!empty($users)) {
				foreach ($users as $user) {
					return $user;
				}
			}
		}

		return false;
	}
}

if (!function_exists('add_leaky_paywall_login_hash')) {

	/**
	 * Adds unique hash to login table for user's login link
	 *
	 * @since 1.0.0
	 *
	 * @param string $email address of user "logging" in.
	 * @param string $hash of user "logging" in.
	 * @return mixed $wpdb insert ID or false
	 */
	function add_leaky_paywall_login_hash($email, $hash)
	{

		$expiration = apply_filters('leaky_paywall_login_link_expiration', 60 * 60); // 1 hour.
		set_transient('_lpl_' . $hash, $email, $expiration);
	}
}

if (!function_exists('is_leaky_paywall_login_hash_unique')) {

	/**
	 * Verifies hash is valid for login link
	 *
	 * @since 1.0.0
	 *
	 * @param string $hash of user "logging" in.
	 * @return mixed $wpdb var or false
	 */
	function is_leaky_paywall_login_hash_unique($hash)
	{

		if (preg_match('#^[0-9a-f]{32}$#i', $hash)) { // verify we get a valid 32 character md5 hash.

			return !(false !== get_transient('_lpl_' . $hash));
		}

		return false;
	}
}

if (!function_exists('verify_leaky_paywall_login_hash')) {

	/**
	 * Verifies hash is valid length and hasn't expired
	 *
	 * @since 1.0.0
	 *
	 * @param string $hash of user "logging" in.
	 * @return mixed $wpdb var or false
	 */
	function verify_leaky_paywall_login_hash($hash)
	{

		if (preg_match('#^[0-9a-f]{32}$#i', $hash)) { // verify we get a valid 32 character md5 hash.

			return (bool) get_transient('_lpl_' . $hash);
		}

		return false;
	}
}

if (!function_exists('get_leaky_paywall_email_from_login_hash')) {

	/**
	 * Gets logging in user's email address from login link's hash
	 *
	 * @since 1.0.0
	 *
	 * @param string $hash of user "logging" in.
	 * @return string email from $wpdb or false if invalid hash or expired link
	 */
	function get_leaky_paywall_email_from_login_hash($hash)
	{

		if (preg_match('#^[0-9a-f]{32}$#i', $hash)) { // verify we get a valid 32 character md5 hash.
			return get_transient('_lpl_' . $hash);
		}

		return false;
	}
}


/**
 * Returns the list of payment statuses that grant content access.
 *
 * @since 4.23.0
 * @return array
 */
function leaky_paywall_access_statuses() {
	return apply_filters( 'leaky_paywall_access_statuses', array( 'active', 'pending_cancel', 'trial', 'past_due' ) );
}

/**
 * Flush the per-post restriction and exemption transients when a post is saved
 * or its terms change, so editing a post's categories/tags (or its exemption
 * eligibility) takes effect immediately instead of waiting out the 15-minute
 * transient window used by Leaky_Paywall_Restrictions.
 *
 * @since 5.1.7
 *
 * @param int $post_id The post (object) id being changed.
 */
function leaky_paywall_flush_restriction_caches( $post_id ) {
	$post_id = absint( $post_id );

	if ( ! $post_id || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}

	delete_transient( 'lp_restriction_exception_' . $post_id );
	delete_transient( 'lp_restricted_' . $post_id );
	delete_transient( 'lp_hard_restricted_' . $post_id );
}
add_action( 'save_post', 'leaky_paywall_flush_restriction_caches' );
add_action( 'set_object_terms', 'leaky_paywall_flush_restriction_caches' );

/**
 * Fresh copies of the nonces Leaky Paywall's front-end forms send.
 *
 * A page served from a page cache keeps the nonces it was rendered with,
 * and WordPress rejects a nonce after 12 to 24 hours, so a registration
 * form on a cached page failed with "There was an error" once the copy
 * was old enough. leaky-paywall-validate.js asks for these when the page
 * is old and puts them in place before the reader submits.
 *
 * Runs through admin-ajax, which page caches never store, and returns
 * nonces for whoever asks: logged-in readers get their own.
 *
 * @since 5.2.2
 */
function leaky_paywall_ajax_refresh_nonces() {

	nocache_headers();

	/**
	 * Filters the nonces a cached page can refresh, keyed by name.
	 *
	 * @since 5.2.2
	 *
	 * @param array $nonces Name => nonce.
	 */
	$nonces = apply_filters(
		'leaky_paywall_refreshed_nonces',
		array(
			'register'       => wp_create_nonce( 'leaky-paywall-register-nonce' ),
			'register_ajax'  => wp_create_nonce( 'lp_register_nonce' ),
			'tax_preview'    => wp_create_nonce( 'lp_tax_preview' ),
			'checkout_error' => wp_create_nonce( 'lp_checkout_error' ),
		)
	);

	wp_send_json_success( $nonces );
}
add_action( 'wp_ajax_leaky_paywall_refresh_nonces', 'leaky_paywall_ajax_refresh_nonces' );
add_action( 'wp_ajax_nopriv_leaky_paywall_refresh_nonces', 'leaky_paywall_ajax_refresh_nonces' );

/**
 * The site's restriction mode: 'server', 'js' or 'automatic'.
 *
 * The Restriction Method setting. 'automatic' restricts hard-paywalled
 * posts on the server and leaves metered posts to JavaScript. A site
 * saved before the setting existed gets the method its old "Alternative
 * Restriction Handling" checkbox gave it.
 *
 * @since 5.2.2
 *
 * @return string
 */
function leaky_paywall_get_restriction_mode() {

	$settings = get_leaky_paywall_settings();

	if ( isset( $settings['restriction_method'] ) && in_array( $settings['restriction_method'], array( 'server', 'js', 'automatic' ), true ) ) {
		$mode = $settings['restriction_method'];
	} else {
		$mode = ( isset( $settings['enable_js_cookie_restrictions'] ) && 'on' === $settings['enable_js_cookie_restrictions'] ) ? 'js' : 'server';
	}

	/**
	 * Filters the restriction mode.
	 *
	 * @since 5.2.2
	 *
	 * @param string $mode 'server', 'js' or 'automatic'.
	 */
	$mode = apply_filters( 'leaky_paywall_restriction_mode', $mode );

	return in_array( $mode, array( 'server', 'js', 'automatic' ), true ) ? $mode : 'server';
}

/**
 * How a post is restricted: 'server' or 'js'.
 *
 * The one place that decides, so server-side restriction and the
 * JavaScript check can never both run on the same page.
 *
 * @since 5.2.2
 *
 * @param int $post_id Post being viewed, or 0 when not a single post.
 * @return string
 */
function leaky_paywall_get_restriction_method( $post_id = 0 ) {

	$mode = leaky_paywall_get_restriction_mode();

	if ( 'automatic' === $mode ) {
		$method = ( $post_id && leaky_paywall_post_is_hard_restricted( $post_id ) ) ? 'server' : 'js';
	} else {
		$method = $mode;
	}

	/**
	 * Filters how a post is restricted.
	 *
	 * @since 5.2.2
	 *
	 * @param string $method  'server' or 'js'.
	 * @param int    $post_id Post being viewed, or 0.
	 * @param string $mode    The site's restriction mode.
	 */
	$method = apply_filters( 'leaky_paywall_restriction_method', $method, $post_id, $mode );

	return 'js' === $method ? 'js' : 'server';
}

/**
 * Whether no logged-out visitor can ever read a post.
 *
 * True when its visibility is "only" with paid levels only, or when the
 * restriction rule that applies to it allows 0 free views. Every
 * logged-out visitor then gets the same nag, so the post can be
 * restricted on the server and still cached.
 *
 * Decided by post, never by visitor: is_content_restricted() depends on
 * the current user, and one visitor's answer would be cached and served
 * to everyone.
 *
 * @since 5.2.2
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function leaky_paywall_post_is_hard_restricted( $post_id ) {

	$post_id = absint( $post_id );

	if ( ! $post_id ) {
		return false;
	}

	$settings = get_leaky_paywall_settings();

	// Part of the cached answer, so changing a rule, an exception or a
	// level's price takes effect at once, not after the transient expires.
	$prices = array();
	foreach ( (array) $settings['levels'] as $level_id => $level ) {
		$prices[ $level_id ] = isset( $level['price'] ) ? $level['price'] : '';
	}

	$fingerprint = md5(
		wp_json_encode(
			array(
				$settings['restrictions'],
				$settings['enable_combined_restrictions'],
				$settings['combined_restrictions_total_allowed'],
				$settings['post_category_exceptions'],
				$settings['post_tag_exceptions'],
				$prices,
			)
		)
	);

	$cache_key = 'lp_hard_restricted_' . $post_id;
	$cached    = get_transient( $cache_key );

	if ( is_array( $cached ) && isset( $cached['fingerprint'], $cached['hard'] ) && $cached['fingerprint'] === $fingerprint ) {
		$hard = (bool) $cached['hard'];
	} else {
		$hard = leaky_paywall_compute_post_is_hard_restricted( $post_id, $settings );
		set_transient(
			$cache_key,
			array(
				'fingerprint' => $fingerprint,
				'hard'        => $hard,
			),
			DAY_IN_SECONDS
		);
	}

	/**
	 * Filters whether a post is hard-restricted.
	 *
	 * @since 5.2.2
	 *
	 * @param bool $hard    Whether no logged-out visitor can read it.
	 * @param int  $post_id Post ID.
	 */
	return (bool) apply_filters( 'leaky_paywall_post_is_hard_restricted', $hard, $post_id );
}

/**
 * How many top-level elements of a restricted post to show above the nag.
 *
 * The "Lead In Elements" setting, used by both restriction methods so a
 * post's teaser looks the same whichever one serves it.
 *
 * @since 5.2.2
 *
 * @return int
 */
function leaky_paywall_get_lead_in_elements() {

	$settings = get_leaky_paywall_settings();
	$count    = isset( $settings['lead_in_elements'] ) ? $settings['lead_in_elements'] : 2;

	// Named for the JavaScript method, where it started; it now sets both.
	return max( 0, intval( apply_filters( 'leaky_paywall_js_restriction_lead_in_elements', $count ) ) );
}

/**
 * The start of a post's HTML, up to and including its Nth content block.
 *
 * Paragraphs, headings, lists, images and the like are counted wherever
 * they sit, so a page builder that wraps the whole article in one
 * container (Elementor, Beaver Builder, a block-editor Group) shows a
 * short teaser rather than the whole article. Everything after the Nth
 * block is removed and the containers around it are kept, so the teaser
 * keeps the builder's styling.
 *
 * The server-side match for getLeadInContent() in leaky-paywall-check.js.
 *
 * @since 5.2.2
 * @since 5.3.11 Counts content blocks inside containers, not top-level elements.
 *
 * @param string $html  Rendered post content.
 * @param int    $count How many content blocks to keep.
 * @return string
 */
function leaky_paywall_get_lead_in_html( $html, $count ) {

	$count = intval( $count );

	if ( $count <= 0 || '' === trim( (string) $html ) || ! class_exists( 'DOMDocument' ) ) {
		return '';
	}

	$doc      = new DOMDocument();
	$previous = libxml_use_internal_errors( true );

	// The meta tag keeps libxml from reading UTF-8 as Latin-1.
	$doc->loadHTML( '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>' );

	libxml_clear_errors();
	libxml_use_internal_errors( $previous );

	$body = $doc->getElementsByTagName( 'body' )->item( 0 );

	if ( ! $body ) {
		return '';
	}

	$remaining = $count;
	leaky_paywall_prune_lead_in( $body, $remaining );

	$lead_in = '';

	foreach ( $body->childNodes as $node ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		$lead_in .= $doc->saveHTML( $node );
	}

	return $lead_in;
}

/**
 * Walk a node's children in reading order, counting content blocks, and
 * remove everything after the block that brings $remaining to zero.
 *
 * A content block is a paragraph, heading, list, image or similar, or any
 * other element with text of its own (a builder's bare-text widget). It is
 * counted once and not entered. Other elements are containers: entered,
 * not counted. Scripts, styles and SVG are neither, and stay where they are.
 * Blank spacer paragraphs are kept but not counted.
 *
 * Mirrors pruneLeadIn() in leaky-paywall-check.js.
 *
 * @since 5.3.11
 *
 * @param DOMNode $node      Node whose children to walk.
 * @param int     $remaining Blocks still to keep. Reaches 0 once the cut is made.
 * @return bool Whether the cut was made inside this node.
 */
function leaky_paywall_prune_lead_in( $node, &$remaining ) {

	$blocks = array( 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'dl', 'blockquote', 'figure', 'table', 'pre', 'img', 'picture', 'video', 'audio', 'iframe' );
	$skip   = array( 'script', 'style', 'noscript', 'template', 'svg', 'link', 'meta' );
	$cut    = false;

	// A copy, since nodes are removed while walking.
	$children = iterator_to_array( $node->childNodes ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.

	foreach ( $children as $child ) {

		if ( $cut ) {
			$node->removeChild( $child );
			continue;
		}

		if ( XML_ELEMENT_NODE !== $child->nodeType ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			continue;
		}

		$tag = strtolower( $child->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.

		if ( in_array( $tag, $skip, true ) ) {
			continue;
		}

		if ( in_array( $tag, $blocks, true ) || leaky_paywall_lead_in_has_own_text( $child ) ) {

			if ( ! leaky_paywall_lead_in_is_blank( $child ) && --$remaining <= 0 ) {
				$cut = true;
			}

			continue;
		}

		$cut = leaky_paywall_prune_lead_in( $child, $remaining );
	}

	return $cut;
}

/**
 * Whether an element has text directly inside it, not only in its children.
 *
 * @since 5.3.11
 *
 * @param DOMNode $node Element.
 * @return bool
 */
function leaky_paywall_lead_in_has_own_text( $node ) {

	foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		if ( XML_TEXT_NODE === $child->nodeType && '' !== preg_replace( '/[\s\x{00A0}]+/u', '', $child->textContent ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			return true;
		}
	}

	return false;
}

/**
 * Whether a block is an empty spacer: no text, and nothing in it but line breaks.
 *
 * @since 5.3.11
 *
 * @param DOMNode $node Element.
 * @return bool
 */
function leaky_paywall_lead_in_is_blank( $node ) {

	if ( ! in_array( strtolower( $node->nodeName ), array( 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div' ), true ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		return false;
	}

	if ( '' !== preg_replace( '/[\s\x{00A0}]+/u', '', $node->textContent ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		return false;
	}

	foreach ( $node->getElementsByTagName( '*' ) as $child ) {
		if ( 'br' !== strtolower( $child->nodeName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			return false;
		}
	}

	return true;
}

/**
 * Whether any restriction rule applies to a post, by post type and
 * taxonomy, as content_restricted_by_settings() decides it.
 *
 * Worked out here rather than called, since that method caches its
 * answer for 15 minutes and ignores changes to the rules meanwhile.
 *
 * @since 5.2.2
 *
 * @param int   $post_id  Post ID.
 * @param array $settings Leaky Paywall settings.
 * @return bool
 */
function leaky_paywall_post_matches_restriction_rule( $post_id, $settings ) {

	$restrictions = new Leaky_Paywall_Restrictions( $post_id );
	$post_type    = get_post_type( $post_id );
	$rules        = isset( $settings['restrictions']['post_types'] ) ? (array) $settings['restrictions']['post_types'] : array();

	foreach ( $rules as $rule ) {
		if ( is_array( $rule ) && isset( $rule['post_type'] ) && $rule['post_type'] === $post_type ) {
			$taxonomy = isset( $rule['taxonomy'] ) ? $rule['taxonomy'] : 'all';

			if ( 'all' === $taxonomy || $restrictions->content_taxonomy_matches( $taxonomy, $post_id ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Whether a logged-out visitor would ever meet the paywall on a post,
 * metered or not.
 *
 * Decided by post, like leaky_paywall_post_is_hard_restricted(), for
 * places with no visitor to check, such as feeds.
 *
 * @since 5.2.2
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function leaky_paywall_post_is_restricted_for_logged_out( $post_id ) {

	$post_id = absint( $post_id );

	if ( ! $post_id ) {
		return false;
	}

	$restrictions = new Leaky_Paywall_Restrictions( $post_id );

	if ( $restrictions->is_unblockable_content() || $restrictions->content_matches_restriction_exceptions() ) {
		return false;
	}

	$visibility = get_post_meta( $post_id, '_issuem_leaky_paywall_visibility', true );
	$type       = ( is_array( $visibility ) && ! empty( $visibility['visibility_type'] ) ) ? $visibility['visibility_type'] : 'default';

	if ( 'always' === $type && ! empty( $visibility['always_visible'] ) && in_array( -1, array_map( 'intval', (array) $visibility['always_visible'] ), true ) ) {
		return false; // Visible to everyone.
	}

	if ( 'only' === $type && ! empty( $visibility['only_visible'] ) ) {
		return true; // Logged-out visitors hold no level.
	}

	return leaky_paywall_post_matches_restriction_rule( $post_id, get_leaky_paywall_settings() );
}

/**
 * Keep the current page out of page caches.
 *
 * For a response that shows a visitor more than the cached page should,
 * such as the full text given to a search engine bot.
 *
 * @since 5.2.2
 *
 * @param string $reason Why, for caches that log it.
 */
function leaky_paywall_prevent_page_caching( $reason = '' ) {

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}

	if ( ! headers_sent() ) {
		nocache_headers();
	}

	// LiteSpeed Cache does not read DONOTCACHEPAGE.
	do_action( 'litespeed_control_set_nocache', 'Leaky Paywall: ' . $reason );

	/**
	 * Fires when Leaky Paywall keeps a page out of the cache, for caches
	 * that need their own call.
	 *
	 * @since 5.2.2
	 *
	 * @param string $reason Why.
	 */
	do_action( 'leaky_paywall_prevent_page_caching', $reason );
}

/**
 * Keep restricted posts out of full-text feeds.
 *
 * Restriction runs only on single posts, so with "For each post in a
 * feed, include: Full text" a feed carried every restricted post in
 * full, whichever restriction method the site uses. Feeds are read
 * logged out, so a post a logged-out visitor would meet the paywall on
 * goes out as its excerpt and a link instead.
 *
 * @since 5.2.2
 *
 * @param string $content   Post content for the feed.
 * @param string $feed_type Feed type.
 * @return string
 */
function leaky_paywall_restrict_feed_content( $content, $feed_type = '' ) {

	$post_id = get_the_ID();

	/**
	 * Filters whether restricted posts are cut down in feeds. Return
	 * false to send them in full, e.g. for a feed only partners read.
	 *
	 * @since 5.2.2
	 *
	 * @param bool   $restrict  Whether to cut restricted posts down.
	 * @param int    $post_id   Post ID.
	 * @param string $feed_type Feed type.
	 */
	if ( ! $post_id || ! apply_filters( 'leaky_paywall_restrict_feeds', true, $post_id, $feed_type ) ) {
		return $content;
	}

	if ( ! leaky_paywall_post_is_restricted_for_logged_out( $post_id ) ) {
		return $content;
	}

	$excerpt = get_the_excerpt( $post_id );
	$link    = sprintf(
		'<p><a href="%1$s">%2$s</a></p>',
		esc_url( get_permalink( $post_id ) ),
		esc_html__( 'Read the full article', 'leaky-paywall' )
	);

	/**
	 * Filters what a feed shows for a restricted post.
	 *
	 * @since 5.2.2
	 *
	 * @param string $restricted Excerpt and link.
	 * @param string $content    The full content it replaces.
	 * @param int    $post_id    Post ID.
	 */
	return apply_filters( 'leaky_paywall_restricted_feed_content', wpautop( esc_html( $excerpt ) ) . $link, $content, $post_id );
}
add_filter( 'the_content_feed', 'leaky_paywall_restrict_feed_content', 10, 2 );

/**
 * Whether a post's visibility is "only be visible to" paid levels only.
 *
 * A free account never unlocks such a post, so List Builder offers an
 * upgrade on it rather than a free signup. Judged by price, not ID:
 * level 0 can be a paid level.
 *
 * @since 5.2.2
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function leaky_paywall_post_is_paid_only( $post_id ) {

	$visibility = get_post_meta( absint( $post_id ), '_issuem_leaky_paywall_visibility', true );

	if ( ! is_array( $visibility ) || empty( $visibility['visibility_type'] ) || 'only' !== $visibility['visibility_type'] || empty( $visibility['only_visible'] ) ) {
		return false;
	}

	$settings = get_leaky_paywall_settings();

	foreach ( (array) $visibility['only_visible'] as $level_id ) {
		$level = isset( $settings['levels'][ $level_id ] ) ? $settings['levels'][ $level_id ] : null;

		if ( ! $level || empty( $level['price'] ) || floatval( $level['price'] ) <= 0 ) {
			return false;
		}
	}

	return true;
}

/**
 * Work out leaky_paywall_post_is_hard_restricted() without the cache.
 *
 * Follows the order Leaky_Paywall_Restrictions uses for a logged-out
 * visitor, without its current-user checks or its side effect of
 * recording a view.
 *
 * @since 5.2.2
 *
 * @param int   $post_id  Post ID.
 * @param array $settings Leaky Paywall settings.
 * @return bool
 */
function leaky_paywall_compute_post_is_hard_restricted( $post_id, $settings ) {

	$restrictions = new Leaky_Paywall_Restrictions( $post_id );

	if ( $restrictions->is_unblockable_content() || $restrictions->content_matches_restriction_exceptions() ) {
		return false;
	}

	$visibility = get_post_meta( $post_id, '_issuem_leaky_paywall_visibility', true );
	$type       = ( is_array( $visibility ) && ! empty( $visibility['visibility_type'] ) ) ? $visibility['visibility_type'] : 'default';

	if ( 'always' === $type && ! empty( $visibility['always_visible'] ) && in_array( -1, array_map( 'intval', (array) $visibility['always_visible'] ), true ) ) {
		return false; // Visible to everyone.
	}

	if ( 'only' === $type ) {
		return leaky_paywall_post_is_paid_only( $post_id );
	}

	// The first rule that applies to the post decides, in the order
	// allowed_value_exceeded() checks them. A logged-out visitor with no
	// views is blocked only when it allows none.
	$post_type = get_post_type( $post_id );
	$combined  = isset( $settings['enable_combined_restrictions'] ) && 'on' === $settings['enable_combined_restrictions'];
	$rules     = isset( $settings['restrictions']['post_types'] ) ? (array) $settings['restrictions']['post_types'] : array();

	if ( ! leaky_paywall_post_matches_restriction_rule( $post_id, $settings ) ) {
		return false;
	}

	foreach ( $rules as $rule ) {

		if ( ! is_array( $rule ) || ! isset( $rule['post_type'] ) || $rule['post_type'] !== $post_type ) {
			continue;
		}

		$taxonomy = isset( $rule['taxonomy'] ) ? $rule['taxonomy'] : 'all';

		if ( 'all' === $taxonomy || $restrictions->content_taxonomy_matches( $taxonomy, $post_id ) || $combined ) {
			$allowed = $combined ? $settings['combined_restrictions_total_allowed'] : ( isset( $rule['allowed_value'] ) ? $rule['allowed_value'] : '' );

			return is_numeric( $allowed ) && 0 === (int) $allowed;
		}
	}

	return false;
}

/**
 * Set a subscriber's payment status and fire transition hooks.
 *
 * All status changes should go through this function so that
 * plugins and integrations can react via the action hooks.
 *
 * Fires:
 *  - leaky_paywall_status_transition( $new_status, $old_status, $user_id )           — on every change
 *  - leaky_paywall_status_{$old_status}_to_{$new_status}( $user_id )                 — specific transition
 *  - leaky_paywall_status_gained_access( $new_status, $user_id )                     — when moving to an access status
 *  - leaky_paywall_status_lost_access( $new_status, $old_status, $user_id )          — when losing access
 *
 * @since 4.23.0
 *
 * @param int    $user_id    WordPress user ID.
 * @param string $new_status The new payment status.
 * @param string $source     Optional. What triggered the change (e.g. 'stripe_webhook', 'admin', 'cron').
 * @return bool  True if status was changed, false if it was already the same.
 */
function leaky_paywall_set_subscriber_status( $user_id, $new_status, $source = '' ) {

	$mode = leaky_paywall_get_current_mode();
	$site = leaky_paywall_get_current_site();
	$meta_key = '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site;

	$old_status = get_user_meta( $user_id, $meta_key, true );

	/**
	 * Filter the target status before it is written.
	 *
	 * Lets extensions veto or remap a transition before it happens — e.g. the
	 * Double Opt In extension forces access-granting transitions to "pending"
	 * until the user has verified their email. Returning the same value as
	 * $old_status will result in a no-op.
	 *
	 * @since 5.0.x
	 *
	 * @param string $new_status The status the caller is trying to set.
	 * @param string $old_status The current status on the user.
	 * @param int    $user_id    WordPress user ID.
	 * @param string $source     What triggered the change (e.g. 'stripe_webhook').
	 */
	$new_status = apply_filters( 'leaky_paywall_target_subscriber_status', $new_status, $old_status, $user_id, $source );

	// No change — skip hooks and DB write.
	if ( $old_status === $new_status ) {
		return false;
	}

	update_user_meta( $user_id, $meta_key, $new_status );

	/**
	 * Fires on every status change.
	 *
	 * @param string $new_status The new payment status.
	 * @param string $old_status The previous payment status.
	 * @param int    $user_id    WordPress user ID.
	 * @param string $source     What triggered the change.
	 */
	do_action( 'leaky_paywall_status_transition', $new_status, $old_status, $user_id, $source );

	/**
	 * Fires for a specific transition, e.g. leaky_paywall_status_active_to_expired.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $source  What triggered the change.
	 */
	if ( $old_status ) {
		do_action( 'leaky_paywall_status_' . $old_status . '_to_' . $new_status, $user_id, $source );
	}

	$access_statuses = leaky_paywall_access_statuses();
	$had_access      = in_array( $old_status, $access_statuses, true );
	$has_access      = in_array( $new_status, $access_statuses, true );

	if ( ! $had_access && $has_access ) {
		/**
		 * Fires when a subscriber gains access.
		 *
		 * @param string $new_status The new payment status.
		 * @param int    $user_id    WordPress user ID.
		 * @param string $source     What triggered the change.
		 */
		do_action( 'leaky_paywall_status_gained_access', $new_status, $user_id, $source );
	}

	if ( $had_access && ! $has_access ) {
		/**
		 * Fires when a subscriber loses access.
		 *
		 * @param string $new_status The new payment status.
		 * @param string $old_status The previous payment status.
		 * @param int    $user_id    WordPress user ID.
		 * @param string $source     What triggered the change.
		 */
		do_action( 'leaky_paywall_status_lost_access', $new_status, $old_status, $user_id, $source );
	}

	return true;
}

/**
 * Set a subscriber's level ID through a central function that fires transition hooks.
 *
 * @since 4.23.0
 *
 * @param int    $user_id      WordPress user ID.
 * @param string $new_level_id The new level ID.
 * @param string $source       Optional. What triggered the change (e.g. 'stripe_webhook', 'admin', 'registration').
 * @return bool  True if level was changed, false if it was already the same.
 */
function leaky_paywall_set_subscriber_level( $user_id, $new_level_id, $source = '' ) {

	$mode     = leaky_paywall_get_current_mode();
	$site     = leaky_paywall_get_current_site();
	$meta_key = '_issuem_leaky_paywall_' . $mode . '_level_id' . $site;

	$old_level_id = get_user_meta( $user_id, $meta_key, true );

	// No change — skip hooks and DB write.
	if ( (string) $old_level_id === (string) $new_level_id ) {
		return false;
	}

	update_user_meta( $user_id, $meta_key, $new_level_id );

	/**
	 * Fires on every level change.
	 *
	 * @since 4.23.0
	 *
	 * @param string $new_level_id The new level ID.
	 * @param string $old_level_id The previous level ID (empty string for new subscribers).
	 * @param int    $user_id      WordPress user ID.
	 * @param string $source       What triggered the change.
	 */
	do_action( 'leaky_paywall_level_transition', $new_level_id, $old_level_id, $user_id, $source );

	/**
	 * Fires for a specific level transition, e.g. leaky_paywall_level_0_to_1.
	 *
	 * @since 4.23.0
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $source  What triggered the change.
	 */
	if ( '' !== $old_level_id ) {
		do_action( 'leaky_paywall_level_' . $old_level_id . '_to_' . $new_level_id, $user_id, $source );
	}

	return true;
}

if (!function_exists('leaky_paywall_user_has_access')) {

	/**
	 * Determine if a user has access based on their payment status.
	 *
	 * Status is the single source of truth for access. The daily expiration
	 * cron and gateway webhooks are responsible for transitioning statuses
	 * (e.g. active → expired) when a subscription period ends.
	 *
	 * @since 4.9.3
	 *
	 * @param object $user object from WordPress database.
	 * @return bool true if the user has access based on their payment status.
	 */
	function leaky_paywall_user_has_access($user = null)
	{
		$explicit_user = null !== $user;

		if (null === $user) {
			$user = wp_get_current_user();
		}

		if (!is_object($user)) {
			return false;
		}

		$access     = leaky_paywall_compute_access( $user );
		$has_access = $access['status_grants_access'] && ! $access['expired'];

		// Self-heal the stale status so the admin dashboard reflects reality
		// (no more "Expires Soon" on subscribers whose access has actually
		// ended) and transition hooks fire for downstream integrations like
		// mailing-list sync. set_subscriber_status is a no-op when target
		// matches current, so this runs exactly once per subscriber.
		if ( $access['status_grants_access'] && $access['expired'] && function_exists( 'leaky_paywall_set_subscriber_status' ) ) {
			leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'access_check_expired' );
		}

		// Only apply the logged-in check when checking the current visitor.
		// When a user object is explicitly provided (e.g. REST API lookup),
		// skip this — the caller already identified the user.
		if ( ! $explicit_user && ! is_user_logged_in() ) {
			$has_access = false;
		}

		if ( $access['bypass_by_role'] ) {
			$has_access = true;
		}

		return apply_filters('leaky_paywall_user_has_access', $has_access, $user);
	}
}

if ( ! function_exists( 'leaky_paywall_user_has_access_readonly' ) ) {

	/**
	 * leaky_paywall_user_has_access() for a given user, without the self-heal.
	 *
	 * Same answer for an explicit user (record, role bypass, then the
	 * `leaky_paywall_user_has_access` filter extensions use to grant access),
	 * but never writes `expired` or fires status transitions. For reads that
	 * report on a subscriber rather than serve them content, such as the REST
	 * API: listing subscribers must not change them.
	 *
	 * @since 5.3.5
	 *
	 * @param WP_User $user User to check.
	 * @return bool
	 */
	function leaky_paywall_user_has_access_readonly( $user ) {
		if ( ! is_object( $user ) ) {
			return false;
		}

		$access = leaky_paywall_compute_access( $user );

		return (bool) apply_filters( 'leaky_paywall_user_has_access', $access['has_access'], $user );
	}
}

if ( ! function_exists( 'leaky_paywall_compute_access' ) ) {

	/**
	 * Work out whether a subscriber's own record grants access, without
	 * changing anything.
	 *
	 * leaky_paywall_user_has_access() uses this and then self-heals a stale
	 * status (writes `expired` and fires transition hooks). Anything that must
	 * only read, such as the Abilities API, calls this instead. It does not
	 * apply the `leaky_paywall_user_has_access` filter or the logged-in check,
	 * since both depend on who is asking rather than on the record.
	 *
	 * Enforces the expires date even for statuses like pending_cancel that
	 * would otherwise grant access indefinitely. A subscriber canceled at
	 * Stripe's period-end keeps `pending_cancel` until the gateway's
	 * subscription.deleted webhook arrives; if it never does, this is the
	 * safety net that ends access on time. Empty or 0000-00-00 means
	 * "no expiration".
	 *
	 * @since 5.3.5
	 *
	 * @param WP_User $user User to check.
	 * @return array {
	 *     @type bool   $has_access           Record grants access (status and expiry, or a bypass role).
	 *     @type string $status               Raw payment_status meta for the current mode and site.
	 *     @type bool   $status_grants_access Status is one of leaky_paywall_access_statuses().
	 *     @type string $expires              Raw expires meta.
	 *     @type bool   $has_expiration       Expires is set to a real date.
	 *     @type bool   $expires_parseable    strtotime() can read expires (false only when it is set and unreadable).
	 *     @type bool   $expired              Expires is set and in the past.
	 *     @type bool   $bypass_by_role       A role on the user bypasses the paywall.
	 * }
	 */
	function leaky_paywall_compute_access( $user ) {
		$result = array(
			'has_access'           => false,
			'status'               => '',
			'status_grants_access' => false,
			'expires'              => '',
			'has_expiration'       => false,
			'expires_parseable'    => true,
			'expired'              => false,
			'bypass_by_role'       => false,
		);

		if ( ! is_object( $user ) || empty( $user->ID ) ) {
			return $result;
		}

		$mode = leaky_paywall_get_current_mode();
		$site = leaky_paywall_get_current_site();

		$result['status']               = (string) get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site, true );
		$result['status_grants_access'] = in_array( $result['status'], leaky_paywall_access_statuses(), true );
		$result['expires']              = (string) get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, true );
		$result['has_expiration']       = '' !== $result['expires']
			&& '0000-00-00 00:00:00' !== $result['expires']
			&& '0' !== $result['expires'];

		if ( $result['has_expiration'] ) {
			$timestamp                   = strtotime( $result['expires'] );
			$result['expires_parseable'] = false !== $timestamp;
			// Same comparison user_has_access() has always made; an unreadable
			// date compares as false < time(), so it counts as expired.
			$result['expired'] = $timestamp < time();
		}

		$result['bypass_by_role'] = leaky_paywall_user_can_bypass_paywall_by_role( $user );
		$result['has_access']     = ( $result['status_grants_access'] && ! $result['expired'] ) || $result['bypass_by_role'];

		return $result;
	}
}

/**
 * Determine if a user already has an active subscription at the given level.
 *
 * Used to prevent duplicate subscription creation when a logged-in subscriber
 * tries to check out for a level they already have an active subscription for.
 *
 * @since 5.0.7
 *
 * @param WP_User|int|null $user     User object or ID. Defaults to current user.
 * @param int              $level_id The level ID to check against.
 * @return bool True if the user has an active subscription at this level.
 */
function leaky_paywall_user_has_active_subscription_at_level( $user, $level_id ) {
	if ( null === $user ) {
		$user = wp_get_current_user();
	} elseif ( is_numeric( $user ) ) {
		$user = get_userdata( $user );
	}

	if ( ! ( $user instanceof WP_User ) || ! $user->ID ) {
		return false;
	}

	$level_id = intval( $level_id );

	if ( $level_id < 0 ) {
		return false;
	}

	$mode = leaky_paywall_get_current_mode();
	$site = leaky_paywall_get_current_site();

	$current_level_id = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_level_id' . $site, true );

	if ( '' === $current_level_id || intval( $current_level_id ) !== $level_id ) {
		return false;
	}

	// Non-recurring levels require manual re-registration to renew, so an active
	// subscription at this level is not a duplicate — it just means they are
	// within their current paid term and may want to extend it.
	$level = get_leaky_paywall_subscription_level( $level_id );

	if ( empty( $level['recurring'] ) || 'on' !== $level['recurring'] ) {
		return false;
	}

	$payment_status = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site, true );

	$has_active = in_array( $payment_status, leaky_paywall_access_statuses(), true );

	/**
	 * Filter whether a user has an active subscription at a given level.
	 *
	 * Allows publishers to override the duplicate-subscription check, e.g. to
	 * allow certain users to create multiple subscriptions at the same level.
	 *
	 * @since 5.0.7
	 *
	 * @param bool    $has_active Whether the user has an active subscription at this level.
	 * @param WP_User $user       The user being checked.
	 * @param int     $level_id   The level ID being checked.
	 */
	return apply_filters( 'leaky_paywall_user_has_active_subscription_at_level', $has_active, $user, $level_id );
}

/**
 * Determine if a user has access based on their user role.
 *
 * @since 4.14.5
 *
 * @param object $user User object from WordPress database.
 * @return bool true if the user has access based on their role or false they do not
 */
function leaky_paywall_user_can_bypass_paywall_by_role($user)
{

	$settings   = get_leaky_paywall_settings();
	$roles      = (array) $user->roles;
	$can_bypass = false;

	foreach ($roles as $role) {

		if (in_array($role, $settings['bypass_paywall_restrictions'], true)) {
			$can_bypass = true;
		}
	}

	return $can_bypass;
}

/**
 * Get the current Leaky Paywall mode setting.  Lives in the Payments tab
 *
 * @return string live or test
 */
function leaky_paywall_get_current_mode()
{
	$settings = get_leaky_paywall_settings();
	$mode     = 'off' === $settings['test_mode'] ? 'live' : 'test';

	return apply_filters('leaky_paywall_current_mode', $mode);
}

/**
 * Get the current Leaky Paywall site id, if multisite
 *
 * @return string the id of the site
 */
function leaky_paywall_get_current_site()
{
	if (is_multisite_premium() && !is_main_site()) {
		$site = '_' . get_current_blog_id();
	} else {
		$site = '';
	}

	return apply_filters('leaky_paywall_current_site', $site);
}

/**
 * Best-effort resolution of the customer's IP address for the current request.
 *
 * Used at transaction creation time so we can:
 *   - Store the IP on each LP transaction for support/audit/tax evidence
 *   - Pass it to payment gateways (Stripe Radar, Authorize.Net fraud filters)
 *     that use it as a signal in their fraud scoring
 *
 * Header precedence:
 *   1. CF-Connecting-IP  — Cloudflare-injected real client IP
 *   2. X-Forwarded-For   — standard proxy header; leftmost entry is originator
 *   3. X-Real-IP         — some reverse proxies (nginx, HAProxy)
 *   4. REMOTE_ADDR       — direct connection fallback
 *
 * Each candidate is validated with FILTER_VALIDATE_IP before being returned,
 * so a spoofed or malformed header can't put junk into transaction meta or
 * downstream gateway calls.
 *
 * Publishers who need to disable IP capture entirely (privacy stance) or
 * override for unusual proxy chains can hook the filter and return their
 * own value (or empty string to disable).
 *
 * @since 5.x
 *
 * @return string Validated IP address, or empty string if none detected.
 */
function leaky_paywall_get_customer_ip()
{
	$candidates = array(
		'HTTP_CF_CONNECTING_IP',
		'HTTP_X_FORWARDED_FOR',
		'HTTP_X_REAL_IP',
		'REMOTE_ADDR',
	);

	$ip = '';

	foreach ($candidates as $key) {
		if (empty($_SERVER[$key])) {
			continue;
		}

		// X-Forwarded-For may be "client, proxy1, proxy2". The originating
		// client is always the leftmost entry in the standard implementation.
		$raw = trim(explode(',', sanitize_text_field(wp_unslash((string) $_SERVER[$key])))[0]);

		if (filter_var($raw, FILTER_VALIDATE_IP)) {
			$ip = $raw;
			break;
		}
	}

	return apply_filters('leaky_paywall_customer_ip', $ip);
}


if (!function_exists('leaky_paywall_get_currency')) {

	/**
	 * Get the currency value set in the Leaky Paywall settings
	 *
	 * @since 4.9.3
	 *
	 * @return string Currency code (i.e USD)
	 */
	function leaky_paywall_get_currency()
	{
		$settings = get_leaky_paywall_settings();
		$currency = $settings['leaky_paywall_currency'];

		return apply_filters('leaky_paywall_currency', $currency);
	}
}


/**
 * Verified if user has paid through Stripe
 *
 * @since 1.0.0
 *
 * @param string  $email address of user "logged" in.
 * @param integer $blog_id The blog id.
 * @return mixed Expiration date or subscriptions status or false if not paid
 */
function leaky_paywall_has_user_paid($email = false, $blog_id = null)
{

	$settings = get_leaky_paywall_settings();
	$paid     = false;
	$canceled = false;
	$expired  = false;
	$sites    = array(''); // Empty String for non-Multisite, so we cycle through "sites" one time with no $site set.
	$mode     = leaky_paywall_get_current_mode();
	if (empty($email)) {
		$user = wp_get_current_user();
		if (0 === $user->ID) { // no user.
			return false;
		}
	} else {
		if (is_email($email)) {
			$user = get_user_by('email', $email);

			if (!$user) { // no user found with that email address.
				return false;
			}
		} else {
			return false;
		}
	}

	if (is_multisite_premium()) {
		if (is_null($blog_id)) {
			global $blog_id;
			if (!is_main_site($blog_id)) {
				$sites = array('_all', '_' . $blog_id);
			} else {
				$sites = array('_all', '_' . $blog_id, '');
			}
		} elseif (is_int($blog_id)) {
			$sites = array('_' . $blog_id);
		} elseif (empty($blog_id)) {
			$sites = array('');
		} else {
			$sites = array($blog_id);
		}
	}

	foreach ($sites as $site) {

		$subscriber_id   = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true);
		$expires         = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, true);
		$payment_gateway = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true);
		$payment_status  = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site, true);
		$plan            = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_plan' . $site, true);

		if ('stripe' !== $payment_gateway) {

			if ('paypal_standard' === $payment_gateway || 'paypal-standard' === $payment_gateway) {
				if (!empty($plan) && in_array($payment_status, array('active', 'pending_cancel'), true)) {
					return 'subscription';
				}
			}

			switch ($payment_status) {

				case 'Active':
				case 'active':
				case 'pending_cancel':
				case 'trial':
					$expires = apply_filters('leaky_paywall_has_user_paid_expires', $expires, $payment_gateway, $payment_status, $subscriber_id, $plan, $expires, $user, $mode, $site);
					if (empty($expires) || '0000-00-00 00:00:00' === $expires) {
						return 'unlimited';
					}

					// Runtime safety net for non-Stripe gateways (Manual,
					// PayPal Standard, Authorize.Net, etc.). If the expires
					// date is in the past, the daily cron *should* have
					// already flipped this user to 'expired' — but if cron
					// isn't running on this site, they'd stay 'active'
					// forever. Do the transition here on-the-fly so access
					// is correct on the very next page load regardless of
					// cron health. The Stripe branch below does its own
					// version of this check via strtotime($expires) < time().
					if ( strtotime( $expires ) < time() && 'pending_cancel' !== $payment_status ) {
						if ( function_exists( 'leaky_paywall_set_subscriber_status' ) ) {
							leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'runtime_check' );
						}
						$expired = $expires;
						break;
					}

					$paid = true;
					break;
				case 'refunded':
				case 'refund':
				case 'cancelled':
				case 'canceled':
				case 'reversed':
				case 'buyer_complaint':
				case 'denied':
				case 'expired':
				case 'failed':
				case 'voided':
				case 'deactivated':
				case 'suspended':
					break;
			}
		} else {

			// check with Stripe to make sure the user has an active subscription.

			$stripe = leaky_paywall_initialize_stripe_api();

			try {
				if (empty($subscriber_id)) {
					switch ($payment_status) {
						case 'Active':
						case 'active':
						case 'pending_cancel':
						case 'trial':
							if (empty($expires) || '0000-00-00 00:00:00' === $expires) {
								return 'unlimited';
							}
							$paid = true;
							break;
						case 'refunded':
						case 'refund':
						case 'cancelled':
						case 'canceled':
						case 'reversed':
						case 'buyer_complaint':
						case 'denied':
						case 'expired':
						case 'failed':
						case 'voided':
						case 'deactivated':
						case 'suspended':
							break;
					}
				} else {
					$cu = $stripe->customers->retrieve($subscriber_id, [], leaky_paywall_get_stripe_connect_params());

					if (!empty($cu)) {
						if (!empty($cu->deleted) && true === $cu->deleted) {
							$canceled = true;
						}
					}

					if (!empty($plan)) {
						if (isset($cu->subscriptions)) {
							$subscriptions = $cu->subscriptions->all(array('limit' => '1'));
							foreach ($subscriptions->data as $subscription) {
								if (leaky_paywall_is_valid_stripe_subscription($subscription)) {
									return 'subscription';
								}
							}
						}
					}

					$ch = $stripe->charges->all(
						array(
							'count'    => 1,
							'customer' => $subscriber_id,
						)
					);

					if (empty($expires) || '0000-00-00 00:00:00' === $expires) {
						return 'unlimited';
					} else {
						if (strtotime($expires) < time()) {
							if (true === $ch->data[0]->paid && false === $ch->data[0]->refunded) {
								$expired = $expires;
							}
						} else {
							$paid = true;
						}
					}
				}
			} catch (\Throwable $th) {
				/* Translators: %s - error message */
				$results = '<h1>' . sprintf(__('Error processing request: %s', 'leaky-paywall'), $th->getMessage()) . '</h1>';
			}
		}
	} // end foreach

	if (is_bool($canceled) && $canceled) {
		$paid = false;
	}

	if (is_bool($expired) && $expired) {
		$paid = false;
	}

	return apply_filters('leaky_paywall_has_user_paid', $paid, $payment_gateway, $payment_status, $subscriber_id, $plan, $expires, $user, $mode, $site);
}


if (!function_exists('leaky_paywall_set_expiration_date')) {

	/**
	 * Set a user's expiration data
	 *
	 * @param  int   $user_id the user id.
	 * @param  array $data    information about the subscription.
	 */
	function leaky_paywall_set_expiration_date($user_id, $data)
	{

		if (empty($user_id)) {
			return;
		}

		$expires  = '0000-00-00 00:00:00'; // default to never expire.
		$settings = get_leaky_paywall_settings();
		$mode     = leaky_paywall_get_current_mode();
		$site     = leaky_paywall_get_current_site();

		// A level set to "Forever" (subscription_length_type "unlimited") keeps its
		// last interval/interval_count in the level config - the admin UI only hides
		// those inputs when Forever is chosen, it never clears them, and the level
		// sanitizer does not reset them on save. Without this check the interval math
		// below hands an unlimited subscriber a real expiration date (the default
		// Free Registration level ships as unlimited + "1 month", so REST and
		// front-end free signups were expiring a month out). Treat unlimited as
		// never expire unless the caller passed an explicit expiration.
		$is_unlimited = false;

		if (isset($data['subscription_length_type'])) {
			$is_unlimited = 'unlimited' === $data['subscription_length_type'];
		} elseif (isset($data['level_id']) && '' !== $data['level_id']) {
			$level        = get_leaky_paywall_subscription_level($data['level_id']);
			$is_unlimited = is_array($level) && isset($level['subscription_length_type']) && 'unlimited' === $level['subscription_length_type'];
		}

		if (isset($data['expires']) && $data['expires']) {
			$expires = $data['expires'];
		} elseif ($is_unlimited) {
			$expires = '0000-00-00 00:00:00';
		} elseif (!empty($data['interval']) && isset($data['interval_count']) && 1 <= $data['interval_count']) {
			$expires = date_i18n('Y-m-d 23:59:59', strtotime('+' . $data['interval_count'] . ' ' . $data['interval'])); // we're generous, give them the whole day!
		}

		if (!$is_unlimited && 'on' === $settings['add_expiration_dates']) {

			$current_expires = get_user_meta($user_id, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, true);

			if ($current_expires) {
				// if they already have an expiration date and aren't expired, add on to their current expiration date.
				if (strtotime($current_expires) > time()) {
					$expires = date_i18n('Y-m-d 23:59:59', strtotime($current_expires . ' +' . $data['interval_count'] . ' ' . $data['interval']));
				}
			}
		}

		update_user_meta($user_id, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, apply_filters('leaky_paywall_set_expiration_date', $expires, $data, $user_id));
	}
}

if (!function_exists('leaky_paywall_ensure_blog_membership')) {
	/**
	 * Make sure a subscriber is a member of the site they just subscribed to.
	 *
	 * On multisite, "membership" is the {$wpdb->prefix}capabilities role entry, and
	 * WP_User_Query is scoped to it. leaky_paywall_new_subscriber() reuses an
	 * existing network account when one matches the email and only writes
	 * subscription meta, so a reader who already had an account on one magazine and
	 * then subscribed to another ended up with a perfectly good subscription on a
	 * site they were not a member of.
	 *
	 * Anything that looks subscribers up by query then cannot see them:
	 * get_leaky_paywall_subscriber_by_subscriber_id() is how the gateway webhooks
	 * find people, so those subscribers were charged and silently ignored.
	 *
	 * Never touches an existing member, so it cannot downgrade a role.
	 *
	 * @since 5.1.x
	 *
	 * @param int $user_id WordPress user ID.
	 * @return void
	 */
	function leaky_paywall_ensure_blog_membership($user_id)
	{
		if (!is_multisite_premium() || empty($user_id) || is_wp_error($user_id)) {
			return;
		}

		$blog_id = get_current_blog_id();

		if (is_user_member_of_blog($user_id, $blog_id)) {
			return;
		}

		$role = apply_filters('leaky_paywall_subscriber_blog_role', 'subscriber', $user_id, $blog_id);

		add_user_to_blog($blog_id, $user_id, $role);
	}
}

if (!function_exists('leaky_paywall_new_subscriber')) {

	/**
	 * Adds new subscriber to subscriber table
	 *
	 * @since 1.0.0
	 *
	 * @param deprecated $hash No longer used.
	 * @param string     $email address of user "logged" in.
	 * @param int        $customer_id The customer id.
	 * @param array      $meta_args Arguments passed from type of subscriber.
	 * @param string     $login optional login name to use instead of email address.
	 * @return mixed $wpdb insert ID or false
	 */
	function leaky_paywall_new_subscriber(?string $hash, $email, $customer_id, $meta_args, $login = '')
	{

		if (!is_email($email)) {
			return false;
		}

		if (apply_filters('leaky_paywall_new_subscriber_abort', false, $email, $meta_args)) {
			return false;
		}

		$settings = get_leaky_paywall_settings();
		$mode     = leaky_paywall_get_current_mode();
		$site     = leaky_paywall_get_current_site();
		$user     = get_user_by('email', $email);

		if ($user) {
			// the user already exists.
			// grab the ID for later.
			$user_id  = $user->ID;
			$userdata = get_user_by('id', $user_id);

			$user_data = array(
				'user_login'      => $userdata->user_login,
				'user_email'      => $userdata->user_email,
				'first_name'      => $userdata->first_name,
				'last_name'       => $userdata->last_name,
				'display_name'    => $userdata->display_name,
				'user_registered' => $userdata->user_registered,
			);

		} else {

			// the user doesn't already exist.

			// if they submitted a custom login name, use that.
			if (isset($meta_args['login'])) {
				$login = $meta_args['login'];
			}

			// create a new user with their email address as their username.
			// grab the ID for later.
			if (empty($login)) {
				$parts = explode('@', $email);
				$login = $parts[0];
			}

			// Avoid collisions.
			$user = get_user_by('login', $login);
			while ($user) {
				$login = $user->user_login . '_' . substr(uniqid(), 5);
				$user = get_user_by('login', $login);
			}

			// A password may arrive as typed, or only as a hash when the account
			// is created later from a webhook. With neither, the reader gets a
			// random one. An empty string used to become the actual password,
			// which then could not be used to log in.
			$password_hash = '';

			if (!empty($meta_args['password'])) {
				$password = $meta_args['password'];
			} else {
				$password      = wp_generate_password(24);
				$password_hash = !empty($meta_args['password_hash']) ? $meta_args['password_hash'] : leaky_paywall_get_stored_password_hash($email);
			}

			$user_data = array(
				'user_login'      => $login,
				'user_email'      => $email,
				'user_pass'       => $password,
				'first_name'      => isset($meta_args['first_name']) ? $meta_args['first_name'] : '',
				'last_name'       => isset($meta_args['last_name']) ? $meta_args['last_name'] : '',
				'display_name'    => isset($meta_args['first_name']) ? $meta_args['first_name'] . ' ' . $meta_args['last_name'] : '',
				'user_registered' => date_i18n('Y-m-d H:i:s'),
			);

			$user_data = apply_filters('leaky_paywall_userdata_before_user_create', $user_data);
			$user_id  = wp_insert_user($user_data);
		}

		// wp_insert_user() returns WP_Error on failure (duplicate email, blocked
		// username, security-plugin reject, etc.). empty() returns false for a
		// WP_Error object, so the empty() guard below misses it — execution
		// would continue with $user_id = WP_Error and crash downstream code that
		// uses it as an int (e.g., as an array key in level-transition tracking).
		if ( is_wp_error( $user_id ) ) {
			leaky_paywall_log_error(
				array(
					'error_code'      => $user_id->get_error_code(),
					'error_message'   => $user_id->get_error_message(),
					'attempted_login' => $user_data['user_login'] ?? '',
					'attempted_email' => $user_data['user_email'] ?? '',
				),
				'wp_insert_user returned WP_Error'
			);
			return $user_id;
		}

		if (empty($user_id)) {
			leaky_paywall_log_error($meta_args, 'could not create user');
			return false;
		} else {
			$logged_userdata = $user_data;

			if (is_array($logged_userdata)) {
				unset($logged_userdata['user_pass']);
			}

			leaky_paywall_log($logged_userdata, 'leaky paywall - new subscriber created');

			if (!empty($password_hash)) {
				leaky_paywall_set_password_hash($user_id, $password_hash);
			}
		}

		leaky_paywall_ensure_blog_membership($user_id);

		leaky_paywall_set_expiration_date($user_id, $meta_args);
		unset($meta_args['site']);

		if (isset($meta_args['created']) && $meta_args['created']) {
			$created_date         = strtotime($meta_args['created']);
			$meta_args['created'] = gmdate('Y-m-d H:i:s', $created_date);
		} else {
			$meta_args['created'] = gmdate('Y-m-d H:i:s');
		}

		// set free level subscribers to active.
		if ('0' === $meta_args['price']) {
			$meta_args['payment_status'] = 'active';
		}

		$meta = apply_filters('leaky_paywall_new_subscriber_meta', $meta_args, $email, $customer_id, $meta_args);

		// remove any extra underscores from site variable.
		$site = str_replace('__', '_', $site);

		foreach ($meta as $key => $value) {

			// do not want to store their password, or its hash, as meta.
			if ('confirm_password' === $key || 'password' === $key || 'password_hash' === $key) {
				continue;
			}

			// Level ID is handled separately via leaky_paywall_set_subscriber_level().
			if ( 'level_id' === $key ) {
				continue;
			}

			// Payment status routed through leaky_paywall_set_subscriber_status() so the change is recorded in status history.
			if ( 'payment_status' === $key ) {
				leaky_paywall_set_subscriber_status( $user_id, $value, 'registration' );
				continue;
			}

			// Describes the transaction, not the subscriber. Read by LP_Transaction
			// and deliberately not kept as subscriber meta.
			if ( 'payment_type' === $key ) {
				continue;
			}

			update_user_meta($user_id, '_issuem_leaky_paywall_' . $mode . '_' . $key . $site, $value);
		}

		if ( isset( $meta['level_id'] ) ) {
			leaky_paywall_set_subscriber_level( $user_id, $meta['level_id'], 'registration' );
		}

		do_action('leaky_paywall_new_subscriber', $user_id, $email, $meta, $customer_id, $meta_args, $user_data);

		return $user_id;
	}
}

if (!function_exists('leaky_paywall_update_subscriber')) {

	/**
	 * Updates an existing subscriber to subscriber table
	 *
	 * @since 1.0.0
	 *
	 * @param deprecated $hash No longer used.
	 * @param string     $email address of user "logged" in.
	 * @param int        $customer_id Customer ID.
	 * @param array      $meta_args Arguments passed from type of subscriber.
	 * @return mixed $wpdb insert ID or false
	 */
	function leaky_paywall_update_subscriber(?string $hash, $email, $customer_id, $meta_args)
	{

		if (!is_email($email)) {
			return false;
		}

		$settings = get_leaky_paywall_settings();
		$mode     = leaky_paywall_get_current_mode();
		$site     = leaky_paywall_get_current_site();

		$expires = '0000-00-00 00:00:00';
		$user    = get_user_by('email', $email);

		if (is_user_logged_in() && !is_admin()) {
			// Update the existing user.
			$user_id = get_current_user_id();
		} elseif ($user) {
			// the user already exists.
			// grab the ID for later.
			$user_id = $user->ID;
		} else {
			return false; // User does not exist, cannot update.
		}

		$level = get_leaky_paywall_subscription_level($meta_args['level_id']);

		// do not update levels if it is a pay per post purchase.
		if (isset($level['pay_per_post'])) {
			return $user_id;
		}

		$current_level_id = get_user_meta($user_id, '_issuem_leaky_paywall_' . $mode . '_level_id' . $site, true);

		leaky_paywall_ensure_blog_membership($user_id);

		leaky_paywall_set_expiration_date($user_id, $meta_args);
		unset($meta_args['site']);

		$meta = array(
			'level_id'        => $meta_args['level_id'],
			'subscriber_id'   => $customer_id,
			'price'           => $meta_args['price'],
			'description'     => $meta_args['description'],
			'plan'            => $meta_args['plan'],
			'payment_gateway' => $meta_args['payment_gateway'],
			'payment_status'  => $meta_args['payment_status'],
		);

		$meta = apply_filters('leaky_paywall_update_subscriber_meta', $meta, $email, $customer_id, $meta_args);

		do_action('leaky_paywall_before_update_subscriber', $user_id, $current_level_id, $meta);

		foreach ($meta as $key => $value) {

			// Level ID is handled separately via leaky_paywall_set_subscriber_level().
			if ( 'level_id' === $key ) {
				continue;
			}

			// Payment status routed through leaky_paywall_set_subscriber_status() so the change is recorded in status history.
			if ( 'payment_status' === $key ) {
				leaky_paywall_set_subscriber_status( $user_id, $value, 'subscriber_update' );
				continue;
			}

			update_user_meta($user_id, '_issuem_leaky_paywall_' . $mode . '_' . $key . $site, $value);
		}

		if ( isset( $meta['level_id'] ) ) {
			leaky_paywall_set_subscriber_level( $user_id, $meta['level_id'], 'subscriber_update' );
		}

		$user_id = wp_update_user(
			array(
				'ID'         => $user_id,
				'user_email' => $email,
				'first_name' => $meta_args['first_name'],
				'last_name' => $meta_args['last_name']
			)
		);

		do_action('leaky_paywall_update_subscriber', $user_id, $email, $meta, $customer_id, $meta_args);

		return $user_id;
	}
}


/**
 * Check if any Leaky Paywall add-on has a valid, active license.
 *
 * @since 5.0
 *
 * @return bool
 */
function leaky_paywall_is_pro() {

	// Single all-access Pro license (5.2.0+).
	if ( function_exists( 'leaky_paywall_pro_is_active' ) && leaky_paywall_pro_is_active() ) {
		return true;
	}

	// Backwards compatibility: any valid per-extension license also counts.
	if ( ! class_exists( 'Leaky_Paywall_License_Key' ) ) {
		return false;
	}

	foreach ( Leaky_Paywall_License_Key::get_registered_slugs() as $slug ) {
		$settings = get_option( $slug );

		if ( ! empty( $settings['license_status'] ) && 'valid' === $settings['license_status'] ) {
			return true;
		}
	}

	return false;
}

/**
 * Check if the current visitor is a search engine bot
 *
 * @since 5.0
 *
 * @return bool
 */
function leaky_paywall_is_search_engine_bot() {
	$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';

	if ( empty( $user_agent ) ) {
		return false;
	}

	$bots = apply_filters( 'leaky_paywall_search_engine_bots', array(
		'googlebot',
		'bingbot',
		'slurp',
		'duckduckbot',
		'baiduspider',
		'yandexbot',
	) );

	foreach ( $bots as $bot ) {
		if ( strpos( $user_agent, $bot ) !== false ) {
			return true;
		}
	}

	return false;
}

/**
 * Get all valid and active Leaky Paywall levels
 *
 * @since 4.9.0
 *
 * @return array List of active levels
 */
function leaky_paywall_get_levels()
{
	$settings = get_leaky_paywall_settings();
	$blog_id  = get_current_blog_id();

	$level_list = array();

	foreach ($settings['levels'] as $key => $level) {

		if (!empty($level['deleted'])) {
			continue;
		}

		// if (is_multisite_premium() && !empty($level['site']) && 'all' !== $level['site'] && $blog_id !== $level['site']) {
		// 	continue;
		// }

		if (!is_numeric($key)) {
			continue;
		}

		$level_list[$key] = $level;
		$level_list[$key]['id'] = $key;
	}

	return $level_list;
}


if (!function_exists('leaky_paywall_translate_payment_gateway_slug_to_name')) {

	/**
	 * Translate a payment gateway slug to a name
	 *
	 * @param string $slug The slug.
	 * @return string The name of the gateway
	 */
	function leaky_paywall_translate_payment_gateway_slug_to_name($slug)
	{

		$return = 'Unknown';

		switch ($slug) {

			case 'stripe':
				$return = 'Stripe';
				break;

			case 'paypal_standard':
			case 'paypal-standard':
				$return = 'PayPal';
				break;

			case 'free_registration':
				$return = __('Free Registration', 'leaky-paywall');
				break;

			case 'manual':
				$return = __('Manually Added', 'leaky-paywall');
				break;
			default:
				$return = $slug;
				break;
		}

		return apply_filters('leaky_paywall_translate_payment_gateway_slug_to_name', $return, $slug);
	}
}

if (!function_exists('create_leaky_paywall_login_hash')) {

	/**
	 * Creates a 32-character hash string
	 *
	 * Generally used to create a unique hash for each subscriber, stored in the database
	 * and used for campaign links.
	 *
	 * @since 1.0.0
	 *
	 * @param string $str String you want to hash.
	 */
	function create_leaky_paywall_login_hash($str)
	{

		if (defined('SECURE_AUTH_SALT')) {
			$salt[] = SECURE_AUTH_SALT;
		}

		if (defined('AUTH_SALT')) {
			$salt[] = AUTH_SALT;
		}

		$salt[] = get_bloginfo('name');
		$salt[] = time();

		$hash = md5(md5(implode($salt)) . md5($str));

		while (!is_leaky_paywall_login_hash_unique($hash)) {
			$hash = create_leaky_paywall_login_hash($hash); // I did this on purpose...
		}

		return $hash; // doesn't have to be too secure, just want a pretty random and very unique string.

	}
}

if (!function_exists('leaky_paywall_attempt_login')) {
	/**
	 * Attempt a login
	 *
	 * @param string $login_hash The login hash.
	 */
	function leaky_paywall_attempt_login($login_hash)
	{
		$email = get_leaky_paywall_email_from_login_hash($login_hash);
		if (false !== $email) {
			$user = get_user_by('email', $email);

			if ($user) {
				delete_transient('_lpl_' . $login_hash); // one time use.
				wp_set_current_user($user->ID);
				wp_set_auth_cookie($user->ID, true);
			}
		}
	}
}

if (!function_exists('leaky_paywall_subscriber_restrictions')) {

	/**
	 * Returns current user's subscription restrictions
	 *
	 * @since 2.0.0
	 *
	 * @return array subscriber's subscription restrictions
	 */
	function leaky_paywall_subscriber_restrictions()
	{
		$settings = get_leaky_paywall_settings();

		if (isset($settings['restrictions']['post_types'])) {
			$restrictions = $settings['restrictions']['post_types']; // defaults.
		} else {
			$restrictions = '';
		}

		if (is_multisite_premium()) {
			$restriction_levels = leaky_paywall_subscriber_current_level_ids();
			if (!empty($restriction_levels)) {

				$restrictions        = array();
				$merged_restrictions = array();
				foreach ($restriction_levels as $restriction_level) {
					if (!empty($settings['levels'][$restriction_level]['post_types'])) {
						$restrictions = array_merge($restrictions, $settings['levels'][$restriction_level]['post_types']);
					}
				}
				$merged_restrictions = array();
				foreach ($restrictions as $key => $restriction) {
					if (empty($merged_restrictions)) {
						$merged_restrictions[$key] = $restriction;
						continue;
					} else {
						$post_type_found = false;
						foreach ($merged_restrictions as $tmp_key => $tmp_restriction) {
							if ($restriction['post_type'] === $tmp_restriction['post_type']) {
								$post_type_found     = true;
								$post_type_found_key = $tmp_key;
								break;
							}
						}
						if (!$post_type_found) {
							$merged_restrictions[$key] = $restriction;
						} else {
							if (-1 === $restriction['allowed_value'] || 'unlimited' === $restriction['allowed']) { // unlimited, just use it.
								$merged_restrictions[$post_type_found_key] = $restriction;
							} elseif ($merged_restrictions[$post_type_found_key]['allowed_value'] < $restriction['allowed_value']) {
								$merged_restrictions[$post_type_found_key] = $restriction;
							}
						}
					}
				}
				$restrictions = $merged_restrictions;
			}
		} else {
			$restriction_level = leaky_paywall_subscriber_current_level_id();
			if (false !== $restriction_level) {

				if (!empty($settings['levels'][$restriction_level]['post_types'])) {
					$restrictions = $settings['levels'][$restriction_level]['post_types'];
				}
			}
		}
		return apply_filters('leaky_paywall_subscriber_restrictions', $restrictions);
	}
}

if (!function_exists('leaky_paywall_subscriber_current_level_id')) {

	/**
	 * Returns current user's subscription restrictions
	 *
	 * @since 2.0.0
	 *
	 * @return array subscriber's subscription restrictions
	 */
	function leaky_paywall_subscriber_current_level_id($user = null)
	{

		if (null === $user) {
			$user = wp_get_current_user();
		}

		if (leaky_paywall_user_has_access($user)) {

			$sites = array('');
			if (is_multisite_premium()) {
				global $blog_id;
				if (!is_main_site($blog_id)) {
					$sites = array('_all', '_' . $blog_id);
				} else {
					$sites = array('_all', '_' . $blog_id, '');
				}
			}

			$mode = leaky_paywall_get_current_mode();

			foreach ($sites as $site) {
				$level_id = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_level_id' . $site, true);
				$level_id = apply_filters('get_leaky_paywall_users_level_id', $level_id, $user, $mode, $site);
				$level_id = apply_filters('get_leaky_paywall_subscription_level_level_id', $level_id);
				if (is_numeric($level_id)) {
					return $level_id;
				}
			}
		}

		return false;
	}
}

if (!function_exists('leaky_paywall_subscriber_current_level_ids')) {

	/**
	 * Returns current user's subscription restrictions
	 *
	 * @since 3.0.0
	 *
	 * @return array subscriber's subscription restrictions
	 */
	function leaky_paywall_subscriber_current_level_ids()
	{
		$level_ids = array();
		$settings  = get_leaky_paywall_settings();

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
		$mode = leaky_paywall_get_current_mode();

		foreach ($sites as $site) {
			$level_id = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_level_id' . $site, true);
			$level_id = apply_filters('get_leaky_paywall_users_level_id', $level_id, $user, $mode, $site);
			$level_id = apply_filters('get_leaky_paywall_subscription_level_level_id', $level_id);
			$status   = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site, true);

			if ( is_numeric( $level_id ) && in_array( $status, leaky_paywall_access_statuses(), true ) ) {
				$level_ids[] = $level_id;
			}
		}

		return apply_filters('leaky_paywall_subscriber_current_level_ids', $level_ids);
	}
}

if (!function_exists('leaky_paywall_server_pdf_download')) {
	/**
	 * Download PDF
	 *
	 * @param integer $download_id The download id of the pdf.
	 */
	function leaky_paywall_server_pdf_download($download_id)
	{
		// Grab the download info.
		$url = wp_get_attachment_url($download_id);

		wp_safe_redirect($url);
		die();
	}
}

function build_leaky_paywall_subscription_levels_row_summary($level, $row_key)
{
	$nonce = wp_create_nonce('leaky-paywall-level-row-nonce');
	$settings = get_leaky_paywall_settings();
	$duration = $level['subscription_length_type'] == 'unlimited' ? 'Forever' : $level['interval_count'] . ' ' . $level['interval'];
	$delete_link = admin_url() . 'admin.php?page=leaky-paywall-settings&tab=subscriptions&delete_level_id=' . $row_key . '&_wpnonce=' . esc_attr($nonce);
	$page_for_register = $settings['page_for_register'] > 0 ? esc_url(get_page_link($settings['page_for_register']) . '?level_id=' . esc_attr($row_key)) : '';

?>
	<tr>
		<td><?php echo esc_html($row_key); ?></td>
		<td><?php echo esc_html($level['label']); ?><br>
			<div class="row-actions"><a href="<?php echo esc_url(admin_url()); ?>admin.php?page=leaky-paywall-settings&tab=subscriptions&level_id=<?php echo absint($row_key); ?>">Edit</a> | <span class="delete"><a class="leaky-paywall-level-delete" data-level-id="<?php echo esc_attr($row_key); ?>" href="<?php echo esc_url($delete_link); ?>">Delete</a></span></div>
		</td>
		<td><?php echo esc_html($level['price']); ?></td>
		<td><?php echo esc_html($duration); ?></td>
		<td><?php echo ! empty( $level['recurring'] ) && 'on' === $level['recurring'] ? 'recurring' : 'one time'; ?></td>
		<td><?php echo esc_url( $page_for_register ); ?></td>
	</tr>

	<?php
}

if (!function_exists('build_leaky_paywall_subscription_levels_row')) {

	/**
	 * Build subscription level row
	 *
	 * @since 1.0.0
	 *
	 * @param array   $level The level.
	 * @param integer $row_key The row key.
	 * @return string The HTML for the level row
	 */
	function build_leaky_paywall_subscription_levels_row($level = array(), $row_key = '')
	{

		global $leaky_paywall;
		$settings = get_leaky_paywall_settings();

		$default = array(
			'label'                         => '',
			'description'                   => '',
			'registration_form_description' => '',
			'price'                         => '',
			'subscription_length_type'      => 'limited',
			'interval_count'                => 1,
			'interval'                      => 'month',
			'recurring'                     => 'off',
			'hide_subscribe_card'           => 'off',
			'hide_registration_form'           => 'off',
			'plan_id'                       => array(),
			'deleted'                       => 0,
			'site'                          => 'all',
		);

		// Only a brand new level gets a starter access rule. Merging one into a
		// saved level would draw a rule the access resolver does not honour.
		$is_new_level = empty($level);

		$level   = wp_parse_args($level, $default);

		if ($is_new_level) {
			$level['post_types'] = array(
				array(
					'post_type'     => ACTIVE_ISSUEM ? 'article' : 'post',
					'allowed'       => 'unlimited',
					'allowed_value' => 0,
				),
			);
		}

		if (empty($level['recurring'])) {
			$level['recurring'] = 'off';
		}

		if (!empty($level['deleted'])) {
			$deleted = 'hidden';
		} else {
			$deleted = '';
		}

		ob_start();
	?>

		<table class="issuem-leaky-paywall-subscription-level-row-table leaky-paywall-table <?php echo esc_attr($deleted); ?>">
			<?php
			if (isset($settings['page_for_register']) && $settings['page_for_register']) {
			?>
				<tr>
					<th>
						<label for="level-name-<?php echo esc_attr($row_key); ?>"><?php esc_html_e('Direct Sign Up Link', 'leaky-paywall'); ?></label>
					</th>
					<td>
						<p><?php echo esc_url(get_page_link($settings['page_for_register'])) . '?level_id=' . esc_attr($row_key); ?></p>
					</td>
				</tr>
			<?php
			} ?>


			<tr>
				<th>
					<label for="level-name-<?php echo esc_attr($row_key); ?>"><?php esc_html_e('Subscription Level Name', 'leaky-paywall'); ?></label>
				</th>
				<td>
					<input id="level-name-<?php echo esc_attr($row_key); ?>" type="text" class="regular-text" name="levels[<?php echo esc_attr($row_key); ?>][label]" value="<?php echo esc_attr($level['label']); ?>" />
				</td>
			</tr>

			<tr>
				<th>
					<label for="level-description-<?php echo esc_attr($row_key); ?>"><?php esc_html_e('Subscribe Card Description', 'leaky-paywall'); ?></label>
				</th>
				<td>
					<textarea id="level-description-<?php echo esc_attr($row_key); ?>" name="levels[<?php echo esc_attr($row_key); ?>][description]" class="large-text"><?php echo wp_kses_post(stripslashes($level['description'] ?? '')); ?></textarea>
					<p class="description"><?php esc_html_e('If entered, this will replace the auto-generated access description on the subscribe cards. HTML allowed.', 'leaky-paywall'); ?></p>
				</td>
			</tr>

			<tr>
				<th>
					<label for="level-registration-form-description-<?php echo esc_attr($row_key); ?>"><?php esc_html_e('Registration Form Description', 'leaky-paywall'); ?></label>
				</th>
				<td>
					<textarea id="level-registration-form-description-<?php echo esc_attr($row_key); ?>" name="levels[<?php echo esc_attr($row_key); ?>][registration_form_description]" class="large-text"><?php echo wp_kses_post(stripslashes($level['registration_form_description'] ?? '')); ?></textarea>
					<p class="description"><?php esc_html_e('If entered, this will replace the auto-generated content access description on the registration form. HTML allowed.', 'leaky-paywall'); ?></p>
				</td>
			</tr>

			<?php
			if (is_plugin_active('leaky-paywall-recurring-payments/leaky-paywall-recurring-payments.php')) {
			?>
				<tr>
					<th>
						<label for="level-recurring-<?php echo esc_attr($row_key); ?>"><?php esc_html_e('Recurring', 'leaky-paywall'); ?></label>
					</th>
					<td>
						<input id="level-recurring-<?php echo esc_attr($row_key); ?>" class="stripe-recurring" type="checkbox" name="levels[<?php echo esc_attr($row_key); ?>][recurring]" value="on" <?php echo checked('on', $level['recurring'] ?? '', false); ?> /> Enable recurring payments<br>
						<span style="color: #999; font-size: 11px;" class="recurring-help <?php echo checked('on', $level['recurring'] ?? '', false) ? '' : 'hidden'; ?>">Webhooks must be setup in your payment gateway account for recurring payments to work properly. <a target="_blank" href="https://docs.leakypaywall.com/article/120-leaky-paywall-recurring-payments">See documentation here.</a></span>

						<?php

						if (is_array($level['plan_id'])) {
							foreach ($level['plan_id'] as $plan_id) {
								if (!$plan_id) {
									continue;
								}
						?>
								<input type="hidden" class="level-plan_id-<?php echo esc_attr($row_key); ?>" name="levels[<?php echo esc_attr($row_key); ?>][plan_id][]" value="<?php echo esc_attr($plan_id); ?>">
							<?php
							}
						} else {
							?>
							<input type="hidden" id="level-plan_id-<?php echo esc_attr($row_key); ?>" name="levels[<?php echo esc_attr($row_key); ?>][plan_id]" value="<?php echo esc_attr($level['plan_id']); ?>">
						<?php
						}

						?>

					</td>
				</tr>
			<?php
			} else {
			?>
				<tr>
					<th>
						<label><?php esc_html_e('Recurring', 'leaky-paywall'); ?></label>
					</th>
					<td>
						<label class="lp-pro-feature-toggle">
							<input type="checkbox" disabled />
							<?php esc_html_e( 'Enable recurring payments', 'leaky-paywall' ); ?>
							<span class="lp-pro-badge"><?php esc_html_e( 'Pro', 'leaky-paywall' ); ?></span>
						</label>
						<p class="description">
							<a href="#" class="lp-pro-feature-link"><?php esc_html_e( 'Upgrade to Pro to enable recurring subscription payments.', 'leaky-paywall' ); ?></a>
						</p>
					</td>
				</tr>
			<?php
			}
			?>

			<tr>
				<th>
					<label for="level-price-<?php echo esc_attr($row_key); ?>"><?php esc_html_e('Subscription Price', 'leaky-paywall'); ?></label>
				</th>
				<td>
					<input id="level-price-<?php echo esc_attr($row_key); ?>" type="text" style="width: 100px;" name="levels[<?php echo esc_attr($row_key); ?>][price]" value="<?php echo esc_attr($level['price']); ?>" />
					<p class="description"><?php esc_html_e('0 for Free Subscriptions', 'leaky-paywall'); ?></p>
				</td>
			</tr>

			<tr>
				<th>
					<label for="level-interval-count-<?php echo esc_attr($row_key); ?>"><?php esc_html_e('Subscription Length', 'leaky-paywall'); ?></label>
				</th>
				<td>
					<select class="subscription_length_type" name="levels[<?php echo esc_attr($row_key); ?>][subscription_length_type]">
						<option value="unlimited" <?php echo selected('unlimited', $level['subscription_length_type'], false); ?>><?php esc_html_e('Forever', 'leaky-paywall'); ?></option>
						<option value="limited" <?php echo selected('limited', $level['subscription_length_type'], false); ?>> <?php esc_html_e('Limited for...', 'leaky-paywall'); ?></option>
					</select>

					<?php
					if ('unlimited' === $level['subscription_length_type']) {
						$subscription_length_input_style = 'display: none;';
					} else {
						$subscription_length_input_style = '';
					}
					?>

					<div class="interval_div" style="<?php echo esc_attr($subscription_length_input_style); ?>">
						<input id="level-interval-count-<?php echo esc_attr($row_key); ?>" type="text" class="interval_count small-text" name="levels[<?php echo esc_attr($row_key); ?>][interval_count]" value="<?php echo esc_attr($level['interval_count']); ?>" />
						<select id="interval" name="levels[<?php echo esc_attr($row_key); ?>][interval]">
							<option value="day" <?php echo selected('day' === $level['interval'], true, false); ?>><?php esc_html_e('Day(s)', 'leaky-paywall'); ?></option>
							<option value="week" <?php echo selected('week' === $level['interval'], true, false); ?>><?php esc_html_e('Week(s)', 'leaky-paywall'); ?></option>
							<option value="month" <?php echo selected('month' === $level['interval'], true, false); ?>><?php esc_html_e('Month(s)', 'leaky-paywall'); ?></option>
							<option value="year" <?php echo selected('year' === $level['interval'], true, false); ?>><?php esc_html_e('Year(s)', 'leaky-paywall'); ?></option>
						</select>
					</div>
				</td>
			</tr>

			<tr>
				<th><?php esc_html_e('Access Options', 'leaky-paywall'); ?></th>
				<td id="issuem-leaky-paywall-subsciption-row-<?php echo esc_attr($row_key); ?>-post-types">

					<table class="leaky-paywall-interal-setting-table">
						<tr>
							<th>Number Allowed</th>
							<th>Post Type</th>
							<th>Taxonomy <span style="font-weight: normal; font-size: 11px; color: #999;"> Category,tag,etc.</span></th>
							<th class="narrow-cell">&nbsp;</th>
						</tr>

						<?php
						$last_key = -1;
						if (!empty($level['post_types'])) {
							foreach ($level['post_types'] as $select_post_key => $select_post_type) {

								build_leaky_paywall_subscription_row_post_type($select_post_type, $select_post_key, $row_key);

								$last_key = $select_post_key;
							}
						}
						?>
					</table>
				</td>
			</tr>

			<tr>
				<th>&nbsp;</th>
				<td>
					<script>
						var leaky_paywall_subscription_row_<?php echo esc_attr($row_key); ?>_last_post_type_key = <?php echo intval($last_key); ?>;
					</script>
					<p><input data-row-key="<?php echo esc_attr($row_key); ?>" class="button-secondary" id="add-subscription-row-post-type" class="add-new-issuem-leaky-paywall-row-post-type" type="submit" name="add_leaky_paywall_subscription_row_post_type" value="<?php esc_attr_e('+ Add Access Option', 'leaky-paywall'); ?>" /></p>
					<?php
					if ($leaky_paywall->is_site_wide_enabled()) {
						echo '<p class="description">';
						esc_attr_e('Post Types that are not native the to the site currently being viewed are marked with an asterisk.', 'leaky-paywall');
						echo '</p>';
					}
					?>

					<p class="description"><?php esc_html_e('Access processed from top to bottom. Set limit to 0 to block access.', 'leaky-paywall'); ?></p>
				</td>
			</tr>

			<tr>
				<th>
					<label for="level-hide-subscribe-card-<?php echo esc_attr($row_key); ?>"><?php esc_html_e('Hide Subscribe Card', 'leaky-paywall'); ?></label>
				</th>
				<td>
					<input id="level-hide-subscribe-card-<?php echo esc_attr($row_key); ?>" class="hide-subscribe- card" type="checkbox" name="levels[<?php echo esc_attr($row_key); ?>][hide_subscribe_card]" value="on" <?php echo checked('on', $level['hide_subscribe_card'], false); ?> /> <?php esc_html_e('Do not display subscribe card on subscribe page', 'leaky-paywall'); ?>
				</td>
			</tr>

			<tr>
				<th>
					<label for="level-hide-registration-form-<?php echo esc_attr($row_key); ?>"><?php esc_html_e('Hide Registration Form', 'leaky-paywall'); ?></label>
				</th>
				<td>
					<input id="level-hide-registration-form-<?php echo esc_attr($row_key); ?>" class="hide-registration-form" type="checkbox" name="levels[<?php echo esc_attr($row_key); ?>][hide_registration_form]" value="on" <?php echo checked('on', $level['hide_registration_form'], false); ?> /> <?php esc_html_e('Disable the direct sign up link for this level, but still allow manual assignment.', 'leaky-paywall'); ?>
				</td>
			</tr>

			<?php
			if (is_multisite_premium()) {
			?>
				<tr>
					<th><?php esc_html_e('Site', 'leaky-paywall'); ?></th>
					<td id="issuem-leaky-paywall-subsciption-row-<?php echo esc_attr($row_key); ?>-site">
						<select id="site" name="levels[<?php echo esc_attr($row_key); ?>][site]">
							<?php
							if (is_super_admin()) {
							?>
								<option value="all" <?php echo selected('all', $level['site'], false); ?>><?php esc_html_e('All Sites', 'leaky-paywall'); ?></option>
								<?php
								$sites = get_sites();
								foreach ($sites as $site) {
									$site_details = get_blog_details($site->id);
								?>
									<option value="<?php echo esc_attr($site->id); ?>" <?php echo selected($site->id, $level['site'], false); ?>><?php echo esc_html($site_details->blogname); ?></option>
								<?php
								}
							} else {
								$site_details = get_blog_details(get_current_blog_id());
								?>
								<option value="<?php echo get_current_blog_id(); ?>" <?php echo selected(get_current_blog_id(), $level['site'], false); ?>><?php echo esc_html($site_details->blogname); ?></option>
							<?php
							}
							?>


						</select>
					</td>
				</tr>

		<?php
			}

			// leaving for backwards compatibility, but it will deprecated.
			echo wp_kses_post(apply_filters('build_leaky_paywall_subscription_levels_row_addon_filter', '', $level, $row_key));

			do_action('leaky_paywall_after_subscription_levels_row', $level, $row_key);

			echo '</table>';

			$content = ob_get_contents();
			ob_end_clean();

			return $content;
		}
	}

	if (!function_exists('build_leaky_paywall_subscription_row_ajax')) {

		/**
		 * AJAX Wrapper
		 *
		 * @since 1.0.0
		 */
		function build_leaky_paywall_subscription_row_ajax()
		{
			if ( ! current_user_can( 'manage_options' ) ) {
				die();
			}

			check_ajax_referer( 'leaky-paywall-js-nonce', 'nonce' );

			if (isset($_REQUEST['row-key'])) {
				// phpcs:ignore
				die(build_leaky_paywall_subscription_levels_row(array(), sanitize_text_field(wp_unslash($_REQUEST['row-key']))));
			} else {
				die();
			}
		}
		add_action('wp_ajax_issuem-leaky-paywall-add-new-subscription-row', 'build_leaky_paywall_subscription_row_ajax');
	}

	if (!function_exists('build_leaky_paywall_subscription_row_post_type')) {

		/**
		 * Build Leaky Paywall subscription row
		 *
		 * @since 1.0.0
		 *
		 * @param array   $select_post_type Data for post type.
		 * @param integer $select_post_key The post key.
		 * @param integer $row_key The row key.
		 * @return mixed Value set for the issuem options.
		 */
		function build_leaky_paywall_subscription_row_post_type($select_post_type = array(), $select_post_key = '', $row_key = '')
		{

			$default_select_post_type = array(
				'post_type'     => ACTIVE_ISSUEM ? 'article' : 'post',
				'allowed'       => 'unlimited',
				'allowed_value' => 0,
				'site'          => 0,
				'taxonomy'      => '',
			);
			$select_post_type         = wp_parse_args($select_post_type, $default_select_post_type);

			echo '<tr class="issuem-leaky-paywall-row-post-type">';
			echo '<td><select class="allowed_type" name="levels[' . esc_attr($row_key) . '][post_types][' . esc_attr($select_post_key) . '][allowed]">';
			echo '<option value="unlimited" ' . selected('unlimited', $select_post_type['allowed'], false) . '>' . esc_html__('Unlimited', 'leaky-paywall') . '</option>';
			echo '<option value="limited" ' . selected('limited', $select_post_type['allowed'], false) . '>' . esc_html__('Limit to...', 'leaky-paywall') . '</option>';
			echo '</select>';

			if ('unlimited' === $select_post_type['allowed']) {
				$allowed_value_input_style = 'display: none;';
			} else {
				$allowed_value_input_style = '';
			}

			echo '<div class="allowed_value_div" style="' . esc_attr($allowed_value_input_style) . '">';
			$allowed_value_output = max( 0, intval( $select_post_type['allowed_value'] ) );
			echo '<input type="number" min="0" class="allowed_value small-text" name="levels[' . esc_attr($row_key) . '][post_types][' . esc_attr($select_post_key) . '][allowed_value]" value="' . esc_attr($allowed_value_output) . '" placeholder="' . esc_attr__('#', 'leaky-paywall') . '" />';
			echo '</div></td>';

			echo '<td><select class="select_level_post_type" name="levels[' . esc_attr($row_key) . '][post_types][' . esc_attr($select_post_key) . '][post_type]">';
			$post_types        = get_post_types(array('public' => true), 'objects');
			$post_types_names  = get_post_types(array(), 'names');
			$hidden_post_types = array('attachment', 'revision', 'nav_menu_item');
			if (in_array($select_post_type['post_type'], $post_types_names, true)) {
				foreach ($post_types as $post_type) {
					if (in_array($post_type->name, $hidden_post_types, true)) {
						continue;
					}
					echo '<option value="' . esc_attr($post_type->name) . '" ' . selected($post_type->name, $select_post_type['post_type'], false) . '>' . esc_html($post_type->labels->name) . '</option>';
				}
			} else {
				echo '<option value="' . esc_attr($select_post_type['post_type']) . '">' . esc_html($select_post_type['post_type']) . ' &#42;</option>';
			}
			echo '</select></td>';

			// get taxonomies for this post type.
			echo '<td><select style="width: 100%;" name="levels[' . esc_attr($row_key) . '][post_types][' . esc_attr($select_post_key) . '][taxonomy]">';
			$tax_post_type = $select_post_type['post_type'] ? $select_post_type['post_type'] : 'post';
			$taxes         = get_object_taxonomies($tax_post_type, 'objects');
			$hidden_taxes  = apply_filters('leaky_paywall_settings_hidden_taxonomies', array('post_format'));

			echo '<option value="all" ' . selected('all', $select_post_type['taxonomy'], false) . '>All</option>';

			foreach ($taxes as $tax) {

				if (in_array($tax->name, $hidden_taxes, true)) {
					continue;
				}

				// create option group for this taxonomy.
				echo '<optgroup label="' . esc_attr($tax->label) . '">';

				// create options for this taxonomy.
				leaky_paywall_settings_taxonomy_term_options($tax, $select_post_type['taxonomy']);

				echo '</optgroup>';
			}
			echo '</select></td>';

			echo '<td class="narrow-cell"><span class="delete-x delete-post-type-row">&times;</span></td>';

			echo '</tr>';
		}
	}

	if (!function_exists('build_leaky_paywall_subscription_row_post_type_ajax')) {

		/**
		 * AJAX Wrapper
		 *
		 * @since 1.0.0
		 */
		function build_leaky_paywall_subscription_row_post_type_ajax()
		{
			if ( ! current_user_can( 'manage_options' ) ) {
				die();
			}

			check_ajax_referer( 'leaky-paywall-js-nonce', 'nonce' );

			if (isset($_REQUEST['select-post-key']) && isset($_REQUEST['row-key'])) {
				$settings = get_leaky_paywall_settings();

				if (is_multisite_premium() && isset($_SERVER['HTTP_REFERER']) && preg_match('#^' . network_admin_url() . '#i', sanitize_text_field(wp_unslash($_SERVER['HTTP_REFERER'])))) {
					if (!defined('WP_NETWORK_ADMIN')) {
						define('WP_NETWORK_ADMIN', true);
					}
				}

				// phpcs:ignore
				die(build_leaky_paywall_subscription_row_post_type(array(), sanitize_text_field(wp_unslash($_REQUEST['select-post-key'])), sanitize_text_field(wp_unslash($_REQUEST['row-key']))));
			}
			die();
		}
		add_action('wp_ajax_issuem-leaky-paywall-add-new-subscription-row-post-type', 'build_leaky_paywall_subscription_row_post_type_ajax');
	}


	/**
	 * Build a default restriction row
	 *
	 * @since 1.0.0
	 *
	 * @param array   $restriction The restriction.
	 * @param integer $row_key The row key.
	 * @return mixed Value set for the issuem options.
	 */
	function build_leaky_paywall_default_restriction_row($restriction = array(), $row_key = '')
	{

		$settings = get_leaky_paywall_settings();

		if (empty($restriction)) {
			$restriction = array(
				'post_type'     => '',
				'taxonomy'      => '',
				'allowed_value' => '0',
			);
		}

		if (!isset($restriction['taxonomy'])) {
			$restriction['taxonomy'] = 'all';
		}

		echo '<tr class="issuem-leaky-paywall-restriction-row">';
		$hidden_post_types = array('attachment', 'revision', 'nav_menu_item', 'lp_transaction', 'custom_css');
		$post_types        = get_post_types(array('public' => true), 'objects');

		echo '<td><select class="leaky-paywall-restriction-post-type" id="restriction-post-type-' . esc_attr($row_key) . '" name="restrictions[post_types][' . esc_attr($row_key) . '][post_type]">';
		foreach ($post_types as $post_type) {

			if (in_array($post_type->name, $hidden_post_types, true)) {
				continue;
			}

			echo '<option value="' . esc_attr($post_type->name) . '" ' . selected($post_type->name, $restriction['post_type'], false) . '>' . esc_html($post_type->labels->name) . '</option>';
		}

		echo '</select></td>';

		// get taxonomies for this post type.
		echo '<td><select style="width: 100%;" name="restrictions[post_types][' . esc_attr($row_key) . '][taxonomy]">';
		$tax_post_type = $restriction['post_type'] ? $restriction['post_type'] : 'post';
		$taxes         = get_object_taxonomies($tax_post_type, 'objects');
		$hidden_taxes  = apply_filters('leaky_paywall_settings_hidden_taxonomies', array('post_format', 'yst_prominent_words'));

		echo '<option value="all" ' . selected('all', $restriction['taxonomy'], false) . '>All</option>';

		foreach ($taxes as $tax) {

			if (in_array($tax->name, $hidden_taxes, true)) {
				continue;
			}

			// create option group for this taxonomy.
			echo '<optgroup label="' . esc_attr($tax->label) . '">';

			// create options for this taxonomy.
			leaky_paywall_settings_taxonomy_term_options($tax, $restriction['taxonomy']);

			echo '</optgroup>';
		}
		echo '</select></td>';

		echo '<td>';

		$restriction_allowed_output = max( 0, intval( $restriction['allowed_value'] ) );

		if ('on' === $settings['enable_combined_restrictions']) {
			echo '<p class="allowed-number-helper-text" style="color: #555; font-size: 12px;">Using combined restrictions.</p>';
			echo '<input style="display: none;" id="restriction-allowed-' . esc_attr($row_key) . '" type="number" min="0" class="small-text restriction-allowed-number-setting" name="restrictions[post_types][' . esc_attr($row_key) . '][allowed_value]" value="' . esc_attr($restriction_allowed_output) . '" />';
		} else {
			echo '<p class="allowed-number-helper-text" style="color: #555; font-size: 12px; display: none;">Using combined restrictions.</p>';
			echo '<input id="restriction-allowed-' . esc_attr($row_key) . '" type="number" min="0" class="small-text restriction-allowed-number-setting" name="restrictions[post_types][' . esc_attr($row_key) . '][allowed_value]" value="' . esc_attr($restriction_allowed_output) . '" />';
		}

		echo '</td>';

		echo '<td class="narrow-cell"><span class="delete-x delete-restriction-row">&times;</span></td>';

		echo '</tr>';
	}

	if (!function_exists('leaky_paywall_settings_taxonomy_term_options')) {

		/**
		 * Output the <option> tags for one taxonomy in a settings taxonomy dropdown.
		 *
		 * Taxonomies with more terms than the limit are not listed, because loading
		 * every term (news sites can have hundreds of thousands of tags) exhausts
		 * memory and freezes the browser. A term that is already saved is still
		 * output so the setting is kept when the page is saved.
		 *
		 * @since 5.3.9
		 *
		 * @param WP_Taxonomy $tax      The taxonomy.
		 * @param mixed       $selected The saved taxonomy value (term ID or 'all').
		 */
		function leaky_paywall_settings_taxonomy_term_options($tax, $selected = '')
		{
			/**
			 * Maximum number of terms listed per taxonomy in the settings dropdowns.
			 *
			 * @since 5.3.9
			 *
			 * @param int         $limit Term limit. Default 500.
			 * @param WP_Taxonomy $tax   The taxonomy.
			 */
			$limit = (int) apply_filters('leaky_paywall_settings_taxonomy_term_limit', 500, $tax);
			$count = wp_count_terms(
				array(
					'taxonomy'   => $tax->name,
					'hide_empty' => false,
				)
			);

			if (is_wp_error($count)) {
				return;
			}

			if ((int) $count > $limit) {

				if (is_numeric($selected) && (int) $selected > 0) {
					$saved_term = get_term((int) $selected, $tax->name);

					if ($saved_term instanceof WP_Term) {
						echo '<option value="' . esc_attr($saved_term->term_id) . '" selected="selected">' . esc_html($saved_term->name) . '</option>';
					}
				}

				/* translators: %s: number of terms in the taxonomy */
				echo '<option value="" disabled="disabled">' . esc_html(sprintf(__('Too many terms to list (%s)', 'leaky-paywall'), number_format_i18n((int) $count))) . '</option>';
				return;
			}

			$terms = get_terms(
				array(
					'taxonomy'   => $tax->name,
					'hide_empty' => false,
				)
			);

			if (is_wp_error($terms)) {
				return;
			}

			foreach ($terms as $term) {
				echo '<option value="' . esc_attr($term->term_id) . '" ' . selected($term->term_id, $selected, false) . '>' . esc_html($term->name) . '</option>';
			}
		}
	}

	/**
	 * Get the taxonomies for the selected post type in a restriction setting row
	 *
	 * @since 4.7.5
	 */
	function leaky_paywall_get_restriction_row_post_type_taxonomies()
	{

		if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST['nonce'])), 'leaky-paywall-js-nonce')) {
			die(esc_html__('Failed Security Check', 'leaky-paywall'));
		}

		$post_type    = isset($_REQUEST['post_type']) ? sanitize_text_field(wp_unslash($_REQUEST['post_type'])) : '';
		$taxes        = get_object_taxonomies($post_type, 'objects');
		$hidden_taxes = apply_filters('leaky_paywall_settings_hidden_taxonomies', array('post_format', 'yst_prominent_words'));

		ob_start();
		?>

		<select style="width: 100%;">
			<option value="all">All</option>

			<?php
			foreach ($taxes as $tax) {

				if (in_array($tax->name, $hidden_taxes, true)) {
					continue;
				}

				// create option group for this taxonomy.
				echo '<optgroup label="' . esc_attr($tax->label) . '">';

				// create options for this taxonomy.
				leaky_paywall_settings_taxonomy_term_options($tax);

				echo '</optgroup>';
			}

			?>

		</select>

	<?php
		$content = ob_get_contents();
		ob_end_clean();

		wp_send_json($content);
	}
	add_action('wp_ajax_leaky-paywall-get-restriction-row-post-type-taxonomies', 'leaky_paywall_get_restriction_row_post_type_taxonomies');


	if (!function_exists('build_leaky_paywall_default_restriction_row_ajax')) {

		/**
		 * AJAX Wrapper
		 *
		 * @since 1.0.0
		 */
		function build_leaky_paywall_default_restriction_row_ajax()
		{

			if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST['nonce'])), 'leaky-paywall-js-nonce')) {
				die(esc_html__('Failed Security Check', 'leaky-paywall'));
			}

			if (isset($_REQUEST['row-key'])) {
				// phpcs:ignore
				die(build_leaky_paywall_default_restriction_row(array(), sanitize_text_field(wp_unslash($_REQUEST['row-key']))));
			} else {
				die();
			}
		}
		add_action('wp_ajax_issuem-leaky-paywall-add-new-restriction-row', 'build_leaky_paywall_default_restriction_row_ajax');
	}

	/**
	 * AJAX handler to toggle an email's enabled/disabled state.
	 */
	function leaky_paywall_ajax_toggle_email() {
		check_ajax_referer( 'leaky-paywall-js-nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized', 403 );
		}

		$email_id = isset( $_POST['email_id'] ) ? sanitize_text_field( wp_unslash( $_POST['email_id'] ) ) : '';
		$email    = LP_Emails::instance()->get_email( $email_id );

		if ( ! $email ) {
			wp_send_json_error( 'Email not found', 404 );
		}

		$option_key          = 'leaky_paywall_email_' . $email->id . '_settings';
		$settings            = get_option( $option_key, array() );
		$currently_enabled   = isset( $settings['enabled'] ) && 'yes' === $settings['enabled'];
		$settings['enabled'] = $currently_enabled ? 'no' : 'yes';

		update_option( $option_key, $settings );

		wp_send_json_success( array( 'enabled' => $settings['enabled'] ) );
	}
	add_action( 'wp_ajax_lp_toggle_email', 'leaky_paywall_ajax_toggle_email' );

	if (!function_exists('wp_print_r')) {

		/**
		 * Helper function used for printing out debug information
		 *
		 * HT: Glenn Ansley @ iThemes.com
		 *
		 * @since 1.0.0
		 *
		 * @param int  $args Arguments to pass to print_r.
		 * @param bool $die TRUE to die else FALSE (default TRUE).
		 */
		function wp_print_r($args, $die = true)
		{

			$echo = '<pre>' . print_r($args, true) . '</pre>';

			if ($die) {
				die(esc_attr($echo));
			} else {
				echo esc_attr($echo);
			}
		}
	}

	if (!function_exists('get_leaky_paywall_subscription_level')) {
		/**
		 * Get the Leaky Paywall level
		 *
		 * @param int $level_id The level id.
		 */
		function get_leaky_paywall_subscription_level($level_id)
		{

			$settings = get_leaky_paywall_settings();

			$level_id = apply_filters('get_leaky_paywall_subscription_level_level_id', $level_id);
			if (isset($settings['levels'][$level_id])) {
				$level       = $settings['levels'][$level_id];
				$level['id'] = $level_id;
			} else {
				$level = false;
			}

			return apply_filters('get_leaky_paywall_subscription_level', $level, $level_id);
		}
	}

	if (!function_exists('leaky_paywall_subscription_options')) {

		/**
		 * Display the subscription card options
		 */
		function leaky_paywall_subscription_options()
		{

			global $blog_id;

			$settings          = get_leaky_paywall_settings();
			$mode              = leaky_paywall_get_current_mode();
			$site              = leaky_paywall_get_current_site();
			$current_level_ids = leaky_paywall_subscriber_current_level_ids();

			$results = apply_filters('leaky_paywall_subscription_options', '');
			// If someone wants to completely override this, they can with the above filter.
			if (empty($results)) {

				$has_allowed_value = false;
				$results          .= '<h2 class="subscription-options-title">' . __('Subscription Options', 'leaky-paywall') . '</h2>';

				$results .= apply_filters('leaky_paywall_subscription_options_header', '');

				if (!empty($settings['levels'])) {

					$results .= apply_filters('leaky_paywall_before_subscription_options', '');

					$results .= '<div class="leaky_paywall_subscription_options">';
					foreach (apply_filters('leaky_paywall_subscription_levels', $settings['levels']) as $level_id => $level) {

						if (!empty($level['deleted'])) {
							continue;
						}

						if (isset($level['hide_subscribe_card']) && 'on' === $level['hide_subscribe_card']) {
							continue;
						}

						if (is_multisite_premium() && !empty($level['site']) && 'all' !== $level['site'] && $blog_id !== $level['site']) {
							continue;
						}

						$level = apply_filters('leaky_paywall_subscription_options_level', $level, $level_id);

						if (isset($level['recurring']) && 'on' === $level['recurring']) {
							$is_recurring = true;
						} else {
							$is_recurring = false;
						}

						$payment_options = '';
						$allowed_content = '';

						if (in_array($level_id, $current_level_ids)) {
							$current_level = 'current-level';
						} else {
							$current_level = '';
						}

						$results .= '<div id="option-' . $level_id . '" class="leaky_paywall_subscription_option ' . $current_level . '">';
						if ($current_level) {
							$results .= '<p class="leaky-paywall-subscription-current-level">' .  __('Your Current Level', 'leaky-paywall') . '</p>';
						}
						$results .= '<h3 class="leaky_paywall_subscription_option_title">' . apply_filters('leaky_paywall_subscription_option_title', stripslashes($level['label'])) . '</h3>';

						$results .= '<div class="leaky_paywall_subscription_allowed_content">';

						if (!empty($level['post_types']) && empty($level['description'])) {
							foreach ($level['post_types'] as $post_type) {

								if (isset($post_type['taxonomy'])) {

									$term = get_term_by('term_taxonomy_id', $post_type['taxonomy']);

									if (is_object($term)) {
										$name = $term->name;
									} else {
										$name = '';
									}

									$post_type_obj = get_post_type_object($post_type['post_type']);
									if (!empty($post_type_obj)) {
										// 'unlimited' is the admin dropdown value; when chosen
										// the numeric allowed_value input is hidden and its
										// stored value stays at the default 0 — gating the
										// unlimited branch on the numeric value alone would
										// then render "Access 0 …" by mistake.
										$is_unlimited = isset($post_type['allowed']) && 'unlimited' === $post_type['allowed'];

										if ($is_unlimited) {
											/* Translators: %1$s - name, %2$s - post type name */
											$allowed_content .= '<p>' . sprintf(__('Unlimited %1$s %2$s', 'leaky-paywall'), $name, $post_type_obj->labels->name) . '</p>';
										} elseif (0 <= $post_type['allowed_value']) {
											$has_allowed_value = true;
											$plural = (1 === (int) $post_type['allowed_value']) ? '' : 's';

											/* Translators: %1$s - allowed value, %2$s - name, %3$s - post type name */
											$allowed_content .= '<p>' . sprintf(__('Access %1$s %2$s %3$s*', 'leaky-paywall'), $post_type['allowed_value'], $name, $post_type_obj->labels->singular_name . $plural) . '</p>';
										}
									}
								} else {

									/* @todo: We may need to change the site ID during this process, some sites may have different post types enabled */
									$post_type_obj = get_post_type_object($post_type['post_type']);
									if (!empty($post_type_obj)) {
										$is_unlimited = isset($post_type['allowed']) && 'unlimited' === $post_type['allowed'];

										if ($is_unlimited) {
											/* Translators: %s - type of post object */
											$allowed_content .= '<p>' . sprintf(__('Unlimited %s', 'leaky-paywall'), $post_type_obj->labels->name) . '</p>';
										} elseif (0 <= $post_type['allowed_value']) {
											$has_allowed_value = true;
											$plural = (1 === (int) $post_type['allowed_value']) ? '' : 's';

											/* Translators: %1$s - allowed value, %2$s - post type name */
											$allowed_content .= '<p>' . sprintf(__('Access %1$s %2$s*', 'leaky-paywall'), $post_type['allowed_value'], $post_type_obj->labels->singular_name . $plural) . '</p>';
										}
									}
								}
							}
						} else {
							$allowed_content = stripslashes($level['description']);
						}
						$results .= apply_filters('leaky_paywall_subscription_options_allowed_content', $allowed_content, $level_id, $level);
						$results .= '</div>';

						$subscription_price = '';

						$subscription_price .= '<div class="leaky_paywall_subscription_price">';
						$subscription_price .= '<p>';
						if (!empty($level['price'])) {
							if (!empty($level['recurring']) && 'on' === $level['recurring'] && apply_filters('leaky_paywall_subscription_options_price_recurring_on', true, $current_level)) {
								$subscription_price .= '<strong>' . leaky_paywall_get_level_display_price($level) . ' ' . leaky_paywall_human_readable_interval($level['interval_count'], $level['interval']) . ' ' . __('(recurring)', 'leaky-paywall') . '</strong>';
								$subscription_price .= apply_filters('leaky_paywall_before_subscription_options_recurring_price', '');
							} else {
								/* Translators: %1$s - display price, %2$s - interval */
								$subscription_price .= '<strong>' . sprintf(__('%1$s %2$s', 'leaky-paywall'), leaky_paywall_get_level_display_price($level), leaky_paywall_human_readable_interval($level['interval_count'], $level['interval'])) . '</strong>';
								$subscription_price .= apply_filters('leaky_paywall_before_subscription_options_non_recurring_price', '');
							}

							if (!empty($level['trial_period'])) {
								/* Translators: %s - trial period days */
								$subscription_price .= '<span class="leaky-paywall-trial-period">' . sprintf(__('Free for the first %s day(s)', 'leaky-paywall'), $level['trial_period']) . '</span>';
							}
						} else {
							$subscription_price .= '<strong>' . __('Free', 'leaky-paywall') . '</strong>';
						}

						$subscription_price .= '</p>';
						$subscription_price .= '</div>';

						$results .= apply_filters('leaky_paywall_subscription_options_subscription_price', $subscription_price, $level_id, $level);

						$subscription_action  = '';
						$subscription_action .= '<div class="leaky_paywall_subscription_payment_options">';

						// Don't show payment options if the users is currently subscribed to this level and it is a recurring level.
						if (in_array($level_id, $current_level_ids, true)) {

							$subscription_action .= '<div class="leaky_paywall_subscription_current_level"><span>';
							$subscription_action .= __('Your Current Subscription', 'leaky-paywall');
							$subscription_action .= '</span></div>';
						}

						if (in_array($level_id, $current_level_ids, true) && leaky_paywall_user_has_access() && $is_recurring) {
							$subscription_action .= ''; // they already have an active recurring subscription to this level.
						} else {

							$subscription_action .= apply_filters('leaky_paywall_subscription_options_payment_options', $payment_options, $level, $level_id);
						}

						$subscription_action .= '</div>';

						$results .= apply_filters('leaky_paywall_subscription_options_subscription_action', $subscription_action, $level_id, $current_level_ids, $payment_options);

						$results .= '</div>';
					}

					$results .= apply_filters('leaky_paywall_subscription_options_after_last_subscription_option', '');

					$results .= '</div>';

					$results .= apply_filters('leaky_paywall_subscription_options_after_subscription_options', '');

					if ($has_allowed_value) {

						$results .= '<div class="leaky_paywall_subscription_limit_details">';
						$results .= '*' . ucfirst(leaky_paywall_human_readable_interval($settings['cookie_expiration'], $settings['cookie_expiration_interval']));
						$results .= '</div>';
					}
				}

				$results .= apply_filters('leaky_paywall_subscription_options_footer', '');
			}

			return $results;
		}
	}


	/**
	 * Pass a PHP date format string to this function to return its jQuery datepicker equivalent
	 *
	 * @since 1.1.0
	 * @param string $date_format PHP Date Format.
	 * @return string jQuery datePicker Format.
	 */
	function leaky_paywall_jquery_datepicker_format($date_format)
	{

		// http://us2.php.net/manual/en/function.date.php .
		// http://api.jqueryui.com/datepicker/#utility-formatDate .
		$php_format = array(
			// day.
			'/d/', // Day of the month, 2 digits with leading zeros.
			'/D/', // A textual representation of a day, three letters.
			'/j/', // Day of the month without leading zeros.
			'/l/', // A full textual representation of the day of the week.
			// '/N/', //ISO-8601 numeric representation of the day of the week (added in PHP 5.1.0).
			// '/S/', //English ordinal suffix for the day of the month, 2 characters.
			// '/w/', //Numeric representation of the day of the week.
			'/z/', // The day of the year (starting from 0).

			// week.
			// '/W/', //ISO-8601 week number of year, weeks starting on Monday (added in PHP 4.1.0).

			// month.
			'/F/', // A full textual representation of a month, such as January or March.
			'/m/', // Numeric representation of a month, with leading zeros.
			'/M/', // A short textual representation of a month, three letters.
			'/n/', // numeric month no leading zeros.
			// 't/', //Number of days in the given month.

			// year.
			// '/L/', //Whether it's a leap year.
			// '/o/', //ISO-8601 year number. This has the same value as Y, except that if the ISO week number (W) belongs to the previous or next year, that year is used instead. (added in PHP 5.1.0).
			'/Y/', // A full numeric representation of a year, 4 digits.
			'/y/', // A two digit representation of a year.
		);

		$datepicker_format = array(
			// day.
			'dd', // day of month (two digit).
			'D',  // day name short.
			'd',  // day of month (no leading zero).
			'DD', // day name long.
			// '',   //N - Equivalent does not exist in datePicker.
			// '',   //S - Equivalent does not exist in datePicker.
			// '',   //w - Equivalent does not exist in datePicker.
			'z' => 'o',  // The day of the year (starting from 0).

			// week.
			// '',   //W - Equivalent does not exist in datePicker.

			// month.
			'MM', // month name long.
			'mm', // month of year (two digit).
			'M',  // month name short.
			'm',  // month of year (no leading zero).
			// '',   //t - Equivalent does not exist in datePicker.

			// year.
			// '',   //L - Equivalent does not exist in datePicker.
			// '',   //o - Equivalent does not exist in datePicker.
			'yy', // year (four digit).
			'y',  // month name long.
		);

		return preg_replace($php_format, $datepicker_format, preg_quote($date_format, '/'));
	}


	/**
	 * Add lost password link to login form
	 */
	function leaky_paywall_add_lost_password_link()
	{
		return '<a id="leaky-paywall-lost-password-link" href="' . wp_lostpassword_url() . '">' . __('Lost Password?', 'leaky-paywall') . '</a>';
	}


	/**
	 * Get the payment gateways
	 *
	 * @return array $gateways The gateways.
	 */
	function leaky_paywall_payment_gateways()
	{
		$gateways = array(
			'manual'            => __('Manual', 'leaky-paywall'),
			'stripe'            => __('Stripe', 'leaky-paywall'),
			'paypal_standard'   => __('PayPal Standard', 'leaky-paywall'),
			'free_registration' => __('Free Registration', 'leaky-paywall'),
		);
		return apply_filters('leaky_paywall_subscriber_payment_gateways', $gateways);
	}


	/**
	 * Create a human readable interval
	 *
	 * @param string $interval_count The interval count.
	 * @param string $interval The interval.
	 */
	function leaky_paywall_human_readable_interval($interval_count, $interval)
	{

		if (0 >= $interval_count) {
			return __('for life', 'leaky-paywall');
		}

		if (1 < $interval_count) {
			$interval .= 's';
		}

		switch ($interval) {
			case 'day':
				$interval_str = __('day', 'leaky-paywall');
				break;
			case 'days':
				$interval_str = __('days', 'leaky-paywall');
				break;
			case 'week':
				$interval_str = __('week', 'leaky-paywall');
				break;
			case 'weeks':
				$interval_str = __('weeks', 'leaky-paywall');
				break;
			case 'month':
				$interval_str = __('month', 'leaky-paywall');
				break;
			case 'months':
				$interval_str = __('months', 'leaky-paywall');
				break;
			case 'year':
				$interval_str = __('year', 'leaky-paywall');
				break;
			case 'years':
				$interval_str = __('years', 'leaky-paywall');
				break;
			default:
				$interval_str = $interval;
				break;
		}

		if (1 === $interval_count) {
			return __('every', 'leaky-paywall') . ' ' . $interval_str;
		} else {
			return __('every', 'leaky-paywall') . ' ' . $interval_count . ' ' . $interval_str;
		}
	}


	/**
	 * Send email based on subscription status
	 *
	 * @param integer $user_id The user id.
	 * @param string  $status The status of the notification.
	 * @param array   $args The details of the subscriber.
	 */
	function leaky_paywall_email_subscription_status( $user_id, $status = 'new', $args = '' ) {

		if ( empty( $user_id ) ) {
			return;
		}

		$password = '';
		if ( ! empty( $args ) && is_array( $args ) ) {
			$password = isset( $args['password'] ) ? $args['password'] : '';
		}

		do_action( 'leaky_paywall_before_email_status', $user_id, $status );

		$emails     = LP_Emails::instance();
		$email_args = array( 'password' => $password, 'status' => $status );

		switch ( $status ) {
			case 'new':
			case 'update':
				$new_sub = $emails->get_email( 'new_subscriber' );
				if ( $new_sub ) {
					$new_sub->trigger( $user_id, $email_args );
				}

				$admin = $emails->get_email( 'admin_new_subscriber' );
				if ( $admin ) {
					$admin->trigger( $user_id, $email_args );
				}
				break;

			case 'renewal_reminder':
				$renewal = $emails->get_email( 'renewal_reminder' );
				if ( $renewal ) {
					$renewal->trigger( $user_id, $email_args );
				}
				break;
		}
	}


	/**
	 * Register cron job on plugin activation.
	 */
	function leaky_paywall_process_renewal_reminder_schedule()
	{

		if (!wp_next_scheduled('leaky_paywall_process_renewal_reminder')) {
			wp_schedule_event(time(), 'daily', 'leaky_paywall_process_renewal_reminder');
		}
	}
	add_action('admin_init', 'leaky_paywall_process_renewal_reminder_schedule');

	/**
	 * Remove our renewal reminder scheduled event if Leaky Paywall is deactivated
	 */
	function leaky_paywall_process_renewal_reminder_deactivation()
	{
		wp_clear_scheduled_hook('leaky_paywall_process_renewal_reminder');
	}
	register_deactivation_hook(__FILE__, 'leaky_paywall_process_renewal_reminder_deactivation');


	/**
	 * Process renewal reminder email for each Leaky Paywall subscriber
	 *
	 * @since 4.9.3
	 */
	function leaky_paywall_maybe_send_renewal_reminder()
	{

		$renewal_email = LP_Emails::instance()->get_email( 'renewal_reminder' );

		if ( ! $renewal_email || ! $renewal_email->is_enabled() ) {
			return;
		}

		if ( empty( $renewal_email->body ) ) {
			return;
		}

		$mode = leaky_paywall_get_current_mode();
		$site = leaky_paywall_get_current_site();

		leaky_paywall_log(current_time('Y-m-d'), 'process renewal reminder');

		$start_date = time(); // now
		$end_date = strtotime('+' . absint( $renewal_email->days_before ) . ' day'); // x days in the future

		$args = array(
			'number'     => 99,
			'meta_query' => array(
				'relation' => 'AND',
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_level_id' . $site,
					'compare' => 'EXISTS',
				),
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_expires' . $site,
					'value'   => array(gmdate('Y-m-d', $start_date), gmdate('Y-m-d', $end_date)),
					'compare' => 'BETWEEN',
					'type'    => 'DATE',
				),
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_expires' . $site,
					'value'   => '0000-00-00 00:00:00',
					'compare' => '!=',
				),

			),
		);

		$users = get_users($args);

		if (empty($users)) {
			return;
		}

		foreach ($users as $user) {

			$user_id    = $user->ID;
			$expiration = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, true);
			$plan       = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_plan' . $site, true);

			// do not send renewal reminders to users with recurring plans.
			if (!empty($plan)) {
				continue;
			}

			// user does not have an expiration date sent, so we can't do the calculations needed.
			if (empty($expiration) || '0000-00-00 00:00:00' === $expiration) {
				continue;
			}

			// if expiration is the past, continue.
			if (strtotime($expiration) < current_time('timestamp')) {
				continue;
			}

			$already_emailed = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_renewal_emailed' . $site, true);

			if ($already_emailed) {
				continue;
			}

			/**
			 * Filters whether to send the renewal reminder to this subscriber.
			 *
			 * Extensions that send their own reminder (for example Gift
			 * Subscriptions) return false so the reader doesn't get two.
			 *
			 * @param bool $send    Whether to send. Default true.
			 * @param int  $user_id Subscriber user ID.
			 */
			if (!apply_filters('leaky_paywall_send_renewal_reminder', true, $user_id)) {
				continue;
			}

			leaky_paywall_email_subscription_status($user_id, 'renewal_reminder');
			update_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_renewal_emailed' . $site, current_time('timestamp'));
		}
	}
	add_action('leaky_paywall_process_renewal_reminder', 'leaky_paywall_maybe_send_renewal_reminder');

	/**
	 * Clear the renewal reminder flag when a subscriber's expiration date changes,
	 * so a renewal, gift or admin edit gets a reminder for the new term.
	 *
	 * Runs before the write so the old value can be compared by date: a save that
	 * only changes the stored format (2026-12-10 vs 2026-12-10 23:59:59) keeps the flag.
	 *
	 * @param null|bool $check      Short-circuit value, passed through untouched.
	 * @param int       $user_id    User ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value New value.
	 * @return null|bool
	 */
	function leaky_paywall_reset_renewal_reminder_flag( $check, $user_id, $meta_key, $meta_value ) {
		if ( ! preg_match( '/^_issuem_leaky_paywall_(live|test)_expires(_\d+)?$/', $meta_key, $matches ) ) {
			return $check;
		}

		$flag_key = '_issuem_leaky_paywall_' . $matches[1] . '_renewal_emailed' . ( isset( $matches[2] ) ? $matches[2] : '' );

		if ( ! get_user_meta( $user_id, $flag_key, true ) ) {
			return $check;
		}

		$old_time = strtotime( (string) get_user_meta( $user_id, $meta_key, true ) );
		$new_time = strtotime( (string) $meta_value );
		$old_date = $old_time ? gmdate( 'Y-m-d', $old_time ) : '';
		$new_date = $new_time ? gmdate( 'Y-m-d', $new_time ) : '';

		if ( $old_date !== $new_date ) {
			delete_user_meta( $user_id, $flag_key );
		}

		return $check;
	}
	add_filter( 'update_user_metadata', 'leaky_paywall_reset_renewal_reminder_flag', 10, 4 );
	add_filter( 'add_user_metadata', 'leaky_paywall_reset_renewal_reminder_flag', 10, 4 );


	/**
	 * Register the expiration check cron job.
	 *
	 * Hooked to `init` (not `admin_init`) so scheduling happens on any page
	 * load, frontend or admin. The earlier admin_init-only version silently
	 * failed to schedule when no one visited wp-admin, which — combined with
	 * a non-firing WP-Cron — left users' expiration status untouched
	 * indefinitely.
	 *
	 * @since 4.23.0
	 */
	function leaky_paywall_expiration_check_schedule() {
		if ( ! wp_next_scheduled( 'leaky_paywall_process_expiration_check' ) ) {
			wp_schedule_event( time(), 'daily', 'leaky_paywall_process_expiration_check' );
		}
	}
	add_action( 'init', 'leaky_paywall_expiration_check_schedule' );

	/**
	 * Clear the expiration check cron on plugin deactivation.
	 *
	 * @since 4.23.0
	 */
	function leaky_paywall_expiration_check_deactivation() {
		wp_clear_scheduled_hook( 'leaky_paywall_process_expiration_check' );
	}
	register_deactivation_hook( __FILE__, 'leaky_paywall_expiration_check_deactivation' );

	/**
	 * Safety net: transition subscribers with access-granting statuses
	 * whose expiration dates have passed to 'expired'.
	 *
	 * Processes in batches to avoid memory issues on large sites.
	 *
	 * @since 4.23.0
	 */
	function leaky_paywall_process_expiration_check() {
		$mode = leaky_paywall_get_current_mode();
		$site = leaky_paywall_get_current_site();

		// Include pending_cancel. Historically we excluded it here and
		// deferred to the gateway's subscription.deleted webhook — that
		// works when the webhook actually arrives, but a missed delivery
		// (Stripe outage, WAF rule, receiver blocked, wp-cron dead) left
		// canceled subscribers with content access for months. The
		// 24-hour grace period below still gives the webhook first
		// shot; this is the safety net for when it doesn't fire.
		$cron_statuses = leaky_paywall_access_statuses();
		$cron_statuses = array_values( $cron_statuses );
		$expires_key   = '_issuem_leaky_paywall_' . $mode . '_expires' . $site;

		// Grace period: don't expire until 24 hours after expiration.
		// This gives payment gateways time to process renewals and send
		// webhooks before the cron steps in (prevents the end-of-February
		// race condition where Stripe invoices are pending but not yet paid).
		$grace_cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-24 hours' ) );

		$args = array(
			'number'     => 200,
			'meta_query' => array(
				'relation' => 'AND',
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site,
					'value'   => $cron_statuses,
					'compare' => 'IN',
				),
				array(
					'key'     => $expires_key,
					'value'   => $grace_cutoff,
					'compare' => '<',
					'type'    => 'DATETIME',
				),
				array(
					'key'     => $expires_key,
					'value'   => '0000-00-00 00:00:00',
					'compare' => '!=',
				),
				array(
					'key'     => $expires_key,
					'value'   => '0',
					'compare' => '!=',
				),
				array(
					'key'     => $expires_key,
					'value'   => '',
					'compare' => '!=',
				),
			),
		);

		$users = get_users( $args );

		if ( empty( $users ) ) {
			return;
		}

		foreach ( $users as $user ) {
			$status = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site, true );

			// For past_due subscribers, verify with Stripe before expiring.
			if ( 'past_due' === $status ) {
				leaky_paywall_sync_past_due_subscriber( $user );
				continue;
			}

			leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'cron' );
			do_action( 'leaky_paywall_cron_expired_subscriber', $user );
		}
	}
	add_action( 'leaky_paywall_process_expiration_check', 'leaky_paywall_process_expiration_check' );

	/**
	 * Sync a past_due subscriber with Stripe to determine if their subscription
	 * has been canceled. If no active subscription is found, expire them.
	 *
	 * @since 5.0.6
	 *
	 * @param WP_User $user The subscriber.
	 */
	function leaky_paywall_sync_past_due_subscriber( $user ) {
		$mode          = leaky_paywall_get_current_mode();
		$site          = leaky_paywall_get_current_site();
		$subscriber_id = lp_get_subscriber_meta( 'subscriber_id', $user );

		if ( ! $subscriber_id ) {
			leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'cron' );
			do_action( 'leaky_paywall_cron_expired_subscriber', $user );
			return;
		}

		$gateway = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true );

		if ( 'stripe' !== $gateway && 'stripe_checkout' !== $gateway ) {
			leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'cron' );
			do_action( 'leaky_paywall_cron_expired_subscriber', $user );
			return;
		}

		try {
			$stripe        = leaky_paywall_initialize_stripe_api();
			$subscriptions = $stripe->subscriptions->all( array(
				'customer' => $subscriber_id,
				'status'   => 'past_due',
				'limit'    => 1,
			), leaky_paywall_get_stripe_connect_params() );

			if ( ! empty( $subscriptions->data ) ) {
				// Stripe still says past_due — leave them alone, retries may still be in progress.
				return;
			}

			// No past_due subscription found — check if there's an active one.
			$active_subs = $stripe->subscriptions->all( array(
				'customer' => $subscriber_id,
				'status'   => 'active',
				'limit'    => 1,
			), leaky_paywall_get_stripe_connect_params() );

			if ( ! empty( $active_subs->data ) ) {
				leaky_paywall_set_subscriber_status( $user->ID, 'active', 'cron' );
				return;
			}

			// No active or past_due subscription — expire them.
			leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'cron' );
			do_action( 'leaky_paywall_cron_expired_subscriber', $user );

		} catch ( \Throwable $th ) {
			leaky_paywall_log_error( $th->getMessage(), 'leaky paywall - past_due sync error for user ' . $user->ID );
		}
	}


	/**
	 * One-time migration to move email settings from the monolithic LP settings
	 * array to per-email wp_option keys.
	 *
	 * Converts the inverted checkbox logic ('on' = disabled) to standard
	 * 'yes'/'no' values.
	 *
	 * @since 4.23.0
	 */
	function lp_maybe_migrate_email_settings() {

		if ( get_option( 'lp_email_settings_migrated' ) ) {
			return;
		}

		$settings = get_option( 'issuem-leaky-paywall' );

		if ( ! $settings ) {
			update_option( 'lp_email_settings_migrated', '1' );
			return;
		}

		// New Subscriber Email.
		// Old inverted logic: 'on' = disabled, 'off' = enabled.
		$new_sub = array(
			'enabled' => ( isset( $settings['new_subscriber_email'] ) && 'on' === $settings['new_subscriber_email'] ) ? 'no' : 'yes',
			'subject' => isset( $settings['new_email_subject'] ) ? $settings['new_email_subject'] : '',
			'body'    => isset( $settings['new_email_body'] ) ? $settings['new_email_body'] : '',
		);
		update_option( 'leaky_paywall_email_new_subscriber_settings', $new_sub );

		// Admin New Subscriber Email.
		$admin_new = array(
			'enabled'    => ( isset( $settings['new_subscriber_admin_email'] ) && 'on' === $settings['new_subscriber_admin_email'] ) ? 'no' : 'yes',
			'subject'    => isset( $settings['admin_new_subscriber_email_subject'] ) ? $settings['admin_new_subscriber_email_subject'] : '',
			'body'       => '',
			'recipients' => isset( $settings['admin_new_subscriber_email_recipients'] ) ? $settings['admin_new_subscriber_email_recipients'] : get_option( 'admin_email' ),
		);
		update_option( 'leaky_paywall_email_admin_new_subscriber_settings', $admin_new );

		// Renewal Reminder Email.
		$renewal = array(
			'enabled'     => ( isset( $settings['renewal_reminder_email'] ) && 'on' === $settings['renewal_reminder_email'] ) ? 'no' : 'yes',
			'subject'     => isset( $settings['renewal_reminder_email_subject'] ) ? $settings['renewal_reminder_email_subject'] : '',
			'body'        => isset( $settings['renewal_reminder_email_body'] ) ? $settings['renewal_reminder_email_body'] : '',
			'days_before' => isset( $settings['renewal_reminder_days_before'] ) ? $settings['renewal_reminder_days_before'] : '7',
		);
		update_option( 'leaky_paywall_email_renewal_reminder_settings', $renewal );

		update_option( 'lp_email_settings_migrated', '1' );

		leaky_paywall_log( 'Email settings migrated to per-email options', 'migration' );
	}
	add_action( 'admin_init', 'lp_maybe_migrate_email_settings', 5 );


	/**
	 * Schedule the status migration to run in the background via Action Scheduler.
	 *
	 * @since 4.23.0
	 * @since 4.24.0 Moved from admin_init to Action Scheduler for performance.
	 */
	function leaky_paywall_maybe_schedule_status_migration() {
		if ( get_option( 'leaky_paywall_status_migration_v2' ) ) {
			return;
		}

		if ( as_has_scheduled_action( 'leaky_paywall_run_status_migration_batch' ) ) {
			return;
		}

		as_enqueue_async_action( 'leaky_paywall_run_status_migration_batch' );
	}
	add_action( 'admin_init', 'leaky_paywall_maybe_schedule_status_migration' );

	/**
	 * One-time migration to align existing subscriber statuses with the new
	 * status-as-source-of-truth system. Runs in the background via Action Scheduler.
	 *
	 * 1. canceled Stripe subscribers → sync with Stripe for authoritative status
	 * 2. canceled non-Stripe subscribers + future expiration → pending_cancel
	 * 3. active/trial + past expiration + no recurring plan → expired
	 * 4. remaining canceled non-Stripe subscribers + past/no expiration → expired
	 *
	 * @since 4.23.0
	 * @since 4.24.0 Runs as an async Action Scheduler batch instead of on admin_init.
	 * @since 4.25.0 Sync canceled Stripe subscribers with Stripe before migrating.
	 */
	function leaky_paywall_run_status_migration_batch() {

		$mode      = leaky_paywall_get_current_mode();
		$site      = leaky_paywall_get_current_site();
		$now       = gmdate( 'Y-m-d H:i:s' );
		$batch     = 100;
		$processed = 0;

		// 1. Canceled Stripe subscribers → sync with Stripe for authoritative status.
		// The LP expires meta may not reflect the actual Stripe subscription period end,
		// so we check Stripe directly instead of relying on the local expires date.
		// This step is API-heavy — up to 4 Stripe requests per user — so we
		// process fewer per batch than the other steps and pace the calls, to
		// keep well under conntrack/egress caps on managed hosts.
		//
		// Each user is synced once. The sync can legitimately leave a user
		// canceled (a future not_started SubscriptionSchedule, no subscriptions,
		// a Stripe error), and without the marker those users matched this query
		// again every batch, so the migration never finished and kept making
		// Stripe calls for the same users indefinitely. Users still canceled after
		// their sync are handled by steps 2 and 4 below.
		$stripe_batch          = 25;
		$synced_key            = '_issuem_leaky_paywall_' . $mode . '_status_migration_v2_synced' . $site;
		$canceled_stripe_users = get_users( array(
			'number'     => $stripe_batch,
			'meta_query' => array(
				'relation' => 'AND',
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site,
					'value'   => 'canceled',
					'compare' => '=',
				),
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site,
					'value'   => 'cus_',
					'compare' => 'LIKE',
				),
				array(
					'key'     => $synced_key,
					'compare' => 'NOT EXISTS',
				),
			),
		) );

		foreach ( $canceled_stripe_users as $user ) {
			update_user_meta( $user->ID, $synced_key, gmdate( 'Y-m-d H:i:s' ) );

			if ( function_exists( 'leaky_paywall_sync_stripe_subscription' ) ) {
				leaky_paywall_sync_stripe_subscription( $user );
				// Pace outbound API calls at ~5/user/sec so the migration
				// doesn't saturate outbound connections on hosts with tight
				// conntrack or egress limits.
				usleep( 200000 );
			} else {
				leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'migration' );
			}
			$processed++;
		}

		// 2. Canceled non-Stripe subscribers with future expiration → pending_cancel.
		$users_to_pending = get_users( array(
			'number'     => $batch,
			'meta_query' => array(
				'relation' => 'AND',
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site,
					'value'   => 'canceled',
					'compare' => '=',
				),
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_expires' . $site,
					'value'   => $now,
					'compare' => '>',
					'type'    => 'DATETIME',
				),
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_expires' . $site,
					'value'   => '0000-00-00 00:00:00',
					'compare' => '!=',
				),
			),
		) );

		foreach ( $users_to_pending as $user ) {
			leaky_paywall_set_subscriber_status( $user->ID, 'pending_cancel', 'migration' );
			$processed++;
		}

		// 3. Active/trial subscribers with past expiration + no recurring plan → expired.
		// Note: Active subscribers with a recurring plan are skipped — their subscription may still be valid.
		$users_to_expire = get_users( array(
			'number'     => $batch,
			'meta_query' => array(
				'relation' => 'AND',
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site,
					'value'   => array( 'active', 'trial' ),
					'compare' => 'IN',
				),
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_expires' . $site,
					'value'   => $now,
					'compare' => '<',
					'type'    => 'DATETIME',
				),
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_expires' . $site,
					'value'   => '0000-00-00 00:00:00',
					'compare' => '!=',
				),
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_expires' . $site,
					'value'   => '0',
					'compare' => '!=',
				),
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_expires' . $site,
					'value'   => '',
					'compare' => '!=',
				),
			),
		) );

		foreach ( $users_to_expire as $user ) {
			$old_status = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site, true );
			$plan       = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_plan' . $site, true );

			// Skip active recurring subscribers — their subscription may still be valid.
			if ( 'active' === $old_status && ! empty( $plan ) ) {
				continue;
			}

			leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'migration' );
			$processed++;
		}

		// 4. Remaining canceled non-Stripe subscribers with past or no expiration → expired.
		$users_canceled_expired = get_users( array(
			'number'     => $batch,
			'meta_query' => array(
				'relation' => 'AND',
				array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site,
					'value'   => 'canceled',
					'compare' => '=',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => '_issuem_leaky_paywall_' . $mode . '_expires' . $site,
						'value'   => $now,
						'compare' => '<',
						'type'    => 'DATETIME',
					),
					array(
						'key'     => '_issuem_leaky_paywall_' . $mode . '_expires' . $site,
						'value'   => '0000-00-00 00:00:00',
						'compare' => '=',
					),
				),
			),
		) );

		foreach ( $users_canceled_expired as $user ) {
			leaky_paywall_set_subscriber_status( $user->ID, 'expired', 'migration' );
			$processed++;
		}

		if ( 0 === $processed ) {
			update_option( 'leaky_paywall_status_migration_v2', true );
			leaky_paywall_log( 'Status migration v2 complete', 'migration' );
		} else {
			leaky_paywall_log( 'Migrated ' . $processed . ' subscribers, scheduling next batch', 'migration' );
			as_enqueue_async_action( 'leaky_paywall_run_status_migration_batch' );
		}
	}
	add_action( 'leaky_paywall_run_status_migration_batch', 'leaky_paywall_run_status_migration_batch' );


	/**
	 * Calculate the differce between two date values
	 *
	 * @since 4.9.3
	 * @param string $date_1 The first date.
	 * @param string $date_2 The second date.
	 * @param string $difference_format The difference format.
	 * @return string
	 */
	function leaky_paywall_date_difference($date_1, $date_2, $difference_format = '%a')
	{

		$datetime1 = date_create($date_1);
		$datetime2 = date_create($date_2);

		$interval = date_diff($datetime1, $datetime2);

		return $interval->format($difference_format);
	}

	/**
	 * Set email content type
	 *
	 * @param string $content_type The content type.
	 * @return string
	 */
	function leaky_paywall_set_email_content_type($content_type)
	{
		return 'text/html';
	}


	/**
	 * Filter email tags
	 *
	 * @param string $message The email message.
	 * @param int    $user_id The user id.
	 * @param string $display_name The display name of the user.
	 * @param string $password The password of the user.
	 * @return string
	 */
	function leaky_paywall_filter_email_tags($message, $user_id, $display_name, $password)
	{

		$user = get_userdata($user_id);

		if ( ! $user ) {
			return $message;
		}

		$site_name = stripslashes_deep(html_entity_decode(get_bloginfo('name'), ENT_COMPAT, 'UTF-8'));

		$values = array(
			'blogname'    => $site_name,
			'sitename'    => $site_name,
			'username'    => $user->user_login,
			'useremail'   => $user->user_email,
			'firstname'   => $user->user_firstname,
			'lastname'    => $user->user_lastname,
			'displayname' => $display_name,
			'password'    => $password,
		);

		// Match %token% or %token|fallback%. The fallback supplies a default when
		// the token resolves to an empty string (e.g. %firstname|there% renders
		// "there" for subscribers with no first name on file).
		$message = preg_replace_callback(
			'/%([a-z_][a-z0-9_]*)(?:\|([^%]*))?%/',
			function ( $m ) use ( $values ) {
				if ( ! array_key_exists( $m[1], $values ) ) {
					return $m[0];
				}

				$value = (string) $values[ $m[1] ];

				if ( '' !== $value ) {
					return $value;
				}

				return isset( $m[2] ) ? trim( $m[2] ) : '';
			},
			$message
		);

		return $message;
	}


	/**
	 * Get currencies supported by Leaky Paywall
	 *
	 * @return array
	 */
	function leaky_paywall_supported_currencies()
	{
		$currencies = array(
			'AED' => array(
				'symbol'  => '&#1583;.&#1573;',
				'label'   => __('UAE dirham', 'leaky-paywall'),
				'country' => __('UAE', 'leaky-paywall'),
			),
			'AFN' => array(
				'symbol'  => 'Afs',
				'label'   => __('Afghan afghani', 'leaky-paywall'),
				'country' => __('Afghanistan', 'leaky-paywall'),
			),
			'ALL' => array(
				'symbol'  => 'L',
				'label'   => __('Albanian lek', 'leaky-paywall'),
				'country' => __('Albania', 'leaky-paywall'),
			),
			'AMD' => array(
				'symbol'  => 'AMD',
				'label'   => __('Armenian dram', 'leaky-paywall'),
				'country' => __('Armenia', 'leaky-paywall'),
			),
			'ANG' => array(
				'symbol'  => 'NA&#402;',
				'label'   => __('Netherlands Antillean gulden', 'leaky-paywall'),
				'country' => __('Netherlands', 'leaky-paywall'),
			),
			'AOA' => array(
				'symbol'  => 'Kz',
				'label'   => __('Angolan kwanza', 'leaky-paywall'),
				'country' => __('Angolia', 'leaky-paywall'),
			),
			'ARS' => array(
				'symbol'  => '$',
				'label'   => __('Argentine peso', 'leaky-paywall'),
				'country' => __('Argentina', 'leaky-paywall'),
			),
			'AUD' => array(
				'symbol'  => '$',
				'label'   => __('Australian dollar', 'leaky-paywall'),
				'country' => __('Australia', 'leaky-paywall'),
			),
			'AWG' => array(
				'symbol'  => '&#402;',
				'label'   => __('Aruban florin', 'leaky-paywall'),
				'country' => __('Aruba', 'leaky-paywall'),
			),
			'AZN' => array(
				'symbol'  => 'AZN',
				'label'   => __('Azerbaijani manat', 'leaky-paywall'),
				'country' => __('Azerbaij', 'leaky-paywall'),
			),
			'BAM' => array(
				'symbol'  => 'KM',
				'label'   => __('Bosnia and Herzegovina konvertibilna marka', 'leaky-paywall'),
				'country' => __('Bosnia', 'leaky-paywall'),
			),
			'BBD' => array(
				'symbol'  => 'Bds$',
				'label'   => __('Barbadian dollar', 'leaky-paywall'),
				'country' => __('Barbadian', 'leaky-paywall'),
			),
			'BDT' => array(
				'symbol'  => '&#2547;',
				'label'   => __('Bangladeshi taka', 'leaky-paywall'),
				'country' => __('Bangladesh', 'leaky-paywall'),
			),
			'BGN' => array(
				'symbol'  => 'BGN',
				'label'   => __('Bulgarian lev', 'leaky-paywall'),
				'country' => __('Bulgaria', 'leaky-paywall'),
			),
			'BIF' => array(
				'symbol'  => 'FBu',
				'label'   => __('Burundi franc', 'leaky-paywall'),
				'country' => __('Burundi', 'leaky-paywall'),
			),
			'BMD' => array(
				'symbol'  => 'BD$',
				'label'   => __('Bermudian dollar', 'leaky-paywall'),
				'country' => __('Bermuda', 'leaky-paywall'),
			),
			'BND' => array(
				'symbol'  => 'B$',
				'label'   => __('Brunei dollar', 'leaky-paywall'),
				'country' => __('Brunei', 'leaky-paywall'),
			),
			'BOB' => array(
				'symbol'  => 'Bs.',
				'label'   => __('Bolivian boliviano', 'leaky-paywall'),
				'country' => __('Bolivia', 'leaky-paywall'),
			),
			'BRL' => array(
				'symbol'  => 'R$',
				'label'   => __('Brazilian real', 'leaky-paywall'),
				'country' => __('Brazil', 'leaky-paywall'),
			),
			'BSD' => array(
				'symbol'  => 'B$',
				'label'   => __('Bahamian dollar', 'leaky-paywall'),
				'country' => __('Bahamas', 'leaky-paywall'),
			),
			'BWP' => array(
				'symbol'  => 'P',
				'label'   => __('Botswana pula', 'leaky-paywall'),
				'country' => __('Botswana', 'leaky-paywall'),
			),
			'BZD' => array(
				'symbol'  => 'BZ$',
				'label'   => __('Belize dollar', 'leaky-paywall'),
				'country' => __('Belize', 'leaky-paywall'),
			),
			'CAD' => array(
				'symbol'  => '$',
				'label'   => __('Canadian dollar', 'leaky-paywall'),
				'country' => __('Canada', 'leaky-paywall'),
			),
			'CDF' => array(
				'symbol'  => 'F',
				'label'   => __('Congolese franc', 'leaky-paywall'),
				'country' => __('Congo', 'leaky-paywall'),
			),
			'CHF' => array(
				'symbol'  => 'CHF',
				'label'   => __('Swiss franc', 'leaky-paywall'),
				'country' => __('Switzerland', 'leaky-paywall'),
			),
			'CLP' => array(
				'symbol'  => '$',
				'label'   => __('Chilean peso', 'leaky-paywall'),
				'country' => __('Chili', 'leaky-paywall'),
			),
			'CNY' => array(
				'symbol'  => '&#165;',
				'label'   => __('Chinese Yuan Renminbi', 'leaky-paywall'),
				'country' => __('Chinese Yuan', 'leaky-paywall'),
			),
			'COP' => array(
				'symbol'  => 'Col$',
				'label'   => __('Colombian peso', 'leaky-paywall'),
				'country' => __('Colombia', 'leaky-paywall'),
			),
			'CRC' => array(
				'symbol'  => '&#8353;',
				'label'   => __('Costa Rican colon', 'leaky-paywall'),
				'country' => __('Costa Rica', 'leaky-paywall'),
			),
			'CVE' => array(
				'symbol'  => 'Esc',
				'label'   => __('Cape Verdean escudo', 'leaky-paywall'),
				'country' => __('Cape Verde', 'leaky-paywall'),
			),
			'CZK' => array(
				'symbol'  => 'K&#269;',
				'label'   => __('Czech koruna', 'leaky-paywall'),
				'country' => __('Czech', 'leaky-paywall'),
			),
			'DJF' => array(
				'symbol'  => 'Fdj',
				'label'   => __('Djiboutian franc', 'leaky-paywall'),
				'country' => __('Djibouti', 'leaky-paywall'),
			),
			'DKK' => array(
				'symbol'  => 'kr',
				'label'   => __('Danish krone', 'leaky-paywall'),
				'country' => __('Danish', 'leaky-paywall'),
			),
			'DOP' => array(
				'symbol'  => 'RD$',
				'label'   => __('Dominican peso', 'leaky-paywall'),
				'country' => __('Dominican Republic', 'leaky-paywall'),
			),
			'DZD' => array(
				'symbol'  => '&#1583;.&#1580;',
				'label'   => __('Algerian dinar', 'leaky-paywall'),
				'country' => __('Algeria', 'leaky-paywall'),
			),
			'EEK' => array(
				'symbol'  => 'KR',
				'label'   => __('Estonian kroon', 'leaky-paywall'),
				'country' => __('Estonia', 'leaky-paywall'),
			),
			'EGP' => array(
				'symbol'  => '&#163;',
				'label'   => __('Egyptian pound', 'leaky-paywall'),
				'country' => __('Egypt', 'leaky-paywall'),
			),
			'ETB' => array(
				'symbol'  => 'Br',
				'label'   => __('Ethiopian birr', 'leaky-paywall'),
				'country' => __('Ethiopia', 'leaky-paywall'),
			),
			'EUR' => array(
				'symbol'  => '&#8364;',
				'label'   => __('European Euro', 'leaky-paywall'),
				'country' => __('Euro', 'leaky-paywall'),
			),
			'FJD' => array(
				'symbol'  => 'FJ$',
				'label'   => __('Fijian dollar', 'leaky-paywall'),
				'country' => __('Fiji', 'leaky-paywall'),
			),
			'FKP' => array(
				'symbol'  => '&#163;',
				'label'   => __('Falkland Islands pound', 'leaky-paywall'),
				'country' => __('Falkland Islands', 'leaky-paywall'),
			),
			'GBP' => array(
				'symbol'  => '&#163;',
				'label'   => __('British pound', 'leaky-paywall'),
				'country' => __('Great Britian', 'leaky-paywall'),
			),
			'GEL' => array(
				'symbol'  => 'GEL',
				'label'   => __('Georgian lari', 'leaky-paywall'),
				'country' => __('Georgia', 'leaky-paywall'),
			),
			'GIP' => array(
				'symbol'  => '&#163;',
				'label'   => __('Gibraltar pound', 'leaky-paywall'),
				'country' => __('Gibraltar', 'leaky-paywall'),
			),
			'GMD' => array(
				'symbol'  => 'D',
				'label'   => __('Gambian dalasi', 'leaky-paywall'),
				'country' => __('Gambia', 'leaky-paywall'),
			),
			'GNF' => array(
				'symbol'  => 'FG',
				'label'   => __('Guinean franc', 'leaky-paywall'),
				'country' => __('Guinea', 'leaky-paywall'),
			),
			'GTQ' => array(
				'symbol'  => 'Q',
				'label'   => __('Guatemalan quetzal', 'leaky-paywall'),
				'country' => __('Guatemala', 'leaky-paywall'),
			),
			'GYD' => array(
				'symbol'  => 'GY$',
				'label'   => __('Guyanese dollar', 'leaky-paywall'),
				'country' => __('Guyanese', 'leaky-paywall'),
			),
			'HKD' => array(
				'symbol'  => 'HK$',
				'label'   => __('Hong Kong dollar', 'leaky-paywall'),
				'country' => __('Hong Kong', 'leaky-paywall'),
			),
			'HNL' => array(
				'symbol'  => 'L',
				'label'   => __('Honduran lempira', 'leaky-paywall'),
				'country' => __('Honduras', 'leaky-paywall'),
			),
			'HRK' => array(
				'symbol'  => 'kn',
				'label'   => __('Croatian kuna', 'leaky-paywall'),
				'country' => __('Croatia', 'leaky-paywall'),
			),
			'HTG' => array(
				'symbol'  => 'G',
				'label'   => __('Haitian gourde', 'leaky-paywall'),
				'country' => __('Haiti', 'leaky-paywall'),
			),
			'HUF' => array(
				'symbol'  => 'Ft',
				'label'   => __('Hungarian forint', 'leaky-paywall'),
				'country' => __('Hungary', 'leaky-paywall'),
			),
			'IDR' => array(
				'symbol'  => 'Rp',
				'label'   => __('Indonesian rupiah', 'leaky-paywall'),
				'country' => __('Idonesia', 'leaky-paywall'),
			),
			'ILS' => array(
				'symbol'  => '&#8362;',
				'label'   => __('Israeli new sheqel', 'leaky-paywall'),
				'country' => __('Israel', 'leaky-paywall'),
			),
			'INR' => array(
				'symbol'  => '&#8377;',
				'label'   => __('Indian rupee', 'leaky-paywall'),
				'country' => __('India', 'leaky-paywall'),
			),
			'ISK' => array(
				'symbol'  => 'kr',
				'label'   => __('Icelandic króna', 'leaky-paywall'),
				'country' => __('Iceland', 'leaky-paywall'),
			),
			'JMD' => array(
				'symbol'  => 'J$',
				'label'   => __('Jamaican dollar', 'leaky-paywall'),
				'country' => __('Jamaica', 'leaky-paywall'),
			),
			'JPY' => array(
				'symbol'  => '&#165;',
				'label'   => __('Japanese yen', 'leaky-paywall'),
				'country' => __('Japan', 'leaky-paywall'),
			),
			'KES' => array(
				'symbol'  => 'KSh',
				'label'   => __('Kenyan shilling', 'leaky-paywall'),
				'country' => __('Kenya', 'leaky-paywall'),
			),
			'KGS' => array(
				'symbol'  => '&#1089;&#1086;&#1084;',
				'label'   => __('Kyrgyzstani som', 'leaky-paywall'),
				'country' => __('Kyrgyzstan', 'leaky-paywall'),
			),
			'KHR' => array(
				'symbol'  => '&#6107;',
				'label'   => __('Cambodian riel', 'leaky-paywall'),
				'country' => __('Cambodia', 'leaky-paywall'),
			),
			'KMF' => array(
				'symbol'  => 'KMF',
				'label'   => __('Comorian franc', 'leaky-paywall'),
				'country' => __('Comorian', 'leaky-paywall'),
			),
			'KRW' => array(
				'symbol'  => 'W',
				'label'   => __('South Korean won', 'leaky-paywall'),
				'country' => __('South Korea', 'leaky-paywall'),
			),
			'KYD' => array(
				'symbol'  => 'KY$',
				'label'   => __('Cayman Islands dollar', 'leaky-paywall'),
				'country' => __('Cayman Islands', 'leaky-paywall'),
			),
			'KZT' => array(
				'symbol'  => 'T',
				'label'   => __('Kazakhstani tenge', 'leaky-paywall'),
				'country' => __('Kazakhstan', 'leaky-paywall'),
			),
			'LAK' => array(
				'symbol'  => 'KN',
				'label'   => __('Lao kip', 'leaky-paywall'),
				'country' => __('Loa', 'leaky-paywall'),
			),
			'LBP' => array(
				'symbol'  => '&#163;',
				'label'   => __('Lebanese lira', 'leaky-paywall'),
				'country' => __('Lebanese', 'leaky-paywall'),
			),
			'LKR' => array(
				'symbol'  => 'Rs',
				'label'   => __('Sri Lankan rupee', 'leaky-paywall'),
				'country' => __('Sri Lanka', 'leaky-paywall'),
			),
			'LRD' => array(
				'symbol'  => 'L$',
				'label'   => __('Liberian dollar', 'leaky-paywall'),
				'country' => __('Liberia', 'leaky-paywall'),
			),
			'LSL' => array(
				'symbol'  => 'M',
				'label'   => __('Lesotho loti', 'leaky-paywall'),
				'country' => __('Lesotho', 'leaky-paywall'),
			),
			'LTL' => array(
				'symbol'  => 'Lt',
				'label'   => __('Lithuanian litas', 'leaky-paywall'),
				'country' => __('Lithuania', 'leaky-paywall'),
			),
			'LVL' => array(
				'symbol'  => 'Ls',
				'label'   => __('Latvian lats', 'leaky-paywall'),
				'country' => __('Latvia', 'leaky-paywall'),
			),
			'MAD' => array(
				'symbol'  => 'MAD',
				'label'   => __('Moroccan dirham', 'leaky-paywall'),
				'country' => __('Morocco', 'leaky-paywall'),
			),
			'MDL' => array(
				'symbol'  => 'MDL',
				'label'   => __('Moldovan leu', 'leaky-paywall'),
				'country' => __('Moldova', 'leaky-paywall'),
			),
			'MGA' => array(
				'symbol'  => 'FMG',
				'label'   => __('Malagasy ariary', 'leaky-paywall'),
				'country' => __('Malagasy', 'leaky-paywall'),
			),
			'MKD' => array(
				'symbol'  => 'MKD',
				'label'   => __('Macedonian denar', 'leaky-paywall'),
				'country' => __('Macedonia', 'leaky-paywall'),
			),
			'MNT' => array(
				'symbol'  => '&#8366;',
				'label'   => __('Mongolian tugrik', 'leaky-paywall'),
				'country' => __('Mongolia', 'leaky-paywall'),
			),
			'MOP' => array(
				'symbol'  => 'P',
				'label'   => __('Macanese pataca', 'leaky-paywall'),
				'country' => __('Macanese', 'leaky-paywall'),
			),
			'MRO' => array(
				'symbol'  => 'UM',
				'label'   => __('Mauritanian ouguiya', 'leaky-paywall'),
				'country' => '',
			),
			'MUR' => array(
				'symbol'  => 'Rs',
				'label'   => __('Mauritian rupee', 'leaky-paywall'),
				'country' => '',
			),
			'MVR' => array(
				'symbol'  => 'Rf',
				'label'   => __('Maldivian rufiyaa', 'leaky-paywall'),
				'country' => '',
			),
			'MWK' => array(
				'symbol'  => 'MK',
				'label'   => __('Malawian kwacha', 'leaky-paywall'),
				'country' => '',
			),
			'MXN' => array(
				'symbol'  => '$',
				'label'   => __('Mexican peso', 'leaky-paywall'),
				'country' => '',
			),
			'MYR' => array(
				'symbol'  => 'RM',
				'label'   => __('Malaysian ringgit', 'leaky-paywall'),
				'country' => '',
			),
			'MZN' => array(
				'symbol'  => 'MT',
				'label'   => __('Mozambique Metical', 'leaky-paywall'),
				'country' => '',
			),
			'NAD' => array(
				'symbol'  => 'N$',
				'label'   => __('Namibian dollar', 'leaky-paywall'),
				'country' => '',
			),
			'NGN' => array(
				'symbol'  => '&#8358;',
				'label'   => __('Nigerian naira', 'leaky-paywall'),
				'country' => '',
			),
			'NIO' => array(
				'symbol'  => 'C$',
				'label'   => __('Nicaraguan Córdoba', 'leaky-paywall'),
				'country' => '',
			),
			'NOK' => array(
				'symbol'  => 'kr',
				'label'   => __('Norwegian krone', 'leaky-paywall'),
				'country' => '',
			),
			'NPR' => array(
				'symbol'  => 'NRs',
				'label'   => __('Nepalese rupee', 'leaky-paywall'),
				'country' => '',
			),
			'NZD' => array(
				'symbol'  => 'NZ$',
				'label'   => __('New Zealand dollar', 'leaky-paywall'),
				'country' => '',
			),
			'PAB' => array(
				'symbol'  => 'B./',
				'label'   => __('Panamanian balboa', 'leaky-paywall'),
				'country' => '',
			),
			'PEN' => array(
				'symbol'  => 'S/.',
				'label'   => __('Peruvian nuevo sol', 'leaky-paywall'),
				'country' => '',
			),
			'PGK' => array(
				'symbol'  => 'K',
				'label'   => __('Papua New Guinean kina', 'leaky-paywall'),
				'country' => '',
			),
			'PHP' => array(
				'symbol'  => '&#8369;',
				'label'   => __('Philippine peso', 'leaky-paywall'),
				'country' => '',
			),
			'PKR' => array(
				'symbol'  => 'Rs.',
				'label'   => __('Pakistani rupee', 'leaky-paywall'),
				'country' => '',
			),
			'PLN' => array(
				'symbol'  => 'z&#322;',
				'label'   => __('Polish zloty', 'leaky-paywall'),
				'country' => '',
			),
			'PYG' => array(
				'symbol'  => '&#8370;',
				'label'   => __('Paraguayan guarani', 'leaky-paywall'),
				'country' => '',
			),
			'QAR' => array(
				'symbol'  => 'QR',
				'label'   => __('Qatari riyal', 'leaky-paywall'),
				'country' => '',
			),
			'RON' => array(
				'symbol'  => 'L',
				'label'   => __('Romanian leu', 'leaky-paywall'),
				'country' => '',
			),
			'RSD' => array(
				'symbol'  => 'din.',
				'label'   => __('Serbian dinar', 'leaky-paywall'),
				'country' => '',
			),
			'RUB' => array(
				'symbol'  => 'R',
				'label'   => __('Russian ruble', 'leaky-paywall'),
				'country' => '',
			),
			'RWF' => array(
				'symbol'  => 'R&#8355;',
				'label'   => __('Rwandan Franc', 'leaky-paywall'),
				'country' => '',
			),
			'SAR' => array(
				'symbol' => 'SR',
				'label'  => __('Saudi riyal', 'leaky-paywall'),
			),
			'SBD' => array(
				'symbol'  => 'SI$',
				'label'   => __('Solomon Islands dollar', 'leaky-paywall'),
				'country' => '',
			),
			'SCR' => array(
				'symbol'  => 'SR',
				'label'   => __('Seychellois rupee', 'leaky-paywall'),
				'country' => '',
			),
			'SEK' => array(
				'symbol'  => 'kr',
				'label'   => __('Swedish krona', 'leaky-paywall'),
				'country' => '',
			),
			'SGD' => array(
				'symbol'  => 'S$',
				'label'   => __('Singapore dollar', 'leaky-paywall'),
				'country' => '',
			),
			'SHP' => array(
				'symbol'  => '&#163;',
				'label'   => __('Saint Helena pound', 'leaky-paywall'),
				'country' => '',
			),
			'SLL' => array(
				'symbol'  => 'Le',
				'label'   => __('Sierra Leonean leone', 'leaky-paywall'),
				'country' => '',
			),
			'SOS' => array(
				'symbol'  => 'Sh.',
				'label'   => __('Somali shilling', 'leaky-paywall'),
				'country' => '',
			),
			'SRD' => array(
				'symbol'  => '$',
				'label'   => __('Surinamese dollar', 'leaky-paywall'),
				'country' => '',
			),
			'STD' => array(
				'symbol'  => 'STD',
				'label'   => __('São Tomé and Príncipe Dobra', 'leaky-paywall'),
				'country' => '',
			),
			'SVC' => array(
				'symbol'  => '$',
				'label'   => __('El Salvador Colon', 'leaky-paywall'),
				'country' => '',
			),
			'SZL' => array(
				'symbol'  => 'E',
				'label'   => __('Swazi lilangeni', 'leaky-paywall'),
				'country' => '',
			),
			'THB' => array(
				'symbol'  => '&#3647;',
				'label'   => __('Thai baht', 'leaky-paywall'),
				'country' => '',
			),
			'TJS' => array(
				'symbol'  => 'TJS',
				'label'   => __('Tajikistani somoni', 'leaky-paywall'),
				'country' => '',
			),
			'TOP' => array(
				'symbol'  => 'T$',
				'label'   => __("Tonga Pa'anga", 'leaky-paywall'),
				'country' => '',
			),
			'TRY' => array(
				'symbol'  => 'TRY',
				'label'   => __('Turkish new lira', 'leaky-paywall'),
				'country' => '',
			),
			'TTD' => array(
				'symbol'  => 'TT$',
				'label'   => __('Trinidad and Tobago dollar', 'leaky-paywall'),
				'country' => '',
			),
			'TWD' => array(
				'symbol'  => 'NT$',
				'label'   => __('New Taiwan dollar', 'leaky-paywall'),
				'country' => '',
			),
			'TZS' => array(
				'symbol'  => 'TZS',
				'label'   => __('Tanzanian shilling', 'leaky-paywall'),
				'country' => '',
			),
			'UAH' => array(
				'symbol'  => 'UAH',
				'label'   => __('Ukrainian hryvnia', 'leaky-paywall'),
				'country' => '',
			),
			'UGX' => array(
				'symbol'  => 'USh',
				'label'   => __('Ugandan shilling', 'leaky-paywall'),
				'country' => '',
			),
			'USD' => array(
				'symbol'  => '$',
				'label'   => __('United States dollar', 'leaky-paywall'),
				'country' => __('United States', 'leaky-paywall'),
			),
			'UYU' => array(
				'symbol'  => '$U',
				'label'   => __('Uruguayan peso', 'leaky-paywall'),
				'country' => '',
			),
			'UZS' => array(
				'symbol'  => 'UZS',
				'label'   => __('Uzbekistani som', 'leaky-paywall'),
				'country' => '',
			),
			'VND' => array(
				'symbol'  => '&#8363;',
				'label'   => __('Vietnamese dong', 'leaky-paywall'),
				'country' => '',
			),
			'VUV' => array(
				'symbol'  => 'VT',
				'label'   => __('Vanuatu vatu', 'leaky-paywall'),
				'country' => '',
			),
			'WST' => array(
				'symbol'  => 'WS$',
				'label'   => __('Samoan tala', 'leaky-paywall'),
				'country' => '',
			),
			'XAF' => array(
				'symbol'  => 'CFA',
				'label'   => __('Central African CFA franc', 'leaky-paywall'),
				'country' => '',
			),
			'XCD' => array(
				'symbol'  => 'EC$',
				'label'   => __('East Caribbean dollar', 'leaky-paywall'),
				'country' => '',
			),
			'XOF' => array(
				'symbol'  => 'CFA',
				'label'   => __('West African CFA franc', 'leaky-paywall'),
				'country' => '',
			),
			'XPF' => array(
				'symbol'  => 'F',
				'label'   => __('CFP franc', 'leaky-paywall'),
				'country' => '',
			),
			'YER' => array(
				'symbol'  => 'YER',
				'label'   => __('Yemeni rial', 'leaky-paywall'),
				'country' => '',
			),
			'ZAR' => array(
				'symbol'  => 'R',
				'label'   => __('South African rand', 'leaky-paywall'),
				'country' => '',
			),
			'ZMW' => array(
				'symbol'  => 'ZK',
				'label'   => __('Zambian kwacha', 'leaky-paywall'),
				'country' => '',
			),
		);

		return apply_filters('leaky_paywall_supported_currencies', $currencies);
	}

	if (!function_exists('zeen101_dot_com_leaky_rss_feed_check')) {

		/**
		 * Check leakypaywall.com for new RSS items in the leaky blast feed, to update users of latest Leaky Paywall news
		 *
		 * @since 1.1.1
		 */
		function zeen101_dot_com_leaky_rss_feed_check()
		{

			include_once ABSPATH . WPINC . '/feed.php';

			$output  = '';
			$feedurl = 'https://leakypaywall.com/feed/?post_type=blast&target=leaky-paywall';

			$rss = fetch_feed($feedurl);

			if ($rss && !is_wp_error($rss)) {

				$rss_items = $rss->get_items(0, 1);

				foreach ($rss_items as $item) {

					$last_rss_item = get_option('last_zeen101_dot_com_leaky_rss_item');

					$latest_rss_item = $item->get_content();

					if ($last_rss_item !== $latest_rss_item) {

						$current_user = wp_get_current_user();

						update_option('last_zeen101_dot_com_leaky_rss_item', $latest_rss_item);

						update_user_meta($current_user->ID, 'leaky_paywall_rss_item_notice_link', 0);
					}
				}
			}
		}
		add_action('zeen101_dot_com_leaky_rss_feed_check', 'zeen101_dot_com_leaky_rss_feed_check');

		if (!wp_next_scheduled('zeen101_dot_com_leaky_rss_feed_check')) {
			wp_schedule_event(time(), 'daily', 'zeen101_dot_com_leaky_rss_feed_check');
		}
	}


	if (!function_exists('object_to_array')) {
		/**
		 * Helper function to convert object to array
		 *
		 * @since 3.7.0
		 * @param object $object An object.
		 * @return array
		 */
		function object_to_array($object)
		{

			if (!is_object($object) && !is_array($object)) {
				return $object;
			}

			return array_map('objectToArray', (array) $object);
		}
	}

	/**
	 * Allow csv files to be uploaded via the media uploader
	 *
	 * @param array $existing_mimes Existing mimes.
	 * @since  3.7.1
	 */
	function leaky_paywall_upload_mimes($existing_mimes = array())
	{
		$existing_mimes['csv'] = 'text/csv';
		return $existing_mimes;
	}
	add_filter('upload_mimes', 'leaky_paywall_upload_mimes');


	/**
	 * Convert csv file to array
	 *
	 * @param  string $filename  csv file name.
	 * @param  string $delimiter separator for data fields.
	 * @return array            array of data from csv
	 */
	function leaky_paywall_csv_to_array($filename = '', $delimiter = ',')
	{

		if (!file_exists($filename) || !is_readable($filename)) {
			return;
		}

		$header = null;
		$data   = array();
		$handle = fopen($filename, 'r'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- fgetcsv() needs a stream handle on the uploaded import file.

		if (false !== $handle) {
			$row = fgetcsv($handle, 1000, $delimiter);

			while (false !== $row) {

				if (!$header) {
					$header = $row;
				} else {
					$data[] = array_combine($header, $row);
				}
			}
			fclose($handle); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen above.
		}
		return $data;
	}

	/**
	 * Get the old form input value
	 *
	 * @param string $input name of input.
	 * @param bool   $echo Whether to echo value.
	 * @return string
	 */
	function leaky_paywall_old_form_value($input, $echo = true)
	{

		$value = '';

		// Refills a form after a failed submission; the value is only echoed
		// back, escaped, into the same form. The submission's nonce is checked
		// where it is processed.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if (isset($_POST[$input]) && sanitize_text_field(wp_unslash($_POST[$input]))) {
			$value = sanitize_text_field(wp_unslash($_POST[$input]));
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ($echo) {
			echo esc_attr($value);
		} else {
			return $value;
		}
	}

	/**
	 * Get the current site's selected currency symbol
	 *
	 * @since 4.5.2
	 * @return string
	 */
	function leaky_paywall_get_current_currency_symbol()
	{

		$currency   = leaky_paywall_get_currency();
		$currencies = leaky_paywall_supported_currencies();

		return $currencies[$currency]['symbol'];
	}

	/**
	 * Check if the current registration has an amount equal to zero (and thus free)
	 *
	 * @since 4.7.1
	 * @param array $meta Registration data.
	 * @return bool
	 */
	function leaky_paywall_is_free_registration($meta)
	{

		if ($meta['price'] > 0) {
			$is_free = false;
		} else {
			$is_free = true;
		}

		return apply_filters('leaky_paywall_is_free_registration', $is_free, $meta);
	}

	/**
	 * Determine if the current subscriber can view the content
	 *
	 * @since 4.7.1
	 * @return bool
	 */
	function leaky_paywall_subscriber_can_view()
	{

		$restricted = new Leaky_Paywall_Restrictions();
		return $restricted->subscriber_can_view();
	}

	/**
	 * Log Leaky Paywall events and data to a file
	 *
	 * @param array|object $data the data to store.
	 * @param string       $event name of event.
	 *
	 * @since 4.7.1
	 * @return void
	 */
	function leaky_paywall_log($data, $event)
	{

		leaky_paywall_debug_log($event . ' | ' . wp_json_encode(leaky_paywall_scrub_log_data($data)));
	}

	/**
	 * Log a Leaky Paywall error to a file
	 *
	 * Errors are written whether or not debug mode is on, so a publisher who has
	 * never enabled logging still has something to send us when checkout or a
	 * webhook fails. Use leaky_paywall_log() for anything on a success path.
	 *
	 * @param array|object $data the data to store.
	 * @param string       $event name of event.
	 *
	 * @since 5.1.8
	 * @return void
	 */
	function leaky_paywall_log_error($data, $event)
	{

		leaky_paywall_debug_log('ERROR | ' . $event . ' | ' . wp_json_encode(leaky_paywall_scrub_log_data($data)), true);
	}

	/**
	 * Remove credentials from data on its way to the log
	 *
	 * Registration payloads carry the subscriber's chosen password, and the
	 * arrays and serialized form strings logged around checkout failures carry
	 * it with them. Nothing in a log needs it.
	 *
	 * @param mixed $data the data about to be logged.
	 *
	 * @since 5.1.8
	 * @return mixed
	 */
	function leaky_paywall_scrub_log_data($data)
	{

		$keys = apply_filters(
			'leaky_paywall_log_scrubbed_keys',
			array('password', 'confirm_password', 'password_hash', 'user_pass', 'pass', 'pwd')
		);

		if (is_object($data)) {
			$data = clone $data;

			foreach ($keys as $key) {
				if (isset($data->$key)) {
					$data->$key = '[redacted]';
				}
			}

			return $data;
		}

		if (is_array($data)) {
			foreach ($keys as $key) {
				if (isset($data[$key])) {
					$data[$key] = '[redacted]';
				}
			}

			return $data;
		}

		// Serialized form strings, e.g. the checkout form posted as formData.
		if (is_string($data) && false !== strpos($data, '=')) {
			foreach ($keys as $key) {
				$data = preg_replace('/(^|&)' . preg_quote($key, '/') . '=[^&]*/', '$1' . $key . '=[redacted]', $data);
			}
		}

		return $data;
	}

	/**
	 * Show Leaky Paywall profile fields on user
	 *
	 * @param object $user The user object.
	 */
	function leaky_paywall_show_extra_profile_fields($user)
	{

		$mode     = leaky_paywall_get_current_mode();
		$site     = leaky_paywall_get_current_site();

		$level_id = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_level_id' . $site, true);

		if (!is_numeric($level_id)) {
			return;
		}

		$level = get_leaky_paywall_subscription_level($level_id);

		// A stored level_id can outlive the level itself: a deleted level, or an
		// id that arrived with an import. get_leaky_paywall_subscription_level()
		// returns false in that case. Keep rendering the rest of the record,
		// because the admin needs to see it in order to correct the level.
		if (is_array($level) && isset($level['label'])) {
			$description = $level['label'];
		} else {
			$description = sprintf(
				/* translators: %s: the subscription level id stored on the subscriber */
				__('Level %s no longer exists', 'leaky-paywall'),
				$level_id
			);
		}

		$gateway          = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true);
		$status           = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site, true);
		$expires          = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, true);
		$plan             = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_plan' . $site, true);
		$subscriber_id    = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true);
		$subscriber_notes = get_user_meta($user->ID, '_leaky_paywall_subscriber_notes', true);
		$renewal_emailed = get_user_meta($user->ID, '_issuem_leaky_paywall_' . $mode . '_renewal_emailed' . $site, true);

		leaky_paywall_sync_stripe_subscription($user);

	?>

		<h3>Leaky Paywall</h3>

		<table class="form-table">

			<tr>
				<th><label for="level_id">Level ID</label></th>

				<td>
					<?php echo esc_html($level_id); ?>

				</td>
			</tr>

			<tr>
				<th><label for="level_description">Level Description</label></th>

				<td>
					<?php echo esc_html($description); ?>

				</td>
			</tr>

			<tr>
				<th><label for="payment_gateway">Payment Gateway</label></th>

				<td>
					<?php echo esc_html($gateway); ?>

				</td>
			</tr>

			<tr>
				<th><label for="payment_status">Payment Status</label></th>

				<td>
					<?php echo esc_html($status); ?>

				</td>
			</tr>

			<tr>
				<th><label for="expires">Expires</label></th>

				<td>
					<?php echo esc_html($expires); ?>

				</td>
			</tr>

			<?php
			if ($plan) {
			?>
				<tr>
					<th><label for="plan">Plan</label></th>

					<td>
						<?php echo esc_html($plan); ?>

					</td>
				</tr>
			<?php
			}
			?>


			<?php
			if ($subscriber_id) {
			?>
				<tr>
					<th><label for="subscriber_id">Subscriber ID</label></th>

					<td>
						<?php echo esc_html($subscriber_id); ?>

					</td>
				</tr>
			<?php
			}
			?>

			<?php
			if ($subscriber_notes) {
			?>
				<tr>
					<th><label for="subscriber_notes">Subscriber Notes</label></th>

					<td>
						<?php echo esc_html($subscriber_notes); ?>

					</td>
				</tr>
			<?php
			}
			?>

			<?php
			if ($renewal_emailed) {
			?>
				<tr>
					<th><label for="subscriber_notes">Renewal Reminder Email Sent</label></th>

					<td>
						<?php echo esc_html($renewal_emailed); ?>

					</td>
				</tr>
			<?php
			} ?>

			<?php do_action('leaky_paywall_after_wp_user_profile_fields', $user); ?>

		</table>
	<?php
	}
	add_action('show_user_profile', 'leaky_paywall_show_extra_profile_fields');
	add_action('edit_user_profile', 'leaky_paywall_show_extra_profile_fields');

	/**
	 * Add settings link to plugin table for Leaky Paywall
	 *
	 * @since 4.10.4
	 * @param array $links default plugin links.
	 * @return array $links
	 */
	function leaky_paywall_plugin_add_settings_link($links)
	{
		$action_link = '';

		if ( ! leaky_paywall_is_pro() ) {
			$action_link .= '<span class="lp-pro-upgrade"><a target="_blank" href="https://leakypaywall.com/upgrade-to-leaky-paywall-pro/?utm_source=WordPress&utm_medium=all-plugins&utm_content=upgrade-to-pro&utm_campaign=lp">' . __('Upgrade to Pro', 'leaky-paywall') . '</a></span>  | ';
		}

		$action_link .= '<a href="admin.php?page=leaky-paywall-settings">' . __('Settings', 'leaky-paywall') . '</a>';
		$action_link .= '  |  <a href="admin.php?page=leaky-paywall-license">' . __('License', 'leaky-paywall') . '</a>';
		array_unshift($links, $action_link);
		return $links;
	}
	add_filter('plugin_action_links_' . LEAKY_PAYWALL_BASENAME, 'leaky_paywall_plugin_add_settings_link');

	/**
	 * Plugin row meta links for add ons
	 *
	 * @since 4.10.4
	 * @param array  $input already defined meta links.
	 * @param string $file plugin file path and name being processed.
	 * @return array $input
	 */
	function leaky_paywall_plugin_row_meta($input, $file)
	{

		if ('leaky-paywall/leaky-paywall.php' !== $file) {
			return $input;
		}

		$lp_link = esc_url(
			add_query_arg(
				array(
					'utm_source'   => 'plugins-page',
					'utm_medium'   => 'plugin-row',
					'utm_campaign' => 'admin',
				),
				'https://leakypaywall.com/downloads/category/leaky-paywall-addons/'
			)
		);

		$links = array(
			'<a href="' . $lp_link . '">' . esc_html__('Extensions', 'leaky-paywall') . '</a>',
		);

		$input = array_merge($input, $links);

		return $input;
	}
	add_filter('plugin_row_meta', 'leaky_paywall_plugin_row_meta', 10, 2);

	/**
	 * Maybe delete user
	 */
	function leaky_paywall_maybe_delete_user()
	{

		if (!isset($_POST['leaky-paywall-delete-account-nonce'])) {
			return;
		}

		if (!wp_verify_nonce(sanitize_key(wp_unslash($_POST['leaky-paywall-delete-account-nonce'])), 'leaky-paywall-delete-account')) {
			return;
		}

		$settings = get_leaky_paywall_settings();

		require_once ABSPATH . 'wp-admin/includes/user.php';

		$user = wp_get_current_user();

		if (in_array('subscriber', $user->roles, true)) {

			$stripe_cancel_note = '';
			$cancelled_subs     = array();
			$checked_stripe     = false;
			$mode               = leaky_paywall_get_current_mode();
			$site               = leaky_paywall_get_current_site();
			$subscriber_id      = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true );

			if ( $subscriber_id && strpos( $subscriber_id, 'cus_' ) === 0 ) {
				$checked_stripe = true;
				$stripe         = leaky_paywall_initialize_stripe_api();
				try {
					$subs = $stripe->subscriptions->all(
						array(
							'customer' => $subscriber_id,
							'status'   => 'all',
						),
						leaky_paywall_get_stripe_connect_params()
					);
					$cancelable = array( 'active', 'trialing', 'past_due', 'incomplete' );
					foreach ( $subs->data as $sub ) {
						if ( ! in_array( $sub->status, $cancelable, true ) ) {
							continue;
						}
						$stripe->subscriptions->cancel( $sub->id, array(), leaky_paywall_get_stripe_connect_params() );
						$cancelled_subs[] = $sub->id;
						leaky_paywall_log( $user->user_email, 'Stripe subscription ' . $sub->id . ' cancelled on account deletion' );
					}
				} catch ( \Stripe\Exception\ApiErrorException $e ) {
					$stripe_cancel_note .= '<p><strong>Note:</strong> An error occurred while cancelling the Stripe subscription: ' . esc_html( $e->getMessage() ) . '</p>';
					leaky_paywall_log_error( $user->user_email . ' (user ' . $user->ID . ')', 'Stripe cancellation error on account deletion: ' . $e->getMessage() );
				}
			}

			wp_delete_user($user->ID);

			do_action('leaky_paywall_after_user_deleted', $user);

			$admin_message = '';
			$headers       = array();

			$admin_emails = array();
			$admin_emails = get_option('admin_email');

			$site_name  = stripslashes_deep(html_entity_decode(get_bloginfo('name'), ENT_COMPAT, 'UTF-8'));
			$from_name  = isset($settings['from_name']) ? $settings['from_name'] : $site_name;
			$from_email = isset($settings['from_email']) ? $settings['from_email'] : get_option('admin_email');

			$headers[] = 'From: ' . stripslashes_deep(html_entity_decode($from_name, ENT_COMPAT, 'UTF-8')) . " <$from_email>";
			$headers[] = 'Reply-To: ' . $from_email;
			$headers[] = 'Content-Type: text/html; charset=UTF-8';

			if ( $cancelled_subs ) {
				$stripe_cancel_note = '<p>' . esc_html(
					sprintf(
						/* translators: %s: comma-separated list of Stripe subscription IDs */
						_n(
							'Stripe subscription %s was cancelled.',
							'Stripe subscriptions %s were cancelled.',
							count( $cancelled_subs ),
							'leaky-paywall'
						),
						implode( ', ', $cancelled_subs )
					)
				) . '</p>' . $stripe_cancel_note;
			} elseif ( $checked_stripe && ! $stripe_cancel_note ) {
				$stripe_cancel_note = '<p>' . esc_html__( 'They had no active Stripe subscription to cancel.', 'leaky-paywall' ) . '</p>';
			}

			$admin_message = '<p>The user ' . $user->user_email . ' has deleted their account.</p>' . $stripe_cancel_note;

			/* Translators: %s - site name */
			wp_mail($admin_emails, sprintf(esc_attr__('User Account Deleted on %s', 'leaky-paywall'), $site_name), $admin_message, $headers);

			wp_die(wp_kses_post('<p>Your account has been deleted. Your access and information has been removed.</p><p><a href="' . home_url() . '">Continue</a></p>'), 'Account Deleted');
		}

		wp_die(wp_kses_post('<p>Your user role cannot be deleted from the My Account page. Please contact a site administrator.</p><p><a href="' . home_url() . '">Continue</a></p>'), 'Account Deleted');
	}
	add_action('init', 'leaky_paywall_maybe_delete_user');


	/**
	 * Label for the button that moves from account setup to payment on the
	 * two-step registration form.
	 *
	 * @param array|null $level Leaky Paywall level being registered for, or null
	 *                          when the label is needed without a level (the
	 *                          Stripe script's fallback).
	 * @return string
	 */
	function leaky_paywall_get_registration_next_text($level = null)
	{
		/**
		 * Filter the label of the registration form's Next button.
		 *
		 * @param string     $text  Button label. Default "Continue to Payment".
		 * @param array|null $level Level being registered for, or null.
		 */
		return (string) apply_filters('leaky_paywall_registration_next_text', __('Continue to Payment', 'leaky-paywall'), $level);
	}

	/**
	 * Get level display price
	 *
	 * @param array $level Leaky Paywall level.
	 */
	function leaky_paywall_get_level_display_price($level)
	{

		$price = $level['price'];
		$display_price = leaky_paywall_format_display_price($price);

		return apply_filters('leaky_paywall_display_price', $display_price, $level);
	}

	function leaky_paywall_format_display_price($price)
	{

		$settings = get_leaky_paywall_settings();

		$currency_position  = $settings['leaky_paywall_currency_position'];
		$thousand_separator = $settings['leaky_paywall_thousand_separator'];
		$decimal_separator  = $settings['leaky_paywall_decimal_separator'];
		$decimal_number     = empty($settings['leaky_paywall_decimal_number']) ? 0 : absint($settings['leaky_paywall_decimal_number']);
		$currency_symbol    = leaky_paywall_get_current_currency_symbol();

		$broken_price = explode('.', $price);

		$before_decimal = $broken_price[0];
		$after_decimal  = substr(isset($broken_price[1]) ? $broken_price[1] : '', 0, $decimal_number);

		// Pad a partial fraction to the configured places ("49.5" -> "49.50").
		// Whole prices stay whole ("20" -> "20").
		if ('' !== $after_decimal) {
			$after_decimal = str_pad($after_decimal, $decimal_number, '0');
		}

		if ($price > 0) {

			$decimal          = $after_decimal ? $decimal_separator : '';

			if ($before_decimal) {
				$formatted_number = number_format($before_decimal, 0, '', $thousand_separator) . $decimal . $after_decimal;
			} else {
				$formatted_number = '0' . $decimal . $after_decimal; // less than $1
			}

			switch ($currency_position) {
				case 'left':
					$display_price = $currency_symbol . $formatted_number;
					break;
				case 'right':
					$display_price = $formatted_number . $currency_symbol;
					break;
				case 'left_space':
					$display_price = $currency_symbol . ' ' . $formatted_number;
					break;
				case 'right_space':
					$display_price = $formatted_number . ' ' . $currency_symbol;
					break;
				default:
					$display_price = $currency_symbol . $formatted_number;
					break;
			}
		} else {
			$display_price = __('Free', 'leaky-paywall');
		}

		return $display_price;
	}


	/**
	 * Replace language-specific characters by ASCII-equivalents.
	 *
	 * @param string $s Initial string.
	 * @return string
	 */
	function leaky_paywall_normalize_chars($s)
	{
		$replace = array(
			'ъ' => '-',
			'Ь' => '-',
			'Ъ' => '-',
			'ь' => '-',
			'Ă' => 'A',
			'Ą' => 'A',
			'À' => 'A',
			'Ã' => 'A',
			'Á' => 'A',
			'Æ' => 'A',
			'Â' => 'A',
			'Å' => 'A',
			'Ä' => 'Ae',
			'Þ' => 'B',
			'Ć' => 'C',
			'ץ' => 'C',
			'Ç' => 'C',
			'È' => 'E',
			'Ę' => 'E',
			'É' => 'E',
			'Ë' => 'E',
			'Ê' => 'E',
			'Ğ' => 'G',
			'İ' => 'I',
			'Ï' => 'I',
			'Î' => 'I',
			'Í' => 'I',
			'Ì' => 'I',
			'Ł' => 'L',
			'Ñ' => 'N',
			'Ń' => 'N',
			'Ø' => 'O',
			'Ó' => 'O',
			'Ò' => 'O',
			'Ô' => 'O',
			'Õ' => 'O',
			'Ö' => 'Oe',
			'Ş' => 'S',
			'Ś' => 'S',
			'Ș' => 'S',
			'Š' => 'S',
			'Ț' => 'T',
			'Ù' => 'U',
			'Û' => 'U',
			'Ú' => 'U',
			'Ü' => 'Ue',
			'Ý' => 'Y',
			'Ź' => 'Z',
			'Ž' => 'Z',
			'Ż' => 'Z',
			'â' => 'a',
			'ǎ' => 'a',
			'ą' => 'a',
			'á' => 'a',
			'ă' => 'a',
			'ã' => 'a',
			'Ǎ' => 'a',
			'а' => 'a',
			'А' => 'a',
			'å' => 'a',
			'à' => 'a',
			'א' => 'a',
			'Ǻ' => 'a',
			'Ā' => 'a',
			'ǻ' => 'a',
			'ā' => 'a',
			'ä' => 'ae',
			'æ' => 'ae',
			'Ǽ' => 'ae',
			'ǽ' => 'ae',
			'б' => 'b',
			'ב' => 'b',
			'Б' => 'b',
			'þ' => 'b',
			'ĉ' => 'c',
			'Ĉ' => 'c',
			'Ċ' => 'c',
			'ć' => 'c',
			'ç' => 'c',
			'ц' => 'c',
			'צ' => 'c',
			'ċ' => 'c',
			'Ц' => 'c',
			'Č' => 'c',
			'č' => 'c',
			'Ч' => 'ch',
			'ч' => 'ch',
			'ד' => 'd',
			'ď' => 'd',
			'Đ' => 'd',
			'Ď' => 'd',
			'đ' => 'd',
			'д' => 'd',
			'Д' => 'D',
			'ð' => 'd',
			'є' => 'e',
			'ע' => 'e',
			'е' => 'e',
			'Е' => 'e',
			'Ə' => 'e',
			'ę' => 'e',
			'ĕ' => 'e',
			'ē' => 'e',
			'Ē' => 'e',
			'Ė' => 'e',
			'ė' => 'e',
			'ě' => 'e',
			'Ě' => 'e',
			'Є' => 'e',
			'Ĕ' => 'e',
			'ê' => 'e',
			'ə' => 'e',
			'è' => 'e',
			'ë' => 'e',
			'é' => 'e',
			'ф' => 'f',
			'ƒ' => 'f',
			'Ф' => 'f',
			'ġ' => 'g',
			'Ģ' => 'g',
			'Ġ' => 'g',
			'Ĝ' => 'g',
			'Г' => 'g',
			'г' => 'g',
			'ĝ' => 'g',
			'ğ' => 'g',
			'ג' => 'g',
			'Ґ' => 'g',
			'ґ' => 'g',
			'ģ' => 'g',
			'ח' => 'h',
			'ħ' => 'h',
			'Х' => 'h',
			'Ħ' => 'h',
			'Ĥ' => 'h',
			'ĥ' => 'h',
			'х' => 'h',
			'ה' => 'h',
			'î' => 'i',
			'ï' => 'i',
			'í' => 'i',
			'ì' => 'i',
			'į' => 'i',
			'ĭ' => 'i',
			'ı' => 'i',
			'Ĭ' => 'i',
			'И' => 'i',
			'ĩ' => 'i',
			'ǐ' => 'i',
			'Ĩ' => 'i',
			'Ǐ' => 'i',
			'и' => 'i',
			'Į' => 'i',
			'י' => 'i',
			'Ї' => 'i',
			'Ī' => 'i',
			'І' => 'i',
			'ї' => 'i',
			'і' => 'i',
			'ī' => 'i',
			'ĳ' => 'ij',
			'Ĳ' => 'ij',
			'й' => 'j',
			'Й' => 'j',
			'Ĵ' => 'j',
			'ĵ' => 'j',
			'я' => 'ja',
			'Я' => 'ja',
			'Э' => 'je',
			'э' => 'je',
			'ё' => 'jo',
			'Ё' => 'jo',
			'ю' => 'ju',
			'Ю' => 'ju',
			'ĸ' => 'k',
			'כ' => 'k',
			'Ķ' => 'k',
			'К' => 'k',
			'к' => 'k',
			'ķ' => 'k',
			'ך' => 'k',
			'Ŀ' => 'l',
			'ŀ' => 'l',
			'Л' => 'l',
			'ł' => 'l',
			'ļ' => 'l',
			'ĺ' => 'l',
			'Ĺ' => 'l',
			'Ļ' => 'l',
			'л' => 'l',
			'Ľ' => 'l',
			'ľ' => 'l',
			'ל' => 'l',
			'מ' => 'm',
			'М' => 'm',
			'ם' => 'm',
			'м' => 'm',
			'ñ' => 'n',
			'н' => 'n',
			'Ņ' => 'n',
			'ן' => 'n',
			'ŋ' => 'n',
			'נ' => 'n',
			'Н' => 'n',
			'ń' => 'n',
			'Ŋ' => 'n',
			'ņ' => 'n',
			'ŉ' => 'n',
			'Ň' => 'n',
			'ň' => 'n',
			'о' => 'o',
			'О' => 'o',
			'ő' => 'o',
			'õ' => 'o',
			'ô' => 'o',
			'Ő' => 'o',
			'ŏ' => 'o',
			'Ŏ' => 'o',
			'Ō' => 'o',
			'ō' => 'o',
			'ø' => 'o',
			'ǿ' => 'o',
			'ǒ' => 'o',
			'ò' => 'o',
			'Ǿ' => 'o',
			'Ǒ' => 'o',
			'ơ' => 'o',
			'ó' => 'o',
			'Ơ' => 'o',
			'œ' => 'oe',
			'Œ' => 'oe',
			'ö' => 'oe',
			'פ' => 'p',
			'ף' => 'p',
			'п' => 'p',
			'П' => 'p',
			'ק' => 'q',
			'ŕ' => 'r',
			'ř' => 'r',
			'Ř' => 'r',
			'ŗ' => 'r',
			'Ŗ' => 'r',
			'ר' => 'r',
			'Ŕ' => 'r',
			'Р' => 'r',
			'р' => 'r',
			'ș' => 's',
			'с' => 's',
			'Ŝ' => 's',
			'š' => 's',
			'ś' => 's',
			'ס' => 's',
			'ş' => 's',
			'С' => 's',
			'ŝ' => 's',
			'Щ' => 'sch',
			'щ' => 'sch',
			'ш' => 'sh',
			'Ш' => 'sh',
			'ß' => 'ss',
			'т' => 't',
			'ט' => 't',
			'ŧ' => 't',
			'ת' => 't',
			'ť' => 't',
			'ţ' => 't',
			'Ţ' => 't',
			'Т' => 't',
			'ț' => 't',
			'Ŧ' => 't',
			'Ť' => 't',
			'™' => 'tm',
			'ū' => 'u',
			'у' => 'u',
			'Ũ' => 'u',
			'ũ' => 'u',
			'Ư' => 'u',
			'ư' => 'u',
			'Ū' => 'u',
			'Ǔ' => 'u',
			'ų' => 'u',
			'Ų' => 'u',
			'ŭ' => 'u',
			'Ŭ' => 'u',
			'Ů' => 'u',
			'ů' => 'u',
			'ű' => 'u',
			'Ű' => 'u',
			'Ǖ' => 'u',
			'ǔ' => 'u',
			'Ǜ' => 'u',
			'ù' => 'u',
			'ú' => 'u',
			'û' => 'u',
			'У' => 'u',
			'ǚ' => 'u',
			'ǜ' => 'u',
			'Ǚ' => 'u',
			'Ǘ' => 'u',
			'ǖ' => 'u',
			'ǘ' => 'u',
			'ü' => 'ue',
			'в' => 'v',
			'ו' => 'v',
			'В' => 'v',
			'ש' => 'w',
			'ŵ' => 'w',
			'Ŵ' => 'w',
			'ы' => 'y',
			'ŷ' => 'y',
			'ý' => 'y',
			'ÿ' => 'y',
			'Ÿ' => 'y',
			'Ŷ' => 'y',
			'Ы' => 'y',
			'ž' => 'z',
			'З' => 'z',
			'з' => 'z',
			'ź' => 'z',
			'ז' => 'z',
			'ż' => 'z',
			'ſ' => 'z',
			'Ж' => 'zh',
			'ж' => 'zh',
		);
		return strtr($s, $replace);
	}

	/**
	 * Add leaky paywall links to admin toolbar
	 *
	 * @param object $admin_bar The admin bar object.
	 */
	function leaky_paywall_add_toolbar_items($admin_bar)
	{

		if (!current_user_can('edit_user')) {
			return;
		}

		$admin_bar->add_menu(
			array(
				'id'    => 'leaky-paywall-toolbar',
				'title' => 'Leaky Paywall',
				'href'  => admin_url() . 'admin.php?page=issuem-leaky-paywall',
				'meta'  => array(
					'title' => __('Leaky Paywall', 'leaky-paywall'),
				),
			)
		);
		$admin_bar->add_menu(
			array(
				'id'     => 'leaky-paywall-toolbar-settings',
				'parent' => 'leaky-paywall-toolbar',
				'title'  => 'Settings',
				'href'   => admin_url() . 'admin.php?page=leaky-paywall-settings',
				'meta'   => array(
					'title'  => __('Settings', 'leaky-paywall'),
					'target' => '',
					'class'  => 'my_menu_item_class',
				),
			)
		);
		$admin_bar->add_menu(
			array(
				'id'     => 'leaky-paywall-toolbar-subscribers',
				'parent' => 'leaky-paywall-toolbar',
				'title'  => 'Subscribers',
				'href'   => admin_url() . 'admin.php?page=leaky-paywall-subscribers',
				'meta'   => array(
					'title'  => __('Subscribers', 'leaky-paywall'),
					'target' => '',
					'class'  => 'my_menu_item_class',
				),
			)
		);

		$admin_bar->add_menu(
			array(
				'id'     => 'leaky-paywall-toolbar-transactions',
				'parent' => 'leaky-paywall-toolbar',
				'title'  => 'Transactions',
				'href'   => admin_url() . 'edit.php?post_type=lp_transaction',
				'meta'   => array(
					'title'  => __('Transactions', 'leaky-paywall'),
					'target' => '',
					'class'  => 'my_menu_item_class',
				),
			)
		);

		$admin_bar->add_menu(
			array(
				'id'     => 'leaky-paywall-toolbar-tools',
				'parent' => 'leaky-paywall-toolbar',
				'title'  => 'Tools',
				'href'   => admin_url( 'admin.php?page=leaky-paywall-tools' ),
				'meta'   => array(
					'title'  => __('Tools', 'leaky-paywall'),
					'target' => '',
					'class'  => 'my_menu_item_class',
				),
			)
		);

		$admin_bar->add_menu(
			array(
				'id'     => 'leaky-paywall-toolbar-extensions',
				'parent' => 'leaky-paywall-toolbar',
				'title'  => 'Extensions',
				'href'   => admin_url( 'admin.php?page=leaky-paywall-extensions' ),
				'meta'   => array(
					'title'  => __('Extensions', 'leaky-paywall'),
					'target' => '',
					'class'  => 'my_menu_item_class',
				),
			)
		);

		}
	add_action('admin_bar_menu', 'leaky_paywall_add_toolbar_items', 100);

	/**
	 * Display Leaky Paywall rate us notice
	 */
	function leaky_paywall_display_rate_us_notice()
	{

		$notice_id = 'lp_rate_us_feedback';

		if (!current_user_can('manage_options')) {
			return;
		}

		$current_user_has_viewed = get_user_meta(get_current_user_id(), $notice_id, true);

		if ('dashboard' !== get_current_screen()->id || $current_user_has_viewed) {
			return;
		}

		$site = leaky_paywall_get_current_site();

		$args = array(
			'number'     => 11,
			'meta_query' => array(
				array(
					'key'     => '_issuem_leaky_paywall_live_level_id' . $site,
					'compare' => 'EXISTS',
				),
			),
		);

		$wp_user_search         = new WP_User_Query($args);
		$total_live_subscribers = count($wp_user_search->get_results());

		if (100 >= $total_live_subscribers) {
			return;
		}

		$dismiss_url = add_query_arg(
			array(
				'action'    => 'leaky_paywall_set_admin_notice_viewed',
				'nonce' 	=> wp_create_nonce('leaky-paywall-admin-notice-nonce'),
				'notice_id' => esc_attr($notice_id),
			),
			admin_url()
		);

	?>
		<div class="notice updated is-dismissible leaky-paywall-message leaky-paywall-message-dismissed" data-notice_id="<?php echo esc_attr($notice_id); ?>">
			<div class="leaky-paywall-message-inner">

				<div class="leaky-paywall-message-content">
					<p><strong><?php echo esc_html__('Congrats!', 'leaky-paywall'); ?></strong> 🥳<?php esc_html_e('You have more than 100 subscribers with Leaky Paywall. Please help us by leaving a review on WordPress.org. We read every review and use your feedback to make Leaky Paywall better for everyone!', 'leaky-paywall'); ?></p>
					<p class="leaky-paywall-message-actions">
						<a href="https://wordpress.org/support/plugin/leaky-paywall/reviews/#new-post" target="_blank" class="button button-primary"><?php esc_html_e('Leave a Review', 'leaky-paywall'); ?></a>
						<a href="<?php echo esc_url_raw($dismiss_url); ?>" class="button leaky-paywall-button-notice-dismiss"><?php esc_html_e('Hide', 'leaky-paywall'); ?></a>
					</p>
				</div>
				<div class="leaky-paywall-message-logo">
					<img src="<?php echo esc_url(LEAKY_PAYWALL_URL); ?>/images/zeen101-logo.png" alt="ZEEN101" width="100">
				</div>
			</div>
		</div>

		<style>
			.leaky-paywall-message-inner {
				overflow: hidden;
				width: 100%;
			}

			.leaky-paywall-message-inner .leaky-paywall-message-content {
				width: 60%;
				float: left;
			}

			.leaky-paywall-message-inner .leaky-paywall-message-logo {
				width: 20%;
				float: right;
				text-align: right;
				padding-top: 7px;
				padding-bottom: 7px;
			}
		</style>
	<?php
	}
	add_action('admin_notices', 'leaky_paywall_display_rate_us_notice', 20);

	/**
	 * Update admin notice viewed
	 */
	function leaky_paywall_update_admin_notice_viewed()
	{

		if (!isset($_GET['nonce'])) {
			return;
		}

		if (!wp_verify_nonce(sanitize_key($_GET['nonce']), 'leaky-paywall-admin-notice-nonce')) {
			return;
		}

		if (!isset($_GET['action'])) {
			return;
		}

		if ('leaky_paywall_set_admin_notice_viewed' !== $_GET['action']) {
			return;
		}

		if (!isset($_GET['notice_id'])) {
			return;
		}

		update_user_meta(get_current_user_id(), sanitize_text_field(wp_unslash($_GET['notice_id'])), true);
	}
	add_action('admin_init', 'leaky_paywall_update_admin_notice_viewed');

	/**
	 * Get a Transaction ID from an email address
	 *
	 * @param string $email The email address.
	 */
	function leaky_paywall_get_transaction_id_from_email($email)
	{

		$transaction_id = '';

		$args = array(
			'post_type'       => 'lp_transaction',
			'number_of_posts' => 1,
			'meta_query'      => array(
				array(
					'key'     => '_email',
					'value'   => $email,
					'compare' => '=',
				),
			),
		);

		$transactions = get_posts($args);

		if (!empty($transactions)) {
			$transaction    = $transactions[0];
			$transaction_id = $transaction->ID;
		}

		return $transaction_id;
	}

	/**
	 * Sets a Gateway Transaction ID in post meta for the given Transaction ID
	 *
	 * @since  4.14.5
	 * @param int    $transaction_id Transaction ID.
	 * @param string $gateway_transaction_id The transaction ID from the gateway.
	 */
	function leaky_paywall_set_payment_transaction_id($transaction_id, $gateway_transaction_id)
	{

		update_post_meta($transaction_id, '_gateway_txn_id', $gateway_transaction_id);
	}

	/**
	 * Find a transaction by its gateway transaction ID.
	 *
	 * @since 4.21.0
	 *
	 * @param string $gateway_id The gateway transaction ID (charge ID or payment intent ID).
	 * @return int Transaction post ID, or 0 if not found.
	 */
	function leaky_paywall_find_transaction_by_gateway_id( $gateway_id ) {
		$args = array(
			'post_type'      => 'lp_transaction',
			'posts_per_page' => 1,
			'post_status'    => 'publish',
			'meta_query'     => array(
				array(
					'key'     => '_gateway_txn_id',
					'value'   => $gateway_id,
					'compare' => '=',
				),
			),
			'fields' => 'ids',
		);

		$posts = get_posts( $args );

		return ! empty( $posts ) ? $posts[0] : 0;
	}

	/**
	 * Get the total amount already refunded for a given charge ID.
	 *
	 * Looks up existing refund transactions linked to the charge to prevent
	 * duplicate refund records when Stripe retries webhooks.
	 *
	 * @since 4.21.0
	 *
	 * @param string $charge_id The Stripe charge ID.
	 * @return float Total refunded amount (positive number).
	 */
	function leaky_paywall_get_existing_refund_total( $charge_id ) {
		global $wpdb;

		$total = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE( SUM( ABS( CAST( pm_price.meta_value AS DECIMAL(10,2) ) ) ), 0 )
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} pm_price
					 ON p.ID = pm_price.post_id AND pm_price.meta_key = '_price'
				 INNER JOIN {$wpdb->postmeta} pm_ref
					 ON p.ID = pm_ref.post_id AND pm_ref.meta_key = '_refund_charge_id'
				 WHERE p.post_type = 'lp_transaction'
				 AND pm_ref.meta_value = %s",
				$charge_id
			)
		);

		return (float) $total;
	}

	/**
	 * Create a refund transaction with a negative price.
	 *
	 * @since 4.21.0
	 *
	 * @param int    $original_txn_id The original transaction post ID (0 if not found).
	 * @param object $user            The WordPress user object.
	 * @param string $charge_id       The Stripe charge ID.
	 * @param float  $refund_amount   The refund amount (positive number).
	 * @return int The refund transaction post ID.
	 */
	function leaky_paywall_create_refund_transaction( $original_txn_id, $user, $charge_id, $refund_amount ) {
		$level_id = '';
		$currency = '';

		if ( $original_txn_id ) {
			$level_id = get_post_meta( $original_txn_id, '_level_id', true );
			$currency = get_post_meta( $original_txn_id, '_currency', true );
		}

		$transaction = array(
			'post_title'   => 'Refund for ' . $user->user_email,
			'post_content' => '',
			'post_status'  => 'publish',
			'post_author'  => 1,
			'post_type'    => 'lp_transaction',
		);

		$transaction_id = wp_insert_post( $transaction );

		update_post_meta( $transaction_id, '_email', $user->user_email );
		update_post_meta( $transaction_id, '_first_name', $user->first_name );
		update_post_meta( $transaction_id, '_last_name', $user->last_name );
		update_post_meta( $transaction_id, '_level_id', $level_id );
		update_post_meta( $transaction_id, '_gateway', 'stripe' );
		update_post_meta( $transaction_id, '_gateway_txn_id', $charge_id );
		update_post_meta( $transaction_id, '_price', '-' . number_format( $refund_amount, 2, '.', '' ) );
		update_post_meta( $transaction_id, '_currency', $currency );
		update_post_meta( $transaction_id, '_status', 'refund' );
		update_post_meta( $transaction_id, '_transaction_status', 'complete' );
		update_post_meta( $transaction_id, '_is_recurring', false );
		update_post_meta( $transaction_id, '_refund_charge_id', $charge_id );

		if ( $original_txn_id ) {
			update_post_meta( $transaction_id, '_refund_for', $original_txn_id );
		}

		do_action( 'leaky_paywall_after_create_refund_transaction', $transaction_id, $original_txn_id, $user );

		return $transaction_id;
	}

	/**
	 * What kind of payment a transaction represents.
	 *
	 * Reads the type a caller recorded and falls back to deriving it, so
	 * transactions saved before types were stored keep the label they have
	 * always shown.
	 *
	 * @since 5.2.0
	 *
	 * @param int $transaction_id The transaction post ID.
	 * @return string One of refund, renewal, level_change, initial, one_time.
	 */
	function leaky_paywall_get_transaction_payment_type( $transaction_id ) {

		if ( 'refund' === get_post_meta( $transaction_id, '_status', true ) ) {
			return 'refund';
		}

		$stored = get_post_meta( $transaction_id, '_payment_type', true );

		if ( $stored ) {
			return $stored;
		}

		if ( get_post_meta( $transaction_id, '_is_recurring', true ) ) {
			return 'renewal';
		}

		$level = get_leaky_paywall_subscription_level( get_post_meta( $transaction_id, '_level_id', true ) );

		// Deliberately just a presence check, matching what the transaction
		// screens did before this was centralized. A level storing recurring as
		// 'off' is still counted as a subscription here.
		if ( ! empty( $level['recurring'] ) ) {
			return 'initial';
		}

		return 'one_time';
	}

	/**
	 * Translated label for a transaction's payment type.
	 *
	 * @since 5.2.0
	 *
	 * @param int $transaction_id The transaction post ID.
	 * @return string
	 */
	function leaky_paywall_get_transaction_payment_type_label( $transaction_id ) {

		$type   = leaky_paywall_get_transaction_payment_type( $transaction_id );
		$labels = leaky_paywall_get_transaction_payment_type_labels();

		return isset( $labels[ $type ] ) ? $labels[ $type ] : $labels['one_time'];
	}

	/**
	 * Labels for each payment type, keyed by type.
	 *
	 * @since 5.2.0
	 *
	 * @return array
	 */
	function leaky_paywall_get_transaction_payment_type_labels() {

		return apply_filters(
			'leaky_paywall_transaction_payment_type_labels',
			array(
				'refund'       => __( 'Refund', 'leaky-paywall' ),
				'renewal'      => __( 'Subscription Renewal', 'leaky-paywall' ),
				'level_change' => __( 'Level Change', 'leaky-paywall' ),
				'initial'      => __( 'Initial Subscription Payment', 'leaky-paywall' ),
				'one_time'     => __( 'One Time', 'leaky-paywall' ),
			)
		);
	}


	/**
	 * Check login fail
	 *
	 * @param string $username The username.
	 */
	function leaky_paywall_login_fail($username)
	{

		$settings       = get_leaky_paywall_settings();
		$referrer       = wp_get_referer();
		$clean_referrer = str_replace(array('http://', 'https://'), '', $referrer);
		$login_link     = str_replace(array('http://', 'https://'), '', get_page_link($settings['page_for_login']));
		$profile_link   = str_replace(array('http://', 'https://'), '', get_page_link($settings['page_for_profile']));

		// Only run this check if the user was on the leaky paywall login page or profile page. This keeps it from breaking other login plugins.
		if ($clean_referrer !== $login_link && $clean_referrer !== $profile_link) {
			return;
		}

		if (!empty($referrer) && !strstr($referrer, 'wp-login') && !strstr($referrer, 'wp-admin')) {
			wp_safe_redirect($referrer . '/?login=failed');
			exit();
		}
	}
	add_action('wp_login_failed', 'leaky_paywall_login_fail');

	/**
	 * Gets the IP address of the user.
	 *
	 * @return string The IP address of the user.
	 */
	function leaky_paywall_get_ip()
	{

		if (!empty($_SERVER['HTTP_CLIENT_IP']))   //check ip from share internet
		{
			$ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_CLIENT_IP']));
		} elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR']))   //to check ip is pass from proxy
		{

			$ip_array = array_values(array_filter(explode(',', sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR'])))));

			if (is_array($ip_array)) {
				$ip = $ip_array[0];
			} else {
				$ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
			}
		} else {
			$ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
		}

		if (!filter_var($ip, FILTER_VALIDATE_IP)) {
			$ip = '';
		}

		return apply_filters('leaky_paywall_ip_address', $ip);
	}



	/**
	 * Load any CSS we need for the plugins list table.
	 */
	function leaky_paywall_plugin_list_styles()
	{
		echo '<style>span.lp-pro-upgrade a, span.lp-pro-upgrade a:hover{color: #759542; font-weight: 600;}</style>';
	}
	add_action('admin_print_styles-plugins.php', 'leaky_paywall_plugin_list_styles');

	/**
	 * Allow interval text to be translatable
	 */
	function leaky_paywall_get_interval_text($interval, $interval_count)
	{

		$interval_text = '';

		if ($interval == 'day') {
			if ($interval_count > 1) {
				$interval_text = esc_html__('days', 'leaky-paywall');
			} else {
				$interval_text = esc_html__('day', 'leaky-paywall');
			}
		}

		if ($interval == 'week') {
			if ($interval_count > 1) {
				$interval_text = esc_html__('weeks', 'leaky-paywall');
			} else {
				$interval_text = esc_html__('week', 'leaky-paywall');
			}
		}

		if ($interval == 'month') {
			if ($interval_count > 1) {
				$interval_text = esc_html__('months', 'leaky-paywall');
			} else {
				$interval_text = esc_html__('month', 'leaky-paywall');
			}
		}

		if ($interval == 'year') {
			if ($interval_count > 1) {
				$interval_text = esc_html__('years', 'leaky-paywall');
			} else {
				$interval_text = esc_html__('year', 'leaky-paywall');
			}
		}

		return $interval_text;
	}

/**
 * Does this site have a level a reader could actually buy?
 *
 * Used to decide whether a free subscriber is offered an upgrade. Publishers
 * running free registration only have nowhere to send them, so the prompt
 * stays hidden rather than pointing at an empty subscribe page.
 *
 * Purchasable means chargeable, visible on the subscribe page, and reachable:
 * a paid level with no enabled gateway is not an upgrade path.
 *
 * @since 5.2.0
 *
 * @return bool
 */
function leaky_paywall_has_purchasable_level() {

	static $has_level = null;

	if ( null !== $has_level ) {
		return $has_level;
	}

	$has_level = false;
	$settings  = get_leaky_paywall_settings();

	if ( empty( $settings['page_for_subscription'] ) || empty( $settings['levels'] ) ) {
		$has_level = apply_filters( 'leaky_paywall_has_purchasable_level', $has_level );
		return $has_level;
	}

	$gateways = leaky_paywall_get_enabled_payment_gateways();

	if ( empty( $gateways ) ) {
		$has_level = apply_filters( 'leaky_paywall_has_purchasable_level', $has_level );
		return $has_level;
	}

	global $blog_id;

	// Iterate values only. Level ID 0 is a valid level, and on some sites it
	// is the paid one, so never guard these on the ID.
	foreach ( (array) $settings['levels'] as $level ) {

		if ( ! empty( $level['deleted'] ) ) {
			continue;
		}

		// Hidden from the subscribe page, so linking there would show nothing.
		if ( isset( $level['hide_subscribe_card'] ) && 'on' === $level['hide_subscribe_card'] ) {
			continue;
		}

		if ( is_multisite_premium() && ! empty( $level['site'] ) && 'all' !== $level['site'] && $blog_id !== $level['site'] ) {
			continue;
		}

		// Registration treats anything under Stripe's 0.50 minimum as a free
		// level (include/registration-functions.php), so it is not an upgrade.
		$is_purchasable = isset( $level['price'] ) && floatval( $level['price'] ) >= 0.5;

		// Seam for levels whose price is not stored on the level, such as the
		// Name Your Price extension, which leaves price empty and charges a
		// per-reader amount instead.
		$is_purchasable = apply_filters( 'leaky_paywall_level_is_purchasable', $is_purchasable, $level );

		if ( ! $is_purchasable ) {
			continue;
		}

		$has_level = true;
		break;
	}

	$has_level = apply_filters( 'leaky_paywall_has_purchasable_level', $has_level );

	return $has_level;
}

/**
 * Is this subscriber on a free registration?
 *
 * @since 5.2.0
 *
 * @param WP_User|null $user The user. Defaults to the current user.
 * @return bool
 */
function leaky_paywall_subscriber_is_free( $user = null ) {

	if ( ! $user ) {
		$user = wp_get_current_user();
	}

	if ( empty( $user->ID ) ) {
		return false;
	}

	return 'free_registration' === lp_get_subscriber_meta( 'payment_gateway', $user );
}

/**
 * When this subscriber started, formatted for display.
 *
 * Falls back to the WordPress registration date when the subscriber has no
 * created meta, which is the same pattern the admin subscriber screen uses.
 *
 * @since 5.2.0
 *
 * @param WP_User|null $user   The user. Defaults to the current user.
 * @param string       $format A date format. Defaults to the year.
 * @return string Formatted date, or an empty string if it cannot be determined.
 */
function leaky_paywall_get_subscriber_since( $user = null, $format = 'Y' ) {

	if ( ! $user ) {
		$user = wp_get_current_user();
	}

	if ( empty( $user->ID ) ) {
		return '';
	}

	$created = lp_get_subscriber_meta( 'created', $user );

	if ( empty( $created ) || '0000-00-00 00:00:00' === $created ) {
		$created = $user->user_registered;
	}

	if ( empty( $created ) || '0000-00-00 00:00:00' === $created ) {
		return '';
	}

	return mysql2date( $format, $created );
}

/**
 * A line recognizing how long a free subscriber has been reading.
 *
 * Shown in place of the subscription table for free registrations, where the
 * table only confirms the reader already has permanent access.
 *
 * @since 5.2.0
 *
 * @param WP_User|null $user The user. Defaults to the current user.
 * @return string HTML, or an empty string when the start date is unknown.
 */
function leaky_paywall_subscriber_since_notice( $user = null ) {

	$since = leaky_paywall_get_subscriber_since( $user );

	if ( empty( $since ) ) {
		return '';
	}

	/* Translators: %s - the year the reader created their account. */
	$text = sprintf( __( 'You have been reading since %s.', 'leaky-paywall' ), $since );
	$text = apply_filters( 'leaky_paywall_subscriber_since_text', $text, $since, $user );

	return '<p class="leaky-paywall-subscriber-since">' . esc_html( $text ) . '</p>';
}

/**
 * One piece of the account page upgrade prompt's wording.
 *
 * Publishers set these under Leaky Paywall > Settings > General. A blank
 * setting falls back to the built-in wording, so clearing a field restores the
 * default rather than rendering an empty heading or an unlabelled button.
 *
 * The leaky_paywall_upgrade_prompt_* filters still run on top of whatever this
 * returns, so a site already overriding the wording in code keeps doing so.
 *
 * @since 5.2.0
 *
 * @param string $key One of heading, description, button_text.
 * @return string
 */
function leaky_paywall_get_upgrade_prompt_text( $key ) {

	$defaults = array(
		'heading'     => __( 'Get full access', 'leaky-paywall' ),
		'description' => __( 'Read everything we publish and support our work.', 'leaky-paywall' ),
		'button_text' => __( 'See subscription options', 'leaky-paywall' ),
	);

	if ( ! isset( $defaults[ $key ] ) ) {
		return '';
	}

	$settings = get_leaky_paywall_settings();
	$setting  = 'account_upgrade_prompt_' . $key;
	$stored   = isset( $settings[ $setting ] ) ? trim( $settings[ $setting ] ) : '';

	return '' !== $stored ? $stored : $defaults[ $key ];
}

/**
 * The upgrade prompt shown to a free subscriber on their account page.
 *
 * Returns nothing unless the reader is on a free registration and the site has
 * something for them to buy.
 *
 * @since 5.2.0
 *
 * @param WP_User|null $user The user. Defaults to the current user.
 * @return string HTML, or an empty string when no upgrade is available.
 */
function leaky_paywall_upgrade_prompt( $user = null ) {

	$settings = get_leaky_paywall_settings();

	if ( isset( $settings['enable_account_upgrade_prompt'] ) && 'off' === $settings['enable_account_upgrade_prompt'] ) {
		return '';
	}

	if ( ! leaky_paywall_subscriber_is_free( $user ) || ! leaky_paywall_has_purchasable_level() ) {
		return '';
	}

	$heading     = apply_filters( 'leaky_paywall_upgrade_prompt_heading', leaky_paywall_get_upgrade_prompt_text( 'heading' ) );
	$description = apply_filters( 'leaky_paywall_upgrade_prompt_description', leaky_paywall_get_upgrade_prompt_text( 'description' ) );
	$button_text = apply_filters( 'leaky_paywall_upgrade_prompt_button_text', leaky_paywall_get_upgrade_prompt_text( 'button_text' ) );
	$url         = apply_filters( 'leaky_paywall_upgrade_prompt_url', get_page_link( $settings['page_for_subscription'] ) );

	$prompt  = '<div class="leaky-paywall-upgrade-prompt">';
	$prompt .= '<h2 class="leaky-paywall-upgrade-prompt-heading">' . esc_html( $heading ) . '</h2>';
	$prompt .= '<p class="leaky-paywall-upgrade-prompt-description">' . esc_html( $description ) . '</p>';
	$prompt .= '<p class="leaky-paywall-upgrade-prompt-action"><a class="leaky-paywall-upgrade-prompt-button" href="' . esc_url( $url ) . '">' . esc_html( $button_text ) . '</a></p>';
	$prompt .= '</div>';

	return apply_filters( 'leaky_paywall_upgrade_prompt', $prompt, $user );
}

/**
 * Should the subscription table be shown to this subscriber?
 *
 * Free registrations get the "reading since" line instead, because the table
 * only tells them their free access is active and never expires. Filter this
 * to true to bring the table back.
 *
 * @since 5.2.0
 *
 * @param WP_User|null $user The user. Defaults to the current user.
 * @return bool
 */
function leaky_paywall_show_subscription_table( $user = null ) {

	$show = ! leaky_paywall_subscriber_is_free( $user );

	return (bool) apply_filters( 'leaky_paywall_show_free_subscriber_plan_table', $show, $user );
}

/**
 * Delete a file LP wrote, and report whether it is gone.
 *
 * wp_delete_file() is the WordPress way to delete a file but returns nothing
 * before WordPress 6.4, so callers that report what they removed check that
 * the file no longer exists.
 *
 * @since 5.3.3
 *
 * @param string $file Absolute path.
 * @return bool True when the file no longer exists.
 */
function leaky_paywall_delete_file( $file ) {
	wp_delete_file( $file );

	return ! file_exists( $file );
}

/**
 * Remove the reader's password from registration data before it is saved,
 * keeping a hash so the account can still be created with it later.
 *
 * @since 5.3.3
 *
 * @param array $user_data Registration user data.
 * @param array $fields    Registration form fields.
 * @return array{0: array, 1: array} The cleaned user data and fields.
 */
function leaky_paywall_strip_stored_passwords( $user_data, $fields = array() ) {

	$user_data = is_array( $user_data ) ? $user_data : array();
	$fields    = is_array( $fields ) ? $fields : array();

	$password = '';

	if ( ! empty( $user_data['password'] ) ) {
		$password = (string) $user_data['password'];
	} elseif ( ! empty( $fields['password'] ) ) {
		$password = (string) $fields['password'];
	}

	if ( '' !== $password && empty( $user_data['password_hash'] ) ) {
		$user_data['password_hash'] = wp_hash_password( $password );
	}

	unset( $user_data['password'], $user_data['confirm_password'], $fields['password'], $fields['confirm_password'] );

	return array( $user_data, $fields );
}

/**
 * The password hash kept for a registration still waiting on payment.
 *
 * @since 5.3.3
 *
 * @param string $email Subscriber email.
 * @return string Hash, or an empty string.
 */
function leaky_paywall_get_stored_password_hash( $email ) {

	if ( ! function_exists( 'leaky_paywall_get_incomplete_user_from_email' ) ) {
		return '';
	}

	$incomplete_id = leaky_paywall_get_incomplete_user_from_email( $email );

	if ( ! $incomplete_id ) {
		return '';
	}

	$user_data = get_post_meta( $incomplete_id, '_user_data', true );

	if ( ! empty( $user_data['password_hash'] ) ) {
		return (string) $user_data['password_hash'];
	}

	// Saved before 5.3.3, in plain text.
	if ( ! empty( $user_data['password'] ) ) {
		return wp_hash_password( (string) $user_data['password'] );
	}

	return '';
}

/**
 * Give a user an already-hashed password.
 *
 * wp_set_password() takes the password itself, so the hash is written
 * directly, the way WordPress core stores it.
 *
 * @since 5.3.3
 *
 * @param int    $user_id User ID.
 * @param string $hash    Hash from wp_hash_password().
 * @return void
 */
function leaky_paywall_set_password_hash( $user_id, $hash ) {
	global $wpdb;

	$wpdb->update( $wpdb->users, array( 'user_pass' => $hash, 'user_activation_key' => '' ), array( 'ID' => (int) $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the only way to store a password that arrives already hashed.

	clean_user_cache( (int) $user_id );
}

/**
 * Stands in for %password% in a welcome email when only a hash was kept.
 *
 * @since 5.3.3
 * @return string
 */
function leaky_paywall_password_chosen_label() {
	return apply_filters( 'leaky_paywall_password_chosen_label', __( 'the password you chose when you signed up', 'leaky-paywall' ) );
}

/**
 * Turn a level price as typed in the admin into a plain number.
 *
 * The price field is free text, so publishers type "$27" or "1,200.00". A
 * currency symbol made the level compare as free ("$27" < 0.5 is true in
 * PHP 8) and broke checkout at step 1, and any arithmetic on it threw a
 * TypeError. Currency symbols, spaces and thousands separators are removed.
 * A comma is read as the decimal point only when the site uses a comma as
 * its decimal separator and the price has no period.
 *
 * @param mixed $price The price as entered.
 * @return string The price as a plain number, or '' when nothing was entered.
 */
function leaky_paywall_sanitize_price( $price ) {

	$price = trim( (string) $price );

	if ( '' === $price || is_numeric( $price ) ) {
		return $price;
	}

	$settings          = get_leaky_paywall_settings();
	$decimal_separator = isset( $settings['leaky_paywall_decimal_separator'] ) ? $settings['leaky_paywall_decimal_separator'] : '.';

	$price = preg_replace( '/[^0-9.,]/', '', $price );

	if ( ',' === $decimal_separator && false === strpos( $price, '.' ) ) {
		$price = str_replace( ',', '.', $price );
	} else {
		$price = str_replace( ',', '', $price );
	}

	// A stray extra period ("27.00.") leaves it non-numeric; keep the first.
	if ( substr_count( $price, '.' ) > 1 ) {
		$parts = explode( '.', $price );
		$price = array_shift( $parts ) . '.' . implode( '', $parts );
	}

	return is_numeric( $price ) ? $price : '0';
}
