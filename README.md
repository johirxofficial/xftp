# FTP File Hunter — CTG Fun archive

A PHP/XAMPP movie and TV browsing site built on top of public Apache-style file servers
(the default one is the CTG Fun archive, `https://ftp.ctgfun.com`). It keeps the original FTP
browsing, live search, sorting and in-browser playback, and adds artwork, ratings, summaries,
cast, episode lists, subtitles, resume playback, a watchlist, "Continue watching", public
pages, a title request form and a full admin panel — all without API keys or a database.

## Run it

1. Start Apache from the XAMPP Control Panel.
2. Open <http://localhost/ctgfun/> — the public site needs no login.
3. Open <http://localhost/ctgfun/admin/> to set up the administrator on first run and manage
   the site.

Requirements: PHP 8.0+ with `curl`, `json`, `mbstring` and `openssl`; no Composer, no build
step. The `cache/` and `data/` directories must be writable by Apache (they already are in a
default XAMPP install; the app creates `data/.htaccess` and `cache/.htaccess` if missing).

## Admin panel

The public home page stays public. Only `admin/` asks for a login.

- **First run:** when no account exists, `admin/` sends you to `admin/setup.php`. Pick a
  username and a password of at least 10 characters; the account is stored as a one-way hash
  in `data/users.json`. The setup screen closes permanently as soon as the account exists.
  Nothing ships with a default username or password.
- **Sign in / out:** `admin/login.php`; sign-out is a POST button in the sidebar (CSRF
  protected, and the session is destroyed). Sessions are `HttpOnly`, `SameSite=Lax`,
  `Secure` on HTTPS, use strict mode, regenerate the ID on login and expire after 12 idle
  hours. Sessions are tied to the username and browser user agent, so changing either signs
  other sessions out.
- **Login throttling:** 6 failed attempts per client in 15 minutes trigger a temporary lock
  with a "try again in N minutes" message.

| Admin page | What it manages |
| --- | --- |
| **Dashboard** (`admin/`) | Counts, per-source root listing health (cached or fresh via "Check sources now"), what the public site currently shows, latest requests |
| **Sources** (`admin/sources.php`) | The file servers shelves read from: label, id, base URL, note, enabled, per-source listing check, add/edit/delete/toggle |
| **Shelves** (`admin/shelves.php`) | The browsable collections: label, title, folder path, source, film/series kind, blurb, order (up/down or numeric), enabled, add/edit/delete |
| **Pages** (`admin/pages.php`) | Public pages (About, FAQ, Privacy, Terms, DMCA and any new ones): title, slug, type (content or request form), lede, Markdown body, published, footer link, order |
| **Requests** (`admin/requests.php`) | The inbox for the public title request form: filter all/new/done, mark new/done, delete, clear done |
| **Appearance** (`admin/appearance.php`) | Site name/tagline/description/footer copy/contact email/copyright/logo, colour palette + custom accent + display typeface, announcement bar, home page sections, featured shelf and hero override |
| **Cache** (`admin/cache.php`) | Sizes of each cache group and safe one-click clearing (everything or one group) |
| **Account** (`admin/account.php`) | Change the admin username and/or password (current password required) |

Every admin change is saved with an atomic JSON write and answered with a redirect + flash
message (POST–redirect–GET). All POST forms carry a CSRF token; a missing or stale token gets
a 403 page.

### Sources and shelves

- A **source** is any web server that shows Apache/nginx style "Index of …" folder listings.
  Add as many as you like (mirrors, other archives). Disabling a source hides its shelves and
  stops the site from contacting it; deleting a source requires moving its shelves first and
  the last remaining source cannot be deleted.
- A **shelf** (internally a *collection*) is a label, a display title, a folder **path**
  relative to its source's base URL (for example `English` or `Indian/Hindi Movies`) and the
  source it lives on. Its `id` is used in links (`browse.php?c=english`) and never changes
  once created.
- Public URLs carry the source when it is not the first enabled one:
  `title.php?path=…&src=<source>`, `watch.php?file=…&for=…&src=<source>`,
  `subtitle.php?path=…&src=<source>`. Unknown or disabled `src` values return 404. Listing
  caches, the search index, My list keys, resume keys and "Continue watching" keys are all
  scoped per source, so two sources with the same folder names never collide.
- Resolution order for a public request: explicit `src` (must be enabled) → the shelf that
  owns the path → the first enabled source.

### Appearance

- Five palettes (`warm`, `midnight`, `moss`, `oxblood`, `graphite`), each a full surface ramp
  with its own accent, plus an optional custom accent hex. Accent ink switches between dark
  and light automatically by luminance.
