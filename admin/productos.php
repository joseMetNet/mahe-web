<?php
/* Panel MAHE — lista de productos del catálogo */
declare(strict_types=1);
require __DIR__ . '/../privado/lib/admin.php';
require __DIR__ . '/../privado/lib/catalogo.php';
requiere_login();

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) $msg = aviso('La sesión expiró. Intente de nuevo.', 'error');
    else {
        $id = (int)($_POST['id'] ?? 0);
        $acc = (string)($_POST['accion'] ?? '');
        if ($acc === 'activo') {
            db()->prepare('UPDATE productos SET activo = 1 - activo, actualizado = ? WHERE id = ?')->execute([ahora(), $id]);
            catalogo_cambio();
            header('Location: productos.php?ok=estado' . (isset($_GET['col']) ? '&col=' . rawurlencode((string)$_GET['col']) : '')); exit;
        }
        if ($acc === 'subir' || $acc === 'bajar') {
            /* Intercambia el orden con el vecino de la misma colección */
            $st = db()->prepare('SELECT id, orden, coleccion FROM productos WHERE id = ?'); $st->execute([$id]); $p = $st->fetch();
            if ($p) {
                $op = $acc === 'subir' ? ['<', 'DESC'] : ['>', 'ASC'];
                $st = db()->prepare("SELECT id, orden FROM productos WHERE coleccion = ? AND (orden {$op[0]} ? OR (orden = ? AND id {$op[0]} ?)) ORDER BY orden {$op[1]}, id {$op[1]} LIMIT 1");
                $st->execute([$p['coleccion'], $p['orden'], $p['orden'], $p['id']]); $v = $st->fetch();
                if ($v) {
                    $a = (int)$p['orden']; $b = (int)$v['orden'];
                    if ($a === $b) { $b = $acc === 'subir' ? $a - 1 : $a + 1; }
                    $up = db()->prepare('UPDATE productos SET orden = ?, actualizado = ? WHERE id = ?');
                    $up->execute([$b, ahora(), $p['id']]); $up->execute([$a, ahora(), $v['id']]);
                    catalogo_cambio();
                }
            }
            header('Location: productos.php' . (isset($_GET['col']) ? '?col=' . rawurlencode((string)$_GET['col']) : '') . '#p' . $id); exit;
        }
    }
}
$todos = productos_lista(false);
$cols = colecciones($todos);
$col = (string)($_GET['col'] ?? '');
$q = mb_strtolower(trim((string)($_GET['q'] ?? '')));
$lista = array_values(array_filter($todos, fn($p) => ($col === '' || $p['coleccion'] === $col) && ($q === '' || str_contains(mb_strtolower($p['nombre'] . ' ' . $p['descripcion']), $q))));
$activos = count(array_filter($todos, fn($p) => $p['activo']));
$ok = ['estado' => 'Listo: se cambió la visibilidad del producto.', 'guardado' => 'Producto guardado. Ya se ve en la página.', 'creado' => 'Producto creado. Ya se ve en la página.', 'borrado' => 'Producto eliminado.'];
if (isset($ok[$_GET['ok'] ?? ''])) $msg = aviso($ok[$_GET['ok']]);

cabecera('Productos', 'productos.php');
?>
<div class="det-head">
  <h1>Productos</h1>
  <a class="btn" href="producto.php" style="margin-left:auto">+ Nuevo producto</a>
</div>
<p class="sub"><?= $activos ?> visibles en la página · <?= count($todos) - $activos ?> ocultos · <?= count($cols) ?> colecciones</p>
<?= $msg ?>
<form class="filtros" method="get">
  <label>Colección<select name="col"><option value="">Todas</option><?php foreach ($cols as $c): ?><option<?= $c === $col ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></label>
  <label>Buscar<input type="search" name="q" value="<?= e((string)($_GET['q'] ?? '')) ?>" placeholder="Nombre o descripción"></label>
  <button class="btn-sec" type="submit">Filtrar</button>
  <?php if ($col !== '' || $q !== ''): ?><a href="productos.php">Quitar filtros</a><?php endif; ?>
</form>
<?php if (!$lista): ?>
  <p class="vacio">No hay productos con ese filtro.</p>
<?php else: ?>
<div class="tabla-wrap"><table class="tabla prods">
  <thead><tr><th>Foto</th><th>Producto</th><th>Colección</th><th class="num">Precio</th><th>En la página</th><th>Orden</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($lista as $p): $qs = $col !== '' ? '?col=' . rawurlencode($col) : ''; ?>
    <tr id="p<?= (int)$p['id'] ?>"<?= $p['activo'] ? '' : ' class="oculto"' ?>>
      <td><?php if ($p['imagen']): ?><img class="mini" src="/<?= e($p['imagen']) ?><?= is_file(MAHE_RAIZ . '/' . $p['imagen'] . '-480.webp') ? '-480.webp' : '.jpg' ?>" alt="" width="56" height="70" loading="lazy"><?php endif; ?></td>
      <td><a class="cod" href="producto.php?id=<?= (int)$p['id'] ?>"><?= e($p['nombre']) ?></a><br><small><?= e($p['descripcion']) ?></small></td>
      <td><?= e($p['coleccion']) ?></td>
      <td class="num"><?= e(precio_txt((int)$p['precio'])) ?></td>
      <td><form method="post" action="productos.php<?= $qs ?>"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="accion" value="activo">
        <button type="submit" class="est <?= $p['activo'] ? 'est-entregado' : 'est-cancelado' ?> boton-est" title="Clic para <?= $p['activo'] ? 'ocultar' : 'mostrar' ?>"><?= $p['activo'] ? 'Visible' : 'Oculto' ?></button></form></td>
      <td class="orden"><?php foreach (['subir' => '↑', 'bajar' => '↓'] as $a => $t): ?><form method="post" action="productos.php<?= $qs ?>"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="accion" value="<?= $a ?>"><button type="submit" class="circ" aria-label="<?= ucfirst($a) ?> <?= e($p['nombre']) ?>"><?= $t ?></button></form><?php endforeach; ?></td>
      <td><a href="producto.php?id=<?= (int)$p['id'] ?>">Editar</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<p class="sub">Las flechas mueven el producto dentro de su colección. Las colecciones aparecen en la página en el orden de sus productos.</p>
<?php endif; pie();
