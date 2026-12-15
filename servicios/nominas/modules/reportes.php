<?php
// modules/reportes.php - Sistema de Reportes Estadísticos y Financieros (Sin Listado)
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

// Control de acceso por rol
if (!permiso_puede('reportes', 'ver')) {
    permiso_denegar_acceso('Reportes');
}

// Configuración regional para fechas en español
setlocale(LC_TIME, 'es_ES.utf8', 'spanish');

// Datos del usuario desde sesión
$user_nombre_completo = $_SESSION['usuario_nombre'] ?? $_SESSION['user_nombre'] ?? 'Usuario';
$user_rol_codigo = $_SESSION['usuario_rol'] ?? $_SESSION['rol_codigo'] ?? '';
$user_rol_descripcion = $_SESSION['rol_descripcion'] ?? $user_rol_codigo;
$user_ci = $_SESSION['usuario_ci'] ?? $_SESSION['user_ci'] ?? '';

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
$ruta_logo = '../../images/LogoTN.png';
$logo_base64 = '';
if (file_exists($ruta_logo)) {
    $tipo = pathinfo($ruta_logo, PATHINFO_EXTENSION);
    $data = file_get_contents($ruta_logo);
    $logo_base64 = 'data:image/' . $tipo . ';base64,' . base64_encode($data);
}

