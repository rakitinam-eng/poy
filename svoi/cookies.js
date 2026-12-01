/* СВОИ: cookies и счётчики — общий модуль для лендинга и листалки.
 *
 * Логика как на pointofyou.world: счётчики работают сразу (согласие по умолчанию),
 * в углу — иконка-печенька, по клику — окошко с объяснением и кнопкой «Отключить».
 * Выбор хранится в localStorage 'svoi-consent' ('no' — отключено), общий для лендинга и листалки.
 *
 * window.svoiCookies.allowed()  — можно ли грузить счётчики
 * window.svoiCookies.track(name, params) — событие в GA4 и Метрику
 */
(function () {
  var IDS = {
    gtm: 'GTM-NLKNSNSJ',        // контейнер pointofyou.world (внутри GA4 G-W2J2HVE72S)
    ga4: 'G-W2J2HVE72S',
    metrika: 95388123,
    pixel: '1454929882058739'
  };
  var KEY = 'svoi-consent';
  var POLICY = 'https://pointofyou.world/legal/privacypolicy';

  function get() { try { return localStorage.getItem(KEY); } catch (e) { return null; } }
  function set(v) { try { v ? localStorage.setItem(KEY, v) : localStorage.removeItem(KEY); } catch (e) {} }
  var inFrame = (function () { try { return window.top !== window.self; } catch (e) { return true; } })();

  function load(src) {
    var s = document.createElement('script'); s.async = true; s.src = src;
    (document.head || document.documentElement).appendChild(s);
  }

  var api = window.svoiCookies = {
    ids: IDS,
    inFrame: inFrame,
    allowed: function () { return get() !== 'no'; },

    /* Полный набор как на основном сайте: GTM (GA4 внутри), Метрика, Pixel. Для лендинга. */
    loadSiteCounters: function () {
      if (!api.allowed()) return;
      window.dataLayer = window.dataLayer || [];
      window.gtag = window.gtag || function () { dataLayer.push(arguments); };
      dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
      load('https://www.googletagmanager.com/gtm.js?id=' + IDS.gtm);
      window.ym = window.ym || function () { (ym.a = ym.a || []).push(arguments); };
      ym.l = +new Date();
      load('https://mc.yandex.ru/metrika/tag.js');
      ym(IDS.metrika, 'init', { clickmap: true, trackLinks: true, accurateTrackBounce: true, webvisor: true });
      api.loadPixel();
    },

    loadPixel: function () {
      if (!api.allowed() || window.fbq) return;
      var f = window.fbq = function () { f.callMethod ? f.callMethod.apply(f, arguments) : f.queue.push(arguments); };
      if (!window._fbq) window._fbq = f;
      f.push = f; f.loaded = true; f.version = '2.0'; f.queue = [];
      load('https://connect.facebook.net/en_US/fbevents.js');
      fbq('init', IDS.pixel); fbq('track', 'PageView');
    },

    track: function (name, params) {
      if (!api.allowed()) return;
      params = params || {};
      if (window.gtag) gtag('event', name, Object.assign({ send_to: IDS.ga4 }, params));
      if (window.ym) ym(IDS.metrika, 'reachGoal', name, params);
    }
  };

  function wipeCookies() {
    var names = document.cookie.split(';').map(function (c) { return c.split('=')[0].trim(); })
      .filter(function (n) { return /^(_ga|_gid|_gat|_ym|_fbp|_fbc)/.test(n); });
    var host = location.hostname, doms = ['', host, '.' + host, '.' + host.split('.').slice(-2).join('.')];
    names.forEach(function (n) {
      doms.forEach(function (d) {
        document.cookie = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + (d ? '; domain=' + d : '');
      });
    });
  }

  /* ── Иконка и окошко (только в верхнем окне: в листалке внутри лендинга не дублируем) ── */
  if (inFrame) return;

  var CSS =
    '.svc-btn{position:fixed;z-index:2147483000;left:max(16px,env(safe-area-inset-left));bottom:max(16px,env(safe-area-inset-bottom));' +
      'width:46px;height:46px;border-radius:50%;border:1px solid rgba(232,179,124,.35);background:#0F1520;color:#E8B37C;cursor:pointer;' +
      'display:flex;align-items:center;justify-content:center;padding:0;box-shadow:0 8px 24px rgba(0,0,0,.35);transition:transform .2s ease,border-color .2s ease}' +
    '.svc-btn:hover{transform:translateY(-2px) rotate(-12deg);border-color:#E8B37C}' +
    '.svc-btn:focus-visible{outline:2px solid #E8B37C;outline-offset:3px}' +
    '.svc-btn svg{width:24px;height:24px}' +
    '.svc-btn.off{color:#7A6F66;border-color:rgba(241,232,218,.15)}' +
    '.svc-box{position:fixed;z-index:2147483001;left:max(16px,env(safe-area-inset-left));bottom:calc(max(16px,env(safe-area-inset-bottom)) + 58px);' +
      'width:min(360px,calc(100vw - 32px));background:#0F1520;color:#F1E8DA;border-radius:18px;padding:22px 22px 20px;' +
      'box-shadow:0 0 0 1px rgba(241,232,218,.1),0 24px 60px rgba(0,0,0,.5);font:15px/1.55 "PT Serif",Georgia,serif;' +
      'transform-origin:24px 100%;animation:svc-in .22s ease}' +
    '.svc-btn[hidden],.svc-box[hidden]{display:none}' +
    '@keyframes svc-in{from{opacity:0;transform:translateY(8px) scale(.97)}to{opacity:1;transform:none}}' +
    '.svc-k{font:12px/1 "Tenor Sans",sans-serif;letter-spacing:.3em;text-transform:uppercase;color:#E8B37C;margin:0 0 10px}' +
    '.svc-h{font:400 26px/1.05 "Tenor Sans",sans-serif;text-transform:lowercase;margin:0 0 12px;color:#F1E8DA}' +
    '.svc-box p{margin:0 0 10px;color:rgba(241,232,218,.85)}' +
    '.svc-box a{color:#E8B37C}' +
    '.svc-st{font:12px/1.4 "Tenor Sans",sans-serif;letter-spacing:.12em;text-transform:uppercase;color:rgba(241,232,218,.55);margin:14px 0 16px}' +
    '.svc-st b{font-weight:400;color:#E8B37C}' +
    '.svc-row{display:flex;gap:10px;flex-wrap:wrap}' +
    '.svc-row button{flex:1 1 auto;font:15px/1 "Tenor Sans",sans-serif;letter-spacing:.06em;padding:13px 18px;border-radius:999px;cursor:pointer;border:1px solid transparent;transition:background .15s,border-color .15s,color .15s}' +
    '.svc-ok{background:#E5302A;color:#fff}.svc-ok:hover{background:#C42520}' +
    '.svc-alt{background:transparent;color:#F1E8DA;border-color:rgba(241,232,218,.35)!important}.svc-alt:hover{border-color:#E8B37C!important;color:#E8B37C}' +
    '.svc-x{position:absolute;top:12px;right:12px;width:32px;height:32px;border:0;background:transparent;color:rgba(241,232,218,.5);font-size:22px;line-height:1;cursor:pointer;border-radius:50%}' +
    '.svc-x:hover{color:#F1E8DA}' +
    /* в листалке на телефоне внизу ползунок и стрелки — поднимаем иконку над ними */
    '@media (max-width:600px){.svc-up .svc-btn{bottom:calc(max(16px,env(safe-area-inset-bottom)) + 64px)}.svc-up .svc-box{bottom:calc(max(16px,env(safe-area-inset-bottom)) + 122px)}}' +
    '@media (prefers-reduced-motion:reduce){.svc-box{animation:none}.svc-btn{transition:none}}';

  var COOKIE_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
    '<path d="M12 3a9 9 0 1 0 9 9 3 3 0 0 1-3.5-3A3 3 0 0 1 14 5.5 3 3 0 0 1 12 3z"/>' +
    '<circle cx="8.5" cy="10" r=".9" fill="currentColor"/><circle cx="9.5" cy="15.5" r=".9" fill="currentColor"/>' +
    '<circle cx="14.5" cy="14" r=".9" fill="currentColor"/><circle cx="13" cy="18" r=".6" fill="currentColor"/></svg>';

  function build() {
    var st = document.createElement('style'); st.textContent = CSS; document.head.appendChild(st);

    var btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'svc-btn'; btn.innerHTML = COOKIE_SVG;
    btn.setAttribute('aria-label', 'Про cookies и статистику'); btn.setAttribute('aria-expanded', 'false');

    var box = document.createElement('div');
    box.className = 'svc-box'; box.hidden = true;
    box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', 'Про cookies');

    function render() {
      var on = api.allowed();
      btn.classList.toggle('off', !on);
      box.innerHTML =
        '<button type="button" class="svc-x" aria-label="Закрыть">×</button>' +
        '<div class="svc-k">про cookies</div>' +
        '<div class="svc-h">свои считают</div>' +
        '<p>Мы смотрим, какие страницы журнала читают и что нажимают, — чтобы делать следующие выпуски лучше. ' +
        'Для этого Google Analytics, Яндекс Метрика и Meta Pixel ставят cookies.</p>' +
        '<p>Подробнее — в <a href="' + POLICY + '" target="_blank" rel="noopener">политике конфиденциальности</a>.</p>' +
        '<div class="svc-st">статистика: <b>' + (on ? 'включена' : 'выключена') + '</b></div>' +
        '<div class="svc-row">' + (on
          ? '<button type="button" class="svc-ok" data-a="dismiss">Хорошо</button><button type="button" class="svc-alt" data-a="off">Отключить</button>'
          : '<button type="button" class="svc-ok" data-a="on">Включить</button><button type="button" class="svc-alt" data-a="close">Оставить выключенной</button>') +
        '</div>';
    }
    function open(v) {
      if (v) render();
      box.hidden = !v; btn.setAttribute('aria-expanded', v ? 'true' : 'false');
      if (v) { var f = box.querySelector('.svc-ok'); if (f) f.focus({ preventScroll: true }); }
    }

    btn.addEventListener('click', function () { open(box.hidden); });
    box.addEventListener('click', function (e) {
      var t = e.target.closest('button'); if (!t) return;
      var a = t.getAttribute('data-a') || (t.classList.contains('svc-x') ? 'close' : '');
      if (a === 'off') { set('no'); wipeCookies(); location.reload(); return; }
      if (a === 'on') { set(null); location.reload(); return; }
      open(false);
      if (a === 'dismiss') btn.hidden = true;
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) { open(false); btn.focus(); } });
    document.addEventListener('click', function (e) {
      if (!box.hidden && !box.contains(e.target) && !btn.contains(e.target)) open(false);
    });

    if (document.getElementById('scrub')) document.documentElement.classList.add('svc-up');
    render();
    document.body.appendChild(box);
    document.body.appendChild(btn);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', build);
  else build();
})();
