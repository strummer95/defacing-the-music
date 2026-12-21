<?php
// admin > Analytics (DTM-ANALYTICS-1): views, likes, comments, shares and followers from YouTube, Facebook,
// Instagram and TikTok in one place.
// - YouTube: Data API v3 with an API key (public numbers: views, likes, comments, subscribers).
// - Facebook + Instagram: Meta Graph API with a long-lived Page access token Duck pastes in the admin.
// - TikTok (and any platform as a fallback): CSV/JSON import, from the admin form or a key-protected POST
//   to admin/analytics-import.php (Defa posts TikTok numbers every 1 to 2 days).
// Keys live only in ../dtm-secrets.php: youtube_api_key, meta_page_token, analytics_import_key. Never printed.
// Storage: one snapshot per day in data/analytics/YYYY-MM-DD.json (numbers are lifetime totals as of that day,
// so trends are the difference between days), plus data/analytics-links.json (which posts are the same video)
// and data/analytics-state.json (last fetch time and the last error per platform).
require_once __DIR__ . '/auth.php';

const DTM_YT_CHANNEL = 'UCRXnCbaJExnAwNbeb1d5mZg';
const DTM_META_API = 'https://graph.facebook.com/v27.0/';
// Spotify and Apple Podcasts (Dec 3, Duck): neither gives outside sites a stats API, so their numbers are typed in on
// Stats ("Spotify + Apple Podcasts") per episode, and fold into that episode's YouTube card.
const DTM_AN_PLATFORMS = ['youtube' => 'YouTube', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'spotify' => 'Spotify', 'apple' => 'Apple Podcasts'];
const DTM_AN_PODCAST = ['spotify', 'apple'];
const DTM_AN_METRICS = ['views' => 'Views', 'likes' => 'Likes', 'comments' => 'Comments', 'shares' => 'Shares'];
const DTM_AN_REFRESH_EVERY = 3600; // fetch at most hourly (on view, or from the hourly ping, admin/stats-tick.php)
const DTM_AN_META_EVERY = 3 * 3600; // Meta has tight rate limits: Facebook/Instagram at most every 3 hours unless Refresh is pressed
const DTM_AN_HOURLY_KEEP = 14 * 86400; // hourly history for the 48-hour chart

function dtm_an_cfg(): array {
  $s = dtm_secrets();
  return ['yt' => trim((string)($s['youtube_api_key'] ?? '')), 'meta' => trim((string)($s['meta_page_token'] ?? '')),
          'import' => trim((string)($s['analytics_import_key'] ?? '')), 'tick' => trim((string)($s['stats_tick_key'] ?? '')),
          'tt_key' => trim((string)($s['tiktok_client_key'] ?? '')), 'tt_secret' => trim((string)($s['tiktok_client_secret'] ?? '')),
          'tt_refresh' => trim((string)($s['tiktok_refresh_token'] ?? '')),
          'g_id' => trim((string)($s['google_client_id'] ?? '')), 'g_secret' => trim((string)($s['google_client_secret'] ?? '')),
          'g_refresh' => trim((string)($s['youtube_analytics_refresh_token'] ?? ''))];
}

// Same safe write as the Guest List settings: temp file next to the secrets file, check it loads and kept every
// old setting, then swap it in. $set: key => value ('' removes the key). Returns '' or an error message.
function dtm_an_save_secrets(array $set): string {
  $f = dirname(__DIR__, 2) . '/dtm-secrets.php';
  if (!is_file($f)) return 'The secrets file (dtm-secrets.php, one folder above the site) is missing.';
  $old = require $f;
  if (!is_array($old)) return 'The secrets file looks broken, so I did not touch it.';
  $new = $old;
  foreach ($set as $k => $v) { if ($v === '') unset($new[$k]); else $new[$k] = $v; }
  $php = "<?php\n// Server secrets for Defacing the Music. Never put this file in git.\nreturn " . var_export($new, true) . ";\n";
  $tmp = dirname($f) . '/.dtm-secrets.tmp-' . bin2hex(random_bytes(4)) . '.php';
  if (@file_put_contents($tmp, $php) !== strlen($php)) { @unlink($tmp); return "The site can't write next to the secrets file, so nothing was saved."; }
  $check = (function ($p) { return require $p; })($tmp);
  $kept = array_diff_key($old, array_filter($set, fn($v) => $v === ''));
  if (!is_array($check) || array_diff_key($kept, $check)) { @unlink($tmp); return 'Something went wrong building the new secrets file, so nothing was changed.'; }
  @chmod($tmp, 0600);
  if (!@rename($tmp, $f)) { @unlink($tmp); return "The site can't replace the secrets file, so nothing was saved."; }
  if (function_exists('opcache_invalidate')) @opcache_invalidate($f, true);
  return '';
}

// ---------- storage ----------
function dtm_an_dir(): string {
  $d = dtm_data_dir() . '/analytics';
  if (!is_dir($d)) @mkdir($d, 0755, true);
  return $d;
}
function dtm_an_day_name(string $date): string { return 'analytics/' . $date . '.json'; }
function dtm_an_days(): array { // every snapshot date, oldest first
  $out = [];
  foreach (glob(dtm_an_dir() . '/*.json') ?: [] as $f) if (preg_match('/(\d{4}-\d{2}-\d{2})\.json$/', $f, $m)) $out[] = $m[1];
  sort($out);
  return $out;
}
function dtm_an_day(string $date): array {
  $d = dtm_json_read(dtm_an_day_name($date));
  return ['posts' => $d['posts'] ?? [], 'followers' => $d['followers'] ?? []];
}
// Merge posts/followers into one day's snapshot (latest numbers for that day win; nothing else is touched).
function dtm_an_store(string $date, array $posts, array $followers): void {
  dtm_an_dir();
  dtm_json_update(dtm_an_day_name($date), function ($d) use ($posts, $followers) {
    $d['posts'] = $d['posts'] ?? []; $d['followers'] = $d['followers'] ?? [];
    foreach ($posts as $p) {
      $k = $p['platform'] . ':' . $p['id'];
      $d['posts'][$k] = array_merge($d['posts'][$k] ?? [], array_filter($p, fn($v) => $v !== null));
    }
    foreach ($followers as $pl => $n) if ($n !== null) $d['followers'][$pl] = (int)$n;
    return $d;
  });
}
// The newest known numbers for every post and platform (a post missing from today keeps its last numbers).
function dtm_an_latest(): array {
  $posts = []; $followers = [];
  foreach (dtm_an_days() as $day) {
    $d = dtm_an_day($day);
    foreach ($d['posts'] as $k => $p) $posts[$k] = array_merge($posts[$k] ?? [], $p, ['_day' => $day]);
    foreach ($d['followers'] as $pl => $n) $followers[$pl] = $n;
  }
  // Deleted posts (Dec 2: the deleted Goo Goo Dolls upload kept showing with a blank thumbnail). Every fetch stamps
  // each post it finds with 'seen'; once a platform's fetch has run, a post it didn't find in the last 36 hours of
  // that platform's fetches is gone. Imports (no 'seen' at all on the platform) are never dropped.
  $newest = [];
  foreach ($posts as $p) if (isset($p['seen'])) $newest[$p['platform']] = max($newest[$p['platform']] ?? 0, (int)$p['seen']);
  foreach ($posts as $k => $p) if (isset($newest[$p['platform'] ?? '']) && (int)($p['seen'] ?? 0) < $newest[$p['platform']] - 36 * 3600) unset($posts[$k]);
  return ['posts' => $posts, 'followers' => $followers];
}
function dtm_an_state(): array { return dtm_json_read('analytics-state.json'); }

// ---------- HTTP ----------
// GET a JSON API. Errors never include the URL (it carries the key or token).
function dtm_an_get(string $url): array {
  if (function_exists('curl_init')) {
    // Dec 2: Instagram failed with "HTTP/2 stream was not closed cleanly". Use plain HTTP/1.1 and try twice.
    for ($try = 0; $try < 2; $try++) {
      $ch = curl_init($url);
      curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_USERAGENT => 'DefacingTheMusic/1.0 (analytics)', CURLOPT_HTTPHEADER => ['Accept: application/json']]);
      $body = curl_exec($ch);
      $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
      $cerr = curl_error($ch);
      curl_close($ch);
      if ($body !== false) break;
      usleep(700000);
    }
    if ($body === false) throw new RuntimeException('Could not reach the API (' . ($cerr !== '' ? $cerr : 'network error') . ').');
  } else {
    $ctx = stream_context_create(['http' => ['timeout' => 20, 'ignore_errors' => true, 'header' => "Accept: application/json\r\nUser-Agent: DefacingTheMusic/1.0 (analytics)\r\n"]]);
    $body = @file_get_contents($url, false, $ctx);
    $code = 0;
    foreach ($http_response_header ?? [] as $hl) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $hl, $m)) $code = (int)$m[1];
    if ($body === false) throw new RuntimeException('Could not reach the API.');
  }
  $j = json_decode((string)$body, true);
  if (!is_array($j)) throw new RuntimeException("The API sent back something unreadable (HTTP $code).");
  if ($code >= 400 || isset($j['error'])) {
    $e = $j['error'] ?? [];
    $m = is_array($e) ? (string)($e['message'] ?? ($e['errors'][0]['message'] ?? '')) : (string)$e;
    throw new RuntimeException(trim("HTTP $code. " . preg_replace('/(key|access_token)=[^&\s]+/i', '$1=…', $m)));
  }
  return $j;
}
function dtm_an_iso_seconds(string $d): int { // PT1H2M3S -> seconds
  if (!preg_match('/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', $d, $m)) return 0;
  return ((int)($m[1] ?? 0)) * 86400 + ((int)($m[2] ?? 0)) * 3600 + ((int)($m[3] ?? 0)) * 60 + (int)($m[4] ?? 0);
}

