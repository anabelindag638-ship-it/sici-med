<?php
session_start();
require_once 'conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit();
}

$email    = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

try {
    $stmt = $pdo->prepare('SELECT nombre, email, password, clinica FROM usuarios WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('SICI-MED validar: ' . $e->getMessage());
    header('Location: login.php?error=4');
    exit();
}

if ($usuario && password_verify($password, $usuario['password'])) {
    session_regenerate_id(true);
    $_SESSION['user']    = $usuario['nombre'];
    $_SESSION['email']   = $usuario['email'];
    $_SESSION['clinica'] = $usuario['clinica'];
    header('Location: dashboard.php');
    exit();
}

header('Location: login.php?error=1');
exit();