<?php
declare(strict_types=1);

/* -------------------------------------------------------------------------
 * Icons — one line set (Lucide-style, 24px grid, 1.5 stroke)
 * ---------------------------------------------------------------------- */

function ctg_icon(string $name, int $size = 18, string $class = ''): string
{
    $paths = [
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'x' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'play' => '<path d="M8 5.2v13.6L19 12 8 5.2Z" fill="currentColor" stroke="none"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 7.8h.01"/>',
        'bookmark' => '<path d="M6 4h12v16l-6-4-6 4V4Z"/>',
        'bookmark-check' => '<path d="M6 4h12v16l-6-4-6 4V4Z"/><path d="m9.2 9.8 1.9 1.9 3.8-3.8"/>',
        'chevron-right' => '<path d="m9 6 6 6-6 6"/>',
        'chevron-left' => '<path d="m15 6-6 6 6 6"/>',
        'arrow-right' => '<path d="M4 12h16m-6-6 6 6-6 6"/>',
        'arrow-left' => '<path d="M20 12H4m6-6-6 6 6 6"/>',
        'arrow-up-right' => '<path d="M7 17 17 7M8 7h9v9"/>',
        'arrow-up' => '<path d="M12 20V4m-6 6 6-6 6 6"/>',
        'arrow-down' => '<path d="M12 4v16m-6-6 6 6 6-6"/>',
        'external' => '<path d="M14 4h6v6M20 4l-9 9M10 6H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4"/>',
        'copy' => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/>',
        'download' => '<path d="M12 4v11m-4-4 4 4 4-4M5 19h14"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'tv' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="m8 3 4 4 4-4"/>',
        'film' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 4v16M17 4v16M3 9h4M3 15h4M17 9h4M17 15h4"/>',
        'share' => '<circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="m8.3 10.6 7.4-4.2M8.3 13.4l7.4 4.2"/>',
        'resume' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
        'list' => '<path d="M4 6h16M4 12h16M4 18h10"/>',
        'server' => '<rect x="4" y="4" width="16" height="7" rx="2"/><rect x="4" y="13" width="16" height="7" rx="2"/><path d="M8 7.5h.01M8 16.5h.01"/>',
        'hard-drive' => '<path d="M4 15h16M6 15l2-8h8l2 8"/><rect x="4" y="15" width="16" height="4" rx="1.5"/><path d="M8 17h.01M11 17h.01"/>',
        'subtitles' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 14h4M14 14h3M7 10h3M13 10h4"/>',
        'list-plus' => '<path d="M4 6h10M4 12h10M4 18h6M17 14v6M14 17h6"/>',
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'folder' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/>',
        'layers' => '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5"/><path d="m3 16 9 5 9-5"/>',
        'file-text' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'inbox' => '<path d="M4 13h4l2 3h4l2-3h4"/><path d="M5.5 5h13l1.5 8v5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-5l1.5-8Z"/>',
        'sliders' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'trash' => '<path d="M4 7h16M9 7V5h6v2M6.5 7l1 12.5a1.5 1.5 0 0 0 1.5 1.5h6a1.5 1.5 0 0 0 1.5-1.5l1-12.5M10 11v6M14 11v6"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16v4Z"/><path d="m13.5 6.5 4 4"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'log-out' => '<path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4M15 8l4 4-4 4M19 12H9"/>',
        'refresh' => '<path d="M20 11a8 8 0 0 0-14.6-4.2L4 8M4 4v4h4M4 13a8 8 0 0 0 14.6 4.2L20 16M20 20v-4h-4"/>',
        'alert' => '<path d="M12 4 2.8 19.5a1 1 0 0 0 .9 1.5h16.6a1 1 0 0 0 .9-1.5L12 4Z"/><path d="M12 10v4M12 17.5h.01"/>',
        'eye' => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="m21 16-5-5-9 9"/>',
        'type' => '<path d="M5 6V4h14v2M12 4v16M9 20h6"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
        'megaphone' => '<path d="M4 10v4a1 1 0 0 0 1 1h2l9 4V5L7 9H5a1 1 0 0 0-1 1Z"/><path d="M19 9a4 4 0 0 1 0 6"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3M14 9l2 2"/>',
    ];
    $body = $paths[$name] ?? $paths['info'];
    $cls = trim('icon ' . $class);
    return '<svg class="' . e($cls) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
}

