<?php
// config/database.php - Configuración central del sistema y conexión PDO.
// Las credenciales de conexión (host, nombre BD, usuario y contraseña) se
// leen desde config.php, que es el único lugar donde se definen.

// Si no existe config.php, mostrar el aviso de configuración no encontrada
// y redirigir al instalador (sin lanzar error fatal).
if (!file_exists(__DIR__ . '/../config.php')) {
    // Raíz del módulo calculada en tiempo de ejecución: funciona tanto en
    // /servicios/nominas/ (local) como en /nominas/ (producción).
    $dbv_dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (preg_match('#/(modules|config|includes|ajax|solic_userinfo)$#i', $dbv_dir)) {
        $dbv_dir = dirname($dbv_dir);
    }
    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
        <link rel="stylesheet" href="/responsive-global.css">
        <title>Sistema sin configurar</title>
        <link rel="stylesheet" href="<?php echo $dbv_dir; ?>/css/font-awesome6.4.0/css/all.min.css">
        <script src="<?php echo $dbv_dir; ?>/js/sweetalert2.all.min.js"></script>
        <style>
            body {
                margin:0;
                padding:0;
                background: linear-gradient(160deg, #0f766e 0%, #0f172a 45%, #020617 100%);
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                min-height:100vh;
                display: flex;
                align-items: center;
                justify-content: center;
            }
        </style>
    </head>
    <body>
        <script>
        Swal.fire({
            icon: 'error',
            title: '<i class="fas fa-cogs" style="color:#f87171"></i> Configuración no encontrada',
            html: 'No existe la <b>configuración del sistema</b>.<br>Deberá reinstalar la base de datos y sus archivos.',
            confirmButtonText: '<i class="fas fa-cogs"></i> Ir al Instalador',
            background: '#1e1e2f',
            color: '#ffffff',
            confirmButtonColor: '#3b82f6',
            allowOutsideClick: false,
            backdrop: 'rgba(0,0,0,0.85)'
        }).then(function (result) {
            if (result.isConfirmed) {
                var w = window.open('<?php echo $dbv_dir; ?>/../InstalarBD/InstalarBD.php', '_blank');
                if (!w) { window.location.href = '<?php echo $dbv_dir; ?>/../InstalarBD/InstalarBD.php'; }
            }
        });
        </script>
    </body>
    </html>
    <?php
    exit;
}

require_once __DIR__ . '/../config.php';

header('Content-Type: text/html; charset=utf-8');
date_default_timezone_set('America/Havana');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ============================================
// GUARDIA DE LICENCIA: nada dentro de /nominas/
// se puede usar sin una licencia válida activada.
// La licencia se introduce UNA vez desde licencia.php
// y se guarda cifrada en el registro (Windows) o en
// un archivo cifrado del disco (Linux/otros).
// ============================================
if (php_sapi_name() !== 'cli') {
    $ruta_modulo_licencia = __DIR__ . '/../includes/licencia.php';
    if (!is_file($ruta_modulo_licencia)) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        ?>
        <!DOCTYPE html>
        <html lang="es">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
            <link rel="stylesheet" href="/responsive-global.css">
            <title>Aplicación en mantenimiento</title>
            <link rel="stylesheet" href="<?php echo BASE_URL; ?>/css/font-awesome6.4.0/css/all.min.css">
            <script src="<?php echo BASE_URL; ?>/js/sweetalert2.all.min.js"></script>
            <style>
                body {
                    margin:0;
                    padding:0;
                    background: linear-gradient(160deg, #f59e0b 0%, #7f1d1d 45%, #1c1917 100%);
                    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                    min-height:100vh;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
            </style>
        </head>
        <body>
            <script>
            Swal.fire({
                icon: 'error',
                title: '<i class="fas fa-shield-alt" style="color:#fbbf24"></i> Módulo de licencia no encontrado',
                html: 'Falta el archivo <b>includes/licencia.php</b>.<br>No es posible verificar la licencia de este sistema.<br>Reinstale los archivos de la aplicación.',
                confirmButtonText: '<i class="fas fa-sync-alt"></i> Reintentar',
                showCancelButton: true,
                cancelButtonText: '<i class="fas fa-download"></i> Reinstalar',
                background: '#1e1e2f',
                color: '#ffffff',
                confirmButtonColor: '#f59e0b',
                cancelButtonColor: '#3b82f6',
                allowOutsideClick: false,
                backdrop: 'rgba(0,0,0,0.85)'
            }).then(function (result) {
                if (result.isConfirmed) {
                    window.location.reload();
                } else {
                    var w = window.open('/InstalarBD/InstalarBD.php', '_blank');
                    if (!w) { window.location.href = '/InstalarBD/InstalarBD.php'; }
                }
            });
            </script>
        </body>
        </html>
        <?php
        exit;
    }
    require_once $ruta_modulo_licencia;
    $pagina_lic = basename($_SERVER['SCRIPT_NAME'] ?? '', '?*');
    if ($pagina_lic !== 'licencia.php' && !licencia_activada()) {
        // La licencia no está activa (vencida, inválida, de otro equipo o ausente):
        // cerrar SIEMPRE la sesión del usuario que esté logueado.
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = array();
            if (ini_get("session.use_cookies")) {
                $params_lic = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params_lic["path"],
                    $params_lic["domain"],
                    $params_lic["secure"],
                    $params_lic["httponly"]
                );
            }
            session_destroy();
        }
        $dir_script_lic = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        // BASE_URL apunta siempre a la raíz del módulo (servicios/nominas), así
        // que la redirección funciona desde modules/, ajax/, includes/, etc.
        $destino_lic    = BASE_URL . '/licencia.php';
        header('Location: ' . $destino_lic);
        exit;
    }
}

