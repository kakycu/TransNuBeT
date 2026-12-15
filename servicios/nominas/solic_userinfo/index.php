<?php
// solic_userinfo/index.php - Consulta de salario protegida por CLAVE.
// Antes de entrar exige una clave que debe existir en el sistema
// (contraseñas de clasif_usuarios activos, verificadas por api.php).
// El reporte se muestra en una ventana con barra de títulos y X a la derecha
// que NO se cierra al hacer clic fuera.
// Tema visual: MAR (azul profundo) con acento CYAN, barra lateral izquierda y
// el footer corporativo del sistema fijo abajo.

require_once '../config/database.php';

// Si por un envío nativo del navegador la clave quedó en la URL
// (method=get legado o enlace guardado), se limpia de inmediato:
// nunca se lee ni se refleja nada de $_GET['clave'].
if (isset($_GET['clave']) || isset($_POST['clave'])) {
    header('Location: index.php');
    exit;
}

if (session_status() === PHP_SESSION_NONE) { session_start(); }
$su_autorizado = !empty($_SESSION['su_acceso']);
$su_tipo = ($su_autorizado && (($_SESSION['su_tipo'] ?? 'usuario') === 'trabajador')) ? 'trabajador' : 'usuario';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
?>

<!DOCTYPE html>
<html lang="es" data-theme="blue">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <link rel="stylesheet" href="/responsive-global.css">
    <title>Consulta de Salario - <?php echo htmlspecialchars(COMPANY_NAME, ENT_QUOTES, 'UTF-8'); ?></title>
	
