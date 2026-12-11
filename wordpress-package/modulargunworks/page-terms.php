<?php
/**
 * Template: Terms & Conditions
 */
get_header();
?>
<main>
  <h1 class="page-title"><?php esc_html_e( 'Terms of Service', 'modulargunworks' ); ?></h1>
  <div class="content-section">
    <p><strong><?php esc_html_e( 'Last Updated: November 2026', 'modulargunworks' ); ?></strong></p>
    <p><?php esc_html_e( 'These Terms govern your access to Modular Gunworks LLC’s website and your purchase or use of our products and services. Modular Gunworks LLC is a federally licensed firearms dealer (FFL/SOT) located in Huntsville, Alabama. By placing an order or using this site, you agree to these Terms and our Returns and Privacy policies.', 'modulargunworks' ); ?></p>

    <h2><?php esc_html_e( 'Eligibility & Transferee Acknowledgement', 'modulargunworks' ); ?></h2>
    <p><?php esc_html_e( 'You must comply with all applicable federal, state, and local laws. Minimum age requirements include 21+ for handguns, handgun ammunition, frames, receivers, and NFA-regulated items, and 18+ for rifles, shotguns, and rifle/shotgun ammunition, unless stricter state or local laws apply.', 'modulargunworks' ); ?></p>
    <p><?php esc_html_e( 'You represent that you are the actual transferee/purchaser, that you are not legally prohibited from receiving or possessing the items ordered, and that shipment and possession where you reside are lawful. Modular Gunworks LLC reserves the right to refuse or cancel any order if we suspect a straw purchase, fraud, or any legal or compliance violation.', 'modulargunworks' ); ?></p>

    <h2><?php esc_html_e( 'Orders, Pricing Accuracy & Payment Terms', 'modulargunworks' ); ?></h2>
    <p><?php esc_html_e( 'Pricing, availability, and product descriptions rely on live distributor feeds and catalog integrations; errors can occasionally occur despite our diligence. Prices and stock availability are subject to change without notice.', 'modulargunworks' ); ?></p>
    <p><?php esc_html_e( 'If an item’s price or availability is listed incorrectly due to manual error, distributor feed anomalies, or technical glitches, we reserve the right to cancel the order and issue a full refund for any payment collected. We will notify you promptly if an order is canceled.', 'modulargunworks' ); ?></p>
    <p><?php esc_html_e( 'All orders are subject to acceptance, inventory verification, and compliance review. Payment must be authorized and cleared before shipment or local pickup scheduling. All listed prices reflect a cash/ACH discount; credit and debit card transactions are subject to a 4% processing fee. Modular Gunworks LLC does not accept money orders.', 'modulargunworks' ); ?></p>

    <h2><?php esc_html_e( 'Firearms, Ammunition & NFA-Regulated Items', 'modulargunworks' ); ?></h2>
    <p><?php esc_html_e( 'Firearms cannot ship to a residence or P.O. box and must ship to a verified Federal Firearms Licensee (FFL) or be picked up at our Huntsville, Alabama location. You must complete an ATF Form 4473, present valid government-issued photo identification with your current physical residential address (plus PCS orders and military ID for active-duty military stationed in Alabama), and pass all required NICS or state background checks prior to transfer.', 'modulargunworks' ); ?></p>
    <p><?php esc_html_e( 'Suppressors, short-barreled rifles (SBRs), and other National Firearms Act (NFA) items are processed in strict accordance with federal ATF eForms/Form 4 regulations and state law. We refuse orders where billing, shipping, or end-user residency is in a jurisdiction that prohibits the item.', 'modulargunworks' ); ?></p>
    <p><?php esc_html_e( 'Once a firearm or NFA transfer is completed on Form 4473 and you take possession, the sale is final except as required by law or under a written warranty provided directly by the manufacturer. Ammunition and other regulated commodities are final sale; see our Returns Policy for limited exceptions involving fulfillment errors attributable to Modular Gunworks LLC.', 'modulargunworks' ); ?></p>

    <h2><?php esc_html_e( 'Used, Estate, Auction & Consignment Items', 'modulargunworks' ); ?></h2>
    <p><?php esc_html_e( 'Used, estate, auction, and consignment firearms are sold as-is with descriptive text and photographs. Buyers are encouraged to inspect items with their transferring FFL prior to completing Form 4473. Except where expressly prohibited by law, all used and consignment firearm sales are final once transferred, regardless of cosmetic wear or minor variances.', 'modulargunworks' ); ?></p>

    <h2 id="mgw-shipping-failed-transfers"><?php esc_html_e( 'Huntsville Counter Transfers, Shipping & Failed Background Checks', 'modulargunworks' ); ?></h2>
    <p><?php esc_html_e( 'Standard inbound transfer fees in Huntsville, Alabama are $20 cash ($20 plus 4% processing fee for cards) for the first firearm and $10 for each additional firearm processed on the same ATF Form 4473. Customers must wait for direct arrival and intake confirmation from Modular Gunworks LLC, rather than carrier tracking alerts, before arriving for pickup.', 'modulargunworks' ); ?></p>
    <p><?php esc_html_e( 'Incoming transfers and local orders must be picked up within 30 days of arrival notification. Items left unclaimed beyond 30 days are subject to a $10 per week storage fee unless prior written arrangements are made.', 'modulargunworks' ); ?></p>
    <p><?php esc_html_e( 'For shipped orders, risk of loss transfers to the buyer once the package is accepted by the common carrier, unless otherwise mandated by law. If we ship a firearm to another FFL and the buyer fails a background check, abandons the transfer, or refuses required documentation, the buyer is responsible for all return shipping charges, any receiving dealer fees, and a 15% restocking fee deducted from the firearm’s purchase price. Outbound shipping charges are non-refundable once an order has shipped, except where Modular Gunworks LLC made a fulfillment error.', 'modulargunworks' ); ?></p>
    <p><?php printf(
      wp_kses(
        /* translators: %1$s restrictions url, %2$s guide url, %3$s returns url */
        __( 'Compliance resources: review our <a href="%1$s">State Restrictions</a>, <a href="%2$s">Firearm Transfer Guide</a>, and <a href="%3$s">Returns Policy</a> before placing an order.', 'modulargunworks' ),
        array(
          'a' => array( 'href' => array() ),
        )
      ),
      esc_url( home_url( '/state-restrictions/' ) ),
      esc_url( home_url( '/firearm-transfer-guide/' ) ),
      esc_url( home_url( '/returns/' ) )
    ); ?></p>

    <h2><?php esc_html_e( 'Limitation of Liability', 'modulargunworks' ); ?></h2>
    <p><?php esc_html_e( 'To the maximum extent permitted by applicable law, Modular Gunworks LLC is not liable for indirect, incidental, special, consequential, or punitive damages arising from the use of our website, products, or transfer services. Where jurisdictions limit such exclusions, our liability is limited to the fullest extent enforceable by law.', 'modulargunworks' ); ?></p>

    <p><a href="<?php echo esc_url( home_url( '/contact' ) ); ?>"><?php esc_html_e( 'Contact us with questions about these Terms before placing an order.', 'modulargunworks' ); ?></a></p>
  </div>
</main>
<style>.content-section{max-width:800px;}.content-section h2{font-size:1.25rem;margin:1.5rem 0 .5rem;}.content-section p,.content-section a{color:#666;line-height:1.6;margin-bottom:1rem;} .content-section a{color:var(--color-primary,#a52a2a);font-weight:600;}</style>
<?php get_footer(); ?>
