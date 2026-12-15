<?php
// includes/licencia.php - Módulo de licenciamiento del sistema.
// La licencia se introduce UNA sola vez, según su tipo (1, 3 o 5 meses;
// 1, 2 o 5 años, o permanentente). El vencimiento se calcula a partir de la
// fecha de activación. Se guarda cifrada (AES-256-CBC) en el Registro de
// Windows cuando el servidor es Windows, o en un archivo cifrado en el
// disco duro de la máquina cliente cuando es Linux/otro.
// Este módulo es 100% PHP/AES y NO depende de la base de datos.

if (!defined('LICENCIA_SECRETO')) {
    define('LICENCIA_SECRETO', 'SISGESNOM!#2026-K3y-L1c3ncia-5014C0E@Siger');
}

define('LICENCIA_RUTA_REGISTRO', 'HKCU\Software\SISGESNOM');
define('LICENCIA_NOMBRE_VALOR', 'Licencia');

// Alfabeto del serial (sin I, O, 0, 1 para evitar confusiones visuales)
define('LICENCIA_ALFABETO', 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789');

/**
 * Tipos de licencia disponibles.
 * El PRIMER carácter del serial codifica el tipo.
 * @return array listado [tipo => ['nombre' => ..., 'meses' => int|null]]
 */
function licencia_tipos() {
    return array(
        'M' => array('nombre' => '1 Mes',          'meses' => 1),
        'Q' => array('nombre' => '3 Meses',        'meses' => 3),
        'S' => array('nombre' => '5 Meses',        'meses' => 5),
        'A' => array('nombre' => '1 Año',          'meses' => 12),
        'B' => array('nombre' => '2 Años',         'meses' => 24),
        'C' => array('nombre' => '5 Años',         'meses' => 60),
        'P' => array('nombre' => 'Permanente',     'meses' => null),
    );
}

/**
 * Devuelve la información de un tipo de licencia o null si no existe.
 * @param string $tipo
 * @return array|null
 */
function licencia_tipo_info($tipo) {
    $tipos = licencia_tipos();
    $tipo  = strtoupper((string)$tipo);
    return isset($tipos[$tipo]) ? array_merge(array('tipo' => $tipo), $tipos[$tipo]) : null;
}

/**
 * Detecta el backend de almacenamiento según el sistema operativo.
 * @return string 'windows' | 'archivo'
 */
function licencia_backend() {
    return (stripos(PHP_OS, 'win') === 0) ? 'windows' : 'archivo';
}

/**
 * Codifica bytes binarios a Base32 usando el alfabeto del serial.
 * @param string $bin
 * @return string
 */
function licencia_b32_encode($bin) {
    $alfabeto = LICENCIA_ALFABETO;
    $resultado = '';
    $bits = 0;
    $valor = 0;
    $longitud = strlen($bin);
    for ($i = 0; $i < $longitud; $i++) {
        $valor = ($valor << 8) | ord($bin[$i]);
        $bits += 8;
        while ($bits >= 5) {
            $resultado .= $alfabeto[($valor >> ($bits - 5)) & 31];
            $bits -= 5;
        }
    }
    if ($bits > 0) {
        $resultado .= $alfabeto[($valor << (5 - $bits)) & 31];
    }
    return $resultado;
}

/**
 * Normaliza un dato de registro/licencia (mayúsculas, espacios simples).
 * @param string $texto
 * @return string
 */
function licencia_normalizar($texto) {
    return strtoupper(preg_replace('/\s+/', ' ', trim((string)$texto)));
}

/**
 * Normaliza un serial quitando guiones, espacios y pasando a mayúsculas.
 * @param string $serial
 * @return string
 */
function licencia_normalizar_serial($serial) {
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$serial));
}

/**
 * Extrae el tipo de licencia codificado en el primer carácter del serial.
 * @param string $serial Serial con formato XXXXX-... o plano de 25 chars.
 * @return string|null Tipo ('M','Q','S','A','B','C','P') o null si no válido.
 */
function licencia_tipo_desde_serial($serial) {
    $norm = licencia_normalizar_serial($serial);
    if (strlen($norm) !== 25) return null;
    $tipo = $norm[0];
    return (licencia_tipo_info($tipo) !== null) ? $tipo : null;
}

/**
 * Genera la llave serial determinística para nombre+usuario+tipo dados.
 * Solo esa combinación exacta produce esta llave.
 * El primer carácter indica el tipo de licencia.
 * @param string $nombre  Nombre de registro
 * @param string $usuario Usuario del registro
 * @param string $tipo    Tipo de licencia (M,Q,S,A,B,P); por defecto M
 * @return string Serial con formato XXXXX-XXXXX-XXXXX-XXXXX-XXXXX
 */
function licencia_generar_serial($nombre, $usuario, $tipo = 'M') {
    $tipo  = strtoupper((string)$tipo);
    $info  = licencia_tipo_info($tipo);
    if ($info === null) {
        throw new InvalidArgumentException('Tipo de licencia no válido: ' . $tipo);
    }
    $dato = licencia_normalizar($nombre) . '|' . licencia_normalizar($usuario) . '|' . $tipo;
    $hash = hash_hmac('sha256', $dato, LICENCIA_SECRETO, true);
    $cod  = licencia_b32_encode($hash);
    $cod  = $tipo . substr($cod, 0, 24); // 25 caracteres: tipo + 24 hash
    return substr($cod, 0, 5) . '-' . substr($cod, 5, 5) . '-' . substr($cod, 10, 5) . '-' . substr($cod, 15, 5) . '-' . substr($cod, 20, 5);
}

/**
 * Valida un serial contra el nombre, usuario y tipo codificado.
 * @param string $nombre
 * @param string $usuario
 * @param string $serial
 * @return bool
 */
