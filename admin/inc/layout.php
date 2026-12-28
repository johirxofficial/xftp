<?php
declare(strict_types=1);

/*
 * Shared chrome for the admin panel. Included by every admin page after
 * inc/bootstrap.php. Public pages never include this file.
 */

function ctg_admin_nav(): array
{
    return [
        'index' => ['label' => 'Dashboard', 'href' => 'index.php', 'icon' => 'dashboard'],
        'sources' => ['label' => 'Sources', 'href' => 'sources.php', 'icon' => 'globe'],
        'shelves' => ['label' => 'Shelves', 'href' => 'shelves.php', 'icon' => 'layers'],
        'pages' => ['label' => 'Pages', 'href' => 'pages.php', 'icon' => 'file-text'],
        'requests' => ['label' => 'Requests', 'href' => 'requests.php', 'icon' => 'inbox', 'count' => ctg_new_requests_count()],
        'appearance' => ['label' => 'Appearance', 'href' => 'appearance.php', 'icon' => 'sliders'],
        'cache' => ['label' => 'Cache', 'href' => 'cache.php', 'icon' => 'refresh'],
        'account' => ['label' => 'Account', 'href' => 'account.php', 'icon' => 'user'],
    ];
}

function ctg_admin_flashes(): void
{
    $flashes = ctg_flash_pull();
    if (!$flashes) {
        return;
    }
    echo '<div class="admin-flashes" role="status" aria-live="polite">';
    foreach ($flashes as $flash) {
        $type = in_array($flash['type'], ['ok', 'error', 'warn', 'info'], true) ? $flash['type'] : 'info';
        $icon = $type === 'error' ? 'alert' : ($type === 'ok' ? 'check' : 'info');
        echo '<div class="admin-flash admin-flash--' . e($type) . '">'
            . ctg_icon($icon, 17)
            . '<p>' . e($flash['message']) . '</p></div>';
    }
    echo '</div>';
}

/**
 * Admin page header: full document up to the start of the page body.
 */
function ctg_admin_head(string $title, string $active = '', string $lede = '', string $actionsHtml = ''): void
{
    $siteName = ctg_site_name();
    $nav = ctg_admin_nav();
    $activeLabel = $nav[$active]['label'] ?? 'Admin';
    header('X-Robots-Tag: noindex, nofollow', true);
    header('X-Content-Type-Options: nosniff', true);
    header('Referrer-Policy: same-origin', true);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · Admin · <?= e($siteName) ?></title>
    <meta name="theme-color" content="<?= e(ctg_theme_color()) ?>">
    <link rel="icon" href="<?= e('../' . ctg_asset('assets/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=Instrument+Sans:wght@400;500;600&family=Instrument+Serif&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e('../' . ctg_asset('assets/css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e('../' . ctg_asset('assets/css/admin.css')) ?>">
    <?= ctg_theme_style() ?>
</head>
<body class="admin-body">
<div class="admin-shell">
    <aside class="admin-side">
        <a class="admin-brand" href="index.php" aria-label="<?= e($siteName) ?> admin home">
            <?= ctg_logo_html(22) ?>
            <span class="admin-brand__name"><?= e($siteName) ?></span>
            <span class="admin-brand__tag">Admin</span>
        </a>

        <nav class="admin-nav" aria-label="Admin sections">
            <?php foreach ($nav as $key => $item): ?>
                <a class="admin-nav__link<?= $active === $key ? ' is-active' : '' ?>" href="<?= e($item['href']) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
                    <?= ctg_icon($item['icon'], 18) ?>
                    <span><?= e($item['label']) ?></span>
                    <?php if (!empty($item['count'])): ?><span class="admin-nav__count" title="New requests"><?= (int)$item['count'] ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="admin-side__foot">
            <a class="admin-nav__link" href="../index.php" target="_blank" rel="noopener" aria-label="View site (opens in a new tab)">
                <?= ctg_icon('eye', 18) ?><span>View site</span><?= ctg_icon('arrow-up-right', 14, 'admin-nav__ext') ?>
            </a>
            <form method="post" action="logout.php" class="inline-form">
                <?= ctg_csrf_field() ?>
                <button class="admin-nav__link admin-nav__link--btn" type="submit" aria-label="Sign out">
                    <?= ctg_icon('log-out', 18) ?><span>Sign out</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="admin-main">
        <div class="admin-body-wrap">
            <?php ctg_admin_flashes(); ?>

            <header class="admin-head">
                <div class="admin-head__copy">
                    <p class="eyebrow">Admin · <?= e($activeLabel) ?></p>
                    <h1 class="admin-title"><?= e($title) ?></h1>
                    <?php if ($lede !== ''): ?><p class="admin-lede"><?= e($lede) ?></p><?php endif; ?>
                </div>
                <?php if ($actionsHtml !== ''): ?>
                    <div class="admin-head__actions"><?= $actionsHtml ?></div>
                <?php endif; ?>
            </header>
    <?php
}

function ctg_admin_foot(): void
{
    ?>
        </div>
    </div>
</div>
</body>
</html>
    <?php
}

/**
 * Minimal chrome for login and first-run setup.
 */
function ctg_admin_auth_head(string $title, string $heading, string $lede = ''): void
{
    $siteName = ctg_site_name();
    header('X-Robots-Tag: noindex, nofollow', true);
    header('X-Content-Type-Options: nosniff', true);
    header('Referrer-Policy: same-origin', true);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · <?= e($siteName) ?></title>
    <meta name="theme-color" content="<?= e(ctg_theme_color()) ?>">
    <link rel="icon" href="<?= e('../' . ctg_asset('assets/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=Instrument+Sans:wght@400;500;600&family=Instrument+Serif&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e('../' . ctg_asset('assets/css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e('../' . ctg_asset('assets/css/admin.css')) ?>">
    <?= ctg_theme_style() ?>
</head>
<body class="admin-body admin-body--auth">
<main class="admin-auth" id="main">
    <div class="admin-auth__card">
        <a class="admin-brand admin-brand--auth" href="../index.php">
            <?= ctg_logo_html(24) ?>
            <span class="admin-brand__name"><?= e($siteName) ?></span>
            <span class="admin-brand__tag">Admin</span>
        </a>
        <h1 class="admin-auth__title"><?= e($heading) ?></h1>
        <?php if ($lede !== ''): ?><p class="admin-auth__lede"><?= e($lede) ?></p><?php endif; ?>
        <?php ctg_admin_flashes(); ?>
    <?php
}

function ctg_admin_auth_foot(): void
{
    ?>
        <p class="admin-auth__foot"><a href="../index.php"><?= ctg_icon('arrow-right', 14) ?> Back to the site</a></p>
    </div>
</main>
</body>
</html>
    <?php
}

/**
 * Form field error list helper.
 */
function ctg_admin_errors(array $errors): void
{
    if (!$errors) {
        return;
    }
    echo '<div class="admin-errors" role="alert"><strong>Please fix the following:</strong><ul>';
    foreach ($errors as $error) {
        echo '<li>' . e($error) . '</li>';
    }
    echo '</ul></div>';
}
