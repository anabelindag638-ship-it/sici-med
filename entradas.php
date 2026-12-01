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
    <a href="salidas.php">Salida</a>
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

    /* Dígito verificador GS1 (EAN-8, UPC-A, EAN-13, GTIN-14): descarta lecturas dañadas */
    function checksumOk(t) {
        t = String(t).trim();
        if (!/^\d+$/.test(t) || [8, 12, 13, 14].indexOf(t.length) < 0) { return true; }
        var s = 0, n = t.length - 1;
        for (var i = 0; i < n; i++) { s += parseInt(t.charAt(n - 1 - i), 10) * (i % 2 === 0 ? 3 : 1); }
        return ((10 - s % 10) % 10) === parseInt(t.charAt(n), 10);
    }

    /* Reduce la foto a un ancho dado (las fotos grandes de celular a veces se leen mal) */
    function reducir(archivo, ancho, filtro) {
        return new Promise(function (ok) {
            var url = URL.createObjectURL(archivo), img = new Image();
            img.onload = function () {
                URL.revokeObjectURL(url);
                var esc = Math.min(1, ancho / img.naturalWidth), c = document.createElement('canvas');
                c.width = Math.max(1, Math.round(img.naturalWidth * esc));
                c.height = Math.max(1, Math.round(img.naturalHeight * esc));
                var g = c.getContext('2d');
                if (filtro) { g.filter = filtro; }
                g.drawImage(img, 0, 0, c.width, c.height);
                c.toBlob(function (b) { ok(b ? new File([b], 'foto.png', { type: 'image/png' }) : archivo); }, 'image/png');
            };
            img.onerror = function () { URL.revokeObjectURL(url); ok(archivo); };
            img.src = url;
        });
    }

    /* Lee la foto varias veces (a distintos tamaños) y se queda con la lectura que más se repite */
    function leerMejor(archivo) {
        var votos = {}, cadena = Promise.resolve();
        function voto(t, n) { t = String(t).trim(); if (t && checksumOk(t)) { votos[t] = (votos[t] || 0) + n; } }
        function nativo() {
            if (!window.BarcodeDetector || !window.createImageBitmap) { return Promise.resolve(); }
            return createImageBitmap(archivo).then(function (bm) {
                return new BarcodeDetector({ formats: ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'itf', 'qr_code', 'data_matrix'] }).detect(bm);
            }).then(function (r) { if (r && r[0] && r[0].rawValue) { voto(r[0].rawValue, 2); } }).catch(function () {});
        }
        function una(ancho, fmts, filtro) {
            return reducir(archivo, ancho, filtro).then(function (f) {
                var l = new Html5Qrcode('visorFoto', { formatsToSupport: fmts, verbose: false });
                return l.scanFile(f, false).then(
                    function (t) { try { l.clear(); } catch (e) {} return t; },
                    function () { try { l.clear(); } catch (e) {} return null; });
            }).then(function (t) { if (t) { voto(t, 1); } });
        }
        function pasada(fmts) {
            var c = Promise.resolve();
            [1600, 1300, 1100, 900, 700, 560, 450].forEach(function (a) {
                ['', 'grayscale(1) contrast(1.6)'].forEach(function (fl) { c = c.then(function () { return una(a, fmts, fl); }); });
            });
            return c;
        }
        /* Primero solo EAN-13 (el código de casi todos los medicamentos); si no hay lectura, se prueban todos los formatos */
        cadena = cadena.then(nativo)
            .then(function () { return pasada([Html5QrcodeSupportedFormats.EAN_13]); })
            .then(function () { if (Object.keys(votos).length === 0) { return pasada(formatos()); } });
        return cadena.then(function () {
            var mejor = null;
            Object.keys(votos).forEach(function (k) {
                if (mejor === null || votos[k] > votos[mejor] || (votos[k] === votos[mejor] && k.length > mejor.length)) { mejor = k; }
            });
            if (mejor === null || votos[mejor] < 2) { throw new Error('sin lectura'); }   // una sola lectura suelta no es confiable
            return mejor;
        });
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
                return leerMejor(archivo)
                    .then(function (texto) { recibido(texto); })
                    .catch(function () { mensaje('No se encontró un código legible en esa foto. Prueba con otra más cercana y nítida.', true); });
            }).then(function () { campo.value = ''; });
        });
    }

    /* Lee un código desde una foto, sin abrir la cámara:  SiciEscaner.leerFoto(archivo, alResultado, alError) */
    function leerFoto(archivo, cb, alError) {
        if (typeof Html5Qrcode === 'undefined') { alError('No se pudo cargar el lector (¿sin internet?). Usa la captura manual.'); return; }
        leerMejor(archivo).then(function (texto) {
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

/* Confirmación antes de guardar el lote (si falta algún dato, deja que el servidor lo avise) */
(function () {
    var f = document.querySelector('form[action="guardar_lote.php"]');
    if (!f) { return; }
    f.addEventListener('submit', function (ev) {
        var v = function (id) { var x = document.getElementById(id); return x ? x.value.trim() : ''; };
        if (!v('clave') || !v('nombre') || !v('lote') || !v('cantidad') || !v('fecha')) { return; }
        var txt = '¿Guardar este lote en el inventario?\n\n' + v('nombre') + '\nLote: ' + v('lote') + '\nPiezas: ' + v('cantidad') + '\nCaducidad: ' + v('fecha');
        if (!window.confirm(txt)) { ev.preventDefault(); }
    });
})();
</script>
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