<?php
/**
 * Template: Suppressors & NFA Items
 *
 * Body copy is stored in the WordPress page post_content (Gutenberg).
 * This file only provides the theme chrome used by other policy pages.
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<main>
  <div class="content-section">
    <?php
    if ( have_posts() ) {
    	while ( have_posts() ) {
    		the_post();
    		the_content();
    	}
    }
    ?>
  </div>
</main>
<style>
.content-section{max-width:800px;}
.content-section h1{margin:0 0 .75rem;}
.content-section h2{font-size:1.25rem;margin:1.5rem 0 .5rem;}
.content-section p{color:#666;line-height:1.6;margin-bottom:1rem;}
.content-section ul{padding-left:1.5rem;margin:0 0 1rem;}
.content-section li{color:#666;line-height:1.6;margin:.4rem 0;}
.content-section a{color:var(--color-primary,#a52a2a);font-weight:600;}
</style>
<?php
get_footer();