// ---------- YouTube (API key) ----------
function dtm_an_fetch_youtube(string $key): array {
  $q = fn(string $path, array $p) => 'https://www.googleapis.com/youtube/v3/' . $path . '?' . http_build_query($p + ['key' => $key]);
  $ch = dtm_an_get($q('channels', ['part' => 'statistics,contentDetails', 'id' => DTM_YT_CHANNEL]));
  $c = $ch['items'][0] ?? null;
  if (!$c) throw new RuntimeException('YouTube did not find the channel.');
  $subs = isset($c['statistics']['subscriberCount']) ? (int)$c['statistics']['subscriberCount'] : null;
  $uploads = (string)($c['contentDetails']['relatedPlaylists']['uploads'] ?? '');
  $ids = []; $page = '';
  for ($i = 0; $i < 6 && $uploads !== ''; $i++) {
    $pl = dtm_an_get($q('playlistItems', ['part' => 'contentDetails', 'playlistId' => $uploads, 'maxResults' => 50] + ($page !== '' ? ['pageToken' => $page] : [])));
    foreach ($pl['items'] ?? [] as $it) if (!empty($it['contentDetails']['videoId'])) $ids[] = $it['contentDetails']['videoId'];
    $page = (string)($pl['nextPageToken'] ?? '');
    if ($page === '') break;
  }
  $posts = [];
  foreach (array_chunk(array_unique($ids), 50) as $chunk) {
    $v = dtm_an_get($q('videos', ['part' => 'snippet,statistics,contentDetails', 'id' => implode(',', $chunk)]));
    foreach ($v['items'] ?? [] as $it) {
      $sec = dtm_an_iso_seconds((string)($it['contentDetails']['duration'] ?? ''));
      $st = $it['statistics'] ?? [];
      $posts[] = ['platform' => 'youtube', 'id' => (string)$it['id'], 'title' => (string)($it['snippet']['title'] ?? ''),
        'url' => ($sec > 0 && $sec <= 180 ? 'https://youtube.com/shorts/' : 'https://youtu.be/') . $it['id'],
        'published' => (string)($it['snippet']['publishedAt'] ?? ''), 'seconds' => $sec,
        'views' => isset($st['viewCount']) ? (int)$st['viewCount'] : null, 'likes' => isset($st['likeCount']) ? (int)$st['likeCount'] : null,
        'comments' => isset($st['commentCount']) ? (int)$st['commentCount'] : null, 'shares' => null, 'seen' => time(),
        'thumb' => (string)($it['snippet']['thumbnails']['high']['url'] ?? $it['snippet']['thumbnails']['medium']['url'] ?? '')];
    }
  }
  return [$posts, ['youtube' => $subs]];
}

// ---------- Facebook + Instagram (Meta Page token) ----------
function dtm_an_meta(string $path, array $p, string $token): array {
  return dtm_an_get(DTM_META_API . $path . '?' . http_build_query($p + ['access_token' => $token]));
}
// One lifetime insight number, trying metric names in order (Meta renames them every so often).
function dtm_an_meta_insight(string $id, array $metrics, string $token, array $edges = ['insights']): ?int {
  // Meta renames metrics every so often, and some report 0 under an old name while the real number sits under a
  // new one. Try each edge and name; take the first number above zero, else 0 if one answered, else null.
  $best = null;
  foreach ($edges as $edge) foreach ($metrics as $m) {
    try {
      $r = dtm_an_meta($id . '/' . $edge, ['metric' => $m] + ($edge === 'insights' ? ['period' => 'lifetime'] : []), $token);
      foreach ($r['data'] ?? [] as $d) {
        $v = $d['values'][0]['value'] ?? ($d['total_value']['value'] ?? null);
        if (!is_numeric($v)) continue;
        if ((int)$v > 0) return (int)$v;
        $best = 0;
      }
    } catch (RuntimeException $e) { /* try the next one */ }
  }
  return $best;
}
// Facebook views, matching the "Views" number in Facebook's own dashboard (Nov 26: the site showed about 3,000 fewer).
// That number is the post-level "post_media_view" metric; older reel metrics count plays or 3-second views instead,
// so they're only a fallback.
function dtm_an_fb_views(string $pageId, string $postId, string $videoId, string $token): ?int {
  if ($postId !== '') {
    $pid = str_contains($postId, '_') ? $postId : $pageId . '_' . $postId;
    $v = dtm_an_meta_insight($pid, ['post_media_view'], $token);
    if ($v) return $v;
  }
  $v = dtm_an_meta_insight($pageId . '_' . $videoId, ['post_media_view'], $token);
  if ($v) return $v;
  return dtm_an_meta_insight($videoId, ['post_media_view', 'fb_reels_total_plays', 'blue_reels_play_count', 'post_video_views', 'total_video_views'], $token, ['insights', 'video_insights']);
}
// Facebook shares live on the post, not the video: ask the post (page_post id), then fall back to the reel's insights.
function dtm_an_fb_shares(string $pageId, string $postId, string $videoId, string $token): ?int {
  $ids = [];
  if ($postId !== '') $ids[] = str_contains($postId, '_') ? $postId : $pageId . '_' . $postId;
  $ids[] = $pageId . '_' . $videoId;
  foreach ($ids as $pid) {
    try { $r = dtm_an_meta($pid, ['fields' => 'shares'], $token); if (isset($r['shares']['count'])) return (int)$r['shares']['count']; if (array_key_exists('id', $r)) return 0; }
    catch (RuntimeException $e) { /* try the next */ }
  }
  try {
    $r = dtm_an_meta($videoId . '/video_insights', ['metric' => 'post_video_social_actions'], $token);
    foreach ($r['data'] ?? [] as $d) { $v = $d['values'][0]['value'] ?? null; if (is_array($v) && isset($v['SHARE'])) return (int)$v['SHARE']; if (is_array($v) && isset($v['share'])) return (int)$v['share']; }
  } catch (RuntimeException $e) {}
  return null;
}

