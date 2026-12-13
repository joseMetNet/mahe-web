/* Google Analytics 4 (GA4)
   Para activarlo, escriba el ID de medición entre las comillas, por ejemplo 'G-ABC123XYZ'.
   Mientras esté vacío, la página no carga Google Analytics. */
(function () {
  'use strict';
  var GA_ID = '';
  if (!GA_ID) return;

  var url = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(GA_ID);
  if (window.trustedTypes && trustedTypes.createPolicy) {
    trustedTypes.createPolicy('default', {
      createScriptURL: function (u) {
        if (/^https:\/\/www\.googletagmanager\.com\//.test(u)) return u;
        throw new TypeError('URL de script no permitida: ' + u);
      }
    });
  }
  var s = document.createElement('script'); s.async = true; s.src = url; document.head.appendChild(s);
  window.dataLayer = window.dataLayer || [];
  var gtag = window.gtag = function () { window.dataLayer.push(arguments); };
  gtag('js', new Date());
  gtag('config', GA_ID);

  /* Eventos de conversión: clics que llevan a un pedido o contacto */
  var num = function (t) { return Number(String(t || '').replace(/[^\d]/g, '')) || 0; };
  document.addEventListener('click', function (e) {
    var el = e.target.closest && e.target.closest('a, button');
    if (!el || e.defaultPrevented) return;
    var href = el.getAttribute('href') || '';
    if (el.classList.contains('js-enviar')) {
      var tot = document.querySelector('.js-total');
      var zona = document.querySelector('.zona.on');
      gtag('event', 'generate_lead', {
        currency: 'COP', value: num(tot && tot.textContent),
        lead_source: 'pedido_whatsapp', entrega: zona ? zona.getAttribute('data-zona') : '',
        envio_anonimo: (document.querySelector('.js-anon') || {}).checked ? 'si' : 'no'
      });
    } else if (el.hasAttribute('data-add')) {
      var p = (window.MAHE_PRODUCTOS || {})[el.getAttribute('data-add')] || {};
      gtag('event', 'add_to_cart', { currency: 'COP', value: p.p || 0,
        items: [{ item_id: el.getAttribute('data-add'), item_name: p.n || '', price: p.p || 0, quantity: 1 }] });
    } else if (el.classList.contains('js-taller')) {
      gtag('event', 'generate_lead', { lead_source: 'taller_entre_flores', currency: 'COP', value: num((document.querySelector('.js-tprecio') || {}).textContent) });
    } else if (href.indexOf('wa.me/') > -1) {
      gtag('event', 'contact', { method: 'whatsapp' });
    } else if (href.indexOf('instagram.com') > -1) {
      gtag('event', 'click_instagram');
    } else if (href.indexOf('google.com/maps') > -1) {
      gtag('event', 'como_llegar');
    } else if (href.indexOf('mailto:') === 0) {
      gtag('event', 'contact', { method: 'email' });
    }
  });
})();
