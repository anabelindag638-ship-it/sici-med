<?php
/**
 * SICI-MED · layout.php
 * Plantilla común: barra lateral según el rol, encabezado y pie.
 * Uso en cada página:  layoutInicio('Título', 'clave_menu');  ...contenido...  layoutFin();
 */
require_once __DIR__ . '/auth.php';

function barraLateral($activo) {
    // [clave, enlace, icono, texto, permiso requerido (null = todos), ¿próximamente?]
    $items = [
        ['dashboard', 'dashboard.php', 'bi-speedometer2',          'Dashboard',        null,                 false],
        ['entradas',  'entradas.php',  'bi-box-arrow-in-down',     'Entrada de lotes', 'registrar_entradas', false],
        ['salidas',   'salidas.php',   'bi-box-arrow-up',          'Salida de lotes',  'registrar_salidas',  false],
        ['alertas',   'alertas.php',   'bi-bell',                  'Alertas',          null,                 false],
        ['usuarios',  'usuarios.php',  'bi-people',                'Usuarios',         'gestionar_usuarios', false],
        ['reportes',  'reportes.php',  'bi-file-earmark-bar-graph','Reportes',         'ver_reportes',       false],
        ['perfil',    'perfil.php',    'bi-person-circle',         'Mi perfil',        null,                 false],
    ];
    $rol = rolActual(); ?>
    <div class="sb-brand">SICI-MED</div>
    <div class="sb-sub">Control Farmacéutico</div>

    <?php if (puede('ver_todas_unidades')): $vista = $_SESSION['unidad_vista'] ?? ''; ?>
        <form class="sb-unidad" method="post" action="unidad.php">
            <span>Unidad en pantalla:</span>
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="volver" value="<?= e(basename($_SERVER['SCRIPT_NAME'])) ?>">
            <select name="unidad" aria-label="Unidad en pantalla" onchange="this.form.submit()">
                <option value="">Todas las unidades</option>
                <?php foreach (UNIDADES as $u): ?>
                    <option value="<?= e($u) ?>" <?= $vista === $u ? 'selected' : '' ?>><?= e($u) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    <?php else: ?>
        <div class="sb-unidad"><span>Unidad activa:</span><strong><?= e($_SESSION['clinica']) ?></strong></div>
    <?php endif; ?>

    <span class="rol-badge rol-<?= e($rol) ?>"><?= e(ROLES[$rol]) ?></span>

    <nav aria-label="Menú principal">
        <?php foreach ($items as [$clave, $href, $icono, $texto, $permiso, $pronto]):
            if ($permiso !== null && !puede($permiso)) continue;
            if ($pronto): ?>
                <span class="nv off"><i class="bi <?= $icono ?>"></i> <?= e($texto) ?> <em>Pronto</em></span>
            <?php else: ?>
                <a class="nv <?= $activo === $clave ? 'active' : '' ?>" href="<?= $href ?>" <?= $activo === $clave ? 'aria-current="page"' : '' ?>><i class="bi <?= $icono ?>"></i> <?= e($texto) ?></a>
            <?php endif;
        endforeach; ?>
    </nav>
    <a class="nv salir" href="logout.php"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</a>
<?php }

function layoutInicio($titulo, $activo) { ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SICI-MED · <?= e($titulo) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="stylesheet" href="estilos.css">
</head>
<body>
<div class="topbar d-flex d-lg-none">
    <strong>SICI-MED</strong>
    <button class="btn btn-sm btn-outline-light" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuMovil" aria-label="Abrir menú"><i class="bi bi-list fs-5"></i></button>
</div>
<div class="offcanvas offcanvas-start text-bg-dark" tabindex="-1" id="menuMovil" style="background:var(--teal)!important; width:270px">
    <div class="offcanvas-body d-flex flex-column"><?php barraLateral($activo); ?></div>
</div>
<div class="layout">
    <aside class="sidebar"><?php barraLateral($activo); ?></aside>
    <main class="main">
    <?php if (!empty($_SESSION['aviso'])): ?>
        <div class="alert alert-warning" role="alert"><i class="bi bi-shield-lock me-2"></i><?= e($_SESSION['aviso']) ?></div>
        <?php unset($_SESSION['aviso']); ?>
    <?php endif; ?>
<?php }

function encabezado($titulo, $subtitulo) { ?>
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1"><?= e($titulo) ?></h1>
            <p class="text-secondary m-0" style="font-size:.9rem"><?= e($subtitulo) ?></p>
        </div>
        <a class="user-chip" href="perfil.php" title="Mi perfil">
            <span class="av"><?= e(mb_strtoupper(mb_substr($_SESSION['user'], 0, 1))) ?></span>
            <span><strong><?= e($_SESSION['user']) ?></strong><small><?= e(ROLES[rolActual()]) ?></small></span>
        </a>
    </div>
<?php }

function layoutFin($recargarMedianoche = false, $js = '') { ?>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($recargarMedianoche): ?>
<script>
    // Si la página queda abierta, se recarga justo después de medianoche para actualizar los días
    (function () { const m = new Date(); m.setHours(24, 0, 5, 0); setTimeout(function () { location.reload(); }, m - new Date()); })();
</script>
<?php endif; ?>
<?php if ($js !== ''): ?><script><?= $js ?></script><?php endif; ?>
</body>
</html>
<?php }