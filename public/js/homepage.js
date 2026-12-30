/* [sentry_homepage] — slideshow (carried over from Center Stage theme 1.3.0, hero.js) */
(function () {
  var hero = document.querySelector('.shp-hero');
  if (!hero) return;
  var slides = Array.prototype.slice.call(hero.querySelectorAll('.shp-slide'));
  if (!slides.length) return;
  var SLIDE_MS = (parseInt(hero.getAttribute('data-seconds'), 10) || 25) * 1000;
  hero.style.setProperty('--shp-slide-ms', SLIDE_MS + 'ms');
  var dotsEl = hero.querySelector('.shp-dots'), dots = [], i = 0, timer = null;

  if (dotsEl && slides.length > 1) {
    slides.forEach(function (s, n) {
      var b = document.createElement('button');
      b.type = 'button';
      b.setAttribute('role', 'tab'); b.setAttribute('aria-label', 'Slide ' + (n + 1));
      b.appendChild(document.createElement('span'));
      b.addEventListener('click', function () { go(n); });
      dotsEl.appendChild(b);
    });
    dots = Array.prototype.slice.call(dotsEl.children);
  }

  function go(n) {
    i = (n + slides.length) % slides.length;
    slides.forEach(function (s, k) {
      var on = k === i;
      s.classList.toggle('is-active', on);
      if (s.dataset.shpOn !== String(on)) {   // add-ons react to a slide showing or hiding
        s.dataset.shpOn = String(on);
        s.dispatchEvent(new CustomEvent('shp-slide', { detail: { active: on } }));
      }
      if (dots[k]) { dots[k].classList.remove('is-active'); if (on) { void dots[k].offsetWidth; dots[k].classList.add('is-active'); } }
    });
    restart();
  }
  function restart() {
    clearTimeout(timer);
    if (slides.length > 1) timer = setTimeout(function () { go(i + 1); }, SLIDE_MS);
  }

  var prev = hero.querySelector('.shp-prev'), next = hero.querySelector('.shp-next');
  if (prev) prev.addEventListener('click', function () { go(i - 1); });
  if (next) next.addEventListener('click', function () { go(i + 1); });

  var x0 = null;
  hero.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
  hero.addEventListener('touchend', function (e) {
    if (x0 === null) return;
    var dx = e.changedTouches[0].clientX - x0; x0 = null;
    if (Math.abs(dx) > 50) go(dx < 0 ? i + 1 : i - 1);
  });

  document.addEventListener('visibilitychange', function () { document.hidden ? clearTimeout(timer) : restart(); });
  go(0);
})();
