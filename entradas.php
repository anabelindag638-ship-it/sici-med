<?php
/**
 * SICI-MED · entradas.php
 * Alta de lotes con lector de códigos de barras / QR (cámara), captura manual o foto.
 * Solo roles con permiso "registrar_entradas" (administrador y personal).
 */
require_once 'conexion.php';
require_once 'layout.php';
requierePermiso('registrar_entradas');

$esAdmin     = puede('ver_todas_unidades');
$unidadVista = unidadActiva();

$flash  = $_SESSION['flash'] ?? null;
$old    = $_SESSION['old'] ?? [];
$seguir = !empty($_SESSION['seguir']);          // "Guardar y escanear otro": abre la cámara de nuevo
unset($_SESSION['flash'], $_SESSION['old'], $_SESSION['seguir']);

// Medicamentos ya registrados (para reconocer el código y autocompletar el nombre)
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

<div id="avisoEscaneo" class="alert alert-success d-none" role="status" style="max-width:920px"></div>

<div class="cardx auto" style="max-width:920px">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <span class="ti">Datos del lote</span>
        <div class="d-flex gap-2 flex-wrap">
            <button type="button" id="btnEscanear" class="btn-sici"><i class="bi bi-camera"></i> Escanear con cámara</button>
            <button type="button" id="btnFoto" class="btn-gris"><i class="bi bi-image"></i> Subir foto del código</button>
            <input type="file" id="fotoDirecta" accept="image/*" hidden>
        </div>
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
                       placeholder="Escanéalo o escríbelo" value="<?= e($old['clave'] ?? '') ?>" autocomplete="off">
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
            <button type="submit" name="seguir" value="1" class="btn-gris"><i class="bi bi-upc-scan"></i> Guardar y escanear otro</button>
            <a href="dashboard.php" class="btn-gris">Cancelar</a>
        </div>
    </form>
</div>

<div id="visorFoto" style="display:none"></div>

<!-- Ventana del escáner -->
<div class="modal fade" id="modalEscaner" tabindex="-1" aria-labelledby="escanerTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="escanerTitulo"><i class="bi bi-upc-scan me-1"></i> Escanear código</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div id="visorEscaner" style="width:100%; min-height:260px; background:#0f172a; border-radius:12px; overflow:hidden"></div>
                <p id="estadoEscaner" class="small text-secondary text-center mt-2" role="status">Iniciando la cámara…</p>

                <div id="selectorCamara" class="mb-3 d-none">
                    <label class="form-label" for="camaraSelect">Cámara</label>
                    <select id="camaraSelect" class="form-select form-select-sm"></select>
                </div>

                <hr>
                <label class="form-label" for="codigoManual">¿No lee? Escríbelo a mano</label>
                <div class="input-group">
                    <input id="codigoManual" class="form-control" maxlength="120" placeholder="Ej. 7501234567890" autocomplete="off">
                    <button type="button" id="usarManual" class="btn-sici">Usar</button>
                </div>
                <label class="btn-gris w-100 mt-3 mb-0" for="fotoCodigo" style="cursor:pointer">
                    <i class="bi bi-image"></i> Leer desde una foto
                    <input type="file" id="fotoCodigo" accept="image/*" hidden>
                </label>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="escaner.js"></script>
<?php
ob_start(); ?>
const mapa   = <?= json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const seguir = <?= $seguir ? 'true' : 'false' ?>;
const hoy    = '<?= date('Y-m-d') ?>';
const $id    = function (i) { return document.getElementById(i); };
const clave = $id('clave'), nombre = $id('nombre'), lote = $id('lote'), cantidad = $id('cantidad'), fecha = $id('fecha');

// Si la clave ya existe en esta unidad, se completa el nombre solo
clave.addEventListener('input', function () {
    if (mapa[clave.value] && nombre.value.trim() === '') nombre.value = mapa[clave.value];
});

// Mensaje sobre el formulario (verde = bien, rojo = problema)
function aviso(texto, malo) {
    const caja = $id('avisoEscaneo');
    caja.textContent = texto;
    caja.className = 'alert ' + (malo ? 'alert-danger' : 'alert-success');
}

// Resalta en verde, unos segundos, los campos que llenó el escáner
function marcar(campo) {
    campo.style.borderColor = '#047857';
    campo.style.boxShadow = '0 0 0 .2rem rgba(4,120,87,.15)';
    setTimeout(function () { campo.style.borderColor = ''; campo.style.boxShadow = ''; }, 2500);
}

// Qué hacer con un código leído (cámara, foto o captura manual)
function aplicar(r) {
    const conocido = !!mapa[r.codigo];
    let texto = 'Código leído: ' + r.codigo + '.';

    clave.value = r.codigo; marcar(clave);
    clave.dispatchEvent(new Event('input'));
    if (conocido) { texto += ' Medicamento reconocido: ' + mapa[r.codigo] + '.'; marcar(nombre); }
    else { texto += ' Es un medicamento nuevo en esta unidad: escribe su nombre.'; }

    if (r.lote) { lote.value = r.lote; marcar(lote); texto += ' Lote: ' + r.lote + '.'; }
    if (r.caducidad) {
        const f = r.caducidad.split('-').reverse().join('/');
        if (r.caducidad > hoy) { fecha.value = r.caducidad; marcar(fecha); texto += ' Caducidad: ' + f + '.'; }
        else { texto += ' El código indica una caducidad ya vencida (' + f + '): no se usó.'; }
    }
    aviso(texto + ' Revisa los datos y completa lo que falte.', false);

    // Pasa el cursor al primer campo que falta
    const siguiente = [nombre, lote, cantidad, fecha].find(function (c) { return c.value.trim() === ''; });
    if (siguiente) siguiente.focus();
}

// Si escaner.js no se cargó, se avisa en pantalla en lugar de no hacer nada
function conEscaner(accion) {
    if (typeof SiciEscaner === 'undefined') {
        aviso('No se cargó escaner.js. Guárdalo en la carpeta sici-med, junto a entradas.php, y recarga con Ctrl + F5.', true);
        return;
    }
    accion();
}

$id('btnEscanear').addEventListener('click', function () {
    conEscaner(function () { SiciEscaner.abrir(aplicar); });
});

$id('btnFoto').addEventListener('click', function () { $id('fotoDirecta').click(); });
$id('fotoDirecta').addEventListener('change', function () {
    const archivo = this.files && this.files[0];
    this.value = '';
    if (!archivo) return;
    conEscaner(function () {
        aviso('Leyendo la foto…', false);
        SiciEscaner.leerFoto(archivo, aplicar, function (mensaje) { aviso(mensaje, true); });
    });
});

if (seguir) { setTimeout(function () { conEscaner(function () { SiciEscaner.abrir(aplicar); }); }, 500); }
<?php
$js = ob_get_clean();
layoutFin(false, $js);