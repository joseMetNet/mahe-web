<?php
/* Panel MAHE — crear, editar o eliminar un producto */
declare(strict_types=1);
require __DIR__ . '/../privado/lib/admin.php';
require __DIR__ . '/../privado/lib/catalogo.php';
requiere_login();

$id = (int)($_GET['id'] ?? 0);
$p = ['id' => 0, 'slug' => '', 'nombre' => '', 'precio' => 0, 'descripcion' => '', 'coleccion' => '', 'imagen' => '', 'galeria' => null, 'tamanos' => null, 'referencia' => 0, 'activo' => 1, 'orden' => 0];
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
        foreach (galeria_de($p) as $g) foto_borrar($g);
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
        /* Tamaños o presentaciones (opcional): cada fila es un nombre y su precio; una queda marcada como la que se muestra primero */
        $tamLbl = trim(preg_replace('/\s+/', ' ', (string)($_POST['tam_l'] ?? '')));
        $tamT = (array)($_POST['tam_t'] ?? []); $tamP = (array)($_POST['tam_p'] ?? []); $tamD = (int)($_POST['tam_d'] ?? 0);
        $tamV = []; $tamDef = 0;
        foreach ($tamT as $k => $t) {
            $t = trim(preg_replace('/\s+/', ' ', (string)$t)); $pv = (int)preg_replace('/\D/', '', (string)($tamP[$k] ?? ''));
            if ($t === '' && !$pv) continue;
            if ($t === '' || mb_strlen($t) > 40) { $errores[] = 'Cada tamaño necesita un nombre corto (máximo 40 caracteres), por ejemplo «12 rosas».'; break; }
            if ($pv <= 0 || $pv > 50000000) { $errores[] = 'Escriba el precio de «' . $t . '».'; break; }
            if ((int)$k === $tamD) $tamDef = count($tamV);
            $tamV[] = ['t' => $t, 'p' => $pv];
        }
        if (count($tamV) === 1) $errores[] = 'Para usar tamaños agregue al menos dos; si solo hay uno, deje la sección vacía y use el precio normal.';
        if (mb_strlen($tamLbl) > 20) $errores[] = 'El nombre del selector es muy largo (máximo 20 caracteres).';
        $tamJson = count($tamV) >= 2 ? json_encode(['l' => $tamLbl ?: 'Rosas', 'v' => $tamV, 'd' => $tamDef], JSON_UNESCAPED_UNICODE) : null;
        if ($tamJson) $precio = $tamV[$tamDef]['p'];
        $hayFoto = isset($_FILES['foto']) && ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$id && !$hayFoto) $errores[] = 'Suba una foto del producto.';
        $p = array_merge($p, ['nombre' => $nombre, 'precio' => $precio, 'descripcion' => $desc, 'coleccion' => $col, 'referencia' => $ref, 'activo' => $activo, 'tamanos' => $tamJson]);

        $slug = $p['slug'];
        if (!$errores && !$id) {
            $base = slug_de($nombre); $slug = $base; $n = 2;
            $chk = db()->prepare('SELECT COUNT(*) FROM productos WHERE slug = ?');
            while (true) { $chk->execute([$slug]); if (!(int)$chk->fetchColumn()) break; $slug = $base . '-' . $n++; }
        }
        /* Galería: fotos extra que se ven en el visor (se quitan las marcadas y se suman las nuevas) */
        $galAntes = galeria_de($p);
        $quitar = array_map('intval', (array)($_POST['quitar'] ?? []));
        $galeria = []; $galQuitadas = [];
        foreach ($galAntes as $i => $g) { if (in_array($i, $quitar, true)) $galQuitadas[] = $g; else $galeria[] = $g; }
        $subidas = [];
        if (!empty($_FILES['fotos']['name']) && is_array($_FILES['fotos']['name'])) {
            foreach ($_FILES['fotos']['name'] as $k => $nom) {
                if (($_FILES['fotos']['error'][$k] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                $subidas[] = ['name' => $nom, 'tmp_name' => $_FILES['fotos']['tmp_name'][$k], 'error' => $_FILES['fotos']['error'][$k], 'size' => $_FILES['fotos']['size'][$k]];
            }
        }
        if (count($galeria) + count($subidas) > MAHE_MAX_GALERIA) $errores[] = 'Máximo ' . MAHE_MAX_GALERIA . ' fotos extra por producto.';
        $nuevaImg = null; $nuevasGal = [];
        if (!$errores && $hayFoto) {
            try { $nuevaImg = foto_guardar($_FILES['foto'], $slug); } catch (RuntimeException $e) { $errores[] = $e->getMessage(); }
        }
        if (!$errores) {
            try { foreach ($subidas as $f) $nuevasGal[] = foto_galeria_guardar($f, $slug); }
            catch (RuntimeException $e) { $errores[] = $e->getMessage(); foreach ($nuevasGal as $g) foto_borrar($g); if ($nuevaImg) foto_borrar($nuevaImg); $nuevaImg = null; $nuevasGal = []; }
        }
        $galeria = array_merge($galeria, $nuevasGal);
        $galJson = $galeria ? json_encode($galeria, JSON_UNESCAPED_SLASHES) : null;
        if (!$errores) {
            if ($id) {
                $colCambio = $col !== $p['coleccion'];
                db()->prepare('UPDATE productos SET nombre = ?, precio = ?, descripcion = ?, coleccion = ?, referencia = ?, activo = ?, imagen = COALESCE(?, imagen), galeria = ?, tamanos = ?, actualizado = ? WHERE id = ?')
                    ->execute([$nombre, $precio, $desc, $col, $ref, $activo, $nuevaImg, $galJson, $tamJson, ahora(), $id]);
                if ($nuevaImg) foto_borrar((string)$p['imagen']);
                foreach ($galQuitadas as $g) foto_borrar($g);
                $dest = 'productos.php?ok=guardado#p' . $id;
            } else {
                /* Va al final de su colección; si la colección es nueva, al final del catálogo */
                $st = db()->prepare('SELECT MAX(orden) FROM productos WHERE coleccion = ?'); $st->execute([$col]);
                $max = $st->fetchColumn();
                $orden = $max !== null ? (int)$max + 1 : (int)db()->query('SELECT COALESCE(MAX(orden), 0) + 10 FROM productos')->fetchColumn();
                if ($max !== null) db()->prepare('UPDATE productos SET orden = orden + 1 WHERE orden >= ? AND coleccion <> ?')->execute([$orden, $col]);
                db()->prepare('INSERT INTO productos (slug, nombre, precio, descripcion, coleccion, imagen, galeria, tamanos, referencia, activo, orden, creado) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$slug, $nombre, $precio, $desc, $col, $nuevaImg, $galJson, $tamJson, $ref, $activo, $orden, ahora()]);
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
    <?php $conTam = (bool)tamanos_de($p); ?>
    <label>Precio en pesos (0 = «Precio a consultar»)<input name="precio" class="js-precio" inputmode="numeric" pattern="[0-9.\s$]*" value="<?= $p['precio'] ? e(number_format((int)$p['precio'], 0, ',', '.')) : '0' ?>"<?= $conTam ? ' readonly' : '' ?>></label>
    <p class="sub nota precio-nota js-precio-nota"<?= $conTam ? '' : ' hidden' ?>>Este producto tiene tamaños: el cliente paga el precio del tamaño que elija. Este valor se llena solo con el precio del tamaño principal y es el que aparece al cargar la página.</p>
    <?php $tam = tamanos_de($p); $tamFilas = $tam['v'] ?? []; $tamFilas = array_merge($tamFilas, array_fill(0, max(1, 3 - count($tamFilas)), ['t' => '', 'p' => 0])); ?>
    <fieldset class="tamanos js-tamanos">
      <legend>Tamaños con precio (opcional)</legend>
      <p class="sub nota">Úselo cuando el precio cambia según la cantidad de rosas u otra opción.</p>
      <ul class="tam-reglas">
        <li><b>Con dos o más tamaños:</b> en la página el cliente elige el tamaño y se cobra el precio de ese tamaño. El «Precio en pesos» de arriba ya no se usa: se reemplaza por el del tamaño marcado como principal.</li>
        <li><b>Sin tamaños (filas vacías):</b> se cobra el «Precio en pesos» de arriba.</li>
      </ul>
      <label class="tam-lbl">Nombre del selector<input name="tam_l" maxlength="20" value="<?= e($tam['l'] ?? 'Rosas') ?>" placeholder="Rosas"></label>
      <div class="tam-cab" aria-hidden="true"><span>Tamaño</span><span>Precio</span><span>Principal</span><span></span></div>
      <div class="tam-filas js-tam-filas">
        <?php foreach ($tamFilas as $k => $o): ?>
        <div class="tam-fila">
          <label><span class="vh">Tamaño</span><input name="tam_t[]" maxlength="40" value="<?= e($o['t']) ?>" placeholder="Ej.: 12 rosas"></label>
          <label><span class="vh">Precio</span><input name="tam_p[]" inputmode="numeric" pattern="[0-9.\s$]*" value="<?= $o['p'] ? e(number_format((int)$o['p'], 0, ',', '.')) : '' ?>" placeholder="170.000"></label>
          <label class="tam-def"><input type="radio" name="tam_d" value="<?= $k ?>"<?= $tam && $k === $tam['d'] ? ' checked' : '' ?><?= $tam ? '' : ' disabled' ?>><span class="vh">Tamaño principal (el que aparece al cargar la página)</span></label>
          <button type="button" class="btn-sec tam-quitar js-tam-quitar" aria-label="Quitar este tamaño">×</button>
        </div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn-sec js-tam-agregar">+ Agregar tamaño</button>
    </fieldset>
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
    <fieldset class="galeria">
      <legend>Más fotos (opcional, hasta <?= MAHE_MAX_GALERIA ?>)</legend>
      <p class="sub nota">Al hacer clic en la foto del producto se abre un visor; estas fotos se ven deslizando a la derecha. No se recortan.</p>
      <?php $gal = galeria_de($p); if ($gal): ?>
        <div class="gal-lista">
          <?php foreach ($gal as $i => $g): ?>
            <label class="gal-item"><img src="/<?= e($g) ?>-700.webp" alt="" width="120" height="150" loading="lazy"><span><input type="checkbox" name="quitar[]" value="<?= $i ?>"> Quitar</span></label>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <label>Agregar fotos<input type="file" name="fotos[]" accept="image/jpeg,image/png,image/webp" multiple class="js-fotos"></label>
    </fieldset>
    <label class="check"><input type="checkbox" name="referencia" value="1"<?= $p['referencia'] ? ' checked' : '' ?>> Mostrar la etiqueta «Imagen de referencia»</label>
    <label class="check"><input type="checkbox" name="activo" value="1"<?= $p['activo'] ? ' checked' : '' ?>> Visible en la página</label>
    <div><button class="btn" type="submit"><?= $id ? 'Guardar cambios' : 'Crear producto' ?></button></div>
  </form>
  <section class="caja">
    <h2>Así se verá</h2>
    <div class="vista">
      <img class="js-vista" src="<?= $p['imagen'] ? '/' . e($p['imagen']) . '.jpg' : '/img/logo-mahe-252.png' ?>" alt="" width="800" height="1000">
      <p class="vista-col"><?= e($p['coleccion'] ?: 'Colección') ?></p>
      <p class="vista-n"><b><?= e($p['nombre'] ?: 'Nombre del producto') ?></b><span><?= e(precio_txt(($t0 = tamanos_de($p)) ? $t0['v'][$t0['d']]['p'] : (int)$p['precio'])) ?></span></p>
      <p class="sub"><?= e($p['descripcion']) ?></p>
      <?php if ($tam = tamanos_de($p)): ?>
        <p class="vista-tam"><span><?= e($tam['l'] ?? 'Rosas') ?></span><?php foreach ($tam['v'] as $k => $o): ?><b<?= $k === $tam['d'] ? ' class="on"' : '' ?> title="<?= e(cop($o['p'])) ?>"><?= e($o['t']) ?></b><?php endforeach; ?></p>
      <?php endif; ?>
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
