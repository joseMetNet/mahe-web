<?php
/* MAHE — envío de correo por SMTP autenticado (sin librerías externas) */
declare(strict_types=1);

final class SmtpMahe {
    private $s;
    private string $log = '';

    public function __construct(private array $c) {}

    private function leer(): string {
        $r = '';
        while (($l = fgets($this->s, 515)) !== false) {
            $r .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') break;
        }
        $this->log .= 'S: ' . $r;
        return $r;
    }
    private function cmd(string $c, array $ok): string {
        fwrite($this->s, $c . "\r\n");
        $this->log .= 'C: ' . (str_starts_with($c, 'AUTH') || $this->ocultar ? '***' : $c) . "\n";
        $this->ocultar = false;
        $r = $this->leer();
        if (!in_array((int)substr($r, 0, 3), $ok, true)) throw new RuntimeException('SMTP respondió: ' . trim($r));
        return $r;
    }
    private bool $ocultar = false;

    public function enviar(array $para, string $asunto, string $html, string $texto): void {
        $c = $this->c;
        $host = $c['host']; $puerto = (int)$c['puerto'];
        $seg = $c['seguridad'] ?? 'ssl';   // 'ssl', 'tls' o 'ninguna' (solo pruebas locales)
        $ssl = $seg === 'ssl';
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $this->s = @stream_socket_client(($ssl ? 'ssl://' : 'tcp://') . $host . ':' . $puerto, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->s) throw new RuntimeException("No se pudo conectar a $host:$puerto ($errstr)");
        stream_set_timeout($this->s, 20);
        $this->leer();
        $yo = parse_url(mahe_config()['sitio'] ?? 'https://localhost', PHP_URL_HOST) ?: 'localhost';
        $this->cmd('EHLO ' . $yo, [250]);
        if ($seg === 'tls') {
            $this->cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($this->s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT))
                throw new RuntimeException('No se pudo iniciar TLS');
            $this->cmd('EHLO ' . $yo, [250]);
        }
        $this->cmd('AUTH LOGIN', [334]);
        $this->ocultar = true; $this->cmd(base64_encode($c['usuario']), [334]);
        $this->ocultar = true; $this->cmd(base64_encode($c['clave']), [235]);
        $this->cmd('MAIL FROM:<' . $c['usuario'] . '>', [250]);
        foreach ($para as $p) $this->cmd('RCPT TO:<' . $p . '>', [250, 251]);
        $this->cmd('DATA', [354]);

        $limite = '=_mahe_' . bin2hex(random_bytes(8));
        $enc = fn(string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
        $cab = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . $enc($c['de_nombre'] ?? 'MAHE') . ' <' . $c['usuario'] . '>',
            'To: ' . implode(', ', $para),
            'Subject: ' . $enc($asunto),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $yo . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $limite . '"',
        ];
        $cuerpo = "--$limite\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($texto))
            . "--$limite\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html)) . "--$limite--\r\n";
        fwrite($this->s, implode("\r\n", $cab) . "\r\n\r\n" . $cuerpo . "\r\n.\r\n");
        $r = $this->leer();
        if ((int)substr($r, 0, 3) !== 250) throw new RuntimeException('El servidor no aceptó el mensaje: ' . trim($r));
        $this->cmd('QUIT', [221]);
        fclose($this->s);
    }
    public function log(): string { return $this->log; }
}

