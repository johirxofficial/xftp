<?php
declare(strict_types=1);

$siteName = ctg_site_name();
$pageTitle = $pageTitle ?? $siteName;
$pageDescription = $pageDescription ?? ctg_site_description();
$nav = $nav ?? '';
$bodyClass = $bodyClass ?? '';
$headerSearchValue = $headerSearchValue ?? '';
$ogImage = $ogImage ?? '';

$navItems = ctg_nav_items();

$announceEnabled = (bool)ctg_setting('appearance.announcement_enabled', false);
$announceText = trim((string)ctg_setting('appearance.announcement_text', ''));
$announceLinkLabel = trim((string)ctg_setting('appearance.announcement_link_label', ''));
$announceLink = ctg_normalize_link((string)ctg_setting('appearance.announcement_link_url', '')) ?? '';
$announceTone = (string)ctg_setting('appearance.announcement_tone', 'accent') === 'quiet' ? 'quiet' : 'accent';
$showAnnounce = $announceEnabled && $announceText !== '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <meta name="theme-color" content="<?= e(ctg_theme_color()) ?>">
    <meta property="og:title" content="<?= e($pageTitle) ?>">
    <meta property="og:description" content="<?= e($pageDescription) ?>">
    <meta property="og:type" content="website">
    <?php if ($ogImage !== ''): ?>
    <meta property="og:image" content="<?= e($ogImage) ?>">
    <?php endif; ?>
    <link rel="icon" href="<?= e(ctg_asset('assets/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://images.metahub.space">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=Instrument+Sans:wght@400;500;600&family=Instrument+Serif&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(ctg_asset('assets/css/app.css')) ?>">
    <?= ctg_theme_style() ?>
    <script>window.CTG_CONFIG = <?= json_encode(['originSource' => 'ctgfun'], JSON_UNESCAPED_SLASHES) ?>;</script>
    <?= $extraHead ?? '' ?>
</head>
<body class="<?= e($bodyClass) ?>">
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header" data-site-header>
    <?php if ($showAnnounce): ?>
    <div class="announce<?= $announceTone === 'quiet' ? ' announce--quiet' : '' ?>" role="region" aria-label="Site announcement">
        <div class="container announce__inner">
            <span class="announce__icon"><?= ctg_icon('megaphone', 15) ?></span>
            <p class="announce__text"><?= e($announceText) ?></p>
            <?php if ($announceLink !== '' && $announceLinkLabel !== ''): ?>
                <a class="announce__link" href="<?= e($announceLink) ?>"><span><?= e($announceLinkLabel) ?></span><?= ctg_icon('arrow-right', 14) ?></a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="container header__inner">
        <a class="brand" href="index.php" aria-label="<?= e($siteName) ?> home">
            <?= ctg_logo_html(22) ?>
            <span class="brand__name"><?= e($siteName) ?></span>
        </a>

        <nav class="main-nav" aria-label="Primary">
            <?php foreach ($navItems as $key => $navItem): ?>
                <a class="main-nav__link<?= $nav === $key ? ' is-active' : '' ?>" href="<?= e($navItem['href']) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>>
                    <?= e($navItem['label']) ?>
                    <?php if (!empty($navItem['count'])): ?><span class="nav-count" data-mylist-count hidden>0</span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <form class="site-search" action="search.php" method="get" role="search" autocomplete="off" data-site-search>
            <label class="sr-only" for="siteSearch">Search films and series</label>
            <span class="site-search__icon"><?= ctg_icon('search', 18) ?></span>
            <input class="site-search__input" id="siteSearch" name="q" type="search" placeholder="Search titles" value="<?= e($headerSearchValue) ?>" aria-autocomplete="list" aria-controls="searchSuggest" aria-expanded="false" data-search-input>
            <kbd class="site-search__kbd" aria-hidden="true">/</kbd>
            <div class="search-suggest" id="searchSuggest" role="listbox" aria-label="Search suggestions" data-search-suggest hidden></div>
        </form>

        <button class="menu-btn" type="button" aria-expanded="false" aria-controls="mobileNav" aria-label="Open menu" data-menu-btn>
            <?= ctg_icon('menu', 20, 'menu-btn__open') ?>
            <?= ctg_icon('x', 20, 'menu-btn__close') ?>
        </button>
    </div>

    <div class="mobile-nav" id="mobileNav" hidden>
        <nav class="container mobile-nav__inner" aria-label="Mobile">
            <?php foreach ($navItems as $key => $navItem): ?>
                <a class="mobile-nav__link<?= $nav === $key ? ' is-active' : '' ?>" href="<?= e($navItem['href']) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>>
                    <span><?= e($navItem['label']) ?></span>
                    <?php if (!empty($navItem['count'])): ?><span class="nav-count" data-mylist-count hidden>0</span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
</header>
