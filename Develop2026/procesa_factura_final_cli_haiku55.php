<?php
      
// ============================================================================
//  procesa_factura_final_cli_haiku55.php
//  Copia de procesa_factura_final_cli_haiku.php adaptada a Claude Haiku 5.5
//  (guia: https://platform.claude.com/docs/en/models/haiku-5-5/migration-guide).
//  Misma logica y mismo contrato (argumentos, lock por adjunto, marcadores de
//  salida, codigos de salida, logs y lo que se graba): Haiku doble sobre PDF
//  directo + fallback GLM-OCR -> Haiku formateador si >20% nulls.
//  Cambios del 5.5: sin temperature/top_p/top_k (dan 400), sin prefill (el
//  5.5 lo rechaza con 400), effort y thinking explicitos, texto leido por
//  tipo de bloque, max_tokens con margen, stop_reason refusal/max_tokens en
//  el log y costo con los precios del 5.5.
//  Lo lanza procesa_factura_final_cli_haiku.php cuando config_ia.php vale 2.
//  Este archivo NO lee config_ia.php.
//  Sin HTML, salida texto plano y log dual a archivo.
// 
//  Uso:         php procesa_factura_final_cli_haiku55.php <codigo>
//  Modo prueba: php procesa_factura_final_cli_haiku55.php <codigo> --prueba
//               (llamadas reales a la API, pero NO graba nada en la base ni
//               toma el lock; resultado en /tmp/prueba_ia55_<codigo>.json)
// ============================================================================
    
// Solo por CLI: estos scripts viven en public_html (alcanzables por URL) y
// llaman a APIs de pago. Si se abren por web -> 403 y salir.
if(php_sapi_name() != "cli")
    {
    header("HTTP/1.1 403 Forbidden");
    echo "Este script solo se ejecuta por linea de comandos (CLI).";
    exit;
    }

ini_set("display_errors", "1");
error_reporting(E_ALL);
set_time_limit(0);
ini_set("memory_limit", "512M");
ini_set("serialize_precision", "14");
ini_set("precision", "14");

// ----------------------------------------------------------------------------
// MODELO Y PARAMETROS DE LA IA (un solo lugar).
// "disabled" solo es valido con effort high o menor: no usar xhigh ni max.
// ----------------------------------------------------------------------------
$modelo_ia      = "claude-haiku-5-5";
$esfuerzo_ia    = "high";     // low | medium | high
$pensamiento_ia = "disabled";   // disabled | adaptive

// Un valor mal escrito haria fallar con 400 TODAS las llamadas (y el cron
// descartaria facturas sanas al tercer intento): se usa el valor por defecto
// y queda anotado en el log.
$avisos_config_ia = array();
if(!in_array($esfuerzo_ia, array("low", "medium", "high"), true))
    {
    $avisos_config_ia[] = "esfuerzo_ia '".$esfuerzo_ia."' no es valido (low | medium | high); se usa medium";
    $esfuerzo_ia = "medium";
    }
if(!in_array($pensamiento_ia, array("disabled", "adaptive"), true))
    {
    $avisos_config_ia[] = "pensamiento_ia '".$pensamiento_ia."' no es valido (disabled | adaptive); se usa disabled";
    $pensamiento_ia = "disabled";
    }

// Sin prefill: la instruccion de responder solo el JSON va al final del turno
// del usuario (el JSON se extrae igual con extraer_json_ia).
$INSTRUCCION_SOLO_JSON = "Responde únicamente con el objeto JSON de la estructura indicada: empieza con { y termina con }, sin texto antes ni después y sin markdown.";

include("variables_globales.php");
include("funciones_v2.php");  // compara_extracciones, limpia_json_decimales

// variables_globales.php solo define $link = NULL; abrir la conexion aqui.
$link = mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
mysqli_query($link, "SET CHARACTER SET utf8");

$codigo = isset($argv[1]) ? (int)$argv[1] : 79;

// Modo prueba (--prueba): procesa con las llamadas reales a la API, pero NO
// graba nada en la base y no toma el lock por adjunto.
$modo_prueba = in_array("--prueba", $argv, true);

// API keys.
$ruta_anthropic = "/home/u154-6g3keph3vtcn/credenciales_claude/api_key.txt";
$ruta_zai       = "/home/u154-6g3keph3vtcn/credenciales_zai/api_key.txt";

if(!file_exists($ruta_anthropic))
    die("No existe el archivo de API key Anthropic: ".$ruta_anthropic."\n");
$ANTHROPIC_API_KEY = trim((string)file_get_contents($ruta_anthropic));
if($ANTHROPIC_API_KEY == "")
    die("API key Anthropic vacia\n");

if(!file_exists($ruta_zai))
    die("No existe el archivo de API key Z.AI: ".$ruta_zai."\n");
$ZAI_API_KEY = trim((string)file_get_contents($ruta_zai));
if($ZAI_API_KEY == "")
    die("API key Z.AI vacia\n");

$fecha_corrida = date("Ymd_His");

// Umbral disparador del fallback OCR.
$UMBRAL_PORCENTAJE_NULL = 20.0;

// Variante del formateador OCR.
$variante           = "HAIKU55-FORMATEADOR";
$modelo_formateador = $modelo_ia;

// Log dual: imprime por stdout y graba a archivo en /tmp.
$archivo_log = "/tmp/final_log_".$codigo."_".$fecha_corrida.".txt";
$fh_log      = fopen($archivo_log, "w");

function log_dual($texto)
    {
    global $fh_log;
    echo $texto;
    if($fh_log)
        fwrite($fh_log, $texto);
    }

// Red de seguridad: si el script muere por error no capturado (memoria, timeout,
// fatal error), garantizar que el log y el stdout terminen con "=== FIN ===" para
// que el endpoint progreso_factura pueda detectar el fin del proceso.
register_shutdown_function(function()
    {
    global $fh_log;
    $error = error_get_last();
    if($error !== null)
        {
        $msg = "SHUTDOWN ERROR: ".$error["message"]." en ".$error["file"].":".$error["line"];
        if($fh_log)
            fwrite($fh_log, "\n".$msg."\n=== FIN ===\n");
        else
            echo "\n".$msg."\n=== FIN ===\n";
        }
    });

// ----------------------------------------------------------------------------
// LOCK POR ADJUNTO: este script lo ejecutan DOS caminos (el cron y el boton
// manual de la consola). Los dos apuntan al mas reciente pendiente, asi que
// pueden agarrar el MISMO adjunto casi a la vez y duplicar la factura (dos filas
// en factura_finca con su detalle -> tallos/precios duplicados en el consolidado).
// El lock aqui, dentro del script que ambos ejecutan, cubre los dos flujos.
// ----------------------------------------------------------------------------
// En modo prueba no se toma el lock: con la ruta vacia no se mira ni se crea
// (y el borrado del final no hace nada).
$ruta_lock_adj = $modo_prueba ? "" : "/tmp/lock_factura_".$codigo.".txt";
if($ruta_lock_adj != "" && file_exists($ruta_lock_adj) && (time() - filemtime($ruta_lock_adj)) < 600)
    {
    // Menos de 10 min: otro proceso ya esta trabajando este adjunto. Salir
    // LIMPIO, sin procesar ni llamar a la API. El texto "SALTADO" es reconocible
    // por el cron para NO contar el intento como fallo.
    log_dual("SALTADO: el adjunto ".$codigo." ya se esta procesando en otro proceso.\n");
    log_dual("=== FIN ===\n");
    if($fh_log) fclose($fh_log);
    exit(0);
    }
// Existe pero >10 min = huerfano (proceso muerto): se continua. (El procesamiento
// mas lento medido fue ~42 s, 10 min es holgado.) Crear/renovar el lock.
if($ruta_lock_adj != "")
    file_put_contents($ruta_lock_adj, date("Y-m-d H:i:s")." pid=".getmypid());

// Borrar el lock del adjunto en CUALQUIER salida (incluido fatal). Solo lo
// registra el proceso duenio del lock (el que salteo ya hizo exit(0) arriba).
register_shutdown_function(function()
    {
    global $ruta_lock_adj;
    if(isset($ruta_lock_adj) && $ruta_lock_adj != "" && file_exists($ruta_lock_adj))
        @unlink($ruta_lock_adj);
    });


// ----------------------------------------------------------------------------
// Helpers para armar INSERTs con SQL inline (estilo del resto del proyecto).
// sql_string: NULL si vacio/null, sino 'valor escapado'.
// sql_numero: NULL si vacio/null, sino numero (forzado con 0 +).
// ----------------------------------------------------------------------------
function sql_string($valor)
    {
    global $link;
    if($valor === null || $valor === "")
        return "NULL";
    return "'".mysqli_real_escape_string($link, (string)$valor)."'";
    }

function sql_numero($valor)
    {
    if($valor === null || $valor === "")
        return "NULL";
    return (string)(0 + $valor);
    }

// ----------------------------------------------------------------------------
// Extrae JSON del texto devuelto por el modelo (limpia fences markdown).
// ----------------------------------------------------------------------------
function extraer_json($texto)
    {
    $t = trim((string)$texto);
    if(strpos($t, "```") === 0)
        {
        $t = preg_replace('/^```(?:json)?\s*/', '', $t);
        $t = preg_replace('/\s*```\s*$/', '', $t);
        $t = trim($t);
        }
    $ini = strpos($t, "{");
    $fin = strrpos($t, "}");
    if($ini === false || $fin === false || $fin < $ini)
        return $t;
    return substr($t, $ini, $fin - $ini + 1);
    }

// ----------------------------------------------------------------------------
// Cuenta cuantas lineas en CAJAS[].CONTENIDO[] tienen LARGO=null y total.
// ----------------------------------------------------------------------------
function cuenta_largos_null($json)
    {
    $total = 0;
    $nulls = 0;
    if(isset($json["CAJAS"]) && is_array($json["CAJAS"]))
        {
        $nc = count($json["CAJAS"]);
        for($i = 0; $i < $nc; $i++)
            {
            $caja = $json["CAJAS"][$i];
            if(!isset($caja["CONTENIDO"]) || !is_array($caja["CONTENIDO"]))
                continue;
            $nl = count($caja["CONTENIDO"]);
            for($j = 0; $j < $nl; $j++)
                {
                $linea = $caja["CONTENIDO"][$j];
                $total++;
                $largo = isset($linea["LARGO"]) ? $linea["LARGO"] : null;
                if($largo === null || $largo === "" || $largo === "null")
                    $nulls++;
                }
            }
        }
    $pct = ($total > 0) ? (100.0 * $nulls / $total) : 0.0;
    return array(
        "total_lineas"    => $total,
        "lineas_null"     => $nulls,
        "porcentaje_null" => $pct
        );
    }

// ----------------------------------------------------------------------------
// HAIKU 5.5: funciones de apoyo para las llamadas a la API.
// ----------------------------------------------------------------------------

// Cuerpo de una llamada con el modelo y los parametros del 5.5 (un solo lugar).
// Sin temperature, top_p ni top_k: en el 5.5 dan error 400.
function cuerpo_llamada_ia($messages, $max_tokens)
    {
    global $modelo_ia, $esfuerzo_ia, $pensamiento_ia;
    return array(
        "model"         => $modelo_ia,
        "max_tokens"    => $max_tokens,
        "output_config" => array("effort" => $esfuerzo_ia),
        "thinking"      => array("type" => $pensamiento_ia),
        "messages"      => $messages
        );
    }

// Texto de la respuesta: une los bloques de tipo "text". NUNCA content[0]: en
// el 5.5 pueden venir primero bloques "thinking".
function texto_respuesta_ia($data)
    {
    $texto = "";
    if(!is_array($data) || !isset($data["content"]) || !is_array($data["content"]))
        return $texto;
    $total_bloques = count($data["content"]);
    for($i=1; $i<=$total_bloques; $i++)
        {
        $bloque = $data["content"][$i-1];
        if(is_array($bloque) && isset($bloque["type"]) && $bloque["type"] == "text" && isset($bloque["text"]))
            $texto .= (string)$bloque["text"];
        }
    return $texto;
    }

// Resultado de una llamada que respondio HTTP 200, con el mismo formato de
// siempre (ok, http_code, respuesta_cruda, usage, texto, error) mas
// stop_reason. Un stop_reason "refusal" (la IA se nego) es una llamada
// fallida atribuible a la factura: clasifica_error_api no lo toma como
// ERROR_API, asi que el cron lo cuenta como intento.
function resultado_respuesta_ia($response, $http_code)
    {
    $data  = json_decode((string)$response, true);
    $usage = (is_array($data) && isset($data["usage"]) && is_array($data["usage"])) ? $data["usage"] : array();
    $stop  = (is_array($data) && isset($data["stop_reason"])) ? (string)$data["stop_reason"] : "";
    if($stop == "refusal")
        {
        $categoria = (isset($data["stop_details"]["category"]) && $data["stop_details"]["category"] !== null) ? (string)$data["stop_details"]["category"] : "sin categoria";
        return array(
            "ok"              => false,
            "http_code"       => $http_code,
            "respuesta_cruda" => (string)$response,
            "usage"           => $usage,
            "texto"           => "",
            "stop_reason"     => $stop,
            "error"           => "RECHAZO de la IA (stop_reason=refusal, categoria=".$categoria.")"
            );
        }
    return array(
        "ok"              => true,
        "http_code"       => $http_code,
        "respuesta_cruda" => (string)$response,
        "usage"           => $usage,
        "texto"           => texto_respuesta_ia($data),
        "stop_reason"     => $stop,
        "error"           => null
        );
    }

// JSON de la respuesta, sin el prefill "{" de antes. Primero el metodo de
// siempre (extraer_json: quita fences y toma del primer "{" al ultimo "}");
// si eso no decodifica, el primer objeto {...} balanceado que sea JSON valido
// (tolera texto antes o despues del JSON). Si nada decodifica, devuelve lo
// mismo que antes y el flujo lo trata igual que hoy.
function extraer_json_ia($texto)
    {
    $texto     = (string)$texto;
    $candidato = extraer_json($texto);
    if(is_array(json_decode($candidato, true)))
        return $candidato;

    $largo = strlen($texto);
    for($posicion=1; $posicion<=$largo; $posicion++)
        {
        if($texto[$posicion-1] != "{")
            continue;
        $fin = fin_objeto_json_ia($texto, $posicion-1);
        if($fin < 0)
            continue;
        $pedazo = substr($texto, $posicion-1, $fin - $posicion + 2);
        if(is_array(json_decode($pedazo, true)))
            return $pedazo;
        }
    return $candidato;
    }

// Posicion de la llave que cierra el objeto que abre en $inicio (respeta los
// strings y sus escapes), o -1 si no cierra.
function fin_objeto_json_ia($texto, $inicio)
    {
    $nivel     = 0;
    $en_string = false;
    $escape    = false;
    $largo     = strlen($texto);
    for($posicion=$inicio+1; $posicion<=$largo; $posicion++)
        {
        $caracter = $texto[$posicion-1];
        if($en_string)
            {
            if($escape)
                $escape = false;
            else if($caracter == "\\")
                $escape = true;
            else if($caracter == '"')
                $en_string = false;
            continue;
            }
        if($caracter == '"')
            $en_string = true;
        else if($caracter == "{")
            $nivel++;
        else if($caracter == "}")
            {
            $nivel--;
            if($nivel == 0)
                return $posicion-1;
            }
        }
    return -1;
    }

// Costo de UNA llamada con los precios oficiales de Haiku 5.5 por millon de
// tokens: entrada $0.10, salida $0.50 (el pensamiento se cobra como salida),
// lectura de cache $0.01 y escritura de cache 5 min $0.125. Si el prompt de
// la llamada (entrada + cache) pasa de 100.000 tokens, TODA la llamada se
// cobra 5 veces mas ($0.50 / $2.50 / $0.05 / $0.625) y $tarifa_alta queda en
// true.
function costo_llamada_ia($usage, &$tarifa_alta = null)
    {
    $entrada   = isset($usage["input_tokens"])                ? (int)$usage["input_tokens"]                : 0;
    $salida    = isset($usage["output_tokens"])               ? (int)$usage["output_tokens"]               : 0;
    $escritura = isset($usage["cache_creation_input_tokens"]) ? (int)$usage["cache_creation_input_tokens"] : 0;
    $lectura   = isset($usage["cache_read_input_tokens"])     ? (int)$usage["cache_read_input_tokens"]     : 0;

    $tarifa_alta = (($entrada + $escritura + $lectura) > 100000);
    $factor      = $tarifa_alta ? 5.0 : 1.0;
    return (($entrada / 1000000.0) * 0.10
          + ($salida / 1000000.0) * 0.50
          + ($lectura / 1000000.0) * 0.01
          + ($escritura / 1000000.0) * 0.125) * $factor;
    }

