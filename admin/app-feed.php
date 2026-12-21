<?php
// Stats for the Duck and Rabbit phone app (theduckandrabbit.com/admin, Duck Dec 3: "being able to view... in this
// app"). That app's server POSTs here with the app key (X-App-Key) and draws the numbers itself: followers, totals,
// the 48-hour views line, and the videos newest first, same numbers as admin > Stats. Read-only: nothing can be
// changed from here. The key is made on Stats > "Duck and Rabbit app"; only its sha256 is kept (data/app-feed.json).
// Wrong keys: 5 in 15 minutes locks that address out for 15 minutes (its own list, never the login's).
require __DIR__ . '/../lib/analytics.php';
header('Content-Type: application/json');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('{"ok":false,"error":"POST only"}'); }
$ip = dtm_ip(); $now = time();
$fails = dtm_json_read('throttle-appfeed.json');
if (($fails[$ip]['n'] ?? 0) >= 5 && $now - (int)$fails[$ip]['t'] < 900) { http_response_code(429); exit('{"ok":false,"error":"Too many wrong keys. Try again in 15 minutes."}'); }
$want = (string)(dtm_json_read('app-feed.json')['hash'] ?? '');
$got = (string)($_SERVER['HTTP_X_APP_KEY'] ?? '');
if ($want === '' || $got === '' || !hash_equals($want, hash('sha256', $got))) {
  dtm_json_update('throttle-appfeed.json', function ($t) use ($ip, $now) {
    foreach ($t as $k => $r) if ($now - $r['t'] > 900) unset($t[$k]);
    $t[$ip] = ['n' => ($t[$ip]['n'] ?? 0) + 1, 't' => $now]; return $t; });
  http_response_code(403);
  exit(json_encode(['ok' => false, 'error' => $want === '' ? 'No app key made in Defacing the Music yet.' : 'Wrong key.']));
}
// Answer with what Stats already has, then refresh after the answer is sent, so the
// phone never waits on YouTube/Meta/TikTok (that wait read as "nothing happens", Dec 4).
// Only a site that has never fetched refreshes first.
$refreshAfter = false;
try { if (dtm_an_refresh_due()) { if ((int)(dtm_an_state()['fetched'] ?? 0) === 0) dtm_an_refresh(); else $refreshAfter = true; } } catch (Throwable $e) { /* show what we have */ }

$st = dtm_an_state();
$latest = dtm_an_latest();
$posts = $latest['posts'];
$groups = dtm_an_groups($posts);
$tot = array_fill_keys(array_keys(DTM_AN_METRICS), 0);
foreach ($posts as $p) foreach ($tot as $m => $_) $tot[$m] += (int)($p[$m] ?? 0);
// Same as Stats: Facebook's Page views count the whole Page, so its total uses those when bigger.
$fbPage = array_sum(dtm_an_daily()['facebook'] ?? []);
$fbVideos = array_sum(array_map(fn($p) => (int)($p['views'] ?? 0), array_filter($posts, fn($p) => ($p['platform'] ?? '') === 'facebook')));
if ($fbPage > $fbVideos) $tot['views'] += $fbPage - $fbVideos;
$followers = [];
foreach ($latest['followers'] as $pl => $n) $followers[DTM_AN_PLATFORMS[$pl] ?? $pl] = (int)$n;

$hourly = [];
foreach (dtm_an_hourly(48, fn($k) => isset($posts[$k])) as $t => $v) $hourly[] = [$t, $v];
// Dec 20: drop the unfinished hour(s) at the end so the app's chart doesn't draw them as a plunge to zero.
while ($hourly && end($hourly)[1] === null) array_pop($hourly);

$rows = [];
foreach ($posts as $k => $p) {
  $g = $groups[$k] ?? $k;
  $r = &$rows[$g];
  $r['posts'][$k] = $p;
  foreach (DTM_AN_METRICS as $m => $_) $r[$m] = ($r[$m] ?? 0) + (int)($p[$m] ?? 0);
  $lead = $posts[$g] ?? $p;
  $r['title'] = (string)(($lead['title'] ?? '') !== '' ? $lead['title'] : ($p['title'] ?? ''));
  $r['published'] = min(array_filter([$r['published'] ?? null, $p['published'] ?? null]) ?: ['']);
  $r['lead'] = $lead['platform'] ?? '';
  unset($r);
}
$live = dtm_an_live_times($posts); // when each went public (Dec 4: a scheduled Short sorted by its upload day)
$videos = [];
foreach ($rows as $g => $r) {
  if (($r['lead'] ?? '') !== 'youtube') continue;                 // one card per YouTube video, like Stats
  $th = dtm_an_thumb($r['posts']);
  $last48 = 0; $has48 = false;
  foreach (array_keys($r['posts']) as $k) { $a = dtm_an_views_at($k, $now); $b = dtm_an_views_at($k, $now - 48 * 3600); if ($a !== null && $b !== null) { $last48 += $a - $b; $has48 = true; } }
  $videos[] = ['title' => trim(preg_replace('/\s+/', ' ', $r['title'])), 'published' => !empty($live[$g]) ? date('c', $live[$g]) : (string)$r['published'], 'thumb' => $th['url'], 'short' => $th['short'],
    'views' => $r['views'], 'likes' => $r['likes'], 'comments' => $r['comments'], 'shares' => $r['shares'], 'last48' => $has48 ? $last48 : null,
    'on' => array_values(array_unique(array_map(fn($p) => DTM_AN_PLATFORMS[$p['platform'] ?? ''] ?? '', $r['posts'])))];
}
usort($videos, fn($a, $b) => (int)strtotime($b['published']) <=> (int)strtotime($a['published'])); // newest release first

$out = json_encode(['ok' => true, 'app' => 'dtm', 'updated' => (int)($st['fetched'] ?? 0),
  'errors' => array_map(fn($pl, $e) => (DTM_AN_PLATFORMS[$pl] ?? $pl) . ': ' . $e, array_keys($st['errors'] ?? []), array_values($st['errors'] ?? [])),
  'totals' => $tot, 'followers' => $followers, 'hourly' => $hourly, 'videos' => array_slice($videos, 0, 40)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
header('Content-Length: ' . strlen($out));
header('Connection: close');
echo $out;
if ($refreshAfter && function_exists('fastcgi_finish_request')) {
  fastcgi_finish_request();
  @set_time_limit(120);
  try { dtm_an_refresh(); } catch (Throwable $e) { error_log('dtm app-feed refresh: ' . $e->getMessage()); }
}
