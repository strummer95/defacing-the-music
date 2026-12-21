<?php
// admin > Calendar (Duck, Dec 10: "list all the videos, by release date, (even scheduled ones)... maybe a calendar,
// with the video thumbnails on their date"). YouTube only (every DTM video goes there first). Scheduled and premiere
// videos are private to the channel owner, so this reads them with Duck's own Google sign-in (the same login as
// YouTube Analytics, plus the read-only youtube.readonly scope). Official API, read-only, 3 requests per refresh,
// at most every 20 minutes. Cache: data/yt-calendar.json.
require_once __DIR__ . '/analytics.php';

const DTM_CAL_EVERY = 1200;

function dtm_cal_get(string $url, string $access): array {
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $access, 'Accept: application/json']]);
  $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
  $j = json_decode((string)$res, true);
  if (!is_array($j)) throw new RuntimeException("YouTube sent back something unreadable (HTTP $code).");
  if ($code >= 400 || isset($j['error'])) {
    $why = (string)($j['error']['errors'][0]['reason'] ?? $j['error']['status'] ?? '');
    if ($code === 403 && stripos($why . ' ' . ($j['error']['message'] ?? ''), 'scope') !== false) throw new RuntimeException('scope');
    throw new RuntimeException('YouTube: ' . mb_substr((string)($j['error']['message'] ?? "HTTP $code"), 0, 200));
  }
  return $j;
}

// Pull every upload (public, scheduled, private) with its status. Returns the saved cache.
function dtm_cal_fetch(bool $force = false): array {
  $old = dtm_json_read('yt-calendar.json');
  if (!$force && time() - (int)($old['fetched'] ?? 0) < DTM_CAL_EVERY) return $old;
  $cfg = dtm_an_cfg();
  if ($cfg['g_refresh'] === '') return $old + ['error' => 'nologin'];
  try {
    $access = dtm_an_g_tokens(['grant_type' => 'refresh_token', 'refresh_token' => $cfg['g_refresh']]);
    // Which channel did the Google sign-in pick? Scheduled/private videos only show for the channel's own login
    // (Dec 10: the calendar showed public videos only; a sign-in on another channel looks exactly like that).
    $me = dtm_cal_get('https://www.googleapis.com/youtube/v3/channels?' . http_build_query(['part' => 'snippet', 'mine' => 'true']), $access);
    $meId = (string)($me['items'][0]['id'] ?? ''); $meName = (string)($me['items'][0]['snippet']['title'] ?? '');
    $uploads = 'UU' . substr(DTM_YT_CHANNEL, 2);
    $ids = []; $page = '';
    for ($i = 0; $i < 4; $i++) {
      $pl = dtm_cal_get('https://www.googleapis.com/youtube/v3/playlistItems?' . http_build_query(['part' => 'contentDetails', 'playlistId' => $uploads, 'maxResults' => 50] + ($page !== '' ? ['pageToken' => $page] : [])), $access);
      foreach ($pl['items'] ?? [] as $it) if (!empty($it['contentDetails']['videoId'])) $ids[] = (string)$it['contentDetails']['videoId'];
      $page = (string)($pl['nextPageToken'] ?? ''); if ($page === '') break;
    }
    // Belt and braces: the channel's own search (forMine) also lists private and scheduled uploads. It costs 100 quota
    // units, so only every 2 hours or on Refresh.
    $searched = (int)($old['searched'] ?? 0);
    if ($meId === DTM_YT_CHANNEL && ($force || time() - $searched > 7200)) {
      try {
        $sr = dtm_cal_get('https://www.googleapis.com/youtube/v3/search?' . http_build_query(['part' => 'id', 'forMine' => 'true', 'type' => 'video', 'order' => 'date', 'maxResults' => 50]), $access);
        foreach ($sr['items'] ?? [] as $it) if (!empty($it['id']['videoId'])) $ids[] = (string)$it['id']['videoId'];
        $searched = time();
      } catch (RuntimeException $e) {}
    }
    foreach ($old['videos'] ?? [] as $v) if ($meId === DTM_YT_CHANNEL && in_array($v['privacy'] ?? '', ['private', 'unlisted'], true)) $ids[] = $v['id'];
    $prev = []; foreach ($old['videos'] ?? [] as $v) $prev[$v['id']] = $v;
    $videos = [];
    foreach (array_chunk(array_unique($ids), 50) as $chunk) {
      $v = dtm_cal_get('https://www.googleapis.com/youtube/v3/videos?' . http_build_query(['part' => 'snippet,status,contentDetails,liveStreamingDetails', 'id' => implode(',', $chunk), 'maxResults' => 50]), $access);
      foreach ($v['items'] ?? [] as $it) {
        $id = (string)$it['id'];
        $sn = $it['snippet'] ?? []; $st = $it['status'] ?? [];
        $row = ['id' => $id, 'title' => (string)($sn['title'] ?? ''), 'seconds' => dtm_an_iso_seconds((string)($it['contentDetails']['duration'] ?? '')),
          'thumb' => (string)($sn['thumbnails']['medium']['url'] ?? $sn['thumbnails']['high']['url'] ?? $sn['thumbnails']['default']['url'] ?? ''),
          'privacy' => (string)($st['privacyStatus'] ?? ''), 'publish_at' => (string)($st['publishAt'] ?? ''),
          'premiere_at' => ($sn['liveBroadcastContent'] ?? '') === 'upcoming' ? (string)($it['liveStreamingDetails']['scheduledStartTime'] ?? '') : '',
          'started' => (string)($it['liveStreamingDetails']['actualStartTime'] ?? ''),
          'uploaded' => (string)($sn['publishedAt'] ?? '')];
        // Remember the time a video was scheduled for, so it stays on that date after it goes public
        // (YouTube's publishedAt for a scheduled video is when it was uploaded).
        $row['went_live'] = $row['publish_at'] ?: $row['premiere_at'] ?: (string)($prev[$id]['went_live'] ?? '');
        $videos[] = $row;
      }
    }
    $out = ['fetched' => time(), 'searched' => $searched, 'videos' => $videos, 'me' => ['id' => $meId, 'title' => $meName]];
    if ($meId !== DTM_YT_CHANNEL) $out['error'] = 'wrongchannel';
  } catch (RuntimeException $e) {
    $out = ['fetched' => time()] + $old;
    $out['error'] = $e->getMessage() === 'scope' ? 'scope' : $e->getMessage();
    if (empty($old['videos'])) $out['videos'] = [];
  }
  if (!isset($out['error'])) unset($out['error']);
  try { dtm_json_update('yt-calendar.json', fn($x) => $out); } catch (Throwable $t) {}
  return $out;
}

