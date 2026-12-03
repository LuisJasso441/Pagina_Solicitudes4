<?php
/**
 * Fotografías de equipos (Inventario TI)
 * includes/sistemas/fotos_equipo_funciones.php
 *
 * - 2 fotos por equipo: trasera y frontal (solo tipos que llevan carta responsiva)
 * - Archivos en Imagenes_Equipos/<Código Interno>/ (una subcarpeta por equipo)
 * - Rutas relativas guardadas en inventario_equipos.foto_trasera / foto_frontal
 * - Se sirven solo por dashboard/sistemas/ti_sistemas/foto_equipo.php (.htaccess bloquea acceso directo)
 */

require_once __DIR__ . '/cartas_responsivas/cartas_responsivas_funciones.php';

if (!defined('FE_DIR_BASE')) {
    define('FE_DIR_BASE', __DIR__ . '/../../Imagenes_Equipos');
    define('FE_RUTA_RELATIVA', 'Imagenes_Equipos');
}

/** Lados de foto: campo en BD => texto */
function fe_lados() {
    return ['trasera' => 'Parte trasera', 'frontal' => 'Parte frontal'];
}

/** Tipos de equipo con fotos = los que llevan carta responsiva */
function fe_tipo_con_fotos($tipo) {
    return in_array($tipo, cr_tipos_permitidos(), true);
}

/** Nombre de carpeta seguro a partir del Código Interno */
function fe_nombre_carpeta($codigo_interno) {
    $n = preg_replace('/[^A-Za-z0-9_\-]+/', '_', trim((string) $codigo_interno));
    return $n !== '' ? $n : 'SIN_CODIGO';
}

/** Carpeta del equipo (se crea si no existe; la carpeta base se protege con .htaccess) */
function fe_dir_equipo($codigo_interno) {
    if (!is_dir(FE_DIR_BASE)) {
        @mkdir(FE_DIR_BASE, 0775, true);
    }
    if (!file_exists(FE_DIR_BASE . '/.htaccess')) {
        @file_put_contents(FE_DIR_BASE . '/.htaccess', "Require all denied\n");
    }
    $dir = FE_DIR_BASE . '/' . fe_nombre_carpeta($codigo_interno);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function fe_ruta_absoluta($ruta_relativa) {
    return __DIR__ . '/../../' . $ruta_relativa;
}

/** ¿La foto existe en disco? */
function fe_foto_existe($ruta_relativa) {
    return $ruta_relativa && is_file(fe_ruta_absoluta($ruta_relativa));
}

/** URL para mostrar la foto (con versión para que el navegador no use la anterior) */
function fe_url_foto($equipo_id, $lado, $ruta_relativa) {
    $v = fe_foto_existe($ruta_relativa) ? filemtime(fe_ruta_absoluta($ruta_relativa)) : 0;
    return URL_BASE . 'dashboard/sistemas/ti_sistemas/foto_equipo.php?id=' . (int) $equipo_id . '&lado=' . $lado . '&v=' . $v;
}

/**
 * Valida las fotos subidas en crear/editar equipo (antes de guardar en BD).
 * @return array errores
 */
function fe_validar_fotos_post() {
    $errores = [];
    foreach (fe_lados() as $lado => $texto) {
        [$ok, $err] = cr_validar_archivo($_FILES['foto_' . $lado] ?? null, ['jpg', 'jpeg', 'png']);
        if ($err) {
            $errores[] = $err;
        } elseif ($ok && !@getimagesize($_FILES['foto_' . $lado]['tmp_name'])) {
            $errores[] = 'La foto (' . $texto . ') no es una imagen v&aacute;lida.';
        }
    }
    return $errores;
}

/**
 * Guarda / quita las fotos del equipo después del INSERT o UPDATE.
 * - Si cambió el Código Interno, renombra la carpeta y actualiza las rutas.
 * - quitar_foto_<lado> = 1 borra la foto.
 * - foto_<lado> (archivo) reemplaza la foto.
 * @return array avisos (no detienen el guardado del equipo)
 */
function fe_procesar_fotos($pdo, $equipo_id) {
    $avisos = [];
    $stmt = $pdo->prepare("SELECT codigo_interno, tipo_equipo, foto_trasera, foto_frontal FROM inventario_equipos WHERE id = ?");
    $stmt->execute([(int) $equipo_id]);
    $eq = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$eq) return $avisos;

    $carpeta = fe_nombre_carpeta($eq['codigo_interno']);
    $cambios = [];

    // 1) Código Interno cambiado: mover las fotos a la carpeta nueva
    foreach (fe_lados() as $lado => $texto) {
        $ruta = $eq['foto_' . $lado];
        if (!$ruta) continue;
        $carpeta_actual = basename(dirname($ruta));
        if ($carpeta_actual === $carpeta || !fe_foto_existe($ruta)) continue;
        $destino = fe_dir_equipo($eq['codigo_interno']) . '/' . basename($ruta);
        if (@rename(fe_ruta_absoluta($ruta), $destino)) {
            $eq['foto_' . $lado] = FE_RUTA_RELATIVA . '/' . $carpeta . '/' . basename($ruta);
            $cambios['foto_' . $lado] = $eq['foto_' . $lado];
            $dir_anterior = dirname(fe_ruta_absoluta($ruta));
            if (is_dir($dir_anterior) && count(glob($dir_anterior . '/*')) === 0) @rmdir($dir_anterior);
        } else {
            $avisos[] = 'No se pudo mover la foto (' . $texto . ') a la carpeta del nuevo c&oacute;digo.';
        }
    }

    // 2) Quitar / reemplazar
    foreach (fe_lados() as $lado => $texto) {
        $anterior = $eq['foto_' . $lado];
        $archivo = $_FILES['foto_' . $lado] ?? null;
        [$ok] = cr_validar_archivo($archivo, ['jpg', 'jpeg', 'png']);

        if ($ok) {
            $nombre = $lado . '_' . date('Ymd_His') . '_' . substr(uniqid(), -5) . '.jpg';
            $destino = fe_dir_equipo($eq['codigo_interno']) . '/' . $nombre;
            if (cr_guardar_foto($archivo['tmp_name'], $destino)) {
                $cambios['foto_' . $lado] = FE_RUTA_RELATIVA . '/' . $carpeta . '/' . $nombre;
                if ($anterior && fe_foto_existe($anterior)) @unlink(fe_ruta_absoluta($anterior));
            } else {
                $avisos[] = 'No se pudo guardar la foto (' . $texto . ').';
            }
        } elseif (!empty($_POST['quitar_foto_' . $lado]) && $anterior) {
            if (fe_foto_existe($anterior)) @unlink(fe_ruta_absoluta($anterior));
            $cambios['foto_' . $lado] = null;
        }
    }

    if ($cambios) {
        $sets = [];
        $params = [];
        foreach ($cambios as $campo => $valor) {
            $sets[] = "$campo = ?";
            $params[] = $valor;
        }
        $params[] = (int) $equipo_id;
        $pdo->prepare("UPDATE inventario_equipos SET " . implode(', ', $sets) . " WHERE id = ?")->execute($params);
    }
    return $avisos;
}

/** Borra la carpeta de fotos del equipo (al eliminar el equipo) */
function fe_eliminar_carpeta($codigo_interno) {
    $dir = FE_DIR_BASE . '/' . fe_nombre_carpeta($codigo_interno);
    if (!is_dir($dir)) return;
    foreach (glob($dir . '/*') as $f) {
        if (is_file($f)) @unlink($f);
    }
    @rmdir($dir);
}