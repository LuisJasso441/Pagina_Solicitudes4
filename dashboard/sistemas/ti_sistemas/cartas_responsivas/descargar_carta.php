<?php
/**
 * Descargar Carta Responsiva
 * dashboard/sistemas/ti_sistemas/cartas_responsivas/descargar_carta.php
 *
 * ?id=X              -> genera el Word (.docx) desde la plantilla con los datos guardados
 * ?id=X&tipo=firmada -> descarga el escaneo firmado (PDF/JPG/PNG/Word)
 * ?id=X&tipo=foto1|foto2 -> muestra la foto (para la vista previa en Ver Carta)
 *
 * Los archivos de Imagenes_Cartas/ no se sirven directo (.htaccess), solo por aquí.
 */

session_start();
require_once __DIR__ . '/../../../../config/config.php';
require_once __DIR__ . '/../../../../config/database.php';
require_once __DIR__ . '/../../../../includes/functions.php';
require_once __DIR__ . '/../../../../includes/sistemas/cartas_responsivas/cartas_responsivas_funciones.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: ' . URL_BASE . 'auth/InicioSesion.php');
    exit;
}

$departamento = strtolower(trim($_SESSION['departamento_codigo'] ?? $_SESSION['departamento'] ?? ''));
if (!in_array($departamento, ['ti', 'sistemas', 'ti_sistemas'])) {
    establecer_alerta('error', 'No tiene permisos para acceder a esta secci&oacute;n.');
    header('Location: ' . URL_BASE . 'index.php');
    exit;
}

$pdo = conectarDB();
$carta = cr_obtener_carta($pdo, intval($_GET['id'] ?? 0));
if (!$carta) {
    establecer_alerta('error', 'Carta no encontrada.');
    header('Location: ' . URL_BASE . 'dashboard/maestro/index.php');
    exit;
}

$tipo = $_GET['tipo'] ?? 'docx';

// ---------------- Archivos guardados (firmada / fotos) ----------------
if (in_array($tipo, ['firmada', 'foto1', 'foto2'], true)) {
    $campo = ['firmada' => 'archivo_firmado', 'foto1' => 'foto_1', 'foto2' => 'foto_2'][$tipo];
    $ruta = $carta[$campo] ? cr_ruta_absoluta($carta[$campo]) : '';
    if (!$ruta || !is_file($ruta)) {
        http_response_code(404);
        exit('Archivo no encontrado.');
    }
    $ext = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
    $mimes = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];
    $disposicion = $tipo === 'firmada' ? 'attachment' : 'inline';
    $nombre = $tipo === 'firmada' ? $carta['folio'] . '_firmada.' . $ext : basename($ruta);

    header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: ' . $disposicion . '; filename="' . $nombre . '"');
    header('Content-Length: ' . filesize($ruta));
    header('X-Content-Type-Options: nosniff');
    readfile($ruta);
    exit;
}

// ---------------- Word generado ----------------
$tmp = tempnam(sys_get_temp_dir(), 'cr_');
if (!cr_generar_docx($carta, $tmp)) {
    @unlink($tmp);
    establecer_alerta('error', 'No se pudo generar el documento. Verifica que exista templates/Plantilla_Responsiva.docx.');
    header('Location: ' . URL_BASE . 'dashboard/sistemas/ti_sistemas/cartas_responsivas/ver_carta.php?id=' . (int) $carta['id']);
    exit;
}

$nombre = $carta['folio'] . '_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $carta['codigo_interno']) . '.docx';
header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Content-Length: ' . filesize($tmp));
header('Cache-Control: no-store');
readfile($tmp);
@unlink($tmp);
exit;