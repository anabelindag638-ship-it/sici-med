<?php
session_start();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SICI-MED - Iniciar Sesión</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body, html {
            height: 100vh;
            width: 100vw;
            overflow: hidden; /* CERO SCROLL EN TODA LA PÁGINA */
            font-family: 'Inter', sans-serif;
            background-color: #f8fafc;
        }
        .app-wrapper {
            display: flex;
            flex-direction: row; 
            width: 100%;
            height: 100vh;
            overflow: hidden;
        }
        
        /* PANEL IZQUIERDO ESTÁTICO Y PERFECTAMENTE DISTRIBUIDO */
        .panel-izquierdo {
            flex: 0 0 40%;
            height: 100vh;
            position: relative;
            color: white;
            padding: 2.2rem 3rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            overflow: hidden; /* Sin scroll */
            background-image: url('https://images.unsplash.com/photo-1471864190281-a93a3070b6de?q=80&w=1200&auto=format&fit=crop');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
        }

        /* CAPA PETRÓLEO TRANSLÚCIDA */
        .panel-izquierdo::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #1a6b77;
            opacity: 0.92;
            z-index: 1;
        }

        .panel-izquierdo > * {
            position: relative;
            z-index: 2;
        }

        .panel-derecho {
            flex: 1;
            height: 100vh;
            background-color: #f8fafc;
            display: flex;
            flex-direction: column;
            padding: 1.5rem 3rem;
            overflow: hidden; /* Sin scroll */
            position: relative;
            justify-content: center;
            align-items: center;
        }
        .logo-container {
            margin-bottom: 1.2rem;
        }
        .badge-farmacia {
            background-color: rgba(255, 255, 255, 0.15);
            color: white;
            font-size: 0.68rem;
            letter-spacing: 0.5px;
            padding: 5px 12px;
            border-radius: 20px;
            font-weight: 600;
            display: inline-block;
            margin-bottom: 0.8rem;
            border: 1px solid rgba(255,255,255,0.2);
        }
        .titulo-principal {
            font-size: 2.2rem;
            font-weight: 700;
            line-height: 1.1;
            margin-bottom: 0.8rem;
            letter-spacing: -1px;
        }
        .linea-separadora {
            width: 35px;
            height: 3px;
            background-color: white;
            border: none;
            margin: 1rem 0;
            opacity: 0.8;
        }
        .feature-item {
            display: flex;
            align-items: flex-start;
            gap: 0.8rem;
            margin-bottom: 0.9rem;
        }
        .feature-icon {
            background-color: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.25);
            border-radius: 9px;
            width: 34px;
            height: 34px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
        }
        .soporte-link {
            position: absolute;
            top: 1.5rem;
            right: 3rem;
            font-size: 0.8rem;
            color: #64748b;
        }
        .soporte-link a {
            color: #1a6b77;
            font-weight: 600;
            text-decoration: none;
        }
        .formulario-contenedor {
            width: 100%;
            max-width: 480px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .login-card {
            background: white;
            border-radius: 12px;
            padding: 2.2rem 2.8rem;
            width: 100%;
            box-shadow: 0 10px 30px rgba(0,0,0,0.03);
            border: 1px solid #e2e8f0;
        }
        .form-group-custom {
            margin-bottom: 1.1rem;
        }
        .form-label {
            font-size: 0.78rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 0.4rem;
            display: block;
        }
        .form-control, .form-select {
            border-radius: 8px;
            padding: 0.65rem 1rem;
            border: 1px solid #cbd5e1;
            font-size: 0.9rem;
            color: #334155;
            line-height: 1.4;
        }
        .form-control:focus, .form-select:focus {
            border-color: #1a6b77;
            box-shadow: 0 0 0 0.2rem rgba(26, 107, 119, 0.15);
            outline: none;
        }
        .input-group-text {
            background-color: white;
            border-radius: 0 8px 8px 0;
            border: 1px solid #cbd5e1;
            border-left: none;
            color: #94a3b8;
            padding: 0.65rem 1rem;
        }
        .btn-login {
            background-color: #1a6b77;
            color: white;
            border-radius: 8px;
            font-weight: 600;
            padding: 0.8rem;
            font-size: 0.95rem;
            width: 100%;
            border: none;
            margin-top: 0.3rem;
            transition: 0.2s;
            cursor: pointer;
        }
        .btn-login:hover {
            background-color: #13525c;
        }
        .footer-derecho {
            position: absolute;
            bottom: 1.2rem;
            text-align: center;
            font-size: 0.73rem;
            color: #94a3b8;
            width: calc(100% - 6rem);
            line-height: 1.4;
        }
        .opciones-extra {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            margin-top: 0.3rem;
            margin-bottom: 1.2rem;
            font-size: 0.82rem;
            gap: 10px;
        }
    </style>
</head>
<body>

<div class="app-wrapper">
    <!-- PANEL IZQUIERDO -->
    <div class="panel-izquierdo">
        <div>
            <div class="logo-container">
                <h2 class="fw-bold m-0" style="letter-spacing: -1px; font-size: 1.7rem;">SICI-MED</h2>
                <small style="font-size: 0.68rem; color: rgba(255,255,255,0.8);">Control de inventario</small>
            </div>

            <div class="badge-farmacia">FARMACIA • SALUD PÚBLICA</div>
            <h1 class="titulo-principal">Cada insumo,<br>bajo control.</h1>
            <p style="font-size: 0.88rem; line-height: 1.4; color: rgba(255,255,255,0.9); max-width: 90%;">
                Una visión clara de tus existencias, lotes y caducidades. Más orden para la farmacia de tu clínica.
            </p>
            
            <hr class="linea-separadora">

            <div>
                <div class="feature-item">
                    <div class="feature-icon"><i class="bi bi-box-seam"></i></div>
                    <div>
                        <h6 class="fw-bold mb-0" style="font-size: 0.86rem;">Inventario siempre visible</h6>
                        <p class="m-0" style="font-size: 0.75rem; color: rgba(255,255,255,0.8);">Consulta existencias por producto y lote.</p>
                    </div>
                </div>
                <div class="feature-item">
                    <div class="feature-icon"><i class="bi bi-calendar-check"></i></div>
                    <div>
                        <h6 class="fw-bold mb-0" style="font-size: 0.86rem;">Caducidades a tiempo</h6>
                        <p class="m-0" style="font-size: 0.75rem; color: rgba(255,255,255,0.8);">Identifica lo crítico de un vistazo.</p>
                    </div>
                </div>
                <div class="feature-item">
                    <div class="feature-icon"><i class="bi bi-upc-scan"></i></div>
                    <div>
                        <h6 class="fw-bold mb-0" style="font-size: 0.86rem;">Recepción con trazabilidad</h6>
                        <p class="m-0" style="font-size: 0.75rem; color: rgba(255,255,255,0.8);">Registra cada lote desde su llegada.</p>
                    </div>
                </div>
            </div>
        </div>

        <div>
            <p class="fw-bold mb-1" style="font-size: 0.8rem;">Playa del Carmen, Quintana Roo</p>
            <p class="m-0" style="font-size: 0.7rem; color: rgba(255,255,255,0.7);">Sistema de control de inventario de medicamentos</p>
        </div>
    </div>

    <!-- PANEL DERECHO -->
    <div class="panel-derecho">
        <div class="soporte-link">
            ¿Necesitas ayuda? <a href="#">Contactar a soporte</a>
        </div>

        <div class="formulario-contenedor">
            <div class="login-card">
                <div class="d-flex align-items-center gap-2 mb-2" style="color: #1a6b77; font-weight: 600; font-size: 0.86rem;">
                    <i class="bi bi-hospital fs-5"></i>
                    <span>Acceso Institucional</span>
                </div>

                <h3 class="fw-bold text-dark mb-1" style="font-size: 1.5rem; letter-spacing: -0.5px;">Bienvenida de nuevo</h3>
                <p style="font-size: 0.85rem; color: #64748b; margin-bottom: 1.5rem; line-height: 1.4;">Ingresa tus credenciales y selecciona tu unidad para acceder.</p>

                <form action="dashboard.php" method="GET">
                    <div class="form-group-custom">
                        <label class="form-label">Unidad Médica / Adscripción</label>
                        <select class="form-select" name="clinica" required>
                            <option value="" disabled selected>Selecciona tu centro</option>
                            <option value="CAPS Luis Donaldo Colosio">CAPS Luis Donaldo Colosio</option>
                            <option value="CAPS 28 de Julio">CAPS 28 de Julio</option>
                            <option value="CAPS Gonzalo Guerrero">CAPS Gonzalo Guerrero</option>
                            <option value="CAPS Villas del Sol">CAPS Villas del Sol</option>
                            <option value="CAPS El Petén">CAPS El Petén</option>
                            <option value="CAPS Nicté-Ha">CAPS Nicté-Ha</option>
                            <option value="DIF Municipal Playa del Carmen">DIF Municipal Playa del Carmen</option>
                        </select>
                    </div>

                    <div class="form-group-custom">
                        <label class="form-label">Correo o usuario</label>
                        <div class="input-group">
                            <input type="email" class="form-control border-end-0" name="email" placeholder="Ingresa tu correo institucional" required>
                            <span class="input-group-text"><i class="bi bi-person"></i></span>
                        </div>
                    </div>

                    <div class="form-group-custom">
                        <label class="form-label">Contraseña</label>
                        <div class="input-group">
                            <input type="password" class="form-control border-end-0" name="password" placeholder="Ingresa tu contraseña" required>
                            <span class="input-group-text"><i class="bi bi-eye"></i></span>
                        </div>
                    </div>

                    <div class="opciones-extra">
                        <div class="form-check m-0 d-flex align-items-center gap-2">
                            <input class="form-check-input m-0" type="checkbox" id="recordar" style="cursor: pointer;">
                            <label class="form-check-label text-muted" for="recordar" style="cursor: pointer; padding-top: 2px;">Recordar usuario</label>
                        </div>
                        <a href="#" style="color: #1a6b77; font-weight: 600; text-decoration: none;">¿Olvidaste tu contraseña?</a>
                    </div>

                    <button type="submit" class="btn btn-login">Iniciar Sesión</button>
                </form>

                <div class="text-center mt-2" style="font-size: 0.78rem; color: #94a3b8;">
                    <i class="bi bi-shield-check me-1"></i> Acceso exclusivo para personal autorizado
                </div>
            </div>
        </div>

        <div class="footer-derecho">
            <p class="mb-0">Tu sesión es personal. No compartas tus credenciales. Aviso de privacidad • Soporte técnico &nbsp;|&nbsp; &copy; 2026 SICI-MED • Versión 1.0</p>
        </div>
    </div>
</div>

</body>
</html>