<?php
declare(strict_types=1);

/*
 * Film and series metadata.
 *
 * Primary source: Cinemeta (IMDb data) with MetaHub artwork.
 * Series fallback: TVmaze (which also gives us an IMDb id when available).
 * Everything is cached on disk, including misses, so pages stay quick.
 */

function ctg_meta_cache_id(string $title, string $year, string $kind): string
{
    return strtolower($kind) . '|' . mb_strtolower(trim($title), 'UTF-8') . '|' . trim($year);
}

function ctg_fallback_meta(string $title, string $year, string $kind): array
{
    return [
        'matched' => false,
        'source' => 'none',
        'id' => '',
        'type' => $kind === 'series' ? 'series' : 'movie',
        'title' => $title,
        'year' => $year,
        'rating' => null,
        'poster' => null,
        'poster_small' => null,
        'background' => null,
        'logo' => null,
        'description' => '',
        'genres' => [],
        'runtime' => '',
        'released' => '',
        'cast' => [],
        'directors' => [],
        'writers' => [],
        'country' => '',
        'awards' => '',
        'status' => '',
        'episodes' => [],
        'trailers' => [],
    ];
}

function ctg_cinemeta_search_url(string $title, string $kind): string
{
    $type = $kind === 'series' ? 'series' : 'movie';
    return CTG_CINEMETA_URL . '/catalog/' . $type . '/top/search=' . rawurlencode($title) . '.json';
}

function ctg_cinemeta_meta_url(string $id, string $kind): string
{
    $type = $kind === 'series' ? 'series' : 'movie';
    return CTG_CINEMETA_URL . '/meta/' . $type . '/' . rawurlencode($id) . '.json';
}

function ctg_candidate_year(array $candidate): string
{
    foreach (['releaseInfo', 'year', 'released'] as $key) {
        if (!empty($candidate[$key]) && preg_match('/(19|20)\d{2}/', (string)$candidate[$key], $m)) {
            return $m[0];
        }
    }
    return '';
}

/**
 * Pick the Cinemeta search result that best fits the folder's clean title and year.
 */
function ctg_pick_cinemeta_candidate(array $metas, string $title, string $year, string $kind): ?array
{
    $want = ctg_norm_title($title);
    if ($want === '' || !$metas) {
        return null;
    }
    $wantTokens = array_values(array_filter(explode(' ', $want), static fn(string $t): bool => $t !== ''));
    $best = null;
    $bestScore = -INF;

    foreach ($metas as $candidate) {
        if (!is_array($candidate) || empty($candidate['id']) || empty($candidate['name'])) {
            continue;
        }
        $name = ctg_norm_title((string)$candidate['name']);
        if ($name === '') {
            continue;
        }
        similar_text($want, $name, $percent);
        $nameTokens = array_values(array_filter(explode(' ', $name), static fn(string $t): bool => $t !== ''));
        $common = count(array_intersect($wantTokens, $nameTokens));
        $overlap = count($wantTokens) > 0 ? $common / count($wantTokens) : 0;

        $candidateYear = ctg_candidate_year($candidate);
        $yearDiff = null;
        if ($year !== '' && $candidateYear !== '') {
            $yearDiff = abs((int)$year - (int)$candidateYear);
        }

        $exact = $name === $want;
        $starts = strpos($name, $want) === 0 || strpos($want, $name) === 0;
        $contains = strpos($name, $want) !== false || strpos($want, $name) !== false;
        $yearCompatible = $yearDiff === null || $yearDiff <= 1;

        // Reject loose matches early: a title match needs to be convincing.
        $titleStrong = $exact
            || ($percent >= 86)
            || ($starts && $percent >= 65)
            || ($contains && $percent >= 70);
        if (!$titleStrong) {
            continue;
        }
        if (!$exact && !$yearCompatible) {
            continue;
        }
        if (!$exact && $year === '' && $percent < 88 && !$starts) {
            continue;
        }

        $score = 0;
        if ($exact) {
            $score += 80;
        } elseif ($starts) {
            $score += 46;
        } elseif ($contains) {
            $score += 32;
        }
        $score += $percent * 0.25;
        $score += $overlap * 18;

        if ($yearDiff === 0) {
            $score += 60;
        } elseif ($yearDiff === 1) {
            $score += 28;
        } elseif ($yearDiff !== null) {
            $score -= 20;
        }

        if (($candidate['type'] ?? '') === $kind) {
            $score += 6;
        }

        // Prefer the more popular result when two candidates are otherwise tied.
        $rank = (int)($candidate['rank'] ?? 999999);
        $score += max(0, 6 - log10(max(10, $rank)));

        if ($score > $bestScore) {
            $bestScore = $score;
            $best = $candidate;
        }
    }

    return $best;
}

