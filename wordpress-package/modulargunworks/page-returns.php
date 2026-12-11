<?php
/**
 * Template: Returns
 */
get_header();
?>
<main>
  <h1 class="page-title"><?php esc_html_e( 'Returns & Final Sales', 'modulargunworks' ); ?></h1>
  <div class="content-section">
    <p><strong><?php esc_html_e( 'Last Updated: November 2026', 'modulargunworks' ); ?></strong></p>
    <p><?php echo wp_kses_post( __( 'Modular Gunworks LLC is committed to transparent policies and strict compliance with federal, state, and local firearms laws. Because of safety, regulatory, and chain-of-custody requirements, firearms, NFA items, and ammunition are final sale once transferred or shipped.', 'modulargunworks' ) ); ?></p>

    <h2><?php esc_html_e( 'Firearms, NFA Items & Ammunition', 'modulargunworks' ); ?></h2>
    <p><?php esc_html_e( 'All firearm, suppressor, NFA item, and ammunition sales are final once ATF Form 4473 transfer paperwork is completed or once ammunition leaves our facility via common carrier.', 'modulargunworks' ); ?></p>
    <p><?php esc_html_e( 'Please inspect your firearm or NFA item thoroughly at our Huntsville counter or at your receiving FFL dealer before completing ATF Form 4473. Once the transfer is approved and you take possession, the firearm cannot be returned or exchanged due to buyer\'s remorse or cosmetic preferences. Any functional or mechanical issues discovered after transfer are covered strictly under the manufacturer\'s written warranty.', 'modulargunworks' ); ?></p>
    <p><?php esc_html_e( 'For used, estate, consignment, or auction listings, we provide detailed descriptions and photographs prior to purchase. By completing the Form 4473 transfer, you acknowledge that you inspected and accepted the item in its current condition.', 'modulargunworks' ); ?></p>

    <h2><?php esc_html_e( 'Failed Background Checks & Refused Transfers', 'modulargunworks' ); ?></h2>
    <p><?php esc_html_e( 'If you fail a NICS or state background check, abandon a transfer, or fail to provide valid government-issued identification required to complete Form 4473, the firearm cannot be transferred. For orders shipped to another FFL dealer, the buyer is responsible for all return shipping costs, any receiving dealer fees, and a 15% restocking fee deducted from the firearm\'s purchase price. Outbound shipping charges and payment processing fees are non-refundable once an order has shipped.', 'modulargunworks' ); ?></p>

    <h2><?php esc_html_e( 'Eligible Accessories & Non-Regulated Merchandise', 'modulargunworks' ); ?></h2>
    <p><?php esc_html_e( 'Non-regulated accessories, optics, gear, and parts (excluding ammunition, primers, powder, and hazmat-restricted items) may be returned within 30 days of delivery provided the item is unused, uninstalled, and in its original, undamaged factory packaging with all included manuals and hardware.', 'modulargunworks' ); ?></p>

    <p><?php esc_html_e( 'To request a return:', 'modulargunworks' ); ?></p>
    <ol>
      <li><?php echo wp_kses_post( __( 'Email <a href="mailto:info@modulargunworks.com">info@modulargunworks.com</a> or call (256) 384-3852 with your order number and reason for return before shipping anything back.', 'modulargunworks' ) ); ?></li>
      <li><?php esc_html_e( 'We will issue a written Return Merchandise Authorization (RMA) and return shipping instructions. Packages sent without an approved RMA may be refused.', 'modulargunworks' ); ?></li>
      <li><?php esc_html_e( 'Approved returns for non-defective items are subject to return shipping costs and a 15% restocking fee unless the return is due to a fulfillment error by Modular Gunworks LLC. Refunds are processed within 5 to 7 business days after we receive and inspect the returned item.', 'modulargunworks' ); ?></li>
    </ol>

    <h2><?php esc_html_e( 'Damaged or Incorrect Shipments', 'modulargunworks' ); ?></h2>
    <p><?php esc_html_e( 'Please inspect all packages immediately upon delivery. If an item arrives damaged in transit or if you received an incorrect item due to our error, contact us within 48 hours at info@modulargunworks.com with photos of the outer shipping box, packaging, and item so we can file a carrier claim or arrange a replacement at no cost to you.', 'modulargunworks' ); ?></p>

    <h2><?php esc_html_e( 'Need Help?', 'modulargunworks' ); ?></h2>
    <p><?php echo wp_kses_post( __( 'Contact our team at <a href="mailto:info@modulargunworks.com">info@modulargunworks.com</a> or call (256) 384-3852 before placing an order or initiating a return.', 'modulargunworks' ) ); ?></p>
  </div>
</main>
<style>.content-section{max-width:800px;}.content-section h2{font-size:1.25rem;margin:1.5rem 0 .5rem;}.content-section p,.content-section ol,.content-section li{color:#666;line-height:1.6;margin-bottom:1rem;}.content-section ol{padding-left:1.5rem;}</style>
<?php get_footer(); ?>
