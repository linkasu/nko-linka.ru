<footer class="site-footer">
  <div class="wrap">
    <p>АНО «Линка». Помогаем сказать.</p>
    <p><a href="mailto:feedback@linka.su">feedback@linka.su</a></p>
    <nav class="footer-nav" aria-label="Информация об организации">
      <?php
      wp_nav_menu([
          'theme_location' => 'footer',
          'container' => false,
          'menu_class' => 'menu',
          'depth' => 1,
          'fallback_cb' => 'linka_nko_menu_fallback',
      ]);
      ?>
    </nav>
  </div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
