<?php
// Background fetch for admin > Stats. Dec 11 (Duck: "its taking very long to fetch or isnt working"): a Refresh used to
// wait inside the request (behind any fetch already running, then Facebook/Instagram, which are slow) until Cloudflare
// gave up at 100 seconds. Now the request answers right away and the fetch runs after the answer; the page polls
// ?status=1 every few seconds and reloads itself the moment new numbers land.
require __DIR__ . '/../lib/analytics.php';
$user = dtm_require_admin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$lockDir = dtm_data_dir() . '/analytics-fetch.lockdir';
$running = function () use ($lockDir) { clearstatcache(true, $lockDir); return is_dir($lockDir) && time() - (int)@filemtime($lockDir) < 240; };
if (isset($_GET['status'])) { session_write_close(); echo json_encode(['ok' => true, 'fetched' => (int)(dtm_an_state()['fetched'] ?? 0), 'running' => $running()]); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok' => false]); exit; }
dtm_check_csrf();
session_write_close();
ignore_user_abort(true);
@set_time_limit(300);
$before = (int)(dtm_an_state()['fetched'] ?? 0);
$force = !empty($_POST['force']);
$work = function () use ($force, $before, $running) {
  // A fetch already running (page open elsewhere, the phone app, the hourly ping): let it finish, its numbers count.
  if ($force) for ($i = 0; $i < 45 && $running(); $i++) sleep(2);
  if (!($force && (int)(dtm_an_state()['fetched'] ?? 0) > $before)) dtm_an_refresh($force, true);
  try { require_once __DIR__ . '/../lib/episodes.php'; dtm_episodes_autopublish(); } catch (Throwable $t) {}
};
if (function_exists('fastcgi_finish_request')) {
  echo json_encode(['ok' => true, 'started' => true, 'before' => $before]), "\n";
  fastcgi_finish_request();
  $work();
  exit;
}
// No way to answer early on this server: fetch first (no slow detail), then answer.
$errors = dtm_an_refresh($force, false);
try { require_once __DIR__ . '/../lib/episodes.php'; dtm_episodes_autopublish(); } catch (Throwable $t) {}
echo json_encode(['ok' => true, 'started' => false, 'before' => $before, 'fetched' => (int)(dtm_an_state()['fetched'] ?? 0) > $before, 'problems' => array_keys($errors)]), "\n";
