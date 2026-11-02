<?php
/**
 * SICI-MED · dashboard.php
 * Panel general de inventario de la unidad que inició sesión.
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

/* ---------- Utilidades ---------- */
function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

function fechaMx($f) {
    $d = DateTime::createFromFormat('Y-m-d', substr((string) $f, 0, 10));
    return $d ? $d->format('d/m/Y') : (string) $f;
}

function diasRestantes($f) {
    $hoy = new DateTime('today');
    $cad = new DateTime(substr((string) $f, 0, 10));
    return (int) $hoy->diff($cad)->format('%r%a');
}

/* Semáforo: vencido < 0 · crítico ≤ 30 · próximo ≤ 90 · óptimo > 90 */
function estadoLote($dias) {
    if ($dias < 0)   return ['vencidos', 'Vencido', 'b-r'];
    if ($dias <= 30) return ['criticos', 'Crítico', 'b-r'];
    if ($dias <= 90) return ['proximos', 'Próximo a vencer', 'b-y'];
    return ['optimos', 'Óptimo', 'b-g'];
}

/* Días exactos, calculados con la fecha de hoy cada vez que se abre la página */
function textoDias($d) {
    if ($d < 0)    return 'Venció hace ' . abs($d) . (abs($d) === 1 ? ' día' : ' días');
    if ($d === 0)  return 'Vence hoy';
    return $d === 1 ? 'Falta 1 día' : 'Faltan ' . $d . ' días';
}

function enlace($cambios = []) {
    global $q, $filtro, $pagina;
    $d = array_merge(['q' => $q, 'estado' => $filtro, 'p' => $pagina], $cambios);
    if ($d['q'] === '')           unset($d['q']);
    if ($d['estado'] === 'todos') unset($d['estado']);
    if ((int) $d['p'] <= 1)       unset($d['p']);
    $qs = http_build_query($d);
    return 'dashboard.php' . ($qs ? '?' . $qs : '');
}

/* ---------- Parámetros ---------- */
$validos   = ['todos', 'vencidos', 'criticos', 'proximos', 'optimos'];
$q         = mb_substr(trim($_GET['q'] ?? ''), 0, 60);
$filtro    = $_GET['estado'] ?? 'todos';
if (!in_array($filtro, $validos, true)) { $filtro = 'todos'; }
$pagina    = max(1, (int) ($_GET['p'] ?? 1));
$porPagina = 10;

$hoy = date('Y-m-d');
$d30 = date('Y-m-d', strtotime('+30 days'));
$d90 = date('Y-m-d', strtotime('+90 days'));

/* ---------- Consultas (siempre preparadas) ---------- */
$stats = ['lotes' => 0, 'piezas' => 0, 'vencidos' => 0, 'criticos' => 0, 'proximos' => 0, 'optimos' => 0];
$lotes = [];
$proximas = [];
$total = 0;
$paginas = 1;
$error = null;

