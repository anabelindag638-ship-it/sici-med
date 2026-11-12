<?php
/**
 * SICI-MED · guardar_salida.php
 * Valida y registra una salida de lote (dispensación, transferencia o merma).
 * Todo ocurre en una transacción: se descuenta del lote, se suma al destino (si es transferencia)
 * y se guarda el movimiento. Si algo falla, no se cambia nada.
 */
require_once 'conexion.php';
require_once 'auth.php';
requierePermiso('registrar_salidas');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: salidas.php');
    exit();
}

$unidad = puede('ver_todas_unidades') ? trim($_POST['unidad'] ?? '') : $_SESSION['clinica'];
$q      = mb_substr(trim($_POST['q'] ?? ''), 0, 60);

function volver($tipo, $msg) {
    global $unidad, $q;
    $_SESSION['flash'] = ['tipo' => $tipo, 'msg' => $msg];
    $qs = array_filter(['unidad' => $unidad, 'q' => $q], function ($v) { return $v !== ''; });
    header('Location: salidas.php' . ($qs ? '?' . http_build_query($qs) : ''));
    exit();
}

$clave    = trim($_POST['clave_producto'] ?? '');
$lote     = trim($_POST['numero_lote'] ?? '');
$fecha    = trim($_POST['fecha_caducidad'] ?? '');
$cantidad = trim($_POST['cantidad'] ?? '');
$motivo   = $_POST['motivo'] ?? '';
$destino  = trim($_POST['destino'] ?? '');
$obs      = mb_substr(trim($_POST['observaciones'] ?? ''), 0, 255);
$hoy      = date('Y-m-d');

if (!csrfValido())                                   volver('error', 'La página caducó. Intenta de nuevo.');
if (!in_array($unidad, UNIDADES, true))              volver('error', 'Unidad no válida.');
if (!preg_match('/^[A-Za-z0-9._-]{1,30}$/', $clave)) volver('error', 'La clave del producto no es válida.');
if (!preg_match('/^[A-Za-z0-9._\/-]{1,40}$/', $lote)) volver('error', 'El número de lote no es válido.');
$d = DateTime::createFromFormat('Y-m-d', $fecha);
if (!$d || $d->format('Y-m-d') !== $fecha)           volver('error', 'La fecha de caducidad del lote no es válida.');
$n = filter_var($cantidad, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
if ($n === false)                                    volver('error', 'La cantidad debe ser un número entero mayor a 0.');
if (!array_key_exists($motivo, MOTIVOS_SALIDA))      volver('error', 'Elige el motivo de la salida.');

if ($motivo === 'transferencia') {
    if (!in_array($destino, UNIDADES, true) || $destino === $unidad) volver('error', 'Elige la unidad a la que se transfiere (distinta a la de origen).');
} else {
    $destino = '';
}
$vencido = ($fecha < $hoy);
if ($vencido && in_array($motivo, ['dispensacion', 'transferencia'], true)) {
    volver('error', 'Ese lote ya venció: no se puede dispensar ni transferir. Regístralo como «Merma: caducado».');
}
if (!$vencido && $motivo === 'caducado') {
    volver('error', 'Ese lote todavía no vence. Elige otro motivo (por ejemplo dañado o extravío).');
}

try {
    $pdo->beginTransaction();

    $fallo = function ($msg) use ($pdo) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        volver('error', $msg);
    };

    // 1. El lote de origen (se bloquea la fila para que dos personas no saquen lo mismo a la vez)
    $st = $pdo->prepare('SELECT cantidad, nombre_medicamento FROM lotes
                         WHERE clinica = :c AND clave_producto = :k AND numero_lote = :l AND fecha_caducidad = :f FOR UPDATE');
    $st->execute([':c' => $unidad, ':k' => $clave, ':l' => $lote, ':f' => $fecha]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row)                          $fallo('No se encontró ese lote en ' . $unidad . '.');
    if ((int) $row['cantidad'] < $n)    $fallo('Solo hay ' . (int) $row['cantidad'] . ' pieza(s) en ese lote; no se pueden sacar ' . $n . '.');

    $nombre = $row['nombre_medicamento'];
    $quedan = (int) $row['cantidad'] - $n;

    // 2. Se descuenta
    $up = $pdo->prepare('UPDATE lotes SET cantidad = cantidad - :n
                         WHERE clinica = :c AND clave_producto = :k AND numero_lote = :l AND fecha_caducidad = :f AND cantidad >= :n2');
    $up->execute([':n' => $n, ':n2' => $n, ':c' => $unidad, ':k' => $clave, ':l' => $lote, ':f' => $fecha]);

    // 3. Si es transferencia, el lote entra a la unidad destino
    if ($motivo === 'transferencia') {
        $st = $pdo->prepare('SELECT fecha_caducidad FROM lotes WHERE clinica = :c AND clave_producto = :k AND numero_lote = :l LIMIT 1 FOR UPDATE');
        $st->execute([':c' => $destino, ':k' => $clave, ':l' => $lote]);
        $existe = $st->fetchColumn();
        if ($existe !== false) {
            if (substr((string) $existe, 0, 10) !== $fecha) {
                $fallo('En ' . $destino . ' ya existe ese número de lote con otra fecha de caducidad. Revisa antes de transferir.');
            }
            $pdo->prepare('UPDATE lotes SET cantidad = cantidad + :n WHERE clinica = :c AND clave_producto = :k AND numero_lote = :l AND fecha_caducidad = :f')
                ->execute([':n' => $n, ':c' => $destino, ':k' => $clave, ':l' => $lote, ':f' => $fecha]);
        } else {
            $pdo->prepare('INSERT INTO lotes (clave_producto, nombre_medicamento, numero_lote, cantidad, fecha_caducidad, clinica)
                           VALUES (:k, :nom, :l, :n, :f, :c)')
                ->execute([':k' => $clave, ':nom' => $nombre, ':l' => $lote, ':n' => $n, ':f' => $fecha, ':c' => $destino]);
        }
    }

    // 4. Se guarda el movimiento (historial para reportes)
    $pdo->prepare('INSERT INTO salidas (clinica, clave_producto, nombre_medicamento, numero_lote, fecha_caducidad, cantidad, motivo, destino, observaciones, usuario_email, usuario_nombre, creado_en)
                   VALUES (:c, :k, :nom, :l, :f, :n, :m, :d, :o, :ue, :un, :t)')
        ->execute([':c' => $unidad, ':k' => $clave, ':nom' => $nombre, ':l' => $lote, ':f' => $fecha, ':n' => $n, ':m' => $motivo,
                   ':d' => $destino !== '' ? $destino : null, ':o' => $obs !== '' ? $obs : null,
                   ':ue' => $_SESSION['email'], ':un' => $_SESSION['user'], ':t' => date('Y-m-d H:i:s')]);

    $pdo->commit();

    $texto = "Salida registrada: $n pieza(s) de $nombre (lote $lote) · " . MOTIVOS_SALIDA[$motivo]
           . ($destino !== '' ? " → $destino" : '') . ". Quedan $quedan pieza(s) en ese lote.";
    volver('ok', $texto);
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('SICI-MED guardar_salida: ' . $ex->getMessage());
    $falta = ($ex->getCode() === '42S02');
    volver('error', $falta ? 'Falta crear la tabla de salidas: ejecuta salidas.sql en phpMyAdmin.' : 'No se pudo registrar la salida. Intenta de nuevo; no se cambió ninguna existencia.');
}