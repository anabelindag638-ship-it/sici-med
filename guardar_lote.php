<?php
session_start();
include 'conexion.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $clave = $_POST['clave_producto'];
    $nombre = $_POST['nombre_medicamento'];
    $lote = $_POST['numero_lote'];
    $cantidad = $_POST['cantidad'];
    $caducidad = $_POST['fecha_caducidad'];
    $clinica = $_SESSION['clinica'];

    // Validación estricta: Rechazar medicamentos caducados
    $hoy = date('Y-m-d');
    if ($caducidad <= $hoy) {
        echo "<script>alert('Error crítico: No se puede registrar un lote con fecha de caducidad pasada o vencida.'); window.location='entradas.php';</script>";
        exit();
    }

    try {
        $sql = "INSERT INTO lotes (clave_producto, nombre_medicamento, numero_lote, cantidad, fecha_caducidad, clinica) 
                VALUES (:clave, :nombre, :lote, :cantidad, :caducidad, :clinica)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'clave' => $clave,
            'nombre' => $nombre,
            'lote' => $lote,
            'cantidad' => $cantidad,
            'caducidad' => $caducidad,
            'clinica' => $clinica
        ]);

        echo "<script>alert('¡Lote registrado exitosamente en el sistema!'); window.location='dashboard.php';</script>";
    } catch (PDOException $e) {
        echo "<script>alert('Error al guardar: " . $e->getMessage() . "'); window.location='entradas.php';</script>";
    }
}
?>