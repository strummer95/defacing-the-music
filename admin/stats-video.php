<?php
// admin > Stats > one video (Duck, Dec 2: "a little thumbnail of each video... that i can click on and see all the
// stats for"). Everything we have for one clip: every platform it's on, plus YouTube Analytics detail (where views
// came from, retention, views by day) and the site's own hourly checks. Data: lib/analytics.php.
require __DIR__ . '/../lib/analytics.php';
$user = dtm_require_admin();
$g = (string)($_GET['g'] ?? '');
$latest = dtm_an_latest();
$posts = $latest['posts'];
$groups = dtm_an_groups($posts);
$mine = array_filter($posts, fn($p, $k) => ($groups[$k] ?? $k) === $g, ARRAY_FILTER_USE_BOTH);
if (!$mine) { header('Location: analytics.php#videos'); exit; }
uksort($mine, fn($a, $b) => array_search(explode(':', $a)[0], array_keys(DTM_AN_PLATFORMS)) <=> array_search(explode(':', $b)[0], array_keys(DTM_AN_PLATFORMS)));

$fmt = fn($n) => $n === null ? '–' : number_format((int)$n);
$dur = function ($s) { if ($s === null || $s === '') return '–'; $s = (int)$s; return $s >= 3600 ? gmdate('G:i:s', $s) : gmdate('i:s', $s); };
$lead = $posts[$g] ?? reset($mine);
$title = trim((string)($lead['title'] ?? '')) ?: '(no title)';
$published = min(array_filter(array_map(fn($p) => (string)($p['published'] ?? ''), $mine)) ?: ['']);
$tot = array_fill_keys(array_keys(DTM_AN_METRICS), 0);
foreach ($mine as $p) foreach ($tot as $m => $_) $tot[$m] += (int)($p[$m] ?? 0);
$th = dtm_an_thumb($mine);

// YouTube detail and the site's hourly checks.
$yt = null; foreach ($mine as $k => $p) if (($p['platform'] ?? '') === 'youtube') { $yt = [$k, $p]; break; }
$deep = dtm_an_yt_deep();
$dv = $yt ? ($deep['videos'][$yt[1]['id']] ?? null) : null;
$hourly = dtm_an_hourly(48, fn($k) => isset($mine[$k]));
$hourKnown = array_filter($hourly, fn($x) => $x['v'] !== null);
$lastCheck = dtm_an_last_check();
$first24 = null; $last48 = null;
foreach ($mine as $k => $p) {
  $now = dtm_an_views_at($k, time()); $ago = dtm_an_views_at($k, time() - 48 * 3600);
  if ($now !== null && $ago !== null) $last48 = ($last48 ?? 0) + max(0, $now - $ago);
  if (!empty($p['published']) && time() - strtotime((string)$p['published']) >= 86400) {
    $f = dtm_an_views_at($k, strtotime((string)$p['published']) + 86400);
    if ($f !== null) $first24 = ($first24 ?? 0) + $f;
  }
}

// "Same video as" choices (moved here from the Stats table).
$choices = [];
foreach (array_unique(array_values($groups)) as $cg) if (isset($posts[$cg])) $choices[$cg] = DTM_AN_PLATFORMS[$posts[$cg]['platform']] . ': ' . mb_strimwidth((string)($posts[$cg]['title'] ?: $posts[$cg]['id']), 0, 60, '…');
asort($choices);
$links = dtm_json_read('analytics-links.json');

