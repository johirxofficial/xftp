<?php
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';

function ctg_title_not_found(string $title, string $text, string $actionHref = 'index.php', string $actionLabel = 'Back to home', int $status = 404): void
{
    http_response_code($status);
    $pageTitle = $title . ' · ' . ctg_site_name();
    $nav = '';
    require __DIR__ . '/inc/header.php';
    echo '<main id="main" class="container page-pad">' . ctg_notice($title, $text, $actionHref, $actionLabel) . '</main>';
    require __DIR__ . '/inc/footer.php';
    exit;
}

$siteName = ctg_site_name();
$rawPath = (string)($_GET['path'] ?? '');
$path = ctg_safe_path($rawPath);
if ($path === null || $path === '') {
    ctg_title_not_found('Title not found', 'No title folder was given.');
}

$srcParam = trim((string)($_GET['src'] ?? ''));
$source = ctg_resolve_source($srcParam, $path);
if ($source === null) {
    if ($srcParam !== '') {
        ctg_title_not_found('That source is not available', 'The file source this link points to is switched off or no longer exists.', 'index.php', 'Back to home', 404);
    }
    ctg_title_not_found('No file source is available', 'No file source is switched on right now. Try again later.', 'index.php', 'Back to home', 503);
}
$sourceId = (string)$source['id'];
$sourceLabel = (string)$source['label'];
$base = (string)$source['base_url'];

// Category roots belong on the browse page, not here.
foreach (ctg_collections() as $slug => $rootCollection) {
    if ($rootCollection['source'] === $sourceId && $rootCollection['path'] === $path) {
        header('Location: ' . ctg_browse_url($slug), true, 302);
        exit;
    }
}
if (in_array($path, ['Indian', 'Others', 'Others/Others'], true)) {
    ctg_title_not_found('That is a category, not a title', 'Choose a shelf from the home page to browse this part of the archive.', 'index.php#collections', 'Browse shelves', 404);
}

$collection = ctg_collection_for_path($path, $sourceId);
$kindHint = $collection['kind'] ?? '';
$folderName = basename($path);
$parsed = ctg_parse_release($folderName, $path, $kindHint);
$meta = ctg_resolve_meta($parsed['title'], $parsed['year'], $parsed['kind']);
$item = ctg_apply_meta([
    'name' => $folderName,
    'path' => $path,
    'collection' => $collection['slug'] ?? '',
    'collection_label' => $collection['label'] ?? $sourceLabel,
    'source' => $sourceId,
    'source_label' => $sourceLabel,
    'parsed' => $parsed,
    'meta' => $meta,
]);

$mediaResult = ctg_collect_media($path, 24, 250, $base);
if (empty($mediaResult['ok']) && empty($mediaResult['media'])) {
    ctg_title_not_found('Title folder not found', 'The file server did not return anything for this folder. It may have been moved or removed.', 'index.php', 'Back to home', 404);
}

$media = $mediaResult['media'];
$firstPlayable = $media[0] ?? null;
$playUrl = $firstPlayable ? ctg_watch_url($firstPlayable['path'], $path, $sourceId) : '';
$isSeries = $item['kind'] === 'series' || !empty($media[0]['season']);
$totalSize = 0;
foreach ($media as $file) {
    $totalSize += (int)($file['size'] ?? 0);
}

// Group episodes by season when the files carry SxxExx codes.
$seasons = [];
$episodeCount = 0;
foreach ($media as $file) {
    if ($file['season'] !== null && $file['episode'] !== null) {
        $seasons[$file['season']][] = $file;
        $episodeCount++;
    }
}
ksort($seasons);
$useEpisodeList = $isSeries && $episodeCount > 0;

$genres = $meta['genres'] ?? [];
$runtime = ctg_format_runtime($meta['runtime'] ?? '');
$qualityLabel = trim(implode(' ', array_filter([$parsed['quality'], $parsed['source']])));
$languageLabel = implode(', ', $parsed['languages'] ?? []);
$backdrop = $item['background'] ?? '';
$poster = $item['poster'] ?? '';
$playLabel = 'Play film';
if ($isSeries) {
    $playLabel = $useEpisodeList && $firstPlayable['season'] !== null ? 'Play ' . ctg_episode_label((int)$firstPlayable['season'], (int)$firstPlayable['episode']) : 'Play first episode';
}

