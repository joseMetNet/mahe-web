<?php
/* Panel MAHE — exporta los pedidos filtrados a un archivo que abre Excel */
declare(strict_types=1);
require __DIR__ . '/../privado/lib/admin.php';
requiere_login();

[$where, $args] = filtros_pedidos();
$st = db()->prepare("SELECT * FROM pedidos $where ORDER BY creado DESC");
$st->execute($args);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="pedidos-mahe-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // para que Excel reconozca las tildes
$sep = ';';
// Evita que Excel ejecute fórmulas escritas en los campos
$limpio = fn($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $v : $v;
fputcsv($out, ['Código', 'Fecha del pedido', 'Estado', 'Entrega', 'Fecha de entrega', 'Productos', 'Subtotal', 'Domicilio', 'Total', 'Envía', 'Teléfono envía', 'Recibe', 'Teléfono recibe', 'Dirección', 'Sector', 'Indicaciones', 'Mensaje de la tarjeta', 'Anónimo', 'Nota interna'], $sep);
while ($p = $st->fetch()) {
    $its = json_decode($p['items'], true) ?: [];
    fputcsv($out, array_map($limpio, [
        $p['codigo'], $p['creado'], estados()[$p['estado']] ?? $p['estado'],
        $p['zona'] === 'tienda' ? 'Recoger en tienda' : $p['zona'], $p['fecha_entrega'],
        implode(' | ', array_map(fn($i) => $i['cantidad'] . ' x ' . $i['nombre'], $its)),
        $p['subtotal'], $p['costo_envio'], $p['total'],
        $p['envia_nombre'], $p['envia_tel'], $p['recibe_nombre'], $p['recibe_tel'], $p['direccion'], $p['sector'], $p['indicaciones'],
        $p['mensaje'], $p['anonimo'] ? 'Sí' : 'No', $p['nota_interna'],
    ]), $sep);
}
fclose($out);
