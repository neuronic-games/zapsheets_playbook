<?php
/**
 * Admin — {base}admin  (only for Role = admin in the GameBoard Admin sheet; everyone else is sent to the dashboard)
 *
 *   Waiting Room  — who's waiting (new requests only; invited people leave the list): pick people and apps, Invite (gameboardAccount.php
 *                   waitlist / letin). The only place admins do this; /waiting is just the waitlist message.
 *   Feedback      — the notes sent with the menus' Feedback, every app, newest first (adminfeedback)
 *   Active users  — everyone who's been let in, last seen first, with each app's state; search by name or email.
 *                   Click someone: their account (the Admin sheet's row, no password), each app's access, storage on
 *                   the server, their sheets (by app, with size) and a few numbers (adminusers / adminuser).
 * The signed-in account is the one this browser keeps (localStorage cb_account), like the other GameBoard pages.
 */
$_raw  = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$_base = preg_replace('#/admin(?:/[^/]+(?:/[^/]+)?)?/?$#', '/', $_raw);   // /admin, /admin/waiting|users|feedback, /admin/users/{email}
if ($_base === $_raw) $_base = '/';
if (substr($_base, -1) !== '/') $_base .= '/';
require_once dirname(__DIR__, 2) . '/dotEnv.php';
function e($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
$APPS = [
  ['PitchBoard', 'pitchboard_icon_180.png', 'pitchboard', '#e7a35a'],
  ['DevBoard',   'db_icon_180.png',         'devboard',   '#49c4d4'],
  ['CardBoard',  'cardboard_icon_180.png',  'cardboard',  '#7b6cf6'],
  ['BillBoard',  'bb_icon_180.png',         'billboard',  '#9ed29f'],
];
?><!DOCTYPE html>
<html lang="en">
<head>
<base href="<?= e($_base) ?>" />
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>Admin — GameBoard</title>
<link rel="icon" type="image/png" sizes="32x32" href="images/gameboard_icon_32.png" />
<style>
*, *::before, *::after { box-sizing:border-box; margin:0; padding:0; }
:root { --navy:#14132a; --red:#e5604f; --red-dark:#cc4e3e; --text:#1e293b; --mid:#475569; --muted:#94a3b8; --line:#e8e4dc; --paper:#fbf8f2; }
@font-face { font-family:'DINBlack'; src:url('fonts/DINBlack.woff2') format('woff2'); }
@font-face { font-family:'DINRegular'; src:url('fonts/DINMedium.woff2') format('woff2'); }
body { font-family:'DINRegular',system-ui,sans-serif; color:var(--text); background:var(--paper); line-height:1.5; min-height:100vh; }
[hidden] { display:none !important; }
a { color:inherit; }
nav.gbn { display:flex; align-items:center; gap:1rem; background:#1a1a2e; color:#fff; padding:.7rem 1.25rem; box-shadow:inset 0 -3px 0 var(--red); }
.brand { display:inline-flex; align-items:center; gap:.65rem; text-decoration:none; color:#fff; }
.brand img { width:2.2rem; height:2.2rem; border-radius:7px; }
.brand b { display:block; font-family:'DINBlack',sans-serif; font-weight:400; font-size:1rem; letter-spacing:.03em; line-height:1.15; }
.brand b span { color:var(--red); }
.brand small { display:block; font-size:.73rem; opacity:.6; }
.tabs { display:flex; gap:.3rem; margin-left:auto; background:rgba(255,255,255,.08); border-radius:10px; padding:.25rem; }
.tabs a { border:none; background:none; text-decoration:none; color:rgba(255,255,255,.7); font-family:'DINBlack',sans-serif; font-size:.7rem; letter-spacing:.08em; text-transform:uppercase; padding:.45rem .9rem; border-radius:7px; cursor:pointer; }
.tabs a.on { background:#fff; color:var(--navy); }
.tabs .n { display:inline-block; min-width:1.3em; margin-left:.35rem; padding:0 .35em; border-radius:999px; background:var(--red); color:#fff; font-size:.62rem; }
.back { color:rgba(255,255,255,.7); font-size:.8rem; text-decoration:none; }
.back:hover { color:#fff; }
main { max-width:1080px; margin:1.6rem auto 3rem; padding:0 1.25rem; }
.card { background:#fff; border:1px solid var(--line); border-radius:16px; box-shadow:0 10px 30px rgba(20,19,42,.06); padding:1.4rem 1.5rem; }
.hd { display:flex; align-items:center; gap:.8rem; margin-bottom:.8rem; flex-wrap:wrap; }
.hd h2 { font-family:'DINBlack',sans-serif; font-weight:400; font-size:1.15rem; color:var(--navy); }
.hd .sub { color:var(--muted); font-size:.85rem; }
.hd .grow { flex:1; }
.find { height:2.2rem; width:min(260px,100%); padding:0 .8rem; border:1.5px solid var(--line); border-radius:8px; font:inherit; font-size:.88rem; }
.find:focus { outline:none; border-color:#c9c2b4; }
table { width:100%; border-collapse:collapse; font-size:.88rem; }
th { text-align:left; font-family:'DINBlack',sans-serif; font-weight:400; font-size:.64rem; text-transform:uppercase; letter-spacing:.08em; color:var(--muted); padding:.4rem .5rem; border-bottom:1px solid var(--line); white-space:nowrap; }
td { padding:.55rem .5rem; border-bottom:1px solid #f1eee8; vertical-align:middle; }
td.when, td.num { color:var(--mid); white-space:nowrap; font-size:.82rem; }
td.num { text-align:right; } th.num { text-align:right; }
tbody tr { cursor:pointer; }
tbody tr:hover td { background:#fdfbf7; }
tbody tr.on td { background:#fff5f2; }
.who { display:flex; align-items:center; gap:.6rem; min-width:0; }
.av { width:30px; height:30px; flex:none; border-radius:50%; background:#5b4fd6; color:#fff; display:flex; align-items:center; justify-content:center; font-family:'DINBlack',sans-serif; font-size:.8rem; overflow:hidden; }
.av img { width:100%; height:100%; object-fit:cover; }
.who b { display:block; font-family:'DINBlack',sans-serif; font-weight:400; color:var(--navy); }
.who small { display:block; color:var(--muted); font-size:.78rem; overflow:hidden; text-overflow:ellipsis; }
.chip { display:inline-block; font-family:'DINBlack',sans-serif; font-size:.58rem; text-transform:uppercase; letter-spacing:.06em; padding:.16rem .42rem; border-radius:5px; margin:0 .2rem .15rem 0; color:#fff; background:var(--c,#888); }
.chip.off { background:none; color:var(--muted); box-shadow:inset 0 0 0 1px #e2ddd2; }
.role { font-family:'DINBlack',sans-serif; font-size:.58rem; text-transform:uppercase; letter-spacing:.06em; color:var(--red-dark); margin-left:.3rem; }
.empty, .loading { color:var(--muted); font-size:.92rem; padding:.8rem 0; }
.msg { font-size:.85rem; color:var(--mid); min-height:1.3em; margin-top:.6rem; }
.msg.err { color:#b91c1c; }
.btn { font-family:'DINBlack',sans-serif; font-size:.68rem; text-transform:uppercase; letter-spacing:.07em; padding:.5rem .95rem; border-radius:8px; border:none; background:var(--red); color:#fff; cursor:pointer; }
.btn:hover { background:var(--red-dark); }
.btn:disabled { opacity:.55; cursor:default; }
.btn.ghost { background:none; border:1.5px solid var(--line); color:var(--mid); }
td.ck, th.ck { width:2rem; text-align:center; }
input[type=checkbox] { width:16px; height:16px; accent-color:var(--red); cursor:pointer; vertical-align:middle; }
.invite { display:flex; flex-wrap:wrap; align-items:center; gap:.6rem 1rem; margin-top:1rem; padding-top:1rem; border-top:1px solid var(--line); }
.invite .lab { font-family:'DINBlack',sans-serif; font-size:.66rem; text-transform:uppercase; letter-spacing:.08em; color:var(--muted); }
.appck { display:inline-flex; align-items:center; gap:.4rem; font-size:.88rem; border:1.5px solid var(--line); border-radius:8px; padding:.35rem .65rem .35rem .45rem; cursor:pointer; user-select:none; }
.appck img { width:20px; height:20px; border-radius:5px; }
.appck:has(input:checked) { box-shadow:inset 0 0 0 1px var(--c); border-color:var(--c); }
.invite .btn { margin-left:auto; }
.fb { border-top:1px solid #f1eee8; padding:.8rem 0; }
.fb:first-child { border-top:none; }
.fb-hd { display:flex; align-items:center; gap:.5rem; flex-wrap:wrap; font-size:.8rem; color:var(--muted); margin-bottom:.3rem; }
.fb-hd b { font-family:'DINBlack',sans-serif; font-weight:400; color:var(--navy); font-size:.86rem; }
.fb-hd .who-link { color:#5b4fd6; cursor:pointer; text-decoration:none; }
.fb-hd .who-link:hover { text-decoration:underline; }
.fb-note { white-space:pre-wrap; font-size:.92rem; color:var(--text); }
.fb-page { display:inline-block; margin-top:.3rem; font-size:.76rem; color:var(--muted); text-decoration:none; word-break:break-all; }
.fb-page:hover { color:var(--mid); text-decoration:underline; }
.denied { max-width:480px; margin:4rem auto; text-align:center; }
.denied h2 { font-family:'DINBlack',sans-serif; font-weight:400; color:var(--navy); margin-bottom:.4rem; }
.denied p { color:var(--mid); margin-bottom:1.2rem; }

/* One person: a panel from the right (the whole screen on a phone) */
.ov { position:fixed; inset:0; z-index:50; background:rgba(20,19,42,.45); display:flex; justify-content:flex-end; }
.panel { width:min(620px,100%); height:100%; overflow:auto; background:#fff; box-shadow:-10px 0 40px rgba(0,0,0,.2); padding:1.4rem 1.5rem 2rem; position:relative; animation:slide .18s ease-out; }
@keyframes slide { from { transform:translateX(30px); opacity:0; } }
.x { position:absolute; top:.9rem; right:.9rem; width:32px; height:32px; border:none; border-radius:50%; background:#f3f0eb; color:#777; font-size:1.2rem; cursor:pointer; }
.p-me { display:flex; align-items:center; gap:1rem; margin:0 0 1.2rem; padding-right:2.5rem; }
.p-me .av { width:64px; height:64px; font-size:1.6rem; }
.p-me b { display:block; font-family:'DINBlack',sans-serif; font-weight:400; font-size:1.25rem; color:var(--navy); }
.p-me > div > span { display:block; color:var(--mid); font-size:.9rem; word-break:break-all; }
.sec { border-top:1px solid var(--line); padding:1rem 0 .4rem; }
.sec h3 { font-family:'DINBlack',sans-serif; font-weight:400; font-size:.7rem; text-transform:uppercase; letter-spacing:.09em; color:var(--muted); margin-bottom:.6rem; }
.kv { display:grid; grid-template-columns:150px minmax(0,1fr); gap:.3rem .8rem; font-size:.86rem; }
.kv dt { color:var(--muted); }
.kv dd { color:var(--text); word-break:break-word; }
.stats { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:.6rem; }
.stat { border:1px solid var(--line); border-radius:10px; padding:.6rem .7rem; }
.stat b { display:block; font-family:'DINBlack',sans-serif; font-weight:400; font-size:1.2rem; color:var(--navy); line-height:1.2; }
.stat span { font-size:.74rem; color:var(--muted); }
.apps-st { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.5rem; }
.app-st { display:flex; align-items:center; gap:.55rem; border:1px solid var(--line); border-left:3px solid var(--c); border-radius:9px; padding:.45rem .6rem; font-size:.82rem; }
.app-st img { width:26px; height:26px; border-radius:6px; }
.app-st b { display:block; font-family:'DINBlack',sans-serif; font-weight:400; color:var(--navy); }
.app-st small { color:var(--mid); }
.bar { display:flex; height:7px; border-radius:4px; background:#f1eee8; overflow:hidden; margin:.4rem 0 .3rem; }
.bar i { display:block; height:100%; }
.sheets td { font-size:.82rem; }
.sheets td.t b { display:block; font-family:'DINBlack',sans-serif; font-weight:400; color:var(--navy); }
.sheets td.t small { display:block; color:var(--muted); }
.sheets a { color:#5b4fd6; text-decoration:none; font-size:.78rem; }
.sheets a:hover { text-decoration:underline; }
@media (max-width:640px) { .stats { grid-template-columns:repeat(2,minmax(0,1fr)); } .apps-st { grid-template-columns:1fr; } .kv { grid-template-columns:1fr; } .kv dt { margin-top:.3rem; } .hide-sm { display:none; } }
</style>
</head>
<body>
<nav class="gbn">
  <a class="brand" href="dashboard" title="Your dashboard"><img src="images/gameboard_icon_180.png" alt=""><span><b>GAME<span>BOARD</span></b><small>Admin</small></span></a>
  <div class="tabs" id="tabs" hidden>
    <a href="admin/waiting" data-tab="waiting" class="on">Waiting Room<span class="n" id="nWait" hidden></span></a>
    <a href="admin/users" data-tab="users">Active users</a>
    <a href="admin/feedback" data-tab="feedback">Feedback</a>
  </div>
</nav>

<main>
  <div class="loading" id="checking">Checking your account…</div>
  <div class="denied" id="denied" hidden><h2>Admins only</h2><p id="deniedMsg">Sign in with an admin account on the GameBoard dashboard, then come back.</p><a class="btn" href="dashboard">Go to the dashboard</a></div>

  <section class="card" id="vWaiting" hidden>
    <div class="hd"><h2>Waiting Room</h2><span class="sub">New requests, oldest first — once invited, they leave the list</span><span class="grow"></span><button type="button" class="btn ghost" id="wReload">Refresh</button></div>
    <div id="wList"><div class="loading">Loading…</div></div>
    <div class="invite" id="wInvite" hidden>
      <span class="lab">Invite to</span>
<?php foreach ($APPS as [$name, $icon, $slug, $c]): ?>
      <label class="appck" style="--c:<?= e($c) ?>"><input type="checkbox" value="<?= e($slug) ?>"><img src="images/<?= e($icon) ?>" alt=""><?= e($name) ?></label>
<?php endforeach; ?>
      <button type="button" class="btn" id="wGo" disabled>Invite</button>
    </div>
    <div class="msg" id="wMsg"></div>
  </section>

  <section class="card" id="vUsers" hidden>
    <div class="hd"><h2>Active users</h2><span class="sub" id="uCount"></span><span class="grow"></span><input class="find" id="uFind" type="search" placeholder="Find by name, email or studio"><button type="button" class="btn ghost" id="uReload">Refresh</button></div>
    <div id="uList"><div class="loading">Loading…</div></div>
    <div class="msg" id="uMsg"></div>
  </section>

  <section class="card" id="vFeedback" hidden>
    <div class="hd"><h2>Feedback</h2><span class="sub" id="fCount"></span><span class="grow"></span>
      <select class="find" id="fApp" style="width:auto"><option value="">Every app</option><option>CardBoard</option><option>DevBoard</option><option>PitchBoard</option><option>BillBoard</option><option>GameBoard</option></select>
      <input class="find" id="fFind" type="search" placeholder="Find in the notes"><button type="button" class="btn ghost" id="fReload" title="Read the notes again from the Admin sheet">Refresh</button></div>
    <div id="fList"><div class="loading">Loading…</div></div>
    <div class="msg" id="fMsg"></div>
  </section>
</main>

<div class="ov" id="ov" hidden><div class="panel" id="panel" role="dialog" aria-modal="true"></div></div>

<script>
(function() {
  var BASE = document.querySelector('base').getAttribute('href'), tok = '';
  try { tok = (JSON.parse(localStorage.getItem('cb_account') || 'null') || {}).token || ''; } catch (e) {}
  var APPS = <?= json_encode(array_map(function ($a) { return ['name' => $a[0], 'icon' => 'images/' . $a[1], 'key' => $a[2], 'c' => $a[3]]; }, $APPS)) ?>;
  var BYNAME = {}, BYKEY = {}; APPS.forEach(function(a) { BYNAME[a.name] = a; BYKEY[a.key] = a; });
  function $(id) { return document.getElementById(id); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function(c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function day(v) { if (!v) return '—'; var d = new Date(/^\d+$/.test(String(v)) ? +v * 1000 : String(v).replace(' ', 'T') + (/[zZ]|[+-]\d\d:?\d\d$/.test(v) ? '' : 'Z')); return isNaN(d) ? esc(v) : d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }); }
  function ago(v) {
    if (!v) return '—'; var d = new Date(String(v).replace(' ', 'T') + 'Z'); if (isNaN(d)) return esc(v);
    var s = (Date.now() - d) / 1000;
    return s < 3600 ? Math.max(1, Math.round(s / 60)) + ' min ago' : s < 86400 ? Math.round(s / 3600) + ' h ago' : s < 86400 * 30 ? Math.round(s / 86400) + ' days ago' : day(v);
  }
  function size(b) { b = +b || 0; return b < 1024 ? b + ' B' : b < 1048576 ? (b / 1024).toFixed(b < 10240 ? 1 : 0) + ' KB' : b < 1073741824 ? (b / 1048576).toFixed(b < 10485760 ? 1 : 0) + ' MB' : (b / 1073741824).toFixed(2) + ' GB'; }
  function av(name, email, img) { var n = String(name || email || '?').trim(); return '<span class="av">' + (img ? '<img src="' + esc(img) + '" alt="">' : esc(n.charAt(0).toUpperCase())) + '</span>'; }
  function post(f) {
    var fd = new FormData(); fd.append('cbt', tok); Object.keys(f).forEach(function(k) { fd.append(k, f[k]); });
    return fetch(BASE + 'push/gameboardAccount.php', { method: 'POST', body: fd }).then(function(r) { return r.json(); });
  }
  var STATE = { trial: 'Free week', subscribed: 'Subscribed', activated: 'Activated', code: 'Code', locked: 'Ended', uninvited: 'Not invited' };
  function appChips(apps) {
    return APPS.map(function(a) { var st = (apps || {})[a.key] || 'locked', on = /^(trial|subscribed|activated|code)$/.test(st);
      return '<span class="chip' + (on ? '' : ' off') + '" style="--c:' + a.c + '" title="' + esc(a.name + ': ' + (STATE[st] || st)) + '">' + esc(a.name.replace('Board', '')) + '</span>'; }).join('');
  }

  // ── Tabs ──
  // Each view has its own address, so a reload (or a bookmark) comes back to it:
  //   /admin (the Waiting Room) · /admin/waiting · /admin/users · /admin/users/{email} (that person open) · /admin/feedback
  function fromPath() {
    var m = /\/admin(?:\/(waiting|users|feedback)(?:\/([^\/?#]+))?)?\/?$/.exec(location.pathname) || [];
    return { tab: m[1] || (/users|feedback/.exec(location.hash) || ['waiting'])[0], email: m[1] === 'users' && m[2] ? decodeURIComponent(m[2]) : '' };
  }
  function pathFor(t, email) { return BASE + 'admin/' + t + (email ? '/' + encodeURIComponent(email) : ''); }
  function go(t, email, replace) {   // change the address (Back comes back here), unless it's already there
    var u = pathFor(t, email);
    if (location.pathname !== new URL(u, location.href).pathname) try { history[replace ? 'replaceState' : 'pushState']({}, '', u); } catch (e) {}
  }
  var tab = fromPath().tab;
  function showTab(t) {
    tab = t; document.querySelectorAll('#tabs [data-tab]').forEach(function(b) { b.classList.toggle('on', b.dataset.tab === t); });
    $('vWaiting').hidden = t !== 'waiting'; $('vUsers').hidden = t !== 'users'; $('vFeedback').hidden = t !== 'feedback';
    document.title = { waiting: 'Waiting Room', users: 'Active users', feedback: 'Feedback' }[t] + ' — GameBoard Admin';
    if (t === 'users' && !USERS) loadUsers();
    if (t === 'feedback' && !NOTES) loadFeedback();
  }
  $('tabs').addEventListener('click', function(e) {
    var b = e.target.closest('[data-tab]'); if (!b || e.metaKey || e.ctrlKey || e.shiftKey) return;   // ⌘-click: a new tab, as a link does
    e.preventDefault(); closeUser(true); go(b.dataset.tab); showTab(b.dataset.tab);
  });
  window.addEventListener('popstate', function() { var p = fromPath(); showTab(p.tab); if (p.email) openUser(p.email, true); else closeUser(true); });

  // ── Waiting Room ──
  function wPicked() { return [].slice.call(document.querySelectorAll('#wList tbody input:checked')).map(function(c) { return c.value; }); }
  function wApps() { return [].slice.call(document.querySelectorAll('#wInvite input:checked')).map(function(c) { return c.value; }); }
  function wSync() {
    document.querySelectorAll('#wList tbody tr').forEach(function(tr) { tr.classList.toggle('on', tr.querySelector('input').checked); });
    var all = $('wAll'), n = wPicked().length, rows = document.querySelectorAll('#wList tbody input').length;
    if (all) { all.checked = n > 0 && n === rows; all.indeterminate = n > 0 && n < rows; }
    $('wGo').disabled = !n || !wApps().length; $('wGo').textContent = n > 1 ? 'Invite ' + n : 'Invite';
  }
  function wMsg(t, bad) { $('wMsg').innerHTML = t || ''; $('wMsg').classList.toggle('err', !!bad); }
  function wShow(users) {
    var waiting = users.filter(function(u) { return u.waiting; }).length;
    $('nWait').hidden = !waiting; $('nWait').textContent = waiting;
    $('wInvite').hidden = !users.length;
    $('wList').innerHTML = !users.length ? '<div class="empty">Nobody’s waiting.</div>' :
      '<table><thead><tr><th class="ck"><input type="checkbox" id="wAll" title="Everyone"></th><th>Name</th><th>Email</th><th class="hide-sm">Signed up</th><th>Invited to</th></tr></thead><tbody>' +
      users.map(function(u) {
        var has = (u.apps || []).map(function(a) { return '<span class="chip" style="--c:' + ((BYNAME[a] || {}).c || '#888') + '">' + esc(a) + '</span>'; }).join('');
        return '<tr><td class="ck"><input type="checkbox" value="' + esc(u.email) + '"></td><td>' + (esc(u.name) || '—') + '</td><td>' + esc(u.email) + '</td><td class="when hide-sm">' + day(u.created) + '</td><td>' + (has || '<span class="chip off">Waiting</span>') + '</td></tr>';
      }).join('') + '</tbody></table>';
    wSync();
  }
  // again: the Refresh button — it says it's working, then when the list was read (or what went wrong)
  function loadWaiting(again) {
    var b = $('wReload');
    if (again) { b.disabled = true; b.textContent = 'Refreshing…'; }
    return post({ action: 'waitlist', t: Date.now() }).then(function(r) {
      if (r && r.ok) {
        wShow(r.users || []);
        var n = (r.users || []).length;
        if (again) wMsg('Updated ' + new Date().toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit', second: '2-digit' }) + ' — ' + (n ? n + (n === 1 ? ' person' : ' people') : 'nobody') + ' on the list.');
        return true;
      }
      if (r && (r.not_admin || r.need_auth)) { if (again) wMsg(r.need_auth ? 'Your sign-in has run out — sign in again, then Refresh.' : esc(r.error || 'Only admins can see this'), true); return false; }
      wMsg(esc((r && r.error) || 'Couldn’t read the Waiting Room'), true); return true;
    }, function(e) { if (again) { wMsg('Couldn’t reach GameBoard — ' + esc((e && e.message) || 'try again'), true); return true; } throw e; })
      .then(function(ok) { b.disabled = false; b.textContent = 'Refresh'; return ok; }, function(e) { b.disabled = false; b.textContent = 'Refresh'; throw e; });
  }
  $('wReload').onclick = function() { wMsg(''); loadWaiting(true); };
  $('wList').addEventListener('click', function(ev) {
    if (ev.target.id === 'wAll') { document.querySelectorAll('#wList tbody input').forEach(function(c) { c.checked = ev.target.checked; }); wSync(); return; }
    var tr = ev.target.closest('tbody tr'); if (!tr) return;
    if (ev.target.tagName !== 'INPUT') { var c = tr.querySelector('input'); c.checked = !c.checked; }
    wSync();
  });
  $('wInvite').addEventListener('change', wSync);
  $('wGo').onclick = function() {
    var who = wPicked(), which = wApps(), b = $('wGo'); if (!who.length || !which.length) return;
    b.disabled = true; b.textContent = 'Inviting…'; wMsg('');
    post({ action: 'letin', emails: JSON.stringify(who), apps: JSON.stringify(which) }).then(function(r) {
      if (!r || !r.ok) throw new Error(r && r.error ? r.error : 'No response');
      wShow(r.users || []); USERS = null;   // the active list changes too
      var done = r.done || [], unmailed = done.filter(function(d) { return !d.mailed; });
      var t = done.length ? '✓ Invited ' + done.length + (done.length === 1 ? ' person' : ' people') + ' — we emailed ' + (unmailed.length ? 'all but ' + unmailed.map(function(d) { return esc(d.email); }).join(', ') + ' (let them know yourself)' : 'them') + '.' : 'Nobody new to invite — they already had those apps.';
      if ((r.errors || []).length) t += '<br>' + r.errors.map(esc).join('<br>');
      wMsg(t, unmailed.length > 0 || (r.errors || []).length > 0);
    }).catch(function(e) { wMsg(esc(e.message), true); wSync(); });
  };

  // ── Active users ──
  var USERS = null;
  function uShow() {
    var q = $('uFind').value.trim().toLowerCase(), list = (USERS || []).filter(function(u) { return !q || [u.name, u.email, u.studio].join(' ').toLowerCase().indexOf(q) >= 0; });
    $('uCount').textContent = USERS ? (q ? list.length + ' of ' : '') + USERS.length + (USERS.length === 1 ? ' person' : ' people') + ' · last seen first' : '';
    $('uList').innerHTML = !list.length ? '<div class="empty">' + (q ? 'Nobody matches “' + esc(q) + '”.' : 'Nobody yet.') + '</div>' :
      '<table><thead><tr><th>Who</th><th>Apps</th><th class="num hide-sm">Sheets</th><th class="hide-sm">Joined</th><th>Last seen</th></tr></thead><tbody>' +
      list.map(function(u) {
        return '<tr data-email="' + esc(u.email) + '"><td><div class="who">' + av(u.name, u.email, u.image) + '<div style="min-width:0"><b>' + (esc(u.name) || esc(u.email.split('@')[0])) + (u.role === 'admin' ? '<span class="role">Admin</span>' : '') + '</b><small>' + esc(u.email) + (u.studio ? ' · ' + esc(u.studio) : '') + '</small></div></div></td>' +
          '<td>' + appChips(u.apps) + '</td><td class="num hide-sm">' + (u.sheets || 0) + '</td><td class="when hide-sm">' + day(u.created) + '</td><td class="when">' + ago(u.seen) + '</td></tr>';
      }).join('') + '</tbody></table>';
  }
  function loadUsers() {
    $('uList').innerHTML = '<div class="loading">Loading…</div>'; $('uMsg').textContent = '';
    return post({ action: 'adminusers' }).then(function(r) {
      if (!r || !r.ok) throw new Error(r && r.error ? r.error : 'No response');
      USERS = r.users || []; uShow();
    }).catch(function(e) { $('uList').innerHTML = ''; $('uMsg').textContent = 'Couldn’t read the accounts — ' + e.message; $('uMsg').classList.add('err'); });
  }
  $('uFind').oninput = uShow;
  $('uReload').onclick = loadUsers;
  $('uList').addEventListener('click', function(ev) { var tr = ev.target.closest('tr[data-email]'); if (tr) openUser(tr.dataset.email); });

  // ── Feedback ──
  var NOTES = null;
  function fShow() {
    var q = $('fFind').value.trim().toLowerCase(), app = $('fApp').value;
    var list = (NOTES || []).filter(function(n) { return (!app || n.app === app) && (!q || [n.note, n.name, n.email].join(' ').toLowerCase().indexOf(q) >= 0); });
    $('fCount').textContent = NOTES ? (list.length !== NOTES.length ? list.length + ' of ' : '') + NOTES.length + (NOTES.length === 1 ? ' note' : ' notes') + ' · newest first' : '';
    $('fList').innerHTML = !list.length ? '<div class="empty">' + (NOTES && NOTES.length ? 'No notes match.' : 'No feedback yet.') + '</div>' : list.map(function(n) {
      var a = BYNAME[n.app] || { c: '#e5604f' }, who = n.name || n.email || 'Someone (not signed in)';
      return '<div class="fb"><div class="fb-hd"><span class="chip" style="--c:' + a.c + '">' + esc(n.app) + '</span>' +
        (n.email ? '<a class="who-link" data-email="' + esc(n.email) + '" title="' + esc(n.email) + '">' + esc(who) + '</a>' : '<b>' + esc(who) + '</b>') +
        '<span>· ' + ago(String(n.date).replace('T', ' ').replace(/Z$/, '')) + '</span></div>' +
        '<div class="fb-note">' + esc(n.note) + '</div>' + (n.page ? '<a class="fb-page" href="' + esc(n.page) + '" target="_blank" rel="noopener">' + esc(n.page) + '</a>' : '') + '</div>';
    }).join('');
  }
  function loadFeedback(refresh) {
    $('fList').innerHTML = '<div class="loading">' + (refresh ? 'Reading the notes from the Admin sheet…' : 'Loading…') + '</div>'; $('fMsg').textContent = '';
    return post(refresh ? { action: 'adminfeedback', refresh: '1' } : { action: 'adminfeedback' }).then(function(r) {
      if (!r || !r.ok) throw new Error(r && r.error ? r.error : 'No response');
      NOTES = r.notes || []; fShow();
    }).catch(function(e) { $('fList').innerHTML = ''; $('fMsg').textContent = 'Couldn’t read the feedback — ' + e.message; $('fMsg').classList.add('err'); });
  }
  $('fFind').oninput = fShow; $('fApp').onchange = fShow;
  $('fReload').onclick = function() { loadFeedback(true); };
  $('fList').addEventListener('click', function(ev) { var w = ev.target.closest('[data-email]'); if (w) openUser(w.dataset.email); });

  // ── One person ──
  function closeUser(quiet) {   // quiet: the address is already being changed
    if ($('ov').hidden) return;
    $('ov').hidden = true; document.body.style.overflow = '';
    if (!quiet && fromPath().email) go('users');
  }
  $('ov').addEventListener('click', function(e) { if (e.target === $('ov') || e.target.closest('[data-x]')) closeUser(); });
  document.addEventListener('keydown', function(e) { if (e.key === 'Escape' && !$('ov').hidden) closeUser(); });
  function openUser(email, fromAddress) {
    if (!fromAddress) go('users', email);
    var p = $('panel'), lite = (USERS || []).filter(function(u) { return u.email === email; })[0] || { email: email };
    p.innerHTML = '<button type="button" class="x" data-x title="Close">×</button><div class="p-me">' + av(lite.name, email, lite.image) + '<div><b>' + (esc(lite.name) || esc(email)) + '</b><span>' + esc(email) + '</span></div></div><div class="loading">Loading their account…</div>';
    $('ov').hidden = false; document.body.style.overflow = 'hidden';
    post({ action: 'adminuser', email: email }).then(function(r) {
      if (!r || !r.ok) throw new Error(r && r.error ? r.error : 'No response');
      p.innerHTML = userHTML(r);
    }).catch(function(e) { p.querySelector('.loading').textContent = 'Couldn’t read this account — ' + e.message; });
  }
  function userHTML(r) {
    var u = r.user || {}, st = r.storage || {}, s = r.stats || {}, h = '<button type="button" class="x" data-x title="Close">×</button>';
    h += '<div class="p-me">' + av(u.Name, u.Email, u.Image) + '<div><b>' + (esc(u.Name) || esc(String(u.Email).split('@')[0])) + (String(u.Role || '').toLowerCase() === 'admin' ? '<span class="role">Admin</span>' : '') + '</b><span>' + esc(u.Email) + (u.Studio ? ' · ' + esc(u.Studio) : '') + '</span></div></div>';
    // Numbers
    h += '<div class="stats">' +
      '<div class="stat"><b>' + (s.sheets || 0) + '</b><span>sheets</span></div>' +
      '<div class="stat"><b>' + size(st.bytes) + '</b><span>on the server</span></div>' +
      '<div class="stat"><b>' + ago(u['Last Seen']) + '</b><span>last seen</span></div>' +
      '<div class="stat"><b>' + day(u.Created) + '</b><span>joined</span></div></div>';
    // Apps
    h += '<div class="sec"><h3>Apps' + (r.all_in_one ? ' · all-in-one plan' : '') + '</h3><div class="apps-st">' + APPS.map(function(a) {
      var x = (r.apps || {})[a.key] || {}, n = (s.by_app || {})[a.key] || 0;
      var what = (STATE[x.state] || x.state || '—') + (x.plan ? ' (' + esc(x.plan) + ')' : '') + (x.until && x.state !== 'activated' && x.state !== 'locked' && x.state !== 'uninvited' ? ' · until ' + day(x.until) : '');
      return '<div class="app-st" style="--c:' + a.c + '"><img src="' + esc(a.icon) + '" alt=""><div><b>' + esc(a.name) + '</b><small>' + what + (n ? ' · ' + n + (n === 1 ? ' sheet' : ' sheets') : '') + '</small></div></div>';
    }).join('') + '</div></div>';
    // Storage
    var pp = st.bytes ? Math.round(st.pictures / st.bytes * 100) : 0;
    h += '<div class="sec"><h3>Storage</h3><div style="font-size:.9rem"><b>' + size(st.bytes) + '</b> used across ' + (st.sheets || 0) + (st.sheets === 1 ? ' sheet' : ' sheets') + '</div>' +
      (st.bytes ? '<div class="bar"><i style="width:' + pp + '%;background:#5b4fd6"></i><i style="width:' + (100 - pp) + '%;background:#b9b3ee"></i></div>' : '') +
      '<div style="font-size:.8rem;color:var(--mid)">Pictures ' + size(st.pictures) + ' (' + (st.files || 0) + ' files) · Sheet data ' + size(st.data) + '</div></div>';
    // Sheets
    var sh = r.sheets || [];
    h += '<div class="sec"><h3>Sheets</h3>' + (!sh.length ? '<div class="empty">No sheets set up yet.</div>' :
      '<table class="sheets"><thead><tr><th>Sheet</th><th>App</th><th class="num">Size</th><th class="hide-sm">Opened</th><th></th></tr></thead><tbody>' + sh.map(function(x) {
        var a = BYKEY[x.app];
        return '<tr style="cursor:default"><td class="t"><b>' + (esc(x.title) || '<span style="color:var(--muted)">Untitled</span>') + '</b><small>' + esc(x.summary || x.id) + '</small></td>' +
          '<td>' + (a ? '<span class="chip" style="--c:' + a.c + '">' + esc(a.name) + '</span>' : '<span class="chip off">Not opened</span>') + '</td>' +
          '<td class="num">' + size((x.pictures || 0) + (x.data || 0)) + '</td><td class="when hide-sm">' + day(x.opened) + '</td>' +
          '<td style="white-space:nowrap">' + (a ? '<a href="' + esc(BASE + encodeURIComponent(x.id) + '/' + x.app) + '" target="_blank" rel="noopener">Open</a> · ' : '') + '<a href="https://docs.google.com/spreadsheets/d/' + encodeURIComponent(x.id) + '" target="_blank" rel="noopener">Sheet</a></td></tr>';
      }).join('') + '</tbody></table>') + '</div>';
    // Account: the Admin sheet's row as it is
    var keys = ['Status', 'Role', 'Plan', 'Period End', 'Trial Start', 'Trial End', 'Trial Apps', 'CardBoard', 'DevBoard', 'PitchBoard', 'BillBoard', 'All Apps', 'App Codes', 'Code Until', 'Codes Used', 'Activated', 'Stripe Customer', 'Stripe Subscription', 'Created', 'Last Seen'];
    Object.keys(u).forEach(function(k) { if (keys.indexOf(k) < 0 && !/^(Email|Name|Studio|Image|Sheets)$/.test(k)) keys.push(k); });
    h += '<div class="sec"><h3>Account (Admin sheet)</h3><dl class="kv">' + keys.filter(function(k) { return String(u[k] == null ? '' : u[k]).trim(); }).map(function(k) {
      return '<dt>' + esc(k) + '</dt><dd>' + esc(u[k]) + '</dd>';
    }).join('') + '</dl></div>';
    return h;
  }

  // ── Admins only ──
  if (!tok) { $('checking').hidden = true; $('denied').hidden = false; return; }
  loadWaiting().then(function(ok) {
    $('checking').hidden = true;
    if (!ok) { $('denied').hidden = false; $('deniedMsg').textContent = 'This page is for GameBoard admins. Signed in as someone else? Switch accounts on the dashboard.'; return; }
    $('tabs').hidden = false; var p0 = fromPath();
    if (!/\/admin\/(waiting|users|feedback)/.test(location.pathname)) go(p0.tab, '', true);   // /admin (or an old #users link) → its own address
    showTab(p0.tab); if (p0.email) openUser(p0.email, true);
  }).catch(function() { $('checking').textContent = 'Couldn’t reach the server — try again in a moment.'; });
})();
</script>
</body>
</html>
