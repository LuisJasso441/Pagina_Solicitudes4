<?php
/**
 * Mostrar foto de un equipo
 * dashboard/sistemas/ti_sistemas/foto_equipo.php?id=X&lado=trasera|frontal
 *
 * Las fotos están en Imagenes_Equipos/<Código Interno>/ y no se sirven directo (.htaccess).
 */

session_start();
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../../../includes/sistemas/fotos_equipo_funciones.php';

if (!isset($_SESSION['usuario_id'])) {
    http_response_code(403);
    exit;
}

$departamento = strtolower(trim($_SESSION['departamento_codigo'] ?? $_SESSION['departamento'] ?? ''));
if (!in_array($departamento, ['ti', 'sistemas', 'ti_sistemas'])) {
    http_response_code(403);
    exit;
}

$lado = $_GET['lado'] ?? '';
if (!array_key_exists($lado, fe_lados())) {
    http_response_code(404);
    exit;
}

$pdo = conectarDB();
$stmt = $pdo->prepare("SELECT foto_$lado FROM inventario_equipos WHERE id = ?");
$stmt->execute([intval($_GET['id'] ?? 0)]);
$ruta = $stmt->fetchColumn();

if (!fe_foto_existe($ruta)) {
    http_response_code(404);
    exit;
}

$archivo = fe_ruta_absoluta($ruta);
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($archivo));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($archivo);
exit;