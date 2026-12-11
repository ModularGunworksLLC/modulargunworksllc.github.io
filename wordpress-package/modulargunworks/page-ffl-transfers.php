<?php
/**
 * Template: FFL Transfers & Pickup Policy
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
.content-section{
  max-width:1040px;
  margin:0 auto;
}
.content-section > h2.wp-block-heading:first-child{
  text-align:center;
  font-size:2rem;
  margin:0 0 .5rem;
}
.content-section > h2.wp-block-heading:first-child + p{
  text-align:center;
  margin:0 0 1.75rem;
}
.content-section h1{margin:0 0 .75rem;}
.content-section h2{font-size:1.25rem;margin:1.5rem 0 .5rem;}
.content-section h3{scroll-margin-top:8rem;}
.content-section p{color:#666;line-height:1.6;margin-bottom:1rem;}
.content-section ul{padding-left:1.5rem;margin:0 0 1rem;}
.content-section li{color:#666;line-height:1.6;margin:.4rem 0;}
.content-section a{color:var(--color-primary,#a52a2a);font-weight:600;}
.ffl-jump-grid{
  display:grid;
  grid-template-columns:repeat(2,minmax(0,1fr));
  gap:1.5rem;
  margin:0 0 3.5rem;
  align-items:stretch;
}
.content-section h3#inbound-transfers{
  margin-top:0.75rem;
}
.ffl-jump-card{
  display:flex;
  flex-direction:column;
  background:#fafafa;
  border-left:4px solid var(--color-primary,#b22222);
  padding:1.75rem 1.5rem;
  border-radius:8px;
  box-shadow:0 1px 3px rgba(0,0,0,.05);
  min-height:100%;
}
.content-section .ffl-jump-card h3{
  font-size:1.2rem;
  line-height:1.35;
  letter-spacing:0;
  margin:0 0 .85rem;
  color:var(--color-bg-dark,#181a1b);
  scroll-margin-top:0;
}
.content-section .ffl-jump-card .ffl-jump-price{
  color:var(--color-bg-dark,#181a1b);
  font-weight:700;
  margin:0 0 .85rem;
  line-height:1.4;
}
.content-section .ffl-jump-card p{
  color:#666;
  line-height:1.55;
  margin:0 0 1.25rem;
  flex:1 1 auto;
}
.content-section .ffl-jump-card p.ffl-jump-action{
  margin:0;
  flex:0 0 auto;
}
.content-section a.ffl-jump-btn{
  display:inline-block;
  background:var(--color-primary,#b22222);
  color:#fff;
  padding:.6rem 1.1rem;
  border-radius:4px;
  text-decoration:none;
  font-weight:600;
  margin-top:auto;
  align-self:flex-start;
}
.content-section a.ffl-jump-btn:hover{
  background:#8b1a1a;
  color:#fff;
}
@media (max-width:700px){
  .ffl-jump-grid{
    grid-template-columns:1fr;
    max-width:28rem;
    margin-left:auto;
    margin-right:auto;
  }
}
</style>
<?php
get_footer();
