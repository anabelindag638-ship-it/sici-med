<?php
/**
 * SICI-MED · perfil.php
 * Datos de la cuenta, cambio de nombre y de contraseña.
 */
session_start();
require_once 'conexion.php';
date_default_timezone_set('America/Cancun');

// Se necesita sesión con correo (se guarda desde el nuevo validar.php)
if (empty($_SESSION['user']) || empty($_SESSION['clinica']) || empty($_SESSION['email'])) {
    header('Location: login.php?error=3');
    exit();
}
$usuario = $_SESSION['user'];
$clinica = $_SESSION['clinica'];
$email   = $_SESSION['email'];

function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }

function volver($tipo, $msg) {
    $_SESSION['flash'] = ['tipo' => $tipo, 'msg' => $msg];
    header('Location: perfil.php');
    exit();
}

/* ---------- Procesar formularios ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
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
$inicial = mb_strtoupper(mb_substr($usuario, 0, 1));

function menu() {
    global $clinica; ?>
    <div class="sb-brand">SICI-MED</div>
    <div class="sb-sub">Control Farmacéutico</div>
    <div class="sb-unidad">
        <span>Unidad activa:</span>
        <strong><?= e($clinica) ?></strong>
    </div>
    <nav aria-label="Menú principal">
        <a class="nv" href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
        <a class="nv" href="entradas.php"><i class="bi bi-box-arrow-in-down"></i> Entrada de lotes</a>
        <span class="nv off"><i class="bi bi-box-arrow-up"></i> Salida de lotes <em>Pronto</em></span>
        <span class="nv off"><i class="bi bi-bell"></i> Alertas <em>Pronto</em></span>
        <span class="nv off"><i class="bi bi-file-earmark-bar-graph"></i> Reportes <em>Pronto</em></span>
        <a class="nv active" href="perfil.php" aria-current="page"><i class="bi bi-person-circle"></i> Mi perfil</a>
    </nav>
    <a class="nv salir" href="logout.php"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</a>
<?php } ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SICI-MED · Mi perfil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        :root { --teal:#1a6b77; --teal-d:#13525c; --verde:#047857; --muted:#5b6678; --borde:#e2e8f0; }
        body { font-family:'Inter',sans-serif; background:#f8fafc; color:#1e293b; min-height:100vh; }
        .layout { display:flex; min-height:100vh; }
        .sidebar { width:250px; flex-shrink:0; background:var(--teal); color:#fff; padding:28px 18px; display:flex; flex-direction:column; position:sticky; top:0; height:100vh; overflow-y:auto; }
        .sb-brand { font-size:1.45rem; font-weight:700; letter-spacing:-.5px; }
        .sb-sub { font-size:.75rem; color:#d6eaed; }
        .sb-unidad { background:rgba(255,255,255,.1); border:1px solid rgba(255,255,255,.15); border-radius:10px; padding:12px; margin:22px 0 18px; font-size:.75rem; }
        .sb-unidad strong { display:block; font-size:.9rem; margin-top:3px; }
        .nv { display:flex; align-items:center; gap:10px; padding:11px 12px; border-radius:9px; color:#fff; text-decoration:none; font-size:.92rem; margin-bottom:5px; }
        .nv:hover, .nv.active { background:var(--teal-d); color:#fff; }
        .nv.active { font-weight:600; }
        .nv.off { opacity:.55; cursor:not-allowed; }
        .nv.off em { margin-left:auto; font-style:normal; font-size:.65rem; border:1px solid rgba(255,255,255,.5); border-radius:20px; padding:1px 8px; }
        .nv.salir { margin-top:auto; color:#fde68a; font-weight:600; }
        .main { flex:1; min-width:0; padding:34px 40px; }
        .topbar { background:var(--teal); color:#fff; padding:12px 16px; align-items:center; justify-content:space-between; }
        .cardx { background:#fff; border:1px solid var(--borde); border-radius:14px; padding:24px; }
        .ti { color:var(--teal); font-weight:700; font-size:1.05rem; }
        .av-lg { width:96px; height:96px; border-radius:50%; background:#cfe8ec; color:var(--teal); display:grid; place-items:center; font-size:2.4rem; font-weight:700; margin:0 auto 14px; }
        .form-label { font-size:.82rem; font-weight:600; margin-bottom:.35rem; }
        .form-control { border:1px solid #94a3b8; border-radius:9px; padding:.7rem .9rem; font-size:.92rem; }
        .form-control:disabled { background:#f1f5f9; border-color:#cbd5e1; }
        .form-control:focus { border-color:var(--teal); box-shadow:0 0 0 .2rem rgba(26,107,119,.15); }
        .btn-sici { background:var(--verde); color:#fff; border:0; border-radius:9px; font-weight:600; font-size:.92rem; padding:.7rem 1.4rem; cursor:pointer; }
        .btn-sici:hover { background:#065f46; color:#fff; }
        .btn-gris { background:#f1f5f9; color:#1e293b; border:1px solid #cbd5e1; border-radius:9px; font-weight:600; font-size:.92rem; padding:.7rem 1.2rem; text-decoration:none; display:block; text-align:center; }
        .btn-gris:hover { background:#e2e8f0; color:#1e293b; }
        @media (max-width: 991.98px) { .sidebar { display:none; } .main { padding:20px 16px; } }
    </style>
</head>
<body>
<div class="topbar d-flex d-lg-none">
    <strong>SICI-MED</strong>
    <button class="btn btn-sm btn-outline-light" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuMovil" aria-label="Abrir menú"><i class="bi bi-list fs-5"></i></button>
</div>
<div class="offcanvas offcanvas-start text-bg-dark" tabindex="-1" id="menuMovil" style="background:var(--teal)!important; width:270px">
    <div class="offcanvas-body d-flex flex-column"><?php menu(); ?></div>
</div>

<div class="layout">
    <aside class="sidebar"><?php menu(); ?></aside>

    <main class="main">
        <div class="mb-4">
            <h1 class="h3 fw-bold mb-1">Mi perfil</h1>
            <p class="text-secondary m-0" style="font-size:.9rem">Consulta tus datos y actualiza tu contraseña.</p>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['tipo'] === 'ok' ? 'success' : 'danger' ?>" role="alert"><?= e($flash['msg']) ?></div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Columna izquierda -->
            <div class="col-lg-4">
                <div class="cardx text-center mb-4">
                    <div class="av-lg"><?= e($inicial) ?></div>
                    <div class="fw-bold fs-5"><?= e($usuario) ?></div>
                    <div class="text-secondary mt-1" style="font-size:.85rem"><?= e($email) ?></div>
                    <div class="mt-3"><span class="badge text-bg-light border"><?= e($clinica) ?></span></div>
                </div>
                <div class="cardx">
                    <span class="ti">Sesión</span>
                    <p class="text-secondary my-2" style="font-size:.85rem">Tu sesión es personal. Ciérrala al terminar, sobre todo en equipos compartidos.</p>
                    <a class="btn-gris" href="logout.php"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</a>
                </div>
            </div>

            <!-- Columna derecha -->
            <div class="col-lg-8">
                <div class="cardx mb-4">
                    <span class="ti">Datos de la cuenta</span>
                    <form method="POST" class="mt-3" novalidate>
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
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
                            <div class="col-md-12">
                                <label class="form-label" for="unidad">Unidad médica (no editable)</label>
                                <input class="form-control" id="unidad" value="<?= e($clinica) ?>" disabled>
                            </div>
                        </div>
                        <div class="text-end mt-3"><button class="btn-sici" type="submit">Guardar cambios</button></div>
                    </form>
                </div>

                <div class="cardx">
                    <span class="ti">Cambiar contraseña</span>
                    <form method="POST" class="mt-3" novalidate autocomplete="off">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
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
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>