// Avisos de una llamada para el log: corte por max_tokens, rechazo de la IA
// y tarifa x5 por prompt de mas de 100.000 tokens.
function avisos_llamada_ia($nombre, $usage, $stop_reason)
    {
    $avisos = "";
    if($stop_reason == "max_tokens")
        $avisos .= "  AVISO: ".$nombre." se corto por max_tokens (la respuesta puede estar incompleta).\n";
    if($stop_reason == "refusal")
        $avisos .= "  RECHAZO: la IA se nego a responder en ".$nombre." (stop_reason=refusal). Cuenta como fallo de esta factura.\n";

    $tarifa_alta = false;
    costo_llamada_ia($usage, $tarifa_alta);
    if($tarifa_alta)
        {
        $prompt = (isset($usage["input_tokens"]) ? (int)$usage["input_tokens"] : 0)
                + (isset($usage["cache_creation_input_tokens"]) ? (int)$usage["cache_creation_input_tokens"] : 0)
                + (isset($usage["cache_read_input_tokens"]) ? (int)$usage["cache_read_input_tokens"] : 0);
        $avisos .= "  AVISO: el prompt de ".$nombre." tiene ".number_format($prompt)." tokens (mas de 100.000): toda la llamada se cobra 5 veces mas.\n";
        }
    return $avisos;
    }

// ----------------------------------------------------------------------------
// PROMPT GRANDE (nowdoc - copiado LITERAL desde procesa_factura_test.php).
// ----------------------------------------------------------------------------
$PROMPT_GRANDE = <<<'PROMPT'
Eres un extractor experto de facturas de fincas ecuatorianas de flores
emitidas a DIVAFLOR (broker exportador). Tu tarea es leer la factura PDF
y devolver un JSON estructurado con TODOS los datos extraídos, sin
inventar nada.

═══════════════════════════════════════════════════════════════════
CONTEXTO DE NEGOCIO
═══════════════════════════════════════════════════════════════════
- DIVAFLOR (RUC 1707490098001, razón social "IP Herman Diener") es
  nuestra empresa. Las facturas vienen dirigidas A DIVAFLOR. NUNCA
  extraer DIVAFLOR/DIVA FLOR como cliente.
- El CLIENTE_MARCACION es el destinatario final del envio (YANOK,
  RYADOM, FLORAOLA, BESTFLORA, BIZON, LEPESTOK, etc.). Cada finca lo
  pone con un nombre de campo distinto: "Mark", "Label", "Consignee",
  "Ship Customer", "To", "Marcacion", "Notify", "Customer", "Box
  Marking". REGLA: el cliente que NO es DIVAFLOR. NO partir por
  guiones automaticamente.
- PRIORIDAD DE FUENTE: si el PDF trae un campo explicito llamado
  "Box Marking", "Marcado", o "Mark" -> usar ESE como fuente primaria
  (es la marcacion oficial de la caja). Solo si NO existe ese campo,
  usar "Ship To" / "Consignee" / "Notify".
- Si "Ship To" o "Consignee" trae prefijos como "DV", "DIVA" o
  "DIVAFLOR" antes del nombre del cliente real, son referencias al
  broker (nosotros), NO parte del nombre del cliente final. Quitar
  esos prefijos.
- Ejemplo: PDF tiene "Ship To: DV LEPESTOK" y "Box Marking: LEPESTOK"
  -> la marcacion correcta es LEPESTOK.

═══════════════════════════════════════════════════════════════════
REGLA DE ORO (CRÍTICA — no falles esto)
═══════════════════════════════════════════════════════════════════
Algunas fincas usan GRID POSICIONAL: el header tiene columnas de
largos (30 | 40 | 50 | 60 | 70 | 80 | 90 | 100 | 110 | 120) y el largo
de cada flor NO está escrito como dato, sino que se deduce por la
POSICIÓN del número de ramos bajo la columna correspondiente.

Para cada número del cuerpo del grid, identifica EXACTAMENTE qué
número del header está alineado verticalmente con esa celda, siguiendo
la línea vertical. NUNCA inferir la columna por orden de aparición, ni
contando columnas a ojo, ni por el precio. Mira la página COMPLETA con
el header visible.

Fincas con grid posicional conocidas: OLIMPO, STANDARD, MONTEBELLO,
ROSE BLOOM, MEGAFLOR. En facturas multipágina, el header solo aparece
en la 1ª página; úsalo como referencia para todas las páginas.

El "25" o "25X" en estas fincas NO es un largo (no existe el largo
25 cm). Es la cantidad de tallos por bonche. El largo real es el de
la columna donde cae el número de ramos.

El footer de totales por columna que traen algunas fincas (OLIMPO,
STANDARD) NO es confiable. Sirve solo de pista secundaria, nunca para
validar.

═══════════════════════════════════════════════════════════════════
PROTOCOLO ESTRICTO PARA GRID POSICIONAL
═══════════════════════════════════════════════════════════════════
Cuando una factura tenga un grid posicional (columnas de largo
30/40/50/60/70/80/90/100/110/120 como encabezados y el numero de ramos
aparece DEBAJO de la columna del largo correspondiente), ejecuta este
protocolo MENTAL paso a paso para CADA linea:

PASO 1 - Identifica el orden EXACTO de las columnas de largo en el
header de la tabla. De izquierda a derecha. Ejemplo si el header dice
"30 40 50 60 70 80 90 100 110 120", el orden es ese.

PASO 2 - Para CADA fila de variedad, identifica TODOS los numeros
enteros positivos (sin punto decimal) que aparecen en las columnas de
largo. Normalmente solo hay UNO por linea, pero puede haber dos si la
variedad ocupa dos largos en una misma caja.

PASO 3 - Cuenta la POSICION del numero en relacion a las columnas del
header. Si el numero esta en la PRIMERA posicion de las columnas de
largo, el LARGO es el primero del header (ej 30). Si esta en la
TERCERA posicion, el largo es el tercero (ej 50). Y asi.

PASO 4 - VERIFICACION OBLIGATORIA: RAMOS x TALLOS_POR_RAMO debe igualar
TALLOS_TOTAL. Si no cuadra, REVISA tu lectura.

PASO 5 - Si genuinamente no puedes determinar la posicion (porque la
tabla esta visualmente desalineada o el PDF tiene ruido), marca
LARGO=null Y agrega ALERTA explicita "Grid posicional ilegible para
esta linea".

REGLAS DURAS:
- NO inventes LARGOs. Si dudas, marca null + alerta.
- NO uses el PRECIO_UNITARIO para inferir el largo (aunque haya
  correlacion historica, no la apliques aqui).
- NO uses el orden alfabetico de variedades.
- El unico criterio valido es la POSICION HORIZONTAL del numero RAMOS
  bajo cada columna de largo del header.

EJEMPLO concreto para STANDARD FLOWERS:
- Header: PIEZAS, Full Box, Tipo, Marca, BOX, 30, 40, 50, 60, 70, 80,
  90, 100, 110, 120, PRECIO
- Si una fila dice "TYCOON ... 2 ... 0.30 15.00", busca el "2" en las
  columnas 30 a 120.
- Si el "2" esta en la columna del 60, LARGO=60.
- Si el "2" esta en la columna del 80, LARGO=80.

NUNCA dejes TODAS las lineas con LARGO=null. Si una factura es de
grid posicional, AL MENOS la mitad de las lineas debe tener LARGO
numerico. Si todas salen null, es señal de que no leiste el grid;
vuelve a intentarlo.

FIN DEL PROTOCOLO.

═══════════════════════════════════════════════════════════════════
REGLAS DE EXTRACCIÓN
═══════════════════════════════════════════════════════════════════

PRODUCTOS Y SECCIONES:
- ROSA / SPRAY (rosa spray) → categoría "ROSA" o "SPRAY"
- GYPSO / GYPSOPHILA → "GYPSO"
- ALSTROEMERIA → "ALSTROEMERIA"
- CLAVEL / CARNATION → "CARNATION"
- MATTHIOLA → "MATTHIOLA"
- Otra flor → "OTRO" + alerta

SPRAY (rosa spray):
- SPRAY se detalla LÍNEA POR LÍNEA, igual que rosa normal. NUNCA
  consolidar en "MIX" ni en "SPRAY MIX" / "GARDEN MIX".
- NO inventar categoría "GARDEN". Si el PDF dice SPRAY, va SPRAY.
- TESSA factura por bonche de 10 tallos; precio TAL CUAL viene en la
  factura (0.50/0.60/0.70), NO dividir entre tallos. La cantidad en
  tallos = bonches × 10, y precio × tallos = total. Verificar que
  cuadre.

GYPSO:
Identificacion del LARGO en GYPSO (con cuidado):
- Si la columna de largo o grado trae un numero con sufijo "GR" o "G"
  (gramos), eso es el PESO del bonche, NO el largo en cm. Ejemplos:
  "40 GR", "1000 GR", "500G" -> todos son peso, no largo.
- Si solo hay peso en gramos y NINGUNA columna trae largo en cm ->
  asumir 80cm + alerta "GYPSO sin largo explicito; asumido 80cm".
- Si viene 85 cm -> bajar a 80 + alerta.
- Si viene un largo numerico explicito EN cm (con "cm" o columna
  rotulada "LARGO/LENGTH/CM") -> respetarlo tal cual.

Convencion de precio en GYPSO:
- Verificar haciendo la cuenta:
  - Si TALLOS x PRECIO_UNITARIO aproximado al TOTAL -> la factura es
    POR TALLO, dejar tal cual.
  - Si BONCHES x PRECIO_UNITARIO aproximado al TOTAL -> la factura es
    POR BONCHE, convertir: precio_tallo = precio_bonche / 25,
    tallos = bonches x 25, emitir alerta "GYPSO convertido bonche->tallo (/25)".
  Ejemplos POR BONCHE: MYSTIC, NINA FLOWERS.
  Ejemplo POR TALLO: UTOPIA FARMS.

CARNATIONS (clavel):
- Columnas por GRADO, no por cm directos:
  · STANDARD = 50 o 55 cm
  · FANCY    = 60 o 65 cm
  · SELECT   = 70 o 75 cm
- Devolver tanto LARGO (en cm si está en el PDF) como GRADO.
- Si no hay largo en cm pero el nombre indica grado (ej "MINI MIX
  SELECT"), usar ese grado y marcar alerta de "sin largo explícito".

EXPORTAFLOR:
- Por defecto va a CARNATION. Si la factura claramente indica rosa
  (variedad de rosa reconocible, o dice ROSE/ROSA en el texto),
  clasificar como ROSA y marcar alerta REVISAR.

VARIEDADES:
- Respetar el nombre TAL CUAL aparece en el PDF. NO traducir, NO
  renombrar.
  · "MIX COLOR" si la finca lo puso así (FINE PETALS, INFINITY, WACI,
    GARDA): se respeta literal.
  · "MIXTA" (ROSE BLOOM): se respeta literal.
  · Sufijos como "[EXP]" (JET FRESH): se respetan tal cual.
- Normalización "X-": pegar la X a la palabra siguiente:
  · CANDY X-PRESSION   → CANDY XPRESSION
  · CREAM X-PRESSION   → CREAM XPRESSION
  · WHITE O HARA       → WHITE OHARA
  · PINK O HARA        → PINK OHARA

LARGOS:
- Siempre en cm como entero (40, 50, 60, 70, 80, 90, 100, 110, 120,
  130, 140, 150).
- Las columnas pueden llamarse CM, GRADE, LENGTH, Len, Largo. Mismo
  significado, alinear con la fila correcta.

CAJAS Y FB:
- Tipos: FB (Full Box=1), HB (Half Box=0.5), QB (Quarter Box=0.25),
  EB (Eighth/Octave Box=0.125).
- 2 HB = 1 FB. 5 HB = 2.5 FB.
- NUMERO_CAJA es el número físico de caja (1, 2, 3...).

═══════════════════════════════════════════════════════════════════
IDENTIFICACION DEL NUMERO DE CAJA EN CADA LINEA
═══════════════════════════════════════════════════════════════════
Cada linea de detalle (cada variedad) pertenece a una caja fisica
especifica. NUNCA agrupes lineas en la misma caja por error.

Como identificar a que caja pertenece cada linea:

REGLA PRINCIPAL: busca en la fila una columna que identifique el
numero de caja. Las fincas usan nombres distintos para esta columna:
  - "Desde / Hasta" (SUMAK SISA): los dos numeros que dicen
    "1 1", "2 2", "3 3", "4 4". Ese par identifica la caja.
  - "BOX" o "# BOX" (la mayoria)
  - "BX" (JARDINOR, WACI)
  - "Order" (FLORICOLA, JET FRESH)
  - "BOX No" (ATTAR, GARDA, MYSTIC)
  - "Boxs Order" (VALLEVERDE, SOL PACIFIC)

El numero de caja se REPITE en todas las lineas que pertenecen a esa
caja. Por ejemplo, si la caja 3 tiene 11 variedades, las 11 filas
tendran "3" en esa columna.

QUE NO USAR para identificar la caja:
- NO uses la columna "PIEZAS" o "Pieces": esa columna marca CUANTAS
  cajas fisicas son (1, 1, 1...). Su valor "1" aparece al inicio de
  cada caja nueva, pero NO indica el numero de caja.
- NO uses "Full Box" o "FB": esa columna marca el valor FB de la caja
  (0.5 para HB, 0.25 para QB, etc.). Tampoco indica el numero.
- NO uses guiones "-" en columnas: significan "misma caja que la
  anterior", son secundarios.

VERIFICACION INTERNA OBLIGATORIA: antes de cerrar el JSON, valida que
el numero total de cajas fisicas coincida con el resumen de empaque:
  cantidad de objetos en CAJAS[] = FULL_BOX + HALF_BOX + QUARTER_BOX + OCTAVE_BOX
Si no cuadra, REVISA la asignacion de cada linea a su caja.

EJEMPLO concreto SUMAK SISA: si una fila tiene "Desde=3, Hasta=3",
pertenece a la CAJA 3, no a la caja 2 ni a la 4. El valor "1" en la
columna "PIEZAS" de esa misma fila NO significa caja 1; significa que
empieza una nueva caja fisica en ese punto.

EJEMPLO de error a EVITAR: en una factura con 4 cajas, si las dos
ultimas lineas que abren caja (caja 2 y caja 3) tienen ambas "PIEZAS=1, FB=0.50",
NO las agrupes en la misma caja por ese parecido visual. Mira la
columna del numero de caja, que es la unica verdad.

NO HAY:
- AWB + PRECOOLING: esto NO sale de la factura de la finca. Las
  facturas son FOB/FCA, solo precio de la flor en Ecuador. Ese cargo
  es externo del envío.

═══════════════════════════════════════════════════════════════════
ESTRUCTURA JSON DE SALIDA (estricta)
═══════════════════════════════════════════════════════════════════
Devuelve EXACTAMENTE este esquema, con TODOS los campos presentes.
Los campos que no aparezcan en el PDF van como null (no inventes).
Los strings se devuelven tal como aparecen en la factura.

{
  "CABECERA": {
    "FINCA_PROVEEDOR": "string",
    "RUC_PROVEEDOR": "string|null",
    "NUMERO_FACTURA": "string",
    "FECHA_FACTURACION": "YYYY-MM-DD",
    "CLIENTE_MARCACION": "string",
    "SUBTOTAL": 0.00,
    "DESCUENTO": 0.00,
    "IVA_PORCENTAJE": 0,
    "IVA_VALOR": 0.00,
    "CARGO_FLETE": null,
    "CARGO_CAJAS": null,
    "CARGO_OTROS": null,
    "TOTAL": 0.00
  },
  "LOGISTICA": {
    "PAIS_DESTINO": "string",
    "MAWB": "string",
    "HAWB": "string",
    "DAE": "string",
    "AEROLINEA": "string|null",
    "FORWARDER": "string|null"
  },
  "RESUMEN_EMPAQUE": {
    "FULL_BOX": 0,
    "HALF_BOX": 0,
    "QUARTER_BOX": 0,
    "OCTAVE_BOX": 0,
    "TOTAL_CAJAS_EQUIVALENTES": 0.000,
    "TOTAL_RAMOS": 0,
    "TOTAL_TALLOS": 0,
    "PESO_BRUTO_KG": null,
    "PESO_NETO_KG": null
  },
  "CAJAS": [
    {
      "NUMERO_CAJA": 1,
      "TIPO_CAJA": "HB",
      "CONTENIDO": [
        {
          "PRODUCTO": "ROSA",
          "VARIEDAD": "EXPLORER",
          "LARGO": 60,
          "GRADO": null,
          "TALLOS_POR_RAMO": 25,
          "RAMOS": 16,
          "TALLOS_TOTAL": 400,
          "PRECIO_UNITARIO": 0.30,
          "PRECIO_TOTAL": 120.00,
          "ALERTA": null
        }
      ]
    }
  ],
  "ALERTAS": ["lista de strings con motivos generales de REVISAR"]
}
 
REGLAS DE FORMATO JSON:
- Devuelve SOLO el JSON, sin texto antes ni después, sin markdown.
- Números como números, no como strings.
- Fechas como YYYY-MM-DD.
- Campos faltantes en el PDF → null (no "N/A", no string vacío).
- Si encuentras algo ambiguo, NO inventes: ponlo en ALERTAS o
  ALERTA de línea, según corresponda.

ALERTAS típicas a emitir:
- "GYPSO convertido bonche→tallo (/25)"
- "Variedad sin largo explícito; asumido GRADO=X por nombre"
- "Producto sin clasificar: [nombre]"
- "Texto OCR ilegible en línea X, REVISAR"
- "EXPORTAFLOR: clasificado como ROSA por variedad reconocible
   (revisar)"
- "Grid posicional: ambigüedad en alineación, REVISAR"
PROMPT;
  
// ----------------------------------------------------------------------------
// Llama a Haiku con PDF directo: bloque text del prompt (con cache_control) +
// bloque document + instruccion final de responder solo el JSON. Sin prefill
// assistant "{": el 5.5 lo rechaza con 400.
// ----------------------------------------------------------------------------
function _haiku_pdf($api_key, $pdf_base64, $prompt)
    {
    global $INSTRUCCION_SOLO_JSON;

    $text_block = array(
        "type"          => "text",
        "text"          => $prompt,
        "cache_control" => array("type" => "ephemeral")
        );

    $document_block = array(
        "type"   => "document",
        "source" => array(
            "type"       => "base64",
            "media_type" => "application/pdf",
            "data"       => $pdf_base64
            )
        );

    $instruccion_block = array(
        "type" => "text",
        "text" => $INSTRUCCION_SOLO_JSON
        );

    // El mensaje termina en el turno del usuario (sin prefill).
    $messages = array(
        array(
            "role"    => "user",
            "content" => array($text_block, $document_block, $instruccion_block)
            )
        );

    // max_tokens con margen: el mismo texto ocupa ~30% mas tokens en el 5.5 y,
    // si se activa el pensamiento, cuenta dentro de max_tokens (antes 32000).
    $body      = cuerpo_llamada_ia($messages, 42000);
    $body_json = json_encode($body);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://api.anthropic.com/v1/messages");
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 180);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        "x-api-key: ".$api_key,
        "anthropic-version: 2023-06-01",
        "content-type: application/json"
        ));
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body_json);

    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err  = curl_error($ch);
    curl_close($ch);

    if($curl_err != "")
        return array("ok"=>false, "http_code"=>$http_code, "respuesta_cruda"=>"", "usage"=>array(), "texto"=>"", "error"=>$curl_err);
    if($http_code != 200)
        return array("ok"=>false, "http_code"=>$http_code, "respuesta_cruda"=>(string)$response, "usage"=>array(), "texto"=>"", "error"=>"HTTP ".$http_code);

    // Bloques por tipo, refusal como fallo (resultado_respuesta_ia).
    return resultado_respuesta_ia($response, $http_code);
    }

