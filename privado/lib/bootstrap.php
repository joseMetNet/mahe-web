<?php
/* MAHE — arranque común: configuración, base de datos y utilidades */
declare(strict_types=1);

if (!defined('MAHE')) define('MAHE', true);

function mahe_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $candidatos = array_filter([
        getenv('MAHE_CONFIG') ?: null,
        dirname(__DIR__, 3) . '/mahe-config.php',   // /home/USUARIO/mahe-config.php (recomendado)
        dirname(__DIR__) . '/config.php',            // public_html/privado/config.php (protegido por .htaccess)
    ]);
    foreach ($candidatos as $ruta) {
        if (is_file($ruta)) { $cfg = require $ruta; break; }
    }
    if (!is_array($cfg)) {
        http_response_code(500);
        exit('Falta el archivo de configuración mahe-config.php. Revise la guía de instalación.');
    }
    date_default_timezone_set($cfg['zona_horaria'] ?? 'America/Bogota');
    return $cfg;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = mahe_config()['db'];
    $pdo = new PDO(
        'mysql:host=' . $c['host'] . ';dbname=' . $c['nombre'] . ';charset=utf8mb4',
        $c['usuario'], $c['clave'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
    mahe_migrar($pdo);
    return $pdo;
}

/* Crea las tablas si no existen (no hace falta importar nada en phpMyAdmin) */
function mahe_migrar(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS pedidos (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        codigo VARCHAR(16) NOT NULL UNIQUE,
        creado DATETIME NOT NULL,
        actualizado DATETIME NULL,
        estado VARCHAR(12) NOT NULL DEFAULT 'nuevo',
        zona VARCHAR(40) NOT NULL,
        costo_envio INT UNSIGNED NOT NULL DEFAULT 0,
        subtotal INT UNSIGNED NOT NULL DEFAULT 0,
        total INT UNSIGNED NOT NULL DEFAULT 0,
        precio_pendiente TINYINT(1) NOT NULL DEFAULT 0,
        fecha_entrega DATE NULL,
        recibe_nombre VARCHAR(120) NULL,
        recibe_tel VARCHAR(40) NULL,
        direccion VARCHAR(200) NULL,
        sector VARCHAR(120) NULL,
        indicaciones VARCHAR(500) NULL,
        envia_nombre VARCHAR(120) NOT NULL,
        envia_tel VARCHAR(40) NOT NULL,
        mensaje VARCHAR(1000) NULL,
        anonimo TINYINT(1) NOT NULL DEFAULT 0,
        items TEXT NOT NULL,
        nota_interna VARCHAR(1000) NULL,
        ip_hash CHAR(64) NULL,
        INDEX (creado), INDEX (estado), INDEX (fecha_entrega)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS usuarios (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        usuario VARCHAR(60) NOT NULL UNIQUE,
        clave_hash VARCHAR(255) NOT NULL,
        creado DATETIME NOT NULL,
        ultimo_acceso DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS intentos (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tipo VARCHAR(20) NOT NULL,
        clave CHAR(64) NOT NULL,
        creado DATETIME NOT NULL,
        INDEX (tipo, clave, creado)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS productos (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(80) NOT NULL UNIQUE,
        nombre VARCHAR(120) NOT NULL,
        precio INT UNSIGNED NOT NULL DEFAULT 0,
        descripcion VARCHAR(300) NOT NULL DEFAULT '',
        coleccion VARCHAR(60) NOT NULL,
        imagen VARCHAR(160) NOT NULL DEFAULT '',
        galeria TEXT NULL,
        referencia TINYINT(1) NOT NULL DEFAULT 0,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        orden INT NOT NULL DEFAULT 0,
        creado DATETIME NOT NULL,
        actualizado DATETIME NULL,
        INDEX (activo, orden)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!$pdo->query("SHOW COLUMNS FROM productos LIKE 'galeria'")->fetch()) $pdo->exec('ALTER TABLE productos ADD COLUMN galeria TEXT NULL AFTER imagen');
    $pdo->exec("CREATE TABLE IF NOT EXISTS ajustes (
        clave VARCHAR(60) PRIMARY KEY,
        valor TEXT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cache (
        clave VARCHAR(120) PRIMARY KEY,
        valor MEDIUMTEXT NOT NULL,
        expira DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/* ---------- utilidades ---------- */
function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function cop(int|float $v): string { return '$' . number_format((float)$v, 0, ',', '.'); }
function ahora(): string { return date('Y-m-d H:i:s'); }
function ip_hash(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return hash('sha256', $ip . '|' . (mahe_config()['clave_instalacion'] ?? 'mahe'));
}

/* Límite de intentos: true si aún se permite */
function limite_ok(string $tipo, int $max, int $segundos): bool {
    $st = db()->prepare('SELECT COUNT(*) FROM intentos WHERE tipo = ? AND clave = ? AND creado > ?');
    $st->execute([$tipo, ip_hash(), date('Y-m-d H:i:s', time() - $segundos)]);
    return (int)$st->fetchColumn() < $max;
}
function limite_registrar(string $tipo): void {
    db()->prepare('INSERT INTO intentos (tipo, clave, creado) VALUES (?, ?, ?)')->execute([$tipo, ip_hash(), ahora()]);
    if (random_int(1, 50) === 1) db()->exec("DELETE FROM intentos WHERE creado < NOW() - INTERVAL 2 DAY");
}

/* Caché simple en la base de datos */
function cache_get(string $clave): mixed {
    $st = db()->prepare('SELECT valor FROM cache WHERE clave = ? AND expira > ?');
    $st->execute([$clave, ahora()]);
    $v = $st->fetchColumn();
    return $v === false ? null : json_decode($v, true);
}
function cache_set(string $clave, mixed $valor, int $segundos): void {
    db()->prepare('REPLACE INTO cache (clave, valor, expira) VALUES (?, ?, ?)')
        ->execute([$clave, json_encode($valor, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s', time() + $segundos)]);
}

/* Catálogo: sale de la tabla productos (panel). Si la base aún no tiene productos, de js/productos.js */
function catalogo(): array {
    static $p = null;
    if ($p !== null) return $p;
    try {
        require_once __DIR__ . '/catalogo.php';
        $p = [];
        foreach (productos_lista(true) as $r) $p[$r['slug']] = ['n' => $r['nombre'], 'p' => (int)$r['precio'], 'img' => $r['imagen'] . '.jpg'];
        if ($p) return catalogo_con_tamanos($p);
    } catch (Throwable $e) { registrar_error('catalogo: ' . $e->getMessage()); }
    $txt = (string)@file_get_contents(dirname(__DIR__, 2) . '/js/productos.js');
    $ini = strpos($txt, '{'); $fin = strrpos($txt, '}');
    $p = ($ini !== false && $fin !== false) ? (json_decode(substr($txt, $ini, $fin - $ini + 1), true) ?: []) : [];
    return catalogo_con_tamanos($p);
}

/* Tamaños (cantidad de rosas) definidos en js/productos.js: cada uno es un ítem «slug~n» con su precio */
function tamanos(): array {
    static $t = null;
    if ($t !== null) return $t;
    $txt = (string)@file_get_contents(dirname(__DIR__, 2) . '/js/productos.js');
    $ini = strpos($txt, '{'); $fin = strrpos($txt, '}');
    $js = ($ini !== false && $fin !== false) ? (json_decode(substr($txt, $ini, $fin - $ini + 1), true) ?: []) : [];
    $t = [];
    foreach ($js as $id => $x) if (!empty($x['v']) && is_array($x['v'])) $t[$id] = ['v' => $x['v'], 'd' => (int)($x['d'] ?? 0)];
    return $t;
}
function catalogo_con_tamanos(array $p): array {
    foreach (tamanos() as $id => $t) {
        if (!isset($p[$id])) continue;
        foreach ($t['v'] as $k => $o) $p[$id . '~' . $k] = ['n' => $p[$id]['n'] . ' (' . $o['t'] . ')', 'p' => (int)$o['p'], 'img' => $p[$id]['img']];
    }
    return $p;
}

/* Zonas de entrega y su costo (deben coincidir con index.html) */
function zonas(): array {
    return ['Manizales' => 10000, 'Villamaría' => 10000, 'Neira' => 120000, 'Chinchiná' => 120000, 'tienda' => 0];
}

function estados(): array {
    return ['nuevo' => 'Nuevo', 'confirmado' => 'Confirmado', 'entregado' => 'Entregado', 'cancelado' => 'Cancelado'];
}

function registrar_error(string $msg): void {
    @error_log('[MAHE] ' . $msg);
}