- Display typeface: Instrument Serif (default) or Instrument Sans for headings.
- Announcement bar: on/off, text, optional link label + URL (http(s) or a relative path),
  accent or quiet tone; shown on every public page.
- Home page switches: Hero, Continue watching, Recently added, New series, Browse the shelves,
  Top shelf. Featured shelf (automatic, or any shelf), plus an optional hero override (folder
  path inside a chosen source).

### Public pages and requests

`pages.php?slug=<slug>` renders any published page. Bodies use a small, safe Markdown subset
(headings, paragraphs, bold/italic/del, inline code, fenced code, links to http(s)/mailto/
relative targets, bullet and numbered lists, blockquotes, horizontal rules); raw HTML is
escaped. Default pages seeded when `data/pages.json` is missing: `about`, `faq`, `request`
(type `request`), `privacy`, `terms`, `dmca`.

A page with type `request` renders the title request form beside its body. The form is
honeypot-protected, CSRF-checked, validates the title (2–160 characters), optional note and
contact, allows 5 submissions per hour per client, and stores only a one-way hash of the
client IP. New entries appear in **Admin → Requests**.

## Public pages

| Page | What it does |
| --- | --- |
| `index.php` | Hero pick, Continue watching, new arrivals, series, shelf index and Top shelf — each switchable in admin |
| `browse.php?c=<shelf>` | Shelf browser with in-shelf search, Recently added / A–Z / Z–A sorting and pagination (18 per page) |
| `title.php?path=<folder>[&src=<id>]` | Film or series detail: artwork, rating, synopsis, cast, credits, file/episode list |
| `watch.php?file=<file>&for=<folder>[&src=<id>]` | Player with resume prompt, subtitle track, episode playlist and browser-support notice |
| `search.php?q=<query>` | Instant search-as-you-type across every visible shelf, with live header suggestions |
| `my-list.php` | Saved titles (stored in the browser, no account) |
| `pages.php?slug=<slug>` | Public pages and the title request form |
| `api/suggest.php?q=<query>` | JSON suggestions for the header search box |
| `subtitle.php?path=<file>[&src=<id>]` | Same-origin proxy that converts `.srt` subtitles to WebVTT |

The header search box shows suggestions as you type; arrow keys, Enter and Escape work, and
`/` focuses the box from anywhere.

## Metadata and artwork

- **Titles, ratings, plots, cast, genres, release years:** IMDb data via Cinemeta
  (`https://v3-cinemeta.strem.io`), matched from the release-name folder (title + year +
  movie/series kind).
- **Posters, backdrops and logos:** MetaHub (`https://images.metahub.space`), keyed by IMDb id.
- **Series fallback:** TVmaze (`https://api.tvmaze.com`) for shows Cinemeta does not know,
  upgraded to Cinemeta when an IMDb id is available.
- Items that cannot be matched keep a typographic poster built from the title, so every card
  still looks deliberate.

## Caching

All upstream calls go through a file cache in `cache/` (denied from the web by
`cache/.htaccess`):

- listings: 10 minutes
- search index: 15 minutes
- metadata hits: 30 days
- metadata misses: 6 hours (so a temporarily unavailable upstream does not stick)
- subtitles: 7 days

Stale cache entries are served if the upstream is unreachable. Request coalescing
(`curl_multi`) resolves metadata in parallel, which keeps cold pages reasonably fast.
Clear individual groups or everything from **Admin → Cache**; the `.htaccess` guard is kept.

## Streaming and subtitles

- Video and subtitle files are played directly from the source's base URL; the browser needs
  cross-origin access, which the default file server provides.
- `.mp4` (H.264/AAC) plays in every modern browser. `.mkv` depends on the browser and codec;
  the player warns when a file or codec cannot be decoded.
- `.srt` subtitles are converted to WebVTT by `subtitle.php` and attached as `<track>` elements
  when a subtitle file sits next to the video.
- Playback position, My list and Continue watching live in `localStorage`
  (`ctg.mylist.v1`, `ctg.continue.v1`, `ctg.progress.<sha1>`), so they are per-browser and
  are not synced between devices.

## Project layout

