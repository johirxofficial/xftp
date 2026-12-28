<?php
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';

function ctg_watch_not_found(string $title, string $text, string $actionHref = 'index.php', string $actionLabel = 'Back to home', int $status = 404): void
{
    http_response_code($status);
    $pageTitle = $title . ' · ' . ctg_site_name();
    $nav = '';
    require __DIR__ . '/inc/header.php';
    echo '<main id="main" class="container page-pad">' . ctg_notice($title, $text, $actionHref, $actionLabel) . '</main>';
    require __DIR__ . '/inc/footer.php';
    exit;
}

$filePath = ctg_safe_path((string)($_GET['file'] ?? ''));
if ($filePath === null || $filePath === '') {
    ctg_watch_not_found('No file to play', 'This play link is missing its file path.');
}
$fileExt = strtolower((string)pathinfo($filePath, PATHINFO_EXTENSION));
if (!in_array($fileExt, ctg_video_extensions(), true)) {
    ctg_watch_not_found('That file cannot be played here', 'Only video files can be opened in the player. Go back to the title page to see everything in its folder.');
}

$forRaw = (string)($_GET['for'] ?? '');
$forPath = ctg_safe_path($forRaw);
if ($forPath === null || $forPath === '') {
    $derived = dirname($filePath);
    $forPath = ($derived === '.' || $derived === '') ? '' : $derived;
}
if ($forPath === '') {
    ctg_watch_not_found('Title folder missing', 'This play link does not say which title it belongs to.');
}

$siteName = ctg_site_name();
$srcParam = trim((string)($_GET['src'] ?? ''));
$source = ctg_resolve_source($srcParam, $forPath);
if ($source === null) {
    if ($srcParam !== '') {
        ctg_watch_not_found('That source is not available', 'The file source this link points to is switched off or no longer exists.');
    }
    ctg_watch_not_found('No file source is available', 'No file source is switched on right now. Try again later.', 'index.php', 'Back to home', 503);
}
$sourceId = (string)$source['id'];
$sourceLabel = (string)$source['label'];
$base = (string)$source['base_url'];

$collection = ctg_collection_for_path($forPath, $sourceId);
$kindHint = $collection['kind'] ?? '';
$parsedFolder = ctg_parse_release(basename($forPath), $forPath, $kindHint);
if (!$kindHint && ctg_episode_code(basename($filePath))) {
    // When `for` was derived from an episode path, the folder name usually
    // carries a season marker; parsing above already detects series. Keep a
    // safety net for unusual names.
    if ($parsedFolder['kind'] !== 'series') {
        $parsedFolder['kind'] = 'series';
    }
}

// Collect all playable files for the title so the sidebar can show episodes.
$mediaResult = ctg_collect_media($forPath, 24, 250, $base);
$media = $mediaResult['media'] ?? [];
$currentFile = null;
foreach ($media as $candidate) {
    if ($candidate['path'] === $filePath) {
        $currentFile = $candidate;
        break;
    }
}
$currentCode = ctg_episode_code(basename($filePath));
if ($currentFile === null) {
    $currentFile = [
        'name' => basename($filePath),
        'path' => $filePath,
        'dir' => dirname($filePath),
        'ext' => $fileExt,
        'size' => null,
        'mtime' => null,
        'season' => $currentCode['season'] ?? null,
        'episode' => $currentCode['episode'] ?? null,
        'subtitles' => [],
    ];
    // Try to find sibling subtitles for this file.
    $siblingListing = ctg_fetch_listing(dirname($filePath), null, $base);
    if (!empty($siblingListing['ok'])) {
        $stem = pathinfo($filePath, PATHINFO_FILENAME);
        foreach ($siblingListing['items'] as $sibling) {
            if (!empty($sibling['is_dir']) || !in_array(strtolower($sibling['ext']), ctg_subtitle_extensions(), true)) {
                continue;
            }
            $subStem = pathinfo($sibling['name'], PATHINFO_FILENAME);
            if ($subStem === $stem || ($currentCode && ctg_episode_code($subStem) === $currentCode)) {
                $currentFile['subtitles'][] = ['name' => $sibling['name'], 'path' => $sibling['path'], 'ext' => strtolower($sibling['ext'])];
            }
        }
    }
    array_unshift($media, $currentFile);
}

$parsed = $parsedFolder;
if ($currentFile['season'] !== null && $currentFile['episode'] !== null) {
    $parsed['kind'] = 'series';
}
$meta = ctg_resolve_meta($parsed['title'], $parsed['year'], $parsed['kind']);
$item = ctg_apply_meta([
    'name' => basename($forPath),
    'path' => $forPath,
    'collection' => $collection['slug'] ?? '',
    'collection_label' => $collection['label'] ?? $sourceLabel,
    'source' => $sourceId,
    'source_label' => $sourceLabel,
    'parsed' => $parsed,
    'meta' => $meta,
]);

