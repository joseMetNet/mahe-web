<?php
/* MAHE — registra un pedido armado en la web y avisa por correo.
   Lo llama js/app.js justo antes de abrir WhatsApp. */
declare(strict_types=1);
require __DIR__ . '/../privado/lib/bootstrap.php';
require __DIR__ . '/../privado/lib/correo.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

function responder(int $codigo, array $datos): never {
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') responder(405, ['ok' => false, 'error' => 'Método no permitido']);

// Solo desde el propio sitio
$origen = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origen !== '') {
    $o = parse_url($origen);
    $hostOrigen = strtolower(($o['host'] ?? '') . (isset($o['port']) ? ':' . $o['port'] : ''));
    if ($hostOrigen !== strtolower($_SERVER['HTTP_HOST'] ?? '')) responder(403, ['ok' => false, 'error' => 'Origen no permitido']);
}

$crudo = file_get_contents('php://input', false, null, 0, 20000);
$d = json_decode((string)$crudo, true);
if (!is_array($d)) responder(400, ['ok' => false, 'error' => 'Datos no válidos']);

// Trampa para robots: campo oculto que una persona nunca llena
if (!empty($d['web'])) responder(200, ['ok' => true, 'codigo' => 'M000000']);

try {
    if (!limite_ok('pedido', 12, 3600)) responder(429, ['ok' => false, 'error' => 'Demasiados pedidos seguidos. Intenta más tarde.']);
} catch (Throwable $ex) {
    registrar_error('BD: ' . $ex->getMessage());
    responder(503, ['ok' => false, 'error' => 'Servicio no disponible']);
}

$txt = function (string $k, int $max, bool $req = false) use ($d): ?string {
    $v = isset($d[$k]) && is_scalar($d[$k]) ? trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$d[$k])) : '';
    $v = mb_substr($v, 0, $max);
    if ($req && $v === '') throw new InvalidArgumentException("Falta el campo $k");
    return $v === '' ? null : $v;
};

try {
    if (empty($d['acepto'])) throw new InvalidArgumentException('Falta la autorización de tratamiento de datos');
    $zonas = zonas();
    $zona = (string)($d['zona'] ?? '');
    if (!array_key_exists($zona, $zonas)) throw new InvalidArgumentException('Zona no válida');
    $tienda = $zona === 'tienda';

    // Productos: el precio se toma del catálogo, no de lo que envía el navegador
    $cat = catalogo();
    $items = []; $sub = 0; $pend = false;
    foreach ((array)($d['items'] ?? []) as $id => $cant) {
        $id = (string)$id; $cant = (int)$cant;
        if (!isset($cat[$id]) || $cant < 1 || $cant > 50) continue;
        $precio = (int)($cat[$id]['p'] ?? 0);
        $items[] = ['id' => $id, 'nombre' => (string)$cat[$id]['n'], 'precio' => $precio, 'cantidad' => $cant];
        if ($precio) $sub += $precio * $cant; else $pend = true;
        if (count($items) >= 40) break;
    }
    if (!$items) throw new InvalidArgumentException('El pedido no tiene productos');

    $fecha = $txt('fecha', 10, true);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !checkdate((int)substr($fecha, 5, 2), (int)substr($fecha, 8, 2), (int)substr($fecha, 0, 4)))
        throw new InvalidArgumentException('Fecha no válida');

    $codigo = strtoupper((string)($d['codigo'] ?? ''));
    if (!preg_match('/^M[0-9A-Z]{6}$/', $codigo)) $codigo = 'M' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));

    $p = [
        'codigo' => $codigo, 'creado' => ahora(), 'estado' => 'nuevo', 'zona' => $zona,
        'costo_envio' => $zonas[$zona], 'subtotal' => $sub, 'total' => $sub + $zonas[$zona], 'precio_pendiente' => $pend ? 1 : 0,
        'fecha_entrega' => $fecha,
        'recibe_nombre' => $tienda ? null : $txt('recibe_nombre', 120, true),
        'recibe_tel' => $tienda ? null : $txt('recibe_tel', 40, true),
        'direccion' => $tienda ? null : $txt('direccion', 200, true),
        'sector' => $tienda ? null : $txt('sector', 120, true),
        'indicaciones' => $tienda ? null : $txt('indicaciones', 500),
        'envia_nombre' => $txt('envia_nombre', 120, true),
        'envia_tel' => $txt('envia_tel', 40, true),
        'mensaje' => $txt('mensaje', 1000),
        'anonimo' => !empty($d['anonimo']) ? 1 : 0,
        'items' => json_encode($items, JSON_UNESCAPED_UNICODE),
        'ip_hash' => ip_hash(),
    ];
} catch (InvalidArgumentException $ex) {
    responder(422, ['ok' => false, 'error' => $ex->getMessage()]);
}

try {
    // Mismo código ya registrado (doble clic): no se duplica
    $st = db()->prepare('SELECT id FROM pedidos WHERE codigo = ?');
    $st->execute([$p['codigo']]);
    if ($st->fetchColumn()) responder(200, ['ok' => true, 'codigo' => $p['codigo'], 'repetido' => true]);

    $cols = array_keys($p);
    db()->prepare('INSERT INTO pedidos (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
        ->execute(array_values($p));
    $p['id'] = (int)db()->lastInsertId();
    limite_registrar('pedido');
} catch (Throwable $ex) {
    registrar_error('Guardar pedido: ' . $ex->getMessage());
    responder(503, ['ok' => false, 'error' => 'No se pudo guardar el pedido']);
}

// Responder primero y enviar el correo después, para no demorar al cliente
ignore_user_abort(true);
$respuesta = json_encode(['ok' => true, 'codigo' => $p['codigo']], JSON_UNESCAPED_UNICODE);
header('Content-Length: ' . strlen($respuesta));
header('Connection: close');
echo $respuesta;
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); else { @ob_end_flush(); flush(); }
enviar_aviso_pedido($p);