function ctg_decode_list($values): array
{
    if (!is_array($values)) {
        return [];
    }
    $out = [];
    foreach ($values as $value) {
        $clean = ctg_decode_text((string)$value);
        if ($clean !== '' && !in_array($clean, $out, true)) {
            $out[] = $clean;
        }
    }
    return $out;
}

/**
 * Normalise a Cinemeta meta document into the shape the templates use.
 */
function ctg_normalize_cinemeta_meta(array $m): array
{
    $type = ($m['type'] ?? '') === 'series' ? 'series' : 'movie';
    $id = (string)($m['imdb_id'] ?? $m['id'] ?? '');
    $rating = null;
    if (isset($m['imdbRating']) && is_numeric($m['imdbRating']) && (float)$m['imdbRating'] > 0) {
        $rating = number_format((float)$m['imdbRating'], 1, '.', '');
    }

    $year = '';
    foreach (['year', 'releaseInfo', 'released'] as $field) {
        if (!empty($m[$field]) && preg_match('/(19|20)\d{2}/', (string)$m[$field], $ym)) {
            $year = $ym[0];
            break;
        }
    }

    $poster = null;
    $posterSmall = null;
    $background = null;
    $logo = null;
    if ($id !== '') {
        $encodedId = rawurlencode($id);
        $poster = CTG_METAHUB_URL . '/poster/medium/' . $encodedId . '/img';
        $posterSmall = CTG_METAHUB_URL . '/poster/small/' . $encodedId . '/img';
        $background = CTG_METAHUB_URL . '/background/medium/' . $encodedId . '/img';
        $logo = CTG_METAHUB_URL . '/logo/medium/' . $encodedId . '/img';
    } elseif (!empty($m['poster'])) {
        $poster = (string)$m['poster'];
        $posterSmall = $poster;
    }
    if (!empty($m['background']) && $background === null) {
        $background = (string)$m['background'];
    }

    $episodes = [];
    if (!empty($m['videos']) && is_array($m['videos'])) {
        foreach ($m['videos'] as $video) {
            if (!is_array($video)) {
                continue;
            }
            $season = (int)($video['season'] ?? 0);
            $episode = (int)($video['episode'] ?? ($video['number'] ?? 0));
            if ($season < 1 || $episode < 1) {
                continue; // skip specials and featurettes
            }
            $epRating = null;
            if (isset($video['rating']) && is_numeric($video['rating']) && (float)$video['rating'] > 0) {
                $epRating = number_format((float)$video['rating'], 1, '.', '');
            }
            $episodes[] = [
                'season' => $season,
                'episode' => $episode,
                'name' => ctg_decode_text((string)($video['name'] ?? ('Episode ' . $episode))),
                'overview' => ctg_decode_text((string)($video['overview'] ?? ($video['description'] ?? ''))),
                'rating' => $epRating,
                'released' => substr((string)($video['released'] ?? ($video['firstAired'] ?? '')), 0, 10),
            ];
        }
        usort($episodes, static fn(array $a, array $b): int => [$a['season'], $a['episode']] <=> [$b['season'], $b['episode']]);
    }

    $trailers = [];
    $streams = $m['trailerStreams'] ?? $m['trailers'] ?? [];
    if (is_array($streams)) {
        foreach ($streams as $stream) {
            $yt = (string)($stream['ytId'] ?? ($stream['source'] ?? ''));
            if ($yt !== '') {
                $trailers[] = ['yt' => $yt, 'title' => ctg_decode_text((string)($stream['title'] ?? 'Trailer'))];
            }
            if (count($trailers) >= 3) {
                break;
            }
        }
    }

    $released = '';
    if (!empty($m['released'])) {
        $released = substr((string)$m['released'], 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $released)) {
            $released = '';
        }
    }

    return [
        'matched' => true,
        'source' => 'Cinemeta (IMDb)',
        'id' => $id,
        'type' => $type,
        'title' => ctg_decode_text((string)($m['name'] ?? '')),
        'year' => $year,
        'rating' => $rating,
        'poster' => $poster,
        'poster_small' => $posterSmall,
        'background' => $background,
        'logo' => $logo,
        'description' => ctg_decode_text((string)($m['description'] ?? '')),
        'genres' => ctg_decode_list($m['genres'] ?? ($m['genre'] ?? [])),
        'runtime' => (string)($m['runtime'] ?? ''),
        'released' => $released,
        'cast' => array_slice(ctg_decode_list($m['cast'] ?? []), 0, 10),
        'directors' => ctg_decode_list($m['director'] ?? []),
        'writers' => array_slice(ctg_decode_list($m['writer'] ?? []), 0, 6),
        'country' => ctg_decode_text((string)($m['country'] ?? '')),
        'awards' => ctg_decode_text((string)($m['awards'] ?? '')),
        'status' => ctg_decode_text((string)($m['status'] ?? '')),
        'episodes' => $episodes,
        'trailers' => $trailers,
    ];
}

