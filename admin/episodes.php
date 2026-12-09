<?php
// Episodes: numbered list with status, publish date, links, and the script behind each one.
require __DIR__ . '/../lib/board.php';
$user = dtm_require_admin();
try { dtm_episodes_autopublish(); } catch (Throwable $t) { /* never block the page */ }
try { dtm_episodes_unplan_dec9(); } catch (Throwable $t) {}
$id = (string)($_GET['edit'] ?? '');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  dtm_check_csrf();
  $action = (string)($_POST['action'] ?? '');
  $pid = (string)($_POST['id'] ?? '');
  if ($action === 'plan') { // drag to plan (Dec 9)
    $keys = json_decode((string)($_POST['order'] ?? '[]'), true);
    $n = dtm_plan_episodes(is_array($keys) ? array_slice($keys, 0, 200) : []);
    header('Content-Type: application/json'); echo json_encode(['ok' => true, 'planned' => $n]); exit;
  }
  if ($action === 'delete' && $pid !== '') {
    dtm_delete_episode($pid);
    header('Location: episodes.php?deleted=1'); exit;
  }
  if ($action === 'make' && ($sid = (string)($_POST['script_id'] ?? '')) !== '') {
    $eid = dtm_make_episode_from_script($sid);
    if ($eid) { header('Location: episodes.php?edit=' . urlencode($eid) . '&made=1'); exit; }
    $error = 'Pick a script from the library.';
  }
  if ($action === 'save' && $pid !== '') {
    [$ok, $err] = dtm_save_episode($_POST, $pid);
    if ($ok) { header('Location: episodes.php?edit=' . urlencode($pid) . '&saved=1'); exit; }
    $error = $err; $id = $pid;
  }
}