// $only = 'facebook' or 'instagram' (Dec 11: one step each). $budget = seconds to spend on the per-post insight calls
// (views, shares, watch time: 5 to 10 calls per post, the slow part). Newest posts go first; once the budget is used,
// or for posts older than 30 days already checked in the last 24 hours, the last known numbers are kept.
function dtm_an_fetch_meta(string $token, array &$errors, ?string $only = null, int $budget = 0): array {
  $deadline = $budget > 0 ? time() + $budget : PHP_INT_MAX;
  $old = dtm_an_latest()['posts'];
  $keep = ['views', 'shares', 'watch_minutes', 'avg_seconds', 'new_followers', 'ins_at'];
  $fresh = function (string $k, string $published) use ($deadline, $old) {
    if (time() >= $deadline) return false;
    $age = time() - (int)strtotime($published ?: 'now');
    return $age < 30 * 86400 || (int)($old[$k]['ins_at'] ?? 0) < time() - 86400;
  };
  $pending = [];
  $reuse = function (array $row) use ($old, $keep) {
    $k = $row['platform'] . ':' . $row['id'];
    foreach ($keep as $f) if (array_key_exists($f, $old[$k] ?? [])) $row[$f] = $old[$k][$f];
    return $row;
  };
  // A personal token saved by mistake: use the Defacing The Music Page's token from it.
  try {
    $acc = dtm_an_meta('me/accounts', ['fields' => 'name,access_token', 'limit' => 100], $token);
    foreach ($acc['data'] ?? [] as $p) if (stripos((string)($p['name'] ?? ''), 'defacing') !== false && !empty($p['access_token'])) { $token = (string)$p['access_token']; break; }
  } catch (RuntimeException $e) { /* already a Page token */ }
  $me = dtm_an_meta('me', ['fields' => 'id,name,followers_count,fan_count,instagram_business_account{id,username,followers_count}'], $token);
  $pageId = (string)($me['id'] ?? '');
  if ($pageId === '') throw new RuntimeException("That token isn't a Page token (Meta didn't say which Page it belongs to).");
  $followers = ['facebook' => isset($me['followers_count']) ? (int)$me['followers_count'] : (isset($me['fan_count']) ? (int)$me['fan_count'] : null)];
  $posts = [];
  // Facebook videos and reels.
  if ($only !== 'instagram') try {
    $seen = [];
    foreach (['videos', 'video_reels'] as $edge) {
      // Dec 2: Facebook also returns scheduled posts (the GTA Short showed up early with 0 views). Ask for each video's
      // publishing status and skip anything not published yet; if Facebook refuses that field, ask without it.
      $f = 'id,title,description,created_time,permalink_url,post_id,length,picture,likes.summary(true).limit(0),comments.summary(true).limit(0)';
      try { $r = dtm_an_meta($pageId . '/' . $edge, ['fields' => $f . ',status', 'limit' => 50], $token); }
      catch (RuntimeException $e) { $r = dtm_an_meta($pageId . '/' . $edge, ['fields' => $f, 'limit' => 50], $token); }
      foreach ($r['data'] ?? [] as $v) {
        $id = (string)$v['id'];
        if (isset($seen[$id])) continue;
        $pub = strtolower((string)($v['status']['publishing_phase']['publish_status'] ?? $v['status']['publishing_phase']['status'] ?? ''));
        if (in_array($pub, ['scheduled', 'draft', 'not_published', 'unpublished'], true)) continue;
        $seen[$id] = true;
        $title = trim((string)($v['title'] ?? '')) ?: trim((string)($v['description'] ?? ''));
        $url = (string)($v['permalink_url'] ?? '');
        if ($url !== '' && $url[0] === '/') $url = 'https://www.facebook.com' . $url;
        $base = ['platform' => 'facebook', 'id' => $id, 'title' => mb_substr($title, 0, 140), 'url' => $url,
          'published' => (string)($v['created_time'] ?? ''),
          'likes' => isset($v['likes']['summary']['total_count']) ? (int)$v['likes']['summary']['total_count'] : null,
          'comments' => isset($v['comments']['summary']['total_count']) ? (int)$v['comments']['summary']['total_count'] : null,
          'seconds' => isset($v['length']) ? (int)round((float)$v['length']) : null, 'seen' => time(), 'thumb' => (string)($v['picture'] ?? '')];
        $pending[] = [$base, function () use ($v, $id, $pageId, $token) { return ['ins_at' => time(),
          'views' => dtm_an_fb_views($pageId, (string)($v['post_id'] ?? ''), $id, $token),
          'likes' => isset($v['likes']['summary']['total_count']) ? (int)$v['likes']['summary']['total_count'] : null,
          'comments' => isset($v['comments']['summary']['total_count']) ? (int)$v['comments']['summary']['total_count'] : null,
          'shares' => dtm_an_fb_shares($pageId, (string)($v['post_id'] ?? ''), $id, $token),
          'seconds' => isset($v['length']) ? (int)round((float)$v['length']) : null, 'seen' => time(), 'thumb' => (string)($v['picture'] ?? ''),
          'watch_minutes' => ($ms = dtm_an_meta_insight($id, ['post_video_view_time', 'fb_reels_total_view_time'], $token, ['video_insights', 'insights'])) !== null ? (int)round($ms / 60000) : null,
          'avg_seconds' => ($ms = dtm_an_meta_insight($id, ['post_video_avg_time_watched', 'fb_reels_avg_time_watched'], $token, ['video_insights', 'insights'])) !== null ? (int)round($ms / 1000) : null]; }];
      }
    }
  } catch (RuntimeException $e) { $errors['facebook'] = $e->getMessage(); }
  // Instagram, through the Page's linked Instagram account.
  $ig = $me['instagram_business_account'] ?? null;
  if ($only === 'facebook') { /* Instagram is its own step */ }
  elseif (!$ig) $errors['instagram'] = "This Page token can't see an Instagram account. Link @defacingthemusicpod to the Facebook Page (Instagram > Settings > Account type and tools, or the Page's Linked accounts), then make a new token.";
  else {
    $followers['instagram'] = isset($ig['followers_count']) ? (int)$ig['followers_count'] : null;
    try {
      $r = dtm_an_meta($ig['id'] . '/media', ['fields' => 'id,caption,media_type,media_product_type,permalink,timestamp,like_count,comments_count,thumbnail_url', 'limit' => 50], $token);
      foreach ($r['data'] ?? [] as $m) {
        $id = (string)$m['id'];
        $base = ['platform' => 'instagram', 'id' => $id, 'title' => mb_substr(trim((string)($m['caption'] ?? '')), 0, 140), 'url' => (string)($m['permalink'] ?? ''),
          'published' => (string)($m['timestamp'] ?? ''), 'seen' => time(),
          'thumb' => (string)($m['thumbnail_url'] ?? ''),
          'likes' => isset($m['like_count']) ? (int)$m['like_count'] : null, 'comments' => isset($m['comments_count']) ? (int)$m['comments_count'] : null];
        $pending[] = [$base, function () use ($m, $id, $token) { return ['ins_at' => time(),
          'views' => dtm_an_meta_insight($id, ['views', 'plays', 'impressions'], $token),
          'shares' => dtm_an_meta_insight($id, ['shares'], $token),
          'watch_minutes' => ($ms = dtm_an_meta_insight($id, ['ig_reels_video_view_total_time'], $token)) !== null ? (int)round($ms / 60000) : null,
          'avg_seconds' => ($ms = dtm_an_meta_insight($id, ['ig_reels_avg_watch_time'], $token)) !== null ? (int)round($ms / 1000) : null,
          'new_followers' => dtm_an_meta_insight($id, ['follows'], $token)]; }];
      }
    } catch (RuntimeException $e) { $errors['instagram'] = $e->getMessage(); }
  }
  // Dec 11 (Duck: a minute on Facebook): insight calls run in priority order until the time budget is used:
  // posts from the last 3 days first, then whichever were checked longest ago. The rest keep their last numbers.
  usort($pending, function ($x, $y) use ($old) {
    $kx = $x[0]['platform'] . ':' . $x[0]['id']; $ky = $y[0]['platform'] . ':' . $y[0]['id'];
    $nx = time() - (int)strtotime($x[0]['published'] ?: 'now') < 3 * 86400; $ny = time() - (int)strtotime($y[0]['published'] ?: 'now') < 3 * 86400;
    if ($nx !== $ny) return $nx ? -1 : 1;
    return (int)($old[$kx]['ins_at'] ?? 0) <=> (int)($old[$ky]['ins_at'] ?? 0);
  });
  foreach ($pending as [$base, $get]) {
    $k = $base['platform'] . ':' . $base['id'];
    $posts[] = $fresh($k, (string)$base['published']) ? $base + $get() : $reuse($base);
  }
  return [$posts, $followers];
}

// Fetch everything that has a key. Returns the errors (platform => message). Uses a lock so two page views
// never fetch at once.
// Is a background fetch due? (The Stats page never fetches while you wait: it shows the saved numbers and asks
// admin/stats-refresh.php to fetch in the background. Duck, Nov 28: the page took forever to open.)
function dtm_an_refresh_due(): bool {
  $cfg = dtm_an_cfg();
  if ($cfg['yt'] === '' && $cfg['meta'] === '' && $cfg['tt_refresh'] === '') return false;
  return time() - (int)(dtm_an_state()['fetched'] ?? 0) >= DTM_AN_REFRESH_EVERY;
}

// $slow = false skips the slow YouTube Analytics detail and daily history (about 80 requests); the caller runs
// dtm_an_refresh_slow() after it has answered (Dec 8: Refresh sat on "Fetching..." until the host gave up).
function dtm_an_refresh(bool $force = false, bool $slow = true): array {
  $cfg = dtm_an_cfg();
  if ($cfg['yt'] === '' && $cfg['meta'] === '' && $cfg['tt_refresh'] === '') return [];
  $st = dtm_an_state();
  if (!$force && time() - (int)($st['fetched'] ?? 0) < DTM_AN_REFRESH_EVERY) return $st['errors'] ?? [];
  // Dec 9: Refresh kept saying "busy" for a whole day: the old flock lock got stuck (a fetch that never let go).
  // Now a lock folder with a time on it: a fetch older than 4 minutes (2 when Refresh is pressed) counts as dead.
  $lockDir = dtm_data_dir() . '/analytics-fetch.lockdir';
  if (!@mkdir($lockDir)) {
    $age = time() - (int)@filemtime($lockDir);
    if ($age < ($force ? 120 : 240)) return $st['errors'] ?? [];
    @rmdir($lockDir);
    if (!@mkdir($lockDir)) return $st['errors'] ?? [];
  }
  $mine = (string)@filemtime($lockDir);
  register_shutdown_function(function () use ($lockDir, $mine) { if ((string)@filemtime($lockDir) === $mine) @rmdir($lockDir); });
  @set_time_limit(120);
  $errors = []; $today = date('Y-m-d'); $fetched = []; // platforms actually fetched this cycle (for the hourly catch-up label)
  if ($cfg['yt'] !== '') {
    try { [$p, $f] = dtm_an_fetch_youtube($cfg['yt']); dtm_an_store($today, $p, $f); $fetched[] = 'youtube'; }
    catch (RuntimeException $e) { $errors['youtube'] = $e->getMessage(); }
  }
  if ($cfg['g_refresh'] !== '') {
    try { dtm_an_store($today, dtm_an_fetch_yta(), []); }
    catch (RuntimeException $e) { $errors['youtube'] = trim(($errors['youtube'] ?? '') . ' YouTube Analytics: ' . $e->getMessage()); }
  }
  $metaDue = $force || time() - (int)($st['meta_at'] ?? 0) >= DTM_AN_META_EVERY;
  if ($cfg['meta'] !== '' && $metaDue) {
    try { [$p, $f] = dtm_an_fetch_meta($cfg['meta'], $errors); dtm_an_store($today, $p, $f); $fetched[] = 'facebook'; $fetched[] = 'instagram'; }
    catch (RuntimeException $e) { $errors['facebook'] = $errors['instagram'] = $e->getMessage(); }
  } elseif ($cfg['meta'] !== '') {
    foreach (['facebook', 'instagram'] as $pl) if (isset($st['errors'][$pl])) $errors[$pl] = $st['errors'][$pl];
  }
  if ($cfg['tt_refresh'] !== '') {
    try { [$p, $f] = dtm_an_fetch_tiktok(); dtm_an_store($today, $p, $f); $fetched[] = 'tiktok'; }
    catch (RuntimeException $e) { $errors['tiktok'] = $e->getMessage(); }
  }

  dtm_json_update('analytics-state.json', fn($s) => ['fetched' => time(), 'errors' => $errors] + ($metaDue ? ['meta_at' => time()] : []) + $s);
  dtm_an_record_hour($fetched);
  clearstatcache(true, $lockDir); if ((string)@filemtime($lockDir) === $mine) @rmdir($lockDir);
  // Dec 11: the slow YouTube detail runs after the lock is let go, so a Refresh never waits behind it.
  if ($metaDue && $slow) dtm_an_refresh_slow();
  return $errors;
}

