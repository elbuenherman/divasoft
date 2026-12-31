<?php  
                                                         
// ============================================================================
//  funciones_v2.php  -  Logica nueva (estilo v3).
//  Consola de Correos / Facturas: extraccion desde Gmail.
// ============================================== ==============================
 
                  
// ============================================================================
// UTILIDADES COMUNES (#073)
// ============================================================================

// Tipo de un archivo segun la EXTENSION de su nombre: es la unica regla, para
// guardar (MIMETYPE de archivo_correo) y para servir (ver_adjunto.php). El tipo
// que declara el correo o el navegador no se usa: lo elige quien manda el
// archivo, y un "factura.pdf" declarado como text/html se abria como pagina
// dentro del sistema, con la sesion de quien lo miraba.
//   .pdf        -> application/pdf, se muestra (inline);
//   .xls, .xlsx -> su tipo de Excel, se descarga (attachment);
//   lo demas    -> application/octet-stream, se descarga.
// Devuelve array("EXTENSION", "MIME", "DISPOSICION").
function tipo_archivo_por_extension_dsft($nombre_archivo)
    {
    $extension = strtolower(pathinfo((string)$nombre_archivo, PATHINFO_EXTENSION));
    $tipo      = array("EXTENSION" => $extension, "MIME" => "application/octet-stream", "DISPOSICION" => "attachment");
    if($extension == "pdf")
        {
        $tipo["MIME"]        = "application/pdf";
        $tipo["DISPOSICION"] = "inline";
        }
    else if($extension == "xls")
        $tipo["MIME"] = "application/vnd.ms-excel";
    else if($extension == "xlsx")
        $tipo["MIME"] = "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet";
    return $tipo;
    }

// Texto en UTF-8 valido: si trae bytes que no lo son (un nombre de archivo en
// Latin-1, por ejemplo), quedan como "?" en vez de hacer fallar json_encode o
// las expresiones con /u.
function utf8_valido_dsft($texto)
    {
    $texto = (string)$texto;
    if(preg_match('//u', $texto))
        return $texto;
    if(function_exists('mb_convert_encoding'))
        return mb_convert_encoding($texto, 'UTF-8', 'UTF-8');
    return preg_replace('/[\x80-\xFF]/', '?', $texto);
    }

// Valor de la cabecera Content-Disposition para servir un archivo con su
// nombre. El nombre va sin comillas, barras invertidas ni caracteres de
// control (no puede cortar la cabecera ni agregar otra): en filename, solo
// ASCII (lo demas queda como "_"); en filename*, completo en UTF-8 (RFC 6266),
// que es el que usan los navegadores actuales.
//   $disposicion: "inline" o "attachment".
function cabecera_disposicion_dsft($disposicion, $nombre_archivo)
    {
    $disposicion = ($disposicion == "inline") ? "inline" : "attachment";
    $nombre      = utf8_valido_dsft($nombre_archivo);
    $nombre      = trim(preg_replace('/[\x00-\x1F\x7F"\\\\]/u', '', $nombre));
    if($nombre == "")
        $nombre = "archivo";
    $nombre_ascii = preg_replace('/[^\x20-\x7E]/u', '_', $nombre);
    return $disposicion.'; filename="'.$nombre_ascii.'"; filename*=UTF-8\'\''.rawurlencode($nombre);
    }

// Texto de datos (nombre de un adjunto, finca, numero de factura, guia...)
// como argumento de una funcion JS dentro de un atributo HTML (onclick, href
// javascript:). json_encode lo deja como cadena JS valida, con sus comillas, y
// htmlspecialchars lo protege dentro del atributo: el navegador decodifica las
// entidades y el JS recibe el texto tal cual, aunque traiga comillas, < o >.
// Se usa SIN comillas alrededor:
//   'onclick="regenerar_factura('.$codigo_ff.', '.$codigo_adj.', '.texto_js_dsft($nombre).');"'
// Con UTF-8 invalido no devuelve vacio: los bytes malos quedan como "?".
function texto_js_dsft($texto)
    {
    $json = json_encode(utf8_valido_dsft($texto));
    if($json === false)
        $json = '""';
    return htmlspecialchars($json, ENT_QUOTES, 'UTF-8');
    }


// Normaliza texto: minusculas y sin tildes/dieresis/enie. 
function normalizar_texto_correo($texto)
    {
    $texto = mb_strtolower((string)$texto, 'UTF-8');
    $reemplazos = array(
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
        'ü' => 'u', 'ñ' => 'n'
        );
    return strtr($texto, $reemplazos);
    }


// Retorna true si el dominio del remitente esta en la lista de bloqueados.
// Esta verificacion gana sobre todo lo demas y se ejecuta antes de cualquier
// otra regla. Tres patrones soportados:
//   - direccion exacta:  compras2@divaflor.com  (solo esa direccion)
//   - dominio completo:  @ifc.net.co            (cualquier address @ifc.net.co)
//   - dominio completo:  @saftec.com.ec, @directcargo.ec
// Comparacion case-insensitive (strtolower previo + patrones en minusculas).
function remitente_dominio_bloqueado($de)
    {
    if($de == "")
        return false;
    $de_lower = strtolower((string)$de);

    $patrones = array(
        1 => 'compras2@divaflor.com',
        2 => '@ifc.net.co',
        3 => '@saftec.com.ec',
        4 => '@directcargo.ec'
        );
    $total = count($patrones);
    for($i=1; $i<=$total; $i++)
        {
        if(strpos($de_lower, $patrones[$i]) !== false)
            return true;
        }
    return false;
    }


// Retorna la palabra/frase prohibida encontrada en el texto, o cadena vacia
// si no hay match. Las prohibidas GANAN sobre las gatillo.
// Pre-normalizacion: '_' se reemplaza por espacio, asi "EST_CUENTA" matchea
// la frase "est cuenta". Luego se aplica normalizar_texto_correo (lowercase
// + sin tildes/enie).
function texto_es_prohibido_correo($texto)
    {
    $texto = str_replace('_', ' ', (string)$texto);
    $norm = normalizar_texto_correo($texto);
    if($norm == "")
        return "";

    // 1) Palabras sueltas.
    $palabras_sueltas = array(1 => 'credito', 'credit', 'disponible', 'disponibilidad', 'availability',
        'statement', 'balance', 'corte', 'reporte', 'promotion', 'promocion', 'oferta', 'offer');
    $total_sueltas = count($palabras_sueltas);
    for($i=1; $i<=$total_sueltas; $i++)
        {
        if(strpos($norm, $palabras_sueltas[$i]) !== false)
            return $palabras_sueltas[$i];
        }

    // 2) Frases (substring).
    $frases = array(1 => 'est cuenta', 'est cta', 'nota de credito', 'credit note',
        'pending invoices', 'facturas pendientes');
    $total_frases = count($frases);
    for($i=1; $i<=$total_frases; $i++)
        {
        if(strpos($norm, $frases[$i]) !== false)
            return $frases[$i];
        }

    // 3) Combinacion: ambas palabras presentes (no necesariamente juntas).
    if(strpos($norm, 'estado') !== false && strpos($norm, 'cuenta') !== false)
        return "estado+cuenta";

    return "";
    }


// Retorna true si el texto contiene factura/facturas/invoice/invoices.
function texto_es_factura_correo($texto)
    {
    $norm = normalizar_texto_correo($texto);
    if($norm == "")
        return false;

    $palabras_factura = array(1 => 'factura', 'facturas', 'invoice', 'invoices');
    $total_factura = count($palabras_factura);
    for($i=1; $i<=$total_factura; $i++)
        {
        if(strpos($norm, $palabras_factura[$i]) !== false)
            return true;
        }
    return false;
    }


// Extrae recursivamente el cuerpo de un mime especifico (text/plain o text/html).
function extraer_cuerpo_mime_correo($payload, $mime_buscado)
    {
    $acumulado = "";
    if(!$payload)
        return $acumulado;

    $mime = method_exists($payload, 'getMimeType') ? $payload->getMimeType() : "";
    if($mime == $mime_buscado)
        {
        $body = $payload->getBody();
        if($body)
            {
            $data = $body->getData();
            if(!empty($data))
                $acumulado .= base64_decode(strtr($data, '-_', '+/')) . " ";
            }
        }

    $sub = method_exists($payload, 'getParts') ? $payload->getParts() : null;
    if(!empty($sub))
        {
        $total_sub = count($sub);
        for($i=1; $i<=$total_sub; $i++)
            $acumulado .= extraer_cuerpo_mime_correo($sub[$i-1], $mime_buscado);
        }
    return $acumulado;
    }


// Recolecta recursivamente nombres de adjuntos PDF/XLSX/XLS/ZIP. El ZIP cuenta
// como adjunto valido para no descartar el correo; sus PDF/Excel se sacan al
// bajar el correo (extrae_contenido_zip_correo_dsft).
function buscar_adjuntos_correo($parts)
    {
    $encontrados = array();
    if(!is_array($parts))
        return $encontrados;

    $extensiones_validas = array(1 => 'pdf', 'xlsx', 'xls', 'zip');
    $total_parts = count($parts);
    for($i=1; $i<=$total_parts; $i++)
        {
        $part = $parts[$i-1];
        $filename = $part->getFilename();
        if(!empty($filename))
            {
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            if(in_array($ext, $extensiones_validas, true))
                $encontrados[] = $filename;
            }
        $sub = $part->getParts();
        if(!empty($sub))
            $encontrados = array_merge($encontrados, buscar_adjuntos_correo($sub));
        }
    return $encontrados;
    }


// Recolecta recursivamente las parts (objetos) que son adjuntos PDF/XLSX/XLS/ZIP.
function recolecta_parts_adjuntos_correo($payload, &$acumulado)
    {
    if(!$payload)
        return;

    $filename = method_exists($payload, 'getFilename') ? $payload->getFilename() : "";
    if(!empty($filename))
        {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if(in_array($ext, array('pdf', 'xlsx', 'xls', 'zip'), true))
            $acumulado[] = $payload;
        }

    $sub = method_exists($payload, 'getParts') ? $payload->getParts() : null;
    if(!empty($sub))
        {
        $total_sub = count($sub);
        for($i=1; $i<=$total_sub; $i++)
            recolecta_parts_adjuntos_correo($sub[$i-1], $acumulado);
        }
    }


// ----------------------------------------------------------------------------
// ADJUNTOS DE UN CORREO: PRIMERO SE BAJA TODO, DESPUES SE GUARDA
//
// Un correo se guarda con TODOS sus adjuntos o no se guarda, para que la
// proxima corrida lo vuelva a intentar:
//   1) descarga_adjuntos_correo_dsft baja a memoria los adjuntos validos (el
//      ZIP ya abierto y sus PDF sin proteccion, como en el #059);
//   2) guarda_correo_con_adjuntos_dsft inserta el correo y sus adjuntos en
//      una sola transaccion (rollback ante cualquier error de base).
// Un error PASAJERO al bajar (cuota agotada tras los reintentos, 429, 5xx,
// red, tiempo maximo de la corrida, o un ZIP que no se pudo abrir por una
// falla de este servidor) deja el correo sin guardar. Un error PERMANENTE de
// un adjunto (400/404 de Gmail, archivo vacio, ZIP danado, mas grande que lo
// que acepta la base) no: el correo se guarda con los demas y el log dice cual
// falto. Dos adjuntos con el mismo nombre se comparan por contenido (#073).
// ----------------------------------------------------------------------------

// Misma regla de duplicado de siempre: ya hay un adjunto con este IDCORREO +
// NOMBREARCHIVO en archivo_correo.
function adjunto_ya_guardado_dsft($id_mensaje, $nombre_archivo)
    {
    global $link;
    // Errores como valor de retorno solo para esta consulta (estilo v3); se
    // restaura el modo anterior.
    $driver_mysqli = new mysqli_driver();
    $modo_reporte  = $driver_mysqli->report_mode;
    mysqli_report(MYSQLI_REPORT_OFF);
    $sql_existe = "SELECT CODIGO FROM archivo_correo WHERE IDCORREO = '".mysqli_real_escape_string($link, $id_mensaje)."' AND NOMBREARCHIVO = '".mysqli_real_escape_string($link, $nombre_archivo)."'";
    $resultado_existe = mysqli_query($link, $sql_existe);
    mysqli_report($modo_reporte);
    return ($resultado_existe && mysqli_num_rows($resultado_existe) > 0);
    }


// md5 del adjunto ya guardado en archivo_correo con este IDCORREO +
// NOMBREARCHIVO: su HASHARCHIVO o, si quedo vacio (filas viejas), el MD5 del
// archivo guardado. "" si no hay ninguno o si falla la consulta.
function hash_adjunto_guardado_dsft($id_mensaje, $nombre_archivo)
    {
    global $link;
    $driver_mysqli = new mysqli_driver();
    $modo_reporte  = $driver_mysqli->report_mode;
    mysqli_report(MYSQLI_REPORT_OFF);
    $sql = "SELECT
        COALESCE(NULLIF(HASHARCHIVO, ''), MD5(ARCHIVO)) AS HASH
        FROM archivo_correo
        WHERE IDCORREO = '".mysqli_real_escape_string($link, $id_mensaje)."'
          AND NOMBREARCHIVO = '".mysqli_real_escape_string($link, $nombre_archivo)."'
        LIMIT 1";
    $resultado = mysqli_query($link, $sql);
    mysqli_report($modo_reporte);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return "";
    $fila = mysqli_fetch_assoc($resultado);
    return strtolower((string)$fila["HASH"]);
    }

// Nombre con el que se guarda un adjunto (#073). Si el correo ya trae otro
// adjunto con el mismo nombre (o ya hay uno guardado con ese IDCORREO +
// NOMBREARCHIVO), se compara el contenido (md5): igual = se guarda una sola
// vez (devuelve ""); distinto = este va con " (2)" antes de la extension (o
// " (3)", ...). Siempre deja una linea en el log. $nombres_lote: nombre => md5
// de lo ya juntado del correo.
function nombre_adjunto_sin_repetir_dsft($id_mensaje, $nombre, $hash, $nombres_lote, $fh_log)
    {
    $hash = strtolower((string)$hash);
    if(isset($nombres_lote[$nombre]))
        $hash_existente = strtolower((string)$nombres_lote[$nombre]);
    else
        $hash_existente = hash_adjunto_guardado_dsft($id_mensaje, $nombre);
    if($hash_existente === "")
        return $nombre;
    if($hash_existente === $hash)
        {
        if($fh_log)
            fwrite($fh_log, date("H:i:s")."   Correo ".$id_mensaje.": adjunto ".$nombre." repetido con el mismo contenido; se guarda una sola vez.\n");
        return "";
        }

    $extension = (string)pathinfo($nombre, PATHINFO_EXTENSION);
    $base      = ($extension != "") ? substr($nombre, 0, strlen($nombre) - strlen($extension) - 1) : $nombre;
    for($k=2; $k<=99; $k++)
        {
        $candidato = $base." (".$k.")".(($extension != "") ? ".".$extension : "");
        if(isset($nombres_lote[$candidato]))
            $hash_candidato = strtolower((string)$nombres_lote[$candidato]);
        else
            $hash_candidato = hash_adjunto_guardado_dsft($id_mensaje, $candidato);
        if($hash_candidato === $hash)
            {
            if($fh_log)
                fwrite($fh_log, date("H:i:s")."   Correo ".$id_mensaje.": adjunto ".$nombre." repetido con el mismo contenido que ".$candidato."; se guarda una sola vez.\n");
            return "";
            }
        if($hash_candidato !== "")
            continue;
        if($fh_log)
            fwrite($fh_log, date("H:i:s")."   Correo ".$id_mensaje.": adjunto ".$nombre." repetido con otro contenido; se guarda como ".$candidato.".\n");
        return $candidato;
        }
    if($fh_log)
        fwrite($fh_log, date("H:i:s")."   Correo ".$id_mensaje.": adjunto ".$nombre." repetido demasiadas veces; no se guarda.\n");
    return "";
    }

// Tope en bytes de un adjunto para esta corrida (max_allowed_packet menos el
// margen; 0 = sin control).
function maximo_adjunto_dsft()
    {
    global $gmail_estado_dsft;
    if(is_array($gmail_estado_dsft) && isset($gmail_estado_dsft["MAXIMO_ADJUNTO"]))
        return (int)$gmail_estado_dsft["MAXIMO_ADJUNTO"];
    return 0;
    }

// Error PERMANENTE al bajar un adjunto: Gmail responde 400 o 404 (pedido
// invalido o adjunto inexistente); repetir no lo arregla. Todo lo demas
// (cuota, 429, 5xx, red, errores sin respuesta de Gmail) es pasajero.
function fallo_descarga_permanente_dsft($e)
    {
    if(!method_exists($e, "getErrors"))
        return false;
    $codigo = (int)$e->getCode();
    return ($codigo == 400 || $codigo == 404);
    }


// Motivo de un fallo de descarga, en una linea, para el log.
function motivo_fallo_descarga_dsft($e)
    {
    global $gmail_estado_dsft;
    $motivo = describe_error_extraccion_dsft($e);
    if(is_array($gmail_estado_dsft) && $gmail_estado_dsft["CUOTA_AGOTADA"])
        {
        if($gmail_estado_dsft["SIN_TIEMPO"])
            $motivo = "cuota de Gmail excedida y sin tiempo para esperar - ".$motivo;
        else
            $motivo = "cuota de Gmail agotada después de 3 reintentos - ".$motivo;
        }
    return $motivo;
    }


// Paso 1: baja a memoria los adjuntos validos de un correo (PDF/XLSX/XLS y el
// contenido de los ZIP). Retorna la lista de archivos a guardar (NOMBREARCHIVO,
// MIMETYPE, BINARIO, CAMPOC1 y ZIP de origen). Si una descarga falla por un
// error PASAJERO, deja el detalle en $fallo_pasajero (ARCHIVO, MOTIVO, TIEMPO,
// EXCEPCION y LOCAL) y retorna null: el correo NO se guarda. LOCAL = un ZIP que
// no se pudo abrir por una falla de este servidor (sin ZipArchive, /tmp lleno),
// que se reintenta (#073). Los errores PERMANENTES de un adjunto se anotan en
// el log y se sigue con los demas: entre ellos, un adjunto mas grande que lo
// que acepta la base (max_allowed_packet, #073). Dos adjuntos con el mismo
// nombre se comparan por contenido (nombre_adjunto_sin_repetir_dsft).
function descarga_adjuntos_correo_dsft($service, $id_mensaje, $payload, $fh_log, &$fallo_pasajero)
    {
    global $gmail_estado_dsft;

    $fallo_pasajero = null;
    $archivos       = array();
    $nombres_lote   = array();   // nombre => md5 de lo ya juntado del correo
    $bytes_lote     = 0;
    $maximo_adjunto = maximo_adjunto_dsft();
    // Tope de lo que se junta en memoria por correo (un ZIP puede traer hasta
    // 20 archivos de 20 MB). Gmail no admite correos de mas de ~50 MB, asi
    // que no afecta a correos reales.
    $maximo_bytes_correo = 50 * 1024 * 1024;
    if(!$payload)
        return $archivos;

    // Recolectar las parts (objetos) que son adjuntos PDF/XLSX/XLS/ZIP.
    $parts_adjuntos = array();
    recolecta_parts_adjuntos_correo($payload, $parts_adjuntos);

    $total_parts = count($parts_adjuntos);
    for($i=1; $i<=$total_parts; $i++)
        {
        $part     = $parts_adjuntos[$i-1];
        $filename = $part->getFilename();

        $body = $part->getBody();
        if(!$body)
            continue;
        $attachment_id = $body->getAttachmentId();
        if(empty($attachment_id))
            continue;

        // El ZIP no se guarda: se guardan sus PDF/Excel. Un nombre repetido ya
        // no se salta antes de bajar: se compara el contenido (#073).
        $es_zip = (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) == 'zip');

        // Tamano que informa Gmail: si ya supera el tope de la base, ni se baja.
        $tamano_parte = (int)$body->getSize();
        if(!$es_zip && $maximo_adjunto > 0 && $tamano_parte > $maximo_adjunto)
            {
            if($fh_log)
                fwrite($fh_log, date("H:i:s")."   ERROR PERMANENTE: correo ".$id_mensaje.": el adjunto ".$filename." pesa ".$tamano_parte." bytes y la base acepta como máximo ".$maximo_adjunto." (max_allowed_packet con margen); se guarda el correo sin él.\n");
            continue;
            }

        // Tiempo maximo de la corrida (cron): error pasajero.
        if(is_array($gmail_estado_dsft) && $gmail_estado_dsft["LIMITE"] > 0 && microtime(true) > $gmail_estado_dsft["LIMITE"])
            {
            $fallo_pasajero = array("ARCHIVO" => $filename, "MOTIVO" => "se alcanzó el tiempo máximo de la corrida", "TIEMPO" => true, "EXCEPCION" => null);
            return null;
            }

        // Bajar el binario (viene en base64url), con espera y reintento ante
        // "cuota excedida" (gmail_llamada_dsft).
        try
            {
            $adjunto = gmail_llamada_dsft($service, 'attachment', $id_mensaje, $attachment_id);
            }
        catch(Exception $e)
            {
            if(!fallo_descarga_permanente_dsft($e))
                {
                $fallo_pasajero = array("ARCHIVO" => $filename, "MOTIVO" => motivo_fallo_descarga_dsft($e), "TIEMPO" => false, "EXCEPCION" => $e);
                return null;
                }
            if($fh_log)
                fwrite($fh_log, date("H:i:s")."   Correo ".$id_mensaje.": falta el adjunto ".$filename." (".describe_error_extraccion_dsft($e)."); se guarda sin él.\n");
            continue;
            }
        $data = $adjunto->getData();
        unset($adjunto);
        if(empty($data))
            {
            if($fh_log)
                fwrite($fh_log, date("H:i:s")."   Correo ".$id_mensaje.": falta el adjunto ".$filename." (vino vacío); se guarda sin él.\n");
            continue;
            }
        $binario = base64_decode(strtr($data, '-_', '+/'));
        unset($data);

        if($es_zip)
            {
            $fallo_local   = "";
            $contenido_zip = extrae_contenido_zip_correo_dsft($id_mensaje, $filename, $binario, $fh_log, $nombres_lote, $bytes_lote, $maximo_bytes_correo, $fallo_local);
            if($fallo_local != "")
                {
                $fallo_pasajero = array("ARCHIVO" => $filename, "MOTIVO" => $fallo_local, "TIEMPO" => false, "EXCEPCION" => null, "LOCAL" => true);
                return null;
                }
            $total_zip = count($contenido_zip);
            for($j=1; $j<=$total_zip; $j++)
                $archivos[] = $contenido_zip[$j-1];
            continue;
            }

        if($maximo_adjunto > 0 && strlen($binario) > $maximo_adjunto)
            {
            if($fh_log)
                fwrite($fh_log, date("H:i:s")."   ERROR PERMANENTE: correo ".$id_mensaje.": el adjunto ".$filename." pesa ".strlen($binario)." bytes y la base acepta como máximo ".$maximo_adjunto." (max_allowed_packet con margen); se guarda el correo sin él.\n");
            continue;
            }

        $hash_binario   = md5($binario);
        $nombre_guardar = nombre_adjunto_sin_repetir_dsft($id_mensaje, $filename, $hash_binario, $nombres_lote, $fh_log);
        if($nombre_guardar == "")
            continue;

        if($bytes_lote + strlen($binario) > $maximo_bytes_correo)
            {
            if($fh_log)
                fwrite($fh_log, date("H:i:s")."   Correo ".$id_mensaje.": falta el adjunto ".$filename." (supera el tope de 50 MB por correo); se guarda sin él.\n");
            continue;
            }
        $bytes_lote += strlen($binario);
        $nombres_lote[$nombre_guardar] = $hash_binario;
        // MIMETYPE por la extension (#073), no el que declara el correo.
        $tipo_adjunto = tipo_archivo_por_extension_dsft($nombre_guardar);
        $archivos[] = array(
            "NOMBREARCHIVO" => $nombre_guardar,
            "MIMETYPE"      => $tipo_adjunto["MIME"],
            "BINARIO"       => $binario,
            "CAMPOC1"       => null,
            "ZIP"           => ""
            );
        }
    return $archivos;
    }


// ----------------------------------------------------------------------------
// ADJUNTO ZIP (facturas electronicas que llegan comprimidas, ej. DIAN)
//
// Abre un ZIP ya descargado y devuelve, para guardarlos, los PDF/XLSX/XLS de
// adentro, cada uno con CAMPOC1 = nombre del ZIP de origen. El ZIP en si no
// se guarda. Se ignoran carpetas, ZIP anidados y todo lo demas (XML, etc.).
// Limites: un ZIP con mas de 20 entradas no se procesa y un archivo de mas de
// 20 MB descomprimido se salta. Los PDF protegidos (/Encrypt) pasan por
// quitar_proteccion_pdf_dsft. Un ZIP danado es un error permanente: se anota
// en el log y el correo se guarda con lo demas. Si el ZIP no se puede abrir
// por una falla LOCAL (sin ZipArchive, no se pudo crear o escribir el
// temporal, /tmp lleno, sin memoria), $fallo_local trae el motivo y quien llama
// no guarda el correo, para que se reintente (#073).
// $nombres_lote (nombre => md5) y $bytes_lote llevan lo ya juntado del correo
// (nombres repetidos y tope de memoria por correo).
// ----------------------------------------------------------------------------
function extrae_contenido_zip_correo_dsft($id_mensaje, $nombre_zip, $binario_zip, $fh_log, &$nombres_lote, &$bytes_lote, $maximo_bytes_correo, &$fallo_local = null)
    {
    $archivos        = array();
    $maximo_entradas = 20;
    $maximo_bytes    = 20 * 1024 * 1024;
    $maximo_adjunto  = maximo_adjunto_dsft();
    $fallo_local     = "";

    if(!class_exists('ZipArchive'))
        {
        $fallo_local = "ZipArchive no está disponible en este PHP";
        return $archivos;
        }
    if((string)$binario_zip === "")
        {
        if($fh_log)
            fwrite($fh_log, date("H:i:s")."   ZIP ".$nombre_zip.": vino vacio; no se abrio\n");
        return $archivos;
        }

    // ZipArchive necesita un archivo: temporal en el directorio del sistema,
    // que se borra siempre al salir (finally), tambien si algo falla.
    $ruta_temporal = @tempnam(sys_get_temp_dir(), "zip_correo_");
    if($ruta_temporal === false)
        {
        $fallo_local = "no se pudo crear el archivo temporal";
        return $archivos;
        }

    $zip         = new ZipArchive();
    $zip_abierto = false;
    try
        {
        if(@file_put_contents($ruta_temporal, $binario_zip) !== strlen($binario_zip))
            {
            $fallo_local = "no se pudo escribir el archivo temporal (¿/tmp lleno?)";
            return $archivos;
            }

        $modo_apertura = defined('ZipArchive::RDONLY') ? ZipArchive::RDONLY : 0;
        $apertura      = $zip->open($ruta_temporal, $modo_apertura);
        if($apertura !== true)
            {
            // Codigos de libzip que son de este servidor (abrir, leer o buscar
            // en el temporal, memoria): se reintenta. El resto (no es ZIP,
            // inconsistente, CRC...) es un ZIP danado: permanente.
            $codigos_locales = array(ZipArchive::ER_OPEN, ZipArchive::ER_READ, ZipArchive::ER_SEEK, ZipArchive::ER_MEMORY, ZipArchive::ER_TMPOPEN);
            if(in_array($apertura, $codigos_locales, true))
                {
                $fallo_local = "no se pudo abrir el temporal (código ".$apertura.")";
                return $archivos;
                }
            if($fh_log)
                fwrite($fh_log, date("H:i:s")."   ZIP ".$nombre_zip.": no se pudo abrir (danado o no es ZIP, codigo ".$apertura.")\n");
            return $archivos;
            }
        $zip_abierto = true;

        $total_entradas = (int)$zip->numFiles;
        if($total_entradas > $maximo_entradas)
            {
            if($fh_log)
                fwrite($fh_log, date("H:i:s")."   ZIP ".$nombre_zip.": trae ".$total_entradas." entradas (maximo ".$maximo_entradas."); no se proceso\n");
            return $archivos;
            }

        $encontrados = 0;   // PDF/Excel dentro del ZIP (guardados o no)
        for($i=1; $i<=$total_entradas; $i++)
            {
            $info = $zip->statIndex($i-1);
            if($info === false)
                continue;
            $nombre_entrada = str_replace("\\", "/", (string)$info['name']);

            // Carpetas.
            if(substr($nombre_entrada, -1) == "/")
                continue;

            // Solo el nombre base, nunca rutas: una entrada "../x.pdf" queda
            // "x.pdf". (Igual que basename, pero sin depender del locale con
            // nombres que traen tildes.)
            $posicion_barra = strrpos($nombre_entrada, "/");
            $nombre_archivo = ($posicion_barra === false) ? $nombre_entrada : substr($nombre_entrada, $posicion_barra + 1);
            if($nombre_archivo == "")
                continue;

            // Copias de recursos que agrega macOS al comprimir (__MACOSX/,
            // "._archivo.pdf"): no son el archivo real.
            if(strpos($nombre_entrada, "__MACOSX/") === 0 || strpos($nombre_archivo, "._") === 0)
                continue;

            $extension = strtolower(pathinfo($nombre_archivo, PATHINFO_EXTENSION));
            if($extension == "zip")
                {
                if($fh_log)
                    fwrite($fh_log, date("H:i:s")."   ZIP ".$nombre_zip.": ZIP anidado ignorado (".$nombre_archivo.")\n");
                continue;
                }
            if($extension != "pdf" && $extension != "xls" && $extension != "xlsx")
                continue;   // XML y todo lo demas
            $tipo_entrada = tipo_archivo_por_extension_dsft($nombre_archivo);
            $mimetype     = $tipo_entrada["MIME"];
            $encontrados++;

            // Tamano declarado, antes de leer nada.
            $tamano_declarado = (int)$info['size'];
            if($tamano_declarado > $maximo_bytes)
                {
                if($fh_log)
                    fwrite($fh_log, date("H:i:s")."   ZIP ".$nombre_zip.": ".$nombre_archivo." pesa ".$tamano_declarado." bytes descomprimido (maximo 20 MB); se salta\n");
                continue;
                }
            if($maximo_adjunto > 0 && $tamano_declarado > $maximo_adjunto)
                {
                if($fh_log)
                    fwrite($fh_log, date("H:i:s")."   ERROR PERMANENTE: ZIP ".$nombre_zip.": ".$nombre_archivo." pesa ".$tamano_declarado." bytes y la base acepta como máximo ".$maximo_adjunto." (max_allowed_packet con margen); se salta\n");
                continue;
                }

            // Se pide un byte mas que el tamano declarado: si llegan mas, el ZIP
            // miente sobre el tamano; si llega exacto, libzip ya verifico el CRC.
            $contenido = $zip->getFromIndex($i-1, $tamano_declarado + 1);
            if($contenido === false || strlen($contenido) == 0 || strlen($contenido) != $tamano_declarado)
                {
                if($fh_log)
                    fwrite($fh_log, date("H:i:s")."   ZIP ".$nombre_zip.": ".$nombre_archivo." no se pudo leer (danado, con clave o tamano distinto al declarado); se salta\n");
                continue;
                }

            // PDF protegido: se intenta quitar la proteccion; si no se puede,
            // se guarda el original.
            if($extension == "pdf")
                {
                $detalle_pdf = "";
                $contenido   = quitar_proteccion_pdf_dsft($contenido, $detalle_pdf);
                if($detalle_pdf != "" && $fh_log)
                    fwrite($fh_log, date("H:i:s")."   ".$nombre_archivo.": ".$detalle_pdf."\n");
                }

            // Despues de quitar la proteccion el PDF puede crecer.
            if($maximo_adjunto > 0 && strlen($contenido) > $maximo_adjunto)
                {
                if($fh_log)
                    fwrite($fh_log, date("H:i:s")."   ERROR PERMANENTE: ZIP ".$nombre_zip.": ".$nombre_archivo." pesa ".strlen($contenido)." bytes y la base acepta como máximo ".$maximo_adjunto." (max_allowed_packet con margen); se salta\n");
                continue;
                }

            // Nombre repetido (dentro del correo o ya guardado): se compara el
            // contenido (#073).
            $hash_contenido = md5($contenido);
            $nombre_guardar = nombre_adjunto_sin_repetir_dsft($id_mensaje, $nombre_archivo, $hash_contenido, $nombres_lote, $fh_log);
            if($nombre_guardar == "")
                continue;

            if($bytes_lote + strlen($contenido) > $maximo_bytes_correo)
                {
                if($fh_log)
                    fwrite($fh_log, date("H:i:s")."   ZIP ".$nombre_zip.": ".$nombre_archivo." supera el tope de 50 MB por correo; se salta\n");
                continue;
                }

            // CAMPOC1: nombre del ZIP de origen, hasta 64 caracteres (/u para no
            // cortar a la mitad una letra de varios bytes).
            $campoc1 = substr($nombre_zip, 0, 64);
            if(preg_match('/^.{0,64}/us', $nombre_zip, $coincidencia))
                $campoc1 = $coincidencia[0];

            $bytes_lote += strlen($contenido);
            $nombres_lote[$nombre_guardar] = $hash_contenido;
            $archivos[] = array(
                "NOMBREARCHIVO" => $nombre_guardar,
                "MIMETYPE"      => $mimetype,
                "BINARIO"       => $contenido,
                "CAMPOC1"       => $campoc1,
                "ZIP"           => $nombre_zip
                );
            }

        if($encontrados == 0 && $fh_log)
            fwrite($fh_log, date("H:i:s")."   ZIP ".$nombre_zip.": no trae ningun PDF ni Excel\n");
        }
    catch(Throwable $e)
        {
        if($fh_log)
            fwrite($fh_log, date("H:i:s")."   ZIP ".$nombre_zip.": error inesperado (".$e->getMessage()."); se sigue con el resto\n");
        }
    finally
        {
        if($zip_abierto)
            $zip->close();
        @unlink($ruta_temporal);
        }
    return $archivos;
    }


// INSERT de un adjunto en archivo_correo: el mismo INSERT preparado de siempre
// (LONGBLOB con send_long_data); los que salen de un ZIP, con CAMPOC1.
// Retorna true si quedo insertado; si no, deja el motivo en $error.
function inserta_archivo_correo_dsft($id_mensaje, $archivo, &$error)
    {
    global $link;
    $error     = "";
    $binario   = $archivo["BINARIO"];
    $nombre    = $archivo["NOMBREARCHIVO"];
    $mimetype  = $archivo["MIMETYPE"];
    $tamano    = strlen($binario);
    $hash      = md5($binario);
    $campoc1   = $archivo["CAMPOC1"];
    $blob_nulo = NULL;

    if($campoc1 === null)
        {
        $sql_insert = "INSERT INTO archivo_correo
            (IDCORREO, CODIGOFINCA, CODIGOCONSOLIDADO, NOMBREARCHIVO, MIMETYPE, TAMANOBYTES, HASHARCHIVO, ARCHIVO, RUTA, FECHAGUARDADO)
            VALUES
            (?, NULL, NULL, ?, ?, ?, ?, ?, NULL, NULL)";
        $stmt = mysqli_prepare($link, $sql_insert);
        if($stmt === false)
            {
            $error = mysqli_error($link);
            return false;
            }
        mysqli_stmt_bind_param($stmt, "sssisb", $id_mensaje, $nombre, $mimetype, $tamano, $hash, $blob_nulo);
        }
    else
        {
        $sql_insert = "INSERT INTO archivo_correo
            (IDCORREO, CODIGOFINCA, CODIGOCONSOLIDADO, NOMBREARCHIVO, MIMETYPE, TAMANOBYTES, HASHARCHIVO, ARCHIVO, RUTA, FECHAGUARDADO, CAMPOC1)
            VALUES
            (?, NULL, NULL, ?, ?, ?, ?, ?, NULL, NULL, ?)";
        $stmt = mysqli_prepare($link, $sql_insert);
        if($stmt === false)
            {
            $error = mysqli_error($link);
            return false;
            }
        mysqli_stmt_bind_param($stmt, "sssisbs", $id_mensaje, $nombre, $mimetype, $tamano, $hash, $blob_nulo, $campoc1);
        }
    mysqli_stmt_send_long_data($stmt, 5, $binario);
    $ejecutado = mysqli_stmt_execute($stmt);
    if(!$ejecutado)
        $error = mysqli_stmt_error($stmt);
    mysqli_stmt_close($stmt);
    return $ejecutado;
    }


// Paso 2: guarda el correo y sus adjuntos JUNTOS, en una transaccion: o queda
// todo o no queda nada (rollback ante cualquier error de base). Retorna el
// numero de adjuntos guardados, o -1 si no se guardo nada (motivo en
// $error_out). El log de cada adjunto se escribe solo despues del commit.
function guarda_correo_con_adjuntos_dsft($datos_correo, $archivos, $fh_log, &$error_out)
    {
    global $link;
    $error_out      = "";
    $en_transaccion = false;

    // Errores de MySQL como valor de retorno (estilo v3) solo dentro de esta
    // funcion; al salir se restaura el modo anterior.
    $driver_mysqli = new mysqli_driver();
    $modo_reporte  = $driver_mysqli->report_mode;
    mysqli_report(MYSQLI_REPORT_OFF);
    try
        {
        if(!mysqli_begin_transaction($link))
            {
            $error_out = "no se pudo iniciar la transaccion: ".mysqli_error($link);
            return -1;
            }
        $en_transaccion = true;

        // 1) El correo: el mismo INSERT de siempre.
        $sql_insert = "INSERT INTO correo_facturas_fincas
            (CODIGOFINCA, CODIGOCONSOLIDADO, IDCORREO, MESSAGEID, THREADID, FECHAHORA, FECHAPROCESADO,
             DE, PARA, CC, BCC, ASUNTO, CUERPOTEXTO, CUERPOHTML, ESTADO, CODIGOUSUARIOPROCESO, OBSERVACIONES)
            VALUES
            (NULL, NULL, '".mysqli_real_escape_string($link, $datos_correo["IDCORREO"])."', '".mysqli_real_escape_string($link, $datos_correo["MESSAGEID"])."', '".mysqli_real_escape_string($link, $datos_correo["THREADID"])."', '".mysqli_real_escape_string($link, $datos_correo["FECHAHORA"])."', NULL,
             '".mysqli_real_escape_string($link, $datos_correo["DE"])."', '".mysqli_real_escape_string($link, $datos_correo["PARA"])."', '".mysqli_real_escape_string($link, $datos_correo["CC"])."', '".mysqli_real_escape_string($link, $datos_correo["BCC"])."', '".mysqli_real_escape_string($link, $datos_correo["ASUNTO"])."', '".mysqli_real_escape_string($link, $datos_correo["CUERPOTEXTO"])."', '".mysqli_real_escape_string($link, $datos_correo["CUERPOHTML"])."', 1, NULL, NULL)";
        if(!mysqli_query($link, $sql_insert))
            {
            $error_out = "correo: ".mysqli_error($link);
            mysqli_rollback($link);
            $en_transaccion = false;
            return -1;
            }

        // 2) Sus adjuntos.
        $total_archivos = count($archivos);
        for($i=1; $i<=$total_archivos; $i++)
            {
            $error_archivo = "";
            if(!inserta_archivo_correo_dsft($datos_correo["IDCORREO"], $archivos[$i-1], $error_archivo))
                {
                $error_out = "adjunto ".$archivos[$i-1]["NOMBREARCHIVO"].": ".$error_archivo;
                mysqli_rollback($link);
                $en_transaccion = false;
                return -1;
                }
            }

        if(!mysqli_commit($link))
            {
            $error_out = "commit: ".mysqli_error($link);
            mysqli_rollback($link);
            $en_transaccion = false;
            return -1;
            }
        $en_transaccion = false;
        }
    catch(Throwable $e)
        {
        if($en_transaccion)
            @mysqli_rollback($link);
        $error_out = "error inesperado: ".$e->getMessage();
        return -1;
        }
    finally
        {
        mysqli_report($modo_reporte);
        }

    // Recien con todo confirmado, el log de cada adjunto (como siempre).
    $total_archivos = count($archivos);
    for($i=1; $i<=$total_archivos; $i++)
        {
        if(!$fh_log)
            break;
        $archivo = $archivos[$i-1];
        if($archivo["ZIP"] != "")
            fwrite($fh_log, date("H:i:s")."   Adjunto (de ZIP ".$archivo["ZIP"]."): ".$archivo["NOMBREARCHIVO"]." (".strlen($archivo["BINARIO"])." bytes)\n");
        else
            fwrite($fh_log, date("H:i:s")."   Adjunto: ".$archivo["NOMBREARCHIVO"]." (".strlen($archivo["BINARIO"])." bytes)\n");
        }
    return $total_archivos;
    }


// ----------------------------------------------------------------------------
// Quita la proteccion de un PDF cifrado (/Encrypt) reescribiendolo con
// Ghostscript (en el servidor esta en /bin/gs; no hay qpdf). La API de IA no
// admite PDF cifrados; los que se abren sin clave pero bloquean copiar se
// pueden reescribir sin proteccion.
// Retorna el PDF sin proteccion, o el original si no estaba protegido o no se
// pudo. $detalle explica que paso (queda vacio si no estaba protegido).
// Reutilizable; por ahora solo se usa con los PDF que salen de un ZIP.
// ----------------------------------------------------------------------------
function quitar_proteccion_pdf_dsft($binario, &$detalle = null)
    {
    $detalle = "";
    if(strpos($binario, "/Encrypt") === false)
        return $binario;

    $ruta_gs = "/bin/gs";

    $funciones_deshabilitadas = array_map('trim', explode(",", (string)ini_get("disable_functions")));
    if(!function_exists("exec") || in_array("exec", $funciones_deshabilitadas, true))
        {
        $detalle = "PDF protegido; exec no esta disponible, se guarda el original";
        return $binario;
        }
    // Con open_basedir, is_file() puede dar falso aunque gs exista: en ese
    // caso se intenta igual y el codigo 127 de exec indica que no existe.
    if((string)ini_get("open_basedir") == "" && !@is_file($ruta_gs))
        {
        $detalle = "PDF protegido; no existe ".$ruta_gs.", se guarda el original";
        return $binario;
        }

    $ruta_entrada  = @tempnam(sys_get_temp_dir(), "pdf_entrada_");
    $ruta_salida   = @tempnam(sys_get_temp_dir(), "pdf_salida_");
    $codigo_salida = -1;
    $salida_gs     = array();
    $resultado     = false;
    if($ruta_entrada !== false && $ruta_salida !== false && file_put_contents($ruta_entrada, $binario) !== false)
        {
        $comando = escapeshellarg($ruta_gs)." -q -dSAFER -dNOPAUSE -dBATCH -sDEVICE=pdfwrite"
            ." -sOutputFile=".escapeshellarg($ruta_salida)
            ." ".escapeshellarg($ruta_entrada)." 2>&1";
        // Como mucho 120 s (#073): un PDF raro podia dejar a Ghostscript
        // colgado y con el la corrida. Si no hay /usr/bin/timeout (127), se
        // repite sin el; 124 = se corto por tiempo.
        exec("/usr/bin/timeout 120 ".$comando, $salida_gs, $codigo_salida);
        if($codigo_salida === 127)
            {
            $salida_gs = array();
            exec($comando, $salida_gs, $codigo_salida);
            }
        if($codigo_salida === 0)
            $resultado = @file_get_contents($ruta_salida);
        }
    if($ruta_entrada !== false)
        @unlink($ruta_entrada);
    if($ruta_salida !== false)
        @unlink($ruta_salida);

    if($codigo_salida === -1)
        {
        $detalle = "PDF protegido; no se pudieron crear los archivos temporales, se guarda el original";
        return $binario;
        }
    if($codigo_salida === 127)
        {
        $detalle = "PDF protegido; no existe ".$ruta_gs.", se guarda el original";
        return $binario;
        }
    if($codigo_salida === 124)
        {
        $detalle = "PDF protegido; Ghostscript tardó más de 120 s y se cortó, se guarda el original";
        return $binario;
        }
    if($codigo_salida !== 0)
        {
        $primera_linea = (count($salida_gs) > 0) ? ": ".trim($salida_gs[0]) : "";
        $detalle = "PDF protegido; Ghostscript termino con codigo ".$codigo_salida.$primera_linea.", se guarda el original";
        return $binario;
        }
    if($resultado === false || substr($resultado, 0, 4) !== "%PDF")
        {
        $detalle = "PDF protegido; la salida de Ghostscript no es un PDF, se guarda el original";
        return $binario;
        }
    if(strpos($resultado, "/Encrypt") !== false)
        {
        $detalle = "PDF protegido; sigue protegido despues de Ghostscript, se guarda el original";
        return $binario;
        }

    $detalle = "proteccion quitada con Ghostscript (".strlen($binario)." -> ".strlen($resultado)." bytes)";
    return $resultado;
    }


// Procesa un mensaje: aplica filtros y verifica duplicado por IDCORREO. NO
// inserta: el correo se guarda junto con sus adjuntos, recien cuando todos
// bajaron bien (guarda_correo_con_adjuntos_dsft).
// Retorna un veredicto descriptivo: 'aprobado' (paso los filtros y no
// existe; sus datos quedan en $datos_correo_out), 'saltado:duplicado', o
// 'descartado:<motivo>[:detalle]'.
// $payload_out devuelve el payload del mensaje (para bajar adjuntos sin
// re-descargar). $de_out / $asunto_out devuelven los headers ya extraidos
// del payload, para que el caller los loggee sin tener que volver a
// llamar a la API de Gmail.
function procesa_mensaje_factura($service, $msg, $tz, &$payload_out, &$de_out, &$asunto_out, &$datos_correo_out = null)
    {
    global $link;
    $datos_correo_out = null;

    // messages.get (format full) con espera y reintento ante "cuota excedida".
    $detalle = gmail_llamada_dsft($service, 'get', $msg->getId());
    $payload = $detalle->getPayload();
    $payload_out = $payload;
    $headers = $payload ? $payload->getHeaders() : array();

    $fecha_header = "";
    $de = ""; $para = ""; $cc = ""; $bcc = ""; $asunto = ""; $messageid = "";

    $numero_headers = count($headers);
    for($j=1; $j<=$numero_headers; $j++)
        {
        $h = $headers[$j-1];
        $nombre = strtolower($h->getName());
        if($nombre == 'date')            $fecha_header = $h->getValue();
        else if($nombre == 'from')       $de        = $h->getValue();
        else if($nombre == 'to')         $para      = $h->getValue();
        else if($nombre == 'cc')         $cc        = $h->getValue();
        else if($nombre == 'bcc')        $bcc       = $h->getValue();
        else if($nombre == 'subject')    $asunto    = $h->getValue();
        else if($nombre == 'message-id') $messageid = $h->getValue();
        }

    // Devolver De y Asunto al caller para que pueda loggear (sin nueva llamada API).
    $de_out     = $de;
    $asunto_out = $asunto;

    // 1) Dominio bloqueado -> descartar absoluto (gana sobre todo).
    if(remitente_dominio_bloqueado($de))
        return 'descartado:dominio_bloqueado';

    // 2) Recolectar adjuntos PDF/XLSX/XLS/ZIP y cuerpos (cuerpos se usan solo
    //    para guardar en BD, ya NO para filtrar). El ZIP cuenta como adjunto
    //    valido; las prohibidas de abajo se aplican a su nombre.
    $adjuntos = array();
    if($payload)
        {
        $filename_raiz = $payload->getFilename();
        if(!empty($filename_raiz))
            {
            $ext = strtolower(pathinfo($filename_raiz, PATHINFO_EXTENSION));
            if(in_array($ext, array('pdf', 'xlsx', 'xls', 'zip'), true))
                $adjuntos[] = $filename_raiz;
            }
        $adjuntos = array_merge($adjuntos, buscar_adjuntos_correo($payload->getParts()));
        }
    $cuerpo_texto       = extraer_cuerpo_mime_correo($payload, 'text/plain');
    $cuerpo_html        = extraer_cuerpo_mime_correo($payload, 'text/html');
    $nombres_adj_concat = implode(' ', $adjuntos);

    // 3) Sin adjuntos PDF/XLSX/XLS/ZIP validos -> descartar.
    if(empty($adjuntos))
        return 'descartado:sin_adjuntos';

    // 4) Prohibida en ASUNTO -> descartar (gana sobre factura).
    $palabra_prohibida = texto_es_prohibido_correo($asunto);
    if($palabra_prohibida != "")
        return 'descartado:prohibida_asunto:'.$palabra_prohibida;

    // 5) Prohibida en NOMBRES DE ADJUNTOS -> descartar (gana sobre factura).
    $palabra_prohibida = texto_es_prohibido_correo($nombres_adj_concat);
    if($palabra_prohibida != "")
        return 'descartado:prohibida_adjunto:'.$palabra_prohibida;

    // 6/7) El correo paso los filtros: tiene adjuntos validos y ninguna
    //      prohibida. Sea factura explicita (gatillo en asunto/adjunto) o
    //      no, se guarda. Las gatillo ya no influyen en la decision
    //      porque el descarte por prohibida ocurrio antes.

    // Verificar duplicado por IDCORREO.
    $idcorreo     = $msg->getId();
    $idcorreo_sql = mysqli_real_escape_string($link, $idcorreo);
    $sql_existe   = "SELECT CODIGO FROM correo_facturas_fincas WHERE IDCORREO = '".$idcorreo_sql."'";
    $resultado_existe = mysqli_query($link, $sql_existe);
    if($resultado_existe && mysqli_num_rows($resultado_existe) > 0)
        return 'saltado:duplicado';

    // FECHAHORA (America/Guayaquil): la fecha en que Gmail recibio el correo
    // (internalDate, milisegundos), que es la que usa la busqueda por dia
    // (#073). El header Date lo escribe el remitente y puede venir mal o en
    // otra zona: queda solo si falta internalDate. Solo para correos nuevos.
    $fechahora     = "";
    $fecha_interna = (string)$detalle->getInternalDate();
    if(preg_match('/^\d{10,}$/', $fecha_interna))
        {
        try
            {
            $fecha_obj = new DateTime('@'.substr($fecha_interna, 0, -3));
            $fecha_obj->setTimezone($tz);
            $fechahora = $fecha_obj->format('Y-m-d H:i:s');
            }
        catch(Throwable $e)
            {
            $fechahora = "";
            }
        }
    if($fechahora == "" && $fecha_header != "")
        {
        try
            {
            $fecha_obj = new DateTime($fecha_header);
            $fecha_obj->setTimezone($tz);
            $fechahora = $fecha_obj->format('Y-m-d H:i:s');
            }
        catch(Throwable $e)
            {
            $fechahora = "";
            } 
        }
    if($fechahora == "")
        $fechahora = date('Y-m-d H:i:s');
    
    // Paso los filtros y no existe: se devuelven sus datos (sin escapar) para
    // que el caller lo guarde JUNTO con sus adjuntos, en una transaccion,
    // recien cuando todos bajaron bien.
    $datos_correo_out = array(
        "IDCORREO"    => $idcorreo,
        "MESSAGEID"   => $messageid,
        "THREADID"    => (string)$detalle->getThreadId(),
        "FECHAHORA"   => $fechahora,
        "DE"          => $de,
        "PARA"        => $para,
        "CC"          => $cc,
        "BCC"         => $bcc,
        "ASUNTO"      => $asunto,
        "CUERPOTEXTO" => $cuerpo_texto,
        "CUERPOHTML"  => $cuerpo_html
        );
    return 'aprobado';
    }


// ----------------------------------------------------------------------------
// LLAMADAS A GMAIL CON ESPERA ANTE "CUOTA EXCEDIDA"
//
// Gmail limita la cuenta a 6.000 unidades por minuto (403 rateLimitExceeded).
// Las llamadas de la extraccion (messages.list, messages.get y
// attachments.get) pasan por gmail_llamada_dsft: ante 403 rateLimitExceeded /
// userRateLimitExceeded o 429 espera 5, 15 y 45 s (en total cubren el cambio
// de minuto) y repite LA MISMA llamada, sin reiniciar la corrida. Cualquier
// otro error se relanza tal cual (comportamiento de siempre).
// $gmail_estado_dsft (global) lleva los contadores de la corrida (llamadas y
// esperas), el ultimo paso (para el log del error) y el limite de tiempo.
// ----------------------------------------------------------------------------

// Reinicia el estado al empezar una corrida. $limite: microtime(true) maximo
// (0 = sin limite; el cron lo usa para no solaparse con la corrida siguiente).
// MAXIMO_ADJUNTO: tope en bytes de un adjunto (0 = sin control); lo fija la
// corrida con max_allowed_packet.
function gmail_estado_reinicia_dsft($ruta_progreso = "", $fh_log = null, $limite = 0)
    {
    global $gmail_estado_dsft;
    $gmail_estado_dsft = array(
        "LIST"          => 0,
        "GET"           => 0,
        "ATTACHMENT"    => 0,
        "ESPERAS"       => 0,
        "PASO"          => "",
        "CUOTA_AGOTADA" => false,
        "SIN_TIEMPO"    => false,
        "LIMITE"        => $limite,
        "RUTA_PROGRESO" => $ruta_progreso,
        "FH_LOG"        => $fh_log,
        "MAXIMO_ADJUNTO" => 0
        );
    }


// Hace la llamada $paso a Gmail: 'list' (messages.list con $parametro1 =
// parametros), 'get' (messages.get full de $parametro1 = id) o 'attachment'
// (attachments.get de $parametro1 = id del correo, $parametro2 = id del adjunto).
function gmail_llamada_dsft($service, $paso, $parametro1, $parametro2 = "")
    {
    global $gmail_estado_dsft;
    if(!is_array($gmail_estado_dsft))
        gmail_estado_reinicia_dsft();

    $esperas       = array(1 => 5, 15, 45);
    $total_esperas = count($esperas);
    $clave         = strtoupper($paso);
    for($intento=1; ; $intento++)
        {
        $gmail_estado_dsft["PASO"] = $paso;
        $gmail_estado_dsft[$clave]++;
        try
            {
            if($paso == "list")
                return $service->users_messages->listUsersMessages('me', $parametro1);
            if($paso == "get")
                return $service->users_messages->get('me', $parametro1, array('format' => 'full'));
            return $service->users_messages_attachments->get('me', $parametro1, $parametro2);
            }
        catch(Exception $e)
            {
            $codigo  = 0;
            $razon   = "";
            $mensaje = "";
            if(!error_gmail_dsft($e, $codigo, $razon, $mensaje))
                throw $e;

            if($intento > $total_esperas)
                {
                $gmail_estado_dsft["CUOTA_AGOTADA"] = true;
                throw $e;
                }
            // El cron no debe pasar su tiempo maximo: si la espera no entra en
            // el tiempo que le queda a la corrida, se corta aqui.
            $segundos = $esperas[$intento];
            if($gmail_estado_dsft["LIMITE"] > 0 && microtime(true) + $segundos > $gmail_estado_dsft["LIMITE"])
                {
                $gmail_estado_dsft["CUOTA_AGOTADA"] = true;
                $gmail_estado_dsft["SIN_TIEMPO"]    = true;
                throw $e;
                }

            $gmail_estado_dsft["ESPERAS"]++;
            if($gmail_estado_dsft["FH_LOG"])
                fwrite($gmail_estado_dsft["FH_LOG"], date("H:i:s")." - Cuota de Gmail excedida en ".$paso." (HTTP ".$codigo.($razon != "" ? ", ".$razon : "")."). Espera ".$segundos." s y repite la misma llamada (reintento ".$intento." de ".$total_esperas.")\n");
            _progreso_mensaje_dsft($gmail_estado_dsft["RUTA_PROGRESO"], "Esperando cuota de Gmail… (reintento ".$intento." de ".$total_esperas.", ".$segundos." s)");
            sleep($segundos);
            _progreso_mensaje_dsft($gmail_estado_dsft["RUTA_PROGRESO"], "");
            } 
        }
    }  
            
               
// Lee un error de la API de Gmail: codigo HTTP, reason y message (en una sola
// linea, sin el JSON completo que trae getMessage()). Retorna true si es
// "cuota excedida": 403 rateLimitExceeded / userRateLimitExceeded, o 429.
function error_gmail_dsft($e, &$codigo, &$razon, &$mensaje)
    {
    $codigo  = (int)$e->getCode();
    $razon   = "";
    $mensaje = "";

    $errores = method_exists($e, "getErrors") ? $e->getErrors() : null;
    if(is_array($errores) && count($errores) > 0 && is_array($errores[0]))
        {
        if(isset($errores[0]["reason"]))
            $razon = (string)$errores[0]["reason"];
        if(isset($errores[0]["message"]))
            $mensaje = (string)$errores[0]["message"];
        }

    // Respaldo: getMessage() trae el cuerpo JSON de la respuesta de Gmail.
    $json = json_decode((string)$e->getMessage(), true);
    if(is_array($json) && isset($json["error"]) && is_array($json["error"]))
        {
        if($mensaje == "" && isset($json["error"]["message"]))
            $mensaje = (string)$json["error"]["message"];
        if($razon == "" && isset($json["error"]["errors"][0]["reason"]))
            $razon = (string)$json["error"]["errors"][0]["reason"];
        if($razon == "" && isset($json["error"]["status"]))
            $razon = (string)$json["error"]["status"];
        }
    if($mensaje == "")
        $mensaje = (string)$e->getMessage();
    $mensaje = trim(preg_replace('/\s+/', ' ', $mensaje));
    if(strlen($mensaje) > 300)
        $mensaje = substr($mensaje, 0, 300)."...";

    if($codigo == 429)
        return true;
    return ($codigo == 403 && ($razon == "rateLimitExceeded" || $razon == "userRateLimitExceeded"));
    }


// Error de la corrida en una sola linea, para el log y la consola. Si viene
// de Gmail: paso (list / get / attachment), codigo HTTP, reason y message.
function describe_error_extraccion_dsft($e)
    {
    global $gmail_estado_dsft;
    $codigo  = 0;
    $razon   = "";
    $mensaje = "";
    error_gmail_dsft($e, $codigo, $razon, $mensaje);
    if(!method_exists($e, "getErrors"))
        return $mensaje;
    $paso = (is_array($gmail_estado_dsft) && $gmail_estado_dsft["PASO"] != "") ? $gmail_estado_dsft["PASO"] : "?";
    return "Gmail (".$paso."): HTTP ".$codigo.($razon != "" ? ", ".$razon : "").", ".$mensaje;
    }


// Linea del log con el total de llamadas a Gmail de la corrida (incluye los
// reintentos) y las esperas por cuota.
function gmail_llamadas_texto_dsft()
    {
    global $gmail_estado_dsft;
    if(!is_array($gmail_estado_dsft))
        gmail_estado_reinicia_dsft();
    return "Llamadas a Gmail: list ".$gmail_estado_dsft["LIST"].", get ".$gmail_estado_dsft["GET"].", attachments ".$gmail_estado_dsft["ATTACHMENT"]." (incluye reintentos). Esperas por cuota: ".$gmail_estado_dsft["ESPERAS"];
    }


// Resumen de la corrida para el log: revisados, ya existian, guardados,
// descartados, adjuntos y, si hubo, correos que no se pudieron guardar (se
// reintentan en la proxima corrida).
function _resumen_extraccion_dsft($revisados, $existentes, $guardados, $descartados, $adjuntos, $no_guardados = 0)
    {
    $resumen = "Revisados: ".$revisados.", ya existian: ".$existentes.", guardados: ".$guardados.", descartados: ".$descartados.", adjuntos: ".$adjuntos;
    if($no_guardados > 0)
        $resumen .= ", NO guardados (se reintentan): ".$no_guardados;
    return $resumen;
    }


// IDs (de un messages.list) que ya estan en correo_facturas_fincas, con UNA
// sola consulta IN. Retorna array IDCORREO => true, o false si la consulta
// fallo (en ese caso se revisan todos con Gmail, como antes).
function correos_ya_guardados_dsft($ids_correo)
    {
    global $link;
    $ya_guardados = array();
    $total_ids    = count($ids_correo);
    if($total_ids == 0)
        return $ya_guardados;

    $lista_sql = array();
    for($i=1; $i<=$total_ids; $i++)
        $lista_sql[] = "'".mysqli_real_escape_string($link, (string)$ids_correo[$i-1])."'";

    // Errores como valor de retorno solo para esta consulta (estilo v3); se
    // restaura el modo anterior para no cambiar el resto de la extraccion.
    $driver_mysqli = new mysqli_driver();
    $modo_reporte  = $driver_mysqli->report_mode;
    mysqli_report(MYSQLI_REPORT_OFF);
    $sql = "SELECT
        IDCORREO AS IDCORREO
        FROM correo_facturas_fincas
        WHERE IDCORREO IN (".implode(",", $lista_sql).")";
    $resultado = mysqli_query($link, $sql);
    mysqli_report($modo_reporte);
    if(!$resultado)
        return false;

    $numero_filas = mysqli_num_rows($resultado);
    for($i=1; $i<=$numero_filas; $i++)
        {
        $fila = mysqli_fetch_assoc($resultado);
        $ya_guardados[(string)$fila["IDCORREO"]] = true;
        }
    return $ya_guardados;
    }


// Agrega (o quita, con "") un mensaje en el archivo de progreso sin tocar los
// contadores. La consola lo muestra mientras la extraccion espera la cuota.
function _progreso_mensaje_dsft($ruta, $mensaje)
    {
    if($ruta == "")
        return;
    $datos = json_decode((string)@file_get_contents($ruta), true);
    if(!is_array($datos))
        return;
    if($mensaje == "")
        unset($datos["mensaje"]);
    else
        $datos["mensaje"] = $mensaje;
    @file_put_contents($ruta, json_encode($datos));
    }


// Helper para escribir el archivo de progreso (consumido por el endpoint
// 'progreso_extraccion' que el frontend polea cada 2 segundos).
function _escribir_progreso_extraccion($ruta, $estado, $procesados, $guardados, $saltados, $dia_actual, $total_dias, $extra = array())
    {
    $data = array(
        "estado"     => $estado,
        "procesados" => $procesados, 
        "guardados"  => $guardados,
        "saltados"   => $saltados,
        "dia_actual" => $dia_actual, 
        "total_dias" => $total_dias
        );
    if(!empty($extra))
        $data = array_merge($data, $extra); 
    file_put_contents($ruta, json_encode($data));
    }


// Extrae correos de facturas desde Gmail en un rango (Y-m-d), recorriendo dia por dia,
// y los guarda en correo_facturas_fincas sin reprocesar los ya existentes.
// Despues de cada messages.list se consulta (UNA consulta IN) cuales ya estan
// guardados: a Gmail solo se le pide el detalle y los adjuntos de los nuevos.
// $segundos_maximos: tiempo maximo de la corrida (el cron lo usa para no pasar
// su lock de 50 minutos); 0 = sin limite. $termino_bien queda en true solo si
// la corrida llego al final sin errores (el cron guarda entonces la fecha de
// la ultima corrida buena).
// Rango de una extraccion (EXTRAER manual y cron), validado en el servidor con
// los mismos mensajes que la consola (#073): fechas reales aaaa-mm-dd, desde no
// posterior a hasta y como mucho 31 dias. Devuelve "OK" o el mensaje.
function valida_rango_extraccion_dsft($fecha_desde, $fecha_hasta)
    {
    $fecha_desde = (string)$fecha_desde;
    $fecha_hasta = (string)$fecha_hasta;
    if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha_desde, $partes_desde) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha_hasta, $partes_hasta))
        return "Por favor seleccione un rango de fechas válido";
    if(!checkdate((int)$partes_desde[2], (int)$partes_desde[3], (int)$partes_desde[1]) || !checkdate((int)$partes_hasta[2], (int)$partes_hasta[3], (int)$partes_hasta[1]))
        return "Por favor seleccione un rango de fechas válido";
    if($fecha_desde > $fecha_hasta)
        return "La fecha desde no puede ser posterior a la fecha hasta";
    $desde = new DateTime($fecha_desde." 00:00:00", new DateTimeZone("UTC"));
    $hasta = new DateTime($fecha_hasta." 00:00:00", new DateTimeZone("UTC"));
    if((int)$desde->diff($hasta)->days + 1 > 31)
        return "El rango para extraer no puede superar 31 días";
    return "OK";
    }

// Borra de /tmp los logs de extraccion de mas de 15 dias (#073): los de
// extraer_correos_facturas (extraccion_correos_aaaammdd_hhmmss.log) y los del
// cron (cron_correos_aaaammdd.log). Nada mas: ni los del proceso de IA ni
// otros archivos. Devuelve cuantos borro.
function limpiar_logs_extraccion_dsft()
    {
    $limite   = time() - 15 * 86400;
    $patrones = array(
        1 => array("GLOB" => "/tmp/extraccion_correos_*.log", "NOMBRE" => '/^extraccion_correos_\d{8}_\d{6}\.log$/'),
        2 => array("GLOB" => "/tmp/cron_correos_*.log",       "NOMBRE" => '/^cron_correos_\d{8}\.log$/')
        );
    $borrados = 0;
    for($p=1; $p<=2; $p++)
        {
        $archivos = glob($patrones[$p]["GLOB"]);
        if(!is_array($archivos))
            continue;
        $total_archivos = count($archivos);
        for($i=1; $i<=$total_archivos; $i++)
            {
            $ruta = $archivos[$i-1];
            if(!preg_match($patrones[$p]["NOMBRE"], basename($ruta)) || is_link($ruta) || !is_file($ruta))
                continue;
            $modificado = @filemtime($ruta);
            if($modificado !== false && $modificado < $limite && @unlink($ruta))
                $borrados++;
            }
        }
    return $borrados;
    }

// Extraccion de correos (EXTRAER manual de la consola y cron). Antes de nada
// valida el rango y toma un bloqueo GET_LOCK('dsft_extraccion_correos') en la
// conexion $link, que queda abierta toda la corrida (#073): reemplaza el lock
// de archivo de 50 minutos del cron, y tambien evita que el EXTRAER manual y
// el cron corran a la vez y dupliquen correos. Si el bloqueo esta tomado no se
// toca el archivo de progreso (es de la corrida en curso): $ocupada queda en
// true y devuelve "Hay una extraccion en curso". MySQL suelta el bloqueo si la
// conexion se corta; igual se libera siempre al terminar (finally).
function extraer_correos_facturas($fecha_desde, $fecha_hasta, $segundos_maximos = 0, &$termino_bien = null, &$ocupada = null)
    {
    global $link;
    $termino_bien = false;
    $ocupada      = false;

    $mensaje_rango = valida_rango_extraccion_dsft($fecha_desde, $fecha_hasta);
    if($mensaje_rango != "OK")
        return $mensaje_rango;

    $driver_mysqli = new mysqli_driver();
    $modo_reporte  = $driver_mysqli->report_mode;
    mysqli_report(MYSQLI_REPORT_OFF);
    $resultado_bloqueo = mysqli_query($link, "SELECT GET_LOCK('dsft_extraccion_correos', 0) AS BLOQUEO");
    $fila_bloqueo      = ($resultado_bloqueo) ? mysqli_fetch_assoc($resultado_bloqueo) : null;
    mysqli_report($modo_reporte);
    if(!$fila_bloqueo || $fila_bloqueo["BLOQUEO"] === null)
        return "ERROR: No se pudo verificar si hay otra extracción en curso";
    if((int)$fila_bloqueo["BLOQUEO"] != 1)
        {
        $ocupada = true;
        return "Hay una extracción en curso. Espere a que termine y vuelva a intentar.";
        }

    try
        {
        $resultado = _extraer_correos_facturas_corrida($fecha_desde, $fecha_hasta, $segundos_maximos, $termino_bien);
        }
    finally
        {
        $modo_reporte = $driver_mysqli->report_mode;
        mysqli_report(MYSQLI_REPORT_OFF);
        mysqli_query($link, "SELECT RELEASE_LOCK('dsft_extraccion_correos')");
        mysqli_report($modo_reporte);
        }
    return $resultado;
    }

// La corrida en si (la llama extraer_correos_facturas con el bloqueo tomado y
// el rango ya validado).
function _extraer_correos_facturas_corrida($fecha_desde, $fecha_hasta, $segundos_maximos = 0, &$termino_bien = null)
    {
    global $link;
    global $gmail_estado_dsft;
    $tiempo_inicio    = microtime(true);
    $termino_bien     = false;
    $segundos_maximos = (int)$segundos_maximos;

    // Ruta fija conocida por el frontend (polling) y por este script.
    $ruta_progreso     = "/home/u154-6g3keph3vtcn/www/dienersoft.com/public_html/carpeta/divasoft1/Develop2026/tmp_progreso_extraccion.json";
    $procesados_total  = 0;
    $total_guardados   = 0;
    $total_saltados    = 0;
    $total_descartados = 0;
    $total_adjuntos    = 0;
    $total_no_guardados = 0;   // aprobados que no se guardaron (se reintentan)
    $numero_dias       = 0;

    // Estado inicial. total_dias todavia 0 (se actualizara apenas se calcule).
    _escribir_progreso_extraccion($ruta_progreso, "en_curso", 0, 0, 0, "", 0);

    require_once __DIR__ . '/vendor/autoload.php';

    $ruta_client_secret = '/home/u154-6g3keph3vtcn/credenciales_correos/client_secret.json';
    $ruta_token         = '/home/u154-6g3keph3vtcn/credenciales_correos/token.json';

    // Log de la extraccion (un archivo nuevo por corrida).
    $ruta_log = "/tmp/extraccion_correos_".date("Ymd_His").".log";
    $fh_log   = fopen($ruta_log, "w");

    if($fh_log)
        fwrite($fh_log, date("H:i:s")." - Extraccion iniciada. Rango: ".$fecha_desde." a ".$fecha_hasta.($segundos_maximos > 0 ? ". Tiempo maximo: ".round($segundos_maximos / 60)." min" : "")."\n");

    // Contadores de llamadas a Gmail y esperas por cuota de esta corrida.
    gmail_estado_reinicia_dsft($ruta_progreso, $fh_log, ($segundos_maximos > 0) ? $tiempo_inicio + $segundos_maximos : 0);

    // Logs de extraccion de mas de 15 dias (#073).
    $logs_borrados = limpiar_logs_extraccion_dsft();
    if($fh_log && $logs_borrados > 0)
        fwrite($fh_log, date("H:i:s")." - Logs de extracción de más de 15 días borrados: ".$logs_borrados."\n");

    // Sin ZipArchive los ZIP no se pueden abrir: esos correos no se guardan y
    // se reintentan (#073). Se avisa al empezar.
    if(!class_exists('ZipArchive') && $fh_log)
        fwrite($fh_log, date("H:i:s")." - AVISO: ZipArchive no está disponible en este PHP: los correos con ZIP no se guardan y se reintentan en la próxima corrida\n");

    // Tope de un adjunto: max_allowed_packet de MySQL menos 1 MB de margen
    // (#073). Un adjunto mas grande corta la conexion ("server has gone away")
    // al guardarlo: se anota como error permanente y el correo se guarda sin el.
    $driver_paquete = new mysqli_driver();
    $modo_paquete   = $driver_paquete->report_mode;
    mysqli_report(MYSQLI_REPORT_OFF);
    $resultado_paquete = mysqli_query($link, "SELECT @@max_allowed_packet AS MAXIMO");
    mysqli_report($modo_paquete);
    $maximo_paquete = 0;
    if($resultado_paquete && mysqli_num_rows($resultado_paquete) > 0)
        {
        $fila_paquete   = mysqli_fetch_assoc($resultado_paquete);
        $maximo_paquete = (int)$fila_paquete["MAXIMO"];
        }
    if($maximo_paquete > 2 * 1024 * 1024)
        $gmail_estado_dsft["MAXIMO_ADJUNTO"] = $maximo_paquete - 1024 * 1024;
    else if($fh_log)
        fwrite($fh_log, date("H:i:s")." - AVISO: no se pudo leer max_allowed_packet; no se controla el tamaño de los adjuntos\n");

    try
        {
        $client = new Google\Client();
        $client->setAuthConfig($ruta_client_secret);
        $client->addScope(Google\Service\Gmail::GMAIL_READONLY);
        $client->setAccessType('offline');
        // Timeouts en las llamadas a Gmail (#073): sin ellos una conexion
        // colgada dejaba la corrida esperando para siempre (con el bloqueo
        // tomado). Mismas opciones que el cliente por defecto (base_uri y
        // http_errors false) mas los tiempos.
        $client->setHttpClient(new \GuzzleHttp\Client(array(
            'base_uri'        => $client->getConfig('base_path'),
            'http_errors'     => false,
            'connect_timeout' => 30,
            'timeout'         => 180
            )));

        if(!file_exists($ruta_token))
            {
            if($fh_log) fwrite($fh_log, date("H:i:s")." - ERROR API: No existe token.json\n");
            if($fh_log) fclose($fh_log);
            _escribir_progreso_extraccion($ruta_progreso, "error", 0, 0, 0, "", 0, array("mensaje" => "No existe token.json"));
            return "ERROR: No existe token.json. Autorice primero con oauth_callback.php. Log: ".$ruta_log;
            }
        $token = json_decode(file_get_contents($ruta_token), true);
        $client->setAccessToken($token);

        if($client->isAccessTokenExpired())
            {
            $refresh_token = $client->getRefreshToken();
            if(empty($refresh_token))
                {
                if($fh_log) fwrite($fh_log, date("H:i:s")." - ERROR API: Token expirado sin refresh token\n");
                if($fh_log) fclose($fh_log);
                _escribir_progreso_extraccion($ruta_progreso, "error", 0, 0, 0, "", 0, array("mensaje" => "Token expirado sin refresh token"));
                return "ERROR: Token expirado y sin refresh token. Re-autorice con oauth_callback.php. Log: ".$ruta_log;
                }
            $nuevo_token = $client->fetchAccessTokenWithRefreshToken($refresh_token);
            if(isset($nuevo_token['error']))
                {
                if($fh_log) fwrite($fh_log, date("H:i:s")." - ERROR API: No se pudo refrescar el token: ".$nuevo_token['error']."\n");
                if($fh_log) fclose($fh_log);
                _escribir_progreso_extraccion($ruta_progreso, "error", 0, 0, 0, "", 0, array("mensaje" => "No se pudo refrescar el token: ".$nuevo_token['error']));
                return "ERROR: No se pudo refrescar el token: ".$nuevo_token['error'].". Log: ".$ruta_log;
                }
            if(!isset($nuevo_token['refresh_token']) && !empty($refresh_token))
                $nuevo_token['refresh_token'] = $refresh_token;
            file_put_contents($ruta_token, json_encode($nuevo_token));
            if($fh_log) fwrite($fh_log, date("H:i:s")." - Token refrescado y persistido\n");
            }
         
        $service = new Google\Service\Gmail($client);
        $tz = new DateTimeZone('America/Guayaquil');
     
        // Los totales ya estan inicializados a 0 al inicio de la funcion (para
        // que esten disponibles en el catch).
        $corte_por_tiempo = false;

        // Recorrer el rango dia por dia.
        $primer_dia  = new DateTime($fecha_desde . ' 00:00:00', $tz);
        $ultimo_dia  = new DateTime($fecha_hasta . ' 00:00:00', $tz);
        $numero_dias = (int)$primer_dia->diff($ultimo_dia)->days + 1;

        // Re-escribir progreso ahora que conocemos total_dias.
        _escribir_progreso_extraccion($ruta_progreso, "en_curso", 0, 0, 0, "", $numero_dias);

        $dia = clone $primer_dia;
        for($d=1; $d<=$numero_dias; $d++)
            {
            $fecha_dia_str = $dia->format('Y-m-d');
            if($fh_log) fwrite($fh_log, date("H:i:s")." - Procesando dia: ".$fecha_dia_str."\n");

            $guardados_dia  = 0;
            $procesados_dia = 0;
            $existentes_dia = 0;

            // Rango del dia: desde las 00:00:00 hasta el inicio del dia
            // siguiente (before: no incluye ese instante). Antes iba hasta las
            // 23:59:59 y se perdian los correos del ultimo segundo (#073).
            $inicio_dia = new DateTime($fecha_dia_str . ' 00:00:00', $tz);
            $fin_dia    = clone $inicio_dia;
            $fin_dia->modify('+1 day');
            $ts_inicio  = $inicio_dia->getTimestamp();
            $ts_fin     = $fin_dia->getTimestamp();

            // Excluir dominios bloqueados ya desde el query Gmail (defensa en
            // capas: PHP tambien los chequea con remitente_dominio_bloqueado).
            $query = 'in:anywhere -from:*@ifc.net.co -from:*@saftec.com.ec -from:*@directcargo.ec -from:compras2@divaflor.com has:attachment after:' . $ts_inicio . ' before:' . $ts_fin;

            // Paginacion dentro del dia (red de seguridad si hay > 100).
            $page_token = "";
            for($pagina=1; ; $pagina++)
                {
                // Tiempo maximo de la corrida (cron): cortar limpio antes de pasarlo.
                if($segundos_maximos > 0 && microtime(true) - $tiempo_inicio > $segundos_maximos)
                    {
                    $corte_por_tiempo = true;
                    break 2;
                    }

                $params = array('q' => $query, 'maxResults' => 100);
                if($page_token != "")
                    $params['pageToken'] = $page_token;

                $lista    = gmail_llamada_dsft($service, 'list', $params);
                $mensajes = $lista->getMessages();

                if(!empty($mensajes))
                    {
                    $numero_mensajes = count($mensajes);

                    // Cuales ya estan guardados: UNA consulta IN por pagina. Si
                    // falla, se revisan todos con Gmail como antes
                    // (procesa_mensaje_factura igual detecta los duplicados).
                    $ids_pagina = array();
                    for($i=1; $i<=$numero_mensajes; $i++)
                        $ids_pagina[] = $mensajes[$i-1]->getId();
                    $ya_guardados = correos_ya_guardados_dsft($ids_pagina);
                    if($ya_guardados === false)
                        {
                        if($fh_log) fwrite($fh_log, date("H:i:s")." - AVISO: no se pudo consultar cuales ya existen; se revisan todos con Gmail\n");
                        $ya_guardados = array();
                        }
                    if($fh_log) fwrite($fh_log, date("H:i:s")." - Pagina ".$pagina.": ".$numero_mensajes." correos, ".count($ya_guardados)." ya existian (no se piden a Gmail)\n");

                    for($i=1; $i<=$numero_mensajes; $i++)
                        {
                        if($segundos_maximos > 0 && microtime(true) - $tiempo_inicio > $segundos_maximos)
                            {
                            $corte_por_tiempo = true;
                            break 3;
                            }

                        $msg_actual   = $mensajes[$i-1];
                        $idcorreo_log = $msg_actual->getId();
                        $procesados_dia++;

                        if(isset($ya_guardados[$idcorreo_log]))
                            {
                            // Ya guardado: no se pide a Gmail. Cuenta como el
                            // 'saltado:duplicado' de siempre.
                            $total_saltados++;
                            $existentes_dia++;
                            }
                        else
                            {
                            // Una sola llamada a la API (format:full) dentro de
                            // procesa_mensaje_factura. De y Asunto vienen de ahi
                            // por referencia, listos para loggear despues del veredicto.
                            $payload_msg  = null;
                            $de_msg       = "";
                            $asunto_msg   = "";
                            $datos_correo = null;
                            $estado_msg   = procesa_mensaje_factura($service, $msg_actual, $tz, $payload_msg, $de_msg, $asunto_msg, $datos_correo);

                            if($fh_log)
                                fwrite($fh_log, date("H:i:s")." - Correo ID=".$idcorreo_log.", De=".$de_msg.", Asunto=".$asunto_msg."\n");

                            if($estado_msg == 'aprobado')
                                {
                                // 1) Bajar a memoria todos sus adjuntos. 2) Solo si
                                // todo bajo bien, guardar correo + adjuntos juntos
                                // (transaccion): nunca un correo sin su PDF.
                                $fallo_pasajero = null;
                                $archivos_msg   = descarga_adjuntos_correo_dsft($service, $idcorreo_log, $payload_msg, $fh_log, $fallo_pasajero);
                                if($fallo_pasajero !== null)
                                    {
                                    $total_no_guardados++;
                                    if($fh_log)
                                        {
                                        if(!empty($fallo_pasajero["LOCAL"]))
                                            fwrite($fh_log, date("H:i:s")." - Correo ".$idcorreo_log." NO guardado: no se pudo abrir el ZIP ".$fallo_pasajero["ARCHIVO"]." por una falla local (".$fallo_pasajero["MOTIVO"]."). Se reintentará en la próxima corrida.\n");
                                        else
                                            fwrite($fh_log, date("H:i:s")." - Correo ".$idcorreo_log." NO guardado: falló la descarga de ".$fallo_pasajero["ARCHIVO"]." (".$fallo_pasajero["MOTIVO"]."). Se reintentará en la próxima corrida.\n");
                                        }
                                    // Regla de siempre de la corrida: tiempo maximo
                                    // -> corte limpio; cuota agotada, 5xx o red ->
                                    // termina con el error (no es corrida buena).
                                    // Una falla local al abrir un ZIP (#073) no
                                    // corta: ese correo queda sin guardar (se
                                    // reintenta) y se sigue con los demas.
                                    if($fallo_pasajero["TIEMPO"])
                                        {
                                        $corte_por_tiempo = true;
                                        break 3;
                                        }
                                    if(empty($fallo_pasajero["LOCAL"]))
                                        throw $fallo_pasajero["EXCEPCION"];
                                    }
                                else
                                    {
                                    $error_base = "";
                                    $adj_n      = guarda_correo_con_adjuntos_dsft($datos_correo, $archivos_msg, $fh_log, $error_base);
                                    unset($archivos_msg);
                                    if($adj_n < 0)
                                        {
                                        // Error de base: rollback, no queda nada a medias.
                                        $total_no_guardados++;
                                        if($fh_log)
                                            fwrite($fh_log, date("H:i:s")." - Correo ".$idcorreo_log." NO guardado: error de base al guardar (".$error_base."); se deshizo todo. Se reintentará en la próxima corrida.\n");
                                        }
                                    else
                                        {
                                        $total_guardados++;
                                        $guardados_dia++;
                                        $total_adjuntos += $adj_n;
                                        if($fh_log) fwrite($fh_log, date("H:i:s")." -> guardado (adjuntos: ".$adj_n.")\n");
                                        }
                                    }
                                }
                            else if(strpos($estado_msg, 'saltado') === 0)
                                {
                                $total_saltados++;
                                $existentes_dia++;
                                if($fh_log) fwrite($fh_log, date("H:i:s")." -> ".$estado_msg."\n");
                                }
                            else  // descartado:...
                                {
                                $total_descartados++;
                                if($fh_log) fwrite($fh_log, date("H:i:s")." -> ".$estado_msg."\n");
                                }
                            }

                        // Actualizar el archivo de progreso despues de cada correo.
                        $procesados_total++;
                        _escribir_progreso_extraccion($ruta_progreso, "en_curso", $procesados_total, $total_guardados, $total_saltados, $fecha_dia_str, $numero_dias);
                        }
                    }

                $page_token = $lista->getNextPageToken();
                if(empty($page_token))
                    break;
                }

            if($fh_log) fwrite($fh_log, date("H:i:s")." - Dia ".$fecha_dia_str." completado. Correos: ".$procesados_dia.", ya existian: ".$existentes_dia.", Guardados: ".$guardados_dia."\n");

            $dia->modify('+1 day');
            }

        $tiempo_total     = round(microtime(true) - $tiempo_inicio, 2);
        $total_procesados = $total_guardados + $total_saltados;
        $resumen          = _resumen_extraccion_dsft($procesados_total, $total_saltados, $total_guardados, $total_descartados, $total_adjuntos, $total_no_guardados);

        // Corte por tiempo maximo (cron): termina limpio con lo ya guardado y
        // NO cuenta como corrida buena.
        if($corte_por_tiempo)
            {
            $descripcion = "Se alcanzo el tiempo maximo de la corrida (".round($segundos_maximos / 60)." min); se corta para no solaparse con la corrida siguiente del cron";
            if($fh_log)
                {
                fwrite($fh_log, date("H:i:s")." - CORTE: ".$descripcion."\n");
                fwrite($fh_log, date("H:i:s")." - Corrida incompleta. ".$resumen.". Tiempo: ".$tiempo_total."s\n");
                fwrite($fh_log, date("H:i:s")." - ".gmail_llamadas_texto_dsft()."\n");
                fclose($fh_log);
                }
            _escribir_progreso_extraccion($ruta_progreso, "error", $procesados_total, $total_guardados, $total_saltados, "", $numero_dias, array("mensaje" => $descripcion));
            return "ERROR: ".$descripcion.". Se guardaron ".$total_guardados." correos nuevos antes del corte. Log: ".$ruta_log;
            }

        if($fh_log)
            {
            fwrite($fh_log, date("H:i:s")." - Extraccion finalizada. ".$resumen.". Tiempo: ".$tiempo_total."s\n");
            fwrite($fh_log, date("H:i:s")." - ".gmail_llamadas_texto_dsft()."\n");
            fwrite($fh_log, date("H:i:s")." - Log guardado en: ".$ruta_log."\n");
            fclose($fh_log);
            }

        // Estado final OK. El frontend detecta esto y detiene el polling.
        _escribir_progreso_extraccion($ruta_progreso, "finalizado", $total_procesados, $total_guardados, $total_saltados, "", $numero_dias);

        // Si algun correo no se pudo guardar por un error de base (rollback, nada
        // a medias) o por un ZIP que no se pudo abrir en este servidor (#073),
        // la corrida no cuenta como buena: el cron no corre la ventana y la
        // proxima corrida lo reintenta.
        $termino_bien       = ($total_no_guardados == 0);
        $aviso_no_guardados = ($total_no_guardados > 0) ? " ATENCION: ".$total_no_guardados." correos no se pudieron guardar (error de base o ZIP que no se pudo abrir en este servidor; no quedo nada a medias); se reintentaran en la proxima corrida." : "";
        return "Se procesaron ".$total_procesados." correos, se guardaron ".$total_guardados." nuevos, se saltaron ".$total_saltados." ya existentes. Adjuntos guardados: ".$total_adjuntos.". Tiempo: ".$tiempo_total." segundos.".$aviso_no_guardados." Log: ".$ruta_log;
        }
    catch(Throwable $e)
        {
        // Error en una sola linea (paso, HTTP, reason y message de Gmail), no
        // el JSON completo. La corrida termina limpio con lo ya guardado.
        $descripcion = describe_error_extraccion_dsft($e);
        if(is_array($gmail_estado_dsft) && $gmail_estado_dsft["CUOTA_AGOTADA"])
            {
            if($gmail_estado_dsft["SIN_TIEMPO"])
                $descripcion = "Cuota de Gmail excedida y no queda tiempo para esperar dentro del tiempo maximo de la corrida. ".$descripcion;
            else
                $descripcion = "Cuota de Gmail agotada despues de 3 reintentos. ".$descripcion;
            }
        if($fh_log)
            {
            fwrite($fh_log, date("H:i:s")." - ERROR API: ".$descripcion."\n");
            fwrite($fh_log, date("H:i:s")." - Corrida incompleta. "._resumen_extraccion_dsft($procesados_total, $total_saltados, $total_guardados, $total_descartados, $total_adjuntos, $total_no_guardados)."\n");
            fwrite($fh_log, date("H:i:s")." - ".gmail_llamadas_texto_dsft()."\n");
            fclose($fh_log);
            }
        // Estado error. El frontend detecta esto y detiene el polling.
        _escribir_progreso_extraccion($ruta_progreso, "error", $procesados_total, $total_guardados, $total_saltados, "", $numero_dias, array("mensaje" => $descripcion));
        return "ERROR: ".$descripcion.". Log: ".$ruta_log;
        }
    }

 
// ============================================================================
// Procesar factura desde la web (invoca procesa_factura_final_cli_haiku.php
// por CLI con exec). Llamado desde el icono "Procesar factura con IA" en el
// grid de correos. Retorna texto plano con el resultado para el messageBox.
// ============================================================================
function procesar_factura_web($codigo_adjunto)
    {
    global $link;
    $codigo_adjunto = (int)$codigo_adjunto;
    if($codigo_adjunto <= 0)
        return "Error: codigo de adjunto invalido";

    // Verificar que el adjunto existe.
    $sql_check = "SELECT CODIGO, NOMBREARCHIVO FROM archivo_correo WHERE CODIGO = ".$codigo_adjunto;
    $res_check = mysqli_query($link, $sql_check);
    if(!$res_check || mysqli_num_rows($res_check) == 0)
        return "Error: adjunto no encontrado (codigo ".$codigo_adjunto.")";
    $fila = mysqli_fetch_assoc($res_check);

    // Rutas fijas conocidas.
    $ruta_script   = "/home/u154-6g3keph3vtcn/www/dienersoft.com/public_html/carpeta/divasoft1/Develop2026/procesa_factura_final_cli_haiku.php";
    $ruta_progreso = "/home/u154-6g3keph3vtcn/www/dienersoft.com/public_html/carpeta/divasoft1/Develop2026/tmp_progreso_factura.json";
    $ruta_output   = "/home/u154-6g3keph3vtcn/www/dienersoft.com/public_html/carpeta/divasoft1/Develop2026/tmp_factura_output_".$codigo_adjunto.".txt";

    // Escribir progreso inicial (consumido por el endpoint progreso_factura).
    file_put_contents($ruta_progreso, json_encode(array(
        "estado"  => "en_curso",
        "mensaje" => "Iniciando procesamiento de ".$fila["NOMBREARCHIVO"]."..."
        )));

    // Lanzar el script CLI en SEGUNDO PLANO (no bloqueante).
    // El endpoint progreso_factura detecta el final leyendo $ruta_output (busca
    // "=== FIN ===" o "Fatal error"). El script CLI tambien escribe su propio
    // log detallado en /tmp/final_log_*.txt para diagnostico.
    $comando = "nohup php ".$ruta_script." ".$codigo_adjunto." > ".$ruta_output." 2>&1 &";
    exec($comando);

    return "Procesamiento iniciado para ".$fila["NOMBREARCHIVO"].". El proceso corre en segundo plano.";
    } 

  
// Extrae solo el/los email(s) de un campo De/Para (quita nombres, comillas y < >).
function limpia_email($texto)
    {
    $texto = (string)$texto;
    if(trim($texto) == "")
        return "";
    $partes = explode(',', $texto);
    $emails = array();
    $total = count($partes);
    for($i=1; $i<=$total; $i++)
        {
        $parte = trim($partes[$i-1]);
        if($parte == "")
            continue;
        if(preg_match('/<([^>]+)>/', $parte, $m))
            $emails[] = trim($m[1]);
        else if(preg_match('/[^\s<>,"\']+@[^\s<>,"\']+/', $parte, $m))
            $emails[] = $m[0];
        }
    return implode(', ', $emails);
    }


// Devuelve el indicador (triangulo) de ordenamiento para una columna.
function indicador_orden($campo, $orden_valido, $direccion_valida)
    {
    if($orden_valido != $campo)
        return "";
    return ($direccion_valida == "ASC") ? " &#9650;" : " &#9660;";
    }


// Asigna una factura procesada a un consolidado: factura_finca.CODIGOCONSOLIDADO = $codigo_consolidado.
function asignar_factura_consolidado_dsft($codigo_factura, $codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_factura     = (int)$codigo_factura;
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_factura <= 0 || $codigo_consolidado <= 0)
        return "Codigos invalidos";

    // #083: lo transmitido al balance no se cambia.
    $bloqueo = bloqueo_balance_dsft("FACTURAFINCA", $codigo_factura);
    if($bloqueo != "")
        return $bloqueo;
    $sql = "UPDATE factura_finca SET CODIGOCONSOLIDADO = ".$codigo_consolidado."
        WHERE CODIGO = ".$codigo_factura;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);

    // La factura cambia de consolidado: las guias que tenian sus cajas eran del
    // consolidado anterior y ya no le pertenecen.
    limpiar_guias_factura_dsft($codigo_factura);
    return "OK";
    }

// Quita la asignacion de consolidado de una factura: factura_finca.CODIGOCONSOLIDADO = NULL.
function desasignar_factura_consolidado_dsft($codigo_factura)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_factura = (int)$codigo_factura;
    if($codigo_factura <= 0)
        return "Codigo invalido";

    // #083: lo transmitido al balance no se cambia.
    $bloqueo = bloqueo_balance_dsft("FACTURAFINCA", $codigo_factura);
    if($bloqueo != "")
        return $bloqueo;
    $sql = "UPDATE factura_finca SET CODIGOCONSOLIDADO = NULL
        WHERE CODIGO = ".$codigo_factura;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);

    // Las guias eran del consolidado del que se acaba de sacar la factura.
    limpiar_guias_factura_dsft($codigo_factura);
    return "OK";
    }


// Lista los correos de correo_facturas_fincas de los ultimos 5 dias (HTML de la tabla).
// Debajo de cada correo agrega una fila por cada adjunto guardado en archivo_correo.
// ----------------------------------------------------------------------------
// RANGO POR DEFECTO DE LA CONSOLA DE CORREOS
//
// Unica fuente del rango que se ve al abrir la consola: el calendario lo pide
// por AJAX para mostrarlo, y lista_correos_facturas lo usa cuando no recibe
// fechas. Asi el calendario y el listado coinciden siempre.
// "Hoy" es la fecha de Ecuador calculada en PHP, NO CURDATE()/NOW() de MySQL:
// la base corre en UTC y desde las 19:00 de Ecuador ya estaria en el dia
// siguiente. La zona se aplica solo a este calculo (DateTimeZone), igual que
// procesa_mensaje_factura al guardar FECHAHORA; no se cambia la zona de PHP
// ni la de la conexion MySQL. HASTA es tambien el "hoy" que usa
// opciones_consolidado_filtro_dsft para las fechas futuras.
// ----------------------------------------------------------------------------
function rango_correos_por_defecto_dsft()
    {
    $zona_ecuador = new DateTimeZone("America/Guayaquil");
    $fecha_hoy    = new DateTime("now", $zona_ecuador);
    // clone: el mismo instante para las dos fechas (sin riesgo de que la
    // medianoche caiga entre dos lecturas del reloj).
    $fecha_desde  = clone $fecha_hoy;
    $fecha_desde->modify("-5 days");

    $rango = array(
        "DESDE" => $fecha_desde->format("Y-m-d"),
        "HASTA" => $fecha_hoy->format("Y-m-d")
        );
    return $rango;
    }

// Lo mismo, como texto "desde|hasta" para el AJAX del calendario.
function texto_rango_correos_por_defecto_dsft()
    {
    $rango = rango_correos_por_defecto_dsft();
    return $rango["DESDE"]."|".$rango["HASTA"];
    }

// <option> del selector de consolidado de la consola de correos. Entran:
//   - los que tienen FECHACONSOLIDADO dentro del rango del calendario,
//   - los de fecha FUTURA (las facturas de hoy suelen ir a consolidados de
//     manana o de los proximos dias),
//   - y los que no tienen fecha, al final.
// El texto es el mismo de siempre: "COD - FECHA - MARCACION - GUIAS", con los
// tramos vacios omitidos para no dejar " - - ". Al estar en el texto de la
// option, el buscador del Select2 encuentra por marcacion.
function opciones_consolidado_filtro_dsft($fecha_desde = "", $fecha_hasta = "")
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // "Hoy" de Ecuador para el criterio de fecha futura: el mismo del rango por
    // defecto (su HASTA). Va a la consulta como fecha literal; no se usa
    // CURDATE() porque MySQL corre en UTC.
    $rango_defecto = rango_correos_por_defecto_dsft();
    $fecha_hoy     = $rango_defecto["HASTA"];

    // Sin un rango valido se usa el de por defecto: el selector nunca queda
    // sin criterio de fechas.
    $fecha_desde = trim((string)$fecha_desde);
    $fecha_hasta = trim((string)$fecha_hasta);
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_desde) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_hasta))
        {
        $fecha_desde = $rango_defecto["DESDE"];
        $fecha_hasta = $rango_defecto["HASTA"];
        }

    $sql = "SELECT c.CODIGO AS CODIGO,
        c.FECHACONSOLIDADO AS FECHACONSOLIDADO,
        m.NOMBREMARCACION AS MARCACION,
        (SELECT GROUP_CONCAT(g.NUMEROGUIA SEPARATOR ', ')
            FROM guia_consolidado gc
            INNER JOIN guia g ON gc.CODIGOGUIA = g.CODIGO
            WHERE gc.CODIGOCONSOLIDADO = c.CODIGO) AS GUIAS
        FROM consolidado c
        LEFT JOIN marcacion m ON c.CODIGOMARCACION = m.CODIGO
        WHERE c.ESTADO >= 0
          AND (   (c.FECHACONSOLIDADO >= '".$fecha_desde."' AND c.FECHACONSOLIDADO <= '".$fecha_hasta."')
               OR c.FECHACONSOLIDADO > '".$fecha_hoy."'
               OR c.FECHACONSOLIDADO IS NULL )
        ORDER BY c.FECHACONSOLIDADO IS NULL, c.FECHACONSOLIDADO DESC, c.CODIGO DESC";
    $res = mysqli_query($link, $sql);

    $html = '<option value="0">-- Consolidado --</option>';
    if(!$res)
        return $html;

    $total = mysqli_num_rows($res);
    for($i=1; $i<=$total; $i++)
        {
        $fila = mysqli_fetch_assoc($res);
        $cc   = (int)$fila["CODIGO"];
        $cf   = htmlspecialchars((string)$fila["FECHACONSOLIDADO"], ENT_QUOTES, "UTF-8");
        $mc   = htmlspecialchars((string)$fila["MARCACION"], ENT_QUOTES, "UTF-8");
        $gc   = htmlspecialchars((string)$fila["GUIAS"], ENT_QUOTES, "UTF-8");

        $texto_opt = (string)$cc;
        if(trim($cf) !== '')
            $texto_opt .= ' - '.$cf;
        if(trim($mc) !== '')
            $texto_opt .= ' - '.$mc;
        if(trim($gc) !== '')
            $texto_opt .= ' - '.$gc;
        $html .= '<option value="'.$cc.'">'.$texto_opt.'</option>';
        }
    return $html;
    } 

function lista_correos_facturas($campo_orden = "FECHAHORA", $direccion_orden = "DESC", $fecha_desde = "", $fecha_hasta = "")
    {
    global $link;

    // Set de adjuntos que ya fueron procesados (un solo query, no uno por adjunto).
    // Clave = CODIGOADJUNTO, valor = array con datos de factura_finca para mostrar
    // en el grid (CODIGO, FINCA, CLIENTEMARCACION, NUMEROFACTURA, GUIA, FULLES).
    $adjuntos_procesados = array();
    $sql_procesados = "SELECT CODIGOADJUNTO, CODIGO, FINCA, CLIENTEMARCACION, NUMEROFACTURA, GUIA, TOTALCAJASEQUIVALENTES, ESTADO, CODIGOCONSOLIDADO
        FROM factura_finca WHERE CODIGOADJUNTO IS NOT NULL";
    $res_procesados = mysqli_query($link, $sql_procesados);
    if($res_procesados)
        {
        $numero_procesados = mysqli_num_rows($res_procesados);
        for($p=1; $p<=$numero_procesados; $p++)
            {
            $fila_p = mysqli_fetch_assoc($res_procesados);
            $adjuntos_procesados[(int)$fila_p["CODIGOADJUNTO"]] = array(
                "CODIGO"            => (int)$fila_p["CODIGO"],
                "FINCA"             => $fila_p["FINCA"],
                "CLIENTEMARCACION"  => $fila_p["CLIENTEMARCACION"],
                "NUMEROFACTURA"     => $fila_p["NUMEROFACTURA"],
                "GUIA"              => $fila_p["GUIA"],
                "FULLES"            => $fila_p["TOTALCAJASEQUIVALENTES"],
                "ESTADO"            => $fila_p["ESTADO"],
                "CODIGOCONSOLIDADO" => $fila_p["CODIGOCONSOLIDADO"]
                );
            }
        }

    // Lookup de consolidados (CODIGO -> FECHACONSOLIDADO) para mostrar "COD - FECHA"
    // en la celda CONSOLIDADO de las filas de adjunto procesado.
    $consolidados_lookup = array();
    $sql_cl = "SELECT CODIGO, FECHACONSOLIDADO FROM consolidado WHERE ESTADO >= 0";
    $res_cl = mysqli_query($link, $sql_cl);
    if($res_cl)
        {
        $total_cl = mysqli_num_rows($res_cl);
        for($cl=1; $cl<=$total_cl; $cl++)
            {
            $fila_cl = mysqli_fetch_assoc($res_cl);
            $consolidados_lookup[(int)$fila_cl["CODIGO"]] = $fila_cl["FECHACONSOLIDADO"];
            }
        }

    // Validar campo y direccion de ordenamiento.
    // CLIENTEMARCACION, FINCA_PROCESADA y ORD_CONSOLIDADO son alias logicos que
    // apuntan a subqueries contra factura_finca (ver $map_orden).
    $campos_permitidos = array(1=>"CODIGO", 2=>"CODIGOFINCA", 3=>"CODIGOCONSOLIDADO", 4=>"ASUNTO", 5=>"FECHAHORA", 6=>"DE", 7=>"PARA", 8=>"ESTADO", 9=>"CLIENTEMARCACION", 10=>"FINCA_PROCESADA", 11=>"ORD_CONSOLIDADO");
    $total_campos = count($campos_permitidos);
    $orden_valido = "FECHAHORA";
    for($c=1; $c<=$total_campos; $c++)
        {
        if($campos_permitidos[$c] == $campo_orden)
            {
            $orden_valido = $campo_orden;
            break;
            }
        }
    $direccion_valida = ($direccion_orden == "ASC") ? "ASC" : "DESC";

    // Mapear alias logico a la expresion real para el ORDER BY.
    $map_orden = array(
        "CODIGO"            => "c.CODIGO",
        "CODIGOFINCA"       => "c.CODIGOFINCA",
        "CODIGOCONSOLIDADO" => "c.CODIGOCONSOLIDADO",
        "ASUNTO"            => "c.ASUNTO",
        "FECHAHORA"         => "c.FECHAHORA",
        "DE"                => "c.DE",
        "PARA"              => "c.PARA",
        "ESTADO"            => "c.ESTADO",
        "CLIENTEMARCACION"  => "ORD_MARCA",
        "FINCA_PROCESADA"   => "ORD_FINCA",
        "ORD_CONSOLIDADO"   => "ORD_CONSOLIDADO"
        );
    $columna_order_by = $map_orden[$orden_valido];

    // Filtro por rango de fechas: si vienen ambas, usar ese rango.
    // Si no, mantener el comportamiento por defecto (ultimos 5 dias).
    $valida_desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$fecha_desde);
    $valida_hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$fecha_hasta);
    if($valida_desde && $valida_hasta)
        {
        $fecha_desde = mysqli_real_escape_string($link, $fecha_desde);
        $fecha_hasta = mysqli_real_escape_string($link, $fecha_hasta);
        $where_fechas = "c.FECHAHORA >= '".$fecha_desde." 00:00:00' AND c.FECHAHORA <= '".$fecha_hasta." 23:59:59'";
        $texto_rango  = $fecha_desde." al ".$fecha_hasta;
        }
    else
        {
        // Sin fechas: el rango por defecto, el mismo que muestra el calendario.
        // Antes era una ventana movil (NOW() - 5 dias, con hora); ahora son dias
        // completos, para que coincida exactamente con lo que se ve.
        $rango        = rango_correos_por_defecto_dsft();
        $where_fechas = "c.FECHAHORA >= '".$rango["DESDE"]." 00:00:00' AND c.FECHAHORA <= '".$rango["HASTA"]." 23:59:59'";
        $texto_rango  = $rango["DESDE"]." al ".$rango["HASTA"];
        }

    // Subqueries ORD_MARCA y ORD_FINCA: traen la marca/finca del PRIMER adjunto
    // procesado del correo. LIMIT 1 evita ambiguedad si hay varios adjuntos.
    $sql = "SELECT
        c.CODIGO AS CODIGO,
        c.CODIGOFINCA AS CODIGOFINCA,
        c.CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO,
        c.IDCORREO AS IDCORREO,
        c.FECHAHORA AS FECHAHORA,
        c.DE AS DE,
        c.PARA AS PARA,
        c.ASUNTO AS ASUNTO,
        c.ESTADO AS ESTADO,
        c.OBSERVACIONES AS OBSERVACIONES,
        (SELECT ff2.CLIENTEMARCACION FROM archivo_correo ac2
            INNER JOIN factura_finca ff2 ON ff2.CODIGOADJUNTO = ac2.CODIGO
            WHERE ac2.IDCORREO = c.IDCORREO LIMIT 1) AS ORD_MARCA,
        (SELECT ff3.FINCA FROM archivo_correo ac3
            INNER JOIN factura_finca ff3 ON ff3.CODIGOADJUNTO = ac3.CODIGO
            WHERE ac3.IDCORREO = c.IDCORREO LIMIT 1) AS ORD_FINCA,
        (SELECT ff4.CODIGOCONSOLIDADO FROM archivo_correo ac4
            INNER JOIN factura_finca ff4 ON ff4.CODIGOADJUNTO = ac4.CODIGO
            WHERE ac4.IDCORREO = c.IDCORREO LIMIT 1) AS ORD_CONSOLIDADO
        FROM correo_facturas_fincas c
        WHERE ".$where_fechas."
        ORDER BY ".$columna_order_by." ".$direccion_valida;
    $resultado = mysqli_query($link, $sql);
    $numero_correos = mysqli_num_rows($resultado);

    $arreglo_correos = array();
    for($i=1; $i<=$numero_correos; $i++)
        {
        $fila = mysqli_fetch_array($resultado);
        $arreglo_correos[$i]['CODIGO']            = $fila['CODIGO'];
        $arreglo_correos[$i]['CODIGOFINCA']       = $fila['CODIGOFINCA'];
        $arreglo_correos[$i]['CODIGOCONSOLIDADO'] = $fila['CODIGOCONSOLIDADO'];
        $arreglo_correos[$i]['IDCORREO']          = $fila['IDCORREO'];
        $arreglo_correos[$i]['FECHAHORA']         = $fila['FECHAHORA'];
        $arreglo_correos[$i]['DE']                = $fila['DE'];
        $arreglo_correos[$i]['PARA']              = $fila['PARA'];
        $arreglo_correos[$i]['ASUNTO']            = $fila['ASUNTO'];
        $arreglo_correos[$i]['ESTADO']            = $fila['ESTADO'];
        $arreglo_correos[$i]['OBSERVACIONES']     = $fila['OBSERVACIONES'];
        }

    // Traer en UNA sola consulta los adjuntos de todos los correos del listado.
    $adjuntos_por_correo = array();
    if($numero_correos > 0)
        {
        $lista_ids = array();
        for($i=1; $i<=$numero_correos; $i++)
            $lista_ids[$i] = "'".mysqli_real_escape_string($link, $arreglo_correos[$i]['IDCORREO'])."'";
        $in = implode(',', $lista_ids);

        $sql_adj = "SELECT
            CODIGO AS CODIGO,
            IDCORREO AS IDCORREO,
            CODIGOFINCA AS CODIGOFINCA,
            CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO,
            NOMBREARCHIVO AS NOMBREARCHIVO,
            MIMETYPE AS MIMETYPE,
            TAMANOBYTES AS TAMANOBYTES,
            ESTADOIA AS ESTADOIA
            FROM archivo_correo
            WHERE IDCORREO IN (".$in.")";
        $resultado_adj = mysqli_query($link, $sql_adj);
        $numero_adj = mysqli_num_rows($resultado_adj);
        for($i=1; $i<=$numero_adj; $i++)
            {
            $fila = mysqli_fetch_array($resultado_adj);
            $idc = $fila['IDCORREO'];
            if(!isset($adjuntos_por_correo[$idc]))
                $adjuntos_por_correo[$idc] = array();
            $adjuntos_por_correo[$idc][] = array(
                'CODIGO'            => $fila['CODIGO'],
                'CODIGOFINCA'       => $fila['CODIGOFINCA'],
                'CODIGOCONSOLIDADO' => $fila['CODIGOCONSOLIDADO'],
                'NOMBREARCHIVO'     => $fila['NOMBREARCHIVO'],
                'MIMETYPE'          => $fila['MIMETYPE'],
                'TAMANOBYTES'       => $fila['TAMANOBYTES'],
                'ESTADOIA'          => $fila['ESTADOIA']
                );
            }
        }

    $html = '<table class="grid_correos">';
    $html .= '<thead><tr>';
    $html .= '<th style="width: 4%; cursor:pointer;" onclick="ordenar_por(\'CODIGO\')">COD'.indicador_orden("CODIGO", $orden_valido, $direccion_valida).'</th>';
    $html .= '<th style="width: 12%; cursor:pointer;" onclick="ordenar_por(\'ORD_CONSOLIDADO\')">CONSOLIDADO'.indicador_orden("ORD_CONSOLIDADO", $orden_valido, $direccion_valida).'</th>';
    $html .= '<th style="width: 12%; text-align:center; cursor:pointer;" onclick="ordenar_por(\'CLIENTEMARCACION\')">MARCA'.indicador_orden("CLIENTEMARCACION", $orden_valido, $direccion_valida).'</th>';
    $html .= '<th style="width: 13%; cursor:pointer;" onclick="ordenar_por(\'FINCA_PROCESADA\')">FINCA'.indicador_orden("FINCA_PROCESADA", $orden_valido, $direccion_valida).'</th>';
    $html .= '<th style="width: 4%;">FULLES</th>';
    $html .= '<th style="width: 15%;">ARCHIVO</th>';
    $html .= '<th style="width: 90px; cursor:pointer;" onclick="ordenar_por(\'FECHAHORA\')">FH REC'.indicador_orden("FECHAHORA", $orden_valido, $direccion_valida).'</th>';
    $html .= '<th style="width: 25px; font-size:10px; cursor:pointer;" onclick="ordenar_por(\'ESTADO\')">E'.indicador_orden("ESTADO", $orden_valido, $direccion_valida).'</th>';
    $html .= '<th style="width: 80px; text-align:center;">OPC</th>';
    $html .= '</tr></thead>';
   
    for($i=1; $i<=$numero_correos; $i++)
        {
        $codigo    = $arreglo_correos[$i]['CODIGO'];
        $finca     = ($arreglo_correos[$i]['CODIGOFINCA'] === null || $arreglo_correos[$i]['CODIGOFINCA'] === '') ? '&mdash;' : htmlspecialchars($arreglo_correos[$i]['CODIGOFINCA'], ENT_QUOTES, 'UTF-8');
        $cons      = ($arreglo_correos[$i]['CODIGOCONSOLIDADO'] === null || $arreglo_correos[$i]['CODIGOCONSOLIDADO'] === '') ? '&mdash;' : htmlspecialchars($arreglo_correos[$i]['CODIGOCONSOLIDADO'], ENT_QUOTES, 'UTF-8');
        $fechahora = '&mdash;';
        $fh_raw    = (string)$arreglo_correos[$i]['FECHAHORA'];
        if($fh_raw != "" && $fh_raw != "0000-00-00 00:00:00")
            {
            $fh_ts = strtotime($fh_raw);
            if($fh_ts !== false)
                $fechahora = date('m', $fh_ts).'-'.date('d', $fh_ts).' '.date('H:i:s', $fh_ts);
            }
        $de_limpio   = limpia_email((string)$arreglo_correos[$i]['DE']);
        $para_limpio = limpia_email((string)$arreglo_correos[$i]['PARA']);
        $tooltip_departa = htmlspecialchars("De: ".$de_limpio."\nPara: ".$para_limpio, ENT_QUOTES, 'UTF-8');
        $tooltip_departa = str_replace("\n", "&#10;", $tooltip_departa);
        $asunto    = htmlspecialchars((string)$arreglo_correos[$i]['ASUNTO'], ENT_QUOTES, 'UTF-8');
        $asunto_js = texto_js_dsft((string)$arreglo_correos[$i]['ASUNTO']);
        $estado    = htmlspecialchars((string)$arreglo_correos[$i]['ESTADO'], ENT_QUOTES, 'UTF-8');
        $obs       = ($arreglo_correos[$i]['OBSERVACIONES'] === null || $arreglo_correos[$i]['OBSERVACIONES'] === '') ? '&mdash;' : htmlspecialchars($arreglo_correos[$i]['OBSERVACIONES'], ENT_QUOTES, 'UTF-8');
  
        $est_14   = 'background-color:#f2f2f2; font-size:14px;';
        $est_12   = 'background-color:#f2f2f2; font-size:12px;';
        $est_11   = 'background-color:#f2f2f2; font-size:11px;';
        $est_asun = 'background-color:#f2f2f2; font-size:13px; font-weight:normal; font-style:italic; color:#333;';
        $est_obs  = 'background-color:#f2f2f2; font-size:14px; font-weight:normal; font-style:normal; color:#333;';

        $html .= '<tbody id="id_grupo_correo_'.$codigo.'" class="grupo_correo" onclick="devuelve_correo('.$codigo.');">';
        $html .= '<tr>';
        $html .= '<td class="td_centro" style="'.$est_14.'"><i class="icon-mail" title="'.$codigo.'" style="color:#c97b85; font-size:13px;"></i></td>';
        // Celda CONSOLIDADO (vacia en la fila principal del correo). Va en segunda posicion, despues de COD.
        $html .= '<td class="td_centro" style="'.$est_14.'"></td>';
         // Celda MARCA vacia en la fila principal: solo la fila de adjunto muestra CLIENTEMARCACION.
        $html .= '<td class="td_centro" style="'.$est_14.'"></td>';
        $html .= '<td colspan="3" style="'.$est_asun.'">'.$asunto.'</td>';
        $html .= '<td class="td_centro" style="'.$est_14.'">'.$fechahora.'</td>';
        $html .= '<td class="td_centro" style="background-color:#f2f2f2; font-size:10px;">'.$estado.'</td>';
        $html .= '<td class="td_opc" style="'.$est_14.' text-align:right;">';
         // Icono lapiz (editar) removido: el panel derecho con el formulario ya no se muestra.
        $html .= '<a href="javascript: muestra_trazabilidad_correo('.$codigo.');" title="Trazabilidad"><i class="icon-accessibility fg-teal"></i></a>';
        $html .= '<a href="#" onclick="ver_cuerpo_correo('.$codigo.', '.$asunto_js.'); return false;" title="Ver cuerpo del correo"><i class="icon-mail fg-darkRed"></i></a>';
        $html .= '<a href="javascript:void(0);" class="tooltip_correo" data-tooltip="'.$tooltip_departa.'" onclick="return false;"><i class="icon-user-2" style="color:#155a60;"></i></a>';
        $html .= '</td>';
        $html .= '</tr>';

        // Filas de adjuntos del correo (si tiene).
        $idc = $arreglo_correos[$i]['IDCORREO'];
        if(isset($adjuntos_por_correo[$idc]))
            {
            $lista_adj = $adjuntos_por_correo[$idc];
            $numero_adj_correo = count($lista_adj);
            for($k=1; $k<=$numero_adj_correo; $k++)
                {
                $adj = $lista_adj[$k-1];
                $adj_codigo = $adj['CODIGO'];
                $adj_finca  = ($adj['CODIGOFINCA'] === null || $adj['CODIGOFINCA'] === '') ? '&mdash;' : htmlspecialchars($adj['CODIGOFINCA'], ENT_QUOTES, 'UTF-8');
                $adj_cons   = ($adj['CODIGOCONSOLIDADO'] === null || $adj['CODIGOCONSOLIDADO'] === '') ? '&mdash;' : htmlspecialchars($adj['CODIGOCONSOLIDADO'], ENT_QUOTES, 'UTF-8');
                $adj_nombre = htmlspecialchars((string)$adj['NOMBREARCHIVO'], ENT_QUOTES, 'UTF-8');
                $adj_nombre_js = texto_js_dsft((string)$adj['NOMBREARCHIVO']);
                // Visor segun la extension, la misma regla con que ver_adjunto.php
                // sirve el archivo (#073); el MIMETYPE guardado ya no decide.
                $adj_ext    = strtolower(pathinfo((string)$adj['NOMBREARCHIVO'], PATHINFO_EXTENSION));

                if($adj_ext == 'pdf')
                    {
                    $adj_tipo  = 'PDF';
                    $adj_visor_titulo_base = 'Ver adjunto';
                    $adj_visor_template = '<a href="#" onclick="ver_adjunto_pdf('.$adj_codigo.', '.$adj_nombre_js.'); return false;" title="VISOR_TITLE"><i class="icon-file-pdf" style="color:#88010e; background:#fff;"></i></a>';
                    $adj_nombre_link = '<a href="#" onclick="ver_adjunto_pdf('.$adj_codigo.', '.$adj_nombre_js.'); return false;" title="'.$adj_nombre.'" style="color:#003366; text-decoration:underline; cursor:pointer;">'.$adj_nombre.'</a>';
                    }
                else if($adj_ext == 'xlsx' || $adj_ext == 'xls')
                    {
                    $adj_tipo  = 'EXCEL';
                    $adj_visor_titulo_base = 'Descargar adjunto';
                    $adj_visor_template = '<a target="_blank" href="ver_adjunto.php?codigo='.$adj_codigo.'" title="VISOR_TITLE"><i class="icon-file-excel" style="color:#006400; background:#fff;"></i></a>';
                    $adj_nombre_link = '<a target="_blank" href="ver_adjunto.php?codigo='.$adj_codigo.'" title="'.$adj_nombre.'" style="color:#003366; text-decoration:underline; cursor:pointer;">'.$adj_nombre.'</a>';
                    }
                else
                    {
                    $adj_tipo  = strtoupper($adj_ext);
                    $adj_visor_titulo_base = 'Ver adjunto';
                    $adj_visor_template = '<a target="_blank" href="ver_adjunto.php?codigo='.$adj_codigo.'" title="VISOR_TITLE"><i class="icon-file" style="color:#666; background:#fff;"></i></a>';
                    $adj_nombre_link = '<a target="_blank" href="ver_adjunto.php?codigo='.$adj_codigo.'" title="'.$adj_nombre.'" style="color:#003366; text-decoration:underline; cursor:pointer;">'.$adj_nombre.'</a>';
                    } 
                $adj_tamano = number_format(((float)$adj['TAMANOBYTES']) / 1024, 1) . ' KB';

                // Determinar las celdas de FINCA/CONS/TAMANO segun si esta procesado.
                // Cuando ya esta procesado, mostrar datos de factura_finca; sino,
                // mostrar guiones y tamano normales.
                $proc = isset($adjuntos_procesados[(int)$adj_codigo]) ? $adjuntos_procesados[(int)$adj_codigo] : null;

                // Color de fondo de la fila de adjunto:
                //  - procesado    -> verde pastel claro
                //  - no procesado -> gris (default)
                if($proc !== null)
                    $est_adj_bg = 'rgba(143,188,143,0.2)';
                else 
                    $est_adj_bg = 'rgba(195,195,195,0.4)';
                $est_adj = 'background-color:'.$est_adj_bg.'; color:#000; font-size:13px; font-weight:normal;';

                $celda_finca       = $adj_finca;   // por defecto: "—" o codigo_finca de archivo_correo
                $celda_cons        = $adj_cons;    // por defecto: "—" o codigo_consolidado de archivo_correo
                $celda_tam         = $adj_tamano;  // por defecto: "38.8 KB"
                $celda_fulles      = '';           // TOTALCAJASEQUIVALENTES solo cuando esta procesado
                $celda_estado_adj  = '';           // ESTADO de factura_finca solo cuando esta procesado
                $celda_consolidado = '';           // "COD - FECHACONSOLIDADO" solo si esta procesado y asignado
                $visor_title       = $adj_visor_titulo_base;

                if($proc !== null)
                    {
                    // Procesado: 2da celda = CLIENTEMARCACION, 3ra = FINCA, 4ta = FULLES, tam = GUIA.
                    // Todo el contenido de las celdas del adjunto procesado va en <strong>
                    // para distinguir visualmente del adjunto no procesado.
                    $cm     = isset($proc["CLIENTEMARCACION"]) ? trim((string)$proc["CLIENTEMARCACION"]) : '';
                    $fn     = isset($proc["FINCA"])            ? trim((string)$proc["FINCA"])            : '';
                    $guia   = isset($proc["GUIA"])             ? trim((string)$proc["GUIA"])             : '';
                    $fulles = isset($proc["FULLES"])           ? $proc["FULLES"]                          : null;
                    if($cm   !== '') $celda_finca = '<strong>'.htmlspecialchars($cm, ENT_QUOTES, 'UTF-8').'</strong>';
                    if($fn   !== '') $celda_cons  = '<strong>'.htmlspecialchars($fn, ENT_QUOTES, 'UTF-8').'</strong>';
                    if($guia !== '') $celda_tam   = '<strong>'.htmlspecialchars($guia, ENT_QUOTES, 'UTF-8').'</strong>';
                    // FULLES: si es null o 0, dejar vacio.
                    if($fulles !== null && (float)$fulles > 0)
                        $celda_fulles = '<strong>'.htmlspecialchars((string)$fulles, ENT_QUOTES, 'UTF-8').'</strong>';
                    // ESTADO de factura_finca (1=activo normal, 3=OK ambas Haiku coinciden, 4=REVISAR).
                    $est_ff = isset($proc["ESTADO"]) ? (string)$proc["ESTADO"] : '';
                    if($est_ff !== '')  
                        $celda_estado_adj = '<strong>'.htmlspecialchars($est_ff, ENT_QUOTES, 'UTF-8').'</strong>';
                    // CONSOLIDADO asignado a la factura: "COD - FECHACONSOLIDADO" como link
                    // a consola_consolidado.php?codigo=N (abre el consolidado).
                    $cc_asignado = isset($proc["CODIGOCONSOLIDADO"]) ? (int)$proc["CODIGOCONSOLIDADO"] : 0;
                    if($cc_asignado > 0 && isset($consolidados_lookup[$cc_asignado]))
                        {
                        $fechaconsolidado_lookup = htmlspecialchars((string)$consolidados_lookup[$cc_asignado], ENT_QUOTES, 'UTF-8');
                        $celda_consolidado = '<a href="consola_consolidado.php?codigo='.$cc_asignado.'" style="color:#88010e; text-decoration:underline; cursor:pointer;" title="Ir al consolidado"><strong>'.$cc_asignado.' - '.$fechaconsolidado_lookup.'</strong></a>';
                        }
                    // Agregar font-weight:bold al style del <a> del nombre del archivo.
                    $adj_nombre_link = str_replace('color:#003366;', 'color:#003366; font-weight:bold;', $adj_nombre_link);
                    // Visor con tamano en el title para no perder el dato del KB.
                    $visor_title = $adj_visor_titulo_base.' ('.$adj_tamano.')';
                    }
                $adj_visor = str_replace('VISOR_TITLE', $visor_title, $adj_visor_template);

                // Marcas para el filtro "Solo sin consolidado" del cliente.
                // asignado: la factura de este adjunto ya tiene consolidado, que es
                // el mismo campo que graban las flechitas (CODIGOCONSOLIDADO).
                // excluido: packing lists y statements, que nunca se asignan y si no
                // apareceran siempre como pendientes.
                $nombre_lower = strtolower((string)$adj_nombre);
                $es_excluido  = (strpos($nombre_lower, 'packing') !== false
                              || strpos($nombre_lower, 'statement') !== false);
                $adj_asignado = ($proc !== null && isset($proc["CODIGOCONSOLIDADO"]) && (int)$proc["CODIGOCONSOLIDADO"] > 0) ? 1 : 0;

                $html .= '<tr class="fila_adjunto" data-asignado="'.$adj_asignado.'" data-excluido="'.($es_excluido ? 1 : 0).'">';
                $html .= '<td class="td_centro" style="'.$est_adj.' box-shadow:none;"><i class="icon-arrow-right-2" title="'.$adj_codigo.'" style="color:#7fa7c9;"></i></td>';
                // Celda CONSOLIDADO: "COD - FECHACONSOLIDADO" si la factura tiene consolidado asignado, vacia si no.
                $html .= '<td class="td_centro" style="'.$est_adj.'">'.$celda_consolidado.'</td>';
                $html .= '<td class="td_centro" style="'.$est_adj.'">'.$celda_finca.'</td>';
                $html .= '<td class="td_centro" style="'.$est_adj.'">'.$celda_cons.'</td>';
                $html .= '<td class="td_centro" style="'.$est_adj.'">'.$celda_fulles.'</td>';
                $html .= '<td style="'.$est_adj.'">'.$adj_nombre_link.'</td>';
                // FH REC y E ya no van con colspan: FH REC muestra GUIA/tamano, E muestra ESTADO de factura_finca.
                $html .= '<td class="td_centro" style="'.$est_adj.'">'.$celda_tam.'</td>';
                $html .= '<td class="td_centro" style="'.$est_adj.'">'.$celda_estado_adj.'</td>';
                $html .= '<td class="td_centro" style="'.$est_adj.' text-align:right;">';
                if($proc !== null)
                    {
                    $codigo_ff = (int)$proc["CODIGO"];
                    $cc_actual = isset($proc["CODIGOCONSOLIDADO"]) ? (int)$proc["CODIGOCONSOLIDADO"] : 0;
                    // Si esta asignada a un consolidado, mostrar icono reply (quitar) a la izquierda.
                    if($cc_actual > 0)
                        $html .= '<a onclick="desasignar_consolidado('.$codigo_ff.');" title="Quitar del consolidado" style="cursor:pointer; color:#2e7d32; margin-right:4px;"><i class="icon-reply"></i></a>';
                    // Icono forward. Sin consolidado asignado asigna al elegido en
                    // la barra; ya asignada abre el selector de guias en nivel
                    // FACTURA, para transferirla o cambiarle la guia. El title lo
                    // aclara, porque es la misma flecha con dos comportamientos.
                    $titulo_flecha = ($cc_actual > 0)
                                   ? "Transferir a otro consolidado / cambiar guía"
                                   : "Asignar al consolidado seleccionado";
                    $html .= '<a onclick="transferir_desde_correos('.$codigo_ff.', '.$cc_actual.');" title="'.htmlspecialchars($titulo_flecha, ENT_QUOTES, "UTF-8").'" style="cursor:pointer; color:#88010e; margin-right:4px;"><i class="icon-forward"></i></a>';
                    // Icono target verde pastel: ver la factura procesada.
                    $html .= '<a onclick="window.open(\'ver_factura_finca.php?codigo='.$codigo_ff.'\', \'_blank\');" title="Procesada - factura_finca CODIGO: '.$codigo_ff.'" style="cursor:pointer; color:#8fbc8f; margin-right:6px;"><i class="icon-target"></i></a>';
                    }
                else if($es_excluido)
                    {
                    // Packing/statement: no se procesa como factura, no se muestra icono de procesar.
                    }
                else
                    {
                    // Descartado por el cron tras 3 fallos (ESTADOIA=9): icono bug
                    // rojo ANTES del de procesar. El de procesar se mantiene para
                    // poder reintentar a mano.
                    $estadoia_adj = isset($adj['ESTADOIA']) ? (int)$adj['ESTADOIA'] : 0;
                    if($estadoia_adj == 9)
                        $html .= '<a title="Descartado: fallo 3 veces en el procesamiento con IA" style="cursor:help; color:#c62828; margin-right:6px;"><i class="icon-bug"></i></a>';
                    // No procesado: icono code rojo crimson con onclick para procesar.
                    $html .= '<a onclick="procesar_factura('.$adj_codigo.', '.$adj_nombre_js.'); return false;" title="Procesar factura con IA" style="cursor:pointer; color:#88010e; margin-right:6px;"><i class="icon-code"></i></a>';
                    }
                $html .= $adj_visor;
                $html .= '</td>';
                $html .= '</tr>';
                }
            }

        $html .= '</tbody>';
        }

    $html .= '</table>';
    $html .= '<div style="text-align:right; font-size:11px; color:#666; padding:5px;">Total: '.$numero_correos.' correos ('.htmlspecialchars((string)$texto_rango, ENT_QUOTES, 'UTF-8').')</div>';
    return $html;
    }


// ============================================================================
//  Comparacion de doble extraccion (procesa_factura_test)
// ============================================================================

function compara_extracciones($json1, $json2)
    {
    $discrepancias = array();

    $campos_texto_cabecera = array("FINCA_PROVEEDOR", "RUC_PROVEEDOR", "NUMERO_FACTURA", "FECHA_FACTURACION", "CLIENTE_MARCACION");
    for($i = 0; $i < count($campos_texto_cabecera); $i++)
        { 
        $campo = $campos_texto_cabecera[$i];
        $v1 = isset($json1["CABECERA"][$campo]) ? $json1["CABECERA"][$campo] : null;
        $v2 = isset($json2["CABECERA"][$campo]) ? $json2["CABECERA"][$campo] : null;
        if(!compara_texto($v1, $v2))
            $discrepancias[] = "CABECERA.".$campo.": [".$v1."] vs [".$v2."]";
        } 
     
    if(!compara_decimal((isset($json1["CABECERA"]["SUBTOTAL"]) ? $json1["CABECERA"]["SUBTOTAL"] : 0), (isset($json2["CABECERA"]["SUBTOTAL"]) ? $json2["CABECERA"]["SUBTOTAL"] : 0), 0.01))
        $discrepancias[] = "CABECERA.SUBTOTAL: [".((isset($json1["CABECERA"]["SUBTOTAL"]) ? $json1["CABECERA"]["SUBTOTAL"] : "null"))."] vs [".((isset($json2["CABECERA"]["SUBTOTAL"]) ? $json2["CABECERA"]["SUBTOTAL"] : "null"))."]";
    if(!compara_decimal((isset($json1["CABECERA"]["TOTAL"]) ? $json1["CABECERA"]["TOTAL"] : 0), (isset($json2["CABECERA"]["TOTAL"]) ? $json2["CABECERA"]["TOTAL"] : 0), 0.01))
        $discrepancias[] = "CABECERA.TOTAL: [".((isset($json1["CABECERA"]["TOTAL"]) ? $json1["CABECERA"]["TOTAL"] : "null"))."] vs [".((isset($json2["CABECERA"]["TOTAL"]) ? $json2["CABECERA"]["TOTAL"] : "null"))."]";
    if(!compara_decimal((isset($json1["CABECERA"]["IVA_VALOR"]) ? $json1["CABECERA"]["IVA_VALOR"] : 0), (isset($json2["CABECERA"]["IVA_VALOR"]) ? $json2["CABECERA"]["IVA_VALOR"] : 0), 0.01))
        $discrepancias[] = "CABECERA.IVA_VALOR: [".((isset($json1["CABECERA"]["IVA_VALOR"]) ? $json1["CABECERA"]["IVA_VALOR"] : "null"))."] vs [".((isset($json2["CABECERA"]["IVA_VALOR"]) ? $json2["CABECERA"]["IVA_VALOR"] : "null"))."]";

    $campos_logistica = array("PAIS_DESTINO", "MAWB", "HAWB", "DAE");
    for($i = 0; $i < count($campos_logistica); $i++)
        {
        $campo = $campos_logistica[$i];
        $v1 = isset($json1["LOGISTICA"][$campo]) ? $json1["LOGISTICA"][$campo] : null;
        $v2 = isset($json2["LOGISTICA"][$campo]) ? $json2["LOGISTICA"][$campo] : null;
        if(!compara_texto($v1, $v2))
            $discrepancias[] = "LOGISTICA.".$campo.": [".$v1."] vs [".$v2."]";
        }

    if(!compara_decimal((isset($json1["RESUMEN_EMPAQUE"]["TOTAL_CAJAS_EQUIVALENTES"]) ? $json1["RESUMEN_EMPAQUE"]["TOTAL_CAJAS_EQUIVALENTES"] : 0), (isset($json2["RESUMEN_EMPAQUE"]["TOTAL_CAJAS_EQUIVALENTES"]) ? $json2["RESUMEN_EMPAQUE"]["TOTAL_CAJAS_EQUIVALENTES"] : 0), 0.001))
        $discrepancias[] = "RESUMEN_EMPAQUE.TOTAL_CAJAS_EQUIVALENTES: [".((isset($json1["RESUMEN_EMPAQUE"]["TOTAL_CAJAS_EQUIVALENTES"]) ? $json1["RESUMEN_EMPAQUE"]["TOTAL_CAJAS_EQUIVALENTES"] : "null"))."] vs [".((isset($json2["RESUMEN_EMPAQUE"]["TOTAL_CAJAS_EQUIVALENTES"]) ? $json2["RESUMEN_EMPAQUE"]["TOTAL_CAJAS_EQUIVALENTES"] : "null"))."]";
    if(((isset($json1["RESUMEN_EMPAQUE"]["TOTAL_RAMOS"]) ? $json1["RESUMEN_EMPAQUE"]["TOTAL_RAMOS"] : 0)) != ((isset($json2["RESUMEN_EMPAQUE"]["TOTAL_RAMOS"]) ? $json2["RESUMEN_EMPAQUE"]["TOTAL_RAMOS"] : 0)))
        $discrepancias[] = "RESUMEN_EMPAQUE.TOTAL_RAMOS: [".((isset($json1["RESUMEN_EMPAQUE"]["TOTAL_RAMOS"]) ? $json1["RESUMEN_EMPAQUE"]["TOTAL_RAMOS"] : "null"))."] vs [".((isset($json2["RESUMEN_EMPAQUE"]["TOTAL_RAMOS"]) ? $json2["RESUMEN_EMPAQUE"]["TOTAL_RAMOS"] : "null"))."]";
    if(((isset($json1["RESUMEN_EMPAQUE"]["TOTAL_TALLOS"]) ? $json1["RESUMEN_EMPAQUE"]["TOTAL_TALLOS"] : 0)) != ((isset($json2["RESUMEN_EMPAQUE"]["TOTAL_TALLOS"]) ? $json2["RESUMEN_EMPAQUE"]["TOTAL_TALLOS"] : 0)))
        $discrepancias[] = "RESUMEN_EMPAQUE.TOTAL_TALLOS: [".((isset($json1["RESUMEN_EMPAQUE"]["TOTAL_TALLOS"]) ? $json1["RESUMEN_EMPAQUE"]["TOTAL_TALLOS"] : "null"))."] vs [".((isset($json2["RESUMEN_EMPAQUE"]["TOTAL_TALLOS"]) ? $json2["RESUMEN_EMPAQUE"]["TOTAL_TALLOS"] : "null"))."]";

    $cajas1 = isset($json1["CAJAS"]) ? $json1["CAJAS"] : array();
    $cajas2 = isset($json2["CAJAS"]) ? $json2["CAJAS"] : array();
    if(count($cajas1) != count($cajas2))
        {
        $discrepancias[] = "CAJAS.cantidad: [".count($cajas1)."] vs [".count($cajas2)."]";
        return $discrepancias;
        }

    $lineas1 = aplana_lineas($cajas1);
    $lineas2 = aplana_lineas($cajas2);

    if(count($lineas1) != count($lineas2))
        {
        $discrepancias[] = "DETALLE.cantidad_lineas: [".count($lineas1)."] vs [".count($lineas2)."]";
        return $discrepancias;
        }

    for($i = 0; $i < count($lineas1); $i++)
        {
        $l1 = $lineas1[$i];
        $l2 = $lineas2[$i];
        if(!compara_texto($l1["VARIEDAD_NORM"], $l2["VARIEDAD_NORM"]))
            $discrepancias[] = "LINEA[".$i."].VARIEDAD: [".$l1["VARIEDAD"]."] vs [".$l2["VARIEDAD"]."]";
        if(!compara_texto((isset($l1["PRODUCTO"]) ? $l1["PRODUCTO"] : null), (isset($l2["PRODUCTO"]) ? $l2["PRODUCTO"] : null)))
            $discrepancias[] = "LINEA[".$i."].PRODUCTO: [".((isset($l1["PRODUCTO"]) ? $l1["PRODUCTO"] : "null"))."] vs [".((isset($l2["PRODUCTO"]) ? $l2["PRODUCTO"] : "null"))."]";
        if(((isset($l1["LARGO"]) ? $l1["LARGO"] : null)) != ((isset($l2["LARGO"]) ? $l2["LARGO"] : null)))
            $discrepancias[] = "LINEA[".$i."].LARGO: [".((isset($l1["LARGO"]) ? $l1["LARGO"] : "null"))."] vs [".((isset($l2["LARGO"]) ? $l2["LARGO"] : "null"))."]";
        if(!compara_texto((isset($l1["GRADO"]) ? $l1["GRADO"] : null), (isset($l2["GRADO"]) ? $l2["GRADO"] : null)))
            $discrepancias[] = "LINEA[".$i."].GRADO: [".((isset($l1["GRADO"]) ? $l1["GRADO"] : "null"))."] vs [".((isset($l2["GRADO"]) ? $l2["GRADO"] : "null"))."]";
        if(((isset($l1["TALLOS_POR_RAMO"]) ? $l1["TALLOS_POR_RAMO"] : 0)) != ((isset($l2["TALLOS_POR_RAMO"]) ? $l2["TALLOS_POR_RAMO"] : 0)))
            $discrepancias[] = "LINEA[".$i."].TALLOS_POR_RAMO: [".((isset($l1["TALLOS_POR_RAMO"]) ? $l1["TALLOS_POR_RAMO"] : "null"))."] vs [".((isset($l2["TALLOS_POR_RAMO"]) ? $l2["TALLOS_POR_RAMO"] : "null"))."]";
        if(((isset($l1["RAMOS"]) ? $l1["RAMOS"] : 0)) != ((isset($l2["RAMOS"]) ? $l2["RAMOS"] : 0)))
            $discrepancias[] = "LINEA[".$i."].RAMOS: [".((isset($l1["RAMOS"]) ? $l1["RAMOS"] : "null"))."] vs [".((isset($l2["RAMOS"]) ? $l2["RAMOS"] : "null"))."]";
        if(((isset($l1["TALLOS_TOTAL"]) ? $l1["TALLOS_TOTAL"] : 0)) != ((isset($l2["TALLOS_TOTAL"]) ? $l2["TALLOS_TOTAL"] : 0)))
            $discrepancias[] = "LINEA[".$i."].TALLOS_TOTAL: [".((isset($l1["TALLOS_TOTAL"]) ? $l1["TALLOS_TOTAL"] : "null"))."] vs [".((isset($l2["TALLOS_TOTAL"]) ? $l2["TALLOS_TOTAL"] : "null"))."]";
        if(!compara_decimal((isset($l1["PRECIO_UNITARIO"]) ? $l1["PRECIO_UNITARIO"] : 0), (isset($l2["PRECIO_UNITARIO"]) ? $l2["PRECIO_UNITARIO"] : 0), 0.0001))
            $discrepancias[] = "LINEA[".$i."].PRECIO_UNITARIO: [".((isset($l1["PRECIO_UNITARIO"]) ? $l1["PRECIO_UNITARIO"] : "null"))."] vs [".((isset($l2["PRECIO_UNITARIO"]) ? $l2["PRECIO_UNITARIO"] : "null"))."]";
        if(!compara_decimal((isset($l1["PRECIO_TOTAL"]) ? $l1["PRECIO_TOTAL"] : 0), (isset($l2["PRECIO_TOTAL"]) ? $l2["PRECIO_TOTAL"] : 0), 0.01))
            $discrepancias[] = "LINEA[".$i."].PRECIO_TOTAL: [".((isset($l1["PRECIO_TOTAL"]) ? $l1["PRECIO_TOTAL"] : "null"))."] vs [".((isset($l2["PRECIO_TOTAL"]) ? $l2["PRECIO_TOTAL"] : "null"))."]";
        }

    return $discrepancias;
    }


function compara_texto($v1, $v2)
    {
    if($v1 === null && $v2 === null)
        return true;
    if($v1 === null || $v2 === null)
        return false;
    return strtoupper(trim((string)$v1)) === strtoupper(trim((string)$v2));
    }


function compara_decimal($v1, $v2, $tolerancia)
    {
    $n1 = is_numeric($v1) ? (float)$v1 : 0;
    $n2 = is_numeric($v2) ? (float)$v2 : 0;
    return abs($n1 - $n2) <= $tolerancia;
    }


function normaliza_variedad($texto)
    {
    $t = strtoupper(trim((string)$texto));
    $t = str_replace("X-PRESSION", "XPRESSION", $t);
    $t = str_replace("O HARA", "OHARA", $t);
    $t = preg_replace("/\\s+/", " ", $t);
    return $t;
    }


function aplana_lineas($cajas)
    {
    $lineas = array();
    for($i = 0; $i < count($cajas); $i++)
        {
        $contenido = isset($cajas[$i]["CONTENIDO"]) ? $cajas[$i]["CONTENIDO"] : array();
        for($j = 0; $j < count($contenido); $j++)
            {
            $l = $contenido[$j];
            $l["VARIEDAD_NORM"] = normaliza_variedad((isset($l["VARIEDAD"]) ? $l["VARIEDAD"] : ""));
            $lineas[] = $l;
            }
        }

    usort($lineas, function($a, $b)
        {
        $cmp = strcmp($a["VARIEDAD_NORM"], $b["VARIEDAD_NORM"]);
        if($cmp != 0)
            return $cmp;
        $cmp = (((isset($a["LARGO"]) ? $a["LARGO"] : 0)) - ((isset($b["LARGO"]) ? $b["LARGO"] : 0)));
        if($cmp != 0)
            return $cmp;
        // Equivalente al operador <=> (que es de PHP 7): devuelve -1, 0 o 1.
        $pa = (float)(isset($a["PRECIO_UNITARIO"]) ? $a["PRECIO_UNITARIO"] : 0);
        $pb = (float)(isset($b["PRECIO_UNITARIO"]) ? $b["PRECIO_UNITARIO"] : 0);
        if($pa == $pb)
            return 0;
        return ($pa < $pb) ? -1 : 1;
        });

    return $lineas;
    }


function normaliza_decimales(&$dato, $decimales = 4)
    {
    if(is_array($dato))
        {
        foreach($dato as $k => $v)
            {
            normaliza_decimales($dato[$k], $decimales);
            }
        }
    elseif(is_float($dato))
        {
        $dato = round($dato, $decimales);
        }
    }


function limpia_json_decimales(&$dato)
    {
    $campos_decimales = array(
        "PRECIO_UNITARIO", "PRECIO_TOTAL", "SUBTOTAL", "IVA_VALOR",
        "DESCUENTO", "TOTAL", "CARGO_FLETE", "CARGO_CAJAS", "CARGO_OTROS",
        "TOTAL_CAJAS_EQUIVALENTES", "PESO_BRUTO_KG", "PESO_NETO_KG"
        );
    if(is_array($dato))
        {
        foreach($dato as $clave => $valor)
            {
            if(in_array($clave, $campos_decimales, true) && is_numeric($valor))
                {
                $dato[$clave] = round((float)$valor, 4);
                }
            elseif(is_array($valor))
                {
                limpia_json_decimales($dato[$clave]);
                }
            }
        }
    }


// ============================================================================
// CLIENTES - consola nueva (_dsft). Independiente del legacy en funciones.php.
// ============================================================================

// Helper interno para indicador de ordenamiento (triangulo ASC/DESC).
function _ind_orden_cliente($campo, $orden_valido, $direccion_valida)
    {
    if($orden_valido != $campo)
        return "";
    return ($direccion_valida == "ASC") ? " &#9650;" : " &#9660;";
    }

// Lista el grid de clientes (HTML completo: thead + tbody + total).
function lista_clientes_dsft($campo_orden = "NOMBRECLIENTE", $direccion_orden = "ASC")
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Validar campo y direccion contra lista blanca.
    // NOMBREPAIS se ordena por el alias del LEFT JOIN con pais.
    $campos_permitidos = array(1=>"CODIGO", 2=>"NOMBRECLIENTE", 3=>"CORREOFACTURAS", 4=>"TELEFONO", 5=>"NOMBREPAIS", 6=>"ESTADO");
    $total_campos = count($campos_permitidos);
    $orden_valido = "NOMBRECLIENTE";
    for($c=1; $c<=$total_campos; $c++)
        {
        if($campos_permitidos[$c] == $campo_orden)
            {
            $orden_valido = $campo_orden;
            break;
            }
        }
    $direccion_valida = ($direccion_orden == "DESC") ? "DESC" : "ASC";

    $sql = "SELECT cliente.CODIGO         AS CODIGO,
        cliente.NOMBRECLIENTE  AS NOMBRECLIENTE,
        cliente.NOMBRECORTO    AS NOMBRECORTO,
        cliente.CORREOFACTURAS AS CORREOFACTURAS,
        cliente.TELEFONO       AS TELEFONO,
        cliente.CIUDAD         AS CIUDAD,
        pais.nombre_pais       AS NOMBREPAIS,
        cliente.ESTADO         AS ESTADO
        FROM cliente
        LEFT JOIN pais ON cliente.CODIGOPAIS = pais.codigo_pais
        WHERE cliente.ESTADO >= 0
        ORDER BY ".$orden_valido." ".$direccion_valida;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return '<div style="padding: 10px; color: #88010e;">Error SQL: '.htmlspecialchars(mysqli_error($link)).'</div>';
    $numero = mysqli_num_rows($resultado);

    $arreglo = array();
    for($i=0; $i<$numero; $i++)
        {
        $fila = mysqli_fetch_array($resultado);
        $arreglo[$i]['CODIGO']         = $fila['CODIGO'];
        $arreglo[$i]['NOMBRECLIENTE']  = $fila['NOMBRECLIENTE'];
        $arreglo[$i]['NOMBRECORTO']    = $fila['NOMBRECORTO'];
        $arreglo[$i]['CORREOFACTURAS'] = $fila['CORREOFACTURAS'];
        $arreglo[$i]['TELEFONO']       = $fila['TELEFONO'];
        $arreglo[$i]['CIUDAD']         = $fila['CIUDAD'];
        $arreglo[$i]['NOMBREPAIS']     = $fila['NOMBREPAIS'];
        $arreglo[$i]['ESTADO']         = $fila['ESTADO'];
        }

    // Indicadores de ordenamiento por columna.
    $ind_codigo   = _ind_orden_cliente("CODIGO",         $orden_valido, $direccion_valida);
    $ind_nombre   = _ind_orden_cliente("NOMBRECLIENTE",  $orden_valido, $direccion_valida);
    $ind_correo   = _ind_orden_cliente("CORREOFACTURAS", $orden_valido, $direccion_valida);
    $ind_telefono = _ind_orden_cliente("TELEFONO",       $orden_valido, $direccion_valida);
    $ind_pais     = _ind_orden_cliente("NOMBREPAIS",     $orden_valido, $direccion_valida);
    $ind_estado   = _ind_orden_cliente("ESTADO",         $orden_valido, $direccion_valida);

    $html  = '<table class="grid_clientes">';
    $html .= '<thead><tr>';
    $html .= '<th style="width: 5%; cursor: pointer;" onclick="ordenar_por(\'CODIGO\')">COD'.$ind_codigo.'</th>';
    $html .= '<th style="width: 30%; cursor: pointer;" onclick="ordenar_por(\'NOMBRECLIENTE\')">NOMBRE'.$ind_nombre.'</th>';
    $html .= '<th style="width: 20%; cursor: pointer;" onclick="ordenar_por(\'CORREOFACTURAS\')">MAIL FACT'.$ind_correo.'</th>';
    $html .= '<th style="width: 13%; cursor: pointer;" onclick="ordenar_por(\'TELEFONO\')">TELEFONO'.$ind_telefono.'</th>';
    $html .= '<th style="width: 12%; cursor: pointer;" onclick="ordenar_por(\'NOMBREPAIS\')">PAIS'.$ind_pais.'</th>';
    $html .= '<th style="width: 7%; cursor: pointer;" onclick="ordenar_por(\'ESTADO\')">EST'.$ind_estado.'</th>';
    $html .= '<th style="width: 13%;">OPC</th>';
    $html .= '</tr></thead>';
    $html .= '<tbody>';

    for($i=0; $i<$numero; $i++)
        {
        $codigo   = (int)$arreglo[$i]['CODIGO'];
        $nombre   = htmlspecialchars((string)$arreglo[$i]['NOMBRECLIENTE'], ENT_QUOTES, 'UTF-8');
        $correo   = htmlspecialchars((string)$arreglo[$i]['CORREOFACTURAS'], ENT_QUOTES, 'UTF-8');
        $telefono = htmlspecialchars((string)$arreglo[$i]['TELEFONO'], ENT_QUOTES, 'UTF-8');
        $pais     = htmlspecialchars((string)(isset($arreglo[$i]['NOMBREPAIS']) ? $arreglo[$i]['NOMBREPAIS'] : ''), ENT_QUOTES, 'UTF-8');
        $estado_n = (int)$arreglo[$i]['ESTADO'];
        if($estado_n == 1)
            $estado_label = '<span style="color: #2e7d32; font-weight: bold;">ACT</span>';
        else
            $estado_label = '<span style="color: #888;">INA</span>';

        $html .= '<tr class="grupo_cliente" id="id_grupo_cliente_'.$codigo.'">';
        $html .= '<td class="td_centro">'.$codigo.'</td>';
        $html .= '<td title="'.$nombre.'" onclick="devuelve_cliente('.$codigo.');"><strong>'.$nombre.'</strong></td>';
        $html .= '<td title="'.$correo.'" onclick="devuelve_cliente('.$codigo.');">'.$correo.'</td>';
        $html .= '<td onclick="devuelve_cliente('.$codigo.');">'.$telefono.'</td>';
        $html .= '<td onclick="devuelve_cliente('.$codigo.');">'.$pais.'</td>';
        $html .= '<td class="td_centro">'.$estado_label.'</td>';
        $html .= '<td class="td_opc">';
        $html .= '<a href="javascript: muestra_trazabilidad_cliente('.$codigo.');" title="Trazabilidad"><i class="icon-accessibility fg-teal"></i></a>';
        $html .= '<a href="javascript: devuelve_cliente('.$codigo.');" title="Editar"><i class="icon-pencil fg-brown"></i></a>';
        $html .= '<a href="javascript: elimina_cliente_dsft('.$codigo.');" title="Eliminar"><i class="icon-cancel fg-darkRed"></i></a>';
        $html .= '</td>';
        $html .= '</tr>';
        }

    $html .= '</tbody></table>';
    $html .= '<div style="text-align: right; font-size: 11px; color: #666; padding: 5px;">Total: '.$numero.' registros</div>';
    return $html;
    }

// Devuelve un cliente como JSON para llenar el formulario.
function devuelve_cliente_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo == 0)
        return json_encode(array("ERROR" => "Codigo invalido"));

    $sql = "SELECT CODIGO, NOMBRECLIENTE, NOMBRECORTO, CORREOFACTURAS, CORREOESTADOSCUENTA,
        TELEFONO, DIRECCION, CIUDAD, CODIGOPAIS, OBSERVACIONES,
        DATOSBANCARIOS AS DATOSBANCARIOS, ESTADO
        FROM cliente
        WHERE CODIGO = ".$codigo;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return json_encode(array("ERROR" => "Cliente no encontrado"));

    $fila = mysqli_fetch_array($resultado);
    $respuesta = array();
    $respuesta['CODIGO']              = $fila['CODIGO'];
    $respuesta['NOMBRECLIENTE']       = $fila['NOMBRECLIENTE'];
    $respuesta['NOMBRECORTO']         = $fila['NOMBRECORTO'];
    $respuesta['CORREOFACTURAS']      = $fila['CORREOFACTURAS'];
    $respuesta['CORREOESTADOSCUENTA'] = $fila['CORREOESTADOSCUENTA'];
    $respuesta['TELEFONO']            = $fila['TELEFONO'];
    $respuesta['DIRECCION']           = $fila['DIRECCION'];
    $respuesta['CIUDAD']              = $fila['CIUDAD'];
    $respuesta['CODIGOPAIS']          = $fila['CODIGOPAIS'];
    $respuesta['OBSERVACIONES']       = $fila['OBSERVACIONES'];
    $respuesta['DATOSBANCARIOS']      = $fila['DATOSBANCARIOS'];
    $respuesta['ESTADO']              = $fila['ESTADO'];

    return json_encode($respuesta, JSON_UNESCAPED_UNICODE);
    }

// INSERT si $codigo == 0, UPDATE si > 0. Eliminacion logica via ESTADO = -1.
function graba_cliente_dsft($codigo, $nombrecliente, $nombrecorto, $correofacturas, $correoestadoscuenta, $telefono, $direccion, $ciudad, $observaciones, $estado, $codigo_usuario, $codigopais, $datos_bancarios)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Validacion identica al cliente JS.
    $nombrecliente = strtoupper(trim((string)$nombrecliente));
    if($nombrecliente == "")
        return "Por favor ingrese el NOMBRE del cliente";

    $codigo         = (int)$codigo;
    $codigo_usuario = (int)$codigo_usuario;
    $estado         = (int)$estado;
    $codigopais     = (int)$codigopais;
    $valor_codigopais = ($codigopais == 0) ? "NULL" : $codigopais;

    // Escape de strings (sobrescribir misma variable).
    $nombrecliente       = mysqli_real_escape_string($link, $nombrecliente);
    $nombrecorto         = mysqli_real_escape_string($link, strtoupper(trim((string)$nombrecorto)));
    $correofacturas      = mysqli_real_escape_string($link, trim((string)$correofacturas));
    $correoestadoscuenta = mysqli_real_escape_string($link, trim((string)$correoestadoscuenta));
    $telefono            = mysqli_real_escape_string($link, trim((string)$telefono));
    $direccion           = mysqli_real_escape_string($link, strtoupper(trim((string)$direccion)));
    $ciudad              = mysqli_real_escape_string($link, strtoupper(trim((string)$ciudad)));
    $observaciones       = mysqli_real_escape_string($link, strtoupper(trim((string)$observaciones)));
    $datos_bancarios_esc = mysqli_real_escape_string($link, strtoupper(trim((string)$datos_bancarios)));

    if($codigo == 0)
        {
        $sql = "INSERT INTO cliente (
            CODIGO, NOMBRECLIENTE, NOMBRECORTO, CORREOFACTURAS, CORREOESTADOSCUENTA,
            TELEFONO, DIRECCION, CIUDAD, CODIGOPAIS, OBSERVACIONES, DATOSBANCARIOS,
            ESTADO, CODIGOUSUARIOREGISTRA, FECHAREGISTRO
        ) VALUES (
            0, '".$nombrecliente."', '".$nombrecorto."', '".$correofacturas."', '".$correoestadoscuenta."',
            '".$telefono."', '".$direccion."', '".$ciudad."', ".$valor_codigopais.", '".$observaciones."', '".$datos_bancarios_esc."',
            ".$estado.", ".$codigo_usuario.", NOW()
        )";
        }
    else
        {
        $sql = "UPDATE cliente SET
            NOMBRECLIENTE       = '".$nombrecliente."',
            NOMBRECORTO         = '".$nombrecorto."',
            CORREOFACTURAS      = '".$correofacturas."',
            CORREOESTADOSCUENTA = '".$correoestadoscuenta."',
            TELEFONO            = '".$telefono."',
            DIRECCION           = '".$direccion."',
            CIUDAD              = '".$ciudad."',
            CODIGOPAIS          = ".$valor_codigopais.",
            OBSERVACIONES       = '".$observaciones."',
            DATOSBANCARIOS      = '".$datos_bancarios_esc."',
            ESTADO              = ".$estado.",
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            FECHAMODIFICACION   = NOW()
            WHERE CODIGO = ".$codigo;
        }

    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }

// Eliminacion logica: ESTADO = -1. NO hace DELETE fisico.
function elimina_cliente_dsft($codigo, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo         = (int)$codigo;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo == 0)
        return "Codigo invalido";

    $sql = "UPDATE cliente SET
        ESTADO              = -1,
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION   = NOW()
        WHERE CODIGO = ".$codigo;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }

// Devuelve HTML formateado con la trazabilidad (quien registro/modifico, cuando).
function trazabilidad_cliente_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo == 0)
        return "Codigo invalido";

    $sql = "SELECT CODIGO, NOMBRECLIENTE,
        CODIGOUSUARIOREGISTRA, FECHAREGISTRO,
        CODIGOUSUARIOMODIFICA, FECHAMODIFICACION
        FROM cliente WHERE CODIGO = ".$codigo;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return "Cliente no encontrado";

    $fila = mysqli_fetch_array($resultado);

    $usuario_reg = (isset($fila['CODIGOUSUARIOREGISTRA']) && $fila['CODIGOUSUARIOREGISTRA'] !== null) ? $fila['CODIGOUSUARIOREGISTRA'] : "N/A";
    $fecha_reg   = (isset($fila['FECHAREGISTRO'])         && $fila['FECHAREGISTRO']         !== null) ? $fila['FECHAREGISTRO']         : "N/A";
    $usuario_mod = (isset($fila['CODIGOUSUARIOMODIFICA']) && $fila['CODIGOUSUARIOMODIFICA'] !== null) ? $fila['CODIGOUSUARIOMODIFICA'] : "N/A";
    $fecha_mod   = (isset($fila['FECHAMODIFICACION'])     && $fila['FECHAMODIFICACION']     !== null) ? $fila['FECHAMODIFICACION']     : "N/A";

    $html  = '<div style="font-size: 12px; line-height: 1.7;">';
    $html .= '<b>Cliente:</b> ('.$fila['CODIGO'].') '.htmlspecialchars((string)$fila['NOMBRECLIENTE'], ENT_QUOTES, 'UTF-8').'<br><br>';
    $html .= '<b>Registrado por usuario:</b> '.htmlspecialchars((string)$usuario_reg, ENT_QUOTES, 'UTF-8').'<br>';
    $html .= '<b>Fecha registro:</b> '.htmlspecialchars((string)$fecha_reg, ENT_QUOTES, 'UTF-8').'<br><br>';
    $html .= '<b>Ultima modificacion por usuario:</b> '.htmlspecialchars((string)$usuario_mod, ENT_QUOTES, 'UTF-8').'<br>';
    $html .= '<b>Fecha modificacion:</b> '.htmlspecialchars((string)$fecha_mod, ENT_QUOTES, 'UTF-8').'<br>';
    $html .= '</div>';
    return $html;
    }


// ============================================================================
// TRUCKS - consola nueva (_dsft).
// ============================================================================

// Helper interno para indicador de ordenamiento (triangulo ASC/DESC).
function _ind_orden_truck($campo, $orden_valido, $direccion_valida)
    {
    if($orden_valido != $campo)
        return "";
    return ($direccion_valida == "ASC") ? " &#9650;" : " &#9660;";
    }

// Lista el grid de trucks (HTML completo: thead + tbody + total).
function lista_trucks_dsft($campo_orden = "NOMBRETRUCK", $direccion_orden = "ASC")
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Validar campo y direccion contra lista blanca.
    $campos_permitidos = array(1=>"CODIGO", 2=>"NOMBRETRUCK", 3=>"CORREOTRUCK", 4=>"TELEFONO", 5=>"ESTADO");
    $total_campos = count($campos_permitidos);
    $orden_valido = "NOMBRETRUCK";
    for($c=1; $c<=$total_campos; $c++)
        {
        if($campos_permitidos[$c] == $campo_orden)
            {
            $orden_valido = $campo_orden;
            break;
            }
        }
    $direccion_valida = ($direccion_orden == "DESC") ? "DESC" : "ASC";

    $sql = "SELECT CODIGO, NOMBRETRUCK, CORREOTRUCK, TELEFONO, ESTADO
        FROM truck
        WHERE ESTADO >= 0
        ORDER BY ".$orden_valido." ".$direccion_valida;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return '<div style="padding: 10px; color: #88010e;">Error SQL: '.htmlspecialchars(mysqli_error($link)).'</div>';
    $numero = mysqli_num_rows($resultado);

    $arreglo = array();
    for($i=0; $i<$numero; $i++)
        {
        $fila = mysqli_fetch_array($resultado);
        $arreglo[$i]['CODIGO']      = $fila['CODIGO'];
        $arreglo[$i]['NOMBRETRUCK'] = $fila['NOMBRETRUCK'];
        $arreglo[$i]['CORREOTRUCK'] = $fila['CORREOTRUCK'];
        $arreglo[$i]['TELEFONO']    = $fila['TELEFONO'];
        $arreglo[$i]['ESTADO']      = $fila['ESTADO'];
        }

    // Indicadores de ordenamiento por columna.
    $ind_codigo   = _ind_orden_truck("CODIGO",      $orden_valido, $direccion_valida);
    $ind_nombre   = _ind_orden_truck("NOMBRETRUCK", $orden_valido, $direccion_valida);
    $ind_correo   = _ind_orden_truck("CORREOTRUCK", $orden_valido, $direccion_valida);
    $ind_telefono = _ind_orden_truck("TELEFONO",    $orden_valido, $direccion_valida);
    $ind_estado   = _ind_orden_truck("ESTADO",      $orden_valido, $direccion_valida);

    $html  = '<table class="grid_trucks">';
    $html .= '<thead><tr>';
    $html .= '<th style="width: 6%; cursor: pointer;" onclick="ordenar_por(\'CODIGO\')">COD'.$ind_codigo.'</th>';
    $html .= '<th style="width: 30%; cursor: pointer;" onclick="ordenar_por(\'NOMBRETRUCK\')">NOMBRE'.$ind_nombre.'</th>';
    $html .= '<th style="width: 25%; cursor: pointer;" onclick="ordenar_por(\'CORREOTRUCK\')">CORREO'.$ind_correo.'</th>';
    $html .= '<th style="width: 15%; cursor: pointer;" onclick="ordenar_por(\'TELEFONO\')">TELEFONO'.$ind_telefono.'</th>';
    $html .= '<th style="width: 8%; cursor: pointer;" onclick="ordenar_por(\'ESTADO\')">EST'.$ind_estado.'</th>';
    $html .= '<th style="width: 16%;">OPC</th>';
    $html .= '</tr></thead>';
    $html .= '<tbody>';

    for($i=0; $i<$numero; $i++)
        {
        $codigo   = (int)$arreglo[$i]['CODIGO'];
        $nombre   = htmlspecialchars((string)$arreglo[$i]['NOMBRETRUCK'], ENT_QUOTES, 'UTF-8');
        $correo   = htmlspecialchars((string)$arreglo[$i]['CORREOTRUCK'], ENT_QUOTES, 'UTF-8');
        $telefono = htmlspecialchars((string)$arreglo[$i]['TELEFONO'], ENT_QUOTES, 'UTF-8');
        $estado_n = (int)$arreglo[$i]['ESTADO'];
        if($estado_n == 1)
            $estado_label = '<span style="color: #2e7d32; font-weight: bold;">ACT</span>';
        else
            $estado_label = '<span style="color: #888;">INA</span>';

        $html .= '<tr class="grupo_truck" id="id_grupo_truck_'.$codigo.'">';
        $html .= '<td class="td_centro">'.$codigo.'</td>';
        $html .= '<td title="'.$nombre.'" onclick="devuelve_truck('.$codigo.');"><strong>'.$nombre.'</strong></td>';
        $html .= '<td title="'.$correo.'" onclick="devuelve_truck('.$codigo.');">'.$correo.'</td>';
        $html .= '<td onclick="devuelve_truck('.$codigo.');">'.$telefono.'</td>';
        $html .= '<td class="td_centro">'.$estado_label.'</td>';
        $html .= '<td class="td_opc">';
        $html .= '<a href="javascript: muestra_trazabilidad_truck('.$codigo.');" title="Trazabilidad"><i class="icon-accessibility fg-teal"></i></a>';
        $html .= '<a href="javascript: devuelve_truck('.$codigo.');" title="Editar"><i class="icon-pencil fg-brown"></i></a>';
        $html .= '<a href="javascript: elimina_truck_dsft('.$codigo.');" title="Eliminar"><i class="icon-cancel fg-darkRed"></i></a>';
        $html .= '</td>';
        $html .= '</tr>';
        }

    $html .= '</tbody></table>';
    $html .= '<div style="text-align: right; font-size: 11px; color: #666; padding: 5px;">Total: '.$numero.' registros</div>';
    return $html;
    }

// Devuelve un truck como JSON para llenar el formulario.
function devuelve_truck_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo == 0)
        return json_encode(array("ERROR" => "Codigo invalido"));

    $sql = "SELECT CODIGO, NOMBRETRUCK, CORREOTRUCK, TELEFONO, OBSERVACIONES, ESTADO
        FROM truck
        WHERE CODIGO = ".$codigo;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return json_encode(array("ERROR" => "Truck no encontrado"));

    $fila = mysqli_fetch_array($resultado);
    $respuesta = array();
    $respuesta['CODIGO']        = $fila['CODIGO'];
    $respuesta['NOMBRETRUCK']   = $fila['NOMBRETRUCK'];
    $respuesta['CORREOTRUCK']   = $fila['CORREOTRUCK'];
    $respuesta['TELEFONO']      = $fila['TELEFONO'];
    $respuesta['OBSERVACIONES'] = $fila['OBSERVACIONES'];
    $respuesta['ESTADO']        = $fila['ESTADO'];

    return json_encode($respuesta, JSON_UNESCAPED_UNICODE);
    }

// INSERT si $codigo == 0, UPDATE si > 0.
function graba_truck_dsft($codigo, $nombretruck, $correotruck, $telefono, $observaciones, $estado, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Validacion identica al cliente JS.
    $nombretruck = strtoupper(trim((string)$nombretruck));
    if($nombretruck == "")
        return "Por favor ingrese el NOMBRE del truck";

    $codigo         = (int)$codigo;
    $codigo_usuario = (int)$codigo_usuario;
    $estado         = (int)$estado;

    // Escape de strings (sobrescribir misma variable).
    $nombretruck   = mysqli_real_escape_string($link, $nombretruck);
    $correotruck   = mysqli_real_escape_string($link, trim((string)$correotruck));
    $telefono      = mysqli_real_escape_string($link, trim((string)$telefono));
    $observaciones = mysqli_real_escape_string($link, strtoupper(trim((string)$observaciones)));

    if($codigo == 0)
        {
        $sql = "INSERT INTO truck (
            CODIGO, NOMBRETRUCK, CORREOTRUCK, TELEFONO, OBSERVACIONES,
            ESTADO, CODIGOUSUARIOREGISTRA, FECHAREGISTRO
        ) VALUES (
            0, '".$nombretruck."', '".$correotruck."', '".$telefono."', '".$observaciones."',
            ".$estado.", ".$codigo_usuario.", NOW()
        )";
        }
    else
        {
        $sql = "UPDATE truck SET
            NOMBRETRUCK         = '".$nombretruck."',
            CORREOTRUCK         = '".$correotruck."',
            TELEFONO            = '".$telefono."',
            OBSERVACIONES       = '".$observaciones."',
            ESTADO              = ".$estado.",
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            FECHAMODIFICACION   = NOW()
            WHERE CODIGO = ".$codigo;
        }

    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }

// Eliminacion logica: ESTADO = -1. NO hace DELETE fisico.
function elimina_truck_dsft($codigo, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo         = (int)$codigo;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo == 0)
        return "Codigo invalido";

    $sql = "UPDATE truck SET
        ESTADO              = -1,
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION   = NOW()
        WHERE CODIGO = ".$codigo;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }

// Devuelve HTML formateado con la trazabilidad (quien registro/modifico, cuando).
function trazabilidad_truck_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo == 0)
        return "Codigo invalido";

    $sql = "SELECT CODIGO, NOMBRETRUCK,
        CODIGOUSUARIOREGISTRA, FECHAREGISTRO,
        CODIGOUSUARIOMODIFICA, FECHAMODIFICACION
        FROM truck WHERE CODIGO = ".$codigo;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return "Truck no encontrado";

    $fila = mysqli_fetch_array($resultado);

    $usuario_reg = (isset($fila['CODIGOUSUARIOREGISTRA']) && $fila['CODIGOUSUARIOREGISTRA'] !== null) ? $fila['CODIGOUSUARIOREGISTRA'] : "N/A";
    $fecha_reg   = (isset($fila['FECHAREGISTRO'])         && $fila['FECHAREGISTRO']         !== null) ? $fila['FECHAREGISTRO']         : "N/A";
    $usuario_mod = (isset($fila['CODIGOUSUARIOMODIFICA']) && $fila['CODIGOUSUARIOMODIFICA'] !== null) ? $fila['CODIGOUSUARIOMODIFICA'] : "N/A";
    $fecha_mod   = (isset($fila['FECHAMODIFICACION'])     && $fila['FECHAMODIFICACION']     !== null) ? $fila['FECHAMODIFICACION']     : "N/A";

    $html  = '<div style="font-size: 12px; line-height: 1.7;">';
    $html .= '<b>Truck:</b> ('.$fila['CODIGO'].') '.htmlspecialchars((string)$fila['NOMBRETRUCK'], ENT_QUOTES, 'UTF-8').'<br><br>';
    $html .= '<b>Registrado por usuario:</b> '.htmlspecialchars((string)$usuario_reg, ENT_QUOTES, 'UTF-8').'<br>';
    $html .= '<b>Fecha registro:</b> '.htmlspecialchars((string)$fecha_reg, ENT_QUOTES, 'UTF-8').'<br><br>';
    $html .= '<b>Ultima modificacion por usuario:</b> '.htmlspecialchars((string)$usuario_mod, ENT_QUOTES, 'UTF-8').'<br>';
    $html .= '<b>Fecha modificacion:</b> '.htmlspecialchars((string)$fecha_mod, ENT_QUOTES, 'UTF-8').'<br>';
    $html .= '</div>';
    return $html;
    }


// ============================================================================
// MARCACIONES - consola nueva (_dsft). LEFT JOIN a cliente y truck.
// ============================================================================

// Helper interno para indicador de ordenamiento (triangulo ASC/DESC).
function _ind_orden_marcacion($campo, $orden_valido, $direccion_valida)
    {
    if($orden_valido != $campo)
        return "";
    return ($direccion_valida == "ASC") ? " &#9650;" : " &#9660;";
    }

// Lista el grid de marcaciones (HTML completo: thead + tbody + total).
function lista_marcaciones_dsft($campo_orden = "NOMBREMARCACION", $direccion_orden = "ASC")
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Validar campo y direccion contra lista blanca.
    // NOMBRECLIENTE y NOMBRETRUCK se ordenan por los alias del LEFT JOIN.
    $campos_permitidos = array(1=>"CODIGO", 2=>"NOMBREMARCACION", 3=>"NOMBRECLIENTE", 4=>"NOMBRETRUCK", 5=>"ESTADO");
    $total_campos = count($campos_permitidos);
    $orden_valido = "NOMBREMARCACION";
    for($c=1; $c<=$total_campos; $c++)
        {
        if($campos_permitidos[$c] == $campo_orden)
            {
            $orden_valido = $campo_orden;
            break;
            }
        }
    $direccion_valida = ($direccion_orden == "DESC") ? "DESC" : "ASC";

    // Mapear el alias logico a la columna real en el ORDER BY.
    $map_orden = array(
        "CODIGO"          => "m.CODIGO",
        "NOMBREMARCACION" => "m.NOMBREMARCACION",
        "NOMBRECLIENTE"   => "c.NOMBRECLIENTE",
        "NOMBRETRUCK"     => "t.NOMBRETRUCK",
        "ESTADO"          => "m.ESTADO",
        );
    $columna_order_by = $map_orden[$orden_valido];

    $sql = "SELECT m.CODIGO          AS CODIGO,
        m.NOMBREMARCACION AS NOMBREMARCACION,
        m.CODIGOCLIENTE   AS CODIGOCLIENTE,
        m.CODIGOTRUCK     AS CODIGOTRUCK,
        m.ESTADO          AS ESTADO,
        c.NOMBRECLIENTE   AS NOMBRECLIENTE,
        t.NOMBRETRUCK     AS NOMBRETRUCK
        FROM marcacion m
        LEFT JOIN cliente c ON m.CODIGOCLIENTE = c.CODIGO
        LEFT JOIN truck   t ON m.CODIGOTRUCK   = t.CODIGO
        WHERE m.ESTADO >= 0
        ORDER BY ".$columna_order_by." ".$direccion_valida;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return '<div style="padding: 10px; color: #88010e;">Error SQL: '.htmlspecialchars(mysqli_error($link)).'</div>';
    $numero = mysqli_num_rows($resultado);

    $arreglo = array();
    for($i=0; $i<$numero; $i++)
        {
        $fila = mysqli_fetch_array($resultado);
        $arreglo[$i]['CODIGO']          = $fila['CODIGO'];
        $arreglo[$i]['NOMBREMARCACION'] = $fila['NOMBREMARCACION'];
        $arreglo[$i]['NOMBRECLIENTE']   = $fila['NOMBRECLIENTE'];
        $arreglo[$i]['NOMBRETRUCK']     = $fila['NOMBRETRUCK'];
        $arreglo[$i]['ESTADO']          = $fila['ESTADO'];
        }

    // Indicadores de ordenamiento por columna.
    $ind_codigo     = _ind_orden_marcacion("CODIGO",          $orden_valido, $direccion_valida);
    $ind_marcacion  = _ind_orden_marcacion("NOMBREMARCACION", $orden_valido, $direccion_valida);
    $ind_cliente    = _ind_orden_marcacion("NOMBRECLIENTE",   $orden_valido, $direccion_valida);
    $ind_truck      = _ind_orden_marcacion("NOMBRETRUCK",     $orden_valido, $direccion_valida);
    $ind_estado     = _ind_orden_marcacion("ESTADO",          $orden_valido, $direccion_valida);

    $html  = '<table class="grid_marcaciones">';
    $html .= '<thead><tr>';
    $html .= '<th style="width: 5%; cursor: pointer;" onclick="ordenar_por(\'CODIGO\')">COD'.$ind_codigo.'</th>';
    $html .= '<th style="width: 25%; cursor: pointer;" onclick="ordenar_por(\'NOMBREMARCACION\')">MARCACION'.$ind_marcacion.'</th>';
    $html .= '<th style="width: 25%; cursor: pointer;" onclick="ordenar_por(\'NOMBRECLIENTE\')">CLIENTE'.$ind_cliente.'</th>';
    $html .= '<th style="width: 20%; cursor: pointer;" onclick="ordenar_por(\'NOMBRETRUCK\')">TRUCK'.$ind_truck.'</th>';
    $html .= '<th style="width: 8%; cursor: pointer;" onclick="ordenar_por(\'ESTADO\')">EST'.$ind_estado.'</th>';
    $html .= '<th style="width: 17%;">OPC</th>';
    $html .= '</tr></thead>';
    $html .= '<tbody>';

    for($i=0; $i<$numero; $i++)
        {
        $codigo    = (int)$arreglo[$i]['CODIGO'];
        $marcacion = htmlspecialchars((string)$arreglo[$i]['NOMBREMARCACION'], ENT_QUOTES, 'UTF-8');
        $cliente   = htmlspecialchars((string)(isset($arreglo[$i]['NOMBRECLIENTE']) ? $arreglo[$i]['NOMBRECLIENTE'] : ''), ENT_QUOTES, 'UTF-8');
        $truck     = htmlspecialchars((string)(isset($arreglo[$i]['NOMBRETRUCK'])   ? $arreglo[$i]['NOMBRETRUCK']   : ''), ENT_QUOTES, 'UTF-8');
        $estado_n  = (int)$arreglo[$i]['ESTADO'];
        if($estado_n == 1)
            $estado_label = '<span style="color: #2e7d32; font-weight: bold;">ACT</span>';
        else
            $estado_label = '<span style="color: #888;">INA</span>';

        $html .= '<tr class="grupo_marcacion" id="id_grupo_marcacion_'.$codigo.'">';
        $html .= '<td class="td_centro">'.$codigo.'</td>';
        $html .= '<td title="'.$marcacion.'" onclick="devuelve_marcacion('.$codigo.');"><strong>'.$marcacion.'</strong></td>';
        $html .= '<td title="'.$cliente.'" onclick="devuelve_marcacion('.$codigo.');">'.$cliente.'</td>';
        $html .= '<td title="'.$truck.'" onclick="devuelve_marcacion('.$codigo.');">'.$truck.'</td>';
        $html .= '<td class="td_centro">'.$estado_label.'</td>';
        $html .= '<td class="td_opc">';
        $html .= '<a href="javascript: muestra_trazabilidad_marcacion('.$codigo.');" title="Trazabilidad"><i class="icon-accessibility fg-teal"></i></a>';
        $html .= '<a href="javascript: devuelve_marcacion('.$codigo.');" title="Editar"><i class="icon-pencil fg-brown"></i></a>';
        $html .= '<a href="javascript: elimina_marcacion_dsft('.$codigo.');" title="Eliminar"><i class="icon-cancel fg-darkRed"></i></a>';
        $html .= '</td>';
        $html .= '</tr>';
        }

    $html .= '</tbody></table>';
    $html .= '<div style="text-align: right; font-size: 11px; color: #666; padding: 5px;">Total: '.$numero.' registros</div>';
    return $html;
    }

// Devuelve una marcacion como JSON para llenar el formulario.
function devuelve_marcacion_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo == 0)
        return json_encode(array("ERROR" => "Codigo invalido"));

    $sql = "SELECT CODIGO AS CODIGO,
        NOMBREMARCACION AS NOMBREMARCACION,
        CODIGOCLIENTE AS CODIGOCLIENTE,
        CODIGOTRUCK AS CODIGOTRUCK,
        OBSERVACIONES AS OBSERVACIONES,
        PORCENTAJECOMISION AS PORCENTAJECOMISION,
        RANGOINVOICE AS RANGOINVOICE,
        DATOSBANCARIOS AS DATOSBANCARIOS,
        CORREOFACTURACION AS CORREOFACTURACION,
        CORREOPACKING AS CORREOPACKING,
        CODIGOCOMISIONISTA AS CODIGOCOMISIONISTA,
        PORCENTAJECOMISIONISTA AS PORCENTAJECOMISIONISTA,
        ESTADO AS ESTADO
        FROM marcacion
        WHERE CODIGO = ".$codigo;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return json_encode(array("ERROR" => "Marcacion no encontrada"));

    $fila = mysqli_fetch_array($resultado);
    $respuesta = array();
    $respuesta['CODIGO']             = $fila['CODIGO'];
    $respuesta['NOMBREMARCACION']    = $fila['NOMBREMARCACION'];
    $respuesta['CODIGOCLIENTE']      = $fila['CODIGOCLIENTE'];
    $respuesta['CODIGOTRUCK']        = $fila['CODIGOTRUCK'];
    $respuesta['OBSERVACIONES']      = $fila['OBSERVACIONES'];
    $respuesta['PORCENTAJECOMISION'] = $fila['PORCENTAJECOMISION'];
    $respuesta['RANGOINVOICE']       = $fila['RANGOINVOICE'];
    $respuesta['DATOSBANCARIOS']     = $fila['DATOSBANCARIOS'];
    // #082: correos del invoice y del packing, y el comisionista.
    $respuesta['CORREOFACTURACION']      = $fila['CORREOFACTURACION'];
    $respuesta['CORREOPACKING']          = $fila['CORREOPACKING'];
    $respuesta['CODIGOCOMISIONISTA']     = $fila['CODIGOCOMISIONISTA'];
    $respuesta['PORCENTAJECOMISIONISTA'] = $fila['PORCENTAJECOMISIONISTA'];
    $respuesta['ESTADO']             = $fila['ESTADO'];

    return json_encode($respuesta, JSON_UNESCAPED_UNICODE);
    }

// INSERT si $codigo == 0, UPDATE si > 0. CODIGOTRUCK: 0 se guarda como NULL.
// #082: CORREO FACTURACION y CORREO PACKING (uno o varios correos, todos
// validos; vacio = NULL), COMISIONISTA (proveedor de tipo COMISIONISTA; el que
// ya tenia la marcacion se conserva aunque ya no sea de ese tipo) y su % (de 0
// a 100 con 2 decimales, obligatorio con comisionista; sin comisionista,
// NULL). El comisionista no toca PORCENTAJECOMISION ni el invoice.
function graba_marcacion_dsft($codigo, $nombremarcacion, $codigocliente, $codigotruck, $observaciones, $estado, $codigo_usuario, $porcentaje_comision, $rango_invoice, $datos_bancarios, $correo_facturacion = "", $correo_packing = "", $codigo_comisionista = 0, $porcentaje_comisionista = "")
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Validacion identica al cliente JS.
    $nombremarcacion = strtoupper(trim((string)$nombremarcacion));
    if($nombremarcacion == "")
        return "Por favor ingrese la MARCACION";

    $codigo         = (int)$codigo;
    $codigo_usuario = (int)$codigo_usuario;
    $estado         = (int)$estado;
    $codigocliente  = (int)$codigocliente;
    $codigotruck    = (int)$codigotruck;

    if($codigocliente <= 0)
        return "Por favor seleccione el CLIENTE";

    $valor_codigotruck = ($codigotruck == 0) ? "NULL" : $codigotruck;

    // #082: correos (mismos mensajes que la consola).
    $correos_facturacion = correos_campo_marcacion_dsft($correo_facturacion, "CORREO FACTURACIÓN");
    if($correos_facturacion["ERROR"] != "")
        return $correos_facturacion["ERROR"];
    $correos_packing = correos_campo_marcacion_dsft($correo_packing, "CORREO PACKING");
    if($correos_packing["ERROR"] != "")
        return $correos_packing["ERROR"];
    $valor_correo_facturacion = ($correos_facturacion["TEXTO"] == "") ? "NULL" : "'".mysqli_real_escape_string($link, $correos_facturacion["TEXTO"])."'";
    $valor_correo_packing     = ($correos_packing["TEXTO"] == "") ? "NULL" : "'".mysqli_real_escape_string($link, $correos_packing["TEXTO"])."'";

    // #082: comisionista y su %.
    $codigo_comisionista = (int)$codigo_comisionista;
    $valor_comisionista  = "NULL";
    $valor_porcentaje_comisionista = "NULL";
    if($codigo_comisionista > 0)
        {
        $comisionista_actual = 0;
        if($codigo > 0)
            {
            $resultado_actual = mysqli_query($link, "SELECT CODIGOCOMISIONISTA AS CODIGOCOMISIONISTA FROM marcacion WHERE CODIGO = ".$codigo);
            if(!$resultado_actual)
                {
                error_log("graba_marcacion_dsft (comisionista actual): ".mysqli_error($link));
                return "No se pudo grabar la marcación";
                }
            if(mysqli_num_rows($resultado_actual) > 0)
                {
                $fila_actual = mysqli_fetch_assoc($resultado_actual);
                $comisionista_actual = (int)$fila_actual["CODIGOCOMISIONISTA"];
                }
            }
        // El que ya tenia se conserva; uno nuevo tiene que ser COMISIONISTA.
        if($codigo_comisionista != $comisionista_actual)
            {
            $es_comisionista = es_comisionista_dsft($codigo_comisionista);
            if($es_comisionista === null)
                return "No se pudo grabar la marcación";
            if(!$es_comisionista)
                return "El COMISIONISTA elegido no es un proveedor de tipo COMISIONISTA";
            }
        $porcentaje_comisionista = trim((string)$porcentaje_comisionista);
        if($porcentaje_comisionista == "")
            return "Por favor ingrese el % COMISIONISTA";
        if(!preg_match('/^[0-9]{1,3}(\.[0-9]{1,2})?$/', $porcentaje_comisionista) || (float)$porcentaje_comisionista > 100)
            return "El % COMISIONISTA debe estar entre 0 y 100, con hasta 2 decimales";
        $valor_comisionista = $codigo_comisionista;
        $valor_porcentaje_comisionista = number_format((float)$porcentaje_comisionista, 2, ".", "");
        }

    // Campos nuevos del invoice: % comision, rango de numeracion y datos
    // bancarios. Vacio o 0 -> NULL en la BD.
    $valor_porcentaje      = ($porcentaje_comision == "" || $porcentaje_comision == "0") ? "NULL" : (float)$porcentaje_comision;
    $valor_rango           = ($rango_invoice == "" || $rango_invoice == "0") ? "NULL" : (int)$rango_invoice;
    $datos_bancarios       = mysqli_real_escape_string($link, strtoupper(trim((string)$datos_bancarios)));
    $valor_datos_bancarios = ($datos_bancarios == "") ? "NULL" : "'".$datos_bancarios."'";

    // Escape de strings (sobrescribir misma variable).
    $nombremarcacion = mysqli_real_escape_string($link, $nombremarcacion);
    $observaciones   = mysqli_real_escape_string($link, strtoupper(trim((string)$observaciones)));

    if($codigo == 0)
        {
        $sql = "INSERT INTO marcacion (
            CODIGO, NOMBREMARCACION, CODIGOCLIENTE, CODIGOTRUCK, OBSERVACIONES,
            PORCENTAJECOMISION, RANGOINVOICE, DATOSBANCARIOS,
            CORREOFACTURACION, CORREOPACKING, CODIGOCOMISIONISTA, PORCENTAJECOMISIONISTA,
            ESTADO, CODIGOUSUARIOREGISTRA, FECHAREGISTRO
        ) VALUES (
            0, '".$nombremarcacion."', ".$codigocliente.", ".$valor_codigotruck.", '".$observaciones."',
            ".$valor_porcentaje.", ".$valor_rango.", ".$valor_datos_bancarios.",
            ".$valor_correo_facturacion.", ".$valor_correo_packing.", ".$valor_comisionista.", ".$valor_porcentaje_comisionista.",
            ".$estado.", ".$codigo_usuario.", NOW()
        )";
        }
    else
        {
        $sql = "UPDATE marcacion SET
            NOMBREMARCACION       = '".$nombremarcacion."',
            CODIGOCLIENTE         = ".$codigocliente.",
            CODIGOTRUCK           = ".$valor_codigotruck.",
            OBSERVACIONES         = '".$observaciones."',
            PORCENTAJECOMISION    = ".$valor_porcentaje.",
            RANGOINVOICE          = ".$valor_rango.",
            DATOSBANCARIOS        = ".$valor_datos_bancarios.",
            CORREOFACTURACION     = ".$valor_correo_facturacion.",
            CORREOPACKING         = ".$valor_correo_packing.",
            CODIGOCOMISIONISTA    = ".$valor_comisionista.",
            PORCENTAJECOMISIONISTA = ".$valor_porcentaje_comisionista.",
            ESTADO                = ".$estado.",
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            FECHAMODIFICACION     = NOW()
            WHERE CODIGO = ".$codigo;
        }

    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }

// #082: un campo de correos de la marcacion (CORREO FACTURACION o CORREO
// PACKING) para grabar: todos tienen que ser validos (si no, avisa cuales).
// Devuelve array("TEXTO" => los correos validos sin repetir, separados por
// ", " ("" si no hay ninguno: se graba NULL), "ERROR" => "" o el aviso).
function correos_campo_marcacion_dsft($texto, $etiqueta)
    {
    $correos = parsear_correos_dsft($texto);
    if(count($correos["INVALIDOS"]) == 1)
        return array("TEXTO" => "", "ERROR" => $etiqueta.": \"".$correos["INVALIDOS"][0]."\" no es un correo válido");
    if(count($correos["INVALIDOS"]) > 1)
        return array("TEXTO" => "", "ERROR" => $etiqueta.": no son correos válidos: \"".implode("\", \"", $correos["INVALIDOS"])."\"");
    $texto_final = implode(", ", $correos["VALIDOS"]);
    if(largo_texto_dsft($texto_final) > 500)
        return array("TEXTO" => "", "ERROR" => $etiqueta.": máximo 500 caracteres");
    return array("TEXTO" => $texto_final, "ERROR" => "");
    }

// #082: codigos de tipo_proveedor llamados COMISIONISTA (se buscan por el
// nombre, sin importar mayusculas ni espacios; no se fija el codigo). Es una
// subconsulta para usar en un IN (...).
function sql_tipos_comisionista_dsft()
    {
    return "SELECT codigo_tipo_proveedor FROM tipo_proveedor WHERE UPPER(TRIM(nombre_tipo_proveedor)) = 'COMISIONISTA'";
    }

// #082: true si el proveedor es de tipo COMISIONISTA; null si falla la consulta.
function es_comisionista_dsft($codigo_proveedor)
    {
    global $link;
    $sql = "SELECT
        codigo_proveedor AS CODIGO
        FROM proveedor
        WHERE codigo_proveedor = ".(int)$codigo_proveedor."
          AND codigo_tipo_proveedor IN (".sql_tipos_comisionista_dsft().")";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("es_comisionista_dsft: ".mysqli_error($link));
        return null;
        }
    return mysqli_num_rows($resultado) > 0;
    }

// AJAX (#082): comisionistas para el select COMISIONISTA de la marcacion, en
// JSON: [{CODIGO, NOMBRE}] por nombre, o {"ERROR": "..."}.
function lista_comisionistas_dsft()
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $sql = "SELECT
        codigo_proveedor AS CODIGO,
        nombre_proveedor AS NOMBRE
        FROM proveedor
        WHERE codigo_tipo_proveedor IN (".sql_tipos_comisionista_dsft().")
        ORDER BY nombre_proveedor, codigo_proveedor";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("lista_comisionistas_dsft: ".mysqli_error($link));
        return json_encode(array("ERROR" => "No se pudo cargar la lista de comisionistas"));
        }
    $lista = array();
    $total = mysqli_num_rows($resultado);
    for($i=1; $i<=$total; $i++)
        {
        $fila = mysqli_fetch_assoc($resultado);
        $lista[] = array("CODIGO" => (int)$fila["CODIGO"], "NOMBRE" => utf8_valido_dsft((string)$fila["NOMBRE"]));
        }
    return json_encode($lista);
    }

// Eliminacion logica: ESTADO = -1. NO hace DELETE fisico.
function elimina_marcacion_dsft($codigo, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo         = (int)$codigo;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo == 0)
        return "Codigo invalido";

    $sql = "UPDATE marcacion SET
        ESTADO                = -1,
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO = ".$codigo;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }

// Devuelve HTML formateado con la trazabilidad (quien registro/modifico, cuando).
function trazabilidad_marcacion_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo == 0)
        return "Codigo invalido";

    $sql = "SELECT CODIGO, NOMBREMARCACION,
        CODIGOUSUARIOREGISTRA, FECHAREGISTRO,
        CODIGOUSUARIOMODIFICA, FECHAMODIFICACION
        FROM marcacion WHERE CODIGO = ".$codigo;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return "Marcacion no encontrada";

    $fila = mysqli_fetch_array($resultado);

    $usuario_reg = (isset($fila['CODIGOUSUARIOREGISTRA']) && $fila['CODIGOUSUARIOREGISTRA'] !== null) ? $fila['CODIGOUSUARIOREGISTRA'] : "N/A";
    $fecha_reg   = (isset($fila['FECHAREGISTRO'])         && $fila['FECHAREGISTRO']         !== null) ? $fila['FECHAREGISTRO']         : "N/A";
    $usuario_mod = (isset($fila['CODIGOUSUARIOMODIFICA']) && $fila['CODIGOUSUARIOMODIFICA'] !== null) ? $fila['CODIGOUSUARIOMODIFICA'] : "N/A";
    $fecha_mod   = (isset($fila['FECHAMODIFICACION'])     && $fila['FECHAMODIFICACION']     !== null) ? $fila['FECHAMODIFICACION']     : "N/A";

    $html  = '<div style="font-size: 12px; line-height: 1.7;">';
    $html .= '<b>Marcacion:</b> ('.$fila['CODIGO'].') '.htmlspecialchars((string)$fila['NOMBREMARCACION'], ENT_QUOTES, 'UTF-8').'<br><br>';
    $html .= '<b>Registrado por usuario:</b> '.htmlspecialchars((string)$usuario_reg, ENT_QUOTES, 'UTF-8').'<br>';
    $html .= '<b>Fecha registro:</b> '.htmlspecialchars((string)$fecha_reg, ENT_QUOTES, 'UTF-8').'<br><br>';
    $html .= '<b>Ultima modificacion por usuario:</b> '.htmlspecialchars((string)$usuario_mod, ENT_QUOTES, 'UTF-8').'<br>';
    $html .= '<b>Fecha modificacion:</b> '.htmlspecialchars((string)$fecha_mod, ENT_QUOTES, 'UTF-8').'<br>';
    $html .= '</div>';
    return $html;
    }

// Tabla de marcaciones de un cliente, usada en consola_clientes_dsft.php.
// Retorna solo las filas <tr>...</tr> (sin thead ni tbody wrapper).
// Si no hay marcaciones, retorna una sola fila con colspan informativa.
function lista_marcaciones_por_cliente_dsft($codigo_cliente)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_cliente = (int)$codigo_cliente;
    if($codigo_cliente <= 0)
        return '<tr><td colspan="4" class="td_vacio">Codigo de cliente invalido</td></tr>';

    $sql = "SELECT m.CODIGO          AS CODIGO,
        m.NOMBREMARCACION AS NOMBREMARCACION,
        m.CODIGOTRUCK     AS CODIGOTRUCK,
        m.ESTADO          AS ESTADO,
        t.NOMBRETRUCK     AS NOMBRETRUCK
        FROM marcacion m
        LEFT JOIN truck t ON m.CODIGOTRUCK = t.CODIGO
        WHERE m.CODIGOCLIENTE = ".$codigo_cliente."
          AND m.ESTADO >= 0
        ORDER BY m.NOMBREMARCACION ASC";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return '<tr><td colspan="4" class="td_vacio">Error SQL: '.htmlspecialchars(mysqli_error($link)).'</td></tr>';
    $numero = mysqli_num_rows($resultado);

    if($numero == 0)
        return '<tr><td colspan="4" class="td_vacio">Sin marcaciones asignadas</td></tr>';

    $html = "";
    for($i=0; $i<$numero; $i++)
        {
        $fila      = mysqli_fetch_array($resultado);
        $codigo    = (int)$fila['CODIGO'];
        $marcacion = htmlspecialchars((string)$fila['NOMBREMARCACION'], ENT_QUOTES, 'UTF-8');
        $truck     = htmlspecialchars((string)(isset($fila['NOMBRETRUCK']) ? $fila['NOMBRETRUCK'] : ''), ENT_QUOTES, 'UTF-8');
        $estado_n  = (int)$fila['ESTADO'];
        if($estado_n == 1)
            $estado_label = '<span style="color: #2e7d32; font-weight: bold;">ACT</span>';
        else
            $estado_label = '<span style="color: #888;">INA</span>';

        // COD, MARCACION y EST abren la marcacion en pestana nueva; TRUCK abre
        // el dialogo CAMBIAR TRUCK (#077). Los datos van en data-* de la fila
        // y los clics los maneja la consola (sin textos dentro de un onclick).
        $codigo_truck = (int)$fila['CODIGOTRUCK'];
        $texto_truck  = ($truck != "") ? $truck : "&mdash;";
        $html .= '<tr class="grupo_marc_link" data-codigo="'.$codigo.'" data-truck="'.$codigo_truck.'" data-nombre="'.$marcacion.'">';
        $html .= '<td class="td_centro td_abrir_marcacion" title="Abrir la marcación">'.$codigo.'</td>';
        $html .= '<td class="td_abrir_marcacion" title="Abrir la marcación">'.$marcacion.'</td>';
        $html .= '<td class="td_truck_marcacion" title="Cambiar truck"><i class="icon-pencil icono_cambiar_truck"></i>'.$texto_truck.'</td>';
        $html .= '<td class="td_centro td_abrir_marcacion" title="Abrir la marcación">'.$estado_label.'</td>';
        $html .= '</tr>';
        }

    return $html;
    }

// Cambia el truck de una marcacion desde la tablita MARCACIONES DEL CLIENTE de
// consola_clientes_dsft.php (#077). Solo el truck, con el usuario y la fecha
// de la modificacion; el resto de la marcacion no cambia. El truck de la
// marcacion solo preselecciona el truck al crear un consolidado: los
// consolidados que ya existen guardan el suyo y no se tocan.
// La marcacion y el truck deben existir con ESTADO >= 0. Devuelve "OK" o un
// texto para el usuario; el error de MySQL va a error_log, no a la pantalla.
function cambia_truck_marcacion_dsft($codigo_marcacion, $codigo_truck, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_marcacion = (int)$codigo_marcacion;
    $codigo_truck     = (int)$codigo_truck;
    $codigo_usuario   = (int)$codigo_usuario;
    if($codigo_marcacion <= 0)
        return "Marcación inválida";
    if($codigo_truck <= 0)
        return "Por favor seleccione un truck";

    $sql_marcacion = "SELECT CODIGO AS CODIGO
        FROM marcacion
        WHERE CODIGO = ".$codigo_marcacion."
          AND ESTADO >= 0";
    $resultado_marcacion = mysqli_query($link, $sql_marcacion);
    if(!$resultado_marcacion)
        {
        error_log("cambia_truck_marcacion_dsft (marcacion): ".mysqli_error($link));
        return "No se pudo cambiar el truck";
        }
    if(mysqli_num_rows($resultado_marcacion) == 0)
        return "La marcación no existe o fue eliminada";

    $sql_truck = "SELECT CODIGO AS CODIGO
        FROM truck
        WHERE CODIGO = ".$codigo_truck."
          AND ESTADO >= 0";
    $resultado_truck = mysqli_query($link, $sql_truck);
    if(!$resultado_truck)
        {
        error_log("cambia_truck_marcacion_dsft (truck): ".mysqli_error($link));
        return "No se pudo cambiar el truck";
        }
    if(mysqli_num_rows($resultado_truck) == 0)
        return "El truck no existe o fue eliminado";

    $sql = "UPDATE marcacion SET
        CODIGOTRUCK           = ".$codigo_truck.",
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO = ".$codigo_marcacion;
    if(!mysqli_query($link, $sql))
        {
        error_log("cambia_truck_marcacion_dsft (update): ".mysqli_error($link));
        return "No se pudo cambiar el truck";
        }
    return "OK";
    }

// Datos de consola_mapa_clientes.php (#080), solo lectura. Tres consultas,
// nada por fila; sin los eliminados (ESTADO -1). JSON:
//   CLIENTES:    [{CODIGO, NOMBRE, ESTADO, PAIS}]  (por nombre)
//   MARCACIONES: [{CODIGO, NOMBRE, CODIGOCLIENTE, CODIGOTRUCK, ESTADO}]
//   TRUCKS:      [{CODIGO, NOMBRE, ESTADO}]
// Una marcacion cuyo truck no existe o esta eliminado va con CODIGOTRUCK 0
// (sin truck); si su cliente no existe o esta eliminado, con CODIGOCLIENTE 0
// (sin cliente). {"ERROR": "..."} si falla; el error de MySQL va a error_log.
function datos_mapa_clientes_dsft()
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $error = json_encode(array("ERROR" => "No se pudo cargar el mapa de clientes"));

    $sql_clientes = "SELECT
        cliente.CODIGO AS CODIGO,
        cliente.NOMBRECLIENTE AS NOMBRE,
        cliente.ESTADO AS ESTADO,
        pais.nombre_pais AS PAIS
        FROM cliente
        LEFT JOIN pais ON cliente.CODIGOPAIS = pais.codigo_pais
        WHERE cliente.ESTADO >= 0
        ORDER BY cliente.NOMBRECLIENTE, cliente.CODIGO";
    $resultado_clientes = mysqli_query($link, $sql_clientes);
    if(!$resultado_clientes)
        {
        error_log("datos_mapa_clientes_dsft (clientes): ".mysqli_error($link));
        return $error;
        }
    $sql_marcaciones = "SELECT
        CODIGO AS CODIGO,
        NOMBREMARCACION AS NOMBRE,
        CODIGOCLIENTE AS CODIGOCLIENTE,
        CODIGOTRUCK AS CODIGOTRUCK,
        ESTADO AS ESTADO
        FROM marcacion
        WHERE ESTADO >= 0
        ORDER BY NOMBREMARCACION, CODIGO";
    $resultado_marcaciones = mysqli_query($link, $sql_marcaciones);
    if(!$resultado_marcaciones)
        {
        error_log("datos_mapa_clientes_dsft (marcaciones): ".mysqli_error($link));
        return $error;
        }
    $sql_trucks = "SELECT
        CODIGO AS CODIGO,
        NOMBRETRUCK AS NOMBRE,
        ESTADO AS ESTADO
        FROM truck
        WHERE ESTADO >= 0
        ORDER BY NOMBRETRUCK, CODIGO";
    $resultado_trucks = mysqli_query($link, $sql_trucks);
    if(!$resultado_trucks)
        {
        error_log("datos_mapa_clientes_dsft (trucks): ".mysqli_error($link));
        return $error;
        }

    $clientes        = array();
    $existe_cliente  = array();
    $total_clientes  = mysqli_num_rows($resultado_clientes);
    for($i=1; $i<=$total_clientes; $i++)
        {
        $fila   = mysqli_fetch_assoc($resultado_clientes);
        $codigo = (int)$fila["CODIGO"];
        $existe_cliente[$codigo] = 1;
        $clientes[] = array(
            "CODIGO" => $codigo,
            "NOMBRE" => trim(utf8_valido_dsft((string)$fila["NOMBRE"])),
            "ESTADO" => (int)$fila["ESTADO"],
            "PAIS"   => trim(utf8_valido_dsft((string)$fila["PAIS"]))
            );
        }

    $trucks        = array();
    $existe_truck  = array();
    $total_trucks  = mysqli_num_rows($resultado_trucks);
    for($i=1; $i<=$total_trucks; $i++)
        {
        $fila   = mysqli_fetch_assoc($resultado_trucks);
        $codigo = (int)$fila["CODIGO"];
        $existe_truck[$codigo] = 1;
        $trucks[] = array(
            "CODIGO" => $codigo,
            "NOMBRE" => trim(utf8_valido_dsft((string)$fila["NOMBRE"])),
            "ESTADO" => (int)$fila["ESTADO"]
            );
        }

    $marcaciones        = array();
    $total_marcaciones  = mysqli_num_rows($resultado_marcaciones);
    for($i=1; $i<=$total_marcaciones; $i++)
        {
        $fila           = mysqli_fetch_assoc($resultado_marcaciones);
        $codigo_cliente = (int)$fila["CODIGOCLIENTE"];
        $codigo_truck   = (int)$fila["CODIGOTRUCK"];
        $marcaciones[] = array(
            "CODIGO"        => (int)$fila["CODIGO"],
            "NOMBRE"        => trim(utf8_valido_dsft((string)$fila["NOMBRE"])),
            "CODIGOCLIENTE" => isset($existe_cliente[$codigo_cliente]) ? $codigo_cliente : 0,
            "CODIGOTRUCK"   => isset($existe_truck[$codigo_truck]) ? $codigo_truck : 0,
            "ESTADO"        => (int)$fila["ESTADO"]
            );
        }

    return json_encode(array(
        "CLIENTES"    => $clientes,
        "MARCACIONES" => $marcaciones,
        "TRUCKS"      => $trucks
        ));
    }


// ============================================================================
// PROVEEDORES - consola nueva (_dsft) (#081): consola_proveedores_dsft.php.
// Misma tabla proveedor que la consola vieja (consola_proveedores.php), sin
// cambiar su estructura: latin1, InnoDB y sin columnas de usuario ni fecha.
// Abrir un proveedor y grabar sin tocar nada no cambia la fila: la consola
// manda solo los campos que cambiaron y aca se compara cada uno con la fila
// antes de escribirlo. campo2_proveedor y campo3_proveedor no se tocan.
// ============================================================================

// Campos del formulario: clave del JSON => columna, etiqueta para los avisos
// y tipo ("TEXTO", "MAYUS": texto en mayusculas, "LISTA": codigo de una
// lista, "OPCION": 1, 2 o 3).
function campos_proveedor_dsft()
    {
    return array(
        "CODIGOTIPO"         => array("codigo_tipo_proveedor", "TIPO", "LISTA"),
        "NOMBRE"             => array("nombre_proveedor", "NOMBRE", "MAYUS"),
        "COMERCIAL"          => array("nombre_comercial_proveedor", "NOMBRE COMERCIAL", "MAYUS"),
        "TELEFONO"           => array("telefono_proveedor", "TELÉFONO", "TEXTO"),
        "CODIGOBANCO"        => array("codigo_banco_proveedor", "BANCO", "LISTA"),
        "TIPOCUENTA"         => array("tipo_cuenta_banaria_proveedor", "TIPO DE CUENTA", "OPCION"),
        "CUENTA"             => array("cuenta_bancaria_proveedor", "NÚMERO DE CUENTA", "TEXTO"),
        "BENEFICIARIO"       => array("nombre_beneficiario_cuenta_bancaria_proveedor", "BENEFICIARIO", "TEXTO"),
        "TIPOIDENTIFICACION" => array("tipo_identificacion_cuenta_bancaria_proveedor", "TIPO DE ID", "OPCION"),
        "IDENTIFICACION"     => array("identificacion_cuenta_bancaria_proveedor", "ID DEL BENEFICIARIO", "TEXTO"),
        "VENDEDOR"           => array("nombre_vendedor_proveedor", "NOMBRE DEL VENDEDOR", "TEXTO"),
        "EMAILVENDEDOR"      => array("email_vendedor_proveedor", "EMAIL DEL VENDEDOR", "TEXTO"),
        "TELEFONOVENDEDOR"   => array("telefono_vendedor_proveedor", "TELÉFONO DEL VENDEDOR", "TEXTO"),
        "SKYPEVENDEDOR"      => array("skype_vendedor_proveedor", "SKYPE DEL VENDEDOR", "TEXTO"),
        "DIRECCION"          => array("direccion_proveedor", "DIRECCIÓN", "TEXTO"),
        "CODIGOCIUDAD"       => array("codigo_ciudad_proveedor", "CIUDAD", "LISTA"),
        "CODIGOPAIS"         => array("codigo_pais_proveedor", "PAÍS", "LISTA"),
        "WEB"                => array("direccion_web_proveedor", "DIRECCIÓN WEB", "TEXTO"),
        "OBSERVACIONES"      => array("observaciones_proveedor", "OBSERVACIONES", "TEXTO"),
        "EMAILPAGOS"         => array("email_pagos_proveedor", "EMAIL PARA PAGOS", "TEXTO")
        );
    }

// Enlaza los parametros de una consulta preparada (mysqli pide referencias).
//   $tipos: "s" texto, "i" entero (un valor null va como NULL).
function enlazar_parametros_dsft($consulta, $tipos, $valores)
    {
    if($tipos == "")
        return true;
    $parametros = array($consulta, $tipos);
    $total      = count($valores);
    for($i=1; $i<=$total; $i++)
        {
        $parametros[] = &$valores[$i-1];
        }
    return call_user_func_array("mysqli_stmt_bind_param", $parametros);
    }

// Ejecuta una consulta preparada. Devuelve el statement o false (el error va
// a error_log con el nombre de quien llama).
function ejecutar_preparada_dsft($sql, $tipos, $valores, $origen)
    {
    global $link;
    $consulta = mysqli_prepare($link, $sql);
    if(!$consulta)
        {
        error_log($origen." (prepare): ".mysqli_error($link));
        return false;
        }
    if(!enlazar_parametros_dsft($consulta, $tipos, $valores) || !mysqli_stmt_execute($consulta))
        {
        error_log($origen." (execute): ".mysqli_stmt_error($consulta));
        mysqli_stmt_close($consulta);
        return false;
        }
    return $consulta;
    }

// Filas de una consulta preparada como arreglos asociativos (sin depender de
// mysqlnd: mysqli_stmt_get_result no existe en todos los PHP).
function filas_preparada_dsft($consulta)
    {
    $meta = mysqli_stmt_result_metadata($consulta);
    if(!$meta)
        return array();
    $campos   = mysqli_fetch_fields($meta);
    $total    = count($campos);
    $fila     = array();
    $enlaces  = array($consulta);
    for($i=1; $i<=$total; $i++)
        {
        $fila[$campos[$i-1]->name] = null;
        $enlaces[] = &$fila[$campos[$i-1]->name];
        }
    call_user_func_array("mysqli_stmt_bind_result", $enlaces);
    $filas = array();
    $limite = mysqli_stmt_num_rows($consulta) + 1000000;
    for($n=1; $n<=$limite; $n++)
        {
        if(!mysqli_stmt_fetch($consulta))
            break;
        $copia  = array();
        $claves = array_keys($fila);
        for($i=1; $i<=$total; $i++)
            {
            $copia[$claves[$i-1]] = $fila[$claves[$i-1]];
            }
        $filas[] = $copia;
        }
    mysqli_free_result($meta);
    return $filas;
    }

// Largo en caracteres (sin depender de mbstring).
function largo_texto_dsft($texto)
    {
    return (int)preg_match_all('/./us', (string)$texto, $coincidencias);
    }

// true si el texto se puede guardar en una columna latin1 (en MySQL, latin1
// es cp1252). Si no hay iconv no se puede revisar y se deja pasar.
function cabe_en_latin1_dsft($texto)
    {
    if(!function_exists("iconv"))
        return true;
    return @iconv("UTF-8", "CP1252", (string)$texto) !== false;
    }

// AJAX: listado de la consola, en JSON (lo filtra y ordena la consola).
//   [{CODIGO, NOMBRE, COMERCIAL, IDENTIFICACION, CODIGOTIPO (null sin tipo),
//     TIPO ("" si no tiene o el tipo no existe)}]
// {"ERROR": "..."} si falla.
function lista_proveedores_dsft()
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $sql = "SELECT
        proveedor.codigo_proveedor AS CODIGO,
        proveedor.nombre_proveedor AS NOMBRE,
        proveedor.nombre_comercial_proveedor AS COMERCIAL,
        proveedor.identificacion_cuenta_bancaria_proveedor AS IDENTIFICACION,
        proveedor.codigo_tipo_proveedor AS CODIGOTIPO,
        tipo_proveedor.nombre_tipo_proveedor AS TIPO
        FROM proveedor
        LEFT JOIN tipo_proveedor ON tipo_proveedor.codigo_tipo_proveedor = proveedor.codigo_tipo_proveedor
        ORDER BY proveedor.nombre_proveedor, proveedor.codigo_proveedor";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("lista_proveedores_dsft: ".mysqli_error($link));
        return json_encode(array("ERROR" => "No se pudo cargar el listado de proveedores"));
        }
    $lista = array();
    $total = mysqli_num_rows($resultado);
    for($i=1; $i<=$total; $i++)
        {
        $fila = mysqli_fetch_assoc($resultado);
        $lista[] = array(
            "CODIGO"         => (int)$fila["CODIGO"],
            "NOMBRE"         => utf8_valido_dsft((string)$fila["NOMBRE"]),
            "COMERCIAL"      => utf8_valido_dsft((string)$fila["COMERCIAL"]),
            "IDENTIFICACION" => utf8_valido_dsft((string)$fila["IDENTIFICACION"]),
            "CODIGOTIPO"     => ($fila["TIPO"] === null) ? null : (int)$fila["CODIGOTIPO"],
            "TIPO"           => utf8_valido_dsft((string)$fila["TIPO"])
            );
        }
    return json_encode($lista);
    }

// AJAX: las listas del formulario, en JSON (las mismas tablas que la consola
// vieja; ciudades y bancos con el nombre del pais, todas).
//   {TIPOS: [{CODIGO, NOMBRE}], PAISES: [...], CIUDADES: [{CODIGO, NOMBRE,
//    PAIS}], BANCOS: [{CODIGO, NOMBRE, PAIS}]}
function listas_proveedor_dsft()
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $consultas = array(
        "TIPOS"    => "SELECT
            codigo_tipo_proveedor AS CODIGO,
            nombre_tipo_proveedor AS NOMBRE,
            '' AS PAIS
            FROM tipo_proveedor
            ORDER BY nombre_tipo_proveedor",
        "PAISES"   => "SELECT
            codigo_pais AS CODIGO,
            nombre_pais AS NOMBRE,
            '' AS PAIS
            FROM pais
            ORDER BY nombre_pais",
        "CIUDADES" => "SELECT
            ciudad.codigo_ciudad AS CODIGO,
            ciudad.nombre_ciudad AS NOMBRE,
            pais.nombre_pais AS PAIS
            FROM ciudad
            LEFT JOIN pais ON pais.codigo_pais = ciudad.codigo_pais
            ORDER BY pais.nombre_pais, ciudad.nombre_ciudad",
        "BANCOS"   => "SELECT
            banco.codigo_banco AS CODIGO,
            banco.nombre_banco AS NOMBRE,
            pais.nombre_pais AS PAIS
            FROM banco
            LEFT JOIN pais ON pais.codigo_pais = banco.codigo_pais
            ORDER BY pais.nombre_pais, banco.nombre_banco"
        );
    $respuesta = array();
    $claves    = array_keys($consultas);
    $total     = count($claves);
    for($c=1; $c<=$total; $c++)
        {
        $clave     = $claves[$c-1];
        $resultado = mysqli_query($link, $consultas[$clave]);
        if(!$resultado)
            {
            error_log("listas_proveedor_dsft (".$clave."): ".mysqli_error($link));
            return json_encode(array("ERROR" => "No se pudieron cargar las listas del formulario"));
            }
        $lista = array();
        $filas = mysqli_num_rows($resultado);
        for($i=1; $i<=$filas; $i++)
            {
            $fila = mysqli_fetch_assoc($resultado);
            $lista[] = array(
                "CODIGO" => (int)$fila["CODIGO"],
                "NOMBRE" => utf8_valido_dsft((string)$fila["NOMBRE"]),
                "PAIS"   => utf8_valido_dsft((string)$fila["PAIS"])
                );
            }
        $respuesta[$clave] = $lista;
        }
    return json_encode($respuesta);
    }

// Fila completa de un proveedor (las columnas del formulario), tal cual esta
// en la tabla (null si es NULL). false si falla; array() si no existe.
function fila_proveedor_dsft($codigo, $origen)
    {
    $campos   = campos_proveedor_dsft();
    $claves   = array_keys($campos);
    $total    = count($claves);
    $columnas = array();
    for($i=1; $i<=$total; $i++)
        {
        $columnas[] = $campos[$claves[$i-1]][0]." AS ".$claves[$i-1];
        }
    $sql = "SELECT
        codigo_proveedor AS CODIGO,
        ".implode(",\n        ", $columnas)."
        FROM proveedor
        WHERE codigo_proveedor = ?";
    $consulta = ejecutar_preparada_dsft($sql, "i", array((int)$codigo), $origen);
    if(!$consulta)
        return false;
    mysqli_stmt_store_result($consulta);
    $filas = filas_preparada_dsft($consulta);
    mysqli_stmt_close($consulta);
    return (count($filas) > 0) ? $filas[0] : array();
    }

// AJAX: un proveedor en JSON, con las claves de campos_proveedor_dsft() mas
// CODIGO. Los NULL van como null (la consola los muestra como "(sin dato)").
function devuelve_proveedor_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo <= 0)
        return json_encode(array("ERROR" => "Proveedor inválido"));
    $fila = fila_proveedor_dsft($codigo, "devuelve_proveedor_dsft");
    if($fila === false)
        return json_encode(array("ERROR" => "No se pudo cargar el proveedor"));
    if(count($fila) == 0)
        return json_encode(array("ERROR" => "El proveedor ".$codigo." no existe o fue eliminado"));
    $respuesta = array();
    $claves    = array_keys($fila);
    $total     = count($claves);
    for($i=1; $i<=$total; $i++)
        {
        $valor = $fila[$claves[$i-1]];
        $respuesta[$claves[$i-1]] = ($valor === null) ? null : utf8_valido_dsft((string)$valor);
        }
    $respuesta["CODIGO"] = $codigo;
    return json_encode($respuesta);
    }

// true si $codigo esta en la tabla de la lista del campo.
function existe_en_lista_proveedor_dsft($clave, $codigo)
    {
    $tablas = array(
        "CODIGOTIPO"   => array("tipo_proveedor", "codigo_tipo_proveedor"),
        "CODIGOBANCO"  => array("banco", "codigo_banco"),
        "CODIGOCIUDAD" => array("ciudad", "codigo_ciudad"),
        "CODIGOPAIS"   => array("pais", "codigo_pais")
        );
    $sql = "SELECT
        ".$tablas[$clave][1]." AS CODIGO
        FROM ".$tablas[$clave][0]."
        WHERE ".$tablas[$clave][1]." = ?";
    $consulta = ejecutar_preparada_dsft($sql, "i", array((int)$codigo), "existe_en_lista_proveedor_dsft");
    if(!$consulta)
        return false;
    mysqli_stmt_store_result($consulta);
    $existe = mysqli_stmt_num_rows($consulta) > 0;
    mysqli_stmt_close($consulta);
    return $existe;
    }

// AJAX: graba un proveedor. $datos_json (POST): {CODIGO, CAMBIOS: {clave:
// valor}}; para un proveedor nuevo (CODIGO 0) vienen todos los campos, para
// uno existente solo los que la persona cambio. Las listas van como texto: el
// codigo elegido, o "" si era NULL.
// Reglas de la consola vieja: NOMBRE y NOMBRE COMERCIAL en mayusculas; el
// resto como se escribe; el nombre con al menos 4 caracteres y sin repetir
// (mismo nombre con otro codigo: "El nombre del proveedor ya existe"). Un
// campo igual a lo que ya tiene la fila no se escribe (si nada cambio, no hay
// UPDATE). Devuelve "OK|<codigo>" o el aviso para la persona.
function graba_proveedor_dsft($datos_json)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $error_grabar = "No se pudo grabar el proveedor";

    $datos = json_decode((string)$datos_json, true);
    if(!is_array($datos) || !isset($datos["CAMBIOS"]) || !is_array($datos["CAMBIOS"]))
        return "Datos inválidos";
    $codigo  = isset($datos["CODIGO"]) ? (int)$datos["CODIGO"] : 0;
    $cambios = $datos["CAMBIOS"];
    $campos  = campos_proveedor_dsft();
    $claves  = array_keys($campos);
    $total   = count($claves);

    $actual = array();
    if($codigo != 0)
        {
        $actual = fila_proveedor_dsft($codigo, "graba_proveedor_dsft");
        if($actual === false)
            return $error_grabar;
        if(count($actual) == 0)
            return "El proveedor no existe o fue eliminado";
        }

    // Valores a escribir: clave => valor (null = NULL).
    $nuevos = array();
    for($i=1; $i<=$total; $i++)
        {
        $clave    = $claves[$i-1];
        $etiqueta = $campos[$clave][1];
        $tipo     = $campos[$clave][2];
        if(!array_key_exists($clave, $cambios))
            {
            if($codigo == 0)
                return "Datos inválidos";
            continue;
            }
        $valor = $cambios[$clave];
        if(!is_string($valor))
            return "Datos inválidos";

        if($tipo == "TEXTO" || $tipo == "MAYUS")
            {
            if($codigo != 0 && $valor === (string)$actual[$clave])
                continue;
            if($tipo == "MAYUS")
                $valor = mayusculas_dsft($valor);
            if($codigo != 0 && $valor === (string)$actual[$clave])
                continue;
            $maximo = ($clave == "OBSERVACIONES") ? 65535 : 255;
            if(largo_texto_dsft($valor) > $maximo)
                return $etiqueta.": máximo ".$maximo." caracteres";
            if(!cabe_en_latin1_dsft($valor))
                return $etiqueta.": tiene caracteres que no se pueden guardar (por ejemplo emojis)";
            $nuevos[$clave] = $valor;
            continue;
            }

        // Listas y opciones: "" es NULL.
        $token_actual = ($codigo != 0 && $actual[$clave] !== null) ? (string)(int)$actual[$clave] : "";
        if($codigo != 0 && $valor === $token_actual)
            continue;
        if($valor === "")
            {
            if($clave == "CODIGOTIPO")
                return "Por favor seleccione el TIPO de proveedor";
            $nuevos[$clave] = null;
            continue;
            }
        if(!preg_match('/^[0-9]+$/', $valor))
            return $etiqueta.": valor inválido";
        $numero = (int)$valor;
        if($tipo == "OPCION" && ($numero < 1 || $numero > 3))
            return $etiqueta.": valor inválido";
        if($tipo == "LISTA" && !existe_en_lista_proveedor_dsft($clave, $numero))
            return $etiqueta.": el valor elegido ya no existe";
        $nuevos[$clave] = $numero;
        }

    // Nombre: al menos 4 caracteres y sin repetir (solo si es nuevo o cambio).
    if(array_key_exists("NOMBRE", $nuevos))
        {
        if(largo_texto_dsft(trim($nuevos["NOMBRE"])) < 4)
            return "El nombre del proveedor debe tener al menos 4 caracteres";
        $sql = "SELECT
            codigo_proveedor AS CODIGO
            FROM proveedor
            WHERE nombre_proveedor = ?
              AND codigo_proveedor <> ?
            LIMIT 1";
        $consulta = ejecutar_preparada_dsft($sql, "si", array($nuevos["NOMBRE"], $codigo), "graba_proveedor_dsft (repetido)");
        if(!$consulta)
            return $error_grabar;
        mysqli_stmt_store_result($consulta);
        $repetido = mysqli_stmt_num_rows($consulta) > 0;
        mysqli_stmt_close($consulta);
        if($repetido)
            return "El nombre del proveedor ya existe";
        }

    if($codigo != 0 && count($nuevos) == 0)
        return "OK|".$codigo;

    $columnas = array();
    $tipos    = "";
    $valores  = array();
    $claves_nuevas = array_keys($nuevos);
    $total_nuevas  = count($claves_nuevas);
    for($i=1; $i<=$total_nuevas; $i++)
        {
        $clave      = $claves_nuevas[$i-1];
        $columnas[] = $campos[$clave][0];
        $tipos     .= ($campos[$clave][2] == "TEXTO" || $campos[$clave][2] == "MAYUS") ? "s" : "i";
        $valores[]  = $nuevos[$clave];
        }

    if($codigo == 0)
        {
        $sql = "INSERT INTO proveedor
            (".implode(", ", $columnas).")
            VALUES
            (".implode(", ", array_fill(0, count($columnas), "?")).")";
        $consulta = ejecutar_preparada_dsft($sql, $tipos, $valores, "graba_proveedor_dsft (insert)");
        if(!$consulta)
            return $error_grabar;
        $codigo = (int)mysqli_insert_id($link);
        mysqli_stmt_close($consulta);
        return "OK|".$codigo;
        }

    $sets = array();
    for($i=1; $i<=count($columnas); $i++)
        {
        $sets[] = $columnas[$i-1]." = ?";
        }
    $valores[] = $codigo;
    $sql = "UPDATE proveedor SET
        ".implode(",\n        ", $sets)."
        WHERE codigo_proveedor = ?";
    $consulta = ejecutar_preparada_dsft($sql, $tipos."i", $valores, "graba_proveedor_dsft (update)");
    if(!$consulta)
        return $error_grabar;
    mysqli_stmt_close($consulta);
    return "OK|".$codigo;
    }

// Donde se usa un proveedor: tabla, columna y como se nombra en el aviso
// (singular y plural). Lista revisada contra el respaldo completo de la base.
function usos_proveedor_dsft()
    {
    return array(
        array("factura_finca", "CODIGOFINCA", "factura", "facturas"),
        array("consolidado", "CODIGOAGENCIA", "consolidado (como agencia)", "consolidados (como agencia)"),
        array("guia", "CODIGOAGENCIA", "guía (como agencia)", "guías (como agencia)"),
        array("pago", "codigo_proveedor", "pago", "pagos"),
        array("proveedor_producto", "codigo_proveedor", "producto", "productos"),
        array("finca_nombre_leido", "CODIGOFINCA", "nombre de finca leído", "nombres de fincas leídos"),
        array("correo_facturas_fincas", "CODIGOFINCA", "correo de facturas", "correos de facturas"),
        array("archivo_correo", "CODIGOFINCA", "adjunto de correo", "adjuntos de correos")
        );
    }

// AJAX: elimina un proveedor (borrado fisico: la tabla no tiene ESTADO) si no
// se usa en nada. La revision y el borrado van en la misma transaccion, con
// la fila del proveedor bloqueada (FOR UPDATE). pago y proveedor_producto son
// MyISAM: sus cuentas se leen igual, pero no quedan bloqueadas.
// Devuelve "OK", "No se puede eliminar: lo usan ..." o un aviso de error.
function eliminar_proveedor_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $error_eliminar = "No se pudo eliminar el proveedor";
    $codigo = (int)$codigo;
    if($codigo <= 0)
        return "Proveedor inválido";

    if(!mysqli_begin_transaction($link))
        {
        error_log("eliminar_proveedor_dsft (begin): ".mysqli_error($link));
        return $error_eliminar;
        }
    $sql = "SELECT
        codigo_proveedor AS CODIGO
        FROM proveedor
        WHERE codigo_proveedor = ".$codigo."
        FOR UPDATE";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("eliminar_proveedor_dsft (proveedor): ".mysqli_error($link));
        mysqli_rollback($link);
        return $error_eliminar;
        }
    if(mysqli_num_rows($resultado) == 0)
        {
        mysqli_rollback($link);
        return "El proveedor no existe o ya fue eliminado";
        }

    $usos       = usos_proveedor_dsft();
    $total      = count($usos);
    $partes     = array();
    $total_usos = 0;
    for($i=1; $i<=$total; $i++)
        {
        $uso = $usos[$i-1];
        $sql = "SELECT
            COUNT(*) AS CUANTOS
            FROM ".$uso[0]."
            WHERE ".$uso[1]." = ".$codigo;
        $resultado = mysqli_query($link, $sql);
        if(!$resultado)
            {
            error_log("eliminar_proveedor_dsft (".$uso[0]."): ".mysqli_error($link));
            mysqli_rollback($link);
            return $error_eliminar;
            }
        $fila     = mysqli_fetch_assoc($resultado);
        $cuantos  = (int)$fila["CUANTOS"];
        $total_usos += $cuantos;
        if($cuantos > 0)
            $partes[] = $cuantos." ".(($cuantos == 1) ? $uso[2] : $uso[3]);
        }
    if(count($partes) > 0)
        {
        mysqli_rollback($link);
        $verbo  = ($total_usos == 1) ? "lo usa" : "lo usan";
        $ultima = array_pop($partes);
        $texto  = (count($partes) > 0) ? implode(", ", $partes)." y ".$ultima : $ultima;
        return "No se puede eliminar: ".$verbo." ".$texto.".";
        }

    $sql = "DELETE FROM proveedor
        WHERE codigo_proveedor = ".$codigo;
    if(!mysqli_query($link, $sql) || !mysqli_commit($link))
        {
        error_log("eliminar_proveedor_dsft (delete): ".mysqli_error($link));
        mysqli_rollback($link);
        return $error_eliminar;
        }
    return "OK";
    }

// ============================================================================
// CONSOLIDADOS - consola nueva (_dsft).
// LEFT JOIN a marcacion, cliente y proveedor (agencia) para mostrar nombres
// en el grid sin queries extra por fila.
// ============================================================================

// Helper interno para indicador de ordenamiento (triangulo ASC/DESC).
function _ind_orden_consolidado($campo, $orden_valido, $direccion_valida)
    {
    if($orden_valido != $campo)
        return "";
    return ($direccion_valida == "ASC") ? " &#9650;" : " &#9660;";
    }

// Lista el grid de consolidados (HTML completo: thead + tbody + total).
function lista_consolidados_dsft($campo_orden = "FECHACONSOLIDADO", $direccion_orden = "DESC", $fecha_desde = "", $fecha_hasta = "")
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Filtro por rango de FECHACONSOLIDADO si ambas fechas son validas (Y-m-d).
    $valida_desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$fecha_desde);
    $valida_hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$fecha_hasta);
    $where_fechas = "";
    if($valida_desde && $valida_hasta)
        {
        $fecha_desde = mysqli_real_escape_string($link, $fecha_desde);
        $fecha_hasta = mysqli_real_escape_string($link, $fecha_hasta);
        $where_fechas = " AND c.FECHACONSOLIDADO >= '".$fecha_desde."' AND c.FECHACONSOLIDADO <= '".$fecha_hasta."'";
        }

    // Validar campo y direccion contra lista blanca.
    // AGENCIA ya no es columna del grid; queda fuera de la lista de orden permitido.
    $campos_permitidos = array(1=>"CODIGO", 2=>"FECHACONSOLIDADO", 3=>"GUIA", 4=>"NOMBREMARCACION", 5=>"NOMBRECLIENTE", 6=>"ESTADO");
    $total_campos = count($campos_permitidos);
    $orden_valido = "FECHACONSOLIDADO";
    for($c=1; $c<=$total_campos; $c++)
        {
        if($campos_permitidos[$c] == $campo_orden)
            {
            $orden_valido = $campo_orden;
            break;
            }
        }
    $direccion_valida = ($direccion_orden == "ASC") ? "ASC" : "DESC";

    // Mapear alias logico a la columna real del JOIN para el ORDER BY. GUIA
    // ordena por las guias que se ven en la columna (guia_consolidado, el alias
    // GUIAS_CONCAT del SELECT), no por la columna vieja consolidado.GUIA.
    $map_orden = array(
        "CODIGO"          => "c.CODIGO",
        "FECHACONSOLIDADO"      => "c.FECHACONSOLIDADO",
        "GUIA"            => "GUIAS_CONCAT",
        "NOMBREMARCACION" => "m.NOMBREMARCACION",
        "NOMBRECLIENTE"   => "cl.NOMBRECLIENTE",
        "ESTADO"          => "c.ESTADO"
        );
    $columna_order_by = $map_orden[$orden_valido];

    // Se elimino el LEFT JOIN con proveedor (ya no se muestra NOMBREAGENCIA en el grid).
    $sql = "SELECT c.CODIGO          AS CODIGO,
        c.FECHACONSOLIDADO       AS FECHACONSOLIDADO,
        (SELECT GROUP_CONCAT(g.NUMEROGUIA SEPARATOR ', ')
            FROM guia_consolidado gc
            INNER JOIN guia g ON gc.CODIGOGUIA = g.CODIGO
            WHERE gc.CODIGOCONSOLIDADO = c.CODIGO) AS GUIAS_CONCAT,
        c.CODIGOMARCACION  AS CODIGOMARCACION,
        c.CODIGOCLIENTE    AS CODIGOCLIENTE,
        c.CODIGOTRUCK      AS CODIGOTRUCK,
        c.CODIGOAGENCIA    AS CODIGOAGENCIA,
        c.CODIGOPAIS       AS CODIGOPAIS,
        c.DESTINO          AS DESTINO,
        c.ESTADO           AS ESTADO,
        m.NOMBREMARCACION  AS NOMBREMARCACION,
        cl.NOMBRECLIENTE   AS NOMBRECLIENTE
        FROM consolidado c
        LEFT JOIN marcacion m  ON c.CODIGOMARCACION = m.CODIGO
        LEFT JOIN cliente   cl ON c.CODIGOCLIENTE   = cl.CODIGO
        WHERE c.ESTADO >= 0".$where_fechas."
        ORDER BY ".$columna_order_by." ".$direccion_valida;
    $resultado = mysqli_query($link, $sql);
    // Sin el texto de MySQL: puede traer nombres de la base.
    if(!$resultado)
        return '<div style="padding: 10px; color: #88010e;">No se pudo cargar el listado de consolidados</div>';
    $numero = mysqli_num_rows($resultado);

    $arreglo = array();
    for($i=0; $i<$numero; $i++)
        {
        $fila = mysqli_fetch_array($resultado);
        $arreglo[$i]['CODIGO']          = $fila['CODIGO'];
        $arreglo[$i]['FECHACONSOLIDADO']      = $fila['FECHACONSOLIDADO'];
        $arreglo[$i]['GUIA']            = $fila['GUIAS_CONCAT'];
        $arreglo[$i]['NOMBREMARCACION'] = $fila['NOMBREMARCACION'];
        $arreglo[$i]['NOMBRECLIENTE']   = $fila['NOMBRECLIENTE'];
        $arreglo[$i]['ESTADO']          = $fila['ESTADO'];
        }

    // Indicadores de ordenamiento por columna.
    $ind_codigo  = _ind_orden_consolidado("CODIGO",          $orden_valido, $direccion_valida);
    $ind_fecha   = _ind_orden_consolidado("FECHACONSOLIDADO",      $orden_valido, $direccion_valida);
    $ind_guia    = _ind_orden_consolidado("GUIA",            $orden_valido, $direccion_valida);
    $ind_marca   = _ind_orden_consolidado("NOMBREMARCACION", $orden_valido, $direccion_valida);
    $ind_cliente = _ind_orden_consolidado("NOMBRECLIENTE",   $orden_valido, $direccion_valida);
    $ind_estado  = _ind_orden_consolidado("ESTADO",          $orden_valido, $direccion_valida);

    // AGENCIA queda fuera del grid; GUIA sigue siendo la columna mas ancha.
    // Los pendientes van en 4 columnas angostas (P, F, E y G) entre EST y OPC:
    // no se ordenan y el title de cada encabezado dice que cuenta. Para que
    // entren se angostaron GUIA y CLIENTE. FECHA va completa (aaaa-mm-dd): el
    // packing salio de OPC (ahora esta en los datos del consolidado, seccion
    // PACKING POR GUIA) y ese espacio volvio a FECHA. OPC queda con 9 iconos
    // (el de balance, #083): para que entren, OPC paso de 25% a 26% (GUIA de
    // 17% a 16%) y los iconos van con 2px de margen en vez de 3px.
    $html  = '<table class="grid_consolidados">';
    $html .= '<thead><tr>';
    $html .= '<th style="width: 5%; cursor: pointer;" onclick="ordenar_por(\'CODIGO\')">COD'.$ind_codigo.'</th>';
    $html .= '<th style="width: 10%; cursor: pointer;" onclick="ordenar_por(\'FECHACONSOLIDADO\')">FECHA'.$ind_fecha.'</th>';
    $html .= '<th style="width: 16%; cursor: pointer;" onclick="ordenar_por(\'GUIA\')">GUIA'.$ind_guia.'</th>';
    $html .= '<th style="width: 11%; cursor: pointer;" onclick="ordenar_por(\'NOMBREMARCACION\')">MARCA'.$ind_marca.'</th>';
    $html .= '<th style="width: 12%; cursor: pointer;" onclick="ordenar_por(\'NOMBRECLIENTE\')">CLIENTE'.$ind_cliente.'</th>';
    $html .= '<th style="width: 5%; cursor: pointer;" onclick="ordenar_por(\'ESTADO\')">EST'.$ind_estado.'</th>';
    $html .= '<th class="th_pend" style="width: 3.75%;" title="Facturas con líneas sin tipo de producto o sin medida">P</th>';
    $html .= '<th class="th_pend" style="width: 3.75%;" title="Facturas sin finca confirmada">F</th>';
    $html .= '<th class="th_pend" style="width: 3.75%;" title="Cajas sin entregar a la carguera">E</th>';
    $html .= '<th class="th_pend" style="width: 3.75%;" title="Cajas sin guía">G</th>';
    $html .= '<th style="width: 26%;">OPC</th>';
    $html .= '</tr></thead>';
    $html .= '<tbody>';

    // Cajas con guia de TODOS los consolidados en una sola consulta: el color
    // del icon-hash de cada fila se resuelve despues en memoria.
    $resumen_guias = resumen_guias_consolidados_dsft();

    // Pendientes (columna P) de los consolidados listados: 2 consultas
    // agrupadas para todo el listado, nunca una por fila. Igual que el
    // icon-hash, cada fila se resuelve despues en memoria.
    $codigos_listados = array();
    for($i=1; $i<=$numero; $i++)
        $codigos_listados[$i] = (int)$arreglo[$i-1]['CODIGO'];
    $resumen_pendientes = resumen_pendientes_consolidados_dsft($codigos_listados);
    // Estado del balance (#083), igual: consultas agrupadas para todo el listado.
    $resumen_balance    = resumen_balance_consolidados_dsft($codigos_listados);
    $letras_pendientes  = array(1 => "P", "F", "E", "G");

    for($i=0; $i<$numero; $i++)
        {
        $codigo  = (int)$arreglo[$i]['CODIGO'];
        $fecha   = htmlspecialchars((string)(isset($arreglo[$i]['FECHACONSOLIDADO']) ? $arreglo[$i]['FECHACONSOLIDADO'] : ''), ENT_QUOTES, 'UTF-8');
        $guia    = htmlspecialchars((string)(isset($arreglo[$i]['GUIA']) ? $arreglo[$i]['GUIA'] : ''), ENT_QUOTES, 'UTF-8');
        $marca   = htmlspecialchars((string)(isset($arreglo[$i]['NOMBREMARCACION']) ? $arreglo[$i]['NOMBREMARCACION'] : ''), ENT_QUOTES, 'UTF-8');
        $cliente = htmlspecialchars((string)(isset($arreglo[$i]['NOMBRECLIENTE']) ? $arreglo[$i]['NOMBRECLIENTE'] : ''), ENT_QUOTES, 'UTF-8');
        $estado_n = (int)$arreglo[$i]['ESTADO'];
        if($estado_n == 1)
            $estado_label = '<span style="color: #2e7d32; font-weight: bold;">ACT</span>';
        else
            $estado_label = '<span style="color: #888;">INA</span>';

        // Clic en cualquier parte de la fila abre el consolidado. Los iconos de
        // OPC son <a> y hacen lo suyo: clic_fila_consolidado() los deja pasar.
        $html .= '<tr class="grupo_consolidado" id="id_grupo_consolidado_'.$codigo.'" onclick="clic_fila_consolidado(event, '.$codigo.');">';
        $html .= '<td class="td_centro">'.$codigo.'</td>';
        $html .= '<td class="td_centro td_fec">'.$fecha.'</td>';
        $html .= '<td title="'.$guia.'"><strong>'.$guia.'</strong></td>';
        $html .= '<td title="'.$marca.'">'.$marca.'</td>';
        $html .= '<td title="'.$cliente.'">'.$cliente.'</td>';
        $html .= '<td class="td_centro">'.$estado_label.'</td>';
        // Pendientes: una celda por letra (P, F, E, G), con id para que la
        // consola las refresque despues de cada cambio en el detalle sin
        // recargar el listado. La clase td_pend las deja fuera del buscador.
        $conteo_pendientes = (is_array($resumen_pendientes) && isset($resumen_pendientes[$codigo])) ? $resumen_pendientes[$codigo] : null;
        $celdas_pendientes = celdas_pendientes_dsft($conteo_pendientes);
        for($k=1; $k<=4; $k++)
            {
            $letra = $letras_pendientes[$k];
            $html .= '<td class="td_centro td_pend" id="id_pend_'.strtolower($letra).'_'.$codigo.'"'
                .' title="'.htmlspecialchars($celdas_pendientes[$letra]["TITULO"], ENT_QUOTES, "UTF-8").'">'
                .$celdas_pendientes[$letra]["HTML"].'</td>';
            }
        $html .= '<td class="td_opc">';
        $html .= '<a onclick="dialog_crear_factura_manual('.$codigo.');" style="cursor:pointer; color:#2e7d32; margin-right:4px;" title="Crear factura manual"><i class="icon-clipboard-2"></i></a>';
        $html .= '<a onclick="dialog_subir_archivo('.$codigo.');" style="cursor:pointer; color:#88010e; margin-right:4px;" title="Subir archivo y procesar con IA"><i class="icon-upload"></i></a>';
        $html .= '<a onclick="toggle_menu_formato(this, '.$codigo.');" style="cursor:pointer; color:#2e7d32; margin-right:4px; position:relative;" title="Generar consolidado"><i class="icon-puzzle"></i></a>';
        $html .= '<a onclick="abrir_factura_cliente('.$codigo.');" style="cursor:pointer; color:#2196F3; margin-right:4px;" title="Factura cliente"><i class="icon-dollar"></i></a>';
        // Balance (#083): alerta y boton a la vez (gris, verde, azul o naranja).
        $estado_balance = estado_balance_consolidado_dsft((is_array($resumen_balance) && isset($resumen_balance[$codigo])) ? $resumen_balance[$codigo] : false);
        $html .= html_icono_balance_dsft($codigo, $estado_balance);
        // Guia (AWB) de todas las cajas del consolidado. El conteo sale del
        // resumen que se trajo ANTES del bucle, no de una consulta por fila.
        // El id deja repintarlo junto con la G (actualizar_pendientes_consolidado).
        $conteo_guias = isset($resumen_guias[$codigo])
                      ? $resumen_guias[$codigo]
                      : array("TOTAL" => 0, "CONGUIA" => 0, "GUIASDISTINTAS" => 0, "NUMEROGUIA" => "", "FECHAVUELO" => "", "SINNUMERO" => 0);
        $guia_total   = (int)$conteo_guias["TOTAL"];
        $guia_conguia = (int)$conteo_guias["CONGUIA"];
        $guia_titulo  = htmlspecialchars(titulo_icono_guia_dsft($conteo_guias), ENT_QUOTES, "UTF-8");
        $html .= '<a id="id_guia_consolidado_'.$codigo.'" onclick="sel_guia_abrir_consolidado('.$codigo.', this);" style="cursor:pointer; color:'.color_icono_guia_dsft($guia_total, $guia_conguia).'; margin-right:4px;" title="'.$guia_titulo.'"><i class="icon-hash"></i></a>';
        // Entrega a la carguera de todas las cajas pendientes del consolidado
        // (confirmar_entrega_consolidado() en la consola). Mismo icono y verde
        // que el "Confirmar entrega" de la factura. Los numeros del SI / NO se
        // piden al servidor al hacer clic, no salen del listado.
        $html .= '<a onclick="confirmar_entrega_consolidado('.$codigo.', this);" style="cursor:pointer; color:#2e7d32; margin-right:4px;" title="Confirmar entrega a la carguera de todas las cajas pendientes"><i class="icon-shipping"></i></a>';
        // El packing ya no esta en OPC: se genera por guia desde los datos del
        // consolidado (seccion PACKING POR GUIA, render_packing_guias_dsft).
        $html .= '<a href="javascript: muestra_trazabilidad_consolidado('.$codigo.');" title="Trazabilidad"><i class="icon-accessibility fg-teal"></i></a>';
        $html .= '<a href="javascript: devuelve_consolidado('.$codigo.');" title="Editar"><i class="icon-pencil fg-brown"></i></a>';
        $html .= '</td>';
        $html .= '</tr>';
        }

    $html .= '</tbody></table>';
    $html .= '<div style="text-align: right; font-size: 11px; color: #666; padding: 5px;">Total: '.$numero.' registros</div>';
    return $html;
    }

// ----------------------------------------------------------------------------
// PENDIENTES DEL LISTADO (columnas P, F, E y G): producto, finca, entrega y guia.
// Mismos criterios que la consola:
// - Facturas del consolidado: factura_finca con su CODIGOCONSOLIDADO, sin
//   filtro de ESTADO (igual que detalle_consolidado_dsft).
// - Caja: el par factura + NUMEROCAJA de las lineas vivas (ESTADO >= 0) con
//   numero (NUMEROCAJA > 0), igual que resumen_guias_consolidados_dsft y
//   cuenta_cajas_entregadas_dsft.
// - Caja sin numero (#073): una factura con lineas vivas sin numero de caja
//   (NUMEROCAJA vacio o 0) tiene UNA "caja sin numero". Cuenta como 1 caja
//   pendiente en E y en G hasta que se numeren sus lineas: nunca como
//   entregada ni con guia, aunque haya una fila vieja de la caja 0 (el JOIN a
//   caja_factura_finca solo toma lineas con numero).
// - P: facturas con alguna linea viva sin tipo o sin medida (LARGO vacio o 0,
//   #073). Se mira la LINEA y no la cabecera: el invoice copia el tipo de cada
//   linea y, en una factura con productos mezclados, el tipo se pone por caja
//   (doble clic en PROD). Una linea sin tipo y sin medida cuenta una sola vez.
// - F: facturas sin CODIGOFINCA (el boton rojo "Confirmar"; el auto-match por
//   nombre solo preselecciona y no cuenta como confirmada).
// - E: cajas sin ENTREGADA = 1.  G: cajas sin CODIGOGUIA > 0.
// ----------------------------------------------------------------------------

// Conteos de pendientes de los consolidados que se estan listando, en 2
// consultas agrupadas por consolidado (nunca una por fila). Devuelve, por
// codigo: FACTURAS, SINFINCA, LINEAS, LINEASSINPRODUCTO, LINEASSINMEDIDA,
// LINEASPENDIENTESP (sin tipo o sin medida, cada linea una vez),
// FACSINPRODUCTO (facturas con P pendiente), CAJAS (con numero + cajas sin
// numero), SINNUMERO (cajas sin numero: una por factura), ENTREGADAS y
// CONGUIA. Un consolidado sin facturas vuelve con todo en 0. Si falla una
// consulta devuelve false, para no mostrar "Sin facturas" donde en realidad no
// se pudo contar.
function resumen_pendientes_consolidados_dsft($codigos)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $resumen = array();
    if(!is_array($codigos) || count($codigos) == 0)
        return $resumen;

    // Codigos a int, sin ceros ni repetidos: van directo al IN (...).
    $valores       = array_values($codigos);
    $total_valores = count($valores);
    $lista_codigos = array();
    for($i=1; $i<=$total_valores; $i++)
        {
        $codigo = (int)$valores[$i-1];
        if($codigo <= 0 || isset($resumen[$codigo]))
            continue;
        $resumen[$codigo] = array(
            "FACTURAS"          => 0,
            "SINFINCA"          => 0,
            "LINEAS"            => 0,
            "LINEASSINPRODUCTO" => 0,
            "LINEASSINMEDIDA"   => 0,
            "LINEASPENDIENTESP" => 0,
            "FACSINPRODUCTO"    => 0,
            "CAJAS"             => 0,
            "SINNUMERO"         => 0,
            "ENTREGADAS"        => 0,
            "CONGUIA"           => 0
            );
        $lista_codigos[] = $codigo;
        }
    if(count($lista_codigos) == 0)
        return $resumen;
    $in_codigos = implode(",", $lista_codigos);

    // 1) Nivel factura: FACTURAS y SINFINCA. Va aparte porque una factura sin
    //    lineas igual cuenta para la finca.
    $sql_facturas = "SELECT
        ff.CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO,
        COUNT(*) AS FACTURAS,
        SUM(CASE WHEN COALESCE(ff.CODIGOFINCA, 0) = 0 THEN 1 ELSE 0 END) AS SINFINCA
        FROM factura_finca ff
        WHERE ff.CODIGOCONSOLIDADO IN (".$in_codigos.")
        GROUP BY ff.CODIGOCONSOLIDADO";
    $resultado_facturas = mysqli_query($link, $sql_facturas);
    if(!$resultado_facturas)
        return false;
    $numero_filas = mysqli_num_rows($resultado_facturas);
    for($i=1; $i<=$numero_filas; $i++)
        {
        $fila   = mysqli_fetch_assoc($resultado_facturas);
        $codigo = (int)$fila["CODIGOCONSOLIDADO"];
        if(!isset($resumen[$codigo]))
            continue;
        $resumen[$codigo]["FACTURAS"] = (int)$fila["FACTURAS"];
        $resumen[$codigo]["SINFINCA"] = (int)$fila["SINFINCA"];
        }

    // 2) Nivel linea / caja. El LEFT JOIN a caja_factura_finca repite cada
    //    linea por la anotacion de su caja: por eso las lineas se cuentan con
    //    COUNT(DISTINCT CODIGO) y las cajas con COUNT(DISTINCT factura-caja),
    //    asi el JOIN nunca infla los numeros. El JOIN solo toma lineas con
    //    numero de caja: la fila vieja de una "caja 0" no se mira nunca.
    //    COUNT(DISTINCT a, b) descarta la fila si a o b es NULL: por eso el IF
    //    deja la factura en NULL cuando la linea no cuenta.
    $sql_lineas = "SELECT
        ff.CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO,
        COUNT(DISTINCT d.CODIGO) AS LINEAS,
        COUNT(DISTINCT CASE WHEN COALESCE(d.CODIGOTIPOPRODUCTO, 0) = 0 THEN d.CODIGO END) AS LINEASSINPRODUCTO,
        COUNT(DISTINCT CASE WHEN COALESCE(d.LARGO, 0) <= 0 THEN d.CODIGO END) AS LINEASSINMEDIDA,
        COUNT(DISTINCT CASE WHEN COALESCE(d.CODIGOTIPOPRODUCTO, 0) = 0 OR COALESCE(d.LARGO, 0) <= 0 THEN d.CODIGO END) AS LINEASPENDIENTESP,
        COUNT(DISTINCT CASE WHEN COALESCE(d.CODIGOTIPOPRODUCTO, 0) = 0 OR COALESCE(d.LARGO, 0) <= 0 THEN d.CODIGOFACTURAFINCA END) AS FACSINPRODUCTO,
        COUNT(DISTINCT IF(d.NUMEROCAJA > 0, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS CAJASNUMERADAS,
        COUNT(DISTINCT CASE WHEN COALESCE(d.NUMEROCAJA, 0) <= 0 THEN d.CODIGOFACTURAFINCA END) AS SINNUMERO,
        COUNT(DISTINCT IF(c.ENTREGADA = 1, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS ENTREGADAS,
        COUNT(DISTINCT IF(c.CODIGOGUIA > 0, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS CONGUIA
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        LEFT JOIN caja_factura_finca c
               ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
              AND c.NUMEROCAJA = d.NUMEROCAJA
              AND d.NUMEROCAJA > 0
        ".sql_union_cajas_fisicas_dsft("d", true, "consolidado", $in_codigos)."
        WHERE ff.CODIGOCONSOLIDADO IN (".$in_codigos.")
          AND d.ESTADO >= 0
        GROUP BY ff.CODIGOCONSOLIDADO";
    $resultado_lineas = mysqli_query($link, $sql_lineas);
    if(!$resultado_lineas)
        return false;
    $numero_filas = mysqli_num_rows($resultado_lineas);
    for($i=1; $i<=$numero_filas; $i++)
        {
        $fila   = mysqli_fetch_assoc($resultado_lineas);
        $codigo = (int)$fila["CODIGOCONSOLIDADO"];
        if(!isset($resumen[$codigo]))
            continue;
        $resumen[$codigo]["LINEAS"]            = (int)$fila["LINEAS"];
        $resumen[$codigo]["LINEASSINPRODUCTO"] = (int)$fila["LINEASSINPRODUCTO"];
        $resumen[$codigo]["LINEASSINMEDIDA"]   = (int)$fila["LINEASSINMEDIDA"];
        $resumen[$codigo]["LINEASPENDIENTESP"] = (int)$fila["LINEASPENDIENTESP"];
        $resumen[$codigo]["FACSINPRODUCTO"]    = (int)$fila["FACSINPRODUCTO"];
        $resumen[$codigo]["SINNUMERO"]         = (int)$fila["SINNUMERO"];
        $resumen[$codigo]["CAJAS"]             = (int)$fila["CAJASNUMERADAS"] + (int)$fila["SINNUMERO"];
        $resumen[$codigo]["ENTREGADAS"]        = (int)$fila["ENTREGADAS"];
        $resumen[$codigo]["CONGUIA"]           = (int)$fila["CONGUIA"];
        }
    return $resumen;
    }

// Una celda de pendientes: el contenido (HTML) y su title. Rojo en negrita =
// cuantos faltan; verde = completo; gris = no aplica, sin facturas o sin dato.
function celda_pendiente_dsft($contenido, $estado, $titulo)
    {
    if($estado == "rojo")
        $estilo = "color: #c62828; font-weight: bold;";
    else if($estado == "verde")
        $estilo = "color: #2e7d32;";
    else
        $estilo = "color: #bdbdbd;";
    return array("HTML" => '<span style="'.$estilo.'">'.$contenido.'</span>', "TITULO" => $titulo);
    }

// "1 linea" / "3 lineas", para los title.
function texto_lineas_dsft($cantidad)
    {
    $cantidad = (int)$cantidad;
    return ($cantidad == 1) ? "1 línea" : $cantidad." líneas";
    }

// Las 4 celdas de pendientes (P, F, E, G) de UN consolidado, a partir de su
// conteo (una entrada de resumen_pendientes_consolidados_dsft). Devuelve, por
// letra, array("HTML", "TITULO"):
//   numero en rojo = cuantos faltan (P y F cuentan facturas, E y G cajas);
//   ✓ verde = completo; "–" gris = no aplica (P sin lineas; E y G sin cajas);
//   "—" gris en las cuatro = consolidado sin facturas; "?" gris = no se pudo
//   contar.
function celdas_pendientes_dsft($conteo)
    {
    $celdas = array();
    $letras = array(1 => "P", "F", "E", "G");
    if(!is_array($conteo))
        {
        for($i=1; $i<=4; $i++)
            $celdas[$letras[$i]] = celda_pendiente_dsft("?", "gris", "No se pudieron calcular los pendientes");
        return $celdas;
        }
    $facturas = isset($conteo["FACTURAS"]) ? (int)$conteo["FACTURAS"] : 0;
    if($facturas == 0)
        {
        for($i=1; $i<=4; $i++)
            $celdas[$letras[$i]] = celda_pendiente_dsft("&mdash;", "gris", "Sin facturas");
        return $celdas;
        }

    $sin_finca             = (int)$conteo["SINFINCA"];
    $lineas                = (int)$conteo["LINEAS"];
    $lineas_sin_producto   = (int)$conteo["LINEASSINPRODUCTO"];
    $lineas_sin_medida     = isset($conteo["LINEASSINMEDIDA"]) ? (int)$conteo["LINEASSINMEDIDA"] : 0;
    $facturas_sin_producto = (int)$conteo["FACSINPRODUCTO"];
    $cajas                 = (int)$conteo["CAJAS"];
    $sin_numero            = isset($conteo["SINNUMERO"]) ? (int)$conteo["SINNUMERO"] : 0;
    $entregadas            = (int)$conteo["ENTREGADAS"];
    $con_guia              = (int)$conteo["CONGUIA"];

    // "de 1 factura" / "de 5 facturas"; "en 1 factura" / "en las 5 facturas".
    $de_facturas = $facturas." ".(($facturas == 1) ? "factura" : "facturas");
    $en_facturas = ($facturas == 1) ? "1 factura" : "las ".$facturas." facturas";
    $de_cajas    = $cajas." ".(($cajas == 1) ? "caja" : "cajas");
    // La caja sin numero cuenta en E y G; el title lo aclara.
    $nota_sin_numero = "";
    if($sin_numero > 0)
        $nota_sin_numero = ($sin_numero == 1) ? " (1 es una caja sin número)" : " (".$sin_numero." son cajas sin número)";

    // P = producto: facturas con lineas sin tipo o sin medida.
    if($lineas == 0)
        $celdas["P"] = celda_pendiente_dsft("&ndash;", "gris", "Producto: sin líneas");
    else if($facturas_sin_producto > 0)
        {
        $partes_p = array();
        if($lineas_sin_producto > 0)
            $partes_p[] = texto_lineas_dsft($lineas_sin_producto)." sin tipo";
        if($lineas_sin_medida > 0)
            $partes_p[] = texto_lineas_dsft($lineas_sin_medida)." sin medida";
        $titulo_p = "Producto: ".$facturas_sin_producto." de ".$de_facturas." con líneas pendientes (".implode(", ", $partes_p).")";
        $celdas["P"] = celda_pendiente_dsft($facturas_sin_producto, "rojo", $titulo_p);
        }
    else
        $celdas["P"] = celda_pendiente_dsft("&#10003;", "verde", "Producto: tipo y medida completos en ".$en_facturas);

    // F = finca: facturas sin finca confirmada.
    if($sin_finca > 0)
        $celdas["F"] = celda_pendiente_dsft($sin_finca, "rojo", "Finca: ".$sin_finca." de ".$de_facturas." sin confirmar");
    else
        $celdas["F"] = celda_pendiente_dsft("&#10003;", "verde", "Finca: confirmada en ".$en_facturas);

    // E = entrega a la carguera y G = guia: cuentan cajas; sin cajas no aplican.
    if($cajas == 0)
        {
        $celdas["E"] = celda_pendiente_dsft("&ndash;", "gris", "Entrega: sin cajas");
        $celdas["G"] = celda_pendiente_dsft("&ndash;", "gris", "Guía: sin cajas");
        }
    else
        {
        if($entregadas < $cajas)
            $celdas["E"] = celda_pendiente_dsft($cajas - $entregadas, "rojo", "Entrega: ".($cajas - $entregadas)." de ".$de_cajas." sin entregar".$nota_sin_numero);
        else
            $celdas["E"] = celda_pendiente_dsft("&#10003;", "verde", "Entrega: ".(($cajas == 1) ? "1 caja entregada" : "las ".$cajas." cajas entregadas"));
        if($con_guia < $cajas)
            $celdas["G"] = celda_pendiente_dsft($cajas - $con_guia, "rojo", "Guía: ".($cajas - $con_guia)." de ".$de_cajas." sin guía".$nota_sin_numero);
        else
            $celdas["G"] = celda_pendiente_dsft("&#10003;", "verde", "Guía: ".(($cajas == 1) ? "1 caja con guía" : "las ".$cajas." cajas con guía"));
        }

    return $celdas;
    }

// AJAX: las 4 celdas de pendientes de un consolidado, como JSON
// ({"P": {"HTML", "TITULO"}, "F": ..., "E": ..., "G": ...}), para que la consola
// las refresque despues de cada cambio sin recargar todo el listado. Trae
// ademas "GUIA": {"COLOR", "TITULO"}, el icono # de OPC de la misma fila, para
// repintarlo junto con la G (#073): antes quedaba amarillo con la G en rojo.
function render_pendientes_consolidado_dsft($codigo_consolidado)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return "";
    $resumen = resumen_pendientes_consolidados_dsft(array(1 => $codigo_consolidado));
    $conteo  = (is_array($resumen) && isset($resumen[$codigo_consolidado])) ? $resumen[$codigo_consolidado] : null;
    $celdas  = celdas_pendientes_dsft($conteo);

    $resumen_guias = resumen_guias_consolidados_dsft($codigo_consolidado);
    $conteo_guias  = isset($resumen_guias[$codigo_consolidado])
                   ? $resumen_guias[$codigo_consolidado]
                   : array("TOTAL" => 0, "CONGUIA" => 0, "GUIASDISTINTAS" => 0, "NUMEROGUIA" => "", "FECHAVUELO" => "", "SINNUMERO" => 0);
    $celdas["GUIA"] = array(
        "COLOR"  => color_icono_guia_dsft($conteo_guias["TOTAL"], $conteo_guias["CONGUIA"]),
        "TITULO" => titulo_icono_guia_dsft($conteo_guias)
        );
    // #083: el icono de balance de la misma fila.
    $resumen_balance = resumen_balance_consolidados_dsft(array($codigo_consolidado));
    $estado_balance  = estado_balance_consolidado_dsft(is_array($resumen_balance) ? $resumen_balance[$codigo_consolidado] : false);
    $celdas["BALANCE"] = array("COLOR" => $estado_balance["COLOR"], "TITULO" => $estado_balance["TITULO"]);
    return json_encode($celdas);
    }

// Pendientes de cada factura de un consolidado, con las mismas definiciones
// que las celdas P, F, E y G del listado (resumen_pendientes_consolidados_dsft),
// pero por factura:
//   P = alguna linea viva sin tipo de producto o sin medida;
//   F = finca sin confirmar;
//   E = alguna caja sin entregar a la carguera, o lineas sin numero de caja;
//   G = alguna caja sin guia, o lineas sin numero de caja.
// Es una sola consulta agrupada por factura para todo el consolidado (nunca
// una por tarjeta): el LEFT JOIN a las lineas vivas deja tambien las facturas
// sin lineas (cuentan para F). Igual que en el listado, las lineas se cuentan
// con COUNT(DISTINCT CODIGO) y las cajas con COUNT(DISTINCT factura-caja), asi
// el JOIN a caja_factura_finca no infla nada; una caja sin fila en
// caja_factura_finca cuenta como no entregada y sin guia, y las lineas sin
// numero de caja no miran esa tabla. SINFINCA va con MAX() aunque es el mismo
// valor en todo el grupo, para que la consulta sirva con ONLY_FULL_GROUP_BY.
// Devuelve, por codigo de factura (todas las del consolidado): PENDIENTES (las
// letras de lo que falta, "" si nada) y TITULO (el title del nombre en la
// cabecera de la tarjeta: "Pendiente: producto (3 lineas), medida (1 linea),
// finca, caja sin numero (2 lineas), entrega (2 cajas), guia (2 cajas)" o
// "Todo listo"; entrega y guia cuentan las cajas con numero, y la caja sin
// numero va aparte; en la tarjeta va debajo del nombre completo de la
// factura). false si falla la consulta.
function pendientes_por_factura_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;

    $sql = "SELECT
        ff.CODIGO AS CODIGO,
        MAX(CASE WHEN COALESCE(ff.CODIGOFINCA, 0) = 0 THEN 1 ELSE 0 END) AS SINFINCA,
        COUNT(DISTINCT CASE WHEN COALESCE(d.CODIGOTIPOPRODUCTO, 0) = 0 THEN d.CODIGO END) AS LINEASSINPRODUCTO,
        COUNT(DISTINCT CASE WHEN COALESCE(d.LARGO, 0) <= 0 THEN d.CODIGO END) AS LINEASSINMEDIDA,
        COUNT(DISTINCT CASE WHEN COALESCE(d.NUMEROCAJA, 0) <= 0 THEN d.CODIGO END) AS LINEASSINCAJA,
        COUNT(DISTINCT IF(d.NUMEROCAJA > 0, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS CAJAS,
        COUNT(DISTINCT IF(c.ENTREGADA = 1, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS ENTREGADAS,
        COUNT(DISTINCT IF(c.CODIGOGUIA > 0, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS CONGUIA
        FROM factura_finca ff
        LEFT JOIN detalle_factura_finca d
               ON d.CODIGOFACTURAFINCA = ff.CODIGO
              AND d.ESTADO >= 0
        LEFT JOIN caja_factura_finca c
               ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
              AND c.NUMEROCAJA = d.NUMEROCAJA
              AND d.NUMEROCAJA > 0
        ".sql_union_cajas_fisicas_dsft("d", true, "consolidado", $codigo_consolidado)."
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
        GROUP BY ff.CODIGO";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return false;

    $pendientes   = array();
    $numero_filas = mysqli_num_rows($resultado);
    for($i=1; $i<=$numero_filas; $i++)
        {
        $fila            = mysqli_fetch_assoc($resultado);
        $lineas_sin_tipo = (int)$fila["LINEASSINPRODUCTO"];
        $lineas_sin_med  = (int)$fila["LINEASSINMEDIDA"];
        $lineas_sin_caja = (int)$fila["LINEASSINCAJA"];
        $cajas           = (int)$fila["CAJAS"];
        $sin_entregar    = $cajas - (int)$fila["ENTREGADAS"];
        $sin_guia        = $cajas - (int)$fila["CONGUIA"];
        $letras          = "";
        $partes          = array();
        if($lineas_sin_tipo > 0 || $lineas_sin_med > 0)
            $letras .= "P";
        if($lineas_sin_tipo > 0)
            $partes[] = "producto (".texto_lineas_dsft($lineas_sin_tipo).")";
        if($lineas_sin_med > 0)
            $partes[] = "medida (".texto_lineas_dsft($lineas_sin_med).")";
        if((int)$fila["SINFINCA"] > 0)
            {
            $letras  .= "F";
            $partes[] = "finca";
            }
        if($lineas_sin_caja > 0)
            $partes[] = "caja sin número (".texto_lineas_dsft($lineas_sin_caja).")";
        if($sin_entregar > 0 || $lineas_sin_caja > 0)
            $letras .= "E";
        if($sin_entregar > 0)
            $partes[] = "entrega (".(($sin_entregar == 1) ? "1 caja" : $sin_entregar." cajas").")";
        if($sin_guia > 0 || $lineas_sin_caja > 0)
            $letras .= "G";
        if($sin_guia > 0)
            $partes[] = "guía (".(($sin_guia == 1) ? "1 caja" : $sin_guia." cajas").")";
        $pendientes[(int)$fila["CODIGO"]] = array(
            "PENDIENTES" => $letras,
            "TITULO"     => ($letras == "") ? "Todo listo" : "Pendiente: ".implode(", ", $partes)
            );
        }
    return $pendientes;
    }

// AJAX: los pendientes de las facturas del consolidado (pendientes_por_factura_dsft),
// en una sola llamada para todo el consolidado. Lo usan el boton PENDIENTES del
// detalle (expandir_facturas_pendientes() en la consola) y el repintado del
// nombre de cada tarjeta, rojo o verde (actualizar_estado_tarjetas()). Se
// calcula en cada llamada, para que siempre este al dia.
// Devuelve JSON {"FACTURAS": [{"CODIGO": 12, "PENDIENTES": "FE", "TITULO":
// "Pendiente: ..."}, ...], "LISTAS": [{"CODIGO": 13, "TITULO": "Todo listo"},
// ...], "BALANCE": [{"CODIGO", "CAMBIOS", "TEXTO", "TITULO"}]}: en FACTURAS
// las que tienen algo pendiente (con las letras de lo que les falta), en
// LISTAS las que no y en BALANCE la etiqueta de las transmitidas al balance
// (#084). {"ERROR": "..."} si el consolidado no es valido o falla la
// consulta.
function facturas_pendientes_consolidado_dsft($codigo_consolidado)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return json_encode(array("ERROR" => "Consolidado inválido"));

    $pendientes = pendientes_por_factura_dsft($codigo_consolidado);
    if($pendientes === false)
        return json_encode(array("ERROR" => "No se pudieron calcular los pendientes"));

    $facturas       = array();
    $listas         = array();
    $codigos        = array_keys($pendientes);
    $total_facturas = count($codigos);
    for($i=1; $i<=$total_facturas; $i++)
        {
        $codigo = $codigos[$i-1];
        if($pendientes[$codigo]["PENDIENTES"] != "")
            $facturas[] = array("CODIGO" => $codigo, "PENDIENTES" => $pendientes[$codigo]["PENDIENTES"], "TITULO" => $pendientes[$codigo]["TITULO"]);
        else
            $listas[] = array("CODIGO" => $codigo, "TITULO" => $pendientes[$codigo]["TITULO"]);
        }
    // #084: la etiqueta EN BALANCE de las facturas transmitidas (azul, o
    // naranja "con cambios"), para repintarla sin recargar.
    return json_encode(array("FACTURAS" => $facturas, "LISTAS" => $listas, "BALANCE" => etiquetas_balance_facturas_dsft($codigo_consolidado)));
    }

// Devuelve un consolidado como JSON para llenar el formulario.
function devuelve_consolidado_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo == 0)
        return json_encode(array("ERROR" => "Codigo invalido"));

    $sql = "SELECT CODIGO, FECHACONSOLIDADO, GUIA, CODIGOMARCACION, CODIGOCLIENTE,
        CODIGOTRUCK, CODIGOAGENCIA, CODIGOPAIS, OBSERVACIONES, ESTADO
        FROM consolidado WHERE CODIGO = ".$codigo;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return json_encode(array("ERROR" => "Consolidado no encontrado"));

    $fila = mysqli_fetch_array($resultado);
    $respuesta = array();
    $respuesta['CODIGO']          = $fila['CODIGO'];
    $respuesta['FECHACONSOLIDADO']      = $fila['FECHACONSOLIDADO'];
    $respuesta['GUIA']            = $fila['GUIA'];
    $respuesta['CODIGOMARCACION'] = $fila['CODIGOMARCACION'];
    $respuesta['CODIGOCLIENTE']   = $fila['CODIGOCLIENTE'];
    $respuesta['CODIGOTRUCK']     = $fila['CODIGOTRUCK'];
    $respuesta['CODIGOAGENCIA']   = $fila['CODIGOAGENCIA'];
    $respuesta['CODIGOPAIS']      = $fila['CODIGOPAIS'];
    $respuesta['OBSERVACIONES']   = $fila['OBSERVACIONES'];
    $respuesta['ESTADO']          = $fila['ESTADO'];
    // #083: con algo transmitido al balance, el cliente y la marcacion no cambian.
    $respuesta['TRANSMITIDO']     = documento_transmitido_dsft("CONSOLIDADO", $codigo) ? 1 : 0;
    $respuesta['AVISOBALANCE']    = aviso_transmitido_balance_dsft();

    return json_encode($respuesta, JSON_UNESCAPED_UNICODE);
    }

// INSERT si $codigo == 0, UPDATE si > 0. Los FK con valor 0 se guardan NULL.
// La GUIA ya NO se escribe en consolidado.GUIA -> se maneja por la tabla
// guia_consolidado (uno a muchos). La columna legacy queda en la BD pero
// no se toca desde esta consola.
function graba_consolidado_dsft($codigo, $fechaconsolidado, $codigomarcacion, $codigocliente, $codigotruck, $codigopais, $codigoagencia, $observaciones, $estado, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Validaciones identicas al cliente JS.
    $fechaconsolidado = trim((string)$fechaconsolidado);
    if($fechaconsolidado == "")
        return "Por favor ingrese la FECHA del consolidado";
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaconsolidado))
        return "FECHA del consolidado con formato invalido (Y-m-d)";

    $codigo          = (int)$codigo;
    $codigo_usuario  = (int)$codigo_usuario;
    $estado          = (int)$estado;
    $codigomarcacion = (int)$codigomarcacion;
    $codigocliente   = (int)$codigocliente;
    $codigotruck     = (int)$codigotruck;
    $codigopais      = (int)$codigopais;
    $codigoagencia   = (int)$codigoagencia;

    if($codigomarcacion <= 0)
        return "Por favor seleccione la MARCACION";

    // FK = 0 -> NULL en SQL (excepto CODIGOMARCACION que ya validamos > 0).
    $valor_codigocliente = ($codigocliente == 0) ? "NULL" : $codigocliente;
    $valor_codigotruck   = ($codigotruck   == 0) ? "NULL" : $codigotruck;
    $valor_codigopais    = ($codigopais    == 0) ? "NULL" : $codigopais;
    $valor_codigoagencia = ($codigoagencia == 0) ? "NULL" : $codigoagencia;

    // Escape de strings (sobrescribir misma variable).
    $fechaconsolidado = mysqli_real_escape_string($link, $fechaconsolidado);
    $observaciones = mysqli_real_escape_string($link, strtoupper(trim((string)$observaciones)));

    if($codigo == 0)
        {
        // GUIA y DESTINO quedan en la BD pero la consola no los escribe.
        // MEDIDASCM se prellena con las medidas por defecto; despues se edita
        // desde el boton MEDIDAS de la consola.
        $medidas_defecto = medidas_cm_a_texto_dsft(medidas_cm_defecto_dsft());
        $sql = "INSERT INTO consolidado (
            CODIGO, FECHACONSOLIDADO, CODIGOMARCACION, CODIGOCLIENTE, CODIGOTRUCK,
            CODIGOAGENCIA, CODIGOPAIS, OBSERVACIONES, MEDIDASCM,
            ESTADO, CODIGOUSUARIOREGISTRA, FECHAREGISTRO
        ) VALUES (
            0, '".$fechaconsolidado."', ".$codigomarcacion.", ".$valor_codigocliente.", ".$valor_codigotruck.",
            ".$valor_codigoagencia.", ".$valor_codigopais.", '".$observaciones."', '".$medidas_defecto."',
            ".$estado.", ".$codigo_usuario.", NOW()
        )";
        }
    else
        {
        // #083: con algo transmitido al balance no cambian el cliente ni la
        // marcacion (los demas datos si).
        $resultado_actual = mysqli_query($link, "SELECT
            COALESCE(CODIGOMARCACION, 0) AS CODIGOMARCACION,
            COALESCE(CODIGOCLIENTE, 0) AS CODIGOCLIENTE
            FROM consolidado
            WHERE CODIGO = ".$codigo);
        if(!$resultado_actual)
            return "No se pudo grabar el consolidado";
        if(mysqli_num_rows($resultado_actual) > 0)
            {
            $actual = mysqli_fetch_assoc($resultado_actual);
            if((int)$actual["CODIGOMARCACION"] != $codigomarcacion || (int)$actual["CODIGOCLIENTE"] != $codigocliente)
                {
                $bloqueo = bloqueo_balance_dsft("CONSOLIDADO", $codigo);
                if($bloqueo != "")
                    return $bloqueo;
                }
            }
        // GUIA y DESTINO no se tocan en el UPDATE.
        $sql = "UPDATE consolidado SET
            FECHACONSOLIDADO            = '".$fechaconsolidado."',
            CODIGOMARCACION       = ".$codigomarcacion.",
            CODIGOCLIENTE         = ".$valor_codigocliente.",
            CODIGOTRUCK           = ".$valor_codigotruck.",
            CODIGOAGENCIA         = ".$valor_codigoagencia.",
            CODIGOPAIS            = ".$valor_codigopais.",
            OBSERVACIONES         = '".$observaciones."',
            ESTADO                = ".$estado.",
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            FECHAMODIFICACION     = NOW()
            WHERE CODIGO = ".$codigo;
        }

    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }

// Eliminacion logica: ESTADO = -1. NO hace DELETE fisico.
function elimina_consolidado_dsft($codigo, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo         = (int)$codigo;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo == 0)
        return "Codigo invalido";

    // #083: lo transmitido al balance no se cambia.
    $bloqueo = bloqueo_balance_dsft("CONSOLIDADO", $codigo);
    if($bloqueo != "")
        return $bloqueo;

    $sql = "UPDATE consolidado SET
        ESTADO                = -1,
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO = ".$codigo;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }

// Devuelve HTML formateado con la trazabilidad (quien registro/modifico, cuando).
function trazabilidad_consolidado_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo == 0)
        return "Codigo invalido";

    $sql = "SELECT CODIGO, GUIA, FECHACONSOLIDADO,
        CODIGOUSUARIOREGISTRA, FECHAREGISTRO,
        CODIGOUSUARIOMODIFICA, FECHAMODIFICACION
        FROM consolidado WHERE CODIGO = ".$codigo;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return "Consolidado no encontrado";

    $fila = mysqli_fetch_array($resultado);

    $usuario_reg = (isset($fila['CODIGOUSUARIOREGISTRA']) && $fila['CODIGOUSUARIOREGISTRA'] !== null) ? $fila['CODIGOUSUARIOREGISTRA'] : "N/A";
    $fecha_reg   = (isset($fila['FECHAREGISTRO'])         && $fila['FECHAREGISTRO']         !== null) ? $fila['FECHAREGISTRO']         : "N/A";
    $usuario_mod = (isset($fila['CODIGOUSUARIOMODIFICA']) && $fila['CODIGOUSUARIOMODIFICA'] !== null) ? $fila['CODIGOUSUARIOMODIFICA'] : "N/A";
    $fecha_mod   = (isset($fila['FECHAMODIFICACION'])     && $fila['FECHAMODIFICACION']     !== null) ? $fila['FECHAMODIFICACION']     : "N/A";

    $html  = '<div style="font-size: 12px; line-height: 1.7;">';
    $html .= '<b>Consolidado:</b> ('.$fila['CODIGO'].') GUIA: '.htmlspecialchars((string)$fila['GUIA'], ENT_QUOTES, 'UTF-8').' / FECHA: '.htmlspecialchars((string)$fila['FECHACONSOLIDADO'], ENT_QUOTES, 'UTF-8').'<br><br>';
    $html .= '<b>Registrado por usuario:</b> '.htmlspecialchars((string)$usuario_reg, ENT_QUOTES, 'UTF-8').'<br>';
    $html .= '<b>Fecha registro:</b> '.htmlspecialchars((string)$fecha_reg, ENT_QUOTES, 'UTF-8').'<br><br>';
    $html .= '<b>Ultima modificacion por usuario:</b> '.htmlspecialchars((string)$usuario_mod, ENT_QUOTES, 'UTF-8').'<br>';
    $html .= '<b>Fecha modificacion:</b> '.htmlspecialchars((string)$fecha_mod, ENT_QUOTES, 'UTF-8').'<br>';
    $html .= '</div>';
    return $html;
    }


// Devuelve el HTML completo del detalle del consolidado: una "tarjeta" por
// cada factura asignada (factura_finca.CODIGOCONSOLIDADO = $codigo_consolidado).
// Cada tarjeta tiene: cabecera, metadata, grid posicional 60% + area PDF 40%,
// y totales con check de cuadre subtotal-detalle vs total-cabecera.
function detalle_consolidado_dsft($codigo_consolidado)
    {   
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return "Consolidado invalido";

    $sql_ff = "SELECT ff.CODIGO, ff.FINCA, ff.RUCFINCA, ff.CLIENTEMARCACION,
        ff.NUMEROFACTURA, ff.FECHAFACTURACION, ff.PAISDESTINO,
        ff.GUIA, ff.SUBTOTAL, ff.TOTAL, ff.CODIGOADJUNTO, ff.ESTADO,
        ff.CODIGOFINCA, ff.CODIGOTIPOPRODUCTO,
        ac.NOMBREARCHIVO, ac.MIMETYPE
        FROM factura_finca ff
        LEFT JOIN archivo_correo ac ON ff.CODIGOADJUNTO = ac.CODIGO
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
        ORDER BY ff.FINCA, ff.NUMEROFACTURA";
    $res_ff = mysqli_query($link, $sql_ff);
    if(!$res_ff || mysqli_num_rows($res_ff) == 0)
        return "<p style='color:#888; text-align:center;'>No hay facturas asignadas a este consolidado.</p>";

    // Opciones de finca (proveedor con codigo_tipo_proveedor = 1) reutilizadas
    // en el Select2 de "Confirmar finca" del header de cada tarjeta.
    $opciones_fincas = "";
    $sql_fincas      = "SELECT p.codigo_proveedor AS CODIGO, p.nombre_proveedor AS NOMBRE
        FROM proveedor p
        WHERE p.codigo_tipo_proveedor = 1
        ORDER BY p.nombre_proveedor";
    $res_fincas      = mysqli_query($link, $sql_fincas);
    if($res_fincas)
        {
        $total_fincas = mysqli_num_rows($res_fincas);
        for($fi=1; $fi<=$total_fincas; $fi++)
            {
            $prov             = mysqli_fetch_assoc($res_fincas);
            $opciones_fincas .= '<option value="'.(int)$prov["CODIGO"].'">'
                .htmlspecialchars((string)$prov["NOMBRE"], ENT_QUOTES, "UTF-8")
                .'</option>';
            }
        }

    // Opciones de tipo de producto (activos) reutilizadas en el Select2 de
    // "tipo" del header de cada tarjeta.
    $sql_tipos = "SELECT CODIGO, NOMBRE
        FROM tipo_producto
        WHERE ESTADO = 1
        ORDER BY NOMBRE";
    $res_tipos      = mysqli_query($link, $sql_tipos);
    $opciones_tipos = "";
    if($res_tipos)
        {
        $total_tipos = mysqli_num_rows($res_tipos);
        for($ti=1; $ti<=$total_tipos; $ti++)
            {
            $tipo            = mysqli_fetch_assoc($res_tipos);
            $opciones_tipos .= '<option value="'.(int)$tipo["CODIGO"].'">'
                .htmlspecialchars((string)$tipo["NOMBRE"], ENT_QUOTES, "UTF-8")
                .'</option>';
            }
        }

    $total_ff = mysqli_num_rows($res_ff);
    $html     = "";

    // Pendientes de todas las facturas, en una sola consulta: pintan el nombre
    // de cada tarjeta en rojo o verde (ver la cabecera mas abajo).
    $pendientes = pendientes_por_factura_dsft($codigo_consolidado);

    // Facturas transmitidas al balance (#083, #084), en una consulta: llevan
    // la etiqueta EN BALANCE (en naranja y "con cambios" si lo que iria hoy al
    // balance ya no es lo transmitido). Lo que quita la factura o le cambia la
    // cuenta (finca y quitar) se ve apagado, con el aviso en el title; lo que
    // cambia montos (grilla, tipo, regenerar, medidas) sigue permitido.
    $transmitidas   = facturas_transmitidas_consolidado_dsft($codigo_consolidado);
    $titulo_balance = htmlspecialchars(aviso_transmitido_balance_dsft(), ENT_QUOTES, "UTF-8");

    // Linea sobre las tarjetas: cuantas facturas hay y, pegados al texto, tres
    // botones (funciones de la consola):
    //   PENDIENTES: expande solo las facturas con algo pendiente y contrae las
    //               demas (expandir_facturas_pendientes(); lo calcula
    //               facturas_pendientes_consolidado_dsft en cada clic);
    //   EXPANDIR y CONTRAER: todas a la vez (expandir_todas_facturas() y
    //               contraer_todas_facturas()).
    // Solo aparece con facturas: sin ninguna, la funcion ya devolvio el aviso
    // de arriba. Botones con el estilo de ACTUALIZAR del listado, en chico; el
    // texto es corto y el detalle va en el title.
    $estilo_boton = 'background-color: #ffffff; color: #000000; border: 1px solid #c0c0c0; padding: 2px 10px; cursor: pointer; font-size: 11px; font-weight: bold;';
    $html .= '<div id="id_barra_facturas_detalle" style="display: flex; align-items: center; margin-top: 10px; font-size: 12px; color: #555;">';
    $html .= '<span><strong>'.$total_ff.'</strong> '.(($total_ff == 1) ? 'factura' : 'facturas').'</span>';
    $html .= '<span style="margin-left: 12px;">';
    $html .= '<button type="button" id="id_boton_facturas_pendientes" onclick="expandir_facturas_pendientes('.$codigo_consolidado.');" style="'.$estilo_boton.'" title="Expandir solo las facturas que tienen algo pendiente (líneas sin tipo de producto, finca sin confirmar, cajas sin entregar o sin guía) y contraer las demás">PENDIENTES</button>';
    $html .= '<button type="button" onclick="expandir_todas_facturas();" style="'.$estilo_boton.' margin-left: 6px;" title="Mostrar el contenido de todas las facturas">EXPANDIR</button>';
    $html .= '<button type="button" onclick="contraer_todas_facturas();" style="'.$estilo_boton.' margin-left: 6px;" title="Ocultar el contenido de todas las facturas (quedan a la vista la cabecera y los totales)">CONTRAER</button>';
    $html .= '</span>';
    $html .= '</div>';

    for($f=1; $f<=$total_ff; $f++)
        {
        $ff         = mysqli_fetch_assoc($res_ff);
        $codigo_ff  = (int)$ff["CODIGO"];
        $finca      = htmlspecialchars((string)$ff["FINCA"], ENT_QUOTES, "UTF-8");
        $marca      = htmlspecialchars((string)$ff["CLIENTEMARCACION"], ENT_QUOTES, "UTF-8");
        $nfac       = htmlspecialchars((string)$ff["NUMEROFACTURA"], ENT_QUOTES, "UTF-8");
        $fecha      = htmlspecialchars((string)$ff["FECHAFACTURACION"], ENT_QUOTES, "UTF-8");
        $pais       = htmlspecialchars((string)$ff["PAISDESTINO"], ENT_QUOTES, "UTF-8");
        $guia       = htmlspecialchars((string)$ff["GUIA"], ENT_QUOTES, "UTF-8");
        $total_cab  = (float)$ff["TOTAL"];
        $codigo_adj   = (int)$ff["CODIGOADJUNTO"];
        $nombre_adj   = htmlspecialchars((string)$ff["NOMBREARCHIVO"], ENT_QUOTES, "UTF-8");
        $es_pdf       = (stripos((string)$ff["MIMETYPE"], "pdf") !== false)
            || (strtolower(substr((string)$ff["NOMBREARCHIVO"], -4)) == ".pdf");
        $codigo_finca = (int)$ff["CODIGOFINCA"];
        $bloqueada    = isset($transmitidas[$codigo_ff]);
        $no_edita     = $bloqueada ? ' disabled title="'.$titulo_balance.'"' : '';   // solo la finca

        // Auto-match: si la factura aun no tiene CODIGOFINCA, se pre-selecciona
        // la finca sugerida por el nombre y el RUC leidos (ver
        // finca_sugerida_dsft). El motivo va en el title de esa opcion: Select2
        // muestra el title de la opcion elegida al pasar el mouse por el
        // selector, asi se ve solo mientras siga elegida la sugerida. Sin
        // sugerencia porque una regla dio varias fincas ("Sin sugerencia:
        // ..."), va en el title de "-- CONFIRMAR FINCA --", que es la elegida.
        $motivo_finca = "";
        if($codigo_finca == 0)
            $codigo_finca = finca_sugerida_dsft($ff["FINCA"], $ff["RUCFINCA"], $motivo_finca);
        $titulo_finca = ($motivo_finca != "") ? ' title="'.htmlspecialchars($motivo_finca, ENT_QUOTES, "UTF-8").'"' : '';

        // Pre-seleccionar la finca actual en las opciones del select.
        $titulo_sin_finca = "";
        if($codigo_finca > 0)
            $opciones_seleccionadas = str_replace(
                'value="'.$codigo_finca.'"',
                'value="'.$codigo_finca.'" selected'.$titulo_finca,
                $opciones_fincas
                );
        else
            {
            $opciones_seleccionadas = $opciones_fincas;
            $titulo_sin_finca       = $titulo_finca;
            }

        // Boton confirmar/cambiar segun si ya tiene CODIGOFINCA persistida.
        // CODIGOFINCA > 0  -> "Cambiar" verde
        // CODIGOFINCA == 0 -> "Confirmar" rojo (incluye el caso de auto-match que aun no se persistio)
        $codigo_finca_persistido = (int)$ff["CODIGOFINCA"];
        if($codigo_finca_persistido > 0)
            {
            $btn_texto = "Cambiar";
            $btn_color = "#2e7d32";
            }
        else
            {
            $btn_texto = "Confirmar";
            $btn_color = "#88010e";
            }

        // ---- TIPO DE PRODUCTO: auto-deteccion + preseleccion del header ----
        $codigo_tipo     = (int)$ff["CODIGOTIPOPRODUCTO"];
        $tipo_persistido = $codigo_tipo; // > 0 si ya esta confirmado en la BD.

        // Sin tipo confirmado: se pre-selecciona el sugerido por el producto
        // dominante del detalle (ver tipo_sugerido_factura_dsft).
        if($codigo_tipo == 0)
            $codigo_tipo = tipo_sugerido_factura_dsft($codigo_ff);

        // Pre-seleccionar el tipo en las opciones del select (igual que fincas).
        if($codigo_tipo > 0)
            $opciones_tipos_sel = str_replace(
                'value="'.$codigo_tipo.'"',
                'value="'.$codigo_tipo.'" selected',
                $opciones_tipos
                );
        else
            $opciones_tipos_sel = $opciones_tipos;

        // Boton confirmar/cambiar segun si el tipo ya esta persistido en la BD.
        // tipo_persistido > 0 -> "Cambiar" verde ; == 0 (sugerido) -> "Confirmar" rojo.
        if($tipo_persistido > 0)
            {
            $btn_tipo_texto = "Cambiar";
            $btn_tipo_color = "#2e7d32";
            }
        else
            {
            $btn_tipo_texto = "Confirmar";
            $btn_tipo_color = "#88010e";
            }

        // Descripcion compacta para el dialog de "Quitar factura" y nombre del
        // adjunto, como argumentos JS (texto_js_dsft: aguantan comillas y
        // HTML; antes un "O'HARA" rompia el onclick).
        $descripcion_factura = texto_js_dsft((string)$ff["NUMEROFACTURA"].' - '.(string)$ff["FINCA"]);
        $nombre_adj_js       = texto_js_dsft((string)$ff["NOMBREARCHIVO"]);

        // Nombre en rojo (el de siempre) si la factura tiene algo pendiente y
        // en verde si esta todo listo. El title lleva el nombre completo (en
        // pantalla puede quedar acortado con "...") y, debajo, que falta. Sin
        // dato (la consulta fallo): rojo y solo el nombre. La consola lo
        // repinta sin recargar (actualizar_estado_tarjetas) con el nombre que
        // queda en data-nombre.
        $nombre_completo = "FACTURA ".(string)$ff["NUMEROFACTURA"]." - ".(string)$ff["FINCA"];
        $color_nombre    = "#88010e";
        $titulo_nombre   = $nombre_completo;
        if(is_array($pendientes) && isset($pendientes[$codigo_ff]))
            {
            if($pendientes[$codigo_ff]["PENDIENTES"] == "")
                $color_nombre = "#2e7d32";
            $titulo_nombre = $nombre_completo."\n".$pendientes[$codigo_ff]["TITULO"];
            }

        // CABECERA de la tarjeta, en dos lineas que quedan a la vista aunque la
        // tarjeta este contraida (estan fuera de id_contenido_factura_):
        //   linea 1: flecha, codigo, "FACTURA <numero> - <finca>", contador de
        //            entregas e iconos (PDF, regenerar, los dos camiones, #,
        //            confirmar todo y basurero), sin partirse: si no entra, el nombre se acorta
        //            con "..." y los iconos quedan juntos;
        //   linea 2: confirmar tipo de producto y finca, cada uno con su
        //            etiqueta, su select, el boton Confirmar/Cambiar y el
        //            basurero.
        // El id es para llegar a la tarjeta desde la direccion (&factura=, #085
        // complemento 1).
        $html .= '<div id="id_cabecera_factura_'.$codigo_ff.'" style="background:#f2f2f2; padding:6px 12px; margin-top:10px; border:1px solid #ccc; border-radius:4px 4px 0 0; font-weight:bold; font-size:13px; color:#88010e;">';
        // LINEA 1.
        $html .= '<div style="display:flex; align-items:center; white-space:nowrap;">';
        // Icono toggle al inicio: minimiza/expande el contenido de la tarjeta.
        $html .= '<a onclick="toggle_tarjeta_factura('.$codigo_ff.');" style="cursor:pointer; color:#88010e; margin-right:6px; flex-shrink:0;" title="Minimizar/Expandir"><i id="id_toggle_icon_'.$codigo_ff.'" class="icon-arrow-up"></i></a>';
        $html .= '<span style="color:#333; flex-shrink:0;">'.$codigo_ff.'</span>';
        $html .= '<span style="color:#333; flex-shrink:0; margin:0 4px;">-</span>';
        $html .= '<span id="id_nombre_factura_'.$codigo_ff.'" style="color:'.$color_nombre.'; overflow:hidden; text-overflow:ellipsis; min-width:0;"'
            .' data-nombre="'.htmlspecialchars($nombre_completo, ENT_QUOTES, "UTF-8").'"'
            .' title="'.htmlspecialchars($titulo_nombre, ENT_QUOTES, "UTF-8").'">FACTURA <strong>'.$nfac.' - '.$finca.'</strong></span>';
        if($bloqueada)
            $html .= html_etiqueta_balance_factura_dsft($codigo_ff, $transmitidas[$codigo_ff]);
        $html .= '<span style="display:flex; align-items:center; flex-shrink:0;">';
        // Contador de cajas entregadas. Vive FUERA del grid, asi que el JS lo
        // refresca aparte cada vez que recarga el grid de esta factura.
        $html .= '<span id="id_entregadas_'.$codigo_ff.'" style="font-weight:normal; font-size:11px; margin-left:8px;">'.render_contador_entregas_dsft($codigo_ff).'</span>';
        if($es_pdf && $codigo_adj > 0)
            $html .= '<a onclick="ver_pdf_consolidado('.$codigo_adj.', '.$nombre_adj_js.', '.$codigo_ff.');" style="cursor:pointer; margin-left:10px;" title="Ver PDF original"><i class="icon-file-pdf" style="color:#88010e;"></i></a>';
        // Icono regenerar: solo si hay adjunto asociado.
        if($codigo_adj > 0)
            $html .= '<a onclick="regenerar_factura('.$codigo_ff.', '.$codigo_adj.', '.$nombre_adj_js.');" style="cursor:pointer; color:#d4890e; margin-left:8px;" title="Regenerar factura (volver a procesar con IA)"><i class="icon-loop"></i></a>';
        // Entrega de la factura COMPLETA: confirmar / desconfirmar todas las
        // cajas de una vez. Las dos piden confirmacion SI / NO en el JS.
        $html .= '<a onclick="confirmar_entrega_factura('.$codigo_ff.', this);" style="cursor:pointer; color:#2e7d32; margin-left:8px;" title="Confirmar entrega de todas las cajas"><i class="icon-shipping"></i></a>';
        $html .= '<a onclick="desconfirmar_entrega_factura('.$codigo_ff.', this);" style="cursor:pointer; color:#c62828; margin-left:6px;" title="Desconfirmar todas las cajas"><i class="icon-shipping"></i></a>';
        // Guia (AWB) de toda la factura. Va en su propio span porque el JS lo
        // refresca aparte: vive fuera del grid, igual que el contador.
        $html .= '<span id="id_guia_factura_'.$codigo_ff.'" style="margin-left:4px;">'.render_icono_guia_factura_dsft($codigo_ff, $codigo_consolidado).'</span>';
        // #087: "Confirmar todo" (producto, finca, guia y entrega en un paso).
        // El clic lo maneja la consola (delegado, con la factura en data-).
        $html .= '<a class="confirmar_todo_factura" data-factura="'.$codigo_ff.'" style="cursor:pointer; color:#2e7d32; margin-left:8px;" title="Confirmar todo: producto, finca, guía y entrega"><i class="icon-thumbs-up"></i></a>';
        // Icono quitar: desasocia la factura del consolidado (no la borra).
        if($bloqueada)
            $html .= '<span style="color:#ccc; margin-left:8px;" title="'.$titulo_balance.'"><i class="icon-remove"></i></span>';
        else
            $html .= '<a onclick="quitar_factura_consolidado('.$codigo_ff.', '.$descripcion_factura.');" style="cursor:pointer; color:#88010e; margin-left:8px;" title="Quitar factura de este consolidado"><i class="icon-remove"></i></a>';
        $html .= '</span>';
        $html .= '</div>';
        // LINEA 2: confirmar tipo de producto y finca.
        $html .= '<div style="display:flex; align-items:center; flex-wrap:wrap; gap:4px 16px; margin-top:5px; margin-left:20px; font-weight:normal; font-size:11px; color:#555;">';
        $html .= '<span style="display:inline-flex; align-items:center; gap:4px; white-space:nowrap;">Producto:';
        $html .= '<select id="id_select_tipo_'.$codigo_ff.'" style="width:150px; font-size:11px;">';
        $html .= '<option value="0">-- TIPO --</option>';
        $html .= $opciones_tipos_sel;
        $html .= '</select>';
        $html .= '<button type="button" id="id_btn_tipo_'.$codigo_ff.'" onclick="confirmar_tipo_producto('.$codigo_ff.');" style="font-size:10px; padding:2px 6px; background:'.$btn_tipo_color.'; color:#fff; border:none; border-radius:3px; cursor:pointer;">'.$btn_tipo_texto.'</button>';
        $html .= render_quitar_confirmado_dsft("tipo", $codigo_ff, $tipo_persistido > 0);
        $html .= '</span>';
        $html .= '<span style="display:inline-flex; align-items:center; gap:4px; white-space:nowrap;">Finca:';
        $html .= '<select id="id_select_finca_'.$codigo_ff.'" style="width:220px; font-size:11px;"'.$no_edita.'>';
        $html .= '<option value="0"'.$titulo_sin_finca.'>-- CONFIRMAR FINCA --</option>';
        $html .= $opciones_seleccionadas;
        $html .= '</select>';
        $html .= '<button type="button" id="id_btn_finca_'.$codigo_ff.'" onclick="confirmar_finca('.$codigo_ff.');" style="font-size:11px; padding:2px 8px; background:'.($bloqueada ? '#bdbdbd' : $btn_color).'; color:#fff; border:none; border-radius:3px; cursor:'.($bloqueada ? 'default' : 'pointer').';"'.$no_edita.'>'.$btn_texto.'</button>';
        $html .= render_quitar_confirmado_dsft("finca", $codigo_ff, $codigo_finca_persistido > 0, $bloqueada);
        $html .= '</span>';
        $html .= '</div>';
        $html .= '</div>';

        // Contenido colapsable: metadata + flex grid/PDF. Los totales quedan FUERA.
        $html .= '<div id="id_contenido_factura_'.$codigo_ff.'">';


        // LINEA 2: metadata extraida.
        // Contenedor flex para que el check y los datos queden en UNA sola linea,
        // centrados verticalmente. Hace falta porque metro-bootstrap define
        // ".metro label { display:block; margin:5px 0; }" y el label, suelto,
        // ocupaba todo el ancho y empujaba el texto al renglon siguiente.
        $html .= '<div style="background:#fafafa; padding:4px 12px; border-left:1px solid #ccc; border-right:1px solid #ccc; font-size:12px; color:#555; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">';
        // Check de modo seleccion, a la izquierda de los datos de la factura.
        $html .= '<label style="display:inline-flex; align-items:center; margin:0; white-space:nowrap; cursor:pointer;" title="Seleccionar lineas para cambiar de medida">';
        $html .= '<input type="checkbox" id="id_chk_seleccion_'.$codigo_ff.'" onchange="toggle_modo_seleccion('.$codigo_ff.', this);" style="margin:0; vertical-align:middle;" />';
        $html .= '</label>';

        // Los datos se arman por tramos y se omiten los vacios, para que no
        // queden dos separadores seguidos ni uno al principio o al final.
        // No.FAC y la fecha de la factura (SHIP) salen siempre y se corrigen
        // con un clic (#084 complemento 1); vacios, con una raya.
        $tramos = array();
        $tramos[] = 'No.FAC: '.html_dato_cabecera_ff_dsft($codigo_ff, "NUMEROFACTURA", (string)$ff["NUMEROFACTURA"], (trim((string)$ff["NUMEROFACTURA"]) == "") ? "—" : (string)$ff["NUMEROFACTURA"], "");
        $tramos[] = 'SHIP: '.html_dato_cabecera_ff_dsft($codigo_ff, "FECHAFACTURACION", (string)$ff["FECHAFACTURACION"], (trim((string)$ff["FECHAFACTURACION"]) == "") ? "—" : (string)$ff["FECHAFACTURACION"], "");
        if(trim($marca) !== '')
            $tramos[] = 'MARCA: <strong>'.$marca.'</strong>';
        if(trim($pais) !== '')
            $tramos[] = $pais;
        if(trim($guia) !== '')
            $tramos[] = 'AWB: <strong>'.$guia.'</strong>';
        $html .= '<span>'.implode(' | ', $tramos).'</span>';

        // La ayuda del modo va al final con margin-left:auto: queda a la derecha
        // de la misma linea y no corre el texto de la factura.
        $html .= '<span id="id_ayuda_seleccion_'.$codigo_ff.'" style="margin-left:auto; color:#88010e; font-weight:bold; white-space:nowrap;"></span>';
        $html .= '</div>';   
    
        // CONTENEDOR 65/35: grid posicional (envuelto en id_grid_factura_N
        // para refresco granular) + area PDF.
        $html .= '<div style="display:flex; border:1px solid #ccc; border-top:none;">';
        $html .= '<div style="width:65%; max-height:500px; overflow-y:auto; overflow-x:auto; padding:4px;">';
        $html .= '<div id="id_grid_factura_'.$codigo_ff.'">';
        $html .= render_grid_factura_dsft($codigo_ff);
        $html .= '</div>';
        $html .= '</div>';
        $html .= '<div id="id_pdf_area_'.$codigo_ff.'" style="width:35%; min-height:300px; background:#f9f9f9; display:flex; align-items:center; justify-content:center; color:#aaa; font-size:13px; flex-direction:column;">';
        $html .= '<i class="icon-file-pdf" style="font-size:40px;"></i><br>Click en el icono PDF para ver';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '</div>'; // fin id_contenido_factura_N

        // Linea de totales FUERA del colapsable (siempre visible).
        $html .= '<div id="id_totales_factura_'.$codigo_ff.'" style="padding:6px 12px; font-size:12px; border:1px solid #ccc; border-top:none; border-radius:0 0 4px 4px; background:#fafafa;">';
        $html .= render_totales_factura_dsft($codigo_ff);
        $html .= '</div>';

        $html .= '<div style="margin-bottom:15px;"></div>';
        }

    return $html;
    }

// Renderiza el grid posicional + boton "agregar caja" de una factura.
// NO incluye los totales (esos van por render_totales_factura_dsft para
// quedar fuera del area colapsable de la tarjeta). Se llama desde
// detalle_consolidado_dsft (carga inicial) y desde el AJAX cuando se
// modifica una celda / linea (refresco granular).
function render_grid_factura_dsft($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff = (int)$codigo_ff;
    if($codigo_ff <= 0)
        return "Factura invalida";

    // FINCA de la cabecera (para la columna FARM del grid) y consolidado al
    // que pertenece (define que columnas de cm se dibujan).
    $sql_cab = "SELECT FINCA AS FINCA, CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO
        FROM factura_finca
        WHERE CODIGO = ".$codigo_ff;
    $res_cab = mysqli_query($link, $sql_cab);
    if(!$res_cab || mysqli_num_rows($res_cab) == 0)
        return "Factura no encontrada";
    $fila_cab           = mysqli_fetch_assoc($res_cab);
    $finca              = (string)$fila_cab["FINCA"];
    $codigo_consolidado = (int)$fila_cab["CODIGOCONSOLIDADO"];

    return _render_grid_factura($link, $codigo_ff, $finca, $codigo_consolidado);
    }

// Renderiza SOLO el contenido (innerHTML) del bloque de totales de una
// factura (#084): SUBTOTAL DETALLE + CAJAS = suma vs TOTAL CABECERA, con el
// check de cuadre. Es la misma cuenta del balance
// (monto_balance_factura_finca_dsft): sin TOTAL, o con TOTAL en 0, no cuadra.
// CAJAS y TOTAL CABECERA se corrigen con un clic (#084 complemento 1,
// html_dato_cabecera_ff_dsft): CAJAS sale siempre (en 0 tambien, para poder
// escribirla) y un TOTAL vacio (factura hecha a mano) sale "sin ingresar" en
// naranja. Si la cabecera trae flete, otros, descuento o IVA, se avisa: no
// entran en la cuenta. El div envoltura "id_totales_factura_N" lo pone
// detalle_consolidado_dsft. Esta funcion se llama tambien por AJAX para
// refrescar los totales sin recargar el grid completo.
function render_totales_factura_dsft($codigo_ff)
    {
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff = (int)$codigo_ff;
    if($codigo_ff <= 0)
        return "Factura invalida";
    $cuenta = monto_balance_factura_finca_dsft($codigo_ff);
    if($cuenta === false)
        return "Factura no encontrada";
    $cuadra = ($cuenta["CUADRA"] == 1);

    $html  = 'SUBTOTAL DETALLE: <strong>$'.number_format($cuenta["SUBTOTAL"], 2).'</strong>';
    $html .= ' + CAJAS '.html_dato_cabecera_ff_dsft($codigo_ff, "CARGOCAJAS", number_format($cuenta["CAJAS"], 2, ".", ""), '$'.number_format($cuenta["CAJAS"], 2), '');
    $html .= ' = <strong>$'.number_format($cuenta["SUMA"], 2).'</strong>';
    $html .= ' | TOTAL CABECERA: ';
    if($cuenta["TOTALCABECERA"] === null)
        $html .= html_dato_cabecera_ff_dsft($codigo_ff, "TOTAL", "", "sin ingresar", "color:#d4890e;");
    else
        {
        $html .= html_dato_cabecera_ff_dsft($codigo_ff, "TOTAL", number_format($cuenta["TOTALCABECERA"], 2, ".", ""), '$'.number_format($cuenta["TOTALCABECERA"], 2), 'color:'.($cuadra ? 'green' : '#88010e').';');
        if($cuadra)
            $html .= ' <span style="color:green;">&#10003;</span>';
        else if($cuenta["SINTOTAL"] == 1)
            $html .= ' <span style="color:#88010e;">&#10007; SIN TOTAL</span>';
        else
            $html .= ' <span style="color:#88010e;">&#10007; DIFERENCIA: $'.number_format(abs($cuenta["DIFERENCIA"]), 2).'</span>';
        }
    $otros = texto_otros_cargos_factura_dsft($cuenta);
    if($otros != "")
        $html .= ' <span style="color:#b26a00; cursor:help;" title="'.htmlspecialchars("La cabecera trae ".$otros.": no entran en la cuenta (solo las líneas y las cajas).", ENT_QUOTES, "UTF-8").'">&#9888; otros cargos</span>';
    return $html;
    }

// ----------------------------------------------------------------------------
// CABECERA DE UNA FACTURA DE FINCA (#084 complemento 1): NUMEROFACTURA,
// FECHAFACTURACION, TOTAL y CARGOCAJAS los graba la IA al leer la factura; se
// corrigen en la tarjeta con un clic, como las celdas de la grilla (la consola
// los dibuja con html_dato_cabecera_ff_dsft y los graba con
// actualizar_cabecera_factura_finca_dsft). El TOTAL se escribe a mano,
// mirando la factura: no hay nada que copie la suma.
// ----------------------------------------------------------------------------

// Un dato editable de la cabecera: la consola abre el editor al hacer clic
// (clase celda_cabecera_ff, con la factura, el campo y el valor crudo en
// data-*). $texto ya viene listo para mostrar (sin HTML).
function html_dato_cabecera_ff_dsft($codigo_ff, $campo, $valor, $texto, $estilo)
    {
    $titulos = array(
        "NUMEROFACTURA"    => "Clic para corregir el número de la factura",
        "FECHAFACTURACION" => "Clic para corregir la fecha de la factura (aaaa-mm-dd)",
        "TOTAL"            => "Clic para escribir el TOTAL de la factura (mirando la factura)",
        "CARGOCAJAS"       => "Clic para corregir lo que cobra la finca por las cajas"
        );
    return '<strong class="celda_cabecera_ff" data-ff="'.(int)$codigo_ff.'" data-campo="'.$campo.'"'
        .' data-valor="'.htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8").'"'
        .' style="cursor:pointer;'.(($estilo != '') ? ' '.$estilo : '').'"'
        .' title="'.htmlspecialchars($titulos[$campo], ENT_QUOTES, "UTF-8").'">'
        .htmlspecialchars((string)$texto, ENT_QUOTES, "UTF-8").'</strong>';
    }

// Valida un monto de la cabecera (TOTAL o CARGOCAJAS): un numero de 0 en
// adelante con hasta 2 decimales (acepta coma decimal). Devuelve
// array("ERROR" => "" o el mensaje, "VALOR" => texto con 2 decimales). Los
// mismos mensajes que valida_dato_cabecera_ff() en la consola.
function monto_cabecera_valido_dsft($texto, $nombre)
    {
    $texto = trim((string)$texto);
    if(preg_match('/^-?\d+,\d+$/', $texto))
        $texto = str_replace(",", ".", $texto);
    if(preg_match('/^-\s*\d+(\.\d+)?$/', $texto))
        return array("ERROR" => $nombre." no puede ser negativo", "VALOR" => "");
    if(!preg_match('/^\d+(\.\d+)?$/', $texto))
        return array("ERROR" => $nombre." tiene que ser un número (por ejemplo 1250.50)", "VALOR" => "");
    if(preg_match('/\.\d{3,}$/', $texto))
        return array("ERROR" => $nombre." puede tener hasta 2 decimales", "VALOR" => "");
    if((float)$texto > 9999999999.99)
        return array("ERROR" => $nombre." es demasiado grande", "VALOR" => "");
    return array("ERROR" => "", "VALOR" => number_format((float)$texto, 2, ".", ""));
    }

// AJAX: corrige un dato de la cabecera de una factura de finca. $campo:
// NUMEROFACTURA (no vacio; en mayusculas, hasta 64 letras), FECHAFACTURACION
// (aaaa-mm-dd que exista, entre 1900 y 2100: como la graba la IA), TOTAL o CARGOCAJAS
// (monto_cabecera_valido_dsft). Se permite aunque la factura este transmitida
// al balance: es una correccion de monto y la deja "con cambios" hasta
// TRANSMITIR (#084). Graba CODIGOUSUARIOMODIFICA (el usuario de la sesion) y
// FECHAMODIFICACION. Si algo no es valido no cambia nada.
// JSON {OK, CAMPO, VALOR (como quedo grabado), FINCA (para el nombre de la
// tarjeta)} o {ERROR}.
function actualizar_cabecera_factura_finca_dsft($codigo_ff, $campo, $valor, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff      = (int)$codigo_ff;
    $codigo_usuario = (int)$codigo_usuario;
    $campo          = strtoupper(trim((string)$campo));
    $valor          = trim((string)$valor);
    if($codigo_ff <= 0)
        return json_encode(array("ERROR" => "Factura inválida"));
    if($campo == "NUMEROFACTURA")
        {
        $valor = mayusculas_dsft($valor);
        if($valor == "")
            return json_encode(array("ERROR" => "El número de factura no puede quedar vacío"));
        if(largo_texto_dsft($valor) > 64)
            return json_encode(array("ERROR" => "El número de factura puede tener hasta 64 caracteres"));
        }
    else if($campo == "FECHAFACTURACION")
        {
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) || fecha_valida_dsft($valor) != $valor || (int)substr($valor, 0, 4) < 1900 || (int)substr($valor, 0, 4) > 2100)
            return json_encode(array("ERROR" => "La fecha tiene que ser aaaa-mm-dd y existir (por ejemplo 2026-12-16)"));
        }
    else if($campo == "TOTAL" || $campo == "CARGOCAJAS")
        {
        $monto = monto_cabecera_valido_dsft($valor, ($campo == "TOTAL") ? "El TOTAL" : "El valor de CAJAS");
        if($monto["ERROR"] != "")
            return json_encode(array("ERROR" => $monto["ERROR"]));
        $valor = $monto["VALOR"];
        }
    else
        return json_encode(array("ERROR" => "Campo no editable"));

    $resultado = mysqli_query($link, "SELECT CODIGO AS CODIGO, FINCA AS FINCA FROM factura_finca WHERE CODIGO = ".$codigo_ff);
    if(!$resultado)
        {
        error_log("actualizar_cabecera_factura_finca_dsft (factura): ".mysqli_error($link));
        return json_encode(array("ERROR" => "No se pudo grabar el cambio"));
        }
    if(mysqli_num_rows($resultado) == 0)
        return json_encode(array("ERROR" => "La factura no existe"));
    $fila = mysqli_fetch_assoc($resultado);

    // $campo ya es uno de los cuatro de arriba: va tal cual en el SQL.
    $sql = "UPDATE factura_finca SET
        ".$campo."            = ?,
        CODIGOUSUARIOMODIFICA = ?,
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO = ?";
    $consulta = ejecutar_preparada_dsft($sql, "sii", array($valor, $codigo_usuario, $codigo_ff), "actualizar_cabecera_factura_finca_dsft");
    if(!$consulta)
        return json_encode(array("ERROR" => "No se pudo grabar el cambio"));
    mysqli_stmt_close($consulta);
    return json_encode(array("OK" => 1, "CAMPO" => $campo, "VALOR" => $valor, "FINCA" => utf8_valido_dsft((string)$fila["FINCA"])));
    }

function medidas_cm_defecto_dsft()
    {
    return array(30, 40, 50, 60, 70, 80, 90, 100, 110, 120, 130, 140, 150, 160);
    }

// Quita duplicados y lo que no sea entero positivo, y ordena ascendente.
function medidas_cm_normaliza_dsft($medidas)
    {
    $limpias = array();
    $total   = count($medidas);
    for($i=0; $i<$total; $i++)
        {
        $n = (int)$medidas[$i];
        if($n > 0 && !in_array($n, $limpias, true))
            $limpias[] = $n;
        }
    sort($limpias, SORT_NUMERIC);
    return $limpias;
    }

// Texto de consolidado.MEDIDASCM ("30,40,50") -> arreglo de enteros normalizado.
// Devuelve arreglo vacio si el texto viene vacio o sin numeros validos.
function medidas_cm_desde_texto_dsft($texto)
    {
    $texto = trim((string)$texto);
    if($texto == "")
        return array();
    return medidas_cm_normaliza_dsft(explode(",", $texto));
    }

// Arreglo de enteros -> texto para guardar en consolidado.MEDIDASCM.
function medidas_cm_a_texto_dsft($medidas)
    {
    return implode(",", medidas_cm_normaliza_dsft($medidas));
    }

// Medidas configuradas del consolidado (solo MEDIDASCM, SIN unir las que estan
// en uso). Es la lista que se edita desde el dialog MEDIDAS. Si el consolidado
// no tiene nada guardado, devuelve las medidas por defecto.
function medidas_cm_configuradas_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return medidas_cm_defecto_dsft();

    $sql = "SELECT MEDIDASCM AS MEDIDASCM
        FROM consolidado
        WHERE CODIGO = ".$codigo_consolidado;
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        return medidas_cm_defecto_dsft();

    $fila    = mysqli_fetch_assoc($res);
    $medidas = medidas_cm_desde_texto_dsft($fila["MEDIDASCM"]);
    if(count($medidas) == 0)
        return medidas_cm_defecto_dsft();
    return $medidas;
    }

// Cuenta las lineas de detalle_factura_finca del consolidado agrupadas por
// LARGO. Devuelve un arreglo indexado por medida: array(60 => 45, 70 => 12).
// Se usa para el contador del dialog y para bloquear el borrado de una medida
// que esta en uso.
function medidas_cm_uso_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    $usos = array();
    if($codigo_consolidado <= 0)
        return $usos;

    $sql = "SELECT d.LARGO AS LARGO, COUNT(*) AS LINEAS
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0
          AND d.LARGO > 0
        GROUP BY d.LARGO";
    $res   = mysqli_query($link, $sql);
    $total = ($res) ? mysqli_num_rows($res) : 0;
    for($i=1; $i<=$total; $i++)
        {
        $fila = mysqli_fetch_assoc($res);
        $usos[(int)$fila["LARGO"]] = (int)$fila["LINEAS"];
        }
    return $usos;
    }

// Lista EFECTIVA de medidas de un consolidado: las configuradas UNIDAS a las
// que ya tienen tallos cargados. La union no es opcional: si la usuaria quito
// una medida pero quedaron lineas con ese largo, la columna tiene que seguir
// apareciendo o esos tallos desaparecen del grid y de los Excel.
// Con $codigo_consolidado <= 0 devuelve las medidas por defecto.
function lista_cms_dsft($codigo_consolidado = 0)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return medidas_cm_defecto_dsft();

    $medidas   = medidas_cm_configuradas_dsft($codigo_consolidado);
    $usos      = medidas_cm_uso_dsft($codigo_consolidado);
    $en_uso    = array_keys($usos);
    $total_uso = count($en_uso);
    for($i=0; $i<$total_uso; $i++)
        $medidas[] = (int)$en_uso[$i];

    return medidas_cm_normaliza_dsft($medidas);
    }

// Lista de medidas para el invoice: la del consolidado al que pertenece MAS
// las medidas presentes en sus propias lineas, porque el detalle del invoice
// se edita aparte y puede tener largos que ya no estan en el consolidado.
function lista_cms_factura_cliente_dsft($codigo_factura_cliente)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_factura_cliente = (int)$codigo_factura_cliente;
    if($codigo_factura_cliente <= 0)
        return medidas_cm_defecto_dsft();

    // Consolidado de esta factura_cliente.
    $codigo_consolidado = 0;
    $sql_fc = "SELECT CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO
        FROM factura_cliente
        WHERE CODIGO = ".$codigo_factura_cliente;
    $res_fc = mysqli_query($link, $sql_fc);
    if($res_fc && mysqli_num_rows($res_fc) > 0)
        {
        $fila_fc            = mysqli_fetch_assoc($res_fc);
        $codigo_consolidado = (int)$fila_fc["CODIGOCONSOLIDADO"];
        }

    $medidas = ($codigo_consolidado > 0)
             ? lista_cms_dsft($codigo_consolidado)
             : medidas_cm_defecto_dsft();

    // Medidas presentes en las lineas del propio invoice.
    $sql_uso = "SELECT DISTINCT LARGO AS LARGO
        FROM detalle_factura_cliente
        WHERE CODIGOFACTURACLIENTE = ".$codigo_factura_cliente."
          AND ESTADO >= 0
          AND LARGO > 0";
    $res_uso   = mysqli_query($link, $sql_uso);
    $total_uso = ($res_uso) ? mysqli_num_rows($res_uso) : 0;
    for($i=1; $i<=$total_uso; $i++)
        {
        $fila_uso  = mysqli_fetch_assoc($res_uso);
        $medidas[] = (int)$fila_uso["LARGO"];
        }

    return medidas_cm_normaliza_dsft($medidas);
    }

// Guarda la lista de medidas del consolidado (normalizada) y sella quien
// modifico. Retorna "OK" o el mensaje de error SQL.
function medidas_cm_guarda_dsft($codigo_consolidado, $medidas, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_usuario     = (int)$codigo_usuario;

    // Freno en el unico punto que escribe MEDIDASCM: dejar la columna vacia
    // haria que medidas_cm_configuradas_dsft cayera en el fallback y el
    // consolidado apareciera de golpe con las 14 por defecto. Ningun camino
    // puede vaciarla, aunque se llame a esta funcion desde otro lado.
    $medidas = medidas_cm_normaliza_dsft($medidas);
    if(count($medidas) == 0)
        return "El consolidado debe quedar con al menos una medida";

    $texto = mysqli_real_escape_string($link, medidas_cm_a_texto_dsft($medidas));

    $sql = "UPDATE consolidado SET
        MEDIDASCM             = '".$texto."',
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO = ".$codigo_consolidado;
    if(!mysqli_query($link, $sql))
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }

// Agrega una medida a la lista del consolidado. Validaciones identicas al JS.
function agregar_medida_consolidado_dsft($codigo_consolidado, $medida, $codigo_usuario)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return "Consolidado inválido";

    $medida = (int)$medida;
    if($medida <= 0)
        return "Por favor ingrese una medida mayor a cero";
    if($medida > 500)
        return "La medida no puede ser mayor a 500 cm";

    $medidas = medidas_cm_configuradas_dsft($codigo_consolidado);
    if(in_array($medida, $medidas, true))
        return "La medida ".$medida." cm ya está en la lista";

    $medidas[] = $medida;
    return medidas_cm_guarda_dsft($codigo_consolidado, $medidas, $codigo_usuario);
    }

// Quita una medida de la lista del consolidado. Si hay lineas cargadas con ese
// largo NO la quita: sacarla esconderia esos tallos del grid y de los Excel.
function quitar_medida_consolidado_dsft($codigo_consolidado, $medida, $codigo_usuario)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return "Consolidado inválido";

    $medida = (int)$medida;
    if($medida <= 0)
        return "Medida inválida";

    $usos   = medidas_cm_uso_dsft($codigo_consolidado);
    $lineas = isset($usos[$medida]) ? (int)$usos[$medida] : 0;
    if($lineas > 0)
        return "No se puede quitar la medida ".$medida.": ".$lineas." línea".(($lineas == 1) ? "" : "s")." la ".(($lineas == 1) ? "usa" : "usan");

    $medidas   = medidas_cm_configuradas_dsft($codigo_consolidado);
    $restantes = array();
    $total     = count($medidas);
    for($i=0; $i<$total; $i++)
        {
        if((int)$medidas[$i] != $medida)
            $restantes[] = (int)$medidas[$i];
        }
    if(count($restantes) == 0)
        return "El consolidado debe quedar con al menos una medida";

    return medidas_cm_guarda_dsft($codigo_consolidado, $restantes, $codigo_usuario);
    }

// Contenido del dialog MEDIDAS: una fila por medida activa con su contador de
// lineas y el icono de quitar (apagado si la medida esta en uso), mas el campo
// para agregar una medida nueva.
function render_medidas_consolidado_dsft($codigo_consolidado)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return '<div style="color:#88010e; font-size:12px;">Consolidado inválido</div>';

    // $medidas es la lista EFECTIVA (lo que se dibuja como columnas) y
    // $configuradas es lo que realmente se guarda en MEDIDASCM. Una medida
    // puede estar en la efectiva sin estar configurada: aparece forzada
    // porque tiene lineas cargadas.
    $medidas      = lista_cms_dsft($codigo_consolidado);
    $configuradas = medidas_cm_configuradas_dsft($codigo_consolidado);
    $usos         = medidas_cm_uso_dsft($codigo_consolidado);
    $total_med    = count($medidas);
    $total_conf   = count($configuradas);

    $html  = '<div style="font-size:11px; color:#666; padding:0 0 6px 0;">';
    $html .= 'Columnas de cm de este consolidado. Las medidas con líneas cargadas no se pueden quitar.';
    $html .= '</div>';
    $html .= '<table style="width:100%; border-collapse:collapse; font-size:12px;">';
    for($m=0; $m<$total_med; $m++)
        {
        $medida    = (int)$medidas[$m];
        $lineas    = isset($usos[$medida]) ? (int)$usos[$medida] : 0;
        $plural    = ($lineas == 1) ? "" : "s";
        $bg        = ($m % 2 == 0) ? "#fff" : "#f9f9f9";
        $es_config = in_array($medida, $configuradas, true);

        // El basurero se apaga por dos motivos distintos, con su propio aviso:
        // la medida tiene lineas, o es la unica que queda configurada.
        $motivo_bloqueo = "";
        if($lineas > 0)
            $motivo_bloqueo = "No se puede quitar: ".$lineas." línea".$plural." ".(($lineas == 1) ? "usa" : "usan")." esta medida";
        else if($es_config && $total_conf <= 1)
            $motivo_bloqueo = "No se puede quitar: el consolidado debe quedar con al menos una medida";

        // Texto del estado. Una medida con lineas que NO esta configurada se
        // dibuja igual para no esconder tallos; se aclara por que aparece.
        if($lineas > 0 && !$es_config)
            $estado = $lineas.' línea'.$plural.' (fuera de la lista)';
        else if($lineas > 0)
            $estado = $lineas.' línea'.$plural;
        else
            $estado = 'Sin líneas';

        $html .= '<tr style="background:'.$bg.';">';
        $html .= '<td style="padding:3px 6px; border:1px solid #ddd; font-weight:bold; width:60px;">'.$medida.' cm</td>';
        $html .= '<td style="padding:3px 6px; border:1px solid #ddd; color:'.(($lineas > 0) ? '#666' : '#999').';">'.$estado.'</td>';
        $html .= '<td style="padding:3px 6px; border:1px solid #ddd; text-align:center; width:28px;">';
        if($motivo_bloqueo != "")
            $html .= '<i class="icon-remove" style="color:#ccc;" title="'.htmlspecialchars($motivo_bloqueo, ENT_QUOTES, "UTF-8").'"></i>';
        else
            $html .= '<a onclick="quitar_medida_consolidado('.$medida.');" style="cursor:pointer; color:#c62828;" title="Quitar la medida '.$medida.' cm"><i class="icon-remove"></i></a>';
        $html .= '</td>';
        $html .= '</tr>';
        }
    $html .= '</table>';

    $html .= '<div style="margin-top:10px; padding-top:8px; border-top:1px solid #ddd; text-align:right;">';
    $html .= '<input type="text" id="id_medida_nueva" maxlength="3" placeholder="55"';
    $html .= ' style="width:55px; font-size:12px; text-align:right;" onfocus="this.select()"';
    $html .= ' onkeypress="return (event.charCode >= 48 && event.charCode <= 57)" />';
    $html .= ' <button type="button" class="button bg-darkRed bg-hover-red fg-white"';
    $html .= ' onclick="agregar_medida_consolidado();" style="margin-left:5px;">AGREGAR</button>';
    $html .= '</div>';
    return $html;
    }

// ----------------------------------------------------------------------------
// CONFIRMACION DE ENTREGA POR CAJA (a la carguera)
//
// Es SOLO informativo: no bloquea la edicion de las lineas. La marca es por
// CAJA, no por variedad, y la caja se identifica igual que en el grid, por el
// par (CODIGOFACTURAFINCA, NUMEROCAJA). Los datos viven en caja_factura_finca,
// "al costado" de detalle_factura_finca, que no se toca.
//
// Regla: una caja SIN registro en la tabla es una caja sin entregar. El
// registro nace la primera vez que la usuaria marca algo.
// Una linea sin NUMEROCAJA no es caja (mismo criterio que la E del listado y
// la entrega de todo el consolidado): nunca se crea un registro con
// NUMEROCAJA 0. Los mensajes de error no llevan el texto de MySQL.
// ----------------------------------------------------------------------------

// Estado de entrega de TODAS las cajas de una factura en UNA sola consulta
// (el grid la llama una vez y despues resuelve cada fila en memoria).
// Devuelve un arreglo indexado por NUMEROCAJA.
function estado_cajas_factura_dsft($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff = (int)$codigo_ff;
    $estados   = array();
    if($codigo_ff <= 0)
        return $estados;

    // Los dos LEFT JOIN evitan consultas por caja: usuario resuelve el nombre de
    // quien REGISTRO la entrega y guia el numero de AWB, ambos solo para los
    // title. Se usa CODIGOUSUARIOENTREGA y no CODIGOUSUARIOMODIFICA, porque esa
    // otra la pisa cualquier cambio (por ejemplo asignar una guia).
    $sql = "SELECT c.NUMEROCAJA AS NUMEROCAJA,
        c.ENTREGADA AS ENTREGADA,
        c.FECHAENTREGA AS FECHAENTREGA,
        c.CODIGOGUIA AS CODIGOGUIA,
        g.NUMEROGUIA AS NUMEROGUIA,
        g.FECHAVUELO AS FECHAVUELOGUIA,
        u.nombre_usuario AS NOMBREUSUARIO,
        u.apellido_usuario AS APELLIDOUSUARIO
        FROM caja_factura_finca c
        LEFT JOIN usuario u ON c.CODIGOUSUARIOENTREGA = u.codigo_usuario
        LEFT JOIN guia g ON c.CODIGOGUIA = g.CODIGO
        WHERE c.CODIGOFACTURAFINCA = ".$codigo_ff;
    $res = mysqli_query($link, $sql);
    if(!$res)
        return $estados;

    $total = mysqli_num_rows($res);
    for($i=1; $i<=$total; $i++)
        {
        $fila  = mysqli_fetch_assoc($res);
        $nombre = trim((string)$fila["NOMBREUSUARIO"]." ".(string)$fila["APELLIDOUSUARIO"]);
        $estados[(int)$fila["NUMEROCAJA"]] = array(
            "ENTREGADA"    => (int)$fila["ENTREGADA"],
            "FECHAENTREGA" => (string)$fila["FECHAENTREGA"],
            "USUARIO"      => $nombre,
            "CODIGOGUIA"   => (int)$fila["CODIGOGUIA"],
            "NUMEROGUIA"   => (string)$fila["NUMEROGUIA"],
            "FECHAVUELO"   => (string)$fila["FECHAVUELOGUIA"]
            );
        }
    return $estados;
    }

// Cajas entregadas (X) y cajas totales (Y) de una factura, en una consulta.
// Y sale de las lineas vivas (ESTADO >= 0): las cajas con numero (NUMEROCAJA
// > 0) mas UNA "caja sin numero" si la factura tiene lineas sin numero de caja
// (NUMEROCAJA vacio o 0, #073), que nunca cuenta como entregada. Asi X nunca
// supera a Y aunque quedara una anotacion vieja de una caja borrada o de la
// caja 0 (el JOIN solo toma lineas con numero).
// Devuelve TOTAL, ENTREGADAS, NUMERADAS (cajas con numero), SINNUMERO (0 o 1)
// y LINEASSINCAJA (cuantas lineas no tienen numero).
function cuenta_cajas_entregadas_dsft($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff = (int)$codigo_ff;
    $conteo    = array("TOTAL" => 0, "ENTREGADAS" => 0, "NUMERADAS" => 0, "SINNUMERO" => 0, "LINEASSINCAJA" => 0);
    if($codigo_ff <= 0)
        return $conteo;

    $sql = "SELECT
        COUNT(DISTINCT CASE WHEN d.NUMEROCAJA > 0 THEN d.NUMEROCAJA END, COALESCE(kcf.K, 1)) AS NUMERADAS,
        COUNT(DISTINCT CASE WHEN c.ENTREGADA = 1 THEN d.NUMEROCAJA END, COALESCE(kcf.K, 1)) AS ENTREGADAS,
        COUNT(DISTINCT CASE WHEN COALESCE(d.NUMEROCAJA, 0) <= 0 THEN d.CODIGO END) AS LINEASSINCAJA
        FROM detalle_factura_finca d
        LEFT JOIN caja_factura_finca c
               ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
              AND c.NUMEROCAJA = d.NUMEROCAJA
              AND d.NUMEROCAJA > 0
        ".sql_union_cajas_fisicas_dsft("d", true, "factura", $codigo_ff)."
        WHERE d.CODIGOFACTURAFINCA = ".$codigo_ff."
          AND d.ESTADO >= 0";
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        return $conteo;

    $fila                    = mysqli_fetch_assoc($res);
    $conteo["NUMERADAS"]     = (int)$fila["NUMERADAS"];
    $conteo["ENTREGADAS"]    = (int)$fila["ENTREGADAS"];
    $conteo["LINEASSINCAJA"] = (int)$fila["LINEASSINCAJA"];
    $conteo["SINNUMERO"]     = ($conteo["LINEASSINCAJA"] > 0) ? 1 : 0;
    $conteo["TOTAL"]         = $conteo["NUMERADAS"] + $conteo["SINNUMERO"];
    return $conteo;
    }

// Texto "Entregadas X/Y" de la cabecera de la tarjeta. Se pide por AJAX cada
// vez que se recarga el grid, porque el contador vive fuera del grid. La caja
// sin numero cuenta en Y (pendiente) y el title la nombra. Los data-* dan al
// JS las cajas con numero (las unicas que se pueden entregar) y las lineas sin
// numero, para el texto del SI / NO.
function render_contador_entregas_dsft($codigo_ff)
    {
    $conteo = cuenta_cajas_entregadas_dsft($codigo_ff);
    $total  = (int)$conteo["TOTAL"];
    $x      = (int)$conteo["ENTREGADAS"];

    // Sin cajas no hay nada que contar: la etiqueta no se dibuja.
    if($total == 0)
        return "";

    // Verde cuando estan todas, rojo mientras falte alguna.
    $color  = ($x == $total) ? "#2e7d32" : "#c62828";
    $titulo = "Entregadas ".$x." de ".$total." cajas";
    if((int)$conteo["SINNUMERO"] > 0)
        $titulo .= " (1 es una caja sin número: ".texto_lineas_dsft($conteo["LINEASSINCAJA"]).")";
    return '<span style="background:'.$color.'; color:#fff; font-weight:bold;'
        .' padding:2px 8px; border-radius:4px;" title="'.htmlspecialchars($titulo, ENT_QUOTES, "UTF-8").'"'
        .' data-numeradas="'.(int)$conteo["NUMERADAS"].'" data-lineas-sin-caja="'.(int)$conteo["LINEASSINCAJA"].'">'
        .$x.'/'.$total.'</span>';
    }

// Cuantas lineas vivas (ESTADO >= 0) tiene una caja con numero de una
// factura: 0 si la caja no existe (o ya no tiene lineas), -1 si falla la
// consulta. Las acciones por caja (entrega, guia) la piden antes de escribir,
// para no crear anotaciones de cajas que no existen (#073).
function lineas_vivas_caja_dsft($codigo_ff, $numero_caja)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff   = (int)$codigo_ff;
    $numero_caja = (int)$numero_caja;
    if($codigo_ff <= 0 || $numero_caja <= 0)
        return 0;

    $sql = "SELECT
        COUNT(*) AS LINEAS
        FROM detalle_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND NUMEROCAJA = ".$numero_caja."
          AND ESTADO >= 0";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return -1;
    $fila = mysqli_fetch_assoc($resultado);
    return (int)$fila["LINEAS"];
    }

// Alterna entregada / no entregada de UNA caja. Sin dialogo: es una sola caja
// y la accion es reversible con otro clic. La caja tiene que tener lineas
// vivas (#073).
function alternar_entrega_caja_dsft($codigo_ff, $numero_caja, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff      = (int)$codigo_ff;
    $numero_caja    = (int)$numero_caja;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_ff <= 0)
        return "ERROR: Factura inválida";
    if($numero_caja <= 0)
        return "ERROR: Caja inválida";
    $lineas_caja = lineas_vivas_caja_dsft($codigo_ff, $numero_caja);
    if($lineas_caja < 0)
        return "ERROR: No se pudo cambiar la entrega de la caja";
    if($lineas_caja == 0)
        return "ERROR: La caja ".$numero_caja." no tiene líneas en esta factura";

    // Estado actual. Sin registro = sin entregar.
    $entregada = 0;
    $sql_act   = "SELECT ENTREGADA AS ENTREGADA
        FROM caja_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND NUMEROCAJA = ".$numero_caja;
    $res_act = mysqli_query($link, $sql_act);
    if(!$res_act)
        return "ERROR: No se pudo cambiar la entrega de la caja";
    if(mysqli_num_rows($res_act) > 0)
        {
        $fila_act  = mysqli_fetch_assoc($res_act);
        $entregada = (int)$fila_act["ENTREGADA"];
        }

    $nuevo = ($entregada == 1) ? 0 : 1;
    $fecha = ($nuevo == 1) ? "NOW()" : "NULL";

    // ON DUPLICATE KEY UPDATE contra el UNIQUE (CODIGOFACTURAFINCA, NUMEROCAJA):
    // un doble clic no crea dos registros de la misma caja.
    // CODIGOUSUARIOENTREGA solo lo escriben las acciones de entrega, asi que
    // guarda quien registro el cambio de estado sin que lo pise una guia.
    $sql = "INSERT INTO caja_factura_finca
        (CODIGOFACTURAFINCA, NUMEROCAJA, ENTREGADA, FECHAENTREGA, CODIGOUSUARIOENTREGA,
         CODIGOUSUARIOREGISTRA, FECHAREGISTRO, CODIGOUSUARIOMODIFICA, FECHAMODIFICACION)
        VALUES
        (".$codigo_ff.", ".$numero_caja.", ".$nuevo.", ".$fecha.", ".$codigo_usuario.",
         ".$codigo_usuario.", NOW(), ".$codigo_usuario.", NOW())
        ON DUPLICATE KEY UPDATE
        ENTREGADA             = ".$nuevo.",
        FECHAENTREGA          = ".$fecha.",
        CODIGOUSUARIOENTREGA  = ".$codigo_usuario.",
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()";
    if(!mysqli_query($link, $sql))
        return "ERROR: No se pudo cambiar la entrega de la caja";
    return "OK";
    }

// Marca como entregadas TODAS las cajas de la factura. Un solo INSERT con
// varias filas en vez de una consulta por caja. Las cajas que ya estaban
// entregadas conservan su FECHAENTREGA, su CODIGOUSUARIOENTREGA y su ultima
// modificacion (#073): cada IF mira el ENTREGADA de antes, por eso
// ENTREGADA = 1 va al final (MySQL aplica las asignaciones en orden).
// Las lineas sin NUMEROCAJA no son cajas y quedan afuera, igual que en la
// entrega de todo el consolidado: antes el DISTINCT traia el NULL, el (int) lo
// volvia 0 y se creaba un registro con NUMEROCAJA 0.
function confirmar_entrega_factura_dsft($codigo_ff, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff      = (int)$codigo_ff;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_ff <= 0)
        return "ERROR: Factura inválida";

    $sql_cajas = "SELECT DISTINCT NUMEROCAJA AS NUMEROCAJA
        FROM detalle_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND ESTADO >= 0
          AND NUMEROCAJA IS NOT NULL
          AND NUMEROCAJA > 0
        ORDER BY NUMEROCAJA";
    $res_cajas = mysqli_query($link, $sql_cajas);
    if(!$res_cajas)
        return "ERROR: No se pudo confirmar la entrega";

    $total = mysqli_num_rows($res_cajas);
    if($total == 0)
        return "ERROR: La factura no tiene cajas para confirmar";

    $valores = array();
    for($i=1; $i<=$total; $i++)
        {
        $fila      = mysqli_fetch_assoc($res_cajas);
        $valores[] = "(".$codigo_ff.", ".(int)$fila["NUMEROCAJA"].", 1, NOW(), ".$codigo_usuario.", "
                   .$codigo_usuario.", NOW(), ".$codigo_usuario.", NOW())";
        }

    $sql = "INSERT INTO caja_factura_finca
        (CODIGOFACTURAFINCA, NUMEROCAJA, ENTREGADA, FECHAENTREGA, CODIGOUSUARIOENTREGA,
         CODIGOUSUARIOREGISTRA, FECHAREGISTRO, CODIGOUSUARIOMODIFICA, FECHAMODIFICACION)
        VALUES ".implode(", ", $valores)."
        ON DUPLICATE KEY UPDATE
        FECHAENTREGA          = IF(ENTREGADA = 1, FECHAENTREGA, NOW()),
        CODIGOUSUARIOENTREGA  = IF(ENTREGADA = 1, CODIGOUSUARIOENTREGA, ".$codigo_usuario."),
        CODIGOUSUARIOMODIFICA = IF(ENTREGADA = 1, CODIGOUSUARIOMODIFICA, ".$codigo_usuario."),
        FECHAMODIFICACION     = IF(ENTREGADA = 1, FECHAMODIFICACION, NOW()),
        ENTREGADA             = 1";
    if(!mysqli_query($link, $sql))
        return "ERROR: No se pudo confirmar la entrega";
    return "OK";
    }

// Desmarca TODAS las cajas de la factura. No hace falta crear registros: una
// caja sin registro ya cuenta como sin entregar, asi que alcanza con apagar
// los que existan.
function desconfirmar_entrega_factura_dsft($codigo_ff, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff      = (int)$codigo_ff;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_ff <= 0)
        return "ERROR: Factura inválida";

    $sql = "UPDATE caja_factura_finca SET
        ENTREGADA             = 0,
        FECHAENTREGA          = NULL,
        CODIGOUSUARIOENTREGA  = ".$codigo_usuario.",
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff;
    if(!mysqli_query($link, $sql))
        return "ERROR: No se pudo quitar la confirmación de entrega";
    return "OK";
    }

// ----- Entrega de TODO el consolidado (icono icon-shipping de OPC) -----
// Mismas definiciones que la E del listado (resumen_pendientes_consolidados_dsft):
// una caja es el par factura + NUMEROCAJA de las lineas vivas (ESTADO >= 0)
// de las facturas del consolidado, y esta pendiente si no tiene fila en
// caja_factura_finca o si su ENTREGADA no es 1. Los mensajes de error no
// llevan el texto de MySQL.

// Cuantas cajas con numero tiene el consolidado, cuantas estan pendientes de
// entrega y de cuantas facturas son las pendientes, en una consulta. La
// consola lo pide al hacer clic en el icono, para armar el SI / NO con numeros
// al dia (el listado puede estar desactualizado). SINNUMERO son las cajas sin
// numero (una por factura con lineas sin numero de caja, #073) y
// LINEASSINCAJA sus lineas: no se pueden entregar hasta que se numeren, y la
// consola lo avisa. Devuelve JSON {"CAJAS", "PENDIENTES", "FACTURAS",
// "SINNUMERO", "LINEASSINCAJA"} o {"ERROR": "..."}.
function resumen_entrega_consolidado_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return json_encode(array("ERROR" => "Consolidado inválido"));

    // Una caja con numero esta pendiente si no tiene fila en
    // caja_factura_finca (c queda en NULL) o si su ENTREGADA no es 1, igual que
    // en el listado. El JOIN solo toma lineas con numero: una fila vieja de la
    // caja 0 no se mira.
    $sql = "SELECT
        COUNT(DISTINCT IF(d.NUMEROCAJA > 0, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS CAJAS,
        COUNT(DISTINCT IF(d.NUMEROCAJA > 0 AND COALESCE(c.ENTREGADA, 0) <> 1, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS PENDIENTES,
        COUNT(DISTINCT IF(d.NUMEROCAJA > 0 AND COALESCE(c.ENTREGADA, 0) <> 1, d.CODIGOFACTURAFINCA, NULL)) AS FACTURAS,
        COUNT(DISTINCT CASE WHEN COALESCE(d.NUMEROCAJA, 0) <= 0 THEN d.CODIGOFACTURAFINCA END) AS SINNUMERO,
        COUNT(DISTINCT CASE WHEN COALESCE(d.NUMEROCAJA, 0) <= 0 THEN d.CODIGO END) AS LINEASSINCAJA
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        LEFT JOIN caja_factura_finca c
               ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
              AND c.NUMEROCAJA = d.NUMEROCAJA
              AND d.NUMEROCAJA > 0
        ".sql_union_cajas_fisicas_dsft("d", true, "consolidado", $codigo_consolidado)."
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return json_encode(array("ERROR" => "No se pudieron contar las cajas del consolidado"));
    $fila = mysqli_fetch_assoc($resultado);
    return json_encode(array(
        "CAJAS"         => (int)$fila["CAJAS"],
        "PENDIENTES"    => (int)$fila["PENDIENTES"],
        "FACTURAS"      => (int)$fila["FACTURAS"],
        "SINNUMERO"     => (int)$fila["SINNUMERO"],
        "LINEASSINCAJA" => (int)$fila["LINEASSINCAJA"]
        ));
    }

// Marca como entregadas a la carguera SOLO las cajas pendientes de todas las
// facturas del consolidado. Las que ya estaban entregadas no se tocan:
// conservan su FECHAENTREGA y su CODIGOUSUARIOENTREGA. Dos pasos en una
// transaccion:
//   1) UPDATE de las cajas que ya tienen fila y no estan entregadas;
//   2) INSERT de las cajas que todavia no tienen fila (nacen entregadas).
// Igual que confirmar_entrega_factura_dsft: ENTREGADA = 1, FECHAENTREGA =
// NOW() y CODIGOUSUARIOENTREGA = el usuario, mas CODIGOUSUARIOMODIFICA y
// FECHAMODIFICACION. El usuario sale de la sesion (lo pasa el dispatcher).
// Devuelve "OK|<cajas marcadas>" o "ERROR: ...".
function confirmar_entrega_consolidado_dsft($codigo_consolidado, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_usuario     = (int)$codigo_usuario;
    if($codigo_consolidado <= 0)
        return "ERROR: Consolidado inválido";

    // Cajas vivas del consolidado: el par factura + NUMEROCAJA, sin repetir.
    $sql_cajas = "SELECT DISTINCT
            d.CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
            d.NUMEROCAJA AS NUMEROCAJA
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0
          AND d.NUMEROCAJA IS NOT NULL
          AND d.NUMEROCAJA > 0";

    // #089: cuantas cajas REALES faltan entregar (una caja con rango vale por
    // todas las suyas). Es la cantidad que se informa al terminar; abajo se
    // marca una fila por numero de caja, como siempre.
    $pendientes_reales = -1;
    $sql_pendientes = "SELECT
        COUNT(DISTINCT IF(COALESCE(c.ENTREGADA, 0) <> 1, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS PENDIENTES
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        LEFT JOIN caja_factura_finca c
               ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
              AND c.NUMEROCAJA = d.NUMEROCAJA
        ".sql_union_cajas_fisicas_dsft("d", true, "consolidado", $codigo_consolidado)."
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0
          AND d.NUMEROCAJA > 0";
    $resultado_pendientes = mysqli_query($link, $sql_pendientes);
    if($resultado_pendientes && mysqli_num_rows($resultado_pendientes) == 1)
        {
        $fila_pendientes   = mysqli_fetch_assoc($resultado_pendientes);
        $pendientes_reales = (int)$fila_pendientes["PENDIENTES"];
        }

    if(!mysqli_begin_transaction($link))
        return "ERROR: No se pudo iniciar la transacción";

    // 1) Cajas con fila y sin entregar.
    $sql_actualiza = "UPDATE caja_factura_finca c
        INNER JOIN (".$sql_cajas.") v
                ON c.CODIGOFACTURAFINCA = v.CODIGOFACTURAFINCA
               AND c.NUMEROCAJA = v.NUMEROCAJA
        SET c.ENTREGADA = 1,
            c.FECHAENTREGA = NOW(),
            c.CODIGOUSUARIOENTREGA = ".$codigo_usuario.",
            c.CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            c.FECHAMODIFICACION = NOW()
        WHERE (c.ENTREGADA IS NULL OR c.ENTREGADA <> 1)";
    if(!mysqli_query($link, $sql_actualiza))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo confirmar la entrega";
        }
    $actualizadas = mysqli_affected_rows($link);

    // 2) Cajas sin fila: se crea, ya entregada.
    $sql_inserta = "INSERT INTO caja_factura_finca
        (CODIGOFACTURAFINCA, NUMEROCAJA, ENTREGADA, FECHAENTREGA, CODIGOUSUARIOENTREGA,
         CODIGOUSUARIOREGISTRA, FECHAREGISTRO, CODIGOUSUARIOMODIFICA, FECHAMODIFICACION)
        SELECT
            v.CODIGOFACTURAFINCA, v.NUMEROCAJA, 1, NOW(), ".$codigo_usuario.",
            ".$codigo_usuario.", NOW(), ".$codigo_usuario.", NOW()
        FROM (".$sql_cajas.") v
        LEFT JOIN caja_factura_finca c
               ON c.CODIGOFACTURAFINCA = v.CODIGOFACTURAFINCA
              AND c.NUMEROCAJA = v.NUMEROCAJA
        WHERE c.NUMEROCAJA IS NULL";
    if(!mysqli_query($link, $sql_inserta))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo confirmar la entrega";
        }
    $insertadas = mysqli_affected_rows($link);

    if(!mysqli_commit($link))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo confirmar la entrega";
        }
    // #089: se informan las cajas reales. Si no se pudieron contar, o no se
    // marco ninguna, queda la cuenta de siempre (una por numero de caja).
    if($pendientes_reales > 0 && ($actualizadas + $insertadas) > 0)
        return "OK|".$pendientes_reales;
    return "OK|".($actualizadas + $insertadas);
    }

// ----------------------------------------------------------------------------
// GUIA (AWB) POR CAJA
//
// Cada caja queda asignada a UNA sola guia a la vez, en la columna
// caja_factura_finca.CODIGOGUIA (NULL = sin guia). Una sola columna = una sola
// guia; si la caja se reetiqueta, se le cambia la guia.
//
// Las guias elegibles son SIEMPRE las que ya tiene el consolidado
// (guia_consolidado union guia). Si falta una, la usuaria la agrega al
// consolidado con el mecanismo que ya existe y despues la asigna.
//
// Colores del icono icon-hash, iguales en los tres niveles (caja, factura y
// consolidado): GRIS #9e9e9e sin guia (o con alguna caja sin guia) y AMARILLO
// #f9a825 cuando todas tienen. El numero de guia va solo en el title.
// ----------------------------------------------------------------------------

// Guias que tiene asociado un consolidado. Es la lista elegible del dialogo.
function guias_del_consolidado_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $guias              = array();
    if($codigo_consolidado <= 0)
        return $guias;

    // Se trae tambien la fecha de vuelo y cuantas cajas VIVAS con numero usan
    // cada guia (el subquery cruza con detalle_factura_finca para no contar
    // anotaciones de cajas que ya no existen ni de la caja 0). Ordenado por fecha y numero, como pide el dialogo.
    $sql = "SELECT g.CODIGO AS CODIGO,
        g.NUMEROGUIA AS NUMEROGUIA,
        g.FECHAVUELO AS FECHAVUELO,
        (SELECT COUNT(DISTINCT CONCAT(d.CODIGOFACTURAFINCA, '-', d.NUMEROCAJA), COALESCE(kcf.K, 1))
            FROM detalle_factura_finca d
            INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
            INNER JOIN caja_factura_finca c
                    ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
                   AND c.NUMEROCAJA = d.NUMEROCAJA
            ".sql_union_cajas_fisicas_dsft("d", true, "consolidado", $codigo_consolidado)."
            WHERE ff.CODIGOCONSOLIDADO = gc.CODIGOCONSOLIDADO
              AND d.ESTADO >= 0
              AND d.NUMEROCAJA > 0
              AND c.CODIGOGUIA = g.CODIGO) AS CAJAS
        FROM guia_consolidado gc
        INNER JOIN guia g ON gc.CODIGOGUIA = g.CODIGO
        WHERE gc.CODIGOCONSOLIDADO = ".$codigo_consolidado."
        ORDER BY g.FECHAVUELO IS NULL, g.FECHAVUELO, g.NUMEROGUIA";
    $res = mysqli_query($link, $sql);
    if(!$res)
        return $guias;

    $total = mysqli_num_rows($res);
    for($i=1; $i<=$total; $i++)
        {
        $fila    = mysqli_fetch_assoc($res);
        $guias[] = array(
            "CODIGO"     => (int)$fila["CODIGO"],
            "NUMEROGUIA" => (string)$fila["NUMEROGUIA"],
            "FECHAVUELO" => (string)$fila["FECHAVUELO"],
            "CAJAS"      => (int)$fila["CAJAS"]
            );
        }
    return $guias;
    }

// Consolidado al que pertenece una factura_finca (0 si no se encuentra).
function consolidado_de_factura_dsft($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff = (int)$codigo_ff;
    if($codigo_ff <= 0)
        return 0;

    $sql = "SELECT CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO
        FROM factura_finca
        WHERE CODIGO = ".$codigo_ff;
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        return 0;

    $fila = mysqli_fetch_assoc($res);
    return (int)$fila["CODIGOCONSOLIDADO"];
    }

// Valida en el SERVIDOR que la guia pertenezca al consolidado. El dialogo solo
// ofrece las correctas, pero no se confia en eso: la peticion puede venir
// armada a mano.
function guia_pertenece_consolidado_dsft($codigo_consolidado, $codigo_guia)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_guia        = (int)$codigo_guia;
    if($codigo_consolidado <= 0 || $codigo_guia <= 0)
        return 0;

    $sql = "SELECT CODIGOGUIA AS CODIGOGUIA
        FROM guia_consolidado
        WHERE CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND CODIGOGUIA = ".$codigo_guia;
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        return 0;
    return 1;
    }

// Numero de una guia (cadena vacia si no existe). Para los textos y los title.
function numero_guia_dsft($codigo_guia)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_guia = (int)$codigo_guia;
    if($codigo_guia <= 0)
        return "";

    $sql = "SELECT NUMEROGUIA AS NUMEROGUIA FROM guia WHERE CODIGO = ".$codigo_guia;
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        return "";

    $fila = mysqli_fetch_assoc($res);
    return (string)$fila["NUMEROGUIA"];
    }

// Cajas con guia de UNA factura. TOTAL sale de las lineas vivas (ESTADO >= 0):
// las cajas con numero (NUMEROCAJA > 0) mas UNA "caja sin numero" si la
// factura tiene lineas sin numero de caja (#073), que nunca tiene guia; asi
// CONGUIA nunca supera a TOTAL. NUMERADAS son las cajas con numero (las unicas
// que reciben guia) y LINEASSINCAJA las lineas sin numero. Si se pasa
// $codigo_guia, CAMBIAN dice cuantas cajas ya tienen OTRA guia distinta: es el
// numero que el dialogo avisa antes de reasignar.
function cuenta_cajas_con_guia_dsft($codigo_ff, $codigo_guia = 0)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff   = (int)$codigo_ff;
    $codigo_guia = (int)$codigo_guia;
    $conteo      = array("TOTAL" => 0, "CONGUIA" => 0, "CAMBIAN" => 0,
                         "GUIASDISTINTAS" => 0, "NUMEROGUIA" => "", "FECHAVUELO" => "",
                         "NUMERADAS" => 0, "SINNUMERO" => 0, "LINEASSINCAJA" => 0);
    if($codigo_ff <= 0)
        return $conteo;

    // GUIASDISTINTAS y los MIN de guia sirven para el title: cuando CONGUIA
    // iguala a TOTAL y hay una sola guia distinta, se puede nombrarla (el MIN
    // devuelve esa unica). COUNT(DISTINCT) ignora los NULL, pero eso no engana:
    // si alguna caja no tiene guia, CONGUIA queda por debajo de TOTAL. El JOIN
    // solo toma lineas con numero: una fila vieja de la caja 0 no se mira.
    $sql = "SELECT
        COUNT(DISTINCT CASE WHEN d.NUMEROCAJA > 0 THEN d.NUMEROCAJA END, COALESCE(kcf.K, 1)) AS NUMERADAS,
        COUNT(DISTINCT CASE WHEN c.CODIGOGUIA > 0 THEN d.NUMEROCAJA END, COALESCE(kcf.K, 1)) AS CONGUIA,
        COUNT(DISTINCT CASE WHEN c.CODIGOGUIA > 0 AND c.CODIGOGUIA <> ".$codigo_guia." THEN d.NUMEROCAJA END, COALESCE(kcf.K, 1)) AS CAMBIAN,
        COUNT(DISTINCT c.CODIGOGUIA) AS GUIASDISTINTAS,
        COUNT(DISTINCT CASE WHEN COALESCE(d.NUMEROCAJA, 0) <= 0 THEN d.CODIGO END) AS LINEASSINCAJA,
        MIN(g.NUMEROGUIA) AS UNNUMEROGUIA,
        MIN(g.FECHAVUELO) AS UNAFECHAGUIA
        FROM detalle_factura_finca d
        LEFT JOIN caja_factura_finca c
               ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
              AND c.NUMEROCAJA = d.NUMEROCAJA
              AND d.NUMEROCAJA > 0
        LEFT JOIN guia g ON c.CODIGOGUIA = g.CODIGO
        ".sql_union_cajas_fisicas_dsft("d", true, "factura", $codigo_ff)."
        WHERE d.CODIGOFACTURAFINCA = ".$codigo_ff."
          AND d.ESTADO >= 0";
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        return $conteo;

    $fila                      = mysqli_fetch_assoc($res);
    $conteo["NUMERADAS"]       = (int)$fila["NUMERADAS"];
    $conteo["LINEASSINCAJA"]   = (int)$fila["LINEASSINCAJA"];
    $conteo["SINNUMERO"]       = ($conteo["LINEASSINCAJA"] > 0) ? 1 : 0;
    $conteo["TOTAL"]           = $conteo["NUMERADAS"] + $conteo["SINNUMERO"];
    $conteo["CONGUIA"]         = (int)$fila["CONGUIA"];
    $conteo["CAMBIAN"]         = (int)$fila["CAMBIAN"];
    $conteo["GUIASDISTINTAS"]  = (int)$fila["GUIASDISTINTAS"];
    $conteo["NUMEROGUIA"]      = (string)$fila["UNNUMEROGUIA"];
    $conteo["FECHAVUELO"]      = (string)$fila["UNAFECHAGUIA"];
    return $conteo;
    }

// Lo mismo pero de TODO el consolidado. Agrega FACTURAS (con lineas vivas) y
// FACTURASNUMERADAS (con alguna caja con numero), que el dialogo usa para el
// texto "las N cajas de las F facturas". Las cajas se cuentan por el par
// factura+caja, porque el NUMEROCAJA se repite entre facturas distintas.
// SINNUMERO = cajas sin numero (una por factura con lineas sin numero).
function cuenta_cajas_con_guia_consolidado_dsft($codigo_consolidado, $codigo_guia = 0)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_guia        = (int)$codigo_guia;
    $conteo             = array("TOTAL" => 0, "CONGUIA" => 0, "CAMBIAN" => 0, "FACTURAS" => 0,
                                "NUMERADAS" => 0, "SINNUMERO" => 0, "LINEASSINCAJA" => 0, "FACTURASNUMERADAS" => 0);
    if($codigo_consolidado <= 0)
        return $conteo;

    $sql = "SELECT
        COUNT(DISTINCT IF(d.NUMEROCAJA > 0, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS NUMERADAS,
        COUNT(DISTINCT IF(c.CODIGOGUIA > 0, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS CONGUIA,
        COUNT(DISTINCT IF(c.CODIGOGUIA > 0 AND c.CODIGOGUIA <> ".$codigo_guia.", d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS CAMBIAN,
        COUNT(DISTINCT d.CODIGOFACTURAFINCA) AS FACTURAS,
        COUNT(DISTINCT CASE WHEN d.NUMEROCAJA > 0 THEN d.CODIGOFACTURAFINCA END) AS FACTURASNUMERADAS,
        COUNT(DISTINCT CASE WHEN COALESCE(d.NUMEROCAJA, 0) <= 0 THEN d.CODIGOFACTURAFINCA END) AS SINNUMERO,
        COUNT(DISTINCT CASE WHEN COALESCE(d.NUMEROCAJA, 0) <= 0 THEN d.CODIGO END) AS LINEASSINCAJA
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        LEFT JOIN caja_factura_finca c
               ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
              AND c.NUMEROCAJA = d.NUMEROCAJA
              AND d.NUMEROCAJA > 0
        ".sql_union_cajas_fisicas_dsft("d", true, "consolidado", $codigo_consolidado)."
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0";
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        return $conteo;

    $fila                         = mysqli_fetch_assoc($res);
    $conteo["NUMERADAS"]          = (int)$fila["NUMERADAS"];
    $conteo["SINNUMERO"]          = (int)$fila["SINNUMERO"];
    $conteo["LINEASSINCAJA"]      = (int)$fila["LINEASSINCAJA"];
    $conteo["TOTAL"]              = $conteo["NUMERADAS"] + $conteo["SINNUMERO"];
    $conteo["CONGUIA"]            = (int)$fila["CONGUIA"];
    $conteo["CAMBIAN"]            = (int)$fila["CAMBIAN"];
    $conteo["FACTURAS"]           = (int)$fila["FACTURAS"];
    $conteo["FACTURASNUMERADAS"]  = (int)$fila["FACTURASNUMERADAS"];
    return $conteo;
    }

// Resumen de cajas con guia de los consolidados, en UNA sola consulta. El
// listado lo pide una vez para todos (sin parametro) y despues resuelve el
// color de cada fila en memoria, en lugar de consultar por fila; con
// $codigo_consolidado trae solo ese (para repintar el icono # de una fila).
// TOTAL = cajas con numero + cajas sin numero (una por factura con lineas sin
// numero de caja, #073), que nunca tienen guia: igual que la G del listado.
function resumen_guias_consolidados_dsft($codigo_consolidado = 0)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $filtro_consolidado = ($codigo_consolidado > 0)
                        ? "ff.CODIGOCONSOLIDADO = ".$codigo_consolidado
                        : "ff.CODIGOCONSOLIDADO IS NOT NULL";
    $resumen = array();
    $sql = "SELECT ff.CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO,
        COUNT(DISTINCT IF(d.NUMEROCAJA > 0, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS NUMERADAS,
        COUNT(DISTINCT IF(c.CODIGOGUIA > 0, d.CODIGOFACTURAFINCA, NULL), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS CONGUIA,
        COUNT(DISTINCT CASE WHEN COALESCE(d.NUMEROCAJA, 0) <= 0 THEN d.CODIGOFACTURAFINCA END) AS SINNUMERO,
        COUNT(DISTINCT CASE WHEN COALESCE(d.NUMEROCAJA, 0) <= 0 THEN d.CODIGO END) AS LINEASSINCAJA,
        COUNT(DISTINCT c.CODIGOGUIA) AS GUIASDISTINTAS,
        MIN(g.NUMEROGUIA) AS UNNUMEROGUIA,
        MIN(g.FECHAVUELO) AS UNAFECHAGUIA
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        LEFT JOIN caja_factura_finca c
               ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
              AND c.NUMEROCAJA = d.NUMEROCAJA
              AND d.NUMEROCAJA > 0
        LEFT JOIN guia g ON c.CODIGOGUIA = g.CODIGO
        ".sql_union_cajas_fisicas_dsft("d", true, ($codigo_consolidado > 0) ? "consolidado" : "", $codigo_consolidado)."
        WHERE d.ESTADO >= 0
          AND ".$filtro_consolidado."
        GROUP BY ff.CODIGOCONSOLIDADO";
    $res = mysqli_query($link, $sql);
    if(!$res)
        return $resumen;

    $total = mysqli_num_rows($res);
    for($i=1; $i<=$total; $i++)
        {
        $fila = mysqli_fetch_assoc($res);
        $resumen[(int)$fila["CODIGOCONSOLIDADO"]] = array(
            "TOTAL"          => (int)$fila["NUMERADAS"] + (int)$fila["SINNUMERO"],
            "CONGUIA"        => (int)$fila["CONGUIA"],
            "NUMERADAS"      => (int)$fila["NUMERADAS"],
            "SINNUMERO"      => (int)$fila["SINNUMERO"],
            "LINEASSINCAJA"  => (int)$fila["LINEASSINCAJA"],
            "GUIASDISTINTAS" => (int)$fila["GUIASDISTINTAS"],
            "NUMEROGUIA"     => (string)$fila["UNNUMEROGUIA"],
            "FECHAVUELO"     => (string)$fila["UNAFECHAGUIA"]
            );
        }
    return $resumen;
    }

// Color del icono icon-hash a partir de un conteo: amarillo solo si hay cajas y
// TODAS tienen guia. Un unico lugar para que los tres niveles coincidan.
function color_icono_guia_dsft($total, $con_guia)
    {
    $total    = (int)$total;
    $con_guia = (int)$con_guia;
    if($total > 0 && $con_guia >= $total)
        return "#f9a825";
    return "#9e9e9e";
    }

// Title del icono icon-hash a partir de un conteo. Cuando TODAS las cajas
// comparten una sola guia se la nombra con su fecha; si hay guias distintas o
// alguna caja sin guia, se cae al conteo, que es lo unico cierto. Si el conteo
// trae SINNUMERO, el title aclara cuantas de esas cajas son "sin numero".
function titulo_icono_guia_dsft($conteo)
    {
    $total     = (int)$conteo["TOTAL"];
    $con_guia  = (int)$conteo["CONGUIA"];
    $distintas = isset($conteo["GUIASDISTINTAS"]) ? (int)$conteo["GUIASDISTINTAS"] : 0;
    $numero    = isset($conteo["NUMEROGUIA"]) ? trim((string)$conteo["NUMEROGUIA"]) : "";

    if($total > 0 && $con_guia >= $total && $distintas == 1 && $numero != "")
        {
        $fecha  = isset($conteo["FECHAVUELO"]) ? (string)$conteo["FECHAVUELO"] : "";
        $cuanta = ($total == 1) ? "en 1 caja" : "en las ".$total." cajas";
        return "Guía ".$numero." (".texto_fecha_vuelo_dsft($fecha).") ".$cuanta;
        }
    $palabra_caja = ($total == 1) ? "caja" : "cajas";
    $titulo       = "Guía asignada en ".$con_guia." de ".$total." ".$palabra_caja;
    // La caja sin numero (#073) cuenta en el total y nunca tiene guia.
    $sin_numero = isset($conteo["SINNUMERO"]) ? (int)$conteo["SINNUMERO"] : 0;
    if($sin_numero == 1)
        $titulo .= " (1 es una caja sin número)";
    else if($sin_numero > 1)
        $titulo .= " (".$sin_numero." son cajas sin número)";
    return $titulo;
    }

// Asigna (o quita, con $codigo_guia = 0) la guia de UNA caja. La caja tiene
// que tener lineas vivas (#073).
function asignar_guia_caja_dsft($codigo_ff, $numero_caja, $codigo_guia, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff      = (int)$codigo_ff;
    $numero_caja    = (int)$numero_caja;
    $codigo_guia    = (int)$codigo_guia;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_ff <= 0)
        return "ERROR: Factura inválida";
    if($numero_caja <= 0)
        return "ERROR: Caja inválida";
    $lineas_caja = lineas_vivas_caja_dsft($codigo_ff, $numero_caja);
    if($lineas_caja < 0)
        return "ERROR: No se pudo asignar la guía";
    if($lineas_caja == 0)
        return "ERROR: La caja ".$numero_caja." no tiene líneas en esta factura";

    // La guia tiene que pertenecer al consolidado de esta factura.
    if($codigo_guia > 0)
        {
        $codigo_consolidado = consolidado_de_factura_dsft($codigo_ff);
        if($codigo_consolidado <= 0)
            return "ERROR: La factura no pertenece a un consolidado";
        if(guia_pertenece_consolidado_dsft($codigo_consolidado, $codigo_guia) == 0)
            return "ERROR: Esa guía no pertenece al consolidado de la factura";
        }

    $valor_guia = ($codigo_guia > 0) ? (string)$codigo_guia : "NULL";

    $sql = "INSERT INTO caja_factura_finca
        (CODIGOFACTURAFINCA, NUMEROCAJA, CODIGOGUIA,
         CODIGOUSUARIOREGISTRA, FECHAREGISTRO, CODIGOUSUARIOMODIFICA, FECHAMODIFICACION)
        VALUES
        (".$codigo_ff.", ".$numero_caja.", ".$valor_guia.",
         ".$codigo_usuario.", NOW(), ".$codigo_usuario.", NOW())
        ON DUPLICATE KEY UPDATE
        CODIGOGUIA            = ".$valor_guia.",
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()";
    if(!mysqli_query($link, $sql))
        return "ERROR: No se pudo asignar la guía";
    return "OK";
    }

// Asigna (o quita) la guia a TODAS las cajas de una factura, con un solo INSERT
// multifila en lugar de una consulta por caja.
function asignar_guia_factura_dsft($codigo_ff, $codigo_guia, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff      = (int)$codigo_ff;
    $codigo_guia    = (int)$codigo_guia;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_ff <= 0)
        return "ERROR: Factura inválida";

    if($codigo_guia > 0)
        {
        $codigo_consolidado = consolidado_de_factura_dsft($codigo_ff);
        if($codigo_consolidado <= 0)
            return "ERROR: La factura no pertenece a un consolidado";
        if(guia_pertenece_consolidado_dsft($codigo_consolidado, $codigo_guia) == 0)
            return "ERROR: Esa guía no pertenece al consolidado de la factura";
        }

    // Solo cajas con numero (#073): una linea sin numero no es una caja, y antes
    // el (int) de su NULL creaba la "caja 0".
    $sql_cajas = "SELECT DISTINCT NUMEROCAJA AS NUMEROCAJA
        FROM detalle_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND ESTADO >= 0
          AND NUMEROCAJA IS NOT NULL
          AND NUMEROCAJA > 0
        ORDER BY NUMEROCAJA";
    $res_cajas = mysqli_query($link, $sql_cajas);
    if(!$res_cajas)
        return "ERROR: No se pudo asignar la guía";

    $total = mysqli_num_rows($res_cajas);
    if($total == 0)
        return "ERROR: La factura no tiene cajas con número";

    $valor_guia = ($codigo_guia > 0) ? (string)$codigo_guia : "NULL";
    $valores    = array();
    for($i=1; $i<=$total; $i++)
        {
        $fila      = mysqli_fetch_assoc($res_cajas);
        $valores[] = "(".$codigo_ff.", ".(int)$fila["NUMEROCAJA"].", ".$valor_guia.", "
                   .$codigo_usuario.", NOW(), ".$codigo_usuario.", NOW())";
        }

    $sql = "INSERT INTO caja_factura_finca
        (CODIGOFACTURAFINCA, NUMEROCAJA, CODIGOGUIA,
         CODIGOUSUARIOREGISTRA, FECHAREGISTRO, CODIGOUSUARIOMODIFICA, FECHAMODIFICACION)
        VALUES ".implode(", ", $valores)."
        ON DUPLICATE KEY UPDATE
        CODIGOGUIA            = ".$valor_guia.",
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()";
    if(!mysqli_query($link, $sql))
        return "ERROR: No se pudo asignar la guía";
    return "OK";
    }

// Asigna (o quita) la guia a TODAS las cajas de TODAS las facturas del
// consolidado, tambien con un solo INSERT multifila.
function asignar_guia_consolidado_cajas_dsft($codigo_consolidado, $codigo_guia, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_guia        = (int)$codigo_guia;
    $codigo_usuario     = (int)$codigo_usuario;
    if($codigo_consolidado <= 0)
        return "ERROR: Consolidado inválido";

    if($codigo_guia > 0 && guia_pertenece_consolidado_dsft($codigo_consolidado, $codigo_guia) == 0)
        return "ERROR: Esa guía no pertenece a este consolidado";

    // Solo cajas con numero (#073), igual que en la factura.
    $sql_cajas = "SELECT DISTINCT d.CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
        d.NUMEROCAJA AS NUMEROCAJA
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0
          AND d.NUMEROCAJA IS NOT NULL
          AND d.NUMEROCAJA > 0
        ORDER BY d.CODIGOFACTURAFINCA, d.NUMEROCAJA";
    $res_cajas = mysqli_query($link, $sql_cajas);
    if(!$res_cajas)
        return "ERROR: No se pudo asignar la guía";

    $total = mysqli_num_rows($res_cajas);
    if($total == 0)
        return "ERROR: El consolidado no tiene cajas con número";

    $valor_guia = ($codigo_guia > 0) ? (string)$codigo_guia : "NULL";
    $valores    = array();
    for($i=1; $i<=$total; $i++)
        {
        $fila      = mysqli_fetch_assoc($res_cajas);
        $valores[] = "(".(int)$fila["CODIGOFACTURAFINCA"].", ".(int)$fila["NUMEROCAJA"].", ".$valor_guia.", "
                   .$codigo_usuario.", NOW(), ".$codigo_usuario.", NOW())";
        }

    $sql = "INSERT INTO caja_factura_finca
        (CODIGOFACTURAFINCA, NUMEROCAJA, CODIGOGUIA,
         CODIGOUSUARIOREGISTRA, FECHAREGISTRO, CODIGOUSUARIOMODIFICA, FECHAMODIFICACION)
        VALUES ".implode(", ", $valores)."
        ON DUPLICATE KEY UPDATE
        CODIGOGUIA            = ".$valor_guia.",
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()";
    if(!mysqli_query($link, $sql))
        return "ERROR: No se pudo asignar la guía";
    return "OK";
    }

// Cajas que tienen cada guia dentro de una factura o de un consolidado.
// Devuelve array(CODIGOGUIA => cajas). Solo cuenta cajas con numero y con
// lineas vivas, igual que el resto del modulo (una regeneracion puede dejar filas de cajas que ya
// no existen). Para el basurero de cada guia en el selector: se activa solo en
// las guias que usa alguna caja de ese nivel, y el SI / NO dice cuantas.
//   $nivel: "factura" ($codigo = factura) o "consolidado" ($codigo = consolidado).
function cajas_por_guia_dsft($nivel, $codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo = (int)$codigo;
    $cajas  = array();
    if($codigo <= 0)
        return $cajas;
    if($nivel == "factura")
        $filtro_nivel = "d.CODIGOFACTURAFINCA = ".$codigo;
    else
        $filtro_nivel = "ff.CODIGOCONSOLIDADO = ".$codigo;

    $sql = "SELECT c.CODIGOGUIA AS CODIGOGUIA,
        COUNT(DISTINCT d.CODIGOFACTURAFINCA, d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS CAJAS
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        INNER JOIN caja_factura_finca c
                ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
               AND c.NUMEROCAJA = d.NUMEROCAJA
        ".sql_union_cajas_fisicas_dsft("d", true, ($nivel == "factura") ? "factura" : "consolidado", $codigo)."
        WHERE ".$filtro_nivel."
          AND d.ESTADO >= 0
          AND d.NUMEROCAJA > 0
          AND c.CODIGOGUIA > 0
        GROUP BY c.CODIGOGUIA";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return $cajas;
    $total = mysqli_num_rows($resultado);
    for($i=1; $i<=$total; $i++)
        {
        $fila = mysqli_fetch_assoc($resultado);
        $cajas[(int)$fila["CODIGOGUIA"]] = (int)$fila["CAJAS"];
        }
    return $cajas;
    }

// Quita UNA guia de las cajas de una factura o de un consolidado: deja en NULL
// caja_factura_finca.CODIGOGUIA solo en las cajas que tienen ESA guia; las que
// tienen otra guia, o ninguna, no se tocan. Mismas cajas que cuenta
// cajas_por_guia_dsft (las de lineas vivas). Valida en el servidor que la guia
// pertenezca al consolidado y graba el usuario y la fecha de la modificacion.
// Devuelve "OK|<cajas que perdieron la guia>".
//   $nivel: "factura" ($codigo = factura) o "consolidado" ($codigo = consolidado).
function quitar_guia_cajas_dsft($nivel, $codigo, $codigo_guia, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $nivel          = trim((string)$nivel);
    $codigo         = (int)$codigo;
    $codigo_guia    = (int)$codigo_guia;
    $codigo_usuario = (int)$codigo_usuario;
    if($nivel != "factura" && $nivel != "consolidado")
        return "ERROR: Nivel inválido";
    if($codigo <= 0)
        return ($nivel == "factura") ? "ERROR: Factura inválida" : "ERROR: Consolidado inválido";
    if($codigo_guia <= 0)
        return "ERROR: Guía inválida";

    $codigo_consolidado = ($nivel == "factura") ? consolidado_de_factura_dsft($codigo) : $codigo;
    if($codigo_consolidado <= 0)
        return "ERROR: La factura no pertenece a un consolidado";
    if(guia_pertenece_consolidado_dsft($codigo_consolidado, $codigo_guia) == 0)
        return "ERROR: Esa guía no pertenece a este consolidado";

    if($nivel == "factura")
        $filtro_nivel = "d.CODIGOFACTURAFINCA = ".$codigo;
    else
        $filtro_nivel = "ff.CODIGOCONSOLIDADO = ".$codigo_consolidado;

    // #089: cuantas cajas REALES tienen esa guia (una caja con rango vale por
    // todas las suyas). Es la cantidad que se informa al terminar; abajo se
    // quita de una fila por numero de caja, como siempre.
    $cajas_reales = cajas_por_guia_dsft($nivel, $codigo);
    $reales       = isset($cajas_reales[$codigo_guia]) ? (int)$cajas_reales[$codigo_guia] : 0;

    // Las cajas vivas del nivel salen de un subquery derivado (no de
    // caja_factura_finca), asi que MySQL permite usarlo en el UPDATE.
    $sql = "UPDATE caja_factura_finca c
        INNER JOIN (SELECT DISTINCT d.CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
                        d.NUMEROCAJA AS NUMEROCAJA
                    FROM detalle_factura_finca d
                    INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
                    WHERE ".$filtro_nivel."
                      AND d.ESTADO >= 0
                      AND d.NUMEROCAJA > 0) v
                ON v.CODIGOFACTURAFINCA = c.CODIGOFACTURAFINCA
               AND v.NUMEROCAJA = c.NUMEROCAJA
        SET c.CODIGOGUIA = NULL,
            c.CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            c.FECHAMODIFICACION = NOW()
        WHERE c.CODIGOGUIA = ".$codigo_guia;
    // Sin el texto de MySQL: puede traer nombres de la base.
    if(!mysqli_query($link, $sql))
        return "ERROR: No se pudo quitar la guía";
    $quitadas = mysqli_affected_rows($link);
    if($quitadas > 0 && $reales > 0)
        return "OK|".$reales;
    return "OK|".$quitadas;
    }

// Icono icon-hash de la cabecera de una factura, con su color y su title.
// Se pide por AJAX para refrescarlo sin redibujar toda la tarjeta.
function render_icono_guia_factura_dsft($codigo_ff, $codigo_consolidado = 0)
    {
    $codigo_ff = (int)$codigo_ff;
    if($codigo_consolidado <= 0)
        $codigo_consolidado = consolidado_de_factura_dsft($codigo_ff);

    $conteo = cuenta_cajas_con_guia_dsft($codigo_ff);
    $color  = color_icono_guia_dsft($conteo["TOTAL"], $conteo["CONGUIA"]);
    $titulo = htmlspecialchars(titulo_icono_guia_dsft($conteo), ENT_QUOTES, "UTF-8");
    return '<a onclick="sel_guia_abrir_factura('.$codigo_ff.', '.(int)$codigo_consolidado.', this);"'
        .' style="cursor:pointer; color:'.$color.'; margin-left:8px;" title="'.$titulo.'">'
        .'<i class="icon-hash"></i></a>';
    }

// Texto del dialogo SI / NO al asignar una guia a una factura o a un consolidado
// completo. Lo arma el servidor y no el JS porque los numeros (cuantas cajas hay
// y cuantas cambian de guia) dependen de la guia elegida.
//   $contexto: "factura" (y $codigo es la factura) o "consolidado".
function render_confirma_guia_dsft($contexto, $codigo, $codigo_guia)
    {
    $contexto    = strtolower(trim((string)$contexto));
    $codigo      = (int)$codigo;
    $codigo_guia = (int)$codigo_guia;

    if($contexto == "consolidado")
        $conteo = cuenta_cajas_con_guia_consolidado_dsft($codigo, $codigo_guia);
    else
        $conteo = cuenta_cajas_con_guia_dsft($codigo, $codigo_guia);

    // Solo las cajas con numero reciben la guia (#073): las lineas sin numero
    // de caja se avisan aparte y la reciben cuando se numeren.
    $cajas           = (int)$conteo["NUMERADAS"];
    $cambian         = (int)$conteo["CAMBIAN"];
    $conguia         = (int)$conteo["CONGUIA"];
    $lineas_sin_caja = (int)$conteo["LINEASSINCAJA"];
    $nota_sin_caja   = "";
    if($lineas_sin_caja > 0)
        $nota_sin_caja = '<p style="color:#88010e;">'.texto_lineas_dsft($lineas_sin_caja)
                       .' sin número de caja: no '.(($lineas_sin_caja == 1) ? 'recibe' : 'reciben').' la guía hasta que se numere'.(($lineas_sin_caja == 1) ? '' : 'n').'.</p>';

    if($cajas == 0)
        {
        if($lineas_sin_caja > 0)
            return '<p style="color:#88010e;">No hay cajas con número para asignar.</p>'.$nota_sin_caja;
        return '<p style="color:#88010e;">No hay cajas para asignar.</p>';
        }

    // Quitar la guia: solo interesan las cajas que hoy tienen alguna.
    if($codigo_guia <= 0)
        {
        if($conguia == 0)
            return '<p style="color:#88010e;">Ninguna caja tiene guía asignada.</p>';
        $donde = ($contexto == "consolidado") ? "este consolidado" : "esta factura";
        if($conguia == 1)
            return '<p>¿Quitar la guía de la <strong>1</strong> caja de '.$donde.' que la tiene asignada?</p>';
        return '<p>¿Quitar la guía de las <strong>'.$conguia.'</strong> cajas de '.$donde.' que la tienen asignada?</p>';
        }

    $numero_guia = numero_guia_dsft($codigo_guia);
    if($numero_guia == "")
        $numero_guia = (string)$codigo_guia;
    $numero_guia = htmlspecialchars($numero_guia, ENT_QUOTES, "UTF-8");

    $las_cajas = ($cajas == 1) ? 'la <strong>1</strong> caja' : 'las <strong>'.$cajas.'</strong> cajas';
    if($contexto == "consolidado")
        {
        $facturas     = (int)$conteo["FACTURASNUMERADAS"];
        $las_facturas = ($facturas == 1) ? 'la <strong>1</strong> factura' : 'las <strong>'.$facturas.'</strong> facturas';
        $html = '<p>¿Asignar la guía <strong>'.$numero_guia.'</strong> a '.$las_cajas
              .' de '.$las_facturas.' de este consolidado?</p>';
        }
    else
        {
        $html = '<p>¿Asignar la guía <strong>'.$numero_guia.'</strong> a '.$las_cajas
              .' de esta factura?</p>';
        }

    if($cambian > 0)
        $html .= '<p style="color:#88010e;"><strong>'.$cambian.'</strong> caja'.(($cambian == 1) ? '' : 's')
              .' ya tiene'.(($cambian == 1) ? '' : 'n').' otra guía y cambiará'.(($cambian == 1) ? '' : 'n').' de guía.</p>';
    return $html.$nota_sin_caja;
    }

// Aviso previo a regenerar una factura. Cuenta las cajas confirmadas como
// entregadas Y las que tienen guia asignada, porque al rehacer las lineas se
// pueden perder las dos cosas. Devuelve cadena vacia si no hay nada que avisar,
// y en ese caso el JS va directo al dialogo de restaurar.
function render_aviso_regenerar_dsft($codigo_ff)
    {
    $codigo_ff = (int)$codigo_ff;
    if($codigo_ff <= 0)
        return "";

    $entregas  = cuenta_cajas_entregadas_dsft($codigo_ff);
    $guias     = cuenta_cajas_con_guia_dsft($codigo_ff);
    $entregadas = (int)$entregas["ENTREGADAS"];
    $con_guia   = (int)$guias["CONGUIA"];
    if($entregadas == 0 && $con_guia == 0)
        return "";

    $partes = array();
    if($entregadas > 0)
        $partes[] = '<strong>'.$entregadas.'</strong> caja'.(($entregadas == 1) ? '' : 's').' confirmada'.(($entregadas == 1) ? '' : 's').' como entregada'.(($entregadas == 1) ? '' : 's');
    if($con_guia > 0)
        $partes[] = '<strong>'.$con_guia.'</strong> caja'.(($con_guia == 1) ? '' : 's').' con guía asignada';

    $html  = '<p>Esta factura tiene '.implode(' y ', $partes).'.</p>';
    $html .= '<p style="color:#88010e;">Al regenerar se rehacen las líneas y se pueden perder esas marcas.</p>';
    $html .= '<p>¿Continuar?</p>';
    return $html;
    }

// ----------------------------------------------------------------------------
// MODO SELECCION: pasar varias lineas a otra medida
//
// Sirve para corregir rapido las medidas que la IA leyo mal. Cambia SOLO el
// LARGO: el precio, los tallos y la caja quedan como estan, porque la finca
// cobro lo que dice la factura y lo que estaba mal es la medida.
//
// No une las lineas que queden repetidas (misma caja, variedad y largo): se
// dejan visibles y decide la usuaria, igual que con la edicion por doble clic.
// ----------------------------------------------------------------------------

// $codigos_lineas: CODIGO de detalle_factura_finca separados por coma.
// Retorna "OK|<cantidad actualizada>" o el mensaje de error.
function mover_lineas_medida_dsft($codigo_ff, $codigos_lineas, $largo, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff      = (int)$codigo_ff;
    $largo          = (int)$largo;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_ff <= 0)
        return "ERROR: Factura invalida";
    if($largo <= 0)
        return "ERROR: Medida invalida";
    if($largo > 500)
        return "ERROR: La medida no puede ser mayor a 500 cm";

    // Cada codigo a entero; se descartan los vacios y los que no sean validos.
    $partes = explode(",", (string)$codigos_lineas);
    $total  = count($partes);
    $codigos = array();
    for($i=0; $i<$total; $i++)
        {
        $n = (int)trim($partes[$i]);
        if($n > 0 && !in_array($n, $codigos, true))
            $codigos[] = $n;
        }
    if(count($codigos) == 0)
        return "ERROR: No hay lineas seleccionadas";

    // El filtro por CODIGOFACTURAFINCA es la garantia de que no se toque una
    // linea de otra factura, aunque la peticion venga armada a mano.
    $sql = "UPDATE detalle_factura_finca SET
        LARGO                 = ".$largo.",
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO IN (".implode(",", $codigos).")
          AND CODIGOFACTURAFINCA = ".$codigo_ff."
          AND ESTADO >= 0";
    if(!mysqli_query($link, $sql))
        return "ERROR: ".mysqli_error($link);

    return "OK|".mysqli_affected_rows($link);
    }

// ----------------------------------------------------------------------------
// BORRAR UNA CAJA COMPLETA
// ----------------------------------------------------------------------------

// Lineas y tallos de cada caja de una factura, en UNA sola consulta. El grid la
// pide una vez y despues resuelve cada fila en memoria; los numeros van en el
// icono de borrar para que el dialogo de confirmacion no necesite otra vuelta
// al servidor. Devuelve un arreglo indexado por NUMEROCAJA.
function resumen_cajas_factura_dsft($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff = (int)$codigo_ff;
    $resumen   = array();
    if($codigo_ff <= 0)
        return $resumen;

    $sql = "SELECT NUMEROCAJA AS NUMEROCAJA,
        COUNT(*) AS LINEAS,
        COALESCE(SUM(TALLOSTOTAL), 0) AS TALLOS
        FROM detalle_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND ESTADO >= 0
        GROUP BY NUMEROCAJA";
    $res = mysqli_query($link, $sql);
    if(!$res)
        return $resumen;

    $total = mysqli_num_rows($res);
    for($i=1; $i<=$total; $i++)
        {
        $fila = mysqli_fetch_assoc($res);
        $resumen[(int)$fila["NUMEROCAJA"]] = array(
            "LINEAS" => (int)$fila["LINEAS"],
            "TALLOS" => (int)$fila["TALLOS"]
            );
        }
    return $resumen;
    }

// Borra una caja entera: sus lineas de detalle y su registro de
// caja_factura_finca, en una transaccion. El segundo DELETE no es opcional: sin
// el queda una anotacion huerfana y, como agregar_caja_detalle_dsft numera con
// MAX(NUMEROCAJA)+1, una caja nueva podria heredar la entrega o la guia de esta.
// Es el mismo cierre que hace eliminar_linea_detalle_dsft cuando borra la ultima
// linea de una caja. Los totales de la factura no se recalculan porque no estan
// almacenados: render_totales_factura_dsft los suma al vuelo.
// NO se renumeran las cajas restantes: queda el hueco, igual que hoy.
function borrar_caja_detalle_dsft($codigo_ff, $numero_caja, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff      = (int)$codigo_ff;
    $numero_caja    = (int)$numero_caja;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_ff <= 0)
        return "ERROR: Factura invalida";
    if($numero_caja <= 0)
        return "ERROR: Caja invalida";

    mysqli_begin_transaction($link);

    $sql_det = "DELETE FROM detalle_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND NUMEROCAJA = ".$numero_caja;
    if(!mysqli_query($link, $sql_det))
        {
        $error = mysqli_error($link);
        mysqli_rollback($link);
        return "ERROR: ".$error;
        }
    $borradas = mysqli_affected_rows($link);

    $sql_caja = "DELETE FROM caja_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND NUMEROCAJA = ".$numero_caja;
    if(!mysqli_query($link, $sql_caja))
        {
        $error = mysqli_error($link);
        mysqli_rollback($link);
        return "ERROR: ".$error;
        }

    mysqli_commit($link);
    return "OK|".$borradas;
    }

// Helper interno de detalle_consolidado_dsft. Renderiza el grid posicional de
// detalle_factura_finca con una columna por cada medida de lista_cms_dsft() y
// FB equivalente (FB=1, HB=0.5, QB=0.25, OB/EB=0.125) en la primera linea de
// cada caja.
function _render_grid_factura($link, $codigo_ff, $finca, $codigo_consolidado = 0)
    {
    mysqli_report(MYSQLI_REPORT_OFF);
    // #089: cada linea trae ademas las cajas fisicas de su caja (CAJASFISICAS:
    // N si es un rango como "4-11", 1 si no) y el texto del rango (RANGOCAJA),
    // los dos de la primera linea viva de la caja.
    $sql = "SELECT d.*,
        ".sql_cajas_fisicas_dsft("pcf")." AS CAJASFISICAS,
        pcf.CAMPOC4 AS RANGOCAJA
        FROM detalle_factura_finca d
        ".sql_union_cajas_fisicas_dsft("d", false, "factura", (int)$codigo_ff)."
        WHERE d.CODIGOFACTURAFINCA = ".(int)$codigo_ff."
        ORDER BY d.NUMEROCAJA, d.INDICELINEA";
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        {
        // Sin lineas: mostrar mensaje + boton "Agregar caja" para que la
        // usuaria pueda empezar a cargar (caso tipico de factura creada a mano).
        $html  = "<p style='color:#888; font-size:11px;'>Sin lineas de detalle.</p>";
        $html .= '<div style="margin-top:6px;">';
        $html .= '<a onclick="agregar_caja_detalle('.(int)$codigo_ff.');"';
        $html .= ' style="cursor:pointer; color:#88010e; font-size:12px;">';
        $html .= '<i class="icon-plus"></i> Agregar caja</a>';
        $html .= '</div>';
        return $html;
        }

    $total     = mysqli_num_rows($res);
    $cms       = lista_cms_dsft($codigo_consolidado);
    $total_cms = count($cms);

    // Estado de entrega de TODAS las cajas de la factura, de una sola vez.
    // Cada fila lo resuelve en memoria: ninguna consulta por caja.
    $entregas = estado_cajas_factura_dsft($codigo_ff);
    // Lineas y tallos por caja, para el dialogo de "borrar caja completa".
    $resumen_cajas = resumen_cajas_factura_dsft($codigo_ff);

    $html  = '<table class="grid_factura_detalle" style="width:100%; border-collapse:collapse; font-size:11px;">';
    $html .= '<tr style="background:#88010e; color:#fff;">';
    $html .= '<th style="padding:2px 4px;">FB</th>';
    $html .= '<th style="padding:2px 4px;">PROD</th>';
    $html .= '<th style="padding:2px 4px;">VARIETY</th>';
    for($c=0; $c<$total_cms; $c++)
        // th_cm_sel + data-: en modo seleccion el JS los vuelve clicables para
        // pasar las lineas marcadas a esa medida.
        $html .= '<th class="th_cm_sel" data-cm="'.$cms[$c].'" data-ff="'.(int)$codigo_ff.'" style="padding:2px 3px; width:32px; text-align:center;">'.$cms[$c].'</th>';
    $html .= '<th style="padding:2px 4px; text-align:right;">ST PR</th>';
    $html .= '<th style="padding:2px 4px; text-align:right;">TOT</th>';
    $html .= '<th style="padding:2px 4px; width:25px;">A</th>';
    $html .= '<th style="padding:2px 4px; width:40px;">OP</th>';
    $html .= '</tr>';

    $caja_anterior = -1;
    for($i=1; $i<=$total; $i++)
        {
        $d            = mysqli_fetch_assoc($res);
        $codigo_linea = (int)$d["CODIGO"];
        $num_caja     = (int)$d["NUMEROCAJA"];
        $tipo_caja    = strtoupper(trim((string)$d["TIPOCAJA"]));
        $largo        = ($d["LARGO"] !== null) ? (int)$d["LARGO"] : null;
        $tallos       = ($d["TALLOSTOTAL"] !== null) ? (int)$d["TALLOSTOTAL"] : null;
        // Linea sin numero de caja (NUMEROCAJA vacio o 0, #073): no es una caja.
        // Muestra "S/N" en FB (doble clic para numerarla), su PROD se edita
        // solo para ella y no lleva iconos de entrega, guia, borrar caja ni +.
        $sin_caja     = ($num_caja <= 0);

        // FB solo en primera linea de cada caja. es_primera_caja se usa para
        // decidir si pintamos el boton "+ agregar linea a esta caja".
        $fb              = "";
        $es_primera_caja = (!$sin_caja && $num_caja != $caja_anterior);
        $cajas_fisicas   = 1;
        $etiqueta_caja   = "Caja ".$num_caja;
        if($es_primera_caja)
            {
            if($tipo_caja == "FB")
                $fb = "1";
            else if($tipo_caja == "HB")
                $fb = "0.5";
            else if($tipo_caja == "QB")
                $fb = "0.25";
            else if($tipo_caja == "OB" || $tipo_caja == "EB")
                $fb = "0.125";
            // #089: una caja con rango vale por todas sus cajas (HB "4-11":
            // 0.5 x 8 = 4.0). $etiqueta_caja: "Caja 4" o "Cajas 4 a 11".
            $cajas_fisicas = isset($d["CAJASFISICAS"]) ? (int)$d["CAJASFISICAS"] : 1;
            $etiqueta_caja = texto_caja_rango_dsft($num_caja, $cajas_fisicas, isset($d["RANGOCAJA"]) ? $d["RANGOCAJA"] : "");
            if($cajas_fisicas > 1 && $fb != "")
                $fb = texto_fb_rango_dsft((float)$fb * $cajas_fisicas);
            $caja_anterior = $num_caja;
            }

        $bg = ($i % 2 == 0) ? "#f9f9f9" : "#fff";
        $html .= '<tr data-codigo="'.$codigo_linea.'" style="background:'.$bg.';">';
        if($sin_caja)
            {
            // S/N en rojo: doble clic abre el dialogo para numerar la linea
            // (una caja de la factura o una nueva).
            $titulo_sin_caja = "Línea sin número de caja".(($tipo_caja != "") ? " (".$tipo_caja.")" : "").": doble clic para numerarla";
            $html .= '<td class="celda_sin_caja" data-codigo="'.$codigo_linea.'" data-ff="'.(int)$codigo_ff.'"'
                .' style="padding:2px 4px; text-align:center; border:1px solid #ddd; color:#c62828; font-weight:bold; cursor:pointer;"'
                .' title="'.htmlspecialchars($titulo_sin_caja, ENT_QUOTES, "UTF-8").'">S/N</td>';
            }
        else
            {
            // FB no editable; el title dice la caja y su tipo.
            $titulo_fb = "";
            if($es_primera_caja)
                $titulo_fb = ' title="'.htmlspecialchars($etiqueta_caja.(($tipo_caja != "") ? " (".$tipo_caja.")" : ""), ENT_QUOTES, "UTF-8").'"';
            $html .= '<td style="padding:2px 4px; text-align:center; border:1px solid #ddd;"'.$titulo_fb.'>'.$fb.'</td>';
            }
        // PROD: producto de la linea (truncado a 8 con title completo). Editable
        // con DOBLE-click solo en la primera linea de cada caja (celda_prod); el
        // cambio aplica a TODAS las lineas de esa caja. Las demas filas lo muestran
        // sin la clase (no clickeables). Una linea sin numero de caja se edita
        // sola: data-caja="0" y el JS manda su CODIGO (#073).
        $prod_raw     = (string)$d["PRODUCTO"];
        $prod_display = htmlspecialchars(strtoupper(substr(trim($prod_raw), 0, 8)), ENT_QUOTES, "UTF-8");
        $prod_title   = htmlspecialchars(strtoupper($prod_raw), ENT_QUOTES, "UTF-8");
        if($es_primera_caja || $sin_caja)
            $html .= '<td class="celda_prod" data-codigo="'.$codigo_linea.'" data-caja="'.($sin_caja ? 0 : $num_caja).'" data-ff="'.(int)$codigo_ff.'" style="padding:2px 4px; border:1px solid #ddd; cursor:pointer;" title="'.$prod_title.'">'.$prod_display.'</td>';
        else
            $html .= '<td style="padding:2px 4px; border:1px solid #ddd;" title="'.$prod_title.'">'.$prod_display.'</td>';
        // VARIEDAD editable, siempre en mayuscula.
        $html .= '<td class="celda_editable" data-field="VARIEDAD" style="padding:2px 4px; border:1px solid #ddd;">'.htmlspecialchars(strtoupper((string)$d["VARIEDAD"]), ENT_QUOTES, "UTF-8").'</td>';

        // Columnas cm: TODAS interactivas (vacias y con valor). Doble-click para
        // mover/setear el valor en la columna cm correspondiente al LARGO.
        for($c=0; $c<$total_cms; $c++)
            {
            $val = "";
            if($largo !== null && $largo == $cms[$c] && $tallos !== null)
                $val = (string)$tallos;
            $html .= '<td class="celda_editable celda_cm" data-field="CM" data-cm="'.$cms[$c].'" style="padding:2px 3px; text-align:center; border:1px solid #ddd;">'.$val.'</td>';
            }

        $precio_u     = ($d["PRECIOUNITARIO"] !== null) ? number_format((float)$d["PRECIOUNITARIO"], 2) : "";
        $precio_t     = ($d["PRECIOTOTAL"] !== null) ? number_format((float)$d["PRECIOTOTAL"], 2) : "";
        $alerta_raw = (string)$d["ALERTA"];

        // ST PRICE editable (PRECIOUNITARIO). TOTAL y ALERTA no editables.
        $html .= '<td class="celda_editable" data-field="PRECIOUNITARIO" style="padding:2px 4px; text-align:right; border:1px solid #ddd;">'.$precio_u.'</td>';
        $html .= '<td data-field="PRECIOTOTAL" style="padding:2px 4px; text-align:right; border:1px solid #ddd;">'.$precio_t.'</td>';
        // Columna ALERTA: triangulo clickeable si hay alerta (naranja si esta
        // pendiente, verde si ya se reviso: CAMPOE5 = 1, #087 c1) y visto
        // verde si no hay.
        if(trim($alerta_raw) != "")
            {
            // Sin texto en el onclick: la consola abre el dialogo con un
            // manejador delegado sobre .alerta_linea y le pide el texto al
            // servidor (alerta_linea_dsft), que lo muestra escapado.
            $alerta_revisada = (isset($d["CAMPOE5"]) && (int)$d["CAMPOE5"] == 1);
            $html .= '<td style="padding:2px 4px; text-align:center; border:1px solid #ddd;">'
                .'<a class="alerta_linea" data-codigo="'.$codigo_linea.'" data-ff="'.(int)$codigo_ff.'" data-revisada="'.($alerta_revisada ? 1 : 0).'"'
                .' style="cursor:pointer; color:'.($alerta_revisada ? '#2e7d32' : '#cc7700').';"'
                .' title="'.($alerta_revisada ? 'Alerta revisada: ver' : 'Ver alerta').'"><i class="icon-warning"></i></a></td>';
            }
        else
            {
            $html .= '<td style="padding:2px 4px; text-align:center; border:1px solid #ddd;"><span style="color:#2e7d32;"><i class="icon-checkmark"></i></span></td>';
            }
        // Columna de opciones: en la primera linea de cada caja, mostrar tambien
        // un boton "+" que agrega una linea adicional a la MISMA caja (mismo
        // NUMEROCAJA y TIPOCAJA). Siempre se muestra el "x" para eliminar.
        $html .= '<td style="padding:2px 4px; text-align:right; border:1px solid #ddd; white-space:nowrap;">';
        if($es_primera_caja)
            {
            // Icono de entrega a la carguera: SOLO en la primera linea de la
            // caja (la misma fila donde va el FB). Verde = entregada.
            $entregada  = (isset($entregas[$num_caja]) && $entregas[$num_caja]["ENTREGADA"] == 1);
            $color_ship = $entregada ? "#2e7d32" : "#c62828";
            if($entregada)
                {
                // "Entrega registrada por X": el sistema sabe quien la REGISTRO,
                // no quien llevo fisicamente la caja. En cajas marcadas antes de
                // existir CODIGOUSUARIOENTREGA el usuario viene NULL y se omite.
                $titulo_ship = $etiqueta_caja.": entrega registrada";
                if($entregas[$num_caja]["USUARIO"] != "")
                    $titulo_ship .= " por ".$entregas[$num_caja]["USUARIO"];
                if($entregas[$num_caja]["FECHAENTREGA"] != "")
                    $titulo_ship .= " el ".$entregas[$num_caja]["FECHAENTREGA"];
                $titulo_ship .= ". Click para desmarcar.";
                }
            else
                {
                // #089: un rango se entrega completo, de una vez.
                $titulo_ship = ($cajas_fisicas > 1) ? $etiqueta_caja." sin entregar. Click para marcarlas como entregadas." : "Caja ".$num_caja." sin entregar. Click para marcar como entregada.";
                }
            // data-entregada lo lee el JS para saber a que estado pasa el
            // clic y elegir el texto del aviso breve. El estado real lo sigue
            // decidiendo el servidor.
            $html .= '<a id="id_ship_'.(int)$codigo_ff.'_'.$num_caja.'" data-entregada="'.($entregada ? 1 : 0).'" data-cajas="'.$cajas_fisicas.'" data-etiqueta="'.htmlspecialchars($etiqueta_caja, ENT_QUOTES, "UTF-8").'" onclick="alternar_entrega_caja('.(int)$codigo_ff.', '.$num_caja.', this);" style="cursor:pointer; color:'.$color_ship.'; margin-right:4px;" title="'.htmlspecialchars($titulo_ship, ENT_QUOTES, "UTF-8").'"><i class="icon-shipping" style="font-size:11px;"></i></a>';

            // Guia (AWB) de la caja: gris sin guia, amarillo con guia. El numero
            // no se escribe en el grid, va solo en el title.
            $codigo_guia_caja = isset($entregas[$num_caja]) ? (int)$entregas[$num_caja]["CODIGOGUIA"] : 0;
            $numero_guia_caja = isset($entregas[$num_caja]) ? (string)$entregas[$num_caja]["NUMEROGUIA"] : "";
            $color_guia       = color_icono_guia_dsft(1, ($codigo_guia_caja > 0) ? 1 : 0);
            $fecha_guia_caja = isset($entregas[$num_caja]) ? (string)$entregas[$num_caja]["FECHAVUELO"] : "";
            if($codigo_guia_caja > 0)
                $titulo_guia = "Guía ".$numero_guia_caja." (".texto_fecha_vuelo_dsft($fecha_guia_caja).")"
                             . (($cajas_fisicas > 1) ? " en las ".strtolower($etiqueta_caja) : " en la caja ".$num_caja).". Click para cambiarla.";
            else
                $titulo_guia = ($cajas_fisicas > 1) ? $etiqueta_caja." sin guía. Click para asignarles una." : "Caja ".$num_caja." sin guía. Click para asignarle una.";
            $html .= '<a id="id_guia_caja_'.(int)$codigo_ff.'_'.$num_caja.'" data-guia="'.$codigo_guia_caja.'" onclick="sel_guia_abrir_caja('.(int)$codigo_ff.', '.$num_caja.', '.(int)$codigo_consolidado.', '.$codigo_guia_caja.', this);" style="cursor:pointer; color:'.$color_guia.'; margin-right:4px;" title="'.htmlspecialchars($titulo_guia, ENT_QUOTES, "UTF-8").'"><i class="icon-hash" style="font-size:11px;"></i></a>';

            // Borrar la caja COMPLETA. icon-cancel para no confundirlo con el
            // icon-minus que borra una sola linea y convive en esta misma fila.
            // Los conteos y el estado viajan en data-: el dialogo los usa sin
            // volver a consultar al servidor.
            $cajas_lineas = isset($resumen_cajas[$num_caja]) ? (int)$resumen_cajas[$num_caja]["LINEAS"] : 0;
            $cajas_tallos = isset($resumen_cajas[$num_caja]) ? (int)$resumen_cajas[$num_caja]["TALLOS"] : 0;
            $html .= '<a onclick="borrar_caja_detalle('.(int)$codigo_ff.', '.$num_caja.', this);"';
            $html .= ' data-lineas="'.$cajas_lineas.'" data-tallos="'.$cajas_tallos.'"';
            $html .= ' data-entregada="'.($entregada ? 1 : 0).'" data-guia="'.htmlspecialchars($numero_guia_caja, ENT_QUOTES, "UTF-8").'"';
            $html .= ' style="cursor:pointer; color:#88010e; margin-right:4px;" title="Borrar caja '.$num_caja.' completa"><i class="icon-cancel" style="font-size:11px;"></i></a>';

            $tipo_caja_js = texto_js_dsft($tipo_caja);
            $html .= '<a onclick="agregar_linea_a_caja('.(int)$codigo_ff.', '.$num_caja.', '.$tipo_caja_js.');" style="cursor:pointer; color:#2e7d32; margin-right:4px;" title="Agregar linea a esta caja"><i class="icon-plus" style="font-size:10px;"></i></a>';
            }
        $html .= '<a onclick="eliminar_linea_detalle('.$codigo_linea.', '.(int)$codigo_ff.');" style="cursor:pointer; color:#88010e;" title="Eliminar linea"><i class="icon-minus" style="font-size:10px;"></i></a>';
        $html .= '</td>';
        $html .= '</tr>';
        }

    $html .= '</table>';
    // Boton agregar caja debajo de la tabla (abre dialog para elegir tipo).
    $html .= '<div style="margin-top:6px;"><a onclick="agregar_caja_detalle('.(int)$codigo_ff.');" style="cursor:pointer; color:#88010e; font-size:12px;"><i class="icon-plus"></i> Agregar caja</a></div>';
    return $html;
    }


// Actualiza un campo editable de una linea de detalle_factura_finca.
// Lista blanca de campos: VARIEDAD, LARGO, TALLOSTOTAL, PRECIOUNITARIO.
// Si el campo afecta el total (PRECIOUNITARIO o TALLOSTOTAL), recalcula
// PRECIOTOTAL = TALLOSTOTAL * PRECIOUNITARIO en una segunda query.
function actualizar_celda_detalle_dsft($codigo, $campo, $valor)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo <= 0)
        return "Codigo invalido";

    // Lista blanca de campos editables.
    $editables = array("VARIEDAD", "LARGO", "TALLOSTOTAL", "PRECIOUNITARIO");
    $campo     = strtoupper(trim((string)$campo));
    $valido    = 0;
    $total_ed  = count($editables);
    for($k=0; $k<$total_ed; $k++)
        {
        if($editables[$k] == $campo)
            {
            $valido = 1;
            break;
            }
        }
    if($valido == 0)
        return "Campo no editable";

    // Construir el valor sanitizado segun el tipo de campo.
    if($campo == "VARIEDAD")
        {
        $valor_sql = "'".mysqli_real_escape_string($link, strtoupper(trim((string)$valor)))."'";
        }
    else if($campo == "LARGO" || $campo == "TALLOSTOTAL")
        {
        $valor_int = (int)$valor;
        if($valor_int < 0)
            {
            if($campo == "TALLOSTOTAL")
                return "Los tallos no pueden ser negativos";
            return "El valor no puede ser negativo";
            }
        $valor_sql = (string)$valor_int;
        }
    else
        {
        // PRECIOUNITARIO: aceptar decimales.
        $valor_float = (float)str_replace(",", ".", (string)$valor);
        if($valor_float < 0)
            return "El precio no puede ser negativo";
        $valor_sql = number_format($valor_float, 4, '.', '');
        }

    $sql = "UPDATE detalle_factura_finca
        SET ".$campo." = ".$valor_sql.",
            FECHAMODIFICACION     = NOW(),
            CODIGOUSUARIOMODIFICA = 0
        WHERE CODIGO = ".$codigo;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "No se pudo grabar el cambio";

    // Si cambio el precio o los tallos, recalcular PRECIOTOTAL.
    if($campo == "PRECIOUNITARIO" || $campo == "TALLOSTOTAL")
        {
        $sql_rec = "UPDATE detalle_factura_finca
            SET PRECIOTOTAL = COALESCE(TALLOSTOTAL,0) * COALESCE(PRECIOUNITARIO,0),
                FECHAMODIFICACION = NOW()
            WHERE CODIGO = ".$codigo;
        mysqli_query($link, $sql_rec);
        }

    return "OK";
    }

// Elimina (DELETE fisico) una linea de detalle_factura_finca por CODIGO.
function eliminar_linea_detalle_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo = (int)$codigo;
    if($codigo <= 0)
        return "Codigo invalido";

    // Guardar a que caja pertenece ANTES de borrarla, para poder limpiar la
    // confirmacion de entrega si esta era su ultima linea.
    $codigo_ff   = 0;
    $numero_caja = 0;
    $sql_caja = "SELECT CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA, NUMEROCAJA AS NUMEROCAJA
        FROM detalle_factura_finca
        WHERE CODIGO = ".$codigo;
    $res_caja = mysqli_query($link, $sql_caja);
    if($res_caja && mysqli_num_rows($res_caja) > 0)
        {
        $fila_caja   = mysqli_fetch_assoc($res_caja);
        $codigo_ff   = (int)$fila_caja["CODIGOFACTURAFINCA"];
        $numero_caja = (int)$fila_caja["NUMEROCAJA"];
        }

    $sql = "DELETE FROM detalle_factura_finca WHERE CODIGO = ".$codigo;
    $r   = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);

    // Si la caja se quedo sin lineas, borrar su registro en caja_factura_finca.
    // Sin esto la anotacion queda huerfana y, como agregar_caja_detalle_dsft
    // numera con MAX(NUMEROCAJA)+1, el numero se reutiliza y la caja nueva
    // naceria marcada como entregada.
    if($codigo_ff > 0 && $numero_caja > 0)
        {
        $sql_quedan = "SELECT COUNT(*) AS QUEDAN
            FROM detalle_factura_finca
            WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
              AND NUMEROCAJA = ".$numero_caja;
        $res_quedan = mysqli_query($link, $sql_quedan);
        if($res_quedan && mysqli_num_rows($res_quedan) > 0)
            {
            $fila_quedan = mysqli_fetch_assoc($res_quedan);
            if((int)$fila_quedan["QUEDAN"] == 0)
                {
                $sql_borra = "DELETE FROM caja_factura_finca
                    WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
                      AND NUMEROCAJA = ".$numero_caja;
                mysqli_query($link, $sql_borra);
                }
            }
        }

    return "OK";
    }

// Restaura el detalle de una factura usando el JSON original guardado en
// factura_finca.RESPUESTACLAUDE (la respuesta cruda de la IA). NO vuelve a
// llamar a Claude/Haiku: solo reusa lo que la IA dijo la primera vez.
// Borra detalle_factura_finca actual y vuelve a insertar desde el JSON, en una
// transaccion (si falla un INSERT, la factura queda como estaba). Si la
// factura tiene un tipo de producto confirmado, las lineas nuevas lo toman.
// #089 c1: si la factura se leyo con el texto ordenado, las cajas que el JSON
// trae con rango vuelven a nacer con CAMPOE4 y CAMPOC4.
// Retorna "OK|N" donde N es el numero de lineas reinsertadas, o un mensaje
// de error.
function regenerar_detalle_factura_dsft($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff = (int)$codigo_ff;
    if($codigo_ff <= 0)
        return "Codigo invalido";

    // 1) Leer el JSON definitivo (ya limpio y estructurado, guardado al
    //    finalizar el procesamiento de Haiku/OCR/formateador) y el tipo de
    //    producto confirmado en la cabecera.
    $sql = "SELECT
        RESPUESTACLAUDE2 AS RESPUESTACLAUDE2,
        CODIGOTIPOPRODUCTO AS CODIGOTIPOPRODUCTO
        FROM factura_finca
        WHERE CODIGO = ".$codigo_ff;
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        return "Factura no encontrada";
    $fila     = mysqli_fetch_assoc($res);
    $json_raw = (string)$fila["RESPUESTACLAUDE2"];
    if(trim($json_raw) == "")
        return "No hay JSON definitivo. Reprocese la factura.";

    // 2) Decodificar directamente (es el JSON ya estructurado).
    $arreglo = json_decode($json_raw, true);
    if(!$arreglo || !isset($arreglo["CAJAS"]))
        return "JSON definitivo invalido o sin CAJAS";

    // Con un tipo confirmado en la cabecera, las lineas nuevas lo toman (codigo
    // y texto, igual que confirmar_tipo_producto_dsft): si no, la factura
    // quedaba confirmada con todas sus lineas sin tipo (#073). Un tipo que ya
    // no existe se ignora y las lineas quedan como las lee la IA.
    $codigo_tipo = (int)$fila["CODIGOTIPOPRODUCTO"];
    $nombre_tipo = "";
    if($codigo_tipo > 0)
        {
        $sql_tipo = "SELECT
            NOMBRE AS NOMBRE
            FROM tipo_producto
            WHERE CODIGO = ".$codigo_tipo;
        $resultado_tipo = mysqli_query($link, $sql_tipo);
        if(!$resultado_tipo)
            return "ERROR: No se pudo regenerar la factura";
        if(mysqli_num_rows($resultado_tipo) == 0)
            $codigo_tipo = 0;
        else
            {
            $fila_tipo   = mysqli_fetch_assoc($resultado_tipo);
            $nombre_tipo = (string)$fila_tipo["NOMBRE"];
            }
        }

    // 3) Todo en una transaccion (#073): si falla un INSERT se deshace todo y
    //    la factura queda como estaba, no a medias.
    if(!mysqli_begin_transaction($link))
        return "ERROR: No se pudo regenerar la factura";

    // Eliminar el detalle actual.
    // El detalle se rehace desde cero y la numeracion de cajas arranca de nuevo,
    // asi que TODAS las anotaciones de caja_factura_finca de esta factura quedan
    // obsoletas. Sin este borrado quedan huerfanas: invisibles en el grid pero
    // apuntando a una guia (que ademas puede haberse borrado, porque ahora la
    // guia es propia del consolidado y se elimina al quitarla). Es lo que el
    // dialogo de regenerar ya advierte que se pierde.
    $sql_cajas = "DELETE FROM caja_factura_finca WHERE CODIGOFACTURAFINCA = ".$codigo_ff;
    if(!mysqli_query($link, $sql_cajas))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo regenerar la factura";
        }

    $sql_del = "DELETE FROM detalle_factura_finca WHERE CODIGOFACTURAFINCA = ".$codigo_ff;
    if(!mysqli_query($link, $sql_del))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo regenerar la factura";
        }

    // 4) Re-insertar lineas desde el JSON (misma logica que el flujo
    //    original de inserta_detalle_factura_finca).
    $cajas        = $arreglo["CAJAS"];
    $total_cajas  = count($cajas);
    $indice_linea = 0;
    $lineas_ok    = 0;
    // #089 c1: el rango de cajas solo se conserva si la factura se leyo con el
    // texto ordenado del PDF (#088), que es el unico metodo que lo graba.
    // #090: la lectura con el texto ordenado tambien puede venir de Haiku 5.5
    // ("HAIKU55_TEXTO_ORDENADO"); vale igual.
    $con_texto_ordenado = (isset($arreglo["METADATOS"]) && is_array($arreglo["METADATOS"])
        && isset($arreglo["METADATOS"]["TIPO_EXTRACCION"])
        && ($arreglo["METADATOS"]["TIPO_EXTRACCION"] === "HAIKU_TEXTO_ORDENADO"
            || $arreglo["METADATOS"]["TIPO_EXTRACCION"] === "HAIKU55_TEXTO_ORDENADO"));

    for($i=0; $i<$total_cajas; $i++)
        {
        $numero_caja = isset($cajas[$i]["NUMERO_CAJA"]) ? $cajas[$i]["NUMERO_CAJA"] : null;
        $tipo_caja   = isset($cajas[$i]["TIPO_CAJA"])   ? $cajas[$i]["TIPO_CAJA"]   : null;
        $contenido   = isset($cajas[$i]["CONTENIDO"])   ? $cajas[$i]["CONTENIDO"]   : array();
        $total_lin   = count($contenido);
        // #089 c1: si la caja trae un rango valido ("4-11"), sus lineas nacen
        // con CAMPOE4 = 8 y CAMPOC4 = "4-11", igual que las graba el lector.
        // Sin rango las dos cadenas quedan vacias y el INSERT es el de siempre.
        $columnas_rango = "";
        $valores_rango  = "";
        $rango_caja     = $con_texto_ordenado ? rango_guardado_caja_dsft($cajas[$i]) : null;
        if($rango_caja !== null)
            {
            $columnas_rango = ", CAMPOE4, CAMPOC4";
            $valores_rango  = ", ".(int)$rango_caja["CAJAS"].", '".mysqli_real_escape_string($link, (string)$rango_caja["RANGO"])."'";
            }

        for($j=0; $j<$total_lin; $j++)
            {
            $indice_linea++;
            $L = $contenido[$j];
 
            $producto     = isset($L["PRODUCTO"]) ? mysqli_real_escape_string($link, (string)$L["PRODUCTO"]) : "";
            $variedad     = isset($L["VARIEDAD"]) ? mysqli_real_escape_string($link, (string)$L["VARIEDAD"]) : "";
            $largo        = (isset($L["LARGO"]) && $L["LARGO"] !== null) ? (int)$L["LARGO"] : "NULL";
            $grado        = (isset($L["GRADO"]) && $L["GRADO"] !== null) ? "'".mysqli_real_escape_string($link, (string)$L["GRADO"])."'" : "NULL";
            $tallos_ramo  = (isset($L["TALLOS_POR_RAMO"]) && $L["TALLOS_POR_RAMO"] !== null) ? (int)$L["TALLOS_POR_RAMO"] : "NULL";
            $ramos        = (isset($L["RAMOS"]) && $L["RAMOS"] !== null) ? (int)$L["RAMOS"] : "NULL";
            $tallos_total = (isset($L["TALLOS_TOTAL"]) && $L["TALLOS_TOTAL"] !== null) ? (int)$L["TALLOS_TOTAL"] : "NULL";
            $precio_u     = (isset($L["PRECIO_UNITARIO"]) && $L["PRECIO_UNITARIO"] !== null) ? (float)$L["PRECIO_UNITARIO"] : "NULL";
            $precio_t     = (isset($L["PRECIO_TOTAL"]) && $L["PRECIO_TOTAL"] !== null) ? (float)$L["PRECIO_TOTAL"] : "NULL";
            $alerta       = (isset($L["ALERTA"]) && $L["ALERTA"] !== null) ? "'".mysqli_real_escape_string($link, (string)$L["ALERTA"])."'" : "NULL";
            $valor_tipo   = "NULL";
            if($codigo_tipo > 0)
                {
                $producto   = mysqli_real_escape_string($link, $nombre_tipo);
                $valor_tipo = (string)$codigo_tipo;
                }

            $sql_ins = "INSERT INTO detalle_factura_finca (
                CODIGO, ESTADO, CODIGOFACTURAFINCA, NUMEROCAJA, TIPOCAJA,
                INDICELINEA, PRODUCTO, VARIEDAD, LARGO, GRADO,
                TALLOSPORRAMO, RAMOS, TALLOSTOTAL,
                PRECIOUNITARIO, PRECIOTOTAL, ALERTA, CODIGOTIPOPRODUCTO,
                CODIGOUSUARIOREGISTRA, FECHAREGISTRO".$columnas_rango."
            ) VALUES (
                0, 1, ".$codigo_ff.",
                ".($numero_caja !== null ? (int)$numero_caja : "NULL").",
                ".($tipo_caja !== null ? "'".mysqli_real_escape_string($link, (string)$tipo_caja)."'" : "NULL").",
                ".$indice_linea.",
                '".$producto."', '".$variedad."',
                ".$largo.", ".$grado.",
                ".$tallos_ramo.", ".$ramos.", ".$tallos_total.",
                ".$precio_u.", ".$precio_t.", ".$alerta.", ".$valor_tipo.",
                0, NOW()".$valores_rango."
            )";

            if(!mysqli_query($link, $sql_ins))
                {
                mysqli_rollback($link);
                return "ERROR: No se pudo regenerar la factura (falló la línea ".$indice_linea."); quedó como estaba";
                }
            $lineas_ok++;
            }
        }

    if(!mysqli_commit($link))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo regenerar la factura";
        }
    return "OK|".$lineas_ok;
    }

// Helper interno: siguiente INDICELINEA para una factura.
function _siguiente_indice_linea($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $sql = "SELECT COALESCE(MAX(INDICELINEA),0) AS MAXI FROM detalle_factura_finca WHERE CODIGOFACTURAFINCA = ".(int)$codigo_ff;
    $res = mysqli_query($link, $sql);
    if(!$res)
        return 1;
    $fila = mysqli_fetch_assoc($res);
    if(!$fila)
        return 1;
    return ((int)$fila["MAXI"]) + 1;
    }

// Helper interno: valida el TIPOCAJA contra la lista cerrada y lo retorna
// en mayusculas, o "" si es invalido.
function _valida_tipo_caja($tipo_caja)
    {
    $tipo_caja = strtoupper(trim((string)$tipo_caja));
    if($tipo_caja == "FB" || $tipo_caja == "HB" || $tipo_caja == "QB"
       || $tipo_caja == "OB" || $tipo_caja == "EB")
        return $tipo_caja;
    return "";
    }

// Helper interno: tipo de producto que hereda una linea nueva, para que no
// llegue sin producto al invoice ni al Excel del consolidado (caeria en el
// grupo "OTRO") ni deje la P del listado en rojo.
// - Linea en una caja que ya existe ($numero_caja > 0): si las demas lineas
//   vivas de esa caja tienen un unico CODIGOTIPOPRODUCTO > 0, ese (el tipo se
//   pone por caja con el doble clic en PROD). Las lineas sin tipo no cuentan.
// - Si no (caja nueva, caja sin tipo o con tipos mezclados): el confirmado en
//   la cabecera (factura_finca.CODIGOTIPOPRODUCTO > 0).
// - Si tampoco hay: CODIGO 0 y la linea queda sin tipo, como antes.
// NOMBRE = tipo_producto.NOMBRE del codigo usado, igual que
// confirmar_tipo_producto_dsft.
function _tipo_producto_linea_nueva($codigo_ff, $numero_caja)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff   = (int)$codigo_ff;
    $numero_caja = (int)$numero_caja;
    $tipo        = array("CODIGO" => 0, "NOMBRE" => "");
    if($codigo_ff <= 0)
        return $tipo;

    $codigo_tipo = 0;
    if($numero_caja > 0)
        {
        $sql_caja = "SELECT
            COUNT(DISTINCT CASE WHEN CODIGOTIPOPRODUCTO > 0 THEN CODIGOTIPOPRODUCTO END) AS TIPOSDISTINTOS,
            MAX(CASE WHEN CODIGOTIPOPRODUCTO > 0 THEN CODIGOTIPOPRODUCTO END) AS CODIGOTIPO
            FROM detalle_factura_finca
            WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
              AND NUMEROCAJA = ".$numero_caja."
              AND ESTADO >= 0";
        $resultado_caja = mysqli_query($link, $sql_caja);
        if($resultado_caja && mysqli_num_rows($resultado_caja) > 0)
            {
            $fila_caja = mysqli_fetch_assoc($resultado_caja);
            if((int)$fila_caja["TIPOSDISTINTOS"] == 1)
                $codigo_tipo = (int)$fila_caja["CODIGOTIPO"];
            }
        }

    if($codigo_tipo <= 0)
        {
        $sql_cabecera = "SELECT
            CODIGOTIPOPRODUCTO AS CODIGOTIPOPRODUCTO
            FROM factura_finca
            WHERE CODIGO = ".$codigo_ff;
        $resultado_cabecera = mysqli_query($link, $sql_cabecera);
        if($resultado_cabecera && mysqli_num_rows($resultado_cabecera) > 0)
            {
            $fila_cabecera = mysqli_fetch_assoc($resultado_cabecera);
            $codigo_tipo   = (int)$fila_cabecera["CODIGOTIPOPRODUCTO"];
            }
        }
    if($codigo_tipo <= 0)
        return $tipo;

    $nombre_tipo = "";
    $sql_nombre  = "SELECT
        NOMBRE AS NOMBRE
        FROM tipo_producto
        WHERE CODIGO = ".$codigo_tipo;
    $resultado_nombre = mysqli_query($link, $sql_nombre);
    if($resultado_nombre && mysqli_num_rows($resultado_nombre) > 0)
        {
        $fila_nombre = mysqli_fetch_assoc($resultado_nombre);
        $nombre_tipo = (string)$fila_nombre["NOMBRE"];
        }

    $tipo["CODIGO"] = $codigo_tipo;
    $tipo["NOMBRE"] = $nombre_tipo;
    return $tipo;
    }

// Agrega una linea adicional a una caja existente: misma NUMEROCAJA y
// mismo TIPOCAJA. Usada por el icono "+" en la primera linea de cada caja.
function agregar_linea_a_caja_dsft($codigo_ff, $numero_caja, $tipo_caja)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff   = (int)$codigo_ff;
    $numero_caja = (int)$numero_caja;
    if($codigo_ff <= 0 || $numero_caja <= 0)
        return "Codigos invalidos";

    $tipo_caja = _valida_tipo_caja($tipo_caja);
    if($tipo_caja == "")
        return "Tipo de caja invalido";

    $nuevo_ind     = _siguiente_indice_linea($codigo_ff);
    $tipo_caja_sql = mysqli_real_escape_string($link, $tipo_caja);

    // Hereda el tipo ya confirmado de la caja o de la cabecera. Sin tipo, la
    // linea se inserta como antes, sin PRODUCTO ni CODIGOTIPOPRODUCTO.
    $tipo_heredado = _tipo_producto_linea_nueva($codigo_ff, $numero_caja);
    $columnas_tipo = "";
    $valores_tipo  = "";
    if($tipo_heredado["CODIGO"] > 0)
        {
        $columnas_tipo = ", PRODUCTO, CODIGOTIPOPRODUCTO";
        $valores_tipo  = ", '".mysqli_real_escape_string($link, $tipo_heredado["NOMBRE"])."', ".(int)$tipo_heredado["CODIGO"];
        }

    $sql = "INSERT INTO detalle_factura_finca
        (CODIGOFACTURAFINCA, NUMEROCAJA, TIPOCAJA, INDICELINEA, ESTADO, FECHAREGISTRO".$columnas_tipo.")
        VALUES (".$codigo_ff.", ".$numero_caja.", '".$tipo_caja_sql."', ".$nuevo_ind.", 1, NOW()".$valores_tipo.")";
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }

// Agrega una caja nueva al detalle: NUMEROCAJA = max+1 y TIPOCAJA elegido
// por la usuaria (FB/HB/QB/OB). En una transaccion borra antes cualquier
// anotacion vieja de ese numero en caja_factura_finca (#073): una caja borrada
// a mano o por una regeneracion vieja podia dejar su entrega o su guia, y la
// caja nueva la heredaba.
function agregar_caja_detalle_dsft($codigo_ff, $tipo_caja)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff = (int)$codigo_ff;
    if($codigo_ff <= 0)
        return "Factura invalida";

    $tipo_caja = _valida_tipo_caja($tipo_caja);
    if($tipo_caja == "")
        return "Tipo de caja invalido";

    if(!mysqli_begin_transaction($link))
        return "ERROR: No se pudo agregar la caja";

    // Siguiente NUMEROCAJA (FOR UPDATE: dos altas a la vez no toman el mismo).
    $sql_max_caja = "SELECT COALESCE(MAX(NUMEROCAJA),0) AS MAXI FROM detalle_factura_finca WHERE CODIGOFACTURAFINCA = ".$codigo_ff." FOR UPDATE";
    $res_max_caja = mysqli_query($link, $sql_max_caja);
    if(!$res_max_caja)
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo agregar la caja";
        }
    $max_caja = 0;
    $fila_mc  = mysqli_fetch_assoc($res_max_caja);
    if($fila_mc)
        $max_caja = max(0, (int)$fila_mc["MAXI"]);
    $nuevo_caja = $max_caja + 1;
    $nuevo_ind  = _siguiente_indice_linea($codigo_ff);

    $sql_anotacion = "DELETE FROM caja_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND NUMEROCAJA = ".$nuevo_caja;
    if(!mysqli_query($link, $sql_anotacion))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo agregar la caja";
        }

    $tipo_caja_sql = mysqli_real_escape_string($link, $tipo_caja);

    // Caja nueva: hereda el tipo confirmado en la cabecera. Sin tipo, la linea
    // se inserta como antes, sin PRODUCTO ni CODIGOTIPOPRODUCTO.
    $tipo_heredado = _tipo_producto_linea_nueva($codigo_ff, 0);
    $columnas_tipo = "";
    $valores_tipo  = "";
    if($tipo_heredado["CODIGO"] > 0)
        {
        $columnas_tipo = ", PRODUCTO, CODIGOTIPOPRODUCTO";
        $valores_tipo  = ", '".mysqli_real_escape_string($link, $tipo_heredado["NOMBRE"])."', ".(int)$tipo_heredado["CODIGO"];
        }

    $sql = "INSERT INTO detalle_factura_finca
        (CODIGOFACTURAFINCA, NUMEROCAJA, TIPOCAJA, INDICELINEA, ESTADO, FECHAREGISTRO".$columnas_tipo.")
        VALUES (".$codigo_ff.", ".$nuevo_caja.", '".$tipo_caja_sql."', ".$nuevo_ind.", 1, NOW()".$valores_tipo.")";
    if(!mysqli_query($link, $sql))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo agregar la caja";
        }
    if(!mysqli_commit($link))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo agregar la caja";
        }
    return "OK";
    }

// Asigna la FINCA (proveedor codigo_tipo_proveedor=1) a una factura_finca.
// Usado por el select + boton "Confirmar" del header de cada tarjeta de
// factura en detalle_consolidado_dsft.
// $codigo_usuario (opcional, #087): quien la confirma, cuando lo sabe el
// servidor (el "Confirmar todo" pasa el de la sesion); el boton de siempre no
// lo manda y queda en 0, como antes.
function confirmar_finca_factura_dsft($codigo_ff, $codigo_finca, $codigo_usuario = 0)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff      = (int)$codigo_ff;
    $codigo_finca   = (int)$codigo_finca;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_ff <= 0 || $codigo_finca <= 0)
        return "Parametros invalidos";

    // #083: lo transmitido al balance no se cambia.
    $bloqueo = bloqueo_balance_dsft("FACTURAFINCA", $codigo_ff);
    if($bloqueo != "")
        return $bloqueo;

    $sql = "UPDATE factura_finca
        SET CODIGOFINCA = ".$codigo_finca.",
            FECHAMODIFICACION = NOW(),
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario."
        WHERE CODIGO = ".$codigo_ff;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }

// Texto del SI / NO antes de confirmar (o cambiar) el tipo de producto de una
// factura (#073). Lo arma el servidor porque dice cuantas lineas vivas cambian
// de tipo y cuantas de ellas tenian otro tipo puesto por caja (doble clic en
// PROD), que se pierde. Valida que el tipo exista. Devuelve HTML o
// "ERROR: ...".
function render_confirma_tipo_producto_dsft($codigo_ff, $codigo_tipo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff   = (int)$codigo_ff;
    $codigo_tipo = (int)$codigo_tipo;
    if($codigo_ff <= 0)
        return "ERROR: Factura inválida";
    if($codigo_tipo <= 0)
        return "ERROR: Seleccione un tipo de producto";

    $sql_tipo = "SELECT
        NOMBRE AS NOMBRE
        FROM tipo_producto
        WHERE CODIGO = ".$codigo_tipo;
    $resultado_tipo = mysqli_query($link, $sql_tipo);
    if(!$resultado_tipo)
        return "ERROR: No se pudo leer el tipo de producto";
    if(mysqli_num_rows($resultado_tipo) == 0)
        return "ERROR: Tipo no encontrado";
    $fila_tipo   = mysqli_fetch_assoc($resultado_tipo);
    $nombre_tipo = htmlspecialchars(strtoupper(trim((string)$fila_tipo["NOMBRE"])), ENT_QUOTES, "UTF-8");

    $sql = "SELECT
        COUNT(*) AS LINEAS,
        SUM(CASE WHEN COALESCE(CODIGOTIPOPRODUCTO, 0) <> ".$codigo_tipo." THEN 1 ELSE 0 END) AS CAMBIAN,
        SUM(CASE WHEN COALESCE(CODIGOTIPOPRODUCTO, 0) > 0 AND CODIGOTIPOPRODUCTO <> ".$codigo_tipo." THEN 1 ELSE 0 END) AS OTROTIPO
        FROM detalle_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND ESTADO >= 0";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return "ERROR: No se pudieron contar las líneas de la factura";
    $fila      = mysqli_fetch_assoc($resultado);
    $lineas    = (int)$fila["LINEAS"];
    $cambian   = (int)$fila["CAMBIAN"];
    $otro_tipo = (int)$fila["OTROTIPO"];

    $html = '<p>¿Confirmar el tipo de producto <strong>'.$nombre_tipo.'</strong> en esta factura?</p>';
    if($lineas == 0)
        $html .= '<p>La factura no tiene líneas.</p>';
    else if($cambian == 0)
        $html .= '<p>'.(($lineas == 1) ? 'Su línea ya tiene' : 'Sus <strong>'.$lineas.'</strong> líneas ya tienen').' ese tipo.</p>';
    else
        $html .= '<p>Cambia el tipo de <strong>'.$cambian.'</strong> de '.(($lineas == 1) ? '1 línea' : $lineas.' líneas').'.</p>';
    if($otro_tipo > 0)
        $html .= '<p style="color:#88010e;"><strong>'.$otro_tipo.'</strong> '.(($otro_tipo == 1) ? 'línea tiene otro tipo puesto por caja y lo pierde' : 'líneas tienen otro tipo puesto por caja y lo pierden').'.</p>';
    return $html;
    }

// Asigna el TIPO DE PRODUCTO a una factura_finca. Usado por el select + boton
// "Confirmar/Cambiar" de tipo del header de cada tarjeta en detalle_consolidado_dsft,
// despues del SI / NO de render_confirma_tipo_producto_dsft. Valida que el tipo
// exista y escribe la cabecera y las lineas vivas en una transaccion (#073):
// antes, si fallaba el segundo UPDATE, la cabecera quedaba confirmada con las
// lineas sin cambiar. Los errores no llevan el texto de MySQL.
// $codigo_usuario (opcional, #087): como en confirmar_finca_factura_dsft.
function confirmar_tipo_producto_dsft($codigo_ff, $codigo_tipo, $codigo_usuario = 0)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff      = (int)$codigo_ff;
    $codigo_tipo    = (int)$codigo_tipo;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_ff <= 0 || $codigo_tipo <= 0)
        return "ERROR: Parámetros inválidos";

    // Nombre del tipo, para escribirlo tambien en el detalle.
    $sql_nombre = "SELECT NOMBRE AS NOMBRE FROM tipo_producto WHERE CODIGO = ".$codigo_tipo;
    $res_nombre = mysqli_query($link, $sql_nombre);
    if(!$res_nombre)
        return "ERROR: No se pudo confirmar el tipo de producto";
    if(mysqli_num_rows($res_nombre) == 0)
        return "ERROR: Tipo no encontrado";
    $fila_nombre = mysqli_fetch_assoc($res_nombre);
    $nombre_tipo = mysqli_real_escape_string($link, (string)$fila_nombre["NOMBRE"]);

    $sql_existe = "SELECT CODIGO AS CODIGO FROM factura_finca WHERE CODIGO = ".$codigo_ff;
    $res_existe = mysqli_query($link, $sql_existe);
    if(!$res_existe)
        return "ERROR: No se pudo confirmar el tipo de producto";
    if(mysqli_num_rows($res_existe) == 0)
        return "ERROR: Factura no encontrada";

    if(!mysqli_begin_transaction($link))
        return "ERROR: No se pudo confirmar el tipo de producto";

    // Cabecera.
    $sql1 = "UPDATE factura_finca
        SET CODIGOTIPOPRODUCTO = ".$codigo_tipo.",
            FECHAMODIFICACION = NOW(),
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario."
        WHERE CODIGO = ".$codigo_ff;
    if(!mysqli_query($link, $sql1))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo confirmar el tipo de producto";
        }

    // TODAS las lineas vivas del detalle de esa factura (las que cuenta el SI / NO).
    $sql2 = "UPDATE detalle_factura_finca
        SET PRODUCTO = '".$nombre_tipo."',
            CODIGOTIPOPRODUCTO = ".$codigo_tipo.",
            FECHAMODIFICACION = NOW()
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND ESTADO >= 0";
    if(!mysqli_query($link, $sql2))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo confirmar el tipo de producto";
        }

    if(!mysqli_commit($link))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo confirmar el tipo de producto";
        }
    return "OK";
    }

// ----------------------------------------------------------------------------
// AUTO-MATCH DE FINCA Y DE TIPO (sugerencias de la cabecera de cada factura).
// Solo pre-seleccionan: la factura queda sin confirmar hasta que se pulse
// "Confirmar". Las usan detalle_consolidado_dsft y las funciones de quitar,
// que devuelven la sugerencia para que la cabecera vuelva a mostrarla.
// ----------------------------------------------------------------------------

// Finca sugerida para la cabecera de una factura (#075), con las relaciones de
// la consola "Nombres de fincas". Gana la primera regla que da UNA sola finca
// del sistema (codigo_tipo_proveedor = 1); si una regla da varias, o ninguna,
// se pasa a la siguiente:
//   1. Nombre relacionado: el nombre leido tiene una relacion activa en
//      finca_nombre_leido con su misma clave (clave_texto_finca_dsft, igual que
//      la consola).
//   2. RUC de un nombre relacionado: el RUC de la factura es el RUC del nombre
//      (regla de la mitad, ruc_en_la_mitad_dsft) de nombres ya relacionados, y
//      todos apuntan a la misma finca.
//   3. RUC del catalogo: una sola finca tiene ese RUC.
//   4. Nombre exacto: el nombre o el nombre comercial de una sola finca es el
//      nombre leido (normalizar_nombre_finca_dsft en los dos lados).
// Los RUC, los leidos y los del catalogo, pasan por ruc_normalizado_dsft. En
// $motivo deja el texto del title del selector: "Sugerida por ..." si hay
// finca. Si no la hay (devuelve 0) y alguna regla dio varias fincas, "Sin
// sugerencia: ..." con las fincas de la primera de esas reglas
// (motivo_empate_fincas_dsft); si ninguna dio varias, vacio. Solo
// pre-selecciona: no graba nada. Los datos se leen una vez por pedido
// (datos_finca_sugerida_dsft y rucs_nombres_relacionados_dsft).
function finca_sugerida_dsft($texto_finca, $ruc, &$motivo)
    {
    $motivo = "";
    $nombre = normalizar_nombre_finca_dsft($texto_finca);
    $ruc    = ruc_normalizado_dsft($ruc);
    if($nombre == "" && $ruc == "")
        return 0;
    $datos = datos_finca_sugerida_dsft();
    if($datos === false)
        return 0;

    // 1. Nombre relacionado (una clave tiene una sola relacion: nunca da
    // varias fincas).
    $clave = clave_texto_finca_dsft($nombre);
    if($clave != "" && isset($datos["RELACIONES"][$clave]))
        {
        $motivo = "Sugerida por nombre relacionado";
        return $datos["RELACIONES"][$clave];
        }

    // Motivo de la primera regla que da varias fincas, por si ninguna sugiere.
    $empate = "";
    if($ruc != "")
        {
        // 2. RUC de un nombre relacionado.
        $rucs_relacionados = rucs_nombres_relacionados_dsft();
        $codigo = finca_unica_dsft($rucs_relacionados, $ruc);
        if($codigo > 0)
            {
            $motivo = "Sugerida por RUC de un nombre relacionado";
            return $codigo;
            }
        $empate = motivo_empate_fincas_dsft("RUC", $rucs_relacionados, $ruc, $datos["NOMBRES"]);
        // 3. RUC del catalogo.
        $codigo = finca_unica_dsft($datos["RUCCATALOGO"], $ruc);
        if($codigo > 0)
            {
            $motivo = "Sugerida por RUC del catálogo";
            return $codigo;
            }
        if($empate == "")
            $empate = motivo_empate_fincas_dsft("RUC", $datos["RUCCATALOGO"], $ruc, $datos["NOMBRES"]);
        }

    // 4. Nombre exacto.
    $codigo = ($nombre != "") ? finca_unica_dsft($datos["NOMBREEXACTO"], $nombre) : 0;
    if($codigo > 0)
        {
        $motivo = "Sugerida por nombre exacto";
        return $codigo;
        }
    if($empate == "" && $nombre != "")
        $empate = motivo_empate_fincas_dsft("nombre", $datos["NOMBREEXACTO"], $nombre, $datos["NOMBRES"]);
    $motivo = $empate;
    return 0;
    }

// Motivo del title cuando una regla de finca_sugerida_dsft da varias fincas
// ($mapa[$clave] con mas de una), con el nombre y el codigo de cada una, por
// nombre y, a igual nombre, por codigo:
//   "Sin sugerencia: el nombre coincide con N fincas del catálogo (A (12), B (45))"
//   "Sin sugerencia: el RUC coincide con N fincas (A (12), B (45))"
// "" si la regla da una finca o ninguna.
//   $que:     "nombre" (regla 4) o "RUC" (reglas 2 y 3).
//   $nombres: codigo => nombre de la finca (datos_finca_sugerida_dsft).
function motivo_empate_fincas_dsft($que, $mapa, $clave, $nombres)
    {
    if(!is_array($mapa) || !isset($mapa[$clave]) || count($mapa[$clave]) < 2)
        return "";
    $codigos        = array_values($mapa[$clave]);
    $total          = count($codigos);
    $nombres_empate = array();
    for($i=1; $i<=$total; $i++)
        $nombres_empate[] = $nombres[$codigos[$i-1]];
    array_multisort($nombres_empate, SORT_STRING, $codigos, SORT_NUMERIC);
    $lista = array();
    for($i=1; $i<=$total; $i++)
        $lista[] = $nombres_empate[$i-1]." (".$codigos[$i-1].")";
    if($que == "nombre")
        $texto = "el nombre coincide con ".$total." fincas del catálogo";
    else
        $texto = "el RUC coincide con ".$total." fincas";
    return "Sin sugerencia: ".$texto." (".implode(", ", $lista).")";
    }

// Codigo de la finca si $mapa[$clave] ({codigo => codigo}) tiene una sola; si
// no tiene ninguna, tiene varias o $mapa no es un arreglo, 0.
function finca_unica_dsft($mapa, $clave)
    {
    if(!is_array($mapa) || !isset($mapa[$clave]) || count($mapa[$clave]) != 1)
        return 0;
    $codigos = array_values($mapa[$clave]);
    return (int)$codigos[0];
    }

// Datos de las reglas 1, 3 y 4 de finca_sugerida_dsft, leidos una sola vez por
// pedido (static): el detalle de un consolidado de 30 facturas hace estas dos
// consultas una vez, no 30. Solo fincas del sistema:
//   RELACIONES:   clave del nombre => finca (relaciones_nombres_finca_dsft),
//                 solo las que apuntan a una finca que existe.
//   RUCCATALOGO:  RUC => {codigo => codigo} de las fincas con ese RUC.
//   NOMBREEXACTO: nombre normalizado => {codigo => codigo}, por nombre o por
//                 nombre comercial.
//   NOMBRES:      codigo => nombre de la finca, para el motivo "Sin
//                 sugerencia: ..." (motivo_empate_fincas_dsft).
// false si falla una consulta.
function datos_finca_sugerida_dsft()
    {
    static $datos = null;
    if($datos !== null)
        return $datos;

    $fincas     = fincas_sistema_dsft();
    $relaciones = relaciones_nombres_finca_dsft();
    if($fincas === false || $relaciones === false)
        {
        $datos = false;
        return $datos;
        }

    $datos = array("RELACIONES" => array(), "RUCCATALOGO" => array(), "NOMBREEXACTO" => array(), "NOMBRES" => array());
    $claves       = array_keys($relaciones);
    $total_claves = count($claves);
    for($i=1; $i<=$total_claves; $i++)
        {
        $codigo = $relaciones[$claves[$i-1]];
        if(isset($fincas[$codigo]))
            $datos["RELACIONES"][$claves[$i-1]] = $codigo;
        }

    $codigos      = array_keys($fincas);
    $total_fincas = count($codigos);
    for($i=1; $i<=$total_fincas; $i++)
        {
        $finca  = $fincas[$codigos[$i-1]];
        $codigo = (int)$finca["CODIGO"];
        $datos["NOMBRES"][$codigo] = $finca["NOMBRE"];
        if($finca["RUC"] != "")
            $datos["RUCCATALOGO"][$finca["RUC"]][$codigo] = $codigo;
        $nombre = normalizar_nombre_finca_dsft($finca["NOMBRE"]);
        if($nombre != "")
            $datos["NOMBREEXACTO"][$nombre][$codigo] = $codigo;
        $comercial = normalizar_nombre_finca_dsft($finca["COMERCIAL"]);
        if($comercial != "")
            $datos["NOMBREEXACTO"][$comercial][$codigo] = $codigo;
        }
    return $datos;
    }

// Regla 2 de finca_sugerida_dsft: RUC del nombre (el que muestra la consola:
// nombres_leidos_fincas_dsft, con la regla de la mitad) => {codigo => codigo}
// de las fincas de los nombres ya relacionados que tienen ese RUC. Lee todas
// las facturas, asi que se arma recien cuando una factura llega a esta regla,
// y una sola vez por pedido (static). false si falla una consulta.
function rucs_nombres_relacionados_dsft()
    {
    static $rucs = null;
    if($rucs !== null)
        return $rucs;

    $datos   = datos_finca_sugerida_dsft();
    $nombres = nombres_leidos_fincas_dsft();
    if($datos === false || $nombres === false)
        {
        $rucs = false;
        return $rucs;
        }

    $rucs          = array();
    $textos        = array_keys($nombres);
    $total_nombres = count($textos);
    for($i=1; $i<=$total_nombres; $i++)
        {
        $texto = (string)$textos[$i-1];
        $ruc   = $nombres[$texto]["RUC"];
        $clave = clave_texto_finca_dsft($texto);
        if($ruc == "" || !isset($datos["RELACIONES"][$clave]))
            continue;
        $codigo = $datos["RELACIONES"][$clave];
        $rucs[$ruc][$codigo] = $codigo;
        }
    return $rucs;
    }

// Tipo de producto sugerido para una factura: el del producto mas frecuente de
// su detalle, por NOMBRE o NOMBREINGLES, exacto o por prefijo (LIKE 'X%', para
// que GYPSO encuentre GYPSOPHILA y CARNATION encuentre CLAVEL por el nombre en
// ingles). Sin coincidencia: ROSA (CODIGO = 1), igual que siempre.
// $por_defecto (opcional, #087) queda en true cuando devuelve ese 1 de
// respaldo (no hay lineas con producto, o no se reconoce) y en false cuando
// el tipo sale del producto de las lineas: el "Confirmar todo" solo confirma
// lo que de verdad se reconocio.
function tipo_sugerido_factura_dsft($codigo_ff, &$por_defecto = null)
    {
    global $link;
    $por_defecto = true;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff = (int)$codigo_ff;
    if($codigo_ff <= 0)
        return 1;

    $sql_dominante = "SELECT PRODUCTO AS PRODUCTO,
        COUNT(*) AS TOTAL
        FROM detalle_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND PRODUCTO IS NOT NULL AND PRODUCTO != ''
        GROUP BY PRODUCTO
        ORDER BY TOTAL DESC
        LIMIT 1";
    $resultado_dominante = mysqli_query($link, $sql_dominante);
    if(!$resultado_dominante || mysqli_num_rows($resultado_dominante) == 0)
        return 1;
    $fila_dominante = mysqli_fetch_assoc($resultado_dominante);
    $producto = mysqli_real_escape_string($link, strtoupper(trim((string)$fila_dominante["PRODUCTO"])));

    $sql_tipo = "SELECT CODIGO AS CODIGO
        FROM tipo_producto
        WHERE ESTADO = 1
          AND (UPPER(TRIM(NOMBRE)) = '".$producto."'
               OR UPPER(TRIM(NOMBREINGLES)) = '".$producto."'
               OR UPPER(TRIM(NOMBRE)) LIKE '".$producto."%'
               OR UPPER(TRIM(NOMBREINGLES)) LIKE '".$producto."%')
        LIMIT 1";
    $resultado_tipo = mysqli_query($link, $sql_tipo);
    if(!$resultado_tipo || mysqli_num_rows($resultado_tipo) == 0)
        return 1;
    $fila_tipo   = mysqli_fetch_assoc($resultado_tipo);
    $por_defecto = false;
    return (int)$fila_tipo["CODIGO"];
    }

// ----------------------------------------------------------------------------
// QUITAR LA FINCA O EL TIPO DE PRODUCTO CONFIRMADOS de una factura (basurero
// junto a los botones Confirmar/Cambiar de la cabecera de cada tarjeta).
// ----------------------------------------------------------------------------

// Basurero de la cabecera. Activo solo si hay algo confirmado; si no, gris y
// sin accion. La consola lo vuelve a pintar igual (pintar_quitar_confirmado)
// despues de confirmar o de quitar, sin recargar la tarjeta.
//   $que: "finca" o "tipo". $bloqueada (#083, #084): factura transmitida al
//   balance; la consola la pasa solo para la finca (el tipo se puede cambiar).
function render_quitar_confirmado_dsft($que, $codigo_ff, $activo, $bloqueada = false)
    {
    $codigo_ff = (int)$codigo_ff;
    if($que == "finca")
        {
        $funcion_js      = "quitar_finca_factura";
        $titulo_activo   = "Quitar finca confirmada";
        $titulo_inactivo = "No hay finca confirmada";
        }
    else
        {
        $que             = "tipo";
        $funcion_js      = "quitar_tipo_producto";
        $titulo_activo   = "Quitar tipo de producto";
        $titulo_inactivo = "No hay tipo de producto confirmado";
        }
    $id = 'id_quitar_'.$que.'_'.$codigo_ff;
    // Factura transmitida al balance: apagado, con el aviso.
    if($bloqueada)
        return '<a id="'.$id.'" style="cursor:default; color:#bdbdbd; font-size:13px; margin-left:2px;" title="'.htmlspecialchars(aviso_transmitido_balance_dsft(), ENT_QUOTES, "UTF-8").'"><i class="icon-remove"></i></a>';
    if($activo)
        return '<a id="'.$id.'" onclick="'.$funcion_js.'('.$codigo_ff.');" style="cursor:pointer; color:#c62828; font-size:13px; margin-left:2px;" title="'.$titulo_activo.'"><i class="icon-remove"></i></a>';
    return '<a id="'.$id.'" style="cursor:default; color:#bdbdbd; font-size:13px; margin-left:2px;" title="'.$titulo_inactivo.'"><i class="icon-remove"></i></a>';
    }

// Quita la finca confirmada de una factura: CODIGOFINCA vuelve a NULL y la
// factura queda como recien leida. Graba el usuario y la fecha de la
// modificacion. Devuelve "OK|<finca sugerida>|<motivo>" (la del auto-match,
// finca_sugerida_dsft; si no hay, 0 con el motivo "Sin sugerencia: ..." o sin
// motivo) para que la cabecera vuelva a pre-seleccionarla con el boton rojo
// Confirmar y su title.
function quitar_finca_factura_dsft($codigo_ff, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff      = (int)$codigo_ff;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_ff <= 0)
        return "ERROR: Factura inválida";

    // #083: lo transmitido al balance no se cambia.
    $bloqueo = bloqueo_balance_dsft("FACTURAFINCA", $codigo_ff);
    if($bloqueo != "")
        return $bloqueo;

    // Los mensajes de error no llevan el texto de MySQL.
    $sql_factura = "SELECT FINCA AS FINCA,
        RUCFINCA AS RUCFINCA
        FROM factura_finca
        WHERE CODIGO = ".$codigo_ff;
    $resultado_factura = mysqli_query($link, $sql_factura);
    if(!$resultado_factura)
        return "ERROR: No se pudo quitar la finca";
    if(mysqli_num_rows($resultado_factura) == 0)
        return "ERROR: La factura no existe";
    $fila_factura = mysqli_fetch_assoc($resultado_factura);

    $sql = "UPDATE factura_finca
        SET CODIGOFINCA = NULL,
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            FECHAMODIFICACION = NOW()
        WHERE CODIGO = ".$codigo_ff;
    if(!mysqli_query($link, $sql))
        return "ERROR: No se pudo quitar la finca";
    $motivo   = "";
    $sugerida = finca_sugerida_dsft($fila_factura["FINCA"], $fila_factura["RUCFINCA"], $motivo);
    return "OK|".$sugerida."|".$motivo;
    }

// Texto del SI / NO antes de quitar el tipo de producto. Lo arma el servidor
// porque dice cuantas lineas vivas pierden su tipo.
function render_confirma_quitar_tipo_dsft($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff = (int)$codigo_ff;
    $lineas    = 0;
    $sql = "SELECT COUNT(*) AS LINEAS
        FROM detalle_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND ESTADO >= 0";
    $resultado = mysqli_query($link, $sql);
    if($resultado && mysqli_num_rows($resultado) > 0)
        {
        $fila   = mysqli_fetch_assoc($resultado);
        $lineas = (int)$fila["LINEAS"];
        }

    if($lineas == 0)
        $de_lineas = "";
    else if($lineas == 1)
        $de_lineas = " y de su línea";
    else
        $de_lineas = " y de sus <strong>".$lineas."</strong> líneas";
    return '<p>¿Quitar el tipo de producto de esta factura'.$de_lineas.'?</p>'
        .'<p>También se pierden los cambios hechos por caja.</p>';
    }

// Quita el tipo de producto de una factura y de todas sus lineas vivas, en una
// transaccion: CODIGOTIPOPRODUCTO vuelve a NULL en la cabecera y en las lineas.
// El texto PRODUCTO de cada linea queda como esta. Tambien se pierden los
// cambios hechos por caja (doble clic en PROD), porque viven en las lineas.
// Graba el usuario y la fecha de la modificacion. Devuelve "OK|<tipo sugerido>"
// para que la cabecera vuelva a pre-seleccionarlo con el boton rojo Confirmar.
function quitar_tipo_producto_factura_dsft($codigo_ff, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff      = (int)$codigo_ff;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_ff <= 0)
        return "ERROR: Factura inválida";

    // Los mensajes de error no llevan el texto de MySQL.
    $sql_existe = "SELECT CODIGO AS CODIGO
        FROM factura_finca
        WHERE CODIGO = ".$codigo_ff;
    $resultado_existe = mysqli_query($link, $sql_existe);
    if(!$resultado_existe)
        return "ERROR: No se pudo quitar el tipo de producto";
    if(mysqli_num_rows($resultado_existe) == 0)
        return "ERROR: La factura no existe";

    if(!mysqli_begin_transaction($link))
        return "ERROR: No se pudo iniciar la transacción";

    $sql_cabecera = "UPDATE factura_finca
        SET CODIGOTIPOPRODUCTO = NULL,
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            FECHAMODIFICACION = NOW()
        WHERE CODIGO = ".$codigo_ff;
    if(!mysqli_query($link, $sql_cabecera))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo quitar el tipo de producto";
        }

    $sql_lineas = "UPDATE detalle_factura_finca
        SET CODIGOTIPOPRODUCTO = NULL,
            FECHAMODIFICACION = NOW()
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND ESTADO >= 0";
    if(!mysqli_query($link, $sql_lineas))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo quitar el tipo de producto";
        }

    if(!mysqli_commit($link))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo quitar el tipo de producto";
        }
    return "OK|".tipo_sugerido_factura_dsft($codigo_ff);
    }

// Cambia el PRODUCTO (y CODIGOTIPOPRODUCTO) de TODAS las lineas de una caja. Usado
// por el doble-click en la celda PROD del grid (select inline de tipo_producto).
// Una linea sin numero de caja (#073) no es una caja: con $numero_caja = 0 se
// cambia SOLO esa linea ($codigo_linea), que tiene que ser de la factura y
// seguir sin numero. Antes el NULL no coincidia con NUMEROCAJA = 0 y no
// cambiaba nada.
function cambiar_producto_caja_dsft($codigo_ff, $numero_caja, $codigo_tipo, $codigo_linea = 0)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff    = (int)$codigo_ff;
    $numero_caja  = (int)$numero_caja;
    $codigo_tipo  = (int)$codigo_tipo;
    $codigo_linea = (int)$codigo_linea;
    if($codigo_ff <= 0 || $codigo_tipo <= 0)
        return "ERROR: Parámetros inválidos";
    if($numero_caja <= 0 && $codigo_linea <= 0)
        return "ERROR: Línea inválida";

    // Nombre del tipo.
    $sql_n = "SELECT NOMBRE AS NOMBRE FROM tipo_producto WHERE CODIGO = ".$codigo_tipo;
    $res_n = mysqli_query($link, $sql_n);
    if(!$res_n)
        return "ERROR: No se pudo cambiar el producto";
    if(mysqli_num_rows($res_n) == 0)
        return "ERROR: Tipo no encontrado";
    $fila_n = mysqli_fetch_assoc($res_n);
    $nombre = mysqli_real_escape_string($link, (string)$fila_n["NOMBRE"]);

    if($numero_caja > 0)
        {
        // Todas las lineas de esa caja.
        $filtro = "CODIGOFACTURAFINCA = ".$codigo_ff."
          AND NUMEROCAJA = ".$numero_caja;
        }
    else
        {
        // Solo la linea sin numero de caja.
        $filtro = "CODIGO = ".$codigo_linea."
          AND CODIGOFACTURAFINCA = ".$codigo_ff."
          AND (NUMEROCAJA IS NULL OR NUMEROCAJA <= 0)";
        }
    $sql = "UPDATE detalle_factura_finca
        SET PRODUCTO = '".$nombre."',
            CODIGOTIPOPRODUCTO = ".$codigo_tipo.",
            FECHAMODIFICACION = NOW()
        WHERE ".$filtro;
    if(!mysqli_query($link, $sql))
        return "ERROR: No se pudo cambiar el producto";
    if($numero_caja <= 0 && mysqli_affected_rows($link) == 0)
        {
        // 0 filas: la linea no existe, es de otra factura, ya tiene numero de
        // caja o ya tenia ese mismo tipo. Solo el ultimo caso es correcto.
        $sql_verifica = "SELECT CODIGO AS CODIGO
            FROM detalle_factura_finca
            WHERE ".$filtro."
              AND CODIGOTIPOPRODUCTO = ".$codigo_tipo;
        $res_verifica = mysqli_query($link, $sql_verifica);
        if(!$res_verifica || mysqli_num_rows($res_verifica) == 0)
            return "ERROR: La línea ya no está sin número de caja; recargue la factura";
        }
    return "OK";
    }

// ----------------------------------------------------------------------------
// NUMERAR UNA LINEA SIN NUMERO DE CAJA (#073)
//
// Doble clic en el "S/N" del grid: la linea pasa a una caja que ya existe en
// la misma factura (y toma su TIPOCAJA) o a una caja nueva (MAX + 1, con el
// tipo elegido). Solo para lineas sin numero (NUMEROCAJA vacio o 0).
// ----------------------------------------------------------------------------

// Contenido del dialogo: datos de la linea, select de cajas de la factura (mas
// "Caja nueva") y select de tipo para la caja nueva. Devuelve HTML o
// "ERROR: ...".
function render_numerar_linea_dsft($codigo_linea)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_linea = (int)$codigo_linea;
    if($codigo_linea <= 0)
        return "ERROR: Línea inválida";

    $sql_linea = "SELECT
        CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
        NUMEROCAJA AS NUMEROCAJA,
        TIPOCAJA AS TIPOCAJA,
        VARIEDAD AS VARIEDAD,
        LARGO AS LARGO,
        TALLOSTOTAL AS TALLOSTOTAL
        FROM detalle_factura_finca
        WHERE CODIGO = ".$codigo_linea."
          AND ESTADO >= 0";
    $resultado_linea = mysqli_query($link, $sql_linea);
    if(!$resultado_linea)
        return "ERROR: No se pudo leer la línea";
    if(mysqli_num_rows($resultado_linea) == 0)
        return "ERROR: La línea no existe";
    $linea = mysqli_fetch_assoc($resultado_linea);
    if((int)$linea["NUMEROCAJA"] > 0)
        return "ERROR: La línea ya tiene número de caja; recargue la factura";
    $codigo_ff = (int)$linea["CODIGOFACTURAFINCA"];

    // Cajas con numero de la factura, con su tipo (el de su primera linea).
    $sql_cajas = "SELECT
        NUMEROCAJA AS NUMEROCAJA,
        SUBSTRING_INDEX(GROUP_CONCAT(TIPOCAJA ORDER BY INDICELINEA SEPARATOR ','), ',', 1) AS TIPOCAJA,
        COUNT(*) AS LINEAS
        FROM detalle_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND ESTADO >= 0
          AND NUMEROCAJA > 0
        GROUP BY NUMEROCAJA
        ORDER BY NUMEROCAJA";
    $resultado_cajas = mysqli_query($link, $sql_cajas);
    if(!$resultado_cajas)
        return "ERROR: No se pudieron leer las cajas de la factura";

    $sql_nueva = "SELECT
        COALESCE(MAX(NUMEROCAJA), 0) + 1 AS NUEVA
        FROM detalle_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff;
    $resultado_nueva = mysqli_query($link, $sql_nueva);
    $caja_nueva      = 1;
    if($resultado_nueva && mysqli_num_rows($resultado_nueva) > 0)
        {
        $fila_nueva = mysqli_fetch_assoc($resultado_nueva);
        $caja_nueva = max(1, (int)$fila_nueva["NUEVA"]);
        }

    $detalle = array();
    if(trim((string)$linea["VARIEDAD"]) != "")
        $detalle[] = '<strong>'.htmlspecialchars(strtoupper((string)$linea["VARIEDAD"]), ENT_QUOTES, "UTF-8").'</strong>';
    if((int)$linea["LARGO"] > 0)
        $detalle[] = (int)$linea["LARGO"].' cm';
    if($linea["TALLOSTOTAL"] !== null)
        $detalle[] = (int)$linea["TALLOSTOTAL"].' tallos';

    $html  = '<p style="font-size:12px;">Línea: '.((count($detalle) > 0) ? implode(' &middot; ', $detalle) : 'sin datos').'</p>';
    $html .= '<table style="width:100%; font-size:12px;">';
    $html .= '<tr><td style="text-align:right; padding-right:5px; width:35%;">CAJA:</td><td>';
    $html .= '<select id="id_numerar_caja" style="width:95%; font-size:12px;" onchange="numerar_linea_cambio_caja();">';
    $html .= '<option value="">-- SELECCIONE --</option>';
    $numero_cajas = mysqli_num_rows($resultado_cajas);
    for($i=1; $i<=$numero_cajas; $i++)
        {
        $caja        = mysqli_fetch_assoc($resultado_cajas);
        $tipo        = strtoupper(trim((string)$caja["TIPOCAJA"]));
        $lineas_caja = (int)$caja["LINEAS"];
        $texto       = 'Caja '.(int)$caja["NUMEROCAJA"].(($tipo != "") ? ' ('.$tipo.')' : '')
                     .' - '.(($lineas_caja == 1) ? '1 línea' : $lineas_caja.' líneas');
        $html .= '<option value="'.(int)$caja["NUMEROCAJA"].'">'.htmlspecialchars($texto, ENT_QUOTES, "UTF-8").'</option>';
        }
    $html .= '<option value="0">Caja nueva ('.$caja_nueva.')</option>';
    $html .= '</select></td></tr>';
    // El tipo solo se elige para la caja nueva: una caja existente conserva el suyo.
    $tipo_linea = _valida_tipo_caja($linea["TIPOCAJA"]);
    $tipos      = array(1 => "FB", "HB", "QB", "OB", "EB");
    $html .= '<tr id="id_numerar_fila_tipo" style="display:none;"><td style="text-align:right; padding-right:5px;">TIPO DE CAJA:</td><td>';
    $html .= '<select id="id_numerar_tipo" style="width:95%; font-size:12px;">';
    $html .= '<option value="">-- SELECCIONE --</option>';
    for($i=1; $i<=5; $i++)
        $html .= '<option value="'.$tipos[$i].'"'.(($tipos[$i] == $tipo_linea) ? ' selected' : '').'>'.$tipos[$i].'</option>';
    $html .= '</select></td></tr>';
    $html .= '</table>';
    return $html;
    }

// Numera una linea sin numero de caja. $numero_caja > 0 = una caja que ya
// existe en la misma factura (la linea toma su TIPOCAJA); 0 = caja nueva
// (MAX + 1) con $tipo_caja. En una transaccion: la caja nueva borra antes
// cualquier anotacion vieja de ese numero (entrega o guia de una caja
// borrada), igual que agregar_caja_detalle_dsft. Devuelve "OK|<numero>" o
// "ERROR: ...".
function numerar_linea_caja_dsft($codigo_linea, $numero_caja, $tipo_caja, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Vacio = no eligio caja (el 0 es "Caja nueva"): mismo mensaje que el JS.
    if(trim((string)$numero_caja) == "")
        return "ERROR: Por favor seleccione una caja";
    $codigo_linea   = (int)$codigo_linea;
    $numero_caja    = (int)$numero_caja;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_linea <= 0)
        return "ERROR: Línea inválida";
    if($numero_caja < 0)
        return "ERROR: Por favor seleccione una caja";
    if($numero_caja == 0)
        {
        $tipo_caja = _valida_tipo_caja($tipo_caja);
        if($tipo_caja == "")
            return "ERROR: Por favor seleccione el tipo de la caja nueva";
        }

    $sql_linea = "SELECT
        CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
        NUMEROCAJA AS NUMEROCAJA
        FROM detalle_factura_finca
        WHERE CODIGO = ".$codigo_linea."
          AND ESTADO >= 0";
    $resultado_linea = mysqli_query($link, $sql_linea);
    if(!$resultado_linea)
        return "ERROR: No se pudo numerar la línea";
    if(mysqli_num_rows($resultado_linea) == 0)
        return "ERROR: La línea no existe";
    $linea = mysqli_fetch_assoc($resultado_linea);
    if((int)$linea["NUMEROCAJA"] > 0)
        return "ERROR: La línea ya tiene número de caja; recargue la factura";
    $codigo_ff = (int)$linea["CODIGOFACTURAFINCA"];

    if(!mysqli_begin_transaction($link))
        return "ERROR: No se pudo numerar la línea";

    if($numero_caja > 0)
        {
        // Caja existente de la misma factura: tiene que tener lineas vivas.
        $sql_caja = "SELECT
            TIPOCAJA AS TIPOCAJA
            FROM detalle_factura_finca
            WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
              AND NUMEROCAJA = ".$numero_caja."
              AND ESTADO >= 0
            ORDER BY INDICELINEA
            LIMIT 1
            FOR UPDATE";
        $resultado_caja = mysqli_query($link, $sql_caja);
        if(!$resultado_caja)
            {
            mysqli_rollback($link);
            return "ERROR: No se pudo numerar la línea";
            }
        if(mysqli_num_rows($resultado_caja) == 0)
            {
            mysqli_rollback($link);
            return "ERROR: La caja ".$numero_caja." no existe en esta factura";
            }
        $fila_caja  = mysqli_fetch_assoc($resultado_caja);
        $tipo_final = strtoupper(trim((string)$fila_caja["TIPOCAJA"]));
        $numero_final = $numero_caja;
        }
    else
        {
        // Caja nueva: MAX + 1 sobre todas las lineas de la factura (FOR UPDATE
        // para que dos numeraciones a la vez no tomen el mismo numero).
        $sql_maximo = "SELECT
            COALESCE(MAX(NUMEROCAJA), 0) AS MAXIMO
            FROM detalle_factura_finca
            WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
            FOR UPDATE";
        $resultado_maximo = mysqli_query($link, $sql_maximo);
        if(!$resultado_maximo || mysqli_num_rows($resultado_maximo) == 0)
            {
            mysqli_rollback($link);
            return "ERROR: No se pudo numerar la línea";
            }
        $fila_maximo  = mysqli_fetch_assoc($resultado_maximo);
        $numero_final = max(0, (int)$fila_maximo["MAXIMO"]) + 1;
        $tipo_final   = $tipo_caja;

        $sql_anotacion = "DELETE FROM caja_factura_finca
            WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
              AND NUMEROCAJA = ".$numero_final;
        if(!mysqli_query($link, $sql_anotacion))
            {
            mysqli_rollback($link);
            return "ERROR: No se pudo numerar la línea";
            }
        }

    $valor_tipo = ($tipo_final != "") ? "'".mysqli_real_escape_string($link, $tipo_final)."'" : "NULL";
    $sql_actualiza = "UPDATE detalle_factura_finca SET
        NUMEROCAJA            = ".$numero_final.",
        TIPOCAJA              = ".$valor_tipo.",
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO = ".$codigo_linea."
          AND (NUMEROCAJA IS NULL OR NUMEROCAJA <= 0)";
    if(!mysqli_query($link, $sql_actualiza))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo numerar la línea";
        }
    if(mysqli_affected_rows($link) != 1)
        {
        // Otra persona la numero mientras tanto.
        mysqli_rollback($link);
        return "ERROR: La línea ya tiene número de caja; recargue la factura";
        }
    if(!mysqli_commit($link))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo numerar la línea";
        }
    return "OK|".$numero_final;
    }

// Desasocia una factura del consolidado al que esta asignada (no la borra).
// Usada por el icono icon-remove del header de cada tarjeta.
// Limpia la guia de todas las cajas de una factura. Se llama cuando la factura
// cambia de consolidado (o se desasocia): la guia pertenece al consolidado
// viejo, asi que dejarla puesta rompe el invariante que los asignar_guia_*
// validan al escribir, y ademas mostraria como asignadas cajas que no lo estan.
function limpiar_guias_factura_dsft($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff = (int)$codigo_ff;
    if($codigo_ff <= 0)
        return;

    $sql = "UPDATE caja_factura_finca SET
        CODIGOGUIA        = NULL,
        FECHAMODIFICACION = NOW()
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND CODIGOGUIA IS NOT NULL";
    mysqli_query($link, $sql);
    }

function quitar_factura_consolidado_dsft($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff = (int)$codigo_ff;
    if($codigo_ff <= 0)
        return "Codigo invalido";

    // #083: lo transmitido al balance no se cambia.
    $bloqueo = bloqueo_balance_dsft("FACTURAFINCA", $codigo_ff);
    if($bloqueo != "")
        return $bloqueo;

    $sql = "UPDATE factura_finca
        SET CODIGOCONSOLIDADO = NULL,
            FECHAMODIFICACION = NOW(),
            CODIGOUSUARIOMODIFICA = 0
        WHERE CODIGO = ".$codigo_ff;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "No se pudo quitar la factura del consolidado";

    // Las guias eran del consolidado del que se acaba de sacar la factura.
    limpiar_guias_factura_dsft($codigo_ff);
    return "OK";
    }

// Crea una factura "a mano" (sin pasar por la IA): cabecera con
// CODIGOFINCA + FINCA (nombre) + NUMEROFACTURA, asociada al consolidado
// indicado. El detalle queda vacio para que la usuaria lo cargue luego
// con "+ Agregar caja" / dblclick en cm.
// Retorna "OK|CODIGO_NUEVO" o un mensaje de error.
function crear_factura_manual_dsft($codigo_consolidado, $codigo_finca, $nombre_finca, $nfac)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_finca       = (int)$codigo_finca;
    if($codigo_consolidado <= 0)
        return "Consolidado invalido";

    $nombre_finca = mysqli_real_escape_string($link, strtoupper(trim((string)$nombre_finca)));
    $nfac         = mysqli_real_escape_string($link, strtoupper(trim((string)$nfac)));

    $sql = "INSERT INTO factura_finca (
        CODIGOCONSOLIDADO, CODIGOFINCA, FINCA, NUMEROFACTURA,
        ESTADO, CODIGOUSUARIOREGISTRA, FECHAREGISTRO
    ) VALUES (
        ".$codigo_consolidado.",
        ".$codigo_finca.",
        '".$nombre_finca."',
        '".$nfac."',
        1, 0, NOW()
    )";
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK|".(int)mysqli_insert_id($link);
    }

// Recibe un archivo PDF/Excel del POST y lo guarda como archivo_correo con
// IDCORREO = "UPLOAD_MANUAL". NO crea factura_finca: eso lo hara el CLI de
// procesa_factura_final_cli_haiku cuando se ejecute. Despues del CLI hay
// que llamar a asignar_consolidado_factura_dsft para vincular el
// factura_finca recien creado con el consolidado/finca elegidos.
// Retorna "OK|CODIGO_ADJ" o un mensaje de error.
function subir_archivo_factura_dsft()
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$_POST["codigo_consolidado"];

    if(!isset($_FILES["archivo"]) || $_FILES["archivo"]["error"] != 0)
        return "Error al recibir el archivo";

    $nombre_archivo = $_FILES["archivo"]["name"];
    $tmp_path       = $_FILES["archivo"]["tmp_name"];
    $tamano         = (int)$_FILES["archivo"]["size"];
    // MIMETYPE por la extension (#073), no el que manda el navegador.
    $tipo_archivo   = tipo_archivo_por_extension_dsft($nombre_archivo);
    $mimetype       = $tipo_archivo["MIME"];

    $binario = file_get_contents($tmp_path);
    if($binario === false)
        return "Error al leer el archivo temporal";

    $hash = md5($binario);

    // INSERT en archivo_correo. ARCHIVO es BLOB -> usar prepared statement
    // con send_long_data para soportar archivos grandes (>1 MB). El
    // CODIGOCONSOLIDADO se guarda aqui para tener trazabilidad del destino.
    $sql_adj = "INSERT INTO archivo_correo (
        IDCORREO, CODIGOFINCA, CODIGOCONSOLIDADO,
        NOMBREARCHIVO, MIMETYPE, TAMANOBYTES,
        HASHARCHIVO, ARCHIVO, RUTA, FECHAGUARDADO
    ) VALUES (
        'UPLOAD_MANUAL', NULL, ".$codigo_consolidado.",
        ?, ?, ?, ?, ?, NULL, NOW()
    )";

    $stmt = mysqli_prepare($link, $sql_adj);
    if(!$stmt)
        return "Error preparando INSERT archivo: ".mysqli_error($link);

    $null_blob = NULL;
    mysqli_stmt_bind_param($stmt, "ssisb", $nombre_archivo, $mimetype, $tamano, $hash, $null_blob);
    mysqli_stmt_send_long_data($stmt, 4, $binario);
    $r = mysqli_stmt_execute($stmt);
    if(!$r)
        {
        $err = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        return "Error al insertar archivo: ".$err;
        }
    $codigo_adj = (int)mysqli_stmt_insert_id($stmt);
    mysqli_stmt_close($stmt);

    if($codigo_adj <= 0)
        return "Error al obtener CODIGO de archivo";

    return "OK|".$codigo_adj;
    }

// Llamada DESPUES de que procesar_factura_web termina: vincula el
// factura_finca recien creado (identificado por CODIGOADJUNTO) con el
// consolidado y la finca que la usuaria eligio en el dialog de upload.
function asignar_consolidado_factura_dsft($codigo_adj, $codigo_consolidado, $codigo_finca, $nombre_finca)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_adj         = (int)$codigo_adj;
    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_finca       = (int)$codigo_finca;
    if($codigo_adj <= 0 || $codigo_consolidado <= 0)
        return "Parametros invalidos";

    // Buscar el factura_finca que el CLI creo para este adjunto.
    $sql_busca = "SELECT CODIGO FROM factura_finca WHERE CODIGOADJUNTO = ".$codigo_adj." LIMIT 1";
    $res_busca = mysqli_query($link, $sql_busca);
    if(!$res_busca || mysqli_num_rows($res_busca) == 0)
        return "No se encontro la factura procesada";
    $fila_busca = mysqli_fetch_assoc($res_busca);
    $codigo_ff  = (int)$fila_busca["CODIGO"];

    // #083: lo transmitido al balance no se cambia.
    $bloqueo = bloqueo_balance_dsft("FACTURAFINCA", $codigo_ff);
    if($bloqueo != "")
        return $bloqueo;

    $nombre_finca_sql = mysqli_real_escape_string($link, strtoupper(trim((string)$nombre_finca)));

    // Si codigo_finca > 0 lo seteamos, sino dejamos lo que haya puesto la IA.
    $set_finca = ($codigo_finca > 0) ? "CODIGOFINCA = ".$codigo_finca."," : "";
    $set_nombre = ($nombre_finca_sql !== "") ? "FINCA = '".$nombre_finca_sql."'," : "";

    $sql_upd = "UPDATE factura_finca SET
        CODIGOCONSOLIDADO = ".$codigo_consolidado.",
        ".$set_finca."
        ".$set_nombre."
        FECHAMODIFICACION = NOW(),
        CODIGOUSUARIOMODIFICA = 0
        WHERE CODIGO = ".$codigo_ff;
    $r = mysqli_query($link, $sql_upd);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK|".$codigo_ff;
    }

// Llamada DESPUES de procesar_factura_web cuando la usuaria subio el
// archivo SIN preseleccionar finca: la IA ya extrajo todo (incluyendo
// FINCA y CODIGOFINCA si pudo matchear). Aqui solo le asignamos el
// CODIGOCONSOLIDADO al factura_finca recien creado.
function asignar_consolidado_post_ia_dsft($codigo_adj, $codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_adj         = (int)$codigo_adj;
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_adj <= 0 || $codigo_consolidado <= 0)
        return "Parametros invalidos";

    $sql = "SELECT CODIGO FROM factura_finca
        WHERE CODIGOADJUNTO = ".$codigo_adj."
        ORDER BY CODIGO DESC LIMIT 1";
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        return "No se encontro factura para adjunto ".$codigo_adj;
    $fila      = mysqli_fetch_assoc($res);
    $codigo_ff = (int)$fila["CODIGO"];

    // #083: lo transmitido al balance no se cambia.
    $bloqueo = bloqueo_balance_dsft("FACTURAFINCA", $codigo_ff);
    if($bloqueo != "")
        return $bloqueo;

    $sql2 = "UPDATE factura_finca
        SET CODIGOCONSOLIDADO = ".$codigo_consolidado.",
            FECHAMODIFICACION = NOW(),
            CODIGOUSUARIOMODIFICA = 0
        WHERE CODIGO = ".$codigo_ff;
    $r = mysqli_query($link, $sql2);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    // La factura cambia de consolidado: las guias que tuvieran sus cajas eran del
    // consolidado anterior y ya no le pertenecen.
    limpiar_guias_factura_dsft($codigo_ff);
    return "OK|".$codigo_ff;
    }


// Retorna las options HTML del <select> de MARCACION filtradas por cliente.
// Cada option lleva data-truck con el CODIGOTRUCK asociado, para que el
// frontend pueda autopoblar el Select2 de TRUCK al elegir una marcacion.
function opciones_marcaciones_por_cliente_dsft($codigo_cliente)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_cliente = (int)$codigo_cliente;
    $html = '<option value="0">-- SELECCIONE --</option>';
    if($codigo_cliente <= 0)
        return $html;

    $sql = "SELECT CODIGO, NOMBREMARCACION, CODIGOTRUCK
        FROM marcacion
        WHERE CODIGOCLIENTE = ".$codigo_cliente."
          AND ESTADO >= 0
        ORDER BY NOMBREMARCACION";
    $res = mysqli_query($link, $sql);
    if(!$res)
        return $html;
    $total = mysqli_num_rows($res);
    for($i=1; $i<=$total; $i++)
        {
        $f     = mysqli_fetch_assoc($res);
        $truck = ($f["CODIGOTRUCK"] !== null) ? (int)$f["CODIGOTRUCK"] : 0;
        $html .= '<option value="'.(int)$f["CODIGO"].'" data-truck="'.$truck.'">'.htmlspecialchars((string)$f["NOMBREMARCACION"], ENT_QUOTES, 'UTF-8').'</option>';
        }
    return $html;
    }


// ============================================================================
// GUIAS DEL CONSOLIDADO (consola_consolidado.php).
// Tablas:
//   guia                (CODIGO PK, NUMEROGUIA, ESTADO, FECHAREGISTRO, ...)
//   guia_consolidado     (CODIGOGUIA, CODIGOCONSOLIDADO)  -- join NxN
// ============================================================================

// Asocia una guia a un consolidado. $valor puede ser:
//   - numerico puro -> es el CODIGO de una guia existente.
//   - no numerico   -> es un NUMEROGUIA nuevo (el usuario lo escribio).
// Si es nuevo, inserta en guia y luego usa el CODIGO autogenerado.
// ----------------------------------------------------------------------------
// GUIAS PROPIAS POR CONSOLIDADO
//
// Cada guia pertenece a UN solo consolidado. Aunque el numero y la fecha
// coincidan con los de otro consolidado, son registros DISTINTOS en la tabla
// guia: no se reutiliza ninguno.
//
// Unicidad SOLO dentro de cada consolidado: no puede haber dos guias con el
// mismo NUMEROGUIA y la misma FECHAVUELO. El mismo numero con fechas distintas
// si se admite, y entre consolidados distintos no hay ninguna restriccion.
// La fecha se compara con <=> para que "sin fecha" (NULL) cuente como un valor
// mas y dos guias sin fecha con el mismo numero choquen entre si.
// ----------------------------------------------------------------------------

// Normaliza y valida un numero de guia. Devuelve el numero listo para grabar, o
// "" si no pasa la validacion (las mismas reglas de siempre).
function normaliza_numero_guia_dsft($valor)
    {
    $numero = strtoupper(trim((string)$valor));
    if($numero == "")
        return "";
    if(!preg_match('/^[0-9\-]{1,15}$/', $numero))
        return "";
    return $numero;
    }

// Convierte una fecha de entrada en el literal SQL a grabar: "'2026-09-30'" o
// NULL. La fecha es OPCIONAL; cualquier cosa que no sea Y-m-d cuenta como vacia.
function fecha_vuelo_sql_dsft($fecha)
    {
    $fecha = trim((string)$fecha);
    if($fecha == "" || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha))
        return "NULL";
    return "'".$fecha."'";
    }

// Hay ya en ESTE consolidado otra guia con el mismo numero y la misma fecha?
// $excluir_codigo permite editar una guia sin que choque consigo misma.
// Devuelve el CODIGO de la que choca, o 0.
function guia_duplicada_consolidado_dsft($codigo_consolidado, $numero, $fecha_sql, $excluir_codigo = 0)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $excluir_codigo     = (int)$excluir_codigo;
    $numero_sql         = mysqli_real_escape_string($link, $numero);

    $sql = "SELECT g.CODIGO AS CODIGO
        FROM guia_consolidado gc
        INNER JOIN guia g ON gc.CODIGOGUIA = g.CODIGO
        WHERE gc.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND g.NUMEROGUIA = '".$numero_sql."'
          AND g.FECHAVUELO <=> ".$fecha_sql."
          AND g.CODIGO <> ".$excluir_codigo."
        LIMIT 1";
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        return 0;
    $fila = mysqli_fetch_assoc($res);
    return (int)$fila["CODIGO"];
    }

// Texto de la fecha para los title y los dialogos.
function texto_fecha_vuelo_dsft($fecha)
    {
    $fecha = trim((string)$fecha);
    return ($fecha == "") ? "sin fecha" : "vuela ".$fecha;
    }

// Numeros de guia usados ultimamente, para ayudar a escribir en el dialogo.
// Son solo sugerencias: al agregar se crea igual un registro nuevo para este
// consolidado.
function numeros_guia_recientes_dsft()
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $numeros = array();
    $sql = "SELECT DISTINCT NUMEROGUIA AS NUMEROGUIA
        FROM guia
        WHERE NUMEROGUIA IS NOT NULL
          AND NUMEROGUIA <> ''
        ORDER BY CODIGO DESC
        LIMIT 40";
    $res = mysqli_query($link, $sql);
    if(!$res)
        return $numeros;
    $total = mysqli_num_rows($res);
    for($i=1; $i<=$total; $i++)
        {
        $fila      = mysqli_fetch_assoc($res);
        $numeros[] = (string)$fila["NUMEROGUIA"];
        }
    return $numeros;
    }

// Agrega una guia al consolidado. SIEMPRE crea un registro nuevo en guia: no se
// reutiliza el de otro consolidado, aunque el numero y la fecha coincidan.
function agregar_guia_consolidado_dsft($codigo_consolidado, $valor, $codigo_usuario, $fecha = "")
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_usuario     = (int)$codigo_usuario;
    if($codigo_consolidado <= 0)
        return "Codigo de consolidado invalido";

    $numero = normaliza_numero_guia_dsft($valor);
    if($numero == "")
        {
        if(trim((string)$valor) == "")
            return "Valor de guía vacío";
        return "La guía solo admite números y guiones (máximo 15 caracteres)";
        }

    $fecha_sql = fecha_vuelo_sql_dsft($fecha);

    // Unicidad dentro del consolidado.
    if(guia_duplicada_consolidado_dsft($codigo_consolidado, $numero, $fecha_sql) > 0)
        return "Este consolidado ya tiene la guía ".$numero." con esa fecha";

    mysqli_begin_transaction($link);

    // Un solo lugar crea guias: crear_guia_en_consolidado_dsft, que tambien usa
    // la transferencia en modo "mismas".
    $codigo_guia = crear_guia_en_consolidado_dsft($codigo_consolidado, $numero, $fecha_sql, $codigo_usuario);
    if($codigo_guia <= 0)
        {
        mysqli_rollback($link);
        return "No se pudo crear la guía";
        }

    if(!mysqli_commit($link))
        {
        mysqli_rollback($link);
        return "No se pudo crear la guía";
        }
    return "OK";
    }

// Edita el numero y la fecha de una guia de ESTE consolidado. Las cajas apuntan
// al CODIGO, asi que siguen asignadas solas.
function editar_guia_dsft($codigo_guia, $codigo_consolidado, $numero, $fecha, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_guia        = (int)$codigo_guia;
    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_usuario     = (int)$codigo_usuario;
    if($codigo_guia <= 0)
        return "Guía inválida";
    if($codigo_consolidado <= 0)
        return "Consolidado invalido";

    // La guia tiene que pertenecer a ESTE consolidado: no se confia en el dialogo.
    if(guia_pertenece_consolidado_dsft($codigo_consolidado, $codigo_guia) == 0)
        return "Esa guía no pertenece a este consolidado";

    // Si la guia tambien esta vinculada a otro consolidado (datos de la version
    // que reutilizaba la guia por numero), editarla aca la cambiaria tambien
    // alla: no se edita y se avisa cual es (#073).
    $sql_otros = "SELECT CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO
        FROM guia_consolidado
        WHERE CODIGOGUIA = ".$codigo_guia."
          AND CODIGOCONSOLIDADO <> ".$codigo_consolidado."
        ORDER BY CODIGOCONSOLIDADO";
    $res_otros = mysqli_query($link, $sql_otros);
    if(!$res_otros)
        return "No se pudo editar la guía";
    $total_otros = mysqli_num_rows($res_otros);
    if($total_otros > 0)
        {
        $otros = array();
        for($o=1; $o<=$total_otros; $o++)
            {
            $fila_otro = mysqli_fetch_assoc($res_otros);
            $otros[]   = (int)$fila_otro["CODIGOCONSOLIDADO"];
            }
        return "No se puede editar: esta guía también está en el consolidado ".implode(", ", $otros);
        }

    $numero_nuevo = normaliza_numero_guia_dsft($numero);
    if($numero_nuevo == "")
        {
        if(trim((string)$numero) == "")
            return "Valor de guía vacío";
        return "La guía solo admite números y guiones (máximo 15 caracteres)";
        }

    $fecha_sql = fecha_vuelo_sql_dsft($fecha);

    // Unicidad dentro del consolidado, sin contarse a si misma.
    if(guia_duplicada_consolidado_dsft($codigo_consolidado, $numero_nuevo, $fecha_sql, $codigo_guia) > 0)
        return "Este consolidado ya tiene la guía ".$numero_nuevo." con esa fecha";

    $numero_sql = mysqli_real_escape_string($link, $numero_nuevo);
    $sql = "UPDATE guia SET
        NUMEROGUIA            = '".$numero_sql."',
        FECHAVUELO            = ".$fecha_sql.",
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO = ".$codigo_guia;
    if(!mysqli_query($link, $sql))
        return "No se pudo editar la guía";
    return "OK";
    }

// Resumen corto de guias para el formulario del consolidado: "3 guías".
function render_resumen_guias_dsft($codigo_consolidado)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return "&mdash;";
    $total = count(guias_del_consolidado_dsft($codigo_consolidado));
    if($total == 0)
        return "Sin guías";
    return $total.(($total == 1) ? " guía" : " guías");
    }

// ----------------------------------------------------------------------------
// SELECTOR DE GUIAS: un solo dialogo para los tres iconos #
//
// Dos secciones bien separadas, para que nadie transfiera creyendo que asigna:
//   A) ESTE CONSOLIDADO  -> asigna una de sus guias (o la quita).
//   B) TRANSFERIR A OTRO -> mueve la factura o el consolidado entero.
// La seccion B solo aparece en los niveles factura y consolidado: las cajas
// sueltas no se transfieren.
// ----------------------------------------------------------------------------

// Consolidados candidatos para transferir, con sus guias. Excluye el actual.
// Filtra por rango de FECHACONSOLIDADO y por marcacion (0 = todas).
function consolidados_para_transferir_dsft($codigo_actual, $fecha_desde = "", $fecha_hasta = "", $codigo_marcacion = 0)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_actual    = (int)$codigo_actual;
    $codigo_marcacion = (int)$codigo_marcacion;
    $lista            = array();

    $where = "";
    if(preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($fecha_desde)) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($fecha_hasta)))
        $where .= " AND c.FECHACONSOLIDADO >= '".trim($fecha_desde)."' AND c.FECHACONSOLIDADO <= '".trim($fecha_hasta)."'";
    if($codigo_marcacion > 0)
        $where .= " AND c.CODIGOMARCACION = ".$codigo_marcacion;

    $sql = "SELECT c.CODIGO AS CODIGO,
        c.FECHACONSOLIDADO AS FECHACONSOLIDADO,
        m.NOMBREMARCACION AS MARCACION
        FROM consolidado c
        LEFT JOIN marcacion m ON c.CODIGOMARCACION = m.CODIGO
        WHERE c.ESTADO >= 0
          AND c.CODIGO <> ".$codigo_actual.
          $where."
        ORDER BY c.FECHACONSOLIDADO DESC, c.CODIGO DESC
        LIMIT 60";
    $res = mysqli_query($link, $sql);
    if(!$res)
        return $lista;

    $total = mysqli_num_rows($res);
    for($i=1; $i<=$total; $i++)
        {
        $fila    = mysqli_fetch_assoc($res);
        $codigo  = (int)$fila["CODIGO"];
        $lista[] = array(
            "CODIGO"           => $codigo,
            "FECHACONSOLIDADO" => (string)$fila["FECHACONSOLIDADO"],
            "MARCACION"        => (string)$fila["MARCACION"],
            "GUIAS"            => guias_del_consolidado_dsft($codigo)
            );
        }
    return $lista;
    }

// Solo la seccion B, para poder recargarla cuando cambian sus filtros sin
// redibujar todo el dialogo.
function render_transferir_consolidados_dsft($nivel, $codigo_ff, $codigo_consolidado, $fecha_desde = "", $fecha_hasta = "", $codigo_marcacion = 0)
    {
    $nivel              = trim((string)$nivel);
    $codigo_ff          = (int)$codigo_ff;
    $codigo_consolidado = (int)$codigo_consolidado;

    $lista = consolidados_para_transferir_dsft($codigo_consolidado, $fecha_desde, $fecha_hasta, $codigo_marcacion);
    $total = count($lista);
    if($total == 0)
        return '<div style="font-size:12px; color:#888; padding:6px 0;">Ningún consolidado cumple el filtro.</div>';

    $html = '';
    for($i=0; $i<$total; $i++)
        {
        $codigo    = (int)$lista[$i]["CODIGO"];
        $fecha     = htmlspecialchars((string)$lista[$i]["FECHACONSOLIDADO"], ENT_QUOTES, "UTF-8");
        $marcacion = htmlspecialchars((string)$lista[$i]["MARCACION"], ENT_QUOTES, "UTF-8");
        $guias     = $lista[$i]["GUIAS"];
        $total_g   = count($guias);

        // Encabezado del consolidado: clic = transferir sin elegir guia.
        $tramos = array($codigo);
        if(trim($fecha) !== '')
            $tramos[] = $fecha;
        if(trim($marcacion) !== '')
            $tramos[] = $marcacion;

        $html .= '<div style="border:1px solid #ddd; border-radius:4px; margin-bottom:6px; background:#fff;">';
        $html .= '<div style="padding:4px 8px; background:#f2f2f2; border-radius:4px 4px 0 0;">';
        $html .= '<a onclick="sel_guia_transferir_a('.$codigo.');" style="cursor:pointer; color:#88010e; font-weight:bold; font-size:12px;"';
        $html .= ' title="Transferir a este consolidado">'.implode(' - ', $tramos).'</a>';
        $html .= '</div>';

        if($total_g == 0)
            {
            $html .= '<div style="padding:4px 8px; font-size:11px; color:#999;">Sin guías</div>';
            }
        else
            {
            $html .= '<div style="padding:4px 8px;">';
            for($g=0; $g<$total_g; $g++)
                {
                $codigo_guia = (int)$guias[$g]["CODIGO"];
                $numero      = htmlspecialchars((string)$guias[$g]["NUMEROGUIA"], ENT_QUOTES, "UTF-8");
                $numero_js   = texto_js_dsft((string)$guias[$g]["NUMEROGUIA"]);
                $fecha_g     = trim((string)$guias[$g]["FECHAVUELO"]);
                $texto_fecha = htmlspecialchars(texto_fecha_vuelo_dsft($fecha_g), ENT_QUOTES, "UTF-8");
                $fecha_js    = texto_js_dsft(texto_fecha_vuelo_dsft($fecha_g));
                $html .= '<a onclick="sel_guia_transferir_con_guia('.$codigo.', '.$codigo_guia.', '.$numero_js.', '.$fecha_js.');"';
                $html .= ' style="cursor:pointer; color:#2e7d32; font-size:11px; display:inline-block; margin-right:10px;"';
                $html .= ' title="Transferir y asignar esta guía">'.$numero.' <span style="color:#888;">('.$texto_fecha.')</span></a>';
                }
            $html .= '</div>';
            }
        $html .= '</div>';
        }
    return $html;
    }

// El dialogo completo. $nivel: "caja" | "factura" | "consolidado".
function render_selector_guias_dsft($nivel, $codigo_ff, $numero_caja, $codigo_consolidado, $codigo_guia_actual = 0)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $nivel              = trim((string)$nivel);
    $codigo_ff          = (int)$codigo_ff;
    $numero_caja        = (int)$numero_caja;
    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_guia_actual = (int)$codigo_guia_actual;
    if($codigo_consolidado <= 0)
        return '<div style="color:#88010e; font-size:12px;">Consolidado inválido</div>';

    // ---------- A) ESTE CONSOLIDADO: asignar ----------
    $guias   = guias_del_consolidado_dsft($codigo_consolidado);
    $total_g = count($guias);

    $html  = '<div style="background:#f7f7f7; border:1px solid #ddd; border-radius:4px; padding:8px; margin-bottom:10px;">';
    $html .= '<div style="font-weight:bold; color:#88010e; font-size:12px; margin-bottom:6px;">';
    $html .= '<i class="icon-hash" style="margin-right:4px;"></i>Asignar guía de este consolidado</div>';

    if($total_g == 0)
        {
        $html .= '<div style="font-size:12px; color:#88010e;">Este consolidado no tiene guías. Agréguelas con el botón GUÍAS.</div>';
        }
    else
        {
        // Cajas de ESTE nivel que tienen cada guia: el basurero de cada linea se
        // activa solo en las guias que usa alguna caja (en una caja, solo en la
        // guia que tiene) y el SI / NO dice cuantas cajas la pierden.
        $cajas_nivel = array();
        if($nivel == "factura")
            $cajas_nivel = cajas_por_guia_dsft("factura", $codigo_ff);
        else if($nivel == "consolidado")
            $cajas_nivel = cajas_por_guia_dsft("consolidado", $codigo_consolidado);
        $actual_en_lista = false;

        $html .= '<table style="width:100%; border-collapse:collapse; font-size:12px;">';
        for($i=0; $i<$total_g; $i++)
            {
            $codigo_guia = (int)$guias[$i]["CODIGO"];
            $numero      = htmlspecialchars((string)$guias[$i]["NUMEROGUIA"], ENT_QUOTES, "UTF-8");
            $numero_js   = texto_js_dsft((string)$guias[$i]["NUMEROGUIA"]);
            $fecha_g     = trim((string)$guias[$i]["FECHAVUELO"]);
            $texto_fecha = htmlspecialchars(texto_fecha_vuelo_dsft($fecha_g), ENT_QUOTES, "UTF-8");
            $fecha_js    = texto_js_dsft(texto_fecha_vuelo_dsft($fecha_g));
            $cajas       = (int)$guias[$i]["CAJAS"];
            $es_actual   = ($codigo_guia_actual > 0 && $codigo_guia == $codigo_guia_actual);
            $bg          = ($i % 2 == 0) ? "#fff" : "#fafafa";

            $html .= '<tr style="background:'.$bg.';">';
            $html .= '<td style="padding:4px 6px; border:1px solid #e0e0e0;">';
            $html .= '<a onclick="sel_guia_asignar('.$codigo_guia.', '.$numero_js.', '.$fecha_js.');"';
            $html .= ' style="cursor:pointer; color:#88010e; font-weight:bold;" title="Asignar esta guía">'.$numero.'</a>';
            $html .= '</td>';
            $html .= '<td style="padding:4px 6px; border:1px solid #e0e0e0; color:#666;">'.$texto_fecha.'</td>';
            $html .= '<td style="padding:4px 6px; border:1px solid #e0e0e0; text-align:center; width:70px; color:#666;">';
            $html .= ($cajas > 0) ? $cajas.' caja'.(($cajas == 1) ? '' : 's') : '&mdash;';
            $html .= '</td>';
            $html .= '<td style="padding:4px 6px; border:1px solid #e0e0e0; text-align:center; width:60px;">';
            if($es_actual)
                {
                $actual_en_lista = true;
                $html .= '<span style="color:#2e7d32; font-size:11px;"><i class="icon-checkmark"></i> actual</span>';
                }
            $html .= '</td>';
            // Iconos al final de la linea: asignar (la misma flecha que asigna en
            // la consola de correos; hace lo mismo que el clic en el numero) y
            // quitar. En una caja, quitar solo esta activo en la guia que tiene.
            // En factura y consolidado, en las guias que usa alguna caja, y quita
            // ESA guia nada mas (sel_guia_quitar_una pide SI / NO).
            $html .= '<td style="padding:4px 6px; border:1px solid #e0e0e0; text-align:center; width:56px; white-space:nowrap;">';
            $html .= '<a onclick="sel_guia_asignar('.$codigo_guia.', '.$numero_js.', '.$fecha_js.');"';
            $html .= ' style="cursor:pointer; color:#88010e; margin-right:10px;" title="Asignar esta guía"><i class="icon-forward"></i></a>';
            if($nivel == "caja")
                {
                if($es_actual)
                    $html .= '<a onclick="sel_guia_asignar(0, \'\', \'\');" style="cursor:pointer; color:#c62828;" title="Quitar esta guía"><i class="icon-remove"></i></a>';
                else
                    $html .= '<span style="color:#bdbdbd; cursor:default;" title="Esta caja no tiene esta guía"><i class="icon-remove"></i></span>';
                }
            else
                {
                $cajas_guia = isset($cajas_nivel[$codigo_guia]) ? (int)$cajas_nivel[$codigo_guia] : 0;
                if($cajas_guia > 0)
                    $html .= '<a onclick="sel_guia_quitar_una('.$codigo_guia.', '.$numero_js.', '.$cajas_guia.');" style="cursor:pointer; color:#c62828;" title="Quitar esta guía"><i class="icon-remove"></i></a>';
                else
                    $html .= '<span style="color:#bdbdbd; cursor:default;" title="Ninguna caja de '.(($nivel == "factura") ? 'esta factura' : 'este consolidado').' tiene esta guía"><i class="icon-remove"></i></span>';
                }
            $html .= '</td>';
            $html .= '</tr>';
            }
        $html .= '</table>';
        }

    // Quitar todas: en factura y consolidado sigue el link de siempre. En una
    // caja ya no hace falta (el basurero de su guia la quita); solo aparece si
    // la caja tuviera una guia que no esta en la lista, para poder sacarla.
    if($nivel != "caja" || ($codigo_guia_actual > 0 && !(isset($actual_en_lista) && $actual_en_lista)))
        {
        $texto_quitar = ($nivel == "caja") ? 'QUITAR GUÍA' : 'QUITAR GUÍA DE TODAS LAS CAJAS';
        $html .= '<div style="margin-top:8px;">';
        $html .= '<a onclick="sel_guia_asignar(0, \'\', \'\');" style="cursor:pointer; color:#c62828; font-size:12px; font-weight:bold;">';
        $html .= '<i class="icon-remove" style="margin-right:4px;"></i>'.$texto_quitar.'</a>';
        $html .= '</div>';
        }
    $html .= '</div>';

    // ---------- B) TRANSFERIR: solo factura y consolidado ----------
    if($nivel == "caja")
        return $html;

    // Rango por defecto: la fecha del consolidado actual mas o menos 7 dias.
    $fecha_cons = "";
    $sql_f = "SELECT FECHACONSOLIDADO AS FECHACONSOLIDADO FROM consolidado WHERE CODIGO = ".$codigo_consolidado;
    $res_f = mysqli_query($link, $sql_f);
    if($res_f && mysqli_num_rows($res_f) > 0)
        {
        $fila_f     = mysqli_fetch_assoc($res_f);
        $fecha_cons = trim((string)$fila_f["FECHACONSOLIDADO"]);
        }
    if($fecha_cons == "")
        $fecha_cons = date("Y-m-d");
    $desde = date("Y-m-d", strtotime($fecha_cons." -7 days"));
    $hasta = date("Y-m-d", strtotime($fecha_cons." +7 days"));

    $html .= '<div style="background:#fff8e1; border:1px solid #e0c060; border-radius:4px; padding:8px;">';
    $html .= '<div style="font-weight:bold; color:#8a6d00; font-size:12px; margin-bottom:6px;">';
    $html .= '<i class="icon-arrow-right-3" style="margin-right:4px;"></i>Transferir a otro consolidado</div>';

    // Filtros de la seccion B.
    $html .= '<div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-bottom:6px; font-size:11px;">';
    $html .= '<input type="text" id="id_sel_rango_transferir" readonly placeholder="Rango de fechas"';
    $html .= ' value="'.htmlspecialchars($desde.' a '.$hasta, ENT_QUOTES, "UTF-8").'"';
    $html .= ' style="width:175px; font-size:11px; background:#fff; cursor:pointer;" />';
    $html .= '<select id="id_sel_marcacion_transferir" style="width:170px;">';
    $html .= '<option value="0">-- Todas las marcaciones --</option>';
    $html .= opciones_marcaciones_dsft();
    $html .= '</select>';
    $html .= '<a onclick="sel_guia_recargar_transferir();" style="cursor:pointer; color:#88010e;" title="Aplicar el filtro">';
    $html .= '<i class="icon-loop"></i></a>';
    $html .= '</div>';

    $html .= '<div id="id_sel_lista_transferir">';
    $html .= render_transferir_consolidados_dsft($nivel, $codigo_ff, $codigo_consolidado, $desde, $hasta, 0);
    $html .= '</div>';
    $html .= '</div>';
    return $html;
    }

// Options de marcaciones activas para el Select2 del filtro.
function opciones_marcaciones_dsft()
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $sql = "SELECT CODIGO AS CODIGO, NOMBREMARCACION AS NOMBREMARCACION
        FROM marcacion
        WHERE ESTADO >= 0
        ORDER BY NOMBREMARCACION";
    $res = mysqli_query($link, $sql);
    if(!$res)
        return "";
    $html  = "";
    $total = mysqli_num_rows($res);
    for($i=1; $i<=$total; $i++)
        {
        $fila  = mysqli_fetch_assoc($res);
        $html .= '<option value="'.(int)$fila["CODIGO"].'">'
               .htmlspecialchars((string)$fila["NOMBREMARCACION"], ENT_QUOTES, "UTF-8").'</option>';
        }
    return $html;
    }

// Texto del dialogo de confirmacion de una transferencia. Avisa si hay invoice
// creado en el origen o en el destino, y si el origen va a quedar vacio.
//   $nivel: "factura" | "consolidado"
function render_confirma_transferencia_dsft($nivel, $codigo_ff, $codigo_origen, $codigo_destino, $codigo_guia_destino = 0)
    {
    $nivel               = trim((string)$nivel);
    $codigo_ff           = (int)$codigo_ff;
    $codigo_origen       = (int)$codigo_origen;
    $codigo_destino      = (int)$codigo_destino;
    $codigo_guia_destino = (int)$codigo_guia_destino;

    if($nivel == "consolidado")
        {
        // Todas las facturas del consolidado, tambien las que no tienen lineas
        // (una factura manual vacia tambien se transfiere, #073).
        $facturas = facturas_del_consolidado_dsft($codigo_origen);
        $que      = ($facturas == 1) ? 'la <strong>1</strong> factura de este consolidado'
                                     : 'las <strong>'.$facturas.'</strong> facturas de este consolidado';
        }
    else
        {
        $que = 'la factura <strong>'.htmlspecialchars(numero_factura_finca_dsft($codigo_ff), ENT_QUOTES, "UTF-8").'</strong>';
        }

    $html = '<p>¿Transferir '.$que.' al consolidado <strong>'.$codigo_destino.'</strong>';
    if($codigo_guia_destino > 0)
        {
        $numero = numero_guia_dsft($codigo_guia_destino);
        $html .= ' y asignar la guía <strong>'.htmlspecialchars($numero, ENT_QUOTES, "UTF-8").'</strong>';
        }
    $html .= '?</p>';

    // Avisos.
    $avisos = array();
    if($nivel == "consolidado")
        $avisos[] = 'el consolidado de origen quedará <strong>vacío</strong> (no se borra)';
    if(tiene_invoice_consolidado_dsft($codigo_origen) == 1)
        $avisos[] = 'el consolidado de <strong>origen</strong> tiene invoice creado y quedará desactualizado';
    if(tiene_invoice_consolidado_dsft($codigo_destino) == 1)
        $avisos[] = 'el consolidado de <strong>destino</strong> tiene invoice creado y quedará desactualizado';
    if(count($avisos) > 0)
        $html .= '<p style="color:#88010e;"><strong>Atención:</strong> '.implode('; ', $avisos).'.</p>';
    return $html;
    }

// Cuantas facturas tiene un consolidado, con o sin lineas: las mismas que mueve
// transferir_consolidado_dsft.
function facturas_del_consolidado_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return 0;
    $sql = "SELECT COUNT(*) AS FACTURAS
        FROM factura_finca
        WHERE CODIGOCONSOLIDADO = ".$codigo_consolidado;
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        return 0;
    $fila = mysqli_fetch_assoc($res);
    return (int)$fila["FACTURAS"];
    }

// Numero de una factura_finca, para los textos.
function numero_factura_finca_dsft($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff = (int)$codigo_ff;
    if($codigo_ff <= 0)
        return "";
    $sql = "SELECT NUMEROFACTURA AS NUMEROFACTURA FROM factura_finca WHERE CODIGO = ".$codigo_ff;
    $res = mysqli_query($link, $sql);
    if(!$res || mysqli_num_rows($res) == 0)
        return (string)$codigo_ff;
    $fila   = mysqli_fetch_assoc($res);
    $numero = trim((string)$fila["NUMEROFACTURA"]);
    return ($numero == "") ? (string)$codigo_ff : $numero;
    }

// ----------------------------------------------------------------------------
// TRANSFERENCIA DE FACTURAS ENTRE CONSOLIDADOS
//
// Mover una factura (o todas las de un consolidado) a otro consolidado. El
// problema son las guias: son propias de cada consolidado, asi que las cajas
// NUNCA pueden quedar apuntando a una guia del origen. Hay tres modos:
//   sin_guia -> las cajas quedan sin guia.
//   mismas   -> se busca en el destino una guia con el mismo numero y fecha; si
//               no existe, se crea una propia del destino.
//   guia     -> se asigna una guia concreta del destino a todas las cajas.
// El estado de ENTREGA de las cajas se conserva en los tres modos.
// ----------------------------------------------------------------------------

// Crea una guia propia de un consolidado: el registro y su vinculo. SIN
// transaccion propia, para poder usarse dentro de una. Devuelve el CODIGO nuevo
// o 0 si falla. Es el unico lugar que crea guias, asi que agregar y transferir
// no duplican la logica.
function crear_guia_en_consolidado_dsft($codigo_consolidado, $numero, $fecha_sql, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_usuario     = (int)$codigo_usuario;
    $numero_sql         = mysqli_real_escape_string($link, $numero);

    $sql_ins = "INSERT INTO guia (CODIGO, NUMEROGUIA, FECHAVUELO, ESTADO, CODIGOUSUARIOREGISTRA, FECHAREGISTRO)
        VALUES (0, '".$numero_sql."', ".$fecha_sql.", 1, ".$codigo_usuario.", NOW())";
    if(!mysqli_query($link, $sql_ins))
        return 0;
    $codigo_guia = (int)mysqli_insert_id($link);

    $sql_aso = "INSERT INTO guia_consolidado (CODIGOGUIA, CODIGOCONSOLIDADO)
        VALUES (".$codigo_guia.", ".$codigo_consolidado.")";
    if(!mysqli_query($link, $sql_aso))
        return 0;
    return $codigo_guia;
    }

// Guia del destino equivalente a (numero, fecha): la que ya existe o una nueva.
// Reutiliza guia_duplicada_consolidado_dsft, que es justamente la que sabe
// buscar por numero + fecha NULL-safe dentro de un consolidado.
function guia_equivalente_destino_dsft($codigo_destino, $numero, $fecha, $codigo_usuario)
    {
    $fecha_sql = fecha_vuelo_sql_dsft($fecha);
    $existente = guia_duplicada_consolidado_dsft($codigo_destino, $numero, $fecha_sql);
    if($existente > 0)
        return $existente;
    return crear_guia_en_consolidado_dsft($codigo_destino, $numero, $fecha_sql, $codigo_usuario);
    }

// El consolidado tiene invoice creado? Las transferencias lo avisan, porque el
// invoice copia las lineas al crearse y queda desactualizado.
function tiene_invoice_consolidado_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return 0;

    $sql = "SELECT CODIGO AS CODIGO FROM factura_cliente
        WHERE CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND ESTADO >= 0
        LIMIT 1";
    $res = mysqli_query($link, $sql);
    return ($res && mysqli_num_rows($res) > 0) ? 1 : 0;
    }

// Mueve UNA factura al destino y arregla las guias de sus cajas. SIN
// transaccion propia: la abre quien llama, para que transferir un consolidado
// entero sea una sola operacion. Devuelve "OK|<cajas tocadas>" o "ERROR: ...".
function _transferir_factura_sin_tx($codigo_ff, $codigo_destino, $modo, $codigo_guia_destino, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff           = (int)$codigo_ff;
    $codigo_destino      = (int)$codigo_destino;
    $codigo_guia_destino = (int)$codigo_guia_destino;
    $codigo_usuario      = (int)$codigo_usuario;

    // #083: lo transmitido al balance no se cambia.
    $bloqueo = bloqueo_balance_dsft("FACTURAFINCA", $codigo_ff);
    if($bloqueo != "")
        return $bloqueo;

    // 1) La factura pasa al destino.
    $sql_ff = "UPDATE factura_finca SET
        CODIGOCONSOLIDADO     = ".$codigo_destino.",
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO = ".$codigo_ff;
    if(!mysqli_query($link, $sql_ff))
        return "ERROR: No se pudo transferir";

    // 2) Las guias de sus cajas, segun el modo.
    if($modo == "sin_guia")
        {
        // Las cajas quedan sin guia; la entrega NO se toca.
        $sql = "UPDATE caja_factura_finca SET
            CODIGOGUIA            = NULL,
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            FECHAMODIFICACION     = NOW()
            WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
              AND CODIGOGUIA IS NOT NULL";
        if(!mysqli_query($link, $sql))
            return "ERROR: No se pudo transferir";
        return "OK|".mysqli_affected_rows($link);
        }

    if($modo == "guia")
        {
        if(guia_pertenece_consolidado_dsft($codigo_destino, $codigo_guia_destino) == 0)
            return "ERROR: Esa guía no pertenece al consolidado de destino";

        // Todas las cajas con numero de la factura, creando el registro si no
        // existia (nunca la "caja 0" de las lineas sin numero, #073).
        $sql_cajas = "SELECT DISTINCT NUMEROCAJA AS NUMEROCAJA
            FROM detalle_factura_finca
            WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
              AND ESTADO >= 0
              AND NUMEROCAJA IS NOT NULL
              AND NUMEROCAJA > 0
            ORDER BY NUMEROCAJA";
        $res_cajas = mysqli_query($link, $sql_cajas);
        if(!$res_cajas)
            return "ERROR: No se pudo transferir";
        $total = mysqli_num_rows($res_cajas);
        if($total == 0)
            return "OK|0";

        $valores = array();
        for($i=1; $i<=$total; $i++)
            {
            $fila      = mysqli_fetch_assoc($res_cajas);
            $valores[] = "(".$codigo_ff.", ".(int)$fila["NUMEROCAJA"].", ".$codigo_guia_destino.", "
                       .$codigo_usuario.", NOW(), ".$codigo_usuario.", NOW())";
            }
        $sql = "INSERT INTO caja_factura_finca
            (CODIGOFACTURAFINCA, NUMEROCAJA, CODIGOGUIA,
             CODIGOUSUARIOREGISTRA, FECHAREGISTRO, CODIGOUSUARIOMODIFICA, FECHAMODIFICACION)
            VALUES ".implode(", ", $valores)."
            ON DUPLICATE KEY UPDATE
            CODIGOGUIA            = ".$codigo_guia_destino.",
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            FECHAMODIFICACION     = NOW()";
        if(!mysqli_query($link, $sql))
            return "ERROR: No se pudo transferir";
        return "OK|".$total;
        }

    // modo "mismas": una guia del destino por cada (numero, fecha) en uso.
    $sql_usadas = "SELECT DISTINCT c.CODIGOGUIA AS CODIGOGUIA,
        g.NUMEROGUIA AS NUMEROGUIA,
        g.FECHAVUELO AS FECHAVUELO
        FROM caja_factura_finca c
        INNER JOIN guia g ON c.CODIGOGUIA = g.CODIGO
        WHERE c.CODIGOFACTURAFINCA = ".$codigo_ff."
          AND c.CODIGOGUIA IS NOT NULL";
    $res_usadas = mysqli_query($link, $sql_usadas);
    if(!$res_usadas)
        return "ERROR: No se pudo transferir";

    $total_usadas = mysqli_num_rows($res_usadas);
    $usadas       = array();
    for($i=1; $i<=$total_usadas; $i++)
        {
        $fila      = mysqli_fetch_assoc($res_usadas);
        $usadas[]  = array(
            "CODIGOGUIA" => (int)$fila["CODIGOGUIA"],
            "NUMEROGUIA" => (string)$fila["NUMEROGUIA"],
            "FECHAVUELO" => (string)$fila["FECHAVUELO"]
            );
        }

    $tocadas = 0;
    for($i=0; $i<$total_usadas; $i++)
        {
        $nueva = guia_equivalente_destino_dsft($codigo_destino, $usadas[$i]["NUMEROGUIA"],
                                               $usadas[$i]["FECHAVUELO"], $codigo_usuario);
        if($nueva <= 0)
            return "ERROR: No se pudo crear la guía ".$usadas[$i]["NUMEROGUIA"]." en el destino";

        // Repuntar solo las cajas que usaban esa guia del origen.
        $sql_rep = "UPDATE caja_factura_finca SET
            CODIGOGUIA            = ".$nueva.",
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            FECHAMODIFICACION     = NOW()
            WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
              AND CODIGOGUIA = ".$usadas[$i]["CODIGOGUIA"];
        if(!mysqli_query($link, $sql_rep))
            return "ERROR: No se pudo transferir";
        $tocadas += mysqli_affected_rows($link);
        }
    return "OK|".$tocadas;
    }

// Transfiere UNA factura a otro consolidado.
function transferir_factura_dsft($codigo_ff, $codigo_consolidado_destino, $modo, $codigo_guia_destino, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_ff      = (int)$codigo_ff;
    $codigo_destino = (int)$codigo_consolidado_destino;
    $modo           = trim((string)$modo);
    if($codigo_ff <= 0)
        return "ERROR: Factura inválida";
    if($codigo_destino <= 0)
        return "ERROR: Consolidado de destino inválido";
    if($modo != "sin_guia" && $modo != "mismas" && $modo != "guia")
        return "ERROR: Modo de transferencia inválido";

    $origen = consolidado_de_factura_dsft($codigo_ff);
    if($origen == $codigo_destino)
        return "ERROR: La factura ya está en ese consolidado";
    if(consolidado_existe_dsft($codigo_destino) == 0)
        return "ERROR: El consolidado de destino no existe";

    if(!mysqli_begin_transaction($link))
        return "ERROR: No se pudo transferir";
    $r = _transferir_factura_sin_tx($codigo_ff, $codigo_destino, $modo, $codigo_guia_destino, $codigo_usuario);
    if(substr($r, 0, 2) != "OK")
        {
        mysqli_rollback($link);
        return $r;
        }
    // El commit se verifica (#073): si falla, no se informa una transferencia
    // que no quedo hecha.
    if(!mysqli_commit($link))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo transferir";
        }

    $partes = explode("|", $r);
    return "OK|1|".(isset($partes[1]) ? $partes[1] : 0);
    }

// Transfiere TODAS las facturas de un consolidado. El origen queda vacio, NO se
// borra. Todo en una sola transaccion.
function transferir_consolidado_dsft($codigo_origen, $codigo_destino, $modo, $codigo_guia_destino, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_origen  = (int)$codigo_origen;
    $codigo_destino = (int)$codigo_destino;
    $modo           = trim((string)$modo);
    if($codigo_origen <= 0)
        return "ERROR: Consolidado de origen inválido";
    if($codigo_destino <= 0)
        return "ERROR: Consolidado de destino inválido";
    if($codigo_origen == $codigo_destino)
        return "ERROR: El origen y el destino son el mismo consolidado";
    if($modo != "sin_guia" && $modo != "mismas" && $modo != "guia")
        return "ERROR: Modo de transferencia inválido";
    if(consolidado_existe_dsft($codigo_destino) == 0)
        return "ERROR: El consolidado de destino no existe";

    $sql_ff = "SELECT CODIGO AS CODIGO FROM factura_finca
        WHERE CODIGOCONSOLIDADO = ".$codigo_origen."
        ORDER BY CODIGO";
    $res_ff = mysqli_query($link, $sql_ff);
    if(!$res_ff)
        return "ERROR: No se pudo transferir";
    $total_ff = mysqli_num_rows($res_ff);
    if($total_ff == 0)
        return "ERROR: El consolidado de origen no tiene facturas";

    $facturas = array();
    for($i=1; $i<=$total_ff; $i++)
        {
        $fila       = mysqli_fetch_assoc($res_ff);
        $facturas[] = (int)$fila["CODIGO"];
        }

    if(!mysqli_begin_transaction($link))
        return "ERROR: No se pudo transferir";
    $cajas = 0;
    for($i=0; $i<$total_ff; $i++)
        {
        $r = _transferir_factura_sin_tx($facturas[$i], $codigo_destino, $modo, $codigo_guia_destino, $codigo_usuario);
        if(substr($r, 0, 2) != "OK")
            {
            mysqli_rollback($link);
            return $r;
            }
        $partes = explode("|", $r);
        $cajas += (isset($partes[1]) ? (int)$partes[1] : 0);
        }
    if(!mysqli_commit($link))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo transferir";
        }
    return "OK|".$total_ff."|".$cajas;
    }

// Existe el consolidado (y esta activo)?
function consolidado_existe_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return 0;
    $sql = "SELECT CODIGO AS CODIGO FROM consolidado
        WHERE CODIGO = ".$codigo_consolidado."
          AND ESTADO >= 0";
    $res = mysqli_query($link, $sql);
    return ($res && mysqli_num_rows($res) > 0) ? 1 : 0;
    }

// Contenido del dialogo GUIAS: alta, filtro por fecha y la lista de las guias de
// ESTE consolidado con su cantidad de cajas.
function render_guias_consolidado_dsft($codigo_consolidado)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return '<div style="color:#88010e; font-size:12px;">Consolidado inválido</div>';

    $guias = guias_del_consolidado_dsft($codigo_consolidado);
    $total = count($guias);

    // Alta: numero + fecha de vuelo (opcional) + AGREGAR.
    $html  = '<div style="padding:0 0 8px 0; border-bottom:1px solid #ddd; margin-bottom:8px;">';
    $html .= '<div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">';
    $html .= '<input type="text" id="id_guia_numero_nueva" maxlength="15" placeholder="Número de guía" list="id_guias_sugeridas"';
    $html .= ' style="width:150px; font-size:12px;" onkeypress="return ((event.charCode >= 48 && event.charCode <= 57) || event.charCode == 45)" />';
    $html .= '<input type="text" id="id_guia_fecha_nueva" placeholder="Fecha de vuelo" readonly';
    $html .= ' style="width:120px; font-size:12px; background:#fff; cursor:pointer;" />';
    $html .= '<button type="button" class="button bg-darkRed bg-hover-red fg-white" onclick="agregar_guia_dialogo();" style="font-size:11px; padding:3px 10px;">AGREGAR</button>';
    $html .= '</div>';

    // Sugerencias de numeros ya usados: solo ayuda para escribir.
    $recientes = numeros_guia_recientes_dsft();
    $total_rec = count($recientes);
    $html .= '<datalist id="id_guias_sugeridas">';
    for($r=0; $r<$total_rec; $r++)
        $html .= '<option value="'.htmlspecialchars($recientes[$r], ENT_QUOTES, "UTF-8").'"></option>';
    $html .= '</datalist>';
    $html .= '</div>';

    // Filtro por fecha, en el cliente.
    $html .= '<div style="display:flex; align-items:center; gap:6px; margin-bottom:6px; font-size:11px; color:#666;">';
    $html .= '<span>Filtrar por rango de fechas:</span>';
    // Flatpickr en modo range, igual que el filtro del listado. Con un rango
    // activo las guias sin fecha se ocultan, porque no se puede saber si entran.
    $html .= '<input type="text" id="id_guia_fecha_filtro" placeholder="Todas las fechas" readonly';
    $html .= ' style="width:175px; font-size:11px; background:#fff; cursor:pointer;" />';
    $html .= '<a onclick="limpiar_filtro_guias();" style="cursor:pointer; color:#88010e;" title="Ver todas">';
    $html .= '<i class="icon-remove"></i></a>';
    $html .= '</div>';

    if($total == 0)
        {
        $html .= '<div style="font-size:12px; color:#888; padding:4px 0;">Este consolidado no tiene guías.</div>';
        return $html;
        }

    $html .= '<table id="id_tabla_guias" style="width:100%; border-collapse:collapse; font-size:12px;">';
    for($i=0; $i<$total; $i++)
        {
        $codigo_guia = (int)$guias[$i]["CODIGO"];
        $numero      = htmlspecialchars((string)$guias[$i]["NUMEROGUIA"], ENT_QUOTES, "UTF-8");
        $fecha       = trim((string)$guias[$i]["FECHAVUELO"]);
        $cajas       = (int)$guias[$i]["CAJAS"];
        $bg          = ($i % 2 == 0) ? "#fff" : "#f9f9f9";
        $numero_js   = texto_js_dsft((string)$guias[$i]["NUMEROGUIA"]);

        // data-fecha lo usa el filtro del cliente.
        $html .= '<tr class="fila_guia" data-fecha="'.htmlspecialchars($fecha, ENT_QUOTES, "UTF-8").'" style="background:'.$bg.';">';
        $html .= '<td style="padding:4px 6px; border:1px solid #ddd; font-weight:bold;">'.$numero.'</td>';
        if($fecha == "")
            $html .= '<td style="padding:4px 6px; border:1px solid #ddd; color:#999;">sin fecha</td>';
        else
            $html .= '<td style="padding:4px 6px; border:1px solid #ddd;">'.htmlspecialchars($fecha, ENT_QUOTES, "UTF-8").'</td>';
        $html .= '<td style="padding:4px 6px; border:1px solid #ddd; text-align:center; width:70px; color:#666;">';
        $html .= ($cajas > 0) ? $cajas.' caja'.(($cajas == 1) ? '' : 's') : '&mdash;';
        $html .= '</td>';

        // Lapiz: editar numero y fecha.
        $html .= '<td style="padding:4px 6px; border:1px solid #ddd; text-align:center; width:28px;">';
        $html .= '<a onclick="editar_guia_dialogo('.$codigo_guia.', '.$numero_js.', '.texto_js_dsft($fecha).');"';
        $html .= ' style="cursor:pointer; color:#88010e;" title="Editar número y fecha"><i class="icon-pencil"></i></a>';
        $html .= '</td>';

        // Quitar: apagado si la guia tiene cajas asignadas.
        $html .= '<td style="padding:4px 6px; border:1px solid #ddd; text-align:center; width:28px;">';
        if($cajas > 0)
            {
            $titulo = "No se puede quitar: ".$cajas." caja".(($cajas == 1) ? "" : "s")." la ".(($cajas == 1) ? "tiene" : "tienen")." asignada";
            $html .= '<i class="icon-remove" style="color:#ccc;" title="'.htmlspecialchars($titulo, ENT_QUOTES, "UTF-8").'"></i>';
            }
        else
            {
            $html .= '<a onclick="quitar_guia_dialogo('.$codigo_guia.', '.$numero_js.');"';
            $html .= ' style="cursor:pointer; color:#c62828;" title="Quitar la guía '.$numero.'"><i class="icon-remove"></i></a>';
            }
        $html .= '</td>';
        $html .= '</tr>';
        }
    $html .= '</table>';
    return $html;
    }

function quitar_guia_consolidado_dsft($codigo_consolidado, $codigo_guia)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_guia        = (int)$codigo_guia;
    if($codigo_consolidado <= 0 || $codigo_guia <= 0)
        return "Guía o consolidado inválido";

    // La guia tiene que ser de ESTE consolidado (#073). Antes se borraba el
    // registro aunque fuera de otro, y las cajas de ese otro quedaban
    // apuntando a una guia que ya no existia.
    if(guia_pertenece_consolidado_dsft($codigo_consolidado, $codigo_guia) == 0)
        return "Esa guía no pertenece a este consolidado";

    // Si alguna caja con lineas vivas de este consolidado tiene esta guia, no
    // se puede quitar: quedaria apuntando a una guia que ya no le pertenece.
    // Mismo criterio que con las medidas en uso. Solo cuentan las cajas con
    // numero que TODAVIA tienen lineas: las anotaciones sueltas (de una
    // regeneracion o de la vieja "caja 0") se limpian abajo, no bloquean.
    $sql_uso = "SELECT COUNT(DISTINCT CONCAT(d.CODIGOFACTURAFINCA, '-', d.NUMEROCAJA), COALESCE(kcf.K, 1)) AS CAJAS
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        INNER JOIN caja_factura_finca c
                ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
               AND c.NUMEROCAJA = d.NUMEROCAJA
        ".sql_union_cajas_fisicas_dsft("d", true, "consolidado", $codigo_consolidado)."
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0
          AND d.NUMEROCAJA > 0
          AND c.CODIGOGUIA = ".$codigo_guia;
    $res_uso = mysqli_query($link, $sql_uso);
    if(!$res_uso)
        return "No se pudo quitar la guía";
    $fila_uso = mysqli_fetch_assoc($res_uso);
    $cajas    = (int)$fila_uso["CAJAS"];
    if($cajas > 0)
        {
        $numero_guia = numero_guia_dsft($codigo_guia);
        if($numero_guia == "")
            $numero_guia = (string)$codigo_guia;
        return "No se puede quitar la guía ".$numero_guia.": ".$cajas." caja".(($cajas == 1) ? "" : "s")." la ".(($cajas == 1) ? "tiene" : "tienen")." asignada";
        }

    // Todo en una transaccion, para no quedar a medias:
    //   1) se borra el vinculo con este consolidado;
    //   2) las anotaciones de cajas de este consolidado que tengan la guia
    //      (sin lineas vivas, si no habria bloqueado arriba) quedan sin guia;
    //   3) el registro de la guia se borra solo si ningun otro consolidado
    //      sigue vinculado a ella, y en ese caso ninguna anotacion de caja
    //      puede quedar apuntandole.
    if(!mysqli_begin_transaction($link))
        return "No se pudo quitar la guía";

    $sql_vinculo = "DELETE FROM guia_consolidado
        WHERE CODIGOGUIA = ".$codigo_guia."
          AND CODIGOCONSOLIDADO = ".$codigo_consolidado;
    if(!mysqli_query($link, $sql_vinculo) || mysqli_affected_rows($link) < 1)
        {
        mysqli_rollback($link);
        return "No se pudo quitar la guía";
        }

    $sql_anotaciones = "UPDATE caja_factura_finca c
        INNER JOIN factura_finca ff ON ff.CODIGO = c.CODIGOFACTURAFINCA
        SET c.CODIGOGUIA = NULL,
            c.FECHAMODIFICACION = NOW()
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND c.CODIGOGUIA = ".$codigo_guia;
    if(!mysqli_query($link, $sql_anotaciones))
        {
        mysqli_rollback($link);
        return "No se pudo quitar la guía";
        }

    $sql_otros = "SELECT COUNT(*) AS OTROS
        FROM guia_consolidado
        WHERE CODIGOGUIA = ".$codigo_guia;
    $res_otros = mysqli_query($link, $sql_otros);
    if(!$res_otros)
        {
        mysqli_rollback($link);
        return "No se pudo quitar la guía";
        }
    $fila_otros = mysqli_fetch_assoc($res_otros);
    if((int)$fila_otros["OTROS"] == 0)
        {
        $sql_resto = "UPDATE caja_factura_finca SET
            CODIGOGUIA        = NULL,
            FECHAMODIFICACION = NOW()
            WHERE CODIGOGUIA = ".$codigo_guia;
        $sql_guia  = "DELETE FROM guia WHERE CODIGO = ".$codigo_guia;
        if(!mysqli_query($link, $sql_resto) || !mysqli_query($link, $sql_guia))
            {
            mysqli_rollback($link);
            return "No se pudo quitar la guía";
            }
        }

    if(!mysqli_commit($link))
        {
        mysqli_rollback($link);
        return "No se pudo quitar la guía";
        }
    return "OK";
    }

// ----------------------------------------------------------------------------
// PACKING POR GUIA (seccion al pie de los datos del consolidado)
//
// Reunion del 29 sep, punto 8: el packing se genera por guia y dentro del
// consolidado. Salen solo las cajas de ESE consolidado que tienen ESA guia
// (caja_factura_finca.CODIGOGUIA); las cajas sin guia no salen en ningun
// packing.
//   Etapa 1 (#070): la seccion. Etapa 2 (#071): el bus genera el Excel y el
//   PDF (generar_packing_guia_dsft, mas abajo junto al Excel del consolidado)
//   y cada generacion queda en packing_guia. ultimos_packings_consolidado_dsft()
//   trae el ultimo de cada guia, celda_ultimo_packing_dsft() lo dibuja (fecha,
//   usuario e iconos para descargar) y las guias borradas que tenian un
//   packing aparecen en gris.
// Caja: el mismo criterio del #064 (el par factura + NUMEROCAJA de las lineas
// vivas, ESTADO >= 0, de las facturas del consolidado), igual que las
// columnas E y G del listado y las cajas del dialogo GUIAS.
// ----------------------------------------------------------------------------

// Guias del consolidado con sus cajas, y las cajas que no salen en ningun
// packing. Dos consultas: las guias (por fecha de vuelo y numero, las sin
// fecha al final, igual que el dialogo GUIAS) y las cajas vivas agrupadas por
// su guia. Cada caja tiene a lo sumo una fila en caja_factura_finca (UNIQUE
// factura + caja), asi que cae en un solo grupo y COUNT(DISTINCT factura,
// caja) no se infla. Una linea sin numero de caja (NUMEROCAJA vacio o 0) no
// es caja y no sale en ningun packing (#073): se cuentan aparte, en SINCAJA,
// para avisarlo.
// Devuelve array(
//   "GUIAS"   => array(1 => array("CODIGO", "NUMEROGUIA", "FECHAVUELO", "CAJAS"), 2 => ...),
//   "CAJAS"   => total de cajas con numero del consolidado,
//   "SINCAJA" => lineas vivas sin numero de caja,
//   "SINGUIA" => cajas sin guia (sin fila en caja_factura_finca o con
//                CODIGOGUIA vacio: las mismas que cuenta la columna G),
//   "AJENAS"  => cajas con una guia que no es de este consolidado. No deberia
//                pasar (las guias son propias de cada consolidado y quitar o
//                transferir una factura limpia o reapunta sus guias), pero si
//                pasa con datos viejos, la seccion lo avisa en vez de esconder
//                esas cajas.
// ) o false si falla una consulta.
function datos_packing_guias_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $datos = array("GUIAS" => array(), "CAJAS" => 0, "SINGUIA" => 0, "AJENAS" => 0, "SINCAJA" => 0);
    if($codigo_consolidado <= 0)
        return $datos;

    $sql_guias = "SELECT
        g.CODIGO AS CODIGO,
        g.NUMEROGUIA AS NUMEROGUIA,
        g.FECHAVUELO AS FECHAVUELO
        FROM guia_consolidado gc
        INNER JOIN guia g ON gc.CODIGOGUIA = g.CODIGO
        WHERE gc.CODIGOCONSOLIDADO = ".$codigo_consolidado."
        ORDER BY g.FECHAVUELO IS NULL, g.FECHAVUELO, g.NUMEROGUIA";
    $resultado_guias = mysqli_query($link, $sql_guias);
    if(!$resultado_guias)
        return false;

    $sql_cajas = "SELECT
        c.CODIGOGUIA AS CODIGOGUIA,
        COUNT(DISTINCT d.CODIGOFACTURAFINCA, d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS CAJAS
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        LEFT JOIN caja_factura_finca c
               ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
              AND c.NUMEROCAJA = d.NUMEROCAJA
        ".sql_union_cajas_fisicas_dsft("d", true, "consolidado", $codigo_consolidado)."
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0
          AND d.NUMEROCAJA > 0
        GROUP BY c.CODIGOGUIA";
    $resultado_cajas = mysqli_query($link, $sql_cajas);
    if(!$resultado_cajas)
        return false;

    $sql_sin_caja = "SELECT
        COUNT(*) AS LINEAS
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0
          AND COALESCE(d.NUMEROCAJA, 0) <= 0";
    $resultado_sin_caja = mysqli_query($link, $sql_sin_caja);
    if(!$resultado_sin_caja || mysqli_num_rows($resultado_sin_caja) == 0)
        return false;
    $fila_sin_caja    = mysqli_fetch_assoc($resultado_sin_caja);
    $datos["SINCAJA"] = (int)$fila_sin_caja["LINEAS"];

    // Cajas por guia, en memoria. El grupo NULL (sin fila o sin guia) y el
    // grupo 0 son cajas sin guia: con guia = CODIGOGUIA > 0, como en la G.
    $cajas_por_guia = array();
    $numero_grupos  = mysqli_num_rows($resultado_cajas);
    for($i=1; $i<=$numero_grupos; $i++)
        {
        $fila        = mysqli_fetch_assoc($resultado_cajas);
        $cajas       = (int)$fila["CAJAS"];
        $codigo_guia = (int)$fila["CODIGOGUIA"];
        $datos["CAJAS"] += $cajas;
        if($codigo_guia > 0)
            $cajas_por_guia[$codigo_guia] = $cajas;
        else
            $datos["SINGUIA"] += $cajas;
        }

    $cajas_con_guia_propia = 0;
    $numero_guias          = mysqli_num_rows($resultado_guias);
    for($i=1; $i<=$numero_guias; $i++)
        {
        $fila        = mysqli_fetch_assoc($resultado_guias);
        $codigo_guia = (int)$fila["CODIGO"];
        $cajas       = isset($cajas_por_guia[$codigo_guia]) ? $cajas_por_guia[$codigo_guia] : 0;
        $cajas_con_guia_propia += $cajas;
        $datos["GUIAS"][$i] = array(
            "CODIGO"     => $codigo_guia,
            "NUMEROGUIA" => (string)$fila["NUMEROGUIA"],
            "FECHAVUELO" => (string)$fila["FECHAVUELO"],
            "CAJAS"      => $cajas
            );
        }

    $datos["AJENAS"] = $datos["CAJAS"] - $datos["SINGUIA"] - $cajas_con_guia_propia;
    if($datos["AJENAS"] < 0)
        $datos["AJENAS"] = 0;
    return $datos;
    }

// Ultimo packing generado de cada guia del consolidado (packing_guia, #071).
// Hay un registro por generacion: el ultimo es el CODIGO mas alto de cada
// guia. Indexado por CODIGOGUIA; si la guia quedo en NULL, por "N" + numero.
// No trae las columnas de archivo, solo si estan (EXCEL y PDF, 1 o 0). La
// fecha se graba con NOW() en la conexion de la consola, que funciones.php ya
// deja en la hora de Ecuador (SET time_zone): se muestra tal cual. Antes se
// restaban 5 horas y salia 5 horas antes (#073). Cada entrada:
// CODIGO, CODIGOGUIA, NUMEROGUIA y FECHAVUELO (copiados al generar: sirven
// para mostrar en gris las guias ya borradas que tenian un packing, que no
// vienen en datos_packing_guias_dsft), TOTALCAJAS, FECHA (aaaa-mm-dd hh:mm),
// USUARIO (username), EXCEL y PDF. Si la consulta falla (por ejemplo, sin la
// tabla todavia), la seccion queda como sin packings.
function ultimos_packings_consolidado_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $packings           = array();
    if($codigo_consolidado <= 0)
        return $packings;

    $sql = "SELECT
        p.CODIGO AS CODIGO,
        p.CODIGOGUIA AS CODIGOGUIA,
        p.NUMEROGUIA AS NUMEROGUIA,
        p.FECHAVUELO AS FECHAVUELO,
        p.TOTALCAJAS AS TOTALCAJAS,
        DATE_FORMAT(p.FECHAREGISTRO, '%Y-%m-%d %H:%i') AS FECHA,
        u.username_usuario AS USUARIO,
        IF(p.ARCHIVOXLSX IS NULL, 0, 1) AS EXCEL,
        IF(p.ARCHIVOPDF IS NULL, 0, 1) AS PDF
        FROM packing_guia p
        LEFT JOIN usuario u ON p.CODIGOUSUARIOREGISTRA = u.codigo_usuario
        WHERE p.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND p.ESTADO >= 0
          AND p.CODIGO IN (SELECT MAX(p2.CODIGO)
                           FROM packing_guia p2
                           WHERE p2.CODIGOCONSOLIDADO = ".$codigo_consolidado."
                             AND p2.ESTADO >= 0
                           GROUP BY p2.CODIGOGUIA, IF(p2.CODIGOGUIA IS NULL, p2.NUMEROGUIA, ''))
        ORDER BY p.NUMEROGUIA, p.CODIGO";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return $packings;

    $numero_filas = mysqli_num_rows($resultado);
    for($i=1; $i<=$numero_filas; $i++)
        {
        $fila        = mysqli_fetch_assoc($resultado);
        $codigo_guia = (int)$fila["CODIGOGUIA"];
        $clave       = ($codigo_guia > 0) ? $codigo_guia : "N".$fila["NUMEROGUIA"];
        $packings[$clave] = array(
            "CODIGO"     => (int)$fila["CODIGO"],
            "CODIGOGUIA" => $codigo_guia,
            "NUMEROGUIA" => (string)$fila["NUMEROGUIA"],
            "FECHAVUELO" => (string)$fila["FECHAVUELO"],
            "TOTALCAJAS" => (int)$fila["TOTALCAJAS"],
            "FECHA"      => (string)$fila["FECHA"],
            "USUARIO"    => (string)$fila["USUARIO"],
            "EXCEL"      => (int)$fila["EXCEL"],
            "PDF"        => (int)$fila["PDF"]
            );
        }
    // #082: title del sobre (ultimo envio por correo de cada packing).
    $claves  = array_keys($packings);
    $codigos = array();
    for($i=1; $i<=count($claves); $i++)
        {
        $codigos[] = $packings[$claves[$i-1]]["CODIGO"];
        }
    $titulos = titulos_envio_correo_dsft("PACKING", "CODIGOPACKING", $codigos);
    for($i=1; $i<=count($claves); $i++)
        {
        $codigo = $packings[$claves[$i-1]]["CODIGO"];
        $packings[$claves[$i-1]]["TITULOCORREO"] = isset($titulos[$codigo]) ? $titulos[$codigo] : "Enviar por correo";
        }
    return $packings;
    }

// Celda ULTIMO PACKING de una guia. Sin packing: "Sin generar". Con packing:
// fecha y hora (Ecuador) y usuario, con el title "N cajas", y los iconos del
// Excel guardado (se descarga) y del PDF guardado (se abre en una pestana
// nueva: enlace con target _blank), con los colores del menu de formato. Si
// ese archivo no esta (por ejemplo, si la conversion a PDF fallo), su icono
// queda en gris y sin accion.
function celda_ultimo_packing_dsft($packing)
    {
    if(!is_array($packing) || !isset($packing["CODIGO"]) || (int)$packing["CODIGO"] <= 0)
        return '<span style="color:#999;">Sin generar</span>';

    $codigo_packing = (int)$packing["CODIGO"];
    $cajas          = isset($packing["TOTALCAJAS"]) ? (int)$packing["TOTALCAJAS"] : 0;
    $titulo         = ($cajas == 1) ? "1 caja" : $cajas." cajas";
    $fecha          = htmlspecialchars((string)(isset($packing["FECHA"]) ? $packing["FECHA"] : ""), ENT_QUOTES, "UTF-8");
    $usuario        = trim((string)(isset($packing["USUARIO"]) ? $packing["USUARIO"] : ""));
    $usuario        = ($usuario == "") ? "&mdash;" : htmlspecialchars($usuario, ENT_QUOTES, "UTF-8");

    // Fecha y usuario pueden quedar en dos renglones: la tabla tiene que entrar
    // en el ancho del panel de datos.
    $html = '<span title="'.$titulo.'" style="font-size:11px;">'
        .'<span style="white-space:nowrap;">'.$fecha.'</span> '
        .'<span style="white-space:nowrap;">&middot; '.$usuario.'</span>'
        .'</span>';
    if(isset($packing["EXCEL"]) && (int)$packing["EXCEL"] == 1)
        $html .= ' <a onclick="descargar_packing_guia('.$codigo_packing.', \'xlsx\', this);" style="cursor:pointer; color:#2e7d32;" title="Descargar el Excel"><i class="icon-file-excel"></i></a>';
    else
        $html .= ' <i class="icon-file-excel" style="color:#ccc;" title="Sin Excel"></i>';
    if(isset($packing["PDF"]) && (int)$packing["PDF"] == 1)
        $html .= ' <a href="funciones_ajax.php?funcion=descargar_packing_guia_dsft&amp;parametro1='.$codigo_packing.'&amp;parametro2=pdf" target="_blank" style="color:#88010e;" title="Abrir el PDF"><i class="icon-file-pdf"></i></a>';
    else
        $html .= ' <i class="icon-file-pdf" style="color:#ccc;" title="Sin PDF: no se pudo generar"></i>';
    // #082: sobre para enviar el PDF por correo (gris sin PDF). El clic lo
    // maneja la consola (delegado, con el codigo en data-codigo).
    if(isset($packing["PDF"]) && (int)$packing["PDF"] == 1)
        {
        $titulo_correo = isset($packing["TITULOCORREO"]) ? $packing["TITULOCORREO"] : "Enviar por correo";
        $html .= ' <a class="enviar_packing_correo" data-codigo="'.$codigo_packing.'" style="cursor:pointer; color:#155a60;" title="'.htmlspecialchars($titulo_correo, ENT_QUOTES, "UTF-8").'"><i class="icon-mail"></i></a>';
        }
    else
        $html .= ' <i class="icon-mail" style="color:#ccc;" title="Sin PDF: no se puede enviar por correo"></i>';
    return $html;
    }

// HTML de la seccion a partir de sus datos (datos_packing_guias_dsft) y de los
// ultimos packings (ultimos_packings_consolidado_dsft). Va aparte de la
// consulta para poder probar las filas de la etapa 2 sin tabla de packings.
// Tabla con el estilo de las tablas chicas del sistema (dialogos GUIAS y
// MEDIDAS): bordes #ddd y filas alternadas, con encabezado crimson.
function seccion_packing_guias_dsft($codigo_consolidado, $datos, $packings)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    if(!is_array($packings))
        $packings = array();
    $estilo_celda = 'padding:3px 6px; border:1px solid #ddd;';
    $estilo_th    = 'padding:3px 6px; font-size:11px; text-align:left;';

    $html  = '<div style="margin-top:12px; padding-top:8px; border-top:1px solid #e0e0e0;">';
    $html .= '<div style="font-size:12px; font-weight:bold; color:#88010e; margin-bottom:6px;">PACKING POR GUÍA</div>';
    if(!is_array($datos))
        {
        $html .= '<div style="font-size:12px; color:#88010e;">No se pudo cargar el packing por guía</div>';
        $html .= '</div>';
        return $html;
        }

    // Una fila por guia del consolidado, en el orden de datos_packing_guias_dsft.
    $filas       = "";
    $guias_vivas = array();
    $total_guias = count($datos["GUIAS"]);
    for($i=1; $i<=$total_guias; $i++)
        {
        $guia        = $datos["GUIAS"][$i];
        $codigo_guia = (int)$guia["CODIGO"];
        $numero      = htmlspecialchars((string)$guia["NUMEROGUIA"], ENT_QUOTES, "UTF-8");
        $fecha       = trim((string)$guia["FECHAVUELO"]);
        $cajas       = (int)$guia["CAJAS"];
        $packing     = isset($packings[$codigo_guia]) ? $packings[$codigo_guia] : null;
        $fondo       = ($i % 2 == 1) ? "#fff" : "#f9f9f9";
        $guias_vivas[$codigo_guia] = 1;

        $filas .= '<tr style="background:'.$fondo.';">';
        $filas .= '<td style="'.$estilo_celda.' font-weight:bold; white-space:nowrap;">'.$numero.'</td>';
        if($fecha == "")
            $filas .= '<td style="'.$estilo_celda.' color:#999; white-space:nowrap;">sin fecha</td>';
        else
            $filas .= '<td style="'.$estilo_celda.' white-space:nowrap;">'.htmlspecialchars($fecha, ENT_QUOTES, "UTF-8").'</td>';
        $filas .= '<td style="'.$estilo_celda.' text-align:center;'.(($cajas == 0) ? ' color:#999;' : '').'">'.$cajas.'</td>';
        $filas .= '<td style="'.$estilo_celda.'">'.celda_ultimo_packing_dsft($packing).'</td>';
        // Bus: naranja como estaba en el listado. Sin cajas, gris y sin accion
        // (no habria nada que poner en el packing).
        $filas .= '<td style="'.$estilo_celda.' text-align:center;">';
        if($cajas > 0)
            {
            $filas .= '<a class="icono_packing" id="id_bus_packing_'.$codigo_guia.'"'
                .' onclick="toggle_menu_packing(this, '.$codigo_consolidado.', '.$codigo_guia.');"'
                .' style="cursor:pointer; color:#d4890e;" title="Generar packing de la guía '.$numero.'"><i class="icon-bus"></i></a>';
            }
        else
            {
            $filas .= '<i class="icon-bus" style="color:#ccc;" title="Esta guía no tiene cajas"></i>';
            }
        $filas .= '</td>';
        $filas .= '</tr>';
        }

    // Etapa 2: guias ya borradas que tenian un packing generado. Van al final,
    // en gris, con su ultimo packing para poder descargarlo; sin cajas y sin
    // bus, porque la guia ya no existe. En la etapa 1 no hay packings y no
    // aparece ninguna.
    $codigos_packing = array_keys($packings);
    $total_packings  = count($codigos_packing);
    for($p=1; $p<=$total_packings; $p++)
        {
        $codigo_guia = (int)$codigos_packing[$p-1];
        if(isset($guias_vivas[$codigo_guia]))
            continue;
        $packing = $packings[$codigos_packing[$p-1]];
        $numero  = htmlspecialchars((string)(isset($packing["NUMEROGUIA"]) ? $packing["NUMEROGUIA"] : ""), ENT_QUOTES, "UTF-8");
        $fecha   = trim((string)(isset($packing["FECHAVUELO"]) ? $packing["FECHAVUELO"] : ""));
        $filas .= '<tr style="background:#f4f4f4; color:#999;" title="Guía borrada: queda su último packing">';
        // "(borrada)" puede bajar de renglon, para que la tabla entre en el panel.
        $filas .= '<td style="'.$estilo_celda.'"><span style="white-space:nowrap;">'.$numero.'</span> <span style="font-size:11px; white-space:nowrap;">(borrada)</span></td>';
        $filas .= '<td style="'.$estilo_celda.' white-space:nowrap;">'.(($fecha == "") ? 'sin fecha' : htmlspecialchars($fecha, ENT_QUOTES, "UTF-8")).'</td>';
        $filas .= '<td style="'.$estilo_celda.' text-align:center;">&mdash;</td>';
        $filas .= '<td style="'.$estilo_celda.'">'.celda_ultimo_packing_dsft($packing).'</td>';
        $filas .= '<td style="'.$estilo_celda.' text-align:center;"><i class="icon-bus" style="color:#ccc;" title="Guía borrada"></i></td>';
        $filas .= '</tr>';
        }

    // Cajas que no salen en ningun packing. Los avisos van ARRIBA de la tabla,
    // justo debajo del titulo, para que se vean siempre: con muchas guias la
    // tabla pasa el borde del panel de datos, que tiene alto fijo y las barras
    // de desplazamiento ocultas.
    $sin_guia = (int)$datos["SINGUIA"];
    if($sin_guia > 0)
        {
        $texto = ($sin_guia == 1) ? "1 caja sin guía: no sale en ningún packing" : $sin_guia." cajas sin guía: no salen en ningún packing";
        $html .= '<div style="margin-bottom:6px; font-size:12px; color:#c62828;">&#9888; '.$texto.'</div>';
        }
    // Lineas sin numero de caja (#073): no son cajas de ninguna guia.
    $sin_caja = isset($datos["SINCAJA"]) ? (int)$datos["SINCAJA"] : 0;
    if($sin_caja > 0)
        {
        $texto = ($sin_caja == 1) ? "1 línea sin número de caja: no sale en ningún packing" : $sin_caja." líneas sin número de caja: no salen en ningún packing";
        $html .= '<div style="margin-bottom:6px; font-size:12px; color:#c62828;">&#9888; '.$texto.'</div>';
        }
    $ajenas = (int)$datos["AJENAS"];
    if($ajenas > 0)
        {
        $texto = ($ajenas == 1) ? "1 caja con una guía de otro consolidado: no sale en ningún packing" : $ajenas." cajas con una guía de otro consolidado: no salen en ningún packing";
        $html .= '<div style="margin-bottom:6px; font-size:12px; color:#c62828;">&#9888; '.$texto.'</div>';
        }

    if($filas != "")
        {
        $html .= '<table style="width:100%; border-collapse:collapse; font-size:12px;">';
        $html .= '<tr style="background:#970202; color:#fff;">';
        $html .= '<th style="'.$estilo_th.'">GUÍA</th>';
        $html .= '<th style="'.$estilo_th.' width:76px;">VUELO</th>';
        $html .= '<th style="'.$estilo_th.' width:46px; text-align:center;">CAJAS</th>';
        $html .= '<th style="'.$estilo_th.'">ÚLTIMO PACKING</th>';
        $html .= '<th style="'.$estilo_th.' width:26px;"></th>';
        $html .= '</tr>';
        $html .= $filas;
        $html .= '</table>';
        }
    if($total_guias == 0)
        $html .= '<div style="font-size:12px; color:#888; padding:4px 0;">Este consolidado no tiene guías. Agréguelas con el botón GUÍAS.</div>';
    $html .= '</div>';
    return $html;
    }

// AJAX: HTML de la seccion PACKING POR GUIA del consolidado abierto. La consola
// la pide con cargar_packing_guias() y la oculta cuando no hay un consolidado
// abierto y grabado.
function render_packing_guias_dsft($codigo_consolidado)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return "";
    $datos    = datos_packing_guias_dsft($codigo_consolidado);
    $packings = ultimos_packings_consolidado_dsft($codigo_consolidado);
    return seccion_packing_guias_dsft($codigo_consolidado, $datos, $packings);
    }

// Retorna el HTML de la lista de guias asociadas a un consolidado: badges con
// el NUMEROGUIA y boton X para quitar.
function lista_guias_consolidado_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return "";

    $sql = "SELECT g.CODIGO, g.NUMEROGUIA
        FROM guia_consolidado gc
        INNER JOIN guia g ON gc.CODIGOGUIA = g.CODIGO
        WHERE gc.CODIGOCONSOLIDADO = ".$codigo_consolidado."
        ORDER BY g.NUMEROGUIA";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return '<div style="color:#88010e; font-size:11px;">No se pudieron cargar las guías</div>';

    $numero = mysqli_num_rows($resultado);
    if($numero == 0)
        return '<div style="font-size:12px; color:#888; padding:4px 0;">Sin guias asignadas</div>';
  
    // Tabla de 3 columnas: cada celda contiene un badge a ancho completo.
    $html = '<table style="width:100%; border-collapse:collapse;">';
    $col  = 0;
    for($i=1; $i<=$numero; $i++)
        {
        $f       = mysqli_fetch_assoc($resultado);
        $cg      = (int)$f["CODIGO"];
        $numguia = htmlspecialchars((string)$f["NUMEROGUIA"], ENT_QUOTES, 'UTF-8');

        if($col == 0)
            $html .= '<tr>';
 
        $html .= '<td style="padding:2px 3px;">';
        $html .= '<span class="badge_guia" style="display:inline-block; background:#f2f2f2; border:1px solid #ccc; border-radius:4px; padding:1px 4px; font-size:10px; width:100%; box-sizing:border-box; text-align:center;">';
        $html .= $numguia;
        $html .= ' <a onclick="quitar_guia_consolidado('.$cg.');" style="cursor:pointer; color:#88010e; margin-left:4px; font-weight:bold;" title="Quitar guia">&times;</a>';
        $html .= '</span>';
        $html .= '</td>';

        $col++;
        if($col >= 3)
            {
            $html .= '</tr>';
            $col = 0;
            }
        }
    // Si la ultima fila quedo incompleta, rellenar con celdas vacias.
    if($col > 0)
        {
        for($j=$col; $j<3; $j++)
            $html .= '<td></td>';
        $html .= '</tr>';
        }
    $html .= '</table>';
    return $html;
    }


// ============================================================================
// TIPO DE PRODUCTO - consola nueva (_dsft). CRUD con borrado logico (ESTADO=-1).
// ============================================================================

// Helper interno para indicador de ordenamiento (triangulo ASC/DESC).
function _ind_orden_tipo_producto($campo, $orden_valido, $direccion_valida)
    {
    if($orden_valido != $campo)
        return "";
    return ($direccion_valida == "ASC") ? " &#9650;" : " &#9660;";
    }

// Lista el grid de tipos de producto (HTML completo: thead + tbody + total).
function lista_tipo_producto_dsft($campo_orden = "NOMBRE", $direccion_orden = "ASC")
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Validar campo y direccion contra lista blanca.
    $campos_permitidos = array(1=>"CODIGO", 2=>"NOMBRE", 3=>"NOMBREINGLES", 4=>"ESTADO");
    $total_campos = count($campos_permitidos);
    $orden_valido = "NOMBRE";
    for($c=1; $c<=$total_campos; $c++)
        {
        if($campos_permitidos[$c] == $campo_orden)
            {
            $orden_valido = $campo_orden;
            break;
            }
        }
    $direccion_valida = ($direccion_orden == "DESC") ? "DESC" : "ASC";

    $sql = "SELECT CODIGO, NOMBRE, NOMBREINGLES, NOMBRERUSO, ESTADO
        FROM tipo_producto
        WHERE ESTADO >= 0
        ORDER BY ".$orden_valido." ".$direccion_valida;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return '<div style="padding: 10px; color: #88010e;">Error SQL: '.htmlspecialchars(mysqli_error($link)).'</div>';
    $numero = mysqli_num_rows($resultado);

    $arreglo = array();
    for($i=1; $i<=$numero; $i++)
        {
        $fila = mysqli_fetch_array($resultado);
        $arreglo[$i]['CODIGO']       = $fila['CODIGO'];
        $arreglo[$i]['NOMBRE']       = $fila['NOMBRE'];
        $arreglo[$i]['NOMBREINGLES'] = $fila['NOMBREINGLES'];
        $arreglo[$i]['NOMBRERUSO']   = $fila['NOMBRERUSO'];
        $arreglo[$i]['ESTADO']       = $fila['ESTADO'];
        }

    // Indicadores de ordenamiento por columna.
    $ind_codigo = _ind_orden_tipo_producto("CODIGO",       $orden_valido, $direccion_valida);
    $ind_nombre = _ind_orden_tipo_producto("NOMBRE",       $orden_valido, $direccion_valida);
    $ind_ingles = _ind_orden_tipo_producto("NOMBREINGLES", $orden_valido, $direccion_valida);
    $ind_estado = _ind_orden_tipo_producto("ESTADO",       $orden_valido, $direccion_valida);

    $html  = '<table class="grid_tipos">';
    $html .= '<thead><tr>';
    $html .= '<th style="width: 7%; cursor: pointer;" onclick="ordenar_por(\'CODIGO\')">COD'.$ind_codigo.'</th>';
    $html .= '<th style="width: 30%; cursor: pointer;" onclick="ordenar_por(\'NOMBRE\')">NOMBRE'.$ind_nombre.'</th>';
    $html .= '<th style="width: 26%; cursor: pointer;" onclick="ordenar_por(\'NOMBREINGLES\')">INGLES'.$ind_ingles.'</th>';
    $html .= '<th style="width: 20%;">RUSO</th>';
    $html .= '<th style="width: 8%; cursor: pointer;" onclick="ordenar_por(\'ESTADO\')">EST'.$ind_estado.'</th>';
    $html .= '<th style="width: 9%;">OPC</th>';
    $html .= '</tr></thead>';
    $html .= '<tbody>';

    for($i=1; $i<=$numero; $i++)
        {
        $codigo = (int)$arreglo[$i]['CODIGO'];
        $nombre = htmlspecialchars((string)$arreglo[$i]['NOMBRE'], ENT_QUOTES, 'UTF-8');
        $ingles = htmlspecialchars((string)$arreglo[$i]['NOMBREINGLES'], ENT_QUOTES, 'UTF-8');
        $ruso   = htmlspecialchars((string)$arreglo[$i]['NOMBRERUSO'], ENT_QUOTES, 'UTF-8');
        $estado_n = (int)$arreglo[$i]['ESTADO'];
        if($estado_n == 1)
            $estado_label = '<span style="color: #2e7d32; font-weight: bold;">ACT</span>';
        else
            $estado_label = '<span style="color: #888;">INA</span>';

        $html .= '<tr class="grupo_tipo" id="id_grupo_tipo_'.$codigo.'">';
        $html .= '<td class="td_centro">'.$codigo.'</td>';
        $html .= '<td title="'.$nombre.'" onclick="devuelve_tipo_producto('.$codigo.');"><strong>'.$nombre.'</strong></td>';
        $html .= '<td title="'.$ingles.'" onclick="devuelve_tipo_producto('.$codigo.');">'.$ingles.'</td>';
        $html .= '<td title="'.$ruso.'" onclick="devuelve_tipo_producto('.$codigo.');">'.$ruso.'</td>';
        $html .= '<td class="td_centro">'.$estado_label.'</td>';
        $html .= '<td class="td_opc">';
        $html .= '<a href="javascript: devuelve_tipo_producto('.$codigo.');" title="Editar"><i class="icon-pencil fg-brown"></i></a>';
        $html .= '<a href="javascript: elimina_tipo_producto('.$codigo.');" title="Eliminar"><i class="icon-cancel fg-darkRed"></i></a>';
        $html .= '</td>';
        $html .= '</tr>';
        }

    $html .= '</tbody></table>';
    $html .= '<div style="text-align: right; font-size: 11px; color: #666; padding: 5px;">Total: '.$numero.' registros</div>';
    return $html;
    }

// Devuelve un tipo de producto como JSON para llenar el formulario.
function devuelve_tipo_producto_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo == 0)
        return json_encode(array("ERROR" => "Codigo invalido"));

    $sql = "SELECT CODIGO, NOMBRE, NOMBREINGLES, NOMBRERUSO, OBSERVACIONES, ESTADO
        FROM tipo_producto
        WHERE CODIGO = ".$codigo;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return json_encode(array("ERROR" => "Tipo de producto no encontrado"));

    $fila = mysqli_fetch_array($resultado);
    $respuesta = array();
    $respuesta['CODIGO']        = $fila['CODIGO'];
    $respuesta['NOMBRE']        = $fila['NOMBRE'];
    $respuesta['NOMBREINGLES']  = $fila['NOMBREINGLES'];
    $respuesta['NOMBRERUSO']    = $fila['NOMBRERUSO'];
    $respuesta['OBSERVACIONES'] = $fila['OBSERVACIONES'];
    $respuesta['ESTADO']        = $fila['ESTADO'];

    return json_encode($respuesta, JSON_UNESCAPED_UNICODE);
    }

// INSERT si $codigo == 0, UPDATE si > 0. Valida NOMBRE obligatorio y unico.
// Retorna "OK|CODIGO" en exito, o mensaje de error.
function grabar_tipo_producto_dsft($codigo, $nombre, $nombre_ingles, $nombre_ruso, $observaciones, $estado, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Validacion: NOMBRE obligatorio (identica al JS).
    $nombre = strtoupper(trim((string)$nombre));
    if($nombre == "")
        return "Por favor ingrese el NOMBRE del tipo de producto";

    $codigo         = (int)$codigo;
    $codigo_usuario = (int)$codigo_usuario;
    $estado         = (int)$estado;

    // Escape de strings (sobrescribir misma variable).
    $nombre        = mysqli_real_escape_string($link, $nombre);
    $nombre_ingles = mysqli_real_escape_string($link, strtoupper(trim((string)$nombre_ingles)));
    $nombre_ruso   = mysqli_real_escape_string($link, trim((string)$nombre_ruso));
    $observaciones = mysqli_real_escape_string($link, strtoupper(trim((string)$observaciones)));

    // Validacion: NOMBRE unico (la columna es UNIQUE; chequear todos los registros
    // excluyendo el actual si es edicion).
    $sql_dup = "SELECT CODIGO
        FROM tipo_producto
        WHERE NOMBRE = '".$nombre."'";
    if($codigo > 0)
        $sql_dup .= " AND CODIGO <> ".$codigo;
    $res_dup = mysqli_query($link, $sql_dup);
    if($res_dup && mysqli_num_rows($res_dup) > 0)
        return "Ya existe un tipo de producto con el NOMBRE '".$nombre."'";

    if($codigo == 0)
        {
        $sql = "INSERT INTO tipo_producto (
            NOMBRE, NOMBREINGLES, NOMBRERUSO, OBSERVACIONES,
            ESTADO, CODIGOUSUARIOREGISTRA, FECHAREGISTRO
        ) VALUES (
            '".$nombre."', '".$nombre_ingles."', '".$nombre_ruso."', '".$observaciones."',
            ".$estado.", ".$codigo_usuario.", NOW()
        )";
        $r = mysqli_query($link, $sql);
        if(!$r)
            return "Error SQL: ".mysqli_error($link);
        $codigo_final = mysqli_insert_id($link);
        }
    else
        {
        $sql = "UPDATE tipo_producto SET
            NOMBRE                = '".$nombre."',
            NOMBREINGLES          = '".$nombre_ingles."',
            NOMBRERUSO            = '".$nombre_ruso."',
            OBSERVACIONES         = '".$observaciones."',
            ESTADO                = ".$estado.",
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            FECHAMODIFICACION     = NOW()
            WHERE CODIGO = ".$codigo;
        $r = mysqli_query($link, $sql);
        if(!$r)
            return "Error SQL: ".mysqli_error($link);
        $codigo_final = $codigo;
        }

    return "OK|".$codigo_final;
    }

// Eliminacion logica: ESTADO = -1. NO hace DELETE fisico.
function elimina_tipo_producto_dsft($codigo, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo         = (int)$codigo;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo == 0)
        return "Codigo invalido";

    $sql = "UPDATE tipo_producto SET
        ESTADO                = -1,
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO = ".$codigo;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }


// ============================================================================
// TIPO DE COBRO - consola nueva (_dsft). CRUD con borrado logico (ESTADO=-1).
// ============================================================================

// Helper interno para indicador de ordenamiento (triangulo ASC/DESC).
function _ind_orden_tipo_cobro($campo, $orden_valido, $direccion_valida)
    {
    if($orden_valido != $campo)
        return "";
    return ($direccion_valida == "ASC") ? " &#9650;" : " &#9660;";
    }

// Lista el grid de tipos de cobro (HTML completo: thead + tbody + total).
function lista_tipo_cobro_dsft($campo_orden = "NOMBRE", $direccion_orden = "ASC")
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Validar campo y direccion contra lista blanca.
    $campos_permitidos = array(1=>"CODIGO", 2=>"NOMBRE", 3=>"NOMBREINGLES", 4=>"ESTADO");
    $total_campos = count($campos_permitidos);
    $orden_valido = "NOMBRE";
    for($c=1; $c<=$total_campos; $c++)
        {
        if($campos_permitidos[$c] == $campo_orden)
            {
            $orden_valido = $campo_orden;
            break;
            }
        }
    $direccion_valida = ($direccion_orden == "DESC") ? "DESC" : "ASC";

    $sql = "SELECT CODIGO, NOMBRE, NOMBREINGLES, ESTADO
        FROM tipo_cobro
        WHERE ESTADO >= 0
        ORDER BY ".$orden_valido." ".$direccion_valida;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return '<div style="padding: 10px; color: #88010e;">Error SQL: '.htmlspecialchars(mysqli_error($link)).'</div>';
    $numero = mysqli_num_rows($resultado);

    $arreglo = array();
    for($i=1; $i<=$numero; $i++)
        {
        $fila = mysqli_fetch_array($resultado);
        $arreglo[$i]['CODIGO']       = $fila['CODIGO'];
        $arreglo[$i]['NOMBRE']       = $fila['NOMBRE'];
        $arreglo[$i]['NOMBREINGLES'] = $fila['NOMBREINGLES'];
        $arreglo[$i]['ESTADO']       = $fila['ESTADO'];
        }

    // Indicadores de ordenamiento por columna.
    $ind_codigo = _ind_orden_tipo_cobro("CODIGO",       $orden_valido, $direccion_valida);
    $ind_nombre = _ind_orden_tipo_cobro("NOMBRE",       $orden_valido, $direccion_valida);
    $ind_ingles = _ind_orden_tipo_cobro("NOMBREINGLES", $orden_valido, $direccion_valida);
    $ind_estado = _ind_orden_tipo_cobro("ESTADO",       $orden_valido, $direccion_valida);

    $html  = '<table class="grid_tipos">';
    $html .= '<thead><tr>';
    $html .= '<th style="width: 8%; cursor: pointer;" onclick="ordenar_por(\'CODIGO\')">COD'.$ind_codigo.'</th>';
    $html .= '<th style="width: 42%; cursor: pointer;" onclick="ordenar_por(\'NOMBRE\')">NOMBRE'.$ind_nombre.'</th>';
    $html .= '<th style="width: 30%; cursor: pointer;" onclick="ordenar_por(\'NOMBREINGLES\')">INGLES'.$ind_ingles.'</th>';
    $html .= '<th style="width: 8%; cursor: pointer;" onclick="ordenar_por(\'ESTADO\')">EST'.$ind_estado.'</th>';
    $html .= '<th style="width: 12%;">OPC</th>';
    $html .= '</tr></thead>';
    $html .= '<tbody>';

    for($i=1; $i<=$numero; $i++)
        {
        $codigo = (int)$arreglo[$i]['CODIGO'];
        $nombre = htmlspecialchars((string)$arreglo[$i]['NOMBRE'], ENT_QUOTES, 'UTF-8');
        $ingles = htmlspecialchars((string)$arreglo[$i]['NOMBREINGLES'], ENT_QUOTES, 'UTF-8');
        $estado_n = (int)$arreglo[$i]['ESTADO'];
        if($estado_n == 1)
            $estado_label = '<span style="color: #2e7d32; font-weight: bold;">ACT</span>';
        else
            $estado_label = '<span style="color: #888;">INA</span>';

        $html .= '<tr class="grupo_tipo" id="id_grupo_tipo_'.$codigo.'">';
        $html .= '<td class="td_centro">'.$codigo.'</td>';
        $html .= '<td title="'.$nombre.'" onclick="devuelve_tipo_cobro('.$codigo.');"><strong>'.$nombre.'</strong></td>';
        $html .= '<td title="'.$ingles.'" onclick="devuelve_tipo_cobro('.$codigo.');">'.$ingles.'</td>';
        $html .= '<td class="td_centro">'.$estado_label.'</td>';
        $html .= '<td class="td_opc">';
        $html .= '<a href="javascript: devuelve_tipo_cobro('.$codigo.');" title="Editar"><i class="icon-pencil fg-brown"></i></a>';
        $html .= '<a href="javascript: elimina_tipo_cobro('.$codigo.');" title="Eliminar"><i class="icon-cancel fg-darkRed"></i></a>';
        $html .= '</td>';
        $html .= '</tr>';
        }

    $html .= '</tbody></table>';
    $html .= '<div style="text-align: right; font-size: 11px; color: #666; padding: 5px;">Total: '.$numero.' registros</div>';
    return $html;
    }

// Devuelve un tipo de cobro como JSON para llenar el formulario.
function devuelve_tipo_cobro_dsft($codigo)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo == 0)
        return json_encode(array("ERROR" => "Codigo invalido"));

    $sql = "SELECT CODIGO, NOMBRE, NOMBREINGLES, NOMBRERUSO, OBSERVACIONES, ESTADO
        FROM tipo_cobro
        WHERE CODIGO = ".$codigo;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return json_encode(array("ERROR" => "Tipo de cobro no encontrado"));

    $fila = mysqli_fetch_array($resultado);
    $respuesta = array();
    $respuesta['CODIGO']        = $fila['CODIGO'];
    $respuesta['NOMBRE']        = $fila['NOMBRE'];
    $respuesta['NOMBREINGLES']  = $fila['NOMBREINGLES'];
    $respuesta['NOMBRERUSO']    = $fila['NOMBRERUSO'];
    $respuesta['OBSERVACIONES'] = $fila['OBSERVACIONES'];
    $respuesta['ESTADO']        = $fila['ESTADO'];

    return json_encode($respuesta, JSON_UNESCAPED_UNICODE);
    }

// INSERT si $codigo == 0, UPDATE si > 0. Valida NOMBRE obligatorio y unico.
// Retorna "OK|CODIGO" en exito, o mensaje de error.
function grabar_tipo_cobro_dsft($codigo, $nombre, $nombre_ingles, $nombre_ruso, $observaciones, $estado, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // Validacion: NOMBRE obligatorio (identica al JS).
    $nombre = strtoupper(trim((string)$nombre));
    if($nombre == "")
        return "Por favor ingrese el NOMBRE del tipo de cobro";

    $codigo         = (int)$codigo;
    $codigo_usuario = (int)$codigo_usuario;
    $estado         = (int)$estado;

    // Escape de strings (sobrescribir misma variable).
    $nombre        = mysqli_real_escape_string($link, $nombre);
    $nombre_ingles = mysqli_real_escape_string($link, strtoupper(trim((string)$nombre_ingles)));
    $nombre_ruso   = mysqli_real_escape_string($link, trim((string)$nombre_ruso));
    $observaciones = mysqli_real_escape_string($link, strtoupper(trim((string)$observaciones)));

    // Validacion: NOMBRE unico (la columna es UNIQUE; chequear todos los registros
    // excluyendo el actual si es edicion).
    $sql_dup = "SELECT CODIGO
        FROM tipo_cobro
        WHERE NOMBRE = '".$nombre."'";
    if($codigo > 0)
        $sql_dup .= " AND CODIGO <> ".$codigo;
    $res_dup = mysqli_query($link, $sql_dup);
    if($res_dup && mysqli_num_rows($res_dup) > 0)
        return "Ya existe un tipo de cobro con el NOMBRE '".$nombre."'";

    if($codigo == 0)
        {
        $sql = "INSERT INTO tipo_cobro (
            NOMBRE, NOMBREINGLES, NOMBRERUSO, OBSERVACIONES,
            ESTADO, CODIGOUSUARIOREGISTRA, FECHAREGISTRO
        ) VALUES (
            '".$nombre."', '".$nombre_ingles."', '".$nombre_ruso."', '".$observaciones."',
            ".$estado.", ".$codigo_usuario.", NOW()
        )";
        $r = mysqli_query($link, $sql);
        if(!$r)
            return "Error SQL: ".mysqli_error($link);
        $codigo_final = mysqli_insert_id($link);
        }
    else
        {
        $sql = "UPDATE tipo_cobro SET
            NOMBRE                = '".$nombre."',
            NOMBREINGLES          = '".$nombre_ingles."',
            NOMBRERUSO            = '".$nombre_ruso."',
            OBSERVACIONES         = '".$observaciones."',
            ESTADO                = ".$estado.",
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            FECHAMODIFICACION     = NOW()
            WHERE CODIGO = ".$codigo;
        $r = mysqli_query($link, $sql);
        if(!$r)
            return "Error SQL: ".mysqli_error($link);
        $codigo_final = $codigo;
        }

    return "OK|".$codigo_final;
    }

// Eliminacion logica: ESTADO = -1. NO hace DELETE fisico.
function elimina_tipo_cobro_dsft($codigo, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo         = (int)$codigo;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo == 0)
        return "Codigo invalido";

    $sql = "UPDATE tipo_cobro SET
        ESTADO                = -1,
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO = ".$codigo;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "Error SQL: ".mysqli_error($link);
    return "OK";
    }


// ============================================================================
// EXCEL DEL CONSOLIDADO (PhpSpreadsheet). Endpoint de DESCARGA: no hace echo en
// el camino feliz, manda headers de xlsx y escribe a php://output. Se llama
// desde el dispatch con exit() inmediato.
// NOTA: PhpSpreadsheet vive en el server (SiteGround); en local no esta. Los
// "use" no van dentro de funcion: se usan nombres de clase completos.
// El armado esta repartido en funciones que usa tambien el packing por guia
// (#071): datos de cabecera, columnas, cabecera de la hoja, secciones por
// producto, cierre de la hoja (fondo blanco, rellenos y area de impresion) y
// el PDF por Google Drive.
// ============================================================================

// Cabecera del consolidado para sus Excel (consolidado y packing por guia).
// Nombres de columna REALES: MAYUSCULAS en consolidado/marcacion; pais es
// tabla legacy con minusculas. Devuelve la fila, o null si no existe.
function datos_cabecera_excel_consolidado_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    $sql_cons = "SELECT c.CODIGO AS CODIGO,
        c.FECHACONSOLIDADO AS FECHACONSOLIDADO,
        c.CODIGOCLIENTE AS CODIGOCLIENTE,
        m.NOMBREMARCACION AS MARCACION,
        p.nombre_pais AS PAIS
        FROM consolidado c
        LEFT JOIN marcacion m ON c.CODIGOMARCACION = m.CODIGO
        LEFT JOIN pais p ON c.CODIGOPAIS = p.codigo_pais
        WHERE c.CODIGO = ".$codigo_consolidado;
    $res_cons = mysqli_query($link, $sql_cons);
    if(!$res_cons || mysqli_num_rows($res_cons) == 0)
        return null;
    return mysqli_fetch_assoc($res_cons);
    }

// Titulo en ingles de cada seccion, segun el nombre del producto (BD).
function titulos_producto_excel_dsft()
    {
    return array(
        'ROSA' => 'ROSES', 'CLAVEL' => 'CARNATIONS',
        'GYPSOPHILA' => 'GYPSOPHILA', 'GYPSO' => 'GYPSOPHILA',
        'HIDRANGEA' => 'HYDRANGEAS', 'ALSTROEMERIA' => 'ALSTROEMERIA',
        'CARNATION' => 'CARNATIONS', 'SPRAY' => 'SPRAY ROSES',
        'ROSA SPRAY' => 'SPRAY ROSES', 'CLAVEL SPRAY' => 'SPRAY CARNATIONS'
        );
    }

// Anchos y letras de las columnas: A=FB, B=FARM, C=VARIETY, una por cada
// medida desde D y, si van precios, ST PRICE y TOTAL inmediatamente despues de
// la ultima medida (sus letras dependen de cuantas medidas haya: con 12
// medidas eran P y Q, con 14 son R y S). ULTIMA es la ultima columna de la
// tabla: se usa en los rangos de estilo, el fondo blanco y el area de
// impresion. Sin precios, PRECIO y TOTAL quedan vacios.
function columnas_excel_consolidado_dsft($sheet, $total_cms, $con_precios)
    {
    $indice_primera_cm = 4;
    $columnas = array("PRECIO" => "", "TOTAL" => "", "ULTIMA" => "C");

    $sheet->getColumnDimension('A')->setWidth(5);
    $sheet->getColumnDimension('B')->setWidth(22);
    $sheet->getColumnDimension('C')->setWidth(22);
    $col_letra = 'D';
    for($c=1; $c<=$total_cms; $c++)
        {
        $sheet->getColumnDimension($col_letra)->setWidth(7);
        $col_letra++;
        }

    if($con_precios)
        {
        $columnas["PRECIO"] = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($indice_primera_cm + $total_cms);
        $columnas["TOTAL"]  = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($indice_primera_cm + $total_cms + 1);
        $columnas["ULTIMA"] = $columnas["TOTAL"];
        $sheet->getColumnDimension($columnas["PRECIO"])->setWidth(9);
        $sheet->getColumnDimension($columnas["TOTAL"])->setWidth(10);
        }
    else if($total_cms > 0)
        {
        $columnas["ULTIMA"] = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($indice_primera_cm + $total_cms - 1);
        }
    return $columnas;
    }

// Cabecera de la hoja (filas 1 a 7): titulos en D y valores en G, y los datos
// de la empresa en la columna A. Despues deja Arial 10 como fuente general del
// documento, en ese orden, igual que siempre. $cabecera: INVOICE, SHIPDATE,
// CUSTOMER, ADRESS, LABEL, AWB y AWBTEXTO (true = el AWB va como texto
// explicito, para que un numero de guia solo con digitos no se vea en
// notacion cientifica).
function cabecera_excel_consolidado_dsft($spreadsheet, $sheet, $cabecera)
    {
    $sheet->setCellValue('D1', 'INVOICE NUM:');
    $sheet->setCellValue('G1', $cabecera["INVOICE"]);
    $sheet->getStyle('D1')->getFont()->setBold(true);

    $sheet->setCellValue('D2', 'SHIP DATE:');
    $sheet->setCellValue('G2', $cabecera["SHIPDATE"]);
    $sheet->getStyle('D2')->getFont()->setBold(true);

    $sheet->setCellValue('D3', 'CUSTOMER NAME:');
    $sheet->setCellValue('G3', $cabecera["CUSTOMER"]);
    $sheet->getStyle('D3')->getFont()->setBold(true);

    $sheet->setCellValue('D4', 'ADRESS:');
    $sheet->setCellValue('G4', $cabecera["ADRESS"]);
    $sheet->getStyle('D4')->getFont()->setBold(true);

    $sheet->setCellValue('A5', 'DIVA FLOREX S.A.S.  RUC 1793189840001');
    $sheet->setCellValue('D5', 'LABEL:');
    $sheet->setCellValue('G5', $cabecera["LABEL"]);
    $sheet->getStyle('D5')->getFont()->setBold(true);

    $sheet->setCellValue('A6', 'Av. 6 de Diciembre N34-155 Dpt 84, Quito, Ecuador');
    $sheet->setCellValue('D6', 'AWB NUMBER:');
    if($cabecera["AWBTEXTO"])
        $sheet->setCellValueExplicit('G6', (string)$cabecera["AWB"], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    else
        $sheet->setCellValue('G6', $cabecera["AWB"]);
    $sheet->getStyle('D6')->getFont()->setBold(true);

    $sheet->setCellValue('A7', 'Phone number: +593999135857, +59326010256');

    // Fuente general del documento.
    $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
    }

// Secciones por producto desde $fila_actual: titulo, encabezado crimson, una
// fila por linea y la fila TOTAL gris, con 2 filas de aire entre secciones.
// $grupos: array(1 => array("TITULO" => ..., "LINEAS" => array(0 => linea,
// ...)), 2 => ...). Cada linea trae FB ("" o la fraccion de full box), PIEZA
// (1 si cuenta como caja), FINCA, VARIEDAD, LARGO, TALLOSTOTAL y, si van
// precios, PRECIOUNITARIO y PRECIOTOTAL. Que linea lleva el FB lo decide quien
// llama. $columnas sale de columnas_excel_consolidado_dsft: sin PRECIO no van
// ST PRICE ni TOTAL. Devuelve la fila siguiente (FILA), el resumen de cada
// seccion (RESUMEN: PRODUCTO, FULLES, PIEZAS, TALLOS, con los de las lineas
// sin medida, y COSTO) y las filas con
// relleno de color (RELLENOS), que el fondo blanco pisa y hay que volver a
// pintar al cerrar la hoja.
// El total de FB de cada seccion va como numero exacto, mostrado con 2
// decimales (1.25, 2.00): asi suma igual que las lineas.
function secciones_excel_consolidado_dsft($sheet, $grupos, $cms, $columnas, $fila_actual)
    {
    $indice_primera_cm = 4;
    $total_cms         = count($cms);
    $col_precio        = $columnas["PRECIO"];
    $col_total         = $columnas["TOTAL"];
    $col_ultima        = $columnas["ULTIMA"];
    $con_precios       = ($col_precio != "");
    $resumen_grupos    = array();
    $filas_con_relleno = array();

    $total_grupos = count($grupos);
    for($g=1; $g<=$total_grupos; $g++)
        {
        $titulo       = $grupos[$g]["TITULO"];
        $lineas       = $grupos[$g]["LINEAS"];
        $total_lineas = count($lineas);

        // Titulo del grupo.
        $sheet->setCellValue('A'.$fila_actual, $titulo);
        $sheet->getStyle('A'.$fila_actual)->getFont()->setBold(true)->setSize(11);
        $fila_actual++;

        // Header de columnas.
        $headers = array('FB', 'FARM', 'VARIETY');
        for($c=1; $c<=$total_cms; $c++)
            $headers[] = $cms[$c-1].'cm';
        if($con_precios)
            {
            $headers[] = 'ST PRICE';
            $headers[] = 'TOTAL';
            }
        $col           = 'A';
        $total_headers = count($headers);
        for($h=1; $h<=$total_headers; $h++)
            {
            $sheet->setCellValue($col.$fila_actual, $headers[$h-1]);
            $col++;
            }

        // Estilo header: fondo crimson, texto blanco, centrado, bold.
        $sheet->getStyle('A'.$fila_actual.':'.$col_ultima.$fila_actual)->applyFromArray(
            array(
            'font'      => array('bold' => true, 'color' => array('rgb' => 'FFFFFF'), 'size' => 9),
            'fill'      => array('fillType' => 'solid', 'startColor' => array('rgb' => '88010E')),
            'alignment' => array('horizontal' => 'center')
            ));
        $filas_con_relleno[] = array('FILA' => $fila_actual, 'COLUMNA' => $col_ultima, 'COLOR' => '88010E');
        $fila_actual++;

        // Acumuladores de la seccion (para la fila TOTAL). Los de cm van por la
        // posicion de la medida en $cms (0, 1, ...), como array_search.
        $total_fb        = 0;
        $total_cms_grupo = array();
        for($tc=1; $tc<=$total_cms; $tc++)
            $total_cms_grupo[$tc-1] = 0;
        $total_costo_grupo  = 0;
        $total_tallos_grupo = 0;
        $total_piezas_grupo = 0;

        // Datos.
        for($l=1; $l<=$total_lineas; $l++)
            {
            $lin    = $lineas[$l-1];
            $largo  = ($lin["LARGO"] !== null) ? (int)$lin["LARGO"] : null;
            $tallos = ($lin["TALLOSTOTAL"] !== null) ? (int)$lin["TALLOSTOTAL"] : null;
            $fb     = $lin["FB"];
            // PIEZA: 0, 1 o las cajas fisicas de una caja con rango (#089).
            $total_piezas_grupo += (int)$lin["PIEZA"];

            $sheet->setCellValue('A'.$fila_actual, $fb);
            $sheet->setCellValue('B'.$fila_actual, strtoupper((string)$lin["FINCA"]));
            $sheet->setCellValue('C'.$fila_actual, strtoupper((string)$lin["VARIEDAD"]));

            // Columnas cm (una por medida, desde D) segun el LARGO de la linea.
            if($largo !== null && $tallos !== null)
                {
                $idx_cm = array_search($largo, $cms);
                if($idx_cm !== false)
                    {
                    $col_cm = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($indice_primera_cm + $idx_cm);
                    $sheet->setCellValue($col_cm.$fila_actual, $tallos);
                    }
                }

            if($con_precios)
                {
                if($lin["PRECIOUNITARIO"] !== null)
                    $sheet->setCellValue($col_precio.$fila_actual, (float)$lin["PRECIOUNITARIO"]);
                if($lin["PRECIOTOTAL"] !== null)
                    $sheet->setCellValue($col_total.$fila_actual, (float)$lin["PRECIOTOTAL"]);
                // Formato numerico en ST PRICE y TOTAL (numeros crudos para que Excel sume).
                $sheet->getStyle($col_precio.$fila_actual.':'.$col_ultima.$fila_actual)->getNumberFormat()->setFormatCode('#,##0.00');
                }

            // Acumular totales de la seccion. Los tallos de una linea sin medida
            // (LARGO vacio o 0) no tienen columna, pero suman en los tallos del
            // producto y en TOTAL STEMS, igual que en el invoice (#073).
            if($fb !== "")
                $total_fb += (float)$fb;
            if($tallos !== null)
                {
                if($largo !== null && $largo > 0)
                    {
                    $idx_cm = array_search($largo, $cms);
                    if($idx_cm !== false)
                        $total_cms_grupo[$idx_cm] += $tallos;
                    }
                $total_tallos_grupo += $tallos;
                }
            if($con_precios && $lin["PRECIOTOTAL"] !== null)
                $total_costo_grupo += (float)$lin["PRECIOTOTAL"];

            // Bordes finos + alineacion + tamano.
            $sheet->getStyle('A'.$fila_actual.':'.$col_ultima.$fila_actual)->applyFromArray(
                array('borders' => array('allBorders' => array(
                    'borderStyle' => 'thin', 'color' => array('rgb' => 'CCCCCC')
                    ))));
            $sheet->getStyle('A'.$fila_actual)->getAlignment()->setHorizontal('center');
            $sheet->getStyle('D'.$fila_actual.':'.$col_ultima.$fila_actual)->getAlignment()->setHorizontal('right');
            $sheet->getStyle('A'.$fila_actual.':'.$col_ultima.$fila_actual)->getFont()->setSize(9);

            $fila_actual++;
            }

        // Fila TOTAL de la seccion.
        $sheet->setCellValue('A'.$fila_actual, 'TOTAL');
        $sheet->setCellValue('B'.$fila_actual, $total_fb);
        $sheet->getStyle('B'.$fila_actual)->getNumberFormat()->setFormatCode('0.00');
        for($tc=1; $tc<=$total_cms; $tc++)
            {
            $col_cm = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($indice_primera_cm + $tc - 1);
            if($total_cms_grupo[$tc-1] > 0)
                $sheet->setCellValue($col_cm.$fila_actual, $total_cms_grupo[$tc-1]);
            }
        if($con_precios)
            {
            $sheet->setCellValue($col_total.$fila_actual, $total_costo_grupo);
            $sheet->getStyle($col_total.$fila_actual)->getNumberFormat()->setFormatCode('#,##0.00');
            }

        // Estilo: bold, borde superior medio, fondo gris claro.
        $sheet->getStyle('A'.$fila_actual.':'.$col_ultima.$fila_actual)->applyFromArray(
            array(
            'font'    => array('bold' => true, 'size' => 9),
            'borders' => array('top' => array(
                'borderStyle' => 'medium',
                'color'       => array('rgb' => '333333')
                )),
            'fill'    => array('fillType' => 'solid',
                'startColor' => array('rgb' => 'F0F0F0'))
            ));
        $filas_con_relleno[] = array('FILA' => $fila_actual, 'COLUMNA' => $col_ultima, 'COLOR' => 'F0F0F0');

        // Totales de la seccion para el resumen de quien llama.
        $resumen_grupos[] = array(
            'PRODUCTO' => $titulo,
            'FULLES'   => $total_fb,
            'PIEZAS'   => $total_piezas_grupo,
            'TALLOS'   => $total_tallos_grupo,
            'COSTO'    => $total_costo_grupo
            );

        $fila_actual++;

        // Espacio entre secciones.
        $fila_actual += 2;
        }

    return array("FILA" => $fila_actual, "RESUMEN" => $resumen_grupos, "RELLENOS" => $filas_con_relleno);
    }

// Cierre de la hoja: borra las filas vacias despues del contenido (si no,
// Google Drive genera paginas en blanco al exportar a PDF), pinta el fondo
// blanco SOLO en el rango con datos (no en toda la hoja), vuelve a pintar las
// filas de color, que el blanco pisa (el texto y los bordes sobreviven porque
// el fill solo toca el relleno), y fija el area de impresion a un ancho de
// pagina.
function cerrar_hoja_excel_dsft($sheet, $col_ultima, $ultima_fila, $filas_con_relleno)
    {
    $max_fila_hoja = $sheet->getHighestRow();
    if($max_fila_hoja > $ultima_fila)
        {
        $sheet->removeRow($ultima_fila + 1, $max_fila_hoja - $ultima_fila);
        }

    $sheet->getStyle('A1:'.$col_ultima.$ultima_fila)->getFill()
        ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
        ->getStartColor()->setRGB('FFFFFF');

    // Este bloque tiene que correr SIEMPRE DESPUES del fondo blanco.
    $total_con_relleno = count($filas_con_relleno);
    for($fr=1; $fr<=$total_con_relleno; $fr++)
        {
        $relleno = $filas_con_relleno[$fr-1];
        $sheet->getStyle('A'.$relleno['FILA'].':'.$relleno['COLUMNA'].$relleno['FILA'])->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB($relleno['COLOR']);
        }

    // Forzar dimensiones de impresion.
    $sheet->getPageSetup()->setPrintArea('A1:'.$col_ultima.$ultima_fila);
    $sheet->getPageSetup()->setFitToWidth(1);
    $sheet->getPageSetup()->setFitToHeight(0);
    }

// ============================================================================
// GOOGLE (#082): credenciales y cliente HTTP comunes del envio de correos y del
// PDF por Drive (pdf_desde_xlsx_drive_dsft). La extraccion de correos no los
// usa: sigue con lo suyo.
// ============================================================================

// Rutas del client_secret y del token de Google: las mismas de la extraccion
// de correos (un solo token para leer, enviar y Drive). En las pruebas locales
// se pueden apuntar a otra carpeta definiendo la constante
// DSFT_CREDENCIALES_GOOGLE_PRUEBA; en el servidor no se define.
function rutas_credenciales_google_dsft()
    {
    if(defined('DSFT_CREDENCIALES_GOOGLE_PRUEBA'))
        return array(
            "SECRETO" => DSFT_CREDENCIALES_GOOGLE_PRUEBA."/client_secret.json",
            "TOKEN"   => DSFT_CREDENCIALES_GOOGLE_PRUEBA."/token.json"
            );
    return array(
        "SECRETO" => '/home/u154-6g3keph3vtcn/credenciales_correos/client_secret.json',
        "TOKEN"   => '/home/u154-6g3keph3vtcn/credenciales_correos/token.json'
        );
    }

// true solo en las pruebas locales: Google simulado (un manejador HTTP de
// prueba en $GLOBALS['dsft_manejador_http_google_prueba']). En el servidor
// nunca se define.
function google_simulado_dsft()
    {
    return isset($GLOBALS['dsft_manejador_http_google_prueba']) && is_callable($GLOBALS['dsft_manejador_http_google_prueba']);
    }

// Cliente HTTP de las llamadas a Google, con los mismos tiempos de la
// extraccion (#073): sin ellos una conexion colgada deja la llamada esperando
// para siempre. Mismas opciones que el cliente por defecto (base_uri y
// http_errors false). En las pruebas, con el manejador simulado.
function cliente_http_google_dsft($client)
    {
    $opciones = array(
        'base_uri'        => $client->getConfig('base_path'),
        'http_errors'     => false,
        'connect_timeout' => 30,
        'timeout'         => 180
        );
    if(google_simulado_dsft())
        $opciones['handler'] = \GuzzleHttp\HandlerStack::create($GLOBALS['dsft_manejador_http_google_prueba']);
    return new \GuzzleHttp\Client($opciones);
    }

// PDF de un .xlsx por Google Drive: lo sube convertido a Google Sheet, lo
// exporta como PDF y lo borra de Drive (tambien si algo falla a mitad de
// camino). Es el camino del PDF del consolidado y del packing por guia. El
// .xlsx local no se toca: lo borra quien llama. Si el PDF salio pero no se
// pudo borrar el temporal de Drive, igual devuelve el PDF y lo anota en el log
// de PHP.
// Devuelve array("OK" => true, "PDF" => binario) o array("OK" => false,
// "ERROR" => texto de la excepcion). Ese texto no es para la usuaria: el
// consolidado lo muestra como siempre y el packing da un aviso propio.
function pdf_desde_xlsx_drive_dsft($ruta_xlsx, $nombre_drive)
    {
    $rutas        = rutas_credenciales_google_dsft();
    $ruta_secreto = $rutas["SECRETO"];
    $ruta_token   = $rutas["TOKEN"];
    $drive        = null;
    $file_id      = null;
    try
        {
        if(!file_exists($ruta_secreto) || !file_exists($ruta_token))
            throw new \Exception("No se encontraron las credenciales de Google Drive");

        // Cliente Google con el token existente.
        $client = new \Google\Client();
        $client->setAuthConfig($ruta_secreto);
        $token_json = file_get_contents($ruta_token);
        $token_data = json_decode($token_json, true);
        $client->setAccessToken($token_data);
        // Solo en las pruebas locales (#082): Google simulado.
        if(google_simulado_dsft())
            $client->setHttpClient(cliente_http_google_dsft($client));

        // Refrescar el token si expiro (preservando el refresh_token).
        if($client->isAccessTokenExpired())
            {
            $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
            $new_token = $client->getAccessToken();
            $new_token['refresh_token'] = $token_data['refresh_token'];
            file_put_contents($ruta_token, json_encode($new_token));
            }

        $drive = new \Google\Service\Drive($client);

        // Subir el xlsx a Drive convirtiendolo a Google Sheet.
        $file_metadata = new \Google\Service\Drive\DriveFile();
        $file_metadata->setName($nombre_drive);
        $file_metadata->setMimeType('application/vnd.google-apps.spreadsheet');

        $contenido_xlsx = file_get_contents($ruta_xlsx);
        $uploaded = $drive->files->create($file_metadata, array(
            'data'       => $contenido_xlsx,
            'mimeType'   => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'uploadType' => 'multipart',
            'fields'     => 'id'
            ));
        $file_id = $uploaded->id;

        // Exportar como PDF y borrar el archivo temporal de Drive.
        $pdf_content = $drive->files->export($file_id, 'application/pdf', array(
            'alt' => 'media'
            ));
        $pdf_body = $pdf_content->getBody()->getContents();
        // El PDF ya esta: si falla el borrado del temporal de Drive, se anota
        // en el log y se devuelve igual (#073: antes se perdia el PDF).
        try
            {
            $drive->files->delete($file_id);
            }
        catch(\Throwable $e_borrar)
            {
            error_log("pdf_desde_xlsx_drive_dsft: no se pudo borrar de Drive el temporal ".$file_id." (".$nombre_drive."): ".$e_borrar->getMessage());
            }
        return array("OK" => true, "PDF" => $pdf_body, "ERROR" => "");
        }
    catch(\Throwable $e)
        {
        // Intentar borrar de Drive si alcanzo a subirse.
        if($drive !== null && $file_id !== null)
            {
            try
                {
                $drive->files->delete($file_id);
                }
            catch(\Throwable $e2)
                {
                }
            }
        return array("OK" => false, "PDF" => "", "ERROR" => $e->getMessage());
        }
    }

function generar_consolidado_dsft($codigo_consolidado, $formato = "xlsx")
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    $formato            = strtolower(trim((string)$formato));

    require_once __DIR__ . '/vendor/autoload.php';

    // 1) Cabecera del consolidado.
    $cons = datos_cabecera_excel_consolidado_dsft($codigo_consolidado);
    if($cons === null)
        {
        echo "Consolidado no encontrado";
        return;
        }

    // Guias (AWBs) del consolidado.
    $sql_guias = "SELECT g.NUMEROGUIA AS NUMEROGUIA
        FROM guia_consolidado gc
        INNER JOIN guia g ON gc.CODIGOGUIA = g.CODIGO
        WHERE gc.CODIGOCONSOLIDADO = ".$codigo_consolidado;
    $res_guias   = mysqli_query($link, $sql_guias);
    $awbs        = array();
    $total_guias = ($res_guias) ? mysqli_num_rows($res_guias) : 0;
    for($gi=1; $gi<=$total_guias; $gi++)
        {
        $fg     = mysqli_fetch_assoc($res_guias);
        $awbs[] = $fg["NUMEROGUIA"];
        }
    $awb_str = implode(", ", $awbs);

    // 2) Detalle de todas las facturas del consolidado, agrupado por PRODUCTO.
    // ORDENGRUPO viene de tipo_producto.CAMPOE1 (ROSAS=1, SPRAY=2, CLAVEL=3...),
    // 99 si el PRODUCTO no matchea ningun tipo o si su tipo no tiene orden
    // configurado (CAMPOE1 vacio o 0, NULLIF: antes el 0 lo ponia primero). Se usa un SUBQUERY con MIN (no un
    // JOIN) para NO multiplicar lineas cuando un PRODUCTO matchea varios tipos.
    $sql_det = "SELECT
        d.CODIGO, d.CODIGOFACTURAFINCA, d.NUMEROCAJA, d.TIPOCAJA,
        d.PRODUCTO, d.VARIEDAD, d.LARGO, d.TALLOSTOTAL,
        d.PRECIOUNITARIO, d.PRECIOTOTAL,
        ff.FINCA,
        COALESCE((
            SELECT MIN(NULLIF(tp.CAMPOE1, 0))
            FROM tipo_producto tp
            WHERE UPPER(TRIM(tp.NOMBRE)) = UPPER(TRIM(d.PRODUCTO))
               OR UPPER(TRIM(tp.NOMBREINGLES)) = UPPER(TRIM(d.PRODUCTO))
               OR UPPER(TRIM(tp.NOMBRE)) LIKE CONCAT(UPPER(TRIM(d.PRODUCTO)), '%')
               OR UPPER(TRIM(tp.NOMBREINGLES)) LIKE CONCAT(UPPER(TRIM(d.PRODUCTO)), '%')
        ), 99) AS ORDENGRUPO,
        ".sql_cajas_fisicas_dsft("pcf")." AS CAJASFISICAS
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        ".sql_union_cajas_fisicas_dsft("d", false, "consolidado", $codigo_consolidado)."
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0
        ORDER BY ORDENGRUPO, d.PRODUCTO, ff.FINCA, d.CODIGOFACTURAFINCA, d.NUMEROCAJA, d.INDICELINEA, d.CODIGO";
    $res_det   = mysqli_query($link, $sql_det);
    $total_det = ($res_det) ? mysqli_num_rows($res_det) : 0;

    // Agrupar por PRODUCTO (sin foreach: por clave indexada).
    $grupos = array();
    for($di=1; $di<=$total_det; $di++)
        {
        $fila = mysqli_fetch_assoc($res_det);
        $prod = strtoupper(trim((string)$fila["PRODUCTO"]));
        if($prod == "")
            $prod = "OTRO";
        if(!isset($grupos[$prod]))
            $grupos[$prod] = array();
        $grupos[$prod][] = $fila;
        }

    // Secciones para secciones_excel_consolidado_dsft, con el titulo en ingles
    // y el FB de cada linea, como en el packing: la primera linea de cada caja
    // lleva la fraccion de full box segun su tipo de caja y cuenta como pieza,
    // una sola vez en todo el Excel. Una caja mixta (lineas de dos productos)
    // lleva su FB en la primera seccion donde aparece, en el orden en que se
    // muestran. La caja es la factura + el numero de caja: dos facturas de la
    // misma finca (o dos fincas seguidas) pueden traer el mismo numero de caja,
    // y cada una lleva su FB. La consulta ordena por factura dentro de la
    // finca, para que sus lineas no se mezclen. Las lineas sin numero de caja
    // de una factura cuentan como una caja.
    $titulos_producto = titulos_producto_excel_dsft();
    $grupos_excel     = array();
    $cajas_vistas     = array();
    $keys_grupos      = array_keys($grupos);
    $total_grupos     = count($keys_grupos);
    for($g=1; $g<=$total_grupos; $g++)
        {
        $nombre_grupo  = $keys_grupos[$g-1];
        $lineas        = $grupos[$nombre_grupo];
        $total_lineas  = count($lineas);
        for($l=1; $l<=$total_lineas; $l++)
            {
            $clave_caja = (int)$lineas[$l-1]["CODIGOFACTURAFINCA"]."-".(int)$lineas[$l-1]["NUMEROCAJA"];
            $lineas[$l-1]["FB"]    = "";
            $lineas[$l-1]["PIEZA"] = 0;
            if(!isset($cajas_vistas[$clave_caja]))
                {
                // #089: una caja con rango ("4-11") vale por todas sus cajas:
                // el FB es la fraccion por las cajas fisicas, y son N piezas.
                $cajas_fisicas = (int)$lineas[$l-1]["CAJASFISICAS"];
                $fraccion      = _fb_por_tipo_caja_fc($lineas[$l-1]["TIPOCAJA"]) * $cajas_fisicas;
                if($fraccion > 0)
                    $lineas[$l-1]["FB"] = $fraccion;
                $lineas[$l-1]["PIEZA"] = $cajas_fisicas;
                $cajas_vistas[$clave_caja] = 1;
                }
            }
        $grupos_excel[$g] = array(
            "TITULO" => isset($titulos_producto[$nombre_grupo]) ? $titulos_producto[$nombre_grupo] : strtoupper($nombre_grupo),
            "LINEAS" => $lineas
            );
        }

    // 3) Construir el Excel.
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet       = $spreadsheet->getActiveSheet();

    // NOTA: el fondo blanco NO se aplica como estilo por defecto de toda la hoja
    // porque eso marca todas las celdas como "usadas" y Google Drive genera
    // paginas en blanco al exportar a PDF. Se aplica al final solo al rango real.

    $sheet->setTitle('Consolidado');

    $cms      = lista_cms_dsft($codigo_consolidado);
    $columnas = columnas_excel_consolidado_dsft($sheet, count($cms), true);

    // --- HEADER (filas 1-7) ---
    cabecera_excel_consolidado_dsft($spreadsheet, $sheet, array(
        "INVOICE"  => $codigo_consolidado,
        "SHIPDATE" => $cons["FECHACONSOLIDADO"],
        "CUSTOMER" => strtoupper((string)$cons["MARCACION"]),
        "ADRESS"   => strtoupper((string)$cons["PAIS"]),
        "LABEL"    => strtoupper((string)$cons["MARCACION"]),
        "AWB"      => $awb_str,
        "AWBTEXTO" => false
        ));

    // --- SECCIONES POR PRODUCTO ---
    $secciones         = secciones_excel_consolidado_dsft($sheet, $grupos_excel, $cms, $columnas, 9);
    $fila_actual       = $secciones["FILA"];
    $resumen_grupos    = $secciones["RESUMEN"];
    $filas_con_relleno = $secciones["RELLENOS"];

    // --- TABLA RESUMEN (al final, tras 2 filas en blanco) ---
    $fila_actual += 3;

    // Header con merge: PRODUCTO(A:C) #FULLES(D:E) #PIEZAS(F:G) #TALLOS(H:I) COSTO(J:K).
    $sheet->mergeCells('A'.$fila_actual.':C'.$fila_actual);
    $sheet->setCellValue('A'.$fila_actual, 'PRODUCTO');
    $sheet->mergeCells('D'.$fila_actual.':E'.$fila_actual);
    $sheet->setCellValue('D'.$fila_actual, '# FULLES');
    $sheet->mergeCells('F'.$fila_actual.':G'.$fila_actual);
    $sheet->setCellValue('F'.$fila_actual, '# PIEZAS');
    $sheet->mergeCells('H'.$fila_actual.':I'.$fila_actual);
    $sheet->setCellValue('H'.$fila_actual, '# TALLOS');
    $sheet->mergeCells('J'.$fila_actual.':K'.$fila_actual);
    $sheet->setCellValue('J'.$fila_actual, 'COSTO');

    $sheet->getStyle('A'.$fila_actual.':K'.$fila_actual)->applyFromArray(
        array(
        'font'      => array('bold' => true, 'color' => array('rgb' => 'FFFFFF'), 'size' => 9),
        'fill'      => array('fillType' => 'solid', 'startColor' => array('rgb' => '88010E')),
        'alignment' => array('horizontal' => 'center')
        ));
    $filas_con_relleno[] = array('FILA' => $fila_actual, 'COLUMNA' => 'K', 'COLOR' => '88010E');
    $fila_actual++;

    // Una fila por grupo + acumulado general.
    $super_fulles = 0;
    $super_piezas = 0;
    $super_tallos = 0;
    $super_costo  = 0;

    $total_resumen = count($resumen_grupos);
    for($r=0; $r<$total_resumen; $r++)
        {
        $rg = $resumen_grupos[$r];
        $sheet->mergeCells('A'.$fila_actual.':C'.$fila_actual);
        $sheet->setCellValue('A'.$fila_actual, $rg['PRODUCTO']);
        $sheet->mergeCells('D'.$fila_actual.':E'.$fila_actual);
        $sheet->setCellValue('D'.$fila_actual, $rg['FULLES']);
        $sheet->getStyle('D'.$fila_actual)->getNumberFormat()->setFormatCode('0.00');
        $sheet->mergeCells('F'.$fila_actual.':G'.$fila_actual);
        $sheet->setCellValue('F'.$fila_actual, $rg['PIEZAS']);
        $sheet->mergeCells('H'.$fila_actual.':I'.$fila_actual);
        $sheet->setCellValue('H'.$fila_actual, $rg['TALLOS']);
        $sheet->mergeCells('J'.$fila_actual.':K'.$fila_actual);
        $sheet->setCellValue('J'.$fila_actual, number_format($rg['COSTO'], 2));

        $sheet->getStyle('A'.$fila_actual.':K'.$fila_actual)->applyFromArray(
            array(
            'borders' => array('allBorders' => array(
                'borderStyle' => 'thin',
                'color'       => array('rgb' => 'CCCCCC')
                )),
            'fill'    => array('fillType' => 'solid',
                'startColor' => array('rgb' => 'FFFFFF'))
            ));
        $sheet->getStyle('D'.$fila_actual.':K'.$fila_actual)->getAlignment()->setHorizontal('right');
        $sheet->getStyle('A'.$fila_actual.':K'.$fila_actual)->getFont()->setSize(9);

        $super_fulles += $rg['FULLES'];
        $super_piezas += $rg['PIEZAS'];
        $super_tallos += $rg['TALLOS'];
        $super_costo  += $rg['COSTO'];

        $fila_actual++;
        }

    // Fila SUPER TOTAL.
    $sheet->mergeCells('A'.$fila_actual.':C'.$fila_actual);
    $sheet->setCellValue('A'.$fila_actual, 'TOTAL');
    $sheet->mergeCells('D'.$fila_actual.':E'.$fila_actual);
    $sheet->setCellValue('D'.$fila_actual, $super_fulles);
    $sheet->getStyle('D'.$fila_actual)->getNumberFormat()->setFormatCode('0.00');
    $sheet->mergeCells('F'.$fila_actual.':G'.$fila_actual);
    $sheet->setCellValue('F'.$fila_actual, $super_piezas);
    $sheet->mergeCells('H'.$fila_actual.':I'.$fila_actual);
    $sheet->setCellValue('H'.$fila_actual, $super_tallos);
    $sheet->mergeCells('J'.$fila_actual.':K'.$fila_actual);
    $sheet->setCellValue('J'.$fila_actual, number_format($super_costo, 2));

    $sheet->getStyle('A'.$fila_actual.':K'.$fila_actual)->applyFromArray(
        array(
        'font'    => array('bold' => true, 'size' => 10),
        'borders' => array('top' => array(
            'borderStyle' => 'medium',
            'color'       => array('rgb' => '333333')
            )),
        'fill'    => array('fillType' => 'solid',
            'startColor' => array('rgb' => 'F0F0F0'))
        ));
    $sheet->getStyle('D'.$fila_actual.':K'.$fila_actual)->getAlignment()->setHorizontal('right');
    $filas_con_relleno[] = array('FILA' => $fila_actual, 'COLUMNA' => 'K', 'COLOR' => 'F0F0F0');

    // Filas vacias, fondo blanco, rellenos y area de impresion. La super total
    // es la ultima fila con datos ($fila_actual, no se incremento despues). El
    // area llega al menos a la K: la tabla resumen ocupa A:K y, con menos de 6
    // medidas, la ultima columna de la tabla queda antes y el resumen salia
    // cortado (#073).
    $col_hoja = $columnas["ULTIMA"];
    if(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($col_hoja) < 11)
        $col_hoja = 'K';
    cerrar_hoja_excel_dsft($sheet, $col_hoja, $fila_actual, $filas_con_relleno);

    // 4) Salida segun formato. Limpiar TODO buffer previo para no corromper el
    // binario (xlsx/pdf) con whitespace/warnings de los includes.
    $nombre_archivo = 'CONSOLIDADO_'.$codigo_consolidado.'_'
        .strtoupper((string)$cons["MARCACION"])
        .'_'.date('Ymd_His').'.xlsx';

    while(ob_get_level() > 0)
        ob_end_clean();

    if($formato == "pdf")
        {
        try
            {
            // 1) Guardar xlsx temporal.
            $tmp_xlsx = '/tmp/consolidado_'.$codigo_consolidado.'_'.time().'.xlsx';
            $writer   = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save($tmp_xlsx);

            // 2) Convertirlo a PDF por Google Drive y borrar el xlsx temporal.
            $conversion = pdf_desde_xlsx_drive_dsft($tmp_xlsx, 'consolidado_temp_'.$codigo_consolidado.'.xlsx');
            unlink($tmp_xlsx);
            if(!$conversion["OK"])
                throw new \Exception($conversion["ERROR"]);
            $pdf_body = $conversion["PDF"];

            // 3) Servir el PDF.
            while(ob_get_level() > 0)
                ob_end_clean();

            $nombre_pdf = str_replace('.xlsx', '.pdf', $nombre_archivo);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="'.$nombre_pdf.'"');
            header('Content-Length: '.strlen($pdf_body));
            header('Cache-Control: max-age=0');
            echo $pdf_body;
            exit;
            }
        catch(\Exception $e)
            {
            while(ob_get_level() > 0)
                ob_end_clean();
            echo "Error generando PDF: ".$e->getMessage();
            if(isset($tmp_xlsx) && file_exists($tmp_xlsx))
                unlink($tmp_xlsx);
            exit;
            }
        }
    else
        {
        // Excel directo a la salida.
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$nombre_archivo.'"');
        header('Cache-Control: max-age=0');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        }

    exit;
    }

// ============================================================================
// PACKING POR GUIA: EXCEL, PDF Y DESCARGA (#071)
// Es el Excel del consolidado sin las columnas de precio ni el resumen de
// costos, solo con las cajas del consolidado que tienen la guia elegida
// (caja_factura_finca.CODIGOGUIA; cajas del #064: lineas vivas con NUMEROCAJA).
// Formato del ejemplo "1835444 RYADOM PACK": logo, cabecera con la fecha de
// vuelo y el AWB de la guia, secciones por tipo de producto, totales (TOTAL
// FULL, tallos de cada producto, TOTAL STEMS y TOTAL WEIGHT en blanco, que se
// llena a mano) y datos bancarios. Cada generacion queda en packing_guia con el
// Excel, el PDF y los totales de ese momento.
// Anotado, no cambiar sin consultar: INVOICE NUM es por ahora el codigo del
// consolidado y TOTAL WEIGHT va vacio.
// ============================================================================

// Logo de la empresa en A1 (queda dentro del .xlsx). PNG nativo 420x156: con
// proporcion activada y fijando solo el ancho, el alto se ajusta solo, como en
// el logo del invoice. Con 204px de ancho mide unos 76px de alto: entra en las
// filas 1 a 4, arriba de los datos de la empresa (desde A5) y a la izquierda
// de la cabecera (desde D).
function logo_excel_dsft($sheet, $ancho)
    {
    $ruta_logo = __DIR__ . '/images/logo_diva_esp.png';
    if(!file_exists($ruta_logo))
        return;
    $logo = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
    $logo->setName('Logo');
    $logo->setDescription('Logo DIVA');
    $logo->setPath($ruta_logo);
    $logo->setCoordinates('A1');
    $logo->setOffsetX(4);
    $logo->setOffsetY(2);
    $logo->setResizeProportional(true);
    $logo->setWidth($ancho);
    $logo->setWorksheet($sheet);
    }

// Nombre de archivo sin caracteres raros: letras sin tilde, numeros, espacios,
// puntos, guiones y guiones bajos; los espacios repetidos quedan en uno.
function nombre_archivo_seguro_dsft($texto)
    {
    $texto = strtr((string)$texto, array(
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N'
        ));
    $texto = preg_replace('/[^A-Za-z0-9 ._\-]/', '', $texto);
    $texto = preg_replace('/\s+/', ' ', $texto);
    return trim($texto);
    }

// Datos del packing de una guia: cabecera del consolidado, la guia, las
// secciones y los totales. Las secciones van por TIPO de producto confirmado,
// en el orden de tipo_producto.CAMPOE1; las lineas sin tipo (o con un tipo que
// ya no existe) van al final, en OTRO, que es lo que avisa el SI / NO. Cada
// caja (factura + NUMEROCAJA) lleva su fraccion de full box UNA sola vez, en
// su primera linea: si una caja tiene lineas de dos tipos, el FB queda en la
// primera seccion donde aparece y TOTAL FULL no la cuenta dos veces.
// Devuelve array(CABECERA, NUMEROGUIA, FECHAVUELO (la de la guia o, si no
// tiene, la del consolidado), GRUPOS, TOTALCAJAS, DATOSBANCARIOS) o
// array("ERROR" => ...).
function datos_packing_excel_dsft($codigo_consolidado, $codigo_guia)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_guia        = (int)$codigo_guia;

    $cabecera = datos_cabecera_excel_consolidado_dsft($codigo_consolidado);
    if($cabecera === null)
        return array("ERROR" => "Consolidado inválido");

    $sql_guia = "SELECT
        NUMEROGUIA AS NUMEROGUIA,
        FECHAVUELO AS FECHAVUELO
        FROM guia
        WHERE CODIGO = ".$codigo_guia;
    $resultado_guia = mysqli_query($link, $sql_guia);
    if(!$resultado_guia || mysqli_num_rows($resultado_guia) == 0)
        return array("ERROR" => "Guía inválida");
    $guia        = mysqli_fetch_assoc($resultado_guia);
    $fecha_vuelo = trim((string)$guia["FECHAVUELO"]);
    if($fecha_vuelo == "")
        $fecha_vuelo = (string)$cabecera["FECHACONSOLIDADO"];

    // Datos bancarios del cliente del consolidado, como en el invoice.
    $datos_bancarios = "";
    if((int)$cabecera["CODIGOCLIENTE"] > 0)
        {
        $sql_banco = "SELECT
            DATOSBANCARIOS AS DATOSBANCARIOS
            FROM cliente
            WHERE CODIGO = ".(int)$cabecera["CODIGOCLIENTE"];
        $resultado_banco = mysqli_query($link, $sql_banco);
        if($resultado_banco && mysqli_num_rows($resultado_banco) > 0)
            {
            $fila_banco      = mysqli_fetch_assoc($resultado_banco);
            $datos_bancarios = trim((string)$fila_banco["DATOSBANCARIOS"]);
            }
        }

    // Lineas vivas de las cajas del consolidado que tienen esta guia. El JOIN a
    // caja_factura_finca deja afuera las cajas sin guia, y d.NUMEROCAJA > 0 las
    // lineas sin numero de caja (no son cajas, aunque quede una fila vieja de
    // la caja 0). Cada caja queda junta: finca, factura, caja.
    $sql_lineas = "SELECT
        d.CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
        d.NUMEROCAJA AS NUMEROCAJA,
        d.TIPOCAJA AS TIPOCAJA,
        d.VARIEDAD AS VARIEDAD,
        d.LARGO AS LARGO,
        d.TALLOSTOTAL AS TALLOSTOTAL,
        COALESCE(d.CODIGOTIPOPRODUCTO, 0) AS CODIGOTIPOPRODUCTO,
        ff.FINCA AS FINCA,
        ".sql_cajas_fisicas_dsft("pcf")." AS CAJASFISICAS
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        INNER JOIN caja_factura_finca c
                ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
               AND c.NUMEROCAJA = d.NUMEROCAJA
        ".sql_union_cajas_fisicas_dsft("d", false, "consolidado", $codigo_consolidado)."
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0
          AND d.NUMEROCAJA > 0
          AND c.CODIGOGUIA = ".$codigo_guia."
        ORDER BY ff.FINCA, d.CODIGOFACTURAFINCA, d.NUMEROCAJA, d.INDICELINEA, d.CODIGO";
    $resultado_lineas = mysqli_query($link, $sql_lineas);
    if(!$resultado_lineas)
        return array("ERROR" => "No se pudo leer el detalle del packing");

    // Tipos de producto: nombre (para el titulo) y orden de las secciones.
    $tipos     = array();
    $sql_tipos = "SELECT
        CODIGO AS CODIGO,
        NOMBRE AS NOMBRE,
        CAMPOE1 AS ORDEN
        FROM tipo_producto";
    $resultado_tipos = mysqli_query($link, $sql_tipos);
    if($resultado_tipos)
        {
        $total_tipos = mysqli_num_rows($resultado_tipos);
        for($t=1; $t<=$total_tipos; $t++)
            {
            $fila_tipo = mysqli_fetch_assoc($resultado_tipos);
            $tipos[(int)$fila_tipo["CODIGO"]] = array(
                "NOMBRE" => strtoupper(trim((string)$fila_tipo["NOMBRE"])),
                "ORDEN"  => (int)$fila_tipo["ORDEN"]
                );
            }
        }

    // Lineas por tipo; 0 = OTRO.
    $por_tipo     = array();
    $total_lineas = mysqli_num_rows($resultado_lineas);
    for($l=1; $l<=$total_lineas; $l++)
        {
        $linea = mysqli_fetch_assoc($resultado_lineas);
        $tipo  = (int)$linea["CODIGOTIPOPRODUCTO"];
        if(!isset($tipos[$tipo]))
            $tipo = 0;
        if(!isset($por_tipo[$tipo]))
            $por_tipo[$tipo] = array();
        $por_tipo[$tipo][] = $linea;
        }

    // Orden de las secciones: CAMPOE1 y nombre del tipo; OTRO siempre al final.
    // Un tipo sin orden configurado (CAMPOE1 vacio o 0) va despues de los que
    // tienen orden y antes de OTRO (#073): antes el 0 lo ponia primero.
    $codigos_tipo = array_keys($por_tipo);
    usort($codigos_tipo, function($a, $b) use ($tipos)
        {
        if($a == $b)
            return 0;
        if($a == 0)
            return 1;
        if($b == 0)
            return -1;
        $orden_a = ($tipos[$a]["ORDEN"] > 0) ? $tipos[$a]["ORDEN"] : PHP_INT_MAX;
        $orden_b = ($tipos[$b]["ORDEN"] > 0) ? $tipos[$b]["ORDEN"] : PHP_INT_MAX;
        if($orden_a != $orden_b)
            return ($orden_a < $orden_b) ? -1 : 1;
        return strcmp($tipos[$a]["NOMBRE"], $tipos[$b]["NOMBRE"]);
        });

    // Secciones con el titulo en ingles y el FB de cada caja una sola vez.
    $titulos       = titulos_producto_excel_dsft();
    $grupos        = array();
    $cajas_vistas  = array();
    $total_codigos = count($codigos_tipo);
    for($g=1; $g<=$total_codigos; $g++)
        {
        $tipo         = $codigos_tipo[$g-1];
        $lineas       = $por_tipo[$tipo];
        $total_lineas = count($lineas);
        for($l=1; $l<=$total_lineas; $l++)
            {
            $clave = $lineas[$l-1]["CODIGOFACTURAFINCA"]."-".$lineas[$l-1]["NUMEROCAJA"];
            $lineas[$l-1]["FB"]    = "";
            $lineas[$l-1]["PIEZA"] = 0;
            if(!isset($cajas_vistas[$clave]))
                {
                // #089: la caja con rango vale por todas sus cajas (FB, piezas
                // y el total de cajas del packing).
                $cajas_fisicas        = (int)$lineas[$l-1]["CAJASFISICAS"];
                $cajas_vistas[$clave] = $cajas_fisicas;
                $fraccion      = _fb_por_tipo_caja_fc($lineas[$l-1]["TIPOCAJA"]) * $cajas_fisicas;
                if($fraccion > 0)
                    $lineas[$l-1]["FB"] = $fraccion;
                $lineas[$l-1]["PIEZA"] = $cajas_fisicas;
                }
            }
        $titulo = "OTRO";
        if($tipo > 0 && $tipos[$tipo]["NOMBRE"] != "")
            $titulo = isset($titulos[$tipos[$tipo]["NOMBRE"]]) ? $titulos[$tipos[$tipo]["NOMBRE"]] : $tipos[$tipo]["NOMBRE"];
        $grupos[$g] = array("TITULO" => $titulo, "LINEAS" => $lineas);
        }

    return array(
        "CABECERA"       => $cabecera,
        "NUMEROGUIA"     => (string)$guia["NUMEROGUIA"],
        "FECHAVUELO"     => $fecha_vuelo,
        "GRUPOS"         => $grupos,
        "TOTALCAJAS"     => array_sum($cajas_vistas),
        "DATOSBANCARIOS" => $datos_bancarios
        );
    }

// Arma el Excel del packing con los datos de datos_packing_excel_dsft. Reusa
// las columnas, la cabecera, las secciones y el cierre del Excel del
// consolidado, sin las columnas de precio. Devuelve array("SPREADSHEET",
// "TOTALFULL", "TOTALTALLOS").
function armar_excel_packing_dsft($codigo_consolidado, $datos)
    {
    require_once __DIR__ . '/vendor/autoload.php';
    $cabecera = $datos["CABECERA"];

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet       = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Packing');

    $cms      = lista_cms_dsft($codigo_consolidado);
    $columnas = columnas_excel_consolidado_dsft($sheet, count($cms), false);
    logo_excel_dsft($sheet, 204);
    cabecera_excel_consolidado_dsft($spreadsheet, $sheet, array(
        "INVOICE"  => (int)$cabecera["CODIGO"],
        "SHIPDATE" => $datos["FECHAVUELO"],
        "CUSTOMER" => strtoupper((string)$cabecera["MARCACION"]),
        "ADRESS"   => strtoupper((string)$cabecera["PAIS"]),
        "LABEL"    => strtoupper((string)$cabecera["MARCACION"]),
        "AWB"      => $datos["NUMEROGUIA"],
        "AWBTEXTO" => true
        ));

    // El total de FB de cada seccion va exacto (con 2 decimales a la vista),
    // para que cuadre con TOTAL FULL.
    $secciones   = secciones_excel_consolidado_dsft($sheet, $datos["GRUPOS"], $cms, $columnas, 9);
    $fila_actual = $secciones["FILA"];
    $rellenos    = $secciones["RELLENOS"];
    $resumen     = $secciones["RESUMEN"];

    // --- TOTALES: TOTAL FULL, tallos de cada producto, TOTAL STEMS y TOTAL
    // WEIGHT (vacio: se llena a mano). La etiqueta va en B:C unidas, para que
    // entren los nombres largos, y el valor en D, como numero.
    $total_full    = 0;
    $total_tallos  = 0;
    $total_resumen = count($resumen);
    for($r=1; $r<=$total_resumen; $r++)
        {
        $total_full   += $resumen[$r-1]["FULLES"];
        $total_tallos += $resumen[$r-1]["TALLOS"];
        }

    $sheet->mergeCells('B'.$fila_actual.':C'.$fila_actual);
    $sheet->setCellValue('B'.$fila_actual, 'TOTAL FULL:');
    $sheet->setCellValue('D'.$fila_actual, $total_full);
    $sheet->getStyle('D'.$fila_actual)->getNumberFormat()->setFormatCode('0.00');
    $sheet->getStyle('B'.$fila_actual.':D'.$fila_actual)->getFont()->setBold(true);
    $fila_actual++;
    for($r=1; $r<=$total_resumen; $r++)
        {
        $sheet->mergeCells('B'.$fila_actual.':C'.$fila_actual);
        $sheet->setCellValue('B'.$fila_actual, '- TOTAL '.$resumen[$r-1]["PRODUCTO"].' STEMS:');
        $sheet->setCellValue('D'.$fila_actual, $resumen[$r-1]["TALLOS"]);
        $sheet->getStyle('D'.$fila_actual)->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle('D'.$fila_actual)->getFont()->setBold(true);
        $fila_actual++;
        }
    $sheet->mergeCells('B'.$fila_actual.':C'.$fila_actual);
    $sheet->setCellValue('B'.$fila_actual, 'TOTAL STEMS:');
    $sheet->setCellValue('D'.$fila_actual, $total_tallos);
    $sheet->getStyle('D'.$fila_actual)->getNumberFormat()->setFormatCode('#,##0');
    $sheet->getStyle('B'.$fila_actual.':D'.$fila_actual)->applyFromArray(
        array(
        'font'    => array('bold' => true),
        'borders' => array('top' => array('borderStyle' => 'medium', 'color' => array('rgb' => '333333')))
        ));
    $fila_actual++;
    $sheet->mergeCells('B'.$fila_actual.':C'.$fila_actual);
    $sheet->setCellValue('B'.$fila_actual, 'TOTAL WEIGHT:');
    $sheet->getStyle('B'.$fila_actual.':D'.$fila_actual)->getFont()->setBold(true);
    $ultima_fila = $fila_actual;
    $fila_actual++;

    // --- DATOS BANCARIOS (cliente.DATOSBANCARIOS, una linea por renglon), como
    // en el invoice. Van como texto: una linea que empiece con "=" no tiene que
    // tomarse como formula. Sin datos, no va el bloque.
    if($datos["DATOSBANCARIOS"] != "")
        {
        $fila_actual++;
        $sheet->setCellValue('A'.$fila_actual, 'BANK INFORMATION');
        $sheet->getStyle('A'.$fila_actual)->getFont()->setBold(true)->setSize(10);
        $ultima_fila = $fila_actual;
        $fila_actual++;
        $bancos       = preg_split('/\r\n|\r|\n/', $datos["DATOSBANCARIOS"]);
        $total_bancos = count($bancos);
        for($b=1; $b<=$total_bancos; $b++)
            {
            $sheet->setCellValueExplicit('A'.$fila_actual, $bancos[$b-1], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->getStyle('A'.$fila_actual)->getFont()->setSize(9);
            $ultima_fila = $fila_actual;
            $fila_actual++;
            }
        }

    // Ultima columna de la hoja: la de la tabla, pero al menos la J, para que
    // entren los valores de la cabecera (columna G) aunque haya pocas medidas.
    $col_hoja = $columnas["ULTIMA"];
    if(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($col_hoja) < 10)
        $col_hoja = 'J';
    cerrar_hoja_excel_dsft($sheet, $col_hoja, $ultima_fila, $rellenos);

    return array("SPREADSHEET" => $spreadsheet, "TOTALFULL" => $total_full, "TOTALTALLOS" => $total_tallos);
    }

// AJAX: numeros para el SI / NO antes de generar el packing de una guia: sus
// cajas en este consolidado (criterio del #064), las lineas sin tipo de
// producto (salen en OTRO) y las cajas sin entregar a la carguera. Se piden al
// hacer clic, para que esten al dia. Devuelve JSON {"NUMEROGUIA", "CAJAS",
// "LINEASSINTIPO", "SINENTREGAR"} o {"ERROR"}.
function resumen_packing_guia_dsft($codigo_consolidado, $codigo_guia)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_guia        = (int)$codigo_guia;
    if($codigo_consolidado <= 0)
        return json_encode(array("ERROR" => "Consolidado inválido"));
    if(guia_pertenece_consolidado_dsft($codigo_consolidado, $codigo_guia) == 0)
        return json_encode(array("ERROR" => "Esa guía no pertenece a este consolidado"));

    // Cada caja tiene una sola fila en caja_factura_finca, asi que el JOIN no
    // infla los conteos; las lineas se cuentan por su CODIGO.
    $sql = "SELECT
        COUNT(DISTINCT d.CODIGOFACTURAFINCA, d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS CAJAS,
        COUNT(DISTINCT CASE WHEN COALESCE(d.CODIGOTIPOPRODUCTO, 0) = 0 THEN d.CODIGO END) AS LINEASSINTIPO,
        COUNT(DISTINCT IF(c.ENTREGADA = 1, NULL, d.CODIGOFACTURAFINCA), d.NUMEROCAJA, COALESCE(kcf.K, 1)) AS SINENTREGAR
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        INNER JOIN caja_factura_finca c
                ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
               AND c.NUMEROCAJA = d.NUMEROCAJA
        ".sql_union_cajas_fisicas_dsft("d", true, "consolidado", $codigo_consolidado)."
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0
          AND d.NUMEROCAJA > 0
          AND c.CODIGOGUIA = ".$codigo_guia;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return json_encode(array("ERROR" => "No se pudieron contar las cajas de la guía"));
    $fila = mysqli_fetch_assoc($resultado);
    return json_encode(array(
        "NUMEROGUIA"    => numero_guia_dsft($codigo_guia),
        "CAJAS"         => (int)$fila["CAJAS"],
        "LINEASSINTIPO" => (int)$fila["LINEASSINTIPO"],
        "SINENTREGAR"   => (int)$fila["SINENTREGAR"]
        ));
    }

// AJAX: genera el packing de una guia y lo guarda en packing_guia, un registro
// por generacion, con el Excel, el PDF (por Google Drive, el mismo camino del
// PDF del consolidado) y los totales y los datos de la guia de ese momento. Si
// el PDF falla se guarda igual el Excel, sin PDF, y la respuesta lo dice. La
// descarga va aparte (descargar_packing_guia_dsft): una ventana abierta
// despues de esperar la generacion la bloquearia el navegador. El usuario sale
// de la sesion (dispatch). Devuelve JSON {"OK": 1, "CODIGO", "PDF" (1 o 0),
// "CAJAS", "NOMBRE"} o {"ERROR"}. Los errores no llevan texto de MySQL.
function generar_packing_guia_dsft($codigo_consolidado, $codigo_guia, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_guia        = (int)$codigo_guia;
    $codigo_usuario     = (int)$codigo_usuario;
    if($codigo_consolidado <= 0)
        return json_encode(array("ERROR" => "Consolidado inválido"));
    if(guia_pertenece_consolidado_dsft($codigo_consolidado, $codigo_guia) == 0)
        return json_encode(array("ERROR" => "Esa guía no pertenece a este consolidado"));

    require_once __DIR__ . '/vendor/autoload.php';
    $datos = datos_packing_excel_dsft($codigo_consolidado, $codigo_guia);
    if(isset($datos["ERROR"]))
        return json_encode(array("ERROR" => $datos["ERROR"]));
    if($datos["TOTALCAJAS"] == 0)
        return json_encode(array("ERROR" => "Esta guía no tiene cajas"));

    $armado = armar_excel_packing_dsft($codigo_consolidado, $datos);
    $nombre = nombre_archivo_seguro_dsft($codigo_consolidado.' '.$datos["CABECERA"]["MARCACION"].' PACK '.$datos["NUMEROGUIA"]);

    // El Excel va a un temporal: el PDF se arma desde el archivo.
    $ruta_xlsx = sys_get_temp_dir().'/packing_'.$codigo_consolidado.'_'.$codigo_guia.'_'.uniqid().'.xlsx';
    try
        {
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($armado["SPREADSHEET"]);
        $writer->save($ruta_xlsx);
        }
    catch(\Throwable $e)
        {
        if(file_exists($ruta_xlsx))
            unlink($ruta_xlsx);
        return json_encode(array("ERROR" => "No se pudo armar el Excel del packing"));
        }
    $xlsx       = file_get_contents($ruta_xlsx);
    $conversion = pdf_desde_xlsx_drive_dsft($ruta_xlsx, 'packing_temp_'.$codigo_consolidado.'_'.$codigo_guia.'.xlsx');
    unlink($ruta_xlsx);
    $pdf = ($conversion["OK"] && $conversion["PDF"] != "") ? $conversion["PDF"] : null;

    // Un registro por generacion. Los archivos van con send_long_data, como en
    // archivo_correo; sin PDF, la columna queda en NULL y se anota el motivo.
    $observaciones = ($pdf === null) ? "No se pudo generar el PDF" : null;
    $numero_guia   = $datos["NUMEROGUIA"];
    $fecha_vuelo   = $datos["FECHAVUELO"];
    $total_cajas   = (int)$datos["TOTALCAJAS"];
    $total_full    = (float)$armado["TOTALFULL"];
    $total_tallos  = (int)$armado["TOTALTALLOS"];
    $blob_xlsx     = NULL;
    $blob_pdf      = NULL;
    $sql = "INSERT INTO packing_guia
        (ESTADO, CODIGOCONSOLIDADO, CODIGOGUIA, NUMEROGUIA, FECHAVUELO, TOTALCAJAS, TOTALFULL, TOTALTALLOS,
         NOMBREARCHIVO, ARCHIVOXLSX, ARCHIVOPDF, OBSERVACIONES, CODIGOUSUARIOREGISTRA, FECHAREGISTRO)
        VALUES
        (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ".(($pdf === null) ? "NULL" : "?").", ?, ?, NOW())";
    $stmt = mysqli_prepare($link, $sql);
    if($stmt === false)
        return json_encode(array("ERROR" => "No se pudo guardar el packing"));
    if($pdf === null)
        {
        mysqli_stmt_bind_param($stmt, "iissidisbsi", $codigo_consolidado, $codigo_guia, $numero_guia, $fecha_vuelo,
            $total_cajas, $total_full, $total_tallos, $nombre, $blob_xlsx, $observaciones, $codigo_usuario);
        mysqli_stmt_send_long_data($stmt, 8, $xlsx);
        }
    else
        {
        mysqli_stmt_bind_param($stmt, "iissidisbbsi", $codigo_consolidado, $codigo_guia, $numero_guia, $fecha_vuelo,
            $total_cajas, $total_full, $total_tallos, $nombre, $blob_xlsx, $blob_pdf, $observaciones, $codigo_usuario);
        mysqli_stmt_send_long_data($stmt, 8, $xlsx);
        mysqli_stmt_send_long_data($stmt, 9, $pdf);
        }
    $ejecutado = mysqli_stmt_execute($stmt);
    $codigo_nuevo = (int)mysqli_stmt_insert_id($stmt);
    mysqli_stmt_close($stmt);
    if(!$ejecutado || $codigo_nuevo <= 0)
        return json_encode(array("ERROR" => "No se pudo guardar el packing"));

    return json_encode(array(
        "OK"     => 1,
        "CODIGO" => $codigo_nuevo,
        "PDF"    => ($pdf === null) ? 0 : 1,
        "CAJAS"  => $total_cajas,
        "NOMBRE" => $nombre
        ));
    }

// Archivo de un packing guardado (iconos de ULTIMO PACKING y entrega despues
// de generar): devuelve el archivo tal cual se guardo, con su nombre. El PDF va
// "inline", para verlo en una pestana nueva del navegador; el Excel, como
// adjunto, se descarga. Es la unica consulta que lee las columnas de archivo.
// La protege la sesion del dispatch. Escribe los headers y el archivo; no
// devuelve nada.
function descargar_packing_guia_dsft($codigo_packing, $formato)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_packing = (int)$codigo_packing;
    $formato        = (strtolower(trim((string)$formato)) == "pdf") ? "pdf" : "xlsx";
    $columna        = ($formato == "pdf") ? "ARCHIVOPDF" : "ARCHIVOXLSX";

    $archivo = null;
    $nombre  = "";
    if($codigo_packing > 0)
        {
        $sql = "SELECT
            NOMBREARCHIVO AS NOMBREARCHIVO,
            ".$columna." AS ARCHIVO
            FROM packing_guia
            WHERE CODIGO = ".$codigo_packing."
              AND ESTADO >= 0";
        $resultado = mysqli_query($link, $sql);
        if($resultado && mysqli_num_rows($resultado) > 0)
            {
            $fila    = mysqli_fetch_assoc($resultado);
            $archivo = $fila["ARCHIVO"];
            $nombre  = (string)$fila["NOMBREARCHIVO"];
            }
        }

    // Limpiar TODO buffer previo para no corromper el binario.
    while(ob_get_level() > 0)
        ob_end_clean();

    if($archivo === null || $archivo === "")
        {
        header('Content-Type: text/plain; charset=utf-8');
        echo "El packing no tiene ese archivo";
        return;
        }
    if($nombre == "")
        $nombre = "packing_".$codigo_packing;
    if($formato == "pdf")
        {
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="'.$nombre.'.pdf"');
        }
    else
        {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$nombre.'.xlsx"');
        }
    header('Content-Length: '.strlen($archivo));
    header('Cache-Control: max-age=0');
    echo $archivo;
    }

// ============================================================================
// MODULO INVOICE CLIENTE (factura_cliente). El invoice es una COPIA del
// consolidado con cobros adicionales (comision, precooling, transporte...).
// ============================================================================

// Helper: fraccion de FULL BOX segun el tipo de caja.
// FB=1, HB=0.5, QB=0.25, OB/EB=0.125. Cualquier otro = 0.
function _fb_por_tipo_caja_fc($tipo_caja)
    {
    $tipo_caja = strtoupper(trim((string)$tipo_caja));
    if($tipo_caja == "FB")
        return 1;
    if($tipo_caja == "HB")
        return 0.5;
    if($tipo_caja == "QB")
        return 0.25;
    if($tipo_caja == "OB" || $tipo_caja == "EB")
        return 0.125;
    return 0;
    }

// Formatea un FB para mostrar sin ceros de mas (1, 0.5, 0.25, 0.125).
function _fmt_fb_fc($fb)
    {
    $fb = (float)$fb;
    if($fb == 0)
        return "";
    return rtrim(rtrim(number_format($fb, 3, '.', ''), '0'), '.');
    }

// Crea (o abre si ya existe) el INVOICE del cliente para un consolidado.
// Retorna el CODIGO de factura_cliente (string) o "ERROR: ...".
// Solo verifica si ya existen invoices para el consolidado (NO crea nada).
// Retorna JSON: EXISTE = "SI"/"NO" y un arreglo INVOICES con TODOS los invoices
// (no solo el ultimo), para poder listarlos en el dialog.
function verifica_factura_cliente_dsft($codigo_consolidado)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    $respuesta = array();
    if($codigo_consolidado <= 0)
        {
        $respuesta['EXISTE'] = "NO";
        $respuesta['INVOICES'] = array();
        return json_encode($respuesta);
        }

    $sql = "SELECT
        CODIGO AS CODIGO,
        NUMEROINVOICE AS NUMEROINVOICE,
        FECHAINVOICE AS FECHAINVOICE,
        FECHAREGISTRO AS FECHAREGISTRO,
        u.codigo_usuario AS CODIGOUSUARIO,
        u.username_usuario AS USERNAME
        FROM factura_cliente
        LEFT JOIN usuario u ON factura_cliente.CODIGOUSUARIOREGISTRA = u.codigo_usuario
        WHERE CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND ESTADO >= 0
        ORDER BY CODIGO DESC";
    $resultado = mysqli_query($link, $sql);
    $numero    = ($resultado) ? mysqli_num_rows($resultado) : 0;

    if($numero > 0)
        {
        // #083: los transmitidos al balance no se pueden borrar.
        $transmitidos = array();
        $resultado_t  = mysqli_query($link, "SELECT DISTINCT CODIGOFACTURACLIENTE AS CODIGO
            FROM movimiento_balance
            WHERE ESTADO = 1
              AND TIPOMOVIMIENTO = 'INVOICE'
              AND CODIGOCONSOLIDADO = ".$codigo_consolidado);
        if($resultado_t)
            {
            $filas_t = mysqli_num_rows($resultado_t);
            for($k=1; $k<=$filas_t; $k++)
                {
                $fila_t = mysqli_fetch_assoc($resultado_t);
                $transmitidos[(int)$fila_t["CODIGO"]] = 1;
                }
            }
        else
            error_log("verifica_factura_cliente_dsft (balance): ".mysqli_error($link));
        $invoices = array();
        for($i=1; $i<=$numero; $i++)
            {
            $fila = mysqli_fetch_assoc($resultado);
            $invoices[$i] = array(
                'CODIGO'        => (int)$fila['CODIGO'],
                'NUMEROINVOICE' => (trim((string)$fila['NUMEROINVOICE']) != "") ? (string)$fila['NUMEROINVOICE'] : "",
                'FECHAINVOICE'  => (string)$fila['FECHAINVOICE'],
                'FECHAREGISTRO' => (string)$fila['FECHAREGISTRO'],
                'CODIGOUSUARIO' => (int)$fila['CODIGOUSUARIO'],
                'USERNAME'      => (string)$fila['USERNAME'],
                'TRANSMITIDO'   => isset($transmitidos[(int)$fila['CODIGO']]) ? 1 : 0
                );
            }
        $respuesta['EXISTE']   = "SI";
        $respuesta['INVOICES'] = $invoices;
        $respuesta['AVISO']    = aviso_transmitido_balance_dsft();
        }
    else
        {
        $respuesta['EXISTE']   = "NO";
        $respuesta['INVOICES'] = array();
        }
    return json_encode($respuesta);
    }

// Borrado FISICO (DELETE real) de un invoice y todo su detalle. Orden: cobros,
// luego lineas de detalle, luego la cabecera. Retorna "OK" o el mysqli_error.
function eliminar_factura_cliente_fisico_dsft($codigo_factura_cliente)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_factura_cliente = (int)$codigo_factura_cliente;
    if($codigo_factura_cliente <= 0)
        return "Codigo invalido";

    // #083: lo transmitido al balance no se cambia.
    $bloqueo = bloqueo_balance_dsft("INVOICE", $codigo_factura_cliente);
    if($bloqueo != "")
        return $bloqueo;

    $sql = "DELETE FROM cobro_factura_cliente WHERE CODIGOFACTURACLIENTE = ".$codigo_factura_cliente;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return mysqli_error($link);

    $sql = "DELETE FROM detalle_factura_cliente WHERE CODIGOFACTURACLIENTE = ".$codigo_factura_cliente;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return mysqli_error($link);

    $sql = "DELETE FROM factura_cliente WHERE CODIGO = ".$codigo_factura_cliente;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return mysqli_error($link);

    return "OK";
    }

function crear_o_abrir_factura_cliente_dsft($codigo_consolidado, $codigo_usuario = 0)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    if($codigo_consolidado <= 0)
        return "ERROR: Consolidado invalido";

    // 1) Si ya existe una factura_cliente para este consolidado, retornarla.
    $sql = "SELECT CODIGO AS CODIGO FROM factura_cliente
        WHERE CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND ESTADO >= 0
        ORDER BY CODIGO DESC
        LIMIT 1";
    $res = mysqli_query($link, $sql);
    if($res && mysqli_num_rows($res) > 0)
        {
        $fila = mysqli_fetch_assoc($res);
        return (string)(int)$fila["CODIGO"];
        }

    // Si no existe, delegar en la funcion que siempre crea uno nuevo.
    return crear_factura_cliente_nueva_dsft($codigo_consolidado, $codigo_usuario);
    }

// Libera un bloqueo con nombre tomado con GET_LOCK (nada si el nombre esta
// vacio). Los bloqueos son de la conexion: se liberan en todos los caminos de
// salida, aunque al cerrar la conexion MySQL tambien los suelta.
function liberar_bloqueo_dsft($nombre_bloqueo)
    {
    global $link;
    if($nombre_bloqueo == "")
        return;
    mysqli_query($link, "SELECT RELEASE_LOCK('".mysqli_real_escape_string($link, $nombre_bloqueo)."')");
    }

// Deshace la transaccion abierta, libera el bloqueo y devuelve el mensaje:
// cierre comun de los errores de crear_factura_cliente_nueva_dsft.
function _error_crear_invoice_dsft($nombre_bloqueo, $mensaje)
    {
    global $link;
    mysqli_rollback($link);
    liberar_bloqueo_dsft($nombre_bloqueo);
    return $mensaje;
    }

// Crea el invoice del consolidado. Desde el #083 hay UNO por consolidado: si
// ya existe (o lo crea otro pedido a la vez), devuelve ese, sin crear otro.
// Lo usan el listado (no hay invoice: se crea y se abre) y
// crear_o_abrir_factura_cliente_dsft.
// Todo va en una transaccion que verifica cada INSERT (#073): si falla uno, no
// queda un invoice a medias. El correlativo NUMEROINVOICE se calcula con un
// GET_LOCK por cliente, asi dos invoices creados a la vez para el mismo
// cliente no toman el mismo numero. Los errores no llevan el texto de MySQL.
function crear_factura_cliente_nueva_dsft($codigo_consolidado, $codigo_usuario = 0)
    {
    global $link;
 
    // PHP 8.1+ pone mysqli en modo excepciones por defecto: una query que falla
    // lanza mysqli_sql_exception y, sin try/catch, tumba la peticion con un fatal
    // 500 (pagina en blanco). Lo apagamos para que las queries devuelvan false y
    // los if(!$r) de abajo devuelvan el error.
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_usuario     = (int)$codigo_usuario;
    if($codigo_consolidado <= 0)
        return "ERROR: Consolidado invalido";

    // 2) Leer datos del consolidado (marcacion y pais legacy).
    $sql_cons = "SELECT c.CODIGO AS CODIGO,
        c.FECHACONSOLIDADO AS FECHACONSOLIDADO,
        c.CODIGOMARCACION AS CODIGOMARCACION,
        c.CODIGOCLIENTE AS CODIGOCLIENTE,
        m.NOMBREMARCACION AS NOMBREMARCACION,
        m.PORCENTAJECOMISION AS PORCENTAJECOMISION,
        p.nombre_pais AS PAIS
        FROM consolidado c
        LEFT JOIN marcacion m ON c.CODIGOMARCACION = m.CODIGO
        LEFT JOIN pais p ON c.CODIGOPAIS = p.codigo_pais
        WHERE c.CODIGO = ".$codigo_consolidado;
    $res_cons = mysqli_query($link, $sql_cons);
    if(!$res_cons || mysqli_num_rows($res_cons) == 0)
        return "ERROR: Consolidado no encontrado";
    $cons = mysqli_fetch_assoc($res_cons);

    $codigo_marcacion = (int)$cons["CODIGOMARCACION"];
    $codigo_cliente   = (int)$cons["CODIGOCLIENTE"];
    $fechaconsolidado = (string)$cons["FECHACONSOLIDADO"];
    $nombremarcacion  = strtoupper(trim((string)$cons["NOMBREMARCACION"]));
    $pais             = strtoupper(trim((string)$cons["PAIS"]));
    $porcentaje       = (float)$cons["PORCENTAJECOMISION"];

    // 3) AWBs del consolidado, concatenados con ", ".
    $sql_awb = "SELECT g.NUMEROGUIA AS NUMEROGUIA
        FROM guia_consolidado gc
        INNER JOIN guia g ON gc.CODIGOGUIA = g.CODIGO
        WHERE gc.CODIGOCONSOLIDADO = ".$codigo_consolidado;
    $res_awb   = mysqli_query($link, $sql_awb);
    $awbs      = array();
    $total_awb = ($res_awb) ? mysqli_num_rows($res_awb) : 0;
    for($a=1; $a<=$total_awb; $a++)
        {
        $fa     = mysqli_fetch_assoc($res_awb);
        $awbs[] = (string)$fa["NUMEROGUIA"];
        }
    $awb_str = implode(", ", $awbs);

    // Escapes para el INSERT de cabecera.
    $fechaconsolidado_esc = mysqli_real_escape_string($link, $fechaconsolidado);
    $nombremarcacion_esc = mysqli_real_escape_string($link, $nombremarcacion);
    $pais_esc            = mysqli_real_escape_string($link, $pais);
    $awb_esc             = mysqli_real_escape_string($link, $awb_str);
    $valor_fechaconsolidado    = (trim($fechaconsolidado) == "") ? "NULL" : "'".$fechaconsolidado_esc."'";
    $valor_marcacion     = ($codigo_marcacion > 0) ? $codigo_marcacion : "NULL";

    // Bloqueo del correlativo del cliente: se toma ANTES de leer el maximo y se
    // suelta despues del COMMIT, asi el segundo invoice simultaneo espera (hasta
    // 10 segundos) y lee el numero ya grabado por el primero.
    $nombre_bloqueo = "";
    if($codigo_cliente > 0)
        {
        $nombre_bloqueo   = "dsft_numero_invoice_".$codigo_cliente;
        $resultado_bloqueo = mysqli_query($link, "SELECT GET_LOCK('".$nombre_bloqueo."', 10) AS BLOQUEO");
        $fila_bloqueo      = ($resultado_bloqueo) ? mysqli_fetch_assoc($resultado_bloqueo) : null;
        if(!$fila_bloqueo || (int)$fila_bloqueo["BLOQUEO"] != 1)
            {
            liberar_bloqueo_dsft($nombre_bloqueo);
            return "ERROR: Se está creando otro invoice de este cliente; intente de nuevo en unos segundos";
            }
        }
    if(!mysqli_begin_transaction($link))
        {
        liberar_bloqueo_dsft($nombre_bloqueo);
        return "ERROR: No se pudo crear el invoice";
        }

    // #083: un solo invoice por consolidado. La fila del consolidado queda
    // bloqueada hasta el COMMIT: dos pedidos a la vez se esperan, y el segundo
    // devuelve (abre) el invoice que creo el primero en vez de crear otro.
    $resultado_consolidado = mysqli_query($link, "SELECT CODIGO AS CODIGO FROM consolidado WHERE CODIGO = ".$codigo_consolidado." FOR UPDATE");
    if(!$resultado_consolidado)
        return _error_crear_invoice_dsft($nombre_bloqueo, "ERROR: No se pudo crear el invoice");
    $resultado_existe = mysqli_query($link, "SELECT CODIGO AS CODIGO
        FROM factura_cliente
        WHERE CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND ESTADO >= 0
        ORDER BY CODIGO DESC
        LIMIT 1");
    if(!$resultado_existe)
        return _error_crear_invoice_dsft($nombre_bloqueo, "ERROR: No se pudo crear el invoice");
    if(mysqli_num_rows($resultado_existe) > 0)
        {
        $fila_existe = mysqli_fetch_assoc($resultado_existe);
        mysqli_rollback($link);
        liberar_bloqueo_dsft($nombre_bloqueo);
        return (string)(int)$fila_existe["CODIGO"];
        }

    // NUMEROINVOICE correlativo POR CLIENTE: CODIGOCLIENTE + 5 digitos (00001,
    // 00002, ...). factura_cliente NO tiene CODIGOCLIENTE; el cliente se obtiene
    // via JOIN a consolidado (fc.CODIGOCONSOLIDADO = c.CODIGO). Se toma el maximo
    // de los ultimos 5 digitos y se suma 1 (arranca en 00001 si no hay ninguno).
    $numeroinvoice = "";
    if($codigo_cliente > 0)
        {
        $prefijo_len = strlen((string)$codigo_cliente);
        $sql_max = "SELECT MAX(CAST(SUBSTRING(fc.NUMEROINVOICE, ".$prefijo_len." + 1) AS UNSIGNED)) AS ULTIMO
            FROM factura_cliente fc
            INNER JOIN consolidado c ON fc.CODIGOCONSOLIDADO = c.CODIGO
            WHERE c.CODIGOCLIENTE = ".$codigo_cliente."
              AND fc.NUMEROINVOICE IS NOT NULL
              AND fc.NUMEROINVOICE != ''
              AND fc.NUMEROINVOICE LIKE '".$codigo_cliente."%'";
        $res_max = mysqli_query($link, $sql_max);
        if(!$res_max)
            return _error_crear_invoice_dsft($nombre_bloqueo, "ERROR: No se pudo crear el invoice");
        $ultimo = 0;
        if(mysqli_num_rows($res_max) > 0)
            {
            $fila_max = mysqli_fetch_assoc($res_max);
            $ultimo   = (int)$fila_max["ULTIMO"];
            }
        $correlativo   = $ultimo + 1;
        $numeroinvoice = (string)$codigo_cliente.str_pad((string)$correlativo, 5, "0", STR_PAD_LEFT);
        }
    $valor_numeroinvoice = ($numeroinvoice != "") ? "'".mysqli_real_escape_string($link, $numeroinvoice)."'" : "NULL";

    // 4) INSERT de la cabecera factura_cliente (SIN CODIGOCLIENTE: no existe en
    // la tabla; el cliente se deduce por CODIGOCONSOLIDADO).
    $sql_ins = "INSERT INTO factura_cliente (
        ESTADO, CODIGOCONSOLIDADO, CODIGOMARCACION, NUMEROINVOICE,
        FECHAINVOICE, FECHAVUELO, NOMBREMARCACION, PAIS, LABEL, AWB,
        TOTALFLORES, TOTALCOBROS, TOTALINVOICE, TOTALFULLES, TOTALTALLOS, TOTALPESO,
        CODIGOUSUARIOREGISTRA, FECHAREGISTRO
    ) VALUES (
        1, ".$codigo_consolidado.", ".$valor_marcacion.", ".$valor_numeroinvoice.",
        CURDATE(), ".$valor_fechaconsolidado.", '".$nombremarcacion_esc."', '".$pais_esc."', '".$nombremarcacion_esc."', '".$awb_esc."',
        0, 0, 0, 0, 0, 0,
        ".$codigo_usuario.", NOW()
    )";
    $r = mysqli_query($link, $sql_ins);
    if(!$r)
        return _error_crear_invoice_dsft($nombre_bloqueo, "ERROR: No se pudo crear el invoice");
    $codigo_factura_cliente = (int)mysqli_insert_id($link);
    if($codigo_factura_cliente <= 0)
        return _error_crear_invoice_dsft($nombre_bloqueo, "ERROR: No se pudo crear el invoice");

    // 5) Copiar todas las lineas del consolidado a detalle_factura_cliente.
    // Mismo orden que el Excel del consolidado: secciones por ORDENGRUPO
    // (tipo_producto.CAMPOE1, 99 si el PRODUCTO no matchea ningun tipo) y
    // PRODUCTO, y las cajas de cada factura juntas (factura dentro de la
    // finca): dos facturas de la misma finca pueden traer el mismo numero de
    // caja.
    $sql_det = "SELECT d.CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
        d.CODIGOTIPOPRODUCTO AS CODIGOTIPOPRODUCTO,
        d.PRODUCTO AS PRODUCTO, d.VARIEDAD AS VARIEDAD, d.LARGO AS LARGO,
        d.GRADO AS GRADO, d.TALLOSTOTAL AS TALLOSTOTAL,
        d.PRECIOUNITARIO AS PRECIOUNITARIO, d.PRECIOTOTAL AS PRECIOTOTAL,
        d.NUMEROCAJA AS NUMEROCAJA, d.TIPOCAJA AS TIPOCAJA, d.INDICELINEA AS INDICELINEA,
        ff.FINCA AS FINCA,
        COALESCE((
            SELECT MIN(NULLIF(tp.CAMPOE1, 0))
            FROM tipo_producto tp
            WHERE UPPER(TRIM(tp.NOMBRE)) = UPPER(TRIM(d.PRODUCTO))
               OR UPPER(TRIM(tp.NOMBREINGLES)) = UPPER(TRIM(d.PRODUCTO))
               OR UPPER(TRIM(tp.NOMBRE)) LIKE CONCAT(UPPER(TRIM(d.PRODUCTO)), '%')
               OR UPPER(TRIM(tp.NOMBREINGLES)) LIKE CONCAT(UPPER(TRIM(d.PRODUCTO)), '%')
        ), 99) AS ORDENGRUPO,
        ".sql_cajas_fisicas_dsft("pcf")." AS CAJASFISICAS
        FROM detalle_factura_finca d
        INNER JOIN factura_finca ff ON d.CODIGOFACTURAFINCA = ff.CODIGO
        ".sql_union_cajas_fisicas_dsft("d", false, "consolidado", $codigo_consolidado)."
        WHERE ff.CODIGOCONSOLIDADO = ".$codigo_consolidado."
          AND d.ESTADO >= 0
        ORDER BY ORDENGRUPO, d.PRODUCTO, ff.FINCA, d.CODIGOFACTURAFINCA, d.NUMEROCAJA, d.INDICELINEA, d.CODIGO";
    $res_det = mysqli_query($link, $sql_det);
    if(!$res_det)
        return _error_crear_invoice_dsft($nombre_bloqueo, "ERROR: No se pudo leer el detalle del consolidado");
    $total_det = mysqli_num_rows($res_det);

    $indice_global = 0;
    $cajas_vistas  = array();
    for($i=1; $i<=$total_det; $i++)
        {
        $d = mysqli_fetch_assoc($res_det);
        $indice_global++;

        $codigo_tipo = (int)$d["CODIGOTIPOPRODUCTO"];
        $producto    = mysqli_real_escape_string($link, strtoupper(trim((string)$d["PRODUCTO"])));
        $finca       = mysqli_real_escape_string($link, strtoupper(trim((string)$d["FINCA"])));
        $variedad    = mysqli_real_escape_string($link, strtoupper(trim((string)$d["VARIEDAD"])));
        $largo       = ($d["LARGO"] !== null) ? (int)$d["LARGO"] : "NULL";
        $grado       = ($d["GRADO"] !== null && trim((string)$d["GRADO"]) != "") ? "'".mysqli_real_escape_string($link, (string)$d["GRADO"])."'" : "NULL";
        $tallos      = ($d["TALLOSTOTAL"] !== null) ? (int)$d["TALLOSTOTAL"] : "NULL";
        $precio_u    = ($d["PRECIOUNITARIO"] !== null) ? (float)$d["PRECIOUNITARIO"] : 0;
        $precio_t    = ($d["PRECIOTOTAL"] !== null) ? (float)$d["PRECIOTOTAL"] : 0;
        $num_caja    = (int)$d["NUMEROCAJA"];
        $tipo_caja   = mysqli_real_escape_string($link, strtoupper(trim((string)$d["TIPOCAJA"])));

        // FB solo en la primera linea de cada caja, una sola vez en todo el
        // invoice, para no sobrecontar las cajas con varias lineas de detalle
        // ni las cajas mixtas (lineas de dos productos: el FB queda en la
        // primera seccion donde aparece). Igual que el Excel del consolidado y
        // el packing: la caja es la factura + el numero de caja (no la finca +
        // el numero, que confunde dos facturas de la misma finca con el mismo
        // numero de caja).
        $clave_caja = (int)$d["CODIGOFACTURAFINCA"]."-".$num_caja;
        if(!isset($cajas_vistas[$clave_caja]))
            {
            // #089: una caja con rango ("4-11") vale por todas sus cajas.
            $fb = _fb_por_tipo_caja_fc($d["TIPOCAJA"]) * (int)$d["CAJASFISICAS"];
            $cajas_vistas[$clave_caja] = 1;
            }
        else
            {
            $fb = 0;
            }

        $codigo_tipo_sql = ($codigo_tipo > 0) ? $codigo_tipo : "NULL";
        // PRECIOFINCA = PRECIOUNITARIO, TOTALFINCA = PRECIOTOTAL (por ahora
        // iguales, editables despues). GANANCIA = 0. INDICELINEA = indice global.
        $sql_ins_det = "INSERT INTO detalle_factura_cliente (
            ESTADO, CODIGOFACTURACLIENTE, CODIGOTIPOPRODUCTO, PRODUCTO, FINCA,
            VARIEDAD, LARGO, GRADO, TALLOSTOTAL, PRECIOUNITARIO, PRECIOTOTAL,
            PRECIOFINCA, TOTALFINCA, GANANCIA, FB, NUMEROCAJA, TIPOCAJA, INDICELINEA,
            CODIGOUSUARIOREGISTRA, FECHAREGISTRO
        ) VALUES (
            1, ".$codigo_factura_cliente.", ".$codigo_tipo_sql.", '".$producto."', '".$finca."',
            '".$variedad."', ".$largo.", ".$grado.", ".$tallos.", ".$precio_u.", ".$precio_t.",
            ".$precio_u.", ".$precio_t.", 0, ".$fb.", ".$num_caja.", '".$tipo_caja."', ".$indice_global.",
            0, NOW()
        )";
        if(!mysqli_query($link, $sql_ins_det))
            return _error_crear_invoice_dsft($nombre_bloqueo, "ERROR: No se pudo crear el invoice (falló la línea ".$indice_global.")");
        }

    // 6) Totales de detalle en la cabecera (flores, fulles, tallos).
    $sql_tot = "SELECT SUM(PRECIOTOTAL) AS TOTALFLORES,
        SUM(FB) AS TOTALFULLES,
        SUM(TALLOSTOTAL) AS TOTALTALLOS
        FROM detalle_factura_cliente
        WHERE CODIGOFACTURACLIENTE = ".$codigo_factura_cliente."
          AND ESTADO >= 0";
    $res_tot = mysqli_query($link, $sql_tot);
    if(!$res_tot)
        return _error_crear_invoice_dsft($nombre_bloqueo, "ERROR: No se pudo crear el invoice");
    $total_flores = 0;
    if(mysqli_num_rows($res_tot) > 0)
        {
        $ft           = mysqli_fetch_assoc($res_tot);
        $total_flores = (float)$ft["TOTALFLORES"];
        }

    // 7) Auto-agregar cobro COMISION si la marcacion tiene porcentaje > 0.
    // CODIGOTIPOCOBRO = 1 es COMISION en tipo_cobro.
    if($porcentaje > 0)
        {
        $monto_comision = round($total_flores * $porcentaje / 100, 2);
        $sql_com = "INSERT INTO cobro_factura_cliente (
            ESTADO, CODIGOFACTURACLIENTE, CODIGOTIPOCOBRO, NOMBRECOBRO,
            MONTO, PORCENTAJE, BASEPORCENTAJE,
            CODIGOUSUARIOREGISTRA, FECHAREGISTRO
        ) VALUES (
            1, ".$codigo_factura_cliente.", 1, 'COMISION',
            ".$monto_comision.", ".$porcentaje.", ".$total_flores.",
            0, NOW()
        )";
        if(!mysqli_query($link, $sql_com))
            return _error_crear_invoice_dsft($nombre_bloqueo, "ERROR: No se pudo crear el invoice");
        }

    // 8) Recalcular todos los totales de la cabecera (incluye cobros), dentro
    // de la misma transaccion.
    if(recalcular_totales_factura_cliente_dsft($codigo_factura_cliente) != "OK")
        return _error_crear_invoice_dsft($nombre_bloqueo, "ERROR: No se pudo crear el invoice");

    if(!mysqli_commit($link))
        return _error_crear_invoice_dsft($nombre_bloqueo, "ERROR: No se pudo crear el invoice");
    liberar_bloqueo_dsft($nombre_bloqueo);
    return (string)$codigo_factura_cliente;
    }

// Recalcula TOTALFLORES, TOTALFULLES, TOTALTALLOS, TOTALCOBROS y TOTALINVOICE
// de una factura_cliente. Ademas refresca los cobros por porcentaje (ej.
// COMISION) contra el nuevo total de flores. Devuelve "OK" o "ERROR: ..." si
// falla una consulta (crear_factura_cliente_nueva_dsft lo mira para deshacer
// el invoice; los demas llamadores lo ignoran, como antes).
function recalcular_totales_factura_cliente_dsft($codigo_factura_cliente)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_factura_cliente = (int)$codigo_factura_cliente;
    if($codigo_factura_cliente <= 0)
        return "ERROR: Invoice invalido";

    // Totales del detalle.
    $sql_det = "SELECT SUM(PRECIOTOTAL) AS TOTALFLORES,
        SUM(FB) AS TOTALFULLES,
        SUM(TALLOSTOTAL) AS TOTALTALLOS
        FROM detalle_factura_cliente
        WHERE CODIGOFACTURACLIENTE = ".$codigo_factura_cliente."
          AND ESTADO >= 0";
    $res_det      = mysqli_query($link, $sql_det);
    if(!$res_det)
        return "ERROR: No se pudieron recalcular los totales";
    $total_flores = 0;
    $total_fulles = 0;
    $total_tallos = 0;
    if($res_det && mysqli_num_rows($res_det) > 0)
        {
        $fd           = mysqli_fetch_assoc($res_det);
        $total_flores = (float)$fd["TOTALFLORES"];
        $total_fulles = (float)$fd["TOTALFULLES"];
        $total_tallos = (int)$fd["TOTALTALLOS"];
        }

    // Refrescar cobros por porcentaje (COMISION y similares) sobre el total de
    // flores actualizado.
    $sql_pct = "UPDATE cobro_factura_cliente SET
        BASEPORCENTAJE = ".$total_flores.",
        MONTO = ".$total_flores." * PORCENTAJE / 100,
        FECHAMODIFICACION = NOW()
        WHERE CODIGOFACTURACLIENTE = ".$codigo_factura_cliente."
          AND ESTADO >= 0
          AND PORCENTAJE > 0";
    if(!mysqli_query($link, $sql_pct))
        return "ERROR: No se pudieron recalcular los totales";

    // Total de cobros.
    $sql_cob = "SELECT SUM(MONTO) AS TOTALCOBROS
        FROM cobro_factura_cliente
        WHERE CODIGOFACTURACLIENTE = ".$codigo_factura_cliente."
          AND ESTADO >= 0";
    $res_cob      = mysqli_query($link, $sql_cob);
    if(!$res_cob)
        return "ERROR: No se pudieron recalcular los totales";
    $total_cobros = 0;
    if($res_cob && mysqli_num_rows($res_cob) > 0)
        {
        $fcb          = mysqli_fetch_assoc($res_cob);
        $total_cobros = (float)$fcb["TOTALCOBROS"];
        }

    $total_invoice = $total_flores + $total_cobros;

    $sql_upd = "UPDATE factura_cliente SET
        TOTALFLORES       = ".$total_flores.",
        TOTALFULLES       = ".$total_fulles.",
        TOTALTALLOS       = ".$total_tallos.",
        TOTALCOBROS       = ".$total_cobros.",
        TOTALINVOICE      = ".$total_invoice.",
        FECHAMODIFICACION = NOW()
        WHERE CODIGO = ".$codigo_factura_cliente;
    if(!mysqli_query($link, $sql_upd))
        return "ERROR: No se pudieron recalcular los totales";

    return "OK";
    }

// Actualiza un campo editable del header del invoice: NUMEROINVOICE o
// FECHAVUELO (SHIP DATE). Lista blanca de campos. SHIP DATE es la fecha de
// vuelo, la que muestran la consola, el Excel y el PDF; FECHAINVOICE queda
// como la fecha de creacion y ya no se edita (#073: antes la consola grababa
// FECHAINVOICE y mostraba FECHAVUELO, y el cambio no se veia).
function actualizar_cabecera_factura_cliente_dsft($codigo_factura_cliente, $campo, $valor)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_factura_cliente = (int)$codigo_factura_cliente;
    if($codigo_factura_cliente <= 0)
        return "ERROR: Invoice invalido";

    $campo = strtoupper(trim((string)$campo));
    if($campo == "NUMEROINVOICE")
        {
        $valor_sql = "'".mysqli_real_escape_string($link, strtoupper(trim((string)$valor)))."'";
        }
    else if($campo == "FECHAVUELO")
        {
        $valor = trim((string)$valor);
        if($valor != "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor))
            return "ERROR: Fecha con formato invalido (Y-m-d)";
        $valor_sql = ($valor == "") ? "NULL" : "'".mysqli_real_escape_string($link, $valor)."'";
        }
    else
        {
        return "ERROR: Campo no editable";
        }

    $sql = "UPDATE factura_cliente SET
        ".$campo." = ".$valor_sql.",
        FECHAMODIFICACION = NOW()
        WHERE CODIGO = ".$codigo_factura_cliente;
    // Sin el texto de MySQL: puede traer nombres de la base.
    if(!mysqli_query($link, $sql))
        return "ERROR: No se pudo grabar el cambio";
    return "OK";
    }

// Actualiza una celda editable del grid del invoice. Campos:
//   VARIEDAD        -> texto en mayuscula
//   PRECIOUNITARIO  -> ST PRICE (recalcula PRECIOTOTAL)
//   CM_<n>          -> setea LARGO=n y TALLOSTOTAL=valor (recalcula PRECIOTOTAL)
// Al final recalcula los totales de la cabecera.
function actualizar_celda_detalle_factura_cliente_dsft($codigo, $campo, $valor)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo = (int)$codigo;
    if($codigo <= 0)
        return "ERROR: Linea invalida";

    $campo = strtoupper(trim((string)$campo));

    // Codigo del invoice (para recalcular al final).
    $sql_g = "SELECT CODIGOFACTURACLIENTE AS CODIGOFACTURACLIENTE
        FROM detalle_factura_cliente WHERE CODIGO = ".$codigo;
    $res_g = mysqli_query($link, $sql_g);
    if(!$res_g || mysqli_num_rows($res_g) == 0)
        return "ERROR: Linea no encontrada";
    $fg = mysqli_fetch_assoc($res_g);
    $codigo_factura_cliente = (int)$fg["CODIGOFACTURACLIENTE"];

    if($campo == "VARIEDAD")
        {
        $valor_sql = "'".mysqli_real_escape_string($link, strtoupper(trim((string)$valor)))."'";
        $sql = "UPDATE detalle_factura_cliente
            SET VARIEDAD = ".$valor_sql.", FECHAMODIFICACION = NOW()
            WHERE CODIGO = ".$codigo;
        }
    else if($campo == "PRECIOUNITARIO")
        {
        $valor_float = (float)str_replace(",", ".", (string)$valor);
        if($valor_float < 0)
            return "ERROR: El precio no puede ser negativo";
        $valor_sql = number_format($valor_float, 4, '.', '');
        $sql = "UPDATE detalle_factura_cliente
            SET PRECIOUNITARIO = ".$valor_sql.",
                PRECIOTOTAL    = COALESCE(TALLOSTOTAL,0) * ".$valor_sql.",
                FECHAMODIFICACION = NOW()
            WHERE CODIGO = ".$codigo;
        }
    else if(substr($campo, 0, 3) == "CM_")
        {
        $cm = (int)substr($campo, 3);
        if($cm <= 0)
            return "ERROR: Columna invalida";
        $tallos = (int)$valor;
        if($tallos < 0)
            return "ERROR: Los tallos no pueden ser negativos";
        $sql = "UPDATE detalle_factura_cliente
            SET LARGO       = ".$cm.",
                TALLOSTOTAL = ".$tallos.",
                PRECIOTOTAL = ".$tallos." * COALESCE(PRECIOUNITARIO,0),
                FECHAMODIFICACION = NOW()
            WHERE CODIGO = ".$codigo;
        }
    else
        {
        return "ERROR: Campo no editable";
        }

    $r = mysqli_query($link, $sql);
    if(!$r)
        return "ERROR: ".mysqli_error($link);

    recalcular_totales_factura_cliente_dsft($codigo_factura_cliente);
    return "OK";
    }

// Agrega un cobro a la factura_cliente. El nombre se toma de tipo_cobro.
function agregar_cobro_factura_cliente_dsft($codigo_factura_cliente, $codigo_tipo_cobro, $monto)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_factura_cliente = (int)$codigo_factura_cliente;
    $codigo_tipo_cobro      = (int)$codigo_tipo_cobro;
    if($codigo_factura_cliente <= 0)
        return "ERROR: Invoice invalido";
    if($codigo_tipo_cobro <= 0)
        return "ERROR: Seleccione un tipo de cobro";

    $monto = (float)str_replace(",", ".", (string)$monto);
    if($monto < 0)
        return "ERROR: El monto no puede ser negativo";

    // Nombre del cobro desde tipo_cobro.
    $sql_t = "SELECT NOMBRE AS NOMBRE FROM tipo_cobro WHERE CODIGO = ".$codigo_tipo_cobro;
    $res_t = mysqli_query($link, $sql_t);
    if(!$res_t || mysqli_num_rows($res_t) == 0)
        return "ERROR: Tipo de cobro no encontrado";
    $ft     = mysqli_fetch_assoc($res_t);
    $nombre = mysqli_real_escape_string($link, strtoupper(trim((string)$ft["NOMBRE"])));

    $sql = "INSERT INTO cobro_factura_cliente (
        ESTADO, CODIGOFACTURACLIENTE, CODIGOTIPOCOBRO, NOMBRECOBRO,
        MONTO, PORCENTAJE, BASEPORCENTAJE,
        CODIGOUSUARIOREGISTRA, FECHAREGISTRO
    ) VALUES (
        1, ".$codigo_factura_cliente.", ".$codigo_tipo_cobro.", '".$nombre."',
        ".$monto.", 0, 0,
        0, NOW()
    )";
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "ERROR: al agregar cobro: ".mysqli_error($link);

    recalcular_totales_factura_cliente_dsft($codigo_factura_cliente);
    return "OK";
    }

// Elimina (ESTADO = -1) un cobro y recalcula los totales del invoice.
function eliminar_cobro_factura_cliente_dsft($codigo_cobro)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_cobro = (int)$codigo_cobro;
    if($codigo_cobro <= 0)
        return "ERROR: Cobro invalido";

    $sql_g = "SELECT CODIGOFACTURACLIENTE AS CODIGOFACTURACLIENTE
        FROM cobro_factura_cliente WHERE CODIGO = ".$codigo_cobro;
    $res_g = mysqli_query($link, $sql_g);
    if(!$res_g || mysqli_num_rows($res_g) == 0)
        return "ERROR: Cobro no encontrado";
    $fg = mysqli_fetch_assoc($res_g);
    $codigo_factura_cliente = (int)$fg["CODIGOFACTURACLIENTE"];

    $sql = "UPDATE cobro_factura_cliente SET
        ESTADO = -1,
        FECHAMODIFICACION = NOW()
        WHERE CODIGO = ".$codigo_cobro;
    $r = mysqli_query($link, $sql);
    if(!$r)
        return "ERROR: al eliminar cobro: ".mysqli_error($link);

    recalcular_totales_factura_cliente_dsft($codigo_factura_cliente);
    return "OK";
    }

// HTML de la tabla de cobros del invoice (con boton agregar y total).
function lista_cobros_factura_cliente_dsft($codigo_factura_cliente)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_factura_cliente = (int)$codigo_factura_cliente;
    if($codigo_factura_cliente <= 0)
        return "Invoice invalido";

    $sql = "SELECT cf.CODIGO AS CODIGO, cf.CODIGOTIPOCOBRO AS CODIGOTIPOCOBRO,
        cf.NOMBRECOBRO AS NOMBRECOBRO, cf.MONTO AS MONTO,
        cf.PORCENTAJE AS PORCENTAJE, cf.BASEPORCENTAJE AS BASEPORCENTAJE,
        tc.NOMBRE AS NOMBRETIPO
        FROM cobro_factura_cliente cf
        LEFT JOIN tipo_cobro tc ON cf.CODIGOTIPOCOBRO = tc.CODIGO
        WHERE cf.CODIGOFACTURACLIENTE = ".$codigo_factura_cliente."
          AND cf.ESTADO >= 0
        ORDER BY cf.CODIGO";
    $res   = mysqli_query($link, $sql);
    $total = ($res) ? mysqli_num_rows($res) : 0;

    $html  = '<div style="margin-top:18px;">';
    $html .= '<div style="display:flex; justify-content:space-between; align-items:center; background:#88010e; color:#fff; font-weight:bold; font-size:13px; padding:5px 10px; border-radius:4px 4px 0 0;">';
    $html .= '<span>COBROS ADICIONALES</span>';
    $html .= '<a onclick="dialog_agregar_cobro();" style="cursor:pointer; color:#fff; font-size:12px;" title="Agregar cobro"><i class="icon-plus"></i> Agregar cobro</a>';
    $html .= '</div>';
    $html .= '<table style="width:100%; border-collapse:collapse; font-size:12px;">';
    $html .= '<tr style="background:#970202; color:#fff;">';
    $html .= '<th style="padding:3px 6px; text-align:left;">TIPO</th>';
    $html .= '<th style="padding:3px 6px; text-align:left;">NOMBRE</th>';
    $html .= '<th style="padding:3px 6px; text-align:right;">MONTO</th>';
    $html .= '<th style="padding:3px 6px; text-align:right; width:60px;">%</th>';
    $html .= '<th style="padding:3px 6px; text-align:right; width:90px;">BASE</th>';
    $html .= '<th style="padding:3px 6px; text-align:center; width:40px;">OPC</th>';
    $html .= '</tr>';

    if($total == 0)
        $html .= '<tr><td colspan="6" style="padding:8px; text-align:center; color:#888;">Sin cobros adicionales.</td></tr>';

    $suma = 0;
    for($i=1; $i<=$total; $i++)
        {
        $c        = mysqli_fetch_assoc($res);
        $codigo_c = (int)$c["CODIGO"];
        $tipo     = htmlspecialchars((string)$c["NOMBRETIPO"], ENT_QUOTES, "UTF-8");
        $nombre   = htmlspecialchars((string)$c["NOMBRECOBRO"], ENT_QUOTES, "UTF-8");
        $monto    = (float)$c["MONTO"];
        $pct      = (float)$c["PORCENTAJE"];
        $base     = (float)$c["BASEPORCENTAJE"];
        $suma    += $monto;

        $bg = ($i % 2 == 0) ? "#f9f9f9" : "#fff";
        $html .= '<tr style="background:'.$bg.';">';
        $html .= '<td style="padding:3px 6px; border:1px solid #ddd;">'.$tipo.'</td>';
        $html .= '<td style="padding:3px 6px; border:1px solid #ddd;">'.$nombre.'</td>';
        $html .= '<td style="padding:3px 6px; text-align:right; border:1px solid #ddd;">'.number_format($monto, 2).'</td>';
        $html .= '<td style="padding:3px 6px; text-align:right; border:1px solid #ddd;">'.(($pct > 0) ? number_format($pct, 2) : "").'</td>';
        $html .= '<td style="padding:3px 6px; text-align:right; border:1px solid #ddd;">'.(($base > 0) ? number_format($base, 2) : "").'</td>';
        $html .= '<td style="padding:3px 6px; text-align:center; border:1px solid #ddd;"><a onclick="eliminar_cobro_fc('.$codigo_c.');" style="cursor:pointer; color:#88010e;" title="Eliminar cobro"><i class="icon-cancel"></i></a></td>';
        $html .= '</tr>';
        }

    $html .= '<tr style="background:#f0f0f0; font-weight:bold;">';
    $html .= '<td colspan="2" style="padding:3px 6px; text-align:right; border:1px solid #ccc;">TOTAL COBROS</td>';
    $html .= '<td style="padding:3px 6px; text-align:right; border:1px solid #ccc;">'.number_format($suma, 2).'</td>';
    $html .= '<td colspan="3" style="border:1px solid #ccc;"></td>';
    $html .= '</tr>';
    $html .= '</table>';
    $html .= '</div>';
    return $html;
    }

// Bloque de totales generales del invoice (steems por producto, comision,
// extras, total invoice). Se refresca junto con el detalle.
function render_totales_factura_cliente_dsft($codigo_factura_cliente)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_factura_cliente = (int)$codigo_factura_cliente;
    if($codigo_factura_cliente <= 0)
        return "";

    // Cabecera + datos bancarios del cliente (via marcacion.CODIGOCLIENTE).
    $sql_cab = "SELECT fc.TOTALFULLES AS TOTALFULLES, fc.TOTALTALLOS AS TOTALTALLOS,
        fc.TOTALPESO AS TOTALPESO, fc.TOTALFLORES AS TOTALFLORES,
        fc.TOTALCOBROS AS TOTALCOBROS, fc.TOTALINVOICE AS TOTALINVOICE,
        c.DATOSBANCARIOS AS DATOSBANCARIOS
        FROM factura_cliente fc
        LEFT JOIN marcacion m ON fc.CODIGOMARCACION = m.CODIGO
        LEFT JOIN cliente c ON m.CODIGOCLIENTE = c.CODIGO
        WHERE fc.CODIGO = ".$codigo_factura_cliente;
    $res_cab = mysqli_query($link, $sql_cab);
    if(!$res_cab || mysqli_num_rows($res_cab) == 0)
        return "";
    $cab             = mysqli_fetch_assoc($res_cab);
    $datos_bancarios = (string)$cab["DATOSBANCARIOS"];

    // Steems y flores por grupo de producto.
    $sql_grp = "SELECT
        COALESCE((
            SELECT MIN(NULLIF(tp.CAMPOE1, 0))
            FROM tipo_producto tp
            WHERE UPPER(TRIM(tp.NOMBRE)) = UPPER(TRIM(d.PRODUCTO))
               OR UPPER(TRIM(tp.NOMBREINGLES)) = UPPER(TRIM(d.PRODUCTO))
               OR UPPER(TRIM(tp.NOMBRE)) LIKE CONCAT(UPPER(TRIM(d.PRODUCTO)), '%')
               OR UPPER(TRIM(tp.NOMBREINGLES)) LIKE CONCAT(UPPER(TRIM(d.PRODUCTO)), '%')
        ), 99) AS ORDENGRUPO,
        UPPER(TRIM(d.PRODUCTO)) AS PRODUCTO,
        SUM(d.TALLOSTOTAL) AS STEEMS,
        SUM(d.PRECIOTOTAL) AS FLORES
        FROM detalle_factura_cliente d
        WHERE d.CODIGOFACTURACLIENTE = ".$codigo_factura_cliente."
          AND d.ESTADO >= 0
        GROUP BY UPPER(TRIM(d.PRODUCTO))
        ORDER BY ORDENGRUPO, PRODUCTO";
    $res_grp   = mysqli_query($link, $sql_grp);
    $total_grp = ($res_grp) ? mysqli_num_rows($res_grp) : 0;

    $titulos_producto = array(
        'ROSA' => 'ROSES', 'CLAVEL' => 'CARNATIONS',
        'GYPSOPHILA' => 'GYPSOPHILA', 'GYPSO' => 'GYPSOPHILA',
        'HIDRANGEA' => 'HYDRANGEAS', 'ALSTROEMERIA' => 'ALSTROEMERIA',
        'CARNATION' => 'CARNATIONS', 'SPRAY' => 'SPRAY ROSES',
        'ROSA SPRAY' => 'SPRAY ROSES', 'CLAVEL SPRAY' => 'SPRAY CARNATIONS'
        );

    $filas_izq = "";
    $filas_der = "";
    for($i=1; $i<=$total_grp; $i++)
        {
        $g       = mysqli_fetch_assoc($res_grp);
        $prod    = strtoupper(trim((string)$g["PRODUCTO"]));
        $titulo  = isset($titulos_producto[$prod]) ? $titulos_producto[$prod] : $prod;
        $steems  = (int)$g["STEEMS"];
        $flores  = (float)$g["FLORES"];
        $filas_izq .= '<tr><td style="padding:2px 8px;">- TOTAL '.htmlspecialchars($titulo, ENT_QUOTES, "UTF-8").' STEEMS:</td><td style="padding:2px 8px; text-align:right; font-weight:bold;">'.number_format($steems).'</td></tr>';
        $filas_der .= '<tr><td style="padding:2px 8px;">'.htmlspecialchars($titulo, ENT_QUOTES, "UTF-8").':</td><td style="padding:2px 8px; text-align:right; font-weight:bold;">'.number_format($flores, 2).'</td></tr>';
        }

    // Cobros (COMISION = tipo 1, extras = el resto) y TOTAL INVOICE: la misma
    // cuenta del Excel / PDF y del balance (#083: no la columna TOTALINVOICE).
    $totales_invoice = total_invoice_factura_cliente_dsft($codigo_factura_cliente);
    $comision        = ($totales_invoice !== false) ? $totales_invoice["COMISION"] : 0;
    $extras          = ($totales_invoice !== false) ? $totales_invoice["EXTRAS"] : 0;

    $total_fulles  = (float)$cab["TOTALFULLES"];
    $total_tallos  = (int)$cab["TOTALTALLOS"];
    $total_peso    = (float)$cab["TOTALPESO"];
    $total_flores  = (float)$cab["TOTALFLORES"];
    $total_invoice = ($totales_invoice !== false) ? $totales_invoice["TOTAL"] : (float)$cab["TOTALINVOICE"];

    $html  = '<div style="margin-top:20px; display:flex; gap:30px; flex-wrap:wrap;">';
    // Columna izquierda: steems y pesos.
    $html .= '<div style="flex:1; min-width:280px;">';
    $html .= '<table style="width:100%; font-size:12px;">';
    $html .= '<tr><td style="padding:2px 8px; font-weight:bold; color:#88010e;">TOTAL FULL:</td><td style="padding:2px 8px; text-align:right; font-weight:bold;">'.number_format($total_fulles, 2).'</td></tr>';
    $html .= $filas_izq;
    $html .= '<tr style="border-top:2px solid #88010e;"><td style="padding:4px 8px; font-weight:bold;">TOTAL STEEMS:</td><td style="padding:4px 8px; text-align:right; font-weight:bold;">'.number_format($total_tallos).'</td></tr>';
    $html .= '<tr><td style="padding:2px 8px; font-weight:bold;">TOTAL WEIGHT:</td><td style="padding:2px 8px; text-align:right; font-weight:bold;">'.number_format($total_peso, 2).'</td></tr>';
    $html .= '</table>';
    $html .= '</div>';
    // Columna derecha: montos.
    $html .= '<div style="flex:1; min-width:280px;">';
    $html .= '<table style="width:100%; font-size:12px;">';
    $html .= $filas_der;
    $html .= '<tr><td style="padding:2px 8px;">COMMISSION:</td><td style="padding:2px 8px; text-align:right; font-weight:bold;">'.number_format($comision, 2).'</td></tr>';
    $html .= '<tr><td style="padding:2px 8px;">AWB + EXTRAS:</td><td style="padding:2px 8px; text-align:right; font-weight:bold;">'.number_format($extras, 2).'</td></tr>';
    $html .= '<tr style="border-top:2px solid #88010e;"><td style="padding:4px 8px; font-weight:bold; color:#88010e; font-size:14px;">TOTAL INVOICE:</td><td style="padding:4px 8px; text-align:right; font-weight:bold; color:#88010e; font-size:14px;">'.number_format($total_invoice, 2).'</td></tr>';
    $html .= '</table>';
    $html .= '</div>';
    $html .= '</div>';

    // Datos bancarios del cliente (cliente.DATOSBANCARIOS). Si esta vacio o
    // NULL, no se muestra la seccion.
    if(!empty($datos_bancarios))
        {
        $html .= '<div style="margin-top:22px; padding:12px; background:#f7f7f7; border:1px solid #ddd; border-radius:4px; font-size:12px; line-height:1.7;">';
        $html .= '<div style="color:#88010e; font-weight:bold; margin-bottom:8px;">BANK INFORMATION</div>';
        $html .= '<pre style="font-size:12px; font-family:monospace; white-space:pre-wrap; margin:0;">'.htmlspecialchars($datos_bancarios).'</pre>';
        $html .= '</div>';
        }

    return $html;
    }

// HTML completo del detalle del invoice: secciones de grid por producto +
// cobros + totales + datos bancarios. Se recarga completo tras cada edicion.
function detalle_factura_cliente_dsft($codigo_factura_cliente)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_factura_cliente = (int)$codigo_factura_cliente;
    if($codigo_factura_cliente <= 0)
        return "Invoice invalido";

    $cms       = lista_cms_factura_cliente_dsft($codigo_factura_cliente);
    $total_cms = count($cms);

    // Detalle con grupo de producto (ORDENGRUPO desde tipo_producto.CAMPOE1).
    $sql = "SELECT d.CODIGO AS CODIGO, d.PRODUCTO AS PRODUCTO, d.FINCA AS FINCA,
        d.VARIEDAD AS VARIEDAD, d.LARGO AS LARGO, d.TALLOSTOTAL AS TALLOSTOTAL,
        d.PRECIOUNITARIO AS PRECIOUNITARIO, d.PRECIOTOTAL AS PRECIOTOTAL,
        d.FB AS FB, d.NUMEROCAJA AS NUMEROCAJA, d.TIPOCAJA AS TIPOCAJA,
        COALESCE((
            SELECT MIN(NULLIF(tp.CAMPOE1, 0))
            FROM tipo_producto tp
            WHERE UPPER(TRIM(tp.NOMBRE)) = UPPER(TRIM(d.PRODUCTO))
               OR UPPER(TRIM(tp.NOMBREINGLES)) = UPPER(TRIM(d.PRODUCTO))
               OR UPPER(TRIM(tp.NOMBRE)) LIKE CONCAT(UPPER(TRIM(d.PRODUCTO)), '%')
               OR UPPER(TRIM(tp.NOMBREINGLES)) LIKE CONCAT(UPPER(TRIM(d.PRODUCTO)), '%')
        ), 99) AS ORDENGRUPO
        FROM detalle_factura_cliente d
        WHERE d.CODIGOFACTURACLIENTE = ".$codigo_factura_cliente."
          AND d.ESTADO >= 0
        ORDER BY ORDENGRUPO, d.PRODUCTO, d.INDICELINEA, d.FINCA, d.NUMEROCAJA";
    $res   = mysqli_query($link, $sql);
    $total = ($res) ? mysqli_num_rows($res) : 0;

    // Agrupar por PRODUCTO manteniendo el orden.
    $grupos       = array();
    $orden_grupos = array();
    for($i=1; $i<=$total; $i++)
        {
        $fila = mysqli_fetch_assoc($res);
        $prod = strtoupper(trim((string)$fila["PRODUCTO"]));
        if($prod == "")
            $prod = "OTRO";
        if(!isset($grupos[$prod]))
            {
            $grupos[$prod]  = array();
            $orden_grupos[] = $prod;
            }
        $grupos[$prod][] = $fila;
        }

    $titulos_producto = array(
        'ROSA' => 'ROSES', 'CLAVEL' => 'CARNATIONS',
        'GYPSOPHILA' => 'GYPSOPHILA', 'GYPSO' => 'GYPSOPHILA',
        'HIDRANGEA' => 'HYDRANGEAS', 'ALSTROEMERIA' => 'ALSTROEMERIA',
        'CARNATION' => 'CARNATIONS', 'SPRAY' => 'SPRAY ROSES',
        'ROSA SPRAY' => 'SPRAY ROSES', 'CLAVEL SPRAY' => 'SPRAY CARNATIONS'
        );

    $html = "";
    if($total == 0)
        $html .= '<p style="color:#888; text-align:center; padding:20px;">No hay lineas de detalle en este invoice.</p>';

    $total_grupos = count($orden_grupos);
    for($g=1; $g<=$total_grupos; $g++)
        {
        $nombre_grupo = $orden_grupos[$g-1];
        $lineas       = $grupos[$nombre_grupo];
        $total_lineas = count($lineas);
        $titulo       = isset($titulos_producto[$nombre_grupo]) ? $titulos_producto[$nombre_grupo] : $nombre_grupo;

        $html .= '<div style="margin-top:14px;">';
        $html .= '<div style="background:#88010e; color:#fff; font-weight:bold; font-size:13px; padding:5px 10px; border-radius:4px 4px 0 0;">'.htmlspecialchars($titulo, ENT_QUOTES, "UTF-8").'</div>';
        $html .= '<table class="grid_invoice_detalle" style="width:100%; border-collapse:collapse; font-size:11px;">';
        $html .= '<tr style="background:#970202; color:#fff;">';
        $html .= '<th style="padding:3px 4px;">FB</th>';
        $html .= '<th style="padding:3px 4px;">FARM</th>';
        $html .= '<th style="padding:3px 4px;">VARIETY</th>';
        for($c=0; $c<$total_cms; $c++)
            $html .= '<th style="padding:3px 3px; width:32px; text-align:center;">'.$cms[$c].'</th>';
        $html .= '<th style="padding:3px 4px; text-align:right;">ST PRICE</th>';
        $html .= '<th style="padding:3px 4px; text-align:right;">TOTAL</th>';
        $html .= '</tr>';

        // Acumuladores de la seccion.
        $tot_fb     = 0;
        $tot_cm     = array();
        for($tc=0; $tc<$total_cms; $tc++)
            $tot_cm[$tc] = 0;
        $tot_costo  = 0;

        for($l=1; $l<=$total_lineas; $l++)
            {
            $d            = $lineas[$l-1];
            $codigo_linea = (int)$d["CODIGO"];
            $fb           = (float)$d["FB"];
            $fb_disp      = _fmt_fb_fc($fb);
            $largo        = ($d["LARGO"] !== null) ? (int)$d["LARGO"] : null;
            $tallos       = ($d["TALLOSTOTAL"] !== null) ? (int)$d["TALLOSTOTAL"] : null;
            $finca_disp   = htmlspecialchars(strtoupper((string)$d["FINCA"]), ENT_QUOTES, "UTF-8");
            $var_disp     = htmlspecialchars(strtoupper((string)$d["VARIEDAD"]), ENT_QUOTES, "UTF-8");

            $bg = ($l % 2 == 0) ? "#f9f9f9" : "#fff";
            $html .= '<tr data-codigo="'.$codigo_linea.'" style="background:'.$bg.';">';
            $html .= '<td style="padding:2px 4px; text-align:center; border:1px solid #ddd;">'.$fb_disp.'</td>';
            $html .= '<td style="padding:2px 4px; border:1px solid #ddd;">'.$finca_disp.'</td>';
            $html .= '<td class="celda_editable_fc" data-codigo="'.$codigo_linea.'" data-campo="VARIEDAD" style="padding:2px 4px; border:1px solid #ddd; cursor:pointer;">'.$var_disp.'</td>';

            for($c=0; $c<$total_cms; $c++)
                {
                $val = "";
                if($largo !== null && $largo == $cms[$c] && $tallos !== null)
                    {
                    $val = (string)$tallos;
                    $tot_cm[$c] += $tallos;
                    }
                $html .= '<td class="celda_editable_fc celda_cm_fc" data-codigo="'.$codigo_linea.'" data-campo="CM_'.$cms[$c].'" style="padding:2px 3px; text-align:center; border:1px solid #ddd; cursor:pointer;">'.$val.'</td>';
                }

            $precio_u = ($d["PRECIOUNITARIO"] !== null) ? number_format((float)$d["PRECIOUNITARIO"], 2) : "";
            $precio_t = ($d["PRECIOTOTAL"] !== null) ? number_format((float)$d["PRECIOTOTAL"], 2) : "";
            $html .= '<td class="celda_editable_fc" data-codigo="'.$codigo_linea.'" data-campo="PRECIOUNITARIO" style="padding:2px 4px; text-align:right; border:1px solid #ddd; cursor:pointer;">'.$precio_u.'</td>';
            $html .= '<td style="padding:2px 4px; text-align:right; border:1px solid #ddd;">'.$precio_t.'</td>';
            $html .= '</tr>';

            $tot_fb += $fb;
            if($d["PRECIOTOTAL"] !== null)
                $tot_costo += (float)$d["PRECIOTOTAL"];
            }

        // Fila TOTAL de la seccion, resaltada (#084): fondo rosado de la paleta
        // del invoice (el crimson #88010e aclarado: #f2d7da), negrita en
        // crimson y borde superior crimson. Lo mismo en el Excel y el PDF. En
        // blanco y negro queda gris claro con letras oscuras. La negrita va
        // con <strong>: la fuente de la consola (Open Sans) solo tiene un
        // grosor y el bold de CSS no se nota; metro usa "Open Sans Bold" en
        // <strong>.
        $borde_total = 'border:1px solid #d9a8ad; border-top:2px solid #88010e;';
        $html .= '<tr class="fila_total_seccion_fc" style="background:#f2d7da; color:#88010e; font-weight:bold;">';
        $html .= '<td style="padding:3px 4px; text-align:center; '.$borde_total.'"><strong>'.number_format($tot_fb, 2).'</strong></td>';
        $html .= '<td style="padding:3px 4px; '.$borde_total.'"><strong>TOTAL</strong></td>';
        $html .= '<td style="padding:3px 4px; '.$borde_total.'"></td>';
        for($c=0; $c<$total_cms; $c++)
            $html .= '<td style="padding:3px 3px; text-align:center; '.$borde_total.'">'.(($tot_cm[$c] > 0) ? '<strong>'.$tot_cm[$c].'</strong>' : "").'</td>';
        $html .= '<td style="padding:3px 4px; '.$borde_total.'"></td>';
        $html .= '<td style="padding:3px 4px; text-align:right; '.$borde_total.'"><strong>'.number_format($tot_costo, 2).'</strong></td>';
        $html .= '</tr>';
        $html .= '</table>';
        $html .= '</div>';
        }

    // Seccion de cobros.
    $html .= lista_cobros_factura_cliente_dsft($codigo_factura_cliente);

    // Totales generales + datos bancarios.
    $html .= render_totales_factura_cliente_dsft($codigo_factura_cliente);

    // #084: la etiqueta EN BALANCE de la consola se repinta con este dato.
    $html .= html_estado_balance_invoice_dsft($codigo_factura_cliente);

    return $html;
    }

// EXCEL DEL INVOICE (PhpSpreadsheet). Endpoint de DESCARGA: manda headers de
// xlsx y escribe a php://output. Con $formato "pdf_datos" (#082, envio por
// correo) no sirve nada: arma el mismo Excel del boton PDF, lo convierte a PDF
// por Drive (pdf_desde_xlsx_drive_dsft) y DEVUELVE array("OK" => true, "PDF"
// => binario, "NOMBRE" => nombre del .pdf) o array("OK" => false, "ERROR" =>
// texto para la persona; el detalle va a error_log). Mismo patron que generar_consolidado_dsft pero
// leyendo de factura_cliente / detalle_factura_cliente, SIN columnas internas
// (FARM PR / F TOTAL / PROFIT), CON seccion de cobros y datos bancarios.
function generar_excel_factura_cliente_dsft($codigo_factura_cliente, $formato = "xlsx")
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_factura_cliente = (int)$codigo_factura_cliente;
    $formato                = strtolower(trim((string)$formato));

    require_once __DIR__ . '/vendor/autoload.php';

    // 1) Cabecera del invoice + datos bancarios del cliente (via marcacion).
    $sql_cab = "SELECT fc.NUMEROINVOICE AS NUMEROINVOICE, fc.FECHAINVOICE AS FECHAINVOICE,
        fc.FECHAVUELO AS FECHAVUELO, fc.NOMBREMARCACION AS NOMBREMARCACION,
        fc.PAIS AS PAIS, fc.LABEL AS LABEL, fc.AWB AS AWB,
        fc.TOTALFLORES AS TOTALFLORES, fc.TOTALCOBROS AS TOTALCOBROS,
        fc.TOTALINVOICE AS TOTALINVOICE, fc.TOTALFULLES AS TOTALFULLES,
        fc.TOTALTALLOS AS TOTALTALLOS, fc.TOTALPESO AS TOTALPESO,
        c.DATOSBANCARIOS AS DATOSBANCARIOS
        FROM factura_cliente fc
        LEFT JOIN marcacion m ON fc.CODIGOMARCACION = m.CODIGO
        LEFT JOIN cliente c ON m.CODIGOCLIENTE = c.CODIGO
        WHERE fc.CODIGO = ".$codigo_factura_cliente;
    $res_cab = mysqli_query($link, $sql_cab);
    if(!$res_cab || mysqli_num_rows($res_cab) == 0)
        {
        if($formato == "pdf_datos")
            return array("OK" => false, "ERROR" => "Invoice no encontrado");
        echo "Invoice no encontrado";
        return;
        }
    $cab             = mysqli_fetch_assoc($res_cab);
    $datos_bancarios = (string)$cab["DATOSBANCARIOS"];

    $num_invoice = (trim((string)$cab["NUMEROINVOICE"]) != "") ? (string)$cab["NUMEROINVOICE"] : (string)$codigo_factura_cliente;

    // 2) Detalle agrupado por producto.
    $sql_det = "SELECT d.NUMEROCAJA AS NUMEROCAJA, d.TIPOCAJA AS TIPOCAJA,
        d.PRODUCTO AS PRODUCTO, d.FINCA AS FINCA, d.VARIEDAD AS VARIEDAD,
        d.LARGO AS LARGO, d.TALLOSTOTAL AS TALLOSTOTAL, d.FB AS FB,
        d.PRECIOUNITARIO AS PRECIOUNITARIO, d.PRECIOTOTAL AS PRECIOTOTAL,
        COALESCE((
            SELECT MIN(NULLIF(tp.CAMPOE1, 0))
            FROM tipo_producto tp
            WHERE UPPER(TRIM(tp.NOMBRE)) = UPPER(TRIM(d.PRODUCTO))
               OR UPPER(TRIM(tp.NOMBREINGLES)) = UPPER(TRIM(d.PRODUCTO))
               OR UPPER(TRIM(tp.NOMBRE)) LIKE CONCAT(UPPER(TRIM(d.PRODUCTO)), '%')
               OR UPPER(TRIM(tp.NOMBREINGLES)) LIKE CONCAT(UPPER(TRIM(d.PRODUCTO)), '%')
        ), 99) AS ORDENGRUPO
        FROM detalle_factura_cliente d
        WHERE d.CODIGOFACTURACLIENTE = ".$codigo_factura_cliente."
          AND d.ESTADO >= 0
        ORDER BY ORDENGRUPO, d.PRODUCTO, d.INDICELINEA, d.FINCA, d.NUMEROCAJA";
    $res_det   = mysqli_query($link, $sql_det);
    $total_det = ($res_det) ? mysqli_num_rows($res_det) : 0;

    $grupos = array();
    for($di=1; $di<=$total_det; $di++)
        {
        $fila = mysqli_fetch_assoc($res_det);
        $prod = strtoupper(trim((string)$fila["PRODUCTO"]));
        if($prod == "")
            $prod = "OTRO";
        if(!isset($grupos[$prod]))
            $grupos[$prod] = array();
        $grupos[$prod][] = $fila;
        }

    // 3) Construir el Excel.
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet       = $spreadsheet->getActiveSheet();
    // NOTA: el fondo blanco NO se aplica como estilo por defecto de toda la hoja
    // (marcaria todas las celdas como usadas y Google Drive generaria paginas en
    // blanco al exportar a PDF). Se aplica al final solo al rango con datos.
    $sheet->setTitle('Invoice');

    // Logo de la empresa embebido en A1 (queda dentro del .xlsx).
    $ruta_logo = __DIR__ . '/images/logo_diva_esp.png';
    if(file_exists($ruta_logo))
        {
        $logo = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
        $logo->setName('Logo');
        $logo->setDescription('Logo DIVA');
        $logo->setPath($ruta_logo);
        $logo->setCoordinates('A1');
        // PNG nativo 420x156 (proporcion 2.69). Con proporcion ACTIVADA y fijando
        // solo el ancho, el alto se ajusta automatico sin deformar. 396px = ~10,5 cm
        // de ancho (330 +20%). No llamar setHeight/setWidthAndHeight: con proporcion
        // en false varias versiones de PhpSpreadsheet ignoran el tamano y usan el nativo.
        $logo->setResizeProportional(true);
        $logo->setWidth(396);
        $logo->setWorksheet($sheet);
        }

    $cms       = lista_cms_factura_cliente_dsft($codigo_factura_cliente);
    $total_cms = count($cms);

    // Las columnas de cm arrancan en D, una por medida. ST PRICE y TOTAL van
    // inmediatamente despues de la ultima medida, asi que sus letras dependen
    // de cuantas medidas tenga el invoice: con 12 medidas eran P y Q,
    // con 14 son R y S. $col_ultima es la ultima columna de la tabla y se usa
    // en los rangos de estilo, el fondo blanco y el area de impresion.
    $indice_primera_cm = 4;
    $col_precio = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($indice_primera_cm + $total_cms);
    $col_total  = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($indice_primera_cm + $total_cms + 1);
    $col_ultima = $col_total;

    // Anchos de columna: A=FB, B=FARM, C=VARIETY, una por cada medida desde D,
    // y al final ST PRICE y TOTAL.
    $sheet->getColumnDimension('A')->setWidth(5);
    $sheet->getColumnDimension('B')->setWidth(22);
    $sheet->getColumnDimension('C')->setWidth(22);
    $col_letra = 'D';
    for($c=0; $c<$total_cms; $c++)
        {
        $sheet->getColumnDimension($col_letra)->setWidth(7);
        $col_letra++;
        }
    $sheet->getColumnDimension($col_precio)->setWidth(9);
    $sheet->getColumnDimension($col_total)->setWidth(10);

    // --- HEADER ---
    // Datos superiores a la derecha: titulos en negrita en F, valores en H (filas 1-6).
    $sheet->setCellValue('F1', 'INVOICE NUM:');
    $sheet->setCellValue('H1', $num_invoice);
    $sheet->setCellValue('F2', 'SHIP DATE:');
    $sheet->setCellValue('H2', $cab["FECHAVUELO"]);
    $sheet->setCellValue('F3', 'CUSTOMER NAME:');
    $sheet->setCellValue('H3', strtoupper((string)$cab["NOMBREMARCACION"]));
    $sheet->setCellValue('F4', 'ADRESS:');
    $sheet->setCellValue('H4', strtoupper((string)$cab["PAIS"]));
    $sheet->setCellValue('F5', 'LABEL:');
    $sheet->setCellValue('H5', strtoupper((string)$cab["LABEL"]));
    $sheet->setCellValue('F6', 'AWB NUMBER:');
    // AWB como TEXTO explicito: si no, Excel lo interpreta como numero y lo
    // muestra en notacion cientifica (1E+12).
    $sheet->setCellValueExplicit('H6', (string)$cab["AWB"], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $sheet->getStyle('F1:F6')->getFont()->setBold(true);

    // Info de la empresa, debajo del logo (columna A, filas 9-11).
    $sheet->setCellValue('A9', 'DIVA FLOREX S.A.S.  RUC 1793189840001');
    $sheet->setCellValue('A10', 'Av. 6 de Diciembre N34-155 Dpt 84, Quito, Ecuador');
    $sheet->setCellValue('A11', 'Phone number: +593999135857, +59326010256');

    $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

    // El detalle (ROSES, ...) arranca en la fila 14.
    $fila_actual = 14;

    $titulos_producto = array(
        'ROSA' => 'ROSES', 'CLAVEL' => 'CARNATIONS',
        'GYPSOPHILA' => 'GYPSOPHILA', 'GYPSO' => 'GYPSOPHILA',
        'HIDRANGEA' => 'HYDRANGEAS', 'ALSTROEMERIA' => 'ALSTROEMERIA',
        'CARNATION' => 'CARNATIONS', 'SPRAY' => 'SPRAY ROSES',
        'ROSA SPRAY' => 'SPRAY ROSES', 'CLAVEL SPRAY' => 'SPRAY CARNATIONS'
        );

    // --- SECCIONES POR PRODUCTO ---
    $keys_grupos  = array_keys($grupos);
    $total_grupos = count($keys_grupos);
    // Filas con relleno de color: el fondo blanco del rango con datos las pisa,
    // asi que se guardan aqui y se re-aplica el relleno al final. Encabezados =
    // crimson; totales de seccion y gran total = gris claro.
    $filas_encabezado    = array();
    $filas_total_seccion = array();
    $fila_total_invoice  = 0;
    for($g=0; $g<$total_grupos; $g++)
        {
        $nombre_grupo = $keys_grupos[$g];
        $lineas       = $grupos[$nombre_grupo];
        $total_lineas = count($lineas);
        $titulo       = isset($titulos_producto[$nombre_grupo]) ? $titulos_producto[$nombre_grupo] : strtoupper($nombre_grupo);

        // Titulo de la seccion centrado sobre toda la tabla (merge A hasta la
        // ultima columna).
        $sheet->mergeCells('A'.$fila_actual.':'.$col_ultima.$fila_actual);
        $sheet->setCellValue('A'.$fila_actual, $titulo);
        $sheet->getStyle('A'.$fila_actual)->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A'.$fila_actual)->getAlignment()->setHorizontal('center');
        $fila_actual++;

        $headers = array('FB', 'FARM', 'VARIETY');
        for($c=0; $c<$total_cms; $c++)
            $headers[] = $cms[$c].'cm';
        $headers[] = 'ST PRICE';
        $headers[] = 'TOTAL';

        $col           = 'A';
        $total_headers = count($headers);
        for($h=0; $h<$total_headers; $h++)
            {
            $sheet->setCellValue($col.$fila_actual, $headers[$h]);
            $col++;
            }
        $sheet->getStyle('A'.$fila_actual.':'.$col_ultima.$fila_actual)->applyFromArray(
            array(
            'font'      => array('bold' => true, 'color' => array('rgb' => 'FFFFFF'), 'size' => 9),
            'fill'      => array('fillType' => 'solid', 'startColor' => array('rgb' => '88010E')),
            'alignment' => array('horizontal' => 'center')
            ));
        $filas_encabezado[] = $fila_actual;
        $fila_actual++;

        $total_fb        = 0;
        $total_cms_grupo = array();
        for($tc=0; $tc<$total_cms; $tc++)
            $total_cms_grupo[$tc] = 0;
        $total_costo_grupo = 0;

        for($l=0; $l<$total_lineas; $l++)
            {
            $lin    = $lineas[$l];
            $largo  = ($lin["LARGO"] !== null) ? (int)$lin["LARGO"] : null;
            $tallos = ($lin["TALLOSTOTAL"] !== null) ? (int)$lin["TALLOSTOTAL"] : null;
            $fb     = (float)$lin["FB"];

            $sheet->setCellValue('A'.$fila_actual, ($fb > 0) ? $fb : "");
            $sheet->setCellValue('B'.$fila_actual, strtoupper((string)$lin["FINCA"]));
            $sheet->setCellValue('C'.$fila_actual, strtoupper((string)$lin["VARIEDAD"]));

            if($largo !== null && $tallos !== null)
                {
                $idx_cm = array_search($largo, $cms);
                if($idx_cm !== false)
                    {
                    $col_cm = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($indice_primera_cm + $idx_cm);
                    $sheet->setCellValue($col_cm.$fila_actual, $tallos);
                    $total_cms_grupo[$idx_cm] += $tallos;
                    }
                }

            if($lin["PRECIOUNITARIO"] !== null)
                $sheet->setCellValue($col_precio.$fila_actual, (float)$lin["PRECIOUNITARIO"]);
            if($lin["PRECIOTOTAL"] !== null)
                $sheet->setCellValue($col_total.$fila_actual, (float)$lin["PRECIOTOTAL"]);
            $sheet->getStyle($col_precio.$fila_actual.':'.$col_ultima.$fila_actual)->getNumberFormat()->setFormatCode('#,##0.00');

            $total_fb += $fb;
            if($lin["PRECIOTOTAL"] !== null)
                $total_costo_grupo += (float)$lin["PRECIOTOTAL"];

            $sheet->getStyle('A'.$fila_actual.':'.$col_ultima.$fila_actual)->applyFromArray(
                array('borders' => array('allBorders' => array(
                    'borderStyle' => 'thin', 'color' => array('rgb' => 'CCCCCC')
                    ))));
            $sheet->getStyle('A'.$fila_actual)->getAlignment()->setHorizontal('center');
            $sheet->getStyle('D'.$fila_actual.':'.$col_ultima.$fila_actual)->getAlignment()->setHorizontal('right');
            $sheet->getStyle('A'.$fila_actual.':'.$col_ultima.$fila_actual)->getFont()->setSize(9);
            $fila_actual++;
            }

        // Fila TOTAL de la seccion: la SUMA de FB va en la columna A (FB), sin la
        // palabra "TOTAL", con 2 decimales como en la vista del invoice. Las
        // demas columnas mantienen sus sumas.
        $sheet->setCellValue('A'.$fila_actual, ($total_fb > 0) ? $total_fb : "");
        $sheet->getStyle('A'.$fila_actual)->getNumberFormat()->setFormatCode('0.00');
        for($tc=0; $tc<$total_cms; $tc++)
            {
            $col_cm = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($indice_primera_cm + $tc);
            if($total_cms_grupo[$tc] > 0)
                $sheet->setCellValue($col_cm.$fila_actual, $total_cms_grupo[$tc]);
            }
        $sheet->setCellValue($col_total.$fila_actual, $total_costo_grupo);
        $sheet->getStyle($col_total.$fila_actual)->getNumberFormat()->setFormatCode('#,##0.00');
        // Celdas de total claramente delimitadas y resaltadas (#084): negrita en
        // crimson, fondo rosado de la paleta del invoice (F2D7DA, el crimson
        // 88010E aclarado), bordes finos y borde superior crimson mas marcado.
        // En blanco y negro el fondo queda gris claro y las letras oscuras.
        // Numeros a la derecha, FB centrado.
        $sheet->getStyle('A'.$fila_actual.':'.$col_ultima.$fila_actual)->applyFromArray(
            array(
            'font'      => array('bold' => true, 'size' => 9, 'color' => array('rgb' => '88010E')),
            'borders'   => array(
                'allBorders' => array('borderStyle' => 'thin', 'color' => array('rgb' => 'D9A8AD')),
                'top'        => array('borderStyle' => 'medium', 'color' => array('rgb' => '88010E'))
                ),
            'fill'      => array('fillType' => 'solid', 'startColor' => array('rgb' => 'F2D7DA')),
            'alignment' => array('horizontal' => 'right')
            ));
        $sheet->getStyle('A'.$fila_actual)->getAlignment()->setHorizontal('center');
        $filas_total_seccion[] = $fila_actual;
        $fila_actual += 3;
        }

    // --- SECCION DE COBROS ---
    $sql_cob = "SELECT cf.NOMBRECOBRO AS NOMBRECOBRO, cf.MONTO AS MONTO,
        cf.PORCENTAJE AS PORCENTAJE, cf.BASEPORCENTAJE AS BASEPORCENTAJE,
        tc.NOMBRE AS NOMBRETIPO
        FROM cobro_factura_cliente cf
        LEFT JOIN tipo_cobro tc ON cf.CODIGOTIPOCOBRO = tc.CODIGO
        WHERE cf.CODIGOFACTURACLIENTE = ".$codigo_factura_cliente."
          AND cf.ESTADO >= 0
        ORDER BY cf.CODIGO";
    $res_cob   = mysqli_query($link, $sql_cob);
    $total_cob = ($res_cob) ? mysqli_num_rows($res_cob) : 0;

    $sheet->setCellValue('A'.$fila_actual, 'ADDITIONAL CHARGES');
    $sheet->getStyle('A'.$fila_actual)->getFont()->setBold(true)->setSize(11);
    $fila_actual++;

    $sheet->setCellValue('C'.$fila_actual, 'NAME');
    $sheet->setCellValue($col_precio.$fila_actual, 'AMOUNT');
    $sheet->getStyle('A'.$fila_actual.':'.$col_ultima.$fila_actual)->applyFromArray(
        array(
        'font' => array('bold' => true, 'color' => array('rgb' => 'FFFFFF'), 'size' => 9),
        'fill' => array('fillType' => 'solid', 'startColor' => array('rgb' => '88010E'))
        ));
    $filas_encabezado[] = $fila_actual;
    $fila_actual++;

    $suma_cobros = 0;
    for($ci=1; $ci<=$total_cob; $ci++)
        {
        $co    = mysqli_fetch_assoc($res_cob);
        $monto = (float)$co["MONTO"];
        $suma_cobros += $monto;
        $sheet->setCellValue('C'.$fila_actual, strtoupper((string)$co["NOMBRECOBRO"]));
        $sheet->setCellValue($col_precio.$fila_actual, $monto);
        $sheet->getStyle($col_precio.$fila_actual)->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle($col_precio.$fila_actual)->getAlignment()->setHorizontal('right');
        $sheet->getStyle('A'.$fila_actual.':'.$col_ultima.$fila_actual)->getFont()->setSize(9);
        $fila_actual++;
        }

    // Fila TOTAL de la tabla de cobros (suma de todos los cobros).
    $sheet->setCellValue('C'.$fila_actual, 'TOTAL CHARGES');
    $sheet->setCellValue($col_precio.$fila_actual, $suma_cobros);
    $sheet->getStyle($col_precio.$fila_actual)->getNumberFormat()->setFormatCode('#,##0.00');
    $sheet->getStyle('C'.$fila_actual.':'.$col_ultima.$fila_actual)->applyFromArray(
        array(
        'font'    => array('bold' => true, 'size' => 9),
        'borders' => array('top' => array('borderStyle' => 'medium', 'color' => array('rgb' => '333333')))
        ));
    $sheet->getStyle($col_precio.$fila_actual)->getAlignment()->setHorizontal('right');
    $fila_actual++;

    // Separacion entre la tabla ADDITIONAL CHARGES y el bloque de totales.
    $fila_actual += 3;

    // --- BLOQUE DE TOTALES (dos columnas, mismos valores que la pantalla
    // render_totales_factura_cliente_dsft). IZQ = steems/pesos, DER = precios. ---

    // Steems y flores por producto (mismo query que render_totales).
    $sql_grp = "SELECT
        COALESCE((
            SELECT MIN(NULLIF(tp.CAMPOE1, 0))
            FROM tipo_producto tp
            WHERE UPPER(TRIM(tp.NOMBRE)) = UPPER(TRIM(d.PRODUCTO))
               OR UPPER(TRIM(tp.NOMBREINGLES)) = UPPER(TRIM(d.PRODUCTO))
               OR UPPER(TRIM(tp.NOMBRE)) LIKE CONCAT(UPPER(TRIM(d.PRODUCTO)), '%')
               OR UPPER(TRIM(tp.NOMBREINGLES)) LIKE CONCAT(UPPER(TRIM(d.PRODUCTO)), '%')
        ), 99) AS ORDENGRUPO,
        UPPER(TRIM(d.PRODUCTO)) AS PRODUCTO,
        SUM(d.TALLOSTOTAL) AS STEEMS,
        SUM(d.PRECIOTOTAL) AS FLORES
        FROM detalle_factura_cliente d
        WHERE d.CODIGOFACTURACLIENTE = ".$codigo_factura_cliente."
          AND d.ESTADO >= 0
        GROUP BY UPPER(TRIM(d.PRODUCTO))
        ORDER BY ORDENGRUPO, PRODUCTO";
    $res_grp    = mysqli_query($link, $sql_grp);
    $total_grp  = ($res_grp) ? mysqli_num_rows($res_grp) : 0;
    $grupos_tot = array();
    for($i=1; $i<=$total_grp; $i++)
        {
        $g      = mysqli_fetch_assoc($res_grp);
        $prod   = strtoupper(trim((string)$g["PRODUCTO"]));
        $titulo = isset($titulos_producto[$prod]) ? $titulos_producto[$prod] : $prod;
        $grupos_tot[$i] = array(
            'TITULO' => $titulo,
            'STEEMS' => (int)$g["STEEMS"],
            'FLORES' => (float)$g["FLORES"]
            );
        }

    // Comision (tipo 1), extras (el resto) y TOTAL INVOICE: la misma cuenta
    // de la pantalla del invoice y del balance (#083: no la columna
    // TOTALINVOICE).
    $totales_invoice = total_invoice_factura_cliente_dsft($codigo_factura_cliente);
    $comision        = ($totales_invoice !== false) ? $totales_invoice["COMISION"] : 0;
    $extras          = ($totales_invoice !== false) ? $totales_invoice["EXTRAS"] : 0;

    $total_fulles  = (float)$cab["TOTALFULLES"];
    $total_tallos  = (int)$cab["TOTALTALLOS"];
    $total_peso    = (float)$cab["TOTALPESO"];
    $total_invoice = ($totales_invoice !== false) ? $totales_invoice["TOTAL"] : (float)$cab["TOTALINVOICE"];

    $fila_base = $fila_actual;

    // COLUMNA IZQUIERDA (C = etiqueta, D = valor).
    $row = $fila_base;
    $sheet->setCellValue('C'.$row, 'TOTAL FULL:');
    $sheet->setCellValue('D'.$row, number_format($total_fulles, 2));
    $sheet->getStyle('C'.$row.':D'.$row)->getFont()->setBold(true);
    $sheet->getStyle('D'.$row)->getAlignment()->setHorizontal('right');
    $row++;
    for($i=1; $i<=$total_grp; $i++)
        {
        $sheet->setCellValue('C'.$row, '- TOTAL '.$grupos_tot[$i]['TITULO'].' STEEMS:');
        $sheet->setCellValue('D'.$row, number_format($grupos_tot[$i]['STEEMS']));
        $sheet->getStyle('D'.$row)->getFont()->setBold(true);
        $sheet->getStyle('D'.$row)->getAlignment()->setHorizontal('right');
        $row++;
        }
    $sheet->setCellValue('C'.$row, 'TOTAL STEEMS:');
    $sheet->setCellValue('D'.$row, number_format($total_tallos));
    $sheet->getStyle('C'.$row.':D'.$row)->applyFromArray(
        array(
        'font'    => array('bold' => true),
        'borders' => array('top' => array('borderStyle' => 'medium', 'color' => array('rgb' => '333333')))
        ));
    $sheet->getStyle('D'.$row)->getAlignment()->setHorizontal('right');
    $row++;
    $sheet->setCellValue('C'.$row, 'TOTAL WEIGHT:');
    $sheet->setCellValue('D'.$row, number_format($total_peso, 2));
    $sheet->getStyle('C'.$row.':D'.$row)->getFont()->setBold(true);
    $sheet->getStyle('D'.$row)->getAlignment()->setHorizontal('right');
    $row++;
    $fila_fin_izq = $row;

    // COLUMNA DERECHA (F = etiqueta, I = valor).
    $row = $fila_base;
    for($i=1; $i<=$total_grp; $i++)
        {
        $sheet->setCellValue('F'.$row, $grupos_tot[$i]['TITULO'].':');
        $sheet->setCellValue('I'.$row, number_format($grupos_tot[$i]['FLORES'], 2));
        $sheet->getStyle('I'.$row)->getFont()->setBold(true);
        $sheet->getStyle('I'.$row)->getAlignment()->setHorizontal('right');
        $row++;
        }
    $sheet->setCellValue('F'.$row, 'COMMISSION:');
    $sheet->setCellValue('I'.$row, number_format($comision, 2));
    $sheet->getStyle('I'.$row)->getFont()->setBold(true);
    $sheet->getStyle('I'.$row)->getAlignment()->setHorizontal('right');
    $row++;
    $sheet->setCellValue('F'.$row, 'AWB + EXTRAS:');
    $sheet->setCellValue('I'.$row, number_format($extras, 2));
    $sheet->getStyle('I'.$row)->getFont()->setBold(true);
    $sheet->getStyle('I'.$row)->getAlignment()->setHorizontal('right');
    $row++;
    // TOTAL INVOICE resaltado: negrita, borde superior, fondo verde claro.
    $sheet->setCellValue('F'.$row, 'TOTAL INVOICE:');
    $sheet->setCellValue('I'.$row, number_format($total_invoice, 2));
    $sheet->getStyle('F'.$row.':I'.$row)->applyFromArray(
        array(
        'font'    => array('bold' => true, 'size' => 12),
        'borders' => array('top' => array('borderStyle' => 'medium', 'color' => array('rgb' => '333333'))),
        'fill'    => array('fillType' => 'solid', 'startColor' => array('rgb' => 'E6F4EA'))
        ));
    $sheet->getStyle('I'.$row)->getAlignment()->setHorizontal('right');
    $fila_total_invoice = $row;
    $row++;
    $fila_fin_der = $row;

    // Continuar debajo del bloque mas largo, con un renglon de aire.
    $fila_actual = (($fila_fin_izq > $fila_fin_der) ? $fila_fin_izq : $fila_fin_der) + 2;

    // --- DATOS BANCARIOS (cliente.DATOSBANCARIOS, una linea por renglon) ---
    if(trim($datos_bancarios) != "")
        {
        $sheet->setCellValue('A'.$fila_actual, 'BANK INFORMATION');
        $sheet->getStyle('A'.$fila_actual)->getFont()->setBold(true)->setSize(10);
        $fila_actual++;

        $bancos       = preg_split('/\r\n|\r|\n/', $datos_bancarios);
        $total_bancos = count($bancos);
        for($b=0; $b<$total_bancos; $b++)
            {
            $sheet->setCellValue('A'.$fila_actual, $bancos[$b]);
            $sheet->getStyle('A'.$fila_actual)->getFont()->setSize(9);
            $fila_actual++;
            }
        }

    // Eliminar filas vacias despues del contenido para que Google Drive no
    // genere paginas en blanco al exportar a PDF (las celdas con estilo pero
    // sin datos se interpretan como contenido).
    $ultima_fila_con_datos = $fila_actual - 1;
    $max_fila_hoja = $sheet->getHighestRow();
    if($max_fila_hoja > $ultima_fila_con_datos)
        {
        $sheet->removeRow($ultima_fila_con_datos + 1, $max_fila_hoja - $ultima_fila_con_datos);
        }

    // Fondo blanco SOLO en el rango con datos (no en toda la hoja).
    $sheet->getStyle('A1:'.$col_ultima.$ultima_fila_con_datos)->getFill()
        ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
        ->getStartColor()->setRGB('FFFFFF');

    // Re-aplicar SOLO el relleno de las filas con color: el fondo blanco de arriba
    // pisa el relleno (el texto y los bordes sobreviven porque el fill blanco solo
    // toca el relleno). Encabezados = crimson; totales de seccion = rosado
    // (#084); el TOTAL INVOICE del bloque final = verde claro.
    $total_encabezados = count($filas_encabezado);
    for($e=0; $e<$total_encabezados; $e++)
        {
        $fh = $filas_encabezado[$e];
        $sheet->getStyle('A'.$fh.':'.$col_ultima.$fh)->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('88010E');
        }
    $total_tot_secc = count($filas_total_seccion);
    for($t=0; $t<$total_tot_secc; $t++)
        {
        $ft = $filas_total_seccion[$t];
        $sheet->getStyle('A'.$ft.':'.$col_ultima.$ft)->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('F2D7DA');
        }
    if($fila_total_invoice > 0)
        {
        $sheet->getStyle('F'.$fila_total_invoice.':I'.$fila_total_invoice)->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('E6F4EA');
        }

    // Forzar dimensiones de impresion.
    $sheet->getPageSetup()->setPrintArea('A1:'.$col_ultima.$ultima_fila_con_datos);
    $sheet->getPageSetup()->setFitToWidth(1);
    $sheet->getPageSetup()->setFitToHeight(0);

    // Eliminar cualquier hoja extra que PhpSpreadsheet haya creado.
    $cuenta_hojas = $spreadsheet->getSheetCount();
    for($i=$cuenta_hojas; $i>=2; $i--)
        {
        $spreadsheet->removeSheetByIndex($i - 1);
        }

    // 4) Salida segun formato. Limpiar TODO buffer previo para no corromper el
    // binario (xlsx/pdf) con whitespace/warnings de los includes.
    $nombre_archivo = 'INVOICE_'.$codigo_factura_cliente.'_'
        .strtoupper((string)$cab["NOMBREMARCACION"]).'_'.date('Ymd_His').'.xlsx';

    // #082: el PDF para el correo se devuelve, no se sirve.
    if($formato == "pdf_datos")
        {
        $tmp_xlsx = '/tmp/invoice_correo_'.$codigo_factura_cliente.'_'.time().'_'.mt_rand(1000, 9999).'.xlsx';
        try
            {
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save($tmp_xlsx);
            }
        catch(\Throwable $e)
            {
            error_log("generar_excel_factura_cliente_dsft (pdf_datos, xlsx): ".$e->getMessage());
            if(file_exists($tmp_xlsx))
                unlink($tmp_xlsx);
            return array("OK" => false, "ERROR" => "No se pudo generar el PDF del invoice");
            }
        $resultado_pdf = pdf_desde_xlsx_drive_dsft($tmp_xlsx, 'invoice_temp_'.$codigo_factura_cliente.'.xlsx');
        if(file_exists($tmp_xlsx))
            unlink($tmp_xlsx);
        if(!$resultado_pdf["OK"])
            {
            error_log("generar_excel_factura_cliente_dsft (pdf_datos, drive): ".$resultado_pdf["ERROR"]);
            return array("OK" => false, "ERROR" => "No se pudo generar el PDF del invoice");
            }
        return array("OK" => true, "PDF" => $resultado_pdf["PDF"], "NOMBRE" => str_replace('.xlsx', '.pdf', $nombre_archivo));
        }

    while(ob_get_level() > 0)
        ob_end_clean();

    if($formato == "pdf")
        {
        try
            {
            // 1) Guardar xlsx temporal.
            $tmp_xlsx = '/tmp/invoice_'.$codigo_factura_cliente.'_'.time().'.xlsx';
            $writer   = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save($tmp_xlsx);

            // 2) Cliente Google con el token existente.
            $client = new \Google\Client();
            $client->setAuthConfig('/home/u154-6g3keph3vtcn/credenciales_correos/client_secret.json');
            $token_json = file_get_contents('/home/u154-6g3keph3vtcn/credenciales_correos/token.json');
            $token_data = json_decode($token_json, true);
            $client->setAccessToken($token_data);

            // Refrescar el token si expiro (preservando el refresh_token).
            if($client->isAccessTokenExpired())
                {
                $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
                $new_token = $client->getAccessToken();
                $new_token['refresh_token'] = $token_data['refresh_token'];
                file_put_contents('/home/u154-6g3keph3vtcn/credenciales_correos/token.json',
                    json_encode($new_token));
                }

            $drive = new \Google\Service\Drive($client);

            // 3) Subir el xlsx a Drive convirtiendolo a Google Sheet.
            $file_metadata = new \Google\Service\Drive\DriveFile();
            $file_metadata->setName('invoice_temp_'.$codigo_factura_cliente.'.xlsx');
            $file_metadata->setMimeType('application/vnd.google-apps.spreadsheet');

            $contenido_xlsx = file_get_contents($tmp_xlsx);
            $uploaded = $drive->files->create($file_metadata, array(
                'data'       => $contenido_xlsx,
                'mimeType'   => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'uploadType' => 'multipart',
                'fields'     => 'id'
                ));

            $file_id = $uploaded->id;

            // 4) Exportar como PDF.
            $pdf_content = $drive->files->export($file_id, 'application/pdf', array(
                'alt' => 'media'
                ));
            $pdf_body = $pdf_content->getBody()->getContents();

            // 5) Borrar el archivo temporal de Drive.
            $drive->files->delete($file_id);

            // 6) Borrar el xlsx temporal local.
            unlink($tmp_xlsx);

            // 7) Servir el PDF.
            while(ob_get_level() > 0)
                ob_end_clean();

            $nombre_pdf = str_replace('.xlsx', '.pdf', $nombre_archivo);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="'.$nombre_pdf.'"');
            header('Content-Length: '.strlen($pdf_body));
            header('Cache-Control: max-age=0');
            echo $pdf_body;
            exit;
            }
        catch(\Exception $e)
            {
            while(ob_get_level() > 0)
                ob_end_clean();
            echo "Error generando PDF: ".$e->getMessage();
            if(isset($tmp_xlsx) && file_exists($tmp_xlsx))
                unlink($tmp_xlsx);
            // Intentar borrar de Drive si alcanzo a subirse.
            if(isset($drive) && isset($file_id))
                {
                try
                    {
                    $drive->files->delete($file_id);
                    }
                catch(\Exception $e2)
                    {
                    }
                }
            exit;
            }
        }
    else
        {
        // Excel directo a la salida.
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$nombre_archivo.'"');
        header('Cache-Control: max-age=0');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        }

    exit;
    }

// PDF DEL INVOICE: reutiliza el generador de Excel con formato "pdf", que sube
// el xlsx a Google Drive, lo exporta a PDF y lo sirve (mismo patron que
// generar_consolidado_dsft).
function generar_pdf_factura_cliente_dsft($codigo_factura_cliente)
    {
    generar_excel_factura_cliente_dsft($codigo_factura_cliente, "pdf");
    exit;
    }

// ============================================================================
// NOMBRES DE FINCAS (#074): relacionar los nombres de finca que lee la IA
// (factura_finca.FINCA) con las fincas del sistema (proveedor con
// codigo_tipo_proveedor = 1), en la tabla finca_nombre_leido. Una fila por
// nombre leido; un nombre pertenece a una sola finca. Relacionar = insertar la
// fila o reactivarla (ESTADO 1); cambiar de finca = actualizar CODIGOFINCA;
// quitar = ESTADO -1. Lo usa consola_fincas_nombres.php.
// ============================================================================

// Mayusculas sin depender de mbstring (el PHP 5.6 local no lo tiene): con
// mbstring, mb_strtoupper; sin el, strtoupper mas las letras con tilde.
function mayusculas_dsft($texto)
    {
    $texto = utf8_valido_dsft($texto);
    if(function_exists('mb_strtoupper'))
        return mb_strtoupper($texto, 'UTF-8');
    return strtr(strtoupper($texto), array(
        'á' => 'Á', 'é' => 'É', 'í' => 'Í', 'ó' => 'Ó', 'ú' => 'Ú', 'ü' => 'Ü', 'ñ' => 'Ñ'
        ));
    }

// Nombre de finca normalizado: mayusculas, sin espacios al inicio ni al final
// y un solo espacio entre palabras. Es la forma en que se agrupan los nombres
// leidos y se guardan en finca_nombre_leido.NOMBRELEIDO.
function normalizar_nombre_finca_dsft($texto)
    {
    $texto = mayusculas_dsft((string)$texto);
    $texto = preg_replace('/\s+/u', ' ', $texto);
    return trim((string)$texto);
    }

// Cedula ecuatoriana de 10 digitos: el tercer digito de 0 a 5 y el digito
// verificador correcto (modulo 10: coeficientes 2,1,2,1... sobre los 9
// primeros, restando 9 a los productos mayores que 9). Un celular como
// 0968524756 no pasa (tercer digito 6).
function cedula_valida_dsft($cedula)
    {
    $cedula = (string)$cedula;
    if(!preg_match('/^\d{10}$/', $cedula))
        return false;
    if((int)$cedula[2] > 5)
        return false;
    $suma = 0;
    for($i=1; $i<=9; $i++)
        {
        $producto = (int)$cedula[$i-1] * (($i % 2 == 1) ? 2 : 1);
        if($producto > 9)
            $producto -= 9;
        $suma += $producto;
        }
    $verificador = (10 - $suma % 10) % 10;
    return ($verificador == (int)$cedula[9]);
    }

// RUC normalizado: sin espacios ni guiones; con 10 digitos se le agrega "001"
// solo si es una cedula valida (cedula_valida_dsft). Si no queda un RUC de 13
// digitos devuelve "": la IA a veces pone en el RUC la guia, la DAE, el numero
// de factura o un celular.
function ruc_normalizado_dsft($texto)
    {
    $ruc = preg_replace('/[\s\-]+/', '', (string)$texto);
    if(preg_match('/^\d{10}$/', $ruc))
        {
        if(!cedula_valida_dsft($ruc))
            return "";
        $ruc .= "001";
        }
    if(!preg_match('/^\d{13}$/', $ruc))
        return "";
    return $ruc;
    }

// Regla de la mitad: un RUC es el de un nombre leido si esta en al menos la
// mitad de las facturas de ese nombre ($veces de $facturas). Una factura suelta
// con el RUC de otra finca no alcanza. La usan el RUC que muestra la consola
// (nombres_leidos_fincas_dsft), la sugerencia por RUC de la consola
// (tipo_sugerencia_finca_nombre_dsft) y, a traves del RUC del nombre, la finca
// sugerida del consolidado (finca_sugerida_dsft).
function ruc_en_la_mitad_dsft($veces, $facturas)
    {
    $veces = (int)$veces;
    return ($veces > 0 && $veces * 2 >= (int)$facturas);
    }

// Clave para comparar nombres sin importar tildes, espacios ni signos.
function clave_texto_finca_dsft($texto)
    {
    $texto = normalizar_nombre_finca_dsft($texto);
    $texto = strtr($texto, array(
        'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
        'À' => 'A', 'È' => 'E', 'Ì' => 'I', 'Ò' => 'O', 'Ù' => 'U', 'Ç' => 'C'
        ));
    return trim(preg_replace('/[^A-Z0-9]+/', ' ', $texto));
    }

// Clave de un nombre de finca para buscar parecidos: sin tildes, signos ni
// espacios y sin las palabras comunes (tipo de sociedad, flores, fincas...).
// Las letras sueltas seguidas se unen antes de comparar, asi "S.A." queda "SA"
// y "C.L." queda "CL" (se quitan), pero la "A" de "FINCA A" se conserva y no se
// confunde con "FINCA B". Si sin las palabras comunes no queda casi nada, se
// usa el nombre completo sin espacios.
function clave_nombre_finca_dsft($texto)
    {
    $comunes = array(
        "CIA", "CIALTDA", "LTDA", "LIMITADA", "SA", "SAS", "CL", "CA", "SOCIEDAD", "CIVIL", "COMERCIAL",
        "ANONIMA", "COMPANIA", "COMPANY", "CO", "CORP", "CORPORACION", "INC", "LLC", "GROUP", "GRUPO",
        "FLORICOLA", "FLORICULTURA", "AGRICOLA", "AGROINDUSTRIAL", "AGROPECUARIA", "FLOWERS", "FLOWER",
        "FLORES", "ROSES", "ROSE", "ROSAS", "FARMS", "FARM", "GARDEN", "GARDENS", "EXPORT", "EXPORTS",
        "EXPORTADORA", "EXPORTACIONES", "PLANTACIONES", "PLANTACION", "PLANTATIONS", "PLANTATION",
        "ECUADOR", "EC", "DE", "DEL", "LA", "LAS", "LOS", "EL", "Y", "THE", "AND"
        );
    $texto    = clave_texto_finca_dsft($texto);
    $palabras = ($texto == "") ? array() : explode(" ", $texto);
    $total    = count($palabras);

    // Letras sueltas seguidas -> una sola palabra.
    $unidas = array();
    $letras = "";
    for($i=1; $i<=$total; $i++)
        {
        $palabra = $palabras[$i-1];
        if(strlen($palabra) == 1)
            {
            $letras .= $palabra;
            continue;
            }
        if($letras != "")
            {
            $unidas[] = $letras;
            $letras   = "";
            }
        $unidas[] = $palabra;
        }
    if($letras != "")
        $unidas[] = $letras;

    $clave       = "";
    $completa    = "";
    $total_unidas = count($unidas);
    for($i=1; $i<=$total_unidas; $i++)
        {
        $completa .= $unidas[$i-1];
        if(in_array($unidas[$i-1], $comunes, true))
            continue;
        $clave .= $unidas[$i-1];
        }
    if(strlen($clave) < 3)
        return $completa;
    return $clave;
    }

// Dos claves de nombre de finca son parecidas si son iguales, si una contiene
// a la otra (la mas corta con 6 letras o mas) o si casi coinciden (85 % o mas
// por distancia de edicion, con 5 letras o mas). Mejor pocas sugerencias
// buenas que muchas.
function claves_finca_parecidas_dsft($clave_a, $clave_b)
    {
    $clave_a = (string)$clave_a;
    $clave_b = (string)$clave_b;
    if($clave_a == "" || $clave_b == "")
        return false;
    if($clave_a == $clave_b)
        return (strlen($clave_a) >= 3);
    $corta = (strlen($clave_a) <= strlen($clave_b)) ? $clave_a : $clave_b;
    $larga = (strlen($clave_a) <= strlen($clave_b)) ? $clave_b : $clave_a;
    if(strlen($corta) >= 6 && strpos($larga, $corta) !== false)
        return true;
    if(strlen($corta) >= 5 && strlen($larga) <= 255)
        {
        $parecido = 1 - levenshtein($corta, $larga) / strlen($larga);
        if($parecido >= 0.85)
            return true;
        }
    return false;
    }

// Nombres de finca leidos en todas las facturas, agrupados en PHP por su nombre
// normalizado. Por cada nombre: FACTURAS, RUC (el RUC valido mas leido, solo
// si esta en al menos la mitad de sus facturas; si no, vacio), RUCSVALIDOS (los
// RUC validos, para la sugerencia) y RUCSLEIDOS (todo lo leido en RUCFINCA, con
// cuantas veces, para el title). Indexado por nombre. false si falla la consulta.
function nombres_leidos_fincas_dsft()
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    // MySQL agrupa y cuenta: una fila por cada FINCA y RUCFINCA distintos, con
    // cuantas facturas los tienen (lee el indice idx_finca_ruc, no la tabla).
    // Agrupa por el texto exacto, byte a byte (CAST AS BINARY): con la
    // intercalacion de la columna, "Rosas" y "ROSAS" o "VALLE" y "VALLÉ"
    // caerian en un solo grupo, y aca se juntan en PHP como siempre
    // (normalizar_nombre_finca_dsft). CAST AS BINARY sirve con cualquier juego
    // de caracteres de la columna; MIN() devuelve el texto del grupo, que es
    // uno solo. Ordenado por la primera factura de cada grupo: los nombres y
    // los RUC leidos del title quedan en el orden en que aparecieron, igual
    // que leyendo factura por factura.
    $sql = "SELECT
        MIN(FINCA) AS FINCA,
        MIN(RUCFINCA) AS RUCFINCA,
        COUNT(*) AS FACTURAS
        FROM factura_finca
        WHERE FINCA IS NOT NULL
          AND TRIM(FINCA) <> ''
        GROUP BY CAST(FINCA AS BINARY), CAST(RUCFINCA AS BINARY)
        ORDER BY MIN(CODIGO)";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return false;

    $nombres = array();
    $total   = mysqli_num_rows($resultado);
    for($i=1; $i<=$total; $i++)
        {
        $fila     = mysqli_fetch_assoc($resultado);
        $facturas = (int)$fila["FACTURAS"];
        $nombre   = normalizar_nombre_finca_dsft($fila["FINCA"]);
        if($nombre == "")
            continue;
        if(!isset($nombres[$nombre]))
            $nombres[$nombre] = array("FACTURAS" => 0, "RUCSVALIDOS" => array(), "RUCSLEIDOS" => array());
        $nombres[$nombre]["FACTURAS"] += $facturas;
        $leido = trim(utf8_valido_dsft((string)$fila["RUCFINCA"]));
        if($leido == "")
            continue;
        if(!isset($nombres[$nombre]["RUCSLEIDOS"][$leido]))
            $nombres[$nombre]["RUCSLEIDOS"][$leido] = 0;
        $nombres[$nombre]["RUCSLEIDOS"][$leido] += $facturas;
        $ruc = ruc_normalizado_dsft($leido);
        if($ruc == "")
            continue;
        if(!isset($nombres[$nombre]["RUCSVALIDOS"][$ruc]))
            $nombres[$nombre]["RUCSVALIDOS"][$ruc] = 0;
        $nombres[$nombre]["RUCSVALIDOS"][$ruc] += $facturas;
        }

    // RUC mas leido (a igual cantidad, el menor, para que no cambie entre cargas).
    // Queda solo si esta en al menos la mitad de las facturas del nombre
    // (ruc_en_la_mitad_dsft), la misma regla que la sugerencia por RUC.
    $claves       = array_keys($nombres);
    $total_claves = count($claves);
    for($i=1; $i<=$total_claves; $i++)
        {
        $validos = $nombres[$claves[$i-1]]["RUCSVALIDOS"];
        $mejor   = "";
        $rucs    = array_keys($validos);
        $total_r = count($rucs);
        for($r=1; $r<=$total_r; $r++)
            {
            $ruc = (string)$rucs[$r-1];
            if($mejor == "" || $validos[$ruc] > $validos[$mejor] || ($validos[$ruc] == $validos[$mejor] && strcmp($ruc, $mejor) < 0))
                $mejor = $ruc;
            }
        if($mejor != "" && !ruc_en_la_mitad_dsft($validos[$mejor], $nombres[$claves[$i-1]]["FACTURAS"]))
            $mejor = "";
        $nombres[$claves[$i-1]]["RUC"] = $mejor;
        }
    return $nombres;
    }

// Relaciones activas: clave del nombre (clave_texto_finca_dsft: sin tildes,
// signos ni espacios de mas) => CODIGOFINCA. Asi "VALLEVERDE-FARMS S.A.S." y
// "VALLEVERDE FARMS S.A.S." son el mismo nombre, igual que en
// relacion_nombre_finca_dsft. Si quedaran dos filas activas con la misma clave
// (antes del arreglo), manda la de menor CODIGO, la misma que usan relacionar y
// quitar. false si falla la consulta.
function relaciones_nombres_finca_dsft()
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $sql = "SELECT
        NOMBRELEIDO AS NOMBRELEIDO,
        CODIGOFINCA AS CODIGOFINCA
        FROM finca_nombre_leido
        WHERE ESTADO = 1
        ORDER BY CODIGO";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return false;
    $relaciones = array();
    $total      = mysqli_num_rows($resultado);
    for($i=1; $i<=$total; $i++)
        {
        $fila  = mysqli_fetch_assoc($resultado);
        $clave = clave_texto_finca_dsft($fila["NOMBRELEIDO"]);
        if(!isset($relaciones[$clave]))
            $relaciones[$clave] = (int)$fila["CODIGOFINCA"];
        }
    return $relaciones;
    }

// Fincas del sistema: CODIGO, NOMBRE, COMERCIAL y RUC (normalizado; "" si no
// es un RUC de 13 digitos). Indexado por codigo. false si falla la consulta.
function fincas_sistema_dsft()
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $sql = "SELECT
        codigo_proveedor AS CODIGO,
        nombre_proveedor AS NOMBRE,
        nombre_comercial_proveedor AS COMERCIAL,
        identificacion_cuenta_bancaria_proveedor AS IDENTIFICACION
        FROM proveedor
        WHERE codigo_tipo_proveedor = 1
        ORDER BY nombre_proveedor";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return false;
    $fincas = array();
    $total  = mysqli_num_rows($resultado);
    for($i=1; $i<=$total; $i++)
        {
        $fila   = mysqli_fetch_assoc($resultado);
        $codigo = (int)$fila["CODIGO"];
        $fincas[$codigo] = array(
            "CODIGO"    => $codigo,
            "NOMBRE"    => trim(utf8_valido_dsft((string)$fila["NOMBRE"])),
            "COMERCIAL" => trim(utf8_valido_dsft((string)$fila["COMERCIAL"])),
            "RUC"       => ruc_normalizado_dsft($fila["IDENTIFICACION"])
            );
        }
    return $fincas;
    }

// Tipos de proveedor (tipo_proveedor): codigo => nombre. false si falla.
function tipos_proveedor_dsft()
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $sql = "SELECT
        codigo_tipo_proveedor AS CODIGO,
        nombre_tipo_proveedor AS NOMBRE
        FROM tipo_proveedor";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return false;
    $tipos = array();
    $total = mysqli_num_rows($resultado);
    for($i=1; $i<=$total; $i++)
        {
        $fila = mysqli_fetch_assoc($resultado);
        $tipos[(int)$fila["CODIGO"]] = trim(utf8_valido_dsft((string)$fila["NOMBRE"]));
        }
    return $tipos;
    }

// Proveedores que NO son finca (codigo_tipo_proveedor distinto de 1 o vacio),
// para el filtro "Todos los proveedores" de la consola "Nombres de fincas"
// (#078): un nombre leido puede ser de una finca que en el catalogo quedo con
// otro tipo (por ejemplo CARGUERA). Mismos datos que fincas_sistema_dsft mas
// TIPO (nombre del tipo; "SIN TIPO" si no tiene). Las reglas de sugerencia no
// los usan: siguen solo con fincas. false si falla una consulta.
function otros_proveedores_dsft()
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $tipos = tipos_proveedor_dsft();
    if($tipos === false)
        return false;
    $sql = "SELECT
        codigo_proveedor AS CODIGO,
        nombre_proveedor AS NOMBRE,
        nombre_comercial_proveedor AS COMERCIAL,
        identificacion_cuenta_bancaria_proveedor AS IDENTIFICACION,
        codigo_tipo_proveedor AS CODIGOTIPO
        FROM proveedor
        WHERE codigo_tipo_proveedor IS NULL
           OR codigo_tipo_proveedor <> 1
        ORDER BY nombre_proveedor";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return false;
    $otros = array();
    $total = mysqli_num_rows($resultado);
    for($i=1; $i<=$total; $i++)
        {
        $fila        = mysqli_fetch_assoc($resultado);
        $codigo      = (int)$fila["CODIGO"];
        $codigo_tipo = (int)$fila["CODIGOTIPO"];
        $tipo        = (isset($tipos[$codigo_tipo]) && $tipos[$codigo_tipo] != "") ? mayusculas_dsft($tipos[$codigo_tipo]) : "SIN TIPO";
        $otros[$codigo] = array(
            "CODIGO"    => $codigo,
            "NOMBRE"    => trim(utf8_valido_dsft((string)$fila["NOMBRE"])),
            "COMERCIAL" => trim(utf8_valido_dsft((string)$fila["COMERCIAL"])),
            "RUC"       => ruc_normalizado_dsft($fila["IDENTIFICACION"]),
            "TIPO"      => $tipo
            );
        }
    return $otros;
    }

// AJAX: los dos listados de la consola, en JSON.
//   FINCAS:  [{CODIGO, NOMBRE, COMERCIAL, RUC, RELACIONADOS}]
//   OTROS:   [{CODIGO, NOMBRE, COMERCIAL, RUC, TIPO, RELACIONADOS}] (#078):
//            proveedores que no son finca, para "Todos los proveedores".
//   NOMBRES: [{NOMBRE, CLAVE, RUC, RUCSLEIDOS (texto para el title), FACTURAS,
//              CODIGOFINCA (0 sin relacion)}]
// CLAVE (clave_texto_finca_dsft): los nombres con la misma clave son el mismo
// nombre (una sola fila en finca_nombre_leido); la consola los cambia juntos.
// El contador lo arma la consola con estos datos. {"ERROR": "..."} si falla.
function datos_fincas_nombres_dsft()
    {
    $fincas     = fincas_sistema_dsft();
    $otros      = otros_proveedores_dsft();
    $nombres    = nombres_leidos_fincas_dsft();
    $relaciones = relaciones_nombres_finca_dsft();
    if($fincas === false || $otros === false || $nombres === false || $relaciones === false)
        return json_encode(array("ERROR" => "No se pudieron cargar los nombres de fincas"));

    // Relaciones por finca (todas las activas, esten o no en las facturas).
    $relacionados = array();
    $claves_rel   = array_keys($relaciones);
    $total_rel    = count($claves_rel);
    for($i=1; $i<=$total_rel; $i++)
        {
        $codigo = $relaciones[$claves_rel[$i-1]];
        if(!isset($relacionados[$codigo]))
            $relacionados[$codigo] = 0;
        $relacionados[$codigo]++;
        }

    $lista_fincas  = array();
    $codigos       = array_keys($fincas);
    $total_fincas  = count($codigos);
    for($i=1; $i<=$total_fincas; $i++)
        {
        $finca = $fincas[$codigos[$i-1]];
        $finca["RELACIONADOS"] = isset($relacionados[$finca["CODIGO"]]) ? $relacionados[$finca["CODIGO"]] : 0;
        $lista_fincas[] = $finca;
        }

    $lista_otros  = array();
    $codigos      = array_keys($otros);
    $total_otros  = count($codigos);
    for($i=1; $i<=$total_otros; $i++)
        {
        $otro = $otros[$codigos[$i-1]];
        $otro["RELACIONADOS"] = isset($relacionados[$otro["CODIGO"]]) ? $relacionados[$otro["CODIGO"]] : 0;
        $lista_otros[] = $otro;
        }

    $lista_nombres = array();
    $textos        = array_keys($nombres);
    $total_nombres = count($textos);
    for($i=1; $i<=$total_nombres; $i++)
        {
        $texto  = (string)$textos[$i-1];
        $nombre = $nombres[$texto];
        // Title con todo lo leido en el RUC: primero los validos.
        $leidos       = $nombre["RUCSLEIDOS"];
        $validos_txt  = array();
        $otros_txt    = array();
        $claves_leido = array_keys($leidos);
        $total_leido  = count($claves_leido);
        for($r=1; $r<=$total_leido; $r++)
            {
            $leido = (string)$claves_leido[$r-1];
            $parte = $leido." (".$leidos[$leido].")";
            if(ruc_normalizado_dsft($leido) != "")
                $validos_txt[] = $parte;
            else
                $otros_txt[] = $parte;
            }
        $rucs_leidos = (count($validos_txt) + count($otros_txt) == 0) ? "Sin RUC leído" : "RUC leídos: ".implode(", ", array_merge($validos_txt, $otros_txt));
        $clave       = clave_texto_finca_dsft($texto);
        $lista_nombres[] = array(
            "NOMBRE"      => $texto,
            "CLAVE"       => $clave,
            "RUC"         => $nombre["RUC"],
            "RUCSLEIDOS"  => $rucs_leidos,
            "FACTURAS"    => $nombre["FACTURAS"],
            "CODIGOFINCA" => isset($relaciones[$clave]) ? $relaciones[$clave] : 0
            );
        }
    return json_encode(array("FINCAS" => $lista_fincas, "OTROS" => $lista_otros, "NOMBRES" => $lista_nombres));
    }

// Regla de sugerencia entre UNA finca y UN nombre leido (la misma en los dos
// modos de la consola). Devuelve "RUC", "NOMBRE" o "".
// RUC: el RUC de la finca aparece en al menos la mitad de las facturas de ese
// nombre (una factura suelta con el RUC de otra finca no alcanza), asi el RUC
// que muestra la consola para ese nombre es el de la finca; en $titulo deja
// "RUC en N de M facturas".
// NOMBRE: se parece al nombre o al nombre comercial de la finca
// (claves_finca_parecidas_dsft). $finca trae ademas CLAVENOMBRE y
// CLAVECOMERCIAL (clave_nombre_finca_dsft), calculadas una vez por finca.
function tipo_sugerencia_finca_nombre_dsft($finca, $texto, $datos_nombre, $clave_texto, &$titulo)
    {
    $titulo   = "";
    $con_ruc  = ($finca["RUC"] != "" && isset($datos_nombre["RUCSVALIDOS"][$finca["RUC"]])) ? (int)$datos_nombre["RUCSVALIDOS"][$finca["RUC"]] : 0;
    $facturas = (int)$datos_nombre["FACTURAS"];
    if(ruc_en_la_mitad_dsft($con_ruc, $facturas))
        {
        $titulo = "RUC en ".$con_ruc." de ".$facturas." ".(($facturas == 1) ? "factura" : "facturas");
        return "RUC";
        }
    if(claves_finca_parecidas_dsft($clave_texto, $finca["CLAVENOMBRE"]) || claves_finca_parecidas_dsft($clave_texto, $finca["CLAVECOMERCIAL"]))
        return "NOMBRE";
    return "";
    }

// AJAX (modo POR FINCA): nombres leidos que se parecen a una finca, en JSON
// {SUGERENCIAS: {NOMBRE: "RUC" o "NOMBRE"}, TITULOS: {NOMBRE: "RUC en N de M
// facturas"}}, con tipo_sugerencia_finca_nombre_dsft. Se calcula para todos
// los nombres; la consola deja afuera los que ya estan relacionados (con esta
// finca van en RELACIONADAS, con otra no se sugieren). {"ERROR": "..."} si
// falla.
function sugerencias_nombres_finca_dsft($codigo_finca)
    {
    $codigo_finca = (int)$codigo_finca;
    $fincas       = fincas_sistema_dsft();
    if($fincas === false)
        return json_encode(array("ERROR" => "No se pudieron cargar las fincas"));
    if(!isset($fincas[$codigo_finca]))
        return json_encode(array("ERROR" => "Finca inválida"));
    $nombres = nombres_leidos_fincas_dsft();
    if($nombres === false)
        return json_encode(array("ERROR" => "No se pudieron cargar los nombres de fincas"));

    $finca                   = $fincas[$codigo_finca];
    $finca["CLAVENOMBRE"]    = clave_nombre_finca_dsft($finca["NOMBRE"]);
    $finca["CLAVECOMERCIAL"] = clave_nombre_finca_dsft($finca["COMERCIAL"]);

    $sugerencias   = array();
    $titulos       = array();
    $textos        = array_keys($nombres);
    $total_nombres = count($textos);
    for($i=1; $i<=$total_nombres; $i++)
        {
        $texto  = (string)$textos[$i-1];
        $titulo = "";
        $tipo   = tipo_sugerencia_finca_nombre_dsft($finca, $texto, $nombres[$texto], clave_nombre_finca_dsft($texto), $titulo);
        if($tipo == "")
            continue;
        $sugerencias[$texto] = $tipo;
        if($titulo != "")
            $titulos[$texto] = $titulo;
        }
    return json_encode(array("SUGERENCIAS" => (object)$sugerencias, "TITULOS" => (object)$titulos));
    }

// AJAX (modo POR NOMBRE): fincas que se parecen a un nombre leido, en JSON
// {SUGERENCIAS: {CODIGO: "RUC" o "NOMBRE"}, TITULOS: {CODIGO: "RUC en N de M
// facturas"}}, con la misma regla (tipo_sugerencia_finca_nombre_dsft). La
// consola pone la finca ya relacionada en RELACIONADA. {"ERROR": "..."} si
// falla.
function sugerencias_fincas_nombre_dsft($nombre)
    {
    $texto = normalizar_nombre_finca_dsft($nombre);
    if($texto == "")
        return json_encode(array("ERROR" => "Nombre inválido"));
    $fincas = fincas_sistema_dsft();
    if($fincas === false)
        return json_encode(array("ERROR" => "No se pudieron cargar las fincas"));
    $nombres = nombres_leidos_fincas_dsft();
    if($nombres === false)
        return json_encode(array("ERROR" => "No se pudieron cargar los nombres de fincas"));
    // Un nombre que ya no esta en las facturas no tiene RUC leidos: solo se
    // compara por nombre.
    $datos_nombre = isset($nombres[$texto]) ? $nombres[$texto] : array("FACTURAS" => 0, "RUCSVALIDOS" => array());
    $clave_texto  = clave_nombre_finca_dsft($texto);

    $sugerencias  = array();
    $titulos      = array();
    $codigos      = array_keys($fincas);
    $total_fincas = count($codigos);
    for($i=1; $i<=$total_fincas; $i++)
        {
        $finca                   = $fincas[$codigos[$i-1]];
        $finca["CLAVENOMBRE"]    = clave_nombre_finca_dsft($finca["NOMBRE"]);
        $finca["CLAVECOMERCIAL"] = clave_nombre_finca_dsft($finca["COMERCIAL"]);
        $titulo = "";
        $tipo   = tipo_sugerencia_finca_nombre_dsft($finca, $texto, $datos_nombre, $clave_texto, $titulo);
        if($tipo == "")
            continue;
        $sugerencias[$finca["CODIGO"]] = $tipo;
        if($titulo != "")
            $titulos[$finca["CODIGO"]] = $titulo;
        }
    return json_encode(array("SUGERENCIAS" => (object)$sugerencias, "TITULOS" => (object)$titulos));
    }

// Filas de finca_nombre_leido con la misma clave que el nombre
// (clave_texto_finca_dsft), aunque esten escritas distinto: "VALLEVERDE-FARMS
// S.A.S." y "VALLEVERDE FARMS S.A.S." son el mismo nombre. La tabla es chica:
// se leen todas y se compara la clave en PHP. En $codigos_fila deja los CODIGO
// de esas filas, primero la que manda (la activa de menor CODIGO o, si no hay
// activa, la de menor CODIGO); vacio si no hay ninguna. Devuelve la finca de
// esa fila si esta activa (0 si no), o false si falla la consulta.
function relacion_nombre_finca_dsft($nombre, &$codigos_fila)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigos_fila = array();
    $sql = "SELECT
        CODIGO AS CODIGO,
        ESTADO AS ESTADO,
        CODIGOFINCA AS CODIGOFINCA,
        NOMBRELEIDO AS NOMBRELEIDO
        FROM finca_nombre_leido
        ORDER BY CODIGO";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return false;

    $clave    = clave_texto_finca_dsft($nombre);
    $activas  = array();
    $quitadas = array();
    $finca    = 0;
    $total    = mysqli_num_rows($resultado);
    for($i=1; $i<=$total; $i++)
        {
        $fila = mysqli_fetch_assoc($resultado);
        if(clave_texto_finca_dsft($fila["NOMBRELEIDO"]) !== $clave)
            continue;
        if((int)$fila["ESTADO"] == 1)
            {
            if(count($activas) == 0)
                $finca = (int)$fila["CODIGOFINCA"];
            $activas[] = (int)$fila["CODIGO"];
            }
        else
            $quitadas[] = (int)$fila["CODIGO"];
        }
    $codigos_fila = array_merge($activas, $quitadas);
    return $finca;
    }

// Deja en ESTADO -1 las otras filas activas con la misma clave (duplicados que
// pudo crear la version anterior), para que quede una sola. true si pudo.
function quitar_duplicados_nombre_finca_dsft($codigos_fila, $codigo_usuario)
    {
    global $link;
    $otros = array();
    $total = count($codigos_fila);
    for($i=2; $i<=$total; $i++)
        $otros[] = (int)$codigos_fila[$i-1];
    if(count($otros) == 0)
        return true;
    $sql = "UPDATE finca_nombre_leido SET
        ESTADO                = -1,
        CODIGOUSUARIOMODIFICA = ".(int)$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO IN (".implode(",", $otros).")
          AND ESTADO = 1";
    return (bool)mysqli_query($link, $sql);
    }

// AJAX: relaciona un nombre leido con una finca. Actua sobre la fila con la
// misma clave aunque este escrita distinto (relacion_nombre_finca_dsft): nunca
// crea una segunda fila con la misma clave. Si el nombre ya esta con otra finca
// y no viene $confirmar = 1, no cambia nada y devuelve "OTRA|<codigo de la
// finca actual>" para que la consola pregunte SI / NO. Devuelve "OK" o
// "ERROR: ..." (sin texto de MySQL). El usuario sale de la sesion (dispatch).
// $pasar_a_finca = 1 (#078): el proveedor puede no ser finca (por ejemplo una
// CARGUERA, despues del SI / NO de la consola); se cambia a finca
// (codigo_tipo_proveedor = 1) en la misma transaccion que la relacion: si no
// se puede relacionar, tampoco cambia el tipo. Sin $pasar_a_finca, un
// proveedor que no es finca da "ERROR: Finca inválida", como siempre.
function relacionar_nombre_finca_dsft($codigo_finca, $nombre, $confirmar, $codigo_usuario, $pasar_a_finca = 0)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_finca   = (int)$codigo_finca;
    $codigo_usuario = (int)$codigo_usuario;
    $nombre         = normalizar_nombre_finca_dsft($nombre);
    if($nombre == "" || clave_texto_finca_dsft($nombre) == "")
        return "ERROR: Nombre inválido";
    if(strlen($nombre) > 255)
        return "ERROR: El nombre es demasiado largo";
    $fincas = fincas_sistema_dsft();
    if($fincas === false)
        return "ERROR: No se pudo guardar la relación";
    $es_finca = isset($fincas[$codigo_finca]);
    if(!$es_finca)
        {
        if((int)$pasar_a_finca != 1 || $codigo_finca <= 0)
            return "ERROR: Finca inválida";
        $sql_proveedor = "SELECT codigo_proveedor AS CODIGO
            FROM proveedor
            WHERE codigo_proveedor = ".$codigo_finca;
        $resultado_proveedor = mysqli_query($link, $sql_proveedor);
        if(!$resultado_proveedor)
            return "ERROR: No se pudo guardar la relación";
        if(mysqli_num_rows($resultado_proveedor) == 0)
            return "ERROR: Finca inválida";
        }

    $codigos_fila = array();
    $actual       = relacion_nombre_finca_dsft($nombre, $codigos_fila);
    if($actual === false)
        return "ERROR: No se pudo guardar la relación";
    if($actual > 0 && $actual != $codigo_finca && (int)$confirmar != 1)
        return "OTRA|".$actual;

    if(!mysqli_begin_transaction($link))
        return "ERROR: No se pudo guardar la relación";
    if(!$es_finca)
        {
        // El proveedor pasa a finca. proveedor no tiene columnas de usuario ni
        // fecha de modificacion (#081: estructura real del servidor).
        $sql = "UPDATE proveedor SET
            codigo_tipo_proveedor = 1
            WHERE codigo_proveedor = ".$codigo_finca;
        if(!mysqli_query($link, $sql))
            {
            mysqli_rollback($link);
            return "ERROR: No se pudo guardar la relación";
            }
        }
    if(count($codigos_fila) > 0)
        {
        // Fila existente (activa, de otra finca o quitada), aunque este escrita
        // distinto: se deja activa con esta finca.
        if($actual != $codigo_finca)
            {
            $sql = "UPDATE finca_nombre_leido SET
                ESTADO                = 1,
                CODIGOFINCA           = ".$codigo_finca.",
                CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
                FECHAMODIFICACION     = NOW()
                WHERE CODIGO = ".(int)$codigos_fila[0];
            if(!mysqli_query($link, $sql))
                {
                mysqli_rollback($link);
                return "ERROR: No se pudo guardar la relación";
                }
            }
        }
    else
        {
        $sql = "INSERT INTO finca_nombre_leido
            (ESTADO, CODIGOFINCA, NOMBRELEIDO, CODIGOUSUARIOREGISTRA, FECHAREGISTRO)
            VALUES
            (1, ".$codigo_finca.", '".mysqli_real_escape_string($link, $nombre)."', ".$codigo_usuario.", NOW())";
        if(!mysqli_query($link, $sql))
            {
            mysqli_rollback($link);
            return "ERROR: No se pudo guardar la relación";
            }
        }
    if(!quitar_duplicados_nombre_finca_dsft($codigos_fila, $codigo_usuario) || !mysqli_commit($link))
        {
        mysqli_rollback($link);
        return "ERROR: No se pudo guardar la relación";
        }
    return "OK";
    }

// AJAX (#078): texto del SI / NO antes de relacionar un nombre leido con un
// proveedor que no es finca, en JSON:
//   {PREGUNTA: "<p>...</p>"}: "<proveedor> está como <tipo>. ¿Cambiarla a
//     <tipo 1> y relacionar el nombre?" y, si es la agencia (CODIGOAGENCIA) de
//     consolidados vivos (ESTADO >= 0), el aviso de que en esos consolidados ya
//     no va a aparecer en el selector de AGENCIA (que solo lista cargueras).
//   {ESFINCA: 1}: ya es finca (otra persona la cambio); se relaciona sin preguntar.
//   {ERROR: "..."}.
// Lo arma el servidor porque cuenta los consolidados en el momento.
function pregunta_pasar_a_finca_dsft($codigo_proveedor, $nombre)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_proveedor = (int)$codigo_proveedor;
    $nombre           = normalizar_nombre_finca_dsft($nombre);
    if($codigo_proveedor <= 0)
        return json_encode(array("ERROR" => "Proveedor inválido"));
    $sql = "SELECT
        nombre_proveedor AS NOMBRE,
        codigo_tipo_proveedor AS CODIGOTIPO
        FROM proveedor
        WHERE codigo_proveedor = ".$codigo_proveedor;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return json_encode(array("ERROR" => "No se pudo leer el proveedor"));
    if(mysqli_num_rows($resultado) == 0)
        return json_encode(array("ERROR" => "Proveedor inválido"));
    $fila        = mysqli_fetch_assoc($resultado);
    $codigo_tipo = (int)$fila["CODIGOTIPO"];
    if($codigo_tipo == 1)
        return json_encode(array("ESFINCA" => 1));

    $tipos = tipos_proveedor_dsft();
    if($tipos === false)
        return json_encode(array("ERROR" => "No se pudo leer el proveedor"));
    $tipo       = (isset($tipos[$codigo_tipo]) && $tipos[$codigo_tipo] != "") ? mayusculas_dsft($tipos[$codigo_tipo]) : "SIN TIPO";
    $tipo_finca = (isset($tipos[1]) && $tipos[1] != "") ? mayusculas_dsft($tipos[1]) : "FINCA DE FLOR";

    $sql_agencia = "SELECT COUNT(*) AS CONSOLIDADOS
        FROM consolidado
        WHERE CODIGOAGENCIA = ".$codigo_proveedor."
          AND ESTADO >= 0";
    $resultado_agencia = mysqli_query($link, $sql_agencia);
    if(!$resultado_agencia)
        {
        error_log("pregunta_pasar_a_finca_dsft: ".mysqli_error($link));
        return json_encode(array("ERROR" => "No se pudo leer el proveedor"));
        }
    $fila_agencia = mysqli_fetch_assoc($resultado_agencia);
    $consolidados = (int)$fila_agencia["CONSOLIDADOS"];

    $html  = '<p><strong>'.htmlspecialchars(trim(utf8_valido_dsft((string)$fila["NOMBRE"])), ENT_QUOTES, "UTF-8").'</strong> está como <strong>'
        .htmlspecialchars($tipo, ENT_QUOTES, "UTF-8").'</strong>. ¿Cambiarla a <strong>'.htmlspecialchars($tipo_finca, ENT_QUOTES, "UTF-8")
        .'</strong> y relacionar el nombre?</p>';
    if($consolidados == 1)
        $html .= '<p style="color: #c62828;">Ojo: es la agencia de 1 consolidado; en ese consolidado ya no va a aparecer en el selector de AGENCIA (solo lista cargueras).</p>';
    else if($consolidados > 1)
        $html .= '<p style="color: #c62828;">Ojo: es la agencia de '.$consolidados.' consolidados; en esos consolidados ya no va a aparecer en el selector de AGENCIA (solo lista cargueras).</p>';
    if($nombre != "")
        $html .= '<p style="color: #8a8a8a;">'.htmlspecialchars($nombre, ENT_QUOTES, "UTF-8").'</p>';
    return json_encode(array("PREGUNTA" => $html));
    }

// AJAX: quita la relacion de un nombre leido con una finca (ESTADO -1), sobre
// la fila con la misma clave aunque este escrita distinto (y sus duplicados
// activos, si los hubiera). Solo si hoy esta con esa finca: si otra persona ya
// lo cambio de finca, no lo toca. Devuelve "OK" o "ERROR: ...".
function quitar_nombre_finca_dsft($codigo_finca, $nombre, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);

    $codigo_finca   = (int)$codigo_finca;
    $codigo_usuario = (int)$codigo_usuario;
    $nombre         = normalizar_nombre_finca_dsft($nombre);
    if($nombre == "" || clave_texto_finca_dsft($nombre) == "")
        return "ERROR: Nombre inválido";
    if($codigo_finca <= 0)
        return "ERROR: Finca inválida";

    $codigos_fila = array();
    $actual       = relacion_nombre_finca_dsft($nombre, $codigos_fila);
    if($actual === false)
        return "ERROR: No se pudo quitar la relación";
    if($actual == 0)
        return "OK";
    if($actual != $codigo_finca)
        return "ERROR: Ese nombre ya está relacionado con otra finca; recargue la consola";

    $codigos = array();
    $total   = count($codigos_fila);
    for($i=1; $i<=$total; $i++)
        $codigos[] = (int)$codigos_fila[$i-1];
    $sql = "UPDATE finca_nombre_leido SET
        ESTADO                = -1,
        CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO IN (".implode(",", $codigos).")
          AND ESTADO = 1";
    if(!mysqli_query($link, $sql))
        return "ERROR: No se pudo quitar la relación";
    return "OK";
    }


// ============================================================================
// ENVIO DE CORREOS (#082): el invoice (consola_factura_cliente.php) y el
// packing por guia (consola_consolidado.php) por la cuenta de Gmail de la
// extraccion de facturas, con el mismo token (hace falta el permiso
// gmail.send: correos-facturas/oauth_callback.php lo pide).
// MODO PRUEBA (parametros_generales, CODIGO 1): solo con VALOR1 exactamente
// "0" se envia a los destinatarios reales; con cualquier otro valor, sin la
// fila o si no se puede leer, todo va solo al correo de VALOR2. Asunto y texto
// salen de los parametros 2 (invoice) y 3 (packing). Cada correo queda en
// envio_correo, salga bien o mal, con el usuario de la sesion. #084: el
// packing va en un solo correo tambien al cliente, y los dos pueden salir al
// transmitir el consolidado al balance.
// ============================================================================

// Un correo valido (el mismo patron en consola_marcaciones.php).
function patron_correo_dsft()
    {
    return '/^[A-Za-z0-9._%+\'-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}$/';
    }

// Correos de un texto: separados por coma o punto y coma, sin espacios a los
// lados, sin repetidos (sin importar mayusculas). Devuelve array("VALIDOS" =>
// array(...), "INVALIDOS" => array(...)), en el orden en que aparecen.
function parsear_correos_dsft($texto)
    {
    $partes    = preg_split('/[,;]+/', (string)$texto);
    $validos   = array();
    $invalidos = array();
    $vistos    = array();
    $total     = count($partes);
    for($i=1; $i<=$total; $i++)
        {
        $correo = trim($partes[$i-1]);
        if($correo == "")
            continue;
        $clave = strtolower($correo);
        if(isset($vistos[$clave]))
            continue;
        $vistos[$clave] = 1;
        if(preg_match(patron_correo_dsft(), $correo))
            $validos[] = $correo;
        else
            $invalidos[] = $correo;
        }
    return array("VALIDOS" => $validos, "INVALIDOS" => $invalidos);
    }

// Configuracion de los correos (parametros_generales 1, 2 y 3). Devuelve
// array("MODOPRUEBA" => bool, "CORREOPRUEBA" => texto, "CORREOPRUEBAVALIDO" =>
// bool, "INVOICE" => array("ASUNTO", "TEXTO") o null, "PACKING" => igual).
function configuracion_correo_dsft()
    {
    global $link;
    $filas = array();
    $sql = "SELECT
        CODIGO AS CODIGO,
        VALOR1 AS VALOR1,
        VALOR2 AS VALOR2
        FROM parametros_generales
        WHERE CODIGO IN (1, 2, 3)";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        error_log("configuracion_correo_dsft: ".mysqli_error($link));
    else
        {
        $total = mysqli_num_rows($resultado);
        for($i=1; $i<=$total; $i++)
            {
            $fila = mysqli_fetch_assoc($resultado);
            $filas[(int)$fila["CODIGO"]] = $fila;
            }
        }
    // Solo "0" exacto es envio real: cualquier otra cosa es modo prueba.
    $modo_prueba   = !(isset($filas[1]) && $filas[1]["VALOR1"] === "0");
    $correo_prueba = isset($filas[1]) ? trim((string)$filas[1]["VALOR2"]) : "";
    $plantillas    = array(2 => null, 3 => null);
    for($codigo=2; $codigo<=3; $codigo++)
        {
        if(isset($filas[$codigo]) && trim((string)$filas[$codigo]["VALOR1"]) != "" && trim((string)$filas[$codigo]["VALOR2"]) != "")
            $plantillas[$codigo] = array(
                "ASUNTO" => utf8_valido_dsft((string)$filas[$codigo]["VALOR1"]),
                "TEXTO"  => utf8_valido_dsft((string)$filas[$codigo]["VALOR2"])
                );
        }
    return array(
        "MODOPRUEBA"         => $modo_prueba,
        "CORREOPRUEBA"       => $correo_prueba,
        "CORREOPRUEBAVALIDO" => (preg_match(patron_correo_dsft(), $correo_prueba) == 1),
        "INVOICE"            => $plantillas[2],
        "PACKING"            => $plantillas[3]
        );
    }

// Aviso si la configuracion no deja enviar ("" si se puede).
function error_configuracion_correo_dsft($configuracion, $clave)
    {
    if($configuracion["MODOPRUEBA"] && !$configuracion["CORREOPRUEBAVALIDO"])
        return "MODO PRUEBA: el correo de prueba (parámetros generales, código 1) no es un correo válido. No se envía nada.";
    if($configuracion[$clave] === null)
        return ($clave == "INVOICE")
            ? "Faltan el asunto y el texto del correo del invoice (parámetros generales, código 2)"
            : "Faltan el asunto y el texto del correo del packing (parámetros generales, código 3)";
    return "";
    }

// Destinatarios, asunto y texto de verdad segun el modo. En modo prueba: solo
// el correo de prueba, el asunto con "[PRUEBA] " y la primera linea del texto
// con a quienes habria ido.
function aplicar_modo_correo_dsft($configuracion, $destinatarios, $asunto, $texto)
    {
    if(!$configuracion["MODOPRUEBA"])
        return array("PARA" => $destinatarios, "ASUNTO" => $asunto, "TEXTO" => $texto);
    return array(
        "PARA"   => array($configuracion["CORREOPRUEBA"]),
        "ASUNTO" => "[PRUEBA] ".$asunto,
        "TEXTO"  => "MODO PRUEBA: este correo habría ido a: ".implode(", ", $destinatarios)."\n\n".$texto
        );
    }

// Encabezado de correo en UTF-8 (asunto, nombres): si no es ASCII, en
// "encoded words" (RFC 2047) de hasta 45 bytes, sin partir una letra. Sin
// saltos de linea (no se puede agregar otro encabezado).
function codificar_encabezado_correo_dsft($texto)
    {
    $texto = preg_replace('/[\r\n\t]+/', ' ', utf8_valido_dsft($texto));
    if(preg_match('/^[\x20-\x7E]*$/', $texto) && strlen($texto) <= 900)
        return $texto;
    preg_match_all('/./us', $texto, $letras);
    $partes = array();
    $actual = "";
    $total  = count($letras[0]);
    for($i=1; $i<=$total; $i++)
        {
        $letra = $letras[0][$i-1];
        if(strlen($actual) + strlen($letra) > 45)
            {
            $partes[] = "=?UTF-8?B?".base64_encode($actual)."?=";
            $actual   = "";
            }
        $actual .= $letra;
        }
    if($actual != "")
        $partes[] = "=?UTF-8?B?".base64_encode($actual)."?=";
    return implode("\r\n ", $partes);
    }

// Correo MIME multipart/mixed: el texto (UTF-8) y el PDF adjunto. El nombre
// del archivo va en "encoded word" y en RFC 2231 (filename*), para que se vea
// con tildes en cualquier lector.
function construir_mime_correo_dsft($nombre_remitente, $correo_remitente, $destinatarios, $asunto, $texto, $nombre_archivo, $pdf)
    {
    $frontera = "dsft_".md5(uniqid((string)mt_rand(), true));
    $texto    = str_replace(array("\r\n", "\r"), "\n", utf8_valido_dsft($texto));
    $texto    = str_replace("\n", "\r\n", $texto);
    $nombre_archivo = trim(preg_replace('/[\r\n\t"\\\\\/]+/', ' ', utf8_valido_dsft($nombre_archivo)));
    if($nombre_archivo == "")
        $nombre_archivo = "archivo.pdf";

    if(preg_match('/^[\x20-\x7E]*$/', $nombre_remitente))
        $remitente = '"'.str_replace('"', '', $nombre_remitente).'" <'.$correo_remitente.'>';
    else
        $remitente = codificar_encabezado_correo_dsft($nombre_remitente).' <'.$correo_remitente.'>';
    // Nombre con tildes: una sola "encoded word" (sin partir: dentro de las
    // comillas, algunos lectores no unen las partes) y ademas filename*.
    if(preg_match('/^[\x20-\x7E]*$/', $nombre_archivo))
        {
        $parametros_archivo = 'filename="'.$nombre_archivo.'"';
        $nombre_tipo        = $nombre_archivo;
        }
    else
        {
        $nombre_tipo        = "=?UTF-8?B?".base64_encode($nombre_archivo)."?=";
        $parametros_archivo = 'filename="'.$nombre_tipo.'";'."\r\n filename*=UTF-8''".rawurlencode($nombre_archivo);
        }

    $lineas = array(
        "From: ".$remitente,
        "To: ".implode(", ", $destinatarios),
        "Subject: ".codificar_encabezado_correo_dsft($asunto),
        "Date: ".date("r"),
        "MIME-Version: 1.0",
        "Content-Type: multipart/mixed; boundary=\"".$frontera."\"",
        "",
        "--".$frontera,
        "Content-Type: text/plain; charset=UTF-8",
        "Content-Transfer-Encoding: base64",
        "",
        rtrim(chunk_split(base64_encode($texto), 76, "\r\n")),
        "--".$frontera,
        "Content-Type: application/pdf; name=\"".$nombre_tipo."\"",
        "Content-Disposition: attachment; ".$parametros_archivo,
        "Content-Transfer-Encoding: base64",
        "",
        rtrim(chunk_split(base64_encode((string)$pdf), 76, "\r\n")),
        "--".$frontera."--",
        ""
        );
    return implode("\r\n", $lineas);
    }

// Mensaje para la persona segun el error de Gmail; el detalle tecnico va
// aparte (a error_log y a envio_correo).
function clasificar_error_gmail_dsft($error)
    {
    $tecnico = get_class($error).": ".$error->getMessage();
    if($error instanceof \Google\Service\Exception)
        {
        $codigo  = (int)$error->getCode();
        $detalle = strtolower($error->getMessage());
        if($codigo == 403 && (strpos($detalle, "insufficient") !== false || strpos($detalle, "scope") !== false))
            return array("MENSAJE" => "Falta autorizar el envío de correos", "TECNICO" => $tecnico);
        if($codigo == 401)
            return array("MENSAJE" => "La autorización de Gmail venció o fue revocada: hay que autorizar de nuevo", "TECNICO" => $tecnico);
        return array("MENSAJE" => "Gmail no aceptó el correo (código ".$codigo.")", "TECNICO" => $tecnico);
        }
    return array("MENSAJE" => "No se pudo conectar con Gmail; intente de nuevo", "TECNICO" => $tecnico);
    }

// true si el token tiene permiso de enviar. Si el token no dice sus permisos
// (sin "scope"), se intenta igual y lo dira Gmail.
function token_permite_enviar_dsft($token)
    {
    if(!is_array($token) || !isset($token["scope"]) || trim((string)$token["scope"]) == "")
        return true;
    $permisos = " ".(string)$token["scope"]." ";
    return strpos($permisos, " https://www.googleapis.com/auth/gmail.send ") !== false
        || strpos($permisos, " https://mail.google.com/ ") !== false;
    }

// Gmail listo para enviar: array("OK" => true, "SERVICIO" => Gmail, "CORREO"
// => la cuenta autorizada) o array("OK" => false, "MENSAJE", "TECNICO"). Una
// vez por pedido (al transmitir al balance pueden salir varios correos).
function cliente_gmail_envio_dsft()
    {
    static $listo = null;
    if($listo !== null && $listo["OK"])
        return $listo;
    $falta = array("OK" => false, "MENSAJE" => "Falta autorizar el envío de correos", "TECNICO" => "");

    require_once __DIR__.'/vendor/autoload.php';
    $rutas = rutas_credenciales_google_dsft();
    if(!file_exists($rutas["SECRETO"]) || !file_exists($rutas["TOKEN"]))
        return array("OK" => false, "MENSAJE" => "Falta autorizar el envío de correos", "TECNICO" => "No existen las credenciales o el token");
    $token = json_decode((string)file_get_contents($rutas["TOKEN"]), true);
    if(!is_array($token))
        return array("OK" => false, "MENSAJE" => "Falta autorizar el envío de correos", "TECNICO" => "El token no se puede leer");
    if(!token_permite_enviar_dsft($token))
        {
        $falta["TECNICO"] = "El token no tiene el permiso gmail.send";
        return $falta;
        }
    try
        {
        $client = new \Google\Client();
        $client->setAuthConfig($rutas["SECRETO"]);
        $client->addScope(\Google\Service\Gmail::GMAIL_SEND);
        $client->setAccessType('offline');
        $client->setHttpClient(cliente_http_google_dsft($client));
        $client->setAccessToken($token);
        if($client->isAccessTokenExpired())
            {
            $refresh_token = $client->getRefreshToken();
            if(empty($refresh_token))
                return array("OK" => false, "MENSAJE" => "La autorización de Gmail venció: hay que autorizar de nuevo", "TECNICO" => "Token vencido sin refresh token");
            $nuevo_token = $client->fetchAccessTokenWithRefreshToken($refresh_token);
            if(isset($nuevo_token["error"]))
                return array("OK" => false, "MENSAJE" => "No se pudo renovar la autorización de Gmail: hay que autorizar de nuevo", "TECNICO" => "Refresh: ".$nuevo_token["error"]);
            if(!isset($nuevo_token["refresh_token"]))
                $nuevo_token["refresh_token"] = $refresh_token;
            file_put_contents($rutas["TOKEN"], json_encode($nuevo_token));
            if(!token_permite_enviar_dsft($nuevo_token))
                {
                $falta["TECNICO"] = "El token renovado no tiene el permiso gmail.send";
                return $falta;
                }
            }
        $servicio = new \Google\Service\Gmail($client);
        $correo   = (string)$servicio->users->getProfile('me')->getEmailAddress();
        if($correo == "")
            return array("OK" => false, "MENSAJE" => "No se pudo leer la cuenta de Gmail", "TECNICO" => "getProfile sin emailAddress");
        $listo = array("OK" => true, "SERVICIO" => $servicio, "CORREO" => $correo);
        return $listo;
        }
    catch(\Throwable $e)
        {
        $clasificado = clasificar_error_gmail_dsft($e);
        return array("OK" => false, "MENSAJE" => $clasificado["MENSAJE"], "TECNICO" => $clasificado["TECNICO"]);
        }
    }

// Envia un correo con un PDF adjunto por Gmail (users.messages.send), con
// From "Diva Flor" <cuenta autorizada>. Devuelve array("OK" => true, "ID" =>
// id del mensaje en Gmail) o array("OK" => false, "MENSAJE" => para la
// persona, "TECNICO" => el detalle, que tambien va a error_log).
function enviar_correo_dsft($destinatarios, $asunto, $texto, $nombre_archivo, $pdf)
    {
    $gmail = cliente_gmail_envio_dsft();
    if(!$gmail["OK"])
        {
        error_log("enviar_correo_dsft: ".$gmail["MENSAJE"].($gmail["TECNICO"] != "" ? " (".$gmail["TECNICO"].")" : ""));
        return array("OK" => false, "MENSAJE" => $gmail["MENSAJE"], "TECNICO" => $gmail["TECNICO"]);
        }
    $mime = construir_mime_correo_dsft("Diva Flor", $gmail["CORREO"], $destinatarios, $asunto, $texto, $nombre_archivo, $pdf);
    try
        {
        $mensaje = new \Google\Service\Gmail\Message();
        $mensaje->setRaw(rtrim(strtr(base64_encode($mime), '+/', '-_'), '='));
        $enviado = $gmail["SERVICIO"]->users_messages->send('me', $mensaje);
        $id = (string)$enviado->getId();
        if($id == "")
            {
            error_log("enviar_correo_dsft: Gmail no devolvio el id del mensaje");
            return array("OK" => false, "MENSAJE" => "Gmail no confirmó el envío", "TECNICO" => "Sin id del mensaje");
            }
        return array("OK" => true, "ID" => $id);
        }
    catch(\Throwable $e)
        {
        $clasificado = clasificar_error_gmail_dsft($e);
        error_log("enviar_correo_dsft: ".$clasificado["TECNICO"]);
        return array("OK" => false, "MENSAJE" => $clasificado["MENSAJE"], "TECNICO" => $clasificado["TECNICO"]);
        }
    }

// Una fila en envio_correo por correo, salga bien o mal. $datos: TIPO,
// CODIGOCONSOLIDADO, CODIGOFACTURACLIENTE, CODIGOPACKING, DESTINATARIOS,
// ENVIADOA, MODOPRUEBA, ASUNTO, NOMBREARCHIVO, RESULTADO, IDMENSAJE,
// MENSAJEERROR, OBSERVACIONES, QUIEN (CAMPOC1: MARCACION o TRUCK en el
// packing) y USUARIO.
function registrar_envio_correo_dsft($datos)
    {
    $sql = "INSERT INTO envio_correo
        (ESTADO, TIPO, CODIGOCONSOLIDADO, CODIGOFACTURACLIENTE, CODIGOPACKING, DESTINATARIOS, ENVIADOA,
         MODOPRUEBA, ASUNTO, NOMBREARCHIVO, RESULTADO, IDMENSAJE, MENSAJEERROR, OBSERVACIONES, CAMPOC1,
         CODIGOUSUARIOREGISTRA, FECHAREGISTRO)
        VALUES
        (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
    $valores = array(
        $datos["TIPO"], $datos["CODIGOCONSOLIDADO"], $datos["CODIGOFACTURACLIENTE"], $datos["CODIGOPACKING"],
        $datos["DESTINATARIOS"], $datos["ENVIADOA"], (int)$datos["MODOPRUEBA"], mb_substr_dsft($datos["ASUNTO"], 255),
        mb_substr_dsft($datos["NOMBREARCHIVO"], 255), (int)$datos["RESULTADO"], $datos["IDMENSAJE"],
        $datos["MENSAJEERROR"], $datos["OBSERVACIONES"], $datos["QUIEN"], (int)$datos["USUARIO"]
        );
    $consulta = ejecutar_preparada_dsft($sql, "siiissississssi", $valores, "registrar_envio_correo_dsft");
    if(!$consulta)
        return false;
    mysqli_stmt_close($consulta);
    return true;
    }

// Primeros $maximo caracteres de un texto UTF-8 (sin depender de mbstring).
function mb_substr_dsft($texto, $maximo)
    {
    if($texto === null)
        return null;
    preg_match_all('/./us', (string)$texto, $letras);
    return implode("", array_slice($letras[0], 0, $maximo));
    }

// Aplica el modo, envia y registra un correo. $registro: los datos fijos de
// envio_correo (TIPO, codigos, OBSERVACIONES, QUIEN, USUARIO). Devuelve el
// resultado de enviar_correo_dsft mas "PARA" (a quienes se envio de verdad).
function enviar_y_registrar_correo_dsft($configuracion, $registro, $destinatarios, $asunto, $texto, $nombre_archivo, $pdf)
    {
    $modo = aplicar_modo_correo_dsft($configuracion, $destinatarios, $asunto, $texto);
    if($pdf === null)
        $resultado = array("OK" => false, "MENSAJE" => $registro["ERRORPDF"], "TECNICO" => "");
    else
        $resultado = enviar_correo_dsft($modo["PARA"], $modo["ASUNTO"], $modo["TEXTO"], $nombre_archivo, $pdf);
    $error = "";
    if(!$resultado["OK"])
        $error = mb_substr_dsft($resultado["MENSAJE"].($resultado["TECNICO"] != "" ? " (".$resultado["TECNICO"].")" : ""), 2000);
    $registro["DESTINATARIOS"] = implode(", ", $destinatarios);
    $registro["ENVIADOA"]      = implode(", ", $modo["PARA"]);
    $registro["MODOPRUEBA"]    = $configuracion["MODOPRUEBA"] ? 1 : 0;
    $registro["ASUNTO"]        = $modo["ASUNTO"];
    $registro["NOMBREARCHIVO"] = $nombre_archivo;
    $registro["RESULTADO"]     = $resultado["OK"] ? 1 : 0;
    $registro["IDMENSAJE"]     = $resultado["OK"] ? $resultado["ID"] : null;
    $registro["MENSAJEERROR"]  = $resultado["OK"] ? null : $error;
    registrar_envio_correo_dsft($registro);
    $resultado["PARA"] = $modo["PARA"];
    return $resultado;
    }

// Title del sobre: "Enviar por correo" y el ultimo envio que salio bien de
// cada registro, para varios a la vez (una consulta). $columna:
// CODIGOFACTURACLIENTE o CODIGOPACKING. En el packing, desde el #084 un solo
// correo a todos (QUIEN = TODOS); si un packing solo tiene envios del #082,
// una linea por correo (marcacion y truck). La hora sale de UNIX_TIMESTAMP
// (no depende de la zona de la conexion) y se escribe en la hora de PHP
// (Ecuador). Devuelve array(codigo => title).
function titulos_envio_correo_dsft($tipo, $columna, $codigos)
    {
    global $link;
    $titulos = array();
    $lista   = array();
    $total   = count($codigos);
    for($i=1; $i<=$total; $i++)
        {
        $codigo = (int)$codigos[$i-1];
        if($codigo > 0)
            {
            $lista[] = $codigo;
            $titulos[$codigo] = "Enviar por correo";
            }
        }
    if(count($lista) == 0)
        return $titulos;
    $columna = ($columna == "CODIGOPACKING") ? "CODIGOPACKING" : "CODIGOFACTURACLIENTE";
    $sql = "SELECT
        e.".$columna." AS CODIGO,
        e.CAMPOC1 AS QUIEN,
        e.ENVIADOA AS ENVIADOA,
        e.MODOPRUEBA AS MODOPRUEBA,
        UNIX_TIMESTAMP(e.FECHAREGISTRO) AS MOMENTO,
        u.username_usuario AS USUARIO
        FROM envio_correo e
        LEFT JOIN usuario u ON u.codigo_usuario = e.CODIGOUSUARIOREGISTRA
        WHERE e.TIPO = '".($tipo == "PACKING" ? "PACKING" : "INVOICE")."'
          AND e.".$columna." IN (".implode(",", $lista).")
          AND e.RESULTADO = 1
          AND e.ESTADO = 1
        ORDER BY e.CODIGO DESC";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("titulos_envio_correo_dsft: ".mysqli_error($link));
        return $titulos;
        }
    // El ultimo de cada correo (por CODIGO DESC, el primero que aparece); en
    // el packing, el envio a todos (#084) y, si no hay, los del #082: primero
    // el de la marcacion y despues el del truck.
    $lineas = array();
    $filas  = mysqli_num_rows($resultado);
    for($i=1; $i<=$filas; $i++)
        {
        $fila   = mysqli_fetch_assoc($resultado);
        $codigo = (int)$fila["CODIGO"];
        $quien  = (string)$fila["QUIEN"];
        if(isset($lineas[$codigo][$quien]))
            continue;
        $prefijo = "E";
        if($quien == "MARCACION")
            $prefijo = "Marcación: e";
        else if($quien == "TRUCK")
            $prefijo = "Truck: e";
        $usuario = trim((string)$fila["USUARIO"]);
        $lineas[$codigo][$quien] = $prefijo."nviado el ".date("Y-m-d H:i", (int)$fila["MOMENTO"])
            ." por ".($usuario == "" ? "?" : $usuario)." a ".$fila["ENVIADOA"]
            .((int)$fila["MODOPRUEBA"] == 1 ? " (modo prueba)" : "");
        }
    $orden   = array("", "TODOS", "MARCACION", "TRUCK");
    $codigos_con_envio = array_keys($lineas);
    for($i=1; $i<=count($codigos_con_envio); $i++)
        {
        $codigo = $codigos_con_envio[$i-1];
        for($j=1; $j<=count($orden); $j++)
            {
            // Con un envio a todos, los del #082 de ese packing ya no se muestran.
            if(isset($lineas[$codigo]["TODOS"]) && ($orden[$j-1] == "MARCACION" || $orden[$j-1] == "TRUCK"))
                continue;
            if(isset($lineas[$codigo][$orden[$j-1]]))
                $titulos[$codigo] .= "\n".$lineas[$codigo][$orden[$j-1]];
            }
        }
    return $titulos;
    }

// ----- INVOICE -----

// Datos del correo de un invoice: destinatarios (MAIL FACTURACION del cliente
// del consolidado + CORREO FACTURACION de la marcacion del invoice) y marcas.
// Devuelve array con ERROR ("" si esta bien).
function datos_correo_invoice_dsft($codigo_factura_cliente)
    {
    global $link;
    $codigo_factura_cliente = (int)$codigo_factura_cliente;
    $sql = "SELECT
        fc.CODIGO AS CODIGO,
        fc.CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO,
        fc.NUMEROINVOICE AS NUMEROINVOICE,
        fc.FECHAINVOICE AS FECHAINVOICE,
        fc.FECHAVUELO AS FECHAVUELO,
        fc.NOMBREMARCACION AS NOMBREMARCACION,
        cl.CORREOFACTURAS AS CORREOFACTURAS,
        m.CORREOFACTURACION AS CORREOFACTURACION
        FROM factura_cliente fc
        LEFT JOIN consolidado c ON c.CODIGO = fc.CODIGOCONSOLIDADO
        LEFT JOIN cliente cl ON cl.CODIGO = c.CODIGOCLIENTE
        LEFT JOIN marcacion m ON m.CODIGO = fc.CODIGOMARCACION
        WHERE fc.CODIGO = ".$codigo_factura_cliente."
          AND fc.ESTADO >= 0";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("datos_correo_invoice_dsft: ".mysqli_error($link));
        return array("ERROR" => "No se pudieron leer los datos del invoice");
        }
    if(mysqli_num_rows($resultado) == 0)
        return array("ERROR" => "Invoice no encontrado");
    $fila    = mysqli_fetch_assoc($resultado);
    $correos = parsear_correos_dsft((string)$fila["CORREOFACTURAS"].",".(string)$fila["CORREOFACTURACION"]);
    $numero  = trim((string)$fila["NUMEROINVOICE"]);
    $fecha   = trim((string)$fila["FECHAVUELO"]);
    if($fecha == "" || $fecha == "0000-00-00")
        $fecha = (string)$fila["FECHAINVOICE"];
    return array(
        "ERROR"             => "",
        "CODIGOCONSOLIDADO" => (int)$fila["CODIGOCONSOLIDADO"],
        "DESTINATARIOS"     => $correos["VALIDOS"],
        "DESCARTADOS"       => $correos["INVALIDOS"],
        "MARCAS"            => array(
            "{INVOICE}"   => ($numero == "") ? (string)$codigo_factura_cliente : $numero,
            "{MARCACION}" => utf8_valido_dsft((string)$fila["NOMBREMARCACION"]),
            "{FECHA}"     => $fecha
            ),
        "ARCHIVO"           => "INVOICE_".$codigo_factura_cliente."_".mayusculas_dsft((string)$fila["NOMBREMARCACION"]).".pdf"
        );
    }

// AJAX: lo que va a pasar antes del SI / NO del invoice, en JSON:
// {CORREOS: [{ETIQUETA, DESTINATARIOS, DESCARTADOS}], MODOPRUEBA, CORREOPRUEBA,
//  ARCHIVO, ASUNTO} o {ERROR}.
function preparar_envio_invoice_dsft($codigo_factura_cliente)
    {
    mysqli_report(MYSQLI_REPORT_OFF);
    $datos = datos_correo_invoice_dsft($codigo_factura_cliente);
    if($datos["ERROR"] != "")
        return json_encode(array("ERROR" => $datos["ERROR"]));
    if(count($datos["DESTINATARIOS"]) == 0)
        return json_encode(array("ERROR" => "El invoice no tiene ningún correo válido: revise MAIL FACTURACIÓN del cliente y CORREO FACTURACIÓN de la marcación.",
            "DESCARTADOS" => $datos["DESCARTADOS"]));
    $configuracion = configuracion_correo_dsft();
    $error = error_configuracion_correo_dsft($configuracion, "INVOICE");
    if($error != "")
        return json_encode(array("ERROR" => $error));
    $modo = aplicar_modo_correo_dsft($configuracion, $datos["DESTINATARIOS"], strtr($configuracion["INVOICE"]["ASUNTO"], $datos["MARCAS"]), "");
    return json_encode(array(
        "CORREOS"      => array(array("ETIQUETA" => "", "DESTINATARIOS" => $datos["DESTINATARIOS"], "DESCARTADOS" => $datos["DESCARTADOS"])),
        "MODOPRUEBA"   => $configuracion["MODOPRUEBA"] ? 1 : 0,
        "CORREOPRUEBA" => $configuracion["CORREOPRUEBA"],
        "ARCHIVO"      => $datos["ARCHIVO"],
        "ASUNTO"       => $modo["ASUNTO"]
        ));
    }

// AJAX: envia el invoice (SI del dialogo). Vuelve a armar todo en el
// servidor, genera el PDF con la misma funcion del boton PDF, envia un solo
// correo a todos y lo registra. JSON: {OK, MENSAJE, TITULO} o {ERROR, TITULO}.
function enviar_invoice_correo_dsft($codigo_factura_cliente, $codigo_usuario)
    {
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_factura_cliente = (int)$codigo_factura_cliente;
    $datos = datos_correo_invoice_dsft($codigo_factura_cliente);
    if($datos["ERROR"] != "")
        return json_encode(array("ERROR" => $datos["ERROR"]));
    if(count($datos["DESTINATARIOS"]) == 0)
        return json_encode(array("ERROR" => "El invoice no tiene ningún correo válido: revise MAIL FACTURACIÓN del cliente y CORREO FACTURACIÓN de la marcación."));
    $configuracion = configuracion_correo_dsft();
    $error = error_configuracion_correo_dsft($configuracion, "INVOICE");
    if($error != "")
        return json_encode(array("ERROR" => $error));

    $pdf = generar_excel_factura_cliente_dsft($codigo_factura_cliente, "pdf_datos");
    $registro = array(
        "TIPO" => "INVOICE", "CODIGOCONSOLIDADO" => $datos["CODIGOCONSOLIDADO"], "CODIGOFACTURACLIENTE" => $codigo_factura_cliente,
        "CODIGOPACKING" => null, "OBSERVACIONES" => null, "QUIEN" => null, "USUARIO" => (int)$codigo_usuario,
        "ERRORPDF" => (is_array($pdf) && isset($pdf["ERROR"])) ? $pdf["ERROR"] : "No se pudo generar el PDF del invoice"
        );
    $tiene_pdf = is_array($pdf) && !empty($pdf["OK"]);
    $resultado = enviar_y_registrar_correo_dsft($configuracion, $registro, $datos["DESTINATARIOS"],
        strtr($configuracion["INVOICE"]["ASUNTO"], $datos["MARCAS"]), strtr($configuracion["INVOICE"]["TEXTO"], $datos["MARCAS"]),
        $tiene_pdf ? $pdf["NOMBRE"] : $datos["ARCHIVO"], $tiene_pdf ? $pdf["PDF"] : null);
    $titulos = titulos_envio_correo_dsft("INVOICE", "CODIGOFACTURACLIENTE", array($codigo_factura_cliente));
    if(!$resultado["OK"])
        return json_encode(array("ERROR" => $resultado["MENSAJE"], "TITULO" => $titulos[$codigo_factura_cliente]));
    return json_encode(array(
        "OK"      => 1,
        "MENSAJE" => "Invoice enviado a ".implode(", ", $resultado["PARA"]).($configuracion["MODOPRUEBA"] ? " (modo prueba)" : ""),
        "TITULO"  => $titulos[$codigo_factura_cliente]
        ));
    }

// ----- PACKING -----

// Datos del correo de un packing guardado (#084: un solo correo, tambien al
// cliente). Destinatarios, en este orden y sin repetidos: CORREO PACKING de
// la marcacion del consolidado + CORREOTRUCK de su truck + MAIL FACTURACION
// (CORREOFACTURAS) de su cliente + CORREO FACTURACION de la marcacion. Es lo
// mismo para el sobre de PACKING POR GUIA y para el correo al transmitir al
// balance. Devuelve array con ERROR ("" si esta bien), CORREOS (uno: QUIEN =
// TODOS, con ORIGENES: de donde sale cada correo), NOTAS, MARCAS y ARCHIVO.
function datos_correo_packing_dsft($codigo_packing)
    {
    global $link;
    $codigo_packing = (int)$codigo_packing;
    $sql = "SELECT
        p.CODIGO AS CODIGO,
        p.CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO,
        p.NUMEROGUIA AS NUMEROGUIA,
        p.FECHAVUELO AS FECHAVUELO,
        p.NOMBREARCHIVO AS NOMBREARCHIVO,
        IF(p.ARCHIVOPDF IS NULL, 0, 1) AS TIENEPDF,
        m.NOMBREMARCACION AS NOMBREMARCACION,
        m.CORREOPACKING AS CORREOPACKING,
        m.CORREOFACTURACION AS CORREOFACTURACION,
        t.NOMBRETRUCK AS NOMBRETRUCK,
        t.CORREOTRUCK AS CORREOTRUCK,
        COALESCE(c.CODIGOCLIENTE, 0) AS CODIGOCLIENTE,
        cl.NOMBRECLIENTE AS NOMBRECLIENTE,
        cl.CORREOFACTURAS AS CORREOFACTURAS
        FROM packing_guia p
        LEFT JOIN consolidado c ON c.CODIGO = p.CODIGOCONSOLIDADO
        LEFT JOIN marcacion m ON m.CODIGO = c.CODIGOMARCACION AND m.ESTADO >= 0
        LEFT JOIN truck t ON t.CODIGO = c.CODIGOTRUCK AND t.ESTADO >= 0
        LEFT JOIN cliente cl ON cl.CODIGO = c.CODIGOCLIENTE
        WHERE p.CODIGO = ".$codigo_packing."
          AND p.ESTADO >= 0";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("datos_correo_packing_dsft: ".mysqli_error($link));
        return array("ERROR" => "No se pudieron leer los datos del packing");
        }
    if(mysqli_num_rows($resultado) == 0)
        return array("ERROR" => "El packing no existe o fue eliminado");
    $fila = mysqli_fetch_assoc($resultado);
    if((int)$fila["TIENEPDF"] != 1)
        return array("ERROR" => "Este packing no tiene PDF: genérelo de nuevo para enviarlo");

    $marcacion = utf8_valido_dsft((string)$fila["NOMBREMARCACION"]);
    $truck     = utf8_valido_dsft((string)$fila["NOMBRETRUCK"]);
    $cliente   = utf8_valido_dsft((string)$fila["NOMBRECLIENTE"]);
    // De donde sale cada correo, en el orden del pedido (#084).
    $fuentes = array(
        array("ETIQUETA" => "Marcación ".$marcacion." (CORREO PACKING)", "TEXTO" => (string)$fila["CORREOPACKING"]),
        array("ETIQUETA" => "Truck ".$truck, "TEXTO" => (string)$fila["CORREOTRUCK"]),
        array("ETIQUETA" => "Cliente ".$cliente." (MAIL FACTURACIÓN)", "TEXTO" => (string)$fila["CORREOFACTURAS"]),
        array("ETIQUETA" => "Marcación ".$marcacion." (CORREO FACTURACIÓN)", "TEXTO" => (string)$fila["CORREOFACTURACION"])
        );
    $origenes = array();
    $textos   = array();
    $validos_fuente = array();
    $total_fuentes  = count($fuentes);
    for($i=1; $i<=$total_fuentes; $i++)
        {
        $fuente = $fuentes[$i-1];
        $textos[] = $fuente["TEXTO"];
        $correos_fuente = parsear_correos_dsft($fuente["TEXTO"]);
        $validos_fuente[$i] = count($correos_fuente["VALIDOS"]);
        if(count($correos_fuente["VALIDOS"]) > 0)
            $origenes[] = array("ETIQUETA" => $fuente["ETIQUETA"], "CORREOS" => $correos_fuente["VALIDOS"]);
        }
    // Todos juntos, sin repetidos (sin importar mayusculas).
    $correos = parsear_correos_dsft(implode(",", $textos));

    // Lo que falta, como nota (el CORREO FACTURACION de la marcacion es un
    // agregado: si esta vacio no se avisa).
    $notas = array();
    if($validos_fuente[1] == 0)
        $notas[] = "La marcación no tiene CORREO PACKING".((trim((string)$fila["CORREOPACKING"]) != "") ? " válido" : "");
    if($validos_fuente[2] == 0)
        $notas[] = ($truck == "") ? "El consolidado no tiene truck" : "El truck no tiene correo".((trim((string)$fila["CORREOTRUCK"]) != "") ? " válido" : "");
    if($validos_fuente[3] == 0)
        $notas[] = ((int)$fila["CODIGOCLIENTE"] <= 0) ? "El consolidado no tiene cliente" : "El cliente no tiene MAIL FACTURACIÓN".((trim((string)$fila["CORREOFACTURAS"]) != "") ? " válido" : "");

    $lista = array();
    if(count($correos["VALIDOS"]) > 0)
        $lista[] = array("QUIEN" => "TODOS", "ETIQUETA" => "Cliente, marcación y truck", "DESTINATARIOS" => $correos["VALIDOS"],
            "DESCARTADOS" => $correos["INVALIDOS"], "ORIGENES" => $origenes);
    $nombre = trim((string)$fila["NOMBREARCHIVO"]);
    return array(
        "ERROR"             => "",
        "CODIGOCONSOLIDADO" => (int)$fila["CODIGOCONSOLIDADO"],
        "CORREOS"           => $lista,
        "NOTAS"             => $notas,
        "MARCAS"            => array(
            "{GUIA}"      => (string)$fila["NUMEROGUIA"],
            "{MARCACION}" => $marcacion,
            "{FECHA}"     => (string)$fila["FECHAVUELO"]
            ),
        "ARCHIVO"           => (($nombre == "") ? "packing_".$codigo_packing : $nombre).".pdf"
        );
    }

// AJAX: lo que va a pasar antes del SI / NO del packing, en JSON (como
// preparar_envio_invoice_dsft, con un elemento por correo y NOTAS).
function preparar_envio_packing_dsft($codigo_packing)
    {
    mysqli_report(MYSQLI_REPORT_OFF);
    $datos = datos_correo_packing_dsft($codigo_packing);
    if($datos["ERROR"] != "")
        return json_encode(array("ERROR" => $datos["ERROR"]));
    if(count($datos["CORREOS"]) == 0)
        return json_encode(array("ERROR" => "No hay a quién enviar el packing: ".implode("; ", $datos["NOTAS"])."."));
    $configuracion = configuracion_correo_dsft();
    $error = error_configuracion_correo_dsft($configuracion, "PACKING");
    if($error != "")
        return json_encode(array("ERROR" => $error));
    $modo = aplicar_modo_correo_dsft($configuracion, array(), strtr($configuracion["PACKING"]["ASUNTO"], $datos["MARCAS"]), "");
    return json_encode(array(
        "CORREOS"      => $datos["CORREOS"],
        "NOTAS"        => $datos["NOTAS"],
        "MODOPRUEBA"   => $configuracion["MODOPRUEBA"] ? 1 : 0,
        "CORREOPRUEBA" => $configuracion["CORREOPRUEBA"],
        "ARCHIVO"      => $datos["ARCHIVO"],
        "ASUNTO"       => $modo["ASUNTO"]
        ));
    }

// AJAX: envia el PDF guardado del packing (SI del dialogo y transmision al
// balance): un solo correo a todos los destinatarios del packing (#084;
// antes, uno a la marcacion y otro al truck), registrado en envio_correo con
// QUIEN = TODOS. JSON: {RESULTADOS: [{ETIQUETA, OK, MENSAJE}], TITULO} o
// {ERROR}.
function enviar_packing_correo_dsft($codigo_packing, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_packing = (int)$codigo_packing;
    $datos = datos_correo_packing_dsft($codigo_packing);
    if($datos["ERROR"] != "")
        return json_encode(array("ERROR" => $datos["ERROR"]));
    if(count($datos["CORREOS"]) == 0)
        return json_encode(array("ERROR" => "No hay a quién enviar el packing: ".implode("; ", $datos["NOTAS"])."."));
    $configuracion = configuracion_correo_dsft();
    $error = error_configuracion_correo_dsft($configuracion, "PACKING");
    if($error != "")
        return json_encode(array("ERROR" => $error));

    $pdf = null;
    $resultado_pdf = mysqli_query($link, "SELECT ARCHIVOPDF AS ARCHIVOPDF FROM packing_guia WHERE CODIGO = ".$codigo_packing);
    if($resultado_pdf && mysqli_num_rows($resultado_pdf) > 0)
        {
        $fila_pdf = mysqli_fetch_assoc($resultado_pdf);
        if($fila_pdf["ARCHIVOPDF"] !== null && $fila_pdf["ARCHIVOPDF"] !== "")
            $pdf = $fila_pdf["ARCHIVOPDF"];
        }
    else if(!$resultado_pdf)
        error_log("enviar_packing_correo_dsft (pdf): ".mysqli_error($link));

    $asunto = strtr($configuracion["PACKING"]["ASUNTO"], $datos["MARCAS"]);
    $texto  = strtr($configuracion["PACKING"]["TEXTO"], $datos["MARCAS"]);
    $resultados = array();
    $total = count($datos["CORREOS"]);
    for($i=1; $i<=$total; $i++)
        {
        $correo = $datos["CORREOS"][$i-1];
        $registro = array(
            "TIPO" => "PACKING", "CODIGOCONSOLIDADO" => $datos["CODIGOCONSOLIDADO"], "CODIGOFACTURACLIENTE" => null,
            "CODIGOPACKING" => $codigo_packing, "OBSERVACIONES" => $correo["ETIQUETA"], "QUIEN" => $correo["QUIEN"],
            "USUARIO" => (int)$codigo_usuario, "ERRORPDF" => "No se pudo leer el PDF del packing"
            );
        $resultado = enviar_y_registrar_correo_dsft($configuracion, $registro, $correo["DESTINATARIOS"], $asunto, $texto, $datos["ARCHIVO"], $pdf);
        $resultados[] = array(
            "ETIQUETA" => $correo["ETIQUETA"],
            "OK"       => $resultado["OK"] ? 1 : 0,
            "MENSAJE"  => $resultado["OK"]
                ? "enviado a ".implode(", ", $resultado["PARA"]).($configuracion["MODOPRUEBA"] ? " (modo prueba)" : "")
                : $resultado["MENSAJE"]
            );
        }
    $titulos = titulos_envio_correo_dsft("PACKING", "CODIGOPACKING", array($codigo_packing));
    return json_encode(array("RESULTADOS" => $resultados, "TITULO" => $titulos[$codigo_packing]));
    }


// ============================================================================
// BALANCE (#083, con los ajustes del #084): "Transmitir al balance" por
// consolidado. Cada documento del consolidado tiene a lo sumo un movimiento
// vigente (ESTADO = 1) en movimiento_balance:
//   el invoice -> cuenta CLIENTE (consolidado.CODIGOCLIENTE), CARGO = el
//     TOTAL INVOICE de la pantalla (total_invoice_factura_cliente_dsft);
//   cada factura de finca -> cuenta FINCA (factura_finca.CODIGOFINCA), CARGO =
//     el TOTAL de su cabecera, y solo si la factura cuadra: lineas vivas +
//     CARGOCAJAS = TOTAL (evaluar_factura_finca_balance_dsft, la UNICA cuenta:
//     la del dialogo, la del listado y la de la linea de totales). Si una
//     factura del consolidado no cuadra, no se transmite nada.
// Lo transmitido se puede corregir (lineas, cajas, tipo, cabecera y cobros
// del invoice). Si lo que iria hoy al balance (monto, documento o fecha) ya
// no es lo del movimiento vigente, el documento queda "desactualizado" y la
// transmision siguiente lo actualiza en la misma transaccion: el movimiento
// anterior pasa a ESTADO -1 ("Actualizado por correccion") y entra uno nuevo.
// Lo que quita el documento o le cambia la cuenta (borrar, quitar, transferir,
// asignar o desasignar, la finca, y el cliente o la marcacion del
// consolidado) sigue frenado por bloqueo_balance_dsft, con el mismo aviso.
// Nada se borra de movimiento_balance.
// ============================================================================

// El aviso de un documento transmitido: el mismo en todas las funciones.
function aviso_transmitido_balance_dsft()
    {
    return "Transmitido al balance: para cambiarlo, devuélvalo del balance.";
    }

// Si se puede quitar un documento o cambiarle la cuenta, o si esta
// transmitido al balance (tiene un movimiento vigente). $tipo: FACTURAFINCA
// (codigo de factura_finca), INVOICE (factura_cliente) y CONSOLIDADO
// (cualquier documento transmitido del consolidado). Devuelve "" si se puede,
// el aviso si esta transmitido o, si no se pudo consultar, "No se pudo
// comprobar el balance" (y no se cambia nada).
function bloqueo_balance_dsft($tipo, $codigo)
    {
    global $link;
    $codigo = (int)$codigo;
    if($codigo <= 0)
        return "";
    $condiciones = array(
        "FACTURAFINCA" => "TIPOMOVIMIENTO = 'FACTURAFINCA' AND CODIGOFACTURAFINCA = ".$codigo,
        "INVOICE"      => "TIPOMOVIMIENTO = 'INVOICE' AND CODIGOFACTURACLIENTE = ".$codigo,
        "CONSOLIDADO"  => "CODIGOCONSOLIDADO = ".$codigo
        );
    if(!isset($condiciones[$tipo]))
        return "No se pudo comprobar el balance";
    $sql = "SELECT
        COUNT(*) AS VIGENTES
        FROM movimiento_balance
        WHERE ESTADO = 1
          AND ".$condiciones[$tipo];
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("bloqueo_balance_dsft (".$tipo."): ".mysqli_error($link));
        return "No se pudo comprobar el balance";
        }
    $fila = mysqli_fetch_assoc($resultado);
    return ((int)$fila["VIGENTES"] > 0) ? aviso_transmitido_balance_dsft() : "";
    }

// true solo si el documento esta transmitido (si la consulta falla, false: la
// pantalla queda como siempre y el servidor igual frena lo que no se puede).
function documento_transmitido_dsft($tipo, $codigo)
    {
    return bloqueo_balance_dsft($tipo, $codigo) == aviso_transmitido_balance_dsft();
    }

// ----- Cuentas -----

// Sumas de un invoice (lineas y cobros vivos, ESTADO >= 0) como columnas de un
// SELECT sobre factura_cliente con el alias fc: FLORES, COMISION (cobros tipo
// 1) y EXTRAS (los demas cobros, tambien los sin tipo). Las usan
// total_invoice_factura_cliente_dsft y la consulta del balance de varios
// invoices: la misma cuenta.
function sql_sumas_invoice_dsft()
    {
    return "(SELECT COALESCE(SUM(d.PRECIOTOTAL), 0)
            FROM detalle_factura_cliente d
            WHERE d.CODIGOFACTURACLIENTE = fc.CODIGO
              AND d.ESTADO >= 0) AS FLORES,
        (SELECT COALESCE(SUM(CASE WHEN cf.CODIGOTIPOCOBRO = 1 THEN cf.MONTO ELSE 0 END), 0)
            FROM cobro_factura_cliente cf
            WHERE cf.CODIGOFACTURACLIENTE = fc.CODIGO
              AND cf.ESTADO >= 0) AS COMISION,
        (SELECT COALESCE(SUM(CASE WHEN COALESCE(cf.CODIGOTIPOCOBRO, 0) <> 1 THEN cf.MONTO ELSE 0 END), 0)
            FROM cobro_factura_cliente cf
            WHERE cf.CODIGOFACTURACLIENTE = fc.CODIGO
              AND cf.ESTADO >= 0) AS EXTRAS";
    }

// TOTAL INVOICE a partir de sus tres sumas (cada una redondeada a 2).
// Devuelve array("FLORES", "COMISION", "EXTRAS", "TOTAL").
function armar_total_invoice_dsft($flores, $comision, $extras)
    {
    $flores   = round((float)$flores, 2);
    $comision = round((float)$comision, 2);
    $extras   = round((float)$extras, 2);
    return array(
        "FLORES"   => $flores,
        "COMISION" => $comision,
        "EXTRAS"   => $extras,
        "TOTAL"    => round($flores + $comision + $extras, 2)
        );
    }

// TOTAL INVOICE de un invoice: el de la pantalla del invoice
// (render_totales_factura_cliente_dsft), el del Excel / PDF y el que pasa al
// balance. Se calcula de las lineas y cobros vivos, no de la columna
// TOTALINVOICE. Devuelve array("FLORES", "COMISION", "EXTRAS", "TOTAL") o
// false si falla la consulta.
function total_invoice_factura_cliente_dsft($codigo_factura_cliente)
    {
    global $link;
    $codigo_factura_cliente = (int)$codigo_factura_cliente;
    $sql = "SELECT
        ".sql_sumas_invoice_dsft()."
        FROM factura_cliente fc
        WHERE fc.CODIGO = ".$codigo_factura_cliente;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("total_invoice_factura_cliente_dsft: ".mysqli_error($link));
        return false;
        }
    if(mysqli_num_rows($resultado) == 0)
        return armar_total_invoice_dsft(0, 0, 0);
    $fila = mysqli_fetch_assoc($resultado);
    return armar_total_invoice_dsft($fila["FLORES"], $fila["COMISION"], $fila["EXTRAS"]);
    }

// La cuenta de una factura de finca para el balance (#084), la UNICA: la
// usan el balance, el dialogo, el listado y la linea de totales
// (render_totales_factura_dsft). $fila: una fila de sql_facturas_balance_dsft.
// Cuadra si la suma de PRECIOTOTAL de sus lineas vivas + CARGOCAJAS = TOTAL de
// la cabecera (sin diferencia en centavos); sin TOTAL o con TOTAL en 0 no
// cuadra. Al balance va el TOTAL. CARGOFLETE, CARGOOTROS, DESCUENTO e IVAVALOR
// no entran en la cuenta: solo se avisan. Devuelve array("SUBTOTAL", "CAJAS",
// "SUMA" (subtotal + cajas), "TOTALCABECERA" (null sin TOTAL), "SINTOTAL",
// "MONTO" (lo que va al balance), "CUADRA", "DIFERENCIA" (suma - total),
// "FLETE", "OTROS", "DESCUENTO" (positivo), "IVA", "MONEDA", "LINEAS",
// "LINEASSINTIPO", "LINEASSINMEDIDA").
function evaluar_factura_finca_balance_dsft($fila)
    {
    $subtotal   = round((float)$fila["SUBTOTAL"], 2);
    $cajas      = round((float)$fila["CAJAS"], 2);
    $suma       = round($subtotal + $cajas, 2);
    $total      = ($fila["TOTAL"] === null) ? null : round((float)$fila["TOTAL"], 2);
    $sin_total  = ($total === null || abs($total) < 0.005);
    $diferencia = $sin_total ? 0 : round($suma - $total, 2);
    return array(
        "SUBTOTAL"        => $subtotal,
        "CAJAS"           => $cajas,
        "SUMA"            => $suma,
        "TOTALCABECERA"   => $total,
        "SINTOTAL"        => $sin_total ? 1 : 0,
        "MONTO"           => $sin_total ? 0 : $total,
        "CUADRA"          => (!$sin_total && abs($diferencia) < 0.005) ? 1 : 0,
        "DIFERENCIA"      => $diferencia,
        "FLETE"           => round((float)$fila["FLETE"], 2),
        "OTROS"           => round((float)$fila["OTROS"], 2),
        "DESCUENTO"       => round(abs((float)$fila["DESCUENTO"]), 2),
        "IVA"             => round((float)$fila["IVA"], 2),
        "MONEDA"          => trim((string)$fila["MONEDA"]),
        "LINEAS"          => (int)$fila["LINEAS"],
        "LINEASSINTIPO"   => (int)$fila["LINEASSINTIPO"],
        "LINEASSINMEDIDA" => (int)$fila["LINEASSINMEDIDA"]
        );
    }

// "flete $10.00, otros $2.50, descuento $3.00, IVA $12.00" (solo los que no
// son 0) o "": lo que trae la cabecera y no entra en la cuenta.
function texto_otros_cargos_factura_dsft($cuenta)
    {
    $partes = array();
    if(abs($cuenta["FLETE"]) >= 0.005)
        $partes[] = "flete $".number_format($cuenta["FLETE"], 2);
    if(abs($cuenta["OTROS"]) >= 0.005)
        $partes[] = "otros $".number_format($cuenta["OTROS"], 2);
    if(abs($cuenta["DESCUENTO"]) >= 0.005)
        $partes[] = "descuento $".number_format($cuenta["DESCUENTO"], 2);
    if(abs($cuenta["IVA"]) >= 0.005)
        $partes[] = "IVA $".number_format($cuenta["IVA"], 2);
    return implode(", ", $partes);
    }

// Avisos de una factura que no impiden transmitir.
function avisos_factura_balance_dsft($cuenta)
    {
    $avisos = array();
    if($cuenta["LINEAS"] == 0)
        $avisos[] = "Sin líneas";
    if($cuenta["LINEASSINTIPO"] > 0)
        $avisos[] = texto_lineas_dsft($cuenta["LINEASSINTIPO"])." sin tipo de producto";
    if($cuenta["LINEASSINMEDIDA"] > 0)
        $avisos[] = texto_lineas_dsft($cuenta["LINEASSINMEDIDA"])." sin medida";
    if($cuenta["MONEDA"] != "" && strtoupper($cuenta["MONEDA"]) != "USD")
        $avisos[] = "Moneda ".$cuenta["MONEDA"]." (no USD)";
    $otros = texto_otros_cargos_factura_dsft($cuenta);
    if($otros != "")
        $avisos[] = "La cabecera trae ".$otros.": no entran en la cuenta";
    return $avisos;
    }

// Consulta de facturas de finca para el balance: los datos de su cuenta
// (evaluar_factura_finca_balance_dsft), su consolidado y su movimiento
// vigente, si lo tiene. $condicion filtra factura_finca (alias ff) y
// $condicion_movimientos, movimiento_balance (para no recorrerla toda). Una
// sola consulta sirve para una factura, un consolidado o todo el listado: las
// lineas se suman en una tabla derivada agrupada por factura.
function sql_facturas_balance_dsft($condicion, $condicion_movimientos)
    {
    return "SELECT
        ff.CODIGO AS CODIGO,
        ff.CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO,
        ff.NUMEROFACTURA AS NUMEROFACTURA,
        ff.FINCA AS FINCA,
        COALESCE(ff.CODIGOFINCA, 0) AS CODIGOFINCA,
        p.nombre_proveedor AS NOMBREFINCA,
        ff.FECHAFACTURACION AS FECHAFACTURACION,
        c.FECHACONSOLIDADO AS FECHACONSOLIDADO,
        ff.TOTAL AS TOTAL,
        COALESCE(ff.CARGOCAJAS, 0) AS CAJAS,
        COALESCE(ff.CARGOFLETE, 0) AS FLETE,
        COALESCE(ff.CARGOOTROS, 0) AS OTROS,
        COALESCE(ff.DESCUENTO, 0) AS DESCUENTO,
        COALESCE(ff.IVAVALOR, 0) AS IVA,
        ff.MONEDA AS MONEDA,
        COALESCE(l.SUBTOTAL, 0) AS SUBTOTAL,
        COALESCE(l.LINEAS, 0) AS LINEAS,
        COALESCE(l.LINEASSINTIPO, 0) AS LINEASSINTIPO,
        COALESCE(l.LINEASSINMEDIDA, 0) AS LINEASSINMEDIDA,
        m.CODIGO AS MOVIMIENTO,
        m.CARGO AS CARGOBALANCE,
        m.DOCUMENTO AS DOCUMENTOBALANCE,
        m.FECHA AS FECHABALANCE,
        UNIX_TIMESTAMP(m.FECHAREGISTRO) AS MOMENTOBALANCE,
        u.username_usuario AS USUARIOBALANCE
        FROM factura_finca ff
        LEFT JOIN consolidado c ON c.CODIGO = ff.CODIGOCONSOLIDADO
        LEFT JOIN proveedor p ON p.codigo_proveedor = ff.CODIGOFINCA
        LEFT JOIN (SELECT
                       d.CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
                       SUM(d.PRECIOTOTAL) AS SUBTOTAL,
                       COUNT(*) AS LINEAS,
                       SUM(CASE WHEN COALESCE(d.CODIGOTIPOPRODUCTO, 0) = 0 THEN 1 ELSE 0 END) AS LINEASSINTIPO,
                       SUM(CASE WHEN COALESCE(d.LARGO, 0) <= 0 THEN 1 ELSE 0 END) AS LINEASSINMEDIDA
                   FROM detalle_factura_finca d
                   WHERE d.ESTADO >= 0
                     AND d.CODIGOFACTURAFINCA IN (SELECT ff.CODIGO FROM factura_finca ff WHERE ".$condicion.")
                   GROUP BY d.CODIGOFACTURAFINCA) l ON l.CODIGOFACTURAFINCA = ff.CODIGO
        LEFT JOIN (SELECT
                       CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
                       MAX(CODIGO) AS CODIGO
                   FROM movimiento_balance
                   WHERE ESTADO = 1
                     AND TIPOMOVIMIENTO = 'FACTURAFINCA'
                     AND ".$condicion_movimientos."
                   GROUP BY CODIGOFACTURAFINCA) mv ON mv.CODIGOFACTURAFINCA = ff.CODIGO
        LEFT JOIN movimiento_balance m ON m.CODIGO = mv.CODIGO
        LEFT JOIN usuario u ON u.codigo_usuario = m.CODIGOUSUARIOREGISTRA
        WHERE ".$condicion."
        ORDER BY ff.FINCA, ff.NUMEROFACTURA, ff.CODIGO";
    }

// Monto de UNA factura de finca para el balance (la linea de totales):
// evaluar_factura_finca_balance_dsft de su fila, o false si no existe o falla
// la consulta.
function monto_balance_factura_finca_dsft($codigo_ff)
    {
    global $link;
    $codigo_ff = (int)$codigo_ff;
    $resultado = mysqli_query($link, sql_facturas_balance_dsft("ff.CODIGO = ".$codigo_ff, "CODIGOFACTURAFINCA = ".$codigo_ff));
    if(!$resultado)
        {
        error_log("monto_balance_factura_finca_dsft: ".mysqli_error($link));
        return false;
        }
    if(mysqli_num_rows($resultado) == 0)
        return false;
    return evaluar_factura_finca_balance_dsft(mysqli_fetch_assoc($resultado));
    }

// Fecha valida (aaaa-mm-dd) o "" (FECHAFACTURACION la lee la IA como texto).
function fecha_valida_dsft($texto)
    {
    $texto = trim((string)$texto);
    if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $texto, $partes))
        return "";
    if(!checkdate((int)$partes[2], (int)$partes[3], (int)$partes[1]))
        return "";
    return $partes[1]."-".$partes[2]."-".$partes[3];
    }

// Numero de documento tal como queda en movimiento_balance.DOCUMENTO: sin
// espacios a los lados y hasta 64 letras ("" queda en NULL).
function documento_balance_dsft($numero)
    {
    return mb_substr_dsft(utf8_valido_dsft(trim((string)$numero)), 64);
    }

// "AAAA-MM-DD HH:MM por USUARIO" (hora de PHP: Ecuador).
function texto_momento_dsft($momento, $usuario)
    {
    $usuario = trim((string)$usuario);
    return (((int)$momento > 0) ? date("Y-m-d H:i", (int)$momento) : "?")." por ".(($usuario == "") ? "?" : $usuario);
    }

// Que cambio entre el movimiento vigente ($en_balance: CARGO, DOCUMENTO y
// FECHA) y lo que iria hoy al balance. Devuelve array("MONTO", "DOCUMENTO",
// "FECHA" (true si cambio), "ALGUNO" y "TEXTO" (por ejemplo "monto $50.00 ->
// $55.00; numero F-77 -> F-78", con la flecha y las tildes del texto visible),
// o "" si no cambio nada).
function cambios_balance_dsft($en_balance, $monto, $documento, $fecha)
    {
    $cambia_monto     = abs(round((float)$en_balance["CARGO"] - (float)$monto, 2)) >= 0.005;
    $cambia_documento = ((string)$en_balance["DOCUMENTO"] !== (string)$documento);
    $cambia_fecha     = ((string)$en_balance["FECHA"] !== (string)$fecha);
    $partes = array();
    if($cambia_monto)
        $partes[] = "monto $".number_format((float)$en_balance["CARGO"], 2)." → $".number_format((float)$monto, 2);
    if($cambia_documento)
        $partes[] = "número ".(((string)$en_balance["DOCUMENTO"] == "") ? "(vacío)" : $en_balance["DOCUMENTO"])." → ".(((string)$documento == "") ? "(vacío)" : $documento);
    if($cambia_fecha)
        $partes[] = "fecha ".(((string)$en_balance["FECHA"] == "") ? "(vacía)" : $en_balance["FECHA"])." → ".(((string)$fecha == "") ? "(vacía)" : $fecha);
    return array(
        "MONTO"     => $cambia_monto,
        "DOCUMENTO" => $cambia_documento,
        "FECHA"     => $cambia_fecha,
        "ALGUNO"    => ($cambia_monto || $cambia_documento || $cambia_fecha),
        "TEXTO"     => implode("; ", $partes)
        );
    }

// El movimiento vigente de una fila (columnas *BALANCE de las consultas del
// balance) o null si el documento no esta transmitido.
function en_balance_fila_dsft($fila)
    {
    if((int)$fila["MOVIMIENTO"] <= 0)
        return null;
    return array(
        "MOVIMIENTO" => (int)$fila["MOVIMIENTO"],
        "CARGO"      => round((float)$fila["CARGOBALANCE"], 2),
        "DOCUMENTO"  => (string)$fila["DOCUMENTOBALANCE"],
        "FECHA"      => (string)$fila["FECHABALANCE"],
        "CUANDO"     => texto_momento_dsft($fila["MOMENTOBALANCE"], $fila["USUARIOBALANCE"])
        );
    }

// Facturas de finca con su cuenta, lo que iria hoy al balance y su
// movimiento vigente, en una consulta (sql_facturas_balance_dsft). Devuelve
// una lista o false si falla. Cada una: CODIGO, CODIGOCONSOLIDADO, NUMERO,
// DOCUMENTO (el de hoy, como se grabaria), CODIGOFINCA, FINCA, SINFINCA, FECHA
// (la de hoy: FECHAFACTURACION o, si no es valida, la del consolidado),
// CUENTA (evaluar_factura_finca_balance_dsft), AVISOS, ENBALANCE (null si no
// esta transmitida) y CAMBIOS (cambios_balance_dsft; ALGUNO en false si no
// esta transmitida).
function facturas_balance_dsft($condicion, $condicion_movimientos)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $resultado = mysqli_query($link, sql_facturas_balance_dsft($condicion, $condicion_movimientos));
    if(!$resultado)
        {
        error_log("facturas_balance_dsft: ".mysqli_error($link));
        return false;
        }
    $facturas = array();
    $filas    = mysqli_num_rows($resultado);
    for($i=1; $i<=$filas; $i++)
        {
        $fila      = mysqli_fetch_assoc($resultado);
        $cuenta    = evaluar_factura_finca_balance_dsft($fila);
        $documento = documento_balance_dsft($fila["NUMEROFACTURA"]);
        $fecha     = fecha_valida_dsft($fila["FECHAFACTURACION"]);
        if($fecha == "")
            $fecha = fecha_valida_dsft($fila["FECHACONSOLIDADO"]);
        $en_balance   = en_balance_fila_dsft($fila);
        $cambios      = ($en_balance === null)
            ? array("MONTO" => false, "DOCUMENTO" => false, "FECHA" => false, "ALGUNO" => false, "TEXTO" => "")
            : cambios_balance_dsft($en_balance, $cuenta["MONTO"], $documento, $fecha);
        $codigo_finca = (int)$fila["CODIGOFINCA"];
        $facturas[] = array(
            "CODIGO"            => (int)$fila["CODIGO"],
            "CODIGOCONSOLIDADO" => (int)$fila["CODIGOCONSOLIDADO"],
            "NUMERO"            => utf8_valido_dsft(trim((string)$fila["NUMEROFACTURA"])),
            "DOCUMENTO"         => $documento,
            "CODIGOFINCA"       => $codigo_finca,
            "FINCA"             => utf8_valido_dsft((string)(($codigo_finca > 0) ? $fila["NOMBREFINCA"] : $fila["FINCA"])),
            "SINFINCA"          => ($codigo_finca > 0) ? 0 : 1,
            "FECHA"             => $fecha,
            "CUENTA"            => $cuenta,
            "AVISOS"            => avisos_factura_balance_dsft($cuenta),
            "ENBALANCE"         => $en_balance,
            "CAMBIOS"           => $cambios
            );
        }
    return $facturas;
    }

// ----- Comision del comisionista (#086) -----
// Cada marcacion puede tener un comisionista (marcacion.CODIGOCOMISIONISTA, un
// proveedor) y su porcentaje (PORCENTAJECOMISIONISTA), del #082. El
// comisionista gana ese porcentaje sobre el total de FLORES del invoice (sin
// la comision que se le cobra al cliente ni los otros cobros). Al transmitir
// el invoice entra ademas un movimiento TIPOCUENTA 'COMISIONISTA',
// TIPOMOVIMIENTO 'COMISION', con la base en CAMPOD1 y el porcentaje en CAMPOD2:
// quedan fijos, y un cambio posterior en la marcacion no toca lo transmitido.
// Esta desactualizada si cambio la base (con el porcentaje del movimiento, la
// cuenta de hoy ya no da su CARGO) o, desde el #087, si cambio el numero o la
// fecha del invoice: asi el estado de cuenta del comisionista muestra siempre
// el mismo numero y la misma fecha que el del cliente. Se actualiza al
// transmitir, con el mismo comisionista y el mismo porcentaje. La comision
// nunca impide transmitir.

// Comision = base x porcentaje / 100, redondeada a 2 decimales (la mitad hacia
// arriba, como ROUND de MySQL). Se calcula con enteros (centavos y centesimas
// de porcentaje) para que no dependa de como se guarda un decimal.
function monto_comision_dsft($base, $porcentaje)
    {
    $centavos   = (int)round((float)$base * 100);
    $centesimas = (int)round((float)$porcentaje * 100);
    $producto   = $centavos * $centesimas;
    $signo      = ($producto < 0) ? -1 : 1;
    return $signo * (int)floor((abs($producto) + 5000) / 10000) / 100;
    }

// "3.00% de $2,500.00".
function texto_cuenta_comision_dsft($porcentaje, $base)
    {
    return number_format((float)$porcentaje, 2)."% de $".number_format((float)$base, 2);
    }

// "Comision de <comisionista>: 3.00% de $2,500.00 = $75.00", con su tilde (la linea del
// dialogo de transmitir).
function texto_comision_balance_dsft($comisionista, $porcentaje, $base, $monto)
    {
    return "Comisión de ".$comisionista.": ".texto_cuenta_comision_dsft($porcentaje, $base)." = $".number_format((float)$monto, 2);
    }

// La comision de un invoice (una fila de sql_invoices_balance_dsft), su total
// de flores de hoy y el numero y la fecha que el invoice llevaria hoy al
// balance. Devuelve array("ESTADO", "ENBALANCE", "HOY", "CAMBIOS"):
//   ENBALANCE: el movimiento vigente (MOVIMIENTO, CARGO, BASE, PORCENTAJE,
//     DOCUMENTO, FECHA, CODIGOCOMISIONISTA, COMISIONISTA, CUANDO) o null.
//   HOY: lo que iria hoy al balance (CODIGOCOMISIONISTA, COMISIONISTA,
//     PORCENTAJE, BASE, MONTO) o null. Con un movimiento vigente, el
//     comisionista y el porcentaje son los del movimiento; sin el, los de la
//     marcacion (si tiene comisionista, porcentaje mayor a 0 y la comision da
//     mas de 0).
//   ESTADO: NINGUNA (no hay ni corresponde), PENDIENTE (corresponde y no esta
//     transmitida), ALDIA o DESACTUALIZADA (cambio la base, el numero o la
//     fecha del invoice).
//   CAMBIOS: que cambio (cambios_balance_dsft: MONTO, DOCUMENTO, FECHA, ALGUNO
//     y TEXTO), o null sin movimiento vigente.
function comision_invoice_balance_dsft($fila, $flores, $documento, $fecha)
    {
    $flores = round((float)$flores, 2);
    if((int)$fila["MOVIMIENTOCOMISION"] > 0)
        {
        $porcentaje = round((float)$fila["PORCENTAJECOMISION"], 2);
        $nombre     = ($fila["NOMBRECUENTACOMISION"] === null) ? "(comisionista ".(int)$fila["CUENTACOMISION"].")" : utf8_valido_dsft((string)$fila["NOMBRECUENTACOMISION"]);
        $en_balance = array(
            "MOVIMIENTO"         => (int)$fila["MOVIMIENTOCOMISION"],
            "CARGO"              => round((float)$fila["CARGOCOMISION"], 2),
            "BASE"               => round((float)$fila["BASECOMISION"], 2),
            "PORCENTAJE"         => $porcentaje,
            "DOCUMENTO"          => (string)$fila["DOCUMENTOCOMISION"],
            "FECHA"              => (string)$fila["FECHACOMISION"],
            "CODIGOCOMISIONISTA" => (int)$fila["CUENTACOMISION"],
            "COMISIONISTA"       => $nombre,
            "CUANDO"             => texto_momento_dsft($fila["MOMENTOCOMISION"], $fila["USUARIOCOMISION"])
            );
        $monto   = monto_comision_dsft($flores, $porcentaje);
        // La misma comparacion que el invoice y las facturas: monto, numero
        // y fecha.
        $cambios = cambios_balance_dsft($en_balance, $monto, $documento, $fecha);
        return array(
            "ESTADO"    => $cambios["ALGUNO"] ? "DESACTUALIZADA" : "ALDIA",
            "ENBALANCE" => $en_balance,
            "HOY"       => array("CODIGOCOMISIONISTA" => $en_balance["CODIGOCOMISIONISTA"], "COMISIONISTA" => $nombre,
                "PORCENTAJE" => $porcentaje, "BASE" => $flores, "MONTO" => $monto),
            "CAMBIOS"   => $cambios
            );
        }
    $porcentaje = round((float)$fila["PORCENTAJECOMISIONISTA"], 2);
    if((int)$fila["CODIGOCOMISIONISTA"] > 0 && $porcentaje > 0 && $fila["NOMBRECOMISIONISTA"] !== null)
        {
        $monto = monto_comision_dsft($flores, $porcentaje);
        if($monto > 0)
            return array(
                "ESTADO"    => "PENDIENTE",
                "ENBALANCE" => null,
                "HOY"       => array("CODIGOCOMISIONISTA" => (int)$fila["CODIGOCOMISIONISTA"], "COMISIONISTA" => utf8_valido_dsft((string)$fila["NOMBRECOMISIONISTA"]),
                    "PORCENTAJE" => $porcentaje, "BASE" => $flores, "MONTO" => $monto),
                "CAMBIOS"   => null
                );
        }
    return array("ESTADO" => "NINGUNA", "ENBALANCE" => null, "HOY" => null, "CAMBIOS" => null);
    }

// "a", "a y b", "a, b y c".
function lista_texto_dsft($partes)
    {
    $total = count($partes);
    if($total == 0)
        return "";
    if($total == 1)
        return $partes[0];
    return implode(", ", array_slice($partes, 0, $total - 1))." y ".$partes[$total - 1];
    }

// Consulta de invoices vivos para el balance: sus tres sumas
// (sql_sumas_invoice_dsft), su consolidado y su movimiento vigente, si lo
// tiene; y, para la comision (#086), el comisionista y el porcentaje de su
// marcacion y su movimiento COMISION vigente. Como sql_facturas_balance_dsft
// ($condicion sobre factura_cliente, alias fc).
function sql_invoices_balance_dsft($condicion, $condicion_movimientos)
    {
    return "SELECT
        fc.CODIGO AS CODIGO,
        fc.CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO,
        fc.NUMEROINVOICE AS NUMEROINVOICE,
        fc.FECHAINVOICE AS FECHAINVOICE,
        COALESCE(fc.CODIGOMARCACION, 0) AS CODIGOMARCACION,
        fc.NOMBREMARCACION AS NOMBREMARCACION,
        c.FECHACONSOLIDADO AS FECHACONSOLIDADO,
        cl.NOMBRECLIENTE AS NOMBRECLIENTE,
        ".sql_sumas_invoice_dsft().",
        m.CODIGO AS MOVIMIENTO,
        m.CARGO AS CARGOBALANCE,
        m.DOCUMENTO AS DOCUMENTOBALANCE,
        m.FECHA AS FECHABALANCE,
        UNIX_TIMESTAMP(m.FECHAREGISTRO) AS MOMENTOBALANCE,
        u.username_usuario AS USUARIOBALANCE,
        COALESCE(mc.CODIGOCOMISIONISTA, 0) AS CODIGOCOMISIONISTA,
        COALESCE(mc.PORCENTAJECOMISIONISTA, 0) AS PORCENTAJECOMISIONISTA,
        pc.nombre_proveedor AS NOMBRECOMISIONISTA,
        km.CODIGO AS MOVIMIENTOCOMISION,
        km.CARGO AS CARGOCOMISION,
        km.CODIGOCUENTA AS CUENTACOMISION,
        km.CAMPOD1 AS BASECOMISION,
        km.CAMPOD2 AS PORCENTAJECOMISION,
        km.DOCUMENTO AS DOCUMENTOCOMISION,
        km.FECHA AS FECHACOMISION,
        UNIX_TIMESTAMP(km.FECHAREGISTRO) AS MOMENTOCOMISION,
        uk.username_usuario AS USUARIOCOMISION,
        pk.nombre_proveedor AS NOMBRECUENTACOMISION
        FROM factura_cliente fc
        LEFT JOIN consolidado c ON c.CODIGO = fc.CODIGOCONSOLIDADO
        LEFT JOIN cliente cl ON cl.CODIGO = c.CODIGOCLIENTE
        LEFT JOIN marcacion mc ON mc.CODIGO = fc.CODIGOMARCACION
        LEFT JOIN proveedor pc ON pc.codigo_proveedor = mc.CODIGOCOMISIONISTA
        LEFT JOIN (SELECT
                       CODIGOFACTURACLIENTE AS CODIGOFACTURACLIENTE,
                       MAX(CODIGO) AS CODIGO
                   FROM movimiento_balance
                   WHERE ESTADO = 1
                     AND TIPOMOVIMIENTO = 'COMISION'
                     AND ".$condicion_movimientos."
                   GROUP BY CODIGOFACTURACLIENTE) kv ON kv.CODIGOFACTURACLIENTE = fc.CODIGO
        LEFT JOIN movimiento_balance km ON km.CODIGO = kv.CODIGO
        LEFT JOIN usuario uk ON uk.codigo_usuario = km.CODIGOUSUARIOREGISTRA
        LEFT JOIN proveedor pk ON pk.codigo_proveedor = km.CODIGOCUENTA
        LEFT JOIN (SELECT
                       CODIGOFACTURACLIENTE AS CODIGOFACTURACLIENTE,
                       MAX(CODIGO) AS CODIGO
                   FROM movimiento_balance
                   WHERE ESTADO = 1
                     AND TIPOMOVIMIENTO = 'INVOICE'
                     AND ".$condicion_movimientos."
                   GROUP BY CODIGOFACTURACLIENTE) mv ON mv.CODIGOFACTURACLIENTE = fc.CODIGO
        LEFT JOIN movimiento_balance m ON m.CODIGO = mv.CODIGO
        LEFT JOIN usuario u ON u.codigo_usuario = m.CODIGOUSUARIOREGISTRA
        WHERE fc.ESTADO >= 0
          AND ".$condicion."
        ORDER BY fc.CODIGO";
    }

// Invoices vivos con su TOTAL INVOICE, lo que iria hoy al balance y su
// movimiento vigente, en una consulta. Devuelve una lista o false si falla.
// Cada uno: CODIGO, CODIGOCONSOLIDADO, NUMERO, DOCUMENTO, FECHA (FECHAINVOICE
// o, si no es valida, la del consolidado), CODIGOMARCACION, MARCACION,
// CLIENTE, MONTO (el TOTAL INVOICE), FLORES, ENBALANCE, CAMBIOS y COMISION
// (comision_invoice_balance_dsft).
function invoices_balance_dsft($condicion, $condicion_movimientos)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $resultado = mysqli_query($link, sql_invoices_balance_dsft($condicion, $condicion_movimientos));
    if(!$resultado)
        {
        error_log("invoices_balance_dsft: ".mysqli_error($link));
        return false;
        }
    $invoices = array();
    $filas    = mysqli_num_rows($resultado);
    for($i=1; $i<=$filas; $i++)
        {
        $fila      = mysqli_fetch_assoc($resultado);
        $total     = armar_total_invoice_dsft($fila["FLORES"], $fila["COMISION"], $fila["EXTRAS"]);
        $documento = documento_balance_dsft($fila["NUMEROINVOICE"]);
        $fecha     = fecha_valida_dsft($fila["FECHAINVOICE"]);
        if($fecha == "")
            $fecha = fecha_valida_dsft($fila["FECHACONSOLIDADO"]);
        $en_balance = en_balance_fila_dsft($fila);
        $cambios    = ($en_balance === null)
            ? array("MONTO" => false, "DOCUMENTO" => false, "FECHA" => false, "ALGUNO" => false, "TEXTO" => "")
            : cambios_balance_dsft($en_balance, $total["TOTAL"], $documento, $fecha);
        $invoices[] = array(
            "CODIGO"            => (int)$fila["CODIGO"],
            "CODIGOCONSOLIDADO" => (int)$fila["CODIGOCONSOLIDADO"],
            "NUMERO"            => utf8_valido_dsft(trim((string)$fila["NUMEROINVOICE"])),
            "DOCUMENTO"         => $documento,
            "FECHA"             => $fecha,
            "CODIGOMARCACION"   => (int)$fila["CODIGOMARCACION"],
            "MARCACION"         => utf8_valido_dsft((string)$fila["NOMBREMARCACION"]),
            "CLIENTE"           => utf8_valido_dsft((string)$fila["NOMBRECLIENTE"]),
            "MONTO"             => $total["TOTAL"],
            "FLORES"            => $total["FLORES"],
            "ENBALANCE"         => $en_balance,
            "CAMBIOS"           => $cambios,
            "COMISION"          => comision_invoice_balance_dsft($fila, $total["FLORES"], $documento, $fecha)
            );
        }
    return $invoices;
    }

// Una lista de facturas_balance_dsft o invoices_balance_dsft agrupada por
// CODIGOCONSOLIDADO: codigo => lista.
function agrupar_por_consolidado_dsft($lista)
    {
    $grupos = array();
    $total  = count($lista);
    for($i=1; $i<=$total; $i++)
        {
        $codigo = $lista[$i-1]["CODIGOCONSOLIDADO"];
        if(!isset($grupos[$codigo]))
            $grupos[$codigo] = array();
        $grupos[$codigo][] = $lista[$i-1];
        }
    return $grupos;
    }

// ----- Estado del consolidado -----

// Conteo del balance de UN consolidado a partir de su cliente, sus invoices y
// facturas (invoices_balance_dsft, facturas_balance_dsft) y sus movimientos
// vigentes: lo que usa estado_balance_consolidado_dsft. CODIGOCLIENTE,
// INVOICES, INVOICESTRANSMITIDOS, FACTURAS, FACTURASTRANSMITIDAS,
// PENDIENTESSINFINCA (sin transmitir y sin finca confirmada), NOCUADRAN
// (todas las facturas, transmitidas o no), DESACTUALIZADOS (documentos
// transmitidos con cambios, y comisiones con la base cambiada), VIGENTES y
// COMISIONESPENDIENTES (#086: invoices transmitidos a los que les corresponde
// una comision que todavia no esta en el balance).
function conteo_balance_dsft($codigo_cliente, $invoices, $facturas, $vigentes)
    {
    $conteo = array(
        "CODIGOCLIENTE" => (int)$codigo_cliente, "INVOICES" => count($invoices), "INVOICESTRANSMITIDOS" => 0,
        "FACTURAS" => count($facturas), "FACTURASTRANSMITIDAS" => 0, "PENDIENTESSINFINCA" => 0,
        "NOCUADRAN" => 0, "DESACTUALIZADOS" => 0, "VIGENTES" => (int)$vigentes, "COMISIONESPENDIENTES" => 0
        );
    $total_invoices = count($invoices);
    for($i=1; $i<=$total_invoices; $i++)
        {
        if($invoices[$i-1]["ENBALANCE"] !== null)
            {
            $conteo["INVOICESTRANSMITIDOS"]++;
            if($invoices[$i-1]["CAMBIOS"]["ALGUNO"])
                $conteo["DESACTUALIZADOS"]++;
            if($invoices[$i-1]["COMISION"]["ESTADO"] == "PENDIENTE")
                $conteo["COMISIONESPENDIENTES"]++;
            }
        if($invoices[$i-1]["COMISION"]["ESTADO"] == "DESACTUALIZADA")
            $conteo["DESACTUALIZADOS"]++;
        }
    $total_facturas = count($facturas);
    for($i=1; $i<=$total_facturas; $i++)
        {
        $factura = $facturas[$i-1];
        if($factura["ENBALANCE"] !== null)
            {
            $conteo["FACTURASTRANSMITIDAS"]++;
            if($factura["CAMBIOS"]["ALGUNO"])
                $conteo["DESACTUALIZADOS"]++;
            }
        else if($factura["SINFINCA"] == 1)
            $conteo["PENDIENTESSINFINCA"]++;
        if($factura["CUENTA"]["CUADRA"] == 0)
            $conteo["NOCUADRAN"]++;
        }
    return $conteo;
    }

// Estado del balance de varios consolidados a la vez, para el icono de OPC
// del listado: 4 consultas para todos (nunca una por fila). Devuelve, por
// codigo, el conteo de conteo_balance_dsft, o false si falla una consulta.
function resumen_balance_consolidados_dsft($codigos)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $resumen = array();
    $lista   = array();
    $valores = is_array($codigos) ? array_values($codigos) : array();
    for($i=1; $i<=count($valores); $i++)
        {
        $codigo = (int)$valores[$i-1];
        if($codigo <= 0 || isset($resumen[$codigo]))
            continue;
        $resumen[$codigo] = conteo_balance_dsft(0, array(), array(), 0);
        $lista[] = $codigo;
        }
    if(count($lista) == 0)
        return $resumen;
    $in = implode(",", $lista);

    // Cliente de cada consolidado y movimientos vigentes de cada uno.
    $clientes = array();
    $vigentes = array();
    $consultas = array(
        "CLIENTES" => "SELECT
            c.CODIGO AS CODIGO,
            COALESCE(c.CODIGOCLIENTE, 0) AS VALOR
            FROM consolidado c
            WHERE c.CODIGO IN (".$in.")",
        "VIGENTES" => "SELECT
            CODIGOCONSOLIDADO AS CODIGO,
            COUNT(*) AS VALOR
            FROM movimiento_balance
            WHERE ESTADO = 1
              AND CODIGOCONSOLIDADO IN (".$in.")
            GROUP BY CODIGOCONSOLIDADO"
        );
    $claves = array_keys($consultas);
    for($c=1; $c<=count($claves); $c++)
        {
        $resultado = mysqli_query($link, $consultas[$claves[$c-1]]);
        if(!$resultado)
            {
            error_log("resumen_balance_consolidados_dsft (".$claves[$c-1]."): ".mysqli_error($link));
            return false;
            }
        $filas = mysqli_num_rows($resultado);
        for($i=1; $i<=$filas; $i++)
            {
            $fila = mysqli_fetch_assoc($resultado);
            if($claves[$c-1] == "CLIENTES")
                $clientes[(int)$fila["CODIGO"]] = (int)$fila["VALOR"];
            else
                $vigentes[(int)$fila["CODIGO"]] = (int)$fila["VALOR"];
            }
        }

    // Invoices y facturas de todos, con sus cuentas: una consulta cada uno.
    $invoices = invoices_balance_dsft("fc.CODIGOCONSOLIDADO IN (".$in.")", "CODIGOCONSOLIDADO IN (".$in.")");
    $facturas = facturas_balance_dsft("ff.CODIGOCONSOLIDADO IN (".$in.")", "CODIGOCONSOLIDADO IN (".$in.")");
    if($invoices === false || $facturas === false)
        return false;
    $invoices = agrupar_por_consolidado_dsft($invoices);
    $facturas = agrupar_por_consolidado_dsft($facturas);
    for($i=1; $i<=count($lista); $i++)
        {
        $codigo = $lista[$i-1];
        $resumen[$codigo] = conteo_balance_dsft(
            isset($clientes[$codigo]) ? $clientes[$codigo] : 0,
            isset($invoices[$codigo]) ? $invoices[$codigo] : array(),
            isset($facturas[$codigo]) ? $facturas[$codigo] : array(),
            isset($vigentes[$codigo]) ? $vigentes[$codigo] : 0
            );
        }
    return $resumen;
    }

// "1 factura" / "N facturas".
function texto_facturas_dsft($cantidad)
    {
    $cantidad = (int)$cantidad;
    return ($cantidad == 1) ? "1 factura" : $cantidad." facturas";
    }

// Estado del balance de UN consolidado (un conteo de conteo_balance_dsft, o
// false). Devuelve array("ESTADO" => GRIS | VERDE | AZUL | NARANJA, "COLOR",
// "TITULO", "BLOQUEOS" (lo que impide transmitir), "PENDIENTEINVOICE" (bool),
// "PENDIENTESFACTURAS" (cuantas sin transmitir), "PENDIENTECOMISION" (#086: el
// invoice esta transmitido y falta su comision), "DESACTUALIZADOS" (cuantos
// documentos transmitidos con cambios) y "PUEDE" (hay algo para transmitir o
// actualizar y nada lo impide)).
//   GRIS: algo impide transmitir (el title dice que), aunque ya haya algo
//     transmitido; lo transmitido queda como esta.
//   VERDE: nada transmitido y listo para transmitir.
//   AZUL: todo transmitido y al dia.
//   NARANJA: transmitido, pero hay algo nuevo sin transmitir (una factura que
//     llego tarde, un documento devuelto) o correcciones sin actualizar.
function estado_balance_consolidado_dsft($conteo)
    {
    if(!is_array($conteo))
        return array("ESTADO" => "GRIS", "COLOR" => "#bdbdbd", "TITULO" => "No se pudo calcular el estado del balance",
            "BLOQUEOS" => array("No se pudo calcular el estado del balance"), "PENDIENTEINVOICE" => false,
            "PENDIENTESFACTURAS" => 0, "PENDIENTECOMISION" => false, "DESACTUALIZADOS" => 0, "PUEDE" => false);
    $invoices   = (int)$conteo["INVOICES"];
    $facturas   = (int)$conteo["FACTURAS"];
    $sin_finca  = (int)$conteo["PENDIENTESSINFINCA"];
    $no_cuadran = (int)$conteo["NOCUADRAN"];
    $bloqueos   = array();
    if($invoices == 0)
        $bloqueos[] = "Sin invoice";
    else if($invoices > 1)
        $bloqueos[] = $invoices." invoices: debe quedar uno";
    if((int)$conteo["CODIGOCLIENTE"] <= 0)
        $bloqueos[] = "Sin cliente";
    if($facturas == 0)
        $bloqueos[] = "Sin facturas";
    if($sin_finca > 0)
        $bloqueos[] = ($sin_finca == 1) ? "1 factura sin finca confirmada" : $sin_finca." facturas sin finca confirmada";
    if($no_cuadran > 0)
        $bloqueos[] = ($no_cuadran == 1) ? "1 factura no cuadra con su total" : $no_cuadran." facturas no cuadran con su total";

    $pendiente_invoice   = !($invoices == 1 && (int)$conteo["INVOICESTRANSMITIDOS"] == 1);
    $pendientes_facturas = $facturas - (int)$conteo["FACTURASTRANSMITIDAS"];
    $desactualizados     = (int)$conteo["DESACTUALIZADOS"];
    // La comision de un invoice que todavia no se transmitio va con el; aparte
    // solo cuenta la de un invoice ya transmitido.
    $pendiente_comision  = !$pendiente_invoice && isset($conteo["COMISIONESPENDIENTES"]) && (int)$conteo["COMISIONESPENDIENTES"] > 0;
    $hay_pendiente       = $pendiente_invoice || $pendientes_facturas > 0 || $pendiente_comision;
    $puede               = ($hay_pendiente || $desactualizados > 0) && count($bloqueos) == 0;
    $partes = array();
    if($pendiente_invoice)
        $partes[] = "el invoice";
    if($pendientes_facturas > 0)
        $partes[] = texto_facturas_dsft($pendientes_facturas);
    if($pendiente_comision)
        $partes[] = "la comisión";

    if(count($bloqueos) > 0)
        {
        $estado = "GRIS";
        $color  = "#bdbdbd";
        $titulo = "No se puede transmitir al balance: ".implode("; ", $bloqueos);
        }
    else if((int)$conteo["VIGENTES"] == 0)
        {
        $estado = "VERDE";
        $color  = "#2e7d32";
        $titulo = "Listo para transmitir al balance: ".lista_texto_dsft($partes);
        }
    else if($desactualizados > 0)
        {
        $estado = "NARANJA";
        $color  = "#d4890e";
        $titulo = "Transmitido, con cambios sin actualizar";
        if($hay_pendiente)
            $titulo .= "; falta transmitir ".lista_texto_dsft($partes);
        }
    else if($hay_pendiente)
        {
        $estado = "NARANJA";
        $color  = "#d4890e";
        $titulo = "Transmitido al balance; falta transmitir ".lista_texto_dsft($partes);
        }
    else
        {
        $estado = "AZUL";
        $color  = "#1565c0";
        $titulo = "Todo transmitido al balance";
        }
    return array("ESTADO" => $estado, "COLOR" => $color, "TITULO" => $titulo, "BLOQUEOS" => $bloqueos,
        "PENDIENTEINVOICE" => $pendiente_invoice, "PENDIENTESFACTURAS" => $pendientes_facturas, "PENDIENTECOMISION" => $pendiente_comision,
        "DESACTUALIZADOS" => $desactualizados, "PUEDE" => $puede);
    }

// Icono de balance de OPC (alerta y boton a la vez). El clic lo maneja la
// consola (delegado, con el codigo en data-codigo).
function html_icono_balance_dsft($codigo_consolidado, $estado)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    return '<a class="icono_balance" id="id_balance_consolidado_'.$codigo_consolidado.'" data-codigo="'.$codigo_consolidado.'"'
        .' style="cursor:pointer; color:'.$estado["COLOR"].'; margin-right:4px;"'
        .' title="'.htmlspecialchars($estado["TITULO"], ENT_QUOTES, "UTF-8").'"><i class="icon-calculate"></i></a>';
    }

// ----- Etiqueta EN BALANCE (tarjetas de factura y consola del invoice) -----

// Datos de la etiqueta de un documento transmitido (un elemento de
// facturas_balance_dsft o invoices_balance_dsft): CUANDO, CAMBIOS (0 o 1),
// DETALLE (que cambio), CUADRA (0 o 1; el invoice siempre 1) y ANTES (el
// cargo vigente).
function datos_etiqueta_balance_dsft($documento)
    {
    return array(
        "CUANDO"  => $documento["ENBALANCE"]["CUANDO"],
        "CAMBIOS" => $documento["CAMBIOS"]["ALGUNO"] ? 1 : 0,
        "DETALLE" => $documento["CAMBIOS"]["TEXTO"],
        "CUADRA"  => isset($documento["CUENTA"]) ? (int)$documento["CUENTA"]["CUADRA"] : 1,
        "ANTES"   => $documento["ENBALANCE"]["CARGO"]
        );
    }

// Title de la etiqueta: cuando se transmitio, que cambio, si no cuadra y que
// hace falta devolver del balance.
function titulo_etiqueta_balance_dsft($datos, $es_invoice)
    {
    $titulo = ($es_invoice ? "Transmitido" : "Transmitida")." al balance el ".$datos["CUANDO"].".";
    if((int)$datos["CAMBIOS"] == 1)
        $titulo .= "\nCon cambios sin actualizar (".$datos["DETALLE"]."): se actualiza al transmitir el consolidado.";
    if((int)$datos["CUADRA"] == 0)
        $titulo .= "\nNo cuadra con su total: el balance conserva $".number_format((float)$datos["ANTES"], 2)." hasta que cuadre.";
    $titulo .= $es_invoice
        ? "\nSe puede corregir; para borrarlo, devuélvalo del balance."
        : "\nSe puede corregir; para quitarla del consolidado, transferirla o cambiarle la finca, devuélvala del balance.";
    return $titulo;
    }

// La etiqueta: azul "EN BALANCE", o naranja "EN BALANCE (con cambios)" si lo
// que iria hoy al balance ya no es lo transmitido. $id: el de la etiqueta (la
// consola la repinta sin recargar).
function html_etiqueta_balance_dsft($id, $datos, $es_invoice)
    {
    $cambios = ((int)$datos["CAMBIOS"] == 1);
    return '<span class="etiqueta_balance'.($cambios ? ' etiqueta_balance_cambios' : '').'" id="'.$id.'"'
        .' title="'.htmlspecialchars(titulo_etiqueta_balance_dsft($datos, $es_invoice), ENT_QUOTES, "UTF-8").'">'
        .($cambios ? 'EN BALANCE (con cambios)' : 'EN BALANCE').'</span>';
    }

// Etiqueta de la tarjeta de una factura (detalle_consolidado_dsft).
function html_etiqueta_balance_factura_dsft($codigo_ff, $datos)
    {
    return html_etiqueta_balance_dsft("id_balance_factura_".(int)$codigo_ff, $datos, false);
    }

// Facturas transmitidas de un consolidado (para las tarjetas del detalle):
// codigo de factura => datos_etiqueta_balance_dsft. Una consulta. Si falla,
// ninguna (los controles quedan como siempre y el servidor igual frena lo que
// no se puede).
function facturas_transmitidas_consolidado_dsft($codigo_consolidado)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    $transmitidas = array();
    $facturas = facturas_balance_dsft("ff.CODIGOCONSOLIDADO = ".$codigo_consolidado, "CODIGOCONSOLIDADO = ".$codigo_consolidado);
    if($facturas === false)
        return $transmitidas;
    $total = count($facturas);
    for($i=1; $i<=$total; $i++)
        {
        if($facturas[$i-1]["ENBALANCE"] !== null)
            $transmitidas[$facturas[$i-1]["CODIGO"]] = datos_etiqueta_balance_dsft($facturas[$i-1]);
        }
    return $transmitidas;
    }

// Etiquetas de las facturas transmitidas para repintar las tarjetas sin
// recargar (facturas_pendientes_consolidado_dsft): lista de {CODIGO, CAMBIOS,
// TEXTO, TITULO}.
function etiquetas_balance_facturas_dsft($codigo_consolidado)
    {
    $transmitidas = facturas_transmitidas_consolidado_dsft($codigo_consolidado);
    $etiquetas    = array();
    $codigos      = array_keys($transmitidas);
    for($i=1; $i<=count($codigos); $i++)
        {
        $datos = $transmitidas[$codigos[$i-1]];
        $etiquetas[] = array(
            "CODIGO"  => (int)$codigos[$i-1],
            "CAMBIOS" => (int)$datos["CAMBIOS"],
            "TEXTO"   => ((int)$datos["CAMBIOS"] == 1) ? "EN BALANCE (con cambios)" : "EN BALANCE",
            "TITULO"  => titulo_etiqueta_balance_dsft($datos, false)
            );
        }
    return $etiquetas;
    }

// Etiqueta del invoice para su consola: array("TRANSMITIDO" (0 o 1),
// "CAMBIOS", "TEXTO", "TITULO"). TRANSMITIDO 0 si no esta en el balance o si
// no se pudo consultar.
function estado_balance_invoice_dsft($codigo_factura_cliente)
    {
    $codigo   = (int)$codigo_factura_cliente;
    $invoices = invoices_balance_dsft("fc.CODIGO = ".$codigo, "CODIGOFACTURACLIENTE = ".$codigo);
    if($invoices === false || count($invoices) == 0 || $invoices[0]["ENBALANCE"] === null)
        return array("TRANSMITIDO" => 0, "CAMBIOS" => 0, "TEXTO" => "", "TITULO" => "");
    $datos = datos_etiqueta_balance_dsft($invoices[0]);
    return array(
        "TRANSMITIDO" => 1,
        "CAMBIOS"     => (int)$datos["CAMBIOS"],
        "TEXTO"       => ((int)$datos["CAMBIOS"] == 1) ? "EN BALANCE (con cambios)" : "EN BALANCE",
        "TITULO"      => titulo_etiqueta_balance_dsft($datos, true)
        );
    }

// El estado del invoice como un span oculto al final de su detalle
// (detalle_factura_cliente_dsft): la consola repinta la etiqueta con el
// despues de cada cambio.
function html_estado_balance_invoice_dsft($codigo_factura_cliente)
    {
    $estado = estado_balance_invoice_dsft($codigo_factura_cliente);
    return '<span id="id_estado_balance_invoice" style="display:none;"'
        .' data-transmitido="'.(int)$estado["TRANSMITIDO"].'" data-cambios="'.(int)$estado["CAMBIOS"].'"'
        .' data-texto="'.htmlspecialchars($estado["TEXTO"], ENT_QUOTES, "UTF-8").'"'
        .' data-titulo="'.htmlspecialchars($estado["TITULO"], ENT_QUOTES, "UTF-8").'"></span>';
    }

// ----- Dialogo y transmision -----

// Todo lo del balance de un consolidado: el estado (el mismo del listado),
// lo que falta transmitir (el invoice y las facturas, con su monto y avisos),
// lo que se actualiza (documentos transmitidos con cambios), las facturas que
// no cuadran y lo ya transmitido. COMISION (#086): la comision que entra con
// esta transmision (CODIGOCOMISIONISTA, COMISIONISTA, PORCENTAJE, BASE, MONTO,
// TEXTO, INVOICE) o null. Lo usan el dialogo (preparar) y la
// transmision (dentro de su transaccion). array("ERROR" => texto) si no se
// puede.
function datos_balance_consolidado_dsft($codigo_consolidado)
    {
    global $link;
    $codigo_consolidado = (int)$codigo_consolidado;
    $sql = "SELECT
        c.CODIGO AS CODIGO,
        c.FECHACONSOLIDADO AS FECHACONSOLIDADO,
        COALESCE(c.CODIGOCLIENTE, 0) AS CODIGOCLIENTE,
        COALESCE(c.CODIGOMARCACION, 0) AS CODIGOMARCACION,
        cl.NOMBRECLIENTE AS NOMBRECLIENTE,
        m.NOMBREMARCACION AS NOMBREMARCACION
        FROM consolidado c
        LEFT JOIN cliente cl ON cl.CODIGO = c.CODIGOCLIENTE
        LEFT JOIN marcacion m ON m.CODIGO = c.CODIGOMARCACION
        WHERE c.CODIGO = ".$codigo_consolidado."
          AND c.ESTADO >= 0";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("datos_balance_consolidado_dsft (consolidado): ".mysqli_error($link));
        return array("ERROR" => "No se pudo leer el consolidado");
        }
    if(mysqli_num_rows($resultado) == 0)
        return array("ERROR" => "El consolidado no existe o fue eliminado");
    $fila_consolidado = mysqli_fetch_assoc($resultado);
    $consolidado = array(
        "CODIGO"          => $codigo_consolidado,
        "FECHA"           => fecha_valida_dsft($fila_consolidado["FECHACONSOLIDADO"]),
        "CODIGOCLIENTE"   => (int)$fila_consolidado["CODIGOCLIENTE"],
        "CODIGOMARCACION" => (int)$fila_consolidado["CODIGOMARCACION"],
        "CLIENTE"         => utf8_valido_dsft((string)$fila_consolidado["NOMBRECLIENTE"]),
        "MARCACION"       => utf8_valido_dsft((string)$fila_consolidado["NOMBREMARCACION"])
        );

    // Lo ya transmitido (vigente).
    $sql = "SELECT
        m.CODIGO AS CODIGO,
        m.TIPOMOVIMIENTO AS TIPOMOVIMIENTO,
        m.TIPOCUENTA AS TIPOCUENTA,
        m.DOCUMENTO AS DOCUMENTO,
        m.CARGO AS CARGO,
        m.FECHA AS FECHA,
        UNIX_TIMESTAMP(m.FECHAREGISTRO) AS MOMENTO,
        u.username_usuario AS USUARIO,
        m.CAMPOD1 AS BASE,
        m.CAMPOD2 AS PORCENTAJE,
        cl.NOMBRECLIENTE AS NOMBRECLIENTE,
        p.nombre_proveedor AS NOMBREFINCA
        FROM movimiento_balance m
        LEFT JOIN usuario u ON u.codigo_usuario = m.CODIGOUSUARIOREGISTRA
        LEFT JOIN cliente cl ON m.TIPOCUENTA = 'CLIENTE' AND cl.CODIGO = m.CODIGOCUENTA
        LEFT JOIN proveedor p ON m.TIPOCUENTA IN ('FINCA', 'COMISIONISTA') AND p.codigo_proveedor = m.CODIGOCUENTA
        WHERE m.ESTADO = 1
          AND m.CODIGOCONSOLIDADO = ".$codigo_consolidado."
        ORDER BY (m.TIPOMOVIMIENTO = 'INVOICE') DESC, (m.TIPOMOVIMIENTO = 'COMISION') DESC, m.CODIGO";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("datos_balance_consolidado_dsft (movimientos): ".mysqli_error($link));
        return array("ERROR" => "No se pudo leer lo transmitido");
        }
    $transmitidos = array();
    $filas = mysqli_num_rows($resultado);
    for($i=1; $i<=$filas; $i++)
        {
        $fila = mysqli_fetch_assoc($resultado);
        $transmitidos[] = array(
            "CODIGO"    => (int)$fila["CODIGO"],
            "TIPO"      => (string)$fila["TIPOMOVIMIENTO"],
            "DOCUMENTO" => utf8_valido_dsft((string)$fila["DOCUMENTO"]),
            "CUENTA"    => utf8_valido_dsft((string)(($fila["TIPOCUENTA"] == "CLIENTE") ? $fila["NOMBRECLIENTE"] : $fila["NOMBREFINCA"])),
            "CARGO"     => round((float)$fila["CARGO"], 2),
            "FECHA"     => (string)$fila["FECHA"],
            "CUANDO"    => texto_momento_dsft($fila["MOMENTO"], $fila["USUARIO"]),
            // Solo en una comision: "3.00% de $2,500.00".
            "CUENTACOMISION" => ($fila["TIPOMOVIMIENTO"] == "COMISION") ? texto_cuenta_comision_dsft($fila["PORCENTAJE"], $fila["BASE"]) : ""
            );
        }

    // Invoices y facturas con sus cuentas (las mismas funciones del listado).
    $invoices = invoices_balance_dsft("fc.CODIGOCONSOLIDADO = ".$codigo_consolidado, "CODIGOCONSOLIDADO = ".$codigo_consolidado);
    if($invoices === false)
        return array("ERROR" => "No se pudo leer el invoice");
    $facturas = facturas_balance_dsft("ff.CODIGOCONSOLIDADO = ".$codigo_consolidado, "CODIGOCONSOLIDADO = ".$codigo_consolidado);
    if($facturas === false)
        return array("ERROR" => "No se pudieron leer las facturas");
    $estado = estado_balance_consolidado_dsft(conteo_balance_dsft($consolidado["CODIGOCLIENTE"], $invoices, $facturas, count($transmitidos)));

    // El invoice: para transmitir (sin movimiento) o para actualizar (con
    // cambios). Solo si hay uno.
    $invoice    = null;
    $comision   = null;
    $actualizar = array();
    if(count($invoices) == 1)
        {
        $datos_invoice = array(
            "CODIGO"          => $invoices[0]["CODIGO"],
            "NUMERO"          => $invoices[0]["NUMERO"],
            "FECHA"           => $invoices[0]["FECHA"],
            "CODIGOMARCACION" => $invoices[0]["CODIGOMARCACION"],
            "MARCACION"       => $invoices[0]["MARCACION"],
            "CLIENTE"         => $consolidado["CLIENTE"],
            "MONTO"           => $invoices[0]["MONTO"]
            );
        if($invoices[0]["ENBALANCE"] === null)
            $invoice = $datos_invoice;
        else if($invoices[0]["CAMBIOS"]["ALGUNO"])
            $actualizar[] = array(
                "TIPO"       => "INVOICE",
                "MOVIMIENTO" => $invoices[0]["ENBALANCE"]["MOVIMIENTO"],
                "DOCUMENTO"  => ($datos_invoice["NUMERO"] != "") ? $datos_invoice["NUMERO"] : (string)$datos_invoice["CODIGO"],
                "CUENTA"     => $consolidado["CLIENTE"],
                "ANTES"      => $invoices[0]["ENBALANCE"],
                "AHORA"      => array("CARGO" => $datos_invoice["MONTO"], "DOCUMENTO" => $invoices[0]["DOCUMENTO"], "FECHA" => $datos_invoice["FECHA"]),
                "CAMBIOS"    => $invoices[0]["CAMBIOS"],
                "DATOS"      => $datos_invoice
                );

        // #086: la comision del comisionista. Pendiente: va con lo que se
        // transmite (con el invoice, o sola si el invoice ya esta en el
        // balance). Con la base, el numero o la fecha cambiados (#087): se
        // actualiza, con el comisionista y el porcentaje del movimiento.
        $de_comision = $invoices[0]["COMISION"];
        if($de_comision["ESTADO"] == "PENDIENTE")
            {
            $comision = $de_comision["HOY"];
            $comision["TEXTO"]   = texto_comision_balance_dsft($comision["COMISIONISTA"], $comision["PORCENTAJE"], $comision["BASE"], $comision["MONTO"]);
            $comision["INVOICE"] = $datos_invoice;
            }
        else if($de_comision["ESTADO"] == "DESACTUALIZADA")
            {
            $antes = $de_comision["ENBALANCE"];
            $ahora = $de_comision["HOY"];
            $actualizar[] = array(
                "TIPO"       => "COMISION",
                "MOVIMIENTO" => $antes["MOVIMIENTO"],
                "DOCUMENTO"  => ($datos_invoice["NUMERO"] != "") ? $datos_invoice["NUMERO"] : (string)$datos_invoice["CODIGO"],
                "CUENTA"     => $antes["COMISIONISTA"],
                "ANTES"      => array("CARGO" => $antes["CARGO"], "DOCUMENTO" => $antes["DOCUMENTO"], "FECHA" => $antes["FECHA"], "CUENTACOMISION" => texto_cuenta_comision_dsft($antes["PORCENTAJE"], $antes["BASE"])),
                "AHORA"      => array("CARGO" => $ahora["MONTO"], "DOCUMENTO" => $invoices[0]["DOCUMENTO"], "FECHA" => $datos_invoice["FECHA"], "CUENTACOMISION" => texto_cuenta_comision_dsft($ahora["PORCENTAJE"], $ahora["BASE"])),
                "CAMBIOS"    => $de_comision["CAMBIOS"],
                "DATOS"      => array("INVOICE" => $datos_invoice, "COMISION" => $ahora)
                );
            }
        }

    // Facturas: para transmitir, para actualizar y las que no cuadran.
    $nuevas     = array();
    $no_cuadran = array();
    $total_facturas = count($facturas);
    for($i=1; $i<=$total_facturas; $i++)
        {
        $factura = $facturas[$i-1];
        $cuenta  = $factura["CUENTA"];
        $datos_factura = array(
            "CODIGO"        => $factura["CODIGO"],
            "NUMERO"        => $factura["NUMERO"],
            "CODIGOFINCA"   => $factura["CODIGOFINCA"],
            "FINCA"         => $factura["FINCA"],
            "SINFINCA"      => $factura["SINFINCA"],
            "FECHA"         => $factura["FECHA"],
            "MONTO"         => $cuenta["MONTO"],
            "TOTALCABECERA" => $cuenta["TOTALCABECERA"],
            "SUBTOTAL"      => $cuenta["SUBTOTAL"],
            "CAJAS"         => $cuenta["CAJAS"],
            "SUMA"          => $cuenta["SUMA"],
            "SINTOTAL"      => $cuenta["SINTOTAL"],
            "CUADRA"        => $cuenta["CUADRA"],
            "DIFERENCIA"    => $cuenta["DIFERENCIA"],
            "AVISOS"        => $factura["AVISOS"]
            );
        if($factura["ENBALANCE"] === null)
            $nuevas[] = $datos_factura;
        else if($factura["CAMBIOS"]["ALGUNO"])
            $actualizar[] = array(
                "TIPO"       => "FACTURAFINCA",
                "MOVIMIENTO" => $factura["ENBALANCE"]["MOVIMIENTO"],
                "DOCUMENTO"  => $factura["NUMERO"],
                "CUENTA"     => $factura["FINCA"],
                "ANTES"      => $factura["ENBALANCE"],
                "AHORA"      => array("CARGO" => $cuenta["MONTO"], "DOCUMENTO" => $factura["DOCUMENTO"], "FECHA" => $factura["FECHA"]),
                "CAMBIOS"    => $factura["CAMBIOS"],
                "DATOS"      => $datos_factura
                );
        if($cuenta["CUADRA"] == 0)
            $no_cuadran[] = array(
                "CODIGO"        => $factura["CODIGO"],
                "NUMERO"        => $factura["NUMERO"],
                "FINCA"         => $factura["FINCA"],
                "SUBTOTAL"      => $cuenta["SUBTOTAL"],
                "CAJAS"         => $cuenta["CAJAS"],
                "SUMA"          => $cuenta["SUMA"],
                "TOTALCABECERA" => $cuenta["TOTALCABECERA"],
                "SINTOTAL"      => $cuenta["SINTOTAL"],
                "DIFERENCIA"    => $cuenta["DIFERENCIA"],
                "ENBALANCE"     => ($factura["ENBALANCE"] === null) ? null : $factura["ENBALANCE"]["CARGO"]
                );
        }

    return array(
        "ERROR"        => "",
        "CONSOLIDADO"  => $consolidado,
        "ESTADO"       => $estado,
        "INVOICE"      => $estado["PENDIENTEINVOICE"] ? $invoice : null,
        "COMISION"     => $comision,
        "FACTURAS"     => $nuevas,
        "ACTUALIZAR"   => $actualizar,
        "NOCUADRAN"    => $no_cuadran,
        "TRANSMITIDOS" => $transmitidos
        );
    }

// Codigo del invoice que se transmite o se actualiza ahora (0 si ninguno).
function invoice_de_la_transmision_dsft($datos)
    {
    if($datos["INVOICE"] !== null)
        return (int)$datos["INVOICE"]["CODIGO"];
    $total = count($datos["ACTUALIZAR"]);
    for($i=1; $i<=$total; $i++)
        {
        if($datos["ACTUALIZAR"][$i-1]["TIPO"] == "INVOICE")
            return (int)$datos["ACTUALIZAR"][$i-1]["DATOS"]["CODIGO"];
        }
    return 0;
    }

// Ultimo envio del invoice por correo que salio bien ("" si nunca).
function ultimo_envio_invoice_dsft($codigo_factura_cliente)
    {
    global $link;
    $sql = "SELECT
        UNIX_TIMESTAMP(MAX(FECHAREGISTRO)) AS MOMENTO
        FROM envio_correo
        WHERE TIPO = 'INVOICE'
          AND CODIGOFACTURACLIENTE = ".(int)$codigo_factura_cliente."
          AND RESULTADO = 1
          AND ESTADO = 1";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("ultimo_envio_invoice_dsft: ".mysqli_error($link));
        return "";
        }
    $fila = mysqli_fetch_assoc($resultado);
    return ((int)$fila["MOMENTO"] > 0) ? date("Y-m-d H:i", (int)$fila["MOMENTO"]) : "";
    }

// ----- Correo del packing al transmitir (#084) -----

// Ultimo envio que salio bien de cada packing con los destinatarios del #084
// (cliente, marcacion y truck en un solo correo: CAMPOC1 = TODOS), en una
// consulta: codigo de packing => "AAAA-MM-DD HH:MM". Los envios del #082 (uno
// a la marcacion y otro al truck) no cuentan: no llevaban al cliente.
function envios_packing_completos_dsft($codigos_packing)
    {
    global $link;
    $enviados = array();
    $lista    = array();
    $total    = count($codigos_packing);
    for($i=1; $i<=$total; $i++)
        {
        if((int)$codigos_packing[$i-1] > 0)
            $lista[] = (int)$codigos_packing[$i-1];
        }
    if(count($lista) == 0)
        return $enviados;
    $sql = "SELECT
        CODIGOPACKING AS CODIGO,
        UNIX_TIMESTAMP(MAX(FECHAREGISTRO)) AS MOMENTO
        FROM envio_correo
        WHERE TIPO = 'PACKING'
          AND CAMPOC1 = 'TODOS'
          AND RESULTADO = 1
          AND ESTADO = 1
          AND CODIGOPACKING IN (".implode(",", $lista).")
        GROUP BY CODIGOPACKING";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("envios_packing_completos_dsft: ".mysqli_error($link));
        return $enviados;
        }
    $filas = mysqli_num_rows($resultado);
    for($i=1; $i<=$filas; $i++)
        {
        $fila = mysqli_fetch_assoc($resultado);
        if((int)$fila["MOMENTO"] > 0)
            $enviados[(int)$fila["CODIGO"]] = date("Y-m-d H:i", (int)$fila["MOMENTO"]);
        }
    return $enviados;
    }

// Guias del consolidado para el correo del packing al transmitir: las que
// tienen cajas, con su ultimo packing (0 si no hay o si el ultimo no tiene
// PDF: hay que generarlo) y si ya se envio bien con los destinatarios de
// ahora. Devuelve array("ERROR", "GUIAS" => [{CODIGOGUIA, NUMERO, CAJAS,
// PACKING, ENVIADO ("" o la fecha)}], "TOTALGUIAS" (con o sin cajas)).
function guias_correo_packing_dsft($codigo_consolidado)
    {
    $codigo_consolidado = (int)$codigo_consolidado;
    $datos = datos_packing_guias_dsft($codigo_consolidado);
    if(!is_array($datos))
        return array("ERROR" => "No se pudieron leer las guías del consolidado", "GUIAS" => array(), "TOTALGUIAS" => 0);
    $packings    = ultimos_packings_consolidado_dsft($codigo_consolidado);
    $guias       = array();
    $codigos     = array();
    $total_guias = count($datos["GUIAS"]);
    for($i=1; $i<=$total_guias; $i++)
        {
        $guia = $datos["GUIAS"][$i];
        if((int)$guia["CAJAS"] <= 0)
            continue;
        $codigo_guia    = (int)$guia["CODIGO"];
        $packing        = isset($packings[$codigo_guia]) ? $packings[$codigo_guia] : null;
        $codigo_packing = ($packing !== null && (int)$packing["PDF"] == 1) ? (int)$packing["CODIGO"] : 0;
        $guias[] = array(
            "CODIGOGUIA" => $codigo_guia,
            "NUMERO"     => (string)$guia["NUMEROGUIA"],
            "CAJAS"      => (int)$guia["CAJAS"],
            "PACKING"    => $codigo_packing,
            "ENVIADO"    => ""
            );
        $codigos[] = $codigo_packing;
        }
    $enviados = envios_packing_completos_dsft($codigos);
    for($i=1; $i<=count($guias); $i++)
        {
        if(isset($enviados[$guias[$i-1]["PACKING"]]))
            $guias[$i-1]["ENVIADO"] = $enviados[$guias[$i-1]["PACKING"]];
        }
    return array("ERROR" => "", "GUIAS" => $guias, "TOTALGUIAS" => $total_guias);
    }

// Envia el packing de cada guia con cajas del consolidado: un correo por guia,
// con su PDF, a los destinatarios del packing (datos_correo_packing_dsft). Si
// la guia no tiene packing (o el ultimo no tiene PDF), lo genera con
// generar_packing_guia_dsft, la funcion del bus de PACKING POR GUIA. Devuelve
// [{ETIQUETA ("Packing AWB <numero>"), OK, MENSAJE}].
function enviar_packings_consolidado_dsft($codigo_consolidado, $codigo_usuario)
    {
    $resultados = array();
    $guias = guias_correo_packing_dsft($codigo_consolidado);
    if($guias["ERROR"] != "")
        return array(array("ETIQUETA" => "Packing", "OK" => 0, "MENSAJE" => $guias["ERROR"]));
    $total = count($guias["GUIAS"]);
    for($i=1; $i<=$total; $i++)
        {
        $guia           = $guias["GUIAS"][$i-1];
        $etiqueta       = "Packing AWB ".$guia["NUMERO"];
        $codigo_packing = $guia["PACKING"];
        if($codigo_packing <= 0)
            {
            $generado = json_decode(generar_packing_guia_dsft($codigo_consolidado, $guia["CODIGOGUIA"], $codigo_usuario), true);
            if(!is_array($generado) || !isset($generado["OK"]))
                {
                $resultados[] = array("ETIQUETA" => $etiqueta, "OK" => 0,
                    "MENSAJE" => (is_array($generado) && isset($generado["ERROR"])) ? "no se pudo generar el packing: ".$generado["ERROR"] : "no se pudo generar el packing");
                continue;
                }
            if((int)$generado["PDF"] != 1)
                {
                $resultados[] = array("ETIQUETA" => $etiqueta, "OK" => 0, "MENSAJE" => "se generó el packing, pero no su PDF: no se envió");
                continue;
                }
            $codigo_packing = (int)$generado["CODIGO"];
            }
        $envio = json_decode(enviar_packing_correo_dsft($codigo_packing, $codigo_usuario), true);
        if(!is_array($envio))
            $resultados[] = array("ETIQUETA" => $etiqueta, "OK" => 0, "MENSAJE" => "no se pudo enviar el correo");
        else if(isset($envio["ERROR"]))
            $resultados[] = array("ETIQUETA" => $etiqueta, "OK" => 0, "MENSAJE" => $envio["ERROR"]);
        else
            {
            $primero = (isset($envio["RESULTADOS"]) && count($envio["RESULTADOS"]) > 0) ? $envio["RESULTADOS"][0] : null;
            if($primero === null)
                $resultados[] = array("ETIQUETA" => $etiqueta, "OK" => 0, "MENSAJE" => "no se pudo enviar el correo");
            else
                $resultados[] = array("ETIQUETA" => $etiqueta, "OK" => (int)$primero["OK"], "MENSAJE" => $primero["MENSAJE"]);
            }
        }
    return $resultados;
    }

// AJAX: el dialogo de transmitir de un consolidado, en JSON:
// {ESTADO: {ESTADO, COLOR, TITULO, BLOQUEOS, PUEDE...}, CONSOLIDADO: {...},
//  INVOICE: {CODIGO, NUMERO, CLIENTE, MONTO...} o null, FACTURAS: [{CODIGO,
//  NUMERO, FINCA, SINFINCA, MONTO, TOTALCABECERA, SUBTOTAL, CAJAS, SUMA,
//  CUADRA, DIFERENCIA, AVISOS}], ACTUALIZAR: [{TIPO, MOVIMIENTO, DOCUMENTO,
//  CUENTA, ANTES, AHORA, CAMBIOS}], NOCUADRAN: [...], TRANSMITIDOS: [...],
//  CORREO: {MODOPRUEBA, CORREOPRUEBA, INVOICE: {MOSTRAR, MARCADA, YAENVIADO},
//  PACKING: {MOSTRAR, APAGADA, MOTIVO, MARCADA, YAENVIADO, GUIAS: [{NUMERO,
//  ENVIADO, GENERAR}]}}} o {ERROR}.
function preparar_transmision_balance_dsft($codigo_consolidado)
    {
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    $datos = datos_balance_consolidado_dsft($codigo_consolidado);
    if($datos["ERROR"] != "")
        return json_encode(array("ERROR" => $datos["ERROR"]));
    $configuracion  = configuracion_correo_dsft();
    $puede          = $datos["ESTADO"]["PUEDE"];
    $codigo_invoice = invoice_de_la_transmision_dsft($datos);

    // El invoice, solo si se transmite o se actualiza ahora.
    $correo_invoice = array("MOSTRAR" => 0, "MARCADA" => 0, "YAENVIADO" => "");
    if($puede && $codigo_invoice > 0)
        {
        $ya_enviado     = ultimo_envio_invoice_dsft($codigo_invoice);
        $correo_invoice = array("MOSTRAR" => 1, "MARCADA" => ($ya_enviado == "") ? 1 : 0, "YAENVIADO" => $ya_enviado);
        }

    // El packing de cada guia: apagado sin guias (o sin cajas); marcado si
    // alguno no se envio bien; si ya se enviaron todos, desmarcado con la
    // fecha del ultimo envio.
    $correo_packing = array("MOSTRAR" => 0, "APAGADA" => 0, "MOTIVO" => "", "MARCADA" => 0, "YAENVIADO" => "", "GUIAS" => array());
    if($puede)
        {
        $correo_packing["MOSTRAR"] = 1;
        $guias = guias_correo_packing_dsft($codigo_consolidado);
        if($guias["ERROR"] != "")
            {
            $correo_packing["APAGADA"] = 1;
            $correo_packing["MOTIVO"]  = $guias["ERROR"];
            }
        else if(count($guias["GUIAS"]) == 0)
            {
            $correo_packing["APAGADA"] = 1;
            $correo_packing["MOTIVO"]  = ($guias["TOTALGUIAS"] == 0) ? "Sin guías" : "Sin guías con cajas";
            }
        else
            {
            $sin_enviar = 0;
            $ultimo     = "";
            for($i=1; $i<=count($guias["GUIAS"]); $i++)
                {
                $guia = $guias["GUIAS"][$i-1];
                if($guia["ENVIADO"] == "")
                    $sin_enviar++;
                else if($guia["ENVIADO"] > $ultimo)
                    $ultimo = $guia["ENVIADO"];
                $correo_packing["GUIAS"][] = array(
                    "NUMERO"  => $guia["NUMERO"],
                    "ENVIADO" => $guia["ENVIADO"],
                    "GENERAR" => ($guia["PACKING"] > 0) ? 0 : 1
                    );
                }
            $correo_packing["MARCADA"]   = ($sin_enviar > 0) ? 1 : 0;
            $correo_packing["YAENVIADO"] = ($sin_enviar == 0) ? $ultimo : "";
            }
        }
    $datos["CORREO"] = array(
        "MODOPRUEBA"   => $configuracion["MODOPRUEBA"] ? 1 : 0,
        "CORREOPRUEBA" => $configuracion["CORREOPRUEBA"],
        "INVOICE"      => $correo_invoice,
        "PACKING"      => $correo_packing
        );
    unset($datos["ERROR"]);
    return json_encode($datos);
    }

// Un movimiento nuevo (vigente) en movimiento_balance. true o false. $datos
// lleva CARGO y, opcional, ABONO (#085: pagos, creditos y ajustes a mano; sin
// la clave va 0). Sin consolidado, marcacion o documento, esas columnas quedan
// en NULL. CAMPOD1 y CAMPOD2 (opcionales; #086: la base y el porcentaje de una
// comision) quedan en NULL si no vienen.
function insertar_movimiento_balance_dsft($datos, $codigo_usuario)
    {
    $sql = "INSERT INTO movimiento_balance
        (ESTADO, TIPOCUENTA, CODIGOCUENTA, TIPOMOVIMIENTO, FECHA, CARGO, ABONO,
         CODIGOCONSOLIDADO, CODIGOMARCACION, CODIGOFACTURACLIENTE, CODIGOFACTURAFINCA,
         DOCUMENTO, DESCRIPCION, MONTOCABECERA, OBSERVACIONES, CAMPOD1, CAMPOD2, CODIGOUSUARIOREGISTRA, FECHAREGISTRO)
        VALUES
        (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
    $valores = array(
        $datos["TIPOCUENTA"], (int)$datos["CODIGOCUENTA"], $datos["TIPOMOVIMIENTO"],
        ($datos["FECHA"] == "") ? null : $datos["FECHA"],
        number_format((float)$datos["CARGO"], 2, ".", ""),
        number_format(isset($datos["ABONO"]) ? (float)$datos["ABONO"] : 0, 2, ".", ""),
        ((int)$datos["CODIGOCONSOLIDADO"] > 0) ? (int)$datos["CODIGOCONSOLIDADO"] : null,
        ((int)$datos["CODIGOMARCACION"] > 0) ? (int)$datos["CODIGOMARCACION"] : null,
        ((int)$datos["CODIGOFACTURACLIENTE"] > 0) ? (int)$datos["CODIGOFACTURACLIENTE"] : null,
        ((int)$datos["CODIGOFACTURAFINCA"] > 0) ? (int)$datos["CODIGOFACTURAFINCA"] : null,
        ($datos["DOCUMENTO"] == "") ? null : mb_substr_dsft($datos["DOCUMENTO"], 64),
        mb_substr_dsft($datos["DESCRIPCION"], 255),
        ($datos["MONTOCABECERA"] === null) ? null : number_format((float)$datos["MONTOCABECERA"], 2, ".", ""),
        (isset($datos["OBSERVACIONES"]) && $datos["OBSERVACIONES"] !== null) ? (string)$datos["OBSERVACIONES"] : null,
        (isset($datos["CAMPOD1"]) && $datos["CAMPOD1"] !== null) ? number_format((float)$datos["CAMPOD1"], 2, ".", "") : null,
        (isset($datos["CAMPOD2"]) && $datos["CAMPOD2"] !== null) ? number_format((float)$datos["CAMPOD2"], 2, ".", "") : null,
        (int)$codigo_usuario
        );
    $consulta = ejecutar_preparada_dsft($sql, "sissssiiiissssssi", $valores, "insertar_movimiento_balance_dsft");
    if(!$consulta)
        return false;
    mysqli_stmt_close($consulta);
    return true;
    }

// El movimiento de un invoice ($invoice: los DATOS de
// datos_balance_consolidado_dsft) para insertar_movimiento_balance_dsft.
function movimiento_invoice_balance_dsft($consolidado, $invoice)
    {
    return array(
        "TIPOCUENTA" => "CLIENTE", "CODIGOCUENTA" => $consolidado["CODIGOCLIENTE"], "TIPOMOVIMIENTO" => "INVOICE",
        "FECHA" => $invoice["FECHA"], "CARGO" => $invoice["MONTO"], "CODIGOCONSOLIDADO" => $consolidado["CODIGO"],
        "CODIGOMARCACION" => $invoice["CODIGOMARCACION"], "CODIGOFACTURACLIENTE" => $invoice["CODIGO"], "CODIGOFACTURAFINCA" => 0,
        "DOCUMENTO" => $invoice["NUMERO"],
        "DESCRIPCION" => "Invoice ".(($invoice["NUMERO"] != "") ? $invoice["NUMERO"] : $invoice["CODIGO"])." - ".$invoice["MARCACION"]." (consolidado ".$consolidado["CODIGO"].")",
        "MONTOCABECERA" => null, "OBSERVACIONES" => null
        );
    }

// #086: el movimiento de la comision del comisionista. $invoice: los DATOS del
// invoice (fecha, numero, marcacion y codigo, como su movimiento); $comision:
// CODIGOCOMISIONISTA, PORCENTAJE, BASE y MONTO. La base va en CAMPOD1 y el
// porcentaje en CAMPOD2.
function movimiento_comision_balance_dsft($consolidado, $invoice, $comision)
    {
    return array(
        "TIPOCUENTA" => "COMISIONISTA", "CODIGOCUENTA" => $comision["CODIGOCOMISIONISTA"], "TIPOMOVIMIENTO" => "COMISION",
        "FECHA" => $invoice["FECHA"], "CARGO" => $comision["MONTO"], "CODIGOCONSOLIDADO" => $consolidado["CODIGO"],
        "CODIGOMARCACION" => $invoice["CODIGOMARCACION"], "CODIGOFACTURACLIENTE" => $invoice["CODIGO"], "CODIGOFACTURAFINCA" => 0,
        "DOCUMENTO" => $invoice["NUMERO"],
        "DESCRIPCION" => "Comisión ".texto_cuenta_comision_dsft($comision["PORCENTAJE"], $comision["BASE"]),
        "MONTOCABECERA" => null, "OBSERVACIONES" => null,
        "CAMPOD1" => $comision["BASE"], "CAMPOD2" => $comision["PORCENTAJE"]
        );
    }

// El movimiento de una factura de finca (por el TOTAL de su cabecera).
function movimiento_factura_balance_dsft($consolidado, $factura)
    {
    return array(
        "TIPOCUENTA" => "FINCA", "CODIGOCUENTA" => $factura["CODIGOFINCA"], "TIPOMOVIMIENTO" => "FACTURAFINCA",
        "FECHA" => $factura["FECHA"], "CARGO" => $factura["MONTO"], "CODIGOCONSOLIDADO" => $consolidado["CODIGO"],
        "CODIGOMARCACION" => $consolidado["CODIGOMARCACION"], "CODIGOFACTURACLIENTE" => 0, "CODIGOFACTURAFINCA" => $factura["CODIGO"],
        "DOCUMENTO" => $factura["NUMERO"],
        "DESCRIPCION" => "Factura ".$factura["NUMERO"]." - ".$factura["FINCA"]." (consolidado ".$consolidado["CODIGO"].")",
        "MONTOCABECERA" => $factura["TOTALCABECERA"], "OBSERVACIONES" => null
        );
    }

// Saca del balance un movimiento vigente: ESTADO -1 con el usuario, la fecha
// y el motivo (la fila no se borra). Devuelve cuantas filas cambio (1, o 0 si
// ya no estaba vigente) o false si fallo.
function dar_de_baja_movimiento_balance_dsft($codigo_movimiento, $motivo, $codigo_usuario)
    {
    $sql = "UPDATE movimiento_balance SET
        ESTADO                = -1,
        CODIGOUSUARIODEVUELVE = ?,
        FECHADEVOLUCION       = NOW(),
        MOTIVODEVOLUCION      = ?,
        CODIGOUSUARIOMODIFICA = ?,
        FECHAMODIFICACION     = NOW()
        WHERE CODIGO = ?
          AND ESTADO = 1";
    $consulta = ejecutar_preparada_dsft($sql, "isii", array((int)$codigo_usuario, $motivo, (int)$codigo_usuario, (int)$codigo_movimiento), "dar_de_baja_movimiento_balance_dsft");
    if(!$consulta)
        return false;
    $filas = mysqli_stmt_affected_rows($consulta);
    mysqli_stmt_close($consulta);
    return (int)$filas;
    }

// "el invoice y 2 facturas", "el invoice, 2 facturas y la comision" (lo que
// haya) o "".
function texto_documentos_balance_dsft($invoice, $facturas, $comision = false)
    {
    $partes = array();
    if($invoice)
        $partes[] = "el invoice";
    if($facturas > 0)
        $partes[] = texto_facturas_dsft($facturas);
    if($comision)
        $partes[] = "la comisión";
    return lista_texto_dsft($partes);
    }

// AJAX: transmite al balance lo que falta del consolidado y actualiza lo
// transmitido que tiene cambios. Todo en una transaccion con la fila del
// consolidado bloqueada (FOR UPDATE): vuelve a validar (las mismas reglas
// para lo nuevo y para lo que se actualiza), da de baja los movimientos con
// cambios ("Actualizado por correccion") e inserta los nuevos (tambien la
// comision del comisionista, #086), y confirma. Dos
// transmisiones a la vez se esperan una a la otra: la segunda ya no encuentra
// nada. Los correos (el invoice, si se pidio y se transmitio o actualizo
// ahora; el packing de cada guia, si se pidio) salen despues del COMMIT: si
// uno falla, lo transmitido queda y se avisa cual.
// JSON {OK, MENSAJE, CORREOS: [{ETIQUETA, OK, MENSAJE}], BALANCE: {COLOR,
// TITULO}} o {ERROR}.
function transmitir_balance_consolidado_dsft($codigo_consolidado, $codigo_usuario, $enviar_invoice, $enviar_packing)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_usuario     = (int)$codigo_usuario;
    if($codigo_consolidado <= 0)
        return json_encode(array("ERROR" => "Consolidado inválido"));
    if(!mysqli_begin_transaction($link))
        return json_encode(array("ERROR" => "No se pudo transmitir al balance"));
    $resultado = mysqli_query($link, "SELECT CODIGO AS CODIGO FROM consolidado WHERE CODIGO = ".$codigo_consolidado." AND ESTADO >= 0 FOR UPDATE");
    if(!$resultado)
        {
        error_log("transmitir_balance_consolidado_dsft (bloqueo): ".mysqli_error($link));
        mysqli_rollback($link);
        return json_encode(array("ERROR" => "No se pudo transmitir al balance"));
        }
    if(mysqli_num_rows($resultado) == 0)
        {
        mysqli_rollback($link);
        return json_encode(array("ERROR" => "El consolidado no existe o fue eliminado"));
        }
    $datos = datos_balance_consolidado_dsft($codigo_consolidado);
    if($datos["ERROR"] != "")
        {
        mysqli_rollback($link);
        return json_encode(array("ERROR" => $datos["ERROR"]));
        }
    $estado = $datos["ESTADO"];
    if(count($estado["BLOQUEOS"]) > 0)
        {
        mysqli_rollback($link);
        return json_encode(array("ERROR" => "No se puede transmitir al balance: ".implode("; ", $estado["BLOQUEOS"])));
        }
    if(!$estado["PUEDE"])
        {
        mysqli_rollback($link);
        return json_encode(array("ERROR" => "No hay nada nuevo para transmitir ni para actualizar: ya estaba todo en el balance"));
        }

    $consolidado    = $datos["CONSOLIDADO"];
    $codigo_invoice = invoice_de_la_transmision_dsft($datos);

    // 1) Lo que se actualiza: el movimiento vigente pasa a -1 y entra el nuevo.
    $invoice_actualizado  = false;
    $comision_actualizada = false;
    $facturas_actualizadas = 0;
    $total_actualizar = count($datos["ACTUALIZAR"]);
    for($i=1; $i<=$total_actualizar; $i++)
        {
        $documento = $datos["ACTUALIZAR"][$i-1];
        $baja = dar_de_baja_movimiento_balance_dsft($documento["MOVIMIENTO"], "Actualizado por corrección", $codigo_usuario);
        if($baja !== 1)
            {
            mysqli_rollback($link);
            return json_encode(array("ERROR" => ($baja === 0) ? "El balance cambió mientras tanto: actualice el diálogo" : "No se pudo actualizar el balance"));
            }
        if($documento["TIPO"] == "INVOICE")
            {
            $movimiento = movimiento_invoice_balance_dsft($consolidado, $documento["DATOS"]);
            $invoice_actualizado = true;
            }
        else if($documento["TIPO"] == "COMISION")
            {
            // El mismo comisionista y el mismo porcentaje, con la base de hoy.
            $movimiento = movimiento_comision_balance_dsft($consolidado, $documento["DATOS"]["INVOICE"], $documento["DATOS"]["COMISION"]);
            $comision_actualizada = true;
            }
        else
            {
            $movimiento = movimiento_factura_balance_dsft($consolidado, $documento["DATOS"]);
            $facturas_actualizadas++;
            }
        $movimiento["OBSERVACIONES"] = "Reemplaza al movimiento ".$documento["MOVIMIENTO"]." (actualizado por corrección)";
        if(!insertar_movimiento_balance_dsft($movimiento, $codigo_usuario))
            {
            mysqli_rollback($link);
            return json_encode(array("ERROR" => "No se pudo actualizar el balance"));
            }
        }

    // 2) Lo nuevo: el invoice y las facturas sin transmitir.
    $invoice = $datos["INVOICE"];
    if($invoice !== null && !insertar_movimiento_balance_dsft(movimiento_invoice_balance_dsft($consolidado, $invoice), $codigo_usuario))
        {
        mysqli_rollback($link);
        return json_encode(array("ERROR" => "No se pudo transmitir al balance"));
        }
    $total_facturas = count($datos["FACTURAS"]);
    for($i=1; $i<=$total_facturas; $i++)
        {
        if(!insertar_movimiento_balance_dsft(movimiento_factura_balance_dsft($consolidado, $datos["FACTURAS"][$i-1]), $codigo_usuario))
            {
            mysqli_rollback($link);
            return json_encode(array("ERROR" => "No se pudo transmitir al balance"));
            }
        }
    // #086: la comision del comisionista de la marcacion, con el invoice (o
    // sola, si el invoice ya estaba en el balance y le faltaba).
    $comision = $datos["COMISION"];
    if($comision !== null && !insertar_movimiento_balance_dsft(movimiento_comision_balance_dsft($consolidado, $comision["INVOICE"], $comision), $codigo_usuario))
        {
        mysqli_rollback($link);
        return json_encode(array("ERROR" => "No se pudo transmitir al balance"));
        }
    if(!mysqli_commit($link))
        {
        error_log("transmitir_balance_consolidado_dsft (commit): ".mysqli_error($link));
        mysqli_rollback($link);
        return json_encode(array("ERROR" => "No se pudo transmitir al balance"));
        }

    $nuevos       = texto_documentos_balance_dsft($invoice !== null, $total_facturas, $comision !== null);
    $actualizados = texto_documentos_balance_dsft($invoice_actualizado, $facturas_actualizadas, $comision_actualizada);
    if($nuevos != "" && $actualizados != "")
        $mensaje = "Transmitido al balance: ".$nuevos."; actualizado: ".$actualizados;
    else if($nuevos != "")
        $mensaje = "Transmitido al balance: ".$nuevos;
    else
        $mensaje = "Actualizado en el balance: ".$actualizados;
    $respuesta = array("OK" => 1, "MENSAJE" => $mensaje, "CORREOS" => array());

    // Los correos, despues del COMMIT: si fallan, lo transmitido queda.
    if((int)$enviar_invoice == 1 && $codigo_invoice > 0)
        {
        $correo = json_decode(enviar_invoice_correo_dsft($codigo_invoice, $codigo_usuario), true);
        if(is_array($correo) && isset($correo["OK"]))
            $respuesta["CORREOS"][] = array("ETIQUETA" => "invoice", "OK" => 1, "MENSAJE" => preg_replace('/^Invoice /', '', (string)$correo["MENSAJE"]));
        else
            $respuesta["CORREOS"][] = array("ETIQUETA" => "invoice", "OK" => 0,
                "MENSAJE" => (is_array($correo) && isset($correo["ERROR"])) ? $correo["ERROR"] : "No se pudo enviar el correo");
        }
    if((int)$enviar_packing == 1)
        $respuesta["CORREOS"] = array_merge($respuesta["CORREOS"], enviar_packings_consolidado_dsft($codigo_consolidado, $codigo_usuario));

    $resumen = resumen_balance_consolidados_dsft(array($codigo_consolidado));
    $nuevo   = estado_balance_consolidado_dsft(is_array($resumen) ? $resumen[$codigo_consolidado] : false);
    $respuesta["BALANCE"] = array("COLOR" => $nuevo["COLOR"], "TITULO" => $nuevo["TITULO"]);
    return json_encode($respuesta);
    }

// Pasa a ESTADO -1 (con el usuario, la fecha y el motivo) los movimientos
// vigentes de un consolidado que cumplen $condicion (SQL con sus ? y $tipos /
// $valores). Devuelve cuantos o false.
function devolver_movimientos_balance_dsft($codigo_consolidado, $condicion, $tipos, $valores, $motivo, $codigo_usuario)
    {
    $sql = "UPDATE movimiento_balance SET
        ESTADO                = -1,
        CODIGOUSUARIODEVUELVE = ?,
        FECHADEVOLUCION       = NOW(),
        MOTIVODEVOLUCION      = ?,
        CODIGOUSUARIOMODIFICA = ?,
        FECHAMODIFICACION     = NOW()
        WHERE ESTADO = 1
          AND CODIGOCONSOLIDADO = ?
          AND ".$condicion;
    $consulta = ejecutar_preparada_dsft($sql, "isii".$tipos, array_merge(array((int)$codigo_usuario, ($motivo == "") ? null : $motivo, (int)$codigo_usuario, (int)$codigo_consolidado), $valores), "devolver_movimientos_balance_dsft");
    if(!$consulta)
        return false;
    $filas = mysqli_stmt_affected_rows($consulta);
    mysqli_stmt_close($consulta);
    return (int)$filas;
    }

// Devuelve del balance un movimiento vigente ($codigo_movimiento > 0) o todos
// los del consolidado ($codigo_movimiento = 0): ESTADO -1 con el usuario, la
// fecha y el motivo (opcional). La fila no se borra. Con la fila del
// consolidado bloqueada, como la transmision. #086: al devolver un invoice se
// devuelve tambien su comision, en la misma transaccion; la comision tambien
// se puede devolver sola. JSON {OK, MENSAJE, BALANCE} o {ERROR}.
function devolver_balance_dsft($codigo_consolidado, $codigo_movimiento, $motivo, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_consolidado = (int)$codigo_consolidado;
    $codigo_movimiento  = (int)$codigo_movimiento;
    $codigo_usuario     = (int)$codigo_usuario;
    $motivo             = trim((string)$motivo);
    if($codigo_consolidado <= 0)
        return json_encode(array("ERROR" => "Consolidado inválido"));
    if(largo_texto_dsft($motivo) > 255)
        return json_encode(array("ERROR" => "El motivo puede tener hasta 255 caracteres"));
    if(!mysqli_begin_transaction($link))
        return json_encode(array("ERROR" => "No se pudo devolver del balance"));
    $resultado = mysqli_query($link, "SELECT CODIGO AS CODIGO FROM consolidado WHERE CODIGO = ".$codigo_consolidado." FOR UPDATE");
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        {
        if(!$resultado)
            error_log("devolver_balance_dsft (bloqueo): ".mysqli_error($link));
        mysqli_rollback($link);
        return json_encode(array("ERROR" => $resultado ? "El consolidado no existe" : "No se pudo devolver del balance"));
        }

    // Primero las comisiones (la del invoice que se devuelve, o todas) y
    // despues los documentos: se cuentan aparte para el mensaje.
    $comisiones = 0;
    $documentos = 0;
    if($codigo_movimiento > 0)
        {
        $consulta = ejecutar_preparada_dsft("SELECT TIPOMOVIMIENTO AS TIPOMOVIMIENTO, COALESCE(CODIGOFACTURACLIENTE, 0) AS CODIGOFACTURACLIENTE FROM movimiento_balance WHERE CODIGO = ? AND CODIGOCONSOLIDADO = ? AND ESTADO = 1",
            "ii", array($codigo_movimiento, $codigo_consolidado), "devolver_balance_dsft (movimiento)");
        if(!$consulta)
            {
            mysqli_rollback($link);
            return json_encode(array("ERROR" => "No se pudo devolver del balance"));
            }
        $filas = filas_preparada_dsft($consulta);
        mysqli_stmt_close($consulta);
        if(count($filas) == 0)
            {
            mysqli_rollback($link);
            return json_encode(array("ERROR" => "Ya no estaba en el balance: actualice el diálogo"));
            }
        $tipo = (string)$filas[0]["TIPOMOVIMIENTO"];
        if($tipo == "INVOICE" && (int)$filas[0]["CODIGOFACTURACLIENTE"] > 0)
            $comisiones = devolver_movimientos_balance_dsft($codigo_consolidado, "TIPOMOVIMIENTO = 'COMISION' AND CODIGOFACTURACLIENTE = ?", "i", array((int)$filas[0]["CODIGOFACTURACLIENTE"]), $motivo, $codigo_usuario);
        $devueltos = ($comisiones === false) ? false : devolver_movimientos_balance_dsft($codigo_consolidado, "CODIGO = ?", "i", array($codigo_movimiento), $motivo, $codigo_usuario);
        if($devueltos !== false)
            {
            if($tipo == "COMISION")
                $comisiones = $devueltos;
            else
                $documentos = $devueltos;
            }
        }
    else
        {
        $comisiones = devolver_movimientos_balance_dsft($codigo_consolidado, "TIPOMOVIMIENTO = 'COMISION'", "", array(), $motivo, $codigo_usuario);
        $devueltos  = ($comisiones === false) ? false : devolver_movimientos_balance_dsft($codigo_consolidado, "TIPOMOVIMIENTO <> 'COMISION'", "", array(), $motivo, $codigo_usuario);
        if($devueltos !== false)
            $documentos = $devueltos;
        }
    if($comisiones === false || $devueltos === false)
        {
        mysqli_rollback($link);
        return json_encode(array("ERROR" => "No se pudo devolver del balance"));
        }
    if($documentos + $comisiones <= 0)
        {
        mysqli_rollback($link);
        return json_encode(array("ERROR" => "Ya no estaba en el balance: actualice el diálogo"));
        }
    if(!mysqli_commit($link))
        {
        mysqli_rollback($link);
        return json_encode(array("ERROR" => "No se pudo devolver del balance"));
        }
    if($documentos == 0)
        $mensaje = ($comisiones == 1) ? "Comisión devuelta del balance" : $comisiones." comisiones devueltas del balance";
    else
        {
        $mensaje = ($documentos == 1) ? "1 documento devuelto del balance" : $documentos." documentos devueltos del balance";
        if($comisiones == 1)
            $mensaje .= ", con su comisión";
        else if($comisiones > 1)
            $mensaje .= ", con ".$comisiones." comisiones";
        }
    $resumen = resumen_balance_consolidados_dsft(array($codigo_consolidado));
    $nuevo   = estado_balance_consolidado_dsft(is_array($resumen) ? $resumen[$codigo_consolidado] : false);
    return json_encode(array(
        "OK"      => 1,
        "MENSAJE" => $mensaje,
        "BALANCE" => array("COLOR" => $nuevo["COLOR"], "TITULO" => $nuevo["TITULO"])
        ));
    }


// ============================================================================
// BALANCES, ETAPA 2 (#085): consola_balances_dsft.php. Estados de cuenta de
// clientes y fincas sobre movimiento_balance. Los cargos (INVOICE y
// FACTURAFINCA) los transmite cada consolidado (#083, #084) y aqui solo se
// ven; los abonos se ingresan a mano: PAGO y CREDITO (en ABONO), y, solo con
// el permiso 56, AJUSTE (con signo: positivo en CARGO, negativo en ABONO) y
// SALDOINICIAL (con signo, uno solo vigente por cuenta). La consola y todos
// sus pedidos al servidor exigen el permiso 55 (permisos_balance_dsft).
// Un movimiento a mano no se edita ni se borra: se anula (ESTADO -1, con
// usuario, fecha y motivo) y se ingresa de nuevo. Saldo de una cuenta = suma
// de CARGO - ABONO de sus movimientos vigentes; negativo = saldo a favor. No
// toca consolidados, facturas, invoices ni el modulo de pagos (tabla pago).
// ============================================================================

// Nombre con el que el sistema se refiere a la empresa en sus textos (#085
// complemento 1): VALOR1 de parametros_generales 5, sin espacios sobrantes.
// Sin la fila, vacio o si no se puede leer: "Divaflor". Lee la base una sola
// vez por pedido. Por ahora lo usa solo la consola de balances; queda para lo
// que venga. Quien lo muestra en HTML lo escapa.
function nombre_empresa_dsft()
    {
    global $link;
    static $nombre = null;
    if($nombre !== null)
        return $nombre;
    mysqli_report(MYSQLI_REPORT_OFF);
    $nombre    = "Divaflor";
    $resultado = mysqli_query($link, "SELECT VALOR1 AS VALOR1 FROM parametros_generales WHERE CODIGO = 5");
    if(!$resultado)
        {
        error_log("nombre_empresa_dsft: ".mysqli_error($link));
        return $nombre;
        }
    if(mysqli_num_rows($resultado) > 0)
        {
        $fila  = mysqli_fetch_assoc($resultado);
        $valor = trim(preg_replace('/\s+/', ' ', utf8_valido_dsft((string)$fila["VALOR1"])));
        if($valor != "")
            $nombre = $valor;
        }
    return $nombre;
    }

// Un monto como texto: "$1,234.50", y con el signo menos tipografico delante
// si es negativo (U+2212 delante del signo de dolar).
function texto_monto_dsft($valor)
    {
    $valor = round((float)$valor, 2);
    return (($valor < 0) ? "−" : "")."$".number_format(abs($valor), 2);
    }

// El saldo de una cuenta con la frase que dice a favor de quien es (#085
// complemento 1): la misma en la pantalla, el Excel y el PDF.
//   CLIENTE: positivo "$X (raya) el cliente debe a EMPRESA"; negativo "(menos)$X
//     (raya) a favor del cliente (pago de mas)".
//   FINCA: positivo "$X (raya) EMPRESA debe a la finca"; negativo "(menos)$X
//     (raya) a favor de EMPRESA (anticipo)".
//   COMISIONISTA (#086): positivo "$X (raya) EMPRESA debe al comisionista";
//     negativo "(menos)$X (raya) a favor de EMPRESA (pago de mas)".
//   En cero: "$0.00 (raya) al dia".
// La raya es U+2014 y el menos U+2212.
function frase_saldo_balance_dsft($tipo_cuenta, $saldo)
    {
    $saldo   = round((float)$saldo, 2);
    $empresa = nombre_empresa_dsft();
    if(abs($saldo) < 0.005)
        return "$0.00 — al día";
    if($tipo_cuenta == "FINCA")
        return texto_monto_dsft($saldo)." — ".(($saldo > 0) ? $empresa." debe a la finca" : "a favor de ".$empresa." (anticipo)");
    if($tipo_cuenta == "COMISIONISTA")
        return texto_monto_dsft($saldo)." — ".(($saldo > 0) ? $empresa." debe al comisionista" : "a favor de ".$empresa." (pagó de más)");
    return texto_monto_dsft($saldo)." — ".(($saldo > 0) ? "el cliente debe a ".$empresa : "a favor del cliente (pagó de más)");
    }

// Tipos de movimiento que se ingresan a mano y su nombre visible.
function tipos_manuales_balance_dsft()
    {
    return array("PAGO" => "Pago", "CREDITO" => "Crédito", "AJUSTE" => "Ajuste", "SALDOINICIAL" => "Saldo inicial");
    }

// Permisos del usuario sobre los balances, con el sistema de permisos de
// siempre (consulta_permisos de funciones.php: tablas permiso y
// usuario_permiso). ENTRA: permiso 55, la consola y todos sus pedidos al
// servidor. AJUSTA: permiso 56, ingresar y anular AJUSTE y SALDO INICIAL.
// PAGACOMISION: permiso 57 (#086), ingresar y anular un PAGO en la cuenta de
// un comisionista. Un permiso se tiene cuando consulta_permisos deja su valor
// en '1'.
function permisos_balance_dsft($codigo_usuario)
    {
    $codigo_usuario = (int)$codigo_usuario;
    $permiso        = array();
    if($codigo_usuario > 0)
        consulta_permisos($codigo_usuario, $permiso);
    return array(
        "ENTRA"  => (isset($permiso[55]) && (string)$permiso[55] == "1"),
        "AJUSTA" => (isset($permiso[56]) && (string)$permiso[56] == "1"),
        "PAGACOMISION" => (isset($permiso[57]) && (string)$permiso[57] == "1")
        );
    }

// El aviso de un pedido sin el permiso 55: el mismo en todas las funciones.
function aviso_sin_permiso_balance_dsft()
    {
    return "No tiene permiso para usar la consola de balances";
    }

// Tipos de cuenta del balance. COMISIONISTA es del #086.
function tipos_cuenta_balance_dsft()
    {
    return array("CLIENTE" => 1, "FINCA" => 1, "COMISIONISTA" => 1);
    }

// Una cuenta del balance: el cliente (cliente.CODIGO), la finca o el
// comisionista (proveedor.codigo_proveedor). Devuelve array("ERROR" ("" si
// existe), "TIPO", "CODIGO", "NOMBRE").
function cuenta_balance_dsft($tipo_cuenta, $codigo_cuenta)
    {
    $tipo_cuenta   = strtoupper(trim((string)$tipo_cuenta));
    $codigo_cuenta = (int)$codigo_cuenta;
    $tipos_cuenta  = tipos_cuenta_balance_dsft();
    if(!isset($tipos_cuenta[$tipo_cuenta]))
        return array("ERROR" => "Tipo de cuenta inválido");
    if($codigo_cuenta <= 0)
        return array("ERROR" => "Cuenta inválida");
    $sql = ($tipo_cuenta == "CLIENTE")
        ? "SELECT NOMBRECLIENTE AS NOMBRE FROM cliente WHERE CODIGO = ?"
        : "SELECT nombre_proveedor AS NOMBRE FROM proveedor WHERE codigo_proveedor = ?";
    $consulta = ejecutar_preparada_dsft($sql, "i", array($codigo_cuenta), "cuenta_balance_dsft");
    if(!$consulta)
        return array("ERROR" => "No se pudo leer la cuenta");
    $filas = filas_preparada_dsft($consulta);
    mysqli_stmt_close($consulta);
    if(count($filas) == 0)
        return array("ERROR" => ($tipo_cuenta == "CLIENTE") ? "El cliente no existe" : (($tipo_cuenta == "FINCA") ? "La finca no existe" : "El comisionista no existe"));
    return array("ERROR" => "", "TIPO" => $tipo_cuenta, "CODIGO" => $codigo_cuenta, "NOMBRE" => utf8_valido_dsft((string)$filas[0]["NOMBRE"]));
    }

// Valida un monto ingresado a mano: un numero con hasta 2 decimales (acepta
// coma decimal). Sin signo (pago, credito) tiene que ser mayor a 0; con signo
// (ajuste, saldo inicial) no puede ser 0. Devuelve array("ERROR" => "" o el
// mensaje, "VALOR" => numero). Los mismos mensajes que la consola.
function monto_balance_valido_dsft($texto, $con_signo)
    {
    $texto = trim((string)$texto);
    if(preg_match('/^-?\d+,\d+$/', $texto))
        $texto = str_replace(",", ".", $texto);
    if(!preg_match('/^-?\d+(\.\d+)?$/', $texto))
        return array("ERROR" => "El monto tiene que ser un número (por ejemplo 1250.50)", "VALOR" => 0);
    if(preg_match('/\.\d{3,}$/', $texto))
        return array("ERROR" => "El monto puede tener hasta 2 decimales", "VALOR" => 0);
    $valor = round((float)$texto, 2);
    if(!$con_signo && $valor <= 0)
        return array("ERROR" => "El monto tiene que ser mayor a 0", "VALOR" => 0);
    if($con_signo && abs($valor) < 0.005)
        return array("ERROR" => "El monto no puede ser 0", "VALOR" => 0);
    if(abs($valor) > 9999999999.99)
        return array("ERROR" => "El monto es demasiado grande", "VALOR" => 0);
    return array("ERROR" => "", "VALOR" => $valor);
    }

// AJAX: resumen de cuentas de una pestana (CLIENTE, FINCA o, #086,
// COMISIONISTA: ahi cada cuenta trae ademas COMISIONES y AJUSTES, y TODAS son
// los proveedores de tipo COMISIONISTA), en JSON. Una fila
// por cuenta con movimientos vigentes, de una sola consulta agrupada (nada por
// fila): CARGOS, PAGOS (abonos de tipo PAGO), CREDITOS (los demas abonos),
// SALDO y la fecha del ultimo movimiento. PORCOBRAR suma los saldos
// positivos (por cobrar a clientes / por pagar a fincas) y AFAVOR los
// negativos, aparte. TODAS: todas las cuentas que se pueden abrir (clientes no
// eliminados / proveedores de tipo finca), para ingresar un saldo inicial o un
// anticipo a una que todavia no tiene movimientos. Exige el permiso 55;
// PUEDEAJUSTAR dice si el usuario tiene el 56.
// FRASE: el saldo con la frase que dice a favor de quien es
// (frase_saldo_balance_dsft); EMPRESA: nombre_empresa_dsft, para los textos.
// {CUENTAS: [{CODIGO, NOMBRE, CARGOS, PAGOS, CREDITOS, SALDO, FRASE,
//  ULTIMAFECHA}], PORCOBRAR, AFAVOR, TODAS: [{CODIGO, NOMBRE}], EMPRESA,
//  PUEDEAJUSTAR} o {ERROR}.
function resumen_cuentas_balance_dsft($tipo_cuenta, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $permisos = permisos_balance_dsft($codigo_usuario);
    if(!$permisos["ENTRA"])
        return json_encode(array("ERROR" => aviso_sin_permiso_balance_dsft()));
    $tipo_cuenta = strtoupper(trim((string)$tipo_cuenta));
    $tipos_cuenta = tipos_cuenta_balance_dsft();
    if(!isset($tipos_cuenta[$tipo_cuenta]))
        return json_encode(array("ERROR" => "Tipo de cuenta inválido"));
    $union = ($tipo_cuenta == "CLIENTE")
        ? "LEFT JOIN cliente n ON n.CODIGO = r.CODIGO"
        : "LEFT JOIN proveedor n ON n.codigo_proveedor = r.CODIGO";
    $sql = "SELECT
        r.CODIGO AS CODIGO,
        ".(($tipo_cuenta == "CLIENTE") ? "n.NOMBRECLIENTE" : "n.nombre_proveedor")." AS NOMBRE,
        r.CARGOS AS CARGOS,
        r.PAGOS AS PAGOS,
        r.CREDITOS AS CREDITOS,
        r.COMISIONES AS COMISIONES,
        r.ULTIMAFECHA AS ULTIMAFECHA
        FROM (SELECT
                  m.CODIGOCUENTA AS CODIGO,
                  SUM(m.CARGO) AS CARGOS,
                  SUM(CASE WHEN m.TIPOMOVIMIENTO = 'PAGO' THEN m.ABONO ELSE 0 END) AS PAGOS,
                  SUM(CASE WHEN m.TIPOMOVIMIENTO = 'PAGO' THEN 0 ELSE m.ABONO END) AS CREDITOS,
                  SUM(CASE WHEN m.TIPOMOVIMIENTO = 'COMISION' THEN m.CARGO ELSE 0 END) AS COMISIONES,
                  MAX(m.FECHA) AS ULTIMAFECHA
              FROM movimiento_balance m
              WHERE m.ESTADO = 1
                AND m.TIPOCUENTA = '".$tipo_cuenta."'
              GROUP BY m.CODIGOCUENTA) r
        ".$union."
        ORDER BY NOMBRE, r.CODIGO";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("resumen_cuentas_balance_dsft: ".mysqli_error($link));
        return json_encode(array("ERROR" => "No se pudo cargar el resumen de cuentas"));
        }
    $cuentas    = array();
    $por_cobrar = 0;
    $a_favor    = 0;
    $filas      = mysqli_num_rows($resultado);
    for($i=1; $i<=$filas; $i++)
        {
        $fila     = mysqli_fetch_assoc($resultado);
        $cargos   = round((float)$fila["CARGOS"], 2);
        $pagos    = round((float)$fila["PAGOS"], 2);
        $creditos = round((float)$fila["CREDITOS"], 2);
        $comisiones = round((float)$fila["COMISIONES"], 2);
        $saldo    = round($cargos - $pagos - $creditos, 2);
        if($saldo > 0)
            $por_cobrar += $saldo;
        else
            $a_favor += -$saldo;
        $cuentas[] = array(
            "CODIGO"      => (int)$fila["CODIGO"],
            "NOMBRE"      => ($fila["NOMBRE"] === null) ? "(cuenta ".(int)$fila["CODIGO"]." sin nombre)" : utf8_valido_dsft((string)$fila["NOMBRE"]),
            "CARGOS"      => $cargos,
            "PAGOS"       => $pagos,
            "CREDITOS"    => $creditos,
            "SALDO"       => $saldo,
            "FRASE"       => frase_saldo_balance_dsft($tipo_cuenta, $saldo),
            "ULTIMAFECHA" => (string)$fila["ULTIMAFECHA"]
            );
        // Comisionistas (#086): COMISIONES y AJUSTES (con signo: los ajustes y
        // el saldo inicial, que no son ni comision ni pago).
        if($tipo_cuenta == "COMISIONISTA")
            {
            $cuentas[count($cuentas) - 1]["COMISIONES"] = $comisiones;
            $cuentas[count($cuentas) - 1]["AJUSTES"]    = round($cargos - $comisiones - $creditos, 2);
            }
        }

    // Todas las cuentas que se pueden abrir (otra consulta, tampoco por fila).
    $sql = ($tipo_cuenta == "CLIENTE")
        ? "SELECT
            CODIGO AS CODIGO,
            NOMBRECLIENTE AS NOMBRE
            FROM cliente
            WHERE ESTADO >= 0
            ORDER BY NOMBRECLIENTE, CODIGO"
        : "SELECT
            codigo_proveedor AS CODIGO,
            nombre_proveedor AS NOMBRE
            FROM proveedor
            WHERE codigo_tipo_proveedor ".(($tipo_cuenta == "FINCA") ? "= 1" : "IN (".sql_tipos_comisionista_dsft().")")."
            ORDER BY nombre_proveedor, codigo_proveedor";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("resumen_cuentas_balance_dsft (todas): ".mysqli_error($link));
        return json_encode(array("ERROR" => "No se pudo cargar la lista de cuentas"));
        }
    $todas = array();
    $filas = mysqli_num_rows($resultado);
    for($i=1; $i<=$filas; $i++)
        {
        $fila    = mysqli_fetch_assoc($resultado);
        $todas[] = array("CODIGO" => (int)$fila["CODIGO"], "NOMBRE" => utf8_valido_dsft((string)$fila["NOMBRE"]));
        }
    return json_encode(array(
        "CUENTAS"      => $cuentas,
        "PORCOBRAR"    => round($por_cobrar, 2),
        "AFAVOR"       => round($a_favor, 2),
        "TODAS"        => $todas,
        "EMPRESA"      => nombre_empresa_dsft(),
        "PUEDEAJUSTAR" => $permisos["AJUSTA"] ? 1 : 0,
        "PUEDEPAGARCOMISION" => $permisos["PAGACOMISION"] ? 1 : 0
        ));
    }

// Fulls y tallos de varias facturas de finca, en una consulta: codigo de
// factura => array("FULLS", "TALLOS"). La cuenta de fulls de la grilla del
// consolidado: una fraccion por caja (NUMEROCAJA mayor a 0), segun el TIPOCAJA
// de su primera linea (_fb_por_tipo_caja_fc: FB 1, HB 0.5, QB 0.25, OB / EB
// 0.125). Una caja con rango ("4-11", #089) vale por todas sus cajas: su
// fraccion por las cajas fisicas (sql_cajas_fisicas_dsft). Tallos: suma de
// TALLOSTOTAL de las lineas vivas.
function fulls_tallos_facturas_dsft($codigos_ff)
    {
    global $link;
    $datos = array();
    $lista = array();
    $total = count($codigos_ff);
    for($i=1; $i<=$total; $i++)
        {
        $codigo = (int)$codigos_ff[$i-1];
        if($codigo > 0 && !isset($datos[$codigo]))
            {
            $datos[$codigo] = array("FULLS" => 0, "TALLOS" => 0);
            $lista[] = $codigo;
            }
        }
    if(count($lista) == 0)
        return $datos;
    $sql = "SELECT
        d.CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
        COALESCE(d.NUMEROCAJA, 0) AS NUMEROCAJA,
        d.TIPOCAJA AS TIPOCAJA,
        COALESCE(d.TALLOSTOTAL, 0) AS TALLOSTOTAL,
        ".sql_cajas_fisicas_dsft("pcf")." AS CAJASFISICAS
        FROM detalle_factura_finca d
        ".sql_union_cajas_fisicas_dsft("d", false, "factura", implode(",", $lista))."
        WHERE d.CODIGOFACTURAFINCA IN (".implode(",", $lista).")
          AND d.ESTADO >= 0
        ORDER BY d.CODIGOFACTURAFINCA, d.NUMEROCAJA, d.INDICELINEA, d.CODIGO";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("fulls_tallos_facturas_dsft: ".mysqli_error($link));
        return $datos;
        }
    $caja_anterior = "";
    $filas = mysqli_num_rows($resultado);
    for($i=1; $i<=$filas; $i++)
        {
        $fila   = mysqli_fetch_assoc($resultado);
        $codigo = (int)$fila["CODIGOFACTURAFINCA"];
        $caja   = $codigo."-".(int)$fila["NUMEROCAJA"];
        $datos[$codigo]["TALLOS"] += (int)$fila["TALLOSTOTAL"];
        if((int)$fila["NUMEROCAJA"] > 0 && $caja != $caja_anterior)
            $datos[$codigo]["FULLS"] += _fb_por_tipo_caja_fc($fila["TIPOCAJA"]) * (int)$fila["CAJASFISICAS"];
        $caja_anterior = $caja;
        }
    return $datos;
    }

// Rango de fechas de un estado de cuenta: las dos fechas validas (aaaa-mm-dd)
// o, si falta alguna, los ultimos 90 dias hasta hoy (hora de PHP: Ecuador).
// Devuelve array("ERROR", "DESDE", "HASTA").
function rango_estado_cuenta_dsft($desde, $hasta)
    {
    $desde = trim((string)$desde);
    $hasta = trim((string)$hasta);
    if($desde == "" && $hasta == "")
        return array("ERROR" => "", "DESDE" => date("Y-m-d", strtotime("-90 days")), "HASTA" => date("Y-m-d"));
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) || fecha_valida_dsft($desde) != $desde
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) || fecha_valida_dsft($hasta) != $hasta)
        return array("ERROR" => "Las fechas del rango tienen que ser aaaa-mm-dd");
    if($desde > $hasta)
        return array("ERROR" => "La fecha DESDE no puede ser posterior a la fecha HASTA");
    return array("ERROR" => "", "DESDE" => $desde, "HASTA" => $hasta);
    }

// El estado de cuenta de una cuenta en un rango de fechas: lo usan la pantalla
// (estado_cuenta_balance_dsft) y el Excel (excel_estado_cuenta_balance_dsft),
// asi coinciden. Movimientos vigentes ordenados por FECHA y CODIGO (los que no
// tienen fecha, primero), con SALDO = saldo anterior + cargo - pago - credito
// fila por fila; con $ver_anulados tambien los anulados (ESTADO -1), que no
// suman. Columnas: el CARGO va en CARGO ($ INV / INVOICE), el ABONO de un
// PAGO en PAGO y cualquier otro ABONO en CREDITO. Devuelve array("ERROR" =>
// texto) o array("ERROR" => "", "CUENTA", "DESDE", "HASTA", "SALDOANTERIOR",
// "FILAS", "TOTALES" (CARGOS, PAGOS, CREDITOS, FULLS, TALLOS), "SALDOFINAL",
// "SALDOACTUAL" (todos los vigentes), "POSTERIORES" (vigentes despues del
// rango), "TIENESALDOINICIAL", "PUEDEAJUSTAR" (permiso 56), "EMPRESA" y las
// frases de cada saldo (FRASEANTERIOR, FRASEFINAL, FRASEACTUAL y FRASESALDO en
// cada fila: frase_saldo_balance_dsft)). Exige el permiso 55.
function datos_estado_cuenta_balance_dsft($tipo_cuenta, $codigo_cuenta, $desde, $hasta, $ver_anulados, $codigo_usuario)
    {
    mysqli_report(MYSQLI_REPORT_OFF);
    $permisos = permisos_balance_dsft($codigo_usuario);
    if(!$permisos["ENTRA"])
        return array("ERROR" => aviso_sin_permiso_balance_dsft());
    $cuenta = cuenta_balance_dsft($tipo_cuenta, $codigo_cuenta);
    if($cuenta["ERROR"] != "")
        return array("ERROR" => $cuenta["ERROR"]);
    $rango = rango_estado_cuenta_dsft($desde, $hasta);
    if($rango["ERROR"] != "")
        return array("ERROR" => $rango["ERROR"]);
    $puede_ajustar = $permisos["AJUSTA"];
    $es_comisionista = ($cuenta["TIPO"] == "COMISIONISTA");

    // Saldo anterior al rango, saldo actual y lo que queda despues del rango.
    $sql = "SELECT
        COALESCE(SUM(CASE WHEN FECHA < ? THEN CARGO - ABONO ELSE 0 END), 0) AS ANTERIOR,
        COALESCE(SUM(CASE WHEN FECHA > ? THEN 1 ELSE 0 END), 0) AS POSTERIORES,
        COALESCE(SUM(CARGO - ABONO), 0) AS ACTUAL,
        COALESCE(SUM(CASE WHEN TIPOMOVIMIENTO = 'SALDOINICIAL' THEN 1 ELSE 0 END), 0) AS SALDOSINICIALES
        FROM movimiento_balance
        WHERE ESTADO = 1
          AND TIPOCUENTA = ?
          AND CODIGOCUENTA = ?";
    $consulta = ejecutar_preparada_dsft($sql, "sssi", array($rango["DESDE"], $rango["HASTA"], $cuenta["TIPO"], $cuenta["CODIGO"]), "datos_estado_cuenta_balance_dsft (saldos)");
    if(!$consulta)
        return array("ERROR" => "No se pudo leer el estado de cuenta");
    $saldos = filas_preparada_dsft($consulta);
    mysqli_stmt_close($consulta);
    $saldo_anterior = round((float)$saldos[0]["ANTERIOR"], 2);

    // Movimientos del rango (y los que no tienen fecha).
    $sql = "SELECT
        m.CODIGO AS CODIGO,
        m.ESTADO AS ESTADO,
        m.TIPOMOVIMIENTO AS TIPOMOVIMIENTO,
        m.FECHA AS FECHA,
        m.CARGO AS CARGO,
        m.ABONO AS ABONO,
        m.DOCUMENTO AS DOCUMENTO,
        m.DESCRIPCION AS DESCRIPCION,
        COALESCE(m.CODIGOCONSOLIDADO, 0) AS CODIGOCONSOLIDADO,
        COALESCE(m.CODIGOFACTURAFINCA, 0) AS CODIGOFACTURAFINCA,
        m.CAMPOD1 AS BASE,
        m.CAMPOD2 AS PORCENTAJE,
        clc.NOMBRECLIENTE AS CLIENTECONSOLIDADO,
        mar.NOMBREMARCACION AS MARCACION,
        UNIX_TIMESTAMP(m.FECHAREGISTRO) AS MOMENTO,
        ur.username_usuario AS USUARIO,
        UNIX_TIMESTAMP(m.FECHADEVOLUCION) AS MOMENTOANULA,
        ud.username_usuario AS USUARIOANULA,
        m.MOTIVODEVOLUCION AS MOTIVO
        FROM movimiento_balance m
        LEFT JOIN marcacion mar ON mar.CODIGO = m.CODIGOMARCACION
        LEFT JOIN consolidado con ON con.CODIGO = m.CODIGOCONSOLIDADO
        LEFT JOIN cliente clc ON clc.CODIGO = con.CODIGOCLIENTE
        LEFT JOIN usuario ur ON ur.codigo_usuario = m.CODIGOUSUARIOREGISTRA
        LEFT JOIN usuario ud ON ud.codigo_usuario = m.CODIGOUSUARIODEVUELVE
        WHERE m.TIPOCUENTA = ?
          AND m.CODIGOCUENTA = ?
          AND (m.FECHA IS NULL OR (m.FECHA >= ? AND m.FECHA <= ?))
          AND m.ESTADO IN (1, ?)
        ORDER BY m.FECHA, m.CODIGO";
    $consulta = ejecutar_preparada_dsft($sql, "sissi", array($cuenta["TIPO"], $cuenta["CODIGO"], $rango["DESDE"], $rango["HASTA"], $ver_anulados ? -1 : 1), "datos_estado_cuenta_balance_dsft (movimientos)");
    if(!$consulta)
        return array("ERROR" => "No se pudo leer el estado de cuenta");
    $movimientos = filas_preparada_dsft($consulta);
    mysqli_stmt_close($consulta);

    // Fulls y tallos de las facturas de finca del rango, en una consulta.
    $facturas = array();
    $total    = count($movimientos);
    for($i=1; $i<=$total; $i++)
        {
        if($movimientos[$i-1]["TIPOMOVIMIENTO"] == "FACTURAFINCA" && (int)$movimientos[$i-1]["CODIGOFACTURAFINCA"] > 0)
            $facturas[] = (int)$movimientos[$i-1]["CODIGOFACTURAFINCA"];
        }
    $empaque = fulls_tallos_facturas_dsft($facturas);

    $manuales = tipos_manuales_balance_dsft();
    $filas    = array();
    $saldo    = $saldo_anterior;
    $totales  = array("CARGOS" => 0, "PAGOS" => 0, "CREDITOS" => 0, "FULLS" => 0, "TALLOS" => 0);
    for($i=1; $i<=$total; $i++)
        {
        $m        = $movimientos[$i-1];
        $tipo     = (string)$m["TIPOMOVIMIENTO"];
        $vigente  = ((int)$m["ESTADO"] == 1);
        $cargo    = round((float)$m["CARGO"], 2);
        $abono    = round((float)$m["ABONO"], 2);
        // En un comisionista no hay columna de credito: todo abono (el pago y
        // un ajuste negativo) va en la del pago.
        $pago     = ($tipo == "PAGO" || $es_comisionista) ? $abono : 0;
        $credito  = ($tipo == "PAGO" || $es_comisionista) ? 0 : $abono;
        $numero   = utf8_valido_dsft(trim((string)$m["DOCUMENTO"]));
        $detalle  = utf8_valido_dsft(trim((string)$m["DESCRIPCION"]));
        $manual   = isset($manuales[$tipo]);
        $fulls    = null;
        $tallos   = null;
        if($tipo == "FACTURAFINCA" && isset($empaque[(int)$m["CODIGOFACTURAFINCA"]]))
            {
            $fulls  = round($empaque[(int)$m["CODIGOFACTURAFINCA"]]["FULLS"], 3);
            $tallos = (int)$empaque[(int)$m["CODIGOFACTURAFINCA"]]["TALLOS"];
            }

        // TRANSACCION (clientes) y DETALLE (fincas: columna DETALLE PAGO).
        if($tipo == "INVOICE")
            {
            $transaccion    = "INV ".(($numero != "") ? $numero : "(sin número)");
            $detalle_visto  = "";
            }
        else if($tipo == "FACTURAFINCA")
            {
            $transaccion    = "Factura ".(($numero != "") ? $numero : "(sin número)");
            $detalle_visto  = "";
            }
        else if($tipo == "COMISION")
            {
            $transaccion    = "Comisión INV ".(($numero != "") ? $numero : "(sin número)");
            $detalle_visto  = "";
            }
        else if($tipo == "PAGO")
            {
            $transaccion    = trim("Pago ".$detalle);
            $detalle_visto  = $detalle;
            }
        else if($tipo == "SALDOINICIAL")
            {
            $transaccion    = "Saldo inicial";
            $detalle_visto  = "Saldo inicial";
            }
        else
            {
            $nombre_tipo    = $manual ? $manuales[$tipo] : $tipo;
            $transaccion    = trim($nombre_tipo." ".$detalle).(($numero != "") ? " (".$numero.")" : "");
            $detalle_visto  = $nombre_tipo.(($detalle != "") ? ": ".$detalle : "");
            }

        if($vigente)
            {
            $saldo = round($saldo + $cargo - $pago - $credito, 2);
            $totales["CARGOS"]   += $cargo;
            $totales["PAGOS"]    += $pago;
            $totales["CREDITOS"] += $credito;
            if($fulls !== null)
                {
                $totales["FULLS"]  += $fulls;
                $totales["TALLOS"] += $tallos;
                }
            }
        $anulado = "";
        if(!$vigente)
            $anulado = "Anulado el ".texto_momento_dsft($m["MOMENTOANULA"], $m["USUARIOANULA"]).": ".utf8_valido_dsft(trim((string)$m["MOTIVO"]) == "" ? "sin motivo" : (string)$m["MOTIVO"]);
        $filas[] = array(
            "CODIGO"      => (int)$m["CODIGO"],
            "VIGENTE"     => $vigente ? 1 : 0,
            "TIPO"        => $tipo,
            "FECHA"       => (string)$m["FECHA"],
            "NUMERO"      => $numero,
            "TRANSACCION" => $transaccion,
            "DETALLE"     => $detalle_visto,
            "MARCACION"   => utf8_valido_dsft((string)$m["MARCACION"]),
            "FULLS"       => $fulls,
            "TALLOS"      => $tallos,
            "CARGO"       => $cargo,
            "PAGO"        => $pago,
            "CREDITO"     => $credito,
            "SALDO"       => $vigente ? $saldo : null,
            "FRASESALDO"  => $vigente ? frase_saldo_balance_dsft($cuenta["TIPO"], $saldo) : "",
            "CONSOLIDADO" => (int)$m["CODIGOCONSOLIDADO"],
            "FACTURA"     => ($tipo == "FACTURAFINCA") ? (int)$m["CODIGOFACTURAFINCA"] : 0,
            // Solo en una comision (#086): el cliente, la base y el porcentaje.
            "CLIENTE"     => ($tipo == "COMISION") ? utf8_valido_dsft((string)$m["CLIENTECONSOLIDADO"]) : "",
            "BASE"        => ($tipo == "COMISION" && $m["BASE"] !== null) ? round((float)$m["BASE"], 2) : null,
            "PORCENTAJE"  => ($tipo == "COMISION" && $m["PORCENTAJE"] !== null) ? round((float)$m["PORCENTAJE"], 2) : null,
            "ANULABLE"    => ($vigente && $manual && ($puede_ajustar || ($tipo != "AJUSTE" && $tipo != "SALDOINICIAL"))
                && (!$es_comisionista || $tipo != "PAGO" || $permisos["PAGACOMISION"])) ? 1 : 0,
            "REGISTRO"    => "Registrado el ".texto_momento_dsft($m["MOMENTO"], $m["USUARIO"]),
            "ANULADO"     => $anulado
            );
        }
    return array(
        "ERROR"             => "",
        "CUENTA"            => $cuenta,
        "DESDE"             => $rango["DESDE"],
        "HASTA"             => $rango["HASTA"],
        "SALDOANTERIOR"     => $saldo_anterior,
        "FRASEANTERIOR"     => frase_saldo_balance_dsft($cuenta["TIPO"], $saldo_anterior),
        "FILAS"             => $filas,
        "TOTALES"           => array("CARGOS" => round($totales["CARGOS"], 2), "PAGOS" => round($totales["PAGOS"], 2),
            "CREDITOS" => round($totales["CREDITOS"], 2), "FULLS" => round($totales["FULLS"], 3), "TALLOS" => (int)$totales["TALLOS"]),
        "SALDOFINAL"        => $saldo,
        "FRASEFINAL"        => frase_saldo_balance_dsft($cuenta["TIPO"], $saldo),
        "SALDOACTUAL"       => round((float)$saldos[0]["ACTUAL"], 2),
        "FRASEACTUAL"       => frase_saldo_balance_dsft($cuenta["TIPO"], round((float)$saldos[0]["ACTUAL"], 2)),
        "EMPRESA"           => nombre_empresa_dsft(),
        "POSTERIORES"       => (int)$saldos[0]["POSTERIORES"],
        "TIENESALDOINICIAL" => ((int)$saldos[0]["SALDOSINICIALES"] > 0) ? 1 : 0,
        "PUEDEAJUSTAR"      => $puede_ajustar ? 1 : 0,
        "PUEDEPAGARCOMISION" => $permisos["PAGACOMISION"] ? 1 : 0
        );
    }

// AJAX: el estado de cuenta en JSON (datos_estado_cuenta_balance_dsft sin la
// clave ERROR) o {ERROR}.
function estado_cuenta_balance_dsft($tipo_cuenta, $codigo_cuenta, $desde, $hasta, $ver_anulados, $codigo_usuario)
    {
    $datos = datos_estado_cuenta_balance_dsft($tipo_cuenta, $codigo_cuenta, $desde, $hasta, ((int)$ver_anulados == 1), $codigo_usuario);
    if($datos["ERROR"] != "")
        return json_encode(array("ERROR" => $datos["ERROR"]));
    unset($datos["ERROR"]);
    return json_encode($datos);
    }

// AJAX (POST): ingresa a mano un movimiento en la cuenta abierta (permiso 55).
// $tipo: PAGO o CREDITO (monto mayor a 0, en ABONO) y, solo con el permiso
// 56, AJUSTE (con signo y detalle obligatorio: positivo en CARGO,
// negativo en ABONO) o SALDOINICIAL (con signo; uno solo vigente por cuenta:
// con un GET_LOCK por cuenta, dos a la vez no crean dos). El detalle va en
// DESCRIPCION; el documento (solo CREDITO) en DOCUMENTO; la marcacion (solo
// CREDITO de un cliente, opcional) tiene que ser de ese cliente. Usuario de la
// sesion y FECHAREGISTRO. #086: en la cuenta de un comisionista el PAGO exige
// el permiso 57 y no hay CREDITO. JSON {OK, MENSAJE} o {ERROR}.
function agregar_movimiento_balance_dsft($tipo_cuenta, $codigo_cuenta, $tipo, $fecha, $monto, $detalle, $documento, $codigo_marcacion, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_usuario   = (int)$codigo_usuario;
    $codigo_marcacion = (int)$codigo_marcacion;
    $tipo             = strtoupper(trim((string)$tipo));
    $fecha            = trim((string)$fecha);
    $detalle          = trim((string)$detalle);
    $documento        = mayusculas_dsft(trim((string)$documento));
    $manuales         = tipos_manuales_balance_dsft();
    $permisos         = permisos_balance_dsft($codigo_usuario);
    if(!$permisos["ENTRA"])
        return json_encode(array("ERROR" => aviso_sin_permiso_balance_dsft()));
    if(!isset($manuales[$tipo]))
        return json_encode(array("ERROR" => "Tipo de movimiento inválido"));
    $con_signo = ($tipo == "AJUSTE" || $tipo == "SALDOINICIAL");
    if($con_signo && !$permisos["AJUSTA"])
        return json_encode(array("ERROR" => "No tiene permiso para ingresar ajustes ni saldos iniciales"));
    $cuenta = cuenta_balance_dsft($tipo_cuenta, $codigo_cuenta);
    if($cuenta["ERROR"] != "")
        return json_encode(array("ERROR" => $cuenta["ERROR"]));
    // #086: en la cuenta de un comisionista no hay creditos, y el pago exige
    // el permiso 57.
    if($cuenta["TIPO"] == "COMISIONISTA" && $tipo == "CREDITO")
        return json_encode(array("ERROR" => "En la cuenta de un comisionista no hay créditos"));
    if($cuenta["TIPO"] == "COMISIONISTA" && $tipo == "PAGO" && !$permisos["PAGACOMISION"])
        return json_encode(array("ERROR" => "No tiene permiso para pagar a comisionistas"));
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || fecha_valida_dsft($fecha) != $fecha || (int)substr($fecha, 0, 4) < 1900 || (int)substr($fecha, 0, 4) > 2100)
        return json_encode(array("ERROR" => "La fecha tiene que ser aaaa-mm-dd y existir (por ejemplo 2026-12-16)"));
    $valido = monto_balance_valido_dsft($monto, $con_signo);
    if($valido["ERROR"] != "")
        return json_encode(array("ERROR" => $valido["ERROR"]));
    if(largo_texto_dsft($detalle) > 255)
        return json_encode(array("ERROR" => "El detalle puede tener hasta 255 caracteres"));
    if($tipo == "AJUSTE" && $detalle == "")
        return json_encode(array("ERROR" => "El ajuste necesita un detalle"));
    if($tipo != "CREDITO")
        {
        $documento        = "";
        $codigo_marcacion = 0;
        }
    if(largo_texto_dsft($documento) > 64)
        return json_encode(array("ERROR" => "El documento puede tener hasta 64 caracteres"));
    if($cuenta["TIPO"] != "CLIENTE")
        $codigo_marcacion = 0;
    if($codigo_marcacion > 0)
        {
        $consulta = ejecutar_preparada_dsft("SELECT CODIGO AS CODIGO FROM marcacion WHERE CODIGO = ? AND CODIGOCLIENTE = ?", "ii", array($codigo_marcacion, $cuenta["CODIGO"]), "agregar_movimiento_balance_dsft (marcacion)");
        if(!$consulta)
            return json_encode(array("ERROR" => "No se pudo grabar el movimiento"));
        $de_la_cuenta = count(filas_preparada_dsft($consulta));
        mysqli_stmt_close($consulta);
        if($de_la_cuenta == 0)
            return json_encode(array("ERROR" => "La marcación no es de este cliente"));
        }

    // Un solo saldo inicial vigente por cuenta.
    $bloqueo = "";
    if($tipo == "SALDOINICIAL")
        {
        $bloqueo   = "dsft_saldo_inicial_".$cuenta["TIPO"]."_".$cuenta["CODIGO"];
        $resultado = mysqli_query($link, "SELECT GET_LOCK('".$bloqueo."', 10) AS BLOQUEO");
        $fila      = $resultado ? mysqli_fetch_assoc($resultado) : null;
        if(!$fila || (int)$fila["BLOQUEO"] != 1)
            return json_encode(array("ERROR" => "Otra persona está grabando en esta cuenta: intente de nuevo"));
        $consulta = ejecutar_preparada_dsft("SELECT COUNT(*) AS VIGENTES FROM movimiento_balance WHERE ESTADO = 1 AND TIPOMOVIMIENTO = 'SALDOINICIAL' AND TIPOCUENTA = ? AND CODIGOCUENTA = ?",
            "si", array($cuenta["TIPO"], $cuenta["CODIGO"]), "agregar_movimiento_balance_dsft (saldo inicial)");
        if(!$consulta)
            {
            liberar_bloqueo_dsft($bloqueo);
            return json_encode(array("ERROR" => "No se pudo grabar el movimiento"));
            }
        $vigentes = filas_preparada_dsft($consulta);
        mysqli_stmt_close($consulta);
        if((int)$vigentes[0]["VIGENTES"] > 0)
            {
            liberar_bloqueo_dsft($bloqueo);
            return json_encode(array("ERROR" => "Esta cuenta ya tiene un saldo inicial: para cambiarlo, anúlelo e ingréselo de nuevo"));
            }
        $detalle = "Saldo inicial";
        }

    $valor = $valido["VALOR"];
    $ok = insertar_movimiento_balance_dsft(array(
        "TIPOCUENTA" => $cuenta["TIPO"], "CODIGOCUENTA" => $cuenta["CODIGO"], "TIPOMOVIMIENTO" => $tipo, "FECHA" => $fecha,
        "CARGO" => ($con_signo && $valor > 0) ? $valor : 0,
        "ABONO" => ($con_signo && $valor > 0) ? 0 : abs($valor),
        "CODIGOCONSOLIDADO" => 0, "CODIGOMARCACION" => $codigo_marcacion, "CODIGOFACTURACLIENTE" => 0, "CODIGOFACTURAFINCA" => 0,
        "DOCUMENTO" => $documento, "DESCRIPCION" => $detalle, "MONTOCABECERA" => null, "OBSERVACIONES" => null
        ), $codigo_usuario);
    liberar_bloqueo_dsft($bloqueo);
    if(!$ok)
        return json_encode(array("ERROR" => "No se pudo grabar el movimiento"));
    return json_encode(array("OK" => 1, "MENSAJE" => $manuales[$tipo]." registrado"));
    }

// AJAX (POST): anula un movimiento ingresado a mano, con motivo obligatorio:
// ESTADO -1 con CODIGOUSUARIODEVUELVE, FECHADEVOLUCION y MOTIVODEVOLUCION. La
// fila no se borra ni se edita. Los cargos de invoices y facturas no se anulan
// aqui (se devuelven desde su consolidado); AJUSTE y SALDOINICIAL, solo con
// el permiso 56. Exige el permiso 55. JSON {OK, MENSAJE} o {ERROR}.
function anular_movimiento_balance_dsft($codigo_movimiento, $motivo, $codigo_usuario)
    {
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_movimiento = (int)$codigo_movimiento;
    $codigo_usuario    = (int)$codigo_usuario;
    $motivo            = trim((string)$motivo);
    $permisos          = permisos_balance_dsft($codigo_usuario);
    if(!$permisos["ENTRA"])
        return json_encode(array("ERROR" => aviso_sin_permiso_balance_dsft()));
    if($codigo_movimiento <= 0)
        return json_encode(array("ERROR" => "Movimiento inválido"));
    if($motivo == "")
        return json_encode(array("ERROR" => "Escriba el motivo de la anulación"));
    if(largo_texto_dsft($motivo) > 255)
        return json_encode(array("ERROR" => "El motivo puede tener hasta 255 caracteres"));
    $consulta = ejecutar_preparada_dsft("SELECT ESTADO AS ESTADO, TIPOMOVIMIENTO AS TIPOMOVIMIENTO, TIPOCUENTA AS TIPOCUENTA FROM movimiento_balance WHERE CODIGO = ?", "i", array($codigo_movimiento), "anular_movimiento_balance_dsft");
    if(!$consulta)
        return json_encode(array("ERROR" => "No se pudo anular el movimiento"));
    $filas = filas_preparada_dsft($consulta);
    mysqli_stmt_close($consulta);
    if(count($filas) == 0)
        return json_encode(array("ERROR" => "El movimiento no existe"));
    $tipo     = (string)$filas[0]["TIPOMOVIMIENTO"];
    $manuales = tipos_manuales_balance_dsft();
    if($tipo == "COMISION")
        return json_encode(array("ERROR" => "Las comisiones no se anulan aquí: se devuelven del balance desde su consolidado"));
    if(!isset($manuales[$tipo]))
        return json_encode(array("ERROR" => "Los cargos de invoices y facturas no se anulan aquí: se devuelven del balance desde su consolidado"));
    if(($tipo == "AJUSTE" || $tipo == "SALDOINICIAL") && !$permisos["AJUSTA"])
        return json_encode(array("ERROR" => "No tiene permiso para anular ajustes ni saldos iniciales"));
    if($tipo == "PAGO" && (string)$filas[0]["TIPOCUENTA"] == "COMISIONISTA" && !$permisos["PAGACOMISION"])
        return json_encode(array("ERROR" => "No tiene permiso para anular pagos a comisionistas"));
    if((int)$filas[0]["ESTADO"] != 1)
        return json_encode(array("ERROR" => "El movimiento ya estaba anulado"));
    $baja = dar_de_baja_movimiento_balance_dsft($codigo_movimiento, $motivo, $codigo_usuario);
    if($baja === false)
        return json_encode(array("ERROR" => "No se pudo anular el movimiento"));
    if($baja == 0)
        return json_encode(array("ERROR" => "El movimiento ya estaba anulado"));
    return json_encode(array("OK" => 1, "MENSAJE" => $manuales[$tipo]." anulado"));
    }

// Arma el Excel del estado de cuenta del rango (PhpSpreadsheet) con las
// mismas columnas y los mismos numeros de la pantalla (los datos de
// datos_estado_cuenta_balance_dsft, solo vigentes). Arriba: el nombre del
// cliente o de la finca, el rango, la fecha de emision y el saldo actual con
// su frase (frase_saldo_balance_dsft). Horizontal, a lo ancho de una hoja. Del
// mismo Excel sale el PDF. Devuelve array("SPREADSHEET", "NOMBRE" (sin
// extension)).
function armar_excel_estado_cuenta_dsft($datos)
    {
    require_once __DIR__.'/vendor/autoload.php';
    $es_finca = ($datos["CUENTA"]["TIPO"] == "FINCA");
    $es_comisionista = ($datos["CUENTA"]["TIPO"] == "COMISIONISTA");
    $titulos  = $es_finca
        ? array(1 => "FECHA", "# INV", "MARCACIÓN", "FULLBOXES", "TALLOS", "$ INV", "PAGO A LA FINCA", "DETALLE PAGO", "CRÉDITO", "SALDO")
        : array(1 => "FECHA", "TRANSACCIÓN", "MARCACIÓN", "INVOICE", "PAGO DEL CLIENTE", "CRÉDITO", "SALDO");
    $anchos   = $es_finca
        ? array(1 => 12, 22, 26, 12, 10, 14, 18, 40, 14, 15)
        : array(1 => 12, 46, 26, 14, 18, 14, 15);
    // Columnas de dinero (formato con 2 decimales).
    $de_monto = $es_finca ? array(6 => 1, 7 => 1, 9 => 1, 10 => 1) : array(4 => 1, 5 => 1, 6 => 1, 7 => 1);
    // #086: la cuenta de un comisionista.
    if($es_comisionista)
        {
        $titulos  = array(1 => "FECHA", "INVOICE", "CLIENTE", "MARCACIÓN", "BASE FLORES", "%", "COMISIÓN", "PAGO AL COMISIONISTA", "DETALLE", "SALDO");
        $anchos   = array(1 => 12, 16, 28, 24, 14, 8, 14, 22, 36, 15);
        $de_monto = array(5 => 1, 6 => 1, 7 => 1, 8 => 1, 10 => 1);
        }
    $columnas = count($titulos);
    $letras   = array();
    for($c=1; $c<=$columnas; $c++)
        {
        $letras[$c] = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
        }
    $ultima = $letras[$columnas];

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Estado de cuenta');
    for($c=1; $c<=$columnas; $c++)
        {
        $sheet->getColumnDimension($letras[$c])->setWidth($anchos[$c]);
        }

    // Cabecera: de quien es, el rango, cuando se emitio y el saldo actual.
    $cabecera = array(
        1 => 'ESTADO DE CUENTA - '.$datos["CUENTA"]["TIPO"].': '.$datos["CUENTA"]["NOMBRE"],
        2 => 'Del '.$datos["DESDE"].' al '.$datos["HASTA"],
        3 => 'Emitido el '.date("Y-m-d H:i"),
        4 => 'SALDO ACTUAL: '.$datos["FRASEACTUAL"]
        );
    for($f=1; $f<=4; $f++)
        {
        $sheet->setCellValueExplicit('A'.$f, $cabecera[$f], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->mergeCells('A'.$f.':'.$ultima.$f);
        }
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
    $sheet->getStyle('A4')->getFont()->setBold(true)->setSize(11);
    if($datos["SALDOACTUAL"] < 0)
        $sheet->getStyle('A4')->getFont()->getColor()->setRGB('1565C0');

    $fila_titulos = 6;
    $fila         = $fila_titulos;
    for($c=1; $c<=$columnas; $c++)
        {
        $sheet->setCellValue($letras[$c].$fila, $titulos[$c]);
        }
    $sheet->getStyle('A'.$fila.':'.$ultima.$fila)->applyFromArray(array(
        'font'      => array('bold' => true, 'color' => array('rgb' => 'FFFFFF')),
        'fill'      => array('fillType' => 'solid', 'startColor' => array('rgb' => '88010E')),
        'alignment' => array('horizontal' => 'center')
        ));
    $fila++;

    // SALDO ANTERIOR.
    $sheet->setCellValue($letras[2].$fila, 'SALDO ANTERIOR');
    $sheet->setCellValue($ultima.$fila, $datos["SALDOANTERIOR"]);
    $sheet->getStyle('A'.$fila.':'.$ultima.$fila)->getFont()->setBold(true);
    $fila++;

    $total_filas = count($datos["FILAS"]);
    for($i=1; $i<=$total_filas; $i++)
        {
        $f = $datos["FILAS"][$i-1];
        $sheet->setCellValue($letras[1].$fila, ($f["FECHA"] == "") ? "sin fecha" : $f["FECHA"]);
        if($es_comisionista)
            {
            if($f["TIPO"] == "COMISION")
                {
                $sheet->setCellValueExplicit($letras[2].$fila, $f["NUMERO"], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValueExplicit($letras[3].$fila, $f["CLIENTE"], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValue($letras[4].$fila, $f["MARCACION"]);
                if($f["BASE"] !== null)
                    $sheet->setCellValue($letras[5].$fila, $f["BASE"]);
                if($f["PORCENTAJE"] !== null)
                    $sheet->setCellValue($letras[6].$fila, $f["PORCENTAJE"]);
                }
            if($f["CARGO"] != 0)
                $sheet->setCellValue($letras[7].$fila, $f["CARGO"]);
            if($f["PAGO"] != 0)
                $sheet->setCellValue($letras[8].$fila, $f["PAGO"]);
            $sheet->setCellValueExplicit($letras[9].$fila, $f["DETALLE"], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
        else if($es_finca)
            {
            $sheet->setCellValueExplicit($letras[2].$fila, $f["NUMERO"], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue($letras[3].$fila, $f["MARCACION"]);
            if($f["FULLS"] !== null)
                {
                $sheet->setCellValue($letras[4].$fila, $f["FULLS"]);
                $sheet->setCellValue($letras[5].$fila, $f["TALLOS"]);
                }
            if($f["CARGO"] != 0)
                $sheet->setCellValue($letras[6].$fila, $f["CARGO"]);
            if($f["PAGO"] != 0)
                $sheet->setCellValue($letras[7].$fila, $f["PAGO"]);
            $sheet->setCellValueExplicit($letras[8].$fila, $f["DETALLE"], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            if($f["CREDITO"] != 0)
                $sheet->setCellValue($letras[9].$fila, $f["CREDITO"]);
            }
        else
            {
            $sheet->setCellValueExplicit($letras[2].$fila, $f["TRANSACCION"], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue($letras[3].$fila, $f["MARCACION"]);
            if($f["CARGO"] != 0)
                $sheet->setCellValue($letras[4].$fila, $f["CARGO"]);
            if($f["PAGO"] != 0)
                $sheet->setCellValue($letras[5].$fila, $f["PAGO"]);
            if($f["CREDITO"] != 0)
                $sheet->setCellValue($letras[6].$fila, $f["CREDITO"]);
            }
        $sheet->setCellValue($ultima.$fila, $f["SALDO"]);
        $fila++;
        }

    // TOTALES del rango y saldo final.
    $sheet->setCellValue($letras[2].$fila, 'TOTALES DEL RANGO');
    if($es_comisionista)
        {
        $sheet->setCellValue($letras[7].$fila, $datos["TOTALES"]["CARGOS"]);
        $sheet->setCellValue($letras[8].$fila, $datos["TOTALES"]["PAGOS"]);
        }
    else if($es_finca)
        {
        $sheet->setCellValue($letras[4].$fila, $datos["TOTALES"]["FULLS"]);
        $sheet->setCellValue($letras[5].$fila, $datos["TOTALES"]["TALLOS"]);
        $sheet->setCellValue($letras[6].$fila, $datos["TOTALES"]["CARGOS"]);
        $sheet->setCellValue($letras[7].$fila, $datos["TOTALES"]["PAGOS"]);
        $sheet->setCellValue($letras[9].$fila, $datos["TOTALES"]["CREDITOS"]);
        }
    else
        {
        $sheet->setCellValue($letras[4].$fila, $datos["TOTALES"]["CARGOS"]);
        $sheet->setCellValue($letras[5].$fila, $datos["TOTALES"]["PAGOS"]);
        $sheet->setCellValue($letras[6].$fila, $datos["TOTALES"]["CREDITOS"]);
        }
    $sheet->setCellValue($ultima.$fila, $datos["SALDOFINAL"]);
    $sheet->getStyle('A'.$fila.':'.$ultima.$fila)->applyFromArray(array(
        'font'    => array('bold' => true),
        'fill'    => array('fillType' => 'solid', 'startColor' => array('rgb' => 'F0F0F0')),
        'borders' => array('top' => array('borderStyle' => 'medium', 'color' => array('rgb' => '333333')))
        ));
    $ultima_fila = $fila;
    // Debajo de los totales, el saldo del rango con su frase.
    $fila++;
    $sheet->setCellValueExplicit('A'.$fila, 'Saldo al '.$datos["HASTA"].': '.$datos["FRASEFINAL"], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $sheet->mergeCells('A'.$fila.':'.$ultima.$fila);
    $sheet->getStyle('A'.$fila)->getAlignment()->setHorizontal('right');

    // Formatos: dinero con 2 decimales (negativos con signo) y bordes finos.
    $primera = $fila_titulos + 1;
    for($c=1; $c<=$columnas; $c++)
        {
        if(isset($de_monto[$c]))
            $sheet->getStyle($letras[$c].$primera.':'.$letras[$c].$ultima_fila)->getNumberFormat()->setFormatCode('#,##0.00;-#,##0.00');
        }
    if($es_finca)
        $sheet->getStyle($letras[5].$primera.':'.$letras[5].$ultima_fila)->getNumberFormat()->setFormatCode('#,##0');
    $sheet->getStyle('A'.$fila_titulos.':'.$ultima.$ultima_fila)->getBorders()->getAllBorders()->setBorderStyle('thin')->getColor()->setRGB('CCCCCC');
    $sheet->freezePane('A'.$primera);
    // Horizontal y a lo ancho de una hoja (tambien en el PDF).
    $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
    $sheet->getPageSetup()->setPrintArea('A1:'.$ultima.$fila);
    return array(
        "SPREADSHEET" => $spreadsheet,
        "NOMBRE"      => nombre_archivo_seguro_dsft('ESTADO_CUENTA_'.$datos["CUENTA"]["NOMBRE"].'_'.$datos["DESDE"].'_'.$datos["HASTA"])
        );
    }

// Limpia los buffers de salida antes de mandar un binario (nada de los
// includes delante del archivo).
function limpiar_salida_dsft()
    {
    $niveles = ob_get_level();
    for($n=1; $n<=$niveles; $n++)
        {
        ob_end_clean();
        }
    }

// DESCARGA: el estado de cuenta del rango en Excel. Exige el permiso 55 (lo
// comprueba datos_estado_cuenta_balance_dsft). Manda los headers del xlsx y lo
// escribe; si algo falla, escribe el aviso como texto.
function excel_estado_cuenta_balance_dsft($tipo_cuenta, $codigo_cuenta, $desde, $hasta, $codigo_usuario)
    {
    $datos = datos_estado_cuenta_balance_dsft($tipo_cuenta, $codigo_cuenta, $desde, $hasta, false, $codigo_usuario);
    if($datos["ERROR"] != "")
        {
        echo htmlspecialchars($datos["ERROR"], ENT_QUOTES, "UTF-8");
        return;
        }
    $armado = armar_excel_estado_cuenta_dsft($datos);
    limpiar_salida_dsft();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="'.$armado["NOMBRE"].'.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($armado["SPREADSHEET"]);
    $writer->save('php://output');
    }

// PDF del estado de cuenta del rango (#085 complemento 1): el mismo Excel,
// convertido por Google Drive con pdf_desde_xlsx_drive_dsft (el camino de los
// otros PDF del sistema). Se sirve "inline", para verlo en una pestana nueva.
// Exige el permiso 55. Si algo falla, escribe un aviso como texto (el detalle
// tecnico va a error_log).
function pdf_estado_cuenta_balance_dsft($tipo_cuenta, $codigo_cuenta, $desde, $hasta, $codigo_usuario)
    {
    $datos = datos_estado_cuenta_balance_dsft($tipo_cuenta, $codigo_cuenta, $desde, $hasta, false, $codigo_usuario);
    if($datos["ERROR"] != "")
        {
        echo htmlspecialchars($datos["ERROR"], ENT_QUOTES, "UTF-8");
        return;
        }
    $armado    = armar_excel_estado_cuenta_dsft($datos);
    $ruta_xlsx = sys_get_temp_dir().'/estado_cuenta_'.$datos["CUENTA"]["TIPO"].'_'.$datos["CUENTA"]["CODIGO"].'_'.uniqid().'.xlsx';
    try
        {
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($armado["SPREADSHEET"]);
        $writer->save($ruta_xlsx);
        }
    catch(\Throwable $e)
        {
        error_log("pdf_estado_cuenta_balance_dsft (xlsx): ".$e->getMessage());
        if(file_exists($ruta_xlsx))
            unlink($ruta_xlsx);
        echo "No se pudo generar el PDF del estado de cuenta";
        return;
        }
    $conversion = pdf_desde_xlsx_drive_dsft($ruta_xlsx, 'estado_cuenta_temp_'.$datos["CUENTA"]["TIPO"].'_'.$datos["CUENTA"]["CODIGO"].'.xlsx');
    unlink($ruta_xlsx);
    if(!$conversion["OK"] || $conversion["PDF"] == "")
        {
        error_log("pdf_estado_cuenta_balance_dsft (drive): ".$conversion["ERROR"]);
        echo "No se pudo generar el PDF del estado de cuenta";
        return;
        }
    limpiar_salida_dsft();
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="'.$armado["NOMBRE"].'.pdf"');
    header('Content-Length: '.strlen($conversion["PDF"]));
    header('Cache-Control: max-age=0');
    echo $conversion["PDF"];
    }


// ============================================================================
// CONFIRMAR TODO (#087): un boton por factura del consolidado que hace en un
// paso lo que se pueda de sus cuatro confirmaciones: el tipo de producto y la
// finca (los sugeridos, si todavia no estan confirmados), la guia (solo si el
// consolidado tiene exactamente una, a las cajas que no tienen) y la entrega
// (las cajas sin entregar). Cada parte la hace la funcion de su boton de
// siempre, con sus validaciones y bloqueos: confirmar_tipo_producto_dsft,
// confirmar_finca_factura_dsft, asignar_guia_caja_dsft (caja por caja, para no
// tocar las que ya tienen guia) y confirmar_entrega_factura_dsft. Lo que ya
// esta confirmado, asignado o entregado no se toca. Si la factura tiene
// errores (errores_confirmar_todo_dsft), no se confirma nada. El servidor arma
// lo que se va a hacer (el dialogo solo lo muestra) y lo vuelve a calcular al
// aplicar. Los botones individuales no cambian.
// ============================================================================

// "1 caja" / "6 cajas".
function texto_cajas_dsft($cantidad)
    {
    $cantidad = (int)$cantidad;
    return ($cantidad == 1) ? "1 caja" : $cantidad." cajas";
    }

// Errores de una factura que impiden el "Confirmar todo", con las reglas de
// las alertas de la consola: lineas vivas sin medida (LARGO, como la P del
// listado y el aviso del dialogo de transmitir), con alerta pendiente (la
// columna A de la grilla: ALERTA con texto y sin marcar como revisada,
// sql_alerta_pendiente_dsft, #087 c1), sin numero de caja, con tallos o
// precio vacios o en 0, y la factura que no cuadra con su TOTAL (la cuenta del
// balance: monto_balance_factura_finca_dsft). Devuelve la lista de textos
// (vacia si no hay errores) o false si no se pudo revisar.
function errores_confirmar_todo_dsft($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff = (int)$codigo_ff;
    $sql = "SELECT
        COUNT(*) AS LINEAS,
        COALESCE(SUM(CASE WHEN COALESCE(LARGO, 0) <= 0 THEN 1 ELSE 0 END), 0) AS SINMEDIDA,
        COALESCE(SUM(CASE WHEN ".sql_alerta_pendiente_dsft()." THEN 1 ELSE 0 END), 0) AS CONALERTA,
        COALESCE(SUM(CASE WHEN COALESCE(NUMEROCAJA, 0) <= 0 THEN 1 ELSE 0 END), 0) AS SINCAJA,
        COALESCE(SUM(CASE WHEN COALESCE(TALLOSTOTAL, 0) <= 0 THEN 1 ELSE 0 END), 0) AS SINTALLOS,
        COALESCE(SUM(CASE WHEN COALESCE(PRECIOUNITARIO, 0) <= 0 THEN 1 ELSE 0 END), 0) AS SINPRECIO
        FROM detalle_factura_finca
        WHERE CODIGOFACTURAFINCA = ".$codigo_ff."
          AND ESTADO >= 0";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("errores_confirmar_todo_dsft: ".mysqli_error($link));
        return false;
        }
    $fila   = mysqli_fetch_assoc($resultado);
    $cuenta = monto_balance_factura_finca_dsft($codigo_ff);
    if($cuenta === false)
        return false;

    $errores = array();
    if((int)$fila["LINEAS"] == 0)
        $errores[] = "La factura no tiene líneas";
    if((int)$fila["SINMEDIDA"] > 0)
        $errores[] = texto_lineas_dsft($fila["SINMEDIDA"])." sin medida";
    if((int)$fila["CONALERTA"] > 0)
        $errores[] = texto_lineas_dsft($fila["CONALERTA"])." con alerta pendiente";
    if((int)$fila["SINCAJA"] > 0)
        $errores[] = texto_lineas_dsft($fila["SINCAJA"])." sin número de caja";
    if((int)$fila["SINTALLOS"] > 0)
        $errores[] = texto_lineas_dsft($fila["SINTALLOS"])." con los tallos vacíos o en 0";
    if((int)$fila["SINPRECIO"] > 0)
        $errores[] = texto_lineas_dsft($fila["SINPRECIO"])." con el precio vacío o en 0";
    if((int)$cuenta["CUADRA"] == 0)
        {
        if((int)$cuenta["SINTOTAL"] == 1)
            $errores[] = ($cuenta["TOTALCABECERA"] === null) ? "No cuadra: la cabecera no tiene TOTAL" : "No cuadra: el TOTAL de la cabecera está en 0";
        else
            $errores[] = "No cuadra: diferencia $".number_format(abs((float)$cuenta["DIFERENCIA"]), 2)
                ." (líneas + cajas $".number_format((float)$cuenta["SUMA"], 2).", TOTAL $".number_format((float)$cuenta["TOTALCABECERA"], 2).")";
        }
    return $errores;
    }

// Que haria el "Confirmar todo" con UNA factura, ahora. Devuelve
// array("ERROR" => "" o por que no se puede calcular, "FACTURA" => array(
// "CODIGO", "CODIGOCONSOLIDADO", "NOMBRE"), "ERRORES" => lista (con uno solo
// no se confirma nada) y "PARTES" => PRODUCTO, FINCA, GUIA y ENTREGA, cada una
// con "ESTADO" y "HTML" (la linea del dialogo, ya escapada)):
//   HACER: se va a hacer (con los datos para hacerlo: CODIGO y NOMBRE del tipo
//     o de la finca; CODIGO y NUMERO de la guia y sus CAJAS; CAJAS a entregar);
//   HECHO: ya estaba confirmado, asignado o entregado;
//   NADA: no hay con que (sin sugerencia, sin guias o con varias, sin cajas);
//   BLOQUEADO: corresponde, pero algo lo impide (la finca de una factura
//     transmitida al balance: bloqueo_balance_dsft, el mismo de su boton).
function plan_confirmar_todo_factura_dsft($codigo_ff)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff = (int)$codigo_ff;
    if($codigo_ff <= 0)
        return array("ERROR" => "Factura inválida");
    $sql = "SELECT
        ff.CODIGO AS CODIGO,
        COALESCE(ff.CODIGOCONSOLIDADO, 0) AS CODIGOCONSOLIDADO,
        ff.NUMEROFACTURA AS NUMEROFACTURA,
        ff.FINCA AS FINCA,
        ff.RUCFINCA AS RUCFINCA,
        COALESCE(ff.CODIGOFINCA, 0) AS CODIGOFINCA,
        COALESCE(ff.CODIGOTIPOPRODUCTO, 0) AS CODIGOTIPOPRODUCTO,
        tp.NOMBRE AS NOMBRETIPO,
        p.nombre_proveedor AS NOMBREFINCA
        FROM factura_finca ff
        LEFT JOIN tipo_producto tp ON tp.CODIGO = ff.CODIGOTIPOPRODUCTO
        LEFT JOIN proveedor p ON p.codigo_proveedor = ff.CODIGOFINCA
        WHERE ff.CODIGO = ".$codigo_ff;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("plan_confirmar_todo_factura_dsft (factura): ".mysqli_error($link));
        return array("ERROR" => "No se pudo leer la factura");
        }
    if(mysqli_num_rows($resultado) == 0)
        return array("ERROR" => "La factura no existe");
    $factura            = mysqli_fetch_assoc($resultado);
    $codigo_consolidado = (int)$factura["CODIGOCONSOLIDADO"];
    if($codigo_consolidado <= 0)
        return array("ERROR" => "La factura no pertenece a un consolidado");
    $errores = errores_confirmar_todo_dsft($codigo_ff);
    if($errores === false)
        return array("ERROR" => "No se pudo revisar la factura");
    $partes = array();

    // PRODUCTO: el tipo sugerido (el que sale preseleccionado), si la factura
    // todavia no tiene uno confirmado. Cuando el producto de las lineas no se
    // reconoce, tipo_sugerido_factura_dsft devuelve el tipo 1 de respaldo (es
    // lo que muestra el selector): eso no es una sugerencia y no se confirma.
    if((int)$factura["CODIGOTIPOPRODUCTO"] > 0)
        $partes["PRODUCTO"] = array("ESTADO" => "HECHO", "HTML" => "Producto: ya confirmado (".htmlspecialchars(strtoupper(trim(utf8_valido_dsft((string)$factura["NOMBRETIPO"]))), ENT_QUOTES, "UTF-8").")");
    else
        {
        $partes["PRODUCTO"] = array("ESTADO" => "NADA", "HTML" => "Producto: sin sugerencia, no se confirma");
        $por_defecto = true;
        $codigo_tipo = (int)tipo_sugerido_factura_dsft($codigo_ff, $por_defecto);
        if($por_defecto)
            $partes["PRODUCTO"]["HTML"] .= " (no se reconoció el producto de las líneas; el selector muestra uno solo por defecto)";
        if($codigo_tipo > 0 && !$por_defecto)
            {
            // El nombre, y cuantas lineas tenian otro tipo puesto por caja (lo
            // pierden, igual que con el boton Confirmar).
            $sql = "SELECT
                tp.NOMBRE AS NOMBRE,
                (SELECT COUNT(*)
                    FROM detalle_factura_finca d
                    WHERE d.CODIGOFACTURAFINCA = ".$codigo_ff."
                      AND d.ESTADO >= 0
                      AND COALESCE(d.CODIGOTIPOPRODUCTO, 0) > 0
                      AND d.CODIGOTIPOPRODUCTO <> ".$codigo_tipo.") AS OTROTIPO
                FROM tipo_producto tp
                WHERE tp.CODIGO = ".$codigo_tipo."
                  AND tp.ESTADO = 1";
            $resultado = mysqli_query($link, $sql);
            if($resultado && mysqli_num_rows($resultado) > 0)
                {
                $fila   = mysqli_fetch_assoc($resultado);
                $nombre = strtoupper(trim(utf8_valido_dsft((string)$fila["NOMBRE"])));
                $nota   = "";
                if((int)$fila["OTROTIPO"] > 0)
                    $nota = " (".texto_lineas_dsft($fila["OTROTIPO"]).(((int)$fila["OTROTIPO"] == 1) ? " tiene otro tipo puesto por caja y lo pierde" : " tienen otro tipo puesto por caja y lo pierden").")";
                $partes["PRODUCTO"] = array("ESTADO" => "HACER", "CODIGO" => $codigo_tipo, "NOMBRE" => $nombre,
                    "HTML" => "Producto: se confirmará ".htmlspecialchars($nombre, ENT_QUOTES, "UTF-8").$nota);
                }
            }
        }

    // FINCA: la sugerida por el nombre y el RUC leidos, si no esta confirmada.
    if((int)$factura["CODIGOFINCA"] > 0)
        $partes["FINCA"] = array("ESTADO" => "HECHO", "HTML" => "Finca: ya confirmada (".htmlspecialchars(utf8_valido_dsft((string)$factura["NOMBREFINCA"]), ENT_QUOTES, "UTF-8").")");
    else
        {
        $partes["FINCA"] = array("ESTADO" => "NADA", "HTML" => "Finca: sin sugerencia, no se confirma");
        $motivo       = "";
        $codigo_finca = (int)finca_sugerida_dsft($factura["FINCA"], $factura["RUCFINCA"], $motivo);
        if($codigo_finca > 0)
            {
            $nombre    = "(finca ".$codigo_finca.")";
            $resultado = mysqli_query($link, "SELECT nombre_proveedor AS NOMBRE FROM proveedor WHERE codigo_proveedor = ".$codigo_finca);
            if($resultado && mysqli_num_rows($resultado) > 0)
                {
                $fila   = mysqli_fetch_assoc($resultado);
                $nombre = utf8_valido_dsft((string)$fila["NOMBRE"]);
                }
            $bloqueo = bloqueo_balance_dsft("FACTURAFINCA", $codigo_ff);
            if($bloqueo != "")
                $partes["FINCA"] = array("ESTADO" => "BLOQUEADO", "CODIGO" => $codigo_finca, "NOMBRE" => $nombre,
                    "HTML" => "Finca: no se puede confirmar ".htmlspecialchars($nombre, ENT_QUOTES, "UTF-8").". ".htmlspecialchars($bloqueo, ENT_QUOTES, "UTF-8"));
            else
                $partes["FINCA"] = array("ESTADO" => "HACER", "CODIGO" => $codigo_finca, "NOMBRE" => $nombre,
                    "HTML" => "Finca: se confirmará ".htmlspecialchars($nombre, ENT_QUOTES, "UTF-8"));
            }
        }

    // Las cajas con numero de la factura (lineas vivas), con su guia y su
    // entrega: una consulta para las dos partes.
    $sql = "SELECT
        d.NUMEROCAJA AS NUMEROCAJA,
        MAX(COALESCE(c.CODIGOGUIA, 0)) AS CODIGOGUIA,
        MAX(COALESCE(c.ENTREGADA, 0)) AS ENTREGADA,
        MAX(".sql_cajas_fisicas_dsft("pcf").") AS CAJASFISICAS
        FROM detalle_factura_finca d
        LEFT JOIN caja_factura_finca c
               ON c.CODIGOFACTURAFINCA = d.CODIGOFACTURAFINCA
              AND c.NUMEROCAJA = d.NUMEROCAJA
        ".sql_union_cajas_fisicas_dsft("d", false, "factura", $codigo_ff)."
        WHERE d.CODIGOFACTURAFINCA = ".$codigo_ff."
          AND d.ESTADO >= 0
          AND d.NUMEROCAJA > 0
        GROUP BY d.NUMEROCAJA
        ORDER BY d.NUMEROCAJA";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("plan_confirmar_todo_factura_dsft (cajas): ".mysqli_error($link));
        return array("ERROR" => "No se pudieron leer las cajas de la factura");
        }
    // #089: una caja con rango ("4-11") vale por todas sus cajas: los textos
    // dicen la cantidad real. $sin_guia sigue siendo la lista de numeros de
    // caja (una por rango: el rango recibe la guia completo, de una vez).
    $cajas             = mysqli_num_rows($resultado);
    $sin_guia          = array();
    $sin_guia_fisicas  = array();
    $total_sin_guia    = 0;
    $sin_entregar      = 0;
    for($i=1; $i<=$cajas; $i++)
        {
        $fila = mysqli_fetch_assoc($resultado);
        if((int)$fila["CODIGOGUIA"] <= 0)
            {
            $sin_guia[]         = (int)$fila["NUMEROCAJA"];
            $sin_guia_fisicas[] = (int)$fila["CAJASFISICAS"];
            $total_sin_guia    += (int)$fila["CAJASFISICAS"];
            }
        if((int)$fila["ENTREGADA"] != 1)
            $sin_entregar += (int)$fila["CAJASFISICAS"];
        }

    // GUIA: solo si el consolidado tiene exactamente una, y solo a las cajas
    // que todavia no tienen.
    $guias = guias_del_consolidado_dsft($codigo_consolidado);
    if($cajas == 0)
        $partes["GUIA"] = array("ESTADO" => "NADA", "HTML" => "Guía: la factura no tiene cajas con número");
    else if(count($sin_guia) == 0)
        $partes["GUIA"] = array("ESTADO" => "HECHO", "HTML" => "Guía: las cajas ya tienen guía");
    else if(count($guias) == 0)
        $partes["GUIA"] = array("ESTADO" => "NADA", "HTML" => "Guía: el consolidado no tiene guías");
    else if(count($guias) > 1)
        $partes["GUIA"] = array("ESTADO" => "NADA", "HTML" => "Guía: el consolidado tiene ".count($guias)." guías, asígnelas a mano");
    else
        $partes["GUIA"] = array("ESTADO" => "HACER", "CODIGO" => $guias[0]["CODIGO"], "NUMERO" => utf8_valido_dsft($guias[0]["NUMEROGUIA"]), "CAJAS" => $sin_guia, "FISICAS" => $sin_guia_fisicas,
            "HTML" => "Guía: se asignará la guía <strong>".htmlspecialchars(utf8_valido_dsft($guias[0]["NUMEROGUIA"]), ENT_QUOTES, "UTF-8")."</strong> a ".texto_cajas_dsft($total_sin_guia));

    // ENTREGA: las cajas que todavia no estan entregadas.
    if($cajas == 0)
        $partes["ENTREGA"] = array("ESTADO" => "NADA", "HTML" => "Entrega: la factura no tiene cajas con número");
    else if($sin_entregar == 0)
        $partes["ENTREGA"] = array("ESTADO" => "HECHO", "HTML" => "Entrega: ya entregada");
    else
        $partes["ENTREGA"] = array("ESTADO" => "HACER", "CAJAS" => $sin_entregar,
            "HTML" => "Entrega: ".(($sin_entregar == 1) ? "se marcará 1 caja como entregada" : "se marcarán ".$sin_entregar." cajas como entregadas"));

    return array(
        "ERROR"   => "",
        "FACTURA" => array("CODIGO" => $codigo_ff, "CODIGOCONSOLIDADO" => $codigo_consolidado,
            "NOMBRE" => "FACTURA ".utf8_valido_dsft(trim((string)$factura["NUMEROFACTURA"]))." - ".utf8_valido_dsft(trim((string)$factura["FINCA"]))),
        "ERRORES" => $errores,
        "PARTES"  => $partes
        );
    }

// Las cuatro partes de un plan, en el orden en que se aplican.
function orden_confirmar_todo_dsft()
    {
    return array(1 => "PRODUCTO", "FINCA", "GUIA", "ENTREGA");
    }

// AJAX: el dialogo del "Confirmar todo" de una factura, en JSON: {FACTURA:
// {CODIGO, NOMBRE}, ERRORES: [texto...], PARTES: [{PARTE, ESTADO, HTML}],
// HACER (cuantas partes haran algo)} o {ERROR}. Con ERRORES no se ofrece
// confirmar.
function preparar_confirmar_todo_factura_dsft($codigo_ff)
    {
    $plan = plan_confirmar_todo_factura_dsft($codigo_ff);
    if($plan["ERROR"] != "")
        return json_encode(array("ERROR" => $plan["ERROR"]));
    $orden  = orden_confirmar_todo_dsft();
    $partes = array();
    $hacer  = 0;
    for($i=1; $i<=count($orden); $i++)
        {
        $parte    = $plan["PARTES"][$orden[$i]];
        $partes[] = array("PARTE" => $orden[$i], "ESTADO" => $parte["ESTADO"], "HTML" => $parte["HTML"]);
        if($parte["ESTADO"] == "HACER")
            $hacer++;
        }
    return json_encode(array(
        "FACTURA" => array("CODIGO" => $plan["FACTURA"]["CODIGO"], "NOMBRE" => $plan["FACTURA"]["NOMBRE"]),
        "ERRORES" => $plan["ERRORES"],
        "PARTES"  => $partes,
        "HACER"   => $hacer
        ));
    }

// El motivo que devolvio una de las funciones de siempre, para mostrarlo: sin
// "ERROR: " delante y sin el texto de MySQL.
function motivo_confirmar_todo_dsft($respuesta, $generico)
    {
    $respuesta = trim((string)$respuesta);
    $respuesta = preg_replace('/^ERROR:\s*/i', '', $respuesta);
    if($respuesta == "" || stripos($respuesta, "SQL") !== false || largo_texto_dsft($respuesta) > 200)
        return $generico;
    return $respuesta;
    }

// AJAX (POST): aplica el "Confirmar todo" de una factura. Vuelve a calcular el
// plan (no confia en lo que mostro el dialogo): con un solo error de la
// factura no confirma nada; si no, aplica las partes en orden (producto, finca,
// guia y entrega), cada una con la funcion de su boton individual. Si una
// falla o esta bloqueada, las demas se hacen igual. El usuario es el de la
// sesion. JSON {OK, HECHAS, FALLAS, PARTES: [{PARTE, RESULTADO (HECHO, FALLO o
// SINCAMBIO), HTML}], TIPO y FINCA (los codigos que quedaron confirmados
// ahora, o 0)} o {ERROR, ERRORES}.
function confirmar_todo_factura_dsft($codigo_ff, $codigo_usuario)
    {
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_ff      = (int)$codigo_ff;
    $codigo_usuario = (int)$codigo_usuario;
    $plan = plan_confirmar_todo_factura_dsft($codigo_ff);
    if($plan["ERROR"] != "")
        return json_encode(array("ERROR" => $plan["ERROR"]));
    if(count($plan["ERRORES"]) > 0)
        return json_encode(array("ERROR" => "Corrija la factura antes de confirmar", "ERRORES" => $plan["ERRORES"]));

    $partes    = $plan["PARTES"];
    $resultado = array();
    $hechas    = 0;
    $fallas    = 0;
    $tipo      = 0;
    $finca     = 0;

    // 1) PRODUCTO.
    $parte = $partes["PRODUCTO"];
    if($parte["ESTADO"] == "HACER")
        {
        $respuesta = confirmar_tipo_producto_dsft($codigo_ff, $parte["CODIGO"], $codigo_usuario);
        if($respuesta == "OK")
            {
            $tipo        = (int)$parte["CODIGO"];
            $resultado[] = array("PARTE" => "PRODUCTO", "RESULTADO" => "HECHO", "HTML" => "Producto: confirmado ".htmlspecialchars($parte["NOMBRE"], ENT_QUOTES, "UTF-8"));
            }
        else
            $resultado[] = array("PARTE" => "PRODUCTO", "RESULTADO" => "FALLO",
                "HTML" => "Producto: no se confirmó. ".htmlspecialchars(motivo_confirmar_todo_dsft($respuesta, "No se pudo confirmar el tipo de producto"), ENT_QUOTES, "UTF-8"));
        }
    else
        $resultado[] = array("PARTE" => "PRODUCTO", "RESULTADO" => "SINCAMBIO", "HTML" => $parte["HTML"]);

    // 2) FINCA. Bloqueada (factura transmitida al balance): se le pide igual a
    // su funcion, que es la que decide y da el motivo.
    $parte = $partes["FINCA"];
    if($parte["ESTADO"] == "HACER" || $parte["ESTADO"] == "BLOQUEADO")
        {
        $respuesta = confirmar_finca_factura_dsft($codigo_ff, $parte["CODIGO"], $codigo_usuario);
        if($respuesta == "OK")
            {
            $finca       = (int)$parte["CODIGO"];
            $resultado[] = array("PARTE" => "FINCA", "RESULTADO" => "HECHO", "HTML" => "Finca: confirmada ".htmlspecialchars($parte["NOMBRE"], ENT_QUOTES, "UTF-8"));
            }
        else
            $resultado[] = array("PARTE" => "FINCA", "RESULTADO" => "FALLO",
                "HTML" => "Finca: no se confirmó. ".htmlspecialchars(motivo_confirmar_todo_dsft($respuesta, "No se pudo confirmar la finca"), ENT_QUOTES, "UTF-8"));
        }
    else
        $resultado[] = array("PARTE" => "FINCA", "RESULTADO" => "SINCAMBIO", "HTML" => $parte["HTML"]);

    // 3) GUIA: caja por caja, solo las que no tenian.
    $parte = $partes["GUIA"];
    if($parte["ESTADO"] == "HACER")
        {
        // #089: $asignadas cuenta numeros de caja; los textos, cajas reales
        // (una caja con rango vale por todas las suyas).
        $asignadas         = 0;
        $asignadas_fisicas = 0;
        $total_fisicas     = 0;
        $motivo            = "";
        for($i=1; $i<=count($parte["CAJAS"]); $i++)
            {
            $fisicas        = isset($parte["FISICAS"][$i-1]) ? (int)$parte["FISICAS"][$i-1] : 1;
            $total_fisicas += $fisicas;
            $respuesta      = asignar_guia_caja_dsft($codigo_ff, $parte["CAJAS"][$i-1], $parte["CODIGO"], $codigo_usuario);
            if($respuesta == "OK")
                {
                $asignadas++;
                $asignadas_fisicas += $fisicas;
                }
            else if($motivo == "")
                $motivo = motivo_confirmar_todo_dsft($respuesta, "No se pudo asignar la guía");
            }
        $numero = "<strong>".htmlspecialchars($parte["NUMERO"], ENT_QUOTES, "UTF-8")."</strong>";
        if($asignadas == count($parte["CAJAS"]))
            $resultado[] = array("PARTE" => "GUIA", "RESULTADO" => "HECHO", "HTML" => "Guía: asignada la guía ".$numero." a ".texto_cajas_dsft($asignadas_fisicas));
        else
            $resultado[] = array("PARTE" => "GUIA", "RESULTADO" => "FALLO",
                "HTML" => "Guía: la guía ".$numero." se asignó a ".$asignadas_fisicas." de ".texto_cajas_dsft($total_fisicas).". ".htmlspecialchars($motivo, ENT_QUOTES, "UTF-8"));
        }
    else
        $resultado[] = array("PARTE" => "GUIA", "RESULTADO" => "SINCAMBIO", "HTML" => $parte["HTML"]);

    // 4) ENTREGA: la funcion de entregar la factura completa (las cajas ya
    // entregadas conservan su fecha y su usuario).
    $parte = $partes["ENTREGA"];
    if($parte["ESTADO"] == "HACER")
        {
        $respuesta = confirmar_entrega_factura_dsft($codigo_ff, $codigo_usuario);
        if($respuesta == "OK")
            $resultado[] = array("PARTE" => "ENTREGA", "RESULTADO" => "HECHO",
                "HTML" => "Entrega: ".(((int)$parte["CAJAS"] == 1) ? "1 caja marcada como entregada" : (int)$parte["CAJAS"]." cajas marcadas como entregadas"));
        else
            $resultado[] = array("PARTE" => "ENTREGA", "RESULTADO" => "FALLO",
                "HTML" => "Entrega: no se marcó. ".htmlspecialchars(motivo_confirmar_todo_dsft($respuesta, "No se pudo confirmar la entrega"), ENT_QUOTES, "UTF-8"));
        }
    else
        $resultado[] = array("PARTE" => "ENTREGA", "RESULTADO" => "SINCAMBIO", "HTML" => $parte["HTML"]);

    for($i=1; $i<=count($resultado); $i++)
        {
        if($resultado[$i-1]["RESULTADO"] == "HECHO")
            $hechas++;
        if($resultado[$i-1]["RESULTADO"] == "FALLO")
            $fallas++;
        }
    return json_encode(array(
        "OK"      => 1,
        "FACTURA" => array("CODIGO" => $plan["FACTURA"]["CODIGO"], "NOMBRE" => $plan["FACTURA"]["NOMBRE"]),
        "HECHAS"  => $hechas,
        "FALLAS"  => $fallas,
        "PARTES"  => $resultado,
        "TIPO"    => $tipo,
        "FINCA"   => $finca
        ));
    }

// ============================================================================
// ALERTA REVISADA DE UNA LINEA (#087 complemento 1)
// La alerta de la lectura (detalle_factura_finca.ALERTA) no se borra ni se
// cambia nunca: se marca como revisada en campos libres de la misma linea.
//   CAMPOE5 = 1 -> revisada (NULL o 0 = pendiente).
//   CAMPOF5 = fecha y hora en que se marco (hora de Ecuador: la sesion de
//             MySQL ya esta en esa zona).
//   CAMPOE3 = usuario que la marco (NULL si esta pendiente). Va aparte porque
//             las demas ediciones de la linea pisan CODIGOUSUARIOMODIFICA.
//   CODIGOUSUARIOMODIFICA y FECHAMODIFICACION, como en las demas ediciones.
// "Alerta pendiente" = ALERTA con texto Y no revisada: es lo unico que frena
// al "Confirmar todo". Una linea regenerada es una linea nueva y nace
// pendiente.
// ============================================================================

// Condicion SQL de "alerta pendiente" de una linea de detalle_factura_finca.
// $alias es el alias de la tabla con su punto ("d.") o vacio.
function sql_alerta_pendiente_dsft($alias = "")
    {
    return "(TRIM(COALESCE(".$alias."ALERTA, '')) <> '' AND COALESCE(".$alias."CAMPOE5, 0) <> 1)";
    }

// Lee la alerta de una linea. Devuelve el arreglo de la linea, 0 si la linea
// no existe o false si no se pudo leer. USUARIO es quien la marco (CAMPOE3),
// aunque la linea se haya modificado despues. Una linea marcada antes de que
// existiera CAMPOE3 (sin ese dato) usa la regla anterior: el usuario de
// CODIGOUSUARIOMODIFICA, solo si la linea no se modifico despues de marcarla
// (FECHAMODIFICACION igual a CAMPOF5).
function leer_alerta_linea_dsft($codigo_linea)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_linea = (int)$codigo_linea;
    $sql = "SELECT
        d.CODIGO AS CODIGO,
        d.CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
        CASE WHEN d.ESTADO >= 0 THEN 1 ELSE 0 END AS VIVA,
        d.ALERTA AS ALERTA,
        COALESCE(d.CAMPOE5, 0) AS REVISADA,
        DATE_FORMAT(d.CAMPOF5, '%Y-%m-%d %H:%i') AS FECHAREVISADA,
        CASE WHEN d.CAMPOF5 IS NOT NULL AND d.FECHAMODIFICACION = d.CAMPOF5 THEN 1 ELSE 0 END AS USUARIOVIGENTE,
        COALESCE(d.CAMPOE3, 0) AS CODIGOUSUARIOREVISA,
        ur.username_usuario AS USUARIOREVISA,
        u.username_usuario AS USUARIO
        FROM detalle_factura_finca d
        LEFT JOIN usuario ur ON ur.codigo_usuario = d.CAMPOE3
        LEFT JOIN usuario u ON u.codigo_usuario = d.CODIGOUSUARIOMODIFICA
        WHERE d.CODIGO = ".$codigo_linea;
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        error_log("leer_alerta_linea_dsft: ".mysqli_error($link));
        return false;
        }
    if(mysqli_num_rows($resultado) == 0)
        return 0;
    $fila = mysqli_fetch_assoc($resultado);
    $respuesta = array();
    $respuesta["CODIGO"]             = (int)$fila["CODIGO"];
    $respuesta["CODIGOFACTURAFINCA"] = (int)$fila["CODIGOFACTURAFINCA"];
    $respuesta["VIVA"]               = (int)$fila["VIVA"];
    $respuesta["ALERTA"]             = utf8_valido_dsft((string)$fila["ALERTA"]);
    $respuesta["REVISADA"]           = ((int)$fila["REVISADA"] == 1) ? 1 : 0;
    $respuesta["FECHAREVISADA"]      = (string)$fila["FECHAREVISADA"];
    if((int)$fila["CODIGOUSUARIOREVISA"] > 0)
        $respuesta["USUARIO"] = trim(utf8_valido_dsft((string)$fila["USUARIOREVISA"]));
    else
        $respuesta["USUARIO"] = ((int)$fila["USUARIOVIGENTE"] == 1) ? trim(utf8_valido_dsft((string)$fila["USUARIO"])) : "";
    return $respuesta;
    }

// Motivo por el que la alerta de una linea no se puede ver ni marcar, o ""
// si se puede. $linea es lo que devuelve leer_alerta_linea_dsft.
function motivo_alerta_linea_dsft($linea)
    {
    if($linea === false)
        return "No se pudo leer la línea";
    if(!is_array($linea))
        return "La línea no existe";
    if((int)$linea["VIVA"] != 1)
        return "La línea está eliminada";
    if(trim($linea["ALERTA"]) == "")
        return "La línea no tiene alerta";
    return "";
    }

// "Revisada por masha el 2026-12-26 14:05" (sin el usuario solo si no se
// sabe quien fue: una marca vieja sin CAMPOE3). Vacio si esta pendiente.
function texto_alerta_revisada_dsft($linea)
    {
    if((int)$linea["REVISADA"] != 1)
        return "";
    $texto = "Revisada";
    if($linea["USUARIO"] != "")
        $texto .= " por ".$linea["USUARIO"];
    if($linea["FECHAREVISADA"] != "")
        $texto .= " el ".$linea["FECHAREVISADA"];
    return $texto;
    }

// Datos del dialogo de la alerta de una linea (clic en el triangulo de la
// columna A). JSON: CODIGO, FACTURA, ALERTA (texto tal cual: lo escapa la
// consola), REVISADA (1 / 0) y TEXTOREVISADA; o ERROR.
function alerta_linea_dsft($codigo_linea)
    {
    $linea  = leer_alerta_linea_dsft($codigo_linea);
    $motivo = motivo_alerta_linea_dsft($linea);
    if($motivo != "")
        return json_encode(array("ERROR" => $motivo));
    return json_encode(array(
        "CODIGO"        => $linea["CODIGO"],
        "FACTURA"       => $linea["CODIGOFACTURAFINCA"],
        "ALERTA"        => $linea["ALERTA"],
        "REVISADA"      => $linea["REVISADA"],
        "TEXTOREVISADA" => texto_alerta_revisada_dsft($linea)
        ));
    }

// Marca como revisada ($revisada = 1) o vuelve a dejar pendiente (0) la
// alerta de una linea. El usuario es el de la sesion (lo pasa
// funciones_ajax.php), nunca el del navegador. La linea tiene que existir,
// estar viva y tener texto en ALERTA. No cambia nada mas de la linea: el
// texto de la alerta queda igual. Si ya estaba como se pide no se toca (queda
// quien la marco primero). JSON: OK, LINEA, FACTURA, REVISADA, CAMBIO; o ERROR.
function marcar_alerta_revisada_dsft($codigo_linea, $revisada, $codigo_usuario)
    {
    global $link;
    mysqli_report(MYSQLI_REPORT_OFF);
    $codigo_linea   = (int)$codigo_linea;
    $codigo_usuario = (int)$codigo_usuario;
    if($codigo_usuario <= 0)
        return json_encode(array("ERROR" => "La sesión no es válida"));
    if((string)$revisada !== "1" && (string)$revisada !== "0")
        return json_encode(array("ERROR" => "El pedido no es válido"));
    $revisada = (int)$revisada;

    $linea  = leer_alerta_linea_dsft($codigo_linea);
    $motivo = motivo_alerta_linea_dsft($linea);
    if($motivo != "")
        return json_encode(array("ERROR" => $motivo));

    $cambio = 0;
    if((int)$linea["REVISADA"] != $revisada)
        {
        // Las mismas condiciones en el UPDATE: si la linea se borro o cambio
        // entre la lectura y este momento, no se marca nada.
        $sql = "UPDATE detalle_factura_finca SET
            CAMPOE5               = ".$revisada.",
            CAMPOF5               = ".(($revisada == 1) ? "NOW()" : "NULL").",
            CAMPOE3               = ".(($revisada == 1) ? $codigo_usuario : "NULL").",
            CODIGOUSUARIOMODIFICA = ".$codigo_usuario.",
            FECHAMODIFICACION     = NOW()
            WHERE CODIGO = ".$codigo_linea."
              AND ESTADO >= 0
              AND TRIM(COALESCE(ALERTA, '')) <> ''";
        if(!mysqli_query($link, $sql))
            {
            error_log("marcar_alerta_revisada_dsft: ".mysqli_error($link));
            return json_encode(array("ERROR" => ($revisada == 1) ? "No se pudo marcar la alerta como revisada" : "No se pudo quitar la revisada de la alerta"));
            }
        if(mysqli_affected_rows($link) <= 0)
            return json_encode(array("ERROR" => "La línea cambió mientras tanto: vuelva a abrir la alerta"));
        $cambio = 1;
        }
    return json_encode(array(
        "OK"       => 1,
        "LINEA"    => $codigo_linea,
        "FACTURA"  => $linea["CODIGOFACTURAFINCA"],
        "REVISADA" => $revisada,
        "CAMBIO"   => $cambio
        ));
    }


// ============================================================================
// LECTOR DE FACTURAS: TEXTO ORDENADO DEL PDF (#088)
// Para las facturas con rejilla de medidas (una columna por medida: 30, 40,
// 50...). El PDF trae texto real y Ghostscript da la posicion de cada letra:
// con eso se calcula, sin IA, en que columna cae cada cantidad, y ese texto se
// le pasa a Haiku junto con el PDF (procesa_factura_final_cli_haiku.php).
//
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 6;
//      Con el interruptor apagado no se llama a ninguna de estas funciones.
//   2. Total: restaurar procesa_factura_final_cli_haiku.php y funciones_v2.php
//      desde la carpeta respaldos_088.
//
// Las diez funciones que siguen (de paginas_posiciones_dsft a
// bloque_texto_pdf_dsft) vienen de prueba_ia_modelos.php, donde se probaron
// con 211 facturas, y estan copiadas letra por letra para que el resultado sea
// identico (por eso conservan su estilo). Lo unico agregado es el tercer
// parametro de texto_ordenado_pdf_dsft, que entrega como numeros lo que ya
// escribia en sus notas.
// ============================================================================

// Convierte la salida de Ghostscript en paginas -> renglones -> tramos (cada tramo con sus letras y posiciones).
function paginas_posiciones_dsft($xml)
    {
    $paginas = array();
    $partes  = explode("<page>", $xml);
    $total   = count($partes);
    for($p=2; $p<=$total; $p++)
        {
        $tramos = array();
        if(preg_match_all('/<span bbox="(-?\d+) (-?\d+) (-?\d+) (-?\d+)"[^>]*>(.*?)<\/span>/s', $partes[$p-1], $m, PREG_SET_ORDER))
            {
            $total_tramos = count($m);
            for($i=1; $i<=$total_tramos; $i++)
                {
                $letras = array();
                $texto  = "";
                if(preg_match_all('/<char bbox="(-?\d+) -?\d+ (-?\d+) -?\d+" c="([^"]*)"\/>/', $m[$i-1][5], $c, PREG_SET_ORDER))
                    {
                    $total_letras = count($c);
                    for($j=1; $j<=$total_letras; $j++)
                        {
                        $letra    = html_entity_decode($c[$j-1][3], ENT_QUOTES | ENT_HTML5, "UTF-8");
                        $letras[] = array("a" => (int)$c[$j-1][1], "b" => (int)$c[$j-1][2], "c" => $letra);
                        $texto   .= $letra;
                        }
                    }
                if(trim($texto) != "")
                    {
                    $nuevo = array("a" => (int)$m[$i-1][1], "y" => (int)$m[$i-1][2], "b" => (int)$m[$i-1][3], "texto" => trim(preg_replace('/\s+/', ' ', $texto)), "letras" => $letras);
                    // Algunos reportes dibujan el mismo texto dos veces en el mismo lugar (efecto negrita): se deja uno solo.
                    $repetido = false;
                    $ya       = count($tramos);
                    for($k=$ya; $k>=1 && $k>$ya-40 && !$repetido; $k--)
                        if($tramos[$k-1]["texto"] == $nuevo["texto"] && abs($tramos[$k-1]["a"] - $nuevo["a"]) <= 1 && abs($tramos[$k-1]["y"] - $nuevo["y"]) <= 1)
                            $repetido = true;
                    if(!$repetido)
                        $tramos[] = $nuevo;
                    }
                }
            }
        // Renglones: tramos con la misma altura (tolerancia de 3 puntos), de arriba abajo.
        usort($tramos, function($x, $y) { return ($x["y"] == $y["y"]) ? ($x["a"] - $y["a"]) : ($x["y"] - $y["y"]); });
        $renglones    = array();
        $total_tramos = count($tramos);
        for($i=1; $i<=$total_tramos; $i++)
            {
            $ultimo = count($renglones);
            if($ultimo > 0 && abs($tramos[$i-1]["y"] - $renglones[$ultimo-1]["y"]) <= 3)
                $renglones[$ultimo-1]["tramos"][] = $tramos[$i-1];
            else
                $renglones[] = array("y" => $tramos[$i-1]["y"], "tramos" => array($tramos[$i-1]));
            }
        $total_renglones = count($renglones);
        for($i=1; $i<=$total_renglones; $i++)
            usort($renglones[$i-1]["tramos"], function($x, $y) { return $x["a"] - $y["a"]; });
        $paginas[] = $renglones;
        }
    return $paginas;
    }

// Numeros enteros de un tramo, cada uno con su posicion (a = borde izquierdo, b = borde derecho).
function numeros_tramo_dsft($tramo)
    {
    $numeros = array();
    $actual  = null;
    $letras  = $tramo["letras"];
    $total   = count($letras);
    for($i=1; $i<=$total; $i++)
        {
        $l = $letras[$i-1];
        if(ctype_digit($l["c"]))
            {
            if($actual === null)
                $actual = array("a" => $l["a"], "b" => $l["b"], "t" => $l["c"]);
            else
                {
                $actual["b"]  = $l["b"];
                $actual["t"] .= $l["c"];
                }
            }
        else if($actual !== null)
            {
            $numeros[] = $actual;
            $actual    = null;
            }
        }
    if($actual !== null)
        $numeros[] = $actual;
    return $numeros;
    }

// Digitos seguidos de un tramo, cada grupo con la posicion de CADA digito (para poder partirlo).
function grupos_digitos_dsft($tramo)
    {
    $grupos = array();
    $actual = array();
    $letras = $tramo["letras"];
    $total  = count($letras);
    for($i=1; $i<=$total; $i++)
        {
        if(ctype_digit($letras[$i-1]["c"]))
            $actual[] = $letras[$i-1];
        else if(count($actual) > 0)
            {
            $grupos[] = $actual;
            $actual   = array();
            }
        }
    if(count($actual) > 0)
        $grupos[] = $actual;
    return $grupos;
    }

// Busca en un renglon el encabezado de medidas: 4 o mas numeros seguidos que suben de 10 en 10 o de 5 en 5 (30 35 40 50 60...).
// Si varias medidas vienen pegadas ("100110120130"), las separa siguiendo la serie.
function encabezado_medidas_dsft($renglon)
    {
    $numeros = array();
    $total   = count($renglon["tramos"]);
    for($i=1; $i<=$total; $i++)
        {
        $grupos  = grupos_digitos_dsft($renglon["tramos"][$i-1]);
        $cuantos = count($grupos);
        for($g=1; $g<=$cuantos; $g++)
            {
            $digitos = $grupos[$g-1];
            $largo   = count($digitos);
            $desde   = 0;
            while($desde < $largo)
                {
                // Lo que se espera a continuacion: la medida anterior + 5 o + 10.
                $ultimo    = count($numeros);
                $esperado5 = ($ultimo > 0) ? (string)((int)$numeros[$ultimo-1]["t"] + 5) : "";
                $esperado  = ($ultimo > 0) ? (string)((int)$numeros[$ultimo-1]["t"] + 10) : "";
                $resto     = "";
                for($d=$desde; $d<$largo; $d++)
                    $resto .= $digitos[$d]["c"];
                $toma = $largo - $desde;
                if($largo - $desde > 3)
                    {
                    if($esperado5 != "" && strpos($resto, $esperado5) === 0)
                        $toma = strlen($esperado5);
                    else if($esperado != "" && strpos($resto, $esperado) === 0)
                        $toma = strlen($esperado);
                    else
                        $toma = ((int)substr($resto, 0, 3) <= 200 && (int)substr($resto, 0, 3) >= 100) ? 3 : 2;
                    }
                $texto = substr($resto, 0, $toma);
                $numeros[] = array("a" => $digitos[$desde]["a"], "b" => $digitos[$desde+$toma-1]["b"], "t" => $texto);
                $desde += $toma;
                }
            }
        }
    $mejor  = array();
    $serie  = array();
    $total  = count($numeros);
    for($i=1; $i<=$total; $i++)
        {
        $valor  = (int)$numeros[$i-1]["t"];
        $sirve  = ($valor >= 20 && $valor <= 200 && $valor % 5 == 0);
        $ultimo = count($serie);
        if($sirve && $ultimo > 0 && ($valor == $serie[$ultimo-1]["cm"] + 10 || $valor == $serie[$ultimo-1]["cm"] + 5))
            $serie[] = array("cm" => $valor, "a" => $numeros[$i-1]["a"], "b" => $numeros[$i-1]["b"]);
        else
            $serie = $sirve ? array(array("cm" => $valor, "a" => $numeros[$i-1]["a"], "b" => $numeros[$i-1]["b"])) : array();
        if(count($serie) > count($mejor))
            $mejor = $serie;
        }
    return (count($mejor) >= 4) ? $mejor : null;
    }

function ancla_dsft($caja, $modo)
    {
    if($modo == "izquierda")
        return (float)$caja["a"];
    if($modo == "derecha")
        return (float)$caja["b"];
    return ($caja["a"] + $caja["b"]) / 2.0;
    }

function mediana_dsft($valores)
    {
    sort($valores);
    $total = count($valores);
    if($total == 0)
        return 0.0;
    return ($total % 2 == 1) ? (float)$valores[($total - 1) / 2] : ($valores[$total / 2 - 1] + $valores[$total / 2]) / 2.0;
    }

// Columna mas cercana a una cantidad, segun el modo de alineacion y el corrimiento habitual.
function columna_cercana_dsft($numero, $columnas, $modo, $corrimiento)
    {
    $mejor  = -1;
    $menor  = 0.0;
    $total  = count($columnas);
    for($i=1; $i<=$total; $i++)
        {
        $distancia = ancla_dsft($numero, $modo) - $corrimiento - ancla_dsft($columnas[$i-1], $modo);
        if($mejor < 0 || abs($distancia) < abs($menor))
            {
            $mejor = $i - 1;
            $menor = $distancia;
            }
        }
    return array("indice" => $mejor, "distancia" => $menor);
    }

// Arma el texto ordenado de todo el PDF. $notas recibe un resumen de lo que se calculo.
function texto_ordenado_pdf_dsft($xml, &$notas, &$medidas = null)
    {
    $notas   = array();
    // #088: los valores de las notas, tambien como numeros (ver el final).
    $medidas = array("PAGINAS" => 0, "CONREJILLA" => 0, "UBICADAS" => 0, "DUDOSAS" => 0, "CONTROL" => false, "PORCENTAJE" => 0.0, "DISPERSION" => 0.0, "PASO" => 0.0);
    $paginas = paginas_posiciones_dsft($xml);
    $total_paginas = count($paginas);
    if($total_paginas == 0)
        return "";

    // 1) Encabezado de medidas de cada pagina (si una pagina no lo trae, vale el de la anterior).
    $rejillas = array();
    $anterior = null;
    for($p=1; $p<=$total_paginas; $p++)
        {
        $rejilla = null;
        $total_renglones = count($paginas[$p-1]);
        for($i=1; $i<=$total_renglones && $rejilla === null; $i++)
            {
            $columnas = encabezado_medidas_dsft($paginas[$p-1][$i-1]);
            if($columnas !== null)
                $rejilla = array("columnas" => $columnas, "renglon" => $i - 1, "propia" => true);
            }
        if($rejilla === null && $anterior !== null)
            $rejilla = array("columnas" => $anterior["columnas"], "renglon" => -1, "propia" => false);
        $rejillas[] = $rejilla;
        if($rejilla !== null)
            $anterior = $rejilla;
        }

    // 2) Cantidades candidatas: tramos solo con enteros, debajo del encabezado y dentro del ancho de la rejilla.
    $candidatas = array();
    for($p=1; $p<=$total_paginas; $p++)
        {
        if($rejillas[$p-1] === null)
            continue;
        $columnas = $rejillas[$p-1]["columnas"];
        $cuantas  = count($columnas);
        $paso     = ($columnas[$cuantas-1]["b"] - $columnas[0]["b"]) / (float)($cuantas - 1);
        $desde    = $columnas[0]["a"] - $paso;
        $hasta    = $columnas[$cuantas-1]["b"] + $paso;
        $total_renglones = count($paginas[$p-1]);
        for($i=$rejillas[$p-1]["renglon"]+2; $i<=$total_renglones; $i++)
            {
            $total_tramos = count($paginas[$p-1][$i-1]["tramos"]);
            for($t=1; $t<=$total_tramos; $t++)
                {
                $tramo = $paginas[$p-1][$i-1]["tramos"][$t-1];
                if(!preg_match('/^[0-9 ]+$/', $tramo["texto"]) || $tramo["a"] < $desde || $tramo["b"] > $hasta)
                    continue;
                $numeros = numeros_tramo_dsft($tramo);
                $cuantos = count($numeros);
                for($n=1; $n<=$cuantos; $n++)
                    if((int)$numeros[$n-1]["t"] > 0)
                        $candidatas[] = array("p" => $p - 1, "i" => $i - 1, "t" => $t - 1, "n" => $n - 1, "a" => $numeros[$n-1]["a"], "b" => $numeros[$n-1]["b"], "valor" => $numeros[$n-1]["t"], "paso" => $paso);
                }
            }
        }

    // 3) Como estan alineados los numeros (izquierda, centro o derecha): el modo en que todos quedan
    //    a la misma distancia de su encabezado. Esa distancia habitual es el "corrimiento".
    $modos    = array("derecha", "centro", "izquierda");
    $modo     = "derecha";
    $corrimiento = 0.0;
    $menor_desorden = -1.0;
    $total_candidatas = count($candidatas);
    for($k=1; $k<=3 && $total_candidatas > 0; $k++)
        {
        $distancias = array();
        for($c=1; $c<=$total_candidatas; $c++)
            {
            $cerca = columna_cercana_dsft($candidatas[$c-1], $rejillas[$candidatas[$c-1]["p"]]["columnas"], $modos[$k-1], 0.0);
            $distancias[] = $cerca["distancia"];
            }
        $mediana  = mediana_dsft($distancias);
        $desorden = 0.0;
        for($c=1; $c<=$total_candidatas; $c++)
            $desorden += abs($distancias[$c-1] - $mediana);
        if($menor_desorden < 0 || $desorden < $menor_desorden)
            {
            $menor_desorden = $desorden;
            $modo           = $modos[$k-1];
            $corrimiento    = $mediana;
            }
        }

    // 4) Medida de cada cantidad. Si queda a mas de un tercio de columna de donde deberia, se marca dudosa.
    $marcas  = array();
    $dudosas = 0;
    $dispersion = 0.0;
    $paso_menor = 0.0;
    for($c=1; $c<=$total_candidatas; $c++)
        {
        $cand     = $candidatas[$c-1];
        $columnas = $rejillas[$cand["p"]]["columnas"];
        $cerca    = columna_cercana_dsft($cand, $columnas, $modo, $corrimiento);
        if(abs($cerca["distancia"]) > $cand["paso"] * 0.5)
            continue;
        if(abs($cerca["distancia"]) > $dispersion)
            $dispersion = abs($cerca["distancia"]);
        if($paso_menor == 0.0 || $cand["paso"] < $paso_menor)
            $paso_menor = $cand["paso"];
        $dudosa = (abs($cerca["distancia"]) > $cand["paso"] / 3.0);
        if($dudosa)
            $dudosas++;
        $clave = $cand["p"]."_".$cand["i"]."_".$cand["t"];
        if(!isset($marcas[$clave]))
            $marcas[$clave] = array();
        $marcas[$clave][] = $columnas[$cerca["indice"]]["cm"]."cm=".$cand["valor"].($dudosa ? "?" : "");
        }

    // 5) Texto final: un renglon por renglon de la pagina, celdas separadas por " | ".
    $texto = "";
    $ubicadas = 0;
    for($p=1; $p<=$total_paginas; $p++)
        {
        $texto .= "=== PAGINA ".$p." ===\n";
        $total_renglones = count($paginas[$p-1]);
        for($i=1; $i<=$total_renglones; $i++)
            {
            $celdas       = array();
            $total_tramos = count($paginas[$p-1][$i-1]["tramos"]);
            for($t=1; $t<=$total_tramos; $t++)
                {
                $clave = ($p - 1)."_".($i - 1)."_".($t - 1);
                if(isset($marcas[$clave]))
                    {
                    $celdas[]  = implode(" ", $marcas[$clave]);
                    $ubicadas += count($marcas[$clave]);
                    }
                else
                    $celdas[] = $paginas[$p-1][$i-1]["tramos"][$t-1]["texto"];
                }
            $texto .= implode(" | ", $celdas)."\n";
            }
        $texto .= "\n";
        }
    $con_rejilla = 0;
    for($p=1; $p<=$total_paginas; $p++)
        if($rejillas[$p-1] !== null)
            $con_rejilla++;
    $notas[] = $total_paginas." página(s), ".$con_rejilla." con rejilla de medidas";
    if($con_rejilla > 0)
        $notas[] = $ubicadas." cantidades ubicadas por posición (alineación: ".$modo.", corrimiento ".round($corrimiento, 1)." pt), ".$dudosas." dudosas";
    // TOPE DE DESFASE: el control de la suma no revisa la columna. Si el corrimiento entre los numeros y su
    // encabezado pasa del 40 % del ancho de la columna, o los numeros no estan parejos (mas de 4 pt), no es confiable.
    if($con_rejilla > 0 && $ubicadas > 0 && $paso_menor > 0)
        {
        $porcentaje = abs($corrimiento) / $paso_menor * 100.0;
        $pasa       = ($porcentaje <= 40.0 && $dispersion <= 4.0 && $dudosas == 0);
        $notas[]    = "desfase ".round($porcentaje)." % del ancho de columna (".round($paso_menor, 1)." pt), dispersión ".round($dispersion, 1)." pt: ".($pasa ? "DESFASE OK" : "DESFASE FUERA DE TOPE");
        }
    // #088: lo mismo que dicen las notas, como numeros, para los controles de
    // prepara_texto_ordenado_dsft. No cambia el calculo ni el texto.
    $medidas["PAGINAS"]    = $total_paginas;
    $medidas["CONREJILLA"] = $con_rejilla;
    $medidas["UBICADAS"]   = $ubicadas;
    $medidas["DUDOSAS"]    = $dudosas;
    $medidas["DISPERSION"] = $dispersion;
    $medidas["PASO"]       = $paso_menor;
    if($con_rejilla > 0 && $ubicadas > 0 && $paso_menor > 0)
        {
        $medidas["CONTROL"]    = true;
        $medidas["PORCENTAJE"] = abs($corrimiento) / $paso_menor * 100.0;
        }
    return $texto;
    }

// Renglones de flor de la FACTURA ORIGINAL, sacados del texto ordenado del propio PDF (sin IA).
// Un renglon de flor = una sola cantidad con medida ("80cm=16") seguida de tallos, precio y total.
// Es la referencia contra la que se compara cada modelo. El rango de cajas "2-3" queda en la caja 2.
function lineas_factura_original_dsft($texto_ordenado)
    {
    $lineas    = array();
    $renglones = explode("\n", (string)$texto_ordenado);
    $total     = count($renglones);
    for($i=1; $i<=$total; $i++)
        {
        $celdas  = explode(" | ", trim($renglones[$i-1]));
        $cuantas = count($celdas);
        $marca   = -1;
        $marcas  = 0;
        for($c=1; $c<=$cuantas; $c++)
            if(preg_match('/^\d+cm=\d+\??$/', trim($celdas[$c-1])))
                {
                $marcas++;
                $marca = $c - 1;
                }
            else if(strpos($celdas[$c-1], "cm=") !== false)
                $marcas += 2;
        if($marcas != 1)
            continue;
        $numeros = array();
        // A veces dos numeros vecinos llegan en la misma celda ("0.30 1,440.00"): se separan por espacios.
        $sueltos = preg_split('/\s+/', trim(implode(" ", array_slice($celdas, $marca + 1))));
        $total_sueltos = count($sueltos);
        for($c=1; $c<=$total_sueltos; $c++)
            {
            $valor = str_replace(",", "", $sueltos[$c-1]);
            if(is_numeric($valor))
                $numeros[] = (float)$valor;
            }
        if(count($numeros) < 3)
            continue;
        preg_match('/^(\d+)cm=(\d+)/', trim($celdas[$marca]), $m);
        $caja     = null;
        $tipo     = null;
        $txr      = null;
        $variedad = "";
        for($c=1; $c<=$marca; $c++)
            {
            $celda = trim($celdas[$c-1]);
            if($c == 1 && preg_match('/^(\d+)(\s*-\s*\d+)?$/', $celda, $mc))
                $caja = (int)$mc[1];
            else if(preg_match('/^(\d+)\s*X$/i', $celda, $mx))
                $txr = (int)$mx[1];
            else if(preg_match('/^X$/i', $celda))
                continue;
            else if(preg_match('/^([FHQEO]B\d*|QUA|HALF|FULL|QUARTER)$/i', $celda))
                $tipo = strtoupper($celda);
            else if(preg_match('/^\d+$/', $celda))
                $txr = (int)$celda;
            else if(!preg_match('/^[\d.,]+$/', $celda))
                $variedad .= ($variedad == "" ? "" : " ").$celda;
            }
        if(preg_match('/^([FHQEO]B\d*|QUA)\s+(.+)$/', $variedad, $mt))
            {
            $tipo     = $mt[1];
            $variedad = $mt[2];
            }
        $cantidad = count($numeros);
        $lineas[] = array("CAJA" => $caja, "TIPO" => $tipo, "PRODUCTO" => null, "VARIEDAD" => $variedad, "LARGO" => (int)$m[1], "TXR" => $txr, "RAMOS" => (int)$m[2],
                          "TALLOS" => $numeros[$cantidad-3], "PRECIO" => $numeros[$cantidad-2], "TOTAL" => $numeros[$cantidad-1], "ALERTA" => null);
        }
    return $lineas;
    }

function bloque_texto_pdf_dsft($texto_pdf)
    {
    return "TEXTO DEL PDF. Es el texto que el propio archivo trae por dentro (no es OCR), asi que los numeros son exactos: usalo como fuente principal. "
         . "Cada renglon del texto es un renglon de la pagina y las celdas van separadas por \" | \". "
         . "En las tablas con una columna por medida (30, 40, 50, 60, 70, 80, 90...), la cantidad de cada fila ya viene con su medida, calculada con la posicion exacta del numero en la pagina: "
         . "\"80cm=16\" significa 16 en la columna de 80 cm. Usa esa medida tal cual, sin cambiarla ni moverla a la columna vecina. "
         . "Si una cantidad trae un signo de pregunta (\"80cm=16?\"), la posicion era dudosa: usa esa medida y pon una ALERTA en esa linea. "
         . "Un renglon con varias cantidades con medida y sin variedad es la fila de totales por columna: no es una linea de la factura. "
         . "CADA RENGLON DE FLOR DEL TEXTO ES EXACTAMENTE UNA LINEA DEL JSON: no repitas, no repartas y no juntes renglones. "
         . "Si el numero de caja viene como rango (por ejemplo \"2-3\" o \"14-17\"), ese renglon sigue siendo UNA sola linea: va una sola vez, en la caja del PRIMER numero del rango (2 o 14), con sus ramos, tallos y total completos, tal como estan escritos; no crees lineas para las otras cajas del rango. "
         . "Varios renglones seguidos con el mismo numero o el mismo rango de caja van todos en esa misma caja. "
         . "Copia cada variedad letra por letra, sin corregir la ortografia (MONDIAL es MONDIAL). "
         . "Copia tallos, precio y total de cada renglon tal como estan: no los recalcules.\n\n"
         . "INICIO DEL TEXTO DEL PDF\n".$texto_pdf."\nFIN DEL TEXTO DEL PDF";
    }

// "4-11" -> array("RANGO" => "4-11", "CAJAS" => 8). Solo si es un rango
// valido: dos enteros, el segundo mayor que el primero y no mas de 60 cajas.
// Si no, null.
function rango_cajas_dsft($texto)
    {
    if(!preg_match('/^(\d+)\s*-\s*(\d+)$/', trim((string)$texto), $partes))
        return null;
    $primera = (int)$partes[1];
    $ultima  = (int)$partes[2];
    $cajas   = $ultima - $primera + 1;
    if($ultima <= $primera || $cajas > 60)
        return null;
    return array("RANGO" => $primera."-".$ultima, "CAJAS" => $cajas);
    }

// Prepara el texto ordenado de un PDF y decide si se puede usar. Devuelve:
//   USAR      true solo si pasan LOS CUATRO controles.
//   MOTIVO    por que no se usa (vacio si se usa).
//   TEXTO     el texto ordenado (texto_ordenado_pdf_dsft).
//   RENGLONES los renglones de flor (lineas_factura_original_dsft), cada uno
//             ademas con RANGO: el rango de cajas tal como viene ("4-11") o null.
//   NOTAS     lo que se calculo, para el log.
// Controles: 1) hay rejilla y al menos un renglon de flor; 2) ninguna cantidad
// dudosa; 3) desfase dentro de tope (corrimiento hasta el 40 % del ancho de
// columna y dispersion hasta 4 puntos); 4) la suma del total de los renglones
// esta impresa en la factura, en un renglon que no es de flor.
// Cualquier error interno es USAR = false: nunca un fatal.
function prepara_texto_ordenado_dsft($pdf_binario)
    {
    $respuesta = array("USAR" => false, "MOTIVO" => "", "TEXTO" => "", "RENGLONES" => array(), "NOTAS" => array());
    $temporal  = "";
    $archivo   = "";
    try
        {
        $apagadas = array_map("trim", explode(",", (string)ini_get("disable_functions")));
        if(!function_exists("shell_exec") || in_array("shell_exec", $apagadas, true))
            {
            $respuesta["MOTIVO"] = "shell_exec no está disponible";
            return $respuesta;
            }
        // DSFT_GS_PRUEBA solo existe en las pruebas locales (otro Ghostscript).
        $ruta_gs  = defined("DSFT_GS_PRUEBA") ? (string)DSFT_GS_PRUEBA : "/bin/gs";
        $temporal = (string)@tempnam("/tmp", "dsft_gs_");
        if($temporal == "")
            {
            $respuesta["MOTIVO"] = "No se pudo crear el archivo temporal del PDF";
            return $respuesta;
            }
        $archivo = $temporal.".pdf";
        if(@file_put_contents($archivo, (string)$pdf_binario) === false)
            {
            @unlink($temporal);
            @unlink($archivo);
            $respuesta["MOTIVO"] = "No se pudo guardar el PDF en un archivo temporal";
            return $respuesta;
            }
        $xml = (string)@shell_exec(escapeshellarg($ruta_gs)." -q -dNOPAUSE -dBATCH -sDEVICE=txtwrite -dTextFormat=1 -sOutputFile=- ".escapeshellarg($archivo)." 2>/dev/null");
        @unlink($temporal);
        @unlink($archivo);
        $temporal = "";
        $archivo  = "";
        if(strpos($xml, "<span") === false)
            {
            // Si Ghostscript existe se pregunta por la shell: is_file dejaria un
            // aviso si el servidor limita las carpetas de PHP (open_basedir).
            $existe_gs = (trim((string)@shell_exec("[ -x ".escapeshellarg($ruta_gs)." ] && echo SI 2>/dev/null")) == "SI");
            $respuesta["MOTIVO"] = $existe_gs ? "El PDF no trae texto con posiciones (escaneado o sin texto)" : "No existe Ghostscript (".$ruta_gs.")";
            return $respuesta;
            }
        if(function_exists("mb_check_encoding") && !mb_check_encoding($xml, "UTF-8"))
            $xml = mb_convert_encoding($xml, "UTF-8", "ISO-8859-1");

        $notas     = array();
        $medidas   = array();
        $texto     = texto_ordenado_pdf_dsft($xml, $notas, $medidas);
        $renglones = lineas_factura_original_dsft($texto);
        $respuesta["TEXTO"] = $texto;
        $respuesta["NOTAS"] = $notas;

        // Renglon por renglon: cuales son de flor (para el rango de cajas) y
        // cuales no (ahi se busca la suma impresa).
        $lineas_texto  = explode("\n", (string)$texto);
        $total_lineas  = count($lineas_texto);
        $rangos        = array();
        $otros         = array();
        for($i=1; $i<=$total_lineas; $i++)
            {
            if(count(lineas_factura_original_dsft($lineas_texto[$i-1])) == 1)
                {
                $celdas   = explode(" | ", trim($lineas_texto[$i-1]));
                $rango    = rango_cajas_dsft($celdas[0]);
                $rangos[] = ($rango === null) ? null : $rango["RANGO"];
                }
            else
                $otros[] = $lineas_texto[$i-1];
            }
        $total_renglones = count($renglones);
        if(count($rangos) != $total_renglones)
            {
            $respuesta["MOTIVO"] = "Error interno: los renglones de flor no coinciden (".count($rangos)." y ".$total_renglones.")";
            return $respuesta;
            }
        $suma = 0.0;
        for($i=1; $i<=$total_renglones; $i++)
            {
            $renglones[$i-1]["RANGO"] = ($renglones[$i-1]["CAJA"] === null) ? null : $rangos[$i-1];
            $suma += (float)$renglones[$i-1]["TOTAL"];
            }
        $respuesta["RENGLONES"] = $renglones;

        $fallas = array();
        // Control 1: rejilla y al menos un renglon de flor.
        if((int)$medidas["CONREJILLA"] == 0)
            $fallas[] = "control 1: el PDF no tiene rejilla de medidas";
        else if($total_renglones == 0)
            $fallas[] = "control 1: no hay ningún renglón de flor";
        // Control 2: ninguna cantidad dudosa.
        if((int)$medidas["DUDOSAS"] > 0 || preg_match('/\d+cm=\d+\?/', $texto))
            $fallas[] = "control 2: ".(((int)$medidas["DUDOSAS"] == 1) ? "1 cantidad dudosa" : (int)$medidas["DUDOSAS"]." cantidades dudosas");
        // Control 3: desfase dentro de tope.
        if($medidas["CONTROL"])
            {
            if((float)$medidas["PORCENTAJE"] > 40.0)
                $fallas[] = "control 3: desfase ".round((float)$medidas["PORCENTAJE"])." % del ancho de columna (tope 40 %)";
            if((float)$medidas["DISPERSION"] > 4.0)
                $fallas[] = "control 3: dispersión ".round((float)$medidas["DISPERSION"], 1)." pt (tope 4 pt)";
            }
        else if((int)$medidas["CONREJILLA"] > 0 && $total_renglones > 0)
            $fallas[] = "control 3: no se pudo medir el desfase";
        // Control 4: la suma de los renglones esta impresa en la factura, con
        // dos decimales, con o sin separador de miles, como numero suelto.
        if($total_renglones > 0)
            {
            $con_miles   = number_format($suma, 2, ".", ",");
            $sin_miles   = number_format($suma, 2, ".", "");
            $patron      = '/(?<![0-9.,])(?:'.preg_quote($con_miles, '/').'|'.preg_quote($sin_miles, '/').')(?![0-9.,])/';
            $impresa     = false;
            $total_otros = count($otros);
            for($i=1; $i<=$total_otros && !$impresa; $i++)
                {
                if(preg_match($patron, $otros[$i-1]))
                    $impresa = true;
                }
            $respuesta["NOTAS"][] = $total_renglones." renglón(es) de flor, suma ".$con_miles.($impresa ? " (impresa en la factura)" : " (NO está impresa en la factura)");
            if(!$impresa)
                $fallas[] = "control 4: la suma de los renglones (".$con_miles.") no aparece impresa en la factura";
            }
        if(count($fallas) > 0)
            {
            $respuesta["MOTIVO"] = implode("; ", $fallas);
            return $respuesta;
            }
        $respuesta["USAR"] = true;
        return $respuesta;
        }
    catch(Exception $error)
        {
        $mensaje = $error->getMessage();
        }
    catch(Throwable $error)
        {
        $mensaje = $error->getMessage();
        }
    if($temporal != "")
        @unlink($temporal);
    if($archivo != "")
        @unlink($archivo);
    $respuesta["USAR"]   = false;
    $respuesta["MOTIVO"] = "Error interno: ".$mensaje;
    return $respuesta;
    }

// Variedad para comparar: en mayusculas y solo con letras y numeros (los
// guiones, apostrofos y espacios no cuentan): "X-PRESSION" = "XPRESSION".
function variedad_comparable_dsft($variedad)
    {
    $variedad = function_exists("mb_strtoupper") ? mb_strtoupper((string)$variedad, "UTF-8") : strtoupper((string)$variedad);
    $limpia   = @preg_replace('/[^\p{L}\p{N}]+/u', '', $variedad);
    if($limpia === null)
        $limpia = (string)preg_replace('/[^A-Z0-9]+/', '', $variedad);
    return $limpia;
    }

// Los cinco valores que deben ser iguales entre una linea de Haiku y un
// renglon del PDF, como texto comparable: LARGO, RAMOS, TALLOS, PRECIO
// UNITARIO (4 decimales) y PRECIO TOTAL (2 decimales). Devuelve "" si falta
// alguno o no es numero.
function clave_lectura_dsft($largo, $ramos, $tallos, $precio, $total)
    {
    $valores = array($largo, $ramos, $tallos, $precio, $total);
    for($i=1; $i<=5; $i++)
        {
        if($valores[$i-1] === null || $valores[$i-1] === "" || !is_numeric($valores[$i-1]))
            return "";
        }
    return number_format((float)$largo, 2, ".", "")."|".number_format((float)$ramos, 2, ".", "")."|".number_format((float)$tallos, 2, ".", "")
        ."|".number_format((float)$precio, 4, ".", "")."|".number_format((float)$total, 2, ".", "");
    }

// Compara lo que devolvio Haiku con los renglones del PDF (los RENGLONES de
// prepara_texto_ordenado_dsft) y, si coincide, arma de nuevo CAJAS con el
// numero de caja del PDF. Devuelve array("PASA", "MOTIVO", "JSON", "REPETIDAS").
// - Cada renglon del PDF debe tener su linea de Haiku, una sola vez: cada linea
//   de Haiku se empareja con un renglon sin usar de iguales LARGO, RAMOS,
//   TALLOS_TOTAL, PRECIO_UNITARIO y PRECIO_TOTAL (si hay varios, el de la
//   misma variedad; si no, el primero sin usar).
// - #088 c1: si Haiku devuelve MAS lineas que renglones, las de sobra solo se
//   aceptan si cada una es repeticion exacta de una linea que queda (mismos
//   cinco numeros y misma variedad comparable) y no pasan del tope: el 10 % de
//   los renglones, con un minimo de 2 permitidas. Se descartan antes de
//   emparejar (nunca entran en CAJAS) y REPETIDAS trae un texto por cada una,
//   para el log. Con la misma cantidad de lineas todo corre como antes.
// - CAJAS se arma en el orden del PDF: cada renglon lleva el contenido de su
//   linea de Haiku sin cambios; NUMERO_CAJA es el del renglon (el primero del
//   rango), o el del renglon anterior si no trae; TIPO_CAJA, el del renglon o
//   el de la caja de Haiku donde estaba la linea. Con un rango valido la caja
//   lleva ademas RANGO ("4-11") y CAJAS_RANGO (8).
// - Lo demas del JSON (CABECERA, LOGISTICA, RESUMEN_EMPAQUE...) no se toca.
function verifica_lectura_texto_ordenado_dsft($json, $renglones)
    {
    $respuesta = array("PASA" => false, "MOTIVO" => "", "JSON" => null, "REPETIDAS" => array());
    try
        {
        if(!is_array($json) || !isset($json["CAJAS"]) || !is_array($json["CAJAS"]))
            {
            $respuesta["MOTIVO"] = "la respuesta no trae CAJAS";
            return $respuesta;
            }
        if(!is_array($renglones))
            $renglones = array();
        // Renglones completos: lo que no venga queda en null.
        $renglones       = array_values($renglones);
        $campos_renglon  = array("CAJA", "TIPO", "VARIEDAD", "LARGO", "RAMOS", "TALLOS", "PRECIO", "TOTAL", "RANGO");
        $total_renglones = count($renglones);
        for($i=1; $i<=$total_renglones; $i++)
            {
            if(!is_array($renglones[$i-1]))
                $renglones[$i-1] = array();
            for($j=1; $j<=9; $j++)
                {
                if(!isset($renglones[$i-1][$campos_renglon[$j-1]]))
                    $renglones[$i-1][$campos_renglon[$j-1]] = null;
                }
            }
        // Lineas de Haiku, en orden, cada una con el tipo de su caja.
        $lineas      = array();
        $cajas_haiku = array_values($json["CAJAS"]);
        $total_cajas = count($cajas_haiku);
        for($i=1; $i<=$total_cajas; $i++)
            {
            $caja      = $cajas_haiku[$i-1];
            $contenido = (is_array($caja) && isset($caja["CONTENIDO"]) && is_array($caja["CONTENIDO"])) ? array_values($caja["CONTENIDO"]) : array();
            $cuantas   = count($contenido);
            for($j=1; $j<=$cuantas; $j++)
                $lineas[] = array("LINEA" => $contenido[$j-1], "TIPO" => (is_array($caja) && isset($caja["TIPO_CAJA"])) ? $caja["TIPO_CAJA"] : null);
            }
        $total_lineas    = count($lineas);
        $total_renglones = count($renglones);
        // #088 c1: ya no se exige la misma cantidad. Con lineas de menos falta
        // algun renglon y no pasa, como siempre; con lineas de mas, abajo se ve
        // si las de sobra son repeticiones.
        if($total_lineas < $total_renglones || ($total_renglones == 0 && $total_lineas != 0))
            {
            $respuesta["MOTIVO"] = "Haiku devolvió ".$total_lineas." línea(s) y el PDF tiene ".$total_renglones." renglón(es) de flor";
            return $respuesta;
            }
        if($total_renglones == 0)
            {
            $respuesta["MOTIVO"] = "no hay renglones de flor para comparar";
            return $respuesta;
            }
        // Emparejar cada linea de Haiku con un renglon sin usar.
        $claves  = array();
        $usado   = array();
        $de_quien = array();
        for($i=1; $i<=$total_renglones; $i++)
            {
            $r          = $renglones[$i-1];
            $claves[$i] = clave_lectura_dsft($r["LARGO"], $r["RAMOS"], $r["TALLOS"], $r["PRECIO"], $r["TOTAL"]);
            $usado[$i]  = false;
            }
        // #088 c1: lineas de sobra. Solo se mira cuando Haiku devolvio mas
        // lineas que renglones (antes eso no pasaba nunca la verificacion).
        // $descartada[i] = true: la linea i es una repeticion y no se empareja.
        $descartada = array();
        $repetidas  = array();
        if($total_lineas > $total_renglones)
            {
            // Cuantos renglones tiene el PDF de cada clave (los cinco numeros)
            // y de cada clave con su variedad.
            $renglones_clave    = array();
            $renglones_variedad = array();
            for($k=1; $k<=$total_renglones; $k++)
                {
                $marca = $claves[$k]."|".variedad_comparable_dsft($renglones[$k-1]["VARIEDAD"]);
                $renglones_clave[$claves[$k]] = isset($renglones_clave[$claves[$k]]) ? $renglones_clave[$claves[$k]] + 1 : 1;
                $renglones_variedad[$marca]   = isset($renglones_variedad[$marca]) ? $renglones_variedad[$marca] + 1 : 1;
                }
            // Lo mismo de las lineas de Haiku. Una linea cuyos numeros no estan
            // en ningun renglon no es una repeticion: no pasa.
            $claves_lineas = array();
            $marcas_lineas = array();
            $textos_lineas = array();
            $lineas_clave  = array();
            for($i=1; $i<=$total_lineas; $i++)
                {
                $L     = is_array($lineas[$i-1]["LINEA"]) ? $lineas[$i-1]["LINEA"] : array();
                $clave = clave_lectura_dsft(isset($L["LARGO"]) ? $L["LARGO"] : null, isset($L["RAMOS"]) ? $L["RAMOS"] : null, isset($L["TALLOS_TOTAL"]) ? $L["TALLOS_TOTAL"] : null,
                    isset($L["PRECIO_UNITARIO"]) ? $L["PRECIO_UNITARIO"] : null, isset($L["PRECIO_TOTAL"]) ? $L["PRECIO_TOTAL"] : null);
                $textos_lineas[$i] = ((isset($L["VARIEDAD"]) && !is_array($L["VARIEDAD"])) ? (string)$L["VARIEDAD"] : "?").", medida ".((isset($L["LARGO"]) && !is_array($L["LARGO"])) ? (string)$L["LARGO"] : "?")
                    .", ramos ".((isset($L["RAMOS"]) && !is_array($L["RAMOS"])) ? (string)$L["RAMOS"] : "?").", total ".((isset($L["PRECIO_TOTAL"]) && !is_array($L["PRECIO_TOTAL"])) ? (string)$L["PRECIO_TOTAL"] : "?");
                if($clave == "" || !isset($renglones_clave[$clave]))
                    {
                    $respuesta["MOTIVO"] = "la línea ".$i." de Haiku (".$textos_lineas[$i].") no coincide con ningún renglón del PDF";
                    return $respuesta;
                    }
                $claves_lineas[$i]    = $clave;
                $marcas_lineas[$i]    = $clave."|".variedad_comparable_dsft((isset($L["VARIEDAD"]) && !is_array($L["VARIEDAD"])) ? $L["VARIEDAD"] : "");
                $lineas_clave[$clave] = isset($lineas_clave[$clave]) ? $lineas_clave[$clave] + 1 : 1;
                }
            // Cada renglon debe tener su linea: si de una clave hay menos lineas
            // que renglones, falta un renglon.
            for($k=1; $k<=$total_renglones; $k++)
                {
                if($claves[$k] == "" || !isset($lineas_clave[$claves[$k]]) || $lineas_clave[$claves[$k]] < $renglones_clave[$claves[$k]])
                    {
                    $r = $renglones[$k-1];
                    $respuesta["MOTIVO"] = "el renglón ".$k." del PDF (".(is_scalar($r["VARIEDAD"]) ? (string)$r["VARIEDAD"] : "?").", medida ".(is_scalar($r["LARGO"]) ? (string)$r["LARGO"] : "?")
                        .", ramos ".(is_scalar($r["RAMOS"]) ? (string)$r["RAMOS"] : "?").", total ".(is_scalar($r["TOTAL"]) ? (string)$r["TOTAL"] : "?").") no tiene su línea en la respuesta de Haiku";
                    return $respuesta;
                    }
                }
            // De cada clave sobran (lineas - renglones). En el orden de Haiku,
            // de cada variedad quedan las primeras: tantas como renglones de
            // esa variedad tiene el PDF, y al menos una. Las siguientes son
            // repeticiones exactas de una que queda y se descartan mientras
            // sobren lineas de esa clave.
            $vistas = array();
            for($i=1; $i<=$total_lineas; $i++)
                {
                $clave = $claves_lineas[$i];
                $marca = $marcas_lineas[$i];
                $vistas[$marca] = isset($vistas[$marca]) ? $vistas[$marca] + 1 : 1;
                $quedan = isset($renglones_variedad[$marca]) ? $renglones_variedad[$marca] : 1;
                if($vistas[$marca] > $quedan && $lineas_clave[$clave] > $renglones_clave[$clave])
                    {
                    $descartada[$i] = true;
                    $lineas_clave[$clave]--;
                    $repetidas[] = "línea repetida descartada: ".$textos_lineas[$i];
                    }
                }
            // Si de alguna clave todavia sobran lineas, la de sobra no es una
            // repeticion exacta (es otra variedad con los mismos numeros): no
            // pasa. Se nombra la ultima linea de esa clave cuya variedad no
            // esta en el PDF.
            $sobra = 0;
            for($i=1; $i<=$total_lineas; $i++)
                {
                if(!isset($descartada[$i]) && $lineas_clave[$claves_lineas[$i]] > $renglones_clave[$claves_lineas[$i]] && !isset($renglones_variedad[$marcas_lineas[$i]]))
                    $sobra = $i;
                }
            if($sobra > 0)
                {
                $respuesta["MOTIVO"] = "sobra la línea ".$sobra." de Haiku (".$textos_lineas[$sobra]."): tiene los números de un renglón del PDF, pero no es repetición exacta de otra línea";
                return $respuesta;
                }
            // Tope: una respuesta con muchas repeticiones no es confiable.
            $tope_repetidas = max(2, (int)floor($total_renglones / 10));
            if(count($repetidas) > $tope_repetidas)
                {
                $respuesta["MOTIVO"] = "Haiku repitió ".count($repetidas)." línea(s) y se permiten hasta ".$tope_repetidas." (el 10 % de los ".$total_renglones." renglones del PDF, mínimo 2)";
                return $respuesta;
                }
            }
        for($i=1; $i<=$total_lineas; $i++)
            {
            // #088 c1: una linea repetida ya descartada no se empareja.
            if(isset($descartada[$i]))
                continue;
            $L     = is_array($lineas[$i-1]["LINEA"]) ? $lineas[$i-1]["LINEA"] : array();
            $clave = clave_lectura_dsft(isset($L["LARGO"]) ? $L["LARGO"] : null, isset($L["RAMOS"]) ? $L["RAMOS"] : null, isset($L["TALLOS_TOTAL"]) ? $L["TALLOS_TOTAL"] : null,
                isset($L["PRECIO_UNITARIO"]) ? $L["PRECIO_UNITARIO"] : null, isset($L["PRECIO_TOTAL"]) ? $L["PRECIO_TOTAL"] : null);
            $variedad = variedad_comparable_dsft(isset($L["VARIEDAD"]) ? $L["VARIEDAD"] : "");
            $primero  = 0;
            $igual    = 0;
            for($k=1; $k<=$total_renglones && $igual == 0; $k++)
                {
                if($usado[$k] || $clave == "" || $claves[$k] != $clave)
                    continue;
                if($primero == 0)
                    $primero = $k;
                if(variedad_comparable_dsft($renglones[$k-1]["VARIEDAD"]) == $variedad)
                    $igual = $k;
                }
            $elegido = ($igual > 0) ? $igual : $primero;
            if($elegido == 0)
                {
                $respuesta["MOTIVO"] = "la línea ".$i." de Haiku (".(isset($L["VARIEDAD"]) ? (string)$L["VARIEDAD"] : "?").", medida ".(isset($L["LARGO"]) ? (string)$L["LARGO"] : "?")
                    .", ramos ".(isset($L["RAMOS"]) ? (string)$L["RAMOS"] : "?").", total ".(isset($L["PRECIO_TOTAL"]) ? (string)$L["PRECIO_TOTAL"] : "?").") no coincide con ningún renglón del PDF";
                return $respuesta;
                }
            $usado[$elegido]    = true;
            $de_quien[$elegido] = $i;
            }
        // Armar CAJAS en el orden del PDF, con el numero de caja del PDF.
        $cajas    = array();
        $posicion = array();
        $anterior = null;
        for($k=1; $k<=$total_renglones; $k++)
            {
            $r      = $renglones[$k-1];
            $numero = ($r["CAJA"] !== null) ? (int)$r["CAJA"] : $anterior;
            if($numero === null)
                {
                $respuesta["MOTIVO"] = "el primer renglón del PDF no trae número de caja";
                return $respuesta;
                }
            $anterior = $numero;
            $linea    = $lineas[$de_quien[$k]-1];
            $tipo     = ($r["TIPO"] !== null && $r["TIPO"] !== "") ? $r["TIPO"] : $linea["TIPO"];
            if(!isset($posicion[$numero]))
                {
                $cajas[]           = array("NUMERO_CAJA" => $numero, "TIPO_CAJA" => $tipo, "CONTENIDO" => array());
                $posicion[$numero] = count($cajas);
                }
            $p = $posicion[$numero];
            if(($cajas[$p-1]["TIPO_CAJA"] === null || $cajas[$p-1]["TIPO_CAJA"] === "") && $tipo !== null && $tipo !== "")
                $cajas[$p-1]["TIPO_CAJA"] = $tipo;
            $cajas[$p-1]["CONTENIDO"][] = $linea["LINEA"];
            // Tamano del rango: solo si el renglon lo trae y es valido; vale el
            // del primer renglon de la caja que lo traiga.
            if(!isset($cajas[$p-1]["CAJAS_RANGO"]) && $r["CAJA"] !== null && isset($r["RANGO"]) && $r["RANGO"] !== null)
                {
                $rango = rango_cajas_dsft($r["RANGO"]);
                if($rango !== null)
                    {
                    $cajas[$p-1]["RANGO"]       = $rango["RANGO"];
                    $cajas[$p-1]["CAJAS_RANGO"] = $rango["CAJAS"];
                    }
                }
            }
        $json["CAJAS"]          = $cajas;
        $respuesta["PASA"]      = true;
        $respuesta["JSON"]      = $json;
        $respuesta["REPETIDAS"] = $repetidas;
        return $respuesta;
        }
    catch(Exception $error)
        {
        $mensaje = $error->getMessage();
        }
    catch(Throwable $error)
        {
        $mensaje = $error->getMessage();
        }
    $respuesta["PASA"]   = false;
    $respuesta["MOTIVO"] = "error interno al verificar: ".$mensaje;
    return $respuesta;
    }


// ============================================================================
// CAJAS DE UN RANGO (#089)
// La finca escribe "4-11 | MIX COLOR | 192 ramos...": ocho cajas iguales en un
// renglon. Se guarda como UNA linea en la caja 4 (sin partirla ni repetirla) y
// el lector deja en sus lineas CAMPOE4 = 8 (cuantas cajas son) y CAMPOC4 =
// "4-11" (#088). Aqui esta lo que hace falta para CONTARLA como 8 cajas en
// todos lados: el FB, los conteos de cajas (entregas, guias, pendientes) y las
// piezas. Los tallos, ramos, precios y totales de la linea no cambian.
// Con CAMPOE4 vacio, 0 o 1 todo cuenta exactamente como antes.
// ============================================================================

// LA REGLA, en un solo lugar: cuantas cajas fisicas vale una caja, segun el
// CAMPOE4 de su primera linea viva. Devuelve la expresion SQL sobre el alias de
// esa primera linea (el que deja sql_union_cajas_fisicas_dsft: "pcf"). Vale N
// si CAMPOE4 es un entero de 2 a 60 (el tope del lector) y 1 en cualquier otro
// caso.
function sql_cajas_fisicas_dsft($alias = "pcf")
    {
    return "(CASE WHEN ".$alias.".CAMPOE4 BETWEEN 2 AND 60 THEN ".$alias.".CAMPOE4 ELSE 1 END)";
    }

// Una fila por cada caja numerada que tiene algun rango, con el CAMPOE4 y el
// CAMPOC4 de su PRIMERA linea viva (por INDICELINEA y CODIGO, la misma que
// lleva el FB en la grilla): es la que manda aunque las lineas de la caja
// tengan valores distintos. Las cajas sin ningun rango no salen (valen 1).
// Se limita a las facturas que interesan con $nivel ("factura" o
// "consolidado") y $codigos (un codigo o varios separados por comas): es una
// sola pasada por las lineas de esas facturas, asi que no depende de que la
// tabla tenga indices. Sin $nivel recorre todas las facturas.
function sql_primeras_lineas_cajas_dsft($nivel = "", $codigos = "")
    {
    $codigos = preg_replace('/[^0-9,]/', '', (string)$codigos);
    $codigos = trim((string)$codigos, ",");
    if($codigos == "")
        $codigos = "0";
    $filtro = "";
    if($nivel == "factura")
        $filtro = " AND pl.CODIGOFACTURAFINCA IN (".$codigos.")";
    else if($nivel == "consolidado")
        $filtro = " AND pl.CODIGOFACTURAFINCA IN (SELECT fp.CODIGO FROM factura_finca fp WHERE fp.CODIGOCONSOLIDADO IN (".$codigos."))";
    return "SELECT pl.CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
                          pl.NUMEROCAJA AS NUMEROCAJA,
                          CAST(SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(pl.CAMPOE4, 0) ORDER BY pl.INDICELINEA, pl.CODIGO SEPARATOR ','), ',', 1) AS UNSIGNED) AS CAMPOE4,
                          SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(pl.CAMPOC4, '') ORDER BY pl.INDICELINEA, pl.CODIGO SEPARATOR '|'), '|', 1) AS CAMPOC4
                   FROM detalle_factura_finca pl
                   WHERE pl.ESTADO >= 0
                     AND pl.NUMEROCAJA > 0".$filtro."
                   GROUP BY pl.CODIGOFACTURAFINCA, pl.NUMEROCAJA
                   HAVING MAX(COALESCE(pl.CAMPOE4, 0)) > 1";
    }

// Los JOIN para aplicar la regla en una consulta que recorre lineas de
// detalle_factura_finca con el alias $alias. $nivel y $codigos dicen que
// facturas interesan (ver sql_primeras_lineas_cajas_dsft).
// - Sin $con_numeros: "pcf", la primera linea de la caja de cada linea (NULL
//   si la caja no tiene rango o la linea no tiene numero de caja). Se lee con
//   sql_cajas_fisicas_dsft("pcf")." AS CAJASFISICAS" y pcf.CAMPOC4.
// - Con $con_numeros (para los conteos): "kcf", una fila por cada caja fisica
//   de las cajas con rango (K de 1 a N); las demas cajas no tienen fila. Un
//   conteo COUNT(DISTINCT factura, caja) pasa a ser
//   COUNT(DISTINCT factura, caja, COALESCE(kcf.K, 1)) y una caja con rango
//   suma N. Todo lo demas de la consulta debe contar con DISTINCT (las lineas
//   de una caja con rango se repiten N veces).
function sql_union_cajas_fisicas_dsft($alias, $con_numeros = true, $nivel = "", $codigos = "")
    {
    static $numeros = "";
    $primeras = sql_primeras_lineas_cajas_dsft($nivel, $codigos);
    if(!$con_numeros)
        return "LEFT JOIN (".$primeras.") pcf
               ON pcf.CODIGOFACTURAFINCA = ".$alias.".CODIGOFACTURAFINCA
              AND pcf.NUMEROCAJA = ".$alias.".NUMEROCAJA";
    if($numeros == "")
        {
        $numeros = "SELECT 1 AS K";
        for($i=2; $i<=60; $i++)
            $numeros .= " UNION ALL SELECT ".$i;
        }
    return "LEFT JOIN (SELECT pb.CODIGOFACTURAFINCA AS CODIGOFACTURAFINCA,
                          pb.NUMEROCAJA AS NUMEROCAJA,
                          nk.K AS K
                   FROM (".$primeras.") pb
                   INNER JOIN (".$numeros.") nk ON nk.K <= ".sql_cajas_fisicas_dsft("pb")."
                   WHERE ".sql_cajas_fisicas_dsft("pb")." > 1) kcf
               ON kcf.CODIGOFACTURAFINCA = ".$alias.".CODIGOFACTURAFINCA
              AND kcf.NUMEROCAJA = ".$alias.".NUMEROCAJA";
    }

// FB de una caja con rango, para la grilla: con un decimal como minimo
// (4 -> "4.0", 3.5 -> "3.5", 0.75 -> "0.75").
function texto_fb_rango_dsft($fb)
    {
    $texto = rtrim(rtrim(number_format((float)$fb, 3, ".", ""), "0"), ".");
    if(strpos($texto, ".") === false)
        $texto .= ".0";
    return $texto;
    }

// "Caja 4" o, si la caja vale por un rango, "Cajas 4 a 11". $rango es el texto
// guardado ("4-11"); si no sirve, el rango se deduce de la cantidad.
function texto_caja_rango_dsft($numero_caja, $cajas_fisicas, $rango = "")
    {
    $numero_caja   = (int)$numero_caja;
    $cajas_fisicas = (int)$cajas_fisicas;
    if($cajas_fisicas <= 1)
        return "Caja ".$numero_caja;
    if(preg_match('/^(\d+)\s*-\s*(\d+)$/', trim((string)$rango), $partes) && (int)$partes[2] > (int)$partes[1])
        return "Cajas ".(int)$partes[1]." a ".(int)$partes[2];
    return "Cajas ".$numero_caja." a ".($numero_caja + $cajas_fisicas - 1);
    }

// #089 c1: el rango guardado en una caja del JSON definitivo
// (factura_finca.RESPUESTACLAUDE2), para que regenerar no lo pierda. Devuelve
// array("RANGO" => "4-11", "CAJAS" => 8), o null si la caja no lo trae o no
// sirve. Vale con la misma validacion del #088: la caja trae las claves RANGO y
// CAJAS_RANGO, el rango es valido (rango_cajas_dsft: creciente y de 2 a 60
// cajas) y CAJAS_RANGO es ese mismo entero.
function rango_guardado_caja_dsft($caja)
    {
    if(!is_array($caja) || !isset($caja["RANGO"]) || !isset($caja["CAJAS_RANGO"]))
        return null;
    if(is_array($caja["RANGO"]) || is_array($caja["CAJAS_RANGO"]))
        return null;
    $rango = rango_cajas_dsft($caja["RANGO"]);
    if($rango === null)
        return null;
    if(trim((string)$caja["CAJAS_RANGO"]) !== (string)$rango["CAJAS"])
        return null;
    return $rango;
    }

// ============================================================================
// #090 (PARTE B): CONTROL DE PRECIO x TALLOS.
// Revisa cada linea del JSON definitivo de una factura (venga del metodo que
// venga) y, si la cuenta no da, le agrega una alerta. NO corrige ningun valor.
//   Regla 1: PRECIO_UNITARIO x TALLOS_TOTAL debe dar PRECIO_TOTAL, con una
//            tolerancia de 0.02 o del 0.5 % del total (la mayor).
//   Regla 2: RAMOS x TALLOS_POR_RAMO debe dar TALLOS_TOTAL, exacto.
// Cada regla solo se revisa si sus tres datos tienen valor y son mayores que
// 0; una linea sin datos suficientes no se revisa ni se alerta.
// Si fallan las dos y con los tallos calculados (RAMOS x TALLOS_POR_RAMO) el
// precio si da el total, el unico dato malo son los tallos: va solo esa alerta.
// La alerta se agrega al campo ALERTA de la linea; si ya tenia texto, al final
// y separada por " | ". El mismo texto no se agrega dos veces.
// Devuelve array("JSON" => el JSON con las alertas, "LINEAS" => cuantas lineas
// quedaron con alerta de este control, "TEXTOS" => un texto por linea alertada,
// para el log).
// Lo llama el lector (procesa_factura_final_cli_haiku.php) solo con el
// interruptor encendido (parametros_generales, CODIGO 8). Regenerar una factura
// no lo vuelve a correr: las alertas salen del JSON guardado.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 8;
//   2. Total: restaurar este archivo y procesa_factura_final_cli_haiku.php
//      desde respaldos_090.
// ============================================================================
function control_precio_tallos_dsft($json)
    {
    $respuesta = array("JSON" => $json, "LINEAS" => 0, "TEXTOS" => array());
    if(!is_array($json) || !isset($json["CAJAS"]) || !is_array($json["CAJAS"]))
        return $respuesta;
    $claves_cajas = array_keys($json["CAJAS"]);
    $total_cajas  = count($claves_cajas);
    for($i=1; $i<=$total_cajas; $i++)
        {
        $clave_caja = $claves_cajas[$i-1];
        $caja       = $json["CAJAS"][$clave_caja];
        if(!is_array($caja) || !isset($caja["CONTENIDO"]) || !is_array($caja["CONTENIDO"]))
            continue;
        $claves_lineas = array_keys($caja["CONTENIDO"]);
        $total_lineas  = count($claves_lineas);
        for($j=1; $j<=$total_lineas; $j++)
            {
            $clave_linea = $claves_lineas[$j-1];
            $linea       = $caja["CONTENIDO"][$clave_linea];
            if(!is_array($linea))
                continue;
            $precio          = numero_positivo_control_dsft(isset($linea["PRECIO_UNITARIO"]) ? $linea["PRECIO_UNITARIO"] : null);
            $tallos          = numero_positivo_control_dsft(isset($linea["TALLOS_TOTAL"])    ? $linea["TALLOS_TOTAL"]    : null);
            $total           = numero_positivo_control_dsft(isset($linea["PRECIO_TOTAL"])    ? $linea["PRECIO_TOTAL"]    : null);
            $ramos           = numero_positivo_control_dsft(isset($linea["RAMOS"])           ? $linea["RAMOS"]           : null);
            $tallos_por_ramo = numero_positivo_control_dsft(isset($linea["TALLOS_POR_RAMO"]) ? $linea["TALLOS_POR_RAMO"] : null);

            // Regla 1: precio x tallos = total.
            $falla_precio = false;
            $tolerancia   = 0.0;
            if($precio !== null && $tallos !== null && $total !== null)
                {
                $tolerancia   = max(0.02, $total * 0.005);
                $falla_precio = (round(abs($precio * $tallos - $total), 6) > round($tolerancia, 6));
                }
            // Regla 2: ramos x tallos por ramo = tallos.
            $falla_tallos      = false;
            $tallos_calculados = 0.0;
            if($ramos !== null && $tallos_por_ramo !== null && $tallos !== null)
                {
                $tallos_calculados = $ramos * $tallos_por_ramo;
                $falla_tallos      = (round(abs($tallos_calculados - $tallos), 6) > 0);
                }
            // Si lo unico malo son los tallos, no se alerta el precio.
            if($falla_precio && $falla_tallos && round(abs($precio * $tallos_calculados - $total), 6) <= round($tolerancia, 6))
                $falla_precio = false;
            if(!$falla_precio && !$falla_tallos)
                continue;

            $alertas_nuevas = array();
            if($falla_precio)
                $alertas_nuevas[] = "Revisar precio: ".precio_control_dsft($precio)." × ".cantidad_control_dsft($tallos)." tallos = ".number_format($precio * $tallos, 2, ".", ",")
                    .", pero el total de la línea es ".number_format($total, 2, ".", ",").". El precio por tallo sería ".precio_control_dsft($total / $tallos).".";
            if($falla_tallos)
                $alertas_nuevas[] = "Revisar tallos: ".cantidad_control_dsft($ramos)." ramos × ".cantidad_control_dsft($tallos_por_ramo)." = ".cantidad_control_dsft($tallos_calculados)
                    .", pero la línea dice ".cantidad_control_dsft($tallos)." tallos.";

            $alerta = (isset($linea["ALERTA"]) && is_scalar($linea["ALERTA"]) && !is_bool($linea["ALERTA"])) ? trim((string)$linea["ALERTA"]) : "";
            $total_alertas_nuevas = count($alertas_nuevas);
            for($k=1; $k<=$total_alertas_nuevas; $k++)
                {
                if($alerta != "" && strpos($alerta, $alertas_nuevas[$k-1]) !== false)
                    continue;
                $alerta = ($alerta == "") ? $alertas_nuevas[$k-1] : $alerta." | ".$alertas_nuevas[$k-1];
                }
            $respuesta["JSON"]["CAJAS"][$clave_caja]["CONTENIDO"][$clave_linea]["ALERTA"] = $alerta;
            $respuesta["LINEAS"]++;
            $respuesta["TEXTOS"][] = "caja ".((isset($caja["NUMERO_CAJA"]) && is_scalar($caja["NUMERO_CAJA"])) ? (string)$caja["NUMERO_CAJA"] : "?")
                .", ".((isset($linea["VARIEDAD"]) && is_scalar($linea["VARIEDAD"])) ? (string)$linea["VARIEDAD"] : "?")
                .": ".implode(" | ", $alertas_nuevas);
            }
        }
    return $respuesta;
    }

// #090: el numero de un dato de la linea, o null si no tiene valor, no es un
// numero o no es mayor que 0 (asi no entra en el control de precio x tallos).
function numero_positivo_control_dsft($valor)
    {
    if($valor === null || is_bool($valor) || is_array($valor) || is_object($valor) || !is_numeric($valor))
        return null;
    $numero = (float)$valor;
    if($numero <= 0)
        return null;
    return $numero;
    }

// #090: un precio para el texto de la alerta: 2 decimales como minimo y hasta
// 4 si los tiene (15.00, 0.60, 0.325, 0.0125).
function precio_control_dsft($valor)
    {
    $texto = rtrim(number_format((float)$valor, 4, ".", ","), "0");
    $punto = strpos($texto, ".");
    $decimales = strlen($texto) - $punto - 1;
    if($decimales < 2)
        $texto .= str_repeat("0", 2 - $decimales);
    return $texto;
    }

// #090: una cantidad (ramos, tallos) para el texto de la alerta: con separador
// de miles y sin decimales si es entera (10,000; 400; 12.5).
function cantidad_control_dsft($valor)
    {
    $valor = (float)$valor;
    if(round($valor, 2) == round($valor, 0))
        return number_format($valor, 0, ".", ",");
    return rtrim(rtrim(number_format($valor, 2, ".", ","), "0"), ".");
    }
