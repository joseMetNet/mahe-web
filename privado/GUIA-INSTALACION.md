# MAHE Floristería — Instalación en BanaHosting (sitio + panel administrador)

Tiempo estimado: 30 a 45 minutos. Todo se hace desde **cPanel**.

El zip trae:

- `public_html/`: la página web y el panel (`/admin`).
- `mahe-config.php`: el archivo de configuración con las claves. **No va dentro de public_html.**
- Esta guía.

---

## 1. Versión de PHP

cPanel → **MultiPHP Manager** (o «Select PHP Version») → elija **PHP 8.1 o superior** (ideal 8.2 / 8.3) para floristeriamahe.com.
Verifique que estén activas las extensiones **pdo_mysql**, **curl**, **openssl**, **mbstring**, **gd** y **exif** (normalmente vienen activas; `gd` es la que procesa las fotos de los productos).
En la pestaña **Options** de «Select PHP Version» suba `upload_max_filesize` a **16M** y `post_max_size` a **32M** (el panel reduce las fotos grandes antes de subirlas, pero así no hay sorpresas).

## 2. Base de datos

cPanel → **Bases de datos MySQL**:

1. Cree una base de datos llamada `mahe` (cPanel le pondrá un prefijo, por ejemplo `pgmscpdh_mahe`).
2. Cree un usuario, por ejemplo `mahe`, con una contraseña larga (use el generador). Queda como `pgmscpdh_mahe`.
3. En «Agregar usuario a la base de datos», una el usuario con la base y marque **TODOS LOS PRIVILEGIOS**.

No hay que importar nada: el panel crea las tablas solo la primera vez.

## 3. Buzón para enviar los avisos

cPanel → **Cuentas de correo electrónico** → Crear `pedidos@floristeriamahe.com` con una contraseña larga.
Este buzón es el que **envía** el aviso; el aviso **llega** a los correos que ponga en `para` (por defecto, Mahefloristeria@gmail.com).

> Si los avisos llegan a spam en Gmail, márquelos como «No es spam» la primera vez. En cPanel → **Email Deliverability**, toque «Repair» si muestra problemas con SPF o DKIM.

## 4. Archivo de configuración

1. Abra `mahe-config.php` (con el Bloc de notas) y complete:
   - `db`: nombre de la base, usuario y contraseña del paso 2 (con el prefijo, ej. `pgmscpdh_mahe`).
   - `correo` → `clave`: la contraseña del buzón del paso 3.
   - `clave_instalacion`: ya trae una frase segura. Guárdela; la necesita en el paso 6.
2. cPanel → **Administrador de archivos** → suba `mahe-config.php` a la **carpeta de inicio** (la que contiene `public_html`, ej. `/home/pgmscpdh/`). **No** lo suba dentro de `public_html`.

## 5. Subir la página

1. Administrador de archivos → `public_html`. Si hay un sitio anterior, comprímalo, descargue la copia y bórrelo (no toque `cgi-bin` ni `.well-known`).
2. Suba el zip, extráigalo y mueva **todo el contenido** de la carpeta `public_html` del zip a su `public_html` (incluido `.htaccess`; active «Mostrar archivos ocultos» en Configuración).
3. Abra https://floristeriamahe.com. Si no aparece el candado: cPanel → **SSL/TLS Status** → «Run AutoSSL».

## 6. Crear el usuario del panel

1. Abra **https://floristeriamahe.com/admin/**. La primera vez lo lleva a «Crear el usuario administrador».
2. Escriba la `clave_instalacion` del archivo de configuración, un usuario (ej. `mahe`) y una contraseña de al menos 10 caracteres.
3. Listo. Desde **Mi cuenta** puede cambiar la contraseña y crear usuarios para otras personas del equipo.

## 7. Prueba completa

1. En la página, agregue un producto a «Mi selección», llene los datos, marque la autorización y toque **Enviar pedido por WhatsApp**.
2. Debe abrirse WhatsApp con el mensaje y el código del pedido (ej. `#M7K2Q9`), llegar un correo «Nuevo pedido web #…» y aparecer el pedido en el panel.
3. Cambie su estado a **Cancelado** para que no cuente en las ventas.
4. En el panel → **Productos**, edite el precio de cualquier producto y recargue la página: el cambio debe verse de inmediato. Vuelva a dejar el precio como estaba.

## 7b. Productos (crear, editar, ocultar y eliminar)

