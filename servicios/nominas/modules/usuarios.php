<?php
// modules/usuarios.php - Gestión de Usuarios del Sistema
require_once '../config/database.php';
require_once '../includes/funciones.php';

// Iniciar sesión
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Verificar sesión
if (!isset($_SESSION['usuario_id']) && !isset($_SESSION['logged_in'])) {
    header('Location: ../login.php');
    exit();
}

// Control de acceso por rol: solo quienes tienen permiso de ver usuarios
if (!permiso_puede('usuarios', 'ver')) {
    permiso_denegar_acceso('Usuarios');
}

// Datos del usuario desde sesión
$user_nombre_completo = $_SESSION['usuario_nombre'] ?? $_SESSION['user_nombre'] ?? 'Usuario';
$user_rol_codigo = $_SESSION['usuario_rol'] ?? $_SESSION['rol_codigo'] ?? '';
$user_rol_descripcion = $_SESSION['rol_descripcion'] ?? $user_rol_codigo;
$user_ci = $_SESSION['usuario_ci'] ?? $_SESSION['user_ci'] ?? '';

$usuario_actual_id = $_SESSION['usuario_id'] ?? $_SESSION['user_id'] ?? 0;

// Usuario a editar directamente vía URL (?editar=ID)
$editar_usuario_id = isset($_GET['editar']) ? (int)$_GET['editar'] : 0;
// Solo quienes tienen permiso de edición de usuarios pueden editar a otros; el resto solo su propio perfil
if ($editar_usuario_id > 0 && !permiso_puede('usuarios', 'editar') && $editar_usuario_id !== $usuario_actual_id) {
    $editar_usuario_id = 0;
}

// Configuración empresa
$config_empresa = ['nombre_empresa' => defined('COMPANY_NAME') ? COMPANY_NAME : 'SiGesNom', 'jefe_proyecto' => defined('JEFE_PROYECTO') ? JEFE_PROYECTO : 'Nombre Director', 'especialista_gestion' => defined('ESPECIALISTA') ? ESPECIALISTA : 'Esp. Contab. y Finanzas'];
try {
    $stmt = $pdo->query("SELECT parametro, valor FROM configuracion_general WHERE parametro IN ('nombre_empresa', 'jefe_proyecto', 'especialista_gestion')");
    while ($row = $stmt->fetch()) {
        if ($row['parametro'] == 'nombre_empresa') $config_empresa['nombre_empresa'] = $row['valor'];
        if ($row['parametro'] == 'jefe_proyecto') $config_empresa['jefe_proyecto'] = $row['valor'];
        if ($row['parametro'] == 'especialista_gestion') $config_empresa['especialista_gestion'] = $row['valor'];
    }
} catch (PDOException $e) {}

// Ruta del logo
$ruta_logo = '../../images/LogoCorto.png';
$logo_base64 = '';
if (file_exists($ruta_logo)) {
    $tipo = pathinfo($ruta_logo, PATHINFO_EXTENSION);
    $data = file_get_contents($ruta_logo);
    $logo_base64 = 'data:image/' . $tipo . ';base64,' . base64_encode($data);
}