```
ctgfun/
├── index.php, browse.php, title.php, watch.php, search.php, my-list.php
├── subtitle.php, pages.php, api/suggest.php
├── admin/
│   ├── inc/layout.php   admin chrome, nav, flashes, auth screens (deny-all .htaccess)
│   ├── index.php        dashboard         ├── appearance.php  identity, palette, home
│   ├── setup.php        first-run setup   ├── pages.php       public pages editor
│   ├── login.php        sign in           ├── requests.php    request inbox
│   ├── logout.php       POST sign out     ├── cache.php       cache stats + clear
│   ├── sources.php      file servers      └── account.php     username + password
│   └── shelves.php      collections
├── inc/
│   ├── config.php      defaults: sources, shelves, settings, palettes, pages, TTLs
│   ├── bootstrap.php   includes + error settings
│   ├── store.php       JSON storage, settings/sources/shelves/pages/requests, theme helpers
│   ├── auth.php        sessions, CSRF, flash, admin account, throttling
│   ├── markdown.php    safe Markdown subset for public pages
│   ├── cache.php       file cache helpers
│   ├── http.php        curl single + parallel requests
│   ├── library.php     listing parsing, release-name parsing, search index (multi-source)
│   ├── meta.php        Cinemeta / MetaHub / TVmaze resolution + item building
│   ├── ui.php          icons, cards, notices, pagination
│   ├── header.php      <head>, announcement bar, header, search, mobile nav
│   └── footer.php      footer, scripts
├── assets/css/app.css  public design system (no framework)
├── assets/css/admin.css admin additions, loaded only by admin pages
├── assets/js/app.js    suggestions, bookmarks, continue watching, player
├── data/               JSON state written by the admin (deny-all .htaccess) — starts empty
├── cache/              file cache (deny-all .htaccess)
└── index - backup Copy.php   original single-file version, untouched and blocked from the web
```

## Data files and security notes

State lives as JSON in `data/`, which is blocked from the web (`data/.htaccess`, also
auto-created on first write). Missing or unreadable files fall back to the defaults in
`inc/config.php`, so the public site keeps working even before any admin change.

| File | Contents |
| --- | --- |
| `settings.json` | Site identity, appearance, announcement bar, home page settings |
| `sources.json` | File server sources |
| `shelves.json` | Shelves and their order |
| `pages.json` | Public pages (content and request-form pages) |
| `requests.json` | Title requests from visitors (capped at 500) |
| `users.json` | Administrator username and `password_hash()` hash |
| `throttle.json` | Recent failed-login timestamps (self-pruning) |

- `inc/`, `data/`, `cache/` and `admin/inc/` are all denied from the web via `.htaccess`.
- `admin/` sends `X-Robots-Tag: noindex, nofollow` and a robots meta tag.
- All output is escaped with `e()`; Markdown bodies escape raw HTML; redirects and links from
  settings are validated (`http(s)`, `mailto:` or relative paths only); shelf paths reject
  `..`, backslashes and leading slashes.
- The backup file `index - backup Copy.php` is untouched and blocked from the web by a
  `FilesMatch "(?i)backup"` rule in the root `.htaccess`.

## Design notes

The visual language is a late-night repertory-cinema ledger: warm charcoal surfaces, one amber
accent, Instrument Serif headlines over Instrument Sans UI text and IBM Plex Mono metadata,
and a reel-change cue mark (ring with an off-centre dot) used as the brand and section marker.
The admin reuses the same tokens so the palette chosen in Appearance also styles the panel.
Motion is limited to short ease transitions and a poster zoom on hover, with
`prefers-reduced-motion` respected. Icons are inline SVGs from a single `ctg_icon()` helper.
The design follows the principles in [heydamir/unslop](https://github.com/heydamir/unslop):
no gradient soup, glassmorphism, emoji icons, looping decoration or inflated marketing copy.

## Configuration

Defaults live in `inc/config.php`. Environment variables or constants can override:

- `CTG_BASE_URL` (env) — default source base URL (default `https://ftp.ctgfun.com`)
- `CTG_CACHE_DIR` / `CTG_DATA_DIR` (constants) — cache and data directories
- `CTG_LISTING_TTL`, `CTG_INDEX_TTL`, `CTG_META_TTL`, `CTG_META_MISS_TTL` — cache lifetimes

Sources, shelves, pages and settings are normally managed from the admin panel instead.

## Known limits

- Everything depends on the configured file sources and the public metadata services staying
  reachable; when they are down the site shows a notice or falls back to cached data.
- Any source must speak directory listings and allow cross-origin playback/subtitles for
  in-browser streaming; otherwise copy the stream link into VLC.
- MKV/HEVC/AC-3 playback depends on the browser; use a desktop browser or VLC for those files.
- No public user accounts, so lists and progress do not follow you to another browser.
- Metadata matching is heuristic (title + year); ambiguous remakes may show the wrong poster.
- One administrator account; there are no roles or multiple admin users.

## Credits

- Design principles: Damir Sokolovsky ([@heydamir](https://github.com/heydamir), unslop, CC BY 4.0).
- Metadata: IMDb data via [Cinemeta](https://v3-cinemeta.strem.io) and [MetaHub](https://images.metahub.space); series data from [TVmaze](https://www.tvmaze.com).
- Typefaces: Instrument Serif, Instrument Sans and IBM Plex Mono via Google Fonts (SIL Open Font License).