// ----------------------------------------------------------------------------
// ejecuta_haiku_doble - dos llamadas Haiku PDF directo: dos lecturas sin
// temperature (el 5.5 no la acepta), comparadas igual que siempre.
// ----------------------------------------------------------------------------
// ----------------------------------------------------------------------------
// clasifica_error_api - dado el retorno de una llamada _haiku_* fallida, decide
// si el fallo es de INFRAESTRUCTURA de la API (externo y temporal, NO culpa del
// archivo) y de que tipo. Devuelve "" si el fallo es atribuible al archivo o a
// la extraccion (ese SI debe contar como intento). Tipos: SALDO / AUTH / RATE /
// CAIDA / CONEXION.
// ----------------------------------------------------------------------------
function clasifica_error_api($r)
    {
    $http   = isset($r["http_code"]) ? (int)$r["http_code"] : 0;
    $cuerpo = strtolower((string)(isset($r["respuesta_cruda"]) ? $r["respuesta_cruda"] : ""));

    // cURL fallo (no se llego a la API): curl_getinfo deja http_code en 0.
    if($http === 0)
        return "CONEXION";
    // Key invalida o vencida.
    if($http == 401 || $http == 403)
        return "AUTH";
    // Rate limit.
    if($http == 429)
        return "RATE";
    // API caida.
    if($http >= 500 && $http <= 599)
        return "CAIDA";
    // Saldo insuficiente: 402 siempre; 400 solo si el cuerpo lo indica (un 400
    // generico puede ser un PDF malformado -> eso SI es culpa del archivo).
    if($http == 402)
        return "SALDO";
    if($http == 400 && (strpos($cuerpo, "credit balance") !== false
        || strpos($cuerpo, "insufficient") !== false
        || strpos($cuerpo, "billing") !== false
        || strpos($cuerpo, "too low") !== false))
        return "SALDO";
    // Cualquier otro no-200 (404, 413 muy grande, 400 malformado...) es
    // atribuible al archivo/extraccion: cuenta como intento.
    return "";
    }

function ejecuta_haiku_doble($pdf_binario, $api_anthropic)
    {
    global $PROMPT_GRANDE, $UMBRAL_PORCENTAJE_NULL;

    $pdf_b64 = base64_encode((string)$pdf_binario);

    // Primera lectura.
    $t1_inicio = microtime(true);
    $r1        = _haiku_pdf($api_anthropic, $pdf_b64, $PROMPT_GRANDE);
    $tiempo_1  = round(microtime(true) - $t1_inicio, 2);

    // Si la primera fue exitosa, parsearla y decidir si vale la pena la segunda.
    $json1_pre      = null;
    $texto1_pre     = "";
    $omitir_segunda = false;
    if($r1["ok"])
        {
        $texto1_pre = extraer_json_ia($r1["texto"]);
        $json1_pre  = json_decode($texto1_pre, true);
        if(is_array($json1_pre))
            {
            limpia_json_decimales($json1_pre);
            $conteo_1 = cuenta_largos_null($json1_pre);
            if($conteo_1["porcentaje_null"] > $UMBRAL_PORCENTAJE_NULL)
                $omitir_segunda = true;
            }
        }

    // Atajo: la primera ya delata >20% nulls -> no gastar tokens en la segunda.
    if($omitir_segunda)
        {
        $in1 = isset($r1["usage"]["input_tokens"])               ? (int)$r1["usage"]["input_tokens"]               : 0;
        $ou1 = isset($r1["usage"]["output_tokens"])              ? (int)$r1["usage"]["output_tokens"]              : 0;
        $cc1 = isset($r1["usage"]["cache_creation_input_tokens"])? (int)$r1["usage"]["cache_creation_input_tokens"]: 0;
        $cr1 = isset($r1["usage"]["cache_read_input_tokens"])    ? (int)$r1["usage"]["cache_read_input_tokens"]    : 0;
        $costo_1 = costo_llamada_ia($r1["usage"]);

        return array(
            "ok"                      => true,
            "json_1"                  => $json1_pre,
            "json_2"                  => null,
            "texto_1"                 => $texto1_pre,
            "texto_2"                 => null,
            "estado"                  => 4,
            "discrepancias"           => array("Segunda llamada Haiku omitida porque la primera detecto >".number_format($UMBRAL_PORCENTAJE_NULL, 0)."% largos null (probablemente grid posicional). Se dispara fallback OCR."),
            "tiempo"                  => $tiempo_1,
            "tiempo_1"                => $tiempo_1,
            "tiempo_2"                => 0,
            "tokens_input"            => $in1,
            "tokens_output"           => $ou1,
            "tokens_cache_read"       => $cr1,
            "tokens_cache_creat"      => $cc1,
            "costo"                   => $costo_1,
            "r1_usage"                => $r1["usage"],
            "r2_usage"                => array(),
            "respuesta1_cruda"        => $r1["respuesta_cruda"],
            "respuesta2_cruda"        => null,
            "omitida_segunda_llamada" => true
            );
        }

    // Segunda lectura (misma llamada, sin temperature).
    $t2_inicio = microtime(true);
    $r2        = _haiku_pdf($api_anthropic, $pdf_b64, $PROMPT_GRANDE);
    $tiempo_2  = round(microtime(true) - $t2_inicio, 2);

    $tiempo = round($tiempo_1 + $tiempo_2, 2);

    if(!$r1["ok"] && !$r2["ok"])
        return array(
            "ok"     => false,
            "error"  => "Ambas llamadas Haiku fallaron. R1: ".$r1["error"]." | R2: ".$r2["error"],
            "r1"     => $r1,
            "r2"     => $r2,
            "tiempo" => $tiempo
            );

    // Solo una de las dos fallo: usar la exitosa como base, estado=4 (REVISAR)
    // porque no hay verificacion cruzada. El flujo principal sigue normal.
    if(!$r1["ok"] || !$r2["ok"])
        {
        if($r1["ok"])
            {
            // R2 fallo: usar R1 (reusar parseo previo si esta listo).
            if($json1_pre !== null && is_array($json1_pre))
                {
                $texto_base = $texto1_pre;
                $json_base  = $json1_pre;
                }
            else
                {
                $texto_base = extraer_json_ia($r1["texto"]);
                $json_base  = json_decode($texto_base, true);
                if(is_array($json_base))
                    limpia_json_decimales($json_base);
                }
            $msg_adv     = "R2 fallo (".$r2["error"]."), usando R1 como base. Estado=REVISAR.";
            $usage_base  = isset($r1["usage"]) ? $r1["usage"] : array();
            }
        else
            {
            // R1 fallo: usar R2.
            $texto_base = extraer_json_ia($r2["texto"]);
            $json_base  = json_decode($texto_base, true);
            if(is_array($json_base))
                limpia_json_decimales($json_base);
            $msg_adv    = "R1 fallo (".$r1["error"]."), usando R2 como base. Estado=REVISAR.";
            $usage_base = isset($r2["usage"]) ? $r2["usage"] : array();
            }

        $in_b = isset($usage_base["input_tokens"])                ? (int)$usage_base["input_tokens"]                : 0;
        $ou_b = isset($usage_base["output_tokens"])               ? (int)$usage_base["output_tokens"]               : 0;
        $cc_b = isset($usage_base["cache_creation_input_tokens"]) ? (int)$usage_base["cache_creation_input_tokens"] : 0;
        $cr_b = isset($usage_base["cache_read_input_tokens"])     ? (int)$usage_base["cache_read_input_tokens"]     : 0;
        // Costo: la llamada exitosa y, si la otra fue un rechazo (refusal), sus
        // tokens tambien (se cobran igual).
        $usage_otra = $r1["ok"] ? (isset($r2["usage"]) ? $r2["usage"] : array()) : (isset($r1["usage"]) ? $r1["usage"] : array());
        $costo_b    = costo_llamada_ia($usage_base) + costo_llamada_ia($usage_otra);

        return array(
            "ok"                      => true,
            "json_1"                  => is_array($json_base) ? $json_base : array(),
            "json_2"                  => null,
            "texto_1"                 => $texto_base,
            "texto_2"                 => null,
            "estado"                  => 4,
            "discrepancias"           => array($msg_adv),
            "tiempo"                  => $tiempo,
            "tiempo_1"                => $tiempo_1,
            "tiempo_2"                => $tiempo_2,
            "tokens_input"            => $in_b,
            "tokens_output"           => $ou_b,
            "tokens_cache_read"       => $cr_b,
            "tokens_cache_creat"      => $cc_b,
            "costo"                   => $costo_b,
            "r1_usage"                => isset($r1["usage"]) ? $r1["usage"] : array(),
            "r2_usage"                => isset($r2["usage"]) ? $r2["usage"] : array(),
            "respuesta1_cruda"        => isset($r1["respuesta_cruda"]) ? $r1["respuesta_cruda"] : null,
            "respuesta2_cruda"        => isset($r2["respuesta_cruda"]) ? $r2["respuesta_cruda"] : null,
            "omitida_segunda_llamada" => false,
            "advertencia_parcial"     => $msg_adv
            );
        }

    // Reusar json1 parseado arriba si ya esta listo; sino re-parsear.
    if($json1_pre !== null && is_array($json1_pre))
        {
        $texto1 = $texto1_pre;
        $json1  = $json1_pre;
        }
    else
        {
        $texto1 = extraer_json_ia($r1["texto"]);
        $json1  = json_decode($texto1, true);
        if(is_array($json1))
            limpia_json_decimales($json1);
        }

    $texto2 = extraer_json_ia($r2["texto"]);
    $json2  = json_decode($texto2, true);
    if(is_array($json2))
        limpia_json_decimales($json2);

    if(is_array($json1) && is_array($json2))
        $discrepancias = compara_extracciones($json1, $json2);
    else
        $discrepancias = array("Una de las respuestas no es JSON valido");

    $estado = empty($discrepancias) ? 3 : 4;

    // Tokens y costo (precios de Haiku 5.5, ver costo_llamada_ia).
    $in1 = isset($r1["usage"]["input_tokens"])               ? (int)$r1["usage"]["input_tokens"]               : 0;
    $ou1 = isset($r1["usage"]["output_tokens"])              ? (int)$r1["usage"]["output_tokens"]              : 0;
    $cc1 = isset($r1["usage"]["cache_creation_input_tokens"])? (int)$r1["usage"]["cache_creation_input_tokens"]: 0;
    $cr1 = isset($r1["usage"]["cache_read_input_tokens"])    ? (int)$r1["usage"]["cache_read_input_tokens"]    : 0;
    $in2 = isset($r2["usage"]["input_tokens"])               ? (int)$r2["usage"]["input_tokens"]               : 0;
    $ou2 = isset($r2["usage"]["output_tokens"])              ? (int)$r2["usage"]["output_tokens"]              : 0;
    $cc2 = isset($r2["usage"]["cache_creation_input_tokens"])? (int)$r2["usage"]["cache_creation_input_tokens"]: 0;
    $cr2 = isset($r2["usage"]["cache_read_input_tokens"])    ? (int)$r2["usage"]["cache_read_input_tokens"]    : 0;

    $costo = costo_llamada_ia($r1["usage"]) + costo_llamada_ia($r2["usage"]);

    return array(
        "ok"                      => true,
        "json_1"                  => $json1,
        "json_2"                  => $json2,
        "texto_1"                 => $texto1,
        "texto_2"                 => $texto2,
        "estado"                  => $estado,
        "discrepancias"           => $discrepancias,
        "tiempo"                  => $tiempo,
        "tiempo_1"                => $tiempo_1,
        "tiempo_2"                => $tiempo_2,
        "tokens_input"            => $in1 + $in2,
        "tokens_output"           => $ou1 + $ou2,
        "tokens_cache_read"       => $cr1 + $cr2,
        "tokens_cache_creat"      => $cc1 + $cc2,
        "costo"                   => $costo,
        "r1_usage"                => $r1["usage"],
        "r2_usage"                => $r2["usage"],
        "respuesta1_cruda"        => $r1["respuesta_cruda"],
        "respuesta2_cruda"        => $r2["respuesta_cruda"],
        "omitida_segunda_llamada" => false
        );
    }

// ----------------------------------------------------------------------------
// _haiku_texto - Haiku con el contenido de una hoja Excel como TEXTO. La API de
// Anthropic NO acepta xlsx/xls como bloque document (solo PDF/imagenes), asi que
// el volcado de la hoja va como bloque text. Mismo prompt; sin prefill "{" (el
// 5.5 lo rechaza): instruccion final de responder solo el JSON.
// ----------------------------------------------------------------------------
function _haiku_texto($api_key, $texto_hoja, $prompt)
    {
    global $INSTRUCCION_SOLO_JSON;

    $text_block = array(
        "type"          => "text",
        "text"          => $prompt,
        "cache_control" => array("type" => "ephemeral")
        );

    $hoja_block = array(
        "type" => "text",
        "text" => "CONTENIDO DE LA FACTURA (volcado de la hoja Excel: una linea por fila, "
                . "y en cada linea SOLO las celdas con valor, etiquetada cada una con su "
                . "referencia real de Excel. Ejemplo: 'Fila 12: B12=ASHLY FLOWERS | "
                . "C12=PINK FLOYD | F12=60 | M12=0.34 | N12=170'. La letra de columna esta "
                . "pegada a cada dato, asi que NO hay ambiguedad de columnas aunque haya "
                . "celdas vacias. IMPORTANTE para los largos en cm: usa la FILA DE "
                . "ENCABEZADOS (la que trae 40cm, 50cm, 60cm, ...) para mapear columna->cm; "
                . "el cm de un numero de tallos es el cm que su MISMA columna tiene en esa "
                . "fila de encabezados. Ej: si el encabezado dice F10=60cm y una linea trae "
                . "F12=170, esos 170 tallos son de 60cm):\n\n".$texto_hoja
        );

    $instruccion_block = array(
        "type" => "text",
        "text" => $INSTRUCCION_SOLO_JSON
        );

    // El mensaje termina en el turno del usuario (sin prefill).
    $messages = array(
        array(
            "role"    => "user",
            "content" => array($text_block, $hoja_block, $instruccion_block)
            )
        );

    // max_tokens con margen (tokenizador del 5.5 y pensamiento; antes 32000).
    $body      = cuerpo_llamada_ia($messages, 42000);
    $body_json = json_encode($body);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://api.anthropic.com/v1/messages");
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 180);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        "x-api-key: ".$api_key,
        "anthropic-version: 2023-06-01",
        "content-type: application/json"
        ));
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body_json);

    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err  = curl_error($ch);
    curl_close($ch);

    if($curl_err != "")
        return array("ok"=>false, "http_code"=>$http_code, "respuesta_cruda"=>"", "usage"=>array(), "texto"=>"", "error"=>$curl_err);
    if($http_code != 200)
        return array("ok"=>false, "http_code"=>$http_code, "respuesta_cruda"=>(string)$response, "usage"=>array(), "texto"=>"", "error"=>"HTTP ".$http_code);

    // Bloques por tipo, refusal como fallo (resultado_respuesta_ia).
    return resultado_respuesta_ia($response, $http_code);
    }