$episodes = dtm_episodes();
$scripts = dtm_scripts();
$byId = [];
foreach ($scripts as $s) $byId[$s['id']] = $s;
$library = array_values(array_filter($scripts, fn($s) => (string)$s['episode'] === '' && $s['kind'] === 'episode'));
$current = $id !== '' ? dtm_episode($id) : null;
if ($current && $error) $current = array_merge($current, array_intersect_key($_POST, $current));
dtm_page_start('Episodes', $user, true);
?>
<?php if ($current): $c = $current; ?>
<section class="admin-card">
  <p class="small"><a href="episodes.php">All episodes</a><?php if ($c['script_id'] !== '' && isset($byId[$c['script_id']])): ?> · <a href="scripts.php?edit=<?= h(urlencode($c['script_id'])) ?>">Edit script</a><?php endif; ?></p>
  <h1 class="metal">Episode <?= h($c['number']) ?></h1>
  <?php if (isset($_GET['made'])): ?><p class="notice ok bang" role="status">It's an episode now. Fill in the rest when it's recorded and out.</p><?php endif; ?>
  <?php if (isset($_GET['saved'])): ?><p class="notice ok bang" role="status">Saved.</p><?php endif; ?>
  <?php if ($error): ?><p class="notice err bang" role="alert"><?= h($error) ?></p><?php endif; ?>
  <form method="post" class="admin-form">
    <?= dtm_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= h($c['id']) ?>">
    <label for="number" class="bang">Episode #</label>
    <input id="number" name="number" type="text" inputmode="numeric" required maxlength="10" value="<?= h($c['number']) ?>">
    <label for="title" class="bang">Title</label>
    <input id="title" name="title" type="text" required maxlength="160" value="<?= h($c['title']) ?>">
    <label for="subtitle" class="bang">Subtitle</label>
    <input id="subtitle" name="subtitle" type="text" maxlength="160" value="<?= h($c['subtitle']) ?>">
    <label for="status" class="bang">Status</label>
    <select id="status" name="status" class="admin-select">
      <?php foreach (DTM_EPISODE_STATUSES as $k => $label): ?><option value="<?= h($k) ?>"<?= $c['status'] === $k ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
    </select>
    <label for="date" class="bang">Publish date</label>
    <input id="date" name="date" type="date" value="<?= h($c['date']) ?>">
    <label for="youtube" class="bang">YouTube link</label>
    <input id="youtube" name="youtube" type="url" placeholder="https://youtu.be/..." value="<?= h($c['youtube']) ?>">
    <label for="spotify" class="bang">Spotify link</label>
    <input id="spotify" name="spotify" type="url" placeholder="https://open.spotify.com/episode/..." value="<?= h($c['spotify']) ?>">
    <label for="script_id" class="bang">Script</label>
    <select id="script_id" name="script_id" class="admin-select">
      <option value="">(none)</option>
      <?php foreach ($scripts as $s): if ((string)$s['episode'] !== '' && $s['id'] !== $c['script_id']) continue; ?>
        <option value="<?= h($s['id']) ?>"<?= $s['id'] === $c['script_id'] ? ' selected' : '' ?>><?= h($s['title']) ?></option>
      <?php endforeach; ?>
    </select>
    <label for="notes" class="bang">Notes</label>
    <textarea id="notes" name="notes" rows="4" class="script-box" placeholder="Recording notes, shirt/light used, clip ideas..."><?= h($c['notes']) ?></textarea>
    <div class="btn-row">
      <button type="submit" class="pull-btn bang">Save</button>
      <?php if ($c['script_id'] !== '' && isset($byId[$c['script_id']])): ?>
        <a class="pull-btn bang link-btn" href="prompter.php?id=<?= h(urlencode($c['script_id'])) ?>">Prompter</a>
        <a class="pull-btn bang link-btn" href="images.php?id=<?= h(urlencode($c['script_id'])) ?>">Images</a>
        <a class="pull-btn bang link-btn" href="edit.php?script=<?= h(urlencode($c['script_id'])) ?>">Transcript</a>
      <?php endif; ?>
    </div>
  </form>
  <h2 class="bang saved-h">Description line</h2>
  <p>Paste this at the end of the YouTube, Spotify and Apple descriptions. It points to the <a href="<?= h(dtm_episode_page_path((string)$c['number'])) ?>" target="_blank" rel="noopener">public Sources &amp; Credits page</a><?= $c['script_id'] === '' ? ' (pick a script above, or the page stays empty)' : '' ?>.</p>
  <?= dtm_copy_line(dtm_description_line((string)$c['number'])) ?>
  <form method="post" onsubmit="return confirm('Remove Episode <?= h($c['number']) ?>? Its script goes back to the library.')">
    <?= dtm_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($c['id']) ?>">
    <button type="submit" class="signout-btn bang">Remove episode</button>
  </form>
