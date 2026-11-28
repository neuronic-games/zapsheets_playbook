<?php
// renumberDevSessions.php — change session numbers in a game's dev tab (the session dialog: when a session's number is
// changed, the sessions of that type after it follow on from it).
//
// POST id (sheet), game, changes (JSON [{date, event, old, new}]) → {ok, updated} or {error}
require_once __DIR__ . '/gbGate.php'; gbGate(['devboard']);   // GameBoard account: signed in, the sheet's owner, the app unlocked
error_reporting(0);
header('Content-Type: application/json');
require __DIR__ . '/../dotEnv.php';
require_once __DIR__ . '/refreshJson.php';

$sheetId = trim((string) ($_POST['id'] ?? ''));
$game    = trim((string) ($_POST['game'] ?? ''));
$changes = json_decode((string) ($_POST['changes'] ?? '[]'), true);
if (!preg_match('/^[A-Za-z0-9_\-]{20,128}$/', $sheetId) || $game === '') { echo json_encode(['error' => 'Missing sheet or game']); exit; }
if (!is_array($changes) || count($changes) > 500) { echo json_encode(['error' => 'Bad changes']); exit; }
$changes = array_values(array_map(function ($c) {
    return ['date' => (string) ($c['date'] ?? ''), 'event' => (string) ($c['event'] ?? ''), 'old' => (string) ($c['old'] ?? ''), 'new' => preg_replace('/[^0-9A-Za-z.\-]/', '', (string) ($c['new'] ?? ''))];
}, $changes));
$tab    = '[' . $game . '] dev';
$python = $_ENV['PYTHON'] ?? 'python3';
$cmd    = escapeshellarg($python) . ' ' . escapeshellarg(__DIR__ . '/grenumberdevsessions.py') . ' '
        . escapeshellarg($sheetId . '|' . base64_encode(json_encode(['tab' => $tab, 'changes' => $changes], JSON_UNESCAPED_UNICODE))) . ' 2>&1';
$res    = json_decode(trim((string) shell_exec($cmd)), true);
if (!is_array($res)) { echo json_encode(['error' => 'No response from the sheet script']); exit; }
if (!empty($res['ok']) && !empty($res['updated'])) refreshJson($python, $sheetId, $tab);
echo json_encode($res);
