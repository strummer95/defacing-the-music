<?php
// Sends a Guest List mailing in small batches (the page calls this over and over until it's done),
// so a big list never hits the hosting's time limit. Each address gets one copy per mailing, even on retries.
require __DIR__ . '/../lib/mailer.php';
$user = dtm_require_admin();
header('Content-Type: application/json');
$out = function (array $a) { echo json_encode($a); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $out(['error' => 'POST only']);
dtm_check_csrf();
session_write_close();
if (!dtm_mail_ready()) $out(['error' => 'Gmail is not set up yet.']);
@set_time_limit(120);
$id = preg_replace('/[^a-f0-9]/', '', (string)($_POST['id'] ?? ''));
// One sender at a time: a reload while a batch is still going out must not send that batch again.
$lock = @fopen(dtm_data_dir() . '/mail-send.lock', 'c');
if (!$lock) $out(['error' => "The site couldn't start sending (is the web hosting full?)."]);
if (!flock($lock, LOCK_EX | LOCK_NB)) $out(['busy' => true]);
$log = dtm_json_read('mail-log.json');
$m = $log['mailings'][$id] ?? null;
if (!$m) $out(['error' => 'No such mailing.']);
$subs = array_map(fn($r) => strtolower($r['email']), dtm_subscribers());
$todo = array_values(array_diff($subs, $m['sent'] ?? [], array_keys($m['failed'] ?? [])));
$room = DTM_MAIL_DAILY_CAP - dtm_mail_sent_today($log);
if ($todo && $room <= 0) $out(['error' => "Gmail's daily limit is close, so I stopped. Come back tomorrow and hit Send again: it picks up where it left off.", 'sent' => count($m['sent'] ?? []), 'total' => count($subs)]);
$batch = array_slice($todo, 0, min(10, max(0, $room)));
$failed = []; $fatal = '';
if ($batch) {
  $smtp = new DtmSmtp(dtm_mail_cfg());
  try {
    $smtp->open();
    foreach ($batch as $to) {
      [$text, $html, $unsub] = dtm_mail_bodies($m['body'], $to);
      try { $smtp->send($to, $m['subject'], $text, $html, $unsub); }
      catch (DtmBadAddress $e) { $failed[$to] = $e->getMessage(); continue; }
      // Note each one as it goes, so a request that dies mid-batch doesn't send it again.
      dtm_json_update('mail-log.json', function ($log) use ($id, $to) {
        $log['mailings'][$id]['sent'][] = $to;
        $log['sends'][] = time();
        return $log;
      });
    }
  } catch (RuntimeException $e) {
    // Stop here: whoever hasn't been sent to stays unsent, so resuming picks them up.
    $fatal = rtrim($e->getMessage(), ' :.') . '. Paused. Nobody left was marked failed: resume it later from Past emails.';
  }
  $smtp->close();
}
$log = dtm_json_update('mail-log.json', function ($log) use ($id, $failed, $todo, $batch, $fatal) {
  $now = time();
  $log['mailings'][$id]['failed'] = ($log['mailings'][$id]['failed'] ?? []) + $failed;
  $log['sends'] = array_values(array_filter($log['sends'] ?? [], fn($t) => $t >= $now - 86400));
  if ($fatal === '' && $batch && count($todo) === count($batch)) $log['mailings'][$id]['finished'] = date('c');
  return $log;
});
$m = $log['mailings'][$id];
$out(['sent' => count($m['sent']), 'failed' => count($m['failed'] ?? []), 'total' => count($subs), 'done' => !empty($m['finished']) || (!$todo && $fatal === ''), 'error' => $fatal]);