/**
 * Minimal meta built from a Cinemeta search result, used when the detail call fails.
 */
function ctg_cinemeta_candidate_meta(array $candidate, string $kind): array
{
    $id = (string)($candidate['id'] ?? '');
    $type = ($candidate['type'] ?? '') === 'series' ? 'series' : $kind;
    $meta = ctg_fallback_meta(ctg_decode_text((string)($candidate['name'] ?? '')), ctg_candidate_year($candidate), $type);
    $meta['matched'] = true;
    $meta['source'] = 'Cinemeta (IMDb search)';
    $meta['id'] = $id;
    if ($id !== '') {
        $meta['poster'] = CTG_METAHUB_URL . '/poster/medium/' . rawurlencode($id) . '/img';
        $meta['poster_small'] = CTG_METAHUB_URL . '/poster/small/' . rawurlencode($id) . '/img';
        $meta['background'] = CTG_METAHUB_URL . '/background/medium/' . rawurlencode($id) . '/img';
        $meta['logo'] = CTG_METAHUB_URL . '/logo/medium/' . rawurlencode($id) . '/img';
    }
    if (!empty($candidate['poster']) && $meta['poster'] === null) {
        $meta['poster'] = (string)$candidate['poster'];
    }
    return $meta;
}

/**
 * Normalise a TVmaze show. Its portrait image becomes the poster; the backdrop
 * stays empty so the template can fall back to a calm typographic banner.
 */
function ctg_normalize_tvmaze_show(array $show): array
{
    $title = ctg_decode_text((string)($show['name'] ?? ''));
    $year = '';
    if (!empty($show['premiered']) && preg_match('/(19|20)\d{2}/', (string)$show['premiered'], $m)) {
        $year = $m[0];
    }
    $rating = null;
    $avg = $show['rating']['average'] ?? null;
    if (is_numeric($avg) && (float)$avg > 0) {
        $rating = number_format((float)$avg, 1, '.', '');
    }
    $image = null;
    if (!empty($show['image']['original'])) {
        $image = (string)$show['image']['original'];
    } elseif (!empty($show['image']['medium'])) {
        $image = (string)$show['image']['medium'];
    }
    $runtime = '';
    if (!empty($show['averageRuntime'])) {
        $runtime = (int)$show['averageRuntime'] . ' min';
    } elseif (!empty($show['runtime'])) {
        $runtime = (int)$show['runtime'] . ' min';
    }
    $country = '';
    $network = $show['network'] ?? ($show['webChannel'] ?? null);
    if (is_array($network)) {
        $country = ctg_decode_text((string)($network['country']['name'] ?? ''));
    }

    $meta = ctg_fallback_meta($title, $year, 'series');
    $meta['matched'] = true;
    $meta['source'] = 'TVmaze';
    $meta['id'] = (string)($show['externals']['imdb'] ?? '');
    $meta['title'] = $title;
    $meta['year'] = $year;
    $meta['rating'] = $rating;
    $meta['poster'] = $image;
    $meta['poster_small'] = $image;
    $meta['background'] = null;
    $meta['description'] = ctg_decode_text((string)($show['summary'] ?? ''));
    $meta['genres'] = ctg_decode_list($show['genres'] ?? []);
    $meta['runtime'] = $runtime;
    $meta['released'] = substr((string)($show['premiered'] ?? ''), 0, 10);
    $meta['country'] = $country;
    $meta['status'] = (string)($show['status'] ?? '');
    $meta['tvmaze_id'] = (int)($show['id'] ?? 0);
    return $meta;
}

