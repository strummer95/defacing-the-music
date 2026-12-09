<?php
// Episodes: numbered entries in data/episodes.json, each optionally linked to a script in the library.
// "Make it an episode" turns a library script into the next numbered episode.
require_once __DIR__ . '/scripts.php';

const DTM_EPISODE_STATUSES = ['planned' => 'Planned', 'recorded' => 'Recorded', 'published' => 'Published'];

// First run: create Episode 0 (already out) and an episode for any script that already carries a number.
function dtm_episodes_bootstrap(): void {
  if (is_file(dtm_data_dir() . '/episodes.json')) return;
  $scripts = dtm_scripts();
  dtm_json_update('episodes.json', function ($eps) use ($scripts) {
    if ($eps) return null;
    $rows = [];
    foreach ($scripts as $s) {
      $n = (string)$s['episode'];
      if ($n === '') continue;
      $isZero = $n === '0';
      $rows[] = [
        'id' => bin2hex(random_bytes(6)), 'number' => $n, 'title' => $s['title'], 'subtitle' => $s['subtitle'] ?? '',
        'status' => $isZero ? 'published' : 'planned', 'date' => $isZero ? '2026-11-13' : '',
        'youtube' => $isZero ? 'https://youtu.be/FQK-XMkoajA' : '',
        'spotify' => $isZero ? 'https://open.spotify.com/show/2WZWOUIt4e7I7IIQRvh6fx' : '',
        'script_id' => $s['id'], 'notes' => '', 'updated' => date('c'),
      ];
    }
    if (!$rows) $rows[] = [
      'id' => bin2hex(random_bytes(6)), 'number' => '0', 'title' => 'Due To Unforeseen Circumstances', 'subtitle' => 'Who Gave This Guy a Mic?',
      'status' => 'published', 'date' => '2026-11-13', 'youtube' => 'https://youtu.be/FQK-XMkoajA',
      'spotify' => 'https://open.spotify.com/show/2WZWOUIt4e7I7IIQRvh6fx', 'script_id' => '', 'notes' => '', 'updated' => date('c'),
    ];
    return $rows;
  });
  // Fresh install: hook Episode 0 up to its shipped script so its Sources & Credits page works.
  foreach (dtm_json_read('episodes.json') as $e) {
    if ((string)$e['number'] !== '0' || $e['script_id'] !== '') continue;
    foreach ($scripts as $s) if (($s['seed'] ?? '') === 'episode-00' && (string)$s['episode'] === '') {
      dtm_json_update('episodes.json', function ($l) use ($s) { foreach ($l as &$x) if ((string)$x['number'] === '0' && $x['script_id'] === '') $x['script_id'] = $s['id']; return $l; });
      dtm_script_set_episode($s['id'], '0');
    }
  }
}

function dtm_episodes(): array {
  dtm_episodes_bootstrap();
  $list = dtm_json_read('episodes.json');
  usort($list, fn($a, $b) => strnatcmp((string)$a['number'], (string)$b['number']));
  return $list;
}

function dtm_episode(string $id): ?array {
  foreach (dtm_episodes() as $e) if (hash_equals($e['id'], $id)) return $e;
  return null;
}

function dtm_next_episode_number(): string {
  $max = -1;
  foreach (dtm_episodes() as $e) if (is_numeric($e['number'])) $max = max($max, (int)$e['number']);
  return (string)($max + 1);
}

// Keeps a script's "episode" field in sync with the episode it belongs to ('' = back in the library).
function dtm_script_set_episode(string $scriptId, string $number): void {
  if ($scriptId === '') return;
  dtm_json_update('scripts.json', function ($l) use ($scriptId, $number) {
    foreach ($l as &$s) if ($s['id'] === $scriptId) { $s['episode'] = $number; $s['updated'] = date('c'); }
    return $l;
  });
}