// Step by step (Dec 11, Duck: "its taking very long to fetch or isnt working"): one platform per request, so no single
// request gets near Cloudflare's 100-second limit (and this host can't answer early and keep working). The Stats page
// calls youtube, yta, meta, tiktok, finish in order, reloads, then fires slow (YouTube detail) without waiting.
const DTM_AN_STEPS = ['youtube' => 'YouTube', 'yta' => 'YouTube Analytics', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'finish' => 'Saving'];
function dtm_an_refresh_step(string $step, bool $force): void {
  $cfg = dtm_an_cfg(); $today = date('Y-m-d'); $st = dtm_an_state();
  @set_time_limit(95);
  $err = function (string $pl, ?string $msg) {
    dtm_json_update('analytics-state.json', function ($s) use ($pl, $msg) {
      $e = $s['run_errors'] ?? []; if ($msg === null) unset($e[$pl]); else $e[$pl] = $msg; $s['run_errors'] = $e; return $s; });
  };
  switch ($step) {
    case 'youtube':
      dtm_json_update('analytics-state.json', fn($s) => ['run_errors' => [], 'run_meta' => 0, 'run_at' => time()] + $s);
      if ($cfg['yt'] === '') return;
      try { [$p, $f] = dtm_an_fetch_youtube($cfg['yt']); dtm_an_store($today, $p, $f); } catch (RuntimeException $e) { $err('youtube', $e->getMessage()); }
      return;
    case 'yta':
      if ($cfg['g_refresh'] === '') return;
      try { dtm_an_store($today, dtm_an_fetch_yta(), []); }
      catch (RuntimeException $e) { $err('youtube', trim((dtm_an_state()['run_errors']['youtube'] ?? '') . ' YouTube Analytics: ' . $e->getMessage())); }
      return;
    case 'facebook':
    case 'instagram':
      if ($cfg['meta'] === '') return;
      if (!$force && time() - (int)($st['meta_at'] ?? 0) < DTM_AN_META_EVERY) {
        if (isset($st['errors'][$step])) $err($step, $st['errors'][$step]);
        return;
      }
      // Dec 11: Facebook and Instagram were one slow step (every post's insights). Now one each, and the per-post
      // insight calls get 20 seconds; posts past that keep their last numbers until the next fetch.
      $errors = [];
      try { [$p, $f] = dtm_an_fetch_meta($cfg['meta'], $errors, $step, 20); dtm_an_store($today, $p, $f); }
      catch (RuntimeException $e) { $errors[$step] = $e->getMessage(); }
      foreach ($errors as $pl => $m) $err($pl, $m);
      dtm_json_update('analytics-state.json', fn($s) => ['run_meta' => 1] + $s);
      return;
    case 'tiktok':
      if ($cfg['tt_refresh'] === '') return;
      try { [$p, $f] = dtm_an_fetch_tiktok(); dtm_an_store($today, $p, $f); } catch (RuntimeException $e) { $err('tiktok', $e->getMessage()); }
      return;
    case 'finish':
      dtm_json_update('analytics-state.json', fn($s) => ['fetched' => time(), 'errors' => $s['run_errors'] ?? []] + (!empty($s['run_meta']) ? ['meta_at' => time(), 'slow_due' => 1] : []) + $s);
      dtm_an_record_hour();
      try { require_once __DIR__ . '/episodes.php'; dtm_episodes_autopublish(); } catch (Throwable $t) {}
      return;
    case 'slow':
      if (empty(dtm_an_state()['slow_due'])) return;
      dtm_json_update('analytics-state.json', fn($s) => ['slow_due' => 0] + $s);
      ignore_user_abort(true); @set_time_limit(240);
      dtm_an_refresh_slow();
      return;
  }
}

function dtm_an_refresh_slow(): void {
  @set_time_limit(180);
  try { dtm_an_fetch_history(); } catch (Throwable $e) { /* the daily chart falls back to snapshots */ }
  try { dtm_an_fetch_yt_deep(); } catch (Throwable $e) { /* detail for Claude only; Stats works without it */ }
}

// ---------- import (TikTok, or any platform as a fallback) ----------
// Accepts CSV (header row) or JSON (a list of rows, or {"rows": [...]}). Columns: date, platform, post (id or url),
// caption, views, likes, comments, shares, followers. A row with followers and no post just sets followers.
// Returns [rows saved, errors].
function dtm_an_import(string $raw, string $defaultPlatform = 'tiktok'): array {
  $raw = trim($raw);
  if ($raw === '') return [0, ['Nothing to import.']];
  $rows = [];
  if ($raw[0] === '[' || $raw[0] === '{') {
    $j = json_decode($raw, true);
    if (!is_array($j)) return [0, ["That JSON doesn't parse."]];
    $rows = isset($j['rows']) && is_array($j['rows']) ? $j['rows'] : (array_is_list($j) ? $j : [$j]);
  } else {
    $lines = preg_split('/\r\n|\r|\n/', $raw);
    $head = array_map(fn($h) => strtolower(trim($h)), str_getcsv((string)array_shift($lines)));
    foreach ($lines as $l) if (trim($l) !== '') { $c = str_getcsv($l); $rows[] = array_combine($head, array_pad(array_slice($c, 0, count($head)), count($head), '')); }
  }
  $alias = ['post' => ['post', 'post_id', 'id', 'url', 'post_url', 'link'], 'caption' => ['caption', 'title', 'description'],
            'views' => ['views', 'plays', 'video_views'], 'shares' => ['shares', 'share_count']];
  $byDay = []; $errors = []; $n = 0;
  foreach ($rows as $i => $r) {
    if (!is_array($r)) { $errors[] = 'Row ' . ($i + 1) . ' is not a row.'; continue; }
    $r = array_change_key_case($r, CASE_LOWER);
    $get = function (string $k) use ($r, $alias) { foreach ($alias[$k] ?? [$k] as $a) if (isset($r[$a]) && $r[$a] !== '') return $r[$a]; return null; };
    $date = (string)($get('date') ?? date('Y-m-d'));
    $ts = strtotime($date);
    if ($ts === false) { $errors[] = 'Row ' . ($i + 1) . ': bad date.'; continue; }
    $date = date('Y-m-d', $ts);
    $pl = strtolower(trim((string)($get('platform') ?? $defaultPlatform)));
    if (!isset(DTM_AN_PLATFORMS[$pl])) { $errors[] = 'Row ' . ($i + 1) . ": unknown platform \"$pl\"."; continue; }
    $num = function (string $k) use ($get) { $v = $get($k); if ($v === null) return null; $v = str_replace([',', ' '], '', (string)$v);
      if (preg_match('/^([\d.]+)\s*([km])$/i', $v, $m)) return (int)round((float)$m[1] * (strtolower($m[2]) === 'k' ? 1e3 : 1e6)); return is_numeric($v) ? (int)$v : null; };
    $byDay[$date] = $byDay[$date] ?? ['posts' => [], 'followers' => []];
    if (($f = $num('followers')) !== null) $byDay[$date]['followers'][$pl] = $f;
    $post = trim((string)($get('post') ?? ''));
    if ($post !== '') {
      $id = preg_match('#/video/(\d+)#', $post, $m) ? $m[1] : (preg_match('#^https?://#', $post) ? substr(sha1($post), 0, 16) : mb_substr($post, 0, 80));
      $byDay[$date]['posts'][] = ['platform' => $pl, 'id' => $id, 'url' => preg_match('#^https?://#', $post) ? $post : null,
        'title' => ($c = $get('caption')) !== null ? mb_substr(trim((string)$c), 0, 140) : null,
        'published' => ($p = $get('published')) !== null && strtotime((string)$p) ? date('Y-m-d', strtotime((string)$p)) : null,
        'views' => $num('views'), 'likes' => $num('likes'), 'comments' => $num('comments'), 'shares' => $num('shares')];
    }
    $n++;
  }
  foreach ($byDay as $date => $d) dtm_an_store($date, $d['posts'], $d['followers']);
  return [$n, $errors];
}

