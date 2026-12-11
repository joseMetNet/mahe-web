/* Google Analytics 4 (opcional)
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
  window.gtag = function () { window.dataLayer.push(arguments); };
  window.gtag('js', new Date());
  window.gtag('config', GA_ID);
})();
