<?php
/**
 * Nueva Carta Responsiva (Resguardo de Bienes y Equipos de TI)
 * dashboard/sistemas/ti_sistemas/cartas_responsivas/nueva_carta.php
 *
 * Sin ?equipo_id  -> selector de equipo (laptop, celular, AIO, PC, computadora)
 * Con ?equipo_id  -> formulario prellenado con los datos del equipo y del USUARIO ASIGNADO
 *                   (si se elige otro usuario, al guardar el equipo se REASIGNA a ese usuario)
 * Parámetro opcional ?usuario_id= para preseleccionar el resguardatario
 * Área (departamento) filtra los usuarios; "Persona sin usuario" permite escribir el nombre a mano
 * Parámetro opcional ?volver=URL relativa (para regresar a Maestro / Equipos por Usuario / Ver Equipo)
 */

session_start();
require_once __DIR__ . '/../../../../config/config.php';
require_once __DIR__ . '/../../../../config/database.php';
require_once __DIR__ . '/../../../../includes/functions.php';
require_once __DIR__ . '/../../../../includes/sistemas/cartas_responsivas/cartas_responsivas_funciones.php';
require_once __DIR__ . '/../../../../includes/sistemas/fotos_equipo_funciones.php';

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

// Regreso: solo rutas internas relativas
$volver = trim($_GET['volver'] ?? ($_SESSION['form_data']['volver'] ?? ''));
if ($volver === '' || !preg_match('#^dashboard/[A-Za-z0-9_/\.\-]+\.php(\?[A-Za-z0-9_=&\-]*)?$#', $volver)) {
    $volver = 'dashboard/maestro/index.php';
}
$url_volver = URL_BASE . $volver;

$equipo_id = intval($_GET['equipo_id'] ?? ($_SESSION['form_data']['equipo_id'] ?? 0));
$form_data = $_SESSION['form_data'] ?? [];
$errores   = $_SESSION['form_errors'] ?? [];
unset($_SESSION['form_data'], $_SESSION['form_errors']);

$tipos_permitidos = cr_tipos_permitidos();
$equipo = null;

if ($equipo_id) {
    $equipo = cr_obtener_equipo($pdo, $equipo_id);
    if (!$equipo || !in_array($equipo['tipo_equipo'], $tipos_permitidos, true)) {
        establecer_alerta('error', 'El equipo no existe o su tipo no lleva carta responsiva.');
        header('Location: ' . URL_BASE . 'dashboard/sistemas/ti_sistemas/cartas_responsivas/nueva_carta.php?volver=' . urlencode($volver));
        exit;
    }
}

