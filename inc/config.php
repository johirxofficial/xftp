<?php
declare(strict_types=1);

/*
 * FTP File Hunter — defaults and configuration.
 *
 * Everything here is the out-of-the-box state. Values saved from the admin
 * panel are stored as JSON under data/ and merged over these defaults by
 * inc/store.php. Sources, shelves and pages are lists; settings are nested.
 */

if (!defined('CTG_BASE_URL')) {
    define('CTG_BASE_URL', rtrim((string)(getenv('CTG_BASE_URL') ?: 'https://ftp.ctgfun.com'), '/'));
}
if (!defined('CTG_CINEMETA_URL')) {
    define('CTG_CINEMETA_URL', 'https://v3-cinemeta.strem.io');
}
if (!defined('CTG_METAHUB_URL')) {
    define('CTG_METAHUB_URL', 'https://images.metahub.space');
}
if (!defined('CTG_TVMAZE_URL')) {
    define('CTG_TVMAZE_URL', 'https://api.tvmaze.com');
}
if (!defined('CTG_CACHE_DIR')) {
    define('CTG_CACHE_DIR', dirname(__DIR__) . '/cache');
}
if (!defined('CTG_DATA_DIR')) {
    define('CTG_DATA_DIR', dirname(__DIR__) . '/data');
}

if (!defined('CTG_LISTING_TTL')) define('CTG_LISTING_TTL', 600);       // 10 minutes
if (!defined('CTG_INDEX_TTL'))   define('CTG_INDEX_TTL', 900);         // 15 minutes
if (!defined('CTG_META_TTL'))    define('CTG_META_TTL', 2592000);      // 30 days
if (!defined('CTG_META_MISS_TTL')) define('CTG_META_MISS_TTL', 21600); // 6 hours

/**
 * Default file server source. Shelves point at a source by id.
 */
function ctg_default_sources(): array
{
    return [
        [
            'id' => 'ctgfun',
            'label' => 'CTG Fun archive',
            'base_url' => CTG_BASE_URL,
            'enabled' => true,
            'note' => 'Public file server used by the original site.',
        ],
    ];
}

/**
 * Curated shelves. `path` is relative to the source's base URL; `sort` sets
 * the display order and the collection number shown on the site.
 */
function ctg_default_shelves(): array
{
    return [
        [
            'id' => 'english', 'label' => 'English', 'title' => 'English cinema',
            'path' => 'English', 'kind' => 'movie', 'source' => 'ctgfun',
            'blurb' => 'New releases, studio films and independent favourites.', 'sort' => 1, 'enabled' => true,
        ],
        [
            'id' => 'hindi', 'label' => 'Hindi', 'title' => 'Hindi cinema',
            'path' => 'Indian/Hindi Movies', 'kind' => 'movie', 'source' => 'ctgfun',
            'blurb' => 'Bollywood and Hindi-language releases.', 'sort' => 2, 'enabled' => true,
        ],
        [
            'id' => 'south', 'label' => 'South Indian', 'title' => 'South Indian cinema',
            'path' => 'Indian/South Indian Movies', 'kind' => 'movie', 'source' => 'ctgfun',
            'blurb' => 'Tamil, Telugu, Malayalam, Kannada and more.', 'sort' => 3, 'enabled' => true,
        ],
        [
            'id' => 'series', 'label' => 'TV series', 'title' => 'TV series',
            'path' => 'TV_Series', 'kind' => 'series', 'source' => 'ctgfun',
            'blurb' => 'Seasons and complete runs, episode by episode.', 'sort' => 4, 'enabled' => true,
        ],
        [
            'id' => 'imdb', 'label' => 'IMDb Top', 'title' => 'IMDb Top on the server',
            'path' => 'Others/IMDB TOP MOVIES', 'kind' => 'movie', 'source' => 'ctgfun',
            'blurb' => 'Enduring favourites and modern classics.', 'sort' => 5, 'enabled' => true,
        ],
        [
            'id' => 'asian', 'label' => 'Asian', 'title' => 'Asian cinema',
            'path' => 'Others/Asian Movie', 'kind' => 'movie', 'source' => 'ctgfun',
            'blurb' => 'Films from across Asia, often with subtitles.', 'sort' => 6, 'enabled' => true,
        ],
        [
            'id' => 'european', 'label' => 'European', 'title' => 'European cinema',
            'path' => 'Others/European Movies', 'kind' => 'movie', 'source' => 'ctgfun',
            'blurb' => 'European films and festival titles.', 'sort' => 7, 'enabled' => true,
        ],
        [
            'id' => '4k', 'label' => '4K', 'title' => '4K films',
            'path' => 'Others/4K MOVIES', 'kind' => 'movie', 'source' => 'ctgfun',
            'blurb' => 'A small, sharp shelf of 2160p releases.', 'sort' => 8, 'enabled' => true,
        ],
    ];
}