// ============================================
// GUARDIA ANTI-RETROCESO: si la sesión está bloqueada,
// redirigir a la pantalla de bloqueo (excepto en las páginas de desbloqueo)
// ============================================
if (!empty($_SESSION['sesion_bloqueada']) && !defined('BLOQUEO_SESION_PERMITIDO')) {
    $pagina_actual = basename($_SERVER['SCRIPT_NAME'] ?? '', '?*');
    $permitidas = ['bloquear_sesion.php', 'logout.php', 'login.php', 'verif_pass_lookscreen.php', 'limpiar_bloqueo.php'];
    if (!in_array($pagina_actual, $permitidas)) {
        $dir_script  = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        // Ruta absoluta a la raíz del módulo: antes se calculaban niveles con
        // substr_count(), lo que apuntaba un directorio de más desde modules/
        // (redirigía a servicios/includes/bloquear_sesion.php, que no existe).
        $destino     = BASE_URL . '/includes/bloquear_sesion.php';
        header('Location: ' . $destino);
        exit;
    }
}

// ============================================
// FUNCIÓN PARA MOSTRAR SWEETALERT DE ERROR
// ============================================
function mostrarErrorMySQL($error_message) {
    // Limpiar cualquier salida previa
    if (ob_get_level()) ob_clean();
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
        <link rel="stylesheet" href="/responsive-global.css">
        <title>Error de conexión - MySQL no disponible</title>
        <link rel="stylesheet" href="<?php echo BASE_URL; ?>/css/font-awesome6.4.0/css/all.min.css">
        <script src="<?php echo BASE_URL; ?>/js/sweetalert2.all.min.js"></script>
        <style>
            body { 
                margin:0; 
                padding:0; 
                background: linear-gradient(135deg, #0a0a0a 0%, #1a1a2e 100%);
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                min-height:100vh;
                display: flex;
                align-items: center;
                justify-content: center;
            }
        </style>
    </head>
    <body>
        <script>
        Swal.fire({
            title: '<i class="fas fa-database" style="color: #ef4444"></i> MySQL No Disponible',
            html: `
                <div style="text-align: left;">
                    <p style="color: #f87171; margin-bottom:0.625rem;">
                        <i class="fas fa-exclamation-triangle"></i> 
                        <strong>Error de conexión:</strong>
                    </p>
                    <div style="background: rgba(0,0,0,0.3); padding:0.75rem; border-radius: 0.5rem; margin:0.9375rem 0;">
                        <i class="fas fa-code me-2"></i>
                        <span style="font-family: monospace; font-size:0.8125rem;"><?php echo addslashes($error_message); ?></span>
                    </div>
                    <hr style="border-color: rgba(255,255,255,0.1); margin:0.9375rem 0;">
                    <p style="font-size:0.8125rem; color: #9ca3af;">
                        <i class="fas fa-lightbulb me-2"></i>
                        <strong>Posibles soluciones:</strong><br>
                        • Inicie XAMPP / WAMP<br>
                        • Inicie el servicio de MySQL<br>
                        • Verifique que el puerto 3306 esté disponible<br>
                        • Contacte al administrador del sistema
                    </p>
                </div>
            `,
            icon: 'error',
            confirmButtonText: '<i class="fas fa-sync-alt me-2"></i> Reintentar conexión',
            showDenyButton: true,
            denyButtonText: '<i class="fas fa-database me-2"></i> Instalar BD',
            showCancelButton: true,
            cancelButtonText: '<i class="fas fa-times me-2"></i> Cancelar',
            background: '#1e1e2f',
            color: '#ffffff',
            confirmButtonColor: '#3b82f6',
            denyButtonColor: '#22c55e',
            cancelButtonColor: '#6b7280',
            allowOutsideClick: false,
            backdrop: 'rgba(0,0,0,0.8)'
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.reload();
            } else if (result.isDenied) {
                var w = window.open('<?php echo BASE_URL; ?>/../InstalarBD/InstalarBD.php', '_blank');
                if (!w) { window.location.href = '<?php echo BASE_URL; ?>/../InstalarBD/InstalarBD.php'; }
            }
        });
        </script>
    </body>
    </html>
    <?php
    exit();
}

