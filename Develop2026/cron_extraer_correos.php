<?php
  
// ============================================================================
//  cron_extraer_correos.php  (CLI - cron horario en SiteGround)
//  Extrae automaticamente los correos de facturas desde la ULTIMA CORRIDA
//  BUENA hasta hoy (minimo 2 dias hacia atras, maximo 10).
//  SOLO extraccion de correos + adjuntos (NO procesa facturas con IA: eso
//  sigue siendo manual, con revision humana, en otro flujo).
// 
//  Corre CADA HORA. Si Gmail falla varios dias seguidos, la siguiente corrida
//  buena recupera esos dias sola (hasta 10). El solape es seguro: los correos
//  ya guardados se saltan sin pedirlos a Gmail (consulta IN por IDCORREO) y
//  procesa_mensaje_factura igual verifica el duplicado.
//
//  Uso: php cron_extraer_correos.php
//  Cron (SiteGround, minuto 15 de cada hora):
//    15 * * * * /usr/local/bin/php /home/.../Develop2026/cron_extraer_correos.php
//  (ver ruta exacta al final de este archivo / en la respuesta).
// ============================================================================

// Solo por CLI. Si se intenta abrir por web, no hacer nada.
if(php_sapi_name() != "cli")
    {
    header("HTTP/1.1 403 Forbidden");
    echo "Este script solo se ejecuta por linea de comandos (cron).";
    exit;
    }

ini_set("display_errors", "1");
error_reporting(E_ALL);
set_time_limit(0);
ini_set("memory_limit", "512M");
date_default_timezone_set("America/Guayaquil"); // Ecuador (fincas / correos)

include("variables_globales.php");
include("funciones.php");
include("funciones_v2.php");

// variables_globales.php solo define $link = NULL; abrir la conexion aqui.
$link = mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
mysqli_query($link, "SET CHARACTER SET utf8");

// Log del dia (en /tmp: siempre escribible en el hosting). Ya no hay archivo
// de lock: el bloqueo es un GET_LOCK de MySQL dentro de
// extraer_correos_facturas (#073), comun con el EXTRAER manual.
$ruta_log  = "/tmp/cron_correos_".date("Ymd").".log";
// Lock de archivo de la version anterior: ya no se usa; si quedo, se borra.
$ruta_lock_viejo = "/tmp/lock_cron_correos.txt";

// ----------------------------------------------------------------------------
// Escribe una linea en el log del dia (append) y tambien a stdout (el cron
// puede capturar la salida por mail).
// ----------------------------------------------------------------------------
function log_cron($ruta_log, $mensaje)
    {
    $linea = "[".date("Y-m-d H:i:s")."] ".$mensaje."\n";
    file_put_contents($ruta_log, $linea, FILE_APPEND);
    echo $linea;
    }

// ----------------------------------------------------------------------------
// Dias hacia atras de la ventana, segun la ultima corrida buena guardada en
// $ruta (texto "Y-m-d H:i:s"): los dias desde esa fecha hasta $fecha_hoy, con
// un minimo de $dias_minimo y un maximo de $dias_maximo. Sin archivo o con
// contenido invalido: $dias_minimo. $detalle explica el calculo (para el log).
// ----------------------------------------------------------------------------
function dias_atras_ventana_cron($ruta, $fecha_hoy, $dias_minimo, $dias_maximo, &$detalle)
    {
    $detalle = "sin archivo de ultima corrida buena: ".$dias_minimo." dias";
    $texto   = @file_get_contents($ruta);
    if($texto === false)
        return $dias_minimo;

    $texto = trim($texto);
    if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $texto, $partes) || !checkdate((int)$partes[2], (int)$partes[3], (int)$partes[1]))
        {
        $detalle = "archivo de ultima corrida buena ilegible: ".$dias_minimo." dias";
        return $dias_minimo;
        }

    $fecha_ok = new DateTime($partes[1]."-".$partes[2]."-".$partes[3]);
    $hoy      = new DateTime($fecha_hoy);
    $dias     = ($fecha_ok > $hoy) ? 0 : (int)$fecha_ok->diff($hoy)->days;

    $dias_atras = $dias;
    if($dias_atras < $dias_minimo)
        $dias_atras = $dias_minimo;
    if($dias_atras > $dias_maximo)
        $dias_atras = $dias_maximo;
    $detalle = "ultima corrida buena ".substr($texto, 0, 19)." (hace ".$dias." dias): ".$dias_atras." dias";
    return $dias_atras;
    }

