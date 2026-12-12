<?php get_header(); ?>
<main class="content" id="main-content" tabindex="-1">
  <div class="wrap">
    <?php
    while (have_posts()) {
        the_post();
        $content = apply_filters('the_content', get_the_content());
        $content_has_h1 = preg_match('/<h1(?:\s|>)/i', $content) === 1;

        echo '<article>';
        if (!$content_has_h1) {
            echo '<h1>' . esc_html(get_the_title()) . '</h1>';
        }
        echo $content;
        echo '</article>';
    }
    ?>
  </div>
</main>
<?php get_footer(); ?>
