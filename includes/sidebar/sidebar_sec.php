<?php
/**
 * Sidebar para usuarios de Logística y Almacén de Residuos (módulo SEC)
 * includes/sidebar/sidebar_sec.php
 *
 * Bloque 9 — Reorganización:
 *   - Los ítems de "SALIDAS DE ENVASES" se separan según departamento:
 *
 *     LOGÍSTICA (o Ventas):
 *       · Salidas de Envases
 *       · Nueva SEC
 *       · Tipos de Envase (solo lectura)
 *       · Inventario (solo lectura)
 *       · Vueltas
 *       · Unidades de Transporte
 *
 *     ALMACÉN DE RESIDUOS:
 *       · Salidas de Envases
 *       · Tipos de Envase (CRUD)
 *       · Inventario
 *       · Movimientos de Inventario
 *       · Unidades de Transporte (solo lectura)
 */

// Protección de sesión
if (!isset($_SESSION['usuario_id'])) {
    if (function_exists('destruir_sesion')) {
        destruir_sesion();
    }
    $url_login = defined('URL_BASE') ? URL_BASE . 'auth/InicioSesion.php' : '/auth/InicioSesion.php';
    header('Location: ' . $url_login);
    exit;
}

$current_page = basename($_SERVER['PHP_SELF']);

require_once __DIR__ . '/../../config/database.php';

$dept_sb   = strtolower($_SESSION['departamento_codigo'] ?? $_SESSION['departamento'] ?? '');
$es_log_sb = ($dept_sb === 'logistica');
$es_alm_sb = ($dept_sb === 'almacen_residuos');

$pdo = conectarDB();

