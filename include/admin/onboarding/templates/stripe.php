<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// A site already taking payments with its own Stripe keys is never offered Connect:
// completing it would replace those keys with the platform's.
$has_own_keys = leaky_paywall_has_own_live_stripe_keys();

if ( ! $has_own_keys ) {
	$onboarding  = new Leaky_Paywall_Onboarding();
	$connect_url = $onboarding->get_connect_url();
}
?>
<div id="leaky-paywall-onboarding--stripe" class="leaky-paywall-onboarding--step">

	<?php if ( $has_own_keys ) { ?>

		<h2>Stripe Is Already Set Up</h2>
		<p>This site already accepts payments with your own Stripe keys, so there is nothing to connect. You can manage them anytime in Leaky Paywall &gt; Settings &gt; Payments.</p>

		<div class="leaky-paywall-onboarding--step--actions" style="margin-top: 40px;">
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=leaky-paywall-setup&step=email' ) ); ?>" class="button-primary large leaky-paywall-onboarding--continue">Continue <i class="dashicons dashicons-arrow-right-alt"></i></a></p>
		</div>

	<?php } else { ?>

		<h2>Connect Your Stripe Account (optional)</h2>
		<p>Connect your Stripe account to start accepting payments. Stripe securely processes credit cards and deposits funds directly into your bank account.</p>
		<p>With Leaky Paywall, a 10% revenue share is applied to payments. There are no setup fees, monthly fees, or hidden charges.</p>
		<p>As your publication grows, you can <a target="_blank" href="https://leakypaywall.com/upgrade-to-leaky-paywall-pro/?utm_source=WordPress&utm_medium=onboarding&utm_content=upgrade-to-pro&utm_campaign=lp">upgrade to a paid Leaky Paywall plan</a> at any time to reduce or remove the revenue share.</p>

		<div class="leaky-paywall-onboarding--stripe-connect">
			<p><a href="<?php echo esc_url($connect_url); ?>" class="button-primary large">Connect to Stripe <i class="dashicons dashicons-arrow-right-alt"></i></a></p>
			<p style="color: #666; margin-top: 20px;">You will be redirected to Stripe to complete the connection, then brought back to continue setup.</p>
		</div>

		<div class="leaky-paywall-onboarding--step--actions" style="margin-top: 40px;">
			<p style="font-size:16px;"><a href="<?php echo esc_url(admin_url('admin.php?page=leaky-paywall-setup&step=email')); ?>" class="leaky-paywall-onboarding--continue">Skip this step</a></p>
		</div>

	<?php } ?>

</div>