$isSeries = $item['kind'] === 'series';
$season = $currentFile['season'];
$episode = $currentFile['episode'];
$epMeta = ctg_meta_episode($meta, $season, $episode);
$episodeLabel = ($season !== null && $episode !== null) ? ctg_episode_label((int)$season, (int)$episode) : '';
$episodeName = '';
if ($epMeta && !empty($epMeta['name'])) {
    $episodeName = (string)$epMeta['name'];
} elseif ($episodeLabel !== '') {
    $episodeName = 'Episode ' . (int)$episode;
}

// Group episodes for the sidebar.
$seasons = [];
foreach ($media as $file) {
    if ($file['season'] !== null && $file['episode'] !== null) {
        $seasons[$file['season']][] = $file;
    }
}
ksort($seasons);
$hasEpisodes = $isSeries && !empty($seasons);

$videoUrl = ctg_remote_file_url($filePath, $base);
$posterUrl = $item['background'] ?: ($item['poster'] ?: '');
$subtitleTracks = [];
foreach ($currentFile['subtitles'] ?? [] as $index => $subtitle) {
    $lowerName = strtolower($subtitle['name']);
    $isEnglish = strpos($lowerName, 'eng') !== false || strpos($lowerName, 'english') !== false;
    $label = $isEnglish ? 'English' : 'Subtitle ' . ($index + 1);
    if ($isEnglish && $index > 0) {
        $label .= ' ' . ($index + 1);
    }
    $subtitleTracks[] = [
        'src' => ctg_subtitle_url($subtitle['path'], $sourceId),
        'label' => $label,
        'lang' => $isEnglish ? 'en' : 'und',
    ];
}

$formatBytes = ctg_format_bytes($currentFile['size'] ?? null);
$fileQuality = trim(implode(' ', array_filter([$parsed['quality'], $parsed['source']])));
$metaBits = [];
if ($item['rating']) {
    $metaBits[] = $item['rating'] . ' IMDb';
}
if ($item['display_year']) {
    $metaBits[] = $item['display_year'];
}
$runtime = ctg_format_runtime($meta['runtime'] ?? '');
if ($runtime !== '') {
    $metaBits[] = $runtime . ($isSeries ? ' per episode' : '');
}
if ($fileQuality !== '') {
    $metaBits[] = $fileQuality;
}
if ($formatBytes !== '') {
    $metaBits[] = $formatBytes;
}
$metaBits[] = strtoupper($fileExt);
if (!empty($meta['genres'])) {
    $metaBits[] = implode(', ', array_slice($meta['genres'], 0, 3));
}

$watchTitle = $item['display_title'];
$pageHeading = $watchTitle . ($episodeLabel !== '' ? ' · ' . $episodeLabel : '');
$pageTitle = ($episodeLabel !== '' ? $episodeLabel . ' · ' : '') . $watchTitle . ' · Watch · ' . $siteName;
$pageDescription = 'Watch ' . $watchTitle . ($episodeLabel !== '' ? ' ' . $episodeLabel : '') . ' on ' . $siteName . '.';
$ogImage = $posterUrl;
$nav = ctg_nav_key_for_collection($collection);
$bodyClass = 'page-watch';
$progressKeyName = ctg_progress_key($filePath, $sourceId);
$continueKey = ctg_continue_key($forPath, $sourceId);

$crumbs = [['label' => 'Home', 'href' => 'index.php']];
if ($collection) {
    $crumbs[] = ['label' => $collection['title'], 'href' => ctg_browse_url($collection['slug'])];
}
$crumbs[] = ['label' => $item['display_title'], 'href' => ctg_title_url($forPath, $sourceId)];
$crumbs[] = ['label' => 'Watch', 'href' => ''];

$progressPayload = [
    'file' => $filePath,
    'for' => $continueKey,
    'src' => $sourceId,
    'title' => $item['display_title'],
    'year' => $item['display_year'],
    'rating' => $item['rating'],
    'poster' => $item['poster'],
    'kind' => $item['kind'],
    'label' => $collection['label'] ?? $sourceLabel,
    'episode' => $episodeLabel,
    'episodeName' => $episodeName,
    'watch' => ctg_watch_url($filePath, $forPath, $sourceId),
];

