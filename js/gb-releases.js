/**
 * gb-releases.js — the Releases item in an app's menu: that app's entries from changelog.json, newest first.
 *
 *   GBReleases.open('cardboard', 'CardBoard')
 *
 * Same dialog pattern as the others: ✕, Esc, a click outside or Close shut it (nothing to lose).
 */
(function () {
  if (window.GBReleases) return;
  var CSS = '' +
    '.gbr-ov{position:fixed;inset:0;z-index:100000;background:rgba(20,18,30,.5);display:flex;align-items:center;justify-content:center;padding:1rem;animation:gbrFade .15s ease}' +
    '.gbr{position:relative;width:min(500px,100%);max-height:84vh;display:flex;flex-direction:column;background:#fff;border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,.25);padding:1.5rem 1.5rem 1.2rem;font-family:"DINRegular",Arial,sans-serif;color:#1a1a1a}' +
    '.gbr-x{position:absolute;top:.8rem;right:.8rem;width:30px;height:30px;border:none;border-radius:50%;background:#f1f0f6;color:#777;font-size:1.1rem;cursor:pointer;line-height:1}' +
    '.gbr h2{font-family:"DINBlack",sans-serif;font-size:1.05rem;text-transform:uppercase;letter-spacing:.07em;margin:0 0 .2rem;color:#111;font-weight:400}' +
    '.gbr-sub{margin:0 0 1rem;font-size:.82rem;color:#8a8fa8}' +
    '.gbr-body{overflow-y:auto;flex:1;display:flex;flex-direction:column;gap:1.2rem;padding-right:.3rem}' +
    '.gbr-rel{display:flex;flex-direction:column;gap:.4rem}' +
    '.gbr-ver{font-family:"DINBlack",sans-serif;font-size:.7rem;text-transform:uppercase;letter-spacing:.08em;color:var(--gb-accent,#5b4fd6)}' +
    '.gbr-f{font-size:.86rem;color:#333;line-height:1.45;padding-left:1rem;position:relative}' +
    '.gbr-f::before{content:"";position:absolute;left:.15rem;top:.55em;width:5px;height:5px;border-radius:50%;background:var(--gb-accent,#5b4fd6);opacity:.6}' +
    '.gbr-f b{font-family:"DINBlack",sans-serif;font-weight:400}' +
    '.gbr-btns{display:flex;justify-content:flex-end;padding-top:1rem}' +
    '.gbr-btns button{height:2.4rem;padding:0 1.3rem;border:none;border-radius:9px;background:var(--gb-accent,#5b4fd6);color:#fff;font-family:"DINBlack",sans-serif;font-size:.78rem;letter-spacing:.08em;text-transform:uppercase;cursor:pointer}' +
    '.gbr-muted{color:#aaa;font-size:.85rem}' +
    '@keyframes gbrFade{from{opacity:0}}';
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  var ROOT = (function () { var c = document.currentScript; return c && c.src ? c.src.replace(/js\/gb-releases\.js.*$/, '') : ''; })();
  function base() { if (ROOT) return ROOT; var b = document.querySelector('base'); return b ? b.href : (location.origin + '/'); }
  // "Title — what it does": the part before the dash in bold
  function feature(f) { var m = /^(.{2,60}?) — (.+)$/.exec(String(f)); return m ? '<b>' + esc(m[1]) + '</b> — ' + esc(m[2]) : esc(f); }

  function open(app, name) {
    if (document.getElementById('gbrOv')) return;
    if (!document.getElementById('gbrCss')) { var st = document.createElement('style'); st.id = 'gbrCss'; st.textContent = CSS; document.head.appendChild(st); }
    var ov = document.createElement('div'); ov.className = 'gbr-ov'; ov.id = 'gbrOv';
    ov.innerHTML = '<div class="gbr" role="dialog" aria-modal="true" aria-labelledby="gbrTitle"><button type="button" class="gbr-x" data-x title="Close">×</button>' +
      '<h2 id="gbrTitle">Releases</h2><p class="gbr-sub">What’s new in ' + esc(name || app) + '</p>' +
      '<div class="gbr-body"><span class="gbr-muted">Loading…</span></div><div class="gbr-btns"><button type="button" data-x>Close</button></div></div>';
    document.body.appendChild(ov);
    function close() { document.removeEventListener('keydown', key, true); ov.remove(); }
    function key(e) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } }
    ov.addEventListener('click', function (e) { if (e.target === ov || e.target.closest('[data-x]')) close(); });
    document.addEventListener('keydown', key, true);
    var body = ov.querySelector('.gbr-body');
    fetch(new URL('changelog.json?v=' + Date.now(), base()).href).then(function (r) { return r.json(); }).then(function (all) {
      var list = (all || []).filter(function (r) { return !r.apps || r.apps.indexOf(app) !== -1; });
      body.innerHTML = list.length ? list.map(function (r) {
        return '<div class="gbr-rel"><div class="gbr-ver">' + esc(r.version || '') + '</div>' + (r.features || []).map(function (f) { return '<div class="gbr-f">' + feature(f) + '</div>'; }).join('') + '</div>';
      }).join('') : '<span class="gbr-muted">No release notes yet.</span>';
    }).catch(function () { body.innerHTML = '<span class="gbr-muted">Couldn’t load the release notes.</span>'; });
  }
  window.GBReleases = { open: open };
})();
