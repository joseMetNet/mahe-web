<?php
/* Panel MAHE — lista de pedidos */
declare(strict_types=1);
require __DIR__ . '/../privado/lib/admin.php';
requiere_login();

[$where, $args] = filtros_pedidos();
$pag = max(1, (int)($_GET['p'] ?? 1)); $porPag = 30;
$st = db()->prepare("SELECT COUNT(*) FROM pedidos $where"); $st->execute($args); $total = (int)$st->fetchColumn();
$st = db()->prepare("SELECT * FROM pedidos $where ORDER BY creado DESC LIMIT $porPag OFFSET " . (($pag - 1) * $porPag));
$st->execute($args); $filas = $st->fetchAll();

// Indicadores
$k = db()->query("SELECT
    SUM(DATE(creado) = CURDATE()) hoy,
    SUM(creado >= CURDATE() - INTERVAL 6 DAY) semana,
    SUM(creado >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) mes,
    SUM(CASE WHEN creado >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND estado <> 'cancelado' THEN total ELSE 0 END) valor_mes,
    SUM(estado = 'nuevo') sin_confirmar,
    SUM(fecha_entrega = CURDATE() AND estado IN ('nuevo','confirmado')) entregas_hoy
  FROM pedidos")->fetch();

$qs = function (array $cambios) { return '?' . http_build_query(array_merge($_GET, $cambios)); };
cabecera('Pedidos', 'index.php');
?>
<h1>Pedidos</h1>
<div class="kpis">
  <div><b><?= (int)$k['sin_confirmar'] ?></b><span>Por confirmar</span></div>
  <div><b><?= (int)$k['entregas_hoy'] ?></b><span>Entregas para hoy</span></div>
  <div><b><?= (int)$k['hoy'] ?></b><span>Pedidos hoy</span></div>
  <div><b><?= (int)$k['semana'] ?></b><span>Últimos 7 días</span></div>
  <div><b><?= (int)$k['mes'] ?></b><span>Este mes</span></div>
  <div><b><?= cop((int)$k['valor_mes']) ?></b><span>Valor estimado del mes</span></div>
</div>

<form class="filtros" method="get">
  <label>Buscar<input type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Código, nombre, teléfono, producto"></label>
  <label>Estado<select name="estado"><option value="">Todos</option>
    <?php foreach (estados() as $v => $t): ?><option value="<?= $v ?>"<?= ($_GET['estado'] ?? '') === $v ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
  </select></label>
  <label>Fechas de<select name="por"><option value="pedido">Pedido</option><option value="entrega"<?= ($_GET['por'] ?? '') === 'entrega' ? ' selected' : '' ?>>Entrega</option></select></label>
  <label>Desde<input type="date" name="desde" value="<?= e($_GET['desde'] ?? '') ?>"></label>
  <label>Hasta<input type="date" name="hasta" value="<?= e($_GET['hasta'] ?? '') ?>"></label>
  <button class="btn" type="submit">Filtrar</button>
  <a class="btn-sec" href="index.php">Limpiar</a>
  <a class="btn-sec" href="exportar.php<?= e($qs(['p' => null])) ?>">Exportar a Excel</a>
</form>

<p class="sub"><?= $total ?> pedido<?= $total === 1 ? '' : 's' ?></p>
<?php if (!$filas): ?>
  <p class="vacio">No hay pedidos con estos filtros. Cuando alguien envíe un pedido desde la web, aparecerá aquí.</p>
<?php else: ?>
<div class="tabla-wrap"><table class="tabla">
  <thead><tr><th>Pedido</th><th>Fecha</th><th>Entrega</th><th>Envía</th><th>Recibe</th><th>Productos</th><th class="num">Total</th><th>Estado</th></tr></thead>
  <tbody>
  <?php foreach ($filas as $p): $its = json_decode($p['items'], true) ?: []; ?>
    <tr>
      <td><a href="pedido.php?id=<?= (int)$p['id'] ?>" class="cod">#<?= e($p['codigo']) ?></a></td>
      <td><?= date('d/m/Y g:i a', strtotime($p['creado'])) ?></td>
      <td><?= $p['fecha_entrega'] ? date('d/m/Y', strtotime($p['fecha_entrega'])) : '—' ?><br><small><?= $p['zona'] === 'tienda' ? 'Recoge en tienda' : e($p['zona']) ?></small></td>
      <td><?= e($p['envia_nombre']) ?><br><small><?= e($p['envia_tel']) ?></small></td>
      <td><?= e($p['recibe_nombre'] ?? '—') ?><?= $p['anonimo'] ? ' <span class="tag">Anónimo</span>' : '' ?></td>
      <td><?= e(implode(', ', array_map(fn($i) => $i['cantidad'] . '× ' . $i['nombre'], $its))) ?></td>
      <td class="num"><?= cop((int)$p['total']) ?></td>
      <td><span class="est est-<?= e($p['estado']) ?>"><?= e(estados()[$p['estado']] ?? $p['estado']) ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php $paginas = (int)ceil($total / $porPag); if ($paginas > 1): ?>
  <nav class="pag" aria-label="Páginas">
    <?php if ($pag > 1): ?><a href="<?= e($qs(['p' => $pag - 1])) ?>">← Anteriores</a><?php endif; ?>
    <span>Página <?= $pag ?> de <?= $paginas ?></span>
    <?php if ($pag < $paginas): ?><a href="<?= e($qs(['p' => $pag + 1])) ?>">Siguientes →</a><?php endif; ?>
  </nav>
<?php endif; endif; ?>
<?php pie();
