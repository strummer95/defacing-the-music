# Defacing The Music tasks

One task per run, top to bottom. Mark done `[x]` with a one-line note and PR link.

## [x] DTM-ADMIN-1: Admin area with a "Pull latest" button that works over plain HTTP
Done: `/admin/` with first-run setup (deploy key as proof), password login with per-IP throttle, forgot-password email,
Google sign-in that turns on by itself under https, account page with sign-out, and a CSRF-protected Pull latest button
(shared deploy code in `lib/deploy.php`; `pull.php` still works with the key). PR: https://github.com/strummer95/defacing-the-music/pull/2

## [x] DTM-UPLOADS-1: File uploads in the admin
Done: admin > Uploads. Chunked uploads (big video works on shared hosting), progress + retries, files in uploads/media
(blocked from the web), download/stream via admin/file.php for admins or a per-file secret link ("Copy link for Claude").

## [x] DTM-PROMPTER-1: Teleprompter in the admin
Done: Scripts section in the admin (create, edit, delete, seeded with Episode 0) and a black-screen reader with
size +/-, auto-scroll with speed, space to play/pause, full screen, mirror mode, settings remembered per device.

## [x] DTM-SITE-1: Real landing page
Done: Dillon's chosen "Gig Poster" home page ported to `index.php` + `assets/site.css` (mobile layout, OG tags, favicon, scrolling ticker),
episodes show "Coming soon", listen links show "soon" until URLs are filled in at the top of `index.php`,
Guest List form saves to `data/subscribers.json` via `signup.php`. PR: https://github.com/strummer95/defacing-the-music/pull/1

## [x] DTM-EPISODES-1: Episodes + scripts library in the admin
Done (replaces the earlier PR #4, which should not be merged): admin > Scripts is an unnumbered library (status idea/draft/ready/recorded);
"Make it an episode" gives a script the next number. admin > Episodes lists numbered episodes (planned/recorded/published,
publish date, YouTube/Spotify links, notes, linked script). Public episode list on the home page is still hardcoded (next step).

## [x] DTM-IMAGES-1: Cutaway images, public Sources & Credits pages, description line (BOARD note, Nov 14)
Done: admin Images page per script (Commons pictures, commercial-safe licenses, cached by the server), `/ep/N` public pages with
sources + image credits, copy-ready description line in admin > Episodes. PR: https://github.com/strummer95/defacing-the-music/pull/45

## [x] DTM-VOICE-1114: Duck's Nov 14 evening voice session (BOARD note)
Done: rules into CLAUDE.md/STORIES.md, Ozzy/Woodstock/Disco/Jerry Lee reworked, every cold open ~75 words, decision chains and crutch cleanup across the library, seed upgrade hashes. Questions for Duck under "For Dillon". PR: https://github.com/strummer95/defacing-the-music/pull/47

## [x] DTM-SUBSCRIBERS-1: Guest List in the admin
Admin page listing `data/subscribers.json` (count, newest first) with a CSV download and a remove button (CSRF protected).
Done (Nov 23): admin > Guest List (list, CSV, remove) plus emailing the list through Duck's Gmail (app password saved into ../dtm-secrets.php), batched sends, unsubscribe links.

## [x] DTM-STORIES-1: Story idea backlog in the admin
Superseded, not built separately (bridge run, 2026-11-24): this task is from the repo's very first commit
(Nov 11), before admin > Scripts/Episodes/Side Stories existed. That system, built out since under
DTM-EPISODES-1 and Duck's Nov 23 admin-layout notes, now covers everything this task asked for and more:
every script already carries a title, subtitle (the one-line hook), and a status of idea/draft/ready/
recorded/published (`DTM_SCRIPT_STATUSES` in `lib/scripts.php`), plus a `kind` (main episode or a side
story), a `story_date`, and per-shipped-script sources (`lib/sources/<seed>.json`). `STORIES.md` is the
plain-text idea backlog Duck and Claude already maintain by hand, with a table of story / rating / notes.
Checked every seed story this task named against the current repo rather than assuming: all 8 are already
tracked. Limp Bizkit/Woodstock '99, Keith Moon/Smothers Brothers, Ozzy/Des Moines, the Montreux casino
fire, GG Allin, and Metallica/GN'R Montreal are all full "Ready" scripts in `data/scripts.json` (episode-01,
episode-02, episode-03, story-montreux-fire, story-gg-allin, story-metallica-gnr-montreal) with their own
sources files. Mayhem (Norwegian black metal) and Bjork's 1996 stalker case are both already listed in
`STORIES.md`'s "Darker list" table with Duck's rating. A dedicated admin page with separate
title/artist/year fields would just duplicate the richer system that already exists and fork the backlog
across two places — not built. Doc-only change (this note), no functional code touched.

## [x] DTM-ANALYTICS-1: admin > Analytics (all platforms in one place)
Done (Nov 25): admin/analytics.php + lib/analytics.php + admin/analytics-import.php. YouTube via API key, Facebook/Instagram via a pasted Page token, TikTok via import; daily snapshots in data/analytics/. Waiting on Duck's YouTube key and Meta token.

Duck (Nov 25): a new admin page called **Analytics**, added to the admin menu (`dtm_admin_nav()`, put it after Guest List). One master view of views, likes, comments, shares, watch time and followers across YouTube, Facebook, Instagram and TikTok, that he can break down **by platform and/or by video** (filters, sortable table, totals up top, simple trend by day). Backstage admin look (`assets/admin-backstage.css`). Do everything possible automatically; TikTok is filled in by Defa (see below).

