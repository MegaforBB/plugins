/* Blog — tek JS (vanilla). JS kapalıyken tüm sayfalar çalışır; bu dosya yalnızca iyileştirme yapar.
   Tema sayfalar arasında yalnız içeriği değiştirir (soft-nav): sayfaya özgü bağlamalar her geçişte yeniden çalışır. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  function init() {
    // Yanıt formu: "Yanıtla" düğmesi formu açar
    $$('[data-bl-reply]').forEach(function (b) {
      if (b.__bl) return; b.__bl = 1;
      b.addEventListener('click', function () {
        var f = document.getElementById(b.getAttribute('data-bl-reply'));
        if (!f) return;
        f.hidden = !f.hidden;
        if (!f.hidden) { var t = $('textarea', f); if (t) t.focus(); }
      });
    });
    // Kapak önizleme
    $$('input[data-bl-cover]').forEach(function (inp) {
      if (inp.__bl) return; inp.__bl = 1;
      inp.addEventListener('change', function () {
        var out = document.getElementById(inp.getAttribute('data-bl-cover'));
        if (!out || !inp.files || !inp.files[0]) return;
        out.src = URL.createObjectURL(inp.files[0]); out.hidden = false;
      });
    });
    // Karakter sayacı (özet, SEO alanları)
    $$('[data-bl-count]').forEach(function (el) {
      if (el.__bl) return; el.__bl = 1;
      var out = document.getElementById(el.getAttribute('data-bl-count'));
      var max = parseInt(el.getAttribute('maxlength') || '0', 10);
      var up = function () { if (out) out.textContent = el.value.length + (max ? ' / ' + max : ''); };
      el.addEventListener('input', up); up();
    });
  }

  function bindOnce() {
    if (window.__blBound) return; window.__blBound = 1;
    // Bağlantıyı kopyala
    document.addEventListener('click', function (e) {
      var b = e.target.closest && e.target.closest('[data-bl-copy]');
      if (!b || !navigator.clipboard) return;
      navigator.clipboard.writeText(b.getAttribute('data-bl-copy')).then(function () {
        var old = b.textContent; b.textContent = b.getAttribute('data-done') || 'OK';
        setTimeout(function () { b.textContent = old; }, 1500);
      });
    });
    // Beğeni: AJAX, hata olursa normal form gönderimi
    document.addEventListener('submit', function (e) {
      var f = e.target;
      if (!f.matches || !f.matches('form[data-bl-like]')) return;
      e.preventDefault();
      fetch(f.action, { method: 'POST', body: new FormData(f), headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d || !d.ok) { f.submit(); return; }
          var b = $('button', f);
          b.setAttribute('aria-pressed', d.liked ? 'true' : 'false');
          var n = $('[data-bl-likes]', f); if (n) n.textContent = d.count;
        })
        .catch(function () { f.submit(); });
    });
    // Silme/moderasyon onayı
    document.addEventListener('submit', function (e) {
      var f = e.target, msg = f.getAttribute && f.getAttribute('data-confirm');
      if (msg && !window.confirm(msg)) e.preventDefault();
    });
  }

  bindOnce(); init();
  document.addEventListener('mfbb:soft-nav:loaded', init);
})();
