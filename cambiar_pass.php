
<?php
include 'conexion.php';

// ESCRIBE AQUÍ LA CONTRASEÑA QUE TÚ QUIERAS:
$nueva_contrasena = "123456";

// Esto la cifra automáticamente con Bcrypt
$password_hash = password_hash($nueva_contrasena, PASSWORD_DEFAULT);

// Actualiza la contraseña del usuario María Elena en la base de datos
$sql = "UPDATE usuarios SET password = :password WHERE email = 'maria.elena@caps.gob.mx'";
$stmt = $pdo->prepare($sql);
$stmt->execute(['password' => $password_hash]);

echo "¡Contraseña actualizada con éxito!<br>";
echo "Tu nuevo correo es: <b>maria.elena@caps.gob.mx</b><br>";
echo "Tu nueva contraseña es: <b>$nueva_contrasena</b>";
?>