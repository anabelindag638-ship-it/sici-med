<?php
session_start();
$clinica_activa = isset($_SESSION['clinica']) ? $_SESSION['clinica'] : "CAPS Colosio";
$usuario_activo = isset($_SESSION['user']) ? $_SESSION['user'] : "María Elena (Encargada)";
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SICI-MED - Entrada de Lotes</title>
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
            overflow: hidden;
            font-family: 'Inter', sans-serif;
            background-color: #f8fafc;
        }

        .dashboard-wrapper {
            display: flex;
            flex-direction: row;
            width: 100%;
            height: 100vh;
        }

        /* MENÚ LATERAL LIMPIO (Sin iconos feos) */
        .sidebar {
            width: 280px;
            background-color: #1a6b77;
            color: white;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 2.5rem 2rem;
            height: 100vh;
            flex-shrink: 0;
            overflow-y: auto;
        }

        .sidebar-brand h3 {
            font-size: 1.5rem;
            letter-spacing: -0.5px;
            font-weight: 700;
        }

        .sidebar-unidad {
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 2rem;
        }

        /* CORRECCIÓN DE VIÑETAS: quitamos cualquier estilo por defecto */
        .sidebar ul.nav {
            list-style: none !important;
            padding-left: 0 !important;
        }

        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            border-radius: 9px;
            margin-bottom: 8px;
            font-weight: 500;
            font-size: 0.95rem;
            transition: all 0.2s;
            padding: 0.8rem 1rem;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background-color: #13525c;
            color: white;
            padding-left: 1.25rem;
        }

        /* CONTENIDO PRINCIPAL */
        .main-content {
            flex: 1;
            height: 100vh;
            display: flex;
            flex-direction: column;
            background-color: #f8fafc;
            overflow-y: auto;
            padding: 3rem 3.5rem;
        }

        .content-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2.5rem;
            max-width: 950px;
        }

        .user-badge {
            background: white;
            padding: 0.5rem 1rem;
            border-radius: 50rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.02);
            border: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-form {
            background: white;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.03);
            border: 1px solid #e2e8f0;
            padding: 3rem;
            max-width: 950px;
            width: 100%;
        }

        .form-group-custom {
            margin-bottom: 1.5rem;
        }

        .form-label {
            font-size: 0.82rem;
            font-weight: 600;
            color: #475569;
            margin-bottom: 0.5rem;
            display: block;
        }

        .form-control, .form-select {
            border-radius: 9px;
            padding: 0.8rem 1rem;
            border: 1px solid #cbd5e1;
            font-size: 0.92rem;
            color: #334155;
            background-color: #fff;
            width: 100%;
        }

        .form-control:focus, .form-select:focus {
            border-color: #1a6b77;
            box-shadow: 0 0 0 0.2rem rgba(26, 107, 119, 0.12);
            outline: none;
        }

        .btn-custom {
            background-color: #1a6b77;
            color: white;
            border-radius: 9px;
            font-weight: 600;
            padding: 0.85rem 1.8rem;
            font-size: 0.95rem;
            border: none;
            cursor: pointer;
        }

        .btn-custom:hover {
            background-color: #13525c;
            color: white;
        }

        .btn-cancelar {
            background-color: #f1f5f9;
            color: #475569;
            border-radius: 9px;
            font-weight: 600;
            padding: 0.85rem 1.5rem;
            font-size: 0.95rem;
            text-decoration: none;
            border: 1px solid #cbd5e1;
            display: inline-flex;
            align-items: center;
        }

        .btn-cancelar:hover {
            background-color: #e2e8f0;
            color: #1e293b;
        }
    </style>
</head>
<body>

    <div class="dashboard-wrapper">
        <!-- Menú Lateral sin la pastilla fea -->
        <div class="sidebar">
            <div>
                <div class="sidebar-brand mb-4">
                    <h3 class="m-0 text-white">SICI-MED</h3>
                    <span class="small text-white-50" style="font-size: 0.72rem;">Control Farmacéutico</span>
                </div>
                
                <div class="sidebar-unidad">
                    <span class="d-block small text-white-50 mb-1" style="font-size: 0.72rem;">Unidad Activa:</span>
                    <strong class="small text-white" style="font-size: 0.88rem;"><?php echo htmlspecialchars($clinica_activa); ?></strong>
                </div>

                <ul class="nav flex-column">
                    <li class="nav-item"><a href="dashboard.php" class="nav-link"><i class="bi bi-speedometer2"></i> Dashboard</a></li>
                    <li class="nav-item"><a href="entradas.php" class="nav-link active"><i class="bi bi-box-arrow-in-down"></i> Entrada de Lotes</a></li>
                </ul>
            </div>
            
            <div>
                <hr class="text-white-50 mb-3">
                <a href="login.php" class="text-warning text-decoration-none small d-flex align-items-center gap-2 fw-semibold" style="font-size: 0.85rem;"><i class="bi bi-box-arrow-right"></i> Cerrar Sesión</a>
            </div>
        </div>

        <!-- Contenido Principal -->
        <div class="main-content">
            <div class="content-header">
                <div>
                    <h2 class="fw-bold text-dark m-0" style="font-size: 1.75rem; letter-spacing: -0.5px;">Registro de Entrada de Lotes</h2>
                    <p class="text-muted m-0 mt-1" style="font-size: 0.9rem;">Ingresa la información detallada del medicamento recibido para actualizar las existencias.</p>
                </div>
                
                <div class="user-badge">
                    <div class="bg-light rounded-circle p-1 d-flex align-items-center justify-content-center text-secondary" style="width: 32px; height: 32px;">
                        <i class="bi bi-person"></i>
                    </div>
                    <span class="small fw-semibold text-dark"><?php echo htmlspecialchars($usuario_activo); ?></span>
                </div>
            </div>
            
            <div class="card-form">
                <form action="guardar_lote.php" method="POST">
                    <div class="row">
                        <div class="col-md-6 form-group-custom">
                            <label for="clave_producto" class="form-label">Clave del Producto / Código de Barras</label>
                            <input type="text" class="form-control" id="clave_producto" name="clave_producto" required placeholder="Ej. 0100005165">
                        </div>
                        <div class="col-md-6 form-group-custom">
                            <label for="nombre_medicamento" class="form-label">Nombre del Medicamento</label>
                            <input type="text" class="form-control" id="nombre_medicamento" name="nombre_medicamento" required placeholder="Ej. Paracetamol 500mg">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 form-group-custom">
                            <label for="numero_lote" class="form-label">Número de Lote</label>
                            <input type="text" class="form-control" id="numero_lote" name="numero_lote" required placeholder="Ej. LOTE-98234">
                        </div>
                        <div class="col-md-6 form-group-custom">
                            <label for="cantidad" class="form-label">Cantidad de Piezas / Cajas</label>
                            <input type="number" class="form-control" id="cantidad" name="cantidad" required min="1" placeholder="Ej. 150">
                        </div>
                    </div>

                    <div class="form-group-custom" style="max-width: 48%;">
                        <label for="fecha_caducidad" class="form-label">Fecha de Caducidad</label>
                        <input type="date" class="form-control" id="fecha_caducidad" name="fecha_caducidad" required>
                    </div>

                    <div class="d-flex align-items-center gap-3 mt-4 pt-2">
                        <button type="submit" class="btn-custom"><i class="bi bi-check2-circle me-1"></i> Guardar Lote en Inventario</button>
                        <a href="dashboard.php" class="btn-cancelar">Cancelar</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>