function licencia_validar_serial($nombre, $usuario, $serial) {
    $tipo = licencia_tipo_desde_serial($serial);
    if ($tipo === null) return false;
    $esperado = licencia_normalizar_serial(licencia_generar_serial($nombre, $usuario, $tipo));
    $dado     = licencia_normalizar_serial($serial);
    return ($esperado !== '' && hash_equals($esperado, $dado));
}

/**
 * Cifra datos con AES-256-CBC. La clave se deriva del secreto embebido.
 * @param string $plano
 * @return string Base64(iv + ciphertext)
 */
function licencia_cifrar($plano) {
    $clave = hash('sha256', LICENCIA_SECRETO, true);
    $iv    = random_bytes(16);
    $ct    = openssl_encrypt($plano, 'aes-256-cbc', $clave, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv . $ct);
}

/**
 * Descifra datos generados por licencia_cifrar().
 * @param string $b64
 * @return string|null
 */
function licencia_descifrar($b64) {
    if (!is_string($b64) || $b64 === '') return null;
    $clave = hash('sha256', LICENCIA_SECRETO, true);
    $raw   = base64_decode($b64, true);
    if ($raw === false || strlen($raw) <= 16) return null;
    $iv      = substr($raw, 0, 16);
    $ct      = substr($raw, 16);
    $plano   = openssl_decrypt($ct, 'aes-256-cbc', $clave, OPENSSL_RAW_DATA, $iv);
    return ($plano === false) ? null : $plano;
}

/* ================= Backend Windows (Registro) ================= */

/**
 * Lee el valor cifrado de licencia desde el Registro de Windows.
 * @return string|null Base64 de la licencia o null si no existe.
 */
function licencia_windows_leer() {
    $ruta = LICENCIA_RUTA_REGISTRO;
    $cmd  = 'reg query "' . $ruta . "\" /v " . LICENCIA_NOMBRE_VALOR . ' 2>NUL';
    $salida = @shell_exec($cmd);
    if ($salida === null || $salida === false) return null;
    $salida = (string)$salida;
    foreach (preg_split('/\r?\n/', $salida) as $linea) {
        if (preg_match('/REG_SZ\s+(.+)$/i', trim($linea), $m)) {
            return trim($m[1]);
        }
    }
    return null;
}

/**
 * Escribe el valor cifrado de licencia en el Registro de Windows.
 * @param string $valor Base64 a guardar.
 * @return bool
 */
function licencia_windows_escribir($valor) {
    $ruta = LICENCIA_RUTA_REGISTRO;
    $cmd  = 'reg add "' . $ruta . '" /v ' . LICENCIA_NOMBRE_VALOR . ' /t REG_SZ /d "' . $valor . '" /f 2>NUL';
    $res  = @shell_exec($cmd);
    return ($res !== null && $res !== false);
}

/**
 * Elimina el valor de licencia del Registro de Windows (para re-registro).
 * @return bool
 */
function licencia_windows_borrar() {
    $ruta = LICENCIA_RUTA_REGISTRO;
    $cmd  = 'reg delete "' . $ruta . "\" /v " . LICENCIA_NOMBRE_VALOR . ' /f 2>NUL';
    $res  = @shell_exec($cmd);
    return ($res !== null && $res !== false);
}

/* ================= Backend Archivo (Linux / otros) ================= */

/**
 * Ruta del archivo de licencia en el disco de la máquina cliente.
 * @return string
 */
/**
 * Comprueba si una ruta (o su directory) cae dentro de open_basedir.
 * @param string $ruta
 * @return bool
 */
/**
 * Normaliza una ruta (separadores a '/', resuelve . y .., sin realpath).
 * @param string $ruta
 * @return string
 */
function licencia_normalizar_ruta($ruta) {
    $ruta = str_replace('\\', '/', (string)$ruta);
    $absoluta = (strpos($ruta, '/') === 0);
    $partes = array();
    foreach (explode('/', $ruta) as $p) {
        if ($p === '' || $p === '.') continue;
        if ($p === '..') { array_pop($partes); continue; }
        $partes[] = $p;
    }
    return ($absoluta ? '/' : '') . implode('/', $partes);
}

/**
 * Comprueba si una ruta (o su directory) cae dentro de open_basedir.
 * @param string $ruta
 * @return bool
 */
function licencia_dentro_open_basedir($ruta) {
    $obd = trim((string)ini_get('open_basedir'));
    if ($obd === '') return true;
    $candidata = rtrim(licencia_normalizar_ruta($ruta), '/') . '/';
    foreach (explode(PATH_SEPARATOR, $obd) as $base) {
        $base = trim($base);
        if ($base === '') continue;
        $b = rtrim(licencia_normalizar_ruta($base), '/') . '/';
        if (strpos($candidata, $b) === 0) return true;
    }
    return false;
}

function licencia_archivo_ruta() {
    $candidatas = array();
    $home = getenv('HOME');
    if (!is_string($home) || $home === '') {
        $home = getenv('USERPROFILE');
    }
    if (is_string($home) && $home !== '') {
        $candidatas[] = rtrim($home, '/\\') . '/.sigesnom_licencia.dat';
        $candidatas[] = rtrim($home, '/\\') . '/sigesnom_licencia.dat';
    }
    $candidatas[] = sys_get_temp_dir() . '/sigesnom_licencia.dat';
    $candidatas[] = '/home/uploads/sigesnom_licencia.dat';

    foreach ($candidatas as $ruta) {
        $dir = dirname($ruta);
        if (!licencia_dentro_open_basedir($dir)) continue;
        if (@is_dir($dir) && @is_writable($dir)) return $ruta;
    }
    return $candidatas[0];
}

/**
 * Lee el valor cifrado de licencia desde el archivo.
 * @return string|null
 */
