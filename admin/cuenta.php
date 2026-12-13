<?php
/* Panel MAHE — cambiar contraseña y crear usuarios adicionales */
declare(strict_types=1);
require __DIR__ . '/../privado/lib/admin.php';
$u = requiere_login();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) $msg = aviso('La sesión expiró. Intente de nuevo.', 'error');
    elseif (($_POST['accion'] ?? '') === 'clave') {
        $st = db()->prepare('SELECT clave_hash FROM usuarios WHERE id = ?'); $st->execute([$u['id']]);
        $n = (string)($_POST['nueva'] ?? '');
        if (!password_verify((string)($_POST['actual'] ?? ''), (string)$st->fetchColumn())) $msg = aviso('La contraseña actual no es correcta.', 'error');
        elseif (mb_strlen($n) < 10) $msg = aviso('La nueva contraseña debe tener al menos 10 caracteres.', 'error');
        elseif ($n !== ($_POST['nueva2'] ?? '')) $msg = aviso('Las contraseñas no coinciden.', 'error');
        else { db()->prepare('UPDATE usuarios SET clave_hash = ? WHERE id = ?')->execute([password_hash($n, PASSWORD_DEFAULT), $u['id']]); session_regenerate_id(true); $msg = aviso('Contraseña actualizada.'); }
    } elseif (($_POST['accion'] ?? '') === 'usuario') {
        $nu = trim((string)($_POST['usuario'] ?? '')); $c = (string)($_POST['clave'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9._-]{3,60}$/', $nu)) $msg = aviso('El usuario debe tener entre 3 y 60 letras, números, punto o guion.', 'error');
        elseif (mb_strlen($c) < 10) $msg = aviso('La contraseña debe tener al menos 10 caracteres.', 'error');
        else {
            try { db()->prepare('INSERT INTO usuarios (usuario, clave_hash, creado) VALUES (?, ?, ?)')->execute([$nu, password_hash($c, PASSWORD_DEFAULT), ahora()]); $msg = aviso('Usuario «' . $nu . '» creado.'); }
            catch (PDOException $ex) { $msg = aviso('Ese usuario ya existe.', 'error'); }
        }
    } elseif (($_POST['accion'] ?? '') === 'borrar') {
        $bid = (int)($_POST['id'] ?? 0);
        if ($bid === (int)$u['id']) $msg = aviso('No puede eliminar su propio usuario.', 'error');
        else { db()->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$bid]); $msg = aviso('Usuario eliminado.'); }
    }
}
$usuarios = db()->query('SELECT id, usuario, ultimo_acceso FROM usuarios ORDER BY usuario')->fetchAll();
cabecera('Mi cuenta', 'cuenta.php');
?>
<h1>Mi cuenta</h1>
<?= $msg ?>
<div class="det">
  <section class="caja">
    <h2>Cambiar contraseña</h2>
    <form method="post" class="form"><?= csrf_campo() ?><input type="hidden" name="accion" value="clave">
      <input type="text" name="usuario" value="<?= e($u['usuario']) ?>" autocomplete="username" hidden>
      <label>Contraseña actual<input type="password" name="actual" required autocomplete="current-password"></label>
      <label>Nueva contraseña<input type="password" name="nueva" required minlength="10" autocomplete="new-password"></label>
      <label>Repetir nueva contraseña<input type="password" name="nueva2" required minlength="10" autocomplete="new-password"></label>
      <button class="btn" type="submit">Cambiar contraseña</button>
    </form>
  </section>
  <section class="caja">
    <h2>Usuarios del panel</h2>
    <table class="tabla simple">
      <?php foreach ($usuarios as $x): ?>
        <tr><td><?= e($x['usuario']) ?><br><small>Último acceso: <?= $x['ultimo_acceso'] ? date('d/m/Y g:i a', strtotime($x['ultimo_acceso'])) : 'nunca' ?></small></td>
        <td class="num"><?php if ((int)$x['id'] !== (int)$u['id']): ?><form method="post" class="js-confirmar" data-confirmar="¿Eliminar el usuario <?= e($x['usuario']) ?>?"><?= csrf_campo() ?><input type="hidden" name="accion" value="borrar"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><button class="btn-sec" type="submit">Eliminar</button></form><?php else: ?><small>Usted</small><?php endif; ?></td></tr>
      <?php endforeach; ?>
    </table>
    <h2>Agregar usuario</h2>
    <form method="post" class="form"><?= csrf_campo() ?><input type="hidden" name="accion" value="usuario">
      <label>Usuario<input type="text" name="usuario" required autocomplete="off"></label>
      <label>Contraseña (mínimo 10 caracteres)<input type="password" name="clave" required minlength="10" autocomplete="new-password"></label>
      <button class="btn" type="submit">Crear usuario</button>
    </form>
  </section>
</div>
<?php pie();
