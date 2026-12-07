/* SEO Pro: değişken çipleri, SERP önizleme + piksel ölçer. Vanilla, JS kapalıyken formlar yine çalışır. */
(function () {
  'use strict';
  var last = null;
  document.addEventListener('focusin', function (e) { if (e.target.matches && e.target.matches('[data-seo-target]')) last = e.target; });
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-seo-vars] button');
    if (!b) return;
    var t = last || document.querySelector('[data-seo-target]');
    if (!t) return;
    var s = t.selectionStart == null ? t.value.length : t.selectionStart, en = t.selectionEnd == null ? s : t.selectionEnd;
    t.value = t.value.slice(0, s) + b.dataset.v + t.value.slice(en);
    t.focus(); t.dispatchEvent(new Event('input', { bubbles: true }));
  });
  var cv = document.createElement('canvas').getContext('2d');
  function px(text, font) { cv.font = font; return Math.round(cv.measureText(text).width); }
  document.querySelectorAll('[data-serp]').forEach(function (box) {
    var title = box.querySelector('[data-serp-title]'), desc = box.querySelector('[data-serp-desc]'), meter = box.querySelector('[data-serp-meter]'), info = box.querySelector('[data-serp-info]');
    var max = parseInt(box.dataset.maxPx || '580', 10), dmax = parseInt(box.dataset.descMax || '160', 10);
    var ti = document.querySelector(box.dataset.titleInput), di = document.querySelector(box.dataset.descInput);
    function upd() {
      var t = ti ? ti.value : '', d = di ? di.value : '';
      title.textContent = t || title.dataset.empty; desc.textContent = d || desc.dataset.empty;
      var w = px(t, '20px Arial');
      if (meter) { meter.firstElementChild.style.width = Math.min(100, w * 100 / max) + '%'; meter.classList.toggle('over', w > max); }
      if (info) info.textContent = w + ' / ' + max + ' px · ' + (d.length) + ' / ' + dmax;
    }
    [ti, di].forEach(function (el) { if (el) el.addEventListener('input', upd); });
    upd();
  });
})();