// ---------- grouping: the same clip on several platforms is one "video" ----------
function dtm_an_words(string $t): array {
  $t = strtolower(preg_replace('/#\w+|https?:\S+|[^a-z0-9 ]+/i', ' ', $t));
  $stop = array_flip(['the', 'a', 'an', 'and', 'of', 'to', 'in', 'on', 'is', 'it', 'for', 'this', 'that', 'with', 'you', 'your', 'defacing', 'music', 'ep', 'shorts', 'short',
    'how', 'what', 'why', 'who', 'did', 'does', 'just', 'got', 'get', 'can', 'could', 'was', 'were', 'are', 'from', 'here', 'only', 'gets', 'have', 'has', 'had', 'they', 'their', 'his', 'her', 'not', 'but', 'all', 'out', 'up', 'watch', 'll', 'youll', 'its', 'so']);
  return array_values(array_unique(array_filter(preg_split('/\s+/', $t), fn($w) => strlen($w) > 2 && !isset($stop[$w]))));
}
// Returns post key => group key. Manual links (data/analytics-links.json) win; otherwise a best guess: a non-YouTube
// post joins the YouTube video posted within 4 days with the same length (within 3 seconds, when known) whose title
// shares the most real words (at least 2, or 1 if the lengths match to the second or it's every real word of the
// YouTube title).
function dtm_an_groups(array $posts): array {
  $links = dtm_json_read('analytics-links.json');
  $g = [];
  $yt = array_filter($posts, fn($p) => ($p['platform'] ?? '') === 'youtube');
  foreach ($posts as $k => $p) {
    if (isset($links[$k]) && $links[$k] !== '') { $g[$k] = $links[$k] === 'self' ? $k : $links[$k]; continue; }
    if (($p['platform'] ?? '') === 'youtube') { $g[$k] = $k; continue; }
    $best = null; $bestScore = -INF;
    $w = dtm_an_words((string)($p['title'] ?? ''));
    foreach ($yt as $yk => $y) {
      $pd = strtotime((string)($p['published'] ?? '')); $yd = strtotime((string)($y['published'] ?? ''));
      if ($pd && $yd && abs($pd - $yd) > 4 * 86400) continue;
      $yw = dtm_an_words((string)($y['title'] ?? ''));
      if (!$yw) continue;
      // Dec 2 (Duck: "this shit is a useless mess"): one shared word like "how" pulled unrelated clips together.
      // Now the lengths must match when both are known, and it takes 2 shared real words (1 if the lengths match to the second).
      $ps = (int)($p['seconds'] ?? 0); $ys = (int)($y['seconds'] ?? 0);
      $lenKnown = $ps > 0 && $ys > 0;
      if ($lenKnown && abs($ps - $ys) > 3) continue;
      $shared = count(array_intersect($w, $yw));
      $sameLen = $lenKnown && abs($ps - $ys) <= 1;
      $close = $pd && $yd && abs($pd - $yd) <= 2 * 86400;
      // Captions often share no words with the YouTube title ("57,000 vinyl copies..."), so the same length to the
      // second, posted within 2 days, is enough on its own.
      if ($shared < 2 && !($shared >= 1 && ($sameLen || $shared === count($yw))) && !($sameLen && $close)) continue;
      $score = $shared + $shared / max(count($w), count($yw)) - ($lenKnown ? abs($ps - $ys) * 0.01 : 0.5);
      if ($score > $bestScore) { $bestScore = $score; $best = $yk; }
    }
    $g[$k] = $best ?? $k;
  }
  foreach ($g as $k => $to) if (!isset($posts[$to])) $g[$k] = $k; // a link to a post we no longer have
  return $g;
}

// ---------- TikTok (Login Kit + Display API: user.info.basic, user.info.stats, video.list) ----------
// Duck makes an app at developers.tiktok.com, pastes its Client key and Client secret on the Analytics page, then
// clicks Connect TikTok (admin/analytics-tiktok.php) and logs in once. The refresh token (good for a year, renewed on
// every use) lives in ../dtm-secrets.php; the day-long access token is fetched fresh on each refresh.
const DTM_TT_SCOPES = 'user.info.basic,user.info.stats,video.list';
function dtm_an_tt_redirect(): string { return 'https://defacingthemusic.com/admin/analytics-tiktok.php'; }

// POST to TikTok. $form: form-encoded body, or $json: JSON body. Errors never include tokens.
function dtm_an_post(string $url, array $form = [], ?array $json = null, array $headers = []): array {
  $body = $json !== null ? json_encode($json) : http_build_query($form);
  $headers[] = $json !== null ? 'Content-Type: application/json' : 'Content-Type: application/x-www-form-urlencoded';
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
    CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $headers, CURLOPT_USERAGENT => 'DefacingTheMusic/1.0 (analytics)']);
  $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $cerr = curl_error($ch); curl_close($ch);
  if ($res === false) throw new RuntimeException('Could not reach TikTok (' . ($cerr ?: 'network error') . ').');
  $j = json_decode((string)$res, true);
  if (!is_array($j)) throw new RuntimeException("TikTok sent back something unreadable (HTTP $code).");
  $e = $j['error'] ?? null;
  if (is_array($e) && ($e['code'] ?? 'ok') !== 'ok') throw new RuntimeException('TikTok: ' . ($e['message'] ?? $e['code']));
  if (is_string($e) && $e !== '') throw new RuntimeException('TikTok: ' . ($j['error_description'] ?? $e));
  if ($code >= 400) throw new RuntimeException("TikTok said no (HTTP $code).");
  return $j;
}
function dtm_an_tt_get(string $url, string $access): array {
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $access]]);
  $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
  $j = json_decode((string)$res, true);
  if (!is_array($j)) throw new RuntimeException("TikTok sent back something unreadable (HTTP $code).");
  if (($j['error']['code'] ?? 'ok') !== 'ok') throw new RuntimeException('TikTok: ' . ($j['error']['message'] ?? $j['error']['code']));
  return $j;
}
// Trade a login code (or the saved refresh token) for tokens; saves the new refresh token. Returns the access token.
function dtm_an_tt_tokens(array $grant): string {
  $cfg = dtm_an_cfg();
  if ($cfg['tt_key'] === '' || $cfg['tt_secret'] === '') throw new RuntimeException('Paste the TikTok Client key and Client secret first.');
  $j = dtm_an_post('https://open.tiktokapis.com/v2/oauth/token/', ['client_key' => $cfg['tt_key'], 'client_secret' => $cfg['tt_secret']] + $grant);
  if (empty($j['access_token'])) throw new RuntimeException('TikTok did not send a login token back.');
  if (!empty($j['refresh_token']) && $j['refresh_token'] !== $cfg['tt_refresh']) {
    $err = dtm_an_save_secrets(['tiktok_refresh_token' => (string)$j['refresh_token']]);
    if ($err !== '') throw new RuntimeException($err);
  }
  return (string)$j['access_token'];
}
function dtm_an_fetch_tiktok(): array {
  $cfg = dtm_an_cfg();
  $access = dtm_an_tt_tokens(['grant_type' => 'refresh_token', 'refresh_token' => $cfg['tt_refresh']]);
  $u = dtm_an_tt_get('https://open.tiktokapis.com/v2/user/info/?fields=follower_count,display_name', $access);
  $followers = ['tiktok' => isset($u['data']['user']['follower_count']) ? (int)$u['data']['user']['follower_count'] : null];
  $posts = []; $cursor = null;
  for ($i = 0; $i < 10; $i++) {
    $j = dtm_an_post('https://open.tiktokapis.com/v2/video/list/?fields=id,title,video_description,create_time,share_url,cover_image_url,duration,view_count,like_count,comment_count,share_count',
      [], ['max_count' => 20] + ($cursor !== null ? ['cursor' => $cursor] : []), ['Authorization: Bearer ' . $access]);
    foreach ($j['data']['videos'] ?? [] as $v) {
      $title = trim((string)($v['title'] ?? '')) ?: trim((string)($v['video_description'] ?? ''));
      $posts[] = ['platform' => 'tiktok', 'id' => (string)$v['id'], 'title' => mb_substr($title, 0, 140), 'url' => (string)($v['share_url'] ?? ''),
        'published' => !empty($v['create_time']) ? date('Y-m-d', (int)$v['create_time']) : null, 'seconds' => isset($v['duration']) ? (int)$v['duration'] : null,
        'views' => isset($v['view_count']) ? (int)$v['view_count'] : null, 'likes' => isset($v['like_count']) ? (int)$v['like_count'] : null,
        'comments' => isset($v['comment_count']) ? (int)$v['comment_count'] : null, 'shares' => isset($v['share_count']) ? (int)$v['share_count'] : null,
        'seen' => time(), 'thumb' => (string)($v['cover_image_url'] ?? '')];
    }
    if (empty($j['data']['has_more'])) break;
    $cursor = $j['data']['cursor'] ?? null;
    if ($cursor === null) break;
  }
  return [$posts, $followers];
}

