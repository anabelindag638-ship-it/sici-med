<?php
/**
 * SICI-MED · auth.php
 * Sesión, roles, permisos y utilidades. Todas las páginas lo usan (a través de layout.php).
 */
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
date_default_timezone_set('America/Cancun');

/* ---------- Roles ---------- */
const ROLES = [
    'administrador' => 'Administrador',
    'personal'      => 'Personal',
    'empleado'      => 'Empleado',
];

/* ---------- Unidades (deben coincidir con el texto guardado en usuarios.clinica y lotes.clinica) ---------- */
const UNIDADES = [
    'CAPS Luis Donaldo Colosio',
    'CAPS 28 de Julio',
    'CAPS Gonzalo Guerrero',
    'CAPS Villas del Sol',
    'CAPS El Petén',
    'CAPS Nicté-Ha',
    'DIF Municipal Playa del Carmen',
];

/* ---------- Permisos: aquí se decide qué puede hacer cada rol ----------
 * ver_todas_unidades  → ve y cambia entre todas las unidades
 * registrar_entradas  → puede dar de alta lotes
 * gestionar_usuarios  → crea, edita y desactiva usuarios
 * (dashboard, alertas y perfil los ve cualquier rol)
 */
const PERMISOS = [
    'administrador' => ['ver_todas_unidades', 'registrar_entradas', 'gestionar_usuarios'],
    'personal'      => ['registrar_entradas'],
    'empleado'      => [],
];

function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

function rolActual() {
    $r = $_SESSION['rol'] ?? '';
    return array_key_exists($r, ROLES) ? $r : 'empleado';
}

function puede($permiso) {
    return in_array($permiso, PERMISOS[rolActual()], true);
}

/* Exige sesión iniciada (con correo y rol). Si no, manda al login. */
function requiereSesion() {
    if (empty($_SESSION['user']) || empty($_SESSION['clinica']) || empty($_SESSION['email']) || empty($_SESSION['rol'])) {
        header('Location: login.php?error=3');
        exit();
    }
}

/* Exige un permiso. Si el rol no lo tiene, regresa al dashboard con un aviso. */
function requierePermiso($permiso) {
    requiereSesion();
    if (!puede($permiso)) {
        $_SESSION['aviso'] = 'Tu rol (' . ROLES[rolActual()] . ') no tiene permiso para esa sección.';
        header('Location: dashboard.php');
        exit();
    }
}

/* Unidad que se está viendo. null = todas (solo el administrador puede). */
function unidadActiva() {
    if (puede('ver_todas_unidades')) {
        $u = $_SESSION['unidad_vista'] ?? '';
        return in_array($u, UNIDADES, true) ? $u : null;
    }
    return $_SESSION['clinica'];
}

function csrfToken() {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
    return $_SESSION['csrf'];
}

function csrfValido() {
    return hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '');
}

/* ---------- Fechas ---------- */
function fechaMx($f) {
    $d = DateTime::createFromFormat('Y-m-d', substr((string) $f, 0, 10));
    return $d ? $d->format('d/m/Y') : (string) $f;
}

function diasRestantes($f) {
    $hoy = new DateTime('today');
    $cad = new DateTime(substr((string) $f, 0, 10));
    return (int) $hoy->diff($cad)->format('%r%a');
}

function textoDias($d) {
    if ($d < 0)   return 'Venció hace ' . abs($d) . (abs($d) === 1 ? ' día' : ' días');
    if ($d === 0) return 'Vence hoy';
    return $d === 1 ? 'Falta 1 día' : 'Faltan ' . $d . ' días';
}