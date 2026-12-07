/* Vitrin — tek JS (vanilla). JS kapalıyken tüm sayfalar çalışır; bu dosya yalnızca iyileştirme yapar. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  function init() {
  document.documentElement.classList.add('sc-js');
  // Sekmeler: gerçek bağlantılar (#hash), JS yoksa tüm paneller alt alta görünür
  $$('[data-sc="tabs"]').forEach(function (root) {
    if (root.__sc) return; root.__sc = 1;
    var tabs = $$('a[data-panel]', root), panels = $$('.sc-tabpanel', root.parentNode);
    function show(id) {
      tabs.forEach(function (t) {
        if (t.dataset.panel === id) { t.setAttribute('aria-current', 'page'); } else { t.removeAttribute('aria-current'); }
      });
      panels.forEach(function (p) { p.hidden = p.id !== id; });
    }
    tabs.forEach(function (t) {
      t.addEventListener('click', function (e) { e.preventDefault(); show(t.dataset.panel); history.replaceState(null, '', '#' + t.dataset.panel); });
    });
    var h = location.hash.slice(1);
    show(tabs.some(function (t) { return t.dataset.panel === h; }) ? h : tabs[0].dataset.panel);
  });

  // Galeri + lightbox
  $$('[data-sc="gallery"]').forEach(function (g) {
    if (g.__sc) return; g.__sc = 1;
    var main = $('.sc-gal__main', g), img = $('img', main), dlg = $('dialog', g), big = dlg && $('img', dlg), thumbs = $$('.sc-thumbs button', g);
    thumbs.forEach(function (b) {
      b.addEventListener('click', function () {
        if (img) { img.src = b.dataset.full; }
        thumbs.forEach(function (x) { x.setAttribute('aria-current', x === b ? 'true' : 'false'); });
      });
    });
    main.addEventListener('click', function () {
      if (!dlg || !img || !dlg.showModal) return;
      big.src = img.src; dlg.showModal();
    });
    if (dlg) dlg.addEventListener('click', function () { dlg.close(); });
  });

  }

  function bindOnce() {
  if (window.__scBound) return; window.__scBound = 1;
  // Tepki: AJAX, hata olursa normal form gönderimi
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f.matches || !f.matches('form[data-sc-react]')) return;
    e.preventDefault();
    var btn = e.submitter, fd = new FormData(f);
    if (btn && btn.name) fd.set(btn.name, btn.value);
    fetch(f.action, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) { if (d && d.ok) { location.reload(); } else { f.submit(); } })
      .catch(function () { f.submit(); });
  });

  }

  function init2() {
  // Sürükle-bırak yükleme: sınıf + seçilen dosya adı
  $$('[data-sc="drop"]').forEach(function (z) {
    if (z.__sc) return; z.__sc = 1;
    var inp = $('input[type=file]', z), out = $('.sc-drop__names', z);
    ['dragenter', 'dragover'].forEach(function (ev) { z.addEventListener(ev, function (e) { e.preventDefault(); z.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { z.addEventListener(ev, function () { z.classList.remove('is-over'); }); });
    z.addEventListener('drop', function (e) { e.preventDefault(); if (e.dataTransfer.files.length) { inp.files = e.dataTransfer.files; inp.dispatchEvent(new Event('change')); } });
    inp.addEventListener('change', function () { out.textContent = Array.prototype.map.call(inp.files, function (f) { return f.name; }).join(', '); });
  });

  // Fiyat alanları: yalnız ücretliyken göster
  $$('[data-sc="price"]').forEach(function (root) {
    if (root.__sc) return; root.__sc = 1;
    var price = $('[name=price]', root), mode = $('[name=purchase_mode]', root), ext = $('[data-sc-ext]', root), gateBox = $('[data-sc-gate]', root), paid = $('[data-sc-paid]', root);
    function sync() {
      var isPaid = parseFloat((price.value || '0').replace(',', '.')) > 0;
      paid.hidden = !isPaid; gateBox.hidden = isPaid;
      if (ext) ext.hidden = !isPaid;
    }
    price.addEventListener('input', sync); if (mode) mode.addEventListener('change', sync); sync();
  });

  }

  function bindMore() {
  if (window.__scBound2) return; window.__scBound2 = 1;
  // İndir: çift tık koruması
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-sc-download]');
    if (!a || a.getAttribute('aria-disabled') === 'true') return;
    a.setAttribute('aria-disabled', 'true');
    setTimeout(function () { a.removeAttribute('aria-disabled'); }, 2500);
  });

  // SHA-256 kopyala: düğme metni 1,5 sn "Kopyalandı" olur
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-sc-copy]');
    if (!b || !navigator.clipboard) return;
    navigator.clipboard.writeText(b.dataset.scCopy).then(function () {
      var old = b.textContent; b.textContent = b.dataset.done || 'OK';
      setTimeout(function () { b.textContent = old; }, 1500);
    });
  });

  // Rapor penceresi
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-sc-open]');
    var d = b && document.getElementById(b.dataset.scOpen);
    if (d && d.showModal) { e.preventDefault(); d.showModal(); }
  });
  }

  function all() { init(); init2(); }
  bindOnce(); bindMore(); all();
  /* Tema sayfalar arasında yalnız sayfa kapsayıcısını değiştirir (soft-nav); head betikleri çalışmaz, bu yüzden her geçişte yeniden bağla. */
  document.addEventListener('mfbb:soft-nav:loaded', all);
})();
