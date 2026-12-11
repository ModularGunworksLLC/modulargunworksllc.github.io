<?php
/**
 * Template: About Us
 */
get_header();
$street   = function_exists( 'modulargunworks_get_local' ) ? trim( modulargunworks_get_local( 'mgw_store_street' ) ) : '';
$city     = function_exists( 'modulargunworks_get_local' ) ? trim( modulargunworks_get_local( 'mgw_store_city', 'Huntsville' ) ) : 'Huntsville';
$state    = function_exists( 'modulargunworks_get_local' ) ? trim( modulargunworks_get_local( 'mgw_store_state', 'AL' ) ) : 'AL';
$zip      = function_exists( 'modulargunworks_get_local' ) ? trim( modulargunworks_get_local( 'mgw_store_zip' ) ) : '';
$maps_src = function_exists( 'modulargunworks_get_maps_embed_url' ) ? modulargunworks_get_maps_embed_url() : '';
$addr_parts = array_filter( array( $street, trim( $city . ', ' . $state . ' ' . $zip ) ) );
$addr_line  = implode( ', ', $addr_parts );
?>
<main>
  <h1 class="page-title">About Modular Gunworks LLC</h1>
  <div class="about-content content-section">
    <h2 class="about-section-title">Who We Are</h2>
    <p class="about-paragraph">Modular Gunworks LLC is a veteran-owned gun shop and licensed FFL in Huntsville, Alabama. We sell firearms, ammunition, optics, magazines, and parts online and locally, and we handle FFL transfers and gunsmithing in our shop.</p>
    <p class="about-paragraph">Whether you are picking up a local transfer, ordering ammo or optics, or looking for a specific firearm, you can call or email us directly and talk to the people running the shop.</p>

    <h3 class="about-section-heading">What We Do</h3>
    <ul class="about-list">
      <li>Licensed FFL transfers and local pickup in Huntsville, Alabama</li>
      <li>Firearms, ammunition, optics, magazines, and gun parts</li>
      <li>Gunsmithing, mounting, and basic shop services</li>
      <li>Lawful shipping nationwide where permitted by state and local law</li>
    </ul>

    <h3 class="about-section-heading">Location, Hours, and Directions</h3>
    <p class="about-paragraph">
      <strong>Location:</strong> <?php echo esc_html( $addr_line ? $addr_line : 'Huntsville, AL' ); ?><br>
      <strong>Hours:</strong> Monday through Friday, 9:00 AM to 6:00 PM CT; Saturday, 10:00 AM to 4:00 PM CT<br>
      <strong>Phone:</strong> <a href="tel:+12563843852">(256) 384-3852</a><br>
      <strong>Email:</strong> <a href="mailto:info@modulargunworks.com">info@modulargunworks.com</a>
    </p>
    <p class="about-paragraph">Please call or email ahead before stopping by for a transfer pickup or drop-off so we can have your paperwork ready. See our <a href="<?php echo esc_url( home_url( '/ffl-transfers/' ) ); ?>">FFL Transfers</a> page for transfer details and fees.</p>

    <?php if ( $maps_src !== '' ) : ?>
    <div class="mgw-map-embed" style="position:relative;width:100%;aspect-ratio:16/9;max-height:380px;margin-top:1.25rem;border-radius:10px;overflow:hidden;">
      <iframe src="<?php echo esc_url( $maps_src ); ?>" style="position:absolute;inset:0;width:100%;height:100%;border:0;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Modular Gunworks LLC directions"></iframe>
    </div>
    <?php endif; ?>
  </div>
</main>
<?php get_footer(); ?>
