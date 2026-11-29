// ============================================================
// ANALYTICS – Google Analytics 4 y Meta Pixel (configurables)
// ============================================================
(function (global) {
  // Coloca aquí tus IDs reales cuando los actives (gratuitos en Google Analytics y Meta Business):
  const CONFIG = {
    ga4Id: '',        // Ej: 'G-XXXXXXXXXX'
    metaPixelId: '',  // Ej: '123456789012345'
  };

  const CONSENT_KEY = 'edupro_cookie_consent';
  const APP_ROOT = new URL('../', document.currentScript.src);
  let initialized = false;
  let pageViewTracked = false;

  function analyticsAllowed() {
    try {
      return global.localStorage.getItem(CONSENT_KEY) === 'all';
    } catch (error) {
      console.error('No se pudo comprobar el consentimiento de analítica:', error);
      return false;
    }
  }

  function initializeAnalytics() {
    if (!analyticsAllowed() || initialized) return;
    initialized = true;

    if (CONFIG.ga4Id) {
      const s = document.createElement('script');
      s.async = true;
      s.src = `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(CONFIG.ga4Id)}`;
      document.head.appendChild(s);
      global.dataLayer = global.dataLayer || [];
      global.gtag = function () { global.dataLayer.push(arguments); };
      global.gtag('consent', 'default', { analytics_storage: 'denied', ad_storage: 'denied' });
      global.gtag('consent', 'update', { analytics_storage: 'granted', ad_storage: 'granted' });
      global.gtag('js', new Date());
      global.gtag('config', CONFIG.ga4Id);
    }

    if (CONFIG.metaPixelId) {
      !function (f, b, e, v, n, t, s) {
        if (f.fbq) return;
        n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
        if (!f._fbq) f._fbq = n;
        n.push = n; n.loaded = !0; n.version = '2.0'; n.queue = [];
        t = b.createElement(e); t.async = !0; t.src = v;
        s = b.getElementsByTagName(e)[0]; s.parentNode.insertBefore(t, s);
      }(global, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
      global.fbq('consent', 'grant');
      global.fbq('init', CONFIG.metaPixelId);
      global.fbq('track', 'PageView');
    }
  }

  function trackFirstParty(eventName, params) {
    const page = global.location.pathname.split('/').pop() || 'index.html';
    const allowedPages = ['index.html', 'curso.html', 'checkout.html', 'dashboard.html', 'empresas.html', 'ayuda.html', 'blog.html', 'faq.html'];
    if (!allowedPages.includes(page)) return;
    const payload = { event: eventName, page };
    const courseId = Number(params && params.courseId);
    if (Number.isInteger(courseId) && courseId >= 1 && courseId <= 6) payload.courseId = courseId;
    fetch(new URL('api/analytics.php?action=track', APP_ROOT), {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    }).then(response => {
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      return response.json();
    }).then(result => {
      if (!result || !result.ok) throw new Error(result && result.error ? result.error : 'El servidor rechazó el evento.');
    }).catch(error => console.warn('No se pudo registrar la analítica del sitio.', error));
  }

  function trackPageView() {
    if (!pageViewTracked && analyticsAllowed()) {
      pageViewTracked = true;
      trackFirstParty('page_view');
    }
  }

  global.addEventListener('edupro:consent-change', event => {
    if (event.detail && event.detail.analytics) {
      initializeAnalytics();
      trackPageView();
      return;
    }
    if (typeof global.gtag === 'function') {
      global.gtag('consent', 'update', { analytics_storage: 'denied', ad_storage: 'denied' });
    }
    if (typeof global.fbq === 'function') global.fbq('consent', 'revoke');
  });

  initializeAnalytics();
  trackPageView();

  global.EduAnalytics = {
    track(eventName, params) {
      if (!analyticsAllowed()) return;
      if (typeof global.gtag === 'function') global.gtag('event', eventName, params || {});
      if (typeof global.fbq === 'function') global.fbq('trackCustom', eventName, params || {});
      trackFirstParty(eventName, params || {});
    },
  };
})(window);
