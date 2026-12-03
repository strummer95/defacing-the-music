<?php
// Read-only stats for Claude (Duck, Nov 28): the Stats numbers as plain text, behind a secret link (?t=), no login,
// nothing can be changed from here. Make or replace the link on admin > Stats ("Share with Claude").
require __DIR__ . '/../lib/analytics.php';
$tok = (string)($_GET['t'] ?? '');
$saved = (string)(dtm_json_read('stats-share.json')['token'] ?? '');
if ($saved === '' || $tok === '' || !hash_equals($saved, $tok)) { http_response_code(404); exit('Not found.'); }
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
try { if (dtm_an_refresh_due()) { session_write_close(); dtm_an_refresh(); } } catch (Throwable $e) { /* show what we have */ }

$st = dtm_an_state();
$latest = dtm_an_latest();
$n = fn($v) => $v === null || $v === '' ? '-' : number_format((int)$v);
$dur = function ($s) { if ($s === null || $s === '') return '-'; $s = (int)$s; return $s >= 3600 ? gmdate('G:i:s', $s) : gmdate('i:s', $s); };
$o = "DEFACING THE MUSIC: STATS\n";
$o .= 'Updated: ' . (!empty($st['fetched']) ? date('D M j, Y g:ia T', (int)$st['fetched']) : 'never') . "\n";
foreach (($st['errors'] ?? []) as $pl => $e) $o .= 'Problem with ' . $pl . ': ' . $e . "\n";
$o .= "\nFOLLOWERS\n";
foreach (DTM_AN_PLATFORMS as $k => $l) $o .= "  $l: " . $n($latest['followers'][$k] ?? null) . "\n";

$deep = dtm_an_yt_deep();
foreach (DTM_AN_PLATFORMS as $k => $l) {
  $posts = array_filter($latest['posts'], fn($x) => ($x['platform'] ?? '') === $k);
  if (!$posts) continue;
  uasort($posts, fn($a, $b) => strcmp((string)($b['published'] ?? ''), (string)($a['published'] ?? '')));
  $o .= "\n" . strtoupper($l) . ' (' . count($posts) . " videos, newest first, lifetime numbers)\n";
  foreach ($posts as $x) {
    $t = trim(preg_replace('/\s+/', ' ', (string)($x['title'] ?? ''))) ?: (string)$x['id'];
    $o .= '- ' . mb_strimwidth($t, 0, 100, '...') . "\n    ";
    $bits = [];
    if (!empty($x['published'])) $bits[] = 'posted ' . date('M j, Y', strtotime((string)$x['published']));
    if (isset($x['seconds'])) $bits[] = 'length ' . $dur($x['seconds']);
    foreach (['views' => 'views', 'likes' => 'likes', 'comments' => 'comments', 'shares' => 'shares', 'new_followers' => ($k === 'youtube' ? 'new subs' : 'new follows')] as $f => $lab) if (isset($x[$f])) $bits[] = $lab . ' ' . $n($x[$f]);
    if (isset($x['watch_minutes'])) $bits[] = 'watch time ' . number_format($x['watch_minutes'] / 60, 1) . 'h';
    if (isset($x['avg_seconds'])) $bits[] = 'avg watched ' . $dur($x['avg_seconds']) . (isset($x['seconds']) && (int)$x['seconds'] > 0 ? ' (' . round(100 * (int)$x['avg_seconds'] / (int)$x['seconds']) . '%)' : '');
    $o .= implode(', ', $bits) . "\n";
    $more = [];
    $key = $k . ':' . $x['id'];
    $now = dtm_an_views_at($key, time());
    $ago = dtm_an_views_at($key, time() - 48 * 3600);
    if ($now !== null && $ago !== null) $more[] = 'last 48h ' . $n($now - $ago);
    if (!empty($x['published'])) { $f24 = dtm_an_views_at($key, strtotime((string)$x['published']) + 86400); if ($f24 !== null && time() - strtotime((string)$x['published']) >= 86400) $more[] = 'first 24h about ' . $n($f24); }
    $dv = $k === 'youtube' ? ($deep['videos'][$x['id']] ?? null) : null;
    if ($dv) {
      if (isset($dv['avg_pct'])) $more[] = 'avg % viewed ' . $dv['avg_pct'] . '%';
      if (isset($dv['engaged'])) $more[] = 'engaged views ' . $n($dv['engaged']);
    }
    if ($more) $o .= '    ' . implode(', ', $more) . "\n";
    if ($dv && !empty($dv['sources'])) {
      $src = [];
      foreach ($dv['sources'] as $sk => $sv) $src[] = (DTM_YT_SOURCES[$sk] ?? ucwords(strtolower(str_replace('_', ' ', $sk)))) . ' ' . $n($sv);
      $o .= '    views from: ' . implode(', ', $src) . "\n";
    }
    if ($dv && !empty($dv['retention'])) {
      $pts = [];
      foreach ([1, 3, 5, 10, 25, 50, 75, 100] as $at) { $best = null; foreach ($dv['retention'] as $pc => $v) if ($best === null || abs($pc - $at) < abs($best - $at)) $best = $pc; if ($best !== null) $pts[$at] = $at . '% in: ' . $dv['retention'][$best] . '%'; }
      $o .= '    still watching (100% = everyone who started; over 100% = rewatches): ' . implode(', ', $pts) . "\n";
    }
    if ($dv && !empty($dv['days'])) {
      $dd = [];
      foreach ($dv['days'] as $day => $v) if ($v > 0) $dd[] = date('M j', strtotime($day)) . ' ' . $n($v);
      if ($dd) $o .= '    views by day: ' . implode(', ', $dd) . "\n";
    }
    if (!empty($x['url'])) $o .= '    ' . $x['url'] . "\n";
  }
}

if (!empty($deep['at'])) {
  $o .= "\nYouTube detail (views from, avg % viewed, engaged views) is from YouTube Analytics, checked " . date('D M j g:ia', (int)$deep['at']) . "; it runs about a day behind Studio. Stayed-to-watch / swiped-away is Studio only.\n";
  foreach (($deep['errors'] ?? []) as $e) $o .= '  Problem: ' . $e . "\n";
  $labels = ['age_gender' => 'Age and gender (% of viewers)', 'country' => 'Top countries (views)', 'device' => 'Devices (views)', 'subscribed' => 'Subscribed or not (views)', 'sources' => 'Where channel views came from'];
  foreach ($labels as $name => $lab) {
    $rows = $deep['audience'][$name] ?? [];
    if (!$rows) continue;
    $bits = [];
    foreach ($rows as $kk => $v) $bits[] = ($name === 'sources' ? (DTM_YT_SOURCES[$kk] ?? $kk) : ($name === 'country' ? $kk : strtolower)(str_replace('_', ' ', $kk))) . ' ' . (is_float($v) ? $v . '%' : $n($v));
    $o .= '  ' . $lab . ', last 28 days: ' . implode(', ', $bits) . "\n";
  }
} elseif (dtm_an_cfg()['g_refresh'] !== '') $o .= "\nYouTube detail: not fetched yet (comes with the next 3-hourly check, or press Refresh on Stats).\n";

$daily = dtm_an_daily();
if ($daily) {
  $o .= "\nVIEWS PER DAY, LAST 14 DAYS (whole channel or page)\n";
  for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $row = [];
    foreach (DTM_AN_PLATFORMS as $k => $l) if (isset($daily[$k][$d])) $row[] = "$l " . $n($daily[$k][$d]);
    if ($row) $o .= '  ' . date('D M j', strtotime($d)) . ': ' . implode(', ', $row) . "\n";
  }
}
echo $o;
