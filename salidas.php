<?php
/**
 * SICI-MED · salidas.php
 * Salida de lotes: se busca el medicamento (escribiendo, con cámara o con foto), se elige el lote
 * y se registra la cantidad y el motivo. Los lotes se listan en orden FEFO (primero el que caduca antes).
 * Roles con permiso "registrar_salidas" (administrador y personal).
 */
require_once 'conexion.php';
require_once 'layout.php';
requierePermiso('registrar_salidas');

$esAdmin = puede('ver_todas_unidades');
if ($esAdmin) {
    $pedida = $_GET['unidad'] ?? ($_SESSION['unidad_vista'] ?? '');
    $unidad = in_array($pedida, UNIDADES, true) ? $pedida : UNIDADES[0];
} else {
    $unidad = $_SESSION['clinica'];
}

$q        = mb_substr(trim($_GET['q'] ?? ''), 0, 60);
$soloVenc = !empty($_GET['vencidos']);
$hoy      = date('Y-m-d');

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$lotes = []; $fefo = []; $recientes = []; $aviso = null;
try {
    // Lotes con existencia (con búsqueda opcional)
    $where = ['clinica = :c', 'cantidad > 0'];
    $p = [':c' => $unidad];
    if ($q !== '') {
        $where[] = '(nombre_medicamento LIKE :q1 OR clave_producto LIKE :q2 OR numero_lote LIKE :q3)';
        $p[':q1'] = $p[':q2'] = $p[':q3'] = '%' . $q . '%';
    }
    if ($soloVenc) { $where[] = 'fecha_caducidad < :h'; $p[':h'] = $hoy; }
    $st = $pdo->prepare('SELECT clave_producto, nombre_medicamento, numero_lote, cantidad, fecha_caducidad FROM lotes WHERE '
        . implode(' AND ', $where) . ' ORDER BY nombre_medicamento, fecha_caducidad LIMIT 60');
    $st->execute($p);
    $lotes = $st->fetchAll(PDO::FETCH_ASSOC);

    // FEFO: por cada clave, el lote vigente que caduca primero
    $st = $pdo->prepare('SELECT clave_producto, numero_lote FROM lotes WHERE clinica = :c AND cantidad > 0 AND fecha_caducidad >= :h ORDER BY fecha_caducidad DESC');
    $st->execute([':c' => $unidad, ':h' => $hoy]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) { $fefo[$f['clave_producto']] = $f['numero_lote']; } // el último en escribirse es el más próximo

    // Últimas salidas de la unidad
    $st = $pdo->prepare('SELECT creado_en, nombre_medicamento, numero_lote, cantidad, motivo, destino, usuario_nombre
                         FROM salidas WHERE clinica = :c ORDER BY creado_en DESC, id DESC LIMIT 8');
    $st->execute([':c' => $unidad]);
    $recientes = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    error_log('SICI-MED salidas: ' . $ex->getMessage());
    $aviso = ($ex->getCode() === '42S02')
        ? 'Falta crear la tabla de salidas: ejecuta salidas.sql en phpMyAdmin y recarga esta página.'
        : 'No se pudo consultar el inventario. Intenta de nuevo en un momento.';
}

$otrasUnidades = array_values(array_filter(UNIDADES, function ($u) use ($unidad) { return $u !== $unidad; }));

layoutInicio('Salida de lotes', 'salidas');
encabezado('Salida de lotes', 'Busca el medicamento, elige el lote y registra cuántas piezas salen de ' . $unidad . '.');
?>

<div class="tabs d-flex gap-2 mb-3">
    <a href="entradas.php">Entrada</a>
    <a class="on" href="salidas.php">Salida</a>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['tipo'] === 'ok' ? 'success' : 'danger' ?>" role="alert"><?= e($flash['msg']) ?></div>
<?php endif; ?>
<?php if ($aviso): ?>
    <div class="alert alert-danger" role="alert"><?= e($aviso) ?></div>
<?php endif; ?>
<div id="avisoEscaneo" class="alert d-none" role="status"></div>

<!-- Buscar -->
<div class="cardx auto mb-4">
    <form method="get" id="formBuscar" class="row g-3 align-items-end" role="search">
        <?php if ($esAdmin): ?>
        <div class="col-lg-4">
            <label class="form-label" for="unidad">Unidad</label>
            <select class="form-select" id="unidad" name="unidad" onchange="this.form.submit()">
                <?php foreach (UNIDADES as $u): ?><option value="<?= e($u) ?>" <?= $u === $unidad ? 'selected' : '' ?>><?= e($u) ?></option><?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="col">
            <label class="form-label" for="q">Medicamento, clave o lote</label>
            <input class="form-control" id="q" name="q" value="<?= e($q) ?>" maxlength="60" placeholder="Escribe o escanea el código de barras" autocomplete="off">
        </div>
        <div class="col-lg-auto d-flex gap-2 flex-wrap">
            <button class="btn-sici" type="submit"><i class="bi bi-search"></i> Buscar</button>
            <button class="btn-gris" type="button" id="btnEscanear"><i class="bi bi-camera"></i> Escanear</button>
            <button class="btn-gris" type="button" id="btnFoto"><i class="bi bi-image"></i> Foto</button>
            <input type="file" id="fotoDirecta" accept="image/*" hidden>
        </div>
        <div class="col-12 chips d-flex gap-2 flex-wrap">
            <a class="<?= $soloVenc ? '' : 'on' ?>" href="salidas.php?<?= e(http_build_query(array_filter(['unidad' => $esAdmin ? $unidad : '', 'q' => $q]))) ?>">Todos los lotes</a>
            <a class="<?= $soloVenc ? 'on' : '' ?>" href="salidas.php?<?= e(http_build_query(array_filter(['unidad' => $esAdmin ? $unidad : '', 'q' => $q, 'vencidos' => 1]))) ?>">Solo vencidos</a>
        </div>
        <?php if ($soloVenc): ?><input type="hidden" name="vencidos" value="1"><?php endif; ?>
    </form>
</div>

<!-- Lotes disponibles -->
<div class="cardx auto mb-4">
    <div class="ti mb-1"><?= $soloVenc ? 'Lotes vencidos con existencia' : 'Lotes disponibles' ?> (orden FEFO)</div>
    <p class="text-secondary small mb-3">FEFO: el lote que caduca primero debe salir primero. <?= $soloVenc ? 'Los vencidos solo pueden darse de baja como «Merma: caducado».' : '' ?></p>

    <?php if (!$lotes): ?>
        <div class="text-center py-4">
            <i class="bi bi-inbox fs-1 text-secondary"></i>
            <p class="mt-2 mb-0 text-secondary"><?= $soloVenc ? 'No hay lotes vencidos con existencia. ¡Todo en orden!' : 'No se encontraron lotes con existencia' . ($q !== '' ? ' para «' . e($q) . '»' : ' en esta unidad') . '.' ?></p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover t mb-0">
                <thead><tr><th>Clave</th><th>Medicamento</th><th>No. lote</th><th class="text-end">Existencia</th><th>Caducidad</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($lotes as $l):
                    $dias = diasRestantes($l['fecha_caducidad']);
                    $venc = $dias < 0;
                    $clase = $venc ? 'b-r' : ($dias <= 30 ? 'b-r' : ($dias <= 90 ? 'b-y' : 'b-g'));
                    $txt   = $venc ? 'Vencido' : ($dias <= 30 ? 'Crítico' : ($dias <= 90 ? 'Próximo a vencer' : 'Óptimo'));
                    $esPrimero = !$venc && (($fefo[$l['clave_producto']] ?? '') === $l['numero_lote']); ?>
                    <tr class="<?= $venc ? 'venc' : '' ?>">
                        <td class="text-secondary fw-semibold"><?= e($l['clave_producto']) ?></td>
                        <td class="fw-bold"><?= e($l['nombre_medicamento']) ?></td>
                        <td><code class="text-dark bg-light px-2 py-1 rounded"><?= e($l['numero_lote']) ?></code>
                            <?php if ($esPrimero): ?><span class="b b-b ms-1" title="Es el que caduca primero">Sale primero</span><?php endif; ?></td>
                        <td class="text-end fw-semibold"><?= number_format((int) $l['cantidad']) ?> pzas</td>
                        <td><?= e(fechaMx($l['fecha_caducidad'])) ?><br><small class="dias-s <?= $venc || $dias <= 30 ? 'd-r' : ($dias <= 90 ? 'd-y' : 'd-g') ?>"><?= e(textoDias($dias)) ?></small></td>
                        <td><span class="b <?= $clase ?>"><?= $txt ?></span></td>
                        <td class="text-end">
                            <button type="button" class="btn-sici btn-salida" style="padding:.45rem .9rem"
                                    data-bs-toggle="modal" data-bs-target="#modalSalida"
                                    data-clave="<?= e($l['clave_producto']) ?>" data-nombre="<?= e($l['nombre_medicamento']) ?>"
                                    data-lote="<?= e($l['numero_lote']) ?>" data-fecha="<?= e(substr($l['fecha_caducidad'], 0, 10)) ?>"
                                    data-existe="<?= (int) $l['cantidad'] ?>" data-venc="<?= $venc ? 1 : 0 ?>"
                                    data-fefo="<?= e($venc ? '' : ($fefo[$l['clave_producto']] ?? '')) ?>">
                                <i class="bi bi-box-arrow-up"></i> Dar salida
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (count($lotes) >= 60): ?><small class="text-secondary d-block mt-2">Se muestran los primeros 60. Afina la búsqueda para ver otros.</small><?php endif; ?>
    <?php endif; ?>
</div>

<!-- Últimas salidas -->
<div class="cardx auto">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <span class="ti">Últimas salidas de esta unidad</span>
        <a class="btn-gris" href="reportes.php?tipo=salidas"><i class="bi bi-file-earmark-bar-graph"></i> Ver reporte completo</a>
    </div>
    <?php if (!$recientes): ?>
        <p class="text-secondary small mb-0">Aún no hay salidas registradas.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm t mb-0">
                <thead><tr><th>Fecha</th><th>Medicamento</th><th>Lote</th><th class="text-end">Piezas</th><th>Motivo</th><th>Registró</th></tr></thead>
                <tbody>
                <?php foreach ($recientes as $r): ?>
                    <tr>
                        <td class="small"><?= e(fechaHoraMx($r['creado_en'])) ?></td>
                        <td class="fw-semibold"><?= e($r['nombre_medicamento']) ?></td>
                        <td><code><?= e($r['numero_lote']) ?></code></td>
                        <td class="text-end"><?= number_format((int) $r['cantidad']) ?></td>
                        <td class="small"><?= e(MOTIVOS_SALIDA[$r['motivo']] ?? $r['motivo']) ?><?= $r['destino'] ? ' → ' . e($r['destino']) : '' ?></td>
                        <td class="small"><?= e($r['usuario_nombre']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Ventana: registrar la salida de un lote -->
<div class="modal fade" id="modalSalida" tabindex="-1" aria-labelledby="salidaTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="guardar_salida.php" novalidate autocomplete="off">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="unidad" value="<?= e($unidad) ?>">
            <input type="hidden" name="q" value="<?= e($q) ?>">
            <input type="hidden" name="clave_producto" id="s_clave">
            <input type="hidden" name="numero_lote" id="s_lote">
            <input type="hidden" name="fecha_caducidad" id="s_fecha">
            <div class="modal-header">
                <h5 class="modal-title" id="salidaTitulo">Dar salida</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3"><strong id="s_nombre"></strong><br><small class="text-secondary" id="s_detalle"></small></p>
                <div class="alert alert-warning py-2 small d-none" id="s_fefo" role="alert"></div>
                <div class="alert alert-danger py-2 small d-none" id="s_venc" role="alert"><i class="bi bi-exclamation-triangle me-1"></i>Este lote ya venció: solo puede darse de baja como merma por caducidad.</div>

                <label class="form-label" for="s_cantidad">Piezas que salen</label>
                <input class="form-control mb-1" type="number" id="s_cantidad" name="cantidad" min="1" required>
                <div class="form-text mb-3" id="s_ayuda"></div>

                <label class="form-label" for="s_motivo">Motivo</label>
                <select class="form-select mb-3" id="s_motivo" name="motivo" required></select>

                <div id="s_destino_caja" class="d-none mb-3">
                    <label class="form-label" for="s_destino">Unidad destino</label>
                    <select class="form-select" id="s_destino" name="destino">
                        <?php foreach ($otrasUnidades as $u): ?><option value="<?= e($u) ?>"><?= e($u) ?></option><?php endforeach; ?>
                    </select>
                    <div class="form-text">El lote se suma automáticamente al inventario de esa unidad.</div>
                </div>

                <label class="form-label" for="s_obs">Observaciones (opcional)</label>
                <input class="form-control" id="s_obs" name="observaciones" maxlength="255" placeholder="Ej. receta, folio o detalle del daño">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-gris" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn-sici"><i class="bi bi-check2-circle"></i> Registrar salida</button>
            </div>
        </form>
    </div>
</div>

<!-- Ventana del escáner -->
<div id="visorFoto" style="display:none"></div>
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
<script>
/**
 * SICI-MED · escaner.js
 * Lector de códigos de barras y QR con la cámara (usa la librería html5-qrcode).
 * Uso:  SiciEscaner.abrir(function (r) { ... });
 *       r = { codigo, lote, caducidad, crudo }   (lote y caducidad solo si el código es GS1)
 */
(function () {
    'use strict';

    var lector = null;      // instancia de Html5Qrcode
    var activo = false;     // ¿la cámara está encendida?
    var alResultado = null; // función que recibe el resultado
    var CLAVE_VALIDA = /^[A-Za-z0-9._-]{1,30}$/;

    function el(id) { return document.getElementById(id); }

    function mensaje(texto, malo) {
        var p = el('estadoEscaner');
        p.textContent = texto;
        p.className = 'small text-center mt-2 ' + (malo ? 'text-danger fw-semibold' : 'text-secondary');
    }

    function formatos() {
        var F = Html5QrcodeSupportedFormats;
        return [F.QR_CODE, F.EAN_13, F.EAN_8, F.CODE_128, F.CODE_39, F.UPC_A, F.UPC_E, F.ITF, F.DATA_MATRIX];
    }

    function nuevoLector() {
        return new Html5Qrcode('visorEscaner', {
            formatsToSupport: formatos(),
            experimentalFeatures: { useBarCodeDetectorIfSupported: true },
            verbose: false
        });
    }

    /* Pitido corto y vibración al leer un código */
    function pitido() {
        try {
            var A = window.AudioContext || window.webkitAudioContext;
            var c = new A(), o = c.createOscillator(), g = c.createGain();
            o.type = 'sine'; o.frequency.value = 880; g.gain.value = 0.15;
            o.connect(g); g.connect(c.destination); o.start();
            setTimeout(function () { o.stop(); c.close(); }, 140);
        } catch (e) { /* sin audio: no pasa nada */ }
        if (navigator.vibrate) { navigator.vibrate(80); }
    }

    /* ---------- GS1: muchos empaques de medicamentos traen GTIN, caducidad (17) y lote (10) ---------- */
    function leerGS1(texto) {
        var t = texto.replace(/^\](d2|C1|Q3)/, '');
        var r = {}, m;
        if (/\(\d{2,4}\)/.test(t)) {                       // formato (01)xxxxxxxxxxxxxx(17)AAMMDD(10)LOTE
            var re = /\((\d{2,4})\)([^(]*)/g;
            while ((m = re.exec(t)) !== null) { r[m[1]] = m[2]; }
        } else {                                           // formato corrido; el lote termina con el separador GS
            var i = 0;
            while (i < t.length) {
                var ai = t.substr(i, 2);
                if (ai === '01') { r['01'] = t.substr(i + 2, 14); i += 16; }
                else if (ai === '17') { r['17'] = t.substr(i + 2, 6); i += 8; }
                else if (ai === '10' || ai === '21') {
                    var j = t.indexOf('\x1d', i + 2);
                    if (j < 0) { j = t.length; }
                    r[ai] = t.substring(i + 2, j); i = j + 1;
                } else { break; }
            }
        }
        return (r['01'] && /^\d{14}$/.test(r['01'])) ? r : null;
    }

    function fechaGS1(aammdd) {
        if (!/^\d{6}$/.test(aammdd || '')) { return ''; }
        var y = 2000 + parseInt(aammdd.slice(0, 2), 10);
        var mes = parseInt(aammdd.slice(2, 4), 10);
        var dia = parseInt(aammdd.slice(4, 6), 10);
        if (mes < 1 || mes > 12) { return ''; }
        if (dia === 0) { dia = new Date(y, mes, 0).getDate(); }   // día 00 = último día del mes
        return y + '-' + ('0' + mes).slice(-2) + '-' + ('0' + dia).slice(-2);
    }

    function interpretar(texto) {
        var t = String(texto).trim();
        var g = leerGS1(t);
        var r = { codigo: t, lote: '', caducidad: '', crudo: t };
        if (g) {
            var gtin = g['01'];
            r.codigo = gtin.charAt(0) === '0' ? gtin.slice(1) : gtin;   // GTIN-14 → EAN-13
            r.lote = (g['10'] || '').replace(/[^A-Za-z0-9._\/-]/g, '').slice(0, 40);
            r.caducidad = fechaGS1(g['17']);
        }
        r.valido = CLAVE_VALIDA.test(r.codigo);
        return r;
    }

    /* ---------- Cámara ---------- */
    function detener() {
        if (!lector) { return Promise.resolve(); }
        var l = lector, estabaActivo = activo;
        lector = null; activo = false;
        var p = estabaActivo ? l.stop() : Promise.resolve();
        return p.catch(function () {}).then(function () { try { l.clear(); } catch (e) {} });
    }

    function textoError(err) {
        var s = String((err && (err.name || err.message)) || err);
        if (/NotAllowed|Permission/i.test(s)) { return 'Bloqueaste el permiso de la cámara. Permítelo en el candado de la barra de direcciones, o usa la captura manual.'; }
        if (/NotFound|Devices/i.test(s))      { return 'No se encontró ninguna cámara en este equipo. Usa la captura manual o una foto del código.'; }
        if (/NotReadable|TrackStart|in use/i.test(s)) { return 'La cámara está siendo usada por otra aplicación. Ciérrala e intenta de nuevo.'; }
        return 'No se pudo abrir la cámara. Usa la captura manual o una foto del código.';
    }

    /* ---------- Elección de cámara: en el celular solo «Trasera» y «Frontal» ---------- */
    function esFrontal(c) { return /front|frontal|user|facetime/i.test(c.label || ''); }
    function esTrasera(c) { return /back|rear|trasera|environment/i.test(c.label || ''); }

    /* De las traseras, la principal: «Back Camera», luego Triple, luego Dual. Las ultra gran angular y los teleobjetivos no enfocan bien de cerca. */
    function mejorTrasera(tr) {
        var mejor = null, mp = -1;
        tr.forEach(function (c) {
            var l = c.label || '', p;
            if (/ultra|tele/i.test(l)) { p = 0; }
            else if (/^back camera$/i.test(l.trim())) { p = 4; }
            else if (/triple/i.test(l)) { p = 3; }
            else if (/dual(?!\s*wide)/i.test(l)) { p = 2; }
            else { p = 1; }
            if (p > mp) { mp = p; mejor = c; }
        });
        return mejor;
    }

    function llenarCamaras(modo, yaForzada) {
        Html5Qrcode.getCameras().then(function (cams) {
            var box = el('selectorCamara'), sel = el('camaraSelect');
            if (!cams || cams.length < 2) { box.classList.add('d-none'); return; }
            var actual = '';
            try { actual = lector.getRunningTrackSettings().deviceId || ''; } catch (e) {}
            var fr = cams.filter(esFrontal), tr = cams.filter(esTrasera);
            sel.innerHTML = '';
            if (fr.length && tr.length) {                       // celular o tablet: solo trasera y frontal
                if (modo === 'trasera' && !yaForzada) {
                    var cur = cams.filter(function (c) { return c.id === actual; })[0];
                    var mej = mejorTrasera(tr);
                    if (cur && /ultra|tele/i.test(cur.label || '') && mej && mej.id !== actual) { iniciar('trasera', mej.id); return; }
                }
                [['trasera', 'Cámara trasera'], ['frontal', 'Cámara frontal']].forEach(function (p) {
                    var o = document.createElement('option');
                    o.value = p[0]; o.textContent = p[1];
                    if (p[0] === modo) { o.selected = true; }
                    sel.appendChild(o);
                });
            } else {                                            // computadora: sus cámaras con su nombre
                cams.forEach(function (c, i) {
                    var o = document.createElement('option');
                    o.value = c.id; o.textContent = c.label || ('Cámara ' + (i + 1));
                    if (c.id === actual) { o.selected = true; }
                    sel.appendChild(o);
                });
            }
            box.classList.remove('d-none');
        }).catch(function () {});
    }

    /* modo: 'trasera' (por defecto), 'frontal' o el id de una cámara; idForzado: id de la trasera principal */
    function iniciar(modo, idForzado) {
        if (typeof Html5Qrcode === 'undefined') {
            mensaje('No se pudo cargar el lector (¿sin internet?). Usa la captura manual.', true);
            return Promise.resolve();
        }
        modo = modo || 'trasera';
        return detener().then(function () {
            lector = nuevoLector();
            var camara, vc = { width: { ideal: 1920 }, height: { ideal: 1080 } };
            var id = idForzado || ((modo !== 'trasera' && modo !== 'frontal') ? modo : '');
            if (id)                      { camara = { deviceId: { exact: id } }; vc.deviceId = { exact: id }; }
            else if (modo === 'frontal') { camara = { facingMode: 'user' };        vc.facingMode = 'user'; }
            else                         { camara = { facingMode: 'environment' }; vc.facingMode = 'environment'; }
            var cfg = { fps: 15, videoConstraints: vc, qrbox: function (w, h) {
                return { width: Math.floor(w * 0.9), height: Math.floor(h * 0.6) };
            } };
            return lector.start(camara, cfg, function (texto) { recibido(texto); }, function () {});
        }).then(function () {
            activo = true;
            mensaje('Apunta la cámara al código de barras o QR del empaque.');
            llenarCamaras(modo, !!idForzado);
        }).catch(function (err) {
            activo = false;
            mensaje(textoError(err), true);
        });
    }

    function cerrarModal() {
        var inst = bootstrap.Modal.getInstance(el('modalEscaner'));
        if (inst) { inst.hide(); }
    }

    function recibido(texto) {
        if (!alResultado) { return; }                       // ya se procesó una lectura
        var r = interpretar(texto);
        if (!r.valido) {
            mensaje('Se leyó «' + String(texto).slice(0, 40) + '», pero no sirve como clave de producto. Intenta con otro código.', true);
            return;
        }
        pitido();
        var cb = alResultado; alResultado = null;
        cerrarModal();
        cb(r);
    }

    function abrir(cb) {
        alResultado = cb;
        el('codigoManual').value = '';
        mensaje('Iniciando la cámara…');
        bootstrap.Modal.getOrCreateInstance(el('modalEscaner')).show();
    }

    function configurar() {
        var modal = el('modalEscaner');
        if (!modal) { return; }
        modal.addEventListener('shown.bs.modal', function () {
            if (!window.isSecureContext) {
                mensaje('La cámara solo funciona en https o en localhost. Usa la captura manual o una foto del código.', true);
                return;
            }
            iniciar(null);
        });
        modal.addEventListener('hidden.bs.modal', function () { detener(); });
        el('camaraSelect').addEventListener('change', function () { iniciar(this.value); });

        el('usarManual').addEventListener('click', function () {
            var t = el('codigoManual').value.trim();
            if (t === '') { mensaje('Escribe el código para continuar.', true); return; }
            recibido(t);
        });
        el('codigoManual').addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); el('usarManual').click(); }
        });

        el('fotoCodigo').addEventListener('change', function () {
            var archivo = this.files && this.files[0], campo = this;
            if (!archivo) { return; }
            if (typeof Html5Qrcode === 'undefined') { mensaje('No se pudo cargar el lector (¿sin internet?).', true); return; }
            mensaje('Leyendo la foto…');
            detener().then(function () {
                var l = nuevoLector();
                return l.scanFile(archivo, false)
                    .then(function (texto) { try { l.clear(); } catch (e) {} recibido(texto); })
                    .catch(function () { mensaje('No se encontró un código legible en esa foto. Prueba con otra más cercana y nítida.', true); });
            }).then(function () { campo.value = ''; });
        });
    }

    /* Lee un código desde una foto, sin abrir la cámara:  SiciEscaner.leerFoto(archivo, alResultado, alError) */
    function leerFoto(archivo, cb, alError) {
        if (typeof Html5Qrcode === 'undefined') { alError('No se pudo cargar el lector (¿sin internet?). Usa la captura manual.'); return; }
        var l = new Html5Qrcode('visorFoto', { formatsToSupport: formatos(), verbose: false });
        l.scanFile(archivo, false).then(function (texto) {
            try { l.clear(); } catch (e) {}
            var r = interpretar(texto);
            if (!r.valido) { alError('Se leyó «' + String(texto).slice(0, 40) + '», pero no sirve como clave de producto.'); return; }
            pitido();
            cb(r);
        }).catch(function () {
            alError('No se encontró un código legible en esa foto. Prueba con otra más cercana, nítida y bien iluminada.');
        });
    }

    window.SiciEscaner = { abrir: abrir, leerFoto: leerFoto };
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', configurar); } else { configurar(); }
})();

