<?php
/**
 * SICI-MED · validar.php
 * Revisa correo, contraseña y rol. Si todo coincide, inicia la sesión.
 * Códigos de error hacia login.php: 1 credenciales · 2 rol distinto · 4 sistema · 5 cuenta desactivada
 */
session_start();
require_once 'conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit();
}

$email = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';
$rolElegido = $_POST['rol'] ?? '';

try {
    $stmt = $pdo->prepare('SELECT nombre, email, password, clinica, rol, activo FROM usuarios WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $u = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('SICI-MED validar: ' . $e->getMessage());
    header('Location: login.php?error=4');
    exit();
}

// 1. Correo y contraseña (mismo mensaje si falla cualquiera de los dos)
if (!$u || !password_verify($password, $u['password'])) {
    header('Location: login.php?error=1');
    exit();
}
// 2. Cuenta activa
if ((int) $u['activo'] !== 1) {
    header('Location: login.php?error=5');
    exit();
}
// 3. El rol elegido debe ser el de la cuenta (no se puede "subir" de rol desde el login)
if ($rolElegido !== $u['rol']) {
    header('Location: login.php?error=2');
    exit();
}

session_regenerate_id(true);
$_SESSION['user']    = $u['nombre'];
$_SESSION['email']   = $u['email'];
$_SESSION['clinica'] = $u['clinica'];
$_SESSION['rol']     = $u['rol'];
unset($_SESSION['unidad_vista'], $_SESSION['alertas_leidas']);
header('Location: dashboard.php');
exit();