function licencia_archivo_leer() {
    $ruta = licencia_archivo_ruta();
    if (!@is_file($ruta) || !@is_readable($ruta)) return null;
    $contenido = @file_get_contents($ruta);
    if (!is_string($contenido)) return null;
    $contenido = trim($contenido);
    // Compatibilidad con archivos antiguos con cabecera sigesnom://licencia?...
    if (strpos($contenido, 'sigesnom://licencia?') === 0) {
        return substr($contenido, strlen('sigesnom://licencia?'));
    }
    return $contenido;
}

/**
 * Escribe el valor cifrado de licencia en el archivo.
 * @param string $valor Base64 a guardar.
 * @return bool
 */
function licencia_archivo_escribir($valor) {
    $ruta = licencia_archivo_ruta();
    $tmp  = $ruta . '.' . getmypid() . '.tmp';
    $datos = $valor;
    $ok = @file_put_contents($tmp, $datos, LOCK_EX);
    if ($ok === false) return false;
    chmod($tmp, 0600);
    $ok = @rename($tmp, $ruta);
    if (!$ok) { @unlink($tmp); return false; }
    return true;
}

/**
 * Elimina el archivo de licencia (para re-registro).
 * @return bool
 */
function licencia_archivo_borrar() {
    $ruta = licencia_archivo_ruta();
    if (@is_file($ruta)) return @unlink($ruta);
    return true;
}

/* ================= API pública ================= */

/**
 * Comprueba si existe algún valor de licencia guardado (aunque esté dañado).
 * @return bool
 */
function licencia_tiene_valor_guardado() {
    if (licencia_backend() === 'windows') {
        return (licencia_windows_leer() !== null);
    }
    $ruta = licencia_archivo_ruta();
    return (@is_file($ruta) && @is_readable($ruta));
}

/**
 * Lee los datos de licencia guardados y los descifra.
 * @return array|null Datos de licencia o null.
 *   Campos: registro, usuario, serial, tipo, fecha_activacion (UNIX), info (array tipo)
 */
function licencia_leer() {
    if (licencia_backend() === 'windows') {
        $valor = licencia_windows_leer();
    } else {
        $valor = licencia_archivo_leer();
    }
    if ($valor === null || $valor === '') return null;
    $plano = licencia_descifrar($valor);
    if ($plano === null) return null;
    $d = json_decode($plano, true);
    if (!is_array($d)) return null;
    $serial = isset($d['k']) ? (string)$d['k'] : '';
    $tipo   = licencia_tipo_desde_serial($serial);
    if ($tipo === null) return null;
    return array(
        'registro'         => isset($d['r']) ? (string)$d['r'] : '',
        'usuario'          => isset($d['u']) ? (string)$d['u'] : '',
        'serial'           => $serial,
        'tipo'             => $tipo,
        'fecha_activacion' => isset($d['d']) ? (int)$d['d'] : time(),
        'huella'           => isset($d['m']) ? licencia_normalizar_fingerprint($d['m']) : '',
        'info'             => licencia_tipo_info($tipo),
    );
}

/**
 * Timestamp de vencimiento de la licencia (null si es permanente).
 * Suma meses de CALENDARIO sin desbordar el día: 31-ene + 1 mes = 28/29-feb
 * (no 3-mar). Conserva la hora/minuto/segundo de activación.
 * @param array|null $datos Datos de licencia (de licencia_leer()).
 * @return int|null
 */
function licencia_vencimiento($datos) {
    if ($datos === null) return null;
    $meses = isset($datos['info']['meses']) ? $datos['info']['meses'] : null;
    if ($meses === null) return null; // permanente
    $tz     = new DateTimeZone(date_default_timezone_get());
    $inicio = (new DateTimeImmutable('@' . (int)$datos['fecha_activacion']))->setTimezone($tz);
    $anio   = (int)$inicio->format('Y');
    $mes    = (int)$inicio->format('n');
    $dia    = (int)$inicio->format('j');
    $total  = ($anio * 12 + ($mes - 1)) + (int)$meses;
    $anioDest = intdiv($total, 12);
    $mesDest  = ($total % 12) + 1;
    // Si el mes destino tiene menos días, se ajusta al último día de ese mes.
    $ultimoDia = (int)$inicio->setDate($anioDest, $mesDest, 1)->format('t');
    $diaDest   = min($dia, $ultimoDia);
    return $inicio->setDate($anioDest, $mesDest, $diaDest)->getTimestamp();
}

/**
 * Comprueba si la licencia está vencida (o inválida).
 * @param array|null $datos Datos de licencia o null.
 * @return bool
 */
function licencia_vencida($datos) {
    if ($datos === null) return true;
    $vence = licencia_vencimiento($datos);
    if ($vence === null) return false; // permanente nunca vence
    return time() > (int)$vence;
}

/**
 * Comprueba si la fecha de activación de la licencia es posterior a la fecha actual del PC.
 * Se permite una tolerancia de 5 minutos por desfase de reloj.
 * @param array|null $datos
 * @return bool
 */
function licencia_fecha_futura($datos) {
    if ($datos === null || !isset($datos['fecha_activacion'])) return false;
    return ((int)$datos['fecha_activacion']) > (time() + 300);
}

/**
 * Días restantes hasta el vencimiento (0 si vence hoy o ya venció).
 * Cuenta días de CALENDARIO (medianoche a medianoche), sin redondear horas
 * residuales, para evitar el desfase de +1 día que producía ceil().
 * @param array|null $datos
 * @return int|null null si permanente/inválida
 */
