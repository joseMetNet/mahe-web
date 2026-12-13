<?php
/* MAHE — catálogo de productos en la base de datos: carga inicial, lectura, fotos y página pública */
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

const MAHE_RAIZ = __DIR__ . '/../..';
const MAHE_DIR_FOTOS = 'img/productos';
const MAHE_MAX_GALERIA = 8;

function ajuste_get(string $clave): ?string {
    $st = db()->prepare('SELECT valor FROM ajustes WHERE clave = ?');
    $st->execute([$clave]);
    $v = $st->fetchColumn();
    return $v === false ? null : (string)$v;
}
function ajuste_set(string $clave, string $valor): void {
    db()->prepare('REPLACE INTO ajustes (clave, valor) VALUES (?, ?)')->execute([$clave, $valor]);
}

/* Tarjetas que trae index.html entre <!--CAT:GRID--> y <!--/CAT:GRID--> */
function catalogo_desde_html(): array {
    $html = (string)@file_get_contents(MAHE_RAIZ . '/index.html');
    if (!preg_match('/<!--CAT:GRID-->(.*?)<!--\/CAT:GRID-->/s', $html, $m)) return [];
    preg_match_all('/<article class="prod" data-id="([^"]+)" data-col="([^"]+)">(.*?)<\/article>/s', $m[1], $arts, PREG_SET_ORDER);
    /* Fotos extra de la galería: vienen en js/productos.js (campo g) */
    $js = (string)@file_get_contents(MAHE_RAIZ . '/js/productos.js');
    $ini = strpos($js, '{'); $fin = strrpos($js, '}');
    $pjs = ($ini !== false && $fin !== false) ? (json_decode(substr($js, $ini, $fin - $ini + 1), true) ?: []) : [];
    $out = [];
    foreach ($arts as $i => $a) {
        $c = $a[3];
        preg_match('/<img [^>]*src="([^"]+)\.(?:jpg|jpeg|png)"/', $c, $img);
        preg_match('/<h3>(.*?)<\/h3>/s', $c, $n);
        preg_match('/<span class="prod-price">(.*?)<\/span>/s', $c, $pr);
        preg_match('/<p class="prod-desc">(.*?)<\/p>/s', $c, $d);
        $out[] = [
            'slug' => $a[1],
            'coleccion' => html_entity_decode($a[2], ENT_QUOTES, 'UTF-8'),
            'nombre' => html_entity_decode($n[1] ?? $a[1], ENT_QUOTES, 'UTF-8'),
            'precio' => (int)preg_replace('/\D/', '', $pr[1] ?? '0'),
            'descripcion' => html_entity_decode($d[1] ?? '', ENT_QUOTES, 'UTF-8'),
            'imagen' => $img[1] ?? '',
            'galeria' => !empty($pjs[$a[1]]['g']) ? json_encode(array_values($pjs[$a[1]]['g']), JSON_UNESCAPED_SLASHES) : null,
            'tamanos' => tamanos_json($pjs[$a[1]] ?? []),
            'referencia' => str_contains($c, 'class="ref"') ? 1 : 0,
            'orden' => ($i + 1) * 10,
        ];
    }
    return $out;
}

/* La primera vez copia a la base de datos los productos que ya tiene la página */
function catalogo_sembrar(): void {
    if (ajuste_get('productos_cargados')) { tamanos_sembrar(); return; }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if (!(int)$pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn()) {
            $st = $pdo->prepare('INSERT INTO productos (slug, nombre, precio, descripcion, coleccion, imagen, galeria, tamanos, referencia, activo, orden, creado) VALUES (?,?,?,?,?,?,?,?,?,1,?,?)');
            foreach (catalogo_desde_html() as $p) {
                $st->execute([$p['slug'], $p['nombre'], $p['precio'], $p['descripcion'], $p['coleccion'], $p['imagen'], $p['galeria'], $p['tamanos'], $p['referencia'], $p['orden'], ahora()]);
            }
        }
        ajuste_set('tamanos_cargados', ahora());
        ajuste_set('productos_cargados', ahora());
        ajuste_set('catalogo_version', (string)time());
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}

