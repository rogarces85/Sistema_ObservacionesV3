<?php
/**
 * Punto de entrada del sistema
 * Determina si mostrar login o la aplicación principal
 */

require_once 'config/config.php';
require_once 'config/constants.php';

// Nunca aceptar credenciales por GET: quedarían en la URL, el historial y
// los logs del servidor. Se limpia la URL y se vuelve al login normal.
if (isset($_GET['username']) || isset($_GET['password'])) {
    header('Location: index.php');
    exit;
}

if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    header('Location: index.php');
    exit;
}

// Si no hay sesión activa o está incompleta, mostrar login
if (
    !isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true ||
    !isset($_SESSION['user_id']) || !isset($_SESSION['rol'])
) {
    // Sesión inválida o a medio construir: limpiar para no dejar
    // residuos que hagan fallar a las vistas con "Undefined array key".
    $_SESSION = [];
    include 'views/login.php';
    exit;
}

// Usuario autenticado - mostrar la aplicación
$page = $_GET['page'] ?? 'dashboard';
$allowedPages = ['dashboard', 'observaciones', 'supervision', 'reportes', 'boletin', 'usuarios', 'perfil', 'asignaciones', 'eliminadas', 'establecimientos'];

// Validar que la página existe
if (!in_array($page, $allowedPages)) {
    $page = 'dashboard';
}

// Verificar permisos por rol
$userRole = $_SESSION['rol'] ?? '';
if ($page === 'supervision' && $userRole !== ROL_SUPERVISOR) {
    $page = 'dashboard'; // Redirigir si no tiene permisos
}
if ($page === 'usuarios' && $userRole !== ROL_SUPERVISOR) {
    $page = 'dashboard'; // Solo supervisores pueden gestionar usuarios
}
if ($page === 'asignaciones' && $userRole !== ROL_SUPERVISOR) {
    $page = 'dashboard'; // Solo supervisores pueden gestionar asignaciones
}
if ($page === 'eliminadas' && $userRole !== ROL_SUPERVISOR) {
    $page = 'dashboard'; // Solo supervisores pueden ver eliminadas
}
if ($page === 'establecimientos' && $userRole !== ROL_SUPERVISOR) {
    $page = 'dashboard'; // Solo supervisores pueden gestionar establecimientos
}
if ($page === 'boletin' && $userRole !== ROL_SUPERVISOR) {
    $page = 'dashboard'; // El boletin informativo es un documento institucional
}

// Incluir header
include 'includes/header.php';

// Incluir la vista correspondiente
$viewFile = "views/{$page}.php";
if (file_exists($viewFile)) {
    include $viewFile;
} else {
    echo '<div class="p-6"><h2 class="text-xl font-bold text-slate-800">Página no encontrada</h2></div>';
}

// Incluir footer
include 'includes/footer.php';