function licencia_dias_restantes($datos) {
    $vence = licencia_vencimiento($datos);
    if ($vence === null) return null;
    $tz       = new DateTimeZone(date_default_timezone_get());
    $hoy      = new DateTimeImmutable('today', $tz);
    $diaVence = (new DateTimeImmutable('@' . (int)$vence))->setTimezone($tz)->setTime(0, 0, 0);
    $dias     = (int)$hoy->diff($diaVence)->format('%r%a');
    return max(0, $dias);
}

/**
 * Comprueba si el sistema está registrado, el serial es válido Y NO ha vencido.
 * @return bool
 */
function licencia_activada() {
    $datos = licencia_leer();
    if ($datos === null) return false;
    if ($datos['registro'] === '' || $datos['usuario'] === '' || $datos['serial'] === '') return false;
    if (!licencia_validar_serial($datos['registro'], $datos['usuario'], $datos['serial'])) return false;
    if (licencia_vencida($datos)) return false;
    if (licencia_fecha_futura($datos)) return false;
    // La licencia instalada queda vinculada a la huella del equipo actual.
    if ($datos['huella'] === '') return false;
    if (!hash_equals($datos['huella'], licencia_fingerprint_machine())) return false;
    return true;
}

/**
 * Etiqueta entre paréntesis con los días que faltan para el vencimiento:
 * "(en 27 días)", "(vence en: 27 días)", "(vence hoy)" o "(vencida)".
 * Las licencias permanentes no llevan etiqueta.
 * @param array|null $datos
 * @param bool       $conPrefijo Anteponer "vence en: " a la cantidad de días.
 * @return string Cadena vacía si no aplica.
 */
function licencia_etiqueta_dias_restantes($datos, $conPrefijo = false) {
    if ($datos === null) return '';
    $vence = licencia_vencimiento($datos);
    if ($vence === null) return '';
    $dias = licencia_dias_restantes($datos);
    if ((int)$dias === 0) return (time() > (int)$vence) ? ' (vencida)' : ' (vence hoy)';
    $cantidad = (int)$dias . ' ' . ((int)$dias === 1 ? 'día' : 'días');
    return ' (' . ($conPrefijo ? 'vence en: ' : 'en ') . $cantidad . ')';
}

/**
 * Etiqueta de estado lista para mostrar en cualquier vista.
 * Cuando la licencia está ACTIVA añade entre paréntesis los días restantes,
 * p.ej. "LICENCIA ACTIVA (en 27 días)". Las permanentes no llevan sufijo.
 *
 * @param array|null $datos   Datos de la licencia (null = no hay licencia).
 * @param string     $prefijo 'LICENCIA ' o '' según la vista.
 * @param bool       $activa  Estado ya calculado (evita releer la licencia).
 * @return string
 */
function licencia_etiqueta_estado($datos = null, $prefijo = 'LICENCIA ', $activa = null) {
    if ($datos === null) return 'SIN LICENCIA';
    if ($activa === null) $activa = licencia_activada();
    if ($activa) return $prefijo . 'ACTIVA' . licencia_etiqueta_dias_restantes($datos);
    $vence = licencia_vencimiento($datos);
    return $prefijo . (($vence !== null && (int)$vence < time()) ? 'VENCIDA' : 'INVALIDA');
}

/**
 * Texto de vencimiento listo para mostrar, con los días restantes entre
 * paréntesis: "25/10/2026 (en 27 días)", "25/10/2026 (vence en: 27 días)",
 * "25/10/2026 (vence hoy)".
 *
 * @param array|null $datos      Datos de la licencia (null = no hay licencia).
 * @param string     $sin_datos  Texto cuando no hay licencia.
 * @param bool       $conPrefijo Anteponer "vence en: " a la cantidad de días.
 * @return string
 */
function licencia_texto_vencimiento($datos, $sin_datos = '—', $conPrefijo = false) {
    if ($datos === null) return $sin_datos;
    $vence = licencia_vencimiento($datos);
    if ($vence === null) return 'Permanente (no vence)';
    return date('d/m/Y', $vence) . licencia_etiqueta_dias_restantes($datos, $conPrefijo);
}

/**
 * Guarda la licencia UNA sola vez (salvo que esté vencida, lo que permite
 * re-registrar con una nueva llave). Devuelve el estado almacenado.
 * @param string $nombre  Nombre de registro
 * @param string $usuario Usuario del registro
 * @param string $serial  Llave serial
 * @param int|null $fecha_activacion Para pruebas / re-registro (UNIX).
 * @param bool $reemplazar Permite sobrescribir una licencia que aún está
 *                         vigente (renovación solicitada por el usuario).
 * @return array|false Estado guardado o false si no se pudo.
 */
function licencia_guardar($nombre, $usuario, $serial, $fecha_activacion = null, $reemplazar = false) {
    $tipo = licencia_tipo_desde_serial($serial);
    if ($tipo === null) return false;
    $fecha = ($fecha_activacion === null) ? time() : (int)$fecha_activacion;
    $datosCheck = array(
        'fecha_activacion' => $fecha,
        'info' => licencia_tipo_info($tipo),
    );
    if (licencia_vencida($datosCheck) || licencia_fecha_futura($datosCheck)) return false;
    // Solo se re-registra si la licencia actual no es válida ni está activa,
    // salvo que se pida expresamente reemplazarla (renovación).
    if (!$reemplazar && licencia_activada()) return false;
    $plano = json_encode(array(
        'r' => licencia_normalizar($nombre),
        'u' => licencia_normalizar($usuario),
        'k' => licencia_normalizar_serial($serial),
        'd' => $fecha,
        'm' => licencia_fingerprint_machine(),
    ));
    $valor = licencia_cifrar($plano);
    $ok = (licencia_backend() === 'windows')
        ? licencia_windows_escribir($valor)
        : licencia_archivo_escribir($valor);
    if (!$ok) return false;
    return licencia_leer();
}

