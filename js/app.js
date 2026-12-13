/* MAHE — selección y pedido por WhatsApp (sin carrito) */
(function () {
  'use strict';
  var WA = '573103838597';
  var P = window.MAHE_PRODUCTOS || {};
  var KEY = 'mahe-seleccion';
  var sel = {};
  try { sel = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { sel = {}; }
  var zona = { n: 'Manizales', v: 10000 };
  var taller = 'base', tper = 10;
  var codigo = null;
  function nuevoCodigo() { var a = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', c = 'M', r = new Uint8Array(6); crypto.getRandomValues(r); for (var i = 0; i < 6; i++) c += a[r[i] % a.length]; return c; }
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var fmt = function (v) { return '$' + Number(v).toLocaleString('es-CO'); };
  var wa = function (t) { return 'https://wa.me/' + WA + '?text=' + encodeURIComponent(t); };
  function guardar() { try { localStorage.setItem(KEY, JSON.stringify(sel)); } catch (e) {} }

  // Enlaces de asesoría
  $$('.js-wa-hola').forEach(function (a) { a.href = wa('Hola MAHE, vengo de la página web y quiero asesoría.'); });
  var anio = document.getElementById('anio'); if (anio) anio.textContent = new Date().getFullYear();

  // Filtros del catálogo
  function filtrar(col) {
    $$('.pill').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-filter') === col); });
    var n = 0;
    $$('.prod').forEach(function (p) { var ok = col === 'Todas' || p.getAttribute('data-col') === col; p.hidden = !ok; if (ok) n++; });
    var c = $('.js-count'); if (c) c.textContent = n;
  }
  $$('.pill').forEach(function (b) { b.addEventListener('click', function () { filtrar(b.getAttribute('data-filter')); }); });
  $$('[data-goto]').forEach(function (a) { a.addEventListener('click', function () { filtrar(a.getAttribute('data-goto')); }); });

  // Selección
  function setQty(id, q) { if (q <= 0) delete sel[id]; else sel[id] = q; guardar(); pintar(); }
  $$('[data-add]').forEach(function (b) { b.addEventListener('click', function () { var id = b.getAttribute('data-add'); setQty(id, (sel[id] || 0) + 1); }); });

  function pintar() {
    var ids = Object.keys(sel).filter(function (id) { return P[id]; });
    var n = 0, sub = 0, pend = false;
    ids.forEach(function (id) { n += sel[id]; if (P[id].p) sub += P[id].p * sel[id]; else pend = true; });
    $$('.js-n').forEach(function (e) { e.textContent = n; });
    $$('[data-add]').forEach(function (b) {
      var q = sel[b.getAttribute('data-add')] || 0;
      b.classList.toggle('on', q > 0);
      b.textContent = q > 0 ? 'En tu selección · ' + q : 'Agregar a mi selección';
    });
    var box = $('.js-items'); box.replaceChildren();
    ids.forEach(function (id) {
      var p = P[id], q = sel[id];
      var d = document.createElement('div'); d.className = 'item';
      var img = document.createElement('img'); img.src = p.img; img.alt = p.n; d.appendChild(img);
      var c = document.createElement('div'); c.style.flex = '1'; c.style.minWidth = '0';
      var t = document.createElement('div'); t.className = 'item-n'; t.textContent = p.n; c.appendChild(t);
      var pr = document.createElement('div'); pr.className = 'small'; pr.textContent = p.p ? fmt(p.p * q) : 'Precio a consultar'; c.appendChild(pr);
      var ctrl = document.createElement('div'); ctrl.className = 'item-ctrl';
      var m = document.createElement('button'); m.type = 'button'; m.className = 'circ'; m.textContent = '−'; m.setAttribute('aria-label', 'Quitar uno de ' + p.n); m.onclick = function () { setQty(id, q - 1); };
      var s = document.createElement('span'); s.textContent = q;
      var mas = document.createElement('button'); mas.type = 'button'; mas.className = 'circ'; mas.textContent = '+'; mas.setAttribute('aria-label', 'Agregar uno de ' + p.n); mas.onclick = function () { setQty(id, q + 1); };
      var del = document.createElement('button'); del.type = 'button'; del.className = 'item-del'; del.textContent = 'Quitar'; del.onclick = function () { setQty(id, 0); };
      ctrl.appendChild(m); ctrl.appendChild(s); ctrl.appendChild(mas); ctrl.appendChild(del); c.appendChild(ctrl);
      d.appendChild(c); box.appendChild(d);
    });
    $('.js-empty').hidden = n > 0;
    $('.js-form').hidden = n === 0;
    $('.js-sub').textContent = fmt(sub);
    $('.js-envio').textContent = zona.v ? fmt(zona.v) : 'Sin costo';
    $('.js-total').textContent = fmt(sub + zona.v);
    $('.js-pend').hidden = !pend;
    var v = function (s) { return ($(s).value || '').trim(); };
    var fecha = v('.js-fecha').split('-').reverse().join('/');
    var tienda = zona.n === 'tienda';
    $('.js-domi-campos').hidden = tienda;
    $('.js-domi-tit').textContent = tienda ? 'Datos para recoger en tienda' : 'Datos para el domiciliario en ' + (zona.n === 'Manizales' ? 'la ciudad de Manizales' : zona.n);
    $('.js-domi-costo').textContent = tienda ? 'Recoges tu pedido en la tienda, sin costo de domicilio.' : 'El domicilio tiene un costo adicional de ' + fmt(zona.v) + ' 🚗';
    $('.js-fecha-lbl').textContent = tienda ? 'Fecha de recogida' : 'Fecha de entrega';
    var lineas = ['Hola MAHE, quiero hacer este pedido desde la página web' + (codigo ? ' (pedido #' + codigo + ')' : '') + ':', ''];
    ids.forEach(function (id) { lineas.push('• ' + sel[id] + ' × ' + P[id].n + ' — ' + (P[id].p ? fmt(P[id].p * sel[id]) : 'precio a consultar')); });
    lineas.push('', 'Subtotal: ' + fmt(sub) + (pend ? ' + productos a consultar' : ''),
      'Entrega: ' + (tienda ? 'Recoger en tienda' : 'Domicilio en ' + zona.n + ' (' + fmt(zona.v) + ')'), '');
    if (tienda) {
      lineas.push('DATOS PARA RECOGER EN TIENDA', '', 'Fecha: ' + (fecha || 'por definir'));
    } else {
      lineas.push('DATOS PARA EL DOMICILIARIO EN ' + (zona.n === 'Manizales' ? 'LA CIUDAD DE MANIZALES' : zona.n.toUpperCase()), '',
        'El domicilio tiene un costo adicional de ' + fmt(zona.v) + ' 🚗', '',
        'Fecha: ' + (fecha || 'por definir'),
        'Nombre y apellido de la persona que recibe las flores: ' + v('.js-rnombre'),
        'Teléfono: ' + v('.js-rtel'),
        'Dirección: ' + v('.js-dir'),
        'Sector: ' + v('.js-sector'),
        'Indicaciones: ' + (v('.js-indic') || 'ninguna'));
    }
    lineas.push('Nombre completo de la persona que envía las flores: ' + v('.js-nombre'),
      'Teléfono: ' + v('.js-tel'), '',
      'Mensaje y quien firma la tarjeta: ' + (v('.js-dedic') || 'sin mensaje'),
      'Envío anónimo: ' + ($('.js-anon').checked ? 'Sí, la tarjeta NO debe llevar el nombre de quien envía' : 'No'),
      '', 'Total estimado: ' + fmt(sub + zona.v));
    $('.js-enviar').href = wa(lineas.join('\n'));
  }
  $$('.zona').forEach(function (b) { b.addEventListener('click', function () {
    $$('.zona').forEach(function (x) { x.classList.remove('on'); }); b.classList.add('on');
    zona = { n: b.getAttribute('data-zona'), v: Number(b.getAttribute('data-v')) }; pintar(); }); });
  ['.js-fecha', '.js-rnombre', '.js-rtel', '.js-dir', '.js-sector', '.js-indic', '.js-nombre', '.js-tel', '.js-dedic'].forEach(function (s) {
    $(s).addEventListener('input', function () { $(s).classList.remove('err'); pintar(); }); });
  // Valida los datos obligatorios, registra el pedido en el panel y abre WhatsApp
  $('.js-acepto').addEventListener('change', function () { $('.js-acepto').closest('label').classList.remove('err'); });
  $('.js-enviar').addEventListener('click', function (e) {
    var faltan = $$('.js-form .req').filter(function (i) { return !i.closest('[hidden]') && !i.value.trim(); });
    $$('.js-form .req').forEach(function (i) { i.classList.toggle('err', faltan.indexOf(i) > -1); });
    var acepta = $('.js-acepto').checked;
    $('.js-acepto').closest('label').classList.toggle('err', !acepta);
    var ok = !faltan.length && acepta;
    $('.js-falta').hidden = ok;
    if (!ok) { e.preventDefault(); (faltan[0] || $('.js-acepto')).focus(); return; }
    codigo = nuevoCodigo();
    pintar();
    var v = function (s) { return ($(s).value || '').trim(); };
    var datos = {
      codigo: codigo, items: sel, zona: zona.n, fecha: v('.js-fecha'),
      recibe_nombre: v('.js-rnombre'), recibe_tel: v('.js-rtel'), direccion: v('.js-dir'), sector: v('.js-sector'), indicaciones: v('.js-indic'),
      envia_nombre: v('.js-nombre'), envia_tel: v('.js-tel'), mensaje: v('.js-dedic'),
      anonimo: $('.js-anon').checked, acepto: acepta, web: v('.js-web')
    };
    try {
      fetch('/pedidos/registrar.php', { method: 'POST', keepalive: true, credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(datos) }).catch(function () {});
    } catch (err) {}
    setTimeout(function () { codigo = null; pintar(); }, 0);
  });
  $('.js-anon').addEventListener('change', pintar);
  var hoy = new Date(); var iso = hoy.getFullYear() + '-' + String(hoy.getMonth() + 1).padStart(2, '0') + '-' + String(hoy.getDate()).padStart(2, '0');
  $('.js-fecha').min = iso; $('.js-tfecha').min = iso;

  // Panel
  var bg = $('.drawer-bg'), ultimo = null;
  function abrir() { ultimo = document.activeElement; bg.hidden = false; document.body.style.overflow = 'hidden'; $('.js-cerrar').focus(); }
  function cerrar() { bg.hidden = true; document.body.style.overflow = ''; if (ultimo) ultimo.focus(); }
  $$('.js-abrir').forEach(function (b) { b.addEventListener('click', abrir); });
  $('.js-cerrar').addEventListener('click', cerrar);
  bg.addEventListener('click', function (e) { if (e.target === bg) cerrar(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !bg.hidden) cerrar(); });

  // Taller
  function pintarTaller() {
    $$('.opt').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-taller') === taller); });
    $('.js-tper').textContent = tper;
    $('.js-tprecio').textContent = taller === 'brunch' ? '$1.900.000' : '$1.500.000';
    var f = $('.js-tfecha').value || 'por definir';
    $('.js-taller').href = wa('Hola MAHE, quiero reservar el Taller Entre Flores' + (taller === 'brunch' ? ' con brunch' : '') + ' para ' + tper + ' personas. Fecha preferida: ' + f + '.');
  }
  $$('.opt').forEach(function (b) { b.addEventListener('click', function () { taller = b.getAttribute('data-taller'); pintarTaller(); }); });
  $('.js-mas').addEventListener('click', function () { tper++; pintarTaller(); });
  $('.js-menos').addEventListener('click', function () { tper = Math.max(10, tper - 1); pintarTaller(); });
  $('.js-tfecha').addEventListener('input', pintarTaller);

  pintar(); pintarTaller();
})();
