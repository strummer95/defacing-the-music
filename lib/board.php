<?php
// The Episodes and Side Stories lists (Duck, Nov 23): published first, then ready, then drafts.
// Both now show Published last, and Episodes in number order (Duck, Dec 3).
// Every row carries what the row buttons need (script id, episode id, transcript project).
require_once __DIR__ . '/cutaways.php';
require_once __DIR__ . '/edits.php';

const DTM_BOARD_GROUPS = ['published' => 'Published', 'planned' => 'Planned', 'ready' => 'Ready', 'draft' => 'Drafts'];

function dtm_board(string $which): array {
  $out = ['published' => [], 'planned' => [], 'ready' => [], 'draft' => []];
  $scripts = dtm_scripts();
  $byId = []; foreach ($scripts as $s) $byId[$s['id']] = $s;
  $edits = []; foreach (dtm_edits() as $p) if (($p['script_id'] ?? '') !== '') $edits[$p['script_id']] = $p['id'];
  $row = fn(?array $s, ?array $e) => [
    'script' => $s, 'episode' => $e,
    'title' => $e['title'] ?? $s['title'] ?? '', 'subtitle' => $e['subtitle'] ?? $s['subtitle'] ?? '',
    'kind' => $s['kind'] ?? 'episode', 'youtube' => ($e['youtube'] ?? '') ?: ($s['youtube'] ?? ''), 'date' => ($e['date'] ?? '') ?: ($s['date'] ?? ''),
    'status' => $e ? (string)$e['status'] : (string)($s['status'] ?? 'draft'),
    'edit' => $s ? ($edits[$s['id']] ?? '') : '',
    'happened' => (string)($s['story_date'] ?? ''),
  ];
  if ($which === 'main') {
    foreach (dtm_episodes() as $e) {
      $s = $byId[$e['script_id']] ?? null;
      $out[$e['status'] === 'published' ? 'published' : 'planned'][] = $row($s, $e);
    }
    foreach ($scripts as $s) {
      if ($s['kind'] !== 'episode' || (string)$s['episode'] !== '') continue;
      $out[in_array($s['status'], ['ready', 'recorded', 'published'], true) ? 'ready' : 'draft'][] = $row($s, null);
    }
    // Dec 3 (Duck): in order, Ep 0 first, then 1, then 2.
    foreach (['published', 'planned'] as $g) usort($out[$g], fn($a, $b) => strnatcmp((string)$a['episode']['number'], (string)$b['episode']['number']));
  } else {
    foreach ($scripts as $s) {
      if (!in_array($s['kind'], DTM_SIDE_KINDS, true)) continue;
      $g = $s['status'] === 'published' ? 'published' : (in_array($s['status'], ['ready', 'recorded'], true) ? 'ready' : 'draft');
      $out[$g][] = $row($s, null);
    }
    usort($out['published'], fn($a, $b) => strcmp((string)$b['date'], (string)$a['date']));
    // News goes stale: unpublished side stories with a "happened on" date sort newest story first.
    foreach (['ready', 'draft'] as $g) usort($out[$g], fn($a, $b) => strcmp($b['happened'], $a['happened']));
  }
  return $out;
}

