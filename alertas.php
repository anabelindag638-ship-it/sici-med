<?php
/**
 * SICI-MED · alertas.php
 * Alertas de caducidad y de stock bajo de la unidad activa.
 */
session_start();
require_once 'conexion.php';
date_default_timezone_set('America/Cancun');

// Piezas disponibles (no vencidas) por medicamento a partir de las cuales se avisa "stock bajo"
const UMBRAL_STOCK_BAJO = 50;

if (empty($_SESSION['user']) || empty($_SESSION['clinica'])) {
    header('Location: login.php');
    exit();
}
$usuario = $_SESSION['user'];
$clinica = $_SESSION['clinica'];
if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }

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

function textoDias($d) {
    if ($d < 0)   return 'Venció hace ' . abs($d) . (abs($d) === 1 ? ' día' : ' días');
    if ($d === 0) return 'Vence hoy';
    return $d === 1 ? 'Falta 1 día' : 'Faltan ' . $d . ' días';
}

/* [nivel, texto, clase de insignia, color, orden] */
function nivelCaducidad($dias) {
    if ($dias < 0)   return ['vencido', 'Vencido', 'b-r', '#991b1b', 0];
    if ($dias <= 30) return ['critico', 'Crítico', 'b-r', '#dc2626', 1];
    return ['proximo', 'Próximo a vencer', 'b-y', '#a16207', 2];
}

/* ---------- Construir la lista de alertas ---------- */
$hoy = date('Y-m-d');
$d90 = date('Y-m-d', strtotime('+90 days'));
$alertas = [];
$error = null;

try {
    // Caducidad: vencidos y lotes que vencen en 90 días o menos
    $st = $pdo->prepare(
        "SELECT clave_producto, nombre_medicamento, numero_lote, cantidad, fecha_caducidad
         FROM lotes
         WHERE clinica = :c AND cantidad > 0 AND fecha_caducidad <= :d90
         ORDER BY fecha_caducidad ASC LIMIT 200"
    );
    $st->execute([':c' => $clinica, ':d90' => $d90]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $dias = diasRestantes($l['fecha_caducidad']);
        [$nivel, $txt, $clase, $color, $orden] = nivelCaducidad($dias);
        $alertas[] = [
            'tipo'    => 'caducidad',
            'orden'   => $orden,
            'dias'    => $dias,
            'titulo'  => $l['nombre_medicamento'] . ' · Lote ' . $l['numero_lote'],
            'detalle' => 'Caduca el ' . fechaMx($l['fecha_caducidad']) . ' · ' . number_format((int) $l['cantidad']) . ' pzas',
            'extra'   => textoDias($dias),
            'badge'   => $txt,
            'clase'   => $clase,
            'color'   => $color,
            'q'       => $l['numero_lote'],
            'k'       => substr(sha1('c|' . $l['clave_producto'] . '|' . $l['numero_lote'] . '|' . $nivel), 0, 12),
        ];
    }

    // Stock bajo: piezas NO vencidas por medicamento
    $st = $pdo->prepare(
        "SELECT clave_producto, MIN(nombre_medicamento) AS nombre,
                SUM(CASE WHEN fecha_caducidad >= :h1 THEN cantidad ELSE 0 END) AS disponible,
                SUM(cantidad) AS total
         FROM lotes
         WHERE clinica = :c AND cantidad > 0
         GROUP BY clave_producto
         HAVING disponible <= :u
         ORDER BY disponible ASC"
    );
    $st->execute([':h1' => $hoy, ':c' => $clinica, ':u' => UMBRAL_STOCK_BAJO]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) {
        $disp  = (int) $s['disponible'];
        $total = (int) $s['total'];
        $extra = $disp === 0 ? 'Sin existencia utilizable' : 'Existencia baja';
        if ($total > $disp) { $extra .= ' (' . number_format($total - $disp) . ' pzas vencidas aparte)'; }
        $alertas[] = [
            'tipo'    => 'stock',
            'orden'   => 3,
            'dias'    => $disp,
            'titulo'  => $s['nombre'],
            'detalle' => 'Clave ' . $s['clave_producto'] . ' · Disponible: ' . number_format($disp) . ' pzas (mínimo ' . UMBRAL_STOCK_BAJO . ')',
            'extra'   => $extra,
            'badge'   => 'Stock bajo',
            'clase'   => 'b-b',
            'color'   => '#0369a1',
            'q'       => $s['clave_producto'],
            'k'       => substr(sha1('s|' . $s['clave_producto'] . '|' . ($disp === 0 ? '0' : 'b')), 0, 12),
        ];
    }
} catch (PDOException $ex) {
    error_log('SICI-MED alertas: ' . $ex->getMessage());
    $error = 'No se pudieron consultar las alertas. Intenta de nuevo en un momento.';
}

