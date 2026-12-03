<?php
/**
 * Carta Responsiva (Resguardo de Bienes y Equipos de TI) - Funciones
 * includes/sistemas/cartas_responsivas/cartas_responsivas_funciones.php
 *
 * - Catálogos (tipos permitidos, accesorios, estados)
 * - Datos automáticos (equipo, resguardatario, jefe inmediato, carta anterior)
 * - Folio CR-#### (transacción + FOR UPDATE + UNIQUE KEY)
 * - Fotos (GD: corrige orientación, reduce a 1600 px, guarda JPG)
 * - Generación del .docx desde templates/Plantilla_Responsiva.docx (ZipArchive, sin librerías nuevas)
 */

if (!defined('CR_PLANTILLA')) {
    define('CR_PLANTILLA', __DIR__ . '/../../../templates/Plantilla_Responsiva.docx');
    define('CR_DIR_ARCHIVOS', __DIR__ . '/../../../Imagenes_Cartas');
    define('CR_RUTA_RELATIVA', 'Imagenes_Cartas');
}

/** Tipos de equipo que pueden llevar carta responsiva (periféricos no) */
function cr_tipos_permitidos() {
    return ['laptop', 'celular', 'all_in_one', 'pc', 'computadora'];
}

function cr_nombre_tipo($tipo) {
    $nombres = [
        'laptop' => 'Laptop', 'celular' => 'Celular', 'all_in_one' => 'All In One',
        'pc' => 'PC', 'computadora' => 'Computadora',
    ];
    return $nombres[$tipo] ?? ucfirst((string) $tipo);
}

/** Accesorios fijos del formato: clave => texto */
function cr_accesorios() {
    return [
        'cargador'  => 'Cargador',
        'cable_usb' => 'Cable USB',
        'adaptador' => 'Adaptador de corriente eléctrica',
        'funda'     => 'Funda',
        'mica'      => 'Mica de cristal',
    ];
}

function cr_estados() {
    return [
        'vigente'   => ['texto' => 'Vigente',   'badge' => 'bg-success'],
        'devuelta'  => ['texto' => 'Devuelta',  'badge' => 'bg-secondary'],
        'cancelada' => ['texto' => 'Cancelada', 'badge' => 'bg-danger'],
    ];
}

