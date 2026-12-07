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
          <div class="campaign-hero">
            <div class="campaign-intro">
              <p class="campaign-kicker">Целевой сбор АНО «Линка»</p>
              <h1><?php the_title(); ?></h1>
              <?php
              $id = (int) get_the_ID();
              $totals = linka_nko_campaign_public_totals([$id]);
              echo linka_nko_campaign_public_summary($id, $campaign, $totals[$id] ?? null, !$preview);
              ?>
            </div>
            <?php the_post_thumbnail('large', ['class' => 'campaign-cover']); ?>
          </div>
          <div class="campaign-story" data-campaign-personal>
            <h2>О сборе</h2>
            <?php the_content(); ?>
            <details>
              <summary>Назначение пожертвования и благополучатель</summary>
            <dl>
              <dt>Цель пожертвования</dt>
              <dd><?php echo esc_html((string) $campaign->purpose); ?></dd>
              <dt>Благополучатель</dt>
              <dd><?php echo esc_html((string) $campaign->beneficiary); ?></dd>
            </dl>
            </details>
          </div>
        </article>
      <?php endwhile; ?>
    <?php else : ?>
      <h1>Сбор недоступен</h1>
    <?php endif; ?>
    <p><a href="<?php echo esc_url(home_url('/fundraising/')); ?>">Все сборы</a></p>
  </div>
</main>
<?php get_footer(); ?>
