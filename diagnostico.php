<?php
/**
 * SICI-MED · diagnostico.php   (TEMPORAL: bórralo cuando todo funcione)
 * Revisa que cada archivo tenga el contenido correcto y sin errores de sintaxis.
 * Ábrelo en:  http://localhost/sici-med/diagnostico.php
 */
header('Content-Type: text/html; charset=utf-8');

// Qué debe contener cada archivo (palabras clave que solo aparecen en el archivo correcto)
$esperado = [
    'auth.php'         => ['const ROLES', 'function puede'],
    'layout.php'       => ['function layoutInicio', 'function barraLateral', 'function encabezado', 'function layoutFin'],
    'estilos.css'      => ['.sidebar', '.cardx'],
    'unidad.php'       => ['unidad_vista'],
    'usuarios.php'     => ['gestionar_usuarios'],
    'login.php'        => ['name="rol"'],
    'validar.php'      => ["\$_SESSION['rol']"],
    'dashboard.php'    => ['layoutInicio', 'unidadActiva'],
    'entradas.php'     => ['registrar_entradas'],
    'guardar_lote.php' => ['registrar_entradas', 'csrfValido'],
    'alertas.php'      => ['UMBRAL_STOCK_BAJO'],
    'perfil.php'       => ['accion'],
];

$filas = [];
foreach ($esperado as $archivo => $marcas) {
    $ruta = __DIR__ . '/' . $archivo;
    $fila = ['archivo' => $archivo, 'estado' => 'OK', 'detalle' => []];

    if (!is_file($ruta)) {
        $fila['estado'] = 'NO EXISTE';
        $fila['detalle'][] = 'Falta crear este archivo en la carpeta sici-med.';
        $filas[] = $fila;
        continue;
    }
    $src = file_get_contents($ruta);
    if (trim($src) === '') {
        $fila['estado'] = 'VACÍO';
        $fila['detalle'][] = 'El archivo está vacío: pega dentro el contenido completo.';
        $filas[] = $fila;
        continue;
    }

    $esCss = substr($archivo, -4) === '.css';
    if ($esCss && strpos($src, '<?php') !== false) {
        $fila['detalle'][] = 'Tiene código PHP: en este archivo solo va CSS.';
    }
    if (!$esCss) {
        if (strpos(ltrim($src), '<?php') !== 0) {
            $fila['detalle'][] = 'No empieza con <?php (¿se pegó otro contenido?).';
        }
        try {
            token_get_all($src, TOKEN_PARSE);
        } catch (ParseError $e) {
            $fila['detalle'][] = 'Error de sintaxis en la línea ' . $e->getLine() . ': ' . $e->getMessage();
        }
    }
    foreach ($marcas as $m) {
        if (strpos($src, $m) === false) {
            $fila['detalle'][] = 'No se encontró «' . $m . '»: el contenido no parece ser el de este archivo.';
        }
    }
    if ($fila['detalle']) { $fila['estado'] = 'REVISAR'; }
    $filas[] = $fila;
}

// Columnas nuevas en la base de datos
$bd = [];
$errBd = null;
try {
    require __DIR__ . '/conexion.php';
    $cols = $pdo->query('SHOW COLUMNS FROM usuarios')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['rol', 'activo'] as $c) { $bd[$c] = in_array($c, $cols, true); }
} catch (Throwable $e) {
    $errBd = $e->getMessage();
}

function h($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>SICI-MED · Diagnóstico</title>
<style>
    body { font-family: Arial, sans-serif; margin: 30px; color: #1e293b; }
    table { border-collapse: collapse; width: 100%; max-width: 980px; }
    th, td { border: 1px solid #cbd5e1; padding: 8px 10px; text-align: left; vertical-align: top; font-size: 14px; }
    th { background: #f1f5f9; }
    .ok { color: #166534; font-weight: bold; }
    .mal { color: #b91c1c; font-weight: bold; }
</style>
</head>
<body>
<h1>Diagnóstico de SICI-MED</h1>
<p>PHP <?= h(PHP_VERSION) ?> · Carpeta: <?= h(__DIR__) ?></p>

<h2>Archivos</h2>
<table>
    <tr><th>Archivo</th><th>Estado</th><th>Detalle</th></tr>
    <?php foreach ($filas as $f): ?>
    <tr>
        <td><?= h($f['archivo']) ?></td>
        <td class="<?= $f['estado'] === 'OK' ? 'ok' : 'mal' ?>"><?= h($f['estado']) ?></td>
        <td><?= $f['detalle'] ? h(implode(' | ', $f['detalle'])) : '—' ?></td>
    </tr>
    <?php endforeach; ?>
</table>

<h2>Base de datos (tabla usuarios)</h2>
<?php if ($errBd): ?>
    <p class="mal">No se pudo conectar: <?= h($errBd) ?></p>
<?php else: foreach ($bd as $col => $existe): ?>
    <p>Columna <b><?= h($col) ?></b>: <span class="<?= $existe ? 'ok' : 'mal' ?>"><?= $existe ? 'existe' : 'FALTA (ejecuta roles.sql)' ?></span></p>
<?php endforeach; endif; ?>

<p><i>Cuando todo salga en OK, borra este archivo (diagnostico.php).</i></p>
</body>
</html>