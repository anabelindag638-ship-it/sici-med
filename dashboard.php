<?php
/**
 * SICI-MED · dashboard.php
 * Panel de inventario. Cambia según el rol:
 *  - administrador: todas las unidades (o la que elija) + resumen por unidad
 *  - personal:      su unidad, puede registrar entradas
 */
require_once 'conexion.php';
require_once 'layout.php';
requiereSesion();

/* Semáforo: vencido < 0 · crítico ≤ 30 · próximo ≤ 90 · óptimo > 90 */
function estadoLote($dias) {
    if ($dias < 0)   return ['vencidos', 'Vencido', 'b-r'];
    if ($dias <= 30) return ['criticos', 'Crítico', 'b-r'];
    if ($dias <= 90) return ['proximos', 'Próximo a vencer', 'b-y'];
    return ['optimos', 'Óptimo', 'b-g'];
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

/* ---------- Unidad y parámetros ---------- */
$unidad   = unidadActiva();            // null = todas las unidades (solo administrador)
$verTodas = ($unidad === null);
$wU = $verTodas ? '1 = 1' : 'clinica = :clinica';
$pU = $verTodas ? [] : [':clinica' => $unidad];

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
$lotes = []; $proximas = []; $porUnidad = [];
$total = 0; $paginas = 1; $error = null;

try {
    // Resumen
    $st = $pdo->prepare(
        "SELECT COUNT(*) AS lotes,
                COALESCE(SUM(cantidad), 0) AS piezas,
                COALESCE(SUM(fecha_caducidad < :h1), 0) AS vencidos,
                COALESCE(SUM(fecha_caducidad >= :h2 AND fecha_caducidad <= :a1), 0) AS criticos,
                COALESCE(SUM(fecha_caducidad > :a2 AND fecha_caducidad <= :b1), 0) AS proximos,
                COALESCE(SUM(fecha_caducidad > :b2), 0) AS optimos
         FROM lotes WHERE $wU AND cantidad > 0"
    );
    $st->execute(array_merge($pU, [':h1' => $hoy, ':h2' => $hoy, ':a1' => $d30, ':a2' => $d30, ':b1' => $d90, ':b2' => $d90]));
    $stats = array_map('intval', $st->fetch(PDO::FETCH_ASSOC));

    // Los 3 lotes que caducan primero
    $st = $pdo->prepare(
        "SELECT clinica, nombre_medicamento, numero_lote, cantidad, fecha_caducidad
         FROM lotes WHERE $wU AND cantidad > 0 ORDER BY fecha_caducidad ASC LIMIT 3"
    );
    $st->execute($pU);
    $proximas = $st->fetchAll(PDO::FETCH_ASSOC);

    // Resumen por unidad (solo administrador)
    if (puede('ver_todas_unidades')) {
        $st = $pdo->prepare(
            "SELECT clinica, COUNT(*) AS lotes, COALESCE(SUM(cantidad), 0) AS piezas,
                    COALESCE(SUM(fecha_caducidad < :h1), 0) AS vencidos,
                    COALESCE(SUM(fecha_caducidad >= :h2 AND fecha_caducidad <= :a1), 0) AS criticos
             FROM lotes WHERE cantidad > 0 GROUP BY clinica ORDER BY clinica"
        );
        $st->execute([':h1' => $hoy, ':h2' => $hoy, ':a1' => $d30]);
        $porUnidad = $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // Tabla FEFO con búsqueda y filtro
    $where = [$wU, 'cantidad > 0'];
    $p     = $pU;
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
        "SELECT clinica, clave_producto, nombre_medicamento, numero_lote, cantidad, fecha_caducidad
         FROM lotes WHERE $cond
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
$chips = [
    'todos'    => ['Todos',    $stats['lotes'],    'Todos los lotes con existencia'],
    'vencidos' => ['Vencidos', $stats['vencidos'], 'Ya pasó su fecha de caducidad'],
    'criticos' => ['Críticos', $stats['criticos'], 'Vencen en 30 días o menos'],
    'proximos' => ['Próximos', $stats['proximos'], 'Vencen entre 31 y 90 días'],
    'optimos'  => ['Óptimos',  $stats['optimos'],  'Vencen en más de 90 días'],
];
$desde = $total ? (($pagina - 1) * $porPagina + 1) : 0;
$hasta = min($total, $pagina * $porPagina);

/* ---------- Pantalla ---------- */
layoutInicio('Dashboard', 'dashboard');
encabezado('Panel general de inventario', ($verTodas ? 'Todas las unidades' : $unidad) . ' · Actualizado al ' . date('d/m/Y'));
?>

<?php if ($error): ?>
    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($stats['vencidos'] > 0): ?>
    <div class="alert alert-danger d-flex justify-content-between align-items-center flex-wrap gap-2" role="alert">
        <span><i class="bi bi-exclamation-triangle-fill me-2"></i>
            Hay <strong><?= $stats['vencidos'] ?></strong> lote(s) vencido(s) con existencia. Retíralos del inventario.</span>
        <span class="d-flex gap-2 flex-wrap">
            <a class="btn btn-sm btn-danger" href="<?= e(enlace(['estado' => 'vencidos', 'p' => 1, 'q' => ''])) ?>">Ver vencidos</a>
            <?php if (puede('registrar_salidas')): ?>
                <a class="btn btn-sm btn-outline-danger" href="salidas.php?vencidos=1<?= $verTodas ? '' : '&unidad=' . urlencode($unidad) ?>">Darlos de baja</a>
            <?php endif; ?>
        </span>
    </div>
<?php endif; ?>

<!-- Resumen -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4"><div class="cardx stat"><small>Lotes registrados</small><h3><?= number_format($stats['lotes']) ?></h3></div></div>
    <div class="col-12 col-md-4"><div class="cardx stat"><small>Piezas totales en stock</small><h3><?= number_format($stats['piezas']) ?></h3></div></div>
    <div class="col-12 col-md-4"><div class="cardx stat"><small>Alertas de caducidad</small><h3 class="<?= $alertas ? 'text-danger' : '' ?>"><?= number_format($alertas) ?></h3></div></div>
</div>

<!-- Resumen por unidad: solo administrador -->
<?php if (puede('ver_todas_unidades') && $porUnidad): ?>
<div class="cardx auto mb-4">
    <div class="ti mb-2"><i class="bi bi-diagram-3 me-1"></i> Resumen por unidad</div>
    <div class="table-responsive">
        <table class="table table-sm t mb-0">
            <thead><tr><th>Unidad</th><th class="text-end">Lotes</th><th class="text-end">Piezas</th><th class="text-end">Vencidos</th><th class="text-end">Críticos</th></tr></thead>
            <tbody>
            <?php foreach ($porUnidad as $u): ?>
                <tr>
                    <td class="fw-semibold"><?= e($u['clinica']) ?></td>
                    <td class="text-end"><?= number_format((int) $u['lotes']) ?></td>
                    <td class="text-end"><?= number_format((int) $u['piezas']) ?></td>
                    <td class="text-end <?= (int) $u['vencidos'] > 0 ? 'text-danger fw-bold' : '' ?>"><?= (int) $u['vencidos'] ?></td>
                    <td class="text-end <?= (int) $u['criticos'] > 0 ? 'text-danger fw-bold' : '' ?>"><?= (int) $u['criticos'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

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
                    <small class="text-secondary">Lote <?= e($pr['numero_lote']) ?> · <?= number_format((int) $pr['cantidad']) ?> pzas<?= $verTodas ? ' · ' . e($pr['clinica']) : '' ?></small>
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
<div class="cardx auto mb-4">
    <div class="ti mb-3">Salud del inventario</div>
    <div class="barra" role="img" aria-label="Distribución de lotes por estado de caducidad">
        <?php foreach ([['vencidos', '#991b1b'], ['criticos', '#dc2626'], ['proximos', '#eab308'], ['optimos', '#059669']] as [$k, $col]):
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
<div class="cardx auto">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
        <span class="ti">Existencias vigentes (orden FEFO)</span>
        <div class="d-flex gap-2 flex-wrap">
            <form method="get" role="search" class="d-flex gap-2">
                <?php if ($filtro !== 'todos'): ?><input type="hidden" name="estado" value="<?= e($filtro) ?>"><?php endif; ?>
                <input type="search" name="q" value="<?= e($q) ?>" class="form-control form-control-sm" style="min-width:230px"
                       placeholder="Buscar medicamento, clave o lote" aria-label="Buscar medicamento, clave o lote">
                <button class="btn btn-sm btn-outline-secondary" type="submit" aria-label="Buscar"><i class="bi bi-search"></i></button>
            </form>
            <?php if (puede('registrar_entradas')): ?>
                <a href="entradas.php" class="btn-sici"><i class="bi bi-plus-lg"></i> Nueva entrada</a>
            <?php endif; ?>
            <?php if (puede('registrar_salidas')): ?>
                <a href="salidas.php" class="btn-gris"><i class="bi bi-box-arrow-up"></i> Dar salida</a>
            <?php endif; ?>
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
            <?php elseif (puede('registrar_entradas')): ?>
                <p class="mt-2 mb-3 text-secondary">Aún no hay lotes registrados<?= $verTodas ? '' : ' en esta unidad' ?>.</p>
                <a class="btn-sici" href="entradas.php"><i class="bi bi-plus-lg"></i> Registrar el primer lote</a>
            <?php else: ?>
                <p class="mt-2 mb-0 text-secondary">Aún no hay lotes registrados en tu unidad.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover t mb-0">
                <thead><tr>
                    <?php if ($verTodas): ?><th>Unidad</th><?php endif; ?>
                    <th>Clave / Código</th><th>Medicamento</th><th>No. lote</th>
                    <th class="text-end">Cantidad</th><th>Caducidad</th><th>Estado</th>
                </tr></thead>
                <tbody>
                <?php foreach ($lotes as $l):
                    $dias = diasRestantes($l['fecha_caducidad']);
                    [$k, $txt, $clase] = estadoLote($dias); ?>
                    <tr class="<?= $k === 'vencidos' ? 'venc' : '' ?>">
                        <?php if ($verTodas): ?><td class="small"><?= e($l['clinica']) ?></td><?php endif; ?>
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

<?php layoutFin(true); ?>