// ============================================
// CONEXIÓN PDO (usando las constantes de config.php)
// ============================================
$pdo = null;
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 3
        ]
    );
} catch(PDOException $e) {
    // Mostrar SweetAlert con el error
    $error_msg = $e->getMessage();
    
    // Mensajes amigables según el error
    if (strpos($error_msg, 'denegó expresamente') !== false) {
        $error_msg = '🛑 MySQL está DETENIDO. El servicio de base de datos no está corriendo.';
    } elseif (strpos($error_msg, 'Unknown database') !== false) {
        $error_msg = '📁 La base de datos "' . DB_NAME . '" no existe.';
    } elseif (strpos($error_msg, 'Access denied') !== false) {
        $error_msg = '🔒 Credenciales de acceso incorrectas. Verifique el usuario y la contraseña.';
    } elseif (strpos($error_msg, 'Connection refused') !== false) {
        $error_msg = '🔌 Conexión rechazada. ¿MySQL está ejecutándose en ' . DB_HOST . '?';
    }
    
    mostrarErrorMySQL($error_msg);
}

// ============================================
// BLOQUEO AUTOMÁTICO POR INACTIVIDAD (server-side)
// Preferencias: clasif_usuarios.close_inactiv / time_inac
// ============================================
if (!empty($_SESSION['logged_in']) && !defined('BLOQUEO_SESION_PERMITIDO')) {
    $idle_pagina   = basename($_SERVER['SCRIPT_NAME'] ?? '', '?*');
    $idle_exentas  = ['bloquear_sesion.php', 'logout.php', 'login.php', 'verif_pass_lookscreen.php', 'limpiar_bloqueo.php'];
    $idle_accept   = $_SERVER['HTTP_ACCEPT'] ?? '';
    $idle_xhr      = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
    $idle_es_ajax  = $idle_xhr || (strpos($idle_accept, 'text/html') === false);

    if (!in_array($idle_pagina, $idle_exentas, true) && empty($_SESSION['sesion_bloqueada'])) {
        $idle_uid = (int)($_SESSION['user_id'] ?? $_SESSION['usuario_id'] ?? 0);
        if ($idle_uid > 0) {
            $idle_close  = 1;
            $idle_min    = 10;
            try {
                $idle_stmt = $pdo->prepare('SELECT close_inactiv, time_inac FROM clasif_usuarios WHERE id = ?');
                $idle_stmt->execute([$idle_uid]);
                $idle_row = $idle_stmt->fetch();
                if ($idle_row) {
                    $idle_close = (int)$idle_row['close_inactiv'];
                    $idle_min   = max(1, (int)$idle_row['time_inac']);
                }
            } catch (Throwable $e) {
                $idle_close = 0;
            }

            $idle_ahora = time();
            if (!isset($_SESSION['idle_last'])) {
                $_SESSION['idle_last'] = $idle_ahora;
            } elseif ($idle_close === 1 && ($idle_ahora - (int)$_SESSION['idle_last']) >= ($idle_min * 60)) {
                $_SESSION['sesion_bloqueada']        = true;
                $_SESSION['sesion_bloqueada_tiempo'] = $idle_ahora;
                $_SESSION['bloqueo_motivo']          = 'inactividad';

                $idle_dir  = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
                // BASE_URL es la raíz del módulo, independiente de la subcarpeta actual.
                $idle_dest = BASE_URL . '/includes/bloquear_sesion.php';

                if ($idle_es_ajax) {
                    header('Content-Type: application/json; charset=utf-8');
                    http_response_code(423);
                    exit(json_encode(['ok' => false, 'locked' => true, 'redirect' => $idle_dest, 'msg' => 'Sesión bloqueada por inactividad']));
                }
                header('Location: ' . $idle_dest);
                exit;
            }

            if (!$idle_es_ajax) {
                $_SESSION['idle_last'] = $idle_ahora;
            }
        }
    }
}

