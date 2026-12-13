<?php
/* Panel MAHE — métricas: pedidos de la web + Google Analytics 4 */
declare(strict_types=1);
require __DIR__ . '/../privado/lib/admin.php';
require __DIR__ . '/../privado/lib/ga4.php';
requiere_login();

/* Periodo: atajos de 7, 30 o 90 días, o un rango de fechas «desde – hasta» */
$hoy = date('Y-m-d');
$fecha = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
$desde = $fecha($_GET['desde'] ?? null); $hasta = $fecha($_GET['hasta'] ?? null);
$dias = 0; $avisoRango = '';
if ($desde || $hasta) {
    $hasta = $hasta ?: $hoy;
    $desde = $desde ?: date('Y-m-d', strtotime($hasta . ' -29 days'));
    if ($desde > $hasta) [$desde, $hasta] = [$hasta, $desde];
    if ($hasta > $hoy) $hasta = $hoy;
    if ($desde > $hoy) $desde = $hoy;
    if ((strtotime($hasta) - strtotime($desde)) / 86400 > 730) { $desde = date('Y-m-d', strtotime($hasta . ' -730 days')); $avisoRango = 'El rango máximo es de dos años; se ajustó la fecha inicial.'; }
} else {
    $dias = (int)($_GET['dias'] ?? 30);
    if (!in_array($dias, [7, 30, 90], true)) $dias = 30;
    $hasta = $hoy; $desde = date('Y-m-d', strtotime('-' . ($dias - 1) . ' days'));
}
$nDias = (int)round((strtotime($hasta) - strtotime($desde)) / 86400) + 1;
$hastaSig = date('Y-m-d', strtotime($hasta . ' +1 day'));
$rangoTxt = $desde === $hasta ? date('d/m/Y', strtotime($desde)) : date('d/m/Y', strtotime($desde)) . ' al ' . date('d/m/Y', strtotime($hasta));
$porMes = $nDias > 92;
$W = 'creado >= ? AND creado < ?'; $R = [$desde . ' 00:00:00', $hastaSig . ' 00:00:00'];

// Pedidos registrados en el panel
$st = db()->prepare("SELECT COUNT(*) n, SUM(estado <> 'cancelado') validos, SUM(CASE WHEN estado <> 'cancelado' THEN total ELSE 0 END) valor,
    SUM(estado = 'entregado') entregados, SUM(zona = 'tienda') tienda FROM pedidos WHERE $W");
$st->execute($R); $pk = $st->fetch();
$st = db()->prepare("SELECT DATE(creado) d, COUNT(*) n FROM pedidos WHERE $W GROUP BY DATE(creado)");
$st->execute($R);
$porDiaDb = []; foreach ($st->fetchAll() as $r) $porDiaDb[$r['d']] = (int)$r['n'];
/* La gráfica va por día; en rangos de más de tres meses, por mes */
$meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$serie = [];
for ($t = strtotime($desde); $t <= strtotime($hasta); $t = strtotime('+1 day', $t)) {
    $k = $porMes ? $meses[(int)date('n', $t) - 1] . ' ' . date('y', $t) : date('d/m', $t);
    $serie[$k] = ($serie[$k] ?? 0) + ($porDiaDb[date('Y-m-d', $t)] ?? 0);
}
$st = db()->prepare("SELECT items FROM pedidos WHERE $W AND estado <> 'cancelado'");
$st->execute($R);
$top = [];
foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $j) foreach (json_decode($j, true) ?: [] as $it) $top[$it['nombre']] = ($top[$it['nombre']] ?? 0) + (int)$it['cantidad'];
arsort($top); $top = array_slice($top, 0, 8, true);
$st = db()->prepare("SELECT zona, COUNT(*) n FROM pedidos WHERE $W GROUP BY zona ORDER BY n DESC");
$st->execute($R); $zonasDb = $st->fetchAll();

// Google Analytics
$ga = null; $gaError = '';
if (ga4_configurado()) {
    try { $ga = ga4_tablero($desde, $hasta); } catch (Throwable $ex) { $gaError = $ex->getMessage(); registrar_error('GA4: ' . $gaError); }
}

$lista = function (array $filas, string $vacio = 'Sin datos') {
    if (!$filas) return '<p class="vacio">' . e($vacio) . '</p>';
    $max = max(array_map(fn($f) => $f[1], $filas)) ?: 1;
    $h = '<ul class="ranking">';
    foreach ($filas as $f) $h .= '<li><span>' . e(traducir((string)$f[0])) . '</span><b>' . number_format($f[1], 0, ',', '.') . '</b><i style="width:' . round($f[1] / $max * 100) . '%"></i></li>';
    return $h . '</ul>';
};
function traducir(string $s): string {
    return ['Direct' => 'Directo', 'Organic Search' => 'Búsqueda orgánica', 'Organic Social' => 'Redes sociales', 'Referral' => 'Otros sitios',
        'Paid Search' => 'Búsqueda pagada', 'Paid Social' => 'Redes pagadas', 'Unassigned' => 'Sin asignar', 'Email' => 'Correo',
        'mobile' => 'Celular', 'desktop' => 'Computador', 'tablet' => 'Tableta', '(direct)' => 'Directo', '(not set)' => 'Sin dato'][$s] ?? $s;
}
$min = fn(int $s) => floor($s / 60) . ' min ' . ($s % 60) . ' s';

