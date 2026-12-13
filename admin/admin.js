/* Panel MAHE: imprimir y confirmaciones (sin HTML dinámico) */
(function () {
  'use strict';
  document.querySelectorAll('.js-imprimir').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  document.querySelectorAll('form.js-confirmar').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.getAttribute('data-confirmar') || '¿Confirmar?')) e.preventDefault(); });
  });
})();
