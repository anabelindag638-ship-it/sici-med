<?php
/**
 * SICI-MED · guardar_lote.php
 * Valida y guarda una entrada de lote. Solo roles con permiso "registrar_entradas".
 * Responde siempre redirigiendo a entradas.php con un mensaje (guardado en la sesión).
 */
require_once 'conexion.php';
require_once 'auth.php';
requierePermiso('registrar_entradas');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: entradas.php');
    exit();
}

function volver($tipo, $msg, $old = []) {
    $_SESSION['flash'] = ['tipo' => $tipo, 'msg' => $msg];
    $_SESSION['old']   = $old;
    // "Guardar y escanear otro": al volver al formulario se abre la cámara de nuevo
    if ($tipo === 'ok' && isset($_POST['seguir'])) { $_SESSION['seguir'] = 1; }
    header('Location: entradas.php');
    exit();
}

$clave    = trim($_POST['clave_producto'] ?? '');
$nombre   = trim($_POST['nombre_medicamento'] ?? '');
$lote     = trim($_POST['numero_lote'] ?? '');
$cantidad = trim($_POST['cantidad'] ?? '');
$fecha    = trim($_POST['fecha_caducidad'] ?? '');
// El administrador elige la unidad; el personal siempre guarda en la suya
$clinica  = puede('ver_todas_unidades') ? trim($_POST['unidad'] ?? '') : $_SESSION['clinica'];
$old      = ['clave' => $clave, 'nombre' => $nombre, 'lote' => $lote, 'cantidad' => $cantidad, 'fecha' => $fecha, 'unidad' => $clinica];

if (!csrfValido()) {
    volver('error', 'La página caducó. Intenta guardar de nuevo.', $old);
}
if (puede('ver_todas_unidades') && !in_array($clinica, UNIDADES, true)) {
    volver('error', 'Elige la unidad que recibe el lote.', $old);
}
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
if ($fecha <= date('Y-m-d')) {
    volver('error', 'No se puede registrar un lote vencido o que vence hoy. Revisa la fecha de caducidad.', $old);
}
if ($fecha > date('Y-m-d', strtotime('+15 years'))) {
    volver('error', 'La fecha de caducidad es demasiado lejana. Revísala.', $old);
}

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
        volver('ok', "Se sumaron $n pieza(s) al lote $lote existente en $clinica.");
    }

    $ins = $pdo->prepare(
        'INSERT INTO lotes (clave_producto, nombre_medicamento, numero_lote, cantidad, fecha_caducidad, clinica)
         VALUES (:k, :nom, :l, :n, :f, :c)'
    );
    $ins->execute([':k' => $clave, ':nom' => $nombre, ':l' => $lote, ':n' => $n, ':f' => $fecha, ':c' => $clinica]);
    volver('ok', "Lote $lote de $nombre registrado correctamente en $clinica.");
} catch (PDOException $ex) {
    error_log('SICI-MED guardar_lote: ' . $ex->getMessage());
    volver('error', 'No se pudo guardar el lote. Intenta de nuevo; si sigue fallando, avisa a soporte.', $old);
}