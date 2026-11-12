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
 * registrar_salidas  → puede dar salida a lotes (dispensación, transferencia, mermas)
 * ver_reportes        → puede generar y exportar reportes (de su unidad; el admin, de todas)
 * gestionar_usuarios  → crea, edita y desactiva usuarios
 * (dashboard, alertas y perfil los ve cualquier rol)
 */
const PERMISOS = [
    'administrador' => ['ver_todas_unidades', 'registrar_entradas', 'registrar_salidas', 'ver_reportes', 'gestionar_usuarios'],
    'personal'      => ['registrar_entradas', 'registrar_salidas', 'ver_reportes'],
];

/* ---------- Motivos de salida (clave guardada en la base => texto que se muestra) ---------- */
const MOTIVOS_SALIDA = [
    'dispensacion'  => 'Dispensación a paciente',
    'transferencia' => 'Transferencia a otra unidad',
    'caducado'      => 'Merma: caducado',
    'danado'        => 'Merma: dañado',
    'extravio'      => 'Merma: extravío',
    'otro'          => 'Otro',
];
const MOTIVOS_MERMA = ['caducado', 'danado', 'extravio'];

function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

function rolActual() {
    $r = $_SESSION['rol'] ?? '';
    return array_key_exists($r, ROLES) ? $r : 'personal'; // si el rol no se reconoce, el de menos permisos
}

function puede($permiso) {
    return in_array($permiso, PERMISOS[rolActual()], true);
}

const INACTIVIDAD_MAX = 1800; // segundos sin actividad antes de cerrar la sesión (30 min)

/* Cierra la sesión y manda al login con un código de error. */
function terminarSesion($codigo) {
    $_SESSION = [];
    header('Location: login.php?error=' . $codigo);
    exit();
}

/* Exige sesión iniciada. Además: cierra por inactividad, revisa en la base que la cuenta
 * siga activa (y actualiza el rol si un administrador lo cambió) y obliga a cambiar la
 * contraseña temporal antes de usar el sistema. */
function requiereSesion() {
    if (empty($_SESSION['user']) || empty($_SESSION['clinica']) || empty($_SESSION['email']) || empty($_SESSION['rol'])) {
        header('Location: login.php?error=3');
        exit();
    }

    // 1. Inactividad
    $ahora = time();
    if (isset($_SESSION['ultima_actividad']) && ($ahora - $_SESSION['ultima_actividad']) > INACTIVIDAD_MAX) {
        terminarSesion(7);
    }
    $_SESSION['ultima_actividad'] = $ahora;

    // 2. La cuenta sigue existiendo, activa, y con el mismo rol/unidad
    global $pdo;
    if (isset($pdo) && $pdo instanceof PDO) {
        try {
            $st = $pdo->prepare('SELECT nombre, clinica, rol, activo, debe_cambiar FROM usuarios WHERE email = :e LIMIT 1');
            $st->execute([':e' => $_SESSION['email']]);
            $u = $st->fetch(PDO::FETCH_ASSOC);
            if (!$u) { terminarSesion(3); }
            if ((int) $u['activo'] !== 1) { terminarSesion(5); }
            $_SESSION['user']         = $u['nombre'];
            $_SESSION['clinica']      = $u['clinica'];
            $_SESSION['rol']          = $u['rol'];
            $_SESSION['debe_cambiar'] = (int) $u['debe_cambiar'] === 1;
        } catch (PDOException $ex) {
            error_log('SICI-MED requiereSesion: ' . $ex->getMessage());
        }
    }

    // 3. Contraseña temporal: solo puede entrar a Mi perfil (o cerrar sesión)
    if (!empty($_SESSION['debe_cambiar'])) {
        $pagina = basename($_SERVER['SCRIPT_NAME'] ?? '');
        if (!in_array($pagina, ['perfil.php', 'logout.php'], true)) {
            header('Location: perfil.php');
            exit();
        }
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
function fechaHoraMx($f) {
    if (!$f) { return '—'; }
    try { return (new DateTime($f))->format('d/m/Y H:i'); } catch (Exception $x) { return (string) $f; }
}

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