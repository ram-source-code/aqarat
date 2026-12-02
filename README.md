# عەقارات · Aqarat — Kurdistan real estate

A property marketplace for **Kurdistan** in plain **PHP 8.1+, HTML, CSS and vanilla JS**:
**SQLite (WAL mode)**, a **GD pipeline that converts every upload to WebP**, an **installable PWA**,
and **Web Push notifications** from real-estate offices (نوسینگە) to the people who follow them.

**Only real-estate offices post listings, and only after the admin activates them.** Everyone else browses, saves,
follows offices and contacts them.

**New office accounts — two modes** (*Admin → Offices → New office accounts*):
- **Only I create them** (default — for the start, when you visit every office). Public sign-up makes customer
  accounts only and tells offices you will visit them. During the visit tap **New office**: office name, owner, phone,
  optional email, plan and amount, *I visited this office*. It is active at once; you get a **temporary password** to
  read out, or **Send on WhatsApp**. The office signs in with its **phone number** and must choose its own password
  first. Forgot it? **New password** on the office's row makes a new temporary one.
- **Sign-up with a waiting list** (the default). Offices register themselves and land on the **waiting list**. Every
  office is still opened by you, but they do the setup while they wait.
  - **What the office sees:** a short checklist (phone or WhatsApp, city, logo, a few words about the office, a first
    listing), with every item one tap away. They can **prepare up to 20 listings**, which stay hidden and show
    "Prepared". A WhatsApp button reaches you.
  - **What you see:** a push notification and a red count. Each waiting office's row shows how ready it is
    ("3 of 5 ready · missing: logo"), when it signed up, its prepared listings (one tap to review them), and
    WhatsApp. Prepared listings never clutter your review queue.
  - **When they pay:** pick the plan and tap **Activate**. Everything they prepared goes live at that moment, and
    their phone gets an "approved" notification. Then **Send on WhatsApp** as usual.
  - **Sign in as this office:** finish or fix anything for them. A banner on every page shows whose account you are
    in, with one tap **Back to admin**. Their password, two-step login and the admin area are blocked meanwhile, and
    both steps are written to the admin log.

Either way: renewing early adds to the current end date; offices ending within 7 days are listed first with
**Remind on WhatsApp**; when a plan ends the office can't post or notify followers until you activate it again (its
listings stay up); **Deactivate** stops an office at once. *I visited this office* (or **Verify**) shows
"Verified — visited in person on <date>" on the office page and its listings.

**Featured listings (paid extra):** in *Admin → Listings* feature a listing for 7/14/30 days (or until you stop it)
and optionally log the amount; featuring again extends it, and the daily job ends it when the time is up.

The admin's WhatsApp number comes from the admin's phone in *Profile* (or set `admin_whatsapp` in `data/config.local.php`).
No frameworks, no Composer, no build step.

Languages: **کوردی (Sorani, default)**, العربية and English — RTL/LTR handled automatically.

## Highlights

| For people | For real-estate offices (نوسینگە) | For the site admin |
|---|---|---|
| Search by city, type, price (USD or IQD), rooms, area, **tapo / title-deed** type | Office page with logo, about, phone, WhatsApp, verified badge | Moderation queue (approve / reject / feature) |
| **Map view** with price pins (Leaflet + OpenStreetMap, self-hosted JS) | Publish listings with drag-and-drop photos and a **map pin picker** | Verify offices, manage users and cities (Kurdish/Arabic/English names) |
| Quick-filter chips, list/map toggle, recently viewed | **Notify followers** with a push notification (5/day limit) | **Broadcast** to everyone who enabled announcements |
| **Follow an office with one tap — no account needed** | Followers are notified automatically when a listing goes live | Notification log with delivery counts |
| WhatsApp & call buttons, sticky contact bar on mobile | Enquiries inbox | Database mode / stats overview |
| Install as an app, works offline for pages already visited | Photos are **watermarked with the office logo** automatically | **Reports** queue + automatic **duplicate-photo detection** |
| **Saved-search alerts**: "notify me" for any filter combination | Upload **videos** recorded on the phone (MP4/WebM/MOV) | |
| Report a listing (sold, wrong price, fake, duplicate…) | | |

