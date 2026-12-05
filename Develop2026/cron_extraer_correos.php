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

// Rutas de lock y log (en /tmp: siempre escribible en el hosting).
$ruta_lock = "/tmp/lock_cron_correos.txt";
$ruta_log  = "/tmp/cron_correos_".date("Ymd").".log";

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
// LOCK: evita que dos corridas se solapen (importante con corridas horarias).
// Si el lock tiene menos de 50 minutos, hay otra corrida activa -> salir.
// Si tiene mas de 50 minutos, se considera huerfano y se continua.
// ----------------------------------------------------------------------------
$segundos_lock = 50 * 60; // 50 minutos
if(file_exists($ruta_lock))
    {
    $edad = time() - filemtime($ruta_lock);
    if($edad < $segundos_lock)
        {
        log_cron($ruta_log, "SALTADO: ya hay una corrida activa (lock de ".$edad."s < ".$segundos_lock."s).");
        exit(0);
        }
    log_cron($ruta_log, "AVISO: lock huerfano de ".$edad."s (> ".$segundos_lock."s). Se continua.");
    }

// Crear/renovar el lock.
file_put_contents($ruta_lock, date("Y-m-d H:i:s")." pid=".getmypid());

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

// Tiempo maximo de la extraccion: margen bajo el lock de 50 minutos (si una
// corrida lo pasara, la siguiente tomaria el lock como huerfano).
$segundos_maximos_extraccion = 45 * 60;

// ----------------------------------------------------------------------------
// Extraccion. try/catch/finally para que un fallo NO deje el lock colgado ni
// mate el cron en silencio.
// ----------------------------------------------------------------------------
$termino_bien   = false;
$inicio_corrida = date("Y-m-d H:i:s");
try
    {
    log_cron($ruta_log, "INICIO extraccion. Rango: ".$fecha_desde." a ".$fecha_hasta." (".$detalle_ventana.").");
    $resultado = extraer_correos_facturas($fecha_desde, $fecha_hasta, $segundos_maximos_extraccion, $termino_bien);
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
finally
    {
    // Siempre liberar el lock, haya o no error.
    if(file_exists($ruta_lock))
        unlink($ruta_lock);
    }

exit(0);