// Every video as [id, title, thumb, ts, kind (scheduled|premiere|public|private), short, url], newest first.
// Falls back to the public videos Stats already has when the calendar can't read the channel yet.
function dtm_cal_items(array $cache): array {
  $posts = dtm_an_latest()['posts'];
  $items = [];
  foreach ($cache['videos'] ?? [] as $v) {
    $k = 'youtube:' . $v['id'];
    if ($v['privacy'] === 'private' && $v['publish_at'] !== '') { $kind = 'scheduled'; $ts = strtotime($v['publish_at']); }
    elseif ($v['premiere_at'] !== '') { $kind = 'premiere'; $ts = strtotime($v['premiere_at']); }
    elseif ($v['privacy'] === 'private' || $v['privacy'] === 'unlisted') { $kind = $v['privacy']; $ts = strtotime($v['uploaded']); }
    // Public: YouTube's publishedAt is the moment it went public (matches the channel feed), a premiere's real start
    // time beats it (Dec 10: using the site's first hourly check put videos hours late).
    else { $kind = 'public'; $ts = strtotime(($v['started'] ?? '') ?: ($v['went_live'] !== '' && strtotime($v['went_live']) <= time() ? $v['went_live'] : $v['uploaded'])); }
    $items[$v['id']] = ['id' => $v['id'], 'title' => $v['title'], 'thumb' => $v['thumb'] ?: 'https://i.ytimg.com/vi/' . $v['id'] . '/mqdefault.jpg',
      'ts' => (int)$ts, 'kind' => $kind, 'short' => $v['seconds'] > 0 && $v['seconds'] <= 180];
  }
  foreach ($posts as $k => $p) {
    if (($p['platform'] ?? '') !== 'youtube' || isset($items[$p['id']])) continue;
    $items[$p['id']] = ['id' => $p['id'], 'title' => (string)($p['title'] ?? ''), 'thumb' => (string)($p['thumb'] ?? '') ?: 'https://i.ytimg.com/vi/' . $p['id'] . '/mqdefault.jpg',
      'ts' => (int)strtotime((string)($p['published'] ?? 'now')), 'kind' => 'public', 'short' => (int)($p['seconds'] ?? 0) > 0 && (int)$p['seconds'] <= 180];
  }
  foreach ($items as &$it) $it['url'] = in_array($it['kind'], ['public', 'premiere'], true)
    ? ($it['short'] ? 'https://youtube.com/shorts/' : 'https://youtu.be/') . $it['id']
    : 'https://studio.youtube.com/video/' . $it['id'] . '/edit';
  unset($it);
  $items = array_values($items);
  usort($items, fn($a, $b) => $b['ts'] <=> $a['ts']);
  return $items;
}
