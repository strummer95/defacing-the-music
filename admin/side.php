<?php
// Side Stories (Duck, Nov 23): everything that isn't a numbered main episode. Off The Record (legend or fact),
// Mic Swap, Fresh Tracks (quick news Shorts), Encore, and anything else. Same list and buttons as Episodes.
require __DIR__ . '/../lib/board.php';
require_once __DIR__ . '/../lib/bsides.php';
$user = dtm_require_admin();
$want = (string)($_GET['kind'] ?? '');
$bsideErr = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['done', 'undone'], true)) {
  dtm_check_csrf();
  $sid = (string)($_POST['id'] ?? ''); $done = $_POST['action'] === 'done';
  dtm_json_update('scripts.json', function ($l) use ($sid, $done) {
    foreach ($l as &$s) if (($s['id'] ?? '') === $sid && ($s['kind'] ?? 'episode') !== 'episode') {
      $s['status'] = $done ? 'published' : 'ready';
      if ($done && empty($s['date'])) $s['date'] = date('Y-m-d');
      if (!$done) $s['date'] = '';
      $s['updated'] = date('c');
    }
    return $l;
  });
  header('Location: side.php' . (isset($_GET['kind']) ? '?kind=' . urlencode((string)$_GET['kind']) : '') . ($done ? (isset($_GET['kind']) ? '&' : '?') . 'marked=1' : '')); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bside') {
  dtm_check_csrf();
  $new = dtm_bside_build((array)($_POST['ids'] ?? []), (string)($_POST['title'] ?? ''));
  if ($new !== '') { header('Location: scripts.php?edit=' . urlencode($new) . '&saved=1'); exit; }
  $bsideErr = 'Pick at least two stories.';
  $want = 'otr';
}
$groups = dtm_board('side');
if ($want !== '' && in_array($want, DTM_SIDE_KINDS, true)) foreach ($groups as &$g) $g = array_values(array_filter($g, fn($r) => $r['kind'] === $want));
unset($g);
$news = glob(DTM_ROOT . '/lib/news/*.md') ?: [];
rsort($news);
dtm_page_start('Side Stories', $user, true);
?>
<section class="admin-card">
  <h1 class="metal">Side Stories</h1>
  <p class="small">Everything outside the numbered episodes. Same buttons: Prompter, Images, Transcript.</p>
  <?php if (isset($_GET['marked'])): ?><p class="notice ok bang" role="status">Marked done. It's under Published now (Undo is right there if you need it).</p><?php endif; ?>
  <p class="kind-tabs small">
    <a href="side.php"<?= $want === '' ? ' class="on"' : '' ?>>All</a>
    <?php foreach (DTM_SIDE_KINDS as $k): ?><a href="side.php?kind=<?= h($k) ?>"<?= $want === $k ? ' class="on"' : '' ?>><?= h(DTM_SCRIPT_KINDS[$k]) ?></a><?php endforeach; ?>
  </p>
  <?php if ($want !== 'otr'): ?>
  <p class="btn-row">
    <a class="pull-btn bang link-btn" href="scripts.php?new=1&amp;kind=<?= h($want !== '' ? $want : 'otr') ?>">New <?= h($want !== '' ? DTM_SCRIPT_KINDS[$want] : 'side story') ?></a>
  </p>
  <?php endif; ?>
  <?php if ($want === 'otr'): $pool = dtm_bside_pool(); ?>
  <div class="bside-build">
    <div class="bside-head"><h2 class="bang saved-h board-h">Stories <span class="small">(<?= count($pool) ?>)</span></h2>
      <span class="small">Tick them in the order you want, then Make it one B-Side.</span>
      <a class="small" href="scripts.php?new=1&amp;kind=otr">+ New story</a></div>
    <?php if ($bsideErr): ?><p class="notice err bang" role="alert"><?= h($bsideErr) ?></p><?php endif; ?>
    <?php if (!$pool): ?><p class="small">No single stories yet.</p><?php else: ?>
    <form method="post" id="bside-form">
      <?= dtm_csrf_field() ?><input type="hidden" name="action" value="bside">
      <ul class="bside-pool">
        <?php foreach ($pool as $p): ?>
        <li><label><input type="checkbox" name="ids[]" value="<?= h($p['id']) ?>" data-min="<?= h((string)$p['min']) ?>"> <b><?= h($p['title']) ?></b> <span class="small"><?= h((string)$p['min']) ?> min</span></label> <a class="small" href="prompter.php?id=<?= h(urlencode($p['id'])) ?>">Read</a> <a class="small" href="scripts.php?edit=<?= h(urlencode($p['id'])) ?>">Edit</a></li>
        <?php endforeach; ?>
      </ul>
      <p class="btn-row"><input type="text" name="title" maxlength="120" placeholder="Title (optional)" class="bside-title"> <button type="submit" class="pull-btn bang">Make it one B-Side</button> <span class="small" id="bside-total">Pick 2 or more.</span></p>
    </form>
    <script>
    (function(){var f=document.getElementById('bside-form');if(!f)return;var order=[];
    function upd(){var n=0,m=0;order.forEach(function(b){n++;m+=parseFloat(b.dataset.min)||0;});
      var t=document.getElementById('bside-total');
      t.textContent=n<2?'Pick 2 or more.':n+' stories, '+m.toFixed(1)+' min of script, about '+Math.round(m*2.7)+' to '+Math.round(m*3.6)+' min finished with Pat.';}
    f.addEventListener('change',function(e){var b=e.target;if(b.name!=='ids[]')return;order=order.filter(function(x){return x!==b;});if(b.checked)order.push(b);upd();});
    f.addEventListener('submit',function(){order.forEach(function(b){var h=document.createElement('input');h.type='hidden';h.name='ids[]';h.value=b.value;f.appendChild(h);b.disabled=true;});});
    })();
    </script>
    <?php endif; ?>
  </div>
  <?php
    // B-Sides tab (Duck, Nov 29: "too many sections"): single stories show once, in the picker above. Below it, only
    // the built B-Side episodes, and only the sections that have something in them.
    $poolIds = array_flip(array_column($pool, 'id'));
    foreach ($groups as &$g) $g = array_values(array_filter($g, fn($r) => !isset($poolIds[$r["script"]["id"] ?? ""])));
    unset($g);
    $built = array_filter(['published' => 'x', 'ready' => 'x', 'draft' => 'x'], fn($k) => !empty($groups[$k]), ARRAY_FILTER_USE_KEY);
    if ($built): ?><h2 class="bang saved-h board-h bside-eps-h">B-Side episodes</h2><?= dtm_board_html($groups, $built) ?><?php endif; ?>
  <?php else: ?>
  <?= dtm_board_html($groups, ['published' => 'Nothing out yet.', 'ready' => 'Nothing ready.', 'draft' => 'No drafts yet. Hit New to start one.']) ?>
  <?php endif; ?>
</section>
<?php dtm_page_end();