/* Instalaciones anteriores: copia una sola vez los tamaños que traía js/productos.js */
function tamanos_sembrar(): void {
    if (ajuste_get('tamanos_cargados')) return;
    $st = db()->prepare('UPDATE productos SET tamanos = ? WHERE slug = ? AND tamanos IS NULL');
    foreach (productos_js_archivo() as $slug => $x) if ($j = tamanos_json($x)) $st->execute([$j, $slug]);
    ajuste_set('tamanos_cargados', ahora());
    ajuste_set('catalogo_version', (string)time());
}

/* Tamaños guardados en la columna tamanos: {"l":"Rosas","v":[{"t":"12 rosas","p":170000},…],"d":1} */
function tamanos_de(array $p): ?array {
    $t = json_decode((string)($p['tamanos'] ?? ''), true);
    if (!is_array($t) || empty($t['v']) || !is_array($t['v'])) return null;
    $v = [];
    foreach ($t['v'] as $o) if (is_array($o) && trim((string)($o['t'] ?? '')) !== '') $v[] = ['t' => trim((string)$o['t']), 'p' => max(0, (int)($o['p'] ?? 0))];
    if (count($v) < 2) return null;
    $d = (int)($t['d'] ?? 0); if ($d < 0 || $d >= count($v)) $d = 0;
    $r = ['v' => $v, 'd' => $d];
    $l = trim((string)($t['l'] ?? ''));
    if ($l !== '' && $l !== 'Rosas') $r['l'] = $l;
    return $r;
}
function tamanos_json(array $x): ?string {
    $t = tamanos_de(['tamanos' => json_encode(['l' => $x['l'] ?? '', 'v' => $x['v'] ?? [], 'd' => $x['d'] ?? 0])]);
    return $t ? json_encode($t, JSON_UNESCAPED_UNICODE) : null;
}

function productos_lista(bool $soloActivos = true): array {
    catalogo_sembrar();
    $sql = 'SELECT * FROM productos' . ($soloActivos ? ' WHERE activo = 1' : '') . ' ORDER BY orden, id';
    return db()->query($sql)->fetchAll();
}

/* Colecciones en el orden en que aparecen en el catálogo */
function colecciones(array $productos): array {
    $c = [];
    foreach ($productos as $p) $c[$p['coleccion']] = true;
    return array_keys($c);
}

function catalogo_cambio(): void {
    ajuste_set('catalogo_version', (string)time());
    db()->exec("DELETE FROM cache WHERE clave LIKE 'pagina:%'");
}

/* ---------- página pública ---------- */
function precio_txt(int $p): string { return $p > 0 ? cop($p) : 'Precio a consultar'; }

function tarjeta_html(array $p): string {
    if ($t = tamanos_de($p)) $p['precio'] = $t['v'][$t['d']]['p'];
    $img = e($p['imagen']); $col = e($p['coleccion']); $nom = e($p['nombre']); $slug = e($p['slug']);
    $src = is_file(MAHE_RAIZ . '/' . $p['imagen'] . '.webp')
        ? '<source type="image/webp" srcset="' . $img . '-480.webp 480w, ' . $img . '.webp 1000w" sizes="(min-width: 1100px) 300px, (min-width: 600px) 45vw, 92vw">' : '';
    return '<article class="prod" data-id="' . $slug . '" data-col="' . $col . '">' . "\n"
        . '<div class="prod-img"><picture>' . $src . '<img decoding="async" src="' . $img . '.jpg" alt="' . $nom . ' – ' . $col . ', MAHE Floristería" loading="lazy" width="800" height="1000"></picture>'
        . ($p['referencia'] ? '<span class="ref">Imagen de referencia</span>' : '') . "</div>\n"
        . '<p class="prod-col">' . $col . "</p>\n"
        . '<div class="prod-head"><h3>' . $nom . '</h3><span class="prod-price">' . e(precio_txt((int)$p['precio'])) . "</span></div>\n"
        . ($p['descripcion'] !== '' ? '<p class="prod-desc">' . e($p['descripcion']) . "</p>\n" : '')
        . '<button type="button" class="btn-add" data-add="' . $slug . '">Agregar a mi selección</button>' . "\n</article>\n";
}

