<?php
/**
 * icon.php — the icon libraries (icons/{license holder}/{name}.svg, from game-icons.net) for CardBoard.
 *
 *   GET ?list=1               → icons/index.json: [{id, name, url, license, icons:[names]}]
 *   GET ?i={lib}/{name}&c=hex → that icon as SVG in that colour (black when no colour)
 *
 * The libraries are CC BY 3.0 (a few CC0): CardBoard credits the license holders of the icons used on the print sheets.
 * Rebuild icons/index.json after adding icons: python3 icons/build-index.py
 */
error_reporting(0);
$dir = dirname(__DIR__) . '/icons';
if (isset($_GET['list'])) {
    header('Content-Type: application/json');
    header('Cache-Control: public, max-age=3600');
    readfile($dir . '/index.json');
    exit;
}
$i = (string) ($_GET['i'] ?? '');
if (!preg_match('#^([a-z0-9\-]{1,40})/([a-z0-9\-]{1,80})$#', $i, $m)) { http_response_code(404); exit; }
$f = $dir . '/' . $m[1] . '/' . $m[2] . '.svg';
if (!is_file($f)) { http_response_code(404); exit; }
$c = preg_replace('/[^0-9a-fA-F]/', '', (string) ($_GET['c'] ?? ''));
$col = strlen($c) === 3 || strlen($c) === 6 ? '#' . $c : (strlen($c) === 8 ? '#' . $c : '#000');
$svg = (string) file_get_contents($f);
$svg = str_replace(['fill="#000"', 'fill="#000000"', 'fill="black"'], 'fill="' . $col . '"', $svg);
header('Content-Type: image/svg+xml');
header('Cache-Control: public, max-age=2592000, immutable');
header('Access-Control-Allow-Origin: *');
echo $svg;
