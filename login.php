<?php
/**
 * SICI-MED · login.php
 * Pantalla de acceso con selección de rol. El formulario envía por POST a validar.php.
 */
require_once 'auth.php';

// Si ya hay sesión completa, pasa directo al dashboard
if (!empty($_SESSION['user']) && !empty($_SESSION['clinica']) && !empty($_SESSION['email']) && !empty($_SESSION['rol'])) {
    header('Location: dashboard.php');
    exit();
}

// Mensajes de error (los envía validar.php con ?error=1 a 7)
$mensajes = [
    '1' => 'Correo o contraseña incorrectos.',
    '2' => 'El rol seleccionado no corresponde a tu cuenta.',
    '3' => 'Tu sesión terminó. Inicia sesión de nuevo.',
    '4' => 'No se pudo conectar con el sistema. Intenta de nuevo en un momento.',
    '5' => 'Tu cuenta está desactivada. Comunícate con un administrador.',
    '6' => 'Demasiados intentos fallidos. Tu cuenta quedó bloqueada 15 minutos; también un administrador puede desbloquearla.',
    '7' => 'Tu sesión se cerró por 30 minutos de inactividad. Inicia sesión de nuevo.',
];
$error = $mensajes[$_GET['error'] ?? ''] ?? null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SICI-MED - Iniciar Sesión</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        * { box-sizing: border-box; }
        body { min-height: 100vh; font-family: 'Inter', sans-serif; background-color: #f8fafc; margin: 0; }
        .app-wrapper { display: flex; min-height: 100vh; }

        /* PANEL IZQUIERDO */
        .panel-izquierdo {
            flex: 0 0 40%;
            position: relative;
            color: white;
            padding: 2.2rem 3rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            background-image: url('https://images.unsplash.com/photo-1471864190281-a93a3070b6de?q=80&w=1200&auto=format&fit=crop');
            background-size: cover;
            background-position: center;
        }
        .panel-izquierdo::before { content: ''; position: absolute; inset: 0; background-color: #1a6b77; opacity: 0.92; z-index: 1; }
        .panel-izquierdo > * { position: relative; z-index: 2; }
        .badge-farmacia { background-color: rgba(255,255,255,.15); color: white; font-size: .68rem; letter-spacing: .5px; padding: 5px 12px; border-radius: 20px; font-weight: 600; display: inline-block; margin-bottom: .8rem; border: 1px solid rgba(255,255,255,.2); }
        .titulo-principal { font-size: 2.2rem; font-weight: 700; line-height: 1.1; margin-bottom: .8rem; letter-spacing: -1px; }
        .linea-separadora { width: 35px; height: 3px; background-color: white; border: none; margin: 1rem 0; opacity: .8; }
        .feature-item { display: flex; align-items: flex-start; gap: .8rem; margin-bottom: .9rem; }
        .feature-icon { background-color: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.25); border-radius: 9px; width: 34px; height: 34px; display: flex; align-items: center; justify-content: center; font-size: .95rem; flex-shrink: 0; }

        /* PANEL DERECHO */
        .panel-derecho { flex: 1; display: flex; flex-direction: column; justify-content: center; align-items: center; padding: 3.5rem 2rem 4rem; position: relative; }
        .soporte-link { position: absolute; top: 1.5rem; right: 2rem; font-size: .8rem; color: #64748b; }
        .soporte-link a, .link-teal { color: #1a6b77; font-weight: 600; text-decoration: none; }
        .formulario-contenedor { width: 100%; max-width: 480px; }
        .login-card { background: white; border-radius: 12px; padding: 2.2rem 2.8rem; width: 100%; box-shadow: 0 10px 30px rgba(0,0,0,.03); border: 1px solid #e2e8f0; }
        .form-group-custom { margin-bottom: 1.1rem; }
        .form-label { font-size: .78rem; font-weight: 600; color: #1e293b; margin-bottom: .4rem; display: block; }
        .form-control, .form-select { border-radius: 8px; padding: .65rem 1rem; border: 1px solid #cbd5e1; font-size: .9rem; color: #334155; }
        .form-control:focus, .form-select:focus { border-color: #1a6b77; box-shadow: 0 0 0 .2rem rgba(26,107,119,.15); }
        .input-group .form-control { border-right: none; }
        .input-group .btn-ojo { background: white; border: 1px solid #cbd5e1; border-left: none; border-radius: 0 8px 8px 0; color: #64748b; padding: .65rem 1rem; }
        .input-group .btn-ojo:hover { color: #1a6b77; }
        .btn-login { background-color: #047857; color: white; border-radius: 8px; font-weight: 600; padding: .8rem; font-size: .95rem; width: 100%; border: none; margin-top: .3rem; transition: .2s; cursor: pointer; }
        .btn-login:hover { background-color: #065f46; }
        .opciones-extra { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; margin: .3rem 0 1.2rem; font-size: .82rem; gap: 10px; }
        .footer-derecho { position: absolute; bottom: 1rem; left: 2rem; right: 2rem; text-align: center; font-size: .73rem; color: #64748b; line-height: 1.4; }

        /* En tablet y celular se oculta el panel izquierdo */
        @media (max-width: 991.98px) {
            .panel-izquierdo { display: none; }
            .login-card { padding: 1.8rem 1.4rem; }
        }
    </style>
</head>
<body>

<div class="app-wrapper">
    <!-- PANEL IZQUIERDO -->
    <div class="panel-izquierdo">
        <div>
            <div class="mb-3">
                <h2 class="fw-bold m-0" style="letter-spacing:-1px; font-size:1.7rem;">SICI-MED</h2>
                <small style="font-size:.68rem; color:rgba(255,255,255,.8);">Control de inventario</small>
            </div>

            <div class="badge-farmacia">FARMACIA • SALUD PÚBLICA</div>
            <h1 class="titulo-principal">Cada insumo,<br>bajo control.</h1>
            <p style="font-size:.88rem; line-height:1.4; color:rgba(255,255,255,.9); max-width:90%;">
                Una visión clara de tus existencias, lotes y caducidades. Más orden para la farmacia de tu clínica.
            </p>

            <hr class="linea-separadora">

            <div>
                <div class="feature-item">
                    <div class="feature-icon"><i class="bi bi-box-seam"></i></div>
                    <div>
                        <h6 class="fw-bold mb-0" style="font-size:.86rem;">Inventario siempre visible</h6>
                        <p class="m-0" style="font-size:.75rem; color:rgba(255,255,255,.8);">Consulta existencias por producto y lote.</p>
                    </div>
                </div>
                <div class="feature-item">
                    <div class="feature-icon"><i class="bi bi-calendar-check"></i></div>
                    <div>
                        <h6 class="fw-bold mb-0" style="font-size:.86rem;">Caducidades a tiempo</h6>
                        <p class="m-0" style="font-size:.75rem; color:rgba(255,255,255,.8);">Identifica lo crítico de un vistazo.</p>
                    </div>
                </div>
                <div class="feature-item">
                    <div class="feature-icon"><i class="bi bi-upc-scan"></i></div>
                    <div>
                        <h6 class="fw-bold mb-0" style="font-size:.86rem;">Recepción con trazabilidad</h6>
                        <p class="m-0" style="font-size:.75rem; color:rgba(255,255,255,.8);">Registra cada lote desde su llegada.</p>
                    </div>
                </div>
            </div>
        </div>

        <div>
            <p class="fw-bold mb-1" style="font-size:.8rem;">Playa del Carmen, Quintana Roo</p>
            <p class="m-0" style="font-size:.7rem; color:rgba(255,255,255,.7);">Sistema de control de inventario de medicamentos</p>
        </div>
    </div>

    <!-- PANEL DERECHO -->
    <div class="panel-derecho">
        <div class="soporte-link">
            ¿Necesitas ayuda? <a href="#ayuda" onclick="mostrarAyuda(event)">Contactar a soporte</a>
        </div>

        <div class="formulario-contenedor">
            <div class="login-card">
                <div class="d-flex align-items-center gap-2 mb-2" style="color:#1a6b77; font-weight:600; font-size:.86rem;">
                    <i class="bi bi-hospital fs-5"></i>
                    <span>Acceso Institucional</span>
                </div>

                <h3 class="fw-bold text-dark mb-1" style="font-size:1.5rem; letter-spacing:-.5px;">Bienvenida de nuevo</h3>
                <p style="font-size:.85rem; color:#64748b; margin-bottom:1.3rem; line-height:1.4;">Selecciona tu rol e ingresa tus credenciales para acceder.</p>

                <?php if ($error): ?>
                    <div class="alert alert-danger py-2 d-flex align-items-center gap-2" role="alert" style="font-size:.85rem;">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>

                <form action="validar.php" method="POST" autocomplete="on">
                    <div class="form-group-custom">
                        <label class="form-label" for="rol">Rol de acceso</label>
                        <select class="form-select" id="rol" name="rol" required>
                            <option value="" disabled selected>Selecciona tu rol</option>
                            <?php foreach (ROLES as $clave => $nombreRol): ?>
                                <option value="<?= e($clave) ?>"><?= e($nombreRol) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group-custom">
                        <label class="form-label" for="email">Correo o usuario</label>
                        <input type="email" class="form-control" id="email" name="email" placeholder="Ingresa tu correo institucional" autocomplete="username" required>
                    </div>

                    <div class="form-group-custom">
                        <label class="form-label" for="password">Contraseña</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="password" name="password" placeholder="Ingresa tu contraseña" autocomplete="current-password" required>
                            <button type="button" class="btn-ojo" id="verPass" aria-label="Mostrar u ocultar contraseña"><i class="bi bi-eye"></i></button>
                        </div>
                    </div>

                    <div class="opciones-extra">
                        <div class="form-check m-0 d-flex align-items-center gap-2">
                            <input class="form-check-input m-0" type="checkbox" id="recordar" style="cursor:pointer;">
                            <label class="form-check-label text-muted" for="recordar" style="cursor:pointer; padding-top:2px;">Recordar usuario</label>
                        </div>
                        <a href="#ayuda" class="link-teal" onclick="mostrarAyuda(event)">¿Olvidaste tu contraseña?</a>
                    </div>

                    <div id="ayuda" class="alert alert-info py-2 d-none" style="font-size:.8rem;" role="status">
                        Para restablecer tu contraseña o recibir soporte, comunícate con la persona administradora de tu unidad.
                    </div>

                    <button type="submit" class="btn btn-login">Iniciar Sesión</button>
                </form>

                <div class="text-center mt-3" style="font-size:.78rem; color:#64748b;">
                    <i class="bi bi-shield-check me-1"></i> Acceso exclusivo para personal autorizado
                </div>
            </div>
        </div>

        <div class="footer-derecho">
            <p class="mb-0">Tu sesión es personal. No compartas tus credenciales. &nbsp;|&nbsp; &copy; 2026 SICI-MED • Versión 1.0</p>
        </div>
    </div>
</div>

<script>
    // Mostrar / ocultar contraseña
    const campoPass = document.getElementById('password');
    document.getElementById('verPass').addEventListener('click', function () {
        const oculto = campoPass.type === 'password';
        campoPass.type = oculto ? 'text' : 'password';
        this.querySelector('i').className = oculto ? 'bi bi-eye-slash' : 'bi bi-eye';
    });

    // Recordar usuario (solo guarda el correo en este navegador)
    const campoEmail = document.getElementById('email');
    const checkRecordar = document.getElementById('recordar');
    try {
        const guardado = localStorage.getItem('sici_email');
        if (guardado) { campoEmail.value = guardado; checkRecordar.checked = true; }
    } catch (e) {}
    document.querySelector('form').addEventListener('submit', function () {
        try {
            if (checkRecordar.checked) localStorage.setItem('sici_email', campoEmail.value);
            else localStorage.removeItem('sici_email');
        } catch (e) {}
    });

    // Ayuda: evita enlaces que no llevan a ningún lado
    function mostrarAyuda(ev) {
        ev.preventDefault();
        document.getElementById('ayuda').classList.remove('d-none');
    }
</script>
</body>
</html>