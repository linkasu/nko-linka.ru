<?php get_header(); ?>
<main id="main-content" tabindex="-1">
  <section class="hero" aria-labelledby="home-title">
    <div class="wrap">
      <p class="eyebrow">Линка — помогаем сказать</p>
      <h1 id="home-title">Бесплатные программы для общения и обучения</h1>
      <p class="lead">Набирайте текст, выбирайте картинки или управляйте взглядом — найдите подходящий способ быть услышанными.</p>
      <div class="hero-actions">
        <a class="button" href="<?php echo esc_url(home_url('/programs/')); ?>">Выбрать бесплатную программу</a>
        <a class="text-link" href="#consultations">Нужна консультация</a>
      </div>
      <p class="hero-note">Без заявки, оплаты и регистрации на сайте АНО.</p>
    </div>
  </section>

  <section class="content" aria-labelledby="tasks-title">
    <div class="wrap task-layout">
      <div>
        <h2 id="tasks-title">Что вы хотите сделать?</h2>
        <ul class="task-list">
          <li><a href="<?php echo esc_url(home_url('/programs/type/')); ?>"><strong>Озвучивать набранный текст</strong><span>Линка. напиши →</span></a></li>
          <li><a href="<?php echo esc_url(home_url('/programs/show/')); ?>"><strong>Выбирать картинки</strong><span>Линка. покажи →</span></a></li>
          <li><a href="<?php echo esc_url(home_url('/programs/looks/')); ?>"><strong>Выбирать взглядом</strong><span>Линка. смотри →</span></a></li>
        </ul>
        <a class="text-link" href="<?php echo esc_url(home_url('/programs/')); ?>">Все программы</a>
      </div>
      <figure class="program-demo">
        <img src="<?php echo esc_url(get_template_directory_uri() . '/assets/linka-type-demo.png'); ?>" width="1000" height="492" alt="Линка. напиши: в поле введено «Привет! Давай поговорим», ниже — кнопка «Сказать» и быстрые фразы «Да», «Нет», «Спасибо»." loading="lazy">
        <figcaption>Линка. напиши: ввод текста и кнопка «Сказать» для озвучивания. Настоящий скриншот области интерфейса из демонстрационного офлайн-сеанса без аккаунта; использованы только синтетические данные.</figcaption>
      </figure>
    </div>
  </section>

  <section class="content consultation-section" id="consultations" aria-labelledby="consultations-title">
    <div class="wrap">
      <div class="card consultation-card">
        <p class="eyebrow">Индивидуальная помощь</p>
        <h2 id="consultations-title">Консультации по общению и доступной среде</h2>
        <p>Если нужна помощь с выбором способа общения или настройкой инструментов, расскажите о своей ситуации в заявке.</p>
        <p><strong>Консультации платные.</strong> Программы можно использовать бесплатно и без консультации.</p>
        <ol>
          <li>Заполните заявку на сайте консультаций.</li>
          <li>Подтвердите электронную почту по ссылке из письма.</li>
          <li>После подтверждения заявка поступит на рассмотрение. Она не бронирует время консультации.</li>
        </ol>
        <div class="hero-actions">
          <a class="button" href="https://crm.nkolinka.ru/apply">Подать заявку на консультацию</a>
          <a class="text-link" href="<?php echo esc_url(home_url('/wp-content/uploads/documents/ano-linka-service-rules-2026-10-07.pdf')); ?>">Правила оказания услуг (PDF)</a>
          <a class="text-link" href="<?php echo esc_url(home_url('/documents/social-services-price-list-order-6-2026-09-18.pdf')); ?>">Прейскурант (PDF)</a>
        </div>
        <p>Для обычных вопросов: <a href="mailto:feedback@linka.su">feedback@linka.su</a>.</p>
      </div>
    </div>
  </section>

  <section class="content" aria-labelledby="partners-title">
    <div class="wrap card-grid">
      <div class="card">
        <h2 id="partners-title">Специалистам и организациям</h2>
        <p>Практические материалы об альтернативной коммуникации и ассистивных технологиях — для знакомства с инструментами и работы с ними.</p>
        <a class="text-link" href="<?php echo esc_url(home_url('/articles/')); ?>">Читать материалы</a>
        <p>Хотите сотрудничать с Линкой? <a href="mailto:feedback@linka.su">Напишите на feedback@linka.su</a>.</p>
        <a class="text-link" href="<?php echo esc_url(home_url('/contacts/')); ?>">Контакты для сотрудничества</a>
      </div>
      <div class="card">
        <h2>Поддержать Линку</h2>
        <p>Добровольные пожертвования помогают поддерживать уставную деятельность АНО «Линка», в том числе развитие доступной среды и бесплатных программ.</p>
        <p>Пожертвование — не оплата консультации, товара или услуги.</p>
        <a class="button" href="<?php echo esc_url(home_url('/donate/')); ?>">Пожертвовать</a>
        <p><a class="text-link" href="<?php echo esc_url(home_url('/fundraising/')); ?>">Посмотреть целевые сборы</a></p>
      </div>
    </div>
  </section>

</main>
<?php get_footer(); ?>