// Obtener usuarios para la tabla
$stmt_usuarios = $pdo->query("
    SELECT u.*, r.descripcion as rol_nombre 
    FROM clasif_usuarios u 
    LEFT JOIN clasif_rol r ON u.rol_id = r.id 
    ORDER BY u.nombre, u.apellidos
");
$usuarios_lista = $stmt_usuarios->fetchAll();

// --- Estadísticas reales de usuarios ---
$stats_total = count($usuarios_lista);
$stats_activos = 0;
$stats_inactivos = 0;
$stats_roles = [];
$stats_edad_rangos = ['<= 30' => 0, '31 - 40' => 0, '41 - 50' => 0, '51 - 60' => 0, '> 60' => 0];
$stats_sin_edad = 0;
$stats_genero = ['Femenino' => 0, 'Masculino' => 0];
$stats_sin_genero = 0;

// La edad se deriva del Carnet de Identidad cubano (11 dígitos: AAMMDD...)
function edadUsuarioDesdeCI($ci) {
    $ci = preg_replace('/\D/', '', (string)$ci);
    if (strlen($ci) !== 11) return null;
    $yy = (int)substr($ci, 0, 2);
    $mm = (int)substr($ci, 2, 2);
    $dd = (int)substr($ci, 4, 2);
    if ($mm < 1 || $mm > 12 || $dd < 1 || $dd > 31) return null;
    $anio2 = (int)date('y');
    $anio = ($yy <= $anio2) ? (2000 + $yy) : (1900 + $yy);
    try {
        $nac = new DateTime(sprintf('%04d-%02d-%02d', $anio, $mm, $dd));
        $hoy = new DateTime('today');
        return $hoy->diff($nac)->y;
    } catch (Exception $e) {
        return null;
    }
}

// El género se deriva del CI cubano (11 dígitos): el 7mo dígito es impar = Masculino, par = Femenino
function generoUsuarioDesdeCI($ci) {
    $ci = preg_replace('/\D/', '', (string)$ci);
    if (strlen($ci) !== 11) return null;
    return ((int)substr($ci, 6, 1) % 2) === 0 ? 'Femenino' : 'Masculino';
}

foreach ($usuarios_lista as $u) {
    if (!empty($u['activo'])) $stats_activos++; else $stats_inactivos++;
    $rol = $u['rol_nombre'] ?: 'Sin rol';
    $stats_roles[$rol] = ($stats_roles[$rol] ?? 0) + 1;
    $genero = generoUsuarioDesdeCI($u['no_ci'] ?? '');
    if ($genero === null) {
        $stats_sin_genero++;
    } else {
        $stats_genero[$genero]++;
    }
    $edad = edadUsuarioDesdeCI($u['no_ci'] ?? '');
    if ($edad === null) {
        $stats_sin_edad++;
    } elseif ($edad <= 30) {
        $stats_edad_rangos['<= 30']++;
    } elseif ($edad <= 40) {
        $stats_edad_rangos['31 - 40']++;
    } elseif ($edad <= 50) {
        $stats_edad_rangos['41 - 50']++;
    } elseif ($edad <= 60) {
        $stats_edad_rangos['51 - 60']++;
    } else {
        $stats_edad_rangos['> 60']++;
    }
}
arsort($stats_roles);
$stats_roles_resumen = implode(' · ', array_map(fn($r, $c) => $r . ': ' . $c, array_keys($stats_roles), $stats_roles));
$stats_edades_resumen = implode(' · ', array_map(fn($r, $c) => $r . ': ' . $c, array_keys($stats_edad_rangos), $stats_edad_rangos));

// Nombre corto para el rol Administrador del Sistema
function rolCorto($desc) {
    return ($desc === 'Administrador del Sistema') ? 'Admin. Sistema' : $desc;
}

// Todos los roles con su cantidad (incluyendo los que no tienen usuarios)
$stats_roles_todos = [];
$stmt_roles_stats = $pdo->query("SELECT r.id, r.descripcion, COUNT(u.id) AS total 
                                 FROM clasif_rol r 
                                 LEFT JOIN clasif_usuarios u ON u.rol_id = r.id 
                                 GROUP BY r.id, r.descripcion 
                                 ORDER BY total DESC, r.descripcion");
foreach ($stmt_roles_stats->fetchAll() as $rs) {
    $stats_roles_todos[] = ['descripcion' => rolCorto($rs['descripcion']), 'total' => (int)$rs['total']];
}

$puede_crear_usuario = permiso_puede('usuarios', 'crear');
$puede_editar_usuario = permiso_puede('usuarios', 'editar');
$puede_eliminar_usuario = permiso_puede('usuarios', 'eliminar');
$es_rol_admin = (permiso_rol_codigo() === 'Admin');
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <?php include '../includes/theme_early.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <link rel="stylesheet" href="/responsive-global.css">
    <title><?php echo htmlspecialchars($config_empresa['nombre_empresa']); ?> | Gestión de Usuarios</title>
    <link rel="icon" type="image/x-icon" href="../../images/favicons/nominas.ico">
    
    <!-- Fonts & Icons -->
    <link rel="stylesheet" href="../css/font-awesome6.4.0/css/all.min.css">
    <link href="../css/bootstrap5.3.0/bootstrap.min.css" rel="stylesheet">
    <link href="../css/sweetalert2.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/cropper.css">
    
    <style>
        * { margin:0; padding:0; box-sizing: border-box; }
        body { font-family: 'Inter', 'Segoe UI', -apple-system, BlinkMacSystemFont, sans-serif; background: var(--bg); overflow-x: hidden; color: #ffffff; }

        .win11-bg {
            position: fixed; top:0; left:0; width:100%; height:100%; z-index: -2;
            background: linear-gradient(135deg, #0a0a0a 0%, #1a1a2e 50%, #0f0f1a 100%);
        }
        .win11-bg::before {
            content: ''; position: absolute; top:0; left:0; width:100%; height:100%;
            background-image: radial-gradient(circle at 20% 80%, rgba(0, 120, 212, 0.15) 0%, transparent 50%),
                              radial-gradient(circle at 80% 20%, rgba(16, 124, 16, 0.1) 0%, transparent 50%);
            pointer-events: none;
        }

        .glass-card {
            background: var(--panel-2); backdrop-filter: blur(0.625rem);
            border: 0.0625rem solid rgba(255, 255, 255, 0.06); border-radius: 0.75rem;
            transition: all 0.3s cubic-bezier(0.2, 0.9, 0.4, 1.1);
        }
        .glass-card:hover { transform: translateY(-0.125rem); background: var(--panel-2); border-color: rgba(0, 120, 212, 0.3); box-shadow: 0 0.5rem 2rem rgba(0, 0, 0, 0.3); }

        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(11.875rem, 1fr)); gap:1rem; margin-bottom:1.25rem; }
        .stat-card { padding:1.25rem; display: flex; align-items: center; justify-content: space-between; z-index: 1 !important; }
        .stat-card .stat-icon { width:3rem; height:3rem; border-radius: 0.875rem; display: flex; align-items: center; justify-content: center; font-size:1.5rem; background: rgba(255,255,255,0.05); flex-shrink: 0; }
        .stat-card h6 { font-size:0.8rem; color: rgba(255, 255, 255, 0.7); text-transform: uppercase; margin-bottom:0.3125rem; }
        .stat-card h3 { font-size:1.8rem; font-weight: 700; margin:0; color: white; }

        .main-container { margin-left:16.25rem; transition: all 0.3s ease; min-height:100vh; padding:1.25rem; }
        .main-container.expanded { margin-left:5rem; }

        .win-sidebar {
            position: fixed; left:0; top:0; height:100vh; width:16.25rem;
            background: var(--panel); backdrop-filter: blur(1.875rem);
            border-right: 0.0625rem solid rgba(255, 255, 255, 0.08); z-index: 1000;
            transition: all 0.3s ease; display: flex; flex-direction: column;
        }
        .win-sidebar.collapsed { width:5rem; }
        .win-sidebar.collapsed .sidebar-text, .win-sidebar.collapsed .sidebar-expand-only { display: none; }
        .win-sidebar.collapsed .nav-item { justify-content: center; padding:0.75rem; }
        .win-sidebar.collapsed .nav-item i { margin:0; font-size:1.5rem; }

        .sidebar-logo { padding:1.5rem 1.25rem; border-bottom: 0.0625rem solid rgba(255, 255, 255, 0.08); margin-bottom:1.25rem; text-align: center; }
        .sidebar-logo h3 { font-size:1.2rem; font-weight: 600; background: linear-gradient(135deg, #60a5fa, #a78bfa); -webkit-background-clip: text; background-clip: text; color: transparent; margin:0; }
        .sidebar-logo small { font-size:0.7rem; color: rgba(255, 255, 255, 0.5); }

        .sidebar-nav { flex: 1; padding:0 0.75rem; }
        .nav-item {
            display: flex; align-items: center; gap:0.875rem; padding:0.75rem 1rem;
            margin-bottom:0.375rem; border-radius: 0.75rem;
            color: rgba(255, 255, 255, 0.7); transition: all 0.2s;
            cursor: pointer; text-decoration: none;
        }
        .nav-item:hover { background: rgba(255, 255, 255, 0.08); color: white; }
        .nav-item.active { background: rgba(0, 120, 212, 0.2); color: #60a5fa; border-left: 0.1875rem solid #60a5fa; }
        .nav-item i { width:1.5rem; font-size:1.2rem; text-align: center; }
        .nav-item span { font-size:0.9rem; font-weight: 500; }

        .win-topbar {
            background: var(--panel); backdrop-filter: blur(1.25rem); border-radius: 1rem;
            padding:0.75rem 1.5rem; margin-bottom:1.5rem; border: 0.0625rem solid rgba(255, 255, 255, 0.06);
            display: flex; justify-content: space-between; align-items: center;
        }
        .sidebar-toggle { background: rgba(255, 255, 255, 0.05); border: none; color: white; width:2.5rem; height:2.5rem; border-radius: 0.75rem; cursor: pointer; transition: all 0.2s; }
        .sidebar-toggle:hover { background: rgba(255, 255, 255, 0.1); transform: scale(1.02); }
        .page-title h1 { font-size:1.5rem; font-weight: 600; margin:0; }
        .page-title p { font-size:0.8rem; color: rgba(255, 255, 255, 0.5); margin:0.25rem 0 0; }

        /* User Menu & Dropdowns */
/* ========================================== */
/* FIX: Menú de usuario por encima de todo    */
/* ========================================== */

.user-menu {
    position: relative !important;
    z-index: 9999 !important;
}

.user-menu .dropdown {
    position: relative !important;
    z-index: 9999 !important;
}

.user-menu .dropdown-toggle {
    position: relative !important;
    z-index: 9999 !important;
}

.user-menu .dropdown-menu {
    z-index: 99999 !important;
    position: absolute !important;
    top:100% !important;
    right:0 !important;
    left:auto !important;
    min-width:13.75rem !important;
    background: rgba(32, 32, 40, 0.98) !important;
    backdrop-filter: blur(1.25rem) !important;
    border: 0.0625rem solid rgba(255, 255, 255, 0.15) !important;
    border-radius: 0.75rem !important;
    padding:0.5rem !important;
    box-shadow: 0 0.5rem 2rem rgba(0, 0, 0, 0.5) !important;
}

/* Asegurar que el topbar no interfiera */
.win-topbar {
    position: relative !important;
    z-index: 100 !important;
}

/* Asegurar que el main-container no bloquee el dropdown */
.main-container {
    position: relative !important;
    z-index: 1 !important;
}

/* Para el botón del avatar */
.user-avatar {
    position: relative !important;
    z-index: 9999 !important;
}
        .btn-win {
            background: rgba(255, 255, 255, 0.08); border: 0.0625rem solid rgba(255, 255, 255, 0.1);
            border-radius: 0.625rem; color: white; font-size:0.85rem; transition: all 0.2s;
            cursor: pointer; padding:0.5rem 1rem; display: inline-flex; align-items: center; gap:0.5rem;
            text-decoration: none;
        }
        .btn-win:hover { background: rgba(0, 120, 212, 0.6); border-color: #0078d4; transform: translateY(-0.0625rem); color: white; }
        .btn-win-primary { background: linear-gradient(135deg, #0078d4, #00a8e8); border: none; }
        .btn-win-primary:hover { background: linear-gradient(135deg, #0086e8, #00b8ff); transform: translateY(-0.0625rem); }
        .btn-win-sm { padding:0.25rem 0.75rem; font-size:0.75rem; }
        .btn-win-danger { background: rgba(220, 53, 69, 0.2); border-color: rgba(220, 53, 69, 0.5); }
        .btn-win-danger:hover { background: rgba(220, 53, 69, 0.4); border-color: #dc3545; }
        .btn-win-success { background: rgba(var(--color-success-rgb), 0.2); border-color: rgba(var(--color-success-rgb), 0.5); }
        .btn-win-success:hover { background: rgba(var(--color-success-rgb), 0.4); border-color: var(--color-success); }
        .btn-win-warning { background: rgba(245, 158, 11, 0.2); border-color: rgba(245, 158, 11, 0.5); }
        .btn-win-warning:hover { background: rgba(245, 158, 11, 0.4); border-color: #f59e0b; }

        .form-label { color: rgba(255, 255, 255, 0.85); font-size:0.8rem; font-weight: 500; margin-bottom:0.375rem; }
        
        .form-control, .form-select, input.form-control, textarea.form-control, select.form-select {
            background: var(--panel) !important;
            border: 0.0625rem solid rgba(255, 255, 255, 0.1) !important;
            border-radius: 0.625rem !important;
            color: #ffffff !important;
            padding:0.5rem 0.75rem !important;
            font-size:0.85rem !important;
        }

        /* Fix: chevron visible en selects (tema oscuro) */
        .form-select, select.form-select {
            appearance: none !important;
            -webkit-appearance: none !important;
            -moz-appearance: none !important;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2360a5fa' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E") !important;
            background-repeat: no-repeat !important;
            background-position: right 1rem center !important;
            background-size: 1rem !important;
            background-color: var(--panel) !important;
            padding-right:2.5rem !important;
        }

        /* Chevron apuntando arriba mientras el dropdown está abierto */
        .form-select.select-open {
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2360a5fa' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 15 12 9 18 15'%3E%3C/polyline%3E%3C/svg%3E") !important;
            background-repeat: no-repeat !important;
            background-position: right 1rem center !important;
            background-size: 1rem !important;
            background-color: var(--panel) !important;
            padding-right:2.5rem !important;
        }
        
        .form-control:focus, .form-select:focus {
            background-color: var(--panel) !important;
            border-color: #60a5fa !important;
            outline: none !important;
            box-shadow: 0 0 0 0.125rem rgba(96, 165, 250, 0.2) !important;
            color: #ffffff !important;
        }
        
        .input-group-text {
            background: var(--panel) !important;
            border: 0.0625rem solid rgba(255, 255, 255, 0.1) !important;
            color: rgba(255, 255, 255, 0.7) !important;
        }

        /* Iconos nativos de fecha/hora visibles en tema oscuro */
        input[type="date"]::-webkit-calendar-picker-indicator,
        input[type="time"]::-webkit-calendar-picker-indicator,
        input[type="datetime-local"]::-webkit-calendar-picker-indicator {
            filter: invert(1);
            cursor: pointer;
            opacity: 0.9;
        }
        input[type="date"]::-webkit-calendar-picker-indicator:hover,
        input[type="time"]::-webkit-calendar-picker-indicator:hover,
        input[type="datetime-local"]::-webkit-calendar-picker-indicator:hover {
            opacity: 1;
        }

        /* ========================================== */
        /* ESTILOS OSCUROS PARA TABLAS - DARK THEME   */
        /* ========================================== */
        
        .table-responsive {
            border-radius: 0.75rem;
            overflow-x: auto;
            background: rgba(15, 15, 20, 0.4);
            border: 0.0625rem solid rgba(255, 255, 255, 0.05);
        }
        
        #rangosTable, #tasasTable, #tablaUsuarios {
            background: transparent !important;
            margin-bottom:0;
        }
        #rangosTable thead th, #tasasTable thead th, #tablaUsuarios thead th {
            background: rgba(22, 22, 30, 0.98) !important;
            border-bottom: 0.0625rem solid rgba(255, 255, 255, 0.15) !important;
            color: rgba(255, 255, 255, 0.9) !important;
            font-size:0.7rem !important;
            text-transform: uppercase !important;
            letter-spacing:0.0312rem !important;
            padding:0.75rem 0.5rem !important;
            font-weight: 600 !important;
            position: sticky;
            top:0;
            z-index: 10;
        }
        #rangosTable tbody tr, #tasasTable tbody tr, #tablaUsuarios tbody tr {
            background: var(--panel-2) !important;
            border-bottom: 0.0625rem solid rgba(255, 255, 255, 0.05) !important;
        }
        #rangosTable tbody tr:hover, #tasasTable tbody tr:hover, #tablaUsuarios tbody tr:hover {
            background: rgba(96, 165, 250, 0.1) !important;
        }
        #rangosTable td, #tasasTable td, #tablaUsuarios td {
            padding:0.625rem 0.5rem !important;
            vertical-align: middle !important;
            border: none !important;
            background: transparent !important;
            color: rgba(255, 255, 255, 0.9) !important;
        }
        #rangosTable .form-control-sm {
            background: var(--panel) !important;
            border: 0.0625rem solid rgba(255, 255, 255, 0.2) !important;
            border-radius: 0.5rem !important;
            color: #ffffff !important;
            padding:0.375rem 0.625rem !important;
            font-size:0.75rem !important;
        }
        #rangosTable .btn-win-danger, #tasasTable .btn-win-danger {
            background: rgba(220, 53, 69, 0.2) !important;
            border: 0.0625rem solid rgba(220, 53, 69, 0.5) !important;
            border-radius: 0.375rem !important;
            padding:0.25rem 0.5rem !important;
            color: #f87171 !important;
        }
        #rangosTable .btn-win-danger:hover, #tasasTable .btn-win-danger:hover {
            background: rgba(220, 53, 69, 0.4) !important;
            color: #ffffff !important;
        }
        #rangosTable tfoot td {
            background: var(--panel) !important;
            padding:0.75rem 0.5rem !important;
            border-top: 0.0625rem solid rgba(255, 255, 255, 0.1) !important;
        }
        #rangosTable .btn-win-sm {
            background: rgba(59, 130, 246, 0.2) !important;
            border: 0.0625rem solid rgba(59, 130, 246, 0.5) !important;
            color: #60a5fa !important;
            padding:0.3125rem 0.75rem !important;
            font-size:0.7rem !important;
            border-radius: 0.5rem !important;
        }
        
        #tablaUsuarios .avatar-small {
            width:2rem;
            height:2rem;
            border-radius: 50%;
            object-fit: cover;
            transition: transform 0.25s ease;
            cursor: zoom-in;
        }
        #tablaUsuarios .avatar-small:hover {
            transform: scale(1.12);
            box-shadow: 0 0 0 0.125rem rgba(96, 165, 250, 0.65), 0 0.5rem 1.5rem rgba(0,0,0,0.45);
        }

        /* Visor de imagen de usuario */
        #modalImagenUsuario .modal-content {
            background: rgba(18, 18, 26, 0.98);
            border: 0.0625rem solid rgba(96, 165, 250, 0.3);
            border-radius: 1.25rem;
            overflow: hidden;
        }
        #modalImagenUsuario .modal-header {
            background: linear-gradient(90deg, var(--panel), var(--panel-2));
            border-bottom: 0.0625rem solid rgba(96, 165, 250, 0.3);
        }
        #modalImagenUsuario .modal-title { font-size: 0.95rem; color: #ffffff; }
        #modalImagenUsuario .modal-body {
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #0b0b12;
        }
        #modalImagenUsuario .modal-imagen-usuario {
            display: block;
            max-width: 100%;
            max-height: calc(100vh - 13rem);
            object-fit: contain;
        }
        #tablaUsuarios .avatar-iniciales {
            width:2rem;
            height:2rem;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            margin:0 auto;
        }
        #tablaUsuarios .badge {
            font-size:0.7rem;
            padding:0.25rem 0.5rem;
        }
        #tablaUsuarios td.col-email,
        #tablaUsuarios th.col-email {
            max-width: 10rem;
            width: 10rem;
        }
        #tablaUsuarios td.col-email .email-link {
            display:block;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        #tablaUsuarios .btn-group-sm .btn-win-sm {
            padding:0.25rem 0.5rem;
            font-size:0.65rem;
        }
        
        /* Avatar preview */
        .avatar-preview {
            width:6.25rem;
            height:6.25rem;
            border-radius: 50%;
            border: 0.1875rem solid #60a5fa;
            margin:0 auto;
            overflow: hidden;
            background: var(--panel);
            position: relative;
            cursor: pointer;
        }
        .avatar-placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            height:100%;
            width:100%;
            flex-direction: column;
            font-size:2rem;
            color: rgba(255, 255, 255, 0.4);
        }
        .edit-overlay {
            position: absolute;
            bottom:0;
            left:0;
            right:0;
            background: rgba(0, 0, 0, 0.75);
            color: white;
            text-align: center;
            padding:0.5rem;
            font-size:0.5625rem;
            opacity: 0;
            transition: opacity 0.3s ease;
            border-radius: 0 0 50% 50%;
        }
        .avatar-preview:hover .edit-overlay { opacity: 1; }
        
        /* Crop modal */
        .img-container {
            background-color: #2d2d2d;
            background-image: linear-gradient(45deg, #3d3d3d 25%, transparent 25%),
                              linear-gradient(-45deg, #3d3d3d 25%, transparent 25%),
                              linear-gradient(45deg, transparent 75%, #3d3d3d 75%),
                              linear-gradient(-45deg, transparent 75%, #3d3d3d 75%);
            background-size: 1.25rem 1.25rem;
            min-height:25rem;
            border-radius: 0.5rem;
            overflow: hidden;
        }
        .preview-container {
            width:9.375rem;
            height:9.375rem;
            margin:0 auto;
            overflow: hidden;
            border: 0.1875rem solid #60a5fa;
            border-radius: 50%;
            background: #2d2d2d;
        }
        
        .alert-success { background: rgba(var(--color-success-rgb), 0.2); border: 0.0625rem solid rgba(var(--color-success-rgb), 0.3); color: var(--color-success); border-radius: 0.625rem; }
        .alert-danger { background: rgba(239, 68, 68, 0.2); border: 0.0625rem solid rgba(239, 68, 68, 0.3); color: #f87171; border-radius: 0.625rem; }
        .alert-info { background: rgba(59, 130, 246, 0.2); border: 0.0625rem solid rgba(59, 130, 246, 0.3); color: #60a5fa; border-radius: 0.625rem; }
        .alert-warning { background: rgba(245, 158, 11, 0.15); border: 0.0625rem solid rgba(245, 158, 11, 0.3); color: #fbbf24; border-radius: 0.625rem; }
        
        .modal-content-win {
            background: linear-gradient(135deg, var(--card), var(--panel-2));
            backdrop-filter: blur(0.625rem);
            border: 0.0625rem solid rgba(96, 165, 250, 0.3);
            border-radius: 1.25rem;
            color: var(--txt);
        }
        .modal-header-win {
            background: linear-gradient(90deg, var(--panel), var(--panel-2));
            border-bottom: 0.0625rem solid rgba(96, 165, 250, 0.3);
            border-radius: 1.125rem 1.125rem 0 0;
        }
        .modal-footer-win {
            background: linear-gradient(90deg, var(--panel), var(--panel-2));
            border-top: 0.0625rem solid rgba(96, 165, 250, 0.3);
            border-radius: 0 0 1.125rem 1.125rem;
        }
        
        .date-badge {
            background: rgba(255, 255, 255, 0.08);
            padding:0.5rem 1rem;
            border-radius: 0.75rem;
            font-size:0.85rem;
            color: #ffffff;
        }
        #liveClock { display: inline-block; min-width:5.3125rem; text-align: center; }
        
        .text-muted, .text-secondary { color: #9ca3af !important; }
        .text-white-50 { color: rgba(255, 255, 255, 0.5) !important; }
        
        ::-webkit-scrollbar { width:0.5rem; height:0.5rem; }
        ::-webkit-scrollbar-track { background: rgba(255, 255, 255, 0.05); border-radius: 0.625rem; }
        ::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.2); border-radius: 0.625rem; }
        ::-webkit-scrollbar-thumb:hover { background: rgba(255, 255, 255, 0.3); }
        
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(1.25rem); } to { opacity: 1; transform: translateY(0); } }
        .fade-in-up { animation: fadeInUp 0.5s ease-out forwards; }
        
        hr { opacity: 1; border-color: rgba(148, 163, 184, 0.25); }
        
        .swal2-popup { background: var(--panel) !important; color: var(--txt) !important; }
        .swal2-title { color: #ffffff !important; }
        .swal2-html-container { color: #d1d5db !important; }

        
        .search-box { position: relative; }
        .search-box i { position: absolute; left:0.75rem; top:50%; transform: translateY(-50%); color: rgba(255,255,255,0.5); z-index: 10; }
        .search-box input { padding-left:2rem !important; }
		#backupNamePreview {
			background: rgba(96, 165, 250, 0.1);
			padding:0.125rem 0.5rem;
			border-radius: 0.25rem;
			font-family: monospace;
			font-size:0.85rem;
		}

		#backupNameModal .form-check-input:checked {
			background-color: var(--color-success);
			border-color: var(--color-success);
		}

		#backupNameModal .form-check-label {
			cursor: pointer;
		}
::placeholder {
    color: rgba(255, 255, 255, 0.35) !important;
    opacity: 1 !important;
}

:-ms-input-placeholder {
    color: rgba(255, 255, 255, 0.35) !important;
}

::-ms-input-placeholder {
    color: rgba(255, 255, 255, 0.35) !important;
}

/* Para inputs específicos que puedan necesitar más visibilidad */
.form-control::placeholder {
    color: rgba(255, 255, 255, 0.4) !important;
}

.form-control-sm::placeholder {
    color: rgba(255, 255, 255, 0.35) !important;
    font-size:0.75rem !important;
}

        /* ========================================== */
        /* MODAL USUARIO MEJORADO - DISEÑO Y UX       */
        /* ========================================== */

        .modal-avatar-header {
            width:3.5rem; height:3.5rem; border-radius: 50%;
            border: 0.125rem solid #60a5fa; overflow: hidden;
            background: var(--panel); flex-shrink: 0;
            display: flex; align-items: center; justify-content: center;
            position: relative;
        }
        .modal-avatar-header img { width:100%; height:100%; object-fit: cover; display: block; }
        .modal-avatar-header .avatar-iniciales-lg {
            width:100%; height:100%; font-size:1.15rem; font-weight: 700;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            display: flex; align-items: center; justify-content: center; color: #fff;
        }

        .mode-badge {
            display: inline-flex; align-items: center; gap:0.375rem;
            padding:0.1875rem 0.625rem; border-radius: 1.25rem; font-size:0.66rem;
            font-weight: 600; letter-spacing:0.0312rem; text-transform: uppercase;
            white-space: nowrap;
        }
        .mode-badge.create { background: rgba(var(--color-success-rgb), 0.15); color: var(--color-success-soft); border: 0.0625rem solid rgba(var(--color-success-rgb), 0.4); }
        .mode-badge.edit { background: rgba(59, 130, 246, 0.15); color: #60a5fa; border: 0.0625rem solid rgba(59, 130, 246, 0.4); }

        .modal-subtitle { font-size:0.75rem; color: rgba(255, 255, 255, 0.5); }
        .modal-subtitle.nombre-completo { font-size:1rem; color: rgba(255, 255, 255, 0.9); font-weight: 600; }

        .section-title {
            display: flex; align-items: center; gap:0.5rem;
            font-size:0.78rem; font-weight: 600; text-transform: uppercase;
            letter-spacing:0.05rem; color: rgba(255, 255, 255, 0.75);
            padding-bottom:0.5rem; margin-bottom:1rem;
            border-bottom: 0.0625rem solid rgba(255, 255, 255, 0.08);
        }
        .section-title i { color: #60a5fa; font-size:0.85rem; }

        @media (min-width: 992px) {
            .border-end-lg { border-right: 0.0625rem solid rgba(255, 255, 255, 0.12); }
        }

        .card-collapse-title {
            cursor: pointer;
            user-select: none;
            display: flex;
            align-items: center;
            gap:0.5rem;
            transition: color 0.2s ease;
        }

        .usuario-modal-body {
            max-height:calc(100vh - 16.25rem);
            overflow-y: auto;
        }
        .usuario-modal-body::-webkit-scrollbar { width:0.375rem; }
        .usuario-modal-body::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.15); border-radius: 0.625rem; }

        #modalUsuario .form-control,
        #modalUsuario .form-select,
        #modalUsuario .input-group-text,
        #modalUsuario input.form-control,
        #modalUsuario textarea.form-control,
        #modalUsuario select.form-select {
            border-radius: 0 !important;
        }
        #modalUsuario .btn-outline-secondary { border-radius: 0 !important; }

        .password-wrapper { position: relative; }
        .password-wrapper .form-control { padding-right:2.625rem !important; }
        .password-toggle {
            position: absolute; right:0.375rem; top:50%; transform: translateY(-50%);
            background: transparent; border: none; color: rgba(255, 255, 255, 0.5);
            padding:0.375rem 0.5rem; cursor: pointer; z-index: 5;
        }
        .password-toggle:hover { color: #60a5fa; }

        .form-usuario-status {
            display: flex; align-items: center; gap:0.5rem;
            padding:0.625rem 0.875rem; border-radius: 0.625rem; font-size:0.78rem;
            margin-bottom:1.125rem;
        }
        .form-usuario-status.edit { background: rgba(59, 130, 246, 0.1); border: 0.0625rem solid rgba(59, 130, 246, 0.25); color: #93c5fd; }
        .form-usuario-status.create { background: rgba(var(--color-success-rgb), 0.1); border: 0.0625rem solid rgba(var(--color-success-rgb), 0.25); color: var(--color-success-soft); }

        .btn-guardar-loading { pointer-events: none; opacity: 0.7; }
/* ============================================ */
/* RESPONSIVE USUARIOS (PC / TABLET / MÓVIL)    */
/* Solo afecta a cada breakpoint; NO sobrescribe PC */
/* ============================================ */

/* ---------- SAFE AREA (Notch iPhone X+) ---------- */
@supports (padding: env(safe-area-inset-top)) {
    .main-container {
        padding-top: max(1.25rem, env(safe-area-inset-top));
        padding-left: max(1.25rem, env(safe-area-inset-left));
        padding-right: max(1.25rem, env(safe-area-inset-right));
        padding-bottom: max(1.25rem, env(safe-area-inset-bottom));
    }
    .scroll-quick-btns {
        right: max(1.25rem, env(safe-area-inset-right));
        bottom: max(1.25rem, env(safe-area-inset-bottom));
    }
}

/* ---------- TABLET (≤ 1024px) ---------- */
@media (max-width: 1024px) {
    .main-container {
        margin-left: 5rem !important;
        padding: 1rem !important;
    }
    .main-container.expanded {
        margin-left: 5rem !important;
    }

    .win-topbar {
        padding: 0.75rem 1rem !important;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    .page-title h1 { font-size: 1.15rem; }
    .page-title p  { font-size: 0.72rem; }

    .stats-grid {
        grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));
        gap: 0.75rem;
    }
    .stat-card h3 { font-size: 1.55rem; }
    .stat-card h6 { font-size: 0.72rem; }

    /* Tabla con scroll más controlado */
    .table-responsive {
        max-height: 22rem;
    }
    #tablaUsuarios {
        min-width: 45rem;
    }
}

/* ---------- MÓVIL (≤ 768px) ---------- */
@media (max-width: 768px) {
    /* ---------- BODY: prevenir scroll horizontal ---------- */
    html, body {
        overflow-x: hidden;
        max-width: 100vw;
    }

    /* ---------- CONTENEDOR PRINCIPAL ---------- */
    .main-container {
        margin-left: 0 !important;
        padding: 0.625rem !important;
        width: 100% !important;
    }
    .main-container.expanded {
        margin-left: 0 !important;
    }

    /* ---------- TOPBAR: grid con reloj visible ---------- */
    .win-topbar {
        display: grid !important;
        grid-template-columns: 1fr auto;
        align-items: center !important;
        gap: 0.5rem !important;
        padding: 0.5rem 0.75rem !important;
        border-radius: 0.75rem !important;
    }
    .win-topbar > div:first-child {
        min-width: 0;
        display: flex;
        align-items: center;
        flex-wrap: nowrap;
        gap: 0.5rem !important;
    }
    .win-topbar > :last-child:not(:first-child) {
        justify-self: end;
        flex-shrink: 0;
    }

    .page-title {
        min-width: 0;
        flex: 1;
    }
    .page-title h1 {
        font-size: 0.95rem !important;
        line-height: 1.2;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    /* Solo oculta el subtítulo, NO el reloj */
    .win-topbar .page-title > p {
        display: none;
    }

    .sidebar-toggle {
        width: 2.25rem;
        height: 2.25rem;
        flex-shrink: 0;
    }

    /* ---------- STATS GRID: 1 columna ---------- */
    .stats-grid {
        grid-template-columns: 1fr !important;
        gap: 0.5rem;
    }
    .stat-card {
        padding: 0.875rem !important;
    }
    .stat-card h3 { font-size: 1.35rem; }
    .stat-card h6 { font-size: 0.68rem; }
    .stat-card .stat-icon {
        width: 2.25rem !important;
        height: 2.25rem !important;
        font-size: 1.15rem !important;
    }

    /* ---------- GLASS CARD ---------- */
    .glass-card {
        border-radius: 0.625rem;
    }
    .glass-card.p-3,
    .glass-card > .p-3 {
        padding: 0.75rem !important;
    }

    /* ---------- HEADER DE LA CARD (título + botones) ---------- */
    .glass-card > .p-3.border-bottom {
        flex-direction: column !important;
        align-items: stretch !important;
        gap: 0.625rem;
    }
    .glass-card > .p-3.border-bottom h6 {
        font-size: 0.85rem;
        text-align: center;
    }
    .glass-card > .p-3.border-bottom > div.d-flex {
        justify-content: stretch !important;
        flex-wrap: wrap;
    }
    .glass-card > .p-3.border-bottom .dropdown,
    .glass-card > .p-3.border-bottom > div.d-flex .dropdown {
        flex: 1 1 auto;
    }
    .glass-card > .p-3.border-bottom .btn-win {
        width: 100%;
        justify-content: center;
        font-size: 0.78rem;
    }
    .glass-card > .p-3.border-bottom .dropdown-toggle {
        white-space: nowrap;
    }

    /* ---------- FILTROS ---------- */
    .row.g-2 > .col-md-4,
    .row.g-2 > .col-md-3,
    .row.g-2 > .col-md-2 {
        flex: 1 1 100%;
        max-width: 100%;
    }
    .row.g-2 {
        --bs-gutter-x: 0.5rem;
        --bs-gutter-y: 0.5rem;
    }
    .search-box input.form-control-sm {
        font-size: 0.82rem;
        padding: 0.4rem 0.75rem 0.4rem 2rem !important;
    }
    .form-select-sm {
        font-size: 0.78rem;
        padding: 0.4rem 0.75rem !important;
        padding-right: 2.25rem !important;
    }

    /* ---------- TABLA USUARIOS ---------- */
    .table-responsive {
        overflow-x: auto !important;
        -webkit-overflow-scrolling: touch;
        max-height: 60vh;
        position: relative;
        border-radius: 0.5rem;
        border: 0.0625rem solid rgba(255, 255, 255, 0.05);
    }
    #tablaUsuarios {
        min-width: 42rem;
        font-size: 0.72rem;
    }
    #tablaUsuarios thead th {
        font-size: 0.62rem !important;
        padding: 0.5rem 0.4rem !important;
    }
    #tablaUsuarios tbody td {
        padding: 0.5rem 0.4rem !important;
        font-size: 0.72rem !important;
    }
    #tablaUsuarios .avatar-small,
    #tablaUsuarios .avatar-iniciales {
        width: 1.75rem !important;
        height: 1.75rem !important;
        font-size: 0.65rem !important;
    }
    #tablaUsuarios .avatar-small:hover {
        transform: scale(1.1);
    }

    #modalImagenUsuario .modal-imagen-usuario {
        max-height: calc(100vh - 6.5rem);
    }
    #modalImagenUsuario .modal-title {
        font-size: 0.85rem;
    }
    #modalImagenUsuario .modal-body {
        padding: 0;
    }
    #tablaUsuarios .badge {
        font-size: 0.62rem !important;
        padding: 0.15rem 0.4rem !important;
    }
    #tablaUsuarios code {
        font-size: 0.72rem;
    }

    /* Indicador "desliza" para la tabla */
    .table-responsive::after {
        content: '⟷ Desliza para ver más';
        display: block;
        text-align: center;
        font-size: 0.6rem;
        color: rgba(255, 255, 255, 0.35);
        padding: 0.25rem 0;
        background: rgba(0, 0, 0, 0.25);
        pointer-events: none;
        position: sticky;
        left: 0;
        bottom: 0;
    }

    /* ---------- BOTONES DE ACCIÓN POR FILA ---------- */
    #tablaUsuarios .btn-group-sm .btn-win-sm {
        padding: 0.25rem 0.4rem;
        font-size: 0.6rem;
    }
    #tablaUsuarios .btn-group-sm .btn-win-sm i {
        font-size: 0.68rem;
    }

    /* ---------- MODAL DE USUARIO ---------- */
    #modalUsuario .modal-dialog {
        margin: 0 !important;
        max-width: 100% !important;
        width: 100% !important;
        min-height: 100vh;
    }
    #modalUsuario .modal-content {
        border-radius: 0 !important;
        min-height: 100vh;
    }
    #modalUsuario .modal-header {
        padding: 0.75rem 0.875rem !important;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    #modalUsuario .modal-title {
        font-size: 0.9rem;
    }
    #modalUsuario .modal-body {
        padding: 0.875rem !important;
        max-height: calc(100vh - 11rem);
    }
    #modalUsuario .modal-footer {
        padding: 0.625rem 0.875rem !important;
        flex-wrap: wrap;
        gap: 0.375rem;
    }
    #modalUsuario .modal-footer .btn-win {
        flex: 1 1 calc(50% - 0.25rem);
        justify-content: center;
        font-size: 0.8rem;
        padding: 0.5rem 0.75rem;
    }
    #modalUsuario .modal-avatar-header {
        width: 2.75rem;
        height: 2.75rem;
    }
    #modalUsuario .modal-avatar-header .avatar-iniciales-lg {
        font-size: 0.95rem;
    }
    #modalUsuario .avatar-preview {
        width: 6.25rem !important;
        height: 6.25rem !important;
    }

    /* ---------- GRID DEL FORMULARIO DEL MODAL ---------- */
    #modalUsuario .row.g-4 > .col-md-3,
    #modalUsuario .row.g-4 > .col-md-9,
    #modalUsuario .row.g-3 > .col-md-4,
    #modalUsuario .row.g-3 > .col-md-6,
    #modalUsuario .row.g-3 > .col-md-12 {
        flex: 1 1 100%;
        max-width: 100%;
    }
    #modalUsuario .row.g-4 > .col-md-3 {
        text-align: center;
    }
    #modalUsuario .row.g-3 {
        --bs-gutter-x: 0.5rem;
        --bs-gutter-y: 0.5rem;
    }

    /* Los botones de upload de foto ocupan todo el ancho */
    #modalUsuario .d-grid.gap-1 {
        grid-template-columns: 1fr 1fr;
        max-width: 15rem;
        margin: 0 auto;
    }

    /* ---------- MODAL DE CROPPER ---------- */
    #cropModalUsuario .modal-dialog {
        margin: 0 !important;
        max-width: 100% !important;
        width: 100% !important;
        min-height: 100vh;
    }
    #cropModalUsuario .modal-content {
        border-radius: 0 !important;
        min-height: 100vh;
    }
    #cropModalUsuario .modal-header {
        padding: 0.75rem 0.875rem !important;
    }
    #cropModalUsuario .modal-title {
        font-size: 0.9rem;
    }
    #cropModalUsuario .modal-body {
        padding: 0.75rem !important;
    }
    #cropModalUsuario .modal-footer {
        padding: 0.625rem 0.875rem !important;
        flex-wrap: wrap;
        gap: 0.375rem;
    }
    #cropModalUsuario .modal-footer .btn {
        flex: 1 1 calc(50% - 0.25rem);
        font-size: 0.8rem;
    }

    #cropModalUsuario .row > .col-md-8,
    #cropModalUsuario .row > .col-md-4 {
        flex: 1 1 100%;
        max-width: 100%;
    }
    #cropModalUsuario .img-container {
        min-height: 15rem;
        max-height: 20rem;
    }
    #cropModalUsuario .preview-container {
        width: 6.25rem;
        height: 6.25rem;
    }
    #cropModalUsuario .crop-controls .btn {
        font-size: 0.75rem;
        padding: 0.35rem 0.5rem;
    }

    /* ---------- DROPDOWN DE EXPORTACIÓN ---------- */
    .dropdown-menu-dark {
        max-width: calc(100vw - 2rem);
    }

    /* ---------- FOOTER ---------- */
    footer, .footer {
        font-size: 0.7rem !important;
        padding: 0.75rem !important;
    }

    /* ---------- BOTONES FLOTANTES ---------- */
    .scroll-quick-btns {
        right: 0.75rem !important;
        bottom: 0.75rem !important;
        gap: 0.5rem !important;
    }
    .scroll-quick-btn {
        width: 2.25rem !important;
        height: 2.25rem !important;
        font-size: 0.85rem !important;
    }

    /* ---------- RELOJ ---------- */
    #liveClock {
        min-width: 4.5rem;
        font-size: 0.8rem;
    }
    .date-badge {
        padding: 0.375rem 0.625rem;
        font-size: 0.78rem;
    }
}