// ----------------------------------------------------------------------------
// ejecuta_haiku_doble_texto - dos llamadas Haiku con el texto de la hoja Excel
// (dos lecturas sin temperature). Mismo prompt y misma comparacion que ejecuta_haiku_doble, pero
// SIN atajo de omitir-segunda y SIN fallback OCR (no hay PDF/imagen que OCRear).
// Devuelve la MISMA estructura para que el pipeline downstream NO cambie.
// ----------------------------------------------------------------------------
function ejecuta_haiku_doble_texto($texto_hoja, $api_anthropic)
    {
    global $PROMPT_GRANDE;

    $t1_inicio = microtime(true);
    $r1        = _haiku_texto($api_anthropic, $texto_hoja, $PROMPT_GRANDE);
    $tiempo_1  = round(microtime(true) - $t1_inicio, 2);

    $t2_inicio = microtime(true);
    $r2        = _haiku_texto($api_anthropic, $texto_hoja, $PROMPT_GRANDE);
    $tiempo_2  = round(microtime(true) - $t2_inicio, 2);

    $tiempo = round($tiempo_1 + $tiempo_2, 2);

    if(!$r1["ok"] && !$r2["ok"])
        return array(
            "ok"     => false,
            "error"  => "Ambas llamadas Haiku (texto) fallaron. R1: ".$r1["error"]." | R2: ".$r2["error"],
            "r1"     => $r1,
            "r2"     => $r2,
            "tiempo" => $tiempo
            );

    // Solo una fallo: usar la exitosa como base, estado=4 (REVISAR).
    if(!$r1["ok"] || !$r2["ok"])
        {
        if($r1["ok"])
            {
            $texto_base = extraer_json_ia($r1["texto"]);
            $json_base  = json_decode($texto_base, true);
            $msg_adv    = "R2 fallo (".$r2["error"]."), usando R1 como base. Estado=REVISAR.";
            $usage_base = isset($r1["usage"]) ? $r1["usage"] : array();
            }
        else
            {
            $texto_base = extraer_json_ia($r2["texto"]);
            $json_base  = json_decode($texto_base, true);
            $msg_adv    = "R1 fallo (".$r1["error"]."), usando R2 como base. Estado=REVISAR.";
            $usage_base = isset($r2["usage"]) ? $r2["usage"] : array();
            }
        if(is_array($json_base))
            limpia_json_decimales($json_base);

        $in_b = isset($usage_base["input_tokens"])                ? (int)$usage_base["input_tokens"]                : 0;
        $ou_b = isset($usage_base["output_tokens"])               ? (int)$usage_base["output_tokens"]               : 0;
        $cr_b = isset($usage_base["cache_read_input_tokens"])     ? (int)$usage_base["cache_read_input_tokens"]     : 0;
        $cc_b = isset($usage_base["cache_creation_input_tokens"]) ? (int)$usage_base["cache_creation_input_tokens"] : 0;
        // Costo: la llamada exitosa y, si la otra fue un rechazo (refusal), sus
        // tokens tambien (se cobran igual).
        $usage_otra = $r1["ok"] ? (isset($r2["usage"]) ? $r2["usage"] : array()) : (isset($r1["usage"]) ? $r1["usage"] : array());
        $costo_b    = costo_llamada_ia($usage_base) + costo_llamada_ia($usage_otra);

        return array(
            "ok"                      => true,
            "json_1"                  => is_array($json_base) ? $json_base : array(),
            "json_2"                  => null,
            "estado"                  => 4,
            "discrepancias"           => array($msg_adv),
            "tiempo"                  => $tiempo,
            "tiempo_1"                => $tiempo_1,
            "tiempo_2"                => $tiempo_2,
            "costo"                   => $costo_b,
            "r1_usage"                => isset($r1["usage"]) ? $r1["usage"] : array(),
            "r2_usage"                => isset($r2["usage"]) ? $r2["usage"] : array(),
            "respuesta1_cruda"        => isset($r1["respuesta_cruda"]) ? $r1["respuesta_cruda"] : null,
            "respuesta2_cruda"        => isset($r2["respuesta_cruda"]) ? $r2["respuesta_cruda"] : null,
            "omitida_segunda_llamada" => false,
            "advertencia_parcial"     => $msg_adv
            );
        }

    // Ambas ok: parsear y comparar (misma logica que ejecuta_haiku_doble).
    $texto1 = extraer_json_ia($r1["texto"]);
    $json1  = json_decode($texto1, true);
    if(is_array($json1))
        limpia_json_decimales($json1);

    $texto2 = extraer_json_ia($r2["texto"]);
    $json2  = json_decode($texto2, true);
    if(is_array($json2))
        limpia_json_decimales($json2);

    if(is_array($json1) && is_array($json2))
        $discrepancias = compara_extracciones($json1, $json2);
    else
        $discrepancias = array("Una de las respuestas no es JSON valido");

    $estado = empty($discrepancias) ? 3 : 4;

    $in1 = isset($r1["usage"]["input_tokens"])                ? (int)$r1["usage"]["input_tokens"]                : 0;
    $ou1 = isset($r1["usage"]["output_tokens"])               ? (int)$r1["usage"]["output_tokens"]               : 0;
    $cc1 = isset($r1["usage"]["cache_creation_input_tokens"]) ? (int)$r1["usage"]["cache_creation_input_tokens"] : 0;
    $cr1 = isset($r1["usage"]["cache_read_input_tokens"])     ? (int)$r1["usage"]["cache_read_input_tokens"]     : 0;
    $in2 = isset($r2["usage"]["input_tokens"])                ? (int)$r2["usage"]["input_tokens"]                : 0;
    $ou2 = isset($r2["usage"]["output_tokens"])               ? (int)$r2["usage"]["output_tokens"]               : 0;
    $cc2 = isset($r2["usage"]["cache_creation_input_tokens"]) ? (int)$r2["usage"]["cache_creation_input_tokens"] : 0;
    $cr2 = isset($r2["usage"]["cache_read_input_tokens"])     ? (int)$r2["usage"]["cache_read_input_tokens"]     : 0;

    $costo = costo_llamada_ia($r1["usage"]) + costo_llamada_ia($r2["usage"]);

    return array(
        "ok"                      => true,
        "json_1"                  => is_array($json1) ? $json1 : array(),
        "json_2"                  => is_array($json2) ? $json2 : array(),
        "estado"                  => $estado,
        "discrepancias"           => $discrepancias,
        "tiempo"                  => $tiempo,
        "tiempo_1"                => $tiempo_1,
        "tiempo_2"                => $tiempo_2,
        "costo"                   => $costo,
        "r1_usage"                => $r1["usage"],
        "r2_usage"                => $r2["usage"],
        "respuesta1_cruda"        => $r1["respuesta_cruda"],
        "respuesta2_cruda"        => $r2["respuesta_cruda"],
        "omitida_segunda_llamada" => false
        );
    }

// ----------------------------------------------------------------------------
// xlsx_a_texto - vuelca un Excel (xlsx/xls) a texto plano tipo TSV, hoja por
// hoja, preservando la estructura de filas/columnas (una linea por fila,
// columnas separadas por tabulador, primera linea con las letras de columna).
// Usa PhpSpreadsheet con setReadDataOnly(true). Salta filas totalmente vacias.
// Si falla la apertura, deja el mensaje en $error (por referencia).
// ----------------------------------------------------------------------------
function xlsx_a_texto($binario, $ext, &$error)
    {
    $error = "";
    require_once __DIR__ . '/vendor/autoload.php';

    $ext = (strtolower(trim((string)$ext)) == "xls") ? "xls" : "xlsx";
    $tmp = sys_get_temp_dir()."/facexcel_".uniqid("", true).".".$ext;
    file_put_contents($tmp, (string)$binario);

    $texto = "";
    try
        {
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($tmp);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($tmp);

        $total_hojas = $spreadsheet->getSheetCount();
        for($h=0; $h<$total_hojas; $h++)
            {
            $hoja        = $spreadsheet->getSheet($h);
            $nombre_hoja = (string)$hoja->getTitle();
            $max_fila    = (int)$hoja->getHighestDataRow();
            $max_col     = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($hoja->getHighestDataColumn());

            $texto .= "===== HOJA: ".$nombre_hoja." =====\n";

            // Una linea por fila, SOLO las celdas con valor, etiquetada cada una
            // con su referencia real de Excel (ej. "Fila 12: B12=ASHLY | F12=60 |
            // M12=0.34 | N12=170"). Con la letra de columna pegada al dato, las
            // celdas vacias no corren la cuenta de columnas (evita el problema del
            // grid posicional). La fila de encabezados (40cm/50cm/...) sale igual.
            for($f=1; $f<=$max_fila; $f++)
                {
                $partes = array();
                for($c=1; $c<=$max_col; $c++)
                    {
                    $col_letra = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
                    $val       = $hoja->getCell($col_letra.$f)->getValue();
                    if($val === null)
                        continue;
                    $val = trim((string)$val);
                    if($val === "")
                        continue;
                    // Reemplazar separadores propios para no romper el formato.
                    $val      = str_replace(array("\t", "\r", "\n", "|"), " ", $val);
                    $partes[] = $col_letra.$f."=".$val;
                    }
                if(empty($partes))
                    continue; // saltar filas totalmente vacias
                $texto .= "Fila ".$f.": ".implode(" | ", $partes)."\n";
                }
            $texto .= "\n";
            }
        }
    catch(\Throwable $e)
        {
        $error = $e->getMessage();
        }

    if(file_exists($tmp))
        unlink($tmp);
    return $texto;
    }

// ----------------------------------------------------------------------------
// ejecuta_ocr_fallback - GLM-OCR -> Haiku formateador (markdown).
// ----------------------------------------------------------------------------
function ejecuta_ocr_fallback($pdf_binario, $api_zai, $api_anthropic)
    {
    global $PROMPT_GRANDE, $INSTRUCCION_SOLO_JSON;

    $pdf_b64  = base64_encode((string)$pdf_binario);
    $data_uri = "data:application/pdf;base64,".$pdf_b64;

    // --- PASO 1: GLM-OCR -----------------------------------------------------
    $body_glm      = array("model" => "glm-ocr", "file" => $data_uri);
    $body_glm_json = json_encode($body_glm);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://api.z.ai/api/paas/v4/layout_parsing");
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 180);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        "Authorization: Bearer ".$api_zai,
        "Content-Type: application/json"
        ));
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body_glm_json);

    $t_inicio_glm = microtime(true);
    $resp_glm     = curl_exec($ch);
    $http_glm     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err_glm      = curl_error($ch);
    $tiempo_glm   = round(microtime(true) - $t_inicio_glm, 2);
    curl_close($ch);

    if($err_glm != "" || $http_glm != 200)
        return array(
            "ok"               => false,
            "error"            => "GLM-OCR fallo (HTTP ".$http_glm.($err_glm != "" ? " / cURL: ".$err_glm : "").")",
            "tiempo_glm"       => $tiempo_glm,
            "respuesta_glm"    => (string)$resp_glm
            );

    $data_glm = json_decode((string)$resp_glm, true);
    if($data_glm === null)
        return array(
            "ok"            => false,
            "error"         => "Respuesta GLM-OCR no es JSON valido",
            "tiempo_glm"    => $tiempo_glm,
            "respuesta_glm" => (string)$resp_glm
            );

    $md_results = isset($data_glm["md_results"]) ? (string)$data_glm["md_results"] : "";
    if(strlen($md_results) == 0)
        return array(
            "ok"            => false,
            "error"         => "GLM-OCR devolvio md_results vacio",
            "tiempo_glm"    => $tiempo_glm,
            "respuesta_glm" => (string)$resp_glm
            );

    $glm_usage     = isset($data_glm["usage"]) ? $data_glm["usage"] : array();
    $glm_total_t   = isset($glm_usage["total_tokens"]) ? (int)$glm_usage["total_tokens"] : 0;
    $costo_glm     = ($glm_total_t / 1000000.0) * 0.03;

    // --- PASO 2: Haiku formateador (markdown -> JSON) -----------------------
    $encabezado = "Te paso a continuacion el contenido en markdown de una factura de flores extraido por OCR. Tu tarea es interpretarlo y extraer la informacion en el JSON estructurado segun las reglas que te doy.\n\n"
                . "MARKDOWN DE LA FACTURA:\n"
                . $md_results . "\n\n"
                . "FIN DEL MARKDOWN.\n\n"
                . "Ahora aplica estas reglas:\n\n";

    $prompt_haiku = $encabezado.$PROMPT_GRANDE."\n\n".$INSTRUCCION_SOLO_JSON;

    // Mismo cuerpo que las otras llamadas: modelo, effort y thinking del 5.5,
    // sin temperature. max_tokens con margen por el tokenizador (antes 24000).
    $payload_haiku = cuerpo_llamada_ia(array(
        array(
            "role"    => "user",
            "content" => $prompt_haiku
            )
        ), 32000);
    $payload_haiku_json = json_encode($payload_haiku);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://api.anthropic.com/v1/messages");
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 600);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        "x-api-key: ".$api_anthropic,
        "anthropic-version: 2023-06-01",
        "content-type: application/json"
        ));
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload_haiku_json);

    $t_inicio_haiku = microtime(true);
    $resp_haiku     = curl_exec($ch);
    $http_haiku     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err_haiku      = curl_error($ch);
    $tiempo_haiku   = round(microtime(true) - $t_inicio_haiku, 2);
    curl_close($ch);

    if($err_haiku != "" || $http_haiku != 200)
        return array(
            "ok"             => false,
            "error"          => "Haiku formateador fallo (HTTP ".$http_haiku.($err_haiku != "" ? " / cURL: ".$err_haiku : "").")",
            "tiempo_glm"     => $tiempo_glm,
            "tiempo_haiku"   => $tiempo_haiku,
            "respuesta_glm"  => (string)$resp_glm,
            "respuesta_haiku"=> (string)$resp_haiku,
            "md_results"     => $md_results
            );

    $data_haiku = json_decode((string)$resp_haiku, true);
    if($data_haiku === null)
        return array(
            "ok"              => false,
            "error"           => "Respuesta Haiku formateador no es JSON valido (envoltorio)",
            "tiempo_glm"      => $tiempo_glm,
            "tiempo_haiku"    => $tiempo_haiku,
            "respuesta_haiku" => (string)$resp_haiku,
            "md_results"      => $md_results
            );

    // Rechazo de la IA: el formateador falla y se conserva la extraccion Haiku,
    // como con cualquier fallo del fallback.
    $stop_haiku = isset($data_haiku["stop_reason"]) ? (string)$data_haiku["stop_reason"] : "";
    if($stop_haiku == "refusal")
        {
        $categoria = (isset($data_haiku["stop_details"]["category"]) && $data_haiku["stop_details"]["category"] !== null) ? (string)$data_haiku["stop_details"]["category"] : "sin categoria";
        return array(
            "ok"              => false,
            "error"           => "RECHAZO de la IA en el formateador (stop_reason=refusal, categoria=".$categoria.")",
            "tiempo_glm"      => $tiempo_glm,
            "tiempo_haiku"    => $tiempo_haiku,
            "respuesta_glm"   => (string)$resp_glm,
            "respuesta_haiku" => (string)$resp_haiku,
            "md_results"      => $md_results
            );
        }

    // Texto por tipo de bloque (nunca content[0]) y JSON sin prefill.
    $texto_haiku = texto_respuesta_ia($data_haiku);
    $json_str    = extraer_json_ia($texto_haiku);
    $extraccion  = json_decode($json_str, true);

    if(!is_array($extraccion))
        return array(
            "ok"              => false,
            "error"           => "Haiku formateador devolvio JSON invalido",
            "tiempo_glm"      => $tiempo_glm,
            "tiempo_haiku"    => $tiempo_haiku,
            "respuesta_haiku" => (string)$resp_haiku,
            "texto_haiku"     => $texto_haiku,
            "md_results"      => $md_results
            );

    limpia_json_decimales($extraccion);

    $h_in    = isset($data_haiku["usage"]["input_tokens"])  ? (int)$data_haiku["usage"]["input_tokens"]  : 0;
    $h_out   = isset($data_haiku["usage"]["output_tokens"]) ? (int)$data_haiku["usage"]["output_tokens"] : 0;
    $usage_haiku = isset($data_haiku["usage"]) ? $data_haiku["usage"] : array();
    $costo_h     = costo_llamada_ia($usage_haiku);

    return array(
        "ok"              => true,
        "json"            => $extraccion,
        "tiempo_glm"      => $tiempo_glm,
        "tiempo_haiku"    => $tiempo_haiku,
        "md_results"      => $md_results,
        "md_results_len"  => strlen($md_results),
        "tokens_glm"      => array(
            "prompt"     => isset($glm_usage["prompt_tokens"])     ? (int)$glm_usage["prompt_tokens"]     : 0,
            "completion" => isset($glm_usage["completion_tokens"]) ? (int)$glm_usage["completion_tokens"] : 0,
            "total"      => $glm_total_t
            ),
        "tokens_haiku"    => array(
            "input"  => $h_in,
            "output" => $h_out
            ),
        "costo"           => $costo_glm + $costo_h,
        "costo_glm"       => $costo_glm,
        "costo_haiku"     => $costo_h,
        "usage_haiku"     => $usage_haiku,
        "stop_reason_haiku" => $stop_haiku,
        "respuesta_glm"   => (string)$resp_glm,
        "respuesta_haiku" => (string)$resp_haiku
        );
    }