/**
 * Elimina la licencia guardada para permitir re-registro.
 * @return bool
 */
function licencia_borrar() {
    if (licencia_backend() === 'windows') {
        return licencia_windows_borrar();
    }
    return licencia_archivo_borrar();
}

/**
 * Ruta donde se almacena la licencia (informativo).
 * @return string
 */
function licencia_ruta_almacenamiento() {
    return licencia_backend() === 'windows'
        ? LICENCIA_RUTA_REGISTRO . '\\' . LICENCIA_NOMBRE_VALOR
        : licencia_archivo_ruta();
}

/**
 * Da formato legible XXXXX-XXXXX-XXXXX-XXXXX-XXXXX a un serial plano.
 * @param string $serial
 * @return string
 */
function licencia_formatear_serial($serial) {
    $norm = licencia_normalizar_serial($serial);
    if (strlen($norm) !== 25) return $serial;
    return substr($norm, 0, 5) . '-' . substr($norm, 5, 5) . '-' . substr($norm, 10, 5) . '-' . substr($norm, 15, 5) . '-' . substr($norm, 20, 5);
}

/* ================= Huella de máquina (fingerprint) ================= */

/**
 * Normaliza una huella de máquina (quitar guiones, mayúsculas).
 * @param string $fp
 * @return string
 */
function licencia_normalizar_fingerprint($fp) {
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$fp));
}

/**
 * Formatea una huella en grupos legibles XXXXX-XXXXX-XXXXX-XXXXX (4x5).
 * @param string $fp
 * @return string
 */
function licencia_formatear_fingerprint($fp) {
    $n = licencia_normalizar_fingerprint($fp);
    if (strlen($n) !== 20) return (string)$fp;
    return substr($n, 0, 5) . '-' . substr($n, 5, 5) . '-' . substr($n, 10, 5) . '-' . substr($n, 15, 5);
}

/**
 * Calcula la huella (fingerprint) del equipo actual.
 * Combina identificadores estables del sistema; con cache por request.
 * Devuelve 20 caracteres del alfabeto del serial (4 grupos de 5).
 * @return string
 */
function licencia_fingerprint_machine() {
    static $cache = null;
    if ($cache !== null) return $cache;
    $fuentes = array();

    $host = gethostname();
    if (is_string($host) && $host !== '') $fuentes[] = 'H:' . strtoupper($host);

    if (stripos(PHP_OS, 'win') === 0) {
        // MachineGuid: GUID único de la instalación de Windows (muy estable).
        $out = @shell_exec('reg query "HKLM\SOFTWARE\Microsoft\Cryptography" /v MachineGuid /reg:64 2>NUL');
        if ($out === null || $out === '') $out = @shell_exec('reg query "HKLM\SOFTWARE\Microsoft\Cryptography" /v MachineGuid 2>NUL');
        if (is_string($out)) {
            foreach (preg_split('/\r?\n/', $out) as $linea) {
                if (preg_match('/REG_SZ\s+([0-9A-Fa-f-]+)$/', trim($linea), $m)) {
                    $fuentes[] = 'G:' . strtoupper(trim($m[1]));
                    break;
                }
            }
        }
        // Número de serie del volumen C:
        $vol = @shell_exec('vol c: 2>NUL');
        if (is_string($vol) && preg_match('/([0-9A-F]{4})-([0-9A-F]{4})/i', $vol, $m)) {
            $fuentes[] = 'CV:' . strtoupper($m[1] . $m[2]);
        }
    } else {
        foreach (array('/etc/machine-id', '/sys/class/dmi/id/product_uuid', '/sys/class/dmi/id/board_serial') as $ruta_b) {
            $v = @file_get_contents($ruta_b);
            if (is_string($v)) {
                $v = trim($v);
                if ($v !== '') $fuentes[] = basename($ruta_b) . ':' . strtoupper($v);
            }
        }
    }

    sort($fuentes);
    $material = LICENCIA_SECRETO . "\n" . implode("\n", $fuentes);
    $hash = hash('sha256', $material, true);
    $cod  = licencia_b32_encode(substr($hash, 0, 12));
    $cache = strtoupper(substr($cod, 0, 20));
    return $cache;
}

/**
 * Huella del equipo actual en formato legible.
 * @return string
 */
function licencia_fingerprint_equipo() {
    return licencia_formatear_fingerprint(licencia_fingerprint_machine());
}

/* ================= Archivos .lic (exportar / importar) ================= */

/**
 * Exporta una licencia a un archivo .lic cifrado con los valores generados.
 * El archivo contiene el MISMO payload cifrado (AES-256-CBC) que se guardaría
 * en el equipo, con los campos r (registro), u (usuario), k (serial) y d
 * (fecha de activación). Así se puede importar en cualquier instalación.
 * @param string $ruta    Ruta del archivo .lic a crear.
 * @param string $nombre  Nombre de registro.
 * @param string $usuario Usuario del registro.
 * @param string $tipo    Tipo de licencia (M,Q,S,A,B,P).
 * @param int|null $fecha_activacion Para fijar vencimiento (pruebas).
 * @return array|false Datos de la licencia exportada o false si falla.
 */
function licencia_exportar($ruta, $nombre, $usuario, $tipo, $fecha_activacion = null, $huella_destino = null) {
    $info = licencia_tipo_info($tipo);
    if ($info === null) return false;
    $m = '';
    if ($huella_destino !== null && $huella_destino !== '') {
        $m = licencia_normalizar_fingerprint($huella_destino);
        if (strlen($m) !== 20) return false;
    }
    $serial = licencia_generar_serial($nombre, $usuario, $tipo);
    $plano = json_encode(array(
        'r' => licencia_normalizar($nombre),
        'u' => licencia_normalizar($usuario),
        'k' => licencia_normalizar_serial($serial),
        'd' => ($fecha_activacion === null) ? time() : (int)$fecha_activacion,
        'm' => $m,
    ));
    $contenido = licencia_cifrar($plano);
    if (@file_put_contents($ruta, $contenido, LOCK_EX) === false) return false;
    return licencia_leer_datos_planos($plano);
}

