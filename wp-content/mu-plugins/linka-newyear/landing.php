<?php
/**
 * Standalone LINKa campaign presentation. Payment handling lives on nkolinka.ru.
 */
$seasonal = !empty($settings['seasonal']);
$preview = !empty($preview);
$static_url = preg_replace('~/assets/?$~', '', $asset_url);
$hero = linka_newyear_photo_url($settings, 'hero', $asset_url);
$people = linka_newyear_photo_url($settings, 'people', $asset_url);
$screen = linka_newyear_photo_url($settings, 'screen', $asset_url);
$video_spec = linka_newyear_video_manifest();
$video_url = $seasonal && !$preview ? linka_newyear_video_url($settings) : '';
$og_image = $seasonal ? $asset_url . '/og.jpg?v=20261209' : $hero;
$description = ($seasonal ? 'Новогодняя благотворительная кампания «Линки». ' : 'Поддержка «Линки». ') . 'Помогите нам продолжать создавать новые возможности для общения и обучения людей с инвалидностью.';
$heart = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20.5 4.8c-2.2-2.2-5.8-1.6-8.5 1.4C9.3 3.2 5.7 2.6 3.5 4.8c-3.1 3.1-.6 7.4 8.5 14.5 9.1-7.1 11.6-11.4 8.5-14.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>';
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#F8F3EB">
<link rel="icon" type="image/svg+xml" href="<?php echo esc_url($asset_url . '/favicon.svg'); ?>">
<title>Каждому есть что сказать — Линка</title>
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
<meta property="og:image:alt" content="Улыбающийся мальчик и сотрудница «Линки» — каждому есть что сказать">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="Каждому есть что сказать">
<meta name="twitter:description" content="<?php echo esc_attr($description); ?>">
<meta name="twitter:image" content="<?php echo esc_url($og_image); ?>">
<link rel="stylesheet" href="<?php echo esc_url($static_url . '/style.css?v=20261221-draft'); ?>">
<?php if (!$preview) : ?><script defer src="<?php echo esc_url($static_url . '/site.js?v=20261209-v3'); ?>"></script><?php endif; ?>
<?php if (!$preview) : ?><script defer src="<?php echo esc_url($static_url . '/progress.js?v=20261211-net'); ?>"></script><?php endif; ?>
<?php if (!$preview) : ?><script defer src="<?php echo esc_url($static_url . '/media.js?v=20261221'); ?>"></script><?php endif; ?>
</head>
<body data-seasonal="<?php echo $seasonal ? 'true' : 'false'; ?>" data-canonical="<?php echo esc_url($base_url . '/'); ?>">
<a class="skip-link" href="#main">Перейти к содержанию</a>
<svg class="svg-library" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
<defs>
<symbol id="star" viewBox="0 0 70 70"><path d="m35 5 8 22 23 1-18 15 6 23-19-13-20 13 7-23L4 28l23-1Z" fill="#F0D7A5" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m35 13 5 18 17 1-14 10 5 15-13-10-14 10 5-16-13-9 17-1Z" fill="none" stroke="currentColor" stroke-width=".7"/></symbol>
<symbol id="bow" viewBox="0 0 130 110"><g fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"><path d="M64 46C23-4 0 24 24 39c12 7 28 8 40 7Zm0 0c34-52 66-30 43-12-10 9-27 12-43 12ZM63 47 27 82m39-35 36 35M61 49l-2 49m9-49 5 49"/></g></symbol>
<symbol id="gift" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 30h40v25H12Zm-4-10h48v10H8Zm24 0v35"/><path d="M32 20C8 20 16 2 25 10c4 3 7 10 7 10Zm0 0C56 20 48 2 39 10c-4 3-7 10-7 10Z"/></g></symbol>
<symbol id="tree" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m32 7-14 17h8L13 39h11L10 53h44L40 39h11L38 24h8ZM32 53v7"/><path d="m23 32 6 2m4 10 6 2m-7-26 4 2"/></g></symbol>
<symbol id="wish-heart" viewBox="0 0 64 64"><path d="M32 53C6 35 5 21 15 15c7-4 13 0 17 6 4-6 10-10 17-6 10 6 9 20-17 38Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></symbol>
<symbol id="voice" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M9 29v6m8-15v24m8-33v42m8-31v20m8-26v32m8-23v14m8-10v6"/></g></symbol>
<symbol id="cards" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="m13 13 29-5 7 39-29 5Z"/><rect x="22" y="17" width="31" height="39" rx="3" fill="#F4EBDD"/><circle cx="32" cy="28" r="3"/><path d="m25 46 8-10 6 6 5-6 6 10"/></g></symbol>
<symbol id="eye" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 32s10-16 27-16 27 16 27 16-10 16-27 16S5 32 5 32Z"/><circle cx="32" cy="32" r="9"/><path d="M32 6v5m-19 1 4 5m34-5-4 5M32 53v5"/></g></symbol>
<symbol id="megaphone" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 26h12L48 13v37L22 38H10a6 6 0 0 1-6-6 6 6 0 0 1 6-6Zm12 0v12m-9 0 6 17h8l-5-17m32-17 5-5m-4 16h7m-8 11 5 5"/></g></symbol>
</defs>
</svg>
<header class="site-header wrap">
<a class="wordmark" href="<?php echo esc_url($base_url . '/'); ?>">Линка</a>
<button class="menu-toggle" type="button" aria-expanded="false" aria-controls="navigation">Меню <span aria-hidden="true">☰</span></button>
<nav id="navigation" aria-label="Основная навигация">
<a href="#about">О кампании</a><a href="#technology">Наши технологии</a><a href="#results">Наши результаты</a><a href="#donate">Как помочь</a>
</nav>
<a class="button button-small" href="#donate">Поддержать <?php echo $heart; ?></a>
</header>
<main id="main">
<section class="hero wrap" id="about">
<div class="hero-copy">
<?php if (!$seasonal) : ?><p class="eyebrow">Технологии общения и ваша поддержка</p><?php endif; ?>
<h1>Каждому есть<br>что <em>сказать</em></h1>
<?php if ($seasonal) : ?><p data-copy-id="hero.intro.1">У каждого из нас есть мечты, и каждому есть кого поздравить под Новый год.</p><?php endif; ?>
<p data-copy-id="hero.intro.2">Неважно, произносим мы слова голосом или набираем на экране — рукой или взглядом. Важно, чтобы нас услышали.</p>
<p data-copy-id="hero.intro.3">«Линка» создаёт технологии, которые помогают детям и взрослым с речевыми и двигательными нарушениями быть услышанными.</p>
<?php if ($seasonal) : ?><p class="hero-invitation" data-copy-id="hero.invitation">Давайте вместе сделаем так, чтобы в новом году у каждого человека была возможность шутить, спорить, требовать пирожное, желать спокойной ночи и признаваться в любви.</p><?php else : ?><p class="hero-invitation">Давайте вместе сделаем так, чтобы каждый мог быть услышан.</p><?php endif; ?>
</div>
<figure class="hero-portrait" id="hero-media" data-newyear-media>
<div class="photo-mat">
<img data-photo="hero" src="<?php echo esc_url($hero); ?>" width="1280" height="720" alt="Пользователь программы «Линка» перед экраном компьютера" fetchpriority="high" style="<?php echo esc_attr(linka_newyear_photo_style($settings, 'hero')); ?>">
<?php if ($video_url !== '' && $video_spec !== null) : ?>
<video data-newyear-video src="<?php echo esc_url($video_url); ?>" poster="<?php echo esc_url($hero); ?>" width="<?php echo esc_attr($video_spec['width']); ?>" height="<?php echo esc_attr($video_spec['height']); ?>" controls muted loop playsinline preload="none" aria-label="Поздравление с помощью программы «Линка»">
<track kind="captions" srclang="ru" label="Русский" default src="<?php echo esc_url($static_url . '/' . $video_spec['captions_path']); ?>">
Ваш браузер не поддерживает видео. Текст записи доступен ниже.
</video>
<?php endif; ?>
</div>
<?php if ($video_url !== '') : ?><div class="media-actions"><button data-newyear-sound type="button" class="button button-outline" aria-pressed="false" hidden>Послушать</button><span data-newyear-media-status role="status" aria-live="polite"></span></div><?php endif; ?>
<?php if ($seasonal && $video_spec !== null) : ?><details class="media-transcript"><summary>Текст записи</summary><p><?php echo esc_html($video_spec['transcript']); ?></p></details><?php endif; ?>
<?php if ($seasonal) : ?>
<svg class="garland holiday" viewBox="0 0 600 100" aria-hidden="true">
<path d="M5 12Q290 125 595 7" fill="none" stroke="#64745B" stroke-width="1.5"/>
<g fill="#EFD49A" stroke="#C5A46D" stroke-width="1">
<path d="m45 27 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/><path d="m130 50 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/>
<path d="m220 64 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/><path d="m310 66 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/>
<path d="m400 56 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/><path d="m490 36 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/><path d="m565 16 1 11m-5 0h10v9a5 7 0 0 1-10 0Z"/>
</g></svg>
<?php endif; ?>
<?php if ($seasonal) : ?><img class="hero-sprig holiday" src="<?php echo esc_url($asset_url . '/pine-sprig.webp'); ?>" alt="" width="140" height="92"><?php endif; ?>
<svg class="star hero-star" aria-hidden="true"><use href="#star"/></svg>
</figure>
<a class="button hero-action" href="#donate"><?php echo $seasonal ? 'Поддержать новогодний сбор' : 'Поддержать «Линку»'; ?> <?php echo $heart; ?></a>
</section>
<section class="wishes section wrap" aria-labelledby="wishes-title">
<?php if ($seasonal) : ?><img class="wishes-sprig holiday" src="<?php echo esc_url($asset_url . '/pine-sprig.webp'); ?>" alt="" width="140" height="92"><?php endif; ?>
<?php if ($seasonal) : ?><span class="wish-stars holiday" aria-hidden="true"><span></span><span></span><span></span><span></span></span><?php endif; ?>
<h2 id="wishes-title"><span data-copy-id="wishes.title.1">Праздник становится особенным, когда каждый привносит в него</span> <em data-copy-id="wishes.title.2">что-то своё</em></h2>
<div class="wish-notes">
<svg class="wish-string" viewBox="0 0 1200 80" preserveAspectRatio="none" aria-hidden="true"><path d="M0 10Q600 125 1200 10" fill="none" stroke="#8C303C" stroke-width="1.5"/></svg>
<svg class="wish-string wish-string-second" viewBox="0 0 1200 80" preserveAspectRatio="none" aria-hidden="true"><path d="M0 10Q600 125 1200 10" fill="none" stroke="#8C303C" stroke-width="1.5"/></svg>
<?php
$wishes = ['Сам выбирает фильм', 'Решает, что готовить на стол', 'Заказывает подарок', 'Пишет другу поздравление'];
$wish_icons = ['tree', 'wish-heart', 'gift', 'wish-heart'];
foreach ($wishes as $index => $wish) : ?>
<div class="wish-note"><svg class="bow note-bow" aria-hidden="true"><use href="#bow"/></svg><p data-copy-id="<?php echo esc_attr('wishes.item.' . ($index + 1)); ?>"><?php echo esc_html($wish); ?></p><svg class="wish-icon" aria-hidden="true"><use href="<?php echo esc_attr('#' . $wish_icons[$index]); ?>"/></svg></div>
<?php endforeach; ?>
</div>
</section>
<section class="technology section" id="technology">
<div class="wrap technology-layout">
<div class="technology-photos">
<figure><img data-photo="people" src="<?php echo esc_url($people); ?>" alt="Рисунок: белая часовня с зелёной крышей на холме, поросшем кустами, на фоне голубого неба" loading="lazy" width="696" height="516" style="<?php echo esc_attr(linka_newyear_photo_style($settings, 'people')); ?>"></figure>
<figure class="eye-tree"><img data-photo="screen" src="<?php echo esc_url($screen); ?>" alt="Рисунок: цветущее дерево с пышной зелёной кроной на зелёном холме" loading="lazy" width="1280" height="600" style="<?php echo esc_attr(linka_newyear_photo_style($settings, 'screen')); ?>"></figure>
<p class="eye-credit" data-copy-id="drawings.credit">Нарисовано взглядом в «Линке». Ваня Смирнов, 10 лет</p>
</div>
<div class="technology-content">
<div class="section-intro"><h2>Технологии, которые <em>меняют жизнь</em></h2><p data-copy-id="technology.intro">Не все люди умеют говорить собственным голосом. Но общение без устной речи существует — его называют альтернативной коммуникацией. «Линка» разрабатывает программы для альтернативной коммуникации.</p></div>
<div class="technology-stories">
<article><svg class="technology-icon" aria-hidden="true"><use href="#voice"/></svg><div><h3>Текст становится голосом</h3><p data-copy-id="technology.story.voice">Пользователь набирает текст удобным ему способом, а программа его озвучивает.</p></div></article>
<article><svg class="technology-icon" aria-hidden="true"><use href="#cards"/></svg><div><h3>Изображения становятся словами</h3><p data-copy-id="technology.story.cards">Пользователь выбирает карточки с картинками, а программа произносит их вслух.</p></div></article>
<article><svg class="technology-icon" aria-hidden="true"><use href="#eye"/></svg><div><h3>Взгляд открывает новые возможности</h3><p data-copy-id="technology.story.gaze">Пользователь может управлять программами «Линка» с помощью взгляда.</p></div></article>
</div>
<p class="technology-closing serif-lead" data-copy-id="technology.closing">Каждую нашу разработку — от озвучки текста до игрового джойстика для «Нинтендо», которым можно управлять взглядом, — вдохновил человек, который очень хотел сделать то, что легко удавалось всем остальным людям вокруг него.</p>
</div>
</div>
</section>
<section class="founder-quote section wrap" data-founder-slot aria-label="Слово основателя"<?php echo empty($settings['founder_visible']) ? ' hidden' : ''; ?>><?php echo linka_newyear_founder_html($settings); ?></section>
<section class="results section" id="results">
<div class="wrap results-strip">
<h2>За каждой цифрой — <br><em>история человека</em></h2>
<div class="results-numbers"><p class="results-intro">Программами «Линка» уже пользуются тысячи людей.</p>
<div class="statistics"><div><strong>2 405</strong><span>активных пользователей<br>«Напиши»</span><p class="statistic-description">Набор текста с озвучиванием.</p></div><div><strong>1 498</strong><span>активных пользователей<br>«Покажи»</span><p class="statistic-description">Общение с помощью картинок и карточек.</p></div></div>
<p class="caption">Количество активных пользователей программ за 2025 год.</p>
</div>
<p class="results-story">За этими цифрами — первые самостоятельные ответы, новые знания, маленькие и большие открытия, радость общения с близкими.</p>
</div>
<p class="results-closing wrap"><?php echo $seasonal ? 'В новом году мы хотим, чтобы таких историй стало ещё больше.' : 'Мы хотим, чтобы таких историй стало ещё больше.'; ?></p>
</section>
<?php
$supporters = linka_newyear_links_html($settings['partners'] ?? [], 'partners');
if (empty($settings['partners'])) {
    $supporters = linka_newyear_supporters_html($settings['supporters'] ?? '');
}
?>
<?php if ($supporters !== '') : ?>
<aside class="supporters section wrap" id="supporters" aria-labelledby="supporters-title">
<h2 id="supporters-title">Нас поддерживают</h2>
<div class="supporters-content"><?php echo $supporters; ?></div>
</aside>
<?php endif; ?>
<div class="support-layout wrap">
<section class="team section">
<div class="letter">
<h2><?php if ($seasonal) : ?><span data-copy-id="letter.title.1">Друзья, у нас тоже есть новогоднее желание.</span> <em data-copy-id="letter.title.2">Мы хотим продолжать работать.</em><?php else : ?>Друзья, мы хотим <em>продолжить своё дело.</em><?php endif; ?></h2>
<div class="letter-copy">
<?php if ($seasonal) : ?><p data-copy-id="letter.intro">В наступающем году мы хотим пригласить новых пользователей и разработать новые развивающие приложения «Линка», которыми смогут пользоваться дети и взрослые с речевыми и двигательными нарушениями.</p>
<p class="letter-important"><span data-copy-id="letter.important">Сейчас у нас есть деньги на два месяца стабильной работы.</span></p><?php else : ?><p>Мы мечтаем познакомиться с новыми семьями, радоваться вместе с ними первым успехам, совершенствовать наши программы и открывать всё больше возможностей для людей с инвалидностью.</p><?php endif; ?>
<p><strong data-copy-id="letter.support">Поддержите нашу работу пожертвованием!</strong></p>
<?php if ($seasonal) : ?><p data-copy-id="letter.body">Мы хотим, чтобы с помощью новейших технологий люди с инвалидностью становились более самостоятельными, взрослыми и счастливыми. Если вы нас поддержите, в новом году мы сделаем всё, чтобы наши пользователи делали невозможные для них прежде вещи — иными словами, творили чудеса.</p><?php else : ?><p>Каждое ваше пожертвование — это вклад в нашу общую работу и в будущее людей, для которых технологии становятся возможностью общаться, учиться и жить более самостоятельной жизнью.</p><?php endif; ?>
<?php if ($seasonal) : ?><p class="serif-lead">Помогите нашему новогоднему желанию сбыться.</p><?php endif; ?>
<?php if ($seasonal) : ?><p class="signature"><span data-copy-id="letter.signature.1">С Новым годом!</span><br><span data-copy-id="letter.signature.2">Команда «Линки»</span></p><?php else : ?><p class="signature">С уважением и благодарностью,<br>команда «Линки»</p><?php endif; ?>
<a class="button letter-action" href="#donate">Поддержать «Линку» <?php echo $heart; ?></a>
</div>
</div>
</section>
<section class="donate section" id="donate">
<h2>Станьте частью <em data-copy-id="donate.title">истории «Линки»</em></h2>
<?php $progress = $settings['progress'] ?? null; ?>
<div class="donation-progress" id="donation-progress" data-newyear-progress data-newyear-endpoint="/newyear-progress/">
<p><span><?php echo $seasonal ? 'Поступило на счёт:' : 'Новогодняя кампания: поступило на счёт:'; ?> <strong data-newyear-collected><?php echo $progress ? esc_html(linka_newyear_money($progress['collected_kopeks'])) : 'Сумма временно недоступна'; ?></strong></span><span data-newyear-goal-wrap<?php echo $progress && $progress['goal_kopeks'] !== null ? '' : ' hidden'; ?>>Цель: <strong data-newyear-goal><?php echo $progress && $progress['goal_kopeks'] !== null ? esc_html(linka_newyear_money($progress['goal_kopeks'])) : ''; ?></strong></span></p>
<div class="progress-track" data-newyear-track role="progressbar" aria-label="Прогресс сбора" aria-valuemin="0" aria-valuemax="100"<?php if ($progress && $progress['percent'] !== null) : ?> aria-valuenow="<?php echo esc_attr($progress['percent']); ?>"<?php else : ?> hidden<?php endif; ?>><span data-newyear-percent style="width:<?php echo esc_attr($progress['percent'] ?? 0); ?>%"><?php echo isset($progress['percent']) ? esc_html($progress['percent'] . '%') : ''; ?></span></div>
<p class="progress-date">За вычетом комиссии и подтверждённых возвратов. Обновляется автоматически.</p>
<p class="progress-date" data-newyear-pending<?php echo !empty($progress['pending_income']) ? '' : ' hidden'; ?>>Есть подтверждённые пожертвования, ожидающие расчёта комиссии</p>
<p class="progress-date" data-newyear-status role="status" aria-live="polite"><?php echo $progress ? '' : 'Обновление суммы временно недоступно; повторим автоматически.'; ?></p>
</div>
<div class="form-paper"><?php if ($preview) : ?><div class="photo-preview-placeholder" role="note">Форма пожертвования в предпросмотре отключена.</div><?php else : ?><iframe id="donation-form" src="<?php echo esc_url($form_url); ?>" title="Форма пожертвования" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe><?php endif; ?></div>
<div class="donation-thanks">
<p class="serif-lead">Спасибо, что верите в нас!<br><em>Вместе мы можем больше!</em></p>
</div>
<p class="donation-fallback"><a href="<?php echo esc_url($form_url); ?>" target="_blank" rel="noopener">Открыть форму в отдельном окне <span aria-hidden="true">↗</span></a></p>
</section>
</div>
<section class="share section">
<div class="wrap share-layout"><div class="share-heading"><svg aria-hidden="true"><use href="#megaphone"/></svg><h2>Добрым делом<br>можно <em>поделиться</em></h2></div><div class="share-copy"><p>Расскажите о нас своим друзьям, коллегам и близким.</p><p data-copy-id="share.body">Возможно, именно благодаря вам о «Линке» узнает семья, которая давно ищет доступный способ общения для родственника или ребенка. Или единомышленник, который захочет поддержать наше дело.</p></div><div class="share-actions"><button class="button button-outline" id="native-share" type="button">Поделиться сбором <span aria-hidden="true">↗</span></button><div class="share-links"><a id="share-telegram" href="https://t.me/share/url" target="_blank" rel="noopener noreferrer">Telegram</a><a id="share-vk" href="https://vk.com/share.php" target="_blank" rel="noopener noreferrer">ВКонтакте</a><button type="button" id="copy-link">Скопировать ссылку</button></div><p class="share-status" id="share-status" role="status" aria-live="polite"></p></div></div>
</section>
<section class="farewell section wrap">
<?php if ($seasonal) : ?><img class="farewell-house holiday" src="<?php echo esc_url($asset_url . '/winter-house.webp'); ?>" alt="" width="290" height="151" loading="lazy"><img class="farewell-trees holiday" src="<?php echo esc_url($asset_url . '/winter-trees.webp'); ?>" alt="" width="229" height="151" loading="lazy"><?php endif; ?>
<svg class="star" aria-hidden="true"><use href="#star"/></svg>
<h2><?php echo $seasonal ? 'Время загадывать <em>желания</em>' : 'Пусть каждый будет <em>услышан</em>'; ?></h2>
<div class="centered-copy">
<p class="wish-big" data-copy-id="farewell.wish">Пусть у каждого случится тот самый разговор, которого ждёшь всю жизнь!</p>
<p class="help" data-copy-id="farewell.help">С вашей помощью мы сможем продолжать своё дело.</p>
<?php if ($seasonal) : ?><p class="serif-lead holiday">С Новым годом!</p><?php endif; ?>
<p class="signature">Ваша команда «Линки» <?php echo $heart; ?></p>
</div>
</section>
<?php $socials = linka_newyear_links_html($settings['socials'] ?? [], 'socials'); ?>
<?php if ($socials !== '') : ?>
<aside class="socials section wrap" id="socials" aria-labelledby="socials-title">
<h2 id="socials-title">Будем на связи!</h2>
<p>Следите за нашими новостями.</p>
<nav class="socials-links" aria-label="Социальные сети Линки"><?php echo $socials; ?></nav>
</aside>
<?php endif; ?>
</main>
<footer class="site-footer">
<div class="wrap footer-grid">
<div><a class="wordmark" href="https://nkolinka.ru/">Линка<small>технологии общения</small></a><p class="legal-name">Автономная некоммерческая организация в сфере развития доступной среды и повышения коммуникативных навыков людей с ОВЗ «Линка»</p><a href="mailto:nb@nkolinka.ru">nb@nkolinka.ru</a><p class="cancellation-info">Отключить ежемесячные пожертвования можно самостоятельно по защищённой ссылке в письме на вашу электронную почту.</p></div>
<div class="footer-links"><a href="https://nkolinka.ru/">Основной сайт «Линки»</a><a href="https://nkolinka.ru/donation-offer/">Оферта о добровольном пожертвовании</a><a href="https://nkolinka.ru/donation-consent/">Согласие на обработку персональных данных</a><a href="https://nkolinka.ru/privacy-policy/">Политика обработки персональных данных</a><a href="https://nkolinka.ru/requisites/">Реквизиты</a><a href="https://nkolinka.ru/reports/">Отчёты</a></div>
<!-- Keep text-edit paths stable when removing the unconfirmed community link. -->
<div class="footer-registration"><p>ОГРН 1267800046975<br>ИНН 7840128432 · КПП 784001001<br><span>© Линка, 2026</span></p><p hidden></p><p>Обезличенные счётчики помогают понять, откуда узнают о кампании. Данные жертвователей в них не передаются.</p></div>
</div>
<?php $founder_credit = !empty($settings['founder_visible']) && linka_newyear_photo_url($settings, 'founder') !== '' ? linka_newyear_founder_credit($settings) : ''; ?>
<aside id="founder-photo-credit" class="wrap founder-credit"<?php echo $founder_credit === '' ? ' hidden' : ''; ?>><?php echo $founder_credit; ?></aside>
</footer>
</body>
</html>
