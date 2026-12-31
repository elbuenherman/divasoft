<?php
// Sesion obligatoria (401 sin sesion). En CLI (el lote en segundo plano) no aplica.
if(php_sapi_name() != "cli")
    require(__DIR__."/sesion_requerida_dsft.php");
// #110 (parte B, B4): pagina de prueba. Ademas de la sesion exige el permiso
// 66 (Configuracion); sin el responde 403. Por linea de comandos no aplica.
if(php_sapi_name() != "cli")
    {
    $hoja_requerida_dsft = "consola_configuracion_dsft.php";
    require(__DIR__."/permiso_requerido_dsft.php");
    }

// ============================================================================
//  prueba_lector_dsft.php  (27 dic 2026)
//  Herramienta de PRUEBA del lector de facturas con texto ordenado (#088).
//  Sirve para probar desde el navegador lo que antes se hacia a mano por SSH.
//
//  Lo UNICO que cambia en la base: parametros_generales CODIGO 6 al 10
//  (los interruptores del lector), y solo con accion=interruptor por POST
//  (codigo=6..10, valor=0|1).
//  Las lecturas se lanzan SIEMPRE con --sin-grabar: no crean facturas.
//  No lo usa el sistema: ni el cron ni las consolas lo llaman.
//
//  Acciones (todas responden texto plano):
//    ?accion=estado                          valor del interruptor y lotes
//    POST accion=interruptor&valor=0|1       enciende o apaga el interruptor
//    POST accion=lanzar&codigos=1,2,3&grupos=2   lote sin grabar, en segundo plano
//    ?accion=resultado&lote=ID               renglones del lote (uno por adjunto)
//    ?accion=detalle&codigo=N                cajas de la ultima lectura de ese adjunto
//    ?accion=log&codigo=N&lineas=80          final del ultimo log de ese adjunto
//    ?accion=costos&dias=7                   costo guardado de las facturas leidas en esos dias (solo SELECT)
//
//  Renglon de un lote:
//    adjunto|estado del texto ordenado|rep=N|lineas|total|rangos|cajas_rango|sg=1|segundos
// ============================================================================

ini_set("display_errors", "1");
error_reporting(E_ALL);
set_time_limit(0);

$dir_lotes   = "/tmp";
$archivo_cli = __DIR__."/procesa_factura_final_cli_haiku.php";

// Ultimo archivo de /tmp que cumple el patron (por fecha de modificacion).
function ultimo_archivo_dsft($patron)
    {
    $lista = glob($patron);
    if(!is_array($lista) || count($lista) == 0)
        return "";
    $mejor       = "";
    $mejor_fecha = -1;
    $total       = count($lista);
    for($i=1; $i<=$total; $i++)
        {
        $fecha = (int)@filemtime($lista[$i-1]);
        if($fecha > $mejor_fecha)
            {
            $mejor_fecha = $fecha;
            $mejor       = $lista[$i-1];
            }
        }
    return $mejor;
    }