/* ---------- MÓVIL PEQUEÑO (≤ 480px) ---------- */
@media (max-width: 480px) {
    .main-container {
        padding: 0.4rem !important;
    }
    .glass-card > .p-3 {
        padding: 0.625rem !important;
    }
    .page-title h1 {
        font-size: 0.85rem !important;
        max-width: 55vw;
    }
    .win-topbar {
        padding: 0.4rem 0.5rem !important;
    }

    /* Stats aún más compactos */
    .stat-card h3 { font-size: 1.2rem; }
    .stat-card h6 { font-size: 0.62rem; }
    .stat-card .stat-icon {
        width: 2rem !important;
        height: 2rem !important;
        font-size: 1rem !important;
    }
    .stat-card .badge {
        font-size: 0.65rem !important;
        padding: 0.15rem 0.4rem !important;
    }

    /* Tabla aún más compacta */
    #tablaUsuarios {
        min-width: 38rem;
        font-size: 0.68rem;
    }
    #tablaUsuarios thead th {
        font-size: 0.58rem !important;
        padding: 0.4rem 0.35rem !important;
    }
    #tablaUsuarios tbody td {
        padding: 0.4rem 0.35rem !important;
        font-size: 0.68rem !important;
    }

    /* Botones de fila aún más pequeños */
    #tablaUsuarios .btn-group-sm .btn-win-sm {
        padding: 0.2rem 0.3rem;
        font-size: 0.58rem;
    }

    /* En móviles muy pequeños, el reloj baja a la línea de abajo del título */
    .win-topbar {
        grid-template-columns: 1fr;
        row-gap: 0.5rem;
    }
    .win-topbar > :last-child:not(:first-child) {
        justify-self: center;
        width: 100%;
    }
    #liveClock {
        font-size: 0.78rem;
    }
}

/* ---------- PANTALLAS GRANDES (≥ 1400px) ---------- */
@media (min-width: 1400px) {
    .main-container {
        max-width: 1800px;
        margin: 0 auto 0 16.25rem;
    }
    .main-container.expanded {
        margin-left: 5rem;
    }
}

/* ---------- ORIENTACIÓN HORIZONTAL EN MÓVIL ---------- */
@media (max-width: 900px) and (orientation: landscape) {
    #modalUsuario .modal-dialog,
    #cropModalUsuario .modal-dialog {
        min-height: auto;
        max-height: 96vh;
    }
    #modalUsuario .modal-content,
    #cropModalUsuario .modal-content {
        min-height: auto;
        max-height: 96vh;
        border-radius: 1rem !important;
    }
    #modalUsuario .modal-body {
        max-height: calc(96vh - 10rem);
    }
    #cropModalUsuario .img-container {
        min-height: 12rem;
        max-height: 16rem;
    }
}

        /* ===== PORT DE FACTURACIÓN: Resumen y Distribución por Rol ===== */
        .progress-bar-container { margin-bottom: 1.5rem; }
        .progress-bar-wrapper { margin-bottom: 1rem; }
        .progress-bar-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem; }
        .progress-bar-label { font-weight: 600; color: var(--txt); font-size: 0.9rem; flex: 1; }
        .progress-bar-stats { display: flex; gap: 0.75rem; align-items: center; font-size: 0.8rem; margin-left: 1rem; }
        .progress-bar-count { color: var(--accent); font-weight: 600; min-width: 3.125rem; text-align: right; }
        .progress-bar-percentage { color: var(--muted); min-width: 3.125rem; text-align: right; }
        .progress-bar-track { height: 0.625rem; background: var(--panel-2); border-radius: 0.3125rem; overflow: hidden; position: relative; }
        .progress-bar-fill { height: 100%; border-radius: 0.3125rem; background: var(--accent); width: 0; transition: width 1.5s ease-in-out; position: relative; box-shadow: 0 0 0.625rem rgba(var(--accent-rgb), 0.3); }
        .progress-bar-fill::after { content: ''; position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: linear-gradient(90deg, transparent 0%, rgba(255,255,255,0.1) 50%, transparent 100%); animation: shimmer-fill 2s infinite; }
        @keyframes shimmer-fill { 0% { transform: translateX(-100%); } 100% { transform: translateX(100%); } }
        .resumen-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem; }
        .resumen-row .resumen-label { color: var(--muted); }
        .resumen-row .resumen-valor { font-weight: 700; }
    </style>
</head>
<body>

<div class="win11-bg"></div>

<?php include '../includes/sidebar.php'; ?>

<!-- Main Content -->
<div class="main-container" id="mainContainer">
    <!-- Top Bar -->
    <div class="win-topbar fade-in-up">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" id="sidebarToggleBtn" title="Alternar menú lateral" data-tooltip="Alternar menú lateral" data-tooltip-theme="primary">
                <i class="fas fa-bars"></i>
            </button>
            <div class="page-title">
                <h1><i class="fas fa-users me-2" style="color: #60a5fa;"></i>Gestión de Usuarios del Sistema</h1>
                <p><i class="fas fa-user-shield me-1"></i> Administre los usuarios, roles y accesos del sistema</p>
            </div>
        </div>
        <?php include '../includes/user_menu.php'; ?>
    </div>

    <!-- Resumen de Usuarios, Rangos de Edad y Distribución por Rol -->
    <?php
    // Resumen de Usuarios: totales por rol (nombres reales del clasif_rol de NOMINAS)
    $admin_count_r      = $stats_roles['Administrador del Sistema'] ?? 0;
    $supervisor_count_r = $stats_roles['Supervisor General'] ?? 0;
    $programador_count_r= $stats_roles['Programador'] ?? 0;
    $editor_count_r     = $stats_roles['Contador / Editor'] ?? 0;
    $visualizador_count_r = $stats_roles['Visualizador'] ?? 0;
    $todos_roles_completos = [];
    foreach ($stats_roles_todos as $rt) {
        $todos_roles_completos[$rt['descripcion']] = $rt['total'];
    }
    if (isset($stats_roles['Sin rol'])) {
        $todos_roles_completos['Sin rol'] = $stats_roles['Sin rol'];
    }
    arsort($todos_roles_completos);
    function rolColor($idx) {
        $colores = ['#0078d4', '#107c10', '#5c2d91', '#e81123', '#ff8c00', '#0099bc', '#e3008c', '#8764b8'];
        return $colores[$idx % count($colores)];
    }
    function edadColor($idx) {
        $colores = ['#0099bc', '#0078d4', '#5c2d91', '#ff8c00', '#e81123', '#107c10'];
        return $colores[$idx % count($colores)];
    }
    ?>
    <div class="row g-3 mb-3 fade-in-up" style="animation-delay: 0.09s;">
        <!-- COLUMNA IZQUIERDA: Resumen de Usuarios -->
        <div class="col-md-4">
            <div class="glass-card h-100">
                <div class="p-3 border-bottom border-white-10 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-semibold card-collapse-title" data-bs-toggle="collapse" data-bs-target="#collapseResumenUsuarios" aria-expanded="true" aria-controls="collapseResumenUsuarios" style="color: var(--txt);">
                        <i class="fas fa-chevron-down collapse-chevron"></i><i class="fas fa-chart-pie me-2" style="color: var(--accent);"></i>Resumen de Usuarios
                    </h6>
                    <span class="badge" style="background-color: var(--accent); color: #fff;"><i class="fas fa-user"></i></span>
                </div>
                <div id="collapseResumenUsuarios" class="collapse show">
                <div class="p-4">
                    <div class="mb-4">
                        <div class="resumen-row"><span class="resumen-label">Usuarios Activos</span><span class="resumen-valor" style="color: var(--color-success);"><?php echo $stats_activos; ?></span></div>
                        <div class="resumen-row"><span class="resumen-label">Admin. Sistema</span><span class="resumen-valor" style="color: var(--amber, #f59e0b);"><?php echo $admin_count_r; ?></span></div>
                        <div class="resumen-row"><span class="resumen-label">Supervisores</span><span class="resumen-valor" style="color: var(--amber, #f59e0b);"><?php echo $supervisor_count_r; ?></span></div>
                        <div class="resumen-row"><span class="resumen-label">Programadores</span><span class="resumen-valor" style="color: var(--amber, #f59e0b);"><?php echo $programador_count_r; ?></span></div>
                        <div class="resumen-row"><span class="resumen-label">Contadores / Editores</span><span class="resumen-valor" style="color: var(--accent);"><?php echo $editor_count_r; ?></span></div>
                        <div class="resumen-row mb-3"><span class="resumen-label">Visualizadores</span><span class="resumen-valor" style="color: var(--accent);"><?php echo $visualizador_count_r; ?></span></div>
                        <div class="progress" style="height: 0.375rem; background-color: var(--panel-2);">
                            <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $stats_total > 0 ? ($stats_activos / $stats_total * 100) : 0; ?>%"></div>
                        </div>
                        <small class="text-muted d-block mt-1"><?php echo $stats_activos; ?> de <?php echo $stats_total; ?> activos</small>
                    </div>

                    <hr class="my-3">

                    <h6 class="mb-3" style="color: var(--txt); font-size: 0.9rem;">
                        <i class="fas fa-bolt me-1" style="color: var(--accent);"></i>Acciones Rápidas
                    </h6>
                    <div class="row g-2">
                        <div class="col-6">
                            <?php if ($puede_crear_usuario): ?>
                            <button type="button" class="btn btn-sm btn-outline-primary w-100" data-bs-toggle="modal" data-bs-target="#modalUsuario" onclick="limpiarFormularioUsuario()" title="Nuevo usuario" data-tooltip="Nuevo usuario" data-tooltip-theme="success"><i class="fas fa-user-plus me-1"></i>Nuevo</button>
                            <?php else: ?>
                            <button type="button" class="btn btn-sm btn-outline-primary w-100" disabled title="Sin permiso para crear usuarios" data-tooltip="Sin permiso para crear usuarios" data-tooltip-theme="danger"><i class="fas fa-user-plus me-1"></i>Nuevo</button>
                            <?php endif; ?>
                        </div>
                        <div class="col-6">
                            <button type="button" class="btn btn-sm btn-outline-success w-100" onclick="exportarUsuariosExcel()" title="Exportar a Excel" data-tooltip="Exportar a Excel" data-tooltip-theme="success"><i class="fas fa-download me-1"></i>Exportar</button>
                        </div>
                        <div class="col-6">
                            <a href="configuracion.php" class="btn btn-sm btn-outline-info w-100" title="Gestión de Roles" data-tooltip="Gestión de Roles" data-tooltip-theme="info"><i class="fas fa-user-tag me-1"></i>Gestionar Roles</a>
                        </div>
                        <div class="col-6">
                            <button type="button" class="btn btn-sm btn-outline-secondary w-100" onclick="imprimirUsuarios()" title="Imprimir reporte" data-tooltip="Imprimir reporte" data-tooltip-theme="secondary"><i class="fas fa-print me-1"></i>Imprimir</button>
                        </div>
                    </div>
                </div>
                </div>
            </div>
        </div>

        <!-- COLUMNA CENTRO: Distribución por Rangos de Edad -->
        <div class="col-md-4">
            <div class="glass-card h-100">
                <div class="p-3 border-bottom border-white-10 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-semibold card-collapse-title" data-bs-toggle="collapse" data-bs-target="#collapseRangosEdad" aria-expanded="true" aria-controls="collapseRangosEdad" style="color: var(--txt);">
                        <i class="fas fa-chevron-down collapse-chevron"></i><i class="fas fa-people-arrows me-2" style="color: var(--cyan, #06b6d4);"></i>Distribución por Rangos de Edad
                        <small class="text-muted">(Total usuarios: <?php echo $stats_total; ?>)</small>
                    </h6>
                </div>
                <div id="collapseRangosEdad" class="collapse show">
                <div class="p-4">
                    <div class="progress-bar-container">
                        <?php
                        $idx_e = 0;
                        foreach ($stats_edad_rangos as $rango_e => $cantidad_e):
                            $porcentaje_e = $stats_total > 0 ? round(($cantidad_e / $stats_total) * 100, 1) : 0;
                            $color_e = edadColor($idx_e);
                            $idx_e++;
                        ?>
                        <div class="progress-bar-wrapper" data-percentage="<?php echo $porcentaje_e; ?>">
                            <div class="progress-bar-header">
                                <span class="progress-bar-label">
                                    <?php echo htmlspecialchars($rango_e); ?> años
                                    <?php if ($cantidad_e == 0): ?><small class="text-muted ms-1">(sin usuarios)</small><?php endif; ?>
                                </span>
                                <div class="progress-bar-stats">
                                    <span class="progress-bar-count"><?php echo $cantidad_e; ?> usuario<?php echo $cantidad_e != 1 ? 's' : ''; ?></span>
                                    <span class="progress-bar-percentage"><?php echo $porcentaje_e; ?>%</span>
                                </div>
                            </div>
                            <div class="progress-bar-track">
                                <div class="progress-bar-fill" style="background-color: <?php echo $color_e; ?>; --target-width: <?php echo $porcentaje_e; ?>%;<?php echo $cantidad_e == 0 ? ' opacity: 0.3;' : ''; ?>"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <hr class="my-3">

                    <h6 class="mb-3" style="color: var(--txt); font-size: 0.9rem;">
                        <i class="fas fa-venus-mars me-1" style="color: var(--cyan, #06b6d4);"></i>Distribución por Género
                    </h6>
                    <div class="progress-bar-container">
                        <?php
                        foreach ($stats_genero as $genero_nombre => $genero_cantidad):
                            $porcentaje_g = $stats_total > 0 ? round(($genero_cantidad / $stats_total) * 100, 1) : 0;
                            $color_g = $genero_nombre === 'Femenino' ? '#e3008c' : '#0078d4';
                        ?>
                        <div class="progress-bar-wrapper" data-percentage="<?php echo $porcentaje_g; ?>">
                            <div class="progress-bar-header">
                                <span class="progress-bar-label">
                                    <?php echo $genero_nombre; ?>
                                    <?php if ($genero_cantidad == 0): ?><small class="text-muted ms-1">(sin usuarios)</small><?php endif; ?>
                                </span>
                                <div class="progress-bar-stats">
                                    <span class="progress-bar-count"><?php echo $genero_cantidad; ?> usuario<?php echo $genero_cantidad != 1 ? 's' : ''; ?></span>
                                    <span class="progress-bar-percentage"><?php echo $porcentaje_g; ?>%</span>
                                </div>
                            </div>
                            <div class="progress-bar-track">
                                <div class="progress-bar-fill" style="background-color: <?php echo $color_g; ?>; --target-width: <?php echo $porcentaje_g; ?>%;<?php echo $genero_cantidad == 0 ? ' opacity: 0.3;' : ''; ?>"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php if ($stats_sin_genero > 0): ?>
                        <div class="progress-bar-wrapper" data-percentage="0">
                            <div class="progress-bar-header">
                                <span class="progress-bar-label">Sin CI válido</span>
                                <div class="progress-bar-stats">
                                    <span class="progress-bar-count"><?php echo $stats_sin_genero; ?> usuario<?php echo $stats_sin_genero != 1 ? 's' : ''; ?></span>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                </div>
                </div>
            </div>
        </div>

        <!-- COLUMNA DERECHA: Distribución de Usuarios por Rol -->
        <div class="col-md-4">
            <div class="glass-card h-100">
                <div class="p-3 border-bottom border-white-10 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-semibold card-collapse-title" data-bs-toggle="collapse" data-bs-target="#collapseDistribucionRol" aria-expanded="true" aria-controls="collapseDistribucionRol" style="color: var(--txt);">
                        <i class="fas fa-chevron-down collapse-chevron"></i><i class="fas fa-chart-bar me-2" style="color: var(--accent);"></i>Distribución de Usuarios por Rol
                        <small class="text-muted">(Total usuarios: <?php echo $stats_total; ?>)</small>
                    </h6>
                </div>
                <div id="collapseDistribucionRol" class="collapse show">
                <div class="p-4">
                    <?php if (!empty($todos_roles_completos)): ?>
                    <div class="progress-bar-container">
                        <?php
                        $idx_r = 0;
                        foreach ($todos_roles_completos as $rol_nombre => $cantidad):
                            $porcentaje_r = $stats_total > 0 ? round(($cantidad / $stats_total) * 100, 1) : 0;
                            $color_r = rolColor($idx_r);
                            $idx_r++;
                        ?>
                        <div class="progress-bar-wrapper" data-percentage="<?php echo $porcentaje_r; ?>">
                            <div class="progress-bar-header">
                                <span class="progress-bar-label">
                                    <?php echo htmlspecialchars($rol_nombre); ?>
                                    <?php if ($cantidad == 0): ?><small class="text-muted ms-1">(sin usuarios)</small><?php endif; ?>
                                </span>
                                <div class="progress-bar-stats">
                                    <span class="progress-bar-count"><?php echo $cantidad; ?> usuario<?php echo $cantidad != 1 ? 's' : ''; ?></span>
                                    <span class="progress-bar-percentage"><?php echo $porcentaje_r; ?>%</span>
                                </div>
                            </div>
                            <div class="progress-bar-track">
                                <div class="progress-bar-fill" style="background-color: <?php echo $color_r; ?>; --target-width: <?php echo $porcentaje_r; ?>%;<?php echo $cantidad == 0 ? ' opacity: 0.3;' : ''; ?>"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="row mt-4 pt-3 border-top">
                        <div class="col-3"><div class="text-center"><div class="h5 mb-1" style="color: var(--color-success);"><?php echo $stats_activos; ?></div><small class="text-muted">Activos</small></div></div>
                        <div class="col-3"><div class="text-center"><div class="h5 mb-1" style="color: var(--red, #ef4444);"><?php echo $stats_inactivos; ?></div><small class="text-muted">Inactivos</small></div></div>
                        <div class="col-3"><div class="text-center"><div class="h5 mb-1" style="color: var(--cyan, #06b6d4);"><?php echo count($todos_roles_completos); ?></div><small class="text-muted">Roles totales</small></div></div>
                        <div class="col-3"><div class="text-center"><div class="h5 mb-1" style="color: var(--accent);"><?php echo count(array_filter($todos_roles_completos, function ($c) { return $c > 0; })); ?></div><small class="text-muted">Roles con usuarios</small></div></div>
                    </div>
                    <?php else: ?>
                    <div class="text-center py-4">
                        <i class="fas fa-users fa-2x text-muted mb-3"></i>
                        <p class="text-muted mb-2">No hay roles definidos en el sistema</p>
                    </div>
                    <?php endif; ?>
                </div>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function () {
        var fills = document.querySelectorAll('.progress-bar-fill');
        var delay = 150;
        fills.forEach(function (bar) {
            var target = bar.style.getPropertyValue('--target-width') || '0%';
            setTimeout(function () { bar.style.width = target; }, delay);
            delay += 80;
        });
    })();
    </script>

    <!-- Gestión de Usuarios -->
    <div class="glass-card fade-in-up" style="animation-delay: 0.12s;">
        <div class="p-3 border-bottom border-white-10 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-semibold card-collapse-title" data-bs-toggle="collapse" data-bs-target="#collapseUsuarios" aria-expanded="true" aria-controls="collapseUsuarios">
                <i class="fas fa-chevron-down collapse-chevron"></i><i class="fas fa-users me-2" style="color: #60a5fa;"></i> Gestión de Usuarios del Sistema
            </h6>
            <div class="d-flex align-items-center gap-2">
                <div class="dropdown">
                    <button type="button" class="btn-win btn-win-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Imprimir o exportar el reporte de usuarios" data-tooltip="Imprimir / Exportar" data-tooltip-theme="primary">
                        <i class="fas fa-print me-1"></i> Imprimir / Exportar
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end dropdown-menu-dark" style="z-index: 99999; box-shadow: 0 0.5rem 2rem rgba(0,0,0,0.5);">
                        <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); imprimirUsuarios();" title="Imprimir reporte" data-tooltip="Imprimir reporte" data-tooltip-theme="primary"><i class="fas fa-print me-2" style="color: #60a5fa;"></i>Imprimir Reporte</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); exportarUsuariosPDF();" title="Exportar a PDF" data-tooltip="Exportar a PDF" data-tooltip-theme="danger"><i class="fas fa-file-pdf me-2" style="color: #f40f02;"></i>Exportar PDF</a></li>
                        <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); exportarUsuariosExcel();" title="Exportar a Excel" data-tooltip="Exportar a Excel" data-tooltip-theme="success"><i class="fas fa-file-excel me-2" style="color: #21a366;"></i>Exportar a Excel (XLSX)</a></li>
                        <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); exportarUsuariosWord();" title="Exportar a Word" data-tooltip="Exportar a Word" data-tooltip-theme="info"><i class="fas fa-file-word me-2" style="color: #2b579a;"></i>Exportar a Word (DOCX)</a></li>
                        <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); exportarUsuariosCSV();" title="Exportar a CSV" data-tooltip="Exportar a CSV" data-tooltip-theme="secondary"><i class="fas fa-file-csv me-2" style="color: var(--color-success);"></i>Exportar a CSV</a></li>
                        <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); exportarUsuariosTXT();" title="Exportar a TXT" data-tooltip="Exportar a TXT" data-tooltip-theme="secondary"><i class="fas fa-file-alt me-2" style="color: #eab308;"></i>Exportar a TXT</a></li>
                    </ul>
                </div>
                <?php if ($puede_crear_usuario): ?>
                <button type="button" class="btn-win btn-win-primary btn-win-sm" data-bs-toggle="modal" data-bs-target="#modalUsuario" onclick="limpiarFormularioUsuario()" data-tooltip="Nuevo usuario" data-tooltip-theme="success">
                    <i class="fas fa-user-plus me-1"></i> Nuevo Usuario
                </button>
                <?php endif; ?>
            </div>
        </div>
        <div id="collapseUsuarios" class="collapse show">
        <div class="p-3">
            <div class="row g-2 mb-3">
                <div class="col-md-4">
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" id="searchUsuarioInput" class="form-control form-control-sm" placeholder="Buscar por nombre, usuario o CI..." title="Buscar por nombre o usuario" data-tooltip="Buscar por nombre o usuario" data-tooltip-theme="secondary">
                    </div>
                </div>
                <div class="col-md-3">
                    <select id="filterRolInput" class="form-select form-select-sm" title="Filtrar por rol" data-tooltip="Filtrar por rol" data-tooltip-theme="secondary">
                        <option value="">Todos los roles</option>
                        <?php $stmt_roles = $pdo->query("SELECT id, descripcion FROM clasif_rol ORDER BY descripcion"); while ($rol = $stmt_roles->fetch()): ?>
                            <option value="<?php echo $rol['descripcion']; ?>"><?php echo htmlspecialchars($rol['descripcion']); ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <select id="filterEstadoInput" class="form-select form-select-sm" title="Filtrar por estado" data-tooltip="Filtrar por estado" data-tooltip-theme="secondary">
                        <option value="">Todos los estados</option>
                        <option value="1">Activos</option>
                        <option value="0">Inactivos</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn-win btn-win-sm w-100" onclick="filtrarUsuarios()" title="Buscar usuarios" data-tooltip="Buscar usuarios" data-tooltip-theme="primary"><i class="fas fa-filter me-1"></i> Filtrar</button>
                </div>
            </div>
            
            <div class="table-responsive" style="max-height:25rem; overflow-y: auto;">
                <table class="table table-sm table-hover" id="tablaUsuarios" style="min-width:58rem;">
                    <thead style="position: sticky; top:0; background: rgba(22, 22, 30, 0.95); z-index: 10;">
                        <tr><th>Avatar</th><th>Usuario</th><th>Nombre Completo</th><th>CI</th><th>Rol</th><th class="col-email">Email</th><th>Estado</th><th>Fecha Registro</th><th>Acciones</th></tr>
                    </thead>
                    <tbody id="tablaUsuariosBody">