try {
    // Resumen de la unidad
    $st = $pdo->prepare(
        "SELECT COUNT(*) AS lotes,
                COALESCE(SUM(cantidad), 0) AS piezas,
                COALESCE(SUM(fecha_caducidad < :h1), 0) AS vencidos,
                COALESCE(SUM(fecha_caducidad >= :h2 AND fecha_caducidad <= :a1), 0) AS criticos,
                COALESCE(SUM(fecha_caducidad > :a2 AND fecha_caducidad <= :b1), 0) AS proximos,
                COALESCE(SUM(fecha_caducidad > :b2), 0) AS optimos
         FROM lotes
         WHERE clinica = :c AND cantidad > 0"
    );
    $st->execute([':h1' => $hoy, ':h2' => $hoy, ':a1' => $d30, ':a2' => $d30,
                  ':b1' => $d90, ':b2' => $d90, ':c' => $clinica]);
    $stats = array_map('intval', $st->fetch(PDO::FETCH_ASSOC));

    // Los 3 lotes que caducan primero (con días exactos)
    $st = $pdo->prepare(
        "SELECT nombre_medicamento, numero_lote, cantidad, fecha_caducidad
         FROM lotes WHERE clinica = :c AND cantidad > 0
         ORDER BY fecha_caducidad ASC LIMIT 3"
    );
    $st->execute([':c' => $clinica]);
    $proximas = $st->fetchAll(PDO::FETCH_ASSOC);

    // Tabla FEFO con búsqueda y filtro
    $where = ['clinica = :clinica', 'cantidad > 0'];
    $p     = [':clinica' => $clinica];

    if ($q !== '') {
        $where[] = '(nombre_medicamento LIKE :q1 OR clave_producto LIKE :q2 OR numero_lote LIKE :q3)';
        $like = '%' . $q . '%';
        $p[':q1'] = $p[':q2'] = $p[':q3'] = $like;
    }
    if ($filtro === 'vencidos') {
        $where[] = 'fecha_caducidad < :f1';
        $p[':f1'] = $hoy;
    } elseif ($filtro === 'criticos') {
        $where[] = 'fecha_caducidad >= :f1 AND fecha_caducidad <= :f2';
        $p[':f1'] = $hoy; $p[':f2'] = $d30;
    } elseif ($filtro === 'proximos') {
        $where[] = 'fecha_caducidad > :f1 AND fecha_caducidad <= :f2';
        $p[':f1'] = $d30; $p[':f2'] = $d90;
    } elseif ($filtro === 'optimos') {
        $where[] = 'fecha_caducidad > :f1';
        $p[':f1'] = $d90;
    }
    $cond = implode(' AND ', $where);

    $st = $pdo->prepare("SELECT COUNT(*) FROM lotes WHERE $cond");
    $st->execute($p);
    $total   = (int) $st->fetchColumn();
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina  = min($pagina, $paginas);
    $offset  = ($pagina - 1) * $porPagina;

    $st = $pdo->prepare(
        "SELECT clave_producto, nombre_medicamento, numero_lote, cantidad, fecha_caducidad
         FROM lotes
         WHERE $cond
         ORDER BY fecha_caducidad ASC, nombre_medicamento ASC
         LIMIT $porPagina OFFSET $offset"
    );
    $st->execute($p);
    $lotes = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    error_log('SICI-MED dashboard: ' . $ex->getMessage());
    $error = 'No se pudo consultar el inventario. Intenta de nuevo en un momento.';
}

$alertas = $stats['vencidos'] + $stats['criticos'] + $stats['proximos'];
$inicial = mb_strtoupper(mb_substr($usuario, 0, 1));
$chips   = [
    'todos'    => ['Todos',    $stats['lotes'],    'Todos los lotes con existencia'],
    'vencidos' => ['Vencidos', $stats['vencidos'], 'Ya pasó su fecha de caducidad'],
    'criticos' => ['Críticos', $stats['criticos'], 'Vencen en 30 días o menos'],
    'proximos' => ['Próximos', $stats['proximos'], 'Vencen entre 31 y 90 días'],
    'optimos'  => ['Óptimos',  $stats['optimos'],  'Vencen en más de 90 días'],
];
$desde = $total ? (($pagina - 1) * $porPagina + 1) : 0;
$hasta = min($total, $pagina * $porPagina);