// Parent listing gives us the folder's added date and sibling titles.
$parentPath = dirname($path);
$parentListing = null;
$folderMtime = null;
if ($parentPath !== '.' && $parentPath !== '' && !in_array($parentPath, ['Indian', 'Others'], true)) {
    $parentListing = ctg_fetch_listing($parentPath, null, $base);
    if (!empty($parentListing['ok'])) {
        foreach ($parentListing['items'] as $parentItem) {
            if (($parentItem['path'] ?? '') === $path) {
                $folderMtime = $parentItem['mtime'] ?? null;
                break;
            }
        }
    }
}

// More from the same shelf.
$moreItems = [];
if ($collection !== null && $parentListing && !empty($parentListing['ok'])) {
    $candidates = [];
    foreach ($parentListing['items'] as $dirItem) {
        if (!empty($dirItem['is_dir']) && $dirItem['path'] !== $path) {
            $candidates[] = ctg_item_from_dir($dirItem, $collection);
        }
    }
    usort($candidates, static fn(array $a, array $b): int => ($b['mtime'] ?? 0) <=> ($a['mtime'] ?? 0));
    $candidates = ctg_hydrate_items(array_slice($candidates, 0, 7));
    foreach ($candidates as $candidate) {
        if (($candidate['key'] ?? '') === ($item['key'] ?? '') || empty($candidate['matched'])) {
            continue;
        }
        $moreItems[] = $candidate;
        if (count($moreItems) >= 4) {
            break;
        }
    }
}

$descriptionText = $meta['description'] ?? '';
$pageTitle = $item['display_title'] . ($item['display_year'] ? ' (' . $item['display_year'] . ')' : '') . ' · ' . $siteName;
$pageDescription = $descriptionText !== '' ? mb_substr($descriptionText, 0, 155) : 'Details, rating and playable files for ' . $item['display_title'] . '.';
$ogImage = $backdrop ?: $poster;
$nav = ctg_nav_key_for_collection($collection);
$bodyClass = 'page-detail';

$crumbCollection = null;
if ($collection) {
    $crumbCollection = ['label' => $collection['title'], 'href' => ctg_browse_url($collection['slug'])];
}
$crumbs = [['label' => 'Home', 'href' => 'index.php']];
if ($crumbCollection) {
    $crumbs[] = $crumbCollection;
}
$crumbs[] = ['label' => $item['display_title'], 'href' => ''];

