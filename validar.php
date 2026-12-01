<?php
/**
 * SICI-MED · validar.php
 * Revisa correo, contraseña y rol. Si todo coincide, inicia la sesión.
 * Bloquea la cuenta 15 minutos después de 5 contraseñas incorrectas seguidas.
 * Códigos de error hacia login.php: 1 credenciales · 2 rol distinto · 4 sistema · 5 desactivada · 6 bloqueada
 */
session_start();
require_once 'conexion.php';
date_default_timezone_set('America/Cancun');

const MAX_INTENTOS = 5;
const MINUTOS_BLOQUEO = 15;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit();
}

$email = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';
$rolElegido = $_POST['rol'] ?? '';
$ahora = date('Y-m-d H:i:s');

try {
    $stmt = $pdo->prepare('SELECT nombre, email, password, clinica, rol, activo, debe_cambiar, ultimo_acceso, intentos_fallidos, bloqueado_hasta
                           FROM usuarios WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $u = $stmt->fetch(PDO::FETCH_ASSOC);

    // 0. Cuenta bloqueada por intentos fallidos
    if ($u && !empty($u['bloqueado_hasta']) && $u['bloqueado_hasta'] > $ahora) {
        header('Location: login.php?error=6');
        exit();
    }

    // 1. Correo y contraseña (mismo mensaje si falla cualquiera de los dos)
    if (!$u || !password_verify($password, $u['password'])) {
        if ($u) {
            $intentos = (int) $u['intentos_fallidos'] + 1;
            if ($intentos >= MAX_INTENTOS) {
                $hasta = date('Y-m-d H:i:s', time() + MINUTOS_BLOQUEO * 60);
                $pdo->prepare('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = :h WHERE email = :e')
                    ->execute([':h' => $hasta, ':e' => $email]);
                header('Location: login.php?error=6');
                exit();
            }
            $pdo->prepare('UPDATE usuarios SET intentos_fallidos = :i WHERE email = :e')
                ->execute([':i' => $intentos, ':e' => $email]);
        }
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

    // Todo bien: se limpian los intentos y se guarda el acceso
    $pdo->prepare('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL, ultimo_acceso = :a WHERE email = :e')
        ->execute([':a' => $ahora, ':e' => $email]);
} catch (PDOException $e) {
    error_log('SICI-MED validar: ' . $e->getMessage());
    header('Location: login.php?error=4');
    exit();
}

session_regenerate_id(true);
$_SESSION['user']             = $u['nombre'];
$_SESSION['email']            = $u['email'];
$_SESSION['clinica']          = $u['clinica'];
$_SESSION['rol']              = $u['rol'];
$_SESSION['debe_cambiar']     = (int) $u['debe_cambiar'] === 1;
$_SESSION['acceso_anterior']  = $u['ultimo_acceso'];   // para mostrarlo en Mi perfil
$_SESSION['ultima_actividad'] = time();
unset($_SESSION['unidad_vista'], $_SESSION['alertas_leidas']);

header('Location: ' . ($_SESSION['debe_cambiar'] ? 'perfil.php' : 'dashboard.php'));
exit();