// ==================== FILTRO GLOBAL AÑO / MES ====================
// Un solo dropdown de año y otro de mes, fuera de las pestañas, gobiernan
// todos los reportes y consultas financieras.
$anios_disponibles = [];
$anio_tot_seleccionado = 0;
$meses_disponibles = [];
$mes_tot_seleccionado = 0;
$num_mes_seleccionado = 0;
$es_todos_meses = false;
$mes_get = '';
$ultimo_anio_label = '';
$ultimo_mes_label = '';
try {
    $anios_disponibles = $pdo->query("
        SELECT DISTINCT YEAR(periodo_desde) as anio
        FROM nominas
        WHERE estado != 'borrador'
        ORDER BY anio DESC
    ")->fetchAll(PDO::FETCH_COLUMN);

    $anio_tot_seleccionado = isset($_GET['anio']) ? intval($_GET['anio']) : 0;
    if (!in_array($anio_tot_seleccionado, $anios_disponibles)) {
        $anio_tot_seleccionado = !empty($anios_disponibles) ? (int)$anios_disponibles[0] : (int)date('Y');
    }
    $ultimo_anio_label = $anio_tot_seleccionado;

    $stmt_meses_global = $pdo->prepare("
        SELECT DISTINCT MONTH(periodo_desde) as num_mes
        FROM nominas
        WHERE estado != 'borrador' AND YEAR(periodo_desde) = ?
        ORDER BY num_mes ASC
    ");
    $stmt_meses_global->execute([$anio_tot_seleccionado]);
    $meses_disponibles = array_map('intval', $stmt_meses_global->fetchAll(PDO::FETCH_COLUMN));

    $mes_input = isset($_GET['mes']) ? $_GET['mes'] : '';
    $mes_get = $mes_input;
    if ($mes_input === 'todos') {
        $es_todos_meses = true;
        $mes_tot_seleccionado = 0;
    } else {
        $mes_tot_seleccionado = ($mes_input === 'reciente' || $mes_input === '') ? 0 : intval($mes_input);
        if (!in_array($mes_tot_seleccionado, $meses_disponibles)) {
            $mes_tot_seleccionado = !empty($meses_disponibles) ? $meses_disponibles[count($meses_disponibles) - 1] : 0;
        }
    }
    $num_mes_seleccionado = $mes_tot_seleccionado;
    $ultimo_mes_label = $es_todos_meses ? 'Todos los meses ' . $anio_tot_seleccionado
        : ($mes_tot_seleccionado ? nombreMesEspanol($mes_tot_seleccionado) . ' ' . $anio_tot_seleccionado : '');
} catch (PDOException $e) {
    $anio_tot_seleccionado = (int)date('Y');
    $mes_tot_seleccionado = 0;
    $es_todos_meses = false;
}

// ==================== ESTADO DEL PERÍODO FILTRADO ====================
// Reportes es de solo lectura: aquí no se bloquea nada, solo se avisa cuando
// el período filtrado ya está cerrado, porque entonces sus datos están
// congelados y son definitivos. Un año sin cierre anual no muestra nada,
// aunque algún mes suelto esté cerrado: el indicador refleja el alcance del
// filtro activo (mes concreto) o del cierre que engloba la vista (año).
$aviso_periodo_reporte = '';
$aviso_periodo_reporte_corto = '';
try {
    if (!$es_todos_meses && $num_mes_seleccionado > 0) {
        $etiqueta_periodo_rep = nombreMesEspanol($num_mes_seleccionado) . ' ' . $anio_tot_seleccionado;
        $estado_rep = estado_operacion_periodo_nominas(
            $pdo,
            sprintf('%04d-%02d', $anio_tot_seleccionado, $num_mes_seleccionado)
        );
        if (empty($estado_rep['operable']) && ($estado_rep['motivo'] ?? '') === 'periodo_cerrado') {
            $aviso_periodo_reporte = $estado_rep['mensaje'];
            $aviso_periodo_reporte_corto = 'Período cerrado: ' . $etiqueta_periodo_rep;
        }
    } else {
        $cierre_anual_rep = obtenerCierrePeriodoNominas($pdo, $anio_tot_seleccionado, 0);
        if ($cierre_anual_rep && ($cierre_anual_rep['estado'] ?? '') === 'cerrado') {
            $aviso_periodo_reporte = 'El año ' . $anio_tot_seleccionado . ' está cerrado desde el '
                . $cierre_anual_rep['fecha_cierre'] . ': los datos de este período están congelados.';
            $aviso_periodo_reporte_corto = 'Año cerrado: ' . $anio_tot_seleccionado;
        }
    }
} catch (Throwable $e) {
    $aviso_periodo_reporte = '';
    $aviso_periodo_reporte_corto = '';
}

// ==================== ESTADÍSTICAS DE TRABAJADORES ====================
// Fechas del período del filtro global Año/Mes (año completo si TODOS)
if ($es_todos_meses || !$num_mes_seleccionado) {
    $fecha_ini_periodo = (int)$anio_tot_seleccionado . '-01-01';
    $fecha_fin_periodo = (int)$anio_tot_seleccionado . '-12-31';
} else {
    $num_dias_mes = date('t', mktime(0, 0, 0, $num_mes_seleccionado, 1, $anio_tot_seleccionado));
    $fecha_ini_periodo = (int)$anio_tot_seleccionado . '-' . str_pad((int)$num_mes_seleccionado, 2, '0', STR_PAD_LEFT) . '-01';
    $fecha_fin_periodo = (int)$anio_tot_seleccionado . '-' . str_pad((int)$num_mes_seleccionado, 2, '0', STR_PAD_LEFT) . '-' . $num_dias_mes;
}
// Las estadísticas demográficas se calculan sobre la plantilla ACTIVA (activo = 1)
// que además trabajaba en el período del filtro: fecha_alta <= fin del período AND
// (fecha_baja IS NULL OR fecha_baja >= inicio del período).
$sql_periodo_trab = "t.activo = 1 AND t.fecha_alta <= '" . $fecha_fin_periodo . "' AND (t.fecha_baja IS NULL OR t.fecha_baja >= '" . $fecha_ini_periodo . "')";
$sql_periodo_trab_sin_alias = "activo = 1 AND fecha_alta <= '" . $fecha_fin_periodo . "' AND (fecha_baja IS NULL OR fecha_baja >= '" . $fecha_ini_periodo . "')";

// La plantilla ACTIVA actual (activo = 1) es un dato fijo que no depende del filtro.
$total_activos = $pdo->query("SELECT COUNT(*) FROM trabajadores WHERE activo = 1")->fetchColumn();
$total_inactivos = $pdo->query("SELECT COUNT(*) FROM trabajadores WHERE activo != 1 OR activo IS NULL")->fetchColumn();
$total_general = $total_activos;

// Bajas producidas dentro del período del filtro
$bajas_del_anio = $pdo->query("SELECT COUNT(*) FROM trabajadores WHERE fecha_baja IS NOT NULL AND fecha_baja >= '" . $fecha_ini_periodo . "' AND fecha_baja <= '" . $fecha_fin_periodo . "'")->fetchColumn();

// Estadísticas por género (trabajadores del período)
$trabajadores_data = $pdo->query("SELECT id, ci, activo, fecha_baja FROM trabajadores t WHERE " . $sql_periodo_trab)->fetchAll();
$hombres = 0;
$mujeres = 0;
foreach ($trabajadores_data as $t) {
    $ci = preg_replace('/\D/', '', $t['ci']);
    if (strlen($ci) >= 10) {
        $digito_gen = intval($ci[9]);
        if ($digito_gen % 2 == 0) $hombres++;
        else $mujeres++;
    }
}
$total_genero = $hombres + $mujeres; // <--- CORREGIDO: Calcular después de que el bucle termine

// Estadísticas por área (trabajadores del período)
$areas_stats = $pdo->query("
    SELECT a.id, a.nombre_area, COUNT(t.id) as total
    FROM areas a
    LEFT JOIN trabajadores t ON t.area_id = a.id AND " . $sql_periodo_trab . "
    WHERE a.activo = 1
    GROUP BY a.id, a.nombre_area
    ORDER BY total DESC
")->fetchAll();

// Estadísticas por centro de costo (período del filtro global Año/Mes, o todos los meses)
// masa = total salario devengado de los trabajadores que tienen nómina en el período (activos o no)
$centros_stats = [];
$anio_masa_seleccionado = $anio_tot_seleccionado;
$mes_masa_seleccionado = $num_mes_seleccionado;
try {
    if ($es_todos_meses) {
        $stmt_cs = $pdo->prepare("
            SELECT cc.id, cc.codigo, cc.nombre,
                   COUNT(DISTINCT n.trabajador_id) as total,
                   COALESCE(SUM(n.total_salario_devengado), 0) as masa_salarial
            FROM centros_costo cc
            LEFT JOIN trabajadores t ON t.centro_costo_id = cc.id
            LEFT JOIN nominas n ON n.trabajador_id = t.id
                AND n.estado != 'borrador'
                AND YEAR(n.periodo_desde) = ?
            WHERE cc.activo = 1
            GROUP BY cc.id, cc.codigo, cc.nombre
            HAVING COUNT(DISTINCT n.trabajador_id) > 0
            ORDER BY masa_salarial DESC
        ");
        $stmt_cs->execute([$anio_masa_seleccionado]);
    } else {
        $stmt_cs = $pdo->prepare("
            SELECT cc.id, cc.codigo, cc.nombre,
                   COUNT(DISTINCT n.trabajador_id) as total,
                   COALESCE(SUM(n.total_salario_devengado), 0) as masa_salarial
            FROM centros_costo cc
            LEFT JOIN trabajadores t ON t.centro_costo_id = cc.id
            LEFT JOIN nominas n ON n.trabajador_id = t.id
                AND n.estado != 'borrador'
                AND YEAR(n.periodo_desde) = ?
                AND MONTH(n.periodo_desde) = ?
            WHERE cc.activo = 1
            GROUP BY cc.id, cc.codigo, cc.nombre
            HAVING COUNT(DISTINCT n.trabajador_id) > 0
            ORDER BY masa_salarial DESC
        ");
        $stmt_cs->execute([$anio_masa_seleccionado, $mes_masa_seleccionado]);
    }
    $centros_stats = $stmt_cs->fetchAll();

    // Trabajadores con nómina en el período sin centro de costo asignado ("Sin Asignar")
    if ($es_todos_meses) {
        $stmt_sa = $pdo->prepare("
            SELECT COUNT(DISTINCT n.trabajador_id) as total,
                   COALESCE(SUM(n.total_salario_devengado), 0) as masa_salarial
            FROM trabajadores t
            JOIN nominas n ON n.trabajador_id = t.id
                AND n.estado != 'borrador'
                AND YEAR(n.periodo_desde) = ?
            WHERE t.centro_costo_id IS NULL OR t.centro_costo_id = 0
        ");
        $stmt_sa->execute([$anio_masa_seleccionado]);
    } else {
        $stmt_sa = $pdo->prepare("
            SELECT COUNT(DISTINCT n.trabajador_id) as total,
                   COALESCE(SUM(n.total_salario_devengado), 0) as masa_salarial
            FROM trabajadores t
            JOIN nominas n ON n.trabajador_id = t.id
                AND n.estado != 'borrador'
                AND YEAR(n.periodo_desde) = ?
                AND MONTH(n.periodo_desde) = ?
            WHERE t.centro_costo_id IS NULL OR t.centro_costo_id = 0
        ");
        $stmt_sa->execute([$anio_masa_seleccionado, $mes_masa_seleccionado]);
    }
    $sin_asignar = $stmt_sa->fetch(PDO::FETCH_ASSOC);
    if (intval($sin_asignar['total'] ?? 0) > 0) {
        $centros_stats[] = [
            'id' => null,
            'codigo' => null,
            'nombre' => 'Sin Asignar',
            'total' => intval($sin_asignar['total']),
            'masa_salarial' => floatval($sin_asignar['masa_salarial']),
        ];
    }
} catch (PDOException $e) {
    $centros_stats = [];
}

// Estadísticas por categoría ocupacional
$categorias_stats = $pdo->query("
    SELECT co.id, co.nombre, co.codigo, co.factor_incidencia, COUNT(t.id) as total,
           SUM(e.salario_mensual) as masa_salarial
    FROM categorias_ocupacionales co
    LEFT JOIN trabajadores t ON t.categoria_ocupacional_id = co.id AND " . $sql_periodo_trab . "
    LEFT JOIN escalas_salariales e ON t.escala_salarial_id = e.id
    WHERE co.activo = 1
    GROUP BY co.id, co.nombre, co.codigo, co.factor_incidencia
    ORDER BY total DESC
")->fetchAll();

// Estadísticas por tipo de contrato (se muestran siempre los 3 tipos,
// aunque un tipo esté en 0)
$tipos_contrato = ['Indeterminado', 'Determinado', 'A Prueba'];
$contratos_stats = [];
$mapa_contratos = [];
$filas_contratos = $pdo->query("
    SELECT tipo_contrato, COUNT(*) as total
    FROM trabajadores
    WHERE " . $sql_periodo_trab_sin_alias . "
    GROUP BY tipo_contrato
")->fetchAll();
foreach ($filas_contratos as $fc) {
    $mapa_contratos[$fc['tipo_contrato']] = (int)$fc['total'];
}
foreach ($tipos_contrato as $tipo) {
    $contratos_stats[] = ['tipo_contrato' => $tipo, 'total' => $mapa_contratos[$tipo] ?? 0];
}

// Rangos de edad (sobre los trabajadores del período)
$rangos_edad = ['18-25' => 0, '26-35' => 0, '36-45' => 0, '46-55' => 0, '56-65' => 0, '65+' => 0];
foreach ($trabajadores_data as $t) {
    $ci = preg_replace('/\D/', '', $t['ci']);
    if (strlen($ci) >= 6) {
        $anio = intval(substr($ci, 0, 2));
        $mes = intval(substr($ci, 2, 2));
        $dia = intval(substr($ci, 4, 2));
        $anio_completo = $anio < 30 ? 2000 + $anio : 1900 + $anio;
        $fecha_nac = mktime(0, 0, 0, $mes, $dia, $anio_completo);
        $edad = date('Y') - date('Y', $fecha_nac);
        if (date('md') < date('md', $fecha_nac)) $edad--;
        
        if ($edad >= 18 && $edad <= 25) $rangos_edad['18-25']++;
        elseif ($edad >= 26 && $edad <= 35) $rangos_edad['26-35']++;
        elseif ($edad >= 36 && $edad <= 45) $rangos_edad['36-45']++;
        elseif ($edad >= 46 && $edad <= 55) $rangos_edad['46-55']++;
        elseif ($edad >= 56 && $edad <= 65) $rangos_edad['56-65']++;
        elseif ($edad > 65) $rangos_edad['65+']++;
    }
}

// Antigüedad promedio (al cierre del período del filtro, para trabajadores del período)
$antiguedad_promedio = round(
    $pdo->query("SELECT COALESCE(AVG(DATEDIFF(COALESCE(fecha_baja, '" . $fecha_fin_periodo . "'), fecha_alta) / 365.25), 0) 
                 FROM trabajadores 
                 WHERE " . $sql_periodo_trab_sin_alias)
          ->fetchColumn(), 
    1
);

// Salario promedio (se recalcula con el filtro global tras las estadísticas de nóminas)

// Vacaciones excedidas (trabajadores del período)
$vacaciones_excedidas = $pdo->query("SELECT COUNT(*) FROM trabajadores WHERE " . $sql_periodo_trab_sin_alias . " AND vacaciones_acumuladas > 20")->fetchColumn();

// ==================== ESTADÍSTICAS DE NÓMINAS ====================

// Totales generales de nóminas (filtrados por Año/Mes o TODOS los meses del año)
$where_totales = ["estado IN ('procesado', 'pagado', 'cerrado', 'contabilizado')", 'YEAR(periodo_desde) = ?'];
$params_totales = [$anio_tot_seleccionado];
if (!$es_todos_meses) {
    $where_totales[] = 'MONTH(periodo_desde) = ?';
    $params_totales[] = $num_mes_seleccionado;
}
$stmt_totales = $pdo->prepare("
    SELECT 
        COUNT(DISTINCT numero_nomina) as total_nominas,
        COUNT(*) as total_lineas,
        SUM(total_salario_devengado) as total_devengado,
        SUM(COALESCE(descuentos, 0) + COALESCE(contribucion_especial, 0) + COALESCE(ingresos_personales, 0) + COALESCE(otras_deducciones, 0)) as total_deducciones,
        SUM(importe_neto) as total_neto,
        SUM(contribucion_especial) as total_contribucion,
        AVG(total_salario_devengado) as promedio_devengado
    FROM nominas
    WHERE " . implode(' AND ', $where_totales) . "
");
$stmt_totales->execute($params_totales);
$nominas_totales = $stmt_totales->fetch();

// Nóminas automáticas: total por numero_nomina y líneas (base del promedio salarial)
// también filtradas por el período global
$stmt_auto = $pdo->prepare("
    SELECT 
        COUNT(DISTINCT numero_nomina) as total_nominas,
        COUNT(*) as total_lineas,
        AVG(total_salario_devengado) as promedio_devengado
    FROM nominas
    WHERE " . implode(' AND ', $where_totales) . "
      AND tipo_nomina = 'automatica'
");
$stmt_auto->execute($params_totales);
$nominas_automaticas = $stmt_auto->fetch();

// Salario promedio del período filtrado (se muestra en Estadísticas de Personal)
$salario_promedio = (float)($nominas_totales['promedio_devengado'] ?? 0);

// Nóminas por mes (del año del filtro global, meses en español)
$stmt_evol = $pdo->prepare("
    SELECT 
        DATE_FORMAT(periodo_desde, '%Y-%m') as mes,
        YEAR(periodo_desde) as anio,
        MONTH(periodo_desde) as num_mes,
        COUNT(*) as cantidad,
        SUM(total_salario_devengado) as total_devengado,
        SUM(importe_neto) as total_neto,
        SUM(contribucion_especial) as total_contribucion
    FROM nominas
    WHERE estado != 'borrador' AND YEAR(periodo_desde) = ?
    GROUP BY DATE_FORMAT(periodo_desde, '%Y-%m'), YEAR(periodo_desde), MONTH(periodo_desde)
    ORDER BY mes ASC
");
$stmt_evol->execute([$anio_tot_seleccionado]);
$nominas_por_mes_raw = $stmt_evol->fetchAll();

// Procesar nombres de meses en español
$nominas_por_mes = [];
foreach ($nominas_por_mes_raw as $n) {
    $n['mes_nombre'] = nombreMesEspanol($n['num_mes']) . ' ' . $n['anio'];
    $nominas_por_mes[] = $n;
}

// Top 10 empleados con mayor salario
$top_salarios = $pdo->query("
    SELECT t.id, t.nombre_completo, t.codigo, a.nombre_area, e.salario_mensual,
           co.nombre as categoria_nombre
    FROM trabajadores t
    JOIN escalas_salariales e ON t.escala_salarial_id = e.id
    LEFT JOIN areas a ON t.area_id = a.id
    LEFT JOIN categorias_ocupacionales co ON t.categoria_ocupacional_id = co.id
    WHERE " . $sql_periodo_trab . "
    ORDER BY e.salario_mensual DESC
    LIMIT 10
")->fetchAll();

// Distribución salarial por rangos
$rangos_salariales = $pdo->query("
    SELECT 
        CASE 
            WHEN e.salario_mensual < 3000 THEN 'Menos de 3,000'
            WHEN e.salario_mensual BETWEEN 3000 AND 5000 THEN '3,000 - 5,000'
            WHEN e.salario_mensual BETWEEN 5001 AND 7000 THEN '5,001 - 7,000'
            WHEN e.salario_mensual BETWEEN 7001 AND 9000 THEN '7,001 - 9,000'
            WHEN e.salario_mensual > 9000 THEN 'Más de 9,000'
        END as rango,
        COUNT(*) as cantidad,
        SUM(e.salario_mensual) as total_salarios
    FROM trabajadores t
    JOIN escalas_salariales e ON t.escala_salarial_id = e.id
    WHERE " . $sql_periodo_trab . "
    GROUP BY rango
    ORDER BY MIN(e.salario_mensual)
")->fetchAll();

// Años/meses para los gráficos mensuales: los define el filtro global (ver inicio)

// Contribución especial por mes (filtrada por año, meses en español)
$stmt_contribucion_mensual = $pdo->prepare("
    SELECT 
        DATE_FORMAT(periodo_desde, '%Y-%m') as mes,
        YEAR(periodo_desde) as anio,
        MONTH(periodo_desde) as num_mes,
        SUM(contribucion_especial) as total_contribucion,
        COUNT(*) as cantidad_nominas,
        COUNT(DISTINCT trabajador_id) as trabajadores
    FROM nominas
    WHERE estado != 'borrador'
      AND YEAR(periodo_desde) = ?
    GROUP BY DATE_FORMAT(periodo_desde, '%Y-%m'), YEAR(periodo_desde), MONTH(periodo_desde)
    ORDER BY mes ASC
");
$stmt_contribucion_mensual->execute([$anio_tot_seleccionado]);
$contribucion_mensual_raw = $stmt_contribucion_mensual->fetchAll();

// Procesar nombres de meses en español
$contribucion_mensual = [];
foreach ($contribucion_mensual_raw as $c) {
    $c['mes_nombre'] = nombreMesEspanol($c['num_mes']) . ' ' . $c['anio'];
    $contribucion_mensual[] = $c;
}

// Pago de Seguridad Social Patronal (12.5%) por mes, sobre el PAGADO (importe neto).
// Misma lógica que modules/assp.php ($TASA_SEG_SOCIAL = 12.5)
$stmt_patronal_mensual = $pdo->prepare("
    SELECT 
        DATE_FORMAT(periodo_desde, '%Y-%m') as mes,
        YEAR(periodo_desde) as anio,
        MONTH(periodo_desde) as num_mes,
        ROUND(SUM(importe_neto) * (12.5 / 100), 2) as total_patronal,
        COUNT(*) as cantidad_nominas,
        COUNT(DISTINCT trabajador_id) as trabajadores
    FROM nominas
    WHERE estado != 'borrador'
      AND YEAR(periodo_desde) = ?
    GROUP BY DATE_FORMAT(periodo_desde, '%Y-%m'), YEAR(periodo_desde), MONTH(periodo_desde)
    ORDER BY mes ASC
");
$stmt_patronal_mensual->execute([$anio_tot_seleccionado]);
$patronal_mensual_raw = $stmt_patronal_mensual->fetchAll();

// Procesar nombres de meses en español
$patronal_mensual = [];
foreach ($patronal_mensual_raw as $c) {
    $c['mes_nombre'] = nombreMesEspanol($c['num_mes']) . ' ' . $c['anio'];
    $patronal_mensual[] = $c;
}

// Redistribución de montos por mes (tabla montos_distrib) - mismo gráfico que nominas.php#historial_montos
$anio_montos_seleccionado = $anio_tot_seleccionado;
$montos_distrib_por_anio = [];
try {
    $stmt_md = $pdo->query("
        SELECT anio, mes, importe_dis
        FROM montos_distrib
        ORDER BY anio DESC, FIELD(mes, 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre') DESC
    ");
    foreach ($stmt_md->fetchAll() as $m) {
        $montos_distrib_por_anio[$m['anio']][] = ['mes' => $m['mes'], 'importe_dis' => $m['importe_dis']];
    }
} catch (PDOException $e) {
    $montos_distrib_por_anio = [];
}
$montos_distrib_mensual = $montos_distrib_por_anio[$anio_montos_seleccionado] ?? [];
$max_importe_dis = 0;
foreach ($montos_distrib_mensual as $md) {
    $max_importe_dis = max($max_importe_dis, (float)$md['importe_dis']);
}
$mes_masa_nombre = $es_todos_meses ? 'Todos los meses' : ($mes_masa_seleccionado ? nombreMesEspanol($mes_masa_seleccionado) : '');
$etiqueta_masa_periodo = trim(($mes_masa_nombre ? $mes_masa_nombre . ' ' : '') . ($anio_masa_seleccionado ?: ''));

// Resumen de vacaciones pagadas
$vacaciones_pagadas = $pdo->query("
    SELECT 
        SUM(importe_vacaciones) as total_vacaciones_pagadas,
        COUNT(CASE WHEN importe_vacaciones > 0 THEN 1 END) as trabajadores_con_vacaciones,
        SUM(dias_vacaciones_tomados) as total_dias_vacaciones
    FROM nominas
    WHERE estado IN ('procesado', 'pagado', 'cerrado', 'contabilizado')
")->fetch();

// Historial de cierres de nómina
$cierres_nomina = $pdo->query("
    SELECT * FROM cierres_nomina 
    ORDER BY fecha_cierre DESC 
    LIMIT 10
")->fetchAll();

// ============================================
// RESUMEN DE CIERRES REALIZADOS DEL AÑO SELECCIONADO
// A diferencia de $cierres_nomina (que son cuadres por lote), aquí se listan
// los cierres de PERÍODO de cierres_periodo_nomina: uno por mes cerrado y el
// del año completo. Es el mismo criterio que usa el dashboard, y respeta el
// filtro global de año que gobierna este tab.
// ============================================
$cierres_resumen_anio = [
    'cerrados' => 0,
    'revertidos' => 0,
    'total_devengado' => 0.0,
    'total_neto' => 0.0,
    'total_deducciones' => 0.0,
    'total_trabajadores' => 0,
];
$cierres_resumen_anual = null;
$cierres_resumen_filas = [];
try {
    $anio_resumen = (int)$anio_tot_seleccionado;
    foreach (listarCierresNominas($pdo, ['anio' => $anio_resumen]) as $cr) {
        $es_anual = ((int)$cr['tipo'] === 2) || ((int)$cr['periodo_mes'] === 0);
        $mes = (int)$cr['periodo_mes'];

        if ($es_anual) {
            $cierres_resumen_anual = $cr;
        } else {
            $cierres_resumen_filas[$mes] = $cr;
            // Los totales del año se suman solo con los meses: si el año está
            // cerrado, su fila traería los mismos importes y se contarían dos
            // veces.
            if ($cr['estado'] === 'cerrado') {
                $cierres_resumen_anio['cerrados']++;
                $cierres_resumen_anio['total_devengado']   += (float)($cr['total_devengado'] ?? 0);
                $cierres_resumen_anio['total_neto']        += (float)($cr['total_neto'] ?? 0);
                $cierres_resumen_anio['total_deducciones'] += (float)($cr['total_deducciones'] ?? 0);
            } else {
                $cierres_resumen_anio['revertidos']++;
            }
        }
    }
} catch (Throwable $e) {
    // Se conservan los contadores a cero: vaciar el array haria que el card
    // leyera claves inexistentes y soltara avisos por pantalla.
    $cierres_resumen_anual = null;
    $cierres_resumen_filas = [];
}
$cierres_resumen_anual_cerrado = $cierres_resumen_anual
    && ($cierres_resumen_anual['estado'] ?? '') === 'cerrado';

// Fila TOTAL del año. Se suman SOLO los meses cerrados: la fila "Año completo"
// arrastra los mismos importes y sumarla duplicaría el año. Cuando el año está
// cerrado, el total coincide con su fila; cuando no, es la suma de lo que haya
// cerrado hasta la fecha. Los trabajadores NO se suman: es la plantilla
// distincta calculada más abajo.
$cierres_resumen_totales = [
    'filas'          => 0,
    'lotes'          => 0,
    'trabajadores'   => 0,
    'devengado'      => 0.0,
    'deducciones'    => 0.0,
    'neto'           => 0.0,
];
foreach ($cierres_resumen_filas as $fila_tot) {
    if (($fila_tot['estado'] ?? '') !== 'cerrado') {
        continue;
    }
    $cierres_resumen_totales['filas']++;
    $cierres_resumen_totales['lotes']       += (int)($fila_tot['total_lotes'] ?? 0);
    $cierres_resumen_totales['devengado']   += (float)($fila_tot['total_devengado'] ?? 0);
    $cierres_resumen_totales['deducciones'] += (float)($fila_tot['total_deducciones'] ?? 0);
    $cierres_resumen_totales['neto']        += (float)($fila_tot['total_neto'] ?? 0);
}
$cierres_resumen_totales['trabajadores'] = 0; // se rellena tras contar los distinct

// Los trabajadores NO se suman mes a mes: eso contaría a la misma persona
// una vez por cada mes cerrado (231 = 4 meses x ~57) en lugar de la plantilla
// real. Se cuentan las personas DISTINTAS de las nóminas contabilizadas de los
// meses que están cerrados, que es lo que guarda el propio módulo Cierres.
try {
    // Solo los meses CERRADOS: un mes revertido no consolida nada y sus
    // nóminas no forman parte del total del año.
    $mesesCerradosCard = [];
    foreach ($cierres_resumen_filas as $mes_tot => $fila_tot) {
        if (($fila_tot['estado'] ?? '') === 'cerrado') {
            $mesesCerradosCard[] = (int)$mes_tot;
        }
    }
    $st_desc = $pdo->prepare("SELECT COUNT(DISTINCT n.trabajador_id) AS total
                                FROM nominas n
                                WHERE n.estado = 'contabilizado'
                                  AND n.numero_nomina IS NOT NULL
                                  AND YEAR(n.periodo_desde) = ?
                                  AND MONTH(n.periodo_desde) IN (" .
                                  ($mesesCerradosCard
                                     ? implode(',', $mesesCerradosCard)
                                     : '0') . ")");
    $st_desc->execute([(int)$anio_tot_seleccionado]);
    $cierres_resumen_anio['total_trabajadores'] = (int)$st_desc->fetchColumn();
} catch (Throwable $e) {
    $cierres_resumen_anio['total_trabajadores'] = 0;
}
$cierres_resumen_totales['trabajadores'] = $cierres_resumen_anio['total_trabajadores'];

// Masa salarial total
$masa_salarial_total = $pdo->query("
    SELECT SUM(e.salario_mensual) as total
    FROM trabajadores t
    JOIN escalas_salariales e ON t.escala_salarial_id = e.id
    WHERE " . $sql_periodo_trab . "
")->fetchColumn() ?: 0;

// ============================================
// TOTALES POR TIPO DE NÓMINA - POR AÑO
// (misma lógica que el dashboard)
// ============================================
$totales_por_tipo = [];
$totales_generales = [
    'devengado' => 0,
    'deducciones' => 0,
    'neto' => 0,
    'contribucion' => 0,
    'vacaciones' => 0,
    'registros' => 0,
    'nominas' => 0,
    'trabajadores' => 0
];
$ultimo_anio_label = $anio_tot_seleccionado;
try {
    $stmt_anio = $pdo->prepare("
        SELECT 
            tipo_nomina,
            COUNT(DISTINCT numero_nomina) as cantidad_nominas,
            COUNT(DISTINCT trabajador_id) as cantidad_trabajadores,
            COUNT(*) as cantidad_registros,
            SUM(total_salario_devengado) as sum_devengado,
            SUM(total_deducciones) as sum_deducciones,
            SUM(importe_neto) as sum_neto,
            SUM(contribucion_especial) as sum_contribucion,
            SUM(importe_vacaciones) as sum_vacaciones
        FROM nominas
        WHERE estado != 'borrador'
          AND YEAR(periodo_desde) = ?
        GROUP BY tipo_nomina
        ORDER BY tipo_nomina ASC
    ");
    $stmt_anio->execute([$anio_tot_seleccionado]);
    $totales_por_tipo = $stmt_anio->fetchAll();

    foreach ($totales_por_tipo as $t) {
        $totales_generales['devengado'] += floatval($t['sum_devengado']);
        $totales_generales['deducciones'] += floatval($t['sum_deducciones']);
        $totales_generales['neto'] += floatval($t['sum_neto']);
        $totales_generales['contribucion'] += floatval($t['sum_contribucion']);
        $totales_generales['vacaciones'] += floatval($t['sum_vacaciones']);
        $totales_generales['registros'] += intval($t['cantidad_registros']);
        $totales_generales['nominas'] += intval($t['cantidad_nominas']);
        $totales_generales['trabajadores'] += intval($t['cantidad_trabajadores']);
    }
} catch (PDOException $e) {
    $totales_por_tipo = [];
    $totales_generales = [
        'devengado' => 0,
        'deducciones' => 0,
        'neto' => 0,
        'contribucion' => 0,
        'vacaciones' => 0,
        'registros' => 0,
        'nominas' => 0,
        'trabajadores' => 0
    ];
    $anio_tot_seleccionado = (int)date('Y');
    $ultimo_anio_label = '';
}

// ============================================
// TOTALES POR TIPO DE NÓMINA - POR MES
// (misma lógica que el dashboard)
// ============================================
$totales_por_tipo_mes = [];
$totales_generales_mes = [
    'devengado' => 0,
    'deducciones' => 0,
    'neto' => 0,
    'contribucion' => 0,
    'vacaciones' => 0,
    'registros' => 0,
    'nominas' => 0,
    'trabajadores' => 0
];
$mes_tot_seleccionado = $num_mes_seleccionado;
try {
    if ($es_todos_meses) {
        $totales_por_tipo_mes = $totales_por_tipo;
        $totales_generales_mes = $totales_generales;
    } elseif ($mes_tot_seleccionado) {
        $anio_mes = $anio_tot_seleccionado;
        $num_mes = $mes_tot_seleccionado;

        $stmt_mes = $pdo->prepare("
            SELECT 
                tipo_nomina,
                COUNT(DISTINCT numero_nomina) as cantidad_nominas,
                COUNT(DISTINCT trabajador_id) as cantidad_trabajadores,
                COUNT(*) as cantidad_registros,
                SUM(total_salario_devengado) as sum_devengado,
                SUM(total_deducciones) as sum_deducciones,
                SUM(importe_neto) as sum_neto,
                SUM(contribucion_especial) as sum_contribucion,
                SUM(importe_vacaciones) as sum_vacaciones
            FROM nominas
            WHERE estado != 'borrador'
              AND YEAR(periodo_desde) = ?
              AND MONTH(periodo_desde) = ?
            GROUP BY tipo_nomina
            ORDER BY tipo_nomina ASC
        ");
        $stmt_mes->execute([$anio_mes, $num_mes]);
        $totales_por_tipo_mes = $stmt_mes->fetchAll();

        foreach ($totales_por_tipo_mes as $t) {
            $totales_generales_mes['devengado'] += floatval($t['sum_devengado']);
            $totales_generales_mes['deducciones'] += floatval($t['sum_deducciones']);
            $totales_generales_mes['neto'] += floatval($t['sum_neto']);
            $totales_generales_mes['contribucion'] += floatval($t['sum_contribucion']);
            $totales_generales_mes['vacaciones'] += floatval($t['sum_vacaciones']);
            $totales_generales_mes['registros'] += intval($t['cantidad_registros']);
            $totales_generales_mes['nominas'] += intval($t['cantidad_nominas']);
            $totales_generales_mes['trabajadores'] += intval($t['cantidad_trabajadores']);
        }
    }
} catch (PDOException $e) {
    $totales_por_tipo_mes = [];
    $totales_generales_mes = [
        'devengado' => 0,
        'deducciones' => 0,
        'neto' => 0,
        'contribucion' => 0,
        'vacaciones' => 0,
        'registros' => 0,
        'nominas' => 0,
        'trabajadores' => 0
    ];
    $mes_tot_seleccionado = '';
    $ultimo_mes_label = '';
}

$ultimas_bajas = $pdo->query("
    SELECT t.id, t.nombre_completo, t.fecha_baja, t.foto_ruta, t.fecha_alta, t.ci, a.nombre_area
    FROM trabajadores t
    LEFT JOIN areas a ON t.area_id = a.id
    WHERE t.fecha_baja IS NOT NULL
      AND t.fecha_baja >= '" . $fecha_ini_periodo . "'
      AND t.fecha_baja <= '" . $fecha_fin_periodo . "'
    ORDER BY t.fecha_baja DESC
    LIMIT 10
")->fetchAll();

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <?php include '../includes/theme_early.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <link rel="stylesheet" href="/responsive-global.css">
    <title><?php echo htmlspecialchars($config_empresa['nombre_empresa']); ?> | Reportes Estadísticos</title>
    <link rel="icon" type="image/x-icon" href="../../images/favicons/nominas.ico">
    
    <link rel="stylesheet" href="../css/font-awesome6.4.0/css/all.min.css">
    <link href="../css/bootstrap5.3.0/bootstrap.min.css" rel="stylesheet">
    <link href="../css/datatables/1.13.6/jquery.dataTables.min.css" rel="stylesheet">
    <link href="../css/sweetalert2.min.css" rel="stylesheet">
    <script src="../js/chart.js"></script>
    
<style>
        * { margin:0; padding:0; box-sizing: border-box; }
        body { font-family: 'Inter', 'Segoe UI', -apple-system, BlinkMacSystemFont, sans-serif; background: var(--bg); overflow-x: hidden; color: #ffffff; }

        /* Windows 11 Acrylic Background */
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

        /* Glassmorphism Effect */
        .glass-card {
            background: var(--panel-2); backdrop-filter: blur(0.625rem);
            border: 0.0625rem solid rgba(255, 255, 255, 0.06); border-radius: 0.75rem;
            transition: all 0.3s cubic-bezier(0.2, 0.9, 0.4, 1.1);
        }
        .glass-card:hover { transform: translateY(-0.125rem); background: var(--panel-2); border-color: rgba(0, 120, 212, 0.3); box-shadow: 0 0.5rem 2rem rgba(0, 0, 0, 0.3); }

        /* Stats Cards */
        .stat-card {
            background: linear-gradient(135deg, var(--panel-2), var(--panel));
            border-radius: 1rem; padding:1rem; border: 0.0625rem solid rgba(255, 255, 255, 0.08);
            transition: all 0.3s ease;
        }
        .stat-card:hover { transform: translateY(-0.1875rem); border-color: rgba(96, 165, 250, 0.3); }
        .stat-icon { width:3rem; height:3rem; border-radius: 0.75rem; display: flex; align-items: center; justify-content: center; font-size:1.5rem; }
        .stat-value { font-size:1.8rem; font-weight: 700; line-height:1.2; }
        .stat-label { font-size:0.75rem; color: rgba(255, 255, 255, 0.6); text-transform: uppercase; letter-spacing:0.0312rem; }

        /* Progress Bar */
        .progress-custom { height:0.5rem; background: rgba(255, 255, 255, 0.1); border-radius: 0.25rem; overflow: hidden; }
        .progress-custom-bar { height:100%; border-radius: 0.25rem; transition: width 0.5s ease; }

        /* Main Container */
        .main-container { margin-left:16.25rem; transition: all 0.3s ease; min-height:100vh; padding:1.25rem; }
        .main-container.expanded { margin-left:5rem; }

        /* Sidebar Windows 11 Style */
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

        /* Top Bar Windows 11 */
        .win-topbar {
            background: var(--panel); backdrop-filter: blur(1.25rem); border-radius: 1rem;
            padding:0.75rem 1.5rem; margin-bottom:1.5rem; border: 0.0625rem solid rgba(255, 255, 255, 0.06);
            display: flex; justify-content: space-between; align-items: center;
            z-index: 100 !important; position: relative !important;
        }
        .sidebar-toggle { background: rgba(255, 255, 255, 0.05); border: none; color: white; width:2.5rem; height:2.5rem; border-radius: 0.75rem; cursor: pointer; transition: all 0.2s; }
        .sidebar-toggle:hover { background: rgba(255, 255, 255, 0.1); transform: scale(1.02); }
        .page-title h1 { font-size:1.5rem; font-weight: 600; margin:0; }
        .page-title p { font-size:0.8rem; color: rgba(255, 255, 255, 0.5); margin:0.25rem 0 0; }

        /* User Menu & Dropdowns */
        .user-menu { display: flex; align-items: center; gap:1rem; }
        .user-avatar { width:2.5rem; height:2.5rem; background: linear-gradient(135deg, #3b82f6, #8b5cf6); border-radius: 50%; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s; position: relative; z-index: 1050 !important; }
        .user-avatar:hover { transform: scale(1.05); }
        .dropdown-menu { z-index: 1050 !important; position: absolute !important; }
        .user-menu .dropdown { position: relative !important; z-index: 1050 !important; }
        .dropdown-menu-win {
            background: rgba(32, 32, 40, 0.98) !important; backdrop-filter: blur(1.25rem) !important;
            border: 0.0625rem solid rgba(255, 255, 255, 0.15) !important; border-radius: 0.75rem !important;
            padding:0.5rem !important; box-shadow: 0 0.5rem 2rem rgba(0, 0, 0, 0.4) !important;
        }
        .dropdown-menu-win .dropdown-item { color: #ffffff !important; border-radius: 0.5rem !important; padding:0.625rem 1rem !important; font-size:0.9rem !important; }
        .dropdown-menu-win .dropdown-item:hover { background: rgba(var(--accent-rgb), 0.2) !important; color: #ffffff !important; }
        .dropdown-menu-win .dropdown-item.text-danger:hover { background: rgba(239, 68, 68, 0.2) !important; }
        .dropdown-menu-win .dropdown-divider { border-color: rgba(148, 163, 184, 0.35) !important; border-top-width: 0.0625rem !important; opacity: 1 !important; margin:0.5rem 0.25rem !important; }
        .dropdown-menu-win .dropdown-item-text { color: rgba(255, 255, 255, 0.8) !important; }
        .dropdown-menu-win .dropdown-item small { font-size:0.65rem; color: rgba(255,255,255,0.6) !important; }
.dropdown-menu-win .dropdown-item:hover small { color: #ffffff !important; }
        /* Text visibility overrides */
        .text-muted { color: rgba(255, 255, 255, 0.65) !important; }
        small, .small { color: rgba(255, 255, 255, 0.7); }
        hr { opacity: 1 !important; border-color: rgba(148, 163, 184, 0.25) !important; }
        
        /* Botones Windows 11 */
        .btn-win {
            background: rgba(255, 255, 255, 0.08); border: 0.0625rem solid rgba(255, 255, 255, 0.1);
            border-radius: 0.625rem; color: white; font-size:0.85rem; transition: all 0.2s;
            cursor: pointer; padding:0.5rem 1rem; display: inline-flex; align-items: center; gap:0.5rem;
        }
        .btn-win:hover { background: rgba(0, 120, 212, 0.6); border-color: #0078d4; transform: translateY(-0.0625rem); color: white; }
        /* .btn-win-primary: base y hover definidos en el sistema de temas (user_menu.php) */
        .btn-win-sm { padding:0.25rem 0.75rem; font-size:0.75rem; color: #ffffff !important; }
        .btn-win-sm:hover { color: #ffffff !important; }

        /* Formularios */
        .form-label { color: rgba(255, 255, 255, 0.85); font-size:0.8rem; font-weight: 500; margin-bottom:0.375rem; }
        .form-select, .form-control {
            background: var(--panel); border: 0.0625rem solid rgba(255, 255, 255, 0.1);
            border-radius: 0.625rem; color: #ffffff; padding:0.5rem 0.75rem; font-size:0.85rem;
        }
        .form-select:focus, .form-control:focus {
            background: var(--panel); border-color: #60a5fa; outline: none;
            box-shadow: 0 0 0 0.125rem rgba(96, 165, 250, 0.2);
        }

        /* Tablas */
        .table-dark, .table-dark td, .table-dark th { color: #ffffff; }
        .table-dark td small, .table-dark th small { color: rgba(255, 255, 255, 0.7); }
        .table-responsive { overflow-x: auto; }

        /* Donut Chart */
        .donut-container { position: relative; width:11.25rem; margin:0 auto; }
        .donut-center {
            position: absolute; top:50%; left:50%; transform: translate(-50%, -50%);
            text-align: center;
        }
        .donut-center .total { font-size:2rem; font-weight: 700; color: #60a5fa; }
        .donut-center .label { font-size:0.7rem; color: rgba(255, 255, 255, 0.6); }

        /* Date Badge */
        .date-badge { background: rgba(255, 255, 255, 0.08); padding:0.5rem 1rem; border-radius: 0.75rem; font-size:0.85rem; }
        #liveClock { display: inline-block; min-width:5.3125rem; text-align: center; font-variant-numeric: tabular-nums; letter-spacing:0.0312rem; }

        /* Charts */
        .chart-container { height:18.75rem; position: relative; }
        canvas { max-height:15.625rem; width:100% !important; }

        /* Tabs */
        .nav-tabs-custom { border-bottom: 0.0625rem solid var(--border); }
        .nav-tabs-custom .nav-link {
            color: var(--muted); border: none; padding:0.625rem 1.25rem;
            transition: all 0.2s; background: transparent;
        }
        .nav-tabs-custom .nav-link:hover { color: var(--blue); background: rgba(96, 165, 250, 0.1); }
        .nav-tabs-custom .nav-link.active {
            color: var(--blue); border-bottom: 0.125rem solid var(--blue); background: transparent;
        }

        /* Badges */
        .badge-custom { padding:0.25rem 0.625rem; border-radius: 1.25rem; font-size:0.7rem; font-weight: 500; }
        .badge-success { background: rgba(var(--color-success-rgb), 0.2); color: var(--color-success); border: 0.0625rem solid rgba(var(--color-success-rgb), 0.3); }
        .badge-warning { background: rgba(245, 158, 11, 0.2); color: #f59e0b; border: 0.0625rem solid rgba(245, 158, 11, 0.3); }
        .badge-info { background: rgba(59, 130, 246, 0.2); color: #60a5fa; border: 0.0625rem solid rgba(59, 130, 246, 0.3); }
        .badge-danger { background: rgba(239, 68, 68, 0.2); color: #ef4444; border: 0.0625rem solid rgba(239, 68, 68, 0.3); }

        /* Animations */
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(1.25rem); } to { opacity: 1; transform: translateY(0); } }
        .fade-in-up { animation: fadeInUp 0.5s ease-out forwards; }

        /* Scrollbar */
        ::-webkit-scrollbar { width:0.5rem; height:0.5rem; }
        ::-webkit-scrollbar-track { background: rgba(255, 255, 255, 0.05); border-radius: 0.625rem; }
        ::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.2); border-radius: 0.625rem; }
        ::-webkit-scrollbar-thumb:hover { background: rgba(255, 255, 255, 0.3); }

        /* Select personalizado */
        .form-select {
            appearance: none !important;
            -webkit-appearance: none !important;
            -moz-appearance: none !important;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2360a5fa' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E") !important;
            background-repeat: no-repeat !important;
            background-position: right 1rem center !important;
            background-size: 1rem !important;
            padding-right:2.5rem !important;
        }
/* Efecto hover para fotos de bajas */
.foto-baja {
    width:2.5rem;
    height:2.5rem;
    object-fit: cover;
    border-radius: 50%;
    transition: transform 0.3s ease, box-shadow 0.3s ease;
    cursor: pointer;
}
.foto-baja:hover {
    transform: scale(3.5);
    box-shadow: 0 0 1.25rem rgba(96, 165, 250, 0.5);
    z-index: 1000;
    position: relative;
}
/* Enlace de la foto de baja (sin subrayado) */
.foto-baja-link {
    text-decoration: none;
    display: inline-block;
}
/* Avatar por defecto cuando el trabajador no tiene foto */
.foto-baja-placeholder {
    width:2.5rem;
    height:2.5rem;
    background: #333;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-size:1rem;
    transition: transform 0.3s ease;
    cursor: pointer;
    margin:0 auto;
}
.foto-baja-placeholder:hover {
    transform: scale(3.5);
    box-shadow: 0 0 1.25rem rgba(96, 165, 250, 0.5);
    z-index: 1000;
    position: relative;
}
[data-theme="light"] .foto-baja-placeholder {
    background: #e2e8f0;
    color: #64748b;
    border: 0.0625rem solid rgba(0, 0, 0, 0.08);
}
/* Efecto hover para nombres de bajas */
.nombre-baja {
    color: #60a5fa;
    text-decoration: none;
    transition: color 0.2s, text-decoration 0.2s;
    cursor: pointer;
}
.nombre-baja:hover {
    color: #a78bfa;
    text-decoration: underline;
}
/* ============================================ */
/* RESPONSIVE REPORTES (PC / TABLET / MÓVIL)    */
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

    /* Grupo de botones de reporte: reducir */
    #btnPrintReport {
        font-size: 0.75rem !important;
        padding: 0.4rem 0.75rem !important;
    }

    /* Tarjetas stats en 3 columnas */
    .row.g-3 > .col {
        flex: 1 1 calc(33.333% - 0.5rem) !important;
        max-width: calc(33.333% - 0.5rem);
    }
    .stat-value { font-size: 1.5rem !important; }

    /* Ajustar columnas md a algo intermedio */
    .row.g-3 > .col-md-3 { flex: 1 1 calc(50% - 0.5rem); max-width: calc(50% - 0.5rem); }
    .row.g-3 > .col-md-4 { flex: 1 1 calc(50% - 0.5rem); max-width: calc(50% - 0.5rem); }
    .row.g-3 > .col-md-5 { flex: 1 1 100%; max-width: 100%; }
    .row.g-3 > .col-md-6 { flex: 1 1 100%; max-width: 100%; }
    .row.g-3 > .col-md-12 { flex: 1 1 100%; max-width: 100%; }

    /* Tabs */
    .nav-tabs-custom .nav-link {
        padding: 0.5rem 0.875rem;
        font-size: 0.82rem;
    }

    /* Chart container */
    .chart-container { height: 15rem; }

    /* Donut */
    .donut-container { width: 9.375rem; }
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
    .win-topbar .page-title > p {
        display: none;
    }

    .sidebar-toggle {
        width: 2.25rem;
        height: 2.25rem;
        flex-shrink: 0;
    }

    /* ---------- BOTONES DE EXPORTACIÓN DEL TOPBAR ---------- */
    /* El botón "Imprimir Reporte General" se hace más compacto */
    .win-topbar .btn-group {
        width: 100%;
        margin-left: 0 !important;
        grid-column: 1 / -1;
        justify-content: stretch;
    }
    .win-topbar .btn-group .btn-export-main,
    #btnPrintReport {
        flex: 1;
        justify-content: center;
        font-size: 0.78rem !important;
        padding: 0.45rem 0.75rem !important;
    }

    /* ---------- TABS ---------- */
    .nav-tabs-custom {
        flex-wrap: nowrap;
        overflow-x: auto;
        overflow-y: hidden;
        -webkit-overflow-scrolling: touch;
        padding-bottom: 0.25rem;
    }
    .nav-tabs-custom::-webkit-scrollbar { height: 0.25rem; }
    .nav-tabs-custom .nav-item {
        flex-shrink: 0;
    }
    .nav-tabs-custom .nav-link {
        padding: 0.5rem 0.75rem;
        font-size: 0.78rem;
        white-space: nowrap;
    }

    /* ---------- TARJETAS STATS: 2 columnas ---------- */
    .row.g-3 {
        --bs-gutter-x: 0.5rem;
        --bs-gutter-y: 0.5rem;
    }
    .row.g-3 > .col {
        flex: 1 1 calc(50% - 0.25rem) !important;
        max-width: calc(50% - 0.25rem);
    }
    .row.g-3 > .col-md-3,
    .row.g-3 > .col-md-4,
    .row.g-3 > .col-md-5,
    .row.g-3 > .col-md-6,
    .row.g-3 > .col-md-12 {
        flex: 1 1 100% !important;
        max-width: 100% !important;
    }
    .stat-card {
        padding: 0.75rem !important;
        border-radius: 0.75rem;
    }
    .stat-value { font-size: 1.35rem !important; }
    .stat-label { font-size: 0.65rem !important; }
    .stat-icon {
        width: 2.25rem !important;
        height: 2.25rem !important;
        font-size: 1.15rem !important;
    }

    /* ---------- GLASS CARD ---------- */
    .glass-card {
        padding: 0.875rem !important;
        border-radius: 0.75rem;
    }
    .glass-card.p-4 {
        padding: 0.875rem !important;
    }
    .glass-card h6 {
        font-size: 0.85rem !important;
    }
    .glass-card h6 i { font-size: 0.85rem; }

    /* ---------- DONUT ---------- */
    .donut-container {
        width: 8.75rem !important;
        margin: 0 auto 0.75rem;
    }
    .donut-center .total { font-size: 1.5rem; }
    .donut-center .label { font-size: 0.62rem; }

    /* ---------- CHARTS ---------- */
    .chart-container {
        height: 13rem;
        margin-bottom: 0.5rem;
    }
    canvas { max-height: 13rem; }

    /* ---------- TABLAS ---------- */
    .table-responsive {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        position: relative;
        border-radius: 0.5rem;
        margin-bottom: 0.5rem;
    }
    .table-dark {
        font-size: 0.72rem !important;
    }
    .table-dark th,
    .table-dark td {
        padding: 0.4rem 0.5rem !important;
        white-space: nowrap;
    }
    .table-sm th,
    .table-sm td {
        padding: 0.35rem 0.4rem !important;
    }

    /* Indicador de scroll horizontal */
    .table-responsive.has-scroll::after {
        content: '⟷ Desliza';
        position: absolute;
        right: 0.5rem;
        bottom: 0.25rem;
        font-size: 0.6rem;
        color: rgba(255, 255, 255, 0.35);
        background: rgba(0, 0, 0, 0.35);
        padding: 0.1rem 0.4rem;
        border-radius: 0.75rem;
        pointer-events: none;
    }

    /* ---------- BADGES ---------- */
    .badge-custom {
        font-size: 0.62rem;
        padding: 0.1875rem 0.5rem;
    }
    .badge {
        font-size: 0.65rem;
    }

    /* ---------- FORMULARIOS (filtros dentro de las tablas) ---------- */
    .glass-card form.d-flex {
        flex-wrap: wrap;
        width: 100%;
        gap: 0.375rem !important;
    }
    .glass-card form.d-flex .form-select-sm {
        font-size: 0.78rem;
        padding: 0.35rem 0.625rem;
        padding-right: 2.25rem !important;
    }

    /* Header de las secciones de totales: título + filtros */
    .glass-card > .d-flex.flex-wrap.align-items-center.justify-content-between {
        flex-direction: column;
        align-items: stretch !important;
        gap: 0.5rem !important;
    }

    /* ---------- TABLA DE BAJAS: ajustar foto hover ---------- */
    .foto-baja:hover,
    .foto-baja-placeholder:hover {
        transform: scale(2.2);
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

    /* ---------- BOTÓN PNG de los gráficos ---------- */
    .btn-win-sm {
        font-size: 0.7rem;
        padding: 0.25rem 0.625rem;
    }
}

/* ---------- MÓVIL PEQUEÑO (≤ 480px) ---------- */
@media (max-width: 480px) {
    .main-container {
        padding: 0.4rem !important;
    }
    .glass-card {
        padding: 0.75rem !important;
    }
    .page-title h1 {
        font-size: 0.85rem !important;
        max-width: 55vw;
    }
    .win-topbar {
        padding: 0.4rem 0.5rem !important;
    }

    /* Stats en 1 columna si es necesario */
    .row.g-3 > .col {
        flex: 1 1 100% !important;
        max-width: 100% !important;
    }
    .stat-value { font-size: 1.25rem !important; }

    /* Tabs más compactos */
    .nav-tabs-custom .nav-link {
        padding: 0.4rem 0.625rem;
        font-size: 0.72rem;
    }

    /* Charts más pequeños */
    .chart-container { height: 11rem; }
    canvas { max-height: 11rem; }

    /* Donut más pequeño */
    .donut-container { width: 7.5rem !important; }
    .donut-center .total { font-size: 1.25rem; }

    /* Tablas ultra compactas */
    .table-dark {
        font-size: 0.65rem !important;
    }
    .table-dark th,
    .table-dark td {
        padding: 0.3rem 0.35rem !important;
    }

    /* Badges */
    .badge-custom {
        font-size: 0.58rem;
        padding: 0.125rem 0.375rem;
    }

    /* Botón PNG */
    .btn-win-sm {
        font-size: 0.65rem;
        padding: 0.1875rem 0.5rem;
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
    .chart-container { height: 12rem; }
    canvas { max-height: 12rem; }
    .row.g-3 > .col {
        flex: 1 1 calc(25% - 0.375rem) !important;
        max-width: calc(25% - 0.375rem);
    }
}

/* ---------- AJUSTE DEL RELOJ ---------- */
@media (max-width: 768px) {
    #liveClock {
        min-width: 4.5rem;
        font-size: 0.8rem;
    }
    .date-badge {
        padding: 0.375rem 0.625rem;
        font-size: 0.78rem;
    }
}

@media (max-width: 480px) {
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
    </style>
</head>
<body>

<div class="win11-bg"></div>

<?php include '../includes/sidebar.php'; ?>

<div class="main-container" id="mainContainer">
    <!-- Top Bar -->
    <div class="win-topbar fade-in-up">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" id="sidebarToggleBtn">
                <i class="fas fa-bars"></i>
            </button>
            <div class="page-title">
                <h1><i class="fas fa-chart-pie me-2" style="color: #60a5fa;"></i>Reportes Estadísticos</h1>
                <p><i class="fas fa-chart-line me-1"></i> Análisis completo de RRHH y Finanzas</p>
            </div>
        </div>
            <!-- NUEVO: Botón de Impresión de Reporte Ejecutivo + Exportación -->
            <div class="btn-group ms-3" role="group" aria-label="Acciones de Reporte General">
                <button class="btn-win btn-win-primary" id="btnPrintReport" title="Imprimir reporte general" data-tooltip="Imprimir reporte general" data-tooltip-theme="primary">
                    <i class="fas fa-print me-2"></i>Imprimir Reporte General
                </button>
                <button type="button" class="btn-win btn-win-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" title="Exportar Reporte General" data-tooltip="Exportar Reporte General" data-tooltip-theme="primary">
                    <span class="visually-hidden">Exportar</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end dropdown-menu-win" id="exportReportMenu">
                    <li><a class="dropdown-item" href="#" id="btnExportWord" title="Exportar a Word" data-tooltip="Exportar a Word" data-tooltip-theme="info"><i class="fas fa-file-word me-2" style="color: #2b579a;"></i>Exportar a Word</a></li>
                    <li><a class="dropdown-item" href="#" id="btnExportExcel" title="Exportar a Excel" data-tooltip="Exportar a Excel" data-tooltip-theme="success"><i class="fas fa-file-excel me-2" style="color: #21a366;"></i>Exportar a Excel</a></li>
                    <li><a class="dropdown-item" href="#" id="btnExportPdf" title="Exportar a PDF" data-tooltip="Exportar a PDF" data-tooltip-theme="danger"><i class="fas fa-file-pdf me-2" style="color: #f40f02;"></i>Exportar a PDF</a></li>
                </ul>
            </div>
   <?php include '../includes/user_menu.php'; ?>
	
	</div>

    <!-- TABS NAVEGACIÓN -->
    <ul class="nav nav-tabs-custom mb-4 fade-in-up" id="reporteTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="personal-tab" data-bs-toggle="tab" data-bs-target="#personal" type="button" role="tab">
                <i class="fas fa-users me-2"></i>Estadísticas de Personal
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="financiero-tab" data-bs-toggle="tab" data-bs-target="#financiero" type="button" role="tab">
                <i class="fas fa-chart-line me-2"></i>Estadísticas Financieras
            </button>
        </li>
    </ul>

    <!-- FILTRO GLOBAL AÑO / MES (fuera de los tabs; gobierna todas las consultas financieras) -->
    <div class="glass-card p-3 mb-4 fade-in-up">
        <form method="GET" class="d-flex flex-wrap align-items-end gap-3">
            <div>
                <label for="sel_anio_global" class="form-label mb-1" style="font-size:0.8rem; color: #94a3b8;">Año</label>
                <select name="anio" id="sel_anio_global" class="form-select form-select-sm" style="background: var(--panel); border: 0.0625rem solid rgba(255,255,255,0.15); color: var(--txt); width:auto; border-radius: 0.5rem; padding-right:2.5rem;" title="Seleccionar año" data-tooltip="Seleccionar año" data-tooltip-theme="primary">
                    <?php foreach ($anios_disponibles as $ano): ?>
                    <option value="<?php echo (int)$ano; ?>" <?php echo ((int)$anio_tot_seleccionado === (int)$ano) ? 'selected' : ''; ?>><?php echo (int)$ano; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="sel_mes_global" class="form-label mb-1" style="font-size:0.8rem; color: #94a3b8;">Mes</label>
                <select name="mes" id="sel_mes_global" class="form-select form-select-sm" style="background: var(--panel); border: 0.0625rem solid rgba(255,255,255,0.15); color: var(--txt); width:auto; border-radius: 0.5rem; padding-right:2.5rem;" title="Seleccionar mes (TODOS = suma del año completo; Más reciente = último mes con datos)" data-tooltip="Seleccionar mes" data-tooltip-theme="primary">
                    <option value="todos" <?php echo $es_todos_meses ? 'selected' : ''; ?>>TODOS</option>
                    <option value="reciente" <?php echo (!$es_todos_meses && ($mes_get === 'reciente' || $mes_get === '')) ? 'selected' : ''; ?>>Más reciente</option>
                    <?php foreach ($meses_disponibles as $num_mes): ?>
                    <option value="<?php echo (int)$num_mes; ?>" <?php echo (!$es_todos_meses && $mes_get !== '' && $mes_get !== 'reciente' && (int)$mes_tot_seleccionado === (int)$num_mes) ? 'selected' : ''; ?>><?php echo nombreMesEspanol($num_mes); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn-win btn-win-sm" title="Filtrar todas las consultas por el período seleccionado" data-tooltip="Filtrar por período" data-tooltip-theme="primary">
                <i class="fas fa-filter me-1"></i>Filtrar
            </button>
            <?php if ($aviso_periodo_reporte !== ''): ?>
            <span class="badge align-self-end"
                  style="background: rgba(245,158,11,0.15); color: var(--warning, #fbbf24); border: 0.0625rem solid var(--warning, #fbbf24); font-size:0.72rem; padding: 0.55rem 0.7rem;"
                  title="<?php echo htmlspecialchars($aviso_periodo_reporte); ?>"
                  data-tooltip="<?php echo htmlspecialchars($aviso_periodo_reporte); ?>" data-tooltip-theme="warning">
                <i class="fas fa-lock me-1"></i><?php echo htmlspecialchars($aviso_periodo_reporte_corto); ?>
            </span>
            <?php endif; ?>
        </form>
    </div>

    <div class="tab-content">
        <!-- TAB 1: ESTADÍSTICAS DE PERSONAL -->
        <div class="tab-pane fade show active" id="personal" role="tabpanel">
<!-- Tarjetas Rápidas con la nueva métrica de Bajas del Año -->
            <div class="row g-3 mb-4 fade-in-up">
                <div class="col">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-start">
                            <div><div class="stat-value text-info"><?php echo $total_activos; ?></div><div class="stat-label">Activos</div></div>
                            <div class="stat-icon" style="background: rgba(96, 165, 250, 0.15);"><i class="fas fa-user-check" style="color: #60a5fa;"></i></div>
                        </div>
                        <div class="progress-custom mt-2"><div class="progress-custom-bar" style="width:100%; background: #60a5fa;"></div></div>
                    </div>
                </div>
                <div class="col">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-start">
                            <div><div class="stat-value text-warning"><?php echo $total_inactivos; ?></div><div class="stat-label">Inactivos (Histórico)</div></div>
                            <div class="stat-icon" style="background: rgba(245, 158, 11, 0.15);"><i class="fas fa-user-slash" style="color: #f59e0b;"></i></div>
                        </div>
                    </div>
                </div>
                <!-- NUEVO: Tarjeta de Bajas del Año -->
                <div class="col">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-start">
                            <div><div class="stat-value text-danger"><?php echo $bajas_del_anio; ?></div><div class="stat-label"><?php echo $es_todos_meses ? 'Bajas del Año' : 'Bajas del Mes'; ?></div></div>
                            <div class="stat-icon" style="background: rgba(239, 68, 68, 0.15);"><i class="fas fa-user-minus" style="color: #ef4444;"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-start">
                            <div><div class="stat-value text-success"><?php echo number_format($salario_promedio, 0); ?></div><div class="stat-label">Salario Promedio</div></div>
                            <div class="stat-icon" style="background: rgba(var(--color-success-rgb), 0.15);"><i class="fas fa-dollar-sign" style="color: var(--color-success);"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-start">
                            <div><div class="stat-value text-danger"><?php echo $vacaciones_excedidas; ?>  Trab.</div><div class="stat-label">Vac. Excedidas</div></div>
                            <div class="stat-icon" style="background: rgba(239, 68, 68, 0.15);"><i class="fas fa-umbrella-beach" style="color: #ef4444;"></i></div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Género y Antigüedad -->
            <div class="row g-3 mb-4 fade-in-up">
                <div class="col-md-5">
                    <div class="glass-card p-4 h-100">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <h6 class="mb-0"><i class="fas fa-venus-mars me-2" style="color: #a78bfa;"></i> Distribución por Género <span><?php echo htmlspecialchars($ultimo_mes_label); ?></span></h6>
                            <button class="btn-win btn-win-sm" onclick="exportarGeneroPNG()" title="Exportar gráfico a PNG" data-tooltip="Exportar gráfico a PNG" data-tooltip-theme="info"><i class="fas fa-download me-1"></i> PNG</button>
                        </div>
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <div class="donut-container">
                                    <canvas id="generoChart" width="180" height="180" style="width:11.25rem; height:11.25rem;"></canvas>
                                    <div class="donut-center">
                                        <div class="total"><?php echo $total_genero; ?></div>
                                        <div class="label">Total</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3"><div class="d-flex justify-content-between"><span><i class="fas fa-mars me-2" style="color:#3b82f6;"></i> Masculino</span><span class="fw-bold"><?php echo $hombres; ?> (<?php echo $total_genero > 0 ? round(($hombres / $total_genero) * 100, 1) : 0; ?>%)</span></div><div class="progress-custom mt-1"><div class="progress-custom-bar" style="width:<?php echo $total_genero > 0 ? ($hombres / $total_genero) * 100 : 0; ?>%; background: #3b82f6;"></div></div></div>
                                <div><div class="d-flex justify-content-between"><span><i class="fas fa-venus me-2" style="color:#ec489a;"></i> Femenino</span><span class="fw-bold"><?php echo $mujeres; ?> (<?php echo $total_genero > 0 ? round(($mujeres / $total_genero) * 100, 1) : 0; ?>%)</span></div><div class="progress-custom mt-1"><div class="progress-custom-bar" style="width:<?php echo $total_genero > 0 ? ($mujeres / $total_genero) * 100 : 0; ?>%; background: #ec489a;"></div></div></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="glass-card p-4 h-100 text-center">
                        <h6 class="mb-3"><i class="fas fa-clock me-2" style="color: #f59e0b;"></i> Antigüedad</h6>
                        <div class="stat-value text-warning" style="font-size:2.5rem;"><?php echo $antiguedad_promedio; ?></div>
                        <div class="stat-label">años en la empresa</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="glass-card p-4 h-100">
                        <h6 class="mb-3"><i class="fas fa-file-signature me-2" style="color: var(--color-success);"></i> Tipo de Contrato</h6>
                        <?php foreach ($contratos_stats as $c): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between"><span><?php echo $c['tipo_contrato'] == 'Indeterminado' ? '♾️' : ($c['tipo_contrato'] == 'Determinado' ? '📅' : '🔍'); ?> <?php echo $c['tipo_contrato']; ?></span><span class="fw-bold"><?php echo $c['total']; ?> (<?php echo $total_activos > 0 ? round(($c['total'] / $total_activos) * 100, 1) : 0; ?>%)</span></div>
                            <div class="progress-custom mt-1"><div class="progress-custom-bar" style="width:<?php echo $total_activos > 0 ? ($c['total'] / $total_activos) * 100 : 0; ?>%; background: var(--color-success);"></div></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Rangos de Edad y Áreas -->
            <div class="row g-3 mb-4 fade-in-up">
                <div class="col-md-6">
                    <div class="glass-card p-4">
                        <h6 class="mb-3"><i class="fas fa-chart-bar me-2" style="color: #60a5fa;"></i> Rangos de Edad <span><?php echo htmlspecialchars($ultimo_mes_label); ?></span></h6>
                        <div class="row g-3">
                            <?php foreach ($rangos_edad as $rango => $cantidad): ?>
                            <div class="col-md-6">
                                <div class="d-flex justify-content-between"><span class="small"><?php echo $rango; ?> años</span><span class="fw-bold"><?php echo $cantidad; ?></span></div>
                                <div class="progress-custom mt-1"><div class="progress-custom-bar" style="width:<?php echo $total_activos > 0 ? ($cantidad / $total_activos) * 100 : 0; ?>%; background: linear-gradient(90deg, #60a5fa, #a78bfa);"></div></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="glass-card p-4">
                        <h6 class="mb-3"><i class="fas fa-building me-2" style="color: #60a5fa;"></i> Distribución por Área <span><?php echo htmlspecialchars($ultimo_mes_label); ?></span></h6>
                        <div style="max-height:15.625rem; overflow-y: auto;">
                            <?php foreach ($areas_stats as $area): ?>
                            <div class="mb-2"><div class="d-flex justify-content-between"><span class="small"><?php echo htmlspecialchars($area['nombre_area']); ?></span><span class="fw-bold"><?php echo $area['total']; ?></span></div><div class="progress-custom mt-1"><div class="progress-custom-bar" style="width:<?php echo $total_activos > 0 ? ($area['total'] / $total_activos) * 100 : 0; ?>%; background: #a78bfa;"></div></div></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

<div class="row g-3 mb-4 fade-in-up">
    <div class="col-12">
        <div class="glass-card p-4">
            <h6 class="mb-3"><i class="fas fa-user-slash me-2" style="color: #ef4444;"></i> Últimas 10 Bajas <span><?php echo htmlspecialchars($ultimo_mes_label); ?></span></h6>
            <div class="table-responsive">
                <table class="table table-sm table-dark">
                    <thead>
                        <tr>
                            <th class="text-center">Foto</th>
                            <th>Nombre y Apellidos</th>
                            <th class="text-center">Sexo</th>
                            <th class="text-center">Edad</th>
                            <th>Área</th>
                            <th>Tiempo Trabajado</th>
                            <th class="text-center">Fecha de Alta</th>
                            <th class="text-center">Fecha de Baja</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ultimas_bajas as $baja): 
                            // Calcular tiempo trabajado
                            $fecha_alta = new DateTime($baja['fecha_alta']);
                            $fecha_baja = new DateTime($baja['fecha_baja']);
                            $diferencia = $fecha_alta->diff($fecha_baja);
                            
                            $tiempo = '';
                            if ($diferencia->y > 0) {
                                $tiempo .= $diferencia->y . ' año' . ($diferencia->y > 1 ? 's' : '') . ' ';
                            }
                            if ($diferencia->m > 0) {
                                $tiempo .= $diferencia->m . ' mes' . ($diferencia->m > 1 ? 'es' : '') . ' ';
                            }
                            if ($diferencia->d > 0) {
                                $tiempo .= $diferencia->d . ' día' . ($diferencia->d > 1 ? 's' : '');
                            }
                            if (empty($tiempo)) {
                                $tiempo = 'Menos de 1 día';
                            }
                            
                            // Determinar sexo basado en el CI
                            $sexo = '-';
                            $ci_limpio = preg_replace('/\D/', '', $baja['ci']);
                            if (strlen($ci_limpio) >= 10) {
                                $digito_gen = intval($ci_limpio[9]);
                                $sexo = ($digito_gen % 2 == 0) ? 'M' : 'F';
                            }
                            
                            // Calcular edad basada en el CI
                            $edad = '-';
                            if (strlen($ci_limpio) >= 6) {
                                $anio = intval(substr($ci_limpio, 0, 2));
                                $mes = intval(substr($ci_limpio, 2, 2));
                                $dia = intval(substr($ci_limpio, 4, 2));
                                $anio_completo = $anio < 30 ? 2000 + $anio : 1900 + $anio;
                                $fecha_nac = mktime(0, 0, 0, $mes, $dia, $anio_completo);
                                $edad = date('Y') - date('Y', $fecha_nac);
                                if (date('md') < date('md', $fecha_nac)) $edad--;
                            }
                            
                            // URL para abrir empleados.php con el ID
                            $url_empleado = 'empleados.php?editar=' . $baja['id'];
                        ?>
                        <tr>
                            <td class="text-center">
                                <a href="<?php echo $url_empleado; ?>" class="foto-baja-link" title="Ver detalles del trabajador">
                                    <?php if (!empty($baja['foto_ruta']) && file_exists('../' . $baja['foto_ruta'])): ?>
                                        <img src="../<?php echo htmlspecialchars($baja['foto_ruta']); ?>" alt="Foto" class="foto-baja">
                                    <?php else: ?>
                                        <div class="foto-baja-placeholder">
                                            <i class="fas fa-user"></i>
                                        </div>
                                    <?php endif; ?>
                                </a>
                            </td>
                            <td>
                                <a href="<?php echo $url_empleado; ?>" class="nombre-baja" title="Editar empleado">
                                    <?php echo htmlspecialchars($baja['nombre_completo']); ?>
                                </a>
                            </td>
                            <td class="text-center"><?php echo $sexo; ?></td>
                            <td class="text-center"><?php echo $edad; ?></td>
                            <td><?php echo htmlspecialchars($baja['nombre_area'] ?? 'Sin asignar'); ?></td>
                            <td><?php echo $tiempo; ?></td>
                            <td class="text-center"><?php echo date('d/m/Y', strtotime($baja['fecha_alta'])); ?></td>
                            <td class="text-center"><?php echo date('d/m/Y', strtotime($baja['fecha_baja'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($ultimas_bajas)): ?>
                        <tr><td colspan="8" class="text-center text-muted">No hay bajas registradas</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
		  
		  
		  <!-- Categorías y Top Salarios -->
            <div class="row g-3 mb-4 fade-in-up">
                <div class="col-md-6">
                    <div class="glass-card p-4">
                        <h6 class="mb-3"><i class="fas fa-chart-pie me-2" style="color: #60a5fa;"></i> Categorías Ocupacionales <span><?php echo htmlspecialchars($ultimo_mes_label); ?></span></h6>
                        <?php foreach ($categorias_stats as $cat): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between"><div><span class="fw-bold"><?php echo htmlspecialchars($cat['nombre']); ?></span> <span class="text-muted small">(<?php echo $cat['codigo']; ?> - <?php echo ($cat['factor_incidencia'] * 100); ?>%)</span></div><span class="fw-bold"><?php echo $cat['total']; ?></span></div>
                            <div class="progress-custom mt-1"><div class="progress-custom-bar" style="width:<?php echo $total_activos > 0 ? ($cat['total'] / $total_activos) * 100 : 0; ?>%; background: linear-gradient(90deg, #3b82f6, #8b5cf6);"></div></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="glass-card p-4">
                        <h6 class="mb-3"><i class="fas fa-chart-line me-2" style="color: #60a5fa;"></i> Top 10 Mejores Salarios <span><?php echo htmlspecialchars($ultimo_mes_label); ?></span></h6>
                        <div style="max-height:18.75rem; overflow-x:auto; overflow-y:auto;">
                            <table class="table table-sm table-dark table-borderless">
                                <thead><tr><th>Empleado</th><th>Área</th><th>Categoría</th><th class="text-end">Salario</th></tr></thead>
                                <tbody>
                                    <?php foreach ($top_salarios as $ts): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($ts['nombre_completo']); ?></td>
                                        <td><?php echo htmlspecialchars($ts['nombre_area'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($ts['categoria_nombre'] ?? '-'); ?></td>
                                        <td class="text-end text-success">$<?php echo number_format($ts['salario_mensual'], 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: ESTADÍSTICAS FINANCIERAS -->
        <div class="tab-pane fade" id="financiero" role="tabpanel">
            <!-- Tarjetas Financieras -->
            <div class="row g-3 mb-4 fade-in-up">
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between">
                            <div><div class="stat-value text-info">$<?php echo number_format($nominas_totales['total_devengado'] ?? 0, 0); ?></div><div class="stat-label">Total Devengado</div></div>
                            <div class="stat-icon" style="background: rgba(96, 165, 250, 0.15);"><i class="fas fa-chart-line" style="color: #60a5fa;"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between">
                            <div><div class="stat-value text-danger">$<?php echo number_format($nominas_totales['total_deducciones'] ?? 0, 0); ?></div><div class="stat-label">Total Deducciones</div></div>
                            <div class="stat-icon" style="background: rgba(239, 68, 68, 0.15);"><i class="fas fa-arrow-down" style="color: #ef4444;"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between">
                            <div><div class="stat-value text-success">$<?php echo number_format($nominas_totales['total_neto'] ?? 0, 0); ?></div><div class="stat-label">Total Neto Pagado</div></div>
                            <div class="stat-icon" style="background: rgba(var(--color-success-rgb), 0.15);"><i class="fas fa-money-bill-wave" style="color: var(--color-success);"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between">
                            <div><div class="stat-value text-warning">$<?php echo number_format($nominas_totales['total_contribucion'] ?? 0, 0); ?></div><div class="stat-label">Contribución Especial</div></div>
                            <div class="stat-icon" style="background: rgba(245, 158, 11, 0.15);"><i class="fas fa-percent" style="color: #f59e0b;"></i></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Masa Salarial y Vacaciones -->
            <div class="row g-3 mb-4 fade-in-up">
                <div class="col-md-4">
                    <div class="glass-card p-4 h-100">
                        <h6 class="mb-3"><i class="fas fa-dollar-sign me-2" style="color: var(--color-success);"></i> Masa Salarial Mensual <span class="badge text-bg-success ms-1" style="font-size:0.6rem; vertical-align: middle;">Automática</span></h6>
                        <div class="text-center">
                            <div class="stat-value text-success" style="font-size:2rem;">$<?php echo number_format($masa_salarial_total, 0); ?></div>
                            <div class="stat-label">Masa Salarial Total Mensual</div>
                            <hr class="my-3" style="border-color: rgba(148, 163, 184, 0.25); opacity: 1;">
                            <div class="text-start">
                                <div class="mb-2">
                                    <small class="text-muted">Promedio por empleado:</small><br>
                                    <strong>$<?php echo number_format($salario_promedio, 0); ?></strong>
                                </div>
                                <hr class="my-2" style="border-color: rgba(148, 163, 184, 0.15); opacity: 1;">
                                <div class="mb-1 small text-muted"><i class="fas fa-layer-group me-1"></i>Resumen de Nóminas:</div>
                                <div class="d-flex justify-content-between">
                                    <small class="text-muted">Total nóminas:</small>
                                    <strong><?php echo number_format($nominas_totales['total_nominas'] ?? 0); ?></strong>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <small class="text-muted">Líneas:</small>
                                    <strong><?php echo number_format($nominas_totales['total_lineas'] ?? 0); ?></strong>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <small class="text-muted">Nóminas Automáticas:</small>
                                    <strong><?php echo number_format($nominas_automaticas['total_nominas'] ?? 0); ?></strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="glass-card p-4 h-100">
                        <h6 class="mb-3"><i class="fas fa-umbrella-beach me-2" style="color: #f59e0b;"></i> Vacaciones Pagadas</h6>
                        <div class="text-center">
                            <div class="stat-value text-warning" style="font-size:2rem;">$<?php echo number_format($vacaciones_pagadas['total_vacaciones_pagadas'] ?? 0, 0); ?></div>
                            <div class="stat-label">Total Pagado en Vacaciones</div>
                            <hr class="my-3" style="border-color: rgba(148, 163, 184, 0.25); opacity: 1;">
                            <div class="row">
                                <div class="col-6"><small class="text-muted">Días disfrutados:</small><br><strong><?php echo number_format($vacaciones_pagadas['total_dias_vacaciones'] ?? 0, 1); ?></strong></div>
                                <div class="col-6"><small class="text-muted">Trabajadores:</small><br><strong><?php echo $vacaciones_pagadas['trabajadores_con_vacaciones'] ?? 0; ?></strong></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="glass-card p-4 h-100">
                        <h6 class="mb-3"><i class="fas fa-chart-pie me-2" style="color: #60a5fa;"></i> Rangos Salariales</h6>
                        <?php foreach ($rangos_salariales as $rs): ?>
                        <div class="mb-2">
                            <div class="d-flex justify-content-between"><span class="small"><?php echo $rs['rango']; ?></span><span class="fw-bold"><?php echo $rs['cantidad']; ?> emp.</span></div>
                            <div class="progress-custom mt-1"><div class="progress-custom-bar" style="width:<?php echo $total_activos > 0 ? ($rs['cantidad'] / $total_activos) * 100 : 0; ?>%; background: linear-gradient(90deg, #3b82f6, #a78bfa);"></div></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Gráficos Mensuales (con meses en español) -->
            <div class="row g-3 mb-4 fade-in-up">
                <div class="col-md-12">
                    <div class="glass-card p-4">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <h6 class="mb-0"><i class="fas fa-chart-line me-2" style="color: #60a5fa;"></i> Evolución Mensual de Nóminas <small style="font-weight:400; opacity:0.7;">(Año <?php echo (int)$anio_tot_seleccionado; ?>)</small></h6>
                            <?php if (!empty($nominas_por_mes)): ?>
                            <button class="btn-win btn-win-sm" onclick="exportarEvolucionPNG()" title="Exportar gráfico a PNG" data-tooltip="Exportar gráfico a PNG" data-tooltip-theme="info"><i class="fas fa-download me-1"></i> PNG</button>
                            <?php endif; ?>
                        </div>
                        <div class="chart-container">
                            <canvas id="evolucionNominasChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-3 mb-4 fade-in-up">
                <div class="col-md-6">
                    <div class="glass-card p-4 h-100">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <h6 class="mb-0"><i class="fas fa-percent me-2" style="color: #f59e0b;"></i> Contribución Especial (CESS) por Mes (Trabajadores) <small style="font-weight:400; opacity:0.7;">(Año <?php echo (int)$anio_tot_seleccionado; ?>)</small></h6>
                            <div class="d-flex align-items-center gap-2">
                                <?php if (!empty($contribucion_mensual)): ?>
                                <button class="btn-win btn-win-sm" onclick="exportarContribucionPNG()" title="Exportar gráfico a PNG" data-tooltip="Exportar gráfico a PNG" data-tooltip-theme="info"><i class="fas fa-download me-1"></i> PNG</button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="chart-container">
                            <canvas id="contribucionChart"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="glass-card p-4 h-100">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <h6 class="mb-0"><i class="fas fa-building-columns me-2" style="color: #34d399;"></i> Pago de Seguridad Social Patronal por Mes <small style="font-weight:400; opacity:0.7;">(12.5% - Año <?php echo (int)$anio_tot_seleccionado; ?>)</small></h6>
                            <div class="d-flex align-items-center gap-2">
                                <?php if (!empty($patronal_mensual)): ?>
                                <button class="btn-win btn-win-sm" onclick="exportarPatronalPNG()" title="Exportar gráfico a PNG" data-tooltip="Exportar gráfico a PNG" data-tooltip-theme="info"><i class="fas fa-download me-1"></i> PNG</button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="chart-container">
                            <canvas id="patronalChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Redistribución de Montos por Mes -->
            <div class="row g-3 mb-4 fade-in-up">
                <div class="col-md-12">
                    <div class="glass-card p-4">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <h6 class="mb-0"><i class="fas fa-scale-balanced me-2" style="color: #818cf8;"></i> Redistribución de Montos por Mes <small style="font-weight:400; opacity:0.7;">(Año <?php echo (int)$anio_tot_seleccionado; ?>)</small></h6>
                        </div>
                        <?php if (!empty($montos_distrib_mensual)):
                            $total_importe_dis = 0.0;
                            foreach ($montos_distrib_mensual as $md_tot) { $total_importe_dis += (float)$md_tot['importe_dis']; }
                        ?>
                        <table class="table table-sm table-dark">
                            <thead>
                                <tr><th>Mes</th><th style="width:40%;">Distribución</th><th class="text-end">Importe Distribuido</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($montos_distrib_mensual as $md): ?>
                                <?php $pc = $max_importe_dis > 0 ? round(((float)$md['importe_dis'] * 100) / $max_importe_dis, 1) : 0; ?>
                                <tr>
                                    <td class="text-capitalize"><?php echo htmlspecialchars($md['mes']); ?></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div style="flex:1; background: rgba(129,140,248,0.2); border-radius:0.25rem; overflow:hidden;">
                                                <div style="width:<?php echo $pc; ?>%; background: #818cf8; height:0.625rem;"></div>
                                            </div>
                                            <span style="font-size:0.75rem; color: #c7d2fe;"><?php echo $pc; ?>%</span>
                                        </div>
                                    </td>
                                    <td class="text-end text-info">$<?php echo number_format((float)$md['importe_dis'], 2); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr style="border-top: 0.125rem solid rgba(255,255,255,0.1);">
                                    <td colspan="2" style="font-weight: bold; color: #e2e8f0;">TOTAL</td>
                                    <td class="text-end fw-bold text-info">$<?php echo number_format($total_importe_dis, 2); ?></td>
                                </tr>
                            </tfoot>
                        </table>
                        <?php else: ?>
                        <div class="text-muted">No hay montos redistribuidos para el año seleccionado.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Masa Salarial por Centro de Costo -->
            <div class="row g-3 mb-4 fade-in-up">
                <div class="col-md-12">
                    <div class="glass-card p-4">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <h6 class="mb-0"><i class="fas fa-chart-bar me-2" style="color: var(--color-success);"></i> Masa Salarial por Centro de Costo <small style="font-weight:400; opacity:0.7;">(<?php echo htmlspecialchars($etiqueta_masa_periodo); ?>)</small></h6>
                        </div>
                        <?php
                        $total_centros_cantidad = 0;
                        $total_centros_masa = 0.0;
                        foreach ($centros_stats as $cs_tot) {
                            $total_centros_cantidad += (int)$cs_tot['total'];
                            $total_centros_masa += (float)($cs_tot['masa_salarial'] ?? 0);
                        }
                        ?>
                        <div style="max-height:18.75rem; overflow-x:auto; overflow-y:auto;">
                            <table class="table table-sm table-dark">
                                <thead>
                                    <tr><th>Centro de Costo</th><th class="text-center">Cantidad</th><th class="text-end">Masa Salarial</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($centros_stats as $cs): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($cs['nombre']); ?></td>
                                        <td class="text-center"><?php echo $cs['total']; ?></td>
                                        <td class="text-end text-success">$<?php echo number_format($cs['masa_salarial'] ?? 0, 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr style="border-top: 0.125rem solid rgba(255,255,255,0.1);">
                                        <td style="font-weight: bold; color: #e2e8f0;">TOTAL</td>
                                        <td class="text-center fw-bold"><?php echo number_format($total_centros_cantidad); ?></td>
                                        <td class="text-end fw-bold text-success">$<?php echo number_format($total_centros_masa, 2); ?></td>
                                    </tr>
                                </tfoot>
                             </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Totales por Tipo de Nómina (Año y Mes) -->
            <?php if (!empty($totales_por_tipo)): 
                $colores_tipo = [
                    'automatica'   => 'primary',
                    'ordinaria'    => 'info',
                    'extraordinaria' => 'warning',
                    'vacaciones'   => 'success',
                    'bono'         => 'danger',
                    'rendimiento'  => 'danger',
                    'ajuste'       => 'secondary'
                ];
            ?>
            <div class="row g-3 mb-4 fade-in-up">
                <div class="col-md-12">
                    <div class="glass-card p-4">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <h6 class="fw-semibold mb-0" style="color: #67e8f9;">
                                <i class="fas fa-calculator me-2"></i> Totales por Tipo - Año <span><?php echo htmlspecialchars($ultimo_anio_label); ?></span> (desde nóminas)
                            </h6>
                            <form method="GET" class="d-flex align-items-center gap-2">
                                <label for="sel_anio_tot" class="mb-0 text-muted" style="font-size:0.8rem; color: #94a3b8 !important;">Año:</label>
                                <select name="anio" id="sel_anio_tot" class="form-select form-select-sm" style="background: var(--panel); border: 0.0625rem solid rgba(255,255,255,0.15); color: var(--txt); width:auto; border-radius: 0.5rem; padding-right:2.5rem;" title="Seleccionar año" data-tooltip="Seleccionar año" data-tooltip-theme="primary">
                                    <?php foreach ($anios_disponibles as $ano): ?>
                                        <option value="<?php echo (int)$ano; ?>" <?php echo ((int)$anio_tot_seleccionado === (int)$ano) ? 'selected' : ''; ?>>
                                            <?php echo (int)$ano; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn-win btn-win-sm" title="Filtrar por año seleccionado" data-tooltip="Filtrar por año" data-tooltip-theme="primary">
                                    <i class="fas fa-filter me-1"></i>Filtrar
                                </button>
                            </form>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-dark" style="color: #e2e8f0;">
                                <thead>
                                    <tr>
                                        <th style="color: #94a3b8;">Tipo</th>
                                        <th class="text-end" style="color: #94a3b8;">Nóminas</th>
                                        <th class="text-center" style="color: #94a3b8;">Trabajadores</th>
                                        <th class="text-end" style="color: #94a3b8;">Registros</th>
                                        <th class="text-end" style="color: #94a3b8;">Devengado</th>
                                        <th class="text-end" style="color: #94a3b8;">Contribución</th>
                                        <th class="text-end" style="color: #94a3b8;">Deducciones</th>
                                        <th class="text-end" style="color: #94a3b8;">Neto</th>
                                        <th class="text-end" style="color: #94a3b8;">% Neto</th>
                                <tbody>
                                    <?php foreach ($totales_por_tipo as $item):
                                        $tipo = ucfirst($item['tipo_nomina']);
                                        $color = $colores_tipo[strtolower($item['tipo_nomina'])] ?? 'secondary';
                                        $neto_total_anio = floatval($totales_generales['neto']);
                                        $porc_neto = $neto_total_anio > 0 ? (floatval($item['sum_neto']) / $neto_total_anio) * 100 : 0;
                                    ?>
                                    <tr>
                                        <td><span class="badge bg-<?php echo $color; ?>"><?php echo htmlspecialchars($tipo); ?></span></td>
                                        <td class="text-end"><?php echo number_format($item['cantidad_nominas']); ?></td>
                                        <td class="text-center"><?php echo number_format($item['cantidad_trabajadores']); ?></td>
                                        <td class="text-end"><?php echo number_format($item['cantidad_registros']); ?></td>
                                        <td class="text-end text-success"><?php echo number_format($item['sum_devengado'], 2); ?></td>
                                        <td class="text-end" style="color: #60a5fa;"><?php echo number_format($item['sum_contribucion'], 2); ?></td>
                                        <td class="text-end text-danger"><?php echo number_format($item['sum_deducciones'], 2); ?></td>
                                        <td class="text-end fw-bold" style="color: var(--color-success-soft);"><?php echo number_format($item['sum_neto'], 2); ?></td>
                                        <td class="text-end" style="color: #e2e8f0;"><?php echo number_format($porc_neto, 2); ?>%</td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr style="border-top: 0.125rem solid rgba(255,255,255,0.1);">
                                        <td style="font-weight: bold; color: #e2e8f0;">TOTAL GENERAL</td>
                                        <td class="text-end fw-bold"><?php echo number_format($totales_generales['nominas']); ?></td>
                                        <td class="text-center fw-bold"><?php echo number_format($totales_generales['trabajadores']); ?></td>
                                        <td class="text-end fw-bold"><?php echo number_format($totales_generales['registros']); ?></td>
                                        <td class="text-end fw-bold text-success"><?php echo number_format($totales_generales['devengado'], 2); ?></td>
                                        <td class="text-end fw-bold" style="color: #60a5fa;"><?php echo number_format($totales_generales['contribucion'], 2); ?></td>
                                        <td class="text-end fw-bold text-danger"><?php echo number_format($totales_generales['deducciones'], 2); ?></td>
                                        <td class="text-end fw-bold" style="color: var(--color-success-soft);"><?php echo number_format($totales_generales['neto'], 2); ?></td>
                                        <td class="text-end fw-bold" style="color: var(--color-success-soft);">100.00%</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <?php if (!empty($totales_por_tipo_mes)): ?>
                        <div class="mt-4">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <h6 class="fw-semibold mb-0" style="color: #67e8f9;">
                                    <i class="fas fa-calendar-check me-2"></i> <?php echo $es_todos_meses ? 'Totales por Tipo - Acumulado' : 'Totales por Tipo - Mes'; ?> <span><?php echo htmlspecialchars($ultimo_mes_label); ?></span>
                                </h6>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-dark" style="color: #e2e8f0;">
                                    <thead>
                                        <tr>
                                            <th style="color: #94a3b8;">Tipo</th>
                                            <th class="text-end" style="color: #94a3b8;">Nóminas</th>
                                            <th class="text-center" style="color: #94a3b8;">Trabajadores</th>
                                            <th class="text-end" style="color: #94a3b8;">Registros</th>
                                            <th class="text-end" style="color: #94a3b8;">Devengado</th>
                                            <th class="text-end" style="color: #94a3b8;">Contribución</th>
                                            <th class="text-end" style="color: #94a3b8;">Deducciones</th>
                                            <th class="text-end" style="color: #94a3b8;">Neto</th>
                                            <th class="text-end" style="color: #94a3b8;">% Neto</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($totales_por_tipo_mes as $item):
                                            $tipo = ucfirst($item['tipo_nomina']);
                                            $color = $colores_tipo[strtolower($item['tipo_nomina'])] ?? 'secondary';
                                            $neto_total_mes = floatval($totales_generales_mes['neto']);
                                            $porc_neto = $neto_total_mes > 0 ? (floatval($item['sum_neto']) / $neto_total_mes) * 100 : 0;
                                        ?>
                                        <tr>
                                            <td><span class="badge bg-<?php echo $color; ?>"><?php echo htmlspecialchars($tipo); ?></span></td>
                                            <td class="text-end"><?php echo number_format($item['cantidad_nominas']); ?></td>
                                            <td class="text-center"><?php echo number_format($item['cantidad_trabajadores']); ?></td>
                                            <td class="text-end"><?php echo number_format($item['cantidad_registros']); ?></td>
                                            <td class="text-end text-success"><?php echo number_format($item['sum_devengado'], 2); ?></td>
                                            <td class="text-end" style="color: #60a5fa;"><?php echo number_format($item['sum_contribucion'], 2); ?></td>
                                            <td class="text-end text-danger"><?php echo number_format($item['sum_deducciones'], 2); ?></td>
                                            <td class="text-end fw-bold" style="color: var(--color-success-soft);"><?php echo number_format($item['sum_neto'], 2); ?></td>
                                            <td class="text-end" style="color: #e2e8f0;"><?php echo number_format($porc_neto, 2); ?>%</td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot>
                                        <tr style="border-top: 0.125rem solid rgba(255,255,255,0.1);">
                                            <td style="font-weight: bold; color: #e2e8f0;">TOTAL MES</td>
                                            <td class="text-end fw-bold"><?php echo number_format($totales_generales_mes['nominas']); ?></td>
                                            <td class="text-center fw-bold"><?php echo number_format($totales_generales_mes['trabajadores']); ?></td>
                                            <td class="text-end fw-bold"><?php echo number_format($totales_generales_mes['registros']); ?></td>
                                            <td class="text-end fw-bold text-success"><?php echo number_format($totales_generales_mes['devengado'], 2); ?></td>
                                            <td class="text-end fw-bold" style="color: #60a5fa;"><?php echo number_format($totales_generales_mes['contribucion'], 2); ?></td>
                                            <td class="text-end fw-bold text-danger"><?php echo number_format($totales_generales_mes['deducciones'], 2); ?></td>
                                            <td class="text-end fw-bold" style="color: var(--color-success-soft);"><?php echo number_format($totales_generales_mes['neto'], 2); ?></td>
                                            <td class="text-end fw-bold" style="color: var(--color-success-soft);">100.00%</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                        <?php endif; ?>

                        <small style="color: rgba(255,255,255,0.3);">
                            <i class="fas fa-clock me-1"></i> Datos actualizados al <?php echo date('d/m/Y h:i:s A'); ?>
                        </small>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Últimos Cierres de Nómina -->
            <div class="row g-3 fade-in-up">
                <div class="col-md-12">
                    <div class="glass-card p-4">
                        <h6 class="mb-3"><i class="fas fa-history me-2" style="color: #a78bfa;"></i> Últimos 10 Cierres de Nómina</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-dark">
                                <thead>
                                    <tr><th>Fecha Cierre</th><th>Número Nómina</th><th>Período</th><th class="text-center">Trabajadores</th><th class="text-end">Total Devengado</th><th class="text-end">Total Neto</th><th>Estado</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cierres_nomina as $cn): ?>
                                    <tr>
                                        <td><?php echo date('d/m/Y h:i A', strtotime($cn['fecha_cierre'])); ?></td>
                                        <td><?php echo htmlspecialchars($cn['numero_nomina'] ?? '-'); ?></td>
                                        <td><?php echo date('d/m/Y', strtotime($cn['periodo_desde'])); ?> - <?php echo date('d/m/Y', strtotime($cn['periodo_hasta'])); ?></td>
                                        <td class="text-center"><?php echo $cn['total_trabajadores']; ?></td>
                                        <td class="text-end">$<?php echo number_format($cn['total_devengado'] ?? 0, 2); ?></td>
                                        <td class="text-end">$<?php echo number_format($cn['total_neto'] ?? 0, 2); ?></td>
                                        <td><span class="badge-custom badge-success"><?php echo $cn['estado']; ?></span></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($cierres_nomina)): ?>
                                    <td><td colspan="7" class="text-center text-muted">No hay cierres de nómina registrados</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Resumen de Cierres Realizados (mensuales y anual del año seleccionado) -->
            <div class="row g-3 fade-in-up">
                <div class="col-md-12">
                    <div class="glass-card p-4">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <h6 class="mb-0">
                                <i class="fas fa-lock me-2" style="color: #60a5fa;"></i>
                                Resumen de Cierres Realizados
                                <span class="badge ms-2" style="background: rgba(96,165,250,0.14); color: #60a5fa; border: 0.0625rem solid #60a5fa; font-size:0.65rem;">
                                    <?php echo (int)$cierres_resumen_anio['cerrados'] + (int)$cierres_resumen_anio['revertidos']; ?> cierre<?php echo ((int)$cierres_resumen_anio['cerrados'] + (int)$cierres_resumen_anio['revertidos']) === 1 ? '' : 's'; ?>
                                </span>
                            </h6>
                            <div class="d-flex align-items-center gap-3 flex-wrap" style="font-size: 0.78rem;">
                                <?php if ($cierres_resumen_anual_cerrado): ?>
                                    <span class="badge" style="background: rgba(16,185,129,0.14); color: #34d399; border: 0.0625rem solid #10b981; font-size:0.65rem;">
                                        <i class="fas fa-calendar-check me-1"></i>Año <?php echo (int)$anio_tot_seleccionado; ?> cerrado
                                    </span>
                                <?php elseif ($cierres_resumen_anual): ?>
                                    <span class="badge" style="background: rgba(245,158,11,0.14); color: #fbbf24; border: 0.0625rem solid #f59e0b; font-size:0.65rem;">
                                        <i class="fas fa-unlock me-1"></i>Cierre anual revertido
                                    </span>
                                <?php else: ?>
                                    <span class="badge" style="background: rgba(255,255,255,0.08); color: #94a3b8; border: 0.0625rem solid rgba(255,255,255,0.15); font-size:0.65rem;">
                                        <i class="fas fa-calendar-alt me-1"></i>Año sin cierre
                                    </span>
                                <?php endif; ?>
                                <a href="cierres.php?anio=<?php echo (int)$anio_tot_seleccionado; ?>" class="text-decoration-none" style="color: #60a5fa; font-size: 0.78rem;">
                                    Ir a Cierres <i class="fas fa-arrow-right ms-1" style="font-size:0.65rem;"></i>
                                </a>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-6 col-lg-3">
                                <div class="p-3 h-100" style="border: 0.0625rem solid rgba(255,255,255,0.08); border-radius: 0.75rem; background: rgba(255,255,255,0.02);">
                                    <small style="color: #94a3b8;" data-tooltip="Meses cerrados del año" data-tooltip-theme="info">
                                        <i class="fas fa-lock me-1" style="color: #60a5fa;"></i>Meses cerrados
                                    </small>
                                    <div style="font-size: 1.35rem; font-weight: 700;"><?php echo (int)$cierres_resumen_anio['cerrados']; ?><span style="font-size:0.85rem; font-weight:400; color:#94a3b8;"> /12</span></div>
                                </div>
                            </div>
                            <div class="col-6 col-lg-3">
                                <div class="p-3 h-100" style="border: 0.0625rem solid rgba(255,255,255,0.08); border-radius: 0.75rem; background: rgba(255,255,255,0.02);">
                                    <small style="color: #94a3b8;" data-tooltip="Trabajadores en cierres mensuales" data-tooltip-theme="info">
                                        <i class="fas fa-users me-1" style="color: #a78bfa;"></i>Trabajadores
                                    </small>
                                    <div style="font-size: 1.35rem; font-weight: 700;"><?php echo number_format((int)$cierres_resumen_anio['total_trabajadores'], 0, '.', ','); ?></div>
                                </div>
                            </div>
                            <div class="col-6 col-lg-3">
                                <div class="p-3 h-100" style="border: 0.0625rem solid rgba(255,255,255,0.08); border-radius: 0.75rem; background: rgba(255,255,255,0.02);">
                                    <small style="color: #94a3b8;" data-tooltip="Devengado de los meses cerrados" data-tooltip-theme="info">
                                        <i class="fas fa-money-bill-wave me-1" style="color: #34d399;"></i>Devengado
                                    </small>
                                    <div style="font-size: 1.35rem; font-weight: 700; color: #34d399;"><?php echo formatearMoneda($cierres_resumen_anio['total_devengado'] ?? 0); ?></div>
                                </div>
                            </div>
                            <div class="col-6 col-lg-3">
                                <div class="p-3 h-100" style="border: 0.0625rem solid rgba(255,255,255,0.08); border-radius: 0.75rem; background: rgba(255,255,255,0.02);">
                                    <small style="color: #94a3b8;" data-tooltip="Neto de los meses cerrados" data-tooltip-theme="warning">
                                        <i class="fas fa-hand-holding-usd me-1" style="color: #fbbf24;"></i>Neto a pagar
                                    </small>
                                    <div style="font-size: 1.35rem; font-weight: 700; color: #fbbf24;"><?php echo formatearMoneda($cierres_resumen_anio['total_neto'] ?? 0); ?></div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <?php
                            $meses_resumen = [1 => 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
                            foreach ($meses_resumen as $num_mes_r => $nombre_r):
                                $fila_r = $cierres_resumen_filas[$num_mes_r] ?? null;
                                if ($fila_r && $fila_r['estado'] === 'cerrado'):
                                    $bg_r = 'rgba(16,185,129,0.14)'; $col_r = '#34d399'; $bor_r = '#10b981'; $ico_r = 'fa-lock';
                                elseif ($fila_r):
                                    $bg_r = 'rgba(245,158,11,0.14)'; $col_r = '#fbbf24'; $bor_r = '#f59e0b'; $ico_r = 'fa-unlock';
                                else:
                                    $bg_r = 'rgba(255,255,255,0.05)'; $col_r = '#94a3b8'; $bor_r = 'rgba(255,255,255,0.12)'; $ico_r = 'fa-minus';
                                endif;
                            ?>
                                <span class="badge d-inline-flex align-items-center gap-1" style="background: <?php echo $bg_r; ?>; color: <?php echo $col_r; ?>; border: 0.0625rem solid <?php echo $bor_r; ?>; font-size:0.7rem;"
                                    data-tooltip="<?php echo $fila_r ? ($fila_r['estado'] === 'cerrado' ? 'Cerrado' : 'Revertido') . ': ' . formatearMoneda($fila_r['total_neto'] ?? 0) : 'Sin cierre'; ?>"
                                    data-tooltip-theme="info">
                                    <i class="fas <?php echo $ico_r; ?>" style="font-size:0.55rem;"></i><?php echo $nombre_r; ?>
                                </span>
                            <?php endforeach; ?>
                        </div>

                        <?php if (!empty($cierres_resumen_filas) || $cierres_resumen_anual): ?>
                        <div class="table-responsive mt-3">
                            <table class="table table-sm table-dark">
                                <thead>
                                    <tr><th>Período</th><th>Estado</th><th class="text-center">Lotes</th><th class="text-center">Trab.</th><th class="text-end">Devengado</th><th class="text-end">Deducciones</th><th class="text-end">Neto</th><th>Fecha Cierre</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cierres_resumen_filas as $mes_r => $fila_r): ?>
                                    <tr>
                                        <td><i class="fas fa-calendar-alt me-1" style="color: #60a5fa;"></i><?php echo htmlspecialchars(etiquetaMesNominas((int)$mes_r) . ' ' . (int)$anio_tot_seleccionado); ?></td>
                                        <td>
                                            <?php if ($fila_r['estado'] === 'cerrado'): ?>
                                                <span class="badge-custom badge-success">Cerrado</span>
                                            <?php else: ?>
                                                <span class="badge-custom badge-warning">Revertido</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center"><?php echo (int)($fila_r['total_lotes'] ?? 0); ?></td>
                                        <td class="text-center"><?php echo number_format((int)($fila_r['total_trabajadores'] ?? 0), 0, '.', ','); ?></td>
                                        <td class="text-end">$<?php echo number_format((float)($fila_r['total_devengado'] ?? 0), 2); ?></td>
                                        <td class="text-end">$<?php echo number_format((float)($fila_r['total_deducciones'] ?? 0), 2); ?></td>
                                        <td class="text-end">$<?php echo number_format((float)($fila_r['total_neto'] ?? 0), 2); ?></td>
                                        <td><i class="fas fa-clock me-1" style="font-size:0.65rem; color:#94a3b8;"></i><?php echo $fila_r['fecha_cierre'] ? date('d/m/Y H:i', strtotime($fila_r['fecha_cierre'])) : '—'; ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if ($cierres_resumen_anual): ?>
                                    <tr style="background: rgba(16,185,129,0.08);">
                                        <td><i class="fas fa-calendar-check me-1" style="color: #34d399;"></i><strong><?php echo htmlspecialchars('Año completo ' . (int)$anio_tot_seleccionado); ?></strong></td>
                                        <td>
                                            <?php if ($cierres_resumen_anual['estado'] === 'cerrado'): ?>
                                                <span class="badge-custom badge-success">Cerrado</span>
                                            <?php else: ?>
                                                <span class="badge-custom badge-warning">Revertido</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center"><?php echo (int)($cierres_resumen_anual['total_lotes'] ?? 0); ?></td>
                                        <td class="text-center"><?php echo number_format((int)($cierres_resumen_anual['total_trabajadores'] ?? 0), 0, '.', ','); ?></td>
                                        <td class="text-end">$<?php echo number_format((float)($cierres_resumen_anual['total_devengado'] ?? 0), 2); ?></td>
                                        <td class="text-end">$<?php echo number_format((float)($cierres_resumen_anual['total_deducciones'] ?? 0), 2); ?></td>
                                        <td class="text-end">$<?php echo number_format((float)($cierres_resumen_anual['total_neto'] ?? 0), 2); ?></td>
                                        <td><i class="fas fa-clock me-1" style="font-size:0.65rem; color:#34d399;"></i><?php echo $cierres_resumen_anual['fecha_cierre'] ? date('d/m/Y H:i', strtotime($cierres_resumen_anual['fecha_cierre'])) : '—'; ?></td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php if ($cierres_resumen_totales['filas'] > 0): ?>
                                    <tr style="background: rgba(96,165,250,0.10); border-top: 0.0625rem solid rgba(96,165,250,0.4);">
                                        <td><i class="fas fa-calculator me-1" style="color: #60a5fa;"></i><strong>TOTAL <?php echo (int)$anio_tot_seleccionado; ?></strong></td>
                                        <td><?php echo $cierres_resumen_anual_cerrado
                                                ? '<span class="badge-custom badge-success">Cerrado</span>'
                                                : '<span class="badge-custom badge-success">Sumado</span>'; ?></td>
                                        <td class="text-center"><strong><?php echo number_format($cierres_resumen_totales['lotes'], 0, '.', ','); ?></strong></td>
                                        <td class="text-center"><strong><?php echo number_format($cierres_resumen_totales['trabajadores'], 0, '.', ','); ?></strong></td>
                                        <td class="text-end"><strong>$<?php echo number_format($cierres_resumen_totales['devengado'], 2); ?></strong></td>
                                        <td class="text-end"><strong>$<?php echo number_format($cierres_resumen_totales['deducciones'], 2); ?></strong></td>
                                        <td class="text-end"><strong>$<?php echo number_format($cierres_resumen_totales['neto'], 2); ?></strong></td>
                                        <td></td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-3" style="color: #64748b;">
                            <i class="fas fa-inbox fa-2x mb-2 d-block" style="color: rgba(255,255,255,0.2);"></i>
                            Todavía no hay cierres de período registrados para <?php echo (int)$anio_tot_seleccionado; ?>.
                        </div>
                        <?php endif; ?>

                        </div>
                </div>
            </div>
        </div>
    </div>

    <?php include '../includes/footer.php'; ?>
</div>

<script src="../js/jquery-3.6.0.min.js"></script>
<script src="../js/bootstrap5.3.0/bootstrap.bundle.min.js"></script>
<script src="../js/sweetalert211.js"></script>
<script src="../js/html2canvas.min.js"></script>
<script src="../js/jspdf.umd.min.js"></script>
<script src="../js/xlsx.full.min.js"></script>

<script>
// Clock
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
setInterval(updateClock, 1000);
updateClock();

// Logout
function cerrarSesion() {
    fetch('../logout.php', { method: 'GET', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(() => { window.location.href = '../login.php?logout=1'; })
        .catch(() => { window.location.href = '../login.php?logout=1'; });
}
const logoutLogic = (e) => {
    e.preventDefault();
    Swal.fire({
        title: '<i class="fas fa-sign-out-alt" style="color: #ef4444"></i> Cerrar sesión',
        text: '¿Está seguro que desea salir del sistema?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#D13438',
        cancelButtonColor: '#2D2D2D',
        confirmButtonText: '<i class="fas fa-sign-out-alt me-2"></i>Sí, salir',
        cancelButtonText: '<i class="fas fa-times me-2"></i>Cancelar',
        background: '#1F1F1F',
        color: '#FFFFFF'
    }).then((result) => { if (result.isConfirmed) cerrarSesion(); });
};
document.getElementById('logoutBtn')?.addEventListener('click', logoutLogic);
document.getElementById('logoutSidebarBtn')?.addEventListener('click', logoutLogic);

// Gráfico de Género (Donut con Chart.js)
const generoCanvas = document.getElementById('generoChart');
if (generoCanvas) {
    var generoChartInst = new Chart(generoCanvas, {
        type: 'doughnut',
        data: {
            labels: ['Masculino', 'Femenino'],
            datasets: [{
                data: [<?php echo $hombres; ?>, <?php echo $mujeres; ?>],
                backgroundColor: ['#3b82f6', '#ec489a'],
                borderWidth: 0
            }]
        },
        options: {
            cutout: '55%',
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { display: false },
                tooltip: { 
                    backgroundColor: (window.themeColor('--panel') || '#10151f'),
                    titleColor: (window.themeColor('--txt') || '#e8edf6'),
                    bodyColor: (window.themeColor('--txt') || '#e8edf6'),
                    callbacks: { 
                        label: function(ctx) { 
                            const total = <?php echo $hombres + $mujeres; ?>;  // <--- CORREGIDO
                            const porcentaje = total > 0 ? Math.round((ctx.raw / total) * 100) : 0;
                            return ctx.label + ': ' + ctx.raw + ' (' + porcentaje + '%)'; 
                        } 
                    } 
                }
            }
        }
    });
}

// Gráfico de Evolución de Nóminas (con meses en español)
<?php if (!empty($nominas_por_mes)): ?>
const meses = <?php echo json_encode(array_column($nominas_por_mes, 'mes_nombre')); ?>;
const devengado = <?php echo json_encode(array_column($nominas_por_mes, 'total_devengado')); ?>;
const neto = <?php echo json_encode(array_column($nominas_por_mes, 'total_neto')); ?>;

var evolucionChartInst = new Chart(document.getElementById('evolucionNominasChart'), {
    type: 'line',
    data: { 
        labels: meses, 
        datasets: [
            { 
                label: 'Total Devengado', 
                data: devengado, 
                borderColor: (window.themeColor('--blue') || '#60a5fa'), 
                backgroundColor: 'rgba(' + (window.themeColor('--blue-soft-rgb') || '147, 197, 253') + ', 0.1)', 
                fill: true, 
                tension: 0.4 
            }, 
            { 
                label: 'Total Neto', 
                data: neto, 
                borderColor: window.themeColor('--color-success') || '#10b981', 
                backgroundColor: 'rgba(' + (window.themeColor('--color-success-rgb') || '16, 185, 129') + ', 0.1)',
                fill: true, 
                tension: 0.4 
            }
        ] 
    },
    options: { 
        responsive: true, 
        maintainAspectRatio: true, 
        plugins: { 
            legend: { labels: { color: (window.themeColor('--txt') || '#e8edf6') } }, 
            tooltip: { 
                backgroundColor: (window.themeColor('--panel') || '#10151f'),
                titleColor: (window.themeColor('--txt') || '#e8edf6'),
                bodyColor: (window.themeColor('--txt') || '#e8edf6'),
                callbacks: { 
                    label: function(ctx) { 
                        return ctx.dataset.label + ': $' + ctx.raw.toLocaleString(); 
                    } 
                } 
            } 
        }, 
        scales: { 
            y: { 
                ticks: { color: (window.themeColor('--txt') || '#e8edf6'), callback: function(v) { return '$' + v.toLocaleString(); } }, 
                grid: { color: (window.themeColor('--border') || 'rgba(255,255,255,0.1)') } 
            }, 
            x: { 
                ticks: { color: (window.themeColor('--txt') || '#e8edf6') }, 
                grid: { color: (window.themeColor('--border') || 'rgba(255,255,255,0.1)') } 
            } 
        } 
    }
});
<?php endif; ?>

// Gráfico de Contribución Especial por Mes (con meses en español)
<?php if (!empty($contribucion_mensual)): ?>
const mesesContrib = <?php echo json_encode(array_column($contribucion_mensual, 'mes_nombre')); ?>;
const contribucion = <?php echo json_encode(array_column($contribucion_mensual, 'total_contribucion')); ?>;

var contribucionChartInst = new Chart(document.getElementById('contribucionChart'), {
    type: 'bar',
    data: { 
        labels: mesesContrib, 
        datasets: [{ 
            label: 'Contribución Especial', 
            data: contribucion, 
            backgroundColor: 'rgba(' + (window.themeColor('--amber-soft-rgb') || '252, 211, 77') + ', 0.7)', 
            borderColor: (window.themeColor('--amber') || '#f59e0b'), 
            borderWidth: 1 
        }] 
    },
    options: { 
        responsive: true, 
        maintainAspectRatio: true, 
        plugins: { 
            legend: { labels: { color: (window.themeColor('--txt') || '#e8edf6') } }, 
            tooltip: { 
                backgroundColor: (window.themeColor('--panel') || '#10151f'),
                titleColor: (window.themeColor('--txt') || '#e8edf6'),
                bodyColor: (window.themeColor('--txt') || '#e8edf6'),
                callbacks: { 
                    label: function(ctx) { 
                        return 'Contribución: $' + ctx.raw.toLocaleString(); 
                    } 
                } 
            } 
        }, 
        scales: { 
            y: { 
                ticks: { color: (window.themeColor('--txt') || '#e8edf6'), callback: function(v) { return '$' + v.toLocaleString(); } }, 
                grid: { color: (window.themeColor('--border') || 'rgba(255,255,255,0.1)') } 
            }, 
            x: { 
                ticks: { color: (window.themeColor('--txt') || '#e8edf6') }, 
                grid: { color: (window.themeColor('--border') || 'rgba(255,255,255,0.1)') } 
            } 
        } 
    }
});
<?php endif; ?>

// Gráfico de Pago de Seguridad Social Patronal (12.5%) por Mes (con meses en español)
<?php if (!empty($patronal_mensual)): ?>
const mesesPatronal = <?php echo json_encode(array_column($patronal_mensual, 'mes_nombre')); ?>;
const patronal = <?php echo json_encode(array_column($patronal_mensual, 'total_patronal')); ?>;

var patronalChartInst = new Chart(document.getElementById('patronalChart'), {
    type: 'bar',
    data: { 
        labels: mesesPatronal, 
        datasets: [{ 
            label: 'Seg. Social Patronal', 
            data: patronal, 
            backgroundColor: 'rgba(' + (window.themeColor('--green-soft-rgb') || '52, 211, 153') + ', 0.7)', 
            borderColor: (window.themeColor('--green') || '#10b981'), 
            borderWidth: 1 
        }] 
    },
    options: { 
        responsive: true, 
        maintainAspectRatio: true, 
        plugins: { 
            legend: { labels: { color: (window.themeColor('--txt') || '#e8edf6') } }, 
            tooltip: { 
                backgroundColor: (window.themeColor('--panel') || '#10151f'),
                titleColor: (window.themeColor('--txt') || '#e8edf6'),
                bodyColor: (window.themeColor('--txt') || '#e8edf6'),
                callbacks: { 
                    label: function(ctx) { 
                        return 'Seg. Social Patronal: $' + ctx.raw.toLocaleString(); 
                    } 
                } 
            } 
        }, 
        scales: { 
            y: { 
                ticks: { color: (window.themeColor('--txt') || '#e8edf6'), callback: function(v) { return '$' + v.toLocaleString(); } }, 
                grid: { color: (window.themeColor('--border') || 'rgba(255,255,255,0.1)') } 
            }, 
            x: { 
                ticks: { color: (window.themeColor('--txt') || '#e8edf6') }, 
                grid: { color: (window.themeColor('--border') || 'rgba(255,255,255,0.1)') } 
            } 
        } 
    }
});
<?php endif; ?>

var graficosFinancierosReportes = [];
if (typeof evolucionChartInst !== 'undefined') { graficosFinancierosReportes.push(evolucionChartInst); }
if (typeof contribucionChartInst !== 'undefined') { graficosFinancierosReportes.push(contribucionChartInst); }
if (typeof patronalChartInst !== 'undefined') { graficosFinancierosReportes.push(patronalChartInst); }
if (typeof generoChartInst !== 'undefined') { graficosFinancierosReportes.push(generoChartInst); }
(function () {
    var tabFin = document.getElementById('financiero-tab');
    if (!tabFin) return;
    tabFin.addEventListener('shown.bs.tab', function () {
        window.requestAnimationFrame(function () {
            graficosFinancierosReportes.forEach(function (g) {
                if (g && typeof g.resize === 'function') { g.resize(); }
            });
        });
    });
})();

var recolorarGraficosReportes = function () {
    var txt = window.themeColor('--txt') || '#e8edf6';
    var panel = window.themeColor('--panel') || '#10151f';
    var borde = window.themeColor('--border') || 'rgba(255,255,255,0.1)';
    graficosFinancierosReportes.forEach(function (g) {
        if (!g) return;
        if (g.options && g.options.plugins) {
            if (g.options.plugins.legend && g.options.plugins.legend.labels) { g.options.plugins.legend.labels.color = txt; }
            if (g.options.plugins.tooltip) {
                g.options.plugins.tooltip.backgroundColor = panel;
                g.options.plugins.tooltip.titleColor = txt;
                g.options.plugins.tooltip.bodyColor = txt;
            }
        }
        if (g.options && g.options.scales) {
            ['x', 'y'].forEach(function (eje) {
                var sc = g.options.scales[eje];
                if (!sc) return;
                if (sc.ticks) { sc.ticks.color = txt; }
                if (sc.grid) { sc.grid.color = borde; }
            });
        }
        if (g.data && g.data.datasets) {
            g.data.datasets.forEach(function (ds) {
                switch (ds.label) {
                    case 'Total Devengado':
                        ds.borderColor = window.themeColor('--blue') || '#60a5fa';
                        ds.backgroundColor = 'rgba(' + (window.themeColor('--blue-soft-rgb') || '147, 197, 253') + ', 0.1)';
                        break;
                    case 'Total Neto':
                        ds.borderColor = window.themeColor('--color-success') || '#10b981';
                        ds.backgroundColor = 'rgba(' + (window.themeColor('--color-success-rgb') || '16, 185, 129') + ', 0.1)';
                        break;
                    case 'Contribución Especial':
                        ds.backgroundColor = 'rgba(' + (window.themeColor('--amber-soft-rgb') || '252, 211, 77') + ', 0.7)';
                        ds.borderColor = window.themeColor('--amber') || '#f59e0b';
                        break;
                    case 'Seg. Social Patronal':
                        ds.backgroundColor = 'rgba(' + (window.themeColor('--green-soft-rgb') || '52, 211, 153') + ', 0.7)';
                        ds.borderColor = window.themeColor('--green') || '#10b981';
                        break;
                }
            });
        }
        if (typeof g.update === 'function') { g.update(); }
    });
};
(function () {
    var objetivo = document.documentElement;
    if (!objetivo || !window.MutationObserver) return;
    var temaPrevio = (objetivo.getAttribute('data-theme') || '').trim();
    var obs = new MutationObserver(function () {
        var temaActual = (objetivo.getAttribute('data-theme') || '').trim();
        if (temaActual && temaActual !== temaPrevio) {
            temaPrevio = temaActual;
            window.requestAnimationFrame(recolorarGraficosReportes);
        }
    });
    obs.observe(objetivo, { attributes: true, attributeFilter: ['data-theme'] });
})();

// ==========================================
// PLUGIN CHART.JS: VALORES EN LOS GRÁFICOS AL EXPORTAR PNG
// Dibuja etiquetas de valor sobre barras/puntos/sectores SOLO durante
// la exportación. El estado se guarda fuera de chart.options (en
// Chart.js v4 es un Proxy del tipo resolver y NO debe mutarse).
// ==========================================
var mostrarValoresExportacionR = {};
var formattersValoresExportacionR = {};

var PRINT_TOOLBAR_HTML = '<div id="auto-hide-toolbar" class="no-print" style="position:fixed;top:0;left:0;right:0;z-index:99999;background:linear-gradient(135deg,#1e3a8a,#2563eb);padding:0.625rem 1.25rem;display:flex;justify-content:center;align-items:center;gap:0.875rem;box-shadow:0 0.25rem 1rem rgba(0,0,0,0.35);font-family:Arial,sans-serif;border-bottom:0.1875rem solid #1e40af;">'
    + '<span style="color:#e0e7ff;font-weight:bold;font-size:0.8125rem;letter-spacing:0.0312rem;">🖨️ VISTA PREVIA DE IMPRESIÓN</span>'
    + '<button onclick="window.print()" style="padding:0.5625rem 1.375rem;background:#22c55e;color:#fff;border:none;border-radius:0.375rem;font-size:0.8125rem;font-weight:bold;cursor:pointer;display:inline-flex;align-items:center;gap:0.375rem;box-shadow:0 0.125rem 0.375rem rgba(0,0,0,0.2);transition:all 0.2s;" onmouseover="this.style.background=\'#16a34a\';this.style.transform=\'translateY(-0.0625rem)\';" onmouseout="this.style.background=\'#22c55e\';this.style.transform=\'translateY(0)\';">'
    + '🖨️ Imprimir</button>'
    + '<button onclick="window.close()" style="padding:0.5625rem 1.375rem;background:#ef4444;color:#fff;border:none;border-radius:0.375rem;font-size:0.8125rem;font-weight:bold;cursor:pointer;display:inline-flex;align-items:center;gap:0.375rem;box-shadow:0 0.125rem 0.375rem rgba(0,0,0,0.2);transition:all 0.2s;" onmouseover="this.style.background=\'#dc2626\';this.style.transform=\'translateY(-0.0625rem)\';" onmouseout="this.style.background=\'#ef4444\';this.style.transform=\'translateY(0)\';">'
    + '✖ Cerrar</button>'
    + ''
    + '</div><div style="height:3.4375rem;"></div>'
    + '<style>#auto-hide-toolbar{transition:transform 0.3s ease}#auto-hide-toolbar.hidden{transform:translateY(-100%)}</style>'
    + '<script>(function(){var tb=document.getElementById("auto-hide-toolbar");if(!tb)return;var lastY=window.scrollY||window.pageYOffset,ticking=false;function ch(){if(!ticking){window.requestAnimationFrame(function(){var curY=window.scrollY||document.documentElement.scrollTop||window.pageYOffset||0;if(curY>lastY&&curY>60)tb.classList.add("hidden");else tb.classList.remove("hidden");lastY=curY;ticking=false;});ticking=true;}}window.addEventListener("scroll",ch);document.addEventListener("scroll",ch);})();<\/script>';

Chart.register({
    id: 'valoresEnGraficoReportes',
    afterDatasetsDraw: function(chart) {
        if (mostrarValoresExportacionR[chart.id] !== true) return;
        var cfg = (chart.options && chart.options.plugins && chart.options.plugins.valoresEnGrafico) || {};
        var ctx = chart.ctx;
        ctx.save();
        ctx.textAlign = 'center';
        ctx.font = cfg.font || 'bold 0.6875rem Inter, Segoe UI, sans-serif';
        ctx.fillStyle = cfg.color || (window.themeColor('--txt') || '#ffffff');
        ctx.shadowColor = 'rgba(0, 0, 0, 0.55)';
        ctx.shadowBlur = 4;
        ctx.shadowOffsetX = 0;
        ctx.shadowOffsetY = 1;
        var skipZero = cfg.skipZero !== false;
        for (var d = 0; d < chart.data.datasets.length; d++) {
            var meta = chart.getDatasetMeta(d);
            if (!meta || meta.hidden) continue;
            var ds = chart.data.datasets[d];
            if (!ds || !ds.data) continue;
            for (var i = 0; i < meta.data.length; i++) {
                var el = meta.data[i];
                if (!el || el.hidden) continue;
                var valor = ds.data[i];
                if (valor === null || valor === undefined) continue;
                if (skipZero && Number(valor) === 0) continue;
                var fmt = formattersValoresExportacionR[chart.id];
                var texto = (typeof fmt === 'function') ? fmt(d, i, valor) : String(valor);
                if (texto === '') continue;
                if (typeof el.startAngle === 'number') {
                    var medio = (el.startAngle + el.endAngle) / 2;
                    var radio = (el.innerRadius + el.outerRadius) / 2;
                    ctx.textBaseline = 'middle';
                    ctx.fillText(texto, el.x + Math.cos(medio) * radio, el.y + Math.sin(medio) * radio);
                } else if (chart.options && chart.options.indexAxis === 'y') {
                    ctx.textAlign = 'left';
                    ctx.textBaseline = 'middle';
                    ctx.fillText(texto, el.x + 4, el.y);
                } else {
                    ctx.textBaseline = 'bottom';
                    ctx.fillText(texto, el.x, el.y - 4);
                }
            }
        }
        ctx.restore();
    }
});

function activarValoresExportacion(chart, mostrar) {
    if (!chart || typeof chart.draw !== 'function') return;
    mostrarValoresExportacionR[chart.id] = mostrar === true;
    chart.draw();
}
<?php if (!empty($nominas_por_mes)): ?>
if (evolucionChartInst) {
    formattersValoresExportacionR[evolucionChartInst.id] = function(d, i, v) { return '$' + new Intl.NumberFormat('es-ES').format(v); };
}
<?php endif; ?>
<?php if (!empty($contribucion_mensual)): ?>
if (contribucionChartInst) {
    formattersValoresExportacionR[contribucionChartInst.id] = function(d, i, v) { return '$' + new Intl.NumberFormat('es-ES').format(v); };
}
<?php endif; ?>
<?php if (!empty($patronal_mensual)): ?>
if (patronalChartInst) {
    formattersValoresExportacionR[patronalChartInst.id] = function(d, i, v) { return '$' + new Intl.NumberFormat('es-ES').format(v); };
}
<?php endif; ?>

// ==========================================
// EXPORTAR GRÁFICOS A PNG (con colores del tema actual y valores de las series)
// ==========================================
function exportarChartPNG(canvasId, nombreBase, titulo, conValores) {
    var canvas = document.getElementById(canvasId);
    if (!canvas) {
        Swal.fire('Error', 'No se encontró el gráfico para exportar', 'error');
        return;
    }
    var chart = Chart.getChart(canvasId);
    var conVal = conValores !== false;
    if (chart && conVal) activarValoresExportacion(chart, true);
    var ahora = new Date();
    var anio = ahora.getFullYear();
    var mesTxt = ahora.toLocaleString('es-ES', { month: 'long' });
    var dia = ahora.getDate();
    var fechaCompleta = dia + ' de ' + mesTxt + ' de ' + anio;
    var anchoReal = canvas.offsetWidth || canvas.width || 400;
    var altoReal = canvas.offsetHeight || canvas.height || 300;
    var escala = 2;
    var anchoFinal = anchoReal * escala;
    var altoOriginal = altoReal * escala;
    var alturaTitulo = 85 * escala;
    var altoFinal = altoOriginal + alturaTitulo;
    var tempCanvas = document.createElement('canvas');
    tempCanvas.width = anchoFinal;
    tempCanvas.height = altoFinal;
    var ctx = tempCanvas.getContext('2d');
    ctx.scale(escala, escala);
    var gradiente = ctx.createLinearGradient(0, 0, 0, altoFinal / escala);
    gradiente.addColorStop(0, window.exportColor().a);
    gradiente.addColorStop(1, window.exportColor().b);
    ctx.fillStyle = gradiente;
    ctx.fillRect(0, 0, anchoReal, altoFinal / escala);
    ctx.drawImage(canvas, 0, alturaTitulo / escala, anchoReal, altoOriginal / escala);
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    ctx.shadowColor = 'rgba(0, 0, 0, 0.3)';
    ctx.shadowBlur = 8;
    ctx.shadowOffsetY = 2;
    ctx.fillStyle = window.exportColor().titulo;
    ctx.font = 'bold 1.5rem Inter, Segoe UI, sans-serif';
    ctx.fillText(titulo, anchoReal / 2, 14);
    ctx.shadowColor = 'transparent';
    ctx.fillStyle = window.exportColor().muted;
    ctx.font = '0.875rem Inter, Segoe UI, sans-serif';
    ctx.fillText('📅 Generado el ' + fechaCompleta, anchoReal / 2, 48);
    ctx.strokeStyle = window.exportColor().linea;
    ctx.lineWidth = 1.5;
    ctx.beginPath();
    ctx.moveTo(anchoReal / 2 - 180, 72);
    ctx.lineTo(anchoReal / 2 + 180, 72);
    ctx.stroke();
    var link = document.createElement('a');
    link.download = nombreBase + '_' + anio + '-' + String(ahora.getMonth() + 1).padStart(2, '0') + '-' + String(dia).padStart(2, '0') + '.png';
    link.href = tempCanvas.toDataURL('image/png', 1.0);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    if (chart && conVal) activarValoresExportacion(chart, false);
}
function exportarEvolucionPNG() { exportarChartPNG('evolucionNominasChart', 'evolucion_nominas', 'Evolución Mensual de Nóminas'); }
function exportarContribucionPNG() { exportarChartPNG('contribucionChart', 'contribucion_especial', 'Contribución Especial por Mes'); }
function exportarPatronalPNG() { exportarChartPNG('patronalChart', 'seg_social_patronal', 'Pago de Seguridad Social Patronal por Mes'); }

// ==========================================
// EXPORTAR DISTRIBUCIÓN POR GÉNERO A PNG (igual que la tarjeta que lo contiene)
// ==========================================
function exportarGeneroPNG() {
    var hombres = <?php echo (int)$hombres; ?>;
    var mujeres = <?php echo (int)$mujeres; ?>;
    var total = <?php echo (int)$total_genero; ?>;
    var pctH = total > 0 ? Math.round((hombres / total) * 1000) / 10 : 0;
    var pctM = total > 0 ? Math.round((mujeres / total) * 1000) / 10 : 0;
    var oscuro = document.documentElement.getAttribute('data-theme') !== 'light';
    var ahora = new Date();
    var anio = ahora.getFullYear();
    var mesTxt = ahora.toLocaleString('es-ES', { month: 'long' });
    var dia = ahora.getDate();
    var fechaCompleta = dia + ' de ' + mesTxt + ' de ' + anio;
    var anchoReal = 720, altoReal = 440;
    var escala = 2, alturaTitulo = 85 * escala;
    var tempCanvas = document.createElement('canvas');
    tempCanvas.width = anchoReal * escala;
    tempCanvas.height = altoReal * escala + alturaTitulo;
    var ctx = tempCanvas.getContext('2d');
    ctx.scale(escala, escala);
    var gradiente = ctx.createLinearGradient(0, 0, 0, altoReal + alturaTitulo / escala);
    gradiente.addColorStop(0, window.exportColor().a);
    gradiente.addColorStop(1, window.exportColor().b);
    ctx.fillStyle = gradiente;
    ctx.fillRect(0, 0, anchoReal, altoReal + alturaTitulo / escala);
    // Encabezado
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    ctx.shadowColor = 'rgba(0, 0, 0, 0.3)';
    ctx.shadowBlur = 8;
    ctx.shadowOffsetY = 2;
    ctx.fillStyle = window.exportColor().titulo;
    ctx.font = 'bold 1.5rem Inter, Segoe UI, sans-serif';
    ctx.fillText('Distribución por Género', anchoReal / 2, 14);
    ctx.shadowColor = 'transparent';
    ctx.fillStyle = window.exportColor().muted;
    ctx.font = '0.875rem Inter, Segoe UI, sans-serif';
    ctx.fillText('📅 Generado el ' + fechaCompleta, anchoReal / 2, 48);
    ctx.strokeStyle = window.exportColor().linea;
    ctx.lineWidth = 1.5;
    ctx.beginPath();
    ctx.moveTo(anchoReal / 2 - 180, 72);
    ctx.lineTo(anchoReal / 2 + 180, 72);
    ctx.stroke();
    // Donut (igual que la tarjeta: #3b82f6 hasta pctH%, #ec489a el resto)
    var cx = 205, cy = 330, rExt = 130, rHue = 101;
    ctx.beginPath();
    ctx.arc(cx, cy, rExt, -Math.PI / 2, -Math.PI / 2 + (pctH / 100) * Math.PI * 2);
    ctx.lineTo(cx, cy);
    ctx.closePath();
    ctx.fillStyle = '#3b82f6';
    ctx.fill();
    ctx.beginPath();
    ctx.arc(cx, cy, rExt, -Math.PI / 2 + (pctH / 100) * Math.PI * 2, -Math.PI / 2 + Math.PI * 2);
    ctx.lineTo(cx, cy);
    ctx.closePath();
    ctx.fillStyle = '#ec489a';
    ctx.fill();
    // Hueco central (como .donut-hole)
    ctx.beginPath();
    ctx.arc(cx, cy, rHue, 0, Math.PI * 2);
    ctx.fillStyle = oscuro ? '#14141c' : '#ffffff';
    ctx.fill();
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillStyle = window.exportColor().titulo;
    ctx.font = 'bold 2.125rem Inter, Segoe UI, sans-serif';
    ctx.fillText(String(total), cx, cy - 10);
    ctx.fillStyle = window.exportColor().muted;
    ctx.font = '0.8125rem Inter, Segoe UI, sans-serif';
    ctx.fillText('TOTAL', cx, cy + 26);
    // Leyenda (igual que la tarjeta: etiqueta + valor (pct%) + barra)
    var lx = 380, bw = 280;
    var filas = [['Masculino', hombres, pctH, '#3b82f6'], ['Femenino', mujeres, pctM, '#ec489a']];
    var fy = 215;
    for (var i = 0; i < filas.length; i++) {
        var f = filas[i];
        ctx.beginPath();
        ctx.arc(lx + 7, fy, 7, 0, Math.PI * 2);
        ctx.fillStyle = f[3];
        ctx.fill();
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        ctx.fillStyle = window.exportColor().titulo;
        ctx.font = 'bold 1.0625rem Inter, Segoe UI, sans-serif';
        ctx.fillText(f[0], lx + 22, fy);
        ctx.textAlign = 'right';
        ctx.fillText(f[1] + ' (' + f[2] + '%)', lx + bw, fy);
        var py = fy + 15;
        ctx.fillStyle = window.exportColor().zebra;
        ctx.fillRect(lx, py, bw, 12);
        ctx.fillStyle = f[3];
        ctx.fillRect(lx, py, Math.max(6, bw * Math.min(f[2] / 100, 1)), 12);
        fy += 105;
    }
    var link = document.createElement('a');
    link.download = 'distribucion_genero_' + anio + '-' + String(ahora.getMonth() + 1).padStart(2, '0') + '-' + String(dia).padStart(2, '0') + '.png';
    link.href = tempCanvas.toDataURL('image/png', 1.0);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

window.printData = {
    empresa: <?php echo json_encode($config_empresa['nombre_empresa']); ?>,
    jefe: <?php echo json_encode($config_empresa['jefe_proyecto']); ?>,
    especialista: <?php echo json_encode($config_empresa['especialista_gestion']); ?>,
    logo: <?php echo json_encode($logo_base64); ?>,
    personal: {
        total_activos: <?php echo (int)$total_activos; ?>,
        total_inactivos: <?php echo (int)$total_inactivos; ?>,
        total_general: <?php echo (int)$total_general; ?>,
		bajas_anio: <?php echo (int)$bajas_del_anio; ?>,
        hombres: <?php echo (int)$hombres; ?>,
        mujeres: <?php echo (int)$mujeres; ?>,
        antiguedad: <?php echo (float)$antiguedad_promedio; ?>,
        salario_promedio: <?php echo (float)$salario_promedio; ?>,
        vacaciones_excedidas: <?php echo (int)$vacaciones_excedidas; ?>,
        contratos: <?php echo json_encode($contratos_stats); ?>,
        edades: <?php echo json_encode($rangos_edad); ?>,
        areas: <?php echo json_encode($areas_stats); ?>,
        categorias: <?php echo json_encode($categorias_stats); ?>,
        top_salarios: <?php echo json_encode($top_salarios); ?>,
		ultimas_bajas: <?php echo json_encode($ultimas_bajas); ?>
    },
    financiero: {
        devengado: <?php echo (float)($nominas_totales['total_devengado'] ?? 0); ?>,
        deducciones: <?php echo (float)($nominas_totales['total_deducciones'] ?? 0); ?>,
        neto: <?php echo (float)($nominas_totales['total_neto'] ?? 0); ?>,
        contribucion: <?php echo (float)($nominas_totales['total_contribucion'] ?? 0); ?>,
        masa_salarial: <?php echo (float)$masa_salarial_total; ?>,
        vacaciones_pagadas: <?php echo (float)($vacaciones_pagadas['total_vacaciones_pagadas'] ?? 0); ?>,
        vacaciones_dias: <?php echo (float)($vacaciones_pagadas['total_dias_vacaciones'] ?? 0); ?>,
        vacaciones_trabajadores: <?php echo (int)($vacaciones_pagadas['trabajadores_con_vacaciones'] ?? 0); ?>,
        rangos_salariales: <?php echo json_encode($rangos_salariales); ?>,
        centros: <?php echo json_encode($centros_stats); ?>,
        cierres: <?php echo json_encode($cierres_nomina); ?>,
        cierres_periodo: <?php echo json_encode([
            'anio'                  => (int)$anio_tot_seleccionado,
            'cerrados'              => (int)$cierres_resumen_anio['cerrados'],
            'revertidos'            => (int)$cierres_resumen_anio['revertidos'],
            'anual_cerrado'         => (bool)$cierres_resumen_anual_cerrado,
            'total_trabajadores'    => (int)$cierres_resumen_anio['total_trabajadores'],
            'total_devengado'       => (float)$cierres_resumen_anio['total_devengado'],
            'total_deducciones'     => (float)$cierres_resumen_anio['total_deducciones'],
            'total_neto'            => (float)$cierres_resumen_anio['total_neto'],
            'totales'              => [
                'meses'        => (int)$cierres_resumen_totales['filas'],
                'lotes'        => (int)$cierres_resumen_totales['lotes'],
                'trabajadores' => (int)$cierres_resumen_totales['trabajadores'],
                'devengado'    => (float)$cierres_resumen_totales['devengado'],
                'deducciones'  => (float)$cierres_resumen_totales['deducciones'],
                'neto'         => (float)$cierres_resumen_totales['neto'],
            ],
            'meses'                 => array_map(static function ($mes, $fila) {
                return [
                    'mes'            => (int)$mes,
                    'etiqueta'       => etiquetaMesNominas((int)$mes),
                    'anual'          => false,
                    'estado'         => (string)$fila['estado'],
                    'lotes'          => (int)($fila['total_lotes'] ?? 0),
                    'trabajadores'   => (int)($fila['total_trabajadores'] ?? 0),
                    'devengado'      => (float)($fila['total_devengado'] ?? 0),
                    'deducciones'    => (float)($fila['total_deducciones'] ?? 0),
                    'neto'           => (float)($fila['total_neto'] ?? 0),
                    'fecha_cierre'   => (string)($fila['fecha_cierre'] ?? ''),
                ];
            }, array_keys($cierres_resumen_filas), $cierres_resumen_filas),
            // El cierre anual va como última fila de la misma lista, que es
            // como lo presenta el dashboard: así no queda en un sitio distinto
            // del resto de cierres.
            'anual'                => $cierres_resumen_anual ? [
                'mes'            => 0,
                'etiqueta'       => 'Año completo',
                'anual'          => true,
                'estado'         => (string)$cierres_resumen_anual['estado'],
                'lotes'          => (int)($cierres_resumen_anual['total_lotes'] ?? 0),
                'trabajadores'   => (int)($cierres_resumen_anual['total_trabajadores'] ?? 0),
                'devengado'      => (float)($cierres_resumen_anual['total_devengado'] ?? 0),
                'deducciones'    => (float)($cierres_resumen_anual['total_deducciones'] ?? 0),
                'neto'           => (float)($cierres_resumen_anual['total_neto'] ?? 0),
                'fecha_cierre'   => (string)($cierres_resumen_anual['fecha_cierre'] ?? ''),
            ] : null,
        ]); ?>,
        totales_por_tipo: <?php echo json_encode($totales_por_tipo); ?>,
        totales_generales: <?php echo json_encode($totales_generales); ?>,
        totales_por_tipo_mes: <?php echo json_encode($totales_por_tipo_mes); ?>,
        totales_generales_mes: <?php echo json_encode($totales_generales_mes); ?>,
        contribucion_mensual: <?php echo json_encode($contribucion_mensual); ?>,
        patronal_mensual: <?php echo json_encode($patronal_mensual); ?>,
        montos_distrib_mensual: <?php echo json_encode($montos_distrib_mensual); ?>,
        max_importe_dis: <?php echo (float)$max_importe_dis; ?>,
        anio_montos_label: <?php echo json_encode((int)$anio_montos_seleccionado); ?>,
        anio_masa_label: <?php echo json_encode((int)$anio_masa_seleccionado); ?>,
        mes_masa_label: <?php echo json_encode($mes_masa_nombre); ?>,
        anio_graf_label: <?php echo json_encode($anio_tot_seleccionado); ?>,
        anio_label: <?php echo json_encode($ultimo_anio_label); ?>,
        mes_label: <?php echo json_encode($ultimo_mes_label); ?>,
        todos_meses: <?php echo $es_todos_meses ? 'true' : 'false'; ?>
    }
};
// ==========================================
// CONSTRUIR EL HTML DEL INFORME CONSOLIDADO GENERAL
// (modos: 'print' | 'word' | 'pdf')
// ==========================================
function construirHtmlInformeGeneral(opts) {
    opts = opts || {};
    if (!window.printData) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Los datos del reporte no están disponibles.' });
        return '';
    }

    const data = window.printData;
    const fechaHora = obtenerFechaHora12H();
    
    // Función de formateo interno de moneda
    const fmt = (val) => new Intl.NumberFormat('es-CU', { style: 'currency', currency: 'CUP' }).format(val);

    // Renderizar filas de Áreas
    let areasHtml = '';
    data.personal.areas.forEach(a => {
        areasHtml += `<tr><td>${escapeHtml(a.nombre_area)}</td><td style="text-align: center;">${a.total}</td></tr>`;
    });

    // Renderizar filas de Categorías
    let categoriasHtml = '';
    data.personal.categorias.forEach(c => {
        categoriasHtml += `<tr><td>${escapeHtml(c.nombre)} (${c.codigo})</td><td style="text-align: center;">${c.total}</td><td style="text-align: right;">${fmt(c.masa_salarial || 0)}</td></tr>`;
    });

    // Renderizar tipos de contrato
    let contratosHtml = '';
    data.personal.contratos.forEach(c => {
        contratosHtml += `<tr><td>${escapeHtml(c.tipo_contrato)}</td><td style="text-align: center;">${c.total}</td></tr>`;
    });

    // Renderizar rangos de edad
    let edadesHtml = '';
    Object.entries(data.personal.edades).forEach(([rango, cant]) => {
        edadesHtml += `<tr><td>${rango} años</td><td style="text-align: center;">${cant}</td></tr>`;
    });

    // Renderizar top salarios
    let topSalariosHtml = '';
    data.personal.top_salarios.forEach(ts => {
        topSalariosHtml += `<tr><td>${escapeHtml(ts.nombre_completo)}</td><td>${escapeHtml(ts.nombre_area || '-')}</td><td>${escapeHtml(ts.categoria_nombre || '-')}</td><td style="text-align: right; font-weight: bold;">${fmt(ts.salario_mensual)}</td></tr>`;
    });

    // Renderizar centros de costo
    let centrosHtml = '';
    data.financiero.centros.forEach(cs => {
        centrosHtml += `<tr><td>${escapeHtml(cs.nombre)}</td><td style="text-align: center;">${cs.total}</td><td style="text-align: right;">${fmt(cs.masa_salarial || 0)}</td></tr>`;
    });
    const centrosTotalEmp = (data.financiero.centros || []).reduce((a, cs) => a + (parseInt(cs.total, 10) || 0), 0);
    const centrosTotalMasa = (data.financiero.centros || []).reduce((a, cs) => a + (parseFloat(cs.masa_salarial) || 0), 0);
    centrosHtml += `<tr style="border-top:0.0625rem solid #94a3b8;"><td style="font-weight:bold;">TOTAL</td><td style="text-align:center; font-weight:bold;">${centrosTotalEmp}</td><td style="text-align:right; font-weight:bold;">${fmt(centrosTotalMasa)}</td></tr>`;

    // Renderizar cierres de nómina
    let cierresHtml = '';
    data.financiero.cierres.forEach(cn => {
        const fecha = new Date(cn.fecha_cierre).toLocaleDateString('es-ES');
        cierresHtml += `<tr><td>${fecha}</td><td>${escapeHtml(cn.numero_nomina || '-')}</td><td style="text-align: center;">${cn.total_trabajadores}</td><td style="text-align: right;">${fmt(cn.total_devengado)}</td><td style="text-align: right;">${fmt(cn.total_neto)}</td></tr>`;
    });

    // Resumen de cierres de PERÍODO (mensuales + anual): el mismo contenido del
    // card de la pantalla, para que impresión, Word y PDF lleven la misma
    // información que se ve en pantalla.
    const cp = data.financiero.cierres_periodo || {};
    let resumenCierresHtml = '';
    if (cp.anio) {
        const listaCp = (cp.meses || []).concat(cp.anual ? [cp.anual] : []);
        let filasCp = '';
        listaCp.forEach(m => {
            const fechaCp = m.fecha_cierre ? new Date(m.fecha_cierre.replace(' ', 'T')).toLocaleDateString('es-ES') : '—';
            const etiquetaCp = m.anual ? 'Año completo ' + cp.anio : (escapeHtml(m.etiqueta) + ' ' + cp.anio);
            const estiloCp = m.anual ? ' style="font-weight:bold;"' : '';
            filasCp += `<tr${estiloCp}>
                <td>${etiquetaCp}</td>
                <td style="text-align: center;">${m.estado === 'cerrado' ? 'Cerrado' : 'Revertido'}</td>
                <td style="text-align: center;">${m.lotes}</td>
                <td style="text-align: center;">${m.trabajadores}</td>
                <td style="text-align: right;">${fmt(m.devengado)}</td>
                <td style="text-align: right;">${fmt(m.deducciones)}</td>
                <td style="text-align: right;">${fmt(m.neto)}</td>
                <td style="text-align: center;">${fechaCp}</td>
            </tr>`;
        });
        const sinCierresCp = listaCp.length === 0;
        const totCp = cp.totales || {};
        const filaTotalCp = totCp.meses
            ? `<tr style="font-weight:bold; background:#eef2f7;">
                   <td>TOTAL ${cp.anio}</td>
                   <td style="text-align: center;">${cp.anual_cerrado ? 'Cerrado' : 'Sumado'}</td>
                   <td style="text-align: center;">${totCp.lotes || 0}</td>
                   <td style="text-align: center;">${totCp.trabajadores || 0}</td>
                   <td style="text-align: right;">${fmt(totCp.devengado || 0)}</td>
                   <td style="text-align: right;">${fmt(totCp.deducciones || 0)}</td>
                   <td style="text-align: right;">${fmt(totCp.neto || 0)}</td>
                   <td style="text-align: center;">—</td>
               </tr>`
            : '';
        resumenCierresHtml = `
            <table style="width:100%; margin-bottom:0.375rem; border-collapse:collapse;">
                <tbody>
                    <tr>
                        <td style="padding:0.1875rem 0.375rem; border:0.0625rem solid #d1d5db;"><strong>Meses cerrados</strong></td>
                        <td style="padding:0.1875rem 0.375rem; border:0.0625rem solid #d1d5db; text-align:center;">${cp.cerrados || 0} /12</td>
                        <td style="padding:0.1875rem 0.375rem; border:0.0625rem solid #d1d5db;"><strong>Trabajadores</strong></td>
                        <td style="padding:0.1875rem 0.375rem; border:0.0625rem solid #d1d5db; text-align:center;">${cp.total_trabajadores || 0}</td>
                        <td style="padding:0.1875rem 0.375rem; border:0.0625rem solid #d1d5db;"><strong>Cierre anual</strong></td>
                        <td style="padding:0.1875rem 0.375rem; border:0.0625rem solid #d1d5db; text-align:center;">${cp.anual_cerrado ? 'Cerrado' : 'Sin cierre'}</td>
                    </tr>
                    <tr>
                        <td style="padding:0.1875rem 0.375rem; border:0.0625rem solid #d1d5db;"><strong>Total devengado</strong></td>
                        <td style="padding:0.1875rem 0.375rem; border:0.0625rem solid #d1d5db; text-align:right;">${fmt(cp.total_devengado || 0)}</td>
                        <td style="padding:0.1875rem 0.375rem; border:0.0625rem solid #d1d5db;"><strong>Total neto</strong></td>
                        <td style="padding:0.1875rem 0.375rem; border:0.0625rem solid #d1d5db; text-align:right;">${fmt(cp.total_neto || 0)}</td>
                        <td style="padding:0.1875rem 0.375rem; border:0.0625rem solid #d1d5db;"><strong>Deducciones</strong></td>
                        <td style="padding:0.1875rem 0.375rem; border:0.0625rem solid #d1d5db; text-align:right;">${fmt(cp.total_deducciones || 0)}</td>
                    </tr>
                </tbody>
            </table>
            <table>
                <thead><tr>
                    <th>Período</th><th style="text-align: center;">Estado</th>
                    <th style="text-align: center;">Lotes</th><th style="text-align: center;">Trab.</th>
                    <th style="text-align: right;">Devengado</th><th style="text-align: right;">Deducciones</th>
                    <th style="text-align: right;">Neto</th><th style="text-align: center;">Fecha Cierre</th>
                </tr></thead>
                <tbody>${sinCierresCp ? '<tr><td colspan="8" style="text-align:center;">Sin cierres de período registrados para el año ' + cp.anio + '.</td></tr>' : filasCp + filaTotalCp}</tbody>
            </table>`;
    }

    // Renderizar totales acumulados por tipo de nómina
    let totalesPorTipoHtml = '';
    const netoTotalInforme = parseFloat((data.financiero.totales_generales || {}).neto || 0);
    (data.financiero.totales_por_tipo || []).forEach(t => {
        const porcNeto = netoTotalInforme > 0 ? ((parseFloat(t.sum_neto) || 0) / netoTotalInforme) * 100 : 0;
        totalesPorTipoHtml += `<tr>
            <td style="text-transform: capitalize;"><strong>${escapeHtml(t.tipo_nomina)}</strong></td>
            <td style="text-align: center;">${t.cantidad_nominas}</td>
            <td style="text-align: center;">${t.cantidad_trabajadores}</td>
            <td style="text-align: center;">${t.cantidad_registros}</td>
            <td style="text-align: right;">${fmt(t.sum_devengado)}</td>
            <td style="text-align: right;">${fmt(t.sum_contribucion)}</td>
            <td style="text-align: right;">${fmt(t.sum_deducciones)}</td>
            <td style="text-align: right;">${fmt(t.sum_neto)}</td>
            <td style="text-align: right;">${porcNeto.toFixed(2)}%</td>
        </tr>`;
    });
    const tpg = data.financiero.totales_generales || {};
    let totalesGeneralesHtml = '';
    if (tpg && tpg.registros) {
        totalesGeneralesHtml = `<tr style="font-weight: bold; border-top: 0.125rem solid #000;">
            <td>TOTAL GENERAL</td>
            <td style="text-align: center;">${tpg.nominas}</td>
            <td style="text-align: center;">${tpg.trabajadores}</td>
            <td style="text-align: center;">${tpg.registros}</td>
            <td style="text-align: right;">${fmt(tpg.devengado)}</td>
            <td style="text-align: right;">${fmt(tpg.contribucion)}</td>
            <td style="text-align: right;">${fmt(tpg.deducciones)}</td>
            <td style="text-align: right;">${fmt(tpg.neto)}</td>
            <td style="text-align: right;">100.00%</td>
        </tr>`;
    }

    // Renderizar totales acumulados por tipo de nómina - MES
    let totalesPorTipoMesHtml = '';
    const netoTotalMesInforme = parseFloat((data.financiero.totales_generales_mes || {}).neto || 0);
    (data.financiero.totales_por_tipo_mes || []).forEach(t => {
        const porcNeto = netoTotalMesInforme > 0 ? ((parseFloat(t.sum_neto) || 0) / netoTotalMesInforme) * 100 : 0;
        totalesPorTipoMesHtml += `<tr>
            <td style="text-transform: capitalize;"><strong>${escapeHtml(t.tipo_nomina)}</strong></td>
            <td style="text-align: center;">${t.cantidad_nominas}</td>
            <td style="text-align: center;">${t.cantidad_trabajadores}</td>
            <td style="text-align: center;">${t.cantidad_registros}</td>
            <td style="text-align: right;">${fmt(t.sum_devengado)}</td>
            <td style="text-align: right;">${fmt(t.sum_contribucion)}</td>
            <td style="text-align: right;">${fmt(t.sum_deducciones)}</td>
            <td style="text-align: right;">${fmt(t.sum_neto)}</td>
            <td style="text-align: right;">${porcNeto.toFixed(2)}%</td>
        </tr>`;
    });
    const tpgm = data.financiero.totales_generales_mes || {};
    let totalesGeneralesMesHtml = '';
    if (tpgm && tpgm.registros) {
        totalesGeneralesMesHtml = `<tr style="font-weight: bold; border-top: 0.125rem solid #000;">
            <td>TOTAL MES</td>
            <td style="text-align: center;">${tpgm.nominas}</td>
            <td style="text-align: center;">${tpgm.trabajadores}</td>
            <td style="text-align: center;">${tpgm.registros}</td>
            <td style="text-align: right;">${fmt(tpgm.devengado)}</td>
            <td style="text-align: right;">${fmt(tpgm.contribucion)}</td>
            <td style="text-align: right;">${fmt(tpgm.deducciones)}</td>
            <td style="text-align: right;">${fmt(tpgm.neto)}</td>
            <td style="text-align: right;">100.00%</td>
        </tr>`;
    }

    // Renderizar Contribución Especial (CESS) por Mes (Trabajadores) y Seguridad Social Patronal por mes
    const ceePorMes = data.financiero.contribucion_mensual || [];
    const patronalPorMes = data.financiero.patronal_mensual || [];
    const ceePorMesMap = {};
    ceePorMes.forEach(c => { ceePorMesMap[c.mes] = c.total_contribucion; });
    let cessTrabajadoresHtml = '';
    ceePorMes.forEach(c => {
        cessTrabajadoresHtml += `<tr>
            <td style="font-weight: bold;">${escapeHtml(c.mes_nombre)}</td>
            <td style="text-align: center;">${c.trabajadores}</td>
            <td style="text-align: right;">${fmt(c.total_contribucion)}</td>
        </tr>`;
    });
    if (!cessTrabajadoresHtml) {
        cessTrabajadoresHtml = '<tr><td colspan="3" style="text-align:center;">No hay datos para el año seleccionado</td></tr>';
    }
    let aportesMensualesHtml = '';
    patronalPorMes.forEach(p => {
        aportesMensualesHtml += `<tr>
            <td style="font-weight: bold;">${escapeHtml(p.mes_nombre)}</td>
            <td style="text-align: center;">${p.trabajadores}</td>
            <td style="text-align: right;">${fmt(p.total_patronal)}</td>
        </tr>`;
    });
    if (!aportesMensualesHtml) {
        aportesMensualesHtml = '<tr><td colspan="3" style="text-align:center;">No hay datos para el año seleccionado</td></tr>';
    }

    // Renderizar Redistribución de Montos por Mes (montos_distrib, igual que nominas.php#historial_montos)
    const montosDistrib = data.financiero.montos_distrib_mensual || [];
    const maxImporteDis = parseFloat(data.financiero.max_importe_dis) || 0;
    let montosDistribHtml = '';
    montosDistrib.forEach(md => {
        const importeDis = parseFloat(md.importe_dis) || 0;
        const pc = maxImporteDis > 0 ? ((importeDis * 100) / maxImporteDis).toFixed(1) : '0';
        montosDistribHtml += `<tr>
            <td style="font-weight: bold; text-transform: capitalize;">${escapeHtml(md.mes)}</td>
            <td>
                <div style="background:#eee; border-radius:0.25rem; overflow:hidden;">
                    <div style="width:${pc}%; background:#6366f1; height:0.5rem;"></div>
                </div>
            </td>
            <td style="text-align: right;">${pc}%</td>
            <td style="text-align: right;">${fmt(importeDis)}</td>
        </tr>`;
    });
    if (!montosDistribHtml) {
        montosDistribHtml = '<tr><td colspan="4" style="text-align:center;">No hay montos redistribuidos para el año seleccionado</td></tr>';
    }

	// Generar filas de últimas bajas
	const ultimasBajasHtml = (data.personal.ultimas_bajas || []).map(b => {
		const foto = b.foto_ruta ? `<img src="../${b.foto_ruta}" style="width:1.875rem;height:1.875rem;object-fit:cover;border-radius:50%;">` : '-';
		
		// Determinar sexo basado en el CI
		let sexo = '-';
		let edad = '-';
		if (b.ci) {
			const ciLimpio = b.ci.replace(/\D/g, '');
			if (ciLimpio.length >= 10) {
				const digitoGen = parseInt(ciLimpio.charAt(9));
				sexo = (digitoGen % 2 === 0) ? 'M' : 'F';
			}
			// Calcular edad
			if (ciLimpio.length >= 6) {
				const anio = parseInt(ciLimpio.substring(0, 2));
				const mes = parseInt(ciLimpio.substring(2, 4));
				const dia = parseInt(ciLimpio.substring(4, 6));
				const anioCompleto = anio < 30 ? 2000 + anio : 1900 + anio;
				const fechaNac = new Date(anioCompleto, mes - 1, dia);
				const hoy = new Date();
				let edadCalculada = hoy.getFullYear() - fechaNac.getFullYear();
				const m = hoy.getMonth() - fechaNac.getMonth();
				if (m < 0 || (m === 0 && hoy.getDate() < fechaNac.getDate())) {
					edadCalculada--;
				}
				edad = edadCalculada;
			}
		}
		
		// Calcular tiempo trabajado
		let tiempo = '-';
		if (b.fecha_alta && b.fecha_baja) {
			const fechaAlta = new Date(b.fecha_alta);
			const fechaBaja = new Date(b.fecha_baja);
			const diffTime = Math.abs(fechaBaja - fechaAlta);
			const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
			
			if (diffDays < 1) {
				tiempo = 'Menos de 1 día';
			} else if (diffDays < 30) {
				tiempo = diffDays + ' día' + (diffDays > 1 ? 's' : '');
			} else if (diffDays < 365) {
				const meses = Math.floor(diffDays / 30);
				const dias = diffDays % 30;
				tiempo = meses + ' mes' + (meses > 1 ? 'es' : '');
				if (dias > 0) tiempo += ' ' + dias + ' día' + (dias > 1 ? 's' : '');
			} else {
				const años = Math.floor(diffDays / 365);
				const meses = Math.floor((diffDays % 365) / 30);
				const dias = Math.floor((diffDays % 365) % 30);
				tiempo = años + ' año' + (años > 1 ? 's' : '');
				if (meses > 0) tiempo += ' ' + meses + ' mes' + (meses > 1 ? 'es' : '');
				if (dias > 0) tiempo += ' ' + dias + ' día' + (dias > 1 ? 's' : '');
			}
		}
		
		const area = b.nombre_area || 'Sin asignar';
		
		return `<tr>
			<td style="text-align:center;">${foto}</td>
			<td style="text-align:left;">${escapeHtml(b.nombre_completo)}</td>
			<td style="text-align:center;">${sexo}</td>
			<td style="text-align:center;">${edad}</td>
			<td style="text-align:left;">${escapeHtml(area)}</td>
			<td style="text-align:left;">${tiempo}</td>
			<td style="text-align:center;">${new Date(b.fecha_alta).toLocaleDateString('es-ES')}</td>
			<td style="text-align:center;">${new Date(b.fecha_baja).toLocaleDateString('es-ES')}</td>
		</tr>`;
	}).join('');

    const paraWord = opts.modo === 'word';

    // ---- Helpers de maquetación (flex/grid para pantalla e impresión, tablas para Word) ----
    const logoHtml = data.logo
        ? (paraWord
            ? `<img src="${data.logo}" width="113" height="113" style="width:3cm; height:3cm;">`
            : `<img src="${data.logo}">`)
        : '';

    const pageHeader = (titulo) => {
        if (paraWord) {
            return `<table class="print-header" style="width:100%;">
                <tr>
                    <td class="logo-area">${logoHtml}</td>
                    <td class="header-text"><h1>${escapeHtml(data.empresa)}</h1><h2>${escapeHtml(titulo)}</h2></td>
                    <td class="header-right">Generado: ${fechaHora}</td>
                </tr>
            </table>`;
        }
        return `<div class="print-header">
            <div class="logo-area">${logoHtml}</div>
            <div class="header-text"><h1>${escapeHtml(data.empresa)}</h1><h2>${escapeHtml(titulo)}</h2></div>
            <div class="header-right">Generado: ${fechaHora}</div>
        </div>`;
    };

    const gridStats = (items) => {
        if (paraWord) {
            const celdas = items.map(it => `<td class="grid-item"><div class="grid-val" ${it.color ? `style="color: ${it.color};"` : ''}>${it.val}</div><div class="grid-lbl">${it.lbl}</div></td>`).join('');
            return `<table class="grid-stats"><tr>${celdas}</tr></table>`;
        }
        const celdas = items.map(it => `<div class="grid-item"><div class="grid-val" ${it.color ? `style="color: ${it.color};"` : ''}>${it.val}</div><div class="grid-lbl">${it.lbl}</div></div>`).join('');
        return `<div class="grid-stats">${celdas}</div>`;
    };

    const twoColumns = (izq, der) => {
        if (paraWord) {
            return `<table class="two-columns"><tr><td class="col-half">${izq}</td><td class="col-half">${der}</td></tr></table>`;
        }
        return `<div class="two-columns"><div class="col-half">${izq}</div><div class="col-half">${der}</div></div>`;
    };

    const signaturesHtml = () => {
        const firma = (titulo, nombre, cargo) => `<div style="width:42%; text-align: center;">
            <p style="font-size:8pt; color: #555; margin-bottom:2.8125rem;">${titulo}</p>
            <div style="border-top: 0.0938rem solid #000; width:90%; margin:0 auto; padding-top:0.3125rem;">
                <strong style="font-size:8.5pt;">${escapeHtml(nombre)}</strong><br>
                <span style="font-size:7.5pt; color: #666;">${cargo}</span>
            </div>
        </div>`;
        const ambas = firma('Elaborado por:', data.especialista, 'Especialista en Gestión Económica') + firma('Aprobado por:', data.jefe, 'Jefe de Proyecto');
        if (paraWord) {
            return `<table class="signatures-area" style="margin-top:2.5rem;"><tr><td style="border: none; width:50%;">${firma('Elaborado por:', data.especialista, 'Especialista en Gestión Económica')}</td><td style="border: none; width:50%;">${firma('Aprobado por:', data.jefe, 'Jefe de Proyecto')}</td></tr></table>`;
        }
        return `<div class="signatures-area" style="display: flex; justify-content: space-between; margin-top:2.5rem; padding:0 0.625rem;">${ambas}</div>`;
    };

    const pageFooter = (titulo, label) => `<div class="print-footer"><div>${titulo}</div><div>${label}</div></div>`;

    // Hoja inicial de presentación: todo centrado, logo, empresa y período (mes / año)
    const periodoPortada = (data.financiero.mes_label || '').replace(/ (\d{4})$/, ' / $1');
    const pagePortada = () => `
        <div class="page-sheet portada">
            <div class="portada-inner">
                ${data.logo ? `<div class="portada-logo">${logoHtml}</div>` : ''}
                <h1 class="portada-titulo">Informe Estadístico y Demográfico de Personal</h1>
                <div class="portada-empresa">${escapeHtml(data.empresa)}</div>
                <div class="portada-periodo">${escapeHtml(periodoPortada)}</div>
            </div>
        </div>`;

    let html = `
        <!DOCTYPE html>
        <html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">
        <head>
            <title>Informe Consolidado - ${escapeHtml(data.empresa)}</title>
            <meta charset="UTF-8">
            <!--[if gte mso 9]><xml><w:WordDocument><w:View>Print</w:View><w:Zoom>100</w:Zoom><w:DoNotOptimizeForBrowser/></w:WordDocument></xml><![endif]-->
            <style>
                * { margin:0; padding:0; box-sizing: border-box; }
                body { font-family: 'Segoe UI', Arial, sans-serif; font-size:8.5pt; color: #000; background: white; }
                ${paraWord
                    ? `@page WordSection1 { size: 792pt 612pt; mso-page-orientation: landscape; margin:0.5in 0.6in 0.75in 0.6in; }
                       div.WordSection1 { page: WordSection1; }
                       .page-sheet { display: block !important; width:100% !important; height:auto !important; page-break-after: auto !important; break-after: auto !important; }
                       .rep-word-break { page-break-before: always !important; break-before: page !important; }
                       .logo-area img { width:3cm !important; height:3cm !important; max-width:none !important; max-height:none !important; object-fit: contain; }
                       .print-header { display: table !important; width:100% !important; }
                       .print-header .logo-area, .print-header .header-text, .print-header .header-right { display: table-cell !important; vertical-align: middle !important; }
                       .print-header td, .two-columns td { border: none !important; }
                       .grid-stats { display: table !important; width:100% !important; }
                       .grid-item { display: table-cell !important; vertical-align: middle !important; }
                       .two-columns { display: table !important; width:100% !important; }
                       .col-half { display: table-cell !important; vertical-align: top !important; }
                       .signatures-area { display: table !important; width:100% !important; }
                       .print-footer { position: static !important; margin-top:1.875rem; }`
                    : `@page { size: letter portrait; margin:0; }`}
                
                .page-sheet {
                    width:215.9mm;
                    height:279.4mm;
                    padding:15mm 15mm 20mm 15mm;
                    position: relative;
                    background: white;
                    page-break-after: always;
                    display: flex;
                    flex-direction: column;
                }
                .page-sheet.last {
                    page-break-after: auto;
                }
                
                .print-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    border-bottom: 0.125rem solid #004B87;
                    padding-bottom:0.5rem;
                    margin-bottom:0.9375rem;
                }
                .logo-area { width:15%; }
                .logo-area img { max-height:3.125rem; max-width:100%; }
                .header-text { text-align: center; width:60%; }
                .header-text h1 { font-size:11pt; color: #004B87; text-transform: uppercase; margin:0; }
                .header-text h2 { font-size:9pt; color: #333; margin-top:0.125rem; }
                .header-right { width:25%; text-align: right; font-size:7.5pt; color: #555; line-height:1.3; }

                .section-title {
                    font-size:9.5pt;
                    font-weight: bold;
                    color: #004B87;
                    border-bottom: 0.0938rem solid #004B87;
                    padding-bottom:0.1875rem;
                    margin:0.75rem 0 0.5rem 0;
                    text-transform: uppercase;
                }

                .portada {
                    text-align: center;
                }
                .portada-inner { margin: 48mm auto 0; border: 0.1875rem solid #004B87; padding: 2.5rem 3rem; display: block; width: fit-content; max-width: 82%; box-sizing: border-box; }
                .portada-logo { margin: 0 auto 1.5625rem; }
                .portada-logo img { max-height: 6.25rem; max-width: 6.25rem; object-fit: contain; }
                .portada-titulo { font-size: 19pt; font-weight: bold; color: #004B87; text-transform: uppercase; margin-bottom: 1.5625rem; }
                .portada-empresa { font-size: 24pt; font-weight: bold; color: #111; text-transform: uppercase; }
                .portada-periodo { font-size: 15pt; color: #333; margin-top: 1.5625rem; }

				.grid-stats {
                    display: grid;
                    grid-template-columns: repeat(5, 1fr); /* Ajustado a 5 columnas */
                    gap:0.625rem;
                    margin-bottom:0.75rem;
                }
                .grid-item {
                    background: #f8fafc;
                    border: 0.0625rem solid #e2e8f0;
                    padding:0.5rem;
                    border-radius: 0.375rem;
                    text-align: center;
                }
                .grid-val { font-size:12pt; font-weight: bold; color: #004B87; }
                .grid-lbl { font-size:7pt; color: #64748b; text-transform: uppercase; margin-top:0.125rem; }

                table { width:100%; border-collapse: collapse; margin-bottom:0.75rem; font-size:7.5pt; }
                th, td { border: 0.0625rem solid #cbd5e1; padding:0.25rem 0.375rem; line-height:1.2; }
                th { background-color: #004B87; color: white; font-weight: bold; text-transform: uppercase; text-align: left; }
                
                .two-columns { display: flex; gap:0.9375rem; }
                .col-half { width:50%; }

                .print-footer {
                    position: absolute;
                    bottom:10mm;
                    left:15mm;
                    right:15mm;
                    border-top: 0.0625rem solid #bbb;
                    padding-top:0.3125rem;
                    font-size:7.5pt;
                    color: #555;
                    display: flex;
                    justify-content: space-between;
                }
                
                @media print {
                    .page-sheet { height:100vh; }
                    .no-print { display: none !important; }
                }
            </style>
        </head>
        <body>
            ${paraWord ? '' : PRINT_TOOLBAR_HTML}
            ${paraWord ? '<div class="WordSection1">' : ''}
            ${pagePortada()}
            <!-- PÁGINA 1: INFORME GENERAL DE PERSONAL -->
            <div class="page-sheet">
                ${pageHeader('Informe Estadístico y Demográfico de Personal')}

                ${gridStats([
                    { val: data.personal.total_general, lbl: 'Masa de Personal' },
                    { val: data.personal.total_activos, lbl: 'Trabajadores Activos', color: '#15803d' },
                    { val: data.personal.bajas_anio, lbl: (data.financiero.todos_meses ? 'Bajas del Año' : 'Bajas del Mes'), color: '#b91c1c' },
                    { val: data.personal.hombres, lbl: 'Hombres' },
                    { val: data.personal.mujeres, lbl: 'Mujeres' }
                ])}

                ${twoColumns(`
                    <div class="section-title">Distribución por Área de Trabajo · ${data.financiero.mes_label}</div>
                    <table>
                        <thead><tr><th>Área Organizativa</th><th style="width:25%; text-align: center;">Trabajadores</th></tr></thead>
                        <tbody>${areasHtml}</tbody>
                    </table>
                `, `
                    <div class="section-title">Categorías Ocupacionales · ${data.financiero.mes_label}</div>
                    <table>
                        <thead><tr><th>Categoría</th><th style="width:20%; text-align: center;">Cant.</th><th style="text-align: right;">Masa Salarial</th></tr></thead>
                        <tbody>${categoriasHtml}</tbody>
                    </table>
                `)}
				<!-- Tabla de últimas bajas -->
				<div class="section-title">Últimas 10 Bajas de Personal · ${data.financiero.mes_label}</div>
				<table>
					<thead>
						<tr>
							<th style="width:6%;">Foto</th>
							<th>Nombre y Apellidos</th>
							<th style="width:4%;">Sexo</th>
							<th style="width:4%;">Edad</th>
							<th style="width:15%;">Área</th>
							<th style="width:16%;">Tiempo Trabajado</th>
							<th style="width:13%;">Fecha de Alta</th>
							<th style="width:13%;">Fecha de Baja</th>
						</tr>
					</thead>
					<tbody>${ultimasBajasHtml || '<tr><td colspan="8" style="text-align:center;">No hay bajas registradas</td></tr>'}</tbody>
				</table>
                ${pageFooter('Módulo de Reportes Consolidados de Personal', 'Página 1 de 6')}
            </div>

            <!-- PÁGINA 2: ESTRUCTURA DE CONTRATACIÓN Y SALARIOS -->
            <div class="page-sheet">
                ${pageHeader('Estructura de Contratación y Escalas Salariales')}

                ${twoColumns(`
                    <div class="section-title">Tipos de Contrato · ${data.financiero.mes_label}</div>
                    <table>
                        <thead><tr><th>Contrato</th><th style="width:30%; text-align: center;">Asignados</th></tr></thead>
                        <tbody>${contratosHtml}</tbody>
                    </table>
                `, `
                    <div class="section-title">Rangos Etarios del Colectivo · ${data.financiero.mes_label}</div>
                    <table>
                        <thead><tr><th>Rango de Edad</th><th style="width:30%; text-align: center;">Trabajadores</th></tr></thead>
                        <tbody>${edadesHtml}</tbody>
                    </table>
                `)}

                <div class="section-title">Top 10 Salarios Más Altos de la Organización · ${data.financiero.mes_label}</div>
                <table>
                    <thead><tr><th>Nombre y Apellidos</th><th>Área</th><th>Categoría Ocupacional</th><th style="text-align: right; width:20%;">Salario Mensual</th></tr></thead>
                    <tbody>${topSalariosHtml}</tbody>
                </table>

                ${pageFooter('Estructura de Plantilla y Compensación', 'Página 2 de 6')}
            </div>

            <!-- PÁGINA 3: INFORME FINANCIERO -->
            <div class="page-sheet">
                ${pageHeader('Resumen Financiero y Cierre de Ejercicio')}

                ${gridStats([
                    { val: fmt(data.financiero.devengado), lbl: 'Devengado Acumulado' },
                    { val: fmt(data.financiero.deducciones), lbl: 'Deducciones Totales', color: '#b91c1c' },
                    { val: fmt(data.financiero.neto), lbl: 'Líquido Pagado', color: '#15803d' },
                    { val: fmt(data.financiero.masa_salarial), lbl: 'Masa Salarial Activa' }
                ])}

                <div class="section-title">Totales por Tipo de Nómina - Año <?php echo (int)$ultimo_anio_label; ?></div>
                <table>
                    <thead><tr>
                        <th>Tipo</th>
                        <th style="text-align: center; width:10%;">Cant. Nóm.</th>
                        <th style="text-align: center; width:10%;">Trabajadores</th>
                        <th style="text-align: center; width:10%;">Registros</th>
                        <th style="text-align: right;">Devengado</th>
                        <th style="text-align: right;">Contribución</th>
                        <th style="text-align: right;">Deducciones</th>
                        <th style="text-align: right;">Neto</th>
                        <th style="text-align: right;">% Neto</th>
                    </tr></thead>
                    <tbody>${totalesPorTipoHtml}${totalesGeneralesHtml}</tbody>
                </table>
                <div style="font-size:7.5pt; color: #666; margin-top:0.375rem;">Datos actualizados al ${fechaHora}</div>

                <div class="section-title">Totales por Tipo de Nómina - ${data.financiero.todos_meses ? 'Acumulado' : 'Mes'} ${escapeHtml(data.financiero.mes_label || '')}</div>
                <table>
                    <thead><tr>
                        <th>Tipo</th>
                        <th style="text-align: center; width:10%;">Cant. Nóm.</th>
                        <th style="text-align: center; width:10%;">Trabajadores</th>
                        <th style="text-align: center; width:10%;">Registros</th>
                        <th style="text-align: right;">Devengado</th>
                        <th style="text-align: right;">Contribución</th>
                        <th style="text-align: right;">Deducciones</th>
                        <th style="text-align: right;">Neto</th>
                        <th style="text-align: right;">% Neto</th>
                    </tr></thead>
                    <tbody>${totalesPorTipoMesHtml}${totalesGeneralesMesHtml}</tbody>
                </table>

                <div class="section-title">Distribución de Masa Salarial por Centro de Costo - <?php echo htmlspecialchars($etiqueta_masa_periodo); ?></div>
                <table>
                    <thead><tr><th>Centro de Costo (Área Productiva)</th><th style="text-align: center; width:15%;">Trabajadores</th><th style="text-align: right; width:25%;">Masa Salarial Mensual</th></tr></thead>
                    <tbody>${centrosHtml}</tbody>
                </table>

                ${pageFooter('Informe de Contabilidad y Finanzas', 'Página 3 de 6')}
            </div>

            <!-- PÁGINA 4: RESUMEN DE CIERRES REALIZADOS DEL AÑO -->
            <div class="page-sheet">
                ${pageHeader('Resumen de Cierres Realizados')}

                <div class="section-title">Resumen de Cierres Realizados - Año ${cp.anio || ''}</div>
                ${resumenCierresHtml}

                ${pageFooter('Resumen de Cierres Realizados', 'Página 4 de 6')}
            </div>

            <!-- PÁGINA 5: HISTORIAL DE CIERRES, APORTES MENSUALES Y FIRMAS DE AUTORIZACIÓN -->
            <div class="page-sheet last">
                ${pageHeader('Historial de Cierres, Aportes Mensuales y Firmas')}

                <div class="section-title">Historial de Cierres de Nómina</div>
                <table>
                    <thead><tr><th>Fecha Cierre</th><th>Nómina</th><th style="text-align: center;">Trabajadores</th><th style="text-align: right;">Total Devengado</th><th style="text-align: right;">Total Neto</th></tr></thead>
                    <tbody>${cierresHtml}</tbody>
                </table>

                <div class="section-title">Contribución Especial (CESS) por Mes (Trabajadores) - Año <?php echo (int)$anio_tot_seleccionado; ?></div>
                <table>
                    <thead><tr>
                        <th style="width:40%;">Mes</th>
                        <th style="text-align: center; width:20%;">Trabajadores</th>
                        <th style="text-align: right; width:40%;">Contribución Especial (CESS)</th>
                    </tr></thead>
                    <tbody>${cessTrabajadoresHtml}</tbody>
                </table>

                <div class="section-title">Pago de Seguridad Social Patronal por Mes (12.5%) - Año <?php echo (int)$anio_tot_seleccionado; ?></div>
                <table>
                    <thead><tr>
                        <th style="width:40%;">Mes</th>
                        <th style="text-align: center; width:20%;">Trabajadores</th>
                        <th style="text-align: right; width:40%;">12.5% Seg. Social Patronal</th>
                    </tr></thead>
                    <tbody>${aportesMensualesHtml}</tbody>
                </table>

                ${pageFooter('Historial de Cierres de Nómina', 'Página 5 de 6')}
            </div>

            <!-- PÁGINA 6: REDISTRIBUCIÓN DE MONTOS Y FIRMAS DE AUTORIZACIÓN -->
            <div class="page-sheet last">
                ${pageHeader('Redistribución de Montos y Firmas')}

                <div class="section-title">Redistribución de Montos por Mes - Año <?php echo (int)$anio_montos_seleccionado; ?></div>
                <table>
                    <thead><tr>
                        <th style="width:25%;">Mes</th>
                        <th style="width:45%;">Distribución</th>
                        <th style="text-align: right; width:12%;">%</th>
                        <th style="text-align: right; width:18%;">Importe Distribuido</th>
                    </tr></thead>
                    <tbody>${montosDistribHtml}</tbody>
                </table>

                ${signaturesHtml()}

                ${pageFooter('Redistribución de Montos por Mes', 'Página 6 de 6')}
            </div>
            ${paraWord ? '</div>' : ''}
        </body>
        </html>
    `;

    if (paraWord) {
        let primeraHoja = true;
        html = html.replace(/<div class="page-sheet[ "][^"]*"/g, function (match) {
            if (primeraHoja) { primeraHoja = false; return match; }
            return match.replace('<div class="page-sheet', '<div class="page-sheet rep-word-break');
        });
    }

    return html;
}

// ==========================================
// IMPRIMIR EL INFORME CONSOLIDADO GENERAL
// ==========================================
document.getElementById('btnPrintReport')?.addEventListener('click', function () {
    const html = construirHtmlInformeGeneral({ modo: 'print' });
    if (!html) return;
    const ventana = window.open('', '_blank');
    if (!ventana) {
        Swal.fire({ icon: 'warning', title: 'Aviso', text: 'El navegador bloqueó la ventana de impresión. Permita las ventanas emergentes.' });
        return;
    }
    ventana.document.write(html);
    ventana.document.close();
});

// ==========================================
// EXPORTAR A WORD (mismo contenido que la impresión)
// ==========================================
document.getElementById('btnExportWord')?.addEventListener('click', function (e) {
    e.preventDefault();
    const html = construirHtmlInformeGeneral({ modo: 'word' });
    if (!html) return;
    const blob = new Blob(['\ufeff', html], { type: 'application/msword' });
    const fecha = new Date();
    const fileName = 'Informe_Consolidado_' + fecha.getFullYear() + ('0' + (fecha.getMonth() + 1)).slice(-2) + ('0' + fecha.getDate()).slice(-2) + '.doc';
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = fileName;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(link.href);
});

// ==========================================
// EXPORTAR A EXCEL (hojas con los datos del informe)
// ==========================================
document.getElementById('btnExportExcel')?.addEventListener('click', function (e) {
    e.preventDefault();
    exportarInformeExcel();
});

function exportarInformeExcel() {
    if (!window.printData || typeof XLSX === 'undefined') {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Los datos del reporte no están disponibles o la librería de Excel no cargó.' });
        return;
    }
    const data = window.printData;
    const wb = XLSX.utils.book_new();

    const wsResumen = XLSX.utils.aoa_to_sheet([
        ['INFORME CONSOLIDADO DE PERSONAL', data.empresa],
        ['Generado', obtenerFechaHora12H()],
        ['Período (Mes/Año)', data.financiero.mes_label],
        [],
        ['Masa de Personal', data.personal.total_general],
        ['Trabajadores Activos', data.personal.total_activos],
        ['Trabajadores Inactivos (Histórico)', data.personal.total_inactivos],
        ['Bajas del ' + (data.financiero.todos_meses ? 'Año' : 'Mes'), data.personal.bajas_anio],
        ['Hombres', data.personal.hombres],
        ['Mujeres', data.personal.mujeres],
        ['Antigüedad Promedio (años)', data.personal.antiguedad],
        ['Salario Promedio', data.personal.salario_promedio],
        ['Vacaciones Excedidas', data.personal.vacaciones_excedidas]
    ]);
    wsResumen['!cols'] = [{ wch: 36 }, { wch: 20 }];
    XLSX.utils.book_append_sheet(wb, wsResumen, 'Resumen');

    const wsAreas = XLSX.utils.aoa_to_sheet([
        ['Área Organizativa', 'Trabajadores'],
        ...data.personal.areas.map(a => [a.nombre_area, a.total])
    ]);
    wsAreas['!cols'] = [{ wch: 44 }, { wch: 14 }];
    XLSX.utils.book_append_sheet(wb, wsAreas, 'Áreas');

    const wsCategorias = XLSX.utils.aoa_to_sheet([
        ['Categoría', 'Código', 'Cantidad', 'Masa Salarial'],
        ...data.personal.categorias.map(c => [c.nombre, c.codigo, c.total, c.masa_salarial || 0])
    ]);
    wsCategorias['!cols'] = [{ wch: 32 }, { wch: 12 }, { wch: 10 }, { wch: 20 }];
    XLSX.utils.book_append_sheet(wb, wsCategorias, 'Categorías');

    const wsContratos = XLSX.utils.aoa_to_sheet([
        ['Tipo de Contrato', 'Asignados'],
        ...data.personal.contratos.map(c => [c.tipo_contrato, c.total])
    ]);
    wsContratos['!cols'] = [{ wch: 26 }, { wch: 12 }];
    XLSX.utils.book_append_sheet(wb, wsContratos, 'Contratos');

    const wsEdades = XLSX.utils.aoa_to_sheet([
        ['Rango de Edad', 'Trabajadores'],
        ...Object.entries(data.personal.edades).map(([rango, cant]) => [rango + ' años', cant])
    ]);
    wsEdades['!cols'] = [{ wch: 18 }, { wch: 14 }];
    XLSX.utils.book_append_sheet(wb, wsEdades, 'Rangos de Edad');

    const wsTop = XLSX.utils.aoa_to_sheet([
        ['Nombre y Apellidos', 'Área', 'Categoría Ocupacional', 'Salario Mensual'],
        ...data.personal.top_salarios.map(ts => [ts.nombre_completo, ts.nombre_area || '-', ts.categoria_nombre || '-', ts.salario_mensual])
    ]);
    wsTop['!cols'] = [{ wch: 34 }, { wch: 30 }, { wch: 30 }, { wch: 20 }];
    XLSX.utils.book_append_sheet(wb, wsTop, 'Top Salarios');

    const wsBajas = XLSX.utils.aoa_to_sheet([
        ['Nombre y Apellidos', 'Sexo', 'Edad', 'Área', 'Fecha de Alta', 'Fecha de Baja'],
        ...(data.personal.ultimas_bajas || []).map(b => {
            let sexo = '-';
            let edad = '-';
            if (b.ci) {
                const ci = b.ci.replace(/\D/g, '');
                if (ci.length >= 10) sexo = (parseInt(ci.charAt(9)) % 2 === 0) ? 'M' : 'F';
                if (ci.length >= 6) {
                    const anio = parseInt(ci.substring(0, 2));
                    const anioCompleto = anio < 30 ? 2000 + anio : 1900 + anio;
                    const anioActual = new Date().getFullYear();
                    edad = anioActual - anioCompleto;
                }
            }
            return [b.nombre_completo, sexo, edad, b.nombre_area || 'Sin asignar', b.fecha_alta || '-', b.fecha_baja || '-'];
        })
    ]);
    wsBajas['!cols'] = [{ wch: 34 }, { wch: 8 }, { wch: 8 }, { wch: 30 }, { wch: 14 }, { wch: 14 }];
    XLSX.utils.book_append_sheet(wb, wsBajas, 'Últimas Bajas');

    const wsFinanciero = XLSX.utils.aoa_to_sheet([
        ['RESUMEN FINANCIERO'],
        ['Devengado Acumulado', data.financiero.devengado],
        ['Deducciones Totales', data.financiero.deducciones],
        ['Líquido Pagado', data.financiero.neto],
        ['Masa Salarial Activa', data.financiero.masa_salarial],
        ['Contribución', data.financiero.contribucion],
        ['Vacaciones Pagadas', data.financiero.vacaciones_pagadas],
        ['Vacaciones (días)', data.financiero.vacaciones_dias],
        ['Vacaciones (trabajadores)', data.financiero.vacaciones_trabajadores]
    ]);
    wsFinanciero['!cols'] = [{ wch: 36 }, { wch: 22 }];
    XLSX.utils.book_append_sheet(wb, wsFinanciero, 'Financiero');

    const tg = data.financiero.totales_generales || {};
    const netoTotalExcel = parseFloat(tg.neto || 0);
    const wsTotalesTipo = XLSX.utils.aoa_to_sheet([
        ['TOTALES ACUMULADOS POR TIPO DE NÓMINA' + (data.financiero.anio_label ? ' - AÑO ' + data.financiero.anio_label : '')],
        [],
        ['Tipo', 'Cant. Nóm.', 'Trabajadores', 'Registros', 'Devengado', 'Contribución', 'Deducciones', 'Neto', '% Neto'],
        ...(data.financiero.totales_por_tipo || []).map(t => {
            const porcNeto = netoTotalExcel > 0 ? ((parseFloat(t.sum_neto) || 0) / netoTotalExcel) * 100 : 0;
            return [
                t.tipo_nomina.charAt(0).toUpperCase() + t.tipo_nomina.slice(1),
                t.cantidad_nominas,
                t.cantidad_trabajadores,
                t.cantidad_registros,
                t.sum_devengado, t.sum_contribucion, t.sum_deducciones, t.sum_neto,
                porcNeto.toFixed(2) + '%'
            ];
        }),
        ['TOTAL GENERAL', tg.nominas, tg.trabajadores, tg.registros, tg.devengado, tg.contribucion, tg.deducciones, tg.neto, '100.00%'],
        [],
        ['Datos actualizados al', obtenerFechaHora12H()]
    ]);
    wsTotalesTipo['!cols'] = [{ wch: 18 }, { wch: 10 }, { wch: 13 }, { wch: 10 }, { wch: 16 }, { wch: 16 }, { wch: 16 }, { wch: 16 }, { wch: 10 }];
    XLSX.utils.book_append_sheet(wb, wsTotalesTipo, 'Totales por Tipo');

    const tgm = data.financiero.totales_generales_mes || {};
    const netoTotalMesExcel = parseFloat(tgm.neto || 0);
    const mesLabelExcel = data.financiero.mes_label || '';
    const tituloTotMesExcel = data.financiero.todos_meses
        ? 'TOTALES POR TIPO DE NÓMINA - ACUMULADO' + (data.financiero.anio_label ? ' - AÑO ' + data.financiero.anio_label : '')
        : 'TOTALES POR TIPO DE NÓMINA - MES ' + mesLabelExcel;
    const wsTotalesTipoMes = XLSX.utils.aoa_to_sheet([
        [tituloTotMesExcel],
        [],
        ['Tipo', 'Cant. Nóm.', 'Trabajadores', 'Registros', 'Devengado', 'Contribución', 'Deducciones', 'Neto', '% Neto'],
        ...(data.financiero.totales_por_tipo_mes || []).map(t => {
            const porcNeto = netoTotalMesExcel > 0 ? ((parseFloat(t.sum_neto) || 0) / netoTotalMesExcel) * 100 : 0;
            return [
                t.tipo_nomina.charAt(0).toUpperCase() + t.tipo_nomina.slice(1),
                t.cantidad_nominas,
                t.cantidad_trabajadores,
                t.cantidad_registros,
                t.sum_devengado, t.sum_contribucion, t.sum_deducciones, t.sum_neto,
                porcNeto.toFixed(2) + '%'
            ];
        }),
        ['TOTAL MES', tgm.nominas, tgm.trabajadores, tgm.registros, tgm.devengado, tgm.contribucion, tgm.deducciones, tgm.neto, '100.00%'],
        [],
        ['Datos actualizados al', obtenerFechaHora12H()]
    ]);
    wsTotalesTipoMes['!cols'] = [{ wch: 18 }, { wch: 10 }, { wch: 13 }, { wch: 10 }, { wch: 16 }, { wch: 16 }, { wch: 16 }, { wch: 16 }, { wch: 10 }];
    XLSX.utils.book_append_sheet(wb, wsTotalesTipoMes, 'Totales por Tipo Mes');

    const periodoMasaLbl = (data.financiero.mes_masa_label ? data.financiero.mes_masa_label + ' ' : '') + (data.financiero.anio_masa_label || '');
    const wsCentros = XLSX.utils.aoa_to_sheet([
        ['MASA SALARIAL POR CENTRO DE COSTO - ' + periodoMasaLbl],
        [],
        ['Centro de Costo', 'Trabajadores', 'Masa Salarial Mensual'],
        ...data.financiero.centros.map(cs => [cs.nombre, cs.total, cs.masa_salarial || 0])
    ]);
    wsCentros['!cols'] = [{ wch: 40 }, { wch: 14 }, { wch: 24 }];
    XLSX.utils.book_append_sheet(wb, wsCentros, 'Centros de Costo');

    const wsCierres = XLSX.utils.aoa_to_sheet([
        ['Fecha Cierre', 'Nómina', 'Trabajadores', 'Total Devengado', 'Total Neto'],
        ...data.financiero.cierres.map(cn => [cn.fecha_cierre, cn.numero_nomina || '-', cn.total_trabajadores, cn.total_devengado, cn.total_neto])
    ]);
    wsCierres['!cols'] = [{ wch: 14 }, { wch: 14 }, { wch: 14 }, { wch: 20 }, { wch: 20 }];
    XLSX.utils.book_append_sheet(wb, wsCierres, 'Cierres de Nómina');

    // Resumen de cierres de período (mensuales + anual), el mismo card que
    // muestra la pantalla: la hoja incluye los meses cerrados y el estado del
    // cierre anual del año filtrado.
    const cp = data.financiero.cierres_periodo || {};
    const filasCierresPeriodo = [
        ['RESUMEN DE CIERRES REALIZADOS - ' + (cp.anio || '')],
        [],
        ['Meses cerrados', (cp.cerrados || 0) + ' /12'],
        ['Trabajadores (distintos)', cp.total_trabajadores || 0],
        ['Total devengado', cp.total_devengado || 0],
        ['Total deducciones', cp.total_deducciones || 0],
        ['Total neto', cp.total_neto || 0],
        ['Cierre anual', cp.anual_cerrado ? 'Cerrado' : 'Sin cierre'],
        [],
        ['TOTAL ' + (cp.anio || ''), (cp.totales || {}).meses ? 'Meses sumados: ' + cp.totales.meses : '—',
            'Lotes', (cp.totales || {}).lotes || 0,
            'Trabajadores', (cp.totales || {}).trabajadores || 0,
            'Devengado', (cp.totales || {}).devengado || 0,
            'Deducciones', (cp.totales || {}).deducciones || 0,
            'Neto', (cp.totales || {}).neto || 0],
        [],
        ['Período', 'Estado', 'Lotes', 'Trab.', 'Devengado', 'Deducciones', 'Neto', 'Fecha Cierre'],
        ...(cp.meses || []).map(m => [
            m.etiqueta + ' ' + (cp.anio || ''),
            m.estado === 'cerrado' ? 'Cerrado' : 'Revertido',
            m.lotes, m.trabajadores, m.devengado, m.deducciones, m.neto,
            m.fecha_cierre ? new Date(m.fecha_cierre.replace(' ', 'T')).toLocaleString('es-BO') : '—'
        ]),
        ...(cp.anual ? [[
            'Año completo ' + (cp.anio || ''),
            cp.anual.estado === 'cerrado' ? 'Cerrado' : 'Revertido',
            cp.anual.lotes, cp.anual.trabajadores, cp.anual.devengado, cp.anual.deducciones, cp.anual.neto,
            cp.anual.fecha_cierre ? new Date(cp.anual.fecha_cierre.replace(' ', 'T')).toLocaleString('es-BO') : '—'
        ]] : [])
    ];
    const wsCierresPeriodo = XLSX.utils.aoa_to_sheet(filasCierresPeriodo);
    wsCierresPeriodo['!cols'] = [{ wch: 24 }, { wch: 14 }, { wch: 10 }, { wch: 10 }, { wch: 18 }, { wch: 18 }, { wch: 18 }, { wch: 20 }];
    XLSX.utils.book_append_sheet(wb, wsCierresPeriodo, 'Resumen Cierres');

    const ceeExcel = data.financiero.contribucion_mensual || [];
    const patExcel = data.financiero.patronal_mensual || [];
    const anioLbl = data.financiero.anio_graf_label ? ' - AÑO ' + data.financiero.anio_graf_label : '';
    const wsAportesMensuales = XLSX.utils.aoa_to_sheet([
        ['APORTES AL ESTADO POR MES' + anioLbl],
        [],
        ['CONTRIBUCIÓN ESPECIAL (CESS) POR MES (TRABAJADORES)' + anioLbl],
        ['Mes', 'Trabajadores', 'Contribución Especial (CESS)'],
        ...ceeExcel.map(c => [c.mes_nombre, c.trabajadores, c.total_contribucion]),
        [],
        [],
        ['PAGO DE SEGURIDAD SOCIAL PATRONAL POR MES (12.5%)' + anioLbl],
        ['Mes', 'Trabajadores', 'Aporte Patronal (12.5%)'],
        ...patExcel.map(p => [p.mes_nombre, p.trabajadores, p.total_patronal])
    ]);
    wsAportesMensuales['!cols'] = [{ wch: 20 }, { wch: 14 }, { wch: 28 }];
    XLSX.utils.book_append_sheet(wb, wsAportesMensuales, 'Aportes por Mes');

    const montosExcel = data.financiero.montos_distrib_mensual || [];
    const maxImporteExcel = parseFloat(data.financiero.max_importe_dis) || 0;
    const anioMontosLbl = data.financiero.anio_montos_label ? ' - AÑO ' + data.financiero.anio_montos_label : '';
    const wsMontosDistrib = XLSX.utils.aoa_to_sheet([
        ['REDISTRIBUCIÓN DE MONTOS POR MES' + anioMontosLbl],
        [],
        ['Mes', '%', 'Importe Distribuido'],
        ...montosExcel.map(m => [m.mes, maxImporteExcel > 0 ? ((parseFloat(m.importe_dis) * 100) / maxImporteExcel).toFixed(1) + '%' : '0%', m.importe_dis])
    ]);
    wsMontosDistrib['!cols'] = [{ wch: 18 }, { wch: 10 }, { wch: 24 }];
    XLSX.utils.book_append_sheet(wb, wsMontosDistrib, 'Redistribución de Montos');

    const fecha = new Date();
    const fileName = 'Informe_Consolidado_' + fecha.getFullYear() + ('0' + (fecha.getMonth() + 1)).slice(-2) + ('0' + fecha.getDate()).slice(-2) + '.xlsx';
    XLSX.writeFile(wb, fileName);
}

// ==========================================
// EXPORTAR A PDF (idéntico a la vista de impresión)
// ==========================================
document.getElementById('btnExportPdf')?.addEventListener('click', async function (e) {
    e.preventDefault();
    await exportarInformePDF();
});

async function exportarInformePDF() {
    if (!window.printData || typeof window.jspdf === 'undefined' || typeof window.html2canvas === 'undefined') {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Las librerías de PDF no están disponibles.' });
        return;
    }
    Swal.fire({ icon: 'info', title: 'Generando PDF...', text: 'Se está generando el PDF, espere unos segundos.', showConfirmButton: false, allowOutsideClick: false });

    const iframe = document.createElement('iframe');
    iframe.style.cssText = 'position: fixed; left: -1250rem; top: 0; width: 816px; height: 1056px; border: 0; background: #ffffff;';
    document.body.appendChild(iframe);

    try {
        const html = construirHtmlInformeGeneral({ modo: 'pdf' });
        if (!html) throw new Error('No se pudo construir el informe.');

        const baseTag = '<base href="' + location.href + '">';
        const doc = iframe.contentDocument;
        doc.open();
        doc.write(html.replace('<head>', '<head>' + baseTag));
        doc.close();

        await new Promise(resolve => setTimeout(resolve, 400));

        const paginas = doc.querySelectorAll('.page-sheet');
        if (paginas.length === 0) throw new Error('No se encontraron páginas para exportar.');

        const { jsPDF } = window.jspdf;
        const pdf = new jsPDF({ orientation: 'portrait', unit: 'px', format: [816, 1056], compress: true });

        for (let i = 0; i < paginas.length; i++) {
            const canvas = await window.html2canvas(paginas[i], {
                scale: 2,
                backgroundColor: '#ffffff',
                useCORS: true,
                logging: false,
                windowWidth: 816,
                windowHeight: 1056
            });
            const img = canvas.toDataURL('image/jpeg', 0.95);
            if (i > 0) pdf.addPage([816, 1056], 'portrait');
            pdf.addImage(img, 'JPEG', 0, 0, 816, 1056);
        }

        const fecha = new Date();
        const fileName = 'Informe_Consolidado_' + fecha.getFullYear() + ('0' + (fecha.getMonth() + 1)).slice(-2) + ('0' + fecha.getDate()).slice(-2) + '.pdf';
        pdf.save(fileName);
        Swal.close();
    } catch (err) {
        Swal.close();
        Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo generar el PDF: ' + err.message });
    } finally {
        document.body.removeChild(iframe);
    }
}

function obtenerFechaHora12H() {
    const ahora = new Date();
    const opciones = {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true
    };
    return ahora.toLocaleString('es-ES', opciones);
}
function escapeHtml(text) {
    if (!text) return '';
    return text.replace(/[&<>]/g, function(m) {
        if (m === '&') return '&amp;';
        if (m === '<') return '&lt;';
        if (m === '>') return '&gt;';
        return m;
    });
}
</script>

<?php
if (!function_exists('numeroRomano')) {
    function numeroRomano($numero) {
        $romanos = [1=>'I',2=>'II',3=>'III',4=>'IV',5=>'V',6=>'VI',7=>'VII',8=>'VIII',9=>'IX',10=>'X',11=>'XI',12=>'XII',13=>'XIII',14=>'XIV',15=>'XV',16=>'XVI',17=>'XVII',18=>'XVIII',19=>'XIX',20=>'XX',21=>'XXI',22=>'XXII',23=>'XXIII',24=>'XXIV',25=>'XXV',26=>'XXVI',27=>'XXVII',28=>'XXVIII',29=>'XXIX',30=>'XXX',31=>'XXXI',32=>'XXXII'];
        return $romanos[$numero] ?? $numero;
    }
}
?>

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
<script>
(function () {
    var initialTheme = document.documentElement.getAttribute('data-theme');
    window.addEventListener('themechange', function (e) {
        var t = e.detail && e.detail.theme;
        if (t && t !== initialTheme) { window.location.reload(); }
    });
})();

</script>
</body>
</html>
