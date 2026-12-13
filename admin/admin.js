/* Panel MAHE: imprimir y confirmaciones (sin HTML dinámico) */
(function () {
  'use strict';
  document.querySelectorAll('.js-imprimir').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  document.querySelectorAll('form.js-confirmar').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.getAttribute('data-confirmar') || '¿Confirmar?')) e.preventDefault(); });
  });

  // Productos: colección nueva
  var sel = document.querySelector('.js-col'), nueva = document.querySelector('.js-col-nueva');
  if (sel && nueva) sel.addEventListener('change', function () { nueva.hidden = sel.value !== '__nueva'; if (!nueva.hidden) nueva.querySelector('input').focus(); });

  // Productos: vista previa y foto reducida en el navegador (para no chocar con el límite de subida del servidor)
  var foto = document.querySelector('.js-foto'), vista = document.querySelector('.js-vista');
  if (foto) foto.addEventListener('change', function () {
    var f = foto.files && foto.files[0]; if (!f || !/^image\//.test(f.type)) return;
    var lector = new FileReader();
    lector.onload = function () {
      var img = new Image();
      img.onload = function () {
        if (vista) vista.src = lector.result;
        var max = 2000, w = img.naturalWidth, h = img.naturalHeight;
        if (f.size < 1500000 && w <= max && h <= max) return;
        var k = Math.min(1, max / Math.max(w, h)), c = document.createElement('canvas');
        c.width = Math.round(w * k); c.height = Math.round(h * k);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        c.toBlob(function (b) {
          if (!b || typeof DataTransfer === 'undefined') return;
          var dt = new DataTransfer(); dt.items.add(new File([b], (f.name || 'foto').replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }));
          foto.files = dt.files;
        }, 'image/jpeg', 0.9);
      };
      img.src = lector.result;
    };
    lector.readAsDataURL(f);
  });
  // Productos: fotos extra reducidas en el navegador antes de subir (varias a la vez)
  var fotos = document.querySelector('.js-fotos');
  if (fotos) fotos.addEventListener('change', function () {
    var lista = Array.prototype.slice.call(fotos.files || []), listas = [], pend = lista.length;
    if (!pend || typeof DataTransfer === 'undefined') return;
    lista.forEach(function (f, i) {
      if (!/^image\//.test(f.type) || f.size < 1500000) { listas[i] = f; if (!--pend) fin(); return; }
      var lector = new FileReader();
      lector.onload = function () {
        var img = new Image();
        img.onload = function () {
          var max = 2000, k = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement('canvas');
          c.width = Math.round(img.naturalWidth * k); c.height = Math.round(img.naturalHeight * k);
          c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
          c.toBlob(function (b) { listas[i] = b ? new File([b], (f.name || 'foto').replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : f; if (!--pend) fin(); }, 'image/jpeg', 0.9);
        };
        img.onerror = function () { listas[i] = f; if (!--pend) fin(); };
        img.src = lector.result;
      };
      lector.readAsDataURL(f);
    });
    function fin() { var dt = new DataTransfer(); listas.forEach(function (f) { if (f) dt.items.add(f); }); fotos.files = dt.files; }
  });
  // Productos: tamaños con precio (agregar y quitar filas)
  var tam = document.querySelector('.js-tam-filas'), tamMas = document.querySelector('.js-tam-agregar');
  var precio = document.querySelector('.js-precio'), precioNota = document.querySelector('.js-precio-nota'), precioOrig = precio ? precio.value : '';
  /* Con 2 o más tamaños llenos, el precio general se toma del tamaño principal y queda bloqueado */
  function tamNumerar() {
    var filas = Array.prototype.slice.call(tam.querySelectorAll('.tam-fila')), llenas = [];
    filas.forEach(function (f, i) {
      var r = f.querySelector('input[type=radio]'), t = f.querySelector('input[name="tam_t[]"]').value.trim(), pv = f.querySelector('input[name="tam_p[]"]').value.replace(/\D/g, '');
      r.value = String(i); r.disabled = !(t && pv); if (r.disabled) r.checked = false; else llenas.push(f);
    });
    var activo = llenas.length >= 2;
    if (activo && !tam.querySelector('input[type=radio]:checked')) llenas[0].querySelector('input[type=radio]').checked = true;
    if (!activo) llenas.forEach(function (f) { f.querySelector('input[type=radio]').checked = false; });
    if (precio) {
      var marcada = tam.querySelector('input[type=radio]:checked');
      precio.readOnly = activo;
      if (activo && marcada) precio.value = Number(marcada.closest('.tam-fila').querySelector('input[name="tam_p[]"]').value.replace(/\D/g, '')).toLocaleString('es-CO');
      else if (!activo && precioNota && !precioNota.hidden) precio.value = precioOrig;
      if (precioNota) precioNota.hidden = !activo;
    }
  }
  function tamQuitar(b) {
    b.addEventListener('click', function () {
      var fila = b.closest('.tam-fila');
      if (tam.querySelectorAll('.tam-fila').length > 1) fila.remove();
      else fila.querySelectorAll('input:not([type=radio])').forEach(function (i) { i.value = ''; });
      tamNumerar();
    });
  }
  if (tam && tamMas) {
    tam.querySelectorAll('.js-tam-quitar').forEach(tamQuitar);
    tam.addEventListener('input', tamNumerar); tam.addEventListener('change', tamNumerar);
    tamNumerar();
    tamMas.addEventListener('click', function () {
      var filas = tam.querySelectorAll('.tam-fila'), nueva = filas[filas.length - 1].cloneNode(true);
      nueva.querySelectorAll('input').forEach(function (i) { if (i.type === 'radio') i.checked = false; else i.value = ''; });
      tam.appendChild(nueva); tamQuitar(nueva.querySelector('.js-tam-quitar')); tamNumerar();
      nueva.querySelector('input').focus();
    });
  }
})();