/**
 * The signature detail: a reel-change cue mark (ring with an off-centre dot).
 */
function ctg_cue(int $size = 18, string $class = ''): string
{
    $cls = trim('cue ' . $class);
    return '<svg class="' . e($cls) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
        . '<circle cx="12" cy="12" r="8.25" fill="none" stroke="currentColor" stroke-width="1.6"/>'
        . '<circle cx="15.3" cy="8.7" r="2.2" fill="currentColor"/>'
        . '</svg>';
}

/* -------------------------------------------------------------------------
 * Reusable display pieces
 * ---------------------------------------------------------------------- */

function ctg_kind_label(string $kind): string
{
    return $kind === 'series' ? 'Series' : 'Film';
}

function ctg_episode_label(int $season, int $episode): string
{
    return 'S' . str_pad((string)$season, 2, '0', STR_PAD_LEFT) . 'E' . str_pad((string)$episode, 2, '0', STR_PAD_LEFT);
}

function ctg_poster_fallback(string $title, string $year = ''): string
{
    return '<div class="poster-fallback" aria-hidden="true">'
        . '<span class="poster-fallback__cue">' . ctg_cue(20) . '</span>'
        . '<span class="poster-fallback__title">' . e($title) . '</span>'
        . ($year !== '' ? '<span class="poster-fallback__year">' . e($year) . '</span>' : '')
        . '</div>';
}

