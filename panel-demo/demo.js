/* Panel MAHE en modo demostración: navegable, pero los formularios no guardan nada */
(function () {
  'use strict';
  var err = document.querySelector('.js-error');
  if (err && /[?&]error=1/.test(location.search)) err.hidden = false;
  if (document.querySelector('form[action="/api/panel-login"]')) return;
  var toast = null, t = null;
  function avisar(txt) {
    if (!toast) { toast = document.createElement('div'); toast.className = 'demo-toast'; toast.setAttribute('role', 'status'); document.body.appendChild(toast); }
    toast.textContent = txt; toast.classList.add('on');
    clearTimeout(t); t = setTimeout(function () { toast.classList.remove('on'); }, 3200);
  }
  document.addEventListener('submit', function (e) {
    e.preventDefault(); e.stopImmediatePropagation();
    avisar(e.target.classList.contains('rango') ? 'Demostración: en el panel real se muestran las cifras entre esas dos fechas. Aquí puede usar 7, 30 o 90 días.' : 'Demostración: en el panel real esta acción se guarda en la base de datos.');
  }, true);
  document.querySelectorAll('a[href="#"]').forEach(function (a) {
    a.addEventListener('click', function (e) { e.preventDefault(); avisar('Demostración: esta opción funciona en el panel instalado en BanaHosting.'); });
  });
})();
