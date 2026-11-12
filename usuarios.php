<?php
/**
 * SICI-MED · usuarios.php
 * Gestión de usuarios. Solo administrador (permiso "gestionar_usuarios").
 * Crear usuarios, cambiar rol y unidad, activar/desactivar y restablecer contraseña.
 */
require_once 'conexion.php';
require_once 'layout.php';
requierePermiso('gestionar_usuarios');

$yo = $_SESSION['email'];

function volver($tipo, $msg) {
    $_SESSION['flash'] = ['tipo' => $tipo, 'msg' => $msg];
    header('Location: usuarios.php');
    exit();
}

function passwordValida($p) {
    return mb_strlen($p) >= 8 && preg_match('/[A-Za-z]/', $p) && preg_match('/\d/', $p);
}

/* ---------- Acciones ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValido()) {
        volver('error', 'La página caducó. Intenta de nuevo.');
    }
    $accion = $_POST['accion'] ?? '';

    try {
        if ($accion === 'crear') {
            $nombre = trim($_POST['nombre'] ?? '');
            $correo = strtolower(trim($_POST['email'] ?? ''));
            $pass   = $_POST['password'] ?? '';
            $rol    = $_POST['rol'] ?? '';
            $unid   = $_POST['unidad'] ?? '';

            if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 100)        volver('error', 'El nombre debe tener entre 2 y 100 caracteres.');
            if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 120) volver('error', 'El correo no es válido.');
            if (!passwordValida($pass))                                    volver('error', 'La contraseña temporal debe tener al menos 8 caracteres, con letras y números.');
            if (!array_key_exists($rol, ROLES))                            volver('error', 'Elige un rol válido.');
            if (!in_array($unid, UNIDADES, true))                          volver('error', 'Elige una unidad válida.');

            $st = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE email = :e');
            $st->execute([':e' => $correo]);
            if ((int) $st->fetchColumn() > 0) volver('error', 'Ya existe un usuario con ese correo.');

            $st = $pdo->prepare('INSERT INTO usuarios (nombre, email, password, clinica, rol, activo, debe_cambiar) VALUES (:n, :e, :p, :c, :r, 1, 1)');
            $st->execute([':n' => $nombre, ':e' => $correo, ':p' => password_hash($pass, PASSWORD_DEFAULT), ':c' => $unid, ':r' => $rol]);
            volver('ok', "Usuario $correo creado como " . ROLES[$rol] . '. Entrégale su contraseña temporal: el sistema le pedirá cambiarla en su primer acceso.');
        }

        if ($accion === 'editar') {
            $correo = $_POST['email'] ?? '';
            $rol    = $_POST['rol'] ?? '';
            $unid   = $_POST['unidad'] ?? '';
            $activo = isset($_POST['activo']) ? 1 : 0;
            $nueva  = $_POST['nueva'] ?? '';
            $desbloquear = isset($_POST['desbloquear']);

            if (!array_key_exists($rol, ROLES))     volver('error', 'Elige un rol válido.');
            if (!in_array($unid, UNIDADES, true))   volver('error', 'Elige una unidad válida.');
            if ($nueva !== '' && !passwordValida($nueva)) volver('error', 'La nueva contraseña debe tener al menos 8 caracteres, con letras y números.');

            $st = $pdo->prepare('SELECT rol, activo FROM usuarios WHERE email = :e LIMIT 1');
            $st->execute([':e' => $correo]);
            $actual = $st->fetch(PDO::FETCH_ASSOC);
            if (!$actual) volver('error', 'No se encontró ese usuario.');

            // Protecciones para no quedarse sin administradores
            if ($correo === $yo && ($rol !== 'administrador' || !$activo)) {
                volver('error', 'No puedes quitarte tu propio rol de administrador ni desactivar tu cuenta.');
            }
            if ($actual['rol'] === 'administrador' && (int) $actual['activo'] === 1 && ($rol !== 'administrador' || !$activo)) {
                $st = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE rol = 'administrador' AND activo = 1 AND email <> :e");
                $st->execute([':e' => $correo]);
                if ((int) $st->fetchColumn() < 1) volver('error', 'Debe quedar al menos un administrador activo.');
            }

            $st = $pdo->prepare('UPDATE usuarios SET rol = :r, clinica = :c, activo = :a WHERE email = :e');
            $st->execute([':r' => $rol, ':c' => $unid, ':a' => $activo, ':e' => $correo]);
            if ($nueva !== '') {
                // Contraseña restablecida por el admin = temporal: la persona deberá cambiarla al entrar
                $st = $pdo->prepare('UPDATE usuarios SET password = :p, debe_cambiar = :d WHERE email = :e');
                $st->execute([':p' => password_hash($nueva, PASSWORD_DEFAULT), ':d' => ($correo === $yo ? 0 : 1), ':e' => $correo]);
            }
            if ($desbloquear) {
                $st = $pdo->prepare('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE email = :e');
                $st->execute([':e' => $correo]);
            }
            volver('ok', "Se actualizó a $correo" . ($nueva !== '' ? ' (contraseña restablecida)' : '') . ($desbloquear ? ' (cuenta desbloqueada)' : '') . '.');
        }
    } catch (PDOException $ex) {
        error_log('SICI-MED usuarios: ' . $ex->getMessage());
        volver('error', 'No se pudo guardar el cambio. Revisa que ya hayas ejecutado roles.sql en la base de datos.');
    }
    header('Location: usuarios.php');
    exit();
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$usuarios = [];
try {
    $st = $pdo->query('SELECT nombre, email, clinica, rol, activo, ultimo_acceso, bloqueado_hasta FROM usuarios ORDER BY activo DESC, rol, nombre');
    $usuarios = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    error_log('SICI-MED usuarios: ' . $ex->getMessage());
    $flash = ['tipo' => 'error', 'msg' => 'No se pudo leer la lista de usuarios. ¿Ya ejecutaste roles.sql en la base de datos?'];
}

layoutInicio('Usuarios', 'usuarios');
encabezado('Gestión de usuarios', 'Crea cuentas, asigna roles y unidades, y restablece contraseñas.');
?>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['tipo'] === 'ok' ? 'success' : 'danger' ?>" role="alert"><?= e($flash['msg']) ?></div>
<?php endif; ?>

<!-- Qué puede hacer cada rol -->
<div class="row g-3 mb-4">
    <div class="col-md-6"><div class="cardx"><span class="rol-badge rol-administrador">Administrador</span>
        <p class="small text-secondary mb-0">Ve todas las unidades, registra entradas, crea y gestiona usuarios y ve el resumen por unidad.</p></div></div>
    <div class="col-md-6"><div class="cardx"><span class="rol-badge rol-personal">Personal</span>
        <p class="small text-secondary mb-0">Trabaja en su unidad: consulta inventario y alertas, y registra entradas de lotes.</p></div></div>
</div>

<!-- Nuevo usuario -->
<div class="cardx auto mb-4">
    <div class="ti mb-3"><i class="bi bi-person-plus me-1"></i> Nuevo usuario</div>
    <form method="POST" novalidate autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="accion" value="crear">
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label" for="n_nombre">Nombre completo</label>
                <input class="form-control" id="n_nombre" name="nombre" maxlength="100" required></div>
            <div class="col-md-4"><label class="form-label" for="n_email">Correo</label>
                <input class="form-control" id="n_email" name="email" type="email" maxlength="120" required></div>
            <div class="col-md-4"><label class="form-label" for="n_pass">Contraseña temporal</label>
                <input class="form-control" id="n_pass" name="password" type="password" minlength="8" autocomplete="new-password" required></div>
            <div class="col-md-4"><label class="form-label" for="n_rol">Rol</label>
                <select class="form-select" id="n_rol" name="rol" required>
                    <?php foreach (ROLES as $k => $r): ?><option value="<?= e($k) ?>" <?= $k === 'personal' ? 'selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-md-5"><label class="form-label" for="n_unidad">Unidad</label>
                <select class="form-select" id="n_unidad" name="unidad" required>
                    <?php foreach (UNIDADES as $u): ?><option value="<?= e($u) ?>"><?= e($u) ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-md-3 d-flex align-items-end"><button class="btn-sici w-100 justify-content-center" type="submit"><i class="bi bi-check2-circle"></i> Crear usuario</button></div>
        </div>
        <small class="text-secondary d-block mt-2">La contraseña temporal debe tener 8 caracteres o más, con letras y números. La persona puede cambiarla en «Mi perfil».</small>
    </form>
</div>

<!-- Lista -->
<div class="cardx auto">
    <div class="ti mb-2">Usuarios registrados (<?= count($usuarios) ?>)</div>
    <div class="row g-2 mb-3">
        <div class="col-md-8"><input class="form-control" id="filtroUsuarios" placeholder="Buscar por nombre, correo o unidad" aria-label="Buscar usuarios"></div>
        <div class="col-md-4"><select class="form-select" id="filtroRol" aria-label="Filtrar por rol">
            <option value="">Todos los roles</option>
            <?php foreach (ROLES as $k => $r): ?><option value="<?= e($k) ?>"><?= e($r) ?></option><?php endforeach; ?>
        </select></div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover t mb-0" id="tablaUsuarios">
            <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Unidad</th><th>Último acceso</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($usuarios as $u):
                $esYo = ($u['email'] === $yo);
                $bloq = !empty($u['bloqueado_hasta']) && strtotime($u['bloqueado_hasta']) > time();
            ?>
                <tr class="<?= (int) $u['activo'] === 1 ? '' : 'inactivo' ?>" data-rol="<?= e($u['rol']) ?>"
                    data-buscar="<?= e(mb_strtolower($u['nombre'] . ' ' . $u['email'] . ' ' . $u['clinica'])) ?>">
                    <td class="fw-bold"><?= e($u['nombre']) ?><?= $esYo ? ' <span class="badge text-bg-light border">Tú</span>' : '' ?></td>
                    <td><?= e($u['email']) ?></td>
                    <td><span class="rol-badge rol-<?= e($u['rol']) ?> m-0"><?= e(array_key_exists($u['rol'], ROLES) ? ROLES[$u['rol']] : $u['rol']) ?></span></td>
                    <td class="small"><?= e($u['clinica']) ?></td>
                    <td class="small"><?= $u['ultimo_acceso'] ? e(fechaHoraMx($u['ultimo_acceso'])) : '<span class="text-secondary">Nunca</span>' ?></td>
                    <td><?php
                        if ($bloq)                          echo '<span class="b b-y">Bloqueado</span>';
                        elseif ((int) $u['activo'] === 1)   echo '<span class="b b-g">Activo</span>';
                        else                                echo '<span class="b b-r">Desactivado</span>';
                    ?></td>
                    <td class="text-end">
                        <button type="button" class="btn-gris btn-editar" data-bs-toggle="modal" data-bs-target="#modalEditar"
                                data-email="<?= e($u['email']) ?>" data-nombre="<?= e($u['nombre']) ?>" data-rol="<?= e($u['rol']) ?>"
                                data-clinica="<?= e($u['clinica']) ?>" data-activo="<?= (int) $u['activo'] ?>" data-bloqueado="<?= $bloq ? 1 : 0 ?>"><i class="bi bi-pencil"></i> Editar</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Ventana para editar -->
<div class="modal fade" id="modalEditar" tabindex="-1" aria-labelledby="modalTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" novalidate autocomplete="off">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="accion" value="editar">
            <input type="hidden" name="email" id="e_email">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitulo">Editar usuario</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-secondary mb-3" id="e_titulo"></p>
                <label class="form-label" for="e_rol">Rol</label>
                <select class="form-select mb-3" id="e_rol" name="rol">
                    <?php foreach (ROLES as $k => $r): ?><option value="<?= e($k) ?>"><?= e($r) ?></option><?php endforeach; ?>
                </select>
                <label class="form-label" for="e_unidad">Unidad</label>
                <select class="form-select mb-3" id="e_unidad" name="unidad">
                    <?php foreach (UNIDADES as $u): ?><option value="<?= e($u) ?>"><?= e($u) ?></option><?php endforeach; ?>
                </select>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="e_activo" name="activo" value="1">
                    <label class="form-check-label" for="e_activo">Cuenta activa</label>
                </div>
                <div class="form-check mb-3" id="e_bloq_caja" style="display:none">
                    <input class="form-check-input" type="checkbox" id="e_desbloq" name="desbloquear" value="1">
                    <label class="form-check-label" for="e_desbloq">Esta cuenta está bloqueada por intentos fallidos: desbloquearla</label>
                </div>
                <label class="form-label" for="e_nueva">Nueva contraseña (opcional)</label>
                <input class="form-control" id="e_nueva" name="nueva" type="password" autocomplete="new-password" placeholder="Déjalo vacío para no cambiarla">
                <small class="text-secondary">Si la cambias, la persona deberá poner una nueva al iniciar sesión.</small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-gris" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn-sici">Guardar cambios</button>
            </div>
        </form>
    </div>
</div>

<?php
$js = "document.querySelectorAll('.btn-editar').forEach(function (b) {"
    . "b.addEventListener('click', function () {"
    . "document.getElementById('e_email').value = b.dataset.email;"
    . "document.getElementById('e_titulo').textContent = b.dataset.nombre + ' · ' + b.dataset.email;"
    . "document.getElementById('e_rol').value = b.dataset.rol;"
    . "document.getElementById('e_unidad').value = b.dataset.clinica;"
    . "document.getElementById('e_activo').checked = b.dataset.activo === '1';"
    . "document.getElementById('e_nueva').value = '';"
    . "document.getElementById('e_desbloq').checked = false;"
    . "document.getElementById('e_bloq_caja').style.display = b.dataset.bloqueado === '1' ? '' : 'none';"
    . "});});"
    . "(function () {"
    . "var q = document.getElementById('filtroUsuarios'), r = document.getElementById('filtroRol');"
    . "function f() { var t = q.value.toLowerCase(), rol = r.value;"
    . "document.querySelectorAll('#tablaUsuarios tbody tr').forEach(function (tr) {"
    . "var ok = tr.dataset.buscar.indexOf(t) !== -1 && (!rol || tr.dataset.rol === rol);"
    . "tr.style.display = ok ? '' : 'none'; }); }"
    . "q.addEventListener('input', f); r.addEventListener('change', f);"
    . "})();";
layoutFin(false, $js);