/**
 * Resolve many titles concurrently. Input: key => [title, year, kind].
 * Output: same keys => normalised meta arrays.
 */
function ctg_resolve_meta_many(array $requests): array
{
    $out = [];
    $pending = [];

    foreach ($requests as $key => $request) {
        $title = trim((string)($request['title'] ?? ''));
        $year = trim((string)($request['year'] ?? ''));
        $kind = ($request['kind'] ?? 'movie') === 'series' ? 'series' : 'movie';
        $title = preg_replace('/\s+/u', ' ', $title) ?? $title;

        if ($title === '') {
            $out[$key] = ctg_fallback_meta('Untitled', $year, $kind);
            continue;
        }

        $cacheId = ctg_meta_cache_id($title, $year, $kind);
        $entry = ctg_cache_read_entry('meta', $cacheId);
        if ($entry !== null && ($entry['expires'] ?? 0) >= time() && isset($entry['data']) && is_array($entry['data'])) {
            $out[$key] = $entry['data'];
            continue;
        }
        $stale = null;
        if ($entry !== null && !empty($entry['data']['matched'])) {
            $stale = $entry['data'];
        }
        $pending[$key] = [
            'title' => $title,
            'year' => $year,
            'kind' => $kind,
            'cache_id' => $cacheId,
            'stale' => $stale,
        ];
    }

    if (!$pending) {
        return $out;
    }

    // 1) Search Cinemeta for every pending title, concurrently.
    $searchUrls = [];
    foreach ($pending as $key => $p) {
        $searchUrl = ctg_cinemeta_search_url($p['title'], $p['kind']);
        $pending[$key]['search_url'] = $searchUrl;
        $searchUrls[$p['cache_id']] = $searchUrl;
    }
    $searchUrls = array_values(array_unique($searchUrls));
    $searchResponses = ctg_http_get_many($searchUrls, 10, 12);

    $decodedSearch = [];
    foreach ($searchResponses as $url => $response) {
        $decoded = null;
        if ($response['ok'] && $response['body'] !== '') {
            $json = json_decode($response['body'], true);
            if (is_array($json) && isset($json['metas']) && is_array($json['metas'])) {
                $decoded = $json['metas'];
            }
        }
        $decodedSearch[$url] = $decoded;
    }

    $selected = [];
    $tvmazeQueue = [];
    foreach ($pending as $key => $p) {
        $metas = $decodedSearch[$p['search_url']] ?? null;
        $candidate = $metas !== null ? ctg_pick_cinemeta_candidate($metas, $p['title'], $p['year'], $p['kind']) : null;
        if ($candidate !== null) {
            $selected[$key] = $candidate;
        } elseif ($p['kind'] === 'series') {
            $tvmazeQueue[$key] = CTG_TVMAZE_URL . '/singlesearch/shows?' . http_build_query(['q' => $p['title']]);
        } else {
            $selected[$key] = null;
        }
    }

    // 2) Series that Cinemeta did not find get a TVmaze lookup.
    $tvmazeShows = [];
    if ($tvmazeQueue) {
        $tvResponses = ctg_http_get_many(array_values(array_unique($tvmazeQueue)), 8, 8);
        foreach ($tvmazeQueue as $key => $url) {
            $response = $tvResponses[$url] ?? null;
            $show = null;
            if ($response && $response['ok'] && $response['body'] !== '') {
                $json = json_decode($response['body'], true);
                if (is_array($json) && !empty($json['name'])) {
                    $show = $json;
                }
            }
            if ($show !== null) {
                $tvmazeShows[$key] = $show;
                $imdbId = (string)($show['externals']['imdb'] ?? '');
                if ($imdbId !== '' && strpos($imdbId, 'tt') === 0) {
                    // Upgrade to IMDb data when TVmaze gives us an IMDb id.
                    $selected[$key] = ['id' => $imdbId, 'name' => (string)$show['name'], 'type' => 'series', '_from_tvmaze' => true];
                } else {
                    $selected[$key] = null;
                }
            } else {
                $selected[$key] = null;
            }
        }
    }

    // 3) Fetch full Cinemeta documents concurrently.
    $metaUrls = [];
    foreach ($selected as $key => $candidate) {
        if (is_array($candidate) && !empty($candidate['id'])) {
            $metaUrls[$key] = ctg_cinemeta_meta_url((string)$candidate['id'], $pending[$key]['kind']);
        }
    }
    $metaResponses = $metaUrls ? ctg_http_get_many(array_values(array_unique($metaUrls)), 10, 12) : [];

    // 4) Build and cache each result.
    foreach ($pending as $key => $p) {
        $meta = null;
        $matchedEntry = false;

        $candidate = $selected[$key] ?? null;
        if (is_array($candidate) && !empty($candidate['id'])) {
            $url = ctg_cinemeta_meta_url((string)$candidate['id'], $p['kind']);
            $response = $metaResponses[$url] ?? null;
            $doc = null;
            if ($response && $response['ok'] && $response['body'] !== '') {
                $json = json_decode($response['body'], true);
                if (is_array($json) && isset($json['meta']) && is_array($json['meta'])) {
                    // Some entries only carry a name and rating; that is still useful.
                    $doc = $json['meta'];
                    if (empty($doc['name'])) {
                        $doc['name'] = $candidate['name'] ?? $p['title'];
                    }
                    if (empty($doc['id']) && empty($doc['imdb_id'])) {
                        $doc['id'] = $candidate['id'];
                    }
                    $doc['type'] = $doc['type'] ?? $p['kind'];
                }
            }
            if ($doc !== null) {
                $meta = ctg_normalize_cinemeta_meta($doc);
                $matchedEntry = true;
            } elseif (!empty($candidate['_from_tvmaze'])) {
                // Keep the TVmaze record below; it has no poster upgrade but is valid.
                $meta = ctg_normalize_tvmaze_show($tvmazeShows[$key] ?? []);
                $matchedEntry = !empty($meta['matched']);
            } else {
                $meta = ctg_cinemeta_candidate_meta($candidate, $p['kind']);
                $matchedEntry = true;
            }
        } elseif (isset($tvmazeShows[$key])) {
            $meta = ctg_normalize_tvmaze_show($tvmazeShows[$key]);
            $matchedEntry = !empty($meta['matched']);
        }

        if ($meta === null || empty($meta['matched'])) {
            if ($p['stale'] !== null) {
                $meta = $p['stale'];
                $matchedEntry = true;
            } else {
                $meta = ctg_fallback_meta($p['title'], $p['year'], $p['kind']);
                $matchedEntry = false;
            }
        }

        ctg_cache_write('meta', $p['cache_id'], $meta, $matchedEntry ? CTG_META_TTL : CTG_META_MISS_TTL);
        $out[$key] = $meta;
    }

    return $out;
}

