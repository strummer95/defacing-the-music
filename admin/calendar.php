<?php
// admin > Calendar (Duck, Dec 10): every YouTube video on its release date, scheduled ones included, as thumbnails
// on a month calendar. Data: lib/calendar.php.
require __DIR__ . '/../lib/calendar.php';
$user = dtm_require_admin();
$cache = dtm_cal_fetch(isset($_GET['refresh']));
if (isset($_GET['refresh'])) { header('Location: calendar.php' . (isset($_GET['m']) ? '?m=' . urlencode((string)$_GET['m']) : '')); exit; }
$items = dtm_cal_items($cache);

$m = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['m'] ?? '')) ? (string)$_GET['m'] : date('Y-m');
$first = strtotime($m . '-01');
$prev = date('Y-m', strtotime('-1 month', $first)); $next = date('Y-m', strtotime('+1 month', $first));
$byDay = [];
foreach ($items as $it) if ($it['ts'] > 0 && !in_array($it['kind'], ['private', 'unlisted'], true)) $byDay[date('Y-m-d', $it['ts'])][] = $it;
foreach ($byDay as &$d) usort($d, fn($a, $b) => $a['ts'] <=> $b['ts']); unset($d);
$upcoming = array_reverse(array_values(array_filter($items, fn($i) => in_array($i['kind'], ['scheduled', 'premiere'], true) && $i['ts'] >= time() - 3600)));
$unscheduled = array_values(array_filter($items, fn($i) => in_array($i['kind'], ['private', 'unlisted'], true)));
$label = ['scheduled' => 'Scheduled', 'premiere' => 'Premiere', 'private' => 'Private', 'unlisted' => 'Unlisted', 'public' => ''];
$card = function (array $it, bool $withDate = false) use ($label) {
  $tag = $label[$it['kind']] ?? '';
  return '<a class="cal-vid k-' . h($it['kind']) . ($it['short'] ? ' short' : '') . '" href="' . h($it['url']) . '" target="_blank" rel="noopener" title="' . h($it['title']) . '">'
    . '<span class="cal-th"><img src="' . h($it['thumb']) . '" alt="" loading="lazy" referrerpolicy="no-referrer">' . ($tag !== '' ? '<b>' . h($tag) . '</b>' : '') . ($it['short'] ? '<i>Short</i>' : '') . '</span>'
    . '<span class="cal-t">' . h(($withDate ? date('D M j, ', $it['ts']) : '') . date('g:ia', $it['ts'])) . ' · ' . h(mb_strimwidth($it['title'], 0, 70, '…')) . '</span></a>';
};
dtm_page_start('Calendar', $user, true);
?>
<section class="admin-card cal">
  <div class="cal-head">
    <h1 class="metal">Calendar</h1>
    <span class="cal-nav"><a class="an-btn" href="calendar.php?m=<?= h($prev) ?>">‹</a><b><?= h(date('F Y', $first)) ?></b><a class="an-btn" href="calendar.php?m=<?= h($next) ?>">›</a><?php if ($m !== date('Y-m')): ?><a class="small" href="calendar.php">Today</a><?php endif; ?></span>
    <a class="small cal-ref" href="calendar.php?refresh=1&amp;m=<?= h($m) ?>">Refresh<?= !empty($cache['fetched']) ? ' (checked ' . h(date('g:ia', (int)$cache['fetched'])) . ')' : '' ?></a>
  </div>
  <?php if (($cache['error'] ?? '') === 'scope' || ($cache['error'] ?? '') === 'nologin'): ?>
  <p class="notice bang">Showing public videos only. To see scheduled ones too, go to <a href="analytics.php#settings">Stats &gt; Connections</a> and click <b>Reconnect YouTube Analytics</b> once (it now also asks to read your channel's uploads, read-only).</p>
  <?php elseif (($cache['error'] ?? '') === 'wrongchannel'): ?>
  <p class="notice bang">Showing public videos only. The Google sign-in picked <b><?= h(($cache['me']['title'] ?? '') ?: 'a different channel') ?></b>, not DefacingTheMusic, so YouTube hides the scheduled ones. Go to <a href="analytics.php#settings">Stats &gt; Connections</a>, click <b>Reconnect YouTube Analytics</b>, and when Google asks which account or channel to use, pick <b>DefacingTheMusic</b>.</p>
  <?php elseif (!empty($cache['error'])): ?><p class="notice err bang"><?= h($cache['error']) ?></p><?php endif; ?>

  <?php if ($upcoming): ?>
  <h2 class="bang board-h">Coming up</h2>
  <div class="cal-up"><?php foreach ($upcoming as $it) echo $card($it, true); ?></div>
  <?php endif; ?>

  <div class="cal-grid">
    <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $wd): ?><div class="cal-wd"><?= $wd ?></div><?php endforeach; ?>
    <?php
    $pad = (int)date('w', $first);
    for ($i = 0; $i < $pad; $i++) echo '<div class="cal-day out"></div>';
    $days = (int)date('t', $first);
    for ($d = 1; $d <= $days; $d++) {
      $key = $m . '-' . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
      $vids = $byDay[$key] ?? [];
      $cls = 'cal-day' . ($vids ? '' : ' empty') . ($key === date('Y-m-d') ? ' today' : '') . (date('w', strtotime($key)) === '2' ? ' tue' : '');
      echo '<div class="' . $cls . '"><span class="cal-n">' . h(date('D', strtotime($key))) . ' <b>' . $d . '</b></span>';
      foreach ($vids as $it) echo $card($it);
      echo '</div>';
    }
    ?>
  </div>
  <p class="small">Click a video to open it (scheduled and private ones open in YouTube Studio). Tuesdays are shaded: episode night.</p>

  <?php if ($unscheduled): ?>
  <details class="an-fold"><summary class="small">Private or unlisted, no date set (<?= count($unscheduled) ?>)</summary>
    <div class="cal-up"><?php foreach ($unscheduled as $it) echo $card($it, true); ?></div>
  </details>
  <?php endif; ?>
</section>
<?php dtm_page_end();
