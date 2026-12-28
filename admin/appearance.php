<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

ctg_admin_require();

$palettes = ctg_palettes();
$current = ctg_settings();
$shelvesAll = ctg_shelves(false, true);
$sourcesAll = ctg_sources(false, true);
$enabledCollections = ctg_collections();

$values = [
    'name' => (string)$current['site']['name'],
    'tagline' => (string)$current['site']['tagline'],
    'description' => (string)$current['site']['description'],
    'footer_blurb' => (string)$current['site']['footer_blurb'],
    'footer_note' => (string)$current['site']['footer_note'],
    'contact_email' => (string)$current['site']['contact_email'],
    'copyright' => (string)$current['site']['copyright'],
    'logo' => (string)$current['site']['logo'] === 'image' ? 'image' : 'cue',
    'logo_image' => (string)$current['site']['logo_image'],
    'palette' => isset($palettes[(string)$current['appearance']['palette']]) ? (string)$current['appearance']['palette'] : 'warm',
    'accent' => (string)$current['appearance']['accent'],
    'display_font' => (string)$current['appearance']['display_font'] === 'sans' ? 'sans' : 'serif',
    'announcement_enabled' => !empty($current['appearance']['announcement_enabled']),
    'announcement_text' => (string)$current['appearance']['announcement_text'],
    'announcement_link_label' => (string)$current['appearance']['announcement_link_label'],
    'announcement_link_url' => (string)$current['appearance']['announcement_link_url'],
    'announcement_tone' => (string)$current['appearance']['announcement_tone'] === 'quiet' ? 'quiet' : 'accent',
    'featured_shelf' => (string)$current['home']['featured_shelf'],
    'hero_path' => (string)$current['home']['hero_path'],
    'hero_source' => (string)$current['home']['hero_source'],
    'show_hero' => !empty($current['home']['show_hero']),
    'show_continue' => !empty($current['home']['show_continue']),
    'show_recent' => !empty($current['home']['show_recent']),
    'show_series' => !empty($current['home']['show_series']),
    'show_shelves' => !empty($current['home']['show_shelves']),
    'show_top' => !empty($current['home']['show_top']),
];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ctg_csrf_require();

    $values = [
        'name' => trim((string)($_POST['name'] ?? '')),
        'tagline' => trim((string)($_POST['tagline'] ?? '')),
        'description' => trim((string)($_POST['description'] ?? '')),
        'footer_blurb' => trim((string)($_POST['footer_blurb'] ?? '')),
        'footer_note' => trim((string)($_POST['footer_note'] ?? '')),
        'contact_email' => trim((string)($_POST['contact_email'] ?? '')),
        'copyright' => trim((string)($_POST['copyright'] ?? '')),
        'logo' => (string)($_POST['logo'] ?? 'cue') === 'image' ? 'image' : 'cue',
        'logo_image' => trim((string)($_POST['logo_image'] ?? '')),
        'palette' => (string)($_POST['palette'] ?? 'warm'),
        'accent' => trim((string)($_POST['accent'] ?? '')),
        'display_font' => (string)($_POST['display_font'] ?? 'serif') === 'sans' ? 'sans' : 'serif',
        'announcement_enabled' => !empty($_POST['announcement_enabled']),
        'announcement_text' => trim((string)($_POST['announcement_text'] ?? '')),
        'announcement_link_label' => trim((string)($_POST['announcement_link_label'] ?? '')),
        'announcement_link_url' => trim((string)($_POST['announcement_link_url'] ?? '')),
        'announcement_tone' => (string)($_POST['announcement_tone'] ?? 'accent') === 'quiet' ? 'quiet' : 'accent',
        'featured_shelf' => trim((string)($_POST['featured_shelf'] ?? '')),
        'hero_path' => trim((string)($_POST['hero_path'] ?? '')),
        'hero_source' => trim((string)($_POST['hero_source'] ?? '')),
        'show_hero' => !empty($_POST['show_hero']),
        'show_continue' => !empty($_POST['show_continue']),
        'show_recent' => !empty($_POST['show_recent']),
        'show_series' => !empty($_POST['show_series']),
        'show_shelves' => !empty($_POST['show_shelves']),
        'show_top' => !empty($_POST['show_top']),
    ];

    // Site identity.
    if ($values['name'] === '') {
        $errors[] = 'The site name cannot be empty.';
    } elseif (mb_strlen($values['name'], 'UTF-8') > 60) {
        $errors[] = 'Keep the site name under 60 characters.';
    }
    foreach (['tagline' => 120, 'description' => 320, 'footer_blurb' => 260, 'footer_note' => 260, 'copyright' => 160] as $key => $limit) {
        if (mb_strlen($values[$key], 'UTF-8') > $limit) {
            $errors[] = 'Keep “' . str_replace('_', ' ', $key) . '” under ' . $limit . ' characters.';
        }
    }
    if ($values['contact_email'] !== '' && !filter_var($values['contact_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'The contact email does not look like a valid address.';
    }
    $logoImage = ctg_normalize_link($values['logo_image']);
    if ($logoImage === null || ($logoImage !== '' && !preg_match('~^https?://~i', $logoImage))) {
        $errors[] = 'The logo image must be a full http(s) image URL, or blank to use the reel-change mark.';
    }

    // Appearance.
    if (!isset($palettes[$values['palette']])) {
        $errors[] = 'Choose one of the available palettes.';
        $values['palette'] = 'warm';
    }
    $accentHex = '';
    if ($values['accent'] !== '') {
        $parsedHex = ctg_hex_color($values['accent']);
        if ($parsedHex === null) {
            $errors[] = 'The accent colour must be a hex value such as #e3a64a, or blank to use the palette accent.';
        } else {
            $accentHex = $parsedHex;
        }
    }
    if (mb_strlen($values['announcement_text'], 'UTF-8') > 200) {
        $errors[] = 'Keep the announcement text under 200 characters.';
    }
    if (mb_strlen($values['announcement_link_label'], 'UTF-8') > 40) {
        $errors[] = 'Keep the announcement link label under 40 characters.';
    }
    $announceLink = ctg_normalize_link($values['announcement_link_url']);
    if ($announceLink === null) {
        $errors[] = 'The announcement link must be an http(s) address or a relative path such as pages.php?slug=about.';
    } elseif (($announceLink === '') !== ($values['announcement_link_label'] === '')) {
        $errors[] = 'Add both an announcement link label and a link URL, or leave both blank.';
    }
    if ($values['announcement_enabled'] && $values['announcement_text'] === '') {
        $errors[] = 'Write the announcement text, or switch the announcement bar off.';
    }

    // Home page.
    $shelfIds = array_column($shelvesAll, 'id');
    if ($values['featured_shelf'] !== '' && !in_array($values['featured_shelf'], $shelfIds, true)) {
        $errors[] = 'The featured shelf no longer exists. Pick another one.';
    }
    $sourceIds = array_column($sourcesAll, 'id');
    if ($values['hero_source'] !== '' && !in_array($values['hero_source'], $sourceIds, true)) {
        $errors[] = 'The hero override source no longer exists. Pick another one or leave it automatic.';
    }
    $heroPath = $values['hero_path'] === '' ? '' : ctg_safe_path($values['hero_path']);
    if ($heroPath === null) {
        $errors[] = 'The hero folder path may only contain plain folder names separated by single slashes.';
    } else {
        $values['hero_path'] = $heroPath;
    }
    if ($values['hero_path'] !== '' && $values['hero_source'] === '') {
        // Without an explicit source the path is looked up on enabled sources; fine.
    }

    if (!$errors) {
        $settings = ctg_settings();
        $settings['site'] = array_merge($settings['site'], [
            'name' => $values['name'],
            'tagline' => $values['tagline'],
            'description' => $values['description'],
            'footer_blurb' => $values['footer_blurb'],
            'footer_note' => $values['footer_note'],
            'contact_email' => $values['contact_email'],
            'copyright' => $values['copyright'],
            'logo' => $values['logo'],
            'logo_image' => (string)$logoImage,
        ]);
        $settings['appearance'] = array_merge($settings['appearance'], [
            'palette' => $values['palette'],
            'accent' => $accentHex,
            'display_font' => $values['display_font'],
            'announcement_enabled' => $values['announcement_enabled'],
            'announcement_text' => $values['announcement_text'],
            'announcement_link_label' => $values['announcement_link_label'],
            'announcement_link_url' => (string)$announceLink,
            'announcement_tone' => $values['announcement_tone'],
        ]);
        $settings['home'] = array_merge($settings['home'], [
            'featured_shelf' => $values['featured_shelf'],
            'hero_path' => $values['hero_path'],
            'hero_source' => $values['hero_source'],
            'show_hero' => $values['show_hero'],
            'show_continue' => $values['show_continue'],
            'show_recent' => $values['show_recent'],
            'show_series' => $values['show_series'],
            'show_shelves' => $values['show_shelves'],
            'show_top' => $values['show_top'],
        ]);
        if (ctg_settings_save($settings)) {
            ctg_flash('ok', 'Appearance and site settings saved. The public site picks them up immediately.');
            header('Location: appearance.php', true, 303);
            exit;
        }
        $errors[] = 'The settings could not be saved. Check that the data folder is writable.';
    }
    http_response_code(422);
}

$palettes = ctg_palettes();
$activePaletteVars = $palettes[$values['palette']]['vars'] ?? $palettes['warm']['vars'];
$previewAccent = $values['accent'] !== '' ? (ctg_hex_color($values['accent']) ?? '') : '';
if ($previewAccent === '') {
    $previewAccent = (string)($palettes[$values['palette']]['accent'] ?? '#e3a64a');
}

$actions = '<a class="btn btn--secondary btn--sm" href="../index.php" target="_blank" rel="noopener">' . ctg_icon('eye', 15) . '<span>Preview site</span></a>';

ctg_admin_head('Appearance', 'appearance', 'Name, colours, announcement bar and which sections the home page shows. Changes apply to every public page at once.', $actions);
?>
<?php ctg_admin_errors($errors); ?>

<form class="admin-form" method="post" action="appearance.php" novalidate>
    <?= ctg_csrf_field() ?>

    <section class="panel" aria-labelledby="identity-title">
        <div class="panel__head">
            <div>
                <h2 class="panel__title" id="identity-title">Site identity</h2>
                <p class="panel__hint">The name, wording, footer copy and logo used across the public site.</p>
            </div>
        </div>
        <div class="admin-form">
            <div class="form-grid">
                <div class="form-row">
                    <label class="form-label" for="siteName">Site name</label>
                    <input class="form-input" id="siteName" name="name" type="text" value="<?= e($values['name']) ?>" maxlength="60" required>
                    <p class="form-hint">Shown in the header, footer, page titles and browser tab.</p>
                </div>
                <div class="form-row">
                    <label class="form-label" for="siteTagline">Tagline <span class="form-optional">optional</span></label>
                    <input class="form-input" id="siteTagline" name="tagline" type="text" value="<?= e($values['tagline']) ?>" maxlength="120">
                    <p class="form-hint">Follows the site name in the home page title.</p>
                </div>
                <div class="form-row form-row--full">
                    <label class="form-label" for="siteDescription">Meta description</label>
                    <textarea class="form-input form-textarea" id="siteDescription" name="description" rows="2" maxlength="320"><?= e($values['description']) ?></textarea>
                    <p class="form-hint">Used for search engines and link previews when a page has no description of its own.</p>
                </div>
                <div class="form-row">
                    <label class="form-label" for="footerBlurb">Footer blurb</label>
                    <textarea class="form-input form-textarea" id="footerBlurb" name="footer_blurb" rows="2" maxlength="260"><?= e($values['footer_blurb']) ?></textarea>
                </div>
                <div class="form-row">
                    <label class="form-label" for="footerNote">Footer note <span class="form-optional">optional</span></label>
                    <textarea class="form-input form-textarea" id="footerNote" name="footer_note" rows="2" maxlength="260" placeholder="A short disclaimer, credit or notice line."><?= e($values['footer_note']) ?></textarea>
                </div>
                <div class="form-row">
                    <label class="form-label" for="contactEmail">Contact email <span class="form-optional">optional</span></label>
                    <input class="form-input" id="contactEmail" name="contact_email" type="email" value="<?= e($values['contact_email']) ?>" maxlength="160" placeholder="hello@example.com">
                    <p class="form-hint">Shown in the footer as a mailto link when set.</p>
                </div>
                <div class="form-row">
                    <label class="form-label" for="copyright">Copyright line <span class="form-optional">optional</span></label>
                    <input class="form-input" id="copyright" name="copyright" type="text" value="<?= e($values['copyright']) ?>" maxlength="160" placeholder="© <?= date('Y') ?> <?= e($values['name'] !== '' ? $values['name'] : ctg_site_name()) ?>">
                    <p class="form-hint">Leave blank to use the year and site name.</p>
                </div>
                <div class="form-row">
                    <label class="form-label" for="logoChoice">Logo mark</label>
                    <select class="form-input" id="logoChoice" name="logo">
                        <option value="cue"<?= $values['logo'] === 'cue' ? ' selected' : '' ?>>Reel-change cue mark (built in)</option>
                        <option value="image"<?= $values['logo'] === 'image' ? ' selected' : '' ?>>Custom image</option>
                    </select>
                    <p class="form-hint">The cue mark adapts to the accent colour automatically.</p>
                </div>
                <div class="form-row">
                    <label class="form-label" for="logoImage">Logo image URL <span class="form-optional">if custom</span></label>
                    <input class="form-input form-input--mono" id="logoImage" name="logo_image" type="url" value="<?= e($values['logo_image']) ?>" maxlength="500" placeholder="https://example.com/logo.png">
                    <p class="form-hint">Square PNG, SVG or WebP, shown at 22–24 px.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="panel" aria-labelledby="palette-title">
        <div class="panel__head">
            <div>
                <h2 class="panel__title" id="palette-title">Palette &amp; type</h2>
                <p class="panel__hint">Pick a surface ramp, then optionally override its accent. The preview below updates from your saved choice.</p>
            </div>
            <span class="color-row" aria-hidden="true">
                <span class="color-swatch" style="background: <?= e($previewAccent) ?>"></span>
                <span class="admin-table__sub" style="margin: 0"><?= e($previewAccent) ?></span>
            </span>
        </div>

        <div class="palette-grid" role="radiogroup" aria-label="Colour palette">
            <?php foreach ($palettes as $key => $palette): ?>
                <?php $vars = $palette['vars']; ?>
                <label class="palette-card">
                    <input type="radio" name="palette" value="<?= e($key) ?>"<?= $values['palette'] === $key ? ' checked' : '' ?>>
                    <span class="palette-card__swatches" aria-hidden="true">
                        <span style="background: <?= e($vars['--bg']) ?>"></span>
                        <span style="background: <?= e($vars['--surface']) ?>"></span>
                        <span style="background: <?= e($vars['--raised-2']) ?>"></span>
                        <span style="background: <?= e($palette['accent']) ?>"></span>
                    </span>
                    <span class="palette-card__name"><?= e($palette['label']) ?><span class="palette-card__tick"><?= ctg_icon('check', 15) ?></span></span>
                    <span class="palette-card__note"><?= e($palette['note']) ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="form-grid" style="margin-top: 20px">
            <div class="form-row">
                <label class="form-label" for="accentHex">Custom accent <span class="form-optional">optional</span></label>
                <div class="color-row">
                    <span class="color-swatch" style="background: <?= e($previewAccent) ?>" aria-hidden="true"></span>
                    <input class="form-input form-input--mono" id="accentHex" name="accent" type="text" value="<?= e($values['accent']) ?>" maxlength="7" placeholder="Palette default (<?= e($palettes[$values['palette']]['accent'] ?? '#e3a64a') ?>)">
                </div>
                <p class="form-hint">A hex colour like <code>#e3a64a</code> replaces the palette accent. Leave blank to use the palette’s own.</p>
            </div>
            <div class="form-row">
                <label class="form-label" for="displayFont">Display typeface</label>
                <select class="form-input" id="displayFont" name="display_font">
                    <option value="serif"<?= $values['display_font'] === 'serif' ? ' selected' : '' ?>>Instrument Serif — editorial headings</option>
                    <option value="sans"<?= $values['display_font'] === 'sans' ? ' selected' : '' ?>>Instrument Sans — quieter, more neutral headings</option>
                </select>
                <p class="form-hint">Applies to hero titles, page titles, posters and panel headings.</p>
            </div>
        </div>
    </section>

    <section class="panel" aria-labelledby="announce-title">
        <div class="panel__head">
            <div>
                <h2 class="panel__title" id="announce-title">Announcement bar</h2>
                <p class="panel__hint">A slim strip above the header on every public page. Useful for maintenance notices, new shelves or a pointer to the request page.</p>
            </div>
        </div>
        <div class="admin-form">
            <label class="form-check">
                <input type="checkbox" name="announcement_enabled" value="1"<?= $values['announcement_enabled'] ? ' checked' : '' ?>>
                <span class="form-check__text"><strong>Show the announcement bar</strong><span>Visitors see it on every public page until it is switched off.</span></span>
            </label>
            <div class="form-grid">
                <div class="form-row form-row--full">
                    <label class="form-label" for="announceText">Text</label>
                    <input class="form-input" id="announceText" name="announcement_text" type="text" value="<?= e($values['announcement_text']) ?>" maxlength="200" placeholder="e.g. New 4K shelf is live — see Collections.">
                </div>
                <div class="form-row">
                    <label class="form-label" for="announceLabel">Link label <span class="form-optional">optional</span></label>
                    <input class="form-input" id="announceLabel" name="announcement_link_label" type="text" value="<?= e($values['announcement_link_label']) ?>" maxlength="40" placeholder="e.g. Request a title">
                </div>
                <div class="form-row">
                    <label class="form-label" for="announceUrl">Link URL <span class="form-optional">optional</span></label>
                    <input class="form-input form-input--mono" id="announceUrl" name="announcement_link_url" type="text" value="<?= e($values['announcement_link_url']) ?>" maxlength="500" placeholder="pages.php?slug=request">
                    <p class="form-hint">An http(s) address or a relative path such as <code>pages.php?slug=request</code>.</p>
                </div>
                <div class="form-row">
                    <label class="form-label" for="announceTone">Tone</label>
                    <select class="form-input" id="announceTone" name="announcement_tone">
                        <option value="accent"<?= $values['announcement_tone'] === 'accent' ? ' selected' : '' ?>>Accent — tinted strip that draws the eye</option>
                        <option value="quiet"<?= $values['announcement_tone'] === 'quiet' ? ' selected' : '' ?>>Quiet — same surface as the page, softer text</option>
                    </select>
                </div>
            </div>
        </div>
    </section>

    <section class="panel" aria-labelledby="home-title">
        <div class="panel__head">
            <div>
                <h2 class="panel__title" id="home-title">Home page</h2>
                <p class="panel__hint">Choose what leads the home page and which sections appear. The header always stays.</p>
            </div>
        </div>
        <div class="admin-form">
            <div class="form-grid">
                <div class="form-row">
                    <label class="form-label" for="featuredShelf">Featured shelf</label>
                    <select class="form-input" id="featuredShelf" name="featured_shelf">
                        <option value=""<?= $values['featured_shelf'] === '' ? ' selected' : '' ?>>Automatic — the English shelf, then the first film shelf</option>
                        <?php foreach ($shelvesAll as $shelf): ?>
                            <option value="<?= e($shelf['id']) ?>"<?= $values['featured_shelf'] === $shelf['id'] ? ' selected' : '' ?>><?= e($shelf['title']) ?> (<?= e($shelf['id']) ?>)<?= empty($shelf['enabled']) ? ' — hidden' : '' ?><?= !isset($enabledCollections[$shelf['id']]) ? ' — not live' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="form-hint">Drives the hero, “Recently added” and the first card in Browse the shelves.</p>
                </div>
                <div class="form-row">
                    <label class="form-label" for="heroSource">Hero override source <span class="form-optional">optional</span></label>
                    <select class="form-input" id="heroSource" name="hero_source">
                        <option value=""<?= $values['hero_source'] === '' ? ' selected' : '' ?>>Automatic</option>
                        <?php foreach ($sourcesAll as $source): ?>
                            <option value="<?= e($source['id']) ?>"<?= $values['hero_source'] === $source['id'] ? ' selected' : '' ?>><?= e($source['label']) ?> (<?= e($source['id']) ?>)<?= empty($source['enabled']) ? ' — disabled' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row form-row--full">
                    <label class="form-label" for="heroPath">Hero folder path <span class="form-optional">optional</span></label>
                    <input class="form-input form-input--mono" id="heroPath" name="hero_path" type="text" value="<?= e($values['hero_path']) ?>" maxlength="300" placeholder="e.g. English/Film Name (2026) 1080p WEB-DL">
                    <p class="form-hint">Pin one title folder to the hero. Use the full path inside the source. Leave blank to feature the best recent match from the featured shelf. If the source is left automatic, the shelf that owns the path is used.</p>
                </div>
            </div>

            <div class="form-section-title">Sections on the home page</div>
            <div class="check-grid">
                <label class="form-check">
                    <input type="checkbox" name="show_hero" value="1"<?= $values['show_hero'] ? ' checked' : '' ?>>
                    <span class="form-check__text"><strong>Hero</strong><span>The large “Now showing” feature</span></span>
                </label>
                <label class="form-check">
                    <input type="checkbox" name="show_continue" value="1"<?= $values['show_continue'] ? ' checked' : '' ?>>
                    <span class="form-check__text"><strong>Continue watching</strong><span>Only appears when the browser has history</span></span>
                </label>
                <label class="form-check">
                    <input type="checkbox" name="show_recent" value="1"<?= $values['show_recent'] ? ' checked' : '' ?>>
                    <span class="form-check__text"><strong>Recently added</strong><span>Latest titles from the featured shelf</span></span>
                </label>
                <label class="form-check">
                    <input type="checkbox" name="show_series" value="1"<?= $values['show_series'] ? ' checked' : '' ?>>
                    <span class="form-check__text"><strong>New series</strong><span>Requires a visible series shelf</span></span>
                </label>
                <label class="form-check">
                    <input type="checkbox" name="show_shelves" value="1"<?= $values['show_shelves'] ? ' checked' : '' ?>>
                    <span class="form-check__text"><strong>Browse the shelves</strong><span>The index of every visible shelf</span></span>
                </label>
                <label class="form-check">
                    <input type="checkbox" name="show_top" value="1"<?= $values['show_top'] ? ' checked' : '' ?>>
                    <span class="form-check__text"><strong>Top shelf</strong><span>The IMDb Top shelf, when it is visible</span></span>
                </label>
            </div>
        </div>
    </section>

    <div class="form-actions">
        <button class="btn btn--primary btn--lg" type="submit"><?= ctg_icon('check', 18) ?><span>Save changes</span></button>
        <a class="btn btn--ghost btn--md" href="../index.php" target="_blank" rel="noopener"><?= ctg_icon('eye', 16) ?><span>Open the site</span></a>
    </div>
</form>
<?php
ctg_admin_foot();