cabecera('Métricas', 'metricas.php');
?>
<div class="det-head"><h1>Métricas</h1>
  <nav class="periodos" aria-label="Periodo">
    <?php foreach ([7 => '7 días', 30 => '30 días', 90 => '90 días'] as $n => $t): ?><a href="?dias=<?= $n ?>"<?= $n === $dias ? ' class="on" aria-current="true"' : '' ?>><?= $t ?></a><?php endforeach; ?>
  </nav>
</div>
<form class="rango" method="get" action="metricas.php">
  <label>Desde<input type="date" name="desde" value="<?= e($desde) ?>" max="<?= e($hoy) ?>" required></label>
  <label>Hasta<input type="date" name="hasta" value="<?= e($hasta) ?>" max="<?= e($hoy) ?>" required></label>
  <button class="btn" type="submit">Filtrar</button>
  <p class="rango-txt">Mostrando del <b><?= e($rangoTxt) ?></b> (<?= $nDias ?> <?= $nDias === 1 ? 'día' : 'días' ?>)</p>
</form>
<?php if ($avisoRango) echo aviso($avisoRango); ?>

<h2>Pedidos de la web</h2>
<div class="kpis">
  <div><b><?= (int)$pk['n'] ?></b><span>Pedidos armados</span></div>
  <div><b><?= cop((int)$pk['valor']) ?></b><span>Valor estimado (sin cancelados)</span></div>
  <div><b><?= (int)$pk['entregados'] ?></b><span>Entregados</span></div>
  <div><b><?= (int)$pk['n'] ? cop((int)round($pk['valor'] / max(1, (int)$pk['validos']))) : '—' ?></b><span>Valor promedio</span></div>
  <?php if ($ga): $conv = $ga['sesiones'] ? round(($ga['eventos']['generate_lead'] ?? 0) / $ga['sesiones'] * 100, 1) : 0; ?>
  <div><b><?= number_format($conv, 1, ',', '.') ?> %</b><span>Visitas que terminan en pedido</span></div>
  <?php endif; ?>
</div>
<section class="caja"><h3><?= $porMes ? 'Pedidos por mes' : 'Pedidos por día' ?></h3><?= barras_svg($serie, $porMes ? 'Pedidos por mes' : 'Pedidos por día') ?></section>
<div class="grid2">
  <section class="caja"><h3>Productos más pedidos</h3><?= $lista(array_map(null, array_keys($top), array_values($top)), 'Aún no hay pedidos en este periodo') ?></section>
  <section class="caja"><h3>Entregas por zona</h3><?= $lista(array_map(fn($z) => [$z['zona'] === 'tienda' ? 'Recoger en tienda' : $z['zona'], (int)$z['n']], $zonasDb), 'Aún no hay pedidos en este periodo') ?></section>
</div>

<h2>Visitas de la página (Google Analytics)</h2>
<?php if (!ga4_configurado()): ?>
  <p class="aviso">Google Analytics ya mide la página, pero el panel aún no está conectado para mostrar sus cifras. Complete la sección «ga4» de <code>mahe-config.php</code> siguiendo la guía de instalación.</p>
<?php elseif ($gaError): ?>
  <p class="aviso error">No se pudieron traer los datos de Google Analytics: <?= e($gaError) ?></p>
<?php else: ?>
  <div class="kpis">
    <div><b><?= number_format($ga['usuarios'], 0, ',', '.') ?></b><span>Visitantes</span></div>
    <div><b><?= number_format($ga['nuevos'], 0, ',', '.') ?></b><span>Visitantes nuevos</span></div>
    <div><b><?= number_format($ga['sesiones'], 0, ',', '.') ?></b><span>Visitas</span></div>
    <div><b><?= number_format($ga['vistas'], 0, ',', '.') ?></b><span>Páginas vistas</span></div>
    <div><b><?= $ga['interaccion'] ?> %</b><span>Visitas con interacción</span></div>
    <div><b><?= $min($ga['duracion']) ?></b><span>Tiempo promedio</span></div>
  </div>
  <section class="caja"><h3><?= $porMes ? 'Visitantes por mes' : 'Visitantes por día' ?></h3><?= barras_svg($ga['por_dia'], $porMes ? 'Visitantes por mes' : 'Visitantes por día') ?></section>
  <div class="kpis">
    <div><b><?= (int)($ga['eventos']['generate_lead'] ?? 0) ?></b><span>Clics en «Enviar pedido» y taller</span></div>
    <div><b><?= (int)($ga['eventos']['add_to_cart'] ?? 0) ?></b><span>Productos agregados</span></div>
    <div><b><?= (int)($ga['eventos']['contact'] ?? 0) ?></b><span>Contactos (WhatsApp y correo)</span></div>
    <div><b><?= (int)($ga['eventos']['click_instagram'] ?? 0) ?></b><span>Clics a Instagram</span></div>
    <div><b><?= (int)($ga['eventos']['como_llegar'] ?? 0) ?></b><span>Clics en «Cómo llegar»</span></div>
  </div>
  <div class="grid2">
    <section class="caja"><h3>Cómo llegan</h3><?= $lista($ga['canales']) ?></section>
    <section class="caja"><h3>Desde dónde</h3><?= $lista($ga['fuentes']) ?></section>
    <section class="caja"><h3>Productos más agregados a «Mi selección»</h3><?= $lista($ga['productos']) ?></section>
    <section class="caja"><h3>Ciudades</h3><?= $lista($ga['ciudades']) ?></section>
    <section class="caja"><h3>Dispositivos</h3><?= $lista($ga['dispositivos']) ?></section>
  </div>
  <p class="sub">Datos de Google Analytics actualizados el <?= date('d/m/Y g:i a', strtotime($ga['actualizado'])) ?>. Se refrescan cada hora.</p>
<?php endif; ?>
<?php pie();