// ----------------------------------------------------------------------------
// BLOQUEO: dos corridas no se solapan (cron con cron, ni cron con el EXTRAER
// manual). Lo toma extraer_correos_facturas con GET_LOCK en la conexion $link,
// abierta toda la corrida: si hay otra extraccion en curso devuelve enseguida
// con $ocupada en true y el cron sale con una linea en el log. Si el proceso
// muere, MySQL suelta el bloqueo al cerrarse la conexion: no quedan locks
// huerfanos (#073).
// ----------------------------------------------------------------------------
if(file_exists($ruta_lock_viejo))
    @unlink($ruta_lock_viejo);

// ----------------------------------------------------------------------------
// Ventana: desde la fecha de la ultima corrida BUENA hasta hoy, minimo 2 dias
// hacia atras (como antes: hoy-2 a hoy) y maximo 10. El archivo esta fuera de
// public_html, junto al token. Solo el cron lo usa (el EXTRAER manual sigue
// con el rango del calendario).
// ----------------------------------------------------------------------------
$ruta_ultima_ok  = "/home/u154-6g3keph3vtcn/credenciales_correos/ultima_extraccion_ok.txt";
$detalle_ventana = "";
$dias_atras      = dias_atras_ventana_cron($ruta_ultima_ok, date("Y-m-d"), 2, 10, $detalle_ventana);
$fecha_hasta     = date("Y-m-d");
$fecha_desde     = date("Y-m-d", strtotime("-".$dias_atras." days"));

// Tiempo maximo de la extraccion: 45 minutos, para terminar antes de la
// corrida siguiente del cron (que igual saldria por el bloqueo).
$segundos_maximos_extraccion = 45 * 60;

// ----------------------------------------------------------------------------
// Extraccion. try/catch para que un fallo NO mate el cron en silencio (el
// bloqueo lo libera extraer_correos_facturas, o MySQL al cerrar la conexion).
// ----------------------------------------------------------------------------
$termino_bien   = false;
$ocupada        = false;
$inicio_corrida = date("Y-m-d H:i:s");
try
    {
    // Si ya hay una extraccion en curso, sale con una sola linea en el log. La
    // verificacion que manda es el GET_LOCK de extraer_correos_facturas: esto
    // solo evita dejar un INICIO de una corrida que no va a correr.
    $resultado_libre = mysqli_query($link, "SELECT IS_FREE_LOCK('dsft_extraccion_correos') AS LIBRE");
    $fila_libre      = ($resultado_libre) ? mysqli_fetch_assoc($resultado_libre) : null;
    if($fila_libre && $fila_libre["LIBRE"] !== null && (int)$fila_libre["LIBRE"] == 0)
        {
        log_cron($ruta_log, "SALTADO: hay una extraccion en curso (manual o de otra corrida del cron).");
        exit(0);
        }
    log_cron($ruta_log, "INICIO extraccion. Rango: ".$fecha_desde." a ".$fecha_hasta." (".$detalle_ventana.").");
    $resultado = extraer_correos_facturas($fecha_desde, $fecha_hasta, $segundos_maximos_extraccion, $termino_bien, $ocupada);
    if($ocupada)
        {
        log_cron($ruta_log, "SALTADO: hay una extraccion en curso (manual o de otra corrida del cron).");
        exit(0);
        }
    log_cron($ruta_log, "RESULTADO: ".$resultado);

    // Solo una corrida que termino bien mueve la ventana. Se guarda la hora de
    // INICIO: todo lo anterior a ese momento ya se reviso.
    if($termino_bien)
        {
        if(@file_put_contents($ruta_ultima_ok, $inicio_corrida."\n") !== false)
            log_cron($ruta_log, "Ultima corrida buena guardada: ".$inicio_corrida.".");
        else
            log_cron($ruta_log, "AVISO: no se pudo guardar la ultima corrida buena en ".$ruta_ultima_ok.".");
        }
    else
        log_cron($ruta_log, "La corrida no termino bien: la proxima sigue desde la ultima corrida buena.");
    log_cron($ruta_log, "FIN extraccion.");
    }
catch(\Throwable $e)
    {
    log_cron($ruta_log, "ERROR FATAL: ".$e->getMessage()." (".$e->getFile().":".$e->getLine().").");
    }

exit(0);