function ctg_bookmark_payload(array $item): string
{
    $payload = [
        'path' => (string)($item['path'] ?? ''),
        'src' => (string)($item['source'] ?? ''),
        'title' => (string)($item['display_title'] ?? ''),
        'year' => (string)($item['display_year'] ?? ''),
        'poster' => (string)($item['poster'] ?? ''),
        'rating' => (string)($item['rating'] ?? ''),
        'kind' => (string)($item['kind'] ?? 'movie'),
        'label' => (string)($item['collection_label'] ?? ''),
    ];
    return (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function ctg_render_bookmark_button(array $item, string $extraClass = ''): string
{
    $payload = ctg_bookmark_payload($item);
    $title = (string)($item['display_title'] ?? 'this title');
    return '<button type="button" class="bookmark-btn ' . e($extraClass) . '" data-bookmark="' . e($payload) . '" aria-pressed="false" aria-label="Save ' . e($title) . ' to My list" title="Save to My list">'
        . ctg_icon('bookmark', 16, 'bookmark-btn__off')
        . ctg_icon('bookmark-check', 16, 'bookmark-btn__on')
        . '</button>';
}

/**
 * One film card. Expects an item produced by ctg_hydrate_items / ctg_apply_meta.
 */
function ctg_render_card(array $item, array $options = []): string
{
    $showKind = !empty($options['show_kind']);
    $title = (string)($item['display_title'] ?? 'Untitled');
    $year = (string)($item['display_year'] ?? '');
    $rating = $item['rating'] ?? null;
    $poster = $item['poster'] ?? null;
    $quality = (string)($item['parsed']['quality'] ?? '');
    $kind = (string)($item['kind'] ?? 'movie');
    $url = ctg_title_url((string)$item['path'], isset($item['source']) ? (string)$item['source'] : null);

    $meta = [];
    if ($showKind) {
        $meta[] = ctg_kind_label($kind);
    }
    if ($year !== '') {
        $meta[] = $year;
    }
    if ($rating) {
        $meta[] = $rating . ' IMDb';
    }
    $aside = $quality !== '' ? $quality : (!$showKind ? ctg_kind_label($kind) : '');

    $html = '<article class="film-card" data-film-card>';
    $html .= '<a class="film-card__link" href="' . e($url) . '">';
    $html .= '<div class="poster">' . ctg_poster_fallback($title, $year);
    if ($poster) {
        $html .= '<img class="poster__img" src="' . e($poster) . '" alt="Poster for ' . e($title) . '" loading="lazy" decoding="async" data-poster-img>';
    }
    $html .= '</div>';
    $html .= '<div class="film-card__body">';
    $html .= '<h3 class="film-card__title">' . e($title) . '</h3>';
    $html .= '<p class="film-card__meta"><span>' . e(implode(' · ', $meta)) . '</span>' . ($aside !== '' ? '<span class="film-card__aside">' . e($aside) . '</span>' : '') . '</p>';
    $html .= '</div></a>';
    $html .= ctg_render_bookmark_button($item, 'film-card__mark');
    $html .= '</article>';
    return $html;
}

function ctg_render_card_grid(array $items, array $options = []): string
{
    $html = '<div class="film-grid">';
    foreach ($items as $item) {
        $html .= ctg_render_card($item, $options);
    }
    $html .= '</div>';
    return $html;
}

function ctg_section_head(string $title, string $linkHref = '', string $linkLabel = '', string $id = ''): string
{
    $html = '<div class="section-head"' . ($id !== '' ? ' id="' . e($id) . '"' : '') . '>';
    $html .= '<h2 class="section-head__title">' . ctg_cue(20, 'cue--accent') . '<span>' . e($title) . '</span></h2>';
    if ($linkHref !== '' && $linkLabel !== '') {
        $html .= '<a class="text-link" href="' . e($linkHref) . '">' . e($linkLabel) . ctg_icon('arrow-right', 16) . '</a>';
    }
    $html .= '</div>';
    return $html;
}

/**
 * A quiet page-level notice (empty states, errors).
 */
function ctg_notice(string $title, string $text, string $actionHref = '', string $actionLabel = ''): string
{
    $html = '<div class="notice">';
    $html .= '<div class="notice__cue">' . ctg_cue(28) . '</div>';
    $html .= '<h2 class="notice__title">' . e($title) . '</h2>';
    $html .= '<p class="notice__text">' . e($text) . '</p>';
    if ($actionHref !== '' && $actionLabel !== '') {
        $html .= '<a class="btn btn--primary" href="' . e($actionHref) . '">' . e($actionLabel) . '</a>';
    }
    $html .= '</div>';
    return $html;
}

function ctg_breadcrumb(array $crumbs): string
{
    $html = '<nav class="breadcrumb" aria-label="Breadcrumb"><ol>';
    $last = count($crumbs) - 1;
    foreach ($crumbs as $i => $crumb) {
        $html .= '<li>';
        if ($i < $last && !empty($crumb['href'])) {
            $html .= '<a href="' . e($crumb['href']) . '">' . e($crumb['label']) . '</a>';
            $html .= '<span class="breadcrumb__sep" aria-hidden="true">' . ctg_icon('chevron-right', 14) . '</span>';
        } else {
            $html .= '<span aria-current="page">' . e($crumb['label']) . '</span>';
        }
        $html .= '</li>';
    }
    $html .= '</ol></nav>';
    return $html;
}

/**
 * Render a pagination bar. $params are existing query parameters.
 */
function ctg_pagination(int $page, int $totalPages, array $params): string
{
    if ($totalPages <= 1) {
        return '';
    }
    $url = static function (int $p) use ($params): string {
        $params['page'] = $p;
        return '?' . http_build_query($params);
    };
    $html = '<nav class="pagination" aria-label="Pagination">';
    if ($page > 1) {
        $html .= '<a class="page-btn page-btn--dir" href="' . e($url($page - 1)) . '" rel="prev">' . ctg_icon('chevron-left', 16) . '<span>Previous</span></a>';
    } else {
        $html .= '<span class="page-btn page-btn--dir is-disabled">' . ctg_icon('chevron-left', 16) . '<span>Previous</span></span>';
    }
    $html .= '<span class="pagination__status">Page <strong>' . $page . '</strong> of ' . $totalPages . '</span>';
    if ($page < $totalPages) {
        $html .= '<a class="page-btn page-btn--dir" href="' . e($url($page + 1)) . '" rel="next"><span>Next</span>' . ctg_icon('chevron-right', 16) . '</a>';
    } else {
        $html .= '<span class="page-btn page-btn--dir is-disabled"><span>Next</span>' . ctg_icon('chevron-right', 16) . '</span>';
    }
    $html .= '</nav>';
    return $html;
}
