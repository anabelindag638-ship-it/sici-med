<?php
/**
 * SICI-MED · entradas.php
 * Alta de lotes. Solo roles con permiso "registrar_entradas" (administrador y personal).
 */
require_once 'conexion.php';
require_once 'layout.php';
requierePermiso('registrar_entradas');

$esAdmin     = puede('ver_todas_unidades');
$unidadVista = unidadActiva();

$flash = $_SESSION['flash'] ?? null;
$old   = $_SESSION['old'] ?? [];
unset($_SESSION['flash'], $_SESSION['old']);

// Medicamentos ya registrados (para autocompletar el nombre)
$mapa = [];
try {
    $st = $pdo->prepare('SELECT DISTINCT clave_producto, nombre_medicamento FROM lotes' . ($unidadVista === null ? '' : ' WHERE clinica = :c') . ' ORDER BY nombre_medicamento');
    $st->execute($unidadVista === null ? [] : [':c' => $unidadVista]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) { $mapa[$f['clave_producto']] = $f['nombre_medicamento']; }
} catch (PDOException $ex) {
    error_log('SICI-MED entradas: ' . $ex->getMessage());
}

$manana = date('Y-m-d', strtotime('+1 day'));
$unidadForm = $old['unidad'] ?? ($unidadVista ?? UNIDADES[0]);

layoutInicio('Entrada de lotes', 'entradas');
encabezado('Entrada de lotes', $esAdmin ? 'Registra el medicamento recibido en la unidad que elijas.' : 'Registra el medicamento recibido para actualizar las existencias de ' . $_SESSION['clinica'] . '.');
?>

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

<div class="cardx auto" style="max-width:920px">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <span class="ti">Datos del lote</span>
        <button type="button" class="btn btn-sm btn-outline-secondary" disabled><i class="bi bi-upc-scan"></i> Escanear con cámara · Pronto</button>
    </div>

    <form action="guardar_lote.php" method="POST" novalidate>
        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
        <div class="row g-3">
            <?php if ($esAdmin): ?>
            <div class="col-12">
                <label class="form-label" for="unidad">Unidad que recibe el lote</label>
                <select class="form-select" id="unidad" name="unidad" required>
                    <?php foreach (UNIDADES as $u): ?>
                        <option value="<?= e($u) ?>" <?= $unidadForm === $u ? 'selected' : '' ?>><?= e($u) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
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

<?php
$js = 'const mapa = ' . json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
    . "const clave = document.getElementById('clave'), nombre = document.getElementById('nombre');"
    . "clave.addEventListener('input', function () { if (mapa[clave.value] && nombre.value.trim() === '') nombre.value = mapa[clave.value]; });";
layoutFin(false, $js);