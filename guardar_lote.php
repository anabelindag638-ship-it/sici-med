<?php
/**
 * SICI-MED · guardar_lote.php
 * Valida y guarda una entrada de lote. Responde siempre redirigiendo a entradas.php
 * con un mensaje (guardado en la sesión).
 */
session_start();
require_once 'conexion.php';
date_default_timezone_set('America/Cancun');
 
if (empty($_SESSION['user']) || empty($_SESSION['clinica'])) {
    header('Location: login.php?error=3');
    exit();
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: entradas.php');
    exit();
}
 
function volver($tipo, $msg, $old = []) {
    $_SESSION['flash'] = ['tipo' => $tipo, 'msg' => $msg];
    $_SESSION['old']   = $old;
    header('Location: entradas.php');
    exit();
}
 
$clinica  = $_SESSION['clinica'];
$clave    = trim($_POST['clave_producto'] ?? '');
$nombre   = trim($_POST['nombre_medicamento'] ?? '');
$lote     = trim($_POST['numero_lote'] ?? '');
$cantidad = trim($_POST['cantidad'] ?? '');
$fecha    = trim($_POST['fecha_caducidad'] ?? '');
$old      = ['clave' => $clave, 'nombre' => $nombre, 'lote' => $lote, 'cantidad' => $cantidad, 'fecha' => $fecha];
 
// 1. Token anti-CSRF
if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
    volver('error', 'La página caducó. Intenta guardar de nuevo.', $old);
}
 
// 2. Validaciones
if (!preg_match('/^[A-Za-z0-9._-]{1,30}$/', $clave)) {
    volver('error', 'La clave solo puede llevar letras, números, punto, guion y guion bajo (máximo 30).', $old);
}
if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 150) {
    volver('error', 'El nombre del medicamento debe tener entre 2 y 150 caracteres.', $old);
}
if (!preg_match('/^[A-Za-z0-9._\/-]{1,40}$/', $lote)) {
    volver('error', 'El número de lote solo puede llevar letras, números, punto, guion, diagonal y guion bajo (máximo 40).', $old);
}
$n = filter_var($cantidad, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
if ($n === false) {
    volver('error', 'La cantidad debe ser un número entero entre 1 y 1,000,000.', $old);
}
$d = DateTime::createFromFormat('Y-m-d', $fecha);
if (!$d || $d->format('Y-m-d') !== $fecha) {
    volver('error', 'La fecha de caducidad no es válida.', $old);
}
$hoy = date('Y-m-d');
if ($fecha <= $hoy) {
    volver('error', 'No se puede registrar un lote vencido o que vence hoy. Revisa la fecha de caducidad.', $old);
}
if ($fecha > date('Y-m-d', strtotime('+15 years'))) {
    volver('error', 'La fecha de caducidad es demasiado lejana. Revísala.', $old);
}
 
// 3. Guardar (si el lote ya existe con la misma caducidad, se suman las piezas)
try {
    $st = $pdo->prepare(
        'SELECT fecha_caducidad FROM lotes
         WHERE clinica = :c AND clave_producto = :k AND numero_lote = :l LIMIT 1'
    );
    $st->execute([':c' => $clinica, ':k' => $clave, ':l' => $lote]);
    $existente = $st->fetchColumn();
 
    if ($existente !== false) {
        if (substr((string) $existente, 0, 10) !== $fecha) {
            volver('error', 'Ese lote ya está registrado con otra fecha de caducidad (' . substr((string) $existente, 0, 10) . '). Revisa el número de lote o la fecha.', $old);
        }
        $up = $pdo->prepare(
            'UPDATE lotes SET cantidad = cantidad + :n
             WHERE clinica = :c AND clave_producto = :k AND numero_lote = :l AND fecha_caducidad = :f'
        );
        $up->execute([':n' => $n, ':c' => $clinica, ':k' => $clave, ':l' => $lote, ':f' => $fecha]);
        volver('ok', "Se sumaron $n pieza(s) al lote $lote existente.");
    }
 
    $ins = $pdo->prepare(
        'INSERT INTO lotes (clave_producto, nombre_medicamento, numero_lote, cantidad, fecha_caducidad, clinica)
         VALUES (:k, :nom, :l, :n, :f, :c)'
    );
    $ins->execute([':k' => $clave, ':nom' => $nombre, ':l' => $lote, ':n' => $n, ':f' => $fecha, ':c' => $clinica]);
    volver('ok', "Lote $lote de $nombre registrado correctamente.");
} catch (PDOException $ex) {
    error_log('SICI-MED guardar_lote: ' . $ex->getMessage());
    volver('error', 'No se pudo guardar el lote. Intenta de nuevo; si sigue fallando, avisa a soporte.', $old);
}
 