require __DIR__ . '/inc/header.php';
?>
<main id="main">
    <section class="detail-hero">
        <div class="detail-hero__bg" aria-hidden="true">
            <?php if ($backdrop): ?>
                <img src="<?= e($backdrop) ?>" data-fallback="<?= e($poster) ?>" alt="" fetchpriority="high" decoding="async" data-bg-img>
            <?php elseif ($poster): ?>
                <img src="<?= e($poster) ?>" alt="" fetchpriority="high" decoding="async" data-bg-img>
            <?php endif; ?>
        </div>
        <div class="detail-hero__fade" aria-hidden="true"></div>

        <div class="container detail-hero__content">
            <?= ctg_breadcrumb($crumbs) ?>

            <div class="detail-grid">
                <div class="detail-poster-wrap">
                    <div class="detail-poster">
                        <?= ctg_poster_fallback($item['display_title'], $item['display_year']) ?>
                        <?php if ($poster): ?>
                            <img src="<?= e($poster) ?>" alt="Poster for <?= e($item['display_title']) ?>" fetchpriority="high" decoding="async" data-poster-img>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="detail-info">
                    <p class="eyebrow"><?= ctg_kind_label($item['kind']) ?><?= $collection && $collection['kind'] !== 'series' ? ' · ' . e($collection['title']) : '' ?></p>
                    <h1 class="detail-title"><?= e($item['display_title']) ?></h1>

                    <div class="detail-meta">
                        <?php if ($item['rating']): ?>
                            <span class="detail-rating"><strong><?= e($item['rating']) ?></strong><span>IMDb</span></span>
                        <?php endif; ?>
                        <?php if ($item['display_year']): ?><span><?= e($item['display_year']) ?></span><?php endif; ?>
                        <?php if ($runtime !== ''): ?><span><?= e($runtime) ?><?= $isSeries ? ' per episode' : '' ?></span><?php endif; ?>
                        <?php if ($qualityLabel !== ''): ?><span><?= e($qualityLabel) ?></span><?php endif; ?>
                        <?php if ($languageLabel !== ''): ?><span><?= e($languageLabel) ?></span><?php endif; ?>
                    </div>

                    <?php if ($genres): ?>
                        <p class="detail-genres"><?= e(implode(' · ', $genres)) ?></p>
                    <?php endif; ?>

                    <?php if ($descriptionText !== ''): ?>
                        <p class="detail-desc"><?= e($descriptionText) ?></p>
                    <?php elseif (!empty($meta['awards'])): ?>
                        <p class="detail-desc"><?= e($meta['awards']) ?></p>
                    <?php endif; ?>

                    <div class="detail-actions">
                        <?php if ($playUrl !== ''): ?>
                            <a class="btn btn--primary btn--lg" href="<?= e($playUrl) ?>"><?= ctg_icon('play', 18) ?><span><?= e($playLabel) ?></span></a>
                        <?php endif; ?>
                        <button type="button" class="btn btn--secondary btn--lg btn-bookmark" data-bookmark="<?= e(ctg_bookmark_payload($item)) ?>" aria-pressed="false">
                            <?= ctg_icon('bookmark', 18, 'bookmark-btn__off') ?>
                            <?= ctg_icon('bookmark-check', 18, 'bookmark-btn__on') ?>
                            <span class="btn-bookmark__label">My list</span>
                        </button>
                        <button type="button" class="btn btn--ghost btn--lg" data-copy-url>
                            <?= ctg_icon('copy', 18) ?><span data-copy-label>Copy link</span>
                        </button>
                    </div>

                    <?php if (!$playUrl): ?>
                        <p class="detail-hint">No playable video file is inside this folder. It may only contain an archive or extras.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <div class="container detail-body">
        <div class="detail-columns">
            <div class="detail-main">
                <?php if ($useEpisodeList): ?>
                    <section class="section section--tight" aria-labelledby="episodes-title">
                        <?= ctg_section_head('Episodes in this folder', '', '', 'episodes-title') ?>
                        <?php foreach ($seasons as $seasonNumber => $files): ?>
                            <div class="season">
                                <div class="season__head">
                                    <h3 class="season__title">Season <?= (int)$seasonNumber ?></h3>
                                    <span class="season__count"><?= count($files) ?> <?= count($files) === 1 ? 'episode' : 'episodes' ?></span>
                                </div>
                                <ol class="episode-list">
                                    <?php foreach ($files as $file): ?>
                                        <?php
                                        $epMeta = ctg_meta_episode($meta, $file['season'], $file['episode']);
                                        $epName = $epMeta['name'] ?? ('Episode ' . (int)$file['episode']);
                                        $epOverview = $epMeta['overview'] ?? '';
                                        $epRating = $epMeta['rating'] ?? null;
                                        $epBits = array_filter([
                                            $epRating ? $epRating . ' IMDb' : '',
                                            ctg_format_bytes($file['size'] ?? null),
                                        ]);
                                        ?>
                                        <li>
                                            <a class="episode-row" href="<?= e(ctg_watch_url($file['path'], $path, $sourceId)) ?>">
                                                <span class="episode-row__code"><?= e(ctg_episode_label((int)$file['season'], (int)$file['episode'])) ?></span>
                                                <span class="episode-row__body">
                                                    <span class="episode-row__name"><?= e($epName) ?></span>
                                                    <?php if ($epOverview !== ''): ?><span class="episode-row__overview"><?= e($epOverview) ?></span><?php endif; ?>
                                                </span>
                                                <span class="episode-row__meta"><?= e(implode(' · ', $epBits)) ?></span>
                                                <span class="episode-row__play"><?= ctg_icon('play', 16) ?><span>Play</span></span>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>
                            </div>
                        <?php endforeach; ?>
                    </section>
                <?php elseif ($media): ?>
                    <section class="section section--tight" aria-labelledby="files-title">
                        <?= ctg_section_head($media === [] ? 'Files' : (count($media) === 1 ? 'File in this folder' : 'Files in this folder'), '', '', 'files-title') ?>
                        <ul class="file-list">
                            <?php foreach ($media as $file): ?>
                                <?php
                                $fileParsed = ctg_parse_release($file['name'], $file['path'], $item['kind']);
                                $fileBits = array_filter([
                                    $fileParsed['quality'],
                                    $fileParsed['source'],
                                    strtoupper($file['ext']),
                                    ctg_format_bytes($file['size'] ?? null),
                                ]);
                                ?>
                                <li class="file-row">
                                    <div class="file-row__icon"><?= ctg_icon($isSeries ? 'tv' : 'film', 20) ?></div>
                                    <div class="file-row__body">
                                        <p class="file-row__name"><?= e($file['name']) ?></p>
                                        <p class="file-row__meta"><?= e(implode(' · ', $fileBits)) ?></p>
                                    </div>
                                    <div class="file-row__actions">
                                        <a class="btn btn--primary btn--sm" href="<?= e(ctg_watch_url($file['path'], $path, $sourceId)) ?>"><?= ctg_icon('play', 16) ?><span>Play</span></a>
                                        <a class="btn btn--secondary btn--sm" href="<?= e(ctg_remote_file_url($file['path'], $base)) ?>" target="_blank" rel="noopener" download><?= ctg_icon('download', 16) ?><span>Download</span></a>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php else: ?>
                    <section class="section section--tight">
                        <?= ctg_notice('No video files here', 'This folder does not contain a playable film or episode. Look inside the original directory or go back to the shelf.', $collection ? ctg_browse_url($collection['slug']) : 'index.php', $collection ? 'Back to ' . $collection['title'] : 'Back to home') ?>
                    </section>
                <?php endif; ?>
            </div>

            <aside class="detail-aside" aria-label="Credits and source">
                <?php if (!empty($meta['directors']) || !empty($meta['cast']) || !empty($meta['country']) || !empty($meta['awards'])): ?>
                <section class="info-panel">
                    <h2 class="info-panel__title">Credits</h2>
                    <dl class="credits">
                        <?php if (!empty($meta['directors'])): ?>
                            <div><dt>Director</dt><dd><?= e(implode(', ', $meta['directors'])) ?></dd></div>
                        <?php endif; ?>
                        <?php if (!empty($meta['writers'])): ?>
                            <div><dt>Writers</dt><dd><?= e(implode(', ', $meta['writers'])) ?></dd></div>
                        <?php endif; ?>
                        <?php if (!empty($meta['cast'])): ?>
                            <div><dt>Cast</dt><dd><?= e(implode(', ', array_slice($meta['cast'], 0, 6))) ?></dd></div>
                        <?php endif; ?>
                        <?php if (!empty($meta['country'])): ?>
                            <div><dt>Country</dt><dd><?= e($meta['country']) ?></dd></div>
                        <?php endif; ?>
                        <?php if (!empty($meta['awards'])): ?>
                            <div><dt>Awards</dt><dd><?= e($meta['awards']) ?></dd></div>
                        <?php endif; ?>
                    </dl>
                </section>
                <?php endif; ?>

                <section class="info-panel">
                    <h2 class="info-panel__title">On the server</h2>
                    <dl class="credits credits--source">
                        <?php if ($qualityLabel !== ''): ?>
                            <div><dt>Quality</dt><dd><?= e($qualityLabel) ?></dd></div>
                        <?php endif; ?>
                        <div><dt>Folder</dt><dd class="mono-break" title="<?= e($path) ?>"><?= e($path) ?></dd></div>
                        <?php if ($media): ?>
                            <div><dt>Files</dt><dd><?= count($media) ?> video<?= count($media) === 1 ? '' : 's' ?><?= $totalSize > 0 ? ' · ' . e(ctg_format_bytes($totalSize)) : '' ?></dd></div>
                        <?php endif; ?>
                        <?php if ($useEpisodeList): ?>
                            <div><dt>Episodes</dt><dd><?= $episodeCount ?> in this folder</dd></div>
                        <?php endif; ?>
                        <?php if (!empty($folderMtime)): ?>
                            <div><dt>Added</dt><dd><?= e(date('j M Y', (int)$folderMtime)) ?></dd></div>
                        <?php endif; ?>
                    </dl>
                </section>

                <?php if (!empty($meta['source']) && $meta['source'] !== 'none'): ?>
                    <p class="source-note">Film information and artwork from <?= e($meta['source']) ?> via MetaHub. Ratings are shown as published by the source.</p>
                <?php endif; ?>
            </aside>
        </div>

        <?php if ($moreItems): ?>
        <section class="section" aria-labelledby="more-title">
            <?= ctg_section_head('More from ' . ($collection['title'] ?? 'the shelf'), $collection ? ctg_browse_url($collection['slug']) : '', 'View shelf', 'more-title') ?>
            <?= ctg_render_card_grid($moreItems) ?>
        </section>
        <?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
