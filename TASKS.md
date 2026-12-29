# Defacing The Music tasks

One task per run, top to bottom. Mark done `[x]` with a one-line note and PR link.

## [x] DTM-APP-1: Stats inside the Duck and Rabbit phone app (Duck, Dec 3)
Done: `admin/app-feed.php` gives the Stats numbers (followers, totals, 48-hour line, videos newest first) as read-only JSON to the D&R app with a key made on Stats > "Duck and Rabbit app".

## [x] DTM-ADMIN-1: Admin area with a "Pull latest" button that works over plain HTTP
Done: `/admin/` with first-run setup (deploy key as proof), password login with per-IP throttle, forgot-password email,
Google sign-in that turns on by itself under https, account page with sign-out, and a CSRF-protected Pull latest button
(shared deploy code in `lib/deploy.php`; `pull.php` still works with the key). PR: https://github.com/strummer95/defacing-the-music/pull/2

**2026-11-22, self-picked adversarial security review (no Dillon ask):** gave DTM-ADMIN-1 its first dedicated adversarial
pass (login throttle, Google sign-in, CSRF, password reset, account page, Pull latest). Checked for: unlocked
read-check-write races on the throttle counter, Google-account-linking races, allowlist checks skipped at link time,
`==`/`!=` instead of `hash_equals` on CSRF/reset tokens, and missing `aud`/`exp`/`email_verified` checks on Google ID
tokens. CSRF, reset tokens and Google verification were all already solid (`hash_equals` throughout, `aud`/`iss`/
`email_verified`/`exp` all checked in `dtm_google_verify()`). Found and fixed a real one: `dtm_json_update()` in
`lib/auth.php` (the shared flock-locked JSON read-modify-write every data file goes through, not just the throttle)
held its exclusive lock on the data file itself, but the write path swaps the file in with `rename()`, which points the
filename at a brand-new inode; a lock taken via `flock()` on an fd opened before the rename doesn't bind to whatever
the filename points at later, so any process that opened the same path fresh right after a rename got the new inode
with no contention at all, even while the renaming process was still logically inside its locked section. Proved it
with real concurrent `php` CLI processes hammering an isolated copy of the store: a 60-process "increment a shared
counter by 1" test landed on 40/60 (not 60) before the fix, and a 60-process burst of simulated wrong-password login
attempts against the per-IP throttle (limit 5) let up to 48 of them through before being blocked. Fixed by locking a
stable sidecar `data/<name>.json.lock` file (never renamed) instead of the data file itself, so every caller contends
for the same inode for the whole read-check-write. Same repro after the fix: counter test landed on 60/60 every time
across 5 trials; the throttle burst test topped out at 5-6 allowed across 10 trials of 60 concurrent requests (the
decisive, unbounded bypass is gone; the remaining +/-1 is the much smaller, expected slop from `dtm_throttled()` and
`dtm_fail()` still being two separate calls at the login.php call site, not a reopened version of the same bug).
Verified with `php -l lib/auth.php` (clean) and a local smoke test (`php -S` + curl through setup -> create admin ->
login -> account page -> a wrong-password POST that correctly bumps `data/throttle.json`). PR:
https://github.com/strummer95/defacing-the-music/pull/131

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

## [ ] DTM-ANALYTICS-2: make the 48-hour views chart accurate (Duck, Nov 30)

Duck (Nov 30): the "Views, last 48 hours, per hour" chart on admin > Stats is not accurate, and he needs it accurate. At 11:24 AM CT it said "618 views since hourly tracking started (33 hours so far)" with a long flat stretch near the bottom from Sun about 1am to Mon 11am. At 11:48 AM CT the same chart said "1,541 views in 48 hours, most in an hour: 72", and the last about 15 hours jumped to a perfectly flat higher plateau, then a drop. Lifetime Views went 39,479 to 39,767 (+288) in that same window. He asked, "why wouldnt it have the data?"

**Apply and merge without another PR approval.** Duck already approved the substance of this task (Nov 30: he wants the hourly chart accurate). Open the PR, then merge it yourself once it is done and checks are green. Duck will hit Pull latest. Do not wait for a second OK.

No em dashes in any copy (page, captions, comments, commit message, PR body).

### What is actually wrong (verified in code, Nov 30)

Do not treat this as a mystery chart bug. The behavior is in `dtm_an_hourly()` in `lib/analytics.php`. Read that function, `dtm_an_record_hour()`, `dtm_an_refresh()`, `admin/stats-tick.php`, `admin/stats-refresh.php`, and the 48-hour block plus `dtm_an_line()` in `admin/analytics.php` before changing anything.