</section>
<?php else: ?>
<section class="admin-card">
  <h1 class="metal">Episodes</h1>
  <?php if (isset($_GET['deleted'])): ?><p class="notice ok bang" role="status">Removed. Its script is back with the unnumbered ones.</p><?php endif; ?>
  <?php if ($error): ?><p class="notice err bang" role="alert"><?= h($error) ?></p><?php endif; ?>
  <p class="small">The main show. Scripts get a number when you make them an episode. Side stuff (B-Sides, Mic Swap, Fresh Tracks) lives in <a href="side.php">Side Stories</a>.</p>
  <p><a class="pull-btn bang link-btn" href="scripts.php?new=1&amp;kind=episode">New script</a></p>
  <p class="small plan-hint">Hold a row and drag it: up or down in Planned changes its episode number, into Planned makes it an episode, out of Planned unmarks it.</p>
  <?= dtm_board_html(dtm_board('main'), ['published' => 'Nothing out yet.', 'planned' => 'No numbered episodes waiting.', 'ready' => 'Nothing ready.', 'draft' => 'No drafts.'], true) ?>
  <script>
  // Drag to plan (Dec 9). Hold about a third of a second, then drag. Works with a mouse or a finger.
  (() => {
    const lists = [...document.querySelectorAll('.board.sortable')]; if (!lists.length) return;
    const planned = document.querySelector('.board.sortable[data-group="planned"]');
    let timer = null, drag = null, ph = null, sx = 0, sy = 0, offY = 0;
    const save = () => {
      const order = [...planned.querySelectorAll('li[data-key]')].map(li => li.dataset.key);
      const fd = new FormData(); fd.append('csrf', <?= json_encode(dtm_csrf()) ?>); fd.append('action', 'plan'); fd.append('order', JSON.stringify(order));
      document.body.classList.add('plan-saving');
      fetch('episodes.php', {method: 'POST', body: fd, credentials: 'same-origin'}).then(r => r.json()).then(() => location.reload())
        .catch(() => { alert("Couldn't save that order. Reload and try again."); location.reload(); });
    };
    const start = (li, e) => {
      const r = li.getBoundingClientRect(); offY = e.clientY - r.top;
      ph = document.createElement('li'); ph.className = 'drop-ph'; ph.style.height = r.height + 'px';
      li.parentNode.insertBefore(ph, li);
      drag = li; li.classList.add('dragging'); li.style.width = r.width + 'px'; li.style.left = r.left + 'px'; li.style.top = (e.clientY - offY) + 'px';
      document.body.classList.add('plan-dragging');
      lists.forEach(u => u.querySelector('.empty-li')?.remove());
    };
    const move = e => {
      drag.style.top = (e.clientY - offY) + 'px';
      const under = document.elementFromPoint(e.clientX, e.clientY);
      const ul = under && under.closest('.board.sortable');
      if (!ul) return;
      const li = under.closest('li[data-key]');
      if (li && li !== drag) { const r = li.getBoundingClientRect(); ul.insertBefore(ph, e.clientY < r.top + r.height / 2 ? li : li.nextSibling); }
      else if (!li && ph.parentNode !== ul) ul.appendChild(ph);
      if (e.clientY < 60) scrollBy(0, -12); else if (e.clientY > innerHeight - 60) scrollBy(0, 12);
    };
    const end = () => {
      clearTimeout(timer); timer = null; if (!drag) return;
      const was = drag.closest('ul') === planned, now = ph.parentNode === planned, oldNext = drag.nextSibling;
      ph.parentNode.insertBefore(drag, ph); ph.remove();
      drag.classList.remove('dragging'); drag.style.cssText = ''; document.body.classList.remove('plan-dragging');
      drag = null;
      if (was || now) save();
    };
    document.addEventListener('pointerdown', e => {
      const li = e.target.closest('.board.sortable li[data-key]'); if (!li || e.target.closest('a,button,form,input,select')) return;
      sx = e.clientX; sy = e.clientY;
      timer = setTimeout(() => { timer = null; start(li, e); }, 320);
    });
    document.addEventListener('pointermove', e => {
      if (timer && Math.hypot(e.clientX - sx, e.clientY - sy) > 8) { clearTimeout(timer); timer = null; }
      if (drag) { e.preventDefault(); move(e); }
    }, {passive: false});
    document.addEventListener('touchmove', e => { if (drag) e.preventDefault(); }, {passive: false});
    document.addEventListener('pointerup', end); document.addEventListener('pointercancel', end);
    document.addEventListener('contextmenu', e => { if (drag || e.target.closest('.board.sortable li')) e.preventDefault(); });
  })();
  </script>
  <?php if ($library): ?>
  <form method="post" class="admin-form make-ep">
    <?= dtm_csrf_field() ?><input type="hidden" name="action" value="make">
    <label for="script_id" class="bang">Next up: Episode <?= h(dtm_next_episode_number()) ?></label>
    <div class="btn-row">
      <select id="script_id" name="script_id" class="admin-select" required>
        <option value="">Pick a script...</option>
        <?php foreach ($library as $s): ?><option value="<?= h($s['id']) ?>"><?= h($s['title']) ?> (<?= h(DTM_SCRIPT_STATUSES[$s['status']] ?? 'Draft') ?>)</option><?php endforeach; ?>
      </select>
      <button type="submit" class="pull-btn bang">Make it an episode</button>
    </div>
  </form>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php dtm_page_end();