// Resumen del JSON definitivo: lineas, total, rangos y cajas en rangos.
function resumen_json_dsft($archivo)
    {
    $r = array("LINEAS" => 0, "TOTAL" => 0.0, "RANGOS" => 0, "CAJASRANGO" => 0, "CAJAS" => array(), "OK" => false, "META" => "", "ALERTAS" => array());
    if($archivo == "" || !is_file($archivo))
        return $r;
    $j = json_decode((string)file_get_contents($archivo), true);
    if(!is_array($j) || !isset($j["CAJAS"]) || !is_array($j["CAJAS"]))
        return $r;
    $cajas = array_values($j["CAJAS"]);
    $total = count($cajas);
    for($i=1; $i<=$total; $i++)
        {
        $c         = $cajas[$i-1];
        $contenido = (isset($c["CONTENIDO"]) && is_array($c["CONTENIDO"])) ? array_values($c["CONTENIDO"]) : array();
        $cuantas   = count($contenido);
        $ramos     = 0;
        $suma      = 0.0;
        for($k=1; $k<=$cuantas; $k++)
            {
            if(isset($contenido[$k-1]["ALERTA"]) && trim((string)$contenido[$k-1]["ALERTA"]) != "")
                $r["ALERTAS"][] = (isset($c["NUMERO_CAJA"]) ? $c["NUMERO_CAJA"] : "?")."|".(isset($contenido[$k-1]["VARIEDAD"]) ? $contenido[$k-1]["VARIEDAD"] : "")."|".str_replace("\n", " ", (string)$contenido[$k-1]["ALERTA"]);
            $ramos += isset($contenido[$k-1]["RAMOS"]) ? (float)$contenido[$k-1]["RAMOS"] : 0;
            $suma  += isset($contenido[$k-1]["PRECIO_TOTAL"]) ? (float)$contenido[$k-1]["PRECIO_TOTAL"] : 0;
            }
        $r["LINEAS"] += $cuantas;
        $r["TOTAL"]  += $suma;
        $rango = "-";
        if(isset($c["CAJAS_RANGO"]))
            {
            $r["RANGOS"]++;
            $r["CAJASRANGO"] += (int)$c["CAJAS_RANGO"];
            $rango = (isset($c["RANGO"]) ? $c["RANGO"] : "?")."=".(int)$c["CAJAS_RANGO"];
            }
        $r["CAJAS"][] = (isset($c["NUMERO_CAJA"]) ? $c["NUMERO_CAJA"] : "?")."|".(isset($c["TIPO_CAJA"]) ? $c["TIPO_CAJA"] : "")."|".$rango."|".$cuantas."|".$ramos."|".number_format($suma, 2, ".", "");
        }
    $md = (isset($j["METADATOS"]) && is_array($j["METADATOS"])) ? $j["METADATOS"] : array();
    $r["META"] = (isset($md["TIPO_EXTRACCION"]) ? $md["TIPO_EXTRACCION"] : "")
        ."|i55=".(isset($md["TEXTO_ORDENADO_INTENTOS_55"]) ? $md["TEXTO_ORDENADO_INTENTOS_55"] : "")
        ."|ctl=".(isset($md["CONTROL_PRECIO_TALLOS"]) ? $md["CONTROL_PRECIO_TALLOS"] : "")
        ."|seg55=".(isset($md["SEGUNDA_LECTURA_55"]) ? substr(str_replace("|", " ", (string)$md["SEGUNDA_LECTURA_55"]), 0, 60) : "")
        ."|corr=".(isset($md["SEGUNDA_LECTURA_LINEAS_CORREGIDAS"]) ? $md["SEGUNDA_LECTURA_LINEAS_CORREGIDAS"] : "")
        ."|usd=".(isset($md["COSTO_TOTAL_USD"]) ? $md["COSTO_TOTAL_USD"] : "")
        ."|v55=".(isset($md["LECTURA_55_VERIFICADA"]) ? substr(str_replace("|", " ", (string)$md["LECTURA_55_VERIFICADA"]), 0, 70) : "")
        ."|cm=".(isset($md["CAJAS_MULTIPLES_CORREGIDAS"]) ? $md["CAJAS_MULTIPLES_CORREGIDAS"] : "")
        ."|rq=".(isset($md["ALERTAS_RANGO_QUITADAS"]) ? $md["ALERTAS_RANGO_QUITADAS"] : "");
    $r["OK"] = true;
    return $r;
    }