Data model: store daily snapshots in `data/analytics/` (JSON, one file per day or one per platform, your call), so trends work and nothing is lost if an API hiccups. Group posts into a "video" so the same clip on 4 platforms rolls up into one row (match by a manual "link these" control in the admin, with a best-guess match by title/date; Duck should be able to fix links).

Sources:
- **YouTube**: the YouTube Data API v3 with an API key (no OAuth, works over plain http) gives per-video views, likes, comments and channel subscribers for channel `UCRXnCbaJExnAwNbeb1d5mZg`. Watch time / impressions / CTR need the YouTube Analytics API (OAuth); there is no SSL, so don't block on it: build the API-key version now and leave a clearly labeled slot for Analytics-API metrics later.
- **Facebook Page "Defacing The Music" + Instagram "defacingthemusicpod"**: Meta Graph API with a long-lived Page access token (Page insights, post/reel insights, IG media insights, follower counts). No OAuth redirect needed: the admin has a settings box where Duck pastes the token (saved only into `../dtm-secrets.php`, same safe write as the Guest List settings), plus short plain-English steps on the page for getting the token from Meta's Graph API Explorer and extending it.
- **TikTok**: no API for now. Provide an import endpoint/form (admin-only, CSRF, plus a token-protected POST `admin/analytics-import.php` using a new `analytics_import_key` in `../dtm-secrets.php`) that accepts a JSON or CSV snapshot: date, platform, post id/url, caption, views, likes, comments, shares, followers. Defa will post TikTok numbers every 1-2 days. Any platform can use the import as a fallback.
- Refresh: a "Refresh now" button, plus fetch-on-view at most once per few hours (shared hosting, no cron). Never print keys/tokens on the page or in logs.

Done when the page shows real YouTube numbers from the API key, Meta numbers once a token is pasted, and TikTok rows from the import, with platform/video filters working.



## [x] DTM-PROMOS-1: Admin-only Promos section (Duck, Nov 30)
Done Nov 30: admin > Promos (`admin/promos.php`, `lib/promos.php`), seeded from `lib/promos/seed.json` into `data/promos.json`, Read opens `prompter.php?promo=<id>` with CHECK flags as yellow cues.
Duck asked for an admin section of ideas for 1 minute or less videos he can record. Name it **Promos**. Two types only (Duck, Nov 30):

1. **Episode teasers:** a unique to-camera video of Duck (not a clip from the episode) telling just enough of that episode's story to hook people. One per episode. Seed Ep 1 (Ozzy) and Ep 2 (Woodstock '99, out Tue Dec 1), plus a fill-in template for future episodes.
2. **Current music news:** major, current music news Duck tells or reacts to in under a minute. Only real, sourced stories.

This is not a replacement for Fresh Tracks (admin > Side Stories / `admin/news.php`, rules in `docs/NEWS-SHORTS.md`). Fresh Tracks stays the place for a wild news story that earns a longer solo video. Promos are 60 seconds or less, recorded to camera, and meant to hook strangers and send them to a full episode.

**Apply and merge without another PR approval.** Duck already approved the substance of this task (Nov 30). Open the PR, then merge it yourself once it is done and checks are green. Duck will hit Pull latest. Do not wait for a second OK.

### What to build
- Admin-only page named Promos, added to the main admin nav via `dtm_admin_nav()` in `lib/auth.php` (put it after Side Stories, not buried only under Backstage). Use the existing Backstage admin look (`assets/admin-backstage.css`). No purple, teal, or pink.
- Each promo has: title; **type** (`Episode teaser` or `Music news`); hook line (the first sentence spoken, must land in the first 1-2 seconds); a short beat outline and a readable script; target length (60 seconds or less); format (solo to camera unless noted); status (`idea` / `recorded` / `posted`); for news, a Happened date and source links; for teasers, which episode it points to.
- Store like existing scripts: a seed file in git (start from `lib/promos/seed.json`, already committed with this task) copied into `data/promos.json` on first run, flock-locked writes, same JSON-file pattern as `lib/scripts.php`. `pull.php` does not overwrite `data/`, so the seed has to live in git.
- Each promo must be readable in the existing white-on-black script reader (`admin/prompter.php`) so Duck can record from it. Reuse that reader. Do not build a second teleprompter. A new script `kind` of `promo`, listed only on the Promos page (not mixed into Episodes or Fresh Tracks), is fine if that is the cleanest way to hook `prompter.php`.
- Admin can add, edit, change status, and open Read/Prompter. Keep it simple.
- Plain PHP, no Composer/npm, escape everything, CSRF on writes. No em dashes in any copy. Duck is "Duck" on camera. Pat is never scripted; if a future promo includes Pat, give Duck's lines and prompts only.
- Music news in this section still follows the hard filters in `docs/NEWS-SHORTS.md` and CLAUDE.md: not tragic, not political, no AI music controversy (the theme song is AI-generated). Do not seed deaths, injuries, illness, or AI-music stories.

### Seed ideas
Defa wrote and sourced the starter list in `lib/promos/seed.json` (Nov 30). Load those as status `idea`. Do not invent extra news items. Facts in the seed are from the cited outlets; anything marked **Uncertain** must stay flagged on the page and in the script (use "the story goes" / "according to") until checked. Episode teasers must not spoil the ending, must not use episode clips, and should tell the viewer where to find the full episode (Related video on the Short points at that episode; Ep 2 goes live Tue Dec 1, 2026, America/Chicago). News promos should also push the newest full episode when it fits.

Done when Duck can open admin > Promos, see the seeded ideas with type, hook, script, and status, and tap through to the existing prompter to record one.