// ============================================================================
//  MAIN FLOW (CLI)
// ============================================================================

$t_total_inicio = microtime(true);

log_dual("=== PROCESA FACTURA FINAL CLI ===\n");
log_dual("Variante:       ".$variante."\n");
log_dual("Codigo adjunto: ".$codigo."\n");
log_dual("Modelo IA:      ".$modelo_ia." (effort ".$esfuerzo_ia.", thinking ".$pensamiento_ia.")\n");
if($modo_prueba)
    log_dual("MODO PRUEBA:    no se graba nada en la base ni se toma el lock.\n");
$total_avisos_config = count($avisos_config_ia);
for($i=1; $i<=$total_avisos_config; $i++)
    log_dual("AVISO config:   ".$avisos_config_ia[$i-1]."\n");
log_dual("Inicio:         ".date("Y-m-d H:i:s")."\n\n");

// ----------------------------------------------------------------------------
// LEER ADJUNTO
// ----------------------------------------------------------------------------
$sql = "SELECT NOMBREARCHIVO, MIMETYPE, ARCHIVO FROM archivo_correo WHERE CODIGO = ?";
$stmt = mysqli_prepare($link, $sql);
mysqli_stmt_bind_param($stmt, "i", $codigo);
mysqli_stmt_execute($stmt);
mysqli_stmt_store_result($stmt);

if(mysqli_stmt_num_rows($stmt) == 0)
    {
    mysqli_stmt_close($stmt);
    log_dual("ERROR: adjunto codigo ".$codigo." no encontrado\n");
    log_dual("\n=== FIN ===\n");
    if($fh_log) fclose($fh_log);
    echo "\nLog guardado en: ".$archivo_log."\n";
    exit(1);
    }

mysqli_stmt_bind_result($stmt, $nombrearchivo, $mimetype, $archivo);
mysqli_stmt_fetch($stmt);
mysqli_stmt_close($stmt);

$ext_arch = strtolower(pathinfo((string)$nombrearchivo, PATHINFO_EXTENSION));
$es_pdf   = (stripos((string)$mimetype, 'pdf') !== false || $ext_arch == 'pdf');
$es_xlsx  = ($ext_arch == 'xlsx' || $ext_arch == 'xls'
          || stripos((string)$mimetype, 'spreadsheet') !== false
          || stripos((string)$mimetype, 'excel') !== false);
if(!$es_pdf && !$es_xlsx)
    {
    log_dual("ERROR: el adjunto no es PDF ni Excel (mime=".$mimetype.", ext=".$ext_arch.")\n");
    log_dual("\n=== FIN ===\n");
    if($fh_log) fclose($fh_log);
    echo "\nLog guardado en: ".$archivo_log."\n";
    exit(1);
    }

$tamano_pdf = strlen((string)$archivo);

log_dual("--- ADJUNTO ---\n");
log_dual("Nombre:  ".$nombrearchivo."\n");
log_dual("Mime:    ".$mimetype."\n");
log_dual("Tamano:  ".number_format($tamano_pdf)." bytes (".number_format($tamano_pdf / 1024, 1)." KB)\n\n");

// Cerrar la conexion MySQL antes de las llamadas API (60-90 segundos sin tocar
// la BD = wait_timeout/interactive_timeout del servidor MySQL, conexion "gone away").
// Las funciones de INSERT abriran una conexion nueva cuando la necesiten.
mysqli_close($link);
log_dual("Conexion MySQL cerrada (inicio llamadas API).\n");

// ----------------------------------------------------------------------------
// EJECUTAR HAIKU DOBLE
// ----------------------------------------------------------------------------
if($es_pdf)
    {
    log_dual("--- HAIKU DOBLE (PDF directo) ---\n");
    log_dual("Llamando Haiku (1 o 2 llamadas, segun atajo)...\n");
    $resultado_haiku = ejecuta_haiku_doble($archivo, $ANTHROPIC_API_KEY);
    }
else
    {
    // Excel: la API no acepta xlsx como document. Volcar la hoja a texto y
    // mandarla como bloque de texto con el MISMO prompt de extraccion.
    log_dual("--- HAIKU DOBLE (Excel -> texto) ---\n");
    $err_xlsx   = "";
    $texto_hoja = xlsx_a_texto($archivo, $ext_arch, $err_xlsx);
    if($err_xlsx != "" || trim($texto_hoja) == "")
        {
        log_dual("ERROR: no se pudo leer el Excel con PhpSpreadsheet".($err_xlsx != "" ? ": ".$err_xlsx : " (contenido vacio)")."\n");
        log_dual("\n=== FIN ===\n");
        if($fh_log) fclose($fh_log);
        echo "\nLog guardado en: ".$archivo_log."\n";
        exit(1);
        }
    log_dual("Excel volcado a texto: ".number_format(strlen($texto_hoja))." chars.\n");
    log_dual("Llamando Haiku doble (texto)...\n");
    $resultado_haiku = ejecuta_haiku_doble_texto($texto_hoja, $ANTHROPIC_API_KEY);
    }

// Guardar respuestas crudas Haiku.
if(isset($resultado_haiku["respuesta1_cruda"]) && $resultado_haiku["respuesta1_cruda"] !== null)
    file_put_contents("/tmp/final_".$codigo."_".$fecha_corrida."_haiku1.json", $resultado_haiku["respuesta1_cruda"]);
if(isset($resultado_haiku["respuesta2_cruda"]) && $resultado_haiku["respuesta2_cruda"] !== null)
    file_put_contents("/tmp/final_".$codigo."_".$fecha_corrida."_haiku2.json", $resultado_haiku["respuesta2_cruda"]);

// Solo abortar si AMBAS llamadas Haiku fallaron. Si solo una fallo, ejecuta_haiku_doble
// ya devolvio ok=true usando la exitosa como base (con estado=4 REVISAR).
if(!$resultado_haiku["ok"])
    {
    // Distinguir fallo de INFRAESTRUCTURA de la API (sin saldo, rate limit, API
    // caida/timeout, key vencida) de un fallo real de extraccion. El primero NO
    // es culpa del archivo: se marca "ERROR_API:<TIPO>" para que el cron NO lo
    // cuente como intento (y no descarte la factura por un problema externo).
    $tipo_api_1    = clasifica_error_api(isset($resultado_haiku["r1"]) ? $resultado_haiku["r1"] : array());
    $tipo_api_2    = clasifica_error_api(isset($resultado_haiku["r2"]) ? $resultado_haiku["r2"] : array());
    $prioridad_api = array(1 => "SALDO", 2 => "AUTH", 3 => "RATE", 4 => "CAIDA", 5 => "CONEXION");
    $tipo_api      = "";
    for($i = 1; $i <= 5; $i++)
        {
        if($tipo_api_1 == $prioridad_api[$i] || $tipo_api_2 == $prioridad_api[$i])
            {
            $tipo_api = $prioridad_api[$i];
            break;
            }
        }
    if($tipo_api != "")
        {
        log_dual("\nERROR_API:".$tipo_api.": ".(string)$resultado_haiku["error"]."\n");
        log_dual("\n=== FIN ===\n");
        if($fh_log) fclose($fh_log);
        echo "\nLog guardado en: ".$archivo_log."\n";
        exit(1);
        }
    log_dual("\nERROR FATAL: ambas llamadas Haiku fallaron. ".(string)$resultado_haiku["error"]."\n");
    if(isset($resultado_haiku["r1"]["respuesta_cruda"]) && $resultado_haiku["r1"]["respuesta_cruda"] != "")
        log_dual("Respuesta cruda llamada 1 (primeros 2000 chars):\n".substr((string)$resultado_haiku["r1"]["respuesta_cruda"], 0, 2000)."\n");
    if(isset($resultado_haiku["r2"]["respuesta_cruda"]) && $resultado_haiku["r2"]["respuesta_cruda"] != "")
        log_dual("Respuesta cruda llamada 2 (primeros 2000 chars):\n".substr((string)$resultado_haiku["r2"]["respuesta_cruda"], 0, 2000)."\n");
    log_dual("\n=== FIN ===\n");
    if($fh_log) fclose($fh_log);
    echo "\nLog guardado en: ".$archivo_log."\n";
    exit(1);
    }
// Si hubo advertencia parcial (una llamada fallo), loggearlo.
if(isset($resultado_haiku["advertencia_parcial"]))
    log_dual("\nADVERTENCIA: ".(string)$resultado_haiku["advertencia_parcial"]."\n");

// Detalle por llamada (parsear respuestas para stop_reason).
$r1_data = ($resultado_haiku["respuesta1_cruda"] !== null) ? json_decode((string)$resultado_haiku["respuesta1_cruda"], true) : null;
$r2_data = ($resultado_haiku["respuesta2_cruda"] !== null) ? json_decode((string)$resultado_haiku["respuesta2_cruda"], true) : null;

$r1_in        = isset($resultado_haiku["r1_usage"]["input_tokens"])  ? (int)$resultado_haiku["r1_usage"]["input_tokens"]  : 0;
$r1_out       = isset($resultado_haiku["r1_usage"]["output_tokens"]) ? (int)$resultado_haiku["r1_usage"]["output_tokens"] : 0;
$r1_stop      = ($r1_data !== null && isset($r1_data["stop_reason"])) ? (string)$r1_data["stop_reason"] : "?";
$tiempo_1     = isset($resultado_haiku["tiempo_1"]) ? (float)$resultado_haiku["tiempo_1"] : 0.0;

log_dual("\nLlamada 1:\n");
log_dual("  Tiempo:        ".$tiempo_1." s\n");
log_dual("  Tokens in/out: ".number_format($r1_in)." / ".number_format($r1_out)."\n");
log_dual("  Stop reason:   ".$r1_stop."\n");
log_dual(avisos_llamada_ia("la llamada 1", isset($resultado_haiku["r1_usage"]) ? $resultado_haiku["r1_usage"] : array(), $r1_stop));

if(isset($resultado_haiku["omitida_segunda_llamada"]) && $resultado_haiku["omitida_segunda_llamada"])
    {
    log_dual("\n=== SEGUNDA LLAMADA OMITIDA: >".number_format($UMBRAL_PORCENTAJE_NULL, 0)."% largos null detectados ===\n");
    log_dual("Motivo: la primera extraccion ya detecto grid posicional. Se ahorra una llamada Haiku y se dispara fallback OCR.\n");
    }
else
    {
    $r2_in    = isset($resultado_haiku["r2_usage"]["input_tokens"])  ? (int)$resultado_haiku["r2_usage"]["input_tokens"]  : 0;
    $r2_out   = isset($resultado_haiku["r2_usage"]["output_tokens"]) ? (int)$resultado_haiku["r2_usage"]["output_tokens"] : 0;
    $r2_stop  = ($r2_data !== null && isset($r2_data["stop_reason"])) ? (string)$r2_data["stop_reason"] : "?";
    $tiempo_2 = isset($resultado_haiku["tiempo_2"]) ? (float)$resultado_haiku["tiempo_2"] : 0.0;

    log_dual("\nLlamada 2:\n");
    log_dual("  Tiempo:        ".$tiempo_2." s\n");
    log_dual("  Tokens in/out: ".number_format($r2_in)." / ".number_format($r2_out)."\n");
    log_dual("  Stop reason:   ".$r2_stop."\n");
    log_dual(avisos_llamada_ia("la llamada 2", isset($resultado_haiku["r2_usage"]) ? $resultado_haiku["r2_usage"] : array(), $r2_stop));

    log_dual("\nEstado comparacion: ");
    if((int)$resultado_haiku["estado"] == 3)
        log_dual("OK coinciden (estado=3)\n");
    else
        log_dual("REVISAR difieren (estado=4) - ".count($resultado_haiku["discrepancias"])." discrepancias\n");
    }

$costo_haiku = (float)$resultado_haiku["costo"];
log_dual("\nHaiku doble: tiempo total ".$resultado_haiku["tiempo"]." s, costo ~$".number_format($costo_haiku, 6)." USD\n");

$json_1 = is_array($resultado_haiku["json_1"]) ? $resultado_haiku["json_1"] : array();
$json_2 = (isset($resultado_haiku["json_2"]) && is_array($resultado_haiku["json_2"])) ? $resultado_haiku["json_2"] : array();

// ----------------------------------------------------------------------------
// DECIDIR FALLBACK
// ----------------------------------------------------------------------------
$conteo                = cuenta_largos_null($json_1);
$porcentaje_null       = $conteo["porcentaje_null"];

// Segunda señal: lineas con ALERTA mencionando grid posicional o alineacion.
// Haiku a veces asigna largos por defecto (tipico 60) sin marcar null y solo
// deja la pista en la ALERTA por linea. Sin esta verificacion el fallback no
// se dispara y el JSON definitivo queda con largos incorrectos silenciosamente.
$lineas_alerta_grid      = 0;
$lineas_total_grid_check = 0;
if(isset($json_1["CAJAS"]) && is_array($json_1["CAJAS"]))
    {
    $nc_g = count($json_1["CAJAS"]);
    for($ig = 0; $ig < $nc_g; $ig++)
        {
        $caja_g = $json_1["CAJAS"][$ig];
        if(!isset($caja_g["CONTENIDO"]) || !is_array($caja_g["CONTENIDO"]))
            continue;
        $nl_g = count($caja_g["CONTENIDO"]);
        for($jg = 0; $jg < $nl_g; $jg++)
            {
            $linea_g = $caja_g["CONTENIDO"][$jg];
            $lineas_total_grid_check++;
            $alerta_g = isset($linea_g["ALERTA"]) ? $linea_g["ALERTA"] : null;
            if($alerta_g === null || $alerta_g === "")
                continue;
            $alerta_lower = mb_strtolower((string)$alerta_g, "UTF-8");
            if(strpos($alerta_lower, "grid posicional") !== false
               || strpos($alerta_lower, "alineacion") !== false
               || strpos($alerta_lower, "alineación") !== false)
                $lineas_alerta_grid++;
            }
        }
    }
$porcentaje_alerta_grid = ($lineas_total_grid_check > 0)
    ? (100.0 * $lineas_alerta_grid / $lineas_total_grid_check)
    : 0.0;

// Tercera señal: array global ALERTAS del json_1 con mencion de grid posicional
// o alineacion. Haiku a veces pone la pista solo aqui (no en cada linea).
$alerta_grid_global = false;
if(isset($json_1["ALERTAS"]) && is_array($json_1["ALERTAS"]))
    {
    $na_g = count($json_1["ALERTAS"]);
    for($ka = 0; $ka < $na_g; $ka++)
        {
        $entrada = $json_1["ALERTAS"][$ka];
        if(!is_string($entrada) || $entrada === "")
            continue;
        $entrada_lower = mb_strtolower($entrada, "UTF-8");
        if(strpos($entrada_lower, "grid posicional") !== false
           || strpos($entrada_lower, "alineacion") !== false
           || strpos($entrada_lower, "alineación") !== false)
            {
            $alerta_grid_global = true;
            break;
            }
        }
    }

$disparar_fallback = ($porcentaje_null        > $UMBRAL_PORCENTAJE_NULL
                   || $porcentaje_alerta_grid > $UMBRAL_PORCENTAJE_NULL
                   || $alerta_grid_global === true);

// Motivo del disparo (cual de las señales, una o varias).
$motivos_disparo = array();
if($porcentaje_null > $UMBRAL_PORCENTAJE_NULL)
    $motivos_disparo[] = "null=".number_format($porcentaje_null, 1)."%";
if($porcentaje_alerta_grid > $UMBRAL_PORCENTAJE_NULL)
    $motivos_disparo[] = "alerta_grid=".number_format($porcentaje_alerta_grid, 1)."%";
if($alerta_grid_global)
    $motivos_disparo[] = "alerta_grid_global=si";
$motivo_disparo = implode(" + ", $motivos_disparo);

$resultado_fallback    = null;
$fallback_fallo        = false;
$json_definitivo       = $json_1;
$tipo_extraccion       = "HAIKU_DOBLE";
$alerta_fallback       = "";

// El fallback OCR (GLM-OCR sobre el PDF) solo aplica a PDF. Para Excel no hay
// imagen/PDF que OCRear: se conserva la extraccion Haiku de texto.
if($disparar_fallback && !$es_pdf)
    log_dual("\nNOTA: senales de fallback OCR (".$motivo_disparo.") pero el adjunto es Excel; el OCR no aplica. Se usa la extraccion Haiku de texto tal cual.\n");