/**
 * Lee datos de licencia a partir del JSON plano ya construido.
 * @param string $plano JSON con r,u,k,d.
 * @return array|null
 */
function licencia_leer_datos_planos($plano) {
    $d = json_decode($plano, true);
    if (!is_array($d) || !isset($d['r'], $d['u'], $d['k'])) return null;
    $serial = isset($d['k']) ? (string)$d['k'] : '';
    $tipo   = licencia_tipo_desde_serial($serial);
    if ($tipo === null) return null;
    return array(
        'registro'         => (string)$d['r'],
        'usuario'          => (string)$d['u'],
        'serial'           => $serial,
        'tipo'             => $tipo,
        'fecha_activacion' => isset($d['d']) ? (int)$d['d'] : time(),
        'huella'           => isset($d['m']) ? licencia_normalizar_fingerprint($d['m']) : '',
        'info'             => licencia_tipo_info($tipo),
    );
}

/**
 * Lee y valida una licencia a partir de su texto (blob cifrado en Base64).
 * Acepta tambien la cabecera antigua "sigesnom://licencia?".
 * @param string $contenido Texto de la licencia.
 * @return array|null Datos de la licencia o null si falla.
 */
function licencia_leer_texto_lic($contenido) {
    if (!is_string($contenido)) return null;
    $contenido = trim($contenido);
    if ($contenido === '') return null;
    $valor = $contenido;
    // Compatibilidad con archivos antiguos con cabecera sigesnom://licencia?...
    if (strpos($contenido, 'sigesnom://licencia?') === 0) {
        $valor = substr($contenido, strlen('sigesnom://licencia?'));
    }
    $plano = licencia_descifrar($valor);
    if ($plano === null) return null;
    $d = json_decode($plano, true);
    if (!is_array($d) || !isset($d['r'], $d['u'], $d['k'])) return null;
    // El serial debe ser válido para los datos que contiene.
    if (!licencia_validar_serial($d['r'], $d['u'], $d['k'])) return null;
    return licencia_leer_datos_planos($plano);
}

/**
 * Lee un archivo .lic exportado (sin instalarlo).
 * @param string $ruta
 * @return array|null Datos de la licencia del archivo o null si falla.
 */
function licencia_leer_archivo_lic($ruta) {
    if (!is_file($ruta) || !is_readable($ruta)) return null;
    $contenido = @file_get_contents($ruta);
    if ($contenido === false) return null;
    return licencia_leer_texto_lic($contenido);
}

/**
 * Verifica el texto pegado/escrito de una licencia contra este equipo.
 * No instala nada: solo informa si el texto es una licencia vigente para esta PC.
 * @param string $texto Texto Base64 de la licencia.
 * @return array{ok:bool, mensaje:string, datos:?array, huella_destino:string, huella_equipo:string}
 */
function licencia_texto_verificar($texto) {
    $resp = array(
        'ok'             => false,
        'mensaje'        => 'Pegue el texto de la licencia para verificarlo.',
        'datos'          => null,
        'huella_destino' => '',
        'huella_equipo'  => '',
    );
    $texto = trim((string)$texto);
    if ($texto === '') {
        return $resp;
    }
    if (strlen($texto) > 8192) {
        $resp['mensaje'] = 'El texto es demasiado largo para ser una licencia.';
        return $resp;
    }
    $datos = licencia_leer_texto_lic($texto);
    if ($datos === null) {
        $resp['mensaje'] = 'El texto no corresponde a una licencia valida. Verifique que se copio completo.';
        return $resp;
    }
    $fp_actual = licencia_fingerprint_machine();
    if ($datos['huella'] !== '' && !hash_equals($datos['huella'], $fp_actual)) {
        $resp['mensaje']        = 'Esta licencia fue emitida para otro equipo. Solicite al proveedor una licencia para esta PC.';
        $resp['huella_destino'] = licencia_formatear_fingerprint($datos['huella']);
        $resp['huella_equipo']  = licencia_formatear_fingerprint($fp_actual);
        $resp['datos']          = $datos;
        return $resp;
    }
    if (licencia_vencida($datos)) {
        $resp['mensaje'] = 'La licencia está vencida y no puede importarse. Solicite una licencia vigente al proveedor.';
        $resp['datos']   = $datos;
        return $resp;
    }
    if (licencia_fecha_futura($datos)) {
        $resp['mensaje'] = 'La fecha de la licencia es posterior a la fecha del equipo y no puede utilizarse. Verifique la fecha/hora del PC o solicite una licencia válida.';
        $resp['datos']   = $datos;
        return $resp;
    }
    $meses = isset($datos['info']['meses']) ? $datos['info']['meses'] : null;
    $resp['ok']      = true;
    $resp['mensaje'] = 'Licencia valida para este equipo.';
    $resp['datos']   = array(
        'registro'  => $datos['registro'],
        'usuario'   => $datos['usuario'],
        'serial'    => licencia_formatear_serial($datos['serial']),
        'termino'   => isset($datos['info']['nombre']) ? $datos['info']['nombre'] : 'Permanente',
        'periodo'   => ($meses !== null) ? ((int)$meses === 1 ? '1 mes' : (int)$meses . ' meses') : 'Permanente',
        'vence'     => ($meses !== null) ? licencia_texto_vencimiento($datos, 'Sin vencimiento (Permanente)') : 'Sin vencimiento (Permanente)',
        'exclusiva' => ($datos['huella'] !== ''),
    );
    return $resp;
}

