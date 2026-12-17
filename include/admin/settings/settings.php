<?php

/**
 * Registers Leaky Paywall Settings class
 *
 * @package Leaky Paywall
 */

/**
 * Load the Restrictions Class
 */
class Leaky_Paywall_Settings
{

	public function settings_page()
	{
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.

		if (isset($_GET['tab'])) {
			$tab = sanitize_text_field(wp_unslash($_GET['tab']));
		} elseif (isset($_GET['page']) && 'leaky-paywall-settings' === $_GET['page']) {
			$tab = 'general';
		} else {
			$tab = '';
		}

		$settings = $this->get_settings();
		$settings_tabs = $this->get_settings_tabs();
		$current_tab = apply_filters('leaky_paywall_current_tab', $tab, $settings_tabs);
		$sections = $this->get_settings_tab_sections($current_tab);
		$current_section = !empty($_GET['section']) && !empty($sections) ? sanitize_text_field(wp_unslash($_GET['section'])) : 'general';

		$settings_updated = $this->process_settings_update($current_tab, $current_section);
		$level_deleted = $this->process_level_deleted($current_tab, $current_section);

?>

		<div id="lp-header" class="lp-header">
			<div id="lp-header-wrapper">
				<span id="lp-header-branding">
					<img class="lp-header-logo" width="200" src="<?php echo esc_url(LEAKY_PAYWALL_URL) . '/images/leaky-paywall-logo.png'; ?>">
				</span>
				<span class="lp-header-page-title-wrap">
					<span class="lp-header-separator">/</span>
					<h1 class="lp-header-page-title">Settings</h1>
				</span>
			</div>
		</div>

		<div class="lp-tab-wrap">

			<?php $this->output_tabs($current_tab); ?>

		</div>

		<div class="lp-sections-wrap">

			<?php $this->output_sections_nav($current_tab, $sections, $current_section); ?>

		</div>

		<div class="wrap">

				<div style="width:75%;" class="postbox-container">

					<?php
					if (!isset($settings['page_for_subscription']) || !$settings['page_for_subscription']) {
					?>
						<p>Need help getting started? <a target="_blank" href="https://docs.leakypaywall.com/article/39-setting-up-leaky-paywall">See our guide</a> or <a target="_blank" href="https://leakypaywall.com/upgrade-to-leaky-paywall-pro/?utm_medium=plugin&utm_source=getting_started&utm_campaign=settings">go Pro and getting everything.</a></p>
					<?php
					}

					if ($settings_updated) {
					?>
						<div class="updated">
							<p><strong><?php esc_html_e('Settings Updated', 'leaky-paywall'); ?></strong></p>
						</div>
					<?php
					}

					do_action('leaky_paywall_before_settings', $current_tab);

					?>

					<form id="leaky-paywall-settings-form" method="post" action="">

						<?php $this->output_settings_fields($current_tab, $current_section); ?>

					</form>


				</div> <!-- postbox-container -->

				<div class="leaky-paywall-sidebar" style="float: right; width: 23%; margin-top: 65px;">

					<div class="leaky-paywall-sidebar-widget leaky-paywall-help-widget">
						<h3><?php esc_html_e('Need help?', 'leaky-paywall'); ?></h3>
						<p><?php esc_html_e('Search the Leaky Paywall docs for setup guides, how-tos and troubleshooting.', 'leaky-paywall'); ?></p>
						<form class="leaky-paywall-help-search" action="https://docs.leakypaywall.com/search" method="get" target="_blank" role="search">
							<label class="screen-reader-text" for="leaky-paywall-help-query"><?php esc_html_e('Search the docs', 'leaky-paywall'); ?></label>
							<input type="search" id="leaky-paywall-help-query" name="query" placeholder="<?php esc_attr_e('e.g. webhooks', 'leaky-paywall'); ?>" />
							<button type="submit" class="button"><?php esc_html_e('Search', 'leaky-paywall'); ?></button>
						</form>
						<?php if (leaky_paywall_is_pro()) { ?>
							<p><?php esc_html_e('Your Pro plan includes priority support and a one-on-one strategy meeting. Use Contact in the help center to ask a question or book your meeting.', 'leaky-paywall'); ?></p>
						<?php } else { ?>
							<p><?php esc_html_e('Can\'t find the answer? Use Contact in the help center to reach support.', 'leaky-paywall'); ?></p>
						<?php } ?>
						<a target="_blank" href="https://docs.leakypaywall.com/"><?php esc_html_e('Open the help center', 'leaky-paywall'); ?><span class="dashicons dashicons-external"></span></a>
					</div>

					<style>
						.dashicons-external {
							vertical-align: middle;
							margin-left: 4px;
							font-size: 16px;
							text-decoration: none;
						}

						.leaky-paywall-help-search {
							display: flex;
							gap: 6px;
							margin: 0 0 12px;
						}

						.leaky-paywall-help-search input[type="search"] {
							flex: 1;
							min-width: 0;
						}

						/* The sidebar's .button is a full-width call to action; keep this one beside the field. */
						.leaky-paywall-sidebar-widget .leaky-paywall-help-search .button {
							width: auto;
							flex: 0 0 auto;
							padding: 0 12px;
							text-transform: none;
						}
					</style>

					<?php if ( ! leaky_paywall_is_pro() ) {
					?>
						<div class="leaky-paywall-sidebar-widget">
							<h3>Upgrade to Pro</h3>
							<p class="description">
								Gain access to our proven subscription building system and 50+ Leaky Paywall extensions when you upgrade
							</p>
							<ul>
								<li>Personal setup meeting and priority support</li>
								<li>One-on-one strategic support meeting</li>
								<li>Free-to-paid subscription plans, donations, pay per article, timewall, and flipbook access</li>
								<li>Add smart on-site subscriber level targeting for your promotions</li>
								<li>Group and corporate access plans</li>
								<li>Paywall hardening to stop incognito browsing</li>
								<li>Integrations with CRMs, circulation software, and payment gateways</li>
								<li>Sell single purchase access to multiple websites</li>
							</ul>

							<p>
								<a class="button" target="_blank" href="https://leakypaywall.com/upgrade-to-leaky-paywall-pro/?utm_medium=plugin&utm_source=sidebar&utm_campaign=settings">Upgrade Now</a>
							</p>
						</div>
					<?php
					} else {
					?>

						<div class="leaky-paywall-sidebar-widget">
							<h3>Documentation</h3>

							<ul>
								<li><a target="_blank" href="https://docs.leakypaywall.com/category/40-getting-started">Getting Started</a></li>
								<li><a target="_blank" href="https://docs.leakypaywall.com/category/248-revenue">Revenue</a></li>
								<li><a target="_blank" href="https://docs.leakypaywall.com/category/64-how-to-faqs">FAQ</a></li>
								<li><a target="_blank" href="https://docs.leakypaywall.com/category/250-troubleshooting">Troubleshooting</a></li>
								<li><a target="_blank" href="https://docs.leakypaywall.com/category/249-developers">Developers</a></li>

							</ul>

						</div>
					<?php
					} ?>

				</div> <!-- sidebar -->
			</div> <!-- wrap -->

		<?php
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	public function output_tabs($current_tab)
	{

		if (!in_array($current_tab, $this->get_settings_tabs(), true)) {
			return;
		}

		$all_tabs = $this->get_settings_tabs();

		?>
			<h2 class="nav-tab-wrapper" style="margin-bottom: 10px;">

				<?php foreach ($all_tabs as $tab) {

					$class = $tab == $current_tab ? 'nav-tab-active' : '';
					$admin_url = 'general' == $tab ? admin_url('admin.php?page=leaky-paywall-settings') : admin_url('admin.php?page=leaky-paywall-settings&tab=' . $tab);

				?>
					<a href="<?php echo esc_url($admin_url); ?>" class="nav-tab <?php echo esc_attr($class); ?>"><?php echo esc_html(ucfirst($tab)); ?></a>
				<?php
				} ?>

			</h2>
		<?php

	}

	public function output_sections_nav($current_tab, $sections, $current_section)
	{

		if ($current_tab == 'general' || !$current_tab) {
			$admin_url = admin_url('admin.php?page=leaky-paywall-settings');
		} else {
			$admin_url = admin_url('admin.php?page=leaky-paywall-settings&tab=' . $current_tab);
		}

		?>

			<div class="wp-clearfix">
				<ul class="subsubsub leaky-paywall-settings-sub-nav">

					<?php
					if (!empty($sections)) {

						// alphabetize sections, except for first item
						$first_item = array_shift($sections);
						sort($sections);
						array_unshift($sections, $first_item);

						$i = 1;
						foreach ($sections as $section) {

							$class = $section == $current_section ? 'current' : '';

					?>
							<li>
								<a class="<?php echo esc_attr($class); ?>" href="<?php echo esc_url($admin_url); ?>&section=<?php echo esc_attr($section); ?>"><?php echo esc_html(ucwords(str_replace('_', ' ', $section))); ?></a>

								<?php if (count($sections) != $i) {
									echo '|';
								}
								?>
							</li>
					<?php
							$i++;
						}
					}

					?>

				</ul>

			</div>



			<?php
		}

		public function output_settings_fields($current_tab, $current_section)
		{

			switch ($current_tab) {
				case 'general':
					$this->output_general_settings($current_section);
					break;
				case 'restrictions':
					$this->output_restrictions_settings($current_section);
					break;
				case 'subscriptions':
					$this->output_subscriptions_settings($current_section);
					break;
				case 'payments':
					$this->output_payments_settings($current_section);
					break;
				case 'emails':
					$this->output_emails_settings($current_section);
					break;
				case 'licenses':
					$this->output_licenses_settings($current_section);
					break;
				case 'help':
					$this->output_help_settings($current_section);
					break;
				default:
					// do nothing
					break;
			}

			// allow other extensions to hook in here
			do_action('leaky_paywall_output_settings_fields', $current_tab, $current_section);

			wp_nonce_field('leaky_paywall_update_settings_nonce', 'leaky_paywall_update_settings_nonce_field');

			$hide_submit_tabs = apply_filters('leaky_paywall_hide_submit_tabs', array('licenses', 'help'));

			if (!in_array($current_tab, $hide_submit_tabs)) {
			?>
				<p class="submit">
					<input class="button-primary" type="submit" name="update_leaky_paywall_settings" value="<?php esc_attr_e('Save Settings', 'leaky-paywall'); ?>" />
				</p>
				<?php
			}
		}

		public function output_general_settings($current_section)
		{

			$settings = $this->get_settings();

			if ($current_section == 'general') :

				do_action('leaky_paywall_before_general_settings');

				if (is_multisite_premium() && is_super_admin()) { ?>

					<h2><?php esc_html_e('Site Wide Options', 'leaky-paywall'); ?></h2>

					<table id="leaky_paywalll_multisite_settings" class="leaky-paywall-table">
						<tr>
							<th rowspan="1"> <?php esc_html_e('Enable Settings Site Wide?', 'leaky-paywall'); ?></th>
							<td>
							<td><input type="checkbox" id="site_wide_enabled" name="site_wide_enabled" <?php checked($this->is_site_wide_enabled()); ?> /></td>
							</td>
						</tr>
					</table>

				<?php } ?>

				<h2><?php esc_html_e('General Settings', 'leaky-paywall'); ?></h2>

				<table id="leaky_paywall_administrator_options" class="form-table leaky-paywall-settings-table">

					<tr>
						<th><?php esc_html_e('Subscribe or Login Message', 'leaky-paywall'); ?></th>
						<td>
							<textarea id="subscribe_login_message" class="large-text" name="subscribe_login_message" cols="50" rows="10"><?php echo wp_kses(stripslashes($settings['subscribe_login_message']), $this->allowed_html()); ?></textarea>
							<p class="description">
								<?php esc_html_e('Available replacement variables: {{SUBSCRIBE_URL}}  {{LOGIN_URL}}', 'leaky-paywall'); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th><?php esc_html_e('Upgrade Message', 'leaky-paywall'); ?></th>
						<td>
							<textarea id="subscribe_upgrade_message" class="large-text" name="subscribe_upgrade_message" cols="50" rows="10"><?php echo wp_kses(stripslashes($settings['subscribe_upgrade_message']), $this->allowed_html()); ?></textarea>
							<p class="description">
								<?php esc_html_e('Available replacement variables: {{SUBSCRIBE_URL}}', 'leaky-paywall'); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th><?php esc_html_e('Account Upgrade Prompt', 'leaky-paywall'); ?></th>
						<td>
							<p>
								<input type="checkbox" id="enable_account_upgrade_prompt" name="enable_account_upgrade_prompt" <?php checked('on', $settings['enable_account_upgrade_prompt']); ?> />
								<label for="enable_account_upgrade_prompt"><?php esc_html_e('Show an upgrade prompt to free subscribers on their account page', 'leaky-paywall'); ?></label>
							</p>
							<div class="account-upgrade-prompt-fields <?php echo 'on' === $settings['enable_account_upgrade_prompt'] ? '' : 'hide-setting'; ?>">
							<p>
								<label for="account_upgrade_prompt_heading"><?php esc_html_e('Heading', 'leaky-paywall'); ?></label><br />
								<input type="text" id="account_upgrade_prompt_heading" class="regular-text" name="account_upgrade_prompt_heading" value="<?php echo esc_attr(leaky_paywall_get_upgrade_prompt_text('heading')); ?>" />
							</p>
							<p>
								<label for="account_upgrade_prompt_description"><?php esc_html_e('Description', 'leaky-paywall'); ?></label><br />
								<input type="text" id="account_upgrade_prompt_description" class="large-text" name="account_upgrade_prompt_description" value="<?php echo esc_attr(leaky_paywall_get_upgrade_prompt_text('description')); ?>" />
							</p>
							<p>
								<label for="account_upgrade_prompt_button_text"><?php esc_html_e('Button', 'leaky-paywall'); ?></label><br />
								<input type="text" id="account_upgrade_prompt_button_text" class="regular-text" name="account_upgrade_prompt_button_text" value="<?php echo esc_attr(leaky_paywall_get_upgrade_prompt_text('button_text')); ?>" />
							</p>
							<p class="description">
								<?php esc_html_e('Shown to free subscribers on their account page, and only when you have a paid level they can buy. Clear a field to go back to the default wording.', 'leaky-paywall'); ?>
							</p>
							</div>
						</td>
					</tr>

					<tr>
						<th><?php esc_html_e('CSS Style', 'leaky-paywall'); ?></th>
						<td>
							<select id='css_style' name='css_style'>
								<option value='default' <?php selected('default', $settings['css_style']); ?>><?php esc_html_e('Default', 'leaky-paywall'); ?></option>
								<option value='none' <?php selected('none', $settings['css_style']); ?>><?php esc_html_e('None', 'leaky-paywall'); ?></option>
							</select>
						</td>
					</tr>

					<tr class="general-options">
						<th><?php esc_html_e('User Account Creation', 'leaky-paywall'); ?></th>
						<td><input type="checkbox" id="remove_username_field" name="remove_username_field" <?php checked('on', $settings['remove_username_field']); ?> /> <?php esc_html_e('Remove the username field during registration and use their email address to generate an account username', 'leaky-paywall'); ?></td>
					</tr>

					<tr class="general-options">
						<th><?php esc_html_e('User Account Deletion', 'leaky-paywall'); ?></th>
						<td><input type="checkbox" id="enable_user_delete_account" name="enable_user_delete_account" <?php checked('on', $settings['enable_user_delete_account']); ?> /> <?php esc_html_e('Allow users to delete their account from the My Profile page', 'leaky-paywall'); ?></td>
					</tr>

					<tr class="general-options">
						<th><?php esc_html_e('Expiration Dates', 'leaky-paywall'); ?></th>
						<td><input type="checkbox" id="add_expiration_dates" name="add_expiration_dates" <?php checked('on', $settings['add_expiration_dates']); ?> /> <?php esc_html_e('If a current subscriber renews/changes their subscription level, add additional time to their current expiration date. If unchecked, their new expiration date will be calculated from the date of subscription level renewal/change.', 'leaky-paywall'); ?></td>
					</tr>

					<tr class="general-options">
						<th><?php esc_html_e('WP REST API', 'leaky-paywall'); ?></th>
						<td><input type="checkbox" id="enable_rest_api" name="enable_rest_api" <?php checked('on', $settings['enable_rest_api']); ?> /> <?php esc_html_e('Enable the WP REST API for Leaky Paywall and add subscriber data to the User endpoint.', 'leaky-paywall'); ?></td>
					</tr>

					<tr class="general-options">
						<th><?php esc_html_e('AI Assistants', 'leaky-paywall'); ?></th>
						<td>
							<input type="checkbox" id="enable_ai_abilities" name="enable_ai_abilities" <?php checked('on', $settings['enable_ai_abilities']); ?> /> <?php esc_html_e('Allow AI assistants to look up subscribers and subscription levels (read-only).', 'leaky-paywall'); ?>
							<p class="description"><?php esc_html_e('Makes Leaky Paywall\'s abilities available to AI assistants connected to this site through the WordPress Abilities API, for example over MCP. Only administrators who can manage Leaky Paywall can use them. Subscriber names, emails and payment details they look up are sent to the assistant\'s AI provider. Requires WordPress 6.9 or later.', 'leaky-paywall'); ?></p>
						</td>
					</tr>

					<tr class="general-options">
						<th><?php esc_html_e('Terms and Conditions', 'leaky-paywall'); ?></th>
						<td>
							<input type="checkbox" id="enable_terms_and_conditions" name="enable_terms_and_conditions" <?php checked('on', $settings['enable_terms_and_conditions']); ?> /> <?php esc_html_e('Require subscribers to agree to your terms and conditions during registration.', 'leaky-paywall'); ?>

							<div style="margin-top: 10px;">
								<label for="terms_and_conditions_text"><?php esc_html_e('Checkbox Text', 'leaky-paywall'); ?></label><br>
								<input type="text" id="terms_and_conditions_text" name="terms_and_conditions_text" class="regular-text" value="<?php echo esc_attr($settings['terms_and_conditions_text']); ?>" />
								<p class="description"><?php esc_html_e('Wrap text in square brackets to create a link to the terms page. Example: I agree to the [terms and conditions]', 'leaky-paywall'); ?></p>
							</div>

							<div style="margin-top: 10px;">
								<label for="page_for_terms"><?php esc_html_e('Terms Page', 'leaky-paywall'); ?></label><br>
								<?php
								wp_dropdown_pages(
									array(
										'name'              => 'page_for_terms',
										'echo'              => 1,
										'show_option_none'  => esc_attr__('&mdash; Select &mdash;', 'leaky-paywall'),
										'option_none_value' => '0',
										'selected'          => esc_attr($settings['page_for_terms']),
									)
								);
								?>
							</div>
						</td>
					</tr>


				</table>

				<?php do_action('leaky_paywall_after_general_settings'); ?>
				<?php do_action('leaky_paywall_settings_form', $settings); // here for backwards compatibility.
				?>

			<?php endif; // general


			if ($current_section == 'pages') :

			?>
				<table id="leaky_paywall_administrator_options" class="form-table leaky-paywall-settings-table">

					<tr>
						<th><?php esc_html_e('Page for Log In', 'leaky-paywall'); ?></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'     => 'page_for_login',
									'echo'     => 1,
									'show_option_none' => esc_attr__('&mdash; Select &mdash;', 'leaky-paywall'),
									'option_none_value' => '0',
									'selected' => esc_attr($settings['page_for_login']),
								)
							);
							?>
							<p class="description">
								<?php
								/* Translators: %s - shortcode for Leaky Paywall login form */
								printf(esc_attr__('Add this shortcode to your Log In page: %s. This page cannot be restricted.', 'leaky-paywall'), '[leaky_paywall_login]');
								?>
							</p>
						</td>
					</tr>