// ----------------------------------------------------------------------------
// MODO CLI: corre un grupo del lote. php prueba_lector_dsft.php lote ID cod cod ...
// ----------------------------------------------------------------------------
if(php_sapi_name() == "cli")
    {
    if(!isset($argv[1]) || $argv[1] != "lote" || !isset($argv[2]) || !preg_match('/^[a-f0-9]{16}$/', $argv[2]))
        exit(1);
    $lote    = $argv[2];
    $salida  = $dir_lotes."/prueba_lector_".$lote.".txt";
    $total   = count($argv);
    for($i=4; $i<=$total; $i++)
        {
        $codigo = (int)$argv[$i-1];
        if($codigo <= 0)
            continue;
        $inicio = microtime(true);
        $lineas = array();
        $codigo_salida = 0;
        exec("php ".escapeshellarg($archivo_cli)." ".$codigo." --sin-grabar 2>&1", $lineas, $codigo_salida);
        $estado    = "";
        $repetidas = 0;
        $sin_grabar = 0;
        $cuantas   = count($lineas);
        for($k=1; $k<=$cuantas; $k++)
            {
            $l = $lineas[$k-1];
            if(strpos($l, "TEXTO_ORDENADO:") === 0)
                $estado = trim(preg_replace('/\s+/', ' ', substr($l, 15)));
            if(strpos($l, "repetida descartada") !== false)
                $repetidas++;
            if(strpos($l, "SIN GRABAR") !== false)
                $sin_grabar = 1;
            }
        if($estado == "")
            $estado = "SIN ESTADO (salida ".$codigo_salida.")";
        $res = resumen_json_dsft(ultimo_archivo_dsft("/tmp/final_".$codigo."_*_definitivo.json"));
        $renglon = $codigo."|".substr($estado, 0, 150)."|rep=".$repetidas."|".($res["OK"] ? $res["LINEAS"]."|".number_format($res["TOTAL"], 2, ".", "")."|".$res["RANGOS"]."|".$res["CAJASRANGO"] : "sin json|||")."|sg=".$sin_grabar."|".number_format(microtime(true) - $inicio, 0, ".", "")."|".$res["META"]."\n";
        file_put_contents($salida, $renglon, FILE_APPEND | LOCK_EX);
        }
    file_put_contents($salida, "FIN grupo\n", FILE_APPEND | LOCK_EX);
    exit(0);
    }

// ----------------------------------------------------------------------------
// MODO WEB
// ----------------------------------------------------------------------------
header("Content-Type: text/plain; charset=UTF-8");
$accion  = isset($_REQUEST["accion"]) ? (string)$_REQUEST["accion"] : "estado";
$es_post = (isset($_SERVER["REQUEST_METHOD"]) && $_SERVER["REQUEST_METHOD"] == "POST");

mysqli_report(MYSQLI_REPORT_OFF);
include("variables_globales.php");
$link = @mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
if(!$link)
    {
    echo "ERROR: no se pudo conectar a la base.\n";
    exit;
    }

function valor_interruptor_dsft($codigo = 6)
    {
    global $link;
    $codigo = (int)$codigo;
    $r = mysqli_query($link, "SELECT VALOR1 AS VALOR1 FROM parametros_generales WHERE CODIGO = ".$codigo);
    if(!$r)
        return "ERROR";
    $fila = mysqli_fetch_assoc($r);
    if(!$fila)
        return "SIN FILA";
    return (string)$fila["VALOR1"];
    }

if($accion == "estado")
    {
    echo "interruptor=".valor_interruptor_dsft()."\n";
    echo "interruptor7=".valor_interruptor_dsft(7)." interruptor8=".valor_interruptor_dsft(8)." interruptor9=".valor_interruptor_dsft(9)." interruptor10=".valor_interruptor_dsft(10)."\n";
    echo "hora_servidor=".date("Y-m-d H:i:s")."\n";
    $lista = glob($dir_lotes."/prueba_lector_*.txt");
    $total = is_array($lista) ? count($lista) : 0;
    for($i=1; $i<=$total; $i++)
        {
        $texto = (string)file_get_contents($lista[$i-1]);
        echo "lote=".substr(basename($lista[$i-1]), 14, 16)." renglones=".(substr_count($texto, "\n") - substr_count($texto, "FIN grupo"))." grupos_terminados=".substr_count($texto, "FIN grupo")." modificado=".date("H:i:s", (int)filemtime($lista[$i-1]))."\n";
        }
    exit;
    }

