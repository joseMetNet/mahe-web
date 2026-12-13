<?php
/* MAHE — catálogo para js/app.js, generado desde la base de datos */
declare(strict_types=1);
header('Content-Type: application/javascript; charset=utf-8');
header('X-Content-Type-Options: nosniff');
try {
    require __DIR__ . '/../privado/lib/catalogo.php';
    $js = productos_js();
    header(isset($_GET['v']) ? 'Cache-Control: public, max-age=31536000, immutable' : 'Cache-Control: no-cache');
    echo $js;
} catch (Throwable $e) {
    @error_log('[MAHE] productos.php: ' . $e->getMessage());
    header('Cache-Control: no-cache');
    readfile(__DIR__ . '/productos.js');
}