// ============================================
// BLOQUEO POR MANTENIMIENTO O SUBSISTEMA DESHABILITADO
// Cierra el acceso de las sesiones ya abiertas al activar
// el modo mantenimiento o al desactivar el subsistema.
// Excepción: rol 5 (Programador), igual que en facturacion.
// ============================================
if (!empty($_SESSION['logged_in']) && !defined('MANTENIMIENTO_PERMITIDO')) {
    $mnt_pagina  = basename($_SERVER['SCRIPT_NAME'] ?? '', '?*');
    $mnt_exentas = ['login.php', 'logout.php', 'mantenimiento.php', 'licencia.php',
                    'bloquear_sesion.php', 'limpiar_bloqueo.php', 'verif_pass_lookscreen.php'];
    $mnt_accept  = $_SERVER['HTTP_ACCEPT'] ?? '';
    $mnt_xhr     = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
    $mnt_es_ajax = $mnt_xhr || (strpos($mnt_accept, 'text/html') === false);

    if (!in_array($mnt_pagina, $mnt_exentas, true)) {
        require_once __DIR__ . '/../includes/subsistemas.php';
        $mnt_rol    = (int)($_SESSION['rol_id'] ?? 0);
        $mnt_real   = motivo_bloqueo($pdo);
        $mnt_motivo = ($mnt_real !== null && $mnt_rol !== 5) ? $mnt_real : null;

        if ($mnt_motivo !== null) {
            $_SESSION['bloqueo_motivo'] = $mnt_motivo;

            $mnt_dir  = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
            $mnt_dest = BASE_URL . '/mantenimiento.php?motivo=' . urlencode($mnt_motivo);

            if ($mnt_es_ajax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(423);
                exit(json_encode(['ok' => false, 'maintenance' => true, 'redirect' => $mnt_dest,
                                 'msg' => $mnt_motivo === 'mantenimiento'
                                     ? 'Sistema en mantenimiento'
                                     : 'Módulo de Nóminas deshabilitado']));
            }
            header('Location: ' . $mnt_dest);
            exit;
        }
    }
}

// ============================================
// CARGAR CONFIGURACIÓN DESDE LA BASE DE DATOS
// ============================================

/**
 * Obtiene un valor de configuración desde la tabla configuracion_general
 */
function getConfigValue($pdo, $parametro, $default = null) {
    try {
        $stmt = $pdo->prepare("SELECT valor, tipo_dato FROM configuracion_general WHERE parametro = ?");
        $stmt->execute([$parametro]);
        $result = $stmt->fetch();
        
        if ($result) {
            $valor = $result['valor'];
            $tipo = $result['tipo_dato'];
            
            switch ($tipo) {
                case 'entero':
                    return (int) $valor;
                case 'decimal':
                    return (float) $valor;
                case 'booleano':
                    return filter_var($valor, FILTER_VALIDATE_BOOLEAN);
                default:
                    return $valor;
            }
        }
        return $default;
    } catch (PDOException $e) {
        return $default;
    }
}

/**
 * Obtiene un valor de configuración en crudo (sin conversión de tipo)
 */