/**
 * Default site settings. Saved settings are merged over this shape.
 */
function ctg_default_settings(): array
{
    return [
        'site' => [
            'name' => 'FTP File Hunter',
            'tagline' => 'films and TV on the CTG Fun shelf',
            'description' => 'Browse the CTG Fun film and TV archive with IMDb ratings, posters, backdrops and story details. Pick a title and press play.',
            'footer_blurb' => 'A calmer front door to the shelf. Find a film, check its rating, and press play.',
            'footer_note' => '',
            'contact_email' => '',
            'copyright' => '',
            'logo' => 'cue',
            'logo_image' => '',
        ],
        'appearance' => [
            'palette' => 'warm',
            'accent' => '',
            'display_font' => 'serif',
            'announcement_enabled' => false,
            'announcement_text' => '',
            'announcement_link_label' => '',
            'announcement_link_url' => '',
            'announcement_tone' => 'accent',
        ],
        'home' => [
            'featured_shelf' => '',
            'hero_path' => '',
            'hero_source' => '',
            'show_hero' => true,
            'show_continue' => true,
            'show_recent' => true,
            'show_series' => true,
            'show_shelves' => true,
            'show_top' => true,
        ],
    ];
}

/**
 * Colour palettes. Each palette supplies the full surface ramp plus a default
 * accent; the admin can override the accent with any custom colour.
 */