<?php foreach ($usuarios_lista as $usr):
    $nombre_completo = trim($usr['nombre'] . ' ' . $usr['apellidos']);
    $iniciales = strtoupper(substr($usr['nombre'], 0, 1) . substr($usr['apellidos'], 0, 1));
    $foto_url = !empty($usr['foto']) ? $usr['foto'] : null;
    
    if ($foto_url) {
        if (strpos($foto_url, 'assets/') === 0) {
            $foto_url = '../' . $foto_url;
        }
    }
    
    // Verificar si el archivo existe
    $foto_existe = false;
    if ($foto_url) {
        // La foto se guarda relativa a la carpeta de la aplicación; se resuelve en disco
        // (no con DOCUMENT_ROOT, que cambia según la URL con la que se publique la app).
        $ruta_foto_absoluta = dirname(__DIR__) . '/' . str_replace('../', '', $foto_url);
        if (file_exists($ruta_foto_absoluta)) {
            $foto_existe = true;
        }
    }
?>
<tr data-id="<?php echo $usr['id']; ?>" data-rol="<?php echo htmlspecialchars($usr['rol_nombre'] ?? ''); ?>" data-estado="<?php echo $usr['activo']; ?>">
    <td class="text-center">
        <?php if ($foto_existe): ?>
            <img src="<?php echo $foto_url; ?>" class="avatar-small" style="width:2rem; height:2rem; border-radius: 50%; object-fit: cover;" onclick="verImagenUsuario(this)" data-usuario="<?php echo htmlspecialchars($nombre_completo); ?>" title="Ampliar imagen" data-tooltip="Ampliar imagen" data-tooltip-theme="primary" role="button" tabindex="0" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();verImagenUsuario(this);}">
        <?php else: ?>
            <div class="avatar-iniciales"><?php echo $iniciales; ?></div>
        <?php endif; ?>
    </td>
    <td><code><?php echo htmlspecialchars($usr['usuario']); ?></code></td>
    <td><strong><?php echo htmlspecialchars($nombre_completo); ?></strong></td>
    <td><?php echo htmlspecialchars($usr['no_ci']); ?></td>
    <td>
        <span class="badge <?php 
            if ($usr['rol_nombre'] == 'Administrador del Sistema') echo 'bg-danger';
            elseif ($usr['rol_nombre'] == 'Programador') echo 'bg-dark';
            elseif ($usr['rol_nombre'] == 'Supervisor General') echo 'bg-warning text-dark';
            elseif ($usr['rol_nombre'] == 'Facturador / Editor') echo 'bg-info';
            else echo 'bg-secondary';
        ?>" title="<?php echo htmlspecialchars($usr['rol_nombre'] ?? 'Sin rol'); ?>">
            <?php echo htmlspecialchars(($usr['rol_nombre'] ?? 'Sin rol') === 'Administrador del Sistema' ? 'Admin. Sistema' : ($usr['rol_nombre'] ?? 'Sin rol')); ?>
        </span>
    </td>
<td class="col-email">
    <?php if (!empty($usr['email'])): ?>
        <a class="email-link" href="mailto:<?php echo rawurlencode($usr['email']); ?>?subject=<?php echo rawurlencode('Correo desde la Página del Registro de usuarios Sistema de Nominas'); ?>" title="<?php echo htmlspecialchars($usr['email']); ?>" style="color: inherit; text-decoration: none;">
            <?php echo htmlspecialchars($usr['email']); ?>
        </a>
    <?php else: ?>
        -
    <?php endif; ?>
</td>
    <td>
        <span class="badge <?php echo $usr['activo'] ? 'bg-success' : 'bg-danger'; ?>">
            <?php echo $usr['activo'] ? 'Activo' : 'Inactivo'; ?>
        </span>
    </td>
    <td class="text-nowrap"><?php echo !empty($usr['fecha_registro']) ? date('d/m/Y', strtotime($usr['fecha_registro'])) : '-'; ?></td>
    <td>
        <div class="btn-group btn-group-sm">
            <a class="btn-win btn-win-sm" href="users.php?id=<?php echo $usr['id']; ?>" title="Ver perfil" data-tooltip="Ver perfil" data-tooltip-theme="info"><i class="fas fa-user"></i></a>
            <?php if ($puede_editar_usuario): ?>
            <button class="btn-win btn-win-sm" onclick="editarUsuario(<?php echo $usr['id']; ?>)" title="Editar" data-tooltip="Editar" data-tooltip-theme="warning"><i class="fas fa-edit"></i></button>
            <?php if ($es_rol_admin): ?>
            <button class="btn-win btn-win-sm" onclick="resetPasswordUsuario(<?php echo $usr['id']; ?>, '<?php echo addslashes($nombre_completo); ?>')" title="Resetear contraseña" data-tooltip="Resetear contraseña" data-tooltip-theme="primary"><i class="fas fa-key"></i></button>
            <?php endif; ?>
            <button class="btn-win btn-win-sm <?php echo $usr['activo'] ? 'btn-win-warning' : 'btn-win-success'; ?>" onclick="toggleEstadoUsuario(<?php echo $usr['id']; ?>, <?php echo $usr['activo']; ?>, '<?php echo addslashes($nombre_completo); ?>')" title="<?php echo $usr['activo'] ? 'Desactivar' : 'Activar'; ?>" data-tooltip="<?php echo $usr['activo'] ? 'Desactivar' : 'Activar'; ?>" data-tooltip-theme="warning"><i class="fas <?php echo $usr['activo'] ? 'fa-user-slash' : 'fa-user-check'; ?>"></i></button>
            <?php endif; ?>
            <?php if ($puede_eliminar_usuario): ?>
            <button class="btn-win btn-win-danger btn-win-sm" onclick="eliminarUsuario(<?php echo $usr['id']; ?>, '<?php echo addslashes($nombre_completo); ?>')" title="Eliminar" data-tooltip="Eliminar" data-tooltip-theme="danger"><i class="fas fa-trash"></i></button>
            <?php endif; ?>
        </div>
    </td>
</tr>
<?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            </div>
        </div>
    </div>

    <?php include '../includes/footer.php'; ?>
</div>

<!-- Modal para crear/editar usuarios con crop -->
<div class="modal fade" id="modalUsuario" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content modal-content-win">
            <div class="modal-header modal-header-win d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="modal-avatar-header" id="headerAvatarModal">
                        <div class="avatar-iniciales-lg" id="headerAvatarIniciales">+</div>
                        <img id="headerAvatarImg" src="" alt="" style="display:none;">
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                            <h5 class="modal-title mb-0" id="modalUsuarioTitle"><i class="fas fa-user-plus me-2"></i> Nuevo Usuario</h5>
                            <span class="mode-badge create" id="modalModeBadge"><i class="fas fa-plus-circle"></i> Crear</span>
                        </div>
                        <span class="modal-subtitle" id="modalUsuarioSubtitle">Registre un nuevo usuario del sistema</span>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" title="Cerrar" data-tooltip="Cerrar" data-tooltip-theme="danger"></button>
            </div>
            <form id="formUsuario" method="POST" autocomplete="off" novalidate>
                <input type="hidden" name="action" id="usuarioAction" value="crear">
                <input type="hidden" name="usuario_id" id="usuarioId" value="">
                <input type="hidden" name="imagen_recortada" id="imagen_recortada_usuario" value="">
                <input type="hidden" name="eliminar_foto" id="eliminarFotoUsuarioInput" value="0">
                <div class="modal-body p-4 usuario-modal-body">
                    <div class="form-usuario-status create" id="formUsuarioStatus">
                        <i class="fas fa-user-plus"></i>
                        <span id="formUsuarioStatusText">Creando un nuevo usuario para el sistema</span>
                    </div>
                    <div class="row g-4">
                        <!-- Columna Izquierda: Foto + Datos de Acceso -->
                        <div class="col-md-4 pe-lg-4 border-end-lg" style="border-color: rgba(255,255,255,0.12) !important;">
                            <div class="text-center mb-4">
                                <div class="avatar-preview mb-2" id="avatarPreviewUsuario" onclick="abrirEditorFotoUsuario()" style="width:7.5rem; height:7.5rem;" title="Editar foto de perfil" data-tooltip="Editar foto de perfil" data-tooltip-theme="gradient">
                                    <div id="fotoPlaceholderUsuario" class="avatar-placeholder"><i class="fas fa-camera"></i><small style="font-size:0.6rem; margin-top:0.25rem;">Foto</small></div>
                                    <img id="imagePreviewUsuario" src="" style="display: none; width:100%; height:100%; object-fit: cover;">
                                    <div class="edit-overlay py-1"><i class="fas fa-crop-alt me-1"></i> Editar</div>
                                </div>
                                <div class="d-grid gap-1">
                                    <label class="btn-win btn-win-sm py-1" style="font-size:0.7rem;" title="Subir foto" data-tooltip="Subir foto" data-tooltip-theme="info"><i class="fas fa-upload me-1"></i> Subir Foto<input type="file" id="imageUploadUsuario" accept="image/jpeg,image/png" hidden onchange="cargarImagenUsuario(this)"></label>
                                    <button type="button" class="btn-win btn-win-danger btn-win-sm py-1" id="btnEliminarFotoUsuario" style="display: none;" onclick="window.eliminarFotoUsuario()" title="Eliminar foto" data-tooltip="Eliminar foto" data-tooltip-theme="danger"><i class="fas fa-trash-alt me-1"></i> Eliminar</button>
                                </div>
                            </div>

                            <div class="section-title"><i class="fas fa-key"></i> Datos de Acceso</div>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label">Nombre de Usuario <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-user"></i></span>
                                        <input type="text" class="form-control" name="usuario" id="usuario" required title="Nombre de usuario para acceso" data-tooltip="Nombre de usuario para acceso" data-tooltip-theme="info">
                                    </div>
                                    <small class="text-muted" id="usuarioFeedback"></small>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Contraseña <span class="text-danger" id="passRequired">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                        <input type="password" class="form-control" name="password" id="password" autocomplete="new-password" title="Contraseña de acceso" data-tooltip="Contraseña de acceso" data-tooltip-theme="warning">
                                        <button type="button" class="btn btn-outline-secondary" id="togglePasswordBtn" onclick="togglePassword()" tabindex="-1" title="Mostrar/ocultar contraseña" data-tooltip="Mostrar/ocultar contraseña" data-tooltip-theme="warning"><i class="fas fa-eye"></i></button>
                                    </div>
                                    <div style="margin-top:0.5rem;" id="rpMeterWrapper">
                                        <div style="display:flex; gap:0.3125rem; height:0.375rem;">
                                            <div id="rpBar1" style="flex:1; border-radius:0.1875rem; background:rgba(255,255,255,0.08); transition:background .3s;"></div>
                                            <div id="rpBar2" style="flex:1; border-radius:0.1875rem; background:rgba(255,255,255,0.08); transition:background .3s;"></div>
                                            <div id="rpBar3" style="flex:1; border-radius:0.1875rem; background:rgba(255,255,255,0.08); transition:background .3s;"></div>
                                            <div id="rpBar4" style="flex:1; border-radius:0.1875rem; background:rgba(255,255,255,0.08); transition:background .3s;"></div>
                                        </div>
                                        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:0.3125rem;">
                                            <span id="rpFuerzaTexto" style="font-size:0.72rem; color:#94a3b8;">Ingrese una contraseña</span>
                                            <span id="rpFuerzaRequisitos" style="font-size:0.68rem; color:#64748b;">Mín. 6 caracteres</span>
                                        </div>
                                    </div>
                                    <small class="text-muted" id="passHelp">Dejar en blanco para mantener la actual</small>
                                </div>
                                <div class="col-12" id="confirmPasswordField">
                                    <label class="form-label">Confirmar Contraseña <span class="text-danger" id="confirmPassRequired">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                        <input type="password" class="form-control" name="confirm_password" id="confirm_password" autocomplete="new-password" title="Confirmar contraseña" data-tooltip="Confirmar contraseña" data-tooltip-theme="warning">
                                        <button type="button" class="btn btn-outline-secondary" id="togglePasswordConfirmBtn" onclick="toggleConfirmPassword()" tabindex="-1" title="Mostrar/ocultar contraseña" data-tooltip="Mostrar/ocultar contraseña" data-tooltip-theme="warning"><i class="fas fa-eye"></i></button>
                                    </div>
                                    <small class="text-danger" id="confirmPasswordFeedback" style="display:none;"></small>
                                </div>
                            </div>
                        </div>

                        <!-- Columna Derecha: Información Personal -->
                        <div class="col-md-8">
                            <div class="section-title"><i class="fas fa-id-card"></i> Información Personal</div>
                            <div class="row g-3">
                                <div class="col-md-6"><label class="form-label">Nombre(s) <span class="text-danger">*</span></label><input type="text" class="form-control" name="nombre" id="nombre" required><small class="text-muted" id="nombreFeedback"></small></div>
                                <div class="col-md-6"><label class="form-label">Primer Apellido <span class="text-danger">*</span></label><input type="text" class="form-control" name="primer_apellido" id="primer_apellido" required><small class="text-muted" id="apellido1Feedback"></small></div>
                                <div class="col-md-6"><label class="form-label">Segundo Apellido <span class="text-danger">*</span></label><input type="text" class="form-control" name="segundo_apellido" id="segundo_apellido" required><small class="text-muted" id="apellido2Feedback"></small></div>
                                <div class="col-md-6"><label class="form-label">Carnet de Identidad <span class="text-danger">*</span></label><input type="text" class="form-control" name="no_ci" id="no_ci" maxlength="11" required><small class="text-muted" id="ciFeedbackUsuario"></small></div>
                                <div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" name="email" id="email"><small class="text-muted" id="emailFeedback"></small></div>
                                <div class="col-md-6"><label class="form-label">Teléfono</label><input type="tel" class="form-control" name="telefono_contacto" id="telefono_contacto" maxlength="15" placeholder="+535xxxxxxx" oninput="this.value = this.value.replace(/[^0-9+]/g, '')"><small class="text-muted" id="telefonoFeedback"></small></div>
                                <div class="col-12"><label class="form-label">Dirección Particular</label><textarea class="form-control" name="direccion_particular" id="direccion_particular" rows="3"></textarea></div>
                            </div>
                            <div class="section-title mt-4"><i class="fas fa-user-shield"></i> Rol y Estado</div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Rol para los permisos <span class="text-danger">*</span></label>
                                    <select class="form-select" name="rol_id" id="rol_id" required title="Asignar rol al usuario" data-tooltip="Asignar rol al usuario" data-tooltip-theme="primary">
                                        <option value="">Seleccionar Rol...</option>
                                        <?php $stmt_roles2 = $pdo->query("SELECT id, descripcion FROM clasif_rol ORDER BY id"); while ($rol2 = $stmt_roles2->fetch()): ?>
                                        <option value="<?php echo $rol2['id']; ?>"><?php echo htmlspecialchars($rol2['descripcion']); ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-check form-switch">
                                        <input type="checkbox" class="form-check-input" name="activo" id="activo_usuario" checked>
                                        <label class="form-check-label" for="activo_usuario" id="estadoUsuarioLabel">
                                            Usuario Activo
                                            <small class="text-muted d-block" style="font-size:0.7rem;">Permitir acceso al sistema</small>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer modal-footer-win">
                    <button type="button" class="btn-win btn-win-danger btn-win-sm" data-bs-dismiss="modal" title="Cancelar" data-tooltip="Cancelar" data-tooltip-theme="danger"><i class="fas fa-times me-1"></i> Cancelar</button>
                    <button type="submit" class="btn-win btn-win-primary btn-win-sm" id="btnGuardarUsuario" title="Guardar usuario" data-tooltip="Guardar usuario" data-tooltip-theme="success"><i class="fas fa-save me-1"></i> <span id="btnGuardarUsuarioText">Guardar Usuario</span></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal para recortar imagen -->