- La primera vez que se abre la página o el panel, los productos de la web se copian solos a la base de datos. Desde ahí, **el catálogo se maneja solo desde el panel**.
- **Nuevo producto**: nombre, precio (0 = «Precio a consultar»), colección (puede crear una nueva), descripción corta y foto. La foto se recorta sola en vertical 4:5 y se guarda en JPG y WebP en `img/productos/`.
- **Tamaños** (opcional): marque «Este producto tiene tamaños» solo en los productos cuyo precio cambia según la cantidad de rosas u otra opción, y escriba cada tamaño con su precio (mínimo dos). El precio general queda inhabilitado y la página muestra por defecto el tamaño más barato. Si no se marca, se cobra el precio general.
- **Más fotos**: cada producto puede tener hasta 8 fotos extra (sin recorte). En la página, al hacer clic en la foto del producto se abre un visor grande y las demás se ven deslizando a la derecha. Para quitar una, marque «Quitar» y guarde.
- **Visible / Oculto**: un clic en la lista. Ideal para productos de temporada (Navidad, Amor y amistad): se ocultan sin perderlos.
- **Flechas ↑ ↓**: cambian el orden dentro de la colección. Las colecciones aparecen en la página en el orden de sus productos.
- **Eliminar**: borra el producto y sus fotos subidas. No se puede deshacer.
- La carpeta `img/productos/` debe poder escribirse (permisos 755, que es lo normal en cPanel).

## 7c. Métricas

En **Métricas** puede ver 7, 30 o 90 días, o elegir un rango con **Desde / Hasta** y tocar **Filtrar**. Si el rango pasa de tres meses, las gráficas se agrupan por mes.

## 8. Métricas de Google Analytics en el panel (opcional, gratis)

Google Analytics ya mide la página. Para que el panel muestre esas cifras:

1. Entre a https://console.cloud.google.com con la misma cuenta de Google de Analytics. Cree un proyecto (ej. «MAHE Panel»).
2. Menú → **APIs y servicios** → **Biblioteca** → busque **Google Analytics Data API** → **Habilitar**.
3. **APIs y servicios** → **Credenciales** → **Crear credenciales** → **Cuenta de servicio** (nombre: `panel-mahe`) → Listo.
4. Abra la cuenta de servicio → pestaña **Claves** → **Agregar clave** → **JSON**. Se descarga un archivo.
5. Renómbrelo `mahe-ga4.json` y súbalo a la **carpeta de inicio** de cPanel (junto a `mahe-config.php`, fuera de `public_html`).
6. Copie el correo de la cuenta de servicio (termina en `iam.gserviceaccount.com`).
7. En Google Analytics → **Administrar** → **Gestión del acceso a la propiedad** → **+** → pegue ese correo con el rol **Lector**.
8. En Analytics → Administrar → **Detalles de la propiedad**, copie el **ID DE LA PROPIEDAD** (solo números, ej. `512345678`; no es el G-…).
9. En `mahe-config.php` complete `ga4` → `property_id` con ese número y en `credenciales` la ruta del JSON (ej. `/home/pgmscpdh/mahe-ga4.json`).

Las cifras se actualizan cada hora. Si algo falla, la pantalla de Métricas muestra el motivo.

Recomendado en GA4: Administrar → **Eventos** → marque `generate_lead` como **evento clave** (aparece después del primer pedido).

---

### Qué guarda el panel

Cada pedido que el cliente **arma y envía** desde la web, con código, fecha, productos, total, datos de entrega y mensaje de la tarjeta.
Si el cliente no termina de enviar el WhatsApp, el pedido igual queda registrado: use los estados (Nuevo, Confirmado, Entregado, Cancelado) para llevar el control.

### Seguridad

- Las claves están fuera de `public_html`. La carpeta `privado/` está bloqueada para la web.
- Contraseñas cifradas, bloqueo tras 5 intentos fallidos durante 15 minutos y cierre de sesión tras 8 horas.
- El precio de cada producto se recalcula en el servidor con la tabla de productos del panel: nadie puede cambiar un precio desde el navegador.
- La carpeta de fotos no ejecuta código y solo acepta imágenes JPG, PNG o WebP, que se vuelven a generar en el servidor.
- Si la base de datos falla, la página sigue funcionando con el catálogo de `index.html`.
- Las zonas de domicilio y su costo están en `index.html` y en `privado/lib/bootstrap.php` (función `zonas`): si cambian, cámbielas en los dos.