/* Correo de aviso de un pedido nuevo */
function enviar_aviso_pedido(array $p): bool {
    $cfg = mahe_config();
    $c = $cfg['correo'] ?? [];
    if (empty($c['activo']) || empty($c['para'])) return false;
    $items = json_decode($p['items'], true) ?: [];
    $tienda = $p['zona'] === 'tienda';
    $filas = '';
    $txtItems = '';
    foreach ($items as $it) {
        $precio = $it['precio'] ? cop($it['precio'] * $it['cantidad']) : 'Precio a consultar';
        $filas .= '<tr><td style="padding:6px 0">' . (int)$it['cantidad'] . ' × ' . e($it['nombre']) . '</td><td style="padding:6px 0;text-align:right">' . $precio . '</td></tr>';
        $txtItems .= '• ' . $it['cantidad'] . ' × ' . $it['nombre'] . ' — ' . $precio . "\n";
    }
    $fecha = $p['fecha_entrega'] ? date('d/m/Y', strtotime($p['fecha_entrega'])) : 'por definir';
    $datos = [
        'Entrega' => $tienda ? 'Recoger en tienda' : 'Domicilio en ' . $p['zona'] . ' (' . cop($p['costo_envio']) . ')',
        $tienda ? 'Fecha de recogida' : 'Fecha de entrega' => $fecha,
    ];
    if (!$tienda) $datos += [
        'Recibe' => $p['recibe_nombre'], 'Teléfono de quien recibe' => $p['recibe_tel'],
        'Dirección' => $p['direccion'], 'Sector' => $p['sector'], 'Indicaciones' => $p['indicaciones'] ?: 'Ninguna',
    ];
    $datos += [
        'Envía' => $p['envia_nombre'], 'Teléfono de quien envía' => $p['envia_tel'],
        'Mensaje y firma de la tarjeta' => $p['mensaje'] ?: 'Sin mensaje',
        'Envío anónimo' => $p['anonimo'] ? 'SÍ: la tarjeta NO lleva el nombre de quien envía' : 'No',
    ];
    $filasDatos = ''; $txtDatos = '';
    foreach ($datos as $k => $v) {
        $filasDatos .= '<tr><td style="padding:6px 12px 6px 0;color:#5d5751;vertical-align:top;white-space:nowrap">' . e($k) . '</td><td style="padding:6px 0">' . nl2br(e((string)$v)) . '</td></tr>';
        $txtDatos .= $k . ': ' . $v . "\n";
    }
    $url = rtrim($cfg['sitio'] ?? '', '/') . '/admin/pedido.php?id=' . (int)$p['id'];
    $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;color:#302D2B">'
        . '<div style="background:#2A6549;color:#fff;padding:18px 22px;border-radius:10px 10px 0 0"><div style="font-size:13px;letter-spacing:.12em">NUEVO PEDIDO DESDE LA WEB</div>'
        . '<div style="font-size:24px;font-weight:bold;margin-top:4px">#' . e($p['codigo']) . ' · ' . cop($p['total']) . '</div></div>'
        . '<div style="border:1px solid #d9d1c3;border-top:0;padding:18px 22px;border-radius:0 0 10px 10px">'
        . '<table style="width:100%;border-collapse:collapse;font-size:15px">' . $filas
        . '<tr><td style="padding:6px 0;border-top:1px solid #d9d1c3">Subtotal</td><td style="padding:6px 0;border-top:1px solid #d9d1c3;text-align:right">' . cop($p['subtotal']) . ($p['precio_pendiente'] ? ' + a consultar' : '') . '</td></tr>'
        . '<tr><td style="padding:6px 0">Entrega</td><td style="padding:6px 0;text-align:right">' . ($p['costo_envio'] ? cop($p['costo_envio']) : 'Sin costo') . '</td></tr>'
        . '<tr><td style="padding:6px 0;font-weight:bold">Total estimado</td><td style="padding:6px 0;text-align:right;font-weight:bold">' . cop($p['total']) . '</td></tr></table>'
        . '<table style="width:100%;border-collapse:collapse;font-size:14px;margin-top:16px">' . $filasDatos . '</table>'
        . '<p style="margin:20px 0 0"><a href="' . e($url) . '" style="background:#2A6549;color:#fff;padding:12px 18px;border-radius:999px;text-decoration:none;display:inline-block">Ver en el panel</a></p>'
        . '<p style="font-size:12px;color:#5d5751;margin-top:16px">El cliente también debe enviar este pedido por WhatsApp con el código #' . e($p['codigo']) . '. Si no llega el mensaje, puede contactarlo al ' . e($p['envia_tel']) . '.</p>'
        . '</div></div>';
    $texto = "Nuevo pedido desde la web #{$p['codigo']}\n\n$txtItems\nSubtotal: " . cop($p['subtotal']) . "\nEntrega: " . cop($p['costo_envio']) . "\nTotal estimado: " . cop($p['total']) . "\n\n$txtDatos\nVer en el panel: $url\n";
    try {
        (new SmtpMahe($c))->enviar((array)$c['para'], 'Nuevo pedido web #' . $p['codigo'] . ' · ' . cop($p['total']), $html, $texto);
        return true;
    } catch (Throwable $ex) {
        registrar_error('Correo de pedido ' . $p['codigo'] . ': ' . $ex->getMessage());
        return false;
    }
}