function getConfig($pdo, $parametro, $default = null) {
    $stmt = $pdo->prepare("SELECT valor FROM configuracion_general WHERE parametro = ?");
    $stmt->execute([$parametro]);
    $result = $stmt->fetchColumn();
    return $result !== false ? $result : $default;
}

/**
 * Carga todas las configuraciones en un array cacheado
 */
function loadAllConfigs($pdo) {
    static $configs = null;
    
    if ($configs === null) {
        $configs = [];
        try {
            $stmt = $pdo->query("SELECT parametro, valor, tipo_dato FROM configuracion_general");
            while ($row = $stmt->fetch()) {
                $valor = $row['valor'];
                switch ($row['tipo_dato']) {
                    case 'entero':
                        $configs[$row['parametro']] = (int) $valor;
                        break;
                    case 'decimal':
                        $configs[$row['parametro']] = (float) $valor;
                        break;
                    case 'booleano':
                        $configs[$row['parametro']] = filter_var($valor, FILTER_VALIDATE_BOOLEAN);
                        break;
                    default:
                        $configs[$row['parametro']] = $valor;
                }
            }
        } catch (PDOException $e) {
            // Si hay error, usar valores por defecto
        }
    }
    
    return $configs;
}

// Cargar configuraciones
$configs = loadAllConfigs($pdo);

// ============================================
// DEFINIR CONSTANTES DESDE BASE DE DATOS
// ============================================

// Constantes del sistema (con fallback a valores por defecto)
if (!defined('SITE_NAME'))     define('SITE_NAME', $configs['nombre_empresa'] ?? 'SiGesNom');
if (!defined('SITE_VERSION'))  define('SITE_VERSION', 'v2.0.1');
if (!defined('COMPANY_NAME'))  define('COMPANY_NAME', $configs['nombre_empresa'] ?? 'SiGesNom');
if (!defined('COMPANY_ADDRESS')) define('COMPANY_ADDRESS', $configs['direccion_empresa'] ?? 'S/D');
if (!defined('NIT'))           define('NIT', $configs['nit_empresa'] ?? '319-1-02264');
if (!defined('JEFE_PROYECTO')) define('JEFE_PROYECTO', $configs['jefe_proyecto'] ?? 'Nombre Director');
if (!defined('ESPECIALISTA'))  define('ESPECIALISTA', $configs['especialista_gestion'] ?? 'Nombre Esp. Contab y Finanzas.');
if (!defined('ESPECIALISTA_RRHH')) define('ESPECIALISTA_RRHH', $configs['especialista_gestionRRHH'] ?? 'Esp. RRHH');
if (!defined('ESPECIALISTA_NOMINAS')) define('ESPECIALISTA_NOMINAS', $configs['especialista_nominas'] ?? '');
if (!defined('REEUP_EMPRESA')) define('REEUP_EMPRESA', $configs['reeup_empresa'] ?? 'S/R');
if (!defined('INTENDENTE'))    define('INTENDENTE', $configs['intendente'] ?? 'S/N');
if (!defined('TELEFONO_EMPRESA')) define('TELEFONO_EMPRESA', $configs['telefono_empresa'] ?? '');
if (!defined('EMAIL_EMPRESA')) define('EMAIL_EMPRESA', $configs['email_empresa'] ?? 'S/R');
if (!defined('SLOGAN'))        define('SLOGAN', $configs['slogan'] ?? 'Eslogan Corporativo e Identificativo');

// Constantes de configuración laboral
if (!defined('HORAS_MENSUALES'))       define('HORAS_MENSUALES', $configs['horas_mensuales'] ?? 192);
if (!defined('DIAS_MENSUALES'))        define('DIAS_MENSUALES', $configs['dias_mensuales'] ?? 24);
if (!defined('HORAS_JORNADA_DIARIA'))  define('HORAS_JORNADA_DIARIA', $configs['horas_jornada_diaria'] ?? 8);
if (!defined('SALARIO_MINIMO'))        define('SALARIO_MINIMO', $configs['salario_minimo'] ?? 2100);
if (!defined('TASA_CONTRIBUCION_ESPECIAL')) define('TASA_CONTRIBUCION_ESPECIAL', $configs['tasa_contribucion_especial'] ?? 5);

// ============================================
// FUNCIONES DEL SISTEMA (USAN LAS CONSTANTES)
// ============================================