function pagina_inicio(): string {
    $tpl = (string)file_get_contents(MAHE_RAIZ . '/index.html');
    $clave = 'pagina:' . filemtime(MAHE_RAIZ . '/index.html');
    $hit = cache_get($clave);
    if (is_string($hit)) return $hit;
    $ps = productos_lista(true);
    $pills = '<button type="button" class="pill on" data-filter="Todas">Todas</button>';
    foreach (colecciones($ps) as $c) $pills .= '<button type="button" class="pill" data-filter="' . e($c) . '">' . e($c) . '</button>';
    $grid = implode('', array_map('tarjeta_html', $ps));
    $ver = ajuste_get('catalogo_version') ?? '1';
    $html = preg_replace('/<!--CAT:PILLS-->.*?<!--\/CAT:PILLS-->/s', '<!--CAT:PILLS-->' . str_replace(['\\', '$'], ['\\\\', '\\$'], $pills) . '<!--/CAT:PILLS-->', $tpl, 1);
    $html = preg_replace('/<!--CAT:GRID-->.*?<!--\/CAT:GRID-->/s', "<!--CAT:GRID-->\n" . str_replace(['\\', '$'], ['\\\\', '\\$'], $grid) . '<!--/CAT:GRID-->', $html, 1);
    $html = preg_replace('/<span class="js-count">\d+<\/span>/', '<span class="js-count">' . count($ps) . '</span>', $html, 1);
    $html = preg_replace('#src="js/productos\.js(\?v=[^"]*)?"#', 'src="js/productos.php?v=' . e($ver) . '"', $html, 1);
    cache_set($clave, $html, 86400 * 30);
    return $html;
}

function productos_js(): string {
    $o = [];
    foreach (productos_lista(true) as $p) {
        $o[$p['slug']] = ['n' => $p['nombre'], 'p' => (int)$p['precio'], 'img' => $p['imagen'] . '.jpg'];
        if ($g = galeria_de($p)) $o[$p['slug']]['g'] = $g;
        if ($t = tamanos_de($p)) { $o[$p['slug']] += $t; $o[$p['slug']]['p'] = $t['v'][$t['d']]['p']; }
    }
    return "/* Catálogo MAHE generado desde el panel */\nwindow.MAHE_PRODUCTOS=" . json_encode($o ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ";\n";
}

/* Fotos extra del producto (rutas base sin extensión: base.webp y base-700.webp) */
function galeria_de(array $p): array {
    $g = json_decode((string)($p['galeria'] ?? ''), true);
    return is_array($g) ? array_values(array_filter($g, 'is_string')) : [];
}

/* ---------- fotos ---------- */
function slug_de(string $txt): string {
    $t = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $txt) ?: ''), '-'));
    return substr($t !== '' ? $t : 'producto', 0, 60);
}