// ---------- YouTube Analytics (Google sign-in): shares and watch time per video ----------
// Uses the shared Google OAuth client (google_client_id, plus google_client_secret pasted on the Stats page). Duck
// clicks Connect YouTube Analytics (admin/analytics-google.php) once; the refresh token lives in ../dtm-secrets.php.
// Dec 10: + youtube.readonly so admin > Calendar can see scheduled and private uploads (Reconnect once).
const DTM_YTA_SCOPE = 'https://www.googleapis.com/auth/yt-analytics.readonly https://www.googleapis.com/auth/youtube.readonly';
function dtm_an_g_redirect(): string { return 'https://defacingthemusic.com/admin/analytics-google.php'; }
function dtm_an_g_tokens(array $grant): string {
  $cfg = dtm_an_cfg();
  if ($cfg['g_id'] === '' || $cfg['g_secret'] === '') throw new RuntimeException('Paste the Google client secret first.');
  $j = dtm_an_post('https://oauth2.googleapis.com/token', ['client_id' => $cfg['g_id'], 'client_secret' => $cfg['g_secret']] + $grant);
  if (empty($j['access_token'])) throw new RuntimeException('Google did not send a login token back.');
  if (!empty($j['refresh_token']) && $j['refresh_token'] !== $cfg['g_refresh']) {
    $err = dtm_an_save_secrets(['youtube_analytics_refresh_token' => (string)$j['refresh_token']]);
    if ($err !== '') throw new RuntimeException($err);
  }
  return (string)$j['access_token'];
}
function dtm_an_fetch_yta(): array {
  $cfg = dtm_an_cfg();
  $access = dtm_an_g_tokens(['grant_type' => 'refresh_token', 'refresh_token' => $cfg['g_refresh']]);
  $j = dtm_an_tt_get('https://youtubeanalytics.googleapis.com/v2/reports?' . http_build_query([
    'ids' => 'channel==MINE', 'startDate' => '2026-01-01', 'endDate' => date('Y-m-d'),
    'metrics' => 'views,shares,estimatedMinutesWatched,averageViewDuration,subscribersGained', 'dimensions' => 'video', 'sort' => '-views', 'maxResults' => 200]), $access);
  $posts = [];
  foreach ($j['rows'] ?? [] as $r) {
    $posts[] = ['platform' => 'youtube', 'id' => (string)$r[0], 'shares' => (int)$r[2], 'watch_minutes' => (int)$r[3], 'avg_seconds' => (int)$r[4], 'new_followers' => (int)$r[5]];
  }
  return $posts;
}

// ---------- hourly history (the 48-hour chart) ----------
// Every fetch adds one point: each post's lifetime views at that moment, plus which platforms were actually
// fetched this cycle (Meta and TikTok don't run every hour; a point can be "mostly carried forward" with only
// YouTube fresh). Kept for 14 days.
function dtm_an_record_hour(array $fetched = []): void {
  $v = [];
  foreach (dtm_an_latest()['posts'] as $k => $p) if (isset($p['views']) && $p['views'] !== null) $v[$k] = (int)$p['views'];
  if (!$v) return;
  $now = time();
  dtm_json_update('analytics-hourly.json', function ($h) use ($v, $now, $fetched) {
    $h = array_values(array_filter($h, fn($x) => ($x['t'] ?? 0) > $now - DTM_AN_HOURLY_KEEP));
    $h[] = ['t' => $now, 'v' => $v, 'f' => array_values(array_unique($fetched))];
    return $h;
  });
}
// Views gained per hour for the last $hours hours, for the posts $keep() accepts.
// Returns [hour start ts => ['v' => views or null, 'catchup' => null or ['gap_hours' => float, 'since' => ts]]].
//
// Honest rule (DTM-ANALYTICS-2, Duck Nov 30: no fabricated flat plateau): every check's gained views (the diff
// against the PREVIOUS check) land entirely on the hour the LATER check happened in. We never spread a delta
// across the hours it covers. If the two checks are within about 90 minutes of each other, that's normal
// hourly cadence and the hour just shows the real number. If the gap is longer (a missed hour, a stale ping,
// Meta's 3-hour cadence catching up several platforms at once), the hour the check landed in is marked a
// "catchup": it carries the whole delta, but tagged with how long the gap was, so it reads as "these views
// arrived in one check after a gap" instead of a steady rate. Every hour strictly between the two checks that
// got no check of its own stays null (a gap on the chart), never zero, never an invented average.
function dtm_an_hourly(int $hours, callable $keep): array {
  dtm_an_hourly_rebase();
  $end = (int)(floor(time() / 3600) * 3600) + 3600; $start = $end - $hours * 3600;
  $b = []; for ($t = $start; $t < $end; $t += 3600) $b[$t] = ['v' => null, 'catchup' => null];
  $h = dtm_json_read('analytics-hourly.json');
  usort($h, fn($a, $c) => $a['t'] <=> $c['t']);
  for ($i = 1; $i < count($h); $i++) {
    $a = $h[$i - 1]; $c = $h[$i];
    if ($c['t'] <= $start) continue;
    $g = 0;
    foreach ($c['v'] as $k => $n) if (isset($a['v'][$k]) && $keep($k)) $g += max(0, $n - $a['v'][$k]);
    $bucket = (int)(floor($c['t'] / 3600) * 3600);
    if (!isset($b[$bucket])) continue;
    $gapSec = $c['t'] - $a['t'];
    // The whole delta lands on the later check's hour; never smeared across the hours in between.
    $b[$bucket]['v'] = ($b[$bucket]['v'] ?? 0) + $g;
    if ($gapSec > 5400) { // more than ~90 minutes since the previous check: this hour is a catch-up, not a normal rate
      $b[$bucket]['catchup'] = ['gap_hours' => round($gapSec / 3600, 1), 'since' => (int)$a['t'], 'fetched' => $c['f'] ?? []];
    }
  }
  // Hours after the last check aren't zero, they're unknown: leave them off the end.
  // Same for the hours before the first check (Nov 26: the line sat on zero for the day and a half before tracking began).
  $last = $h ? (int)end($h)['t'] : 0;
  $first = $h ? (int)(floor((int)$h[0]['t'] / 3600) * 3600) : PHP_INT_MAX;
  // Keep all 48 hours on the axis; unknown hours are null (drawn as a gap, not as zero or a smeared average).
  foreach ($b as $t => $x) {
    if ($t > $last || $t < $first) { $b[$t]['v'] = null; $b[$t]['catchup'] = null; }
    elseif ($x['v'] !== null) { $b[$t]['v'] = (int)round($x['v']); }
  }
  return $b;
}
// Facebook views switched to the dashboard's own "Views" metric on Nov 26, which jumped every Facebook post at once
// and showed up as a fake 2,000-view hour. Rebase: drop Facebook numbers from the hourly points taken before the switch.
function dtm_an_hourly_rebase(): void {
  if (!empty(dtm_an_state()['fb_rebased'])) return;
  try {
    dtm_json_update('analytics-hourly.json', function ($h) {
      foreach ($h as &$pt) foreach (array_keys($pt['v'] ?? []) as $k) if (str_starts_with($k, 'facebook:')) unset($pt['v'][$k]);
      return $h;
    });
    dtm_json_update('analytics-state.json', fn($s) => ['fb_rebased' => time()] + $s);
  } catch (RuntimeException $e) {}
}
// Last successful check (from analytics-hourly.json, the same points the chart reads) and whether it's gone
// stale (no check in about 90 minutes: the Stats page isn't open and the hourly ping isn't reliably running).
function dtm_an_last_check(): array {
  $h = dtm_json_read('analytics-hourly.json');
  if (!$h) return ['at' => 0, 'stale' => true];
  usort($h, fn($a, $c) => $a['t'] <=> $c['t']);
  $at = (int)end($h)['t'];
  return ['at' => $at, 'stale' => $at < time() - 5400];
}

function dtm_an_hourly(int $hours, callable $keep): array {
  dtm_an_hourly_rebase();
  $end = (int)(floor(time() / 3600) * 3600) + 3600; $start = $end - $hours * 3600;
  $h = dtm_json_read('analytics-hourly.json');
  usort($h, fn($a, $c) => $a['t'] <=> $c['t']);
  // Dec 20 (Duck: "it shouldn't ever be blank, just connect the points you have"): each pair of checks gives a rate
  // (views per hour) placed at the middle of the time between them; each hour on the chart reads the line drawn
  // through those points. Long gaps become a straight slope between real readings instead of a flat block or a hole.
  $pts = [];
  for ($i = 1; $i < count($h); $i++) {
    $a = $h[$i - 1]; $c = $h[$i]; $span = (int)$c['t'] - (int)$a['t'];
    if ($span < 600) continue;
    $g = 0;
    foreach ($c['v'] as $k => $n) if (isset($a['v'][$k]) && $keep($k)) $g += max(0, $n - $a['v'][$k]);
    $pts[] = [((int)$a['t'] + (int)$c['t']) / 2, $g * 3600 / $span];
  }
  $last = $h ? (int)end($h)['t'] : 0;
  $first = $h ? (int)$h[0]['t'] : PHP_INT_MAX;
  $b = [];
  for ($t = $start; $t < $end; $t += 3600) {
    // Only hours that are over and after tracking began (Dec 20: the unfinished current hour drew a fake drop).
    if (!$pts || $t + 3600 > $last || $t + 3600 <= $first) { $b[$t] = null; continue; }
    $x = $t + 1800; $v = null;
    if ($x <= $pts[0][0]) $v = $pts[0][1];
    elseif ($x >= $pts[count($pts) - 1][0]) $v = $pts[count($pts) - 1][1];
    else for ($j = 1; $j < count($pts); $j++) if ($x <= $pts[$j][0]) {
      [$x0, $y0] = $pts[$j - 1]; [$x1, $y1] = $pts[$j];
      $v = $x1 > $x0 ? $y0 + ($y1 - $y0) * ($x - $x0) / ($x1 - $x0) : $y1; break;
    }
    $b[$t] = (int)round($v);
  }
  return $b;
}

