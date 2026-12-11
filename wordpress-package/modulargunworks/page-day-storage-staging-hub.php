<?php
/**
 * Template Name: Day Storage Staging Hub
 * Template Post Type: page
 *
 * Admin-only preview of Services 2×2 including Day Storage - not the live Services page.
 */
get_header();
?>
<main class="services-page ds-staging-hub">
  <div class="ds-staging-banner"><strong>STAGING HUB</strong> - preview of Services layout with Day Storage. Live <code>/services</code> is unchanged until go-live.</div>
  <h1 class="page-title">Our Services (staging preview)</h1>
  <div class="services-grid ds-grid-2x2">
    <div class="service-card">
      <h2><i class="fas fa-wrench" aria-hidden="true"></i> Gunsmithing &amp; Basic Services</h2>
      <p>Cleaning, inspections, optics mounting, and simple sight work.</p>
      <a href="<?php echo esc_url( home_url( '/gunsmithing' ) ); ?>" class="service-cta">See pricing &amp; details</a>
    </div>
    <div class="service-card">
      <h2><i class="fas fa-file-alt" aria-hidden="true"></i> FFL Transfers</h2>
      <p>Licensed FFL transfers for online and out-of-state purchases.</p>
      <a href="<?php echo esc_url( home_url( '/ffl-transfers' ) ); ?>" class="service-cta">Transfer info &amp; fees</a>
    </div>
    <div class="service-card">
      <h2><i class="fas fa-hand-holding-usd" aria-hidden="true"></i> Sell / Trade-In</h2>
      <p>Get a soft market estimate and submit photos online.</p>
      <a href="https://desk.modulargunworks.com/trade-in" class="service-cta" rel="noopener">Sell us your firearm</a>
    </div>
    <div class="service-card">
      <h2><i class="fas fa-box-open" aria-hidden="true"></i> Day Storage</h2>
      <p>Same-day lock-box hold at our licensed Huntsville FFL. You lock the box and keep the key. $35 first · $10 each additional.</p>
      <a href="<?php echo esc_url( home_url( '/day-storage/' ) ); ?>" class="service-cta">How it works &amp; request</a>
    </div>
  </div>
  <p class="ds-hero-preview"><strong>Home hero copy (preview only):</strong> Modular Gunworks is a veteran-owned, licensed FFL serving North Alabama. We offer professional transfers, gunsmithing, day storage, and a deep online catalog shipped fast from right here.</p>
  <p class="ds-hero-preview"><strong>Home button label (preview only):</strong> Services</p>
</main>
<style>
.ds-staging-banner{background:#7a1f1f;color:#fff;padding:.75rem 1rem;border-radius:8px;margin-bottom:1rem;}
.services-page{max-width:1120px;margin:0 auto;padding:0 1.25rem 2rem;}
.page-title{text-align:center;margin-bottom:1.75rem;}
.ds-grid-2x2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1.5rem;margin-bottom:2rem;}
.service-card{display:flex;flex-direction:column;background:#fafafa;border-left:4px solid var(--color-primary,#8b1a1a);padding:1.75rem 1.5rem;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,.05);}
.service-card h2{font-size:1.2rem;margin:0 0 .85rem;}
.service-card i{margin-right:.45rem;color:var(--color-primary,#8b1a1a);}
.service-card p{color:#666;line-height:1.55;margin:0 0 1.25rem;flex:1 1 auto;}
.service-cta{display:inline-block;background:var(--color-primary,#8b1a1a);color:#fff;padding:.6rem 1.1rem;border-radius:4px;text-decoration:none;font-weight:600;margin-top:auto;align-self:flex-start;}
.ds-hero-preview{background:#f5f5f5;padding:1rem;border-radius:8px;color:#444;line-height:1.5;}
@media (max-width:900px){.ds-grid-2x2{grid-template-columns:1fr;max-width:28rem;margin-left:auto;margin-right:auto;}}
</style>
<?php get_footer(); ?>
