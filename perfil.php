<?php
/**
 * SICI-MED · perfil.php
 * Datos de la cuenta, cambio de nombre y de contraseña. Disponible para todos los roles.
 */
require_once 'conexion.php';
require_once 'layout.php';
requiereSesion();
 
$usuario = $_SESSION['user'];
$clinica = $_SESSION['clinica'];
$email   = $_SESSION['email'];
 
function volver($tipo, $msg) {
    $_SESSION['flash'] = ['tipo' => $tipo, 'msg' => $msg];
    header('Location: perfil.php');
    exit();
}
 
/* ---------- Procesar formularios ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValido()) {
        volver('error', 'La página caducó. Intenta de nuevo.');
    }
    $accion = $_POST['accion'] ?? '';
 
    try {
        if ($accion === 'datos') {
            $nuevo = trim($_POST['nombre'] ?? '');
            if (mb_strlen($nuevo) < 2 || mb_strlen($nuevo) > 100) {
                volver('error', 'El nombre debe tener entre 2 y 100 caracteres.');
            }
            $st = $pdo->prepare('UPDATE usuarios SET nombre = :n WHERE email = :e');
            $st->execute([':n' => $nuevo, ':e' => $email]);
            $_SESSION['user'] = $nuevo;
            volver('ok', 'Tus datos se actualizaron.');
        }
 
        if ($accion === 'password') {
            $actual = $_POST['actual'] ?? '';
            $nueva  = $_POST['nueva'] ?? '';
            $conf   = $_POST['confirmar'] ?? '';
 
            $st = $pdo->prepare('SELECT password FROM usuarios WHERE email = :e LIMIT 1');
            $st->execute([':e' => $email]);
            $hash = $st->fetchColumn();
 
            if (!$hash || !password_verify($actual, $hash)) {
                volver('error', 'La contraseña actual no es correcta.');
            }
            if (mb_strlen($nueva) < 8 || !preg_match('/[A-Za-z]/', $nueva) || !preg_match('/\d/', $nueva)) {
                volver('error', 'La nueva contraseña debe tener al menos 8 caracteres, con letras y números.');
            }
            if ($nueva !== $conf) {
                volver('error', 'La confirmación no coincide con la nueva contraseña.');
            }
            if (password_verify($nueva, $hash)) {
                volver('error', 'La nueva contraseña debe ser distinta a la actual.');
            }
            $st = $pdo->prepare('UPDATE usuarios SET password = :p WHERE email = :e');
            $st->execute([':p' => password_hash($nueva, PASSWORD_DEFAULT), ':e' => $email]);
            session_regenerate_id(true);
            volver('ok', 'Tu contraseña se actualizó correctamente.');
        }
    } catch (PDOException $ex) {
        error_log('SICI-MED perfil: ' . $ex->getMessage());
        volver('error', 'No se pudo guardar el cambio. Intenta de nuevo.');
    }
    header('Location: perfil.php');
    exit();
}
 
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
 
layoutInicio('Mi perfil', 'perfil');
encabezado('Mi perfil', 'Consulta tus datos y actualiza tu contraseña.');
?>
 
<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['tipo'] === 'ok' ? 'success' : 'danger' ?>" role="alert"><?= e($flash['msg']) ?></div>
<?php endif; ?>
 
<div class="row g-4">
    <!-- Columna izquierda -->
    <div class="col-lg-4">
        <div class="cardx auto text-center mb-4">
            <div class="av-lg"><?= e(mb_strtoupper(mb_substr($usuario, 0, 1))) ?></div>
            <div class="fw-bold fs-5"><?= e($usuario) ?></div>
            <div class="text-secondary mt-1" style="font-size:.85rem"><?= e($email) ?></div>
            <div class="mt-3 d-flex justify-content-center gap-2 flex-wrap">
                <span class="rol-badge rol-<?= e(rolActual()) ?> m-0"><?= e(ROLES[rolActual()]) ?></span>
                <span class="badge text-bg-light border"><?= e($clinica) ?></span>
            </div>
        </div>
        <div class="cardx auto">
            <span class="ti">Sesión</span>
            <p class="text-secondary my-2" style="font-size:.85rem">Tu sesión es personal. Ciérrala al terminar, sobre todo en equipos compartidos.</p>
            <a class="btn-gris w-100" href="logout.php"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</a>
        </div>
    </div>
 
    <!-- Columna derecha -->
    <div class="col-lg-8">
        <div class="cardx auto mb-4">
            <span class="ti">Datos de la cuenta</span>
            <form method="POST" class="mt-3" novalidate>
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="accion" value="datos">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="nombre">Nombre completo</label>
                        <input class="form-control" id="nombre" name="nombre" maxlength="100" required value="<?= e($usuario) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="correo">Correo (no editable)</label>
                        <input class="form-control" id="correo" value="<?= e($email) ?>" disabled>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="unidad">Unidad médica (no editable)</label>
                        <input class="form-control" id="unidad" value="<?= e($clinica) ?>" disabled>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="rol">Rol (lo asigna un administrador)</label>
                        <input class="form-control" id="rol" value="<?= e(ROLES[rolActual()]) ?>" disabled>
                    </div>
                </div>
                <div class="text-end mt-3"><button class="btn-sici" type="submit">Guardar cambios</button></div>
            </form>
        </div>
 
        <div class="cardx auto">
            <span class="ti">Cambiar contraseña</span>
            <form method="POST" class="mt-3" novalidate autocomplete="off">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="accion" value="password">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="actual">Contraseña actual</label>
                        <input class="form-control" id="actual" name="actual" type="password" autocomplete="current-password" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="nueva">Nueva contraseña</label>
                        <input class="form-control" id="nueva" name="nueva" type="password" autocomplete="new-password" minlength="8" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="confirmar">Confirmar nueva</label>
                        <input class="form-control" id="confirmar" name="confirmar" type="password" autocomplete="new-password" required>
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">
                    <small class="text-secondary">Mínimo 8 caracteres, con letras y números.</small>
                    <button class="btn-sici" type="submit">Actualizar contraseña</button>
                </div>
            </form>
        </div>
    </div>
</div>
 
<?php layoutFin(); ?>
 
