<?php 
// ============================================================================
//  cron_mueve_adjuntos.php  (#106)  (CLI - cron de medianoche en SiteGround)
//  Pasa al disco del servidor los adjuntos viejos de los correos
//  (archivo_correo.ARCHIVO), por tandas, y deja un renglon por corrida en la
//  trazabilidad (tipo de evento 22). Todo el trabajo lo hacen las funciones
//  del bloque "#106 (parte 1)" de funciones_v2.php; los valores salen del
//  parametro general 13.
//
//  Uso:
//    php cron_mueve_adjuntos.php                  mueve lo que ya se puede mover
//    php cron_mueve_adjuntos.php --minutos=30     lo mismo, con otro tope de tiempo total (20 por defecto)
//    php cron_mueve_adjuntos.php --devolver=123   CAMINO DE VUELTA: regresa el adjunto 123 del disco a la base
//    php cron_mueve_adjuntos.php --devolver-todo  CAMINO DE VUELTA: regresa todos
//  Cron (SiteGround, todos los dias a las 00:05), con la misma ruta de
//  cron_extraer_correos.php:
//    5 0 * * * /usr/local/bin/php /home/.../Develop2026/cron_mueve_adjuntos.php
//
//  - Solo por linea de comandos: si se llama por web, no hace nada.
//  - Candado: dos corridas no se solapan (cron con cron, ni cron con el boton
//    de la consola de Configuracion). Es un GET_LOCK de MySQL: si el proceso
//    muere, se suelta solo.
//  - Al terminar una corrida que movio algo, compacta la tabla (OPTIMIZE TABLE
//    archivo_correo) para que el espacio se libere de verdad; se apaga con el
//    VALOR5 del parametro 13. Tambien compacta si la ultima corrida de la
//    consola movio algo y no llego a hacerlo.
//  - El camino de vuelta comprueba el md5 antes de borrar nada del disco. Es
//    la red de seguridad: no va en ninguna pantalla.
//  PARA VOLVER ATRAS: quitar la linea del cron; con --devolver-todo los
//  archivos regresan a la base.
// ============================================================================

// Solo por CLI. Si se intenta abrir por web, no hace nada.
if(php_sapi_name() != "cli")
    {
    header("HTTP/1.1 403 Forbidden");
    exit;
    }

ini_set("display_errors", "1");
error_reporting(E_ALL);
set_time_limit(0);
ini_set("memory_limit", "512M");
date_default_timezone_set("America/Guayaquil");
chdir(__DIR__);

// Log del dia (en /tmp, como los demas procesos) y tambien a la salida.
$ruta_log = "/tmp/cron_adjuntos_".date("Ymd").".log";
function log_adjuntos($ruta_log, $mensaje)
    {
    $linea = "[".date("Y-m-d H:i:s")."] ".$mensaje."\n";
    @file_put_contents($ruta_log, $linea, FILE_APPEND);
    echo $linea;
    }

// Argumentos
$accion = "MOVER";
$codigo_devolver = 0;
$minutos = 20;
$origen = "CRON";
$total_argumentos = count($argv);
for($i=2; $i<=$total_argumentos; $i++)
    {
    $argumento = (string)$argv[$i-1];
    $partes = array();
    if($argumento == "--devolver-todo")
        $accion = "DEVOLVERTODO";
    else if(preg_match('/^--devolver=([0-9]{1,10})$/', $argumento, $partes))
        {
        $accion = "DEVOLVER";
        $codigo_devolver = intval($partes[1]);
        }
    else if(preg_match('/^--minutos=([0-9]{1,3})$/', $argumento, $partes) && intval($partes[1]) >= 1)
        $minutos = intval($partes[1]);
    else
        {
        log_adjuntos($ruta_log, "Argumento desconocido: ".$argumento.". Uso: php cron_mueve_adjuntos.php [--minutos=N] [--devolver=CODIGO | --devolver-todo]");
        exit(1);
        }
    }
if($accion != "MOVER" || $total_argumentos > 1)
    $origen = "COMANDO";

// La conexion la abre funciones.php (con la hora de Ecuador), igual que en la web.
try
    {
    include("variables_globales.php");
    include("funciones.php");
    include("funciones_v2.php");
    }
catch(Exception $error)
    {
    log_adjuntos($ruta_log, "ERROR: no se pudo conectar a la base. No se hizo nada.");
    exit(1);
    }
catch(Error $error)
    {
    log_adjuntos($ruta_log, "ERROR: no se pudieron cargar las funciones. No se hizo nada.");
    exit(1);
    }
if(!$link)
    {
    log_adjuntos($ruta_log, "ERROR: no hay conexion con la base. No se hizo nada.");
    exit(1);
    }

// CANDADO de toda la corrida
if(toma_candado_adjuntos_dsft() == 0)
    {
    log_adjuntos($ruta_log, "SALTADO: ya hay otra corrida moviendo adjuntos. Esta no hace nada.");
    exit(0);
    }

$inicio = time();
$tope_segundos = $minutos * 60;
$codigo_evento = 0;
$movidos = 0;
$bytes = 0;
$fallaron = 0;
$faltan = 0;

