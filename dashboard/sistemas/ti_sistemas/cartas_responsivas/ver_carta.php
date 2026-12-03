<?php
/**
 * Ver Carta Responsiva
 * dashboard/sistemas/ti_sistemas/cartas_responsivas/ver_carta.php
 *
 * Detalle, descarga del Word, subida del escaneo firmado y cierre (devuelta / cancelada).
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
$carta_id = intval($_GET['id'] ?? 0);
$carta = cr_obtener_carta($pdo, $carta_id);
if (!$carta) {
    establecer_alerta('error', 'Carta no encontrada.');
    header('Location: ' . URL_BASE . 'dashboard/maestro/index.php');
    exit;
}

$volver = trim($_GET['volver'] ?? '');
if ($volver === '' || !preg_match('#^dashboard/[A-Za-z0-9_/\.\-]+\.php(\?[A-Za-z0-9_=&\-]*)?$#', $volver)) {
    $volver = 'dashboard/sistemas/ti_sistemas/ver_equipo.php?id=' . (int) $carta['equipo_id'];
}

$estados = cr_estados();
$est = $estados[$carta['estado']] ?? ['texto' => $carta['estado'], 'badge' => 'bg-secondary'];
$acc_sel = array_filter(explode(',', (string) $carta['accesorios']));
$url_desc = URL_BASE . 'dashboard/sistemas/ti_sistemas/cartas_responsivas/descargar_carta.php?id=' . $carta_id;
$es_celular = $carta['tipo_equipo'] === 'celular';
$current_page = basename(__FILE__);

// Historial del equipo: todas las personas que lo han tenido (de la más reciente a la más antigua)
$historial = [];
try {
    $stmt_h = $pdo->prepare("SELECT id, folio, resguardatario_nombre, area, fecha_recepcion,
                                    fecha_registro, fecha_cierre, estado, archivo_firmado
                             FROM cartas_responsivas
                             WHERE equipo_id = ?
                             ORDER BY fecha_registro DESC, id DESC");
    $stmt_h->execute([(int) $carta['equipo_id']]);
    $historial = $stmt_h->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Ver carta - historial: ' . $e->getMessage());
}

// Archivo firmado actual: icono según formato
$ext_firmada = $carta['archivo_firmado'] ? strtolower(pathinfo($carta['archivo_firmado'], PATHINFO_EXTENSION)) : '';
$icono_firmada = [
    'pdf' => 'bi-file-earmark-pdf', 'doc' => 'bi-file-earmark-word', 'docx' => 'bi-file-earmark-word',
    'jpg' => 'bi-file-earmark-image', 'jpeg' => 'bi-file-earmark-image', 'png' => 'bi-file-earmark-image',
][$ext_firmada] ?? 'bi-download';

function cr_v($valor) {
    return ($valor === null || $valor === '') ? '—' : htmlspecialchars((string) $valor);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($carta['folio']); ?> - Carta Responsiva</title>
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
        .foto-carta { width: 100%; max-height: 220px; object-fit: contain; border: 1px solid #e5e7eb; border-radius: 8px; background: #f8fafc; }
        .tabla-historial td, .tabla-historial th { font-size: 0.85rem; vertical-align: middle; }
        .tabla-historial th { font-size: 0.72rem; text-transform: uppercase; color: #6c757d; letter-spacing: 0.5px; font-weight: 600; }
        .tabla-historial .folio-h { font-family: monospace; font-weight: 600; }
        .tabla-historial tr.fila-actual > td { background-color: #e7f1ff; }
        .tabla-historial tr.fila-actual > td:first-child { box-shadow: inset 3px 0 0 #0d6efd; }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include __DIR__ . '/../../../../includes/sidebar/sidebar_ti.php'; ?>

        <main class="main-content">
            <div class="container-fluid py-4">

                <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi bi-file-earmark-text text-primary" style="font-size:2.5rem;"></i>
                        <div>
                            <h4 class="mb-0" style="font-family:monospace;"><?php echo htmlspecialchars($carta['folio']); ?></h4>
                            <span class="badge <?php echo $est['badge']; ?> me-1"><?php echo $est['texto']; ?></span>
                            <?php if ($carta['archivo_firmado']): ?>
                                <span class="badge bg-info text-dark me-1"><i class="bi bi-pen"></i> Firmada</span>
                            <?php else: ?>
                                <span class="badge bg-warning text-dark me-1">Sin escaneo firmado</span>
                            <?php endif; ?>
                            <small class="text-muted">Carta Responsiva</small>
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="<?php echo $url_desc; ?>" class="btn btn-primary">
                            <i class="bi bi-file-earmark-word me-1"></i>Descargar Word
                        </a>
                        <a href="<?php echo htmlspecialchars(URL_BASE . $volver); ?>" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>Volver
                        </a>
                    </div>
                </div>

                <?php echo mostrar_alerta(); ?>

                <div class="row g-4">
                    <div class="col-lg-8">
                        <div class="card mb-4">
                            <div class="card-body">
                                <div class="section-title"><i class="bi bi-person-badge me-2"></i>Resguardatario</div>
                                <div class="row">
                                    <div class="col-md-6"><div class="detail-label">Nombre</div><div class="detail-value"><?php echo cr_v($carta['resguardatario_nombre']); ?></div></div>
                                    <div class="col-md-6"><div class="detail-label">Jefe inmediato</div><div class="detail-value"><?php echo cr_v($carta['jefe_inmediato_nombre']); ?></div></div>
                                    <div class="col-md-6"><div class="detail-label">Puesto</div><div class="detail-value"><?php echo cr_v($carta['puesto']); ?></div></div>
                                    <div class="col-md-6"><div class="detail-label">&Aacute;rea</div><div class="detail-value"><?php echo cr_v($carta['area']); ?></div></div>
                                </div>
                            </div>
                        </div>

                        <div class="card mb-4">
                            <div class="card-body">
                                <div class="section-title"><i class="bi bi-laptop me-2"></i>Art&iacute;culo</div>
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="detail-label">Equipo</div>
                                        <div class="detail-value">
                                            <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/ver_equipo.php?id=<?php echo (int) $carta['equipo_id']; ?>"><code><?php echo cr_v($carta['codigo_interno']); ?></code></a>
                                            &mdash; <?php echo cr_nombre_tipo($carta['tipo_equipo']); ?>
                                        </div>
                                    </div>
                                    <div class="col-md-4"><div class="detail-label">Marca / Modelo</div><div class="detail-value"><?php echo cr_v(trim($carta['marca'] . ' ' . $carta['modelo'])); ?></div></div>
                                    <div class="col-md-4"><div class="detail-label">Nombre comercial</div><div class="detail-value"><?php echo cr_v($carta['nombre_comercial']); ?></div></div>
                                    <div class="col-md-4"><div class="detail-label">SN</div><div class="detail-value"><code><?php echo cr_v($carta['numero_serie']); ?></code></div></div>
                                    <?php if ($es_celular): ?>
                                        <div class="col-md-4"><div class="detail-label">IMEI</div><div class="detail-value"><code><?php echo cr_v($carta['imei']); ?></code></div></div>
                                        <div class="col-md-4"><div class="detail-label"># Celular</div><div class="detail-value"><?php echo cr_v($carta['celular_numero']); ?></div></div>
                                    <?php endif; ?>
                                    <div class="col-md-4"><div class="detail-label">Fecha de recepci&oacute;n</div><div class="detail-value"><?php echo cr_fecha_dmy($carta['fecha_recepcion']); ?></div></div>
                                    <div class="col-md-4"><div class="detail-label">Condici&oacute;n</div><div class="detail-value"><?php echo $carta['condicion'] === 'nuevo' ? 'Nuevo' : 'Usado'; ?></div></div>
                                    <div class="col-md-4"><div class="detail-label">Valor comercial</div><div class="detail-value"><?php echo $carta['valor_comercial'] !== null ? '$ ' . number_format((float) $carta['valor_comercial'], 2) . ' MXN' : '—'; ?></div></div>
                                    <div class="col-12">
                                        <div class="detail-label">Accesorios</div>
                                        <div class="detail-value">
                                            <?php
                                            $lista = [];
                                            foreach (cr_accesorios() as $k => $t) if (in_array($k, $acc_sel, true)) $lista[] = $t;
                                            if ($carta['accesorio_otro']) $lista[] = $carta['accesorio_otro'];
                                            echo $lista ? htmlspecialchars(implode(', ', $lista)) : '—';
                                            ?>
                                        </div>
                                    </div>
                                    <?php if ($carta['observaciones']): ?>
                                        <div class="col-12"><div class="detail-label">Observaciones</div><div class="detail-value"><?php echo nl2br(htmlspecialchars($carta['observaciones'])); ?></div></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Historial del equipo -->
                        <div class="card mb-4">
                            <div class="card-body">
                                <div class="section-title d-flex justify-content-between align-items-center">
                                    <span><i class="bi bi-clock-history me-2"></i>Historial del equipo</span>
                                    <small class="text-muted fw-normal"><?php echo count($historial); ?> <?php echo count($historial) === 1 ? 'carta' : 'cartas'; ?></small>
                                </div>
                                <?php if (count($historial) <= 1): ?>
                                    <p class="small text-muted mb-0">
                                        <i class="bi bi-info-circle me-1"></i>Esta es la &uacute;nica carta del equipo; a&uacute;n no ha tenido otros resguardatarios.
                                    </p>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm tabla-historial mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Folio</th>
                                                    <th>Resguardatario</th>
                                                    <th>Periodo</th>
                                                    <th class="text-center">Estado</th>
                                                    <th class="text-center">Firmada</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($historial as $h):
                                                    $es_actual = (int) $h['id'] === $carta_id;
                                                    $est_h = $estados[$h['estado']] ?? ['texto' => $h['estado'], 'badge' => 'bg-secondary'];
                                                    $desde = cr_fecha_dmy($h['fecha_recepcion'] ?: $h['fecha_registro']);
                                                    if ($h['estado'] === 'vigente') {
                                                        $hasta = '<span class="badge bg-success-subtle text-success-emphasis">Actual</span>';
                                                    } else {
                                                        $hasta = $h['fecha_cierre'] ? cr_fecha_dmy($h['fecha_cierre']) : '—';
                                                    }
                                                ?>
                                                    <tr class="<?php echo $es_actual ? 'fila-actual' : ''; ?>">
                                                        <td>
                                                            <?php if ($es_actual): ?>
                                                                <span class="folio-h text-primary"><?php echo htmlspecialchars($h['folio']); ?></span>
                                                                <br><small class="text-primary">Esta carta</small>
                                                            <?php else: ?>
                                                                <a class="folio-h" href="ver_carta.php?id=<?php echo (int) $h['id']; ?>&volver=<?php echo urlencode($volver); ?>"><?php echo htmlspecialchars($h['folio']); ?></a>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <?php echo cr_v($h['resguardatario_nombre']); ?>
                                                            <?php if ($h['area']): ?><br><small class="text-muted"><?php echo htmlspecialchars($h['area']); ?></small><?php endif; ?>
                                                        </td>
                                                        <td class="text-nowrap"><?php echo $desde ?: '—'; ?> &ndash; <?php echo $hasta; ?></td>
                                                        <td class="text-center"><span class="badge <?php echo $est_h['badge']; ?>"><?php echo $est_h['texto']; ?></span></td>
                                                        <td class="text-center">
                                                            <?php if ($h['archivo_firmado']): ?>
                                                                <a href="<?php echo URL_BASE; ?>dashboard/sistemas/ti_sistemas/cartas_responsivas/descargar_carta.php?id=<?php echo (int) $h['id']; ?>&tipo=firmada"
                                                                   class="text-success" title="Descargar escaneo firmado"><i class="bi bi-check-circle-fill"></i></a>
                                                            <?php else: ?>
                                                                <i class="bi bi-dash-circle text-muted" title="Sin escaneo firmado"></i>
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

                        <?php if ($carta['foto_1'] || $carta['foto_2']): ?>
                        <div class="card mb-4">
                            <div class="card-body">
                                <div class="section-title"><i class="bi bi-camera me-2"></i>Fotograf&iacute;as</div>
                                <div class="row g-3">
                                    <?php foreach ([1, 2] as $n): if (!$carta['foto_' . $n]) continue; ?>
                                        <div class="col-md-6 text-center">
                                            <img src="<?php echo $url_desc; ?>&tipo=foto<?php echo $n; ?>" class="foto-carta" alt="Foto <?php echo $n; ?>">
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="col-lg-4">
                        <!-- Escaneo firmado -->
                        <div class="card mb-4">
                            <div class="card-body">
                                <h6 class="fw-bold mb-3"><i class="bi bi-pen me-1"></i>Escaneo firmado</h6>
                                <?php if ($carta['archivo_firmado']): ?>
                                    <a href="<?php echo $url_desc; ?>&tipo=firmada" class="btn btn-outline-success w-100 mb-2">
                                        <i class="bi <?php echo $icono_firmada; ?> me-1"></i>Descargar firmada<?php echo $ext_firmada ? ' (' . strtoupper($ext_firmada) . ')' : ''; ?>
                                    </a>
                                    <small class="text-muted d-block mb-3">
                                        Subida el <?php echo date('d/m/Y H:i', strtotime($carta['fecha_firmado'])); ?>
                                        por <?php echo cr_v($carta['firmado_subido_por_nombre']); ?>
                                    </small>
                                <?php else: ?>
                                    <p class="small text-muted">Imprime el Word, recaba las firmas de ENTREGA y RECIBE y sube aqu&iacute; el escaneo.<br><span class="text-muted">Formatos: PDF, JPG, PNG o Word (.doc / .docx), m&aacute;x. 10 MB.</span></p>
                                <?php endif; ?>
                                <?php if ($carta['estado'] !== 'cancelada'): ?>
                                    <form action="procesar_carta.php" method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="accion" value="subir_firmada">
                                        <input type="hidden" name="carta_id" value="<?php echo $carta_id; ?>">
                                        <input type="file" name="archivo_firmado" class="form-control form-control-sm mb-2" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required>
                                        <button type="submit" class="btn btn-sm btn-primary w-100">
                                            <i class="bi bi-upload me-1"></i><?php echo $carta['archivo_firmado'] ? 'Reemplazar escaneo' : 'Subir escaneo'; ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Registro -->
                        <div class="card mb-4">
                            <div class="card-body">
                                <h6 class="fw-bold mb-2">Registro</h6>
                                <div class="detail-label">Entrega (Sistemas)</div><div class="detail-value"><?php echo cr_v($carta['entrega_nombre']); ?></div>
                                <div class="detail-label">Elabor&oacute;</div><div class="detail-value"><?php echo cr_v($carta['elaboro_nombre']); ?></div>
                                <div class="detail-label">Fecha de registro</div><div class="detail-value"><?php echo date('d/m/Y H:i', strtotime($carta['fecha_registro'])); ?></div>
                                <?php if ($carta['estado'] !== 'vigente'): ?>
                                    <div class="detail-label"><?php echo $est['texto']; ?> el</div>
                                    <div class="detail-value"><?php echo $carta['fecha_cierre'] ? date('d/m/Y H:i', strtotime($carta['fecha_cierre'])) : '—'; ?>
                                        <?php if ($carta['cerrado_por_nombre']): ?><small class="text-muted">(<?php echo htmlspecialchars($carta['cerrado_por_nombre']); ?>)</small><?php endif; ?>
                                    </div>
                                    <div class="detail-label">Motivo</div><div class="detail-value"><?php echo cr_v($carta['motivo_cierre']); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($carta['estado'] === 'vigente'): ?>
                        <!-- Cerrar -->
                        <div class="card">
                            <div class="card-body">
                                <h6 class="fw-bold mb-2">Cerrar carta</h6>
                                <form action="procesar_carta.php" method="POST"
                                      onsubmit="return confirm('¿Confirmas el cambio de estado de la carta <?php echo htmlspecialchars($carta['folio']); ?>?');">
                                    <input type="hidden" name="accion" value="cerrar">
                                    <input type="hidden" name="carta_id" value="<?php echo $carta_id; ?>">
                                    <select name="estado" class="form-select form-select-sm mb-2" required>
                                        <option value="devuelta">Devuelta (el usuario regres&oacute; el equipo)</option>
                                        <option value="cancelada">Cancelada (carta hecha por error)</option>
                                    </select>
                                    <input type="text" name="motivo" class="form-control form-control-sm mb-2" maxlength="255" required
                                           placeholder="Motivo">
                                    <button type="submit" class="btn btn-sm btn-outline-danger w-100">Cerrar carta</button>
                                </form>
                                <small class="text-muted d-block mt-2">Si el equipo pasa a otra persona, solo genera la nueva carta: esta se marca como devuelta sola.</small>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo URL_BASE; ?>assets/js/sidebar-toggle.js"></script>
    <script src="<?php echo URL_BASE; ?>assets/js/notificaciones.js"></script>
</body>
</html>