function ctg_palettes(): array
{
    return [
        'warm' => [
            'label' => 'Warm charcoal',
            'note' => 'The original projection-booth warmth: graphite, paper white, lamp amber.',
            'accent' => '#e3a64a',
            'vars' => [
                '--bg-deep' => '#12110f', '--bg' => '#161513', '--surface' => '#1c1a18',
                '--raised' => '#262421', '--raised-2' => '#302d29',
                '--bg-rgb' => '22 21 19', '--bg-deep-rgb' => '18 17 15', '--surface-rgb' => '28 26 24',
                '--text' => '#efe9de', '--text-2' => '#aaa398', '--muted' => '#8a847a',
                '--line' => 'rgba(239, 233, 222, 0.08)', '--line-strong' => 'rgba(239, 233, 222, 0.16)',
                '--line-bright' => 'rgba(239, 233, 222, 0.28)',
            ],
        ],
        'midnight' => [
            'label' => 'Midnight blue',
            'note' => 'Deep navy ramp with a cool projector-blue accent.',
            'accent' => '#86b7ff',
            'vars' => [
                '--bg-deep' => '#0b0f15', '--bg' => '#0f141c', '--surface' => '#141b25',
                '--raised' => '#1c2532', '--raised-2' => '#263141',
                '--bg-rgb' => '15 20 28', '--bg-deep-rgb' => '11 15 21', '--surface-rgb' => '20 27 37',
                '--text' => '#e9eef5', '--text-2' => '#9da9ba', '--muted' => '#7c8899',
                '--line' => 'rgba(233, 238, 245, 0.08)', '--line-strong' => 'rgba(233, 238, 245, 0.16)',
                '--line-bright' => 'rgba(233, 238, 245, 0.28)',
            ],
        ],
        'moss' => [
            'label' => 'Moss',
            'note' => 'Dark green ramp with a soft lime accent, easy on late-night eyes.',
            'accent' => '#a7d489',
            'vars' => [
                '--bg-deep' => '#0c110d', '--bg' => '#101611', '--surface' => '#141c16',
                '--raised' => '#1c271f', '--raised-2' => '#263429',
                '--bg-rgb' => '16 22 17', '--bg-deep-rgb' => '12 17 13', '--surface-rgb' => '20 28 22',
                '--text' => '#e9efe7', '--text-2' => '#9eab9c', '--muted' => '#7d8b7b',
                '--line' => 'rgba(233, 239, 231, 0.08)', '--line-strong' => 'rgba(233, 239, 231, 0.16)',
                '--line-bright' => 'rgba(233, 239, 231, 0.28)',
            ],
        ],
        'oxblood' => [
            'label' => 'Oxblood',
            'note' => 'Velvet-seat reds with a warm terracotta accent.',
            'accent' => '#f09a72',
            'vars' => [
                '--bg-deep' => '#120c0c', '--bg' => '#160f0f', '--surface' => '#1d1414',
                '--raised' => '#281b1a', '--raised-2' => '#342422',
                '--bg-rgb' => '22 15 15', '--bg-deep-rgb' => '18 12 12', '--surface-rgb' => '29 20 20',
                '--text' => '#f1e8e2', '--text-2' => '#b6a59e', '--muted' => '#917f79',
                '--line' => 'rgba(241, 232, 226, 0.08)', '--line-strong' => 'rgba(241, 232, 226, 0.16)',
                '--line-bright' => 'rgba(241, 232, 226, 0.28)',
            ],
        ],
        'graphite' => [
            'label' => 'Graphite',
            'note' => 'Neutral studio grey for a quieter, less warm room.',
            'accent' => '#e3a64a',
            'vars' => [
                '--bg-deep' => '#0d0e10', '--bg' => '#121316', '--surface' => '#181a1e',
                '--raised' => '#22252a', '--raised-2' => '#2c3037',
                '--bg-rgb' => '18 19 22', '--bg-deep-rgb' => '13 14 16', '--surface-rgb' => '24 26 30',
                '--text' => '#eceef1', '--text-2' => '#a5aab4', '--muted' => '#838993',
                '--line' => 'rgba(236, 238, 241, 0.08)', '--line-strong' => 'rgba(236, 238, 241, 0.16)',
                '--line-bright' => 'rgba(236, 238, 241, 0.28)',
            ],
        ],
    ];
}

/**
 * Default public pages. Body text is written in the lightweight Markdown
 * subset understood by ctg_markdown().
 */