</script>
<?php
ob_start(); ?>
const $id = function (i) { return document.getElementById(i); };
const MOTIVOS = <?= json_encode(MOTIVOS_SALIDA, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

function aviso(texto, malo) {
    const caja = $id('avisoEscaneo');
    caja.textContent = texto;
    caja.className = 'alert ' + (malo ? 'alert-danger' : 'alert-success');
}

// Al abrir la ventana se llenan los datos del lote elegido
document.querySelectorAll('.btn-salida').forEach(function (b) {
    b.addEventListener('click', function () {
        const d = b.dataset, venc = d.venc === '1', existe = parseInt(d.existe, 10);
        $id('s_clave').value = d.clave; $id('s_lote').value = d.lote; $id('s_fecha').value = d.fecha;
        $id('s_nombre').textContent = d.nombre;
        $id('s_detalle').textContent = 'Lote ' + d.lote + ' · caduca el ' + d.fecha.split('-').reverse().join('/') + ' · existencia: ' + existe + ' pzas';
        const c = $id('s_cantidad'); c.value = ''; c.max = existe;
        $id('s_ayuda').textContent = 'Máximo ' + existe + ' pieza(s) en este lote.';
        $id('s_obs').value = '';

        // Motivos: un lote vencido solo se da de baja como merma por caducidad
        const sel = $id('s_motivo'); sel.innerHTML = '';
        Object.keys(MOTIVOS).forEach(function (k) {
            if (venc && k !== 'caducado' && k !== 'otro') return;
            if (!venc && k === 'caducado') return;
            const o = document.createElement('option'); o.value = k; o.textContent = MOTIVOS[k]; sel.appendChild(o);
        });
        if (!venc) sel.value = 'dispensacion';
        sel.dispatchEvent(new Event('change'));

        $id('s_venc').classList.toggle('d-none', !venc);
        const f = $id('s_fefo');
        if (!venc && d.fefo && d.fefo !== d.lote) {
            f.textContent = 'Ojo: hay otro lote de este medicamento que caduca antes (lote ' + d.fefo + '). Lo recomendable es sacar ese primero (FEFO).';
            f.classList.remove('d-none');
        } else { f.classList.add('d-none'); }
    });
});

$id('s_motivo').addEventListener('change', function () {
    $id('s_destino_caja').classList.toggle('d-none', this.value !== 'transferencia');
});

// Escáner: el código leído se usa para buscar el medicamento
function buscarCodigo(r) { $id('q').value = r.codigo; $id('formBuscar').submit(); }
function conEscaner(accion) {
    if (typeof SiciEscaner === 'undefined') { aviso('No se pudo iniciar el escáner. Recarga la página con Ctrl + F5.', true); return; }
    accion();
}
$id('btnEscanear').addEventListener('click', function () { conEscaner(function () { SiciEscaner.abrir(buscarCodigo); }); });
$id('btnFoto').addEventListener('click', function () { $id('fotoDirecta').click(); });
$id('fotoDirecta').addEventListener('change', function () {
    const archivo = this.files && this.files[0];
    this.value = '';
    if (!archivo) return;
    conEscaner(function () {
        aviso('Leyendo la foto…', false);
        SiciEscaner.leerFoto(archivo, buscarCodigo, function (m) { aviso(m, true); });
    });
});
<?php
$js = ob_get_clean();
layoutFin(false, $js);