// ---------- daily history straight from the platforms (Nov 26, Duck: "why arent u tracking views right? youtube and
// the other platforms show the type of chart i want") ----------
// YouTube Analytics (views by day), the Facebook Page (page_media_view by day) and Instagram (views per day) keep their
// own day-by-day history back to the start, so the daily charts use that instead of the site's own snapshots.
// Stored in data/analytics-daily.json as platform => date => views. TikTok has no daily history in its API, so its
// days come from the site's snapshots. Hour-by-hour isn't offered by any of them; that line is the site's own checks.
function dtm_an_meta_page(string $token): array {
  try {
    $acc = dtm_an_meta('me/accounts', ['fields' => 'name,access_token', 'limit' => 100], $token);
    foreach ($acc['data'] ?? [] as $p) if (stripos((string)($p['name'] ?? ''), 'defacing') !== false && !empty($p['access_token'])) { $token = (string)$p['access_token']; break; }
  } catch (RuntimeException $e) {}
  $me = dtm_an_meta('me', ['fields' => 'id,name,instagram_business_account{id}'], $token);
  return [$token, (string)($me['id'] ?? ''), (string)($me['instagram_business_account']['id'] ?? '')];
}
// ---------- YouTube detail for Claude (Duck, Dec 2: "is there a way we can get you to be able to pull all this info
// yourself so i dont have to report it to u") ----------
// Per video, from YouTube Analytics (the same Google sign-in): where the views came from (Shorts feed, ads, search,
// channel page...), average % watched and engaged views. Saved in data/analytics-yt-deep.json, fetched with the
// Facebook cycle (every 3 hours, or on Refresh). Analytics numbers run about a day behind Studio.
// Also: retention curve and views per day (newest 15), and who watches (age/gender, country, device, subscribed,
// channel traffic sources, last 28 days). This is YouTube's official Analytics API with Duck's own sign-in: read-only,
// about 80 requests every 3 hours, far under the daily quota, and nothing touches the channel itself.
// "Stayed to watch / swiped away" is Studio-only; YouTube doesn't give it to outside apps.
const DTM_YT_SOURCES = ['SHORTS' => 'Shorts feed', 'ADVERTISING' => 'Ads', 'YT_SEARCH' => 'Search', 'YT_CHANNEL' => 'Channel page',
  'SUBSCRIBER' => 'Subscriptions', 'NOTIFICATION' => 'Notifications', 'RELATED_VIDEO' => 'Suggested', 'BROWSE' => 'Home/browse',
  'EXT_URL' => 'Outside links', 'NO_LINK_OTHER' => 'Direct/unknown', 'PLAYLIST' => 'Playlists', 'HASHTAGS' => 'Hashtag pages',
  'END_SCREEN' => 'End screens', 'YT_OTHER_PAGE' => 'Other YouTube', 'SOUND_PAGE' => 'Sound pages'];
function dtm_an_yt_deep(): array { return dtm_json_read('analytics-yt-deep.json'); }
function dtm_an_fetch_yt_deep(): void {
  $cfg = dtm_an_cfg();
  if ($cfg['g_refresh'] === '') return;
  $access = dtm_an_g_tokens(['grant_type' => 'refresh_token', 'refresh_token' => $cfg['g_refresh']]);
  $base = ['ids' => 'channel==MINE', 'startDate' => '2026-01-01', 'endDate' => date('Y-m-d')];
  $url = fn(array $q) => 'https://youtubeanalytics.googleapis.com/v2/reports?' . http_build_query($base + $q);
  $out = []; $errs = [];
  // Average % watched and engaged views (engagedViews is newer; if YouTube refuses it, ask without it).
  foreach (['views,averageViewPercentage,engagedViews', 'views,averageViewPercentage'] as $m) {
    try {
      $j = dtm_an_tt_get($url(['metrics' => $m, 'dimensions' => 'video', 'sort' => '-views', 'maxResults' => 200]), $access);
      foreach ($j['rows'] ?? [] as $r) $out[(string)$r[0]] = ['avg_pct' => round((float)$r[2], 1)] + (isset($r[3]) ? ['engaged' => (int)$r[3]] : []);
      break;
    } catch (RuntimeException $e) { $errs[] = 'watched %: ' . preg_replace('/^TikTok: /', '', $e->getMessage()); }
  }
  // Where the views came from, one request per video (newest 40).
  $ids = [];
  foreach (dtm_an_latest()['posts'] as $p) if (($p['platform'] ?? '') === 'youtube') $ids[(string)$p['id']] = (string)($p['published'] ?? '');
  arsort($ids);
  foreach (array_slice(array_keys($ids), 0, 40) as $id) {
    try {
      $j = dtm_an_tt_get($url(['metrics' => 'views', 'dimensions' => 'insightTrafficSourceType', 'filters' => 'video==' . $id, 'sort' => '-views']), $access);
      $src = [];
      foreach ($j['rows'] ?? [] as $r) if ((int)$r[1] > 0) $src[(string)$r[0]] = (int)$r[1];
      $out[$id]['sources'] = $src;
    } catch (RuntimeException $e) { $errs[] = 'sources: ' . preg_replace('/^TikTok: /', '', $e->getMessage()); break; }
  }
  // Retention curve (share of viewers still watching at each point; over 100% means rewatches) and views per day
  // for the last 14 days, newest 15 videos.
  $since = date('Y-m-d', strtotime('-14 days'));
  foreach (array_slice(array_keys($ids), 0, 15) as $id) {
    try {
      $j = dtm_an_tt_get($url(['metrics' => 'audienceWatchRatio', 'dimensions' => 'elapsedVideoTimeRatio', 'filters' => 'video==' . $id]), $access);
      $curve = [];
      foreach ($j['rows'] ?? [] as $r) $curve[(string)round((float)$r[0] * 100)] = round((float)$r[1] * 100);
      if ($curve) $out[$id]['retention'] = $curve;
    } catch (RuntimeException $e) { $errs[] = 'retention: ' . preg_replace('/^TikTok: /', '', $e->getMessage()); }
    try {
      $j = dtm_an_tt_get($url(['startDate' => $since, 'metrics' => 'views', 'dimensions' => 'day', 'filters' => 'video==' . $id, 'sort' => 'day']), $access);
      $days = [];
      foreach ($j['rows'] ?? [] as $r) $days[(string)$r[0]] = (int)$r[1];
      if ($days) $out[$id]['days'] = $days;
    } catch (RuntimeException $e) { $errs[] = 'views by day: ' . preg_replace('/^TikTok: /', '', $e->getMessage()); }
  }
  // Who watches, whole channel, last 28 days.
  $aud = [];
  $q28 = ['startDate' => date('Y-m-d', strtotime('-28 days'))];
  $chan = [
    'age_gender' => ['metrics' => 'viewerPercentage', 'dimensions' => 'ageGroup,gender', 'sort' => '-viewerPercentage'],
    'country' => ['metrics' => 'views', 'dimensions' => 'country', 'sort' => '-views', 'maxResults' => 10],
    'device' => ['metrics' => 'views', 'dimensions' => 'deviceType', 'sort' => '-views'],
    'subscribed' => ['metrics' => 'views', 'dimensions' => 'subscribedStatus'],
    'sources' => ['metrics' => 'views', 'dimensions' => 'insightTrafficSourceType', 'sort' => '-views'],
  ];
  foreach ($chan as $name => $q) {
    try {
      $j = dtm_an_tt_get($url($q28 + $q), $access);
      foreach ($j['rows'] ?? [] as $r) $aud[$name][implode(' ', array_slice($r, 0, count($r) - 1))] = is_float($r[count($r) - 1] + 0) ? round((float)end($r), 1) : (int)end($r);
    } catch (RuntimeException $e) { $errs[] = $name . ': ' . preg_replace('/^TikTok: /', '', $e->getMessage()); }
  }
  dtm_json_update('analytics-yt-deep.json', fn($d) => ['at' => time(), 'videos' => $out ?: ($d['videos'] ?? []), 'audience' => $aud ?: ($d['audience'] ?? []), 'errors' => array_values(array_unique($errs))]);
}
// Views a post had at a given time, from the hourly checks (null if the checks don't cover it).
function dtm_an_views_at(string $key, int $t): ?int {
  static $h = null; $h ??= dtm_json_read('analytics-hourly.json');
  $best = null; $gap = PHP_INT_MAX;
  foreach ($h as $pt) {
    if (!isset($pt['v'][$key])) continue;
    $g = abs((int)$pt['t'] - $t);
    if ($g < $gap) { $gap = $g; $best = (int)$pt['v'][$key]; }
  }
  return $gap <= 2 * 3600 ? $best : null;
}
function dtm_an_daily(): array { return dtm_json_read('analytics-daily.json'); }
function dtm_an_fetch_history(): void {
  $cfg = dtm_an_cfg(); $got = [];
  $since = date('Y-m-d', strtotime('-88 days')); $today = date('Y-m-d');
  if ($cfg['g_refresh'] !== '') {
    try {
      $access = dtm_an_g_tokens(['grant_type' => 'refresh_token', 'refresh_token' => $cfg['g_refresh']]);
      $j = dtm_an_tt_get('https://youtubeanalytics.googleapis.com/v2/reports?' . http_build_query(['ids' => 'channel==MINE', 'startDate' => '2026-01-01', 'endDate' => $today, 'metrics' => 'views', 'dimensions' => 'day', 'sort' => 'day']), $access);
      foreach ($j['rows'] ?? [] as $r) $got['youtube'][(string)$r[0]] = (int)$r[1];
    } catch (RuntimeException $e) {}
  }
  if ($cfg['meta'] !== '') {
    try {
      [$tok, $pageId, $igId] = dtm_an_meta_page($cfg['meta']);
      foreach (['page_media_view', 'page_video_views'] as $m) {
        try {
          $r = dtm_an_meta($pageId . '/insights', ['metric' => $m, 'period' => 'day', 'since' => $since, 'until' => date('Y-m-d', strtotime('+1 day'))], $tok);
          $rows = [];
          foreach ($r['data'][0]['values'] ?? [] as $v) if (is_numeric($v['value'] ?? null)) $rows[date('Y-m-d', strtotime((string)$v['end_time']) - 86400)] = (int)$v['value'];
          if (array_sum($rows) > 0) { $got['facebook'] = $rows; break; }
        } catch (RuntimeException $e) {}
      }
      if ($igId !== '') {
        // Instagram gives views per day only one day at a time; fetch the days we don't have yet (plus the last 2).
        $have = dtm_an_daily()['instagram'] ?? [];
        for ($d = strtotime('-29 days'); $d <= time(); $d += 86400) {
          $day = date('Y-m-d', $d);
          if (isset($have[$day]) && $day < date('Y-m-d', strtotime('-2 days'))) continue;
          try {
            $r = dtm_an_meta($igId . '/insights', ['metric' => 'views', 'period' => 'day', 'metric_type' => 'total_value', 'since' => $d, 'until' => $d + 86400], $tok);
            $v = $r['data'][0]['total_value']['value'] ?? null;
            if (is_numeric($v)) $got['instagram'][$day] = (int)$v;
          } catch (RuntimeException $e) { break; }
        }
      }
    } catch (RuntimeException $e) {}
  }
  if ($got) dtm_json_update('analytics-daily.json', function ($d) use ($got) { foreach ($got as $pl => $rows) $d[$pl] = $rows + ($d[$pl] ?? []); foreach ($d as &$r) ksort($r); return $d; });
}