/**
 * Instala unos datos de licencia ya validados en este equipo.
 * Verifica que la licencia no este dirigida a otra maquina y que no haya
 * ya una licencia activa (en ese caso debe borrarse antes con licencia_borrar()).
 * @param array $datos Datos devueltos por licencia_leer_texto_lic().
 * @return array|false Datos instalados o false si no se pudo.
 */
function licencia_instalar_datos($datos) {
    if (!is_array($datos)) return false;
    if (licencia_vencida($datos)) return false;
    if (licencia_fecha_futura($datos)) return false;
    if (licencia_activada()) return false;
    $fp = licencia_fingerprint_machine();
    if ($datos['huella'] !== '' && !hash_equals($datos['huella'], $fp)) return false;
    return licencia_guardar($datos['registro'], $datos['usuario'], $datos['serial'], $datos['fecha_activacion']);
}

/**
 * Importa (instala) una licencia desde su texto en Base64, sin archivo.
 * @param string $contenido Texto de la licencia.
 * @return array|false Datos instalados o false si no se pudo.
 */
function licencia_importar_texto($contenido) {
    $datos = licencia_leer_texto_lic($contenido);
    if ($datos === null) return false;
    return licencia_instalar_datos($datos);
}

/**
 * Importa (instala) una licencia desde un archivo .lic exportado.
 * Se guarda únicamente si no hay una licencia válida activa en el equipo.
 * @param string $ruta Ruta del archivo .lic.
 * @return array|false Datos instalados o false si no se pudo.
 */
function licencia_importar_archivo($ruta) {
    $datos = licencia_leer_archivo_lic($ruta);
    if ($datos === null) return false;
    $ok = licencia_instalar_datos($datos);
    if ($ok === false) return false;
    // Marcar el .lic como "ya activado en este equipo" (un solo uso).
    if ($datos['huella'] === '' && is_writable($ruta)) {
        $plano = json_encode(array(
            'r' => $ok['registro'],
            'u' => $ok['usuario'],
            'k' => licencia_normalizar_serial($ok['serial']),
            'd' => $ok['fecha_activacion'],
            'm' => licencia_fingerprint_machine(),
        ));
        @file_put_contents($ruta, licencia_cifrar($plano), LOCK_EX);
    }
    return $ok;
}

/**
 * Ve la licencia instalada en este equipo (se usa desde CLI/herramienta).
 * @return string|null Descripción multilínea o null si no hay licencia.
 */
function licencia_descripcion_instalada() {
    if (!licencia_tiene_valor_guardado()) {
        return 'NO HAY LICENCIA INSTALADA en este equipo.' . "\nRuta esperada: " . licencia_ruta_almacenamiento();
    }
    $datos = licencia_leer();
    if ($datos === null) {
        return 'EXISTE UN VALOR DE LICENCIA pero no se pudo descifrar (corrupto o alterado).' . "\nRuta: " . licencia_ruta_almacenamiento();
    }
    $vence  = licencia_vencimiento($datos);
    $estado = licencia_etiqueta_estado($datos, '', licencia_activada());
    $lineas  = array();
    $lineas[] = 'Estado            : ' . $estado;
    $lineas[] = 'Registro          : ' . $datos['registro'];
    $lineas[] = 'Usuario           : ' . $datos['usuario'];
    $lineas[] = 'Tipo de licencia  : ' . $datos['info']['nombre'];
    $lineas[] = 'Llave serial      : ' . licencia_formatear_serial($datos['serial']);
    $fp = $datos['huella'];
    if ($fp !== '') {
        $coincide = hash_equals($fp, licencia_fingerprint_machine());
        $lineas[] = 'Vinculada a       : ' . licencia_formatear_fingerprint($fp) . ($coincide ? '  (este equipo)' : '  (OTRO EQUIPO)');
    }
    $lineas[] = 'Activada el       : ' . date('d/m/Y H:i:s', $datos['fecha_activacion']);
    $lineas[] = 'Vence el          : ' . (($vence === null) ? 'Nunca (licencia permanente)' : date('d/m/Y H:i:s', $vence) . (licencia_vencida($datos) ? '' : licencia_etiqueta_dias_restantes($datos)));
    if ($vence !== null) {
        $dias = licencia_dias_restantes($datos);
        $lineas[] = 'Días restantes    : ' . $dias;
    }
    $lineas[] = 'Almacenada en     : ' . licencia_ruta_almacenamiento();
    return implode("\n", $lineas);
}

/* ================= Utilidades para pruebas / CLI ================= */

/**
 * Ejecuta un test rápido de auto-diagnóstico del módulo.
 * @return array
 */
