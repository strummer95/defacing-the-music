<?php
// admin > Promos (DTM-PROMOS-1, Duck, Nov 30): ideas for 60-second-or-less videos Duck records to camera.
// Episode teasers (a fresh take, not an episode clip) and current music news. Read opens the normal prompter.
require __DIR__ . '/../lib/promos.php';
$user = dtm_require_admin();
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  dtm_check_csrf();
  $a = (string)($_POST['action'] ?? '');
  $pid = (string)($_POST['id'] ?? '');
  if ($a === 'status' && $pid !== '') { dtm_promo_set_status($pid, (string)($_POST['status'] ?? '')); header('Location: promos.php?' . http_build_query(array_intersect_key($_GET, ['t' => 1]))); exit; }
  if ($a === 'remove' && $pid !== '') { dtm_promo_remove($pid); header('Location: promos.php?removed=1'); exit; }
  if ($a === 'save') {
    [$err, $pid] = dtm_promo_save($_POST, $pid);
    if ($err === '') { header('Location: promos.php?edit=' . urlencode($pid) . '&saved=1'); exit; }
  }
}
$promos = dtm_promos();
$edit = isset($_GET['new']) ? dtm_promo_blank() : (isset($_GET['edit']) ? dtm_promo((string)$_GET['edit']) : null);
if ($err !== '' && $_SERVER['REQUEST_METHOD'] === 'POST') $edit = array_merge($edit ?? dtm_promo_blank(), $_POST);
$t = (string)($_GET['t'] ?? '');
$shown = array_filter($promos, fn($p) => $t === '' || ($t === 'teaser' ? $p['type'] === 'Episode teaser' : $p['type'] === 'Music news'));
$order = ['idea' => 0, 'recorded' => 1, 'posted' => 2];
usort($shown, fn($a, $b) => [$order[$a['status']] ?? 0, $a['type'] === 'Music news' ? 0 : 1, (string)$b['happened']] <=> [$order[$b['status']] ?? 0, $b['type'] === 'Music news' ? 0 : 1, (string)$a['happened']]);
$age = function (string $d) { if ($d === '') return ''; $n = (int)floor((time() - strtotime($d . ' 12:00')) / 86400); return $n <= 0 ? 'today' : ($n === 1 ? '1 day ago' : "$n days ago"); };
dtm_page_start('Promos', $user, true);
?>
<section class="admin-card promos">
<?php if ($edit !== null): $isNew = ($edit['id'] ?? '') === ''; $words = str_word_count(preg_replace('/\[[^\]]*\]/', '', (string)$edit['script'])); ?>
  <div class="pr-head"><h1 class="metal"><?= $isNew ? 'New promo' : 'Edit promo' ?></h1>
    <a class="small" href="promos.php">‹ All promos</a>
    <?php if (!$isNew): ?><a class="pull-btn bang link-btn" href="prompter.php?promo=<?= h(urlencode($edit['id'])) ?>">Read</a><?php endif; ?></div>
  <?php if (isset($_GET['saved'])): ?><p class="notice ok bang" role="status">Saved.</p><?php endif; ?>
  <?php if ($err): ?><p class="notice err bang" role="alert"><?= h($err) ?></p><?php endif; ?>
  <form method="post" action="promos.php<?= $isNew ? '?new=1' : '?edit=' . h(urlencode($edit['id'])) ?>" class="admin-form pr-form">
    <?= dtm_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= h($edit['id']) ?>">
    <div class="pr-row">
      <label>Type <select name="type" class="admin-select"><?php foreach (DTM_PROMO_TYPES as $ty): ?><option<?= $edit['type'] === $ty ? ' selected' : '' ?>><?= h($ty) ?></option><?php endforeach; ?></select></label>
      <label>Status <select name="status" class="admin-select"><?php foreach (DTM_PROMO_STATUSES as $k => $l): ?><option value="<?= h($k) ?>"<?= $edit['status'] === $k ? ' selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
      <label>Episode # <input name="episode" type="text" maxlength="10" value="<?= h($edit['episode']) ?>" placeholder="teasers"></label>
      <label>Happened <input name="happened" type="date" value="<?= h($edit['happened']) ?>"></label>
    </div>
    <label class="bang">Title <input name="title" type="text" required maxlength="160" value="<?= h($edit['title']) ?>"></label>
    <label class="bang">Hook (the first line, lands in 1 to 2 seconds) <input name="hook" type="text" maxlength="300" value="<?= h($edit['hook']) ?>"></label>
    <label class="bang">Script <span class="small">(<?= (int)$words ?> words, about <?= (int)round($words / 2.5) ?> sec)</span>
      <textarea name="script" rows="12" class="script-box"><?= h($edit['script']) ?></textarea></label>
    <details<?= $isNew ? ' open' : '' ?>><summary class="bang">Beats, checks, sources, length</summary>
      <label>Beats (one per line) <textarea name="beats" rows="5" class="script-box"><?= h(implode("\n", (array)$edit['beats'])) ?></textarea></label>
      <label>Check before recording (one per line; shows yellow at the top of the prompter) <textarea name="flags" rows="3" class="script-box"><?= h(implode("\n", (array)$edit['flags'])) ?></textarea></label>
      <label>Sources (one per line: Title | https://link) <textarea name="sources" rows="3" class="script-box"><?= h(implode("\n", array_map(fn($s) => ($s['title'] ?? $s['label'] ?? '') . ' | ' . ($s['url'] ?? ''), (array)$edit['sources']))) ?></textarea></label>
      <div class="pr-row">
        <label>Length <input name="target_length" type="text" maxlength="60" value="<?= h($edit['target_length']) ?>"></label>
        <label>Format <input name="format" type="text" maxlength="160" value="<?= h($edit['format']) ?>"></label>
      </div>
      <label>Where it sends people <input name="cta" type="text" maxlength="300" value="<?= h($edit['cta']) ?>"></label>
    </details>
    <p class="btn-row"><button type="submit" class="pull-btn bang">Save</button></p>
  </form>
  <?php if (!$isNew): ?>
  <form method="post" onsubmit="return confirm('Remove this promo?')"><?= dtm_csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= h($edit['id']) ?>">
    <button type="submit" class="signout-btn bang">Remove promo</button></form>
  <?php endif; ?>
<?php else: ?>
  <div class="pr-head"><h1 class="metal">Promos</h1>
    <span class="small">60 seconds or less, to camera. Teasers send people to an episode; news hooks strangers.</span>
    <a class="pull-btn bang link-btn" href="promos.php?new=1">New promo</a></div>
  <?php if (isset($_GET['removed'])): ?><p class="notice ok bang" role="status">Removed.</p><?php endif; ?>
  <p class="kind-tabs small">
    <a href="promos.php"<?= $t === '' ? ' class="on"' : '' ?>>All</a>
    <a href="promos.php?t=teaser"<?= $t === 'teaser' ? ' class="on"' : '' ?>>Episode teasers</a>
    <a href="promos.php?t=news"<?= $t === 'news' ? ' class="on"' : '' ?>>Music news</a>
  </p>
  <?php if (!$shown): ?><p class="small">Nothing here yet.</p><?php else: ?>
  <ul class="pr-list">
    <?php foreach ($shown as $p): $news = $p['type'] === 'Music news'; ?>
    <li class="pr-<?= h($p['status']) ?>">
      <span class="ep bang ep-side"><?= $news ? 'NEWS' : ($p['episode'] !== '' ? 'EP ' . h(str_pad($p['episode'], 2, '0', STR_PAD_LEFT)) : 'TEASER') ?></span>
      <span class="pr-main"><b><?= h($p['title']) ?></b>
        <?php if ($p['hook'] !== ''): ?><i class="pr-hook">“<?= h($p['hook']) ?>”</i><?php endif; ?>
        <span class="small pr-meta"><?php if ($news && $p['happened'] !== ''): ?>Happened <?= h(date('M j', strtotime($p['happened']))) ?> · <?= h($age($p['happened'])) ?><?php endif; ?>
          <?php if ($p['flags']): ?><span class="pr-check" title="<?= h(implode("\n", (array)$p['flags'])) ?>">CHECK</span><?php endif; ?></span></span>
      <form method="post" class="pr-status"><?= dtm_csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= h($p['id']) ?>">
        <select name="status" class="admin-select" onchange="this.form.submit()" aria-label="Status"><?php foreach (DTM_PROMO_STATUSES as $k => $l): ?><option value="<?= h($k) ?>"<?= $p['status'] === $k ? ' selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></form>
      <a class="pull-btn bang link-btn pr-read" href="prompter.php?promo=<?= h(urlencode($p['id'])) ?>">Read</a>
      <a class="small" href="promos.php?edit=<?= h(urlencode($p['id'])) ?>">Edit</a>
      <form method="post" class="pr-x" onsubmit="return confirm('Remove “<?= h(addslashes($p['title'])) ?>”?')"><?= dtm_csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= h($p['id']) ?>"><button type="submit" title="Remove" aria-label="Remove">✕</button></form>
    </li>
    <?php endforeach; ?>
  </ul>
  <p class="small">CHECK means something in it still needs checking; it shows in yellow at the top of the prompter. News goes stale fast, so record those first.</p>
  <?php endif; ?>
<?php endif; ?>
</section>
<?php dtm_page_end();
