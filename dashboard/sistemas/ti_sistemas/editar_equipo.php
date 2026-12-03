<?php
/**
 * Editar Equipo del Inventario v2.0
 * dashboard/sistemas/ti_sistemas/editar_equipo.php
 */

session_start();
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../includes/functions.php';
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

// --- Navegación: a qué vista regresar (Volver, Cancelar y después de guardar) ---
// volver = id del equipo cuya vista abrir; desde = equipo del que venía esa vista
$volver_id = intval($_GET['volver'] ?? 0);
$desde_id  = intval($_GET['desde'] ?? 0);
$url_regreso = $volver_id
    ? URL_BASE . 'dashboard/sistemas/ti_sistemas/ver_equipo.php?id=' . $volver_id . ($desde_id ? '&desde=' . $desde_id : '')
    : URL_BASE . 'dashboard/sistemas/ti_sistemas/inventario.php';

$pdo = conectarDB();

$stmt = $pdo->prepare("SELECT * FROM inventario_equipos WHERE id = ?");
$stmt->execute([$equipo_id]);
$equipo = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$equipo) {
    establecer_alerta('error', 'Equipo no encontrado.');
    header('Location: ' . URL_BASE . 'dashboard/sistemas/ti_sistemas/inventario.php');
    exit;
}

$departamentos = $pdo->query("SELECT id, codigo, nombre FROM departamentos WHERE activo = 1 ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
$usuarios = $pdo->query("SELECT id, nombre_completo FROM usuarios WHERE activo = 1 ORDER BY nombre_completo")->fetchAll(PDO::FETCH_ASSOC);

$form_data = $_SESSION['form_data'] ?? $equipo;
$errores = $_SESSION['form_errors'] ?? [];
unset($_SESSION['form_data'], $_SESSION['form_errors']);

$current_page = basename(__FILE__);

$tipos_equipo = [
    'all_in_one'   => ['nombre' => 'All In One',    'icono' => 'bi-display'],
    'pc'           => ['nombre' => 'PC',             'icono' => 'bi-pc-display'],
    'laptop'       => ['nombre' => 'Laptop',         'icono' => 'bi-laptop'],
    'monitor'      => ['nombre' => 'Monitor',        'icono' => 'bi-display'],
    'mouse'        => ['nombre' => 'Mouse',          'icono' => 'bi-mouse'],
    'teclado'      => ['nombre' => 'Teclado',        'icono' => 'bi-keyboard'],
    'impresora'    => ['nombre' => 'Impresora',      'icono' => 'bi-printer'],
    'access_point' => ['nombre' => 'Access Point',   'icono' => 'bi-wifi'],
    'switch'       => ['nombre' => 'Switch',         'icono' => 'bi-diagram-3'],
    'camara'       => ['nombre' => 'C&aacute;mara',  'icono' => 'bi-camera-video'],
    'celular'      => ['nombre' => 'Celular',        'icono' => 'bi-phone'],
    'pantalla_tv'  => ['nombre' => 'Pantalla TV',    'icono' => 'bi-tv'],
    'nobreak'      => ['nombre' => 'Nobreak',        'icono' => 'bi-battery-charging'],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar <?php echo htmlspecialchars($equipo['hostname'] ?: $equipo['codigo_interno']); ?> - Inventario TI</title>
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
        .form-section { margin-bottom: 1.5rem; }
        .form-section-title {
            font-weight: 600; font-size: 0.95rem; color: #2c3e50;
            padding-bottom: 0.5rem; border-bottom: 2px solid #e9ecef; margin-bottom: 1rem;
        }
        .tipo-card {
            text-align: center; padding: 0.8rem 0.5rem; border: 2px solid #e9ecef;
            border-radius: 10px; cursor: pointer; transition: all 0.2s;
        }
        .tipo-card:hover { border-color: #0d6efd; background: rgba(13,110,253,0.03); }
        .tipo-card.selected { border-color: #0d6efd; background: rgba(13,110,253,0.08); }
        .tipo-card .icon-container { font-size: 1.3rem; margin-bottom: 0.3rem; color: #0d6efd; }
        .tipo-card span { font-size: 0.75rem; }
        label.required::after { content: ' *'; color: #dc3545; }
    </style>
</head>
<body>
    
    <div class="dashboard-container">
        <?php include __DIR__ . '/../../../includes/sidebar/sidebar_ti.php'; ?>

        <main class="main-content">
            <div class="content-wrapper">
                
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h4 class="mb-0"><i class="bi bi-pencil-square me-2"></i>Editar Equipo</h4>
                        <small class="text-muted"><?php echo htmlspecialchars($equipo['hostname'] ?: $equipo['codigo_interno']); ?></small>
                    </div>
                    <a href="<?php echo htmlspecialchars($url_regreso); ?>" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left me-1"></i>Volver
                    </a>
                </div>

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

                <form action="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/procesar_equipo.php" 
                      method="POST" id="formEditarEquipo" enctype="multipart/form-data">
                    <input type="hidden" name="accion" value="editar">
                    <input type="hidden" name="equipo_id" value="<?php echo $equipo_id; ?>">
                    <input type="hidden" name="volver_id" value="<?php echo $volver_id; ?>">
                    <input type="hidden" name="desde_id" value="<?php echo $desde_id; ?>">
                    
                    <div class="row">
                        <div class="col-lg-8">
                            <!-- Tipo de Equipo -->
                            <div class="card mb-3">
                                <div class="card-body">
                                    <div class="form-section">
                                        <div class="form-section-title"><i class="bi bi-tag me-2"></i>Tipo de Equipo</div>
                                        <div class="row g-2">
                                            <?php foreach ($tipos_equipo as $key => $tipo): ?>
                                                <div class="col-4 col-md-3 col-lg-2">
                                                    <div class="tipo-card <?php echo ($form_data['tipo_equipo'] ?? '') === $key ? 'selected' : ''; ?>"
                                                         onclick="seleccionarTipo('<?php echo $key; ?>')">
                                                        <div class="icon-container"><i class="bi <?php echo $tipo['icono']; ?>"></i></div>
                                                        <span class="fw-medium"><?php echo $tipo['nombre']; ?></span>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <input type="hidden" name="tipo_equipo" id="inputTipoEquipo" 
                                               value="<?php echo htmlspecialchars($form_data['tipo_equipo'] ?? ''); ?>" required>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Identificaci&oacute;n -->
                            <div class="card mb-3">
                                <div class="card-body">
                                    <div class="form-section">
                                        <div class="form-section-title"><i class="bi bi-upc-scan me-2"></i>Identificaci&oacute;n</div>
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label required">C&oacute;digo Interno</label>
                                                <input type="text" name="codigo_interno" class="form-control" 
                                                       value="<?php echo htmlspecialchars($form_data['codigo_interno'] ?? ''); ?>"
                                                       required maxlength="50" style="text-transform:uppercase;">
                                            </div>
                                            <div class="col-md-6" id="grupoHostname" style="display:none;">
                                                <label class="form-label">Hostname</label>
                                                <input type="text" name="hostname" id="inputHostname" class="form-control" 
                                                       value="<?php echo htmlspecialchars($form_data['hostname'] ?? ''); ?>"
                                                       maxlength="50" style="text-transform:uppercase; font-family:monospace;">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">N&uacute;mero de Serie</label>
                                                <input type="text" name="numero_serie" class="form-control" 
                                                       value="<?php echo htmlspecialchars($form_data['numero_serie'] ?? ''); ?>">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Marca</label>
                                                <input type="text" name="marca" class="form-control" 
                                                       value="<?php echo htmlspecialchars($form_data['marca'] ?? ''); ?>">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Modelo</label>
                                                <input type="text" name="modelo" class="form-control" 
                                                       value="<?php echo htmlspecialchars($form_data['modelo'] ?? ''); ?>"
                                                       maxlength="100" placeholder="Ej: V241E, Latitude 5490">
                                            </div>

                                            <!-- Datos de Celular (solo tipo Celular) -->
                                            <div class="col-12" id="grupoCelular" style="display:none;">
                                                <div class="row g-3">
                                                    <div class="col-md-4">
                                                        <label class="form-label">IMEI</label>
                                                        <input type="text" name="celular_imei" id="inputCelularImei" class="form-control"
                                                               value="<?php echo htmlspecialchars($form_data['celular_imei'] ?? ''); ?>"
                                                               maxlength="50" placeholder="15 d&iacute;gitos (doble SIM: IMEI1 / IMEI2)"
                                                               style="font-family:monospace;">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label"># Celular</label>
                                                        <input type="text" name="celular_numero" id="inputCelularNumero" class="form-control"
                                                               value="<?php echo htmlspecialchars($form_data['celular_numero'] ?? ''); ?>"
                                                               maxlength="20" placeholder="Ej: 444 123 4567">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label">Contrase&ntilde;a</label>
                                                        <input type="text" name="celular_contrasena" id="inputCelularContrasena" class="form-control"
                                                               value="<?php echo htmlspecialchars($form_data['celular_contrasena'] ?? ''); ?>"
                                                               maxlength="100" autocomplete="off" placeholder="PIN o patr&oacute;n de desbloqueo">
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Fotos del equipo (solo tipos que llevan carta responsiva) -->
                                            <div class="col-12" id="grupoFotos" style="display:none;">
                                                <div class="row g-3">
                                                    <?php foreach (fe_lados() as $lado_f => $texto_f): $ruta_f = $equipo['foto_' . $lado_f] ?? ''; ?>
                                                    <div class="col-md-6">
                                                        <label class="form-label">Foto: <?php echo $texto_f; ?></label>
                                                        <?php if (fe_foto_existe($ruta_f)): ?>
                                                            <div class="mb-2">
                                                                <img src="<?php echo htmlspecialchars(fe_url_foto($equipo_id, $lado_f, $ruta_f)); ?>"
                                                                     alt="<?php echo $texto_f; ?>" style="max-width:100%;max-height:160px;border-radius:8px;border:1px solid #e5e7eb;">
                                                            </div>
                                                            <div class="form-check mb-2">
                                                                <input class="form-check-input" type="checkbox" name="quitar_foto_<?php echo $lado_f; ?>" value="1" id="quitar_foto_<?php echo $lado_f; ?>">
                                                                <label class="form-check-label small" for="quitar_foto_<?php echo $lado_f; ?>">Quitar esta foto</label>
                                                            </div>
                                                        <?php endif; ?>
                                                        <input type="file" name="foto_<?php echo $lado_f; ?>" class="form-control" accept=".jpg,.jpeg,.png">
                                                        <small class="text-muted"><?php echo fe_foto_existe($ruta_f) ? 'Para reemplazarla, sube otra.' : 'JPG o PNG, m&aacute;x. 10 MB.'; ?></small>
                                                    </div>
                                                    <?php endforeach; ?>
                                                </div>
                                                <small class="text-muted d-block mt-1">
                                                    <i class="bi bi-info-circle"></i> Se guardan en la carpeta del C&oacute;digo Interno y se usan en la Carta Responsiva.
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Asignaci&oacute;n -->
                            <div class="card mb-3">
                                <div class="card-body">
                                    <div class="form-section">
                                        <div class="form-section-title"><i class="bi bi-person-badge me-2"></i>Asignaci&oacute;n y Ubicaci&oacute;n</div>
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label required">Ubicaci&oacute;n F&iacute;sica</label>
                                                <input type="text" name="ubicacion" class="form-control" 
                                                       value="<?php echo htmlspecialchars($form_data['ubicacion'] ?? ''); ?>" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Departamento</label>
                                                <select name="departamento_id" class="form-select">
                                                    <option value="">Sin asignar</option>
                                                    <?php foreach ($departamentos as $d): ?>
                                                        <option value="<?php echo $d['id']; ?>" 
                                                                <?php echo (($form_data['departamento_id'] ?? '') == $d['id']) ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($d['nombre']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6" id="grupoEquipoPrincipal" style="display:none;">
                                                <label class="form-label">Id equipo principal</label>
                                                <div class="form-control bg-light" style="font-family:monospace;">
                                                    <?php echo htmlspecialchars($equipo['personal_asignado'] ?: '—'); ?>
                                                </div>
                                                <small class="text-muted">Se administra desde &quot;Perif&eacute;ricos vinculados&quot; del equipo padre.</small>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Usuario Asignado</label>
                                                <select name="usuario_asignado_id" id="usuario_asignado_id" class="form-select">
                                                    <option value="">Sin asignar</option>
                                                    <?php foreach ($usuarios as $u): ?>
                                                        <option value="<?php echo $u['id']; ?>"
                                                                <?php echo (($form_data['usuario_asignado_id'] ?? '') == $u['id']) ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($u['nombre_completo']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Segundo Usuario Asignado</label>
                                                <select name="usuario_asignado_2_id" id="usuario_asignado_2_id" class="form-select">
                                                    <option value="">Sin asignar</option>
                                                    <?php foreach ($usuarios as $u): ?>
                                                        <option value="<?php echo $u['id']; ?>"
                                                                <?php echo (($form_data['usuario_asignado_2_id'] ?? '') == $u['id']) ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($u['nombre_completo']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <small class="text-muted">Opcional. &Uacute;salo solo si el equipo es compartido por dos personas.</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Detalles -->
                            <div class="card mb-3">
                                <div class="card-body">
                                    <div class="form-section">
                                        <div class="form-section-title"><i class="bi bi-gear me-2"></i>Detalles Adicionales</div>
                                        <div class="row g-3">
                                            <div class="col-md-4">
                                                <label class="form-label">Estado</label>
                                                <select name="estado" class="form-select">
                                                    <option value="activo" <?php echo ($form_data['estado'] ?? '') === 'activo' ? 'selected' : ''; ?>>Activo</option>
                                                    <option value="inactivo" <?php echo ($form_data['estado'] ?? '') === 'inactivo' ? 'selected' : ''; ?>>Inactivo</option>
                                                    <option value="resguardado" <?php echo ($form_data['estado'] ?? '') === 'resguardado' ? 'selected' : ''; ?>>Resguardado</option>
                                                    <option value="dispuesto" <?php echo ($form_data['estado'] ?? '') === 'dispuesto' ? 'selected' : ''; ?>>Dispuesto</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Fecha Adquisici&oacute;n</label>
                                                <input type="date" name="fecha_adquisicion" class="form-control" 
                                                       value="<?php echo htmlspecialchars($form_data['fecha_adquisicion'] ?? ''); ?>">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Correo Asignado</label>
                                                <input type="email" name="correo_asignado" class="form-control" 
                                                       value="<?php echo htmlspecialchars($form_data['correo_asignado'] ?? ''); ?>">
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label">Notas</label>
                                                <textarea name="notas" class="form-control" rows="3"><?php echo htmlspecialchars($form_data['notas'] ?? ''); ?></textarea>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-lg-4">
                            <div class="card position-sticky" style="top:1rem;">
                                <div class="card-body">
                                    <h6 class="fw-bold mb-3">Acciones</h6>
                                    <button type="submit" class="btn btn-primary w-100 mb-2">
                                        <i class="bi bi-check-circle me-1"></i>Guardar Cambios
                                    </button>
                                    <hr>
                                    <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/ver_equipo.php?id=<?php echo $equipo_id; ?>" class="btn btn-outline-info w-100 mb-2">
                                        <i class="bi bi-eye me-1"></i>Ver Detalle
                                    </a>
                                    <a href="<?php echo htmlspecialchars($url_regreso); ?>" class="btn btn-outline-secondary w-100">
                                        Cancelar
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
                
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo URL_BASE; ?>assets/js/sidebar-toggle.js"></script>
    <script src="<?php echo URL_BASE; ?>assets/js/notificaciones.js"></script>
    <script>
    // Tipos que pueden depender de un equipo principal (periféricos)
    const TIPOS_PERIFERICOS = ['monitor', 'mouse', 'teclado'];
    // Tipos que tienen hostname en la red (equipos de cómputo)
    const TIPOS_CON_HOSTNAME = ['all_in_one', 'pc', 'laptop', 'computadora'];

    // Muestra/oculta los campos según el tipo.
    // limpiar = true solo cuando el usuario cambia el tipo; al cargar la página
    // NO se borra nada para no perder datos que ya existen en la base.
    // Fotos del equipo: solo laptop, celular, All In One, PC y computadora
    const TIPOS_CON_FOTOS = <?php echo json_encode(cr_tipos_permitidos()); ?>;
    function actualizarCamposFotos(tipo) {
        const grupo = document.getElementById('grupoFotos');
        if (grupo) grupo.style.display = TIPOS_CON_FOTOS.includes(tipo) ? '' : 'none';
    }

    function actualizarCamposPorTipo(tipo, limpiar) {
        const grupoHost = document.getElementById('grupoHostname');
        const inputHost = document.getElementById('inputHostname');
        const tieneHostname = TIPOS_CON_HOSTNAME.includes(tipo);
        if (grupoHost) grupoHost.style.display = tieneHostname ? '' : 'none';
        if (inputHost && limpiar && !tieneHostname) inputHost.value = '';

        const grupoPrincipal = document.getElementById('grupoEquipoPrincipal');
        if (grupoPrincipal) grupoPrincipal.style.display = TIPOS_PERIFERICOS.includes(tipo) ? '' : 'none';

        // IMEI / # Celular / Contraseña: solo para Celular
        const grupoCelular = document.getElementById('grupoCelular');
        const esCelular = (tipo === 'celular');
        if (grupoCelular) grupoCelular.style.display = esCelular ? '' : 'none';
        if (limpiar && !esCelular) {
            ['inputCelularImei', 'inputCelularNumero', 'inputCelularContrasena'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
        }

        actualizarCamposFotos(tipo);
    }

    function seleccionarTipo(tipo) {
        document.querySelectorAll('.tipo-card').forEach(c => c.classList.remove('selected'));
        event.currentTarget.closest('.tipo-card').classList.add('selected');
        document.getElementById('inputTipoEquipo').value = tipo;
        actualizarCamposPorTipo(tipo, true);
    }

    // Estado inicial según el tipo guardado del equipo
    actualizarCamposPorTipo(document.getElementById('inputTipoEquipo').value, false);

    // =====================================================================
    // VALIDACIÓN: los dos usuarios asignados no pueden ser la misma persona
    // (Esta es solo una ayuda visual; la validación real va en el servidor)
    // =====================================================================
    (function () {
        const u1 = document.getElementById('usuario_asignado_id');
        const u2 = document.getElementById('usuario_asignado_2_id');
        if (!u1 || !u2) return;

        function validarUsuarios() {
            const iguales = u1.value !== '' && u1.value === u2.value;
            u2.setCustomValidity(iguales ? 'El segundo usuario debe ser distinto al primero.' : '');
            u2.classList.toggle('is-invalid', iguales);
        }

        u1.addEventListener('change', validarUsuarios);
        u2.addEventListener('change', validarUsuarios);

        // Si se asigna un segundo usuario sin haber asignado el primero,
        // se promueve al campo principal para no dejar huecos.
        u2.addEventListener('change', function () {
            if (u1.value === '' && u2.value !== '') {
                u1.value = u2.value;
                u2.value = '';
                validarUsuarios();
            }
        });

        validarUsuarios();
    })();
    </script>
</body>
</html>