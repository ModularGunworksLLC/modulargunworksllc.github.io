<?php get_header(); ?>

<main>
  <?php if (have_posts()) : while (have_posts()) : the_post(); ?>
    <article>
      <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
      <?php the_excerpt(); ?>
    </article>
  <?php endwhile; else : ?>
    <p>Nothing matched your request. <a href="<?php echo esc_url( home_url( '/shop/' ) ); ?>">Browse the shop</a> or <a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>">contact us</a>.</p>
  <?php endif; ?>
</main>

<?php get_footer(); ?>