// Más graves primero; dentro de cada nivel, las que vencen antes
usort($alertas, function ($a, $b) {
    return [$a['orden'], $a['dias']] <=> [$b['orden'], $b['dias']];
});

/* ---------- Leídas (se guardan en la sesión) ---------- */
$leidas = $_SESSION['alertas_leidas'] ?? [];
$tipo = $_GET['tipo'] ?? ($_POST['tipo'] ?? 'todos');
if (!in_array($tipo, ['todos', 'caducidad', 'stock'], true)) { $tipo = 'todos'; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
    $claves = array_column($alertas, 'k');
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'leer_todas') {
        $_SESSION['alertas_leidas'] = $claves;
    } elseif ($accion === 'leer') {
        $k = $_POST['k'] ?? '';
        if (in_array($k, $claves, true)) {
            $_SESSION['alertas_leidas'] = array_values(array_unique(array_merge($leidas, [$k])));
        }
    }
    header('Location: alertas.php' . ($tipo !== 'todos' ? '?tipo=' . $tipo : ''));
    exit();
}

foreach ($alertas as &$a) { $a['leida'] = in_array($a['k'], $leidas, true); }
unset($a);

/* ---------- Conteos ---------- */
$nUrgentes = $nProximos = $nStock = $sinLeer = 0;
foreach ($alertas as $a) {
    if ($a['orden'] <= 1) $nUrgentes++;
    elseif ($a['orden'] === 2) $nProximos++;
    else $nStock++;
    if (!$a['leida']) $sinLeer++;
}
$nVencidos = count(array_filter($alertas, function ($a) { return $a['orden'] === 0; }));
$nCad      = $nUrgentes + $nProximos;
$visibles  = array_values(array_filter($alertas, function ($a) use ($tipo) {
    return $tipo === 'todos' || $a['tipo'] === $tipo;
}));
$inicial = mb_strtoupper(mb_substr($usuario, 0, 1));
$chips = ['todos' => ['Todas', count($alertas)], 'caducidad' => ['Caducidad', $nCad], 'stock' => ['Stock bajo', $nStock]];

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
        <a class="nv active" href="alertas.php" aria-current="page"><i class="bi bi-bell"></i> Alertas</a>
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
    <title>SICI-MED · Alertas</title>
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
        .campana { position:relative; width:44px; height:44px; border-radius:50%; background:#fff; border:1px solid var(--borde); display:grid; place-items:center; color:#1e293b; text-decoration:none; }
        .punto { position:absolute; top:-5px; right:-5px; background:#dc2626; color:#fff; font-size:.65rem; font-weight:700; min-width:19px; height:19px; border-radius:10px; display:grid; place-items:center; padding:0 5px; }
        .cardx { background:#fff; border:1px solid var(--borde); border-radius:14px; padding:22px; height:100%; }
        .stat small { color:var(--muted); font-weight:600; font-size:.8rem; }
        .stat h3 { font-size:2rem; font-weight:700; margin:8px 0 0; }
        .ti { color:var(--teal); font-weight:700; font-size:1.05rem; }
        .chips a { display:inline-flex; gap:6px; align-items:center; padding:8px 20px; border-radius:9px; border:1px solid #cbd5e1; background:#f1f5f9; color:#475569; font-size:.85rem; font-weight:600; text-decoration:none; }
        .chips a.on { background:var(--verde); border-color:var(--verde); color:#fff; }
        .b { display:inline-block; padding:4px 12px; border-radius:20px; font-size:.75rem; font-weight:600; white-space:nowrap; }
        .b-g { background:#dcfce7; color:#166534; } .b-y { background:#fef9c3; color:#854d0e; } .b-r { background:#fee2e2; color:#991b1b; } .b-b { background:#e0f2fe; color:#075985; }
        .li { display:flex; align-items:center; gap:14px; padding:14px 0; border-bottom:1px solid #eef2f6; flex-wrap:wrap; }
        .li:last-child { border-bottom:0; }
        .li.leida { opacity:.55; }
        .dot { width:12px; height:12px; border-radius:50%; flex:none; }
        .btn-gris { background:#f1f5f9; color:#1e293b; border:1px solid #cbd5e1; border-radius:9px; font-weight:600; font-size:.8rem; padding:.45rem .9rem; text-decoration:none; cursor:pointer; }
        .btn-gris:hover { background:#e2e8f0; color:#1e293b; }
        .btn-link-s { background:none; border:0; color:var(--teal); font-weight:600; font-size:.8rem; cursor:pointer; }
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
                <h1 class="h3 fw-bold mb-1">Alertas y notificaciones</h1>
                <p class="text-secondary m-0" style="font-size:.9rem">Lotes por caducar y medicamentos con stock bajo. Actualizado al <?= date('d/m/Y') ?>.</p>
            </div>
            <div class="d-flex align-items-center gap-3">
                <a class="campana" href="alertas.php" aria-label="Alertas sin leer: <?= $sinLeer ?>">
                    <i class="bi bi-bell fs-5"></i>
                    <?php if ($sinLeer > 0): ?><span class="punto"><?= $sinLeer > 99 ? '99+' : $sinLeer ?></span><?php endif; ?>
                </a>
                <a class="user-chip" href="perfil.php" title="Mi perfil">
                    <span class="av"><?= e($inicial) ?></span>
                    <span><strong><?= e($usuario) ?></strong><small><?= e($clinica) ?></small></span>
                </a>
            </div>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <!-- Resumen -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-md-4"><div class="cardx stat">
                <div class="d-flex justify-content-between"><small>Vencidos y críticos (≤ 30 días)</small><span class="b b-r">Urgente</span></div>
                <h3><?= $nUrgentes ?></h3>
                <?php if ($nVencidos > 0): ?><small class="text-danger">Incluye <?= $nVencidos ?> ya vencido(s)</small><?php endif; ?>
            </div></div>
            <div class="col-12 col-md-4"><div class="cardx stat">
                <div class="d-flex justify-content-between"><small>Próximos a vencer (31–90 días)</small><span class="b b-y">Atención</span></div>
                <h3><?= $nProximos ?></h3>
            </div></div>
            <div class="col-12 col-md-4"><div class="cardx stat">
                <div class="d-flex justify-content-between"><small>Medicamentos con stock bajo</small><span class="b b-b">Stock</span></div>
                <h3><?= $nStock ?></h3>
                <small class="text-secondary">Mínimo: <?= UMBRAL_STOCK_BAJO ?> pzas disponibles</small>
            </div></div>
        </div>

        <!-- Filtros y marcar leídas -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
            <div class="chips d-flex flex-wrap gap-2">
                <?php foreach ($chips as $k => [$txt, $n]): ?>
                    <a href="alertas.php<?= $k === 'todos' ? '' : '?tipo=' . $k ?>" class="<?= $tipo === $k ? 'on' : '' ?>"><?= e($txt) ?> (<?= (int) $n ?>)</a>
                <?php endforeach; ?>
            </div>
            <?php if ($sinLeer > 0): ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <input type="hidden" name="accion" value="leer_todas">
                <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
                <button class="btn-link-s" type="submit"><i class="bi bi-check2-all"></i> Marcar todas como leídas</button>
            </form>
            <?php endif; ?>
        </div>

        <!-- Lista -->
        <div class="cardx" style="height:auto">
            <div class="ti mb-1">Alertas recientes</div>
            <?php if (!$visibles): ?>
                <div class="text-center py-5">
                    <i class="bi bi-check-circle fs-1 text-success"></i>
                    <p class="mt-2 mb-0 fw-semibold">Todo en orden</p>
                    <p class="text-secondary mb-0" style="font-size:.9rem">No hay alertas <?= $tipo === 'todos' ? '' : 'de este tipo ' ?>en tu unidad.</p>
                </div>
            <?php else: foreach ($visibles as $a): ?>
                <div class="li <?= $a['leida'] ? 'leida' : '' ?>">
                    <span class="dot" style="background:<?= e($a['color']) ?>"></span>
                    <div class="flex-fill" style="min-width:220px">
                        <div class="fw-bold"><?= e($a['titulo']) ?></div>
                        <small class="text-secondary"><?= e($a['detalle']) ?></small><br>
                        <small class="fw-semibold" style="color:<?= e($a['color']) ?>"><?= e($a['extra']) ?></small>
                    </div>
                    <span class="b <?= e($a['clase']) ?>"><?= e($a['badge']) ?></span>
                    <a class="btn-gris" href="dashboard.php?q=<?= urlencode($a['q']) ?>"><?= $a['tipo'] === 'stock' ? 'Ver lotes' : 'Ver lote' ?></a>
                    <?php if (!$a['leida']): ?>
                        <form method="post" class="m-0">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <input type="hidden" name="accion" value="leer">
                            <input type="hidden" name="k" value="<?= e($a['k']) ?>">
                            <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
                            <button class="btn-link-s" type="submit" title="Marcar como leída"><i class="bi bi-check2"></i> Leída</button>
                        </form>
                    <?php else: ?>
                        <small class="text-secondary"><i class="bi bi-check2"></i> Leída</small>
                    <?php endif; ?>
                </div>
            <?php endforeach; endif; ?>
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