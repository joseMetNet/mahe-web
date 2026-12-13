<?php
/* MAHE — sesión, seguridad y diseño común del panel */
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

function sesion_iniciar(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('mahe_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/admin/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    ini_set('session.use_strict_mode', '1');
    session_start();
    if (!empty($_SESSION['uid']) && (time() - ($_SESSION['visto'] ?? 0)) > 8 * 3600) { $_SESSION = []; session_regenerate_id(true); }
    $_SESSION['visto'] = time();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function usuario_actual(): ?array {
    sesion_iniciar();
    if (empty($_SESSION['uid'])) return null;
    $st = db()->prepare('SELECT id, usuario FROM usuarios WHERE id = ?');
    $st->execute([$_SESSION['uid']]);
    return $st->fetch() ?: null;
}

function requiere_login(): array {
    $u = usuario_actual();
    if (!$u) {
        $hay = (int)db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
        header('Location: ' . ($hay ? 'login.php' : 'instalar.php'));
        exit;
    }
    return $u;
}

function csrf_campo(): string { sesion_iniciar(); return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">'; }
function csrf_ok(): bool {
    sesion_iniciar();
    return isset($_POST['csrf']) && is_string($_POST['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

function cabecera(string $titulo, string $activo = ''): void {
    $u = usuario_actual();
    $nav = ['index.php' => 'Pedidos', 'productos.php' => 'Productos', 'metricas.php' => 'Métricas', 'cuenta.php' => 'Mi cuenta'];
    echo '<!doctype html><html lang="es-CO"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . e($titulo) . ' · Panel MAHE</title>'
        . '<link rel="icon" href="/favicon.ico"><link rel="stylesheet" href="admin.css"><script src="admin.js" defer></script></head><body>';
    if ($u) {
        echo '<header class="top"><a href="index.php" class="marca"><img src="/img/logo-mahe-168.webp" alt="MAHE" width="84" height="58"><span>Panel</span></a><nav>';
        foreach ($nav as $href => $txt) echo '<a href="' . $href . '"' . ($activo === $href ? ' class="on" aria-current="page"' : '') . '>' . $txt . '</a>';
        /* Módulos que aún no existen: se ven apagados y no hacen nada (ideas para el cliente) */
        foreach (['Inventarios', 'Personal', 'Reseñas de clientes', 'Blog'] as $txt) echo '<span class="prox" aria-disabled="true" title="Próximamente">' . $txt . '</span>';
        echo '</nav><form method="post" action="salir.php" class="salir">' . csrf_campo() . '<button type="submit">Salir</button></form></header>';
    }
    echo '<main class="wrap">';
}
function pie(): void { echo '</main></body></html>'; }

function aviso(string $txt, string $tipo = 'ok'): string { return '<p class="aviso ' . $tipo . '" role="status">' . e($txt) . '</p>'; }

/* Gráfico de barras en SVG (sin librerías ni scripts) */
function barras_svg(array $datos, string $etiqueta = '', int $alto = 180): string {
    if (!$datos) return '<p class="vacio">Sin datos en este periodo.</p>';
    $max = max(1, max($datos)); $n = count($datos); $ancho = 720; $paso = $ancho / $n; $bw = max(2, $paso * 0.7);
    $svg = '<svg class="graf" viewBox="0 0 ' . $ancho . ' ' . ($alto + 24) . '" role="img" aria-label="' . e($etiqueta) . '">';
    $i = 0;
    foreach ($datos as $k => $v) {
        $h = $v / $max * $alto; $x = $i * $paso + ($paso - $bw) / 2;
        $svg .= '<rect x="' . round($x, 1) . '" y="' . round($alto - $h, 1) . '" width="' . round($bw, 1) . '" height="' . round($h, 1) . '" rx="2"><title>' . e((string)$k) . ': ' . e((string)$v) . '</title></rect>';
        if ($n <= 14 || $i % (int)ceil($n / 10) === 0) $svg .= '<text x="' . round($x + $bw / 2, 1) . '" y="' . ($alto + 16) . '" text-anchor="middle">' . e((string)$k) . '</text>';
        $i++;
    }
    return $svg . '</svg>';
}

/* Filtros de la lista de pedidos (se usan en la lista y al exportar) */
function filtros_pedidos(): array {
    $w = []; $a = [];
    $estado = $_GET['estado'] ?? '';
    if (isset(estados()[$estado])) { $w[] = 'estado = ?'; $a[] = $estado; }
    $campo = ($_GET['por'] ?? '') === 'entrega' ? 'fecha_entrega' : 'DATE(creado)';
    foreach (['desde' => '>=', 'hasta' => '<='] as $k => $op) {
        $v = $_GET[$k] ?? '';
        if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $w[] = "$campo $op ?"; $a[] = $v; }
    }
    $q = ltrim(trim((string)($_GET['q'] ?? '')), '#');
    if ($q !== '') {
        $w[] = '(codigo LIKE ? OR envia_nombre LIKE ? OR recibe_nombre LIKE ? OR envia_tel LIKE ? OR recibe_tel LIKE ? OR direccion LIKE ? OR items LIKE ?)';
        $l = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        array_push($a, $l, $l, $l, $l, $l, $l, $l);
    }
    return [$w ? 'WHERE ' . implode(' AND ', $w) : '', $a];
}