/* Recorta a 4:5, reduce y guarda JPG + WebP (1000 y 480). Devuelve la ruta base o lanza un error legible */
function foto_guardar(array $f, string $slug): string {
    $src = foto_abrir($f);
    $w = imagesx($src); $h = imagesy($src);
    if ($h / $w > 1.25) { $cw = $w; $ch = (int)round($w * 1.25); } else { $ch = $h; $cw = (int)round($h / 1.25); }
    $x = (int)(($w - $cw) / 2); $y = (int)(($h - $ch) / 2);
    $dir = MAHE_RAIZ . '/' . MAHE_DIR_FOTOS;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new RuntimeException('No se pudo crear la carpeta ' . MAHE_DIR_FOTOS . '.');
    $base = MAHE_DIR_FOTOS . '/' . $slug . '-' . bin2hex(random_bytes(3));
    foreach ([[800, 1000, '.jpg'], [800, 1000, '.webp'], [480, 600, '-480.webp']] as [$tw, $th, $suf]) {
        $dst = imagecreatetruecolor($tw, $th);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, $x, $y, $tw, $th, $cw, $ch);
        $ruta = MAHE_RAIZ . '/' . $base . $suf;
        $ok = str_ends_with($suf, '.jpg') ? imagejpeg($dst, $ruta, 84)
            : (function_exists('imagewebp') ? imagewebp($dst, $ruta, 80) : true);
        imagedestroy($dst);
        if (!$ok) throw new RuntimeException('No se pudo guardar la foto en el servidor.');
    }
    imagedestroy($src);
    return $base;
}

/* Abre y endereza una foto subida; devuelve la imagen GD o lanza un error legible */
function foto_abrir(array $f) {
    $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw new RuntimeException('Una foto pesa demasiado para el servidor. Pruebe con una más liviana.');
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new RuntimeException('No se pudo recibir una foto. Intente de nuevo.');
    if ($f['size'] > 15 * 1024 * 1024) throw new RuntimeException('Una foto pesa más de 15 MB.');
    if (!function_exists('imagecreatefromstring')) throw new RuntimeException('El servidor no tiene la extensión GD de PHP activa (cPanel › Select PHP Version › gd).');
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) throw new RuntimeException('Las fotos deben ser JPG, PNG o WebP.');
    if ($info[0] * $info[1] > 40000000) throw new RuntimeException('Una foto tiene demasiados píxeles. Use fotos de menos de 40 megapíxeles.');
    @ini_set('memory_limit', '256M');
    $src = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
    if (!$src) throw new RuntimeException('No se pudo leer una de las fotos.');
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int)(@exif_read_data($f['tmp_name'])['Orientation'] ?? 1);
        $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($rot) { $r = imagerotate($src, $rot, 0); if ($r) { imagedestroy($src); $src = $r; } }
    }
    return $src;
}

/* Foto extra para el visor: sin recortar, WebP de 1400 y 700 px por el lado largo */
function foto_galeria_guardar(array $f, string $slug): string {
    if (!function_exists('imagewebp')) throw new RuntimeException('El servidor no tiene soporte WebP en GD (cPanel › Select PHP Version).');
    $src = foto_abrir($f);
    $w = imagesx($src); $h = imagesy($src);
    $dir = MAHE_RAIZ . '/' . MAHE_DIR_FOTOS;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new RuntimeException('No se pudo crear la carpeta ' . MAHE_DIR_FOTOS . '.');
    $base = MAHE_DIR_FOTOS . '/' . $slug . '-g' . bin2hex(random_bytes(3));
    foreach ([[1400, ''], [700, '-700']] as [$lim, $suf]) {
        $k = min(1, $lim / max($w, $h)); $tw = max(1, (int)round($w * $k)); $th = max(1, (int)round($h * $k));
        $dst = imagecreatetruecolor($tw, $th);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
        $ok = imagewebp($dst, MAHE_RAIZ . '/' . $base . $suf . '.webp', 80);
        imagedestroy($dst);
        if (!$ok) throw new RuntimeException('No se pudo guardar la foto en el servidor.');
    }
    imagedestroy($src);
    return $base;
}

/* Borra solo fotos subidas desde el panel (nunca las originales de img/) */
function foto_borrar(string $base): void {
    if (!preg_match('#^' . preg_quote(MAHE_DIR_FOTOS, '#') . '/[a-z0-9-]+$#', $base)) return;
    foreach (['.jpg', '.webp', '-480.webp', '-700.webp'] as $suf) @unlink(MAHE_RAIZ . '/' . $base . $suf);
}
