<?php
/**
 * SICI-MED · entradas.php
 * Formulario de entrada de lotes. Envía a guardar_lote.php.
 */
session_start();
require_once 'conexion.php';
date_default_timezone_set('America/Cancun');
 
if (empty($_SESSION['user']) || empty($_SESSION['clinica'])) {
    header('Location: login.php');
    exit();
}
$usuario = $_SESSION['user'];
$clinica = $_SESSION['clinica'];
 
function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
 
// Token anti-CSRF para el formulario
if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
 
// Mensaje de guardar_lote.php (éxito o error) y datos que el usuario había escrito
$flash = $_SESSION['flash'] ?? null;
$old   = $_SESSION['old'] ?? [];
unset($_SESSION['flash'], $_SESSION['old']);
 
// Medicamentos ya registrados en esta unidad (para autocompletar el nombre)
$mapa = [];
try {
    $st = $pdo->prepare('SELECT DISTINCT clave_producto, nombre_medicamento FROM lotes WHERE clinica = :c ORDER BY nombre_medicamento');
    $st->execute([':c' => $clinica]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) { $mapa[$f['clave_producto']] = $f['nombre_medicamento']; }
} catch (PDOException $ex) {
    error_log('SICI-MED entradas: ' . $ex->getMessage());
}
 
$manana  = date('Y-m-d', strtotime('+1 day'));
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
        <a class="nv active" href="entradas.php" aria-current="page"><i class="bi bi-box-arrow-in-down"></i> Entrada de lotes</a>
        <span class="nv off"><i class="bi bi-box-arrow-up"></i> Salida de lotes <em>Pronto</em></span>
        <span class="nv off"><i class="bi bi-bell"></i> Alertas <em>Pronto</em></span>
        <span class="nv off"><i class="bi bi-file-earmark-bar-graph"></i> Reportes <em>Pronto</em></span>
        <span class="nv off"><i class="bi bi-person-circle"></i> Mi perfil <em>Pronto</em></span>
    </nav>
    <a class="nv salir" href="logout.php"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</a>
<?php } ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SICI-MED · Entrada de lotes</title>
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
        .user-chip { display:flex; align-items:center; gap:10px; background:#fff; border:1px solid var(--borde); border-radius:40px; padding:6px 16px 6px 8px; font-size:.85rem; }
        .user-chip .av { width:32px; height:32px; border-radius:50%; background:#cfe8ec; color:var(--teal); display:grid; place-items:center; font-weight:700; }
        .user-chip small { display:block; color:var(--muted); font-size:.7rem; }
        .cardx { background:#fff; border:1px solid var(--borde); border-radius:14px; padding:26px; }
        .ti { color:var(--teal); font-weight:700; font-size:1.05rem; }
        .form-label { font-size:.82rem; font-weight:600; margin-bottom:.35rem; }
        .form-control { border:1px solid #94a3b8; border-radius:9px; padding:.7rem .9rem; font-size:.92rem; }
        .form-control:focus { border-color:var(--teal); box-shadow:0 0 0 .2rem rgba(26,107,119,.15); }
        .btn-sici { background:var(--verde); color:#fff; border:0; border-radius:9px; font-weight:600; font-size:.92rem; padding:.7rem 1.4rem; text-decoration:none; display:inline-flex; align-items:center; gap:6px; cursor:pointer; }
        .btn-sici:hover { background:#065f46; color:#fff; }
        .btn-gris { background:#f1f5f9; color:#1e293b; border:1px solid #cbd5e1; border-radius:9px; font-weight:600; font-size:.92rem; padding:.7rem 1.2rem; text-decoration:none; }
        .btn-gris:hover { background:#e2e8f0; color:#1e293b; }
        .tabs a, .tabs span { padding:9px 24px; border-radius:9px; font-weight:600; font-size:.88rem; text-decoration:none; border:1px solid #cbd5e1; background:#f1f5f9; color:#475569; }
        .tabs a.on { background:var(--verde); border-color:var(--verde); color:#fff; }
        .tabs span { opacity:.6; cursor:not-allowed; }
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
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Entrada de lotes</h1>
                <p class="text-secondary m-0" style="font-size:.9rem">Registra el medicamento recibido para actualizar las existencias de tu unidad.</p>
            </div>
            <div class="user-chip">
                <span class="av"><?= e($inicial) ?></span>
                <span><strong><?= e($usuario) ?></strong><small><?= e($clinica) ?></small></span>
            </div>
        </div>
 
        <div class="tabs d-flex gap-2 mb-3">
            <a class="on" href="entradas.php">Entrada</a>
            <span title="Disponible próximamente">Salida · Pronto</span>
        </div>
 
        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['tipo'] === 'ok' ? 'success' : 'danger' ?> d-flex justify-content-between align-items-center flex-wrap gap-2" role="alert">
                <span><?= e($flash['msg']) ?></span>
                <?php if ($flash['tipo'] === 'ok'): ?><a class="btn btn-sm btn-success" href="dashboard.php">Ver en el dashboard</a><?php endif; ?>
            </div>
        <?php endif; ?>
 
        <div class="cardx" style="max-width:920px">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <span class="ti">Datos del lote</span>
                <button type="button" class="btn btn-sm btn-outline-secondary" disabled><i class="bi bi-upc-scan"></i> Escanear con cámara · Pronto</button>
            </div>
 
            <form action="guardar_lote.php" method="POST" novalidate>
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="clave">Clave del producto / código de barras</label>
                        <input class="form-control" id="clave" name="clave_producto" list="claves" maxlength="30" required
                               placeholder="Ej. 0100005165" value="<?= e($old['clave'] ?? '') ?>" autocomplete="off">
                        <datalist id="claves">
                            <?php foreach ($mapa as $cl => $nom): ?><option value="<?= e($cl) ?>"><?= e($nom) ?></option><?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="nombre">Nombre del medicamento</label>
                        <input class="form-control" id="nombre" name="nombre_medicamento" maxlength="150" required
                               placeholder="Ej. Paracetamol 500 mg" value="<?= e($old['nombre'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="lote">Número de lote</label>
                        <input class="form-control" id="lote" name="numero_lote" maxlength="40" required
                               placeholder="Ej. LOTE-98234" value="<?= e($old['lote'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="cantidad">Cantidad de piezas</label>
                        <input class="form-control" id="cantidad" name="cantidad" type="number" min="1" max="1000000" required
                               placeholder="Ej. 150" value="<?= e($old['cantidad'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="fecha">Fecha de caducidad</label>
                        <input class="form-control" id="fecha" name="fecha_caducidad" type="date" min="<?= $manana ?>" required
                               value="<?= e($old['fecha'] ?? '') ?>">
                        <div class="form-text">Debe ser una fecha futura.</div>
                    </div>
                </div>
 
                <div class="d-flex gap-2 flex-wrap mt-4">
                    <button type="submit" class="btn-sici"><i class="bi bi-check2-circle"></i> Guardar lote en inventario</button>
                    <a href="dashboard.php" class="btn-gris">Cancelar</a>
                </div>
            </form>
        </div>
    </main>
</div>
 
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Si la clave ya existe en esta unidad, se completa el nombre solo
    const mapa = <?= json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const clave = document.getElementById('clave'), nombre = document.getElementById('nombre');
    clave.addEventListener('input', function () {
        if (mapa[clave.value] && nombre.value.trim() === '') nombre.value = mapa[clave.value];
    });
</script>
</body>
</html>
 