/** Equipo + departamento + usuarios asignados */
function cr_obtener_equipo($pdo, $equipo_id) {
    $stmt = $pdo->prepare("SELECT ie.*, d.nombre AS departamento_nombre
                           FROM inventario_equipos ie
                           LEFT JOIN departamentos d ON ie.departamento_id = d.id
                           WHERE ie.id = ?");
    $stmt->execute([(int) $equipo_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Posibles resguardatarios = USUARIO ASIGNADO del equipo (1 y 2).
 * Devuelve id, nombre, puesto, departamento_id y nombre del departamento.
 */
function cr_resguardatarios_equipo($pdo, $equipo) {
    $ids = array_values(array_filter([
        (int) ($equipo['usuario_asignado_id'] ?? 0),
        (int) ($equipo['usuario_asignado_2_id'] ?? 0),
    ]));
    if (!$ids) return [];

    $marcadores = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT u.id, u.nombre_completo, u.puesto, u.departamento_id,
                                  COALESCE(d.nombre, u.departamento) AS departamento_nombre
                           FROM usuarios u
                           LEFT JOIN departamentos d ON u.departamento_id = d.id
                           WHERE u.id IN ($marcadores)");
    $stmt->execute($ids);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Respetar el orden: usuario asignado 1, luego 2
    $orden = array_flip($ids);
    usort($filas, function ($a, $b) use ($orden) {
        return $orden[$a['id']] <=> $orden[$b['id']];
    });
    return $filas;
}

/**
 * Usuarios que pueden recibir el equipo (resguardatario): todos los activos.
 * Una carta nueva = asignación / reasignación del equipo a ese usuario.
 */
function cr_usuarios_resguardo($pdo) {
    return $pdo->query("SELECT u.id, u.nombre_completo, u.puesto, u.departamento_id,
                               COALESCE(d.nombre, u.departamento) AS departamento_nombre
                        FROM usuarios u
                        LEFT JOIN departamentos d ON u.departamento_id = d.id
                        WHERE u.activo = 1
                        ORDER BY u.nombre_completo")->fetchAll(PDO::FETCH_ASSOC);
}

/** Jefes (jefe_inmediato = 1) activos agrupados por departamento_id */
function cr_jefes_por_departamento($pdo) {
    $filas = $pdo->query("SELECT id, nombre_completo, departamento_id
                          FROM usuarios
                          WHERE activo = 1 AND jefe_inmediato = 1
                          ORDER BY nombre_completo")->fetchAll(PDO::FETCH_ASSOC);
    $jefes = [];
    foreach ($filas as $f) {
        $jefes[(int) $f['departamento_id']][] = ['id' => (int) $f['id'], 'nombre' => $f['nombre_completo']];
    }
    return $jefes;
}

/** Última carta del equipo (para prellenar valor, accesorios, nombre comercial) */
function cr_ultima_carta_equipo($pdo, $equipo_id) {
    $stmt = $pdo->prepare("SELECT * FROM cartas_responsivas
                           WHERE equipo_id = ? AND estado <> 'cancelada'
                           ORDER BY id DESC LIMIT 1");
    $stmt->execute([(int) $equipo_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function cr_obtener_carta($pdo, $carta_id) {
    $stmt = $pdo->prepare("SELECT cr.*, ie.estado AS equipo_estado,
                                  us.nombre_completo AS firmado_subido_por_nombre,
                                  uc.nombre_completo AS cerrado_por_nombre
                           FROM cartas_responsivas cr
                           LEFT JOIN inventario_equipos ie ON cr.equipo_id = ie.id
                           LEFT JOIN usuarios us ON cr.firmado_subido_por = us.id
                           LEFT JOIN usuarios uc ON cr.cerrado_por = uc.id
                           WHERE cr.id = ?");
    $stmt->execute([(int) $carta_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Siguiente folio CR-0001. Llamar DENTRO de una transacción
 * (el FOR UPDATE bloquea hasta el commit; el UNIQUE KEY es la red de seguridad).
 * Usa la conexión $pdo recibida (no abrir otra: evita deadlocks).
 */
function cr_generar_folio($pdo) {
    $stmt = $pdo->query("SELECT MAX(CAST(SUBSTRING(folio, 4) AS UNSIGNED)) AS ultimo
                         FROM cartas_responsivas FOR UPDATE");
    $ultimo = (int) ($stmt->fetchColumn() ?: 0);
    return 'CR-' . str_pad((string) ($ultimo + 1), 4, '0', STR_PAD_LEFT);
}

/** Carpeta de archivos de una carta (se protege con .htaccess: solo se sirven por PHP) */
function cr_dir_carta($folio) {
    if (!is_dir(CR_DIR_ARCHIVOS)) {
        @mkdir(CR_DIR_ARCHIVOS, 0775, true);
    }
    $htaccess = CR_DIR_ARCHIVOS . '/.htaccess';
    if (!file_exists($htaccess)) {
        @file_put_contents($htaccess, "Require all denied\n");
    }
    $dir = CR_DIR_ARCHIVOS . '/' . $folio;
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function cr_ruta_absoluta($ruta_relativa) {
    // Ruta guardada en BD: Imagenes_Cartas/CR-0001/archivo.ext
    return __DIR__ . '/../../../' . $ruta_relativa;
}

/**
 * Valida un archivo subido. Devuelve [ok(bool), error(string), extension]
 */
function cr_validar_archivo($archivo, $extensiones, $max_bytes = 10485760) {
    if (empty($archivo) || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [false, '', ''];
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        return [false, 'Error al subir el archivo ' . $archivo['name'] . '.', ''];
    }
    $ext = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $extensiones, true)) {
        return [false, 'Formato no permitido: ' . $archivo['name'] . ' (solo ' . implode(', ', $extensiones) . ').', ''];
    }
    if ($archivo['size'] > $max_bytes) {
        return [false, 'El archivo ' . $archivo['name'] . ' excede ' . round($max_bytes / 1048576) . ' MB.', ''];
    }
    return [true, '', $ext];
}

/**
 * Guarda una foto como JPG: corrige orientación EXIF (fotos de celular),
 * reduce a máximo 1600 px y comprime. Así el .docx no pesa de más.
 */
function cr_guardar_foto($tmp, $destino) {
    $info = @getimagesize($tmp);
    if (!$info) return false;

    switch ($info[2]) {
        case IMAGETYPE_JPEG: $img = @imagecreatefromjpeg($tmp); break;
        case IMAGETYPE_PNG:  $img = @imagecreatefrompng($tmp);  break;
        default: return false;
    }
    if (!$img) return false;

    // Orientación EXIF
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmp);
        $orient = (int) ($exif['Orientation'] ?? 1);
        if ($orient === 3) $img = imagerotate($img, 180, 0);
        if ($orient === 6) $img = imagerotate($img, -90, 0);
        if ($orient === 8) $img = imagerotate($img, 90, 0);
    }

    $w = imagesx($img);
    $h = imagesy($img);
    $max = 1600;
    $escala = min(1, $max / max($w, $h));
    $nw = (int) round($w * $escala);
    $nh = (int) round($h * $escala);

    // Fondo blanco (PNG con transparencia)
    $lienzo = imagecreatetruecolor($nw, $nh);
    imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
    imagecopyresampled($lienzo, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);

    $ok = imagejpeg($lienzo, $destino, 82);
    imagedestroy($img);
    imagedestroy($lienzo);
    return $ok;
}

// =====================================================================
// GENERACIÓN DEL .DOCX
// =====================================================================

function cr_xml($texto) {
    return htmlspecialchars((string) $texto, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/** Texto multilínea para un <w:t>: los saltos se convierten en <w:br/> */
function cr_xml_multilinea($texto) {
    $lineas = preg_split('/\r\n|\r|\n/', (string) $texto);
    return implode('</w:t><w:br/><w:t xml:space="preserve">', array_map('cr_xml', $lineas));
}

function cr_fecha_dmy($fecha) {
    return $fecha ? date('d/m/Y', strtotime($fecha)) : '';
}

/** Fecha en texto para la leyenda de firma: "1 de diciembre de 2026" */
function cr_fecha_texto($fecha) {
    $meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
              'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $ts = $fecha ? strtotime($fecha) : time();
    return date('j', $ts) . ' de ' . $meses[(int) date('n', $ts)] . ' de ' . date('Y', $ts);
}

/** Valores que reemplazan los {{MARCADORES}} de la plantilla */
function cr_valores_plantilla($carta) {
    $articulo = trim(implode(' ', array_filter([
        $carta['marca'], $carta['modelo'], $carta['nombre_comercial'],
    ])));

    $v = [
        'RESGUARDATARIO'    => $carta['resguardatario_nombre'],
        'PUESTO'            => $carta['puesto'],
        'AREA'              => $carta['area'],
        'JEFE_INMEDIATO'    => $carta['jefe_inmediato_nombre'],
        'FECHA_RECEPCION'   => cr_fecha_dmy($carta['fecha_recepcion']),
        'ARTICULO'          => $articulo !== '' ? $articulo : cr_nombre_tipo($carta['tipo_equipo']),
        'CONDICION'         => $carta['condicion'] === 'nuevo' ? 'NUEVO' : 'USADO',
        'VALOR_COMERCIAL'   => $carta['valor_comercial'] !== null && $carta['valor_comercial'] !== ''
                                  ? number_format((float) $carta['valor_comercial'], 2) : '________',
        'SN'                => $carta['numero_serie'] ?: 'N/A',
        'IMEI'              => $carta['tipo_equipo'] === 'celular' ? ($carta['imei'] ?: '') : 'N/A',
        'CELULAR'           => $carta['tipo_equipo'] === 'celular' ? ($carta['celular_numero'] ?: '') : 'N/A',
        'CONTRASENA'        => $carta['tipo_equipo'] === 'celular' ? ($carta['celular_contrasena'] ?: '') : 'N/A',
        'OTRO'              => trim((string) $carta['accesorio_otro']) !== '' ? $carta['accesorio_otro'] : '____________________',
        'FOTO_1_LEYENDA'    => $carta['foto_1_leyenda'],
        'FOTO_2_LEYENDA'    => $carta['foto_2_leyenda'],
        'ENTREGA_NOMBRE'    => $carta['entrega_nombre'],
        'RECIBE_NOMBRE'     => $carta['resguardatario_nombre'],
        'ELABORO'           => $carta['elaboro_nombre'],
        // Día en que se hizo la carta (no cambia aunque se vuelva a descargar después)
        'FECHA_FIRMA'       => cr_fecha_texto($carta['fecha_registro'] ?? null),
    ];
    return $v;
}

/**
 * Renglones aproximados que ocupa la columna OBSERVACIONES (≈13 caracteres por renglón).
 */
function cr_renglones_observaciones($carta, $imeis) {
    $r = function ($texto) {
        $n = 0;
        foreach (preg_split('/\r\n|\r|\n/', (string) $texto) as $linea) {
            $n += max(1, (int) ceil(mb_strlen(trim($linea)) / 13));
        }
        return $n;
    };
    $v = cr_valores_plantilla($carta);
    $total = 4;                                   // etiquetas SN / IMEI / # Celular / Contraseña
    $total += $r($v['SN']) + max(1, count($imeis)) + $r($v['CELULAR']) + $r($v['CONTRASENA']);
    $obs = trim((string) ($carta['observaciones'] ?? ''));
    if ($obs !== '') $total += $r($obs);
    return $total;
}

/**
 * El renglón de la tabla de artículo mide ~9 renglones (columna ARTICULO). Si OBSERVACIONES
 * pasa de eso, el renglón crece y "Elaboró" se iría a la hoja 2. Para evitarlo se quitan
 * hasta 2 de los 3 renglones vacíos que hay entre las firmas y "Elaboró" (siempre queda 1).
 */
function cr_compactar_hoja1($xml, $renglones_obs) {
    $exceso = $renglones_obs - 9;
    if ($exceso <= 0) return $xml;
    $quitar = min(2, $exceso);

    if (!preg_match_all('/<w:p\b(?:(?!<w:p\b).)*?<\/w:p>/s', $xml, $m, PREG_OFFSET_CAPTURE)) return $xml;
    $parrafos = $m[0];
    foreach ($parrafos as $i => [$p, $pos]) {
        if (strpos($p, 'Elabor') === false) continue;
        // Párrafos vacíos inmediatamente antes de "Elaboró"
        $vacios = [];
        for ($j = $i - 1; $j >= 0 && !preg_match('/<w:t[ >]/', $parrafos[$j][0]); $j--) $vacios[] = $parrafos[$j];
        $quitar = min($quitar, count($vacios) - 1);
        // Se quitan de abajo hacia arriba (offsets descendentes: no se recorren posiciones)
        for ($k = 0; $k < $quitar; $k++) {
            [$pv, $posv] = $vacios[$k];
            $xml = substr($xml, 0, $posv) . substr($xml, $posv + strlen($pv));
        }
        break;
    }
    return $xml;
}

/**
 * Marca los accesorios entregados cambiando la viñeta del renglón (□ / o) por ☒.
 * La lista con viñeta ☒ se crea al generar el documento, copiando la lista que usa
 * el renglón en la plantilla. Así funciona aunque la plantilla se vuelva a guardar
 * en Word (Word borra las listas que no usa ningún renglón y cambia sus números).
 */
function cr_marcar_accesorios($xml, &$numbering, $carta) {
    $acc = array_filter(explode(',', (string) $carta['accesorios']));
    $marcar = [];
    foreach (cr_accesorios() as $clave => $texto) {
        if (in_array($clave, $acc, true)) $marcar[] = $texto;
    }
    $con_otro = trim((string) $carta['accesorio_otro']) !== '';
    if (!$marcar && !$con_otro) return $xml;

    $copias = []; // numId original => numId de la copia con ☒

    return preg_replace_callback('/<w:p\b(?:(?!<w:p\b).)*?<\/w:p>/s', function ($m) use ($marcar, $con_otro, &$numbering, &$copias) {
        $p = $m[0];
        if (!preg_match('/<w:numId w:val="(\d+)"\/>/', $p, $mn)) return $p;
        preg_match_all('/<w:t(?:\s[^>]*)?>([^<]*)<\/w:t>/', $p, $t);
        $texto = trim(html_entity_decode(implode('', $t[1]), ENT_QUOTES | ENT_XML1, 'UTF-8'));
        $es = in_array($texto, $marcar, true) || ($con_otro && strpos($texto, 'Otro') === 0);
        if (!$es) return $p;

        $num = $mn[1];
        if (!isset($copias[$num])) {
            $copias[$num] = cr_lista_marcada($numbering, $num);
        }
        if (!$copias[$num]) return $p;
        return str_replace('<w:numId w:val="' . $num . '"/>', '<w:numId w:val="' . $copias[$num] . '"/>', $p);
    }, $xml);
}

/**
 * Copia la lista $num_id de numbering.xml con la viñeta ☒ (Wingdings) en todos sus niveles.
 * Devuelve el numId nuevo, o null si no se encontró la lista.
 */
function cr_lista_marcada(&$numbering, $num_id) {
    if (!preg_match('/<w:num w:numId="' . $num_id . '"[^>]*>\s*<w:abstractNumId w:val="(\d+)"\/>/', $numbering, $m)) return null;
    $abs_id = $m[1];
    if (!preg_match('/<w:abstractNum\b[^>]*w:abstractNumId="' . $abs_id . '"[^>]*>.*?<\/w:abstractNum>/s', $numbering, $ma)) return null;

    preg_match_all('/w:abstractNumId="(\d+)"/', $numbering, $ids_abs);
    preg_match_all('/<w:num w:numId="(\d+)"/', $numbering, $ids_num);
    $nuevo_abs = max(array_map('intval', $ids_abs[1])) + 1;
    $nuevo_num = max(array_map('intval', $ids_num[1])) + 1;

    $abs = $ma[0];
    $abs = preg_replace('/w:abstractNumId="' . $abs_id . '"/', 'w:abstractNumId="' . $nuevo_abs . '"', $abs, 1);
    $abs = preg_replace('/<w:nsid w:val="[0-9A-Fa-f]+"\/>/', '<w:nsid w:val="' . sprintf('%08X', mt_rand(0x10000000, 0x7FFFFFFF)) . '"/>', $abs);
    $abs = preg_replace('/<w15:restartNumberingAfterBreak[^>]*\/>/', '', $abs);
    $abs = preg_replace_callback('/<w:lvl\b.*?<\/w:lvl>/s', function ($l) {
        $lvl = $l[0];
        $lvl = preg_replace('/<w:numFmt w:val="[^"]*"\/>/', '<w:numFmt w:val="bullet"/>', $lvl);
        $lvl = preg_replace('/<w:lvlText w:val="[^"]*"\/>/', '<w:lvlText w:val="' . "\u{F0FD}" . '"/>', $lvl);
        if (preg_match('/<w:rFonts [^>]*\/>/', $lvl)) {
            $lvl = preg_replace('/<w:rFonts [^>]*\/>/', '<w:rFonts w:ascii="Wingdings" w:hAnsi="Wingdings" w:hint="default"/>', $lvl);
        } elseif (strpos($lvl, '<w:rPr>') !== false) {
            $lvl = str_replace('<w:rPr>', '<w:rPr><w:rFonts w:ascii="Wingdings" w:hAnsi="Wingdings" w:hint="default"/>', $lvl);
        } else {
            $lvl = str_replace('</w:lvl>', '<w:rPr><w:rFonts w:ascii="Wingdings" w:hAnsi="Wingdings" w:hint="default"/></w:rPr></w:lvl>', $lvl);
        }
        return $lvl;
    }, $abs);

    // Las <w:abstractNum> van antes de las <w:num>
    $pos = strpos($numbering, '<w:num ');
    $numbering = substr($numbering, 0, $pos) . $abs . substr($numbering, $pos);
    $numbering = str_replace('</w:numbering>',
        '<w:num w:numId="' . $nuevo_num . '"><w:abstractNumId w:val="' . $nuevo_abs . '"/></w:num></w:numbering>', $numbering);
    return $nuevo_num;
}

/**
 * XML de una imagen anclada que ocupa el lugar del recuadro gris de la plantilla
 * (misma posición, ajustada al recuadro conservando proporción).
 */
function cr_xml_imagen($rid, $doc_id, $nombre, $pos_h, $pos_v, $caja_cx, $caja_cy, $img_w, $img_h) {
    $escala = min($caja_cx / $img_w, $caja_cy / $img_h);
    $cx = (int) round($img_w * $escala);
    $cy = (int) round($img_h * $escala);
    $off_h = $pos_h + (int) round(($caja_cx - $cx) / 2);
    $off_v = $pos_v + (int) round(($caja_cy - $cy) / 2);

    return '<w:drawing><wp:anchor distT="0" distB="0" distL="114300" distR="114300" simplePos="0" relativeHeight="251670528" '
        . 'behindDoc="0" locked="0" layoutInCell="1" allowOverlap="1">'
        . '<wp:simplePos x="0" y="0"/>'
        . '<wp:positionH relativeFrom="column"><wp:posOffset>' . $off_h . '</wp:posOffset></wp:positionH>'
        . '<wp:positionV relativeFrom="paragraph"><wp:posOffset>' . $off_v . '</wp:posOffset></wp:positionV>'
        . '<wp:extent cx="' . $cx . '" cy="' . $cy . '"/><wp:effectExtent l="0" t="0" r="0" b="0"/><wp:wrapNone/>'
        . '<wp:docPr id="' . $doc_id . '" name="' . $nombre . '"/>'
        . '<wp:cNvGraphicFramePr><a:graphicFrameLocks xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" noChangeAspect="1"/></wp:cNvGraphicFramePr>'
        . '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
        . '<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
        . '<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
        . '<pic:nvPicPr><pic:cNvPr id="' . $doc_id . '" name="' . $nombre . '.jpg"/><pic:cNvPicPr/></pic:nvPicPr>'
        . '<pic:blipFill><a:blip r:embed="' . $rid . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
        . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm>'
        . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
        . '</pic:pic></a:graphicData></a:graphic></wp:anchor></w:drawing>';
}

/**
 * Sustituye el recuadro gris (forma "FOTO_1" / "FOTO_2") por la imagen.
 * Si no hay foto, el recuadro se queda como en la plantilla.
 */
function cr_insertar_foto($zip, $xml, &$rels, $marcador, $ruta_foto, $num) {
    if (!$ruta_foto || !is_file($ruta_foto)) return $xml;

    // Bloque <mc:AlternateContent> que contiene la forma con name="FOTO_n"
    $pos = strpos($xml, 'name="' . $marcador . '"');
    if ($pos === false) return $xml;
    $ini = strrpos(substr($xml, 0, $pos), '<mc:AlternateContent>');
    $fin = strpos($xml, '</mc:AlternateContent>', $pos);
    if ($ini === false || $fin === false) return $xml;
    $fin += strlen('</mc:AlternateContent>');
    $bloque = substr($xml, $ini, $fin - $ini);

    preg_match('/<wp:positionH[^>]*><wp:posOffset>(-?\d+)<\/wp:posOffset>/', $bloque, $mh);
    preg_match('/<wp:positionV[^>]*><wp:posOffset>(-?\d+)<\/wp:posOffset>/', $bloque, $mv);
    preg_match('/<wp:extent cx="(\d+)" cy="(\d+)"/', $bloque, $me);
    if (!$mh || !$mv || !$me) return $xml;

    $dim = @getimagesize($ruta_foto);
    if (!$dim) return $xml;

    // Media + relación
    $nombre_media = 'cr_foto_' . $num . '.jpg';
    $zip->addFromString('word/media/' . $nombre_media, file_get_contents($ruta_foto));

    // Las relaciones se acumulan en $rels y se escriben una sola vez al final
    // (ZipArchive no devuelve con getFromName lo agregado antes de close())
    $rid = 'rIdCRFoto' . $num;
    if (strpos($rels, 'Id="' . $rid . '"') === false) {
        $rels = str_replace('</Relationships>',
            '<Relationship Id="' . $rid . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/' . $nombre_media . '"/></Relationships>',
            $rels);
    }

    $imagen = cr_xml_imagen($rid, 9100 + $num, $marcador,
        (int) $mh[1], (int) $mv[1], (int) $me[1], (int) $me[2], $dim[0], $dim[1]);

    return substr($xml, 0, $ini) . $imagen . substr($xml, $fin);
}

/**
 * Genera el .docx de la carta en $ruta_salida.
 * @return bool
 */
function cr_generar_docx($carta, $ruta_salida) {
    if (!is_file(CR_PLANTILLA)) {
        error_log('Carta Responsiva: no existe la plantilla ' . CR_PLANTILLA);
        return false;
    }
    if (!copy(CR_PLANTILLA, $ruta_salida)) return false;

    $zip = new ZipArchive();
    if ($zip->open($ruta_salida) !== true) return false;

    $xml = $zip->getFromName('word/document.xml');

    // Marcadores de texto
    $valores = cr_valores_plantilla($carta);
    // IMEI doble SIM: un IMEI por renglón (la columna de Observaciones es angosta)
    // (se separa por " / " o coma; así "N/A" no se parte)
    $imeis = array_filter(array_map('trim', preg_split('#\s+/\s+|\s*,\s*#', (string) $valores['IMEI'])));
    $xml = str_replace('{{IMEI}}', cr_xml_multilinea(implode("\n", $imeis)), $xml);
    unset($valores['IMEI']);
    foreach ($valores as $marcador => $valor) {
        $xml = str_replace('{{' . $marcador . '}}', cr_xml($valor), $xml);
    }
    // Observaciones: en un renglón nuevo debajo de la contraseña, solo si hay texto
    $obs = trim((string) ($carta['observaciones'] ?? ''));
    $xml = str_replace('{{OBSERVACIONES}}',
        $obs !== '' ? '</w:t><w:br/><w:t xml:space="preserve">' . cr_xml_multilinea($obs) : '', $xml);

    // Accesorios entregados: su viñeta cambia a ☒
    $numbering = $zip->getFromName('word/numbering.xml');
    if ($numbering !== false) {
        $xml = cr_marcar_accesorios($xml, $numbering, $carta);
        $zip->addFromString('word/numbering.xml', $numbering);
    }

    // Si Observaciones crece más que el espacio del formato, se compacta el espacio antes de "Elaboró"
    $xml = cr_compactar_hoja1($xml, cr_renglones_observaciones($carta, $imeis));

    // Fotos
    $rels = $zip->getFromName('word/_rels/document.xml.rels');
    $xml = cr_insertar_foto($zip, $xml, $rels, 'FOTO_1', $carta['foto_1'] ? cr_ruta_absoluta($carta['foto_1']) : '', 1);
    $xml = cr_insertar_foto($zip, $xml, $rels, 'FOTO_2', $carta['foto_2'] ? cr_ruta_absoluta($carta['foto_2']) : '', 2);
    $zip->addFromString('word/_rels/document.xml.rels', $rels);

    // Tipo de contenido JPG
    $tipos = $zip->getFromName('[Content_Types].xml');
    if (stripos($tipos, 'Extension="jpg"') === false) {
        $tipos = str_replace('<Default Extension="png"',
            '<Default Extension="jpg" ContentType="image/jpeg"/><Default Extension="png"', $tipos);
        $zip->addFromString('[Content_Types].xml', $tipos);
    }

    $zip->addFromString('word/document.xml', $xml);
    return $zip->close();
}