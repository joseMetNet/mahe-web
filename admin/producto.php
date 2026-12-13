<?php
/* Panel MAHE — crear, editar o eliminar un producto */
declare(strict_types=1);
require __DIR__ . '/../privado/lib/admin.php';
require __DIR__ . '/../privado/lib/catalogo.php';
requiere_login();

$id = (int)($_GET['id'] ?? 0);
$p = ['id' => 0, 'slug' => '', 'nombre' => '', 'precio' => 0, 'descripcion' => '', 'coleccion' => '', 'imagen' => '', 'referencia' => 0, 'activo' => 1, 'orden' => 0];
if ($id) {
    $st = db()->prepare('SELECT * FROM productos WHERE id = ?'); $st->execute([$id]); $p = $st->fetch();
    if (!$p) { http_response_code(404); cabecera('Producto no encontrado', 'productos.php'); echo '<h1>Producto no encontrado</h1><p><a href="productos.php">Volver a productos</a></p>'; pie(); exit; }
}
$todos = productos_lista(false);
$cols = colecciones($todos);
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) $errores[] = 'La sesión expiró. Intente de nuevo.';
    elseif (($_POST['accion'] ?? '') === 'eliminar' && $id) {
        db()->prepare('DELETE FROM productos WHERE id = ?')->execute([$id]);
        foto_borrar((string)$p['imagen']);
        catalogo_cambio();
        header('Location: productos.php?ok=borrado'); exit;
    } else {
        $nombre = trim(preg_replace('/\s+/', ' ', (string)($_POST['nombre'] ?? '')));
        $precio = (int)preg_replace('/\D/', '', (string)($_POST['precio'] ?? '0'));
        $desc = trim(preg_replace('/\s+/', ' ', (string)($_POST['descripcion'] ?? '')));
        $col = trim(preg_replace('/\s+/', ' ', (string)($_POST['coleccion'] ?? '')));
        if ($col === '__nueva') $col = trim(preg_replace('/\s+/', ' ', (string)($_POST['coleccion_nueva'] ?? '')));
        $ref = !empty($_POST['referencia']) ? 1 : 0;
        $activo = !empty($_POST['activo']) ? 1 : 0;
        if ($nombre === '' || mb_strlen($nombre) > 120) $errores[] = 'Escriba el nombre (máximo 120 caracteres).';
        if ($col === '' || mb_strlen($col) > 60) $errores[] = 'Elija o escriba la colección (máximo 60 caracteres).';
        if (mb_strlen($desc) > 300) $errores[] = 'La descripción es muy larga (máximo 300 caracteres).';
        if ($precio > 50000000) $errores[] = 'Revise el precio.';
        $hayFoto = isset($_FILES['foto']) && ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$id && !$hayFoto) $errores[] = 'Suba una foto del producto.';
        $p = array_merge($p, ['nombre' => $nombre, 'precio' => $precio, 'descripcion' => $desc, 'coleccion' => $col, 'referencia' => $ref, 'activo' => $activo]);

        $slug = $p['slug'];
        if (!$errores && !$id) {
            $base = slug_de($nombre); $slug = $base; $n = 2;
            $chk = db()->prepare('SELECT COUNT(*) FROM productos WHERE slug = ?');
            while (true) { $chk->execute([$slug]); if (!(int)$chk->fetchColumn()) break; $slug = $base . '-' . $n++; }
        }
        $nuevaImg = null;
        if (!$errores && $hayFoto) {
            try { $nuevaImg = foto_guardar($_FILES['foto'], $slug); } catch (RuntimeException $e) { $errores[] = $e->getMessage(); }
        }
        if (!$errores) {
            if ($id) {
                $colCambio = $col !== $p['coleccion'];
                db()->prepare('UPDATE productos SET nombre = ?, precio = ?, descripcion = ?, coleccion = ?, referencia = ?, activo = ?, imagen = COALESCE(?, imagen), actualizado = ? WHERE id = ?')
                    ->execute([$nombre, $precio, $desc, $col, $ref, $activo, $nuevaImg, ahora(), $id]);
                if ($nuevaImg) foto_borrar((string)$p['imagen']);
                $dest = 'productos.php?ok=guardado#p' . $id;
            } else {
                /* Va al final de su colección; si la colección es nueva, al final del catálogo */
                $st = db()->prepare('SELECT MAX(orden) FROM productos WHERE coleccion = ?'); $st->execute([$col]);
                $max = $st->fetchColumn();
                $orden = $max !== null ? (int)$max + 1 : (int)db()->query('SELECT COALESCE(MAX(orden), 0) + 10 FROM productos')->fetchColumn();
                if ($max !== null) db()->prepare('UPDATE productos SET orden = orden + 1 WHERE orden >= ? AND coleccion <> ?')->execute([$orden, $col]);
                db()->prepare('INSERT INTO productos (slug, nombre, precio, descripcion, coleccion, imagen, referencia, activo, orden, creado) VALUES (?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$slug, $nombre, $precio, $desc, $col, $nuevaImg, $ref, $activo, $orden, ahora()]);
                $dest = 'productos.php?ok=creado#p' . db()->lastInsertId();
            }
            catalogo_cambio();
            header('Location: ' . $dest); exit;
        }
    }
}
$esNuevaCol = $p['coleccion'] !== '' && !in_array($p['coleccion'], $cols, true);
cabecera($id ? 'Editar ' . $p['nombre'] : 'Nuevo producto', 'productos.php');
?>
<p class="migas"><a href="productos.php">← Productos</a></p>
<h1><?= $id ? 'Editar producto' : 'Nuevo producto' ?></h1>
<?php foreach ($errores as $er) echo aviso($er, 'error'); ?>
<div class="det">
  <form class="caja form" method="post" enctype="multipart/form-data" action="producto.php<?= $id ? '?id=' . $id : '' ?>">
    <?= csrf_campo() ?>
    <label>Nombre<input name="nombre" required maxlength="120" value="<?= e($p['nombre']) ?>"></label>
    <label>Precio en pesos (0 = «Precio a consultar»)<input name="precio" inputmode="numeric" pattern="[0-9.\s$]*" value="<?= $p['precio'] ? e(number_format((int)$p['precio'], 0, ',', '.')) : '0' ?>"></label>
    <label>Colección
      <select name="coleccion" class="js-col">
        <?php foreach ($cols as $c): ?><option<?= $c === $p['coleccion'] ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
        <option value="__nueva"<?= $esNuevaCol || !$cols ? ' selected' : '' ?>>+ Nueva colección…</option>
      </select>
    </label>
    <label class="js-col-nueva"<?= $esNuevaCol || !$cols ? '' : ' hidden' ?>>Nombre de la nueva colección<input name="coleccion_nueva" maxlength="60" value="<?= $esNuevaCol ? e($p['coleccion']) : '' ?>" placeholder="Ej.: Navidad"></label>
    <label>Descripción corta<textarea name="descripcion" rows="3" maxlength="300" placeholder="Ej.: 12 rosas con follajes."><?= e($p['descripcion']) ?></textarea></label>
    <label><?= $id ? 'Cambiar la foto (opcional)' : 'Foto' ?><input type="file" name="foto" accept="image/jpeg,image/png,image/webp" class="js-foto"<?= $id ? '' : ' required' ?>></label>
    <p class="sub nota">Se recorta sola en formato vertical (4:5), centrada. Funciona con fotos del celular.</p>
    <label class="check"><input type="checkbox" name="referencia" value="1"<?= $p['referencia'] ? ' checked' : '' ?>> Mostrar la etiqueta «Imagen de referencia»</label>
    <label class="check"><input type="checkbox" name="activo" value="1"<?= $p['activo'] ? ' checked' : '' ?>> Visible en la página</label>
    <div><button class="btn" type="submit"><?= $id ? 'Guardar cambios' : 'Crear producto' ?></button></div>
  </form>
  <section class="caja">
    <h2>Así se verá</h2>
    <div class="vista">
      <img class="js-vista" src="<?= $p['imagen'] ? '/' . e($p['imagen']) . '.jpg' : '/img/logo-mahe-252.png' ?>" alt="" width="800" height="1000">
      <p class="vista-col"><?= e($p['coleccion'] ?: 'Colección') ?></p>
      <p class="vista-n"><b><?= e($p['nombre'] ?: 'Nombre del producto') ?></b><span><?= e(precio_txt((int)$p['precio'])) ?></span></p>
      <p class="sub"><?= e($p['descripcion']) ?></p>
    </div>
    <?php if ($id): ?>
      <h2>Eliminar</h2>
      <p class="sub">Si solo quiere quitarlo por un tiempo (por ejemplo, los de temporada), mejor desmarque «Visible en la página».</p>
      <form method="post" action="producto.php?id=<?= $id ?>" class="js-confirmar" data-confirmar="¿Eliminar «<?= e($p['nombre']) ?>»? Esta acción no se puede deshacer.">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="eliminar">
        <button type="submit" class="btn-sec peligro">Eliminar producto</button>
      </form>
    <?php endif; ?>
  </section>
</div>
<?php pie();
