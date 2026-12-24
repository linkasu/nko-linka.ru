<!doctype html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<header class="site-header">
  <div class="wrap">
    <a class="brand" href="<?php echo esc_url(home_url('/')); ?>"><img src="<?php echo esc_url(get_template_directory_uri() . '/assets/linka-logo.svg'); ?>" alt="АНО «Линка»" width="1364" height="443"></a>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation" hidden><span aria-hidden="true">☰</span> Меню</button>
    <nav id="primary-navigation" class="main-nav" aria-label="Главное меню">
      <?php
      wp_nav_menu([
          'theme_location' => 'primary',
          'container' => false,
          'fallback_cb' => false,
      ]);
      ?>
    </nav>
  </div>
</header>
<script>
(() => {
  const nav = document.getElementById('primary-navigation');
  const button = nav.previousElementSibling;
  button.hidden = false;
  button.addEventListener('click', () => {
    button.setAttribute('aria-expanded', String(button.getAttribute('aria-expanded') !== 'true'));
  });
  nav.closest('header').addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && button.offsetWidth && button.getAttribute('aria-expanded') === 'true') {
      button.setAttribute('aria-expanded', 'false');
      button.focus();
    }
  });
})();
</script>
