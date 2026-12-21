<?php
// Stats fetching, one step per request (Dec 11). POST step=youtube|yta|meta|tiktok|finish|slow (force=1 for Refresh).
// Each step is one platform, so nothing runs long enough for Cloudflare to cut it off. See dtm_an_refresh_step().
require __DIR__ . '/../lib/analytics.php';
$user = dtm_require_admin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok' => false]); exit; }
dtm_check_csrf();
session_write_close();
$step = (string)($_POST['step'] ?? '');
if (!in_array($step, array_merge(array_keys(DTM_AN_STEPS), ['slow']), true)) { http_response_code(400); echo json_encode(['ok' => false]); exit; }
dtm_an_refresh_step($step, !empty($_POST['force']));
$st = dtm_an_state();
echo json_encode(['ok' => true, 'step' => $step, 'problems' => array_keys($st['run_errors'] ?? [])]), "\n";