<div class="modal fade" id="cropModalUsuario" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content" style="background: rgba(25, 25, 35, 0.98); backdrop-filter: blur(1.25rem); border: 0.0625rem solid rgba(255, 255, 255, 0.1); border-radius: 1.25rem;">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-crop-alt me-2"></i> Recortar imagen de perfil</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" onclick="limpiarCropperUsuario()" title="Cerrar recortador" data-tooltip="Cerrar recortador" data-tooltip-theme="danger"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-8"><div class="img-container" style="max-height:31.25rem; overflow: hidden; background: #333; border-radius: 0.5rem; padding:0.625rem;"><img id="imageToCropUsuario" src="" style="max-width:100%; display: block;"></div></div>
                    <div class="col-md-4">
                        <div class="text-center mb-3"><h6>Vista previa</h6><div class="preview-container"><canvas id="previewCanvasUsuario" width="150" height="150"></canvas></div></div>
                        <div class="crop-controls p-3">
                            <div class="d-grid gap-2">
                                <button type="button" class="btn btn-outline-primary btn-sm" onclick="rotarImagenUsuario(-90)" title="Rotar izquierda 90°" data-tooltip="Rotar izquierda 90°" data-tooltip-theme="primary"><i class="fas fa-undo-alt me-2"></i>Rotar izquierda 90°</button>
                                <button type="button" class="btn btn-outline-primary btn-sm" onclick="rotarImagenUsuario(90)" title="Rotar derecha 90°" data-tooltip="Rotar derecha 90°" data-tooltip-theme="primary"><i class="fas fa-redo-alt me-2"></i>Rotar derecha 90°</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="resetearCropUsuario()" title="Resetear recorte" data-tooltip="Resetear recorte" data-tooltip-theme="secondary"><i class="fas fa-sync-alt me-2"></i>Resetear recorte</button>
                                <button type="button" class="btn btn-outline-info btn-sm" onclick="zoomImagenUsuario(0.1)" title="Acercar" data-tooltip="Acercar" data-tooltip-theme="info"><i class="fas fa-search-plus me-2"></i>Acercar</button>
                                <button type="button" class="btn btn-outline-info btn-sm" onclick="zoomImagenUsuario(-0.1)" title="Alejar" data-tooltip="Alejar" data-tooltip-theme="info"><i class="fas fa-search-minus me-2"></i>Alejar</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" onclick="limpiarCropperUsuario()" title="Cancelar" data-tooltip="Cancelar" data-tooltip-theme="danger"><i class="fas fa-times me-2"></i>Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="aplicarRecorteUsuario()" title="Aplicar recorte" data-tooltip="Aplicar recorte" data-tooltip-theme="success"><i class="fas fa-check me-2"></i>Aplicar recorte</button>
            </div>
        </div>
    </div>
</div>

<!-- Visor de imagen del usuario -->
<div class="modal fade" id="modalImagenUsuario" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header d-flex align-items-center justify-content-between">
                <h5 class="modal-title"><i class="fas fa-image me-2"></i><span id="modalImagenUsuarioTitle">Imagen del usuario</span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" title="Cerrar" data-tooltip="Cerrar" data-tooltip-theme="danger"></button>
            </div>
            <div class="modal-body">
                <img id="modalImagenUsuarioImg" class="modal-imagen-usuario" src="" alt="Imagen del usuario">
            </div>
        </div>
    </div>
</div>

<script src="../js/jquery-3.6.0.min.js"></script>
<script src="../js/bootstrap5.3.0/bootstrap.bundle.min.js"></script>
<script src="../js/sweetalert211.js"></script>
<script src="../js/cropper.min.js"></script>
<script src="../js/jspdf.umd.min.js"></script>
<script src="../js/jspdf.plugin.autotable.min.js"></script>
<script src="../js/xlsx.full.min.js"></script>
<script src="../js/FileSaver.min.js"></script>

<script>
// Clock y Sidebar
const usuarioActualId = <?php echo $usuario_actual_id; ?>;

// Variables globales para impresión y exportación de reportes
var logoBase64 = '<?php echo $logo_base64; ?>';
var nombreEmpresa = '<?php echo addslashes($config_empresa['nombre_empresa'] ?? ''); ?>';
var usuarioNombre = '<?php echo addslashes($user_nombre_completo ?? ''); ?>';
var jefeProyecto = '<?php echo addslashes($config_empresa['jefe_proyecto'] ?? ''); ?>';
var especialistaGestion = '<?php echo addslashes($config_empresa['especialista_gestion'] ?? ''); ?>';
var statsTotal = <?php echo (int)$stats_total; ?>;
var statsActivos = <?php echo (int)$stats_activos; ?>;
var statsInactivos = <?php echo (int)$stats_inactivos; ?>;
var statsSinEdad = <?php echo (int)$stats_sin_edad; ?>;
var statsRolesTodos = <?php echo json_encode($stats_roles_todos, JSON_UNESCAPED_UNICODE); ?>;
var statsEdadRangos = <?php echo json_encode($stats_edad_rangos, JSON_UNESCAPED_UNICODE); ?>;

function updateClock() {
    const now = new Date();
    let hours = now.getHours();
    const minutes = now.getMinutes().toString().padStart(2, '0');
    const seconds = now.getSeconds().toString().padStart(2, '0');
    const ampm = hours >= 12 ? 'PM' : 'AM';
    hours = hours % 12 || 12;
    const clockSpan = document.getElementById('liveClock');
    if (clockSpan) clockSpan.textContent = `${hours.toString().padStart(2, '0')}:${minutes}:${seconds} ${ampm}`;
}
setInterval(updateClock, 1000); updateClock();

// Gestión de Usuarios
let cropperUsuario = null, previewCanvasUsuario = null, previewCtxUsuario = null;

function verImagenUsuario(img) {
    if (!img) return;
    const src = img.getAttribute('src');
    if (!src) return;
    const modalEl = document.getElementById('modalImagenUsuario');
    const modalImg = document.getElementById('modalImagenUsuarioImg');
    const titulo = document.getElementById('modalImagenUsuarioTitle');
    if (!modalEl || !modalImg) return;
    const nombre = img.dataset.usuario || 'Imagen del usuario';
    modalImg.src = src;
    modalImg.alt = nombre;
    if (titulo) titulo.textContent = nombre;
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('modalImagenUsuario');
    if (!modalEl) return;
    modalEl.addEventListener('hidden.bs.modal', function () {
        const modalImg = document.getElementById('modalImagenUsuarioImg');
        if (modalImg) modalImg.removeAttribute('src');
    });
});

