<?php
/**
 * Ver Detalles de Equipo v2.1
 * dashboard/sistemas/ti_sistemas/ver_equipo.php
 * 
 * Muestra info del inventario + datos de acceso + periféricos vinculados
 * con gestión de vínculos (agregar/desvincular periféricos)
 */

session_start();
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../../../includes/sistemas/cartas_responsivas/cartas_responsivas_funciones.php';
require_once __DIR__ . '/../../../includes/sistemas/fotos_equipo_funciones.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: ' . URL_BASE . 'auth/InicioSesion.php');
    exit;
}

$departamento = strtolower(trim($_SESSION['departamento_codigo'] ?? $_SESSION['departamento'] ?? ''));
if ($departamento !== 'sistemas') {
    establecer_alerta('error', 'No tiene permisos para acceder a esta secci&oacute;n.');
    header('Location: ' . URL_BASE . 'index.php');
    exit;
}

$equipo_id = intval($_GET['id'] ?? 0);
if (!$equipo_id) {
    establecer_alerta('error', 'ID de equipo no v&aacute;lido.');
    header('Location: ' . URL_BASE . 'dashboard/sistemas/ti_sistemas/inventario.php');
    exit;
}

// --- Navegación: ¿desde qué equipo llegamos? (p. ej. de un All In One a su mouse) ---
$desde_id = intval($_GET['desde'] ?? 0);
if ($desde_id === $equipo_id) $desde_id = 0;
$param_desde = $desde_id ? '&desde=' . $desde_id : '';
$url_volver  = $desde_id
    ? URL_BASE . 'dashboard/sistemas/ti_sistemas/ver_equipo.php?id=' . $desde_id
    : URL_BASE . 'dashboard/sistemas/ti_sistemas/inventario.php';

$pdo = conectarDB();

$sql = "SELECT ie.*, d.nombre as departamento_nombre,
               u1.nombre_completo as registrado_por_nombre,
               ua.nombre_completo as usuario_asignado_nombre,
               ua2.nombre_completo as usuario_asignado_2_nombre
        FROM inventario_equipos ie
        LEFT JOIN departamentos d ON ie.departamento_id = d.id
        LEFT JOIN usuarios u1 ON ie.registrado_por = u1.id
        LEFT JOIN usuarios ua ON ie.usuario_asignado_id = ua.id
        LEFT JOIN usuarios ua2 ON ie.usuario_asignado_2_id = ua2.id
        WHERE ie.id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$equipo_id]);
$equipo = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$equipo) {
    establecer_alerta('error', 'Equipo no encontrado.');
    header('Location: ' . URL_BASE . 'dashboard/sistemas/ti_sistemas/inventario.php');
    exit;
}

// Obtener datos de acceso vinculados por hostname
$acceso = null;
if ($equipo['hostname']) {
    $stmt_acc = $pdo->prepare("SELECT ae.*, d.nombre as departamento_nombre FROM acceso_equipos ae LEFT JOIN departamentos d ON ae.departamento_id = d.id WHERE ae.hostname = ?");
    $stmt_acc->execute([$equipo['hostname']]);
    $acceso = $stmt_acc->fetch(PDO::FETCH_ASSOC);
}

// Obtener periféricos vinculados a este equipo (via personal_asignado)
// Ahora se vincula por CÓDIGO INTERNO. Se aceptan también los vínculos antiguos
// hechos por hostname para no perder ninguna relación existente.
$perifericos = [];
$claves_padre = array_values(array_unique(array_filter([$equipo['codigo_interno'], $equipo['hostname']])));
if ($claves_padre) {
    $marcadores = implode(',', array_fill(0, count($claves_padre), '?'));
    $stmt_per = $pdo->prepare("SELECT id, hostname, codigo_interno, tipo_equipo, marca, modelo, estado FROM inventario_equipos WHERE personal_asignado IN ($marcadores) AND id != ? ORDER BY tipo_equipo");
    $stmt_per->execute(array_merge($claves_padre, [$equipo_id]));
    $perifericos = $stmt_per->fetchAll(PDO::FETCH_ASSOC);
}