// ------------------------------------------------------------------
// PASO 1: selector de equipo
// ------------------------------------------------------------------
$equipos_lista = [];
if (!$equipo) {
    $marcadores = implode(',', array_fill(0, count($tipos_permitidos), '?'));
    $stmt = $pdo->prepare("SELECT ie.id, ie.codigo_interno, ie.hostname, ie.tipo_equipo, ie.marca, ie.modelo,
                                  ua.nombre_completo AS usuario_nombre,
                                  (SELECT cr.folio FROM cartas_responsivas cr
                                    WHERE cr.equipo_id = ie.id AND cr.estado = 'vigente'
                                    ORDER BY cr.id DESC LIMIT 1) AS carta_vigente
                           FROM inventario_equipos ie
                           LEFT JOIN usuarios ua ON ie.usuario_asignado_id = ua.id
                           WHERE ie.tipo_equipo IN ($marcadores)
                           ORDER BY ie.tipo_equipo, ie.codigo_interno");
    $stmt->execute($tipos_permitidos);
    $equipos_lista = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// ------------------------------------------------------------------
// PASO 2: datos para el formulario
// ------------------------------------------------------------------
$usuarios_resguardo = [];
$departamentos = [];
$nombres_manuales = [];
$fotos_equipo = [];
$usuario_actual = null;
$jefes = [];
$usuarios_activos = [];
$usuarios_sistemas = [];
$ultima = null;
$vigente = null;

if ($equipo) {
    // Resguardatario: cualquier usuario activo. Por defecto, el USUARIO ASIGNADO actual del equipo.
    $usuarios_resguardo = cr_usuarios_resguardo($pdo);
    $ids_activos = array_map('intval', array_column($usuarios_resguardo, 'id'));
    $actual_id = (int) ($equipo['usuario_asignado_id'] ?? 0);
    foreach ($usuarios_resguardo as $u) {
        if ((int) $u['id'] === $actual_id) $usuario_actual = $u;
    }

    // ?usuario_id= (desde Equipos por Usuario): preseleccionar ese usuario
    $usuario_preferido = intval($_GET['usuario_id'] ?? 0);
    if (!in_array($usuario_preferido, $ids_activos, true)) {
        $usuario_preferido = 0;
    }
    if (!in_array($actual_id, $ids_activos, true)) {
        $actual_id = 0; // asignado inactivo o sin asignar
    }

    // Área = departamento; filtra la lista de resguardatarios
    $departamentos = $pdo->query("SELECT id, nombre FROM departamentos WHERE activo = 1 ORDER BY nombre")
                         ->fetchAll(PDO::FETCH_ASSOC);
    $depto_de_usuario = array_column($usuarios_resguardo, 'departamento_id', 'id');

    // Nombres ya usados para personas sin usuario (sugerencias al escribir)
    $nombres_manuales = $pdo->query("SELECT DISTINCT resguardatario_nombre FROM cartas_responsivas
                                     WHERE usuario_id IS NULL ORDER BY resguardatario_nombre")->fetchAll(PDO::FETCH_COLUMN);
    $usuario_default = $usuario_preferido ?: $actual_id;
    $depto_default = $usuario_default ? (int) ($depto_de_usuario[$usuario_default] ?? 0)
                                      : (int) ($equipo['departamento_id'] ?? 0);
    $jefes = cr_jefes_por_departamento($pdo);
    $usuarios_activos = $pdo->query("SELECT id, nombre_completo FROM usuarios WHERE activo = 1 ORDER BY nombre_completo")
                            ->fetchAll(PDO::FETCH_ASSOC);
    $usuarios_sistemas = $pdo->query("SELECT u.id, u.nombre_completo
                                      FROM usuarios u
                                      LEFT JOIN departamentos d ON u.departamento_id = d.id
                                      WHERE u.activo = 1 AND (d.codigo = 'sistemas' OR LOWER(u.departamento) = 'sistemas')
                                      ORDER BY u.nombre_completo")->fetchAll(PDO::FETCH_ASSOC);
    $ultima = cr_ultima_carta_equipo($pdo, $equipo_id);

    // Fotos guardadas del equipo (Foto 1 de la carta se llena con una de ellas)
    foreach (fe_lados() as $lado_f => $texto_f) {
        if (fe_foto_existe($equipo['foto_' . $lado_f] ?? '')) {
            $fotos_equipo[$lado_f] = ['texto' => $texto_f, 'url' => fe_url_foto($equipo_id, $lado_f, $equipo['foto_' . $lado_f])];
        }
    }
    $origen_default = isset($fotos_equipo['trasera']) ? 'trasera' : (isset($fotos_equipo['frontal']) ? 'frontal' : 'subir');

    $stmt = $pdo->prepare("SELECT folio, resguardatario_nombre FROM cartas_responsivas
                           WHERE equipo_id = ? AND estado = 'vigente' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$equipo_id]);
    $vigente = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    // Valores por defecto (si el formulario regresa con errores, se respetan los capturados)
    if (!$form_data) {
        $acc_previos = $ultima ? array_filter(explode(',', (string) $ultima['accesorios'])) : [];
        $form_data = [
            'departamento_id'  => $depto_default ?: '',
            'usuario_id'       => $usuario_default ?: '',
            'cambiar_departamento' => '1',
            'nombre_comercial' => $ultima['nombre_comercial'] ?? '',
            'fecha_recepcion'  => date('Y-m-d'),
            'condicion'        => $ultima ? 'usado' : 'nuevo',
            'valor_comercial'  => $ultima['valor_comercial'] ?? '',
            'accesorios'       => $acc_previos,
            'accesorio_otro'   => $ultima['accesorio_otro'] ?? '',
            'observaciones'    => '',
            'foto_1_origen'    => $origen_default,
            'entrega_id'       => $_SESSION['usuario_id'],
        ];
    }
}

$accesorios_catalogo = cr_accesorios();
$current_page = basename(__FILE__);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nueva Carta Responsiva - Inventario TI</title>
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
        .equipo-opcion { cursor: pointer; border: 1px solid #e5e7eb; border-radius: 10px; padding: .7rem 1rem; margin-bottom: .5rem; display: flex; align-items: center; gap: .75rem; text-decoration: none; color: inherit; transition: all .15s; }
        .equipo-opcion:hover { border-color: #2563eb; background: #f8fbff; color: inherit; }
        .equipo-opcion .codigo { font-family: monospace; font-weight: 600; color: #1d4ed8; }
        .foto-preview { width: 100%; max-height: 160px; object-fit: contain; border: 1px dashed #cbd5e1; border-radius: 8px; display: none; margin-top: .5rem; }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include __DIR__ . '/../../../../includes/sidebar/sidebar_ti.php'; ?>

        <main class="main-content">
            <div class="container-fluid py-4">

                <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                    <div>
                        <h4 class="mb-0"><i class="bi bi-file-earmark-text me-2"></i>Nueva Carta Responsiva</h4>
                        <small class="text-muted">Resguardo de Bienes y Equipos de TI</small>
                    </div>
                    <a href="<?php echo htmlspecialchars($url_volver); ?>" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left me-1"></i>Volver
                    </a>
                </div>

                <?php echo mostrar_alerta(); ?>

                <?php if (!empty($errores)): ?>
                    <div class="alert alert-danger">
                        <strong>Errores encontrados:</strong>
                        <ul class="mb-0 mt-2">
                            <?php foreach ($errores as $error): ?>
                                <li><?php echo $error; ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

<?php if (!$equipo): ?>
                <!-- ===================== PASO 1: elegir equipo ===================== -->
                <div class="card">
                    <div class="card-body">
                        <div class="section-title"><i class="bi bi-search me-2"></i>Selecciona el equipo</div>
                        <input type="text" id="filtroEquipos" class="form-control mb-3"
                               placeholder="Buscar por c&oacute;digo, hostname, marca, modelo o usuario...">
                        <?php if (empty($equipos_lista)): ?>
                            <p class="text-muted mb-0">No hay laptops, celulares ni equipos de c&oacute;mputo registrados.</p>
                        <?php endif; ?>
                        <div id="listaEquipos">
                            <?php foreach ($equipos_lista as $eq): ?>
                                <a class="equipo-opcion"
                                   href="?equipo_id=<?php echo (int) $eq['id']; ?>&volver=<?php echo urlencode($volver); ?>"
                                   data-buscar="<?php echo htmlspecialchars(mb_strtolower(implode(' ', [$eq['codigo_interno'], $eq['hostname'], $eq['marca'], $eq['modelo'], $eq['usuario_nombre'], cr_nombre_tipo($eq['tipo_equipo'])]))); ?>">
                                    <i class="bi <?php echo $eq['tipo_equipo'] === 'celular' ? 'bi-phone' : ($eq['tipo_equipo'] === 'laptop' ? 'bi-laptop' : 'bi-display'); ?> fs-4 text-primary"></i>
                                    <div class="flex-grow-1">
                                        <span class="codigo"><?php echo htmlspecialchars($eq['codigo_interno']); ?></span>
                                        <small class="text-muted">&mdash; <?php echo cr_nombre_tipo($eq['tipo_equipo']); ?></small><br>
                                        <small class="text-muted">
                                            <?php echo htmlspecialchars(trim($eq['marca'] . ' ' . $eq['modelo']) ?: '—'); ?> &bull;
                                            <?php if ($eq['usuario_nombre']): ?>
                                                <i class="bi bi-person"></i> <?php echo htmlspecialchars($eq['usuario_nombre']); ?>
                                            <?php else: ?>
                                                <span class="text-danger">Sin usuario asignado</span>
                                            <?php endif; ?>
                                        </small>
                                    </div>
                                    <?php if ($eq['carta_vigente']): ?>
                                        <span class="badge bg-success-subtle text-success-emphasis border"><?php echo htmlspecialchars($eq['carta_vigente']); ?> vigente</span>
                                    <?php endif; ?>
                                    <i class="bi bi-chevron-right text-muted"></i>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

<?php else: ?>
                <!-- ===================== PASO 2: formulario ===================== -->
                <?php if ($vigente): ?>
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle me-1"></i>
                        Este equipo tiene la carta <strong><?php echo htmlspecialchars($vigente['folio']); ?></strong> vigente
                        (<?php echo htmlspecialchars($vigente['resguardatario_nombre']); ?>). Al guardar la nueva, esa carta pasar&aacute; a <strong>Devuelta</strong>.
                    </div>
                <?php endif; ?>

                <form action="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/cartas_responsivas/procesar_carta.php"
                      method="POST" enctype="multipart/form-data" id="formCarta">
                    <input type="hidden" name="accion" value="crear">
                    <input type="hidden" name="equipo_id" value="<?php echo (int) $equipo['id']; ?>">
                    <input type="hidden" name="volver" value="<?php echo htmlspecialchars($volver); ?>">

                    <div class="row g-4">
                        <div class="col-lg-8">

                            <!-- Equipo (solo lectura) -->
                            <div class="card mb-4">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="section-title flex-grow-1"><i class="bi bi-laptop me-2"></i>Art&iacute;culo</div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="detail-label">C&oacute;digo / Tipo</div>
                                            <div class="detail-value"><code><?php echo htmlspecialchars($equipo['codigo_interno']); ?></code> &mdash; <?php echo cr_nombre_tipo($equipo['tipo_equipo']); ?></div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="detail-label">Marca / Modelo</div>
                                            <div class="detail-value"><?php echo htmlspecialchars(trim($equipo['marca'] . ' ' . $equipo['modelo']) ?: '—'); ?></div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="detail-label">SN</div>
                                            <div class="detail-value"><code><?php echo htmlspecialchars($equipo['numero_serie'] ?: '—'); ?></code></div>
                                        </div>
                                        <?php if ($equipo['tipo_equipo'] === 'celular'): ?>
                                            <div class="col-md-4">
                                                <div class="detail-label">IMEI</div>
                                                <div class="detail-value"><code><?php echo htmlspecialchars($equipo['celular_imei'] ?: '—'); ?></code></div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="detail-label"># Celular</div>
                                                <div class="detail-value"><?php echo htmlspecialchars($equipo['celular_numero'] ?: '—'); ?></div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="detail-label">Contrase&ntilde;a</div>
                                                <div class="detail-value"><?php echo !empty($equipo['celular_contrasena']) ? '••••••••' : '—'; ?></div>
                                            </div>
                                        <?php endif; ?>
                                        <div class="col-md-6">
                                            <label class="detail-label d-block" for="nombre_comercial">No. comercial / Nombre comercial</label>
                                            <input type="text" name="nombre_comercial" id="nombre_comercial" class="form-control form-control-sm"
                                                   maxlength="100" placeholder="Ej: Galaxy A15, ThinkPad E14"
                                                   value="<?php echo htmlspecialchars($form_data['nombre_comercial'] ?? ''); ?>">
                                        </div>
                                    </div>
                                    <small class="text-muted d-block mt-2">
                                        <i class="bi bi-info-circle"></i> Marca, modelo, SN<?php echo $equipo['tipo_equipo'] === 'celular' ? ', IMEI, # celular y contrase&ntilde;a' : ''; ?>
                                        se toman del inventario. Para corregirlos,
                                        <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/editar_equipo.php?id=<?php echo (int) $equipo['id']; ?>&volver=<?php echo (int) $equipo['id']; ?>">edita el equipo</a>.
                                    </small>
                                </div>
                            </div>

                            <!-- Resguardatario -->
                            <div class="card mb-4">
                                <div class="card-body">
                                    <div class="section-title"><i class="bi bi-person-badge me-2"></i>Resguardatario</div>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label required">&Aacute;rea</label>
                                            <select name="departamento_id" id="departamento_id" class="form-select" required>
                                                <option value="">— Selecciona el &aacute;rea —</option>
                                                <?php foreach ($departamentos as $d): ?>
                                                    <option value="<?php echo (int) $d['id']; ?>"
                                                        <?php echo ((string) ($form_data['departamento_id'] ?? '') === (string) $d['id']) ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($d['nombre']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label required">Resguardatario (nuevo usuario del equipo)</label>
                                            <select name="usuario_id" id="usuario_id" class="form-select" required>
                                                <!-- Se llena por JS con los usuarios del área elegida -->
                                            </select>
                                            <small class="text-muted">
                                                Usuario asignado actual:
                                                <strong><?php echo $usuario_actual ? htmlspecialchars($usuario_actual['nombre_completo']) : 'ninguno'; ?></strong>
                                            </small>
                                        </div>
                                        <div class="col-12" id="grupoManual" style="display:none;">
                                            <label class="form-label required">Nombre completo de la persona</label>
                                            <input type="text" name="resguardatario_manual" id="resguardatario_manual" class="form-control" maxlength="150"
                                                   placeholder="Personal operativo sin usuario en la plataforma" list="listaNombresManuales" autocomplete="off"
                                                   value="<?php echo htmlspecialchars($form_data['resguardatario_manual'] ?? ''); ?>">
                                            <datalist id="listaNombresManuales">
                                                <?php foreach ($nombres_manuales as $nm): ?>
                                                    <option value="<?php echo htmlspecialchars($nm); ?>">
                                                <?php endforeach; ?>
                                            </datalist>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Puesto</label>
                                            <input type="text" name="puesto" id="puesto" class="form-control" maxlength="100"
                                                   value="<?php echo htmlspecialchars($form_data['puesto'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Jefe inmediato</label>
                                            <select name="jefe_inmediato_id" id="jefe_inmediato_id" class="form-select">
                                                <option value="">— Sin jefe inmediato —</option>
                                                <optgroup label="Jefes del &aacute;rea" id="grupoJefes"></optgroup>
                                                <optgroup label="Todos los usuarios">
                                                    <?php foreach ($usuarios_activos as $u): ?>
                                                        <option value="<?php echo (int) $u['id']; ?>"><?php echo htmlspecialchars($u['nombre_completo']); ?></option>
                                                    <?php endforeach; ?>
                                                </optgroup>
                                            </select>
                                        </div>
                                    </div>
                                    <small class="text-muted d-block mt-2">
                                        Elige el &aacute;rea y despu&eacute;s el resguardatario. Puesto y jefe se llenan solos; puedes ajustarlos para esta carta.
                                        Si la persona no tiene usuario en la plataforma, elige <em>Persona sin usuario</em> y escribe su nombre.
                                    </small>

                                    <!-- Aviso de reasignación (por JS) -->
                                    <div class="alert alert-warning mt-3 mb-0" id="avisoReasignacion" style="display:none;">
                                        <i class="bi bi-arrow-left-right me-1"></i>
                                        Al generar la carta, el equipo se <strong>reasignar&aacute;</strong>
                                        <?php if ($usuario_actual): ?>de <strong><?php echo htmlspecialchars($usuario_actual['nombre_completo']); ?></strong><?php endif; ?>
                                        a <strong id="avisoNuevoUsuario"></strong>.
                                        <span id="avisoSinUsuario" style="display:none;">
                                            Como no tiene usuario en la plataforma, el <em>Usuario Asignado</em> del inventario quedar&aacute; vac&iacute;o;
                                            el poseedor se ver&aacute; en el historial de cartas del equipo.
                                        </span>
                                        <div class="form-check mt-2">
                                            <input class="form-check-input" type="checkbox" name="cambiar_departamento" value="1" id="cambiar_departamento"
                                                   <?php echo !empty($form_data['cambiar_departamento']) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="cambiar_departamento">
                                                Cambiar tambi&eacute;n el departamento del equipo a <strong id="avisoNuevoDepto"></strong>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- Datos de la entrega -->
                            <div class="card mb-4">
                                <div class="card-body">
                                    <div class="section-title"><i class="bi bi-box-seam me-2"></i>Entrega</div>
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label required">Fecha de recepci&oacute;n</label>
                                            <input type="date" name="fecha_recepcion" class="form-control" required
                                                   value="<?php echo htmlspecialchars($form_data['fecha_recepcion'] ?? date('Y-m-d')); ?>">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label required d-block">Condici&oacute;n</label>
                                            <?php foreach (['nuevo' => 'Nuevo', 'usado' => 'Usado'] as $val => $txt): ?>
                                                <div class="form-check form-check-inline mt-1">
                                                    <input class="form-check-input" type="radio" name="condicion" id="cond_<?php echo $val; ?>"
                                                           value="<?php echo $val; ?>" required
                                                           <?php echo (($form_data['condicion'] ?? '') === $val) ? 'checked' : ''; ?>>
                                                    <label class="form-check-label" for="cond_<?php echo $val; ?>"><?php echo $txt; ?></label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Valor comercial (MXN)</label>
                                            <div class="input-group">
                                                <span class="input-group-text">$</span>
                                                <input type="number" name="valor_comercial" class="form-control" min="0" step="0.01" max="9999999999"
                                                       value="<?php echo htmlspecialchars((string) ($form_data['valor_comercial'] ?? '')); ?>">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label d-block">Accesorios entregados</label>
                                            <?php $acc_sel = (array) ($form_data['accesorios'] ?? []); ?>
                                            <?php foreach ($accesorios_catalogo as $clave => $texto): ?>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="checkbox" name="accesorios[]" id="acc_<?php echo $clave; ?>"
                                                           value="<?php echo $clave; ?>" <?php echo in_array($clave, $acc_sel, true) ? 'checked' : ''; ?>>
                                                    <label class="form-check-label" for="acc_<?php echo $clave; ?>"><?php echo htmlspecialchars($texto); ?></label>
                                                </div>
                                            <?php endforeach; ?>
                                            <input type="text" name="accesorio_otro" class="form-control form-control-sm mt-2" maxlength="150"
                                                   placeholder="Otro (opcional)" value="<?php echo htmlspecialchars($form_data['accesorio_otro'] ?? ''); ?>">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Observaciones</label>
                                            <textarea name="observaciones" class="form-control" rows="2" maxlength="150"
                                                      placeholder="M&aacute;x. 150 caracteres (la columna del formato es angosta)"><?php echo htmlspecialchars($form_data['observaciones'] ?? ''); ?></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Fotos -->
                            <div class="card mb-4">
                                <div class="card-body">
                                    <div class="section-title"><i class="bi bi-camera me-2"></i>Fotograf&iacute;as del equipo <small class="text-muted fw-normal">(JPG/PNG, m&aacute;x. 10 MB)</small></div>
                                    <div class="row g-3">
                                        <!-- Foto 1: foto guardada del equipo (se puede cambiar) -->
                                        <div class="col-md-6">
                                            <label class="form-label">Foto 1</label>
                                            <?php if ($fotos_equipo): ?>
                                                <?php foreach ($fotos_equipo as $lado_f => $f): ?>
                                                    <div class="form-check mb-1">
                                                        <input class="form-check-input origen-foto1" type="radio" name="foto_1_origen" id="origen_<?php echo $lado_f; ?>"
                                                               value="<?php echo $lado_f; ?>"
                                                               <?php echo ($form_data['foto_1_origen'] ?? '') === $lado_f ? 'checked' : ''; ?>>
                                                        <label class="form-check-label" for="origen_<?php echo $lado_f; ?>">Foto del equipo: <?php echo htmlspecialchars($f['texto']); ?></label>
                                                    </div>
                                                <?php endforeach; ?>
                                                <div class="form-check mb-2">
                                                    <input class="form-check-input origen-foto1" type="radio" name="foto_1_origen" id="origen_subir" value="subir"
                                                           <?php echo ($form_data['foto_1_origen'] ?? '') === 'subir' ? 'checked' : ''; ?>>
                                                    <label class="form-check-label" for="origen_subir">Cambiar: tomar / subir otra foto</label>
                                                </div>
                                                <?php foreach ($fotos_equipo as $lado_f => $f): ?>
                                                    <img src="<?php echo htmlspecialchars($f['url']); ?>" class="foto-preview foto-equipo" data-lado="<?php echo $lado_f; ?>" alt="">
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <input type="hidden" name="foto_1_origen" value="subir">
                                                <small class="text-muted d-block mb-2">
                                                    El equipo no tiene fotos guardadas. Puedes agregarlas en
                                                    <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/editar_equipo.php?id=<?php echo (int) $equipo['id']; ?>&volver=<?php echo (int) $equipo['id']; ?>">Editar equipo</a>
                                                    para que salgan solas en las siguientes cartas.
                                                </small>
                                            <?php endif; ?>
                                            <div id="grupoSubirFoto1" style="<?php echo ($fotos_equipo && ($form_data['foto_1_origen'] ?? '') !== 'subir') ? 'display:none;' : ''; ?>">
                                                <input type="file" name="foto_1" class="form-control input-foto" accept=".jpg,.jpeg,.png" data-preview="prev_1">
                                                <img id="prev_1" class="foto-preview" alt="">
                                            </div>
                                        </div>

                                        <!-- Foto 2: se toma y se sube en cada carta -->
                                        <div class="col-md-6">
                                            <label class="form-label">Foto 2</label>
                                            <input type="file" name="foto_2" class="form-control input-foto" accept=".jpg,.jpeg,.png" data-preview="prev_2">
                                            <img id="prev_2" class="foto-preview" alt="">
                                        </div>
                                    </div>
                                    <small class="text-muted d-block mt-2">
                                        Cambiar la Foto 1 aqu&iacute; solo afecta a esta carta; la foto guardada del equipo no cambia.
                                    </small>
                                </div>
                            </div>
                        </div>

                        <!-- Panel lateral -->
                        <div class="col-lg-4">
                            <div class="card position-sticky" style="top:1rem;">
                                <div class="card-body">
                                    <h6 class="fw-bold mb-3">Firmas</h6>
                                    <label class="form-label">Entrega (Sistemas)</label>
                                    <select name="entrega_id" class="form-select mb-2" required>
                                        <?php foreach ($usuarios_sistemas as $u): ?>
                                            <option value="<?php echo (int) $u['id']; ?>"
                                                <?php echo ((string) ($form_data['entrega_id'] ?? '') === (string) $u['id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($u['nombre_completo']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="text-muted d-block mb-3">
                                        Elabor&oacute;: <?php echo htmlspecialchars($_SESSION['nombre_completo'] ?? ''); ?>
                                    </small>
                                    <button type="submit" class="btn btn-primary w-100 mb-2">
                                        <i class="bi bi-check-circle me-1"></i>Generar Carta
                                    </button>
                                    <a href="<?php echo htmlspecialchars($url_volver); ?>" class="btn btn-outline-secondary w-100">Cancelar</a>
                                    <hr>
                                    <small class="text-muted">
                                        Despu&eacute;s de generarla podr&aacute;s descargar el Word, imprimirlo para firma y subir el escaneo firmado.
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
<?php endif; ?>

            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo URL_BASE; ?>assets/js/sidebar-toggle.js"></script>
    <script src="<?php echo URL_BASE; ?>assets/js/notificaciones.js"></script>
    <script>
    // ---------------- Paso 1: filtro de equipos ----------------
    (function () {
        const filtro = document.getElementById('filtroEquipos');
        if (!filtro) return;
        filtro.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('#listaEquipos .equipo-opcion').forEach(el => {
                el.style.display = (!q || el.dataset.buscar.includes(q)) ? '' : 'none';
            });
        });
    })();

    // ---------------- Paso 2: área -> resguardatario -> puesto / jefe ----------------
    (function () {
        const selArea = document.getElementById('departamento_id');
        if (!selArea) return;
        const USUARIOS = <?php echo json_encode(array_map(fn($u) => [
            'id' => (int) $u['id'], 'nombre' => $u['nombre_completo'],
            'puesto' => $u['puesto'] ?? '', 'depto' => (int) $u['departamento_id'],
        ], $usuarios_resguardo), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
        const JEFES = <?php echo json_encode($jefes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
        const ACTUAL_ID = <?php echo (int) $actual_id; ?>;
        const selUsuario = document.getElementById('usuario_id');
        const selJefe = document.getElementById('jefe_inmediato_id');
        const grupoJefes = document.getElementById('grupoJefes');
        const grupoManual = document.getElementById('grupoManual');
        const inpManual = document.getElementById('resguardatario_manual');
        const puesto = document.getElementById('puesto');
        const aviso = document.getElementById('avisoReasignacion');
        // Valores con los que regresó el formulario (errores): respetarlos al cargar
        const inicial = {
            usuario: <?php echo json_encode((string) ($form_data['usuario_id'] ?? '')); ?>,
            jefe: <?php echo json_encode((string) ($form_data['jefe_inmediato_id'] ?? '')); ?>,
            puesto: <?php echo json_encode(isset($form_data['puesto'])); ?>
        };

        function llenarUsuarios(seleccion) {
            const depto = parseInt(selArea.value, 10) || 0;
            selUsuario.innerHTML = '';
            const vacio = new Option(depto ? '— Selecciona el usuario —' : '— Primero elige el área —', '');
            selUsuario.add(vacio);
            USUARIOS.filter(u => u.depto === depto).forEach(u => {
                const o = new Option(u.nombre + (u.id === ACTUAL_ID ? ' (asignado actualmente)' : ''), String(u.id));
                o.dataset.puesto = u.puesto;
                selUsuario.add(o);
            });
            if (depto) selUsuario.add(new Option('✎ Persona sin usuario en la plataforma…', 'manual'));
            selUsuario.value = seleccion || '';
            if (selUsuario.value !== (seleccion || '')) selUsuario.value = '';
        }

        function llenarJefes(usuarioId, esCarga) {
            const depto = selArea.value;
            const lista = (JEFES[depto] || []).filter(j => j.id !== usuarioId);
            grupoJefes.innerHTML = '';
            lista.forEach(j => grupoJefes.appendChild(new Option(j.nombre, String(j.id))));
            grupoJefes.style.display = lista.length ? '' : 'none';
            selJefe.value = (esCarga && inicial.jefe !== '') ? inicial.jefe : (lista.length ? String(lista[0].id) : '');
        }

        function alCambiarUsuario(esCarga) {
            const valor = selUsuario.value;
            const esManual = valor === 'manual';
            const usuarioId = (valor && !esManual) ? parseInt(valor, 10) : 0;

            grupoManual.style.display = esManual ? '' : 'none';
            inpManual.required = esManual;

            if (!(esCarga && inicial.puesto)) {
                const op = selUsuario.selectedOptions[0];
                puesto.value = (usuarioId && op) ? (op.dataset.puesto || '') : '';
            }
            llenarJefes(usuarioId, esCarga);
            actualizarAviso();
        }

        function actualizarAviso() {
            const valor = selUsuario.value;
            const esManual = valor === 'manual';
            const usuarioId = (valor && !esManual) ? parseInt(valor, 10) : 0;
            const reasigna = esManual || (usuarioId && usuarioId !== ACTUAL_ID);
            if (!reasigna) { aviso.style.display = 'none'; return; }
            const nombre = esManual ? (inpManual.value.trim() || 'la persona indicada')
                                    : selUsuario.selectedOptions[0].textContent.trim();
            document.getElementById('avisoNuevoUsuario').textContent = nombre;
            document.getElementById('avisoNuevoDepto').textContent = selArea.selectedOptions[0]?.textContent.trim() || '—';
            document.getElementById('avisoSinUsuario').style.display = esManual ? '' : 'none';
            aviso.style.display = '';
        }

        selArea.addEventListener('change', () => { llenarUsuarios(''); alCambiarUsuario(false); });
        selUsuario.addEventListener('change', () => alCambiarUsuario(false));
        inpManual.addEventListener('input', actualizarAviso);

        llenarUsuarios(inicial.usuario);
        alCambiarUsuario(true);
    })();
    // ---------------- Foto 1: foto del equipo o subir otra ----------------
    (function () {
        const radios = document.querySelectorAll('.origen-foto1');
        if (!radios.length) return;
        const grupoSubir = document.getElementById('grupoSubirFoto1');
        function aplicar() {
            const sel = document.querySelector('.origen-foto1:checked');
            const origen = sel ? sel.value : 'subir';
            document.querySelectorAll('.foto-equipo').forEach(img => {
                img.style.display = img.dataset.lado === origen ? 'block' : 'none';
            });
            grupoSubir.style.display = origen === 'subir' ? '' : 'none';
        }
        radios.forEach(r => r.addEventListener('change', aplicar));
        aplicar();
    })();

    // ---------------- Vista previa de fotos ----------------
    document.querySelectorAll('.input-foto').forEach(inp => {
        inp.addEventListener('change', function () {
            const img = document.getElementById(this.dataset.preview);
            if (this.files && this.files[0]) {
                img.src = URL.createObjectURL(this.files[0]);
                img.style.display = 'block';
            } else {
                img.removeAttribute('src');
                img.style.display = 'none';
            }
        });
    });
    </script>
</body>
</html>