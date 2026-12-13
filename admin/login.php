<?php
declare(strict_types=1);
require __DIR__ . '/../privado/lib/admin.php';
sesion_iniciar();
if (usuario_actual()) { header('Location: index.php'); exit; }
if (!(int)db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn()) { header('Location: instalar.php'); exit; }
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) $err = 'La sesión expiró. Intente de nuevo.';
    elseif (!limite_ok('login', 5, 900)) $err = 'Demasiados intentos fallidos. Espere 15 minutos.';
    else {
        $st = db()->prepare('SELECT id, clave_hash FROM usuarios WHERE usuario = ?');
        $st->execute([trim((string)($_POST['usuario'] ?? ''))]);
        $u = $st->fetch();
        if ($u && password_verify((string)($_POST['clave'] ?? ''), $u['clave_hash'])) {
            if (password_needs_rehash($u['clave_hash'], PASSWORD_DEFAULT))
                db()->prepare('UPDATE usuarios SET clave_hash = ? WHERE id = ?')->execute([password_hash((string)$_POST['clave'], PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            db()->prepare('UPDATE usuarios SET ultimo_acceso = ? WHERE id = ?')->execute([ahora(), $u['id']]);
            header('Location: index.php'); exit;
        }
        limite_registrar('login');
        $err = 'Usuario o contraseña incorrectos.';
    }
}
cabecera('Ingresar');
?>
<section class="caja login">
  <img src="/img/logo-mahe-168.webp" alt="MAHE Floristería" width="120" height="83" class="login-logo">
  <h1>Panel MAHE</h1>
  <?= $err ? aviso($err, 'error') : '' ?>
  <form method="post" class="form">
    <?= csrf_campo() ?>
    <label>Usuario<input type="text" name="usuario" required autocomplete="username" autofocus></label>
    <label>Contraseña<input type="password" name="clave" required autocomplete="current-password"></label>
    <button type="submit" class="btn">Ingresar</button>
  </form>
</section>
<?php pie();
