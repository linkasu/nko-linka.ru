<?php
$campaign = linka_nko_campaign_public_record((int) get_queried_object_id());
$preview = linka_nko_campaign_preview_record((int) get_queried_object_id());
if ($preview) {
    $campaign = $preview;
}
get_header();
?>
<main class="content" id="main-content" tabindex="-1">
  <div class="wrap">
    <?php if ($campaign) : ?>
      <?php while (have_posts()) : the_post(); ?>
        <article class="campaign-single"<?php echo $preview ? '' : linka_nko_campaign_public_attributes((int) get_the_ID()); ?>>
          <?php if ($preview) : ?><p role="status">Предпросмотр для администратора. Приём пожертвований отключён.</p><?php endif; ?>
          <div data-campaign-personal>
            <h1><?php the_title(); ?></h1>
            <?php the_post_thumbnail('large'); ?>
            <?php the_content(); ?>
            <dl>
              <dt>Цель пожертвования</dt>
              <dd><?php echo esc_html((string) $campaign->purpose); ?></dd>
              <dt>Благополучатель</dt>
              <dd><?php echo esc_html((string) $campaign->beneficiary); ?></dd>
            </dl>
          </div>
          <?php
          $id = (int) get_the_ID();
          $totals = linka_nko_campaign_public_totals([$id]);
          echo linka_nko_campaign_public_summary($id, $campaign, $totals[$id] ?? null, !$preview);
          ?>
        </article>
      <?php endwhile; ?>
    <?php else : ?>
      <h1>Сбор недоступен</h1>
    <?php endif; ?>
    <p><a href="<?php echo esc_url(home_url('/fundraising/')); ?>">Все сборы</a></p>
  </div>
</main>
<?php get_footer(); ?>
