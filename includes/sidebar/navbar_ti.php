<?php
/**
 * Barra de navegación SUPERIOR para TI / Sistemas (prueba)
 * includes/sidebar/navbar_ti.php
 *
 * Mismo contenido que sidebar_ti.php, pero en una barra horizontal:
 *  - Solo se ven los títulos de las secciones.
 *  - En computadora el menú se abre al PASAR EL CURSOR (y también con clic).
 *  - En celular/tableta aparece el botón ☰ y todo se muestra en lista;
 *    cada sección se abre tocándola.
 *  - Bitácoras, Centro de Descargas, Órdenes de Servicio y Sala de Juntas
 *    se agrupan en "Más" para que la barra no se sature.
 *
 * Requiere Bootstrap 5.3 (bootstrap.bundle.min.js) en la página.
 * Se incluye en lugar de sidebar_ti.php.
 */

// Página actual para marcar el apartado activo
$current_page = basename($_SERVER['PHP_SELF']);
$filtro_estado_actual = $_GET['estado'] ?? '';
$en_maestro = (basename(dirname($_SERVER['PHP_SELF'])) === 'maestro');

// ---------------------------------------------------------------------
// Contadores (mismas consultas que sidebar_ti.php)
// ---------------------------------------------------------------------
try {
    if (!isset($pdo)) {
        require_once __DIR__ . '/../../config/database.php';
        $pdo = conectarDB();
    }

    $stmt = $pdo->query("
        SELECT
            SUM(CASE WHEN estado = 'pendiente' THEN 1 ELSE 0 END) as pendientes,
            SUM(CASE WHEN estado = 'en_proceso' THEN 1 ELSE 0 END) as en_proceso
        FROM solicitudes_atencion
    ");
    $stats_sidebar = $stmt->fetch();

    $stmt_ordenes = $pdo->prepare("
        SELECT COUNT(*) as total
        FROM ordenes_servicio_mantenimiento
        WHERE usuario_id = :usuario_id
        AND estado = 'pendiente_usuario'
    ");
    $stmt_ordenes->execute([':usuario_id' => $_SESSION['usuario_id']]);
    $ordenes_pendientes_validar = $stmt_ordenes->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

    $total_usuarios  = $pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn() ?: 0;
    $total_equipos   = $pdo->query("SELECT COUNT(*) FROM inventario_equipos WHERE estado = 'activo'")->fetchColumn() ?: 0;
    $mant_pendientes = $pdo->query("SELECT COUNT(*) FROM solicitudes_mantenimiento_ti WHERE estado = 'pendiente'")->fetchColumn() ?: 0;
    $total_acceso    = $pdo->query("SELECT COUNT(*) FROM acceso_equipos WHERE estado = 'activo'")->fetchColumn() ?: 0;

} catch (Exception $e) {
    $stats_sidebar = ['pendientes' => 0, 'en_proceso' => 0];
    $ordenes_pendientes_validar = 0;
    $total_usuarios = 0;
    $total_equipos = 0;
    $mant_pendientes = 0;
    $total_acceso = 0;
}

$pend_solicitudes = (int) ($stats_sidebar['pendientes'] ?? 0);
$proc_solicitudes = (int) ($stats_sidebar['en_proceso'] ?? 0);

// ---------------------------------------------------------------------
// Sección activa (se resalta el título en la barra)
// ---------------------------------------------------------------------
$paginas_seccion = [
    'solicitudes'    => ['gestion_solicitudes.php', 'cambiar_estado.php'],
    'usuarios'       => ['dashboard_usuarios.php', 'crear_usuario.php', 'editar_usuario.php'],
    'inventario'     => ['inventario.php', 'acceso_equipos.php', 'equipos_por_usuario.php',
                         'inventario_sistemas.php', 'importar_inventario.php', 'ver_equipo.php', 'editar_equipo.php'],
    'mantenimientos' => ['mantenimientos.php', 'ver_mantenimiento.php', 'solicitar_mantenimiento.php',
                         'crear_mantenimiento_historico.php', 'ver_mantenimiento_historico.php',
                         'editar_mantenimiento_historico.php', 'calendario_mantenimientos.php',
                         'programacion_mantenimientos.php'],
    'mas'            => ['bitacora_semanal.php', 'bitacora_aires.php', 'ordenes_servicio_mantenimiento.php',
                         'ver_orden_servicio.php', 'reservaciones_sala.php'],
];
$seccion_activa = function ($clave) use ($paginas_seccion, $current_page, $en_maestro) {
    if ($clave === 'mas' && $en_maestro) return true;
    return in_array($current_page, $paginas_seccion[$clave] ?? [], true);
};
$item_activo = function ($cond) {
    return $cond ? ' active" aria-current="page' : '';
};

$nombre_usuario = $_SESSION['nombre_completo'] ?? '';
$partes_nombre  = preg_split('/\s+/', trim($nombre_usuario));
$iniciales      = mb_strtoupper(mb_substr($partes_nombre[0] ?? '', 0, 1) . mb_substr($partes_nombre[1] ?? '', 0, 1));
?>

<style>
    /* ===== Barra superior Verden Core ===== */
    :root { --vc-nav-bg: #0f5a3a; --vc-nav-bg-2: #0b4a2f; }

    /* Sin sidebar: el contenido ocupa todo el ancho */
    body.vc-con-navbar .main-content { margin-left: 0 !important; width: 100% !important; max-width: 100% !important; }
    body.vc-con-navbar .dashboard-container { display: block; }

    .vc-navbar {
        background: linear-gradient(90deg, var(--vc-nav-bg), var(--vc-nav-bg-2));
        box-shadow: 0 2px 8px rgba(0,0,0,.15);
        position: sticky; top: 0; z-index: 1030;
        font-family: 'Poppins', system-ui, sans-serif;
        padding-top: .25rem; padding-bottom: .25rem;
    }
    .vc-navbar .navbar-brand { font-weight: 600; font-size: 1.05rem; display: flex; align-items: center; gap: .55rem; }
    .vc-navbar .vc-logo {
        width: 34px; height: 34px; border-radius: 8px; background: rgba(255,255,255,.16);
        display: inline-flex; align-items: center; justify-content: center; font-size: 1.1rem;
    }
    .vc-navbar .navbar-nav > .nav-item > .nav-link {
        color: rgba(255,255,255,.92); font-size: .9rem; font-weight: 500;
        border-radius: 8px; padding: .55rem .8rem; display: flex; align-items: center; gap: .4rem;
    }
    .vc-navbar .navbar-nav > .nav-item > .nav-link:hover,
    .vc-navbar .navbar-nav > .nav-item > .nav-link:focus,
    .vc-navbar .navbar-nav > .nav-item.show > .nav-link { background: rgba(255,255,255,.14); color: #fff; }
    .vc-navbar .navbar-nav > .nav-item > .nav-link.vc-activa { background: rgba(255,255,255,.22); color: #fff; }
    .vc-navbar .vc-badge-titulo { font-size: .68rem; padding: .2em .5em; }

    .vc-navbar .dropdown-menu {
        border: 1px solid #e3e9e6; border-radius: 10px; padding: .4rem;
        box-shadow: 0 10px 28px rgba(0,0,0,.18); min-width: 250px; margin-top: 0;
    }
    .vc-navbar .dropdown-header {
        font-size: .68rem; font-weight: 600; letter-spacing: .6px; text-transform: uppercase; color: #5b6b63;
        padding: .45rem .75rem .25rem;
    }
    .vc-navbar .dropdown-item {
        border-radius: 7px; font-size: .88rem; padding: .5rem .75rem;
        display: flex; align-items: center; gap: .55rem;
    }
    .vc-navbar .dropdown-item i { color: #0f5a3a; width: 1.1rem; text-align: center; }
    .vc-navbar .dropdown-item:hover, .vc-navbar .dropdown-item:focus { background: #e8f3ee; color: #0a3f28; }
    .vc-navbar .dropdown-item.active { background: #0f5a3a; color: #fff; }
    .vc-navbar .dropdown-item.active i { color: #fff; }
    .vc-navbar .dropdown-item .badge { margin-left: auto; }
    .vc-navbar .vc-avatar {
        width: 30px; height: 30px; border-radius: 50%; background: #fff; color: #0f5a3a;
        display: inline-flex; align-items: center; justify-content: center; font-weight: 600; font-size: .78rem;
    }

    /* Computadora (con mouse): abrir al pasar el cursor */
    @media (min-width: 1200px) and (hover: hover) {
        .vc-navbar .dropdown:hover > .dropdown-menu { display: block; }
        /* Menús alineados a la derecha (usuario): Bootstrap solo los alinea al hacer clic */
        .vc-navbar .dropdown-menu-end { right: 0; left: auto; }
        .vc-navbar .dropdown:hover > .nav-link { background: rgba(255,255,255,.14); color: #fff; }
        /* Puente invisible para que el menú no se cierre al bajar el cursor */
        .vc-navbar .dropdown > .dropdown-menu::before {
            content: ''; position: absolute; left: 0; right: 0; top: -8px; height: 8px;
        }
    }

    /* Celular / tableta: menú en lista */
    @media (max-width: 1199.98px) {
        .vc-navbar .navbar-collapse { padding: .5rem 0 .75rem; max-height: calc(100vh - 64px); overflow-y: auto; }
        .vc-navbar .navbar-nav > .nav-item > .nav-link { padding: .7rem .8rem; }
        .vc-navbar .dropdown-menu { box-shadow: none; border: 0; background: rgba(255,255,255,.08); }
        .vc-navbar .dropdown-header { color: rgba(255,255,255,.65); }
        .vc-navbar .dropdown-item { color: #fff; }
        .vc-navbar .dropdown-item i { color: rgba(255,255,255,.85); }
        .vc-navbar .dropdown-item:hover, .vc-navbar .dropdown-item:focus { background: rgba(255,255,255,.14); color: #fff; }
        .vc-navbar .dropdown-item.active { background: #fff; color: #0f5a3a; }
        .vc-navbar .dropdown-item.active i { color: #0f5a3a; }
    }

    /* Modo oscuro del sistema */
    body[data-theme="dark"] .vc-navbar .dropdown-menu { background: #2d2d2d; border-color: #404040; }
    body[data-theme="dark"] .vc-navbar .dropdown-item { color: #e0e0e0; }
    body[data-theme="dark"] .vc-navbar .dropdown-item:hover { background: #1f3d30; color: #fff; }
</style>

<nav class="navbar navbar-expand-xl navbar-dark vc-navbar" aria-label="Navegación principal">
    <div class="container-fluid px-3">

        <a class="navbar-brand" href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas.php">
            <span class="vc-logo"><i class="bi bi-laptop"></i></span>
            VerdenCore <small class="fw-normal text-white-50 d-none d-sm-inline">· Sistemas</small>
        </a>

        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#vcNavbarTI"
                aria-controls="vcNavbarTI" aria-expanded="false" aria-label="Abrir menú">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="vcNavbarTI">
            <ul class="navbar-nav me-auto mb-2 mb-xl-0 gap-xl-1">

                <!-- Inicio -->
                <li class="nav-item">
                    <a class="nav-link<?php echo $current_page == 'ti_sistemas.php' ? ' vc-activa" aria-current="page' : ''; ?>"
                       href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas.php">
                        <i class="bi bi-house-door"></i> Inicio
                    </a>
                </li>

                <!-- Solicitudes -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle<?php echo $seccion_activa('solicitudes') ? ' vc-activa' : ''; ?>"
                       href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Solicitudes
                        <?php if ($pend_solicitudes > 0): ?>
                            <span class="badge rounded-pill bg-warning text-dark vc-badge-titulo"><?php echo $pend_solicitudes; ?></span>
                        <?php endif; ?>
                    </a>
                    <ul class="dropdown-menu">
                        <li><h6 class="dropdown-header">Gestión de solicitudes</h6></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'gestion_solicitudes.php' && $filtro_estado_actual === ''); ?>"
                               href="<?php echo URL_BASE; ?>ti_sistemas/gestion_solicitudes.php">
                            <i class="bi bi-folder"></i> Todas las Solicitudes</a></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'gestion_solicitudes.php' && $filtro_estado_actual == 'pendiente'); ?>"
                               href="<?php echo URL_BASE; ?>ti_sistemas/gestion_solicitudes.php?estado=pendiente">
                            <i class="bi bi-clock-history"></i> Pendientes
                            <?php if ($pend_solicitudes > 0): ?><span class="badge bg-warning text-dark"><?php echo $pend_solicitudes; ?></span><?php endif; ?>
                        </a></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'gestion_solicitudes.php' && $filtro_estado_actual == 'en_proceso'); ?>"
                               href="<?php echo URL_BASE; ?>ti_sistemas/gestion_solicitudes.php?estado=en_proceso">
                            <i class="bi bi-gear"></i> En Proceso
                            <?php if ($proc_solicitudes > 0): ?><span class="badge bg-info text-dark"><?php echo $proc_solicitudes; ?></span><?php endif; ?>
                        </a></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'gestion_solicitudes.php' && $filtro_estado_actual == 'finalizada'); ?>"
                               href="<?php echo URL_BASE; ?>ti_sistemas/gestion_solicitudes.php?estado=finalizada">
                            <i class="bi bi-check-circle"></i> Finalizadas</a></li>
                    </ul>
                </li>

                <!-- Usuarios -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle<?php echo $seccion_activa('usuarios') ? ' vc-activa' : ''; ?>"
                       href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Usuarios
                    </a>
                    <ul class="dropdown-menu">
                        <li><h6 class="dropdown-header">Administración de usuarios</h6></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'dashboard_usuarios.php'); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/sistemas/gestion_usuarios/dashboard_usuarios.php">
                            <i class="bi bi-people"></i> Gestión de Usuarios
                            <?php if ($total_usuarios > 0): ?><span class="badge bg-secondary"><?php echo $total_usuarios; ?></span><?php endif; ?>
                        </a></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'crear_usuario.php'); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/sistemas/gestion_usuarios/crear_usuario.php">
                            <i class="bi bi-person-plus"></i> Nuevo Usuario</a></li>
                    </ul>
                </li>

                <!-- Inventario -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle<?php echo $seccion_activa('inventario') ? ' vc-activa' : ''; ?>"
                       href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Inventario
                    </a>
                    <ul class="dropdown-menu">
                        <li><h6 class="dropdown-header">Inventario</h6></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'inventario.php'); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/inventario.php">
                            <i class="bi bi-pc-display"></i> Inventario de Equipos
                            <?php if ($total_equipos > 0): ?><span class="badge bg-secondary"><?php echo $total_equipos; ?></span><?php endif; ?>
                        </a></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'acceso_equipos.php'); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/acceso_equipos.php">
                            <i class="bi bi-key"></i> Acceso Equipos
                            <?php if ($total_acceso > 0): ?><span class="badge bg-secondary"><?php echo $total_acceso; ?></span><?php endif; ?>
                        </a></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'equipos_por_usuario.php'); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/equipos_por_usuario.php">
                            <i class="bi bi-people"></i> Equipos por Usuario</a></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'inventario_sistemas.php'); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/sistemas/inventario/inventario_sistemas.php">
                            <i class="bi bi-box-seam"></i> Inventario Sistemas</a></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'importar_inventario.php'); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/importar_inventario.php">
                            <i class="bi bi-upload"></i> Importar Excel</a></li>
                    </ul>
                </li>

                <!-- Mantenimientos TI -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle<?php echo $seccion_activa('mantenimientos') ? ' vc-activa' : ''; ?>"
                       href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Mantenimientos TI
                        <?php if ($mant_pendientes > 0): ?>
                            <span class="badge rounded-pill bg-warning text-dark vc-badge-titulo"><?php echo $mant_pendientes; ?></span>
                        <?php endif; ?>
                    </a>
                    <ul class="dropdown-menu">
                        <li><h6 class="dropdown-header">Mantenimientos TI</h6></li>
                        <li><a class="dropdown-item<?php echo $item_activo(in_array($current_page, $paginas_seccion['mantenimientos'], true) && $current_page !== 'programacion_mantenimientos.php'); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/mantenimientos/mantenimientos.php">
                            <i class="bi bi-tools"></i> Mantenimientos
                            <?php if ($mant_pendientes > 0): ?><span class="badge bg-warning text-dark"><?php echo $mant_pendientes; ?></span><?php endif; ?>
                        </a></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'programacion_mantenimientos.php'); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/mantenimientos/programacion_mantenimientos.php">
                            <i class="bi bi-calendar-plus"></i> Programación</a></li>
                    </ul>
                </li>

                <!-- Más: Bitácoras, Descargas, Órdenes de Servicio, Sala de Juntas -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle<?php echo $seccion_activa('mas') ? ' vc-activa' : ''; ?>"
                       href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Más
                        <?php if ($ordenes_pendientes_validar > 0): ?>
                            <span class="badge rounded-pill bg-warning text-dark vc-badge-titulo"><?php echo $ordenes_pendientes_validar; ?></span>
                        <?php endif; ?>
                    </a>
                    <ul class="dropdown-menu">
                        <li><h6 class="dropdown-header">Bitácoras</h6></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'bitacora_semanal.php'); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/sistemas/bitacora_semanal/bitacora_semanal.php">
                            <i class="bi bi-journal-check"></i> Bitácora Semanal</a></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'bitacora_aires.php'); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/sistemas/bitacora_aires/bitacora_aires.php">
                            <i class="bi bi-snow"></i> Bitácora Aires AC</a></li>

                        <li><hr class="dropdown-divider"></li>
                        <li><h6 class="dropdown-header">Centro de descargas</h6></li>
                        <li><a class="dropdown-item<?php echo $item_activo($en_maestro); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/maestro/index.php">
                            <i class="bi bi-folder-symlink"></i> Apartado Maestro</a></li>

                        <li><hr class="dropdown-divider"></li>
                        <li><h6 class="dropdown-header">Órdenes de servicio</h6></li>
                        <li><a class="dropdown-item<?php echo $item_activo(in_array($current_page, ['ordenes_servicio_mantenimiento.php', 'ver_orden_servicio.php'], true)); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/ordenes_servicio/ordenes_servicio_mantenimiento.php">
                            <i class="bi bi-clipboard-check"></i> Órdenes de Mantenimiento
                            <?php if ($ordenes_pendientes_validar > 0): ?><span class="badge bg-warning text-dark"><?php echo $ordenes_pendientes_validar; ?></span><?php endif; ?>
                        </a></li>

                        <li><hr class="dropdown-divider"></li>
                        <li><h6 class="dropdown-header">Sala de juntas</h6></li>
                        <li><a class="dropdown-item<?php echo $item_activo($current_page == 'reservaciones_sala.php'); ?>"
                               href="<?php echo URL_BASE; ?>dashboard/reservaciones/reservaciones_sala.php">
                            <i class="bi bi-calendar-event"></i> Reservar Sala de Juntas</a></li>
                    </ul>
                </li>
            </ul>

            <!-- Usuario -->
            <ul class="navbar-nav">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="vc-avatar"><?php echo htmlspecialchars($iniciales ?: 'TI'); ?></span>
                        <span class="d-xl-none d-xxl-inline"><?php echo htmlspecialchars($nombre_usuario); ?></span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><h6 class="dropdown-header"><?php echo htmlspecialchars($nombre_usuario); ?></h6></li>
                        <li><span class="dropdown-item-text small"><span class="badge bg-danger">Administrador</span> Sistemas</span></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas.php?nav=lateral">
                            <i class="bi bi-layout-sidebar"></i> Volver al menú lateral</a></li>
                        <li><a class="dropdown-item text-danger" href="<?php echo URL_BASE; ?>auth/logout.php">
                            <i class="bi bi-box-arrow-right text-danger"></i> Cerrar Sesión</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<script>
    // Quita el margen del sidebar en la página que use esta barra
    document.body.classList.add('vc-con-navbar');
</script>