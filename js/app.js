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

  // Productos con tamaños: se elige la cantidad de rosas y el precio cambia
  Object.keys(P).forEach(function (id) {
    (P[id].v || []).forEach(function (o, k) { P[id + '~' + k] = { n: P[id].n + ' (' + o.t + ')', p: o.p, img: P[id].img }; });
  });
  $$('.prod').forEach(function (card) {
    var id = card.getAttribute('data-id'), v = P[id] && P[id].v;
    var btn = $('[data-add]', card), precio = $('.prod-price', card);
    if (!v || !btn || !precio) return;
    var grupo = el('div', 'prod-var'); grupo.setAttribute('role', 'group'); var lbl = P[id].l || 'Rosas', fin = ' ' + lbl.toLowerCase(); grupo.setAttribute('aria-label', lbl === 'Rosas' ? 'Cantidad de rosas' : lbl);
    function elegir(k, repintar) {
      $$('.var', grupo).forEach(function (b, i) { b.classList.toggle('on', i === k); b.setAttribute('aria-pressed', i === k ? 'true' : 'false'); });
      precio.textContent = fmt(v[k].p); btn.setAttribute('data-add', id + '~' + k);
      if (repintar) pintar();
    }
    grupo.append(el('span', 'var-lbl', lbl));
    v.forEach(function (o, k) { var b = el('button', 'var', o.t.slice(-fin.length).toLowerCase() === fin ? o.t.slice(0, -fin.length) : o.t); b.type = 'button'; b.setAttribute('aria-label', o.t); b.addEventListener('click', function () { elegir(k, true); }); grupo.append(b); });
    btn.parentNode.insertBefore(grupo, btn);
    elegir(P[id].d || 0, false);
  });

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

  // Video del inicio: quieto si la persona pidió menos movimiento o ahorro de datos
  var hv = $('.js-hero-video');
  if (hv) {
    var quieto = window.matchMedia('(prefers-reduced-motion: reduce)').matches || (navigator.connection && navigator.connection.saveData);
    if (quieto) { hv.removeAttribute('autoplay'); hv.pause(); hv.preload = 'none'; }
    else { var p = hv.play(); if (p && p.catch) p.catch(function () {}); }
  }

  // Celular: abrir directamente la app de WhatsApp (y si no está instalada, WhatsApp web)
  if (/Android|iPhone|iPad|iPod/i.test(navigator.userAgent)) {
    document.addEventListener('click', function (e) {
      if (e.defaultPrevented) return;
      var a = e.target.closest && e.target.closest('a[href^="https://wa.me/"]');
      if (!a) return;
      var u; try { u = new URL(a.href); } catch (err) { return; }
      e.preventDefault();
      var web = u.href, app = 'whatsapp://send?phone=' + u.pathname.replace(/\D/g, '') + '&text=' + encodeURIComponent(u.searchParams.get('text') || '');
      var salio = false, marca = function () { if (document.hidden) salio = true; };
      document.addEventListener('visibilitychange', marca);
      window.location.href = app;
      setTimeout(function () { document.removeEventListener('visibilitychange', marca); if (!salio && !document.hidden) window.location.href = web; }, 1600);
    });
  }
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

  var movil = window.matchMedia('(max-width: 640px)').matches;
  // Celular: los filtros quedan fijos arriba solo mientras se recorre el catálogo
  var pills = $('.pills');
  /* Encabezado fijo: se compacta al bajar; los filtros (celular) se ubican justo debajo */
  var barra = $('.header'), franja = $('.topbar'), alto = function () { return barra ? barra.offsetHeight : 0; };
  var arriba = function () { return (franja ? franja.offsetHeight : 0) + alto(); };
  var medir = function () {
    var f = franja ? franja.offsetHeight : 0; /* la franja de domicilios también queda fija */
    document.documentElement.style.setProperty('--bar', f + 'px');
    document.documentElement.style.setProperty('--tb', (f + alto()) + 'px');
  };
  if (barra) {
    var bajo = function () { barra.classList.toggle('bajo', window.scrollY > 40); };
    window.addEventListener('scroll', bajo, { passive: true }); bajo(); medir();
    barra.addEventListener('transitionend', medir);
    if (window.ResizeObserver) new ResizeObserver(medir).observe(barra); else window.addEventListener('resize', medir);
  }
  var mbtn = $('.js-menu'), menu = $('#menu-principal');
  if (mbtn && menu) {
    var menuAbrir = function (si) { menu.classList.toggle('abierto', si); mbtn.setAttribute('aria-expanded', si ? 'true' : 'false'); mbtn.setAttribute('aria-label', si ? 'Cerrar menú' : 'Abrir menú'); };
    mbtn.addEventListener('click', function () { menuAbrir(!menu.classList.contains('abierto')); });
    $$('a', menu).forEach(function (l) { l.addEventListener('click', function () { menuAbrir(false); }); });
    document.addEventListener('click', function (e) { if (menu.classList.contains('abierto') && !barra.contains(e.target)) menuAbrir(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && menu.classList.contains('abierto')) { menuAbrir(false); mbtn.focus(); } });
  }
  if (pills) {
    var marcar = function () { pills.classList.toggle('fijo', pills.getBoundingClientRect().top <= (parseFloat(getComputedStyle(pills).top) || 0) + 1); };
    window.addEventListener('scroll', marcar, { passive: true }); marcar();
    $$('.pill', pills).forEach(function (b) { b.addEventListener('click', function () {
      pills.scrollTo({ left: b.offsetLeft - (pills.clientWidth - b.offsetWidth) / 2, behavior: 'smooth' });
      if (pills.classList.contains('fijo')) { var c = $('#catalogo .small'); if (c) window.scrollTo({ top: c.getBoundingClientRect().top + window.scrollY - arriba() - pills.offsetHeight - 8, behavior: 'smooth' }); }
    }); });
  }

  // Visor de fotos: clic en la foto abre un popup; si hay varias, se pasan deslizando a la derecha
  var lb = null, lbFotos = [], lbId = null, lbAntes = null;
  function el(t, c, txt) { var e = document.createElement(t); if (c) e.className = c; if (txt) e.textContent = txt; return e; }
  function fotosDe(card) {
    var id = card.getAttribute('data-id'), img = $('.prod-img img', card), src = $('.prod-img source', card);
    var lista = [{ srcset: src ? src.getAttribute('srcset') : '', src: img ? img.getAttribute('src') : '', alt: img ? img.alt : '' }];
    ((P[id] && P[id].g) || []).forEach(function (b, i) { lista.push({ srcset: b + '-700.webp 700w, ' + b + '.webp 1400w', src: b + '.webp', alt: (P[id].n || '') + ' – foto ' + (i + 2) }); });
    return lista;
  }
  function lbCrear() {
    lb = el('div', 'lb'); lb.hidden = true; lb.setAttribute('role', 'dialog'); lb.setAttribute('aria-modal', 'true');
    var top = el('div', 'lb-top'), tit = el('p', 'lb-tit'), n = el('span', 'lb-n'), x = el('button', 'lb-x', '×');
    x.type = 'button'; x.setAttribute('aria-label', 'Cerrar'); top.append(tit, n, x);
    var track = el('div', 'lb-track'); track.tabIndex = -1;
    var prev = el('button', 'lb-nav lb-prev', '‹'), next = el('button', 'lb-nav lb-next', '›');
    prev.type = 'button'; next.type = 'button';
    prev.setAttribute('aria-label', 'Foto anterior'); next.setAttribute('aria-label', 'Foto siguiente');
    var dots = el('div', 'lb-dots'), pie = el('div', 'lb-pie'), add = el('button', 'btn-add lb-add', 'Agregar a mi selección');
    add.type = 'button'; pie.append(add);
    lb.append(top, track, prev, next, dots, pie);
    document.body.append(lb);
    x.addEventListener('click', lbCerrar);
    lb.addEventListener('click', function (e) { if (e.target === lb || e.target.classList.contains('lb-slide')) lbCerrar(); });
    prev.addEventListener('click', function () { lbIr(lbActual() - 1); });
    next.addEventListener('click', function () { lbIr(lbActual() + 1); });
    add.addEventListener('click', function () { var b = $('.prod[data-id="' + lbId + '"] [data-add]'); if (b) b.click(); add.textContent = 'Agregado a tu selección ✓'; });
    var t = null;
    track.addEventListener('scroll', function () { clearTimeout(t); t = setTimeout(lbPintar, 60); }, { passive: true });
    document.addEventListener('keydown', function (e) {
      if (lb.hidden) return;
      if (e.key === 'Escape') lbCerrar();
      else if (e.key === 'ArrowRight') lbIr(lbActual() + 1);
      else if (e.key === 'ArrowLeft') lbIr(lbActual() - 1);
    });
  }
  function lbActual() { var t = $('.lb-track', lb); return Math.round(t.scrollLeft / Math.max(1, t.clientWidth)); }
  function lbIr(i) { var t = $('.lb-track', lb); i = Math.max(0, Math.min(lbFotos.length - 1, i)); t.scrollTo({ left: i * t.clientWidth, behavior: 'smooth' }); }
  function lbPintar() {
    var i = lbActual(), varias = lbFotos.length > 1;
    $('.lb-n', lb).textContent = varias ? (i + 1) + ' / ' + lbFotos.length : '';
    $('.lb-prev', lb).hidden = !varias || i === 0;
    $('.lb-next', lb).hidden = !varias || i === lbFotos.length - 1;
    $$('.lb-dots span', lb).forEach(function (d, k) { d.classList.toggle('on', k === i); });
  }
  function lbAbrir(card, ini) {
    if (!lb) lbCrear();
    lbId = card.getAttribute('data-id'); lbFotos = fotosDe(card); lbAntes = document.activeElement;
    var p = P[lbId] || {}, track = $('.lb-track', lb), dots = $('.lb-dots', lb);
    $('.lb-tit', lb).textContent = (p.n || '') + ' · ' + (p.p ? fmt(p.p) : 'Precio a consultar');
    $('.lb-add', lb).textContent = 'Agregar a mi selección';
    track.replaceChildren(); dots.replaceChildren(); dots.hidden = lbFotos.length < 2;
    lbFotos.forEach(function (f, k) {
      var fig = el('figure', 'lb-slide'), im = el('img');
      if (f.srcset) { im.sizes = '(min-width: 900px) 70vw, 100vw'; im.srcset = f.srcset; }
      im.src = f.src; im.alt = f.alt; im.decoding = 'async'; if (k > 1) im.loading = 'lazy';
      fig.append(im); track.append(fig); dots.append(el('span'));
    });
    lb.setAttribute('aria-label', 'Fotos de ' + (p.n || 'producto'));
    lb.hidden = false; document.body.style.overflow = 'hidden'; track.scrollLeft = (ini || 0) * track.clientWidth; lbPintar();
    $('.lb-x', lb).focus();
  }
  function lbCerrar() { lb.hidden = true; document.body.style.overflow = ''; if (lbAntes) lbAntes.focus(); }
  $$('.prod').forEach(function (card) {
    var caja = $('.prod-img', card); if (!caja) return;
    var id = card.getAttribute('data-id'), extra = (P[id] && P[id].g) ? P[id].g.length : 0;
    caja.tabIndex = 0; caja.setAttribute('role', 'button');
    var ref = $('.ref', caja);
    caja.setAttribute('aria-label', 'Ver ' + (extra ? (extra + 1) + ' fotos' : 'la foto') + ' de ' + ((P[id] && P[id].n) || 'este producto') + (ref ? ' · ' + ref.textContent : ''));
    var badge = extra ? el('span', 'prod-fotos', (extra + 1) + ' fotos') : null;
    if (badge) caja.append(badge);
    var tr = null;
    var actual = function () { return tr ? Math.min(extra, Math.round(tr.scrollLeft / Math.max(1, tr.clientWidth * 0.86 + 6))) : 0; };
    /* Celular: las fotos extra se ven deslizando dentro de la tarjeta (la siguiente se asoma a la derecha) */
    if (extra && movil) {
      var pic = $('picture', caja);
      tr = el('div', 'prod-track'); caja.insertBefore(tr, pic); tr.append(pic);
      P[id].g.forEach(function (b, k) {
        var im = el('img'); im.sizes = '86vw'; im.srcset = b + '-700.webp 700w, ' + b + '.webp 1400w'; im.src = b + '-700.webp';
        im.alt = (P[id].n || '') + ' – foto ' + (k + 2); im.loading = 'lazy'; im.decoding = 'async'; im.width = 700; im.height = 875;
        tr.append(im);
      });
      badge.textContent = '1 / ' + (extra + 1);
      var tt = null;
      tr.addEventListener('scroll', function () { clearTimeout(tt); tt = setTimeout(function () { badge.textContent = (actual() + 1) + ' / ' + (extra + 1); }, 50); }, { passive: true });
    }
    caja.addEventListener('click', function () { lbAbrir(card, actual()); });
    caja.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); lbAbrir(card); } });
  });

  pintar(); pintarTaller();
})();
