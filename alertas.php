<?php
/**
 * SICI-MED · alertas.php
 * Alertas de caducidad y de stock bajo. El administrador ve todas las unidades (o la que elija);
 * personal y empleado ven la suya.
 */
require_once 'conexion.php';
require_once 'layout.php';
requiereSesion();

// Piezas disponibles (no vencidas) por medicamento a partir de las cuales se avisa "stock bajo"
const UMBRAL_STOCK_BAJO = 50;

/* [nivel, texto, clase de insignia, color, orden] */
function nivelCaducidad($dias) {
    if ($dias < 0)   return ['vencido', 'Vencido', 'b-r', '#991b1b', 0];
    if ($dias <= 30) return ['critico', 'Crítico', 'b-r', '#dc2626', 1];
    return ['proximo', 'Próximo a vencer', 'b-y', '#a16207', 2];
}

$unidad   = unidadActiva();
$verTodas = ($unidad === null);
$wU = $verTodas ? '1 = 1' : 'clinica = :clinica';
$pU = $verTodas ? [] : [':clinica' => $unidad];

$hoy = date('Y-m-d');
$d90 = date('Y-m-d', strtotime('+90 days'));
$f30 = date('d/m/Y', strtotime('+30 days'));   // fechas que se mueven solas cada día
$f31 = date('d/m/Y', strtotime('+31 days'));
$f90 = date('d/m/Y', strtotime('+90 days'));
$alertas = [];
$error = null;

try {
    // Caducidad: vencidos y lotes que vencen en 90 días o menos
    $st = $pdo->prepare(
        "SELECT clinica, clave_producto, nombre_medicamento, numero_lote, cantidad, fecha_caducidad
         FROM lotes
         WHERE $wU AND cantidad > 0 AND fecha_caducidad <= :d90
         ORDER BY fecha_caducidad ASC LIMIT 200"
    );
    $st->execute(array_merge($pU, [':d90' => $d90]));
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $dias = diasRestantes($l['fecha_caducidad']);
        [$nivel, $txt, $clase, $color, $orden] = nivelCaducidad($dias);
        $alertas[] = [
            'tipo'    => 'caducidad',
            'orden'   => $orden,
            'dias'    => $dias,
            'titulo'  => $l['nombre_medicamento'] . ' · Lote ' . $l['numero_lote'],
            'detalle' => ($verTodas ? $l['clinica'] . ' · ' : '') . 'Caduca el ' . fechaMx($l['fecha_caducidad']) . ' · ' . number_format((int) $l['cantidad']) . ' pzas',
            'extra'   => textoDias($dias),
            'badge'   => $txt,
            'clase'   => $clase,
            'color'   => $color,
            'q'       => $l['numero_lote'],
            'k'       => substr(sha1('c|' . $l['clinica'] . '|' . $l['clave_producto'] . '|' . $l['numero_lote'] . '|' . $nivel), 0, 12),
        ];
    }

    // Stock bajo: piezas NO vencidas por medicamento (y por unidad)
    $st = $pdo->prepare(
        "SELECT clinica, clave_producto, MIN(nombre_medicamento) AS nombre,
                SUM(CASE WHEN fecha_caducidad >= :h1 THEN cantidad ELSE 0 END) AS disponible,
                SUM(cantidad) AS total
         FROM lotes
         WHERE $wU AND cantidad > 0
         GROUP BY clinica, clave_producto
         HAVING disponible <= :u
         ORDER BY disponible ASC"
    );
    $st->execute(array_merge($pU, [':h1' => $hoy, ':u' => UMBRAL_STOCK_BAJO]));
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
            'detalle' => ($verTodas ? $s['clinica'] . ' · ' : '') . 'Clave ' . $s['clave_producto'] . ' · Disponible: ' . number_format($disp) . ' pzas (mínimo ' . UMBRAL_STOCK_BAJO . ')',
            'extra'   => $extra,
            'badge'   => 'Stock bajo',
            'clase'   => 'b-b',
            'color'   => '#0369a1',
            'q'       => $s['clave_producto'],
            'k'       => substr(sha1('s|' . $s['clinica'] . '|' . $s['clave_producto'] . '|' . ($disp === 0 ? '0' : 'b')), 0, 12),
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrfValido()) {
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
$chips = ['todos' => ['Todas', count($alertas)], 'caducidad' => ['Caducidad', $nCad], 'stock' => ['Stock bajo', $nStock]];

layoutInicio('Alertas', 'alertas');
encabezado('Alertas y notificaciones', ($verTodas ? 'Todas las unidades' : $unidad) . ' · Actualizado al ' . date('d/m/Y'));
?>

<?php if ($error): ?>
    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<!-- Resumen -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4"><div class="cardx stat">
        <div class="d-flex justify-content-between"><small>Vencidos y críticos</small><span class="b b-r">Urgente</span></div>
        <h3><?= $nUrgentes ?></h3>
        <small class="text-secondary">Vencidos o que vencen hasta el <?= e($f30) ?></small>
        <?php if ($nVencidos > 0): ?><br><small class="text-danger">Incluye <?= $nVencidos ?> ya vencido(s)</small><?php endif; ?>
    </div></div>
    <div class="col-12 col-md-4"><div class="cardx stat">
        <div class="d-flex justify-content-between"><small>Próximos a vencer</small><span class="b b-y">Atención</span></div>
        <h3><?= $nProximos ?></h3>
        <small class="text-secondary">Vencen del <?= e($f31) ?> al <?= e($f90) ?></small>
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
        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="accion" value="leer_todas">
        <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
        <button class="btn-link-s" type="submit"><i class="bi bi-check2-all"></i> Marcar todas como leídas (<?= $sinLeer ?>)</button>
    </form>
    <?php endif; ?>
</div>

<!-- Lista -->
<div class="cardx auto">
    <div class="ti mb-1">Alertas recientes</div>
    <?php if (!$visibles): ?>
        <div class="text-center py-5">
            <i class="bi bi-check-circle fs-1 text-success"></i>
            <p class="mt-2 mb-0 fw-semibold">Todo en orden</p>
            <p class="text-secondary mb-0" style="font-size:.9rem">No hay alertas <?= $tipo === 'todos' ? '' : 'de este tipo ' ?>en <?= $verTodas ? 'las unidades' : 'tu unidad' ?>.</p>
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
                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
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

<?php layoutFin(true); ?>