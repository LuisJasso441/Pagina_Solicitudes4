<?php
/**
 * Procesar Carta Responsiva
 * dashboard/sistemas/ti_sistemas/cartas_responsivas/procesar_carta.php
 *
 * Acciones (solo Sistemas):
 *   - crear          : nueva carta (la vigente anterior del equipo pasa a "devuelta");
 *                      si el resguardatario no es el usuario asignado, el equipo se REASIGNA a él;
 *                      usuario_id = 'manual' -> persona sin usuario en la plataforma (nombre a mano)
 *   - subir_firmada  : sube / reemplaza el escaneo firmado (PDF/JPG/PNG/Word)
 *   - cerrar         : marcar como devuelta o cancelada (con motivo)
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
    establecer_alerta('error', 'No tiene permisos para gestionar cartas responsivas.');
    header('Location: ' . URL_BASE . 'index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . URL_BASE . 'dashboard/maestro/index.php');
    exit;
}

$pdo = conectarDB();

switch ($_POST['accion'] ?? '') {
    case 'crear':
        crearCarta($pdo);
        break;
    case 'subir_firmada':
        subirFirmada($pdo);
        break;
    case 'cerrar':
        cerrarCarta($pdo);
        break;
    default:
        establecer_alerta('error', 'Acci&oacute;n no v&aacute;lida.');
        header('Location: ' . URL_BASE . 'dashboard/maestro/index.php');
        exit;
}

function urlVerCarta($carta_id) {
    return URL_BASE . 'dashboard/sistemas/ti_sistemas/cartas_responsivas/ver_carta.php?id=' . (int) $carta_id;
}

// =====================================================================
// CREAR
// =====================================================================
function crearCarta($pdo) {
    $equipo_id = intval($_POST['equipo_id'] ?? 0);
    $volver    = trim($_POST['volver'] ?? '');
    $url_form  = URL_BASE . 'dashboard/sistemas/ti_sistemas/cartas_responsivas/nueva_carta.php?equipo_id=' . $equipo_id
               . ($volver !== '' ? '&volver=' . urlencode($volver) : '');

    $errores = [];
    $equipo = cr_obtener_equipo($pdo, $equipo_id);
    if (!$equipo || !in_array($equipo['tipo_equipo'], cr_tipos_permitidos(), true)) {
        establecer_alerta('error', 'Equipo no v&aacute;lido para carta responsiva.');
        header('Location: ' . URL_BASE . 'dashboard/maestro/index.php');
        exit;
    }

    // --- Área (departamento) ---
    $departamento_id = intval($_POST['departamento_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT nombre FROM departamentos WHERE id = ? AND activo = 1");
    $stmt->execute([$departamento_id]);
    $area = $stmt->fetchColumn();
    if (!$area) {
        $errores[] = 'Selecciona el &aacute;rea.';
        $area = '';
    }

    // --- Resguardatario: usuario activo, o persona sin usuario (nombre a mano) ---
    // Si no es el usuario asignado actual, el equipo se reasigna.
    $es_manual = ($_POST['usuario_id'] ?? '') === 'manual';
    $usuario_id = null;
    $resguardatario_nombre = '';
    if ($es_manual) {
        $resguardatario_nombre = trim(preg_replace('/\s+/', ' ', $_POST['resguardatario_manual'] ?? ''));
        if ($resguardatario_nombre === '') {
            $errores[] = 'Escribe el nombre completo de la persona sin usuario.';
        } elseif (mb_strlen($resguardatario_nombre) > 150) {
            $errores[] = 'El nombre de la persona no puede exceder 150 caracteres.';
        }
    } else {
        $usuario_id = intval($_POST['usuario_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT nombre_completo FROM usuarios WHERE id = ? AND activo = 1");
        $stmt->execute([$usuario_id]);
        $resguardatario_nombre = (string) $stmt->fetchColumn();
        if ($resguardatario_nombre === '') {
            $errores[] = 'Selecciona el resguardatario.';
            $usuario_id = null;
        }
    }
    $reasignar = $es_manual || ($usuario_id && (int) $equipo['usuario_asignado_id'] !== $usuario_id);
    $cambiar_departamento = $reasignar && !empty($_POST['cambiar_departamento']) && $departamento_id > 0;

    // --- Jefe inmediato (opcional) ---
    $jefe_id = intval($_POST['jefe_inmediato_id'] ?? 0) ?: null;
    $jefe_nombre = null;
    if ($jefe_id) {
        $stmt = $pdo->prepare("SELECT nombre_completo FROM usuarios WHERE id = ?");
        $stmt->execute([$jefe_id]);
        $jefe_nombre = $stmt->fetchColumn() ?: null;
        if (!$jefe_nombre) $errores[] = 'El jefe inmediato seleccionado no existe.';
    }

    // --- Entrega (Sistemas) ---
    $entrega_id = intval($_POST['entrega_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT nombre_completo FROM usuarios WHERE id = ? AND activo = 1");
    $stmt->execute([$entrega_id]);
    $entrega_nombre = $stmt->fetchColumn();
    if (!$entrega_nombre) $errores[] = 'Selecciona qui&eacute;n entrega por parte de Sistemas.';

    // --- Campos capturados ---
    $puesto           = trim($_POST['puesto'] ?? '');
    $nombre_comercial = trim($_POST['nombre_comercial'] ?? '');
    $fecha_recepcion  = trim($_POST['fecha_recepcion'] ?? '');
    $condicion        = $_POST['condicion'] ?? '';
    $valor_raw        = trim((string) ($_POST['valor_comercial'] ?? ''));
    $accesorio_otro   = trim($_POST['accesorio_otro'] ?? '');
    $observaciones    = trim($_POST['observaciones'] ?? '');
    $leyenda_1        = trim($_POST['foto_1_leyenda'] ?? '');
    $leyenda_2        = trim($_POST['foto_2_leyenda'] ?? '');

    $accesorios = array_values(array_intersect(
        array_keys(cr_accesorios()), (array) ($_POST['accesorios'] ?? [])
    ));

    $d = DateTime::createFromFormat('Y-m-d', $fecha_recepcion);
    if (!$d || $d->format('Y-m-d') !== $fecha_recepcion) $errores[] = 'Fecha de recepci&oacute;n inv&aacute;lida.';
    if (!in_array($condicion, ['nuevo', 'usado'], true)) $errores[] = 'Selecciona la condici&oacute;n (Nuevo / Usado).';

    $valor = null;
    if ($valor_raw !== '') {
        if (!is_numeric($valor_raw) || (float) $valor_raw < 0 || (float) $valor_raw > 9999999999) {
            $errores[] = 'El valor comercial no es v&aacute;lido.';
        } else {
            $valor = round((float) $valor_raw, 2);
        }
    }

    // Longitudes (STRICT_TRANS_TABLES en producción)
    $limites = [
        [$puesto, 100, 'Puesto'], [$nombre_comercial, 100, 'Nombre comercial'],
        [$accesorio_otro, 150, 'Otro accesorio'], [$observaciones, 150, 'Observaciones'],
        [$leyenda_1, 60, 'Leyenda foto 1'], [$leyenda_2, 60, 'Leyenda foto 2'],
    ];
    foreach ($limites as [$valor_campo, $max, $nombre]) {
        if (mb_strlen($valor_campo) > $max) $errores[] = "$nombre no puede exceder $max caracteres.";
    }

    // Fotos (opcionales)
    // Foto 1: foto guardada del equipo (trasera / frontal) o una subida para esta carta
    $foto1_origen = $_POST['foto_1_origen'] ?? 'subir';
    if (!in_array($foto1_origen, ['trasera', 'frontal', 'subir'], true)) $foto1_origen = 'subir';
    $foto1_equipo = null;
    if ($foto1_origen !== 'subir') {
        $ruta_eq = $equipo['foto_' . $foto1_origen] ?? '';
        if (fe_foto_existe($ruta_eq)) {
            $foto1_equipo = fe_ruta_absoluta($ruta_eq);
        } else {
            $errores[] = 'La foto del equipo elegida para la Foto 1 ya no existe; elige otra o sube una.';
        }
    }

    $fotos = [];
    foreach ([1, 2] as $n) {
        if ($n === 1 && $foto1_origen !== 'subir') continue;
        [$ok, $err] = cr_validar_archivo($_FILES['foto_' . $n] ?? null, ['jpg', 'jpeg', 'png']);
        if ($err) $errores[] = $err;
        if ($ok) {
            if (!@getimagesize($_FILES['foto_' . $n]['tmp_name'])) {
                $errores[] = "La foto $n no es una imagen v&aacute;lida.";
            } else {
                $fotos[$n] = $_FILES['foto_' . $n]['tmp_name'];
            }
        }
    }

    if ($errores) {
        $_SESSION['form_errors'] = $errores;
        $_SESSION['form_data'] = $_POST;
        header('Location: ' . $url_form);
        exit;
    }

    $es_celular = $equipo['tipo_equipo'] === 'celular';
    $archivos_creados = [];

    try {
        $pdo->beginTransaction();

        $folio = cr_generar_folio($pdo);

        // La carta vigente anterior del equipo pasa a "devuelta"
        $stmt = $pdo->prepare("UPDATE cartas_responsivas
                               SET estado = 'devuelta', fecha_cierre = NOW(), cerrado_por = ?,
                                   motivo_cierre = ?
                               WHERE equipo_id = ? AND estado = 'vigente'");
        $stmt->execute([$_SESSION['usuario_id'], 'Reemplazada por ' . $folio, $equipo_id]);

        // Reasignación del equipo al nuevo resguardatario (Usuario Asignado del inventario).
        // El 2.º usuario se limpia: el equipo pasa a una sola persona responsable.
        // Persona sin usuario: el Usuario Asignado queda vacío (NULL); el poseedor queda en la carta.
        if ($reasignar) {
            $sql_reasig = "UPDATE inventario_equipos
                           SET usuario_asignado_id = ?, usuario_asignado_2_id = NULL"
                        . ($cambiar_departamento ? ", departamento_id = ?" : "")
                        . " WHERE id = ?";
            $params_reasig = [$usuario_id];
            if ($cambiar_departamento) $params_reasig[] = $departamento_id;
            $params_reasig[] = $equipo_id;
            $pdo->prepare($sql_reasig)->execute($params_reasig);
        }

        // Fotos -> Imagenes_Cartas/CR-0001/
        $rutas_fotos = [1 => null, 2 => null];
        // Foto 1 desde el equipo: se COPIA a la carpeta de la carta (si después cambia la foto del equipo, la carta conserva la suya)
        if ($foto1_equipo) {
            $dir = cr_dir_carta($folio);
            $nombre = 'foto_1_' . uniqid() . '.jpg';
            if (!copy($foto1_equipo, $dir . '/' . $nombre)) {
                throw new RuntimeException('No se pudo copiar la foto del equipo.');
            }
            $archivos_creados[] = $dir . '/' . $nombre;
            $rutas_fotos[1] = CR_RUTA_RELATIVA . '/' . $folio . '/' . $nombre;
        }
        if ($fotos) {
            $dir = cr_dir_carta($folio);
            foreach ($fotos as $n => $tmp) {
                $nombre = 'foto_' . $n . '_' . uniqid() . '.jpg';
                if (!cr_guardar_foto($tmp, $dir . '/' . $nombre)) {
                    throw new RuntimeException("No se pudo procesar la foto $n.");
                }
                $archivos_creados[] = $dir . '/' . $nombre;
                $rutas_fotos[$n] = CR_RUTA_RELATIVA . '/' . $folio . '/' . $nombre;
            }
        }

        $sql = "INSERT INTO cartas_responsivas
                (folio, equipo_id, usuario_id, resguardatario_nombre, puesto, area, departamento_id,
                 jefe_inmediato_id, jefe_inmediato_nombre, tipo_equipo, codigo_interno,
                 marca, modelo, nombre_comercial, numero_serie, imei, celular_numero, celular_contrasena,
                 fecha_recepcion, condicion, valor_comercial, accesorios, accesorio_otro, observaciones,
                 foto_1, foto_1_leyenda, foto_2, foto_2_leyenda,
                 entrega_id, entrega_nombre, elaboro_id, elaboro_nombre, estado)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'vigente')";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $folio,
            $equipo_id,
            $usuario_id,
            $resguardatario_nombre,
            $puesto ?: null,
            $area ?: null,
            $departamento_id ?: null,
            $jefe_id,
            $jefe_nombre,
            $equipo['tipo_equipo'],
            $equipo['codigo_interno'] ?: null,
            $equipo['marca'] ?: null,
            $equipo['modelo'] ?: null,
            $nombre_comercial ?: null,
            $equipo['numero_serie'] ?: null,
            $es_celular ? ($equipo['celular_imei'] ?: null) : null,
            $es_celular ? ($equipo['celular_numero'] ?: null) : null,
            $es_celular ? ($equipo['celular_contrasena'] ?: null) : null,
            $fecha_recepcion,
            $condicion,
            $valor,
            $accesorios ? implode(',', $accesorios) : null,
            $accesorio_otro ?: null,
            $observaciones ?: null,
            $rutas_fotos[1],
            $leyenda_1 ?: null,
            $rutas_fotos[2],
            $leyenda_2 ?: null,
            $entrega_id,
            $entrega_nombre,
            $_SESSION['usuario_id'],
            $_SESSION['nombre_completo'] ?? '',
        ]);
        $carta_id = (int) $pdo->lastInsertId();

        $pdo->commit();

        establecer_alerta('success', "Carta responsiva {$folio} generada"
            . ($reasignar ? ' y equipo reasignado a ' . htmlspecialchars($resguardatario_nombre) : '')
            . ". Desc&aacute;rgala, impr&iacute;mela para firma y sube el escaneo firmado.");
        header('Location: ' . urlVerCarta($carta_id) . ($volver !== '' ? '&volver=' . urlencode($volver) : ''));
        exit;

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        foreach ($archivos_creados as $f) @unlink($f);
        error_log('Error al crear carta responsiva: ' . $e->getMessage());
        $_SESSION['form_errors'] = ['Error al guardar la carta: ' . htmlspecialchars($e->getMessage())];
        $_SESSION['form_data'] = $_POST;
        header('Location: ' . $url_form);
        exit;
    }
}

// =====================================================================
// SUBIR ESCANEO FIRMADO
// =====================================================================
function subirFirmada($pdo) {
    $carta_id = intval($_POST['carta_id'] ?? 0);
    $carta = cr_obtener_carta($pdo, $carta_id);
    if (!$carta) {
        establecer_alerta('error', 'Carta no encontrada.');
        header('Location: ' . URL_BASE . 'dashboard/maestro/index.php');
        exit;
    }
    if ($carta['estado'] === 'cancelada') {
        establecer_alerta('error', 'No se puede subir el escaneo de una carta cancelada.');
        header('Location: ' . urlVerCarta($carta_id));
        exit;
    }

    [$ok, $err, $ext] = cr_validar_archivo($_FILES['archivo_firmado'] ?? null, ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx']);
    if (!$ok) {
        establecer_alerta('error', $err ?: 'Selecciona el archivo firmado.');
        header('Location: ' . urlVerCarta($carta_id));
        exit;
    }

    // Que el contenido corresponda a la extensión (evita archivos renombrados)
    $firmas = [
        'pdf'  => ['%PDF'],
        'jpg'  => ["\xFF\xD8\xFF"],
        'jpeg' => ["\xFF\xD8\xFF"],
        'png'  => ["\x89PNG"],
        'docx' => ["PK\x03\x04"],                          // .docx = ZIP
        'doc'  => ["\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"],  // .doc = OLE (Word 97-2003)
    ];
    $inicio = (string) @file_get_contents($_FILES['archivo_firmado']['tmp_name'], false, null, 0, 8);
    $valido = false;
    foreach ($firmas[$ext] as $f) {
        if (strncmp($inicio, $f, strlen($f)) === 0) { $valido = true; break; }
    }
    if (!$valido) {
        establecer_alerta('error', 'El archivo no es un ' . strtoupper($ext) . ' v&aacute;lido.');
        header('Location: ' . urlVerCarta($carta_id));
        exit;
    }

    $dir = cr_dir_carta($carta['folio']);
    $nombre = $carta['folio'] . '_firmada_' . date('Ymd_His') . '.' . $ext;
    if (!move_uploaded_file($_FILES['archivo_firmado']['tmp_name'], $dir . '/' . $nombre)) {
        establecer_alerta('error', 'No se pudo guardar el archivo.');
        header('Location: ' . urlVerCarta($carta_id));
        exit;
    }

    try {
        $stmt = $pdo->prepare("UPDATE cartas_responsivas
                               SET archivo_firmado = ?, fecha_firmado = NOW(), firmado_subido_por = ?
                               WHERE id = ?");
        $stmt->execute([CR_RUTA_RELATIVA . '/' . $carta['folio'] . '/' . $nombre, $_SESSION['usuario_id'], $carta_id]);

        // El archivo anterior se borra solo si el nuevo quedó registrado
        if ($carta['archivo_firmado'] && is_file(cr_ruta_absoluta($carta['archivo_firmado']))) {
            @unlink(cr_ruta_absoluta($carta['archivo_firmado']));
        }
        establecer_alerta('success', 'Escaneo firmado guardado.');
    } catch (PDOException $e) {
        @unlink($dir . '/' . $nombre);
        error_log('Error al subir carta firmada: ' . $e->getMessage());
        establecer_alerta('error', 'Error al registrar el archivo firmado.');
    }
    header('Location: ' . urlVerCarta($carta_id));
    exit;
}

// =====================================================================
// DEVOLVER / CANCELAR
// =====================================================================
function cerrarCarta($pdo) {
    $carta_id = intval($_POST['carta_id'] ?? 0);
    $estado   = $_POST['estado'] ?? '';
    $motivo   = trim($_POST['motivo'] ?? '');

    $carta = cr_obtener_carta($pdo, $carta_id);
    if (!$carta) {
        establecer_alerta('error', 'Carta no encontrada.');
        header('Location: ' . URL_BASE . 'dashboard/maestro/index.php');
        exit;
    }
    if ($carta['estado'] !== 'vigente') {
        establecer_alerta('error', 'Solo se puede cerrar una carta vigente.');
        header('Location: ' . urlVerCarta($carta_id));
        exit;
    }
    if (!in_array($estado, ['devuelta', 'cancelada'], true)) {
        establecer_alerta('error', 'Estado no v&aacute;lido.');
        header('Location: ' . urlVerCarta($carta_id));
        exit;
    }
    if ($motivo === '' || mb_strlen($motivo) > 255) {
        establecer_alerta('error', 'Escribe el motivo (m&aacute;x. 255 caracteres).');
        header('Location: ' . urlVerCarta($carta_id));
        exit;
    }

    $stmt = $pdo->prepare("UPDATE cartas_responsivas
                           SET estado = ?, fecha_cierre = NOW(), motivo_cierre = ?, cerrado_por = ?
                           WHERE id = ? AND estado = 'vigente'");
    $stmt->execute([$estado, $motivo, $_SESSION['usuario_id'], $carta_id]);

    establecer_alerta('success', "Carta {$carta['folio']} marcada como " . ($estado === 'devuelta' ? 'Devuelta' : 'Cancelada') . '.');
    header('Location: ' . urlVerCarta($carta_id));
    exit;
}