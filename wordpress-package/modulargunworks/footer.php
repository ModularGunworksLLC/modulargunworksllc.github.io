<footer>
  <div class="footer-content">
    <div class="footer-section">
      <h3>Shop</h3>
      <ul>
        <?php
        $shop_url = function_exists('wc_get_page_permalink') ? get_permalink(wc_get_page_id('shop')) : home_url('/shop');
        $footer_cats = ['firearms', 'ammunition', 'magazines', 'suppressors', 'gun-parts', 'gear', 'optics', 'reloading', 'outdoors', 'brands'];
        $footer_names = ['Firearms', 'Ammunition', 'Magazines', 'Suppressors', 'Gun Parts', 'Gear', 'Optics', 'Reloading', 'Outdoors', 'Brands'];
        $brands_page = get_page_by_path('brands');
        foreach ($footer_cats as $i => $slug) {
          if ($slug === 'brands') {
            $url = ($brands_page ? get_permalink($brands_page) : home_url('/brands/'));
          } else {
            $term = function_exists('get_term_by') && taxonomy_exists('product_cat') ? get_term_by('slug', $slug, 'product_cat') : null;
            $term_link = $term ? get_term_link($term) : '';
            $url = ($term && !is_wp_error($term_link)) ? $term_link : ($shop_url . '?product_cat=' . $slug);
          }
          echo '<li><a href="' . esc_url($url) . '">' . esc_html($footer_names[$i]) . '</a></li>';
        }
        ?>
      </ul>
    </div>

    <div class="footer-section">
      <h3>Company</h3>
      <ul>
        <li><a href="<?php echo esc_url(home_url('/about')); ?>">About Us</a></li>
        <li><a href="<?php echo esc_url(home_url('/contact')); ?>">Contact</a></li>
        <li><a href="<?php echo esc_url(home_url('/faq')); ?>">FAQ</a></li>
        <?php $mgw_post_counts = wp_count_posts('post'); if ($mgw_post_counts && !empty($mgw_post_counts->publish)) : ?>
        <li><a href="<?php echo esc_url(home_url('/blog')); ?>">Blog</a></li>
        <?php endif; ?>
      </ul>
      <h3 style="margin-top: 1.5rem;">Marketplaces</h3>
      <ul>
        <li><a href="https://www.gunbroker.com/all/search?includesellers=8729464" target="_blank" rel="noopener noreferrer">GunBroker</a></li>
        <li><a href="https://tacswap.com/user/modulargunworks" target="_blank" rel="noopener noreferrer">Tacswap</a></li>
        <li><a href="https://www.armslist.com/store/13340/modular-gunworks-llc" target="_blank" rel="noopener noreferrer">Armslist</a></li>
      </ul>

    </div>

    <div class="footer-section">
      <h3>Legal</h3>
      <ul>
        <li><a href="<?php echo esc_url(home_url('/terms')); ?>">Terms & Conditions</a></li>
        <li><a href="<?php echo esc_url(home_url('/privacy')); ?>">Privacy Policy</a></li>
        <li><a href="<?php echo esc_url(home_url('/returns')); ?>">Returns</a></li>
        <li><a href="<?php echo esc_url(home_url('/ffl-transfers')); ?>">FFL Transfers in Huntsville</a></li>
        <li><a href="<?php echo esc_url(home_url('/order-status')); ?>">Order Status</a></li>
        <li><a href="<?php echo esc_url(home_url('/state-restrictions')); ?>">State Restrictions</a></li>
        <li><a href="<?php echo esc_url(home_url('/firearm-transfer-guide')); ?>">Firearm Transfer Guide</a></li>
      </ul>
    </div>

    <div class="footer-section footer-newsletter">
      <h3>Newsletter</h3>
      <p class="newsletter-tagline">Get deals & restock alerts</p>
      <?php
      $nl_action = function_exists( 'modulargunworks_get_local' ) ? trim( modulargunworks_get_local( 'mgw_newsletter_form_action' ) ) : '';
      $nl_has    = ( $nl_action !== '' && filter_var( $nl_action, FILTER_VALIDATE_URL ) );
      ?>
      <?php if ( ! $nl_has && current_user_can( 'manage_options' ) ) : ?>
        <p class="newsletter-admin-hint"><?php esc_html_e( 'Set “Newsletter form action URL” under Appearance → Customize to activate this form.', 'modulargunworks' ); ?></p>
      <?php endif; ?>
      <form class="newsletter-form" action="<?php echo $nl_has ? esc_url( $nl_action ) : ''; ?>" method="post"<?php echo $nl_has ? ' target="_blank" rel="noopener noreferrer"' : ' onsubmit="return false;" data-mgw-newsletter-inactive="1"'; ?>>
        <input type="text" name="FNAME" placeholder="<?php esc_attr_e( 'First name', 'modulargunworks' ); ?>" <?php echo $nl_has ? 'required' : 'disabled'; ?> autocomplete="given-name">
        <input type="email" name="EMAIL" placeholder="<?php esc_attr_e( 'Email', 'modulargunworks' ); ?>" <?php echo $nl_has ? 'required' : 'disabled'; ?> autocomplete="email">
        <button type="submit" <?php echo ! $nl_has ? 'disabled' : ''; ?>><?php esc_html_e( 'Sign up', 'modulargunworks' ); ?></button>
      </form>
    </div>

    <div class="footer-section footer-contact">
      <h3>Contact</h3>
      <div class="footer-social-icons" style="display: flex; gap: 14px; margin-top: 1rem; align-items: center;">
        <a href="https://www.facebook.com/profile.php?id=61584111098327" target="_blank" rel="noopener noreferrer" aria-label="Facebook" style="display: inline-flex; color: #b0b0b0; transition: color 0.3s;" onmouseover="this.style.color='#ffffff'" onmouseout="this.style.color='#b0b0b0'">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
        </a>
        <a href="https://www.instagram.com/modulargunworksllc/" target="_blank" rel="noopener noreferrer" aria-label="Instagram" style="display: inline-flex; color: #b0b0b0; transition: color 0.3s;" onmouseover="this.style.color='#ffffff'" onmouseout="this.style.color='#b0b0b0'">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
        </a>
      </div>

      <ul class="footer-contact-list">
        <li>
          <span class="footer-contact-label">Phone</span>
          <span class="footer-contact-value"><a href="tel:+12563843852">(256) 384-3852</a></span>
        </li>
        <li>
          <span class="footer-contact-label">Email</span>
          <span class="footer-contact-value"><a href="mailto:info@modulargunworks.com">info@modulargunworks.com</a></span>
        </li>
        <li>
          <span class="footer-contact-label">Location</span>
          <span class="footer-contact-value">Huntsville, AL</span>
        </li>
        <li>
          <span class="footer-contact-label">Hours</span>
          <span class="footer-contact-value">Mon-Fri 9am-6pm<br>Sat 10am-4pm CT</span>
        </li>
      </ul>
    </div>
  </div>

  <div class="footer-local-strip footer-wide">
    <p class="footer-local-lead"><?php esc_html_e('Modular Gunworks LLC is a veteran-owned gun shop and licensed FFL in Huntsville, Alabama.', 'modulargunworks'); ?></p>
    <p class="footer-local-sub"><?php esc_html_e('FFL transfers, pickup, gunsmithing, and lawful shipping nationwide.', 'modulargunworks'); ?></p>
    <div class="footer-local-quicklinks">
      <a href="<?php echo esc_url(home_url('/ffl-transfers')); ?>"><?php esc_html_e('FFL Transfers in Huntsville', 'modulargunworks'); ?></a>
      <a href="<?php echo esc_url(home_url('/services')); ?>"><?php esc_html_e('Gunsmithing & services', 'modulargunworks'); ?></a>
      <a href="<?php echo esc_url(home_url('/contact')); ?>"><?php esc_html_e('Contact', 'modulargunworks'); ?></a>
      <?php if (function_exists('wc_get_page_permalink')) : ?>
      <a href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>"><?php esc_html_e('Shop the catalog', 'modulargunworks'); ?></a>
      <?php endif; ?>
    </div>

    <div class="footer-local-quicklinks" style="margin-top: 0.75rem;">
      <a href="https://www.gunbroker.com/all/search?includesellers=8729464" target="_blank" rel="noopener noreferrer">GunBroker</a>
      <a href="https://tacswap.com/user/modulargunworks" target="_blank" rel="noopener noreferrer">Tacswap</a>
      <a href="https://www.armslist.com/store/13340/modular-gunworks-llc" target="_blank" rel="noopener noreferrer">Armslist</a>
      <a href="https://www.facebook.com/profile.php?id=61584111098327" target="_blank" rel="noopener noreferrer">Facebook</a>
      <a href="https://www.instagram.com/modulargunworksllc/" target="_blank" rel="noopener noreferrer">Instagram</a>
    </div>
  </div>

  <div class="footer-bottom">
    <p>© <?php echo date('Y'); ?> Modular Gunworks LLC. All rights reserved. | Veteran-Owned Business in Huntsville, Alabama</p>
    <p>We are a licensed FFL and offer firearm sales and transfers in compliance with federal, state, and local laws.</p>
  </div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