// One row of the list: number or type tag, title, status, and the buttons.
function dtm_board_row(array $r): string {
  $s = $r['script']; $e = $r['episode'];
  $tag = $e ? 'EP ' . str_pad((string)$e['number'], 2, '0', STR_PAD_LEFT) : ($r['kind'] === 'episode' ? 'NO #' : strtoupper(DTM_SCRIPT_KINDS[$r['kind']] ?? 'Side'));
  $key = '';
  if ($e && ($e['status'] ?? '') !== 'published') $key = 'e:' . $e['id'];
  elseif (!$e && $s && $r['kind'] === 'episode') $key = 's:' . $s['id'];
  $o = '<li' . ($key !== '' ? ' data-key="' . h($key) . '"' : '') . '><span class="ep bang' . ($e ? '' : ' ep-side') . '">' . h($tag) . '</span>';
  $o .= '<span class="ttl"><span class="tline" title="' . h($r['title']) . '"><b>' . h($r['title']) . '</b></span>';
  $meta = [];
  if ($r['subtitle'] !== '') $meta[] = '<em class="sub">' . h($r['subtitle']) . '</em>';
  if ($r['status'] === 'recorded') $meta[] = '<span class="flag">Recorded</span>'; // the one status the section doesn't already say
  if ($r['status'] === 'idea') $meta[] = '<span class="flag">Idea</span>';
  if ($r['date'] !== '') $meta[] = '<span class="when">Out ' . h(date('M j, Y', strtotime($r['date']))) . '</span>';
  if ($r['happened'] !== '') {
    $days = (int)floor((strtotime(date('Y-m-d')) - strtotime($r['happened'])) / 86400);
    $age = $days <= 0 ? 'today' : ($days === 1 ? 'yesterday' : "$days days ago");
    $live = $r['kind'] === 'week' && $r['date'] === '';
    $cls = $live && $days > 7 ? ' stale' : ($live && $days > 4 ? ' aging' : '');
    $meta[] = '<span class="when happened' . $cls . '">Happened ' . h(date('M j', strtotime($r['happened']))) . ' (' . h($age) . ')' . ($cls === ' stale' ? ', getting stale' : '') . '</span>';
  }
  if ($meta) $o .= '<span class="sline">' . implode(' <span class="dot">·</span> ', $meta) . '</span>';
  $o .= '</span>';
  $o .= '<span class="acts">';
  if ($s) {
    $sid = urlencode($s['id']);
    $o .= '<a class="pull-btn bang link-btn" href="prompter.php?id=' . h($sid) . '">Prompter</a>';
    $o .= '<a class="pull-btn bang link-btn" href="images.php?id=' . h($sid) . '">Images</a>';
    $o .= '<a class="pull-btn bang link-btn" href="edit.php?' . ($r['edit'] !== '' ? 'id=' . h($r['edit']) : 'script=' . h($sid)) . '">Transcript</a>';
  }
  $o .= '</span><span class="more">';
  if ($s) $o .= '<a href="scripts.php?edit=' . h(urlencode($s['id'])) . '">Edit script</a>';
  // Side stories: one tap to mark it done (moves to Published, dated today) or undo it (Duck, Dec 1).
  if ($s && !$e && $r['kind'] !== 'episode') {
    $done = $r['status'] === 'published';
    $o .= '<form method="post" action="side.php' . (isset($_GET['kind']) ? '?kind=' . h(urlencode((string)$_GET['kind'])) : '') . '" class="done-form">' . dtm_csrf_field()
      . '<input type="hidden" name="action" value="' . ($done ? 'undone' : 'done') . '"><input type="hidden" name="id" value="' . h($s['id']) . '">'
      . '<button type="submit" class="' . ($done ? 'undone-btn' : 'done-btn') . '">' . ($done ? 'Undo' : '✓ Done') . '</button></form>';
  }
  if ($e) $o .= '<a href="episodes.php?edit=' . h(urlencode($e['id'])) . '">Details</a>';
  if ($r['youtube'] !== '') $o .= '<a href="' . h($r['youtube']) . '" target="_blank" rel="noopener">YouTube</a>';
  return $o . '</span></li>';
}

function dtm_board_html(array $groups, array $empty, bool $sortable = false): string {
  $o = '';
  $order = DTM_BOARD_GROUPS;
  // Dec 3 (Duck): "ones that are done are out of the way", so Published goes at the bottom on both pages:
  // Episodes: Planned, Ready, Drafts, Published. Side Stories: Ready, Drafts, Published.
  $order = ['planned' => $order['planned'], 'ready' => $order['ready'], 'draft' => $order['draft'], 'published' => $order['published']];
  foreach ($order as $k => $label) {
    if (!isset($empty[$k])) continue; // Side Stories have no Planned section
    $o .= '<h2 class="bang saved-h board-h">' . h($label) . ' <span class="small">(' . count($groups[$k]) . ')</span></h2>';
    // Episodes page (Dec 9): Planned, Ready and Drafts are drag-and-drop lists, so an empty one is still a drop target.
    if ($sortable && $k !== 'published') {
      $o .= '<ul class="script-list board sortable" data-group="' . h($k) . '">' . ($groups[$k] ? implode('', array_map('dtm_board_row', $groups[$k])) : '<li class="empty-li small">' . h($empty[$k]) . '</li>') . '</ul>';
      continue;
    }
    if (!$groups[$k]) { $o .= '<p class="small">' . h($empty[$k]) . '</p>'; continue; }
    $o .= '<ul class="script-list board">' . implode('', array_map('dtm_board_row', $groups[$k])) . '</ul>';
  }
  return $o;
}