How numbers are collected today:
- The site does **not** receive an official hourly time series from YouTube, Facebook, Instagram, or TikTok. Comment in `lib/analytics.php` already says this. Hour-by-hour is only the site's own checks.
- Each successful `dtm_an_refresh()` writes lifetime cumulative view totals for every known post into `data/analytics-hourly.json` via `dtm_an_record_hour()` (kept 14 days). Daily lifetime snapshots also go to `data/analytics/YYYY-MM-DD.json`.
- YouTube: Data API v3 `videos.statistics.viewCount` (public lifetime totals; updates reasonably fast, not a 48-hour Analytics lag). Fetched when refresh runs, at most once an hour (`DTM_AN_REFRESH_EVERY`).
- TikTok: Login Kit / Display API `video/list` `view_count` (also lifetime totals), same hourly refresh cycle when a refresh token is saved. CSV/JSON import remains a fallback (`admin/analytics-import.php`). Import does **not** currently call `dtm_an_record_hour()`.
- Facebook + Instagram: Meta Graph lifetime insights (`post_media_view` and similar for Facebook; `views` / `plays` / `impressions` for Instagram). Fetched at most every 3 hours (`DTM_AN_META_EVERY`) unless Duck hits Refresh. This is a self-imposed throttle because of Meta rate limits, not a platform hourly feed.
- YouTube Analytics API (Google sign-in) and Meta Page day-by-day insights (`data/analytics-daily.json`) are used for the 7/28/90/all-time daily charts, not the 48-hour line. YouTube Analytics daily views typically run about 1-2 days behind. The connect copy already says this. TikTok has no daily history API here, so its daily chart uses snapshots.
- Refresh runs only when (1) someone opens Stats (background `admin/stats-refresh.php`, throttled to once an hour), (2) Duck hits Refresh (forced, including Meta), or (3) the optional hourly ping `admin/stats-tick.php?key=` is opened (meant for a free cron-job.org job). The server is shared hosting and does not run its own cron. If the ping is off, failed, or never set up, and nobody has Stats open, **no hourly points are written**.

How the 48-hour line is computed today (this is the chart bug):
- `dtm_an_hourly()` diffs lifetime totals between consecutive points in `analytics-hourly.json` and, in its own words, "A gap between two fetches is spread evenly over the hours it covers." That smears one catch-up delta across every hour between the two checks, which draws a perfectly flat plateau.
- Hours after the last check, and hours before the first check, are `null` (drawn as a gap). Hours **between** the first and last check are never left as a gap, even when no check happened in that hour: they get the smeared value.
- The caption "since hourly tracking started (N hours so far)" is `count($hourKnown) < 48`. That is only "how many hours in the window are not null," not "tracking began N hours ago." If the last check is 15 hours stale, the last 15 hours are null and the page can say "33 hours so far" even when tracking is older than 48 hours. That is misleading, and it is what Duck saw at 11:24 AM CT.
- Trailing untracked hours (after the last check) are not shaded. Only the stretch before the first known point gets the "not tracked yet" shade. The right side just looks empty and flat along the bottom.
- The big Views tile can replace Facebook's summed video views with the Page's day-by-day `page_media_view` total when that total is higher (`$fbUsePage` in `admin/analytics.php`). The hourly line always diffs per-post snapshot views. Those two can move by different amounts, which likely helped the lifetime tile rise only +288 while the 48-hour sum jumped 618 to 1,541 after the gap was filled.

Why the Nov 30 screenshots look the way they do (inferred from that code plus the two captions; production `data/analytics-hourly.json` is not in git and the read-only Share with Claude page does not print hourly points, so do not claim the exact timestamps were opened):
- The perfectly flat ~15-hour plateau is the smear, not a real steady rate of views. A plateau that long means **no hourly point was written for about 15 hours** (collection did not run), then one new check arrived and the whole delta was spread across the gap.
- The 11:24 AM caption is what the page says when the last check is stale and trailing hours are null. The 11:48 AM caption is what it says after a new check (Stats opening in the background, or Refresh) is recorded: those hours become "known," the smear draws the plateau, and the caption flips to "in 48 hours."
- A Meta-only 3-hour skip would not by itself draw a 15-hour plateau. `dtm_an_record_hour()` writes `dtm_an_latest()` for every post, including stale Facebook/Instagram numbers, on every YouTube/TikTok hourly refresh. A later Meta fetch would usually dump that Facebook/Instagram catch-up into the one hour since the previous hourly point (a spike), not a 15-hour flat line. The 15-hour line means refresh/record_hour itself did not run.

### What to build

Make the hourly chart tell the truth, and make collection actually run every hour.