/**
 * Resolve a single parsed title.
 */
function ctg_resolve_meta(string $title, string $year, string $kind): array
{
    $result = ctg_resolve_meta_many(['one' => ['title' => $title, 'year' => $year, 'kind' => $kind]]);
    return $result['one'];
}

/**
 * Build an item from a directory entry and (optionally) attach its meta.
 */
function ctg_item_from_dir(array $dirItem, array $collection, ?array $meta = null): array
{
    $parsed = ctg_parse_release((string)$dirItem['name'], (string)$dirItem['path'], (string)$collection['kind']);
    $item = [
        'name' => (string)$dirItem['name'],
        'path' => (string)$dirItem['path'],
        'mtime' => $dirItem['mtime'] ?? 0,
        'parsed' => $parsed,
        'collection' => $collection['slug'] ?? '',
        'collection_label' => $collection['label'] ?? '',
        'source' => (string)($collection['source'] ?? ''),
        'source_label' => (string)($collection['source_label'] ?? ''),
        'meta' => $meta,
    ];
    // Leave items without metadata unhydrated so ctg_hydrate_items() can batch
    // resolve them. Applying the fallback here would look like a cached miss.
    return $meta === null ? $item : ctg_apply_meta($item);
}

/**
 * Merge metadata into display fields used by templates.
 */