## Install (fully automatic)

1. Upload the folder to your hosting, e.g. `public_html/aqarat/` → `https://example.com/aqarat/`.
   `index.php` in that folder is the entry point; any folder name (or the domain root) works.
2. Open the address in your browser. That's it — the app sets itself up:
   - creates the SQLite database (WAL mode) and the push-notification keys **with random file names**,
     and writes them to `data/config.local.php` (no environment variables or SSH needed);
   - recreates any `.htaccess` protection file your FTP client may have skipped;
   - redirects every page to a guided **installer** that checks the server (with plain-language fixes for
     cPanel), asks for language, dinar rate and the admin account, and can **load demo data** with one tick.
3. When the installer finishes you are logged in as admin. The installer disables itself permanently.

If `data/` or `uploads/` are not writable, the first page tells you exactly which permission to set (755).
Command-line alternative: `php bin/seed.php [--demo]` (admin from `ADMIN_EMAIL` / `ADMIN_PASSWORD`).

### Local testing with XAMPP (Windows / macOS / Linux)
1. Install [XAMPP](https://www.apachefriends.org) with **PHP 8.1 or newer** and start **Apache** in the XAMPP Control Panel
   (MySQL is not needed — the app uses SQLite).
2. Copy the project folder to `C:\xampp\htdocs\aqarat` (Windows) or `/Applications/XAMPP/htdocs/aqarat` (macOS).
   Make sure the hidden `.htaccess` files are copied too (the app recreates missing ones automatically).
3. Open **http://localhost/aqarat/** — the installer appears. Tick *Add demo data* to get offices and listings.
   If a PHP extension is missing, the installer shows the exact `php.ini` path and the line to change
   (XAMPP ships with GD, SQLite, cURL, OpenSSL, fileinfo and mbstring enabled).
4. Optional, for phone videos: in `php.ini` set `upload_max_filesize = 64M` and `post_max_size = 160M`, then
   Stop/Start Apache.

Notes for local testing:
- `http://localhost` counts as a secure origin, so the **PWA, service worker and push notifications work locally**
  in Chrome/Edge/Firefox on the same computer. A phone opening `http://192.168.x.x/aqarat` is *not* a secure
  origin: browsing works, but install/push need HTTPS (use XAMPP's `https://` with a trusted certificate, or test
  push on the desktop browser).
- Windows XAMPP usually has no CA bundle for PHP's cURL; the app uses its bundled Mozilla list
  (`app/certs/cacert.pem`) automatically, and a bundled `openssl.cnf` so push keys can be generated.
- macOS XAMPP: if the first page says `data` is not writable, run `chmod -R 777 data uploads` in the app folder.
- Tested with Apache 2.4 + mod_php using XAMPP's defaults (`AllowOverride All`, mod_rewrite, mod_headers):
  routing, folder protection, upload sandboxing, compression, caching and video range requests all work.

**Apache / cPanel:** the included `.htaccess` files route requests to `index.php` and block access to
`app/`, `data/`, `bin/`, `tests/`, `deploy/`, `*.md` and `*.sqlite`. `uploads/` never executes code.
**nginx:** see `deploy/nginx.conf`. Recommended PHP settings: `deploy/php.ini`.

**HTTPS is required** for the PWA and push notifications (browsers only allow them on secure origins
and on `localhost`).

## Push notifications (Web Push)
- Pure PHP implementation of **VAPID (ES256 JWT)** and **RFC 8291 aes128gcm** payload encryption using
  `openssl` and `curl` — no Composer packages. Keys are generated on first use in `data/vapid.json`
  (outside the web root). Back this file up. If it does change, each device re-subscribes with the new key the
  next time it opens the site and keeps what it followed (`/push/renew`).
- People tap **Follow** on an office; the browser asks for permission and the device subscription is
  stored (no account needed). The **Notifications** page lets them manage follows and announcements, turn on
  **Every new listing**, and **send themselves a test notification**, which reports what the push service answered.
- **Who hears what:**
  - **New listing** (when it goes live, so after approval if approval is on): the office's followers, plus every
    device whose saved search matches. "Every new listing" is a saved search with no filters.
  - **Price cut:** the office's followers, people who saved the listing, and matching saved searches. One alert
    per listing per 3 days. Changing only the price doesn't send a listing back to review; when a cut does go
    through review, the alert is sent on approval.
  - **Announcements:** only what the site team broadcasts.
- Only real push-service hosts (FCM, Mozilla, Apple, WNS) are accepted as endpoints (SSRF protection).
  Expired subscriptions (404/410) are removed automatically, as are devices rejected three times in a row (400/401/403,
  e.g. an old key). Failed sends write the push service's answer to the PHP error log.
- iPhone/iPad: notifications work when the site is **added to the Home Screen** (iOS 16.4+); the site
  shows this hint automatically.

## Design, motion & performance (2026)
**Look:** made for this subject, not a template. Type is **Noto Kufi Arabic** (geometric Kufic, the script of the
region's decorative brickwork) for the interface and headings, and **Noto Naskh Arabic** (the book hand) for
descriptions and long text; both cover Kurdish, Arabic and English. Colours come from the place: Zagros pine
`#1f5641`, saffron `#e9a92b` (used only for featured items and the active city), madder red `#b4322a` for price drops
and errors, on gypsum `#f6f6f3`. The home page opens with the question *"Which city is your next home in?"* and
the city names set large; listings are photo-first with the price in heavy Kufi; sections are divided by rules
instead of boxes. Motion only answers what a person does (page changes, the save heart, menus).
**Drawn, not generated:** the Erbil skyline (the Citadel's ring of house façades, the Grand Gate and ramp, the
Mudhafaria minaret, the Zagros line, new blocks and a crane), a Kurdish kilim band above the footer, and small
sketches for "how it works", empty states and the error page are drawn with a hand-drawn pen
(`bin/art/pen.php`: double, slightly disagreeing strokes, overshoot and uneven hatching). Change a drawing in
`bin/build-art.php` and run `php bin/build-art.php`; the output is plain SVG whose ink follows the theme colour.
**Kurdish through and through:**
- **The hero** shows Erbil as it is:
  - the Citadel as a high oval tell, crowned by its ring of house fronts, with the South Gate's towers and its ramp;
  - the Mudhafaria minaret;
  - the Kurdistan sun rising over the Citadel, with its 21 rays.
- **In front stands a Kurdish man in traditional dress:**
  - a fringed جامانە wound as a turban;
  - a کەوا over a wide پشتێن;
  - full شەڕواڵ gathered at the ankles;
  - woven کڵاش on his feet.

  He has his hand on his heart in the Kurdish welcome, and a house key in the other hand, under the words "بەخێربێن بۆ ماڵەوە".
- **Hand-painted, not just drawn:** under the ink lies a watercolour layer, painted at build time by `bin/paint-hero.php` (GD, seeded, no libraries).
  - Washes are laid in multiply in two passes, with wandering edges, a darker rim and a slight offset from the ink.
  - Foreground shapes are lifted out first, so their colours stay clean.
  - Graded skies, a soft glow round the sun, and fine grain where the paper took paint.
  - Earthy colours, with saffron as the one bright accent.
  - It is saved as transparent WebP: 1800×450, about 62 KB light and 34 KB dark.
  - It sits inside the SVG, so it scales and crops exactly with the lines; a second copy is clipped to the man.
  - No JavaScript, so nothing delays the first paint.
- **Kilim motifs run through every page:** a woven ribbon under the header, a gul medallion before section headings (`assets/img/gul.svg`, `ribbon.svg`), and the kilim band above the footer.
- **The palette follows the flag:** pine green, gypsum white, madder red and saffron sun.
**Demo photos are sketches too:** `--demo` (and the installer's demo option) draws every listing photo as an
ink-and-watercolour sketch with GD alone (`app/sketch.php`, scenes in `app/sketch_scenes.php`), in real perspective
and true to how property here looks: stone-clad villas with a columned porch, iron gate and rooftop water tanks,
solar heater and dish; flat-roofed houses behind a yard wall with the generator cable coming in; gated tower
compounds; shop rows with roller shutters and split-AC units; plots with survey stakes and concrete frames rising
next door; a villa's garden with its swimming pool; and rooms (living room with a kilim rug, kitchen, shop and
office interiors). About 0.3 s a photo.
Demo offices get hand-drawn logos too: a ring stamp in one of five colours with one of five emblems (arched doorway
with a key, flat-roofed house with its water tank, the Citadel, a house under the mountains, a minaret).
A listing without photos shows the drawn house with its sale board instead of an image icon.
- **Instant navigation:** Speculation Rules prefetch likely next pages on hover/touch and prerender listing,
  office and city pages (prerenders never inflate view counts — the page reports the view only when shown).
- **Smooth page changes:** cross-document **View Transitions**; the card photo morphs into the listing hero and
  back. Everything respects `prefers-reduced-motion`.
- **No layout shift:** `font-size-adjust: from-font`, reserved image sizes, `rel=expect` render blocking until
  `<main>` is parsed, and the photo's **dominant colour** (computed at upload) as an instant placeholder.
- **Less work:** `content-visibility: auto` with intrinsic sizes for off-screen sections, brotli/gzip and
  1-year immutable caching for hashed assets.
- **Phone-first:** swipeable scroll-snap photo strip, bottom-sheet filters with a live "Show N results" count,
  app-style bottom navigation, sticky WhatsApp/call bar, smooth `<details>`.
- Measured on a throttled mid-range phone (4× CPU, 9 Mbps/80 ms): **LCP ≈ 1.0 s, CLS 0.000** on home,
  search and listing pages.

## iPhone & iPad
- **iPhone:** 16 px form fields (no Safari focus-zoom), notch/Dynamic-Island safe areas in landscape and in the
  installed app, hover effects only for real pointers (no "sticky hover" after a tap), fixed bars hide while the
  keyboard is open, native swipe-back is not doubled by our page transition, launch screens for current iPhones.
- **Installed app (Home Screen):** a back button appears in the header (standalone apps have no browser chrome).
- **Push on iOS:** Apple only allows web push for Home-Screen apps (iOS 16.4+). Tapping Follow / Alert me in
  Safari opens a 3-step "Add to Home Screen" guide instead of failing.
- **iPad / tablets:** header navigation instead of the phone tab bar, 3-column listing grid, sheet filters in
  portrait and a filter sidebar in landscape, two-column listing page with a sticky contact card from 860 px,
  grid gallery (the swipe strip is phone-only), and the app may rotate freely (`orientation: any`).

## Icons
All icons are **self-hosted SVG**: [Lucide](https://lucide.dev) (ISC) plus the WhatsApp/Telegram marks from
Simple Icons (CC0). The source SVGs of the icons in use live in `bin/icon-pack/` (not web-served);
`php bin/build-icons.php` builds the inline sprite (`app/views/partials/icons.php`, ~16 KB) and the few CSS mask
icons (`assets/icons/`). To add an icon, download its SVG from lucide.dev into `bin/icon-pack/lucide/`, add it to
the list in the script and run it. No icon fonts, no emoji or text glyphs as icons.

## Self-contained by design
Everything is served from your own folder: **fonts are self-hosted** (Noto Kufi Arabic and Noto Naskh
Arabic, both covering Kurdish, Arabic and Latin — SIL Open Font License, see `assets/fonts/`), Leaflet and markercluster are vendored in
`assets/vendor/`, videos and photos live in `uploads/`. The Content-Security-Policy only allows `'self'`.

The **one exception is map tiles** (the map background images). Self-hosting street-level tiles for
Kurdistan would take hundreds of MB and the OpenStreetMap tile policy forbids bulk downloads, so tiles come
from `tile.openstreetmap.org` by default. Set `AQARAT_TILE_URL` to your own tile server, or to an empty string
to switch maps off completely (list view, listing pages and forms keep working; the CSP then allows nothing
external at all).

## Saved searches, reports and duplicates
- **Saved-search alerts:** on any results page, "Alert me" stores the current filters for this device
  (up to 10). When a listing is published, every matching device gets one push — devices that already got the
  office-follower push for the same listing are skipped. Managed from the Notifications page.
- **Reports:** visitors can report a listing (sold, wrong price, fake, duplicate, wrong location, offensive,
  other). One report per IP per listing, 5 per hour. Admins keep or unpublish from *Admin → Reports*.
- **Duplicate detection:** every photo gets a 64-bit perceptual hash (dHash, computed with GD on the
  original before watermarking). A new photo within Hamming distance 4 of a photo on another listing — even
  resized or re-compressed — or a listing with the same location, type and price (±5 %) is flagged for the
  admin.

## Videos
MP4, WebM or MOV (as recorded by phones), up to 2 per listing and 60 MB each. Files are validated by MIME
type **and** container magic bytes, stored under random names and streamed by your web server (Apache/nginx
handle the range requests video players need). No ffmpeg or transcoding required. Raise
`upload_max_filesize` / `post_max_size` as in `deploy/php.ini`.

## SEO and sharing
Readable listing URLs (`/property/123-خانووی-٤-ژوور-لە-عەنکاوە`, old links 301-redirect), canonical and
`hreflang` tags (`?lang=ckb|ar|en`), `RealEstateListing` JSON-LD, Open Graph/Twitter tags, city landing pages
(`/city/erbil`), `sitemap.xml`, and an auto-generated **1200×630 share image** per listing (photo, price,
rooms, area, office logo) so links look good in WhatsApp, Telegram and Facebook.
For a sub-folder install, add `Sitemap: https://example.com/aqarat/sitemap.xml` to the robots.txt at your
domain root (crawlers only read robots.txt there). Set `AQARAT_APP_URL` so shared links use your real domain.

## For offices: stats, fresh listings, price drops
- **Stats.** *My listings* shows the last 30 days: views, WhatsApp taps, calls and enquiries, plus contacts per
  listing. Each visitor counts once per listing; the office's own taps never count. Stored as one small row per
  listing per day (`property_stats`).
- **Still available?** A listing not edited or confirmed for 45 days is flagged: the office gets a push
  notification and a panel with one-tap **Still available** / **Sold** (and **All still available**). Without an
  answer within 7 more days it is hidden (status *expired*, never deleted); one tap brings it back. Editing a
  listing counts as confirming it.
- **Price drops.** Lowering a price shows a *Price dropped N%* badge and the old price for 30 days, and sends one
  push to people who saved the listing or whose saved search matches (not again for small cuts within 3 days).

## Example listings (so a new site is never empty)
*Admin → Overview → Example listings → Add example listings* adds 4 example offices and 23 listings in Erbil,
Sulaymaniyah, Halabja, Duhok and Zakho. They use real communities and neighbourhoods (Dream City, Italian Village,
Empire, Qaiwan City, Bakrajo, Kaziwa, German Village, Malta…) with sizes and asking prices taken from public
listings in late 2026: sale in dollars (Dream City house $530k, Italian Village $255k, Qaiwan City $200k, Malta
$185k), rent mostly in dinar (Ankawa flat 900,000, Sarchinar 750,000, Duhok 550,000 a month).
- **Marked everywhere:** a “نموونە / Example” badge on cards and listing pages, and a note on the listing and office page.
- **Nothing to call:** no phone, WhatsApp or enquiry form; the accounts have random passwords nobody knows and
  `@example.invalid` emails. They are never “verified” and stay out of the sitemap.
- **Batches:** each tap adds as many as fit in ~18 seconds (photos are painted on the server); if some are left,
  the button says *Add the remaining N*.
- **Remove all example listings** deletes the example offices, listings, photos and logos in one tap. Real offices
  are never touched. The web installer's “Add demo data” option now adds the same flagged examples.
- `bin/seed.php --demo` (local testing) still makes ordinary demo offices with the password `demo-password`.

## Places: main cities, towns, neighbourhoods
**Type it the way you'd say it.** The keyword box understands property types, sale or rent, and places in
Kurdish, Arabic and English, including common spellings (Hawler, Slemani, Dohuk, الفيلا, للإيجار), and turns them into
filters:
- "villa erbil" → Villas in all of Erbil;
- "شوقە بۆ کرێ لە سلێمانی" → Apartments for rent in Sulaymaniyah.

Words that aren't filters stay as a text search ("Dream City"). See `smart_query()` in `app/models.php`.

Places come in three levels, the way people here think of them:
- **Main cities:** Erbil, Sulaymaniyah, Duhok, Halabja and Kirkuk.
- **Towns:** each belongs to one main city. For example, Soran, Koya and Shaqlawa belong to Erbil; Ranya, Kalar and Chamchamal to Sulaymaniyah; Zakho, Akre and Amedi to Duhok.
- **Neighbourhoods** within each place (below).

The list is in `KURDISTAN_CITIES` (`app/models.php`), and *Admin → Cities* adds more, with "Belongs to" for a town.

**How people pick a place:**
- One picker everywhere, grouped by main city:
  - in search, each group offers **All of Erbil** (the city and its towns), **Erbil city**, then the towns, with live listing counts;
  - in the listing and office forms, it offers the city itself and its towns.
- On the results page, the main cities are one-tap chips. Tapping one shows the city itself and its towns that have listings; a chip with × steps back.
- A main city's page (`/city/erbil`), the home page counts and the offices filter all include its towns.

Old links that put a town in `city=` still mean just that town.

## Caching on phones (browser and installed app)
Files that don't change are kept on the phone, and updates are picked up exactly once.
- **Versioned files.** Everything under `assets/` is loaded with `?v=<first 8 characters of its content's md5>` and
  served `max-age=1 year, immutable`.
  - Files linked from PHP get the version from `asset()`.
  - Files loaded by the CSS (fonts, icons, kilim ornaments) get the same stamp from `php bin/version-assets.php`. Run it
    after changing one of them; `tests/run-all.sh` fails if you forget.
  - The version follows the content, so re-uploading unchanged files busts nothing.
- **Photos** have random names and are cached for a year.
- **Pages** are always fresh.
- **The service worker** keeps assets and up to 300 photos, and drops an older copy of a file when its new version
  arrives.

## Updating the live site (automatic over FTP)
Merging a PR into `main` uploads the site to the hosting by itself (`.github/workflows/deploy.yml`, runs on
GitHub; also *Actions → Deploy to hosting → Run workflow*). One-time setup: *Settings → Secrets and variables →
Actions → New repository secret* `FTP_PASSWORD`. Host, user and folder default to `ftpupload.net`, `if0_42415778`,
`/htdocs/aqarat` (change them with the variables `FTP_HOST`, `FTP_USER`, `FTP_DIR`). It checks PHP syntax first,
never touches `data/` (database, settings, backups) or `uploads/` (photos), and never deletes anything on the server.
The database updates itself on the first visit after an upload.

## Testing, resetting and load-testing (one command each)
```bash
APP_DIR=/path/to/aqarat PHP_AS=www-data RESET=yes tests/reset-demo.sh                       # fresh demo install (deletes its data)
BASE_URL=http://localhost/aqarat APP_DIR=/path/to/aqarat PHP_AS=www-data tests/run-all.sh   # syntax + all test suites
BASE_URL=http://localhost/aqarat tests/load-test.sh                                         # requests/s and p95/p99 per page
```

**Measured locally** (Apache + PHP, 4 cores, 3,031 listings and 10,267 photos, 50 people at once):

| Page | Requests/second |
|---|---|
| Results pages | ~1,000–2,800 |
| Listing pages | ~700–1,200 |
| Home page | ~2,300–2,600 |

- 5,000 view updates from 50 simultaneous writers: no errors, slowest single write 155 ms.
- Every common search answers in under 2 ms with indexes.

5,000 daily users is a small fraction of this.

## Neighbourhoods
*Admin → Cities → Neighbourhoods* holds each city's neighbourhoods in Kurdish, Arabic and English. The
*Suggestions* list shows what offices typed most often, with one-tap **Add**; adding a neighbourhood links the
existing listings with that name. In the listing form the city's neighbourhoods are suggested, and a typed name in
any language or letter case is matched to the same neighbourhood (anything else is kept as typed). Buyers get a
neighbourhood filter once they pick a city, and saved-search alerts respect it.

## Admin: payments, backups, two-step login
- **Payments.** When activating or extending an office you can enter the amount (IQD or USD). *Admin → Offices*
  shows this month's totals and recent payments.
- **Daily backups.** Once a day a consistent copy of the database is written to `data/backups/` (after the
  visitor's page is sent) and the newest 7 are kept. Download them from the admin overview. `data/` is never
  reachable over the web.
- **Two-step login.** *Profile → Two-step login* — scan the QR code with any authenticator app (Google/Microsoft
  Authenticator, 2FAS; works offline), confirm a code, keep the 8 recovery codes. Strongly recommended for the
  admin. Lost the phone *and* the codes? On the server: `php bin/reset-2fa.php you@example.com`.

## Images (`app/image.php`)
**In the browser first:** before upload, photos larger than 2400 px are redrawn as JPEG and compressed step by
step until the whole form fits this server's real limits (`upload_max_filesize`, `post_max_size` — even the 2 MB / 8 MB
PHP defaults), with a progress bar; this also removes GPS data. iPhone HEIC photos are converted to JPEG by Safari;
a HEIC file that still arrives gets a clear message. Then on the server: MIME sniffed with `finfo` + `getimagesize`, dimension and pixel limits checked before decoding, EXIF
orientation fixed, resized (1600×1200 max + 640×427 thumbnail; logos 256×256), **re-encoded to WebP**
(strips metadata/GPS and any embedded payload), watermarked with the office logo (`AQARAT_WATERMARK=0` to
disable), saved under random names.

## Busy days: page cache and skeletons
Pages are rendered on the server and arrive complete, so skeletons are used only where content loads afterwards
(near you, recommended, notification lists, the map). For visitors who are not signed in, home, search (common
filters, first 5 pages), offices, office and city pages are kept for 60 seconds in `data/cache/` (tokens swapped per
visitor; any change on the site empties it at once). Listing pages, "near me" and signed-in pages are never cached.

## Database (`app/db.php`)
`journal_mode=WAL`, `synchronous=NORMAL`, `foreign_keys=ON`, `busy_timeout=5000`; versioned migrations
via `PRAGMA user_version`; FTS5 full-text search over title, description, district, address and project.

## Configuration (environment variables)
`AQARAT_APP_URL`, `AQARAT_LANG` (ckb/ar/en), `AQARAT_PUSH_SUBJECT` (mailto: contact for push services), `AQARAT_REQUIRE_APPROVAL`,
`AQARAT_DEBUG`, `AQARAT_DB_PATH`, `AQARAT_TILE_URL`, `AQARAT_TILE_ATTRIBUTION`, `AQARAT_WATERMARK`.
See `app/config.php`.

## Tests
- `php tests/push_test.php` — Web Push crypto: encrypt/decrypt round-trip, VAPID signature, SSRF guard.
- `tests/e2e.py` — functional + security checks (subfolder routing, languages, offices, follow/push,
  IDOR, CSRF, XSS, uploads, moderation, throttling). Setup instructions at the top of the file.
- `tests/features_test.py` — office stats, the 45/7-day check, price drops, payments, backups, two-step login
  (RFC 6238, replay, recovery codes), neighbourhoods and upload limits. Needs `APP_DIR` (see the top of the file).

## Layout
```
index.php        front controller (entry point of the install folder)
sw.js            service worker (offline + push)
.htaccess        routing + protection of internal folders
app/             bootstrap, config, db, helpers, image, push, models, routes, controllers, views, lang
assets/          css, js, img (PWA icons), vendor/leaflet
uploads/         WebP images (generated)
data/            SQLite database + VAPID keys (generated, protected)
bin/             seed.php, make-icons.php, build-icons.php, icon-pack/ (Lucide + Simple Icons)
app/fonts/       TTF fonts used by GD for share images (not web-served)
assets/fonts/    self-hosted web fonts (WOFF2)
deploy/          nginx + php.ini samples
tests/           push_test.php, e2e.py
```