function getHorasMensuales($pdo = null) {
    if ($pdo instanceof PDO) {
        return (int) getConfig($pdo, 'horas_mensuales', HORAS_MENSUALES);
    }
    return HORAS_MENSUALES;
}

function getDiasMensuales() {
    return DIAS_MENSUALES;
}

function getHorasJornadaDiaria() {
    return HORAS_JORNADA_DIARIA;
}

function getSalarioMinimo() {
    return SALARIO_MINIMO;
}

function getTasaContribucionBase() {
    return TASA_CONTRIBUCION_ESPECIAL;
}

/**
 * Obtiene la tasa de contribución especial desde la base de datos (con fecha de vigencia)
 */
function getTasaContribucion($pdo, $fecha = null) {
    if (!$fecha) $fecha = date('Y-m-d');
    try {
        $stmt = $pdo->prepare("SELECT valor FROM configuracion_tasas 
                               WHERE nombre_tasa = 'contribucion_especial' AND fecha_vigencia <= ?
                               ORDER BY fecha_vigencia DESC LIMIT 1");
        $stmt->execute([$fecha]);
        $result = $stmt->fetchColumn();
        return $result !== false ? (float) $result : TASA_CONTRIBUCION_ESPECIAL;
    } catch (PDOException $e) {
        return TASA_CONTRIBUCION_ESPECIAL;
    }
}

/**
 * Calcula el impuesto sobre ingresos personales según rangos configurados
 */
function calcularImpuestoIngresos($pdo, $salario_devengado, $fecha = null) {
    if (!$fecha) $fecha = date('Y-m-d');
    
    try {
        $stmt = $pdo->prepare("SELECT desde, hasta, tasa, monto_fijo 
                               FROM configuracion_rangos_impuesto 
                               WHERE fecha_vigencia <= ? 
                               AND desde <= ?
                               ORDER BY desde DESC LIMIT 1");
        $stmt->execute([$fecha, $salario_devengado]);
        $rango = $stmt->fetch();
        
        if (!$rango) return 0;
        
        if ($rango['monto_fijo'] > 0) {
            return (float) $rango['monto_fijo'];
        }
        
        $base = $salario_devengado - $rango['desde'];
        if ($base < 0) $base = 0;
        
        return $base * (float) $rango['tasa'];
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Obtiene todos los rangos de impuesto
 */
function getRangosImpuesto($pdo, $fecha = null) {
    if (!$fecha) $fecha = date('Y-m-d');
    try {
        $stmt = $pdo->prepare("
            SELECT desde, hasta, tasa, monto_fijo 
            FROM configuracion_rangos_impuesto 
            WHERE fecha_vigencia <= ? 
            ORDER BY desde ASC
        ");
        $stmt->execute([$fecha]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// ============================================
// FUNCIONES GENERALES
// ============================================

function existeNominaPeriodo($pdo, $periodo_desde, $periodo_hasta) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM nominas WHERE periodo_desde = ? AND periodo_hasta = ?");
    $stmt->execute([$periodo_desde, $periodo_hasta]);
    return $stmt->fetchColumn() > 0;
}

function getTrabajadoresActivos($pdo) {
    $stmt = $pdo->prepare("
        SELECT t.*, 
               e.salario_mensual, 
               e.salario_hora_ordinaria, 
               a.nombre_area, 
               COALESCE(CONCAT(MAX(cp.id), ' - ', MAX(cp.nombre_cargo)), 'S/D - Sin cargo') as cargo,
               c.nombre as categoria_nombre,
               cc.codigo as centro_costo_codigo,
               cc.nombre as centro_costo_nombre,
               t.cuentabanc,
               COALESCE(SUM(CASE WHEN pa.tipo_calculo = 'monto_fijo' THEN pa.monto END), 0) as pago_adicional_fijo_total
        FROM trabajadores t
        JOIN escalas_salariales e ON t.escala_salarial_id = e.id
        LEFT JOIN areas a ON t.area_id = a.id
        LEFT JOIN cargos_plantilla cp ON t.cargo_id = cp.id
        LEFT JOIN categorias_ocupacionales c ON t.categoria_ocupacional_id = c.id
        LEFT JOIN centros_costo cc ON t.centro_costo_id = cc.id
        LEFT JOIN trabajador_pago_adicional tpa ON t.id = tpa.trabajador_id
        LEFT JOIN pagos_adicionales pa ON tpa.pago_adicional_id = pa.id AND pa.activo = 1
        WHERE t.activo = 1 AND (t.fecha_baja IS NULL OR t.fecha_baja > CURDATE())
        GROUP BY t.id
        ORDER BY t.nombre_completo
    ");
    $stmt->execute();
    $trabajadores = $stmt->fetchAll();
    
    foreach ($trabajadores as &$trabajador) {
        $trabajador['pagos_adicionales'] = getPagosPorTrabajador($pdo, $trabajador['id']);
    }
    unset($trabajador);
    
    return $trabajadores;
}

/**
 * Devuelve los pagos adicionales M:N asociados a un trabajador.
 * Cada ítem: id, nombre, monto, tipo_calculo (monto_fijo|porcentaje), descripcion
 */
function getPagosPorTrabajador($pdo, $trabajador_id) {
    $stmt = $pdo->prepare("
        SELECT pa.id, pa.nombre, pa.monto, pa.tipo_calculo, pa.descripcion
        FROM trabajador_pago_adicional tpa
        JOIN pagos_adicionales pa ON tpa.pago_adicional_id = pa.id AND pa.activo = 1
        WHERE tpa.trabajador_id = ?
        ORDER BY pa.nombre
    ");
    $stmt->execute([$trabajador_id]);
    return $stmt->fetchAll();
}

function getAreas($pdo) {
    $stmt = $pdo->query("SELECT * FROM areas WHERE activo = 1 ORDER BY nombre_area");
    return $stmt->fetchAll();
}

function getEscalas($pdo) {
    $stmt = $pdo->query("SELECT * FROM escalas_salariales WHERE activo = 1 ORDER BY escala_numero");
    return $stmt->fetchAll();
}

function getCategoriasOcupacionales($pdo) {
    $stmt = $pdo->query("SELECT * FROM categorias_ocupacionales WHERE activo = 1 ORDER BY orden");
    return $stmt->fetchAll();
}

function nombreMesEspanol($mes) {
    $meses = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
    ];
    return $meses[(int)$mes];
}

function formatearMoneda($cantidad) {
    if ($cantidad === null || $cantidad === '') {
        $cantidad = 0;
    }
    $cantidad = floatval($cantidad);
    return '$' . number_format($cantidad, 2, '.', ',');
}

function formatearNumero($cantidad, $decimales = 2) {
    if ($cantidad === null || $cantidad === '') {
        $cantidad = 0;
    }
    return number_format(floatval($cantidad), $decimales, '.', ',');
}

function actualizarVacaciones($pdo, $trabajador_id, $dias) {
    $stmt = $pdo->prepare("UPDATE trabajadores SET vacaciones_acumuladas = vacaciones_acumuladas + ? WHERE id = ?");
    return $stmt->execute([$dias, $trabajador_id]);
}

/**
 * Registrar movimiento en el submayor de vacaciones
 */
function registrarMovimientoVacaciones($pdo, $trabajador_id, $periodo_desde, $periodo_hasta, $tipo_movimiento, $dias, $importe, $nomina_id = null, $tipo_nomina = null, $referencia = null, $observaciones = null) {
    global $user_nombre_completo;
    
    $stmt = $pdo->prepare("INSERT INTO submayor_vacaciones 
        (trabajador_id, periodo_desde, periodo_hasta, tipo_movimiento, dias, importe, nomina_id, tipo_nomina, referencia, usuario_registro, observaciones) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    return $stmt->execute([
        $trabajador_id, 
        $periodo_desde, 
        $periodo_hasta, 
        $tipo_movimiento, 
        $dias, 
        $importe, 
        $nomina_id, 
        $tipo_nomina,
        $referencia,
        $user_nombre_completo ?? $_SESSION['user_nombre'] ?? 'Sistema',
        $observaciones
    ]);
}

// ============================================
// FUNCIONES DE VACACIONES (Ley 189/2026, Art. 239.1)
// ============================================

function calcularDiasVacacionesGenerados($dias_trabajados) {
    if ($dias_trabajados <= 0) return 0;
    return $dias_trabajados / 11;
}

function calcularValorVacacionesGeneradas($salarios_devengados) {
    if ($salarios_devengados <= 0) return 0;
    return $salarios_devengados / 11;
}

function actualizarPeriodoVacaciones($pdo, $trabajador_id, $dias_laborados_mes, $salario_devengado_mes, $fecha_periodo) {
    $stmt = $pdo->prepare("SELECT id, dias_trabajados_en_periodo, salarios_devengados_en_periodo, fecha_inicio 
                           FROM periodos_laborales 
                           WHERE trabajador_id = ? AND fecha_fin IS NULL 
                           ORDER BY fecha_inicio DESC LIMIT 1");
    $stmt->execute([$trabajador_id]);
    $periodo_activo = $stmt->fetch();

    if ($periodo_activo) {
        $stmt = $pdo->prepare("UPDATE periodos_laborales 
                               SET dias_trabajados_en_periodo = dias_trabajados_en_periodo + ?,
                                   salarios_devengados_en_periodo = salarios_devengados_en_periodo + ?
                               WHERE id = ?");
        $stmt->execute([$dias_laborados_mes, $salario_devengado_mes, $periodo_activo['id']]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO periodos_laborales (trabajador_id, fecha_inicio, dias_trabajados_en_periodo, salarios_devengados_en_periodo) 
                               VALUES (?, ?, ?, ?)");
        $stmt->execute([$trabajador_id, $fecha_periodo, $dias_laborados_mes, $salario_devengado_mes]);
    }

    recalcularVacacionesGeneradas($pdo, $trabajador_id);
}

function recalcularVacacionesGeneradas($pdo, $trabajador_id) {
    $stmt = $pdo->prepare("SELECT id, dias_trabajados_en_periodo, salarios_devengados_en_periodo 
                           FROM periodos_laborales 
                           WHERE trabajador_id = ? AND fecha_fin IS NULL");
    $stmt->execute([$trabajador_id]);
    $periodos_activos = $stmt->fetchAll();

    foreach ($periodos_activos as $periodo) {
        $dias_vacaciones = calcularDiasVacacionesGenerados($periodo['dias_trabajados_en_periodo']);
        $valor_vacaciones = calcularValorVacacionesGeneradas($periodo['salarios_devengados_en_periodo']);
        
        $updStmt = $pdo->prepare("UPDATE periodos_laborales 
                                   SET vacaciones_generadas_dias = ?, vacaciones_generadas_valor = ? 
                                   WHERE id = ?");
        $updStmt->execute([$dias_vacaciones, $valor_vacaciones, $periodo['id']]);
    }
}

function getSaldoVacaciones($pdo, $trabajador_id) {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(saldo_vacaciones_dias), 0) as total_dias,
                                  COALESCE(SUM(vacaciones_generadas_valor), 0) as total_valor
                           FROM periodos_laborales 
                           WHERE trabajador_id = ? AND fecha_fin IS NULL");
    $stmt->execute([$trabajador_id]);
    return $stmt->fetch();
}

function cerrarPeriodoVacaciones($pdo, $trabajador_id, $fecha_fin) {
    $stmt = $pdo->prepare("UPDATE periodos_laborales 
                           SET fecha_fin = ? 
                           WHERE trabajador_id = ? AND fecha_fin IS NULL");
    return $stmt->execute([$fecha_fin, $trabajador_id]);
}

function descontarVacacionesDisfrutadas($pdo, $trabajador_id, $dias_disfrutados) {
    $stmt = $pdo->prepare("SELECT id FROM periodos_laborales 
                           WHERE trabajador_id = ? AND fecha_fin IS NULL 
                           ORDER BY fecha_inicio DESC LIMIT 1");
    $stmt->execute([$trabajador_id]);
    $periodo = $stmt->fetch();
    
    if ($periodo) {
        $stmt = $pdo->prepare("UPDATE periodos_laborales 
                               SET vacaciones_disfrutadas_dias = vacaciones_disfrutadas_dias + ? 
                               WHERE id = ?");
        return $stmt->execute([$dias_disfrutados, $periodo['id']]);
    }
    return false;
}

// ============================================
// SISTEMA DE PERMISOS POR ROL
// ============================================
require_once __DIR__ . '/../includes/permisos.php';