function licencia_test() {
    $nombre  = 'SiGesNom';
    $usuario = 'admin';
    $resultados = array(
        'backend'     => licencia_backend(),
        'tipos'       => array_keys(licencia_tipos()),
        'ruta'        => licencia_ruta_almacenamiento(),
        'generacion'  => array(),
        'validar_ok'  => true,
        'validar_nok' => true,
        'cifrar_descifrar' => (licencia_descifrar(licencia_cifrar('prueba-123')) === 'prueba-123'),
        'fingerprint' => array(),
    );
    $fp1 = licencia_fingerprint_machine();
    $fp2 = licencia_fingerprint_machine();
    $fpOk = (strlen($fp1) === 20
        && preg_match('/^[A-Z2-9]{20}$/', $fp1) === 1
        && strlen(licencia_normalizar_fingerprint(licencia_formatear_fingerprint($fp1))) === 20
        && hash_equals($fp1, $fp2));
    $resultados['fingerprint'] = array(
        'huella'    => licencia_formatear_fingerprint($fp1),
        'estable'   => $fpOk,
        'longitud'  => strlen($fp1),
        'formato'   => licencia_formatear_fingerprint($fp1),
    );
    foreach (licencia_tipos() as $tipo => $info) {
        $serial = licencia_generar_serial($nombre, $usuario, $tipo);
        $resultados['generacion'][$tipo] = array(
            'serial' => $serial,
            'len'    => strlen($serial),
            'tipo_leido' => licencia_tipo_desde_serial($serial),
            'valida' => licencia_validar_serial($nombre, $usuario, $serial),
        );
        if ($resultados['generacion'][$tipo]['tipo_leido'] !== $tipo) $resultados['validar_ok'] = false;
        if (!$resultados['generacion'][$tipo]['valida']) $resultados['validar_ok'] = false;
    }
    $resultados['validar_ok'] = $resultados['validar_ok'] && true;

    // Serial erróneo
    $malo = str_replace('M', 'Q', licencia_generar_serial($nombre, $usuario, 'M'));
    $resultados['validar_nok'] = !licencia_validar_serial($nombre, $usuario, $malo);

    // Pruebas con persistencia (solo si no hay una licencia real activa)
    $persistencia = array(
        'habia_licencia' => licencia_activada(),
        'guardar'        => null,
        'leer'           => null,
        'vencimiento'    => null,
        'vencida'        => null,
        'activada'       => null,
    );
    if (!licencia_activada()) {
        $serial_m = licencia_generar_serial($nombre, $usuario, 'M');
        $guardado = licencia_guardar($nombre, $usuario, $serial_m);
        $persistencia['guardar'] = ($guardado !== false);
        $leido = ($guardado !== false) ? licencia_leer() : null;
        $persistencia['leer'] = $leido;
        $persistencia['vencimiento'] = $leido ? array(time(), licencia_vencimiento($leido)) : null;
        $persistencia['vencida'] = $leido ? licencia_vencida($leido) : null;
        $persistencia['activada'] = licencia_activada();
        // Verificar que licencia_guardar rechaza licencias vencidas (guardia de negocio)
        $vencida_test = licencia_guardar($nombre, $usuario, $serial_m, time() - 40 * 86400);
        $persistencia['rechaza_vencida'] = ($vencida_test === false);
        licencia_borrar();
    }
    $resultados['persistencia'] = $persistencia;
    return $resultados;
}

/* ================= Acceso directo al archivo =================
 * Este módulo es una librería: solo debe usarse con require/include.
 * Si alguien abre su URL directamente se corta la ejecución y se
 * responde con una página informativa en vez de una página en blanco.
 */
if (isset($_SERVER['SCRIPT_FILENAME'])
    && @realpath($_SERVER['SCRIPT_FILENAME']) === @realpath(__FILE__)) {

    $dir_datos   = licencia_leer();
    $dir_activa  = ($dir_datos !== null) && licencia_activada();
    $dir_estado  = licencia_etiqueta_estado($dir_datos, 'LICENCIA ', $dir_activa);
    $dir_vence   = licencia_texto_vencimiento($dir_datos);
    $dir_destino = $dir_activa ? '../login.php' : '../licencia.php';
    $dir_boton   = $dir_activa ? 'Ir al sistema' : 'Registrar licencia';
    $dir_titulo  = $dir_activa ? 'Acceso restringido' : 'Licencia no activa';
    $dir_aviso   = 'Este archivo es un <b>módulo interno</b> del sistema de licencias y no se abre directamente desde el navegador.';

    if ($dir_activa) {
        $dir_detalle = 'El registro de este equipo est&aacute; correcto:<br><br>'
            . 'Estado&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: <b style="color:#4ade80;">' . htmlspecialchars($dir_estado) . '</b><br>'
            . 'Vence&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: <b>' . htmlspecialchars($dir_vence) . '</b>';
    } else {
        $dir_detalle = 'El registro de este equipo <b>no est&aacute; activo</b> (' . htmlspecialchars($dir_estado) . ').<br><br>'
            . 'Debe registrar la licencia para poder usar el sistema.';
    }

    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
    }
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
        <link rel="stylesheet" href="/responsive-global.css">
        <title><?php echo htmlspecialchars($dir_titulo); ?></title>
        <link rel="stylesheet" href="../css/font-awesome6.4.0/css/all.min.css">
        <style>
            body {
                margin: 0;
                padding: 2rem 1rem;
                background: linear-gradient(160deg, #f59e0b 0%, #7f1d1d 45%, #1c1917 100%);
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                color: #e2e8f0;
            }
            .dir-box {
                max-width: 560px;
                background: #1e1e2f;
                border: 1px solid rgba(255, 255, 255, 0.12);
                border-radius: 14px;
                padding: 1.75rem;
                line-height: 1.6;
                box-shadow: 0 18px 40px rgba(0, 0, 0, 0.45);
            }
            .dir-box h1 {
                margin: 0 0 0.75rem;
                font-size: 1.15rem;
                color: #fbbf24;
            }
            .dir-box p { margin: 0 0 0.5rem; font-size: 0.9rem; }
            .dir-box .dir-pie { font-size: 0.78rem; color: #94a3b8; margin-top: 1.25rem; }
            .dir-box a { color: #60a5fa; }
        </style>
    </head>
    <body>
        <div class="dir-box">
            <h1><i class="fas fa-shield-alt"></i> M&oacute;dulo de licencia</h1>
            <p><?php echo $dir_aviso; ?></p>
            <p><?php echo $dir_detalle; ?></p>
            <p class="dir-pie">
                Estado al <?php echo date('d/m/Y H:i'); ?> &middot;
                <a href="<?php echo htmlspecialchars($dir_destino); ?>"><?php echo htmlspecialchars($dir_boton); ?></a>
            </p>
        </div>
    </body>
    </html>
    <?php
    exit;
}