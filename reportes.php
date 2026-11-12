<?php
/**
 * SICI-MED · reportes.php
 * Reportes de inventario, próximos a caducar, salidas y mermas.
 * Se pueden ver en pantalla, exportar a Excel (CSV) e imprimir / guardar como PDF.
 * El administrador elige la unidad (o todas); el personal solo ve la suya.
 */
require_once 'conexion.php';
require_once 'layout.php';
requierePermiso('ver_reportes');

const TIPOS_REPORTE = [
    'inventario'  => 'Inventario actual',
    'por_caducar' => 'Próximos a caducar',
    'salidas'     => 'Salidas de lotes',
    'mermas'      => 'Mermas',
];

/* ---------- Filtros ---------- */
$esAdmin = puede('ver_todas_unidades');
$tipo    = $_GET['tipo'] ?? 'inventario';
if (!isset(TIPOS_REPORTE[$tipo])) { $tipo = 'inventario'; }

if ($esAdmin) {
    $u = $_GET['unidad'] ?? ($_SESSION['unidad_vista'] ?? '');
    $unidad = in_array($u, UNIDADES, true) ? $u : null;      // null = todas
} else {
    $unidad = $_SESSION['clinica'];
}

function fechaValida($f, $por) {
    $d = DateTime::createFromFormat('Y-m-d', (string) $f);
    return ($d && $d->format('Y-m-d') === $f) ? $f : $por;
}
$desde = fechaValida($_GET['desde'] ?? '', date('Y-m-01'));
$hasta = fechaValida($_GET['hasta'] ?? '', date('Y-m-d'));
if ($desde > $hasta) { [$desde, $hasta] = [$hasta, $desde]; }
$dias = (int) ($_GET['dias'] ?? 90);
if (!in_array($dias, [30, 60, 90, 180], true)) { $dias = 90; }

$hoy = date('Y-m-d');

function estadoTexto($d) {
    if ($d < 0)   return 'Vencido';
    if ($d <= 30) return 'Crítico';
    if ($d <= 90) return 'Próximo a vencer';
    return 'Óptimo';
}

/* ---------- Datos del reporte ----------
 * Devuelve: columnas, filas (texto ya formateado), resumen [[etiqueta, valor, clase]], grafica [etiqueta => número] */
