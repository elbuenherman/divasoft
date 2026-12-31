<?php 
// =====================================================================
// mantiene_sesion.php  (#105, parte 3)
// =====================================================================
// Renueva la sesion web. Lo llama el bloque "SESIONES WEB" del final de barra_navegacion.php:
// al abrir cada pantalla, cada VALOR2 minutos del parametro general 12 y al tocar Salir.
// No incluye valida_sesion.php: si no hay sesion responde 401 (no manda al login).
// Recibe (GET): actividad = 1 si hubo clic o tecla desde la renovacion anterior,
//               pantalla  = archivo de la pantalla, salida = 1 si el usuario toco Salir
// Responde (texto):
//   OK:<segundos>                  la sesion sigue; <segundos> = espera hasta la siguiente renovacion
//   401 ERROR: SESION              no hay sesion (vencio, salio desde otra pestana o la borro el servidor)
//   401 ERROR: BAJA|<motivo>       la dieron de baja en consola_usuarios_conectados.php
//   401 ERROR: INACTIVIDAD|<horas> paso mas tiempo sin actividad que el VALOR1 del parametro
// Si la base no responde contesta OK: una sesion nunca se cierra por un error de la base. Por eso
// la conexion (funciones.php) y las funciones se cargan dentro de un try: desde PHP 8.1 una falla
// de mysqli es una excepcion, y sin el try la pagina se cortaria.
// Lo que escriban los archivos incluidos se descarta (ob_start): la respuesta es solo la de abajo.
// La fila de sesion_web de la sesion queda en $_SESSION['s_codigo_sesion_web'].
// Ninguna cache debe guardar estas respuestas: cabeceras de abajo + un numero distinto en cada pedido.
// TABLA: sesion_web. FUNCIONES (funciones_v2.php): registra_senal_sesion_web_dsft, parametros_sesion_web_dsft
// COMPATIBILIDAD: PHP 5.6 y PHP 8
// =====================================================================
ini_set('display_errors', '0');
ob_start();

// Cabeceras para que ninguna cache (navegador, proxy o la del hosting) guarde la respuesta.
// Se ponen otra vez despues de session_start(), que escribe las suyas.
function cabeceras_sesion_web_dsft()
    {
    if(headers_sent())
        return;
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
    header('Pragma: no-cache');
    header('Expires: 0');
    }
cabeceras_sesion_web_dsft();

// Respuesta 401: se cierra lo que haya quedado en espera de salida y se contesta solo el texto
function responde_sin_sesion_web_dsft($texto)
    {
    if(ob_get_level() > 0)
        ob_end_clean();
    http_response_code(401);
    echo $texto;
    exit;
    }

// Sin la cookie de la sesion no hay nada que renovar (y no se crea una sesion vacia)
if(!isset($_COOKIE[session_name()]))
    responde_sin_sesion_web_dsft("ERROR: SESION");
session_start();
cabeceras_sesion_web_dsft();
if(!isset($_SESSION['s_usuario']) || !isset($_SESSION['s_codigo']))
    {
    // No hay usuario: se cierra lo que session_start() acaba de abrir (asi no queda un archivo de sesion vacio)
    session_unset();
    session_destroy();
    responde_sin_sesion_web_dsft("ERROR: SESION");
    }
$codigo_sesion_web = 0;
if(isset($_SESSION['s_codigo_sesion_web']))
    $codigo_sesion_web = intval($_SESSION['s_codigo_sesion_web']);
$actividad = 0;
if(isset($_GET['actividad']))
    $actividad = intval($_GET['actividad']);
$salida = 0;
if(isset($_GET['salida']))
    $salida = intval($_GET['salida']);
$pantalla = "";
if(isset($_GET['pantalla']))
    $pantalla = (string)$_GET['pantalla'];

// Si la base o las funciones fallan, queda RESULTADO = ERROR y se contesta OK
$senal = array();
$senal['RESULTADO'] = "ERROR";
$senal['CODIGO'] = 0;
$senal['SEGUNDOS'] = 120;
$senal['MOTIVO'] = "";
$senal['HORAS'] = "0";
try
    {
    include("variables_globales.php");
    include("funciones.php");
    include("funciones_v2.php");
    $senal = registra_senal_sesion_web_dsft($codigo_sesion_web, $_SESSION['s_codigo'], $pantalla, $actividad, $salida);
    }
catch(Exception $error)
    {
    $senal['RESULTADO'] = "ERROR";
    }
catch(Error $error)
    {
    $senal['RESULTADO'] = "ERROR";
    }
if(!is_array($senal) || !isset($senal['RESULTADO']))
    {
    $senal = array();
    $senal['RESULTADO'] = "ERROR";
    $senal['SEGUNDOS'] = 120;
    }

// Dada de baja, vencida o ya cerrada con Salir: se cierra la sesion aqui mismo
if($senal['RESULTADO'] == "BAJA" || $senal['RESULTADO'] == "INACTIVIDAD" || $senal['RESULTADO'] == "SESION")
    {
    session_unset();
    session_destroy();
    if($senal['RESULTADO'] == "BAJA")
        responde_sin_sesion_web_dsft("ERROR: BAJA|".$senal['MOTIVO']);
    if($senal['RESULTADO'] == "INACTIVIDAD")
        responde_sin_sesion_web_dsft("ERROR: INACTIVIDAD|".$senal['HORAS']);
    responde_sin_sesion_web_dsft("ERROR: SESION");
    }
if($senal['RESULTADO'] == "OK" && intval($senal['CODIGO']) > 0)
    $_SESSION['s_codigo_sesion_web'] = intval($senal['CODIGO']);
session_write_close();
if(ob_get_level() > 0)
    ob_end_clean();
// Toco Salir: la fila ya quedo como CERRO SESION; salir.php cierra la sesion como siempre
if($senal['RESULTADO'] == "SALIDA")
    {
    echo "OK:0";
    exit;
    }
$segundos = 120;
if(isset($senal['SEGUNDOS']) && intval($senal['SEGUNDOS']) > 0)
    $segundos = intval($senal['SEGUNDOS']);
echo "OK:".$segundos;