// Library script -> next numbered episode. Returns the new episode id, or null if the script is gone/already used.
function dtm_make_episode_from_script(string $scriptId): ?string {
  $s = dtm_script($scriptId);
  if (!$s || (string)$s['episode'] !== '') return null;
  $num = dtm_next_episode_number();
  $id = bin2hex(random_bytes(6));
  dtm_json_update('episodes.json', function ($l) use ($s, $num, $id) {
    $l[] = ['id' => $id, 'number' => $num, 'title' => $s['title'], 'subtitle' => $s['subtitle'] ?? '', 'status' => 'planned',
            'date' => '', 'youtube' => '', 'spotify' => '', 'script_id' => $s['id'], 'notes' => '', 'updated' => date('c')];
    return $l;
  });
  dtm_script_set_episode($s['id'], $num);
  return $id;
}

// Validates admin POST fields and saves. Returns [ok, error, id].
function dtm_save_episode(array $in, string $id): array {
  $ep = dtm_episode($id);
  if (!$ep) return [false, 'That episode no longer exists.', null];
  $num = trim((string)($in['number'] ?? ''));
  $title = trim((string)($in['title'] ?? ''));
  $subtitle = trim((string)($in['subtitle'] ?? ''));
  $status = (string)($in['status'] ?? 'planned');
  $date = trim((string)($in['date'] ?? ''));
  $yt = trim((string)($in['youtube'] ?? ''));
  $sp = trim((string)($in['spotify'] ?? ''));
  $notes = trim((string)($in['notes'] ?? ''));
  $scriptId = (string)($in['script_id'] ?? '');
  if ($num === '' || mb_strlen($num) > 10) return [false, 'Episode number is required.', null];
  foreach (dtm_episodes() as $o) if ($o['id'] !== $id && (string)$o['number'] === $num) return [false, "Episode $num already exists.", null];
  if ($title === '' || mb_strlen($title) > 160) return [false, 'Title is required (160 characters max).', null];
  if (mb_strlen($subtitle) > 160) return [false, 'Subtitle is too long.', null];
  if (!isset(DTM_EPISODE_STATUSES[$status])) $status = 'planned';
  if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return [false, 'Date should look like 2026-12-04.', null];
  foreach (['YouTube' => $yt, 'Spotify' => $sp] as $label => $u) {
    if ($u !== '' && !preg_match('#^https://#i', $u)) return [false, "$label link should start with https://", null];
  }
  if ($scriptId !== '') {
    $sc = dtm_script($scriptId);
    if (!$sc) return [false, 'That script no longer exists.', null];
    if ((string)$sc['episode'] !== '' && $sc['id'] !== $ep['script_id']) return [false, 'That script already belongs to episode ' . $sc['episode'] . '.', null];
  }
  if (mb_strlen($notes) > 2000) return [false, 'Notes are too long.', null];
  $oldScript = (string)$ep['script_id'];
  dtm_json_update('episodes.json', function ($l) use ($id, $num, $title, $subtitle, $status, $date, $yt, $sp, $notes, $scriptId) {
    foreach ($l as &$e) if ($e['id'] === $id) {
      $e = array_merge($e, ['number' => $num, 'title' => $title, 'subtitle' => $subtitle, 'status' => $status, 'date' => $date,
        'youtube' => $yt, 'spotify' => $sp, 'notes' => $notes, 'script_id' => $scriptId, 'updated' => date('c')]);
    }
    return $l;
  });
  if ($oldScript !== '' && $oldScript !== $scriptId) dtm_script_set_episode($oldScript, '');
  if ($scriptId !== '') dtm_script_set_episode($scriptId, $num);
  return [true, null, $id];
}