function generarReporte(PDO $pdo, $tipo, $unidad, $desde, $hasta, $dias, $hoy) {
    $todas   = ($unidad === null);
    $wU      = $todas ? '1 = 1' : 'clinica = :c';
    $pU      = $todas ? [] : [':c' => $unidad];
    $r = ['columnas' => [], 'filas' => [], 'resumen' => [], 'grafica' => null];

    if ($tipo === 'inventario' || $tipo === 'por_caducar') {
        $where = "$wU AND cantidad > 0";
        $p = $pU;
        if ($tipo === 'por_caducar') {
            $where .= ' AND fecha_caducidad <= :lim';
            $p[':lim'] = date('Y-m-d', strtotime("+$dias days"));
        }
        $st = $pdo->prepare("SELECT clinica, clave_producto, nombre_medicamento, numero_lote, cantidad, fecha_caducidad
                             FROM lotes WHERE $where ORDER BY fecha_caducidad ASC, nombre_medicamento ASC");
        $st->execute($p);
        $datos = $st->fetchAll(PDO::FETCH_ASSOC);

        $r['columnas'] = array_merge($todas ? ['Unidad'] : [], ['Clave', 'Medicamento', 'No. lote', 'Existencia', 'Caducidad', 'Días', 'Estado']);
        $piezas = 0; $venc = 0; $crit = 0;
        foreach ($datos as $l) {
            $d = diasRestantes($l['fecha_caducidad']);
            $piezas += (int) $l['cantidad'];
            if ($d < 0) $venc++; elseif ($d <= 30) $crit++;
            $r['filas'][] = array_merge($todas ? [$l['clinica']] : [], [
                $l['clave_producto'], $l['nombre_medicamento'], $l['numero_lote'], (int) $l['cantidad'],
                fechaMx($l['fecha_caducidad']), textoDias($d), estadoTexto($d),
            ]);
        }
        $r['resumen'] = [
            ['Lotes', count($datos), ''],
            ['Piezas', $piezas, ''],
            ['Vencidos', $venc, $venc ? 'text-danger' : ''],
            ['Críticos (≤ 30 días)', $crit, $crit ? 'text-danger' : ''],
        ];
        return $r;
    }

    // Salidas y mermas (desde la tabla salidas)
    $where = "$wU AND creado_en >= :d AND creado_en < :h";
    $p = $pU + [':d' => $desde . ' 00:00:00', ':h' => date('Y-m-d', strtotime($hasta . ' +1 day')) . ' 00:00:00'];
    if ($tipo === 'mermas') {
        $marcas = [];
        foreach (MOTIVOS_MERMA as $i => $m) { $marcas[] = ':m' . $i; $p[':m' . $i] = $m; }
        $where .= ' AND motivo IN (' . implode(',', $marcas) . ')';
    }
    $st = $pdo->prepare("SELECT creado_en, clinica, nombre_medicamento, numero_lote, cantidad, motivo, destino, observaciones, usuario_nombre
                         FROM salidas WHERE $where ORDER BY creado_en DESC, id DESC");
    $st->execute($p);
    $datos = $st->fetchAll(PDO::FETCH_ASSOC);

    $r['columnas'] = array_merge(['Fecha y hora'], $todas ? ['Unidad'] : [], ['Medicamento', 'No. lote', 'Piezas', 'Motivo', 'Destino', 'Observaciones', 'Registró']);
    $piezas = 0; $porMotivo = [];
    foreach ($datos as $s) {
        $piezas += (int) $s['cantidad'];
        $porMotivo[$s['motivo']] = ($porMotivo[$s['motivo']] ?? 0) + (int) $s['cantidad'];
        $r['filas'][] = array_merge([fechaHoraMx($s['creado_en'])], $todas ? [$s['clinica']] : [], [
            $s['nombre_medicamento'], $s['numero_lote'], (int) $s['cantidad'],
            MOTIVOS_SALIDA[$s['motivo']] ?? $s['motivo'], $s['destino'] ?? '', $s['observaciones'] ?? '', $s['usuario_nombre'],
        ]);
    }
    arsort($porMotivo);
    $grafica = [];
    foreach ($porMotivo as $m => $n) { $grafica[MOTIVOS_SALIDA[$m] ?? $m] = $n; }
    $r['grafica'] = $grafica;

    if ($tipo === 'mermas') {
        $r['resumen'] = [
            ['Registros de merma', count($datos), ''],
            ['Piezas perdidas', $piezas, $piezas ? 'text-danger' : ''],
            ['Motivo principal', $grafica ? array_key_first($grafica) : '—', ''],
        ];
    } else {
        $disp = $porMotivo['dispensacion'] ?? 0;
        $trans = $porMotivo['transferencia'] ?? 0;
        $mer = 0; foreach (MOTIVOS_MERMA as $m) { $mer += $porMotivo[$m] ?? 0; }
        $r['resumen'] = [
            ['Movimientos', count($datos), ''],
            ['Piezas dispensadas', $disp, ''],
            ['Piezas transferidas', $trans, ''],
            ['Piezas en merma', $mer, $mer ? 'text-danger' : ''],
        ];
    }
    return $r;
}

$rep = ['columnas' => [], 'filas' => [], 'resumen' => [], 'grafica' => null];
$error = null;
try {
    $rep = generarReporte($pdo, $tipo, $unidad, $desde, $hasta, $dias, $hoy);
} catch (PDOException $ex) {
    error_log('SICI-MED reportes: ' . $ex->getMessage());
    $error = ($ex->getCode() === '42S02')
        ? 'Falta crear la tabla de salidas: ejecuta salidas.sql en phpMyAdmin y recarga esta página.'
        : 'No se pudo generar el reporte. Intenta de nuevo en un momento.';
}

/* ---------- Texto del periodo / filtros (se usa en pantalla, en el PDF y en el CSV) ---------- */
$nombreUnidad = $unidad ?? 'Todas las unidades';
if ($tipo === 'por_caducar')                         $periodo = 'Lotes que vencen en ' . $dias . ' días o menos (incluye vencidos)';
elseif ($tipo === 'salidas' || $tipo === 'mermas')   $periodo = 'Del ' . fechaMx($desde) . ' al ' . fechaMx($hasta);
else                                                 $periodo = 'Existencias al ' . fechaMx($hoy);

/* ---------- Exportar a Excel (CSV) ---------- */
if (($_GET['exportar'] ?? '') === 'csv' && !$error) {
    $archivo = 'SICI-MED_' . $tipo . '_' . date('Ymd') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $archivo . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");                                   // para que Excel respete los acentos
    fputcsv($out, ['SICI-MED · ' . TIPOS_REPORTE[$tipo]], ';');
    fputcsv($out, [$nombreUnidad . ' · ' . $periodo], ';');
    fputcsv($out, ['Generado el ' . date('d/m/Y H:i') . ' por ' . $_SESSION['user']], ';');
    fputcsv($out, [], ';');
    fputcsv($out, $rep['columnas'], ';');
    foreach ($rep['filas'] as $f) {
        // Evita que Excel interprete como fórmula un texto que empiece con = + - @
        $f = array_map(function ($v) { return (is_string($v) && preg_match('/^[=+\-@]/', $v)) ? "'" . $v : $v; }, $f);
        fputcsv($out, $f, ';');
    }
    fclose($out);
    exit();
}

$maxFilas = 500;
$qs = function ($extra = []) use ($tipo, $unidad, $desde, $hasta, $dias, $esAdmin) {
    $d = ['tipo' => $tipo, 'desde' => $desde, 'hasta' => $hasta, 'dias' => $dias];
    if ($esAdmin) { $d['unidad'] = $unidad ?? ''; }
    return http_build_query($extra + $d);
};

layoutInicio('Reportes', 'reportes');
?>
<div class="no-print"><?php encabezado('Generación de reportes', 'Elige el tipo, la unidad y el periodo. Expórtalo a Excel o imprímelo como PDF.'); ?></div>

<!-- Filtros -->
<form method="get" class="cardx auto mb-4 no-print" id="formFiltros">
    <div class="row g-3 align-items-end">
        <div class="col-md-6 col-lg-3">
            <label class="form-label" for="tipo">Tipo de reporte</label>
            <select class="form-select" id="tipo" name="tipo">
                <?php foreach (TIPOS_REPORTE as $k => $t): ?><option value="<?= e($k) ?>" <?= $k === $tipo ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
            </select>
        </div>
        <?php if ($esAdmin): ?>
        <div class="col-md-6 col-lg-3">
            <label class="form-label" for="unidad">Unidad</label>
            <select class="form-select" id="unidad" name="unidad">
                <option value="">Todas las unidades</option>
                <?php foreach (UNIDADES as $u): ?><option value="<?= e($u) ?>" <?= $u === $unidad ? 'selected' : '' ?>><?= e($u) ?></option><?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="col-6 col-lg-2 f-fechas">
            <label class="form-label" for="desde">Desde</label>
            <input class="form-control" type="date" id="desde" name="desde" value="<?= e($desde) ?>" max="<?= e($hoy) ?>">
        </div>
        <div class="col-6 col-lg-2 f-fechas">
            <label class="form-label" for="hasta">Hasta</label>
            <input class="form-control" type="date" id="hasta" name="hasta" value="<?= e($hasta) ?>" max="<?= e($hoy) ?>">
        </div>
        <div class="col-md-6 col-lg-2 f-dias">
            <label class="form-label" for="dias">Vencen en</label>
            <select class="form-select" id="dias" name="dias">
                <?php foreach ([30, 60, 90, 180] as $d): ?><option value="<?= $d ?>" <?= $d === $dias ? 'selected' : '' ?>><?= $d ?> días o menos</option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-auto"><button class="btn-sici" type="submit"><i class="bi bi-funnel"></i> Generar</button></div>
    </div>
</form>

<?php if ($error): ?>
    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
<?php else: ?>

<!-- Encabezado que solo aparece al imprimir -->
<div class="solo-print">
    <h2 style="margin:0">SICI-MED · <?= e(TIPOS_REPORTE[$tipo]) ?></h2>
    <div><?= e($nombreUnidad) ?> · <?= e($periodo) ?></div>
    <small>Generado el <?= e(date('d/m/Y H:i')) ?> por <?= e($_SESSION['user']) ?> (<?= e(ROLES[rolActual()]) ?>)</small>
</div>

<!-- Resumen -->
<div class="row g-3 mb-4">
    <?php foreach ($rep['resumen'] as [$etq, $val, $cls]): ?>
        <div class="col-6 col-lg"><div class="cardx stat"><small><?= e($etq) ?></small>
            <h3 class="<?= e($cls) ?>" style="<?= is_string($val) ? 'font-size:1.2rem' : '' ?>"><?= is_int($val) ? number_format($val) : e($val) ?></h3></div></div>
    <?php endforeach; ?>
</div>

<div class="cardx auto">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <span class="ti">Vista previa · <?= e(TIPOS_REPORTE[$tipo]) ?> <small class="text-secondary fw-normal">(<?= e($nombreUnidad) ?> · <?= e($periodo) ?>)</small></span>
        <div class="d-flex gap-2 flex-wrap no-print">
            <a class="btn-sici" href="reportes.php?<?= e($qs(['exportar' => 'csv'])) ?>"><i class="bi bi-file-earmark-excel"></i> Exportar a Excel</a>
            <button type="button" class="btn-gris" onclick="window.print()"><i class="bi bi-file-earmark-pdf"></i> Imprimir / PDF</button>
        </div>
    </div>

    <?php if ($rep['grafica']): $max = max($rep['grafica']); ?>
        <div class="mb-4" style="max-width:640px">
            <b style="font-size:.85rem">Piezas por motivo</b>
            <div class="mt-2">
            <?php foreach ($rep['grafica'] as $etq => $n): ?>
                <div class="hbar"><span class="et"><?= e($etq) ?></span>
                    <span class="bar"><i style="width:<?= $max ? round($n * 100 / $max) : 0 ?>%"></i></span>
                    <span class="n"><?= number_format($n) ?></span></div>
            <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$rep['filas']): ?>
        <div class="text-center py-5">
            <i class="bi bi-clipboard-data fs-1 text-secondary"></i>
            <p class="mt-2 mb-0 text-secondary">No hay datos para este reporte con los filtros elegidos.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-hover t mb-0">
                <thead><tr><?php foreach ($rep['columnas'] as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach (array_slice($rep['filas'], 0, $maxFilas) as $fila): ?>
                    <tr><?php foreach ($fila as $v): ?><td><?= is_int($v) ? number_format($v) : e($v) ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <small class="text-secondary d-block mt-2">
            <?= count($rep['filas']) ?> registro(s).
            <?= count($rep['filas']) > $maxFilas ? 'En pantalla se muestran los primeros ' . $maxFilas . '; el archivo de Excel trae todos.' : '' ?>
        </small>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php
$js = <<<'JS'
(function () {
    var tipo = document.getElementById('tipo');
    function ajustar() {
        var t = tipo.value;
        document.querySelectorAll('.f-fechas').forEach(function (e) { e.style.display = (t === 'salidas' || t === 'mermas') ? '' : 'none'; });
        document.querySelectorAll('.f-dias').forEach(function (e) { e.style.display = (t === 'por_caducar') ? '' : 'none'; });
    }
    tipo.addEventListener('change', ajustar);
    ajustar();
})();
JS;
layoutFin(false, $js);