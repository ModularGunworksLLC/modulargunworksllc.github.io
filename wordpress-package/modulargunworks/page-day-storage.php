<?php
/**
 * Template Name: Day Storage (Staging)
 * Template Post Type: page
 *
 * Private staging until MGW_DAY_STORAGE_PUBLIC / admin go-live.
 */
get_header();
$agreement_url = home_url( '/day-storage-agreement/' );
$error         = isset( $_GET['day_storage_error'] ) ? sanitize_text_field( wp_unslash( $_GET['day_storage_error'] ) ) : '';
$ok            = isset( $_GET['day_storage'] ) && 'ok' === $_GET['day_storage'];
$token         = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
$staging       = ! modulargunworks_day_storage_is_public();
?>
<main class="day-storage-page">
  <?php if ( $staging ) : ?>
  <div class="ds-staging-banner" role="status">
    <strong>STAGING - not public.</strong> Counsel review watermark. Visible to administrators only until go-live.
  </div>
  <?php endif; ?>

  <div class="page-hero ds-hero">
    <div class="icon"><i class="fas fa-box-open" aria-hidden="true"></i></div>
    <h1><?php esc_html_e( 'Day Storage', 'modulargunworks' ); ?></h1>
    <p><?php esc_html_e( 'Same-day lock-box hold at our licensed Huntsville FFL. You lock the box and keep the key.', 'modulargunworks' ); ?></p>
    <span class="badge"><i class="fas fa-key" aria-hidden="true"></i> <?php esc_html_e( 'Same-day · you keep the key', 'modulargunworks' ); ?></span>
  </div>

  <div class="section pricing-box">
    <h2><i class="fas fa-tag" aria-hidden="true"></i> <?php esc_html_e( 'Fees', 'modulargunworks' ); ?></h2>
    <p class="price-line">$35 - <?php esc_html_e( 'first firearm', 'modulargunworks' ); ?></p>
    <p class="price-line">$10 - <?php esc_html_e( 'each additional firearm (same visit)', 'modulargunworks' ); ?></p>
    <p class="price-note"><?php esc_html_e( 'Payment is due at drop-off or as stated on your confirmation. Submitting a request does not guarantee acceptance - we confirm or decline each booking.', 'modulargunworks' ); ?></p>
  </div>

  <div class="section">
    <h2><?php esc_html_e( 'How it works', 'modulargunworks' ); ?></h2>
    <ol class="ds-steps">
      <li><?php esc_html_e( 'Request Day Storage and acknowledge the agreement.', 'modulargunworks' ); ?></li>
      <li><?php esc_html_e( 'We confirm or decline your booking (email + status link).', 'modulargunworks' ); ?></li>
      <li><?php esc_html_e( 'Bring unloaded Title I firearm(s) and photo ID to our licensed premises.', 'modulargunworks' ); ?></li>
      <li><?php esc_html_e( 'You place each firearm in our lockable box, lock it, and keep the only key.', 'modulargunworks' ); ?></li>
      <li><?php esc_html_e( 'Return by your reclaim-by deadline, unlock yourself, and leave.', 'modulargunworks' ); ?></li>
    </ol>
  </div>

  <div class="section ds-policy">
    <h2><?php esc_html_e( 'Day Storage policy', 'modulargunworks' ); ?></h2>
    <p class="ds-draft-note"><?php esc_html_e( 'Draft for counsel review - not final.', 'modulargunworks' ); ?></p>
    <p><?php esc_html_e( 'Modular Gunworks LLC offers same-day Day Storage at our licensed FFL premises in the Huntsville, Alabama area.', 'modulargunworks' ); ?></p>
    <h3><?php esc_html_e( 'How Day Storage works', 'modulargunworks' ); ?></h3>
    <ul>
      <li><?php esc_html_e( 'You bring your unloaded Title I firearm(s) to our licensed business premises.', 'modulargunworks' ); ?></li>
      <li><?php esc_html_e( 'You personally place each firearm into a lockable storage box or locker we provide.', 'modulargunworks' ); ?></li>
      <li><?php esc_html_e( 'You lock the container and keep the only key or sole means of access.', 'modulargunworks' ); ?></li>
      <li><?php esc_html_e( 'We place the locked container on a secure shelf on the licensed premises. We do not open it during a normal Day Storage visit.', 'modulargunworks' ); ?></li>
      <li><?php esc_html_e( 'You return by the reclaim-by deadline, unlock yourself, and leave with your firearm(s).', 'modulargunworks' ); ?></li>
    </ul>
    <h3><?php esc_html_e( 'Federal recordkeeping (normal reclaim)', 'modulargunworks' ); ?></h3>
    <p><?php esc_html_e( 'When you place, lock, and retain the sole means of access on our licensed premises, we do not take the firearm into our inventory for that visit. On a normal on-time reclaim where we have not accessed the container, Form 4473 and NICS are not required under ATF guidance for this locker-style arrangement (ATF July 2023 open letter - Method 1).', 'modulargunworks' ); ?></p>
    <h3><?php esc_html_e( 'If we must access the container', 'modulargunworks' ); ?></h3>
    <p><?php esc_html_e( 'If you miss the reclaim-by deadline or we otherwise must access the locked container (including cutting a lock), that access is treated as our acquisition. We will record the firearm as required and complete Form 4473 and NICS before return. Alabama’s Houston/Hunter Act may provide civil immunity for a lawful return after we have taken possession; it does not replace federal 4473/NICS. Additional fees may apply.', 'modulargunworks' ); ?></p>
    <h3><?php esc_html_e( 'What we do not accept', 'modulargunworks' ); ?></h3>
    <ul>
      <li><?php esc_html_e( 'NFA items (suppressors, SBRs, SBSs, machineguns, AOWs, etc.)', 'modulargunworks' ); ?></li>
      <li><?php esc_html_e( 'Loaded firearms', 'modulargunworks' ); ?></li>
      <li><?php esc_html_e( 'Firearms you are not legally allowed to possess', 'modulargunworks' ); ?></li>
    </ul>
  </div>

  <div class="section">
    <h2><?php esc_html_e( 'Common questions', 'modulargunworks' ); ?></h2>
    <div class="ffl-faq">
      <div class="ffl-faq-item">
        <h3><?php esc_html_e( 'Do I need a Form 4473 for Day Storage?', 'modulargunworks' ); ?></h3>
        <p><?php esc_html_e( 'Not for a normal on-time reclaim when you locked the container, kept the only key, and we did not open it. If we must access the container (for example after a missed deadline), Form 4473 and NICS apply before return.', 'modulargunworks' ); ?></p>
      </div>
      <div class="ffl-faq-item">
        <h3><?php esc_html_e( 'Is “confirmed” an ATF background-check approval?', 'modulargunworks' ); ?></h3>
        <p><?php esc_html_e( 'No. When we confirm or decline, we are accepting or refusing the booking - not a NICS result.', 'modulargunworks' ); ?></p>
      </div>
      <div class="ffl-faq-item">
        <h3><?php esc_html_e( 'Can I store a suppressor or other NFA item?', 'modulargunworks' ); ?></h3>
        <p><?php esc_html_e( 'No. Our Day Storage service does not accept NFA items.', 'modulargunworks' ); ?></p>
      </div>
      <div class="ffl-faq-item">
        <h3><?php esc_html_e( 'What if I’m late?', 'modulargunworks' ); ?></h3>
        <p><?php esc_html_e( 'Contact us immediately. Past the reclaim-by deadline we may access the container, which can require cutting the lock, recording an acquisition, and completing Form 4473 / NICS before return.', 'modulargunworks' ); ?></p>
      </div>
    </div>
  </div>

  <div class="section ds-request" id="request">
    <h2><?php esc_html_e( 'Request Day Storage', 'modulargunworks' ); ?></h2>

    <?php if ( $ok ) : ?>
      <div class="ds-alert ds-alert-ok">
        <p><strong><?php esc_html_e( 'Request received.', 'modulargunworks' ); ?></strong> <?php esc_html_e( 'We will confirm or decline by email. Status starts as Pending review.', 'modulargunworks' ); ?></p>
        <?php if ( $token ) : ?>
          <p><a href="<?php echo esc_url( modulargunworks_day_storage_status_url( $token ) ); ?>"><?php esc_html_e( 'Check your request status', 'modulargunworks' ); ?></a></p>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ( $error ) : ?>
      <div class="ds-alert ds-alert-err">
        <?php
        $msgs = array(
          'acks'    => __( 'Please check all required acknowledgments.', 'modulargunworks' ),
          'contact' => __( 'Name and email or phone are required.', 'modulargunworks' ),
          'intake'  => __( 'Intake is not configured. Contact the shop.', 'modulargunworks' ),
          'send'    => __( 'Could not submit right now. Please try again or call (256) 384-3852.', 'modulargunworks' ),
        );
        echo esc_html( $msgs[ $error ] ?? __( 'Something went wrong. Please try again.', 'modulargunworks' ) );
        ?>
      </div>
    <?php endif; ?>

    <form class="ds-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
      <input type="hidden" name="action" value="mgw_day_storage_request" />
      <?php wp_nonce_field( 'mgw_day_storage_request', 'mgw_day_storage_nonce' ); ?>

      <label><?php esc_html_e( 'Full name', 'modulargunworks' ); ?> *
        <input type="text" name="your-name" required maxlength="160" autocomplete="name" />
      </label>
      <label><?php esc_html_e( 'Email', 'modulargunworks' ); ?>
        <input type="email" name="your-email" maxlength="180" autocomplete="email" />
      </label>
      <label><?php esc_html_e( 'Phone', 'modulargunworks' ); ?>
        <input type="tel" name="your-phone" maxlength="40" autocomplete="tel" />
      </label>
      <label><?php esc_html_e( 'Firearm count', 'modulargunworks' ); ?> *
        <input type="number" name="day-storage-firearm-count" min="1" value="1" required />
      </label>
      <label><?php esc_html_e( 'Preferred date', 'modulargunworks' ); ?>
        <input type="date" name="preferred-date" />
      </label>
      <label><?php esc_html_e( 'Preferred time window', 'modulargunworks' ); ?>
        <input type="text" name="preferred-window" maxlength="120" placeholder="<?php esc_attr_e( 'e.g. morning, after 2pm', 'modulargunworks' ); ?>" />
      </label>
      <label class="span-2"><?php esc_html_e( 'Notes (optional)', 'modulargunworks' ); ?>
        <textarea name="your-message" rows="3" maxlength="2500"></textarea>
      </label>

      <fieldset class="ds-acks span-2">
        <legend><?php esc_html_e( 'Required acknowledgments', 'modulargunworks' ); ?></legend>
        <table class="ds-ack-table">
          <tbody>
            <tr>
              <td class="ds-ack-check"><input id="ack_agreement" type="checkbox" name="ack_agreement" value="1" required /></td>
              <td class="ds-ack-copy"><label for="ack_agreement"><?php
                echo wp_kses(
                  sprintf(
                    /* translators: %s: link to Day Storage Agreement */
                    __( 'I have read the %s and Policy.', 'modulargunworks' ),
                    '<a href="' . esc_url( $agreement_url ) . '">' . esc_html__( 'Day Storage Agreement', 'modulargunworks' ) . '</a>'
                  ),
                  array( 'a' => array( 'href' => array() ) )
                );
              ?></label></td>
            </tr>
            <tr>
              <td class="ds-ack-check"><input id="ack_key" type="checkbox" name="ack_key" value="1" required /></td>
              <td class="ds-ack-copy"><label for="ack_key"><?php esc_html_e( 'My firearm(s) will be unloaded. I will place and lock them myself and keep the only key / sole means of access.', 'modulargunworks' ); ?></label></td>
            </tr>
            <tr>
              <td class="ds-ack-check"><input id="ack_4473" type="checkbox" name="ack_4473" value="1" required /></td>
              <td class="ds-ack-copy"><label for="ack_4473"><?php esc_html_e( 'I understand a normal on-time reclaim does not use Form 4473/NICS under this locker-style model, but if Modular Gunworks must access the container (including after a missed deadline), Form 4473 and NICS will be required before return.', 'modulargunworks' ); ?></label></td>
            </tr>
            <tr>
              <td class="ds-ack-check"><input id="ack_nfa" type="checkbox" name="ack_nfa" value="1" required /></td>
              <td class="ds-ack-copy"><label for="ack_nfa"><?php esc_html_e( 'I will not present NFA items for Day Storage.', 'modulargunworks' ); ?></label></td>
            </tr>
            <tr>
              <td class="ds-ack-check"><input id="ack_confirm_decline" type="checkbox" name="ack_confirm_decline" value="1" required /></td>
              <td class="ds-ack-copy"><label for="ack_confirm_decline"><?php esc_html_e( 'I understand Modular Gunworks may confirm or decline my request; confirmation is booking acceptance only.', 'modulargunworks' ); ?></label></td>
            </tr>
            <tr>
              <td class="ds-ack-check"><input id="ack_id" type="checkbox" name="ack_id" value="1" required /></td>
              <td class="ds-ack-copy"><label for="ack_id"><?php esc_html_e( 'I will bring valid government-issued photo ID at drop-off and reclaim.', 'modulargunworks' ); ?></label></td>
            </tr>
          </tbody>
        </table>
      </fieldset>

      <p class="span-2"><button type="submit" class="cta-link"><?php esc_html_e( 'Submit Day Storage request', 'modulargunworks' ); ?></button></p>
    </form>
  </div>
