<?php
// Sesion obligatoria: sin sesion responde 401 "Sesion expirada" (no redirige:
// se abre en iframes y pestanas nuevas). Ver sesion_requerida_dsft.php.
require(__DIR__."/sesion_requerida_dsft.php"); 
 
// ============================================================================
//  ver_adjunto.php
//  Sirve un adjunto guardado en archivo_correo (inline) para verlo/descargarlo.
//  Uso:  ver_adjunto.php?codigo=123
// ============================================================================
   
include("variables_globales.php");
// Solo por tipo_archivo_por_extension_dsft y cabecera_disposicion_dsft (#073):
// funciones_v2.php no ejecuta nada al incluirse.
require_once(__DIR__."/funciones_v2.php");
 
// variables_globales.php solo define $link = NULL; abrir la conexion aqui
// con las mismas credenciales (igual que funciones.php).
$link = mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
mysqli_query($link, "SET CHARACTER SET utf8");

// #093: PERMISO. Los visores de correos y de consolidados aceptan cualquiera
// de los dos permisos: el de correos / facturas (59) o el de consolidados
// (60). Sin ninguno responde 403 "No tiene permiso para ver esta hoja." y
// corta.
// Para volver atras: restaurar este archivo desde respaldos_093.
exige_permiso_hoja_dsft(array("consola_consolidado.php", "consola_gestion_correos_facturas.php"));

// #098: con ?documento=N sirve un documento de guia (documento_guia, solo los
// vigentes), con las mismas reglas de tipo y de descarga de un adjunto.
// Para volver atras: restaurar este archivo desde respaldos_098.
$es_documento = (isset($_GET['documento']) && ctype_digit((string)$_GET['documento']));

// Validar parametro codigo (entero).
if(!$es_documento && (!isset($_GET['codigo']) || !ctype_digit((string)$_GET['codigo'])))
    {
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Falta parametro codigo";
    exit;
    }
$codigo = $es_documento ? (int)$_GET['documento'] : (int)$_GET['codigo'];

// #106: el adjunto de un correo puede estar en la base o, si es viejo, en el
// disco del servidor: contenido_adjunto_dsft() lo trae de donde este, con los
// mismos datos de siempre. Si el archivo ya no esta en ninguno de los dos, lo
// dice claro (404) en lugar de servir un archivo vacio. Los documentos de guia
// se leen como antes.
// Para volver atras: restaurar este archivo desde respaldos_106.
if(!$es_documento)
    {
    $adjunto = contenido_adjunto_dsft($codigo);
    if(intval($adjunto["OK"]) == 0)
        {
        if(intval($adjunto["EXISTE"]) == 1)
            http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $adjunto["ERROR"];
        exit;
        }
    $nombrearchivo = $adjunto["NOMBREARCHIVO"];
    $mimetype      = $adjunto["MIMETYPE"];
    $tamanobytes   = $adjunto["TAMANOBYTES"];
    $archivo       = $adjunto["CONTENIDO"];
    $adjunto       = null;
    }
else
    {
    // Leer el documento con sentencia preparada (blob completo via store_result).
    $sql = "SELECT NOMBREARCHIVO, MIMETYPE, TAMANOBYTES, ARCHIVO FROM documento_guia WHERE CODIGO = ? AND ESTADO = 1";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, "i", $codigo);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);

    if(mysqli_stmt_num_rows($stmt) == 0)
        {
        mysqli_stmt_close($stmt);
        header('Content-Type: text/plain; charset=UTF-8');
        echo "No existe el adjunto";
        exit;
        }

    mysqli_stmt_bind_result($stmt, $nombrearchivo, $mimetype, $tamanobytes, $archivo);
    mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);
    }

// Tipo y forma de servirlo segun la EXTENSION del nombre, nunca el MIMETYPE
// guardado (#073): lo declaraba quien mando el archivo, y un "x.pdf" guardado
// como text/html se abria como pagina dentro del sistema, con la sesion de
// quien lo miraba. El PDF se muestra (visores de correos y de consolidados);
// el Excel y lo demas se descargan. nosniff: el navegador no adivina otro tipo.
// Sin CSP sandbox: puede impedir que Chrome muestre el PDF.
$tipo = tipo_archivo_por_extension_dsft($nombrearchivo);

// Servir el binario sin nada antes ni despues. El largo sale del binario, no
// de TAMANOBYTES, que puede no coincidir.
header('Content-Type: '.$tipo["MIME"]);
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: '.cabecera_disposicion_dsft($tipo["DISPOSICION"], $nombrearchivo));
header('Content-Length: '.strlen((string)$archivo));
echo $archivo;