// Line graph (Duck, Nov 26: "i didnt want a bar chart, i wanted a line graph"): an SVG line + soft fill, with
// invisible hover columns on top that show a dot and the exact number.
// $pts: [label, value or null, mark] where mark is null, 'catchup' (this point's value is a delta that arrived
// after a gap, not a real per-hour rate) or 'stale' (a trailing point after the last real check: not a gap in
// the middle of the line, but the right edge trailing off with no fresh data yet).
function dtm_an_line(array $pts, string $aria): string {
  $n = count($pts); if ($n < 1) return '';
  $pts = array_values(array_map(fn($p) => $p + [2 => null], $pts));
  $vals = array_filter(array_column($pts, 1), fn($v) => $v !== null);
  $max = max(1, $vals ? max($vals) : 1);
  $x = fn($i) => $n === 1 ? 500 : round($i / ($n - 1) * 1000, 2);
  $y = fn($v) => round(100 - $v / $max * 92, 2);
  // One line + fill per run of known values; unknown (null) points are gaps.
  $paths = ''; $run = [];
  $flush = function () use (&$run, &$paths, $x, $y) {
    if (!$run) return;
    $d = ''; foreach ($run as $k => [$i, $v]) $d .= ($k ? ' L' : 'M') . $x($i) . ' ' . $y($v);
    if (count($run) === 1) $d .= ' L' . ($x($run[0][0]) + 0.01) . ' ' . $y($run[0][1]);
    $paths .= '<path d="' . $d . ' L' . $x(end($run)[0]) . ' 100 L' . $x($run[0][0]) . ' 100 Z" class="an-area"/><path d="' . $d . '" class="an-stroke"/>';
    $run = [];
  };
  foreach ($pts as $i => [$l, $v]) { if ($v === null) $flush(); else $run[] = [$i, $v]; }
  $flush();
  // Shade the stretch before the first known point ("not tracked yet") and, separately, a trailing stretch of
  // "stale" marked points at the right edge (a stale collector: the chart's right side just hasn't checked in
  // yet, which is different from "not tracked yet" and must not be drawn as if it were current).
  $firstKnown = null; foreach ($pts as $i => [$l, $v]) if ($v !== null) { $firstKnown = $i; break; }
  $pre = ($firstKnown !== null && $firstKnown > 0 && $n > 1) ? round($firstKnown / ($n - 1) * 100, 2) : 0;
  $staleFrom = null; foreach ($pts as $i => $p) if (($p[2] ?? null) === 'stale') { $staleFrom = $i; break; }
  $post = ($staleFrom !== null && $n > 1) ? round(100 - $staleFrom / ($n - 1) * 100, 2) : 0;
  $o = '<div class="an-line" role="img" aria-label="' . h($aria) . '"><span class="an-ymax">' . number_format($max) . '</span>'
     . ($pre > 0 ? '<div class="an-untracked" style="width:' . $pre . '%"><span>not tracked yet</span></div>' : '')
     . ($post > 0 ? '<div class="an-stale" style="width:' . $post . '%"><span>no check yet, stale</span></div>' : '')
     . '<svg viewBox="0 0 1000 100" preserveAspectRatio="none" aria-hidden="true">'
     . '<line x1="0" y1="8" x2="1000" y2="8" class="an-grid"/><line x1="0" y1="54" x2="1000" y2="54" class="an-grid"/>'
     . $paths . '</svg><div class="an-hits">';
  foreach ($pts as $i => [$l, $v, $mark]) {
    $tip = $v === null ? 'not tracked' : (number_format($v) . ' views' . ($mark === 'catchup' ? ' (catch-up after a gap, not a real hourly rate)' : ''));
    $o .= '<div class="an-hit' . ($mark ? ' an-hit-' . h($mark) : '') . '" tabindex="0" style="--x:' . ($n === 1 ? 50 : round($i / ($n - 1) * 100, 3)) . '%;--y:' . ($v === null ? 0 : round($v / $max * 92, 2)) . '%">'
        . ($v === null ? '' : '<b></b>') . '<span class="an-tip">' . h($l) . ': ' . h($tip) . '</span></div>';
  }
  return $o . '</div></div>';
}

// Thumbnail for a video group (Duck, Dec 2: "a little thumbnail of each video... newest first"). YouTube gives a
// public picture for every video; Shorts use the 4:3 one cropped to the vertical frame in the middle.
function dtm_an_thumb(array $groupPosts): array {
  $sec = 0; foreach ($groupPosts as $p) $sec = max($sec, (int)($p['seconds'] ?? 0));
  $short = $sec === 0 || $sec <= 180;
  foreach (['youtube', 'instagram', 'tiktok', 'facebook'] as $pl) foreach ($groupPosts as $p)
    if (($p['platform'] ?? '') === $pl && !empty($p['thumb']) && str_starts_with((string)$p['thumb'], 'https://')) {
      $u = (string)$p['thumb'];
      if ($pl === 'youtube' && $short) $u = preg_replace('#/(mq|sd|maxres)default\.jpg#', '/hqdefault.jpg', $u);
      return ['url' => $u, 'short' => $short];
    }
  foreach ($groupPosts as $p) if (($p['platform'] ?? '') === 'youtube' && preg_match('/^[\w-]{11}$/', (string)($p['id'] ?? ''))) {
    $short = (int)($p['seconds'] ?? 999) <= 180;
    return ['url' => 'https://i.ytimg.com/vi/' . $p['id'] . ($short ? '/hqdefault.jpg' : '/mqdefault.jpg'), 'short' => $short];
  }
  $sec = 0; foreach ($groupPosts as $p) $sec = max($sec, (int)($p['seconds'] ?? 0));
  return ['url' => '', 'short' => $sec > 0 && $sec <= 180];
}

// When each post actually went live (Dec 4, Duck: the GTA #1 Short showed 3rd, under older videos). YouTube's
// publishedAt for a scheduled video is when it was uploaded, not when it went public, so a Short scheduled on Dec 1
// that went public later sorted as Dec 1. A public-only API can't see a video until it goes live, so the first
// hourly check that has a post is when it went live (to the hour). Only trusted when the post is missing from the
// oldest hourly check (otherwise it was already up before tracking began). Returns post key => timestamp.
function dtm_an_live_times(array $posts): array {
  static $h = null; $h ??= dtm_json_read('analytics-hourly.json');
  $pts = $h; usort($pts, fn($a, $b) => ($a['t'] ?? 0) <=> ($b['t'] ?? 0));
  $first = [];
  foreach ($pts as $pt) foreach (array_keys($pt['v'] ?? []) as $k) if (!isset($first[$k])) $first[$k] = (int)$pt['t'];
  $oldest = $pts ? array_keys($pts[0]['v'] ?? []) : [];
  $oldest = array_flip($oldest);
  $out = [];
  foreach ($posts as $k => $p) {
    $pub = !empty($p['published']) ? (int)strtotime((string)$p['published']) : 0;
    $seen = (isset($first[$k]) && !isset($oldest[$k])) ? $first[$k] : 0;
    $out[$k] = max($pub, $seen);
  }
  return $out;
}