// ----------------------------------------------------------------------------
// CAMINO DE VUELTA: un adjunto
// ----------------------------------------------------------------------------
if($accion == "DEVOLVER")
    {
    log_adjuntos($ruta_log, "INICIO: devolver a la base el adjunto ".$codigo_devolver.".");
    $devuelto = devuelve_adjunto_a_la_base_dsft($codigo_devolver);
    $tanda = array("MOVIDOS" => intval($devuelto["OK"]), "BYTES" => (int)$devuelto["BYTES"], "FALLARON" => (intval($devuelto["OK"]) == 1) ? 0 : 1, "FALTAN" => 0, "ERRORES" => array());
    if(intval($devuelto["OK"]) == 1)
        log_adjuntos($ruta_log, "DEVUELTO: el adjunto ".$codigo_devolver." (".megas_adjuntos_dsft($devuelto["BYTES"])." MB) volvio a la base y se borro del disco.");
    else
        {
        $tanda["ERRORES"][] = $devuelto["ERROR"];
        log_adjuntos($ruta_log, "NO SE DEVOLVIO: ".$devuelto["ERROR"]);
        }
    registra_corrida_adjuntos_dsft(0, "DEVOLVER", $origen, $tanda, 0);
    suelta_candado_adjuntos_dsft();
    log_adjuntos($ruta_log, "FIN.");
    exit(0);
    }

// ----------------------------------------------------------------------------
// MOVER AL DISCO (lo de todas las noches) o DEVOLVER TODO, por tandas
// ----------------------------------------------------------------------------
$parametros = parametros_adjuntos_disco_dsft();
if($accion == "MOVER")
    log_adjuntos($ruta_log, "INICIO: mover al disco los adjuntos de correos con mas de ".$parametros["MESES"]." meses. Carpeta: ".$parametros["CARPETA"].". Tandas de ".$parametros["TANDA"]." archivos o ".$parametros["SEGUNDOS"]." segundos; tope total ".$minutos." minutos.");
else
    log_adjuntos($ruta_log, "INICIO: devolver a la base TODOS los adjuntos que estan en el disco. Tope total ".$minutos." minutos.");
$desde_codigo = 0;
$corte = "";
for($numero_tanda=1; $numero_tanda<=1000000; $numero_tanda++)
    {
    if($accion == "MOVER")
        $tanda = mueve_adjuntos_al_disco_dsft($desde_codigo, 0, 0);
    else
        $tanda = devuelve_adjuntos_a_la_base_dsft($desde_codigo, 0, 0);
    if(intval($tanda["OK"]) == 0)
        {
        $corte = "ERROR: ".$tanda["ERROR"];
        break;
        }
    $movidos += (int)$tanda["MOVIDOS"];
    $bytes += (float)$tanda["BYTES"];
    $fallaron += (int)$tanda["FALLARON"];
    $faltan = (int)$tanda["FALTAN"];
    $desde_codigo = (int)$tanda["ULTIMO"];
    // Un renglon por corrida: la primera tanda lo crea y las demas le suman
    $codigo_evento = (int)registra_corrida_adjuntos_dsft($codigo_evento, ($accion == "MOVER") ? "MOVER" : "DEVOLVER", $origen, $tanda, 0);
    log_adjuntos($ruta_log, "Tanda ".$numero_tanda.": ".$tanda["MOVIDOS"]." ".(($accion == "MOVER") ? "movidos" : "devueltos").", ".$tanda["FALLARON"]." fallaron, ".$tanda["FALTAN"]." faltan.");
    $total_errores = count($tanda["ERRORES"]);
    for($i=1; $i<=$total_errores; $i++)
        log_adjuntos($ruta_log, "  FALLA: ".$tanda["ERRORES"][$i-1]);
    if(intval($tanda["TERMINO"]) == 1)
        break;
    if((time() - $inicio) >= $tope_segundos)
        {
        $corte = "Se llego al tope de ".$minutos." minutos: lo que falta sigue en la proxima corrida.";
        break;
        }
    }
if($corte != "")
    log_adjuntos($ruta_log, $corte);
log_adjuntos($ruta_log, "RESULTADO: ".$movidos." ".(($accion == "MOVER") ? "movidos al disco" : "devueltos a la base")." (".megas_adjuntos_dsft($bytes)." MB), ".$fallaron." fallaron, ".$faltan." faltan.");

// Compactar la tabla: si esta corrida movio algo, o si la ultima que movio algo
// (por ejemplo, desde la consola) no llego a compactar.
if($accion == "MOVER" && intval($parametros["COMPACTAR"]) == 1)
    {
    $evento_compactar = ($movidos > 0) ? $codigo_evento : compactacion_pendiente_adjuntos_dsft();
    if($evento_compactar > 0)
        {
        log_adjuntos($ruta_log, "Compactando la tabla de adjuntos (OPTIMIZE TABLE archivo_correo)...");
        $compactada = compacta_tabla_adjuntos_dsft($evento_compactar);
        log_adjuntos($ruta_log, $compactada["TEXTO"].".");
        }
    }
suelta_candado_adjuntos_dsft();
log_adjuntos($ruta_log, "FIN.");
exit(0);