/* ---------- Menú (escritorio y celular) ---------- */
function menu() {
    global $clinica; ?>
    <div class="sb-brand">SICI-MED</div>
    <div class="sb-sub">Control Farmacéutico</div>
    <div class="sb-unidad">
        <span>Unidad activa:</span>
        <strong><?= e($clinica) ?></strong>
    </div>
    <nav aria-label="Menú principal">
        <a class="nv active" href="dashboard.php" aria-current="page"><i class="bi bi-speedometer2"></i> Dashboard</a>
        <a class="nv" href="entradas.php"><i class="bi bi-box-arrow-in-down"></i> Entrada de lotes</a>
        <span class="nv off"><i class="bi bi-box-arrow-up"></i> Salida de lotes <em>Pronto</em></span>
        <span class="nv off"><i class="bi bi-bell"></i> Alertas <em>Pronto</em></span>
        <span class="nv off"><i class="bi bi-file-earmark-bar-graph"></i> Reportes <em>Pronto</em></span>
        <a class="nv" href="perfil.php"><i class="bi bi-person-circle"></i> Mi perfil</a>
    </nav>
    <a class="nv salir" href="logout.php"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</a>
<?php } ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SICI-MED · Dashboard</title>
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
        .user-chip { display:flex; align-items:center; gap:10px; background:#fff; border:1px solid var(--borde); border-radius:40px; padding:6px 16px 6px 8px; font-size:.85rem; text-decoration:none; color:inherit; }
        .user-chip:hover { border-color:var(--teal); color:inherit; }
        .user-chip .av { width:32px; height:32px; border-radius:50%; background:#cfe8ec; color:var(--teal); display:grid; place-items:center; font-weight:700; }
        .user-chip small { display:block; color:var(--muted); font-size:.7rem; }
        .cardx { background:#fff; border:1px solid var(--borde); border-radius:14px; padding:22px; height:100%; }
        .stat small { color:var(--muted); font-weight:600; font-size:.8rem; }
        .stat h3 { font-size:2rem; font-weight:700; margin:6px 0 0; }
        .ti { color:var(--teal); font-weight:700; font-size:1.05rem; }
        .btn-sici { background:var(--verde); color:#fff; border:0; border-radius:9px; font-weight:600; font-size:.9rem; padding:.6rem 1.1rem; text-decoration:none; display:inline-flex; align-items:center; gap:6px; }
        .btn-sici:hover { background:#065f46; color:#fff; }
        .chips a { display:inline-flex; gap:6px; align-items:center; padding:6px 14px; border-radius:20px; border:1px solid #cbd5e1; background:#f1f5f9; color:#475569; font-size:.8rem; font-weight:600; text-decoration:none; }
        .chips a.on { background:var(--teal); border-color:var(--teal); color:#fff; }
        table.t { font-size:.9rem; }
        table.t th { color:var(--muted); font-size:.75rem; font-weight:600; border-bottom:1px solid var(--borde); white-space:nowrap; }
        table.t td { vertical-align:middle; padding:.85rem .5rem; }
        tr.venc td { background:#fff5f5; }
        .b { display:inline-block; padding:4px 12px; border-radius:20px; font-size:.75rem; font-weight:600; white-space:nowrap; }
        .b-g { background:#dcfce7; color:#166534; } .b-y { background:#fef9c3; color:#854d0e; } .b-r { background:#fee2e2; color:#991b1b; }
        .d-g { color:#047857; } .d-y { color:#a16207; } .d-r { color:#b91c1c; }
        .dias { font-size:1.3rem; font-weight:700; margin-top:8px; }
        .dias-s { font-weight:600; }
        .barra { display:flex; height:10px; border-radius:6px; overflow:hidden; background:#e2e8f0; }
        .leyenda span { font-size:.75rem; color:var(--muted); margin-right:14px; }
        .leyenda i { display:inline-block; width:10px; height:10px; border-radius:50%; margin-right:5px; }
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
                <h1 class="h3 fw-bold mb-1">Panel general de inventario</h1>
                <p class="text-secondary m-0" style="font-size:.9rem">Monitoreo de existencias y control de caducidades. Actualizado al <?= date('d/m/Y') ?>.</p>
            </div>
            <a class="user-chip" href="perfil.php" title="Mi perfil">
                <span class="av"><?= e($inicial) ?></span>
                <span><strong><?= e($usuario) ?></strong><small><?= e($clinica) ?></small></span>
            </a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($stats['vencidos'] > 0): ?>
            <div class="alert alert-danger d-flex justify-content-between align-items-center flex-wrap gap-2" role="alert">
                <span><i class="bi bi-exclamation-triangle-fill me-2"></i>
                    Hay <strong><?= $stats['vencidos'] ?></strong> lote(s) vencido(s) con existencia. Retíralos del inventario.</span>
                <a class="btn btn-sm btn-danger" href="<?= e(enlace(['estado' => 'vencidos', 'p' => 1, 'q' => ''])) ?>">Ver vencidos</a>
            </div>
        <?php endif; ?>

        <!-- Resumen -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-md-4"><div class="cardx stat"><small>Lotes registrados</small><h3><?= number_format($stats['lotes']) ?></h3></div></div>
            <div class="col-12 col-md-4"><div class="cardx stat"><small>Piezas totales en stock</small><h3><?= number_format($stats['piezas']) ?></h3></div></div>
            <div class="col-12 col-md-4"><div class="cardx stat"><small>Alertas de caducidad</small><h3 class="<?= $alertas ? 'text-danger' : '' ?>"><?= number_format($alertas) ?></h3></div></div>
        </div>

        <!-- Próximas caducidades con días exactos -->
        <?php if ($proximas): ?>
        <div class="mb-4">
            <div class="ti mb-2">Próximas caducidades</div>
            <div class="row g-3">
                <?php foreach ($proximas as $pr):
                    $dd = diasRestantes($pr['fecha_caducidad']);
                    [$kk, $tt, $cc] = estadoLote($dd); ?>
                    <div class="col-12 col-md-4">
                        <div class="cardx">
                            <span class="b <?= $cc ?>"><?= e($tt) ?></span>
                            <div class="fw-bold mt-2"><?= e($pr['nombre_medicamento']) ?></div>
                            <small class="text-secondary">Lote <?= e($pr['numero_lote']) ?> · <?= number_format((int) $pr['cantidad']) ?> pzas</small>
                            <div class="dias <?= e(str_replace('b-', 'd-', $cc)) ?>"><?= e(textoDias($dd)) ?></div>
                            <small class="text-secondary">Caduca el <?= e(fechaMx($pr['fecha_caducidad'])) ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Salud del inventario -->
        <?php if ($stats['lotes'] > 0): ?>
        <div class="cardx mb-4" style="height:auto">
            <div class="ti mb-3">Salud del inventario</div>
            <div class="barra" role="img" aria-label="Distribución de lotes por estado de caducidad">
                <?php foreach ([['vencidos','#991b1b'], ['criticos','#dc2626'], ['proximos','#eab308'], ['optimos','#059669']] as [$k, $col]):
                    if ($stats[$k] > 0): ?>
                    <div style="width:<?= round($stats[$k] * 100 / $stats['lotes'], 2) ?>%; background:<?= $col ?>"></div>
                <?php endif; endforeach; ?>
            </div>
            <div class="leyenda mt-2">
                <span><i style="background:#991b1b"></i>Vencidos: <?= $stats['vencidos'] ?></span>
                <span><i style="background:#dc2626"></i>Críticos: <?= $stats['criticos'] ?></span>
                <span><i style="background:#eab308"></i>Próximos: <?= $stats['proximos'] ?></span>
                <span><i style="background:#059669"></i>Óptimos: <?= $stats['optimos'] ?></span>
            </div>
        </div>
        <?php endif; ?>

        <!-- Tabla FEFO -->
        <div class="cardx" style="height:auto">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
                <span class="ti">Existencias vigentes (orden FEFO)</span>
                <div class="d-flex gap-2 flex-wrap">
                    <form method="get" role="search" class="d-flex gap-2">
                        <?php if ($filtro !== 'todos'): ?><input type="hidden" name="estado" value="<?= e($filtro) ?>"><?php endif; ?>
                        <input type="search" name="q" value="<?= e($q) ?>" class="form-control form-control-sm" style="min-width:230px"
                               placeholder="Buscar medicamento, clave o lote" aria-label="Buscar medicamento, clave o lote">
                        <button class="btn btn-sm btn-outline-secondary" type="submit" aria-label="Buscar"><i class="bi bi-search"></i></button>
                    </form>
                    <a href="entradas.php" class="btn-sici"><i class="bi bi-plus-lg"></i> Nueva entrada</a>
                </div>
            </div>

            <div class="chips d-flex flex-wrap gap-2 mb-3">
                <?php foreach ($chips as $k => [$txt, $n, $ayuda]): ?>
                    <a href="<?= e(enlace(['estado' => $k, 'p' => 1, 'q' => ''])) ?>" title="<?= e($ayuda) ?>" class="<?= $filtro === $k ? 'on' : '' ?>"><?= e($txt) ?> <b><?= (int) $n ?></b></a>
                <?php endforeach; ?>
            </div>

            <?php if (!$lotes): ?>
                <div class="text-center py-5">
                    <i class="bi bi-inbox fs-1 text-secondary"></i>
                    <?php if ($q !== '' || $filtro !== 'todos'): ?>
                        <p class="mt-2 mb-3 text-secondary">No hay lotes que coincidan con tu búsqueda.</p>
                        <a class="btn btn-outline-secondary btn-sm" href="dashboard.php">Limpiar filtros</a>
                    <?php else: ?>
                        <p class="mt-2 mb-3 text-secondary">Aún no hay lotes registrados en esta unidad.</p>
                        <a class="btn-sici" href="entradas.php"><i class="bi bi-plus-lg"></i> Registrar el primer lote</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover t mb-0">
                        <thead><tr>
                            <th>Clave / Código</th><th>Medicamento</th><th>No. lote</th>
                            <th class="text-end">Cantidad</th><th>Caducidad</th><th>Estado</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($lotes as $l):
                            $dias = diasRestantes($l['fecha_caducidad']);
                            [$k, $txt, $clase] = estadoLote($dias); ?>
                            <tr class="<?= $k === 'vencidos' ? 'venc' : '' ?>">
                                <td class="text-secondary fw-semibold"><?= e($l['clave_producto']) ?></td>
                                <td class="fw-bold"><?= e($l['nombre_medicamento']) ?></td>
                                <td><code class="text-dark bg-light px-2 py-1 rounded"><?= e($l['numero_lote']) ?></code></td>
                                <td class="text-end fw-semibold"><?= number_format((int) $l['cantidad']) ?> pzas</td>
                                <td><?= e(fechaMx($l['fecha_caducidad'])) ?><br><small class="dias-s <?= e(str_replace('b-', 'd-', $clase)) ?>"><?= e(textoDias($dias)) ?></small></td>
                                <td><span class="b <?= $clase ?>"><?= e($txt) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">
                    <small class="text-secondary">Mostrando <?= $desde ?>–<?= $hasta ?> de <?= $total ?> lote(s)</small>
                    <?php if ($paginas > 1): ?>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Paginación">
                        <a class="btn btn-outline-secondary <?= $pagina <= 1 ? 'disabled' : '' ?>" href="<?= e(enlace(['p' => $pagina - 1])) ?>">Anterior</a>
                        <span class="btn btn-outline-secondary disabled">Página <?= $pagina ?> de <?= $paginas ?></span>
                        <a class="btn btn-outline-secondary <?= $pagina >= $paginas ? 'disabled' : '' ?>" href="<?= e(enlace(['p' => $pagina + 1])) ?>">Siguiente</a>
                    </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Si la página queda abierta, se recarga justo después de medianoche para actualizar los días
    (function () {
        const m = new Date();
        m.setHours(24, 0, 5, 0);
        setTimeout(function () { location.reload(); }, m - new Date());
    })();
</script>
</body>
</html>