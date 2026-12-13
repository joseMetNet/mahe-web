<?php
/* MAHE — página de inicio con el catálogo que se administra en el panel.
   Si la base de datos falla, se muestra index.html tal cual (nunca queda la página caída). */
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
try {
    require __DIR__ . '/privado/lib/catalogo.php';
    echo pagina_inicio();
} catch (Throwable $e) {
    @error_log('[MAHE] index.php: ' . $e->getMessage());
    readfile(__DIR__ . '/index.html');
}
