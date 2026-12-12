<?php get_header(); ?>
<main class="content" id="main-content" tabindex="-1">
  <div class="wrap">
    <h1><?php echo is_archive() ? esc_html(get_the_archive_title()) : 'Материалы'; ?></h1>
    <?php if (have_posts()) : ?>
      <?php while (have_posts()) : the_post(); ?>
        <article class="card">
          <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
          <?php the_excerpt(); ?>
        </article>
      <?php endwhile; ?>
      <?php the_posts_pagination(); ?>
    <?php else : ?>
      <p>Материалы пока не опубликованы.</p>
    <?php endif; ?>
  </div>
</main>
<?php get_footer(); ?>
