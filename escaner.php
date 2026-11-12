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

    function llenarCamaras() {
        Html5Qrcode.getCameras().then(function (cams) {
            var box = el('selectorCamara'), sel = el('camaraSelect');
            if (!cams || cams.length < 2) { box.classList.add('d-none'); return; }
            var actual = '';
            try { actual = lector.getRunningTrackSettings().deviceId || ''; } catch (e) {}
            sel.innerHTML = '';
            cams.forEach(function (c, i) {
                var o = document.createElement('option');
                o.value = c.id; o.textContent = c.label || ('Cámara ' + (i + 1));
                if (c.id === actual) { o.selected = true; }
                sel.appendChild(o);
            });
            box.classList.remove('d-none');
        }).catch(function () {});
    }

    function iniciar(idCamara) {
        if (typeof Html5Qrcode === 'undefined') {
            mensaje('No se pudo cargar el lector (¿sin internet?). Usa la captura manual.', true);
            return Promise.resolve();
        }
        return detener().then(function () {
            lector = nuevoLector();
            var camara = idCamara ? { deviceId: { exact: idCamara } } : { facingMode: 'environment' };
            var cfg = { fps: 10, qrbox: function (w, h) {
                return { width: Math.floor(Math.min(w, 320) * 0.9), height: Math.floor(Math.min(h, 220) * 0.7) };
            } };
            return lector.start(camara, cfg, function (texto) { recibido(texto); }, function () {});
        }).then(function () {
            activo = true;
            mensaje('Apunta la cámara al código de barras o QR del empaque.');
            llenarCamaras();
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