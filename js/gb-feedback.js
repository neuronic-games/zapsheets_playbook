/**
 * gb-feedback.js — the Feedback item in every GameBoard app's menu.
 *
 *   GBFeedback.open('CardBoard')   // or DevBoard, PitchBoard, BillBoard, GameBoard
 *
 * A NoteBoard-style note (gold, like the NoteBoard feedback form) sent to push/feedback.php, which adds it to the
 * GameBoard Admin sheet ("[App] notes" tab). Signed in, the account's name and email go with it.
 * The dialog pattern: ✕ / Esc / a click outside shakes it while something's written; Cancel always closes; ⌘Enter sends.
 */
(function () {
  if (window.GBFeedback) return;
  var CSS = '' +
    '.gbf-ov{position:fixed;inset:0;z-index:100000;background:rgba(20,18,30,.5);display:flex;align-items:flex-start;justify-content:center;padding:6vh 1rem;overflow:auto;animation:gbfFade .15s ease}' +
    '.gbf{position:relative;width:min(460px,100%);background:#fff;border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,.25);padding:1.6rem 1.6rem 1.4rem;font-family:"DINRegular",Arial,sans-serif;color:#1a1a1a;animation:gbfPop .18s cubic-bezier(.3,1.4,.5,1)}' +
    '.gbf.shake{animation:gbfShake .35s}' +
    '.gbf-x{position:absolute;top:.8rem;right:.8rem;width:30px;height:30px;border:none;border-radius:50%;background:#f3f0eb;color:#777;font-size:1.1rem;cursor:pointer;line-height:1}' +
    '.gbf-x:hover{background:#e9e4dc}' +
    '.gbf-k{font-family:"DINBlack",sans-serif;font-size:.7rem;letter-spacing:.09em;text-transform:uppercase;color:#c8860a;margin-bottom:.25rem;display:flex;align-items:center;gap:.4rem}' +
    '.gbf h2{font-family:"DINBlack",sans-serif;font-size:1.35rem;margin:0 0 .35rem;color:#111;font-weight:400}' +
    '.gbf p.gbf-sub{margin:0 0 1rem;font-size:.9rem;color:#6b6b6b;line-height:1.45}' +
    '.gbf label{display:block;font-family:"DINBlack",sans-serif;font-size:.68rem;letter-spacing:.07em;text-transform:uppercase;color:#888;margin:0 0 .3rem}' +
    '.gbf textarea,.gbf input{display:block;width:100%;box-sizing:border-box;padding:.65rem .85rem;font:inherit;font-size:.95rem;color:#111;border:1.5px solid #d0ccc5;border-radius:9px;background:#fafaf8;outline:none;margin:0 0 .9rem}' +
    '.gbf textarea{min-height:150px;resize:vertical;line-height:1.5}' +
    '.gbf textarea:focus,.gbf input:focus{border-color:#c8860a;background:#fff}' +
    '.gbf .gbf-row{display:grid;grid-template-columns:1fr 1fr;gap:.6rem}' +
    '.gbf .gbf-who{font-size:.85rem;color:#6b6b6b;margin:-.3rem 0 1rem}' +
    '.gbf .gbf-who b{color:#111;font-family:"DINBlack",sans-serif;font-weight:400}' +
    '.gbf-err{color:#b91c1c;font-size:.85rem;min-height:1rem;margin:-.4rem 0 .5rem}' +
    '.gbf-btns{display:flex;gap:.6rem;justify-content:flex-end}' +
    '.gbf-btns button{height:2.6rem;border-radius:9px;font-family:"DINBlack",sans-serif;font-size:.8rem;letter-spacing:.08em;text-transform:uppercase;cursor:pointer;padding:0 1.2rem}' +
    '.gbf-cancel{background:#fff;border:1.5px solid #d0ccc5;color:#555}' +
    '.gbf-send{background:#c8860a;border:none;color:#fff;box-shadow:0 2px 8px rgba(200,134,10,.3)}' +
    '.gbf-send:hover{background:#a06d08}.gbf-send:disabled{opacity:.5;cursor:default}' +
    '.gbf-done{text-align:center;padding:.6rem 0 .2rem}' +
    '.gbf-done .gbf-ok{width:64px;height:64px;border-radius:50%;background:#16a34a;display:inline-flex;align-items:center;justify-content:center;margin-bottom:.9rem;box-shadow:0 4px 16px rgba(22,163,74,.28)}' +
    '@keyframes gbfFade{from{opacity:0}}@keyframes gbfPop{from{transform:scale(.95);opacity:0}}' +
    '@keyframes gbfShake{0%,100%{transform:none}20%{transform:translateX(-8px)}40%{transform:translateX(8px)}60%{transform:translateX(-5px)}80%{transform:translateX(5px)}}' +
    '@media (max-width:480px){.gbf .gbf-row{grid-template-columns:1fr}}';
  var NOTE_ICON = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function acct() {   // the GameBoard account kept in this browser (all the apps share it)
    try { if (window.GBAccount && GBAccount.account && GBAccount.account()) return { a: GBAccount.account(), t: (GBAccount.token && GBAccount.token()) || '' }; } catch (e) {}
    try { var s = JSON.parse(localStorage.getItem('cb_account') || 'null'); if (s && s.account) return { a: s.account, t: s.token || '' }; } catch (e) {}
    return { a: null, t: '' };
  }
  // The app's root: where this script was loaded from (…/js/gb-feedback.js), else the page's <base>
  var ROOT = (function () { var c = document.currentScript; return c && c.src ? c.src.replace(/js\/gb-feedback\.js.*$/, '') : ''; })();
  function base() { if (ROOT) return ROOT; var b = document.querySelector('base'); return b ? b.href : (location.origin + '/'); }

  function open(app) {
    if (document.getElementById('gbfOv')) return;
    if (!document.getElementById('gbfCss')) { var st = document.createElement('style'); st.id = 'gbfCss'; st.textContent = CSS; document.head.appendChild(st); }
    var ac = acct(), a = ac.a, who = a ? (a.name || a.email || '') : '';
    var ov = document.createElement('div'); ov.className = 'gbf-ov'; ov.id = 'gbfOv';
    ov.innerHTML = '<div class="gbf" role="dialog" aria-modal="true" aria-labelledby="gbfTitle">' +
      '<button type="button" class="gbf-x" data-a="x" title="Close">\u00d7</button>' +
      '<div class="gbf-k">' + NOTE_ICON + 'Feedback \u00b7 ' + esc(app) + '</div>' +
      '<h2 id="gbfTitle">Tell us what you think</h2>' +
      '<p class="gbf-sub">An idea, something that didn\u2019t work, something you love \u2014 it comes straight to us.</p>' +
      '<label for="gbfNote">Your feedback</label><textarea id="gbfNote" maxlength="5000" placeholder="What\u2019s on your mind?"></textarea>' +
      (a ? '<div class="gbf-who">From <b>' + esc(who) + '</b>' + (a.name && a.email ? ' \u00b7 ' + esc(a.email) : '') + '</div>'
         : '<div class="gbf-row"><div><label for="gbfName">Name <span style="text-transform:none;letter-spacing:0;color:#bbb;font-family:DINRegular,sans-serif">optional</span></label><input id="gbfName" maxlength="100" autocomplete="name"></div>' +
           '<div><label for="gbfEmail">Email <span style="text-transform:none;letter-spacing:0;color:#bbb;font-family:DINRegular,sans-serif">optional</span></label><input id="gbfEmail" type="email" maxlength="200" autocomplete="email"></div></div>') +
      '<div class="gbf-err" id="gbfErr"></div>' +
      '<div class="gbf-btns"><button type="button" class="gbf-cancel" data-a="cancel">Cancel</button><button type="button" class="gbf-send" data-a="send">Send</button></div></div>';
    document.body.appendChild(ov);
    var dlg = ov.querySelector('.gbf'), ta = ov.querySelector('#gbfNote'), sent = false;
    function dirty() { return !sent && (ta.value.trim() !== '' || ['gbfName', 'gbfEmail'].some(function (id) { var e = document.getElementById(id); return e && e.value.trim(); })); }
    function close() { document.removeEventListener('keydown', key, true); ov.remove(); }
    function tryClose() { if (dirty()) { dlg.classList.remove('shake'); void dlg.offsetWidth; dlg.classList.add('shake'); } else close(); }
    function send() {
      var note = ta.value.trim(), err = document.getElementById('gbfErr'), btn = ov.querySelector('.gbf-send');
      if (!note) { err.textContent = 'Write your feedback first'; ta.focus(); return; }
      btn.disabled = true; btn.textContent = 'Sending\u2026'; err.textContent = '';
      var fd = new FormData();
      fd.append('app', app); fd.append('note', note); fd.append('page', location.href.split('#')[0]);
      if (a) { fd.append('name', a.name || ''); fd.append('email', a.email || ''); }
      else { fd.append('name', (document.getElementById('gbfName') || {}).value || ''); fd.append('email', (document.getElementById('gbfEmail') || {}).value || ''); }
      if (ac.t) fd.append('cbt', ac.t);
      fetch(new URL('push/feedback.php', base()).href, { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (r) {
        if (!r || !r.ok) throw new Error(r && r.error ? r.error : 'Couldn\u2019t send it \u2014 please try again');
        sent = true;
        dlg.innerHTML = '<button type="button" class="gbf-x" data-a="x" title="Close">\u00d7</button><div class="gbf-done">' +
          '<div class="gbf-ok"><svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg></div>' +
          '<h2>Thank you!</h2><p class="gbf-sub" style="margin-bottom:1.2rem">We read every note.</p>' +
          '<div class="gbf-btns" style="justify-content:center"><button type="button" class="gbf-send" data-a="cancel">Close</button></div></div>';
      }).catch(function (e) { err.textContent = e.message; btn.disabled = false; btn.textContent = 'Send'; });
    }
    function key(e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); tryClose(); }
      else if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) { e.preventDefault(); e.stopPropagation(); if (!sent) send(); }
    }
    ov.addEventListener('click', function (e) {
      var b = e.target.closest('[data-a]');
      if (b) { var w = b.dataset.a; if (w === 'cancel') close(); else if (w === 'x') tryClose(); else if (w === 'send') send(); }
      else if (e.target === ov) tryClose();
    });
    document.addEventListener('keydown', key, true);
    setTimeout(function () { ta.focus(); }, 40);
  }
  window.GBFeedback = { open: open };
})();