function validarNombreCampo(valor, feedbackId, minLength = 3) {
    const limpio = valor.trim();
    if (limpio.length === 0) { $(feedbackId).html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Obligatorio').show(); return false; }
    if (limpio.length < minLength) { $(feedbackId).html(`<i class="fas fa-exclamation-circle text-danger me-1"></i> Mínimo ${minLength} caracteres`).show(); return false; }
    if (!/^[a-zA-ZáéíóúñÑüÜ\s]+$/.test(limpio)) { $(feedbackId).html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Solo letras').show(); return false; }
    $(feedbackId).html('<i class="fas fa-check-circle text-success me-1"></i> Válido').show(); return true;
}

function togglePassword() {
    const pass = document.getElementById('password');
    const btn = document.getElementById('togglePasswordBtn');
    if (pass.type === 'password') {
        pass.type = 'text';
        if (btn) btn.innerHTML = '<i class="fas fa-eye-slash"></i>';
    } else {
        pass.type = 'password';
        if (btn) btn.innerHTML = '<i class="fas fa-eye"></i>';
    }
}

function toggleConfirmPassword() {
    const pass = document.getElementById('confirm_password');
    const btn = document.getElementById('togglePasswordConfirmBtn');
    if (pass.type === 'password') {
        pass.type = 'text';
        if (btn) btn.innerHTML = '<i class="fas fa-eye-slash"></i>';
    } else {
        pass.type = 'password';
        if (btn) btn.innerHTML = '<i class="fas fa-eye"></i>';
    }
}

function medirFortalezaPassword(valor) {
    const barras = ['rpBar1', 'rpBar2', 'rpBar3', 'rpBar4'].map(function (id) { return document.getElementById(id); });
    const texto = document.getElementById('rpFuerzaTexto');
    const requisitos = document.getElementById('rpFuerzaRequisitos');
    if (!barras[0]) return;
    let puntaje = 0;
    if (valor.length >= 6) puntaje++;
    if (valor.length >= 10) puntaje++;
    if (/[A-Z]/.test(valor) && /[a-z]/.test(valor)) puntaje++;
    if (/\d/.test(valor) && /[^A-Za-z0-9]/.test(valor)) puntaje++;
    const colores = ['#ef4444', '#f59e0b', '#eab308', '#38bdf8', '#22c55e'];
    const etiquetas = ['Muy débil', 'Débil', 'Aceptable', 'Buena', 'Fuerte'];
    barras.forEach(function (barra, i) {
        if (barra) barra.style.background = puntaje > i ? colores[i] : 'rgba(255,255,255,0.08)';
    });
    if (texto) { texto.textContent = etiquetas[puntaje]; texto.style.color = colores[puntaje]; texto.style.fontWeight = '600'; }
    if (requisitos) {
        if (valor.length === 0) requisitos.textContent = 'Mín. 6 caracteres';
        else if (valor.length < 6) requisitos.textContent = 'Faltan ' + (6 - valor.length) + ' caracteres';
        else requisitos.textContent = puntaje === 4 ? 'Contraseña fuerte' : 'Sugerencia: usa mayúsculas, números y símbolos';
    }
}
document.addEventListener('input', function (e) {
    if (e.target && e.target.id === 'password') medirFortalezaPassword(e.target.value);
});

function validarUsuario(value, feedbackId) {
    const limpio = value.trim();
    if (limpio.length === 0) { $(feedbackId).html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Obligatorio').show(); return false; }
    if (limpio.length < 4) { $(feedbackId).html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Mínimo 4 caracteres').show(); return false; }
    if (!/^[a-zA-Z0-9_.\-@]+$/.test(limpio)) { $(feedbackId).html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Solo letras, números, _ - . @').show(); return false; }
    $(feedbackId).html('<i class="fas fa-check-circle text-success me-1"></i> Válido').show(); return true;
}

function validarCI(value, feedbackId) {
    const ci = (value || '').replace(/[\s-]/g, '');
    if (!/^\d{11}$/.test(ci)) { $(feedbackId).html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Debe tener 11 dígitos').show(); return false; }
    const año = ci.substr(0, 2);
    const mes = ci.substr(2, 2);
    const dia = ci.substr(4, 2);
    if (mes < '01' || mes > '12') { $(feedbackId).html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Mes inválido').show(); return false; }
    const diasPorMes = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    const maxDias = diasPorMes[parseInt(mes) - 1];
    if (parseInt(mes) === 2 && parseInt(dia) === 29) {
        const añoCompletoB = parseInt(año) < 30 ? 2000 + parseInt(año) : 1900 + parseInt(año);
        const esBisiesto = (añoCompletoB % 4 === 0 && añoCompletoB % 100 !== 0) || (añoCompletoB % 400 === 0);
        if (!esBisiesto) { $(feedbackId).html('<i class="fas fa-exclamation-circle text-danger me-1"></i> 29/02 solo válido en años bisiestos').show(); return false; }
    } else if (dia < '01' || parseInt(dia) > maxDias) {
        $(feedbackId).html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Día inválido').show(); return false;
    }
    const genero = parseInt(ci.charAt(9)) % 2 === 0 ? 'Masculino' : 'Femenino';
    const iconoGenero = genero === 'Masculino' ? '<i class="fas fa-mars me-1"></i>' : '<i class="fas fa-venus me-1"></i>';
    $(feedbackId).html('<i class="fas fa-check-circle text-success me-1"></i> CI válido: ' + iconoGenero + ' ' + genero).show(); return true;
}

function validarEmail(value, feedbackId) {
    const limpio = value.trim();
    if (limpio.length === 0) { $(feedbackId).html('').hide(); return true; }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(limpio)) { $(feedbackId).html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Email inválido').show(); return false; }
    $(feedbackId).html('<i class="fas fa-check-circle text-success me-1"></i> Válido').show(); return true;
}

function validarTelefono(value, feedbackId) {
    const limpio = value.trim();
    if (limpio.length === 0) { $(feedbackId).html('').hide(); return true; }
    if (!/^[\d\s\-()+]{7,15}$/.test(limpio)) { $(feedbackId).html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Teléfono inválido').show(); return false; }
    $(feedbackId).html('<i class="fas fa-check-circle text-success me-1"></i> Válido').show(); return true;
}

function validarPassword(value, feedbackId) {
    if (value.length === 0) { $(feedbackId).html('').hide(); return true; }
    if (value.length < 6) { $(feedbackId).html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Mínimo 6 caracteres').show(); return false; }
    $(feedbackId).html('<i class="fas fa-check-circle text-success me-1"></i> Válido').show(); return true;
}

$(document).ready(function() {
    $('#usuario').on('blur', function() { validarUsuario(this.value, '#usuarioFeedback'); });
    $('#nombre').on('blur', function() { validarNombreCampo(this.value, '#nombreFeedback'); });
    $('#primer_apellido').on('blur', function() { validarNombreCampo(this.value, '#apellido1Feedback'); });
    $('#segundo_apellido').on('blur', function() { validarNombreCampo(this.value, '#apellido2Feedback'); });
    $('#no_ci').on('blur', function() { validarCI(this.value, '#ciFeedbackUsuario'); });
    $('#email').on('blur', function() { validarEmail(this.value, '#emailFeedback'); });
    $('#telefono_contacto').on('blur', function() { validarTelefono(this.value, '#telefonoFeedback'); });
    $('#password').on('blur', function() {
        if (this.value.length === 0 && $('#usuarioAction').val() !== 'crear') {
            const ph = document.getElementById('passHelp');
            if (ph) { ph.textContent = 'Dejar en blanco para mantener la actual'; ph.style.display = 'block'; }
            return;
        }
        validarPassword(this.value, '#passHelp');
    });
    $('#password, #confirm_password').on('input', function() {
        const p = document.getElementById('password').value;
        const c = document.getElementById('confirm_password').value;
        if (c.length === 0) { $('#confirmPasswordFeedback').html('').hide(); return; }
        if (c !== p) { $('#confirmPasswordFeedback').html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Las contraseñas no coinciden').show(); }
        else { $('#confirmPasswordFeedback').html('<i class="fas fa-check-circle text-success me-1"></i> Coinciden').show(); }
    });

    $('#modalUsuario').on('shown.bs.modal', function() {
        setTimeout(function() { $('#usuario').trigger('focus'); }, 150);
    });

    // Chevron del select: arriba mientras el dropdown está abierto, abajo al cerrar
    $(document)
        .on('mousedown', '.form-select', function() { $(this).addClass('select-open'); })
        .on('keydown', '.form-select', function(e) {
            if (/^(Enter|Space|ArrowDown|ArrowUp|PageDown|PageUp|Home|End)$/.test(e.key)) $(this).addClass('select-open');
        })
        .on('change blur', '.form-select', function() { $(this).removeClass('select-open'); });
});

function abrirEditorFotoUsuario() {
    const imagePreview = document.getElementById('imagePreviewUsuario');
    const imageUpload = document.getElementById('imageUploadUsuario');

    if (!imageUpload) return;

    if (imagePreview && imagePreview.style.display === 'block' && imagePreview.src && imagePreview.src !== '' && imagePreview.src !== window.location.href) {
        fetch(imagePreview.src, { method: 'HEAD' })
            .then(response => {
                if (response.ok) {
                    fetch(imagePreview.src)
                        .then(res => res.blob())
                        .then(blob => {
                            const file = new File([blob], "foto_actual.jpg", { type: "image/jpeg" });
                            const dataTransfer = new DataTransfer();
                            dataTransfer.items.add(file);
                            imageUpload.files = dataTransfer.files;
                            cargarImagenUsuario(imageUpload);
                        })
                        .catch(() => {
                            Swal.fire({
                                title: '<i class="fas fa-exclamation-triangle text-warning me-2"></i> Foto no disponible',
                                text: 'La foto actual no se puede editar. Puede subir una nueva.',
                                icon: 'warning',
                                confirmButtonText: '<i class="fas fa-upload me-2"></i> Subir Nueva',
                                background: '#1a1a2e',
                                color: '#ffffff'
                            }).then(() => {
                                imageUpload.click();
                            });
                        });
                } else {
                    Swal.fire({
                        title: '<i class="fas fa-info-circle text-info me-2"></i> Sin foto',
                        html: 'No hay foto registrada o ha sido eliminada.<br>Puede subir una nueva.',
                        icon: 'info',
                        confirmButtonText: '<i class="fas fa-upload me-2"></i> Subir foto',
                        background: '#1a1a2e',
                        color: '#ffffff'
                    }).then(() => {
                        imageUpload.click();
                    });
                }
            })
            .catch(() => {
                imageUpload.click();
            });
    } else {
        imageUpload.click();
    }
}

function cargarImagenUsuario(input) {
    const file = input.files && input.files[0];
    if (!file) return;
    if (!file.type.match(/^image\/(jpeg|png)$/)) {
        Swal.fire({ icon: 'error', title: '<i class="fas fa-image me-2"></i> Error', text: 'Solo se permiten imágenes JPG o PNG', background: 'var(--panel)', color: 'var(--txt)' });
        input.value = '';
        return;
    }
    if (file.size > 5 * 1024 * 1024) {
        Swal.fire({ icon: 'error', title: '<i class="fas fa-image me-2"></i> Error', text: 'La imagen no debe superar 5 MB', background: 'var(--panel)', color: 'var(--txt)' });
        input.value = '';
        return;
    }
    const reader = new FileReader();
    reader.onload = function(e) {
        const imageToCrop = document.getElementById('imageToCropUsuario');
        imageToCrop.src = e.target.result;
        imageToCrop.onload = function() {
            previewCanvasUsuario = document.getElementById('previewCanvasUsuario');
            previewCtxUsuario = previewCanvasUsuario.getContext('2d');
            previewCtxUsuario.fillStyle = '#2d2d2d';
            previewCtxUsuario.fillRect(0, 0, 150, 150);
            if (cropperUsuario) cropperUsuario.destroy();
            cropperUsuario = new Cropper(imageToCrop, { aspectRatio: 1, viewMode: 1, dragMode: 'move', autoCropArea: 1, cropBoxResizable: true, cropBoxMovable: true, guides: true, center: true, highlight: true, background: true, responsive: true, restore: true, zoomable: true, rotatable: true, scalable: true, wheelZoomRatio: 0.1, minContainerWidth: 500, minContainerHeight: 400, crop: function(event) { actualizarPreviewUsuario(); }, ready: function() { const containerData = cropperUsuario.getContainerData(); const cropBoxSize = Math.min(containerData.width, containerData.height)*0.8; cropperUsuario.setCropBoxData({ width: cropBoxSize, height: cropBoxSize, left: (containerData.width-cropBoxSize)/2, top: (containerData.height-cropBoxSize)/2 }); setTimeout(() => actualizarPreviewUsuario(), 100); } });
            new bootstrap.Modal(document.getElementById('cropModalUsuario')).show();
        };
    };
    reader.readAsDataURL(file);
}

function actualizarPreviewUsuario() {
    if (!cropperUsuario || !previewCtxUsuario) return;
    try {
        const canvas = cropperUsuario.getCroppedCanvas({ width: 150, height: 150 });
        if (canvas) previewCtxUsuario.drawImage(canvas, 0, 0, 150, 150);
    } catch (error) { console.error('Error actualizando preview:', error); }
}

function rotarImagenUsuario(deg) { if(cropperUsuario) cropperUsuario.rotate(deg); }

function resetearCropUsuario() { if(cropperUsuario) { cropperUsuario.reset(); setTimeout(() => actualizarPreviewUsuario(), 50); } }

function zoomImagenUsuario(factor) { if(cropperUsuario) cropperUsuario.zoom(factor); setTimeout(() => actualizarPreviewUsuario(), 50); }

function limpiarCropperUsuario() { if(cropperUsuario){ cropperUsuario.destroy(); cropperUsuario=null; } document.getElementById('imageUploadUsuario').value=''; }

function aplicarRecorteUsuario() {
    if(cropperUsuario) {
        const b64 = cropperUsuario.getCroppedCanvas({width:500,height:500}).toDataURL('image/jpeg',0.9);
        document.getElementById('imagen_recortada_usuario').value = b64;
        
        const imagePreview = document.getElementById('imagePreviewUsuario');
        const fotoPlaceholder = document.getElementById('fotoPlaceholderUsuario');
        const btnEliminarFoto = document.getElementById('btnEliminarFotoUsuario');
        
        if (imagePreview) {
            imagePreview.src = b64;
            imagePreview.style.display = 'block';
            imagePreview.style.objectFit = 'cover';
            imagePreview.style.borderRadius = '50%';
        }
        if (fotoPlaceholder) fotoPlaceholder.style.display = 'none';
        if (btnEliminarFoto) btnEliminarFoto.style.display = 'inline-flex';
        
        const headerImg = document.getElementById('headerAvatarImg');
        const headerIniciales = document.getElementById('headerAvatarIniciales');
        if (headerImg && headerIniciales) {
            headerImg.src = b64;
            headerImg.style.display = 'block';
            headerIniciales.style.display = 'none';
        }
        
        document.getElementById('eliminarFotoUsuarioInput').value = '0';
        
        bootstrap.Modal.getInstance(document.getElementById('cropModalUsuario')).hide();
        limpiarCropperUsuario();
    }
}

function eliminarFotoUsuario() {
    Swal.fire({
        title: '<i class="fas fa-trash-alt text-danger me-2"></i> Eliminar foto',
        text: '¿Seguro que desea eliminar la foto de este usuario?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        confirmButtonText: '<i class="fas fa-trash-alt me-2"></i> Eliminar',
        cancelButtonText: '<i class="fas fa-times me-2"></i> Cancelar',
        background: '#1a1a2e',
        color: '#fff'
    }).then((result) => {
        if (result.isConfirmed) {
            const imagePreview = document.getElementById('imagePreviewUsuario');
            const fotoPlaceholder = document.getElementById('fotoPlaceholderUsuario');
            const btnEliminarFoto = document.getElementById('btnEliminarFotoUsuario');
            const headerImg = document.getElementById('headerAvatarImg');
            const headerIniciales = document.getElementById('headerAvatarIniciales');
            
            if (imagePreview) { imagePreview.style.display = 'none'; imagePreview.src = ''; }
            if (fotoPlaceholder) fotoPlaceholder.style.display = 'flex';
            if (btnEliminarFoto) btnEliminarFoto.style.display = 'none';
            if (headerImg && headerIniciales) { headerImg.style.display = 'none'; headerImg.src = ''; headerIniciales.style.display = 'flex'; }
            
            document.getElementById('eliminarFotoUsuarioInput').value = '1';
            document.getElementById('imagen_recortada_usuario').value = '';
        }
    });
}

function limpiarFormularioUsuario() {
    document.getElementById('formUsuario').reset();
    document.getElementById('usuarioAction').value = 'crear';
    document.getElementById('usuarioId').value = '';
    document.getElementById('imagen_recortada_usuario').value = '';
    document.getElementById('eliminarFotoUsuarioInput').value = '0';
    
    $('#usuarioFeedback, #nombreFeedback, #apellido1Feedback, #apellido2Feedback, #ciFeedbackUsuario, #emailFeedback, #telefonoFeedback').html('').hide();
    
    const title = document.getElementById('modalUsuarioTitle');
    const subtitle = document.getElementById('modalUsuarioSubtitle');
    const badge = document.getElementById('modalModeBadge');
    const status = document.getElementById('formUsuarioStatus');
    const statusText = document.getElementById('formUsuarioStatusText');
    const btnText = document.getElementById('btnGuardarUsuarioText');
    const passRequired = document.getElementById('passRequired');
    
    if (title) title.innerHTML = '<i class="fas fa-user-plus me-2"></i> Nuevo Usuario';
    if (subtitle) { subtitle.textContent = 'Registre un nuevo usuario del sistema'; subtitle.classList.remove('nombre-completo'); }
    if (badge) { badge.className = 'mode-badge create'; badge.innerHTML = '<i class="fas fa-plus-circle"></i> Crear'; }
    if (status) { status.className = 'form-usuario-status create'; status.querySelector('i').className = 'fas fa-user-plus'; }
    if (statusText) statusText.textContent = 'Creando un nuevo usuario para el sistema';
    if (btnText) btnText.textContent = 'Guardar Usuario';
    if (passRequired) passRequired.style.display = '';
    
    const passHelp = document.getElementById('passHelp');
    if (passHelp) { passHelp.textContent = 'Obligatorio para nuevos usuarios'; passHelp.style.display = 'block'; }
    const rpFuerzaRequisitos = document.getElementById('rpFuerzaRequisitos');
    if (rpFuerzaRequisitos) rpFuerzaRequisitos.textContent = 'Obligatorio';
    const pass = document.getElementById('password');
    if (pass) { pass.value = ''; pass.type = 'password'; }
    const confirmPass = document.getElementById('confirm_password');
    if (confirmPass) { confirmPass.value = ''; confirmPass.type = 'password'; }
    const confirmPassField = document.getElementById('confirmPasswordField');
    if (confirmPassField) confirmPassField.style.display = '';
    const confirmPassFeedback = document.getElementById('confirmPasswordFeedback');
    if (confirmPassFeedback) confirmPassFeedback.style.display = 'none';
    const toggleBtn = document.getElementById('togglePasswordBtn');
    if (toggleBtn) toggleBtn.innerHTML = '<i class="fas fa-eye"></i>';
    const toggleConfirmBtn = document.getElementById('togglePasswordConfirmBtn');
    if (toggleConfirmBtn) toggleConfirmBtn.innerHTML = '<i class="fas fa-eye"></i>';
    
    const headerImg = document.getElementById('headerAvatarImg');
    const headerIniciales = document.getElementById('headerAvatarIniciales');
    if (headerImg && headerIniciales) { headerImg.style.display = 'none'; headerImg.src = ''; headerIniciales.style.display = 'flex'; headerIniciales.textContent = '+'; }
    
    const imagePreview = document.getElementById('imagePreviewUsuario');
    const fotoPlaceholder = document.getElementById('fotoPlaceholderUsuario');
    const btnEliminarFoto = document.getElementById('btnEliminarFotoUsuario');
    if (imagePreview) { imagePreview.style.display = 'none'; imagePreview.src = ''; }
    if (fotoPlaceholder) fotoPlaceholder.style.display = 'flex';
    if (btnEliminarFoto) btnEliminarFoto.style.display = 'none';
    
    document.getElementById('rol_id').value = '';
    document.getElementById('rol_id').disabled = false;
    document.getElementById('activo_usuario').checked = true;
    document.getElementById('activo_usuario').disabled = false;
    document.getElementById('activo_usuario').removeAttribute('title');
    const estadoLabel = document.getElementById('estadoUsuarioLabel');
    if (estadoLabel) estadoLabel.textContent = 'Usuario Activo';
}

function editarUsuario(id) {
    Swal.fire({ title: '<i class="fas fa-spinner fa-spin me-2"></i> Cargando...', allowOutsideClick: false, didOpen: () => Swal.showLoading(), background: 'var(--panel)', color: 'var(--txt)' });
    fetch('../ajax/get_usuario.php?id=' + id)
    .then(response => response.json())
    .then(data => {
        Swal.close();
        if (!data.success) {
            Swal.fire({ icon: 'error', title: '<i class="fas fa-exclamation-circle me-2"></i> Error', text: data.message || 'No se pudo cargar el usuario', background: 'var(--panel)', color: 'var(--txt)' });
            return;
        }
        const u = data.usuario;
        
        document.getElementById('formUsuario').reset();
        document.getElementById('usuarioAction').value = 'editar';
        document.getElementById('usuarioId').value = u.id;
        document.getElementById('imagen_recortada_usuario').value = '';
        document.getElementById('eliminarFotoUsuarioInput').value = '0';
        
        document.getElementById('usuario').value = u.usuario || '';
        document.getElementById('password').value = '';
        document.getElementById('confirm_password').value = '';
        const confirmPassFeedbackEdit = document.getElementById('confirmPasswordFeedback');
        if (confirmPassFeedbackEdit) confirmPassFeedbackEdit.style.display = 'none';
        const confirmPassFieldEdit = document.getElementById('confirmPasswordField');
        if (confirmPassFieldEdit) confirmPassFieldEdit.style.display = 'none';
        document.getElementById('nombre').value = u.nombre || '';
        
        const apellidos = (u.apellidos || '').split(' ');
        document.getElementById('primer_apellido').value = apellidos[0] || '';
        document.getElementById('segundo_apellido').value = apellidos.slice(1).join(' ') || '';
        
        document.getElementById('no_ci').value = u.no_ci || '';
        document.getElementById('email').value = u.email || '';
        document.getElementById('telefono_contacto').value = u.telefono_contacto || '';
        document.getElementById('direccion_particular').value = u.direccion_particular || '';
        document.getElementById('rol_id').value = u.rol_id || '';
        document.getElementById('activo_usuario').checked = u.activo == 1;

        // El propio usuario logueado no puede desactivarse a sí mismo, aunque sea admin
        const activoChkUsuario = document.getElementById('activo_usuario');
        const esPropioUsuario = u.id == usuarioActualId;
        activoChkUsuario.disabled = esPropioUsuario;
        if (esPropioUsuario) {
            activoChkUsuario.setAttribute('title', 'No puede desactivar su propia cuenta');
        } else {
            activoChkUsuario.removeAttribute('title');
        }
        
        $('#usuarioFeedback, #nombreFeedback, #apellido1Feedback, #apellido2Feedback, #ciFeedbackUsuario, #emailFeedback, #telefonoFeedback, #passHelp').html('').hide();
        
        const title = document.getElementById('modalUsuarioTitle');
        const subtitle = document.getElementById('modalUsuarioSubtitle');
        const badge = document.getElementById('modalModeBadge');
        const status = document.getElementById('formUsuarioStatus');
        const statusText = document.getElementById('formUsuarioStatusText');
        const btnText = document.getElementById('btnGuardarUsuarioText');
        const passRequired = document.getElementById('passRequired');
        
        const nombreCompleto = (u.nombre || '') + ' ' + (u.apellidos || '');
        if (title) title.innerHTML = '<i class="fas fa-user-edit me-2"></i> Editar Usuario';
        if (subtitle) { subtitle.textContent = nombreCompleto; subtitle.classList.add('nombre-completo'); }
        if (badge) { badge.className = 'mode-badge edit'; badge.innerHTML = '<i class="fas fa-edit"></i> Editar'; }
        if (status) { status.className = 'form-usuario-status edit'; status.querySelector('i').className = 'fas fa-user-edit'; }
        if (statusText) statusText.textContent = 'Editando el usuario ' + (u.usuario || '');
        if (btnText) btnText.textContent = 'Guardar Cambios';
        if (passRequired) passRequired.style.display = 'none';
        
        const passHelp = document.getElementById('passHelp');
        if (passHelp) { passHelp.textContent = 'Dejar en blanco para mantener la actual'; passHelp.style.display = 'block'; }
        const rpFuerzaRequisitos = document.getElementById('rpFuerzaRequisitos');
        if (rpFuerzaRequisitos) rpFuerzaRequisitos.textContent = 'Mín. 6 caracteres';
        const toggleBtn = document.getElementById('togglePasswordBtn');
        if (toggleBtn) toggleBtn.innerHTML = '<i class="fas fa-eye"></i>';
        const pass = document.getElementById('password');
        if (pass) pass.type = 'password';
        
        const headerImg = document.getElementById('headerAvatarImg');
        const headerIniciales = document.getElementById('headerAvatarIniciales');
        const imagePreview = document.getElementById('imagePreviewUsuario');
        const fotoPlaceholder = document.getElementById('fotoPlaceholderUsuario');
        const btnEliminarFoto = document.getElementById('btnEliminarFotoUsuario');
        
        let foto_url = u.foto || '';
        let foto_existe = false;
        if (foto_url) {
            if (strpos_eq(foto_url, 'assets/')) foto_url = '../' + foto_url;
            foto_existe = true;
        }
        
        if (foto_existe && foto_url) {
            if (headerImg && headerIniciales) { headerImg.src = foto_url; headerImg.style.display = 'block'; headerIniciales.style.display = 'none'; }
            if (imagePreview) { imagePreview.src = foto_url; imagePreview.style.display = 'block'; imagePreview.style.objectFit = 'cover'; imagePreview.style.borderRadius = '50%'; }
            if (fotoPlaceholder) fotoPlaceholder.style.display = 'none';
            if (btnEliminarFoto) btnEliminarFoto.style.display = 'inline-flex';
        } else {
            const iniciales = ((u.nombre || '')[0] || '') + ((u.apellidos || '')[0] || '');
            if (headerImg && headerIniciales) { headerImg.style.display = 'none'; headerImg.src = ''; headerIniciales.style.display = 'flex'; headerIniciales.textContent = iniciales.toUpperCase(); }
            if (imagePreview) { imagePreview.style.display = 'none'; imagePreview.src = ''; }
            if (fotoPlaceholder) fotoPlaceholder.style.display = 'flex';
            if (btnEliminarFoto) btnEliminarFoto.style.display = 'none';
        }
        
        const estadoLabel = document.getElementById('estadoUsuarioLabel');
        if (estadoLabel) estadoLabel.textContent = u.activo == 1 ? 'Usuario Activo' : 'Usuario Inactivo';
        
        new bootstrap.Modal(document.getElementById('modalUsuario')).show();
    })
    .catch(() => {
        Swal.close();
        Swal.fire({ icon: 'error', title: '<i class="fas fa-wifi me-2"></i> Error', text: 'Error de conexión al cargar el usuario', background: 'var(--panel)', color: 'var(--txt)' });
    });
}

function strpos_eq(haystack, needle) { return haystack.indexOf(needle) === 0; }

function toggleEstadoUsuario(id, estadoActual, nombre) {
    const nuevoEstado = estadoActual ? 0 : 1;
    if (id === usuarioActualId && nuevoEstado === 0) {
        Swal.fire({
            icon: 'error',
            title: '<i class="fas fa-ban me-2" style="color: #dc3545;"></i> No puede desactivarse a sí mismo',
            text: 'Usted es el usuario que está logueado actualmente. Para desactivar su cuenta solicite a otro administrador.',
            confirmButtonText: '<i class="fas fa-check me-2"></i> Entendido',
            confirmButtonColor: '#dc3545',
            background: '#1a1a2e',
            color: '#fff'
        });
        return;
    }
    Swal.fire({
        title: (estadoActual ? '<i class="fas fa-user-slash me-2" style="color: #f59e0b;"></i> Desactivar usuario' : '<i class="fas fa-user-check me-2" style="color: 1;"></i> Activar usuario'),
        text: '¿Seguro que desea ' + (estadoActual ? 'desactivar' : 'activar') + ' a "' + nombre + '"?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: estadoActual ? '#f59e0b' : '#10b981',
        confirmButtonText: '<i class="fas fa-check me-2"></i> Sí, ' + (estadoActual ? 'desactivar' : 'activar'),
        cancelButtonText: '<i class="fas fa-times me-2"></i> Cancelar',
        background: '#1a1a2e',
        color: '#fff'
    }).then((result) => {
        if (result.isConfirmed) {
            const formData = new FormData();
            formData.append('id', id);
            formData.append('estado', nuevoEstado);
            fetch('../ajax/toggle_usuario.php', { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                Swal.fire({ icon: data.success ? 'success' : 'error', title: '<i class="fas fa-check-circle me-2"></i> ' + (data.success ? 'Completado' : 'Error'), text: data.message, timer: data.success ? 1500 : 0, showConfirmButton: !data.success, background: 'var(--panel)', color: 'var(--txt)' });
                if (data.success) setTimeout(() => location.reload(), 1500);
            })
            .catch(() => {
                Swal.fire({ icon: 'error', title: '<i class="fas fa-wifi me-2"></i> Error', text: 'Error de conexión', background: 'var(--panel)', color: 'var(--txt)' });
            });
        }
    });
}

var SIGESNOM_NOMBRE_EMPRESA = <?php echo json_encode($config_empresa['nombre_empresa'] ?? (defined('COMPANY_NAME') ? COMPANY_NAME : 'SiGesNom')); ?>;

function construirContenidoReset(nombre, usuario, password) {
    const d = new Date();
    const pad = (n) => (n < 10 ? '0' : '') + n;
    const dia  = pad(d.getDate());
    const mes  = pad(d.getMonth() + 1);
    const anio = String(d.getFullYear());
    const hh24 = d.getHours();
    const hh12 = hh24 % 12 || 12;
    const hh = pad(hh12);
    const mm = pad(d.getMinutes());
    const ss = pad(d.getSeconds());
    const ampm = hh24 >= 12 ? 'pm' : 'am';
    const marca = dia + mes + anio + '-' + hh + mm + ss + ampm;
    const fecha = dia + '/' + mes + '/' + anio + ' ' + hh + ':' + mm + ':' + ss + ' ' + ampm;
    const empresa = typeof SIGESNOM_NOMBRE_EMPRESA !== 'undefined' ? String(SIGESNOM_NOMBRE_EMPRESA) : '';
    const texto =
        'SISTEMA DE GESTION DE NOMINAS - SIGESNOM\r\n' +
        'EMPRESA: ' + empresa + '\r\n' +
        'CONTRASENA RESETEADA\r\n' +
        '\r\n' +
        '========================================================\r\n' +
        'Nombre: ' + nombre + '\r\n' +
        'Usuario: ' + usuario + '\r\n' +
        'Nueva contraseña: ' + password + '\r\n' +
        'Fecha de reseteo: ' + fecha + '\r\n' +
        '========================================================\r\n' +
        'Guarde este archivo en un lugar seguro.\r\n' +
        '\r\n' +
        'Equipo de SiGesNom®\r\n';
    return { texto: texto, marca: marca };
}

function descargarPasswordReset(nombre, usuario, password) {
    const r = construirContenidoReset(nombre, usuario, password);
    const sane = String(nombre).replace(/[<>:"/\\|?*\u0000-\u001F]/g, '').replace(/\s+/g, ' ').trim();
    const filename = 'Reset_contrasena_' + sane + '_' + r.marca + '.txt';
    const blob = new Blob([r.texto], { type: 'text/plain;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function imprimirPasswordReset(nombre, usuario, password) {
    const r = construirContenidoReset(nombre, usuario, password);
    const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const w = window.open('', '_blank', 'width=560,height=500,scrollbars=yes');
    if (!w) return;
    w.document.write(
        '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">' +
        '<title>Contraseña reseteada - SiGesNom</title>' +
        '<style>body{font-family:"Cascadia Code",Consolas,monospace;margin:2rem;color:#111;}pre{white-space:pre;font-family:inherit;font-size:.9rem;}</style>' +
        '</head><body onload="window.print()"><pre>' + esc(r.texto) + '</pre></body></html>'
    );
    w.document.close();
}

function resetPasswordUsuario(id, nombre) {
    Swal.fire({
        title: '<i class="fas fa-key text-primary me-2"></i> Resetear contraseña',
        html: '¿Seguro que desea resetear la contraseña de <strong>' + nombre + '</strong>?<br><small>Se generará una nueva contraseña aleatoria.</small>',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#3b82f6',
        confirmButtonText: '<i class="fas fa-key me-2"></i> Sí, resetear',
        cancelButtonText: '<i class="fas fa-times me-2"></i> Cancelar',
        background: '#1a1a2e',
        color: '#fff'
    }).then((result) => {
        if (!result.isConfirmed) return;
        const formData = new FormData();
        formData.append('id', id);
        fetch('../ajax/reset_password_usuario.php', { method: 'POST', body: formData })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                let htmlInfo = '';
                if (data.correo === 'enviado') {
                    htmlInfo = '<div style="margin-top:.6rem; padding:.5rem .75rem; background:rgba(16,185,129,.12); border:1px solid rgba(16,185,129,.3); border-radius:.4rem; font-size:.8rem; color:#34d399;"><i class="fas fa-envelope me-1"></i> ' + data.correo_texto + '</div>';
                } else if (data.correo === 'no_enviado') {
                    htmlInfo = '<div style="margin-top:.6rem; padding:.5rem .75rem; background:rgba(255,170,0,.1); border:1px solid rgba(255,170,0,.35); border-radius:.4rem; font-size:.75rem; color:#ffa500;"><i class="fas fa-exclamation-triangle me-1"></i> ' + data.correo_texto + '</div>';
                } else if (data.correo === 'sin_email') {
                    htmlInfo = '<div style="margin-top:.6rem; padding:.5rem .75rem; background:rgba(148,163,184,.1); border:1px solid rgba(148,163,184,.3); border-radius:.4rem; font-size:.75rem; color:#94a3b8;"><i class="fas fa-envelope-slash me-1"></i> ' + data.correo_texto + '</div>';
                }
                Swal.fire({
                    icon: 'success',
                    title: '<i class="fas fa-check-circle me-2"></i> Contraseña reseteada',
                    html: 'Nueva contraseña de <strong>' + nombre + '</strong>:<br><code style="font-size:1.2rem; background:rgba(255,255,255,.1); padding:.25rem .6rem; border-radius:.4rem; display:inline-block; margin-top:.5rem;">' + data.nueva_password + '</code><br><small style="display:block; margin-top:.5rem; color:#94a3b8;"><i class="fas fa-info-circle me-1"></i> Copie y guarde esta contraseña ahora.</small>' + htmlInfo,
                    showCancelButton: false,
                    showConfirmButton: true,
                    confirmButtonText: '<i class="fas fa-check me-2"></i> Entendido',
                    confirmButtonColor: '#10b981',
                    background: 'var(--panel)',
                    color: 'var(--txt)',
                    didRender: function () {
                        const actions = document.querySelector('.swal2-actions');
                        if (!actions) return;
                        const crearBoton = function (id, icono, texto, bg, borde, color) {
                            const b = document.createElement('button');
                            b.type = 'button';
                            b.id = id;
                            b.innerHTML = icono + ' ' + texto;
                            b.className = 'swal2-styled';
                            b.style.cssText = 'border:1px solid ' + borde + ';background-color:' + bg + ';color:' + color + ';font-weight:500;padding:.625em 1.1em;font-size:1.0625em;border-radius:.25em;';
                            const confirmBtn = actions.querySelector('.swal2-confirm');
                            if (confirmBtn) { actions.insertBefore(b, confirmBtn); } else { actions.appendChild(b); }
                            return b;
                        };
                        const btnExp = crearBoton('btnExportarReset', '<i class="fas fa-download"></i>', 'Exportar', 'rgba(245,158,11,.15)', 'rgba(245,158,11,.55)', '#fbbf24');
                        btnExp.addEventListener('click', function () {
                            descargarPasswordReset(data.nombre || nombre, data.usuario || '', data.nueva_password);
                        });
                        const btnImp = crearBoton('btnImprimirReset', '<i class="fas fa-print"></i>', 'Imprimir', 'rgba(96,165,250,.15)', 'rgba(96,165,250,.5)', '#60a5fa');
                        btnImp.addEventListener('click', function () {
                            imprimirPasswordReset(data.nombre || nombre, data.usuario || '', data.nueva_password);
                        });
                    }
                });
            } else {
                Swal.fire({ icon: 'error', title: '<i class="fas fa-check-circle me-2"></i> Error', text: data.message, confirmButtonText: '<i class="fas fa-check me-2"></i> Entendido', background: 'var(--panel)', color: 'var(--txt)' });
            }
        })
        .catch(() => {
            Swal.fire({ icon: 'error', title: '<i class="fas fa-wifi me-2"></i> Error', text: 'Error de conexión', background: 'var(--panel)', color: 'var(--txt)' });
        });
    });
}

function eliminarUsuario(id, nombre) {
    Swal.fire({
        title: '<i class="fas fa-trash-alt text-danger me-2"></i> Eliminar usuario',
        html: '¿Seguro que desea eliminar a <strong>' + nombre + '</strong>?<br><small>Esta acción no se puede deshacer.</small>',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        confirmButtonText: '<i class="fas fa-trash-alt me-2"></i> Sí, eliminar',
        cancelButtonText: '<i class="fas fa-times me-2"></i> Cancelar',
        background: '#1a1a2e',
        color: '#fff'
    }).then((result) => {
        if (result.isConfirmed) {
            const formData = new FormData();
            formData.append('id', id);
            fetch('../ajax/eliminar_usuario.php', { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                Swal.fire({ icon: data.success ? 'success' : 'error', title: '<i class="fas fa-check-circle me-2"></i> ' + (data.success ? 'Completado' : 'Error'), text: data.message, confirmButtonText: '<i class="fas fa-check me-2"></i> Entendido', showConfirmButton: !data.success, timer: data.success ? 1500 : 0, background: 'var(--panel)', color: 'var(--txt)' });
                if (data.success) setTimeout(() => location.reload(), 1500);
            })
            .catch(() => {
                Swal.fire({ icon: 'error', title: '<i class="fas fa-wifi me-2"></i> Error', text: 'Error de conexión', background: 'var(--panel)', color: 'var(--txt)' });
            });
        }
    });
}

function filtrarUsuarios() {
    const texto = (document.getElementById('searchUsuarioInput')?.value || '').toLowerCase().trim();
    const rol = document.getElementById('filterRolInput')?.value || '';
    const estado = document.getElementById('filterEstadoInput')?.value || '';
    
    const filas = document.querySelectorAll('#tablaUsuarios tbody tr');
    filas.forEach(fila => {
        const filaTexto = fila.textContent.toLowerCase();
        const filaRol = fila.getAttribute('data-rol') || '';
        const filaEstado = fila.getAttribute('data-estado') || '';
        
        let visible = true;
        if (texto && filaTexto.indexOf(texto) === -1) visible = false;
        if (rol && filaRol !== rol) visible = false;
        if (estado !== '' && filaEstado !== estado) visible = false;
        
        fila.style.display = visible ? '' : 'none';
    });
    
    actualizarEstadisticasUsuarios();
}

function actualizarEstadisticasUsuarios() {
    const filasVisibles = Array.from(document.querySelectorAll('#tablaUsuarios tbody tr')).filter(f => f.style.display !== 'none');
    const total = filasVisibles.length;
    const activos = filasVisibles.filter(f => f.getAttribute('data-estado') === '1').length;
    const roles = new Set(filasVisibles.map(f => f.getAttribute('data-rol') || '').filter(r => r !== ''));
    
    const totalEl = document.getElementById('totalUsuariosCount');
    const activosEl = document.getElementById('usuariosActivosCount');
    const rolesEl = document.getElementById('rolesCount');
    if (totalEl) totalEl.textContent = total;
    if (activosEl) activosEl.textContent = activos;
    if (rolesEl) rolesEl.textContent = roles.size;
    const inactivosEl = document.getElementById('usuariosInactivosCount');
    if (inactivosEl) inactivosEl.textContent = total - activos;
}

document.getElementById('formUsuario').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const action = document.getElementById('usuarioAction').value;
    const btnGuardar = document.getElementById('btnGuardarUsuario');
    const btnTexto = document.getElementById('btnGuardarUsuarioText');
    
    const okUsuario = validarUsuario(document.getElementById('usuario').value, '#usuarioFeedback');
    const okNombre = validarNombreCampo(document.getElementById('nombre').value, '#nombreFeedback');
    const okAp1 = validarNombreCampo(document.getElementById('primer_apellido').value, '#apellido1Feedback');
    const okAp2 = validarNombreCampo(document.getElementById('segundo_apellido').value, '#apellido2Feedback');
    const okCI = validarCI(document.getElementById('no_ci').value, '#ciFeedbackUsuario');
    const okEmail = validarEmail(document.getElementById('email').value, '#emailFeedback');
    const okTel = validarTelefono(document.getElementById('telefono_contacto').value, '#telefonoFeedback');
    
    let okPassword = true;
    const passwordVal = document.getElementById('password').value;
    if (action === 'crear') {
        if (!passwordVal) { $('#passHelp').html('<i class="fas fa-exclamation-circle text-danger me-1"></i> Obligatorio para nuevos usuarios').show(); okPassword = false; }
        else okPassword = validarPassword(passwordVal, '#passHelp');
    } else if (passwordVal) {
        okPassword = validarPassword(passwordVal, '#passHelp');
    }

    let okConfirmPass = true;
    const confirmPassVal = document.getElementById('confirm_password').value;
    if (action === 'crear') {
        if (!confirmPassVal) { $('#confirmPasswordFeedback').html('<i class="fas fa-exclamation-circle me-1"></i> Confirmación obligatoria').show(); okConfirmPass = false; }
        else if (confirmPassVal !== passwordVal) { $('#confirmPasswordFeedback').html('<i class="fas fa-exclamation-circle me-1"></i> Las contraseñas no coinciden').show(); okConfirmPass = false; }
        else { $('#confirmPasswordFeedback').html('').hide(); }
    }
    
    const rolVal = document.getElementById('rol_id').value;
    if (!rolVal) { Swal.fire({ icon: 'warning', title: '<i class="fas fa-exclamation-triangle me-2" style="color: #f59e0b;"></i> Seleccione un rol', text: 'Debe seleccionar el rol del usuario', confirmButtonText: '<i class="fas fa-check me-2"></i> Entendido', background: 'var(--panel)', color: 'var(--txt)' }); return; }
    
    if (!okUsuario || !okNombre || !okAp1 || !okAp2 || !okCI || !okEmail || !okTel || !okPassword || !okConfirmPass) {
        Swal.fire({ icon: 'error', title: '<i class="fas fa-exclamation-circle me-2"></i> Campos inválidos', text: 'Revise los campos marcados en rojo', background: 'var(--panel)', color: 'var(--txt)' });
        return;
    }
    
    btnGuardar.classList.add('btn-guardar-loading');
    btnGuardar.disabled = true;
    if (btnTexto) btnTexto.textContent = action === 'crear' ? 'Creando...' : 'Guardando...';
    
    Swal.fire({ title: '<i class="fas fa-spinner fa-spin me-2"></i> Guardando...', allowOutsideClick: false, didOpen: () => Swal.showLoading(), background: 'var(--panel)', color: 'var(--txt)' });
    const fdUsuario = new FormData(this);
    // Si el select/checkbox están deshabilitados (sin permiso o propio perfil) no viajan en FormData
    const rolSel = document.getElementById('rol_id');
    const actChk = document.getElementById('activo_usuario');
    if (rolSel.disabled) fdUsuario.append('rol_id', rolSel.value);
    if (actChk.disabled) fdUsuario.append('activo', actChk.checked ? '1' : '0');
    fetch('../ajax/guardar_usuario.php', { method: 'POST', body: fdUsuario })
    .then(response => response.json())
    .then(data => {
        if (data.success) { Swal.fire({ icon: 'success', title: '<i class="fas fa-check-circle me-2"></i> Completado', text: data.message, timer: 1500, showConfirmButton: false, background: 'var(--panel)', color: 'var(--txt)' }); setTimeout(() => location.reload(), 1500); }
        else {
            Swal.fire({ icon: 'error', title: '<i class="fas fa-exclamation-circle me-2"></i> Error', text: data.message, background: 'var(--panel)', color: 'var(--txt)' });
            btnGuardar.classList.remove('btn-guardar-loading');
            btnGuardar.disabled = false;
            if (btnTexto) btnTexto.textContent = action === 'crear' ? 'Guardar Usuario' : 'Guardar Cambios';
            $('#btnGuardarUsuario i').attr('class', 'fas fa-save me-1');
        }
    })
    .catch(() => {
        Swal.fire({ icon: 'error', title: '<i class="fas fa-wifi me-2"></i> Error', text: 'Error de conexión', background: 'var(--panel)', color: 'var(--txt)' });
        btnGuardar.classList.remove('btn-guardar-loading');
        btnGuardar.disabled = false;
        if (btnTexto) btnTexto.textContent = action === 'crear' ? 'Guardar Usuario' : 'Guardar Cambios';
        $('#btnGuardarUsuario i').attr('class', 'fas fa-save me-1');
    });
});

document.getElementById('searchUsuarioInput')?.addEventListener('input', filtrarUsuarios);
document.getElementById('filterRolInput')?.addEventListener('change', filtrarUsuarios);
document.getElementById('filterEstadoInput')?.addEventListener('change', filtrarUsuarios);

// ==========================================
// IMPRESIÓN Y EXPORTACIÓN DE USUARIOS
// ==========================================
var PRINT_TOOLBAR_USUARIOS = '<div id="auto-hide-toolbar" class="no-print" style="position:fixed;top:0;left:0;right:0;z-index:99999;background:linear-gradient(135deg,#1e3a8a,#2563eb);padding:0.625rem 1.25rem;display:flex;justify-content:center;align-items:center;gap:0.875rem;box-shadow:0 0.25rem 1rem rgba(0,0,0,0.35);font-family:Arial,sans-serif;border-bottom:0.1875rem solid #1e40af;"><span style="color:#e0e7ff;font-weight:bold;font-size:0.8125rem;letter-spacing:0.0312rem;">🖨️ VISTA PREVIA DE IMPRESIÓN</span><button onclick="window.print()" style="padding:0.5625rem 1.375rem;background:#22c55e;color:#fff;border:none;border-radius:0.375rem;font-size:0.8125rem;font-weight:bold;cursor:pointer;display:inline-flex;align-items:center;gap:0.375rem;box-shadow:0 0.125rem 0.375rem rgba(0,0,0,0.2);">🖨️ Imprimir</button><button onclick="window.close()" style="padding:0.5625rem 1.375rem;background:#ef4444;color:#fff;border:none;border-radius:0.375rem;font-size:0.8125rem;font-weight:bold;cursor:pointer;display:inline-flex;align-items:center;gap:0.375rem;box-shadow:0 0.125rem 0.375rem rgba(0,0,0,0.2);">✖ Cerrar</button></div>'
    + '<style>#auto-hide-toolbar{transition:transform 0.3s ease}#auto-hide-toolbar.hidden{transform:translateY(-100%)}</style>'
    + '<script>(function(){var tb=document.getElementById("auto-hide-toolbar");if(!tb)return;var lastY=window.scrollY||window.pageYOffset,ticking=false;function ch(){if(!ticking){window.requestAnimationFrame(function(){var curY=window.scrollY||document.documentElement.scrollTop||window.pageYOffset||0;if(curY>lastY&&curY>60)tb.classList.add("hidden");else tb.classList.remove("hidden");lastY=curY;ticking=false;});ticking=true;}}window.addEventListener("scroll",ch);document.addEventListener("scroll",ch);})();<\/script>';

var ESTILOS_REPORTE_USUARIOS = '.tabla-usuarios { width: 100%; border-collapse: collapse; margin-top: 0.75rem; }'
    + '.tabla-usuarios th, .tabla-usuarios td { border: 0.0625rem solid #333333; padding: 0.3125rem 0.4375rem; font-size: 8.5pt; text-align: left; vertical-align: middle; }'
    + '.tabla-usuarios th { background-color: #1e3a8a; color: #ffffff; text-transform: uppercase; font-size: 7.5pt; letter-spacing: 0.0312rem; }'
    + '.tabla-usuarios tbody tr:nth-child(even) { background-color: #f1f5f9; }'
    + '.seccion-titulo { font-size: 10pt; font-weight: bold; color: #1e3a8a; border-bottom: 0.0625rem solid #cbd5e1; margin: 0.875rem 0 0.5rem 0; padding-bottom: 0.1875rem; }';

function escapeHtmlExport(valor) {
    return String(valor === null || valor === undefined ? '' : valor)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function obtenerFechaHoraExport() {
    const d = new Date();
    return d.toLocaleDateString('es-ES') + ' ' + d.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
}

function nombreArchivoUsuarios(ext) {
    const d = new Date();
    const ts = d.getFullYear() + String(d.getMonth() + 1).padStart(2, '0') + String(d.getDate()).padStart(2, '0')
        + '_' + String(d.getHours()).padStart(2, '0') + String(d.getMinutes()).padStart(2, '0');
    return 'Reporte_Usuarios_' + ts + '.' + ext;
}

function descargarBlob(blob, nombre) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = nombre;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1500);
}

// Lee las columnas Usuario..Estado (omite Avatar y Acciones) respetando los filtros aplicados
function obtenerDatosUsuariosTabla() {
    const headers = [];
    document.querySelectorAll('#tablaUsuarios thead th').forEach((th, idx) => {
        if (idx >= 1 && idx <= 6) headers.push(th.textContent.trim());
    });
    const rows = [];
    document.querySelectorAll('#tablaUsuarios tbody tr').forEach(tr => {
        if (tr.style.display === 'none') return;
        const celdas = tr.querySelectorAll('td');
        if (celdas.length < 7) return;
        const fila = [];
        for (let i = 1; i <= 6; i++) fila.push((celdas[i].textContent || '').replace(/\s+/g, ' ').trim());
        rows.push(fila);
    });
    return { headers: headers, rows: rows };
}

function validarDatosExportacion(datos) {
    if (!datos.rows.length) {
        Swal.fire({ icon: 'warning', title: '<i class="fas fa-exclamation-triangle me-2" style="color: #f59e0b;"></i> Sin datos', text: 'No hay usuarios visibles para exportar.', background: 'var(--panel)', color: 'var(--txt)' });
        return false;
    }
    return true;
}

function construirEncabezadoReporteHtml(titulo) {
    return '<table style="width:100%;border:none;border-bottom:0.125rem solid #1e3a8a;padding-bottom:0.625rem;margin-bottom:0.625rem;">'
        + '<tr>'
        + '<td style="border:none;width:5rem;text-align:center;vertical-align:middle;">' + (logoBase64 ? '<img src="' + logoBase64 + '" alt="Logo" style="width:4.375rem;height:auto;">' : '') + '</td>'
        + '<td style="border:none;text-align:center;vertical-align:middle;">'
        + '<h2 style="margin:0;font-size:15pt;color:#1e3a8a;letter-spacing:0.0625rem;">' + escapeHtmlExport(titulo) + '</h2>'
        + '<div style="font-size:11pt;font-weight:bold;margin-top:0.1875rem;">' + escapeHtmlExport(nombreEmpresa) + '</div>'
        + '</td>'
        + '<td style="border:none;width:11.875rem;text-align:right;vertical-align:middle;font-size:8pt;color:#374151;">'
        + 'Fecha: ' + obtenerFechaHoraExport() + '<br>Generado por: ' + escapeHtmlExport(usuarioNombre)
        + '</td>'
        + '</tr>'
        + '</table>';
}

function construirResumenEstadisticoHtml(compacto) {
    const fs = compacto ? '8pt' : '9pt';
    let rolesHtml = '';
    statsRolesTodos.forEach(r => {
        rolesHtml += '<span style="display:inline-block;background:#eef2ff;border:0.0625rem solid #c7d2fe;border-radius:0.25rem;padding:0.125rem 0.5rem;margin:0.125rem 0.1875rem;font-size:' + fs + ';color:#1e3a8a;">' + escapeHtmlExport(r.descripcion) + ': <b>' + r.total + '</b></span>';
    });
    let edadesHtml = '';
    Object.keys(statsEdadRangos).forEach(r => {
        edadesHtml += '<span style="display:inline-block;background:#f0fdf4;border:0.0625rem solid #bbf7d0;border-radius:0.25rem;padding:0.125rem 0.5rem;margin:0.125rem 0.1875rem;font-size:' + fs + ';color:#166534;">' + escapeHtmlExport(r) + ' años: <b>' + statsEdadRangos[r] + '</b></span>';
    });
    if (statsSinEdad > 0) {
        edadesHtml += '<span style="display:inline-block;background:#fef2f2;border:0.0625rem solid #fecaca;border-radius:0.25rem;padding:0.125rem 0.5rem;margin:0.125rem 0.1875rem;font-size:' + fs + ';color:#991b1b;">Sin CI: <b>' + statsSinEdad + '</b></span>';
    }
    return '<table style="width:100%;border-collapse:separate;border-spacing:0.375rem;margin-bottom:0.5rem;">'
        + '<tr>'
        + '<td style="background:#eff6ff;border:0.0625rem solid #bfdbfe;border-radius:0.375rem;padding:0.5rem 0.875rem;text-align:center;width:33%;"><div style="font-size:8pt;color:#374151;text-transform:uppercase;">Total de Usuarios</div><div style="font-size:16pt;font-weight:bold;color:#1e3a8a;">' + statsTotal + '</div></td>'
        + '<td style="background:#f0fdf4;border:0.0625rem solid #bbf7d0;border-radius:0.375rem;padding:0.5rem 0.875rem;text-align:center;width:33%;"><div style="font-size:8pt;color:#374151;text-transform:uppercase;">Activos</div><div style="font-size:16pt;font-weight:bold;color:#166534;">' + statsActivos + '</div></td>'
        + '<td style="background:#fef2f2;border:0.0625rem solid #fecaca;border-radius:0.375rem;padding:0.5rem 0.875rem;text-align:center;width:33%;"><div style="font-size:8pt;color:#374151;text-transform:uppercase;">Inactivos</div><div style="font-size:16pt;font-weight:bold;color:#991b1b;">' + statsInactivos + '</div></td>'
        + '</tr>'
        + '</table>'
        + '<div style="margin-bottom:0.25rem;"><b>Distribución por Roles:</b></div><div style="margin-bottom:0.5rem;">' + (rolesHtml || '-') + '</div>'
        + '<div style="margin-bottom:0.25rem;"><b>Rangos de Edad:</b></div><div>' + (edadesHtml || '-') + '</div>';
}

function construirTablaUsuariosHtml() {
    const datos = obtenerDatosUsuariosTabla();
    let html = '<table class="tabla-usuarios"><thead><tr>';
    datos.headers.forEach(h => { html += '<th>' + escapeHtmlExport(h) + '</th>'; });
    html += '</tr></thead><tbody>';
    datos.rows.forEach(fila => {
        html += '<tr>';
        fila.forEach(c => { html += '<td>' + escapeHtmlExport(c) + '</td>'; });
        html += '</tr>';
    });
    html += '</tbody></table>';
    return html;
}

function construirFirmasHtml() {
    return '<table style="width:100%;border:none;margin-top:3.125rem;">'
        + '<tr>'
        + '<td style="border:none;width:33%;text-align:center;vertical-align:bottom;padding-top:2.1875rem;"><div style="border-top:0.0625rem solid #000000;width:85%;margin:0 auto 0.375rem auto;"></div><b>Elaborado por:</b><br>' + escapeHtmlExport(usuarioNombre) + '</td>'
        + '<td style="border:none;width:33%;text-align:center;vertical-align:bottom;padding-top:2.1875rem;"><div style="border-top:0.0625rem solid #000000;width:85%;margin:0 auto 0.375rem auto;"></div><b>Revisado por:</b><br>' + escapeHtmlExport(jefeProyecto) + '</td>'
        + '<td style="border:none;width:33%;text-align:center;vertical-align:bottom;padding-top:2.1875rem;"><div style="border-top:0.0625rem solid #000000;width:85%;margin:0 auto 0.375rem auto;"></div><b>Aprobado por:</b><br>' + escapeHtmlExport(especialistaGestion) + '</td>'
        + '</tr>'
        + '</table>';
}

function imprimirUsuarios() {
    const datos = obtenerDatosUsuariosTabla();
    if (!validarDatosExportacion(datos)) return;
    const html = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Reporte de Usuarios - ' + escapeHtmlExport(nombreEmpresa) + '</title><style>'
        + '* { margin:0; padding:0; box-sizing: border-box; }'
        + 'body { font-family: Arial, Helvetica, sans-serif; color: #000000; background: #ffffff; padding:4.375rem 1.875rem 1.875rem 1.875rem; font-size:9pt; }'
        + '@page { margin:10mm; }'
        + '@media print { .no-print { display: none !important; } body { padding-top:0.9375rem; } }'
        + ESTILOS_REPORTE_USUARIOS
        + '</style></head><body>'
        + PRINT_TOOLBAR_USUARIOS
        + construirEncabezadoReporteHtml('REPORTE DE USUARIOS')
        + '<div class="seccion-titulo">Resumen Estadístico</div>'
        + construirResumenEstadisticoHtml(true)
        + '<div class="seccion-titulo">Listado de Usuarios (' + datos.rows.length + ')</div>'
        + construirTablaUsuariosHtml()
        + construirFirmasHtml()
        + '</body></html>';
    const win = window.open('', '_blank', 'width=1150,height=850');
    if (!win) {
        Swal.fire({ icon: 'error', title: '<i class="fas fa-window-restore me-2"></i> Ventana bloqueada', text: 'El navegador bloqueó la ventana emergente. Permita las ventanas emergentes para imprimir.', background: 'var(--panel)', color: 'var(--txt)' });
        return;
    }
    win.document.open();
    win.document.write(html);
    win.document.close();
    win.focus();
}

function exportarUsuariosPDF() {
    if (typeof window.jspdf === 'undefined') {
        Swal.fire({ icon: 'error', title: '<i class="fas fa-file-pdf me-2" style="color: #dc3545;"></i> Error', text: 'La librería de PDF no cargó correctamente.', background: 'var(--panel)', color: 'var(--txt)' });
        return;
    }
    const datos = obtenerDatosUsuariosTabla();
    if (!validarDatosExportacion(datos)) return;
    Swal.fire({ title: '<i class="fas fa-spinner fa-spin me-2"></i> Generando PDF...', allowOutsideClick: false, didOpen: () => Swal.showLoading(), background: 'var(--panel)', color: 'var(--txt)' });
    try {
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF({ orientation: 'portrait', unit: 'pt', format: 'a4' });
        const anchoPagina = doc.internal.pageSize.getWidth();

        if (logoBase64) { try { doc.addImage(logoBase64, 'PNG', 40, 28, 55, 55); } catch (errLogo) {} }
        doc.setFont('helvetica', 'bold'); doc.setFontSize(15);
        doc.text('REPORTE DE USUARIOS', anchoPagina / 2, 45, { align: 'center' });
        doc.setFontSize(11);
        doc.text(nombreEmpresa, anchoPagina / 2, 62, { align: 'center' });
        doc.setFont('helvetica', 'normal'); doc.setFontSize(8);
        doc.text('Generado por: ' + usuarioNombre + '    |    Fecha: ' + obtenerFechaHoraExport(), anchoPagina / 2, 76, { align: 'center' });

        doc.autoTable({
            startY: 90,
            head: [['Total de Usuarios', 'Activos', 'Inactivos']],
            body: [[String(statsTotal), String(statsActivos), String(statsInactivos)]],
            theme: 'grid',
            headStyles: { fillColor: [30, 58, 138], textColor: 255, halign: 'center', fontSize: 8 },
            bodyStyles: { halign: 'center', fontSize: 10, fontStyle: 'bold' },
            margin: { left: 40, right: 40 },
            tableWidth: anchoPagina - 80
        });

        const rolesBody = statsRolesTodos.map(r => [r.descripcion, String(r.total)]);
        doc.autoTable({
            startY: doc.lastAutoTable.finalY + 10,
            head: [['Distribución por Roles', 'Cantidad']],
            body: rolesBody.length ? rolesBody : [['Sin roles registrados', '0']],
            theme: 'grid',
            headStyles: { fillColor: [76, 29, 149], textColor: 255, halign: 'left', fontSize: 8 },
            bodyStyles: { fontSize: 8 },
            columnStyles: { 1: { halign: 'center', cellWidth: 90 } },
            margin: { left: 40, right: 40 },
            tableWidth: anchoPagina - 80
        });

        const edadesBody = Object.keys(statsEdadRangos).map(r => [r + ' años', String(statsEdadRangos[r])]);
        if (statsSinEdad > 0) edadesBody.push(['Sin CI válido', String(statsSinEdad)]);
        doc.autoTable({
            startY: doc.lastAutoTable.finalY + 10,
            head: [['Rangos de Edad', 'Cantidad']],
            body: edadesBody.length ? edadesBody : [['Sin datos de edad', '0']],
            theme: 'grid',
            headStyles: { fillColor: [21, 128, 61], textColor: 255, halign: 'left', fontSize: 8 },
            bodyStyles: { fontSize: 8 },
            columnStyles: { 1: { halign: 'center', cellWidth: 90 } },
            margin: { left: 40, right: 40 },
            tableWidth: anchoPagina - 80
        });

        doc.autoTable({
            startY: doc.lastAutoTable.finalY + 12,
            head: [datos.headers],
            body: datos.rows,
            theme: 'striped',
            headStyles: { fillColor: [30, 58, 138], textColor: 255, fontSize: 7.5 },
            styles: { fontSize: 7.5, cellPadding: 3, overflow: 'linebreak' },
            alternateRowStyles: { fillColor: [241, 245, 249] },
            margin: { left: 40, right: 40 }
        });

        let yFirma = doc.lastAutoTable.finalY + 45;
        if (yFirma > doc.internal.pageSize.getHeight() - 70) { doc.addPage(); yFirma = 70; }
        const firmas = [
            ['Elaborado por:', usuarioNombre],
            ['Revisado por:', jefeProyecto],
            ['Aprobado por:', especialistaGestion]
        ];
        const zonaAncho = (anchoPagina - 80) / 3;
        doc.setFontSize(8);
        firmas.forEach((f, i) => {
            const centro = 40 + zonaAncho * i + zonaAncho / 2;
            doc.setLineWidth(0.7);
            doc.line(centro - zonaAncho * 0.38, yFirma, centro + zonaAncho * 0.38, yFirma);
            doc.setFont('helvetica', 'bold');
            doc.text(f[0], centro, yFirma + 12, { align: 'center' });
            doc.setFont('helvetica', 'normal');
            doc.text(f[1], centro, yFirma + 24, { align: 'center' });
        });

        doc.save(nombreArchivoUsuarios('pdf'));
        Swal.close();
    } catch (err) {
        Swal.close();
        Swal.fire({ icon: 'error', title: '<i class="fas fa-exclamation-circle me-2"></i> Error', text: 'No se pudo generar el PDF: ' + err.message, background: 'var(--panel)', color: 'var(--txt)' });
    }
}

function exportarUsuariosExcel() {
    if (typeof XLSX === 'undefined') {
        Swal.fire({ icon: 'error', title: '<i class="fas fa-file-excel me-2" style="color: #21a366;"></i> Error', text: 'La librería de Excel no cargó correctamente.', background: 'var(--panel)', color: 'var(--txt)' });
        return;
    }
    const datos = obtenerDatosUsuariosTabla();
    if (!validarDatosExportacion(datos)) return;

    const wb = XLSX.utils.book_new();

    const wsUsuarios = XLSX.utils.aoa_to_sheet([
        [nombreEmpresa],
        ['REPORTE DE USUARIOS'],
        ['Generado por: ' + usuarioNombre, '', 'Fecha: ' + obtenerFechaHoraExport()],
        [],
        datos.headers,
        ...datos.rows
    ]);
    wsUsuarios['!cols'] = [{ wch: 18 }, { wch: 32 }, { wch: 14 }, { wch: 26 }, { wch: 34 }, { wch: 12 }];
    XLSX.utils.book_append_sheet(wb, wsUsuarios, 'Usuarios');

    const wsStatsData = [
        ['ESTADÍSTICAS DE USUARIOS'],
        [],
        ['Indicador', 'Valor'],
        ['Total de usuarios', statsTotal],
        ['Usuarios activos', statsActivos],
        ['Usuarios inactivos', statsInactivos],
        [],
        ['Distribución por Roles', 'Cantidad']
    ];
    statsRolesTodos.forEach(r => wsStatsData.push([r.descripcion, r.total]));
    wsStatsData.push([]);
    wsStatsData.push(['Rangos de Edad', 'Cantidad']);
    Object.keys(statsEdadRangos).forEach(r => wsStatsData.push([r + ' años', statsEdadRangos[r]]));
    if (statsSinEdad > 0) wsStatsData.push(['Sin CI válido', statsSinEdad]);
    const wsStats = XLSX.utils.aoa_to_sheet(wsStatsData);
    wsStats['!cols'] = [{ wch: 32 }, { wch: 12 }];
    XLSX.utils.book_append_sheet(wb, wsStats, 'Estadísticas');

    XLSX.writeFile(wb, nombreArchivoUsuarios('xlsx'));
}

function exportarUsuariosWord() {
    const datos = obtenerDatosUsuariosTabla();
    if (!validarDatosExportacion(datos)) return;
    const html = '<!DOCTYPE html><html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" lang="es"><head><meta charset="UTF-8"><title>Reporte de Usuarios</title>'
        + '<!--[if gte mso 9]><xml><w:WordDocument><w:View>Print</w:View></w:WordDocument></xml><![endif]-->'
        + '<style>@page { size: A4 portrait; margin:2cm; } body { font-family: Arial, Helvetica, sans-serif; font-size:9pt; color: #000000; background: #ffffff; }'
        + ESTILOS_REPORTE_USUARIOS
        + '</style></head><body>'
        + construirEncabezadoReporteHtml('REPORTE DE USUARIOS')
        + '<div class="seccion-titulo">Resumen Estadístico</div>'
        + construirResumenEstadisticoHtml(false)
        + '<div class="seccion-titulo">Listado de Usuarios (' + datos.rows.length + ')</div>'
        + construirTablaUsuariosHtml()
        + construirFirmasHtml()
        + '</body></html>';
    const blob = new Blob(['\ufeff' + html], { type: 'application/msword;charset=utf-8' });
    if (typeof saveAs === 'function') saveAs(blob, nombreArchivoUsuarios('doc'));
    else descargarBlob(blob, nombreArchivoUsuarios('doc'));
}

function exportarUsuariosCSV() {
    const datos = obtenerDatosUsuariosTabla();
    if (!validarDatosExportacion(datos)) return;
    const escaparCsv = v => {
        const s = String(v === null || v === undefined ? '' : v);
        return /[;"\n\r]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
    };
    const csv = [datos.headers, ...datos.rows].map(f => f.map(escaparCsv).join(';')).join('\r\n');
    descargarBlob(new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' }), nombreArchivoUsuarios('csv'));
}

function exportarUsuariosTXT() {
    const datos = obtenerDatosUsuariosTabla();
    if (!validarDatosExportacion(datos)) return;
    const lineas = [];
    lineas.push('='.repeat(100));
    lineas.push('REPORTE DE USUARIOS - ' + nombreEmpresa.toUpperCase());
    lineas.push('Generado por: ' + usuarioNombre);
    lineas.push('Fecha: ' + obtenerFechaHoraExport());
    lineas.push('');
    lineas.push('RESUMEN ESTADISTICO');
    lineas.push('-'.repeat(100));
    lineas.push('Total de usuarios: ' + statsTotal + '   |   Activos: ' + statsActivos + '   |   Inactivos: ' + statsInactivos);
    lineas.push('Roles: ' + (statsRolesTodos.map(r => r.descripcion + ' (' + r.total + ')').join(', ') || '-'));
    lineas.push('Rangos de edad: ' + (Object.keys(statsEdadRangos).map(r => r + ' (' + statsEdadRangos[r] + ')').join(', ') || '-'));
    if (statsSinEdad > 0) lineas.push('Sin CI valido: ' + statsSinEdad);
    lineas.push('');
    lineas.push('LISTADO DE USUARIOS (' + datos.rows.length + ')');
    lineas.push('-'.repeat(100));
    const anchos = datos.headers.map((h, i) => Math.max(h.length, ...datos.rows.map(r => (r[i] || '').length)));
    const fmtFila = fila => fila.map((c, i) => String(c === null || c === undefined ? '' : c).padEnd(anchos[i])).join('  ');
    lineas.push(fmtFila(datos.headers));
    lineas.push('-'.repeat(100));
    datos.rows.forEach(r => lineas.push(fmtFila(r)));
    lineas.push('-'.repeat(100));
    lineas.push('Total de registros: ' + datos.rows.length);
    lineas.push('='.repeat(100));
    descargarBlob(new Blob(['\ufeff' + lineas.join('\r\n')], { type: 'text/plain;charset=utf-8' }), nombreArchivoUsuarios('txt'));
}

// Abrir el modal de edición directamente si se recibe ?editar=ID
const editarUsuarioId = <?php echo $editar_usuario_id; ?>;
if (editarUsuarioId > 0) {
    $(function() {
        setTimeout(() => editarUsuario(editarUsuarioId), 300);
    });
}
</script>

<!-- Botones flotantes de navegación rápida -->
<style>
.scroll-quick-btns { position: fixed; right:1.25rem; bottom:1.25rem; display: flex; flex-direction: column; gap:0.625rem; z-index: 950; }
.scroll-quick-btn {
    width:2.75rem; height:2.75rem; border-radius: 0.75rem; border: 0.0625rem solid rgba(148, 163, 184, .35);
    background: linear-gradient(135deg, #2563eb, #7c3aed); color: #fff; font-size:1rem;
    display: flex; align-items: center; justify-content: center; cursor: pointer;
    box-shadow: 0 0.625rem 1.875rem rgba(0, 0, 0, .5); transition: all .2s;
}
.scroll-quick-btn:hover { transform: translateY(-0.125rem); filter: brightness(1.15); }
.scroll-quick-btn.hidden { opacity: 0; pointer-events: none; transform: translateY(0.5rem); }
@media print { .scroll-quick-btns { display: none !important; } }
</style>
<div class="scroll-quick-btns">
    <button type="button" class="scroll-quick-btn" id="btnScrollTop" title="Ir al principio" data-tooltip="Ir al principio" data-tooltip-theme="primary">
        <i class="fas fa-arrow-up"></i>
    </button>
    <button type="button" class="scroll-quick-btn" id="btnScrollBottom" title="Ir al final" data-tooltip="Ir al final" data-tooltip-theme="primary">
        <i class="fas fa-arrow-down"></i>
    </button>
</div>
<script>
(function () {
    var btnTop = document.getElementById('btnScrollTop');
    var btnBottom = document.getElementById('btnScrollBottom');
    if (!btnTop || !btnBottom) return;
    function actualizarVisibilidad() {
        var maxScroll = document.documentElement.scrollHeight - window.innerHeight;
        var y = window.scrollY || document.documentElement.scrollTop;
        btnTop.classList.toggle('hidden', y < 150);
        btnBottom.classList.toggle('hidden', maxScroll <= 150 || y > maxScroll - 150);
    }
    btnTop.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
    btnBottom.addEventListener('click', function () { window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'smooth' }); });
    window.addEventListener('scroll', actualizarVisibilidad);
    actualizarVisibilidad();
})();
</script>

</body>
</html>