// Drag to plan (Duck, Dec 9: "click and hold to drag a episode somewhere else on the list as far as which episode
// number it is"). $keys is the Planned list top to bottom after a drag: "e:<episode id>" for an existing unpublished
// episode, "s:<script id>" for a Ready/Draft script dragged in. Published episodes never move. Planned episodes get
// the numbers right after the highest published one, in this order; unpublished episodes left out of the list are
// unmarked (their script goes back to Ready/Drafts). Returns how many are planned.
function dtm_plan_episodes(array $keys): int {
  $eps = dtm_episodes();
  $base = -1; $byEp = [];
  foreach ($eps as $e) {
    $byEp[$e['id']] = $e;
    if (($e['status'] ?? '') === 'published' && is_numeric($e['number'])) $base = max($base, (int)$e['number']);
  }
  $plan = []; $seen = [];
  foreach ($keys as $k) {
    $k = (string)$k; if (isset($seen[$k])) continue; $seen[$k] = 1;
    if (str_starts_with($k, 'e:') && isset($byEp[substr($k, 2)]) && ($byEp[substr($k, 2)]['status'] ?? '') !== 'published') $plan[] = ['e', substr($k, 2)];
    elseif (str_starts_with($k, 's:') && ($sc = dtm_script(substr($k, 2))) && $sc['kind'] === 'episode' && (string)$sc['episode'] === '') $plan[] = ['s', $sc];
  }
  $num = []; $n = $base;
  foreach ($plan as $i => $pl) $num[$i] = (string)(++$n);
  $scriptNums = [];
  dtm_json_update('episodes.json', function ($l) use ($plan, $num, &$scriptNums) {
    $pos = []; foreach ($plan as $i => $pl) if ($pl[0] === 'e') $pos[$pl[1]] = $i;
    $out = [];
    foreach ($l as $e) {
      if (($e['status'] ?? '') === 'published') { $out[] = $e; continue; }
      if (!isset($pos[$e['id']])) { if (($e['script_id'] ?? '') !== '') $scriptNums[$e['script_id']] = ''; continue; }
      $e['number'] = $num[$pos[$e['id']]]; $e['updated'] = date('c');
      if (($e['script_id'] ?? '') !== '') $scriptNums[$e['script_id']] = $e['number'];
      $out[] = $e;
    }
    foreach ($plan as $i => $pl) if ($pl[0] === 's') {
      $s = $pl[1];
      $out[] = ['id' => bin2hex(random_bytes(6)), 'number' => $num[$i], 'title' => $s['title'], 'subtitle' => $s['subtitle'] ?? '', 'status' => 'planned',
        'date' => '', 'youtube' => '', 'spotify' => '', 'script_id' => $s['id'], 'notes' => '', 'updated' => date('c')];
      $scriptNums[$s['id']] = $num[$i];
    }
    return $out;
  });
  if ($scriptNums) dtm_json_update('scripts.json', function ($l) use ($scriptNums) {
    foreach ($l as &$s) if (array_key_exists($s['id'], $scriptNums)) { $s['episode'] = $scriptNums[$s['id']]; $s['updated'] = date('c'); }
    return $l;
  });
  return count($plan);
}

// One-time (Duck, Dec 9: "unmark them as episodes, keep faygo as planned"): every planned, unpublished episode except
// Ep 4 (ICP, "Due To Excessive Faygo") goes back to unnumbered. Recorded ones are left alone.
function dtm_episodes_unplan_dec9(): void {
  if (!empty(dtm_json_read('episodes-migrations.json')['unplan_dec9'])) return;
  try { dtm_json_update('episodes-migrations.json', fn($m) => ['unplan_dec9' => date('c')] + $m); } catch (Throwable $t) { return; }
  $keep = [];
  foreach (dtm_episodes() as $e) {
    if (($e['status'] ?? '') === 'published') continue;
    if ((string)$e['number'] === '4' || ($e['status'] ?? '') === 'recorded') $keep[] = 'e:' . $e['id'];
  }
  dtm_plan_episodes($keep);
}

// Deleting an episode puts its script back in the library; the script itself is kept.
function dtm_delete_episode(string $id): void {
  $ep = dtm_episode($id);
  if (!$ep) return;
  dtm_json_update('episodes.json', fn($l) => array_values(array_filter($l, fn($e) => $e['id'] !== $id)));
  dtm_script_set_episode((string)$ep['script_id'], '');
}