</main>
<style>
.ds-staging-banner{background:#7a1f1f;color:#fff;padding:.75rem 1rem;border-radius:8px;margin-bottom:1rem;font-size:.95rem;}
.ds-hero{background:linear-gradient(135deg,#eef2f7 0%,#d5dde8 100%);border-radius:16px;padding:2rem;margin-bottom:2rem;text-align:center;}
.ds-hero .icon{font-size:2.5rem;color:var(--color-primary,#8b1a1a);}
.ds-hero h1{margin-bottom:.5rem;}
.badge{display:inline-flex;align-items:center;gap:.5rem;background:#1a2c4b;color:#fff;padding:.5rem 1rem;border-radius:8px;font-weight:600;font-size:.85rem;}
.pricing-box{background:#f8f9fa;border:2px solid var(--color-primary,#8b1a1a);border-radius:12px;padding:1.5rem;margin-bottom:1.5rem;}
.price-line{font-size:1.1rem;font-weight:700;margin:.5rem 0;}
.price-note{color:#555;font-size:.95rem;}
.section{margin-bottom:1.75rem;}.section h2{font-size:1.2rem;margin-bottom:.5rem;}
.ds-steps{padding-left:1.25rem;line-height:1.55;}
.ds-policy ul{padding-left:1.25rem;}
.ds-draft-note{font-size:.9rem;color:#8b1a1a;font-weight:600;}
.ffl-faq{display:grid;gap:1rem;}
.ffl-faq-item{background:#fafafa;border-left:4px solid var(--color-primary,#8b1a1a);padding:1rem 1.25rem;border-radius:8px;}
.ffl-faq-item h3{font-size:1.05rem;margin:0 0 .5rem;}
.ffl-faq-item p{margin:0;color:#555;line-height:1.55;}
.cta-link{display:inline-block;background:var(--color-primary,#8b1a1a);color:#fff;padding:.75rem 1.5rem;border-radius:8px;text-decoration:none;font-weight:600;border:0;cursor:pointer;min-height:44px;}
.ds-form{display:grid;grid-template-columns:1fr 1fr;gap:1rem;max-width:44rem;}
.ds-form > label{display:flex;flex-direction:column;gap:.35rem;font-weight:600;font-size:.95rem;}
.ds-form > label > input:not([type="checkbox"]),
.ds-form > label > textarea{font-weight:400;padding:.55rem .65rem;border:1px solid #ccc;border-radius:6px;width:100%;box-sizing:border-box;}
.ds-form .span-2{grid-column:1 / -1;}
.ds-acks{border:1px solid #ddd;border-radius:8px;padding:.85rem 1rem 1rem;background:#fafafa;}
.ds-acks legend{font-weight:700;padding:0 .35rem;margin-bottom:.25rem;}
/* Real HTML table - theme flex/grid rules cannot stack checkbox above text */
.day-storage-page .ds-ack-table{
  display:table !important;
  width:100%;
  border-collapse:collapse;
  table-layout:auto;
  margin:0;
}
.day-storage-page .ds-ack-table tbody{
  display:table-row-group !important;
}
.day-storage-page .ds-ack-table tr{
  display:table-row !important;
  border-bottom:1px solid #e8e8e8;
}
.day-storage-page .ds-ack-table tr:last-child{
  border-bottom:0;
}
.day-storage-page .ds-ack-table td{
  display:table-cell !important;
  padding:0.85rem 0;
  vertical-align:top;
}
.day-storage-page .ds-ack-check{
  width:1px;
  white-space:nowrap;
  padding-right:0.75rem !important;
}
.day-storage-page .ds-ack-check input[type="checkbox"]{
  display:inline-block !important;
  width:1.15rem !important;
  height:1.15rem !important;
  max-width:1.15rem !important;
  margin:0.2rem 0 0 0 !important;
  padding:0 !important;
  border:none !important;
  border-radius:0 !important;
  box-shadow:none !important;
  background:transparent !important;
  float:none !important;
  appearance:auto;
  -webkit-appearance:checkbox;
  accent-color:var(--color-primary,#8b1a1a);
  cursor:pointer;
}
.day-storage-page .ds-ack-copy{
  width:100%;
}
.day-storage-page .ds-ack-copy label{
  display:inline !important;
  margin:0 !important;
  padding:0 !important;
  font-weight:400 !important;
  font-size:0.95rem !important;
  line-height:1.45 !important;
  color:#333 !important;
  cursor:pointer;
  flex-direction:row !important;
}
.day-storage-page .ds-ack-copy a{
  font-weight:600;
  color:var(--color-primary,#8b1a1a);
  text-decoration:underline;
}
.ds-alert{padding:1rem;border-radius:8px;margin-bottom:1rem;}
.ds-alert-ok{background:#e8f5e9;border:1px solid #a5d6a7;}
.ds-alert-err{background:#ffebee;border:1px solid #ef9a9a;}
@media (max-width:700px){.ds-form{grid-template-columns:1fr;}}
</style>
<?php get_footer(); ?>
