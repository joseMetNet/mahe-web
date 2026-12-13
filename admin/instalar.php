<?php
/* Crea el primer usuario del panel. Se desactiva solo cuando ya existe uno. */
declare(strict_types=1);
require __DIR__ . '/../privado/lib/admin.php';
sesion_iniciar();
$hay = (int)db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
if ($hay) { header('Location: login.php'); exit; }
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $frase = (string)($_POST['frase'] ?? ''); $u = trim((string)($_POST['usuario'] ?? '')); $c = (string)($_POST['clave'] ?? ''); $c2 = (string)($_POST['clave2'] ?? '');
    $cfgFrase = (string)(mahe_config()['clave_instalacion'] ?? '');
    if (!csrf_ok()) $err = 'La sesión expiró. Intente de nuevo.';
    elseif (!limite_ok('instalar', 8, 900)) $err = 'Demasiados intentos. Espere 15 minutos.';
    elseif ($cfgFrase === '' || str_starts_with($cfgFrase, 'CAMBIE') || !hash_equals($cfgFrase, $frase)) { limite_registrar('instalar'); $err = 'La clave de instalación no coincide con la del archivo de configuración.'; }
    elseif (!preg_match('/^[a-zA-Z0-9._-]{3,60}$/', $u)) $err = 'El usuario debe tener entre 3 y 60 letras, números, punto o guion.';
    elseif (mb_strlen($c) < 10) $err = 'La contraseña debe tener al menos 10 caracteres.';
    elseif ($c !== $c2) $err = 'Las contraseñas no coinciden.';
    else {
        db()->prepare('INSERT INTO usuarios (usuario, clave_hash, creado) VALUES (?, ?, ?)')->execute([$u, password_hash($c, PASSWORD_DEFAULT), ahora()]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)db()->lastInsertId();
        header('Location: index.php'); exit;
    }
}
cabecera('Instalación');
?>
<section class="caja login">
  <h1>Crear el usuario administrador</h1>
  <p class="sub">Este paso se hace una sola vez. Escriba la clave de instalación que puso en <code>mahe-config.php</code>.</p>
  <?= $err ? aviso($err, 'error') : '' ?>
  <form method="post" class="form">
    <?= csrf_campo() ?>
    <label>Clave de instalación<input type="password" name="frase" required autocomplete="off"></label>
    <label>Usuario<input type="text" name="usuario" required autocomplete="username" value="<?= e($_POST['usuario'] ?? 'mahe') ?>"></label>
    <label>Contraseña (mínimo 10 caracteres)<input type="password" name="clave" required minlength="10" autocomplete="new-password"></label>
    <label>Repetir contraseña<input type="password" name="clave2" required minlength="10" autocomplete="new-password"></label>
    <button type="submit" class="btn">Crear usuario</button>
  </form>
</section>
<?php pie();