<link rel="icon" href="data:image/svg+xml,
<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'>
<circle cx='28' cy='28' r='18' fill='%231E88E5'/>
<circle cx='28' cy='28' r='12' fill='white'/>
<path d='M41 41 L56 56' stroke='%231E88E5' stroke-width='6' stroke-linecap='round'/>
<text x='28' y='34' font-size='14' font-family='Arial' font-weight='bold' text-anchor='middle' fill='%232E7D32'>$</text>
</svg>">

    <link rel="stylesheet" href="../css/font-awesome6.4.0/css/all.min.css">
    <script src="../js/sweetalert2.all.min.js"></script>
    <script src="../js/pdfmake.min.js"></script>
    <script src="../js/vfs_fonts.js"></script>
    <style>
        :root {
            /* ===== Tema MAR (paleta del tema "blue" del sistema) ===== */
            --mar-bg: #152540;
            --mar-texto: #dce8ff;
            --mar-texto-suave: rgba(180, 210, 255, 0.65);
            --mar-superficie: rgba(12, 22, 42, 0.97);
            --mar-tarjeta: rgba(16, 30, 56, 0.72);
            --mar-borde: rgba(130, 190, 255, 0.14);
            --mar-hover: rgba(10, 20, 40, 0.5);

            /* ===== Color de énfasis: CYAN ===== */
            --accent: #06b6d4;
            --accent-rgb: 6, 182, 212;
            --accent-dark: #0891b2;
            --accent-light: #67e8f9;
            --accent-bg: rgba(6, 182, 212, 0.12);

            /* ===== Barra lateral (variables win-sidebar del tema blue) ===== */
            --sb-ancho: 15rem;
            --win-sidebar-bg: rgba(12, 22, 42, 0.97);
            --win-sidebar-border: rgba(130, 190, 255, 0.12);
            --win-sidebar-text: rgba(180, 210, 255, 0.78);
            --win-sidebar-text-dim: rgba(130, 190, 255, 0.5);
            --win-sidebar-item-bg: rgba(130, 190, 255, 0.05);
            --win-sidebar-item-border: rgba(130, 190, 255, 0.08);

            --exito: #34d399;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; }
        body {
            background: var(--mar-bg);
            color: var(--mar-texto);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding-bottom: 15.5rem; /* espacio para el footer fijo */
        }

        /* ===================== BARRA LATERAL IZQUIERDA ===================== */
        .su-sidebar {
            position: fixed; top: 0; left: 0; bottom: 0; z-index: 4500;
            width: var(--sb-ancho);
            display: flex; flex-direction: column;
            background: var(--win-sidebar-bg);
            border-right: 0.0625rem solid var(--win-sidebar-border);
            backdrop-filter: blur(0.9375rem);
            overflow-y: auto;
        }
        .su-side-logo {
            display: flex; align-items: center; justify-content: center;
            padding: 1.1rem 0.9rem;
            border-bottom: 0.0625rem solid var(--win-sidebar-border);
        }
        .su-side-logo img { height: 3rem; max-width: 100%; object-fit: contain; }
        .su-side-marca {
            text-align: center; font-size: 0.68rem; letter-spacing: 0.06em;
            color: var(--win-sidebar-text-dim); text-transform: uppercase;
            padding: 0.5rem 0.75rem 0.25rem;
        }
        .su-side-cat {
            font-size: 0.66rem; font-weight: 700; letter-spacing: 0.09em;
            text-transform: uppercase; color: var(--win-sidebar-text-dim);
            padding: 1rem 1.1rem 0.4rem;
        }
        .su-side-nav { display: flex; flex-direction: column; gap: 0.2rem; padding: 0 0.55rem 1rem; }
        .su-side-nav a {
            display: flex; align-items: center; gap: 0.65rem;
            padding: 0.55rem 0.7rem; border-radius: 0.5rem;
            color: var(--win-sidebar-text); text-decoration: none; font-size: 0.82rem;
            background: var(--win-sidebar-item-bg);
            border: 0.0625rem solid var(--win-sidebar-item-border);
            transition: all 0.2s ease;
        }
        .su-side-nav a i { width: 1.1rem; text-align: center; color: var(--accent-light); transition: color 0.2s ease; }
        .su-side-nav a:hover {
            background: var(--mar-hover); border-color: rgba(var(--accent-rgb), 0.35);
            color: var(--accent-light); transform: translateX(0.15rem);
        }
        .su-side-nav a:hover i { color: var(--accent); }
        .su-side-pie {
            margin-top: auto; padding: 0.85rem 1rem;
            border-top: 0.0625rem solid var(--win-sidebar-border);
            font-size: 0.66rem; color: var(--win-sidebar-text-dim); text-align: center;
        }
        .su-side-sep {
            height: 0.0625rem; margin: 0.7rem 0.55rem 0.6rem;
            background: linear-gradient(90deg, transparent, rgba(239,68,68,0.45), transparent);
        }
        .su-side-salir {
            display: flex; align-items: center; gap: 0.65rem; width: calc(100% - 1.1rem);
            margin: 0 0.55rem; padding: 0.55rem 0.7rem; border-radius: 0.5rem;
            font-size: 0.82rem; font-family: inherit; text-align: left;
            color: #fca5a5; background: rgba(239,68,68,0.08);
            border: 0.0625rem solid rgba(239,68,68,0.25); cursor: pointer;
            transition: all 0.2s ease;
        }
        .su-side-salir i { width: 1.1rem; text-align: center; color: #f87171; transition: color 0.2s ease; }
        .su-side-salir:hover { background: rgba(239,68,68,0.22); border-color: rgba(239,68,68,0.5); color:#fff; transform: translateX(0.15rem); }

        /* ===================== CONTENIDO PRINCIPAL ===================== */
        .su-contenido { margin-left: var(--sb-ancho); padding: 1.5rem 1.25rem 1rem; }
        .su-contenedor { max-width: 68rem; margin: 0 auto; }

        /* Encabezado de página (estilo cabecera del modal original) */
        .su-cabecera {
            display: flex; align-items: center; gap: 1rem;
            padding: 1rem 1.25rem; margin-bottom: 1.25rem;
            border: 0.0625rem solid var(--mar-borde); border-radius: 1rem;
            background: linear-gradient(135deg, rgba(var(--accent-rgb), 0.16) 0%, rgba(var(--accent-rgb), 0.05) 100%);
        }
        .su-cabecera p.su-cabecera-empresa {
            margin: 0.15rem 0 0; font-size: 0.98rem; font-weight: 700;
            color: var(--accent-light); letter-spacing: 0.03em;
        }
        .su-cabecera p.su-cabecera-slogan {
            margin: 0.05rem 0 0.2rem; font-size: 0.79rem; font-style: italic;
            color: var(--mar-texto-suave);
        }
        .su-cabecera-icono {
            width: 3rem; height: 3rem; flex: 0 0 auto;
            display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, var(--accent-dark), var(--accent));
            border-radius: 0.875rem; box-shadow: 0 0.25rem 0.875rem rgba(var(--accent-rgb), 0.35);
        }
        .su-cabecera h1 { margin: 0; font-size: 1.2rem; font-weight: 700; color: #fff; }
        .su-cabecera p { margin: 0; font-size: 0.85rem; color: var(--mar-texto-suave); }

        /* ===== Reloj analógico plano + hora digital + fecha ===== */
        .su-reloj {
            display: flex; align-items: center; gap: 0.95rem;
            margin-left: auto; padding-left: 1.1rem; flex: 0 0 auto;
        }
        .su-reloj-analog {
            width: 5rem; height: 5rem;
            filter: drop-shadow(0 0.3rem 0.55rem rgba(0,0,0,0.38));
        }
        .su-reloj-texto { display: flex; flex-direction: column; gap: 0.2rem; }
        .su-reloj-hora {
            font-size: 1.32rem; font-weight: 700; color: #fff;
            letter-spacing: 0.04em; font-variant-numeric: tabular-nums;
            display: flex; align-items: baseline; gap: 0.4rem;
        }
        .su-reloj-hora i { color: var(--accent-light); font-size: 1rem; align-self: center; }
        .su-reloj-hora small { font-size: 0.68rem; font-weight: 600; color: var(--accent-light); letter-spacing: 0.08em; }
        .su-reloj-fecha { font-size: 0.79rem; color: var(--mar-texto-suave); }
        .su-reloj-fecha i { color: var(--accent-light); margin-right: 0.3rem; }

        /* Logo sigesnom bajo el texto de consulta pública (compacto, sin scroll) */
        .su-logo-central { display: flex; justify-content: center; margin: 0.7rem auto 0; }
        .su-logo-central img {
            width: min(20rem, 68vw); height: auto;
            filter: drop-shadow(0 0.35rem 0.7rem rgba(0,0,0,0.4));
        }

        .su-tarjeta {
            border: 0.0625rem solid var(--mar-borde); border-radius: 1rem;
            background: var(--mar-tarjeta); padding: 1.25rem;
        }
        .su-fila { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: flex-end; }
        .su-campo { flex: 1 1 14rem; min-width: 12rem; }
        .su-campo label { display: block; margin-bottom: 0.25rem; font-size: 0.8rem; color: rgba(220,232,255,0.85); }
        .su-campo label i { color: var(--accent-light); margin-right: 0.25rem; }

        .su-input, .su-select {
            width: 100%; padding: 0.45rem 0.625rem; font-size: 0.875rem;
            color: #fff; outline: none;
            background: rgba(10, 20, 40, 0.6);
            border: 0.0625rem solid rgba(130, 190, 255, 0.3); border-radius: 0.375rem;
        }
        .su-input:focus, .su-select:focus { border-color: var(--accent); box-shadow: 0 0 0 0.1875rem rgba(var(--accent-rgb), 0.18); }
        .su-select option { background: #0c162a; color: #fff; }
        .su-select:disabled { opacity: 0.55; cursor: not-allowed; }

        .su-buscador { position: relative; }
        .su-buscador-grupo { display: flex; }
        .su-buscador-grupo .su-adorno {
            display: flex; align-items: center; padding: 0 0.625rem;
            background: rgba(var(--accent-rgb), 0.15); border: 0.0625rem solid rgba(130, 190, 255, 0.3);
            border-right: none; border-radius: 0.375rem 0 0 0.375rem; color: var(--accent-light);
        }
        .su-buscador-grupo .su-input { border-radius: 0 0.375rem 0.375rem 0; }
        .su-btn-limpiar {
            padding: 0 0.7rem; cursor: pointer; color: #fca5a5;
            background: rgba(239,68,68,0.2); border: 0.0625rem solid rgba(239,68,68,0.3);
            border-left: none; border-radius: 0 0.375rem 0.375rem 0;
        }
        .su-btn-desplegar {
            padding: 0 0.7rem; cursor: pointer; color: var(--accent-light);
            background: rgba(var(--accent-rgb), 0.18); border: 0.0625rem solid rgba(var(--accent-rgb), 0.35);
            border-left: none; transition: background 0.2s;
        }
        .su-btn-desplegar:hover { background: rgba(var(--accent-rgb), 0.38); color: #fff; }
        .su-resultados {
            position: absolute; top: calc(100% + 0.25rem); left: 0; right: 0; z-index: 1100;
            max-height: 15.625rem; overflow-y: auto; display: none;
            background: #0c162a; border: 0.0625rem solid rgba(130, 190, 255, 0.3); border-radius: 0.375rem;
        }
        .su-resultados a {
            display: block; padding: 0.45rem 0.75rem; color: #fff;
            text-decoration: none; font-size: 0.85rem; cursor: pointer;
        }
        .su-resultados a:hover { background: rgba(var(--accent-rgb), 0.15); color: var(--accent-light); }
        .su-resultados small { color: var(--mar-texto-suave); }
        .su-info-trabajador { margin-top: 0.4rem; font-size: 0.8rem; color: var(--mar-texto-suave); }
        .su-info-trabajador strong { color: #fff; }

        .su-btn-generar {
            flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem;
            padding: 0.55rem 1.1rem; font-size: 0.875rem; font-weight: 600; color: #fff; cursor: pointer;
            background: linear-gradient(135deg, var(--accent), var(--accent-dark));
            border: none; border-radius: 0.5rem;
            box-shadow: 0 0.25rem 0.875rem rgba(var(--accent-rgb), 0.3);
        }
        .su-btn-generar:hover { filter: brightness(1.15); transform: translateY(-0.0625rem); }
        .su-btn-generar:disabled { opacity: 0.45; cursor: not-allowed; filter: none; transform: none; box-shadow: none; }

        /* SweetAlert siempre por delante del portal de acceso, la ventana-modal y los ISO */
        .swal2-container { z-index: 99999 !important; }

        /* ===================== VENTANA-MODAL ===================== */
        .su-overlay {
            position: fixed; inset: 0; z-index: 7000; display: none;
            background: rgba(2, 6, 23, 0.78); backdrop-filter: blur(0.2rem);
        }
        .su-overlay.abierta { display: block; }
        .su-ventana {
            position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%);
            width: min(68rem, 94vw); height: min(52rem, 88vh);
            display: flex; flex-direction: column;
            background: var(--mar-superficie); border: 0.0625rem solid rgba(255,255,255,0.14);
            border-radius: 0.75rem; overflow: hidden;
            box-shadow: 0 1.5rem 4rem rgba(0,0,0,0.65);
        }
        .su-barra-titulos {
            display: flex; align-items: center; gap: 0.75rem; flex: 0 0 auto;
            padding: 0.5rem 0.875rem; cursor: move; user-select: none;
            background: linear-gradient(135deg, var(--accent) 0%, var(--accent-dark) 100%);
            border-bottom: 0.0625rem solid rgba(255,255,255,0.18);
        }
        /* Botón X pegado al EXTREMO derecho de la barra (final del modal) */
        .su-btn-x {
            order: 10; margin-left: auto;
            width: 1.75rem; height: 1.75rem; flex: 0 0 auto;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.85rem; color: #fff; cursor: pointer;
            background: rgba(255, 255, 255, 0.16); border: none;
            border-radius: 0.375rem; transition: background 0.2s;
        }
        .su-btn-x:hover { background: #ef4444; color: #fff; }
        .su-titulo-icono {
            width: 2.25rem; height: 2.25rem; flex: 0 0 auto;
            display: flex; align-items: center; justify-content: center;
            background: rgba(255,255,255,0.14); border-radius: 0.625rem; color: #fff;
        }
        .su-titulos h5 { margin: 0; font-size: 1.02rem; font-weight: 700; color: #fff; }
        .su-titulos p { margin: 0; font-size: 0.73rem; color: rgba(255,255,255,0.75); }

        .su-ventana-cuerpo { flex: 1 1 auto; overflow-y: auto; padding: 1.25rem; }
        .su-pie {
            flex: 0 0 auto; display: flex; justify-content: space-between; align-items: center;
            gap: 0.75rem; padding: 0.75rem 1rem; flex-wrap: wrap;
            border-top: 0.0625rem solid var(--mar-borde); background: rgba(0,0,0,0.28);
        }
        .su-pie-grupo { display: flex; gap: 0.5rem; position: relative; }

        .su-btn {
            display: inline-flex; align-items: center; gap: 0.45rem;
            padding: 0.5rem 0.9rem; font-size: 0.82rem; font-weight: 600;
            color: var(--mar-texto); cursor: pointer;
            background: rgba(130,190,255,0.1); border: 0.0625rem solid rgba(130,190,255,0.3);
            border-radius: 0.5rem;
        }
        .su-btn:hover { background: var(--mar-hover); border-color: var(--accent); color: var(--accent-light); }
        .su-btn-primario { background: linear-gradient(135deg, var(--accent), var(--accent-dark)); border-color: transparent; color: #fff; }
        .su-btn-primario:hover { background: linear-gradient(135deg, var(--accent), var(--accent-dark)); filter: brightness(1.15); color: #fff; }
        .su-btn-exito { background: linear-gradient(135deg, #059669, #047857); border-color: transparent; color: #fff; }
        .su-btn-exito:hover { background: linear-gradient(135deg, #059669, #047857); filter: brightness(1.15); color: #fff; }

        .su-dropdown { position: relative; }
        .su-dropdown-menu {
            display: none; position: absolute; right: 0; bottom: calc(100% + 0.3rem); z-index: 7100;
            min-width: 13rem; padding: 0.3rem 0;
            background: #0c162a; border: 0.0625rem solid var(--mar-borde); border-radius: 0.5rem;
            box-shadow: 0 0.75rem 1.5rem rgba(0,0,0,0.5);
        }
        .su-dropdown-menu.abierto { display: block; }
        .su-dropdown-menu a {
            display: flex; align-items: center; gap: 0.5rem;
            padding: 0.45rem 0.9rem; color: var(--mar-texto); text-decoration: none; font-size: 0.82rem;
        }
        .su-dropdown-menu a:hover { background: rgba(var(--accent-rgb), 0.15); color: var(--accent-light); }

        /* ===== Resultados (mismo aspecto que el modal original) ===== */
        .su-centrado { text-align: center; margin-bottom: 0.9rem; }
        .su-centrado h4 { margin: 0 0 0.25rem; letter-spacing: 0.02em; color: #fff; }
        .su-centrado .empresa { margin: 0 0 0.4rem; color: var(--mar-texto-suave); font-size: 0.85rem; }
        .su-meta { display: flex; justify-content: center; gap: 1.5rem; flex-wrap: wrap; font-size: 0.85rem; }
        .su-tabla-scroll { overflow-x: auto; }
        table.su-tabla { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
        table.su-tabla thead th {
            position: sticky; top: 0; background: #12233f; z-index: 1;
            padding: 0.55rem 0.75rem; text-align: right; color: var(--accent-light); font-weight: 600;
            border-bottom: 0.0625rem solid var(--mar-borde);
        }
        table.su-tabla thead th:first-child { text-align: left; }
        table.su-tabla td { padding: 0.5rem 0.75rem; border-bottom: 0.0625rem solid rgba(130,190,255,0.07); text-align: right; }
        table.su-tabla td:first-child { text-align: left; }
        table.su-tabla tbody tr:hover { background: var(--mar-hover); }
        tr.su-sep-tipo td { background: rgba(var(--accent-rgb), 0.12) !important; font-weight: 700; }
        .su-badge {
            display: inline-block; padding: 0.25rem 0.625rem; border-radius: 0.75rem;
            font-size: 0.72rem; font-weight: 600; white-space: normal;
        }
        .su-neto { font-weight: 700; color: var(--exito); }
        tfoot tr td { background: rgba(52,211,153,0.1); font-weight: 700; color: var(--exito); padding: 0.55rem 0.75rem; text-align: right; }
        tfoot tr td:first-child { text-align: left; color: #fff; }
        .sin-datos { text-align: center; color: var(--mar-texto-suave); padding: 1rem 0; }

        /* ===== Paginación de resultados (vista en pantalla del modal) ===== */
        .su-paginador {
            display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap;
            margin-top: 0.75rem; padding: 0.5rem 0.75rem;
            background: rgba(18, 35, 63, 0.6); border: 0.0625rem solid var(--mar-borde);
            border-radius: 0.5rem; font-size: 0.78rem; color: var(--mar-texto-suave);
        }
        .su-paginador b { color: #fff; }
        .su-pag-info { white-space: nowrap; }
        .su-pag-controles { display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; }
        .su-pag-select {
            background: #0d1a30; color: #dfe9f7; border: 0.0625rem solid var(--mar-borde);
            border-radius: 0.375rem; padding: 0.28rem 0.4rem; font-size: 0.75rem;
        }
        .su-pag-texto { font-size: 0.72rem; }
        .su-pag-btn {
            display: inline-flex; align-items: center; justify-content: center;
            width: 1.9rem; height: 1.9rem; border-radius: 0.375rem;
            background: rgba(var(--accent-rgb), 0.15); color: var(--accent-light);
            border: 0.0625rem solid rgba(var(--accent-rgb), 0.4); cursor: pointer;
            transition: background 0.15s ease;
        }
        .su-pag-btn:hover:not(:disabled) { background: rgba(var(--accent-rgb), 0.3); }
        .su-pag-btn:disabled { opacity: 0.35; cursor: not-allowed; }
        .su-pag-actual { color: #fff; font-weight: 600; min-width: 6.5rem; text-align: center; white-space: nowrap; }

        /* ===================== FOOTER CORPORATIVO FIJO ===================== */
        .su-corp-footer {
            --corp-bg: rgba(10, 16, 30, 0.92);
            --corp-border: rgba(130, 190, 255, 0.1);
            --corp-bar-bg: rgba(10, 20, 40, 0.4);
            --corp-bar-border: rgba(130, 190, 255, 0.08);
            --corp-bottom-bg: rgba(0, 0, 0, 0.18);
            --corp-bottom-border: rgba(130, 190, 255, 0.07);
            --corp-copy-bg: rgba(0, 0, 0, 0.3);
            --corp-text-strong: #f1f5f9;
            --corp-text-muted: #8fa3c4;
            --corp-accent: var(--accent);
            --corp-accent-2: var(--accent-light);
            --corp-icon-bg: rgba(var(--accent-rgb), 0.08);
            --corp-icon-border: rgba(var(--accent-rgb), 0.18);
            --corp-icon-hover-bg: rgba(var(--accent-rgb), 0.18);
            --corp-icon-hover-border: var(--accent);
            --corp-separator: rgba(143, 163, 196, 0.35);
            position: fixed; left: var(--sb-ancho); right: 0; bottom: 0; z-index: 4200;
            background: var(--corp-bg) !important;
            backdrop-filter: blur(0.9375rem); -webkit-backdrop-filter: blur(0.9375rem);
            border-top: 0.0625rem solid var(--corp-border) !important;
            border-radius: 1rem 1rem 0 0;
            overflow: hidden;
        }
        .corp-bar { padding: 0.85rem 1.25rem; background: var(--corp-bar-bg); border-bottom: 0.0625rem solid var(--corp-bar-border); }
        .corp-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(12.5rem, 1fr));
            gap: 0.9rem; align-items: center;
        }
        .corp-item { display: flex; align-items: center; gap: 0.7rem; cursor: pointer; }
        .corp-icono {
            width: 2.4rem; height: 2.4rem; flex: 0 0 auto;
            background: var(--corp-icon-bg); border: 0.0625rem solid var(--corp-icon-border);
            border-radius: 0.75rem; display: flex; align-items: center; justify-content: center;
            font-size: 1.05rem; color: var(--corp-accent); transition: all 0.3s ease;
        }
        .corp-item:hover .corp-icono {
            background: var(--corp-icon-hover-bg); border-color: var(--corp-icon-hover-border);
            transform: scale(1.06); box-shadow: 0 0 0.9375rem rgba(var(--accent-rgb), 0.25);
        }
        .corp-info { display: flex; flex-direction: column; }
        .corp-info strong { font-size: 0.72rem; font-weight: 600; color: var(--corp-text-strong); letter-spacing: 0.0188rem; text-transform: uppercase; }
        .corp-info span { font-size: 0.66rem; color: var(--corp-text-muted); margin-top: 0.0625rem; }
        .corp-bottom {
            padding: 0.7rem 1.25rem; background: var(--corp-bottom-bg);
            border-bottom: 0.0625rem solid var(--corp-bottom-border);
            display: grid; grid-template-columns: 1fr auto 1fr; gap: 0.9rem; align-items: center;
        }
        .corp-persona { display: flex; align-items: center; gap: 0.55rem; }
        .corp-persona.der { justify-content: flex-end; text-align: right; }
        .corp-persona strong { color: var(--corp-text-strong); font-size: 0.82rem; }
        .corp-persona small { color: var(--corp-text-muted); font-size: 0.68rem; }
        .corp-persona i { color: var(--corp-accent); font-size: 1.05rem; }
        .corp-persona i.violeta { color: var(--corp-accent-2); }
        .corp-insignia {
            display: inline-flex; align-items: center; gap: 0.375rem;
            padding: 0.3125rem 0.875rem; background: rgba(var(--accent-rgb), 0.1);
            border-radius: 6.25rem; font-size: 0.7rem; font-weight: 600;
            color: var(--corp-accent); border: 0.0625rem solid rgba(var(--accent-rgb), 0.25);
        }
        .corp-copy {
            padding: 0.55rem 1.25rem; background: var(--corp-copy-bg);
            font-size: 0.7rem; color: var(--corp-text-muted);
            display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 0.6rem;
        }
        .corp-copy-logo { display: flex; align-items: center; gap: 0.5rem; }
        .corp-copy-logo img { filter: brightness(0) invert(1); opacity: 0.92; }
        .corp-copy-logo strong { color: var(--corp-text-muted); font-weight: 600; }
        .corp-links { display: flex; align-items: center; gap: 0.75rem; }
        .corp-link { color: var(--corp-text-muted); text-decoration: none; font-size: 0.7rem; display: inline-flex; align-items: center; gap: 0.25rem; transition: color 0.2s; }
        .corp-link:hover { color: var(--corp-accent); }

        /* Modal informativo del footer (ISO 27001, etc.) */
        .iso-overlay {
            position: fixed; inset: 0; background: rgba(2, 6, 23, 0.72);
            z-index: 9000; display: none; flex-direction: column;
            align-items: center; justify-content: center; padding: 1.25rem;
        }
        .iso-caja {
            background: #101c33; color: #dbe6f8; border-radius: 0.75rem;
            box-shadow: 0 1.25rem 3.75rem rgba(0, 0, 0, 0.6);
            max-width: 35rem; width: 100%; overflow: hidden;
            border: 0.0625rem solid rgba(130, 190, 255, 0.14);
        }
        .iso-barra {
            display: flex; align-items: center; gap: 0.625rem; padding: 0.75rem 1rem;
            background: linear-gradient(135deg, var(--accent), var(--accent-dark));
            border-bottom: 0.0625rem solid rgba(255,255,255,0.12);
        }
        .iso-barra .tt-icono { font-size: 1.125rem; color: #fff; }
        .iso-barra .tt-texto { font-size: 0.9375rem; font-weight: 700; color: #fff; flex: 1; }
        .iso-cerrar {
            width: 1.875rem; height: 1.875rem; border: none; cursor: pointer;
            background: rgba(255,255,255,0.14); color: #fff; font-size: 1.125rem;
            line-height: 1; border-radius: 0.5rem; transition: all 0.2s;
        }
        .iso-cerrar:hover { background: #ef4444; }
        .iso-cuerpo { padding: 1.5rem 1.75rem 1.625rem; text-align: left; }
        .iso-cuerpo .iso-empresa { font-size: 1.0625rem; font-weight: 700; color: #fff; line-height: 1.35; margin-bottom: 0.375rem; }
        .iso-cuerpo .iso-empresa i { color: var(--accent-light); margin-right: 0.5rem; }
        .iso-cuerpo .iso-sub { font-size: 0.8125rem; color: #93a8cc; margin-bottom: 1.125rem; }
        .iso-scroll { max-height: 18.75rem; overflow-y: auto; padding-right: 0.375rem; }
        .iso-scroll h4 { font-size: 0.9062rem; font-weight: 700; color: var(--accent-light); margin: 0.875rem 0 0.375rem; }
        .iso-scroll h4:first-child { margin-top: 0; }
        .iso-scroll p { font-size: 0.8125rem; color: #c3d2ec; line-height: 1.55; margin-bottom: 0.625rem; }
        .iso-acciones {
            display: flex; gap: 0.625rem; justify-content: flex-end; margin-top: 1.125rem;
            padding-top: 0.875rem; border-top: 0.0625rem solid rgba(130,190,255,0.12);
        }
        .iso-btn-ok {
            background: linear-gradient(135deg, var(--accent), var(--accent-dark)); color: #fff;
            border: none; border-radius: 0.5rem; padding: 0.625rem 1.5rem;
            font-size: 0.8438rem; font-weight: 600; cursor: pointer; transition: all 0.2s;
        }
        .iso-btn-ok:hover { transform: translateY(-0.0625rem); box-shadow: 0 0.375rem 1.125rem rgba(var(--accent-rgb), 0.4); }

        /* ===================== PORTAL DE ACCESO POR CLAVE ===================== */
        .su-gate-overlay {
            position: fixed; inset: 0; z-index: 9500;
            display: none; align-items: center; justify-content: center; padding: 1rem;
            /* Translúcido: la página se ve detrás, atenuada y bloqueada */
            background:
                radial-gradient(circle at 15% 15%, rgba(6,182,212,.12), transparent 45%),
                radial-gradient(circle at 85% 85%, rgba(6,182,212,.07), transparent 45%),
                linear-gradient(160deg, rgba(11,23,48,.80) 0%, rgba(21,37,64,.74) 45%, rgba(2,6,23,.82) 100%);
            backdrop-filter: blur(0.1875rem);
            -webkit-backdrop-filter: blur(0.1875rem);
        }
        .su-gate-overlay.abierta { display: flex; }
		
.gate-icono{
    display:flex;
    justify-content:center;
    align-items:center;
    margin:0 auto 20px auto;
}

.gate-icono img{
    width:96px;
    height:96px;
    object-fit:contain;
    filter:
        drop-shadow(0 0 8px rgba(13,110,253,.6))
        drop-shadow(0 0 16px rgba(13,110,253,.4))
        drop-shadow(0 0 24px rgba(13,110,253,.3));
}


        .gate-caja {
            width: min(26rem, 94vw);
            background: rgba(12, 22, 42, 0.92);
            border: 0.0625rem solid rgba(6,182,212,0.35);
            border-radius: 1rem;
            box-shadow: 0 1.5rem 3.5rem rgba(0,0,0,0.6), 0 0 2rem rgba(6,182,212,0.08);
            padding: 2rem 1.75rem 1.75rem;
            text-align: center;
        }

        .gate-caja h1 { margin: 0 0 0.25rem; font-size: 1.18rem; color: #fff; }
        .gate-caja h2 { margin: 0 0 0.35rem; font-size: 0.92rem; font-weight: 600; color: var(--accent-light); letter-spacing: 0.03em; }
        .gate-caja .gate-slogan { margin: 0 0 1.35rem; font-size: 0.78rem; font-style: italic; color: rgba(180,210,255,0.55); }
        .gate-alerta {
            margin: -0.55rem 0 1.15rem;
            font-size: 0.74rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            animation: gateFadeColores 2.6s ease-in-out infinite;
        }
        @keyframes gateFadeColores {
            0%, 100% { color: #facc15; text-shadow: 0 0 0.75rem rgba(250,204,21,0.35); }
            50%      { color: #38bdf8; text-shadow: 0 0 0.75rem rgba(56,189,248,0.35); }
        }
        .gate-campo { position: relative; margin-bottom: 1rem; text-align: left; }
        .gate-campo label { display: block; font-size: 0.8rem; margin-bottom: 0.3rem; color: rgba(220,232,255,0.85); }
        .gate-campo input {
            width: 100%; padding: 0.65rem 2.7rem 0.65rem 0.8rem; font-size: 0.95rem;
            color: #fff; outline: none; letter-spacing: 0.12em;
            background: rgba(10, 20, 40, 0.6);
            border: 0.0625rem solid rgba(130, 190, 255, 0.3); border-radius: 0.5rem;
        }
        .gate-campo input:focus { border-color: var(--accent); box-shadow: 0 0 0 0.1875rem rgba(var(--accent-rgb), 0.18); }
        .gate-ojo {
            position: absolute; right: 0.5rem; bottom: 0.45rem;
            width: 2rem; height: 2rem; cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            background: transparent; border: none; color: rgba(180,210,255,0.6);
        }
        .gate-ojo:hover { color: var(--accent-light); }
        .gate-botones { display: flex; gap: 0.625rem; }
        .gate-botones .gate-btn { flex: 1; width: auto; }
        button.gate-btn.gate-btn-inicio,
        button.gate-btn.gate-btn-inicio:hover {
            background: #22c55e;
            box-shadow: 0 0.35rem 1rem rgba(34,197,94,0.30);
        }
        button.gate-btn.gate-btn-inicio:hover { background: #16a34a; filter: none; }
        .gate-btn {
            width: 100%; padding: 0.7rem 1rem; font-size: 0.95rem; font-weight: 700;
            color: #fff; cursor: pointer;
            background: linear-gradient(135deg, var(--accent), var(--accent-dark));
            border: none; border-radius: 0.5rem;
            box-shadow: 0 0.35rem 1rem rgba(var(--accent-rgb), 0.35);
            transition: filter 0.2s, transform 0.1s;
        }
        .gate-btn:hover { filter: brightness(1.12); }
        .gate-btn:active { transform: translateY(0.05rem); }
        .gate-btn[disabled] { opacity: 0.65; cursor: wait; }
        .gate-nota { margin-top: 1.1rem; font-size: 0.78rem; color: #ffffff; opacity: 1; line-height: 1.55; }
        .gate-nota i { color: var(--accent-light); margin-right: 0.25rem; }

        /* ===== Pestañas de modo de acceso: Usuario / Trabajador ===== */
        .gate-tabs { display: flex; gap: 0.5rem; margin: 0 0 1rem; }
        .gate-tab {
            flex: 1; padding: 0.55rem 0.5rem; font-size: 0.85rem; font-weight: 700;
            color: rgba(180,210,255,0.7); cursor: pointer; text-align: center;
            background: rgba(10, 20, 40, 0.6); border: 0.0625rem solid rgba(130, 190, 255, 0.25);
            border-radius: 0.5rem; transition: all 0.2s ease; font-family: inherit;
        }
        .gate-tab i { margin-right: 0.35rem; }
        .gate-tab:hover { color: var(--accent-light); border-color: rgba(var(--accent-rgb), 0.5); }
        .gate-tab.activa {
            color: #fff;
            background: linear-gradient(135deg, var(--accent), var(--accent-dark));
            border-color: transparent;
            box-shadow: 0 0.3rem 0.9rem rgba(var(--accent-rgb), 0.35);
        }
        .gate-campo input.gate-input-limpio { letter-spacing: 0.04em; }
        .gate-campo input.sin-ojo { padding-right: 0.75rem; }

        /* ===== Aviso de modo Trabajador (consulta limitada) ===== */
        .su-aviso-trabajador {
            display: flex; align-items: center; gap: 0.5rem;
            margin-bottom: 0.85rem; padding: 0.55rem 0.8rem;
            font-size: 0.8rem; color: var(--accent-light);
            background: rgba(var(--accent-rgb), 0.1);
            border: 0.0625rem solid rgba(var(--accent-rgb), 0.35);
            border-radius: 0.5rem;
        }

        /* ===== Vistas internas (Salario / Vacaciones) ===== */
        .su-side-nav a.activa {
            background: linear-gradient(135deg, rgba(var(--accent-rgb), 0.28), rgba(var(--accent-rgb), 0.10));
            border-color: rgba(var(--accent-rgb), 0.5);
            color: #fff;
            box-shadow: 0 0 0.6rem rgba(var(--accent-rgb), 0.15);
        }
        .su-side-nav a.activa i { color: #fff; }
        .su-saldo-cero { color: var(--mar-texto-suave); }
        .su-saldo-positivo { color: var(--exito); font-weight: 700; }
        .su-saldo-negativo { color: #f87171; font-weight: 700; }
        table.su-tabla tfoot td {
            font-weight: 700; color: #fff;
            background: rgba(10, 20, 40, 0.7);
            border-top: 0.125rem solid rgba(var(--accent-rgb), 0.4);
            border-bottom: 0;
        }
        .su-listado-vacio {
            margin-top: 1.1rem; padding: 2.2rem 1rem;
            text-align: center; color: var(--mar-texto-suave); font-size: 0.88rem;
            background: var(--mar-tarjeta);
            border: 0.0625rem dashed var(--mar-borde);
            border-radius: 0.8rem;
        }
        .su-listado-vacio i { color: var(--accent-light); margin-right: 0.4rem; }

        /* ===================== RESPONSIVE (PC / TABLETA / MÓVIL) ===================== */
        /* Botón hamburguesa y fondo oscuro del menú móvil */
        .su-btn-menu {
            display: none; position: fixed; top: 0.7rem; left: 0.7rem; z-index: 4600;
            width: 2.6rem; height: 2.6rem; align-items: center; justify-content: center;
            background: linear-gradient(135deg, var(--accent), var(--accent-dark));
            color: #fff; border: none; border-radius: 0.625rem;
            box-shadow: 0 0.35rem 1rem rgba(0,0,0,0.45); cursor: pointer; font-size: 1.05rem;
        }
        .su-sidebar-fondo {
            display: none; position: fixed; inset: 0; z-index: 4400;
            background: rgba(2, 6, 23, 0.6);
        }

        @media (max-width: 64rem) {
            :root { --sb-ancho: 12.5rem; }
            .su-contenido { padding: 1.25rem 1rem 1rem; }
            .su-ventana { height: min(52rem, 90vh); }
        }

        @media (max-width: 48rem) {
            :root { --sb-ancho: 0rem; }
            body { padding-bottom: 27rem; padding-top: 4.3rem; }
            .su-btn-menu { display: flex; }
            /* La barra lateral se convierte en cajón deslizante */
            .su-sidebar {
                position: fixed; top: 0; bottom: 0; left: -17rem;
                width: min(15rem, 82vw); transition: left 0.28s ease;
                box-shadow: 0.5rem 0 2rem rgba(0,0,0,0.55);
            }
            .su-sidebar.abierta { left: 0; }
            .su-sidebar-fondo.abierto { display: block; }
            .su-contenido { margin-left: 0; padding: 1.1rem 0.85rem 0.5rem; }
            .su-corp-footer { left: 0; border-radius: 0; }
            .corp-grid { grid-template-columns: 1fr; }
            .corp-bottom { grid-template-columns: 1fr; text-align: center; }
            .corp-persona, .corp-persona.der { justify-content: center; text-align: center; }
            .corp-copy { justify-content: center; text-align: center; }
            /* Pie MINIMIZADO en móvil (no interfiere con el contenido) */
            .corp-min-btn { display: none; }
            body.su-movil .corp-min-btn {
                display: flex; align-items: center; justify-content: center;
                position: absolute; top: 0.4rem; right: 0.55rem;
                width: 1.9rem; height: 1.9rem; cursor: pointer;
                background: rgba(6,182,212,0.14);
                border: 0.0625rem solid rgba(6,182,212,0.35); border-radius: 50%;
                color: #67e8f9; font-size: 0.72rem; z-index: 2;
                transition: transform 0.25s ease, background 0.2s ease;
            }
            body.su-movil .corp-min-btn i { transition: transform 0.25s ease; }
            body.su-movil .su-corp-footer.su-footer-abierto .corp-min-btn i { transform: rotate(180deg); }
            body.su-movil .su-corp-footer:not(.su-footer-abierto) .corp-bar,
            body.su-movil .su-corp-footer:not(.su-footer-abierto) .corp-bottom { display: none; }
            body.su-movil .su-corp-footer:not(.su-footer-abierto) { padding-bottom: 0.15rem; }
            /* Ventana-modal a pantalla completa en móvil */
            .su-ventana { width: 98vw; height: 94vh; border-radius: 0; }
            .su-ventana-cuerpo { padding: 0.85rem; }
            .su-cabecera { flex-direction: column; text-align: center; align-items: center; gap: 0.6rem; }
            .su-reloj { margin: 0.65rem auto 0; padding-left: 0; }
            .su-meta { gap: 0.8rem; }
            .su-logo-central img { width: min(11rem, 55vw); }
        }

        @media (max-width: 30rem) {
            .su-cabecera h1 { font-size: 1.02rem; }
            .su-btn-generar { width: 100%; justify-content: center; }
            .su-pie { flex-direction: column; align-items: stretch; }
            .su-pie-grupo { justify-content: center; flex-wrap: wrap; }
            table.su-tabla { font-size: 0.78rem; }
            table.su-tabla thead th, table.su-tabla td { padding: 0.4rem 0.5rem; }
            .corp-info strong { font-size: 0.68rem; }
            .iso-cuerpo { padding: 1.1rem 1.1rem 1.2rem; }
        }
/* ============================================================
   RESPONSIVE GLOBAL — Consulta de Salario (solic_userinfo)
   Ajustes finos para PC grande, tablet, móvil y móvil pequeño
   ============================================================ */

/* Fijar desbordes horizontales */
html, body { overflow-x: hidden; }

/* ---------- PC grande y tablet horizontal (>1024px): sin cambios ---------- */

/* ---------- Tablet (≤64rem / 1024px) ---------- */
@media (max-width: 64rem) {
    body { padding-bottom: clamp(13rem, 20vw, 15.5rem); }
    .su-reloj-analog { width: clamp(3.8rem, 8vw, 5rem); height: clamp(3.8rem, 8vw, 5rem); }
    .su-reloj-hora { font-size: clamp(1.05rem, 2.4vw, 1.32rem); }
    .su-ventana {
        width: min(64rem, 96vw);
        height: min(48rem, 90vh);
    }
    .corp-grid { grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); }
}

/* ---------- Tablet vertical (≤48rem / 768px) ---------- */
@media (max-width: 48rem) {
    /* El padding-bottom de 27rem es demasiado: se calcula según alto real */
    body {
        padding-bottom: 12rem;
        padding-top: 4.3rem;
    }
    /* Reloj: más chico, se mantiene horizontal en el header apilado */
    .su-reloj {
        margin: 0.6rem auto 0;
        padding-left: 0;
        justify-content: center;
        flex-wrap: wrap;
        gap: 0.6rem;
    }
    .su-reloj-analog { width: 3.6rem; height: 3.6rem; }
    .su-reloj-hora { font-size: 1.05rem; }
    .su-reloj-fecha { font-size: 0.72rem; }

    /* Logo central: menos ancho, no choca con footer */
    .su-logo-central img { width: min(12rem, 60vw); }

    /* Cabecera más compacta */
    .su-cabecera { padding: 0.85rem 1rem; }
    .su-cabecera h1 { font-size: 1.02rem; line-height: 1.3; }
    .su-cabecera p { font-size: 0.78rem; }
    .su-cabecera-icono { width: 2.6rem; height: 2.6rem; }

    /* Tarjeta del formulario */
    .su-tarjeta { padding: 1rem; }

    /* Ventana modal: borde redondeado también en móvil (mejor visual) */
    .su-ventana {
        width: 98vw;
        height: 92vh;
        border-radius: 0.75rem;
        top: 4vh; left: 1vw;
        transform: none;
    }
    .su-ventana-cuerpo { padding: 0.85rem; }
    .su-barra-titulos { padding: 0.45rem 0.7rem; gap: 0.5rem; }
    .su-titulo-icono { width: 1.9rem; height: 1.9rem; }
    .su-titulos h5 { font-size: 0.9rem; }
    .su-titulos p { font-size: 0.68rem; }
    .su-btn-x { width: 1.6rem; height: 1.6rem; font-size: 0.78rem; }

    /* Tabla: scroll horizontal + tipografía ajustada */
    .su-tabla-scroll {
        -webkit-overflow-scrolling: touch;
        scrollbar-width: thin;
    }
    .su-tabla-scroll::-webkit-scrollbar { height: 6px; }
    .su-tabla-scroll::-webkit-scrollbar-thumb { background: rgba(var(--accent-rgb), 0.5); border-radius: 3px; }
    table.su-tabla { font-size: 0.8rem; min-width: 32rem; }
    table.su-tabla thead th,
    table.su-tabla td { padding: 0.42rem 0.55rem; }

    /* Pie de la ventana */
    .su-pie { flex-direction: column; align-items: stretch; gap: 0.5rem; }
    .su-pie-grupo { justify-content: center; flex-wrap: wrap; }
    .su-btn { justify-content: center; }

    /* Menú lateral: más compacto */
    .su-sidebar { width: min(14rem, 84vw); }
    .su-side-nav a { padding: 0.5rem 0.65rem; font-size: 0.78rem; }
    .su-side-salir { font-size: 0.78rem; padding: 0.5rem 0.65rem; }

    /* Footer corporativo: barra y bottom más compactas */
    .corp-bar { padding: 0.65rem 0.85rem; }
    .corp-bottom { padding: 0.6rem 0.85rem; gap: 0.5rem; }
    .corp-copy { padding: 0.5rem 0.85rem; }
    .corp-info strong { font-size: 0.68rem; }
    .corp-info span { font-size: 0.62rem; }
    .corp-icono { width: 2.1rem; height: 2.1rem; font-size: 0.95rem; }

    /* Portal de acceso por clave: cabecera y campos más compactos */
    .gate-caja { padding: 1.6rem 1.35rem 1.35rem; }
    .gate-icono { width: 3rem; height: 3rem; font-size: 1.15rem; margin-bottom: 0.75rem; }
    .gate-caja h1 { font-size: 1.05rem; }
    .gate-caja h2 { font-size: 0.85rem; }
    .gate-caja .gate-slogan { font-size: 0.72rem; margin-bottom: 1rem; }
    .gate-alerta { font-size: 0.68rem; }
    .gate-campo input { padding: 0.6rem 2.5rem 0.6rem 0.75rem; font-size: 0.9rem; }
    .gate-botones { flex-direction: column; }
    .gate-btn { padding: 0.62rem 0.9rem; font-size: 0.88rem; }

    /* Modal ISO */
    .iso-caja { border-radius: 0.6rem; }
    .iso-cuerpo { padding: 1.15rem 1.15rem 1.25rem; }
    .iso-scroll { max-height: 60vh; }
}

/* ---------- Móvil estándar (≤30rem / 480px) ---------- */
@media (max-width: 30rem) {
    body {
        padding-bottom: 10rem;
        padding-top: 4rem;
    }
    .su-btn-menu { width: 2.4rem; height: 2.4rem; top: 0.6rem; left: 0.6rem; font-size: 1rem; }

    /* Cabecera aún más compacta */
    .su-cabecera { padding: 0.7rem 0.85rem; gap: 0.5rem; }
    .su-cabecera h1 { font-size: 0.95rem; }
    .su-cabecera-empresa { font-size: 0.85rem; }
    .su-cabecera-slogan { font-size: 0.72rem; }
    .su-cabecera-icono { width: 2.2rem; height: 2.2rem; }

    /* Reloj apilado en móvil pequeño */
    .su-reloj { flex-direction: row; justify-content: center; gap: 0.5rem; }
    .su-reloj-analog { width: 3rem; height: 3rem; }
    .su-reloj-hora { font-size: 0.98rem; }
    .su-reloj-fecha { font-size: 0.68rem; }

    /* Logo central más chico */
    .su-logo-central img { width: min(10rem, 65vw); }

    /* Formulario */
    .su-fila { gap: 0.55rem; }
    .su-campo { flex: 1 1 100%; min-width: 0; }
    .su-btn-generar { padding: 0.55rem 0.85rem; font-size: 0.82rem; }

    /* Tabla aún más compacta */
    table.su-tabla { font-size: 0.75rem; }
    table.su-tabla thead th,
    table.su-tabla td { padding: 0.35rem 0.45rem; }
    .su-meta { gap: 0.5rem; font-size: 0.78rem; }

    /* Pie del modal: botones en fila, más pequeños */
    .su-btn { padding: 0.45rem 0.75rem; font-size: 0.76rem; }
    .su-dropdown-menu { min-width: 11rem; }
    .su-dropdown-menu a { font-size: 0.78rem; padding: 0.4rem 0.75rem; }

    /* Portal de acceso */
    .gate-caja { padding: 1.4rem 1.1rem 1.2rem; }
    .gate-icono { width: 2.7rem; height: 2.7rem; font-size: 1rem; margin-bottom: 0.6rem; }
    .gate-caja h1 { font-size: 1rem; }
    .gate-caja h2 { font-size: 0.8rem; }
    .gate-caja .gate-slogan { font-size: 0.7rem; margin-bottom: 0.85rem; }
    .gate-alerta { font-size: 0.65rem; margin-bottom: 0.9rem; }
    .gate-btn { padding: 0.6rem 0.85rem; font-size: 0.85rem; }
    .gate-nota { font-size: 0.72rem; margin-top: 0.9rem; }

    /* Modal ISO */
    .iso-barra .tt-texto { font-size: 0.85rem; }
    .iso-cuerpo { padding: 1rem 1rem 1.1rem; }
    .iso-cuerpo .iso-empresa { font-size: 0.95rem; }
    .iso-cuerpo .iso-sub { font-size: 0.75rem; }
    .iso-scroll h4 { font-size: 0.85rem; }
    .iso-scroll p { font-size: 0.76rem; }
    .iso-btn-ok { padding: 0.55rem 1.2rem; font-size: 0.8rem; }

    /* Footer corporativo aún más compacto */
    .corp-info strong { font-size: 0.64rem; }
    .corp-info span { font-size: 0.58rem; }
    .corp-persona strong { font-size: 0.75rem; }
    .corp-persona small { font-size: 0.62rem; }
    .corp-insignia { font-size: 0.65rem; padding: 0.25rem 0.65rem; }
    .corp-copy { font-size: 0.64rem; }
    .corp-link { font-size: 0.64rem; }
}

/* ---------- Móvil muy pequeño (≤22.5rem / 360px) ---------- */
@media (max-width: 22.5rem) {
    body { padding-bottom: 9rem; padding-top: 3.8rem; }
    .su-btn-menu { width: 2.2rem; height: 2.2rem; font-size: 0.92rem; }
    .su-cabecera h1 { font-size: 0.88rem; }
    .su-reloj-analog { width: 2.6rem; height: 2.6rem; }
    .su-reloj-hora { font-size: 0.9rem; }
    .su-logo-central img { width: min(8.5rem, 70vw); }
    table.su-tabla { font-size: 0.7rem; }
    table.su-tabla thead th,
    table.su-tabla td { padding: 0.3rem 0.4rem; }
    .su-btn { font-size: 0.72rem; padding: 0.4rem 0.65rem; }
    .gate-caja { padding: 1.2rem 0.9rem 1rem; }
    .gate-caja h1 { font-size: 0.92rem; }
    .gate-caja h2 { font-size: 0.75rem; }
    .gate-btn { font-size: 0.8rem; }
    .corp-info strong { font-size: 0.6rem; }
    .corp-info span { font-size: 0.55rem; }
    .corp-icono { width: 1.9rem; height: 1.9rem; font-size: 0.85rem; }
}

/* ---------- Accesibilidad: reducir animaciones ---------- */
@media (prefers-reduced-motion: reduce) {
    .gate-alerta { animation: none !important; }
    .su-sidebar, .su-side-nav a, .su-side-salir,
    .corp-icono, .gate-btn, .su-btn, .su-btn-generar { transition: none !important; }
}

/* ---------- Touch targets en dispositivos táctiles ---------- */
@media (hover: none) and (pointer: coarse) {
    .su-btn, .su-btn-generar, .su-side-nav a, .su-side-salir,
    .gate-btn, .iso-btn-ok, .iso-cerrar, .corp-item { min-height: 2.4rem; }
    .su-btn-x, .gate-ojo, .corp-min-btn { min-width: 2rem; min-height: 2rem; }
    .su-side-nav a { padding: 0.65rem 0.75rem; }
}

/* ---------- Filtros de vacaciones (réplica del módulo submayor_vacaciones) ---------- */
.su-filtros-card {
    border: 0.0625rem solid var(--mar-borde); border-radius: 0.75rem;
    background: rgba(10, 20, 40, 0.45); overflow: hidden;
}
.su-filtros-cab {
    display: flex; align-items: center; justify-content: space-between; gap: 0.75rem;
    padding: 0.55rem 0.85rem;
    background: rgba(var(--accent-rgb), 0.12);
    border-bottom: 0.0625rem solid var(--mar-borde);
}
.su-filtros-titulo { font-size: 0.85rem; font-weight: 700; color: var(--accent-light); }
.su-filtros-titulo i { margin-right: 0.35rem; }
.su-filtros-acciones { display: flex; gap: 0.4rem; }
.su-btn-suave {
    display: inline-flex; align-items: center; gap: 0.4rem; cursor: pointer;
    padding: 0.32rem 0.6rem; font-size: 0.78rem; font-weight: 600; color: var(--mar-texto);
    background: rgba(130,190,255,0.1); border: 0.0625rem solid rgba(130,190,255,0.3);
    border-radius: 0.4rem;
}
.su-btn-suave:hover { background: var(--mar-hover); border-color: var(--accent); color: var(--accent-light); }
.su-filtros-cuerpo { padding: 0.85rem; }
.su-filtros-cuerpo.colapsado { display: none; }
.su-filtros-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(10.5rem, 1fr)); gap: 0.7rem; }
.su-filtros-grid .su-campo { min-width: 0; }
.su-filtros-conmutadores { display: flex; flex-wrap: wrap; gap: 1rem; margin-top: 0.75rem; }
.su-filtros-conmutadores label {
    display: inline-flex; align-items: center; gap: 0.4rem;
    font-size: 0.8rem; color: rgba(220,232,255,0.85); cursor: pointer;
}
.su-filtros-conmutadores input[type="checkbox"] { accent-color: var(--accent); width: 0.95rem; height: 0.95rem; cursor: pointer; }
.su-filtros-pie { display: flex; flex-wrap: wrap; gap: 0.6rem; margin-top: 0.85rem; }

/* Ordenamiento de columnas del submayor */
table.su-tabla thead th.su-ordenable { cursor: pointer; user-select: none; }
table.su-tabla thead th.su-ordenable:hover { color: #fff; background: rgba(var(--accent-rgb), 0.16); }
table.su-tabla thead th .su-orden { margin-left: 0.3rem; font-size: 0.7rem; opacity: 0.55; }
table.su-tabla thead th.orden-activo .su-orden { opacity: 1; color: #fff; }

/* Filas y badges del submayor */
table.su-tabla tbody tr.vac-excedida td { background: rgba(239,68,68,0.10); }
table.su-tabla tbody tr.vac-excedida td:first-child { border-left: 0.1875rem solid #ef4444; }
table.su-tabla tbody tr.vac-excedida .vac-saldo-total { color: #fca5a5 !important; }
.su-badge-estado {
    display: inline-block; padding: 0.1rem 0.45rem; border-radius: 999px;
    font-size: 0.68rem; font-weight: 700; letter-spacing: 0.02em;
}
.su-badge-estado.baja { background: rgba(239,68,68,0.18); border: 0.0625rem solid rgba(239,68,68,0.45); color: #fca5a5; }
.su-badge-estado.activo { background: rgba(34,197,94,0.16); border: 0.0625rem solid rgba(34,197,94,0.4); color: #86efac; }
.su-badge-estado.excedida { background: rgba(245,158,11,0.16); border: 0.0625rem solid rgba(245,158,11,0.45); color: #fcd34d; margin-left: 0.25rem; }
.vac-saldo-total { color: #a78bfa; font-weight: 700; }

/* thead de 2 filas del modal: fila 1 fija arriba, fila 2 debajo */
table.su-tabla #vacRepCabecera tr:nth-child(2) th { top: 1.95rem; z-index: 2; }
table.su-tabla #vacRepCabecera tr:first-child th { top: 0; z-index: 3; }
table.su-tabla #vacRepCabecera tr:nth-child(2) th { box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.25); }

/* ===================== TEMAS POR VISTA ===================== */
/* Salario: cyan (por defecto en :root). Vacaciones: violeta para diferenciar. */
body[data-vista="vacaciones"] {
    --accent: #8b5cf6;
    --accent-rgb: 139, 92, 246;
    --accent-dark: #7c3aed;
    --accent-light: #c4b5fd;
    --accent-bg: rgba(139, 92, 246, 0.12);
}
body[data-vista="vacaciones"] .su-reloj-analog > circle:first-of-type { stroke: #8b5cf6; }
body[data-vista="vacaciones"] .su-reloj-analog > circle:last-of-type { fill: #8b5cf6; }
body[data-vista="vacaciones"] #suManecillaMinuto { stroke: #c4b5fd; }
body[data-vista="vacaciones"] .su-cabecera {
    background: linear-gradient(135deg, rgba(139,92,246,0.18) 0%, rgba(139,92,246,0.05) 100%);
}
body[data-vista="vacaciones"] .su-cabecera-icono {
    background: linear-gradient(135deg, #7c3aed, #8b5cf6);
    box-shadow: 0 0.25rem 0.875rem rgba(139,92,246,0.35);
}
body[data-vista="vacaciones"] .su-side-nav a.activa {
    background: linear-gradient(135deg, rgba(139,92,246,0.30), rgba(139,92,246,0.10));
    border-color: rgba(139,92,246,0.55);
    box-shadow: 0 0 0.6rem rgba(139,92,246,0.18);
}
body[data-vista="salario"] .su-side-nav a#navSalario i,
body[data-vista="vacaciones"] .su-side-nav a#navVacaciones i { color: #fff; }
/* Pista visual en nav inactivo para anticipar el color de cada vista */
#navSalario:not(.activa) i { color: #67e8f9; }
#navVacaciones:not(.activa) i { color: #c4b5fd; }
    </style>

</head>
<body data-vista="salario">

<!-- ===================== BARRA LATERAL IZQUIERDA ===================== -->
<button type="button" class="su-btn-menu" id="suBtnMenu" title="Menú" aria-label="Abrir menú"><i class="fas fa-bars"></i></button>
<div class="su-sidebar-fondo" id="suSidebarFondo"></div>
<aside class="su-sidebar" id="suSidebar">
    <div class="su-side-logo">
        <a href="../../index.php" title="Regresar al inicio"><img src="../../images/LogoTN.png?v=<?php echo @filemtime(__DIR__ . '/../../images/LogoTN.png') ?: time(); ?>" alt="Logo"></a>
    </div>
    <div class="su-side-marca"><?php echo htmlspecialchars(COMPANY_NAME, ENT_QUOTES, 'UTF-8'); ?></div>
    <div class="su-side-cat">Navegación</div>
    <nav class="su-side-nav">
        <?php if ($su_autorizado && $su_tipo === 'usuario'): ?>
        <a href="<?php echo BASE_URL; ?>/dashboard.php" data-tooltip-theme="info" data-ir-dashboard="1" title="Ir al Dashboard del sistema"><i class="fas fa-gauge-high"></i> Ir al Dashboard</a>
        <?php else: ?>
        <a href="<?php echo BASE_URL; ?>/index.php" data-tooltip-theme="info"><i class="fas fa-right-to-bracket"></i> Logearse en el Sistema</a>
        <?php endif; ?>
        <a href="../../index.php"><i class="fas fa-house"></i> Inicio</a>
        <a href="index.php" id="navSalario" class="activa" data-vista-interna="1" title="Listado de salarios devengados"><i class="fas fa-money-bill-trend-up"></i> Consultar Salario</a>
        <a href="index.php" id="navVacaciones" data-vista-interna="1" title="Submayor de vacaciones"><i class="fas fa-umbrella-beach"></i> Consultar SubMayor Vacaciones</a>
        <div class="su-side-sep"></div>
        <button type="button" class="su-side-salir" id="suBtnSalir" title="Cerrar sesión y regresar al inicio"><i class="fas fa-right-from-bracket"></i> Salir / Cerrar</button>
    </nav>
    <div class="su-side-pie">
        <i class="fas fa-shield-halved"></i> Acceso con usuario y contraseña<br>o expediente y carné
    </div>
</aside>

<!-- ===================== CONTENIDO ===================== -->
<div class="su-contenido">
    <div class="su-contenedor">
        <!-- Cabecera de página -->
        <div class="su-cabecera">
            <div class="su-cabecera-icono"><i class="fas fa-user-tie fa-lg" style="color:#fff;"></i></div>
            <div>
                <h1 id="cabTitulo">Listado de Salarios Devengados por Trabajador</h1>
                <p class="su-cabecera-empresa"><?php echo htmlspecialchars(COMPANY_NAME, ENT_QUOTES, 'UTF-8'); ?></p>
                <p class="su-cabecera-slogan"><?php echo htmlspecialchars(SLOGAN, ENT_QUOTES, 'UTF-8'); ?></p>
                <p id="cabDesc">Busque un trabajador y seleccione el mes o "Todos" para sumar el total del año por tipo de nómina</p>
            </div>
            <!-- Reloj analógico plano + hora digital + fecha -->
            <div class="su-reloj">
                <svg class="su-reloj-analog" viewBox="0 0 100 100" aria-hidden="true">
                    <circle cx="50" cy="50" r="47" fill="rgba(10,20,40,0.72)" stroke="#06b6d4" stroke-width="2.5"/>
                    <g id="suRelojTicks"></g>
                    <line id="suManecillaHora" x1="50" y1="52" x2="50" y2="29" stroke="#ffffff" stroke-width="4.5" stroke-linecap="round"/>
                    <line id="suManecillaMinuto" x1="50" y1="52" x2="50" y2="19" stroke="#67e8f9" stroke-width="3" stroke-linecap="round"/>
                    <line id="suManecillaSegundo" x1="50" y1="56" x2="50" y2="16" stroke="#f59e0b" stroke-width="1.8" stroke-linecap="round"/>
                    <circle cx="50" cy="50" r="3.2" fill="#06b6d4" stroke="#ffffff" stroke-width="1"/>
                </svg>
                <div class="su-reloj-texto">
                    <div class="su-reloj-hora" id="suRelojHora"><i class="fas fa-clock"></i> --:--:--</div>
                    <div class="su-reloj-fecha" id="suRelojFecha"><i class="fas fa-calendar-day"></i> Hoy es:</div>
                </div>
            </div>
        </div>

        <div class="su-tarjeta" id="vistaSalario">
            <div class="su-aviso-trabajador" id="suAvisoTrabajador" style="display:none;">
                <i class="fas fa-user-lock"></i> <strong>Modo Trabajador:</strong> su acceso está limitado a la consulta de su propia información.
            </div>
            <div class="su-fila">
                <!-- Búsqueda del trabajador -->
                <div class="su-campo" style="flex:2 1 18rem;">
                    <label for="listadoBuscarTrabajador"><i class="fas fa-user"></i> Nombre del Trabajador</label>
                    <div class="su-buscador">
                        <div class="su-buscador-grupo">
                            <span class="su-adorno"><i class="fas fa-search"></i></span>
                            <input type="text" id="listadoBuscarTrabajador" class="su-input" placeholder="Buscar por nombre, código o CI..." autocomplete="off">
                            <button type="button" id="listadoBtnLista" class="su-btn-desplegar" title="Mostrar lista de trabajadores"><i class="fas fa-chevron-down"></i></button>
                            <button type="button" id="listadoLimpiarTrabajador" class="su-btn-limpiar" title="Limpiar búsqueda"><i class="fas fa-times"></i></button>
                        </div>
                        <div id="listadoResultadosBusqueda" class="su-resultados"></div>
                    </div>
                    <input type="hidden" id="listadoTrabajadorId" value="">
                    <div id="listadoTrabajadorInfo" class="su-info-trabajador"></div>
                </div>
                <!-- Año -->
                <div class="su-campo" style="flex:0 1 7.5rem;">
                    <label for="listadoAnio"><i class="fas fa-calendar-alt"></i> Año</label>
                    <select id="listadoAnio" class="su-select">
                        <option value="">-- Años --</option>
                    </select>
                </div>
                <!-- Estado -->
                <div class="su-campo" style="flex:0 1 9rem;">
                    <label for="listadoEstado"><i class="fas fa-circle-info"></i> Estado</label>
                    <select id="listadoEstado" class="su-select">
                        <option value="">Todos</option>
                        <option value="borrador">Borrador</option>
                        <option value="contabilizado">Contabilizado</option>
                    </select>
                </div>
                <!-- Modo -->
                <div class="su-campo" style="flex:0 1 10.5rem;">
                    <label for="listadoModo"><i class="fas fa-layer-group"></i> Modo</label>
                    <select id="listadoModo" class="su-select">
                        <option value="consolidado">Consolidado</option>
                        <option value="completo">Completo (por mes)</option>
                    </select>
                </div>
                <!-- Mes -->
                <div class="su-campo" style="flex:0 1 8.5rem;">
                    <label for="listadoMes"><i class="fas fa-calendar-day"></i> Mes</label>
                    <select id="listadoMes" class="su-select" disabled>
                        <option value="">-- Mes --</option>
                    </select>
                </div>
                <button type="button" id="btnGenerarListadoDevengado" class="su-btn-generar" disabled title="Generar reporte de devengado">
                    <i class="fas fa-chart-bar"></i><span>Generar Reporte</span>
                </button>
            </div>
        </div>

        <!-- ===================== VISTA: SUBMAYOR DE VACACIONES ===================== -->
        <div class="su-tarjeta" id="vistaVacaciones" style="display:none;">
            <div class="su-aviso-trabajador" id="vacAvisoTrabajador" style="display:none;">
                <i class="fas fa-user-lock"></i> <strong>Modo Trabajador:</strong> su acceso está limitado a la consulta de su propia información.
            </div>
            <!-- Modo trabajador: solo Año y Mes -->
            <div class="su-fila" id="vacFilaSimple">
                <!-- Año -->
                <div class="su-campo" style="flex:0 1 7.5rem;">
                    <label for="vacAnioTrab"><i class="fas fa-calendar-alt"></i> Año</label>
                    <select id="vacAnioTrab" class="su-select">
                        <option value="">-- Años --</option>
                    </select>
                </div>
                <!-- Mes -->
                <div class="su-campo" style="flex:0 1 8.5rem;">
                    <label for="vacMesTrab"><i class="fas fa-calendar-day"></i> Mes</label>
                    <select id="vacMesTrab" class="su-select">
                        <option value="0">Todos</option>
                        <option value="1">Enero</option>
                        <option value="2">Febrero</option>
                        <option value="3">Marzo</option>
                        <option value="4">Abril</option>
                        <option value="5">Mayo</option>
                        <option value="6">Junio</option>
                        <option value="7">Julio</option>
                        <option value="8">Agosto</option>
                        <option value="9">Septiembre</option>
                        <option value="10">Octubre</option>
                        <option value="11">Noviembre</option>
                        <option value="12">Diciembre</option>
                    </select>
                </div>
                <button type="button" id="vacBtnGenerarTrab" class="su-btn-generar" disabled title="Generar reporte de vacaciones">
                    <i class="fas fa-umbrella-beach"></i><span>Generar Reporte</span>
                </button>
            </div>
            <!-- Modo usuario: card completo de filtros (réplica del módulo) -->
            <div class="su-filtros-card" id="vacCardFiltros" style="display:none;">
                <div class="su-filtros-cab">
                    <span class="su-filtros-titulo"><i class="fas fa-filter"></i> Filtros de Búsqueda</span>
                    <div class="su-filtros-acciones">
                        <button type="button" id="vacBtnLimpiar" class="su-btn-suave" title="Limpiar todos los filtros"><i class="fas fa-eraser"></i> Limpiar</button>
                        <button type="button" id="vacBtnToggleFiltros" class="su-btn-suave" title="Contraer o expandir los filtros"><i class="fas fa-chevron-up" id="vacChevronFiltros"></i></button>
                    </div>
                </div>
                <div class="su-filtros-cuerpo" id="vacFiltrosCuerpo">
                    <div class="su-filtros-grid">
                        <!-- Año -->
                        <div class="su-campo">
                            <label for="vacAnio"><i class="fas fa-calendar-alt"></i> Año</label>
                            <select id="vacAnio" class="su-select">
                                <option value="">-- Años --</option>
                            </select>
                        </div>
                        <!-- Mes -->
                        <div class="su-campo">
                            <label for="vacMes"><i class="fas fa-calendar-day"></i> Mes</label>
                            <select id="vacMes" class="su-select">
                                <option value="0">Todos</option>
                                <option value="1">Enero</option>
                                <option value="2">Febrero</option>
                                <option value="3">Marzo</option>
                                <option value="4">Abril</option>
                                <option value="5">Mayo</option>
                                <option value="6">Junio</option>
                                <option value="7">Julio</option>
                                <option value="8">Agosto</option>
                                <option value="9">Septiembre</option>
                                <option value="10">Octubre</option>
                                <option value="11">Noviembre</option>
                                <option value="12">Diciembre</option>
                            </select>
                        </div>
                        <!-- Desde -->
                        <div class="su-campo">
                            <label for="vacDesde"><i class="fas fa-calendar-plus"></i> Desde</label>
                            <input type="date" id="vacDesde" class="su-input" title="Fecha inicial del período (si no hay año seleccionado)">
                        </div>
                        <!-- Hasta -->
                        <div class="su-campo">
                            <label for="vacHasta"><i class="fas fa-calendar-minus"></i> Hasta</label>
                            <input type="date" id="vacHasta" class="su-input" title="Fecha final del período (si no hay año seleccionado)">
                        </div>
                        <!-- Trabajador -->
                        <div class="su-campo">
                            <label for="vacTrabajador"><i class="fas fa-user"></i> Trabajador</label>
                            <select id="vacTrabajador" class="su-select">
                                <option value="">Todos los trabajadores</option>
                            </select>
                        </div>
                        <!-- Área -->
                        <div class="su-campo">
                            <label for="vacArea"><i class="fas fa-building"></i> Área</label>
                            <select id="vacArea" class="su-select">
                                <option value="">Todas las áreas</option>
                            </select>
                        </div>
                        <!-- Centro de Costo -->
                        <div class="su-campo">
                            <label for="vacCentroCosto"><i class="fas fa-coins"></i> Centro de Costo</label>
                            <select id="vacCentroCosto" class="su-select">
                                <option value="">Todos</option>
                            </select>
                        </div>
                        <!-- Movimiento -->
                        <div class="su-campo">
                            <label for="vacTipoMov"><i class="fas fa-arrow-right-arrow-left"></i> Movimiento</label>
                            <select id="vacTipoMov" class="su-select">
                                <option value="">Todos</option>
                                <option value="acumulacion">Acumulación</option>
                                <option value="disfrute">Disfrute</option>
                                <option value="liquidac">Liquidación</option>
                                <option value="ajuste">Ajuste</option>
                            </select>
                        </div>
                        <!-- Vacaciones > 20 días -->
                        <div class="su-campo">
                            <label for="vacExcedidas"><i class="fas fa-triangle-exclamation"></i> Vacaciones &gt; 20 días</label>
                            <select id="vacExcedidas" class="su-select">
                                <option value="">Todas</option>
                                <option value="mayor20">Solo excedidas (&gt; 20 días)</option>
                            </select>
                        </div>
                        <!-- Estado laboral -->
                        <div class="su-campo">
                            <label for="vacEstado"><i class="fas fa-circle-info"></i> Estado laboral</label>
                            <select id="vacEstado" class="su-select">
                                <option value="">Todos</option>
                                <option value="activo">Activos</option>
                                <option value="baja">Bajas</option>
                            </select>
                        </div>
                        <!-- Saldos -->
                        <div class="su-campo">
                            <label for="vacSaldoFiltro"><i class="fas fa-hourglass-half"></i> Saldos</label>
                            <select id="vacSaldoFiltro" class="su-select">
                                <option value="">Todos</option>
                                <option value="menor1">Menores de 1 día</option>
                                <option value="mayor1">1 día o más</option>
                            </select>
                        </div>
                    </div>
                    <div class="su-filtros-conmutadores">
                        <label for="vacOcultarCero"><input type="checkbox" id="vacOcultarCero"> Ocultar saldo en cero</label>
                        <label for="vacSoloBajas"><input type="checkbox" id="vacSoloBajas"> Solo bajas</label>
                    </div>
                    <div class="su-filtros-pie">
                        <button type="button" id="vacBtnGenerar" class="su-btn-generar" disabled title="Aplicar los filtros y generar el reporte">
                            <i class="fas fa-umbrella-beach"></i><span>Aplicar filtros</span>
                        </button>
                        <button type="button" id="vacBtnVerTodos" class="su-btn-suave" title="Limpiar los filtros y ver todos los trabajadores">
                            <i class="fas fa-list"></i> Ver todos
                        </button>
                    </div>
                </div>
            </div>
            <div class="su-listado-vacio" id="vacVacio">
                <i class="fas fa-umbrella-beach"></i> Seleccione el año (y opcionalmente el mes) para ver los saldos de vacaciones.
            </div>
        </div>

        <p style="text-align:center; color:rgba(180,210,255,0.45); font-size:0.78rem; margin-top:1rem;">
            <i class="fas fa-shield-halved"></i> Acceso con usuario y contraseña registrados en el sistema o con expediente y carné de identidad del trabajador.
        </p>

        <!-- Logo sigesnom grande -->
        <div class="su-logo-central">
            <img src="../../images/sigesnom.png" alt="SisGesNom — Sistema de Gestión de Nómina">
        </div>
    </div>
</div>

<!-- ===================== FOOTER CORPORATIVO (FIJO) ===================== -->
<footer class="su-corp-footer">
    <button type="button" class="corp-min-btn" id="corpMinBtn" title="Mostrar / ocultar información del pie"><i class="fas fa-chevron-up"></i></button>
    <div class="corp-bar">
        <div class="corp-grid">
            <div class="corp-item" onclick="abrirModalISO27001()">
                <div class="corp-icono"><i class="fas fa-shield-halved"></i></div>
                <div class="corp-info">
                    <strong>Certificación NC-ISO/IEC 27001</strong>
                    <span>Seguridad de la información · Datos protegidos</span>
                </div>
            </div>
            <div class="corp-item" onclick="abrirModalFooter('infra')">
                <div class="corp-icono"><i class="fas fa-server"></i></div>
                <div class="corp-info">
                    <strong>Infraestructura Local 100%</strong>
                    <span>Sin conexión a servicios externos · Soberanía total</span>
                </div>
            </div>
            <div class="corp-item" onclick="abrirModalFooter('opensource')">
                <div class="corp-icono"><i class="fas fa-code-branch"></i></div>
                <div class="corp-info">
                    <strong>Open Source · Shareware <?php echo htmlspecialchars(SITE_VERSION, ENT_QUOTES, 'UTF-8'); ?></strong>
                    <span>Código abierto · Sin fines de lucro · Libre distribución</span>
                </div>
            </div>
            <div class="corp-item" onclick="abrirModalFooter('auditable')">
                <div class="corp-icono"><i class="fas fa-chart-line"></i></div>
                <div class="corp-info">
                    <strong>Auditable y Transparente</strong>
                    <span>Traza completa · Cumplimiento normativo</span>
                </div>
            </div>
        </div>
    </div>

    <div class="corp-bottom">
        <div class="corp-persona">
            <i class="fas fa-user-check"></i>
            <div>
                <strong><?php echo htmlspecialchars(ESPECIALISTA, ENT_QUOTES, 'UTF-8'); ?></strong><br>
                <small>Especialista en Gestión Económica</small>
            </div>
        </div>
        <div>
            <span class="corp-insignia"><i class="fas fa-shield-heart"></i> <?php echo htmlspecialchars(SITE_VERSION, ENT_QUOTES, 'UTF-8'); ?> · Estable</span>
        </div>
        <div class="corp-persona der">
            <div>
                <strong><?php echo htmlspecialchars(JEFE_PROYECTO, ENT_QUOTES, 'UTF-8'); ?></strong><br>
                <small>Jefe de Proyecto · Director Técnico</small>
            </div>
            <i class="fas fa-certificate violeta"></i>
        </div>
    </div>

    <div class="corp-copy">
        <div class="corp-copy-logo">
            <img src="../../images/unicorn.png" alt="Unicornio" width="20" height="20" onerror="this.style.display='none';">
            <span>Copyright © <?php echo date('Y'); ?> <strong><?php echo htmlspecialchars(COMPANY_NAME, ENT_QUOTES, 'UTF-8'); ?></strong> · Todos los derechos reservados</span>
        </div>
        <div class="corp-links">
            <a href="../../terminos.php" class="corp-link"><i class="fas fa-file-contract"></i> Términos</a>
            <span>|</span>
            <a href="../../privacidad.php" class="corp-link"><i class="fas fa-lock"></i> Privacidad</a>
            <span>|</span>
            <a href="../../soporte.php" class="corp-link"><i class="fas fa-headset"></i> Soporte</a>
			<span>|</span>
            <a href="../../contacto.php" class="corp-link"><i class="fas fa-envelope"></i> Contáctenos</a>
        </div>
    </div>
</footer>

<!-- ===================== PORTAL DE ACCESO (USUARIO / TRABAJADOR) ===================== -->
<div class="su-gate-overlay<?php echo $su_autorizado ? '' : ' abierta'; ?>" id="suGateOverlay">
    <div class="gate-caja">
        <div class="gate-icono">
			<img src="../../images/logotrabajadores.png" alt="Trabajadores">
		</div>
        <h1>Registro y Control de Salarios</h1>
        <h2><?php echo htmlspecialchars(COMPANY_NAME, ENT_QUOTES, 'UTF-8'); ?></h2>
        <p class="gate-slogan"><?php echo htmlspecialchars(SLOGAN, ENT_QUOTES, 'UTF-8'); ?></p>

        <div class="gate-tabs" role="tablist" aria-label="Modo de acceso">
            <button type="button" class="gate-tab activa" id="gateTabUsuario" data-modo="usuario" role="tab" aria-selected="true"><i class="fas fa-user-shield"></i> Usuario</button>
            <button type="button" class="gate-tab" id="gateTabTrabajador" data-modo="trabajador" role="tab" aria-selected="false"><i class="fas fa-hard-hat"></i> Trabajador</button>
        </div>

        <p class="gate-alerta" id="gateAlerta">Introduzca su usuario y contraseña registrados en el sistema</p>

        <form id="formAcceso" method="post" autocomplete="off" novalidate>
            <div class="gate-campo">
                <label for="gateUsuario"><i class="fas fa-user"></i> Usuario</label>
                <input type="text" id="gateUsuario" name="usuario" class="gate-input-limpio sin-ojo" placeholder="Su nombre de usuario" required maxlength="50" autocomplete="username">
            </div>
            <div class="gate-campo">
                <label for="gateClave"><i class="fas fa-lock"></i> Contraseña</label>
                <input type="password" id="gateClave" name="clave" placeholder="••••••••••" required maxlength="255" autocomplete="current-password">
                <button type="button" class="gate-ojo" id="gateOjo" title="Mostrar / ocultar contraseña"><i class="fas fa-eye"></i></button>
            </div>
        </form>

        <form id="formAccesoTrabajador" method="post" autocomplete="off" novalidate style="display:none;">
            <div class="gate-campo">
                <label for="gateExpediente"><i class="fas fa-id-badge"></i> Número de Expediente</label>
                <input type="text" id="gateExpediente" name="expediente" class="gate-input-limpio" placeholder="Ej.: 016525" required maxlength="50" autocomplete="off">
            </div>
            <div class="gate-campo">
                <label for="gateCI"><i class="fas fa-id-card"></i> Carné de Identidad</label>
                <input type="text" id="gateCI" name="ci" class="gate-input-limpio" placeholder="Ej.: 81103016525" required maxlength="30" autocomplete="off">
            </div>
        </form>

        <div class="gate-botones">
            <button type="button" class="gate-btn" id="gateBtn" title="Verificar credenciales y acceder"><i class="fas fa-unlock"></i> Consultar</button>
            <button type="button" class="gate-btn gate-btn-inicio" id="gateBtnInicio" title="Ir a la página principal"><i class="fas fa-house"></i> Regresar Inicio</button>
        </div>
        <p class="gate-nota"><i class="fas fa-shield-halved"></i> Esta consulta es privada.<br>Se requiere un usuario y contraseña registrados en el sistema o su expediente y carné de identidad para continuar.</p>
    </div>
</div>

<!-- Modal informativo del footer (mismo contenido que includes/footer.php) -->
<div class="iso-overlay" id="modalISO27001">
    <div class="iso-caja">
        <div class="iso-barra">
            <i class="fas fa-shield-halved tt-icono" id="modalISOIcon"></i>
            <span class="tt-texto" id="modalISOTitulo">Información del Sistema</span>
            <button type="button" class="iso-cerrar" aria-label="Cerrar" title="Cerrar" onclick="cerrarModalISO27001()"><i class="fas fa-times"></i></button>
        </div>
        <div class="iso-cuerpo">
            <div class="iso-empresa"><i class="fas fa-building"></i><?php echo htmlspecialchars(COMPANY_NAME, ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="iso-sub" id="modalISOSub"></div>
            <div class="iso-scroll" id="modalISOContenido"></div>
            <div class="iso-acciones">
                <button type="button" class="iso-btn-ok" title="Entendido" onclick="cerrarModalISO27001()"><i class="fas fa-check"></i> Entendido</button>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================== -->
<!-- VENTANA-MODAL DE RESULTADOS (no se cierra al clic fuera)   -->
<!-- ========================================================== -->
<div class="su-overlay" id="suOverlay">
    <div class="su-ventana" id="suVentana" role="dialog" aria-modal="true">
        <div class="su-barra-titulos" id="suBarraTitulos">
            <button type="button" class="su-btn-x" id="suBtnX" title="Cerrar"><i class="fas fa-times"></i></button>
            <div class="su-titulo-icono" id="ventanaIcono"><i class="fas fa-user-tie"></i></div>
            <div class="su-titulos">
                <h5 id="ventanaTitulo">Listado Total Salario Devengado por Trabajador</h5>
                <p id="ventanaSub">Reporte generado para el período seleccionado</p>
            </div>
        </div>

        <div class="su-ventana-cuerpo">
            <div id="printAreaListadoDevengado" style="display:none;">
                <div class="su-centrado">
                    <h4>LISTADO TOTAL SALARIO DEVENGADO</h4>
                    <p class="empresa">Empresa: <?php echo htmlspecialchars(COMPANY_NAME, ENT_QUOTES, 'UTF-8'); ?></p>
                    <div class="su-meta">
                        <span style="color:var(--accent-light);"><strong>MES:</strong> <span id="listadoMesTexto"></span></span>
                        <span style="color:var(--exito);"><strong>NOMBRE DEL TRABAJADOR:</strong> <span id="listadoNombreTexto"></span></span>
                    </div>
                </div>
                <div class="su-tabla-scroll">
                    <table class="su-tabla" id="tablaListadoDevengado">
                        <thead>
                            <tr>
                                <th>TIP. NÓMINA</th>
                                <th style="text-align:center;">CANT. NOM</th>
                                <th>DEVENGADO</th>
                                <th>DEDUCCIONES</th>
                                <th>CESS</th>
                                <th>SAL. NETO</th>
                            </tr>
                        </thead>
                        <tbody>                        </tbody>
                        <tfoot>
                            <tr>
                                <td>TOTAL GENERAL</td>
                                <td id="listadoTotalCantidad" style="text-align:center;">0</td>
                                <td id="listadoTotalDevengado">$0.00</td>
                                <td id="listadoTotalDeducciones">$0.00</td>
                                <td id="listadoTotalCess">$0.00</td>
                                <td id="listadoTotalNeto">$0.00</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="su-paginador" id="pagListado"></div>
            </div>
            <div id="printAreaVacaciones" style="display:none;">
                <div class="su-centrado">
                    <h4>SUBMAYOR DE VACACIONES</h4>
                    <p class="empresa">Empresa: <?php echo htmlspecialchars(COMPANY_NAME, ENT_QUOTES, 'UTF-8'); ?></p>
                    <div class="su-meta">
                        <span style="color:var(--accent-light);"><strong>PERÍODO:</strong> <span id="vacPeriodoTexto"></span></span>
                        <span style="color:var(--exito);"><strong>TRABAJADOR:</strong> <span id="vacTrabajadorTexto"></span></span>
                    </div>
                </div>
                <div class="su-tabla-scroll">
                    <table class="su-tabla" id="tablaVacReporte">
                        <thead id="vacRepCabecera"></thead>
                        <tbody></tbody>
                        <tfoot id="vacRepPie"></tfoot>
                    </table>
                </div>
                <div class="su-paginador" id="pagVac"></div>
            </div>
        </div>

        <div class="su-pie">
            <button type="button" class="su-btn" id="btnCerrarVentana" title="Cerrar"><i class="fas fa-times"></i>Cerrar</button>
            <div class="su-pie-grupo" id="pieListado">
                <button type="button" class="su-btn su-btn-primario" id="btnImprimirListadoDevengado" disabled title="Imprimir reporte de devengado"><i class="fas fa-print"></i> Imprimir Reporte</button>
                <div class="su-dropdown">
                    <button type="button" class="su-btn su-btn-exito" id="btnExportarListadoDevengado" disabled title="Exportar reporte de devengado"><i class="fas fa-file-export"></i> Exportar <i class="fas fa-caret-up"></i></button>
                    <div class="su-dropdown-menu" id="suMenuExportar">
                        <a href="#" data-export-listado="xls" title="Descargar reporte en formato Excel"><i class="fas fa-file-excel" style="color:#21a366;"></i> Exportar a Excel (.xls)</a>
                        <a href="#" data-export-listado="docx" title="Descargar reporte en formato Word"><i class="fas fa-file-word" style="color:#60a5fa;"></i> Exportar a Word (.doc)</a>
                        <a href="#" data-export-listado="pdf" title="Descargar reporte en formato PDF"><i class="fas fa-file-pdf" style="color:#f40f02;"></i> Exportar a PDF</a>
                        <a href="#" data-export-listado="txt" title="Descargar reporte en texto plano"><i class="fas fa-file-alt" style="color:#cbd5e1;"></i> Exportar a TXT</a>
                        <a href="#" data-export-listado="csv" title="Descargar reporte en formato CSV"><i class="fas fa-file-csv" style="color:#22d3ee;"></i> Exportar a CSV</a>
                    </div>
                </div>
            </div>
            <div class="su-pie-grupo" id="pieVac" style="display:none;">
                <button type="button" class="su-btn su-btn-primario" id="btnImprimirVac" disabled title="Imprimir submayor de vacaciones"><i class="fas fa-print"></i> Imprimir Reporte</button>
                <div class="su-dropdown">
                    <button type="button" class="su-btn su-btn-exito" id="btnExportarVac" disabled title="Exportar submayor de vacaciones"><i class="fas fa-file-export"></i> Exportar <i class="fas fa-caret-up"></i></button>
                    <div class="su-dropdown-menu" id="vacMenuExportar">
                        <a href="#" data-export-vac="xls" title="Descargar reporte en formato Excel"><i class="fas fa-file-excel" style="color:#21a366;"></i> Exportar a Excel (.xls)</a>
                        <a href="#" data-export-vac="docx" title="Descargar reporte en formato Word"><i class="fas fa-file-word" style="color:#60a5fa;"></i> Exportar a Word (.doc)</a>
                        <a href="#" data-export-vac="pdf" title="Descargar reporte en formato PDF"><i class="fas fa-file-pdf" style="color:#f40f02;"></i> Exportar a PDF</a>
                        <a href="#" data-export-vac="txt" title="Descargar reporte en texto plano"><i class="fas fa-file-alt" style="color:#cbd5e1;"></i> Exportar a TXT</a>
                        <a href="#" data-export-vac="csv" title="Descargar reporte en formato CSV"><i class="fas fa-file-csv" style="color:#22d3ee;"></i> Exportar a CSV</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    'use strict';

    // ============ Datos iniciales servidos por PHP ============
    // Sin sesión verificada NO se cargan trabajadores, años ni logo:
    // la página queda vacía detrás del portal de acceso.
    // Global (window) para que también lo lean los scripts posteriores.
    window.SU_AUTORIZADO = <?php echo $su_autorizado ? 'true' : 'false'; ?>;
    var INICIAL = <?php
        if ($su_autorizado) {
            if ($su_tipo === 'trabajador') {
                $st_ini = $pdo->prepare("SELECT id, codigo, ci, nombre_completo, activo FROM trabajadores WHERE id = ?");
                $st_ini->execute([(int)($_SESSION['su_trabajador_id'] ?? 0)]);
                $inicial_trabajadores = $st_ini->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $inicial_trabajadores = $pdo->query("SELECT id, codigo, ci, nombre_completo, activo FROM trabajadores ORDER BY nombre_completo")->fetchAll(PDO::FETCH_ASSOC);
            }
            $inicial_anios = array_map('intval', $pdo->query("SELECT DISTINCT YEAR(periodo_desde) AS anio FROM nominas ORDER BY anio DESC")->fetchAll(PDO::FETCH_COLUMN));
            $inicial_ruta_logo = __DIR__ . '/../../images/LogoTN.png';
            $inicial_logo_b64 = '';
            if (file_exists($inicial_ruta_logo)) {
                $inicial_logo_b64 = 'data:image/' . pathinfo($inicial_ruta_logo, PATHINFO_EXTENSION) . ';base64,' . base64_encode(file_get_contents($inicial_ruta_logo));
            }
        } else {
            $inicial_trabajadores = [];
            $inicial_anios = [];
            $inicial_logo_b64 = '';
        }
        $inicial_usuario = ($su_autorizado && !empty($_SESSION['su_nombre'])) ? $_SESSION['su_nombre'] : 'Consulta Pública';
        echo json_encode([
            'trabajadores' => $inicial_trabajadores,
            'anios' => $inicial_anios,
            'suTipo' => $su_tipo,
            'nombreEmpresa' => COMPANY_NAME,
            'reeup' => REEUP_EMPRESA,
            'nitEmpresa' => NIT,
            'jefeProyecto' => JEFE_PROYECTO,
            'especialistaGestion' => ESPECIALISTA,
            'especialistaNominas' => defined('ESPECIALISTA_NOMINAS') ? ESPECIALISTA_NOMINAS : '',
            'usuarioNombre' => $inicial_usuario,
            'logoBase64' => $inicial_logo_b64,
        ], JSON_UNESCAPED_UNICODE);
    ?>;

    var MESES_ESP = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    var LISTADO_ESTADO_TXT = { '': 'TODOS', 'borrador': 'BORRADOR', 'contabilizado': 'CONTABILIZADO' };
    var nombreEmpresa = INICIAL.nombreEmpresa;
    var reeup = INICIAL.reeup || '';
    var nitEmpresa = INICIAL.nitEmpresa || '';
    var jefeProyecto = INICIAL.jefeProyecto || '';
    var especialistaGestion = INICIAL.especialistaGestion || '';
    var especialistaNominas = INICIAL.especialistaNominas || '';
    var usuarioNombre = INICIAL.usuarioNombre || '';
    var logoBase64 = INICIAL.logoBase64 || '';
    var trabajadoresTodos = INICIAL.trabajadores || [];
    var aniosDisponibles = INICIAL.anios || [];

    // ============ Estado global ============
    var datosActual = null;
    var pagCfgListado = { pag: 1, por: 5 };

    function pagCalc(cfg, total) {
        var por = cfg.por > 0 ? cfg.por : Math.max(total, 1);
        var totalPag = Math.max(1, Math.ceil(total / por));
        if (cfg.pag > totalPag) cfg.pag = totalPag;
        if (cfg.pag < 1) cfg.pag = 1;
        return {
            por: por,
            totalPag: totalPag,
            desde: total === 0 ? 0 : (cfg.pag - 1) * por + 1,
            hasta: Math.min(total, cfg.pag * por),
            total: total
        };
    }

    function paginadorHtml(cfg, total) {
        var i = pagCalc(cfg, total);
        var opciones = [5, 10, 25, 50, 100, 0];
        var sel = '<select class="su-pag-select" data-pg-select title="Filas por página">'
            + opciones.map(function (o) {
                return '<option value="' + o + '"' + (cfg.por === o ? ' selected' : '') + '>'
                    + (o === 0 ? 'Todas' : o) + '</option>';
            }).join('') + '</select>';
        return '<div class="su-pag-info">Mostrando <b>' + i.desde + '\u2013' + i.hasta
            + '</b> de <b>' + i.total + '</b> filas</div>'
            + '<div class="su-pag-controles">' + sel + '<span class="su-pag-texto">por página</span>'
            + '<button type="button" class="su-pag-btn" data-pg="anterior" title="Página anterior"'
            + (cfg.pag <= 1 ? ' disabled' : '') + '><i class="fas fa-chevron-left"></i></button>'
            + '<span class="su-pag-actual">Página ' + cfg.pag + ' de ' + i.totalPag + '</span>'
            + '<button type="button" class="su-pag-btn" data-pg="siguiente" title="Página siguiente"'
            + (cfg.pag >= i.totalPag ? ' disabled' : '') + '><i class="fas fa-chevron-right"></i></button>'
            + '</div>';
    }

    function paginarBind(id, cfg, volverARenderizar) {
        var cont = document.getElementById(id);
        if (!cont) return;
        cont.addEventListener('click', function (e) {
            var b = e.target.closest('[data-pg]');
            if (!b || b.disabled) return;
            cfg.pag += (b.getAttribute('data-pg') === 'siguiente') ? 1 : -1;
            volverARenderizar();
        });
        cont.addEventListener('change', function (e) {
            if (!e.target.matches('[data-pg-select]')) return;
            cfg.por = parseInt(e.target.value, 10) || 0;
            cfg.pag = 1;
            volverARenderizar();
        });
    }
    var trabajadorActual = null;
    var anioActual = 0;
    var mesActual = 0;
    var mesTextoActual = '';

    function $(sel) { return document.querySelector(sel); }

    function listadoEscapeHtml(text) {
        return String(text == null ? '' : text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function listadoFormatoNumero(valor) {
        return parseFloat(valor || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function listadoMoneda(valor) { return '$' + listadoFormatoNumero(valor); }

    function listadoTipoNominaLabel(tipo) {
        var map = {
            'automatica': 'AUTOMÁTICA',
            'extraordinaria': 'HORAS EXTRAS Y NOCTURNIDAD',
            'vacaciones': 'VACACIONES',
            'bono': 'BONO (RENDIMIENTO)',
            'ajuste': 'NÓMINA DE AJUSTES'
        };
        return map[tipo] || String(tipo || '').toUpperCase();
    }
    function listadoTipoNominaBadge(tipo) {
        var map = {
            'automatica':     { label: 'AUTOMÁTICA', bg: 'rgba(96,165,250,0.18)', border: '#60a5fa', color: '#93c5fd' },
            'extraordinaria': { label: 'HORAS EXTRAS Y NOCTURNIDAD', bg: 'rgba(245,158,11,0.18)', border: '#f59e0b', color: '#fcd34d' },
            'vacaciones':     { label: 'VACACIONES', bg: 'rgba(139,92,246,0.18)', border: '#8b5cf6', color: '#c4b5fd' },
            'bono':           { label: 'BONO (RENDIMIENTO)', bg: 'rgba(16,185,129,0.18)', border: '#10b981', color: '#6ee7b7' },
            'ajuste':         { label: 'NÓMINA DE AJUSTES', bg: 'rgba(6,182,212,0.18)', border: '#06b6d4', color: '#67e8f9' }
        };
        var c = map[tipo] || { label: String(tipo || '').toUpperCase(), bg: 'rgba(148,163,184,0.18)', border: '#94a3b8', color: '#cbd5e1' };
        return '<span class="su-badge" style="background:' + c.bg + '; border:0.0625rem solid ' + c.border + '; color:' + c.color + ';">' + listadoEscapeHtml(c.label) + '</span>';
    }
    function listadoSwalError(mensaje) {
        Swal.fire({
            title: '<i class="fas fa-exclamation-triangle me-2" style="color: #f59e0b;"></i> Atención',
            text: mensaje, icon: 'warning',
            confirmButtonText: '<i class="fas fa-check me-2"></i>Entendido'
        });
    }
    function peticionGet(params) {
        var qs = Object.keys(params).map(function(k){ return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&');
        return fetch('api.php?' + qs, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function(r){ return r.json(); });
    }

    // ----------------------------------------------------------
    // Búsqueda de trabajador (idéntica al modal original)
    // ----------------------------------------------------------
    function listadoPintarOpciones(lista) {
        var cont = $('#listadoResultadosBusqueda');
        if (!lista.length) {
            cont.innerHTML = '<a>Sin resultados</a>';
            cont.style.display = 'block';
            return;
        }
        var html = '';
        lista.forEach(function(t) {
            html += '<a class="listado-opt-trabajador" href="#" data-id="' + t.id + '">'
                + '<i class="fas fa-user" style="margin-right:0.5rem;color:#67e8f9;"></i>' + listadoEscapeHtml(t.nombre_completo)
                + ' <small>(' + listadoEscapeHtml(t.codigo || 'S/C') + ' · ' + listadoEscapeHtml(t.ci || 'S/CI') + ')</small>'
                + '</a>';
        });
        cont.innerHTML = html;
        cont.style.display = 'block';
    }

    function listadoBuscar(texto) {
        var term = (texto || '').toLowerCase().trim();
        var cont = $('#listadoResultadosBusqueda');
        if (term.length < 2) { cont.style.display = 'none'; cont.innerHTML = ''; return; }

        var matches = trabajadoresTodos.filter(function(t) {
            var hayNombre = (t.nombre_completo || '').toLowerCase().indexOf(term) !== -1;
            var hayCodigo = (t.codigo || '').toLowerCase().indexOf(term) !== -1;
            var hayCI = (t.ci || '').toLowerCase().indexOf(term) !== -1;
            return hayNombre || hayCodigo || hayCI;
        });

        listadoPintarOpciones(matches.slice(0, 40));
    }

    // Despliega la lista completa de trabajadores (como un select)
    function listadoAlternarLista() {
        var cont = $('#listadoResultadosBusqueda');
        if (cont.style.display === 'block') { cont.style.display = 'none'; cont.innerHTML = ''; return; }
        var ordenados = trabajadoresTodos.slice().sort(function(a, b) {
            return (a.nombre_completo || '').localeCompare(b.nombre_completo || '', 'es');
        });
        $('#listadoBuscarTrabajador').focus();
        listadoPintarOpciones(ordenados.slice(0, 200));
    }

    function listadoSeleccionarTrabajador(t) {
        $('#listadoTrabajadorId').value = t.id;
        $('#listadoBuscarTrabajador').value = t.nombre_completo;
        $('#listadoResultadosBusqueda').style.display = 'none';
        $('#listadoResultadosBusqueda').innerHTML = '';
        $('#listadoTrabajadorInfo').innerHTML = '<i class="fas fa-check-circle" style="color:var(--exito);"></i> Seleccionado: <strong>' + listadoEscapeHtml(t.nombre_completo) + '</strong> <small>(' + listadoEscapeHtml(t.codigo || 'S/C') + ' · ' + listadoEscapeHtml(t.ci || 'S/CI') + ')</small>';
        listadoCargarMeses();
    }

    // ----------------------------------------------------------
    // Carga de años y meses
    // ----------------------------------------------------------
    function listadoCargarAnios() {
        var select = $('#listadoAnio');
        var html = '<option value="">-- Años --</option>';
        aniosDisponibles.forEach(function(a) { html += '<option value="' + a + '">' + a + '</option>'; });
        select.innerHTML = html;
        if (aniosDisponibles.length) {
            select.value = String(aniosDisponibles[0]);
            listadoCargarMeses();
        }
    }

    function listadoToggleBotones(habilitar) {
        ['#btnGenerarListadoDevengado'].forEach(function(sel) {
            var b = $(sel);
            b.disabled = !habilitar;
            b.style.opacity = habilitar ? 1 : 0.45;
        });
    }

    function listadoCargarMeses() {
        var anio = parseInt($('#listadoAnio').value) || 0;
        var trabajadorId = parseInt($('#listadoTrabajadorId').value) || 0;
        var estado = $('#listadoEstado').value || '';
        var select = $('#listadoMes');

        select.disabled = true;
        select.innerHTML = '<option value="">-- Mes --</option>';
        listadoToggleBotones(false);
        if (!anio) return;

        peticionGet({ accion: 'meses', anio: anio, trabajador_id: trabajadorId, estado: estado }).then(function(r) {
            if (r.success && r.meses.length) {
                var html = '<option value="">-- Mes --</option><option value="0">Todos</option>';
                r.meses.forEach(function(m) { html += '<option value="' + m + '">' + MESES_ESP[m] + '</option>'; });
                select.innerHTML = html;
                select.disabled = false;
                listadoToggleBotones(true);
            } else {
                select.innerHTML = '<option value="">(Sin datos)</option>';
                listadoToggleBotones(false);
            }
        });
    }

    // ----------------------------------------------------------
    // Generar y renderizar reporte (dentro de la ventana-modal)
    // ----------------------------------------------------------
    function listadoGenerarReporte() {
        var trabajadorId = parseInt($('#listadoTrabajadorId').value) || 0;
        var anio = parseInt($('#listadoAnio').value) || 0;
        var mesVal = $('#listadoMes').value;
        var mes = mesVal === '' ? 0 : parseInt(mesVal) || 0;
        var estado = $('#listadoEstado').value || '';

        if (!trabajadorId) { listadoSwalError('Debe buscar y seleccionar un trabajador.'); return; }
        if (!anio || mesVal === '') { listadoSwalError('Debe seleccionar el año y el mes que contengan datos.'); return; }

        Swal.fire({
            title: '<i class="fas fa-spinner fa-spin"></i> Consultando...',
            text: 'Buscando nóminas del trabajador en el período seleccionado.',
            allowOutsideClick: false,
            didOpen: function() { Swal.showLoading(); }
        });

        peticionGet({
            accion: 'listado',
            trabajador_id: trabajadorId,
            anio: anio,
            mes: mes,
            estado: estado,
            modo: $('#listadoModo').value || 'consolidado'
        }).then(function(r) {
            Swal.close();
            if (!r.success) {
                Swal.fire({ title: 'Error', text: r.error || 'No se pudo obtener el reporte.', icon: 'error' });
                return;
            }
            datosActual = r;
            pagCfgListado.pag = 1;
            pagCfgListado.por = 5;
            trabajadorActual = r.trabajador;
            anioActual = anio;
            mesActual = mes;
            mesTextoActual = (mes === 0) ? 'TODOS LOS MESES - ' + anio : MESES_ESP[mes] + ' ' + anio;
            listadoRender();
            abrirVentana();
        })['catch'](function() {
            Swal.close();
            listadoSwalError('Error de conexión al intentar obtener el reporte.');
        });
    }

    function listadoRender() {
        if (!datosActual) return;
        var esCompleto = (datosActual.modo === 'completo');
        $('#listadoMesTexto').textContent = mesTextoActual;
        $('#listadoNombreTexto').textContent = trabajadorActual.nombre_completo;

        var thead = $('#tablaListadoDevengado thead tr');
        if (esCompleto) {
            thead.innerHTML = '<th>TIP. NÓMINA</th><th>DEVENGADO</th><th>DEDUCCIONES</th><th>CESS</th><th>SAL. NETO</th>';
        } else {
            thead.innerHTML = '<th>TIP. NÓMINA</th><th style="text-align:center;">CANT. NOM</th><th>DEVENGADO</th><th>DEDUCCIONES</th><th>CESS</th><th>SAL. NETO</th>';
        }

        var tbody = $('#tablaListadoDevengado tbody');
        if (!datosActual.filas.length) {
            tbody.innerHTML = '<tr><td colspan="' + (esCompleto ? 5 : 6) + '" class="sin-datos"><i class="fas fa-info-circle"></i> No hay nóminas registradas para este trabajador en el período seleccionado.</td></tr>';
            $('#pagListado').innerHTML = '';
        } else {
            var colspanSep = esCompleto ? 5 : 6;
            var tipoActual = '';
            var items = [];
            datosActual.filas.forEach(function (f) {
                var cabecera = '';
                if (f.tipo_nomina !== tipoActual) {
                    tipoActual = f.tipo_nomina;
                    cabecera = '<tr class="su-sep-tipo"><td colspan="' + colspanSep + '">' + listadoTipoNominaBadge(f.tipo_nomina) + '</td></tr>';
                }
                var fila;
                if (esCompleto) {
                    fila = '<tr>'
                        + '<td style="padding-left:1.5rem;font-style:italic;color:rgba(220,232,255,0.7);">' + MESES_ESP[f.mes_num] + '</td>'
                        + '<td>' + listadoMoneda(f.devengado) + '</td>'
                        + '<td>' + listadoMoneda(f.deducciones) + '</td>'
                        + '<td>' + listadoMoneda(f.cess) + '</td>'
                        + '<td class="su-neto">' + listadoMoneda(f.neto) + '</td>'
                        + '</tr>';
                } else {
                    fila = '<tr>'
                        + '<td></td>'
                        + '<td style="text-align:center;">' + f.cantidad + '</td>'
                        + '<td>' + listadoMoneda(f.devengado) + '</td>'
                        + '<td>' + listadoMoneda(f.deducciones) + '</td>'
                        + '<td>' + listadoMoneda(f.cess) + '</td>'
                        + '<td class="su-neto">' + listadoMoneda(f.neto) + '</td>'
                        + '</tr>';
                }
                items.push(cabecera + fila);
            });
            var pag = pagCalc(pagCfgListado, items.length);
            var inicioPag = (pagCfgListado.pag - 1) * pag.por;
            tbody.innerHTML = items.slice(inicioPag, inicioPag + pag.por).join('');
            $('#pagListado').innerHTML = paginadorHtml(pagCfgListado, items.length);
        }
        var tc = $('#listadoTotalCantidad');
        tc.textContent = datosActual.totales.cantidad;
        tc.style.display = esCompleto ? 'none' : '';
        $('#listadoTotalDevengado').textContent = listadoMoneda(datosActual.totales.devengado);
        $('#listadoTotalDeducciones').textContent = listadoMoneda(datosActual.totales.deducciones);
        $('#listadoTotalCess').textContent = listadoMoneda(datosActual.totales.cess);
        $('#listadoTotalNeto').textContent = listadoMoneda(datosActual.totales.neto);
        $('#printAreaListadoDevengado').style.display = '';
        ['#btnImprimirListadoDevengado', '#btnExportarListadoDevengado'].forEach(function(sel) { $(sel).disabled = false; });
    }

    // ----------------------------------------------------------
    // Ventana-modal (barra de títulos + X a la izquierda)
    // ----------------------------------------------------------
    var arrastrando = null;
    var ventanaTipo = 'salario';

    function abrirVentana(tipo) {
        ventanaTipo = tipo || 'salario';
        var esVac = (ventanaTipo === 'vacaciones');
        $('#ventanaIcono').innerHTML = esVac
            ? '<i class="fas fa-umbrella-beach"></i>'
            : '<i class="fas fa-user-tie"></i>';
        $('#ventanaTitulo').textContent = esVac
            ? 'Submayor de Vacaciones'
            : 'Listado Total Salario Devengado por Trabajador';
        $('#ventanaSub').textContent = esVac
            ? 'Reporte de saldos de vacaciones del período seleccionado'
            : 'Reporte generado para el período seleccionado';
        $('#printAreaListadoDevengado').style.display = esVac ? 'none' : '';
        $('#printAreaVacaciones').style.display = esVac ? '' : 'none';
        $('#pieListado').style.display = esVac ? 'none' : '';
        $('#pieVac').style.display = esVac ? '' : 'none';
        $('#suOverlay').classList.add('abierta');
        var v = $('#suVentana');
        v.style.left = '50%'; v.style.top = '50%'; v.style.transform = 'translate(-50%, -50%)';
        $('.su-ventana-cuerpo').scrollTop = 0;
    }
    function cerrarVentana() {
        $('#suOverlay').classList.remove('abierta');
        if (ventanaTipo === 'vacaciones') {
            $('#printAreaVacaciones').style.display = 'none';
            $('#btnImprimirVac').disabled = true;
            $('#btnExportarVac').disabled = true;
            ventanaTipo = 'salario';
            return;
        }
        // Mismo reinicio que hidden.bs.modal en nominas.php
        datosActual = null;
        trabajadorActual = null;
        $('#listadoTrabajadorId').value = '';
        $('#listadoBuscarTrabajador').value = '';
        $('#listadoResultadosBusqueda').style.display = 'none';
        $('#listadoResultadosBusqueda').innerHTML = '';
        $('#listadoTrabajadorInfo').innerHTML = '';
        $('#printAreaListadoDevengado').style.display = 'none';
        $('#listadoEstado').value = '';
        $('#listadoModo').value = 'consolidado';
        var mesSel = $('#listadoMes');
        mesSel.innerHTML = '<option value="">-- Mes --</option>';
        mesSel.disabled = true;
        listadoToggleBotones(false);
        $('#btnImprimirListadoDevengado').disabled = true;
        $('#btnExportarListadoDevengado').disabled = true;
        listadoCargarAnios();
        // En modo trabajador el acceso es limitado a su propia información:
        // se restaura automáticamente su registro al cerrar el reporte.
        if (INICIAL.suTipo === 'trabajador' && trabajadoresTodos.length) {
            listadoSeleccionarTrabajador(trabajadoresTodos[0]);
        }
    }

    // Arrastre de la ventana por la barra de títulos
    document.addEventListener('mousedown', function(e) {
        if (e.target.closest('#suBtnX')) return;
        var barra = e.target.closest('#suBarraTitulos');
        if (!barra) return;
        var v = $('#suVentana');
        var r = v.getBoundingClientRect();
        v.style.transform = 'none';
        v.style.left = r.left + 'px';
        v.style.top = r.top + 'px';
        arrastrando = { dx: e.clientX - r.left, dy: e.clientY - r.top };
        e.preventDefault();
    });
    document.addEventListener('mousemove', function(e) {
        if (!arrastrando) return;
        var v = $('#suVentana');
        var x = e.clientX - arrastrando.dx;
        var y = e.clientY - arrastrando.dy;
        v.style.left = Math.max(0, Math.min(window.innerWidth - 80, x)) + 'px';
        v.style.top = Math.max(0, Math.min(window.innerHeight - 40, y)) + 'px';
    });
    document.addEventListener('mouseup', function() { arrastrando = null; });

    // Clic FUERA de la ventana: NO cierra (requisito). Solo la X o "Cerrar".

    // ----------------------------------------------------------
    // HTML de la tabla (tema claro) para impresión/exportación
    // ----------------------------------------------------------
    function estadoSeleccionadoTxt() {
        return LISTADO_ESTADO_TXT[$('#listadoEstado').value || ''] || 'TODOS';
    }
    function listadoTablaHtml() {
        var esCompleto = (datosActual.modo === 'completo');
        var numCols = esCompleto ? 5 : 6;
        var filas = '';
        if (esCompleto) {
            var tipoActual = '';
            datosActual.filas.forEach(function(f) {
                if (f.tipo_nomina !== tipoActual) {
                    tipoActual = f.tipo_nomina;
                    filas += '<tr style="background:#e8edf3;"><td colspan="' + numCols + '"><b>' + listadoEscapeHtml(listadoTipoNominaLabel(f.tipo_nomina)) + '</b></td></tr>';
                }
                filas += '<tr><td style="padding-left:1.25rem;font-style:italic;">' + listadoEscapeHtml(MESES_ESP[f.mes_num]) + '</td>'
                    + '<td>' + listadoFormatoNumero(f.devengado) + '</td>'
                    + '<td>' + listadoFormatoNumero(f.deducciones) + '</td>'
                    + '<td>' + listadoFormatoNumero(f.cess) + '</td>'
                    + '<td><b>' + listadoFormatoNumero(f.neto) + '</b></td></tr>';
            });
        } else {
            var tipoActualB = '';
            datosActual.filas.forEach(function(f) {
                if (f.tipo_nomina !== tipoActualB) {
                    tipoActualB = f.tipo_nomina;
                    filas += '<tr style="background:#e8edf3;"><td colspan="' + numCols + '"><b>' + listadoEscapeHtml(listadoTipoNominaLabel(f.tipo_nomina)) + '</b></td></tr>';
                }
                filas += '<tr><td></td><td style="text-align:center;">' + f.cantidad + '</td>'
                    + '<td>' + listadoFormatoNumero(f.devengado) + '</td>'
                    + '<td>' + listadoFormatoNumero(f.deducciones) + '</td>'
                    + '<td>' + listadoFormatoNumero(f.cess) + '</td>'
                    + '<td><b>' + listadoFormatoNumero(f.neto) + '</b></td></tr>';
            });
        }
        if (!datosActual.filas.length) {
            filas = '<tr><td colspan="' + numCols + '" style="text-align:center;">No hay nóminas registradas para este trabajador en el período seleccionado.</td></tr>';
        }
        var t = datosActual.totales;
        var theadHtml = esCompleto
            ? '<thead><tr><th>TIP. NÓMINA</th><th>DEVENGADO</th><th>DEDUCCIONES</th><th>CESS</th><th>SAL. NETO</th></tr></thead>'
            : '<thead><tr><th>TIP. NÓMINA</th><th style="text-align:center;">CANT. NOM</th><th>DEVENGADO</th><th>DEDUCCIONES</th><th>CESS</th><th>SAL. NETO</th></tr></thead>';
        return theadHtml + '<tbody>' + filas + '</tbody>'
            + '<tfoot><tr class="total-row">'
            + '<td><b>TOTAL GENERAL</b></td>'
            + (esCompleto ? '' : '<td style="text-align:center;"><b>' + t.cantidad + '</b></td>')
            + '<td><b>' + listadoFormatoNumero(t.devengado) + '</b></td>'
            + '<td><b>' + listadoFormatoNumero(t.deducciones) + '</b></td>'
            + '<td><b>' + listadoFormatoNumero(t.cess) + '</b></td>'
            + '<td><b>' + listadoFormatoNumero(t.neto) + '</b></td>'
            + '</tr></tfoot>';
    }

    function firmasHtml(estiloLinea) {
        return '<table style="width:100%;border:none;border-collapse:collapse;margin-top:3.4375rem;"><tr>'
            + '<td style="width:25%;text-align:center;"><p><b>Elaborado por:</b></p>' + estiloLinea + '<b>' + listadoEscapeHtml((especialistaNominas || '').toUpperCase()) + '</b><br><span style="font-size:8pt;color:#444;">Especialista de Nóminas</span></td>'
            + '<td style="width:25%;text-align:center;"><p><b>Revisado por:</b></p>' + estiloLinea + '<b>' + listadoEscapeHtml((especialistaGestion || '').toUpperCase()) + '</b><br><span style="font-size:8pt;color:#444;">Especialista en Gestión Económica</span></td>'
            + '<td style="width:25%;text-align:center;"><p><b>Aprobado por:</b></p>' + estiloLinea + '<b>' + listadoEscapeHtml((jefeProyecto || '').toUpperCase()) + '</b><br><span style="font-size:8pt;color:#444;">Director de Proyecto</span></td>'
            + '<td style="width:25%;text-align:center;"><p><b>Contabilizado por:</b></p>' + estiloLinea + '<span style="font-size:8pt;color:#444;">Área Contable y Financiera</span></td>'
            + '</tr></table>';
    }
    function pieDocumento() {
        return 'Documento generado por el Sistema de Gestión de Nóminas - Usuario: ' + listadoEscapeHtml(usuarioNombre || '');
    }

    var PRINT_TOOLBAR_HTML = '<style>#auto-hide-toolbar{transition:transform 0.3s ease}#auto-hide-toolbar.hidden{transform:translateY(-100%)}</style>'
        + '<link rel="stylesheet" href="<?php echo BASE_URL; ?>/css/font-awesome6.4.0/css/all.min.css">'
        + '<div id="auto-hide-toolbar" class="no-print" style="position:fixed;top:0;left:0;right:0;z-index:99999;background:linear-gradient(135deg,#0e7490,#0891b2);padding:0.625rem 1.25rem;display:flex;justify-content:center;align-items:center;gap:0.875rem;box-shadow:0 0.25rem 1rem rgba(0,0,0,0.35);font-family:Arial,sans-serif;border-bottom:0.1875rem solid #06b6d4;">'
        + '<span style="color:#cffafe;font-weight:bold;font-size:0.8125rem;"><i class="fas fa-eye"></i> VISTA PREVIA DE IMPRESIÓN</span>'
        + '<button onclick="window.print()" title="Imprimir documento" style="padding:0.5625rem 1.375rem;background:#22c55e;color:#fff;border:none;border-radius:0.375rem;font-size:0.8125rem;font-weight:bold;cursor:pointer;"><i class="fas fa-print"></i> Imprimir</button>'
        + '<button onclick="window.close()" title="Cerrar vista previa" style="padding:0.5625rem 1.375rem;background:#ef4444;color:#fff;border:none;border-radius:0.375rem;font-size:0.8125rem;font-weight:bold;cursor:pointer;"><i class="fas fa-xmark"></i> Cerrar</button>'
        + '</div><div style="height:3.4375rem;"></div>'
        + '<script>(function(){var tb=document.getElementById("auto-hide-toolbar");if(!tb)return;var lastY=window.scrollY||0;window.addEventListener("scroll",function(){var y=window.scrollY||0;if(y>lastY+4&&y>60){tb.classList.add("hidden")}else if(y<lastY-4){tb.classList.remove("hidden")}lastY=y},{passive:true});})();<\/script>';

    // ---------- Pie de página del reporte impreso: 3 secciones ----------
    // Izquierda: empresa - reporte | Centro: documento/usuario | Derecha: Página X de Y
    function makeFooterImpresion(doc, n, total, cfg) {
        var footer = doc.createElement('div');
        footer.className = 'print-footer';
        var l = doc.createElement('div');
        l.className = 'pf-left';
        l.textContent = cfg.footerLeft || '';
        var c = doc.createElement('div');
        c.className = 'pf-center';
        c.textContent = cfg.footerCenter || '';
        var r = doc.createElement('div');
        r.className = 'pf-right';
        r.textContent = 'Página ' + n + ' de ' + total;
        footer.appendChild(l);
        footer.appendChild(c);
        footer.appendChild(r);
        return footer;
    }

    // ---------- Paginación por medición real (hojas .page-sheet) ----------
    // Portado de modules/submayor_vacaciones.php: divide la tabla en hojas
    // Carta verticales repitiendo encabezado y cierra con el pie de 3 secciones.
    function paginarImpresion(doc, cfg) {
        if (!doc || !cfg) return;
        var MM = 25.4 / 96;
        var SHEET_H = cfg.sheetH || 215.9;
        var PAD_TOP = (typeof cfg.padTop === 'number') ? cfg.padTop : 12;
        var PAD_BOT = (typeof cfg.padBot === 'number') ? cfg.padBot : 16;
        var FOOT_H = (typeof cfg.footH === 'number') ? cfg.footH : 0;
        var SAFETY = (typeof cfg.safety === 'number') ? cfg.safety : 6;
        var tableTop = cfg.tableTop || 0;
        var tableBottom = cfg.tableBottom || 0;

        var headerEl = cfg.headerSel ? doc.querySelector(cfg.headerSel) : null;
        var tableEl = doc.querySelector(cfg.tableSel);
        var sigEl = cfg.sigSel ? doc.querySelector(cfg.sigSel) : null;
        var root = (cfg.rootSel && doc.querySelector(cfg.rootSel)) || doc.body;
        if (!tableEl || !root) { if (root) root.setAttribute('data-pg-ret', 'no-table'); return; }

        var thead = tableEl.querySelector('thead');
        var tbody = tableEl.querySelector('tbody');
        var tfoot = tableEl.querySelector('tfoot');
        if (!tbody) { root.setAttribute('data-pg-ret', 'no-tbody'); return; }
        var rows = Array.prototype.slice.call(tbody.children);

        if (rows.length && rows[0].cells && rows[0].cells.length) {
            var widths = [], totalW = 0;
            Array.prototype.forEach.call(rows[0].cells, function (td) {
                var w = td.offsetWidth || 0;
                widths.push(w);
                totalW += w;
            });
            tableEl.style.tableLayout = 'fixed';
            if (totalW > 0) {
                var colgroup = doc.createElement('colgroup');
                widths.forEach(function (w) {
                    var col = doc.createElement('col');
                    col.style.width = (w / totalW * 100).toFixed(4) + '%';
                    colgroup.appendChild(col);
                });
                tableEl.insertBefore(colgroup, tableEl.firstChild);
            }
        }

        var headerH = headerEl ? headerEl.offsetHeight : 0;
        var theadH = thead ? thead.offsetHeight : 0;
        var rowHs = [], maxRow = 0;
        rows.forEach(function (r) {
            var h = r.offsetHeight || 0;
            rowHs.push(h);
            if (h > maxRow) maxRow = h;
        });
        var tfootH = tfoot ? tfoot.offsetHeight : 0;
        var sigH = sigEl ? sigEl.offsetHeight : 0;
        var contentPx = (SHEET_H - PAD_TOP - PAD_BOT - FOOT_H - SAFETY) / MM;
        var budgetPx = contentPx - tableTop - tableBottom;

        if (rows.length === 0) {
            var emptySheet = doc.createElement('div');
            emptySheet.className = 'page-sheet last';
            if (headerEl) emptySheet.appendChild(headerEl);
            emptySheet.appendChild(tableEl);
            if (sigEl) emptySheet.appendChild(sigEl);
            emptySheet.appendChild(makeFooterImpresion(doc, 1, 1, cfg));
            root.innerHTML = '';
            root.appendChild(emptySheet);
            return;
        }

        if (maxRow === 0) { root.setAttribute('data-pg-ret', 'maxRow0-hdr' + headerH + '-thead' + theadH + '-rows' + rows.length); return; }

        root.removeAttribute('data-pg-ret');

        var lastBudget = budgetPx - sigH - tfootH;
        if (lastBudget < theadH + headerH + maxRow) lastBudget = budgetPx;

        var pagesIdx = [];
        var i = rows.length - 1;
        var lastRows = [];
        var used = headerH + theadH;
        while (i >= 0) {
            var h = rowHs[i];
            if (lastRows.length > 0 && used + h > lastBudget) break;
            lastRows.push(i);
            used += h;
            i--;
        }
        if (lastRows.length === 0 && i >= 0) { lastRows.push(i); i--; }

        var cur = [];
        used = headerH + theadH;
        while (i >= 0) {
            var h2 = rowHs[i];
            if (cur.length > 0 && used + h2 > budgetPx) {
                pagesIdx.push(cur);
                cur = [];
                used = headerH + theadH;
            }
            cur.push(i);
            used += h2;
            i--;
        }
        if (cur.length > 0) pagesIdx.push(cur);

        pagesIdx.reverse();
        pagesIdx.forEach(function (p) { p.reverse(); });
        lastRows.reverse();
        pagesIdx.push(lastRows);

        root.innerHTML = '';
        var total = pagesIdx.length;
        for (var p = 0; p < total; p++) {
            var isLast = (p === total - 1);
            var sheet = doc.createElement('div');
            sheet.className = 'page-sheet' + (isLast ? ' last' : '');
            if (headerEl) sheet.appendChild(headerEl.cloneNode(true));
            var tbl = doc.createElement('table');
            if (thead) tbl.appendChild(thead.cloneNode(true));
            var tb = doc.createElement('tbody');
            pagesIdx[p].forEach(function (idx) { tb.appendChild(rows[idx].cloneNode(true)); });
            tbl.appendChild(tb);
            if (isLast && tfoot) tbl.appendChild(tfoot.cloneNode(true));
            sheet.appendChild(tbl);
            if (isLast && sigEl) sheet.appendChild(sigEl.cloneNode(true));
            sheet.appendChild(makeFooterImpresion(doc, p + 1, total, cfg));
            root.appendChild(sheet);
        }
    }

    function listadoImprimir() {
        if (!datosActual) { listadoSwalError('Primero genere el reporte.'); return; }
        var now = new Date();
        var fechaHora = now.toLocaleDateString('es-ES') + ' - ' + now.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
        var tablaHtml = listadoTablaHtml();

        var win = window.open('', '_blank');
        if (!win) { listadoSwalError('No se pudo abrir la ventana de impresión.'); return; }
        win.document.write(
            '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">'
            + '<title>Listado Total Salario Devengado</title>'
            + '<style>'
            + '@page { size: letter landscape; margin:0; }'
            + 'body { font-family: Arial, sans-serif; font-size:10pt; color: #000; margin:0; padding:0; }'
            + '.header-container { width:100%; border: 0.0625rem solid #000; border-collapse: collapse; margin-bottom:0.5rem; }'
            + '.header-container td { border: 0.0625rem solid #000; padding:0.35rem 0.5rem; vertical-align: middle; }'
            + '.logo-cell { width:3.75rem; text-align: center; }'
            + '.title-cell { text-align: center; font-weight: bold; font-size:12pt; }'
            + '.meta-cell { font-size:8pt; width:11.875rem; }'
            + '.main-table { border-collapse: collapse; margin-top:0.375rem; table-layout: auto; width:100%; }'
            + '.main-table th { background-color: #0891b2; color: #ffffff; font-weight: bold; padding:0.3rem 0.5rem; border: 0.0625rem solid #000; text-align: right; -webkit-print-color-adjust: exact; }'
            + '.main-table th:first-child { text-align: left; }'
            + '.main-table td { border: 0.0625rem solid #000; padding:0.2rem 0.5rem; text-align: right; }'
            + '.main-table td:first-child { text-align: left; }'
            + '.total-row { background-color: #f0f4f8; font-weight: bold; }'
            + '.total-row td { border-top: 0.125rem solid #000; color: #0e7490; }'
            + '.info-line { text-align: center; margin:0.1rem 0; }'
            + '.sig-line { border-top: 0.0625rem solid #000; width:90%; margin:2rem auto 0.3125rem auto; }'
            + '.footer-info { margin-top:0.9375rem; font-size:8pt; color: #666; text-align: center; border-top: 0.5pt solid #eee; padding-top:0.3125rem; }'
            + '.filtro-info { background-color: #f8f9fa; font-weight: bold; color: #0e7490; padding: 0.25rem 0.625rem; border-radius: 0.1875rem; display: inline-block; }'
            + '.page-sheet { width:279.4mm; height:215.9mm; padding:10mm 10mm 16mm 10mm; box-sizing:border-box; position:relative; overflow:hidden; background:#fff; page-break-after:always; break-after:page; margin:0.5rem auto; box-shadow:0 2px 8px rgba(0,0,0,0.18); }'
            + '.page-sheet.last { page-break-after:auto; break-after:auto; }'
            + '.page-sheet .main-table { width:100%; }'
            + '.print-footer { position:absolute; bottom:5mm; left:10mm; right:10mm; display:flex; justify-content:space-between; align-items:center; gap:0.75rem; border-top:0.0625rem solid #bbb; padding-top:0.25rem; font-size:7.5pt; color:#555; }'
            + '.print-footer .pf-center { flex:1; text-align:center; }'
            + '.print-footer .pf-right { text-align:right; white-space:nowrap; font-weight:bold; }'
            + '@media print { .no-print { display: none !important; } .page-sheet { margin:0 !important; box-shadow:none !important; height:100vh; } }'
            + '</style></head><body>' + PRINT_TOOLBAR_HTML
            + '<div id="pgRoot" style="width:279.4mm;padding:10mm 10mm 16mm 10mm;box-sizing:border-box;">'
            + '<div id="pgHeader">'
            + '<table class="header-container"><tr>'
            + '<td class="logo-cell">' + (logoBase64 ? '<img src="' + logoBase64 + '" width="50">' : '') + '</td>'
            + '<td class="title-cell">LISTADO TOTAL SALARIO DEVENGADO<br><span style="font-size:10pt;">' + listadoEscapeHtml((nombreEmpresa || '').toUpperCase()) + '</span></td>'
            + '<td class="meta-cell"><strong>Emisión:</strong> ' + fechaHora + '<br><strong>REEUP:</strong> ' + listadoEscapeHtml(reeup) + '<br><strong>NIT:</strong> ' + listadoEscapeHtml(nitEmpresa) + '</td>'
            + '</tr></table>'
            + '<div style="text-align:center; margin-bottom:0.375rem;"><span class="filtro-info">ESTADO: ' + estadoSeleccionadoTxt() + '</span> &nbsp; <span class="filtro-info">MODO: ' + (datosActual.modo === 'completo' ? 'COMPLETO (POR MES)' : 'CONSOLIDADO') + '</span></div>'
            + '<div class="info-line"><strong>MES:</strong> ' + listadoEscapeHtml(mesTextoActual) + '</div>'
            + '<div class="info-line"><strong>NOMBRE DEL TRABAJADOR:</strong> ' + listadoEscapeHtml(trabajadorActual.nombre_completo) + '</div>'
            + '</div>'
            + '<table class="main-table" id="pgTable">' + tablaHtml + '</table>'
            + '<div id="pgSig" style="margin-top:2.5rem;">' + firmasHtml('<div class="sig-line"></div>') + '</div>'
            + '</div>'
            + '</body></html>'
        );
        win.document.close();
        paginarImpresion(win.document, {
            rootSel: '#pgRoot',
            headerSel: '#pgHeader',
            tableSel: '#pgTable',
            sigSel: '#pgSig',
            footerLeft: (nombreEmpresa || '').toUpperCase() + ' - LISTADO TOTAL SALARIO DEVENGADO',
            footerCenter: pieDocumento(),
            padTop: 10, padBot: 14, footH: 0, safety: 3, tableTop: 4, tableBottom: 4
        });
    }

    // ----------------------------------------------------------
    // Descargas y exportaciones (clon de nominas.php)
    // ----------------------------------------------------------
    function listadoDescargar(contenido, nombreArchivo, mime) {
        var blob = new Blob(['\ufeff' + contenido], { type: mime || 'text/plain;charset=utf-8' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = nombreArchivo;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(function() { URL.revokeObjectURL(url); }, 1500);
    }
    function listadoNombreArchivo(extension) {
        var sufijo = anioActual + (mesActual > 0 ? '-' + String(mesActual).padStart(2, '0') : '_TODOS');
        return 'Listado_Salario_Devengado_' + (trabajadorActual ? trabajadorActual.nombre_completo.replace(/[^A-Za-z0-9]+/g, '_') : 'Trabajador') + '_' + sufijo + '.' + extension;
    }

    function listadoExportarXls() {
        var now = new Date();
        var fechaHora = now.toLocaleDateString('es-ES') + ' - ' + now.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
        var esCompleto = (datosActual.modo === 'completo');
        var numCols = esCompleto ? 5 : 6;
        var tabla = '<table border="1">';
        tabla += '<tr><th colspan="' + numCols + '" style="text-align:center;font-size:0.875rem;">LISTADO TOTAL SALARIO DEVENGADO</th></tr>'
            + '<tr><td colspan="' + numCols + '" style="text-align:center;font-weight:bold;font-size:0.75rem;">' + listadoEscapeHtml((nombreEmpresa || '').toUpperCase()) + '</td></tr>'
            + '<tr><td colspan="' + numCols + '"><b>REEUP:</b> ' + listadoEscapeHtml(reeup) + '</td></tr>'
            + '<tr><td colspan="' + numCols + '"><b>NIT:</b> ' + listadoEscapeHtml(nitEmpresa) + '</td></tr>'
            + '<tr><td colspan="' + numCols + '"><b>Emisión:</b> ' + fechaHora + '</td></tr>'
            + '<tr><td colspan="' + numCols + '"><b>ESTADO:</b> ' + estadoSeleccionadoTxt() + '</td></tr>'
            + '<tr><td colspan="' + numCols + '"><b>MES:</b> ' + listadoEscapeHtml(mesTextoActual) + '</td></tr>'
            + '<tr><td colspan="' + numCols + '"><b>NOMBRE DEL TRABAJADOR:</b> ' + listadoEscapeHtml(trabajadorActual.nombre_completo) + '</td></tr>';
        if (esCompleto) {
            tabla += '<tr><th>TIP. NÓMINA</th><th>DEVENGADO</th><th>DEDUCCIONES</th><th>CESS</th><th>SAL. NETO</th></tr>';
            var tipoActual = '';
            datosActual.filas.forEach(function(f) {
                if (f.tipo_nomina !== tipoActual) {
                    tipoActual = f.tipo_nomina;
                    tabla += '<tr><td colspan="' + numCols + '"><b>' + listadoTipoNominaLabel(f.tipo_nomina) + '</b></td></tr>';
                }
                tabla += '<tr><td>' + MESES_ESP[f.mes_num] + '</td><td>' + listadoFormatoNumero(f.devengado) + '</td><td>' + listadoFormatoNumero(f.deducciones) + '</td><td>' + listadoFormatoNumero(f.cess) + '</td><td>' + listadoFormatoNumero(f.neto) + '</td></tr>';
            });
        } else {
            tabla += '<tr><th>TIP. NÓMINA</th><th style="text-align:center;">CANT. NOM</th><th>DEVENGADO</th><th>DEDUCCIONES</th><th>CESS</th><th>SAL. NETO</th></tr>';
            var tipoActualB = '';
            datosActual.filas.forEach(function(f) {
                if (f.tipo_nomina !== tipoActualB) {
                    tipoActualB = f.tipo_nomina;
                    tabla += '<tr><td colspan="' + numCols + '"><b>' + listadoTipoNominaLabel(f.tipo_nomina) + '</b></td></tr>';
                }
                tabla += '<tr><td></td><td style="text-align:center;">' + f.cantidad + '</td><td>' + listadoFormatoNumero(f.devengado) + '</td><td>' + listadoFormatoNumero(f.deducciones) + '</td><td>' + listadoFormatoNumero(f.cess) + '</td><td>' + listadoFormatoNumero(f.neto) + '</td></tr>';
            });
        }
        var t = datosActual.totales;
        tabla += '<tr><td><b>TOTAL GENERAL</b></td>' + (esCompleto ? '' : '<td><b>' + t.cantidad + '</b></td>') + '<td><b>' + listadoFormatoNumero(t.devengado) + '</b></td><td><b>' + listadoFormatoNumero(t.deducciones) + '</b></td><td><b>' + listadoFormatoNumero(t.cess) + '</b></td><td><b>' + listadoFormatoNumero(t.neto) + '</b></td></tr>';
        tabla += '</table>';
        tabla += firmasHtml('<br><br><br><br>_____________________________________')
            + '<p style="font-size:8pt;color:#666;text-align:center;margin-top:0.9375rem;">' + pieDocumento() + '</p>';
        listadoDescargar(tabla, listadoNombreArchivo('xls'), 'application/vnd.ms-excel;charset=utf-8');
    }

    function listadoExportarCsv() {
        var num = function(v) { return parseFloat(v || 0).toFixed(2); };
        var esCompleto = (datosActual.modo === 'completo');
        var filas = [];
        filas.push('LISTADO TOTAL SALARIO DEVENGADO');
        filas.push('EMPRESA,' + '"' + (nombreEmpresa || '') + '"');
        filas.push('REEUP,' + '"' + (reeup || '') + '"');
        filas.push('NIT,' + '"' + (nitEmpresa || '') + '"');
        filas.push('MES,' + '"' + mesTextoActual + '"');
        filas.push('NOMBRE DEL TRABAJADOR,' + '"' + trabajadorActual.nombre_completo + '"');
        filas.push('ESTADO,' + '"' + estadoSeleccionadoTxt() + '"');
        filas.push('');
        if (esCompleto) {
            filas.push('TIP. NÓMINA,DEVENGADO,DEDUCCIONES,CESS,SAL. NETO');
            var tipoActual = '';
            datosActual.filas.forEach(function(f) {
                if (f.tipo_nomina !== tipoActual) {
                    tipoActual = f.tipo_nomina;
                    filas.push('"' + listadoTipoNominaLabel(f.tipo_nomina) + '",,,,');
                }
                filas.push('"' + MESES_ESP[f.mes_num] + '",' + num(f.devengado) + ',' + num(f.deducciones) + ',' + num(f.cess) + ',' + num(f.neto));
            });
        } else {
            filas.push('TIP. NÓMINA,CANT. NOM,DEVENGADO,DEDUCCIONES,CESS,SAL. NETO');
            var tipoActualB = '';
            datosActual.filas.forEach(function(f) {
                if (f.tipo_nomina !== tipoActualB) {
                    tipoActualB = f.tipo_nomina;
                    filas.push('"' + listadoTipoNominaLabel(f.tipo_nomina) + '",,,,');
                }
                filas.push('",' + f.cantidad + ',' + num(f.devengado) + ',' + num(f.deducciones) + ',' + num(f.cess) + ',' + num(f.neto));
            });
        }
        var t = datosActual.totales;
        if (esCompleto) {
            filas.push('"TOTAL GENERAL",' + num(t.devengado) + ',' + num(t.deducciones) + ',' + num(t.cess) + ',' + num(t.neto));
        } else {
            filas.push('"TOTAL GENERAL",' + t.cantidad + ',' + num(t.devengado) + ',' + num(t.deducciones) + ',' + num(t.cess) + ',' + num(t.neto));
        }
        listadoDescargar(filas.join('\r\n'), listadoNombreArchivo('csv'), 'text/csv;charset=utf-8');
    }

    function listadoExportarTxt() {
        function padRight(s, n) { s = String(s || ''); return s.length >= n ? s : s + ' '.repeat(n - s.length); }
        function padLeft(s, n) { s = String(s || ''); return s.length >= n ? s : ' '.repeat(n - s.length) + s; }
        function padCenter(s, n) { s = String(s || ''); if (s.length >= n) return s; var left = Math.floor((n - s.length) / 2); return ' '.repeat(left) + s + ' '.repeat(n - s.length - left); }
        var esCompleto = (datosActual.modo === 'completo');
        var lineas = [];
        lineas.push('========================================================================');
        lineas.push('                LISTADO TOTAL SALARIO DEVENGADO');
        lineas.push('========================================================================');
        lineas.push('Empresa: ' + nombreEmpresa);
        lineas.push('MES: ' + mesTextoActual);
        lineas.push('NOMBRE DEL TRABAJADOR: ' + trabajadorActual.nombre_completo);
        lineas.push('ESTADO: ' + estadoSeleccionadoTxt());
        lineas.push('------------------------------------------------------------------------');
        if (esCompleto) {
            lineas.push(padRight('TIP. NÓMINA', 28) + padLeft('DEVENGADO', 14) + padLeft('DEDUCCIONES', 14) + padLeft('CESS', 12) + padLeft('SAL. NETO', 14));
            lineas.push('------------------------------------------------------------------------');
            var tipoActual = '';
            datosActual.filas.forEach(function(f) {
                if (f.tipo_nomina !== tipoActual) {
                    tipoActual = f.tipo_nomina;
                    lineas.push(padRight('--- ' + listadoTipoNominaLabel(f.tipo_nomina) + ' ---', 72));
                }
                lineas.push(padRight(MESES_ESP[f.mes_num], 28) + padLeft(listadoFormatoNumero(f.devengado), 14) + padLeft(listadoFormatoNumero(f.deducciones), 14) + padLeft(listadoFormatoNumero(f.cess), 12) + padLeft(listadoFormatoNumero(f.neto), 14));
            });
        } else {
            lineas.push(padRight('TIP. NÓMINA', 28) + padCenter('CANT', 8) + padLeft('DEVENGADO', 14) + padLeft('DEDUCCIONES', 14) + padLeft('CESS', 12) + padLeft('SAL. NETO', 14));
            lineas.push('------------------------------------------------------------------------');
            var tipoActualB = '';
            datosActual.filas.forEach(function(f) {
                if (f.tipo_nomina !== tipoActualB) {
                    tipoActualB = f.tipo_nomina;
                    lineas.push(padRight('--- ' + listadoTipoNominaLabel(f.tipo_nomina) + ' ---', 82));
                }
                lineas.push(padRight('', 28) + padCenter(f.cantidad, 8) + padLeft(listadoFormatoNumero(f.devengado), 14) + padLeft(listadoFormatoNumero(f.deducciones), 14) + padLeft(listadoFormatoNumero(f.cess), 12) + padLeft(listadoFormatoNumero(f.neto), 14));
            });
        }
        lineas.push('------------------------------------------------------------------------');
        var t = datosActual.totales;
        if (esCompleto) {
            lineas.push(padRight('TOTAL GENERAL', 28) + padLeft(listadoFormatoNumero(t.devengado), 14) + padLeft(listadoFormatoNumero(t.deducciones), 14) + padLeft(listadoFormatoNumero(t.cess), 12) + padLeft(listadoFormatoNumero(t.neto), 14));
        } else {
            lineas.push(padRight('TOTAL GENERAL', 28) + padCenter(t.cantidad, 8) + padLeft(listadoFormatoNumero(t.devengado), 14) + padLeft(listadoFormatoNumero(t.deducciones), 14) + padLeft(listadoFormatoNumero(t.cess), 12) + padLeft(listadoFormatoNumero(t.neto), 14));
        }
        lineas.push('========================================================================');
        listadoDescargar(lineas.join('\r\n'), listadoNombreArchivo('txt'), 'text/plain;charset=utf-8');
    }

    function listadoExportarDocx() {
        var now = new Date();
        var fechaHora = now.toLocaleDateString('es-ES') + ' - ' + now.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
        var esCompleto = (datosActual.modo === 'completo');
        var numCols = esCompleto ? 5 : 6;

        var contenido = '<div class="WordSection1 Section1">'
            + '<table border="1" cellspacing="0" cellpadding="4" style="border-collapse:collapse;width:100%;">'
            + '<tr>'
            + '<td style="width:3.75rem;text-align:center;">' + (logoBase64 ? '<img src="' + logoBase64 + '" width="34" height="41" style="width:0.9cm;height:1.08cm;">' : '') + '</td>'
            + '<td style="text-align:center;font-weight:bold;font-size:0.875rem;">LISTADO TOTAL SALARIO DEVENGADO<br><span style="font-size:0.6875rem;font-weight:normal;">' + listadoEscapeHtml((nombreEmpresa || '').toUpperCase()) + '</span></td>'
            + '<td style="width:11.875rem;font-size:8pt;"><b>Emisión:</b> ' + fechaHora + '<br><b>REEUP:</b> ' + listadoEscapeHtml(reeup) + '<br><b>NIT:</b> ' + listadoEscapeHtml(nitEmpresa) + '</td>'
            + '</tr></table>'
            + '<p style="text-align:center;"><b>ESTADO:</b> ' + estadoSeleccionadoTxt() + '</p>'
            + '<p><b>MES:</b> ' + listadoEscapeHtml(mesTextoActual) + '</p>'
            + '<p><b>NOMBRE DEL TRABAJADOR:</b> ' + listadoEscapeHtml(trabajadorActual.nombre_completo) + '</p>'
            + '<table border="1" cellspacing="0" cellpadding="4" style="border-collapse:collapse;width:auto;margin:0 auto;">';
        if (esCompleto) {
            contenido += '<tr style="background:#0891b2;"><th style="color:#fff;">TIP. NÓMINA</th><th style="color:#fff;text-align:right;">DEVENGADO</th><th style="color:#fff;text-align:right;">DEDUCCIONES</th><th style="color:#fff;text-align:right;">CESS</th><th style="color:#fff;text-align:right;">SAL. NETO</th></tr>';
            var tipoActual = '';
            datosActual.filas.forEach(function(f) {
                if (f.tipo_nomina !== tipoActual) {
                    tipoActual = f.tipo_nomina;
                    contenido += '<tr><td colspan="' + numCols + '" style="background:#e8edf3;"><b>' + listadoTipoNominaLabel(f.tipo_nomina) + '</b></td></tr>';
                }
                contenido += '<tr><td style="font-style:italic;">' + MESES_ESP[f.mes_num] + '</td><td style="text-align:right;">' + listadoFormatoNumero(f.devengado) + '</td><td style="text-align:right;">' + listadoFormatoNumero(f.deducciones) + '</td><td style="text-align:right;">' + listadoFormatoNumero(f.cess) + '</td><td style="text-align:right;">' + listadoFormatoNumero(f.neto) + '</td></tr>';
            });
        } else {
            contenido += '<tr style="background:#0891b2;"><th style="color:#fff;">TIP. NÓMINA</th><th style="color:#fff;text-align:center;">CANT. NOM</th><th style="color:#fff;text-align:right;">DEVENGADO</th><th style="color:#fff;text-align:right;">DEDUCCIONES</th><th style="color:#fff;text-align:right;">CESS</th><th style="color:#fff;text-align:right;">SAL. NETO</th></tr>';
            var tipoActualB = '';
            datosActual.filas.forEach(function(f) {
                if (f.tipo_nomina !== tipoActualB) {
                    tipoActualB = f.tipo_nomina;
                    contenido += '<tr><td colspan="' + numCols + '" style="background:#e8edf3;"><b>' + listadoTipoNominaLabel(f.tipo_nomina) + '</b></td></tr>';
                }
                contenido += '<tr><td></td><td style="text-align:center;">' + f.cantidad + '</td><td style="text-align:right;">' + listadoFormatoNumero(f.devengado) + '</td><td style="text-align:right;">' + listadoFormatoNumero(f.deducciones) + '</td><td style="text-align:right;">' + listadoFormatoNumero(f.cess) + '</td><td style="text-align:right;">' + listadoFormatoNumero(f.neto) + '</td></tr>';
            });
        }
        var t = datosActual.totales;
        contenido += '<tr style="background:#eee;"><th>TOTAL GENERAL</th>' + (esCompleto ? '' : '<th style="text-align:center;">' + t.cantidad + '</th>') + '<th style="text-align:right;">' + listadoFormatoNumero(t.devengado) + '</th><th style="text-align:right;">' + listadoFormatoNumero(t.deducciones) + '</th><th style="text-align:right;">' + listadoFormatoNumero(t.cess) + '</th><th style="text-align:right;">' + listadoFormatoNumero(t.neto) + '</th></tr>';
        contenido += '</table>';
        contenido += firmasHtml('<p style="margin-top:2.5rem;border-top:0.0625rem solid #000;width:90%;margin-left:auto;margin-right:auto;"></p>')
            + '<p style="font-size:8pt;color:#666;text-align:center;margin-top:0.9375rem;">' + pieDocumento() + '</p>'
            + '</div>';

        var html = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40"><head><meta charset="utf-8"><title>Listado Total Salario Devengado</title><!--[if gte mso 9]><xml><w:WordDocument><w:View>Print</w:View><w:Zoom>100</w:Zoom><w:DoNotOptimizeForBrowser/></w:WordDocument></xml><![endif]--><style>@page Section1 { size:11in 8.5in; margin:0.5in; mso-header-margin:0.5in; mso-footer-margin:0.5in; } div.Section1 { page:Section1; } img { width:0.9cm !important; height:1.08cm !important; }</style></head><body>' + contenido + '</body></html>';
        listadoDescargar(html, listadoNombreArchivo('doc'), 'application/msword;charset=utf-8');
    }

    function listadoExportarPdf() {
        var esCompleto = (datosActual.modo === 'completo');
        var numCols = esCompleto ? 5 : 6;
        var body = [];
        if (esCompleto) {
            body.push([
                { text: 'TIP. NÓMINA', style: 'tableHeader' },
                { text: 'DEVENGADO', style: 'tableHeader', alignment: 'right' },
                { text: 'DEDUCCIONES', style: 'tableHeader', alignment: 'right' },
                { text: 'CESS', style: 'tableHeader', alignment: 'right' },
                { text: 'SAL. NETO', style: 'tableHeader', alignment: 'right' }
            ]);
            var tipoActual = '';
            datosActual.filas.forEach(function(f) {
                if (f.tipo_nomina !== tipoActual) {
                    tipoActual = f.tipo_nomina;
                    body.push([{ text: listadoTipoNominaLabel(f.tipo_nomina), bold: true, colSpan: numCols }, {}, {}, {}, {}]);
                }
                body.push([
                    { text: MESES_ESP[f.mes_num] },
                    { text: listadoFormatoNumero(f.devengado), alignment: 'right' },
                    { text: listadoFormatoNumero(f.deducciones), alignment: 'right' },
                    { text: listadoFormatoNumero(f.cess), alignment: 'right' },
                    { text: listadoFormatoNumero(f.neto), alignment: 'right' }
                ]);
            });
        } else {
            body.push([
                { text: 'TIP. NÓMINA', style: 'tableHeader' },
                { text: 'CANT. NOM', style: 'tableHeader', alignment: 'center' },
                { text: 'DEVENGADO', style: 'tableHeader', alignment: 'right' },
                { text: 'DEDUCCIONES', style: 'tableHeader', alignment: 'right' },
                { text: 'CESS', style: 'tableHeader', alignment: 'right' },
                { text: 'SAL. NETO', style: 'tableHeader', alignment: 'right' }
            ]);
            var tipoActualB = '';
            datosActual.filas.forEach(function(f) {
                if (f.tipo_nomina !== tipoActualB) {
                    tipoActualB = f.tipo_nomina;
                    body.push([{ text: listadoTipoNominaLabel(f.tipo_nomina), bold: true, colSpan: numCols }, {}, {}, {}, {}, {}]);
                }
                body.push([
                    { text: '' },
                    { text: String(f.cantidad), alignment: 'center' },
                    { text: listadoFormatoNumero(f.devengado), alignment: 'right' },
                    { text: listadoFormatoNumero(f.deducciones), alignment: 'right' },
                    { text: listadoFormatoNumero(f.cess), alignment: 'right' },
                    { text: listadoFormatoNumero(f.neto), alignment: 'right' }
                ]);
            });
        }
        var t = datosActual.totales;
        if (esCompleto) {
            body.push([
                { text: 'TOTAL GENERAL', bold: true, fillColor: '#f0f4f8' },
                { text: listadoFormatoNumero(t.devengado), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                { text: listadoFormatoNumero(t.deducciones), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                { text: listadoFormatoNumero(t.cess), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                { text: listadoFormatoNumero(t.neto), bold: true, alignment: 'right', fillColor: '#f0f4f8' }
            ]);
        } else {
            body.push([
                { text: 'TOTAL GENERAL', bold: true, fillColor: '#f0f4f8' },
                { text: String(t.cantidad), bold: true, alignment: 'center', fillColor: '#f0f4f8' },
                { text: listadoFormatoNumero(t.devengado), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                { text: listadoFormatoNumero(t.deducciones), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                { text: listadoFormatoNumero(t.cess), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                { text: listadoFormatoNumero(t.neto), bold: true, alignment: 'right', fillColor: '#f0f4f8' }
            ]);
        }

        var docDefinition = {
            pageSize: 'LETTER',
            pageOrientation: 'landscape',
            pageMargins: [30, 30, 30, 40],
            content: [
                {
                    table: {
                        widths: [50, '*', 160],
                        body: [[
                            logoBase64 ? { image: logoBase64, width: 40, alignment: 'center' } : { text: '' },
                            { stack: [
                                { text: 'LISTADO TOTAL SALARIO DEVENGADO', fontSize: 12, bold: true, alignment: 'center' },
                                { text: (nombreEmpresa || '').toUpperCase(), fontSize: 9, alignment: 'center', margin: [0, 2, 0, 0] }
                            ]},
                            { stack: [
                                { text: 'Emisión: ' + new Date().toLocaleDateString('es-ES') + ' - ' + new Date().toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true }), fontSize: 8, alignment: 'right' },
                                { text: 'REEUP: ' + (reeup || ''), fontSize: 8, alignment: 'right' },
                                { text: 'NIT: ' + (nitEmpresa || ''), fontSize: 8, alignment: 'right' }
                            ]}
                        ]]
                    },
                    layout: 'noBorders',
                    margin: [0, 0, 0, 10]
                },
                { text: 'MES: ' + mesTextoActual, fontSize: 10, bold: true, margin: [0, 4, 0, 2] },
                { text: 'NOMBRE DEL TRABAJADOR: ' + trabajadorActual.nombre_completo, fontSize: 10, bold: true, margin: [0, 0, 0, 2] },
                { text: 'ESTADO: ' + estadoSeleccionadoTxt(), fontSize: 9, margin: [0, 0, 0, 8] },
                {
                    columns: [
                        { width: '*', text: '' },
                        {
                            width: 'auto',
                            table: {
                                headerRows: 1,
                                widths: esCompleto ? ['*', '*', '*', '*', '*'] : ['*', '*', '*', '*', '*', '*'],
                                body: body
                            },
                            layout: { fillColor: function(rowIndex) { return rowIndex === 0 ? '#0891b2' : null; } }
                        },
                        { width: '*', text: '' }
                    ]
                },
                { text: '', margin: [0, 22, 0, 0] },
                {
                    columns: [
                        { width: '*', stack: [ { text: 'Elaborado por:', bold: true, fontSize: 9 }, { text: (especialistaNominas || '').toUpperCase(), bold: true, fontSize: 8, margin: [0, 30, 0, 0] }, { canvas: [{ type: 'line', x1: 0, y1: 0, x2: 130, y2: 0, lineWidth: 0.7 }] }, { text: 'Especialista de Nóminas', fontSize: 7.5, color: '#444444', margin: [0, 2, 0, 0] } ] },
                        { width: '*', stack: [ { text: 'Revisado por:', bold: true, fontSize: 9 }, { text: (especialistaGestion || '').toUpperCase(), bold: true, fontSize: 8, margin: [0, 30, 0, 0] }, { canvas: [{ type: 'line', x1: 0, y1: 0, x2: 130, y2: 0, lineWidth: 0.7 }] }, { text: 'Especialista en Gestión Económica', fontSize: 7.5, color: '#444444', margin: [0, 2, 0, 0] } ] },
                        { width: '*', stack: [ { text: 'Aprobado por:', bold: true, fontSize: 9 }, { text: (jefeProyecto || '').toUpperCase(), bold: true, fontSize: 8, margin: [0, 30, 0, 0] }, { canvas: [{ type: 'line', x1: 0, y1: 0, x2: 130, y2: 0, lineWidth: 0.7 }] }, { text: 'Director de Proyecto', fontSize: 7.5, color: '#444444', margin: [0, 2, 0, 0] } ] },
                        { width: '*', stack: [ { text: 'Contabilizado por:', bold: true, fontSize: 9 }, { text: '', margin: [0, 30, 0, 0] }, { canvas: [{ type: 'line', x1: 0, y1: 0, x2: 130, y2: 0, lineWidth: 0.7 }] }, { text: 'Área Contable y Financiera', fontSize: 7.5, color: '#444444', margin: [0, 2, 0, 0] } ] }
                    ]
                }
            ],
            styles: { tableHeader: { color: '#ffffff', bold: true } },
            footer: function(currentPage, pageCount) {
                return { text: pieDocumento() + '   Página ' + currentPage + ' de ' + pageCount, fontSize: 7, color: '#666', alignment: 'center', margin: [0, 10, 0, 0] };
            }
        };
        pdfMake.createPdf(docDefinition).download(listadoNombreArchivo('pdf'));
    }

    function listadoExportar(tipo) {
        if (!datosActual) { listadoSwalError('Primero genere el reporte.'); return; }
        if (tipo === 'xls') listadoExportarXls();
        else if (tipo === 'csv') listadoExportarCsv();
        else if (tipo === 'txt') listadoExportarTxt();
        else if (tipo === 'docx') listadoExportarDocx();
        else if (tipo === 'pdf') listadoExportarPdf();
    }

    // ----------------------------------------------------------
    // Eventos (mismos del modal original)
    // ----------------------------------------------------------
    $('#listadoBuscarTrabajador').addEventListener('input', function() { listadoBuscar(this.value); });

    // Botón desplegar: muestra la lista completa de trabajadores
    $('#listadoBtnLista').addEventListener('click', function() {
        listadoAlternarLista();
    });

    $('#listadoLimpiarTrabajador').addEventListener('click', function() {
        $('#listadoTrabajadorId').value = '';
        $('#listadoBuscarTrabajador').value = '';
        $('#listadoResultadosBusqueda').style.display = 'none';
        $('#listadoResultadosBusqueda').innerHTML = '';
        $('#listadoTrabajadorInfo').innerHTML = '';
        listadoCargarMeses();
    });

    document.addEventListener('click', function(e) {
        var opt = e.target.closest('.listado-opt-trabajador');
        if (opt) {
            e.preventDefault();
            var id = parseInt(opt.getAttribute('data-id')) || 0;
            var t = null;
            trabajadoresTodos.forEach(function(item) { if (parseInt(item.id) === id) t = item; });
            if (t) listadoSeleccionarTrabajador(t);
            return;
        }
        // Cerrar lista de resultados al hacer clic fuera
        if (!e.target.closest('.su-buscador')) {
            $('#listadoResultadosBusqueda').style.display = 'none';
        }
        // Cerrar menú de exportación al hacer clic fuera
        if (!e.target.closest('.su-dropdown')) {
            $('#suMenuExportar').classList.remove('abierto');
            if ($('#vacMenuExportar')) $('#vacMenuExportar').classList.remove('abierto');
        }
    });

    $('#listadoAnio').addEventListener('change', function() {
        $('#printAreaListadoDevengado').style.display = 'none';
        listadoCargarMeses();
    });
    $('#listadoMes').addEventListener('change', function() {
        $('#printAreaListadoDevengado').style.display = 'none';
    });
    $('#listadoEstado').addEventListener('change', function() { listadoCargarMeses(); });

    $('#btnGenerarListadoDevengado').addEventListener('click', function(e) { e.preventDefault(); listadoGenerarReporte(); });
    $('#btnImprimirListadoDevengado').addEventListener('click', function(e) { e.preventDefault(); listadoImprimir(); });
    $('#btnCerrarVentana').addEventListener('click', cerrarVentana);
    $('#suBtnX').addEventListener('click', cerrarVentana);

    $('#btnExportarListadoDevengado').addEventListener('click', function(e) {
        e.preventDefault();
        $('#suMenuExportar').classList.toggle('abierto');
    });
    document.querySelectorAll('[data-export-listado]').forEach(function(a) {
        a.addEventListener('click', function(e) {
            e.preventDefault();
            $('#suMenuExportar').classList.remove('abierto');
            listadoExportar(a.getAttribute('data-export-listado'));
        });
    });

    // ===========================================================
    // VISTA: SUBMAYOR DE VACACIONES (misma página, mismo acceso)
    // ===========================================================
    var vacFilas = [];
    var vacDatos = null;
    var pagCfgVac = { pag: 1, por: 5 };
    var vacVisibles = [];
    var vacInicialListo = false;
    var vacEsTrabajador = (INICIAL.suTipo === 'trabajador');
    var vacOrden = { col: '', dir: 1 };
    var vacVacioTexto = '<i class="fas fa-umbrella-beach"></i> Seleccione el año (y opcionalmente el mes) para ver los saldos de vacaciones.';

    function vacFmt(n) {
        return Number(n).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function vacClaseSaldo(n) {
        if (n > 0) return 'su-saldo-positivo';
        if (n < 0) return 'su-saldo-negativo';
        return 'su-saldo-cero';
    }
    function vacAnioActivo() {
        var sel = vacEsTrabajador ? $('#vacAnioTrab') : $('#vacAnio');
        return sel ? sel.value : '';
    }
    function vacMesActivo() {
        var sel = vacEsTrabajador ? $('#vacMesTrab') : $('#vacMes');
        return sel ? (sel.value || '0') : '0';
    }
    function vacActualizarBotones() {
        var btnT = $('#vacBtnGenerarTrab');
        if (btnT) btnT.disabled = !$('#vacAnioTrab').value;
        var btnU = $('#vacBtnGenerar');
        if (btnU) btnU.disabled = !($('#vacAnio').value || ($('#vacDesde').value && $('#vacHasta').value));
    }
    function vacPoblarAnios(anios) {
        ['vacAnio', 'vacAnioTrab'].forEach(function (id) {
            var sel = document.getElementById(id);
            if (!sel) return;
            anios.forEach(function (a) {
                var o = document.createElement('option');
                o.value = a;
                o.textContent = a;
                sel.appendChild(o);
            });
            var anioActual = new Date().getFullYear();
            if (anios.indexOf(anioActual) !== -1) sel.value = String(anioActual);
        });
        vacActualizarBotones();
    }

    function mostrarVista(nombre) {
        var esVac = (nombre === 'vacaciones');
        document.body.setAttribute('data-vista', esVac ? 'vacaciones' : 'salario');
        $('#vistaSalario').style.display = esVac ? 'none' : '';
        $('#vistaVacaciones').style.display = esVac ? '' : 'none';
        $('#navSalario').classList.toggle('activa', !esVac);
        $('#navVacaciones').classList.toggle('activa', esVac);
        var cabIcono = document.querySelector('.su-cabecera-icono i');
        if (cabIcono) { cabIcono.className = esVac ? 'fas fa-umbrella-beach fa-lg' : 'fas fa-user-tie fa-lg'; cabIcono.style.color = '#fff'; }
        document.querySelectorAll('#suRelojTicks line').forEach(function (ln) {
            var mayor = ln.getAttribute('data-mayor') === '1';
            ln.setAttribute('stroke', esVac
                ? (mayor ? '#c4b5fd' : 'rgba(196,181,253,0.45)')
                : (mayor ? '#67e8f9' : 'rgba(103,232,249,0.45)'));
        });
        $('#cabTitulo').innerHTML = esVac
            ? '<i class="fas fa-umbrella-beach"></i> Consulta del Submayor de Vacaciones'
            : '<i class="fas fa-user-tie"></i> Listado de Salarios Devengados por Trabajador';
        $('#cabDesc').textContent = esVac
            ? 'Saldo de vacaciones por trabajador según el año y mes seleccionados'
            : 'Busque un trabajador y seleccione el mes o "Todos" para sumar el total del año por tipo de nómina';
        if (esVac && !vacInicialListo) {
            fetch('api.php?accion=inicial_vac')
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d || !d.success) return;
                    vacPoblarAnios(d.anios || []);
                    if (!vacEsTrabajador) {
                        var selT = $('#vacTrabajador');
                        trabajadoresTodos.forEach(function (t) {
                            var o = document.createElement('option');
                            o.value = t.id;
                            o.textContent = (t.codigo ? t.codigo + ' · ' : '') + t.nombre_completo;
                            selT.appendChild(o);
                        });
                        (d.areas || []).forEach(function (a) {
                            var o = document.createElement('option');
                            o.value = a.id;
                            o.textContent = a.nombre;
                            $('#vacArea').appendChild(o);
                        });
                        (d.centrosCosto || []).forEach(function (c) {
                            var o = document.createElement('option');
                            o.value = c.id;
                            o.textContent = (c.codigo ? c.codigo + ' · ' : '') + c.nombre;
                            $('#vacCentroCosto').appendChild(o);
                        });
                    }
                    vacInicialListo = true;
                    if (!d.hayMov) {
                        $('#vacVacio').innerHTML = '<i class="fas fa-circle-info"></i> Aún no hay movimientos de vacaciones registrados en el submayor.';
                    }
                })
                .catch(function () { /* sin red: se queda en estado vacío */ });
        }
    }

    $('#navSalario').addEventListener('click', function (e) { e.preventDefault(); mostrarVista('salario'); });
    $('#navVacaciones').addEventListener('click', function (e) { e.preventDefault(); mostrarVista('vacaciones'); });

    function vacGenerar() {
        var anio = vacAnioActivo();
        var mes = vacMesActivo();
        var desde = vacEsTrabajador ? '' : $('#vacDesde').value;
        var hasta = vacEsTrabajador ? '' : $('#vacHasta').value;

        if (!anio && !(desde && hasta)) {
            Swal.fire({
                icon: 'warning',
                title: 'Año o fechas requeridas',
                html: 'Seleccione el año (o las fechas "Desde" y "Hasta") del reporte para continuar.',
                confirmButtonText: '<i class="fas fa-check"></i> Entendido'
            });
            (vacEsTrabajador ? $('#vacAnioTrab') : $('#vacAnio')).focus();
            return;
        }
        if (desde && hasta && desde > hasta) {
            Swal.fire({
                icon: 'warning',
                title: 'Rango de fechas inválido',
                html: 'La fecha "Desde" no puede ser posterior a la fecha "Hasta".',
                confirmButtonText: '<i class="fas fa-check"></i> Entendido'
            });
            return;
        }

        var btn = vacEsTrabajador ? $('#vacBtnGenerarTrab') : $('#vacBtnGenerar');
        var textoBtn = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span>Generando...</span>';
        $('#vacVacio').innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Consultando el submayor de vacaciones...';
        $('#vacVacio').style.display = '';

        var cuerpo = new URLSearchParams();
        cuerpo.append('anio', anio || '');
        cuerpo.append('mes', mes);
        cuerpo.append('desde', desde);
        cuerpo.append('hasta', hasta);
        if (!vacEsTrabajador) {
            cuerpo.append('trabajador_id', $('#vacTrabajador').value || '0');
            cuerpo.append('area_id', $('#vacArea').value || '0');
            cuerpo.append('centro_costo_id', $('#vacCentroCosto').value || '0');
            cuerpo.append('tipo_mov', $('#vacTipoMov').value || '');
            cuerpo.append('ocultar_cero', $('#vacOcultarCero').checked ? '1' : '0');
        }

        fetch('api.php?accion=reporte_vac', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: cuerpo.toString()
        })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            btn.disabled = false;
            btn.innerHTML = textoBtn;
            if (!d || !d.success) {
                Swal.fire({
                    icon: 'error',
                    title: 'No se pudo generar',
                    html: listadoEscapeHtml(d && d.error) || 'Error al consultar el submayor de vacaciones.',
                    confirmButtonText: '<i class="fas fa-check"></i> Entendido'
                });
                $('#vacVacio').innerHTML = vacVacioTexto;
                return;
            }
            vacDatos = d;
            pagCfgVac.pag = 1;
            pagCfgVac.por = 5;
            vacFilas = d.filas || [];
            vacOrden = { col: '', dir: 1 };
            vacPintar();
            if (vacVisibles.length) {
                vacRender();
                abrirVentana('vacaciones');
            }
        })
        .catch(function () {
            btn.disabled = false;
            btn.innerHTML = textoBtn;
            Swal.fire({
                icon: 'error',
                title: 'Error de conexión',
                html: 'No se pudo contactar con el servidor. Intente nuevamente.',
                confirmButtonText: '<i class="fas fa-rotate-right"></i> Reintentar'
            });
            $('#vacVacio').innerHTML = vacVacioTexto;
        });
    }

    function vacLimpiarFiltros() {
        $('#vacAnio').value = '';
        $('#vacMes').value = '0';
        $('#vacDesde').value = '';
        $('#vacHasta').value = '';
        $('#vacTrabajador').value = '';
        $('#vacArea').value = '';
        $('#vacCentroCosto').value = '';
        $('#vacTipoMov').value = '';
        $('#vacExcedidas').value = '';
        $('#vacEstado').value = '';
        $('#vacSaldoFiltro').value = '';
        $('#vacOcultarCero').checked = false;
        $('#vacSoloBajas').checked = false;
        vacOrden = { col: '', dir: 1 };
        vacActualizarBotones();
    }

    function vacFiltrar() {
        if (!vacDatos || vacDatos.modo === 'mensual') return vacFilas.slice();
        var soloBajas = $('#vacSoloBajas').checked;
        var estado = $('#vacEstado').value;
        var excedidas = $('#vacExcedidas').value;
        var saldoF = $('#vacSaldoFiltro').value;
        return vacFilas.filter(function (f) {
            var est = f.activo ? 'activo' : 'baja';
            if (soloBajas && est !== 'baja') return false;
            if (estado && est !== estado) return false;
            if (excedidas === 'mayor20' && !f.excedida) return false;
            var s = Number(f.saldo_final || 0);
            if (saldoF === 'menor1' && !(s < 1)) return false;
            if (saldoF === 'mayor1' && !(s >= 1)) return false;
            return true;
        });
    }

    function vacOrdenar(filas) {
        if (!vacOrden.col) return filas;
        var col = vacOrden.col;
        var dir = vacOrden.dir;
        return filas.slice().sort(function (a, b) {
            var va = a[col];
            var vb = b[col];
            if (col === 'mes') return (Number(va || 0) - Number(vb || 0)) * dir;
            if (typeof va === 'number' || typeof vb === 'number') {
                return (Number(va || 0) - Number(vb || 0)) * dir;
            }
            return String(va == null ? '' : va).localeCompare(String(vb == null ? '' : vb), 'es') * dir;
        });
    }

    function vacTh(texto, clave, opts) {
        opts = opts || {};
        var activo = (vacOrden.col === clave);
        var estilo = [];
        if (opts.left) estilo.push('text-align:left');
        if (opts.right) estilo.push('text-align:right');
        return '<th class="su-ordenable' + (activo ? ' orden-activo' : '') + '" data-key="' + clave + '"'
            + (opts.rs ? ' rowspan="2"' : '')
            + (estilo.length ? ' style="' + estilo.join(';') + '"' : '')
            + ' title="Ordenar por ' + listadoEscapeHtml(texto) + '">'
            + listadoEscapeHtml(texto)
            + '<span class="su-orden">' + (activo ? (vacOrden.dir === 1 ? '\u25B2' : '\u25BC') : '\u25B5\u25BD') + '</span></th>';
    }

    function vacCabeceraHtml(conOrden) {
        var mensual = (vacDatos && vacDatos.modo === 'mensual');
        var th = conOrden
            ? vacTh
            : function (texto, clave, opts) {
                opts = opts || {};
                var estilo = '';
                if (opts.left) estilo = ' style="text-align:left"';
                if (opts.right) estilo = ' style="text-align:right"';
                return '<th' + (opts.rs ? ' rowspan="2"' : '') + estilo + '>' + listadoEscapeHtml(texto) + '</th>';
            };
        if (mensual) {
            return '<tr>'
                + th('MES', 'mes', { rs: true, left: true })
                + th('ACUMULADAS', 'acumuladas', { rs: true, right: true })
                + th('DISFRUTADAS', 'disfrutadas', { rs: true, right: true })
                + '<th colspan="2" style="text-align:center;">LIQUIDACION</th>'
                + th('AJUSTES', 'ajustes', { rs: true, right: true })
                + '<th colspan="2" style="text-align:center;">SALDO TOTAL</th>'
                + '</tr><tr>'
                + th('Días', 'liquidadas', { right: true })
                + th('Importe', 'importe_liquidadas', { right: true })
                + th('Días', 'saldo_dias', { right: true })
                + th('Importe', 'importe', { right: true })
                + '</tr>';
        }
        return '<tr>'
            + th('No. Exp.', 'codigo', { rs: true, left: true })
            + th('NOMBRE DEL TRABAJADOR', 'nombre_completo', { rs: true, left: true })
            + th('CARNÉ', 'ci', { rs: true, left: true })
            + th('SALDO INICIAL', 'saldo_inicial', { rs: true, right: true })
            + th('ACUMULADAS', 'acumuladas', { rs: true, right: true })
            + th('DISFRUTADAS', 'disfrutadas', { rs: true, right: true })
            + '<th colspan="2" style="text-align:center;">LIQUIDACION</th>'
            + th('AJUSTES', 'ajustes', { rs: true, right: true })
            + '<th colspan="2" style="text-align:center;">SALDO TOTAL</th>'
            + '</tr><tr>'
            + th('Días', 'liquidadas', { right: true })
            + th('Importe', 'importe_liquidadas', { right: true })
            + th('Días', 'saldo_final', { right: true })
            + th('Importe', 'importe', { right: true })
            + '</tr>';
    }

    function vacFilaHtml(f) {
        if (vacDatos && vacDatos.modo === 'mensual') {
            return '<tr>'
                + '<td style="text-align:left;"><strong>' + listadoEscapeHtml(f.mes_nombre || (MESES_ESP[f.mes] || '')) + '</strong></td>'
                + '<td>' + vacFmt(f.acumuladas) + '</td>'
                + '<td>' + vacFmt(f.disfrutadas) + '</td>'
                + '<td>' + vacFmt(f.liquidadas) + '</td>'
                + '<td>' + listadoMoneda(f.importe_liquidadas) + '</td>'
                + '<td>' + vacFmt(f.ajustes) + '</td>'
                + '<td class="vac-saldo-total ' + vacClaseSaldo(f.saldo_dias) + '">' + vacFmt(f.saldo_dias) + '</td>'
                + '<td>' + listadoMoneda(f.importe) + '</td>'
                + '</tr>';
        }
        var clase = f.excedida ? ' class="vac-excedida"' : '';
        var badges = '';
        if (!f.activo) badges += ' <span class="su-badge-estado baja" title="Trabajador dado de baja"><i class="fas fa-user-slash"></i> Baja</span>';
        if (f.excedida) badges += ' <span class="su-badge-estado excedida" title="Saldo total en el submayor mayor de 20 días">&gt;20</span>';
        return '<tr' + clase + '>'
            + '<td style="text-align:left;">' + listadoEscapeHtml(f.codigo || 'S/C') + '</td>'
            + '<td style="text-align:left;"><strong>' + listadoEscapeHtml(f.nombre_completo) + '</strong>' + badges + '</td>'
            + '<td style="text-align:left;">' + listadoEscapeHtml(f.ci || 'S/CI') + '</td>'
            + '<td>' + vacFmt(f.saldo_inicial) + '</td>'
            + '<td>' + vacFmt(f.acumuladas) + '</td>'
            + '<td>' + vacFmt(f.disfrutadas) + '</td>'
            + '<td>' + vacFmt(f.liquidadas) + '</td>'
            + '<td>' + listadoMoneda(f.importe_liquidadas) + '</td>'
            + '<td>' + vacFmt(f.ajustes) + '</td>'
            + '<td class="vac-saldo-total ' + vacClaseSaldo(f.saldo_final) + '">' + vacFmt(f.saldo_final) + '</td>'
            + '<td>' + listadoMoneda(f.importe) + '</td>'
            + '</tr>';
    }

    function vacTotales() {
        if (vacDatos && vacDatos.modo === 'mensual' && vacDatos.totales) {
            var t = vacDatos.totales;
            return {
                ini: 0, acum: t.acumuladas, disf: t.disfrutadas,
                liq: t.liquidadas, impLiq: t.importe_liquidadas,
                ajus: t.ajustes, fin: t.saldo_dias, imp: t.importe,
                etiqueta: 'TOTAL DEL AÑO'
            };
        }
        var r = { ini: 0, acum: 0, disf: 0, liq: 0, impLiq: 0, ajus: 0, fin: 0, imp: 0, etiqueta: 'TOTALES (' + vacVisibles.length + ' trabajadores)' };
        vacVisibles.forEach(function (f) {
            r.ini += Number(f.saldo_inicial || 0);
            r.acum += Number(f.acumuladas || 0);
            r.disf += Number(f.disfrutadas || 0);
            r.liq += Number(f.liquidadas || 0);
            r.impLiq += Number(f.importe_liquidadas || 0);
            r.ajus += Number(f.ajustes || 0);
            r.fin += Number(f.saldo_final || 0);
            r.imp += Number(f.importe || 0);
        });
        return r;
    }

    function vacPieCeldas(bold) {
        var t = vacTotales();
        var b0 = bold ? '<b>' : '';
        var b1 = bold ? '</b>' : '';
        var etiqueta = b0 + t.etiqueta + b1;
        if (vacDatos && vacDatos.modo === 'mensual') {
            return '<td style="text-align:left;">' + etiqueta + '</td>'
                + '<td>' + b0 + vacFmt(t.acum) + b1 + '</td>'
                + '<td>' + b0 + vacFmt(t.disf) + b1 + '</td>'
                + '<td>' + b0 + vacFmt(t.liq) + b1 + '</td>'
                + '<td>' + b0 + listadoMoneda(t.impLiq) + b1 + '</td>'
                + '<td>' + b0 + vacFmt(t.ajus) + b1 + '</td>'
                + '<td class="vac-saldo-total">' + b0 + vacFmt(t.fin) + b1 + '</td>'
                + '<td>' + b0 + listadoMoneda(t.imp) + b1 + '</td>';
        }
        return '<td colspan="3" style="text-align:left;">' + etiqueta + '</td>'
            + '<td>' + b0 + vacFmt(t.ini) + b1 + '</td>'
            + '<td>' + b0 + vacFmt(t.acum) + b1 + '</td>'
            + '<td>' + b0 + vacFmt(t.disf) + b1 + '</td>'
            + '<td>' + b0 + vacFmt(t.liq) + b1 + '</td>'
            + '<td>' + b0 + listadoMoneda(t.impLiq) + b1 + '</td>'
            + '<td>' + b0 + vacFmt(t.ajus) + b1 + '</td>'
            + '<td class="vac-saldo-total">' + b0 + vacFmt(t.fin) + b1 + '</td>'
            + '<td>' + b0 + listadoMoneda(t.imp) + b1 + '</td>';
    }

    function vacPieMostrar() {
        return !!(vacDatos && (vacVisibles.length > 1 || vacDatos.modo === 'mensual'));
    }

    function vacPintar() {
        vacVisibles = vacOrdenar(vacFiltrar());
        if (!vacDatos || !vacVisibles.length) {
            $('#vacVacio').innerHTML = vacDatos
                ? '<i class="fas fa-filter"></i> No hay trabajadores que coincidan con los filtros seleccionados.'
                : vacVacioTexto;
            $('#vacVacio').style.display = '';
            return false;
        }
        $('#vacVacio').innerHTML = '<i class="fas fa-circle-check"></i> Reporte listo: ' + vacVisibles.length
            + (vacDatos.modo === 'mensual' ? ' meses' : ' trabajadores') + ' para mostrar en la ventana del reporte.';
        $('#vacVacio').style.display = '';
        return true;
    }

    function vacPeriodoTexto() {
        if (!vacDatos) return '';
        if (vacDatos.modo === 'mensual') {
            var anioTrab = $('#vacAnioTrab').value;
            return anioTrab ? ('AÑO ' + anioTrab + ' (MES A MES)') : '';
        }
        var d1 = vacDatos.desde || '';
        var d2 = vacDatos.hasta || '';
        if (!d1 || !d2) return '';
        var a1 = d1.slice(0, 4);
        var a2 = d2.slice(0, 4);
        var m1 = parseInt(d1.slice(5, 7), 10);
        var m2 = parseInt(d2.slice(5, 7), 10);
        if (d1.slice(5) === '01-01' && d2.slice(5) === '12-31') {
            return (a1 === a2) ? a1 : (a1 + ' al ' + a2);
        }
        var ultimoDia = String(new Date(parseInt(a2, 10), m2, 0).getDate()).padStart(2, '0');
        if (a1 === a2 && d1.slice(8) === '01' && d2.slice(8) === ultimoDia) {
            return (MESES_ESP[m1] + ' ' + a1).toUpperCase();
        }
        return d1.split('-').reverse().join('/') + ' al ' + d2.split('-').reverse().join('/');
    }

    function vacTrabajadorTexto() {
        if (!vacDatos) return '';
        if (vacDatos.modo === 'mensual') {
            var tm = vacDatos.trabajador || {};
            return (tm.nombre_completo || '') + (tm.ci ? ' (CI: ' + tm.ci + ')' : '');
        }
        var selId = $('#vacTrabajador').value;
        if (selId) {
            var nom = '';
            trabajadoresTodos.forEach(function (t) { if (String(t.id) === String(selId)) nom = t.nombre_completo; });
            if (nom) return nom;
        }
        if (vacVisibles.length === 1) return vacVisibles[0].nombre_completo;
        return 'TODOS LOS TRABAJADORES (' + vacVisibles.length + ')';
    }

    function vacFiltrosTexto() {
        if (vacEsTrabajador) return '';
        var partes = [];
        var area = $('#vacArea');
        var cc = $('#vacCentroCosto');
        var tm = $('#vacTipoMov');
        if (area.value) partes.push('ÁREA: ' + area.options[area.selectedIndex].text);
        if (cc.value) partes.push('CENTRO DE COSTO: ' + cc.options[cc.selectedIndex].text);
        if (tm.value) partes.push('MOVIMIENTO: ' + tm.options[tm.selectedIndex].text);
        if ($('#vacExcedidas').value) partes.push('SOLO EXCEDIDAS (> 20 DÍAS)');
        if ($('#vacEstado').value) partes.push('ESTADO: ' + $('#vacEstado').options[$('#vacEstado').selectedIndex].text.toUpperCase());
        if ($('#vacSaldoFiltro').value) partes.push('SALDOS: ' + $('#vacSaldoFiltro').options[$('#vacSaldoFiltro').selectedIndex].text.toUpperCase());
        if ($('#vacOcultarCero').checked) partes.push('OCULTAR SALDO EN CERO');
        if ($('#vacSoloBajas').checked) partes.push('SOLO BAJAS');
        return partes.join(' · ');
    }

    function vacRender() {
        if (!vacDatos || !vacVisibles.length) {
            var pagVacVacio = $('#pagVac');
            if (pagVacVacio) pagVacVacio.innerHTML = '';
            return;
        }
        $('#vacRepCabecera').innerHTML = vacCabeceraHtml(true);
        var pag = pagCalc(pagCfgVac, vacVisibles.length);
        var inicioPag = (pagCfgVac.pag - 1) * pag.por;
        $('#tablaVacReporte').querySelector('tbody').innerHTML =
            vacVisibles.slice(inicioPag, inicioPag + pag.por).map(vacFilaHtml).join('');
        $('#vacRepPie').innerHTML = vacPieMostrar() ? '<tr class="total-row">' + vacPieCeldas(true) + '</tr>' : '';
        $('#pagVac').innerHTML = paginadorHtml(pagCfgVac, vacVisibles.length);
        $('#vacPeriodoTexto').textContent = vacPeriodoTexto();
        $('#vacTrabajadorTexto').textContent = vacTrabajadorTexto();
        $('#btnImprimirVac').disabled = false;
        $('#btnExportarVac').disabled = false;
    }

    function vacTablaReporteHtml() {
        return '<thead>' + vacCabeceraHtml(false) + '</thead>'
            + '<tbody>' + vacVisibles.map(vacFilaHtml).join('') + '</tbody>'
            + (vacPieMostrar() ? '<tfoot><tr class="total-row">' + vacPieCeldas(true) + '</tr></tfoot>' : '');
    }

    function vacImprimir() {
        if (!vacDatos || !vacVisibles.length) { listadoSwalError('Primero genere el reporte.'); return; }
        vacRender();
        var now = new Date();
        var fechaHora = now.toLocaleDateString('es-ES') + ' - ' + now.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
        var win = window.open('', '_blank');
        if (!win) { listadoSwalError('No se pudo abrir la ventana de impresión.'); return; }
        var esMensual = (vacDatos.modo === 'mensual');
        var cssExtra = esMensual ? '' : '.main-table td:nth-child(2), .main-table td:nth-child(3) { text-align:left; }';
        var filtros = vacFiltrosTexto();
        win.document.write(
            '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">'
            + '<title>Submayor de Vacaciones</title>'
            + '<style>'
            + '@page { size: letter landscape; margin:0; }'
            + 'body { font-family: Arial, sans-serif; font-size:9pt; color: #000; margin:0; padding:0; }'
            + '.header-container { width:100%; border: 0.0625rem solid #000; border-collapse: collapse; margin-bottom:0.5rem; }'
            + '.header-container td { border: 0.0625rem solid #000; padding:0.35rem 0.5rem; vertical-align: middle; }'
            + '.logo-cell { width:3.75rem; text-align: center; }'
            + '.title-cell { text-align: center; font-weight: bold; font-size:12pt; }'
            + '.meta-cell { font-size:8pt; width:11.875rem; }'
            + '.main-table { border-collapse: collapse; margin-top:0.375rem; table-layout: auto; width:100%; font-size:8pt; }'
            + '.main-table th { background-color: #0891b2; color: #ffffff; font-weight: bold; padding:0.22rem 0.25rem; border: 0.0625rem solid #000; text-align: right; -webkit-print-color-adjust: exact; }'
            + '.main-table th[colspan] { text-align: center; }'
            + '.main-table td { border: 0.0625rem solid #000; padding:0.15rem 0.3rem; text-align: right; }'
            + '.main-table td:first-child { text-align: left; }'
            + cssExtra
            + '.total-row { background-color: #f0f4f8; font-weight: bold; }'
            + '.total-row td { border-top: 0.125rem solid #000; color: #0e7490; }'
            + '.info-line { text-align: center; margin:0.1rem 0; }'
            + '.sig-line { border-top: 0.0625rem solid #000; width:90%; margin:2rem auto 0.3125rem auto; }'
            + '.footer-info { margin-top:0.9375rem; font-size:8pt; color: #666; text-align: center; border-top: 0.5pt solid #eee; padding-top:0.3125rem; }'
            + '.filtro-info { background-color: #f8f9fa; font-weight: bold; color: #0e7490; padding:0.25rem 0.625rem; border-radius: 0.1875rem; display: inline-block; }'
            + '.page-sheet { width:279.4mm; height:215.9mm; padding:8mm 8mm 16mm 8mm; box-sizing:border-box; position:relative; overflow:hidden; background:#fff; page-break-after:always; break-after:page; margin:0.5rem auto; box-shadow:0 2px 8px rgba(0,0,0,0.18); }'
            + '.page-sheet.last { page-break-after:auto; break-after:auto; }'
            + '.page-sheet .main-table { width:100%; }'
            + '.print-footer { position:absolute; bottom:5mm; left:8mm; right:8mm; display:flex; justify-content:space-between; align-items:center; gap:0.75rem; border-top:0.0625rem solid #bbb; padding-top:0.25rem; font-size:7.5pt; color:#555; }'
            + '.print-footer .pf-center { flex:1; text-align:center; }'
            + '.print-footer .pf-right { text-align:right; white-space:nowrap; font-weight:bold; }'
            + '@media print { .no-print { display: none !important; } .page-sheet { margin:0 !important; box-shadow:none !important; height:100vh; } }'
            + '</style></head><body>' + PRINT_TOOLBAR_HTML
            + '<div id="pgRoot" style="width:279.4mm;padding:8mm 8mm 16mm 8mm;box-sizing:border-box;">'
            + '<div id="pgHeader">'
            + '<table class="header-container"><tr>'
            + '<td class="logo-cell">' + (logoBase64 ? '<img src="' + logoBase64 + '" width="50">' : '') + '</td>'
            + '<td class="title-cell">SUBMAYOR DE VACACIONES<br><span style="font-size:10pt;">' + listadoEscapeHtml((nombreEmpresa || '').toUpperCase()) + '</span></td>'
            + '<td class="meta-cell"><strong>Emisión:</strong> ' + fechaHora + '<br><strong>REEUP:</strong> ' + listadoEscapeHtml(reeup) + '<br><strong>NIT:</strong> ' + listadoEscapeHtml(nitEmpresa) + '</td>'
            + '</tr></table>'
            + '<div class="info-line"><span class="filtro-info">PERÍODO: ' + listadoEscapeHtml(vacPeriodoTexto()) + '</span> &nbsp; <span class="filtro-info">TRABAJADOR: ' + listadoEscapeHtml(vacTrabajadorTexto()) + '</span></div>'
            + (filtros ? '<div class="info-line"><span class="filtro-info">' + listadoEscapeHtml(filtros) + '</span></div>' : '')
            + '</div>'
            + '<table class="main-table" id="pgTable">' + vacTablaReporteHtml() + '</table>'
            + '<div id="pgSig" style="margin-top:2.5rem;">' + firmasHtml('<div class="sig-line"></div>') + '</div>'
            + '</div>'
            + '</body></html>'
        );
        win.document.close();
        paginarImpresion(win.document, {
            rootSel: '#pgRoot',
            headerSel: '#pgHeader',
            tableSel: '#pgTable',
            sigSel: '#pgSig',
            footerLeft: (nombreEmpresa || '').toUpperCase() + ' - SUBMAYOR DE VACACIONES',
            footerCenter: pieDocumento(),
            padTop: 8, padBot: 14, footH: 0, safety: 3, tableTop: 4, tableBottom: 4
        });
    }

    function vacNombreArchivo(extension) {
        var anio = vacAnioActivo() || 'rango';
        var sufijo = anio + (Number(vacMesActivo()) > 0 ? '-' + String(vacMesActivo()).padStart(2, '0') : '_TODOS');
        var quien = 'Todos';
        if (vacDatos && vacDatos.modo === 'mensual' && vacDatos.trabajador) {
            quien = vacDatos.trabajador.nombre_completo;
        } else if (vacVisibles.length === 1) {
            quien = vacVisibles[0].nombre_completo;
        }
        return 'Submayor_Vacaciones_' + String(quien || 'Todos').replace(/[^A-Za-z0-9]+/g, '_') + '_' + sufijo + '.' + extension;
    }

    function vacExportarXls() {
        var now = new Date();
        var fechaHora = now.toLocaleDateString('es-ES') + ' - ' + now.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
        var numCols = (vacDatos.modo === 'mensual') ? 8 : 11;
        var filtros = vacFiltrosTexto();
        var tabla = '<table border="1">';
        tabla += '<tr><th colspan="' + numCols + '" style="text-align:center;font-size:0.875rem;">SUBMAYOR DE VACACIONES</th></tr>'
            + '<tr><td colspan="' + numCols + '" style="text-align:center;font-weight:bold;font-size:0.75rem;">' + listadoEscapeHtml((nombreEmpresa || '').toUpperCase()) + '</td></tr>'
            + '<tr><td colspan="' + numCols + '"><b>REEUP:</b> ' + listadoEscapeHtml(reeup) + '</td></tr>'
            + '<tr><td colspan="' + numCols + '"><b>NIT:</b> ' + listadoEscapeHtml(nitEmpresa) + '</td></tr>'
            + '<tr><td colspan="' + numCols + '"><b>Emisión:</b> ' + fechaHora + '</td></tr>'
            + '<tr><td colspan="' + numCols + '"><b>PERÍODO:</b> ' + listadoEscapeHtml(vacPeriodoTexto()) + '</td></tr>'
            + '<tr><td colspan="' + numCols + '"><b>TRABAJADOR:</b> ' + listadoEscapeHtml(vacTrabajadorTexto()) + '</td></tr>';
        if (filtros) tabla += '<tr><td colspan="' + numCols + '"><b>FILTROS:</b> ' + listadoEscapeHtml(filtros) + '</td></tr>';
        tabla += '<thead>' + vacCabeceraHtml(false) + '</thead>'
            + '<tbody>' + vacVisibles.map(vacFilaHtml).join('') + '</tbody>'
            + (vacPieMostrar() ? '<tfoot><tr>' + vacPieCeldas(true) + '</tr></tfoot>' : '')
            + '</table>';
        tabla += firmasHtml('<br><br><br><br>_____________________________________')
            + '<p style="font-size:8pt;color:#666;text-align:center;margin-top:0.9375rem;">' + pieDocumento() + '</p>';
        listadoDescargar(tabla, vacNombreArchivo('xls'), 'application/vnd.ms-excel;charset=utf-8');
    }

    function vacExportarCsv() {
        var num = function (v) { return parseFloat(v || 0).toFixed(2); };
        var filas = [];
        filas.push('SUBMAYOR DE VACACIONES');
        filas.push('EMPRESA,' + '"' + (nombreEmpresa || '') + '"');
        filas.push('REEUP,' + '"' + (reeup || '') + '"');
        filas.push('NIT,' + '"' + (nitEmpresa || '') + '"');
        filas.push('PERÍODO,' + '"' + vacPeriodoTexto() + '"');
        filas.push('TRABAJADOR,' + '"' + vacTrabajadorTexto() + '"');
        var filtros = vacFiltrosTexto();
        if (filtros) filas.push('FILTROS,' + '"' + filtros + '"');
        filas.push('');
        var t = vacTotales();
        if (vacDatos.modo === 'mensual') {
            filas.push('MES,ACUMULADAS,DISFRUTADAS,LIQUIDACION DIAS,LIQUIDACION IMPORTE,AJUSTES,SALDO TOTAL DIAS,SALDO TOTAL IMPORTE');
            vacVisibles.forEach(function (f) {
                filas.push('"' + (f.mes_nombre || '') + '",' + num(f.acumuladas) + ',' + num(f.disfrutadas) + ','
                    + num(f.liquidadas) + ',' + num(f.importe_liquidadas) + ','
                    + num(f.ajustes) + ',' + num(f.saldo_dias) + ',' + num(f.importe));
            });
            filas.push('"TOTAL DEL AÑO",' + num(t.acum) + ',' + num(t.disf) + ',' + num(t.liq) + ',' + num(t.impLiq) + ','
                + num(t.ajus) + ',' + num(t.fin) + ',' + num(t.imp));
        } else {
            filas.push('NO. EXP.,NOMBRE,CARNE,SALDO INICIAL,ACUMULADAS,DISFRUTADAS,LIQUIDACION DIAS,LIQUIDACION IMPORTE,AJUSTES,SALDO TOTAL DIAS,SALDO TOTAL IMPORTE');
            vacVisibles.forEach(function (f) {
                filas.push('"' + (f.codigo || '') + '","' + (f.nombre_completo || '') + '","' + (f.ci || '') + '",'
                    + num(f.saldo_inicial) + ',' + num(f.acumuladas) + ',' + num(f.disfrutadas) + ','
                    + num(f.liquidadas) + ',' + num(f.importe_liquidadas) + ','
                    + num(f.ajustes) + ',' + num(f.saldo_final) + ',' + num(f.importe));
            });
            filas.push('"TOTAL GENERAL",,,' + num(t.ini) + ',' + num(t.acum) + ',' + num(t.disf) + ','
                + num(t.liq) + ',' + num(t.impLiq) + ','
                + num(t.ajus) + ',' + num(t.fin) + ',' + num(t.imp));
        }
        listadoDescargar(filas.join('\r\n'), vacNombreArchivo('csv'), 'text/csv;charset=utf-8');
    }

    function vacExportarTxt() {
        function padRight(s, n) { s = String(s || ''); return s.length >= n ? s : s + ' '.repeat(n - s.length); }
        function padLeft(s, n) { s = String(s || ''); return s.length >= n ? s : ' '.repeat(n - s.length) + s; }
        var lineas = [];
        lineas.push('====================================================================================================');
        lineas.push('                                       SUBMAYOR DE VACACIONES');
        lineas.push('====================================================================================================');
        lineas.push('Empresa: ' + nombreEmpresa);
        lineas.push('PERÍODO: ' + vacPeriodoTexto());
        lineas.push('TRABAJADOR: ' + vacTrabajadorTexto());
        var filtros = vacFiltrosTexto();
        if (filtros) lineas.push('FILTROS: ' + filtros);
        lineas.push('----------------------------------------------------------------------------------------------------');
        var t = vacTotales();
        if (vacDatos.modo === 'mensual') {
            lineas.push(padRight('MES', 16) + padLeft('ACUMULADAS', 13) + padLeft('DISFRUTADAS', 13)
                + padLeft('LIQ. DIAS', 11) + padLeft('LIQ. IMPORTE', 15)
                + padLeft('AJUSTES', 11) + padLeft('SALDO TOTAL', 13) + padLeft('IMPORTE', 15));
            lineas.push('----------------------------------------------------------------------------------------------------');
            vacVisibles.forEach(function (f) {
                lineas.push(padRight(f.mes_nombre || '', 16) + padLeft(listadoFormatoNumero(f.acumuladas), 13) + padLeft(listadoFormatoNumero(f.disfrutadas), 13)
                    + padLeft(listadoFormatoNumero(f.liquidadas), 11) + padLeft(listadoFormatoNumero(f.importe_liquidadas), 15)
                    + padLeft(listadoFormatoNumero(f.ajustes), 11) + padLeft(listadoFormatoNumero(f.saldo_dias), 13) + padLeft(listadoFormatoNumero(f.importe), 15));
            });
            lineas.push('----------------------------------------------------------------------------------------------------');
            lineas.push(padRight('TOTAL DEL AÑO', 16) + padLeft(listadoFormatoNumero(t.acum), 13) + padLeft(listadoFormatoNumero(t.disf), 13)
                + padLeft(listadoFormatoNumero(t.liq), 11) + padLeft(listadoFormatoNumero(t.impLiq), 15)
                + padLeft(listadoFormatoNumero(t.ajus), 11) + padLeft(listadoFormatoNumero(t.fin), 13) + padLeft(listadoFormatoNumero(t.imp), 15));
        } else {
            lineas.push(padRight('No. Exp.', 9) + padRight('NOMBRE DEL TRABAJADOR', 30) + padRight('CARNÉ', 11)
                + padLeft('SALDO INI', 11) + padLeft('ACUMULADAS', 11) + padLeft('DISFRUTADAS', 11)
                + padLeft('LIQ. DIAS', 10) + padLeft('LIQ. IMPORTE', 13)
                + padLeft('AJUSTES', 10) + padLeft('SALDO TOTAL', 12) + padLeft('IMPORTE', 14));
            lineas.push('----------------------------------------------------------------------------------------------------');
            vacVisibles.forEach(function (f) {
                lineas.push(padRight(f.codigo || 'S/C', 9) + padRight(f.nombre_completo, 30) + padRight(f.ci || 'S/CI', 11)
                    + padLeft(listadoFormatoNumero(f.saldo_inicial), 11) + padLeft(listadoFormatoNumero(f.acumuladas), 11)
                    + padLeft(listadoFormatoNumero(f.disfrutadas), 11)
                    + padLeft(listadoFormatoNumero(f.liquidadas), 10) + padLeft(listadoFormatoNumero(f.importe_liquidadas), 13)
                    + padLeft(listadoFormatoNumero(f.ajustes), 10) + padLeft(listadoFormatoNumero(f.saldo_final), 12)
                    + padLeft(listadoFormatoNumero(f.importe), 14));
            });
            lineas.push('----------------------------------------------------------------------------------------------------');
            lineas.push(padRight('TOTALES', 9) + padRight('(' + vacVisibles.length + ' trabajadores)', 30) + padRight('', 11)
                + padLeft(listadoFormatoNumero(t.ini), 11) + padLeft(listadoFormatoNumero(t.acum), 11)
                + padLeft(listadoFormatoNumero(t.disf), 11)
                + padLeft(listadoFormatoNumero(t.liq), 10) + padLeft(listadoFormatoNumero(t.impLiq), 13)
                + padLeft(listadoFormatoNumero(t.ajus), 10) + padLeft(listadoFormatoNumero(t.fin), 12)
                + padLeft(listadoFormatoNumero(t.imp), 14));
        }
        lineas.push('====================================================================================================');
        listadoDescargar(lineas.join('\r\n'), vacNombreArchivo('txt'), 'text/plain;charset=utf-8');
    }

    function vacExportarDocx() {
        var now = new Date();
        var fechaHora = now.toLocaleDateString('es-ES') + ' - ' + now.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
        var filtros = vacFiltrosTexto();
        var contenido = '<div class="WordSection1 Section1">'
            + '<table border="1" cellspacing="0" cellpadding="4" style="border-collapse:collapse;width:100%;">'
            + '<tr>'
            + '<td style="width:3.75rem;text-align:center;">' + (logoBase64 ? '<img src="' + logoBase64 + '" width="34" height="41" style="width:0.9cm;height:1.08cm;">' : '') + '</td>'
            + '<td style="text-align:center;font-weight:bold;font-size:0.875rem;">SUBMAYOR DE VACACIONES<br><span style="font-size:0.6875rem;font-weight:normal;">' + listadoEscapeHtml((nombreEmpresa || '').toUpperCase()) + '</span></td>'
            + '<td style="width:11.875rem;font-size:8pt;"><b>Emisión:</b> ' + fechaHora + '<br><b>REEUP:</b> ' + listadoEscapeHtml(reeup) + '<br><b>NIT:</b> ' + listadoEscapeHtml(nitEmpresa) + '</td>'
            + '</tr></table>'
            + '<p style="text-align:center;"><b>PERÍODO:</b> ' + listadoEscapeHtml(vacPeriodoTexto()) + '</p>'
            + '<p><b>TRABAJADOR:</b> ' + listadoEscapeHtml(vacTrabajadorTexto()) + '</p>'
            + (filtros ? '<p><b>FILTROS:</b> ' + listadoEscapeHtml(filtros) + '</p>' : '')
            + '<table border="1" cellspacing="0" cellpadding="4" style="border-collapse:collapse;width:auto;margin:0 auto;">'
            + '<thead>' + vacCabeceraHtml(false) + '</thead>'
            + '<tbody>' + vacVisibles.map(vacFilaHtml).join('') + '</tbody>'
            + (vacPieMostrar() ? '<tfoot><tr style="background:#eee;">' + vacPieCeldas(true) + '</tr></tfoot>' : '')
            + '</table>';
        contenido += firmasHtml('<p style="margin-top:2.5rem;border-top:0.0625rem solid #000;width:90%;margin-left:auto;margin-right:auto;"></p>')
            + '<p style="font-size:8pt;color:#666;text-align:center;margin-top:0.9375rem;">' + pieDocumento() + '</p>'
            + '</div>';
        var html = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40"><head><meta charset="utf-8"><title>Submayor de Vacaciones</title><!--[if gte mso 9]><xml><w:WordDocument><w:View>Print</w:View><w:Zoom>100</w:Zoom><w:DoNotOptimizeForBrowser/></w:WordDocument></xml><![endif]--><style>@page Section1 { size:11in 8.5in; margin:0.5in; mso-header-margin:0.5in; mso-footer-margin:0.5in; } div.Section1 { page:Section1; } img { width:0.9cm !important; height:1.08cm !important; }</style></head><body>' + contenido + '</body></html>';
        listadoDescargar(html, vacNombreArchivo('doc'), 'application/msword;charset=utf-8');
    }

    function vacExportarPdf() {
        var esMensual = (vacDatos.modo === 'mensual');
        var numCols = esMensual ? 8 : 11;
        var filtros = vacFiltrosTexto();
        var body = [];
        if (esMensual) {
            body.push([
                { text: 'MES', style: 'tableHeader' },
                { text: 'ACUMULADAS', style: 'tableHeader', alignment: 'right' },
                { text: 'DISFRUTADAS', style: 'tableHeader', alignment: 'right' },
                { text: 'LIQUIDACIÓN (DÍAS)', style: 'tableHeader', alignment: 'right' },
                { text: 'LIQUIDACIÓN (IMPORTE)', style: 'tableHeader', alignment: 'right' },
                { text: 'AJUSTES', style: 'tableHeader', alignment: 'right' },
                { text: 'SALDO TOTAL (DÍAS)', style: 'tableHeader', alignment: 'right' },
                { text: 'SALDO TOTAL (IMPORTE)', style: 'tableHeader', alignment: 'right' }
            ]);
            vacVisibles.forEach(function (f) {
                body.push([
                    { text: f.mes_nombre || '' },
                    { text: listadoFormatoNumero(f.acumuladas), alignment: 'right' },
                    { text: listadoFormatoNumero(f.disfrutadas), alignment: 'right' },
                    { text: listadoFormatoNumero(f.liquidadas), alignment: 'right' },
                    { text: listadoFormatoNumero(f.importe_liquidadas), alignment: 'right' },
                    { text: listadoFormatoNumero(f.ajustes), alignment: 'right' },
                    { text: listadoFormatoNumero(f.saldo_dias), alignment: 'right' },
                    { text: listadoFormatoNumero(f.importe), alignment: 'right' }
                ]);
            });
        } else {
            body.push([
                { text: 'No. Exp.', style: 'tableHeader' },
                { text: 'NOMBRE DEL TRABAJADOR', style: 'tableHeader' },
                { text: 'CARNÉ', style: 'tableHeader' },
                { text: 'SALDO INICIAL', style: 'tableHeader', alignment: 'right' },
                { text: 'ACUMULADAS', style: 'tableHeader', alignment: 'right' },
                { text: 'DISFRUTADAS', style: 'tableHeader', alignment: 'right' },
                { text: 'LIQUIDACIÓN (DÍAS)', style: 'tableHeader', alignment: 'right' },
                { text: 'LIQUIDACIÓN (IMPORTE)', style: 'tableHeader', alignment: 'right' },
                { text: 'AJUSTES', style: 'tableHeader', alignment: 'right' },
                { text: 'SALDO TOTAL (DÍAS)', style: 'tableHeader', alignment: 'right' },
                { text: 'SALDO TOTAL (IMPORTE)', style: 'tableHeader', alignment: 'right' }
            ]);
            vacVisibles.forEach(function (f) {
                body.push([
                    { text: f.codigo || 'S/C' },
                    { text: f.nombre_completo || '' },
                    { text: f.ci || 'S/CI' },
                    { text: listadoFormatoNumero(f.saldo_inicial), alignment: 'right' },
                    { text: listadoFormatoNumero(f.acumuladas), alignment: 'right' },
                    { text: listadoFormatoNumero(f.disfrutadas), alignment: 'right' },
                    { text: listadoFormatoNumero(f.liquidadas), alignment: 'right' },
                    { text: listadoFormatoNumero(f.importe_liquidadas), alignment: 'right' },
                    { text: listadoFormatoNumero(f.ajustes), alignment: 'right' },
                    { text: listadoFormatoNumero(f.saldo_final), alignment: 'right' },
                    { text: listadoFormatoNumero(f.importe), alignment: 'right' }
                ]);
            });
        }
        if (vacPieMostrar()) {
            var t = vacTotales();
            var filaTotal = [{ text: t.etiqueta, bold: true, fillColor: '#f0f4f8' }];
            if (esMensual) {
                filaTotal.push(
                    { text: listadoFormatoNumero(t.acum), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.disf), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.liq), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.impLiq), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.ajus), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.fin), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.imp), bold: true, alignment: 'right', fillColor: '#f0f4f8' }
                );
            } else {
                filaTotal.push(
                    { text: '', fillColor: '#f0f4f8' },
                    { text: '', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.ini), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.acum), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.disf), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.liq), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.impLiq), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.ajus), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.fin), bold: true, alignment: 'right', fillColor: '#f0f4f8' },
                    { text: listadoFormatoNumero(t.imp), bold: true, alignment: 'right', fillColor: '#f0f4f8' }
                );
            }
            body.push(filaTotal);
        }

        var docDefinition = {
            pageSize: 'LETTER',
            pageOrientation: 'landscape',
            pageMargins: [30, 30, 30, 40],
            content: [
                {
                    table: {
                        widths: [50, '*', 160],
                        body: [[
                            logoBase64 ? { image: logoBase64, width: 40, alignment: 'center' } : { text: '' },
                            { stack: [
                                { text: 'SUBMAYOR DE VACACIONES', fontSize: 12, bold: true, alignment: 'center' },
                                { text: (nombreEmpresa || '').toUpperCase(), fontSize: 9, alignment: 'center', margin: [0, 2, 0, 0] }
                            ]},
                            { stack: [
                                { text: 'Emisión: ' + new Date().toLocaleDateString('es-ES') + ' - ' + new Date().toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true }), fontSize: 8, alignment: 'right' },
                                { text: 'REEUP: ' + (reeup || ''), fontSize: 8, alignment: 'right' },
                                { text: 'NIT: ' + (nitEmpresa || ''), fontSize: 8, alignment: 'right' }
                            ]}
                        ]]
                    },
                    layout: 'noBorders',
                    margin: [0, 0, 0, 10]
                },
                { text: 'PERÍODO: ' + vacPeriodoTexto(), fontSize: 10, bold: true, margin: [0, 4, 0, 2] },
                { text: 'TRABAJADOR: ' + vacTrabajadorTexto(), fontSize: 10, bold: true, margin: [0, 0, 0, 2] }
            ].concat(filtros ? [{ text: 'FILTROS: ' + filtros, fontSize: 9, margin: [0, 0, 0, 8] }] : [{ text: '', margin: [0, 0, 0, 8] }]).concat([
                {
                    columns: [
                        { width: '*', text: '' },
                        {
                            width: 'auto',
                            table: {
                                headerRows: 1,
                                widths: Array.apply(null, Array(numCols)).map(function () { return '*'; }),
                                body: body
                            },
                            layout: { fillColor: function (rowIndex) { return rowIndex === 0 ? '#0891b2' : null; } }
                        },
                        { width: '*', text: '' }
                    ]
                },
                { text: '', margin: [0, 22, 0, 0] },
                {
                    columns: [
                        { width: '*', stack: [ { text: 'Elaborado por:', bold: true, fontSize: 9 }, { text: (especialistaNominas || '').toUpperCase(), bold: true, fontSize: 8, margin: [0, 30, 0, 0] }, { canvas: [{ type: 'line', x1: 0, y1: 0, x2: 130, y2: 0, lineWidth: 0.7 }] }, { text: 'Especialista de Nóminas', fontSize: 7.5, color: '#444444', margin: [0, 2, 0, 0] } ] },
                        { width: '*', stack: [ { text: 'Revisado por:', bold: true, fontSize: 9 }, { text: (especialistaGestion || '').toUpperCase(), bold: true, fontSize: 8, margin: [0, 30, 0, 0] }, { canvas: [{ type: 'line', x1: 0, y1: 0, x2: 130, y2: 0, lineWidth: 0.7 }] }, { text: 'Especialista en Gestión Económica', fontSize: 7.5, color: '#444444', margin: [0, 2, 0, 0] } ] },
                        { width: '*', stack: [ { text: 'Aprobado por:', bold: true, fontSize: 9 }, { text: (jefeProyecto || '').toUpperCase(), bold: true, fontSize: 8, margin: [0, 30, 0, 0] }, { canvas: [{ type: 'line', x1: 0, y1: 0, x2: 130, y2: 0, lineWidth: 0.7 }] }, { text: 'Director de Proyecto', fontSize: 7.5, color: '#444444', margin: [0, 2, 0, 0] } ] },
                        { width: '*', stack: [ { text: 'Contabilizado por:', bold: true, fontSize: 9 }, { text: '', margin: [0, 30, 0, 0] }, { canvas: [{ type: 'line', x1: 0, y1: 0, x2: 130, y2: 0, lineWidth: 0.7 }] }, { text: 'Área Contable y Financiera', fontSize: 7.5, color: '#444444', margin: [0, 2, 0, 0] } ] }
                    ]
                }
            ]),
            styles: { tableHeader: { color: '#ffffff', bold: true } },
            footer: function (currentPage, pageCount) {
                return { text: pieDocumento() + '   Página ' + currentPage + ' de ' + pageCount, fontSize: 7, color: '#666', alignment: 'center', margin: [0, 10, 0, 0] };
            }
        };
        pdfMake.createPdf(docDefinition).download(vacNombreArchivo('pdf'));
    }

    function vacExportar(tipo) {
        if (!vacDatos || !vacVisibles.length) { listadoSwalError('Primero genere el reporte.'); return; }
        if (tipo === 'xls') vacExportarXls();
        else if (tipo === 'csv') vacExportarCsv();
        else if (tipo === 'txt') vacExportarTxt();
        else if (tipo === 'docx') vacExportarDocx();
        else if (tipo === 'pdf') vacExportarPdf();
    }

    // ----------------------------------------------------------
    // Eventos de la vista de Vacaciones
    // ----------------------------------------------------------
    $('#vacBtnGenerar').addEventListener('click', function () { vacGenerar(); });
    $('#vacBtnGenerarTrab').addEventListener('click', function () { vacGenerar(); });
    $('#vacBtnLimpiar').addEventListener('click', function () { vacLimpiarFiltros(); });
    $('#vacBtnVerTodos').addEventListener('click', function () {
        vacLimpiarFiltros();
        var actual = String(new Date().getFullYear());
        var sel = $('#vacAnio');
        if (sel.querySelector('option[value="' + actual + '"]')) sel.value = actual;
        vacActualizarBotones();
        vacGenerar();
    });
    $('#vacBtnToggleFiltros').addEventListener('click', function () {
        var cuerpo = $('#vacFiltrosCuerpo');
        cuerpo.classList.toggle('colapsado');
        $('#vacChevronFiltros').className = cuerpo.classList.contains('colapsado') ? 'fas fa-chevron-down' : 'fas fa-chevron-up';
    });
    ['vacAnio', 'vacAnioTrab', 'vacDesde', 'vacHasta'].forEach(function (id) {
        document.getElementById(id).addEventListener('change', vacActualizarBotones);
    });
    ['vacExcedidas', 'vacEstado', 'vacSaldoFiltro', 'vacSoloBajas'].forEach(function (id) {
        document.getElementById(id).addEventListener('change', function () {
            if (!vacDatos) return;
            vacPintar();
            if (vacVisibles.length) vacRender();
        });
    });
    $('#vacRepCabecera').addEventListener('click', function (e) {
        var th = e.target.closest('th[data-key]');
        if (!th) return;
        var clave = th.getAttribute('data-key');
        if (vacOrden.col === clave) vacOrden.dir = -vacOrden.dir;
        else { vacOrden.col = clave; vacOrden.dir = 1; }
        if (!vacDatos) return;
        vacPintar();
        if (vacVisibles.length) vacRender();
    });
    $('#btnImprimirVac').addEventListener('click', function (e) { e.preventDefault(); vacImprimir(); });
    $('#btnExportarVac').addEventListener('click', function (e) {
        e.preventDefault();
        $('#vacMenuExportar').classList.toggle('abierto');
    });
    document.querySelectorAll('[data-export-vac]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            $('#vacMenuExportar').classList.remove('abierto');
            vacExportar(a.getAttribute('data-export-vac'));
        });
    });

    // Paginación de los resultados en pantalla (la impresión/exports usan los datos completos)
    paginarBind('pagListado', pagCfgListado, function () { if (datosActual) listadoRender(); });
    paginarBind('pagVac', pagCfgVac, function () { if (vacDatos && vacVisibles.length) vacRender(); });

    // Inicio
    listadoCargarAnios();

    if (INICIAL.suTipo === 'trabajador' && trabajadoresTodos.length) {
        listadoSeleccionarTrabajador(trabajadoresTodos[0]);
        var inpBuscar = $('#listadoBuscarTrabajador');
        inpBuscar.readOnly = true;
        inpBuscar.style.opacity = 0.85;
        var btnLista = $('#listadoBtnLista');
        if (btnLista) btnLista.style.display = 'none';
        var btnLimpiar = $('#listadoLimpiarTrabajador');
        if (btnLimpiar) btnLimpiar.style.display = 'none';
        var avisoTrabajador = document.getElementById('suAvisoTrabajador');
        if (avisoTrabajador) avisoTrabajador.style.display = 'flex';
        // Misma lógica en la vista de Vacaciones: solo su propio registro.
        var vacAviso = $('#vacAvisoTrabajador');
        if (vacAviso) vacAviso.style.display = 'flex';
        $('#vacFilaSimple').style.display = '';
        $('#vacCardFiltros').style.display = 'none';
    } else {
        $('#vacFilaSimple').style.display = 'none';
        $('#vacCardFiltros').style.display = '';
        var vacAviso2 = $('#vacAvisoTrabajador');
        if (vacAviso2) vacAviso2.style.display = 'none';
    }
})();
</script>

<!-- Modales informativos del footer (contenido idéntico a includes/footer.php) -->
<script>
var CONTENIDO_MODALES_FOOTER = {
    iso: {
        icono: 'fa-shield-halved',
        titulo: 'Certificación NC-ISO/IEC 27001',
        sub: 'Seguridad de la información · Datos protegidos',
        html: '<h4>¿Qué es la norma ISO/IEC 27001?</h4>' +
            '<p>La ISO/IEC 27001 es la norma más conocida del mundo para sistemas de gestión de la seguridad de la información (SGSI). Esta norma define los requisitos que debe cumplir un SGSI.</p>' +
            '<p>La norma ISO/IEC 27001 proporciona a las empresas de cualquier tamaño y de todos los sectores orientaciones para establecer, implantar, mantener y mejorar de manera continua un sistema de gestión de la seguridad de la información.</p>' +
            '<p>La conformidad con la ISO/IEC 27001 implica que una organización o empresa ha implantado un sistema para gestionar los riesgos relacionados con la seguridad de los datos que posee o maneja, y que este sistema respeta todas las buenas prácticas y principios contemplados en esta Norma Internacional.</p>' +
            '<h4>¿Por qué es importante la norma ISO/IEC 27001?</h4>' +
            '<p>Con el aumento de la ciberdelincuencia y la aparición constante de nuevas amenazas, puede parecer difícil o incluso imposible gestionar los riesgos cibernéticos. La ISO/IEC 27001 ayuda a las organizaciones a ser conscientes de dichos riesgos y a identificar y abordar los puntos débiles de forma proactiva.</p>' +
            '<p>La norma promueve un enfoque integral de la seguridad que abarca a las personas, las políticas y la tecnología, siendo una herramienta clave para la gestión de riesgos, la resiliencia cibernética y la excelencia operativa.</p>'
    },
    infra: {
        icono: 'fa-server',
        titulo: 'Infraestructura Local 100%',
        sub: 'Sin conexión a servicios externos · Soberanía total',
        html: '<h4>¿Qué significa Infraestructura Local 100%?</h4>' +
            '<p>Todo el sistema se ejecuta de forma íntegra dentro de la red o infraestructura de su institución. No se depende de servidores, servicios ni plataformas externas para su funcionamiento.</p>' +
            '<p>La base de datos, la lógica de negocio y los datos de los trabajadores residen en su propio servidor, bajo su control absoluto y con plena disponibilidad incluso sin conexión a internet.</p>' +
            '<h4>Ventajas de la infraestructura local</h4>' +
            '<p><b>Soberanía total:</b> los datos nunca salen de su organización ni son procesados por terceros.</p>' +
            '<p><b>Independencia:</b> no depende de la disponibilidad de servicios externos ni de planes de pago por suscripción.</p>' +
            '<p><b>Latencia mínima:</b> al operar en red local, las operaciones son más rápidas y fiables.</p>' +
            '<p><b>Privacidad:</b> al no haber conexiones externas, se elimina la exposición de información sensible a internet.</p>'
    },
    opensource: {
        icono: 'fa-code-branch',
        titulo: 'Open Source · Shareware <?php echo htmlspecialchars(SITE_VERSION, ENT_QUOTES, 'UTF-8'); ?>',
        sub: 'Código abierto · Sin fines de lucro · Libre distribución',
        html: '<h4>Software Libre y de Código Abierto</h4>' +
            '<p>Este sistema es de código abierto: puede estudiarse, usarse y distribuirse libremente. Su filosofía promueve la transparencia, la colaboración y la mejora continua por parte de la comunidad.</p>' +
            '<h4>Modelo Shareware</h4>' +
            '<p>El modelo shareware permite evaluar y utilizar el sistema sin fines de lucro. Se fomenta la libre distribución para que cada institución pueda beneficiarse de la herramienta.</p>' +
            '<h4>Compromisos del proyecto</h4>' +
            '<p><b>Sin fines de lucro:</b> el desarrollo persigue el beneficio colectivo, no la comercialización.</p>' +
            '<p><b>Libre distribución:</b> puede copiarse y compartirse respetando su licencia.</p>' +
            '<p><b>Transparencia:</b> el código es auditable por cualquier especialista que lo requiera.</p>'
    },
    auditable: {
        icono: 'fa-chart-line',
        titulo: 'Auditable y Transparente',
        sub: 'Traza completa · Cumplimiento normativo',
        html: '<h4>¿Qué es un sistema auditable?</h4>' +
            '<p>Un sistema auditable registra de forma fiable cada operación realizada, permitiendo reconstruir el historial completo de acciones sobre los datos y demostrar su integridad ante cualquier revisión interna o externa.</p>' +
            '<h4>Traza completa</h4>' +
            '<p>Queda constancia de quién realizó cada operación, cuándo y qué cambios se efectuaron sobre los registros de nóminas, trabajadores y configuraciones, garantizando la trazabilidad total del proceso.</p>' +
            '<h4>Cumplimiento normativo</h4>' +
            '<p>El sistema está alineado con la normativa laboral y contable vigente en el país (Ley 189/2026, Código de Trabajo, y disposiciones complementarias), facilitando la conciliación, la fiscalización y la rendición de cuentas.</p>' +
            '<p><b>Transparencia:</b> cada resultado se sustenta en datos verificables y reproducibles, lo que refuerza la confianza en los procesos de pago y control.</p>'
    }
};

function abrirModalISO27001() { abrirModalFooter('iso'); }
function abrirModalFooter(tipo) {
    var cfg = CONTENIDO_MODALES_FOOTER[tipo] || CONTENIDO_MODALES_FOOTER.iso;
    document.getElementById('modalISOIcon').className = 'fas ' + cfg.icono + ' tt-icono';
    document.getElementById('modalISOTitulo').textContent = cfg.titulo;
    document.getElementById('modalISOSub').textContent = cfg.sub;
    document.getElementById('modalISOContenido').innerHTML = cfg.html;
    document.getElementById('modalISO27001').style.display = 'flex';
}
function cerrarModalISO27001() {
    document.getElementById('modalISO27001').style.display = 'none';
}
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') cerrarModalISO27001();
});
</script>

<!-- Tema oscuro de SweetAlert2 alineado al tema MAR (azul profundo) con acento CYAN -->
<script>
(function () {
    'use strict';
    var DARK_THEME = {
        background: '#101e38',
        color: '#dce8ff',
        confirmButtonColor: '#06b6d4',
        cancelButtonColor: '#243a5e',
        reverseButtons: true,
        backdrop: 'rgba(2, 6, 23, 0.78)'
    };
    var DARK_CUSTOM_CLASS = {
        popup: 'swal-dark-popup',
        title: 'swal-dark-title',
        htmlContainer: 'swal-dark-html',
        confirmButton: 'swal-dark-confirm',
        cancelButton: 'swal-dark-cancel'
    };
    function injectDarkCss() {
        var css =
            '.swal-dark-popup{border:1px solid rgba(6,182,212,0.35) !important;border-radius:16px !important;' +
            'backdrop-filter:blur(18px) !important;font-family:"Segoe UI",Tahoma,sans-serif;}' +
            '.swal-dark-title{color:#ffffff !important;}' +
            '.swal-dark-html{color:#dce8ff !important;}' +
            '.swal-dark-confirm,.swal-dark-cancel{border-radius:0.5rem !important;font-weight:600 !important;}';
        var style = document.createElement('style');
        style.textContent = css;
        document.head.appendChild(style);
    }
    function applyTheme() {
        if (!window.Swal || typeof Swal.fire !== 'function') return;
        injectDarkCss();
        var origFire = Swal.fire.bind(Swal);
        Swal.fire = function (arg) {
            var opts = (typeof arg === 'string') ? { title: arg } : (arg || {});
            var merged = Object.assign({}, DARK_THEME, opts);
            if (opts.customClass && typeof opts.customClass === 'object') {
                merged.customClass = Object.assign({}, DARK_CUSTOM_CLASS, opts.customClass);
            } else {
                merged.customClass = DARK_CUSTOM_CLASS;
            }
            return origFire(merged);
        };
    }
    applyTheme();
})();
</script>

<!-- Portal de acceso por clave + botón Salir -->
<script>
(function () {
    var EMPRESA = <?php echo json_encode(COMPANY_NAME, JSON_UNESCAPED_UNICODE); ?>;

    function escapar(t) {
        return String(t == null ? '' : t).replace(/[&<>"']/g, function(c) {
            return { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c];
        });
    }

    // ---------- Portal de acceso (si no hay sesión verificada) ----------
    if (!window.SU_AUTORIZADO) {
        var portal = document.getElementById('suGateOverlay');
        portal.classList.add('abierta');
        portal.style.display = 'flex'; // garantizado aunque falle la clase CSS
        document.body.style.overflow = 'hidden';
    }

    var input = document.getElementById('gateClave');
    var inputUsuario = document.getElementById('gateUsuario');
    var btn = document.getElementById('gateBtn');
    var modoAcceso = 'usuario';

    // ---------- Pestañas Usuario / Trabajador ----------
    var gateAlerta = document.getElementById('gateAlerta');
    var gateAlertaHtml = {
        'usuario': 'Introduzca su usuario y contraseña registrados en el sistema',
        'trabajador': 'Introduzca su número de expediente y su carné de identidad para poder acceder'
    };
    document.querySelectorAll('.gate-tab').forEach(function (tab) {
        tab.addEventListener('click', function () {
            modoAcceso = this.getAttribute('data-modo');
            document.querySelectorAll('.gate-tab').forEach(function (t) {
                var act = (t === tab);
                t.classList.toggle('activa', act);
                t.setAttribute('aria-selected', act ? 'true' : 'false');
            });
            document.getElementById('formAcceso').style.display = (modoAcceso === 'usuario') ? '' : 'none';
            document.getElementById('formAccesoTrabajador').style.display = (modoAcceso === 'trabajador') ? '' : 'none';
            gateAlerta.innerHTML = '<i class="fas ' + (modoAcceso === 'usuario' ? 'fa-user-shield' : 'fa-hard-hat') + '"></i> ' + gateAlertaHtml[modoAcceso];
            document.body.style.overflow = 'hidden';
            setTimeout(function () {
                (modoAcceso === 'trabajador'
                    ? document.getElementById('gateExpediente')
                    : inputUsuario).focus();
            }, 60);
        });
    });

    // Foco inicial en el campo de usuario
    if (!window.SU_AUTORIZADO) {
        setTimeout(function () { inputUsuario.focus(); }, 150);
    }

    // Enter en el formulario de usuario (dos campos, sin botón submit nativo)
    document.getElementById('formAcceso').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            if (this.requestSubmit) this.requestSubmit();
            else this.dispatchEvent(new Event('submit', { cancelable: true }));
        }
    });

    // Botón Consultar: envía el formulario del modo activo
    btn.addEventListener('click', function () {
        var form = (modoAcceso === 'trabajador')
            ? document.getElementById('formAccesoTrabajador')
            : document.getElementById('formAcceso');
        if (form.requestSubmit) form.requestSubmit();
        else form.dispatchEvent(new Event('submit', { cancelable: true }));
    });
    document.getElementById('formAccesoTrabajador').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            if (this.requestSubmit) this.requestSubmit();
            else this.dispatchEvent(new Event('submit', { cancelable: true }));
        }
    });

    document.getElementById('gateOjo').addEventListener('click', function () {
        var esPass = input.type === 'password';
        input.type = esPass ? 'text' : 'password';
        this.innerHTML = esPass ? '<i class="fas fa-eye-slash"></i>' : '<i class="fas fa-eye"></i>';
    });

    // Regresar al inicio del sitio
    document.getElementById('gateBtnInicio').addEventListener('click', function () {
        window.location.href = '../../index.php';
    });

    document.getElementById('formAcceso').addEventListener('submit', function (e) {
        e.preventDefault();
        var usuario = inputUsuario.value.trim();
        var clave = input.value;
        if (!usuario || !clave) {
            Swal.fire({
                icon: 'warning',
                title: 'Campos requeridos',
                html: 'Debe introducir su <strong>usuario</strong> y su <strong>contraseña</strong> para continuar.',
                confirmButtonText: '<i class="fas fa-check"></i> Entendido'
            });
            (usuario ? input : inputUsuario).focus();
            return;
        }
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Verificando...';
        fetch('api.php?accion=verificar_clave', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'usuario=' + encodeURIComponent(usuario) + '&clave=' + encodeURIComponent(clave)
        })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-unlock"></i> Consultar';
            if (d && d.success) {
                Swal.fire({
                    icon: 'success',
                    title: '¡Bienvenido!',
                    html: 'Bienvenido <strong style="color:#67e8f9; font-weight:800; letter-spacing:0.02em;">' + escapar(d.nombre) + '</strong>, va a acceder al Registro y control de salarios de trabajadores de:<br><strong>' + escapar(EMPRESA) + '</strong>.',
                    confirmButtonText: '<i class="fas fa-arrow-right"></i> Continuar',
                    allowOutsideClick: false,
                    allowEscapeKey: false
                }).then(function () { window.location.reload(); });
            } else {
                Swal.fire({
                    icon: 'error',
                    title: d && d.bloqueado ? 'Acceso bloqueado temporalmente' : 'No tiene acceso',
                    html: escapar(d && d.error) || 'El usuario o la contraseña no son correctos.',
                    confirmButtonText: '<i class="fas fa-check"></i> Entendido'
                }).then(function () { input.value = ''; input.focus(); });
            }
        })
        .catch(function () {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-unlock"></i> Consultar';
            Swal.fire({
                icon: 'error',
                title: 'Error de conexión',
                html: 'No se pudo contactar con el servidor. Intente nuevamente.',
                confirmButtonText: '<i class="fas fa-rotate-right"></i> Reintentar'
            });
        });
    });

    // ---------- Acceso por TRABAJADOR (expediente + carné de identidad) ----------
    var inputExp = document.getElementById('gateExpediente');
    var inputCI = document.getElementById('gateCI');

    document.getElementById('formAccesoTrabajador').addEventListener('submit', function (e) {
        e.preventDefault();
        var expediente = inputExp.value.trim();
        var ci = inputCI.value.trim();
        if (!expediente || !ci) {
            Swal.fire({
                icon: 'warning',
                title: 'Datos requeridos',
                html: 'Debe introducir su número de expediente y su carné de identidad para continuar.',
                confirmButtonText: '<i class="fas fa-check"></i> Entendido'
            });
            (!expediente ? inputExp : inputCI).focus();
            return;
        }
        var ciNorm = ci.replace(/[^0-9]/g, '');
        if (!/^\d{11}$/.test(ciNorm)) {
            Swal.fire({
                icon: 'warning',
                title: 'Carné inválido',
                html: 'El número de carné de identidad debe contener exactamente 11 dígitos numéricos.',
                confirmButtonText: '<i class="fas fa-check"></i> Entendido'
            });
            inputCI.focus();
            return;
        }
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Verificando...';
        fetch('api.php?accion=verificar_trabajador', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'expediente=' + encodeURIComponent(expediente) + '&ci=' + encodeURIComponent(ciNorm)
        })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-unlock"></i> Consultar';
            if (d && d.success) {
                Swal.fire({
                    icon: 'success',
                    title: '¡Bienvenido!',
                    html: 'Bienvenido <strong style="color:#67e8f9; font-weight:800; letter-spacing:0.02em;">' + escapar(d.nombre) + '</strong>, va a acceder al Registro y control de salarios (solo su información) de:<br><strong>' + escapar(EMPRESA) + '</strong>.',
                    confirmButtonText: '<i class="fas fa-arrow-right"></i> Continuar',
                    allowOutsideClick: false,
                    allowEscapeKey: false
                }).then(function () { window.location.reload(); });
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'No tiene acceso',
                    html: escapar(d && d.error) || 'El expediente o el carné de identidad no coinciden con ningún trabajador registrado.',
                    confirmButtonText: '<i class="fas fa-check"></i> Entendido'
                }).then(function () { inputExp.value = ''; inputCI.value = ''; inputExp.focus(); });
            }
        })
        .catch(function () {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-unlock"></i> Consultar';
            Swal.fire({
                icon: 'error',
                title: 'Error de conexión',
                html: 'No se pudo contactar con el servidor. Intente nuevamente.',
                confirmButtonText: '<i class="fas fa-rotate-right"></i> Reintentar'
            });
        });
    });

    // ---------- Cierre de acceso compartido (misma rutina que suBtnSalir) ----------
    function cerrarAccesoSu(despues) {
        fetch('api.php?accion=cerrar_acceso', { method: 'POST' })
            .then(function (r) { return r.json(); })
            .catch(function () { return { success: true }; })
            .then(function () {
                try { localStorage.clear(); sessionStorage.clear(); } catch (e) {}
                document.cookie.split(';').forEach(function (c) {
                    var nombre = c.split('=')[0].trim();
                    if (nombre) {
                        document.cookie = nombre + '=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/';
                        document.cookie = nombre + '=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=' + window.location.pathname;
                    }
                });
                if (typeof despues === 'function') { despues(); }
                else { window.location.replace(window.location.pathname); }
            });
    }

    // ---------- Botón Salir / Cerrar (regresa al estado inicial, con confirmación) ----------
    document.getElementById('suBtnSalir').addEventListener('click', function () {
        Swal.fire({
            icon: 'question',
            title: '¿Salir / Cerrar?',
            html: 'Se cerrará su acceso y se eliminarán las cookies y datos de la sesión.<br>La página volverá a su estado inicial.',
            showCancelButton: true,
            confirmButtonText: '<i class="fas fa-right-from-bracket"></i> Sí, salir',
            cancelButtonText: '<i class="fas fa-ban"></i> Cancelar',
            confirmButtonColor: '#dc2626'
        }).then(function (res) {
            if (!res.isConfirmed) return;
            cerrarAccesoSu();
        });
    });

    // ---------- Opciones del menú lateral ----------
    // Las vistas internas (Salario / Vacaciones) usan data-vista-interna:
    // cambian de vista dentro de la misma página y NO deben cerrar la sesión.
    // "Ir al Dashboard" usa data-ir-dashboard: el servidor cierra la sesión
    // del portal y abre la del sistema con el mismo usuario (api ir_dashboard),
    // de modo que el dashboard queda ya con sesión iniciada.
    document.querySelectorAll('.su-side-nav a').forEach(function (enlace) {
        if (enlace.hasAttribute('data-vista-interna')) return;
        if (enlace.hasAttribute('data-ir-dashboard')) {
            enlace.addEventListener('click', function (e) {
                e.preventDefault();
                var destino = this.href;
                fetch('api.php?accion=ir_dashboard', { method: 'POST' })
                    .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                    .then(function (res) {
                        if (res.ok && res.j && res.j.success) {
                            window.location.href = res.j.url || destino;
                        } else if (res.j && res.j.bloqueo && res.j.error) {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Acceso no disponible',
                                text: res.j.error,
                                confirmButtonText: '<i class="fas fa-check"></i> Entendido'
                            });
                        } else {
                            window.location.href = destino;
                        }
                    })
                    ['catch'](function () { window.location.href = destino; });
            });
            return;
        }
        enlace.addEventListener('click', function (e) {
            e.preventDefault();
            var destino = this.href;
            cerrarAccesoSu(function () { window.location.replace(destino); });
        });
    });
})();
</script>

<!-- Reloj analógico plano, hora digital y fecha -->
<script>
(function () {
    var DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    var MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    var svgNS = 'http://www.w3.org/2000/svg';

    // Marcas de las horas (flat)
    var ticks = document.getElementById('suRelojTicks');
    if (ticks) {
        for (var i = 0; i < 12; i++) {
            var mayor = (i % 3 === 0);
            var ln = document.createElementNS(svgNS, 'line');
            ln.setAttribute('x1', '50'); ln.setAttribute('y1', '7');
            ln.setAttribute('x2', '50'); ln.setAttribute('y2', mayor ? '13' : '11');
            ln.setAttribute('stroke', mayor ? '#67e8f9' : 'rgba(103,232,249,0.45)');
            ln.setAttribute('stroke-width', mayor ? '2.5' : '1.5');
            ln.setAttribute('stroke-linecap', 'round');
            ln.setAttribute('transform', 'rotate(' + (i * 30) + ' 50 50)');
            if (mayor) ln.setAttribute('data-mayor', '1');
            ticks.appendChild(ln);
        }
    }

    function p2(n) { return (n < 10 ? '0' : '') + n; }

    function actualizarReloj() {
        var f = new Date();
        var h = f.getHours();
        var sufijo = h >= 12 ? 'p.m.' : 'a.m.';
        var h12 = h % 12; if (h12 === 0) h12 = 12;

        var horaEl = document.getElementById('suRelojHora');
        var fechaEl = document.getElementById('suRelojFecha');
        if (!horaEl || !fechaEl) return;

        horaEl.innerHTML = '<i class="fas fa-clock"></i> ' + h12 + ':' + p2(f.getMinutes()) + ':' + p2(f.getSeconds())
            + ' <small>' + sufijo + '</small>';
        fechaEl.innerHTML = '<i class="fas fa-calendar-day"></i> Hoy es: ' + DIAS[f.getDay()] + ', '
            + f.getDate() + ' de ' + MESES[f.getMonth()] + ' de ' + f.getFullYear();

        var seg = f.getSeconds();
        var min = f.getMinutes() + seg / 60;
        var hor = (h % 12) + min / 60;
        document.getElementById('suManecillaSegundo').setAttribute('transform', 'rotate(' + (seg * 6) + ' 50 50)');
        document.getElementById('suManecillaMinuto').setAttribute('transform', 'rotate(' + (min * 6) + ' 50 50)');
        document.getElementById('suManecillaHora').setAttribute('transform', 'rotate(' + (hor * 30) + ' 50 50)');
    }

    actualizarReloj();
    setInterval(actualizarReloj, 1000);
})();
</script>

<!-- Menú lateral móvil (cajón deslizante) -->
<script>
(function () {
    var sidebar = document.getElementById('suSidebar');
    var fondo = document.getElementById('suSidebarFondo');
    function cerrarMenu() {
        sidebar.classList.remove('abierta');
        fondo.classList.remove('abierto');
    }
    document.getElementById('suBtnMenu').addEventListener('click', function () {
        sidebar.classList.toggle('abierta');
        fondo.classList.toggle('abierto');
    });
    fondo.addEventListener('click', cerrarMenu);
    sidebar.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', cerrarMenu); });
})();
</script>

<!-- Pie minimizado automaticamente en moviles -->
<script>
(function () {
    'use strict';
    var esMovil = window.matchMedia('(max-width: 48rem)').matches
        || /Android|iPhone|iPad|iPod|Mobile|webOS|BlackBerry|Opera Mini/i.test(navigator.userAgent);
    if (!esMovil) return;
    var footer = document.querySelector('.su-corp-footer');
    var btn = document.getElementById('corpMinBtn');
    if (!footer || !btn) return;
    document.body.classList.add('su-movil');
    footer.classList.remove('su-footer-abierto'); // inicia minimizado
    btn.addEventListener('click', function () {
        footer.classList.toggle('su-footer-abierto');
    });
    // Al girar/redimensionar a escritorio, restaurar el pie completo
    window.matchMedia('(max-width: 48rem)').addEventListener('change', function (e) {
        if (!e.matches) {
            document.body.classList.remove('su-movil');
            footer.classList.remove('su-footer-abierto');
        }
    });
})();
</script>
</body>
</html>
