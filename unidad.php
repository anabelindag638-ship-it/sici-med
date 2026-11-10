<?php
/**
 * SICI-MED · unidad.php
 * Cambia la unidad que ve el administrador (o "todas"). Solo responde a POST.
 */
require_once 'auth.php';
requierePermiso('ver_todas_unidades');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrfValido()) {
    $u = $_POST['unidad'] ?? '';
    $_SESSION['unidad_vista'] = in_array($u, UNIDADES, true) ? $u : '';
}

$permitidas = ['dashboard.php', 'alertas.php', 'entradas.php', 'usuarios.php', 'perfil.php'];
$volver  = $_POST['volver'] ?? 'dashboard.php';
$destino = in_array($volver, $permitidas, true) ? $volver : 'dashboard.php';

if (!headers_sent()) {
    header('Location: ' . $destino);
} else {
    // Si algo ya imprimió texto antes (por ejemplo un espacio antes de <?php), no se puede redirigir: se muestra el enlace
    echo '<p>Unidad actualizada. <a href="' . htmlspecialchars($destino, ENT_QUOTES, 'UTF-8') . '">Continuar</a></p>';
}
exit();