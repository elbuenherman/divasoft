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
//
//  #105 (parte 3): LECTURA SIN BLOQUEO, solo para quien la pide. Quien pone
//      $sesion_sin_bloqueo_dsft = 1;
//  antes del require (hoy solo funciones_ajax.php) recibe $_SESSION leida
//  directamente del archivo de la sesion, SIN session_start(): asi las
//  llamadas en paralelo de una pantalla no se esperan entre si ni esperan a
//  otra pagina, reporte o renovacion (mantiene_sesion.php) del mismo usuario.
//  Soltar la sesion enseguida con session_write_close() no lo evita, porque
//  para abrirla tambien esperan. $_SESSION queda igual que antes: se puede
//  leer y no escribir. La respuesta sin sesion es la misma de siempre (401).
//  - Solo con las sesiones en archivos y en el formato normal de PHP
//    (session.save_handler = files, session.serialize_handler = php, sin
//    subcarpetas). Con otra configuracion, o si el archivo no se puede leer
//    o trae algo que no es texto o numero, cae sola al metodo de siempre
//    (con espera).
//  - La lectura no renueva la sesion: la mantiene viva la barra
//    (mantiene_sesion.php, bloque SESIONES WEB de barra_navegacion.php).
//  - Si el sistema cambiara el nombre o la carpeta de las sesiones por codigo
//    (session_name, session_save_path, ini_set), ese cambio tiene que
//    ejecutarse antes de este archivo.
//  PARA APAGARLA RAPIDO: en funciones_ajax.php, $sesion_sin_bloqueo_dsft = 0;
//  (vuelve al metodo de siempre). PARA VOLVER ATRAS: restaurar este archivo
//  desde respaldos_105_parte3/.
// ============================================================================

// Metodo de siempre (con espera): abre la sesion, la deja en $_SESSION y la
// suelta enseguida.
if(!function_exists('variables_sesion_con_bloqueo_dsft'))
    {
    function variables_sesion_con_bloqueo_dsft()
        {
        if(session_status() == PHP_SESSION_NONE)
            session_start();
        $variables = array();
        if(isset($_SESSION) && is_array($_SESSION))
            $variables = $_SESSION;
        session_write_close();
        return $variables;
        }
    }

// Las variables de un archivo de sesion (formato "php": nombre|valor una tras
// otra). Se recorre variable por variable: un texto guardado dentro de un valor
// nunca se toma por una variable. Solo textos, numeros, verdadero / falso y
// vacios, que es lo que guarda el sistema.
// Devuelve: el arreglo de variables; null si el texto esta a medias (PHP lo
// esta grabando en este instante); false si trae algo que aqui no se lee
// (arreglos u objetos): eso va por el metodo de siempre.
if(!function_exists('variables_de_texto_sesion_dsft'))
    {
    function variables_de_texto_sesion_dsft($contenido)
        {
        $variables = array();
        $contenido = (string)$contenido;
        $largo_total = strlen($contenido);
        $posicion = 0;
        for($vuelta=1; $vuelta<=500; $vuelta++)
            {
            if($posicion >= $largo_total)
                return $variables;
            $barra = strpos($contenido, '|', $posicion);
            if($barra === false)
                return null;
            $nombre = substr($contenido, $posicion, $barra - $posicion);
            $inicio = $barra + 1;
            $partes = array();
            if(substr($contenido, $inicio, 2) == 'N;')
                {
                $variables[$nombre] = null;
                $posicion = $inicio + 2;
                }
            else if(preg_match('/i:(-?[0-9]{1,18});/A', $contenido, $partes, 0, $inicio))
                {
                $variables[$nombre] = intval($partes[1]);
                $posicion = $inicio + strlen($partes[0]);
                }
            else if(preg_match('/b:([01]);/A', $contenido, $partes, 0, $inicio))
                {
                $variables[$nombre] = ($partes[1] == '1');
                $posicion = $inicio + strlen($partes[0]);
                }
            else if(preg_match('/d:(-?[0-9]+(\.[0-9]+)?(E[+-]?[0-9]+)?);/A', $contenido, $partes, 0, $inicio))
                {
                $variables[$nombre] = (float)$partes[1];
                $posicion = $inicio + strlen($partes[0]);
                }
            else if(preg_match('/s:([0-9]{1,9}):"/A', $contenido, $partes, 0, $inicio))
                {
                $largo_texto = intval($partes[1]);
                $inicio_texto = $inicio + strlen($partes[0]);
                if($inicio_texto + $largo_texto + 2 > $largo_total)
                    return null;
                if(substr($contenido, $inicio_texto + $largo_texto, 2) != '";')
                    return false;
                $variables[$nombre] = (string)substr($contenido, $inicio_texto, $largo_texto);
                $posicion = $inicio_texto + $largo_texto + 2;
                }
            else
                {
                // Un valor cortado antes de terminar (corto, sin punto y coma ni llave) es "a medias"; lo demas no se lee aqui
                $resto = (string)substr($contenido, $inicio);
                if(strlen($resto) < 32 && strpos($resto, ';') === false && strpos($resto, '{') === false)
                    return null;
                return false;
                }
            }
        return false;
        }
    }

// Lee las variables de la sesion del navegador SIN bloquearla. array() = sin
// sesion.
if(!function_exists('variables_sesion_sin_bloqueo_dsft'))
    {
    function variables_sesion_sin_bloqueo_dsft()
        {
        $nombre_cookie = session_name();
        if(!isset($_COOKIE[$nombre_cookie]))
            return array();
        $identificador = (string)$_COOKIE[$nombre_cookie];
        if(!preg_match('/^[a-zA-Z0-9,-]{1,128}$/', $identificador))
            return array();
        if(ini_get('session.save_handler') != 'files' || ini_get('session.serialize_handler') != 'php')
            return variables_sesion_con_bloqueo_dsft();
        $carpeta = (string)session_save_path();
        if(strpos($carpeta, ';') !== false)
            {
            // "N;/carpeta" con N > 0 guarda las sesiones en subcarpetas: metodo de siempre
            if(intval(substr($carpeta, 0, strpos($carpeta, ';'))) > 0)
                return variables_sesion_con_bloqueo_dsft();
            $carpeta = substr($carpeta, strrpos($carpeta, ';') + 1);
            }
        if(trim($carpeta) == "")
            $carpeta = sys_get_temp_dir();
        $archivo = rtrim($carpeta, "/\\")."/sess_".$identificador;
        for($intento=1; $intento<=10; $intento++)
            {
            clearstatcache();
            if(!is_file($archivo))
                return array();
            $contenido = @file_get_contents($archivo);
            if($contenido === false)
                return variables_sesion_con_bloqueo_dsft();
            $variables = variables_de_texto_sesion_dsft($contenido);
            if($variables === false)
                return variables_sesion_con_bloqueo_dsft();
            // Completo y con el usuario adentro: es la sesion
            if(is_array($variables) && isset($variables['s_codigo']))
                return $variables;
            // Vacio, a medias o sin usuario: PHP lo puede estar grabando en este instante. Se espera 50 milisegundos y se vuelve a leer.
            usleep(50000);
            }
        return variables_sesion_con_bloqueo_dsft();
        }
    }

if(isset($sesion_sin_bloqueo_dsft) && intval($sesion_sin_bloqueo_dsft) == 1 && session_status() == PHP_SESSION_NONE)
    {
    // Sin bloqueo: $_SESSION queda con lo leido (solo lectura, como siempre aqui)
    $_SESSION = variables_sesion_sin_bloqueo_dsft();
    }
else
    {
    if(session_status() == PHP_SESSION_NONE)
        session_start();
    }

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
