<?php
/**
 * Standalone LINKa campaign presentation. Payment handling lives on nkolinka.ru.
 */
$seasonal = !empty($settings['seasonal']);
$static_url = preg_replace('~/assets/?$~', '', $asset_url);
$hero = !empty($settings['hero']) ? $settings['hero'] : $asset_url . '/hero.webp';
$people = !empty($settings['people']) ? $settings['people'] : $asset_url . '/tech-people.webp';
$screen = !empty($settings['screen']) ? $settings['screen'] : $asset_url . '/tech-screen.webp';
$og_image = $seasonal ? $asset_url . '/og.jpg' : $hero;
$description = ($seasonal ? 'Новогодняя благотворительная кампания LINKa. ' : 'Поддержка LINKa. ') . 'Помогите нам продолжать создавать новые возможности для общения и обучения людей с инвалидностью.';
$heart = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20.5 4.8c-2.2-2.2-5.8-1.6-8.5 1.4C9.3 3.2 5.7 2.6 3.5 4.8c-3.1 3.1-.6 7.4 8.5 14.5 9.1-7.1 11.6-11.4 8.5-14.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>';
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#F8F3EB">
<title>Каждому есть что сказать — LINKa</title>
<meta name="description" content="<?php echo esc_attr($description); ?>">
<link rel="canonical" href="<?php echo esc_url($base_url . '/'); ?>">
<meta property="og:type" content="website">
<meta property="og:locale" content="ru_RU">
<meta property="og:title" content="Каждому есть что сказать">
<meta property="og:description" content="<?php echo esc_attr($description); ?>">
<meta property="og:url" content="<?php echo esc_url($base_url . '/'); ?>">
<meta property="og:image" content="<?php echo esc_url($og_image); ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="Улыбающийся мальчик и сотрудница LINKa — каждому есть что сказать">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="Каждому есть что сказать">
<meta name="twitter:description" content="<?php echo esc_attr($description); ?>">
<meta name="twitter:image" content="<?php echo esc_url($og_image); ?>">
<link rel="preload" href="<?php echo esc_url($asset_url . '/fonts/cormorant.woff2'); ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?php echo esc_url($static_url . '/style.css?v=20261208'); ?>">
<script defer src="<?php echo esc_url($static_url . '/site.js?v=20261208'); ?>"></script>
</head>
<body data-seasonal="<?php echo $seasonal ? 'true' : 'false'; ?>" data-canonical="<?php echo esc_url($base_url . '/'); ?>">
<a class="skip-link" href="#main">Перейти к содержанию</a>
<svg class="svg-library" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
<defs>
<symbol id="sprig" viewBox="0 0 220 230">
<g fill="none" stroke="currentColor" stroke-linecap="round">
<path d="M28 211Q112 148 179 16" stroke-width="3"/>
<path d="m51 191-22-53m23 52 54-3m-36-23-23-59m24 58 57-10m-37-15-17-62m18 61 53-18m-33-14-6-61m7 60 46-24m-26-14 3-54m-2 52 36-25" stroke-width="2"/>
<path d="m36 156-19-24m20 26-1-37m15 50 31-10m-17-36-18-32m24 42 3-43m17 53 33-20m-23-40-13-31m20 35 8-38m13 43 32-24m-9-24 10-32" stroke-width="1.5"/>
</g><g fill="#C5A46D"><circle cx="87" cy="155" r="4"/><circle cx="134" cy="96" r="4"/><circle cx="56" cy="171" r="3"/></g>
</symbol>
<symbol id="star" viewBox="0 0 70 70"><path d="m35 3 6 25 25 6-25 7-6 26-7-26L3 34l25-6Z" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="m12 11 8 9m35-8-7 9m5 33-6-7" fill="none" stroke="currentColor" stroke-linecap="round"/></symbol>
<symbol id="bow" viewBox="0 0 130 110"><g fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M63 44C32-14-5 25 21 43c11 8 27 9 42 1Zm3 0c24-61 66-29 45-7-10 10-28 13-45 7Z"/><path d="M60 46c-5 24-19 38-35 47l18-1 4 14c16-16 21-38 17-57m5-3c7 19 18 32 35 41l-15 2-1 15C72 83 65 64 69 46Z"/><ellipse cx="64" cy="44" rx="7" ry="6"/></g></symbol>
<symbol id="gift" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 30h40v25H12Zm-4-10h48v10H8Zm24 0v35"/><path d="M32 20C8 20 16 2 25 10c4 3 7 10 7 10Zm0 0C56 20 48 2 39 10c-4 3-7 10-7 10Z"/></g></symbol>
<symbol id="tree" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m32 7-14 17h8L13 39h11L10 53h44L40 39h11L38 24h8ZM32 53v7"/><path d="m23 32 6 2m4 10 6 2m-7-26 4 2"/></g></symbol>
<symbol id="wish-heart" viewBox="0 0 64 64"><path d="M32 53C6 35 5 21 15 15c7-4 13 0 17 6 4-6 10-10 17-6 10 6 9 20-17 38Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></symbol>
<symbol id="voice" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M9 29v6m8-15v24m8-33v42m8-31v20m8-26v32m8-23v14m8-10v6"/></g></symbol>
<symbol id="cards" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="m13 13 29-5 7 39-29 5Z"/><rect x="22" y="17" width="31" height="39" rx="3" fill="#F4EBDD"/><circle cx="32" cy="28" r="3"/><path d="m25 46 8-10 6 6 5-6 6 10"/></g></symbol>
<symbol id="eye" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 32s10-16 27-16 27 16 27 16-10 16-27 16S5 32 5 32Z"/><circle cx="32" cy="32" r="9"/><path d="M32 6v5m-19 1 4 5m34-5-4 5M32 53v5"/></g></symbol>
</defs>
</svg>
<header class="site-header wrap">
<a class="wordmark" href="<?php echo esc_url($base_url . '/'); ?>" aria-label="LINKa — на главную">LINK<span>a</span><small>технологии общения</small></a>
<button class="menu-toggle" type="button" aria-expanded="false" aria-controls="navigation">Меню <span aria-hidden="true">☰</span></button>
<nav id="navigation" aria-label="Основная навигация">
<a href="#about">О кампании</a><a href="#technology">Наши технологии</a><a href="#results">Наши результаты</a><a href="#donate">Как помочь</a>
</nav>
<a class="button button-small" href="#donate">Поддержать <?php echo $heart; ?></a>
</header>
<main id="main">
<section class="hero wrap" id="about">
<div class="hero-copy">
<p class="eyebrow"><?php echo $seasonal ? 'Новогодняя благотворительная кампания LINKa' : 'Технологии общения и ваша поддержка'; ?></p>
<h1>Каждому есть<br>что <em>сказать</em></h1>
<?php if ($seasonal) : ?><p>В Новый год мы загадываем желания, поздравляем близких, делимся мечтами и произносим друг другу самые важные слова.</p><?php endif; ?>
<p>Но, к сожалению, не у всех есть возможность самостоятельно рассказать о том, что важно.</p>
<p>Мы создаём технологии, которые помогают детям и взрослым с тяжёлой инвалидностью выражать себя, учиться, говорить и делать выбор.</p>
<p class="hero-invitation"><?php echo $seasonal ? 'Давайте вместе сделаем так, чтобы в новом году каждый мог быть услышан.' : 'Давайте вместе сделаем так, чтобы каждый мог быть услышан.'; ?></p>
</div>
<figure class="hero-portrait">
<div class="photo-mat"><img src="<?php echo esc_url($hero); ?>" width="860" height="495" alt="Улыбающийся мальчик и сотрудница LINKa на занятии за ноутбуком" fetchpriority="high" style="object-position:<?php echo esc_attr((string) max(0, min(100, (int) ($settings['hero_x'] ?? 50)))); ?>% <?php echo esc_attr((string) max(0, min(100, (int) ($settings['hero_y'] ?? 50)))); ?>%;transform:scale(<?php echo esc_attr((string) max(1, min(2, (float) ($settings['hero_scale'] ?? 1)))); ?>)"></div>
<?php if ($seasonal) : ?>
<svg class="garland holiday" viewBox="0 0 600 100" aria-hidden="true">
<path d="M5 12Q290 125 595 7" fill="none" stroke="#64745B" stroke-width="1.5"/>
<g fill="#EFD49A" stroke="#C5A46D" stroke-width="1">
<path d="m45 27 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/><path d="m130 50 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/>
<path d="m220 64 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/><path d="m310 66 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/>
<path d="m400 56 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/><path d="m490 36 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/><path d="m565 16 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/>
</g></svg>
<?php endif; ?>
<?php if ($seasonal) : ?><svg class="sprig hero-sprig holiday" aria-hidden="true"><use href="#sprig"/></svg><svg class="bow hero-bow holiday" aria-hidden="true"><use href="#bow"/></svg><?php endif; ?>
<svg class="star hero-star" aria-hidden="true"><use href="#star"/></svg>
</figure>
<a class="button hero-action" href="#donate"><?php echo $seasonal ? 'Поддержать новогодний сбор' : 'Поддержать LINKa'; ?> <?php echo $heart; ?></a>
</section>
<section class="wishes section wrap" aria-labelledby="wishes-title">
<h2 id="wishes-title">Такие простые <em>желания</em></h2>
<div class="wish-notes">
<svg class="wish-string" viewBox="0 0 1200 80" preserveAspectRatio="none" aria-hidden="true"><path d="M0 10Q600 125 1200 10" fill="none" stroke="#8C303C" stroke-width="1.5"/></svg>
<svg class="wish-string wish-string-second" viewBox="0 0 1200 80" preserveAspectRatio="none" aria-hidden="true"><path d="M0 10Q600 125 1200 10" fill="none" stroke="#8C303C" stroke-width="1.5"/></svg>
<?php
$wishes = $seasonal ? ['Самостоятельно выбрать новогодний подарок.', 'Выучить и рассказать новогоднее стихотворение.', 'Поздравить друга с Новым годом.', 'Сказать близким: «Я вас люблю».'] : ['Самостоятельно выбрать подарок.', 'Выучить и рассказать стихотворение.', 'Поздравить друга.', 'Сказать близким: «Я вас люблю».'];
$wish_icons = ['gift', 'star', 'tree', 'wish-heart'];
foreach ($wishes as $index => $wish) : ?>
<div class="wish-note"><svg class="bow note-bow" aria-hidden="true"><use href="#bow"/></svg><svg class="wish-icon" aria-hidden="true"><use href="<?php echo esc_attr('#' . $wish_icons[$index]); ?>"/></svg><p><?php echo esc_html($wish); ?></p></div>
<?php endforeach; ?>
</div>
<div class="centered-copy"><p>То, что для одних является привычной частью жизни, для других может быть заветной мечтой.</p><p class="serif-lead">Благодаря технологиям эти мечты могут стать реальностью.</p></div>
</section>
<section class="technology section" id="technology">
<div class="wrap">
<div class="section-intro"><h2>Технологии, которые<br><em>меняют жизнь</em></h2><p>Когда привычные способы общения недоступны, на помощь приходят технологии.</p><p>Мы разрабатываем программы, которые учитывают индивидуальные возможности человека и помогают ему взаимодействовать с окружающим миром.</p></div>
<div class="technology-layout">
<div class="technology-photos"><figure><img src="<?php echo esc_url($people); ?>" alt="Девочка со взрослыми выполняет задание на ноутбуке" loading="lazy" width="1100" height="825" style="object-position:<?php echo (int) ($settings['people_x'] ?? 50); ?>% <?php echo (int) ($settings['people_y'] ?? 50); ?>%;transform:scale(<?php echo esc_attr((string) ($settings['people_scale'] ?? 1)); ?>)"></figure><figure class="screen-photo"><img src="<?php echo esc_url($screen); ?>" alt="Участницы занятия смотрят на изображения петуха и мыши в программе на экране ноутбука" loading="lazy" width="1100" height="825" style="object-position:<?php echo (int) ($settings['screen_x'] ?? 50); ?>% <?php echo (int) ($settings['screen_y'] ?? 50); ?>%;transform:scale(<?php echo esc_attr((string) ($settings['screen_scale'] ?? 1)); ?>)"></figure></div>
<div class="technology-stories">
<article><svg class="technology-icon" aria-hidden="true"><use href="#voice"/></svg><div><h3>Текст становится голосом</h3><p>Программа озвучивает набранный текст, позволяя человеку вести диалог с окружающими.</p></div></article>
<article><svg class="technology-icon" aria-hidden="true"><use href="#cards"/></svg><div><h3>Изображения становятся словами</h3><p>С помощью карточек можно отвечать на вопросы, выражать желания и рассказывать о своих потребностях.</p></div></article>
<article><svg class="technology-icon" aria-hidden="true"><use href="#eye"/></svg><div><h3>Взгляд открывает новые возможности</h3><p>Даже если человек не может управлять руками, с помощью взгляда он может выбирать изображения на экране, отвечать на вопросы, выражать свои желания и выполнять учебные задания.</p></div></article>
</div>
</div>
<p class="technology-closing serif-lead">За каждой технологией — возможность сделать то,<br>что раньше было недоступно.</p>
</div>
</section>
<section class="results section" id="results">
<div class="wrap">
<h2>За каждой цифрой —<br><em>человеческая история</em></h2>
<p>Нашими программами уже пользуются тысячи людей.</p>
<div class="statistics"><div><strong>2 405</strong><span>пользователей «Напиши»</span></div><svg class="star" aria-hidden="true"><use href="#star"/></svg><div><strong>1 498</strong><span>пользователей «Покажи»</span></div></div>
<p class="caption">Количество активных пользователей программ за 2025 год.</p>
<div class="centered-copy"><p>За этими цифрами — первые самостоятельные ответы, новые знания, маленькие и большие открытия, радость общения с близкими.</p><p><?php echo $seasonal ? 'В новом году мы хотим, чтобы таких историй стало ещё больше.' : 'Мы хотим, чтобы таких историй стало ещё больше.'; ?></p></div>
</div>
</section>
<section class="team section">
<div class="letter wrap">
<?php if ($seasonal) : ?><svg class="sprig letter-sprig holiday" aria-hidden="true"><use href="#sprig"/></svg><svg class="bow letter-bow holiday" aria-hidden="true"><use href="#bow"/></svg><?php endif; ?>
<h2><?php echo $seasonal ? 'Друзья, у нас тоже есть новогоднее желание — <em>продолжить своё дело.</em>' : 'Друзья, мы хотим <em>продолжить своё дело.</em>'; ?></h2>
<div class="letter-copy">
<p><?php echo $seasonal ? 'В новом году мы мечтаем познакомиться с новыми семьями, радоваться вместе с ними первым успехам, совершенствовать наши программы и открывать всё больше возможностей для людей с инвалидностью.' : 'Мы мечтаем познакомиться с новыми семьями, радоваться вместе с ними первым успехам, совершенствовать наши программы и открывать всё больше возможностей для людей с инвалидностью.'; ?></p>
<?php if ($seasonal) : ?><p class="letter-important">На данном этапе наших средств хватит только на пару месяцев стабильной работы.</p><?php endif; ?>
<p><strong>Поэтому сейчас нам очень нужна ваша поддержка!</strong> Чтобы сохранить команду специалистов, обеспечить работу существующих программ и продолжить развитие наших технологий.</p>
<p>Каждое ваше пожертвование — это вклад в нашу общую работу и в будущее людей, для которых технологии становятся возможностью общаться, учиться и жить более самостоятельной жизнью.</p>
<?php if ($seasonal) : ?><p class="serif-lead">Помогите нашему новогоднему желанию сбыться.</p><?php endif; ?>
<p class="signature">С уважением и благодарностью,<br>команда LINKa</p>
<a class="button" href="#donate">Поддержать LINKa <?php echo $heart; ?></a>
</div>
</div>
</section>
<section class="donate section wrap" id="donate">
<h2>Станьте частью <em>нашей истории</em></h2>
<p class="donate-intro">Каждое пожертвование, независимо от суммы, помогает нам продолжать своё дело.</p>
<?php if (isset($settings['total']) && $settings['total'] !== '') : ?>
<p class="donation-total"><?php echo $seasonal ? 'Собрано через новогоднюю кампанию' : 'Новогодняя кампания: поступило на ' . esc_html($settings['total_date'] ?? ''); ?> <strong><?php echo esc_html($settings['total']); ?> ₽</strong><?php if ($seasonal && !empty($settings['total_date'])) : ?><span>На <?php echo esc_html($settings['total_date']); ?></span><?php endif; ?><span>После комиссии, за вычетом подтверждённых возвратов.</span></p>
<?php endif; ?>
<div class="form-paper"><iframe id="donation-form" src="<?php echo esc_url($form_url); ?>" title="Форма пожертвования" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
<p class="donation-fallback"><a href="<?php echo esc_url($form_url); ?>" target="_blank" rel="noopener">Открыть форму в отдельном окне <span aria-hidden="true">↗</span></a></p>
<div class="donation-thanks">
<?php if ($seasonal) : ?><svg class="winter-house holiday" viewBox="0 0 240 180" aria-hidden="true">
<g fill="none" stroke="#234839" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M40 143h158M64 140V76l56-45 58 45v64M52 78l68-56 70 56M151 42V20h16v36"/><path fill="#E7EBDF" d="M73 80h94v60H73Z"/><path fill="#F2D8A5" d="M89 89h22v24H89Zm43 0h22v24h-22Z"/><path d="M100 89v24m-11-12h22m32-12v24m-11-12h22m-15 27v-10h-19v22M40 143q75-12 158 0M23 143V96m-15 24 15-24 16 24m-34 12 18-22 19 22m158 12V89m-15 25 15-25 16 25m-32 14 16-23 19 23"/><path stroke="#C5A46D" d="m45 35 3 8 8 3-8 3-3 8-2-8-8-3 8-3Zm148-23 2 7 7 2-7 2-2 7-2-7-7-2 7-2Z"/></g><path d="M155 10q-12-10 3-15" fill="none" stroke="#C5A46D" stroke-width="2"/><path d="m64 76 56-45 58 45" fill="none" stroke="#F8F3EB" stroke-width="7"/></svg><?php endif; ?>
<p class="serif-lead">Спасибо, что верите в нас!<br><em>Вместе мы можем больше!</em></p>
</div>
</section>
<section class="share section">
<div class="wrap share-layout"><div><h2>Добрым делом<br>можно <em>поделиться</em></h2></div><div><p>Расскажите о нас своим друзьям, коллегам и близким.</p><p>Возможно, именно благодаря вам о LINKе узнает семья, которая давно ищет доступный способ общения для своего ребёнка. Или человек, который захочет поддержать наше дело.</p><button class="button button-outline" id="native-share" type="button">Поделиться сбором <span aria-hidden="true">↗</span></button><div class="share-links"><a id="share-telegram" href="https://t.me/share/url" target="_blank" rel="noopener noreferrer">Telegram</a><a id="share-vk" href="https://vk.com/share.php" target="_blank" rel="noopener noreferrer">ВКонтакте</a><button type="button" id="copy-link">Скопировать ссылку</button></div><p class="share-status" id="share-status" role="status" aria-live="polite"></p></div></div>
</section>
<section class="farewell section wrap">
<svg class="star" aria-hidden="true"><use href="#star"/></svg>
<h2><?php echo $seasonal ? 'Время загадывать <em>желания</em>' : 'Пусть каждый будет <em>услышан</em>'; ?></h2>
<div class="centered-copy">
<p><?php echo $seasonal ? 'Пусть в новом году будет больше поводов для радости, тёплых встреч, удивительных открытий и долгожданных разговоров.' : 'Пусть будет больше поводов для радости, тёплых встреч, удивительных открытий и долгожданных разговоров.'; ?></p>
<p>Пусть у каждого будет возможность делиться своими мечтами и воплощать их в жизнь.</p>
<p>С вашей помощью мы можем продолжать своё дело.</p>
<?php if ($seasonal) : ?><p class="serif-lead holiday">С Новым годом!</p><?php endif; ?>
<p class="signature">Ваша команда LINKa <?php echo $heart; ?></p>
</div>
</section>
</main>
<footer class="site-footer">
<div class="wrap footer-grid">
<div><a class="wordmark" href="https://nkolinka.ru/" aria-label="Официальный сайт LINKa">LINK<span>a</span><small>технологии общения</small></a><p class="legal-name">Автономная некоммерческая организация в сфере развития доступной среды и повышения коммуникативных навыков людей с ОВЗ «Линка»</p><a href="mailto:feedback@linka.su">feedback@linka.su</a><p class="cancellation-info">Отключить ежемесячные пожертвования можно самостоятельно по защищённой ссылке в письме на вашу электронную почту.</p></div>
<div class="footer-links"><a href="https://nkolinka.ru/">Основной сайт LINKa</a><a href="https://nkolinka.ru/donation-offer/">Оферта о добровольном пожертвовании</a><a href="https://nkolinka.ru/donation-consent/">Согласие на обработку персональных данных</a><a href="https://nkolinka.ru/privacy-policy/">Политика обработки персональных данных</a><a href="https://nkolinka.ru/requisites/">Реквизиты</a><a href="https://nkolinka.ru/reports/">Отчёты</a></div>
<div class="footer-registration"><p>ОГРН 1267800046975<br>ИНН 7840128432 · КПП 784001001<br><span>© LINKa, 2026</span></p><p><a href="https://vk.ru/club82453180" target="_blank" rel="noopener noreferrer">LINKa ВКонтакте ↗</a></p><p>Обезличенные счётчики помогают понять, откуда узнают о кампании. Данные жертвователей в них не передаются.</p></div>
</div>
</footer>
</body>
</html>
