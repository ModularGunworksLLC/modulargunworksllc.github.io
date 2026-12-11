<?php
/**
 * Template: State Restrictions
 */
get_header();

$ban_suppressor = array( 'California', 'Delaware', 'Hawaii', 'Illinois', 'Massachusetts', 'New Jersey', 'New York', 'Rhode Island', 'Washington, D.C.' );
$ban_sbr_sbs    = array( 'California', 'Hawaii', 'Illinois', 'Massachusetts', 'New Jersey', 'New York', 'Rhode Island', 'Washington, D.C.' );
$reg_states     = array(
	'Alaska', 'Colorado', 'Connecticut', 'Georgia', 'Michigan', 'Mississippi', 'Montana',
	'Nevada', 'North Carolina', 'North Dakota', 'Ohio', 'Oregon', 'Pennsylvania', 'Washington', 'Wisconsin',
);
?>
<main>
  <h1 class="page-title"><?php esc_html_e( 'State Restrictions', 'modulargunworks' ); ?></h1>
  <div class="content-section">
    <p><strong><?php esc_html_e( 'Last Updated: November 2026', 'modulargunworks' ); ?></strong></p>

    <p><?php esc_html_e( 'Firearms, ammunition, silencers, short-barreled rifles (SBRs), short-barreled shotguns (SBSs), magazines, and certain accessories are subject to strict federal, state, and local laws. Modular Gunworks LLC cannot complete a sale when the billing address, shipping address, or end-user residency is in a jurisdiction where the item is prohibited or where state law restricts direct transfer.', 'modulargunworks' ); ?></p>

    <h2><?php esc_html_e( 'Silencers / Suppressors: Possession Banned', 'modulargunworks' ); ?></h2>
    <p><?php echo esc_html( implode( ', ', $ban_suppressor ) ); ?>.</p>

    <h2><?php esc_html_e( 'Short-Barreled Rifles & Shotguns: Possession Banned', 'modulargunworks' ); ?></h2>
    <p><?php echo esc_html( implode( ', ', $ban_sbr_sbs ) ); ?>.</p>
    <p><?php esc_html_e( '(Note: Delaware bans silencers; short-barreled rifles and shotguns are treated separately under Delaware law and are not on this ban list.)', 'modulargunworks' ); ?></p>

    <h2><?php esc_html_e( 'States Requiring Separate State-Level NFA Registration / Approval', 'modulargunworks' ); ?></h2>
    <p><?php esc_html_e( 'The following states condition lawful possession on state-mandated federal registration or separate ATF approval workflows. We do not offer Form 4473-only website sales of silencers, SBRs, or SBSs into these states:', 'modulargunworks' ); ?></p>
    <p><?php echo esc_html( implode( ', ', $reg_states ) ); ?>.</p>

    <h2><?php esc_html_e( 'How NFA & Firearm Checkout Works', 'modulargunworks' ); ?></h2>
    <p><?php
		printf(
			wp_kses(
				__( 'Where state law allows, suppressors check out like standard firearms: ship to a verified licensed FFL in your home state (or pick up at our Huntsville, Alabama counter for Alabama residents and qualifying active-duty military with Alabama PCS orders), complete ATF Form 4473, and pass a NICS background check (age 21+ required). Short-barreled rifles (SBRs) and short-barreled shotguns (SBSs) require an approved ATF Form 4 ($0 tax) prior to transfer. See our <a href="%s">FFL Transfers & Pickup Policy</a> for full counter details.', 'modulargunworks' ),
				array( 'a' => array( 'href' => array() ) )
			),
			esc_url( home_url( '/ffl-transfers-policy/' ) )
		);
	?></p>
    <p><?php esc_html_e( 'Our checkout system verifies both billing and shipping jurisdictions. Because local county and municipal ordinances can be stricter than state law, Modular Gunworks LLC reserves the right to refuse or cancel any order where compliance is restricted or unclear. Machine guns and destructive devices are not sold through our online catalog.', 'modulargunworks' ); ?></p>

    <h2><?php esc_html_e( 'Other Firearms, Magazines & Ammunition Restrictions', 'modulargunworks' ); ?></h2>
    <ul>
      <li><strong><?php esc_html_e( 'Magazines:', 'modulargunworks' ); ?></strong> <?php esc_html_e( 'We do not ship standard-capacity magazines to states or municipalities with magazine capacity limits (including California, Colorado, Connecticut, Delaware, Hawaii, Illinois, Maryland, Massachusetts, New Jersey, New York, Oregon, Rhode Island, Vermont, Washington, and Washington, D.C.) unless specifically exempt under state law.', 'modulargunworks' ); ?></li>
      <li><strong><?php esc_html_e( 'Ammunition:', 'modulargunworks' ); ?></strong> <?php esc_html_e( 'We do not ship ammunition to Alaska, Hawaii, Washington, D.C., or jurisdictions requiring FFL transfer or state ammunition permits (including California, Connecticut, Illinois, Massachusetts, New Jersey, and New York) unless all statutory FFL/permit verification requirements are satisfied prior to shipment.', 'modulargunworks' ); ?></li>
      <li><strong><?php esc_html_e( 'Buyer Responsibility & Canceled Orders:', 'modulargunworks' ); ?></strong> <?php esc_html_e( 'You are solely responsible for knowing and complying with all federal, state, and local laws where you reside and where your receiving FFL is located. Orders placed in violation of state or local restrictions are subject to cancellation and refund minus non-refundable payment processing fees.', 'modulargunworks' ); ?></li>
    </ul>

    <h2><?php esc_html_e( 'Questions', 'modulargunworks' ); ?></h2>
    <p><?php
		printf(
			wp_kses(
				__( 'If you are unsure whether an item is compliant in your state or municipality, please contact us at <a href="mailto:info@modulargunworks.com">info@modulargunworks.com</a> or call (256) 384-3852 before placing an order. This page is a compliance summary for our website sales and does not constitute legal advice.', 'modulargunworks' ),
				array( 'a' => array( 'href' => array() ) )
			),
			'mailto:info@modulargunworks.com'
		);
	?></p>
  </div>
</main>
<style>
.content-section { max-width: 800px; }
.content-section h2 { font-size: 1.25rem; margin: 1.5rem 0 .5rem; }
.content-section p, .content-section ul { color: #666; line-height: 1.6; margin-bottom: 1rem; }
.content-section ul { padding-left: 1.5rem; }
.content-section li { margin-bottom: 0.5rem; }
.content-section a { color: var(--color-primary, #a52a2a); font-weight: 600; }
</style>
<?php get_footer(); ?>
