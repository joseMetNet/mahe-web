<?php
/* Panel MAHE — detalle de un pedido */
declare(strict_types=1);
require __DIR__ . '/../privado/lib/admin.php';
requiere_login();

$id = (int)($_GET['id'] ?? 0);
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) $msg = aviso('La sesión expiró. Intente de nuevo.', 'error');
    else {
        $estado = (string)($_POST['estado'] ?? '');
        $nota = mb_substr(trim((string)($_POST['nota'] ?? '')), 0, 1000);
        if (isset(estados()[$estado])) {
            db()->prepare('UPDATE pedidos SET estado = ?, nota_interna = ?, actualizado = ? WHERE id = ?')->execute([$estado, $nota ?: null, ahora(), $id]);
            header('Location: pedido.php?id=' . $id . '&ok=1'); exit;
        }
    }
}
$st = db()->prepare('SELECT * FROM pedidos WHERE id = ?'); $st->execute([$id]); $p = $st->fetch();
if (!$p) { http_response_code(404); cabecera('Pedido no encontrado', 'index.php'); echo '<h1>Pedido no encontrado</h1><p><a href="index.php">Volver a pedidos</a></p>'; pie(); exit; }
if (isset($_GET['ok'])) $msg = aviso('Pedido actualizado.');

$items = json_decode($p['items'], true) ?: [];
$tienda = $p['zona'] === 'tienda';
$wa = function (?string $tel, string $txt) {
    $n = preg_replace('/\D/', '', (string)$tel);
    if ($n === '') return '';
    if (strlen($n) === 10) $n = '57' . $n;
    return 'https://wa.me/' . $n . '?text=' . rawurlencode($txt);
};
$waEnvia = $wa($p['envia_tel'], 'Hola ' . $p['envia_nombre'] . ', te escribimos de MAHE Floristería sobre tu pedido #' . $p['codigo'] . '.');
$waRecibe = $tienda ? '' : $wa($p['recibe_tel'], 'Hola ' . $p['recibe_nombre'] . ', te escribimos de MAHE Floristería: tenemos una entrega para ti.');

cabecera('Pedido #' . $p['codigo'], 'index.php');
?>
<p class="migas"><a href="index.php">← Pedidos</a></p>
<div class="det-head">
  <h1>Pedido #<?= e($p['codigo']) ?></h1>
  <span class="est est-<?= e($p['estado']) ?>"><?= e(estados()[$p['estado']] ?? '') ?></span>
  <button type="button" class="btn-sec js-imprimir">Imprimir</button>
</div>
<p class="sub">Recibido el <?= date('d/m/Y \a \l\a\s g:i a', strtotime($p['creado'])) ?><?= $p['actualizado'] ? ' · Actualizado el ' . date('d/m/Y g:i a', strtotime($p['actualizado'])) : '' ?></p>
<?= $msg ?>

<div class="det">
  <section class="caja">
    <h2>Productos</h2>
    <table class="tabla simple">
      <?php foreach ($items as $it): ?>
        <tr><td><?= (int)$it['cantidad'] ?> × <?= e($it['nombre']) ?></td><td class="num"><?= $it['precio'] ? cop($it['precio'] * $it['cantidad']) : 'Precio a consultar' ?></td></tr>
      <?php endforeach; ?>
      <tr class="sep"><td>Subtotal</td><td class="num"><?= cop((int)$p['subtotal']) ?><?= $p['precio_pendiente'] ? ' + a consultar' : '' ?></td></tr>
      <tr><td>Entrega</td><td class="num"><?= $p['costo_envio'] ? cop((int)$p['costo_envio']) : 'Sin costo' ?></td></tr>
      <tr class="tot"><td>Total estimado</td><td class="num"><?= cop((int)$p['total']) ?></td></tr>
    </table>
    <h2>Tarjeta</h2>
    <p class="tarjeta"><?= $p['mensaje'] ? nl2br(e($p['mensaje'])) : '<em>Sin mensaje</em>' ?></p>
    <?php if ($p['anonimo']): ?><p class="alerta">Envío anónimo: la tarjeta NO debe llevar el nombre de quien envía.</p><?php endif; ?>
  </section>

  <section class="caja">
    <h2><?= $tienda ? 'Recoge en tienda' : 'Datos para el domiciliario' ?></h2>
    <dl class="datos">
      <dt><?= $tienda ? 'Fecha de recogida' : 'Fecha de entrega' ?></dt><dd><?= $p['fecha_entrega'] ? date('d/m/Y', strtotime($p['fecha_entrega'])) : 'Por definir' ?></dd>
      <?php if (!$tienda): ?>
        <dt>Zona</dt><dd><?= e($p['zona']) ?> (<?= cop((int)$p['costo_envio']) ?>)</dd>
        <dt>Recibe</dt><dd><?= e($p['recibe_nombre']) ?></dd>
        <dt>Teléfono</dt><dd><?= e($p['recibe_tel']) ?><?= $waRecibe ? ' · <a href="' . e($waRecibe) . '" target="_blank" rel="noopener">WhatsApp</a>' : '' ?></dd>
        <dt>Dirección</dt><dd><?= e($p['direccion']) ?></dd>
        <dt>Sector</dt><dd><?= e($p['sector']) ?></dd>
        <dt>Indicaciones</dt><dd><?= $p['indicaciones'] ? nl2br(e($p['indicaciones'])) : 'Ninguna' ?></dd>
      <?php endif; ?>
      <dt>Envía</dt><dd><?= e($p['envia_nombre']) ?></dd>
      <dt>Teléfono</dt><dd><?= e($p['envia_tel']) ?><?= $waEnvia ? ' · <a href="' . e($waEnvia) . '" target="_blank" rel="noopener">WhatsApp</a>' : '' ?></dd>
    </dl>
  </section>

  <section class="caja no-print">
    <h2>Gestión</h2>
    <form method="post" class="form">
      <?= csrf_campo() ?>
      <label>Estado<select name="estado">
        <?php foreach (estados() as $v => $t): ?><option value="<?= $v ?>"<?= $p['estado'] === $v ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
      </select></label>
      <label>Nota interna (solo la ve MAHE)<textarea name="nota" rows="4"><?= e($p['nota_interna']) ?></textarea></label>
      <button class="btn" type="submit">Guardar</button>
    </form>
    <p class="sub">El cliente debió enviar este pedido por WhatsApp con el código #<?= e($p['codigo']) ?>. Si el mensaje no llegó, escríbele con el botón de WhatsApp.</p>
  </section>
</div>
<?php pie();
