<?php
/**
 * Listado de Cartas Responsivas
 * dashboard/sistemas/ti_sistemas/cartas_responsivas/listado_cartas.php
 *
 * Consulta general (entrada desde Maestro): búsqueda, filtro por estado y por escaneo firmado.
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

// ---------------- Filtros ----------------
$busqueda = trim($_GET['busqueda'] ?? '');
$estado   = $_GET['estado'] ?? 'vigente';
$firmada  = $_GET['firmada'] ?? '';
$pagina   = max(1, intval($_GET['pagina'] ?? 1));
$por_pagina = 50;

$estados = cr_estados();
if ($estado !== 'todas' && !isset($estados[$estado])) $estado = 'vigente';
if (!in_array($firmada, ['', 'si', 'no'], true)) $firmada = '';

$where = [];
$params = [];
if ($busqueda !== '') {
    // Placeholders únicos (producción: ATTR_EMULATE_PREPARES = false)
    $where[] = "(cr.folio LIKE :b1 OR cr.resguardatario_nombre LIKE :b2 OR cr.codigo_interno LIKE :b3
                 OR cr.numero_serie LIKE :b4 OR CONCAT_WS(' ', cr.marca, cr.modelo, cr.nombre_comercial) LIKE :b5
                 OR cr.area LIKE :b6)";
    $b = '%' . $busqueda . '%';
    foreach (['b1', 'b2', 'b3', 'b4', 'b5', 'b6'] as $k) $params[$k] = $b;
}
if ($estado !== 'todas') {
    $where[] = "cr.estado = :estado";
    $params['estado'] = $estado;
}
if ($firmada === 'si') $where[] = "cr.archivo_firmado IS NOT NULL";
if ($firmada === 'no') $where[] = "cr.archivo_firmado IS NULL";
$sql_where = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT COUNT(*) FROM cartas_responsivas cr $sql_where");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$total_paginas = max(1, (int) ceil($total / $por_pagina));
$pagina = min($pagina, $total_paginas);
$offset = ($pagina - 1) * $por_pagina;

$stmt = $pdo->prepare("SELECT cr.id, cr.folio, cr.equipo_id, cr.codigo_interno, cr.tipo_equipo, cr.marca, cr.modelo,
                              cr.nombre_comercial, cr.resguardatario_nombre, cr.area, cr.fecha_recepcion,
                              cr.fecha_cierre, cr.estado, cr.archivo_firmado
                       FROM cartas_responsivas cr
                       $sql_where
                       ORDER BY cr.id DESC
                       LIMIT $por_pagina OFFSET $offset");
$stmt->execute($params);
$cartas = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Contadores generales
$conteos = $pdo->query("SELECT
                            SUM(estado = 'vigente') AS vigentes,
                            SUM(estado = 'vigente' AND archivo_firmado IS NULL) AS sin_firma,
                            COUNT(*) AS total
                        FROM cartas_responsivas")->fetch(PDO::FETCH_ASSOC);

function cr_url_filtros($cambios = []) {
    $q = array_merge([
        'busqueda' => $GLOBALS['busqueda'], 'estado' => $GLOBALS['estado'],
        'firmada' => $GLOBALS['firmada'], 'pagina' => $GLOBALS['pagina'],
    ], $cambios);
    return '?' . http_build_query(array_filter($q, fn($v) => $v !== '' && $v !== null));
}

$volver_aqui = 'dashboard/sistemas/ti_sistemas/cartas_responsivas/listado_cartas.php';
$current_page = basename(__FILE__);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cartas Responsivas - Inventario TI</title>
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
        .stat-card { border: none; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .stat-icon { width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; }
        .tabla-cartas td { vertical-align: middle; font-size: 0.85rem; }
        .folio { font-family: monospace; font-weight: 600; }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include __DIR__ . '/../../../../includes/sidebar/sidebar_ti.php'; ?>

        <main class="main-content">
            <div class="container-fluid py-4">

                <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                    <div>
                        <h4 class="fw-bold mb-1"><i class="bi bi-file-earmark-text me-2"></i>Cartas Responsivas</h4>
                        <small class="text-muted">Resguardo de Bienes y Equipos de TI</small>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="nueva_carta.php?volver=<?php echo urlencode($volver_aqui); ?>" class="btn btn-primary">
                            <i class="bi bi-plus-circle me-1"></i>Nueva Carta
                        </a>
                        <a href="<?php echo URL_BASE; ?>dashboard/maestro/index.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>Maestro
                        </a>
                    </div>
                </div>

                <?php echo mostrar_alerta(); ?>

                <div class="row g-3 mb-4">
                    <div class="col-6 col-lg-4">
                        <a class="card stat-card text-decoration-none" href="?estado=vigente">
                            <div class="card-body d-flex align-items-center gap-3">
                                <div class="stat-icon" style="background:#d1fae5;color:#059669;"><i class="bi bi-file-earmark-check"></i></div>
                                <div><div class="fw-bold fs-5 text-dark"><?php echo (int) $conteos['vigentes']; ?></div><small class="text-muted">Vigentes</small></div>
                            </div>
                        </a>
                    </div>
                    <div class="col-6 col-lg-4">
                        <a class="card stat-card text-decoration-none" href="?estado=vigente&firmada=no">
                            <div class="card-body d-flex align-items-center gap-3">
                                <div class="stat-icon" style="background:#fef3c7;color:#d97706;"><i class="bi bi-pen"></i></div>
                                <div><div class="fw-bold fs-5 text-dark"><?php echo (int) $conteos['sin_firma']; ?></div><small class="text-muted">Vigentes sin escaneo firmado</small></div>
                            </div>
                        </a>
                    </div>
                    <div class="col-12 col-lg-4">
                        <a class="card stat-card text-decoration-none" href="?estado=todas">
                            <div class="card-body d-flex align-items-center gap-3">
                                <div class="stat-icon" style="background:#dbeafe;color:#2563eb;"><i class="bi bi-files"></i></div>
                                <div><div class="fw-bold fs-5 text-dark"><?php echo (int) $conteos['total']; ?></div><small class="text-muted">Total de cartas</small></div>
                            </div>
                        </a>
                    </div>
                </div>

                <form method="GET" class="row g-2 align-items-end mb-3">
                    <div class="col-md-5">
                        <label class="form-label">Buscar</label>
                        <input type="text" name="busqueda" class="form-control form-control-sm" value="<?php echo htmlspecialchars($busqueda); ?>"
                               placeholder="Folio, resguardatario, c&oacute;digo, SN, marca, &aacute;rea...">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label">Estado</label>
                        <select name="estado" class="form-select form-select-sm">
                            <option value="todas" <?php echo $estado === 'todas' ? 'selected' : ''; ?>>Todas</option>
                            <?php foreach ($estados as $k => $e): ?>
                                <option value="<?php echo $k; ?>" <?php echo $estado === $k ? 'selected' : ''; ?>><?php echo $e['texto']; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label">Escaneo firmado</label>
                        <select name="firmada" class="form-select form-select-sm">
                            <option value="">Todos</option>
                            <option value="si" <?php echo $firmada === 'si' ? 'selected' : ''; ?>>Con escaneo</option>
                            <option value="no" <?php echo $firmada === 'no' ? 'selected' : ''; ?>>Sin escaneo</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i>Filtrar</button>
                        <a href="?" class="btn btn-outline-secondary btn-sm">Limpiar</a>
                    </div>
                </form>

                <div class="card">
                    <div class="card-body p-0">
                        <?php if (empty($cartas)): ?>
                            <div class="text-center text-muted py-5">
                                <i class="bi bi-inbox fs-1 d-block mb-2"></i>No hay cartas con esos filtros.
                            </div>
                        <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 tabla-cartas">
                                <thead class="table-light">
                                    <tr>
                                        <th>Folio</th><th>Equipo</th><th>Resguardatario</th><th>Periodo</th>
                                        <th>Estado</th><th class="text-center">Firmada</th><th class="text-end">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cartas as $c): $e = $estados[$c['estado']]; ?>
                                    <tr>
                                        <td><a class="folio" href="ver_carta.php?id=<?php echo (int) $c['id']; ?>&volver=<?php echo urlencode($volver_aqui); ?>"><?php echo htmlspecialchars($c['folio']); ?></a></td>
                                        <td>
                                            <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/ver_equipo.php?id=<?php echo (int) $c['equipo_id']; ?>"><code><?php echo htmlspecialchars($c['codigo_interno'] ?: '—'); ?></code></a>
                                            <small class="text-muted d-block"><?php echo cr_nombre_tipo($c['tipo_equipo']); ?> &bull; <?php echo htmlspecialchars(trim($c['marca'] . ' ' . $c['modelo'] . ' ' . $c['nombre_comercial'])); ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($c['resguardatario_nombre']); ?><small class="text-muted d-block"><?php echo htmlspecialchars($c['area'] ?? ''); ?></small></td>
                                        <td><small><?php echo cr_fecha_dmy($c['fecha_recepcion']); ?> &ndash; <?php echo $c['estado'] === 'vigente' ? 'Actual' : cr_fecha_dmy($c['fecha_cierre']); ?></small></td>
                                        <td><span class="badge <?php echo $e['badge']; ?>"><?php echo $e['texto']; ?></span></td>
                                        <td class="text-center">
                                            <?php echo $c['archivo_firmado'] ? '<i class="bi bi-check-circle-fill text-success" title="Con escaneo firmado"></i>' : '<i class="bi bi-dash-circle text-muted" title="Sin escaneo firmado"></i>'; ?>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="descargar_carta.php?id=<?php echo (int) $c['id']; ?>" class="btn btn-sm btn-outline-primary" title="Descargar Word"><i class="bi bi-file-earmark-word"></i></a>
                                            <?php if ($c['archivo_firmado']): ?>
                                                <a href="descargar_carta.php?id=<?php echo (int) $c['id']; ?>&tipo=firmada" class="btn btn-sm btn-outline-success" title="Descargar firmada"><i class="bi bi-pen"></i></a>
                                            <?php endif; ?>
                                            <a href="ver_carta.php?id=<?php echo (int) $c['id']; ?>&volver=<?php echo urlencode($volver_aqui); ?>" class="btn btn-sm btn-outline-secondary" title="Ver"><i class="bi bi-eye"></i></a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($total_paginas > 1): ?>
                <nav class="mt-3">
                    <ul class="pagination pagination-sm justify-content-center">
                        <?php for ($p = 1; $p <= $total_paginas; $p++): ?>
                            <li class="page-item <?php echo $p === $pagina ? 'active' : ''; ?>">
                                <a class="page-link" href="<?php echo htmlspecialchars(cr_url_filtros(['pagina' => $p])); ?>"><?php echo $p; ?></a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
                <?php endif; ?>
                <small class="text-muted"><?php echo $total; ?> carta(s) encontradas.</small>

            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo URL_BASE; ?>assets/js/sidebar-toggle.js"></script>
    <script src="<?php echo URL_BASE; ?>assets/js/notificaciones.js"></script>
</body>
</html>