function ctg_apply_meta(array $item): array
{
    $parsed = $item['parsed'] ?? ctg_parse_release((string)($item['name'] ?? ''), (string)($item['path'] ?? ''));
    $meta = $item['meta'] ?? null;
    if (!is_array($meta)) {
        $meta = ctg_fallback_meta((string)($parsed['title'] ?? ''), (string)($parsed['year'] ?? ''), (string)($parsed['kind'] ?? 'movie'));
    }

    $matched = !empty($meta['matched']);
    $title = $matched && !empty($meta['title']) ? (string)$meta['title'] : (string)($parsed['title'] ?? '');
    $year = ctg_year_of($meta, (string)($parsed['year'] ?? ''));

    $item['parsed'] = $parsed;
    $item['meta'] = $meta;
    $item['matched'] = $matched;
    $item['display_title'] = $title;
    $item['display_year'] = $year;
    $item['kind'] = (string)($parsed['kind'] ?? 'movie');
    $item['rating'] = ctg_rating($meta);
    $item['poster'] = $meta['poster'] ?? null;
    $item['poster_small'] = $meta['poster_small'] ?? ($meta['poster'] ?? null);
    $item['background'] = $meta['background'] ?? null;
    $item['key'] = ctg_norm_title($title . ' ' . $year);
    return $item;
}

/**
 * Hydrate a list of directory-backed items: one concurrent metadata round.
 */
function ctg_hydrate_items(array $items): array
{
    $requests = [];
    foreach ($items as $index => $item) {
        if (!isset($item['parsed'])) {
            $items[$index]['parsed'] = ctg_parse_release((string)($item['name'] ?? ''), (string)($item['path'] ?? ''));
        }
        $meta = $item['meta'] ?? null;
        $isFallback = !is_array($meta) || (empty($meta['matched']) && (($meta['source'] ?? 'none') === 'none'));
        if ($isFallback) {
            $requests[$index] = [
                'title' => (string)($items[$index]['parsed']['title'] ?? ''),
                'year' => (string)($items[$index]['parsed']['year'] ?? ''),
                'kind' => (string)($items[$index]['parsed']['kind'] ?? 'movie'),
            ];
        }
    }

    if ($requests) {
        $metas = ctg_resolve_meta_many($requests);
        foreach ($metas as $index => $meta) {
            $items[$index]['meta'] = $meta;
        }
    }

    foreach ($items as $index => $item) {
        $items[$index] = ctg_apply_meta($item);
    }
    return $items;
}

/**
 * @return array<int, array> hydrated items from a listing result (folders only)
 */
function ctg_items_from_listing(array $listing, array $collection, bool $foldersOnly = true): array
{
    $items = [];
    if (empty($listing['ok']) || empty($listing['items'])) {
        return $items;
    }
    foreach ($listing['items'] as $dirItem) {
        if ($foldersOnly && empty($dirItem['is_dir'])) {
            continue;
        }
        $items[] = ctg_item_from_dir($dirItem, $collection);
    }
    return $items;
}

/**
 * Remove duplicate films (same title + year) keeping the first (usually newest)
 * item. Useful for shelves where several encodes of one film exist.
 */
function ctg_dedupe_items(array $items): array
{
    $seen = [];
    $out = [];
    foreach ($items as $item) {
        $key = $item['key'] ?? ctg_norm_title((string)($item['display_title'] ?? '') . ' ' . (string)($item['display_year'] ?? ''));
        if ($key === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $out[] = $item;
    }
    return $out;
}

/**
 * Find the metadata episode that matches a media file's SxxExx code.
 */
function ctg_meta_episode(?array $meta, ?int $season, ?int $episode): ?array
{
    if (!$meta || empty($meta['episodes']) || $season === null || $episode === null) {
        return null;
    }
    foreach ($meta['episodes'] as $ep) {
        if ((int)$ep['season'] === $season && (int)$ep['episode'] === $episode) {
            return $ep;
        }
    }
    return null;
}
