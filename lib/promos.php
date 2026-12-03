<?php
// Promos (DTM-PROMOS-1, Duck, Nov 30): ideas for 60-second-or-less to-camera videos. Two types: Episode teaser and
// Music news. Seed lives in git (lib/promos/seed.json); the working copy is data/promos.json (pull.php never touches
// data/). New seed ids are added on load; anything Duck edited stays his.
require_once __DIR__ . '/auth.php';

const DTM_PROMO_TYPES = ['Episode teaser', 'Music news'];
const DTM_PROMO_STATUSES = ['idea' => 'Idea', 'recorded' => 'Recorded', 'posted' => 'Posted'];
// Seed promos Duck said no to (Nov 30: "i dont want the U2 or Sex Pistols one"). Never shown, never re-added.
const DTM_PROMO_RETIRED = ['promo-news-u2-tour-and-halftime', 'promo-news-sex-pistols-frank-carter-ends', 'promo-news-gta6-album-number-one', 'promo-news-gta6-number-one-v2', 'promo-news-gta6-number-one-v3', 'promo-news-gta6-number-one-v4', 'promo-news-goo-goo-dolls-halftime', 'promo-news-coachella-sues-walmart', 'promo-news-youtube-warner-billion']; // Dec 1: news promos moved to Fresh Tracks // GTA one replaced by -v4 (Nov 30: curiosity hook + a dare people can win)

function dtm_promo_blank(): array {
  return ['id' => '', 'type' => 'Episode teaser', 'title' => '', 'hook' => '', 'target_length' => '60 seconds or less',
    'format' => 'Solo to camera', 'status' => 'idea', 'episode' => '', 'episode_title' => '', 'episode_subtitle' => '',
    'cta' => '', 'happened' => '', 'beats' => [], 'script' => '', 'sources' => [], 'flags' => [], 'updated' => ''];
}

function dtm_promos(): array {
  $seed = json_decode((string)@file_get_contents(__DIR__ . '/promos/seed.json'), true);
  $seedRows = is_array($seed['promos'] ?? null) ? $seed['promos'] : [];
  $have = array_column(dtm_json_read('promos.json'), 'id');
  $missing = array_filter($seedRows, fn($p) => !in_array($p['id'] ?? '', $have, true) && !in_array($p['id'] ?? '', DTM_PROMO_RETIRED, true));
  if ($missing) {
    try {
      dtm_json_update('promos.json', function ($l) use ($missing) {
        $ids = array_column($l, 'id');
        foreach ($missing as $p) if (!in_array($p['id'], $ids, true)) $l[] = $p + ['status' => 'idea'];
        return $l;
      });
    } catch (RuntimeException $e) { /* can't write: show the seed read-only */ }
  }
  $list = dtm_json_read('promos.json') ?: $seedRows;
  // Removed ones stay in the file as "removed" so the seed doesn't bring them back.
  $list = array_filter($list, fn($p) => empty($p['removed']) && !in_array($p['id'] ?? '', DTM_PROMO_RETIRED, true));
  return array_values(array_map(fn($p) => $p + dtm_promo_blank(), $list));
}

function dtm_promo(string $id): ?array {
  foreach (dtm_promos() as $p) if ($id !== '' && hash_equals((string)$p['id'], $id)) return $p;
  return null;
}

// Save from the admin form. Returns [error, id].
function dtm_promo_save(array $in, string $id): array {
  $type = in_array($in['type'] ?? '', DTM_PROMO_TYPES, true) ? $in['type'] : 'Episode teaser';
  $title = trim((string)($in['title'] ?? ''));
  if ($title === '' || mb_strlen($title) > 160) return ['Title is required (160 characters max).', $id];
  $status = isset(DTM_PROMO_STATUSES[$in['status'] ?? '']) ? $in['status'] : 'idea';
  $happened = trim((string)($in['happened'] ?? ''));
  if ($happened !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $happened)) return ['Happened date should look like 2026-11-30.', $id];
  $lines = fn($k) => array_values(array_filter(array_map('trim', preg_split('/\R/', (string)($in[$k] ?? ''))), 'strlen'));
  $sources = [];
  foreach ($lines('sources') as $l) {
    $parts = array_map('trim', explode('|', $l, 2));
    $url = count($parts) === 2 ? $parts[1] : $parts[0];
    if ($url !== '' && !preg_match('#^https?://#i', $url)) return ['Source links should start with https:// (one per line: Title | https://link).', $id];
    $sources[] = ['title' => count($parts) === 2 ? $parts[0] : $url, 'url' => $url];
  }
  $fields = [
    'type' => $type, 'title' => $title, 'hook' => trim((string)($in['hook'] ?? '')), 'status' => $status,
    'target_length' => trim((string)($in['target_length'] ?? '')) ?: '60 seconds or less',
    'format' => trim((string)($in['format'] ?? '')) ?: 'Solo to camera',
    'episode' => trim((string)($in['episode'] ?? '')), 'cta' => trim((string)($in['cta'] ?? '')),
    'happened' => $happened, 'beats' => $lines('beats'), 'script' => str_replace("\r\n", "\n", (string)($in['script'] ?? '')),
    'sources' => $sources, 'flags' => $lines('flags'), 'updated' => date('c'),
  ];
  if ($id === '') $id = 'promo-' . bin2hex(random_bytes(5));
  dtm_json_update('promos.json', function ($l) use ($id, $fields) {
    foreach ($l as &$p) if (($p['id'] ?? '') === $id) { $p = array_merge($p, $fields); return $l; }
    $l[] = ['id' => $id] + $fields;
    return $l;
  });
  return ['', $id];
}

function dtm_promo_remove(string $id): void {
  dtm_json_update('promos.json', function ($l) use ($id) {
    foreach ($l as &$p) if (($p['id'] ?? '') === $id) { $p['removed'] = true; $p['updated'] = date('c'); }
    return $l;
  });
}

function dtm_promo_set_status(string $id, string $status): void {
  if (!isset(DTM_PROMO_STATUSES[$status])) return;
  dtm_json_update('promos.json', function ($l) use ($id, $status) {
    foreach ($l as &$p) if (($p['id'] ?? '') === $id) { $p['status'] = $status; $p['updated'] = date('c'); }
    return $l;
  });
}

// What the prompter reads: any flags as yellow cues up top, then the script.
function dtm_promo_body(array $p): string {
  $b = '';
  foreach ((array)$p['flags'] as $f) $b .= '[CHECK: ' . str_replace(['[', ']'], ['(', ')'], (string)$f) . "]\n";
  return $b . ($b !== '' ? "\n" : '') . (string)$p['script'];
}
