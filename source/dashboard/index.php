<?php
$_rp = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
preg_match('#^(.*?)(?:sheets/)?([A-Za-z0-9_\-]+)/(?:pitchboard|dashboard)/?$#', $_rp, $_bm);
$_base     = (isset($_bm[1]) && $_bm[1] !== '') ? $_bm[1] : '/';
if (substr($_base, -1) !== '/') $_base .= '/';
$_sheet_id = $_bm[2] ?? '';

$_ce_logo_src = 'https://images.squarespace-cdn.com/content/v1/55fc10b1e4b0347ac88a7992/3669060e-f00e-4113-8fc5-ed87690796cb/CE+logo+-+circle+transparent+background.png?format=100w';

// Noteboard: pre-compute per-game hashes so JS can build feedback URLs
$_nb_hashes = [];
$_nb_index  = __DIR__ . '/../../sheets/' . $_sheet_id . '/noteboard-index.json';
if (file_exists($_nb_index)) {
    $idx = json_decode(file_get_contents($_nb_index), true) ?: [];
    // Invert: game_name → hash
    foreach ($idx as $hash => $name) {
        $_nb_hashes[$name] = $hash;
    }
}

// Noteboard: detect which games have a local notes cache (notes-{name}-en.json)
$_nb_has_notes = []; // game_name → safe_name (used to build JSON URL)
$_sheets_dir   = __DIR__ . '/../../sheets/' . $_sheet_id . '/';
if (is_dir($_sheets_dir)) {
    foreach (glob($_sheets_dir . 'notes-*-en.json') as $_nf) {
        // Extract safe_name from filename
        $_safe = preg_replace('/^notes-(.+)-en\.json$/', '$1', basename($_nf));
        if ($_safe && $_safe !== basename($_nf)) {
            $_nb_has_notes[$_safe] = true;
        }
    }
}

// Game-page tokens: scan shares/pitch-game-view for existing tokens
$_gp_tokens = []; // game_name → 24-char token
$_gpv_dir   = __DIR__ . '/../../shares/pitch-game-view';
if (is_dir($_gpv_dir)) {
    foreach (glob($_gpv_dir . '/*.json') as $_tf) {
        $_td = json_decode(file_get_contents($_tf), true) ?: [];
        // Only this sheet's pages (another sheet may have a game with the same name)
        if (!empty($_td['game']) && ($_td['sheet_id'] ?? '') === $_sheet_id) {
            $_gp_tokens[$_td['game']] = basename($_tf, '.json');
        }
    }
}

// Compendium publishers: index by lowercase name for fast JS lookup
$_comp_file = __DIR__ . '/../../data/publishers.json';
$_comp_raw  = file_exists($_comp_file)
    ? json_decode(file_get_contents($_comp_file), true) ?: []
    : [];
$_compendium_pubs_map = [];
foreach ($_comp_raw as $_cpub) {
    if (!empty($_cpub['publisher'])) {
        $_compendium_pubs_map[mb_strtolower($_cpub['publisher'], 'UTF-8')] = $_cpub;
    }
}
$_codes_file = __DIR__ . '/../../data/compendium_codes.json';
$_compendium_codes = file_exists($_codes_file)
    ? json_decode(file_get_contents($_codes_file), true) ?: []
    : [];

// Page-view logging + stats
require_once __DIR__ . '/../../push/pageViewLogger.php';
if ($_sheet_id) logPageView($_sheet_id, 'pitchboard');
$_pv_stats = $_sheet_id ? pageViewStats($_sheet_id) : [];

// Total size of all cached files for this sheet
$_sheet_bytes = 0;
$_sheet_file_count = 0;
$_sheets_root = __DIR__ . '/../../sheets/' . $_sheet_id;
if ($_sheet_id && is_dir($_sheets_root)) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        $_sheets_root, RecursiveDirectoryIterator::SKIP_DOTS));
    foreach ($it as $_f) {
        if ($_f->isFile()) { $_sheet_bytes += $_f->getSize(); $_sheet_file_count++; }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<base href="<?= htmlspecialchars($_base, ENT_QUOTES) ?>" />
<script src="js/activationKey.js" defer></script>
<script src="js/gb-account.js?v=17"></script>
<script src="js/gb-queue.js?v=4"></script>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>PitchBoard</title>
<?php require_once dirname(__DIR__, 2) . '/push/linkPreview.php'; echo gbLinkPreview('pitchboard', $_sheet_id); ?>
  <link rel="apple-touch-icon" sizes="180x180" href="<?= htmlspecialchars($_base) ?>images/pitchboard_icon_180.png" />
  <link rel="icon" type="image/png" sizes="192x192" href="<?= htmlspecialchars($_base) ?>images/pitchboard_icon_192.png" />
  <link rel="manifest" href="<?= htmlspecialchars($_base) ?>manifest.php?id=<?= urlencode($_sheet_id) ?>&amp;app=pitchboard&amp;base=<?= urlencode($_base) ?>" />
  <style>
    @font-face { font-family:'DINBlack';   src:url('fonts/DINBlack.woff2') format('woff2'),url('fonts/DINBlack.ttf'); }
    @font-face { font-family:'DINRegular'; src:url('fonts/DINMedium.woff2') format('woff2'),url('fonts/DINMedium.ttf'); }
    *, *::before, *::after { box-sizing: border-box; }
    body { margin:0; background:#f3f2ef; font-family:'DINRegular',Arial,sans-serif; color:#111; }

    /* ── Top bar ─────────────────────────────────────── */
    .top-bar {
      background:#1a1a2e; color:#fff;
      padding:.75rem 1.25rem;
      position:sticky; top:0; z-index:100;
    }
    .top-bar-inner {
      max-width:900px; margin:0 auto;
      display:flex; align-items:center; gap:.75rem; flex-wrap:wrap;
    }
    .top-bar-left { flex:1; min-width:0; }
    .top-bar h1 { font-family:'DINBlack',sans-serif; font-size:1rem; margin:0; letter-spacing:.03em; cursor:pointer; }
    .top-bar h1:hover { opacity:.8; }
    .top-bar .sub { font-size:.73rem; opacity:.6; margin:0; letter-spacing:.01em; }
    .game-action-btn.icon-btn { padding:.38rem .45rem; }
    .game-action-btn.icon-btn.spinning svg { animation:spin .7s linear infinite; }
    @keyframes spin { to { transform:rotate(360deg); } }
    .version-tag { opacity:.4; font-size:.65rem; }

    @media (max-width:500px) {
      .top-bar-left { flex-basis:100%; }
    }

    /* ── View toggle ─────────────────────────────────── */
    .view-toggle {
      display:flex; background:rgba(255,255,255,.12);
      border-radius:6px; overflow:hidden; flex-shrink:0;
    }
    .view-toggle button {
      font-family:'DINBlack',sans-serif; font-size:.7rem;
      text-transform:uppercase; letter-spacing:.06em;
      background:none; color:rgba(255,255,255,.65);
      border:none; padding:.38rem .85rem; cursor:pointer;
      transition:background .15s, color .15s;
    }
    .view-toggle button.active { background:#fff; color:#1a1a2e; }

    /* ── Top-bar icon buttons ────────────────────────── */
    .sync-btn {
      display:inline-flex; align-items:center; justify-content:center;
      background:rgba(255,255,255,.15); color:#fff;
      border:1px solid rgba(255,255,255,.3); border-radius:6px;
      padding:.38rem .5rem; cursor:pointer;
      transition:background .15s; flex-shrink:0;
    }
    .sync-btn:hover { background:rgba(255,255,255,.25); }
    .sync-btn:disabled { opacity:.5; cursor:default; }
    .sync-btn:disabled:hover { background:rgba(255,255,255,.15); }
    @keyframes spin { to { transform:rotate(360deg); } }
    .sync-icon { display:inline-flex; align-items:center; justify-content:center; line-height:1; }
    @keyframes dialog-shake {
      0%,100% { transform:translateX(0); }
      20%     { transform:translateX(-8px); }
      40%     { transform:translateX(8px); }
      60%     { transform:translateX(-5px); }
      80%     { transform:translateX(5px); }
    }
    .dialog-shake { animation:dialog-shake .35s ease; }
    .sync-btn.syncing .sync-icon { animation:spin .8s linear infinite; }
    /* ── Account menu ────────────────────────────────── */
    .account-menu-wrap { position:relative; flex-shrink:0; }
    .account-menu {
      display:none; position:absolute; top:calc(100% + .4rem); right:0;
      background:#1a1a2e; border:1px solid rgba(255,255,255,.2);
      border-radius:8px; min-width:130px; z-index:300;
      box-shadow:0 6px 20px rgba(0,0,0,.4); overflow:hidden;
    }
    .account-menu.open { display:block; }
    .account-menu-item {
      display:block; width:100%; background:none; border:none;
      color:rgba(255,255,255,.85); text-align:left; cursor:pointer;
      font-family:'DINBlack',sans-serif; font-size:.72rem;
      text-transform:uppercase; letter-spacing:.07em;
      padding:.6rem 1rem;
      transition:background .12s;
    }
    .account-menu-item:hover { background:rgba(255,255,255,.1); color:#fff; }
    .account-menu-divider { border:none; border-top:1px solid rgba(255,255,255,.12); margin:.2rem 0; }
    .account-menu-label {
      display:block; padding:.45rem 1rem .2rem;
      font-family:'DINRegular',sans-serif; font-size:.68rem; color:rgba(255,255,255,.4);
      text-transform:none; letter-spacing:0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
    }

    /* ── Auth overlay / dialog ── */
    .overlay {
      display:none; position:fixed; inset:0;
      background:rgba(0,0,0,.52); z-index:600;
      align-items:center; justify-content:center; padding:1rem;
      overflow-y:auto; overscroll-behavior:contain;
    }
    .overlay.open { display:flex; }
    body:has(.overlay.open) { overflow:hidden; }
    .auth-dialog {
      background:#fff; border-radius:12px; padding:1.5rem;
      width:100%; max-width:420px;
      box-shadow:0 8px 40px rgba(0,0,0,.25);
      max-height:90vh; overflow-y:auto;
    }
    .auth-dialog h2 {
      font-family:'DINBlack',sans-serif; font-size:.95rem;
      color:#1a1a2e; letter-spacing:.03em; margin-bottom:1rem; text-transform:uppercase;
    }
    .auth-notice {
      font-size:.82rem; color:#666; margin-bottom:.9rem; line-height:1.5;
      background:#f4f5fb; border-radius:6px; padding:.6rem .75rem; border:1px solid #e0e3f0;
    }
    .auth-field-group { margin-bottom:.7rem; }
    .auth-field-group > label {
      display:block; font-family:'DINBlack',sans-serif; font-size:.62rem;
      text-transform:uppercase; letter-spacing:.06em; color:#888; margin-bottom:.28rem;
    }
    .auth-field-input {
      display:block; width:100%; padding:.48rem .65rem;
      font-family:'DINRegular',Arial,sans-serif; font-size:.88rem; color:#111;
      border:1.5px solid #d0d0e0; border-radius:7px; background:#fafafa; outline:none;
      transition:border-color .15s; box-sizing:border-box;
    }
    .auth-field-input:focus { border-color:#1a1a2e; background:#fff; }
    .auth-remember {
      display:flex; align-items:center; gap:.5rem; margin:.5rem 0;
      font-family:'DINRegular',sans-serif; font-size:.8rem; color:#555; cursor:pointer;
    }
    .auth-err {
      font-size:.75rem; color:#dc2626; margin-top:.45rem; display:none;
      background:#fef2f2; border:1px solid #fee2e2; border-radius:6px; padding:.4rem .6rem;
    }
    .auth-dlg-actions { display:flex; justify-content:flex-end; gap:.6rem; margin-top:.85rem; }
    .auth-btn-primary {
      font-family:'DINBlack',sans-serif; font-size:.68rem; text-transform:uppercase; letter-spacing:.05em;
      background:#1a1a2e; color:#fff; border:none; border-radius:999px;
      padding:.42rem .95rem; cursor:pointer; transition:opacity .15s;
    }
    .auth-btn-primary:disabled { opacity:.45; cursor:default; }
    .auth-btn-cancel {
      font-family:'DINBlack',sans-serif; font-size:.68rem; text-transform:uppercase; letter-spacing:.05em;
      background:#e8e8f0; color:#1a1a2e; border:none; border-radius:999px;
      padding:.42rem .95rem; cursor:pointer; transition:background .15s;
    }
    .auth-btn-cancel:hover { background:#d8d8e0; }
    .auth-status-row { display:flex; align-items:center; gap:.85rem; margin-bottom:1rem; }
    .auth-avatar-edit {
      width:52px; height:52px; border-radius:50%; flex-shrink:0;
      background:#1a1a2e; color:#fff; display:flex; align-items:center; justify-content:center; overflow:hidden;
    }
    .auth-identity { display:flex; flex-direction:column; gap:.2rem; }
    .auth-name  { font-family:'DINBlack',sans-serif; font-size:.88rem; color:#1a1a2e; }
    .auth-email { font-size:.78rem; color:#888; }
    .auth-ge-textarea { resize:vertical; min-height:3rem; line-height:1.5; }

    /* ── Summary bar ─────────────────────────────────── */
    .summary-bar {
      display:flex; gap:.5rem; flex-wrap:wrap;
      padding:.75rem 1.25rem .4rem;
      max-width:900px; margin:0 auto;
    }
    .pill {
      display:inline-flex; align-items:center; gap:.3rem;
      font-family:'DINBlack',sans-serif; font-size:.7rem;
      text-transform:uppercase; letter-spacing:.05em;
      padding:.25rem .65rem; border-radius:999px;
    }
    .pill-total     { background:#1a1a2e; color:#fff; }
    .pill-pitched   { background:#e2e8f0; color:#334155; cursor:pointer; border:none; transition:opacity .15s,box-shadow .15s; }
    .pill-planned   { background:#e0e7ff; color:#3730a3; cursor:pointer; border:none; transition:opacity .15s,box-shadow .15s; }
    .pill-int       { background:#dcfce7; color:#166534; cursor:pointer; border:none; transition:opacity .15s,box-shadow .15s; }
    .pill-passed    { background:#fee2e2; color:#991b1b; cursor:pointer; border:none; transition:opacity .15s,box-shadow .15s; }
    .pill-signed    { background:#7c3aed; color:#fff; cursor:pointer; border:none; transition:opacity .15s,box-shadow .15s; }
    .pill-published { background:#0369a1; color:#fff; cursor:pointer; border:none; transition:opacity .15s,box-shadow .15s; }
    .pill-cold      { background:#dbeafe; color:#1e40af; cursor:pointer; border:none; transition:opacity .15s,box-shadow .15s; }
    .pill-pitched:hover, .pill-planned:hover, .pill-int:hover, .pill-passed:hover,
    .pill-signed:hover, .pill-published:hover, .pill-cold:hover { opacity:.85; }
    .pill-pitched.filter-active   { box-shadow:0 0 0 2px #fff, 0 0 0 4px #94a3b8; }
    .pill-planned.filter-active   { box-shadow:0 0 0 2px #fff, 0 0 0 4px #3730a3; }
    .pill-int.filter-active       { box-shadow:0 0 0 2px #fff, 0 0 0 4px #16a34a; }
    .pill-passed.filter-active    { box-shadow:0 0 0 2px #fff, 0 0 0 4px #dc2626; }
    .pill-signed.filter-active    { box-shadow:0 0 0 2px #fff, 0 0 0 4px #7c3aed; }
    .pill-published.filter-active { box-shadow:0 0 0 2px #fff, 0 0 0 4px #0369a1; }
    .pill-cold.filter-active      { box-shadow:0 0 0 2px #fff, 0 0 0 4px #1e40af; }

    /* ── Search + sort ───────────────────────────────── */
    .search-bar { padding:.4rem 1.25rem .5rem; display:flex; align-items:stretch; gap:.6rem; max-width:900px; margin:0 auto; }
    .search-wrap { position:relative; flex:1; display:flex; align-items:stretch; }
    .search-wrap input {
      width:100%; height:100%; box-sizing:border-box;
      font-family:'DINRegular',sans-serif; font-size:.68rem; line-height:1;
      border:1px solid #ccc; border-radius:6px;
      padding:0 2rem 0 .9rem; outline:none;
      background:#fff; color:#111;
    }
    .search-wrap input:focus { border-color:#1a1a2e; }
    .search-clear {
      position:absolute; right:.55rem;
      top:50%; transform:translateY(-50%);
      background:none; border:none; cursor:pointer;
      font-size:1rem; color:#aaa; line-height:1;
      padding:0; display:none;
    }
    .search-clear:hover { color:#555; }
    .search-wrap.has-text .search-clear { display:block; }
    .sort-toggle {
      display:flex; background:#e2e8f0;
      border-radius:6px; overflow:hidden; flex-shrink:0;
    }
    .sort-toggle button {
      font-family:'DINBlack',sans-serif; font-size:.68rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:none; color:#64748b;
      border:none; padding:.38rem .75rem; cursor:pointer;
      transition:background .15s, color .15s;
    }
    .sort-toggle button.active { background:#1a1a2e; color:#fff; }

    .new-game-btn {
      font-family:'DINBlack',sans-serif; font-size:.68rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:#1a1a2e; color:#fff;
      border:none; border-radius:6px;
      padding:.38rem .85rem; cursor:pointer; flex-shrink:0;
      white-space:nowrap; transition:background .15s;
    }
    .new-game-btn:hover { background:#2d2d4e; }

    /* ── Content ─────────────────────────────────────── */
    .content { padding:.4rem 1.25rem 1rem; max-width:900px; margin:0 auto; }
    .zs-footer { text-align:center; font-size:.72rem; line-height:1.6; color:#9aa0b8; padding:1.4rem 1rem 2.4rem; }
    .zs-footer a { color:inherit; text-decoration:none; } .zs-footer a:hover { color:#555; text-decoration:underline; }
    .zs-footer .sep { margin:0 .45rem; opacity:.6; }
    @media print { .zs-footer { display:none; } }

    /* ── Card ────────────────────────────────────────── */
    .card {
      background:#fff; border-radius:10px;
      box-shadow:0 1px 4px rgba(0,0,0,.08);
      margin-bottom:.9rem; overflow:hidden;
    }
    .card-header {
      background:#1a1a2e; color:#fff;
      padding:.55rem 1rem;
      display:flex; align-items:center; gap:.5rem;
      cursor:pointer; user-select:none;
    }
    .card-header:hover { background:#252545; }
    .card-title {
      font-family:'DINBlack',sans-serif; font-size:.9rem;
      letter-spacing:.03em; flex:1; min-width:0;
      white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
    }
    .card-badges { display:flex; align-items:center; gap:.35rem; flex-shrink:0; }
    /* Publisher card: Add Contact shows in the title bar only while the card is open */
    .pub-add-contact-btn { display:none; }
    .card.open > .card-header .pub-add-contact-btn { display:inline-flex; align-items:center; }
    .game-links-designers {
      font-family:'DINRegular',sans-serif; font-size:.72rem;
      color:rgba(255,255,255,.55); white-space:nowrap;
      align-self:center; flex-shrink:0;
      padding-right:.15rem;
    }
    .designer-chip {
      font-family:'DINRegular',sans-serif; font-size:.72rem;
      color:rgba(255,255,255,.7); cursor:pointer;
      background:none; border:none; padding:0; margin:0;
      text-decoration:underline;
      text-decoration-color:rgba(255,255,255,.3);
      text-underline-offset:2px;
      transition:color .12s, text-decoration-color .12s;
    }
    .designer-chip:hover { color:#fff; text-decoration-color:rgba(255,255,255,.75); }
    /* ── Designer info dialog ────────────────────────────── */
    .di-overlay {
      display:none; position:fixed; inset:0;
      background:rgba(0,0,0,.45); z-index:1000;
      align-items:center; justify-content:center; padding:1rem;
    }
    .di-overlay.open { display:flex; }
    .di-dialog {
      background:#fff; border-radius:10px;
      padding:1.4rem; width:min(420px,94vw);
      box-shadow:0 8px 32px rgba(0,0,0,.22);
      display:flex; flex-direction:column; gap:.75rem;
    }
    .di-title {
      font-family:'DINBlack',sans-serif; font-size:.95rem;
      color:#1a1a2e; margin:0;
    }
    .di-not-found {
      font-family:'DINRegular',sans-serif; font-size:.8rem;
      color:#e57; margin-top:-.25rem;
    }
    .di-dialog .combo-wrap input {
      font-size:.82rem; color:#222; border-color:#ddd; padding:.38rem .55rem;
    }
    .card-chevron {
      font-size:.65rem; opacity:.55; flex-shrink:0;
      transition:transform .22s ease; transform:rotate(-90deg);
    }
    .card.open .card-chevron { transform:rotate(0deg); }
    .card-body-wrap {
      display:grid; grid-template-rows:0fr;
      transition:grid-template-rows .22s ease;
    }
    .card.open .card-body-wrap { grid-template-rows:1fr; }
    .card-body { overflow:hidden; min-height:0; }

    /* ── Status badges ───────────────────────────────── */
    .badge {
      font-family:'DINBlack',sans-serif; font-size:.65rem;
      text-transform:uppercase; letter-spacing:.06em;
      padding:.38rem .65rem; border-radius:999px; white-space:nowrap;
      line-height:1; display:inline-flex; align-items:center;
    }
    .badge-interested  { background:#dcfce7; color:#166534; }
    .badge-passed      { background:#fee2e2; color:#991b1b; }
    .badge-pitched     { background:#e2e8f0; color:#334155; }
    .badge-planned     { background:#e0e7ff; color:#3730a3; }
    .badge-signed      { background:#7c3aed; color:#fff; }
    .badge-published   { background:#0369a1; color:#fff; }
    .badge-returned    { background:#f97316; color:#fff; }
    .badge-gone-cold   { background:#dbeafe; color:#1e40af; }
    .status-date       { font-family:'DINRegular',sans-serif; font-size:.65rem; color:#888; font-weight:normal; text-transform:none; letter-spacing:0; white-space:nowrap; }
    .badge-age-6mo     { background:#ef4444; color:#fff; }
    .badge-age-3mo     { background:#f59e0b; color:#fff; }

    /* ── Sub-group ───────────────────────────────────── */
    .sub-group { border-top:1px solid #f0f0f0; }
    .sub-group:first-child { border-top:none; }
    .pub-passed-header { cursor:pointer; user-select:none; }
    .pub-passed-header:hover { background:#fafafa; }
    .pub-title-group {
      display:flex; align-items:center; gap:.35rem; flex:1; min-width:0;
    }
    .pub-title-group > span {
      white-space:nowrap; overflow:hidden; text-overflow:ellipsis; min-width:0;
    }
    .pub-expand-chevron {
      font-size:.58rem; color:#bbb; margin-left:.2rem; flex-shrink:0;
      display:inline-block; transition:transform .18s ease;
    }
    .pub-body-wrap {
      display:grid; grid-template-rows:0fr;
      transition:grid-template-rows .18s ease;
    }
    .pub-body-wrap.open { grid-template-rows:1fr; }
    .pub-passed-body { overflow:hidden; min-height:0; }
    .sub-label {
      font-family:'DINBlack',sans-serif; font-size:.72rem;
      color:#666; text-transform:uppercase; letter-spacing:.05em;
      padding:.45rem 1rem .2rem 1.6rem;
      display:flex; align-items:center; gap:.5rem;
    }
    .contact-email-btn {
      display:inline-flex; align-items:center;
      font-family:'DINBlack',sans-serif; font-size:.62rem;
      text-transform:uppercase; letter-spacing:.05em;
      color:#1a1a2e; background:#e8e8f0; border:none;
      border-radius:999px; padding:.12rem .5rem;
      text-decoration:none; cursor:pointer; white-space:nowrap;
      transition:background .15s;
    }
    .contact-email-btn:hover { background:#1a1a2e; color:#fff; }

    /* ── Entry row ───────────────────────────────────── */
    .entry-row {
      display:grid;
      grid-template-columns: 86px 130px 80px auto 1fr;
      align-items:center; gap:.5rem;
      padding:.32rem 1rem .32rem 2rem;
      border-top:1px solid #f5f5f5;
      font-size:.8rem;
    }
    .entry-date    { color:#777; white-space:nowrap; }
    .entry-contact { color:#555; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .entry-event   { color:#999; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .entry-status  { justify-self:start; }
    .entry-notes   { color:#444; line-height:1.42; min-width:0;
                     overflow:hidden; white-space:nowrap; text-overflow:ellipsis; }
    /* ── Alternating publisher background ───────────── */
    .sub-group.pub-alt > .sub-label { background:#f4f5fb; }
    .sub-group.pub-alt > .sub-label.pub-passed-header:hover { background:#eaebf5; }
    .sub-group.pub-alt .entry-row { background:#f4f5fb; }
    .sub-group.pub-alt .entry-row:hover { background:#eaebf5; }
    /* ── Publisher subtitle row (inside expanded card) ─ */
    .pub-subtitle-row {
      display:flex; align-items:center; gap:.75rem;
      padding:.48rem 1rem .48rem 1.1rem;
      border-bottom:1px solid rgba(255,255,255,.06);
      background:#1a1a2e;
    }
    .pub-subtitle-info {
      font-family:'DINRegular',sans-serif; font-size:.74rem;
      color:rgba(255,255,255,.55); flex:1; min-width:0;
      white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
    }

    /* ── Empty / loading ─────────────────────────────── */
    .empty { padding:3rem; text-align:center; color:#999; font-size:.88rem; }

    /* ── Dashboard view ──────────────────────────────── */
    .db-stats { display:flex; flex-wrap:wrap; gap:.65rem; margin-bottom:1rem; }
    .db-stat {
      background:#fff; border-radius:8px;
      box-shadow:0 1px 4px rgba(0,0,0,.08);
      padding:.85rem 1.1rem; flex:1; min-width:110px;
    }
    .db-stat-value {
      font-family:'DINBlack',sans-serif; font-size:1.55rem; color:#1a1a2e; line-height:1;
    }
    .db-stat-label {
      font-size:.67rem; color:#888; text-transform:uppercase;
      letter-spacing:.05em; margin-top:.3rem;
    }
    .db-charts {
      display:grid; grid-template-columns:1fr 1fr; gap:.65rem; margin-bottom:.65rem;
    }
    .db-chart-card {
      background:#fff; border-radius:8px;
      box-shadow:0 1px 4px rgba(0,0,0,.08);
      padding:1rem 1.1rem;
    }
    .db-chart-card h3 {
      font-family:'DINBlack',sans-serif; font-size:.75rem; margin:0 0 .75rem;
      text-transform:uppercase; letter-spacing:.05em; color:#555;
    }
    .db-chart-wide { grid-column:1 / -1; }
    .db-chart-status { grid-row: span 2; }
    @media (max-width:600px) { .db-charts { grid-template-columns:1fr; } .db-chart-status { grid-row: span 1; } }

    /* ── Page activity section ──────────────────────── */
    .pv-section { margin-top:.65rem; }
    .pv-section h3 { font-family:'DINBlack',sans-serif; font-size:.72rem; text-transform:uppercase; letter-spacing:.07em; color:#888; margin:0 0 .6rem; }
    .pv-rows { display:flex; flex-direction:column; gap:.35rem; }
    .pv-row { display:flex; align-items:baseline; gap:.5rem; flex-wrap:wrap; }
    .pv-label { font-family:'DINBlack',sans-serif; font-size:.72rem; text-transform:uppercase; letter-spacing:.05em; color:#555; min-width:9rem; }
    .pv-num { font-family:'DINBlack',sans-serif; font-size:.85rem; color:#1a1a2e; }
    .pv-sub { font-size:.72rem; color:#94a3b8; }
    .pv-game-list { margin:.2rem 0 .1rem 9.5rem; display:flex; flex-direction:column; gap:.15rem; }
    .pv-game-row { display:flex; gap:.4rem; align-items:baseline; font-size:.75rem; color:#555; }
    .pv-game-name { color:#334155; }
    .pv-empty { font-size:.78rem; color:#bbb; font-style:italic; }
    .pv-section-heading { font-family:'DINBlack',sans-serif; font-size:.68rem; text-transform:uppercase; letter-spacing:.07em; color:#aaa; margin-bottom:.35rem; }

    /* ── Game sub-bar (links row + actions row) ─────── */
    .game-sub-bar {
      background:#1a1a2e;
      display:flex; flex-direction:column; align-items:stretch;
    }
    .game-links {
      padding:.5rem 1rem .35rem;
    }
    .game-links-meta {
      display:flex; gap:.35rem; flex-wrap:wrap; align-items:center;
      min-width:0;
    }
    /* Action footer — hidden until card is expanded */
    .game-action-row {
      display:none; gap:.35rem; align-items:center; flex-wrap:wrap;
      padding:.45rem 1rem .5rem;
      background:#2a2006;
      border-radius:0 0 10px 10px;
    }
    .card.open .game-action-row { display:flex; }
    /* Pills wrapper */
    .game-link-pills {
      display:contents;
    }
    .game-action-btns {
      display:flex; flex-wrap:nowrap; gap:.35rem; align-items:center;
      overflow-x:auto; -webkit-overflow-scrolling:touch; scrollbar-width:none;
      margin-left:auto;
    }
    .game-action-btns::-webkit-scrollbar { display:none; }
    @media (max-width:540px) {
      .game-links-meta { flex-direction:column; align-items:flex-start; gap:.3rem; }
      .game-links-designers { white-space:normal; }
      .game-action-btns { width:100%; }
      .game-link-pills {
        display:flex; flex-wrap:nowrap; gap:.35rem; align-items:center;
        overflow-x:auto; -webkit-overflow-scrolling:touch;
        scrollbar-width:none; width:100%;
      }
      .game-link-pills::-webkit-scrollbar { display:none; }
      .game-action-row {
        flex-wrap:nowrap; overflow-x:auto;
        -webkit-overflow-scrolling:touch; scrollbar-width:none;
      }
      .game-action-row::-webkit-scrollbar { display:none; }
    }
    .game-link-pill {
      display:inline-block; padding:.18rem .65rem;
      background:rgba(255,255,255,.12); color:#e2e8f0; border-radius:20px;
      font-family:'DINBlack',sans-serif; font-size:.63rem;
      letter-spacing:.05em; text-transform:uppercase;
      text-decoration:none; transition:background .15s, color .15s;
    }
    .game-link-pill:hover { background:rgba(255,255,255,.25); color:#fff; }

    /* ── Game Timelines ──────────────────────────────── */
    .tl-list { display:flex; flex-direction:column; gap:1rem; }
    .tl-game {
      background:#fff; border-radius:8px; padding:.85rem 1.1rem;
      box-shadow:0 1px 4px rgba(0,0,0,.08);
    }
    .tl-game-name {
      font-family:'DINBlack',sans-serif; font-size:.8rem;
      color:#1a1a2e; margin-bottom:.65rem;
    }
    .tl-designers {
      font-family:'DINRegular',sans-serif; font-size:.72rem;
      color:#888; font-weight:normal;
    }
    .tl-row { display:flex; align-items:flex-start; }
    .tl-ms-wrap {
      display:flex; flex-direction:column; align-items:center;
      min-width:64px; flex-shrink:0;
    }
    .tl-dot {
      width:18px; height:18px; border-radius:50%;
      border:2.5px solid #dde1ea; background:#f8fafc;
      flex-shrink:0;
      display:flex; align-items:center; justify-content:center;
      font-size:8.5px; font-weight:bold; color:transparent; line-height:1;
    }
    .tl-ms-wrap.reached .tl-dot { background:#1a1a2e; border-color:#1a1a2e; color:#fff; }
    .tl-ms-wrap.stage-signed.reached .tl-dot    { background:#7c3aed; border-color:#7c3aed; }
    .tl-ms-wrap.stage-published.reached .tl-dot { background:#0369a1; border-color:#0369a1; }
    .tl-ms-wrap.stage-pitching { min-width:auto; }
    .tl-pitching-pill { border-radius:999px; padding:0 5px; }
    .tl-connector {
      flex:1; height:3px; background:#dde1ea;
      margin-top:7px; min-width:8px;
    }
    .tl-connector.filled { background:#1a1a2e; }
    .tl-ms-label {
      font-size:.57rem; text-transform:uppercase; letter-spacing:.04em;
      color:#bbb; margin-top:.3rem; text-align:center; line-height:1.2;
    }
    .tl-ms-wrap.reached .tl-ms-label { color:#555; }
    .tl-ms-date {
      font-size:.55rem; color:#aaa; margin-top:.1rem;
      text-align:center; white-space:nowrap;
    }
    @media (max-width:500px) {
      .tl-ms-wrap { min-width:46px; }
      .tl-ms-label { font-size:.5rem; }
      .tl-ms-date  { font-size:.47rem; }
    }

    /* ── Kanban Board ───────────────────────────────── */
    .kb-board { display:grid; grid-template-columns:repeat(4,1fr); gap:.65rem; }
    .kb-col { background:#f4f6fa; border-radius:8px; padding:.65rem; }
    .kb-col-header {
      font-family:'DINBlack',sans-serif; font-size:.7rem; text-transform:uppercase;
      letter-spacing:.07em; color:#fff; padding:.35rem .65rem; border-radius:5px;
      margin-bottom:.65rem; text-align:center;
    }
    .kb-col-header.design    { background:#64748b; }
    .kb-col-header.pitch     { background:#166534; }
    .kb-col-header.signed    { background:#7c3aed; }
    .kb-col-header.published { background:#0369a1; }
    .kb-card {
      background:#fff; border-radius:6px; padding:.55rem .7rem;
      box-shadow:0 1px 3px rgba(0,0,0,.08); margin-bottom:.45rem;
      cursor:pointer; transition:box-shadow .15s, transform .1s;
      border-left:3px solid transparent;
    }
    .kb-card:hover { box-shadow:0 3px 10px rgba(0,0,0,.13); transform:translateY(-1px); }
    .kb-col.design    .kb-card { border-left-color:#94a3b8; }
    .kb-col.pitch     .kb-card { border-left-color:#166534; }
    .kb-col.signed    .kb-card { border-left-color:#7c3aed; }
    .kb-col.published .kb-card { border-left-color:#0369a1; }
    .kb-card-name {
      font-family:'DINBlack',sans-serif; font-size:.75rem; color:#1a1a2e; line-height:1.3;
      display:flex; align-items:baseline; gap:.4rem;
    }
    .kb-card-name-text { flex:1; min-width:0; }
    .kb-pub-pill {
      flex-shrink:0; margin-left:auto;
      background:#e2e8f0; color:#64748b; border-radius:999px;
      font-family:'DINRegular',sans-serif; font-size:.6rem; font-weight:700;
      padding:.1rem .5rem; line-height:1.4; white-space:nowrap;
    }
    .kb-card-meta {
      font-size:.62rem; color:#94a3b8; margin-top:.2rem; line-height:1.3;
    }
    .kb-col-count {
      font-size:.63rem; color:#aaa; text-align:center; margin-top:.4rem;
    }
    .kb-card { cursor:grab; touch-action:none; }
    .kb-card.kb-dragging { opacity:.35; cursor:grabbing; }
    .kb-col.kb-drag-over { outline:2px dashed #94a3b8; outline-offset:-2px; background:#eef2fb; }
    .kb-col.design.kb-drag-over    { outline-color:#64748b; background:#f1f4f8; }
    .kb-col.pitch.kb-drag-over     { outline-color:#166534; background:#f0faf4; }
    .kb-col.signed.kb-drag-over    { outline-color:#7c3aed; background:#f5f0ff; }
    .kb-col.published.kb-drag-over { outline-color:#0369a1; background:#eff6ff; }
    /* Card expanded state */
    .kb-card-open { cursor:default; }
    .kb-card-open .kb-card-name { cursor:pointer; }
    .kb-card-collapse { float:right; font-size:.72rem; color:#ccc; cursor:pointer; padding:0 0 0 .4rem; }
    .kb-card-collapse:hover { color:#888; }
    .kb-card-dates { margin:.55rem 0 .4rem; display:flex; flex-direction:column; gap:.22rem; }
    .kb-date-row { display:flex; gap:.4rem; align-items:baseline; }
    .kb-date-lbl { font-size:.57rem; text-transform:uppercase; letter-spacing:.05em; color:#bbb; min-width:54px; flex-shrink:0; }
    .kb-date-val { font-size:.72rem; color:#555; }
    .kb-card-btns { display:flex; gap:.4rem; margin-top:.55rem; }
    .kb-btn {
      font-family:'DINBlack',sans-serif; font-size:.62rem; text-transform:uppercase;
      letter-spacing:.06em; border:none; border-radius:5px; padding:.3rem .65rem;
      cursor:pointer; transition:background .15s;
    }
    .kb-btn-view { background:#1a1a2e; color:#fff; }
    .kb-btn-view:hover { background:#2d2d50; }
    .kb-btn-shelf { background:#fef2f2; color:#dc2626; border:1px solid #fecaca; }
    .kb-btn-shelf:hover { background:#fee2e2; }
    .kb-btn-unshelf { background:#f0fdf4; color:#166534; border:1px solid #bbf7d0; }
    .kb-btn-unshelf:hover { background:#dcfce7; }
    /* Shelved section */
    .kb-shelved-section { margin-top:.8rem; border-top:2px solid #e2e8f0; padding-top:.65rem; }
    .kb-shelved-hdr {
      display:flex; align-items:center; gap:.5rem; cursor:pointer; user-select:none;
    }
    .kb-shelved-hdr-label {
      font-family:'DINBlack',sans-serif; font-size:.68rem; text-transform:uppercase;
      letter-spacing:.08em; color:#94a3b8;
    }
    .kb-shelved-hdr-count {
      font-family:'DINRegular',sans-serif; font-size:.63rem; color:#bbb;
    }
    .kb-shelved-chevron {
      font-size:.6rem; color:#bbb; margin-left:auto; transition:transform .2s;
    }
    .kb-shelved-hdr.open .kb-shelved-chevron { transform:rotate(90deg); }
    .kb-shelved-cards {
      display:flex; flex-wrap:wrap; gap:.5rem; margin-top:.65rem;
    }
    .kb-shelved-cards .kb-card {
      width:calc(25% - .38rem); min-width:140px; flex-shrink:0;
      border-left-color:#cbd5e1;
    }
    .kb-shelved-cards .kb-card-open { width:calc(25% - .38rem); }
    @media (max-width:700px) { .kb-shelved-cards .kb-card { width:calc(50% - .25rem); } }
    @media (max-width:420px) { .kb-shelved-cards .kb-card { width:100%; } }
    /* Shelf confirmation overlay */
    .shelf-overlay {
      display:none; position:fixed; inset:0;
      background:rgba(0,0,0,.45); z-index:5000;
      align-items:center; justify-content:center; padding:1rem;
    }
    .shelf-overlay.open { display:flex; }
    .shelf-dialog {
      background:#fff; border-radius:10px; padding:1.4rem 1.5rem;
      width:min(360px,94vw); box-shadow:0 8px 32px rgba(0,0,0,.22);
    }
    .shelf-game-name {
      font-family:'DINBlack',sans-serif; font-size:1rem; color:#1a1a2e; margin-bottom:.4rem;
    }
    .shelf-msg { font-size:.82rem; color:#64748b; margin:0 0 1.1rem; line-height:1.45; }
    .shelf-actions { display:flex; gap:.65rem; justify-content:flex-end; }
    .shelf-confirm-btn {
      font-family:'DINBlack',sans-serif; font-size:.78rem; text-transform:uppercase;
      letter-spacing:.05em; background:#dc2626; color:#fff; border:none;
      border-radius:6px; padding:.45rem 1rem; cursor:pointer; transition:background .15s;
    }
    .shelf-confirm-btn:hover { background:#b91c1c; }
    @media (max-width:700px) {
      .kb-board { grid-template-columns:repeat(2,1fr); }
    }
    @media (max-width:420px) {
      .kb-board { grid-template-columns:1fr; }
    }

    /* ── Import dialog ──────────────────────────────── */
    .import-dialog { width:min(560px,96vw); }
    .import-body { max-height:42vh; overflow-y:auto; -webkit-overflow-scrolling:touch; margin:.25rem 0 .5rem; }
    .import-game-name { font-family:'DINBlack',sans-serif; font-size:1rem; margin-bottom:.2rem; }
    .import-meta { color:#999; font-size:.73rem; margin-bottom:.6rem; }
    .import-section-label {
      font-family:'DINBlack',sans-serif; font-size:.62rem;
      text-transform:uppercase; letter-spacing:.06em;
      color:#666; margin:.6rem 0 .3rem;
    }
    .import-table-wrap { max-height:18vh; overflow-y:auto; border:1px solid #e5e5e5; border-radius:6px; -webkit-overflow-scrolling:touch; }
    .import-table { width:100%; border-collapse:collapse; font-size:.76rem; }
    .import-table th {
      text-align:left; color:#888; font-family:'DINBlack',sans-serif;
      font-size:.6rem; text-transform:uppercase; letter-spacing:.04em;
      border-bottom:1px solid #e5e5e5; padding:.25rem .45rem;
      position:sticky; top:0; background:#fff;
    }
    .import-table td { padding:.25rem .45rem; border-bottom:1px solid #f2f2f2; }
    .import-table tr:last-child td { border-bottom:none; }
    .import-people-list { margin:.2rem 0 0 1.1rem; padding:0; list-style:disc; font-size:.8rem; }
    .import-people-list li { margin:.2rem 0; }
    .import-company { color:#999; font-size:.9em; }
    .import-empty { color:#aaa; font-style:italic; font-size:.8rem; }

    /* ── Game sub-bar action buttons (dark bg) ──────── */
    .game-action-btn {
      font-family:'DINBlack',sans-serif; font-size:.6rem;
      text-transform:uppercase; letter-spacing:.06em;
      background:rgba(255,196,76,.14); color:#ffd166;
      border:1px solid rgba(255,196,76,.30); border-radius:999px; line-height:1;
      padding:.38rem .65rem; cursor:pointer; white-space:nowrap; flex-shrink:0;
      transition:background .15s, color .15s;
    }
    .game-action-btn:hover { background:rgba(255,196,76,.26); color:#ffe099; }
    /* ── Footer link buttons (solid yellow, match shared card) ── */
    .game-link-btn {
      display:inline-flex; align-items:center;
      padding:.32rem .85rem; border-radius:999px;
      font-family:'DINBlack',sans-serif; font-size:.65rem;
      text-transform:uppercase; letter-spacing:.05em;
      text-decoration:none; cursor:pointer; border:none;
      transition:opacity .15s; background:#f5c518; color:#1a1a2e;
      white-space:nowrap; flex-shrink:0;
    }
    .game-link-btn:hover { opacity:.8; }

    /* ── Add-entry buttons ──────────────────────────── */
    /* Button next to contact name (light bg) */
    .add-entry-btn {
      display:inline-flex; align-items:center;
      font-family:'DINBlack',sans-serif; font-size:.62rem;
      text-transform:uppercase; letter-spacing:.05em;
      color:#1a1a2e; background:#e8e8f0; border:none;
      border-radius:999px; padding:.12rem .5rem;
      cursor:pointer; white-space:nowrap; transition:background .15s, color .15s;
    }
    .add-entry-btn:hover { background:#1a1a2e; color:#fff; }

    /* ── Reveal row/sub-bar buttons on hover (pointer) or tap (touch) ── */
    /* Row-header buttons: display:none so they take no space when hidden */
    .pub-passed-header .add-entry-btn { display:none; }
    @media (hover: hover) {
      .pub-passed-header:hover .add-entry-btn { display:inline-flex; }
    }
    .pub-passed-header.btns-visible .add-entry-btn { display:inline-flex; }

    /* Subtitle-row and sub-bar buttons: fade in/out */
    .pub-subtitle-row .game-action-btn,
    .game-sub-bar     .game-action-btns {
      opacity:0; pointer-events:none; transition:opacity .12s;
    }
    @media (hover: hover) {
      .pub-subtitle-row:hover .game-action-btn,
      .game-sub-bar:hover     .game-action-btns {
        opacity:1; pointer-events:auto;
      }
    }
    .pub-subtitle-row.btns-visible .game-action-btn,
    .game-sub-bar.btns-visible     .game-action-btns {
      opacity:1; pointer-events:auto;
    }
    /* Always show action buttons and subtitle-row buttons inside an open card */
    .card.open .pub-subtitle-row .game-action-btn,
    .card.open .game-sub-bar .game-action-btns { opacity:1; pointer-events:auto; }

    /* ── Compendium info button (card header) ───────── */
    .comp-info-btn {
      background:none; border:none; padding:0; cursor:pointer; flex-shrink:0;
      opacity:0; pointer-events:none;
      transition:opacity .15s, transform .15s;
    }
    .comp-info-btn img {
      width:26px; height:26px; border-radius:50%; display:block;
      transition:transform .15s, box-shadow .15s;
    }
    .card.open .comp-info-btn { opacity:1; pointer-events:auto; }
    .comp-info-btn:hover img { transform:scale(1.12); box-shadow:0 0 0 2px rgba(255,255,255,.5); }
    /* ── Compendium filter bar ──────────────────────── */
    .comp-filter-bar {
      padding:.3rem 1.25rem .6rem; max-width:900px; margin:0 auto;
    }
    .comp-filter-box {
      background:#f7f5f1; border:1px solid #e0dbd3; border-radius:10px;
      padding:.65rem .85rem .7rem;
    }
    .comp-filter-desc {
      font-family:'DINRegular',sans-serif; font-size:.72rem; color:#888;
      margin-bottom:.5rem; line-height:1.4;
    }
    .comp-filter-chips { display:flex; flex-wrap:wrap; gap:.35rem; }
    .comp-chip {
      display:inline-flex; align-items:center;
      font-family:'DINRegular',sans-serif; font-size:.72rem;
      background:#fff; color:#555; border:1px solid #ccc; border-radius:999px;
      padding:.22rem .65rem; cursor:pointer; transition:background .12s, color .12s, border-color .12s;
    }
    .comp-chip:hover:not(.active) { background:#ede9e2; border-color:#bbb; }
    .comp-chip.active { background:#1a1a2e; color:#e8c84a; border-color:#1a1a2e; }
    .comp-filter-cols { display:flex; gap:.85rem; margin-top:.6rem; }
    .comp-filter-col { flex:1; min-width:0; }
    .comp-filter-col-label {
      font-family:'DINBlack',sans-serif; font-size:.58rem; letter-spacing:.06em;
      text-transform:uppercase; color:#aaa; margin-bottom:.3rem;
      display:flex; align-items:center; justify-content:space-between;
    }
    .comp-filter-clear {
      font-family:'DINRegular',sans-serif; font-size:.6rem; letter-spacing:.03em;
      text-transform:uppercase; color:#bbb; cursor:pointer; padding:1px 5px;
      border:1px solid #ddd; border-radius:4px; background:none; line-height:1.4;
      transition:color .12s, border-color .12s;
    }
    .comp-filter-clear:hover { color:#e05; border-color:#e05; }
    .comp-filter-clear.has-active { color:#888; border-color:#bbb; }
    .comp-filter-list {
      height:140px; overflow-y:auto; border:1px solid #ddd; border-radius:7px;
      background:#fff;
    }
    .comp-filter-item {
      padding:.3rem .65rem; cursor:pointer;
      font-family:'DINRegular',sans-serif; font-size:.76rem; color:#444;
      display:flex; align-items:center; gap:.4rem; user-select:none;
      border-bottom:1px solid #f3f0ec;
    }
    .comp-filter-item:last-child { border-bottom:none; }
    .comp-filter-item:hover:not(.active) { background:#f7f4f0; }
    .comp-filter-item.active { background:#1a1a2e; color:#e8c84a; }
    .comp-filter-item .fi-check { font-size:.7rem; opacity:0; flex-shrink:0; }
    .comp-filter-item.active .fi-check { opacity:1; }
    .comp-filter-summary {
      margin-top:.55rem; font-family:'DINRegular',sans-serif; font-size:.74rem;
      color:#888; line-height:1.4; min-height:1.2em;
    }
    .comp-filter-summary strong { color:#1a1a2e; }
    /* CE toggle button in the summary pill bar */
    .comp-filter-toggle {
      background:none; border:none; padding:0 0 0 .2rem; cursor:pointer; flex-shrink:0;
      display:inline-flex; align-items:center;
    }
    .comp-filter-toggle img {
      width:26px; height:26px; border-radius:50%; display:block; opacity:.7;
      transition:opacity .15s, transform .15s, box-shadow .15s;
    }
    .comp-filter-toggle:hover img { opacity:1; transform:scale(1.1); }
    .comp-filter-toggle.ce-active img { opacity:1; box-shadow:0 0 0 2px #1a1a2e; }
    /* ── Compendium info overlay ────────────────────── */
    .comp-info-overlay {
      display:none; position:fixed; inset:0;
      background:rgba(0,0,0,.45); z-index:1000;
      align-items:center; justify-content:center; padding:1rem;
    }
    .comp-info-overlay.open { display:flex; }
    .comp-info-dialog {
      background:#fff; border-radius:10px; overflow:hidden;
      width:min(460px,94vw); max-height:85vh;
      box-shadow:0 8px 32px rgba(0,0,0,.22);
      display:flex; flex-direction:column;
    }
    /* Cardboard Edison Compendium branded strip */
    .comp-info-brand {
      background: linear-gradient(135deg,
        #7b2d00 0%, #c8500a 10%, #e8a020 18%, #4a8a2a 26%,
        #1a5ca8 34%, #7a2d8a 42%, #c8500a 50%,
        #2a7a4a 58%, #1a4a8a 66%, #8a2020 74%,
        #c8860a 82%, #2a5a1a 90%, #1c1108 100%);
      padding:.7rem 1rem;
      display:flex; align-items:center; gap:.6rem; flex-shrink:0;
    }
    .comp-info-brand-text { flex:1; }
    .comp-info-brand-title {
      font-family:Georgia,'Times New Roman',serif; font-size:.95rem;
      color:#fff; display:block; font-weight:bold;
      text-shadow:0 1px 3px rgba(0,0,0,.45);
      letter-spacing:.01em;
    }
    .comp-info-brand-by {
      font-family:'DINRegular',Arial,sans-serif; font-size:.65rem;
      color:rgba(255,255,255,.62); display:block; margin-top:.12rem;
    }
    .comp-info-close {
      background:rgba(255,255,255,.15); border:1px solid rgba(255,255,255,.25);
      border-radius:50%; cursor:pointer; color:rgba(255,255,255,.8);
      font-size:.75rem; line-height:1;
      width:1.55rem; height:1.55rem; display:flex; align-items:center; justify-content:center;
      flex-shrink:0; transition:background .13s;
    }
    .comp-info-close:hover { background:rgba(255,255,255,.3); color:#fff; }
    /* Scrollable body below the brand strip */
    .comp-info-scrollbody {
      overflow-y:auto; padding:1rem 1rem 1.25rem;
      display:flex; flex-direction:column; gap:.9rem;
    }
    /* Publisher name + logo row */
    .comp-info-pub-hdr {
      display:flex; align-items:center; gap:.75rem;
      padding-bottom:.8rem; border-bottom:1px solid #f0f0f0;
    }
    .comp-info-pub-logo {
      width:52px; height:52px; object-fit:contain;
      border-radius:7px; border:1px solid #ebebeb; background:#fafafa;
      flex-shrink:0;
    }
    .comp-info-name {
      font-family:'DINBlack',sans-serif; font-size:.95rem;
      color:#1a1a2e; flex:1; line-height:1.3;
    }
    .comp-info-sub-badge {
      display:inline-block; font-family:'DINBlack',sans-serif; font-size:.65rem;
      text-transform:uppercase; letter-spacing:.06em; padding:.32rem .75rem;
      border-radius:999px; white-space:nowrap;
    }
    .comp-info-sub-badge.accepting     { background:#dcfce7; color:#166534; }
    .comp-info-sub-badge.not-accepting { background:#fee2e2; color:#991b1b; }
    .comp-info-sub-badge.unknown       { background:#f1f5f9; color:#64748b; }
    .comp-info-row {
      display:flex; flex-direction:column; gap:.3rem;
      padding-top:.75rem; border-top:1px solid #f0f0f0;
    }
    .comp-info-label {
      font-family:'DINBlack',sans-serif; font-size:.6rem;
      text-transform:uppercase; letter-spacing:.06em; color:#aaa;
    }
    .comp-info-value {
      font-family:'DINRegular',sans-serif; font-size:.82rem; color:#222;
      line-height:1.5;
    }
    .comp-info-value a { color:#c8860a; text-decoration:none; }
    .comp-info-value a:hover { color:#a06d08; text-decoration:underline; }
    /* Category / convention chips */
    .comp-info-chips { display:flex; flex-wrap:wrap; gap:.32rem; }
    .comp-info-chip {
      font-family:'DINRegular',Arial,sans-serif; font-size:.75rem;
      color:#444; background:#f4f2ef; border-radius:999px;
      padding:.22rem .68rem; white-space:nowrap; line-height:1.4;
    }
    /* Mini stat row (country / catalog) */
    .comp-info-stats {
      display:grid; grid-template-columns:1fr 1fr; gap:.5rem;
    }
    .comp-info-stat {
      background:#f8f7f5; border-radius:8px; padding:.55rem .75rem;
    }
    .comp-info-stat .comp-info-label { margin-bottom:.18rem; }
    .comp-info-socials {
      display:flex; flex-wrap:wrap; gap:.4rem;
    }
    .comp-info-social-link {
      font-family:'DINBlack',sans-serif; font-size:.6rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:#f1f5f9; color:#475569; border-radius:999px;
      padding:.28rem .62rem; text-decoration:none; white-space:nowrap;
      transition:background .13s, color .13s;
    }
    .comp-info-social-link:hover { background:#e2e8f0; color:#1e293b; }
    .comp-info-not-found {
      font-family:'DINRegular',sans-serif; font-size:.83rem; color:#aaa;
      text-align:center; padding:.75rem 0;
    }
    .comp-info-updated {
      font-family:'DINRegular',sans-serif; font-size:.7rem; color:#bbb;
      border-top:1px solid #f0f0f0; padding-top:.5rem; margin-top:.1rem;
    }

    /* ── Add-entry dialog ───────────────────────────── */
    .add-entry-overlay {
      display:none; position:fixed; inset:0;
      background:rgba(0,0,0,.45); z-index:1000;
      align-items:center; justify-content:center; padding:1rem;
    }
    .add-entry-overlay.open { display:flex; }
    .add-entry-dialog {
      background:#fff; border-radius:10px;
      padding:1.4rem 1.5rem; width:min(480px,94vw);
      box-shadow:0 8px 32px rgba(0,0,0,.22);
      display:flex; flex-direction:column; gap:.85rem;
    }
    .add-entry-title {
      font-family:'DINBlack',sans-serif; font-size:.95rem; margin:0;
    }
    .add-entry-ctx {
      font-size:.75rem; color:#888; line-height:1.6;
      background:#f8f8f8; border-radius:6px; padding:.5rem .75rem;
      white-space:pre-line;
    }
    .add-entry-fields { display:flex; flex-direction:column; gap:.6rem; }
    .add-entry-fields label {
      display:flex; flex-direction:column; gap:.22rem;
      font-family:'DINBlack',sans-serif; font-size:.68rem;
      text-transform:uppercase; letter-spacing:.05em; color:#555;
    }
    .add-entry-fields input,
    .add-entry-fields select,
    .add-entry-fields textarea {
      font-family:'DINRegular',sans-serif; font-size:.83rem;
      border:1px solid #ccc; border-radius:6px;
      padding:.42rem .7rem; color:#111; outline:none; background:#fff;
    }
    .add-entry-fields input:focus,
    .add-entry-fields select:focus,
    .add-entry-fields textarea:focus { border-color:#1a1a2e; }
    .add-entry-fields select {
      -webkit-appearance:none !important; appearance:none !important;
      background-image:url("data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxMiIgaGVpZ2h0PSI4IiB2aWV3Qm94PSIwIDAgMTIgOCI+PHBhdGggZD0iTTEgMWw1IDUgNS01IiBzdHJva2U9IiM2NjYiIHN0cm9rZS13aWR0aD0iMS41IiBmaWxsPSJub25lIiBzdHJva2UtbGluZWNhcD0icm91bmQiIHN0cm9rZS1saW5lam9pbj0icm91bmQiLz48L3N2Zz4=") !important;
      background-repeat:no-repeat; background-position:right .7rem center; padding-right:2rem;
    }
    .add-entry-fields textarea { resize:vertical; min-height:4.5rem; }
    /* Date input wrapper with calendar icon overlay */
    .date-wrap { position:relative; }
    .date-wrap input[type="date"] {
      -webkit-appearance:none; appearance:none;
      width:100%; box-sizing:border-box; background:#fff;
      padding-right:2.2rem; cursor:pointer;
    }
    .date-wrap input[type="date"]::-webkit-calendar-picker-indicator {
      position:absolute; right:0; top:0; bottom:0; width:2.2rem;
      opacity:0; cursor:pointer;
    }
    .date-wrap::after {
      content:''; position:absolute; right:.65rem; top:50%; transform:translateY(-50%);
      width:15px; height:15px; pointer-events:none;
      background-image:url("data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxNSIgaGVpZ2h0PSIxNSIgdmlld0JveD0iMCAwIDI0IDI0IiBmaWxsPSJub25lIiBzdHJva2U9IiM4ODgiIHN0cm9rZS13aWR0aD0iMiIgc3Ryb2tlLWxpbmVjYXA9InJvdW5kIiBzdHJva2UtbGluZWpvaW49InJvdW5kIj48cmVjdCB4PSIzIiB5PSI0IiB3aWR0aD0iMTgiIGhlaWdodD0iMTgiIHJ4PSIyIi8+PGxpbmUgeDE9IjE2IiB5MT0iMiIgeDI9IjE2IiB5Mj0iNiIvPjxsaW5lIHgxPSI4IiB5MT0iMiIgeDI9IjgiIHkyPSI2Ii8+PGxpbmUgeDE9IjMiIHkxPSIxMCIgeDI9IjIxIiB5Mj0iMTAiLz48L3N2Zz4=");
      background-repeat:no-repeat; background-size:contain;
    }
    /* Legacy rule kept for non-wrapped date inputs */
    .add-entry-fields input[type="date"] {
      -webkit-appearance:none; appearance:none;
      box-sizing:border-box;
      padding-top:0; padding-bottom:0;
      height:2.15rem;
    }
    .add-entry-row { display:grid; grid-template-columns:1fr 1fr; gap:.6rem; }
    /* Game label at top of dialog */
    .add-game-label {
      font-family:'DINBlack',sans-serif; font-size:.8rem;
      color:#1a1a2e; letter-spacing:.03em; padding:.4rem .75rem;
      background:#f0f0f8; border-radius:6px;
    }
    /* Pub/contact locked display */
    .add-locked-ctx {
      font-size:.78rem; color:#555; background:#f8f8f8;
      border-radius:6px; padding:.45rem .75rem; line-height:1.5;
    }
    /* Select + "+ New" row */
    .add-select-row { display:flex; gap:.4rem; align-items:stretch; }
    .add-select-row select { flex:1; }
    .add-new-btn {
      font-family:'DINBlack',sans-serif; font-size:.65rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:#e8e8f0; color:#1a1a2e; border:none;
      border-radius:6px; padding:0 .65rem; cursor:pointer;
      white-space:nowrap; transition:background .15s;
    }
    .add-new-btn:hover { background:#1a1a2e; color:#fff; }
    /* Searchable combobox (publisher / contact) */
    .combo-wrap { position:relative; }
    .combo-wrap input {
      width:100%; box-sizing:border-box;
      font-family:'DINRegular',sans-serif; font-size:.83rem;
      border:1px solid #ccc; border-radius:6px;
      padding:.42rem .7rem; color:#111; outline:none; background:#fff;
      transition:border-color .15s;
    }
    .combo-wrap input:focus { border-color:#1a1a2e; }
    .combo-wrap input:disabled { opacity:.5; background:#f4f4f4; cursor:default; }
    .combo-drop {
      display:none; position:absolute; top:calc(100% + 2px); left:0; right:0; z-index:9999;
      background:#fff; border:1px solid #ccc; border-radius:6px;
      max-height:160px; overflow-y:auto;
      box-shadow:0 4px 12px rgba(0,0,0,.13);
    }
    .combo-drop.open { display:block; }
    .combo-opt {
      padding:.4rem .7rem; font-family:'DINRegular',sans-serif; font-size:.83rem;
      cursor:pointer; color:#111;
      text-transform:none; letter-spacing:normal;
    }
    .combo-opt:hover, .combo-opt.active { background:#1a1a2e; color:#fff; }
    .combo-sep { height:1px; background:#e0dbd3; margin:.25rem .5rem; pointer-events:none; }
    .combo-comp-badge {
      float:right; pointer-events:none; line-height:0;
    }
    .combo-comp-badge img {
      width:20px; height:20px; border-radius:50%; vertical-align:middle;
      opacity:.75;
    }
    .combo-opt:hover .combo-comp-badge img, .combo-opt.active .combo-comp-badge img {
      opacity:1;
    }
    /* Show-all collapsed publishers button */
    .pub-show-all-btn {
      display:block; width:100%; background:none; border:none; border-top:1px solid #eee;
      padding:.45rem 1rem; cursor:pointer; text-align:center;
      font-family:'DINBlack',sans-serif; font-size:.65rem;
      text-transform:uppercase; letter-spacing:.06em; color:#aaa;
    }
    .pub-show-all-btn:hover { color:#555; }
    /* Sub-dialog (New Publisher / New Contact) */
    .add-new-overlay {
      display:none; position:fixed; inset:0;
      background:rgba(0,0,0,.55); z-index:1100;
      align-items:center; justify-content:center; padding:1rem;
    }
    .add-new-overlay.open { display:flex; }
    .add-new-dialog {
      background:#fff; border-radius:10px;
      padding:1.3rem 1.4rem; width:min(360px,92vw);
      box-shadow:0 8px 32px rgba(0,0,0,.28);
      display:flex; flex-direction:column; gap:.75rem;
    }
    .add-new-title {
      font-family:'DINBlack',sans-serif; font-size:.88rem; margin:0;
    }
    .add-entry-actions { display:flex; justify-content:flex-end; align-items:center; gap:.6rem; margin-top:.1rem; }
    .add-email-btn {
      font-family:'DINBlack',sans-serif; font-size:.7rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:none; color:#555; border:1px solid #ddd;
      border-radius:6px; padding:.42rem .9rem; cursor:pointer;
      margin-right:auto;
    }
    .add-email-btn:hover { background:#f0f4ff; color:#1a1a2e; border-color:#b0b8d0; }
    .add-cancel-btn {
      font-family:'DINBlack',sans-serif; font-size:.7rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:none; color:#999; border:1px solid #ddd;
      border-radius:6px; padding:.42rem .9rem; cursor:pointer;
    }
    .add-cancel-btn:hover { background:#f5f5f5; color:#333; }
    .add-submit-btn {
      font-family:'DINBlack',sans-serif; font-size:.72rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:#1a1a2e; color:#fff; border:none;
      border-radius:6px; padding:.45rem .9rem;
      cursor:pointer; transition:background .15s;
    }
    .add-submit-btn:hover:not(:disabled) { background:#2d2d50; }
    .add-submit-btn:disabled { opacity:.45; cursor:default; }

    /* ── Entry row clickable ────────────────────────── */
    .entry-row { cursor:pointer; }
    .entry-row:hover { background:#f5f6fa; }
    .entry-notes a { color:inherit; text-decoration:underline; text-underline-offset:2px; }

    /* ── Notes dialog ────────────────────────────────── */
    .notes-overlay {
      display:none; position:fixed; inset:0;
      background:rgba(0,0,0,.45); z-index:1000;
      align-items:center; justify-content:center;
      padding:1rem;
    }
    .notes-overlay.open { display:flex; }
    .notes-dialog {
      background:#fff; border-radius:10px;
      padding:1.4rem 1.5rem; width:min(580px,94vw);
      max-height:82vh; overflow-y:auto;
      box-shadow:0 8px 32px rgba(0,0,0,.22);
      display:flex; flex-direction:column; gap:.75rem;
    }
    .notes-dialog-meta {
      font-family:'DINBlack',sans-serif; font-size:.7rem;
      color:#aaa; text-transform:uppercase; letter-spacing:.05em;
      border-bottom:1px solid #f0f0f0; padding-bottom:.6rem;
    }
    .notes-field-row {
      display:grid; grid-template-columns:1fr 1fr 1fr; gap:.65rem;
    }
    .notes-field-label {
      display:flex; flex-direction:column; gap:.28rem;
      font-family:'DINBlack',sans-serif; font-size:.62rem;
      text-transform:uppercase; letter-spacing:.05em; color:#999;
    }
    .notes-field-input {
      font-family:'DINRegular',sans-serif; font-size:.82rem; color:#222;
      border:1px solid #ddd; border-radius:6px; padding:.38rem .55rem;
      outline:none; width:100%; min-width:0; box-sizing:border-box; background:#fff;
      transition:border-color .15s;
      -webkit-appearance:none; appearance:none;
    }
    .notes-field-input:focus { border-color:#1a1a2e; }
    /* Re-apply native arrow for <select> elements only */
    select.notes-field-input { -webkit-appearance:auto; appearance:auto; }
    /* Combobox inside notes-field-label — match bare input sizing */
    .notes-field-label .combo-wrap { width:100%; }
    .notes-field-label .combo-wrap input { font-size:.82rem; padding:.38rem .55rem; border-color:#ddd; }
    .notes-edit-area {
      width:100%; min-height:12rem; font-family:'DINRegular',sans-serif;
      font-size:.88rem; line-height:1.7; color:#222;
      border:1px solid #ddd; border-radius:6px;
      padding:.5rem .65rem; resize:vertical; outline:none;
      box-sizing:border-box; transition:border-color .15s;
    }
    .notes-edit-area:focus { border-color:#1a1a2e; }
    .notes-dialog-actions {
      display:flex; gap:.5rem; align-items:center; justify-content:flex-end;
      border-top:1px solid #f0f0f0; padding-top:.6rem; margin-top:.1rem;
    }
    .notes-delete-btn {
      font-family:'DINBlack',sans-serif; font-size:.7rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:none; color:#dc2626; border:1px solid rgba(220,38,38,.35);
      border-radius:6px; padding:.42rem .9rem; cursor:pointer;
      margin-right:auto; transition:background .15s, color .15s;
    }
    .notes-delete-btn:hover:not(:disabled) { background:#dc2626; color:#fff; }
    .notes-delete-btn:disabled { opacity:.4; cursor:default; }
    .notes-delete-confirm { margin-right:0; }
    .notes-confirm-msg {
      font-family:'DINRegular',sans-serif; font-size:.78rem;
      color:#dc2626; flex:1;
    }
    .notes-update-btn {
      font-family:'DINBlack',sans-serif; font-size:.7rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:#1a1a2e; color:#fff; border:none;
      border-radius:6px; padding:.42rem .9rem; cursor:pointer;
      transition:background .15s;
    }
    .notes-update-btn:hover:not(:disabled) { background:#2d2d50; }
    .notes-update-btn:disabled { opacity:.4; cursor:default; }
    .notes-close {
      font-family:'DINBlack',sans-serif; font-size:.7rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:none; color:#999; border:1px solid #ddd;
      border-radius:6px; padding:.42rem .9rem; cursor:pointer;
    }
    .notes-close:hover { background:#f5f5f5; color:#333; }
    .notes-close:disabled { opacity:.4; cursor:default; }

    /* ── Sync dialog ─────────────────────────────────── */
    .sync-overlay {
      display:none; position:fixed; inset:0;
      background:rgba(0,0,0,.45); z-index:1000;
      align-items:center; justify-content:center;
    }
    .sync-overlay.open { display:flex; }
    .sync-dialog {
      background:#fff; border-radius:10px;
      padding:1.4rem; width:min(480px,92vw);
      box-shadow:0 8px 32px rgba(0,0,0,.22);
      display:flex; flex-direction:column; gap:.75rem;
    }
    .sync-dialog h2 {
      font-family:'DINBlack',sans-serif; font-size:.95rem; margin:0;
    }
    .sync-log {
      background:#0f172a; border-radius:6px;
      padding:.75rem 1rem; min-height:6rem; max-height:14rem;
      overflow-y:auto; font-family:monospace; font-size:.75rem;
      line-height:1.6; color:#94a3b8;
    }
    .sync-log-line { display:block; }
    .sync-log-line.ok    { color:#4ade80; }
    .sync-log-line.skip  { color:#94a3b8; }
    .sync-log-line.error { color:#f87171; }
    .sync-log-line.info  { color:#60a5fa; }
    .sync-dialog-actions {
      display:flex; align-items:center; justify-content:flex-end; gap:.5rem;
    }
    .sync-update-btn {
      font-family:'DINBlack',sans-serif; font-size:.72rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:#16a34a; color:#fff; border:none;
      border-radius:6px; padding:.42rem .9rem;
      cursor:pointer; transition:background .15s;
    }
    .sync-update-btn:hover:not(:disabled) { background:#15803d; }
    .sync-update-btn:disabled { opacity:.45; cursor:default; }
    .sync-done-btn {
      font-family:'DINBlack',sans-serif; font-size:.72rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:#1a1a2e; color:#fff; border:none;
      border-radius:6px; padding:.45rem .9rem;
      cursor:pointer; align-self:flex-end;
      transition:background .15s;
    }
    .sync-done-btn:hover { background:#2d2d50; }
    .sync-done-btn:disabled { opacity:.45; cursor:default; }

    /* ── Release notes dialog ────────────────────────── */
    .rn-dialog {
      background:#fff; border-radius:10px;
      padding:1.4rem; width:min(520px,92vw);
      box-shadow:0 8px 32px rgba(0,0,0,.22);
      display:flex; flex-direction:column; gap:0;
      max-height:80vh; overflow:hidden;
    }
    .rn-dialog h2 {
      font-family:'DINBlack',sans-serif; font-size:.95rem; margin:0 0 1rem;
    }
    .rn-body { overflow-y:auto; flex:1; display:flex; flex-direction:column; gap:1.1rem; }
    .rn-release { display:flex; flex-direction:column; gap:.35rem; }
    .rn-version {
      font-family:'DINBlack',sans-serif; font-size:.72rem;
      text-transform:uppercase; letter-spacing:.07em;
      color:#1a1a2e; border-bottom:1px solid #e8e8f0;
      padding-bottom:.3rem; margin-bottom:.1rem;
    }
    .rn-feature {
      font-size:.8rem; color:#444; line-height:1.45;
      display:flex; gap:.5rem; align-items:baseline;
    }
    .rn-feature::before { content:'·'; color:#1a1a2e; font-weight:700; flex-shrink:0; }
    .rn-dialog-actions { display:flex; justify-content:flex-end; padding-top:.9rem; }

    /* ── Game edit dialog ────────────────────────────── */
    .game-edit-overlay {
      display:none; position:fixed; inset:0;
      background:rgba(0,0,0,.45); z-index:1000;
      align-items:center; justify-content:center; padding:1rem;
      touch-action:none;
    }
    .game-edit-overlay.open { display:flex; }
    .game-edit-dialog {
      background:#fff; border-radius:10px;
      padding:1.4rem 1.5rem; width:min(580px,94vw);
      max-height:90vh; overflow-y:auto;
      -webkit-overflow-scrolling:touch; overscroll-behavior:contain;
      touch-action:pan-y;
      box-shadow:0 8px 32px rgba(0,0,0,.22);
      display:flex; flex-direction:column; gap:.65rem;
    }
    .game-edit-heading {
      font-family:'DINBlack',sans-serif; font-size:.85rem;
      color:#1a1a2e; letter-spacing:.03em;
      padding-bottom:.55rem; border-bottom:1px solid #f0f0f0;
    }
    .ge-section {
      font-family:'DINBlack',sans-serif; font-size:.62rem;
      text-transform:uppercase; letter-spacing:.06em; color:#bbb;
      margin-top:.2rem;
    }
    .ge-row { display:grid; grid-template-columns:1fr 1fr; gap:.6rem; }
    /* Profile: the account's name, email and picture at the top (changed in Account) */
    .pf-acct { display:flex; align-items:center; gap:.7rem; padding:.6rem .7rem; border:1px solid #e3e8ee; border-radius:10px; background:#f7f8fa; }
    .pf-acct-pic { flex:none; width:44px; height:44px; border-radius:50%; background:#1a1a2e center/cover no-repeat; color:#fff; display:flex; align-items:center; justify-content:center; font-family:'DINBlack',sans-serif; font-size:1.1rem; }
    .pf-acct-who { flex:1; min-width:0; display:flex; flex-direction:column; }
    .pf-acct-who b { font-family:'DINBlack',sans-serif; font-weight:normal; font-size:.9rem; color:#1a1a2e; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .pf-acct-who small { font-size:.75rem; color:#888; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .pf-acct-btn { flex:none; font-family:'DINBlack',sans-serif; font-size:.64rem; text-transform:uppercase; letter-spacing:.07em; border:1.5px solid #1a1a2e; color:#1a1a2e; background:#fff; border-radius:6px; padding:.35rem .65rem; cursor:pointer; }
    .pf-acct-btn:hover { background:#1a1a2e; color:#fff; }
    .pf-acct-note { font-size:.74rem; color:#888; line-height:1.45; margin:0; }
    .fld-hint { display:block; margin-top:.25rem; font-family:'DINRegular',sans-serif; font-size:.72rem; font-weight:normal; text-transform:none; letter-spacing:0; color:#8a94a0; line-height:1.4; }
    .ge-label {
      display:flex; flex-direction:column; gap:.28rem;
      font-family:'DINBlack',sans-serif; font-size:.62rem;
      text-transform:uppercase; letter-spacing:.05em; color:#999;
    }
    .ge-input {
      font-family:'DINRegular',sans-serif; font-size:.82rem; color:#222;
      border:1px solid #ddd; border-radius:6px; padding:.38rem .55rem;
      outline:none; width:100%; box-sizing:border-box; background:#fff;
      transition:border-color .15s;
    }
    .ge-input:focus { border-color:#1a1a2e; }
    /* URL field with upload button */
    .ge-url-wrap {
      display:flex; align-items:stretch; gap:0;
      border:1px solid #ddd; border-radius:6px; overflow:hidden;
      transition:border-color .15s; background:#fff;
    }
    .ge-url-wrap:focus-within { border-color:#1a1a2e; }
    .ge-url-wrap .ge-input {
      border:none; border-radius:0; flex:1; min-width:0;
    }
    .ge-url-wrap .ge-input:focus { border-color:transparent; }
    .ge-upload-btn {
      flex:0 0 auto; background:none; border:none; border-left:1px solid #eee;
      padding:0 .5rem; cursor:pointer; color:#aaa; display:flex;
      align-items:center; transition:color .15s, background .15s;
    }
    .ge-upload-btn:hover { color:#c8860a; background:#fdf6e8; }
    .ge-upload-btn svg { display:block; }
    input[type="date"].ge-input {
      -webkit-appearance:none; appearance:none;
      line-height:1.4; min-height:2.1rem;
    }
    /* Designer comboboxes inside the game-edit dialog match .ge-input sizing */
    .ge-label .combo-wrap input {
      font-size:.82rem; color:#222; border-color:#ddd; padding:.38rem .55rem;
    }
    .ge-label .combo-wrap input:focus { border-color:#1a1a2e; }
    .ge-actions {
      display:flex; gap:.5rem; align-items:center; justify-content:flex-end;
      border-top:1px solid #f0f0f0; padding-top:.6rem; margin-top:.1rem;
    }
    .ge-save-btn {
      font-family:'DINBlack',sans-serif; font-size:.7rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:#1a1a2e; color:#fff; border:none;
      border-radius:6px; padding:.42rem .9rem; cursor:pointer;
      transition:background .15s;
    }
    .ge-save-btn:hover:not(:disabled) { background:#2d2d50; }
    .ge-save-btn:disabled { opacity:.4; cursor:default; }
    .ge-cancel-btn {
      font-family:'DINBlack',sans-serif; font-size:.7rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:none; color:#999; border:1px solid #ddd;
      border-radius:6px; padding:.42rem .9rem; cursor:pointer;
    }
    .ge-cancel-btn:hover { background:#f5f5f5; color:#333; }
    .ge-delete-btn {
      font-family:'DINBlack',sans-serif; font-size:.7rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:none; color:#c0392b; border:1px solid #e8b4b8;
      border-radius:6px; padding:.42rem .9rem; cursor:pointer;
      margin-right:auto; transition:background .15s,color .15s;
    }
    .ge-delete-btn:hover { background:#fdf2f2; }
    .ge-delete-btn:disabled { opacity:.4; cursor:default; }

    /* ── Copyable error dialog ───────────────────────── */
    .err-overlay {
      display:none; position:fixed; inset:0;
      background:rgba(0,0,0,.45); z-index:5000;
      align-items:center; justify-content:center; padding:1rem;
    }
    .err-overlay.open { display:flex; }

    /* ── Enable Notes dialog ─────────────────────────────── */
    .en-game-name {
      font-family:'DINBlack',sans-serif; font-size:1rem; margin:0 0 .25rem;
    }
    .en-label {
      font-size:.75rem; font-weight:600; text-transform:uppercase;
      letter-spacing:.04em; color:#888; margin:.6rem 0 .3rem;
    }
    .en-link-row {
      display:flex; gap:.5rem; align-items:center;
    }
    .en-link-row input {
      flex:1; font-family:monospace; font-size:.72rem;
      color:#444; background:#f5f4f1; border:1.5px solid #ddd;
      border-radius:6px; padding:.42rem .7rem; outline:none;
    }
    .en-share-btn {
      font-family:'DINBlack',sans-serif; font-size:.72rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:#1a1a2e; color:#fff; border:none;
      border-radius:6px; padding:.45rem .9rem;
      cursor:pointer; white-space:nowrap; transition:background .15s;
    }
    .en-share-btn:hover { background:#2d2d50; }

    /* ── Scroll-bleed prevention ─────────────────────────────────────────────────
       Make every overlay the scroll container so touches on the dialog or its
       backdrop never reach the list behind. The body is locked completely while
       any overlay is open.
    ────────────────────────────────────────────────────────────────────────────── */
    .di-overlay, .add-entry-overlay, .add-new-overlay, .notes-overlay,
    .sync-overlay, .game-edit-overlay, .err-overlay, #enableNotesOverlay, #reloadLogOverlay {
      overflow-y: auto;
      overscroll-behavior: contain;
    }
    body:has(.di-overlay.open, .add-entry-overlay.open, .add-new-overlay.open,
             .notes-overlay.open, .sync-overlay.open, .game-edit-overlay.open,
             .err-overlay.open, #enableNotesOverlay.open, .comp-info-overlay.open,
             #reloadLogOverlay.open, #collabAuthOverlay.open) {
      overflow: hidden;
    }
    .err-dialog {
      background:#fff; border-radius:10px;
      padding:1.4rem 1.5rem; width:min(540px,94vw);
      box-shadow:0 8px 32px rgba(0,0,0,.22);
      display:flex; flex-direction:column; gap:.75rem;
    }
    .err-heading {
      font-family:'DINBlack',sans-serif; font-size:.9rem;
      text-transform:uppercase; letter-spacing:.05em; color:#c0392b;
    }
    .err-body {
      font-family:monospace; font-size:.78rem; line-height:1.5;
      background:#fafafa; border:1px solid #e0e0e0; border-radius:6px;
      padding:.75rem; white-space:pre-wrap; word-break:break-all;
      user-select:text; -webkit-user-select:text;
      max-height:260px; overflow-y:auto; cursor:text;
    }
    .err-actions {
      display:flex; justify-content:flex-end; gap:.5rem; align-items:center;
    }
    .err-copy-btn {
      font-family:'DINBlack',sans-serif; font-size:.68rem;
      text-transform:uppercase; letter-spacing:.05em;
      background:#f0f0f0; color:#444; border:none; border-radius:6px;
      padding:.38rem .8rem; cursor:pointer; transition:background .15s;
    }
    .err-copy-btn:hover { background:#e0e0e0; }

    /* ── PitchBoard brand ───────────────────────────────────── */
    /* Used in the top-bar h1 on the dark (#1a1a2e) background  */
    .pb-pitch { color: #ef4444; }  /* the logo's red P   */
    .pb-board { color: #16a34a; }  /* the logo's green b */

    /* ── View Page publish dialog (inherits sync-* styles) ─ */
    #vpOverlay { z-index:5000; }

    /* ── VP Edit panel ──────────────────────────────────── */
    #vpEditPanel {
      display:none; overflow:hidden; max-height:0;
      transition:max-height .38s ease;
    }
    .vp-edit-inner {
      display:flex; flex-direction:column; gap:.65rem;
      padding-top:.75rem;
      border-top:1px solid #e8e5e0; margin-top:.25rem;
    }
    .vp-edit-section {
      font-family:'DINBlack',sans-serif; font-size:.67rem;
      text-transform:uppercase; letter-spacing:.07em;
      color:#aaa; margin-top:.3rem;
    }
    .vp-edit-row   { display:grid; grid-template-columns:1fr 1fr; gap:.5rem; }
    .vp-edit-row-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:.5rem; }
    .vp-edit-list  { display:flex; flex-direction:column; gap:.35rem; }
    .vpe-video-row { display:grid; grid-template-columns:1fr .6fr; gap:.5rem; }
    .vpe-add-btn {
      align-self:flex-start; background:none; border:1px dashed #c8860a;
      color:#c8860a; border-radius:5px; padding:.2rem .65rem;
      font-size:.72rem; cursor:pointer; font-family:'DINRegular',sans-serif;
      transition:background .12s;
    }
    .vpe-add-btn:hover { background:rgba(200,134,10,.08); }
    /* wider + capped height when edit panel is open */
    #vpOverlay.editing .sync-dialog {
      width:min(580px,95vw); max-height:90vh;
      display:flex; flex-direction:column; overflow:hidden;
      transition:width .28s ease;
    }
    /* scroll body fills remaining space and scrolls; edit panel inside expands */
    #vpScrollBody { display:flex; flex-direction:column; gap:.75rem; }
    #vpOverlay.editing #vpScrollBody {
      flex:1; min-height:0; overflow-y:auto;
    }
    /* edit action bar: flex sibling pinned below the scrollable panel */
    #vpEditActions {
      border-top:1px solid #e8e5e0; padding-top:.55rem; flex-shrink:0;
    }
    #vpOverlay.editing .sync-dialog-actions { display:none; }

    /* ── VP summary panel ────────────────────────────────── */
    .vp-summary {
      background:#f7f8fa; border-radius:6px;
      padding:.85rem 1rem;
      display:flex; flex-direction:column; gap:.55rem;
    }
    .vp-sum-name {
      font-family:'DINBlack',sans-serif;
      font-size:1.05rem; color:#1a1a2e; line-height:1.2;
    }
    .vp-sum-row {
      display:flex; gap:.5rem; align-items:baseline;
      font-size:.82rem; color:#333;
    }
    .vp-sum-label {
      font-family:'DINBlack',sans-serif;
      font-size:.65rem; text-transform:uppercase; letter-spacing:.05em;
      color:#999; flex-shrink:0; width:78px;
    }
    .vp-sum-row--wrap {
      align-items:flex-start; flex-wrap:wrap;
    }
    .vp-sum-row--wrap .vp-sum-label { padding-top:.15rem; }
    .vp-sum-desc {
      font-size:.8rem; color:#555; line-height:1.5;
      display:-webkit-box; -webkit-line-clamp:4; -webkit-box-orient:vertical;
      overflow:hidden; flex:1; min-width:0;
    }
    .vp-sum-counts {
      display:flex; gap:.45rem; flex-wrap:wrap; margin-top:.1rem;
    }
    .vp-sum-count {
      background:#e8e8f0; border-radius:4px;
      padding:.15rem .45rem;
      font-size:.73rem; color:#1a1a2e;
      font-family:'DINBlack',sans-serif;
    }
    .vp-sum-note {
      font-size:.78rem; color:#aaa; font-style:italic;
    }
    #vpLogPanel { margin-top:.25rem; }

    /* ── In-app view page overlay ───────────────────────── */
    #viewerOverlay {
      display:none; position:fixed; inset:0; z-index:6000;
      flex-direction:column; background:#fff;
    }
    #viewerOverlay.open { display:flex; }
    #viewerBar {
      display:flex; align-items:center; gap:.75rem;
      background:#1a1a2e; padding:.5rem .85rem;
      flex-shrink:0;
    }
    #viewerTitle {
      font-family:'DINBlack',sans-serif; font-size:.8rem;
      text-transform:uppercase; letter-spacing:.06em;
      color:#A8C8F0; flex:1; overflow:hidden;
      white-space:nowrap; text-overflow:ellipsis;
    }
    #viewerCloseBtn {
      background:none; border:none; cursor:pointer;
      color:#fff; font-size:1.3rem; line-height:1;
      padding:.1rem .25rem; opacity:.75;
      transition:opacity .15s;
    }
    #viewerCloseBtn:hover { opacity:1; }
    #viewerFrame {
      flex:1; border:none; width:100%; display:block;
    }
      .pb-plan-dlg { background:#fff; border-radius:14px; box-shadow:0 20px 60px rgba(0,0,0,.25); padding:1.5rem 1.6rem 1.3rem; width:min(420px,94vw); text-align:center; }
    .pb-plan-title { display:flex; align-items:center; justify-content:center; gap:.5rem; font-family:'DINBlack',sans-serif; font-size:1.1rem; color:#1a2744; margin-bottom:.45rem; }
    .pb-plan-title img { width:28px; height:28px; border-radius:7px; }
    .pb-plan-current { width:fit-content; margin:0 auto .8rem; font-family:'DINRegular',sans-serif; font-size:.8rem; color:#555; background:#f1f4f8; border-radius:999px; padding:.22rem .8rem; }
    .pb-plan-current:empty { display:none; }
    .pb-plan-current b { font-family:'DINBlack',sans-serif; color:#333; } .pb-plan-current span { color:#888; }
    .pb-plan-current.paid { background:#edf7ed; } .pb-plan-current.paid b { color:#2e7d32; }
    .pb-plan-text { font-family:'DINRegular',sans-serif; font-size:.85rem; color:#555; line-height:1.65; margin:0 0 .9rem; }
    .pb-plan-text strong:first-child { font-size:1.02rem; color:#222; }
    .pb-plan-status { font-size:.8rem; color:#888; margin-bottom:.7rem; }
    .pb-plan-status:empty { display:none; }
    .pb-plan-btns { display:flex; gap:.6rem; justify-content:center; }
    .pb-plan-later, .pb-plan-go { font-family:'DINBlack',sans-serif; font-size:.72rem; letter-spacing:.06em; text-transform:uppercase; border-radius:6px; padding:.5rem 1.1rem; cursor:pointer; }
    .pb-plan-later { background:#fff; color:#888; border:1.5px solid #d0d8e0; }
    .pb-plan-go { background:#f5a623; color:#fff; border:none; }
    .pb-plan-go:disabled { opacity:.6; cursor:default; }
</style>
<link rel="stylesheet" href="css/gameboard-ui.css?v=6" />
</head>
<body class="gb-app gb-page gb-pitch">

<!-- Top bar -->
<div class="top-bar">
  <div class="top-bar-inner">
    <div class="top-bar-left">
      <img class="top-bar-icon" src="images/pitchboard_icon_180.png" alt="PitchBoard" title="PitchBoard" onclick="window.location.href=APP_BASE+'pitchboard'">
      <div class="top-bar-name">
        <h1 onclick="window.location.href=APP_BASE+'pitchboard'"><span class="pb-pitch">Pitch</span><span class="pb-board">Board</span></h1>
        <p class="sub" id="subTitle">Loading…</p>
        <p class="sub version-tag" id="versionTag" style="display:none"></p>
      </div>
    </div>
    <div class="top-tab-btns">
      <button class="top-tab" id="btnDashboard"              onclick="setView('dashboard')">Overview</button>
      <button class="top-tab active" id="btnGame"      onclick="setView('game')">Games</button>
      <button class="top-tab" id="btnPublisher"               onclick="setView('publisher')">Publishers</button>
    </div>
    <div class="account-menu-wrap">
      <button class="top-btn top-menu-btn" id="accountBtn" onclick="toggleAccountMenu()" title="Menu">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
          <circle cx="12" cy="7.5" r="4.5"/>
          <path d="M3.5 21c0-4.14 3.81-7.5 8.5-7.5s8.5 3.36 8.5 7.5"/>
        </svg>
      </button>
      <div class="account-menu" id="accountMenu">
        <button class="account-menu-item" onclick="accountMenuProfile()">Profile</button>
        <button class="account-menu-item" onclick="closeAccountMenu();openPbSettings()">Settings</button>
        <button class="account-menu-item" onclick="accountMenuFetch()">Fetch</button>
        <button class="account-menu-item" onclick="accountMenuImport()">Import</button>
        <button class="account-menu-item" onclick="accountMenuSlideshow()">Slideshow</button>
        <button class="account-menu-item" onclick="accountMenuRelease()">Releases</button>
        <button class="account-menu-item" onclick="accountMenuFeedback()">Feedback</button>
        <button class="account-menu-item" onclick="accountMenuHelp()">Help</button>
        <button class="account-menu-item" onclick="closeAccountMenu();GBFeedback.open('PitchBoard')">Feedback</button>
        <hr class="account-menu-divider" />
        <button class="account-menu-item" id="pbDonateBtn" onclick="closeAccountMenu();pbStartDonation()" style="color:#e2557a">Donate</button>
        <button class="account-menu-item" id="pbUpgradeBtn" onclick="closeAccountMenu();openPbUpgradeDialog()" style="color:#f5a623">Subscribe</button>
        <hr class="account-menu-divider" />
        <button class="account-menu-item" id="accountMenuAuthBtn" onclick="closeAccountMenu();_menuAuthAction()">Sign In</button>
        <?php require_once __DIR__ . '/../../push/gbVersion.php'; echo gbVersionHtml('pitchboard'); ?>
      </div>
    </div>
  </div>
</div>

<!-- Edit-entry dialog -->
<div class="notes-overlay" id="notesOverlay" onclick="if(event.target===this){var d=this.querySelector('.notes-dialog');if(hasDialogData(d))shakeDialog(d);else closeNotesDialog();}">
  <div class="notes-dialog">
    <div class="notes-dialog-meta" id="notesDialogMeta"></div>
    <div class="notes-field-row">
      <label class="notes-field-label">Date
        <input type="date" id="editDate" class="notes-field-input" />
      </label>
      <label class="notes-field-label">Status
        <div class="combo-wrap">
          <input type="text" id="editStatus" class="notes-field-input" placeholder="Status…" autocomplete="off" />
          <div class="combo-drop" id="editStatusDrop"></div>
        </div>
      </label>
      <label class="notes-field-label">Contact
        <select id="editContact" class="notes-field-input">
          <option value="">— unknown —</option>
        </select>
      </label>
    </div>
    <label class="notes-field-label" style="margin-top:.45rem">Event
      <input type="text" id="editEvent" class="notes-field-input" placeholder="e.g. GenCon 2025" />
    </label>
    <label class="notes-field-label" style="margin-top:.45rem">Notes
      <textarea id="notesEditArea" class="notes-edit-area"></textarea>
    </label>
    <div class="notes-dialog-actions" id="notesActions">
      <button class="notes-delete-btn" id="notesDeleteBtn" onclick="confirmDeleteEntry()">Delete</button>
      <button class="notes-close" onclick="closeNotesDialog()">Close</button>
      <button class="notes-update-btn" id="notesUpdateBtn" onclick="submitNotesUpdate()">Update</button>
    </div>
    <div class="notes-dialog-actions notes-confirm-actions" id="notesConfirmActions" style="display:none">
      <span class="notes-confirm-msg">Delete this pitch? This cannot be undone.</span>
      <button class="notes-close" onclick="cancelDeleteEntry()">Cancel</button>
      <button class="notes-delete-btn notes-delete-confirm" id="notesDeleteConfirmBtn" onclick="submitDeleteEntry()">Delete</button>
    </div>
  </div>
</div>

<!-- Designer info dialog -->
<div class="di-overlay" id="diOverlay" onclick="if(event.target===this){var d=this.querySelector('.di-dialog');if(hasDialogData(d))shakeDialog(d);else closeDiDialog();}">
  <div class="di-dialog">
    <p class="di-not-found" id="diNotFound" style="display:none">Not in People list — fields will be created on save.</p>
    <div class="notes-field-row">
      <label class="notes-field-label" style="grid-column:1/-1">Name
        <input type="text" id="diTitle" class="notes-field-input" placeholder="Full name" />
      </label>
    </div>
    <div class="notes-field-row" style="grid-template-columns:1fr 1fr">
      <label class="notes-field-label">Email
        <input type="email" id="diEmail" class="notes-field-input" placeholder="email@example.com" />
      </label>
      <label class="notes-field-label">Company
        <div class="combo-wrap">
          <input type="text" id="diCompany" placeholder="Publisher / Studio" autocomplete="off" />
          <div class="combo-drop" id="diCompanyDrop"></div>
        </div>
      </label>
    </div>
    <label class="notes-field-label">Role
      <input type="text" id="diRole" class="notes-field-input" placeholder="e.g. Designer, Inventor Relations " />
    </label>
    <label class="notes-field-label">Notes
      <textarea id="diNotes" class="notes-edit-area" style="min-height:4rem"></textarea>
    </label>
    <div class="notes-dialog-actions">
      <span id="diStatus" style="flex:1;font-family:'DINRegular',sans-serif;font-size:.78rem;color:#e57"></span>
      <button class="notes-close" onclick="closeDiDialog()">Close</button>
      <button class="notes-update-btn" id="diUpdateBtn" onclick="submitDiUpdate()">Update</button>
    </div>
  </div>
</div>

<!-- Compendium publisher info dialog (read-only) -->
<div class="comp-info-overlay" id="compInfoOverlay" onclick="if(event.target===this)closeCompendiumInfoDialog()">
  <div class="comp-info-dialog">
    <div class="comp-info-brand">
      <div class="comp-info-brand-text">
        <span class="comp-info-brand-title">The Compendium</span>
        <span class="comp-info-brand-by">by Cardboard Edison</span>
      </div>
      <button class="comp-info-close" onclick="closeCompendiumInfoDialog()">&#x2715;</button>
    </div>
    <div class="comp-info-scrollbody">
      <div class="comp-info-pub-hdr">
        <img id="compInfoLogo" class="comp-info-pub-logo" src="" alt="" style="display:none" />
        <div class="comp-info-name" id="compInfoName"></div>
      </div>
      <div id="compInfoBody"></div>
    </div>
  </div>
</div>

<!-- Copyable error dialog -->
<div class="err-overlay" id="errOverlay" onclick="if(event.target===this)closeErrDialog()">
  <div class="err-dialog">
    <div class="err-heading">Error</div>
    <div class="err-body" id="errBody" tabindex="0"></div>
    <div class="err-actions">
      <button class="err-copy-btn" onclick="copyErrText()">Copy</button>
      <button class="ge-cancel-btn" onclick="closeErrDialog()">Close</button>
    </div>
  </div>
</div>

<!-- Reload log dialog -->
<div class="sync-overlay" id="reloadLogOverlay">
  <div class="sync-dialog" onclick="event.stopPropagation()">
    <h2>Reloading from Google Sheets</h2>
    <div class="sync-log" id="reloadLog"></div>
    <div class="sync-dialog-actions">
      <button class="ge-cancel-btn" id="reloadLogCloseBtn" onclick="closeReloadLogDialog()" disabled>Close</button>
    </div>
  </div>
</div>

<!-- Collab sign-in overlay -->
<!-- PitchBoard plans -->
<div class="overlay" id="pbUpgradeOverlay" onclick="if(event.target===this)closePbUpgradeDialog()">
  <div class="pb-plan-dlg" onclick="event.stopPropagation()">
    <div class="pb-plan-title"><img src="images/pitchboard_icon_180.png" alt="">PitchBoard plans</div>
    <div class="pb-plan-current" id="pbUpgradeCurrent"></div>
    <p class="pb-plan-text">
      <strong>PitchBoard Pro — $1.99/month</strong><br>
      Pro unlocks premium features as we build them — and keeps PitchBoard going.<br><br>
      <strong>Support development and get early access to everything new.</strong>
    </p>
    <div class="pb-plan-status" id="pbUpgradeSubStatus"></div>
    <div id="pbUpgradeActKey" style="margin:-.2rem 0 .8rem"></div>
    <div class="pb-plan-btns">
      <button class="pb-plan-later" onclick="closePbUpgradeDialog()">Maybe Later</button>
      <button class="pb-plan-go" id="pbUpgradeSubBtn" onclick="startPbUpgradeCheckout()">Subscribe</button>
    </div>
  </div>
</div>

<div class="overlay" id="collabAuthOverlay" onclick="if(event.target===this)forceCloseCollabAuthDialog()">
  <div class="auth-dialog" onclick="event.stopPropagation()"
       onkeydown="if((event.metaKey||event.ctrlKey)&&event.key==='Enter'){event.preventDefault();_collabAuthCmdEnter();}">

    <!-- Panel 1: Sign-in form -->
    <div id="collabAuthForm">
      <h2>Sign In / Create Profile</h2>
      <div class="auth-notice" id="collabAuthConfirmNotice" style="display:none">
        No account found for <strong id="collabAuthConfirmEmail"></strong>. Create one?
      </div>
      <div class="auth-field-group">
        <label>Email</label>
        <input class="auth-field-input" id="collabAuthEmail" type="email" placeholder="you@example.com" autocomplete="email" />
      </div>
      <div class="auth-field-group">
        <label>Password</label>
        <input class="auth-field-input" id="collabAuthPass" type="password" placeholder="Password" autocomplete="current-password" />
      </div>
      <label class="auth-remember">
        <input type="checkbox" id="collabAuthRemember" /> Remember me
      </label>
      <div class="auth-err" id="collabAuthErr"></div>
      <div class="auth-dlg-actions">
        <button class="auth-btn-cancel" onclick="forceCloseCollabAuthDialog()">Cancel</button>
        <button class="auth-btn-primary" id="collabAuthSignInBtn" onclick="submitCollabAuth(false)">Sign In</button>
        <button class="auth-btn-primary" id="collabAuthCreateBtn" style="display:none" onclick="submitCollabAuth(true)">Create Profile</button>
      </div>
    </div>

    <!-- Panel 2: Bio edit form -->
    <div id="collabBioForm" style="display:none">
      <h2 id="collabBioTitle">Your Profile</h2>
      <div class="auth-status-row">
        <div class="auth-avatar-edit">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
        </div>
        <div class="auth-identity">
          <div class="auth-name" id="collabBioDispName"></div>
          <div class="auth-email" id="collabBioDispEmail"></div>
        </div>
      </div>
      <div class="auth-field-group">
        <label>Name <span style="color:#aaa;font-size:.6rem;font-weight:400">(optional)</span></label>
        <input class="auth-field-input" id="collabBioName" type="text" placeholder="Your name" />
      </div>
      <div class="auth-field-group">
        <label>Email</label>
        <input class="auth-field-input" id="collabBioEmail" type="email" autocomplete="email" />
      </div>
      <div class="auth-field-group">
        <label>Discord handle <span style="color:#aaa;font-size:.6rem;font-weight:400">(optional)</span></label>
        <input class="auth-field-input" id="collabBioDiscord" type="text" placeholder="@handle" />
      </div>
      <div class="auth-field-group">
        <label>Location <span style="color:#aaa;font-size:.6rem;font-weight:400">(optional)</span></label>
        <input class="auth-field-input" id="collabBioLocation" type="text" placeholder="City, Country" />
      </div>
      <div class="auth-field-group">
        <label>About <span style="color:#aaa;font-size:.6rem;font-weight:400">(optional)</span></label>
        <textarea class="auth-field-input auth-ge-textarea" id="collabBioDesc" placeholder="A short bio…"></textarea>
      </div>
      <div class="auth-err" id="collabBioErr"></div>
      <div class="auth-dlg-actions">
        <button class="auth-btn-cancel" onclick="forceCloseCollabAuthDialog()">Cancel</button>
        <button class="auth-btn-cancel" id="collabBioSkipBtn" style="display:none" onclick="_collabBioSkip()">Skip</button>
        <button class="auth-btn-primary" id="collabBioSaveBtn" onclick="submitCollabBioEdit()">Save</button>
      </div>
    </div>

  </div>
</div>

<!-- Shelf confirmation dialog -->
<div class="shelf-overlay" id="shelfOverlay" onclick="if(event.target===this)closeShelfDialog()">
  <div class="shelf-dialog">
    <div class="shelf-game-name" id="shelfGameNameEl"></div>
    <p class="shelf-msg">Shelf this game? Shelved games are hidden from the board.</p>
    <div class="shelf-actions">
      <button class="ge-cancel-btn" onclick="closeShelfDialog()">Cancel</button>
      <button class="shelf-confirm-btn" onclick="doShelfGame()">Shelf</button>
    </div>
  </div>
</div>

<!-- In-app view page overlay -->
<div id="viewerOverlay">
  <div id="viewerBar">
    <span id="viewerTitle">View Page</span>
    <button id="viewerCloseBtn" onclick="closeViewer()" title="Back to dashboard">&#x2715;</button>
  </div>
  <iframe id="viewerFrame" src="about:blank" allowfullscreen></iframe>
</div>

<!-- View Page dialog -->
<div class="sync-overlay" id="vpOverlay">
  <div class="sync-dialog">
    <h2 id="vpDialogTitle">View Page</h2>
    <!-- Scroll body: everything between title and action bar scrolls when editing -->
    <div id="vpScrollBody">
      <!-- Summary panel — shown first -->
      <div id="vpSummaryPanel">
        <div class="vp-summary" id="vpSummary"></div>
      </div>
      <!-- Log panel — shown during/after sync -->
      <div id="vpLogPanel" style="display:none">
        <div class="sync-log" id="vpLog"></div>
      </div>
      <!-- Edit panel — expands in place when EDIT is clicked -->
      <div id="vpEditPanel">
      <div class="vp-edit-inner">
        <div class="vp-edit-section">Images &amp; IDs</div>
        <label class="ge-label">Product Image<div class="ge-url-wrap"><input type="url" id="vpeProductImage" class="ge-input" placeholder="https://…" /><button type="button" class="ge-upload-btn" title="Upload file" onclick="_vpeUploadToInput(document.getElementById('vpeProductImage'))"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg></button></div></label>
        <label class="ge-label">BGG Game ID<input type="text" id="vpeBggId" class="ge-input" placeholder="e.g. 123456" /></label>

        <div class="vp-edit-section">Images</div>
        <div id="vpeImages" class="vp-edit-list"></div>

        <div class="vp-edit-section">Players &amp; Time</div>
        <div class="vp-edit-row">
          <label class="ge-label">Min Players<input type="text" id="vpeMinPlayers" class="ge-input" /></label>
          <label class="ge-label">Max Players<input type="text" id="vpeMaxPlayers" class="ge-input" /></label>
        </div>
        <div class="vp-edit-row">
          <label class="ge-label">Min Playtime<input type="text" id="vpeMinPlaytime" class="ge-input" /></label>
          <label class="ge-label">Max Playtime<input type="text" id="vpeMaxPlaytime" class="ge-input" /></label>
        </div>

        <div class="vp-edit-section">Commerce</div>
        <div class="vp-edit-row-3">
          <label class="ge-label">Price<input type="text" id="vpePrice" class="ge-input" /></label>
          <label class="ge-label">Stock<input type="text" id="vpeStock" class="ge-input" /></label>
          <label class="ge-label">Weight<input type="text" id="vpeWeight" class="ge-input" /></label>
        </div>

        <div class="vp-edit-section">Designers</div>
        <div id="vpeDesigners" class="vp-edit-list"></div>

        <div class="vp-edit-section">Purchase Links</div>
        <div id="vpeBuyUrls" class="vp-edit-list"></div>

        <div class="vp-edit-section">Reviews</div>
        <div id="vpeReviews" class="vp-edit-list"></div>

        <div class="vp-edit-section">Videos</div>
        <div id="vpeVideos" class="vp-edit-list"></div>

        <div class="vp-edit-section">Components</div>
        <label class="ge-label"><textarea id="vpeComponents" class="ge-input" rows="4" placeholder="e.g.&#10;1 Game Board&#10;110 Cards&#10;6 Player Tokens&#10;1 Sand Timer&#10;2 Dice" style="resize:vertical;min-height:4rem;line-height:1.55"></textarea></label>

        <div class="vp-edit-section">Pitch</div>
        <label class="ge-label">Pitch Image<div class="ge-url-wrap"><input type="url" id="vpePitchImage" class="ge-input" placeholder="https://…" /><button type="button" class="ge-upload-btn" title="Upload file" onclick="_vpeUploadToInput(document.getElementById('vpePitchImage'))"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg></button></div></label>
        <label class="ge-label">Pitch Description<textarea id="vpePitchDesc" class="ge-input" rows="3" style="resize:vertical;min-height:3.5rem;line-height:1.45"></textarea></label>

        <div class="vp-edit-section">Features</div>
        <div id="vpeFeatures" class="vp-edit-list"></div>

        <div class="vp-edit-section">How to Play</div>
        <label class="ge-label">Step 1<input type="text" id="vpeStep1" class="ge-input" /></label>
        <label class="ge-label">Step 2<input type="text" id="vpeStep2" class="ge-input" /></label>
        <label class="ge-label">Step 3<input type="text" id="vpeStep3" class="ge-input" /></label>
      </div>
    </div><!-- /#vpEditPanel -->
    </div><!-- /#vpScrollBody -->
    <!-- Edit actions: fixed at dialog bottom, shown only while editing -->
    <div id="vpEditActions" class="vp-edit-actions" style="display:none">
      <button class="ge-cancel-btn" onclick="vpCloseEdit()">Cancel</button>
      <button class="ge-save-btn" id="vpeSaveBtn" onclick="vpSaveEdit()">Save</button>
    </div>
    <div class="sync-dialog-actions">
      <button class="sync-update-btn" id="vpSyncBtn"   style="margin-right:auto" onclick="vpDoSync()">Fetch</button>
      <!-- vpAddSheetBtn kept hidden in DOM; referenced by vpAddSheet() for state management -->
      <button id="vpAddSheetBtn" style="display:none" onclick="vpAddSheet()"></button>
      <button class="notes-close"   id="vpDoneBtn"     onclick="closeVpDialog()">Close</button>
      <button class="sync-update-btn" id="vpEditBtn"   onclick="vpOpenEdit()" style="display:none">Edit</button>
      <button class="sync-done-btn" id="vpViewPageBtn" onclick="vpOpenViewPage()">View Page</button>
    </div>
  </div>
</div>

<!-- Notes viewer dialog -->
<div class="sync-overlay" id="nbNotesOverlay" onclick="if(event.target===this)closeNbNotesDialog()">
  <div class="sync-dialog" style="max-height:80vh;display:flex;flex-direction:column;overflow:hidden;">
    <h2 id="nbNotesTitle">Notes</h2>
    <div id="nbNotesList" style="flex:1;min-height:0;overflow-y:auto;display:flex;flex-direction:column;gap:.6rem;padding:.1rem 0 .35rem;"></div>
    <div class="sync-dialog-actions">
      <button class="sync-update-btn" id="nbNotesFetchBtn" style="margin-right:auto" onclick="nbFetchNotes(this)">Fetch</button>
      <button class="en-share-btn" id="nbNotesShareBtn" onclick="
        var btn=this, link=btn.dataset.link;
        navigator.clipboard.writeText(link).then(function(){
          btn.textContent='Copied!'; btn.style.background='#16a34a';
          setTimeout(function(){ btn.textContent='Share'; btn.style.background=''; }, 2000);
        }).catch(function(){ window.open(link,'_blank'); });
      ">Share</button>
      <button class="notes-close" onclick="closeNbNotesDialog()">Close</button>
    </div>
  </div>
</div>

<!-- Game edit dialog -->
<div class="game-edit-overlay" id="gameEditOverlay" onclick="if(event.target===this){var d=this.querySelector('.game-edit-dialog');if(hasDialogData(d))shakeDialog(d);else closeGameEditDialog();}">
  <div class="game-edit-dialog">
    <div class="game-edit-heading" id="gameEditHeading">Edit Game</div>
    <label class="ge-label">Game Name
      <input type="text" id="geGameName" class="ge-input" />
    </label>
    <label class="ge-label">Tagline
      <input type="text" id="geTagline" class="ge-input" placeholder="Short subtitle or tagline…" />
    </label>
    <label class="ge-label">Description
      <textarea id="geDescription" class="ge-input" rows="3" placeholder="Short game description…" style="resize:vertical;min-height:4rem;line-height:1.4"></textarea>
    </label>
    <div class="ge-section">Designers</div>
    <div class="ge-row">
      <label class="ge-label">Designer 1
        <div class="combo-wrap">
          <input type="text" id="geDesigner1" placeholder="Search or enter name…" autocomplete="off" />
          <div class="combo-drop" id="geDesigner1Drop"></div>
        </div>
      </label>
      <label class="ge-label">Designer 2
        <div class="combo-wrap">
          <input type="text" id="geDesigner2" placeholder="Search or enter name…" autocomplete="off" />
          <div class="combo-drop" id="geDesigner2Drop"></div>
        </div>
      </label>
    </div>
    <div class="ge-row">
      <label class="ge-label">Designer 3
        <div class="combo-wrap">
          <input type="text" id="geDesigner3" placeholder="Search or enter name…" autocomplete="off" />
          <div class="combo-drop" id="geDesigner3Drop"></div>
        </div>
      </label>
      <label class="ge-label">Designer 4
        <div class="combo-wrap">
          <input type="text" id="geDesigner4" placeholder="Search or enter name…" autocomplete="off" />
          <div class="combo-drop" id="geDesigner4Drop"></div>
        </div>
      </label>
    </div>
    <div class="ge-section">Details</div>
    <div class="ge-row">
      <label class="ge-label">Status
        <div class="combo-wrap">
          <input type="text" id="geStatus" placeholder="e.g. Pitching, Signed…" autocomplete="off" />
          <div class="combo-drop" id="geStatusDrop"></div>
        </div>
      </label>
      <label class="ge-label">Date Started<input type="date" id="geDateStarted" class="ge-input" /></label>
    </div>
    <div class="ge-row">
      <label class="ge-label">Date Signed<input type="date" id="geDateSigned" class="ge-input" /></label>
      <label class="ge-label">Date Published<input type="date" id="geDatePublished" class="ge-input" /></label>
    </div>
    <div class="ge-section">Links</div>
    <div class="ge-row">
      <label class="ge-label">Rules<div class="ge-url-wrap"><input type="url" id="geRules" class="ge-input" placeholder="https://…" /><button type="button" class="ge-upload-btn" title="Upload file" onclick="geUploadClick('geRules')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg></button></div></label>
      <label class="ge-label">Play<div class="ge-url-wrap"><input type="url" id="gePlay" class="ge-input" placeholder="https://…" /><button type="button" class="ge-upload-btn" title="Upload file" onclick="geUploadClick('gePlay')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg></button></div></label>
    </div>
    <div class="ge-row">
      <label class="ge-label">Print<div class="ge-url-wrap"><input type="url" id="gePrint" class="ge-input" placeholder="https://…" /><button type="button" class="ge-upload-btn" title="Upload file" onclick="geUploadClick('gePrint')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg></button></div></label>
      <label class="ge-label">Sellsheet<div class="ge-url-wrap"><input type="url" id="geSellsheet" class="ge-input" placeholder="https://…" /><button type="button" class="ge-upload-btn" title="Upload file" onclick="geUploadClick('geSellsheet')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg></button></div></label>
    </div>
    <div class="ge-row">
      <label class="ge-label">BGG / View<div class="ge-url-wrap"><input type="url" id="geView" class="ge-input" placeholder="https://…" /><button type="button" class="ge-upload-btn" title="Upload file" onclick="geUploadClick('geView')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg></button></div></label>
      <label class="ge-label">Video<div class="ge-url-wrap"><input type="url" id="geVideo" class="ge-input" placeholder="https://…" /><button type="button" class="ge-upload-btn" title="Upload file" onclick="geUploadClick('geVideo')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg></button></div></label>
    </div>
    <div class="ge-row">
      <label class="ge-label" style="grid-column:1/-1">Image<div class="ge-url-wrap"><input type="url" id="geImage" class="ge-input" placeholder="https://…" /><button type="button" class="ge-upload-btn" title="Upload file" onclick="geUploadClick('geImage')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg></button></div></label>
    </div>
    <div class="ge-actions" id="geActions">
      <button class="ge-delete-btn" id="geDeleteBtn" onclick="confirmGameDelete()">Delete</button>
      <button class="ge-cancel-btn" onclick="closeGameEditDialog()">Cancel</button>
      <button class="ge-save-btn" id="geSaveBtn" onclick="submitGameEdit()">Save</button>
    </div>
    <div class="ge-actions" id="geConfirmActions" style="display:none">
      <span class="notes-confirm-msg">Delete this game? This cannot be undone.</span>
      <button class="ge-cancel-btn" onclick="cancelGameDelete()">Cancel</button>
      <button class="ge-delete-btn notes-delete-confirm" id="geDeleteConfirmBtn" onclick="submitGameDelete()">Delete</button>
    </div>
    <div class="ge-actions" id="geRenameActions" style="display:none">
      <span class="notes-confirm-msg">Renaming will update all pitch records and sheet tabs. Continue?</span>
      <button class="ge-cancel-btn" onclick="cancelGameRename()">Cancel</button>
      <button class="ge-save-btn" id="geRenameConfirmBtn" onclick="_gePendingRename && _gePendingRename()">Save</button>
    </div>
  </div>
</div>

<!-- Add Entry dialog -->
<div class="add-entry-overlay" id="addEntryOverlay" onclick="if(event.target===this){var d=this.querySelector('.add-entry-dialog');if(hasDialogData(d))shakeDialog(d);else closeAddDialog();}">
  <div class="add-entry-dialog">
    <h2 class="add-entry-title" id="addEntryTitle">Add Entry</h2>
    <div class="add-game-label" id="addGameLabel"></div>
    <div class="add-entry-fields">
      <!-- Game picker — shown when no game is pre-set (e.g. New Pitch from publisher) -->
      <div id="addGameSection" style="display:none">
        <label>Game
          <div class="combo-wrap">
            <input type="text" id="addGameInput" placeholder="Search or choose game…" autocomplete="off" />
            <div class="combo-drop" id="gameComboDrop"></div>
          </div>
        </label>
      </div>
      <!-- Dropdowns shown when launched from game header -->
      <div id="addPubContactSection">
        <label>Publisher
          <div class="combo-wrap">
            <input type="text" id="addPublisherInput" placeholder="Search or enter publisher…" autocomplete="off" />
            <div class="combo-drop" id="pubComboDrop"></div>
          </div>
        </label>
        <label style="margin-top:.5rem">Contact
          <div class="combo-wrap">
            <input type="text" id="addContactInput" placeholder="Optional contact…" autocomplete="off" />
            <div class="combo-drop" id="contactComboDrop"></div>
          </div>
        </label>
      </div>
      <!-- Read-only display when launched from a contact's Add button -->
      <div id="addLockedSection" class="add-locked-ctx" style="display:none"></div>
      <div class="add-entry-row" style="margin-top:.5rem">
        <label>Date
          <div class="date-wrap">
            <input type="date" id="addDate" />
          </div>
        </label>
        <label>Status
          <select id="addStatus">
            <option value="Planned">Planned</option>
            <option value="Pitched">Pitched</option>
            <option value="Interested">Interested</option>
            <option value="Passed">Passed</option>
            <option value="Gone Cold">Gone Cold</option>
            <option value="Returned">Returned</option>
            <option value="Signed">Signed</option>
            <option value="Published">Published</option>
          </select>
        </label>
      </div>
      <label>Event
        <input type="text" id="addEvent" placeholder="e.g. Gen Con, PaxU, ..." />
      </label>
      <label>Notes
        <textarea id="addNotes" placeholder="Optional notes…"></textarea>
      </label>
    </div>
    <div class="add-entry-actions">
      <button class="add-cancel-btn" onclick="closeAddDialog()">Cancel</button>
      <button class="add-submit-btn" id="addSubmitBtn" onclick="submitAddEntry()">Add</button>
    </div>
  </div>
</div>

<!-- New Publisher / New Contact sub-dialog -->
<div class="add-new-overlay" id="addNewOverlay" onclick="if(event.target===this){var d=this.querySelector('.add-new-dialog');if(hasDialogData(d))shakeDialog(d);else closeAddNew();}">
  <div class="add-new-dialog">
    <h3 class="add-new-title" id="addNewTitle">New Publisher</h3>
    <div class="add-entry-fields" id="addNewFields"></div>
    <div class="add-entry-actions">
      <button class="add-cancel-btn" onclick="closeAddNew()">Cancel</button>
      <button class="add-submit-btn" id="addNewSubmitBtn" onclick="submitAddNew()">Add</button>
    </div>
  </div>
</div>


<!-- Profile dialog -->
<div class="sync-overlay" id="profileOverlay" onclick="if(event.target===this)closeProfileDialog()">
  <div class="sync-dialog" style="width:min(400px,94vw)" onclick="event.stopPropagation()">
    <h2>Profile</h2>
    <div style="display:flex;flex-direction:column;gap:.65rem;margin:.25rem 0 .5rem">
      <!-- Name, email and picture: from the GameBoard account (Account in the menu), the same in every app -->
      <div class="pf-acct">
        <span class="pf-acct-pic" id="profileAcctPic"></span>
        <div class="pf-acct-who"><b id="profileAcctName"></b><small id="profileAcctEmail"></small></div>
        <button type="button" class="pf-acct-btn" onclick="forceCloseProfileDialog();if(window.GBAccount)GBAccount.openAccount()">Edit in Account</button>
      </div>
      <p class="pf-acct-note">Your name, email and picture come from your GameBoard account — the same in every app. Below: what PitchBoard keeps about you for this sheet.</p>
      <input type="hidden" id="profileName" /><input type="hidden" id="profileEmail" />
      <label class="ge-label">Phone<input type="tel"   id="profilePhone" class="ge-input" placeholder="+1 555 000 0000" /><span class="fld-hint">In the signature of the pitch emails PitchBoard writes for you, and in the top bar.</span></label>
    </div>
    <div class="sync-log" id="profileLog" style="display:none"></div>
    <div class="sync-dialog-actions" style="margin-top:1.2rem">
      <button class="notes-close" id="profileCancelBtn" onclick="forceCloseProfileDialog()">Cancel</button>
      <button class="sync-update-btn" id="profileSaveBtn" onclick="submitProfile()">Save</button>
    </div>
  </div>
</div>

<!-- Settings: PitchBoard's own settings for this sheet (not about you) -->
<div class="sync-overlay" id="pbSettingsOverlay" onclick="if(event.target===this)closePbSettings()">
  <div class="sync-dialog" style="width:min(400px,94vw)" onclick="event.stopPropagation()">
    <h2>Settings</h2>
    <div style="display:flex;flex-direction:column;gap:.65rem;margin:.25rem 0 .5rem">
      <label class="ge-label">Compendium Code
        <div style="position:relative">
          <input type="text" id="profileCompendiumCode" class="ge-input" placeholder="Your Compendium access code" style="width:100%;padding-right:2.4rem;box-sizing:border-box" />
          <?php if ($_ce_logo_src): ?><img src="<?= $_ce_logo_src ?>" alt="Cardboard Edison" id="compCodeLogo" style="position:absolute;right:.45rem;top:50%;transform:translateY(-50%);height:22px;width:22px;border-radius:50%;pointer-events:none" /><?php endif; ?>
        </div>
      </label>
      <p class="pf-acct-note">Your Cardboard Edison Compendium code turns on Compendium publisher info in Publishers.</p>
    </div>
    <div class="sync-log" id="pbSetLog" style="display:none"></div>
    <div class="sync-dialog-actions" style="margin-top:1.2rem">
      <button class="notes-close" onclick="forceClosePbSettings()">Cancel</button>
      <button class="sync-update-btn" id="pbSetSaveBtn" onclick="submitProfile()">Save</button>
    </div>
  </div>
</div>

<!-- Import dialog -->
<div class="sync-overlay" id="importOverlay">
  <div class="sync-dialog import-dialog">
    <h2>Import Pitches</h2>
    <div class="import-body" id="importDialogBody"></div>
    <div class="sync-log" id="importLog" style="display:none"></div>
    <div class="sync-dialog-actions">
      <button class="notes-close" id="importCancelBtn" onclick="closeImportDialog()">Cancel</button>
      <button class="sync-update-btn" id="importConfirmBtn" onclick="confirmImport()">Import</button>
    </div>
  </div>
</div>

<!-- Share URL dialog -->
<div class="sync-overlay" id="shareUrlOverlay">
  <div class="sync-dialog" style="width:min(480px,94vw)">
    <h2>Share</h2>

    <p style="color:#888;font-size:.78rem;margin:.1rem 0 .35rem;font-weight:600;text-transform:uppercase;letter-spacing:.04em">Collaborate With Others</p>
    <p style="color:#888;font-size:.78rem;margin:.1rem 0 .5rem">Always current. Anyone with this link can view pitches, add new entries, and edit existing rows — no account needed. They cannot edit game information.</p>
    <div id="shareViewGenSection" style="margin-bottom:1rem">
      <button class="sync-update-btn" id="shareViewGenBtn" onclick="generatePitchViewLink()" style="width:100%;padding:.55rem 1rem;font-size:.8rem">Generate Link</button>
    </div>
    <div id="shareViewUrlSection" style="display:none;margin-bottom:1rem">
      <div style="display:flex;gap:.5rem;align-items:center">
        <input type="text" id="shareViewUrlInput" class="ge-input" readonly style="flex:1;font-size:.72rem;font-family:monospace" />
        <button class="sync-update-btn" id="shareViewUrlCopyBtn" onclick="copyShareViewUrl()">Copy</button>
      </div>
    </div>

    <hr style="border:none;border-top:1px solid #2a3240;margin:.25rem 0 .9rem" />

    <p style="color:#888;font-size:.78rem;margin:.1rem 0 .35rem;font-weight:600;text-transform:uppercase;letter-spacing:.04em">Show Your Game</p>
    <p style="color:#888;font-size:.78rem;margin:.1rem 0 .5rem">Public link to this game's view page. Anyone with this link can view it — no account needed.</p>
    <div id="shareGamePageGenSection" style="margin-bottom:1rem">
      <button class="sync-update-btn" id="shareGamePageGenBtn" onclick="generateGamePageLink()" style="width:100%;padding:.55rem 1rem;font-size:.8rem">Generate Link</button>
    </div>
    <div id="shareGamePageUrlSection" style="display:none;margin-bottom:1rem">
      <div style="display:flex;gap:.5rem;align-items:center">
        <input type="text" id="shareGamePageInput" class="ge-input" readonly style="flex:1;font-size:.72rem;font-family:monospace" />
        <button class="sync-update-btn" id="shareGamePageCopyBtn" onclick="copyGamePageUrl()">Copy</button>
      </div>
    </div>

    <div class="sync-dialog-actions" style="margin-top:.75rem">
      <button class="notes-close" onclick="closeShareUrlDialog()">Close</button>
    </div>
  </div>
</div>

<!-- Import URL dialog -->
<div class="sync-overlay" id="importUrlOverlay">
  <div class="sync-dialog" style="width:min(480px,94vw)">
    <h2>Import from Link</h2>
    <label class="ge-label" style="display:block;margin:.1rem 0 .65rem">Paste a share link
      <input type="url" id="importUrlInput" class="ge-input" placeholder="https://…" />
    </label>
    <div class="sync-log" id="importUrlLog" style="display:none;margin-bottom:.5rem"></div>
    <div class="sync-dialog-actions">
      <button class="notes-close" onclick="closeImportUrlDialog()">Cancel</button>
      <button class="sync-update-btn" id="importUrlLoadBtn" onclick="loadImportUrl()">Load</button>
    </div>
  </div>
</div>

<!-- Enable Notes dialog -->
<div class="sync-overlay" id="enableNotesOverlay" onclick="if(event.target===this)closeEnableNotesDialog()">
  <div class="sync-dialog" style="width:min(440px,94vw)">
    <h2 id="enGameName" style="font-size:.9rem;margin-bottom:.1rem">Enable Notes</h2>
    <div class="sync-log" id="enLog" style="min-height:5rem"></div>
    <div id="enShareSection" style="display:none;margin-top:.65rem">
      <p class="en-label">Feedback form link</p>
      <div class="en-link-row">
        <input type="text" id="enLinkInput" readonly />
        <button class="en-share-btn" id="enShareBtn" onclick="copyNotesLink()">Share</button>
      </div>
    </div>
    <div class="sync-dialog-actions" style="margin-top:.85rem">
      <button class="notes-close" onclick="closeEnableNotesDialog()">Close</button>
    </div>
  </div>
</div>

<!-- Release notes dialog -->
<div class="sync-overlay" id="rnOverlay" onclick="if(event.target===this)closeRnDialog()">
  <div class="rn-dialog">
    <h2>Release Notes</h2>
    <div class="rn-body" id="rnBody"></div>
    <div class="rn-dialog-actions">
      <button class="notes-close" onclick="closeRnDialog()">Close</button>
    </div>
  </div>
</div>

<!-- Fetch dialog -->
<div class="sync-overlay" id="syncOverlay">
  <div class="sync-dialog">
    <h2 id="syncDialogTitle">Fetching…</h2>
    <p id="syncDialogSub" style="color:#888;font-size:.78rem;margin:.1rem 0 .4rem">Fetch data from your spreadsheet</p>
    <div class="sync-log" id="syncLog"></div>
    <div class="sync-dialog-actions">
      <button class="notes-close" id="syncDoneBtn" disabled onclick="closeSyncDialog()">Close</button>
    </div>
  </div>
</div>

<div class="summary-bar" id="summaryBar"></div>
<div class="comp-filter-bar" id="compFilterBar" style="display:none"></div>
<div class="search-bar" id="searchBar">
  <div class="search-wrap" id="searchWrap">
    <input type="text" id="searchInput" placeholder="Search games, publishers, contacts…" oninput="applySearch()" />
    <button class="search-clear" id="searchClear" onclick="clearSearch()" title="Clear">✕</button>
  </div>
  <div class="sort-toggle">
    <button id="btnSortDate"  class="active" onclick="setSort('date')">Date ↓</button>
    <button id="btnSortAlpha"            onclick="setSort('alpha')">A–Z</button>
  </div>
  <button class="new-game-btn" onclick="openNewGameDialog()">+ Game</button>
</div>
<div class="content" id="content"><div class="empty">Loading…</div></div>

<!-- Footer: copyright, and room at the bottom of the page -->
<footer class="zs-footer">© <?= date('Y') ?> ZapSheets. All rights reserved.<span class="sep">·</span><a href="pitchboard/features" target="_blank" rel="noopener">PitchBoard</a><span class="sep">·</span><a href="pitchboard/help" target="_blank" rel="noopener">Help</a></footer>

<script>
// ── Routing ───────────────────────────────────────────
function getSheetId() {
  var parts = window.location.pathname.split('/').filter(Boolean);
  var idx = parts.indexOf('sheets');
  if (idx >= 0 && parts[idx+1]) return parts[idx+1];
  var di = Math.max(parts.lastIndexOf('pitchboard'), parts.lastIndexOf('dashboard'));
  if (di > 0) return parts[di-1];
  var m = window.location.search.match(/[?&]id=([^&]+)/);
  return m ? m[1] : '';
}
var sheet_Id = getSheetId();
var APP_BASE = document.querySelector('base').getAttribute('href');
// Links people share (game pages, sell sheets) point to mygameboard.app — the home of the board game apps —
// whichever domain this page was opened on; anywhere else (local development) they stay on this server
var LINK_BASE = /(^|\.)(zapsheets\.com|mygameboard\.app)$/.test(location.hostname) ? 'https://mygameboard.app/' : location.origin + APP_BASE;
var BASE     = APP_BASE + 'sheets/' + sheet_Id + '/';
var NOTEBOARD_HASHES    = <?= json_encode($_nb_hashes,    JSON_UNESCAPED_UNICODE) ?>; // game name → 12-char hash
var NOTEBOARD_HAS_NOTES = <?= json_encode(array_fill_keys(array_keys($_nb_has_notes), true), JSON_UNESCAPED_UNICODE) ?>; // safe_name → true
var GAME_PAGE_TOKENS    = <?= json_encode($_gp_tokens, JSON_UNESCAPED_UNICODE) ?>;     // game name → 24-char token
var COMPENDIUM_PUBS     = <?= json_encode($_compendium_pubs_map, JSON_UNESCAPED_UNICODE) ?>; // lowercase name → publisher data
var CE_LOGO_SRC         = <?= json_encode($_ce_logo_src) ?>;  // Cardboard Edison logo URL
var COMPENDIUM_CODES    = <?= json_encode(array_values($_compendium_codes), JSON_UNESCAPED_UNICODE) ?>; // valid access codes
var PAGE_VIEW_STATS     = <?= json_encode($_pv_stats, JSON_UNESCAPED_UNICODE) ?>;                      // page-view analytics
var SHEET_STORAGE       = { bytes: <?= (int)$_sheet_bytes ?>, files: <?= (int)$_sheet_file_count ?> }; // cached file storage

// ── State ─────────────────────────────────────────────
var currentView     = 'game';
var currentSort     = 'date';   // 'date' | 'alpha'
var sortDir         = { date: -1, alpha: 1 };  // -1=desc(newest/Z-A), 1=asc(oldest/A-Z)
var allPitches      = [];
var filteredPitches = [];
var searchQuery     = '';
var activeFilters   = {};   // keys: 'signed', 'published'
var activeCompFilters = {}; // keys: 'accepting', 'cat:card games', etc.
var _compFilterOpen = false;
var peopleIndex     = {};   // "Name|Company" → email
var peopleData      = {};   // Name → full person record {Name, Email, Company, Role, Notes}
var gamesIndex      = {};   // Game name → {Designers, …}
var totalGameCount  = 0;
var totalPubCount   = 0;
var myName           = '';
var myPhone          = '';
var myEmail          = '';
var myCompendiumCode = '';
function _validCompCode() {
  if (!myCompendiumCode) return false;
  // If no codes are published, any non-empty code is accepted (backward compat)
  if (!COMPENDIUM_CODES.length) return true;
  return COMPENDIUM_CODES.indexOf(myCompendiumCode) !== -1;
}

// ── Helpers ───────────────────────────────────────────
function statusClass(s) {
  s = (s||'').toLowerCase();
  if (s==='signed')     return 'signed';
  if (s==='interested') return 'interested';
  if (s==='passed')     return 'passed';
  if (s==='gone cold')  return 'gone-cold';
  if (s==='planned')    return 'planned';
  return 'pitched';
}

// A game is signed if games.json has a Date Signed or Status=Signed, or any pitch entry has Status=Signed —
// UNLESS any publisher's latest status is Returned (game came back to the designer).
function isGameSigned(gameName, allEntries) {
  var entries = allEntries || [];
  // Per-publisher check: if any publisher's most recent status-bearing entry is Returned, not signed
  var byPub = {};
  entries.forEach(function(e) {
    var pub = (e.Publisher || '(Unknown)').trim();
    if (!byPub[pub]) byPub[pub] = [];
    byPub[pub].push(e);
  });
  var anyReturned = Object.keys(byPub).some(function(pub) {
    var pe = byPub[pub].filter(function(e){ return (e.Status||'').trim(); });
    if (!pe.length) return false;
    var latest = pe.slice().sort(function(a,b){ return new Date(b.Date)-new Date(a.Date); })[0];
    return (latest.Status||'').toLowerCase() === 'returned';
  });
  if (anyReturned) return false;
  var info = gamesIndex[gameName] || {};
  if ((info['Date Signed'] || '').trim()) return true;
  if ((info['Status'] || '').toLowerCase() === 'signed') return true;
  return entries.some(function(e) {
    return (e.Status || '').toLowerCase() === 'signed' ||
           (e['Date Signed'] || '').trim();
  });
}

// A game is published if games.json has a Date Published or Status=Published, or any pitch entry has Status=Published.
// The authoritative Status field in gamesIndex (set by the Kanban) takes precedence over historical pitch entries.
function isGamePublished(gameName, allEntries) {
  var info = gamesIndex[gameName] || {};
  var gameStatus = (info['Status'] || '').toLowerCase();
  // If the game is explicitly in a non-published state, historical entries cannot override it.
  if (gameStatus === 'signed' || gameStatus === 'pitching' || gameStatus === 'design' || gameStatus === 'shelved') return false;
  if ((info['Date Published'] || '').trim()) return true;
  if (gameStatus === 'published') return true;
  return (allEntries || []).some(function(e) {
    return (e.Status || '').toLowerCase() === 'published';
  });
}

function latestEntry(entries) {
  // Sort by date descending; if dates are equal the entry that appears later in
  // the sheet (higher original index) is considered the more recent one.
  return entries.slice().sort(function(a, b) {
    var diff = new Date(b.Date) - new Date(a.Date);
    if (diff !== 0) return diff;
    // Preserve sheet order as tiebreaker: later row wins (higher _idx beats lower)
    return (b._idx || 0) - (a._idx || 0);
  })[0] || {};
}

// Like latestEntry, but for status/badge/filter purposes: if the pair has any
// non-Planned entry (i.e. actual pitching has occurred), Planned entries are
// excluded so the real status is returned instead.
function effectiveLatestEntry(entries) {
  var active = entries.filter(function(e){ return (e.Status||'').toLowerCase() !== 'planned'; });
  return latestEntry(active.length ? active : entries);
}

function ageTag(entries) {
  // If the most recent communication ended in anything other than Pitched/Interested,
  // there is nothing to follow up on — suppress the age pill.
  var overall = latestEntry(entries);
  var ls = (overall.Status||'').toLowerCase();
  if (ls !== 'pitched' && ls !== 'interested') return '';
  // Find most recent Interested entry for age calculation
  var ints = entries.filter(function(e){ return (e.Status||'').toLowerCase()==='interested'; });
  if (!ints.length) return '';
  var latest = latestEntry(ints);
  if (!latest.Date) return '';
  var d = new Date(latest.Date), now = new Date();
  var months = (now.getFullYear()-d.getFullYear())*12 + (now.getMonth()-d.getMonth());
  if (months >= 6) return '<span class="badge badge-age-6mo">6mo+</span>';
  if (months >= 3) return '<span class="badge badge-age-3mo">3mo+</span>';
  return '';
}

// Age tag for game header: checks each non-passed publisher independently;
// shows 3mo+ and/or 6mo+ if any publisher falls into that bracket
function gameAgeTag(pubMap) {
  var now = new Date();
  var has3mo = false, has6mo = false;
  Object.keys(pubMap).forEach(function(p) {
    var pubEntries = [];
    Object.keys(pubMap[p]).forEach(function(c){
      pubMap[p][c].forEach(function(e){ pubEntries.push(e); });
    });
    if (!pubEntries.length) return;
    var latest = latestEntry(pubEntries);
    var ls = (latest.Status||'').toLowerCase();
    if (ls !== 'pitched' && ls !== 'interested') return;
    if (!latest.Date) return;
    var months = (now.getFullYear() - new Date(latest.Date).getFullYear()) * 12
               + (now.getMonth()    - new Date(latest.Date).getMonth());
    if (months >= 6) has6mo = true;
    else if (months >= 3) has3mo = true;
  });
  if (has6mo) return '<span class="badge badge-age-6mo">6mo+</span>';
  if (has3mo) return '<span class="badge badge-age-3mo">3mo+</span>';
  return '';
}

function escHtml(s) {
  return (s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// Convert a Google Sheets date value to m/d/yyyy string.
// Sheets stores dates as serial integers (days since Dec 30, 1899, with a phantom
// Feb 29 1900 bug meaning serials >60 are off by 1 vs. the JS epoch offset).
// If the value is already a string date, return it unchanged.
function normalizeSheetDate(val) {
  if (!val && val !== 0) return '';
  var s = String(val).trim();
  if (!s) return '';
  var n = Number(s);
  if (isNaN(n) || s.indexOf('/') !== -1 || s.indexOf('-') !== -1) return s; // already formatted
  // Serial → JS Date: serial 25569 = Jan 1, 1970 (accounting for the 1900 leap bug for n>60)
  var d = new Date((n - 25569) * 86400000);
  return (d.getUTCMonth()+1) + '/' + d.getUTCDate() + '/' + d.getUTCFullYear();
}

// Convert [title, url], [label](url), and bare https:// links to <a> tags.
// stopProp=true adds onclick="event.stopPropagation()" so clicks on links inside
// a clickable parent (e.g. the notes span) don't also trigger the parent handler.
function renderLinks(text, stopProp) {
  if (!text) return '';
  var extra = stopProp ? ' onclick="event.stopPropagation()"' : '';
  var pattern = /\[([^\],]+),\s*(https?:\/\/[^\]]+)\]|\[([^\]]*)\]\((https?:\/\/[^)]+)\)|https?:\/\/\S+/g;
  var out = '', last = 0, m;
  while ((m = pattern.exec(text)) !== null) {
    out += escHtml(text.slice(last, m.index));
    var label, url;
    if (m[1] !== undefined) {
      label = m[1].trim();
      url   = m[2].trim();
    } else if (m[3] !== undefined) {
      label = m[3];
      url   = m[4];
    } else {
      var raw = m[0].replace(/[.,;:!?)'\"]+$/, '');
      label = raw; url = raw;
    }
    out += '<a href="' + escHtml(url) + '" target="_blank" rel="noopener"' + extra + '>'
         + escHtml(label) + '</a>';
    last = m.index + m[0].length;
  }
  out += escHtml(text.slice(last));
  return out;
}

function fmtMonYr(d) {
  if (!d || isNaN(d.getTime())) return '';
  return d.toLocaleDateString('en-US', { month:'short', year:'numeric' });
}

function gameStatusDateStr(gameName, isPublished, isSigned) {
  var info = gamesIndex[gameName] || {};
  var raw = isPublished ? (info['Date Published'] || '').trim()
          : isSigned    ? (info['Date Signed']    || '').trim()
          : '';
  if (!raw) return '';
  var dt = new Date(raw);
  return isNaN(dt.getTime()) ? '' : fmtMonYr(dt);
}

// ── Build summary bar ─────────────────────────────────
function buildSummary(pitches) {
  // Build game→publisher→entries map for pair-level counting
  var gameEntryMap = {}, gamePubMap = {}, pubSet = {};
  pitches.forEach(function(r) {
    var g = r.Game || '(Unknown)';
    var p = r.Publisher || '(Unknown)';
    if (r.Publisher) pubSet[r.Publisher] = 1;
    if (!gameEntryMap[g]) gameEntryMap[g] = [];
    gameEntryMap[g].push(r);
    if (!gamePubMap[g]) gamePubMap[g] = {};
    if (!gamePubMap[g][p]) gamePubMap[g][p] = [];
    gamePubMap[g][p].push(r);
  });

  // Also include games in gamesIndex that may not have pitches yet
  Object.keys(gamesIndex).forEach(function(n){ if (!gameEntryMap[n]) gameEntryMap[n] = []; });

  // Count per game-publisher pair by effective latest status
  var pairCounts = {planned:0, pitched:0, interested:0, passed:0, gonecold:0};
  Object.keys(gamePubMap).forEach(function(g) {
    Object.keys(gamePubMap[g]).forEach(function(p) {
      var latest = effectiveLatestEntry(gamePubMap[g][p]);
      var s = (latest.Status||'').toLowerCase();
      if (s === 'planned') pairCounts.planned++;
      else if (s === 'interested') pairCounts.interested++;
      else if (s === 'passed') pairCounts.passed++;
      else if (s === 'gone cold') pairCounts.gonecold++;
      else if (s) pairCounts.pitched++;
    });
  });

  // Count signed and published at the game level
  var signedGames = 0, publishedGames = 0;
  Object.keys(gameEntryMap).forEach(function(name) {
    if (isGamePublished(name, gameEntryMap[name])) publishedGames++;
    else if (isGameSigned(name, gameEntryMap[name])) signedGames++;
  });

  // Store for view-toggle button labels
  totalGameCount = Object.keys(gameEntryMap).length;
  totalPubCount  = Object.keys(pubSet).length;
  document.getElementById('btnGame').textContent      = totalGameCount + ' Games';
  document.getElementById('btnPublisher').textContent = totalPubCount  + ' Publishers';

  function filterBtn(cls, key, label, count) {
    if (!count) return '';
    var active = activeFilters[key] ? ' filter-active' : '';
    return '<button class="pill ' + cls + active + '" onclick="toggleFilter(\'' + key + '\')">' + count + ' ' + label + '</button>';
  }

  var html =
    filterBtn('pill-planned', 'planned',   'planned',    pairCounts.planned) +
    filterBtn('pill-pitched', 'pitched',   'pitched',    pairCounts.pitched) +
    filterBtn('pill-int',     'interested','interested', pairCounts.interested) +
    filterBtn('pill-passed',  'passed',    'passed',     pairCounts.passed) +
    filterBtn('pill-cold',    'gonecold',  'gone cold',  pairCounts.gonecold) +
    filterBtn('pill-signed',  'signed',    'signed',     signedGames) +
    filterBtn('pill-published','published','published',  publishedGames);
  if (Object.keys(COMPENDIUM_PUBS).length > 0 && currentView === 'publisher' && _validCompCode()) {
    html += '<button class="comp-filter-toggle' + (_compFilterOpen ? ' ce-active' : '') + '"'
         +  ' title="Compendium filters" onclick="toggleCompFilterBar()">'
         +  '<img src="' + escHtml(CE_LOGO_SRC) + '" alt="Compendium filters" /></button>';
  }
  document.getElementById('summaryBar').innerHTML = html;
}

// ── Filter toggle ─────────────────────────────────────
function toggleFilter(key) {
  if (activeFilters[key]) {
    delete activeFilters[key];
  } else {
    activeFilters[key] = true;
  }
  buildSummary(allPitches);
  buildView();
}

// ── Compendium filter bar ─────────────────────────────
function toggleCompFilterBar() {
  _compFilterOpen = !_compFilterOpen;
  var bar = document.getElementById('compFilterBar');
  if (_compFilterOpen) {
    bar.style.display = '';
    buildCompFilterBar();
  } else {
    bar.style.display = 'none';
    activeCompFilters = {};
    buildView();
  }
  buildSummary(allPitches); // re-render to update CE button active state
}

function buildCompFilterBar() {
  var bar = document.getElementById('compFilterBar');
  // Preserve scroll positions before rebuild
  var lists = bar.querySelectorAll('.comp-filter-list');
  var scrollTops = Array.prototype.map.call(lists, function(l){ return l.scrollTop; });
  // Collect available filter values from COMPENDIUM_PUBS
  var hasAccepting = false;
  var categories = {}, conventions = {};
  Object.keys(COMPENDIUM_PUBS).forEach(function(k) {
    var cpub = COMPENDIUM_PUBS[k];
    if (cpub.accepting_submissions && cpub.accepting_submissions.toLowerCase().indexOf('yes') !== -1) {
      hasAccepting = true;
    }
    if (cpub.categories) {
      cpub.categories.split(',').forEach(function(v) { var c = v.trim().toLowerCase(); if (c) categories[c] = 1; });
    }
    if (cpub.conventions) {
      cpub.conventions.split(',').forEach(function(v) { var c = v.trim(); if (c) conventions[c] = 1; });
    }
  });

  function chip(key, label) {
    var a = activeCompFilters[key] ? ' active' : '';
    return '<button class="comp-chip' + a + '" data-key="' + escHtml(key) + '" onclick="toggleCompChip(this.dataset.key)">' + escHtml(label) + '</button>';
  }
  function listItem(key, label) {
    var a = activeCompFilters[key] ? ' active' : '';
    return '<div class="comp-filter-item' + a + '" data-key="' + escHtml(key) + '" onclick="toggleCompChip(this.dataset.key)">'
         + '<span class="fi-check">✓</span>' + escHtml(label) + '</div>';
  }

  // Top row: Show All + Accepting
  var topChips = chip('showAll', 'Include Compendium');
  if (hasAccepting) topChips += chip('accepting', '✓ Accepting');

  // Category list
  var catItems = '';
  Object.keys(categories).sort().forEach(function(cat) { catItems += listItem('cat:' + cat, cat); });

  // Convention list
  var convItems = '';
  Object.keys(conventions).sort().forEach(function(conv) { convItems += listItem('conv:' + conv, conv); });

  // Summary text
  var activeCats  = Object.keys(activeCompFilters).filter(function(k){ return k.indexOf('cat:')  === 0; }).map(function(k){ return k.slice(4); });
  var activeConvs = Object.keys(activeCompFilters).filter(function(k){ return k.indexOf('conv:') === 0; }).map(function(k){ return k.slice(5); });
  var summaryParts = [];
  if (activeCats.length)  summaryParts.push('<strong>Categories:</strong> ' + escHtml(activeCats.join(', ')));
  if (activeConvs.length) summaryParts.push('<strong>Conventions:</strong> ' + escHtml(activeConvs.join(', ')));
  var summary = summaryParts.length ? summaryParts.join(' &nbsp;·&nbsp; ') : 'No filters selected.';

  bar.innerHTML =
    '<div class="comp-filter-box">' +
      '<div class="comp-filter-desc">The Compendium: Click on filter options below to look for publishers. Toggle <strong>Include Compendium</strong> to show/hide the entire Compendium.</div>' +
      '<div class="comp-filter-chips">' + topChips + '</div>' +
      '<div class="comp-filter-cols">' +
        '<div class="comp-filter-col">' +
          '<div class="comp-filter-col-label">Categories of Interest' +
            '<button class="comp-filter-clear' + (activeCats.length ? ' has-active' : '') + '" onclick="clearCompList(\'cat\')" title="Clear category filters">Clear</button>' +
          '</div>' +
          '<div class="comp-filter-list">' + catItems + '</div>' +
        '</div>' +
        '<div class="comp-filter-col">' +
          '<div class="comp-filter-col-label">Conventions Regularly Attended' +
            '<button class="comp-filter-clear' + (activeConvs.length ? ' has-active' : '') + '" onclick="clearCompList(\'conv\')" title="Clear convention filters">Clear</button>' +
          '</div>' +
          '<div class="comp-filter-list">' + convItems + '</div>' +
        '</div>' +
      '</div>' +
      '<div class="comp-filter-summary">' + summary + '</div>' +
    '</div>';
  // Restore scroll positions
  var newLists = bar.querySelectorAll('.comp-filter-list');
  scrollTops.forEach(function(top, i){ if (newLists[i]) newLists[i].scrollTop = top; });
}

function toggleCompChip(key) {
  if (activeCompFilters[key]) delete activeCompFilters[key];
  else activeCompFilters[key] = true;
  buildCompFilterBar();
  buildView();
}

function clearCompList(prefix) {
  Object.keys(activeCompFilters).forEach(function(k){
    if (k.indexOf(prefix + ':') === 0) delete activeCompFilters[k];
  });
  buildCompFilterBar();
  buildView();
}

// ── Search ────────────────────────────────────────────
function applySearch() {
  var val = document.getElementById('searchInput').value;
  document.getElementById('searchWrap').classList.toggle('has-text', val.length > 0);
  searchQuery = val.toLowerCase().trim();
  filteredPitches = searchQuery
    ? allPitches.filter(function(r) {
        return (r.Game||'').toLowerCase().includes(searchQuery)
            || (r.Publisher||'').toLowerCase().includes(searchQuery)
            || (r.Contact||'').toLowerCase().includes(searchQuery)
            || (r.Notes||'').toLowerCase().includes(searchQuery);
      })
    : allPitches;
  buildView();
}
function clearSearch() {
  var inp = document.getElementById('searchInput');
  inp.value = '';
  applySearch();
  inp.focus();
}
// ── Kanban drag-and-drop ──────────────────────────────
var _kbDrag        = null;
var _kbOpenCard    = null;   // name of expanded card, or null
var _kbShowShelved = false;  // whether shelved row is visible
var _kbShelfTarget = null;   // name pending shelf confirmation

function kbDragStart(ev, name, fromCol) {
  _kbDrag = { name: name, fromCol: fromCol };
  ev.dataTransfer.effectAllowed = 'move';
  // Defer class add so the grabbed image captures the normal state
  setTimeout(function(){ ev.target.classList.add('kb-dragging'); }, 0);
}

function kbDragEnd(ev) {
  ev.target.classList.remove('kb-dragging');
  document.querySelectorAll('.kb-col.kb-drag-over').forEach(function(el){
    el.classList.remove('kb-drag-over');
  });
}

function kbDragOver(ev) {
  if (!_kbDrag) return;
  ev.preventDefault();
  ev.dataTransfer.dropEffect = 'move';
}

function kbDragEnter(ev) {
  if (!_kbDrag) return;
  ev.currentTarget.classList.add('kb-drag-over');
}

function kbDragLeave(ev) {
  if (!ev.currentTarget.contains(ev.relatedTarget)) {
    ev.currentTarget.classList.remove('kb-drag-over');
  }
}

// ── Touch drag-and-drop (iPad / mobile) ───────────────
var _kbTouch       = null;   // { name, fromCol, startX, startY, dragging, card }
var _kbTouchGhost  = null;
var _kbTouchOffset = null;

function kbTouchStart(ev, name, fromCol) {
  if (ev.touches.length !== 1) return;
  var touch = ev.touches[0];
  _kbTouch = { name: name, fromCol: fromCol,
               startX: touch.clientX, startY: touch.clientY,
               dragging: false, card: ev.currentTarget };
  var rect = ev.currentTarget.getBoundingClientRect();
  _kbTouchOffset = { x: touch.clientX - rect.left, y: touch.clientY - rect.top };
}

document.addEventListener('touchmove', function(ev) {
  if (!_kbTouch) return;
  var touch = ev.touches[0];
  var dx = touch.clientX - _kbTouch.startX;
  var dy = touch.clientY - _kbTouch.startY;

  if (!_kbTouch.dragging) {
    if (Math.sqrt(dx*dx + dy*dy) < 10) return;
    _kbTouch.dragging = true;
    var card = _kbTouch.card;
    var rect = card.getBoundingClientRect();
    var ghost = card.cloneNode(true);
    ghost.style.cssText = 'position:fixed;left:' + rect.left + 'px;top:' + rect.top
      + 'px;width:' + rect.width + 'px;opacity:.8;pointer-events:none;z-index:9999;'
      + 'box-shadow:0 8px 24px rgba(0,0,0,.25);margin:0;border-radius:6px;';
    document.body.appendChild(ghost);
    _kbTouchGhost = ghost;
    card.classList.add('kb-dragging');
  }

  ev.preventDefault();
  _kbTouchGhost.style.left = (touch.clientX - _kbTouchOffset.x) + 'px';
  _kbTouchGhost.style.top  = (touch.clientY - _kbTouchOffset.y) + 'px';

  // Highlight the column under the finger
  _kbTouchGhost.style.display = 'none';
  var el = document.elementFromPoint(touch.clientX, touch.clientY);
  _kbTouchGhost.style.display = '';
  document.querySelectorAll('.kb-col.kb-drag-over').forEach(function(c){ c.classList.remove('kb-drag-over'); });
  var col = el;
  while (col && !col.classList.contains('kb-col')) col = col.parentElement;
  if (col) col.classList.add('kb-drag-over');
}, { passive: false });

document.addEventListener('touchend', function(ev) {
  if (!_kbTouch) return;
  if (_kbTouchGhost) { _kbTouchGhost.remove(); _kbTouchGhost = null; }
  if (_kbTouch.card) _kbTouch.card.classList.remove('kb-dragging');
  document.querySelectorAll('.kb-col.kb-drag-over').forEach(function(c){ c.classList.remove('kb-drag-over'); });

  if (_kbTouch.dragging) {
    var touch = ev.changedTouches[0];
    var el = document.elementFromPoint(touch.clientX, touch.clientY);
    var col = el;
    while (col && !col.classList.contains('kb-col')) col = col.parentElement;
    var name = _kbTouch.name, fromCol = _kbTouch.fromCol;
    _kbTouch = null;
    if (col) {
      var toCol = null;
      ['design','pitch','signed','published'].forEach(function(k){ if (col.classList.contains(k)) toCol = k; });
      if (toCol && toCol !== fromCol) quickUpdateGameStatus(name, toCol);
    }
  } else {
    _kbTouch = null;
  }
}, { passive: false });

function kbDrop(ev, toCol) {
  ev.preventDefault();
  ev.stopPropagation();
  document.querySelectorAll('.kb-col.kb-drag-over').forEach(function(el){ el.classList.remove('kb-drag-over'); });
  if (!_kbDrag) return;
  var name    = _kbDrag.name;
  var fromCol = _kbDrag.fromCol;
  _kbDrag = null;
  if (fromCol === toCol) return;
  quickUpdateGameStatus(name, toCol);
}

function quickUpdateGameStatus(name, toCol) {
  var info = gamesIndex[name] || {};
  function gf() {
    for (var i = 0; i < arguments.length; i++) {
      var v = (info[arguments[i]] || '').trim(); if (v) return v;
    }
    return '';
  }

  var today         = new Date().toISOString().slice(0, 10);
  var dateSigned    = _toDateInput(gf('Date Signed',    'DateSigned',    'Signed Date',    'SignedDate'));
  var datePublished = _toDateInput(gf('Date Published', 'DatePublished', 'Published Date', 'PublishedDate'));
  var dateStarted   = _toDateInput(gf('Date Started',   'DateStarted',   'Start Date',     'StartDate'));
  var status        = gf('Status');

  if (toCol === 'published') {
    status = 'Published';
    if (!datePublished) datePublished = today;
    // Keep dateSigned as-is
  } else if (toCol === 'signed') {
    status = 'Signed';
    if (!dateSigned) dateSigned = today;
    datePublished = '';
  } else if (toCol === 'pitch') {
    // Explicit 'Pitching' status overrides any signed/published entries in isGameSigned
    status = 'Pitching';
    dateSigned    = '';
    datePublished = '';
  } else {
    // design: explicit 'Design' status overrides entry-based fallback
    status = 'Design';
    dateSigned    = '';
    datePublished = '';
  }

  // Optimistic in-memory update → re-render kanban immediately (no chart flicker)
  var prev = Object.assign({}, info);
  gamesIndex[name] = Object.assign({}, info, {
    'Status':         status,
    'Date Signed':    dateSigned,
    'Date Published': datePublished
  });
  rebuildKanban();

  // Persist to sheet
  var body = 'id='             + encodeURIComponent(sheet_Id)
    + '&orig_name='            + encodeURIComponent(name)
    + '&name='                 + encodeURIComponent(gf('Name') || name)
    + '&tagline='              + encodeURIComponent(gf('Tagline', 'Tag Line', 'SubTitle', 'Subtitle'))
    + '&description='          + encodeURIComponent(gf('Description'))
    + '&status='               + encodeURIComponent(status)
    + '&date_started='         + encodeURIComponent(dateStarted)
    + '&date_signed='          + encodeURIComponent(dateSigned)
    + '&date_published='       + encodeURIComponent(datePublished)
    + '&designer1='            + encodeURIComponent(gf('Designer1', 'Designer 1'))
    + '&designer2='            + encodeURIComponent(gf('Designer2', 'Designer 2'))
    + '&designer3='            + encodeURIComponent(gf('Designer3', 'Designer 3'))
    + '&designer4='            + encodeURIComponent(gf('Designer4', 'Designer 4'))
    + '&rules='                + encodeURIComponent(gf('Rules', 'Rules URL', 'RulesURL'))
    + '&play='                 + encodeURIComponent(gf('Play', 'Play URL', 'PlayURL'))
    + '&print='                + encodeURIComponent(gf('Print', 'Print URL', 'PrintURL'))
    + '&sellsheet='            + encodeURIComponent(gf('Sellsheet', 'Sellsheet URL', 'SellsheetURL'))
    + '&view='                 + encodeURIComponent(gf('BGG', 'View URL', 'BGG / View URL', 'ViewURL', 'View'))
    + '&video='                + encodeURIComponent(gf('Video', 'Video URL', 'VideoURL'))
    + '&image='                + encodeURIComponent(gf('Image URL', 'ImageURL', 'Image'));

  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/updateGame.php');
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function() {
    var result;
    try { result = JSON.parse(xhr.responseText); } catch(e) { result = null; }
    if (!result || !result.ok) {
      gamesIndex[name] = prev;
      rebuildKanban();
      showError('Could not update game status. Please try again.');
    }
  };
  xhr.onerror = function() {
    gamesIndex[name] = prev;
    rebuildKanban();
    showError('Network error updating game status.');
  };
  xhr.send(body);
}

// ── Kanban card expand/collapse ───────────────────────
function kbCardClick(name) {
  _kbOpenCard = (_kbOpenCard === name) ? null : name;
  rebuildKanban();
}

function rebuildKanban() {
  var wrap = document.getElementById('kb-board-wrap');
  if (!wrap) { buildDashboardView(); return; }
  var tmp = document.createElement('div');
  tmp.innerHTML = buildKanbanHtml();
  wrap.parentNode.replaceChild(tmp.firstChild, wrap);
}

// ── Shelf dialog ──────────────────────────────────────
function kbShelfConfirm(name) {
  _kbShelfTarget = name;
  document.getElementById('shelfGameNameEl').textContent = name;
  document.getElementById('shelfOverlay').classList.add('open');
}

function closeShelfDialog() {
  _kbShelfTarget = null;
  document.getElementById('shelfOverlay').classList.remove('open');
}

function doShelfGame() {
  var name = _kbShelfTarget;
  if (!name) return;
  closeShelfDialog();
  _kbOpenCard = null;
  var info = gamesIndex[name] || {};
  function gf() {
    for (var i=0;i<arguments.length;i++){var v=(info[arguments[i]]||'').trim();if(v)return v;}
    return '';
  }
  // Keep dates unchanged, just set Status=Shelved
  var dateSigned    = _toDateInput(gf('Date Signed','DateSigned','Signed Date','SignedDate'));
  var datePublished = _toDateInput(gf('Date Published','DatePublished','Published Date','PublishedDate'));
  var dateStarted   = _toDateInput(gf('Date Started','DateStarted','Start Date','StartDate'));
  var prev = Object.assign({}, info);
  gamesIndex[name] = Object.assign({}, info, { 'Status': 'Shelved' });
  rebuildKanban();

  var body = 'id='           + encodeURIComponent(sheet_Id)
    + '&orig_name='          + encodeURIComponent(name)
    + '&name='               + encodeURIComponent(gf('Name') || name)
    + '&tagline='            + encodeURIComponent(gf('Tagline','Tag Line','SubTitle','Subtitle'))
    + '&description='        + encodeURIComponent(gf('Description'))
    + '&status=Shelved'
    + '&date_started='       + encodeURIComponent(dateStarted)
    + '&date_signed='        + encodeURIComponent(dateSigned)
    + '&date_published='     + encodeURIComponent(datePublished)
    + '&designer1='          + encodeURIComponent(gf('Designer1','Designer 1'))
    + '&designer2='          + encodeURIComponent(gf('Designer2','Designer 2'))
    + '&designer3='          + encodeURIComponent(gf('Designer3','Designer 3'))
    + '&designer4='          + encodeURIComponent(gf('Designer4','Designer 4'))
    + '&rules='              + encodeURIComponent(gf('Rules','Rules URL','RulesURL'))
    + '&play='               + encodeURIComponent(gf('Play','Play URL','PlayURL'))
    + '&print='              + encodeURIComponent(gf('Print','Print URL','PrintURL'))
    + '&sellsheet='          + encodeURIComponent(gf('Sellsheet','Sellsheet URL','SellsheetURL'))
    + '&view='               + encodeURIComponent(gf('BGG','View URL','BGG / View URL','ViewURL','View'))
    + '&video='              + encodeURIComponent(gf('Video','Video URL','VideoURL'))
    + '&image='              + encodeURIComponent(gf('Image URL','ImageURL','Image'));

  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/updateGame.php');
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function() {
    var r; try { r = JSON.parse(xhr.responseText); } catch(e) { r = null; }
    if (!r || !r.ok) { gamesIndex[name] = prev; rebuildKanban(); showError('Could not shelf game.'); }
  };
  xhr.onerror = function() { gamesIndex[name] = prev; rebuildKanban(); showError('Network error.'); };
  xhr.send(body);
}

function doUnshelfGame(name) {
  _kbOpenCard = null;
  var info = gamesIndex[name] || {};
  function gf() {
    for (var i=0;i<arguments.length;i++){var v=(info[arguments[i]]||'').trim();if(v)return v;}
    return '';
  }
  var dateSigned    = _toDateInput(gf('Date Signed','DateSigned','Signed Date','SignedDate'));
  var datePublished = _toDateInput(gf('Date Published','DatePublished','Published Date','PublishedDate'));
  var dateStarted   = _toDateInput(gf('Date Started','DateStarted','Start Date','StartDate'));
  var prev = Object.assign({}, info);
  gamesIndex[name] = Object.assign({}, info, { 'Status': '' });
  rebuildKanban();

  var body = 'id='           + encodeURIComponent(sheet_Id)
    + '&orig_name='          + encodeURIComponent(name)
    + '&name='               + encodeURIComponent(gf('Name') || name)
    + '&tagline='            + encodeURIComponent(gf('Tagline','Tag Line','SubTitle','Subtitle'))
    + '&description='        + encodeURIComponent(gf('Description'))
    + '&status='
    + '&date_started='       + encodeURIComponent(dateStarted)
    + '&date_signed='        + encodeURIComponent(dateSigned)
    + '&date_published='     + encodeURIComponent(datePublished)
    + '&designer1='          + encodeURIComponent(gf('Designer1','Designer 1'))
    + '&designer2='          + encodeURIComponent(gf('Designer2','Designer 2'))
    + '&designer3='          + encodeURIComponent(gf('Designer3','Designer 3'))
    + '&designer4='          + encodeURIComponent(gf('Designer4','Designer 4'))
    + '&rules='              + encodeURIComponent(gf('Rules','Rules URL','RulesURL'))
    + '&play='               + encodeURIComponent(gf('Play','Play URL','PlayURL'))
    + '&print='              + encodeURIComponent(gf('Print','Print URL','PrintURL'))
    + '&sellsheet='          + encodeURIComponent(gf('Sellsheet','Sellsheet URL','SellsheetURL'))
    + '&view='               + encodeURIComponent(gf('BGG','View URL','BGG / View URL','ViewURL','View'))
    + '&video='              + encodeURIComponent(gf('Video','Video URL','VideoURL'))
    + '&image='              + encodeURIComponent(gf('Image URL','ImageURL','Image'));

  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/updateGame.php');
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function() {
    var r; try { r = JSON.parse(xhr.responseText); } catch(e) { r = null; }
    if (!r || !r.ok) { gamesIndex[name] = prev; rebuildKanban(); showError('Could not unshelf game.'); }
  };
  xhr.onerror = function() { gamesIndex[name] = prev; rebuildKanban(); showError('Network error.'); };
  xhr.send(body);
}

function kbToggleShelved() {
  _kbShowShelved = !_kbShowShelved;
  rebuildKanban();
}

// ── View switcher ─────────────────────────────────────
function setView(v) {
  currentView = v;
  document.getElementById('btnDashboard').classList.toggle('active', v==='dashboard');
  document.getElementById('btnGame').classList.toggle('active',      v==='game');
  document.getElementById('btnPublisher').classList.toggle('active', v==='publisher');
  var isDash = v === 'dashboard';
  var isPub  = v === 'publisher';
  document.getElementById('summaryBar').style.display    = isDash ? 'none' : '';
  document.getElementById('searchBar').style.display     = isDash ? 'none' : '';
  if (!isPub && _compFilterOpen) {
    _compFilterOpen = false;
    activeCompFilters = {};
    document.getElementById('compFilterBar').style.display = 'none';
  }
  buildSummary(allPitches); // re-render pills so CE button reflects current view
  buildView();
}

// ── Sort switcher ─────────────────────────────────────
function setSort(s) {
  if (s === currentSort) {
    sortDir[s] *= -1;  // toggle direction
  } else {
    currentSort = s;
  }
  var dArr  = sortDir.date  === -1 ? ' ↓' : ' ↑';
  var aArr  = sortDir.alpha ===  1 ? 'A–Z' : 'Z–A';
  document.getElementById('btnSortDate').textContent  = 'Date' + dArr;
  document.getElementById('btnSortAlpha').textContent = aArr;
  document.getElementById('btnSortDate').classList.toggle('active',  currentSort==='date');
  document.getElementById('btnSortAlpha').classList.toggle('active', currentSort==='alpha');
  buildView();
}

// ── Entry row ─────────────────────────────────────────
function entryRow(e) {
  var sc    = statusClass(e.Status);
  var notes = e.Notes || '';
  var contact = (e.Contact && e.Contact !== '(Unknown)') ? e.Contact : '';
  return '<div class="entry-row"' +
    ' data-notes="'     + escHtml(notes)            + '"' +
    ' data-game="'      + escHtml(e.Game      || '') + '"' +
    ' data-publisher="' + escHtml(e.Publisher  || '') + '"' +
    ' data-contact="'   + escHtml(e.Contact    || '') + '"' +
    ' data-date="'      + escHtml(e.Date       || '') + '"' +
    ' data-event="'     + escHtml(e.Event      || '') + '"' +
    ' data-status="'    + escHtml(e.Status     || '') + '"' +
    ' onclick="rowClick(this)">' +
    '<span class="entry-date">'    + escHtml(e.Date)  + '</span>' +
    '<span class="entry-contact">' + escHtml(contact) + '</span>' +
    '<span class="entry-event">'   + escHtml(e.Event) + '</span>' +
    '<span class="entry-status badge badge-' + sc + '">' + escHtml((e.Status||'—').replace(/^Interested$/i,'INT')) + '</span>' +
    '<span class="entry-notes">'   + renderLinks(notes, true) + '</span>' +
    '</div>';
}

// ── Sub-group (contact or game label) ─────────────────
function subGroup(label, email, gameTitle, entries) {
  var sorted = entries.slice().sort(function(a,b){ return new Date(a.Date)-new Date(b.Date); });
  var mailHref = email ? mailtoHref(email, gameTitle) : '';
  var emailBtn = mailHref
    ? '<a class="contact-email-btn" href="' + mailHref + '">&#9993; Email</a>'
    : '';
  return '<div class="sub-group">' +
    '<div class="sub-label"><span>' + escHtml(label) + '</span>' + emailBtn + '</div>' +
    sorted.map(entryRow).join('') +
    '</div>';
}

// ── GAME VIEW ─────────────────────────────────────────
function buildGameView(pitches) {
  // Group by Game → Publisher → Contact
  var games = {};
  pitches.forEach(function(r) {
    var g = r.Game || '(Unknown)';
    var p = r.Publisher || '(Unknown)';
    var c = r.Contact   || '(Unknown)';
    if (!games[g]) games[g] = {};
    if (!games[g][p]) games[g][p] = {};
    if (!games[g][p][c]) games[g][p][c] = [];
    games[g][p][c].push(r);
  });

  // Add games from games.json that have no pitch entries yet
  // When searching, only include unpitched games whose name or designers match the query
  Object.keys(gamesIndex).forEach(function(name) {
    if (games[name]) return; // already has pitches
    if (searchQuery) {
      var info = gamesIndex[name];
      var designers = ['Designer1','Designer2','Designer3','Designer4']
        .map(function(f){ return (info[f]||'').toLowerCase(); }).join(' ');
      var matchesSearch = name.toLowerCase().includes(searchQuery) ||
                          designers.includes(searchQuery);
      if (!matchesSearch) return;
    }
    games[name] = {};
  });

  // Apply active filters (any combination, OR logic)
  var hasFilter = activeFilters.signed || activeFilters.published ||
                  activeFilters.interested || activeFilters.passed || activeFilters.pitched || activeFilters.gonecold || activeFilters.planned;
  if (hasFilter) {
    Object.keys(games).forEach(function(name) {
      var entries = [];
      Object.keys(games[name]).forEach(function(p) {
        Object.keys(games[name][p]).forEach(function(c) {
          games[name][p][c].forEach(function(e){ entries.push(e); });
        });
      });
      var pub = isGamePublished(name, entries);
      var sig = !pub && isGameSigned(name, entries);
      var keep = false;
      if (activeFilters.published && pub) keep = true;
      if (activeFilters.signed    && sig) keep = true;
      if (!keep && (activeFilters.interested || activeFilters.passed || activeFilters.pitched || activeFilters.gonecold || activeFilters.planned)) {
        // Check if any publisher's latest status matches an active status filter
        keep = Object.keys(games[name]).some(function(p) {
          var pe = [];
          Object.keys(games[name][p]).forEach(function(c){
            games[name][p][c].forEach(function(e){ pe.push(e); });
          });
          var s = (effectiveLatestEntry(pe).Status||'').toLowerCase();
          return (activeFilters.planned    && s === 'planned') ||
                 (activeFilters.interested && s === 'interested') ||
                 (activeFilters.passed     && s === 'passed') ||
                 (activeFilters.pitched    && s === 'pitched') ||
                 (activeFilters.gonecold   && s === 'gone cold');
        });
      }
      if (!keep) delete games[name];
    });
  }

  // Sort games
  var gameNames = Object.keys(games).sort(function(a,b) {
    if (currentSort === 'alpha') return sortDir.alpha * a.localeCompare(b);
    // Date sort; unpitched (no dates) fall to end, then alpha
    function maxDate(g) {
      var dates = [];
      Object.keys(games[g]).forEach(function(p) {
        Object.keys(games[g][p]).forEach(function(c) {
          games[g][p][c].forEach(function(e){ dates.push(new Date(e.Date)); });
        });
      });
      return dates.length ? Math.max.apply(null, dates) : 0;
    }
    var da = maxDate(a), db = maxDate(b);
    if (db !== da) return sortDir.date * (da - db);
    return a.localeCompare(b);
  });

  var html = '';
  gameNames.forEach(function(g) {
    var allEntries = [];
    Object.keys(games[g]).forEach(function(p) {
      Object.keys(games[g][p]).forEach(function(c) {
        games[g][p][c].forEach(function(e){ allEntries.push(e); });
      });
    });
    var at = gameAgeTag(games[g]);

    // Determine game-level status badge (never show PASSED; INTERESTED if any pub is currently interested)
    var published = isGamePublished(g, allEntries);
    var signed    = !published && isGameSigned(g, allEntries);
    var gameStatusBadge = '';
    if (published) {
      gameStatusBadge = '<span class="badge badge-published">Published</span>';
    } else if (signed) {
      gameStatusBadge = '<span class="badge badge-signed">Signed</span>';
    } else {
      // Check if any publisher's most-recent status is Interested
      var anyInterested = Object.keys(games[g]).some(function(pub) {
        var pe = [];
        Object.keys(games[g][pub]).forEach(function(c){ games[g][pub][c].forEach(function(e){ pe.push(e); }); });
        return (latestEntry(pe).Status||'').toLowerCase() === 'interested';
      });
      if (anyInterested) {
        gameStatusBadge = '<span class="badge badge-interested">INT</span>';
      } else {
        // No badge for Pitched (absence of a status pill implies pitched)
      }
    }

    html += '<div class="card" data-game="' + escHtml(g) + '">';
    var gameInfo  = gamesIndex[g] || {};
    var designerNames = ['Designer1','Designer2','Designer3','Designer4']
      .map(function(f){ return (gameInfo[f]||'').trim(); })
      .filter(function(v){ return v; });
    var designers = designerNames.join(', ');
    var gameDateHtml = '';
    html += '<div class="card-header" onclick="toggleCard(this)">';
    html += '<span class="card-title">' + escHtml(g) + '</span>';
    html += '<span class="card-badges">' + (published || signed ? '' : at) + gameStatusBadge + gameDateHtml + '</span>';
    html += '<span class="card-chevron">▼</span>';
    html += '</div>';

    // ── Footer link buttons (Rules / Print / Play / Sellsheet / Video / Game Page) ──
    var gameFooterLinks = (function() {
      function gfield(keys) {
        for (var i = 0; i < keys.length; i++) {
          var v = (gameInfo[keys[i]] || '').trim();
          if (v) return v;
        }
        return '';
      }
      // Normalize a raw sheet value into an absolute URL.
      function absUrl(raw) {
        if (!raw) return '';
        var s = String(raw).trim();
        // Strip leading apostrophe written by safe_str (gread uses FORMULA render option)
        if (s.charAt(0) === "'") s = s.slice(1).trim();
        var md = s.match(/^\[.*?\]\((.+)\)\s*$/);
        if (md) s = md[1].trim();
        var br = s.match(/^\[(.+)\]\s*$/);
        if (br) s = br[1].trim();
        if (!s) return '';
        return /^https?:\/\//i.test(s) ? s : 'https://' + s;
      }
      var gpToken = GAME_PAGE_TOKENS[g] || '';
      var linkDefs = [
        { label:'Rules',     url: absUrl(gfield(['Rules','Rules URL','Rules Link','Link Rules'])) },
        { label:'Print',     url: absUrl(gfield(['Print','Print URL','Print Link','Link Print'])) },
        { label:'Play',      url: absUrl(gfield(['Play','Play URL','Play Link','Link Play'])) },
        // A Sell Sheet set in the games sheet wins over the generated one
        (function() {
          var own = absUrl(gfield(['Sell Sheet','Sell Sheet URL','Sellsheet URL','Sellsheet','Link Sellsheet']));
          if (own) return { label:'Sellsheet', url: own };
          return { label:'Sellsheet', url: gpToken ? LINK_BASE + 'game/' + gpToken + '/sellsheet' : '', sameTab: true };
        })(),
        { label:'Video',     url: absUrl(gfield(['Video','Video URL','Video Link','Link Video','YouTube','YouTube URL'])) },
        { label:'Page', url: gpToken ? LINK_BASE + 'game/' + gpToken : '', sameTab: true }
      ];
      var out = '';
      linkDefs.forEach(function(lp) {
        if (lp.url) {
          // Same-tab links (game page) open in the current window so the Back button works.
          // External links open in a new tab with noreferrer for security.
          if (lp.sameTab) {
            out += '<a class="game-link-btn" href="' + escHtml(lp.url) +
                   '" data-return-game="' + escHtml(g) + '" onclick="pbSaveReturnGame(this)">' +
                   escHtml(lp.label) + '</a>';
          } else {
            out += '<a class="game-link-btn" href="' + escHtml(lp.url) +
                   '" target="_blank" rel="noopener noreferrer">' + escHtml(lp.label) + '</a>';
          }
        }
      });
      return out;
    })();

    html += '<div class="card-body-wrap"><div class="card-body">';
    html += '<div class="game-sub-bar" onclick="pbToggleRowBtns(this)">';
    html += '<div class="game-links">';
    html += '<div class="game-links-meta" onclick="event.stopPropagation()">';
    if (designerNames.length) {
      html += '<span class="game-links-designers">';
      designerNames.forEach(function(dn, i) {
        if (i > 0) html += '<span style="opacity:.5">, </span>';
        html += '<button class="designer-chip" data-designer="' + escHtml(dn) + '"' +
                ' onclick="event.stopPropagation();openDiDialog(this.getAttribute(\'data-designer\'))">' +
                escHtml(dn) + '</button>';
      });
      html += '</span>';
    }
    // Action buttons in sub-bar — single scrollable row on all screen sizes
    html += '<div class="game-action-btns">';
    html += '<button class="game-action-btn" data-game="' + escHtml(g) + '" onclick="addBtnClick(this)">+ Pitch</button>';
    html += '<button class="game-action-btn" data-game="' + escHtml(g) + '" onclick="editGameClick(this)">Edit Game</button>';
    html += '<button class="game-action-btn" data-game="' + escHtml(g) + '" onclick="viewPageClick(this)">' + (GAME_PAGE_TOKENS[g] ? 'Edit Page' : 'Enable Page') + '</button>';
    html += '<button class="game-action-btn" data-game="' + escHtml(g) + '" onclick="shareGame(this.getAttribute(\'data-game\'))">Share</button>';
    if (NOTEBOARD_HAS_NOTES[nbSafeName(g)]) {
      html += '<button class="game-action-btn" data-game="' + escHtml(g) + '" onclick="viewNotesClick(this)">View Notes</button>';
    } else {
      html += '<button class="game-action-btn" data-game="' + escHtml(g) + '" onclick="enableNotesClick(this)">Enable Notes</button>';
    }
    html += '<button class="game-action-btn icon-btn" data-game="' + escHtml(g) + '" title="Reload game" onclick="event.stopPropagation();pbRefresh(this,this.getAttribute(\'data-game\'))">'
         +  '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>'
         +  '</button>';
    html += '</div>'; // .game-action-btns
    html += '</div>'; // .game-links-meta
    html += '</div>'; // .game-links

    html += '</div>'; // .game-sub-bar

    // Sort publishers alphabetically
    var pubNames = Object.keys(games[g]).sort(function(a,b){ return a.localeCompare(b); });

    if (pubNames.length === 0) {
      html += '<div style="padding:.75rem 1rem;color:#aaa;font-size:.8rem;font-style:italic">No pitches yet</div>';
    }

    // Build publisher rows, separating active from passed/gone-cold
    var activePubHtml = '';
    var collapsedPubHtml = '';
    var activeAltIdx = 0;
    var collapsedAltIdx = 0;

    pubNames.forEach(function(p) {
      // Flatten all entries across contacts for this publisher
      var contacts = Object.keys(games[g][p]);
      var pubEntries = [];
      contacts.forEach(function(c){ games[g][p][c].forEach(function(e){ pubEntries.push(e); }); });
      var pubLatest  = effectiveLatestEntry(pubEntries);
      var pubStatus  = (pubLatest.Status||'').toLowerCase();
      var pubAgeTag  = ageTag(pubEntries);

      var isPassed   = pubStatus === 'passed';
      var isGoneCold = pubStatus === 'gone cold';
      var isSigned   = pubStatus === 'signed';
      var isCollapsed = isPassed || isGoneCold;

      // Publisher status badge
      var pubBadge = '';
      if (isPassed) {
        pubBadge = '<span class="badge badge-passed" style="margin-right:.75rem">Passed</span>';
      } else if (isGoneCold) {
        pubBadge = '<span class="badge badge-gone-cold" style="margin-right:.75rem">Gone Cold</span>';
      } else if (isSigned) {
        pubBadge = '<span class="badge badge-signed" style="margin-right:.75rem">Signed</span>';
      } else if (pubStatus === 'interested') {
        pubBadge = '<span class="badge badge-interested" style="margin-right:.75rem">INT</span>';
      } else if (pubStatus === 'returned') {
        pubBadge = '<span class="badge badge-returned" style="margin-right:.75rem">Returned</span>';
      } else if (pubStatus === 'planned') {
        pubBadge = '<span class="badge badge-planned" style="margin-right:.75rem">Planned</span>';
      }

      var headerColor = isCollapsed ? 'color:#aaa;' : 'color:#333;';
      var altIdx      = isCollapsed ? collapsedAltIdx++ : activeAltIdx++;
      var altClass    = altIdx % 2 === 1 ? ' pub-alt' : '';

      var pubLastContact = pubLatest.Contact || '';
      var pubAddBtn = '<button class="add-entry-btn"' +
        ' data-game="'      + escHtml(g) + '"' +
        ' data-publisher="' + escHtml(p) + '"' +
        ' data-contact="'   + escHtml(pubLastContact) + '"' +
        ' data-pub-locked="1"' +
        ' onclick="event.stopPropagation();addBtnClick(this)">+ Pitch</button>';
      var pubViewBtn = '<button class="add-entry-btn" data-pub="' + escHtml(p) + '" onclick="event.stopPropagation();goToPublisher(this.getAttribute(\'data-pub\'))">View</button>';
      var pubEmailBtn = '<button class="add-entry-btn"' +
        ' data-game="'      + escHtml(g) + '"' +
        ' data-publisher="' + escHtml(p) + '"' +
        ' data-contact="'   + escHtml(pubLastContact) + '"' +
        ' onclick="event.stopPropagation();openGameEmail(this.getAttribute(\'data-game\'),this.getAttribute(\'data-publisher\'),this.getAttribute(\'data-contact\'))">&#9993; Email</button>';

      var chunk = '<div class="sub-group' + altClass + '">';
      chunk += '<div class="sub-label pub-passed-header" onclick="togglePubPassed(this)" style="' + headerColor + 'font-size:.75rem">' +
               '<span class="pub-title-group"><span>' + escHtml(p) + '</span>' + pubViewBtn + pubAddBtn + pubEmailBtn + '</span>' +
               (isPassed || isGoneCold || isSigned ? '' : pubAgeTag) + pubBadge +
               '<span class="pub-expand-chevron">▶</span>' +
               '</div>';
      chunk += '<div class="pub-body-wrap"><div class="pub-passed-body">';
      pubEntries.sort(function(a,b){ return new Date(b.Date) - new Date(a.Date); });
      pubEntries.forEach(function(e){ chunk += entryRow(e); });
      chunk += '</div></div>'; // pub-passed-body, pub-body-wrap
      chunk += '</div>'; // sub-group

      if (isCollapsed) { collapsedPubHtml += chunk; } else { activePubHtml += chunk; }
    });

    html += activePubHtml;

    if (collapsedPubHtml) {
      var collapsedCount = pubNames.filter(function(p) {
        var entries = [];
        Object.keys(games[g][p]).forEach(function(c){ games[g][p][c].forEach(function(e){ entries.push(e); }); });
        var s = (latestEntry(entries).Status || '').toLowerCase();
        return s === 'passed' || s === 'gone cold';
      }).length;
      html += '<div class="pub-collapsed-wrap" style="display:none">' + collapsedPubHtml + '</div>';
      html += '<button class="pub-show-all-btn" onclick="toggleCollapsedPubs(this)">Show ' + collapsedCount + ' passed / gone cold</button>';
    }

    html += '</div></div>'; // card-body, card-body-wrap

    // Link footer — hidden until card is expanded, matches shared card layout
    if (gameFooterLinks) {
      html += '<div class="game-action-row">' + gameFooterLinks + '</div>';
    }

    html += '</div>'; // card
  });

  if (!html) {
    var emptyMsg = totalGameCount === 0
      ? 'No games yet — tap <b>+ New Game</b> to add your first game.'
      : 'No results matching your current filters.';
    return '<div class="empty">' + emptyMsg + '</div>';
  }
  return html;
}

// ── PUBLISHER VIEW ────────────────────────────────────
function buildPublisherView(pitches) {
  // Group by Publisher → Game → Contact
  var pubs = {};
  pitches.forEach(function(r) {
    var p = r.Publisher || '(Unknown)';
    var g = r.Game      || '(Unknown)';
    var c = r.Contact   || '(Unknown)';
    if (!pubs[p]) pubs[p] = {};
    if (!pubs[p][g]) pubs[p][g] = {};
    if (!pubs[p][g][c]) pubs[p][g][c] = [];
    pubs[p][g][c].push(r);
  });

  // Apply active filters — remove games from each publisher that don't match,
  // then remove publishers left with no games
  var hasFilter = activeFilters.signed || activeFilters.published ||
                  activeFilters.interested || activeFilters.passed || activeFilters.pitched || activeFilters.gonecold || activeFilters.planned;
  if (hasFilter) {
    Object.keys(pubs).forEach(function(p) {
      Object.keys(pubs[p]).forEach(function(g) {
        var entries = [];
        Object.keys(pubs[p][g]).forEach(function(c){ pubs[p][g][c].forEach(function(e){ entries.push(e); }); });
        var pub = isGamePublished(g, entries);
        var sig = !pub && isGameSigned(g, entries);
        var keep = false;
        if (activeFilters.published && pub) keep = true;
        if (activeFilters.signed    && sig) keep = true;
        if (!keep && (activeFilters.interested || activeFilters.passed || activeFilters.pitched || activeFilters.gonecold || activeFilters.planned)) {
          var s = (effectiveLatestEntry(entries).Status||'').toLowerCase();
          keep = (activeFilters.planned    && s === 'planned') ||
                 (activeFilters.interested && s === 'interested') ||
                 (activeFilters.passed     && s === 'passed') ||
                 (activeFilters.pitched    && s === 'pitched') ||
                 (activeFilters.gonecold   && s === 'gone cold');
        }
        if (!keep) delete pubs[p][g];
      });
      if (Object.keys(pubs[p]).length === 0) delete pubs[p];
    });
  }

  // Inject Compendium-only publishers (no pitch history) when Show All is active
  if (activeCompFilters['showAll']) {
    Object.keys(COMPENDIUM_PUBS).forEach(function(k) {
      var name = COMPENDIUM_PUBS[k].publisher || '';
      if (name && !pubs[name]) pubs[name] = {};
    });
  }

  // Apply Compendium filters (accepting submissions / category)
  var hasCompFilter = Object.keys(activeCompFilters).length > 0;
  if (hasCompFilter) {
    Object.keys(pubs).forEach(function(p) {
      var lk = p.toLowerCase();
      var cpub = COMPENDIUM_PUBS[lk];
      if (!cpub) {
        var cks = Object.keys(COMPENDIUM_PUBS);
        for (var ci = 0; ci < cks.length; ci++) {
          if (lk.indexOf(cks[ci]) !== -1 || cks[ci].indexOf(lk) !== -1) { cpub = COMPENDIUM_PUBS[cks[ci]]; break; }
        }
      }
      if (!cpub) { delete pubs[p]; return; }
      if (activeCompFilters['accepting']) {
        if (!cpub.accepting_submissions || cpub.accepting_submissions.toLowerCase().indexOf('yes') === -1) {
          delete pubs[p]; return;
        }
      }
      // Within each list: OR (any selected item matches). Between lists: AND (must satisfy both if both have selections).
      var catFilters  = Object.keys(activeCompFilters).filter(function(k){ return k.indexOf('cat:')  === 0; });
      var convFilters = Object.keys(activeCompFilters).filter(function(k){ return k.indexOf('conv:') === 0; });
      if (catFilters.length) {
        var pubCats = (cpub.categories || '').toLowerCase();
        if (!catFilters.some(function(k){ return pubCats.indexOf(k.slice(4)) !== -1; })) { delete pubs[p]; return; }
      }
      if (convFilters.length) {
        var pubConvs = (cpub.conventions || '').toLowerCase();
        if (!convFilters.some(function(k){ return pubConvs.indexOf(k.slice(5).toLowerCase()) !== -1; })) { delete pubs[p]; return; }
      }
    });
  }

  // Sort publishers
  var pubNames = Object.keys(pubs).sort(function(a,b) {
    if (currentSort === 'alpha') return sortDir.alpha * a.localeCompare(b);
    function maxDate(p) {
      var dates = [];
      Object.keys(pubs[p]).forEach(function(g) {
        Object.keys(pubs[p][g]).forEach(function(c) {
          pubs[p][g][c].forEach(function(e){ dates.push(new Date(e.Date)); });
        });
      });
      return Math.max.apply(null, dates);
    }
    return sortDir.date * (maxDate(a) - maxDate(b));
  });

  var html = '';
  pubNames.forEach(function(p) {
    var allEntries = [];
    Object.keys(pubs[p]).forEach(function(g) {
      Object.keys(pubs[p][g]).forEach(function(c) {
        pubs[p][g][c].forEach(function(e){ allEntries.push(e); });
      });
    });
    var at = ageTag(allEntries);

    // Publisher header: INTERESTED if any game's current status with this publisher is Interested
    var anyPubInterested = Object.keys(pubs[p]).some(function(g) {
      var ge = [];
      Object.keys(pubs[p][g]).forEach(function(c){ pubs[p][g][c].forEach(function(e){ ge.push(e); }); });
      return (latestEntry(ge).Status||'').toLowerCase() === 'interested';
    });
    var pubHeaderBadge = anyPubInterested
      ? '<span class="badge badge-interested">INT</span>'
      : '';

    html += '<div class="card">';
    // Check if this publisher has Compendium data (exact then partial match)
    var _ck = p.toLowerCase(), _hasComp = !!COMPENDIUM_PUBS[_ck];
    if (!_hasComp) {
      var _cks = Object.keys(COMPENDIUM_PUBS);
      for (var _ci = 0; _ci < _cks.length; _ci++) {
        if (_cks[_ci].indexOf(_ck) !== -1 || _ck.indexOf(_cks[_ci]) !== -1) { _hasComp = true; break; }
      }
    }

    html += '<div class="card-header" onclick="toggleCard(this)">';
    html += '<span class="card-title">' + escHtml(p) + '</span>';
    html += '<span class="card-badges">' + at + pubHeaderBadge + '</span>';
    html += '<button class="game-action-btn pub-add-contact-btn" data-publisher="' + escHtml(p) + '"'
         +  ' onclick="event.stopPropagation();openDiDialog(\'\', this.getAttribute(\'data-publisher\'))">Add Contact</button>';
    if (_hasComp && _validCompCode()) {
      html += '<button class="comp-info-btn" data-publisher="' + escHtml(p) + '"'
           +  ' title="View in Compendium"'
           +  ' onclick="event.stopPropagation();openCompendiumInfo(this.getAttribute(\'data-publisher\'))">'
           +  '<img src="' + escHtml(CE_LOGO_SRC) + '" alt="Cardboard Edison Compendium" /></button>';
    }
    html += '<span class="card-chevron">▼</span>';
    html += '</div>';
    html += '<div class="card-body-wrap"><div class="card-body">';

    // Publisher subtitle: one row per contact, each with Edit Contact + New Pitch
    var pubContacts  = getPubInfo(p);
    if (pubContacts.length === 0) {
      // No contacts — single row with an unaddressed New Pitch + Email
      html += '<div class="pub-subtitle-row" onclick="pbToggleRowBtns(this)">'
           +  '<button class="game-action-btn" style="margin-left:auto"'
           +  ' data-publisher="' + escHtml(p) + '"'
           +  ' onclick="event.stopPropagation();openNewPitchDialog(this.getAttribute(\'data-publisher\'))">New Pitch</button>'
           +  '<button class="game-action-btn"'
           +  ' data-publisher="' + escHtml(p) + '"'
           +  ' onclick="event.stopPropagation();openPubEmail(this.getAttribute(\'data-publisher\'),\'\')">&#9993; Email</button>'
           +  '</div>';
    } else {
      pubContacts.forEach(function(c) {
        html += '<div class="pub-subtitle-row" onclick="pbToggleRowBtns(this)">';
        html += '<span class="pub-subtitle-info">' + escHtml(c.name) + '</span>';
        html += '<button class="game-action-btn"'
             +  ' data-person="' + escHtml(c.name) + '"'
             +  ' onclick="event.stopPropagation();openDiDialog(this.getAttribute(\'data-person\'))">Edit Contact</button>';
        html += '<button class="game-action-btn"'
             +  ' data-publisher="' + escHtml(p) + '"'
             +  ' data-contact="'   + escHtml(c.name) + '"'
             +  ' onclick="event.stopPropagation();openNewPitchDialog(this.getAttribute(\'data-publisher\'),this.getAttribute(\'data-contact\'))">New Pitch</button>';
        html += '<button class="game-action-btn"'
             +  ' data-publisher="' + escHtml(p) + '"'
             +  ' data-contact="'   + escHtml(c.name) + '"'
             +  ' onclick="event.stopPropagation();openPubEmail(this.getAttribute(\'data-publisher\'),this.getAttribute(\'data-contact\'))">&#9993; Email</button>';
        html += '</div>';
      });
    }

    // Sort games alphabetically; split active vs passed/gone cold
    var gameNames = Object.keys(pubs[p]).sort(function(a,b){ return a.localeCompare(b); });
    var activeGameHtml = '', collapsedGameHtml = '';
    var activeGameIdx = 0, collapsedGameIdx = 0;
    gameNames.forEach(function(g) {
      var contacts = Object.keys(pubs[p][g]).sort(function(a,b){
        if (a==='(Unknown)') return 1; if (b==='(Unknown)') return -1;
        return a.localeCompare(b);
      });
      var gameEntries = [];
      contacts.forEach(function(c){ pubs[p][g][c].forEach(function(e){ gameEntries.push(e); }); });
      var gLatest  = effectiveLatestEntry(gameEntries);
      var gStatus  = (gLatest.Status||'').toLowerCase();
      var gAgeTag  = ageTag(gameEntries);

      // Publisher-specific: use the latest status, not any historical entry
      var gamePublished = gStatus === 'published';
      var gameSigned    = !gamePublished && gStatus === 'signed';
      var gIsPassed     = !gamePublished && !gameSigned && gStatus === 'passed';
      var gIsGoneCold   = !gamePublished && !gameSigned && gStatus === 'gone cold';
      var isCollapsedGame = gIsPassed || gIsGoneCold;

      var gBadge;
      if (gamePublished) {
        gBadge = '<span class="badge badge-published" style="margin-right:.75rem">Published</span>';
      } else if (gameSigned) {
        gBadge = '<span class="badge badge-signed" style="margin-right:.75rem">Signed</span>';
      } else if (gStatus === 'interested') {
        gBadge = '<span class="badge badge-interested" style="margin-right:.75rem">INT</span>';
      } else if (gStatus === 'returned') {
        gBadge = '<span class="badge badge-returned" style="margin-right:.75rem">Returned</span>';
      } else if (gStatus === 'passed') {
        gBadge = '<span class="badge badge-passed" style="margin-right:.75rem">Passed</span>';
      } else if (gStatus === 'gone cold') {
        gBadge = '<span class="badge badge-gone-cold" style="margin-right:.75rem">Gone Cold</span>';
      } else if (gStatus === 'planned') {
        gBadge = '<span class="badge badge-planned" style="margin-right:.75rem">Planned</span>';
      } else {
        gBadge = '';
      }

      var gStatusDate = (gamePublished || gameSigned) ? gameStatusDateStr(g, gamePublished, gameSigned) : '';
      var gStatusDateHtml = gStatusDate ? '<span class="status-date">' + escHtml(gStatusDate) + '</span>' : '';
      var gHeaderColor = isCollapsedGame ? 'color:#aaa;' : 'color:#333;';
      var gAltClass = (isCollapsedGame ? collapsedGameIdx++ : activeGameIdx++) % 2 === 1 ? ' pub-alt' : '';
      var gLastContact = gLatest.Contact || '';
      var gAddBtn = '<button class="add-entry-btn"' +
        ' data-game="'      + escHtml(g) + '"' +
        ' data-publisher="' + escHtml(p) + '"' +
        ' data-contact="'   + escHtml(gLastContact) + '"' +
        ' data-pub-locked="1"' +
        ' onclick="event.stopPropagation();addBtnClick(this)">+ Pitch</button>';
      var gViewBtn = '<button class="add-entry-btn" data-game="' + escHtml(g) + '" onclick="event.stopPropagation();goToGame(this.getAttribute(\'data-game\'))">View</button>';
      var gEmailBtn = '<button class="add-entry-btn"' +
        ' data-game="'      + escHtml(g) + '"' +
        ' data-publisher="' + escHtml(p) + '"' +
        ' data-contact="'   + escHtml(gLastContact) + '"' +
        ' onclick="event.stopPropagation();openGameEmail(this.getAttribute(\'data-game\'),this.getAttribute(\'data-publisher\'),this.getAttribute(\'data-contact\'))">&#9993; Email</button>';

      var gChunk = '<div class="sub-group' + gAltClass + '">';
      gChunk += '<div class="sub-label pub-passed-header" onclick="togglePubPassed(this)" style="' + gHeaderColor + 'font-size:.75rem">' +
              '<span class="pub-title-group"><span>' + escHtml(g) + '</span>' + gViewBtn + gAddBtn + gEmailBtn + '</span>' +
              (gamePublished || gameSigned || gIsPassed || gIsGoneCold ? '' : gAgeTag) + gBadge + gStatusDateHtml +
              '<span class="pub-expand-chevron">▶</span>' +
              '</div>';
      gChunk += '<div class="pub-body-wrap"><div class="pub-passed-body">';

      // Flatten contacts into a single sorted list; contact shown inline in each row
      var allGameEntries = [];
      contacts.forEach(function(c){ pubs[p][g][c].forEach(function(e){ allGameEntries.push(e); }); });
      allGameEntries.sort(function(a,b){ return new Date(b.Date) - new Date(a.Date); });
      allGameEntries.forEach(function(e){ gChunk += entryRow(e); });

      gChunk += '</div></div>'; // pub-passed-body, pub-body-wrap
      gChunk += '</div>'; // sub-group

      if (isCollapsedGame) { collapsedGameHtml += gChunk; } else { activeGameHtml += gChunk; }
    });

    html += activeGameHtml;
    if (collapsedGameHtml) {
      html += '<div class="pub-collapsed-wrap" style="display:none">' + collapsedGameHtml + '</div>';
      html += '<button class="pub-show-all-btn" onclick="toggleCollapsedPubs(this)">Show ' + collapsedGameIdx + ' passed / gone cold</button>';
    }

    html += '</div></div>'; // card-body, card-body-wrap
    html += '</div>'; // card
  });

  if (!html) {
    var emptyMsg = totalPubCount === 0
      ? 'No pitches yet — tap <b>+ New Game</b> to add your first game.'
      : 'No results matching your current filters.';
    return '<div class="empty">' + emptyMsg + '</div>';
  }
  return html;
}

// ── Chart.js lazy loader ──────────────────────────────
var _chartJsReady = false, _chartJsQueue = [];
function loadChartJS(cb) {
  if (_chartJsReady) { cb(); return; }
  _chartJsQueue.push(cb);
  if (_chartJsQueue.length > 1) return;
  var s = document.createElement('script');
  s.src = 'https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js';
  s.onload = function() {
    _chartJsReady = true;
    _chartJsQueue.forEach(function(fn){ fn(); });
    _chartJsQueue = [];
  };
  document.head.appendChild(s);
}

// ── Kanban HTML builder (standalone so rebuildKanban can call it) ──
function buildKanbanHtml() {
  var allGameNames = Object.keys(gamesIndex).slice();
  allPitches.forEach(function(r){
    if (r.Game && allGameNames.indexOf(r.Game) < 0) allGameNames.push(r.Game);
  });

  var sortedGames = allGameNames.slice().sort(function(a, b) {
    var ea = allPitches.filter(function(r){ return r.Game === a; });
    var eb = allPitches.filter(function(r){ return r.Game === b; });
    var puba = isGamePublished(a, ea), pubb = isGamePublished(b, eb);
    var siga = !puba && isGameSigned(a, ea), sigb = !pubb && isGameSigned(b, eb);
    function rank(pub, sig, e) { return pub ? 0 : sig ? 1 : e.length ? 2 : 3; }
    var ra = rank(puba, siga, ea), rb = rank(pubb, sigb, eb);
    if (ra !== rb) return ra - rb;
    return a.localeCompare(b);
  });

  var kanbanCols   = { design:[], pitch:[], signed:[], published:[] };
  var shelvedGames = [];

  // Status field is the authoritative Kanban column classifier.
  // Recognised explicit statuses take priority over entry-based logic.
  function kbClassify(name, info, entries) {
    var st = (info['Status'] || '').trim().toLowerCase();
    if (st === 'published')                      return 'published';
    if (st === 'signed')                         return 'signed';
    if (st === 'pitching' || st === 'pitch' ||
        st === 'in pitching')                    return 'pitch';
    // explicit 'design' status always wins, regardless of pitch entries
    if (st === 'design' || st === 'not pitched' || st === 'in design') return 'design';
    // No recognised explicit status — use date / entry fallback
    if ((info['Date Published'] || '').trim())   return 'published';
    if ((info['Date Signed']    || '').trim())   return 'signed';
    var pub = isGamePublished(name, entries);
    var sig = !pub && isGameSigned(name, entries);
    if (pub) return 'published';
    if (sig) return 'signed';
    return entries.length ? 'pitch' : 'design';
  }

  sortedGames.forEach(function(name) {
    var info    = gamesIndex[name] || {};
    var entries = allPitches.filter(function(r){ return r.Game === name; });
    if ((info['Status'] || '').trim().toLowerCase() === 'shelved') {
      shelvedGames.push(name);
      return;
    }
    var col = kbClassify(name, info, entries);
    var designers = ['Designer1','Designer2','Designer3','Designer4']
      .map(function(f){ return (info[f]||'').trim(); })
      .filter(function(v){ return v; }).join(', ');
    var pubCount = (function(){
      var m = {};
      entries.forEach(function(e){ if (e.Publisher) m[e.Publisher]=1; });
      return Object.keys(m).length;
    })();
    kanbanCols[col].push({ name:name, designers:designers, pubCount:pubCount });
  });

  function kbCard(g, col, isShelved) {
    var isOpen  = _kbOpenCard === g.name;
    var safeName = escHtml(g.name);   // safe for HTML attributes (no JS quoting)
    var cls     = 'kb-card' + (isOpen ? ' kb-card-open' : '');
    // col is always a plain ASCII word — safe to single-quote directly in JS
    var h = '<div class="' + cls + '" data-kbname="' + safeName + '"'
          + (isOpen ? '' :
               ' draggable="true"'
             + ' ondragstart="kbDragStart(event,this.dataset.kbname,\'' + col + '\')"'
             + ' ondragend="kbDragEnd(event)"'
             + ' ondragover="kbDragOver(event)"'
             + ' ondrop="event.stopPropagation();kbDrop(event,\'' + col + '\')"'
             + ' ontouchstart="kbTouchStart(event,this.dataset.kbname,\'' + col + '\')"')
          + ' onclick="kbCardClick(this.dataset.kbname)">';
    h += '<div class="kb-card-name">';
    h += '<span class="kb-card-name-text">' + safeName + '</span>';
    if (col !== 'design' && !isShelved && g.pubCount > 0)
      h += '<span class="kb-pub-pill">' + g.pubCount + '</span>';
    if (isOpen) h += '<span class="kb-card-collapse" title="Collapse">✕</span>';
    h += '</div>';
    if (g.designers) h += '<div class="kb-card-meta">' + escHtml(g.designers) + '</div>';
    if (isOpen) {
      var info = gamesIndex[g.name] || {};
      function giv(){
        for(var i=0;i<arguments.length;i++){var v=(info[arguments[i]]||'').trim();if(v)return v;}
        return '';
      }
      var ds  = giv('Date Started',   'DateStarted',   'Start Date',     'StartDate');
      var dsg = giv('Date Signed',    'DateSigned',    'Signed Date',    'SignedDate');
      var dp  = giv('Date Published', 'DatePublished', 'Published Date', 'PublishedDate');
      var fmtD = function(raw){ var d=new Date(raw); return isNaN(d)?'':fmtMonYr(d); };
      h += '<div class="kb-card-dates">';
      if (ds)  h += '<div class="kb-date-row"><span class="kb-date-lbl">Started</span><span class="kb-date-val">' + escHtml(fmtD(ds)) + '</span></div>';
      if (dsg) h += '<div class="kb-date-row"><span class="kb-date-lbl">Signed</span><span class="kb-date-val">' + escHtml(fmtD(dsg)) + '</span></div>';
      if (dp)  h += '<div class="kb-date-row"><span class="kb-date-lbl">Published</span><span class="kb-date-val">' + escHtml(fmtD(dp)) + '</span></div>';
      if (!ds && !dsg && !dp) h += '<div class="kb-date-row"><span class="kb-date-val" style="color:#ccc;font-style:italic">No dates recorded</span></div>';
      h += '</div>';
      // Buttons read the name back from the card's data attribute
      h += '<div class="kb-card-btns">'
         + '<button class="kb-btn kb-btn-view" onclick="event.stopPropagation();goToGame(this.closest(\'[data-kbname]\').dataset.kbname)">View</button>';
      if (isShelved)
        h += '<button class="kb-btn kb-btn-unshelf" onclick="event.stopPropagation();doUnshelfGame(this.closest(\'[data-kbname]\').dataset.kbname)">Unshelf</button>';
      else
        h += '<button class="kb-btn kb-btn-shelf" onclick="event.stopPropagation();kbShelfConfirm(this.closest(\'[data-kbname]\').dataset.kbname)">Shelf</button>';
      h += '</div>';
    }
    h += '</div>';
    return h;
  }

  function kanbanCol(key, label) {
    var items = kanbanCols[key];
    var h = '<div class="kb-col ' + key + '"'
          + ' ondragover="kbDragOver(event)"'
          + ' ondragenter="kbDragEnter(event)"'
          + ' ondragleave="kbDragLeave(event)"'
          + ' ondrop="kbDrop(event,\'' + key + '\')">';
    h += '<div class="kb-col-header ' + key + '">' + escHtml(label) + '</div>';
    items.forEach(function(g){ h += kbCard(g, key, false); });
    if (!items.length) h += '<div class="kb-col-count" style="color:#ccc;font-style:italic">Empty</div>';
    else h += '<div class="kb-col-count">' + items.length + (items.length===1?' game':' games') + '</div>';
    h += '</div>';
    return h;
  }

  var html = '<div id="kb-board-wrap" class="db-chart-card db-chart-wide" style="margin-bottom:.65rem"><h3>Games by Stage</h3>';
  html += '<div class="kb-board">';
  html += kanbanCol('design',    'Design');
  html += kanbanCol('pitch',     'Pitch');
  html += kanbanCol('signed',    'Signed');
  html += kanbanCol('published', 'Published');
  html += '</div>';

  if (shelvedGames.length > 0) {
    var shOpen = _kbShowShelved;
    html += '<div class="kb-shelved-section">';
    html += '<div class="kb-shelved-hdr' + (shOpen ? ' open' : '') + '" onclick="kbToggleShelved()">'
          + '<span class="kb-shelved-hdr-label">Shelved</span>'
          + '<span class="kb-shelved-hdr-count">(' + shelvedGames.length + ')</span>'
          + '<span class="kb-shelved-chevron">▶</span>'
          + '</div>';
    if (shOpen) {
      html += '<div class="kb-shelved-cards">';
      shelvedGames.forEach(function(name) {
        var info = gamesIndex[name] || {};
        var g = {
          name: name,
          designers: ['Designer1','Designer2','Designer3','Designer4']
            .map(function(f){ return (info[f]||'').trim(); })
            .filter(function(v){ return v; }).join(', '),
          pubCount: 0
        };
        html += kbCard(g, 'shelved', true);
      });
      html += '</div>';
    }
    html += '</div>';
  }

  html += '</div>'; // kb-board-wrap
  return html;
}

// ── Dashboard view ─────────────────────────────────────
var _activeCharts = {};
function buildAnalyticsHtml() {
  var s  = PAGE_VIEW_STATS;
  var pb = s['pitchboard'] || null;

  function fmtBytes(b) {
    if (b >= 1048576) return (b / 1048576).toFixed(2) + ' MB';
    if (b >= 1024)    return (b / 1024).toFixed(1) + ' KB';
    return b + ' B';
  }

  // Combine share + product-page totals + recent per game
  var pvByGame = {};
  ['share','game'].forEach(function(type) {
    var bg = (s[type] || {}).byGame || {};
    Object.keys(bg).forEach(function(g) {
      if (!pvByGame[g]) pvByGame[g] = { total:0, recent:0 };
      pvByGame[g].total  += (bg[g].total  || 0);
      pvByGame[g].recent += (bg[g].recent || 0);
    });
  });
  var pvGames = Object.keys(pvByGame)
    .map(function(g){ return { name:g, total:pvByGame[g].total, recent:pvByGame[g].recent }; })
    .sort(function(a,b){ return b.total - a.total; })
    .slice(0, 10);
  var pvHeight = Math.max(80, pvGames.length * 28 + 20);

  var h = '<div class="db-chart-card db-chart-wide pv-section"><h3>Analytics</h3>';

  // ── PitchBoard visits (compact single stat) ──
  var pbTotal  = pb ? pb.total  : 0;
  var pbRecent = pb ? pb.recent : 0;
  h += '<div class="pv-section-heading">Page Activity</div>';
  h += '<div class="pv-row" style="margin-bottom:.6rem">'
     + '<span class="pv-label">PitchBoard</span>'
     + '<span class="pv-num">' + pbTotal + '</span>'
     + ' <span class="pv-sub">requests' + (pbRecent ? ' · ' + pbRecent + ' in last 30 days' : '') + '</span>'
     + '</div>';

  // ── Access by Game chart ──
  h += '<div class="pv-section-heading">Access by Game</div>';
  if (pvGames.length) {
    h += '<div style="position:relative;height:' + pvHeight + 'px;margin-top:.4rem"><canvas id="chartPageViews"></canvas></div>';
  } else {
    h += '<p class="pv-empty" style="margin:.3rem 0 .6rem">No game access recorded yet.</p>';
  }

  // ── Storage ──
  h += '<div class="pv-section-heading" style="margin-top:1rem">Storage</div>';
  h += '<div class="pv-row">'
     + '<span class="pv-label">Cached Files</span>'
     + '<span class="pv-num">' + fmtBytes(SHEET_STORAGE.bytes) + '</span>'
     + ' <span class="pv-sub">· ' + SHEET_STORAGE.files + ' file' + (SHEET_STORAGE.files !== 1 ? 's' : '') + '</span>'
     + '</div>';

  h += '</div>';
  return h;
}

function buildDashboardView() {
  // ── Reload analytics data fresh from server ────────────
  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/getAnalytics.php');
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function() {
    try {
      var r = JSON.parse(xhr.responseText);
      if (r && r.ok) {
        PAGE_VIEW_STATS = r.stats    || {};
        SHEET_STORAGE   = r.storage  || { bytes: 0, files: 0 };
      }
    } catch(e) {}
    _buildDashboardView();
  };
  xhr.onerror = function() { _buildDashboardView(); };
  xhr.send('id=' + encodeURIComponent(sheet_Id));
}

function _buildDashboardView() {
  // ── Compute stats ──────────────────────────────────────
  var allGameNames = Object.keys(gamesIndex).slice();
  allPitches.forEach(function(r){
    if (r.Game && allGameNames.indexOf(r.Game) < 0) allGameNames.push(r.Game);
  });

  var counts = { notStarted:0, pitching:0, signed:0, published:0, shelved:0 };
  var timeToSign = [], timeToPublish = [];

  allGameNames.forEach(function(name) {
    var info    = gamesIndex[name] || {};
    var entries = allPitches.filter(function(r){ return r.Game === name; });
    var shelved = (info['Status'] || '').toLowerCase() === 'shelved';
    var pub     = !shelved && isGamePublished(name, entries);
    var sig     = !pub && !shelved && isGameSigned(name, entries);
    if (shelved)          counts.shelved++;
    else if (pub)         counts.published++;
    else if (sig)         counts.signed++;
    else if (entries.length) counts.pitching++;
    else                  counts.notStarted++;

    var ds  = (info['Date Started']   || '').trim();
    var dsg = (info['Date Signed']    || '').trim();
    var dp  = (info['Date Published'] || '').trim();
    if (ds && dsg) {
      var mo = (new Date(dsg).getFullYear()-new Date(ds).getFullYear())*12
             + (new Date(dsg).getMonth()  -new Date(ds).getMonth());
      if (mo >= 0) timeToSign.push(mo);
    }
    if (ds && dp) {
      var mo2 = (new Date(dp).getFullYear()-new Date(ds).getFullYear())*12
              + (new Date(dp).getMonth()  -new Date(ds).getMonth());
      if (mo2 >= 0) timeToPublish.push(mo2);
    }
  });

  function avg(arr) {
    return arr.length ? (arr.reduce(function(a,b){return a+b;},0)/arr.length).toFixed(1) : null;
  }
  var avgSign = avg(timeToSign), avgPub = avg(timeToPublish);

  // Publisher → unique games map
  var pubGames = {};
  allPitches.forEach(function(r){
    if (!r.Publisher || !r.Game) return;
    if (!pubGames[r.Publisher]) pubGames[r.Publisher] = {};
    pubGames[r.Publisher][r.Game] = 1;
  });

  // Timeline: pitches per month
  var monthMap = {};
  allPitches.forEach(function(r){
    if (!r.Date) return;
    var d = new Date(r.Date);
    if (isNaN(d)) return;
    var key = d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0');
    monthMap[key] = (monthMap[key]||0) + 1;
  });

  // ── Build HTML ─────────────────────────────────────────
  function statCard(value, label, color) {
    return '<div class="db-stat" style="border-top:3px solid '+color+'">' +
           '<div class="db-stat-value">' + escHtml(String(value)) + '</div>' +
           '<div class="db-stat-label">' + escHtml(label) + '</div>' +
           '</div>';
  }

  var html = '<div class="db-stats">';
  html += statCard(allGameNames.length,       'Total Games',      '#1a1a2e');
  html += statCard(counts.published,          'Published',        '#0369a1');
  html += statCard(counts.signed + counts.published, 'Signed',    '#7c3aed');
  html += statCard(counts.pitching,           'In Pitching',      '#166534');
  html += statCard(counts.notStarted,         'Not Pitched',      '#94a3b8');
  html += statCard(Object.keys(pubGames).length, 'Publishers',    '#334155');
  if (avgSign !== null) html += statCard(avgSign + ' mo', 'Avg to Sign',    '#7c3aed');
  if (avgPub  !== null) html += statCard(avgPub  + ' mo', 'Avg to Publish', '#0369a1');
  html += '</div>';

  html +=
    '<div class="db-charts">' +
      '<div class="db-chart-card db-chart-status"><h3>Games by Status</h3><canvas id="chartStatus"></canvas><div id="chartStatusLegend"></div></div>' +
      '<div class="db-chart-card"><h3>Top Publishers by Games Pitched</h3><canvas id="chartPublishers"></canvas></div>' +
      '<div class="db-chart-card"><h3>Top Games by Pitches</h3><canvas id="chartTopGames"></canvas></div>' +
    '</div>' +
    '<div class="db-chart-card db-chart-wide"><h3>Pitches Over Time</h3><canvas id="chartTimeline"></canvas></div>';

  html += buildKanbanHtml();

  // ── Analytics ──────────────────────────────────────────
  html += buildAnalyticsHtml();

  document.getElementById('content').innerHTML = html;

  // ── Charts ─────────────────────────────────────────────
  loadChartJS(function() {
    // Destroy old chart instances to avoid canvas reuse errors
    Object.keys(_activeCharts).forEach(function(k){
      try { _activeCharts[k].destroy(); } catch(e){}
    });
    _activeCharts = {};

    // Status doughnut
    var statusLabels = ['Not Pitched','Pitching','Signed','Published','Shelved'];
    var statusColors = ['#e2e8f0','#bbf7d0','#7c3aed','#0369a1','#f1f5f9'];
    var statusCounts = [counts.notStarted, counts.pitching, counts.signed, counts.published, counts.shelved];

    _activeCharts.status = new Chart(
      document.getElementById('chartStatus').getContext('2d'), {
        type: 'doughnut',
        data: {
          labels: statusLabels,
          datasets: [{ data: statusCounts,
            backgroundColor: statusColors,
            borderWidth: 2, borderColor: '#fff' }]
        },
        options: { responsive:true, plugins:{ legend:{ display:false } } }
      }
    );

    // Custom legend
    var legendHtml = '<div style="display:flex;flex-direction:column;gap:.35rem;margin-top:.75rem;font-size:.78rem;">';
    statusLabels.forEach(function(label, i) {
      if (!statusCounts[i]) return;
      legendHtml += '<div style="display:flex;align-items:center;gap:.5rem;">'
        + '<span style="display:inline-block;width:12px;height:12px;border-radius:2px;background:' + statusColors[i] + ';flex-shrink:0;border:1px solid #ccc;"></span>'
        + '<span style="flex:1">' + label + '</span>'
        + '<span style="color:#555;font-weight:600">' + statusCounts[i] + '</span>'
        + '</div>';
    });
    legendHtml += '</div>';
    document.getElementById('chartStatusLegend').innerHTML = legendHtml;

    // Top publishers horizontal bar
    var topPubs = Object.keys(pubGames)
      .map(function(p){ return { name:p, count:Object.keys(pubGames[p]).length }; })
      .sort(function(a,b){ return b.count-a.count; }).slice(0,10);

    _activeCharts.publishers = new Chart(
      document.getElementById('chartPublishers').getContext('2d'), {
        type: 'bar',
        data: {
          labels: topPubs.map(function(p){ return p.name; }),
          datasets: [{ label:'Games', data: topPubs.map(function(p){ return p.count; }),
            backgroundColor:'#1a1a2e', borderRadius:3 }]
        },
        options: { indexAxis:'y', responsive:true,
          plugins:{ legend:{ display:false } },
          scales:{ x:{ ticks:{ stepSize:1 }, grid:{ display:false } },
                   y:{ ticks:{ font:{ size:11 }, autoSkip:false }, afterFit: function(axis){ axis.width = 145; } } } }
      }
    );

    // Top games by unique publishers pitched to
    var gamePubs = {};
    allPitches.forEach(function(r) {
      if (!r.Game || !r.Publisher) return;
      if (!gamePubs[r.Game]) gamePubs[r.Game] = {};
      gamePubs[r.Game][r.Publisher] = 1;
    });
    var gamePitchCounts = {};
    Object.keys(gamePubs).forEach(function(g) { gamePitchCounts[g] = Object.keys(gamePubs[g]).length; });
    var topGames = Object.keys(gamePitchCounts)
      .map(function(g){ return { name:g, count:gamePitchCounts[g] }; })
      .sort(function(a,b){ return b.count - a.count; }).slice(0,10);
    _activeCharts.topGames = new Chart(
      document.getElementById('chartTopGames').getContext('2d'), {
        type: 'bar',
        data: {
          labels: topGames.map(function(g){ return g.name; }),
          datasets: [{ label:'Pitches', data: topGames.map(function(g){ return g.count; }),
            backgroundColor:'#1a1a2e', borderRadius:3 }]
        },
        options: { indexAxis:'y', responsive:true,
          plugins:{ legend:{ display:false } },
          scales:{ x:{ ticks:{ stepSize:1 }, grid:{ display:false } },
                   y:{ ticks:{ font:{ size:11 }, autoSkip:false,
                               callback: function(val){ var l = topGames[val] ? topGames[val].name : ''; return l.length > 22 ? l.slice(0,21)+'…' : l; } },
                       afterFit: function(axis){ axis.width = 145; } } } }
      }
    );

    // Timeline bar chart
    var monthKeys = Object.keys(monthMap).sort();
    _activeCharts.timeline = new Chart(
      document.getElementById('chartTimeline').getContext('2d'), {
        type: 'bar',
        data: {
          labels: monthKeys,
          datasets: [{ label:'Pitches', data: monthKeys.map(function(k){ return monthMap[k]; }),
            backgroundColor:'#1a1a2e', borderRadius:3 }]
        },
        options: { responsive:true,
          plugins:{ legend:{ display:false } },
          scales:{ x:{ ticks:{ font:{ size:10 }, maxRotation:45 } },
                   y:{ ticks:{ stepSize:1 }, grid:{ color:'#f0f0f0' } } } }
      }
    );

    // ── Access by Game horizontal stacked bar chart ───────
    var pvCanvas = document.getElementById('chartPageViews');
    if (pvCanvas) {
      var pvStats = PAGE_VIEW_STATS;
      var pvByGame = {};
      ['share','game'].forEach(function(type) {
        var bg = (pvStats[type] || {}).byGame || {};
        Object.keys(bg).forEach(function(g) {
          if (!pvByGame[g]) pvByGame[g] = { total:0, recent:0 };
          pvByGame[g].total  += (bg[g].total  || 0);
          pvByGame[g].recent += (bg[g].recent || 0);
        });
      });
      var pvGames = Object.keys(pvByGame)
        .map(function(g){ return { name:g, total:pvByGame[g].total, recent:pvByGame[g].recent }; })
        .sort(function(a,b){ return b.total - a.total; })
        .slice(0, 10);

      _activeCharts.pageViews = new Chart(pvCanvas.getContext('2d'), {
        type: 'bar',
        data: {
          labels: pvGames.map(function(g){ return g.name; }),
          datasets: [
            {
              label: 'Older',
              data: pvGames.map(function(g){ return g.total - g.recent; }),
              backgroundColor: '#1a1a2e',
              borderRadius: 0
            },
            {
              label: 'Last 30 days',
              data: pvGames.map(function(g){ return g.recent; }),
              backgroundColor: '#16a34a',
              borderRadius: 3
            }
          ]
        },
        options: {
          indexAxis: 'y',
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: {
              display: true,
              position: 'bottom',
              labels: { boxWidth: 10, font: { size: 10 }, padding: 10 }
            },
            tooltip: {
              callbacks: {
                afterBody: function(items) {
                  var g = pvGames[items[0].dataIndex];
                  return g ? 'Total: ' + g.total : '';
                }
              }
            }
          },
          scales: {
            x: { stacked: true, ticks: { stepSize:1, font:{ size:10 } }, grid: { display:false } },
            y: { stacked: true, ticks: { font:{ size:11 }, autoSkip:false,
                   callback: function(val){ var l = pvGames[val] ? pvGames[val].name : ''; return l.length > 22 ? l.slice(0,21)+'…' : l; } },
                 afterFit: function(axis){ axis.width = 145; } }
          }
        }
      });
    }
  });
}

// ── Render ────────────────────────────────────────────
function buildView() {
  if (currentView === 'dashboard') { buildDashboardView(); return; }
  document.getElementById('content').innerHTML =
    currentView === 'game'
      ? buildGameView(filteredPitches)
      : buildPublisherView(filteredPitches);
}

function render(pitches, settings, people, games) {
  // ── Parse settings.json (format: [{My Name: label, COL: value}, …]) ──
  // The value column is whatever key isn't "My Name"
  myName = ''; myPhone = ''; myEmail = ''; myCompendiumCode = '';
  if (settings && settings.length) {
    var valCol = '';
    var keys = Object.keys(settings[0] || {});
    for (var ki = 0; ki < keys.length; ki++) {
      if (keys[ki] !== 'My Name') { valCol = keys[ki]; break; }
    }
    if (!myName && valCol) myName = valCol; // e.g. "TAM"
    settings.forEach(function(r) {
      var label = (r['My Name']||'').trim();
      var val   = valCol ? (r[valCol]||'').trim() : '';
      if (label === 'My Email')        myEmail          = val;
      if (label === 'My Phone')        myPhone          = val;
      if (label === 'Compendium Code') myCompendiumCode = val.replace(/^'+/, ''); // strip any stray leading apostrophes
    });
  }

  // ── Build subtitle ───────────────────────────────────
  var parts = [];
  if (myName)  parts.push(myName);
  if (myEmail) parts.push(myEmail);
  if (myPhone) parts.push(myPhone);
  document.getElementById('subTitle').textContent = parts.join('  ·  ') || ('Sheet ' + sheet_Id.slice(0,8) + '…');

  // ── Build people index: "Name|Company" → email ───────
  peopleIndex = {};
  peopleData  = {};
  (people||[]).forEach(function(p) {
    var key  = (p.Name||'').trim() + '|' + (p.Company||'').trim();
    var name = (p.Name||'').trim();
    if (p.Email) peopleIndex[key] = p.Email;
    if (name)    peopleData[name] = p;
  });

  // ── Build games index: game name → {Designers, …} ────
  gamesIndex = {};
  (games||[]).forEach(function(g) {
    var name = (g.Name||'').trim();
    if (name) gamesIndex[name] = g;
  });
  _pbApplyKeptGames();

  allPitches = (pitches||[])
    .filter(function(r){ return r.Date || r.Publisher || r.Game; })
    .map(function(r, i){ r._idx = i; r.Date = normalizeSheetDate(r.Date); return r; });
  filteredPitches = allPitches;
  buildSummary(allPitches);
  buildView();
  // ── Restore expanded card when returning from game page ──
  var _retGame = sessionStorage.getItem('pb_return_game');
  if (_retGame) {
    sessionStorage.removeItem('pb_return_game');
    goToGame(_retGame);
  }
}

// ── Collect collaborator emails for a game (all designers except current user) ──
function getCollaboratorEmails(gameName) {
  var info = gamesIndex[gameName] || {};
  var emails = [];
  ['Designer1','Designer2','Designer3','Designer4'].forEach(function(f) {
    var name = (info[f] || '').trim();
    if (!name) return;
    if (myName && name.toLowerCase() === myName.toLowerCase()) return; // skip self
    var person = peopleData[name];
    if (person && person.Email) emails.push(person.Email);
  });
  return emails;
}

// ── Resolve email for a contact+publisher ─────────────
function resolveEmail(contact, publisher, fallbackEmail) {
  if (fallbackEmail) return fallbackEmail;
  var key = (contact||'').trim() + '|' + (publisher||'').trim();
  return peopleIndex[key] || '';
}

// ── Shared game field lookup ──────────────────────────
function _gameFields(gameName) {
  var info = gamesIndex[gameName] || {};
  function field(keys) {
    for (var i = 0; i < keys.length; i++) {
      var v = (info[keys[i]] || '').trim();
      if (v) return v;
    }
    return '';
  }
  return {
    desc:      field(['Description', 'Tagline']),
    designers: ['Designer1','Designer2','Designer3','Designer4']
                 .map(function(f){ return (info[f]||'').trim(); }).filter(Boolean).join(', '),
    sellsheet: field(['Sellsheet', 'Sellsheet URL', 'Link Sellsheet']),
    video:     field(['Video', 'Video URL', 'Link Video']),
    rules:     field(['Rules', 'Rules URL', 'Rules Link', 'Link Rules']),
    play:      field(['Play',  'Play URL',  'Play Link',  'Link Play']),
  };
}

// ── Encode a game name for use in a ?game= URL query param ───────────────────
// encodeURIComponent leaves !  '  (  )  *  ~  unencoded (RFC 3986 "unreserved"
// chars).  Those are valid in URLs but can confuse email clients and some URL
// parsers, so we encode them explicitly.
function encodeGame(name) {
  return encodeURIComponent(name)
    .replace(/!/g,  '%21')
    .replace(/'/g,  '%27')
    .replace(/\(/g, '%28')
    .replace(/\)/g, '%29')
    .replace(/\*/g, '%2A')
    .replace(/~/g,  '%7E');
}

// ── Build plain-text email body ───────────────────────
function buildEmailBody(gameName) {
  var f = _gameFields(gameName);
  var lines = ['\n\n\n'];          // a few blank lines at the top
  lines.push(gameName);
  if (f.desc)      lines.push(f.desc);
  if (f.designers) { lines.push(''); lines.push('Designers: ' + f.designers); }
  var urls = [];
  var _gpTok = GAME_PAGE_TOKENS[gameName] || '';
  if (_gpTok) {
    urls.push('Game Info: ' + LINK_BASE + 'game/' + _gpTok);
  }
  if (f.sellsheet) urls.push('Sellsheet: ' + f.sellsheet);
  if (f.video)     urls.push('Video: '     + f.video);
  if (f.rules)     urls.push('Rules: '     + f.rules);
  if (f.play)      urls.push('Play: '      + f.play);
  if (urls.length) { lines.push(''); lines = lines.concat(urls); }
  // Signature
  var sig = [];
  if (myName)  sig.push(myName);
  if (myEmail) sig.push(myEmail);
  if (myPhone) sig.push(myPhone);
  if (sig.length) { lines.push(''); lines.push('--'); lines = lines.concat(sig); }
  return lines.join('\n');
}

// ── Build mailto href ─────────────────────────────────
function mailtoHref(email, gameName) {
  if (!email) return '';
  var body = buildEmailBody(gameName);
  var ccEmails = getCollaboratorEmails(gameName);
  var href = 'mailto:' + encodeURIComponent(email)
           + '?subject=' + encodeURIComponent('Game info - ' + gameName);
  if (myEmail)        href += '&reply-to=' + encodeURIComponent(myEmail);
  if (ccEmails.length) href += '&cc='  + encodeURIComponent(ccEmails.join(','));
  if (body)           href += '&body=' + encodeURIComponent(body);
  return href;
}

// ── Send email from Add Entry dialog ─────────────────
// ── Quick email from publisher card (no specific game) ──
function openPubEmail(publisher, contactName) {
  var email = contactName ? resolveEmail(contactName, publisher) : '';
  var sig = [];
  if (myName)  sig.push(myName);
  if (myEmail) sig.push(myEmail);
  if (myPhone) sig.push(myPhone);
  var body = sig.length ? '\n\n\n--\n' + sig.join('\n') : '';
  var href = 'mailto:' + encodeURIComponent(email);
  if (myEmail) href += '?reply-to=' + encodeURIComponent(myEmail);
  if (body)    href += (myEmail ? '&' : '?') + 'body=' + encodeURIComponent(body);
  var a = document.createElement('a');
  a.href = href;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
}

// ── Email from game row in publisher view (with game details) ──
function openGameEmail(gameName, publisher, contactName) {
  var email    = resolveEmail(contactName, publisher);
  var body     = buildEmailBody(gameName);
  var ccEmails = getCollaboratorEmails(gameName);
  var href = 'mailto:' + encodeURIComponent(email)
           + '?subject=' + encodeURIComponent('Game info - ' + gameName);
  if (myEmail)         href += '&reply-to=' + encodeURIComponent(myEmail);
  if (ccEmails.length) href += '&cc='       + encodeURIComponent(ccEmails.join(','));
  if (body)            href += '&body='     + encodeURIComponent(body);
  var a = document.createElement('a');
  a.href = href;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
}

function sendEmailFromAddDialog() {
  var gameName = _addCtx.game || (document.getElementById('addGameInput').value || '').trim();
  if (!gameName) return;

  var contact, publisher;
  if (_addCtx.locked) {
    contact   = _addCtx.contact;
    publisher = _addCtx.publisher;
  } else if (_addCtx.pubLocked) {
    contact   = (document.getElementById('addContactInput').value || '').trim();
    publisher = _addCtx.publisher;
  } else {
    contact   = (document.getElementById('addContactInput').value || '').trim();
    publisher = (document.getElementById('addPublisherInput').value || '').trim();
  }

  var email    = resolveEmail(contact, publisher);
  var body     = buildEmailBody(gameName);
  var ccEmails = getCollaboratorEmails(gameName);
  var href  = 'mailto:' + encodeURIComponent(email)
            + '?subject=' + encodeURIComponent('Game info - ' + gameName);
  if (myEmail)         href += '&reply-to=' + encodeURIComponent(myEmail);
  if (ccEmails.length) href += '&cc='      + encodeURIComponent(ccEmails.join(','));
  if (body)            href += '&body=' + encodeURIComponent(body);

  var a = document.createElement('a');
  a.href = href;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
}

// ── Collapse / expand ────────────────────────────────
function toggleCard(header) {
  header.parentElement.classList.toggle('open');
}

// ── Cross-view navigation ─────────────────────────────
function _expandCardByTitle(title) {
  var cards = document.querySelectorAll('#content .card');
  for (var i = 0; i < cards.length; i++) {
    var t = cards[i].querySelector('.card-title');
    if (t && t.textContent === title) {
      cards[i].classList.add('open');
      setTimeout(function(c) {
        var topBar = document.querySelector('.top-bar');
        var offset = topBar ? topBar.offsetHeight : 0;
        var rect   = c.getBoundingClientRect();
        window.scrollTo({ top: window.pageYOffset + rect.top - offset - 8, behavior: 'smooth' });
      }, 50, cards[i]);
      break;
    }
  }
}
function goToPublisher(pubName) {
  setView('publisher');
  _expandCardByTitle(pubName);
}
function goToGame(gameName) {
  setView('game');
  _expandCardByTitle(gameName);
}
// Game changes kept in this browser (not saved to the sheet yet) go on top of what the server sent, so every
// link and field shows them — after a reload, or coming back from the game page — until they're saved
var PB_GAME_FIELDS = { tagline: 'Tagline', description: 'Description', status: 'Status', date_started: 'Date Started',
  date_signed: 'Date Signed', date_published: 'Date Published', designer1: 'Designer1', designer2: 'Designer2',
  designer3: 'Designer3', designer4: 'Designer4', rules: 'Rules', play: 'Play', print: 'Print', sellsheet: 'Sellsheet',
  view: 'View', video: 'Video', image: 'Image URL' };
// The other headings a sheet may use for the same field (the links read them too): kept in step
var PB_GAME_ALIASES = { Rules: ['Rules URL', 'Rules Link', 'Link Rules'], Play: ['Play URL', 'Play Link', 'Link Play'],
  Print: ['Print URL', 'Print Link', 'Link Print'], Sellsheet: ['Sell Sheet', 'Sell Sheet URL', 'Sellsheet URL', 'SellsheetURL', 'Link Sellsheet'],
  Video: ['Video URL', 'Video Link', 'Link Video', 'YouTube', 'YouTube URL'], View: ['View URL', 'BGG', 'BGG URL'] };
function _pbApplyKeptGames() {
  if (!window.GBQueue || !GBQueue.items) return;
  var kept = [];
  try { kept = GBQueue.items('addGame').map(function(d) { d._new = true; return d; }).concat(GBQueue.items('updateGame')); } catch (e) { return; }
  kept.forEach(function(d) {
    var name = String(d.name || d.orig_name || '').trim(); if (!name) return;
    var old = String(d.orig_name || '').trim();
    var entry = gamesIndex[name] || (old && gamesIndex[old]) || {};
    Object.keys(PB_GAME_FIELDS).forEach(function(k) {
      if (!(k in d)) return;
      var col = PB_GAME_FIELDS[k]; entry[col] = d[k];
      (PB_GAME_ALIASES[col] || []).forEach(function(a) { if (a in entry) entry[a] = d[k]; });
    });
    entry.Name = name;
    if (old && old !== name && gamesIndex[old] === entry) delete gamesIndex[old];
    gamesIndex[name] = entry;
  });
}

function pbSaveReturnGame(el) {
  sessionStorage.setItem('pb_return_game', el.getAttribute('data-return-game'));
}

function togglePubPassed(header) {
  var wrap    = header.nextElementSibling;
  var chevron = header.querySelector(".pub-expand-chevron");
  var isOpen  = wrap.classList.toggle("open");
  if (chevron) chevron.style.transform = isOpen ? "rotate(90deg)" : "rotate(0deg)";
  // On touch: sync buttons visibility with expanded state
  if (window.matchMedia('(hover: none)').matches) {
    if (isOpen) {
      document.querySelectorAll('.btns-visible').forEach(function(el){ el.classList.remove('btns-visible'); });
      header.classList.add('btns-visible');
    } else {
      header.classList.remove('btns-visible');
    }
  }
}

function pbToggleRowBtns(row) {
  if (window.matchMedia('(hover: hover)').matches) return;
  if (row.classList.contains('btns-visible')) return;
  document.querySelectorAll('.btns-visible').forEach(function(el){ el.classList.remove('btns-visible'); });
  row.classList.add('btns-visible');
}
// Dismiss row/sub-bar buttons when tapping outside (capture so it fires before stopPropagation)
document.addEventListener('click', function(e) {
  if (window.matchMedia('(hover: hover)').matches) return;
  if (!e.target.closest('.pub-passed-header') && !e.target.closest('.pub-subtitle-row') && !e.target.closest('.game-sub-bar')) {
    document.querySelectorAll('.btns-visible').forEach(function(el){ el.classList.remove('btns-visible'); });
  }
}, true);

function toggleCollapsedPubs(btn) {
  var wrap   = btn.previousElementSibling; // .pub-collapsed-wrap
  var isOpen = wrap.style.display !== 'none';
  wrap.style.display = isOpen ? 'none' : '';
  btn.textContent    = isOpen
    ? btn.textContent.replace(/^Hide/, 'Show')
    : btn.textContent.replace(/^Show/, 'Hide');
}

// ── View-state save / restore (used after adding a row) ──
function saveViewState() {
  var openCards = {};   // card-title text → true
  var openSubs  = {};   // "card-title|||sub-name" → true

  document.querySelectorAll('.card').forEach(function(card) {
    var titleEl = card.querySelector('.card-title');
    if (!titleEl) return;
    var cardKey = titleEl.textContent.trim();
    if (card.classList.contains('open')) openCards[cardKey] = true;

    card.querySelectorAll('.pub-body-wrap.open').forEach(function(wrap) {
      var hdr = wrap.previousElementSibling;
      if (!hdr) return;
      var nameSpan = hdr.querySelector('span');
      if (!nameSpan) return;
      openSubs[cardKey + '|||' + nameSpan.textContent.trim()] = true;
    });
  });

  return { scroll: window.scrollY, openCards: openCards, openSubs: openSubs };
}

function restoreViewState(state) {
  document.querySelectorAll('.card').forEach(function(card) {
    var titleEl = card.querySelector('.card-title');
    if (!titleEl) return;
    var cardKey = titleEl.textContent.trim();
    if (state.openCards[cardKey]) card.classList.add('open');

    card.querySelectorAll('.pub-body-wrap').forEach(function(wrap) {
      var hdr = wrap.previousElementSibling;
      if (!hdr) return;
      var nameSpan = hdr.querySelector('span');
      if (!nameSpan) return;
      var subKey = cardKey + '|||' + nameSpan.textContent.trim();
      if (state.openSubs[subKey]) {
        wrap.classList.add('open');
        var chevron = hdr.querySelector('.pub-expand-chevron');
        if (chevron) chevron.style.transform = 'rotate(90deg)';
      }
    });
  });

  requestAnimationFrame(function() { window.scrollTo(0, state.scroll); });
}







// ── Edit-entry dialog ─────────────────────────────────
var _notesCtx = {};

// Convert "M/D/YYYY" (sheet) → "YYYY-MM-DD" (date input)
function sheetDateToInput(d) {
  if (!d) return '';
  var p = d.split('/');
  if (p.length !== 3) return '';
  return p[2] + '-' + p[0].padStart(2,'0') + '-' + p[1].padStart(2,'0');
}

function rowClick(el) {
  if (!_requireAuth()) return;
  openNotesDialog({
    notes:     el.getAttribute('data-notes')     || '',
    game:      el.getAttribute('data-game')      || '',
    publisher: el.getAttribute('data-publisher') || '',
    contact:   el.getAttribute('data-contact')   || '',
    date:      el.getAttribute('data-date')      || '',
    event:     el.getAttribute('data-event')     || '',
    status:    el.getAttribute('data-status')    || ''
  });
}

function openNotesDialog(entry) {
  _notesCtx = entry;
  _setupEditStatusCombo();
  document.getElementById('notesDialogMeta').textContent =
    [entry.game, entry.publisher].filter(Boolean).join('  ·  ');
  document.getElementById('editDate').value   = sheetDateToInput(entry.date);
  document.getElementById('editStatus').value = entry.status;
  document.getElementById('editEvent').value  = entry.event;
  document.getElementById('notesEditArea').value = entry.notes;

  // Populate contact dropdown for this publisher
  var contactSel = document.getElementById('editContact');
  contactSel.innerHTML = '<option value="">— unknown —</option>';
  var contacts = getContactsForPublisher(entry.publisher);
  var currentContact = (entry.contact && entry.contact !== '(Unknown)') ? entry.contact : '';
  var currentIsUrl = _isContactUrl(currentContact);
  // Ensure the current contact appears if it's a real name (not a URL)
  if (currentContact && !currentIsUrl && contacts.indexOf(currentContact) === -1) {
    contacts = [currentContact].concat(contacts);
  }
  contacts.forEach(function(name) {
    var o = document.createElement('option');
    o.value = name;
    o.textContent = name;
    if (name === currentContact) o.selected = true;
    contactSel.appendChild(o);
  });

  var btn = document.getElementById('notesUpdateBtn');
  btn.disabled = false;
  btn.textContent = 'Update';
  var _nd = document.getElementById('notesOverlay').querySelector('.notes-dialog');
  takeDialogSnapshot(_nd);
  document.getElementById('notesOverlay').classList.add('open');
  setTimeout(function() { document.getElementById('notesEditArea').focus(); }, 60);
}

// ── Generic dialog dirty-guard ─────────────────────────────────────────────
function takeDialogSnapshot(dialogEl) {
  var snap = {};
  dialogEl.querySelectorAll('input,textarea,select').forEach(function(el, i) {
    snap[el.id || ('_' + i)] = el.value;
  });
  dialogEl._snapshot = snap;
}
function hasDialogData(dialogEl) {
  var snap = dialogEl._snapshot;
  var inputs = dialogEl.querySelectorAll('input,textarea,select');
  for (var i = 0; i < inputs.length; i++) {
    var el = inputs[i];
    if (el.readOnly || el.disabled) continue;
    var key = el.id || ('_' + i);
    var orig = snap ? (snap[key] !== undefined ? snap[key] : '') : '';
    if (el.value !== orig) return true;
  }
  return false;
}
function shakeDialog(dialogEl) {
  dialogEl.classList.remove('dialog-shake');
  void dialogEl.offsetWidth;
  dialogEl.classList.add('dialog-shake');
  dialogEl.addEventListener('animationend', function() {
    dialogEl.classList.remove('dialog-shake');
  }, { once: true });
}

function closeNotesDialog() {
  cancelDeleteEntry();
  document.getElementById('notesOverlay').classList.remove('open');
}

function submitNotesUpdate() {
  var btn = document.getElementById('notesUpdateBtn');
  btn.disabled = true;
  btn.textContent = 'Updating…';

  // Convert date input "YYYY-MM-DD" back to sheet format "M/D/YYYY"
  var rawDate   = document.getElementById('editDate').value;
  var sheetDate = '';
  if (rawDate) {
    var dp = rawDate.split('-');
    sheetDate = parseInt(dp[1]) + '/' + parseInt(dp[2]) + '/' + dp[0];
  }
  var newEvent  = document.getElementById('editEvent').value.trim();
  var newStatus = document.getElementById('editStatus').value;
  var newNotes  = document.getElementById('notesEditArea').value;

  var newContact = document.getElementById('editContact').value;

  var body =
    'id='             + encodeURIComponent(sheet_Id)             +
    '&game='          + encodeURIComponent(_notesCtx.game)       +
    '&publisher='     + encodeURIComponent(_notesCtx.publisher)  +
    '&orig_contact='  + encodeURIComponent(_notesCtx.contact)    +
    '&orig_date='     + encodeURIComponent(_notesCtx.date)       +
    '&orig_event='    + encodeURIComponent(_notesCtx.event)      +
    '&contact='       + encodeURIComponent(newContact)           +
    '&date='          + encodeURIComponent(sheetDate)            +
    '&event='         + encodeURIComponent(newEvent)             +
    '&status='        + encodeURIComponent(newStatus)            +
    '&notes='         + encodeURIComponent(newNotes);

  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/updateRow.php');
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function() {
    btn.disabled = false;
    btn.textContent = 'Update';
    var result;
    try { result = JSON.parse(xhr.responseText); } catch(e) { result = null; }
    if (result && result.ok) {
      // Update in-memory allPitches
      allPitches.forEach(function(r) {
        if (r.Game      === _notesCtx.game      &&
            r.Publisher === _notesCtx.publisher  &&
            r.Contact   === _notesCtx.contact    &&
            r.Date      === _notesCtx.date       &&
            r.Event     === _notesCtx.event) {
          r.Date    = sheetDate || r.Date;
          r.Contact = newContact || r.Contact;
          r.Event   = newEvent;
          r.Status  = newStatus;
          r.Notes   = newNotes;
        }
      });
      var _vs = saveViewState();
      buildSummary(allPitches);
      buildView();
      restoreViewState(_vs);
      closeNotesDialog();
    } else {
      showError('Error: ' + ((result && result.error) || 'Could not update row.'));
    }
  };
  xhr.onerror = function() {
    btn.disabled = false;
    btn.textContent = 'Update';
    showError('Network error — could not update.');
  };
  xhr.send(body);
}

function confirmDeleteEntry() {
  document.getElementById('notesActions').style.display        = 'none';
  document.getElementById('notesConfirmActions').style.display = '';
}

function cancelDeleteEntry() {
  document.getElementById('notesConfirmActions').style.display = 'none';
  document.getElementById('notesActions').style.display        = '';
}

function submitDeleteEntry() {
  var btn    = document.getElementById('notesDeleteConfirmBtn');
  var updBtn = document.getElementById('notesUpdateBtn');
  btn.disabled = true; btn.textContent = 'Deleting…';
  updBtn.disabled = true;

  var body =
    'id='        + encodeURIComponent(sheet_Id)           +
    '&game='     + encodeURIComponent(_notesCtx.game)     +
    '&publisher='+ encodeURIComponent(_notesCtx.publisher)+
    '&contact='  + encodeURIComponent(_notesCtx.contact)  +
    '&date='     + encodeURIComponent(_notesCtx.date)     +
    '&event='    + encodeURIComponent(_notesCtx.event)    +
    '&status='   + encodeURIComponent(_notesCtx.status||'');

  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/deleteRow.php');
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function() {
    btn.disabled = false; btn.textContent = 'Delete';
    updBtn.disabled = false;
    cancelDeleteEntry();
    var result;
    try { result = JSON.parse(xhr.responseText); } catch(e) { result = null; }
    if (result && result.ok) {
      // Remove from in-memory allPitches
      allPitches = allPitches.filter(function(r) {
        return !(r.Game      === _notesCtx.game           &&
                 r.Publisher === _notesCtx.publisher       &&
                 r.Contact   === _notesCtx.contact         &&
                 r.Date      === _notesCtx.date            &&
                 r.Event     === _notesCtx.event           &&
                 (r.Status||'') === (_notesCtx.status||''));
      });
      filteredPitches = searchQuery
        ? allPitches.filter(function(r) {
            return (r.Game||'').toLowerCase().includes(searchQuery)
                || (r.Publisher||'').toLowerCase().includes(searchQuery)
                || (r.Contact||'').toLowerCase().includes(searchQuery)
                || (r.Notes||'').toLowerCase().includes(searchQuery);
          })
        : allPitches;
      var _vs = saveViewState();
      buildSummary(allPitches);
      buildView();
      restoreViewState(_vs);
      closeNotesDialog();
    } else {
      showError('Error: ' + ((result && result.error) || 'Could not delete entry.'));
    }
  };
  xhr.onerror = function() {
    btn.disabled = false; btn.textContent = 'Delete';
    updBtn.disabled = false;
    showError('Network error — could not delete.');
  };
  xhr.send(body);
}

// ── Copyable error dialog ─────────────────────────────
function showError(msg) {
  document.getElementById('errBody').textContent = msg;
  document.getElementById('errOverlay').classList.add('open');
}
function closeErrDialog() {
  document.getElementById('errOverlay').classList.remove('open');
}
function copyErrText() {
  var text = document.getElementById('errBody').textContent;
  if (navigator.clipboard) {
    navigator.clipboard.writeText(text).then(function() {
      var btn = document.querySelector('.err-copy-btn');
      btn.textContent = 'Copied!';
      setTimeout(function() { btn.textContent = 'Copy'; }, 1800);
    });
  } else {
    // Fallback for older browsers
    var sel = window.getSelection();
    var range = document.createRange();
    range.selectNodeContents(document.getElementById('errBody'));
    sel.removeAllRanges();
    sel.addRange(range);
  }
}

// ── View Page dialog ───────────────────────────────────────

function closeVpDialog() {
  var overlay = document.getElementById('vpOverlay');
  overlay.classList.remove('open');
  // Reset editing state so the dialog is clean for next open
  if (overlay.classList.contains('editing')) {
    overlay.classList.remove('editing');
    var panel = document.getElementById('vpEditPanel');
    panel.style.display   = 'none';
    panel.style.maxHeight = '';
    panel.style.overflow  = '';
    document.getElementById('vpEditActions').style.display = 'none';
    document.getElementById('vpSyncBtn').style.display     = '';
    document.getElementById('vpViewPageBtn').style.display = '';
    document.getElementById('vpEditBtn').style.display     = '';
  }
  _vpDirectEdit   = false;
  _vpAutoOpenEdit = false;
}
function vpLog(msg, type) {
  var log  = document.getElementById('vpLog');
  var line = document.createElement('span');
  line.className = 'sync-log-line ' + (type || 'info');
  line.textContent = msg;
  log.appendChild(line);
  log.scrollTop = log.scrollHeight;
}
function vpDone() {
  document.getElementById('vpDoneBtn').disabled              = false;
  document.getElementById('vpSyncBtn').disabled              = false;
  document.getElementById('vpSyncBtn').style.display         = '';
  document.getElementById('vpSyncBtn').className             = 'sync-update-btn';
  document.getElementById('vpAddSheetBtn').style.display     = 'none';
  document.getElementById('vpAddSheetBtn').className         = 'sync-done-btn';
  document.getElementById('vpAddSheetBtn').style.marginRight = '';
  document.getElementById('vpViewPageBtn').disabled          = false;
}
function vpOpenViewPage() {
  var gameName = _vpCurrentGame;
  // Use cached token URL if available
  if (_generatedGameLinks[gameName]) {
    closeVpDialog();
    window.location.href = _generatedGameLinks[gameName];
    return;
  }
  // Generate (or retrieve) the token URL then open
  var btn = document.getElementById('vpViewPageBtn');
  btn.disabled = true; btn.textContent = 'Opening…';
  var fd = new FormData();
  fd.append('id',   sheet_Id);
  fd.append('game', gameName);
  fetch(APP_BASE + 'push/createGameView.php', { method: 'POST', body: fd })
    .then(function(r) { return r.json(); })
    .then(function(res) {
      btn.disabled = false; btn.textContent = 'View Page';
      if (res.viewUrl) {
        _generatedGameLinks[gameName] = res.viewUrl;
        closeVpDialog();
        window.location.href = res.viewUrl;
      }
    }).catch(function() {
      btn.disabled = false; btn.textContent = 'View Page';
    });
}
function closeViewer() {
  document.getElementById('viewerOverlay').classList.remove('open');
  document.getElementById('viewerFrame').src = 'about:blank';
}

// Listen for navigation requests from pages inside the iframe.
window.addEventListener('message', function(e) {
  if (e.origin !== window.location.origin) return;
  if (!e.data) return;
  // openViewer: load a same-domain URL inside the viewer overlay
  if (e.data.type === 'openViewer') {
    document.getElementById('viewerTitle').textContent = e.data.title || '';
    document.getElementById('viewerFrame').src = e.data.url || 'about:blank';
    return;
  }
  // openExternal: fallback when window.open() inside the iframe was blocked
  if (e.data.type === 'openExternal' && e.data.url) {
    window.open(e.data.url, '_blank', 'noopener,noreferrer');
  }
});

// Build the summary HTML from local gamesIndex data + optional parsed JSON records.
// records = null  → still fetching (show placeholder)
// records = []    → fetched but empty
// records = [...] → full data
function _vpBuildSummary(gameName, records) {
  var g = gamesIndex[gameName] || {};
  var html = '';

  // Helper: first non-empty value from gamesIndex keys
  function gf() {
    for (var i = 0; i < arguments.length; i++) {
      var v = (g[arguments[i]] || '').trim(); if (v) return v;
    }
    return '';
  }
  // Helper: first matching record value from game JSON
  function recVal(pattern) {
    if (!records) return '';
    for (var i = 0; i < records.length; i++) {
      if (pattern.test(records[i].Name || '')) return (records[i].Value || '').trim();
    }
    return '';
  }
  // Emit a labelled text row (wrapping)
  function row(label, text) {
    if (!text) return '';
    return '<div class="vp-sum-row vp-sum-row--wrap">'
         + '<span class="vp-sum-label">' + label + '</span>'
         + '<span class="vp-sum-desc">' + escHtml(text) + '</span>'
         + '</div>';
  }

  // Game name header
  html += '<div class="vp-sum-name">' + escHtml(gameName) + '</div>';

  if (records === null) {
    html += '<div class="vp-sum-note">Checking for game data…</div>';
  }

  // 1. SUMMARY
  var summary = recVal(/^summary$/i) || gf('Summary');
  html += row('Summary', summary);

  // 2. DESIGNERS
  var designers = ['Designer1','Designer2','Designer3','Designer4']
    .map(function(f){ return (g[f]||'').trim(); }).filter(Boolean).join(', ');
  html += row('Designers', designers);

  // 3. DESCRIPTION
  var desc = recVal(/^description$/i) || gf('Description', 'Tagline');
  html += row('Description', desc);

  // 4. STARTED
  var started = gf('Date Started','DateStarted','Start Date','StartDate')
             || recVal(/^date.?started$|^start.?date$/i);
  html += row('Started', started);

  // 5. PITCHES
  var gameEntries = allPitches.filter(function(e){ return (e.Game||'') === gameName; });
  if (gameEntries.length) {
    var byPub = {};
    gameEntries.forEach(function(e) {
      var p = e.Publisher || '(Unknown)';
      if (!byPub[p]) byPub[p] = [];
      byPub[p].push(e);
    });
    var cnt = { interested:0, pitched:0, passed:0 };
    Object.keys(byPub).forEach(function(p) {
      var s = (latestEntry(byPub[p]).Status||'').toLowerCase();
      if (s === 'interested')  cnt.interested++;
      else if (s === 'passed') cnt.passed++;
      else if (s)              cnt.pitched++;
    });
    var total = Object.keys(byPub).length;
    var parts = [];
    if (cnt.interested) parts.push(cnt.interested + ' interested');
    if (cnt.pitched)    parts.push(cnt.pitched    + ' pitched');
    if (cnt.passed)     parts.push(cnt.passed     + ' passed');
    html += '<div class="vp-sum-row"><span class="vp-sum-label">Pitches</span>'
          + '<span>' + total + ' publisher' + (total===1?'':'s')
          + (parts.length ? ' — ' + parts.join(', ') : '') + '</span></div>';
  }

  document.getElementById('vpSummary').innerHTML = html;
}

// Set dialog to summary mode and open/update it.
// enabled = true  → both SYNC and VIEW PAGE are clickable
// enabled = false → both are disabled (e.g. still fetching server data)
function _vpOpenSummary(enabled) {
  document.getElementById('vpSummaryPanel').style.display = '';
  document.getElementById('vpLogPanel').style.display    = 'none';
  document.getElementById('vpLog').innerHTML             = '';
  document.getElementById('vpDialogTitle').textContent   = 'View Page';
  document.getElementById('vpAddSheetBtn').style.display = 'none';
  document.getElementById('vpSyncBtn').disabled          = !enabled;
  document.getElementById('vpViewPageBtn').disabled      = !enabled;
  document.getElementById('vpDoneBtn').disabled          = false;
  document.getElementById('vpEditBtn').style.display     = enabled ? '' : 'none';
  document.getElementById('vpEditBtn').disabled          = false;
  document.getElementById('vpOverlay').classList.add('open');
}

// Open directly in log mode — used by vpAddSheet after sheet creation.
function openVpDialog() {
  document.getElementById('vpLog').innerHTML = '';
  document.getElementById('vpDoneBtn').disabled     = true;
  document.getElementById('vpSyncBtn').disabled     = true;
  document.getElementById('vpViewPageBtn').disabled = true;
  document.getElementById('vpAddSheetBtn').style.display = 'none';
  document.getElementById('vpSummaryPanel').style.display = 'none';
  document.getElementById('vpLogPanel').style.display = '';
  document.getElementById('vpDialogTitle').textContent = 'Updating Game Info Page';
  document.getElementById('vpOverlay').classList.add('open');
}
// Classify a cachemedia.py output line into a sync colour type.
function _vpMediaType(line) {
  if (/^OK\s/i.test(line))     return 'ok';
  if (/^CACHED\s/i.test(line)) return 'skip';
  if (/^FAIL\s/i.test(line))   return 'error';
  return 'info';
}

// Deploy source/view/index.php → sheets/{id}/view/index.php.
// Called as the final step of every VIEW PAGE publish flow.
function _vpDeployAndOpen() {
  vpLog('Deploying view page…', 'info');
  var xhr3 = new XMLHttpRequest();
  xhr3.open('POST', APP_BASE + 'push/deployViewSource.php');
  xhr3.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  var _finish = function() {
    vpLog('✓  Page updated.', 'ok');
    // Re-fetch the game JSON to get fresh data
    var safeName = _vpCurrentGame.replace(/\//g, '-').replace(/\\/g, '-');
    var fileUrl  = APP_BASE + 'sheets/' + sheet_Id + '/game-' + safeName + '-en.json';
    var xhrJ = new XMLHttpRequest();
    xhrJ.open('GET', fileUrl + '?v=' + Date.now());
    xhrJ.onload = function() {
      if (xhrJ.status >= 200 && xhrJ.status < 300) {
        var data; try { data = JSON.parse(xhrJ.responseText); } catch(e) { data = []; }
        _vpCurrentRecords = data;
      }

      // Ensure a token-based game page exists. We create it first so the card
      // footer PAGE button is patched before we reveal the edit fields — that way
      // the button is already visible the moment the user closes the dialog.
      var _vpGame       = _vpCurrentGame;
      var _autoEdit     = _vpAutoOpenEdit;
      _vpAutoOpenEdit   = false;

      function _afterToken() {
        if (_autoEdit) {
          // Pipeline was triggered from the direct-edit path — open edit fields now
          document.getElementById('vpLogPanel').style.display = 'none';
          document.getElementById('vpDialogTitle').textContent = 'Edit Page';
          _vpPopulateEditFields();
          var _panel = document.getElementById('vpEditPanel');
          _panel.style.display   = 'block';
          _panel.style.maxHeight = 'none';
          _panel.style.overflow  = 'visible';
          document.getElementById('vpEditActions').style.display = 'flex';
          document.getElementById('vpDoneBtn').disabled          = false;
        } else {
          _vpBuildSummary(_vpGame, _vpCurrentRecords || []);
          document.getElementById('vpSummaryPanel').style.display = '';
          document.getElementById('vpDialogTitle').textContent = 'View Page';
        }
        vpDone();
      }

      if (!GAME_PAGE_TOKENS[_vpGame]) {
        var _gpFd = new FormData();
        _gpFd.append('id',   sheet_Id);
        _gpFd.append('game', _vpGame);
        fetch(APP_BASE + 'push/createGameView.php', { method: 'POST', body: _gpFd })
          .then(function(r) { return r.json(); })
          .then(function(res) {
            if (res.viewUrl) {
              var _tok = res.viewUrl.split('/game/')[1] || '';
              if (_tok) {
                GAME_PAGE_TOKENS[_vpGame] = _tok;
                _patchCardAfterPageEnabled(_vpGame, _tok);
              }
            }
            _afterToken();
          })
          .catch(function() { _afterToken(); });
      } else {
        _afterToken();
      }
    };
    xhrJ.onerror = function() { _vpAutoOpenEdit = false; vpDone(); };
    xhrJ.send();
  };
  xhr3.onload = function() {
    var r3; try { r3 = JSON.parse(xhr3.responseText); } catch(e) { r3 = null; }
    if (r3 && r3.error) vpLog('⚠  Deploy: ' + r3.error, 'skip');
    _finish();
  };
  xhr3.onerror = function() {
    vpLog('⚠  Deploy skipped (network error)', 'skip');
    _finish();
  };
  xhr3.timeout = 30000;
  xhr3.ontimeout = function() {
    vpLog('⚠  Deploy skipped (timed out)', 'skip');
    _finish();
  };
  xhr3.send('id=' + encodeURIComponent(sheet_Id));
}

// ── View Page ─────────────────────────────────────────
var _vpCurrentGame    = '';   // game name kept for vpAddSheet()
var _vpCheckXhr       = null; // in-flight JSON-existence check (aborted on new click)
var _vpCurrentRecords = null; // loaded game JSON records (for the edit panel)
var _vpDirectEdit     = false; // true when opened directly from card button (skip summary)
var _vpAutoOpenEdit   = false; // true when pipeline should auto-open edit fields on finish

// ── VP Edit panel helpers ──────────────────────────────
// Return all records with a given field name (case-insensitive)
function _vpeGetAll(name) {
  var out = [];
  if (!_vpCurrentRecords) return out;
  var lc = name.toLowerCase();
  _vpCurrentRecords.forEach(function(r) {
    if ((r.Name || '').trim().toLowerCase() === lc)
      out.push({ val: (r.Value || '').trim(), extra: (r['Value 1'] || '').trim() });
  });
  return out;
}
function _vpeGet(name) {
  var a = _vpeGetAll(name); return a.length ? a[0].val : '';
}

// Build a text input for a dynamic list
function _vpeMakeInput(placeholder, value, type) {
  var inp = document.createElement('input');
  inp.type  = type || 'text';
  inp.className = 'ge-input';
  inp.placeholder = placeholder || '';
  inp.value = value || '';
  return inp;
}

// Render a single-value dynamic list with "+ Add" button
function _vpeRenderList(containerId, fieldName, placeholder, minEmpty) {
  var el   = document.getElementById(containerId);
  var vals = _vpeGetAll(fieldName).map(function(r) { return r.val; });
  // Guarantee at least minEmpty blank slots
  var empties = vals.filter(function(v) { return !v; }).length;
  while (empties < (minEmpty || 1)) { vals.push(''); empties++; }
  el.innerHTML = '';
  vals.forEach(function(v) { el.appendChild(_vpeMakeInput(placeholder, v)); });
  var addBtn = document.createElement('button');
  addBtn.className   = 'vpe-add-btn';
  addBtn.textContent = '+ Add';
  addBtn.type        = 'button';
  addBtn.onclick     = function() {
    el.insertBefore(_vpeMakeInput(placeholder, ''), addBtn);
  };
  el.appendChild(addBtn);
}

// Shared upload helper for Edit Page inputs (takes the input element directly)
var _vpeUploadFileInput = null;
var _vpeUploadTarget    = null;
function _vpeUploadToInput(inputEl) {
  _vpeUploadTarget = inputEl;
  if (!_vpeUploadFileInput) {
    _vpeUploadFileInput = document.createElement('input');
    _vpeUploadFileInput.type = 'file';
    _vpeUploadFileInput.accept = 'image/*,video/mp4,video/webm,video/ogg,video/quicktime';
    _vpeUploadFileInput.style.display = 'none';
    document.body.appendChild(_vpeUploadFileInput);
    _vpeUploadFileInput.addEventListener('change', function() {
      var file = _vpeUploadFileInput.files[0];
      if (!file || !_vpeUploadTarget) return;
      _vpeUploadFileInput.value = '';
      var target = _vpeUploadTarget;
      var btn = target.parentNode && target.parentNode.querySelector('.ge-upload-btn');
      if (btn) { btn.disabled = true; btn.style.opacity = '.4'; }
      var fd = new FormData();
      fd.append('id', sheet_Id);
      fd.append('file', file);
      fetch(APP_BASE + 'push/uploadMedia.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(res) {
          if (btn) { btn.disabled = false; btn.style.opacity = ''; }
          if (res.url) { target.value = res.url; }
          else { alert('Upload failed: ' + (res.error || 'unknown')); }
        })
        .catch(function(e) {
          if (btn) { btn.disabled = false; btn.style.opacity = ''; }
          alert('Upload error: ' + e);
        });
    });
  }
  _vpeUploadFileInput.click();
}

// Render Image list — URL + upload button per row
function _vpeRenderImages() {
  var el   = document.getElementById('vpeImages');
  var vals = _vpeGetAll('Image').map(function(r) { return r.val; });
  while (vals.length < 2) vals.push('');
  el.innerHTML = '';
  var uploadIcon = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
    + '<polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/>'
    + '<path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg>';
  function makeImageRow(v) {
    var wrap = document.createElement('div');
    wrap.className = 'ge-url-wrap vpe-image-row';
    wrap.style.marginBottom = '.3rem';
    var inp = document.createElement('input');
    inp.type = 'url';
    inp.className = 'ge-input';
    inp.placeholder = 'https://…';
    inp.value = v || '';
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ge-upload-btn';
    btn.title = 'Upload image';
    btn.innerHTML = uploadIcon;
    btn.onclick = function() { _vpeUploadToInput(inp); };
    wrap.appendChild(inp);
    wrap.appendChild(btn);
    return wrap;
  }
  vals.forEach(function(v) { el.appendChild(makeImageRow(v)); });
  var addBtn = document.createElement('button');
  addBtn.className   = 'vpe-add-btn';
  addBtn.textContent = '+ Add';
  addBtn.type        = 'button';
  addBtn.onclick     = function() { el.insertBefore(makeImageRow(''), addBtn); };
  el.appendChild(addBtn);
}

// Render Video list (URL + label columns)
function _vpeRenderVideos() {
  var el   = document.getElementById('vpeVideos');
  var vals = _vpeGetAll('Video');
  if (!vals.length) vals = [{ val:'', extra:'' }];
  vals.push({ val:'', extra:'' });  // one extra blank row
  el.innerHTML = '';
  var uploadIcon = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
    + '<polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/>'
    + '<path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg>';
  function makeVideoRow(v) {
    var row = document.createElement('div');
    row.className = 'vpe-video-row';
    // URL wrapped with upload button
    var urlWrap = document.createElement('div');
    urlWrap.className = 'ge-url-wrap';
    var url = _vpeMakeInput('Video URL (https://…)', v.val, 'url');
    url.className += ' vpe-video-url';
    var upBtn = document.createElement('button');
    upBtn.type = 'button';
    upBtn.className = 'ge-upload-btn';
    upBtn.title = 'Upload video';
    upBtn.innerHTML = uploadIcon;
    upBtn.onclick = function() { _vpeUploadToInput(url); };
    urlWrap.appendChild(url);
    urlWrap.appendChild(upBtn);
    var lbl = _vpeMakeInput('Label (e.g. About the game)', v.extra);
    lbl.className += ' vpe-video-label';
    row.appendChild(urlWrap); row.appendChild(lbl);
    return row;
  }
  vals.forEach(function(v) { el.appendChild(makeVideoRow(v)); });
  var addBtn = document.createElement('button');
  addBtn.className   = 'vpe-add-btn';
  addBtn.textContent = '+ Add';
  addBtn.type        = 'button';
  addBtn.onclick     = function() {
    el.insertBefore(makeVideoRow({ val:'', extra:'' }), addBtn);
  };
  el.appendChild(addBtn);
}

// Populate all Edit Page fields from _vpCurrentRecords.
// Called both by vpOpenEdit() and by the direct-edit path.
function _vpPopulateEditFields() {
  document.getElementById('vpeProductImage').value  = _vpeGet('ProductImage');
  document.getElementById('vpeBggId').value         = _vpeGet('BggGameId');
  document.getElementById('vpeMinPlayers').value    = _vpeGet('MinPlayers');
  document.getElementById('vpeMaxPlayers').value    = _vpeGet('MaxPlayers');
  document.getElementById('vpeMinPlaytime').value   = _vpeGet('MinPlaytime');
  document.getElementById('vpeMaxPlaytime').value   = _vpeGet('MaxPlaytime');
  document.getElementById('vpePrice').value         = _vpeGet('Price');
  document.getElementById('vpeStock').value         = _vpeGet('Stock');
  document.getElementById('vpeWeight').value        = _vpeGet('Weight');
  document.getElementById('vpePitchImage').value    = _vpeGet('PitchImageUrl');
  document.getElementById('vpePitchDesc').value     = _vpeGet('PitchDescription');
  document.getElementById('vpeStep1').value         = _vpeGet('Step 1');
  document.getElementById('vpeStep2').value         = _vpeGet('Step 2');
  document.getElementById('vpeStep3').value         = _vpeGet('Step 3');
  document.getElementById('vpeSaveBtn').disabled    = false;
  document.getElementById('vpeSaveBtn').textContent = 'Save';
  _vpeRenderList('vpeDesigners', 'Designer',          'Name…',             2);
  _vpeRenderImages();
  _vpeRenderList('vpeBuyUrls',   'BuyUrl',             'https://…',        1);
  _vpeRenderList('vpeReviews',   'Review',             'https://…',        1);
  document.getElementById('vpeComponents').value =
    _vpeGetAll('Component').map(function(r) { return r.val; }).join('\n');
  _vpeRenderList('vpeFeatures',  'Feature',            'e.g. 2–4 players…', 2);
  _vpeRenderVideos();
}

function vpOpenEdit() {
  var panel  = document.getElementById('vpEditPanel');
  var overlay = document.getElementById('vpOverlay');

  _vpPopulateEditFields();

  // Switch overlay to editing state (wider dialog)
  overlay.classList.add('editing');

  // Animate panel open — use two rAF frames so layout is computed before transition
  panel.style.display   = 'block';
  panel.style.maxHeight = '0';
  panel.style.overflow  = 'hidden';
  requestAnimationFrame(function() {
    requestAnimationFrame(function() {
      panel.style.maxHeight = Math.max(panel.scrollHeight, 800) + 'px';
      // After animation, remove the cap — #vpScrollBody handles all scrolling
      setTimeout(function() {
        panel.style.maxHeight = 'none';
        panel.style.overflow  = 'visible';
      }, 420);
    });
  });

  document.getElementById('vpEditBtn').style.display     = 'none';
  document.getElementById('vpEditActions').style.display = 'flex';
  document.getElementById('vpDialogTitle').textContent   = 'Edit Page';
}

function vpCloseEdit() {
  // In direct-edit mode (opened straight from the card button), Cancel = close entire dialog
  if (_vpDirectEdit) {
    _vpDirectEdit = false;
    closeVpDialog();
    return;
  }
  var panel   = document.getElementById('vpEditPanel');
  var overlay = document.getElementById('vpOverlay');
  // Switch back to hidden+capped before animating closed
  panel.style.overflow  = 'hidden';
  panel.style.maxHeight = panel.offsetHeight + 'px';
  requestAnimationFrame(function() {
    requestAnimationFrame(function() {
      panel.style.maxHeight = '0';
      setTimeout(function() {
        panel.style.display = 'none';
        document.getElementById('vpScrollBody').scrollTop = 0;
      }, 390);
    });
  });
  overlay.classList.remove('editing');
  document.getElementById('vpEditBtn').style.display        = '';
  document.getElementById('vpEditActions').style.display    = 'none';
  document.getElementById('vpDialogTitle').textContent      = 'View Page';
}

function vpSaveEdit() {
  var btn = document.getElementById('vpeSaveBtn');
  btn.disabled = true;
  btn.textContent = 'Saving…';

  var rows = [];
  function addSingle(name, id) {
    var v = (document.getElementById(id).value || '').trim();
    if (v) rows.push({ name: name, value: v, extra: '' });
  }
  function addList(name, containerId) {
    document.querySelectorAll('#' + containerId + ' input.ge-input').forEach(function(inp) {
      var v = (inp.value || '').trim();
      if (v) rows.push({ name: name, value: v, extra: '' });
    });
  }

  addSingle('BggGameId',        'vpeBggId');
  addSingle('ProductImage',     'vpeProductImage');
  addSingle('MinPlayers',       'vpeMinPlayers');
  addSingle('MaxPlayers',       'vpeMaxPlayers');
  addSingle('MinPlaytime',      'vpeMinPlaytime');
  addSingle('MaxPlaytime',      'vpeMaxPlaytime');
  addList  ('Designer',         'vpeDesigners');
  addSingle('Price',            'vpePrice');
  addSingle('Stock',            'vpeStock');
  addSingle('Weight',           'vpeWeight');
  document.querySelectorAll('#vpeImages .vpe-image-row input').forEach(function(inp) {
    var v = inp.value.trim();
    if (v) rows.push({ name: 'Image', value: v, extra: '' });
  });
  addList  ('BuyUrl',           'vpeBuyUrls');
  addList  ('Review',           'vpeReviews');
  document.querySelectorAll('#vpeVideos .vpe-video-row').forEach(function(row) {
    var url = (row.querySelector('.vpe-video-url').value  || '').trim();
    var lbl = (row.querySelector('.vpe-video-label').value || '').trim();
    if (url) rows.push({ name: 'Video', value: url, extra: lbl });
  });
  document.getElementById('vpeComponents').value.split('\n').forEach(function(line) {
    var v = line.trim();
    if (v) rows.push({ name: 'Component', value: v, extra: '' });
  });
  addSingle('PitchImageUrl',    'vpePitchImage');
  addSingle('PitchDescription', 'vpePitchDesc');
  addList  ('Feature',          'vpeFeatures');
  addSingle('Step 1',           'vpeStep1');
  addSingle('Step 2',           'vpeStep2');
  addSingle('Step 3',           'vpeStep3');

  var fd = new FormData();
  fd.append('id',   sheet_Id);
  fd.append('game', _vpCurrentGame);
  fd.append('rows', JSON.stringify(rows));

  fetch(APP_BASE + 'push/updateGameTab.php', { method:'POST', body:fd })
    .then(function(r) { return r.json(); })
    .then(function(result) {
      btn.disabled = false;
      btn.textContent = 'Save';
      if (result.error) { alert('Save failed: ' + result.error); return; }
      // Create the page link if setup didn't get that far, so the PAGE button appears
      _vpEnsurePageToken(_vpCurrentGame);
      vpCloseEdit();
    })
    .catch(function(e) {
      btn.disabled = false;
      btn.textContent = 'Save';
      alert('Save failed: ' + e.message);
    });
}

// Inner publish pipeline: export → cache media → deploy → open.
// Called both by viewPageClick and by vpAddSheet after tab creation.
function _vpRunPublish(gameName) {
  vpLog('Exporting game data…', 'info');

  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/viewGame.php');
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function() {
    var result;
    try { result = JSON.parse(xhr.responseText); } catch(e) { result = null; }

    if (!result || result.error) {
      if (result && result.error === 'tab_not_found') {
        // Sheet tab missing — create it automatically and re-run the pipeline.
        vpLog('ℹ  Sheet tab not found — creating it…', 'info');
        vpAddSheet();
      } else {
        vpLog('✕  ' + ((result && result.error) || xhr.responseText || 'Unknown error'), 'error');
        vpDone();
      }
      return;
    }

    vpLog('✓  Game data exported (' + (result.records || 0) + ' fields)', 'ok');
    vpLog('Caching media…', 'info');

    var xhr2 = new XMLHttpRequest();
    xhr2.open('POST', APP_BASE + 'push/viewGameMedia.php');
    xhr2.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr2.onload = function() {
      var r2;
      try { r2 = JSON.parse(xhr2.responseText); } catch(e) { r2 = null; }
      var lines = (r2 && Array.isArray(r2.lines)) ? r2.lines : [];
      if (lines.length === 0) {
        vpLog('nothing to cache', 'skip');
      } else {
        lines.forEach(function(line) { vpLog(line, _vpMediaType(line)); });
      }
      _vpDeployAndOpen();
    };
    xhr2.onerror = function() {
      vpLog('⚠  Media cache skipped (network error)', 'skip');
      _vpDeployAndOpen();
    };
    xhr2.timeout = 90000;
    xhr2.ontimeout = function() {
      vpLog('⚠  Media cache skipped (timed out)', 'skip');
      _vpDeployAndOpen();
    };
    xhr2.send('id=' + encodeURIComponent(sheet_Id) + '&game=' + encodeURIComponent(gameName));
  };
  xhr.onerror = function() {
    vpLog('✕  Network error — could not reach the server.', 'error');
    vpDone();
  };
  xhr.timeout = 60000;
  xhr.ontimeout = function() {
    vpLog('✕  Timed out — server took too long to respond.', 'error');
    vpDone();
  };
  xhr.send('id=' + encodeURIComponent(sheet_Id) + '&game=' + encodeURIComponent(gameName));
}

function viewPageClick(btn) {
  var gameName = btn.getAttribute('data-game') || '';
  if (!gameName) return;
  _vpCurrentGame = gameName;
  _vpDirectEdit  = true;

  if (_vpCheckXhr) { try { _vpCheckXhr.abort(); } catch(e) {} _vpCheckXhr = null; }

  // Open the dialog immediately in editing state.
  // Log panel is visible while we contact the server; edit fields appear once data is ready.
  var overlay = document.getElementById('vpOverlay');
  document.getElementById('vpSummaryPanel').style.display = 'none';
  document.getElementById('vpLogPanel').style.display     = '';
  document.getElementById('vpLog').innerHTML              = '';
  document.getElementById('vpEditPanel').style.display    = 'none';
  document.getElementById('vpDialogTitle').textContent    = 'Edit Page';
  document.getElementById('vpDoneBtn').disabled           = true;
  document.getElementById('vpSyncBtn').style.display      = 'none';
  document.getElementById('vpViewPageBtn').style.display  = 'none';
  document.getElementById('vpEditBtn').style.display      = 'none';
  document.getElementById('vpEditActions').style.display  = 'flex';
  document.getElementById('vpeSaveBtn').disabled          = true;
  overlay.classList.add('open', 'editing');

  vpLog('Loading…', 'info');

  var checkUrl = APP_BASE + 'push/checkGameJson.php'
               + '?id='   + encodeURIComponent(sheet_Id)
               + '&game=' + encodeURIComponent(gameName)
               + '&v='    + Date.now();
  var xhr = new XMLHttpRequest();
  _vpCheckXhr = xhr;
  xhr.open('GET', checkUrl);
  xhr.onload = function() {
    if (xhr !== _vpCheckXhr) return;
    _vpCheckXhr = null;
    var result; try { result = JSON.parse(xhr.responseText); } catch(e) { result = null; }
    if (result && result.exists) {
      // Game JSON exists — load it and show the edit fields directly.
      var safeName = gameName.replace(/\//g, '-').replace(/\\/g, '-');
      var fileUrl  = APP_BASE + 'sheets/' + sheet_Id + '/game-' + safeName + '-en.json';
      var xhrJ = new XMLHttpRequest();
      xhrJ.open('GET', fileUrl + '?v=' + Date.now());
      xhrJ.onload = function() {
        var data = [];
        if (xhrJ.status >= 200 && xhrJ.status < 300) {
          try { data = JSON.parse(xhrJ.responseText); } catch(e) {}
        }
        _vpCurrentRecords = data;
        _vpPopulateEditFields();
        _vpEnsurePageToken(gameName);   // game data exists → make sure the page link does too
        document.getElementById('vpLogPanel').style.display = 'none';
        var panel = document.getElementById('vpEditPanel');
        panel.style.display   = 'block';
        panel.style.maxHeight = 'none';
        panel.style.overflow  = 'visible';
        document.getElementById('vpDoneBtn').disabled  = false;
        document.getElementById('vpeSaveBtn').disabled = false;
      };
      xhrJ.onerror = function() {
        _vpCurrentRecords = [];
        _vpPopulateEditFields();
        document.getElementById('vpLogPanel').style.display = 'none';
        var panel = document.getElementById('vpEditPanel');
        panel.style.display   = 'block';
        panel.style.maxHeight = 'none';
        panel.style.overflow  = 'visible';
        document.getElementById('vpDoneBtn').disabled  = false;
        document.getElementById('vpeSaveBtn').disabled = false;
      };
      xhrJ.send();
    } else {
      // No game JSON yet — create the sheet tab and run the publish pipeline.
      // The log output shows progress; edit fields open automatically when done.
      _vpAutoOpenEdit = true;
      document.getElementById('vpLog').innerHTML = '';
      document.getElementById('vpDialogTitle').textContent = 'Setting Up Page…';
      vpAddSheet();
    }
  };
  xhr.onerror = function() {
    if (xhr !== _vpCheckXhr) return;
    _vpCheckXhr = null;
    vpLog('Could not reach server.', 'error');
    document.getElementById('vpDoneBtn').disabled  = false;
    document.getElementById('vpeSaveBtn').disabled = false;
  };
  xhr.send();
}

// User clicked SYNC — keep summary visible, show log below it, and run the pipeline.
function vpDoSync() {
  document.getElementById('vpLogPanel').style.display = '';
  document.getElementById('vpLog').innerHTML = '';
  document.getElementById('vpSyncBtn').disabled     = true;
  document.getElementById('vpViewPageBtn').disabled = true;
  document.getElementById('vpDoneBtn').disabled     = true;
  document.getElementById('vpEditBtn').disabled     = true;
  document.getElementById('vpDialogTitle').textContent = 'Updating Game Info Page';
  _vpRunPublish(_vpCurrentGame);
}

// Called when the user clicks Add Sheet in the VP dialog.
function vpAddSheet() {
  var gameName = _vpCurrentGame;
  if (!gameName) return;
  document.getElementById('vpAddSheetBtn').style.display = 'none';
  document.getElementById('vpDoneBtn').disabled          = true;
  document.getElementById('vpSyncBtn').disabled          = true;
  document.getElementById('vpViewPageBtn').disabled      = true;
  document.getElementById('vpLogPanel').style.display    = '';
  document.getElementById('vpLog').innerHTML             = '';
  vpLog('Creating sheet "' + gameName + '"…', 'info');

  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/createGameTab.php');
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function() {
    var result;
    try { result = JSON.parse(xhr.responseText); } catch(e) { result = null; }
    if (!result || result.error) {
      if (result && result.error === 'tab_exists') {
        vpLog('ℹ  Sheet "' + (result.name || gameName) + '" already exists — syncing…', 'info');
        _vpRunPublish(gameName);
      } else {
        vpLog('✕  ' + ((result && result.error) || xhr.responseText || 'Unknown error'), 'error');
        vpDone();
      }
      return;
    }
    vpLog('✓  Sheet "' + (result.tab || gameName) + '" created', 'ok');
    _vpRunPublish(gameName);
  };
  xhr.onerror = function() {
    vpLog('✕  Network error — could not create sheet.', 'error');
    vpDone();
  };
  xhr.timeout = 60000;
  xhr.ontimeout = function() {
    vpLog('✕  Timed out — sheet creation took too long.', 'error');
    vpDone();
  };
  xhr.send('id=' + encodeURIComponent(sheet_Id) + '&game=' + encodeURIComponent(gameName));
}

// ── Game Edit dialog ──────────────────────────────────
var _gameEditCtx = {};   // { origName, isNew }

function editGameClick(btn) {
  var gameName = btn.getAttribute('data-game') || '';
  openGameEditDialog(gameName, false);
}

function openNewGameDialog() {
  if (!_requireAuth()) return;
  openGameEditDialog('', true);
}

function openGameEditDialog(gameName, isNew) {
  if (!_requireAuth()) return;
  _gameEditCtx = { origName: gameName, isNew: !!isNew };
  var g = isNew ? {} : (gamesIndex[gameName] || {});

  document.getElementById('gameEditHeading').textContent = isNew ? 'New Game' : 'Edit Game';
  _setupDesignerCombos();
  _setupStatusCombo();

  // Helper: try several field name variants in g
  function gfield() {
    for (var i = 0; i < arguments.length; i++) {
      var v = g[arguments[i]]; if (v) return v;
    }
    return '';
  }

  document.getElementById('geGameName').value  = isNew ? '' : (g.Name || gameName);
  document.getElementById('geTagline').value      = isNew ? '' : gfield('Tagline', 'Tag Line', 'SubTitle', 'Subtitle');
  document.getElementById('geDescription').value  = isNew ? '' : gfield('Description');
  document.getElementById('geDesigner1').value = isNew ? '' : gfield('Designer1', 'Designer 1');
  document.getElementById('geDesigner2').value = isNew ? '' : gfield('Designer2', 'Designer 2');
  document.getElementById('geDesigner3').value = isNew ? '' : gfield('Designer3', 'Designer 3');
  document.getElementById('geDesigner4').value = isNew ? '' : gfield('Designer4', 'Designer 4');
  document.getElementById('geStatus').value         = isNew ? '' : gfield('Status');
  document.getElementById('geDateStarted').value   = isNew ? '' : _toDateInput(gfield('Date Started',  'DateStarted',  'Start Date',     'StartDate'));
  document.getElementById('geDateSigned').value    = isNew ? '' : _toDateInput(gfield('Date Signed',   'DateSigned',   'Signed Date',    'SignedDate'));
  document.getElementById('geDatePublished').value = isNew ? '' : _toDateInput(gfield('Date Published','DatePublished','Published Date', 'PublishedDate'));
  document.getElementById('geRules').value     = isNew ? '' : gfield('Rules',     'Rules URL',    'RulesURL');
  document.getElementById('gePlay').value      = isNew ? '' : gfield('Play',      'Play URL',     'PlayURL');
  document.getElementById('gePrint').value     = isNew ? '' : gfield('Print',     'Print URL',    'PrintURL');
  document.getElementById('geSellsheet').value = isNew ? '' : gfield('Sellsheet', 'Sellsheet URL','SellsheetURL');
  document.getElementById('geView').value      = isNew ? '' : gfield('BGG',       'View URL',     'BGG / View URL', 'ViewURL', 'View');
  document.getElementById('geVideo').value     = isNew ? '' : gfield('Video',     'Video URL',    'VideoURL');
  document.getElementById('geImage').value     = isNew ? '' : _extractImageUrl(gfield('Image URL', 'ImageURL', 'Image'));

  document.getElementById('geSaveBtn').disabled    = false;
  document.getElementById('geSaveBtn').textContent = isNew ? 'Add Game' : 'Save';
  var _geDelBtn = document.getElementById('geDeleteBtn');
  if (_geDelBtn) { _geDelBtn.style.display = isNew ? 'none' : ''; _geDelBtn.disabled = false; _geDelBtn.textContent = 'Delete'; }
  cancelGameDelete();
  cancelGameRename();
  var _ged = document.getElementById('gameEditOverlay').querySelector('.game-edit-dialog');
  takeDialogSnapshot(_ged);
  document.getElementById('gameEditOverlay').classList.add('open');
  setTimeout(function() { document.getElementById('geGameName').focus(); }, 60);
}

function closeGameEditDialog() {
  document.getElementById('gameEditOverlay').classList.remove('open');
}

var _gePendingRename = null;
function confirmGameDelete() {
  document.getElementById('geActions').style.display        = 'none';
  document.getElementById('geConfirmActions').style.display = '';
}
function cancelGameDelete() {
  document.getElementById('geConfirmActions').style.display = 'none';
  document.getElementById('geActions').style.display        = '';
}
function _showRenameConfirm(fn) {
  _gePendingRename = fn;
  document.getElementById('geActions').style.display        = 'none';
  document.getElementById('geRenameActions').style.display  = '';
  document.getElementById('geRenameConfirmBtn').disabled    = false;
  document.getElementById('geRenameConfirmBtn').textContent = 'Save';
}
function cancelGameRename() {
  _gePendingRename = null;
  document.getElementById('geRenameActions').style.display = 'none';
  document.getElementById('geActions').style.display       = '';
  var btn = document.getElementById('geSaveBtn');
  if (btn) { btn.disabled = false; btn.textContent = 'Save'; }
}
function submitGameDelete() {
  var name = _gameEditCtx && _gameEditCtx.origName;
  if (!name) return;
  var btn = document.getElementById('geDeleteConfirmBtn');
  if (btn) { btn.disabled = true; btn.textContent = 'Deleting…'; }
  var fd = new FormData();
  fd.append('id', sheet_Id);
  fd.append('game', name);
  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/deleteGame.php');
  xhr.onload = function() {
    var r; try { r = JSON.parse(xhr.responseText); } catch(e) { r = null; }
    if (r && r.ok) {
      delete gamesIndex[name];
      allPitches = allPitches.filter(function(p) { return p.Game !== name; });
      closeGameEditDialog();
      buildView();
    } else {
      if (btn) { btn.disabled = false; btn.textContent = 'Delete'; }
      cancelGameDelete();
      showError((r && r.error) ? r.error : 'Could not delete game.');
    }
  };
  xhr.onerror = function() {
    if (btn) { btn.disabled = false; btn.textContent = 'Delete'; }
    cancelGameDelete();
    showError('Network error.');
  };
  xhr.send(fd);
}

// After a token is freshly created, patch the card in-place so the button
// label and footer pill update without a full page reload.
// Make sure the game has its public page link (shares/pitch-game-view token) and
// that the card shows "Edit Page" + the PAGE button. Safe to call repeatedly.
function _vpEnsurePageToken(gameName, cb) {
  if (!gameName || GAME_PAGE_TOKENS[gameName]) { if (cb) cb(); return; }
  var fd = new FormData();
  fd.append('id',   sheet_Id);
  fd.append('game', gameName);
  fetch(APP_BASE + 'push/createGameView.php', { method: 'POST', body: fd })
    .then(function(r) { return r.json(); })
    .then(function(res) {
      var tok = (res && res.viewUrl) ? (res.viewUrl.split('/game/')[1] || '') : '';
      if (tok) {
        GAME_PAGE_TOKENS[gameName] = tok;
        _patchCardAfterPageEnabled(gameName, tok);
      }
      if (cb) cb();
    })
    .catch(function() { if (cb) cb(); });
}

function _patchCardAfterPageEnabled(gameName, token) {
  var card = document.querySelector('.card[data-game="' + gameName.replace(/"/g, '\\"') + '"]');
  if (!card) return;

  // 1. Change sub-bar button "Enable Page" → "Edit Page"
  var btns = card.querySelectorAll('.game-action-btn[onclick*="viewPageClick"]');
  btns.forEach(function(b) { b.textContent = 'Edit Page'; });

  // 2. Add "Page" pill to the footer action row
  var pageUrl = LINK_BASE + 'game/' + token;
  var row = card.querySelector('.game-action-row');
  if (row) {
    // Only add if not already present
    if (!row.querySelector('[href="' + pageUrl + '"]')) {
      var pill = document.createElement('a');
      pill.className = 'game-link-btn';
      pill.href = pageUrl;
      pill.target = '_blank';
      pill.rel = 'noopener noreferrer';
      pill.textContent = 'Page';
      row.appendChild(pill);
    }
  } else {
    // Footer row didn't exist yet — create it
    var newRow = document.createElement('div');
    newRow.className = 'game-action-row';
    newRow.innerHTML = '<a class="game-link-btn" href="' + escHtml(pageUrl) +
      '" target="_blank" rel="noopener noreferrer">Page</a>';
    card.appendChild(newRow);
  }
}

// Hidden file input reused for all upload buttons
var _geUploadInput = null;
var _geUploadTargetId = null;

function geUploadClick(inputId) {
  _geUploadTargetId = inputId;
  if (!_geUploadInput) {
    _geUploadInput = document.createElement('input');
    _geUploadInput.type = 'file';
    _geUploadInput.accept = 'image/*,video/mp4,video/webm,application/pdf';
    _geUploadInput.style.display = 'none';
    document.body.appendChild(_geUploadInput);
    _geUploadInput.addEventListener('change', function() {
      var file = _geUploadInput.files[0];
      if (!file || !_geUploadTargetId) return;
      _geUploadInput.value = '';
      var btn = document.querySelector('#gameEditOverlay [onclick*="' + _geUploadTargetId + '"]');
      if (btn) { btn.disabled = true; btn.style.opacity = '.4'; }
      var fd = new FormData();
      fd.append('id', sheet_Id);
      fd.append('file', file);
      fetch(APP_BASE + 'push/uploadMedia.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(res) {
          if (btn) { btn.disabled = false; btn.style.opacity = ''; }
          if (res.url) {
            var el = document.getElementById(_geUploadTargetId);
            if (el) { el.value = res.url; el.dispatchEvent(new Event('input')); }
          } else {
            alert('Upload failed: ' + (res.error || 'unknown error'));
          }
        })
        .catch(function(err) {
          if (btn) { btn.disabled = false; btn.style.opacity = ''; }
          alert('Upload error: ' + err);
        });
    });
  }
  _geUploadInput.click();
}

function submitGameEdit() {
  var btn    = document.getElementById('geSaveBtn');
  var isNew  = _gameEditCtx.isNew;
  btn.disabled = true;
  btn.textContent = isNew ? 'Adding…' : 'Saving…';

  // Parse designer fields: strip embedded emails, update inputs to show name only
  var _dParsed = ['geDesigner1','geDesigner2','geDesigner3','geDesigner4'].map(function(id) {
    var el = document.getElementById(id);
    var p  = _parsePerson(el.value.trim());
    el.value = p.name;
    return p;
  });

  var payload = {
    orig_name:  _gameEditCtx.origName,
    name:       document.getElementById('geGameName').value.trim(),
    tagline:         document.getElementById('geTagline').value.trim(),
    description:     document.getElementById('geDescription').value.trim(),
    status:          document.getElementById('geStatus').value.trim(),
    date_started:    document.getElementById('geDateStarted').value.trim(),
    date_signed:     document.getElementById('geDateSigned').value.trim(),
    date_published:  document.getElementById('geDatePublished').value.trim(),
    designer1:  _dParsed[0].name,
    designer2:  _dParsed[1].name,
    designer3:  _dParsed[2].name,
    designer4:  _dParsed[3].name,
    rules:      document.getElementById('geRules').value.trim(),
    play:       document.getElementById('gePlay').value.trim(),
    print:      document.getElementById('gePrint').value.trim(),
    sellsheet:  document.getElementById('geSellsheet').value.trim(),
    view:       document.getElementById('geView').value.trim(),
    video:      document.getElementById('geVideo').value.trim(),
    image:      document.getElementById('geImage').value.trim()
  };

  if (!payload.name) {
    showError('Game name is required.');
    btn.disabled = false;
    btn.textContent = isNew ? 'Add Game' : 'Save';
    return;
  }

  // Uniqueness check: new name must not already exist (for both new games and renames)
  var _nameConflict = payload.name !== _gameEditCtx.origName && !!gamesIndex[payload.name];
  if (isNew && gamesIndex[payload.name]) _nameConflict = true;
  if (_nameConflict) {
    showError('A game named "' + payload.name + '" already exists.');
    btn.disabled = false;
    btn.textContent = isNew ? 'Add Game' : 'Save';
    return;
  }

  function doSave() {
    // Hide rename confirm row if it was showing, re-disable Save
    document.getElementById('geRenameActions').style.display = 'none';
    document.getElementById('geActions').style.display       = '';
    btn.disabled = true;
    btn.textContent = isNew ? 'Adding…' : 'Saving…';
    var rBtn = document.getElementById('geRenameConfirmBtn');
    if (rBtn) { rBtn.disabled = true; rBtn.textContent = 'Saving…'; }
    var endpoint = isNew ? 'push/addGame.php' : 'push/updateGame.php';
    var body = 'id=' + encodeURIComponent(sheet_Id);
    for (var k in payload) body += '&' + k + '=' + encodeURIComponent(payload[k]);

    var xhr = new XMLHttpRequest();
    xhr.open('POST', APP_BASE + endpoint);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
      btn.disabled = false;
      btn.textContent = isNew ? 'Add Game' : 'Save';
      var result;
      try { result = JSON.parse(xhr.responseText); } catch(e) { result = null; }
      if (result && result.ok) {
        // Diagnostic: warn if gadd.py found headers but wrote nothing (column name mismatch)
        if (typeof result.non_empty_fields === 'number' && result.non_empty_fields === 0) {
          console.warn('[addGame] gadd.py ok but 0 non-empty fields written.',
            'Tab:', result.sheet, 'Headers:', result.headers, 'Row:', result.written);
          showError('Warning: the game row was appended but all fields were blank.\n\n' +
                'Column headers found in the sheet:\n' +
                JSON.stringify(result.headers) + '\n\n' +
                'This usually means the "games" tab column names do not match.\n' +
                '(See browser console for full details.)');
          closeGameEditDialog();
          return;
        }
        console.log('[addGame] ok — tab:', result.sheet,
                    'fields written:', result.non_empty_fields,
                    'headers:', result.headers, 'row:', result.written);
        // Update gamesIndex in memory
        var oldName = _gameEditCtx.origName;
        var newName = payload.name;
        if (!gamesIndex[newName]) gamesIndex[newName] = {};
        var entry = gamesIndex[newName];
        entry.Name                = newName;
        entry.Tagline             = payload.tagline;
        entry.Description         = payload.description;
        entry.Status              = payload.status;
        entry['Date Started']     = payload.date_started;
        entry['Date Signed']      = payload.date_signed;
        entry['Date Published']   = payload.date_published;
        entry.Designer1           = payload.designer1;
        entry.Designer2  = payload.designer2;
        entry.Designer3  = payload.designer3;
        entry.Designer4  = payload.designer4;
        entry.Rules      = payload.rules;
        entry.Play       = payload.play;
        entry.Print      = payload.print;
        entry.Sellsheet  = payload.sellsheet;
        entry.View       = payload.view;
        entry.Video      = payload.video;
        entry['Image URL'] = payload.image;
        Object.keys(PB_GAME_ALIASES).forEach(function(col) { (PB_GAME_ALIASES[col] || []).forEach(function(a) { if (a in entry) entry[a] = entry[col]; }); });
        if (!isNew && newName !== oldName) {
          delete gamesIndex[oldName];
          allPitches.forEach(function(r) { if (r.Game === oldName) r.Game = newName; });
        }
        var _vs = saveViewState();
        buildSummary(allPitches);
        buildView();
        restoreViewState(_vs);
        closeGameEditDialog();
        // For new games, create the per-game Google Sheet tab in the background
        if (isNew) {
          var _gtFd = new FormData();
          _gtFd.append('id',   sheet_Id);
          _gtFd.append('game', payload.name);
          fetch(APP_BASE + 'push/createGameTab.php', { method: 'POST', body: _gtFd })
            .catch(function() {}); // fire-and-forget; failure is non-fatal
        }
      } else {
        showError('Error: ' + ((result && result.error) || (isNew ? 'Could not add game.' : 'Could not update game.')));
      }
    };
    xhr.onerror = function() {
      btn.disabled = false;
      btn.textContent = isNew ? 'Add Game' : 'Save';
      showError('Network error — could not save.');
    };
    xhr.send(body);
  }

  // Save any new designer names (with optional extracted email) to the people sheet first
  var newDesigners = _dParsed.filter(function(p, i, arr) {
    return p.name && !isKnownPerson(p.name) &&
           arr.findIndex(function(q) { return q.name === p.name; }) === i;
  });

  function saveNextDesigner(queue) {
    if (!queue.length) { doSave(); return; }
    var person = queue[0]; var rest = queue.slice(1);
    btn.textContent = 'Saving "' + person.name + '"…';
    var pxhr = new XMLHttpRequest();
    pxhr.open('POST', APP_BASE + 'push/addPerson.php');
    pxhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    pxhr.onload = function() {
      var res; try { res = JSON.parse(pxhr.responseText); } catch(e) { res = null; }
      if (res && res.ok) {
        peopleIndex[person.name + '|'] = person.email || '';
        if (!peopleData[person.name]) peopleData[person.name] = { Name: person.name, Email: person.email || '', Company: '', Role: '', Notes: '' };
        saveNextDesigner(rest);
      } else {
        btn.disabled = false; btn.textContent = isNew ? 'Add Game' : 'Save';
        showError('Error saving designer "' + person.name + '": ' + ((res && res.error) || 'Unknown error'));
      }
    };
    pxhr.onerror = function() {
      btn.disabled = false; btn.textContent = isNew ? 'Add Game' : 'Save';
      showError('Network error — could not save designer.');
    };
    pxhr.send(
      'id='      + encodeURIComponent(sheet_Id) +
      '&name='   + encodeURIComponent(person.name) +
      '&email='  + encodeURIComponent(person.email || '') +
      '&company='
    );
  }

  var _isRename = !isNew && payload.name !== _gameEditCtx.origName;
  if (_isRename) {
    btn.disabled = false;
    btn.textContent = 'Save';
    _showRenameConfirm(function() { saveNextDesigner(newDesigners); });
  } else {
    saveNextDesigner(newDesigners);
  }
}

// Close dialogs on Escape (outermost-first priority)
document.addEventListener('keydown', function(ev) {
  if (ev.key !== 'Escape') return;
  var el, d;
  // Collab auth overlay
  if (document.getElementById('collabAuthOverlay') &&
      document.getElementById('collabAuthOverlay').classList.contains('open')) { forceCloseCollabAuthDialog(); return; }
  // Info-only overlays — always close
  if (document.getElementById('reloadLogOverlay').classList.contains('open') &&
      !document.getElementById('reloadLogCloseBtn').disabled)                { closeReloadLogDialog();        return; }
  if (document.getElementById('vpOverlay').classList.contains('open'))       { closeVpDialog();              return; }
  if (document.getElementById('shareUrlOverlay').classList.contains('open')) { closeShareUrlDialog();         return; }
  if (document.getElementById('errOverlay').classList.contains('open'))      { closeErrDialog();              return; }
  if (document.getElementById('compInfoOverlay').classList.contains('open')) { closeCompendiumInfoDialog();   return; }
  // Data-entry overlays — guard if dirty
  el = document.getElementById('profileOverlay');
  if (el.classList.contains('open'))       { closeProfileDialog(); return; }
  if (document.getElementById('pbSettingsOverlay').classList.contains('open')) { closePbSettings(); return; }
  el = document.getElementById('diOverlay');
  if (el.classList.contains('open'))       { d = el.querySelector('.di-dialog');        if (hasDialogData(d)) shakeDialog(d); else closeDiDialog();       return; }
  el = document.getElementById('gameEditOverlay');
  if (el.classList.contains('open'))       { d = el.querySelector('.game-edit-dialog'); if (hasDialogData(d)) shakeDialog(d); else closeGameEditDialog(); return; }
  el = document.getElementById('addNewOverlay');
  if (el.classList.contains('open'))       { d = el.querySelector('.add-new-dialog');   if (hasDialogData(d)) shakeDialog(d); else closeAddNew();          return; }
  el = document.getElementById('addEntryOverlay');
  if (el.classList.contains('open'))       { d = el.querySelector('.add-entry-dialog'); if (hasDialogData(d)) shakeDialog(d); else closeAddDialog();       return; }
  el = document.getElementById('notesOverlay');
  if (el.classList.contains('open'))       { d = el.querySelector('.notes-dialog');     if (hasDialogData(d)) shakeDialog(d); else closeNotesDialog();     return; }
});

// ── Add Entry ─────────────────────────────────────────
var _addCtx = {};       // { game, publisher, contact, locked }
var _addNewMode = '';   // 'publisher' | 'contact'

// ── Publisher / Contact helpers ───────────────────────
function getPublisherList() {
  var pubs = {};
  allPitches.forEach(function(r) { if (r.Publisher) pubs[r.Publisher] = 1; });
  Object.keys(peopleIndex).forEach(function(key) {
    var co = key.split('|')[1]; if (co) pubs[co] = 1;
  });
  Object.keys(peopleData).forEach(function(n) {
    var co = (peopleData[n].Company || '').trim(); if (co) pubs[co] = 1;
  });
  // Merge in Compendium publishers (no duplicates) when code is set
  if (_validCompCode()) {
    Object.keys(COMPENDIUM_PUBS).forEach(function(k) {
      var name = COMPENDIUM_PUBS[k].publisher || '';
      if (name) pubs[name] = 1;
    });
  }
  return Object.keys(pubs).sort(function(a,b){ return a.localeCompare(b); });
}

function _isContactUrl(s) { return /^https?:\/\//i.test((s||'').trim()); }
function getContactsForPublisher(publisher) {
  var contacts = {};
  allPitches.forEach(function(r) {
    if (r.Publisher === publisher && r.Contact && r.Contact !== '(Unknown)') {
      if (!_isContactUrl(r.Contact)) contacts[r.Contact] = 1;
    }
  });
  Object.keys(peopleIndex).forEach(function(key) {
    var parts = key.split('|');
    if (parts[1] === publisher && parts[0]) contacts[parts[0]] = 1;
  });
  // peopleIndex only holds people with an email — include everyone at this company
  Object.keys(peopleData).forEach(function(n) {
    if (n && (peopleData[n].Company || '').trim() === publisher) contacts[n] = 1;
  });
  return Object.keys(contacts).sort(function(a,b){ return a.localeCompare(b); });
}

// ── Combobox implementation ───────────────────────────
var _combosReady = false;

function _comboInit(inputId, dropId, getItems, onSelect, renderItem) {
  var inp  = document.getElementById(inputId);
  var drop = document.getElementById(dropId);
  if (!inp || !drop) return;
  var _ai = -1;   // active dropdown index

  function renderDrop(q) {
    if (inp.disabled) return;
    if (q === undefined) q = inp.value.trim().toLowerCase();
    var allItems = getItems();
    // When filtering, skip separators; when showing all, keep them (but strip leading/trailing)
    var items;
    if (q) {
      items = allItems.filter(function(s) {
        return s !== '---' && s.toLowerCase().indexOf(q) !== -1;
      });
    } else {
      // Remove leading/trailing separators
      items = allItems.slice();
      while (items.length && items[0] === '---') items.shift();
      while (items.length && items[items.length - 1] === '---') items.pop();
    }
    if (!items.length) { closeDrop(); return; }
    _ai = -1;
    drop.innerHTML = '';
    items.forEach(function(item) {
      var div = document.createElement('div');
      if (item === '---') {
        div.className = 'combo-sep';
      } else {
        div.className = 'combo-opt';
        div.dataset.value = item;
        if (renderItem) { renderItem(div, item); } else { div.textContent = item; }
        div.addEventListener('mousedown', function(e) {
          e.preventDefault();   // keep focus on input
          inp.value = item;
          closeDrop();
          if (onSelect) onSelect(item);
        });
      }
      drop.appendChild(div);
    });
    drop.classList.add('open');
  }
  function closeDrop() { drop.classList.remove('open'); _ai = -1; }
  function moveActive(dir) {
    var opts = drop.querySelectorAll('.combo-opt');
    if (!opts.length) return;
    _ai = Math.max(0, Math.min(opts.length - 1, _ai + dir));
    opts.forEach(function(o, i) {
      o.classList.toggle('active', i === _ai);
      if (i === _ai) o.scrollIntoView({ block: 'nearest' });
    });
  }
  inp.addEventListener('input', function() { renderDrop(); });
  inp.addEventListener('focus', function() {
    inp.select();      // select existing text so typing replaces it
    renderDrop('');    // show all options regardless of current value
  });
  inp.addEventListener('blur',   function() { setTimeout(closeDrop, 150); });
  inp.addEventListener('keydown', function(e) {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      if (!drop.classList.contains('open')) renderDrop(); else moveActive(1);
    } else if (e.key === 'ArrowUp') {
      e.preventDefault(); moveActive(-1);
    } else if (e.key === 'Enter') {
      var opts = drop.querySelectorAll('.combo-opt');
      if (_ai >= 0 && opts[_ai]) {
        e.preventDefault();
        var val = opts[_ai].dataset.value || opts[_ai].textContent;
        inp.value = val;
        closeDrop();
        if (onSelect) onSelect(val);
      }
    } else if (e.key === 'Escape') { closeDrop(); }
  });
}

function _setupCombos() {
  if (_combosReady) return;
  _combosReady = true;
  _comboInit('addPublisherInput', 'pubComboDrop',
    function() { return getPublisherList(); },
    function(item) {
      // Publisher chosen → clear contact, then fill from Compendium contact_info if available
      var contactInp = document.getElementById('addContactInput');
      contactInp.value = '';
      if (_validCompCode()) {
        var ck = (item || '').toLowerCase();
        var cpub = COMPENDIUM_PUBS[ck];
        if (!cpub) {
          var cks = Object.keys(COMPENDIUM_PUBS);
          for (var i = 0; i < cks.length; i++) {
            if (ck.indexOf(cks[i]) !== -1 || cks[i].indexOf(ck) !== -1) { cpub = COMPENDIUM_PUBS[cks[i]]; break; }
          }
        }
        if (cpub && cpub.contact_info) {
          var emailMatch = cpub.contact_info.match(/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/);
          if (emailMatch) contactInp.value = emailMatch[0];
        }
      }
    },
    function(div, item) {
      var span = document.createElement('span');
      span.textContent = item;
      div.appendChild(span);
      // Badge for Compendium publishers (exact then partial match)
      var ck = item.toLowerCase(), hasComp = !!COMPENDIUM_PUBS[ck];
      if (!hasComp) {
        var cks = Object.keys(COMPENDIUM_PUBS);
        for (var i = 0; i < cks.length; i++) {
          if (ck.indexOf(cks[i]) !== -1 || cks[i].indexOf(ck) !== -1) { hasComp = true; break; }
        }
      }
      if (hasComp) {
        var badge = document.createElement('span');
        badge.className = 'combo-comp-badge';
        var bimg = document.createElement('img');
        bimg.src = CE_LOGO_SRC;
        bimg.alt = 'Cardboard Edison';
        badge.appendChild(bimg);
        div.appendChild(badge);
      }
    });
  _comboInit('addContactInput', 'contactComboDrop',
    function() {
      var pub = (document.getElementById('addPublisherInput') || {}).value || '';
      return getContactsForPublisher(pub.trim());
    },
    null,
    function(div, name) { div.textContent = name; });
  // Typing in publisher field also clears contact
  var pubInp = document.getElementById('addPublisherInput');
  if (pubInp) {
    pubInp.addEventListener('input', function() {
      document.getElementById('addContactInput').value = '';
    });
  }
}

function populatePublishers(selected) {
  var inp = document.getElementById('addPublisherInput');
  if (inp) inp.value = selected || '';
}

function populateContacts(publisher, selected) {
  var inp = document.getElementById('addContactInput');
  if (inp) inp.value = selected || '';
}

function onPublisherChange() {
  // kept for compatibility
  document.getElementById('addContactInput').value = '';
}

// ── Publisher info helper ─────────────────────────────
// Returns all people whose Company matches the publisher name.
// Uses peopleData (all named people) rather than peopleIndex (only people
// with an Email set) so contacts without an email are not silently dropped.
function getPubInfo(publisher) {
  var contacts = [];
  var seen     = {};
  Object.keys(peopleData).forEach(function(name) {
    var person  = peopleData[name];
    var company = (person.Company || '').trim();
    if (company === publisher && name && !seen[name]) {
      seen[name] = true;
      contacts.push({ name: name, email: person.Email || '' });
    }
  });
  return contacts;
}

// ── Game combobox (New Pitch from Publisher view) ─────
var _gameComboReady = false;
function _setupGameCombo() {
  if (_gameComboReady) return;
  _gameComboReady = true;
  _comboInit('addGameInput', 'gameComboDrop', function() {
    return Object.keys(gamesIndex).sort(function(a,b){ return a.localeCompare(b); });
  }, null);
}

function openNewPitchDialog(publisher, contact) {
  if (!_requireAuth()) return;
  _setupGameCombo();
  openAddDialog('', publisher, contact || '', true);
}

// ── Designer combobox helpers ─────────────────────────
function _parsePerson(raw) {
  var m = (raw || '').match(/(\S+@\S+\.\S+)/);
  if (!m) return { name: (raw || '').trim(), email: '' };
  var email = m[1];
  // Remove the email, then strip any separator chars (comma, pipe, whitespace)
  // that may surround the name — e.g. "Jane, jane@co.com" or "Jane | jane@co.com"
  var name  = raw.replace(email, '').replace(/[\s,|]+$/, '').replace(/^[\s,|]+/, '').trim();
  return { name: name || (raw || '').trim(), email: email };
}

function getAllPersonNames() {
  var names = {};
  // From people sheet (peopleIndex keys are "Name|Company")
  Object.keys(peopleIndex).forEach(function(key) {
    var n = key.split('|')[0]; if (n) names[n] = 1;
  });
  Object.keys(peopleData).forEach(function(n) { if (n) names[n] = 1; });   // incl. people without email
  // Also include designers already in gamesIndex
  Object.keys(gamesIndex).forEach(function(game) {
    var g = gamesIndex[game];
    ['Designer1','Designer2','Designer3','Designer4'].forEach(function(f) {
      var d = (g[f] || '').trim(); if (d) names[d] = 1;
    });
  });
  return Object.keys(names).sort(function(a,b){ return a.localeCompare(b); });
}

function isKnownPerson(name) {
  if (!name) return true;
  var lc = name.toLowerCase();
  if (Object.keys(peopleData).some(function(n) { return n.toLowerCase() === lc; })) return true;
  var keys = Object.keys(peopleIndex);
  for (var i = 0; i < keys.length; i++) {
    if (keys[i].split('|')[0].toLowerCase() === lc) return true;
  }
  var gnames = Object.keys(gamesIndex);
  for (var j = 0; j < gnames.length; j++) {
    var g = gamesIndex[gnames[j]];
    if (['Designer1','Designer2','Designer3','Designer4'].some(function(f){
      return (g[f]||'').trim().toLowerCase() === lc;
    })) return true;
  }
  return false;
}

var _designerCombosReady = false;
function _setupDesignerCombos() {
  if (_designerCombosReady) return;
  _designerCombosReady = true;
  ['geDesigner1','geDesigner2','geDesigner3','geDesigner4'].forEach(function(id) {
    _comboInit(id, id + 'Drop', getAllPersonNames, null);
  });
}

// Game-level status options (Add/Edit Game dialog)
var _STATUS_OPTIONS = [
  'Pitching','Interested','Contract Sent','Signed',
  'In Development','In Production','Published','Shelved','Cancelled'
];
var _statusComboReady = false;
function _setupStatusCombo() {
  if (_statusComboReady) return;
  _statusComboReady = true;
  _comboInit('geStatus', 'geStatusDrop', function() { return _STATUS_OPTIONS; }, null);
}

// Pitch-entry status options (edit-entry dialog)
var _PITCH_STATUS_OPTIONS = [
  'Planned','Pitched','Interested','Passed','Gone Cold','Returned','Signed','Published'
];
var _editStatusComboReady = false;
function _setupEditStatusCombo() {
  if (_editStatusComboReady) return;
  _editStatusComboReady = true;
  _comboInit('editStatus', 'editStatusDrop', function() { return _PITCH_STATUS_OPTIONS; }, null);
}

// Convert a stored date string (any common format) to YYYY-MM-DD for <input type="date">.
// Returns '' if the value can't be parsed.
function _toDateInput(val) {
  if (!val) return '';
  var d = new Date(val);
  if (isNaN(d.getTime())) return '';
  var y  = d.getFullYear();
  var mo = String(d.getMonth() + 1).padStart(2, '0');
  var dy = String(d.getDate()).padStart(2, '0');
  return y + '-' + mo + '-' + dy;
}

// Extract a plain URL from an =IMAGE("url") formula (written by gadd.py when uploading images).
// Also strips the leading apostrophe that safe_str adds to prevent Google Sheets formula interpretation.
function _extractImageUrl(raw) {
  if (!raw) return '';
  var s = String(raw).trim();
  if (s.charAt(0) === "'") s = s.slice(1).trim();
  var m = s.match(/^=IMAGE\s*\(\s*["']?(https?[^"'),\s]+)["']?/i);
  if (m) return m[1].trim();
  return s;
}

// ── Open Add Entry dialog ─────────────────────────────
function addBtnClick(btn) {
  if (!_requireAuth()) return;
  openAddDialog(
    btn.getAttribute('data-game')      || '',
    btn.getAttribute('data-publisher') || '',
    btn.getAttribute('data-contact')   || '',
    !!btn.getAttribute('data-pub-locked')
  );
}

function openAddDialog(game, publisher, contact, pubLocked) {
  var bothLocked = !!(publisher && contact && !pubLocked);
  var hasGame    = !!game;
  _addCtx = { game: game, publisher: publisher, contact: contact, locked: bothLocked, pubLocked: !!pubLocked };

  // Game label vs game combobox
  var gameLabelEl   = document.getElementById('addGameLabel');
  var gameSectionEl = document.getElementById('addGameSection');
  gameLabelEl.textContent        = game;
  gameLabelEl.style.display      = hasGame ? '' : 'none';
  gameSectionEl.style.display    = hasGame ? 'none' : '';
  if (!hasGame) {
    _setupGameCombo();
    document.getElementById('addGameInput').value = '';
  }

  // Dialog title
  document.getElementById('addEntryTitle').textContent =
    publisher && !hasGame ? 'New Pitch — ' + publisher : 'Add Entry';

  if (bothLocked) {
    document.getElementById('addPubContactSection').style.display = 'none';
    document.getElementById('addLockedSection').style.display     = '';
    document.getElementById('addLockedSection').textContent       = publisher + '  ·  ' + contact;
  } else {
    document.getElementById('addPubContactSection').style.display = '';
    document.getElementById('addLockedSection').style.display     = 'none';
    _setupCombos();
    var pubInp = document.getElementById('addPublisherInput');
    populatePublishers(publisher);
    populateContacts(publisher, contact);
    if (pubInp) pubInp.disabled = !!pubLocked;
  }

  var t = new Date();
  document.getElementById('addDate').value =
    t.getFullYear() + '-' + String(t.getMonth()+1).padStart(2,'0') + '-' + String(t.getDate()).padStart(2,'0');
  document.getElementById('addEvent').value  = '';
  var _lastStatus = 'Pitched';
  if (publisher && typeof allPitches !== 'undefined') {
    var _pubPitches = allPitches.filter(function(r) { return r.Publisher === publisher; });
    if (_pubPitches.length) {
      _pubPitches.sort(function(a, b) { return (b.Date || '') > (a.Date || '') ? 1 : -1; });
      _lastStatus = _pubPitches[0].Status || 'Pitched';
    }
  }
  document.getElementById('addStatus').value = _lastStatus;
  document.getElementById('addNotes').value  = '';

  var btn = document.getElementById('addSubmitBtn');
  btn.disabled = false; btn.textContent = 'Add';

  takeDialogSnapshot(document.getElementById('addEntryOverlay').querySelector('.add-entry-dialog'));
  document.getElementById('addEntryOverlay').classList.add('open');
  setTimeout(function() {
    // Equalize date input height to the select (iOS ignores CSS height on date inputs)
    var _sel = document.getElementById('addStatus');
    var _dat = document.getElementById('addDate');
    if (_sel && _dat) {
      var _h = _sel.getBoundingClientRect().height;
      if (_h > 0) { _dat.style.height = _h + 'px'; _dat.style.boxSizing = 'border-box'; }
    }
    var focusEl = bothLocked
      ? document.getElementById('addEvent')
      : !hasGame
        ? document.getElementById('addGameInput')
        : document.getElementById('addEvent');
    if (focusEl) focusEl.focus();
  }, 60);
}

function closeAddDialog() {
  document.getElementById('addEntryOverlay').classList.remove('open');
}

function submitAddEntry() {
  var dateVal = document.getElementById('addDate').value;
  if (!dateVal) { document.getElementById('addDate').focus(); return; }

  // Resolve game — may come from a combobox if no game was pre-set
  if (!_addCtx.game) {
    var gameInputVal = (document.getElementById('addGameInput').value || '').trim();
    if (!gameInputVal) { document.getElementById('addGameInput').focus(); return; }
    _addCtx.game = gameInputVal;
  }

  var publisher, contact, contactEmail = '';
  if (_addCtx.locked) {
    publisher = _addCtx.publisher;
    contact   = _addCtx.contact;
  } else if (_addCtx.pubLocked) {
    publisher = _addCtx.publisher;
    contact   = (document.getElementById('addContactInput').value || '').trim();
  } else {
    publisher = (document.getElementById('addPublisherInput').value || '').trim();
    contact   = (document.getElementById('addContactInput').value  || '').trim();
    if (!publisher) { document.getElementById('addPublisherInput').focus(); return; }
  }
  // If contact includes an email address (e.g. "Jane Smith jane@co.com"), split it
  var _cp = _parsePerson(contact);
  if (_cp.email) { contact = _cp.name; contactEmail = _cp.email; }

  var dp = dateVal.split('-');
  var sheetDate = parseInt(dp[1]) + '/' + parseInt(dp[2]) + '/' + dp[0];
  var eventVal  = document.getElementById('addEvent').value.trim();
  var statusVal = document.getElementById('addStatus').value;
  var notesVal  = document.getElementById('addNotes').value.trim();

  var btn = document.getElementById('addSubmitBtn');

  function doSubmitPitch() {
    btn.disabled = true; btn.textContent = 'Adding…';
    var body =
      'id='         + encodeURIComponent(sheet_Id) +
      '&game='      + encodeURIComponent(_addCtx.game) +
      '&publisher=' + encodeURIComponent(publisher) +
      '&contact='   + encodeURIComponent(contact) +
      '&date='      + encodeURIComponent(sheetDate) +
      '&event='     + encodeURIComponent(eventVal) +
      '&status='    + encodeURIComponent(statusVal) +
      '&notes='     + encodeURIComponent(notesVal);

    var xhr = new XMLHttpRequest();
    xhr.open('POST', APP_BASE + 'push/addRow.php');
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
      btn.disabled = false; btn.textContent = 'Add';
      var result;
      try { result = JSON.parse(xhr.responseText); } catch(e) { result = null; }
      if (result && result.ok) {
        allPitches.push({ Game: _addCtx.game, Publisher: publisher, Contact: contact,
          Date: sheetDate, Event: eventVal, Status: statusVal, Notes: notesVal, Email: '',
          _idx: allPitches.length });
        // If this is a brand-new game name, register it in gamesIndex so it's
        // immediately findable via search and appears in the game combobox.
        if (_addCtx.game && !gamesIndex[_addCtx.game]) {
          gamesIndex[_addCtx.game] = { Name: _addCtx.game };
        }
        filteredPitches = searchQuery
          ? allPitches.filter(function(r) {
              return (r.Game||'').toLowerCase().includes(searchQuery)
                  || (r.Publisher||'').toLowerCase().includes(searchQuery)
                  || (r.Contact||'').toLowerCase().includes(searchQuery)
                  || (r.Notes||'').toLowerCase().includes(searchQuery);
            })
          : allPitches;
        var _vs = saveViewState();
        buildSummary(allPitches);
        buildView();
        restoreViewState(_vs);
        closeAddDialog();

        // Auto-fill Date Signed on the game when a Signed pitch entry is added
        if (statusVal.toLowerCase() === 'signed') {
          var _sigGame = _addCtx.game;
          var _sigDate = dateVal; // YYYY-MM-DD
          var _gi = gamesIndex[_sigGame] || {};
          var _existingDateSigned = (_gi['Date Signed'] || _gi['DateSigned'] || _gi['Signed Date'] || '').trim();
          if (!_existingDateSigned) {
            // Build full game payload from gamesIndex so we don't blank other fields
            var _gf = function() {
              var keys = Array.prototype.slice.call(arguments);
              for (var ki = 0; ki < keys.length; ki++) {
                var v = (_gi[keys[ki]] || '').trim();
                if (v) return v;
              }
              return '';
            };
            var _sgPay = {
              orig_name:      _sigGame,
              name:           _gf('Name') || _sigGame,
              tagline:        _gf('Tagline'),
              description:    _gf('Description'),
              status:         _gf('Status'),
              date_started:   _toDateInput(_gf('Date Started','DateStarted','Start Date','StartDate')),
              date_signed:    _sigDate,
              date_published: _toDateInput(_gf('Date Published','DatePublished','Published Date','PublishedDate')),
              designer1:      _gf('Designer1','Designer 1'),
              designer2:      _gf('Designer2','Designer 2'),
              designer3:      _gf('Designer3','Designer 3'),
              designer4:      _gf('Designer4','Designer 4'),
              rules:          _gf('Rules','Rules URL','RulesURL'),
              play:           _gf('Play','Play URL','PlayURL'),
              print:          _gf('Print','Print URL','PrintURL'),
              sellsheet:      _gf('Sellsheet','Sellsheet URL','SellsheetURL'),
              view:           _gf('BGG','View URL','BGG / View URL','ViewURL','View'),
              video:          _gf('Video','Video URL','VideoURL'),
              image:          _gf('Image URL','ImageURL','Image')
            };
            var _sgBody = 'id=' + encodeURIComponent(sheet_Id);
            for (var _sgK in _sgPay) _sgBody += '&' + _sgK + '=' + encodeURIComponent(_sgPay[_sgK]);
            var _sgXhr = new XMLHttpRequest();
            _sgXhr.open('POST', APP_BASE + 'push/updateGame.php');
            _sgXhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            _sgXhr.onload = function() {
              var _sgR; try { _sgR = JSON.parse(_sgXhr.responseText); } catch(e) { _sgR = null; }
              if (_sgR && _sgR.ok) {
                if (!gamesIndex[_sigGame]) gamesIndex[_sigGame] = {};
                gamesIndex[_sigGame]['Date Signed'] = _sigDate;
              }
            };
            _sgXhr.send(_sgBody);
          }
        }
      } else {
        showError('Error: ' + ((result && result.error) || xhr.responseText || 'Unknown error'));
      }
    };
    xhr.onerror = function() {
      btn.disabled = false; btn.textContent = 'Add';
      showError('Network error — could not add entry.');
    };
    xhr.send(body);
  }

  // If contact is a new name not yet known, save it to people sheet first
  var contactIsNew = contact && !_addCtx.locked
    && getContactsForPublisher(publisher).indexOf(contact) === -1
    && !((contact + '|' + publisher) in peopleIndex);

  if (contactIsNew) {
    btn.disabled = true; btn.textContent = 'Saving contact…';
    var cxhr = new XMLHttpRequest();
    cxhr.open('POST', APP_BASE + 'push/addPerson.php');
    cxhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    cxhr.onload = function() {
      var res;
      try { res = JSON.parse(cxhr.responseText); } catch(e) { res = null; }
      if (res && res.ok) {
        peopleIndex[contact + '|' + publisher] = contactEmail;
        if (!peopleData[contact]) peopleData[contact] = { Name: contact, Email: contactEmail, Company: publisher, Role: '', Notes: '' };
        doSubmitPitch();
      } else {
        btn.disabled = false; btn.textContent = 'Add';
        showError('Error saving contact: ' + ((res && res.error) || 'Unknown error'));
      }
    };
    cxhr.onerror = function() {
      btn.disabled = false; btn.textContent = 'Add';
      showError('Network error — could not save contact.');
    };
    cxhr.send(
      'id='       + encodeURIComponent(sheet_Id) +
      '&name='    + encodeURIComponent(contact) +
      '&company=' + encodeURIComponent(publisher) +
      '&email='   + encodeURIComponent(contactEmail)
    );
  } else {
    doSubmitPitch();
  }
}

// ── New Publisher / New Contact sub-dialog ────────────
function openAddNew(mode) {
  if (!_requireAuth()) return;
  _addNewMode = mode;
  var isContact = mode === 'contact';
  document.getElementById('addNewTitle').textContent = isContact ? 'New Contact' : 'New Publisher';

  var fields = document.getElementById('addNewFields');
  if (isContact) {
    var pub = ((document.getElementById('addPublisherInput') || {}).value || '').trim();
    fields.innerHTML =
      (pub ? '<div class="add-locked-ctx" style="margin-bottom:.5rem">Publisher: ' + escHtml(pub) + '</div>' : '') +
      '<label>Name<input type="text" id="addNewName" placeholder="Full name" autocomplete="off" /></label>' +
      '<label style="margin-top:.45rem">Email<input type="email" id="addNewEmail" placeholder="email@example.com (optional)" autocomplete="off" /></label>';
  } else {
    fields.innerHTML =
      '<label>Publisher Name<input type="text" id="addNewName" placeholder="Company name" autocomplete="off" /></label>';
  }

  var btn = document.getElementById('addNewSubmitBtn');
  btn.disabled = false; btn.textContent = 'Add';
  takeDialogSnapshot(document.getElementById('addNewOverlay').querySelector('.add-new-dialog'));
  document.getElementById('addNewOverlay').classList.add('open');
  setTimeout(function() { var el = document.getElementById('addNewName'); if (el) el.focus(); }, 60);
}

function closeAddNew() {
  document.getElementById('addNewOverlay').classList.remove('open');
}

function submitAddNew() {
  var nameEl = document.getElementById('addNewName');
  var name = nameEl ? nameEl.value.trim() : '';
  if (!name) { if (nameEl) nameEl.focus(); return; }

  var btn = document.getElementById('addNewSubmitBtn');
  btn.disabled = true; btn.textContent = 'Adding…';

  if (_addNewMode === 'publisher') {
    // No sheet write needed — publisher name is stored in the pitches row
    var pubInp = document.getElementById('addPublisherInput');
    if (pubInp) pubInp.value = name;
    document.getElementById('addContactInput').value = '';
    closeAddNew();

  } else {
    // Contact — write to people sheet
    var emailEl = document.getElementById('addNewEmail');
    var email     = emailEl ? emailEl.value.trim() : '';
    var publisher = ((document.getElementById('addPublisherInput') || {}).value || '').trim();

    var xhr = new XMLHttpRequest();
    xhr.open('POST', APP_BASE + 'push/addPerson.php');
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
      btn.disabled = false; btn.textContent = 'Add';
      var result;
      try { result = JSON.parse(xhr.responseText); } catch(e) { result = null; }
      if (result && result.ok) {
        // Update local people index and data
        var key = name + '|' + publisher;
        if (email) peopleIndex[key] = email;
        if (!peopleData[name]) peopleData[name] = { Name: name, Email: email, Company: publisher, Role: '', Notes: '' };
        // Refresh contact dropdown
        populateContacts(publisher, name);
        closeAddNew();
      } else {
        showError('Error: ' + ((result && result.error) || 'Could not save contact'));
      }
    };
    xhr.onerror = function() {
      btn.disabled = false; btn.textContent = 'Add';
      showError('Network error — could not save contact.');
    };
    xhr.send(
      'id='      + encodeURIComponent(sheet_Id) +
      '&name='   + encodeURIComponent(name) +
      '&company='+ encodeURIComponent(publisher) +
      '&email='  + encodeURIComponent(email)
    );
  }
}



// ── Designer info dialog ──────────────────────────────
var _diOrigName  = '';
var _diIsNew     = false;   // true when person was not in peopleData at dialog open
var _diCompanyComboReady = false;

function _getDiCompanyList() {
  var cos = {};
  Object.keys(peopleData).forEach(function(n) {
    var c = (peopleData[n].Company || '').trim();
    if (c) cos[c] = 1;
  });
  // Also pull from peopleIndex for anyone whose company is stored there
  Object.keys(peopleIndex).forEach(function(key) {
    var c = key.split('|')[1];
    if (c) cos[c] = 1;
  });
  return Object.keys(cos).sort(function(a, b) { return a.localeCompare(b); });
}

// name: existing person to edit, or '' to add a new contact.
// company: pre-fills Publisher / Studio for a new contact (Add Contact on a publisher card).
function openDiDialog(name, company) {
  if (!_requireAuth()) return;
  name = name || '';
  _diOrigName = name;
  _diIsNew    = !name || !peopleData[name];
  var person  = peopleData[name] || {};
  var found   = !_diIsNew;

  document.getElementById('diTitle').value          = name;
  document.getElementById('diEmail').value          = person.Email   || '';
  document.getElementById('diCompany').value        = person.Company || company || '';
  document.getElementById('diRole').value           = person.Role    || '';
  document.getElementById('diNotes').value          = person.Notes   || '';
  document.getElementById('diStatus').textContent   = '';
  document.getElementById('diStatus').style.color   = '#e57';
  document.getElementById('diNotFound').style.display = (found || !name) ? 'none' : '';
  var btn = document.getElementById('diUpdateBtn');
  btn.disabled    = false;
  btn.textContent = found ? 'Update' : 'Save';

  // Initialise company combobox once
  if (!_diCompanyComboReady) {
    _diCompanyComboReady = true;
    _comboInit('diCompany', 'diCompanyDrop', _getDiCompanyList, null);
  }

  var _did = document.getElementById('diOverlay').querySelector('.di-dialog');
  takeDialogSnapshot(_did);
  document.getElementById('diOverlay').classList.add('open');
  setTimeout(function() { document.getElementById('diTitle').focus(); }, 60);
}

function closeDiDialog() {
  document.getElementById('diOverlay').classList.remove('open');
}

function submitDiUpdate() {
  var btn  = document.getElementById('diUpdateBtn');
  var stat = document.getElementById('diStatus');
  btn.disabled = true;
  btn.textContent = 'Saving…';
  stat.textContent = '';

  var name    = document.getElementById('diTitle').value.trim();
  var email   = document.getElementById('diEmail').value.trim();
  var company = document.getElementById('diCompany').value.trim();
  var role    = document.getElementById('diRole').value.trim();
  var notes   = document.getElementById('diNotes').value;
  // A new contact (no original name) has nothing to rename in the Games sheet
  var nameChanged = (_diOrigName !== '' && name !== _diOrigName);
  if (!name) {
    btn.disabled = false; btn.textContent = _diIsNew ? 'Save' : 'Update';
    stat.textContent = 'Please enter a name.';
    document.getElementById('diTitle').focus();
    return;
  }

  var _btnLabel = _diIsNew ? 'Save' : 'Update';

  // Step 1 — upsert the People sheet (create if not found, update if found)
  function doPersonSave(onOk) {
    var xhr = new XMLHttpRequest();
    xhr.open('POST', APP_BASE + 'push/updatePerson.php');
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
      var res; try { res = JSON.parse(xhr.responseText); } catch(e) { res = null; }
      if (res && res.ok) { onOk(!!res.created); }
      else {
        btn.disabled = false; btn.textContent = _btnLabel;
        stat.textContent = (res && res.error) ? res.error : 'Save failed';
      }
    };
    xhr.onerror = function() {
      btn.disabled = false; btn.textContent = _btnLabel;
      stat.textContent = 'Network error';
    };
    xhr.send('id='        + encodeURIComponent(sheet_Id) +
             '&orig_name='+ encodeURIComponent(_diOrigName) +
             '&name='     + encodeURIComponent(name) +
             '&email='    + encodeURIComponent(email) +
             '&company='  + encodeURIComponent(company) +
             '&role='     + encodeURIComponent(role) +
             '&notes='    + encodeURIComponent(notes));
  }

  // Step 2 — rename designer in all Games rows (only if name changed)
  function doGameRename(onOk) {
    var xhr = new XMLHttpRequest();
    xhr.open('POST', APP_BASE + 'push/renameDesigner.php');
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
      var res; try { res = JSON.parse(xhr.responseText); } catch(e) { res = null; }
      if (res && res.ok) { onOk(res.updated || 0); }
      else {
        btn.disabled = false; btn.textContent = 'Update';
        stat.textContent = (res && res.error) ? ('Games: ' + res.error) : 'Games update failed';
      }
    };
    xhr.onerror = function() {
      btn.disabled = false; btn.textContent = 'Update';
      stat.textContent = 'Network error (games)';
    };
    xhr.send('id='       + encodeURIComponent(sheet_Id) +
             '&old_name='+ encodeURIComponent(_diOrigName) +
             '&new_name='+ encodeURIComponent(name));
  }

  // Update local in-memory caches
  function updateLocalCaches() {
    // People data
    var oldRecord = peopleData[_diOrigName] || { Name: _diOrigName };
    oldRecord.Name    = name;
    oldRecord.Email   = email;
    oldRecord.Company = company;
    oldRecord.Role    = role;
    oldRecord.Notes   = notes;
    // Always write back — if the person is new, oldRecord is a fresh object
    // that has no reference in peopleData yet, so it must be explicitly stored.
    if (nameChanged) delete peopleData[_diOrigName];
    peopleData[name] = oldRecord;
    // People index
    var oldKey = _diOrigName + '|' + (company || '');
    var newKey = name + '|' + company;
    if (email) peopleIndex[newKey] = email;
    if (oldKey !== newKey) delete peopleIndex[oldKey];

    if (nameChanged) {
      // Games index — rename designer in every game record
      Object.keys(gamesIndex).forEach(function(gameName) {
        var info = gamesIndex[gameName];
        ['Designer1','Designer2','Designer3','Designer4'].forEach(function(f) {
          if ((info[f] || '').trim() === _diOrigName) info[f] = name;
        });
      });
      // DOM — update chip labels and data-designer attributes
      document.querySelectorAll('.designer-chip[data-designer="' + _diOrigName.replace(/"/g, '\\"') + '"]')
        .forEach(function(chip) {
          chip.setAttribute('data-designer', name);
          chip.setAttribute('onclick', 'event.stopPropagation();openDiDialog(this.getAttribute(\'data-designer\'))');
          chip.textContent = name;
        });
      // Update the tracked original name so a second save works correctly
      _diOrigName = name;
    }
  }

  // Orchestrate: person → (if name changed) games → done
  doPersonSave(function(created) {
    var successLabel = created ? 'Created' : 'Saved';
    document.getElementById('diNotFound').style.display = 'none';
    if (nameChanged) {
      doGameRename(function(gamesUpdated) {
        updateLocalCaches();
        var _vs = saveViewState(); buildSummary(allPitches); buildView(); restoreViewState(_vs);
        btn.disabled = false; btn.textContent = _btnLabel;
        stat.style.color = '#16a34a';
        stat.textContent = successLabel + (gamesUpdated ? ' · ' + gamesUpdated + ' game' + (gamesUpdated !== 1 ? 's' : '') + ' updated' : '');
        setTimeout(function() { stat.textContent = ''; stat.style.color = '#e57'; }, 3000);
      });
    } else {
      updateLocalCaches();
      // A newly added contact now exists — further saves in this dialog update it
      if (_diOrigName === '') { _diOrigName = name; _diIsNew = false; _btnLabel = 'Update'; }
      var _vs = saveViewState(); buildSummary(allPitches); buildView(); restoreViewState(_vs);
      btn.disabled = false; btn.textContent = _btnLabel;
      stat.style.color = '#16a34a';
      stat.textContent = successLabel;
      setTimeout(function() { stat.textContent = ''; stat.style.color = '#e57'; }, 2000);
    }
  });
}

// ── Load ──────────────────────────────────────────────
function loadJSON(url, key, fallbackUrl, onDone) {
  var cacheKey = 'pb_' + sheet_Id + '_' + key;
  var xhr = new XMLHttpRequest();
  xhr.open('GET', url + '?v=' + Date.now());
  xhr.onload = function() {
    if (xhr.status === 200) {
      var data; try { data = JSON.parse(xhr.responseText); } catch(e) { data = []; }
      try { localStorage.setItem(cacheKey, JSON.stringify(data)); } catch(e) {}
      onDone(key, data);
    } else if (fallbackUrl) {
      loadJSON(fallbackUrl, key, null, onDone);
    } else {
      // Network data unavailable — serve from local cache if present
      var cached = null;
      try { cached = JSON.parse(localStorage.getItem(cacheKey)); } catch(e) {}
      onDone(key, cached || []);
    }
  };
  xhr.onerror = function() {
    if (fallbackUrl) { loadJSON(fallbackUrl, key, null, onDone); }
    else {
      var cached = null;
      try { cached = JSON.parse(localStorage.getItem(cacheKey)); } catch(e) {}
      onDone(key, cached || []);
    }
  };
  xhr.send();
}

function openReloadLogDialog(gameName) {
  var overlay  = document.getElementById('reloadLogOverlay');
  var log      = document.getElementById('reloadLog');
  var closeBtn = document.getElementById('reloadLogCloseBtn');
  var title    = overlay.querySelector('h2');
  title.textContent = gameName ? 'Reloading ' + gameName : 'Reloading from Google Sheets';
  log.innerHTML = '';
  closeBtn.disabled = true;
  overlay.classList.add('open');
}

function reloadLogAppend(status, msg) {
  var log  = document.getElementById('reloadLog');
  var span = document.createElement('span');
  span.className = 'sync-log-line ' + (status || 'info');
  var prefix = status === 'ok' ? '✓ ' : status === 'error' ? '✗ ' : status === 'skip' ? '– ' : '• ';
  span.textContent = prefix + msg;
  log.appendChild(span);
  log.scrollTop = log.scrollHeight;
}

function closeReloadLogDialog() {
  document.getElementById('reloadLogOverlay').classList.remove('open');
}

function pbRefresh(btn, gameName) {
  // Remember which cards are open before the re-render
  var openTitles = [];
  document.querySelectorAll('#content .card.open .card-title').forEach(function(el) {
    if (el.textContent) openTitles.push(el.textContent);
  });
  if (btn) btn.classList.add('spinning');

  var isGameReload = !!gameName;
  openReloadLogDialog(isGameReload ? gameName : null);
  reloadLogAppend('info', 'Connecting to Google Sheets…');

  var xhr = new XMLHttpRequest();
  var body = 'id=' + encodeURIComponent(sheet_Id);
  if (isGameReload) {
    // Only sync the [GameName]* tabs (and pitches so the board reflects changes)
    xhr.open('POST', APP_BASE + 'push/syncGame.php');
    body += '&game=' + encodeURIComponent(gameName);
  } else {
    xhr.open('POST', APP_BASE + 'push/syncPitches.php');
  }
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.timeout = 60000;
  xhr.onload = function() {
    if (btn) btn.classList.remove('spinning');
    var result = null;
    try { result = JSON.parse(xhr.responseText); } catch(e) {}
    if (result && result.steps) {
      result.steps.forEach(function(s) { reloadLogAppend(s.status, s.msg); });
    }
    if (!result || result.error) {
      reloadLogAppend('error', result ? result.error : 'Unexpected response');
    } else if (result.ok) {
      reloadLogAppend('ok', 'Done — reloading board…');
    }
    // If the server found a game page token, update the in-memory map so
    // the re-rendered card shows Edit Page / PAGE link without a full refresh.
    if (result && result.gp_token && gameName) {
      GAME_PAGE_TOKENS[gameName] = result.gp_token;
    }
    document.getElementById('reloadLogCloseBtn').disabled = false;
    loadAll(function() {
      openTitles.forEach(function(title) { _expandCardByTitle(title); });
    });
  };
  xhr.onerror = xhr.ontimeout = function() {
    if (btn) btn.classList.remove('spinning');
    reloadLogAppend('error', xhr.status === 0 ? 'Network error' : 'Request timed out');
    document.getElementById('reloadLogCloseBtn').disabled = false;
  };
  xhr.send(body);
}

function loadAll(onComplete) {
  var loaded = {}, needed = 4;
  function done(key, data) {
    loaded[key] = data;
    if (--needed === 0) {
      render(loaded.pitches, loaded.settings, loaded.people, loaded.games);
      if (onComplete) onComplete();
    }
  }
  loadJSON(BASE + 'pitches.json',  'pitches',  null,                      done);
  loadJSON(BASE + 'settings.json', 'settings', null,                      done);
  loadJSON(BASE + 'people.json',   'people',   null,                      done);
  loadJSON(BASE + 'games.json',    'games',    null,                      done);
  // Load version info (best-effort — silently ignored if missing)
  (function() {
    var vx = new XMLHttpRequest();
    vx.open('GET', APP_BASE + 'version.json?v=' + Date.now());
    vx.onload = function() {
      if (vx.status !== 200) return;
      try {
        var v = JSON.parse(vx.responseText);
        var el = document.getElementById('versionTag');
        if (el && v.Version) {
          el.textContent = 'v' + v.Version + (v.PublishedOn ? ' · ' + v.PublishedOn : '');
          el.style.display = '';
        }
      } catch(e) {}
    };
    vx.onerror = function() {};
    vx.send();
  })();
}

// ── Fetch dialog helpers ──────────────────────────────
function openSyncDialog() {
  document.getElementById('syncLog').innerHTML = '';
  document.getElementById('syncDialogTitle').textContent = 'Fetching…';
  document.getElementById('syncDialogSub').style.display = '';
  document.getElementById('syncDoneBtn').disabled = true;
  document.getElementById('syncOverlay').classList.add('open');
}
function closeSyncDialog() {
  document.getElementById('syncOverlay').classList.remove('open');
}
function syncLog(msg, type) {
  var log  = document.getElementById('syncLog');
  var line = document.createElement('span');
  line.className = 'sync-log-line ' + (type||'info');
  line.textContent = msg;
  log.appendChild(line);
  log.scrollTop = log.scrollHeight;
}


// ── Account menu ─────────────────────────────────────
function toggleAccountMenu() {
  var menu = document.getElementById('accountMenu');
  var open = menu.classList.contains('open');
  if (open) { menu.classList.remove('open'); }
  else       { menu.classList.add('open'); }
}
function closeAccountMenu() {
  document.getElementById('accountMenu').classList.remove('open');
}
function accountMenuFetch()  { closeAccountMenu(); syncData(); }
function accountMenuImport() { closeAccountMenu(); importClick(); }
function accountMenuProfile(){ closeAccountMenu(); openProfileDialog(); }
function accountMenuFeedback()   { closeAccountMenu(); window.open('https://zapsheets.com/app/1c9EDq5J05v101J00TEeFRa_Yq9SuegOQ8keH5lXb3aY/noteboard/4358b5009c67', '_blank'); }
function accountMenuHelp()       { closeAccountMenu(); window.open(APP_BASE + 'pitchboard/help', '_blank'); }
function accountMenuSlideshow() {
  closeAccountMenu();
  var go = function() { window.location.href = APP_BASE + sheet_Id + '/pitchboard/slides?back=1'; };
  if (window.GBQueue && GBQueue.pending()) GBQueue.save(true).then(go, go); else go();   // the slideshow reads the sheet: save first
}
function accountMenuRelease()    { closeAccountMenu(); openRnDialog(); }

// ── Release notes dialog ──────────────────────────────
var _RN_APP = 'pitchboard';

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
    if (!all || !all.length) {
      body.innerHTML = '<span style="color:#aaa;font-size:.8rem">No release notes available.</span>';
      return;
    }
    // Filter to entries relevant to this app (no apps array = show everywhere)
    var releases = all.filter(function(r) {
      return !r.apps || r.apps.indexOf(_RN_APP) !== -1;
    });
    if (!releases.length) {
      body.innerHTML = '<span style="color:#aaa;font-size:.8rem">No release notes available.</span>';
      return;
    }
    var html = '';
    releases.forEach(function(r) {
      html += '<div class="rn-release">';
      html += '<div class="rn-version">' + escHtml(r.version || '') + '</div>';
      (r.features || []).forEach(function(f) {
        html += '<div class="rn-feature">' + escHtml(f) + '</div>';
      });
      html += '</div>';
    });
    body.innerHTML = html;
  };
  xhr.onerror = function() {
    body.innerHTML = '<span style="color:#aaa;font-size:.8rem">Could not load release notes.</span>';
  };
  xhr.send();
}
function closeRnDialog() {
  document.getElementById('rnOverlay').classList.remove('open');
}

document.addEventListener('click', function(e) {
  var wrap = document.querySelector('.account-menu-wrap');
  if (wrap && !wrap.contains(e.target)) closeAccountMenu();
});

// ── Profile dialog ───────────────────────────────────
var _profileInitial = {};
function _profileSnapshot() {
  _profileInitial = {
    name:  document.getElementById('profileName').value,
    email: document.getElementById('profileEmail').value,
    phone: document.getElementById('profilePhone').value,
    code:  document.getElementById('profileCompendiumCode').value,
  };
}
function _profileIsDirty() {
  return document.getElementById('profileName').value           !== _profileInitial.name  ||
         document.getElementById('profileEmail').value          !== _profileInitial.email ||
         document.getElementById('profilePhone').value          !== _profileInitial.phone ||
         document.getElementById('profileCompendiumCode').value !== _profileInitial.code;
}
function openProfileDialog() {
  document.getElementById('profileName').value           = myName           || '';
  document.getElementById('profileEmail').value          = myEmail          || '';
  document.getElementById('profilePhone').value          = myPhone          || '';
  document.getElementById('profileCompendiumCode').value = myCompendiumCode || '';
  // Name, email and picture: the account's (kept in step in the sheet when you save)
  var _acc = (window.GBAccount && GBAccount.account && GBAccount.account()) || null;
  var _nm = (_acc && _acc.name) || myName || '', _em = (_acc && _acc.email) || myEmail || '', _im = (_acc && _acc.image) || '';
  document.getElementById('profileName').value = _nm; document.getElementById('profileEmail').value = _em;
  document.getElementById('profileAcctName').textContent = _nm || 'No name yet — add it in Account';
  document.getElementById('profileAcctEmail').textContent = _em;
  var _pic = document.getElementById('profileAcctPic');
  _pic.style.backgroundImage = _im ? 'url("' + String(_im).replace(/"/g, '%22') + '")' : '';
  _pic.textContent = _im ? '' : (_nm || _em || '?').charAt(0).toUpperCase();
  document.getElementById('pbSetLog').innerHTML = ''; document.getElementById('pbSetLog').style.display = 'none';
  document.getElementById('pbSetSaveBtn').disabled = false;
  document.getElementById('profileLog').innerHTML = '';
  document.getElementById('profileLog').style.display = 'none';
  document.getElementById('profileSaveBtn').disabled   = false;
  document.getElementById('profileCancelBtn').disabled = false;
  document.getElementById('profileCancelBtn').textContent = 'Cancel';
  _profileSnapshot();
  document.getElementById('profileOverlay').classList.add('open');
}
// Settings: the same values, saved together (name, email and phone stay as they are)
function openPbSettings() {
  openProfileDialog();
  document.getElementById('profileOverlay').classList.remove('open');
  document.getElementById('pbSettingsOverlay').classList.add('open');
}
function closePbSettings() {
  if (_profileIsDirty()) { shakeDialog(document.querySelector('#pbSettingsOverlay .sync-dialog')); return; }
  forceClosePbSettings();
}
function forceClosePbSettings() { document.getElementById('pbSettingsOverlay').classList.remove('open'); }
function closeProfileDialog() {
  if (_profileIsDirty()) { shakeDialog(document.querySelector('#profileOverlay .sync-dialog')); return; }
  forceCloseProfileDialog();
}
function forceCloseProfileDialog() {
  document.getElementById('profileOverlay').classList.remove('open');
}
function _profileLog(msg, type) {
  var log  = document.getElementById(document.getElementById('pbSettingsOverlay').classList.contains('open') ? 'pbSetLog' : 'profileLog');
  log.style.display = '';
  var span = document.createElement('span');
  span.className   = 'sync-log-line ' + (type || 'info');
  span.textContent = msg;
  log.appendChild(span);
  log.scrollTop = log.scrollHeight;
}
function submitProfile() {
  if (!sheet_Id) return;
  var name            = document.getElementById('profileName').value.trim();
  var email           = document.getElementById('profileEmail').value.trim();
  var phone           = document.getElementById('profilePhone').value.trim();
  var compendiumCode  = document.getElementById('profileCompendiumCode').value.trim();
  if (!name) { _profileLog('Add your name in Account first (menu › Account).', 'error'); return; }

  document.getElementById('profileSaveBtn').disabled   = true;
  document.getElementById('profileCancelBtn').disabled = true;
  _profileLog('Saving…', 'info');

  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/updateProfile.php');
  var fd = new FormData();
  fd.append('id',               sheet_Id);
  fd.append('name',             name);
  fd.append('email',            email);
  fd.append('phone',            phone);
  fd.append('compendium_code',  compendiumCode);
  xhr.onload = function() {
    var result;
    try { result = JSON.parse(xhr.responseText); } catch(e) { result = null; }
    if (!result || result.error) {
      _profileLog('✕  ' + ((result && result.error) || 'Unknown error'), 'error');
      document.getElementById('profileSaveBtn').disabled   = false;
      document.getElementById('profileCancelBtn').disabled = false;
      return;
    }
    // Update in-memory values immediately
    myName           = name;
    myEmail          = email;
    myPhone          = phone;
    myCompendiumCode = compendiumCode;
    var parts = [myName, myEmail, myPhone].filter(Boolean);
    document.getElementById('subTitle').textContent = parts.join('  ·  ');
    // Refresh views so Compendium features appear/disappear based on new code
    buildSummary(allPitches);
    if (currentView === 'publisher') {
      activeCompFilters = {};
      _compFilterOpen   = false;
      buildView();
    }
    _profileSnapshot(); // re-sync so dialog no longer appears dirty
    _profileLog('✓  Saved', 'ok');
    setTimeout(function() { forceCloseProfileDialog(); forceClosePbSettings(); }, 600);
  };
  xhr.onerror = function() {
    _profileLog('✕  Network error', 'error');
    document.getElementById('profileSaveBtn').disabled   = false;
    document.getElementById('profileCancelBtn').disabled = false;
  };
  xhr.send(fd);
}

// ── Share ─────────────────────────────────────────────
function shareGame(gameName) {
  openShareUrlDialog(gameName);
}

// ── NoteBoard ──────────────────────────────────────────
function nbSafeName(g) {
  return g.replace(/\//g, '-').replace(/\\/g, '-');
}

function enableNotesClick(btn) {
  var gameName = btn.getAttribute('data-game') || '';
  if (!gameName) return;

  // Open dialog immediately and start the process
  var logEl = document.getElementById('enLog');
  logEl.innerHTML = '';
  document.getElementById('enGameName').textContent = gameName;
  document.getElementById('enShareSection').style.display = 'none';
  document.getElementById('enableNotesOverlay').classList.add('open');
  addEnLog('Starting…', 'info');

  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/enableGameNotes.php');
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function() {
    var res; try { res = JSON.parse(xhr.responseText); } catch(e) { res = null; }
    if (!res) { addEnLog('Invalid server response.', 'error'); return; }

    // Clear the initial "Starting…" line and replay the server's log
    logEl.innerHTML = '';
    var lines = res.logs || [];
    var delay = 0;
    lines.forEach(function(line) {
      setTimeout(function() { addEnLog(line.msg, line.type || 'info'); }, delay);
      delay += 110;
    });

    if (res.error && !res.ok) {
      setTimeout(function() { addEnLog('Error: ' + res.error, 'error'); }, delay);
      return;
    }

    if (res.ok && res.hash) {
      NOTEBOARD_HASHES[gameName] = res.hash;
      NOTEBOARD_HAS_NOTES[nbSafeName(gameName)] = true;
      setTimeout(function() {
        // Show share section in dialog
        var link = window.location.origin + APP_BASE + sheet_Id + '/noteboard/' + res.hash;
        document.getElementById('enLinkInput').value = link;
        var shareBtn = document.getElementById('enShareBtn');
        shareBtn.textContent = 'Share'; shareBtn.style.background = '';
        document.getElementById('enShareSection').style.display = '';
        // Update the card button to View Notes
        btn.textContent = 'View Notes';
        btn.onclick = function(e) { e.stopPropagation(); viewNotesClick(btn); };
      }, delay + 80);
    }
  };
  xhr.onerror = function() { addEnLog('Network error — could not reach server.', 'error'); };
  xhr.send('id=' + encodeURIComponent(sheet_Id) + '&game=' + encodeURIComponent(gameName));
}

function addEnLog(msg, type) {
  var logEl = document.getElementById('enLog');
  var span  = document.createElement('span');
  span.className  = 'sync-log-line ' + (type || 'info');
  span.textContent = msg;
  logEl.appendChild(span);
  logEl.scrollTop = logEl.scrollHeight;
}

function closeEnableNotesDialog() {
  document.getElementById('enableNotesOverlay').classList.remove('open');
}

function copyNotesLink() {
  var btn = document.getElementById('enShareBtn');
  navigator.clipboard.writeText(document.getElementById('enLinkInput').value).then(function() {
    btn.textContent = 'Copied!'; btn.style.background = '#16a34a';
    setTimeout(function() { btn.textContent = 'Share'; btn.style.background = ''; }, 2000);
  }).catch(function() {
    document.getElementById('enLinkInput').select();
    document.execCommand('copy');
  });
}

function noteboardClick(btn) {
  var gameName = btn.getAttribute('data-game') || '';
  var hash     = NOTEBOARD_HASHES[gameName];
  if (!hash) return;
  var url = window.location.origin + APP_BASE + sheet_Id + '/noteboard/' + hash;
  navigator.clipboard.writeText(url).then(function() {
    var orig = btn.textContent;
    btn.textContent = 'Copied!';
    btn.style.background = '#16a34a';
    btn.style.color = '#fff';
    setTimeout(function() {
      btn.textContent = orig;
      btn.style.background = '';
      btn.style.color = '';
    }, 2000);
  }).catch(function() {
    window.open(url, '_blank');
  });
}

function _fmtNoteDate(d) {
  if (!d) return '';
  var dt = new Date(d);
  if (isNaN(dt.getTime())) return escHtml(d);
  return dt.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
}

function _renderNotesList(notes) {
  var list = document.getElementById('nbNotesList');
  if (!notes.length) {
    list.innerHTML = '<span style="color:#aaa;font-size:.85rem;font-style:italic;">No notes yet.</span>';
    return;
  }
  list.innerHTML = notes.map(function(n) {
    var who   = n.name  ? escHtml(n.name)  : '<em style="color:#bbb">Anonymous</em>';
    var email = n.email ? '<span style="color:#aaa;font-size:.72rem;display:block;margin-top:.05rem;">' + escHtml(n.email) + '</span>' : '';
    var date  = n.date  ? '<span style="color:#aaa;font-size:.73rem;white-space:nowrap;">' + _fmtNoteDate(n.date) + '</span>' : '';
    var note  = escHtml(n.note || '').replace(/\n/g, '<br>');
    return '<div style="background:#fafaf8;border:1px solid #e8e5e0;border-radius:8px;padding:.65rem .85rem;">'
         + '<div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:.35rem;gap:.5rem;">'
         + '<div><span style="font-family:\'DINBlack\',sans-serif;font-size:.8rem;">' + who + '</span>' + email + '</div>'
         + date
         + '</div>'
         + '<div style="font-size:.88rem;line-height:1.55;color:#333;">' + note + '</div>'
         + '</div>';
  }).join('');
}

function viewNotesClick(btn) {
  var gameName = btn.getAttribute('data-game') || '';
  if (!gameName) return;
  var safe = nbSafeName(gameName);
  var url  = BASE + 'notes-' + safe + '-en.json';

  document.getElementById('nbNotesTitle').textContent = gameName + ' — Notes';

  // Wire up the Fetch button with this game name
  document.getElementById('nbNotesFetchBtn').dataset.game = gameName;

  // Wire up the Share button
  var hash = NOTEBOARD_HASHES[gameName];
  var shareBtn = document.getElementById('nbNotesShareBtn');
  if (hash) {
    shareBtn.style.display = '';
    shareBtn.dataset.link = window.location.origin + APP_BASE + sheet_Id + '/noteboard/' + hash;
    shareBtn.textContent = 'Share';
    shareBtn.style.background = '';
  } else {
    shareBtn.style.display = 'none';
  }

  var list = document.getElementById('nbNotesList');
  list.innerHTML = '<span style="color:#aaa;font-size:.85rem;">Loading…</span>';
  document.getElementById('nbNotesOverlay').classList.add('open');

  fetch(url)
    .then(function(r) { return r.ok ? r.json() : Promise.reject(r.status); })
    .then(function(data) {
      var notes = Array.isArray(data) ? data : (data.notes || []);
      if (!Array.isArray(data) && data.topic) {
        document.getElementById('nbNotesTitle').textContent = data.topic + ' — Notes';
      }
      _renderNotesList(notes);
    })
    .catch(function() {
      list.innerHTML = '<span style="color:#f87171;font-size:.85rem;">Could not load notes.</span>';
    });
}

function nbFetchNotes(btn) {
  var gameName = btn.dataset.game || '';
  if (!gameName) return;
  var orig = btn.textContent;
  btn.disabled = true;
  btn.textContent = '…';
  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/fetchNotes.php');
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function() {
    btn.disabled = false;
    btn.textContent = orig;
    var res; try { res = JSON.parse(xhr.responseText); } catch(e) { res = null; }
    if (res && res.ok && res.notes) {
      if (res.topic) document.getElementById('nbNotesTitle').textContent = res.topic + ' — Notes';
      _renderNotesList(res.notes);
    } else {
      document.getElementById('nbNotesList').innerHTML =
        '<span style="color:#f87171;font-size:.85rem;">'
        + escHtml((res && res.error) || 'Fetch failed.') + '</span>';
    }
  };
  xhr.onerror = function() {
    btn.disabled = false;
    btn.textContent = orig;
    document.getElementById('nbNotesList').innerHTML =
      '<span style="color:#f87171;font-size:.85rem;">Network error.</span>';
  };
  xhr.send('id=' + encodeURIComponent(sheet_Id) + '&game=' + encodeURIComponent(gameName));
}

function closeNbNotesDialog() {
  document.getElementById('nbNotesOverlay').classList.remove('open');
}

function packagePitchData() {
  var gameName = _shareCurrentGame;
  if (!gameName) return;

  var btn = document.getElementById('sharePackageBtn');
  btn.disabled = true;
  btn.textContent = 'Packaging…';

  var pitches = allPitches.filter(function(r) { return r.Game === gameName; });

  // Collect unique people: pitch contacts + game designers
  var seen = {};
  var people = [];

  function addPerson(name, fallback) {
    name = (name || '').trim();
    if (!name || seen[name]) return;
    seen[name] = 1;
    var p = peopleData[name];
    people.push(p ? Object.assign({}, p) : (fallback || { Name: name }));
  }

  // Pitch contacts
  pitches.forEach(function(r) {
    addPerson(r.Contact, { Name: (r.Contact || '').trim(), Company: r.Publisher || '' });
  });

  // Game designers
  var gameInfo = gamesIndex[gameName] || {};
  ['Designer1','Designer2','Designer3','Designer4'].forEach(function(f) {
    addPerson(gameInfo[f]);
  });

  var exportData = {
    game:     Object.assign({ Name: gameName }, gamesIndex[gameName] || {}),
    exported: new Date().toISOString().slice(0, 10),
    pitches:  pitches,
    people:   people
  };

  var fd = new FormData();
  fd.append('id',   sheet_Id);
  fd.append('data', JSON.stringify(exportData));

  fetch(APP_BASE + 'push/createShare.php', { method: 'POST', body: fd })
    .then(function(r) { return r.json(); })
    .then(function(result) {
      btn.disabled = false;
      if (result.error) { btn.textContent = 'Package Pitch Data'; alert('Share failed: ' + result.error); return; }
      document.getElementById('shareUrlInput').value = result.url;
      document.getElementById('shareUrlCopyBtn').textContent = 'Copy';
      document.getElementById('sharePitchUrlSection').style.display = '';
      btn.textContent = 'Update Pitch Data';
    })
    .catch(function(e) {
      btn.disabled = false;
      btn.textContent = 'Package Pitch Data';
      alert('Share failed: ' + e.message);
    });
}

// label → email map for the share combobox; rebuilt each time the dialog opens
var _shareCollabMap  = {};
var _shareCollabItems = [];
var _shareCollabComboReady = false;
var _shareCurrentGame = '';
var _generatedViewLinks = {}; // gameName → viewUrl cache
var _generatedGameLinks = {}; // gameName → game page token URL cache

function _setupShareCollabCombo() {
  if (_shareCollabComboReady) return;
  _shareCollabComboReady = true;
  _comboInit('shareCollabInput', 'shareCollabDrop',
    function() { return _shareCollabItems; },
    null
  );
}

function openShareUrlDialog(gameName) {
  // View-only link section — reset to Generate state, then check server
  document.getElementById('shareViewUrlSection').style.display = 'none';
  document.getElementById('shareViewUrlInput').value = '';
  document.getElementById('shareViewUrlCopyBtn').textContent = 'Copy';
  document.getElementById('shareViewGenSection').style.display = '';
  var _vgBtn = document.getElementById('shareViewGenBtn');
  _vgBtn.disabled = false;
  _vgBtn.textContent = 'Generate Link';
  // Check if a view link already exists for this game (in memory or on server)
  if (gameName) {
    if (_generatedViewLinks[gameName]) {
      _showViewUrl(_generatedViewLinks[gameName]);
    } else {
      var _checkParams = 'id=' + encodeURIComponent(sheet_Id) + '&game=' + encodeURIComponent(gameName);
      fetch(APP_BASE + 'push/createPitchView.php?' + _checkParams)
        .then(function(r) { return r.json(); })
        .then(function(res) {
          if (res.ok && res.viewUrl && _shareCurrentGame === gameName) {
            _generatedViewLinks[gameName] = res.viewUrl;
            _showViewUrl(res.viewUrl);
          }
        }).catch(function() {});
    }
  }

  // Game page link section — reset then check server for existing token
  document.getElementById('shareGamePageUrlSection').style.display = 'none';
  document.getElementById('shareGamePageInput').value = '';
  document.getElementById('shareGamePageCopyBtn').textContent = 'Copy';
  document.getElementById('shareGamePageGenSection').style.display = '';
  var _gpBtn = document.getElementById('shareGamePageGenBtn');
  _gpBtn.disabled = false; _gpBtn.textContent = 'Generate Link';
  if (gameName) {
    if (_generatedGameLinks[gameName]) {
      _showGamePageUrl(_generatedGameLinks[gameName]);
    } else {
      var _gpParams = 'id=' + encodeURIComponent(sheet_Id) + '&game=' + encodeURIComponent(gameName);
      fetch(APP_BASE + 'push/createGameView.php?' + _gpParams)
        .then(function(r) { return r.json(); })
        .then(function(res) {
          if (res.ok && res.viewUrl && _shareCurrentGame === gameName) {
            _generatedGameLinks[gameName] = res.viewUrl;
            _showGamePageUrl(res.viewUrl);
          }
        }).catch(function() {});
    }
  }

  _shareCurrentGame = gameName || '';

  // Silently add co-designers to People if not already there
  if (gameName && gamesIndex[gameName]) {
    var _gInfo = gamesIndex[gameName];
    ['Designer1','Designer2','Designer3','Designer4'].forEach(function(f) {
      var dname = (_gInfo[f] || '').trim();
      if (!dname) return;
      if (myName && dname.toLowerCase() === myName.toLowerCase()) return; // skip self
      if (peopleData[dname]) return; // already in People
      // Add locally immediately so they appear in the combobox right away
      peopleData[dname] = { Name: dname, Email: '', Company: '' };
      // Persist to sheet + people.json in background (fire-and-forget)
      var _xhr = new XMLHttpRequest();
      _xhr.open('POST', APP_BASE + 'push/addPerson.php');
      _xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
      _xhr.send('id=' + encodeURIComponent(sheet_Id) +
                '&name=' + encodeURIComponent(dname));
    });
  }

  // Rebuild collaborator list — co-designers first, then separator, then everyone else
  _shareCollabMap   = {};
  _shareCollabItems = [];

  // Collect co-designers for this game (Designer1–4, excluding self)
  var codesigners = [];
  if (gameName && gamesIndex[gameName]) {
    var gameInfo = gamesIndex[gameName];
    ['Designer1','Designer2','Designer3','Designer4'].forEach(function(f) {
      var dname = (gameInfo[f] || '').trim();
      if (!dname) return;
      if (myName && dname.toLowerCase() === myName.toLowerCase()) return;
      var p = peopleData[dname];
      if (!p || !p.Email) return;
      var label = dname + (p.Company ? ' (' + p.Company + ')' : '');
      if (_shareCollabMap[label]) return;
      _shareCollabMap[label] = p.Email;
      codesigners.push(label);
    });
  }
  codesigners.forEach(function(l) { _shareCollabItems.push(l); });
  if (codesigners.length) _shareCollabItems.push('---');

  // Remaining people (sorted, excluding already-added co-designers)
  Object.keys(peopleData).sort().forEach(function(name) {
    var p = peopleData[name];
    if (!p.Email) return;
    var label = name + (p.Company ? ' (' + p.Company + ')' : '');
    if (_shareCollabMap[label]) return;   // already a co-designer
    _shareCollabMap[label] = p.Email;
    _shareCollabItems.push(label);
  });

  document.getElementById('shareUrlOverlay').classList.add('open');
}

function sendShareEmail() {
  var inp      = document.getElementById('shareCollabInput');
  var typed    = (inp ? inp.value.trim() : '');
  var shareUrl = document.getElementById('shareUrlInput').value;

  // Resolve email: exact label match → email, else treat typed value as email, else empty
  var email     = _shareCollabMap[typed] || (typed.indexOf('@') !== -1 ? typed : '');
  var recipName = typed ? typed.replace(/\s*\(.*\)$/, '') : '';
  var fromName  = myName  || 'Your collaborator';
  var fromEmail = myEmail || '';

  var gameLabel = _shareCurrentGame ? ' for ' + _shareCurrentGame : '';
  var subject = fromName + ' shared their PitchBoard data' + gameLabel + ' with you';

  var body = '\n\n\n' + (recipName ? 'Hi ' + recipName + ',\n\n' : '')
    + fromName + ' has shared their board game pitch data' + gameLabel + ' with you via PitchBoard.\n\n'
    + 'Go to PitchBoard and use Menu → Import the link below to import their pitches into your PitchBoard.\n'
    + shareUrl + '\n\n'
    + 'Don\'t have PitchBoard yet? Get started at:\n'
    + 'https://mygameboard.app/pitchboard\n';

  if (fromName || fromEmail) {
    body += '\n--\n';
    if (fromName)  body += fromName  + '\n';
    if (fromEmail) body += fromEmail + '\n';
  }

  var href = 'mailto:' + encodeURIComponent(email)
           + '?subject=' + encodeURIComponent(subject);
  if (fromEmail) href += '&reply-to=' + encodeURIComponent(fromEmail);
  href += '&body=' + encodeURIComponent(body);

  window.location.href = href;
}
function closeShareUrlDialog() {
  document.getElementById('shareUrlOverlay').classList.remove('open');
}
function _showGamePageUrl(url) {
  document.getElementById('shareGamePageInput').value = url;
  document.getElementById('shareGamePageUrlSection').style.display = '';
  document.getElementById('shareGamePageGenSection').style.display = 'none';
}
function generateGamePageLink() {
  var btn = document.getElementById('shareGamePageGenBtn');
  btn.disabled = true; btn.textContent = 'Generating…';
  var fd = new FormData();
  fd.append('id',   sheet_Id);
  fd.append('game', _shareCurrentGame);
  fetch(APP_BASE + 'push/createGameView.php', { method: 'POST', body: fd })
    .then(function(r) { return r.json(); })
    .then(function(res) {
      if (res.viewUrl) {
        _generatedGameLinks[_shareCurrentGame] = res.viewUrl;
        _showGamePageUrl(res.viewUrl);
        var _copyBtn = document.getElementById('shareGamePageCopyBtn');
        navigator.clipboard.writeText(res.viewUrl).then(function() {
          _copyBtn.textContent = 'Copied!';
          setTimeout(function() { _copyBtn.textContent = 'Copy'; }, 2000);
        }).catch(function() {
          document.getElementById('shareGamePageInput').select();
          try { document.execCommand('copy'); } catch(e) {}
          _copyBtn.textContent = 'Copied!';
          setTimeout(function() { _copyBtn.textContent = 'Copy'; }, 2000);
        });
      } else {
        btn.disabled = false; btn.textContent = 'Generate Link';
        alert('Could not generate link' + (res.error ? ': ' + res.error : '.'));
      }
    }).catch(function() {
      btn.disabled = false; btn.textContent = 'Generate Link';
      alert('Network error — could not generate link.');
    });
}
function copyGamePageUrl() {
  var val = document.getElementById('shareGamePageInput').value;
  var btn = document.getElementById('shareGamePageCopyBtn');
  navigator.clipboard.writeText(val).then(function() {
    btn.textContent = 'Copied!';
    setTimeout(function() { btn.textContent = 'Copy'; }, 2000);
  }).catch(function() {
    var inp = document.getElementById('shareGamePageInput');
    inp.select();
    try { document.execCommand('copy'); } catch(e) {}
    btn.textContent = 'Copied!';
    setTimeout(function() { btn.textContent = 'Copy'; }, 2000);
  });
}
function copyShareUrl() {
  var val = document.getElementById('shareUrlInput').value;
  var btn = document.getElementById('shareUrlCopyBtn');
  navigator.clipboard.writeText(val).then(function() {
    btn.textContent = 'Copied!';
    setTimeout(function() { btn.textContent = 'Copy'; }, 2000);
  }).catch(function() {
    var inp = document.getElementById('shareUrlInput');
    inp.select();
    try { document.execCommand('copy'); } catch(e) {}
    btn.textContent = 'Copied!';
    setTimeout(function() { btn.textContent = 'Copy'; }, 2000);
  });
}
function _showViewUrl(url) {
  document.getElementById('shareViewUrlInput').value = url;
  document.getElementById('shareViewUrlSection').style.display = '';
  document.getElementById('shareViewGenSection').style.display = 'none';
}
function generatePitchViewLink() {
  var btn = document.getElementById('shareViewGenBtn');
  btn.disabled = true;
  btn.textContent = 'Generating…';
  var fd = new FormData();
  fd.append('id',     sheet_Id);
  fd.append('game',   _shareCurrentGame);
  fd.append('sharer', myName || '');
  fetch(APP_BASE + 'push/createPitchView.php', { method: 'POST', body: fd })
    .then(function(r) { return r.json(); })
    .then(function(res) {
      if (res.viewUrl) {
        _generatedViewLinks[_shareCurrentGame] = res.viewUrl;
        _showViewUrl(res.viewUrl);
        // Auto-copy on generate
        var _copyBtn = document.getElementById('shareViewUrlCopyBtn');
        navigator.clipboard.writeText(res.viewUrl).then(function() {
          _copyBtn.textContent = 'Copied!';
          setTimeout(function() { _copyBtn.textContent = 'Copy'; }, 2000);
        }).catch(function() {
          document.getElementById('shareViewUrlInput').select();
          try { document.execCommand('copy'); } catch(e) {}
          _copyBtn.textContent = 'Copied!';
          setTimeout(function() { _copyBtn.textContent = 'Copy'; }, 2000);
        });
      } else {
        btn.disabled = false;
        btn.textContent = 'Generate Link';
        alert('Could not generate link' + (res.error ? ': ' + res.error : '.'));
      }
    })
    .catch(function() {
      btn.disabled = false;
      btn.textContent = 'Generate Link';
      alert('Network error — could not generate link.');
    });
}
function copyShareViewUrl() {
  var val = document.getElementById('shareViewUrlInput').value;
  var btn = document.getElementById('shareViewUrlCopyBtn');
  navigator.clipboard.writeText(val).then(function() {
    btn.textContent = 'Copied!';
    setTimeout(function() { btn.textContent = 'Copy'; }, 2000);
  }).catch(function() {
    var inp = document.getElementById('shareViewUrlInput');
    inp.select();
    try { document.execCommand('copy'); } catch(e) {}
    btn.textContent = 'Copied!';
    setTimeout(function() { btn.textContent = 'Copy'; }, 2000);
  });
}
function sendViewShareEmail() {
  var inp       = document.getElementById('shareCollabInput');
  var typed     = (inp ? inp.value.trim() : '');
  var viewUrl   = document.getElementById('shareViewUrlInput').value;
  var email     = _shareCollabMap[typed] || (typed.indexOf('@') !== -1 ? typed : '');
  var recipName = typed ? typed.replace(/\s*\(.*\)$/, '') : '';
  var fromName  = myName  || 'Your collaborator';
  var fromEmail = myEmail || '';
  var gameLabel = _shareCurrentGame ? ' for ' + _shareCurrentGame : '';
  var subject   = fromName + ' shared a pitch overview' + gameLabel + ' with you';
  var body = '\n\n\n' + (recipName ? 'Hi ' + recipName + ',\n\n' : '')
    + fromName + ' has shared a read-only view of their board game pitches' + gameLabel + '.\n\n'
    + 'View it here — no account needed:\n' + viewUrl + '\n';
  if (fromName || fromEmail) {
    body += '\n--\n';
    if (fromName)  body += fromName  + '\n';
    if (fromEmail) body += fromEmail + '\n';
  }
  var href = 'mailto:' + encodeURIComponent(email) + '?subject=' + encodeURIComponent(subject);
  if (fromEmail) href += '&reply-to=' + encodeURIComponent(fromEmail);
  href += '&body=' + encodeURIComponent(body);
  window.location.href = href;
}

// ── Import (load pitches JSON from a share link) ─────
function importClick() { openImportUrlDialog(); }

function openImportUrlDialog() {
  document.getElementById('importUrlInput').value = '';
  var log = document.getElementById('importUrlLog');
  log.style.display = 'none';
  log.innerHTML = '';
  document.getElementById('importUrlLoadBtn').disabled = false;
  document.getElementById('importUrlOverlay').classList.add('open');
  setTimeout(function() { document.getElementById('importUrlInput').focus(); }, 50);
}
function closeImportUrlDialog() {
  document.getElementById('importUrlOverlay').classList.remove('open');
}
function loadImportUrl() {
  var url = (document.getElementById('importUrlInput').value || '').trim();
  if (!url) return;
  var log = document.getElementById('importUrlLog');
  log.style.display = 'block';
  log.innerHTML = '<span class="sync-log-line info">Loading…</span>';
  document.getElementById('importUrlLoadBtn').disabled = true;

  fetch(url)
    .then(function(r) {
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    })
    .then(function(data) {
      if (!data.pitches && !data.people) throw new Error('Not a valid share file');
      closeImportUrlDialog();
      openImportDialog(data);
    })
    .catch(function(e) {
      log.innerHTML = '<span class="sync-log-line error">Error: ' + escHtml(e.message) + '</span>';
      document.getElementById('importUrlLoadBtn').disabled = false;
    });
}

var _importData = null;

// Returns 'new' | 'updated' (same key, changed Status/Notes) | 'duplicate' (exact match)
function _classifyPitch(r) {
  var g = (r.Game      || '').trim().toLowerCase();
  var p = (r.Publisher || '').trim().toLowerCase();
  var c = (r.Contact   || '').trim().toLowerCase();
  var d = (r.Date      || '').trim();
  var existing = null;
  allPitches.some(function(e) {
    if ((e.Game      || '').trim().toLowerCase() === g
     && (e.Publisher || '').trim().toLowerCase() === p
     && (e.Contact   || '').trim().toLowerCase() === c
     && (e.Date      || '').trim()               === d) {
      existing = e; return true;
    }
  });
  if (!existing) return 'new';
  var statusSame = (existing.Status || '').trim().toLowerCase() === (r.Status || '').trim().toLowerCase();
  var notesSame  = (existing.Notes  || '').trim()               === (r.Notes  || '').trim();
  return (statusSame && notesSame) ? 'duplicate' : 'updated';
}

function _isNewPerson(p) {
  var name    = (p.Name    || '').trim();
  var company = (p.Company || '').trim().toLowerCase();
  if (!name) return false;
  // peopleIndex is keyed "Name|Company" but only for people who have an email.
  // Use `in` (not truthiness) so empty-string emails don't slip through.
  if ((name + '|' + company) in peopleIndex) return false;
  // Also check peopleIndex with original-case company (built from raw sheet data)
  if ((name + '|' + (p.Company || '').trim()) in peopleIndex) return false;
  // Fallback: scan peopleData for same Name + Company (covers email-less records)
  var existing = peopleData[name];
  if (existing && (existing.Company || '').trim().toLowerCase() === company) return false;
  return true;
}

function openImportDialog(data) {
  _importData = data;
  var pitches = data.pitches || [];
  var people  = data.people  || [];

  // data.game is now a full record object; support old string format too
  var gameObj  = (data.game && typeof data.game === 'object') ? data.game : { Name: data.game || '' };
  var gameName = (gameObj.Name || '').trim();
  var gameNameLc = gameName.toLowerCase();
  var isNewGame  = !!(gameName && !Object.keys(gamesIndex).some(function(k) {
    return k.toLowerCase() === gameNameLc;
  }));

  // Pre-compute filtered sets and cache on _importData for confirmImport()
  var newPitches     = pitches.filter(function(r) { return _classifyPitch(r) === 'new'; });
  var updatedPitches = pitches.filter(function(r) { return _classifyPitch(r) === 'updated'; });
  var dupCount       = pitches.length - newPitches.length - updatedPitches.length;
  var newPeople      = people.filter(_isNewPerson);
  _importData._gameObj        = gameObj;
  _importData._gameName       = gameName;
  _importData._newPitches     = newPitches;
  _importData._updatedPitches = updatedPitches;
  _importData._newPeople      = newPeople;
  _importData._isNewGame      = isNewGame;

  var html = '';
  html += '<div class="import-game-name">' + escHtml(gameName || '(Unknown game)') + '</div>';
  if (data.exported) html += '<div class="import-meta">Exported ' + escHtml(data.exported) + '</div>';

  // New game notice
  if (isNewGame) {
    html += '<div class="import-section-label">New game</div>';
    html += '<div style="font-size:.8rem;margin:.1rem 0">' + escHtml(gameName) + '</div>';
    var designers = ['Designer1','Designer2','Designer3','Designer4']
      .map(function(f){ return (gameObj[f]||'').trim(); }).filter(Boolean);
    if (designers.length)
      html += '<div style="font-size:.74rem;color:#888;margin-top:.1rem">' + escHtml(designers.join(', ')) + '</div>';
    if (gameObj.Tagline)
      html += '<div style="font-size:.74rem;color:#888;font-style:italic;margin-top:.1rem">' + escHtml(gameObj.Tagline) + '</div>';
  }

  // Pitches — new
  var pitchParts = [];
  if (newPitches.length)     pitchParts.push(newPitches.length + ' new');
  if (updatedPitches.length) pitchParts.push(updatedPitches.length + ' updated');
  if (dupCount)              pitchParts.push(dupCount + ' duplicate' + (dupCount > 1 ? 's' : '') + ' skipped');
  var pitchLabel = 'Pitches' + (pitchParts.length ? ' (' + pitchParts.join(', ') + ')' : '');
  html += '<div class="import-section-label">' + pitchLabel + '</div>';

  if (newPitches.length) {
    html += '<div class="import-table-wrap"><table class="import-table">';
    html += '<tr><th>Publisher</th><th>Contact</th><th>Date</th><th>Status</th></tr>';
    newPitches.forEach(function(r) {
      html += '<tr>'
            + '<td>' + escHtml(r.Publisher || '') + '</td>'
            + '<td>' + escHtml(r.Contact   || '') + '</td>'
            + '<td>' + escHtml(r.Date      || '') + '</td>'
            + '<td>' + escHtml(r.Status    || '') + '</td>'
            + '</tr>';
    });
    html += '</table></div>';
  }

  if (updatedPitches.length) {
    html += '<div class="import-table-wrap"><table class="import-table">';
    html += '<tr><th>Publisher</th><th>Contact</th><th>Date</th><th>Changes</th></tr>';
    updatedPitches.forEach(function(r) {
      var existing = allPitches.find(function(e) {
        return (e.Game      || '').trim().toLowerCase() === (r.Game      || '').trim().toLowerCase()
            && (e.Publisher || '').trim().toLowerCase() === (r.Publisher || '').trim().toLowerCase()
            && (e.Contact   || '').trim().toLowerCase() === (r.Contact   || '').trim().toLowerCase()
            && (e.Date      || '').trim()               === (r.Date      || '').trim();
      });
      var changes = [];
      if (existing && (existing.Status || '').trim().toLowerCase() !== (r.Status || '').trim().toLowerCase())
        changes.push((existing.Status || '—') + ' → ' + (r.Status || '—'));
      if (existing && (existing.Notes || '').trim() !== (r.Notes || '').trim())
        changes.push('Notes updated');
      html += '<tr>'
            + '<td>' + escHtml(r.Publisher || '') + '</td>'
            + '<td>' + escHtml(r.Contact   || '') + '</td>'
            + '<td>' + escHtml(r.Date      || '') + '</td>'
            + '<td>' + escHtml(changes.join('; ') || 'Updated') + '</td>'
            + '</tr>';
    });
    html += '</table></div>';
  }

  if (!newPitches.length && !updatedPitches.length) {
    html += '<div class="import-empty">No new or updated pitches</div>';
  }

  if (newPeople.length) {
    html += '<div class="import-section-label">New contacts (' + newPeople.length + ')</div>';
    html += '<ul class="import-people-list">';
    newPeople.forEach(function(p) {
      html += '<li>' + escHtml(p.Name)
            + (p.Company ? ' <span class="import-company">(' + escHtml(p.Company) + ')</span>' : '')
            + '</li>';
    });
    html += '</ul>';
  }

  document.getElementById('importDialogBody').innerHTML = html;
  document.getElementById('importLog').innerHTML = '';
  document.getElementById('importLog').style.display = 'none';
  document.getElementById('importConfirmBtn').disabled = false;
  document.getElementById('importCancelBtn').disabled  = false;
  document.getElementById('importCancelBtn').textContent = 'Cancel';
  document.getElementById('importOverlay').classList.add('open');
}

function closeImportDialog() {
  document.getElementById('importOverlay').classList.remove('open');
  _importData = null;
}

function _importLog(msg, type) {
  var log  = document.getElementById('importLog');
  var span = document.createElement('span');
  span.className   = 'sync-log-line ' + (type || 'info');
  span.textContent = msg;
  log.appendChild(span);
  log.scrollTop = log.scrollHeight;
}

function confirmImport() {
  if (!_importData || !sheet_Id) return;
  // Use pre-computed sets from openImportDialog()
  var newPitches     = _importData._newPitches     || [];
  var updatedPitches = _importData._updatedPitches || [];
  var newPeople      = _importData._newPeople      || [];
  var isNewGame      = !!_importData._isNewGame;
  var newGame        = isNewGame ? _importData._gameObj : null;

  document.getElementById('importConfirmBtn').disabled = true;
  document.getElementById('importCancelBtn').disabled  = true;
  document.getElementById('importLog').style.display   = '';

  var parts = [];
  if (newPitches.length)     parts.push(newPitches.length     + ' new pitch(es)');
  if (updatedPitches.length) parts.push(updatedPitches.length + ' pitch update(s)');
  if (newPeople.length)      parts.push(newPeople.length      + ' contact(s)');
  if (isNewGame)             parts.push('game "' + _importData._gameName + '"');
  if (!parts.length) {
    _importLog('Nothing new to import.', 'info');
    document.getElementById('importCancelBtn').disabled  = false;
    document.getElementById('importCancelBtn').textContent = 'Close';
    return;
  }
  _importLog('Importing ' + parts.join(', ') + '…', 'info');

  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/importPitches.php');
  var fd = new FormData();
  fd.append('id',              sheet_Id);
  fd.append('pitches',         JSON.stringify(newPitches));
  fd.append('updated_pitches', JSON.stringify(updatedPitches));
  fd.append('people',          JSON.stringify(newPeople));
  fd.append('game',            JSON.stringify(newGame));
  xhr.onload = function() {
    var result;
    try { result = JSON.parse(xhr.responseText); } catch(e) { result = null; }
    if (!result || result.error) {
      _importLog('✕  ' + ((result && result.error) || xhr.responseText || 'Unknown error'), 'error');
      document.getElementById('importCancelBtn').disabled = false;
      return;
    }
    if (result.game_added)          _importLog('✓  Game "' + _importData._gameName + '" added', 'ok');
    if (result.pitches_added   > 0) _importLog('✓  ' + result.pitches_added   + ' pitch(es) added', 'ok');
    if (result.pitches_updated > 0) _importLog('✓  ' + result.pitches_updated + ' pitch(es) updated', 'ok');
    if (result.people_added    > 0) _importLog('✓  ' + result.people_added    + ' contact(s) added', 'ok');
    _importLog('Reloading data…', 'info');
    loadAll(function() {
      _importLog('✓  Done!', 'ok');
      document.getElementById('importCancelBtn').disabled  = false;
      document.getElementById('importCancelBtn').textContent = 'Close';
    });
  };
  xhr.onerror = function() {
    _importLog('✕  Network error', 'error');
    document.getElementById('importCancelBtn').disabled = false;
  };
  xhr.send(fd);
}

// ── Fetch (pull sheet data then reload) ──────────────
function syncData() {
  var btn = document.getElementById('accountBtn');
  btn.disabled = true;

  openSyncDialog();

  var sheets   = ['pitches', 'games', 'people', 'settings'];
  var pushBase = APP_BASE + 'push/pushSheetUpdate.php';
  var idx = 0;

  function finish() {
    syncLog('Reloading data…', 'info');
    loadAll(function() {
      syncLog('Done.', 'ok');
      document.getElementById('syncDialogTitle').textContent = 'Fetch Complete';
      document.getElementById('syncDialogSub').style.display = 'none';
      document.getElementById('syncDoneBtn').disabled = false;
      btn.disabled = false;
    });
  }

  function pushNext() {
    if (idx >= sheets.length) {
      finish();
      return;
    }
    var sheetName = sheets[idx++];
    syncLog('Fetching ' + sheetName + '…', 'info');
    var xhr = new XMLHttpRequest();
    xhr.open('POST', pushBase);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
      var resp = (xhr.responseText || '').trim();
      if (resp.indexOf('ERROR:') === 0) {
        var msg = resp.replace(/^ERROR:[^:]+:/, '');
        syncLog('  ✗ ' + sheetName + ': ' + msg, 'error');
      } else if (resp.indexOf('SKIP:') === 0) {
        syncLog('  – ' + sheetName + ': skipped (not found)', 'skip');
      } else {
        syncLog('  ✓ ' + resp, 'ok');
      }
      pushNext();
    };
    xhr.onerror = function() {
      syncLog('  ✗ ' + sheetName + ': network error', 'error');
      pushNext();
    };
    xhr.timeout = 45000;
    xhr.ontimeout = function() {
      syncLog('  ⚠ ' + sheetName + ': timed out', 'error');
      pushNext();
    };
    xhr.send('id=' + encodeURIComponent(sheet_Id) +
             '&sheetname=' + encodeURIComponent(sheetName) +
             '&date_string=');
  }
  pushNext();
}

// ── Deploy only (called from header title click) ──────
function deployOnly() {
  document.getElementById('syncLog').innerHTML = '';
  document.getElementById('syncDialogTitle').textContent = 'Updating Pitchboard…';
  document.getElementById('syncDoneBtn').disabled = true;
  document.getElementById('syncOverlay').classList.add('open');
  updatePitchboard(function() {
    document.getElementById('syncDialogTitle').textContent = 'Update Complete';
    document.getElementById('syncDoneBtn').disabled = false;
  });
}

// ── Update Pitchboard (deploy source to this sheet) ──
function updatePitchboard(onDone) {
  syncLog('─────────────────────────────', 'info');
  syncLog('Deploying Pitchboard…', 'info');

  var xhr = new XMLHttpRequest();
  xhr.open('POST', APP_BASE + 'push/deploySource.php');
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function() {
    var lines = (xhr.responseText || '').trim().split('\n');
    lines.forEach(function(line) {
      line = line.trim();
      if (!line) return;
      if (line.indexOf('ERROR') === 0) {
        syncLog('  ✗ ' + line, 'error');
      } else if (line.indexOf('SKIP') === 0) {
        syncLog('  – ' + line.replace(/^SKIP:\s*/, ''), 'skip');
      } else {
        syncLog('  ✓ ' + line, 'ok');
      }
    });
    if (onDone) onDone();
  };
  xhr.onerror = function() {
    syncLog('  ✗ deploy: network error', 'error');
    if (onDone) onDone();
  };
  xhr.send('sheet_id=' + encodeURIComponent(sheet_Id));
}

// ── First-launch auto-sync (standalone / home-screen mode) ───
function _pbAutoSync() {
  // Full-screen loading overlay
  var overlay = document.createElement('div');
  overlay.style.cssText = [
    'position:fixed;inset:0;z-index:99999',
    'background:#1a1a2e',
    'display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1.5rem',
    'padding:2rem;text-align:center'
  ].join(';');
  overlay.innerHTML = [
    '<div style="font-family:DINBlack,sans-serif;font-size:2.4rem;line-height:1;letter-spacing:-.01em">',
      '<span style="color:#A8C8F0">Pitch</span><span style="color:#FF8A80">Board</span>',
    '</div>',
    '<p style="font-family:DINRegular,Arial,sans-serif;font-size:.95rem;color:#c0c8d8;',
       'max-width:280px;line-height:1.6;margin:0">',
      'Loading your data locally so that you can run when you are not connected to the Internet.',
    '</p>',
    '<div id="_pbLoadStatus" style="font-family:DINBlack,sans-serif;font-size:.7rem;',
         'text-transform:uppercase;letter-spacing:.08em;color:#A8C8F0;opacity:.7"></div>'
  ].join('');
  document.body.appendChild(overlay);

  var status   = overlay.querySelector('#_pbLoadStatus');
  var sheets   = ['pitches', 'games', 'people', 'settings'];
  var pushBase = APP_BASE + 'push/pushSheetUpdate.php';
  var idx = 0;

  function dismiss() {
    overlay.style.transition = 'opacity .6s';
    overlay.style.opacity = '0';
    setTimeout(function() { overlay.remove(); }, 650);
  }

  function cacheShell() {
    // Proactively store the dashboard HTML in the SW cache so it
    // loads from cache on the next offline launch.
    if ('caches' in window) {
      caches.open('pitchboard-sw-v1').then(function(cache) {
        return cache.add(location.pathname);
      }).catch(function(){});
    }
  }

  function next() {
    if (idx >= sheets.length) {
      status.textContent = 'Done — loading…';
      loadAll(function() { cacheShell(); dismiss(); });
      return;
    }
    var name = sheets[idx++];
    status.textContent = name + '…';
    var xhr = new XMLHttpRequest();
    xhr.open('POST', pushBase);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload  = next;
    xhr.onerror = next;
    xhr.send('id=' + encodeURIComponent(sheet_Id) +
             '&sheetname=' + encodeURIComponent(name) +
             '&date_string=');
  }
  next();
}

// ── Service Worker (offline shell caching) ─────────────────
if ('serviceWorker' in navigator) {
  var _swScope = APP_BASE + sheet_Id + '/';
  navigator.serviceWorker.register(APP_BASE + 'pitchboard-sw.js', { scope: _swScope })
    .catch(function(){});
}

// ── iOS zoom-reset on input blur ──────────────────────
// iOS Safari zooms in when a focused input has font-size < 16px, but never
// zooms back out on blur.  Briefly toggling maximum-scale=1 forces it to snap
// back to the page's normal zoom level, then we restore the original viewport
// so pinch-to-zoom remains available.
(function() {
  var vp = document.querySelector('meta[name="viewport"]');
  if (!vp) return;
  var orig = vp.getAttribute('content');
  document.addEventListener('blur', function(e) {
    if (!e.target.matches('input, select, textarea')) return;
    vp.setAttribute('content', orig + ', maximum-scale=1');
    setTimeout(function() { vp.setAttribute('content', orig); }, 300);
  }, true);
})();

// Initial load — then check for first-launch standalone auto-sync
loadAll(function() {
  var standalone = navigator.standalone === true ||
                   matchMedia('(display-mode: standalone)').matches;
  var initKey = 'pb_initialized_' + sheet_Id;
  if (standalone && !localStorage.getItem(initKey)) {
    localStorage.setItem(initKey, '1');
    _pbAutoSync();
  }
});

// ── Compendium publisher info ──────────────────────────
function openCompendiumInfo(pubName) {
  var key  = pubName.toLowerCase();
  var data = COMPENDIUM_PUBS[key] || null;

  // Fallback: partial match (either name contains the other)
  if (!data) {
    var keys = Object.keys(COMPENDIUM_PUBS);
    for (var i = 0; i < keys.length; i++) {
      if (keys[i].indexOf(key) !== -1 || key.indexOf(keys[i]) !== -1) {
        data = COMPENDIUM_PUBS[keys[i]]; break;
      }
    }
  }

  document.getElementById('compInfoName').textContent = pubName;

  // Publisher logo — hide if missing or hotlink-blocked
  var logoEl = document.getElementById('compInfoLogo');
  if (data && data.logo) {
    logoEl.onerror = function() { this.style.display = 'none'; };
    logoEl.src = data.logo;
    logoEl.style.display = '';
  } else {
    logoEl.src = '';
    logoEl.style.display = 'none';
  }

  var body = document.getElementById('compInfoBody');
  if (!data) {
    body.innerHTML = '<div class="comp-info-not-found">Not found in Compendium</div>';
    document.getElementById('compInfoOverlay').classList.add('open');
    return;
  }

  var h = '';

  // Helper: split comma-separated string into chips
  function toChips(str) {
    return str.split(/,\s*/).filter(Boolean).map(function(s) {
      return '<span class="comp-info-chip">' + escHtml(s.trim()) + '</span>';
    }).join('');
  }

  // Accepting submissions badge
  var sub = (data.accepting_submissions || '').trim();
  var subLow = sub.toLowerCase();
  var badgeCls = subLow === 'yes' ? 'accepting' : (subLow === 'no' ? 'not-accepting' : 'unknown');
  var badgeLbl = badgeCls === 'accepting'     ? '✓ Accepting Submissions'
               : badgeCls === 'not-accepting' ? '✕ Not Accepting'
               : sub ? sub : 'Unknown';
  h += '<div><span class="comp-info-sub-badge ' + badgeCls + '">' + escHtml(badgeLbl) + '</span></div>';

  // Country + catalog size as mini stats
  var hasCountry = !!data.country, hasCatalog = !!data.catalog_size;
  if (hasCountry || hasCatalog) {
    h += '<div class="comp-info-stats">';
    if (hasCountry) {
      h += '<div class="comp-info-stat"><div class="comp-info-label">Country</div>'
         + '<div class="comp-info-value">' + escHtml(data.country) + '</div></div>';
    }
    if (hasCatalog) {
      h += '<div class="comp-info-stat"><div class="comp-info-label">Catalog Size</div>'
         + '<div class="comp-info-value">' + escHtml(data.catalog_size) + ' titles</div></div>';
    }
    h += '</div>';
  }

  // Website
  if (data.website) {
    h += '<div class="comp-info-row"><div class="comp-info-label">Website</div>'
       + '<div class="comp-info-value"><a href="' + escHtml(data.website) + '" target="_blank" rel="noopener">'
       + escHtml(data.website) + '</a></div></div>';
  }

  // Categories of interest → chips
  if (data.categories) {
    h += '<div class="comp-info-row"><div class="comp-info-label">Categories of Interest</div>'
       + '<div class="comp-info-chips">' + toChips(data.categories) + '</div></div>';
  }

  // Interested in / Looking for (prose — keep as text)
  if (data.looking_for) {
    h += '<div class="comp-info-row"><div class="comp-info-label">Interested In</div>'
       + '<div class="comp-info-value">' + escHtml(data.looking_for) + '</div></div>';
  }

  // Representative games → chips
  if (data.rep_games) {
    h += '<div class="comp-info-row"><div class="comp-info-label">Representative Games</div>'
       + '<div class="comp-info-chips">' + toChips(data.rep_games) + '</div></div>';
  }

  // Conventions → chips
  if (data.conventions) {
    h += '<div class="comp-info-row"><div class="comp-info-label">Conventions</div>'
       + '<div class="comp-info-chips">' + toChips(data.conventions) + '</div></div>';
  }

  // Contact method → chips
  if (data.contact_method) {
    h += '<div class="comp-info-row"><div class="comp-info-label">Contact</div>'
       + '<div class="comp-info-chips">' + toChips(data.contact_method) + '</div></div>';
  }

  // Social links
  var socialFields = [
    { key:'bgg', label:'BGG' }, { key:'facebook', label:'Facebook' },
    { key:'twitter', label:'Twitter' }, { key:'bluesky', label:'Bluesky' },
    { key:'youtube', label:'YouTube' }, { key:'twitch', label:'Twitch' },
    { key:'discord', label:'Discord' }, { key:'instagram', label:'Instagram' },
    { key:'other_social', label:'Other' }
  ];
  var socials = socialFields.filter(function(f) { return data[f.key]; });
  if (socials.length) {
    h += '<div class="comp-info-row"><div class="comp-info-label">Social / Community</div>'
       + '<div class="comp-info-socials">';
    socials.forEach(function(f) {
      var url = data[f.key];
      if (!/^https?:\/\//i.test(url)) url = 'https://' + url;
      h += '<a class="comp-info-social-link" href="' + escHtml(url) + '" target="_blank" rel="noopener">'
         + escHtml(f.label) + '</a>';
    });
    h += '</div></div>';
  }

  // Profile updated timestamp
  if (data.profile_updated) {
    h += '<div class="comp-info-updated">Updated: ' + escHtml(data.profile_updated) + '</div>';
  }

  body.innerHTML = h;
  document.getElementById('compInfoOverlay').classList.add('open');
}

function closeCompendiumInfoDialog() {
  document.getElementById('compInfoOverlay').classList.remove('open');
}

// ── Collab sign-in (owner dashboard) ─────────────────────────────────────

var COLLAB_STORAGE_KEY  = 'pitchboard_collab_user';
var _collabUser         = null;  // null = signed out; { email, bio } = signed in
var _collabRemember     = false;
var _collabIsNew        = false;
var _collabBioInitial   = {};

(function _initCollab() {
  var raw;
  try { raw = localStorage.getItem(COLLAB_STORAGE_KEY); } catch(e){}
  if (!raw) try { raw = sessionStorage.getItem(COLLAB_STORAGE_KEY); } catch(e){}
  if (raw) try { _collabUser = JSON.parse(raw); } catch(e){}
  _updateCollabMenu();
}());

function _saveCollabUser(u) {
  var js = JSON.stringify(u);
  try {
    if (_collabRemember) localStorage.setItem(COLLAB_STORAGE_KEY, js);
    else                 sessionStorage.setItem(COLLAB_STORAGE_KEY, js);
  } catch(e){}
}

function _clearCollabUser() {
  try { localStorage.removeItem(COLLAB_STORAGE_KEY); }   catch(e){}
  try { sessionStorage.removeItem(COLLAB_STORAGE_KEY); } catch(e){}
}

function _updateCollabMenu() {
  var btn = document.getElementById('accountMenuAuthBtn');
  if (!btn) return;
  btn.textContent = (window.GBAccount && GBAccount.account()) ? 'Sign Out' : 'Sign In';   // the GameBoard account, whatever else is going on
}

function _menuAuthAction() {
  if (_collabUser) {
    _collabUser = null;
    _clearCollabUser();
    _updateCollabMenu();
  } else {
    openCollabAuthDialog();
  }
}

function _requireAuth() {
  if (_collabUser) return true;
  openCollabAuthDialog();
  return false;
}

function openCollabAuthDialog() {
  if (_collabUser) {
    // Open bio edit for signed-in user
    _showCollabPanel('collabBioForm');
    document.getElementById('collabBioTitle').textContent = 'Edit Profile';
    document.getElementById('collabBioSkipBtn').style.display = 'none';
    _populateCollabBio(_collabUser.bio || {}, _collabUser.email);
    document.getElementById('collabAuthOverlay').classList.add('open');
    // Fetch fresh bio
    var fd = new FormData();
    fd.append('id',    sheet_Id);
    fd.append('email', _collabUser.email);
    fetch(APP_BASE + 'push/collabGetBio.php', { method: 'POST', body: fd })
      .then(function(r){ return r.json(); })
      .then(function(d){ if (d.bio) { _collabUser.bio = d.bio; _populateCollabBio(d.bio, _collabUser.email); } })
      .catch(function(){});
  } else {
    _showCollabPanel('collabAuthForm');
    document.getElementById('collabAuthEmail').value = '';
    document.getElementById('collabAuthPass').value  = '';
    document.getElementById('collabAuthErr').style.display = 'none';
    document.getElementById('collabAuthConfirmNotice').style.display = 'none';
    document.getElementById('collabAuthSignInBtn').style.display = 'inline-block';
    document.getElementById('collabAuthCreateBtn').style.display  = 'none';
    document.getElementById('collabAuthOverlay').classList.add('open');
    setTimeout(function(){ document.getElementById('collabAuthEmail').focus(); }, 60);
  }
}

function forceCloseCollabAuthDialog() {
  document.getElementById('collabAuthOverlay').classList.remove('open');
  _collabIsNew = false;
}

function _collabAuthCmdEnter() {
  var bio  = document.getElementById('collabBioForm');
  var auth = document.getElementById('collabAuthForm');
  if (bio && bio.style.display !== 'none')  { submitCollabBioEdit(); return; }
  if (auth && auth.style.display !== 'none') {
    var create = document.getElementById('collabAuthCreateBtn');
    if (create && create.style.display !== 'none') submitCollabAuth(true);
    else submitCollabAuth(false);
  }
}

function _showCollabPanel(id) {
  ['collabAuthForm','collabBioForm'].forEach(function(p){
    var el = document.getElementById(p);
    if (el) el.style.display = (p === id) ? '' : 'none';
  });
}

function _populateCollabBio(bio, email) {
  document.getElementById('collabBioName').value     = bio.name     || '';
  document.getElementById('collabBioEmail').value    = email        || '';
  document.getElementById('collabBioDiscord').value  = bio.discord  || '';
  document.getElementById('collabBioLocation').value = bio.location || '';
  document.getElementById('collabBioDesc').value     = bio.description || '';
  document.getElementById('collabBioDispName').textContent  = bio.name || email || '';
  document.getElementById('collabBioDispEmail').textContent = email || '';
  document.getElementById('collabBioErr').style.display = 'none';
  _collabBioInitial = {
    name: bio.name || '', email: email || '', discord: bio.discord || '',
    location: bio.location || '', description: bio.description || ''
  };
}

function submitCollabAuth(confirmNew) {
  var email = document.getElementById('collabAuthEmail').value.trim();
  var pass  = document.getElementById('collabAuthPass').value;
  var errEl = document.getElementById('collabAuthErr');
  if (!email || !pass) { errEl.textContent = 'Email and password are required.'; errEl.style.display = 'block'; return; }
  document.getElementById('collabAuthSignInBtn').disabled = true;
  errEl.style.display = 'none';

  var fd = new FormData();
  fd.append('id', sheet_Id);
  fd.append('email', email);
  fd.append('password', pass);
  if (confirmNew) fd.append('confirm_new', '1');

  fetch(APP_BASE + 'push/collabAuth.php', { method: 'POST', body: fd })
  .then(function(r){ return r.json(); })
  .then(function(d){
    document.getElementById('collabAuthSignInBtn').disabled = false;
    if (d.prompt_create) {
      document.getElementById('collabAuthConfirmEmail').textContent = email;
      document.getElementById('collabAuthConfirmNotice').style.display = 'block';
      document.getElementById('collabAuthSignInBtn').style.display  = 'none';
      document.getElementById('collabAuthCreateBtn').style.display  = 'inline-block';
      document.getElementById('collabAuthCreateBtn').disabled = false;
      return;
    }
    if (d.error) { errEl.textContent = d.error; errEl.style.display = 'block'; return; }
    if (d.ok) {
      _collabUser     = { email: d.email, bio: d.bio || {} };
      _collabRemember = document.getElementById('collabAuthRemember').checked;
      _saveCollabUser(_collabUser);
      if (d['new']) {
        _collabIsNew = true;
        document.getElementById('collabBioTitle').textContent = 'Create Your Profile';
        document.getElementById('collabBioSkipBtn').style.display = 'inline-block';
        _populateCollabBio({}, email);
        _showCollabPanel('collabBioForm');
      } else {
        forceCloseCollabAuthDialog();
      }
      _updateCollabMenu();
    }
  })
  .catch(function(){
    document.getElementById('collabAuthSignInBtn').disabled = false;
    errEl.textContent = 'Network error. Try again.';
    errEl.style.display = 'block';
  });
}

function submitCollabBioEdit() {
  if (!_collabUser) return;
  var errEl    = document.getElementById('collabBioErr');
  var btn      = document.getElementById('collabBioSaveBtn');
  var name     = document.getElementById('collabBioName').value.trim();
  var newEmail = document.getElementById('collabBioEmail').value.trim();
  var discord  = document.getElementById('collabBioDiscord').value.trim();
  var location = document.getElementById('collabBioLocation').value.trim();
  var desc     = document.getElementById('collabBioDesc').value.trim();
  if (!newEmail) { errEl.textContent = 'Email is required.'; errEl.style.display = 'block'; return; }
  btn.disabled = true; errEl.style.display = 'none';

  var oldEmail = _collabUser.email;

  function doSave() {
    var fd = new FormData();
    fd.append('id', sheet_Id);
    fd.append('email', newEmail);
    fd.append('name', name);
    fd.append('discord', discord);
    fd.append('location', location);
    fd.append('description', desc);
    fetch(APP_BASE + 'push/updateBio.php', { method: 'POST', body: fd })
    .then(function(r){ return r.json(); })
    .then(function(d){
      btn.disabled = false;
      if (d.error) { errEl.textContent = d.error; errEl.style.display = 'block'; return; }
      _collabUser.email = newEmail;
      _collabUser.bio   = { name: name, discord: discord, location: location, description: desc };
      _saveCollabUser(_collabUser);
      if (_collabIsNew) {
        var fd2 = new FormData();
        fd2.append('id', sheet_Id);
        fd2.append('name', name || newEmail);
        fd2.append('email', newEmail);
        fetch(APP_BASE + 'push/addPerson.php', { method: 'POST', body: fd2 }).catch(function(){});
      }
      _updateCollabMenu();
      forceCloseCollabAuthDialog();
    })
    .catch(function(){
      btn.disabled = false;
      errEl.textContent = 'Network error. Try again.';
      errEl.style.display = 'block';
    });
  }

  if (newEmail !== oldEmail) {
    var fd3 = new FormData();
    fd3.append('id', sheet_Id);
    fd3.append('email', oldEmail);
    fd3.append('new_email', newEmail);
    fetch(APP_BASE + 'push/collabUpdateEmail.php', { method: 'POST', body: fd3 })
    .then(function(r){ return r.json(); })
    .then(function(d){
      if (d.error) { btn.disabled = false; errEl.textContent = d.error; errEl.style.display = 'block'; return; }
      doSave();
    })
    .catch(function(){
      btn.disabled = false;
      errEl.textContent = 'Network error. Try again.';
      errEl.style.display = 'block';
    });
  } else {
    doSave();
  }
}

function _collabBioSkip() {
  if (_collabIsNew && _collabUser) {
    var fd = new FormData();
    fd.append('id', sheet_Id);
    fd.append('name', _collabUser.email);
    fd.append('email', _collabUser.email);
    fetch(APP_BASE + 'push/addPerson.php', { method: 'POST', body: fd }).catch(function(){});
  }
  _updateCollabMenu();
  forceCloseCollabAuthDialog();
}
// Auto-wrap all date inputs with .date-wrap for cross-browser calendar icon
document.querySelectorAll('input[type="date"]').forEach(function(inp) {
  if (inp.closest('.date-wrap')) return;
  var w = document.createElement('div'); w.className = 'date-wrap';
  inp.parentNode.insertBefore(w, inp); w.appendChild(inp);
});

// ── Donations (Stripe Checkout) ───────────────────────────────────────────────
function _pbToast(msg, isErr) {
  var t = document.getElementById('pbPayToast');
  if (!t) {
    t = document.createElement('div');
    t.id = 'pbPayToast';
    t.setAttribute('role', 'alert');
    t.style.cssText = 'position:fixed;bottom:1.25rem;left:50%;transform:translateX(-50%);color:#fff;'
      + 'padding:.55rem 1rem;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.25);'
      + "font-family:'DINRegular',sans-serif;font-size:.8rem;line-height:1.4;max-width:min(420px,90vw);"
      + 'z-index:9999;cursor:pointer;transition:opacity .2s;';
    t.onclick = function() { t.style.opacity = '0'; };
    document.body.appendChild(t);
  }
  t.textContent = msg;
  t.style.background = isErr ? '#b91c1c' : '#15803d';
  t.style.opacity = '1';
  clearTimeout(t._timer);
  t._timer = setTimeout(function() { t.style.opacity = '0'; }, 8000);
}

function pbStartDonation() {
  _pbToast('Opening secure checkout…');
  var u = new URL(window.location.href);
  u.searchParams.delete('donate');
  var cancelUrl = u.toString();
  u.searchParams.set('donate', 'thanks');
  var fd = new FormData();
  fd.append('type', 'donation');
  fd.append('id', sheet_Id);
  fd.append('app', 'pitchboard');
  fd.append('success_url', u.toString());
  fd.append('cancel_url', cancelUrl);
  fetch(APP_BASE + 'push/stripeCheckout.php', { method: 'POST', body: fd })
    .then(function(r) { return r.json(); })
    .then(function(r) {
      if (!r || r.error || !r.url) { _pbToast(r && r.error ? r.error : 'Could not start checkout. Please try again.', true); return; }
      window.location.href = r.url;
    })
    .catch(function() { _pbToast('Network error. Please try again.', true); });
}

// ── PitchBoard Pro subscription ─────────────────────────────────────────────
var _pbSubStatus = null;
function _pbLoadSubStatus(cb) {
  var fd = new FormData(); fd.append('id', sheet_Id); fd.append('app', 'pitchboard');
  fetch(APP_BASE + 'push/getSubscription.php', { method: 'POST', body: fd })
    .then(function(r) { return r.json(); })
    .then(function(r) { _pbSubStatus = (r && r.ok) ? r : { ok: false }; })
    .catch(function() { _pbSubStatus = { ok: false }; })
    .then(function() { _pbUpdateSubMenu(); if (cb) cb(_pbSubStatus); });
}
function _pbUpdateSubMenu() {
  var item = document.getElementById('pbUpgradeBtn'); if (!item) return;
  var pro = !!(_pbSubStatus && _pbSubStatus.is_pro);
  item.textContent = pro ? 'Pro Active' : 'Subscribe';
  item.style.color = pro ? '#4caf50' : '#f5a623';
}
function openPbUpgradeDialog() {
  document.getElementById('pbUpgradeOverlay').classList.add('open');
  if (_pbSubStatus === null) {
    document.getElementById('pbUpgradeSubStatus').textContent = 'Checking subscription…';
    _pbLoadSubStatus(_renderPbUpgradeStatus);
  } else _renderPbUpgradeStatus();
}
function closePbUpgradeDialog() { document.getElementById('pbUpgradeOverlay').classList.remove('open'); }
function _renderPbUpgradeStatus() {
  _renderPbUpgradeStatusMain();
  var s = _pbSubStatus || {};
  if (s.activated) { document.getElementById('pbUpgradeSubBtn').style.display = 'none'; document.getElementById('pbUpgradeSubStatus').textContent = ''; }
  else document.getElementById('pbUpgradeSubBtn').style.display = '';
  if (window.zsActivationKey) zsActivationKey({ el: document.getElementById('pbUpgradeActKey'), base: APP_BASE, sheetId: sheet_Id, activated: !!s.activated,
    onActivated: function() { _pbSubStatus = null; _pbLoadSubStatus(_renderPbUpgradeStatus); } });
}
function _renderPbUpgradeStatusMain() {
  var statusEl = document.getElementById('pbUpgradeSubStatus'), btn = document.getElementById('pbUpgradeSubBtn');
  var cur = document.getElementById('pbUpgradeCurrent'), s = _pbSubStatus || {};
  if (s.ok === false)     cur.innerHTML = 'Current plan: <b>—</b> <span>(couldn’t check right now)</span>';
  else if (!_pbSubStatus) cur.textContent = '';
  else cur.innerHTML = 'Current plan: <b>' + (s.is_pro ? 'Pro' : 'Free') + '</b>' +
         (s.is_pro && s.period_end ? ' <span>· renews ' + s.period_end.split('-').slice(1).concat(s.period_end.split('-')[0]).join('/') + '</span>' : '');
  cur.className = 'pb-plan-current' + (s.is_pro ? ' paid' : '');
  btn.disabled = false; statusEl.textContent = '';
  if (s.status === 'past_due') {
    statusEl.innerHTML = '<span style="color:#f5a623;font-weight:700">⚠ Payment past due</span>';
    btn.textContent = 'Update Payment'; btn.onclick = _pbOpenBillingPortal;
  } else if (s.is_pro) {
    btn.textContent = 'Manage Billing'; btn.onclick = _pbOpenBillingPortal;
  } else {
    if (s.ok === false) statusEl.textContent = 'Could not check your subscription right now.';
    btn.textContent = 'Subscribe'; btn.onclick = startPbUpgradeCheckout;
  }
}
function _pbOpenBillingPortal() {
  var url = _pbSubStatus && _pbSubStatus.portal_url;
  if (url) window.open(url, '_blank', 'noopener');
  else alert('Online billing management is not available yet. Please contact support to change your subscription.');
}
function startPbUpgradeCheckout() {
  var btn = document.getElementById('pbUpgradeSubBtn');
  btn.textContent = 'Redirecting…'; btn.disabled = true;
  var u = new URL(window.location.href);
  u.searchParams.delete('sub');
  var cancelUrl = u.toString();
  u.searchParams.set('sub', 'success');
  var fd = new FormData();
  fd.append('type', 'subscription'); fd.append('id', sheet_Id); fd.append('app', 'pitchboard');
  fd.append('success_url', u.toString()); fd.append('cancel_url', cancelUrl);
  fetch(APP_BASE + 'push/stripeCheckout.php', { method: 'POST', body: fd })
    .then(function(r) { return r.json(); })
    .then(function(r) {
      if (!r || r.error || !r.url) throw new Error(r && r.error ? r.error : 'Could not start checkout. Please try again.');
      window.location.href = r.url;
    })
    .catch(function(e) { btn.textContent = 'Subscribe'; btn.disabled = false; _pbToast(e.message || 'Network error. Please try again.', true); });
}
// On load: returning from a subscription checkout → wait for the webhook, then confirm
(function() {
  var u = new URL(window.location.href);
  if (u.searchParams.get('sub') !== 'success') { _pbLoadSubStatus(); return; }
  u.searchParams.delete('sub');
  history.replaceState(null, '', u.pathname + u.search + u.hash);
  _pbToast('Payment received — activating Pro…');
  var tries = 0;
  (function poll() {
    _pbLoadSubStatus(function(s) {
      if (s.is_pro) { _pbToast('⭐ PitchBoard Pro is now active. Thank you!'); return; }
      if (++tries < 10) { setTimeout(poll, 3000); return; }
      _pbToast('Payment received. Pro will activate shortly — refresh in a minute.');
    });
  })();
})();

// Returning from Stripe Checkout after a donation
(function() {
  var u = new URL(window.location.href);
  if (u.searchParams.get('donate') !== 'thanks') return;
  u.searchParams.delete('donate');
  history.replaceState(null, '', u.pathname + u.search + u.hash);
  _pbToast('Thank you for your donation!');
})();
</script>
<script>
// The GameBoard account: one sign-in for every app. The dashboard is for the sheet's owner; after the free
// week it needs PitchBoard or the all-in-one. Sheets paid for before accounts keep working.
(function() {
  function fromAccount(s) {
    var a = s.account || {}, x = s.app || {};
    _pbSubStatus = { ok: true, is_pro: s.canEdit, is_core: s.canEdit, status: a.status || '', portal_url: a.portal_url || '', activated: x.state === 'activated' };
    var item = document.getElementById('pbUpgradeBtn');
    if (item) { item.textContent = s.signedIn ? 'Subscription' : 'Subscribe'; item.style.color = x.state === 'subscribed' || x.state === 'activated' || x.state === 'code' ? '#4caf50' : '#f5a623'; }
    var auth = document.getElementById('accountMenuAuthBtn'); if (auth) auth.textContent = s.signedIn ? 'Sign Out' : 'Sign In';
    // Pitches and notes are signed with the account's email and name
    if (s.signedIn && a.email && (!_collabUser || (_collabUser.email || '').toLowerCase() !== a.email.toLowerCase())) {
      _collabUser = { email: a.email, bio: { name: a.name || '' } }; _saveCollabUser(_collabUser);
    }
  }
  GBAccount.init({
    app: 'pitchboard', name: 'PitchBoard', sheet: sheet_Id, sheetName: <?= json_encode(gbSheetName((string) $_sheet_id)) ?>, base: APP_BASE, home: 'pitchboard', icon: 'images/pitchboard_icon_180.png',
    plans: [{ plan: 'pro', label: '', price: '$1.99', note: 'every feature' }],
    onChange: fromAccount
  });
  // Changes to the sheet are kept in this browser and saved together (Save, ⌘S, or by themselves after a pause) — like CardBoard
  GBQueue.init({ app: 'pitchboard', sheet: sheet_Id, base: APP_BASE, reloadAfterPending: true, saveBeforeLeaving: true,
    queue: ['updateGame', 'addGame', 'addRow', 'updateRow', 'deleteRow', 'addPerson', 'updatePerson', 'renameDesigner', 'deleteGame', 'updateGameTab', 'updateProfile'],
    free: ['gameboardAccount', 'getSubscription', 'getAnalytics', 'pageViewLogger', 'stripeCheckout', 'uploadMedia', 'collabAuth', 'collabGetBio', 'collabUpdateEmail'] });
  window._pbLoadSubStatus = function(cb) { fromAccount(GBAccount.state()); if (cb) cb(_pbSubStatus); };
  window.openPbUpgradeDialog = function() { GBAccount.openPlans(); };
  window._menuAuthAction = function() { if (GBAccount.account()) GBAccount.signOut(); else GBAccount.signIn().catch(function() {}); };
})();
</script>
<script>
// "Forgot password?" under the collaborator sign-in (js/collab-reset.js)
(function() {
  var s = document.createElement('script'); s.src = String(APP_BASE).replace(/\/?$/, '/') + 'js/collab-reset.js?v=1';
  s.onload = function() { CollabReset.attach({ pass: 'collabAuthPass', email: 'collabAuthEmail', sheet: (typeof sheet_Id !== 'undefined' ? sheet_Id : ''), base: APP_BASE }); };
  document.head.appendChild(s);
})();
</script>
<script src="js/gb-feedback.js?v=1" defer></script>
</body>
</html>