					<tr>
						<th><?php esc_html_e('Page for Subscribe Cards', 'leaky-paywall'); ?></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'     => 'page_for_subscription',
									'echo'     => 1,
									'show_option_none' => esc_attr__('&mdash; Select &mdash;', 'leaky-paywall'),
									'option_none_value' => '0',
									'selected' => esc_attr($settings['page_for_subscription']),
								)
							);
							?>
							<p class="description">
								<?php
								/* Translators: %s - shortcode for Leaky Paywall subscription cards */
								printf(esc_attr__('Add this shortcode to your Subscription page: %s. This page cannot be restricted.', 'leaky-paywall'), '[leaky_paywall_subscription]');
								?>
							</p>
						</td>
					</tr>

					<tr>
						<th><?php esc_html_e('Page for Register Form', 'leaky-paywall'); ?></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'     => 'page_for_register',
									'echo'     => 1,
									'show_option_none' => esc_attr__('&mdash; Select &mdash;', 'leaky-paywall'),
									'option_none_value' => '0',
									'selected' => esc_attr($settings['page_for_register']),
								)
							);
							?>
							<p class="description">
								<?php
								/* Translators: %s - shortcode for Leaky Paywall registration form */
								printf(esc_attr__('Add this shortcode to your register page: %s. This page cannot be restricted.', 'leaky-paywall'), '[leaky_paywall_register_form]');
								?>
							</p>
						</td>
					</tr>

					<tr>
						<th><?php esc_html_e('Page for Profile', 'leaky-paywall'); ?></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'     => 'page_for_profile',
									'echo'     => 1,
									'show_option_none' => esc_attr__('&mdash; Select &mdash;', 'leaky-paywall'),
									'option_none_value' => '0',
									'selected' => esc_attr($settings['page_for_profile']),
								)
							);
							?>
							<p class="description">
								<?php
								/* Translators: %s - shortcode for Leaky Paywall profile */
								printf(esc_attr__('Add this shortcode to your Profile page: %s. This page displays the account information for subscribers.  This page cannot be restricted.', 'leaky-paywall'), '[leaky_paywall_profile]');
								?>
							</p>
						</td>
					</tr>

					<tr>
						<th><?php esc_html_e('Confirmation Page', 'leaky-paywall'); ?></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'     => 'page_for_after_subscribe',
									'echo'     => 1,
									'show_option_none' => esc_attr__('&mdash; Select &mdash;', 'leaky-paywall'),
									'option_none_value' => '0',
									'selected' => esc_attr($settings['page_for_after_subscribe']),
								)
							);
							?>
							<p class="description"><?php esc_html_e('Page a subscriber is redirected to after they subscribe.  This page cannot be restricted.', 'leaky-paywall'); ?></p>
						</td>
					</tr>

				</table>

			<?php endif; ?>

			<?php if ($current_section == 'insights') : ?>

				<h2><?php esc_html_e('Subscriber Insights', 'leaky-paywall'); ?></h2>
				<p><?php esc_html_e('Connect to Subscriber Insights to track subscriber lifecycle events, content engagement, and payment activity.', 'leaky-paywall'); ?></p>

				<table id="leaky_paywall_insights_settings" class="form-table leaky-paywall-settings-table">
					<tr>
						<th><?php esc_html_e('API Endpoint', 'leaky-paywall'); ?></th>
						<td>
							<code><?php echo esc_html(apply_filters('leaky_paywall_insights_api_url', 'https://insights.leakypaywall.com')); ?></code>
						</td>
					</tr>
					<tr>
						<th><label for="insights_api_key"><?php esc_html_e('API Key', 'leaky-paywall'); ?></label></th>
						<td>
							<input type="text" id="insights_api_key" name="insights_api_key" value="<?php echo esc_attr($settings['insights_api_key']); ?>" class="regular-text" />
							<p class="description"><?php printf(
								/* translators: 1: opening link tag, 2: closing link tag */
								esc_html__('Your publication API key from Leaky Paywall Insights. %1$sDon\'t have one? Get started at insights.leakypaywall.com%2$s', 'leaky-paywall'), '<a href="https://insights.leakypaywall.com" target="_blank">', '</a>'); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="insights_enable_utm_capture"><?php esc_html_e('UTM Capture', 'leaky-paywall'); ?></label></th>
						<td>
							<label>
								<input type="checkbox" id="insights_enable_utm_capture" name="insights_enable_utm_capture" value="on" <?php checked('on', $settings['insights_enable_utm_capture']); ?> />
								<?php esc_html_e('Capture UTM parameters from visitor URLs and include them with subscription events', 'leaky-paywall'); ?>
							</label>
							<p class="description"><?php esc_html_e('When enabled, a small JavaScript snippet will store UTM parameters (utm_source, utm_medium, etc.) in a 30-day cookie. These are sent to Insights when a subscriber converts.', 'leaky-paywall'); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e('Connection', 'leaky-paywall'); ?></th>
						<td>
							<button type="button" id="lp-test-insights-connection" class="button button-secondary" <?php echo empty($settings['insights_api_key']) ? 'disabled' : ''; ?>>
								<?php esc_html_e('Test Connection', 'leaky-paywall'); ?>
							</button>
							<span id="lp-insights-connection-result"></span>
							<?php wp_nonce_field('lp_test_insights', 'lp_test_insights_nonce'); ?>
						</td>
					</tr>
				</table>

				<script>
				(function($) {
					$('#lp-test-insights-connection').on('click', function() {
						var $btn = $(this);
						var $result = $('#lp-insights-connection-result');

						$btn.prop('disabled', true);
						$result.html('<span style="color:#888;"><?php echo esc_js(__('Testing...', 'leaky-paywall')); ?></span>');

						$.post(ajaxurl, {
							action: 'lp_test_insights_connection',
							nonce: $('#lp_test_insights_nonce').val()
						}, function(response) {
							$btn.prop('disabled', false);
							if (response.type === 'success') {
								$result.html('<span style="color:#38A65B;font-weight:500;">' + response.message + '</span>');
							} else {
								$result.html('<span style="color:#D63638;font-weight:500;">' + response.message + '</span>');
							}
						}).fail(function() {
							$btn.prop('disabled', false);
							$result.html('<span style="color:#D63638;font-weight:500;"><?php echo esc_js(__('Request failed.', 'leaky-paywall')); ?></span>');
						});
					});

					$('#insights_api_key').on('input', function() {
						$('#lp-test-insights-connection').prop('disabled', !$(this).val().trim());
					});
				})(jQuery);
				</script>

			<?php endif; ?>


		<?php

		}

		public function output_restrictions_settings($current_section)
		{

			$settings = $this->get_settings();

		?>

			<h2><?php esc_html_e('Content Restrictions', 'leaky-paywall'); ?></h2>

			<p>Use the settings below to set your content restrictions. You can also set individual post restrictions with the <a target="_blank" href="https://docs.leakypaywall.com/article/43-how-to-restrict-individual-articles-visibility-setting">visibility settings</a>.</p>

			<table id="leaky_paywall_default_restriction_options" class="form-table">

				<tr class="restriction-options">
					<th><?php esc_html_e('Limited Article Cookie Expiration', 'leaky-paywall'); ?></th>
					<td>
						<input type="number" id="cookie_expiration" class="small-text" name="cookie_expiration" value="<?php echo esc_attr($settings['cookie_expiration']); ?>" />
						<select id="cookie_expiration_interval" name="cookie_expiration_interval">
							<option value="hour" <?php selected('hour', $settings['cookie_expiration_interval']); ?>><?php esc_html_e('Hour(s)', 'leaky-paywall'); ?></option>
							<option value="day" <?php selected('day', $settings['cookie_expiration_interval']); ?>><?php esc_html_e('Day(s)', 'leaky-paywall'); ?></option>
							<option value="week" <?php selected('week', $settings['cookie_expiration_interval']); ?>><?php esc_html_e('Week(s)', 'leaky-paywall'); ?></option>
							<option value="month" <?php selected('month', $settings['cookie_expiration_interval']); ?>><?php esc_html_e('Month(s)', 'leaky-paywall'); ?></option>
							<option value="year" <?php selected('year', $settings['cookie_expiration_interval']); ?>><?php esc_html_e('Year(s)', 'leaky-paywall'); ?></option>
						</select>
						<p class="description"><?php esc_html_e('Choose length of time when a visitor can once again read your articles/posts (up to the # of articles allowed).', 'leaky-paywall'); ?></p>
					</td>
				</tr>

				<?php
				if (ACTIVE_ISSUEM) {
				?>
					<tr class="restriction-options ">
						<th><?php esc_html_e('IssueM PDF Downloads', 'leaky-paywall'); ?></th>
						<td><input type="checkbox" id="restrict_pdf_downloads" name="restrict_pdf_downloads" <?php checked('on', $settings['restrict_pdf_downloads']); ?> /> <?php esc_html_e('Restrict PDF issue downloads to active Leaky Paywall subscribers.', 'leaky-paywall'); ?></td>
					</tr>
				<?php
				}
				?>



				<tr class="restriction-options">
					<th>
						<label for="restriction-post-type-' . $row_key . '"><?php esc_html_e('Restrictions', 'leaky-paywall'); ?></label>
					</th>
					<td id="issuem-leaky-paywall-restriction-rows">

						<table>
							<tr>
								<th>Post Type</th>
								<th>Taxonomy <span style="font-weight: normal; font-size: 11px; color: #999;"> Category,tag,etc.</span></th>
								<th>Number Allowed</th>
								<th class="narrow-cell">&nbsp;</th>
							</tr>

							<?php
							$last_key = -1;
							if (!empty($settings['restrictions']['post_types'])) {

								foreach ($settings['restrictions']['post_types'] as $key => $restriction) {

									if (!is_numeric($key)) {
										continue;
									}

									build_leaky_paywall_default_restriction_row($restriction, $key);

									$last_key = $key;
								}
							}
							?>
						</table>
					</td>
				</tr>



				<tr class="restriction-options">
					<th>&nbsp;</th>
					<td style="padding-top: 0;">
						<script type="text/javascript" charset="utf-8">
							var leaky_paywall_restriction_row_key = <?php echo esc_attr($last_key); ?>;
						</script>

						<p>
							<input class="button-secondary" id="add-restriction-row" class="add-new-issuem-leaky-paywall-restriction-row" type="submit" name="add_leaky_paywall_restriction_row" value="<?php esc_attr_e('+ Add Restricted Content', 'leaky-paywall'); ?>" />
						</p>
						<p class="description"><?php esc_html_e('By default all content is allowed.', 'leaky-paywall'); ?> <?php esc_html_e('Restrictions processed from top to bottom.', 'leaky-paywall'); ?></p>
					</td>
				</tr>

				<tr class="restriction-options">
					<th><?php esc_html_e('Combined Restrictions', 'leaky-paywall'); ?></th>
					<td><input type="checkbox" id="enable_combined_restrictions" name="enable_combined_restrictions" <?php checked('on', $settings['enable_combined_restrictions']); ?> /> <?php esc_html_e('Use a single value for total number allowed regardless of content type or taxonomy. This uses the Post Type and Taxonomy settings from the Restrictions settings above.', 'leaky-paywall'); ?></td>
				</tr>

				<tr class="restriction-options combined-restrictions-total-allowed <?php echo 'on' !== $settings['enable_combined_restrictions'] ? 'hide-setting' : ''; ?>">
					<th><?php esc_html_e('Combined Restrictions Total Allowed', 'leaky-paywall'); ?></th>
					<td>
						<input type="number" min="0" id="combined_restrictions_total_allowed" class="small-text" name="combined_restrictions_total_allowed" value="<?php echo esc_attr($settings['combined_restrictions_total_allowed']); ?>" />
						<p class="description"><?php esc_html_e('If combined restrictions is enabled, the total amount of content items allowed before content is restricted.', 'leaky-paywall'); ?></p>
					</td>
				</tr>

				<tr class="restriction-options">
					<th><?php esc_html_e('Restriction Method', 'leaky-paywall'); ?></th>
					<td>
						<?php
						$restriction_method  = leaky_paywall_get_restriction_mode();
						$restriction_methods = array(
							'automatic' => array(
								__( 'Automatic (recommended)', 'leaky-paywall' ),
								__( 'Hard-paywalled posts are restricted on the server, so their full text never reaches the page source. Metered posts are checked in the browser, so the meter works with page caching.', 'leaky-paywall' ),
							),
							'js'        => array(
								__( 'JavaScript', 'leaky-paywall' ),
								__( 'Every restricted post is checked in the browser. Works with page caching, but the full text of every post is in the page source.', 'leaky-paywall' ),
							),
							'server'    => array(
								__( 'Server', 'leaky-paywall' ),
								__( 'Every restricted post is checked on the server, so its full text never reaches the page source. Not suited to page caching: a cached page can show the paywall to subscribers or the full post to visitors.', 'leaky-paywall' ),
							),
						);

						foreach ( $restriction_methods as $value => $method ) {
							?>
							<p>
								<label>
									<input type="radio" name="restriction_method" value="<?php echo esc_attr( $value ); ?>" <?php checked( $restriction_method, $value ); ?> />
									<strong><?php echo esc_html( $method[0] ); ?></strong>
								</label>
								<br><span class="description"><?php echo esc_html( $method[1] ); ?></span>
							</p>
							<?php
						}

						?>
						<p class="description">
							<?php esc_html_e( 'Note: a post restricted on the server shows search engines and AI crawlers only its teaser, the same as a visitor without access. To let search engines index the full text, turn on Search Engine Bot Bypass below. AI crawlers are not let through. With JavaScript, crawlers can read the full text in the page source.', 'leaky-paywall' ); ?>
						</p>
						<?php

						if ( $this->check_for_caching() && 'server' === $restriction_method ) {
						?>
							<div class="notice-info notice">
								<p><strong><?php esc_html_e('Your subscription message might not be showing.', 'leaky-paywall'); ?></strong></p>
								<p><?php esc_html_e('We noticed your site might use caching. We recommend the Automatic restriction method so your paywall displays correctly.', 'leaky-paywall'); ?><br> <a target="_blank" href="https://docs.leakypaywall.com/article/72-caching-with-leaky-paywall-i-e-wp-engine"><?php esc_html_e('Please see our usage guide here.', 'leaky-paywall'); ?></a></p>
							</div>
						<?php
						}
						?>
					</td>
				</tr>

				<tr class="restriction-options-post-container <?php echo 'server' === leaky_paywall_get_restriction_mode() ? 'hide-setting' : ''; ?>">
					<th><?php esc_html_e('JavaScript Restrictions Post Container', 'leaky-paywall'); ?></th>
					<td>
						<input type="text" id="js_restrictions_post_container" class="large-text" name="js_restrictions_post_container" value="<?php echo esc_attr($settings['js_restrictions_post_container']); ?>" />
						<p class="description"><?php esc_html_e('CSS selector of the container that contains the content on a post and custom post type.', 'leaky-paywall'); ?></p>
					</td>
				</tr>

				<tr class="restriction-options-page-container <?php echo 'server' === leaky_paywall_get_restriction_mode() ? 'hide-setting' : ''; ?>">
					<th><?php esc_html_e('JavaScript Restrictions Page Container', 'leaky-paywall'); ?></th>
					<td>
						<input type="text" id="js_restrictions_page_container" class="large-text" name="js_restrictions_page_container" value="<?php echo esc_attr($settings['js_restrictions_page_container']); ?>" />
						<p class="description"><?php esc_html_e('CSS selector of the container that contains the content on a page.', 'leaky-paywall'); ?></p>
					</td>
				</tr>

				<tr class="restriction-options-lead-in-elements">
					<th><?php esc_html_e('Lead In Elements', 'leaky-paywall'); ?></th>
					<td>
						<input type="number" id="lead_in_elements" class="small-text" name="lead_in_elements" min="0" value="<?php echo esc_attr($settings['lead_in_elements']); ?>">
						<p class="description">
							<?php esc_html_e('Number of paragraphs, headings, images or other content blocks to show before the subscribe nag, counted wherever they sit in the layout. Set to 0 to show only the nag.', 'leaky-paywall'); ?>
						</p>
					</td>
				</tr>

				<tr class="restriction-options">
					<th><?php esc_html_e('Bypass Restrictions', 'leaky-paywall'); ?></th>
					<td>
						<?php
						$roles = get_editable_roles();

						foreach ($roles as $name => $role) {
						?>
							<input type="checkbox" name="bypass_paywall_restrictions[]" <?php echo in_array($name, $settings['bypass_paywall_restrictions'], true) ? 'checked' : ''; ?> <?php echo 'administrator' === $name ? 'disabled' : ''; ?> value="<?php echo esc_attr($name); ?>"> <?php echo esc_html(ucfirst(str_replace('_', ' ', $name))); ?>&nbsp; &nbsp;
						<?php
						}
						?>

						<p class="description">
							<?php esc_html_e('Allow the selected user roles to always bypass the paywall. Administrators can always bypass the paywall.', 'leaky-paywall'); ?>
						</p>
					</td>
				</tr>

				<tr class="restriction-options">
					<th><?php esc_html_e( 'Search Engine Bot Bypass', 'leaky-paywall' ); ?></th>
					<td>
						<input type="checkbox" id="search_engine_bot_bypass" name="search_engine_bot_bypass" <?php checked( 'on', $settings['search_engine_bot_bypass'] ); ?> />
						<?php esc_html_e( 'Allow search engine bots (Google, Bing, etc.) to bypass the paywall so content can be indexed.', 'leaky-paywall' ); ?>
						<p class="description"><?php esc_html_e( 'This includes Google AI Overviews.', 'leaky-paywall' ); ?></p>
					</td>
				</tr>

				<tr class="restriction-options">
					<th><?php esc_html_e( 'Paywall Schema Markup', 'leaky-paywall' ); ?></th>
					<td>
						<input type="checkbox" id="paywall_schema_markup" name="paywall_schema_markup" <?php checked( 'on', $settings['paywall_schema_markup'] ); ?> />
						<?php esc_html_e( 'Add structured data (JSON-LD) to restricted pages so search engines identify content as paywalled.', 'leaky-paywall' ); ?>
						<p class="description"><?php printf( /* translators: %s: the structured data property, as code */ esc_html__( 'Outputs %s per Google\'s paywalled content guidelines.', 'leaky-paywall' ), '<code>isAccessibleForFree: false</code>' ); ?></p>
					</td>
				</tr>

				<tr class="restriction-exceptions">
					<th><?php esc_html_e('Restriction Exceptions', 'leaky-paywall'); ?></th>
					<td>
						<table>
							<tr>
								<td><label for="post_category_exceptions"><?php esc_html_e('Post Categories', 'leaky-paywall'); ?></label></td>
								<td style="width: 80%;"><input type="text" class="large-text" name="post_category_exceptions" value="<?php echo esc_attr($settings['post_category_exceptions']); ?>"></td>
							</tr>
							<tr>
								<td><label for="post_tag_exceptions"><?php esc_html_e('Post Tags', 'leaky-paywall'); ?></label></td>
								<td style="width: 80%;"><input type="text" class="large-text" name="post_tag_exceptions" value="<?php echo esc_attr($settings['post_tag_exceptions']); ?>"></td>
							</tr>
						</table>

						<p class="description"><?php esc_html_e('Enter a comma separated list of category and/or tag IDs that should not be restricted.', 'leaky-paywall'); ?></p>
					</td>
				</tr>

			</table>

		<?php

		}

		public function output_subscriptions_settings($current_section)
		{
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.

			if ($current_section != 'general') {
				return;
			}

			$settings = $this->get_settings();

			do_action('leaky_paywall_before_subscriptions_settings'); ?>

			<?php

			if (isset($_GET['level_id'])) {

				$current_level = get_leaky_paywall_subscription_level(absint($_GET['level_id']));

			?>
				<h2><?php echo esc_html($current_level['label']); ?> <a href="<?php echo esc_url(admin_url()); ?>admin.php?page=leaky-paywall-settings&tab=subscriptions">⤴</a><br><span style="color: #aaa; font-size: 14px; font-weight: normal;">ID: <?php echo absint($_GET['level_id']); ?></span></h2>
			<?php
			} else {
			?>
				<h2><?php esc_html_e('Subscription Levels', 'leaky-paywall'); ?></h2>
			<?php
			}
			?>

			<div id="leaky_paywall_subscription_level_options">

				<table id="leaky_paywall_subscription_level_options_table" class="leaky-paywall-table subscription-options form-table">

					<tr>
						<td id="issuem-leaky-paywall-subscription-level-rows" colspan="2">
							<?php

							$last_key = -1;
							if (!empty($settings['levels'])) {

								$deleted = array();

								if (!isset($_GET['level_id'])) {
									echo '<table class="wp-list-table widefat striped" style="margin-bottom: 20px"><thead><tr><td>ID</td><td>Name</td><td>Price</td><td>Duration</td><td>Payment Type</td><td>Direct Link</td></tr></thead>';
								}

								foreach ($settings['levels'] as $key => $level) {

									if (!is_numeric($key)) {
										continue;
									}

									if (isset($level['deleted']) && 1 == $level['deleted']) {
										$deleted[] = true;
										continue;
									}


									if (isset($_GET['level_id'])) {

										if ($key != $_GET['level_id']) {
											continue;
										}


										// phpcs:ignore
										echo build_leaky_paywall_subscription_levels_row($level, $key);
									} else {
										// phpcs:ignore
										echo build_leaky_paywall_subscription_levels_row_summary($level, $key);
									}

									$last_key = $key;
								}

								if (!isset($_GET['level_id'])) {
									echo '</table>';
								}

								// if we have levels but they have all been deleted, add one level.
								if (count($deleted) === count($settings['levels'])) {

									// set the default key to one more than they last key value.
									$default_key = count($settings['levels']);

									// phpcs:ignore
									echo build_leaky_paywall_subscription_levels_row('', $default_key);
								}
							}
							?>
						</td>
					</tr>

				</table>

				<?php do_action('leaky_paywall_after_subscription_levels', $last_key); ?>

				<?php if ( ! isset( $_GET['level_id'] ) && ! class_exists( 'Leaky_Paywall_Multiple_Levels' ) ) : ?>
					<script type="text/javascript">
						var leaky_paywall_subscription_levels_row_key = <?php echo (int) $last_key; ?>;
					</script>
					<p id="add-subscription-row-wrap">
						<input class="button-secondary" id="add-subscription-row" type="submit"
							name="add_leaky_paywall_row"
							value="<?php esc_attr_e( 'Add New Level', 'leaky-paywall' ); ?>" />
					</p>
				<?php endif; ?>

				<?php

				if ( ! is_plugin_active( 'leaky-paywall-recurring-payments/leaky-paywall-recurring-payments.php' ) ) {
					$this->output_pro_upgrade_modal();
				}

				?>

			</div>

			<?php do_action('leaky_paywall_after_subscriptions_settings'); ?>

		<?php
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		public function output_pro_upgrade_modal() {
			?>
			<div id="lp-pro-modal-overlay" class="lp-pro-modal-overlay" style="display:none;">
				<div class="lp-pro-modal">
					<button type="button" class="lp-pro-modal__close" aria-label="<?php esc_attr_e( 'Close', 'leaky-paywall' ); ?>">&times;</button>
					<h2><?php esc_html_e('Go Pro. Get everything.', 'leaky-paywall' ); ?></h2>
					<p><?php esc_html_e('Recurring payments are just the start. Pro gives you the full platform — every extension, every integration, and personal support from our team.
', 'leaky-paywall' ); ?></p>
					<ul>
						<li><?php esc_html_e('50+ extensions: corporate subs, ad-free plans, gift subs, group access, and more', 'leaky-paywall' ); ?></li>
						<li><?php esc_html_e('Subscriber insights: identify free readers ready for a promo, catch subscribers at risk of churn, drill into individual behavior, and more', 'leaky-paywall' ); ?></li>
						<li><?php esc_html_e('CRM and circulation integrations: Mailchimp, HubSpot, Kit, Simplecirc, Omeda, Darwin CX, and more', 'leaky-paywall' ); ?></li>
						<li><?php esc_html_e('1-on-1 onboarding and ongoing support', 'leaky-paywall' ); ?></li>
					</ul>
					<a class="button button-primary button-hero" target="_blank" href="https://leakypaywall.com/upgrade-to-leaky-paywall-pro/?utm_medium=plugin&utm_source=recurring_modal&utm_campaign=settings"><?php esc_html_e( 'Upgrade to Pro', 'leaky-paywall' ); ?></a>
				</div>
			</div>
			<script>
			(function(){
				document.addEventListener('click', function(e){
					var trigger = e.target.closest('.lp-pro-feature-toggle, .lp-pro-feature-link, .lp-pro-badge');
					if ( trigger ) {
						e.preventDefault();
						document.getElementById('lp-pro-modal-overlay').style.display = 'flex';
					}
				});
				var overlay = document.getElementById('lp-pro-modal-overlay');
				if ( overlay ) {
					overlay.addEventListener('click', function(e){
						if ( e.target === overlay ) overlay.style.display = 'none';
					});
					overlay.querySelector('.lp-pro-modal__close').addEventListener('click', function(){
						overlay.style.display = 'none';
					});
				}
			})();
			</script>
			<?php
		}

		/**
		 * Whether to show the PayPal Standard settings fields.
		 *
		 * The gateway being unchecked is not a reason to hide them. A site that
		 * still has PayPal subscribers needs to reach the email address, because
		 * the IPN self-validation fallback matches against it, and a site that
		 * has unchecked the gateway has no other route back to these fields.
		 *
		 * @param array $settings Leaky Paywall settings.
		 * @return bool
		 */
		private function should_show_paypal_settings($settings)
		{

			if (in_array('paypal_standard', $settings['payment_gateway'], true) || in_array('paypal-standard', $settings['payment_gateway'], true)) {
				return true;
			}

			// Any site that ever configured PayPal has this saved.
			if (!empty($settings['paypal_live_email']) || !empty($settings['paypal_sand_email'])) {
				return true;
			}

			$count = get_transient('leaky_paywall_paypal_subscriber_count');

			if (false === $count) {
				$count = leaky_paywall_count_subscribers_by_gateway(array('paypal_standard', 'paypal-standard'));
				set_transient('leaky_paywall_paypal_subscriber_count', $count, HOUR_IN_SECONDS);
			}

			return $count > 0;
		}

		/**
		 * Report what unchecking a gateway did, and just as importantly what it
		 * did not do. Publishers read the checkbox as "stop offering this" and
		 * are then surprised when they think existing subscriptions broke, which
		 * is the confusion this notice exists to prevent.
		 */
		private function output_gateway_removed_notice()
		{

			$notice = get_transient('leaky_paywall_gateway_removed_notice_' . get_current_user_id());

			if (empty($notice) || !is_array($notice)) {
				return;
			}

			delete_transient('leaky_paywall_gateway_removed_notice_' . get_current_user_id());

			foreach ($notice as $removed) {

				$count = (int) $removed['count'];

				// Manual and free registrations have no gateway to renew
				// against, so promising renewals there would be wrong.
				if (in_array($removed['slug'], array('manual', 'free_registration'), true)) {
					$message = sprintf(
						/* Translators: %1$s gateway name, %2$s subscriber count, %3$s gateway name */
						_n(
							'%1$s is no longer offered to new subscribers. Your %2$s existing %3$s subscriber keeps their access and expiration date.',
							'%1$s is no longer offered to new subscribers. Your %2$s existing %3$s subscribers keep their access and expiration dates.',
							$count,
							'leaky-paywall'
						),
						$removed['name'],
						number_format_i18n($count),
						$removed['name']
					);
				} else {
					$message = sprintf(
						/* Translators: %1$s gateway name, %2$s subscriber count, %3$s gateway name */
						_n(
							'%1$s is no longer offered to new subscribers. Your %2$s existing %3$s subscriber will keep renewing normally, and a cancellation will still be processed.',
							'%1$s is no longer offered to new subscribers. Your %2$s existing %3$s subscribers will keep renewing normally, and cancellations will still be processed.',
							$count,
							'leaky-paywall'
						),
						$removed['name'],
						number_format_i18n($count),
						$removed['name']
					);
				}
				?>
				<div class="notice notice-info is-dismissible">
					<p><?php echo esc_html($message); ?></p>
				</div>
				<?php
			}
		}

		/**
		 * Name the Stripe fields that were not saved because their value isn't
		 * a Stripe key, most often because a password manager filled them.
		 */
		private function output_stripe_key_notice()
		{
			$fields = get_transient('leaky_paywall_stripe_key_notice_' . get_current_user_id());

			if (empty($fields) || !is_array($fields)) {
				return;
			}

			delete_transient('leaky_paywall_stripe_key_notice_' . get_current_user_id());

			$all    = $this->get_stripe_key_fields();
			$labels = array();

			foreach ($fields as $field) {
				if (isset($all[$field])) {
					$labels[] = $all[$field]['label'];
				}
			}

			if (empty($labels)) {
				return;
			}
			?>
			<div class="notice notice-error">
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* Translators: %s: comma-separated list of setting names, such as "Test Publishable Key, Test Secret Key" */
							__('These Stripe settings were not saved because the value is not a Stripe key: %s. The previous value was kept.', 'leaky-paywall'),
							implode(', ', $labels)
						)
					);
					?>
				</p>
				<p><?php esc_html_e('Copy the keys from Developers > API keys in your Stripe dashboard (publishable keys start with pk_, secret keys with sk_ or rk_, and signing secrets with whsec_). If your browser offered to fill in a login on this page, dismiss it, because it fills these fields with your WordPress email and password.', 'leaky-paywall'); ?></p>
			</div>
			<?php
		}

		public function output_payments_settings($current_section)
		{
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.

			if ($current_section != 'general') {
				return;
			}

			$settings = $this->get_settings();

			$this->output_gateway_removed_notice();
			$this->output_stripe_key_notice();

			if ( isset( $_GET['lp_stripe_disconnected'] ) ) { ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Stripe has been disconnected.', 'leaky-paywall' ); ?></p>
				</div>
			<?php } ?>

			<?php if ( isset( $_GET['lp_connect_refused'] ) ) { ?>
				<div class="notice notice-warning is-dismissible">
					<p><?php esc_html_e( 'Stripe was not connected because this site already accepts payments with your own Stripe keys. Your keys have not been changed.', 'leaky-paywall' ); ?></p>
				</div>
			<?php } ?>

			<?php do_action('leaky_paywall_before_payments_settings'); ?>

			<h2><?php esc_html_e('Payment Gateway Settings', 'leaky-paywall'); ?></h2>

			<table id="leaky_paywall_test_option" class="form-table">

				<tr class="gateway-options">
					<th><?php esc_html_e('Test Mode', 'leaky-paywall'); ?></th>
					<td>
						<p><input type="checkbox" id="test_mode" name="test_mode" <?php checked('on', $settings['test_mode']); ?> />
							<?php esc_html_e('Use the test gateway environment for transactions.', 'leaky-paywall'); ?></p>
					</td>

				</tr>

			</table>

			<?php
			ob_start();
			?>

			<table id="leaky_paywall_gateway_options" class="form-table">

				<tr class="gateway-options">
					<th><?php esc_html_e('Enabled Gateways', 'leaky-paywall'); ?></th>
					<td>
						<?php
						$gateways = leaky_paywall_get_payment_gateways();

						foreach ($gateways as $key => $value) {

							// A legacy gateway can be turned off but never on. Sites
							// already using it keep their checkbox, everyone else
							// never sees it. Its events are still processed either
							// way, so unchecking it only stops new signups.
							if (!empty($value['legacy']) && !in_array($key, $settings['payment_gateway'], true)) {
								continue;
							}
						?>
							<p>
								<input id="enable-<?php echo esc_attr($key); ?>" type="checkbox" name="payment_gateway[]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $settings['payment_gateway'], true)); ?> /> <label for="enable-<?php echo esc_attr($key); ?>"><?php echo esc_html($value['admin_label']); ?></label>
							</p>
						<?php
						}
						?>

					</td>
				</tr>

			</table>

			<?php

			if (in_array('manual', $settings['payment_gateway'], true) || in_array('manual', $settings['payment_gateway'], true)) {
			?>

				<table id="leaky_paywall_manual_payment_options" class="gateway-options form-table">

					<tr>
						<th colspan="2">
							<h3><?php esc_html_e('Manual Payment Settings', 'leaky-paywall'); ?></h3>
						</th>
					</tr>

					<tr>
						<th><?php esc_html_e('Title', 'leaky-paywall'); ?></th>
						<td>
							<input type="text" id="manual_payment_title" class="regular-text" name="manual_payment_title" value="<?php echo esc_attr($settings['manual_payment_title']); ?>" />
							<p class="description"><?php esc_html_e('The title the user sees during registration.', 'leaky-paywall'); ?></p>
						</td>
					</tr>
				<?php
			} ?>

				<?php
				if (in_array('stripe', $settings['payment_gateway'], true) || in_array('stripe_checkout', $settings['payment_gateway'], true)) {
					ob_start();

					$has_connected_account = ! empty( $settings['connected_account_id'] );
					$has_manual_live_keys  = leaky_paywall_has_own_live_stripe_keys( $settings );

					// Show Connect row when: account is connected, or no live keys at all (new setup)
					$show_connect_row    = $has_connected_account || ! $has_manual_live_keys;
					// Show manual live key inputs only for legacy setups with manual keys
					$show_live_key_inputs = $has_manual_live_keys;
				?>

					<table id="leaky_paywall_stripe_options" class="form-table">

						<tr>
							<th colspan="2">
								<h3><?php esc_html_e('Stripe Settings', 'leaky-paywall'); ?></h3>
							</th>
						</tr>

						<tr <?php echo ! $show_connect_row ? 'class="leaky_paywall_hidden"' : ''; ?>>
							<th><?php esc_html_e('Connection Status', 'leaky-paywall'); ?></th>
							<td>
								<?php

								if ( $has_connected_account ) {
									$disconnect_link = ' <a href="' . esc_url( $this->get_disconnect_url() ) . '" onclick="return confirm(\'' . esc_js( __( 'Are you sure you want to disconnect your Stripe account?', 'leaky-paywall' ) ) . '\');">' . esc_html__( 'Disconnect', 'leaky-paywall' ) . '</a>';

									if ( 'test' === leaky_paywall_get_current_mode() ) {

										// Don't make Stripe API calls here — test keys can't access the live connected account.
										$display_name = isset( $settings['connected_account_display_name'] ) ? $settings['connected_account_display_name'] : '';

										echo '<div class="notice inline notice-success"><p>';
										if ( $display_name ) {
											echo '<strong>' . esc_html( $display_name ) . '</strong><br>';
										}
										echo 'account id: ' . esc_html( $settings['connected_account_id'] );
										echo '</p></div>';

										echo '<p>' . esc_html__( 'Your Stripe account is connected for live payments. You are currently in test mode using your test keys.', 'leaky-paywall' ) . $disconnect_link . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $disconnect_link is built from escaped parts above; wp_kses would strip its confirm().

									} else {

										$stripe = leaky_paywall_initialize_stripe_api();

										try {
											$account = $stripe->accounts->retrieve($settings['connected_account_id']);

											$display_name = isset( $account->settings->dashboard->display_name ) ? $account->settings->dashboard->display_name : '';

											// Backfill the cached display name for existing publishers who connected before this caching was added,
											// or refresh it when it changes upstream.
											if ( $display_name && ( ! isset( $settings['connected_account_display_name'] ) || $settings['connected_account_display_name'] !== $display_name ) ) {
												$settings['connected_account_display_name'] = $display_name;
												update_leaky_paywall_settings( $settings );
											}

											echo '<div class="notice inline notice-success"><p>';
											if ( $display_name ) {
												echo '<strong>' . esc_html( $display_name ) . '</strong><br>';
											}
											echo 'account id: ' . esc_html( $settings['connected_account_id'] );
											echo '</p></div>';

											echo '<p>' . esc_html__( 'Your Stripe account is connected and accepting live payments.', 'leaky-paywall' ) . $disconnect_link . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $disconnect_link is built from escaped parts above; wp_kses would strip its confirm().

										} catch (\Throwable $th) {

											leaky_paywall_log_error($th->getMessage(), 'leaky paywall connected account retrieve error - ' . $settings['connected_account_id']);

											echo '<div class="notice inline notice-error"><p>' . esc_html( $settings['connected_account_id'] ) . ' ' . esc_html__( 'You do not have access to the account, or it does not exist.', 'leaky-paywall' ) . '<br><a href="' . esc_url( $this->get_connect_url() ) . '">' . esc_html__( 'Connect with Stripe', 'leaky-paywall' ) . '</a> |' . $disconnect_link . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $disconnect_link is built from escaped parts above; wp_kses would strip its confirm().
										}
									}
								} else {
								?>
									<a href="<?php echo esc_url( $this->get_connect_url() ); ?>"><?php esc_html_e( 'Connect with Stripe', 'leaky-paywall' ); ?></a>
									<p><?php esc_html_e( 'Connect your Stripe account when you are ready to accept live payments. 10% per-transaction fee + Stripe fees.', 'leaky-paywall' ); ?></p>
								<?php
								}

								?>

							</td>
						</tr>

						<tr <?php echo ! $show_live_key_inputs ? 'class="leaky_paywall_hidden"' : ''; ?>>
							<th><?php esc_html_e('Live Publishable Key', 'leaky-paywall'); ?></th>
							<td><input type="text" id="live_publishable_key" class="regular-text" name="live_publishable_key" autocomplete="off" spellcheck="false" data-1p-ignore data-lpignore="true" data-bwignore="true" value="<?php echo esc_attr($settings['live_publishable_key']); ?>" /></td>
						</tr>

						<tr <?php echo ! $show_live_key_inputs ? 'class="leaky_paywall_hidden"' : ''; ?>>
							<th><?php esc_html_e('Live Secret Key', 'leaky-paywall'); ?></th>
							<td><input type="password" id="live_secret_key" class="regular-text" name="live_secret_key" autocomplete="new-password" spellcheck="false" data-1p-ignore data-lpignore="true" data-bwignore="true" value="<?php echo esc_attr($settings['live_secret_key']); ?>" /></td>
						</tr>

						<tr>
							<th><?php esc_html_e('Test Publishable Key', 'leaky-paywall'); ?></th>
							<td><input type="text" id="test_publishable_key" class="regular-text" name="test_publishable_key" autocomplete="off" spellcheck="false" data-1p-ignore data-lpignore="true" data-bwignore="true" value="<?php echo esc_attr($settings['test_publishable_key']); ?>" /></td>
						</tr>

						<tr>
							<th><?php esc_html_e('Test Secret Key', 'leaky-paywall'); ?></th>
							<td><input type="password" id="test_secret_key" class="regular-text" name="test_secret_key" autocomplete="new-password" spellcheck="false" data-1p-ignore data-lpignore="true" data-bwignore="true" value="<?php echo esc_attr($settings['test_secret_key']); ?>" /></td>
						</tr>

						<tr>
							<th><?php esc_html_e('Stripe Webhook URL', 'leaky-paywall'); ?></th>
							<td>
								<p class="description"><?php echo esc_url(add_query_arg('listener', 'stripe', get_site_url() . '/')); ?></p>
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('Stripe Webhooks Enabled', 'leaky-paywall'); ?></th>
							<td>
								<p><input type="checkbox" id="stripe_webhooks_enabled" name="stripe_webhooks_enabled" <?php checked('on', $settings['stripe_webhooks_enabled']); ?> />
									<?php esc_html_e('I have enabled the Leaky Paywall webhook URL in my Stripe account.', 'leaky-paywall'); ?><br><a target="_blank" href="https://docs.leakypaywall.com/article/120-leaky-paywall-recurring-payments"><?php esc_html_e('View Instructions', 'leaky-paywall'); ?></a></p>
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('Test Signing Secret', 'leaky-paywall'); ?></th>
							<td><input type="password" id="test_signing_secret" class="regular-text" name="test_signing_secret" autocomplete="new-password" spellcheck="false" data-1p-ignore data-lpignore="true" data-bwignore="true" value="<?php echo esc_attr($settings['test_signing_secret']); ?>" /></td>
						</tr>

						<tr>
							<th><?php esc_html_e('Live Signing Secret', 'leaky-paywall'); ?></th>
							<td><input type="password" id="live_signing_secret" class="regular-text" name="live_signing_secret" autocomplete="new-password" spellcheck="false" data-1p-ignore data-lpignore="true" data-bwignore="true" value="<?php echo esc_attr($settings['live_signing_secret']); ?>" /></td>
						</tr>

						<tr>
								<th><?php esc_html_e('Automatic Tax', 'leaky-paywall'); ?></th>
								<td>
									<p><input type="checkbox" id="stripe_automatic_tax" name="stripe_automatic_tax" <?php checked('on', $settings['stripe_automatic_tax']); ?> />
										<?php esc_html_e('Automatically calculate tax on subscriptions and one-time payments using Stripe Tax.', 'leaky-paywall'); ?><br><a target="_blank" href="https://dashboard.stripe.com/settings/tax/activate"><?php esc_html_e( 'Requires Stripe Tax activation', 'leaky-paywall' ); ?></a></p>
								</td>
							</tr>

							<tr class="lp-tax-behavior-row" <?php echo 'on' !== $settings['stripe_automatic_tax'] ? 'style="display: none;"' : ''; ?>>
								<th><?php esc_html_e('Tax Behavior', 'leaky-paywall'); ?></th>
								<td>
									<select id="stripe_tax_behavior" name="stripe_tax_behavior">
										<option <?php selected('exclusive', $settings['stripe_tax_behavior']); ?> value="exclusive">Exclusive</option>
										<option <?php selected('inclusive', $settings['stripe_tax_behavior']); ?> value="inclusive">Inclusive</option>
									</select>
									<p class="description"><?php esc_html_e( 'When set to exclusive, tax is added to the subtotal. If set to inclusive, the amount your buyer pays never changes (even if the tax rate varies). Applies to one-time payments only. For recurring subscriptions, tax behavior is set on the price in the Stripe Dashboard.', 'leaky-paywall' ); ?></p>
								</td>
							</tr>
							<script>
								document.getElementById('stripe_automatic_tax').addEventListener('change', function() {
									document.querySelector('.lp-tax-behavior-row').style.display = this.checked ? '' : 'none';
									if (this.checked) {
										document.getElementById('stripe_billing_address').checked = true;
									}
								});
							</script>

						<tr>
							<th><?php esc_html_e('Billing Address', 'leaky-paywall'); ?></th>
							<td>
								<p><input type="checkbox" id="stripe_billing_address" name="stripe_billing_address" <?php checked('on', $settings['stripe_billing_address']); ?> />
									<?php esc_html_e('Display Stripe billing address fields on the registration form. Required when Automatic Tax is enabled.', 'leaky-paywall'); ?></p>
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('Customer Portal', 'leaky-paywall'); ?></th>
							<td>
								<p><input type="checkbox" id="stripe_customer_portal" name="stripe_customer_portal" <?php checked('on', $settings['stripe_customer_portal']); ?> />
									<?php esc_html_e('Enable Stripe Customer Portal access on the My Account page for managing recurring payment information.', 'leaky-paywall'); ?><br><a target="_blank" href="https://dashboard.stripe.com/settings/billing/portal">Requires Stripe Portal configuration</a></p>
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('Restrict Stripe Assets', 'leaky-paywall'); ?></th>
							<td>
								<p><input type="checkbox" id="stripe_restrict_assets" name="stripe_restrict_assets" <?php checked('on', $settings['stripe_restrict_assets']); ?> />
									<?php esc_html_e('Only load Stripe.com hosted assets on pages that specifically utilize Stripe functionality.', 'leaky-paywall'); ?><br><span class="description">Enabling this will disable Stripe's advanced fraud detection. <a target="_blank" href="https://stripe.com/docs/disputes/prevention/advanced-fraud-detection">Learn More</a></span></p>
							</td>
						</tr>

					</table>
					<?php do_action('leaky_paywall_settings_page_stripe_payment_gateway_options'); ?>
				<?php } ?>

				<?php
				if ($this->should_show_paypal_settings($settings)) {
				?>

					<table id="leaky_paywall_paypal_options" class="gateway-options form-table">

						<tr>
							<th colspan="2">
								<h3><?php esc_html_e('PayPal Standard Settings', 'leaky-paywall'); ?></h3>
							</th>
						</tr>

						<tr>
							<th><?php esc_html_e('Merchant ID', 'leaky-paywall'); ?></th>
							<td>
								<input type="text" id="paypal_live_email" class="regular-text" name="paypal_live_email" value="<?php echo esc_attr($settings['paypal_live_email']); ?>" />
								<p class="description"><?php esc_html_e('Need help setting up PayPal?', 'leaky-paywall'); ?> <a target="_blank" href="https://docs.leakypaywall.com/article/213-how-to-set-up-paypal-as-a-payment-gateway"><?php esc_html_e('See our guide.', 'leaky-paywall'); ?></a></p>
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('API Username', 'leaky-paywall'); ?></th>
							<td>
								<input type="text" id="paypal_live_api_username" class="regular-text" name="paypal_live_api_username" value="<?php echo esc_attr($settings['paypal_live_api_username']); ?>" />
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('API Password', 'leaky-paywall'); ?></th>
							<td>
								<input type="text" id="paypal_live_api_password" class="regular-text" name="paypal_live_api_password" value="<?php echo esc_attr($settings['paypal_live_api_password']); ?>" />
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('API Signature', 'leaky-paywall'); ?></th>
							<td>
								<input type="text" id="paypal_live_api_secret" class="regular-text" name="paypal_live_api_secret" value="<?php echo esc_attr($settings['paypal_live_api_secret']); ?>" />
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('Image URL', 'leaky-paywall'); ?></th>
							<td>
								<input type="text" id="paypal_image_url" class="regular-text" name="paypal_image_url" value="<?php echo esc_url($settings['paypal_image_url']); ?>" />
								<p class="description"><?php esc_html_e('Enter the URL to a 150x50px image displayed as your logo in the upper left corner of the Paypal checkout pages.', 'leaky-paywall'); ?></p>
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('Live IPN', 'leaky-paywall'); ?></th>
							<td>
								<p class="description"><?php echo esc_url(add_query_arg('listener', 'IPN', get_site_url() . '/')); ?></p>
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('Sandbox Merchant ID', 'leaky-paywall'); ?></th>
							<td>
								<input type="text" id="paypal_sand_email" class="regular-text" name="paypal_sand_email" value="<?php echo esc_attr($settings['paypal_sand_email']); ?>" />
								<p class="description"><?php esc_html_e('Use PayPal Sandbox Email Address in lieu of Merchant ID', 'leaky-paywall'); ?></p>
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('Sandbox API Username', 'leaky-paywall'); ?></th>
							<td>
								<input type="text" id="paypal_sand_api_username" class="regular-text" name="paypal_sand_api_username" value="<?php echo esc_attr($settings['paypal_sand_api_username']); ?>" />
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('Sandbox API Password', 'leaky-paywall'); ?></th>
							<td>
								<input type="text" id="paypal_sand_api_password" class="regular-text" name="paypal_sand_api_password" value="<?php echo esc_attr($settings['paypal_sand_api_password']); ?>" />
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('Sandbox API Signature', 'leaky-paywall'); ?></th>
							<td>
								<input type="text" id="paypal_sand_api_secret" class="regular-text" name="paypal_sand_api_secret" value="<?php echo esc_attr($settings['paypal_sand_api_secret']); ?>" />
							</td>
						</tr>

						<tr>
							<th><?php esc_html_e('Sandbox IPN', 'leaky-paywall'); ?></th>
							<td>
								<p class="description"><?php echo esc_url(add_query_arg('listener', 'IPN', get_site_url() . '/')); ?></p>
							</td>
						</tr>

					</table>

				<?php } ?>

				<?php do_action('leaky_paywall_after_enabled_gateways', $settings); ?>

				<h2><?php esc_html_e('Currency Options', 'leaky-paywall'); ?></h2>

				<table id="leaky_paywall_currency_options" class="form-table">

					<tr>
						<th><?php esc_html_e('Currency', 'leaky-paywall'); ?></th>
						<td>
							<select id="leaky_paywall_currency" name="leaky_paywall_currency">
								<?php
								$currencies = leaky_paywall_supported_currencies();
								foreach ($currencies as $key => $currency) {
									echo '<option value="' . esc_attr($key) . '" ' . selected($key, $settings['leaky_paywall_currency'], true) . '>' . esc_html($currency['label']) . ' - ' . esc_html($currency['symbol']) . '</option>';
								}
								?>
							</select>
							<p class="description"><?php esc_html_e('This controls which currency payment gateways will take payments in.', 'leaky-paywall'); ?></p>
						</td>
					</tr>

					<tr>
						<th><?php esc_html_e('Currency Position', 'leaky-paywall'); ?></th>
						<td>
							<select id="leaky_paywall_currency_position" name="leaky_paywall_currency_position">

								<option value="left" <?php selected('left', $settings['leaky_paywall_currency_position']); ?>>Left ($99.99)</option>
								<option value="right" <?php selected('right', $settings['leaky_paywall_currency_position']); ?>>Right (99.99$)</option>
								<option value="left_space" <?php selected('left_space', $settings['leaky_paywall_currency_position']); ?>>Left with space ($ 99.99)</option>
								<option value="right_space" <?php selected('right_space', $settings['leaky_paywall_currency_position']); ?>>Right with space (99.99 $)</option>
							</select>
						</td>
					</tr>

					<tr>
						<th><?php esc_html_e('Thousand Separator', 'leaky-paywall'); ?></th>
						<td>
							<input type="text" class="small-text" id="leaky_paywall_thousand_separator" name="leaky_paywall_thousand_separator" value="<?php echo esc_attr($settings['leaky_paywall_thousand_separator']); ?>">
						</td>
					</tr>

					<tr>
						<th><?php esc_html_e('Decimal Separator', 'leaky-paywall'); ?></th>
						<td>
							<input type="text" class="small-text" id="leaky_paywall_decimal_separator" name="leaky_paywall_decimal_separator" value="<?php echo esc_attr($settings['leaky_paywall_decimal_separator']); ?>">
						</td>
					</tr>

					<tr>
						<th><?php esc_html_e('Number of Decimals', 'leaky-paywall'); ?></th>
						<td>
							<input type="number" class="small-text" id="leaky_paywall_decimal_number" name="leaky_paywall_decimal_number" value="<?php echo esc_attr($settings['leaky_paywall_decimal_number']); ?>" min="0" step="1">
						</td>
					</tr>

					<?php do_action('leaky_paywall_after_currency_settings', $settings); ?>

				</table>

			<?php do_action('leaky_paywall_after_payments_settings', $settings);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		public function output_emails_settings($current_section)
		{

			$emails_manager = LP_Emails::instance();

			if ('general' === $current_section || empty($current_section)) {

				do_action('leaky_paywall_before_email_settings');

				$emails_manager->output_email_list($this->get_settings());

				do_action('leaky_paywall_after_email_settings');
			} else {
				$emails_manager->output_email_settings($current_section);
			}
		}

		public function output_licenses_settings($current_section)
		{

			do_action('leaky_paywall_before_licenses_settings'); ?>

				<p><?php printf(
					/* translators: 1: account URL, 2: extensions URL */
					wp_kses_post( __( 'Enter your extension license keys here to receive updates. If your license has expired, <a href="%1$s">login to renew</a>. <a href="%2$s" target="_blank">Browse all extensions</a>.', 'leaky-paywall' ) ),
					esc_url( 'https://leakypaywall.com/my-account/#tabs-2' ),
					esc_url( 'https://leakypaywall.com/downloads/category/leaky-paywall-addons/?utm_source=plugin&utm_medium=license_tab&utm_content=link&utm_campaign=settings' )
				); ?></p>

				<?php wp_nonce_field('verify', 'leaky_paywall_license_wpnonce'); ?>

			<?php do_action('leaky_paywall_after_licenses_settings');
		}

		public function output_help_settings($current_section)
		{
			do_action('leaky_paywall_before_help_settings'); ?>

				<h2><?php esc_html_e('Getting Started', 'leaky-paywall'); ?></h2>

				<p><a target="_blank" href="https://docs.leakypaywall.com/article/39-setting-up-leaky-paywall">Setting Up Leaky Paywall</a></p>

				<iframe width="560" height="315" src="https://www.youtube.com/embed/blUGogGw4H8" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>

				<h2><?php esc_html_e('Setting Up Stripe in Leaky Paywall', 'leaky-paywall'); ?></h2>

				<iframe width="560" height="315" src="https://www.youtube.com/embed/QlrYpL72L4E" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>

				<h2><?php esc_html_e('Documentation Articles', 'leaky-paywall'); ?></h2>

				<p><a target="_blank" href="https://docs.leakypaywall.com/">View All</a></p>

				<?php wp_nonce_field('verify', 'leaky_paywall_help_wpnonce'); ?>

		<?php do_action('leaky_paywall_after_help_settings');
		}

		public function get_settings_tabs()
		{
			$tabs = array(
				'general',
				'restrictions',
				'subscriptions',
				'payments',
				'emails',
				'licenses',
				'help'
			);

			return apply_filters('leaky_paywall_settings_tabs', $tabs);
		}

		public function get_settings_tab_sections($current_tab)
		{

			$sections = apply_filters('leaky_paywall_settings_tab_sections', array(
				'general' => array(
					'general',
					'pages',
					'insights',
				),
				'restrictions' => array(),
				'subscriptions' => array(
					'general'
				),
				'payments' => array(
					'general'
				),
				'emails' => array('general'),
				'licenses' => array(),
				'help' => array()
			));

			return $sections[$current_tab];
		}

		/**
		 * Get Leaky Paywall settings
		 *
		 * @since 1.0.0
		 */
		public function get_settings()
		{

			$default_email_body = 'Welcome to %sitename%, %firstname%!

Thank you for subscribing. Your account is now active and ready to use.

<b>Your Login Details</b>

Username: %username%
Password: %password%

You can log in anytime to access your subscription content and manage your account.

If you have any questions, simply reply to this email — we are happy to help.

Thank you for your support!

The %sitename% Team';

			$defaults = array(
				'page_for_login'                        => 0, /* Site Specific */
				'page_for_subscription'                 => 0, /* Site Specific */
				'page_for_register'                     => 0, /* Site Specific */
				'page_for_after_subscribe'              => 0,
				'page_for_profile'                      => 0, /* Site Specific */
				'custom_excerpt_length'                 => '',
				'login_method'                          => 'traditional', // default over passwordless.
				'post_types'                            => ACTIVE_ISSUEM ? array('article') : array('post'), /* Site Specific */
				'free_articles'                         => 0,
				'cookie_expiration'                     => 30,
				'cookie_expiration_interval'            => 'day',
				'subscribe_login_message'               => __('<a href="{{SUBSCRIBE_URL}}">Subscribe</a> or <a href="{{LOGIN_URL}}">log in</a> to read the rest of this content.', 'leaky-paywall'),
				'subscribe_upgrade_message'             => __('You must <a href="{{SUBSCRIBE_URL}}">upgrade your account</a> to read the rest of this content.', 'leaky-paywall'),
				'enable_account_upgrade_prompt'         => 'on',
				'account_upgrade_prompt_heading'        => __('Get full access', 'leaky-paywall'),
				'account_upgrade_prompt_description'    => __('Read everything we publish and support our work.', 'leaky-paywall'),
				'account_upgrade_prompt_button_text'    => __('See subscription options', 'leaky-paywall'),
				'css_style'                             => 'default',
				'enable_user_delete_account'            => 'off',
				'remove_username_field'                 => 'off',
				'add_expiration_dates'   	            => 'on',
				'enable_rest_api'                  		=> 'on',
				'enable_ai_abilities'                   => 'off',
				'debug_mode'                            => 'off',
				'site_name'                             => get_option('blogname'), /* Site Specific */
				'from_name'                             => get_option('blogname'), /* Site Specific */
				'from_email'                            => get_option('admin_email'), /* Site Specific */
				'email_template_enabled'                => 'on',
				'email_logo'                            => '',
				'email_accent_color'                    => '#1e293b',
				'email_footer_text'                     => '',
				'new_subscriber_email'                  => 'off',
				/* translators: %sitename% is an email tag replaced with the site name. Keep it as is. */
				'new_email_subject'                     => __( 'Welcome to %sitename%', 'leaky-paywall' ),
				'new_email_body'                        => $default_email_body,
				'renewal_reminder_email'                => 'on',
				'renewal_reminder_email_subject'        => '',
				'renewal_reminder_email_body'           => '',
				'renewal_reminder_days_before'          => '7',
				'new_subscriber_admin_email'            => 'off',
				'admin_new_subscriber_email_subject'    => 'New subscription on ' . stripslashes_deep(html_entity_decode(get_bloginfo('name'), ENT_COMPAT, 'UTF-8')),
				'admin_new_subscriber_email_recipients' => get_option('admin_email'),
				'payment_gateway'                       => array('stripe'),
				'test_mode'                             => 'off',
				'connected_account_id'                  => '',
				'connect_publishable_key'               => '',
				'lp_app_api_key'                        => '',
				'live_secret_key'                       => '',
				'live_publishable_key'                  => '',
				'test_secret_key'                       => '',
				'test_publishable_key'                  => '',
				'test_signing_secret'	                => '',
				'live_signing_secret'	                => '',
				'stripe_webhooks_enabled'               => 'off',
				'enable_stripe_elements'                => 'no',
				'enable_apple_pay'                      => 'no',
				'stripe_automatic_tax'                  => 'no',
				'stripe_customer_portal'				=> 'no',
				'stripe_billing_address'					=> 'no',
				'stripe_restrict_assets'				=> 'no',
				'stripe_tax_behavior'                   => 'exclusive',
				'enable_paypal_on_registration'         => 'on',
				'paypal_live_email'                     => '',
				'paypal_live_api_username'              => '',
				'paypal_live_api_password'              => '',
				'paypal_live_api_secret'                => '',
				'paypal_image_url'                      => '',
				'paypal_sand_email'                     => '',
				'paypal_sand_api_username'              => '',
				'paypal_sand_api_password'              => '',
				'paypal_sand_api_secret'                => '',
				'manual_payment_title'					=> 'Manual Payment',
				'leaky_paywall_currency'                => 'USD',
				'leaky_paywall_currency_position'       => 'left',
				'leaky_paywall_thousand_separator'      => ',',
				'leaky_paywall_decimal_separator'       => '.',
				'leaky_paywall_decimal_number'          => '2',
				'restrict_pdf_downloads'                => 'off',
				'enable_combined_restrictions'          => 'off',
				'combined_restrictions_total_allowed'   => '',
				'enable_js_cookie_restrictions'         => 'on',
				'restriction_method'                    => 'automatic',
				'js_restrictions_post_container'        => 'article .entry-content',
				'js_restrictions_page_container'        => 'article .entry-content',
				'lead_in_elements'                      => 2,
				'search_engine_bot_bypass'              => 'off',
				'paywall_schema_markup'                => 'off',
				'bypass_paywall_restrictions'           => array('administrator'),
				'post_tag_exceptions'                   => '',
				'post_category_exceptions'              => '',
				'insights_api_key'                      => '',
				'insights_enable_utm_capture'           => 'on',
				'enable_terms_and_conditions'           => 'off',
				'terms_and_conditions_text'             => 'I agree to the [terms and conditions]',
				'page_for_terms'                        => 0,
				'restrictions'                          => array(
					'post_types' => array(
						'post_type'     => ACTIVE_ISSUEM ? 'article' : 'post',
						'taxonomy'      => 'all',
						'allowed_value' => 0,
					),
				),
				'levels'                                => array(
					'0' => array(
						'label'                    => __('Free Registration', 'leaky-paywall'),
						'price'                    => '0',
						'subscription_length_type' => 'unlimited',
						'interval_count'           => 0,
						'interval'                 => '',
						'recurring'                => 'off',
						'plan_id'                  => array(),
						'post_types'               => array(
							array(
								'post_type'     => ACTIVE_ISSUEM ? 'article' : 'post',
								'allowed'       => 'unlimited',
								'allowed_value' => 0,
							),
						),
						'deleted'                  => 0,
						'site'                     => 'all',
					),
				),
			);

			$defaults = apply_filters('leaky_paywall_default_settings', $defaults);
			$stored   = get_option('issuem-leaky-paywall'); /* Site specific settings */
			$settings = wp_parse_args($stored, $defaults);

			// Sites saved before the restriction method setting existed keep
			// the method their checkbox gave them; only a new install starts
			// on Automatic.
			if ( is_array( $stored ) && ! isset( $stored['restriction_method'] ) ) {
				$settings['restriction_method'] = 'on' === $settings['enable_js_cookie_restrictions'] ? 'js' : 'server';
			}

			if ($this->is_site_wide_enabled()) {
				$site_wide_settings = get_site_option('issuem-leaky-paywall');
				/* These are all site-specific settings */
				unset($site_wide_settings['page_for_login']);
				unset($site_wide_settings['page_for_subscription']);
				unset($site_wide_settings['page_for_register']);
				unset($site_wide_settings['page_for_after_subscribe']);
				unset($site_wide_settings['page_for_profile']);
				unset($site_wide_settings['post_types']);
				unset($site_wide_settings['free_articles']);
				unset($site_wide_settings['cookie_expiration']);
				unset($site_wide_settings['cookie_expiration_interval']);
				unset($site_wide_settings['subscribe_login_message']);
				unset($site_wide_settings['subscribe_upgrade_message']);
				unset($site_wide_settings['css_style']);
				unset($site_wide_settings['site_name']);
				unset($site_wide_settings['from_name']);
				unset($site_wide_settings['from_email']);
				unset($site_wide_settings['restrictions']);
				$site_wide_settings = apply_filters('leak_paywall_get_settings_site_wide_settings', $site_wide_settings);
				$settings           = wp_parse_args($site_wide_settings, $settings);
			}

			$settings = apply_filters('leaky_paywall_multisite_premium', $settings);

			return apply_filters('leaky_paywall_get_settings', $settings);
		}

		public function process_level_deleted($current_tab, $current_section)
		{
			if ('subscriptions' != $current_tab) {
				return false;
			}

			if (!isset($_GET['delete_level_id'])) {
				return false;
			}

			$nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

			if (!wp_verify_nonce($nonce, 'leaky-paywall-level-row-nonce')) {
				die(esc_html__('Failed Security Check', 'leaky-paywall'));
			} else {
				$settings = $this->get_settings();
				$level_id = absint($_GET['delete_level_id']);
				$settings['levels'][$level_id]['deleted'] = 1;
				$this->update_settings($settings);
				return true;
			}

			return false;
		}

		public function process_settings_update($current_tab, $current_section)
		{

			if (!isset($_POST['update_leaky_paywall_settings'])) {
				return false;
			}

			if ( ! current_user_can( 'manage_options' ) ) {
				return false;
			}

			if (!isset($_POST['leaky_paywall_update_settings_nonce_field'])) {
				return false;
			}

			if (!wp_verify_nonce(sanitize_key(wp_unslash($_POST['leaky_paywall_update_settings_nonce_field'])), 'leaky_paywall_update_settings_nonce')) {
				return false;
			}

			$settings = $this->get_settings();

			if ('general' === $current_tab && 'general' == $current_section) {

				if (!empty($_REQUEST['site_wide_enabled'])) {
					update_site_option('issuem-leaky-paywall-site-wide', true);
				} else {
					update_site_option('issuem-leaky-paywall-site-wide', false);
				}

				if (!empty($_POST['login_method'])) {
					$settings['login_method'] = sanitize_text_field(wp_unslash($_POST['login_method']));
				}

				if (!empty($_POST['subscribe_login_message'])) {
					$settings['subscribe_login_message'] = wp_kses(wp_unslash($_POST['subscribe_login_message']), $this->allowed_html());
				}

				if (!empty($_POST['subscribe_upgrade_message'])) {
					$settings['subscribe_upgrade_message'] = wp_kses(wp_unslash($_POST['subscribe_upgrade_message']), $this->allowed_html());
				}

				$settings['enable_account_upgrade_prompt'] = !empty($_POST['enable_account_upgrade_prompt']) ? 'on' : 'off';

				// isset rather than !empty, so clearing a field is saved as empty
				// and leaky_paywall_get_upgrade_prompt_text() falls back to the
				// default wording instead of the old value sticking.
				foreach (array('account_upgrade_prompt_heading', 'account_upgrade_prompt_description', 'account_upgrade_prompt_button_text') as $lp_prompt_key) {
					if (isset($_POST[$lp_prompt_key])) {
						$settings[$lp_prompt_key] = sanitize_text_field(wp_unslash($_POST[$lp_prompt_key]));
					}
				}

				if (!empty($_POST['css_style'])) {
					$settings['css_style'] = sanitize_text_field(wp_unslash($_POST['css_style']));
				}

				if (!empty($_POST['enable_user_delete_account'])) {
					$settings['enable_user_delete_account'] = sanitize_text_field(wp_unslash($_POST['enable_user_delete_account']));
				} else {
					$settings['enable_user_delete_account'] = 'off';
				}

				if (!empty($_POST['remove_username_field'])) {
					$settings['remove_username_field'] = sanitize_text_field(wp_unslash($_POST['remove_username_field']));
				} else {
					$settings['remove_username_field'] = 'off';
				}

				if (!empty($_POST['add_expiration_dates'])) {
					$settings['add_expiration_dates'] = sanitize_text_field(wp_unslash($_POST['add_expiration_dates']));
				} else {
					$settings['add_expiration_dates'] = 'off';
				}

				if (!empty($_POST['enable_rest_api'])) {
					$settings['enable_rest_api'] = sanitize_text_field(wp_unslash($_POST['enable_rest_api']));
				} else {
					$settings['enable_rest_api'] = 'off';
				}

				$settings['enable_ai_abilities'] = empty($_POST['enable_ai_abilities']) ? 'off' : 'on';

				if (!empty($_POST['enable_terms_and_conditions'])) {
					$settings['enable_terms_and_conditions'] = sanitize_text_field(wp_unslash($_POST['enable_terms_and_conditions']));
				} else {
					$settings['enable_terms_and_conditions'] = 'off';
				}

				if (isset($_POST['terms_and_conditions_text'])) {
					$settings['terms_and_conditions_text'] = sanitize_text_field(wp_unslash($_POST['terms_and_conditions_text']));
				}

				if (isset($_POST['page_for_terms'])) {
					$settings['page_for_terms'] = absint($_POST['page_for_terms']);
				}
			}

			if ('general' == $current_tab && 'pages' == $current_section) {

				if (isset($_POST['page_for_login'])) {
					$settings['page_for_login'] = absint($_POST['page_for_login']);
				}

				if (isset($_POST['page_for_subscription'])) {
					$settings['page_for_subscription'] = absint($_POST['page_for_subscription']);
				}

				if (isset($_POST['page_for_register'])) {
					$settings['page_for_register'] = absint($_POST['page_for_register']);
				}

				if (isset($_POST['page_for_after_subscribe'])) {
					$settings['page_for_after_subscribe'] = absint($_POST['page_for_after_subscribe']);
				}

				if (isset($_POST['page_for_profile'])) {
					$settings['page_for_profile'] = absint($_POST['page_for_profile']);
				}
			}

			if ('general' == $current_tab && 'insights' == $current_section) {

				if (isset($_POST['insights_api_key'])) {
					$settings['insights_api_key'] = sanitize_text_field(wp_unslash($_POST['insights_api_key']));
				}

				$settings['insights_enable_utm_capture'] = isset($_POST['insights_enable_utm_capture']) ? 'on' : 'off';
			}

			if ('emails' === $current_tab) {
				LP_Emails::instance()->process_save($current_section);
				// Return early — email settings handle their own save.
				// Falling through to update_settings() below would overwrite
				// the values just saved by process_save() with stale data.
				do_action('leaky_paywall_update_settings', $settings, $current_tab, $current_section);
				return true;
			}

			if ('restrictions' === $current_tab) {

				if (!empty($_POST['post_types'])) {
					$settings['post_types'] = sanitize_text_field(wp_unslash($_POST['post_types']));
				}

				if (isset($_POST['free_articles'])) {
					$settings['free_articles'] = absint($_POST['free_articles']);
				}

				if (!empty($_POST['cookie_expiration'])) {
					$settings['cookie_expiration'] = absint($_POST['cookie_expiration']);
				}

				if (!empty($_POST['cookie_expiration_interval'])) {
					$settings['cookie_expiration_interval'] = sanitize_text_field(wp_unslash($_POST['cookie_expiration_interval']));
				}

				if (!empty($_POST['restrict_pdf_downloads'])) {
					$settings['restrict_pdf_downloads'] = sanitize_text_field(wp_unslash($_POST['restrict_pdf_downloads']));
				} else {
					$settings['restrict_pdf_downloads'] = 'off';
				}

				if (!empty($_POST['restrictions'])) {
					// phpcs:ignore
					$settings['restrictions'] = $this->sanitize_restrictions($_POST['restrictions']);
				} else {
					$settings['restrictions'] = array();
				}

				if (!empty($_POST['enable_combined_restrictions'])) {
					$settings['enable_combined_restrictions'] = sanitize_text_field(wp_unslash($_POST['enable_combined_restrictions']));
				} else {
					$settings['enable_combined_restrictions'] = 'off';
				}

				if (isset($_POST['combined_restrictions_total_allowed'])) {
					$settings['combined_restrictions_total_allowed'] = sanitize_text_field(wp_unslash($_POST['combined_restrictions_total_allowed']));
				}

				if (isset($_POST['restriction_method'])) {
					$restriction_method = sanitize_key(wp_unslash($_POST['restriction_method']));

					if (in_array($restriction_method, array('automatic', 'js', 'server'), true)) {
						$settings['restriction_method'] = $restriction_method;

						// Kept in step for code that still reads the old checkbox.
						$settings['enable_js_cookie_restrictions'] = 'server' === $restriction_method ? 'off' : 'on';
					}
				}

				$settings['search_engine_bot_bypass'] = ! empty( $_POST['search_engine_bot_bypass'] ) ? 'on' : 'off';
				$settings['paywall_schema_markup']    = ! empty( $_POST['paywall_schema_markup'] ) ? 'on' : 'off';

				if (!empty($_POST['bypass_paywall_restrictions'])) {
					$settings['bypass_paywall_restrictions']   = array_map('sanitize_text_field', wp_unslash($_POST['bypass_paywall_restrictions']));
					$settings['bypass_paywall_restrictions'][] = 'administrator';
				} else {
					$settings['bypass_paywall_restrictions'] = array('administrator');
				}

				if (isset($_POST['lead_in_elements'])) {

					if (strlen(sanitize_text_field(wp_unslash($_POST['lead_in_elements']))) > 0) {
						$settings['lead_in_elements'] = intval($_POST['lead_in_elements']);
					} else {
						$settings['lead_in_elements'] = '';
					}
				}

				if (isset($_POST['post_category_exceptions'])) {
					$settings['post_category_exceptions'] = sanitize_text_field(wp_unslash($_POST['post_category_exceptions']));
				}

				if (isset($_POST['post_tag_exceptions'])) {
					$settings['post_tag_exceptions'] = sanitize_text_field(wp_unslash($_POST['post_tag_exceptions']));
				}

				if (isset($_POST['js_restrictions_post_container'])) {
					$settings['js_restrictions_post_container'] = sanitize_text_field(wp_unslash($_POST['js_restrictions_post_container']));
				}

				if (isset($_POST['js_restrictions_page_container'])) {
					$settings['js_restrictions_page_container'] = sanitize_text_field(wp_unslash($_POST['js_restrictions_page_container']));
				}
			}

			if ('subscriptions' == $current_tab && 'general' == $current_section) {
				if (!empty($_POST['levels'])) {
					// phpcs:ignore
					foreach ($_POST['levels'] as $key => $level) {

						if (isset($_GET['level_id'])) {

							if ($key ==  $_GET['level_id']) {

								$settings['levels'][$key] = $this->sanitize_level($key, $level);
							}
						} else {

							$settings['levels'][$key] = $this->sanitize_level($key, $level);
						}
					}
				}
			}

			if ('payments' === $current_tab && 'general' == $current_section) {

				if (!empty($_POST['test_mode'])) {
					$settings['test_mode'] = sanitize_text_field(wp_unslash($_POST['test_mode']));
				} else {
					$settings['test_mode'] = apply_filters('zeen101_demo_test_mode', 'off');
				}

				$previous_gateways = isset($settings['payment_gateway']) ? (array) $settings['payment_gateway'] : array();

				if (!empty($_POST['payment_gateway'])) {

					$settings['payment_gateway'] = array_map('sanitize_text_field', wp_unslash($_POST['payment_gateway']));

					if (in_array('stripe', $settings['payment_gateway']) && in_array('stripe_checkout', $settings['payment_gateway'])) {
						$settings['payment_gateway'] = array('stripe');
					}
				} else {
					$settings['payment_gateway'] = array('manual');
				}

				$this->queue_gateway_removed_notice($previous_gateways, $settings['payment_gateway']);

				if (isset($_POST['manual_payment_title'])) {
					$settings['manual_payment_title'] = sanitize_text_field(wp_unslash($_POST['manual_payment_title']));
				}

				// A password manager can fill these with the admin's email and
				// password, and every checkout then fails with "Could not create
				// customer." Keep the previous value for anything that isn't a
				// Stripe key of the right kind, and say so on the Payments tab.
				$rejected_stripe_keys = array();

				foreach ($this->get_stripe_key_fields() as $field => $rules) {
					if (!isset($_POST[$field])) {
						continue;
					}

					$value = trim(sanitize_text_field(wp_unslash($_POST[$field])));

					if ('' !== $value && !$this->stripe_key_has_prefix($value, $rules['prefixes'])) {
						$rejected_stripe_keys[] = $field;
						continue;
					}

					$settings[$field] = $rules['filter'] ? apply_filters($rules['filter'], $value) : $value;
				}

				if (isset($_POST['enable_stripe_elements'])) {
					$settings['enable_stripe_elements'] = sanitize_text_field(wp_unslash($_POST['enable_stripe_elements']));
				}

				if (!empty($_POST['stripe_webhooks_enabled'])) {
					$settings['stripe_webhooks_enabled'] = 'on';
				} else {
					$settings['stripe_webhooks_enabled'] = 'off';
				}

				$this->queue_stripe_key_notice($rejected_stripe_keys);

				if (isset($_POST['enable_apple_pay'])) {
					$settings['enable_apple_pay'] = sanitize_text_field(wp_unslash($_POST['enable_apple_pay']));
				}

				if (!empty($_POST['stripe_automatic_tax'])) {
					$settings['stripe_automatic_tax'] = 'on';
				} else {
					$settings['stripe_automatic_tax'] = 'off';
				}

				if (!empty($_POST['stripe_billing_address'])) {
					$settings['stripe_billing_address'] = 'on';
				} else {
					$settings['stripe_billing_address'] = 'off';
				}

				if (!empty($_POST['stripe_customer_portal'])) {
					$settings['stripe_customer_portal'] = 'on';
				} else {
					$settings['stripe_customer_portal'] = 'off';
				}

				if (!empty($_POST['stripe_restrict_assets'])) {
					$settings['stripe_restrict_assets'] = 'on';
				} else {
					$settings['stripe_restrict_assets'] = 'off';
				}

				if (isset($_POST['stripe_tax_behavior'])) {
					$settings['stripe_tax_behavior'] = sanitize_text_field(wp_unslash($_POST['stripe_tax_behavior']));
				}

				if (!empty($_POST['enable_paypal_on_registration'])) {
					$settings['enable_paypal_on_registration'] = sanitize_text_field(wp_unslash($_POST['enable_paypal_on_registration']));
				} else {
					$settings['enable_paypal_on_registration'] = apply_filters('zeen101_demo_enable_paypal_on_registration', 'off');
				}

				if (!empty($_POST['paypal_live_email'])) {
					$settings['paypal_live_email'] = apply_filters('zeen101_demo_paypal_live_email', sanitize_text_field(wp_unslash($_POST['paypal_live_email'])));
				}

				if (!empty($_POST['paypal_live_api_username'])) {
					$settings['paypal_live_api_username'] = apply_filters('zeen101_demo_paypal_live_api_username', sanitize_text_field(wp_unslash($_POST['paypal_live_api_username'])));
				}

				if (!empty($_POST['paypal_live_api_password'])) {
					$settings['paypal_live_api_password'] = apply_filters('zeen101_demo_paypal_live_api_password', sanitize_text_field(wp_unslash($_POST['paypal_live_api_password'])));
				}

				if (!empty($_POST['paypal_live_api_secret'])) {
					$settings['paypal_live_api_secret'] = apply_filters('zeen101_demo_paypal_live_api_secret', sanitize_text_field(wp_unslash($_POST['paypal_live_api_secret'])));
				}

				if (!empty($_POST['paypal_image_url'])) {
					$settings['paypal_image_url'] = sanitize_text_field(wp_unslash($_POST['paypal_image_url']));
				}

				if (!empty($_POST['paypal_sand_email'])) {
					$settings['paypal_sand_email'] = apply_filters('zeen101_demo_paypal_sand_email', sanitize_text_field(wp_unslash($_POST['paypal_sand_email'])));
				}

				if (!empty($_POST['paypal_sand_api_username'])) {
					$settings['paypal_sand_api_username'] = apply_filters('zeen101_demo_paypal_sand_api_username', sanitize_text_field(wp_unslash($_POST['paypal_sand_api_username'])));
				}

				if (!empty($_POST['paypal_sand_api_password'])) {
					$settings['paypal_sand_api_password'] = apply_filters('zeen101_demo_paypal_sand_api_password', sanitize_text_field(wp_unslash($_POST['paypal_sand_api_password'])));
				}

				if (!empty($_POST['paypal_sand_api_secret'])) {
					$settings['paypal_sand_api_secret'] = apply_filters('zeen101_demo_paypal_sand_api_secret', sanitize_text_field(wp_unslash($_POST['paypal_sand_api_secret'])));
				}

				if (!empty($_POST['leaky_paywall_currency'])) {
					$settings['leaky_paywall_currency'] = sanitize_text_field(wp_unslash($_POST['leaky_paywall_currency']));
				}

				if (!empty($_POST['leaky_paywall_currency_position'])) {
					$settings['leaky_paywall_currency_position'] = sanitize_text_field(wp_unslash($_POST['leaky_paywall_currency_position']));
				}

				if (!empty($_POST['leaky_paywall_thousand_separator'])) {
					$settings['leaky_paywall_thousand_separator'] = sanitize_text_field(wp_unslash($_POST['leaky_paywall_thousand_separator']));
				}

				if (!empty($_POST['leaky_paywall_decimal_separator'])) {
					$settings['leaky_paywall_decimal_separator'] = sanitize_text_field(wp_unslash($_POST['leaky_paywall_decimal_separator']));
				}

				if (isset($_POST['leaky_paywall_decimal_number'])) {
					$settings['leaky_paywall_decimal_number'] = sanitize_text_field(wp_unslash($_POST['leaky_paywall_decimal_number']));
				}
			}

			$settings = apply_filters('leaky_paywall_update_settings_settings', $settings, $current_tab);

			$this->update_settings($settings);

			do_action('leaky_paywall_update_settings', $settings, $current_tab, $current_section);

			return true;
		}

		/**
		 * Sanitize level settings
		 *
		 * @param array $levels The levels to sanitize.
		 * @return array
		 */
		public function sanitize_levels($levels)
		{
			$text_fields     = array('label', 'deleted', 'price', 'subscription_length_type', 'interval_count', 'interval', 'hide_subscribe_card', 'hide_registration_form');
			$textarea_fields = array('description', 'registration_form_description');

			foreach ($levels as $i => $level) {

				foreach ($level as $key => $value) {

					if (in_array($key, $text_fields)) {
						$levels[$i][$key] = sanitize_text_field(wp_unslash($value));
					}

					if (in_array($key, $textarea_fields)) {
						$levels[$i][$key] = wp_kses_post(wp_unslash($value));
					}
				}

				if (isset($levels[$i]['price'])) {
					$levels[$i]['price'] = leaky_paywall_sanitize_price($levels[$i]['price']);
				}

				// A level saved as "Forever" (unlimited) hides its interval inputs in
				// the admin UI but still submits their last values. Zero them here so
				// stale interval data cannot reach leaky_paywall_set_expiration_date()
				// or anything else downstream that reads the level config.
				if (isset($levels[$i]['subscription_length_type']) && 'unlimited' === $levels[$i]['subscription_length_type']) {
					$levels[$i]['interval_count'] = 0;
					$levels[$i]['interval']       = '';
				}

				// Always write post_types, even when the level was saved with every
				// access row removed. Omitting the key leaves the level unreadable to
				// the access resolver instead of simply granting nothing.
				$levels[$i]['post_types'] = isset($level['post_types']) && is_array($level['post_types'])
					? $this->sanitize_level_post_types($level['post_types'])
					: array();
			}

			return $levels;
		}

		/**
		 * Sanitize level settings
		 *
		 * @param array $levels The levels to sanitize.
		 * @return array
		 */
		public function sanitize_level($level_id, $level)
		{
			$text_fields     = array('label', 'deleted', 'price', 'subscription_length_type', 'interval_count', 'interval', 'hide_subscribe_card', 'hide_registration_form');
			$textarea_fields = array('description', 'registration_form_description');

			// Unslash the whole level, not just core's own fields. Extensions add
			// their own fields to a level (Trials' redemption message, Per Level
			// Emails' subject) and those were saved with WordPress' slashes, so an
			// apostrophe showed as "You\'ve" and gained another backslash on every save.
			$level = wp_unslash($level);

			foreach ($level as $key => $value) {

				if (in_array($key, $text_fields)) {
					$level[$key] = sanitize_text_field($value);
				}

				if (in_array($key, $textarea_fields)) {
					$level[$key] = wp_kses_post($value);
				}
			}

			// "$27" was saved as typed, and read as a free level at checkout.
			if (isset($level['price'])) {
				$level['price'] = leaky_paywall_sanitize_price($level['price']);
			}

			// A level saved as "Forever" (unlimited) hides its interval inputs in the
			// admin UI but still submits their last values. Zero them here so stale
			// interval data cannot reach leaky_paywall_set_expiration_date() or
			// anything else downstream that reads the level config.
			if (isset($level['subscription_length_type']) && 'unlimited' === $level['subscription_length_type']) {
				$level['interval_count'] = 0;
				$level['interval']       = '';
			}

			// Always write post_types, even when the level was saved with every
			// access row removed. Omitting the key leaves the level unreadable to
			// the access resolver instead of simply granting nothing.
			$level['post_types'] = isset($level['post_types']) && is_array($level['post_types'])
				? $this->sanitize_level_post_types($level['post_types'])
				: array();

			return $level;
		}

		/**
		 * Sanitize level post types
		 *
		 * @param array $post_types The post types to sanitize.
		 */
		public function sanitize_level_post_types($post_types)
		{
			foreach ($post_types as $i => $rules) {
				foreach ($rules as $key => $rule) {
					$post_types[$i][$key] = sanitize_text_field($rule);
				}
			}

			return $post_types;
		}

		/**
		 * Sanitize restriction settings
		 *
		 * @param array $restrictions restrictions settings.
		 * @return array
		 */
		public function sanitize_restrictions($restrictions)
		{
			foreach ($restrictions as $i => $restriction) {

				foreach ($restriction as $key => $value) {

					$restrictions[$i][$key] = array_map('sanitize_text_field', $value);
				}
			}

			return $restrictions;
		}

		/**
		 * Note any gateway that was just switched off and still has subscribers
		 * on it, for the notice shown on the Payments tab after saving.
		 *
		 * @param array $previous Gateways enabled before this save.
		 * @param array $current  Gateways enabled after this save.
		 */
		/**
		 * The Stripe key and signing secret fields on the Payments tab, with
		 * the prefixes a real value for each one starts with.
		 *
		 * @return array
		 */
		private function get_stripe_key_fields()
		{
			return array(
				'live_publishable_key' => array(
					'label'    => __('Live Publishable Key', 'leaky-paywall'),
					'prefixes' => array('pk_live_'),
					'filter'   => 'zeen101_demo_stripe_live_publishable_key',
				),
				'live_secret_key'      => array(
					'label'    => __('Live Secret Key', 'leaky-paywall'),
					'prefixes' => array('sk_live_', 'rk_live_'),
					'filter'   => 'zeen101_demo_stripe_live_secret_key',
				),
				'test_publishable_key' => array(
					'label'    => __('Test Publishable Key', 'leaky-paywall'),
					'prefixes' => array('pk_test_'),
					'filter'   => 'zeen101_demo_stripe_test_publishable_key',
				),
				'test_secret_key'      => array(
					'label'    => __('Test Secret Key', 'leaky-paywall'),
					'prefixes' => array('sk_test_', 'rk_test_'),
					'filter'   => 'zeen101_demo_stripe_test_secret_key',
				),
				'test_signing_secret'  => array(
					'label'    => __('Test Signing Secret', 'leaky-paywall'),
					'prefixes' => array('whsec_'),
					'filter'   => '',
				),
				'live_signing_secret'  => array(
					'label'    => __('Live Signing Secret', 'leaky-paywall'),
					'prefixes' => array('whsec_'),
					'filter'   => '',
				),
			);
		}

		/**
		 * @param string $value    Submitted value.
		 * @param array  $prefixes Prefixes a valid value starts with.
		 * @return bool
		 */
		private function stripe_key_has_prefix($value, $prefixes)
		{
			foreach ($prefixes as $prefix) {
				if (0 === strpos($value, $prefix)) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Remember which Stripe fields were not saved, so the Payments tab can
		 * name them when it renders.
		 *
		 * @param array $fields Rejected field names.
		 */
		private function queue_stripe_key_notice($fields)
		{
			if (empty($fields)) {
				return;
			}

			set_transient('leaky_paywall_stripe_key_notice_' . get_current_user_id(), $fields, MINUTE_IN_SECONDS * 5);
		}

		private function queue_gateway_removed_notice($previous, $current)
		{

			$removed = array_diff($previous, $current);

			if (empty($removed)) {
				return;
			}

			$notice = array();
			$labels = leaky_paywall_get_payment_gateways();

			foreach ($removed as $gateway) {

				// PayPal has been stored under both spellings over the years.
				$slugs = in_array($gateway, array('paypal_standard', 'paypal-standard'), true)
					? array('paypal_standard', 'paypal-standard')
					: array($gateway);

				$count = leaky_paywall_count_subscribers_by_gateway($slugs);

				if ($count < 1) {
					continue; // nothing to reassure them about.
				}

				// The registered label is what the publisher just unchecked, so
				// it is the name they will recognise in the notice.
				$name = isset($labels[$gateway]['label'])
					? $labels[$gateway]['label']
					: leaky_paywall_translate_payment_gateway_slug_to_name($gateway);

				$notice[] = array(
					'slug'  => $gateway,
					'name'  => $name,
					'count' => $count,
				);
			}

			if (empty($notice)) {
				return;
			}

			set_transient('leaky_paywall_gateway_removed_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS * 5);
		}

		/**
		 * Update Leaky Paywall options
		 *
		 * @param array $settings Leaky Paywall options data.
		 * @since 1.0.0
		 */
		public function update_settings($settings)
		{
			update_option('issuem-leaky-paywall', $settings);
			if ($this->is_site_wide_enabled()) {
				update_site_option('issuem-leaky-paywall', $settings);
			}
		}


		/**
		 * Check if Leaky Paywall MultiSite options are enabled
		 *
		 * @since 4.19
		 */
		public function is_site_wide_enabled()
		{
			return (is_multisite()) ? get_site_option('issuem-leaky-paywall-site-wide') : false;
		}

		/**
		 * Check if the current site has a caching plugin or known managed hosting setup
		 *
		 * @since 4.14.0
		 */
		public function check_for_caching()
		{
			$found = false;

			include_once ABSPATH . 'wp-admin/includes/plugin.php';

			$checks = array(
				'wp-rocket/wp-rocket.php',
				'litespeed-cache/litespeed-cache.php',
				'wp-fastest-cache/wpFastestCache.php',
				'w3-total-cache/w3-total-cache.php',
				'wp-optimize/wp-optimize.php',
				'autoptimize/autoptimize.php',
				'cache-enabler/cache-enabler.php',
				'wp-super-cache/wp-cache.php',
				'hummingbird-performance/wp-hummingbird.php',
			);

			foreach ($checks as $check) {
				if (is_plugin_active($check)) {
					$found = true;
				}
			}

			return $found;
		}

		/**
		 * Allow for script tags in the subscribe and upgrade nags
		 *
		 * @since 4.19.1
		 */
		public function allowed_html()
		{
			$html_allowed = wp_kses_allowed_html('post');
			$html_allowed['script'] = array();
			$html_allowed['a']['onclick'] = 1;

			return $html_allowed;
		}

		public function get_connect_url()
		{
			$api_key = leaky_paywall_ensure_app_api_key();

			$state = wp_generate_password(32, false, false);
			set_transient('lp_connect_state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS);

			$return_url = add_query_arg(
				array(
					'page'             => 'leaky-paywall-settings',
					'tab'              => 'payments',
					'lp_connect_state' => $state,
				),
				admin_url('admin.php')
			);

			$refresh_url = add_query_arg(
				array(
					'page'             => 'leaky-paywall-settings',
					'tab'              => 'payments',
					'connect_refresh'  => 'true',
					'lp_connect_state' => $state,
				),
				admin_url('admin.php')
			);

			$base_url = apply_filters('leaky_paywall_app_url', 'https://app.leakypaywall.com');

			return add_query_arg(
				array(
					'api_key'              => $api_key,
					'live_mode'            => 1,
					'lp_connect_state'     => $state,
					'customer_site_url'    => urlencode($return_url),
					'customer_refresh_url' => urlencode($refresh_url),
				),
				$base_url . '/api/v1/connect/init'
			);
		}

		public function get_disconnect_url()
		{
			$url = add_query_arg(
				array(
					'page'      => 'leaky-paywall-settings',
					'tab'       => 'payments',
					'action' 	=> 'lp_stripe_disconnect'
				),
				admin_url('admin.php')
			);

			return wp_nonce_url($url, 'lp_stripe_disconnect_action');
		}
	}
