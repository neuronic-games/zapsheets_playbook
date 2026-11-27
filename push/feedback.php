<?php
/**
 * feedback.php — the Feedback item in every app's menu (js/gb-feedback.js).
 *
 * POST app (CardBoard | DevBoard | PitchBoard | BillBoard | GameBoard), note, name, email, page (the page it was sent from),
 *      cbt (the GameBoard account token, when signed in: its name and email are used)
 *   → {ok} or {error}
 *
 * Saved the NoteBoard way (gsubmitnote.py) in the GameBoard Admin sheet: one "[{App}] notes" tab per app
 * (Date | Name | Email | Note). Each app is also listed in the Admin sheet's NoteBoard (sheets/{admin}/noteboard-index.json),
 * so all feedback can be read at /{admin sheet id}/noteboard.
 */
error_reporting(0);
header('Content-Type: application/json');
require __DIR__ . '/../dotEnv.php';
require_once __DIR__ . '/gameboardAuth.php';

function fbOut(array $a): void { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fbOut(['error' => 'POST only']);

$apps = ['CardBoard', 'DevBoard', 'PitchBoard', 'BillBoard', 'GameBoard'];
$app  = trim((string) ($_POST['app'] ?? ''));
if (!in_array($app, $apps, true)) $app = 'GameBoard';
$note = trim(str_replace("\r\n", "\n", (string) ($_POST['note'] ?? '')));
if ($note === '') fbOut(['error' => 'Write your feedback first']);
if (mb_strlen($note) > 5000) fbOut(['error' => 'That’s a bit long — up to 5,000 characters, please']);
$name  = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 100);
$email = mb_substr(trim((string) ($_POST['email'] ?? '')), 0, 200);
$page  = mb_substr(trim((string) ($_POST['page'] ?? '')), 0, 300);

// Signed in: the account's own name and email
$p = function_exists('cbReadToken') ? cbReadToken(cbRequestToken()) : null;
if ($p && !empty($p['e'])) {
    $email = (string) $p['e'];
    if (!empty($p['n'])) $name = (string) $p['n'];
}

// No more than 10 notes an hour from one place
$admin = $_ENV['GAMEBOARD_ADMIN_SHEET'] ?? ($_ENV['CARDBOARD_ADMIN_SHEET'] ?? CB_ADMIN_SHEET);
$dir   = dirname(__DIR__) . '/sheets/' . $admin;
if (!is_dir($dir)) @mkdir($dir, 0755, true);
$rf    = $dir . '/_feedback_rate.json';
$rate  = json_decode((string) @file_get_contents($rf), true) ?: [];
$ip    = md5((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
$now   = time();
foreach ($rate as $k => $ts) { $rate[$k] = array_values(array_filter((array) $ts, function ($t) use ($now) { return $t > $now - 3600; })); if (!$rate[$k]) unset($rate[$k]); }
if (count($rate[$ip] ?? []) >= 10) fbOut(['error' => 'Thanks — that’s a lot of feedback at once. Please try again in a little while.']);
$rate[$ip][] = $now;
@file_put_contents($rf, json_encode($rate), LOCK_EX);

if ($page !== '') $note .= "\n\n(" . $page . ')';
$payload = ['key' => $app, 'game' => $app . ' feedback', 'name' => $name, 'email' => $email, 'note' => $note];
$python  = $_ENV['PYTHON'] ?? 'python3';
$cmd     = escapeshellarg($python) . ' ' . escapeshellarg(__DIR__ . '/gsubmitnote.py') . ' '
         . escapeshellarg($admin . '|' . base64_encode(json_encode($payload, JSON_UNESCAPED_UNICODE))) . ' 2>&1';
$res     = json_decode(trim((string) shell_exec($cmd)), true);
if (empty($res['ok'])) fbOut(['error' => 'Couldn’t send it — ' . (is_array($res) && !empty($res['error']) ? $res['error'] : 'please try again')]);

// List the app in the Admin sheet's NoteBoard (hash → key), once
$ix = $dir . '/noteboard-index.json';
$index = json_decode((string) @file_get_contents($ix), true) ?: [];
if (!in_array($app, $index, true)) { $index[substr(md5($app), 0, 12)] = $app; @file_put_contents($ix, json_encode($index, JSON_UNESCAPED_UNICODE), LOCK_EX); }

fbOut(['ok' => true]);