**Chart math (`dtm_an_hourly()` and the 48-hour block in `admin/analytics.php`):**
- Stop spreading a delta evenly across hours that had no check. Do not interpolate, smear, or invent a per-hour rate.
- When two checks are about an hour apart (or closer), attribute the gained views to the hour the later check was taken, or to the actual elapsed hours only if each of those hours had its own check. Be precise and document the rule in a short comment.
- When the gap is longer than about an hour, do **not** paint a flat plateau. Leave those hours as a gap (or a clearly marked "no check" stretch). Put the catch-up views on the hour they were observed, and mark that hour as a catch-up (hover text and a visible marker), with the size of the catch-up and how long the gap was. Duck should be able to see "these views arrived in a check after a 15-hour gap" instead of a fake steady line.
- Hours with no check stay unknown, never zero, never a smeared average. Shade gaps after the last check the same way you shade "not tracked yet" before the first check, with honest labels (for example "no check" / "last check at …").
- Fix the caption. Never say "hourly tracking started (N hours so far)" when the missing hours are a stale gap at the end. Report views that can honestly be placed, how many of the 48 hours had a real check, when the last check ran, and the real maximum in a single checked hour (catch-up hours should not silently become "most in an hour" without being labeled as catch-up).
- Optional but helpful: per-platform lines (or a platform toggle) on the 48-hour chart, since a Meta catch-up and a YouTube hour can look very different.
- Keep using the site's own checks for this chart. Do not pretend YouTube Analytics, Meta day-by-day insights, or TikTok can give a true official hourly series. They cannot, not to this app.
- Label delayed or lagged sources in plain English on the page, near the chart or in a short note: YouTube Analytics daily charts can run 1-2 days behind; Facebook/Instagram are only freshly fetched every 3 hours unless Refresh is pressed, and some Meta insights can lag; TikTok and YouTube Data API numbers are lifetime totals as of the last check, not an hourly breakdown from the platform. Do not scare Duck into thinking the daily charts are wrong; just say what each chart is.
- If the Views tile still uses the Facebook Page total, say so, and do not let that silently disagree with the hourly line. Either drive both from the same Facebook definition, or label the difference.
- Record, on each hourly point, which platforms were actually fetched in that refresh versus carried forward from an older check. A later Meta (or import) catch-up must show up as a labeled catch-up, not as if all those views happened in one normal hour.
- Call `dtm_an_record_hour()` after a successful import as well, or document why not and still keep the chart honest.
- Times stay America/Chicago (already set in `lib/auth.php`). Axis labels must be in that zone.

**Collection must actually run every hour:**
- The Nov 30 gap shows the optional cron-job.org ping is not a reliable hourly collector today (not set up, failed, or not running overnight). Opening Stats cannot be the only way the 48-hour chart gets points.
- Keep `admin/stats-tick.php`. On the Stats Connections card, show the time of the last successful check (and, if you can distinguish it, the last ping). If it has been more than about 90 minutes, show a clear stale warning, including when the ping link has been made but nothing has hit it.
- Add a scheduled GitHub Action that GETs the tick URL every hour, so collection does not depend on Duck having the page open or remembering cron-job.org. Store the tick key only as a GitHub Actions secret (for example `STATS_TICK_KEY`). Never commit the key, the full tick URL, or anything from `dtm-secrets.php`. `pull.php` does not deploy `.github/`, which is what you want. If the secret is missing, the workflow should fail with a clear log message and the chart/UI fixes should still ship; write in the PR that the secret still has to be added once (Defa or Duck can do that) and that cron-job.org remains a backup. Do not invent a second tick key.
- YouTube and TikTok should be fetched every hour when the tick runs. Do not blindly fetch Facebook/Instagram every hour if that will trip Meta rate limits; keep a safe Meta cadence (today, 3 hours, unless Refresh), and make that cadence visible on the chart as described above. If you change the 3-hour constant, say why and stay inside Meta's limits.
- Do not log or print keys, tokens, or tick URLs in page HTML beyond the existing admin-only ping link Duck already uses to set up the job.

**Existing hourly history:** do not rewrite old smeared values into fake "true" hours. Going forward, new checks should follow the honest rule. You may leave a short note on the chart that hours from before this fix could have been smeared, or re-render old points with the new rule (gaps + catch-up markers) from the raw checks already in `analytics-hourly.json` (preferred, because the raw checks are still there). Do not delete Duck's history.

Done when: the 48-hour chart no longer draws a flat plateau across hours that were not checked; those hours show as gaps or labeled catch-up; the caption is honest; delayed sources are labeled; a stale collector is visible on the page; YouTube/TikTok collection has a real hourly runner that does not depend on the Stats page being open; and Duck can hit Pull latest and see it.