// Contador de órdenes de servicio pendientes del usuario
try {
    $stmt_ordenes = $pdo->prepare("
        SELECT COUNT(*) as total
        FROM ordenes_servicio_mantenimiento
        WHERE usuario_id = :usuario_id
        AND estado = 'pendiente_usuario'
    ");
    $stmt_ordenes->execute([':usuario_id' => $_SESSION['usuario_id']]);
    $ordenes_pendientes_validar = $stmt_ordenes->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
} catch (Exception $e) {
    $ordenes_pendientes_validar = 0;
}

// Contador de mantenimientos pendientes de firma del usuario
try {
    $stmt_mant = $pdo->prepare("
        SELECT COUNT(*) as total
        FROM solicitudes_mantenimiento_ti
        WHERE usuario_id = :usuario_id
        AND estado = 'finalizada'
    ");
    $stmt_mant->execute([':usuario_id' => $_SESSION['usuario_id']]);
    $mant_pendientes_firma = $stmt_mant->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
} catch (Exception $e) {
    $mant_pendientes_firma = 0;
}
?>

<!-- Botón Hamburguesa para Sidebar Responsive -->
<button class="hamburger-btn"
        type="button"
        aria-label="Abrir menú de navegación"
        aria-expanded="false"
        aria-controls="sidebar">
    <span class="hamburger-icon">
        <span></span>
        <span></span>
        <span></span>
    </span>
</button>

<!-- Overlay para cerrar sidebar en móvil -->
<div class="sidebar-overlay" aria-hidden="true"></div>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <i class="bi bi-truck text-white fs-1 mb-2"></i>
        <h4><?php echo htmlspecialchars($_SESSION['departamento_nombre']); ?></h4>
        <small class="text-white-50"><?php echo htmlspecialchars($_SESSION['nombre_completo']); ?></small>
    </div>

    <nav class="sidebar-nav">
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'inicio_sec.php' ? 'active' : ''; ?>"
                   href="<?php echo URL_BASE; ?>dashboard/salidas_envases/inicio_sec.php">
                    <i class="bi bi-house-door"></i> Inicio
                </a>
            </li>

            <hr class="text-white-50 my-2">
            <small class="text-white-50 px-3 fw-bold">SOLICITUDES PARA SISTEMAS</small>

            <li class="nav-item">
                <a class="nav-link" href="#" data-bs-toggle="modal" data-bs-target="#modalNuevaSolicitud">
                    <i class="bi bi-plus-circle"></i> Nueva Solicitud
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'listar.php' ? 'active' : ''; ?>"
                   href="<?php echo URL_BASE; ?>solicitudes/listar.php">
                    <i class="bi bi-list-ul"></i> Mis Solicitudes
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo in_array($current_page, ['mantenimientos.php', 'ver_mantenimiento.php', 'solicitar_mantenimiento.php', 'crear_mantenimiento_historico.php', 'ver_mantenimiento_historico.php', 'editar_mantenimiento_historico.php']) ? 'active' : ''; ?>"
                   href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/mantenimientos/mantenimientos.php">
                    <i class="bi bi-wrench"></i> Mis Mantenimientos
                    <?php if ($mant_pendientes_firma > 0): ?>
                    <span class="badge bg-warning text-dark ms-2"><?php echo $mant_pendientes_firma; ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'bitacora_aires.php' ? 'active' : ''; ?>"
                   href="<?php echo URL_BASE; ?>dashboard/sistemas/bitacora_aires/bitacora_aires.php">
                    <i class="bi bi-snow"></i> Control Aire Acondicionado
                </a>
            </li>

            <?php // =========================================================
                  // SECCIÓN SALIDAS DE ENVASES — dividida por departamento
                  // ========================================================= ?>

            <?php if ($es_alm_sb): // ---- ALMACÉN DE RESIDUOS ---- ?>
                <hr class="text-white-50 my-2">
                <small class="text-white-50 px-3 fw-bold">
                    <i class="bi bi-recycle"></i> SALIDAS DE ENVASES · ALMACÉN
                </small>

                <li class="nav-item">
                    <a class="nav-link <?php echo in_array($current_page, ['salidas_envases.php', 'ver_sec.php']) ? 'active' : ''; ?>"
                       href="<?php echo URL_BASE; ?>dashboard/salidas_envases/sec/salidas_envases.php">
                        <i class="bi bi-box-arrow-right"></i> Salidas de Envases
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page == 'tipos_envase.php' ? 'active' : ''; ?>"
                       href="<?php echo URL_BASE; ?>dashboard/salidas_envases/catalogo/tipos_envase.php">
                        <i class="bi bi-box2"></i> Tipos de Envase
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page == 'inventario.php' ? 'active' : ''; ?>"
                       href="<?php echo URL_BASE; ?>dashboard/salidas_envases/inventario/inventario.php">
                        <i class="bi bi-boxes"></i> Inventario
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page == 'unidades_transporte.php' ? 'active' : ''; ?>"
                       href="<?php echo URL_BASE; ?>dashboard/salidas_envases/unidades/unidades_transporte.php">
                        <i class="bi bi-truck-front"></i> Unidades de Transporte
                    </a>
                </li>

            <?php else: // ---- LOGÍSTICA (default para sidebar_sec) ---- ?>
                <hr class="text-white-50 my-2">
                <small class="text-white-50 px-3 fw-bold">
                    <i class="bi bi-truck"></i> SALIDAS DE ENVASES · LOGÍSTICA
                </small>

                <li class="nav-item">
                    <a class="nav-link <?php echo in_array($current_page, ['salidas_envases.php', 'ver_sec.php', 'editar_sec.php']) ? 'active' : ''; ?>"
                       href="<?php echo URL_BASE; ?>dashboard/salidas_envases/sec/salidas_envases.php">
                        <i class="bi bi-box-arrow-right"></i> Salidas de Envases
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page == 'nueva_sec.php' ? 'active' : ''; ?>"
                       href="<?php echo URL_BASE; ?>dashboard/salidas_envases/sec/nueva_sec.php">
                        <i class="bi bi-plus-circle"></i> Nueva SEC
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page == 'tipos_envase.php' ? 'active' : ''; ?>"
                       href="<?php echo URL_BASE; ?>dashboard/salidas_envases/catalogo/tipos_envase.php">
                        <i class="bi bi-box2"></i> Tipos de Envase
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page == 'inventario.php' ? 'active' : ''; ?>"
                       href="<?php echo URL_BASE; ?>dashboard/salidas_envases/inventario/inventario.php">
                        <i class="bi bi-boxes"></i> Inventario
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page == 'vueltas.php' ? 'active' : ''; ?>"
                       href="<?php echo URL_BASE; ?>dashboard/salidas_envases/vueltas/vueltas.php">
                        <i class="bi bi-arrow-repeat"></i> Vueltas
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page == 'unidades_transporte.php' ? 'active' : ''; ?>"
                       href="<?php echo URL_BASE; ?>dashboard/salidas_envases/unidades/unidades_transporte.php">
                        <i class="bi bi-truck-front"></i> Unidades de Transporte
                    </a>
                </li>
            <?php endif; ?>

            <?php if ($es_alm_sb): // Solicitudes de Servicio a Clientes (SSC) para Almacén ?>
            <hr class="text-white-50 my-2">
            <small class="text-white-50 px-3 fw-bold">SOLICITUDES DE SERVICIO</small>

            <li class="nav-item">
                <a class="nav-link <?php echo in_array($current_page, ['documentos_colaborativos.php', 'ver_documento.php']) ? 'active' : ''; ?>"
                   href="<?php echo URL_BASE; ?>dashboard/colaborativo/documentos_colaborativos.php">
                    <i class="bi bi-file-earmark-text"></i> Solicitudes de Servicio a Clientes
                </a>
            </li>
            <?php endif; ?>

            <?php if ($es_alm_sb): // Vale traje Tyvek solo para Almacén ?>
            <hr class="text-white-50 my-2">
            <small class="text-white-50 px-3 fw-bold">VALE TRAJE TYVEK</small>

            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'vales_epp.php' || $current_page == 'ver_vale_epp.php' ? 'active' : ''; ?>"
                   href="<?php echo URL_BASE; ?>dashboard/inventario_epp/vales_epp.php">
                    <i class="bi bi-file-earmark-text"></i> Ver Vales
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'crear_vale_epp.php' ? 'active' : ''; ?>"
                   href="<?php echo URL_BASE; ?>dashboard/inventario_epp/crear_vale_epp.php">
                    <i class="bi bi-file-earmark-plus text-warning"></i> Crear Vale Tyvek
                </a>
            </li>
            <?php endif; ?>

            <hr class="text-white-50 my-2">
            <small class="text-white-50 px-3 fw-bold">ÓRDENES DE SERVICIO</small>

            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'ordenes_servicio_mantenimiento.php' ? 'active' : ''; ?>"
                   href="<?php echo URL_BASE; ?>dashboard/ordenes_servicio/ordenes_servicio_mantenimiento.php">
                    <i class="bi bi-clipboard-check"></i> Órdenes de Mantenimiento
                    <?php if ($ordenes_pendientes_validar > 0): ?>
                    <span class="badge bg-warning text-dark ms-2"><?php echo $ordenes_pendientes_validar; ?></span>
                    <?php endif; ?>
                </a>
            </li>

            <hr class="text-white-50 my-2">
            <small class="text-white-50 px-3 fw-bold">SALA DE JUNTAS</small>

            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'reservaciones_sala.php' ? 'active' : ''; ?>"
                   href="<?php echo URL_BASE; ?>dashboard/reservaciones/reservaciones_sala.php">
                    <i class="bi bi-calendar-event"></i> Reservar Sala de Juntas
                </a>
            </li>

            <hr class="text-white-50 my-3">
            <li class="nav-item">
                <a class="nav-link text-white fw-bold" href="<?php echo URL_BASE; ?>auth/logout.php">
                    <i class="bi bi-box-arrow-right"></i> Cerrar Sesión
                </a>
            </li>
        </ul>
    </nav>
</aside>

<!-- Modal para crear nueva orden de servicio -->
<?php include __DIR__ . '/../ordenes_servicio/modal_crear_orden_servicio.php'; ?>