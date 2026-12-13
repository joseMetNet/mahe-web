<?php
/*
 * CONFIGURACIÓN DEL PANEL MAHE
 * 1. Copie este archivo FUERA de public_html, en la carpeta de inicio de cPanel,
 *    con el nombre:  mahe-config.php   (ej. /home/USUARIO/mahe-config.php)
 *    Así las claves nunca quedan expuestas en la web.
 * 2. Complete los datos de abajo.
 */
return [
    // Base de datos (cPanel > Bases de datos MySQL)
    'db' => [
        'host'    => 'localhost',
        'nombre'  => 'USUARIO_mahe',
        'usuario' => 'USUARIO_mahe',
        'clave'   => 'CLAVE_DE_LA_BASE_DE_DATOS',
    ],

    // Dirección pública del sitio (sin / al final)
    'sitio' => 'https://floristeriamahe.com',

    // Clave de un solo uso para crear el primer usuario en /admin/instalar.php
    // (escriba una frase larga cualquiera; después de crear el usuario ya no se usa)
    'clave_instalacion' => 'CAMBIE-ESTA-FRASE-LARGA',

    // Correo de aviso de pedidos (cPanel > Cuentas de correo electrónico)
    'correo' => [
        'activo'     => true,
        'host'       => 'mail.floristeriamahe.com',
        'puerto'     => 465,          // 465 = SSL, 587 = STARTTLS
        'seguridad'  => 'ssl',        // 'ssl' o 'tls'
        'usuario'    => 'pedidos@floristeriamahe.com',
        'clave'      => 'CLAVE_DEL_BUZON',
        'de_nombre'  => 'Página web MAHE',
        'para'       => ['Mahefloristeria@gmail.com'],   // uno o varios destinatarios
    ],

    // Google Analytics 4 (opcional: deje 'property_id' vacío para ocultar las métricas)
    'ga4' => [
        'property_id'  => '',   // número de la propiedad, ej. '512345678' (no el G-...)
        'credenciales' => '/home/USUARIO/mahe-ga4.json',   // llave JSON de la cuenta de servicio
    ],

    // Zona horaria del negocio
    'zona_horaria' => 'America/Bogota',
];
