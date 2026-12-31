<?php 
// ============================================================================
//  sesion_requerida_dsft.php
//  Verificacion unica de sesion para las llamadas AJAX (funciones_ajax.php),
//  los visores (ver_*.php: iframes y pestanas nuevas), las subidas de
//  archivos y los scripts de Gmail.
//
//  - Sin sesion: responde 401 con "Sesión expirada. Vuelva a ingresar." y
//    corta. No redirige al login: estas paginas se abren por AJAX, en iframes
//    o en pestanas nuevas, donde una redireccion no sirve.
//  - Con sesion: libera enseguida el bloqueo de la sesion
//    (session_write_close). Sin esto PHP la deja bloqueada durante toda la
//    llamada, y el progreso de EXTRAER y de procesar (que consulta cada 2 s
//    mientras corre la otra llamada) quedaria esperando. Despues de esto
//    $_SESSION se puede leer, pero ya no escribir.
//
//  La sesion la abre valida_sesion.php al iniciar sesion (s_codigo).
//  Uso, como primera instruccion del archivo:
//      require(__DIR__."/sesion_requerida_dsft.php");
// ============================================================================
if(session_status() == PHP_SESSION_NONE)
    session_start();

if(!isset($_SESSION['s_codigo']) || (int)$_SESSION['s_codigo'] <= 0)
    {
    session_write_close();
    if(!headers_sent())
        {
        http_response_code(401);
        header("Content-Type: text/plain; charset=UTF-8");
        }
    echo "Sesión expirada. Vuelva a ingresar.";
    exit;
    }

session_write_close();