// Obtener historial de mantenimientos (tabla puede no existir aún)
$mantenimientos = [];
try {
    $stmt_mant = $pdo->prepare("SELECT sm.*, u.nombre_completo as solicitante_nombre FROM solicitudes_mantenimiento_ti sm LEFT JOIN usuarios u ON sm.usuario_id = u.id WHERE sm.equipo_id = ? ORDER BY sm.fecha_solicitud DESC LIMIT 10");
    $stmt_mant->execute([$equipo_id]);
    $mantenimientos = $stmt_mant->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Tabla no existe aún, ignorar
}

// Cartas responsivas del equipo (historial de resguardatarios)
$lleva_carta = in_array($equipo['tipo_equipo'], cr_tipos_permitidos(), true);
$cartas = [];
if ($lleva_carta) {
    try {
        $stmt_cr = $pdo->prepare("SELECT id, folio, usuario_id, resguardatario_nombre, area, fecha_recepcion,
                                         fecha_cierre, estado, motivo_cierre, archivo_firmado
                                  FROM cartas_responsivas WHERE equipo_id = ? ORDER BY id DESC");
        $stmt_cr->execute([$equipo_id]);
        $cartas = $stmt_cr->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Ver equipo - cartas_responsivas: ' . $e->getMessage());
    }
}
$volver_carta = 'dashboard/sistemas/ti_sistemas/ver_equipo.php?id=' . $equipo_id;

$tipos_config = [
    'all_in_one'   => ['nombre' => 'All In One',    'icono' => 'bi-display',      'color' => 'primary'],
    'pc'           => ['nombre' => 'PC',             'icono' => 'bi-pc-display',   'color' => 'primary'],
    'laptop'       => ['nombre' => 'Laptop',         'icono' => 'bi-laptop',       'color' => 'info'],
    'monitor'      => ['nombre' => 'Monitor',        'icono' => 'bi-display',      'color' => 'info'],
    'mouse'        => ['nombre' => 'Mouse',          'icono' => 'bi-mouse',        'color' => 'secondary'],
    'teclado'      => ['nombre' => 'Teclado',        'icono' => 'bi-keyboard',     'color' => 'secondary'],
    'impresora'    => ['nombre' => 'Impresora',      'icono' => 'bi-printer',      'color' => 'purple'],
    'access_point' => ['nombre' => 'Access Point',   'icono' => 'bi-wifi',         'color' => 'warning'],
    'switch'       => ['nombre' => 'Switch',         'icono' => 'bi-diagram-3',    'color' => 'warning'],
    'camara'       => ['nombre' => 'C&aacute;mara',  'icono' => 'bi-camera-video', 'color' => 'success'],
    'celular'      => ['nombre' => 'Celular',        'icono' => 'bi-phone',        'color' => 'orange'],
    'computadora'  => ['nombre' => 'Computadora',    'icono' => 'bi-pc-display',   'color' => 'primary'],
    'telefono'     => ['nombre' => 'Tel&eacute;fono', 'icono' => 'bi-telephone',   'color' => 'orange'],
    'pantalla_tv'  => ['nombre' => 'Pantalla TV',    'icono' => 'bi-tv',              'color' => 'info'],
    'nobreak'      => ['nombre' => 'Nobreak',        'icono' => 'bi-battery-charging', 'color' => 'success'],
];

$tc = $tipos_config[$equipo['tipo_equipo']] ?? ['nombre' => ucfirst($equipo['tipo_equipo']), 'icono' => 'bi-question-circle', 'color' => 'secondary'];

// Tipos que pueden depender de un equipo principal / tipos que tienen hostname
$tipos_perifericos  = ['monitor', 'mouse', 'teclado'];
$tipos_con_hostname = ['all_in_one', 'pc', 'laptop', 'computadora'];
$es_periferico  = in_array($equipo['tipo_equipo'], $tipos_perifericos, true);
$tiene_hostname = in_array($equipo['tipo_equipo'], $tipos_con_hostname, true);

$badges_estado = ['activo' => 'bg-success', 'inactivo' => 'bg-secondary', 'en_reparacion' => 'bg-warning text-dark', 'dado_de_baja' => 'bg-danger'];
$nombres_estado = ['activo' => 'Activo', 'inactivo' => 'Inactivo', 'en_reparacion' => 'En Reparaci&oacute;n', 'dado_de_baja' => 'Dado de Baja'];

$current_page = basename(__FILE__);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($equipo['codigo_interno'] ?: $equipo['hostname']); ?> - Inventario TI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo URL_BASE; ?>assets/css/dashboard.css">
    <link rel="stylesheet" href="<?php echo URL_BASE; ?>assets/css/base/variables.css">
    <link rel="stylesheet" href="<?php echo URL_BASE; ?>assets/css/components/sidebar.css">
    <link rel="stylesheet" href="<?php echo URL_BASE; ?>assets/css/components/hamburger.css">
    <link rel="stylesheet" href="<?php echo URL_BASE; ?>assets/css/layouts/dashboard-layout.css">
    <link rel="stylesheet" href="<?php echo URL_BASE; ?>assets/css/utilities/responsive.css">
    <style>
        .section-title { font-weight: 600; font-size: 1rem; color: #2c3e50; padding-bottom: 0.5rem; border-bottom: 2px solid #e9ecef; margin-bottom: 1rem; }
        .detail-label { font-size: 0.72rem; text-transform: uppercase; color: #6c757d; letter-spacing: 0.5px; margin-bottom: 2px; margin-top: 10px; }
        .detail-value { font-size: 0.92rem; font-weight: 500; color: #2c3e50; }
        .acceso-field { font-family: monospace; padding: 2px 6px; border-radius: 4px; background: #f8f9fa; }
        .password-field { cursor: pointer; user-select: none; }
        .periferico-item { display: flex; align-items: center; gap: 10px; padding: 8px 0; border-bottom: 1px solid #f1f5f9; }
        .periferico-item:last-child { border-bottom: none; }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include __DIR__ . '/../../../includes/sidebar/sidebar_ti.php'; ?>
        
        <main class="main-content">
            <div class="container-fluid py-4">
                
                <!-- Encabezado -->
                <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi <?php echo $tc['icono']; ?> text-<?php echo $tc['color']; ?>" style="font-size:2.5rem;"></i>
                        <div>
                            <h4 class="mb-0" style="font-family:monospace;">
                                <?php echo htmlspecialchars($equipo['codigo_interno'] ?: $equipo['hostname']); ?>
                            </h4>
                            <span class="badge <?php echo $badges_estado[$equipo['estado']] ?? 'bg-secondary'; ?> me-1">
                                <?php echo $nombres_estado[$equipo['estado']] ?? $equipo['estado']; ?>
                            </span>
                            <small class="text-muted"><?php echo $tc['nombre']; ?></small>
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/editar_equipo.php?id=<?php echo $equipo_id; ?>&volver=<?php echo $equipo_id . $param_desde; ?>" class="btn btn-outline-primary">
                            <i class="bi bi-pencil me-1"></i>Editar
                        </a>
                        <a href="<?php echo htmlspecialchars($url_volver); ?>" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>Volver
                        </a>
                    </div>
                </div>

                <?php if (function_exists('mostrar_alerta')) echo mostrar_alerta(); ?>

                <div class="row g-4">
                    <!-- Columna principal -->
                    <div class="col-lg-8">
                        <!-- Información del equipo -->
                        <div class="card mb-4">
                            <div class="card-body">
                                <div class="section-title"><i class="bi bi-info-circle me-2"></i>Informaci&oacute;n del Equipo</div>
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="detail-label">C&oacute;digo Interno</div>
                                        <div class="detail-value"><code><?php echo htmlspecialchars($equipo['codigo_interno'] ?: '—'); ?></code></div>
                                    </div>
                                    <?php if ($tiene_hostname): ?>
                                    <div class="col-md-4">
                                        <div class="detail-label">Hostname</div>
                                        <div class="detail-value"><code><?php echo htmlspecialchars($equipo['hostname'] ?: '—'); ?></code></div>
                                    </div>
                                    <?php endif; ?>
                                    <div class="col-md-4">
                                        <div class="detail-label">Marca</div>
                                        <div class="detail-value"><?php echo htmlspecialchars($equipo['marca'] ?: '—'); ?></div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="detail-label">Modelo</div>
                                        <div class="detail-value"><?php echo htmlspecialchars($equipo['modelo'] ?: '—'); ?></div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="detail-label">N&uacute;mero de Serie</div>
                                        <div class="detail-value"><code><?php echo htmlspecialchars($equipo['numero_serie'] ?: '—'); ?></code></div>
                                    </div>
                                    <?php if ($equipo['tipo_equipo'] === 'celular'): ?>
                                    <div class="col-md-4">
                                        <div class="detail-label">IMEI</div>
                                        <div class="detail-value"><code><?php echo htmlspecialchars($equipo['celular_imei'] ?? '' ?: '—'); ?></code></div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="detail-label"># Celular</div>
                                        <div class="detail-value"><?php echo htmlspecialchars($equipo['celular_numero'] ?? '' ?: '—'); ?></div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="detail-label">Contrase&ntilde;a</div>
                                        <div class="detail-value">
                                            <?php if (!empty($equipo['celular_contrasena'])): ?>
                                                <code id="celPass" data-valor="<?php echo htmlspecialchars($equipo['celular_contrasena']); ?>" data-visible="0">••••••••</code>
                                                <button type="button" class="btn btn-link btn-sm p-0 ms-1" title="Mostrar / ocultar"
                                                        onclick="const s=document.getElementById('celPass');const v=s.dataset.visible==='1';s.textContent=v?'••••••••':s.dataset.valor;s.dataset.visible=v?'0':'1';this.firstElementChild.className=v?'bi bi-eye':'bi bi-eye-slash';">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                            <?php else: ?>
                                                —
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    <div class="col-md-4">
                                        <div class="detail-label">Departamento</div>
                                        <div class="detail-value"><?php echo htmlspecialchars($equipo['departamento_nombre'] ?? '—'); ?></div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="detail-label">Ubicaci&oacute;n</div>
                                        <div class="detail-value"><?php echo htmlspecialchars($equipo['ubicacion'] ?: '—'); ?></div>
                                    </div>
                                    <?php if ($es_periferico): ?>
                                    <div class="col-md-4">
                                        <div class="detail-label">Id equipo principal</div>
                                        <div class="detail-value"><code><?php echo htmlspecialchars($equipo['personal_asignado'] ?: '—'); ?></code></div>
                                    </div>
                                    <?php endif; ?>
                                    <div class="col-md-4">
                                        <div class="detail-label">Usuario Asignado</div>
                                        <div class="detail-value">
                                            <?php if ($equipo['usuario_asignado_nombre']): ?>
                                                <?php echo htmlspecialchars($equipo['usuario_asignado_nombre']); ?>
                                                <?php if (!empty($equipo['usuario_asignado_2_nombre'])): ?>
                                                    <br><?php echo htmlspecialchars($equipo['usuario_asignado_2_nombre']); ?>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                —
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php if ($equipo['fecha_adquisicion']): ?>
                                    <div class="col-md-4">
                                        <div class="detail-label">Fecha Adquisici&oacute;n</div>
                                        <div class="detail-value"><?php echo date('d/m/Y', strtotime($equipo['fecha_adquisicion'])); ?></div>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($equipo['notas']): ?>
                                    <div class="col-12">
                                        <div class="detail-label">Notas</div>
                                        <div class="detail-value"><?php echo nl2br(htmlspecialchars($equipo['notas'])); ?></div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Datos de Acceso (si existen) -->
                        <?php if ($acceso): ?>
                        <div class="card mb-4">
                            <div class="card-body">
                                <div class="section-title"><i class="bi bi-key me-2 text-warning"></i>Datos de Acceso</div>
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="detail-label">Direcci&oacute;n IP</div>
                                        <div class="detail-value">
                                            <span class="acceso-field"><?php echo htmlspecialchars($acceso['direccion_ip'] ?: '—'); ?></span>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="detail-label">Contrase&ntilde;a</div>
                                        <div class="detail-value">
                                            <span class="acceso-field password-field" onclick="togglePassword(this)" 
                                                  data-pass="<?php echo htmlspecialchars($acceso['contrasena_equipo'] ?? ''); ?>">
                                                &#9679;&#9679;&#9679;&#9679;&#9679;&#9679;&#9679;&#9679;
                                            </span>
                                            <small class="text-muted d-block mt-1">Clic para mostrar/ocultar</small>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="detail-label">whoami</div>
                                        <div class="detail-value">
                                            <span class="acceso-field"><?php echo htmlspecialchars($acceso['whoami'] ?: '—'); ?></span>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="detail-label">Usuario Asignado</div>
                                        <div class="detail-value"><?php echo htmlspecialchars($acceso['usuario_asignado_nombre'] ?: '—'); ?></div>
                                    </div>
                                    <?php if ($acceso['comentarios']): ?>
                                    <div class="col-12">
                                        <div class="detail-label">Comentarios</div>
                                        <div class="detail-value"><?php echo nl2br(htmlspecialchars($acceso['comentarios'])); ?></div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Periféricos vinculados (solo equipos de cómputo) -->
                        <?php if ($tiene_hostname): ?>
                        <div class="card mb-4">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <div class="section-title mb-0"><i class="bi bi-diagram-2 me-2 text-info"></i>Perif&eacute;ricos Vinculados (<?php echo count($perifericos); ?>)</div>
                                    <button class="btn btn-sm btn-outline-success" onclick="abrirModalAgregar()">
                                        <i class="bi bi-plus-circle me-1"></i> Agregar
                                    </button>
                                </div>
                                <?php if (empty($perifericos)): ?>
                                <p class="text-muted text-center py-3 mb-0"><i class="bi bi-inbox d-block fs-4 mb-1"></i>No hay perif&eacute;ricos vinculados.</p>
                                <?php else: ?>
                                <?php foreach ($perifericos as $per): 
                                    $ptc = $tipos_config[$per['tipo_equipo']] ?? ['nombre' => $per['tipo_equipo'], 'icono' => 'bi-device-ssd', 'color' => 'secondary'];
                                ?>
                                    <div class="periferico-item" id="per-<?php echo $per['id']; ?>">
                                        <i class="bi <?php echo $ptc['icono']; ?> text-<?php echo $ptc['color']; ?>" style="font-size:1.2rem;"></i>
                                        <div class="flex-grow-1">
                                            <strong style="font-family:monospace;"><?php echo htmlspecialchars($per['codigo_interno'] ?: $per['hostname']); ?></strong>
                                            <small class="text-muted ms-1"><?php echo $ptc['nombre']; ?></small>
                                            <?php if ($per['marca'] || $per['modelo']): ?>
                                                <small class="text-muted d-block"><?php echo htmlspecialchars(trim($per['marca'] . ' ' . $per['modelo'])); ?></small>
                                            <?php endif; ?>
                                        </div>
                                        <span class="badge <?php echo $badges_estado[$per['estado']] ?? 'bg-secondary'; ?>" style="font-size:0.7rem;">
                                            <?php echo $nombres_estado[$per['estado']] ?? $per['estado']; ?>
                                        </span>
                                        <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/ver_equipo.php?id=<?php echo $per['id']; ?>&desde=<?php echo $equipo_id; ?>" 
                                           class="btn btn-sm btn-outline-primary" title="Ver"><i class="bi bi-eye"></i></a>
                                        <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/editar_equipo.php?id=<?php echo $per['id']; ?>&volver=<?php echo $equipo_id . $param_desde; ?>" 
                                           class="btn btn-sm btn-outline-secondary" title="Editar"><i class="bi bi-pencil"></i></a>
                                        <button class="btn btn-sm btn-outline-danger" title="Desvincular" 
                                                onclick="desvincular(<?php echo $per['id']; ?>, '<?php echo htmlspecialchars($per['codigo_interno'] ?: $per['hostname'], ENT_QUOTES); ?>')">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    </div>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Cartas responsivas (historial de resguardatarios) -->
                        <?php if ($lleva_carta): $estados_cr = cr_estados(); ?>
                        <div class="card mb-4">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center section-title">
                                    <span><i class="bi bi-file-earmark-text me-2"></i>Cartas Responsivas (<?php echo count($cartas); ?>)</span>
                                    <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/cartas_responsivas/nueva_carta.php?equipo_id=<?php echo $equipo_id; ?>&volver=<?php echo urlencode($volver_carta); ?>"
                                       class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-plus-circle me-1"></i>Nueva carta
                                    </a>
                                </div>
                                <?php if (empty($cartas)): ?>
                                    <p class="text-muted text-center mb-0 py-2"><small>Este equipo no tiene cartas responsivas.</small></p>
                                <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead class="table-light">
                                            <tr><th>Folio</th><th>Resguardatario</th><th>Periodo</th><th>Estado</th><th class="text-center">Firmada</th><th></th></tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($cartas as $cr): $ecr = $estados_cr[$cr['estado']]; ?>
                                            <tr class="<?php echo $cr['estado'] === 'cancelada' ? 'text-muted' : ''; ?>">
                                                <td><a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/cartas_responsivas/ver_carta.php?id=<?php echo (int) $cr['id']; ?>&volver=<?php echo urlencode($volver_carta); ?>" style="font-family:monospace;font-weight:600;"><?php echo htmlspecialchars($cr['folio']); ?></a></td>
                                                <td><small><?php echo htmlspecialchars($cr['resguardatario_nombre']); ?><?php if ($cr['area']): ?><span class="text-muted"> &bull; <?php echo htmlspecialchars($cr['area']); ?></span><?php endif; ?></small></td>
                                                <td><small><?php echo cr_fecha_dmy($cr['fecha_recepcion']); ?> &ndash; <?php echo $cr['estado'] === 'vigente' ? '<strong>Actual</strong>' : cr_fecha_dmy($cr['fecha_cierre']); ?></small></td>
                                                <td><span class="badge <?php echo $ecr['badge']; ?>" style="font-size:0.7rem;" title="<?php echo htmlspecialchars($cr['motivo_cierre'] ?? ''); ?>"><?php echo $ecr['texto']; ?></span></td>
                                                <td class="text-center"><?php echo $cr['archivo_firmado'] ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-dash-circle text-muted"></i>'; ?></td>
                                                <td class="text-end text-nowrap">
                                                    <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/cartas_responsivas/descargar_carta.php?id=<?php echo (int) $cr['id']; ?>" class="btn btn-sm btn-outline-primary py-0" title="Descargar Word"><i class="bi bi-file-earmark-word"></i></a>
                                                    <?php if ($cr['archivo_firmado']): ?>
                                                        <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/cartas_responsivas/descargar_carta.php?id=<?php echo (int) $cr['id']; ?>&tipo=firmada" class="btn btn-sm btn-outline-success py-0" title="Descargar firmada"><i class="bi bi-pen"></i></a>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Historial de mantenimientos -->
                        <?php if (!empty($mantenimientos)): ?>
                        <div class="card">
                            <div class="card-body">
                                <div class="section-title"><i class="bi bi-tools me-2"></i>Historial de Mantenimientos</div>
                                <div class="table-responsive">
                                    <table class="table table-sm">
                                        <thead class="table-light">
                                            <tr><th>Fecha</th><th>Solicitante</th><th>Descripci&oacute;n</th><th>Estado</th></tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($mantenimientos as $m): ?>
                                            <tr>
                                                <td><small><?php echo date('d/m/Y', strtotime($m['fecha_solicitud'])); ?></small></td>
                                                <td><small><?php echo htmlspecialchars($m['solicitante_nombre'] ?? '—'); ?></small></td>
                                                <td><small><?php echo htmlspecialchars(mb_substr($m['descripcion'] ?? '', 0, 80)); ?></small></td>
                                                <td><span class="badge bg-<?php echo ($m['estado'] === 'completado') ? 'success' : (($m['estado'] === 'pendiente') ? 'warning' : 'info'); ?>" style="font-size:0.7rem;"><?php echo ucfirst($m['estado']); ?></span></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Panel lateral -->
                    <div class="col-lg-4">
                        <div class="card mb-3">
                            <div class="card-body text-center">
                                <i class="bi <?php echo $tc['icono']; ?> text-<?php echo $tc['color']; ?>" style="font-size:4rem;"></i>
                                <h5 class="mt-2 mb-1" style="font-family:monospace;">
                                    <?php echo htmlspecialchars($equipo['codigo_interno'] ?: $equipo['hostname']); ?>
                                </h5>
                                <p class="text-muted mb-0"><?php echo $tc['nombre']; ?></p>
                            </div>
                        </div>

                        <?php if (fe_tipo_con_fotos($equipo['tipo_equipo'])): ?>
                        <div class="card mb-3">
                            <div class="card-body">
                                <h6 class="fw-bold mb-3"><i class="bi bi-camera me-1"></i>Fotograf&iacute;as</h6>
                                <div class="row g-2">
                                    <?php foreach (fe_lados() as $lado_f => $texto_f): $ruta_f = $equipo['foto_' . $lado_f] ?? ''; ?>
                                        <div class="col-6 text-center">
                                            <?php if (fe_foto_existe($ruta_f)): $url_f = fe_url_foto($equipo_id, $lado_f, $ruta_f); ?>
                                                <a href="<?php echo htmlspecialchars($url_f); ?>" target="_blank">
                                                    <img src="<?php echo htmlspecialchars($url_f); ?>" alt="<?php echo $texto_f; ?>"
                                                         style="width:100%;height:120px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb;">
                                                </a>
                                            <?php else: ?>
                                                <div class="d-flex align-items-center justify-content-center text-muted"
                                                     style="height:120px;border:1px dashed #cbd5e1;border-radius:8px;"><i class="bi bi-image fs-3"></i></div>
                                            <?php endif; ?>
                                            <small class="text-muted"><?php echo $texto_f; ?></small>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        <div class="card mb-3">
                            <div class="card-body">
                                <h6 class="fw-bold mb-3">Acciones R&aacute;pidas</h6>
                                <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/editar_equipo.php?id=<?php echo $equipo_id; ?>&volver=<?php echo $equipo_id . $param_desde; ?>" 
                                   class="btn btn-outline-primary w-100 mb-2 btn-sm">
                                    <i class="bi bi-pencil me-1"></i>Editar Equipo
                                </a>
                                <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/solicitar_mantenimiento.php?equipo_id=<?php echo $equipo_id; ?>" 
                                   class="btn btn-outline-warning w-100 mb-2 btn-sm">
                                    <i class="bi bi-tools me-1"></i>Solicitar Mantenimiento
                                </a>
                                <?php if ($lleva_carta): ?>
                                <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/cartas_responsivas/nueva_carta.php?equipo_id=<?php echo $equipo_id; ?>&volver=<?php echo urlencode($volver_carta); ?>"
                                   class="btn btn-outline-success w-100 mb-2 btn-sm">
                                    <i class="bi bi-file-earmark-text me-1"></i>Nueva Carta Responsiva
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-body" style="font-size:0.82rem;">
                                <h6 class="fw-bold mb-3">Registro</h6>
                                <div class="detail-label">Registrado por</div>
                                <div class="detail-value"><?php echo htmlspecialchars($equipo['registrado_por_nombre'] ?? '—'); ?></div>
                                <div class="detail-label">Fecha registro</div>
                                <div class="detail-value"><?php echo $equipo['fecha_registro'] ? date('d/m/Y H:i', strtotime($equipo['fecha_registro'])) : '—'; ?></div>
                                <?php if ($equipo['fecha_actualizacion']): ?>
                                <div class="detail-label">&Uacute;ltima actualizaci&oacute;n</div>
                                <div class="detail-value"><?php echo date('d/m/Y H:i', strtotime($equipo['fecha_actualizacion'])); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
            </div>
        </main>
    </div>
    
    <!-- Modal: Agregar Periférico -->
    <div class="modal fade" id="modalAgregarPer" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="bi bi-plus-circle me-2"></i>Agregar Perif&eacute;rico a <?php echo htmlspecialchars($equipo['codigo_interno'] ?: $equipo['hostname']); ?></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Buscar perif&eacute;rico disponible</label>
                        <input type="text" id="buscarPer" class="form-control" placeholder="C&oacute;digo interno, marca, modelo, serie..." oninput="buscarPeriferico()">
                    </div>
                    <div id="listaPerDisponibles" style="max-height: 350px; overflow-y: auto;">
                        <p class="text-muted text-center py-3">Escriba para buscar o deje vac&iacute;o para ver todos</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo URL_BASE; ?>assets/js/sidebar-toggle.js"></script>
    <script src="<?php echo URL_BASE; ?>assets/js/notificaciones.js"></script>
    <script>
    // =====================================================
    // Password toggle
    // =====================================================
    function togglePassword(el) {
        if (el.dataset.showing === 'true') {
            el.textContent = '\u25CF\u25CF\u25CF\u25CF\u25CF\u25CF\u25CF\u25CF';
            el.dataset.showing = 'false';
        } else {
            el.textContent = el.dataset.pass || '—';
            el.dataset.showing = 'true';
        }
    }

    // =====================================================
    // Periféricos: Vincular / Desvincular
    // =====================================================
    const API_PER = '<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/api_perifericos.php';
    // El vínculo se guarda con el CÓDIGO INTERNO del equipo principal
    const CODIGO_PADRE = <?php echo json_encode($equipo['codigo_interno']); ?>;
    const EQUIPO_PADRE_ID = <?php echo (int)$equipo_id; ?>;
    let modalAgregarPer = null;
    let timerBuscar = null;

    document.addEventListener('DOMContentLoaded', function() {
        const el = document.getElementById('modalAgregarPer');
        if (el) modalAgregarPer = new bootstrap.Modal(el);
    });

    function abrirModalAgregar() {
        document.getElementById('buscarPer').value = '';
        buscarPeriferico();
        modalAgregarPer.show();
    }

    function buscarPeriferico() {
        clearTimeout(timerBuscar);
        timerBuscar = setTimeout(() => {
            const busqueda = document.getElementById('buscarPer').value.trim();
            fetch(API_PER, {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ accion: 'disponibles', codigo_padre: CODIGO_PADRE, padre_id: EQUIPO_PADRE_ID, busqueda })
            })
            .then(r => r.json())
            .then(res => {
                const cont = document.getElementById('listaPerDisponibles');
                if (!res.success || res.data.length === 0) {
                    cont.innerHTML = '<p class="text-muted text-center py-3">No hay perif\u00e9ricos disponibles.</p>';
                    return;
                }
                const tipos = {
                    'monitor':'bi-display','mouse':'bi-mouse','teclado':'bi-keyboard',
                    'impresora':'bi-printer','camara':'bi-camera-video','celular':'bi-phone',
                    'telefono':'bi-telephone','laptop':'bi-laptop','all_in_one':'bi-display',
                    'pc':'bi-pc-display','switch':'bi-diagram-3','access_point':'bi-wifi'
                };
                let html = '';
                res.data.forEach(p => {
                    const ic = tipos[p.tipo_equipo] || 'bi-device-ssd';
                    const desc = [p.marca, p.modelo].filter(Boolean).join(' ') || '';
                    html += `<div class="d-flex align-items-center gap-3 p-2 border-bottom" style="cursor:pointer;" onmouseover="this.style.background='#f0f7ff'" onmouseout="this.style.background=''">
                        <i class="bi ${ic}" style="font-size:1.1rem;color:#64748b;"></i>
                        <div class="flex-grow-1">
                            <strong style="font-family:monospace;font-size:0.88rem;">${p.codigo_interno || p.hostname || ''}</strong>
                            <small class="text-muted ms-1">${p.tipo_equipo}</small>
                            ${desc ? '<small class="text-muted d-block">' + desc + '</small>' : ''}
                        </div>
                        <button class="btn btn-sm btn-success" onclick="vincular(${p.id}, '${p.codigo_interno || p.hostname || ''}')">
                            <i class="bi bi-link-45deg me-1"></i>Vincular
                        </button>
                    </div>`;
                });
                cont.innerHTML = html;
            });
        }, 300);
    }

    function vincular(perIfericoId, hostname) {
        fetch(API_PER, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ accion: 'vincular', periferico_id: perIfericoId, codigo_padre: CODIGO_PADRE, padre_id: EQUIPO_PADRE_ID })
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) { location.reload(); }
            else { alert(res.message); }
        });
    }

    function desvincular(perIfericoId, hostname) {
        if (!confirm('\u00bfDesvincular "' + hostname + '" de este equipo?')) return;
        fetch(API_PER, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ accion: 'desvincular', periferico_id: perIfericoId })
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                const el = document.getElementById('per-' + perIfericoId);
                if (el) { el.style.transition = 'opacity 0.3s'; el.style.opacity = '0'; setTimeout(() => el.remove(), 300); }
                else { location.reload(); }
            } else { alert(res.message); }
        });
    }
    </script>
</body>
</html>