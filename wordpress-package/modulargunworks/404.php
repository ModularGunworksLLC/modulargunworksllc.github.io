<?php
/**
 * Template: 404 Not Found
 */
get_header();
$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' );
?>
<main class="mgw-404-main" style="max-width:760px;margin:2.5rem auto;padding:0 1.25rem 3rem;text-align:center;">
  <h1 class="page-title" style="margin-bottom:.75rem;"><?php esc_html_e( 'Page Not Found', 'modulargunworks' ); ?></h1>
  <p style="color:#555;font-size:1.05rem;line-height:1.6;margin-bottom:1.75rem;">
    <?php esc_html_e( 'We could not find the page or product you were looking for. It may have moved or sold out. Try searching the catalog or browse a department below.', 'modulargunworks' ); ?>
  </p>
  <form class="search-bar" action="<?php echo esc_url( $shop_url ); ?>" method="get" role="search" style="max-width:520px;margin:0 auto 2rem;display:flex;gap:.5rem;">
    <input type="text" name="s" placeholder="<?php esc_attr_e( 'Search firearms, ammo, optics, magazines...', 'modulargunworks' ); ?>" style="flex:1;padding:.65rem .85rem;border:1px solid #ccc;border-radius:6px;font-size:16px;">
    <input type="hidden" name="post_type" value="product">
    <button type="submit" style="padding:.65rem 1.25rem;background:var(--color-primary);color:#fff;border:none;border-radius:6px;font-weight:600;cursor:pointer;"><?php esc_html_e( 'Search', 'modulargunworks' ); ?></button>
  </form>
  <div style="display:flex;flex-wrap:wrap;gap:.75rem;justify-content:center;">
    <a href="<?php echo esc_url( $shop_url ); ?>" style="padding:.65rem 1.25rem;background:var(--color-primary);color:#fff;border-radius:6px;text-decoration:none;font-weight:600;"><?php esc_html_e( 'Browse Shop', 'modulargunworks' ); ?></a>
    <a href="<?php echo esc_url( home_url( '/product-category/firearms/' ) ); ?>" style="padding:.65rem 1.25rem;background:#1a2c4b;color:#fff;border-radius:6px;text-decoration:none;font-weight:600;"><?php esc_html_e( 'Firearms', 'modulargunworks' ); ?></a>
    <a href="<?php echo esc_url( home_url( '/product-category/ammunition/' ) ); ?>" style="padding:.65rem 1.25rem;background:#1a2c4b;color:#fff;border-radius:6px;text-decoration:none;font-weight:600;"><?php esc_html_e( 'Ammunition', 'modulargunworks' ); ?></a>
    <a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>" style="padding:.65rem 1.25rem;background:#f3f4f5;color:#181a1b;border:1px solid #d0d0d0;border-radius:6px;text-decoration:none;font-weight:600;"><?php esc_html_e( 'Contact Us', 'modulargunworks' ); ?></a>
  </div>
</main>
<?php get_footer(); ?>
