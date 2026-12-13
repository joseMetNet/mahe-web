<?php
/* MAHE — consulta de Google Analytics 4 (Data API) con una cuenta de servicio.
   Sin librerías externas: firma el JWT con OpenSSL y llama la API con cURL. */
declare(strict_types=1);

function ga4_configurado(): bool {
    $g = mahe_config()['ga4'] ?? [];
    return !empty($g['property_id']) && !empty($g['credenciales']);
}

function ga4_http(string $url, string $cuerpo, array $cabeceras): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $cuerpo, CURLOPT_HTTPHEADER => $cabeceras,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8]);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch);
    curl_close($ch);
    if ($r === false) throw new RuntimeException('No se pudo conectar con Google: ' . $err);
    $j = json_decode((string)$r, true);
    if ($code >= 400) throw new RuntimeException('Google respondió ' . $code . ': ' . ($j['error']['message'] ?? $j['error_description'] ?? substr((string)$r, 0, 200)));
    return is_array($j) ? $j : [];
}

function ga4_token(): string {
    $t = cache_get('ga4_token');
    if ($t) return $t;
    $ruta = mahe_config()['ga4']['credenciales'];
    $cred = is_file($ruta) ? json_decode((string)file_get_contents($ruta), true) : null;
    if (empty($cred['client_email']) || empty($cred['private_key'])) throw new RuntimeException('No se encontró la llave JSON de la cuenta de servicio en ' . $ruta);
    $b64 = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $ahora = time();
    $jwt = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode([
        'iss' => $cred['client_email'], 'scope' => 'https://www.googleapis.com/auth/analytics.readonly',
        'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $ahora, 'exp' => $ahora + 3600,
    ]));
    if (!openssl_sign($jwt, $firma, $cred['private_key'], OPENSSL_ALGO_SHA256)) throw new RuntimeException('No se pudo firmar con la llave de la cuenta de servicio');
    $jwt .= '.' . $b64($firma);
    $r = ga4_http('https://oauth2.googleapis.com/token', http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]), ['Content-Type: application/x-www-form-urlencoded']);
    if (empty($r['access_token'])) throw new RuntimeException('Google no entregó el permiso de acceso');
    cache_set('ga4_token', $r['access_token'], 3000);
    return $r['access_token'];
}

function ga4_lote(array $reportes): array {
    $id = preg_replace('/\D/', '', (string)mahe_config()['ga4']['property_id']);
    $r = ga4_http('https://analyticsdata.googleapis.com/v1beta/properties/' . $id . ':batchRunReports',
        json_encode(['requests' => $reportes]), ['Content-Type: application/json', 'Authorization: Bearer ' . ga4_token()]);
    $res = [];
    foreach ($r['reports'] ?? [] as $rep) {
        $filas = [];
        foreach ($rep['rows'] ?? [] as $f) {
            $filas[] = [
                'd' => array_map(fn($x) => $x['value'] ?? '', $f['dimensionValues'] ?? []),
                'm' => array_map(fn($x) => (float)($x['value'] ?? 0), $f['metricValues'] ?? []),
            ];
        }
        $res[] = $filas;
    }
    return $res;
}

/* Todas las cifras del tablero entre dos fechas (Y-m-d, con caché de 1 hora) */
function ga4_tablero(string $desde, string $hasta): array {
    $clave = 'ga4_tablero_' . $desde . '_' . $hasta;
    if ($c = cache_get($clave)) return $c;
    $rango = [['startDate' => $desde, 'endDate' => $hasta]];
    $m = fn(...$n) => array_map(fn($x) => ['name' => $x], $n);
    [$tot, $dia, $canal, $disp, $ev] = ga4_lote([
        ['dateRanges' => $rango, 'metrics' => $m('activeUsers', 'newUsers', 'sessions', 'screenPageViews', 'engagementRate', 'averageSessionDuration')],
        ['dateRanges' => $rango, 'dimensions' => $m('date'), 'metrics' => $m('activeUsers', 'sessions'), 'orderBys' => [['dimension' => ['dimensionName' => 'date']]], 'limit' => 800],
        ['dateRanges' => $rango, 'dimensions' => $m('sessionDefaultChannelGroup'), 'metrics' => $m('sessions'), 'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]], 'limit' => 8],
        ['dateRanges' => $rango, 'dimensions' => $m('deviceCategory'), 'metrics' => $m('activeUsers'), 'orderBys' => [['metric' => ['metricName' => 'activeUsers'], 'desc' => true]]],
        ['dateRanges' => $rango, 'dimensions' => $m('eventName'), 'metrics' => $m('eventCount'),
         'dimensionFilter' => ['filter' => ['fieldName' => 'eventName', 'inListFilter' => ['values' => ['generate_lead', 'add_to_cart', 'contact', 'click_instagram', 'como_llegar']]]]],
    ]);
    [$items, $ciudad, $fuente] = ga4_lote([
        ['dateRanges' => $rango, 'dimensions' => $m('itemName'), 'metrics' => $m('itemsAddedToCart'), 'orderBys' => [['metric' => ['metricName' => 'itemsAddedToCart'], 'desc' => true]], 'limit' => 10],
        ['dateRanges' => $rango, 'dimensions' => $m('city'), 'metrics' => $m('activeUsers'), 'orderBys' => [['metric' => ['metricName' => 'activeUsers'], 'desc' => true]], 'limit' => 8],
        ['dateRanges' => $rango, 'dimensions' => $m('sessionSource'), 'metrics' => $m('sessions'), 'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]], 'limit' => 8],
    ]);
    $t = $tot[0]['m'] ?? [0, 0, 0, 0, 0, 0];
    $eventos = [];
    foreach ($ev as $f) $eventos[$f['d'][0]] = (int)$f['m'][0];
    $porDia = [];
    /* Por día; en rangos de más de tres meses, por mes */
    $porMes = (strtotime($hasta) - strtotime($desde)) / 86400 > 91;
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    foreach ($dia as $f) {
        $d = $f['d'][0];
        $k = $porMes ? $meses[(int)substr($d, 4, 2) - 1] . ' ' . substr($d, 2, 2) : substr($d, 6, 2) . '/' . substr($d, 4, 2);
        $porDia[$k] = ($porDia[$k] ?? 0) + (int)$f['m'][0];
    }
    $lista = fn($filas) => array_map(fn($f) => [$f['d'][0], (int)$f['m'][0]], $filas);
    $res = [
        'usuarios' => (int)$t[0], 'nuevos' => (int)$t[1], 'sesiones' => (int)$t[2], 'vistas' => (int)$t[3],
        'interaccion' => round($t[4] * 100), 'duracion' => (int)$t[5],
        'eventos' => $eventos, 'por_dia' => $porDia,
        'canales' => $lista($canal), 'dispositivos' => $lista($disp), 'productos' => $lista($items),
        'ciudades' => $lista($ciudad), 'fuentes' => $lista($fuente),
        'actualizado' => ahora(),
    ];
    cache_set($clave, $res, 3600);
    return $res;
}