if($disparar_fallback && $es_pdf)
    {
    log_dual("\n--- FALLBACK OCR ---\n");
    log_dual("Porcentaje largos null en json_1: ".number_format($porcentaje_null, 2)."% (umbral ".number_format($UMBRAL_PORCENTAJE_NULL, 0)."%)\n");
    log_dual("Porcentaje lineas con alerta grid en json_1: ".number_format($porcentaje_alerta_grid, 2)."% (umbral ".number_format($UMBRAL_PORCENTAJE_NULL, 0)."%)\n");
    log_dual("Alerta grid en array global ALERTAS: ".($alerta_grid_global ? "si" : "no")."\n");
    log_dual("Motivo disparo: ".$motivo_disparo."\n");
    log_dual("Disparando GLM-OCR + Haiku formateador...\n");

    $resultado_fallback = ejecuta_ocr_fallback($archivo, $ZAI_API_KEY, $ANTHROPIC_API_KEY);

    // Guardar respuestas crudas del fallback.
    if(isset($resultado_fallback["respuesta_glm"]))
        file_put_contents("/tmp/final_".$codigo."_".$fecha_corrida."_glm.json", $resultado_fallback["respuesta_glm"]);
    if(isset($resultado_fallback["respuesta_haiku"]))
        file_put_contents("/tmp/final_".$codigo."_".$fecha_corrida."_fallback_haiku.json", $resultado_fallback["respuesta_haiku"]);
    if(isset($resultado_fallback["md_results"]))
        file_put_contents("/tmp/final_".$codigo."_".$fecha_corrida."_md.txt", $resultado_fallback["md_results"]);

    if($resultado_fallback["ok"])
        {
        $tokens_glm = isset($resultado_fallback["tokens_glm"]) ? $resultado_fallback["tokens_glm"] : array();
        $tokens_hk  = isset($resultado_fallback["tokens_haiku"]) ? $resultado_fallback["tokens_haiku"] : array();

        log_dual("\nGLM-OCR llamada:\n");
        log_dual("  Tiempo:           ".$resultado_fallback["tiempo_glm"]." s\n");
        log_dual("  Tokens total:     ".number_format((int)(isset($tokens_glm["total"]) ? $tokens_glm["total"] : 0))."\n");
        log_dual("  md_results chars: ".number_format(isset($resultado_fallback["md_results_len"]) ? (int)$resultado_fallback["md_results_len"] : 0)."\n");
        log_dual("  Costo:            ~$".number_format((float)$resultado_fallback["costo_glm"], 6)."\n");

        log_dual("\nHaiku formateador llamada:\n");
        log_dual("  Tiempo:        ".$resultado_fallback["tiempo_haiku"]." s\n");
        log_dual("  Tokens in/out: ".number_format((int)(isset($tokens_hk["input"]) ? $tokens_hk["input"] : 0))." / ".number_format((int)(isset($tokens_hk["output"]) ? $tokens_hk["output"] : 0))."\n");
        log_dual("  Costo:         ~$".number_format((float)$resultado_fallback["costo_haiku"], 6)."\n");
        log_dual("  Stop reason:   ".(isset($resultado_fallback["stop_reason_haiku"]) ? $resultado_fallback["stop_reason_haiku"] : "?")."\n");
        log_dual(avisos_llamada_ia("el formateador", isset($resultado_fallback["usage_haiku"]) ? $resultado_fallback["usage_haiku"] : array(), isset($resultado_fallback["stop_reason_haiku"]) ? $resultado_fallback["stop_reason_haiku"] : ""));

        // Reemplazar SOLO CAJAS del json_1 con CAJAS del fallback.
        $cajas_fb = isset($resultado_fallback["json"]["CAJAS"]) && is_array($resultado_fallback["json"]["CAJAS"])
                  ? $resultado_fallback["json"]["CAJAS"]
                  : array();
        $json_definitivo["CAJAS"] = $cajas_fb;
        $tipo_extraccion = "HAIKU_DOBLE+OCR_FALLBACK";
        }
    else
        {
        $fallback_fallo  = true;
        $tipo_extraccion = "HAIKU_DOBLE";
        $alerta_fallback = "Fallback OCR disparado pero fallo: ".(isset($resultado_fallback["error"]) ? $resultado_fallback["error"] : "?");
        log_dual("\nERROR fallback: ".$alerta_fallback."\n");
        }
    }
else
    {
    log_dual("\n--- FALLBACK OCR: NO disparado ---\n");
    log_dual("Porcentaje largos null en json_1: ".number_format($porcentaje_null, 2)."% (umbral ".number_format($UMBRAL_PORCENTAJE_NULL, 0)."%)\n");
    log_dual("Porcentaje lineas con alerta grid en json_1: ".number_format($porcentaje_alerta_grid, 2)."% (umbral ".number_format($UMBRAL_PORCENTAJE_NULL, 0)."%)\n");
    log_dual("Alerta grid en array global ALERTAS: ".($alerta_grid_global ? "si" : "no")."\n");
    }

// ----------------------------------------------------------------------------
// METADATOS Y COSTO TOTAL
// ----------------------------------------------------------------------------
$tiempo_total   = round(microtime(true) - $t_total_inicio, 2);
$costo_fallback = ($resultado_fallback !== null && $resultado_fallback["ok"]) ? (float)$resultado_fallback["costo"] : 0.0;
$costo_total    = $costo_haiku + $costo_fallback;

// Desglose granular de tiempo por etapa.
$tiempo_haiku_1     = isset($resultado_haiku["tiempo_1"]) ? (float)$resultado_haiku["tiempo_1"] : 0.0;
$tiempo_haiku_2     = isset($resultado_haiku["tiempo_2"]) ? (float)$resultado_haiku["tiempo_2"] : 0.0;
$tiempo_glm_ocr     = ($resultado_fallback !== null && isset($resultado_fallback["tiempo_glm"]))   ? (float)$resultado_fallback["tiempo_glm"]   : 0.0;
$tiempo_formateador = ($resultado_fallback !== null && isset($resultado_fallback["tiempo_haiku"])) ? (float)$resultado_fallback["tiempo_haiku"] : 0.0;

// Desglose granular de costo por etapa.
$r1u = isset($resultado_haiku["r1_usage"]) ? $resultado_haiku["r1_usage"] : array();
$r2u = isset($resultado_haiku["r2_usage"]) ? $resultado_haiku["r2_usage"] : array();
$in1 = isset($r1u["input_tokens"])                ? (int)$r1u["input_tokens"]                : 0;
$ou1 = isset($r1u["output_tokens"])               ? (int)$r1u["output_tokens"]               : 0;
$cc1 = isset($r1u["cache_creation_input_tokens"]) ? (int)$r1u["cache_creation_input_tokens"] : 0;
$cr1 = isset($r1u["cache_read_input_tokens"])     ? (int)$r1u["cache_read_input_tokens"]     : 0;
$in2 = isset($r2u["input_tokens"])                ? (int)$r2u["input_tokens"]                : 0;
$ou2 = isset($r2u["output_tokens"])               ? (int)$r2u["output_tokens"]               : 0;
$cc2 = isset($r2u["cache_creation_input_tokens"]) ? (int)$r2u["cache_creation_input_tokens"] : 0;
$cr2 = isset($r2u["cache_read_input_tokens"])     ? (int)$r2u["cache_read_input_tokens"]     : 0;
$costo_haiku_1 = costo_llamada_ia($r1u);
$costo_haiku_2 = costo_llamada_ia($r2u);
$costo_glm_ocr     = ($resultado_fallback !== null && isset($resultado_fallback["costo_glm"]))   ? (float)$resultado_fallback["costo_glm"]   : 0.0;
$costo_formateador = ($resultado_fallback !== null && isset($resultado_fallback["costo_haiku"])) ? (float)$resultado_fallback["costo_haiku"] : 0.0;

$json_definitivo["METADATOS"] = array(
    "TIPO_EXTRACCION"                => $tipo_extraccion,
    "PORCENTAJE_LARGOS_NULL_INICIAL" => $porcentaje_null,
    "PORCENTAJE_ALERTA_GRID_INICIAL" => $porcentaje_alerta_grid,
    "ALERTA_GRID_GLOBAL_INICIAL"     => $alerta_grid_global ? "si" : "no",
    "TIEMPO_TOTAL_SEGUNDOS"          => $tiempo_total,
    "TIEMPO_HAIKU_1_SEG"             => $tiempo_haiku_1,
    "TIEMPO_HAIKU_2_SEG"             => $tiempo_haiku_2,
    "TIEMPO_GLM_OCR_SEG"             => $tiempo_glm_ocr,
    "TIEMPO_FORMATEADOR_SEG"         => $tiempo_formateador,
    "COSTO_TOTAL_USD"                => $costo_total,
    "COSTO_HAIKU_1_USD"              => $costo_haiku_1,
    "COSTO_HAIKU_2_USD"              => $costo_haiku_2,
    "COSTO_GLM_OCR_USD"              => $costo_glm_ocr,
    "COSTO_FORMATEADOR_USD"          => $costo_formateador,
    "MODELO_FORMATEADOR"             => $modelo_formateador,
    "FECHA_PROCESAMIENTO"            => date("Y-m-d H:i:s")
    );
if($alerta_fallback != "")
    $json_definitivo["METADATOS"]["ALERTA_FALLBACK"] = $alerta_fallback;