// Auto-publish (Duck, Nov 25: "you do it"): when a public YouTube upload (from the Stats snapshots) has an episode's
// "Due To ..." title in its title and is longer than a Short, fill in that episode's YouTube link and date and mark it
// Published. Never overwrites a YouTube link Duck already pasted. Runs when Episodes or Stats is opened. Returns how
// many episodes it updated.
function dtm_episodes_autopublish(): int {
  require_once __DIR__ . '/analytics.php';
  $vids = array_filter(dtm_an_latest()['posts'], fn($p) => ($p['platform'] ?? '') === 'youtube' && (int)($p['seconds'] ?? 0) > 180 && !empty($p['published']));
  $n = dtm_episodes_match($vids);
  // Dec 9: Ep 3 went up but Stats hadn't fetched since, so nothing flipped. When a numbered episode is still waiting,
  // look at the channel's public feed directly (at most every 15 minutes, 2 requests) instead of waiting on Stats.
  $waiting = array_filter(dtm_json_read('episodes.json'), fn($e) => ($e['status'] ?? '') !== 'published' && trim((string)($e['number'] ?? '')) !== '');
  $key = dtm_an_cfg()['yt'];
  if (!$waiting || $key === '' || time() - (int)(dtm_json_read('autopublish-check.json')['at'] ?? 0) < 900) return $n;
  try { dtm_json_update('autopublish-check.json', fn($x) => ['at' => time()]); } catch (Throwable $t) { return $n; }
  $ids = [];
  try {
    $ctx = stream_context_create(['http' => ['timeout' => 8]]);
    $xml = function_exists('curl_init') ? null : @file_get_contents('https://www.youtube.com/feeds/videos.xml?channel_id=' . DTM_YT_CHANNEL, false, $ctx);
    if ($xml === null) {
      $c = curl_init('https://www.youtube.com/feeds/videos.xml?channel_id=' . DTM_YT_CHANNEL);
      curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => true]);
      $xml = curl_exec($c); curl_close($c);
    }
    if (is_string($xml) && preg_match_all('#<yt:videoId>([A-Za-z0-9_-]{6,})</yt:videoId>#', $xml, $m)) $ids = array_slice($m[1], 0, 15);
  } catch (Throwable $t) {}
  if (!$ids) return $n;
  try {
    $v = dtm_an_get('https://www.googleapis.com/youtube/v3/videos?' . http_build_query(['part' => 'snippet,contentDetails,status', 'id' => implode(',', $ids), 'key' => $key]));
  } catch (Throwable $t) { return $n; }
  $fresh = [];
  foreach ($v['items'] ?? [] as $it) {
    $sec = dtm_an_iso_seconds((string)($it['contentDetails']['duration'] ?? ''));
    if ($sec <= 180 || ($it['status']['privacyStatus'] ?? '') !== 'public' || ($it['snippet']['liveBroadcastContent'] ?? 'none') !== 'none') continue;
    $fresh[] = ['id' => (string)$it['id'], 'title' => (string)($it['snippet']['title'] ?? ''), 'published' => (string)($it['snippet']['publishedAt'] ?? '')];
  }
  return $n + dtm_episodes_match($fresh);
}

function dtm_episodes_match(array $vids): int {
  if (!$vids) return 0;
  $norm = fn(string $t) => trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($t)));
  uasort($vids, fn($a, $b) => strcmp((string)$a['published'], (string)$b['published'])); // the full episode goes up before its segments
  $n = 0;
  dtm_json_update('episodes.json', function ($eps) use ($vids, $norm, &$n) {
    foreach ($eps as &$e) {
      if (trim((string)($e['youtube'] ?? '')) !== '' && ($e['status'] ?? '') === 'published') continue;
      // Match on the title without "Due To" (Dec 9: Ep 3 went up as "Ep 3: Jerry Lee Lewis and Elvis: Great Balls of
      // Firearms", no "Due To"), or on "Ep N" / "Episode N" in a long video's title.
      $key = preg_replace('/^due to /', '', $norm((string)($e['title'] ?? '')));
      $num = trim((string)($e['number'] ?? ''));
      foreach ($vids as $v) {
        $vt = ' ' . $norm((string)($v['title'] ?? '')) . ' ';
        $hit = (strlen($key) >= 8 && str_contains($vt, ' ' . $key . ' '))
          || ($num !== '' && ctype_digit($num) && preg_match('/ (ep|episode) ' . $num . ' /', $vt));
        if (!$hit) continue;
        if (trim((string)($e['youtube'] ?? '')) === '') $e['youtube'] = 'https://youtu.be/' . $v['id'];
        if (empty($e['date'])) $e['date'] = (string)$v['published'];
        $e['status'] = 'published'; $e['updated'] = date('c'); $n++;
        break;
      }
    }
    return $n ? $eps : null;
  });
  return $n;
}