require __DIR__ . '/inc/header.php';
?>
<main id="main" class="page-pad page-pad--watch">
    <div class="container watch-container">
        <?= ctg_breadcrumb($crumbs) ?>

        <div class="watch-grid">
            <div class="watch-main">
                <div class="player" data-player-shell>
                    <video
                        id="watchPlayer"
                        class="player__video"
                        controls
                        playsinline
                        preload="metadata"
                        <?php if ($posterUrl !== ''): ?>poster="<?= e($posterUrl) ?>"<?php endif; ?>
                        data-watch-player
                        data-src="<?= e($videoUrl) ?>"
                        data-progress-key="<?= e($progressKeyName) ?>"
                        data-progress="<?= e((string)json_encode($progressPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
                        data-file-ext="<?= e($fileExt) ?>"
                    >
                        <source src="<?= e($videoUrl) ?>" type="<?= e($fileExt === 'mkv' ? 'video/x-matroska' : 'video/' . ($fileExt === 'm4v' ? 'mp4' : $fileExt)) ?>">
                        <?php foreach ($subtitleTracks as $track): ?>
                            <track kind="subtitles" label="<?= e($track['label']) ?>" srclang="<?= e($track['lang']) ?>" src="<?= e($track['src']) ?>">
                        <?php endforeach; ?>
                        Your browser cannot play this video. Copy the link into VLC or download the file.
                    </video>

                    <div class="player__resume" data-resume-prompt hidden>
                        <div class="player__resume-copy">
                            <span class="eyebrow">You stopped at</span>
                            <strong data-resume-time>00:00</strong>
                        </div>
                        <div class="player__resume-actions">
                            <button type="button" class="btn btn--primary btn--sm" data-resume-accept><?= ctg_icon('resume', 16) ?><span>Resume</span></button>
                            <button type="button" class="btn btn--secondary btn--sm" data-resume-dismiss>Start over</button>
                        </div>
                    </div>

                    <div class="player__error" data-player-error hidden>
                        <div class="player__error-icon"><?= ctg_icon('info', 24) ?></div>
                        <h2 class="player__error-title">This file did not play in your browser</h2>
                        <p class="player__error-text" data-player-error-text>
                            <?= $fileExt === 'mkv'
                                ? 'MKV playback depends on your browser and codecs. Copy the stream link into VLC, or download the file and open it in a desktop player.'
                                : 'The browser could not decode this stream. Copy the link into VLC, or download the file and try a desktop player.' ?>
                        </p>
                        <div class="player__error-actions">
                            <button type="button" class="btn btn--primary btn--sm" data-copy-player-url data-copy-value="<?= e($videoUrl) ?>"><?= ctg_icon('copy', 16) ?><span data-copy-label>Copy link for VLC</span></button>
                            <a class="btn btn--secondary btn--sm" href="<?= e($videoUrl) ?>" target="_blank" rel="noopener" download><?= ctg_icon('download', 16) ?><span>Download file</span></a>
                        </div>
                    </div>
                </div>

                <header class="watch-head">
                    <p class="eyebrow">Now playing<?= $collection ? ' · ' . e($collection['title']) : '' ?></p>
                    <h1 class="watch-title"><?= e($pageHeading) ?></h1>
                    <?php if ($episodeName !== '' && $episodeLabel !== ''): ?>
                        <p class="watch-episode-name"><?= e($episodeName) ?></p>
                    <?php endif; ?>

                    <div class="watch-meta">
                        <?php foreach ($metaBits as $bit): ?>
                            <span><?= e($bit) ?></span>
                        <?php endforeach; ?>
                    </div>

                    <div class="watch-actions">
                        <button type="button" class="btn btn--secondary btn--md" data-copy-player-url data-copy-value="<?= e($videoUrl) ?>">
                            <?= ctg_icon('copy', 16) ?><span data-copy-label>Copy link for VLC</span>
                        </button>
                        <a class="btn btn--secondary btn--md" href="<?= e($videoUrl) ?>" target="_blank" rel="noopener" download>
                            <?= ctg_icon('download', 16) ?><span>Download</span>
                        </a>
                        <a class="btn btn--ghost btn--md" href="<?= e(ctg_title_url($forPath, $sourceId)) ?>">
                            <span>Title details</span><?= ctg_icon('arrow-right', 16) ?>
                        </a>
                    </div>

                    <?php if ($fileExt === 'mkv'): ?>
                        <p class="watch-note"><?= ctg_icon('info', 16) ?><span>MKV playback depends on your browser. If the picture stays black, copy the link into VLC or download the file.</span></p>
                    <?php endif; ?>

                    <?php if ($epMeta && !empty($epMeta['overview'])): ?>
                        <p class="watch-overview"><?= e($epMeta['overview']) ?></p>
                    <?php elseif (!empty($meta['description']) && !$hasEpisodes): ?>
                        <p class="watch-overview"><?= e($meta['description']) ?></p>
                    <?php endif; ?>
                </header>
            </div>

            <aside class="watch-aside" aria-label="Playlist and film information">
                <?php if ($hasEpisodes): ?>
                    <section class="playlist">
                        <div class="playlist__head">
                            <h2 class="info-panel__title">Episodes</h2>
                            <span class="playlist__count"><?= count($media) ?> files</span>
                        </div>
                        <?php foreach ($seasons as $seasonNumber => $files): ?>
                            <div class="playlist__season">
                                <p class="playlist__season-title">Season <?= (int)$seasonNumber ?></p>
                                <ol class="playlist__list">
                                    <?php foreach ($files as $file): ?>
                                        <?php
                                        $isCurrent = $file['path'] === $filePath;
                                        $rowMeta = ctg_meta_episode($meta, $file['season'], $file['episode']);
                                        $rowName = $rowMeta['name'] ?? ('Episode ' . (int)$file['episode']);
                                        $rowCode = ctg_episode_label((int)$file['season'], (int)$file['episode']);
                                        ?>
                                        <li>
                                            <a class="playlist-row<?= $isCurrent ? ' is-active' : '' ?>" href="<?= e(ctg_watch_url($file['path'], $forPath, $sourceId)) ?>"<?= $isCurrent ? ' aria-current="page"' : '' ?>>
                                                <span class="playlist-row__code"><?= e($rowCode) ?></span>
                                                <span class="playlist-row__name"><?= e($rowName) ?></span>
                                                <span class="playlist-row__size"><?= e(ctg_format_bytes($file['size'] ?? null)) ?></span>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>
                            </div>
                        <?php endforeach; ?>
                    </section>
                <?php elseif ($isSeries && count($media) > 1): ?>
                    <section class="playlist">
                        <div class="playlist__head">
                            <h2 class="info-panel__title">Files</h2>
                            <span class="playlist__count"><?= count($media) ?> files</span>
                        </div>
                        <ol class="playlist__list">
                            <?php foreach ($media as $file): ?>
                                <?php $isCurrent = $file['path'] === $filePath; ?>
                                <li>
                                    <a class="playlist-row<?= $isCurrent ? ' is-active' : '' ?>" href="<?= e(ctg_watch_url($file['path'], $forPath, $sourceId)) ?>"<?= $isCurrent ? ' aria-current="page"' : '' ?>>
                                        <span class="playlist-row__name"><?= e($file['name']) ?></span>
                                        <span class="playlist-row__size"><?= e(ctg_format_bytes($file['size'] ?? null)) ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </section>
                <?php else: ?>
                    <section class="info-panel watch-about">
                        <div class="watch-about__top">
                            <div class="watch-about__poster">
                                <?= ctg_poster_fallback($item['display_title'], $item['display_year']) ?>
                                <?php if (!empty($item['poster'])): ?>
                                    <img src="<?= e($item['poster']) ?>" alt="Poster for <?= e($item['display_title']) ?>" loading="lazy" decoding="async" data-poster-img>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h2 class="info-panel__title">About this film</h2>
                                <p class="watch-about__title"><?= e($item['display_title']) ?></p>
                                <p class="watch-about__meta"><?= e(implode(' · ', array_filter([$item['display_year'], $item['rating'] ? $item['rating'] . ' IMDb' : '']))) ?></p>
                            </div>
                        </div>
                        <?php if (!empty($meta['description'])): ?>
                            <p class="watch-about__desc"><?= e($meta['description']) ?></p>
                        <?php endif; ?>
                        <a class="text-link" href="<?= e(ctg_title_url($forPath, $sourceId)) ?>">Full details <?= ctg_icon('arrow-right', 16) ?></a>
                    </section>
                <?php endif; ?>

                <section class="info-panel watch-source">
                    <h2 class="info-panel__title">On the server</h2>
                    <dl class="credits credits--source">
                        <div><dt>File</dt><dd class="mono-break" title="<?= e($filePath) ?>"><?= e(basename($filePath)) ?></dd></div>
                        <?php if ($fileQuality !== ''): ?><div><dt>Quality</dt><dd><?= e($fileQuality) ?></dd></div><?php endif; ?>
                        <?php if ($formatBytes !== ''): ?><div><dt>Size</dt><dd><?= e($formatBytes) ?></dd></div><?php endif; ?>
                        <div><dt>Format</dt><dd><?= e(strtoupper($fileExt)) ?></dd></div>
                        <?php if ($subtitleTracks): ?><div><dt>Subtitles</dt><dd><?= count($subtitleTracks) ?> track<?= count($subtitleTracks) === 1 ? '' : 's' ?> available</dd></div><?php endif; ?>
                    </dl>
                </section>
            </aside>
        </div>
    </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
