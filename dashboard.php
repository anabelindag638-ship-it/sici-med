<?php
session_start();
$clinica_activa = isset($_GET['clinica']) ? $_GET['clinica'] : (isset($_SESSION['clinica']) ? $_SESSION['clinica'] : "CAPS Luis Donaldo Colosio");
$usuario_activo = "María Elena (Encargada)";
$_SESSION['clinica'] = $clinica_activa;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SICI-MED - Dashboard</title>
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
            max-width: 1000px;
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
        .card-stat {
            border: none;
            border-radius: 14px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.03);
            background: white;
            padding: 1.8rem;
            border: 1px solid #e2e8f0;
        }
        .table-card {
            border: none;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.03);
            background: white;
            padding: 2.5rem;
            max-width: 1000px;
            width: 100%;
            border: 1px solid #e2e8f0;
        }
        .badge-optimo { background-color: #dcfce7; color: #166534; font-weight: 600; padding: 6px 12px; border-radius: 20px; font-size: 0.75rem; }
        .badge-proximo { background-color: #fef9c3; color: #854d0e; font-weight: 600; padding: 6px 12px; border-radius: 20px; font-size: 0.75rem; }
        .btn-custom {
            background-color: #1a6b77;
            color: white;
            border-radius: 9px;
            font-weight: 600;
            padding: 0.6rem 1.2rem;
            font-size: 0.9rem;
            border: none;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-custom:hover {
            background-color: #13525c;
            color: white;
        }
    </style>
</head>
<body>

    <div class="dashboard-wrapper">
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
                    <li class="nav-item"><a href="dashboard.php" class="nav-link active"><i class="bi bi-speedometer2"></i> Dashboard</a></li>
                    <li class="nav-item"><a href="entradas.php" class="nav-link"><i class="bi bi-box-arrow-in-down"></i> Entrada de Lotes</a></li>
                </ul>
            </div>
            
            <div>
                <hr class="text-white-50 mb-3">
                <a href="login.php" class="text-warning text-decoration-none small d-flex align-items-center gap-2 fw-semibold" style="font-size: 0.85rem;"><i class="bi bi-box-arrow-right"></i> Cerrar Sesión</a>
            </div>
        </div>

        <div class="main-content">
            <div class="content-header">
                <div>
                    <h2 class="fw-bold text-dark m-0" style="font-size: 1.75rem; letter-spacing: -0.5px;">Panel General de Inventario</h2>
                    <p class="text-muted m-0 mt-1" style="font-size: 0.9rem;">Monitoreo de existencias y control de caducidades en tiempo real.</p>
                </div>
                
                <div class="user-badge">
                    <div class="bg-light rounded-circle p-1 d-flex align-items-center justify-content-center text-secondary" style="width: 32px; height: 32px;">
                        <i class="bi bi-person"></i>
                    </div>
                    <span class="small fw-semibold text-dark"><?php echo htmlspecialchars($usuario_activo); ?></span>
                </div>
            </div>

            <div class="row g-4 mb-4" style="max-width: 1000px;">
                <div class="col-md-4">
                    <div class="card-stat">
                        <span class="text-muted small fw-semibold d-block mb-1">Lotes Registrados</span>
                        <h3 class="fw-bold m-0 text-dark">12</h3>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card-stat">
                        <span class="text-muted small fw-semibold d-block mb-1">Piezas Totales en Stock</span>
                        <h3 class="fw-bold m-0 text-dark">1,850</h3>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card-stat">
                        <span class="text-muted small fw-semibold d-block mb-1">Alertas de Caducidad</span>
                        <h3 class="fw-bold m-0 text-danger">2</h3>
                    </div>
                </div>
            </div>

            <div class="table-card">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4 class="fw-bold m-0" style="color: #1a6b77; font-size: 1.15rem;">Existencias Vigentes (Orden FEFO)</h4>
                    <a href="entradas.php" class="btn-custom"><i class="bi bi-plus-lg"></i> Nueva Entrada</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr class="text-secondary small">
                                <th>Clave / Código</th>
                                <th>Medicamento</th>
                                <th>No. Lote</th>
                                <th>Cantidad</th>
                                <th>Caducidad</th>
                                <th>Estado / Semáforo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><span class="fw-semibold text-secondary">0100005165</span></td>
                                <td><span class="fw-bold text-dark">Paracetamol 500mg</span></td>
                                <td><code class="text-dark bg-light px-2 py-1 rounded">MET-261014</code></td>
                                <td><span class="fw-semibold">350 pzas</span></td>
                                <td>15/10/2028</td>
                                <td><span class="badge-optimo"><i class="bi bi-check-circle me-1"></i> Óptimo</span></td>
                            </tr>
                            <tr>
                                <td><span class="fw-semibold text-secondary">0100002231</span></td>
                                <td><span class="fw-bold text-dark">Metformina 850mg</span></td>
                                <td><code class="text-dark bg-light px-2 py-1 rounded">MET-88321</code></td>
                                <td><span class="fw-semibold">120 pzas</span></td>
                                <td>28/11/2026</td>
                                <td><span class="badge-proximo"><i class="bi bi-exclamation-circle me-1"></i> Próximo a vencer</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</body>
</html>