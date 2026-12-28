<?php
declare(strict_types=1);

$siteName = ctg_site_name();
$footerBlurb = trim((string)ctg_setting('site.footer_blurb', ''));
if ($footerBlurb === '') {
    $footerBlurb = (string)(ctg_default_settings()['site']['footer_blurb']);
}
$footerNote = trim((string)ctg_setting('site.footer_note', ''));
$copyright = trim((string)ctg_setting('site.copyright', ''));
if ($copyright === '') {
    $copyright = '© ' . date('Y') . ' ' . $siteName;
}
$contactEmail = trim((string)ctg_setting('site.contact_email', ''));
if ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
    $contactEmail = '';
}

$footerCollections = array_slice(array_values(ctg_collections()), 0, 5);
$footerPages = ctg_footer_pages();

$sourceLinks = [];
foreach (ctg_sources(true) as $source) {
    $host = (string)(parse_url($source['base_url'], PHP_URL_HOST) ?? '');
    $port = parse_url($source['base_url'], PHP_URL_PORT);
    if ($host === '') {
        $host = $source['label'];
    }
    if ($port) {
        $host .= ':' . $port;
    }
    $sourceLinks[] = '<a href="' . e($source['base_url']) . '/" target="_blank" rel="noopener" title="' . e($source['label']) . '">' . e($host) . '</a>';
}
?>
<footer class="site-footer">
    <div class="container">
        <div class="footer__top">
            <div class="footer__brand">
                <a class="brand" href="index.php" aria-label="<?= e($siteName) ?> home">
                    <?= ctg_logo_html(22) ?>
                    <span class="brand__name"><?= e($siteName) ?></span>
                </a>
                <p class="footer__blurb"><?= e($footerBlurb) ?></p>
                <?php if ($sourceLinks): ?>
                    <p class="footer__source-line">Files stream from <?= implode(', ', $sourceLinks) ?>.</p>
                <?php endif; ?>
                <?php if ($contactEmail !== ''): ?>
                    <p class="footer__source-line"><a href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a></p>
                <?php endif; ?>
            </div>

            <?php if ($footerCollections): ?>
            <div class="footer__col">
                <h2 class="footer__title">Shelves</h2>
                <ul class="footer__links">
                    <?php foreach ($footerCollections as $collection): ?>
                        <li><a href="<?= e(ctg_browse_url($collection['slug'])) ?>"><?= e($collection['title']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>

            <div class="footer__col">
                <h2 class="footer__title">Browse</h2>
                <ul class="footer__links">
                    <?php if (ctg_collections()): ?>
                        <li><a href="index.php#collections">Collections</a></li>
                    <?php endif; ?>
                    <li><a href="search.php">Search</a></li>
                    <li><a href="my-list.php">My list</a></li>
                </ul>
            </div>

            <?php if ($footerPages): ?>
            <div class="footer__col">
                <h2 class="footer__title">Pages</h2>
                <ul class="footer__links">
                    <?php foreach ($footerPages as $footerPage): ?>
                        <li><a href="pages.php?slug=<?= e(rawurlencode($footerPage['slug'])) ?>"><?= e($footerPage['title']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
        </div>

        <div class="footer__bottom">
            <div class="footer__legal">
                <p><?= e($copyright) ?></p>
                <?php if ($footerNote !== ''): ?>
                    <p><?= e($footerNote) ?></p>
                <?php endif; ?>
                <p>Not affiliated with IMDb, TVmaze or the file server operators. Playback depends on your browser and codec support.</p>
                <p>Devoloped by <a href="https://github.com/johirxofficial" target="_blank" rel="noopener">johirxofficial</a> 1.2.0</p>
            </div>
            <p class="footer__admin"><a href="admin/">Admin</a></p>
        </div>
    </div>
</footer>

<script src="<?= e(ctg_asset('assets/js/app.js')) ?>" defer></script>
</body>
</html>
