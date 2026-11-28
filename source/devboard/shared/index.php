<?php
/**
 * DevBoard collaborator share page.
 * URL: /devboard/share/{24-char-hex-hash}
 * Collaborators can view sessions and submit new ones for the shared game.
 */
error_reporting(0);

$_bpFile = __DIR__ . '/../../../dotEnv.php';
if (file_exists($_bpFile)) { require_once $_bpFile; }

$_rp = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$_bp = rtrim($_ENV['BASE_PATH'] ?? '', '/');
$_rp_stripped = ($_bp !== '' && str_starts_with($_rp, $_bp))
    ? substr($_rp, strlen($_bp)) : $_rp;

preg_match('#^/devboard/share/([a-f0-9]{24})/?$#', $_rp_stripped, $_m);
$_token = $_m[1] ?? '';

$_viewFile = __DIR__ . '/../../../shares/dev-collab/' . $_token . '.json';
if (!$_token || !file_exists($_viewFile)) {
    http_response_code(404);
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Not found</title></head>'
       . '<body style="font-family:sans-serif;padding:3rem;text-align:center">'
       . '<h2>Share link not found or expired.</h2></body></html>';
    exit;
}

$_meta     = json_decode(file_get_contents($_viewFile), true) ?: [];
$_sheetId  = $_meta['sheet_id'] ?? '';
$_gameName = $_meta['game']     ?? '';

if (!$_sheetId || !$_gameName) { http_response_code(404); exit; }

// Base URL
$_scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$_host    = $_SERVER['HTTP_HOST'];
$_base    = $_scheme . '://' . $_host . $_bp . '/';

// The contracts' one-line summaries for this game (T&M picks the contract it's for); every game's if none
$_tm_contracts = [];
$_contracts_file = __DIR__ . '/../../../sheets/' . $_sheetId . '/contracts.json';
$_contracts_all  = file_exists($_contracts_file) ? (json_decode(file_get_contents($_contracts_file), true) ?: []) : [];
$_tm_all = [];
foreach (array_reverse($_contracts_all) as $_c) {
    if (strcasecmp(trim((string) ($_c['Type'] ?? '')), 'Invoice') !== 0) continue;   // T&M goes with invoices
    $_sm = '';
    foreach (['Summary', 'Description', 'Game'] as $_k) {   // older invoices have no Summary yet
        $_sm = trim(preg_replace('/\s+/', ' ', ltrim((string) ($_c[$_k] ?? ''), "'")));
        if ($_sm !== '') break;
    }
    if ($_sm === '') continue;
    $_it = ['s' => $_sm, 'ref' => trim(ltrim((string) ($_c['Ref Number'] ?? ($_c['ID'] ?? '')), "'"))];   // shown as "summary (Ref #)"
    if (!in_array($_it, $_tm_all, true)) $_tm_all[] = $_it;
    if (strcasecmp(trim((string) ($_c['Game'] ?? '')), $_gameName) === 0 && !in_array($_it, $_tm_contracts, true)) $_tm_contracts[] = $_it;
}
// T&M for a game goes with that game's invoices only

// Load people names for tester autocomplete
$_people_file  = __DIR__ . '/../../../sheets/' . $_sheetId . '/people.json';
$_people_raw   = file_exists($_people_file)
    ? (json_decode(file_get_contents($_people_file), true) ?: [])
    : [];
$_people_names = [];
foreach ($_people_raw as $_p) {
    $n = trim($_p['Name'] ?? '');
    if ($n) $_people_names[] = $n;
}

// Game image (strip =IMAGE("url") formula if present)
$_gamesFile    = __DIR__ . '/../../../sheets/' . $_sheetId . '/games.json';
$_gameImage    = '';
$_gameLinks    = [];   // Rules / Print / Play / Video → url
$_designers    = '';
if (file_exists($_gamesFile)) {
    $_games = json_decode(file_get_contents($_gamesFile), true) ?: [];
    foreach ($_games as $_g) {
        if (strcasecmp(trim($_g['Name'] ?? ''), $_gameName) === 0) {
            $_raw = trim($_g['Image URL'] ?? $_g['Image'] ?? $_g['ImageURL'] ?? '');
            if (preg_match('/^=IMAGE\("([^"]*)"\)$/i', $_raw, $_im)) {
                $_gameImage = $_im[1];
            } elseif ($_raw) {
                $_gameImage = $_raw;
            }
            $_designers = implode(', ', array_filter(array_map(function ($k) use ($_g) { return trim((string) ($_g['Designer' . $k] ?? $_g['Designer ' . $k] ?? '')); }, [1, 2, 3, 4])));
            // The game's own links (Edit Game): a button for each one it has
            foreach (['Rules' => ['Rules URL', 'RulesURL', 'Rules'], 'Print' => ['Print URL', 'PrintURL', 'Print'], 'Play' => ['Play URL', 'PlayURL', 'Play', 'Link Play'], 'Video' => ['Video URL', 'VideoURL', 'Video']] as $_lbl => $_keys) {
                foreach ($_keys as $_k) {
                    $_u = trim(ltrim(trim((string) ($_g[$_k] ?? '')), "'"));
                    if (preg_match('/^\[.*?\]\((.+)\)\s*$/', $_u, $_mm)) $_u = trim($_mm[1]);   // [text](url)
                    if ($_u === '') continue;
                    if (!preg_match('#^https?://#i', $_u)) $_u = 'https://' . $_u;
                    $_gameLinks[$_lbl] = $_u; break;
                }
            }
            break;
        }
    }
}

// Game public page link (only shown if the page token file exists)
$_gameToken    = substr(md5($_sheetId . '|game|' . $_gameName), 0, 24);
$_gameViewFile = __DIR__ . '/../../../shares/pitch-game-view/' . $_gameToken . '.json';
$_gameUrl      = file_exists($_gameViewFile) ? ($_base . 'game/' . $_gameToken) : '';

function _ds_e(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }

// Load company + logo from settings
$_company  = '';
$_logo_url = '';
$_settingsFile = __DIR__ . '/../../../sheets/' . $_sheetId . '/settings.json';
if (file_exists($_settingsFile)) {
    $_settingsRaw = json_decode(file_get_contents($_settingsFile), true) ?: [];
    foreach ($_settingsRaw as $_s) {
        // PitchBoard-style: {Name: "Company", Value: "..."} or {Name: "Logo", Value: "..."}
        $_n = trim($_s['Name'] ?? '');
        $_v = trim($_s['Value'] ?? '');
        if ($_n === '' && $_v === '') {
            // DevBoard-style: {My Name: "Company", <person>: "..."}
            $_label = trim($_s['My Name'] ?? '');
            $_keys  = array_keys($_s);
            $_val2  = count($_keys) > 1 ? ltrim(trim($_s[$_keys[1]] ?? ''), "'") : '';
            if ($_label === 'Company') { $_company = $_val2; }
            if ($_label === 'Logo') {
                if (preg_match('/^=IMAGE\("([^"]*)"\)$/i', $_val2, $_lm)) { $_logo_url = $_lm[1]; }
                else { $_logo_url = $_val2; }
            }
        } else {
            if ($_n === 'Company') { $_company = ltrim($_v, "'"); }
            if ($_n === 'Logo') {
                $_v2 = ltrim($_v, "'");
                if (preg_match('/^=IMAGE\("([^"]*)"\)$/i', $_v2, $_lm)) { $_logo_url = $_lm[1]; }
                else { $_logo_url = $_v2; }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<base href="<?= _ds_e($_base) ?>" />
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<link rel="icon" type="image/png" sizes="32x32" href="images/db_icon_32.png" />
<link rel="icon" type="image/png" sizes="16x16" href="images/db_icon_16.png" />
<link rel="apple-touch-icon" sizes="180x180" href="images/db_icon_180.png" />
<meta name="apple-mobile-web-app-capable" content="yes" />
<meta name="apple-mobile-web-app-title" content="DevBoard" />
<title><?= _ds_e($_gameName) ?> — DevBoard</title>
<?php require_once dirname(__DIR__, 3) . '/push/linkPreview.php'; echo gbLinkPreview('devboard', $_sheetId, ['title' => $_gameName . ' — DevBoard', 'description' => 'Playtest sessions, notes and TODOs for ' . $_gameName . ', shared with DevBoard.']); ?>
<style>
@font-face { font-family:'DINBlack';   src:url('fonts/DINBlack.woff2') format('woff2'),url('fonts/DINBlack.ttf'); }
@font-face { font-family:'DINRegular'; src:url('fonts/DINMedium.woff2') format('woff2'),url('fonts/DINMedium.ttf'); }

*, *::before, *::after { box-sizing:border-box; }
html, body { margin:0; padding:0; background:#f2f5f8; color:#1a1a2e; min-height:100vh; font-family:'DINRegular',Arial,sans-serif; }

/* ── Not-signed-in banner ── */
#notSignedInBanner {
  display:flex; align-items:center; justify-content:space-between; gap:.75rem;
  background:#fff; border:1.5px solid #d8eaf2; border-radius:8px;
  padding:.6rem .9rem; margin-bottom:.6rem;
  font-family:'DINRegular',sans-serif; font-size:.82rem; color:#555;
}
#notSignedInBanner button {
  flex-shrink:0; font-family:'DINBlack',sans-serif; font-size:.7rem;
  text-transform:uppercase; letter-spacing:.06em;
  background:#1a5f7a; color:#fff; border:none; border-radius:6px;
  padding:.32rem .8rem; cursor:pointer; white-space:nowrap;
  transition:background .15s;
}
#notSignedInBanner button:hover { background:#145070; }

/* ── Top bar ── */
.top-bar { background:#1a5f7a; color:#fff; padding:0 1rem; }
.top-bar-inner { max-width:860px; margin:0 auto; display:flex; align-items:center; gap:.75rem; min-height:48px; }
.top-bar-left-wrap { display:flex; align-items:center; gap:.65rem; }
.top-bar h1 { font-family:'DINBlack',sans-serif; font-size:.9rem; letter-spacing:.04em; text-transform:none; margin:0; cursor:pointer; }
.db-dev   { color:#a8bcd7; }
.db-board { color:#48c4d2; }
.top-bar-logo { height:1.75rem; width:auto; object-fit:contain; display:block; border-radius:3px; }
.top-bar .sep { opacity:.3; font-size:.85rem; }
.top-bar .game-label { font-family:'DINRegular',sans-serif; font-size:.82rem; color:rgba(255,255,255,.65); }
.top-bar .collab-badge {
  margin-left:auto; font-family:'DINBlack',sans-serif; font-size:.62rem; text-transform:uppercase; letter-spacing:.07em;
  background:rgba(255,255,255,.12); color:rgba(255,255,255,.65); border:1px solid rgba(255,255,255,.2);
  border-radius:999px; padding:.2rem .65rem;
}

/* ── Page wrapper ── */
.page { max-width:860px; margin:0 auto; padding:1.25rem 1rem 3rem; }
/* Every game shared with you (the links opened in this browser), in one list */
.my-games { margin:0 0 1rem; }
.my-games-hd { display:flex; align-items:baseline; justify-content:space-between; margin:0 0 .45rem; font-family:'DINBlack',sans-serif; font-size:.62rem; text-transform:uppercase; letter-spacing:.09em; color:#8a95a1; }
.my-games-hd span { font-family:'DINRegular',sans-serif; text-transform:none; letter-spacing:0; font-size:.7rem; color:#a3adb8; }
.my-games-hd a { color:#1a5f7a; }
.my-games-list { display:grid; grid-template-columns:repeat(auto-fill,minmax(190px,1fr)); gap:.5rem; }
.my-game { position:relative; display:flex; align-items:center; gap:.6rem; padding:.45rem .6rem; background:#fff; border:1.5px solid #e3e8ee; border-radius:10px; text-decoration:none; color:#1a2b38; transition:border-color .15s, box-shadow .15s; }
.my-game:hover { border-color:#1a5f7a; box-shadow:0 2px 10px rgba(26,95,122,.12); }
.my-game.cur { border-color:#1a5f7a; background:#eef7fa; }
.my-game-img { flex:none; width:38px; height:38px; border-radius:7px; background:#1a5f7a center/cover no-repeat; color:#fff; display:flex; align-items:center; justify-content:center; font-family:'DINBlack',sans-serif; font-size:1rem; }
.my-game b { display:block; font-family:'DINBlack',sans-serif; font-weight:normal; font-size:.8rem; line-height:1.4; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.my-game small { display:block; font-size:.66rem; color:#8a95a1; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.my-game > div { min-width:0; flex:1; }
.my-game-x { position:absolute; top:2px; right:4px; border:none; background:none; color:#b8c0c8; font-size:.8rem; cursor:pointer; display:none; padding:2px 4px; }
.my-game:hover .my-game-x { display:block; } .my-game-x:hover { color:#d92d20; }
.my-game b { display:flex; align-items:center; gap:.3rem; }
.my-game b > span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; min-width:0; }
.my-game-collab { flex:none; width:14px; height:14px; color:#1a5f7a; }
.my-game.add { border-style:dashed; color:#1a5f7a; }
.my-game.add .my-game-img { background:#eef7fa; color:#1a5f7a; font-size:1.3rem; }
.my-games-fs { display:flex; flex-wrap:wrap; gap:.35rem; margin:0 0 .55rem; }
.my-games-f { display:inline-flex; align-items:center; gap:.3rem; border:1.5px solid #e3e8ee; background:#fff; color:#4a5866; border-radius:999px; padding:.22rem .7rem; font-family:'DINBlack',sans-serif; font-size:.66rem; text-transform:uppercase; letter-spacing:.06em; cursor:pointer; }
.my-games-f i { font-style:normal; font-family:'DINRegular',sans-serif; color:#8a95a1; }
.my-games-f .my-game-collab { width:13px; height:13px; }
.my-games-f:hover { border-color:#1a5f7a; }
.my-games-f.on { background:#1a5f7a; border-color:#1a5f7a; color:#fff; }
.my-games-f.on i, .my-games-f.on .my-game-collab { color:#cfe6ee; }
.my-games-sub { margin:.5rem 0 0; font-size:.72rem; color:#8a95a1; }
.my-games-sub a { color:#1a5f7a; }

/* ── Game cards: the same look as the owner's dashboard; the open one is this share link's game ── */
.game-card { background:#fff; border-radius:10px; box-shadow:0 1px 4px rgba(0,0,0,.08); margin-bottom:.75rem; overflow:hidden; }
.game-card[hidden] { display:none; }
.game-header {
  background:#1a5f7a; color:#fff; padding:.8rem 1rem;
  display:flex; align-items:center; gap:.6rem; cursor:pointer; user-select:none; text-decoration:none;
}
.game-header:hover { background:#145070; }
.game-title { font-family:'DINBlack',sans-serif; font-size:.95rem; letter-spacing:.03em; flex:1; min-width:0; display:flex; align-items:center; gap:.45rem; }
.game-title > span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; min-width:0; }
.gc-collab { flex:none; width:16px; height:16px; color:#9fd3e3; }
.gc-meta { font-family:'DINRegular',sans-serif; font-size:.75rem; color:rgba(255,255,255,.55); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:40%; }
.gc-chev { font-size:.65rem; opacity:.6; flex-shrink:0; transition:transform .22s ease; transform:rotate(-90deg); }
.game-card.open .gc-chev { transform:rotate(0deg); }
.game-card:not(.open) .cur-body { display:none; }
.game-card.add .game-header { background:#fff; color:#1a5f7a; border:1.5px dashed #9cc3d1; border-radius:10px; }
.game-card.add { box-shadow:none; background:transparent; }
.cur-toolbar { display:flex; align-items:center; padding:.5rem 1rem; background:#f7fafb; border-bottom:1px solid #ddeaf0; }
.header-btns { display:flex; align-items:stretch; gap:.45rem; flex-wrap:wrap; margin-left:auto; }
.cur-toolbar .page-link-btn { color:#1a5f7a; border-color:#1a5f7a; }
.cur-toolbar .page-link-btn:hover { background:#1a5f7a; color:#fff; }
.cur-toolbar .add-session-btn { border:1.5px solid #1a5f7a; background:transparent; color:#1a5f7a; }
.cur-toolbar .add-session-btn:hover { background:#1a5f7a; color:#fff; }
.cur-toolbar #addSessionBtn { background:#1a5f7a; color:#fff; }
.cur .sessions-wrap { border:none; border-radius:0; }
.add-session-btn {
  font-family:'DINBlack',sans-serif; font-size:.7rem;
  text-transform:uppercase; letter-spacing:.07em;
  background:#fff; color:#1a5f7a;
  border:none; border-radius:6px;
  padding:.3rem .75rem; cursor:pointer;
  transition:background .15s, color .15s;
}
.add-session-btn:hover { background:#e8f4f8; }
.reload-session-btn {
  font-family:'DINBlack',sans-serif; font-size:.7rem;
  background:#fff; color:#aaa;
  border:1.5px solid #d0d8e0; border-radius:6px;
  padding:.28rem .55rem; cursor:pointer;
  display:inline-flex; align-items:center; align-self:stretch;
  transition:color .15s, border-color .15s;
}
.reload-session-btn:hover { color:#1a5f7a; border-color:#1a5f7a; }
.reload-session-btn.loading svg { animation:sw-spin .7s linear infinite; }
@keyframes sw-spin { to { transform:rotate(360deg); } }
.page-link-btn {
  font-family:'DINBlack',sans-serif; font-size:.7rem;
  text-transform:uppercase; letter-spacing:.07em;
  background:transparent; color:#fff;
  border:1.5px solid rgba(255,255,255,.45); border-radius:6px;
  padding:.28rem .65rem; cursor:pointer; text-decoration:none;
  display:inline-flex; align-items:center; gap:.3rem;
  transition:background .15s, border-color .15s;
}
.page-link-btn:hover { background:rgba(255,255,255,.15); border-color:rgba(255,255,255,.7); }

/* ── Game image ── */
.game-image-wrap { background:#fff; border-left:1px solid #d8eaf2; border-right:1px solid #d8eaf2; text-align:center; }
.game-image-wrap img { max-width:100%; max-height:300px; display:block; margin:0 auto; object-fit:contain; }

/* ── Sessions list ── */
.sessions-wrap { background:#fff; border-radius:0 0 10px 10px; overflow:hidden; border:1px solid #d8eaf2; border-top:none; }

.session-block { border-top:1px solid #e8f0f4; }
.session-block:first-child { border-top:none; }
.session-header {
  display:flex; flex-direction:column; gap:0;
  padding:.7rem 1rem .6rem;
  background:#f0f7fb; border-bottom:1px solid #d8eaf2;
  cursor:pointer; user-select:none; -webkit-user-select:none;
  -webkit-touch-callout:none;
}
.session-header:hover { background:#e6f2f8; }
.session-header { --sess-right:calc(14px + 1.55rem); }   /* the note count (or Copy) ends under the + T&M button */
.session-header-row { position:relative; display:flex; align-items:baseline; gap:.55rem; padding-right:var(--sess-right); }   /* the note count (or Copy) ends under the + T&M button */
.session-type { font-family:'DINBlack',sans-serif; font-size:.72rem; text-transform:uppercase; letter-spacing:.06em; line-height:1; }
.session-type.type-playtest  { color:#1a5f7a; }
.session-type.type-meeting   { color:#6b3fa8; }
.session-type.type-idea      { color:#2e7a52; }
.session-type.type-editing   { color:#a0522d; }
.session-type.type-reporting { color:#2d3a8c; }
.session-type.type-time      { color:#b45309; }
.session-type.type-material  { color:#0f766e; }
.session-block.tm-row > .session-header { background:#fdf8f0; }
.session-block.tm-row > .session-header:hover { background:#faf0e0; }
.session-date     { font-family:'DINRegular',sans-serif; font-size:.72rem; color:#999; }
.session-sep      { color:#ccc; font-size:.6rem; }
.session-location { font-family:'DINRegular',sans-serif; font-size:.72rem; color:#777; }
.session-by       { font-family:'DINRegular',sans-serif; font-size:.72rem; color:#1a5f7a; }
.session-count    { font-family:'DINRegular',sans-serif; font-size:.68rem; color:#bbb; margin-left:auto; white-space:nowrap; }
.session-chevron  { position:absolute; right:.3rem; top:50%; transform:translateY(-50%) rotate(-90deg); font-size:.6rem; opacity:.45; transition:transform .22s ease; }
.session-block.open .session-chevron { transform:translateY(-50%) rotate(0deg); }
.session-edit-btn {
  position:absolute; right:1.7rem; top:50%; transform:translateY(-50%);
  visibility:hidden;
  font-family:'DINBlack',sans-serif; font-size:.7rem;
  text-transform:uppercase; letter-spacing:.07em;
  background:transparent; color:#1a5f7a;
  border:1.5px solid #1a5f7a; border-radius:6px;
  padding:.28rem .65rem; cursor:pointer; white-space:nowrap;
  display:inline-flex; align-items:center; justify-content:center;
  transition:background .15s, color .15s;
}
.session-edit-btn:hover { background:#1a5f7a; color:#fff; }
@media (hover: hover) {
  .session-header:hover .session-edit-btn { visibility:visible; }
}
@media (hover: none) {
  .session-block.open .session-edit-btn { visibility:visible; }
}
.session-testers-line { font-family:'DINRegular',sans-serif; font-size:.72rem; color:#888; font-style:italic; padding-left:.05rem; margin-top:.2rem; }
.session-body-wrap { display:grid; grid-template-rows:0fr; transition:grid-template-rows .22s ease; }
.session-block.open .session-body-wrap { grid-template-rows:1fr; }
.session-body { overflow:hidden; min-height:0; }
.session-empty { padding:.7rem 1rem; font-family:'DINRegular',sans-serif; font-size:.8rem; color:#9aa6b4; font-style:italic; }
.obs-table { width:100%; border-collapse:collapse; }
.obs-table td { padding:.45rem 1rem; font-size:.8rem; line-height:1.5; vertical-align:top; border-bottom:1px solid #f0f4f8; }
.obs-table tr:last-child td { border-bottom:none; }
.obs-table .td-obs { width:50%; color:#222; }
.obs-table .td-sol { width:50%; color:#1a5f7a; border-left:1px solid #d8eaf2; }
.obs-table .td-sol:empty::after { content:'—'; color:#e0e0e0; }
.obs-table .obs-line,.obs-table .obs-bul { display:block; }
.obs-table .obs-bul { padding-left:var(--bul-indent,1.4em); text-indent:calc(-1 * var(--bul-indent,1.4em)); }
/* ── Release notes dialog ── */
.rn-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:1000; align-items:center; justify-content:center; padding:1rem; }
.rn-overlay.open { display:flex; }
.rn-dialog { background:#fff; border-radius:12px; padding:1.4rem 1.5rem 1.2rem; width:100%; max-width:480px; max-height:80vh; display:flex; flex-direction:column; box-shadow:0 8px 32px rgba(0,0,0,.18); }
.rn-dialog h2 { font-family:'DINBlack',sans-serif; font-size:.95rem; margin:0 0 1rem; }
.rn-body { overflow-y:auto; flex:1; display:flex; flex-direction:column; gap:1.1rem; }
.rn-release { display:flex; flex-direction:column; gap:.35rem; }
.rn-version { font-family:'DINBlack',sans-serif; font-size:.7rem; text-transform:uppercase; letter-spacing:.07em; color:#1a5f7a; }
.rn-feature { font-family:'DINRegular',sans-serif; font-size:.82rem; color:#333; line-height:1.45; padding-left:.9rem; position:relative; }
.rn-feature::before { content:'·'; position:absolute; left:0; color:#1a1a2e; font-weight:700; }
.rn-dialog-actions { display:flex; justify-content:flex-end; padding-top:.9rem; }

.dev-empty { padding:2rem 1rem; text-align:center; font-family:'DINRegular',sans-serif; font-size:.85rem; color:#aaa; }
/* ── Overlay & session dialog ── */
.overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:200; align-items:center; justify-content:center; padding:1rem; }
.overlay.open { display:flex; }
.confirm-overlay { z-index:300; }
.session-dialog {
  background:#fff; border-radius:12px;
  padding:1.5rem; width:min(680px,96vw);
  box-shadow:0 8px 32px rgba(0,0,0,.22);
  display:flex; flex-direction:column; gap:1.1rem;
  max-height:92vh; overflow-y:auto;
}
.session-dialog h2 { font-family:'DINBlack',sans-serif; font-size:.95rem; text-transform:uppercase; letter-spacing:.07em; color:#1a5f7a; margin:0; display:flex; align-items:center; gap:.5rem; flex-wrap:wrap; }
.session-dialog > h2 { position:sticky; top:-1.5rem; z-index:6; background:#fff; margin:-1.5rem -1.5rem 0; padding:1.5rem 1.5rem .7rem; border-radius:12px 12px 0 0; box-shadow:0 1px 0 #eef1f5; }   /* the name, rounds and timer stay in view */
.session-dialog h2 > span:not(.sw-display) { color:#1a1a2e; }
.session-dialog-title { flex:1; min-width:0; }
.session-dialog-controls { display:flex; align-items:center; gap:.6rem; margin-left:auto; flex-shrink:0; }
.rounds-wrap { display:flex; align-items:center; gap:.28rem; flex-shrink:0; }
.rounds-btn { background:none; border:1.5px solid #d0d8e0; border-radius:5px; width:2.1rem; height:2.1rem; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; color:#999; font-family:Arial,sans-serif; font-size:1.15rem; line-height:0; transition:border-color .15s,color .15s; padding:0; user-select:none; -webkit-user-select:none; }
.rounds-btn:hover { border-color:#aaa; color:#555; }
.rounds-count { font-family:'DINBlack',sans-serif; font-size:1rem; color:#1a5f7a; min-width:1.6rem; letter-spacing:.02em; display:flex; align-items:center; justify-content:center; height:1.7rem; line-height:1; }
.rounds-label { font-family:'DINRegular',sans-serif; font-size:.72rem; color:#999; letter-spacing:.04em; text-transform:uppercase; display:flex; align-items:center; height:2.1rem; line-height:1; margin-right:.6rem; }
.sw-wrap { display:flex; align-items:center; flex-shrink:0; }
.sw-wrap.sw-expanded { display:flex; align-items:center; }
.sw-panel { display:none; align-items:center; gap:.5rem; background:#fff8f2; border:1.5px solid #e67e22; border-radius:8px; padding:.28rem .5rem .28rem .65rem; animation:sw-expand-in .18s ease; }
.sw-wrap.sw-expanded .sw-panel { display:flex; }
.sw-wrap.sw-expanded #swBtn { display:none; }
@keyframes sw-expand-in { from{opacity:0;transform:scaleX(.88);transform-origin:left} to{opacity:1;transform:scaleX(1)} }
.sw-panel-input { font-size:1.55rem; font-family:'DINBlack',sans-serif; color:#e67e22; border:none; outline:none; background:transparent; width:3ch; text-align:right; -moz-appearance:textfield; }
.sw-panel-input::-webkit-inner-spin-button, .sw-panel-input::-webkit-outer-spin-button { -webkit-appearance:none; }
.sw-panel-unit { font-family:'DINRegular',sans-serif; font-size:.85rem; color:#e67e22; opacity:.65; }
.sw-panel-confirm { background:#e67e22; color:#fff; border:none; border-radius:5px; padding:0 .75rem; cursor:pointer; font-family:'DINBlack',sans-serif; font-size:.75rem; letter-spacing:.04em; align-self:stretch; display:flex; align-items:center; margin-left:.35rem; }
.sw-panel-cancel { background:none; border:none; color:#bbb; cursor:pointer; font-size:1rem; padding:.2rem .3rem; line-height:1; }
.sw-panel-cancel:hover { color:#888; }
.btn-stopwatch { background:none; border:1.5px solid #d0d8e0; border-radius:6px; padding:.35rem .65rem; cursor:pointer; display:inline-flex; align-items:center; gap:.35rem; color:#bbb; font-family:'DINBlack',sans-serif; font-size:.78rem; letter-spacing:.04em; transition:border-color .15s, color .15s, background .15s; user-select:none; -webkit-user-select:none; }
.btn-stopwatch:hover { border-color:#aaa; color:#888; }
.btn-stopwatch.sw-running { border-color:#e67e22; color:#e67e22; background:#fff8f2; position:relative; font-variant-numeric:tabular-nums; }
.btn-stopwatch.sw-running::after { content:''; position:absolute; inset:-2px; border-radius:8px; border:2px solid rgba(230,126,34,.45); animation:sw-ring 1.4s ease-out infinite; pointer-events:none; will-change:transform,opacity; }
@keyframes sw-ring { 0% { transform:scale(1); opacity:.9; } 70%,100% { transform:scale(1.12,1.25); opacity:0; } }
@keyframes sw-pulse { 0%,100% { box-shadow:0 0 0 0 rgba(230,126,34,.35); } 50% { box-shadow:0 0 0 5px rgba(230,126,34,0); } }
@media (max-width:500px) {
  .session-dialog-title { flex-basis:100%; width:100%; }
  .session-dialog-controls { margin-left:0; width:100%; justify-content:center; }
}
.session-meta-wrap { display:flex; flex-direction:column; gap:.9rem; }
.session-meta-left { display:flex; flex-direction:column; gap:.75rem; }
.session-meta-row  { display:grid; grid-template-columns:1fr 1fr; gap:.75rem .9rem; }
.session-people { width:100%; }
@media (min-width:769px) {
  .session-meta-wrap { flex-direction:row; align-items:flex-start; }
  .session-meta-left { flex:1; min-width:0; }
  .session-people { width:190px; flex-shrink:0; }
}
@media (max-width:768px) {
  #sessionOverlay { align-items:flex-end; padding:0; }
  .session-dialog {
    width:100vw; max-width:100vw; border-radius:0;   /* phones: the whole screen */
    margin:0; padding:1.25rem 1rem 1.5rem;
    height:100dvh; max-height:100dvh;
  }
  #sessionOverlay .session-dialog > h2 { border-radius:0; }
  .obs-pair-inputs { grid-template-columns:1fr; }
  .obs-pair-labels label:last-child { display:none; }
  .field-input, .field-textarea { font-size:1rem; }
}
.field-group { display:flex; flex-direction:column; gap:.3rem; }
.field-group label { font-family:'DINBlack',sans-serif; font-size:.68rem; text-transform:uppercase; letter-spacing:.07em; color:#888; }
.field-input {
  display:block; width:100%; padding:.5rem .7rem;
  font-family:'DINRegular',sans-serif; font-size:.85rem; color:#111;
  border:1.5px solid #d0d8e0; border-radius:6px; outline:none;
  background:#fafbfc; transition:border-color .15s;
}
.field-input:focus { border-color:#1a5f7a; background:#fff; }
select.field-input { height:2.45rem; -webkit-appearance:none; appearance:none; background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' viewBox='0 0 10 6'%3E%3Cpath d='M1 1l4 4 4-4' stroke='%23888' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E"); background-repeat:no-repeat; background-position:right .7rem center; padding-right:2rem; }
input[type="date"].field-input { -webkit-appearance:none; appearance:none; min-height:2.45rem; box-sizing:border-box; }
.date-wrap { position:relative; }
.date-wrap input[type="date"] { -webkit-appearance:none; appearance:none; width:100%; box-sizing:border-box; background:#fff; padding-right:2.2rem; cursor:pointer; }
.date-wrap input[type="date"]::-webkit-calendar-picker-indicator { position:absolute; right:0; top:0; bottom:0; width:2.2rem; opacity:0; cursor:pointer; }
.date-wrap::after { content:''; position:absolute; right:.65rem; top:50%; transform:translateY(-50%); width:15px; height:15px; pointer-events:none; background-image:url("data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxNSIgaGVpZ2h0PSIxNSIgdmlld0JveD0iMCAwIDI0IDI0IiBmaWxsPSJub25lIiBzdHJva2U9IiM4ODgiIHN0cm9rZS13aWR0aD0iMiIgc3Ryb2tlLWxpbmVjYXA9InJvdW5kIiBzdHJva2UtbGluZWpvaW49InJvdW5kIj48cmVjdCB4PSIzIiB5PSI0IiB3aWR0aD0iMTgiIGhlaWdodD0iMTgiIHJ4PSIyIi8+PGxpbmUgeDE9IjE2IiB5MT0iMiIgeDI9IjE2IiB5Mj0iNiIvPjxsaW5lIHgxPSI4IiB5MT0iMiIgeDI9IjgiIHkyPSI2Ii8+PGxpbmUgeDE9IjMiIHkxPSIxMCIgeDI9IjIxIiB5Mj0iMTAiLz48L3N2Zz4="); background-repeat:no-repeat; background-size:contain; }
.field-sep { border:none; border-top:1px solid #e8edf0; margin:.1rem 0; }
@keyframes dialog-shake {
  0%,100% { transform:translateX(0); }
  20%     { transform:translateX(-8px); }
  40%     { transform:translateX(8px); }
  60%     { transform:translateX(-5px); }
  80%     { transform:translateX(5px); }
}
.dialog-shake { animation:dialog-shake .35s ease; }
.tm-section-label { font-family:'DINBlack',sans-serif; font-size:.72rem; text-transform:uppercase; letter-spacing:.07em; color:#888; margin:.6rem 0 .5rem; }
.tm-section-header { display:flex; align-items:center; justify-content:space-between; margin:.6rem 0 .5rem; }
.tm-section-header .tm-section-label { margin:0; }
.tm-add-btn { font-family:'DINBlack',sans-serif; font-size:.68rem; text-transform:uppercase; letter-spacing:.06em; border:1px solid #c8d8e0; background:#fff; color:#1a5f7a; padding:.28rem .65rem; border-radius:5px; cursor:pointer; transition:background .15s; }
.tm-add-btn:hover { background:#e8f4f8; }
.tm-time-wrap { position:relative; }
.tm-time-list { display:none; position:absolute; top:calc(100% + 2px); left:0; right:0; background:#fff; border:1px solid #c8d8e0; border-radius:6px; box-shadow:0 4px 14px rgba(0,0,0,.13); z-index:9999; max-height:200px; overflow-y:auto; }
.tm-time-list.open { display:block; }
.tm-time-opt { padding:.38rem .75rem; font-family:'DINRegular',sans-serif; font-size:.85rem; cursor:pointer; color:#1a1a2e; }
.tm-time-opt:hover { background:#e8f4f8; }
.tm-material-row { margin-bottom:.35rem; }
.field-textarea {
  display:block; width:100%; padding:.6rem .75rem;
  font-family:'DINRegular',sans-serif; font-size:.85rem; color:#111; line-height:1.5;
  border:2px solid #1a1a2e; border-radius:6px; outline:none;
  background:#fff; resize:none; overflow:hidden; transition:border-color .15s;
}
.field-textarea::placeholder { color:#c4cdd8; font-style:italic; }
.field-input::placeholder { color:#c4cdd8; }
.field-textarea:focus { border-color:#1a5f7a; }
.obs-pair-empty .field-textarea { border:1.5px solid #d0d8e0; background:#fafbfc; }
.obs-pair-empty .field-textarea:focus { border-color:#1a5f7a; background:#fff; }
.dialog-actions { display:flex; justify-content:flex-end; gap:.6rem; }
.dialog-err { font-size:.78rem; color:#c0392b; display:none; }
.btn-cancel {
  font-family:'DINBlack',sans-serif; font-size:.8rem; text-transform:uppercase; letter-spacing:.06em;
  background:none; border:1.5px solid #ddd; color:#888; border-radius:7px; padding:.5rem 1rem; cursor:pointer;
  transition:border-color .15s, color .15s;
}
.btn-cancel:hover { border-color:#aaa; color:#555; }
.btn-delete {
  font-family:'DINBlack',sans-serif; font-size:.8rem; text-transform:uppercase; letter-spacing:.06em;
  background:none; border:1.5px solid #e53e3e; color:#e53e3e; border-radius:7px; padding:.5rem 1rem; cursor:pointer;
  transition:background .15s, color .15s; margin-right:auto;
}
.btn-delete:hover:not(:disabled) { background:#e53e3e; color:#fff; }
.btn-delete:disabled { opacity:.5; cursor:default; }
.btn-primary {
  font-family:'DINBlack',sans-serif; font-size:.8rem; text-transform:uppercase; letter-spacing:.06em;
  background:#1a5f7a; color:#fff; border:none; border-radius:7px; padding:.5rem 1.2rem; cursor:pointer;
  transition:background .15s;
}
.btn-primary:hover:not(:disabled) { background:#145070; }
.btn-primary:disabled { opacity:.5; cursor:default; }
.obs-kbd-hint {
  display:none; font-family:'DINRegular',sans-serif; font-size:.7rem; color:#c8d0d8; user-select:none; margin-right:auto;
}
@media (hover:hover) { .obs-kbd-hint { display:block; } }
/* Combo box */
.combo-wrap { position:relative; }
.combo-input { display:block; width:100%; padding:.6rem .8rem; font-family:'DINRegular',sans-serif; font-size:.88rem; color:#111; border:1.5px solid #ccc; border-radius:7px; outline:none; background:#fff; transition:border-color .15s; }
.combo-input:focus { border-color:#1a5f7a; }
.combo-dropdown { display:none; position:absolute; left:0; right:0; top:calc(100% + 2px); background:#fff; border:1.5px solid #1a5f7a; border-radius:7px; max-height:200px; overflow-y:auto; z-index:50; box-shadow:0 4px 16px rgba(0,0,0,.12); }
.combo-wrap.open .combo-dropdown { display:block; }
.combo-option { padding:.5rem .8rem; font-family:'DINRegular',sans-serif; font-size:.85rem; cursor:pointer; color:#222; }
.combo-option:hover, .combo-option.highlighted { background:#e8f4f8; color:#1a5f7a; }
.combo-empty { padding:.5rem .8rem; font-size:.8rem; color:#aaa; font-style:italic; }
.tester-row { margin-bottom:.4rem; }
.tester-row:last-child { margin-bottom:0; }
/* Obs pairs */
.obs-pair { margin-bottom:.75rem; }
.obs-pair:last-child { margin-bottom:0; }
.obs-section { display:flex; flex-direction:column; gap:.3rem; }
.obs-pair-labels { display:grid; grid-template-columns:1fr 1fr; gap:.9rem; margin-bottom:.3rem; }
.obs-pair-labels label { font-family:'DINBlack',sans-serif; font-size:.68rem; text-transform:uppercase; letter-spacing:.07em; color:#888; }
.obs-pair-inputs { display:grid; grid-template-columns:1fr 1fr; gap:.9rem; }
.obs-obs-col { display:flex; flex-direction:column; min-width:0; }
.obs-ta-wrap { position:relative; }
.obs-ta-wrap .field-textarea { padding-right:2.1rem; }
.obs-ta-wrap.has-obs-text .obs-img-btn { display:none; }
.obs-img-btn { position:absolute; top:.35rem; right:.35rem; background:rgba(255,255,255,.88); border:1px solid #d0d8e4; border-radius:5px; padding:.22rem .26rem; cursor:pointer; color:#99a; line-height:1; z-index:2; backdrop-filter:blur(2px); transition:color .15s,background .15s,border-color .15s; }
.obs-img-btn:hover { color:#1a5f7a; background:#fff; border-color:#a0b8c8; }
.obs-img-preview img { width:100%; border-radius:6px; border:1px solid #dce8f0; display:block; }
/* Loading / success states */
.loading-msg { text-align:center; padding:2rem 1rem; font-family:'DINRegular',sans-serif; font-size:.85rem; color:#aaa; }
.success-banner { display:none; background:#e8f8ef; border:1px solid #b2dfc4; border-radius:8px; padding:.75rem 1rem; font-family:'DINRegular',sans-serif; font-size:.85rem; color:#2e7a52; margin-bottom:.75rem; }
/* Search bar */
.search-bar { padding:.6rem 0 .5rem; display:flex; gap:.6rem; align-items:center; }
.search-wrap { position:relative; flex:1; }
.search-wrap input { width:100%; padding:0 2rem 0 .8rem; height:2.1rem; font-family:'DINRegular',sans-serif; font-size:.8rem; border:1px solid #c8d6e0; border-radius:6px; outline:none; background:#fff; color:#111; box-sizing:border-box; }
.search-wrap input:focus { border-color:#1a5f7a; }
.search-wrap .search-icon { display:none; }
.search-wrap .search-clear { position:absolute; right:.5rem; top:50%; transform:translateY(-50%); background:none; border:none; color:#aaa; cursor:pointer; font-size:1rem; display:none; padding:0; line-height:1; }
.search-wrap.has-text .search-clear { display:block; }

/* ── Account menu ── */
.top-btn-collab {
  display:inline-flex; align-items:center; justify-content:center;
  background:rgba(255,255,255,.15); color:#fff;
  border:1px solid rgba(255,255,255,.25); border-radius:6px;
  padding:.35rem .55rem; cursor:pointer;
  transition:background .15s; flex-shrink:0;
  margin-left:auto;
}
.top-btn-collab:hover { background:rgba(255,255,255,.28); }
.account-menu-wrap { position:relative; flex-shrink:0; margin-left:auto; }
.account-menu {
  display:none; position:absolute; top:calc(100% + .4rem); right:0;
  background:#1a1a2e; border:1px solid rgba(255,255,255,.2);
  border-radius:8px; min-width:140px; z-index:300;
  box-shadow:0 6px 20px rgba(0,0,0,.4); overflow:hidden;
}
.account-menu.open { display:block; }
.account-menu-item {
  display:block; width:100%; background:none; border:none;
  color:rgba(255,255,255,.85); text-align:left; cursor:pointer;
  font-family:'DINBlack',sans-serif; font-size:.72rem;
  text-transform:uppercase; letter-spacing:.07em;
  padding:.6rem 1rem; transition:background .12s;
}
.account-menu-item:hover { background:rgba(255,255,255,.1); color:#fff; }
.account-menu-divider { border:none; border-top:1px solid rgba(255,255,255,.12); margin:.2rem 0; }
.account-menu-label {
  display:block; padding:.45rem 1rem .2rem;
  font-family:'DINRegular',sans-serif; font-size:.68rem; color:rgba(255,255,255,.4);
  text-transform:uppercase; letter-spacing:.06em; pointer-events:none;
}

/* ── Auth / profile dialog ── */
.auth-dialog {
  background:#fff; border-radius:12px;
  padding:1.5rem; width:min(440px,94vw);
  box-shadow:0 8px 32px rgba(0,0,0,.22);
  display:flex; flex-direction:column; gap:1rem;
  max-height:calc(100dvh - 2rem); overflow-y:auto;
}
.auth-dialog h2 {
  font-family:'DINBlack',sans-serif; font-size:.95rem;
  text-transform:uppercase; letter-spacing:.07em; color:#1a5f7a; margin:0;
}
.auth-status-row {
  display:flex; align-items:center; gap:.75rem;
}
.auth-avatar {
  width:48px; height:48px; border-radius:50%; overflow:hidden; flex-shrink:0;
  background:#e8f4f8; display:flex; align-items:center; justify-content:center;
  font-family:'DINBlack',sans-serif; font-size:.75rem; color:#1a5f7a; text-transform:uppercase;
}
.auth-avatar img { width:100%; height:100%; object-fit:cover; }
.auth-identity { display:flex; flex-direction:column; gap:.15rem; }
.auth-identity .auth-name { font-family:'DINBlack',sans-serif; font-size:.9rem; color:#1a1a2e; }
.auth-identity .auth-email { font-family:'DINRegular',sans-serif; font-size:.75rem; color:#888; }
.auth-bio-section { display:flex; flex-direction:column; gap:.6rem; }
.auth-bio-row { display:grid; grid-template-columns:1fr 1fr; gap:.5rem .8rem; }
.auth-bio-field { display:flex; flex-direction:column; gap:.2rem; }
.auth-bio-field label {
  font-family:'DINBlack',sans-serif; font-size:.63rem;
  text-transform:uppercase; letter-spacing:.07em; color:#aaa;
}
.auth-bio-field span {
  font-family:'DINRegular',sans-serif; font-size:.82rem; color:#333;
  word-break:break-word;
}
.auth-bio-field span:empty::after { content:'—'; color:#ccc; }
.auth-bio-full { grid-column:1/-1; }
.auth-notice {
  font-family:'DINRegular',sans-serif; font-size:.78rem; color:#888;
  background:#f4f8fb; border-radius:6px; padding:.6rem .75rem; line-height:1.5;
}
.auth-err { font-size:.78rem; color:#c0392b; display:none; }
.auth-remember { display:flex; align-items:center; gap:.45rem; font-family:'DINRegular',sans-serif; font-size:.76rem; color:#888; cursor:pointer; margin-top:.55rem; user-select:none; }
.auth-remember input[type=checkbox] { accent-color:#1a5f7a; width:14px; height:14px; cursor:pointer; flex-shrink:0; }
.auth-signout-btn {
  align-self:flex-start;
  font-family:'DINBlack',sans-serif; font-size:.72rem; text-transform:uppercase; letter-spacing:.06em;
  background:none; border:1.5px solid #ddd; color:#888; border-radius:7px;
  padding:.38rem .85rem; cursor:pointer; transition:border-color .15s, color .15s;
}
.auth-signout-btn:hover { border-color:#c0392b; color:#c0392b; }
.auth-avatar-edit {
  width:64px; height:64px; border-radius:50%; border:2px dashed #c8d6e0; overflow:hidden;
  background:#f0f4f8; display:flex; align-items:center; justify-content:center; flex-shrink:0;
  font-family:'DINBlack',sans-serif; font-size:.6rem; color:#aaa; text-align:center;
  text-transform:uppercase; letter-spacing:.04em; transition:border-color .15s;
}
.auth-avatar-edit:hover { border-color:#1a5f7a; }
.ge-textarea { resize:vertical; min-height:4rem; line-height:1.5; }

@keyframes dialog-shake {
  0%,100% { transform:translateX(0); }
  20%      { transform:translateX(-8px); }
  40%      { transform:translateX(8px); }
  60%      { transform:translateX(-5px); }
  80%      { transform:translateX(5px); }
}
.dialog-shake { animation:dialog-shake .35s ease; }

/* Touch screens: every button big enough to tap (about 40–44 px), small icon buttons with a larger invisible hit area */
@media (pointer:coarse) {
  .top-btn { min-width:2.75rem; min-height:2.75rem; }
  .top-tab { min-height:2.5rem; padding-left:.9rem; padding-right:.9rem; }
  .account-menu-item { min-height:2.75rem; }
  .subtitle-btn, .btn-card-subtitle, .btn-contract-action, .estimate-del-btn, .est-nocancel-btn, .est-confirm-btn, .pf-acct-btn, .plan-btn { min-height:2.5rem; min-width:2.5rem; }
  .btn-cancel, .btn-primary, .btn-submit { min-height:2.75rem; }
  .rounds-btn { width:2.6rem; height:2.6rem; }
  .btn-stopwatch { height:2.6rem; padding:0 .9rem; }
  .obs-todo-btn, .obs-del-btn, .obs-img-btn, .card-todo-btn { width:2.2rem; height:2.2rem; }
  .obs-todo-btn::before, .obs-del-btn::before, .obs-img-btn::before, .card-todo-btn::before, .btodo-ic::before, .obs-drag::before { content:''; position:absolute; inset:-6px; }
  .card-todo-btn, .btodo-ic { position:relative; }
  .btodo-ic { width:2.3rem; height:2.3rem; }
  .obs-drag { position:relative; width:1.7rem; height:2.4rem; }
  .obs-sol-col .field-textarea, .obs-sol-col .obs-editable { padding-right:2.9rem; }
  .obs-pair:not(:last-child) .obs-pair-inputs { min-height:5.4rem; }
  .obs-table .td-todo { width:2.8rem; }
}
</style>
<link rel="stylesheet" href="<?= htmlspecialchars($_base, ENT_QUOTES) ?>css/gameboard-ui.css?v=6" />
</head>
<body class="gb-app gb-dev">

<div class="top-bar">
  <div class="top-bar-inner">
    <div class="top-bar-left">
      <img class="top-bar-icon" src="<?= htmlspecialchars($_base, ENT_QUOTES) ?>images/db_icon_180.png" alt="DevBoard">
      <div class="top-bar-name">
        <h1><span class="db-dev">Dev</span><span class="db-board">Board</span></h1>
        <p class="sub"><?= htmlspecialchars($_gameName, ENT_QUOTES) ?></p>
      </div>
    </div>
    <div class="account-menu-wrap">
      <button class="top-btn top-menu-btn" onclick="toggleAccountMenu()" title="Account" id="accountMenuBtn"><img class="top-pic" id="accountMenuPic" alt="">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
          <circle cx="12" cy="7.5" r="4.5"/>
          <path d="M3.5 21c0-4.14 3.81-7.5 8.5-7.5s8.5 3.36 8.5 7.5"/>
        </svg>
      </button>
      <div class="account-menu" id="accountMenu">
        <div class="account-menu-label" id="collabUserLabel" style="display:none"></div>
        <button class="account-menu-item" onclick="closeAccountMenu();openProfileDialog()">Profile</button>
        <button class="account-menu-item" onclick="closeAccountMenu();openRnDialog()">Releases</button>
        <button class="account-menu-item" onclick="closeAccountMenu();window.open('<?= htmlspecialchars($_base, ENT_QUOTES) ?>devboard/help','_blank')">Help</button>
        <button class="account-menu-item" onclick="closeAccountMenu();GBFeedback.open('DevBoard')">Feedback</button>
        <a class="account-menu-item" href="<?= htmlspecialchars($_base, ENT_QUOTES) ?>gameboard" style="text-decoration:none;display:block">GameBoard</a>
        <hr class="account-menu-divider" />
        <button class="account-menu-item" id="accountMenuAuthBtn" onclick="closeAccountMenu();_menuAuthAction()">Sign In</button>
        <?php require_once __DIR__ . '/../../../push/gbVersion.php'; echo gbVersionHtml('devboard'); ?>
      </div>
    </div>
  </div>
</div>

<div class="page">

  <!-- Your games: heading and filters (the cards themselves go in #gcards, around this link's game) -->
  <div class="my-games" id="myGames" style="display:none"></div>

  <!-- Not-signed-in nudge -->
  <div id="notSignedInBanner" style="display:none">
    <span>Create a profile to add and edit sessions.</span>
    <button onclick="openProfileDialog()">Sign In / Create Profile</button>
  </div>

  <div class="search-bar">
    <div class="search-wrap" id="searchWrap">
      <svg class="search-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      <input type="text" id="searchInput" placeholder="Search sessions, people, notes…"
        oninput="onSearch()" autocomplete="off" spellcheck="false"
        onkeydown="if(event.key==='Escape'){clearSearch();this.blur();event.stopPropagation();}" />
      <button class="search-clear" onclick="clearSearch()">✕</button>
    </div>
  </div>

  <div class="gcards" id="gcards">
  <div class="game-card open cur" id="curCard">
  <div class="game-header" onclick="if(!event.target.closest('a,button'))this.parentNode.classList.toggle('open')" title="Shared with you<?= !empty($_meta['sharer']) ? ' by ' . _ds_e($_meta['sharer']) : '' ?>">
    <span class="game-title"><span><?= _ds_e($_gameName) ?></span><svg class="gc-collab" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-label="Shared with you"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
    <span class="gc-meta"><?= _ds_e($_designers !== '' ? $_designers : (!empty($_meta['sharer']) ? 'Shared by ' . $_meta['sharer'] : '')) ?></span>
    <span class="gc-chev">▼</span>
  </div>
  <div class="cur-body">
  <div class="cur-toolbar">
    <div class="header-btns">
<?php foreach ($_gameLinks as $_lbl => $_u): ?>
      <a class="page-link-btn" href="<?= _ds_e($_u) ?>" target="_blank" rel="noopener"><?= _ds_e($_lbl) ?></a>
<?php endforeach; ?>
<?php if ($_gameUrl): ?>
      <a class="page-link-btn" href="<?= _ds_e($_gameUrl) ?>" target="_blank" rel="noopener">
        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
        Info
      </a>
<?php endif; ?>
      <button type="button" class="add-session-btn" id="addSessionBtn" onclick="guardedOpenSessionDialog()" style="display:none">+ Session</button>
      <button type="button" class="add-session-btn" id="addTMBtn" onclick="guardedOpenTMDialog()" style="display:none">+ T&amp;M</button>
      <button type="button" class="reload-session-btn" id="reloadSessionBtn" onclick="reloadSessions()" title="Reload from sheet">
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
      </button>
    </div>
  </div>

  <div id="tmSummaryRow" style="display:none;padding:.3rem 1rem;background:#fdf8f0;border:1px solid #f0e4c8;border-top:none;font-family:'DINRegular',sans-serif;font-size:.72rem;color:#888;border-radius:0"></div>

  <div class="sessions-wrap" id="sessionsWrap">
    <div class="loading-msg">Loading sessions…</div>
  </div>
  </div>
  </div>
  </div>
</div>

<!-- Time & Materials dialog -->
<div class="overlay" id="tmOverlay" onclick="if(event.target===this){if(_tmIsDirty())shakeDialog(this.querySelector('.session-dialog'));else forceCloseTMDialog();}">
  <div class="session-dialog" style="max-width:500px;position:relative" onclick="event.stopPropagation()" onkeydown="if((event.metaKey||event.ctrlKey)&&event.key==='Enter'){event.preventDefault();submitTM();}">
    <button onclick="closeTMDialog()" style="position:absolute;top:.75rem;right:.75rem;background:none;border:none;cursor:pointer;font-size:1rem;color:#888;line-height:1;padding:.25rem .4rem" title="Close">&#x2715;</button>
    <h2>Time &amp; Materials — <span><?= _ds_e($_gameName) ?></span></h2>

    <div class="field-group" style="margin:0 0 .6rem">
      <label>Contract</label>
      <div class="combo-wrap" id="tmSumCombo">
        <input type="text" id="tmSummary" class="field-input combo-input" placeholder="Pick a contract’s summary, or type one" autocomplete="off" maxlength="120"
          oninput="tmSumRebuild(this.value)" onfocus="tmSumRebuild(this.value)" onkeydown="tmSumKey(event)" />
        <div class="combo-dropdown" id="tmSumDrop"></div>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 110px;gap:.5rem .6rem;margin-bottom:.6rem">
      <div class="field-group" style="margin:0">
        <label>Notes</label>
        <input type="text" class="field-input" id="tmTimeNotes" placeholder="What did you work on?" autocomplete="off" />
      </div>
      <div class="field-group" style="margin:0">
        <label>Time</label>
        <div class="tm-time-wrap">
          <input type="text" class="field-input" id="tmTimeMinutes" placeholder="e.g. 1 hr"
            autocomplete="off" style="height:2.45rem"
            onfocus="_showTMTimeList()" oninput="_showTMTimeList()" onblur="_hideTMTimeList();_fmtTMTimeInput(this)" />
          <div class="tm-time-list" id="tmTimeList"></div>
        </div>
      </div>
    </div>

    <hr class="field-sep" style="margin:.2rem 0 .6rem" />

    <div>
      <div style="display:grid;grid-template-columns:1fr 110px;gap:0 .6rem;margin-bottom:.15rem">
        <div class="tm-section-label" style="margin:0">Material</div>
        <div class="tm-section-label" style="margin:0">Cost ($)</div>
      </div>
      <div id="tmMaterialsContainer"></div>
    </div>

    <div class="dialog-err" id="tmErr"></div>
    <div class="dialog-actions">
      <button class="btn-cancel" onclick="forceCloseTMDialog()">Cancel</button>
      <button class="btn-primary" id="tmBtn" onclick="submitTM()">Save</button>
    </div>
  </div>
</div>

<!-- Release notes dialog -->
<div class="rn-overlay" id="rnOverlay" onclick="if(event.target===this)closeRnDialog()">
  <div class="rn-dialog">
    <h2>Release Notes</h2>
    <div class="rn-body" id="rnBody"></div>
    <div class="rn-dialog-actions">
      <button class="btn-primary" onclick="closeRnDialog()">Close</button>
    </div>
  </div>
</div>

<!-- Profile / auth dialog -->
<div class="overlay" id="profileOverlay" onclick="if(event.target===this)closeProfileDialog()">
  <div class="auth-dialog" id="authDialog">

    <!-- ── Not signed in: sign-in form ── -->
    <div id="authForm">
      <h2>Sign In</h2>
      <p class="auth-notice">Enter your email and password to sign in. If you don't have an account yet, enter a new email and we'll walk you through creating one.</p>

      <!-- Fields (hidden during create-confirm step) -->
      <div id="authFields">
        <div class="field-group">
          <label class="auth-bio-field" style="gap:.3rem;display:flex;flex-direction:column">
            <span style="font-family:'DINBlack',sans-serif;font-size:.68rem;text-transform:uppercase;letter-spacing:.07em;color:#888">Email</span>
            <input type="email" class="field-input" id="authEmail" placeholder="you@example.com" autocomplete="email" autocapitalize="off" />
          </label>
        </div>
        <div class="field-group">
          <label class="auth-bio-field" style="gap:.3rem;display:flex;flex-direction:column">
            <span style="font-family:'DINBlack',sans-serif;font-size:.68rem;text-transform:uppercase;letter-spacing:.07em;color:#888">Password</span>
            <input type="password" class="field-input" id="authPassword" placeholder="At least 4 characters" autocomplete="current-password"
              onkeydown="if(event.key==='Enter')submitAuth()" />
          </label>
        </div>
        <label class="auth-remember">
          <input type="checkbox" id="authRemember" />
          Remember me on this device
        </label>
        <div class="auth-err" id="authErr"></div>
        <div class="dialog-actions" style="margin-top:.5rem">
          <button class="btn-cancel" onclick="forceCloseProfileDialog()">Cancel</button>
          <button class="btn-primary" id="authBtn" onclick="submitAuth()">Sign In</button>
        </div>
      </div>

      <!-- Create-account confirmation (shown when email not found) -->
      <div id="authConfirm" style="display:none">
        <p class="auth-notice" style="background:#fff8e8;border:1px solid #f0d898">
          No account found for <strong id="authConfirmEmail"></strong>. Would you like to create one?
        </p>
        <div class="dialog-actions" style="margin-top:.5rem">
          <button class="btn-cancel" onclick="_authConfirmBack()">Back</button>
          <button class="btn-primary" id="authConfirmBtn" onclick="_authConfirmCreate()">Create Profile</button>
        </div>
      </div>
    </div>

    <!-- ── New user: editable bio form ── -->
    <div id="authEditBio" style="display:none">
      <h2>Your Profile</h2>
      <p class="auth-notice">Welcome! You're signed in. Fill in your details (optional) so the team knows who you are.</p>

      <!-- Photo -->
      <div style="display:flex;align-items:center;gap:.85rem">
        <div class="auth-avatar-edit" id="authEditAvatarWrap" onclick="document.getElementById('authEditPhotoFile').click()" title="Upload photo" style="cursor:pointer">
          <img id="authEditAvatarImg" src="" alt="" style="display:none;width:100%;height:100%;object-fit:cover" />
          <span id="authEditAvatarInitial" style="font-size:.6rem;text-align:center;line-height:1.2">Photo</span>
        </div>
        <input type="file" id="authEditPhotoFile" accept="image/*" style="display:none" onchange="authEditPhotoPreview(this)" />
        <div style="flex:1;display:flex;flex-direction:column;gap:.5rem">
          <div class="field-group" style="margin:0">
            <label>Your Name</label>
            <input type="text" class="field-input" id="authEditName" placeholder="Display name" autocomplete="name" />
          </div>
          <div class="field-group" style="margin:0">
            <label>Email</label>
            <input type="email" class="field-input" id="authEditEmail" placeholder="you@example.com" autocomplete="email" autocapitalize="off" />
          </div>
        </div>
      </div>

      <div class="field-group">
        <label>About</label>
        <textarea class="field-input ge-textarea" id="authEditDesc" placeholder="A short bio…" style="resize:vertical;min-height:4rem;line-height:1.5"></textarea>
      </div>
      <div class="field-group">
        <label>Skills <span style="font-weight:normal;text-transform:none;letter-spacing:0;color:#bbb">(comma separated)</span></label>
        <input type="text" class="field-input" id="authEditSkills" placeholder="e.g. Game design, Illustration" />
      </div>
      <div class="field-group">
        <label>Mailing Address</label>
        <textarea class="field-input" id="authEditLocation" placeholder="Street&#10;City, State, ZIP" rows="3" style="resize:vertical"></textarea>
      </div>
      <div class="field-group">
        <label>Messaging</label>
        <input type="text" class="field-input" id="authEditDiscord" placeholder="@handle or username" />
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem .8rem">
        <div class="field-group">
          <label>Phone</label>
          <input type="text" class="field-input" id="authEditPhone" placeholder="" />
        </div>
        <div class="field-group">
          <label>Preferred Payment Method</label>
          <input type="text" class="field-input" id="authEditPayment" placeholder="e.g. Venmo: @YourName  or  PayPal: you@email.com" />
        </div>
      </div>
      <div class="field-group">
        <label>Notes</label>
        <textarea class="field-input ge-textarea" id="authEditNotes" placeholder="Anything else…" style="resize:vertical;min-height:3rem;line-height:1.5"></textarea>
      </div>
      <div class="auth-err" id="authEditErr"></div>
      <div class="dialog-actions" style="margin-top:.5rem">
        <button class="btn-cancel" id="authEditCancelBtn" onclick="skipBioEdit()">Skip for now</button>
        <button class="btn-primary" id="authEditBtn" onclick="submitBioEdit()">Save Profile</button>
      </div>
    </div>

    <!-- ── Signed in: bio display ── -->
    <div id="authProfile" style="display:none">
      <h2>Your Profile</h2>
      <div class="auth-status-row">
        <div class="auth-avatar" id="authAvatar">
          <img id="authAvatarImg" src="" alt="" style="display:none" />
          <span id="authAvatarInitial"></span>
        </div>
        <div class="auth-identity">
          <span class="auth-name" id="authDisplayName"></span>
          <span class="auth-email" id="authDisplayEmail"></span>
        </div>
      </div>
      <div class="auth-bio-section" id="authBioSection"></div>
      <div class="dialog-actions" style="margin-top:.5rem">
        <button class="btn-cancel" onclick="closeProfileDialog()">Close</button>
      </div>
    </div>

  </div>
</div>

<!-- Session dialog -->
<div class="overlay" id="sessionOverlay" onclick="if(event.target===this){var _d=this.querySelector('.session-dialog');if(_editMode?hasSessionData():hasSessionData())shakeDialog(_d);else closeSessionDialog();}">
  <div class="session-dialog" onclick="event.stopPropagation()" onkeydown="if((event.metaKey||event.ctrlKey)&&event.key==='Enter'){event.preventDefault();submitSession();}"  >
    <h2>
      <span class="session-dialog-title" id="sessionDialogTitle">+ Session — <span><?= _ds_e($_gameName) ?></span></span>
      <div class="session-dialog-controls">
        <div class="rounds-wrap" id="roundsWrap">
          <button type="button" class="rounds-btn" onclick="_roundsChange(-1)" title="Remove a round">−</button>
          <div class="rounds-count" id="roundsCount">0</div>
          <button type="button" class="rounds-btn" onclick="_roundsChange(1)" title="Add a round">+</button>
          <div class="rounds-label">Rounds</div>
        </div>
        <div class="sw-wrap" id="swWrap">
          <button class="btn-stopwatch" id="swBtn" onclick="toggleStopwatch()" onpointerdown="_swStartLongPress()" onpointerup="_swCancelLongPress(event)" onpointerleave="_swCancelLongPress(event)" title="Start / pause · Hold 2s to enter minutes">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0"><circle cx="12" cy="13" r="8"/><path d="M12 5V3"/><path d="M9 3h6"/><path d="M12 13V9"/></svg>
            <span id="swTime">0</span>
          </button>
          <div class="sw-panel" id="swPanel">
            <input type="number" id="swPanelInput" class="sw-panel-input" min="0" max="999" placeholder="0"
              onkeydown="if(event.key==='Enter'){event.preventDefault();_swExpandCommit();}if(event.key==='Escape')_swExpandCancel();"
              onclick="event.stopPropagation()" />
            <span class="sw-panel-unit">min</span>
            <button type="button" class="sw-panel-confirm" onclick="_swExpandCommit()">Set</button>
            <button type="button" class="sw-panel-cancel" onclick="_swExpandCancel()">✕</button>
          </div>
        </div>
      </div>
    </h2>

    <div class="session-meta-wrap">
      <div class="session-meta-left">
        <div class="session-meta-row">
          <div class="field-group">
            <label>Date</label>
            <input type="date" class="field-input" id="sDate" autocomplete="off" />
          </div>
          <div class="field-group">
            <label>Type</label>
            <select class="field-input" id="sType" onchange="onTypeChange()">
              <option value="Playtest">Playtest</option>
              <option value="Meeting">Meeting</option>
              <option value="Idea">Idea</option>
              <option value="Editing">Editing</option>
              <option value="Reporting">Reporting</option>
            </select>
          </div>
        </div>
        <div class="session-meta-row">
          <div class="field-group">
            <label>Location</label>
            <input type="text" class="field-input" id="sLocation" placeholder="" autocomplete="off" />
          </div>
          <div class="field-group">
            <label>Session Number</label>
            <input type="text" class="field-input" id="sTestNum" readonly
              style="background:#f0f4f8;color:#888;cursor:default;" />
          </div>
        </div>
      </div>
      <div class="field-group session-people">
        <label>People</label>
        <div id="testersContainer"></div>
      </div>
    </div>

    <hr class="field-sep" />

    <!-- Observations + Solutions (dynamic pairs) -->
    <div class="obs-section">
      <div class="obs-pair-labels"><label>Observations</label><label>Solutions</label></div>
      <div id="obsContainer"></div>
    </div>

    <div class="dialog-err" id="sessionErr"></div>
    <span class="obs-kbd-hint"><script>document.write(/Mac|iP(hone|ad|od)/.test(navigator.platform || navigator.userAgent || '') ? '⌘ Arrow — move between fields &nbsp;·&nbsp; ⌘ Enter — save' : 'Ctrl Arrow — move between fields &nbsp;·&nbsp; Ctrl Enter — save');</script></span>
    <div class="dialog-actions">
      <button class="btn-delete" id="deleteSessionBtn" style="display:none" onclick="deleteSession()">Delete</button>
      <button class="btn-cancel" onclick="closeSessionDialog()">Cancel</button>
      <button class="btn-primary" id="sessionBtn" onclick="submitSession()">Add Session</button>
    </div>
  </div>
</div>

<!-- Confirm dialog -->
<div class="overlay confirm-overlay" id="confirmOverlay" onclick="if(event.target===this)_closeConfirmDialog()">
  <div class="sync-dialog" style="width:min(360px,92vw)" onclick="event.stopPropagation()">
    <h2 id="confirmTitle" style="margin-bottom:.35rem">Confirm</h2>
    <p id="confirmMessage" style="font-family:'DINRegular',sans-serif;font-size:.88rem;color:#555;margin:.1rem 0 1.1rem;line-height:1.5"></p>
    <div class="sync-dialog-actions">
      <button class="notes-close" onclick="_closeConfirmDialog()">Cancel</button>
      <button class="notes-close" id="confirmOkBtn" onclick="_confirmOk()" style="background:#e53e3e;color:#fff;border-color:#e53e3e">Delete</button>
    </div>
  </div>
</div>

<script>
<?php include __DIR__ . '/../devboard-common.js'; ?>

var APP_BASE     = document.querySelector('base').getAttribute('href');
var SHEET_ID     = <?= json_encode($_sheetId) ?>;
var GAME_NAME    = <?= json_encode($_gameName) ?>;
var TM_CONTRACTS = <?= json_encode(array_values($_tm_contracts), JSON_UNESCAPED_UNICODE) ?>;   // contract summaries for T&M
var PEOPLE_NAMES = <?= json_encode(array_values($_people_names), JSON_UNESCAPED_UNICODE) ?>;

// ── Utilities ────────────────────────────────────────────────────────────────
// esc, fmtDate, obsHtml, buildSessions, _sessionMatchesQuery, _filterObsByQuery
// are defined in devboard-common.js (loaded above).

function todayISO() {
  var d = new Date(); var m = String(d.getMonth()+1).padStart(2,'0'); var day = String(d.getDate()).padStart(2,'0');
  return d.getFullYear() + '-' + m + '-' + day;
}

// ── Render sessions ───────────────────────────────────────────────────────────

var _allRows     = [];
var _allSessions       = [];
var _editMode          = false;
var _editOrigDate      = '';
var _editOrigEvent     = '';
var _editOrigSessionNum = '';

// ── Session draft (localStorage auto-save for new and edit sessions) ──────────
var _draftKeyBase = 'devboard_draft_' + (typeof SHEET_ID !== 'undefined' ? SHEET_ID : '') + '_' + (typeof GAME_NAME !== 'undefined' ? GAME_NAME : '');
var _draftKey     = _draftKeyBase + '_new';
var _draftTimer   = null;

function _currentDraftKey() {
  return _editMode
    ? _draftKeyBase + '_edit_' + _editOrigDate + '_' + _editOrigEvent
    : _draftKey;
}

function _saveDraft() {
  try {
    var testers = [];
    document.querySelectorAll('#testersContainer input').forEach(function(el) {
      var v = el.value.trim(); if (v) testers.push(v);
    });
    var obsPairs = [];
    document.querySelectorAll('#obsContainer .obs-pair').forEach(function(pair) {
      var idx = pair.dataset.idx;
      var obs = (document.getElementById('sObs-' + idx) || {}).value || '';
      var sol = (document.getElementById('sSol-' + idx) || {}).value || '';
      if (obs.trim() || sol.trim()) obsPairs.push({ obs: obs, sol: sol });
    });
    var draft = {
      date:     document.getElementById('sDate').value,
      type:     document.getElementById('sType').value,
      location: document.getElementById('sLocation').value,
      testers:  testers,
      obs:      obsPairs,
    };
    localStorage.setItem(_currentDraftKey(), JSON.stringify(draft));
  } catch(e) {}
}

function _scheduleDraftSave() {
  clearTimeout(_draftTimer);
  _draftTimer = setTimeout(_saveDraft, 600);
}

// Save immediately when switching away (page hidden / app backgrounded)
document.addEventListener('visibilitychange', function() {
  if (document.visibilityState === 'hidden' && document.getElementById('sessionOverlay').classList.contains('open')) {
    clearTimeout(_draftTimer);
    _saveDraft();
  }
});

function _clearDraft() {
  try { localStorage.removeItem(_currentDraftKey()); } catch(e) {}
}

function _hasDraft() {
  try {
    var raw = localStorage.getItem(_currentDraftKey());
    if (!raw) return false;
    var d = JSON.parse(raw);
    return !!(d.location || (d.testers && d.testers.length) || (d.obs && d.obs.length));
  } catch(e) { return false; }
}

function _restoreDraft() {
  try {
    var raw = localStorage.getItem(_currentDraftKey());
    if (!raw) return;
    var d = JSON.parse(raw);
    if (d.date)     document.getElementById('sDate').value     = d.date;
    if (d.type)   { document.getElementById('sType').value     = d.type; onTypeChange(); }
    if (d.location) document.getElementById('sLocation').value = d.location;
    if (d.testers && d.testers.length) {
      _testerCount = 0; _testersHL = {};
      document.getElementById('testersContainer').innerHTML = '';
      d.testers.forEach(function(t) {
        var tidx = addTesterField('Select or type…');
        document.getElementById('sTesters-' + tidx).value = t;
      });
      addTesterField('Add tester…');
    }
    if (d.obs && d.obs.length) {
      _obsCount = 0; _obsImages = {};
      document.getElementById('obsContainer').innerHTML = '';
      d.obs.forEach(function(pair, pi) {
        var oidx = addObsPair(pi === 0);
        document.getElementById('sObs-' + oidx).value = pair.obs || '';
        document.getElementById('sSol-' + oidx).value = pair.sol || '';
      });
      addObsPair(false);
      setTimeout(function() {
        document.querySelectorAll('#obsContainer .field-textarea').forEach(autoResize);
      }, 0);
    }
  } catch(e) {}
}

function _parseTMMinutes(s) {
  if (!s) return 0;
  var m = 0, hr = s.match(/(\d+)\s*hr/), mn = s.match(/(\d+)\s*min/);
  if (hr) m += parseInt(hr[1]) * 60;
  if (mn) m += parseInt(mn[1]);
  return m;
}
function _fmtTMTime(mins) {
  if (!mins) return '';
  var h = Math.floor(mins / 60), m = mins % 60;
  return h && m ? h + 'h ' + m + 'm' : h ? h + 'h' : m + 'm';
}
function _updateTMSummaryRow() {
  var el = document.getElementById('tmSummaryRow');
  if (!el) return;
  if (!_collabUser || !_allRows || !_allRows.length) { el.style.display = 'none'; return; }
  var userName = (_collabUser.bio && _collabUser.bio.name) ? _collabUser.bio.name.toLowerCase() : '';
  var userEmail = (_collabUser.email || '').toLowerCase();
  var totalMins = 0, totalCost = 0;
  _allRows.forEach(function(row) {
    var et = (row['Event'] || '').trim().toLowerCase();
    if (et !== 'time' && et !== 'material') return;
    var person = (row['People'] || '').trim().toLowerCase();
    if (person !== userName && person !== userEmail) return;
    if (et === 'time') {
      totalMins += _parseTMMinutes(row['Observations'] || row['Observation'] || '');
    } else {
      var c = parseFloat((row['Observations'] || row['Observation'] || '').replace(/[^0-9.]/g, ''));
      if (!isNaN(c)) totalCost += c;
    }
  });
  var parts = [];
  if (totalMins) parts.push(_fmtTMTime(totalMins));
  if (totalCost) parts.push('$' + totalCost.toFixed(2));
  if (!parts.length) { el.style.display = 'none'; return; }
  el.style.display = '';
  el.innerHTML = '<span style="font-family:\'DINBlack\',sans-serif;font-size:.68rem;text-transform:uppercase;letter-spacing:.04em;color:#1a5f7a">Your T&amp;M</span> <span style="color:#555">' + parts.join(' · ') + '</span>';
}

function renderSessions() {
  _allSessions = buildSessions(_allRows).reverse();
  var q    = (document.getElementById('searchInput') ? document.getElementById('searchInput').value : '').toLowerCase().trim();
  var sessions = q ? _allSessions.filter(function(s) { return _sessionMatchesQuery(s, q); }) : _allSessions;
  _updateTMSummaryRow();
  var wrap = document.getElementById('sessionsWrap');
  if (!sessions.length) {
    wrap.innerHTML = q
      ? '<div class="dev-empty">No sessions match &ldquo;' + esc(q) + '&rdquo;.</div>'
      : '<div class="dev-empty">No playtest sessions yet. Sign in to log one.</div>';
    return;
  }
  var visibleSessions = sessions.filter(function(s) {
    var evType = (s.eventType || '').toLowerCase();
    return evType !== 'time' && evType !== 'material';
  });
  if (!visibleSessions.length) {
    wrap.innerHTML = q
      ? '<div class="dev-empty">No sessions match &ldquo;' + esc(q) + '&rdquo;.</div>'
      : '<div class="dev-empty">No playtest sessions yet. Sign in to log one.</div>';
    return;
  }
  var html = '';
  sessions.forEach(function(s, i) {
    var allIdx = _allSessions.indexOf(s);  // index into _allSessions for edit dialog
    var evType = (s.eventType || '').toLowerCase();
    var isTM   = evType === 'time' || evType === 'material';
    if (isTM) return;  // T&M rows not shown in session list
    var typeClass = 'type-playtest';
    if      (evType === 'time')                                   typeClass = 'type-time';
    else if (evType === 'material')                               typeClass = 'type-material';
    else if (s.testnum.toLowerCase().indexOf('meeting')   === 0) typeClass = 'type-meeting';
    else if (s.testnum.toLowerCase().indexOf('idea')      === 0) typeClass = 'type-idea';
    else if (s.testnum.toLowerCase().indexOf('editing')   === 0) typeClass = 'type-editing';
    else if (s.testnum.toLowerCase().indexOf('reporting') === 0) typeClass = 'type-reporting';
    // For Material rows, format cost as $X.XX
    var locationDisplay = s.location;
    if (evType === 'material' && s.location) {
      var _cost = parseFloat(s.location.replace(/[^0-9.]/g, ''));
      if (!isNaN(_cost)) locationDisplay = '$' + _cost.toFixed(2);
    }
    html += '<div class="session-block' + (q ? ' open' : '') + (isTM ? ' tm-row' : '') + '" id="sblock-' + i + '">';
    html += '<div class="session-header" onclick="toggleSession(' + i + ')">';
    html += '<div class="session-header-row">';
    if (s.testnum) html += '<span class="session-type ' + typeClass + '">' + esc(s.testnum) + '</span>';
    if (s.date)    html += '<span class="session-sep">·</span><span class="session-date">' + esc(fmtDate(s.date)) + '</span>';
    if (locationDisplay) html += '<span class="session-sep">·</span><span class="session-location">' + esc(locationDisplay) + '</span>';
    if (s.submittedBy) html += '<span class="session-sep">·</span><span class="session-by">' + esc(s.submittedBy) + '</span>';   // a collaborator who submitted it
    html += '<span class="session-count">' + s.obs.length + (s.obs.length === 1 ? ' note' : ' notes') + '</span>';
    html += '<span class="session-chevron">▼</span>';
    html += '</div>';
    if (s.testers.length) html += '<div class="session-testers-line">' + s.testers.map(esc).join(', ') + '</div>';
    if (s.obs.length && !isTM) html += sessCopyBtn('c-' + i, GAME_NAME, s);
    html += '</div>';  // .session-header
    // Body — clickable to open edit dialog when signed in
    var bodyAttrs = _collabUser ? ' onclick="guardedOpenEditDialog(' + allIdx + ')" style="cursor:pointer"' : '';
    html += '<div class="session-body-wrap"><div class="session-body"' + bodyAttrs + '>';
    var visibleObs = _filterObsByQuery(s.obs, q);
    if (visibleObs.length) {
      html += '<table class="obs-table"><tbody>';
      visibleObs.forEach(function(pair) {
        html += '<tr><td class="td-obs">' + obsHtml(pair.obs) + '</td><td class="td-sol">' + bulletsHtml(pair.sol) + '</td></tr>';
      });
      html += '</tbody></table>';
    } else if (!s.obs.length && !isTM) {   // nothing written yet
      html += '<div class="session-empty">' + (_collabUser ? 'No notes yet — click to add some' : 'No notes yet') + '</div>';
    }
    html += '</div></div>';  // .session-body .session-body-wrap
    html += '</div>';  // .session-block
  });
  wrap.innerHTML = html;
}

function toggleSession(idx) {
  var block = document.getElementById('sblock-' + idx);
  if (block) block.classList.toggle('open');
}

// ── Load data from server ─────────────────────────────────────────────────────

function onSearch() {
  var inp  = document.getElementById('searchInput');
  var wrap = document.getElementById('searchWrap');
  wrap.classList.toggle('has-text', inp.value.length > 0);
  renderSessions();
}
function clearSearch() {
  document.getElementById('searchInput').value = '';
  document.getElementById('searchWrap').classList.remove('has-text');
  renderSessions();
}

function _handleSessionsResponse(rows) {
  if (rows && rows.__error) {
    // Server returned a structured error (tab missing, API failure, etc.)
    var msg = rows.message || 'Sessions could not be loaded.';
    document.getElementById('sessionsWrap').innerHTML =
      '<div class="dev-empty" style="color:#c05;"><b>Could not load sessions.</b><br><span style="font-size:.8em;color:#888">' + esc(msg) + '</span><br><br>' +
      '<button onclick="reloadSessions()" style="font-family:DINBlack,sans-serif;font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;background:#1a5f7a;color:#fff;border:none;border-radius:6px;padding:.32rem .8rem;cursor:pointer">Retry</button></div>';
    return;
  }
  _allRows = Array.isArray(rows) ? rows : [];
  renderSessions();
}

function loadSessions(force) {
  var fd = new FormData();
  fd.append('id',   SHEET_ID);
  fd.append('game', GAME_NAME);
  if (force) fd.append('force', '1');
  fetch(APP_BASE + 'push/getDevJson.php', { method:'POST', body:fd })
    .then(function(r) { return r.json(); })
    .then(_handleSessionsResponse)
    .catch(function(err) {
      console.error('[DevBoard] loadSessions failed:', err);
      document.getElementById('sessionsWrap').innerHTML =
        '<div class="dev-empty" style="color:#c05;"><b>Could not load sessions.</b><br><span style="font-size:.8em;color:#888">Network error. Check your connection and try again.</span><br><br>' +
        '<button onclick="reloadSessions()" style="font-family:DINBlack,sans-serif;font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;background:#1a5f7a;color:#fff;border:none;border-radius:6px;padding:.32rem .8rem;cursor:pointer">Retry</button></div>';
    });
}

function reloadSessions() {
  var btn = document.getElementById('reloadSessionBtn');
  if (btn) btn.classList.add('loading');
  var fd = new FormData();
  fd.append('id',    SHEET_ID);
  fd.append('game',  GAME_NAME);
  fd.append('force', '1');
  fetch(APP_BASE + 'push/getDevJson.php', { method:'POST', body:fd })
    .then(function(r) { return r.json(); })
    .then(function(rows) {
      if (btn) btn.classList.remove('loading');
      _handleSessionsResponse(rows);
    })
    .catch(function() {
      if (btn) btn.classList.remove('loading');
      document.getElementById('sessionsWrap').innerHTML =
        '<div class="dev-empty" style="color:#c05;"><b>Could not reload sessions.</b> Check your connection.</div>';
    });
}

// ── Session type → auto-label ─────────────────────────────────────────────────

function nextSessionLabel(type) {
  var sessions = buildSessions(_allRows);
  var prefix   = type.toLowerCase() + ' ';
  var count    = sessions.filter(function(s) {
    return s.testnum.toLowerCase().indexOf(prefix) === 0;
  }).length;
  return type + ' ' + (count + 1);
}
function onTypeChange() {
  document.getElementById('sTestNum').value = nextSessionLabel(document.getElementById('sType').value);
}

// ── Session dialog open/close ─────────────────────────────────────────────────

function openSessionDialog() {
  _editMode = false;
  document.getElementById('sessionDialogTitle').innerHTML = '+ Session — <span>' + esc(GAME_NAME) + '</span>';
  _swReset();
  document.getElementById('sDate').value     = todayISO();
  document.getElementById('sType').value     = 'Playtest';
  document.getElementById('sLocation').value = '';
  document.getElementById('sTestNum').value  = nextSessionLabel('Playtest');
  _testerCount = 0; _testersHL = {};
  document.getElementById('testersContainer').innerHTML = '';
  addTesterField('Select or type…');
  _obsCount = 0; _obsImages = {};
  document.getElementById('obsContainer').innerHTML = '';
  addObsPair(true);
  document.getElementById('sessionErr').style.display       = 'none';
  document.getElementById('sessionBtn').disabled            = false;
  document.getElementById('sessionBtn').textContent         = 'Add Session';
  document.getElementById('deleteSessionBtn').style.display = 'none';
  document.getElementById('sessionOverlay').classList.add('open');
  // Restore any saved draft
  if (_hasDraft()) _restoreDraft();
  // Auto-save on every change (remove first to avoid duplicates)
  document.getElementById('sessionOverlay').removeEventListener('input', _scheduleDraftSave);
  document.getElementById('sessionOverlay').addEventListener('input', _scheduleDraftSave);
  setTimeout(function() {
    var firstObs = document.getElementById('sObs-0');
    if (firstObs && !firstObs.value) firstObs.focus();
  }, 80);
}

function openEditSessionDialog(idx) {
  var session = _allSessions[idx];
  if (!session) return;
  _editMode           = true;
  _editOrigDate       = session.date;
  _editOrigEvent      = session.eventType || session.testnum;
  _editOrigSessionNum = session.sessionNum || '';
  document.getElementById('sessionDialogTitle').innerHTML = 'Edit Session — <span>' + esc(GAME_NAME) + '</span>';
  var tn = (session.testnum || '').toLowerCase();
  var type = tn.indexOf('meeting')   === 0 ? 'Meeting'   :
             tn.indexOf('idea')      === 0 ? 'Idea'      :
             tn.indexOf('editing')   === 0 ? 'Editing'   :
             tn.indexOf('reporting') === 0 ? 'Reporting' : 'Playtest';
  document.getElementById('sDate').value     = session.date     || '';
  document.getElementById('sType').value     = type;
  document.getElementById('sTestNum').value  = session.testnum  || '';
  document.getElementById('sLocation').value = session.location || '';
  _testerCount = 0; _testersHL = {};
  document.getElementById('testersContainer').innerHTML = '';
  session.testers.forEach(function(t) {
    var tidx = addTesterField('Select or type…');
    document.getElementById('sTesters-' + tidx).value = t;
  });
  addTesterField('Add tester…');
  _obsCount = 0; _obsImages = {};
  document.getElementById('obsContainer').innerHTML = '';
  session.obs.forEach(function(pair, pi) {
    var oidx = addObsPair(pi === 0);
    var obsVal = pair.obs || '';
    var imgMatch = obsVal.match(/=IMAGE\("([^"]*)"\)/i);
    if (imgMatch) {
      var imgUrl = imgMatch[1];
      setTimeout(function(i, u) { return function() { _showObsImage(i, u); }; }(oidx, imgUrl), 0);
      obsVal = obsVal.replace(/=IMAGE\("[^"]*"\)/gi, '').trim();
    }
    document.getElementById('sObs-' + oidx).value = obsVal;
    toggleObsImgBtn(oidx);
    document.getElementById('sSol-' + oidx).value = pair.sol || '';
  });
  addObsPair(session.obs.length === 0);
  document.getElementById('sessionErr').style.display       = 'none';
  document.getElementById('sessionBtn').disabled            = false;
  document.getElementById('sessionBtn').textContent         = 'Save Changes';
  document.getElementById('deleteSessionBtn').style.display = '';
  document.getElementById('deleteSessionBtn').disabled      = false;
  document.getElementById('deleteSessionBtn').textContent   = 'Delete';
  document.getElementById('sessionOverlay').classList.add('open');
  // Restore any saved draft over the pre-populated fields
  if (_hasDraft()) _restoreDraft();
  // Auto-save on every change (remove first to avoid duplicates)
  document.getElementById('sessionOverlay').removeEventListener('input', _scheduleDraftSave);
  document.getElementById('sessionOverlay').addEventListener('input', _scheduleDraftSave);
  setTimeout(function() {
    document.querySelectorAll('#obsContainer .field-textarea').forEach(autoResize);
  }, 0);
}

function closeSessionDialog() {
  _clearDraft();
  document.getElementById('sessionOverlay').removeEventListener('input', _scheduleDraftSave);
  document.getElementById('sessionOverlay').classList.remove('open');
  _editMode = false;
  _swReset();
}

// ── Time & Materials dialog ───────────────────────────────────────────────────

function _fmtTMTimeInput(inp) {
  var raw = (inp.value || '').trim();
  if (!raw || /[a-zA-Z]/.test(raw)) return;
  var num = parseFloat(raw);
  if (isNaN(num) || num <= 0) return;
  // Numbers < 9 treated as hours, >= 9 as minutes
  var totalMins = num < 9 ? num * 60 : num;
  // Round to nearest 15 minutes
  totalMins = Math.round(totalMins / 15) * 15;
  if (totalMins <= 0) totalMins = 15;
  var h = Math.floor(totalMins / 60), m = totalMins % 60;
  inp.value = h && m ? h + ' hr ' + m + ' min' : h ? h + ' hr' : m + ' min';
}

var _tmTimeOptions = ['15 min','30 min','45 min','1 hr','1 hr 15 min','1 hr 30 min','1 hr 45 min','2 hr','2 hr 30 min','3 hr','3 hr 30 min','4 hr','5 hr','6 hr','7 hr','8 hr'];

function _showTMTimeList() {
  var inp  = document.getElementById('tmTimeMinutes');
  var list = document.getElementById('tmTimeList');
  if (!inp || !list) return;
  var q    = inp.value.trim().toLowerCase();
  var opts = q ? _tmTimeOptions.filter(function(o) { return o.toLowerCase().indexOf(q) !== -1; }) : _tmTimeOptions;
  if (!opts.length) { list.classList.remove('open'); return; }
  list.innerHTML = opts.map(function(o) {
    return '<div class="tm-time-opt" onmousedown="_pickTMTime(\'' + o + '\')">' + o + '</div>';
  }).join('');
  list.classList.add('open');
}

function _hideTMTimeList() {
  setTimeout(function() {
    var list = document.getElementById('tmTimeList');
    if (list) list.classList.remove('open');
  }, 150);
}

function _pickTMTime(val) {
  var inp = document.getElementById('tmTimeMinutes');
  if (inp) inp.value = val;
  var list = document.getElementById('tmTimeList');
  if (list) list.classList.remove('open');
}

var _tmMaterialCount = 0, _tmInitialSum = '';

// The contract combo (combo box pattern)
function tmSumRebuild(filter) {
  var drop = document.getElementById('tmSumDrop'), lower = (filter || '').toLowerCase();
  var items = TM_CONTRACTS.filter(function(n) { return !lower || (n.s + ' ' + n.ref).toLowerCase().indexOf(lower) !== -1; });
  if (!items.length) { drop.innerHTML = ''; document.getElementById('tmSumCombo').classList.remove('open'); return; }
  var q = function(v) { return String(v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;'); };
  drop.innerHTML = items.map(function(n) {   // the summary, with its Ref # in brackets
    return '<div class="combo-option" data-name="' + q(n.s) + '" data-ref="' + q(n.ref) + '" onmousedown="tmSumPick(this.dataset.name,this.dataset.ref)">' + q(n.s) + (n.ref ? ' <span style="opacity:.55">(' + q(n.ref) + ')</span>' : '') + '</div>';
  }).join('');
  document.getElementById('tmSumCombo').classList.add('open');
}
function tmSumPick(n, ref) {
  document.getElementById('tmSummary').value = n;
  document.getElementById('tmSummary').dataset.ref = ref || '';
  document.getElementById('tmSumDrop').innerHTML = '';
  document.getElementById('tmSumCombo').classList.remove('open');
}
function tmSumKey(e) {
  if (e.key === 'Escape') { document.getElementById('tmSumCombo').classList.remove('open'); }
  if (e.key === 'Enter' && !(e.metaKey || e.ctrlKey)) { var first = document.querySelector('#tmSumDrop .combo-option'); if (first) { e.preventDefault(); tmSumPick(first.dataset.name, first.dataset.ref); } }
}
function tmSumRef() {   // the chosen contract's Ref Number (the one picked, else the first with that summary)
  var inp = document.getElementById('tmSummary'), v = inp.value.replace(/\s+/g, ' ').trim(), picked = inp.dataset.ref || '';
  if (picked && TM_CONTRACTS.some(function(n) { return n.s === v && n.ref === picked; })) return picked;
  var m = TM_CONTRACTS.filter(function(n) { return n.s.toLowerCase() === v.toLowerCase(); })[0];
  return m ? m.ref : '';
}

function openTMDialog() {
  _tmInitialSum = TM_CONTRACTS.length === 1 ? TM_CONTRACTS[0].s : '';
  document.getElementById('tmSummary').value = _tmInitialSum;
  document.getElementById('tmSummary').dataset.ref = TM_CONTRACTS.length === 1 ? TM_CONTRACTS[0].ref : '';
  document.getElementById('tmSummary').placeholder = TM_CONTRACTS.length ? 'Pick a contract’s summary, or type one' : 'No invoices for this game yet — type a summary';
  document.getElementById('tmSumCombo').classList.remove('open');
  document.getElementById('tmTimeMinutes').value  = '';
  document.getElementById('tmTimeNotes').value    = '';
  document.getElementById('tmErr').textContent    = '';
  _tmMaterialCount = 0;
  document.getElementById('tmMaterialsContainer').innerHTML = '';
  addTMMaterialRow();
  document.getElementById('tmBtn').disabled    = false;
  document.getElementById('tmBtn').textContent = 'Save';
  document.getElementById('tmOverlay').classList.add('open');
  setTimeout(function() { document.getElementById(_tmInitialSum ? 'tmTimeNotes' : 'tmSummary').focus(); }, 80);
}

function _tmIsDirty() {
  if ((document.getElementById('tmSummary').value || '').trim() !== _tmInitialSum) return true;
  if ((document.getElementById('tmTimeMinutes').value || '').trim()) return true;
  if ((document.getElementById('tmTimeNotes').value   || '').trim()) return true;
  for (var i = 1; i <= _tmMaterialCount; i++) {
    var ce = document.getElementById('tmMatCost-' + i);
    var de = document.getElementById('tmMatDesc-' + i);
    if (ce && ce.value.trim()) return true;
    if (de && de.value.trim()) return true;
  }
  return false;
}

function shakeDialog(dialogEl) {
  if (!dialogEl) return;
  dialogEl.classList.remove('dialog-shake');
  void dialogEl.offsetWidth;
  dialogEl.classList.add('dialog-shake');
  dialogEl.addEventListener('animationend', function() {
    dialogEl.classList.remove('dialog-shake');
  }, { once: true });
}

function closeTMDialog() {
  if (_tmIsDirty()) { shakeDialog(document.querySelector('#tmOverlay .session-dialog')); return; }
  forceCloseTMDialog();
}

function forceCloseTMDialog() {
  document.getElementById('tmOverlay').classList.remove('open');
  _hideTMTimeList();
}

function guardedOpenTMDialog() {
  if (!_collabUser) { openProfileDialog(); return; }
  openTMDialog();
}

function _tmCheckAutoAdd(i) {
  if (i < _tmMaterialCount) return;  // not the last row
  var cost = (document.getElementById('tmMatCost-' + i) || {}).value || '';
  var desc = (document.getElementById('tmMatDesc-' + i) || {}).value || '';
  if (cost.trim() || desc.trim()) addTMMaterialRow();
}

function addTMMaterialRow() {
  _tmMaterialCount++;
  var i = _tmMaterialCount;
  var div = document.createElement('div');
  div.className = 'tm-material-row';
  div.id = 'tmMat-' + i;
  div.innerHTML =
    '<div style="display:grid;grid-template-columns:1fr 110px;gap:.3rem .6rem;align-items:center">'
    + '<input type="text" class="field-input" id="tmMatDesc-' + i + '" placeholder="" autocomplete="off" oninput="_tmCheckAutoAdd(' + i + ')" style="margin:0" />'
    + '<input type="text" class="field-input" id="tmMatCost-' + i + '" placeholder="0.00" autocomplete="off" oninput="_tmCheckAutoAdd(' + i + ')" style="margin:0" />'
    + '</div>';
  document.getElementById('tmMaterialsContainer').appendChild(div);
}

async function submitTM() {
  _fmtTMTimeInput(document.getElementById('tmTimeMinutes'));
  var date    = todayISO();
  var timeMins  = document.getElementById('tmTimeMinutes').value.trim();
  var timeNotes = document.getElementById('tmTimeNotes').value.trim();
  var person    = (_collabUser && _collabUser.bio && _collabUser.bio.name)
    ? _collabUser.bio.name : (_collabUser ? _collabUser.email : '');

  var rows = [];

  if (timeMins) {
    rows.push({ event: 'Time', person: person, observation: timeMins, solution: timeNotes });
  }

  for (var i = 1; i <= _tmMaterialCount; i++) {
    var matEl = document.getElementById('tmMat-' + i);
    if (!matEl) continue;
    var matCost = document.getElementById('tmMatCost-' + i).value.trim();
    var matDesc = document.getElementById('tmMatDesc-' + i).value.trim();
    if (matCost || matDesc) {
      var costNum = parseFloat(matCost.replace(/[^0-9.]/g, ''));
      var costFmt = (!isNaN(costNum) && matCost !== '') ? '$' + costNum.toFixed(2) : matCost;
      rows.push({ event: 'Material', person: person, observation: costFmt, solution: matDesc });
    }
  }

  var tmContract = document.getElementById('tmSummary').value.replace(/\s+/g, ' ').trim();
  if (!tmContract || !tmSumRef()) { document.getElementById('tmErr').textContent = 'Pick the invoice this is for from the list.'; document.getElementById('tmSummary').focus(); return; }
  if (!rows.length) {
    document.getElementById('tmErr').textContent = 'Enter at least one time or material entry.';
    return;
  }

  var btn = document.getElementById('tmBtn');
  btn.disabled = true; btn.textContent = 'Saving…';
  document.getElementById('tmErr').textContent = '';

  var errors = [];
  for (var r = 0; r < rows.length; r++) {
    var row = rows[r];
    var fd = new FormData();
    fd.append('id',          SHEET_ID);
    fd.append('game',        GAME_NAME);
    fd.append('date',        date);
    fd.append('event',       row.event);
    fd.append('session_num', row.person);
    fd.append('observation', row.observation);
    fd.append('solution',    row.solution);
    fd.append('row_type',    'header');
    fd.append('contract',    tmContract);
    fd.append('contract_ref', tmSumRef());
    try {
      var resp = await fetch(APP_BASE + 'push/addDevRow.php', { method:'POST', body: fd });
      var data = await resp.json();
      if (!data.ok) errors.push(data.error || 'Unknown error');
    } catch(e) { errors.push(String(e)); }
  }

  btn.disabled = false; btn.textContent = 'Save';
  if (errors.length) {
    document.getElementById('tmErr').textContent = errors.join('; ');
  } else {
    // Append the new rows to _allRows so the T&M summary updates without a reload
    rows.forEach(function(row) {
      _allRows.push({
        'Date':         date,
        'Event':        row.event,
        'People':       row.person,
        'Observations': row.observation,
        'Observation':  row.observation,
        'Solutions':    row.solution,
        'Solution':     row.solution,
        'Thoughts':     row.solution,
      });
    });
    _updateTMSummaryRow();
    forceCloseTMDialog();
  }
}

function deleteSession() {
  _showConfirmDialog('Delete Session', 'This cannot be undone.', 'Delete', function() {
    var delBtn = document.getElementById('deleteSessionBtn');
    delBtn.disabled    = true;
    delBtn.textContent = 'Deleting…';
    document.getElementById('sessionBtn').disabled = true;

    var fd = new FormData();
    fd.append('id',         SHEET_ID);
    fd.append('game',       GAME_NAME);
    fd.append('orig_date',  _editOrigDate);
    fd.append('orig_event', _editOrigEvent);

    fetch(APP_BASE + 'push/deleteDevSession.php', { method:'POST', body:fd })
      .then(function(r){ return r.json(); })
      .then(function(j) {
        if (!j.ok) {
          delBtn.disabled    = false;
          delBtn.textContent = 'Delete';
          document.getElementById('sessionBtn').disabled = false;
          var err = document.getElementById('sessionErr');
          err.textContent   = j.error || 'Delete failed';
          err.style.display = '';
          return;
        }
        // Remove this session's rows from the local flat rows cache
        var newRows  = [];
        var skipping = false;
        for (var ci = 0; ci < _allRows.length; ci++) {
          var cr = _allRows[ci];
          var rd = (cr['Date']  || '').trim();
          var re = (cr['Event'] || '').trim();
          if (skipping) {
            if (rd || re) skipping = false;
            else continue;
          }
          if (!skipping && rd === _editOrigDate && re === _editOrigEvent) {
            skipping = true;
            continue;
          }
          newRows.push(cr);
        }
        _allRows = newRows;
        closeSessionDialog();
        renderSessions();
      })
      .catch(function() {
        delBtn.disabled    = false;
        delBtn.textContent = 'Delete';
        document.getElementById('sessionBtn').disabled = false;
      });
  });
}

// ── Submit session ────────────────────────────────────────────────────────────

function _parsePerson(raw) {
  var m = raw.match(/(\S+@\S+\.\S+)/);
  if (!m) return { name:raw.trim(), email:'' };
  var email = m[1];
  return { name:raw.replace(email,'').trim() || raw.trim(), email:email };
}

function addNewPeople(raws) {
  var known = {};
  PEOPLE_NAMES.forEach(function(n) { known[n.toLowerCase()] = true; });
  raws.forEach(function(raw) {
    var p = _parsePerson(raw);
    if (!p.name || known[p.name.toLowerCase()]) return;
    known[p.name.toLowerCase()] = true;
    PEOPLE_NAMES.push(p.name);
    var fd = new FormData();
    fd.append('id',    SHEET_ID);
    fd.append('name',  p.name);
    fd.append('email', p.email);
    fetch(APP_BASE + 'push/addPerson.php', { method:'POST', body:fd }).catch(function(){});
  });
}

function submitSession() {
  var err = document.getElementById('sessionErr');
  var btn = document.getElementById('sessionBtn');

  var testerVals = [], testerRaws = [];
  document.querySelectorAll('#testersContainer input').forEach(function(el) {
    var raw = el.value.trim();
    if (!raw) return;
    var p = _parsePerson(raw);
    el.value = p.name;
    testerVals.push(p.name);
    testerRaws.push(raw);
  });

  var obsPairs = [];
  document.querySelectorAll('#obsContainer .obs-pair').forEach(function(pair) {
    var idx = pair.dataset.idx;
    var obs = (document.getElementById('sObs-' + idx) || {}).value || '';
    var sol = (document.getElementById('sSol-' + idx) || {}).value || '';
    obs = obs.trim(); sol = sol.trim();
    if (_obsImages[idx]) obs = '=IMAGE("' + _obsImages[idx] + '")';
    if (obs || sol) obsPairs.push({ obs:obs, sol:sol });
  });

  // (A session can be saved without notes or testers — just its date, type, place and length.)

  btn.disabled = true; btn.textContent = 'Saving…'; err.style.display = 'none';

  var date     = document.getElementById('sDate').value || todayISO();
  var testnum  = document.getElementById('sTestNum').value.trim();
  var location = document.getElementById('sLocation').value.trim();
  var _timeMins = Math.floor(_swSeconds / 60);
  var _lenPart  = _swSeconds > 0     ? 'Length: ' + _timeMins + ' mins' : '';
  var _rndPart  = _sessionRounds > 0 ? 'Rounds: ' + _sessionRounds      : '';
  var swLength  = [_lenPart, _rndPart].filter(Boolean).join(', ');

  // ── Edit mode: replace existing session ───────────────────────────────────────
  if (_editMode) {
    var fd = new FormData();
    // Split "Playtest 2" → event="Playtest", session_num="2"
    var _evMatch   = testnum.match(/^(.*?)\s+(\d+)\s*$/);
    var _newEvent  = _evMatch ? _evMatch[1].trim() : testnum;
    var _newSesNum = _evMatch ? _evMatch[2] : '';
    fd.append('id',               SHEET_ID);
    fd.append('game',             GAME_NAME);
    fd.append('orig_date',        _editOrigDate);
    fd.append('orig_event',       _editOrigEvent);
    fd.append('orig_session_num', _editOrigSessionNum);
    fd.append('date',             date);
    fd.append('event',            _newEvent);
    fd.append('session_num',      _newSesNum);
    fd.append('location',         location);
    fd.append('sw_length',        swLength);
    fd.append('testers',    JSON.stringify(testerVals));
    fd.append('obs_pairs',  JSON.stringify(obsPairs));
    if (_collabUser) {
      var _subNameEdit = (_collabUser.bio && _collabUser.bio.name) || _collabUser.email;
      fd.append('submitter', _subNameEdit);
    }
    fetch(APP_BASE + 'push/updateDevSession.php', { method:'POST', body:fd })
      .then(function(r) { return r.json(); })
      .then(function(res) {
        if (res.error) throw new Error(res.error);
        addNewPeople(testerRaws);
        closeSessionDialog();
        loadSessions();
      })
      .catch(function(e) {
        err.textContent = e.message || 'Could not save. Try again.';
        err.style.display = 'block';
        btn.disabled = false; btn.textContent = 'Save Changes';
      });
    return;
  }

  var allRows = [];
  allRows.push({ date:date, event:testnum, observation:location, solution:swLength, type:'header' });
  testerVals.forEach(function(t) { allRows.push({ date:'', event:'', observation:t, solution:'', type:'tester' }); });
  // Attribution row: who submitted this session
  if (_collabUser) {
    var _subName = (_collabUser.bio && _collabUser.bio.name) || _collabUser.email;
    allRows.push({ date:'', event:'', observation:'[sub:' + _subName + ']', solution:'', type:'tester' });
  }
  obsPairs.forEach(function(pair) { allRows.push({ date:'', event:'', observation:pair.obs, solution:pair.sol, type:'obs' }); });

  function postRow(row) {
    var fd = new FormData();
    fd.append('id',          SHEET_ID);
    fd.append('game',        GAME_NAME);
    fd.append('date',        row.date);
    fd.append('event',       row.event);
    fd.append('observation', row.observation);
    fd.append('solution',    row.solution);
    fd.append('row_type',    row.type || '');
    return fetch(APP_BASE + 'push/addDevRow.php', { method:'POST', body:fd })
      .then(function(r) { return r.json(); });
  }

  allRows.reduce(function(chain, row) {
    return chain.then(function(acc) {
      return postRow(row).then(function(res) { return acc.concat([res]); });
    });
  }, Promise.resolve([]))
    .then(function(results) {
      var failed = results.find(function(r) { return r.error; });
      if (failed) throw new Error(failed.error);
      addNewPeople(testerRaws);
      closeSessionDialog();
      loadSessions();  // refresh from server
    })
    .catch(function(e) {
      err.textContent = e.message || 'Could not save. Try again.';
      err.style.display = 'block';
      btn.disabled = false; btn.textContent = 'Add Session';
    });
}

// ── Tester combo ──────────────────────────────────────────────────────────────

var _testerCount = 0;
var _testersHL   = {};

function addTesterField(placeholder) {
  var idx = _testerCount++;
  var container = document.getElementById('testersContainer');
  var div = document.createElement('div');
  div.className = 'tester-row';
  div.dataset.idx = idx;
  _testersHL[idx] = -1;
  div.innerHTML =
    '<div class="combo-wrap" id="testersCombo-' + idx + '">' +
      '<input type="text" class="field-input combo-input" id="sTesters-' + idx + '"' +
        ' placeholder="' + esc(placeholder || 'Add tester…') + '" autocomplete="off"' +
        ' oninput="onTesterInput(' + idx + ')"' +
        ' onfocus="testersOpen(' + idx + ')"' +
        ' onkeydown="testersKey(event,' + idx + ')" />' +
      '<div class="combo-dropdown" id="testersDrop-' + idx + '"></div>' +
    '</div>';
  container.appendChild(div);
  return idx;
}
function onTesterInput(idx) {
  testersFilter(idx);
  var rows = document.querySelectorAll('#testersContainer .tester-row');
  var last = rows[rows.length - 1];
  if (last && parseInt(last.dataset.idx) === idx) {
    if (document.getElementById('sTesters-' + idx).value.trim()) addTesterField();
  }
}
function testersOpen(idx) {
  if (renderTestersOptions(idx, document.getElementById('sTesters-' + idx).value) !== false) document.getElementById('testersCombo-' + idx).classList.add('open');
}
function testersFilter(idx) {
  if (renderTestersOptions(idx, document.getElementById('sTesters-' + idx).value) !== false) document.getElementById('testersCombo-' + idx).classList.add('open');
}
function renderTestersOptions(idx, q) {
  var drop = document.getElementById('testersDrop-' + idx);
  if (!drop) return;
  var filtered = q.trim()
    ? PEOPLE_NAMES.filter(function(n) { return n.toLowerCase().indexOf(q.trim().toLowerCase()) !== -1; })
    : PEOPLE_NAMES.slice();
  _testersHL[idx] = -1;
  var wrap = document.getElementById('testersCombo-' + idx);
  if (!filtered.length) { drop.innerHTML = ''; if (wrap) wrap.classList.remove('open'); return false; }   // no one matches: no dropdown
  drop.innerHTML = filtered.map(function(n) {
    return '<div class="combo-option" data-name="' + esc(n) + '" onmousedown="testersSelect(' + idx + ',this.dataset.name)">' + esc(n) + '</div>';
  }).join('');
}
function testersSelect(idx, name) {
  document.getElementById('sTesters-' + idx).value = name;
  document.getElementById('testersCombo-' + idx).classList.remove('open');
  var rows = document.querySelectorAll('#testersContainer .tester-row');
  var last = rows[rows.length - 1];
  if (last && parseInt(last.dataset.idx) === idx) addTesterField();
}
function testersKey(e, idx) {
  var drop  = document.getElementById('testersDrop-' + idx);
  var items = drop ? drop.querySelectorAll('.combo-option') : [];
  if (e.key === 'Escape') { document.getElementById('testersCombo-' + idx).classList.remove('open'); return; }
  if (!items.length) return;
  if (e.key === 'ArrowDown') _testersHL[idx] = Math.min((_testersHL[idx]||0) + 1, items.length - 1);
  else if (e.key === 'ArrowUp') _testersHL[idx] = Math.max((_testersHL[idx]||0) - 1, 0);
  else return;
  e.preventDefault();
  items.forEach(function(el, i) { el.classList.toggle('highlighted', i === _testersHL[idx]); });
  if (items[_testersHL[idx]]) items[_testersHL[idx]].scrollIntoView({ block:'nearest' });
}
document.addEventListener('click', function(e) {
  document.querySelectorAll('.combo-wrap').forEach(function(wrap) {
    if (!wrap.contains(e.target)) wrap.classList.remove('open');
  });
});

// ── Dynamic obs/sol pairs ─────────────────────────────────────────────────────

var _obsCount  = 0;
var _obsImages = {};

function addObsPair(showLabels) {
  var idx = _obsCount++;
  var container = document.getElementById('obsContainer');
  var div = document.createElement('div');
  div.className = 'obs-pair obs-pair-empty';
  div.dataset.idx = idx;
  var labelsHtml = showLabels
    ? '<div class="obs-pair-labels"><label>Observations</label><label>Solutions</label></div>'
    : '';
  div.innerHTML = labelsHtml +
    '<div class="obs-pair-inputs">' +
      '<div class="obs-obs-col">' +
        '<div class="obs-ta-wrap">' +
          '<textarea class="field-textarea" id="sObs-' + idx + '" rows="1"' +
            ' placeholder="What happened…"' +
            ' oninput="autoResize(this);onObsInput(' + idx + ');toggleObsImgBtn(' + idx + ')"' +
            ' onkeydown="onObsKeydown(event,' + idx + ',0)"></textarea>' +
          '<div class="obs-img-preview" id="sImgPreview-' + idx + '" style="display:none"></div>' +
          '<button type="button" class="obs-img-btn" onclick="triggerObsImageUpload(' + idx + ')" title="Attach image">' +
            '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
              '<rect x="3" y="3" width="18" height="18" rx="2"/>' +
              '<circle cx="8.5" cy="8.5" r="1.5"/>' +
              '<polyline points="21 15 16 10 5 21"/>' +
            '</svg>' +
          '</button>' +
          '<input type="file" accept="image/*" id="sImgFile-' + idx + '" style="display:none" onchange="handleObsImageFile(' + idx + ', this.files[0])">' +
        '</div>' +
      '</div>' +
      '<textarea class="field-textarea" id="sSol-' + idx + '" rows="1"' +
        ' placeholder="Thoughts or solutions…"' +
        ' oninput="autoResize(this);onObsInput(' + idx + ')"' +
        ' onkeydown="onObsKeydown(event,' + idx + ',1)"></textarea>' +
    '</div>';
  container.appendChild(div);
  return idx;
}

function autoResize(el) {
  el.style.height = 'auto';
  el.style.height = el.scrollHeight + 'px';
}

function onObsInput(idx) {
  var pairs = document.querySelectorAll('#obsContainer .obs-pair');
  var last  = pairs[pairs.length - 1];
  if (!last || parseInt(last.dataset.idx) !== idx) return;
  var obs = (document.getElementById('sObs-' + idx) || {}).value || '';
  var sol = (document.getElementById('sSol-' + idx) || {}).value || '';
  if (obs.trim() || sol.trim()) {
    last.classList.remove('obs-pair-empty');
    addObsPair(false);
  }
}

function onObsKeydown(e, idx, col) {
  if (!e.metaKey && !e.ctrlKey) return;
  var dir = e.key;
  if (dir !== 'ArrowLeft' && dir !== 'ArrowRight' && dir !== 'ArrowUp' && dir !== 'ArrowDown') return;
  e.preventDefault();
  var pairs   = Array.from(document.querySelectorAll('#obsContainer .obs-pair'));
  var pairIdx = pairs.findIndex(function(p) { return parseInt(p.dataset.idx, 10) === idx; });
  var tgtCol  = col, tgtPairI = pairIdx;
  if (dir === 'ArrowLeft'  || dir === 'ArrowRight') tgtCol   = 1 - col;
  if (dir === 'ArrowUp'   && pairIdx > 0)             tgtPairI = pairIdx - 1;
  if (dir === 'ArrowDown' && pairIdx < pairs.length - 1) tgtPairI = pairIdx + 1;
  var tgtPair = pairs[tgtPairI];
  if (!tgtPair) return;
  var tgtIdx  = parseInt(tgtPair.dataset.idx, 10);
  var tgtId   = tgtCol === 0 ? 'sObs-' + tgtIdx : 'sSol-' + tgtIdx;
  var tgtEl   = document.getElementById(tgtId);
  if (tgtEl) tgtEl.focus();
}

function toggleObsImgBtn(idx) {
  var ta   = document.getElementById('sObs-' + idx);
  var wrap = ta ? ta.closest('.obs-ta-wrap') : null;
  if (!wrap) return;
  wrap.classList.toggle('has-obs-text', ta.value.trim().length > 0);
}

function _showObsImage(idx, url) {
  _obsImages[idx] = url;
  var ta   = document.getElementById('sObs-' + idx);
  var wrap = ta ? ta.closest('.obs-ta-wrap') : null;
  var pv   = document.getElementById('sImgPreview-' + idx);
  if (ta)   ta.style.display = 'none';
  if (wrap) wrap.classList.remove('has-obs-text');
  if (pv) { pv.style.display = 'block'; pv.innerHTML = '<img src="' + esc(url) + '" alt="observation image">'; }
}

function triggerObsImageUpload(idx) {
  var inp = document.getElementById('sImgFile-' + idx);
  if (inp) inp.click();
}
function handleObsImageFile(idx, file) {
  if (!file) return;
  var fd = new FormData();
  fd.append('id',   SHEET_ID);
  fd.append('file', file);
  fetch(APP_BASE + 'push/uploadMedia.php', { method:'POST', body:fd })
    .then(function(r) { return r.json(); })
    .then(function(res) {
      if (!res.ok || !res.url) { alert('Upload failed: ' + (res.error || 'Unknown error')); return; }
      _showObsImage(idx, res.url);
    })
    .catch(function() { alert('Upload failed.'); });
}

// ── Auth state ───────────────────────────────────────────────────────────────
var _collabUser = null;  // null = not signed in; { email, bio } = signed in
var _profileBioInitial = {};

var _collabRemember = false;

// "Remember me" keeps the sign-in in localStorage and, as a backup, in a year-long cookie shared by
// www. and the bare domain (phones sometimes open the link on the other one, or drop localStorage).
// Without it, it lasts as long as the tab (sessionStorage).
var _COLLAB_CK = 'db_collab_user';
function _ckDomain() { var h = location.hostname; return /^[\d.]+$|^localhost$|^\[/.test(h) || h.split('.').length < 2 ? '' : ';domain=.' + h.split('.').slice(-2).join('.'); }
function _ckGet() { var m = document.cookie.match(new RegExp('(?:^|; )' + _COLLAB_CK + '=([^;]*)')); try { return m ? JSON.parse(decodeURIComponent(m[1])) : null; } catch(e) { return null; } }
function _ckSet(val) { try { document.cookie = _COLLAB_CK + '=' + encodeURIComponent(val) + ';path=/;max-age=' + (val ? 31536000 : 0) + ';SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : '') + _ckDomain(); } catch(e) {} }
function _loadStoredUser() {
  // Split try-catches so a blocked localStorage doesn't skip the others
  try {
    var ls = localStorage.getItem('devboard_collab_user');
    if (ls) { _collabUser = JSON.parse(ls); _collabRemember = true; return; }
  } catch(e) {}
  var ck = _ckGet();
  if (ck && ck.email) { _collabUser = { email: ck.email, bio: ck.bio || {} }; _collabRemember = true; try { localStorage.setItem('devboard_collab_user', JSON.stringify(_collabUser)); } catch(e) {} return; }
  try {
    var ss = sessionStorage.getItem('devboard_collab_user');
    if (ss) _collabUser = JSON.parse(ss);
  } catch(e) {}
}
function _saveStoredUser(u) {
  var val = JSON.stringify(u);
  if (_collabRemember) {
    try { localStorage.setItem('devboard_collab_user', val); } catch(e) {}
    _ckSet(JSON.stringify({ email: u.email, bio: { name: (u.bio && u.bio.name) || '' } }));   // small: the full profile comes from the server
    try { sessionStorage.setItem('devboard_collab_user', val); } catch(e) {}
    return;
  }
  // Clear any stale long-lived entry so it doesn't surface on next browser restart
  try { localStorage.removeItem('devboard_collab_user'); } catch(e) {}
  _ckSet('');
  try { sessionStorage.setItem('devboard_collab_user', val); } catch(e) {}
}
function _clearStoredUser() {
  try { localStorage.removeItem('devboard_collab_user'); } catch(e) {}
  try { sessionStorage.removeItem('devboard_collab_user'); } catch(e) {}
  _ckSet('');
  _collabUser = null;
  _collabRemember = false;
}

// ── Account menu ──────────────────────────────────────────────────────────────
function toggleAccountMenu() {
  document.getElementById('accountMenu').classList.toggle('open');
}
function closeAccountMenu() {
  document.getElementById('accountMenu').classList.remove('open');
}
document.addEventListener('click', function(e) {
  var wrap = document.querySelector('.account-menu-wrap');
  if (wrap && !wrap.contains(e.target)) closeAccountMenu();
}, true);

function _updateSignedInState() {
  var banner = document.getElementById('notSignedInBanner');
  if (banner) banner.style.display = _collabUser ? 'none' : '';
  var authBtn = document.getElementById('accountMenuAuthBtn');
  if (authBtn) authBtn.textContent = _collabUser ? 'Sign Out' : 'Sign In';
  var addBtn = document.getElementById('addSessionBtn');
  if (addBtn) addBtn.style.display = _collabUser ? '' : 'none';
  var tmBtn = document.getElementById('addTMBtn');
  if (tmBtn) tmBtn.style.display = _collabUser ? '' : 'none';
  _updateTMSummaryRow();
}
function _menuAuthAction() {
  if (_collabUser) { signOut(); } else { openProfileDialog(); }
}

function _updateMenuLabel() {
  var el = document.getElementById('collabUserLabel');
  if (!el) return;
  var mb = document.getElementById('accountMenuBtn'), pic = document.getElementById('accountMenuPic');
  var im = _collabUser && _collabUser.bio ? (_collabUser.bio.image || '') : '';   // the profile photo on the menu button
  if (mb && pic) { if (im && pic.getAttribute('src') !== im) pic.src = im; mb.classList.toggle('has-pic', !!im); }
  if (_collabUser) {
    var name  = (_collabUser.bio && _collabUser.bio.name) || '';
    var email = _collabUser.email || '';
    var e = function(t) { return String(t).replace(/[&<>"]/g, function(c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
    el.innerHTML = '<b style="display:block;color:#fff;font-size:.86rem">' + e(name || email) + '</b>' + (name ? e(email) : '');
    el.style.display = '';
  } else {
    el.style.display = 'none';
  }
}

// ── Profile / auth dialog ────────────────────────────────────────────────────
var _isNewCollabUser = false;  // true only during the new-signup bio-fill flow

function openProfileDialog() {
  var form    = document.getElementById('authForm');
  var editBio = document.getElementById('authEditBio');
  var profile = document.getElementById('authProfile');
  document.getElementById('authErr').textContent = '';
  document.getElementById('authErr').style.display = 'none';
  form.style.display    = 'none';
  editBio.style.display = 'none';
  profile.style.display = 'none';

  if (_collabUser) {
    // Already signed in — fetch fresh bio then open edit form
    _isNewCollabUser = false;
    document.getElementById('profileOverlay').classList.add('open');
    var _bioFd = new FormData();
    _bioFd.append('id',    SHEET_ID);
    _bioFd.append('email', _collabUser.email);
    fetch(APP_BASE + 'push/collabGetBio.php', { method:'POST', body:_bioFd })
      .then(function(r) { return r.json(); })
      .then(function(res) {
        if (res.ok && res.bio) {
          _collabUser.bio = res.bio;
          _saveStoredUser(_collabUser);
          _updateMenuLabel();
        }
        _openEditBioForm(_collabUser.email);
      })
      .catch(function() { _openEditBioForm(_collabUser.email); });
    return;
  } else {
    form.style.display = '';
    document.getElementById('authFields').style.display  = '';
    document.getElementById('authConfirm').style.display = 'none';
    // Pre-fill saved credentials if present
    var _savedCreds = null;
    try { var _sc = localStorage.getItem('devboard_collab_creds'); if (_sc) _savedCreds = JSON.parse(_sc); } catch(e) {}
    document.getElementById('authEmail').value    = _savedCreds ? _savedCreds.email    : '';
    document.getElementById('authPassword').value = '';
    document.getElementById('authErr').textContent = '';
    document.getElementById('authErr').style.display = 'none';
    document.getElementById('authBtn').disabled    = false;
    document.getElementById('authBtn').textContent = 'Sign In';
    var _rp = null; try { _rp = localStorage.getItem('devboard_collab_remember'); } catch(e) {}
    document.getElementById('authRemember').checked = _rp !== '0';   // on unless you turned it off last time
    _authPendingEmail = ''; _authPendingPassword = '';
    document.getElementById('profileOverlay').classList.add('open');
    setTimeout(function() { var el = document.getElementById('authEmail'); if(el) el.focus(); }, 80);
  }
}
function _profileBioIsDirty() {
  var f = function(id) { return (document.getElementById(id).value || '').trim(); };
  return f('authEditName')     !== (_profileBioInitial.name     || '')
      || f('authEditEmail')    !== (_profileBioInitial.email    || '')
      || f('authEditDesc')     !== (_profileBioInitial.desc     || '')
      || f('authEditSkills')   !== (_profileBioInitial.skills   || '')
      || f('authEditLocation') !== (_profileBioInitial.location || '')
      || f('authEditDiscord')  !== (_profileBioInitial.discord  || '')
      || f('authEditPhone')    !== (_profileBioInitial.phone    || '')
      || f('authEditPayment')  !== (_profileBioInitial.payment  || '')
      || f('authEditNotes')    !== (_profileBioInitial.notes    || '')
      || document.getElementById('authEditPhotoFile').files.length > 0;
}
function _profileDialogIsDirty() {
  var editBio = document.getElementById('authEditBio');
  if (editBio && editBio.style.display !== 'none') return _profileBioIsDirty();
  return false;  // sign-in form and read-only profile — no data to lose
}
function closeProfileDialog() {
  if (_profileDialogIsDirty()) { shakeDialog(document.getElementById('authDialog')); return; }
  forceCloseProfileDialog();
}
function forceCloseProfileDialog() {
  document.getElementById('profileOverlay').classList.remove('open');
}

function _renderAuthProfile(u) {
  var bio  = u.bio  || {};
  var name = bio.name || '';
  var initials = (name || u.email || '?').charAt(0).toUpperCase();

  // Avatar
  var img = document.getElementById('authAvatarImg');
  var ini = document.getElementById('authAvatarInitial');
  if (bio.image) {
    img.src = bio.image; img.style.display = ''; ini.style.display = 'none';
  } else {
    img.style.display = 'none'; ini.style.display = ''; ini.textContent = initials;
  }

  document.getElementById('authDisplayName').textContent  = name || '';
  document.getElementById('authDisplayEmail').textContent = u.email || '';

  // Bio fields
  var fields = [
    { key:'description', label:'About',    full:true },
    { key:'skills',      label:'Skills',   full:true },
    { key:'location',    label:'Address',   full:false },
    { key:'discord',     label:'Messaging', full:false },
    { key:'phone',       label:'Phone',    full:false },
    { key:'payment',     label:'Payment',  full:false },
    { key:'notes',       label:'Notes',    full:true  },
  ];
  var sec   = document.getElementById('authBioSection');
  var html  = '';
  var anyBio = fields.some(function(f) { return bio[f.key]; });
  if (anyBio) {
    var rowOpen = false;
    fields.forEach(function(f) {
      var val = bio[f.key] || '';
      if (!val) return;
      if (f.full) {
        if (rowOpen) { html += '</div>'; rowOpen = false; }
        html += '<div class="auth-bio-field auth-bio-full">' +
                '<label>' + esc(f.label) + '</label>' +
                '<span>' + esc(val) + '</span>' +
                '</div>';
      } else {
        if (!rowOpen) { html += '<div class="auth-bio-row">'; rowOpen = true; }
        html += '<div class="auth-bio-field">' +
                '<label>' + esc(f.label) + '</label>' +
                '<span>' + esc(val) + '</span>' +
                '</div>';
      }
    });
    if (rowOpen) html += '</div>';
  }
  sec.innerHTML = html;
}

var _authPendingEmail    = '';
var _authPendingPassword = '';

function submitAuth(confirmNew) {
  var email    = confirmNew ? _authPendingEmail    : (document.getElementById('authEmail').value    || '').trim();
  var password = confirmNew ? _authPendingPassword : (document.getElementById('authPassword').value || '').trim();
  var errEl    = document.getElementById('authErr');
  var btn      = document.getElementById(confirmNew ? 'authConfirmBtn' : 'authBtn');

  if (!confirmNew) {
    errEl.textContent = ''; errEl.style.display = 'none';
    if (!email || !password) {
      errEl.textContent = 'Email and password are required.';
      errEl.style.display = 'block'; return;
    }
    // Read checkbox synchronously before the async fetch
    var rememberEl = document.getElementById('authRemember');
    _collabRemember = !!(rememberEl && rememberEl.checked);
  }

  btn.disabled = true; btn.textContent = 'Signing in…';

  var fd = new FormData();
  fd.append('email',    email);
  fd.append('password', password);
  fd.append('id',       SHEET_ID);
  if (confirmNew) fd.append('confirm_new', '1');

  fetch(APP_BASE + 'push/collabAuth.php', { method:'POST', body:fd })
    .then(function(r) { return r.json(); })
    .then(function(res) {
      if (res.error) throw new Error(res.error);

      if (res.prompt_create) {
        // Unknown email — ask user to confirm account creation
        _authPendingEmail    = email;
        _authPendingPassword = password;
        document.getElementById('authFields').style.display  = 'none';
        document.getElementById('authConfirm').style.display = '';
        document.getElementById('authConfirmEmail').textContent = email;
        document.getElementById('authConfirmBtn').disabled   = false;
        document.getElementById('authConfirmBtn').textContent = 'Create Profile';
        return;
      }

      // Signed in successfully — save credentials if "Remember me" is checked
      if (_collabRemember) {
        try { localStorage.setItem('devboard_collab_creds', JSON.stringify({ email: email })); } catch(e) {}   // the email only, never the password
      } else {
        try { localStorage.removeItem('devboard_collab_creds'); } catch(e) {}
      }
      try { localStorage.setItem('devboard_collab_remember', _collabRemember ? '1' : '0'); } catch(e) {}
      _collabUser = { email: res.email, bio: res.bio || {} };
      _saveStoredUser(_collabUser);
      _updateMenuLabel();
      _updateSignedInState();
      renderSessions();

      if (res.new) {
        document.getElementById('authForm').style.display    = 'none';
        document.getElementById('authConfirm').style.display = 'none';
        _isNewCollabUser = true;
        _openEditBioForm(email);
      } else {
        // Existing user — just close
        forceCloseProfileDialog();
      }
    })
    .catch(function(e) {
      if (confirmNew) {
        document.getElementById('authConfirmBtn').disabled   = false;
        document.getElementById('authConfirmBtn').textContent = 'Create Profile';
      } else {
        errEl.textContent   = e.message || 'Sign in failed. Please try again.';
        errEl.style.display = 'block';
      }
      btn.disabled = false;
      if (!confirmNew) btn.textContent = 'Sign In';
    });
}

function _authConfirmBack() {
  document.getElementById('authConfirm').style.display = 'none';
  document.getElementById('authFields').style.display  = '';
  var btn = document.getElementById('authBtn');
  btn.disabled = false; btn.textContent = 'Sign In';
  _authPendingEmail = ''; _authPendingPassword = '';
}
function _authConfirmCreate() {
  submitAuth(true);
}

function _openEditBioForm(email) {
  var bio     = (_collabUser && _collabUser.bio) || {};
  var initial = (bio.name || email || '?').charAt(0).toUpperCase();
  var img = document.getElementById('authEditAvatarImg');
  var ini = document.getElementById('authEditAvatarInitial');
  if (bio.image) {
    img.src = bio.image; img.style.display = ''; ini.style.display = 'none';
  } else {
    img.style.display = 'none'; img.src = '';
    ini.style.display = ''; ini.textContent = initial;
  }
  document.getElementById('authEditPhotoFile').value   = '';
  document.getElementById('authEditName').value         = bio.name        || '';
  document.getElementById('authEditEmail').value        = (_collabUser && _collabUser.email) || '';
  document.getElementById('authEditDesc').value         = bio.description || '';
  document.getElementById('authEditSkills').value      = bio.skills      || '';
  document.getElementById('authEditLocation').value    = bio.location    || '';
  document.getElementById('authEditDiscord').value     = bio.discord     || '';
  document.getElementById('authEditPhone').value       = bio.phone       || '';
  document.getElementById('authEditPayment').value     = bio.payment     || '';
  document.getElementById('authEditNotes').value       = bio.notes       || '';
  document.getElementById('authEditErr').textContent   = '';
  document.getElementById('authEditErr').style.display = 'none';
  document.getElementById('authEditBtn').disabled      = false;
  document.getElementById('authEditBtn').textContent   = 'Save Profile';
  // Relabel Cancel button depending on context
  var isNew = _isNewCollabUser;
  document.getElementById('authEditCancelBtn').textContent = isNew ? 'Skip for now' : 'Cancel';
  document.getElementById('authEditBio').style.display = '';
  // Snapshot initial state for dirty-check
  _profileBioInitial = {
    name:     bio.name        || '',
    email:    (_collabUser && _collabUser.email) || '',
    desc:     bio.description || '',
    skills:   bio.skills      || '',
    location: bio.location    || '',
    discord:  bio.discord     || '',
    phone:    bio.phone       || '',
    payment:  bio.payment     || '',
    notes:    bio.notes       || ''
  };
}

function authEditPhotoPreview(input) {
  if (!input.files || !input.files[0]) return;
  var reader = new FileReader();
  reader.onload = function(e) {
    var img = document.getElementById('authEditAvatarImg');
    var ini = document.getElementById('authEditAvatarInitial');
    img.src = e.target.result; img.style.display = ''; ini.style.display = 'none';
  };
  reader.readAsDataURL(input.files[0]);
}

function skipBioEdit() {
  if (_isNewCollabUser) {
    _addTopeople(_collabUser.email, _collabUser.email);
  }
  _isNewCollabUser = false;
  forceCloseProfileDialog();
}

function submitBioEdit() {
  var btn   = document.getElementById('authEditBtn');
  var errEl = document.getElementById('authEditErr');
  errEl.textContent = ''; errEl.style.display = 'none';
  btn.disabled = true; btn.textContent = 'Saving…';

  var photoFile = document.getElementById('authEditPhotoFile').files[0] || null;
  var oldEmail  = _collabUser ? _collabUser.email : '';
  var newEmail  = document.getElementById('authEditEmail').value.trim().toLowerCase();
  if (newEmail === oldEmail.toLowerCase()) newEmail = '';  // no change
  var email     = newEmail || oldEmail;

  var photoPromise = Promise.resolve('');
  if (photoFile) {
    var ufd = new FormData();
    ufd.append('id', SHEET_ID); ufd.append('file', photoFile);
    photoPromise = fetch(APP_BASE + 'push/uploadMedia.php', { method:'POST', body:ufd })
      .then(function(r) { return r.json(); })
      .then(function(res) {
        if (!res || res.error) throw new Error(res.error || 'Upload failed');
        return res.url;
      });
  }

  photoPromise.then(function(imageUrl) {
    // If email changed, rename the account key first
    var emailChangePromise = Promise.resolve();
    if (newEmail && newEmail !== oldEmail) {
      var efd = new FormData();
      efd.append('id',        SHEET_ID);
      efd.append('old_email', oldEmail);
      efd.append('new_email', newEmail);
      emailChangePromise = fetch(APP_BASE + 'push/collabUpdateEmail.php', { method:'POST', body:efd })
        .then(function(r) { return r.json(); })
        .then(function(res) { if (res.error) throw new Error(res.error); });
    }
    return emailChangePromise.then(function() {
      var fd = new FormData();
      fd.append('id',          SHEET_ID);
      fd.append('email',       email);
      if (newEmail && newEmail !== oldEmail) fd.append('old_email', oldEmail);
      fd.append('image_url',   imageUrl);
      fd.append('description', document.getElementById('authEditDesc').value.trim());
      fd.append('skills',      document.getElementById('authEditSkills').value.trim());
      fd.append('location',    document.getElementById('authEditLocation').value.trim());
      fd.append('discord',     document.getElementById('authEditDiscord').value.trim());
      fd.append('phone',       document.getElementById('authEditPhone').value.trim());
      fd.append('payment',     document.getElementById('authEditPayment').value.trim());
      fd.append('notes',       document.getElementById('authEditNotes').value.trim());
      return fetch(APP_BASE + 'push/updateBio.php', { method:'POST', body:fd }).then(function(r){ return r.json(); })
        .then(function(res) { return { res:res, imageUrl:imageUrl }; });
    });
  })
  .then(function(obj) {
    if (obj.res && obj.res.error) throw new Error(obj.res.error);
    // Update in-memory bio
    if (!_collabUser.bio) _collabUser.bio = {};
    var savedName = document.getElementById('authEditName').value.trim();
    _collabUser.bio.image       = obj.imageUrl || _collabUser.bio.image || '';
    _collabUser.bio.name        = savedName;
    _collabUser.bio.description = document.getElementById('authEditDesc').value.trim();
    _collabUser.bio.skills      = document.getElementById('authEditSkills').value.trim();
    _collabUser.bio.location    = document.getElementById('authEditLocation').value.trim();
    _collabUser.bio.discord     = document.getElementById('authEditDiscord').value.trim();
    _collabUser.bio.phone       = document.getElementById('authEditPhone').value.trim();
    _collabUser.bio.payment     = document.getElementById('authEditPayment').value.trim();
    _collabUser.bio.notes       = document.getElementById('authEditNotes').value.trim();
    if (newEmail && newEmail !== oldEmail.toLowerCase()) _collabUser.email = newEmail;
    _saveStoredUser(_collabUser);
    _updateMenuLabel();
    if (_isNewCollabUser) {
      _addTopeople(savedName || _collabUser.email, _collabUser.email);
    }
    _isNewCollabUser = false;
    // Re-sync snapshot so dialog is no longer dirty
    _profileBioInitial = {
      name:     _collabUser.bio.name        || '',
      email:    _collabUser.email           || '',
      desc:     _collabUser.bio.description || '',
      skills:   _collabUser.bio.skills      || '',
      location: _collabUser.bio.location    || '',
      discord:  _collabUser.bio.discord     || '',
      phone:    _collabUser.bio.phone       || '',
      payment:  _collabUser.bio.payment     || '',
      notes:    _collabUser.bio.notes       || ''
    };
    forceCloseProfileDialog();
  })
  .catch(function(e) {
    errEl.textContent = e.message || 'Could not save. Try again.';
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = 'Save Profile';
  });
}

function signOut() {
  _clearStoredUser();
  _updateMenuLabel();
  _updateSignedInState();
  closeProfileDialog();
  renderSessions();  // hide Edit buttons
}

function _addTopeople(name, email) {
  var fd = new FormData();
  fd.append('id',    SHEET_ID);
  fd.append('name',  name || email);
  fd.append('email', email);
  fetch(APP_BASE + 'push/addPerson.php', { method:'POST', body:fd }).catch(function(){});
}

// ── Auth guard for session actions ────────────────────────────────────────────
function guardedOpenSessionDialog() {
  if (!_collabUser) { openProfileDialog(); return; }
  openSessionDialog();
}
function guardedOpenEditDialog(idx) {
  if (!_collabUser) { openProfileDialog(); return; }
  openEditSessionDialog(idx);
}

// ── Confirm dialog ────────────────────────────────────────────────────────────
var _confirmCallback = null;
function _showConfirmDialog(title, message, okLabel, callback) {
  document.getElementById('confirmTitle').textContent   = title   || 'Confirm';
  document.getElementById('confirmMessage').textContent = message || 'Are you sure?';
  document.getElementById('confirmOkBtn').textContent   = okLabel || 'OK';
  _confirmCallback = callback || null;
  document.getElementById('confirmOverlay').classList.add('open');
  setTimeout(function() { document.getElementById('confirmOkBtn').focus(); }, 50);
}
function _closeConfirmDialog() {
  document.getElementById('confirmOverlay').classList.remove('open');
  _confirmCallback = null;
}
function _confirmOk() {
  var cb = _confirmCallback;
  _closeConfirmDialog();
  if (cb) cb();
}

function hasSessionData() {
  if ((document.getElementById('sLocation').value || '').trim()) return true;
  var inputs = document.querySelectorAll('#obsContainer input, #obsContainer textarea');
  for (var i = 0; i < inputs.length; i++) { if (inputs[i].value.trim()) return true; }
  var tInputs = document.querySelectorAll('#testersContainer input');
  for (var i = 0; i < tInputs.length; i++) { if (tInputs[i].value.trim()) return true; }
  return false;
}

// ── Esc handler ───────────────────────────────────────────────────────────────
document.addEventListener('keydown', function(ev) {
  if (ev.key !== 'Escape') return;
  if (document.getElementById('confirmOverlay').classList.contains('open')) {
    _closeConfirmDialog(); return;
  }
  if (document.getElementById('profileOverlay').classList.contains('open')) {
    closeProfileDialog(); return;
  }
  if (document.getElementById('sessionOverlay').classList.contains('open')) {
    var _d = document.querySelector('#sessionOverlay .session-dialog');
    if (hasSessionData()) { shakeDialog(_d); } else { closeSessionDialog(); }
    return;
  }
  if (document.getElementById('tmOverlay').classList.contains('open')) {
    closeTMDialog(); return;
  }
});

// ── Bootstrap ─────────────────────────────────────────────────────────────────
_loadStoredUser();
// Older versions kept the password here: keep only the email
try { var _oc = JSON.parse(localStorage.getItem('devboard_collab_creds') || 'null'); if (_oc && _oc.password) localStorage.setItem('devboard_collab_creds', JSON.stringify({ email: _oc.email || '' })); } catch(e) {}
if (_collabUser && _collabRemember) _saveStoredUser(_collabUser);   // the cookie backup for people signed in before it existed
// ── Your shared games: each share link opened in this browser is remembered, so all of them are one click away ──
(function() {
  var KEY = 'devboard_shared_games', TOKEN = <?= json_encode($_token) ?>, BASE = <?= json_encode($_base) ?>;
  var me = { t: TOKEN, d: <?= json_encode($_designers, JSON_UNESCAPED_UNICODE) ?>, g: <?= json_encode($_gameName, JSON_UNESCAPED_UNICODE) ?>, i: <?= json_encode($_gameImage, JSON_UNESCAPED_UNICODE) ?>, s: <?= json_encode((string) ($_meta['sharer'] ?? ''), JSON_UNESCAPED_UNICODE) ?>, at: Date.now() };
  function load() { try { var l = JSON.parse(localStorage.getItem(KEY) || '[]'); return Array.isArray(l) ? l : []; } catch (e) { return []; } }
  function keep(l) { try { localStorage.setItem(KEY, JSON.stringify(l.slice(0, 60))); } catch (e) {} }
  var list = load().filter(function(x) { return x && x.t && x.t !== TOKEN; });
  list.unshift(me); keep(list);
  // Signed in to GameBoard in this browser: the list is kept with the account too, so it follows you to every device
  function gbToken() { try { var a = JSON.parse(localStorage.getItem('cb_account') || 'null'); return (a && a.token) || ''; } catch (e) { return ''; } }
  function server(action, extra) {
    var cbt = gbToken(); if (!cbt || !window.fetch) return Promise.resolve(null);
    var fd = new FormData(); fd.append('cbt', cbt); fd.append('action', action);
    Object.keys(extra || {}).forEach(function(k) { fd.append(k, extra[k]); });
    return fetch(BASE + 'push/devSharedGames.php', { method: 'POST', body: fd }).then(function(r) { return r.json(); }).catch(function() { return null; });
  }
  // Your own DevBoard games (when your GameBoard account can use DevBoard) — kept here too, so the list shows at once
  var OWN = 'devboard_own_games', FILT = 'devboard_games_filter';
  function loadOwn() { try { var o = JSON.parse(localStorage.getItem(OWN) || 'null'); return o && Array.isArray(o.games) ? o : { games: [], can: null }; } catch (e) { return { games: [], can: null }; } }
  function merge(r) {
    if (!r || !r.ok || !Array.isArray(r.games)) return;
    var l = load(), byT = {}; l.forEach(function(x) { byT[x.t] = x; });
    r.games.forEach(function(gm) { var x = byT[gm.t]; if (x) { x.g = gm.g || x.g; x.s = gm.s || x.s; x.i = gm.i || x.i; x.d = gm.d || ''; } else l.push({ t: gm.t, g: gm.g, s: gm.s, i: gm.i, d: gm.d || '', at: 0 }); });
    var live = {}; r.games.forEach(function(gm) { live[gm.t] = 1; });
    l = l.filter(function(x) { return live[x.t] || x.t === TOKEN; });   // links the owner has taken back drop off
    keep(l);
    try { localStorage.setItem(OWN, JSON.stringify({ games: Array.isArray(r.own) ? r.own.slice(0, 200) : [], can: !!r.devboard })); } catch (e) {}
    render();
  }
  server('add', { tokens: load().map(function(x) { return x.t; }).join(',') }).then(merge);
  var ICON_SHARED = '<svg class="my-game-collab" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>';
  function render() {
    var box = document.getElementById('myGames'), wrap = document.getElementById('gcards'), cur = document.getElementById('curCard');
    if (!box || !wrap || !cur) return;
    var signedIn = !!gbToken(), own = signedIn ? loadOwn() : { games: [], can: null };
    var esc = function(s) { return String(s || '').replace(/[&<>"]/g, function(c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
    var items = load().map(function(x) { return { k: 'shared', t: x.t, g: x.g, s: x.s, d: x.d, url: BASE + 'devboard/share/' + x.t }; })
      .concat(own.games.map(function(x) { return { k: 'own', g: x.g, d: x.d, url: x.url }; }))
      .sort(function(a, b) { return String(a.g).localeCompare(String(b.g)); });
    var nShared = items.filter(function(x) { return x.k === 'shared'; }).length, nOwn = items.length - nShared;
    var f = ''; try { f = localStorage.getItem(FILT) || ''; } catch (e) {}
    if (!nOwn || !nShared) f = '';   // filters only when there are both kinds
    // Heading, filters and the sync note above the list
    var note = signedIn ? 'on all your devices' : '<a href="' + esc(BASE + 'gameboard') + '">sign in to GameBoard</a> to see them on all your devices';
    var chip = function(k, label, n) { return '<button type="button" class="my-games-f' + (f === k ? ' on' : '') + '" data-f="' + k + '">' + label + ' <i>' + n + '</i></button>'; };
    var h = '<div class="my-games-hd">Your games <span>' + items.length + (items.length === 1 ? ' game' : ' games') + ' · ' + note + '</span></div>';
    if (nOwn && nShared) h += '<div class="my-games-fs">' + chip('', 'All', items.length) + chip('own', 'My games', nOwn) + chip('shared', ICON_SHARED + 'Shared with me', nShared) + '</div>';
    if (signedIn && own.can === false) h += '<div class="my-games-sub">Want your own games in this list too? <a href="' + esc(BASE + 'gameboard/dashboard') + '">Subscribe to DevBoard</a>.</div>';
    box.innerHTML = h; box.style.display = '';
    box.querySelectorAll('.my-games-f').forEach(function(b) { b.onclick = function() { try { localStorage.setItem(FILT, b.dataset.f); } catch (e) {} render(); }; });
    // The games, as cards like the owner's dashboard: this link's game open, the others a click away
    wrap.querySelectorAll('.game-card:not(.cur)').forEach(function(c) { c.remove(); });
    var before = true;
    items.forEach(function(x) {
      if (x.k === 'shared' && x.t === TOKEN) { before = false; return; }
      if (f && x.k !== f) return;
      var tip = x.k === 'shared' ? 'Shared with you' + (x.s ? ' by ' + x.s : '') : 'Your game';
      var meta = x.d || (x.k === 'shared' && x.s ? 'Shared by ' + x.s : '');
      var el = document.createElement('div'); el.className = 'game-card ' + x.k;
      el.innerHTML = '<a class="game-header" href="' + esc(x.url) + '" title="' + esc(tip) + '"><span class="game-title"><span>' + esc(x.g) + '</span>' + (x.k === 'shared' ? ICON_SHARED.replace('my-game-collab', 'gc-collab') : '') + '</span>' +
        (meta ? '<span class="gc-meta">' + esc(meta) + '</span>' : '') + '<span class="gc-chev">▼</span></a>';
      if (before) wrap.insertBefore(el, cur); else wrap.appendChild(el);
    });
    cur.hidden = f === 'own';
    if (signedIn && own.can === true && !nOwn && f !== 'shared') {
      var add = document.createElement('div'); add.className = 'game-card add';
      add.innerHTML = '<a class="game-header" href="' + esc(BASE + 'devboard') + '"><span class="game-title"><span>+ Your own game</span></span><span class="gc-meta" style="color:#8a95a1">Set up your DevBoard sheet</span></a>';
      wrap.appendChild(add);
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render); else render();
  window.addEventListener('storage', function(e) { if (e.key === KEY || e.key === OWN || e.key === 'cb_account') render(); });
})();
_updateMenuLabel();
_updateSignedInState();

loadSessions();

// ── Release notes ─────────────────────────────────────────────────────────────
function openRnDialog() {
  var overlay = document.getElementById('rnOverlay');
  var body    = document.getElementById('rnBody');
  body.innerHTML = '<span style="color:#aaa;font-size:.8rem">Loading…</span>';
  overlay.classList.add('open');
  var xhr = new XMLHttpRequest();
  xhr.open('GET', APP_BASE + 'changelog.json?v=' + Date.now());
  xhr.onload = function() {
    var all;
    try { all = JSON.parse(xhr.responseText); } catch(e) { all = null; }
    if (!all || !all.length) { body.innerHTML = '<span style="color:#aaa;font-size:.8rem">No release notes available.</span>'; return; }
    var releases = all.filter(function(r) { return !r.apps || r.apps.indexOf('devboard') !== -1; });
    if (!releases.length) { body.innerHTML = '<span style="color:#aaa;font-size:.8rem">No release notes available.</span>'; return; }
    var html = '';
    releases.forEach(function(r) {
      html += '<div class="rn-release"><div class="rn-version">' + esc(r.version || '') + '</div>';
      (r.features || []).forEach(function(f) { html += '<div class="rn-feature">' + esc(f) + '</div>'; });
      html += '</div>';
    });
    body.innerHTML = html;
  };
  xhr.onerror = function() { body.innerHTML = '<span style="color:#aaa;font-size:.8rem">Could not load release notes.</span>'; };
  xhr.send();
}
function closeRnDialog() {
  document.getElementById('rnOverlay').classList.remove('open');
}
// Auto-wrap all date inputs with .date-wrap for cross-browser calendar icon
document.querySelectorAll('input[type="date"]').forEach(function(inp) {
  if (inp.closest('.date-wrap')) return;
  var w = document.createElement('div'); w.className = 'date-wrap';
  inp.parentNode.insertBefore(w, inp); w.appendChild(inp);
});
</script>
<script>
// "Forgot password?" under the collaborator sign-in (js/collab-reset.js)
(function() {
  var s = document.createElement('script'); s.src = String(APP_BASE).replace(/\/?$/, '/') + 'js/collab-reset.js?v=1';
  s.onload = function() { CollabReset.attach({ pass: 'authPassword', email: 'authEmail', sheet: (typeof SHEET_ID !== 'undefined' ? SHEET_ID : ''), base: APP_BASE }); };
  document.head.appendChild(s);
})();
</script>
<script src="js/gb-feedback.js?v=1" defer></script>
</body>
</html>
