<?php
/**
 * Template Name: Day Storage Status (Staging)
 * Template Post Type: page
 */
get_header();
$token   = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
$api     = modulargunworks_day_storage_status_api_base();
$staging = ! modulargunworks_day_storage_is_public();
?>
<main class="day-storage-status">
  <?php if ( $staging ) : ?>
  <div class="ds-staging-banner"><strong>STAGING</strong> - status checker (admin preview / token holders).</div>
  <?php endif; ?>
  <h1><?php esc_html_e( 'Day Storage request status', 'modulargunworks' ); ?></h1>
  <p><?php esc_html_e( 'Enter the status token from your confirmation email, or open the link we sent you.', 'modulargunworks' ); ?></p>

  <form method="get" class="ds-status-form">
    <label><?php esc_html_e( 'Status token', 'modulargunworks' ); ?>
      <input type="text" name="token" value="<?php echo esc_attr( $token ); ?>" required maxlength="128" />
    </label>
    <button type="submit" class="cta-link"><?php esc_html_e( 'Check status', 'modulargunworks' ); ?></button>
  </form>

  <div id="ds-status-result" class="ds-status-result" hidden></div>
</main>
<script>
(function () {
  var token = <?php echo wp_json_encode( $token ); ?>;
  var apiBase = <?php echo wp_json_encode( $api ); ?>;
  var el = document.getElementById('ds-status-result');
  if (!token || !apiBase || !el) return;
  el.hidden = false;
  el.textContent = 'Loading…';
  fetch(apiBase.replace(/\/$/, '') + '/' + encodeURIComponent(token), { credentials: 'omit' })
    .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
    .then(function (x) {
      if (!x.ok || !x.j || !x.j.ok) {
        el.className = 'ds-status-result err';
        el.textContent = (x.j && x.j.error) ? x.j.error : 'Status not found.';
        return;
      }
      var j = x.j;
      el.className = 'ds-status-result ok';
      el.innerHTML = '<p><strong>Status:</strong> ' + (j.customerStatus || j.bookingDecision || ' - ') + '</p>' +
        '<p><strong>Work order:</strong> ' + (j.workOrderNumber || j.workOrderId || ' - ') + '</p>' +
        (j.firearmCount ? '<p><strong>Firearms:</strong> ' + j.firearmCount + '</p>' : '') +
        (j.declineReason ? '<p><strong>Note:</strong> ' + j.declineReason + '</p>' : '') +
        (j.message ? '<p>' + j.message + '</p>' : '');
    })
    .catch(function () {
      el.className = 'ds-status-result err';
      el.textContent = 'Could not reach status service.';
    });
})();
</script>
<style>
.ds-staging-banner{background:#7a1f1f;color:#fff;padding:.75rem 1rem;border-radius:8px;margin-bottom:1rem;}
.ds-status-form{display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end;margin:1.25rem 0;}
.ds-status-form label{display:flex;flex-direction:column;gap:.35rem;font-weight:600;min-width:16rem;flex:1;}
.ds-status-form input{padding:.55rem .65rem;border:1px solid #ccc;border-radius:6px;font-weight:400;}
.cta-link{display:inline-block;background:var(--color-primary,#8b1a1a);color:#fff;padding:.75rem 1.5rem;border-radius:8px;border:0;font-weight:600;cursor:pointer;}
.ds-status-result{margin-top:1rem;padding:1rem;border-radius:8px;background:#f5f5f5;border:1px solid #ddd;line-height:1.5;}
.ds-status-result.ok{background:#e8f5e9;border-color:#a5d6a7;}
.ds-status-result.err{background:#ffebee;border-color:#ef9a9a;}
</style>
<?php get_footer(); ?>