if($accion == "interruptor")
    {
    if(!$es_post)
        {
        echo "ERROR: el interruptor solo cambia por POST.\n";
        exit;
        }
    $valor  = (isset($_POST["valor"]) && (string)$_POST["valor"] === "1") ? "1" : "0";
    $cual   = isset($_POST["codigo"]) ? (int)$_POST["codigo"] : 6;
    if($cual < 6 || $cual > 10)
        {
        echo "ERROR: solo se pueden cambiar los interruptores del 6 al 10.\n";
        exit;
        }
    $r = mysqli_query($link, "UPDATE parametros_generales SET VALOR1 = '".$valor."' WHERE CODIGO = ".$cual);
    echo ($r ? "OK" : "ERROR: ".mysqli_error($link))."\n";
    echo "interruptor".$cual."=".valor_interruptor_dsft($cual)."\n";
    exit;
    }

if($accion == "lanzar")
    {
    if(!$es_post)
        {
        echo "ERROR: un lote solo se lanza por POST.\n";
        exit;
        }
    $partes  = explode(",", isset($_POST["codigos"]) ? (string)$_POST["codigos"] : "");
    $codigos = array();
    $total   = count($partes);
    for($i=1; $i<=$total; $i++)
        {
        $c = (int)trim($partes[$i-1]);
        if($c > 0 && !in_array($c, $codigos, true))
            $codigos[] = $c;
        }
    $total = count($codigos);
    if($total == 0 || $total > 400)
        {
        echo "ERROR: se esperan de 1 a 400 códigos de adjunto.\n";
        exit;
        }
    $grupos = isset($_POST["grupos"]) ? (int)$_POST["grupos"] : 2;
    if($grupos < 1) $grupos = 1;
    if($grupos > 3) $grupos = 3;
    if($grupos > $total) $grupos = $total;
    $lote = bin2hex(random_bytes(8));
    for($g=1; $g<=$grupos; $g++)
        {
        $argumentos = "";
        for($i=1; $i<=$total; $i++)
            if((($i - 1) % $grupos) == ($g - 1))
                $argumentos .= " ".$codigos[$i-1];
        $comando = "nohup php ".escapeshellarg(__FILE__)." lote ".$lote.$argumentos." > /dev/null 2>&1 &";
        exec($comando);
        }
    echo "OK\nlote=".$lote."\nadjuntos=".$total."\ngrupos=".$grupos."\ninterruptor=".valor_interruptor_dsft()."\n";
    exit;
    }

if($accion == "resultado")
    {
    $lote = isset($_GET["lote"]) ? (string)$_GET["lote"] : "";
    if(!preg_match('/^[a-f0-9]{16}$/', $lote))
        {
        echo "ERROR: lote no válido.\n";
        exit;
        }
    $archivo = $dir_lotes."/prueba_lector_".$lote.".txt";
    echo is_file($archivo) ? (string)file_get_contents($archivo) : "SIN RESULTADOS TODAVIA\n";
    exit;
    }

if($accion == "detalle")
    {
    $codigo  = isset($_GET["codigo"]) ? (int)$_GET["codigo"] : 0;
    $archivo = ultimo_archivo_dsft("/tmp/final_".$codigo."_*_definitivo.json");
    $res     = resumen_json_dsft($archivo);
    if(!$res["OK"])
        {
        echo "SIN JSON para el adjunto ".$codigo."\n";
        exit;
        }
    echo "archivo=".basename($archivo)."\nlineas=".$res["LINEAS"]." total=".number_format($res["TOTAL"], 2, ".", "")." rangos=".$res["RANGOS"]." cajas_rango=".$res["CAJASRANGO"]."\n";
    echo "caja|tipo|rango|lineas|ramos|total\n";
    $total = count($res["CAJAS"]);
    for($i=1; $i<=$total; $i++)
        echo $res["CAJAS"][$i-1]."\n";
    echo "meta=".$res["META"]."\n";
    $total = count($res["ALERTAS"]);
    for($i=1; $i<=$total; $i++)
        echo "alerta|".$res["ALERTAS"][$i-1]."\n";
    exit;
    }

