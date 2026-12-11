<?php
/**
 * Template: Order Status
 */
get_header();
?>
<main>
  <section class="contact-hero">
    <h1 class="page-title"><?php esc_html_e( 'Order Status', 'modulargunworks' ); ?></h1>
    <p class="contact-hero-subtitle"><?php esc_html_e( 'Track your Modular Gunworks LLC orders, check fulfillment progress, or request a status update from our Huntsville, Alabama team.', 'modulargunworks' ); ?></p>
  </section>

  <div class="contact-wrapper">
    <div class="contact-info contact-card">
      <h2><?php esc_html_e( 'Order Status & Tracking Guide', 'modulargunworks' ); ?></h2>
      <p class="contact-intro"><strong><?php esc_html_e( 'Last Updated:', 'modulargunworks' ); ?></strong> <?php esc_html_e( 'November 2026', 'modulargunworks' ); ?></p>
      
      <div class="info-item" style="display:block;border-bottom:0;padding-bottom:0;">
        <div class="info-content">
          <h3><?php esc_html_e( 'How Order Processing & Tracking Works', 'modulargunworks' ); ?></h3>
          <ul style="margin:0.75rem 0 1.25rem 1.25rem;padding:0;line-height:1.6;">
            <li style="margin-bottom:0.75rem;"><strong><?php esc_html_e( 'Accessories, Parts & Gear:', 'modulargunworks' ); ?></strong> <?php esc_html_e( 'In-stock non-regulated items ship directly to your shipping address. Carrier tracking numbers are emailed automatically once your package leaves our facility.', 'modulargunworks' ); ?></li>
            <li style="margin-bottom:0.75rem;"><strong><?php esc_html_e( 'Firearms & Suppressors (Shipped to an FFL):', 'modulargunworks' ); ?></strong> <?php esc_html_e( 'Firearm orders require FFL license verification from your receiving dealer before shipment. Tracking information is sent once your firearm ships to your selected FFL.', 'modulargunworks' ); ?></li>
            <li style="margin-bottom:0.75rem;"><strong><?php esc_html_e( 'Huntsville Counter Pickups & Transfers:', 'modulargunworks' ); ?></strong> <?php esc_html_e( 'If you selected local pickup in Huntsville or sent an inbound transfer to us, please wait for our direct arrival and intake confirmation message, rather than carrier tracking alerts, before arriving for pickup.', 'modulargunworks' ); ?></li>
          </ul>
        </div>
      </div>

      <div class="info-item" style="border-top:1px solid #eee;padding-top:1rem;margin-top:1rem;">
        <span class="info-icon"><i class="fas fa-envelope"></i></span>
        <div class="info-content">
          <h3><?php esc_html_e( 'Need Assistance?', 'modulargunworks' ); ?></h3>
          <p><?php esc_html_e( 'Contact Modular Gunworks LLC at', 'modulargunworks' ); ?> <a href="mailto:info@modulargunworks.com">info@modulargunworks.com</a> <?php esc_html_e( 'or call', 'modulargunworks' ); ?> <a href="tel:2563843852">(256) 384-3852</a> <?php esc_html_e( 'during business hours (Monday through Friday 9:00 AM to 6:00 PM CT, Saturday 10:00 AM to 4:00 PM CT).', 'modulargunworks' ); ?></p>
        </div>
      </div>
    </div>

    <div class="contact-form-section contact-card">
      <h2><?php esc_html_e( 'Order Status Request', 'modulargunworks' ); ?></h2>
      <p class="contact-intro"><?php esc_html_e( 'Checked out as a guest or need help locating your tracking details? Submit your inquiry below and our team will send you a prompt update.', 'modulargunworks' ); ?></p>
      <?php if ( shortcode_exists( 'contact-form-7' ) ) : ?>
        <?php echo do_shortcode( '[contact-form-7 id="165161" title="Order Status Request"]' ); ?>
      <?php else : ?>
        <p class="contact-plugin-note">
          <?php esc_html_e( 'Contact Form 7 is required for this form.', 'modulargunworks' ); ?>
        </p>
      <?php endif; ?>
      <p class="contact-direct-email"><?php esc_html_e( 'Prefer direct email?', 'modulargunworks' ); ?> <a href="mailto:info@modulargunworks.com">info@modulargunworks.com</a></p>
    </div>
  </div>
</main>
<style>
.contact-hero{max-width:1000px;margin:0 auto 1.5rem;}
.contact-hero .page-title{margin-bottom:.5rem;}
.contact-hero-subtitle{color:#555;max-width:760px;line-height:1.5;}
.contact-wrapper{display:grid;grid-template-columns:1.15fr 1fr;gap:1.5rem;max-width:1000px;margin:0 auto 2rem;}
.contact-card{background:#fff;border:1px solid #e3e3e3;border-radius:12px;padding:1.25rem 1.25rem 1rem;box-shadow:0 1px 3px rgba(0,0,0,.04);}
.contact-info h2,.contact-form-section h2{font-size:1.35rem;margin-bottom:.75rem;color:var(--color-bg-dark);}
.contact-intro{color:#555;line-height:1.45;margin-bottom:1rem;}
.info-item{display:flex;gap:.85rem;align-items:flex-start;margin-bottom:1rem;padding-bottom:1rem;border-bottom:1px solid #eee;}
.info-item:last-child{border-bottom:0;padding-bottom:0;margin-bottom:0;}
.info-icon{font-size:1.05rem;color:var(--color-primary);width:24px;margin-top:.25rem;}
.info-content h3{font-size:1.1rem;margin:0 0 .3rem;}
.info-content p{margin:.2rem 0;line-height:1.4;}
.info-content a{color:var(--color-primary);}
.contact-form-section .wpcf7{margin-top:.35rem;}
.contact-form-section .wpcf7-form p{margin:.6rem 0;}
.contact-form-section label{display:block;font-weight:600;margin-bottom:.3rem;color:#333;font-size:.95rem;}
.contact-form-section input[type="text"],
.contact-form-section input[type="email"],
.contact-form-section input[type="tel"],
.contact-form-section textarea{width:100%;max-width:100%;padding:.6rem .7rem;border:1px solid #cfcfcf;border-radius:8px;font-size:16px;}
.contact-form-section textarea{min-height:110px;resize:vertical;}
.contact-form-section .wpcf7-submit{background:var(--color-primary);color:#fff;border:0;border-radius:8px;padding:.65rem 1.1rem;font-weight:600;cursor:pointer;min-height:44px;}
.contact-form-section .wpcf7-submit:hover{background:#8b1a1a;color:#fff;}
.contact-plugin-note{background:#f9f9f9;padding:1rem;border-radius:8px;border:1px solid #ddd;color:#444;}
.contact-direct-email{margin-top:1rem;font-size:.95rem;color:#666;}
@media(max-width:900px){.contact-wrapper{grid-template-columns:1fr;}}
</style>
<?php get_footer(); ?>