dtm_page_start('Stats: ' . mb_strimwidth($title, 0, 40, '…'), $user, true);
?>
<section class="admin-card an">
  <div class="an-head"><h1 class="metal an-vtitle"><?= h(mb_strimwidth($title, 0, 90, '…')) ?></h1>
    <a href="analytics.php#videos" class="an-btn an-back">‹ Stats</a></div>
  <div class="an-vtop">
    <?php if ($th['url']): ?><span class="an-thumb an-thumb-big<?= $th['short'] ? ' short' : '' ?>"><img src="<?= h($th['url']) ?>" alt="" referrerpolicy="no-referrer"></span><?php endif; ?>
    <div class="an-kpis an-vkpis">
      <div class="an-kpi"><b><?= $fmt($tot['views']) ?></b><span>total views</span></div>
      <?php if ($first24 !== null): ?><div class="an-kpi"><b><?= $fmt($first24) ?></b><span>first 24 hours</span></div><?php endif; ?>
      <?php if ($last48 !== null): ?><div class="an-kpi"><b><?= $fmt($last48) ?></b><span>last 48 hours</span></div><?php endif; ?>
      <div class="an-kpi"><b><?= $fmt($tot['likes']) ?></b><span>likes</span></div>
      <div class="an-kpi"><b><?= $fmt($tot['comments']) ?></b><span>comments</span></div>
      <div class="an-kpi"><b><?= $fmt($tot['shares']) ?></b><span>shares</span></div>
      <?php if ($dv && isset($dv['avg_pct'])): ?><div class="an-kpi"><b><?= h((string)$dv['avg_pct']) ?>%</b><span>avg viewed (YouTube)</span></div><?php endif; ?>
      <?php if ($dv && isset($dv['engaged'])): ?><div class="an-kpi"><b><?= $fmt($dv['engaged']) ?></b><span>engaged views (YouTube)</span></div><?php endif; ?>
    </div>
  </div>
  <p class="small"><?= $published !== '' ? 'Posted ' . h(date('D M j, Y g:ia', strtotime($published))) . '. ' : '' ?>Stayed-to-watch vs. swiped-away is only in YouTube Studio (Engagement tab).</p>

  <h2 class="bang">Every platform</h2>
  <div class="an-scroll"><table class="an-table">
    <thead><tr><th>Where</th><th class="num">Views</th><th class="num">Likes</th><th class="num">Comments</th><th class="num">Shares</th><th class="num">Length</th><th class="num">Avg watched</th><th class="num">Watch time</th><th class="num">New subs/follows</th></tr></thead>
    <tbody>
    <?php foreach ($mine as $k => $p): ?>
      <tr><td><?php if (!empty($p['url'])): ?><a href="<?= h($p['url']) ?>" target="_blank" rel="noopener"><?= h(DTM_AN_PLATFORMS[$p['platform']]) ?></a><?php else: ?><?= h(DTM_AN_PLATFORMS[$p['platform']]) ?><?php endif; ?></td>
        <?php foreach (['views', 'likes', 'comments', 'shares'] as $m): ?><td class="num"><?= $fmt($p[$m] ?? null) ?></td><?php endforeach; ?>
        <td class="num"><?= h($dur($p['seconds'] ?? null)) ?></td><td class="num"><?= h($dur($p['avg_seconds'] ?? null)) ?></td>
        <td class="num"><?= isset($p['watch_minutes']) ? h(number_format($p['watch_minutes'] / 60, 1)) . ' h' : '–' ?></td><td class="num"><?= $fmt($p['new_followers'] ?? null) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>

  <?php if ($hourKnown): ?>
  <h2 class="bang">Views, last 48 hours <span class="small an-hint">per hour, all platforms</span></h2>
  <?php
    $hourPts = array_map(function ($ts, $x) use ($lastCheck) {
      $mark = $x['catchup'] ? 'catchup' : (($x['v'] === null && $ts > $lastCheck['at']) ? 'stale' : null);
      return [date('D g a', $ts), $x['v'], $mark];
    }, array_keys($hourly), array_values($hourly));
  ?>
  <?= dtm_an_line($hourPts, 'Views per hour, last 48 hours') ?>
  <?php endif; ?>

  <?php if ($dv && !empty($dv['days'])): ?>
  <h2 class="bang">YouTube views by day</h2>
  <?= dtm_an_line(array_map(fn($d, $v) => [date('M j', strtotime($d)), $v], array_keys($dv['days']), $dv['days']), 'YouTube views by day') ?>
  <?php endif; ?>

  <?php if ($dv && !empty($dv['sources'])): $srcMax = max($dv['sources']); $srcTot = array_sum($dv['sources']); ?>
  <h2 class="bang">Where the YouTube views came from</h2>
  <ul class="an-src">
    <?php foreach ($dv['sources'] as $sk => $sv): ?>
    <li><span><?= h(DTM_YT_SOURCES[$sk] ?? ucwords(strtolower(str_replace('_', ' ', $sk)))) ?></span><i style="width:<?= max(1, round($sv / $srcMax * 100)) ?>%"></i><b><?= $fmt($sv) ?> <small><?= round($sv / max(1, $srcTot) * 100) ?>%</small></b></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>

  <?php if ($dv && !empty($dv['retention'])): ?>
  <h2 class="bang">Still watching <span class="small an-hint">YouTube; 100% = everyone who started, over 100% = rewatches</span></h2>
  <?= dtm_an_line(array_map(fn($pc, $v) => [$pc . '% of the way in', $v], array_keys($dv['retention']), $dv['retention']), 'Share of viewers still watching') ?>
  <?php endif; ?>

  <?php if ($yt && !$dv): ?><p class="small">YouTube detail (where views came from, retention, views by day) shows up after the next 3-hourly check, or press Refresh on Stats. It runs about a day behind Studio.</p><?php endif; ?>

  <details class="an-fix"><summary class="small">Wrong clip grouped in here? Fix the match</summary>
    <ul class="an-posts">
    <?php foreach ($mine as $k => $p): ?>
      <li><span class="an-plats"><?= h(DTM_AN_PLATFORMS[$p['platform']]) ?>:</span> <?= h(mb_strimwidth((string)($p['title'] ?: $p['id']), 0, 70, '…')) ?>
        <form method="post" action="analytics.php" class="an-link"><?= dtm_csrf_field() ?><input type="hidden" name="action" value="link"><input type="hidden" name="post" value="<?= h($k) ?>"><input type="hidden" name="return" value="stats-video.php?g=<?= h(urlencode($g)) ?>">
          <select name="to" class="admin-select" onchange="this.form.submit()" aria-label="Same video as">
            <option value="">Same video as: best guess</option>
            <option value="self"<?= ($links[$k] ?? '') === 'self' ? ' selected' : '' ?>>Its own video</option>
            <?php foreach ($choices as $cg => $cl): if ($cg === $k) continue; ?><option value="<?= h($cg) ?>"<?= ($links[$k] ?? '') === $cg ? ' selected' : '' ?>><?= h($cl) ?></option><?php endforeach; ?>
          </select></form></li>
    <?php endforeach; ?>
    </ul></details>
</section>
<?php dtm_page_end();
