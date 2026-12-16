<?php
/**
 * Subscriber list table with Screen Options, sortable columns, and expanded search.
 *
 * @package Leaky Paywall
 * @since   5.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class LP_Subscriber_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( array(
			'singular' => 'subscriber',
			'plural'   => 'subscribers',
			'ajax'     => false,
			'screen'   => 'leaky-paywall_page_leaky-paywall-subscribers',
		) );
	}

	/**
	 * Define all columns. Extensions add via the existing filter.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'email'         => __( 'E-mail', 'leaky-paywall' ),
			'name'          => __( 'Name', 'leaky-paywall' ),
			'level_id'      => __( 'Level', 'leaky-paywall' ),
			'status'        => __( 'Status', 'leaky-paywall' ),
			'created'       => __( 'Created', 'leaky-paywall' ),
			'expires'       => __( 'Expires', 'leaky-paywall' ),
			'susbcriber_id' => __( 'Subscriber ID', 'leaky-paywall' ),
			'plan'          => __( 'Plan', 'leaky-paywall' ),
			'gateway'       => __( 'Gateway', 'leaky-paywall' ),
			'has_access'    => __( 'Has Access', 'leaky-paywall' ),
			'notes'         => __( 'Notes', 'leaky-paywall' ),
			'price'         => __( 'Price', 'leaky-paywall' ),
		);

		return apply_filters( 'leaky_paywall_subscribers_columns', $columns );
	}

	/**
	 * Columns hidden by default. Users toggle via Screen Options.
	 *
	 * @return array
	 */
	public function get_default_hidden_columns() {
		return array( 'susbcriber_id', 'plan', 'gateway', 'has_access', 'notes', 'price' );
	}

	/**
	 * Read hidden columns from user meta (Screen Options).
	 *
	 * @return array
	 */
	protected function get_hidden_columns() {
		$screen = get_current_screen();
		if ( $screen ) {
			$hidden = get_user_option( 'manage' . $screen->id . 'columnshidden' );
			if ( is_array( $hidden ) ) {
				return $hidden;
			}
		}
		return $this->get_default_hidden_columns();
	}

	/**
	 * Sortable columns — only native wp_users fields to avoid meta joins.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		$sortable = array(
			'email'   => array( 'user_email', false ),
			'name'    => array( 'display_name', false ),
			'created' => array( 'user_registered', false ),
		);

		return apply_filters( 'leaky_paywall_subscribers_sortable_columns', $sortable );
	}

	/**
	 * Prepare items for display.
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.
		$columns  = $this->get_columns();
		$hidden   = $this->get_hidden_columns();
		$sortable = $this->get_sortable_columns();

		$this->_column_headers = array( $columns, $hidden, $sortable );

		$users_per_page = $this->get_items_per_page( 'lp_subscribers_per_page', 20 );
		$paged          = $this->get_pagenum();

		$mode = leaky_paywall_get_current_mode();
		$site = leaky_paywall_get_current_site();

		$args = array(
			'number' => $users_per_page,
			'offset' => ( $paged - 1 ) * $users_per_page,
		);

		// Sorting.
		$valid_orderby = array( 'user_email', 'display_name', 'user_registered', 'ID' );
		$orderby       = isset( $_REQUEST['orderby'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['orderby'] ) ) : 'ID';
		$args['orderby'] = in_array( $orderby, $valid_orderby, true ) ? $orderby : 'ID';
		$args['order']   = isset( $_REQUEST['order'] ) && 'asc' === strtolower( sanitize_text_field( wp_unslash( $_REQUEST['order'] ) ) ) ? 'ASC' : 'DESC';

		// Base meta query: only show LP subscribers.
		$args['meta_query'] = array(
			array(
				'key'     => '_issuem_leaky_paywall_' . $mode . '_level_id' . $site,
				'compare' => 'EXISTS',
			),
		);

		// Detect the shape of the search term and target the right column
		// directly. On large sites the original approach — six OR'd
		// leading-wildcard LIKE clauses across wp_usermeta plus three more
		// on wp_users — turned a single search into a minutes-long full
		// scan of the meta table. Real admin searches almost always fall
		// into one of the shapes below, so we route each to a query that
		// only touches the columns and meta keys it needs.
		if ( ! empty( $_GET['s'] ) ) {
			$search_term = sanitize_text_field( wp_unslash( $_GET['s'] ) );

			if ( false !== strpos( $search_term, '@' ) ) {
				// Looks like an email (partial or full). Trailing-wildcard
				// LIKE on user_email only — the user_email column is
				// indexed, and a prefix pattern is index-usable.
				$args['search']         = $search_term . '*';
				$args['search_columns'] = array( 'user_email' );

			} elseif ( 1 === preg_match( '/^(cus_|sub_|pi_|ch_|in_|src_|ba_|pm_)/', $search_term ) ) {
				// Gateway object ID (Stripe customer/subscription/invoice/
				// charge/source/payment-method/bank-account). Restricting
				// the meta search to a single meta_key (subscriber_id)
				// collapses six OR'd joins down to one.
				$args['meta_query'][] = array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site,
					'value'   => $search_term,
					'compare' => 'LIKE',
				);

			} elseif ( ctype_digit( $search_term ) && strlen( $search_term ) >= 4 ) {
				// Numeric-only, 4+ digits — treat as a WordPress user ID.
				// `include` limits the query to one primary-key lookup;
				// no meta search needed. Sub-4-digit numbers fall through
				// to text search so "sub 999" style notes still match.
				$args['include'] = array( absint( $search_term ) );

			} else {
				// Free-text — name / notes / user-table columns. Publishers
				// use subscriber_notes as a search surface often enough that
				// it stays in the OR set. Dropped from the search entirely:
				// payment_gateway (never useful — filterable via the gateway
				// dropdown) and description (internal-only field, not
				// surfaced anywhere admins would search by it).
				//
				// Both halves of this search (user table and meta) are built in
				// modify_search_query below rather than here. They have to OR with
				// each other but AND with the base subscriber clause and the
				// filters, and a meta_query clause cannot express that: everything
				// in meta_query shares one AND chain that the user-table half is
				// not part of.
				$args['lp_search_term'] = $search_term;
				add_action( 'pre_user_query', array( $this, 'modify_search_query' ) );
			}
		}

		// Level filter.
		if ( isset( $_GET['filter-level'] ) && isset( $_GET['user-type'] ) && 'lpsubs' === $_GET['user-type'] ) {
			$level = sanitize_text_field( wp_unslash( $_GET['filter-level'] ) );
			if ( 'undefined' === $level ) {
				// "No level" has two shapes: a level_id row holding a value that
				// matches no configured level, and no level_id row at all (records
				// created by an import, a gateway webhook, or a migration that never
				// wrote one). The base clause above requires that key to exist, which
				// would hide the second shape from the very filter meant to surface
				// it, so for this filter only the "is an LP subscriber" test moves to
				// payment_status. Index 0 is the base clause built above; replacing it
				// in place preserves any search clauses appended after it. Every other
				// view still defines an LP subscriber as "has a level_id".
				$valid_level_ids = array_map( 'strval', array_keys( leaky_paywall_get_levels() ) );

				$args['meta_query'][0] = array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site,
					'compare' => 'EXISTS',
				);

				$args['meta_query'][] = array(
					'relation' => 'OR',
					array(
						'key'     => '_issuem_leaky_paywall_' . $mode . '_level_id' . $site,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_issuem_leaky_paywall_' . $mode . '_level_id' . $site,
						'value'   => $valid_level_ids,
						'compare' => 'NOT IN',
					),
				);
			} elseif ( 'all' !== $level ) {
				$args['meta_query'][] = array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_level_id' . $site,
					'value'   => $level,
					'compare' => '=',
				);
			}
		}

		// Status filter.
		if ( isset( $_GET['filter-status'] ) && isset( $_GET['user-type'] ) && 'lpsubs' === $_GET['user-type'] ) {
			$status = sanitize_text_field( wp_unslash( $_GET['filter-status'] ) );
			if ( 'all' !== $status ) {
				$args['meta_query'][] = array(
					'key'     => '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site,
					'value'   => $status,
					'compare' => '=',
				);
			}
		}

		// Gateway filter.
		if ( ! empty( $_GET['filter-gateway'] ) && 'all' !== $_GET['filter-gateway'] ) {
			$args['meta_query'][] = array(
				'key'     => '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site,
				'value'   => sanitize_text_field( wp_unslash( $_GET['filter-gateway'] ) ),
				'compare' => '=',
			);
		}

		// Created date range.
		if ( ! empty( $_GET['created-from'] ) ) {
			$args['meta_query'][] = array(
				'key'     => '_issuem_leaky_paywall_' . $mode . '_created' . $site,
				'value'   => sanitize_text_field( wp_unslash( $_GET['created-from'] ) ) . ' 00:00:00',
				'compare' => '>=',
				'type'    => 'DATETIME',
			);
		}
		if ( ! empty( $_GET['created-to'] ) ) {
			$args['meta_query'][] = array(
				'key'     => '_issuem_leaky_paywall_' . $mode . '_created' . $site,
				'value'   => sanitize_text_field( wp_unslash( $_GET['created-to'] ) ) . ' 23:59:59',
				'compare' => '<=',
				'type'    => 'DATETIME',
			);
		}

		// Expires date range.
		if ( ! empty( $_GET['expires-from'] ) ) {
			$args['meta_query'][] = array(
				'key'     => '_issuem_leaky_paywall_' . $mode . '_expires' . $site,
				'value'   => sanitize_text_field( wp_unslash( $_GET['expires-from'] ) ) . ' 00:00:00',
				'compare' => '>=',
				'type'    => 'DATETIME',
			);
		}
		if ( ! empty( $_GET['expires-to'] ) ) {
			$args['meta_query'][] = array(
				'key'     => '_issuem_leaky_paywall_' . $mode . '_expires' . $site,
				'value'   => sanitize_text_field( wp_unslash( $_GET['expires-to'] ) ) . ' 23:59:59',
				'compare' => '<=',
				'type'    => 'DATETIME',
			);
		}

		// Allow extensions to add their own meta_query clauses.
		$args['meta_query'] = apply_filters( 'leaky_paywall_subscriber_table_query', $args['meta_query'], $mode, $site );

		// "All WordPress Users" view — remove LP meta filter.
		if ( ! empty( $_GET['user-type'] ) && 'lpsubs' !== $_GET['user-type'] ) {
			unset( $args['meta_query'] );
		}

		/**
		 * Filters the WP_User_Query arguments for the subscriber list. The
		 * Leaky Paywall Pro plugin uses it to narrow the list to the
		 * subscribers a single article converted.
		 *
		 * @since 5.3.3
		 *
		 * @param array  $args WP_User_Query arguments.
		 * @param string $mode 'live' or 'test'.
		 * @param string $site Site suffix for multisite meta keys.
		 */
		$args = apply_filters( 'leaky_paywall_subscriber_table_args', $args, $mode, $site );

		$wp_user_search = new WP_User_Query( $args );
		$results        = $wp_user_search->get_results();

		// Deduplicate — meta joins can return the same user multiple times.
		$seen        = array();
		$this->items = array();
		foreach ( $results as $user ) {
			$id = is_object( $user ) ? $user->ID : $user;
			if ( ! isset( $seen[ $id ] ) ) {
				$seen[ $id ]   = true;
				$this->items[] = $user;
			}
		}

		$this->set_pagination_args( array(
			'total_items' => $wp_user_search->get_total(),
			'per_page'    => $users_per_page,
		) );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	/**
	 * Apply the free-text search: user table columns OR'd with subscriber meta.
	 *
	 * Added as its own AND'ed group rather than merged into the meta_query.
	 * The previous version spliced the user-table conditions onto the tail of
	 * the meta_query's parenthesised group with a regex, which landed the OR at
	 * the top of that group's AND chain. SQL precedence then read it as
	 * ( base AND search AND filters ) OR ( name match ), so any row matching on
	 * name, login or email skipped the "is an LP subscriber" clause and every
	 * active filter: a free-text search in the Subscribers view returned users
	 * with no Leaky Paywall record at all, and returned subscribers on other
	 * levels while a level filter was set. In the All WordPress Users view,
	 * where meta_query is unset and there is no group for the regex to match,
	 * the search was dropped silently and every user came back.
	 *
	 * @param WP_User_Query $query The user query object.
	 */
	public function modify_search_query( $query ) {
		global $wpdb;

		if ( empty( $query->query_vars['lp_search_term'] ) ) {
			return;
		}

		remove_action( 'pre_user_query', array( $this, 'modify_search_query' ) );

		$like = '%' . $wpdb->esc_like( $query->query_vars['lp_search_term'] ) . '%';

		// EXISTS rather than a join, so the meta half of the search cannot
		// multiply rows or interact with the joins meta_query has already built
		// for the base clause and the filters.
		// phpcs:disable WordPressVIPMinimum.Variables.RestrictedVariables.user_meta__wpdb__users -- this is the subscriber list table; searching wp_users by name is its purpose.
		$query->query_where .= $wpdb->prepare(
			" AND (
				{$wpdb->users}.user_login LIKE %s
				OR {$wpdb->users}.user_email LIKE %s
				OR {$wpdb->users}.display_name LIKE %s
				OR EXISTS (
					SELECT 1 FROM {$wpdb->usermeta} lp_search
					WHERE lp_search.user_id = {$wpdb->users}.ID
					AND lp_search.meta_key IN ( 'first_name', 'last_name', '_leaky_paywall_subscriber_notes' )
					AND lp_search.meta_value LIKE %s
				)
			)",
			$like,
			$like,
			$like,
			$like
		);
		// phpcs:enable WordPressVIPMinimum.Variables.RestrictedVariables.user_meta__wpdb__users
	}

	/**
	 * Render a column value.
	 *
	 * @param WP_User $user        User object.
	 * @param string  $column_name Column slug.
	 * @return string
	 */
	public function column_default( $user, $column_name ) {
		$mode     = leaky_paywall_get_current_mode();
		$site     = leaky_paywall_get_current_site();
		$settings = get_leaky_paywall_settings();

		switch ( $column_name ) {

			case 'name':
				return esc_html( trim( $user->first_name . ' ' . $user->last_name ) );

			case 'level_id':
				$level_id = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_level_id' . $site, true );
				$level_id = apply_filters( 'get_leaky_paywall_users_level_id', $level_id, $user, $mode, $site );
				$level_id = apply_filters( 'get_leaky_paywall_subscription_level_level_id', $level_id );

				// No level stored at all. The old output printed "Undefined" above a
				// bare "ID:" with nothing after it, which reads as a rendering glitch
				// rather than as the finding it is.
				if ( false === $level_id || null === $level_id || '' === $level_id ) {
					return esc_html__( 'No level assigned', 'leaky-paywall' );
				}

				// A stored id that matches no level, e.g. one that was deleted. Note
				// that level ID 0 is a real level on some publishers, so the check
				// below must stay a label lookup and never a falsy test on $level_id.
				if ( empty( $settings['levels'][ $level_id ]['label'] ) ) {
					$level_name = __( 'Undefined', 'leaky-paywall' );
				} else {
					$level_name = stripslashes( $settings['levels'][ $level_id ]['label'] );
				}

				return esc_html( $level_name ) . '<br><span style="color: #999;">ID: ' . esc_html( $level_id ) . '</span>';

			case 'status':
				$status = lp_get_display_status( get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site, true ), $user->ID );
				return '<span class="lp-status-badge lp-status-badge--' . esc_attr( $status ) . '">' . esc_html( lp_get_status_label( $status ) ) . '</span>';

			case 'created':
				$created = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_created' . $site, true );
				if ( empty( $created ) ) {
					$created = $user->user_registered;
				}
				$created     = apply_filters( 'do_leaky_paywall_profile_shortcode_created_column', $created, $user, $mode, $site, '' );
				$date_format = 'F j, Y';
				if ( is_numeric( $created ) && (int) $created == $created ) {
					return esc_html( gmdate( $date_format, $created ) );
				}
				return esc_html( mysql2date( $date_format, $created ) );

			case 'expires':
				$expires = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, true );
				$expires = apply_filters( 'do_leaky_paywall_profile_shortcode_expiration_column', $expires, $user, $mode, $site, '' );
				if ( empty( $expires ) || '0000-00-00 00:00:00' === $expires || 'Never' === $expires ) {
					return esc_html__( 'Never', 'leaky-paywall' );
				}
				return esc_html( date_i18n( 'F j, Y', strtotime( $expires ) ) );

			case 'susbcriber_id':
				$subscriber_id = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true );
				if ( ! empty( $subscriber_id ) && strpos( $subscriber_id, 'cus_' ) !== false ) {
					$stripe_url = 'test' === $mode ? 'https://dashboard.stripe.com/test/customers/' : 'https://dashboard.stripe.com/customers/';
					return '<a target="_blank" href="' . esc_url( $stripe_url . $subscriber_id ) . '">' . esc_html( $subscriber_id ) . '</a>';
				}
				return esc_html( $subscriber_id );

			case 'plan':
				$plan            = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_plan' . $site, true );
				$payment_gateway = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true );
				if ( empty( $plan ) ) {
					return esc_html__( 'Non-Recurring', 'leaky-paywall' );
				}
				if ( 'paypal_standard' === $payment_gateway || 'paypal-standard' === $payment_gateway ) {
					/* Translators: %s: interval type */
					return esc_html( sprintf( __( 'Recurring every %s', 'leaky-paywall' ), str_replace( array( 'D', 'W', 'M', 'Y' ), array( 'Days', 'Weeks', 'Months', 'Years' ), $plan ) ) );
				}
				return esc_html( $plan );

			case 'gateway':
				$payment_gateway = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true );
				return esc_html( leaky_paywall_translate_payment_gateway_slug_to_name( $payment_gateway ) );

			case 'has_access':
				return leaky_paywall_user_has_access( $user ) ? esc_html__( 'Yes', 'leaky-paywall' ) : esc_html__( 'No', 'leaky-paywall' );

			case 'notes':
				return esc_html( get_user_meta( $user->ID, '_leaky_paywall_subscriber_notes', true ) );

			case 'price':
				$price = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_price' . $site, true );
				return esc_html( $price );

			default:
				return esc_html( apply_filters( 'manage_leaky_paywall_subscribers_custom_column', '', $column_name, $user->ID ) );
		}
	}

	/**
	 * Email column with row actions.
	 *
	 * @param WP_User $user User object.
	 * @return string
	 */
	public function column_email( $user ) {
		$mode = leaky_paywall_get_current_mode();
		$site = leaky_paywall_get_current_site();

		$edit_link = esc_url( add_query_arg( array(
			'action' => 'show',
			'id'     => $user->ID,
		) ) );

		$subscriber_id = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true );

		$output = '<strong><a href="' . $edit_link . '">' . esc_html( $user->user_email ) . '</a></strong>';

		// Row actions.
		$actions         = array();
		$actions['edit'] = '<a href="' . $edit_link . '">' . __( 'Edit', 'leaky-paywall' ) . '</a>';

		if ( ! empty( $subscriber_id ) && strpos( $subscriber_id, 'cus_' ) !== false ) {
			$stripe_url        = 'test' === $mode ? 'https://dashboard.stripe.com/test/customers/' : 'https://dashboard.stripe.com/customers/';
			$actions['stripe'] = '<a href="' . esc_url( $stripe_url . $subscriber_id ) . '" target="_blank">' . __( 'View in Stripe', 'leaky-paywall' ) . '</a>';
		}

		if ( method_exists( 'user_switching', 'maybe_switch_url' ) && is_object( $user ) ) {
			$switch_url = user_switching::maybe_switch_url( $user );
			if ( $switch_url ) {
				$actions['switch_to'] = '<a href="' . esc_url( $switch_url ) . '">' . __( 'Switch To', 'leaky-paywall' ) . '</a>';
			}
		}

		$output .= $this->row_actions( $actions );

		return $output;
	}

	/**
	 * User type selector.
	 */
	public function user_views() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.
		$user_type = ! empty( $_GET['user-type'] ) ? sanitize_text_field( wp_unslash( $_GET['user-type'] ) ) : 'lpsubs';

		echo '<div class="alignleft actions">';
		echo '<label for="user-type-selector" class="screen-reader-text">' . esc_html__( 'Select User Type', 'leaky-paywall' ) . '</label>';
		echo '<select name="user-type" id="user-type-selector">';
		echo '<option value="lpsubs" ' . selected( 'lpsubs', $user_type, false ) . '>' . esc_html__( 'Leaky Paywall Subscribers', 'leaky-paywall' ) . '</option>';
		echo '<option value="wpusers" ' . selected( 'wpusers', $user_type, false ) . '>' . esc_html__( 'All WordPress Users', 'leaky-paywall' ) . '</option>';
		echo '</select>';
		submit_button( __( 'Apply', 'leaky-paywall' ), 'secondary', false, false );
		echo '</div>';
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	/**
	 * Filter dropdowns above the table.
	 *
	 * @param string $which Top or bottom.
	 */
	protected function extra_tablenav( $which ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.
		if ( 'top' !== $which ) {
			return;
		}

		if ( isset( $_GET['user-type'] ) && 'lpsubs' !== $_GET['user-type'] ) {
			return;
		}

		$mode   = leaky_paywall_get_current_mode();
		$site   = leaky_paywall_get_current_site();
		$levels = leaky_paywall_get_levels();
		$lev    = isset( $_GET['filter-level'] ) ? sanitize_text_field( wp_unslash( $_GET['filter-level'] ) ) : 'all';
		$stat   = isset( $_GET['filter-status'] ) ? sanitize_text_field( wp_unslash( $_GET['filter-status'] ) ) : 'all';
		$gw     = isset( $_GET['filter-gateway'] ) ? sanitize_text_field( wp_unslash( $_GET['filter-gateway'] ) ) : 'all';
		?>
		<div class="alignleft actions">
			<label for="filter-by-level" class="screen-reader-text"><?php esc_html_e( 'Filter by level', 'leaky-paywall' ); ?></label>
			<select name="filter-level" id="filter-by-level">
				<option value="all" <?php selected( $lev, 'all' ); ?>><?php esc_html_e( 'All Levels', 'leaky-paywall' ); ?></option>
				<?php
				foreach ( $levels as $key => $level ) {
					echo '<option ' . selected( $key, $lev, false ) . ' value="' . esc_attr( $key ) . '">' . esc_html( stripslashes( $level['label'] ) ) . '</option>';
				}
				?>
				<option value="undefined" <?php selected( $lev, 'undefined' ); ?>><?php esc_html_e( 'Undefined', 'leaky-paywall' ); ?></option>
			</select>

			<?php
			$status_filter_args = apply_filters(
				'leaky_paywall_status_filter_args',
				array(
					'all'            => __( 'All Statuses', 'leaky-paywall' ),
					'active'         => __( 'Active', 'leaky-paywall' ),
					'pending_cancel' => __( 'Pending Cancel', 'leaky-paywall' ),
					'trial'          => __( 'Trial', 'leaky-paywall' ),
					'past_due'       => __( 'Past Due', 'leaky-paywall' ),
					'canceled'       => __( 'Canceled', 'leaky-paywall' ),
					'expired'        => __( 'Expired', 'leaky-paywall' ),
					'deactivated'    => __( 'Deactivated', 'leaky-paywall' ),
					'paused'         => __( 'Paused', 'leaky-paywall' ),
				)
			);
			?>

			<label for="filter-by-status" class="screen-reader-text"><?php esc_html_e( 'Filter by status', 'leaky-paywall' ); ?></label>
			<select name="filter-status" id="filter-by-status">
				<?php foreach ( $status_filter_args as $key => $value ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $stat, $key ); ?>><?php echo esc_html( $value ); ?></option>
				<?php endforeach; ?>
			</select>

			<?php
			$gateway_slugs = array(
				'all'               => __( 'All Gateways', 'leaky-paywall' ),
				'stripe'            => __( 'Stripe', 'leaky-paywall' ),
				'stripe_checkout'   => __( 'Stripe Checkout', 'leaky-paywall' ),
				'paypal_standard'   => __( 'PayPal', 'leaky-paywall' ),
				'manual'            => __( 'Manual', 'leaky-paywall' ),
				'free_registration' => __( 'Free Registration', 'leaky-paywall' ),
			);
			$gateway_slugs = apply_filters( 'leaky_paywall_gateway_filter_args', $gateway_slugs );
			?>

			<label for="filter-by-gateway" class="screen-reader-text"><?php esc_html_e( 'Filter by gateway', 'leaky-paywall' ); ?></label>
			<select name="filter-gateway" id="filter-by-gateway">
				<?php foreach ( $gateway_slugs as $key => $value ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $gw, $key ); ?>><?php echo esc_html( $value ); ?></option>
				<?php endforeach; ?>
			</select>

			<?php
			/**
			 * Allow extensions to render additional filter dropdowns.
			 *
			 * @since 5.1.0
			 *
			 * @param string $mode Current LP mode (test/live).
			 * @param string $site Current LP site suffix.
			 */
			do_action( 'leaky_paywall_subscriber_table_filters', $mode, $site );
			?>

			<?php
			$has_date_filter = ! empty( $_GET['created-from'] ) || ! empty( $_GET['created-to'] ) || ! empty( $_GET['expires-from'] ) || ! empty( $_GET['expires-to'] );
			?>
			<a href="#" id="lp-toggle-date-filters" style="text-decoration: none; line-height: 28px; padding: 0 4px;"><?php echo $has_date_filter ? esc_html__( 'Date Filters', 'leaky-paywall' ) . ' &#9650;' : esc_html__( 'Date Filters', 'leaky-paywall' ) . ' &#9660;'; ?></a>

			<input name="filter_action" id="subscriber-query-submit" class="button" value="<?php esc_attr_e( 'Filter', 'leaky-paywall' ); ?>" type="submit">
		</div>

		<?php
		$created_from = isset( $_GET['created-from'] ) ? sanitize_text_field( wp_unslash( $_GET['created-from'] ) ) : '';
		$created_to   = isset( $_GET['created-to'] ) ? sanitize_text_field( wp_unslash( $_GET['created-to'] ) ) : '';
		$expires_from = isset( $_GET['expires-from'] ) ? sanitize_text_field( wp_unslash( $_GET['expires-from'] ) ) : '';
		$expires_to   = isset( $_GET['expires-to'] ) ? sanitize_text_field( wp_unslash( $_GET['expires-to'] ) ) : '';
		?>

		<div id="lp-date-filters" class="alignleft actions" style="clear: left; gap: 16px; padding-top: 8px; <?php echo $has_date_filter ? 'display: flex;' : 'display: none;'; ?>">
			<fieldset style="display: flex; align-items: center; gap: 4px; margin: 0; padding: 0; border: none;">
				<legend style="font-size: 12px; font-weight: 600; color: #50575e; padding: 0; margin-bottom: 2px; float: left; width: 100%;"><?php esc_html_e( 'Created', 'leaky-paywall' ); ?></legend>
				<input type="date" name="created-from" value="<?php echo esc_attr( $created_from ); ?>" style="max-width: 140px;">
				<span style="color: #999;">&ndash;</span>
				<input type="date" name="created-to" value="<?php echo esc_attr( $created_to ); ?>" style="max-width: 140px;">
			</fieldset>

			<fieldset style="display: flex; align-items: center; gap: 4px; margin: 0; padding: 0; border: none;">
				<legend style="font-size: 12px; font-weight: 600; color: #50575e; padding: 0; margin-bottom: 2px; float: left; width: 100%;"><?php esc_html_e( 'Expires', 'leaky-paywall' ); ?></legend>
				<input type="date" name="expires-from" value="<?php echo esc_attr( $expires_from ); ?>" style="max-width: 140px;">
				<span style="color: #999;">&ndash;</span>
				<input type="date" name="expires-to" value="<?php echo esc_attr( $expires_to ); ?>" style="max-width: 140px;">
			</fieldset>
		</div>

		<script>
		document.getElementById('lp-toggle-date-filters').addEventListener('click', function(e) {
			e.preventDefault();
			var panel = document.getElementById('lp-date-filters');
			var visible = panel.style.display !== 'none';
			panel.style.display = visible ? 'none' : 'flex';
			this.innerHTML = visible
				? '<?php echo esc_js( __( 'Date Filters', 'leaky-paywall' ) ); ?> \u25BC'
				: '<?php echo esc_js( __( 'Date Filters', 'leaky-paywall' ) ); ?> \u25B2';
		});
		</script>
		<?php
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	/**
	 * Search box that searches across all fields.
	 *
	 * @param string $text     Submit button label.
	 * @param string $input_id Input ID prefix.
	 */
	public function search_box( $text, $input_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.
		if ( empty( $_REQUEST['s'] ) && ! $this->has_items() ) {
			return;
		}

		$input_id     = $input_id . '-search-input';
		$search_query = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';

		if ( ! empty( $_REQUEST['orderby'] ) ) {
			echo '<input type="hidden" name="orderby" value="' . esc_attr( sanitize_text_field( wp_unslash( $_REQUEST['orderby'] ) ) ) . '" />';
		}
		if ( ! empty( $_REQUEST['order'] ) ) {
			echo '<input type="hidden" name="order" value="' . esc_attr( sanitize_text_field( wp_unslash( $_REQUEST['order'] ) ) ) . '" />';
		}
		?>
		<p class="search-box">
			<label class="screen-reader-text" for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $text ); ?>:</label>
			<input type="search" id="<?php echo esc_attr( $input_id ); ?>" name="s" value="<?php echo esc_attr( $search_query ); ?>" placeholder="<?php esc_attr_e( 'Search name, email, notes, subscriber ID...', 'leaky-paywall' ); ?>" />
			<?php submit_button( $text, '', '', false, array( 'id' => 'search-submit' ) ); ?>
		</p>
		<?php
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	/**
	 * Empty state.
	 */
	public function no_items() {
		esc_html_e( 'No Leaky Paywall subscribers found.', 'leaky-paywall' );
	}

	/**
	 * Bulk actions placeholder for future use.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array();
	}
}