function ctg_default_pages(): array
{
    return [
        [
            'slug' => 'about', 'title' => 'About this archive', 'type' => 'content',
            'lede' => 'A quiet front room for a large shelf of films and series.',
            'body' => "This site is a browsing layer over a public file archive. It reads the archive's folder listings, tidies up messy release names, looks up artwork and details from public film databases, and lets you press play without hunting through directories.\n\n## What you can do\n\n- Browse shelves for English, Hindi, South Indian, Asian, European, 4K films and TV series\n- Search every shelf at once from the box at the top of any page\n- Check ratings, plots, cast and episode lists before you commit to a film\n- Save titles to **My list** and pick up where you left off with **Continue watching**\n\n## How it works\n\nNothing is re-hosted here. Video files stream straight from their original source, and film details come from IMDb data via Cinemeta, MetaHub artwork and TVmaze. If a title cannot be matched, it still gets a clean typographic poster.\n\nUse the shelves, or press `/` anywhere to search.",
            'published' => true, 'show_footer' => true, 'sort' => 1,
        ],
        [
            'slug' => 'faq', 'title' => 'Questions, answered', 'type' => 'content',
            'lede' => 'Playback, subtitles, saved lists and everything people usually ask.',
            'body' => "## Why does an MKV file show a black player?\n\nBrowsers only play a limited set of codecs. MP4 files with H.264 video and AAC audio work almost everywhere; MKV files depend on your browser and the codecs inside. When playback fails, copy the stream link into VLC or download the file and open it in a desktop player.\n\n## Where are my saved titles kept?\n\nMy list, Continue watching and resume positions live in this browser's local storage. There are no accounts, so they stay on this device and clear when you clear browsing data.\n\n## How do subtitles work?\n\nIf a subtitle file sits next to the video, the player attaches it as a track. Select it from the player's captions menu.\n\n## A poster or plot looks wrong\n\nMatching is automatic, based on the title and year in the folder name. Remakes and very short titles sometimes pick the wrong record. The film still plays normally.\n\n## Can I request a missing film or series?\n\nYes. Use the **Request a title** page and leave the name of the film, series or episode you are looking for.",
            'published' => true, 'show_footer' => true, 'sort' => 2,
        ],
        [
            'slug' => 'request', 'title' => 'Request a title', 'type' => 'request',
            'lede' => 'Looking for something that is not on the shelves? Leave a note for the librarian.',
            'body' => "Tell us what you would like to watch. Requests are collected here and reviewed from time to time, so there is no need to send the same title twice.\n\nA year, season or quality helps narrow things down: *\"A Separation (2011)\"* is easier to find than *\"that Iranian film\"*.",
            'published' => true, 'show_footer' => true, 'sort' => 3,
        ],
        [
            'slug' => 'privacy', 'title' => 'Privacy', 'type' => 'content',
            'lede' => 'What this site stores, and what it does not.',
            'body' => "## On your device\n\nMy list, Continue watching and resume positions are stored in your browser's local storage. They are not sent to this server. Clearing site data removes them.\n\n## On the server\n\nThere are no user accounts on the public site. If you send a title request, the title, note, contact detail you choose to provide and a one-way hash of your IP address are stored so the request can be reviewed and abuse limited.\n\n## Third parties\n\nFilm details and artwork are loaded from public metadata services (Cinemeta, MetaHub, TVmaze) and typefaces from Google Fonts. Video files are streamed from the file source shown in the footer. Those services receive your IP address as part of any normal web request.",
            'published' => true, 'show_footer' => true, 'sort' => 4,
        ],
        [
            'slug' => 'terms', 'title' => 'Terms of use', 'type' => 'content',
            'lede' => 'The short version: be reasonable, and know where the files come from.',
            'body' => "This site is a browsing and discovery interface. It does not host, upload or store video files. Files are streamed directly from third-party file sources that are linked in the footer.\n\n- The site is provided as-is, without warranties about availability or accuracy.\n- Film metadata and artwork belong to their respective owners and are shown for identification and reference.\n- You are responsible for making sure your use of any file complies with the laws that apply where you live.\n- Shelves, appearance and content may change or disappear at any time.",
            'published' => true, 'show_footer' => true, 'sort' => 5,
        ],
        [
            'slug' => 'dmca', 'title' => 'Copyright and takedowns', 'type' => 'content',
            'lede' => 'How to raise a concern about material reached through this site.',
            'body' => "This site does not store any film or series files. It only displays folder listings and metadata from third-party sources.\n\nIf you believe material you own is being made available through a linked source, please contact the operator of that source directly. If you have a concern about how something is listed or described on these pages, send a note through the **Request a title** page or use the contact address shown in the footer, and it will be reviewed promptly.",
            'published' => true, 'show_footer' => true, 'sort' => 6,
        ],
    ];
}

function ctg_video_extensions(): array
{
    return ['mp4', 'mkv', 'webm', 'm4v', 'mov', 'avi', 'ts', 'm2ts', 'ogv'];
}

function ctg_subtitle_extensions(): array
{
    return ['srt', 'vtt'];
}