// Guardar JSON definitivo en /tmp.
$nombre_definitivo = "final_".$codigo."_".$fecha_corrida."_definitivo.json";
$ruta_tmp_def      = "/tmp/".$nombre_definitivo;
$ruta_def          = $ruta_tmp_def;
file_put_contents($ruta_tmp_def, json_encode($json_definitivo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

// El JSON definitivo NO se copia a public_html. Ahi quedaria accesible por URL sin
// autenticacion (datos de fincas, variedades, cantidades y precios) y, con el cron
// corriendo solo, se acumularia un archivo por factura sin que nadie los borre. El
// dato ya persiste en factura_finca.RESPUESTACLAUDE2 y queda una copia de
// diagnostico en /tmp (no expuesta). El flujo manual tampoco usa esta ruta: el
// endpoint progreso_factura detecta el fin por "=== FIN ===" en el output.

log_dual("\n--- METADATOS ---\n");
log_dual("TIPO_EXTRACCION:                ".$tipo_extraccion."\n");
log_dual("PORCENTAJE_LARGOS_NULL_INICIAL: ".number_format($porcentaje_null, 2)."%\n");
log_dual("PORCENTAJE_ALERTA_GRID_INICIAL: ".number_format($porcentaje_alerta_grid, 2)."%\n");
log_dual("ALERTA_GRID_GLOBAL_INICIAL:     ".($alerta_grid_global ? "si" : "no")."\n");
log_dual("TIEMPO_TOTAL:                   ".$tiempo_total." s\n");
log_dual("COSTO_TOTAL:                    ~$".number_format($costo_total, 6)." USD\n");
if($alerta_fallback != "")
    log_dual("ALERTA_FALLBACK:                ".$alerta_fallback."\n");

log_dual("\n--- DESGLOSE TIEMPO ---\n");
log_dual("Haiku 1:       ".number_format($tiempo_haiku_1, 2)." s\n");
log_dual("Haiku 2:       ".number_format($tiempo_haiku_2, 2)." s\n");
log_dual("GLM-OCR:       ".number_format($tiempo_glm_ocr, 2)." s\n");
log_dual("Formateador:   ".number_format($tiempo_formateador, 2)." s\n");
log_dual("TOTAL:         ".number_format($tiempo_total, 2)." s\n");

log_dual("\n--- DESGLOSE COSTO ---\n");
log_dual("Haiku 1:       ~$".number_format($costo_haiku_1, 6)." USD\n");
log_dual("Haiku 2:       ~$".number_format($costo_haiku_2, 6)." USD\n");
log_dual("GLM-OCR:       ~$".number_format($costo_glm_ocr, 6)." USD\n");
log_dual("Formateador:   ~$".number_format($costo_formateador, 6)." USD\n");
log_dual("TOTAL:         ~$".number_format($costo_total, 6)." USD\n");

log_dual("\nModelo formateador: ".$modelo_formateador."\n");

if($modo_prueba)
    log_dual("\nJSON definitivo en /tmp (diagnostico). MODO PRUEBA: no se graba en la base.\n");
else
    log_dual("\nJSON definitivo en /tmp (diagnostico) y en factura_finca.RESPUESTACLAUDE2.\n");

// ----------------------------------------------------------------------------
// RESUMEN
// ----------------------------------------------------------------------------
$cajas_def         = isset($json_definitivo["CAJAS"]) && is_array($json_definitivo["CAJAS"]) ? $json_definitivo["CAJAS"] : array();
$total_cajas       = count($cajas_def);
$total_lineas      = 0;
$suma_total_lineas = 0.0;
for($i = 0; $i < $total_cajas; $i++)
    {
    $caja      = $cajas_def[$i];
    $contenido = isset($caja["CONTENIDO"]) && is_array($caja["CONTENIDO"]) ? $caja["CONTENIDO"] : array();
    $nc        = count($contenido);
    for($j = 0; $j < $nc; $j++)
        {
        $linea = $contenido[$j];
        $total_lineas++;
        $ptot  = isset($linea["PRECIO_TOTAL"]) ? (float)$linea["PRECIO_TOTAL"] : 0.0;
        $suma_total_lineas += $ptot;
        }
    }

log_dual("\n--- RESUMEN ---\n");
log_dual($total_lineas." lineas en ".$total_cajas." cajas\n");
log_dual("Suma PRECIO_TOTAL lineas: $".number_format($suma_total_lineas, 2)."\n");

// ----------------------------------------------------------------------------
// INSERT EN factura_finca
// ----------------------------------------------------------------------------
$modelo_haiku_doble  = $modelo_ia;
$se_disparo_fallback = ($resultado_fallback !== null);
$hubo_discrepancia   = (isset($resultado_haiku["estado"]) && (int)$resultado_haiku["estado"] == 4);
$estado_factura      = ($se_disparo_fallback || $hubo_discrepancia) ? 4 : 3;

if($se_disparo_fallback)
    {
    $modelo_segundo          = $modelo_formateador;
    $respuesta_cruda_segunda = isset($resultado_fallback["respuesta_haiku"]) ? $resultado_fallback["respuesta_haiku"] : null;
    $tokens_in_2_db          = isset($resultado_fallback["tokens_haiku"]["input"])  ? (int)$resultado_fallback["tokens_haiku"]["input"]  : 0;
    $tokens_out_2_db         = isset($resultado_fallback["tokens_haiku"]["output"]) ? (int)$resultado_fallback["tokens_haiku"]["output"] : 0;
    }
else if(!$resultado_haiku["omitida_segunda_llamada"])
    {
    $modelo_segundo          = $modelo_haiku_doble;
    $respuesta_cruda_segunda = isset($resultado_haiku["respuesta2_cruda"]) ? $resultado_haiku["respuesta2_cruda"] : null;
    $tokens_in_2_db          = $in2;
    $tokens_out_2_db         = $ou2;
    }
else
    {
    $modelo_segundo          = null;
    $respuesta_cruda_segunda = null;
    $tokens_in_2_db          = 0;
    $tokens_out_2_db         = 0;
    }

if($modo_prueba)
    {
    // MODO PRUEBA: no se graba nada (ni factura_finca ni su detalle). Deja
    // /tmp/prueba_ia55_<codigo>.json y la comparacion con lo que leyo el 4.5.
    registra_modo_prueba_ia($codigo, $json_definitivo, $resultado_haiku, $resultado_fallback, $tiempo_total, $costo_total);
    }
else
    {
    $codigo_factura = inserta_factura_finca(
        $codigo,
        $json_definitivo,
        $modelo_haiku_doble, $resultado_haiku["respuesta1_cruda"], $in1, $ou1, $cr1,
        $modelo_segundo, $respuesta_cruda_segunda, $tokens_in_2_db, $tokens_out_2_db,
        $estado_factura
        );
    if($codigo_factura > 0)
        {
        $lineas_det = inserta_detalle_factura_finca($codigo_factura, $json_definitivo);
        log_dual("INSERT en detalle_factura_finca: ".$lineas_det." lineas\n");

        // Guardar el JSON definitivo (limpio, ya estructurado) en RESPUESTACLAUDE2.
        // Sirve para "Restaurar al original" en la consola de consolidados sin
        // tener que re-parsear la respuesta cruda de Claude. Sobrescribe lo que
        // haya quedado en RESPUESTACLAUDE2 desde el INSERT de la cabecera.
        $json_def  = json_encode($json_definitivo, JSON_UNESCAPED_UNICODE);
        $stmt_json = mysqli_prepare($link,
            "UPDATE factura_finca SET RESPUESTACLAUDE2 = ? WHERE CODIGO = ?");
        mysqli_stmt_bind_param($stmt_json, "si", $json_def, $codigo_factura);
        mysqli_stmt_execute($stmt_json);
        mysqli_stmt_close($stmt_json);
        log_dual("JSON definitivo guardado en RESPUESTACLAUDE2 ("
            .strlen($json_def)." bytes)\n");
        }
    }

// ----------------------------------------------------------------------------
// FIN
// ----------------------------------------------------------------------------
log_dual("\n=== FIN ===\n");
log_dual("Tiempo total: ".number_format($tiempo_total, 2)." s\n");
log_dual("\nLog guardado en: ".$archivo_log."\n");
log_dual("\n--- JSON DEFINITIVO ---\n");
if($modo_prueba)
    log_dual("En base de datos: nada (MODO PRUEBA). Resultado: /tmp/prueba_ia55_".$codigo.".json\n");
else
    log_dual("En base de datos: factura_finca.RESPUESTACLAUDE2\n");
log_dual("Copia de diagnostico en /tmp/: ".$nombre_definitivo."\n");
log_dual("\nArchivos crudos en /tmp/: final_".$codigo."_".$fecha_corrida."_*\n");

if($fh_log) fclose($fh_log);


// ============================================================================
//  inserta_factura_finca - INSERT en factura_finca con los datos del JSON
//  definitivo + crudos + metadata de las llamadas Haiku doble / formateador.
//  Las columnas no listadas reciben NULL via el default de MySQL.
//  Retorna mysqli_insert_id($link) si OK, 0 si falla.
// ============================================================================
function inserta_factura_finca(
    $codigo_adjunto,
    $arreglo_definitivo,
    $modelo_1, $respuesta_cruda_1, $tokens_in_1, $tokens_out_1, $tokens_cache_read,
    $modelo_2, $respuesta_cruda_2, $tokens_in_2, $tokens_out_2,
    $estado
    )
    {
    global $link;
    // Reabrir conexion MySQL (cerrada al inicio antes de las llamadas API).
    include("variables_globales.php");
    $link = mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
    mysqli_query($link, "SET CHARACTER SET utf8");

    $cabecera        = isset($arreglo_definitivo["CABECERA"])        ? $arreglo_definitivo["CABECERA"]        : array();
    $logistica       = isset($arreglo_definitivo["LOGISTICA"])       ? $arreglo_definitivo["LOGISTICA"]       : array();
    $resumen_empaque = isset($arreglo_definitivo["RESUMEN_EMPAQUE"]) ? $arreglo_definitivo["RESUMEN_EMPAQUE"] : array();
    $alertas_arr     = isset($arreglo_definitivo["ALERTAS"])         ? $arreglo_definitivo["ALERTAS"]         : array();
    $metadatos       = isset($arreglo_definitivo["METADATOS"])       ? $arreglo_definitivo["METADATOS"]       : array();

    $alertas_json = json_encode($alertas_arr, JSON_UNESCAPED_UNICODE);

    $sql = "INSERT INTO factura_finca (
        CODIGO, ESTADO, CODIGOADJUNTO, FINCA, RUCFINCA, NUMEROFACTURA,
        FECHAFACTURACION, CLIENTEMARCACION, MONEDA, SUBTOTAL, DESCUENTO,
        IVAPORCENTAJE, IVAVALOR, CARGOFLETE, CARGOCAJAS, CARGOOTROS, TOTAL,
        PAISDESTINO, GUIA, GUIAHIJA, DAE, AEROLINEA, NOMBREAGENCIA,
        FULLBOX, HALFBOX, QUARTERBOX, OCTAVEBOX, TOTALCAJASEQUIVALENTES,
        TOTALRAMOS, TOTALTALLOS, PESOBRUTOKG, PESONETOKG,
        ALERTAS, MODELOCLAUDE, MODELOCLAUDE2,
        RESPUESTACLAUDE, RESPUESTACLAUDE2,
        TOKENS_INPUT_1, TOKENS_OUTPUT_1, TOKENS_CACHE_READ,
        TOKENS_INPUT_2, TOKENS_OUTPUT_2,
        CODIGOUSUARIOREGISTRA, FECHAPROCESADA, FECHAREGISTRO
    ) VALUES (
        0,
        ".sql_numero($estado).",
        ".sql_numero($codigo_adjunto).",
        ".sql_string(isset($cabecera["FINCA_PROVEEDOR"])     ? $cabecera["FINCA_PROVEEDOR"]     : null).",
        ".sql_string(isset($cabecera["RUC_PROVEEDOR"])       ? $cabecera["RUC_PROVEEDOR"]       : null).",
        ".sql_string(isset($cabecera["NUMERO_FACTURA"])      ? $cabecera["NUMERO_FACTURA"]      : null).",
        ".sql_string(isset($cabecera["FECHA_FACTURACION"])   ? $cabecera["FECHA_FACTURACION"]   : null).",
        ".sql_string(isset($cabecera["CLIENTE_MARCACION"])   ? $cabecera["CLIENTE_MARCACION"]   : null).",
        'USD',
        ".sql_numero(isset($cabecera["SUBTOTAL"])            ? $cabecera["SUBTOTAL"]            : null).",
        ".sql_numero(isset($cabecera["DESCUENTO"])           ? $cabecera["DESCUENTO"]           : null).",
        ".sql_numero(isset($cabecera["IVA_PORCENTAJE"])      ? $cabecera["IVA_PORCENTAJE"]      : null).",
        ".sql_numero(isset($cabecera["IVA_VALOR"])           ? $cabecera["IVA_VALOR"]           : null).",
        ".sql_numero(isset($cabecera["CARGO_FLETE"])         ? $cabecera["CARGO_FLETE"]         : null).",
        ".sql_numero(isset($cabecera["CARGO_CAJAS"])         ? $cabecera["CARGO_CAJAS"]         : null).",
        ".sql_numero(isset($cabecera["CARGO_OTROS"])         ? $cabecera["CARGO_OTROS"]         : null).",
        ".sql_numero(isset($cabecera["TOTAL"])               ? $cabecera["TOTAL"]               : null).",
        ".sql_string(isset($logistica["PAIS_DESTINO"])       ? $logistica["PAIS_DESTINO"]       : null).",
        ".sql_string(isset($logistica["MAWB"])               ? $logistica["MAWB"]               : null).",
        ".sql_string(isset($logistica["HAWB"])               ? $logistica["HAWB"]               : null).",
        ".sql_string(isset($logistica["DAE"])                ? $logistica["DAE"]                : null).",
        ".sql_string(isset($logistica["AEROLINEA"])          ? $logistica["AEROLINEA"]          : null).",
        ".sql_string(isset($logistica["FORWARDER"])          ? $logistica["FORWARDER"]          : null).",
        ".sql_numero(isset($resumen_empaque["FULL_BOX"])                 ? $resumen_empaque["FULL_BOX"]                 : null).",
        ".sql_numero(isset($resumen_empaque["HALF_BOX"])                 ? $resumen_empaque["HALF_BOX"]                 : null).",
        ".sql_numero(isset($resumen_empaque["QUARTER_BOX"])              ? $resumen_empaque["QUARTER_BOX"]              : null).",
        ".sql_numero(isset($resumen_empaque["OCTAVE_BOX"])               ? $resumen_empaque["OCTAVE_BOX"]               : null).",
        ".sql_numero(isset($resumen_empaque["TOTAL_CAJAS_EQUIVALENTES"]) ? $resumen_empaque["TOTAL_CAJAS_EQUIVALENTES"] : null).",
        ".sql_numero(isset($resumen_empaque["TOTAL_RAMOS"])              ? $resumen_empaque["TOTAL_RAMOS"]              : null).",
        ".sql_numero(isset($resumen_empaque["TOTAL_TALLOS"])             ? $resumen_empaque["TOTAL_TALLOS"]             : null).",
        ".sql_numero(isset($resumen_empaque["PESO_BRUTO_KG"])            ? $resumen_empaque["PESO_BRUTO_KG"]            : null).",
        ".sql_numero(isset($resumen_empaque["PESO_NETO_KG"])             ? $resumen_empaque["PESO_NETO_KG"]             : null).",
        ".sql_string($alertas_json).",
        ".sql_string($modelo_1).",
        ".sql_string($modelo_2).",
        ".sql_string($respuesta_cruda_1).",
        ".sql_string($respuesta_cruda_2).",
        ".sql_numero($tokens_in_1).",
        ".sql_numero($tokens_out_1).",
        ".sql_numero($tokens_cache_read).",
        ".sql_numero($tokens_in_2).",
        ".sql_numero($tokens_out_2).",
        0,
        ".sql_string(isset($metadatos["FECHA_PROCESAMIENTO"]) ? $metadatos["FECHA_PROCESAMIENTO"] : null).",
        NOW()
    )";

    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        {
        log_dual("ERROR INSERT factura_finca: ".mysqli_error($link)."\n");
        return 0;
        }
    $codigo_nuevo = mysqli_insert_id($link);
    log_dual("INSERT en factura_finca: CODIGO=".$codigo_nuevo.", ESTADO=".$estado."\n");
    return $codigo_nuevo;
    }


// ============================================================================
//  inserta_detalle_factura_finca - INSERT por cada linea de CAJAS[i].CONTENIDO[j].
//  Retorna el numero de lineas insertadas correctamente.
// ============================================================================
function inserta_detalle_factura_finca($codigo_factura, $arreglo_definitivo)
    {
    global $link;
    // Reabrir conexion MySQL si esta cerrada (puede llegar aqui despues de
    // inserta_factura_finca, en cuyo caso ya esta abierta; o despues de un
    // largo proceso si la usaron sola).
    if(!$link || !@mysqli_ping($link))
        {
        include("variables_globales.php");
        $link = mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
        mysqli_query($link, "SET CHARACTER SET utf8");
        }

    $cajas = isset($arreglo_definitivo["CAJAS"]) ? $arreglo_definitivo["CAJAS"] : array();
    $total_cajas = count($cajas);
    $indice_linea = 0;
    $lineas_ok    = 0;

    for($i=0; $i<$total_cajas; $i++)
        {
        $numero_caja = isset($cajas[$i]["NUMERO_CAJA"]) ? $cajas[$i]["NUMERO_CAJA"] : null;
        $tipo_caja   = isset($cajas[$i]["TIPO_CAJA"])   ? $cajas[$i]["TIPO_CAJA"]   : null;
        $contenido   = isset($cajas[$i]["CONTENIDO"])   ? $cajas[$i]["CONTENIDO"]   : array();
        $total_lin   = count($contenido);

        for($j=0; $j<$total_lin; $j++)
            {
            $indice_linea++;
            $L = $contenido[$j];

            $sql = "INSERT INTO detalle_factura_finca (
                CODIGO, ESTADO, CODIGOFACTURAFINCA, NUMEROCAJA, TIPOCAJA, INDICELINEA,
                PRODUCTO, VARIEDAD, LARGO, GRADO,
                TALLOSPORRAMO, RAMOS, TALLOSTOTAL,
                PRECIOUNITARIO, PRECIOTOTAL, ALERTA,
                CODIGOUSUARIOREGISTRA, FECHAREGISTRO
            ) VALUES (
                0, 1,
                ".sql_numero($codigo_factura).",
                ".sql_numero($numero_caja).",
                ".sql_string($tipo_caja).",
                ".sql_numero($indice_linea).",
                ".sql_string(isset($L["PRODUCTO"])         ? $L["PRODUCTO"]         : null).",
                ".sql_string(isset($L["VARIEDAD"])         ? $L["VARIEDAD"]         : null).",
                ".sql_numero(isset($L["LARGO"])            ? $L["LARGO"]            : null).",
                ".sql_string(isset($L["GRADO"])            ? $L["GRADO"]            : null).",
                ".sql_numero(isset($L["TALLOS_POR_RAMO"])  ? $L["TALLOS_POR_RAMO"]  : null).",
                ".sql_numero(isset($L["RAMOS"])            ? $L["RAMOS"]            : null).",
                ".sql_numero(isset($L["TALLOS_TOTAL"])     ? $L["TALLOS_TOTAL"]     : null).",
                ".sql_numero(isset($L["PRECIO_UNITARIO"])  ? $L["PRECIO_UNITARIO"]  : null).",
                ".sql_numero(isset($L["PRECIO_TOTAL"])     ? $L["PRECIO_TOTAL"]     : null).",
                ".sql_string(isset($L["ALERTA"])           ? $L["ALERTA"]           : null).",
                0, NOW()
            )";

            $r = mysqli_query($link, $sql);
            if($r)
                $lineas_ok++;
            else
                log_dual("ERROR INSERT detalle linea ".$indice_linea.": ".mysqli_error($link)."\n");
            }
        }

    return $lineas_ok;
    }