if($accion == "log")
    {
    $codigo  = isset($_GET["codigo"]) ? (int)$_GET["codigo"] : 0;
    $cuantas = isset($_GET["lineas"]) ? (int)$_GET["lineas"] : 80;
    if($cuantas < 1) $cuantas = 80;
    if($cuantas > 400) $cuantas = 400;
    $archivo = ultimo_archivo_dsft("/tmp/final_log_".$codigo."_*.txt");
    if($archivo == "")
        {
        echo "SIN LOG para el adjunto ".$codigo."\n";
        exit;
        }
    $lineas = explode("\n", (string)file_get_contents($archivo));
    $total  = count($lineas);
    $desde  = ($total > $cuantas) ? ($total - $cuantas + 1) : 1;
    echo "archivo=".basename($archivo)."\n";
    for($i=$desde; $i<=$total; $i++)
        echo $lineas[$i-1]."\n";
    exit;
    }

// Costo guardado de cada factura leida en los ultimos dias (solo SELECT).
// Un renglon por factura: codigo|adjunto|fecha|finca|lineas|tipo de extraccion|
// tokens entrada 1|salida 1|cache|entrada 2|salida 2|claves de costo y tiempo de METADATOS.
if($accion == "costos")
    {
    $dias = isset($_GET["dias"]) ? (int)$_GET["dias"] : 7;
    if($dias < 1) $dias = 1;
    if($dias > 400) $dias = 400;
    $sql = "SELECT ff.CODIGO AS CODIGO, ff.CODIGOADJUNTO AS CODIGOADJUNTO, ff.FECHAREGISTRO AS FECHAREGISTRO, ff.FINCA AS FINCA,
            ff.TOKENS_INPUT_1 AS T1E, ff.TOKENS_OUTPUT_1 AS T1S, ff.TOKENS_CACHE_READ AS TCACHE,
            ff.TOKENS_INPUT_2 AS T2E, ff.TOKENS_OUTPUT_2 AS T2S, ff.RESPUESTACLAUDE2 AS DEFINITIVO,
            (SELECT COUNT(*) FROM detalle_factura_finca d WHERE d.CODIGOFACTURAFINCA = ff.CODIGO) AS LINEAS
        FROM factura_finca ff
        WHERE ff.FECHAREGISTRO >= DATE_SUB(NOW(), INTERVAL ".$dias." DAY)
        ORDER BY ff.CODIGO";
    $r = mysqli_query($link, $sql);
    if(!$r)
        {
        echo "ERROR: ".mysqli_error($link)."\n";
        exit;
        }
    echo "codigo|adjunto|fecha|finca|lineas|tipo|t1e|t1s|cache|t2e|t2s|metadatos\n";
    while($fila = mysqli_fetch_assoc($r))
        {
        $tipo  = "";
        $extra = "";
        $j     = json_decode((string)$fila["DEFINITIVO"], true);
        if(is_array($j) && isset($j["METADATOS"]) && is_array($j["METADATOS"]))
            {
            $claves = array_keys($j["METADATOS"]);
            $total  = count($claves);
            for($i=1; $i<=$total; $i++)
                {
                $clave = $claves[$i-1];
                $valor = $j["METADATOS"][$clave];
                if($clave == "TIPO_EXTRACCION")
                    $tipo = (string)$valor;
                else if((strpos($clave, "COSTO") !== false || strpos($clave, "TIEMPO") !== false || $clave == "TEXTO_ORDENADO" || $clave == "TEXTO_ORDENADO_REPETIDAS") && !is_array($valor))
                    $extra .= $clave."=".$valor.";";
                }
            }
        echo $fila["CODIGO"]."|".$fila["CODIGOADJUNTO"]."|".$fila["FECHAREGISTRO"]."|".substr(str_replace("|", " ", (string)$fila["FINCA"]), 0, 24)."|".$fila["LINEAS"]."|".$tipo."|".(int)$fila["T1E"]."|".(int)$fila["T1S"]."|".(int)$fila["TCACHE"]."|".(int)$fila["T2E"]."|".(int)$fila["T2S"]."|".$extra."\n";
        }
    exit;
    }

echo "ERROR: acción no válida.\n"; 