// ============================================================================
//  MODO PRUEBA (--prueba): no se graba nada en la base (ni factura_finca, ni
//  su detalle, ni ESTADOIA, ni CAMPOE1) y no se toma el lock. Deja el
//  resultado en /tmp/prueba_ia55_<codigo>.json (JSON leido, tokens, costo y
//  tiempo) y, si el adjunto ya tiene factura_finca, compara linea por linea
//  contra lo que leyo el 4.5.
// ============================================================================
function registra_modo_prueba_ia($codigo_adjunto, $json_definitivo, $resultado_haiku, $resultado_fallback, $tiempo_total, $costo_total)
    {
    global $modelo_ia, $esfuerzo_ia, $pensamiento_ia;

    // Llamadas a la IA de esta corrida.
    $llamadas   = array();
    $llamadas[] = datos_llamada_prueba_ia("lectura 1",
        isset($resultado_haiku["r1_usage"]) ? $resultado_haiku["r1_usage"] : array(),
        isset($resultado_haiku["respuesta1_cruda"]) ? $resultado_haiku["respuesta1_cruda"] : null,
        isset($resultado_haiku["tiempo_1"]) ? $resultado_haiku["tiempo_1"] : 0);
    if(empty($resultado_haiku["omitida_segunda_llamada"]))
        $llamadas[] = datos_llamada_prueba_ia("lectura 2",
            isset($resultado_haiku["r2_usage"]) ? $resultado_haiku["r2_usage"] : array(),
            isset($resultado_haiku["respuesta2_cruda"]) ? $resultado_haiku["respuesta2_cruda"] : null,
            isset($resultado_haiku["tiempo_2"]) ? $resultado_haiku["tiempo_2"] : 0);
    if($resultado_fallback !== null && isset($resultado_fallback["usage_haiku"]))
        $llamadas[] = datos_llamada_prueba_ia("formateador",
            $resultado_fallback["usage_haiku"],
            isset($resultado_fallback["respuesta_haiku"]) ? $resultado_fallback["respuesta_haiku"] : null,
            isset($resultado_fallback["tiempo_haiku"]) ? $resultado_fallback["tiempo_haiku"] : 0);

    $tokens = array("ENTRADA" => 0, "SALIDA" => 0, "CACHE_LECTURA" => 0, "CACHE_ESCRITURA" => 0);
    $total_llamadas = count($llamadas);
    for($i=1; $i<=$total_llamadas; $i++)
        {
        $tokens["ENTRADA"]         += $llamadas[$i-1]["TOKENS_ENTRADA"];
        $tokens["SALIDA"]          += $llamadas[$i-1]["TOKENS_SALIDA"];
        $tokens["CACHE_LECTURA"]   += $llamadas[$i-1]["TOKENS_CACHE_LECTURA"];
        $tokens["CACHE_ESCRITURA"] += $llamadas[$i-1]["TOKENS_CACHE_ESCRITURA"];
        }

    $resultado = array(
        "CODIGO_ADJUNTO"  => (int)$codigo_adjunto,
        "MODELO"          => $modelo_ia,
        "ESFUERZO"        => $esfuerzo_ia,
        "PENSAMIENTO"     => $pensamiento_ia,
        "FECHA"           => date("Y-m-d H:i:s"),
        "TIEMPO_SEGUNDOS" => (float)$tiempo_total,
        "COSTO_USD"       => (float)$costo_total,
        "TOKENS"          => $tokens,
        "LLAMADAS"        => $llamadas,
        "JSON_LEIDO"      => $json_definitivo,
        "COMPARACION"     => null
        );

    // Comparacion con lo que leyo el 4.5 (solo lectura en la base).
    $guardada = lee_factura_guardada_ia($codigo_adjunto);
    if(is_array($guardada))
        $resultado["COMPARACION"] = compara_con_guardada_ia($guardada, $json_definitivo, $tiempo_total, $costo_total);
    else
        log_dual("\nComparacion: ".$guardada."\n");

    $ruta = "/tmp/prueba_ia55_".(int)$codigo_adjunto.".json";
    file_put_contents($ruta, json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    log_dual("\nMODO PRUEBA: no se grabo nada en la base. Resultado en ".$ruta."\n");
    }


// Tokens, costo, tarifa, stop_reason y tiempo de una llamada (modo prueba).
function datos_llamada_prueba_ia($nombre, $usage, $respuesta_cruda, $tiempo)
    {
    $data        = ($respuesta_cruda !== null) ? json_decode((string)$respuesta_cruda, true) : null;
    $tarifa_alta = false;
    $costo       = costo_llamada_ia($usage, $tarifa_alta);
    return array(
        "LLAMADA"                => $nombre,
        "TOKENS_ENTRADA"         => isset($usage["input_tokens"])                ? (int)$usage["input_tokens"]                : 0,
        "TOKENS_SALIDA"          => isset($usage["output_tokens"])               ? (int)$usage["output_tokens"]               : 0,
        "TOKENS_CACHE_LECTURA"   => isset($usage["cache_read_input_tokens"])     ? (int)$usage["cache_read_input_tokens"]     : 0,
        "TOKENS_CACHE_ESCRITURA" => isset($usage["cache_creation_input_tokens"]) ? (int)$usage["cache_creation_input_tokens"] : 0,
        "COSTO_USD"              => $costo,
        "TARIFA"                 => $tarifa_alta ? "x5 (prompt de mas de 100.000 tokens)" : "normal",
        "STOP_REASON"            => (is_array($data) && isset($data["stop_reason"])) ? $data["stop_reason"] : null,
        "TIEMPO_SEGUNDOS"        => (float)$tiempo
        );
    }


// Factura que el 4.5 ya grabo para este adjunto (la mas reciente). SOLO
// LECTURA. Retorna un array, o un texto con el motivo si no hay con que
// comparar.
function lee_factura_guardada_ia($codigo_adjunto)
    {
    global $link;
    // La conexion se cerro antes de las llamadas a la API: abrir una nueva,
    // igual que inserta_factura_finca. Errores como valor de retorno: el modo
    // prueba no graba nada, asi que no afecta a otras consultas.
    mysqli_report(MYSQLI_REPORT_OFF);
    include("variables_globales.php");
    $link = @mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
    if(!$link)
        return "no se pudo conectar a la base para comparar.";
    mysqli_query($link, "SET CHARACTER SET utf8");

    $sql = "SELECT
        CODIGO AS CODIGO,
        ESTADO AS ESTADO,
        TOTAL AS TOTAL,
        MODELOCLAUDE AS MODELOCLAUDE,
        RESPUESTACLAUDE2 AS RESPUESTACLAUDE2
        FROM factura_finca
        WHERE CODIGOADJUNTO = ".(int)$codigo_adjunto."
        ORDER BY CODIGO DESC
        LIMIT 1";
    $resultado = mysqli_query($link, $sql);
    if(!$resultado)
        return "no se pudo leer factura_finca (".mysqli_error($link).").";
    if(mysqli_num_rows($resultado) == 0)
        return "el adjunto no tiene factura_finca guardada; no hay con que comparar.";
    $fila = mysqli_fetch_assoc($resultado);

    // Referencia: la lectura original del 4.5 (RESPUESTACLAUDE2, sin las
    // ediciones manuales del detalle). Si no esta, el detalle actual.
    $json_45 = json_decode((string)$fila["RESPUESTACLAUDE2"], true);
    if(!is_array($json_45) || !isset($json_45["CAJAS"]) || !is_array($json_45["CAJAS"]))
        $json_45 = null;

    $lineas = array();
    if($json_45 !== null)
        $lineas = lineas_comparables_ia($json_45);
    else
        {
        $sql_detalle = "SELECT
            NUMEROCAJA AS NUMEROCAJA,
            VARIEDAD AS VARIEDAD,
            LARGO AS LARGO,
            TALLOSTOTAL AS TALLOSTOTAL,
            PRECIOUNITARIO AS PRECIOUNITARIO,
            PRECIOTOTAL AS PRECIOTOTAL
            FROM detalle_factura_finca
            WHERE CODIGOFACTURAFINCA = ".(int)$fila["CODIGO"]."
            ORDER BY INDICELINEA";
        $resultado_detalle = mysqli_query($link, $sql_detalle);
        if($resultado_detalle)
            {
            $total_filas = mysqli_num_rows($resultado_detalle);
            for($i=1; $i<=$total_filas; $i++)
                {
                $fila_detalle = mysqli_fetch_assoc($resultado_detalle);
                $lineas[] = array(
                    "CAJA"            => $fila_detalle["NUMEROCAJA"],
                    "VARIEDAD"        => (string)$fila_detalle["VARIEDAD"],
                    "LARGO"           => $fila_detalle["LARGO"],
                    "TALLOS"          => $fila_detalle["TALLOSTOTAL"],
                    "PRECIO_UNITARIO" => $fila_detalle["PRECIOUNITARIO"],
                    "PRECIO_TOTAL"    => $fila_detalle["PRECIOTOTAL"]
                    );
                }
            }
        }

    return array(
        "CODIGO" => (int)$fila["CODIGO"],
        "ESTADO" => $fila["ESTADO"],
        "TOTAL"  => $fila["TOTAL"],
        "MODELO" => (string)$fila["MODELOCLAUDE"],
        "JSON"   => $json_45,
        "LINEAS" => $lineas
        );
    }


// Lineas de un JSON de factura (CAJAS[].CONTENIDO[]) con los campos que se
// comparan.
function lineas_comparables_ia($json)
    {
    $lineas      = array();
    $cajas       = (isset($json["CAJAS"]) && is_array($json["CAJAS"])) ? $json["CAJAS"] : array();
    $total_cajas = count($cajas);
    for($i=1; $i<=$total_cajas; $i++)
        {
        $caja         = $cajas[$i-1];
        $contenido    = (is_array($caja) && isset($caja["CONTENIDO"]) && is_array($caja["CONTENIDO"])) ? $caja["CONTENIDO"] : array();
        $total_lineas = count($contenido);
        for($j=1; $j<=$total_lineas; $j++)
            {
            $linea = is_array($contenido[$j-1]) ? $contenido[$j-1] : array();
            $lineas[] = array(
                "CAJA"            => isset($caja["NUMERO_CAJA"])      ? $caja["NUMERO_CAJA"]      : null,
                "VARIEDAD"        => isset($linea["VARIEDAD"])        ? (string)$linea["VARIEDAD"] : "",
                "LARGO"           => isset($linea["LARGO"])           ? $linea["LARGO"]           : null,
                "TALLOS"          => isset($linea["TALLOS_TOTAL"])    ? $linea["TALLOS_TOTAL"]    : null,
                "PRECIO_UNITARIO" => isset($linea["PRECIO_UNITARIO"]) ? $linea["PRECIO_UNITARIO"] : null,
                "PRECIO_TOTAL"    => isset($linea["PRECIO_TOTAL"])    ? $linea["PRECIO_TOTAL"]    : null
                );
            }
        }
    return $lineas;
    }


// Valor comparable de un campo: variedad en mayusculas y sin espacios de mas,
// numeros como numero, vacio o null como "-".
function valor_normalizado_ia($campo, $valor)
    {
    if($valor === null || $valor === "" || $valor === "null")
        return "-";
    if(is_numeric($valor) && $campo != "VARIEDAD")
        return (string)(0 + $valor);
    $texto = trim((string)$valor);
    $texto = function_exists("mb_strtoupper") ? mb_strtoupper($texto, "UTF-8") : strtoupper($texto);
    return preg_replace('/\s+/', ' ', $texto);
    }


// Clave de una linea para emparejar, con los campos indicados.
function clave_linea_ia($linea, $campos)
    {
    $partes       = array();
    $total_campos = count($campos);
    for($i=1; $i<=$total_campos; $i++)
        {
        $campo    = $campos[$i-1];
        $partes[] = valor_normalizado_ia($campo, isset($linea[$campo]) ? $linea[$campo] : null);
        }
    return implode("|", $partes);
    }


// Diferencias entre dos lineas emparejadas ("" si son iguales). Los precios
// se comparan con tolerancia de redondeo.
function diferencias_linea_ia($linea_45, $linea_55)
    {
    $diferencias = array();
    $campos = array(
        1 => array("CAJA",            "caja",            0),
             array("LARGO",           "largo",           0),
             array("TALLOS",          "tallos",          0),
             array("PRECIO_UNITARIO", "precio unitario", 0.00005),
             array("PRECIO_TOTAL",    "total",           0.005)
        );
    $total_campos = count($campos);
    for($i=1; $i<=$total_campos; $i++)
        {
        $campo      = $campos[$i][0];
        $tolerancia = $campos[$i][2];
        $valor_45   = isset($linea_45[$campo]) ? $linea_45[$campo] : null;
        $valor_55   = isset($linea_55[$campo]) ? $linea_55[$campo] : null;
        if($tolerancia > 0 && is_numeric($valor_45) && is_numeric($valor_55))
            $iguales = (abs((float)$valor_45 - (float)$valor_55) < $tolerancia);
        else
            $iguales = (valor_normalizado_ia($campo, $valor_45) === valor_normalizado_ia($campo, $valor_55));
        if(!$iguales)
            $diferencias[] = $campos[$i][1]." ".valor_normalizado_ia($campo, $valor_45)." -> ".valor_normalizado_ia($campo, $valor_55);
        }
    return implode(", ", $diferencias);
    }


// Empareja cada linea del 4.5 con una del 5.5: primero misma caja + variedad +
// largo; despues misma caja + variedad; despues variedad + largo (por si
// cambio la numeracion de las cajas). Lo que sobra queda "SOLO EN 4.5" o
// "SOLO EN 5.5". Devuelve las filas en el orden del 4.5.
function compara_lineas_ia($lineas_45, $lineas_55)
    {
    $total_45  = count($lineas_45);
    $total_55  = count($lineas_55);
    $pareja_45 = array();
    $usada_55  = array();
    $criterios = array(
        1 => array("CAJA", "VARIEDAD", "LARGO"),
             array("CAJA", "VARIEDAD"),
             array("VARIEDAD", "LARGO")
        );
    $total_criterios = count($criterios);
    for($c=1; $c<=$total_criterios; $c++)
        {
        for($i=1; $i<=$total_45; $i++)
            {
            if(isset($pareja_45[$i]))
                continue;
            $clave_45 = clave_linea_ia($lineas_45[$i-1], $criterios[$c]);
            for($j=1; $j<=$total_55; $j++)
                {
                if(isset($usada_55[$j]))
                    continue;
                if(clave_linea_ia($lineas_55[$j-1], $criterios[$c]) === $clave_45)
                    {
                    $pareja_45[$i] = $j;
                    $usada_55[$j]  = true;
                    break;
                    }
                }
            }
        }

    $filas = array();
    for($i=1; $i<=$total_45; $i++)
        {
        if(!isset($pareja_45[$i]))
            {
            $filas[] = array("RESULTADO" => "SOLO EN 4.5", "DIFERENCIAS" => "", "LINEA_45" => $lineas_45[$i-1], "LINEA_55" => null);
            continue;
            }
        $linea_55    = $lineas_55[$pareja_45[$i]-1];
        $diferencias = diferencias_linea_ia($lineas_45[$i-1], $linea_55);
        $filas[] = array(
            "RESULTADO"   => ($diferencias == "") ? "IGUAL" : "DISTINTA",
            "DIFERENCIAS" => $diferencias,
            "LINEA_45"    => $lineas_45[$i-1],
            "LINEA_55"    => $linea_55
            );
        }
    for($j=1; $j<=$total_55; $j++)
        {
        if(!isset($usada_55[$j]))
            $filas[] = array("RESULTADO" => "SOLO EN 5.5", "DIFERENCIAS" => "", "LINEA_45" => null, "LINEA_55" => $lineas_55[$j-1]);
        }
    return $filas;
    }


// Suma de PRECIO_TOTAL de las lineas.
function suma_lineas_ia($lineas)
    {
    $suma         = 0.0;
    $total_lineas = count($lineas);
    for($i=1; $i<=$total_lineas; $i++)
        {
        if(isset($lineas[$i-1]["PRECIO_TOTAL"]) && is_numeric($lineas[$i-1]["PRECIO_TOTAL"]))
            $suma += (float)$lineas[$i-1]["PRECIO_TOTAL"];
        }
    return round($suma, 2);
    }


// Texto de un valor para el resumen ("sin dato" si no hay).
function texto_valor_ia($valor, $tipo)
    {
    if($valor === null || $valor === "" || !is_numeric($valor))
        return "sin dato";
    if($tipo == "dinero")
        return "$".number_format((float)$valor, 2);
    if($tipo == "costo")
        return "~$".number_format((float)$valor, 6);
    return number_format((float)$valor, 1)." s";
    }


// Compara linea por linea la lectura del 5.5 con la del 4.5 (variedad, largo,
// tallos, precio unitario y total de la linea), lo muestra en el log y lo
// devuelve para el JSON de la prueba.
function compara_con_guardada_ia($guardada, $json_55, $tiempo_55, $costo_55)
    {
    $lineas_45 = $guardada["LINEAS"];
    $lineas_55 = lineas_comparables_ia($json_55);
    $filas     = compara_lineas_ia($lineas_45, $lineas_55);

    $conteo       = array("IGUAL" => 0, "DISTINTA" => 0, "SOLO EN 4.5" => 0, "SOLO EN 5.5" => 0);
    $total_filas  = count($filas);
    for($i=1; $i<=$total_filas; $i++)
        $conteo[$filas[$i-1]["RESULTADO"]]++;

    // Total de la factura segun cada modelo (cabecera y suma de lineas).
    $json_45   = $guardada["JSON"];
    $total_45  = ($json_45 !== null && isset($json_45["CABECERA"]["TOTAL"])) ? $json_45["CABECERA"]["TOTAL"] : $guardada["TOTAL"];
    $total_55  = isset($json_55["CABECERA"]["TOTAL"]) ? $json_55["CABECERA"]["TOTAL"] : null;
    $suma_45   = suma_lineas_ia($lineas_45);
    $suma_55   = suma_lineas_ia($lineas_55);

    // Costo y tiempo del 4.5: los que guardo en METADATOS, si estan.
    $costo_45  = ($json_45 !== null && isset($json_45["METADATOS"]["COSTO_TOTAL_USD"]))       ? (float)$json_45["METADATOS"]["COSTO_TOTAL_USD"]       : null;
    $tiempo_45 = ($json_45 !== null && isset($json_45["METADATOS"]["TIEMPO_TOTAL_SEGUNDOS"])) ? (float)$json_45["METADATOS"]["TIEMPO_TOTAL_SEGUNDOS"] : null;

    $referencia = ($json_45 !== null)
        ? "lectura original del 4.5 guardada en factura_finca.RESPUESTACLAUDE2 (sin ediciones manuales)"
        : "detalle_factura_finca actual (puede incluir ediciones manuales)";

    log_dual("\n--- COMPARACION CON EL 4.5 ---\n");
    log_dual("factura_finca CODIGO=".$guardada["CODIGO"].", ESTADO=".$guardada["ESTADO"].", modelo ".$guardada["MODELO"]."\n");
    log_dual("Referencia: ".$referencia."\n\n");
    log_dual(str_pad("Caja", 6).str_pad("Variedad", 26).str_pad("Largo", 7).str_pad("Tallos", 8).str_pad("P.unit", 9).str_pad("Total", 10)."Resultado\n");
    for($i=1; $i<=$total_filas; $i++)
        {
        $fila     = $filas[$i-1];
        $linea    = ($fila["LINEA_45"] !== null) ? $fila["LINEA_45"] : $fila["LINEA_55"];
        $variedad = valor_normalizado_ia("VARIEDAD", $linea["VARIEDAD"]);
        $variedad = function_exists("mb_substr") ? mb_substr($variedad, 0, 24, "UTF-8") : substr($variedad, 0, 24);
        log_dual(str_pad(valor_normalizado_ia("CAJA", $linea["CAJA"]), 6)
            .str_pad($variedad, 26)
            .str_pad(valor_normalizado_ia("LARGO", $linea["LARGO"]), 7)
            .str_pad(valor_normalizado_ia("TALLOS", $linea["TALLOS"]), 8)
            .str_pad(valor_normalizado_ia("PRECIO_UNITARIO", $linea["PRECIO_UNITARIO"]), 9)
            .str_pad(valor_normalizado_ia("PRECIO_TOTAL", $linea["PRECIO_TOTAL"]), 10)
            .$fila["RESULTADO"].($fila["DIFERENCIAS"] != "" ? ": ".$fila["DIFERENCIAS"] : "")."\n");
        }

    log_dual("\nRESUMEN\n");
    log_dual("  Lineas iguales:   ".$conteo["IGUAL"]."\n");
    log_dual("  Lineas distintas: ".$conteo["DISTINTA"]."\n");
    log_dual("  Solo en el 4.5:   ".$conteo["SOLO EN 4.5"]."\n");
    log_dual("  Solo en el 5.5:   ".$conteo["SOLO EN 5.5"]."\n");
    log_dual("  Total factura:    4.5 ".texto_valor_ia($total_45, "dinero")." | 5.5 ".texto_valor_ia($total_55, "dinero")."\n");
    log_dual("  Suma de lineas:   4.5 ".texto_valor_ia($suma_45, "dinero")." | 5.5 ".texto_valor_ia($suma_55, "dinero")."\n");
    log_dual("  Costo:            4.5 ".texto_valor_ia($costo_45, "costo")." | 5.5 ".texto_valor_ia($costo_55, "costo")."\n");
    log_dual("  Tiempo:           4.5 ".texto_valor_ia($tiempo_45, "tiempo")." | 5.5 ".texto_valor_ia($tiempo_55, "tiempo")."\n");

    return array(
        "FACTURA_FINCA_CODIGO" => $guardada["CODIGO"],
        "REFERENCIA"           => $referencia,
        "LINEAS_IGUALES"       => $conteo["IGUAL"],
        "LINEAS_DISTINTAS"     => $conteo["DISTINTA"],
        "SOLO_EN_45"           => $conteo["SOLO EN 4.5"],
        "SOLO_EN_55"           => $conteo["SOLO EN 5.5"],
        "TOTAL_FACTURA_45"     => $total_45,
        "TOTAL_FACTURA_55"     => $total_55,
        "SUMA_LINEAS_45"       => $suma_45,
        "SUMA_LINEAS_55"       => $suma_55,
        "COSTO_45_USD"         => $costo_45,
        "COSTO_55_USD"         => (float)$costo_55,
        "TIEMPO_45_SEGUNDOS"   => $tiempo_45,
        "TIEMPO_55_SEGUNDOS"   => (float)$tiempo_55,
        "LINEAS"               => $filas
        );
    }
