<?php
     
// ============================================================================
//  procesa_factura_final_cli_haiku.php
//  Variante CLI usando Claude Haiku 4.5 como formateador del fallback OCR
//  (en lugar de Sonnet 4.5). Misma logica: Haiku doble sobre PDF directo +
//  fallback GLM-OCR -> Haiku formateador si >20% nulls.
//  Sin HTML, salida texto plano y log dual a archivo.
// 
//  Uso: php procesa_factura_final_cli_haiku.php <codigo>
//  Ejemplo: php procesa_factura_final_cli_haiku.php 79
// ============================================================================
    
// Solo por CLI: estos scripts viven en public_html (alcanzables por URL) y
// llaman a APIs de pago. Si se abren por web -> 403 y salir.
if(php_sapi_name() != "cli")
    {
    header("HTTP/1.1 403 Forbidden");
    echo "Este script solo se ejecuta por linea de comandos (CLI).";
    exit;
    }

// ----------------------------------------------------------------------------
// DESVIO A HAIKU 5.5 (config_ia.php): 1 = Haiku 4.5 (este archivo, como
// siempre); 2 = Haiku 5.5 (procesa_factura_final_cli_haiku55.php).
// - config_ia.php se lee como TEXTO (sin include): un error de escritura en
//   ese archivo nunca detiene el procesamiento. Si falta, esta danado o el
//   valor no es 2, se sigue con este archivo exactamente como hoy.
// - El 5.5 corre como PROCESO APARTE (passthru), sin include ni require: los
//   dos archivos declaran funciones con los mismos nombres ("Cannot
//   redeclare"). Su salida (marcadores incluidos) y su codigo de salida les
//   llegan igual al cron, al boton de procesar y a la subida manual.
// - --prueba solo existe en el 5.5: con ese argumento siempre se desvia, y si
//   no se puede, se sale sin procesar (un --prueba nunca graba con el 4.5).
// ----------------------------------------------------------------------------
$version_ia_desvio = 1;
$texto_config_ia   = @file_get_contents(__DIR__."/config_ia.php");
if(is_string($texto_config_ia))
    {
    // Sin comentarios de bloque; vale la ultima asignacion, como en PHP.
    $texto_config_ia = (string)preg_replace('#/\*.*?\*/#s', '', $texto_config_ia);
    if(preg_match_all('/^[ \t]*(?:<\?php\s+)?\$version_ia[ \t]*=[ \t]*["\']?(\d+)["\']?[ \t]*;/m', $texto_config_ia, $valores_config_ia) && count($valores_config_ia[1]) > 0)
        $version_ia_desvio = (int)$valores_config_ia[1][count($valores_config_ia[1]) - 1];
    }
$pide_prueba_ia = in_array("--prueba", $argv, true);
// #088: --sin-grabar (lee, controla, verifica y deja el JSON definitivo en
// /tmp, pero termina antes de cualquier INSERT o UPDATE) solo existe en este
// archivo. El 5.5 no lo conoce y grabaria: con ese argumento nunca se desvia
// por config_ia.php (un --prueba sigue yendo al 5.5, como siempre).
$pide_sin_grabar = in_array("--sin-grabar", $argv, true);
if($pide_sin_grabar && !$pide_prueba_ia && $version_ia_desvio == 2)
    {
    echo "AVISO: config_ia.php pide Haiku 5.5, pero --sin-grabar solo existe en este archivo: se lee con Haiku 4.5 y no se graba nada.\n";
    $version_ia_desvio = 1;
    }
if($version_ia_desvio == 2 || $pide_prueba_ia)
    {
    $ruta_haiku55        = __DIR__."/procesa_factura_final_cli_haiku55.php";
    $funciones_apagadas  = array_map("trim", explode(",", (string)ini_get("disable_functions")));
    $passthru_disponible = function_exists("passthru") && !in_array("passthru", $funciones_apagadas, true);
    if(is_file($ruta_haiku55) && $passthru_disponible)
        {
        $php_ia     = (defined("PHP_BINARY") && PHP_BINARY != "") ? PHP_BINARY : "php";
        $comando_ia = escapeshellarg($php_ia)." ".escapeshellarg($ruta_haiku55);
        $total_argumentos_ia = count($argv);
        for($i=1; $i<$total_argumentos_ia; $i++)
            $comando_ia .= " ".escapeshellarg($argv[$i]);
        $codigo_salida_ia = 1;
        passthru($comando_ia, $codigo_salida_ia);
        exit($codigo_salida_ia);
        }
    $motivo_ia = is_file($ruta_haiku55) ? "passthru no esta disponible" : "no existe procesa_factura_final_cli_haiku55.php";
    if($pide_prueba_ia)
        {
        echo "ERROR: --prueba solo existe en procesa_factura_final_cli_haiku55.php y no se puede ejecutar (".$motivo_ia."). No se proceso nada.\n";
        exit(1);
        }
    echo "AVISO: config_ia.php pide Haiku 5.5 pero ".$motivo_ia."; se usa Haiku 4.5.\n";
    }

ini_set("display_errors", "1");
error_reporting(E_ALL);
set_time_limit(0);
ini_set("memory_limit", "512M");
ini_set("serialize_precision", "14");
ini_set("precision", "14");

include("variables_globales.php");
include("funciones_v2.php");  // compara_extracciones, limpia_json_decimales

// variables_globales.php solo define $link = NULL; abrir la conexion aqui.
$link = mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
mysqli_query($link, "SET CHARACTER SET utf8");

$codigo = isset($argv[1]) ? (int)$argv[1] : 79;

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
$variante           = "HAIKU-FORMATEADOR";
$modelo_formateador = "claude-haiku-4-5-20251001";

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
$ruta_lock_adj = "/tmp/lock_factura_".$codigo.".txt";
if(file_exists($ruta_lock_adj) && (time() - filemtime($ruta_lock_adj)) < 600)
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
// Llama a Haiku con PDF directo (un solo bloque document + bloque text con
// cache_control + prefill assistant "{").
// ----------------------------------------------------------------------------
function _haiku_pdf($api_key, $pdf_base64, $prompt, $temperature)
    {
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

    $messages = array(
        array(
            "role"    => "user",
            "content" => array($text_block, $document_block)
            ),
        array(
            "role"    => "assistant",
            "content" => "{"
            )
        );

    $body = array(
        "model"       => "claude-haiku-4-5-20251001",
        "max_tokens"  => 32000,
        "temperature" => $temperature,
        "messages"    => $messages
        );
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

    $data  = json_decode((string)$response, true);
    $usage = isset($data["usage"]) ? $data["usage"] : array();
    $texto = isset($data["content"][0]["text"]) ? (string)$data["content"][0]["text"] : "";
    return array(
        "ok"              => true,
        "http_code"       => $http_code,
        "respuesta_cruda" => (string)$response,
        "usage"           => $usage,
        "texto"           => $texto,
        "error"           => null
        );
    }

// ----------------------------------------------------------------------------
// ejecuta_haiku_doble - dos llamadas Haiku PDF directo, temperatura 0 y 0.3.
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

    // Primera llamada (temp=0).
    $t1_inicio = microtime(true);
    $r1        = _haiku_pdf($api_anthropic, $pdf_b64, $PROMPT_GRANDE, 0.0);
    $tiempo_1  = round(microtime(true) - $t1_inicio, 2);

    // Si la primera fue exitosa, parsearla y decidir si vale la pena la segunda.
    $json1_pre      = null;
    $texto1_pre     = "";
    $omitir_segunda = false;
    if($r1["ok"])
        {
        $texto1_pre = "{" . $r1["texto"];
        $texto1_pre = extraer_json($texto1_pre);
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
        $costo_1 = ($in1 / 1000000.0) * 1.00
                 + ($ou1 / 1000000.0) * 5.00
                 + ($cr1 / 1000000.0) * 0.10
                 + ($cc1 / 1000000.0) * 1.25;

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

    // Segunda llamada (temp=0.3).
    $t2_inicio = microtime(true);
    $r2        = _haiku_pdf($api_anthropic, $pdf_b64, $PROMPT_GRANDE, 0.3);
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
                $texto_base = "{" . $r1["texto"];
                $texto_base = extraer_json($texto_base);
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
            $texto_base = "{" . $r2["texto"];
            $texto_base = extraer_json($texto_base);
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
        $costo_b = ($in_b / 1000000.0) * 1.00
                 + ($ou_b / 1000000.0) * 5.00
                 + ($cr_b / 1000000.0) * 0.10
                 + ($cc_b / 1000000.0) * 1.25;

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
        $texto1 = "{" . $r1["texto"];
        $texto1 = extraer_json($texto1);
        $json1  = json_decode($texto1, true);
        if(is_array($json1))
            limpia_json_decimales($json1);
        }

    $texto2 = "{" . $r2["texto"];
    $texto2 = extraer_json($texto2);
    $json2  = json_decode($texto2, true);
    if(is_array($json2))
        limpia_json_decimales($json2);

    if(is_array($json1) && is_array($json2))
        $discrepancias = compara_extracciones($json1, $json2);
    else
        $discrepancias = array("Una de las respuestas no es JSON valido");

    $estado = empty($discrepancias) ? 3 : 4;

    // Tokens y costo (Haiku 4.5: input $1.00/M, output $5.00/M,
    // cache_read $0.10/M, cache_creation $1.25/M).
    $in1 = isset($r1["usage"]["input_tokens"])               ? (int)$r1["usage"]["input_tokens"]               : 0;
    $ou1 = isset($r1["usage"]["output_tokens"])              ? (int)$r1["usage"]["output_tokens"]              : 0;
    $cc1 = isset($r1["usage"]["cache_creation_input_tokens"])? (int)$r1["usage"]["cache_creation_input_tokens"]: 0;
    $cr1 = isset($r1["usage"]["cache_read_input_tokens"])    ? (int)$r1["usage"]["cache_read_input_tokens"]    : 0;
    $in2 = isset($r2["usage"]["input_tokens"])               ? (int)$r2["usage"]["input_tokens"]               : 0;
    $ou2 = isset($r2["usage"]["output_tokens"])              ? (int)$r2["usage"]["output_tokens"]              : 0;
    $cc2 = isset($r2["usage"]["cache_creation_input_tokens"])? (int)$r2["usage"]["cache_creation_input_tokens"]: 0;
    $cr2 = isset($r2["usage"]["cache_read_input_tokens"])    ? (int)$r2["usage"]["cache_read_input_tokens"]    : 0;

    $costo = ($in1 / 1000000.0) * 1.00
           + ($ou1 / 1000000.0) * 5.00
           + ($cr1 / 1000000.0) * 0.10
           + ($cc1 / 1000000.0) * 1.25
           + ($in2 / 1000000.0) * 1.00
           + ($ou2 / 1000000.0) * 5.00
           + ($cr2 / 1000000.0) * 0.10
           + ($cc2 / 1000000.0) * 1.25;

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
// el volcado de la hoja va como bloque text. Mismo prompt + prefill "{".
// ----------------------------------------------------------------------------
function _haiku_texto($api_key, $texto_hoja, $prompt, $temperature)
    {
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

    $messages = array(
        array(
            "role"    => "user",
            "content" => array($text_block, $hoja_block)
            ),
        array(
            "role"    => "assistant",
            "content" => "{"
            )
        );

    $body = array(
        "model"       => "claude-haiku-4-5-20251001",
        "max_tokens"  => 32000,
        "temperature" => $temperature,
        "messages"    => $messages
        );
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

    $data  = json_decode((string)$response, true);
    $usage = isset($data["usage"]) ? $data["usage"] : array();
    $texto = isset($data["content"][0]["text"]) ? (string)$data["content"][0]["text"] : "";
    return array(
        "ok"              => true,
        "http_code"       => $http_code,
        "respuesta_cruda" => (string)$response,
        "usage"           => $usage,
        "texto"           => $texto,
        "error"           => null
        );
    }

// ----------------------------------------------------------------------------
// ejecuta_haiku_doble_texto - dos llamadas Haiku con el texto de la hoja Excel
// (temp 0 y 0.3). Mismo prompt y misma comparacion que ejecuta_haiku_doble, pero
// SIN atajo de omitir-segunda y SIN fallback OCR (no hay PDF/imagen que OCRear).
// Devuelve la MISMA estructura para que el pipeline downstream NO cambie.
// ----------------------------------------------------------------------------
function ejecuta_haiku_doble_texto($texto_hoja, $api_anthropic)
    {
    global $PROMPT_GRANDE;

    $t1_inicio = microtime(true);
    $r1        = _haiku_texto($api_anthropic, $texto_hoja, $PROMPT_GRANDE, 0.0);
    $tiempo_1  = round(microtime(true) - $t1_inicio, 2);

    $t2_inicio = microtime(true);
    $r2        = _haiku_texto($api_anthropic, $texto_hoja, $PROMPT_GRANDE, 0.3);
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
            $texto_base = extraer_json("{".$r1["texto"]);
            $json_base  = json_decode($texto_base, true);
            $msg_adv    = "R2 fallo (".$r2["error"]."), usando R1 como base. Estado=REVISAR.";
            $usage_base = isset($r1["usage"]) ? $r1["usage"] : array();
            }
        else
            {
            $texto_base = extraer_json("{".$r2["texto"]);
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
        $costo_b = ($in_b / 1000000.0) * 1.00 + ($ou_b / 1000000.0) * 5.00
                 + ($cr_b / 1000000.0) * 0.10 + ($cc_b / 1000000.0) * 1.25;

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
    $texto1 = extraer_json("{".$r1["texto"]);
    $json1  = json_decode($texto1, true);
    if(is_array($json1))
        limpia_json_decimales($json1);

    $texto2 = extraer_json("{".$r2["texto"]);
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

    $costo = ($in1 / 1000000.0) * 1.00 + ($ou1 / 1000000.0) * 5.00
           + ($cr1 / 1000000.0) * 0.10 + ($cc1 / 1000000.0) * 1.25
           + ($in2 / 1000000.0) * 1.00 + ($ou2 / 1000000.0) * 5.00
           + ($cr2 / 1000000.0) * 0.10 + ($cc2 / 1000000.0) * 1.25;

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
    global $PROMPT_GRANDE;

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

    $prompt_haiku = $encabezado.$PROMPT_GRANDE;

    $payload_haiku = array(
        "model"       => "claude-haiku-4-5-20251001",
        "max_tokens"  => 24000,
        "temperature" => 0,
        "messages"    => array(
            array(
                "role"    => "user",
                "content" => $prompt_haiku
                )
            )
        );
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

    $texto_haiku = isset($data_haiku["content"][0]["text"]) ? (string)$data_haiku["content"][0]["text"] : "";
    $json_str    = extraer_json($texto_haiku);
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
    $costo_h = ($h_in / 1000000.0) * 1.00 + ($h_out / 1000000.0) * 5.00;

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

// ----------------------------------------------------------------------------
// #106: ADJUNTOS VIEJOS EN EL DISCO DEL SERVIDOR. Solo cambia de donde sale el
// archivo: contenido_adjunto_dsft() (funciones_v2.php) lo trae de la base o,
// si ya paso al disco, del disco. Ninguna regla de lectura cambia. Si el
// archivo no esta en ninguno de los dos, se dice claro y no se lee nada.
// PARA VOLVER ATRAS: quitar este bloque (antes, devolver los archivos a la
// base con php cron_mueve_adjuntos.php --devolver-todo).
// ----------------------------------------------------------------------------
if(function_exists("contenido_adjunto_dsft"))
    {
    $adjunto_106 = contenido_adjunto_dsft($codigo);
    if(intval($adjunto_106["OK"]) == 1)
        $archivo = $adjunto_106["CONTENIDO"];
    else
        {
        log_dual("ERROR: ".$adjunto_106["ERROR"]."\n");
        log_dual("\n=== FIN ===\n");
        if($fh_log) fclose($fh_log);
        echo "\nLog guardado en: ".$archivo_log."\n";
        exit(1);
        }
    $adjunto_106 = null;
    }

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

// ----------------------------------------------------------------------------
// #088: INTERRUPTOR DEL TEXTO ORDENADO (parametros_generales, CODIGO 6).
// Se lee UNA vez, aqui, con la conexion todavia abierta. Solo vale encendido
// si VALOR1 es exactamente '1'. Si la fila no existe, la consulta falla o el
// valor es otro: apagado, y todo corre como antes del #088 (no se llama a
// Ghostscript ni a ninguna funcion nueva).
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 6;
//   2. Total: restaurar este archivo y funciones_v2.php desde respaldos_088.
// (Sin mysqli_report: cambiarlo aqui cambiaria como fallan los INSERT de
// abajo. La consulta va en un try para que nunca detenga el proceso.)
// ----------------------------------------------------------------------------
$texto_ordenado_encendido = false;
try
    {
    $resultado_interruptor = @mysqli_query($link, "SELECT VALOR1 AS VALOR1 FROM parametros_generales WHERE CODIGO = 6");
    if($resultado_interruptor && mysqli_num_rows($resultado_interruptor) == 1)
        {
        $fila_interruptor = mysqli_fetch_assoc($resultado_interruptor);
        if((string)$fila_interruptor["VALOR1"] === "1")
            $texto_ordenado_encendido = true;
        }
    }
catch(Exception $error_interruptor)
    {
    $texto_ordenado_encendido = false;
    }
catch(Throwable $error_interruptor)
    {
    $texto_ordenado_encendido = false;
    }

// ----------------------------------------------------------------------------
// #090: INTERRUPTORES DE LA ESCALERA CON HAIKU 5.5 (parametros_generales,
// CODIGO 7) Y DEL CONTROL DE PRECIO x TALLOS (CODIGO 8).
// Se leen UNA vez, aqui, junto con el CODIGO 6 y con la conexion todavia
// abierta. Cada uno solo vale encendido si tiene UNA fila y su VALOR1 es
// exactamente '1'. Sin fila, con otro valor o si la consulta falla: apagado, y
// todo corre como antes del #090 (mismos pedidos a la API, mismo JSON
// definitivo, mismos INSERT y UPDATE).
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 7;   (escalera 5.5)
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 8;   (control precio x tallos)
//   2. Total: restaurar este archivo y funciones_v2.php desde respaldos_090.
// ----------------------------------------------------------------------------
$escalera_55_encendida           = false;
$control_precio_tallos_encendido = false;
try
    {
    $resultado_interruptores_090 = @mysqli_query($link, "SELECT CODIGO AS CODIGO, VALOR1 AS VALOR1 FROM parametros_generales WHERE CODIGO IN (7, 8)");
    if($resultado_interruptores_090)
        {
        $filas_interruptor_7 = 0;
        $filas_interruptor_8 = 0;
        $valor_interruptor_7 = "";
        $valor_interruptor_8 = "";
        $total_interruptores_090 = mysqli_num_rows($resultado_interruptores_090);
        for($numero_interruptor=1; $numero_interruptor<=$total_interruptores_090; $numero_interruptor++)
            {
            $fila_interruptor_090 = mysqli_fetch_assoc($resultado_interruptores_090);
            if((int)$fila_interruptor_090["CODIGO"] == 7)
                {
                $filas_interruptor_7++;
                $valor_interruptor_7 = (string)$fila_interruptor_090["VALOR1"];
                }
            if((int)$fila_interruptor_090["CODIGO"] == 8)
                {
                $filas_interruptor_8++;
                $valor_interruptor_8 = (string)$fila_interruptor_090["VALOR1"];
                }
            }
        if($filas_interruptor_7 == 1 && $valor_interruptor_7 === "1")
            $escalera_55_encendida = true;
        if($filas_interruptor_8 == 1 && $valor_interruptor_8 === "1")
            $control_precio_tallos_encendido = true;
        }
    }
catch(Exception $error_interruptores_090)
    {
    $escalera_55_encendida           = false;
    $control_precio_tallos_encendido = false;
    }
catch(Throwable $error_interruptores_090)
    {
    $escalera_55_encendida           = false;
    $control_precio_tallos_encendido = false;
    }

// ----------------------------------------------------------------------------
// #090 c1: INTERRUPTOR DE LA SEGUNDA LECTURA CON HAIKU 5.5 Y DE LAS ALERTAS DE
// CAJAS CON RANGO (parametros_generales, CODIGO 9). Se lee UNA vez, aqui, junto
// con los demas y con la conexion todavia abierta. Solo vale encendido si tiene
// UNA fila y su VALOR1 es exactamente '1', y solo actua si el interruptor 8
// (control de precio x tallos) tambien esta encendido. Sin fila, con otro
// valor, si la consulta falla o con el 8 apagado: todo corre como lo dejo el
// #090.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 9;
//   2. Total: restaurar este archivo y funciones_v2.php desde
//      respaldos_090/antes_del_090c1.
// ----------------------------------------------------------------------------
$segunda_lectura_encendida = false;
try
    {
    $resultado_interruptor_9 = @mysqli_query($link, "SELECT VALOR1 AS VALOR1 FROM parametros_generales WHERE CODIGO = 9");
    if($resultado_interruptor_9 && mysqli_num_rows($resultado_interruptor_9) == 1)
        {
        $fila_interruptor_9 = mysqli_fetch_assoc($resultado_interruptor_9);
        if((string)$fila_interruptor_9["VALOR1"] === "1")
            $segunda_lectura_encendida = true;
        }
    }
catch(Exception $error_interruptor_9)
    {
    $segunda_lectura_encendida = false;
    }
catch(Throwable $error_interruptor_9)
    {
    $segunda_lectura_encendida = false;
    }
if(!$control_precio_tallos_encendido)
    $segunda_lectura_encendida = false;

// ----------------------------------------------------------------------------
// #092: INTERRUPTOR DE LA LECTURA VERIFICADA CON HAIKU 5.5 PARA LAS FACTURAS SIN
// REJILLA (parametros_generales, CODIGO 10). Se lee UNA vez, aqui, junto con
// los demas y con la conexion todavia abierta. Solo vale encendido si tiene UNA
// fila y su VALOR1 es exactamente '1'. Sin fila, con otro valor o si la
// consulta falla: apagado, y todo corre como antes del #092.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 10;
//   2. Total: restaurar este archivo y funciones_v2.php desde respaldos_092.
// ----------------------------------------------------------------------------
$lectura_55_encendida = false;
try
    {
    $resultado_interruptor_10 = @mysqli_query($link, "SELECT VALOR1 AS VALOR1 FROM parametros_generales WHERE CODIGO = 10");
    if($resultado_interruptor_10 && mysqli_num_rows($resultado_interruptor_10) == 1)
        {
        $fila_interruptor_10 = mysqli_fetch_assoc($resultado_interruptor_10);
        if((string)$fila_interruptor_10["VALOR1"] === "1")
            $lectura_55_encendida = true;
        }
    }
catch(Exception $error_interruptor_10)
    {
    $lectura_55_encendida = false;
    }
catch(Throwable $error_interruptor_10)
    {
    $lectura_55_encendida = false;
    }

// ----------------------------------------------------------------------------
// #094: INTERRUPTOR DE LAS REGLAS PARA FACTURAS SIN REJILLA (parametros_generales,
// CODIGO 11): renglon de resumen repetido, renglones que valen por varias cajas
// y medida de la gypsophila. Se lee UNA vez, aqui, junto con los demas y con la
// conexion todavia abierta. Solo vale encendido si tiene UNA fila y su VALOR1
// es exactamente '1'. Sin fila, con otro valor o si la consulta falla: apagado,
// y todo corre como antes del #094.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 11;
//   2. Total: restaurar este archivo y funciones_v2.php desde respaldos_094.
// ----------------------------------------------------------------------------
$reglas_sin_rejilla_encendidas = false;
try
    {
    $resultado_interruptor_11 = @mysqli_query($link, "SELECT VALOR1 AS VALOR1 FROM parametros_generales WHERE CODIGO = 11");
    if($resultado_interruptor_11 && mysqli_num_rows($resultado_interruptor_11) == 1)
        {
        $fila_interruptor_11 = mysqli_fetch_assoc($resultado_interruptor_11);
        if((string)$fila_interruptor_11["VALOR1"] === "1")
            $reglas_sin_rejilla_encendidas = true;
        }
    }
catch(Exception $error_interruptor_11)
    {
    $reglas_sin_rejilla_encendidas = false;
    }
catch(Throwable $error_interruptor_11)
    {
    $reglas_sin_rejilla_encendidas = false;
    }

// Cerrar la conexion MySQL antes de las llamadas API (60-90 segundos sin tocar
// la BD = wait_timeout/interactive_timeout del servidor MySQL, conexion "gone away").
// Las funciones de INSERT abriran una conexion nueva cuando la necesiten.
mysqli_close($link);
log_dual("Conexion MySQL cerrada (inicio llamadas API).\n");

// ============================================================================
// #088: LECTURA CON EL TEXTO ORDENADO DEL PDF. Bloque agregado DELANTE del
// metodo de siempre, que sigue abajo sin tocar una linea.
// Solo con el interruptor encendido (parametros_generales 6) y un PDF:
//   1. prepara_texto_ordenado_dsft: Ghostscript + los cuatro controles.
//   2. Si se puede usar: UNA llamada a Haiku con el prompt, el PDF y el texto
//      ordenado (ejecuta_haiku_texto_ordenado).
//   3. verifica_lectura_texto_ordenado_dsft: lo que devolvio Haiku contra los
//      renglones del PDF; si coincide, CAJAS se arma con el numero de caja del
//      PDF y ese es el JSON definitivo (sin segunda lectura ni respaldo OCR).
// Si algo no pasa (un control, la llamada, la verificacion): corre el metodo
// de siempre completo, sin ninguna diferencia.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 6;
//   2. Total: restaurar este archivo y funciones_v2.php desde respaldos_088.
// ============================================================================

// Una sola llamada a Haiku: el prompt (con cache_control, como siempre), el
// PDF y un tercer bloque con el texto ordenado. Mismo modelo, temperatura 0,
// max_tokens, prefill "{" y timeout que _haiku_pdf. La respuesta se trata
// igual que siempre: "{" + texto, extraer_json, json_decode y
// limpia_json_decimales. Devuelve ok, error, http_code, respuesta_cruda,
// usage, texto_json, json (el arreglo, o null si no es JSON), tiempo y costo.
function ejecuta_haiku_texto_ordenado($pdf_binario, $bloque_texto, $api_anthropic)
    {
    global $PROMPT_GRANDE;

    $text_block = array(
        "type"          => "text",
        "text"          => $PROMPT_GRANDE,
        "cache_control" => array("type" => "ephemeral")
        );

    $document_block = array(
        "type"   => "document",
        "source" => array(
            "type"       => "base64",
            "media_type" => "application/pdf",
            "data"       => base64_encode((string)$pdf_binario)
            )
        );

    $texto_block = array(
        "type" => "text",
        "text" => (string)$bloque_texto
        );

    $messages = array(
        array(
            "role"    => "user",
            "content" => array($text_block, $document_block, $texto_block)
            ),
        array(
            "role"    => "assistant",
            "content" => "{"
            )
        );

    $body = array(
        "model"       => "claude-haiku-4-5-20251001",
        "max_tokens"  => 32000,
        "temperature" => 0.0,
        "messages"    => $messages
        );
    $body_json = json_encode($body);
    if($body_json === false)
        return array("ok" => false, "error" => "no se pudo armar el pedido (json_encode)", "http_code" => 0, "respuesta_cruda" => "", "usage" => array(),
            "texto_json" => "", "json" => null, "tiempo" => 0.0, "costo" => 0.0);

    $inicio = microtime(true);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://api.anthropic.com/v1/messages");
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 180);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        "x-api-key: ".$api_anthropic,
        "anthropic-version: 2023-06-01",
        "content-type: application/json"
        ));
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body_json);

    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err  = curl_error($ch);
    curl_close($ch);
    $tiempo = round(microtime(true) - $inicio, 2);

    $respuesta = array(
        "ok"              => false,
        "error"           => null,
        "http_code"       => $http_code,
        "respuesta_cruda" => "",
        "usage"           => array(),
        "texto_json"      => "",
        "json"            => null,
        "tiempo"          => $tiempo,
        "costo"           => 0.0
        );
    if($curl_err != "")
        {
        $respuesta["error"] = $curl_err;
        return $respuesta;
        }
    $respuesta["respuesta_cruda"] = (string)$response;
    if($http_code != 200)
        {
        $respuesta["error"] = "HTTP ".$http_code;
        return $respuesta;
        }

    $data  = json_decode((string)$response, true);
    $usage = (is_array($data) && isset($data["usage"]) && is_array($data["usage"])) ? $data["usage"] : array();
    $texto = (is_array($data) && isset($data["content"][0]["text"])) ? (string)$data["content"][0]["text"] : "";

    // Costo con los precios de siempre (Haiku 4.5: input $1.00/M, output
    // $5.00/M, cache_read $0.10/M, cache_creation $1.25/M).
    $in = isset($usage["input_tokens"])                ? (int)$usage["input_tokens"]                : 0;
    $ou = isset($usage["output_tokens"])               ? (int)$usage["output_tokens"]               : 0;
    $cc = isset($usage["cache_creation_input_tokens"]) ? (int)$usage["cache_creation_input_tokens"] : 0;
    $cr = isset($usage["cache_read_input_tokens"])     ? (int)$usage["cache_read_input_tokens"]     : 0;

    $respuesta["ok"]    = true;
    $respuesta["usage"] = $usage;
    $respuesta["costo"] = ($in / 1000000.0) * 1.00
                        + ($ou / 1000000.0) * 5.00
                        + ($cr / 1000000.0) * 0.10
                        + ($cc / 1000000.0) * 1.25;

    // Mismo tratamiento de la respuesta que ejecuta_haiku_doble.
    $texto_json = "{" . $texto;
    $texto_json = extraer_json($texto_json);
    $json       = json_decode($texto_json, true);
    if(is_array($json))
        limpia_json_decimales($json);
    $respuesta["texto_json"] = $texto_json;
    $respuesta["json"]       = is_array($json) ? $json : null;
    return $respuesta;
    }

// ============================================================================
// #090 (PARTE A): ESCALERA CON HAIKU 5.5. Solo para las facturas que usan el
// texto ordenado (interruptor 6 encendido y prepara_texto_ordenado_dsft dijo
// USAR) y solo con el interruptor 7 encendido. El orden pasa a ser:
//   1. Intento 1 con Haiku 5.5 (ejecuta_haiku55_texto_ordenado). Si pasa
//      verifica_lectura_texto_ordenado_dsft, se usa.
//   2. Si no pasa o la llamada falla: intento 2 con Haiku 5.5, identico.
//   3. Si no pasa: la llamada de siempre con Haiku 4.5
//      (ejecuta_haiku_texto_ordenado, sin cambios).
//   4. Si no pasa: el metodo anterior al #088, sin cambios.
// Con el interruptor 7 apagado se empieza en el paso 3, como antes del #090.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 7;   (escalera 5.5)
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 8;   (control precio x tallos)
//   2. Total: restaurar este archivo y funciones_v2.php desde respaldos_090.
// ============================================================================

// Una llamada a Haiku 5.5, la misma que se probo en prueba_ia_modelos.php
// (modelo "haiku55pt", lee_con_anthropic_dsft): max_tokens 64000, effort high,
// thinking disabled, SIN temperature y SIN mensaje de assistant con "{" (el
// 5.5 devuelve error con los dos). Un solo mensaje de user con cuatro bloques,
// en este orden: el prompt, el PDF, el texto ordenado y la instruccion de
// responder solo con el JSON. El prompt es $PROMPT_GRANDE: el del archivo del
// 5.5 (procesa_factura_final_cli_haiku55.php) es identico, byte por byte.
// Tiempo maximo: 120 segundos. La respuesta junta todos los bloques de tipo
// "text" y se trata como siempre (extraer_json, json_decode,
// limpia_json_decimales). Devuelve lo mismo que ejecuta_haiku_texto_ordenado
// (ok, error, http_code, respuesta_cruda, usage, texto_json, json, tiempo y
// costo) mas stop_reason. ok = false: la llamada fallo (conexion cortada,
// tiempo agotado o HTTP distinto de 200).
// Costo de Haiku 5.5: entrada $0.10/M, salida $0.50/M, lectura de cache
// $0.01/M (escritura de cache $0.125/M: no se usa, el pedido no lleva
// cache_control); si los tokens de entrada pasan de 100,000, todo por 5.
function ejecuta_haiku55_texto_ordenado($pdf_binario, $bloque_texto, $api_anthropic)
    {
    global $PROMPT_GRANDE;

    $contenido = array(
        array(
            "type" => "text",
            "text" => $PROMPT_GRANDE
            ),
        array(
            "type"   => "document",
            "source" => array(
                "type"       => "base64",
                "media_type" => "application/pdf",
                "data"       => base64_encode((string)$pdf_binario)
                )
            ),
        array(
            "type" => "text",
            "text" => (string)$bloque_texto
            ),
        array(
            "type" => "text",
            "text" => "Responde únicamente con el objeto JSON de la estructura indicada: empieza con { y termina con }, sin texto antes ni después y sin markdown."
            )
        );

    $body = array(
        "model"         => "claude-haiku-5-5",
        "max_tokens"    => 64000,
        "output_config" => array("effort" => "high"),
        "thinking"      => array("type" => "disabled"),
        "messages"      => array(
            array(
                "role"    => "user",
                "content" => $contenido
                )
            )
        );

    $respuesta = array(
        "ok"              => false,
        "error"           => null,
        "http_code"       => 0,
        "respuesta_cruda" => "",
        "usage"           => array(),
        "texto_json"      => "",
        "json"            => null,
        "tiempo"          => 0.0,
        "costo"           => 0.0,
        "stop_reason"     => ""
        );
    $body_json = json_encode($body);
    if($body_json === false)
        {
        $respuesta["error"] = "no se pudo armar el pedido (json_encode)";
        return $respuesta;
        }

    $inicio = microtime(true);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://api.anthropic.com/v1/messages");
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 120);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        "x-api-key: ".$api_anthropic,
        "anthropic-version: 2023-06-01",
        "content-type: application/json"
        ));
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body_json);

    $response  = curl_exec($ch);
    $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err  = curl_error($ch);
    curl_close($ch);
    $respuesta["tiempo"]    = round(microtime(true) - $inicio, 2);
    $respuesta["http_code"] = $http_code;

    if($curl_err != "" || $response === false)
        {
        $respuesta["error"] = ($curl_err != "") ? $curl_err : "sin respuesta";
        return $respuesta;
        }
    $respuesta["respuesta_cruda"] = (string)$response;
    if($http_code != 200)
        {
        $respuesta["error"] = "HTTP ".$http_code;
        return $respuesta;
        }

    $data  = json_decode((string)$response, true);
    $usage = (is_array($data) && isset($data["usage"]) && is_array($data["usage"])) ? $data["usage"] : array();

    // El texto: todos los bloques de tipo "text", en orden (el primero puede
    // no ser de texto).
    $texto         = "";
    $bloques       = (is_array($data) && isset($data["content"]) && is_array($data["content"])) ? array_values($data["content"]) : array();
    $total_bloques = count($bloques);
    for($i=1; $i<=$total_bloques; $i++)
        {
        if(is_array($bloques[$i-1]) && isset($bloques[$i-1]["type"]) && $bloques[$i-1]["type"] == "text" && isset($bloques[$i-1]["text"]))
            $texto .= (string)$bloques[$i-1]["text"];
        }

    $in = isset($usage["input_tokens"])                ? (int)$usage["input_tokens"]                : 0;
    $ou = isset($usage["output_tokens"])               ? (int)$usage["output_tokens"]               : 0;
    $cc = isset($usage["cache_creation_input_tokens"]) ? (int)$usage["cache_creation_input_tokens"] : 0;
    $cr = isset($usage["cache_read_input_tokens"])     ? (int)$usage["cache_read_input_tokens"]     : 0;
    $factor_costo = (($in + $cc + $cr) > 100000) ? 5.0 : 1.0;

    $respuesta["ok"]          = true;
    $respuesta["usage"]       = $usage;
    $respuesta["stop_reason"] = (is_array($data) && isset($data["stop_reason"])) ? (string)$data["stop_reason"] : "";
    $respuesta["costo"]       = (($in / 1000000.0) * 0.10
                              + ($ou / 1000000.0) * 0.50
                              + ($cr / 1000000.0) * 0.01
                              + ($cc / 1000000.0) * 0.125) * $factor_costo;

    $texto_json = extraer_json($texto);
    $json       = json_decode($texto_json, true);
    if(is_array($json))
        limpia_json_decimales($json);
    $respuesta["texto_json"] = $texto_json;
    $respuesta["json"]       = is_array($json) ? $json : null;
    return $respuesta;
    }

// ============================================================================
// #090 c1 (PARTE 1): SEGUNDA LECTURA CON HAIKU 5.5 PARA LAS LINEAS QUE NO
// CUADRAN. Solo con los interruptores 8 y 9 encendidos, cuando el JSON
// definitivo NO salio de una lectura con el texto ordenado (esas ya estan
// verificadas contra el PDF) y el control de precio x tallos encontro al menos
// una linea que no cuadra.
// Una llamada con la misma forma que ejecuta_haiku55_texto_ordenado: modelo
// claude-haiku-5-5, max_tokens 64000, effort high, thinking disabled, SIN
// temperature y SIN mensaje de assistant, 120 segundos. Un solo mensaje de
// user con, en este orden:
//   - el prompt ($PROMPT_GRANDE);
//   - el documento: el PDF, o la hoja volcada a texto si el adjunto es un
//     Excel (la API no acepta un Excel como documento; es el mismo bloque que
//     arma _haiku_texto);
//   - el bloque con el texto del PDF, solo si $bloque_texto no viene vacio (un
//     PDF escaneado no trae texto: va solo con el prompt y el documento);
//   - la instruccion de responder solo con el JSON.
// Devuelve lo mismo que ejecuta_haiku55_texto_ordenado. Los precios son los
// del 5.5 (entrada $0.10/M, salida $0.50/M, lectura de cache $0.01/M,
// escritura de cache $0.125/M; mas de 100,000 tokens de entrada: todo por 5).
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 9;
//   2. Total: restaurar este archivo y funciones_v2.php desde
//      respaldos_090/antes_del_090c1.
// ============================================================================
function ejecuta_haiku55_segunda_lectura($pdf_binario, $texto_hoja, $bloque_texto, $api_anthropic)
    {
    global $PROMPT_GRANDE;

    $respuesta = array(
        "ok"              => false,
        "error"           => null,
        "http_code"       => 0,
        "respuesta_cruda" => "",
        "usage"           => array(),
        "texto_json"      => "",
        "json"            => null,
        "tiempo"          => 0.0,
        "costo"           => 0.0,
        "stop_reason"     => ""
        );

    $contenido   = array();
    $contenido[] = array(
        "type" => "text",
        "text" => $PROMPT_GRANDE
        );
    if($pdf_binario !== null && (string)$pdf_binario != "")
        {
        $contenido[] = array(
            "type"   => "document",
            "source" => array(
                "type"       => "base64",
                "media_type" => "application/pdf",
                "data"       => base64_encode((string)$pdf_binario)
                )
            );
        }
    else if(trim((string)$texto_hoja) != "")
        {
        $contenido[] = array(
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
                    . "F12=170, esos 170 tallos son de 60cm):\n\n".(string)$texto_hoja
            );
        }
    else
        {
        $respuesta["error"] = "no hay documento para mandar";
        return $respuesta;
        }
    if(trim((string)$bloque_texto) != "")
        {
        $contenido[] = array(
            "type" => "text",
            "text" => (string)$bloque_texto
            );
        }
    $contenido[] = array(
        "type" => "text",
        "text" => "Responde únicamente con el objeto JSON de la estructura indicada: empieza con { y termina con }, sin texto antes ni después y sin markdown."
        );

    $body = array(
        "model"         => "claude-haiku-5-5",
        "max_tokens"    => 64000,
        "output_config" => array("effort" => "high"),
        "thinking"      => array("type" => "disabled"),
        "messages"      => array(
            array(
                "role"    => "user",
                "content" => $contenido
                )
            )
        ); 
    $body_json = json_encode($body);
    if($body_json === false)
        {
        $respuesta["error"] = "no se pudo armar el pedido (json_encode)";
        return $respuesta;
        }

    $inicio = microtime(true);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://api.anthropic.com/v1/messages");
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 120);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        "x-api-key: ".$api_anthropic,
        "anthropic-version: 2023-06-01",
        "content-type: application/json"
        ));
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body_json);

    $response  = curl_exec($ch);
    $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err  = curl_error($ch);
    curl_close($ch);
    $respuesta["tiempo"]    = round(microtime(true) - $inicio, 2);
    $respuesta["http_code"] = $http_code;

    if($curl_err != "" || $response === false)
        {
        $respuesta["error"] = ($curl_err != "") ? $curl_err : "sin respuesta";
        return $respuesta;
        } 
    $respuesta["respuesta_cruda"] = (string)$response;
    if($http_code != 200)  
        {
        $respuesta["error"] = "HTTP ".$http_code;
        return $respuesta;
        }

    $data  = json_decode((string)$response, true);
    $usage = (is_array($data) && isset($data["usage"]) && is_array($data["usage"])) ? $data["usage"] : array();

    // El texto: todos los bloques de tipo "text", en orden.
    $texto         = "";
    $bloques       = (is_array($data) && isset($data["content"]) && is_array($data["content"])) ? array_values($data["content"]) : array();
    $total_bloques = count($bloques);
    for($i=1; $i<=$total_bloques; $i++)
        {
        if(is_array($bloques[$i-1]) && isset($bloques[$i-1]["type"]) && $bloques[$i-1]["type"] == "text" && isset($bloques[$i-1]["text"]))
            $texto .= (string)$bloques[$i-1]["text"];
        }

    $in = isset($usage["input_tokens"])                ? (int)$usage["input_tokens"]                : 0;
    $ou = isset($usage["output_tokens"])               ? (int)$usage["output_tokens"]               : 0;
    $cc = isset($usage["cache_creation_input_tokens"]) ? (int)$usage["cache_creation_input_tokens"] : 0;
    $cr = isset($usage["cache_read_input_tokens"])     ? (int)$usage["cache_read_input_tokens"]     : 0;
    $factor_costo = (($in + $cc + $cr) > 100000) ? 5.0 : 1.0;

    $respuesta["ok"]          = true;
    $respuesta["usage"]       = $usage;
    $respuesta["stop_reason"] = (is_array($data) && isset($data["stop_reason"])) ? (string)$data["stop_reason"] : "";
    $respuesta["costo"]       = (($in / 1000000.0) * 0.10
                              + ($ou / 1000000.0) * 0.50
                              + ($cr / 1000000.0) * 0.01
                              + ($cc / 1000000.0) * 0.125) * $factor_costo;

    $texto_json = extraer_json($texto);
    $json       = json_decode($texto_json, true);
    if(is_array($json))
        limpia_json_decimales($json);
    $respuesta["texto_json"] = $texto_json;
    $respuesta["json"]       = is_array($json) ? $json : null;
    return $respuesta;
    }

$escalera_55_aceptada          = false;    // true = la lectura aceptada es la de Haiku 5.5
$escalera_55_intentos          = 0;        // intentos hechos con el 5.5 (0, 1 o 2)
$escalera_55_motivos           = array();  // el motivo de cada intento rechazado
$escalera_55_costo_descartado  = 0.0;      // costo de los intentos del 5.5 que se descartaron
$escalera_55_tiempo_descartado = 0.0;      // tiempo de los intentos del 5.5 que se descartaron
$texto_ordenado_usado  = false;  // true = el JSON definitivo sale de esta lectura
$texto_ordenado_motivo = "";     // por que no se uso
$texto_ordenado_costo  = 0.0;    // costo de la llamada nueva cuando se descarta
$texto_ordenado_tiempo = 0.0;    // tiempo de la llamada nueva cuando se descarta
$texto_ordenado_repetidas = 0;   // #088 c1: lineas repetidas de Haiku que la verificacion descarto
if($texto_ordenado_encendido && $es_pdf)
    {
    $error_previo_ordenado = error_get_last();
    log_dual("--- TEXTO ORDENADO DEL PDF (#088) ---\n");
    $preparado_ordenado = prepara_texto_ordenado_dsft($archivo);
    log_dual("USAR:   ".($preparado_ordenado["USAR"] ? "si" : "no")."\n");
    log_dual("MOTIVO: ".($preparado_ordenado["MOTIVO"] != "" ? $preparado_ordenado["MOTIVO"] : "-")."\n");
    log_dual("NOTAS:  ".(count($preparado_ordenado["NOTAS"]) > 0 ? implode("; ", $preparado_ordenado["NOTAS"]) : "-")."\n");
    if($preparado_ordenado["TEXTO"] != "")
        file_put_contents("/tmp/final_".$codigo."_".$fecha_corrida."_texto_ordenado.txt", $preparado_ordenado["TEXTO"]);
    if($preparado_ordenado["USAR"])
        {
        // #090 (PARTE A): pasos 1 y 2 de la escalera (hasta dos intentos
        // identicos con Haiku 5.5). El que pasa la verificacion deja listo
        // $resultado_haiku con la misma forma de siempre.
        if($escalera_55_encendida)
            {
            for($intento_55=1; $intento_55<=2 && !$texto_ordenado_usado; $intento_55++)
                {
                $escalera_55_intentos = $intento_55;
                $lectura_55 = ejecuta_haiku55_texto_ordenado($archivo, bloque_texto_pdf_dsft($preparado_ordenado["TEXTO"]), $ANTHROPIC_API_KEY);
                if($lectura_55["respuesta_cruda"] != "")
                    file_put_contents("/tmp/final_".$codigo."_".$fecha_corrida."_haiku55_texto_ordenado_".$intento_55.".json", $lectura_55["respuesta_cruda"]);
                $motivo_55       = "";
                $verificacion_55 = null;
                if(!$lectura_55["ok"])
                    $motivo_55 = "la llamada falló: ".(string)$lectura_55["error"];
                else if($lectura_55["stop_reason"] == "refusal")
                    $motivo_55 = "la IA se negó a responder (refusal)";
                else if(!is_array($lectura_55["json"]))
                    $motivo_55 = "la respuesta no es JSON válido";
                else
                    {
                    $verificacion_55 = verifica_lectura_texto_ordenado_dsft($lectura_55["json"], $preparado_ordenado["RENGLONES"]);
                    if(!$verificacion_55["PASA"])
                        $motivo_55 = "verificación: ".$verificacion_55["MOTIVO"];
                    }
                if($motivo_55 == "")
                    {
                    $texto_ordenado_usado = true;
                    $escalera_55_aceptada = true;
                    log_dual("ESCALERA paso ".$intento_55." (claude-haiku-5-5, intento ".$intento_55." de 2): PASÓ. Tiempo ".$lectura_55["tiempo"]." s, costo ~$".number_format((float)$lectura_55["costo"], 6)." USD\n");
                    // Las lineas repetidas que la verificacion descarto (#088 c1).
                    $texto_ordenado_repetidas = (isset($verificacion_55["REPETIDAS"]) && is_array($verificacion_55["REPETIDAS"])) ? count($verificacion_55["REPETIDAS"]) : 0;
                    for($numero_repetida=1; $numero_repetida<=$texto_ordenado_repetidas; $numero_repetida++)
                        log_dual($verificacion_55["REPETIDAS"][$numero_repetida-1]."\n");
                    // La MISMA forma que arma el #088 con la lectura del 4.5.
                    $resultado_haiku = array(
                        "ok"                      => true,
                        "json_1"                  => $verificacion_55["JSON"],
                        "json_2"                  => null,
                        "texto_1"                 => $lectura_55["texto_json"],
                        "texto_2"                 => null,
                        "estado"                  => 4,
                        "discrepancias"           => array("Lectura con el texto ordenado del PDF (#088) hecha con Haiku 5.5 (#090): una sola llamada, verificada renglon por renglon contra el PDF."),
                        "tiempo"                  => $lectura_55["tiempo"],
                        "tiempo_1"                => $lectura_55["tiempo"],
                        "tiempo_2"                => 0,
                        "tokens_input"            => isset($lectura_55["usage"]["input_tokens"])                ? (int)$lectura_55["usage"]["input_tokens"]                : 0,
                        "tokens_output"           => isset($lectura_55["usage"]["output_tokens"])               ? (int)$lectura_55["usage"]["output_tokens"]               : 0,
                        "tokens_cache_read"       => isset($lectura_55["usage"]["cache_read_input_tokens"])     ? (int)$lectura_55["usage"]["cache_read_input_tokens"]     : 0,
                        "tokens_cache_creat"      => isset($lectura_55["usage"]["cache_creation_input_tokens"]) ? (int)$lectura_55["usage"]["cache_creation_input_tokens"] : 0,
                        "costo"                   => (float)$lectura_55["costo"],
                        "r1_usage"                => $lectura_55["usage"],
                        "r2_usage"                => array(),
                        "respuesta1_cruda"        => $lectura_55["respuesta_cruda"],
                        "respuesta2_cruda"        => null,
                        "omitida_segunda_llamada" => true
                        );
                    }
                else
                    {
                    // Se descarta, pero su costo y su tiempo entran en los totales.
                    $escalera_55_motivos[]          = "intento ".$intento_55.": ".$motivo_55;
                    $escalera_55_costo_descartado  += (float)$lectura_55["costo"];
                    $escalera_55_tiempo_descartado += (float)$lectura_55["tiempo"];
                    log_dual("ESCALERA paso ".$intento_55." (claude-haiku-5-5, intento ".$intento_55." de 2): NO PASÓ (".$motivo_55."). Tiempo ".$lectura_55["tiempo"]." s, costo ~$".number_format((float)$lectura_55["costo"], 6)." USD\n");
                    }
                }
            }
        // #090: la llamada de siempre con Haiku 4.5 (paso 3) va entre estas
        // llaves solo para saltarla cuando el 5.5 ya dejo listo
        // $resultado_haiku. Sus lineas no se tocaron (por eso no estan corridas
        // a la derecha). Con el interruptor 7 apagado se entra siempre.
        if(!$texto_ordenado_usado)
        {
        log_dual("Llamando Haiku (1 llamada: PDF + texto ordenado)...\n");
        $lectura_ordenada = ejecuta_haiku_texto_ordenado($archivo, bloque_texto_pdf_dsft($preparado_ordenado["TEXTO"]), $ANTHROPIC_API_KEY);
        if($lectura_ordenada["respuesta_cruda"] != "")
            file_put_contents("/tmp/final_".$codigo."_".$fecha_corrida."_haiku_texto_ordenado.json", $lectura_ordenada["respuesta_cruda"]);
        log_dual("  Tiempo:        ".$lectura_ordenada["tiempo"]." s\n");
        log_dual("  Tokens in/out: ".number_format(isset($lectura_ordenada["usage"]["input_tokens"]) ? (int)$lectura_ordenada["usage"]["input_tokens"] : 0)
            ." / ".number_format(isset($lectura_ordenada["usage"]["output_tokens"]) ? (int)$lectura_ordenada["usage"]["output_tokens"] : 0)."\n");
        log_dual("  Costo:         ~$".number_format((float)$lectura_ordenada["costo"], 6)." USD\n");
        if(!$lectura_ordenada["ok"])
            $texto_ordenado_motivo = "la llamada falló: ".(string)$lectura_ordenada["error"];
        else if(!is_array($lectura_ordenada["json"]))
            $texto_ordenado_motivo = "la respuesta no es JSON válido";
        else
            {
            $verificacion_ordenada = verifica_lectura_texto_ordenado_dsft($lectura_ordenada["json"], $preparado_ordenado["RENGLONES"]);
            if($verificacion_ordenada["PASA"])
                {
                $texto_ordenado_usado = true;
                // #088 c1: las lineas que Haiku repitio y la verificacion
                // descarto, una por renglon del log.
                $texto_ordenado_repetidas = (isset($verificacion_ordenada["REPETIDAS"]) && is_array($verificacion_ordenada["REPETIDAS"])) ? count($verificacion_ordenada["REPETIDAS"]) : 0;
                for($numero_repetida=1; $numero_repetida<=$texto_ordenado_repetidas; $numero_repetida++)
                    log_dual($verificacion_ordenada["REPETIDAS"][$numero_repetida-1]."\n");
                // La MISMA forma que devuelve ejecuta_haiku_doble, para que el
                // resto del archivo siga sin cambios. Estado 4 (REVISAR), como
                // llegan hoy las facturas con rejilla: es una sola lectura.
                $resultado_haiku = array(
                    "ok"                      => true,
                    "json_1"                  => $verificacion_ordenada["JSON"],
                    "json_2"                  => null,
                    "texto_1"                 => $lectura_ordenada["texto_json"],
                    "texto_2"                 => null,
                    "estado"                  => 4,
                    "discrepancias"           => array("Lectura con el texto ordenado del PDF (#088): una sola llamada, verificada renglon por renglon contra el PDF."),
                    "tiempo"                  => $lectura_ordenada["tiempo"],
                    "tiempo_1"                => $lectura_ordenada["tiempo"],
                    "tiempo_2"                => 0,
                    "tokens_input"            => isset($lectura_ordenada["usage"]["input_tokens"])                ? (int)$lectura_ordenada["usage"]["input_tokens"]                : 0,
                    "tokens_output"           => isset($lectura_ordenada["usage"]["output_tokens"])               ? (int)$lectura_ordenada["usage"]["output_tokens"]               : 0,
                    "tokens_cache_read"       => isset($lectura_ordenada["usage"]["cache_read_input_tokens"])     ? (int)$lectura_ordenada["usage"]["cache_read_input_tokens"]     : 0,
                    "tokens_cache_creat"      => isset($lectura_ordenada["usage"]["cache_creation_input_tokens"]) ? (int)$lectura_ordenada["usage"]["cache_creation_input_tokens"] : 0,
                    "costo"                   => (float)$lectura_ordenada["costo"],
                    "r1_usage"                => $lectura_ordenada["usage"],
                    "r2_usage"                => array(),
                    "respuesta1_cruda"        => $lectura_ordenada["respuesta_cruda"],
                    "respuesta2_cruda"        => null,
                    "omitida_segunda_llamada" => true
                    );
                }
            else
                $texto_ordenado_motivo = "verificación: ".$verificacion_ordenada["MOTIVO"];
            }
        if(!$texto_ordenado_usado)
            {
            // Se descarta, pero su costo y su tiempo entran en los totales.
            $texto_ordenado_costo  = (float)$lectura_ordenada["costo"];
            $texto_ordenado_tiempo = (float)$lectura_ordenada["tiempo"];
            }
        // #090: una linea por paso en el log, solo con la escalera encendida.
        if($escalera_55_encendida)
            {
            log_dual("ESCALERA paso 3 (claude-haiku-4-5-20251001): ".($texto_ordenado_usado ? "PASÓ" : "NO PASÓ (".$texto_ordenado_motivo.")").". Tiempo ".$lectura_ordenada["tiempo"]." s, costo ~$".number_format((float)$lectura_ordenada["costo"], 6)." USD\n");
            if(!$texto_ordenado_usado)
                log_dual("ESCALERA paso 4: método anterior al #088 (su tiempo y su costo salen más abajo).\n");
            }
        }   // #090: fin de "if(!$texto_ordenado_usado)" (paso 3 de la escalera).
        }
    else
        $texto_ordenado_motivo = $preparado_ordenado["MOTIVO"];
    if($texto_ordenado_usado)
        log_dual("TEXTO ORDENADO: USADO. No se hace la segunda lectura ni el respaldo OCR.\n\n");
    else
        log_dual("TEXTO ORDENADO: NO USADO (".$texto_ordenado_motivo."). Se lee con el método de siempre.\n\n");
    // Un aviso silenciado dentro de este bloque no debe quedar como "ultimo
    // error": la red de seguridad del final lo tomaria por una caida.
    if($error_previo_ordenado === null && error_get_last() !== null && function_exists("error_clear_last"))
        error_clear_last();
    }
 
// ============================================================================
// #094: REGLAS PARA FACTURAS SIN REJILLA (interruptor 11). Aqui solo se decide
// si a esta factura le tocan: un PDF con texto por dentro, sin rejilla de
// medidas (la misma deteccion del #092 c1) y que no se leyo con el texto
// ordenado. Si le tocan:
//   - al pedido de lectura (el prompt) se le agrega el campo CAJAS_RENGLON, la
//     cantidad de cajas que dice cada renglon ("4 H", "4 x QBFD"). Vale para
//     los dos caminos, porque todas las llamadas usan $PROMPT_GRANDE;
//   - mas abajo, aplica_reglas_sin_rejilla_dsft corre sobre la lectura del 5.5
//     antes de verificarla (#092) y sobre la lectura definitiva del metodo de
//     siempre, antes de los controles del #090.
// Con el interruptor apagado, un Excel, un PDF escaneado o una factura con
// rejilla, este bloque no hace nada y el pedido de lectura es el de siempre.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 11;
//   2. Total: restaurar este archivo y funciones_v2.php desde respaldos_094.
// ============================================================================
$reglas_sin_rejilla_activas       = false;   // true = a esta factura le tocan las reglas del #094
$reglas_sin_rejilla_texto         = "";      // el texto que el PDF trae por dentro
$reglas_sin_rejilla               = null;    // lo que devolvio aplica_reglas_sin_rejilla_dsft
$reglas_sin_rejilla_observaciones = 0;       // lineas con rastro para OBSERVACIONES (lo mira inserta_detalle_factura_finca)
if($reglas_sin_rejilla_encendidas && (!function_exists("aplica_reglas_sin_rejilla_dsft") || !function_exists("pedido_cajas_renglon_dsft") || !function_exists("rejilla_pdf_preparado_dsft") || !function_exists("texto_pdf_segunda_lectura_dsft")))
    {
    log_dual("AVISO: el interruptor 11 está encendido, pero funciones_v2.php no trae las funciones del #094 (falta subir ese archivo). La factura se lee como antes del #094.\n\n");
    $reglas_sin_rejilla_encendidas = false;
    }
if($reglas_sin_rejilla_encendidas && $es_pdf && !$texto_ordenado_usado)
    {
    $error_previo_sin_rejilla = error_get_last();
    // Con los interruptores 6 y 10 apagados el texto del PDF todavia no se
    // saco: se saca aqui y queda en $preparado_ordenado para los que siguen.
    if(!isset($preparado_ordenado) || !is_array($preparado_ordenado))
        $preparado_ordenado = prepara_texto_ordenado_dsft($archivo);
    if(rejilla_pdf_preparado_dsft($preparado_ordenado) === "NO")
        $reglas_sin_rejilla_texto = texto_pdf_segunda_lectura_dsft($archivo, $preparado_ordenado);
    if($reglas_sin_rejilla_texto != "")
        {
        $reglas_sin_rejilla_activas = true;
        $PROMPT_GRANDE             .= pedido_cajas_renglon_dsft();
        // --------------------------------------------------------------------
        // #101 (segunda entrega): los renglones entre comillas del parrafo de
        // arriba son ejemplos del formato. En la prueba real del 29 de diciembre
        // la primera lectura del 5.5 de la 506073 trajo una sola linea de
        // 108.80, que es el total del ejemplo: se le dice al modelo que no los
        // copie. Si funciones_v2.php es el de antes, no se agrega nada.
        // PARA VOLVER ATRAS: restaurar este archivo y funciones_v2.php desde
        // respaldos_101/antes_de_la_segunda_entrega/.
        // --------------------------------------------------------------------
        if(function_exists("pedido_no_copiar_ejemplos_dsft"))
            $PROMPT_GRANDE .= pedido_no_copiar_ejemplos_dsft();
        log_dual("--- FACTURA SIN REJILLA (#094) ---\n");
        log_dual("PDF con texto y sin rejilla de medidas: se pide la cantidad de cajas de cada renglón (CAJAS_RENGLON) y se aplican las reglas del #094 a la lectura.\n\n");
        }
    // Un aviso silenciado dentro de este bloque no debe quedar como "ultimo
    // error": la red de seguridad del final lo tomaria por una caida.
    if($error_previo_sin_rejilla === null && error_get_last() !== null && function_exists("error_clear_last"))
        error_clear_last();
    }

// ============================================================================
// #092: FACTURAS SIN REJILLA, PRIMERO CON HAIKU 5.5 Y SOLO SI SE SOSTIENE SOLA.
// Con el interruptor 10 encendido, cuando el adjunto es un PDF con texto por
// dentro y la factura NO va por el texto ordenado (interruptor 6 apagado, o
// prepara_texto_ordenado_dsft dijo que no se puede usar):
//   1. UNA llamada a Haiku 5.5, la misma de la segunda lectura del #090 c1
//      (ejecuta_haiku55_segunda_lectura): el prompt, el PDF, el texto del PDF y
//      la instruccion de responder solo con el JSON.
//   2. verifica_lectura_55_sin_rejilla_dsft: se acepta solo si cada linea trae
//      sus tres datos, todas pasan el control de precio x tallos tal como
//      vienen, la suma esta impresa en el PDF, da el TOTAL de la cabecera y el
//      numero de factura aparece en el PDF.
//   3. Si se acepta, ese JSON es el definitivo (HAIKU55_VERIFICADA, estado 3):
//      no hay lecturas con el 4.5 ni respaldo OCR.
//   4. Si no se acepta o la llamada falla, corre el metodo de siempre completo,
//      sin cambios. No se reintenta el 5.5.
// Un Excel, un PDF escaneado y una factura que va por el texto ordenado quedan
// como antes del #092 (NO_APLICA).
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 10;
//   2. Total: restaurar este archivo y funciones_v2.php desde respaldos_092.
// ============================================================================
$lectura_55_aceptada         = false;   // true = el JSON definitivo sale de esta lectura
$lectura_55_estado           = "";      // ACEPTADA, RECHAZADA: <motivo> o NO_APLICA
$lectura_55_costo_rechazada  = 0.0;     // costo de la lectura cuando se rechaza
$lectura_55_tiempo_rechazada = 0.0;     // tiempo de la lectura cuando se rechaza
if($lectura_55_encendida && (!function_exists("verifica_lectura_55_sin_rejilla_dsft") || !function_exists("texto_pdf_segunda_lectura_dsft") || !function_exists("ejecuta_haiku55_segunda_lectura")))
    {
    log_dual("AVISO: el interruptor 10 está encendido, pero funciones_v2.php no trae las funciones del #092 (falta subir ese archivo). Se lee con el método de siempre.\n\n");
    $lectura_55_encendida = false;
    }
if($lectura_55_encendida)
    {
    $error_previo_lectura_55 = error_get_last();
    $lectura_55_estado       = "NO_APLICA";
    log_dual("--- LECTURA VERIFICADA CON HAIKU 5.5 (#092) ---\n");
    $texto_lectura_55 = "";
    if(!$es_pdf)
        log_dual("NO_APLICA: el adjunto no es un PDF. Se lee con el método de siempre.\n\n");
    else if($texto_ordenado_usado || ($texto_ordenado_encendido && isset($preparado_ordenado) && is_array($preparado_ordenado) && !empty($preparado_ordenado["USAR"])))
        log_dual("NO_APLICA: la factura va por el texto ordenado.\n\n");
    else
        {
        // El texto que el PDF trae por dentro. Con el interruptor 6 apagado
        // todavia no se saco: se saca aqui y queda en $preparado_ordenado para
        // que la segunda lectura del #090 c1 no llame otra vez a Ghostscript.
        if(!isset($preparado_ordenado) || !is_array($preparado_ordenado))
            $preparado_ordenado = prepara_texto_ordenado_dsft($archivo);
        $texto_lectura_55 = texto_pdf_segunda_lectura_dsft($archivo, $preparado_ordenado);
        if($texto_lectura_55 == "")
            log_dual("NO_APLICA: el PDF no trae texto por dentro (escaneado). Se lee con el método de siempre.\n\n");
        }
    // ------------------------------------------------------------------------
    // #092 complemento 1: LAS FACTURAS CON REJILLA NO ENTRAN A ESTA LECTURA,
    // aunque el texto ordenado no se haya podido usar (cantidades dudosas,
    // desfase fuera de tope, la suma no aparece impresa...). Ninguno de los
    // controles del #092 comprueba la medida, y en una rejilla es justo lo que
    // falla: esa factura va directo al metodo de siempre, sin llamar al 5.5.
    // La rejilla se detecta con lo mismo que el control 1 del texto ordenado
    // ($preparado_ordenado, que con el interruptor 6 apagado se saco aqui
    // arriba). Si no se puede determinar, tampoco entra.
    // PARA VOLVER ATRAS:
    //   1. Rapido, sin subir nada (apaga toda la lectura verificada):
    //        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 10;
    //   2. Solo este complemento: restaurar este archivo y funciones_v2.php
    //      desde respaldos_092/antes_del_092c1.
    // ------------------------------------------------------------------------
    if($texto_lectura_55 != "")
        {
        $rejilla_lectura_55 = "";
        if(!function_exists("rejilla_pdf_preparado_dsft"))
            log_dual("NO_APLICA: funciones_v2.php no trae la función del #092 complemento 1 (falta subir ese archivo) y no se puede saber si el PDF tiene rejilla de medidas. Se lee con el método de siempre.\n\n");
        else
            {
            $rejilla_lectura_55 = rejilla_pdf_preparado_dsft($preparado_ordenado);
            if($rejilla_lectura_55 === "SI")
                log_dual("NO_APLICA: PDF con rejilla de medidas. Se lee con el método de siempre.\n\n");
            else if($rejilla_lectura_55 !== "NO")
                log_dual("NO_APLICA: no se pudo determinar si el PDF tiene rejilla de medidas. Se lee con el método de siempre.\n\n");
            }
        // Sin texto para mandar, el bloque que sigue no llama al 5.5.
        if($rejilla_lectura_55 !== "NO")
            $texto_lectura_55 = "";
        }
    if($texto_lectura_55 != "")
        {
        $lectura_55 = ejecuta_haiku55_segunda_lectura($archivo, "", bloque_texto_pdf_dsft($texto_lectura_55), $ANTHROPIC_API_KEY);
        if($lectura_55["respuesta_cruda"] != "")
            file_put_contents("/tmp/final_".$codigo."_".$fecha_corrida."_lectura_55_verificada.json", $lectura_55["respuesta_cruda"]);
        $motivo_lectura_55 = "";
        if(!$lectura_55["ok"])
            $motivo_lectura_55 = "la llamada falló: ".(string)$lectura_55["error"];
        else if($lectura_55["stop_reason"] == "refusal")
            $motivo_lectura_55 = "la IA se negó a responder (refusal)";
        else if(!is_array($lectura_55["json"]))
            $motivo_lectura_55 = "la respuesta no es JSON válido";
        else
            {
            // ----------------------------------------------------------------
            // #094: las reglas para facturas sin rejilla corren ANTES de la
            // verificacion, para que esta vea la lectura ya sin los renglones
            // de resumen repetidos y con el 80 de la gypsophila (condicion h
            // del #092 c3). Si la lectura se acepta, queda asi como definitiva.
            // PARA VOLVER ATRAS:
            //   1. Rapido, sin subir nada:
            //        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 11;
            //   2. Total: restaurar este archivo y funciones_v2.php desde
            //      respaldos_094.
            // ----------------------------------------------------------------
            if($reglas_sin_rejilla_activas)
                {
                $reglas_sin_rejilla = aplica_reglas_sin_rejilla_dsft($lectura_55["json"], $reglas_sin_rejilla_texto);
                $lectura_55["json"] = $reglas_sin_rejilla["JSON"];
                }
            $verificacion_lectura_55 = verifica_lectura_55_sin_rejilla_dsft($lectura_55["json"], $texto_lectura_55, $UMBRAL_PORCENTAJE_NULL);
            if(!$verificacion_lectura_55["ACEPTADA"])
                $motivo_lectura_55 = (string)$verificacion_lectura_55["MOTIVO"];
            // ----------------------------------------------------------------
            // #101: la lectura verificada no acepta una gypsophila con una
            // medida que el PDF no imprime en centimetros (un "40 GR" es peso).
            // Lo decide aplica_reglas_sin_rejilla_dsft (RECHAZO_55): si la regla
            // no pudo corregirla antes, la lectura se rechaza y sigue el metodo
            // de siempre.
            // PARA VOLVER ATRAS:
            //   1. Rapido, sin subir nada (apaga tambien las reglas del #094):
            //        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 11;
            //   2. Solo este pedido: restaurar este archivo y funciones_v2.php
            //      desde respaldos_101/.
            // ----------------------------------------------------------------
            if($motivo_lectura_55 == "" && $reglas_sin_rejilla_activas && is_array($reglas_sin_rejilla) && isset($reglas_sin_rejilla["RECHAZO_55"]) && (string)$reglas_sin_rejilla["RECHAZO_55"] != "")
                $motivo_lectura_55 = "regla del #101: ".(string)$reglas_sin_rejilla["RECHAZO_55"];
            }
        if($motivo_lectura_55 == "")
            {
            $lectura_55_aceptada = true;
            $lectura_55_estado   = "ACEPTADA";
            log_dual("ACEPTADA: ".(int)$verificacion_lectura_55["LINEAS"]." línea(s), suma ".number_format((float)$verificacion_lectura_55["SUMA"], 2)." impresa en el PDF e igual al total de la cabecera. Tiempo ".$lectura_55["tiempo"]." s, costo ~$".number_format((float)$lectura_55["costo"], 6)." USD. No se lee con el 4.5 ni se dispara el respaldo OCR.\n\n");
            // ----------------------------------------------------------------
            // #092 complemento 2: cuando la verificacion acepto gracias a ese
            // complemento (total con coma decimal o con otros decimales, numero
            // de factura partido en celdas, flores sin medida, alertas de
            // alineacion), el log lo dice en UNA linea, para poder contarlas.
            // PARA VOLVER ATRAS:
            //   1. Rapido, sin subir nada (apaga toda la lectura verificada):
            //        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 10;
            //   2. Solo este complemento: restaurar este archivo y
            //      funciones_v2.php desde respaldos_092/antes_del_092c2.
            // ----------------------------------------------------------------
            if(isset($verificacion_lectura_55["NOTAS"]) && is_array($verificacion_lectura_55["NOTAS"]) && count($verificacion_lectura_55["NOTAS"]) > 0)
                log_dual("ACEPTADA POR FORMATO (#092 c2): ".implode("; ", $verificacion_lectura_55["NOTAS"]).".\n\n");
            // La MISMA forma que devuelve ejecuta_haiku_doble, para que el
            // resto del archivo siga sin cambios. Estado 3, como cuando las
            // dos lecturas de siempre coinciden.
            $resultado_haiku = array(
                "ok"                      => true,
                "json_1"                  => $lectura_55["json"],
                "json_2"                  => null,
                "texto_1"                 => $lectura_55["texto_json"],
                "texto_2"                 => null,
                "estado"                  => 3,
                "discrepancias"           => array(),
                "tiempo"                  => $lectura_55["tiempo"],
                "tiempo_1"                => $lectura_55["tiempo"],
                "tiempo_2"                => 0,
                "tokens_input"            => isset($lectura_55["usage"]["input_tokens"])                ? (int)$lectura_55["usage"]["input_tokens"]                : 0,
                "tokens_output"           => isset($lectura_55["usage"]["output_tokens"])               ? (int)$lectura_55["usage"]["output_tokens"]               : 0,
                "tokens_cache_read"       => isset($lectura_55["usage"]["cache_read_input_tokens"])     ? (int)$lectura_55["usage"]["cache_read_input_tokens"]     : 0,
                "tokens_cache_creat"      => isset($lectura_55["usage"]["cache_creation_input_tokens"]) ? (int)$lectura_55["usage"]["cache_creation_input_tokens"] : 0,
                "costo"                   => (float)$lectura_55["costo"],
                "r1_usage"                => $lectura_55["usage"],
                "r2_usage"                => array(),
                "respuesta1_cruda"        => $lectura_55["respuesta_cruda"],
                "respuesta2_cruda"        => null,
                "omitida_segunda_llamada" => true
                );
            }
        else
            {
            // Se rechaza, pero su costo y su tiempo entran en los totales.
            $lectura_55_estado           = "RECHAZADA: ".$motivo_lectura_55;
            $lectura_55_costo_rechazada  = (float)$lectura_55["costo"];
            $lectura_55_tiempo_rechazada = (float)$lectura_55["tiempo"];
            log_dual("RECHAZADA: ".$motivo_lectura_55.". Tiempo ".$lectura_55["tiempo"]." s, costo ~$".number_format((float)$lectura_55["costo"], 6)." USD. Se lee con el método de siempre.\n\n");
            }
        }
    // Un aviso silenciado dentro de este bloque no debe quedar como "ultimo
    // error": la red de seguridad del final lo tomaria por una caida.
    if($error_previo_lectura_55 === null && error_get_last() !== null && function_exists("error_clear_last"))
        error_clear_last();
    }

// #088: el metodo de siempre va entre estas llaves solo para saltarlo cuando
// el texto ordenado ya dejo listo $resultado_haiku. Sus lineas no se tocaron
// (por eso no estan corridas a la derecha).
if(!$texto_ordenado_usado)
{
// ----------------------------------------------------------------------------
// EJECUTAR HAIKU DOBLE
// ----------------------------------------------------------------------------
// #092: y entre estas otras llaves para saltarlo cuando la lectura verificada
// con Haiku 5.5 ya dejo listo $resultado_haiku. Sus lineas no se tocaron.
if(!$lectura_55_aceptada)
{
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
    // ------------------------------------------------------------------------
    // #102: FACTURAS EN EXCEL (interruptor 11). Antes de mandar la hoja al
    // modelo, las fechas guardadas como numero de serie de Excel salen como
    // fecha legible ("I14=46385" pasa a "I14=2026-12-29"). Ademas se arma el
    // texto de la hoja con la forma de un PDF, para que las reglas del #094 y
    // del #101 corran tambien en Excel sobre la lectura definitiva (cajas por
    // renglon desde "Box Units" y "Box Type", clavel SELECT = 70...): eso lo
    // hace mas abajo el bloque de las reglas, que ya existia. El pedido de
    // lectura NO cambia. Con el interruptor apagado, o con el funciones_v2.php
    // de antes, este bloque no hace nada.
    // PARA VOLVER ATRAS:
    //   1. Rapido, sin subir nada (apaga tambien las reglas del #094):
    //        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 11;
    //   2. Solo este pedido: restaurar este archivo y funciones_v2.php desde
    //      respaldos_102/.
    // ------------------------------------------------------------------------
    if($reglas_sin_rejilla_encendidas && function_exists("fechas_excel_legibles_dsft") && function_exists("texto_excel_para_reglas_dsft") && function_exists("total_cabecera_excel_dsft"))
        {
        $error_previo_excel = error_get_last();
        // #104 (B5): las celdas con formula salen con su valor (el que Excel dejo
        // guardado en el archivo), no con la formula: en FLORIGENE los totales
        // de cada linea, el de cajas y el de la factura son formulas, y sin esto
        // las reglas no encontraban ningun numero.
        $formulas_excel = array("FORMULAS" => 0, "TEXTOS" => array());
        if(function_exists("formulas_excel_con_valor_dsft"))
            {
            $formulas_excel = formulas_excel_con_valor_dsft($archivo, $ext_arch, $texto_hoja);
            $texto_hoja     = (string)$formulas_excel["TEXTO"];
            }
        $fechas_excel       = fechas_excel_legibles_dsft($archivo, $ext_arch, $texto_hoja);
        $texto_hoja         = (string)$fechas_excel["TEXTO"];
        $forma_excel        = texto_excel_para_reglas_dsft($texto_hoja);
        $reglas_excel_hoja          = $texto_hoja;
        $reglas_sin_rejilla_texto   = (string)$forma_excel["TEXTO"];
        $reglas_sin_rejilla_activas = true;
        log_dual("--- FACTURA EN EXCEL (#102) ---\n");
        log_dual("Celdas con fórmula que salen con su valor (#104): ".(int)$formulas_excel["FORMULAS"]."\n");
        log_dual("Fechas que estaban como número de serie y salen legibles: ".(int)$fechas_excel["FECHAS"]."\n");
        $total_textos_excel = count($fechas_excel["TEXTOS"]);
        for($numero_texto_excel=1; $numero_texto_excel<=$total_textos_excel; $numero_texto_excel++)
            log_dual("  ".$fechas_excel["TEXTOS"][$numero_texto_excel-1]."\n");
        if((string)$forma_excel["COLUMNA_CAJAS"] != "")
            log_dual("La hoja trae la cantidad de cajas por renglón (columna ".$forma_excel["COLUMNA_CAJAS"].") y el tipo de caja (columna ".$forma_excel["COLUMNA_TIPO"]."): ".(int)$forma_excel["RENGLONES"]." renglón(es); total de la hoja: ".(int)$forma_excel["PIEZAS"]."\n\n");
        else
            log_dual("La hoja no trae una columna con la cantidad de cajas por renglón: las cajas quedan como las lea el modelo.\n\n");
        // Un aviso silenciado dentro de este bloque no debe quedar como "ultimo
        // error": la red de seguridad del final lo tomaria por una caida.
        if($error_previo_excel === null && error_get_last() !== null && function_exists("error_clear_last"))
            error_clear_last();
        }
    log_dual("Llamando Haiku doble (texto)...\n");
    $resultado_haiku = ejecuta_haiku_doble_texto($texto_hoja, $ANTHROPIC_API_KEY);
    }
}   // #092: fin de "if(!$lectura_55_aceptada)".
}   // #088: fin de "if(!$texto_ordenado_usado)".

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

log_dual("\nLlamada 1 (temp=0):\n");
log_dual("  Tiempo:        ".$tiempo_1." s\n");
log_dual("  Tokens in/out: ".number_format($r1_in)." / ".number_format($r1_out)."\n");
log_dual("  Stop reason:   ".$r1_stop."\n");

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

    log_dual("\nLlamada 2 (temp=0.3):\n");
    log_dual("  Tiempo:        ".$tiempo_2." s\n");
    log_dual("  Tokens in/out: ".number_format($r2_in)." / ".number_format($r2_out)."\n");
    log_dual("  Stop reason:   ".$r2_stop."\n");

    log_dual("\nEstado comparacion: ");
    if((int)$resultado_haiku["estado"] == 3)
        log_dual("OK coinciden (estado=3)\n");
    else
        log_dual("REVISAR difieren (estado=4) - ".count($resultado_haiku["discrepancias"])." discrepancias\n");
    }

$costo_haiku = (float)$resultado_haiku["costo"];
log_dual("\nHaiku doble: tiempo total ".$resultado_haiku["tiempo"]." s, costo ~$".number_format($costo_haiku, 6)." USD\n");
// #088: la llamada del texto ordenado que se descarto tambien entra en el
// costo total (su tiempo ya esta en el tiempo total, que es de reloj).
if($texto_ordenado_encendido && !$texto_ordenado_usado && $texto_ordenado_costo > 0)
    {
    $costo_haiku += $texto_ordenado_costo;
    log_dual("Más la llamada del texto ordenado que se descartó: ".$texto_ordenado_tiempo." s, ~$".number_format($texto_ordenado_costo, 6)." USD\n");
    }
// #090: los intentos de Haiku 5.5 que se descartaron tambien entran en el
// costo total (su tiempo ya esta en el tiempo total, que es de reloj).
if(count($escalera_55_motivos) > 0)
    {
    $costo_haiku += $escalera_55_costo_descartado;
    log_dual("Más ".count($escalera_55_motivos)." intento(s) de Haiku 5.5 que se descartaron: ".$escalera_55_tiempo_descartado." s, ~$".number_format($escalera_55_costo_descartado, 6)." USD\n");
    }
// #092: la lectura con Haiku 5.5 que se rechazo tambien entra en el costo total
// (su tiempo ya esta en el tiempo total, que es de reloj).
if($lectura_55_costo_rechazada > 0 || $lectura_55_tiempo_rechazada > 0)
    {
    $costo_haiku += $lectura_55_costo_rechazada;
    log_dual("Más la lectura con Haiku 5.5 que se rechazó (#092): ".$lectura_55_tiempo_rechazada." s, ~$".number_format($lectura_55_costo_rechazada, 6)." USD\n");
    }
if($lectura_55_aceptada)
    log_dual("(#092) Esa llamada es la lectura verificada con Haiku 5.5: no hubo lecturas con el 4.5 y el respaldo OCR no se dispara.\n");
if($texto_ordenado_usado)
    log_dual("(#088) Esa llamada es la del texto ordenado: no hubo segunda lectura y el respaldo OCR no se dispara.\n");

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
// #088: la lectura con el texto ordenado ya se verifico contra el PDF: el
// respaldo OCR no se dispara aunque una alerta de Haiku mencione la rejilla.
if($texto_ordenado_usado)
    $disparar_fallback = false;
// #092: la lectura verificada con Haiku 5.5 tampoco pasa por el respaldo OCR
// (solo se acepta si no trae las senales que lo disparan).
if($lectura_55_aceptada)
    $disparar_fallback = false;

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
// #088
if($texto_ordenado_usado)
    $tipo_extraccion = "HAIKU_TEXTO_ORDENADO";
// #090: la lectura aceptada es la de Haiku 5.5.
if($texto_ordenado_usado && $escalera_55_aceptada)
    $tipo_extraccion = "HAIKU55_TEXTO_ORDENADO";
// #092: factura sin rejilla leida con Haiku 5.5 y aceptada.
if($lectura_55_aceptada)
    $tipo_extraccion = "HAIKU55_VERIFICADA";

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
$costo_haiku_1 = ($in1 / 1000000.0) * 1.00 + ($ou1 / 1000000.0) * 5.00 + ($cr1 / 1000000.0) * 0.10 + ($cc1 / 1000000.0) * 1.25;
$costo_haiku_2 = ($in2 / 1000000.0) * 1.00 + ($ou2 / 1000000.0) * 5.00 + ($cr2 / 1000000.0) * 0.10 + ($cc2 / 1000000.0) * 1.25;
$costo_glm_ocr     = ($resultado_fallback !== null && isset($resultado_fallback["costo_glm"]))   ? (float)$resultado_fallback["costo_glm"]   : 0.0;
$costo_formateador = ($resultado_fallback !== null && isset($resultado_fallback["costo_haiku"])) ? (float)$resultado_fallback["costo_haiku"] : 0.0;

// #090: si la lectura aceptada es la de Haiku 5.5, el costo de la llamada 1 es
// el suyo, con los precios del 5.5 (la cuenta de arriba usa los del 4.5).
if($escalera_55_aceptada)
    $costo_haiku_1 = (float)$resultado_haiku["costo"];
// #092: lo mismo cuando la lectura aceptada es la verificada con Haiku 5.5.
if($lectura_55_aceptada)
    $costo_haiku_1 = (float)$resultado_haiku["costo"];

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
// #088: solo con el interruptor encendido y un PDF. Apagado no se agrega nada
// (el JSON sale igual que antes).
if($texto_ordenado_encendido && $es_pdf)
    {
    $json_definitivo["METADATOS"]["TEXTO_ORDENADO"]        = $texto_ordenado_usado ? "USADO" : "NO_USADO";
    $json_definitivo["METADATOS"]["TEXTO_ORDENADO_MOTIVO"] = $texto_ordenado_motivo;
    if(!$texto_ordenado_usado && $texto_ordenado_costo > 0)
        {
        $json_definitivo["METADATOS"]["COSTO_TEXTO_ORDENADO_DESCARTADO_USD"]  = $texto_ordenado_costo;
        $json_definitivo["METADATOS"]["TIEMPO_TEXTO_ORDENADO_DESCARTADO_SEG"] = $texto_ordenado_tiempo;
        }
    // #088 c1: solo cuando la verificacion descarto lineas repetidas.
    if($texto_ordenado_usado && $texto_ordenado_repetidas > 0)
        $json_definitivo["METADATOS"]["TEXTO_ORDENADO_REPETIDAS"] = $texto_ordenado_repetidas;
    }

// #090 (PARTE A): solo con el interruptor 7 encendido y cuando la factura
// entra en el texto ordenado (interruptor 6 encendido y un PDF). Apagado no se
// agrega nada.
if($escalera_55_encendida && $texto_ordenado_encendido && $es_pdf)
    {
    $json_definitivo["METADATOS"]["TEXTO_ORDENADO_MODELO"]      = $texto_ordenado_usado ? ($escalera_55_aceptada ? "claude-haiku-5-5" : "claude-haiku-4-5-20251001") : "";
    $json_definitivo["METADATOS"]["TEXTO_ORDENADO_INTENTOS_55"] = $escalera_55_intentos;
    $json_definitivo["METADATOS"]["TEXTO_ORDENADO_MOTIVOS_55"]  = $escalera_55_motivos;
    // El costo y el tiempo de los intentos del 5.5 descartados van tambien en
    // las claves de descartado del #088 (sumados a la llamada del 4.5, si
    // tambien se descarto).
    if(count($escalera_55_motivos) > 0)
        {
        $json_definitivo["METADATOS"]["COSTO_TEXTO_ORDENADO_DESCARTADO_USD"]  = (isset($json_definitivo["METADATOS"]["COSTO_TEXTO_ORDENADO_DESCARTADO_USD"])  ? (float)$json_definitivo["METADATOS"]["COSTO_TEXTO_ORDENADO_DESCARTADO_USD"]  : 0.0) + $escalera_55_costo_descartado;
        $json_definitivo["METADATOS"]["TIEMPO_TEXTO_ORDENADO_DESCARTADO_SEG"] = (isset($json_definitivo["METADATOS"]["TIEMPO_TEXTO_ORDENADO_DESCARTADO_SEG"]) ? (float)$json_definitivo["METADATOS"]["TIEMPO_TEXTO_ORDENADO_DESCARTADO_SEG"] : 0.0) + $escalera_55_tiempo_descartado;
        }
    }

// #092: solo con el interruptor 10 encendido. Apagado no se agrega nada.
if($lectura_55_encendida)
    {
    $json_definitivo["METADATOS"]["LECTURA_55_VERIFICADA"] = $lectura_55_estado;
    if($lectura_55_costo_rechazada > 0 || $lectura_55_tiempo_rechazada > 0)
        {
        $json_definitivo["METADATOS"]["COSTO_LECTURA_55_RECHAZADA_USD"]  = $lectura_55_costo_rechazada;
        $json_definitivo["METADATOS"]["TIEMPO_LECTURA_55_RECHAZADA_SEG"] = $lectura_55_tiempo_rechazada;
        }
    }

// ----------------------------------------------------------------------------
// #094: REGLAS PARA FACTURAS SIN REJILLA SOBRE LA LECTURA DEFINITIVA (interruptor
// 11), antes de los controles del #090 y de grabar:
//   1. renglon de resumen repetido (se quita solo si la suma es el doble del
//      total impreso y las lineas se emparejan una a una);
//   2. renglones que valen por varias cajas (CAJAS_RENGLON): la caja queda con
//      su rango, comprobado contra el total de cajas que imprime el PDF;
//   3. gypsophila sin medida: LARGO 80.
// Si la lectura definitiva es la del 5.5 aceptada (#092), ya se le aplicaron
// antes de verificarla: aqui solo se anota. Si viene del metodo de siempre, se
// aplican ahora.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 11;
//   2. Total: restaurar este archivo y funciones_v2.php desde respaldos_094.
// ----------------------------------------------------------------------------
if($reglas_sin_rejilla_activas)
    {
    if(!$lectura_55_aceptada || !is_array($reglas_sin_rejilla))
        {
        $reglas_sin_rejilla = aplica_reglas_sin_rejilla_dsft($json_definitivo, $reglas_sin_rejilla_texto);
        $json_definitivo    = $reglas_sin_rejilla["JSON"];
        }
    $reglas_sin_rejilla_observaciones = (int)$reglas_sin_rejilla["OBSERVACIONES"];
    $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"] = array(
        "RESUMEN_QUITADOS" => (int)$reglas_sin_rejilla["QUITADAS"],
        "CAJAS_RENGLON"    => (int)$reglas_sin_rejilla["RENGLONES"],
        "CAJAS_TOTAL"      => (int)$reglas_sin_rejilla["CAJAS"],
        "RAMOS_CORREGIDOS" => (int)$reglas_sin_rejilla["RAMOS"],
        "GYPSO_80"         => (int)$reglas_sin_rejilla["GYPSO"],
        "ALERTA_CAJAS"     => (string)$reglas_sin_rejilla["ALERTA_CAJAS"]
        );
    log_dual("\n--- REGLAS PARA FACTURAS SIN REJILLA (#094) ---\n");
    log_dual("Renglones de resumen quitados: ".(int)$reglas_sin_rejilla["QUITADAS"]."; renglones que valen por varias cajas: ".(int)$reglas_sin_rejilla["RENGLONES"]."; ramos corregidos: ".(int)$reglas_sin_rejilla["RAMOS"]."; gypsophila con LARGO 80: ".(int)$reglas_sin_rejilla["GYPSO"]."\n");
    // ------------------------------------------------------------------------
    // #094 complemento 1: CLAVEL, EL GRADO SE CONVIERTE EN MEDIDA (STANDARD 50,
    // FANCY 60, SELECT 70), y la nota que solo informa de donde salio la medida
    // pasa de ALERTA a OBSERVACIONES. Lo hace aplica_reglas_sin_rejilla_dsft
    // junto con las reglas del #094; aqui solo se anota en METADATOS y en el
    // log. Si funciones_v2.php es el de antes del complemento, no hay nada que
    // anotar.
    // PARA VOLVER ATRAS:
    //   1. Rapido, sin subir nada (apaga tambien las reglas del #094):
    //        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 11;
    //   2. Solo este complemento: restaurar este archivo y funciones_v2.php
    //      desde respaldos_094/antes_del_094c1.
    // ------------------------------------------------------------------------
    if(isset($reglas_sin_rejilla["CLAVEL"]) && isset($reglas_sin_rejilla["NOTAS"]))
        {
        $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["CLAVEL_MEDIDA"]           = (int)$reglas_sin_rejilla["CLAVEL"];
        $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["ALERTAS_A_OBSERVACIONES"] = (int)$reglas_sin_rejilla["NOTAS"];
        log_dual("Claveles con la medida de su grado: ".(int)$reglas_sin_rejilla["CLAVEL"]."; alertas que pasaron a OBSERVACIONES: ".(int)$reglas_sin_rejilla["NOTAS"]."\n");
        }
    // ------------------------------------------------------------------------
    // #094 complemento 2: FACTURAS CON LA CANTIDAD DE CAJAS EN LA COLUMNA BOXES
    // Y LA LETRA DEL TIPO DELANTE DEL NOMBRE (FLORES LA CONCHITA / SANTILLANA).
    // Lo hace aplica_reglas_sin_rejilla_dsft junto con las reglas del #094;
    // aqui solo se anota en METADATOS y en el log. Si funciones_v2.php es el de
    // antes del complemento, no hay nada que anotar.
    // PARA VOLVER ATRAS:
    //   1. Rapido, sin subir nada (apaga tambien las reglas del #094):
    //        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 11;
    //   2. Solo este complemento: restaurar este archivo y funciones_v2.php
    //      desde respaldos_094/antes_del_094c2.
    // ------------------------------------------------------------------------
    if(isset($reglas_sin_rejilla["BOXES"]) && isset($reglas_sin_rejilla["PACK"]))
        {
        $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["COLUMNA_BOXES"] = (int)$reglas_sin_rejilla["BOXES"];
        $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["PACK_QUITADOS"] = (int)$reglas_sin_rejilla["PACK"];
        log_dual("Líneas con las cajas tomadas de la columna BOXES del PDF: ".(int)$reglas_sin_rejilla["BOXES"]."; con el PACK quitado de la medida: ".(int)$reglas_sin_rejilla["PACK"]."\n");
        }
    // ------------------------------------------------------------------------
    // #100 (parte 1): ALSTROEMERIA, EL GRADO SE CONVIERTE EN MEDIDA (PERFECTION
    // 80, SUPER SELECT 70, SELECT 70, FANCY 60). Lo hace
    // aplica_reglas_sin_rejilla_dsft junto con las reglas del #094; aqui solo
    // se anota en METADATOS y en el log. Si funciones_v2.php es el de antes del
    // #100, no hay nada que anotar.
    // PARA VOLVER ATRAS:
    //   1. Rapido, sin subir nada (apaga tambien las reglas del #094):
    //        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 11;
    //   2. Solo esta parte: restaurar este archivo y funciones_v2.php desde
    //      respaldos_100/.
    // ------------------------------------------------------------------------
    if(isset($reglas_sin_rejilla["ALSTROEMERIA"]))
        {
        $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["ALSTROEMERIA_MEDIDA"] = (int)$reglas_sin_rejilla["ALSTROEMERIA"];
        log_dual("Alstroemerias con la medida de su grado: ".(int)$reglas_sin_rejilla["ALSTROEMERIA"]."\n");
        }
    // ------------------------------------------------------------------------
    // #101: CAJAS TOMADAS DEL TEXTO DEL PDF ("4 H", "4 | QB", "HB | 3"), TALLOS
    // Y RENGLONES QUE TRAIAN LOS VALORES DE UNA SOLA CAJA, EL PESO DE LA
    // GYPSOPHILA QUE NO ES MEDIDA Y LA COMPROBACION FINAL DE LAS CAJAS CONTRA
    // EL PIE. Lo hace aplica_reglas_sin_rejilla_dsft; aqui solo se anota en
    // METADATOS y en el log. Si funciones_v2.php es el de antes del #101, no
    // hay nada que anotar.
    // PARA VOLVER ATRAS:
    //   1. Rapido, sin subir nada (apaga tambien las reglas del #094):
    //        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 11;
    //   2. Solo este pedido: restaurar este archivo y funciones_v2.php desde
    //      respaldos_101/.
    // ------------------------------------------------------------------------
    if(isset($reglas_sin_rejilla["TEXTO_CAJAS"]) && isset($reglas_sin_rejilla["POR_CAJA"]))
        {
        $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["CAJAS_DEL_TEXTO"]   = (int)$reglas_sin_rejilla["TEXTO_CAJAS"];
        $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["TALLOS_CORREGIDOS"] = (int)$reglas_sin_rejilla["TALLOS_CAJA"];
        $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["RENGLONES_POR_CAJA"] = (int)$reglas_sin_rejilla["POR_CAJA"];
        $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["PESO_NO_MEDIDA"]    = (int)$reglas_sin_rejilla["PESO_GYPSO"];
        $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["ALERTA_CAJAS"]      = (string)$reglas_sin_rejilla["ALERTA_CAJAS"];
        $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["ALERTA_TOTAL"]      = (string)$reglas_sin_rejilla["ALERTA_TOTAL"];
        log_dual("Líneas con las cajas tomadas del texto del PDF: ".(int)$reglas_sin_rejilla["TEXTO_CAJAS"]."; con los tallos corregidos: ".(int)$reglas_sin_rejilla["TALLOS_CAJA"]."; renglones que traían los valores de una caja: ".(int)$reglas_sin_rejilla["POR_CAJA"]."; gypsophila con un peso como medida: ".(int)$reglas_sin_rejilla["PESO_GYPSO"]."\n");
        if((string)$reglas_sin_rejilla["ALERTA_CAJAS"] != "")
            log_dual("ALERTA de cajas: ".(string)$reglas_sin_rejilla["ALERTA_CAJAS"]."\n");
        if((string)$reglas_sin_rejilla["ALERTA_TOTAL"] != "")
            log_dual("ALERTA de total: ".(string)$reglas_sin_rejilla["ALERTA_TOTAL"]."\n");
        // #101 (segunda entrega): alertas que solo informaban y pasaron a OBSERVACIONES.
        if(isset($reglas_sin_rejilla["RUIDO"]))
            {
            $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["NOTAS_INFORMATIVAS"]      = (int)$reglas_sin_rejilla["RUIDO"];
            $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["ALERTAS_A_OBSERVACIONES"] = (int)$reglas_sin_rejilla["NOTAS"];
            log_dual("Líneas con una alerta que solo informaba y pasó a OBSERVACIONES: ".(int)$reglas_sin_rejilla["RUIDO"]."\n");
            }
        }
    $total_textos_sin_rejilla = count($reglas_sin_rejilla["TEXTOS"]);
    for($numero_texto_sin_rejilla=1; $numero_texto_sin_rejilla<=$total_textos_sin_rejilla; $numero_texto_sin_rejilla++)
        log_dual("  ".$reglas_sin_rejilla["TEXTOS"][$numero_texto_sin_rejilla-1]."\n");
    }

// ----------------------------------------------------------------------------
// #102: EL TOTAL DE LA CABECERA DE UNA FACTURA EN EXCEL (interruptor 11) tiene
// que ser un numero de la hoja. Si el que devolvio el modelo no esta en ninguna
// celda y la suma de las lineas si, la cabecera toma la suma; queda anotado en
// METADATOS y en el log, sin alerta. Si ninguno de los dos esta en la hoja, no
// se toca. $reglas_excel_hoja solo existe si arriba corrio el bloque del #102.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada (apaga tambien las reglas del #094):
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 11;
//   2. Solo este pedido: restaurar este archivo y funciones_v2.php desde
//      respaldos_102/.
// ----------------------------------------------------------------------------
if(isset($reglas_excel_hoja) && is_string($reglas_excel_hoja) && $reglas_excel_hoja != "" && function_exists("total_cabecera_excel_dsft"))
    {
    // Las alertas de las reglas hablan de "la hoja", no del PDF.
    if(function_exists("alertas_pdf_a_hoja_dsft"))
        {
        $json_definitivo = alertas_pdf_a_hoja_dsft($json_definitivo);
        if(isset($json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["ALERTA_CAJAS"]))
            $json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["ALERTA_CAJAS"] = str_replace("Revisar cajas: el PDF dice", "Revisar cajas: la hoja dice", (string)$json_definitivo["METADATOS"]["REGLAS_SIN_REJILLA"]["ALERTA_CAJAS"]);
        }
    $total_cabecera_excel = total_cabecera_excel_dsft($json_definitivo, $reglas_excel_hoja);
    if($total_cabecera_excel["CAMBIO"])
        $json_definitivo["CABECERA"] = $total_cabecera_excel["JSON"]["CABECERA"];
    $json_definitivo["METADATOS"]["EXCEL"] = array(
        "FECHAS_LEGIBLES"          => (int)$fechas_excel["FECHAS"],
        "COLUMNA_CAJAS"            => (string)$forma_excel["COLUMNA_CAJAS"],
        "COLUMNA_TIPO"             => (string)$forma_excel["COLUMNA_TIPO"],
        "TOTAL_CABECERA_CORREGIDO" => $total_cabecera_excel["CAMBIO"] ? 1 : 0,
        "TOTAL_CABECERA_MODELO"    => $total_cabecera_excel["CAMBIO"] ? (float)$total_cabecera_excel["ANTES"] : null
        );
    if($total_cabecera_excel["CAMBIO"])
        log_dual("TOTAL DE LA CABECERA (Excel, #102): ".$total_cabecera_excel["TEXTO"].".\n");
    }

// ----------------------------------------------------------------------------
// #090 c1: lo que va DELANTE del control de precio x tallos.
// - $segunda_lectura_activa: los interruptores 8 y 9 encendidos y las funciones
//   del complemento presentes en funciones_v2.php (si se subio este archivo sin
//   el funciones_v2.php nuevo, se avisa en el log y todo sigue como en el #090).
// - PARTE 2: en una lectura con el texto ordenado, se quita de las lineas de
//   cada caja con rango valido la alerta que habla solo de ese rango
//   (quita_alertas_rango_dsft): el rango ya esta guardado y las cajas se
//   cuentan bien. En la duda, la alerta se conserva. Las facturas leidas con el
//   metodo anterior no se tocan.
// - $json_antes_del_control: la primera lectura tal como esta ANTES de que el
//   control le agregue sus alertas (la usa la segunda lectura, mas abajo).
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 9;
//   2. Total: restaurar este archivo y funciones_v2.php desde
//      respaldos_090/antes_del_090c1.
// ----------------------------------------------------------------------------
$segunda_lectura_activa = ($segunda_lectura_encendida && $control_precio_tallos_encendido);
if($segunda_lectura_activa && (!function_exists("control_precio_tallos_dsft") || !function_exists("corrige_con_segunda_lectura_dsft") || !function_exists("quita_alertas_rango_dsft") || !function_exists("texto_pdf_segunda_lectura_dsft")))
    {
    log_dual("\nAVISO: el interruptor 9 está encendido, pero funciones_v2.php no trae las funciones del #090 complemento 1 (falta subir ese archivo). No se hace la segunda lectura ni se quitan alertas de rango.\n");
    $segunda_lectura_activa = false;
    }
$alertas_rango_quitadas = 0;
if($segunda_lectura_activa && $texto_ordenado_usado)
    {
    $alertas_rango          = quita_alertas_rango_dsft($json_definitivo);
    $alertas_rango_quitadas = (int)$alertas_rango["QUITADAS"];
    $alertas_rango_dudosas  = count($alertas_rango["DUDOSAS"]);
    if($alertas_rango_quitadas > 0 || $alertas_rango_dudosas > 0)
        {
        log_dual("\n--- ALERTAS DE CAJAS CON RANGO (#090 c1) ---\n");
        log_dual("Alertas quitadas: ".$alertas_rango_quitadas." (el rango ya quedó guardado y las cajas se cuentan bien)\n");
        for($numero_alerta_rango=1; $numero_alerta_rango<=$alertas_rango_quitadas; $numero_alerta_rango++)
            log_dual("  ".$alertas_rango["TEXTOS"][$numero_alerta_rango-1]."\n");
        for($numero_alerta_rango=1; $numero_alerta_rango<=$alertas_rango_dudosas; $numero_alerta_rango++)
            log_dual("  ".$alertas_rango["DUDOSAS"][$numero_alerta_rango-1]."\n");
        }
    if($alertas_rango_quitadas > 0)
        {
        $json_definitivo = $alertas_rango["JSON"];
        $json_definitivo["METADATOS"]["ALERTAS_RANGO_QUITADAS"] = $alertas_rango_quitadas;
        }
    }
// ----------------------------------------------------------------------------
// #090 c2 (PARTE 2): RENGLONES QUE VALEN POR VARIAS CAJAS (plantilla de clavel:
// el renglon trae los ramos de UNA caja y los tallos de todas). Solo con los
// interruptores 8 y 9 encendidos, ANTES del control de precio x tallos y de la
// segunda lectura, con cualquier metodo de lectura. Si en una linea el precio
// por los tallos da el total, pero los tallos son N veces (ramos x tallos por
// ramo), con N entero de 2 a 60, los ramos pasan a ser ramos x N
// (corrige_cajas_multiples_dsft). El rastro queda en OBSERVACIONES de la linea,
// sin alerta. La cantidad de cajas se guarda solo si ademas el numero de caja
// vino como rango de ese mismo tamano.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 9;
//   2. Total: restaurar este archivo y funciones_v2.php desde
//      respaldos_090/antes_del_090c2.
// ----------------------------------------------------------------------------
$cajas_multiples_corregidas = 0;
if($segunda_lectura_activa && !function_exists("corrige_cajas_multiples_dsft"))
    log_dual("\nAVISO: funciones_v2.php no trae corrige_cajas_multiples_dsft (falta subir ese archivo). No se revisan los renglones que valen por varias cajas.\n");
if($segunda_lectura_activa && function_exists("corrige_cajas_multiples_dsft"))
    {
    $cajas_multiples            = corrige_cajas_multiples_dsft($json_definitivo);
    $cajas_multiples_corregidas = (int)$cajas_multiples["LINEAS"];
    if($cajas_multiples_corregidas > 0)
        {
        $json_definitivo = $cajas_multiples["JSON"];
        log_dual("\n--- RENGLONES QUE VALEN POR VARIAS CAJAS (#090 c2) ---\n");
        log_dual("Líneas con los ramos corregidos: ".$cajas_multiples_corregidas."; cajas que quedaron con rango: ".(int)$cajas_multiples["RANGOS"]."\n");
        for($numero_caja_multiple=1; $numero_caja_multiple<=$cajas_multiples_corregidas; $numero_caja_multiple++)
            log_dual("  ".$cajas_multiples["TEXTOS"][$numero_caja_multiple-1]."\n");
        }
    $json_definitivo["METADATOS"]["CAJAS_MULTIPLES_CORREGIDAS"] = $cajas_multiples_corregidas;
    }
$json_antes_del_control = $json_definitivo;

// ----------------------------------------------------------------------------
// #090 (PARTE B): CONTROL DE PRECIO x TALLOS. Solo con el interruptor 8
// encendido. Ya esta el JSON definitivo (venga del metodo que venga) y todavia
// no se grabo nada: control_precio_tallos_dsft revisa cada linea y, si la
// cuenta no da, le agrega una alerta. No corrige ningun valor. Una factura con
// al menos una alerta de este control queda en estado 4 (REVISAR), mas abajo.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 7;   (escalera 5.5)
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 8;   (control precio x tallos)
//   2. Total: restaurar este archivo y funciones_v2.php desde respaldos_090.
// ----------------------------------------------------------------------------
$control_precio_tallos_lineas = 0;
// Si se subio este archivo sin el funciones_v2.php nuevo, la funcion no
// existe: se avisa en el log y no se revisa (nunca un error que detenga la
// lectura de la factura).
if($control_precio_tallos_encendido && !function_exists("control_precio_tallos_dsft"))
    {
    log_dual("\nAVISO: el control de precio x tallos está encendido, pero funciones_v2.php no trae control_precio_tallos_dsft (falta subir ese archivo). No se revisa.\n");
    $control_precio_tallos_encendido = false;
    }
if($control_precio_tallos_encendido)
    {
    $control_precio_tallos        = control_precio_tallos_dsft($json_definitivo);
    $json_definitivo              = $control_precio_tallos["JSON"];
    $control_precio_tallos_lineas = (int)$control_precio_tallos["LINEAS"];
    $json_definitivo["METADATOS"]["CONTROL_PRECIO_TALLOS"] = $control_precio_tallos_lineas;
    log_dual("\n--- CONTROL DE PRECIO x TALLOS (#090) ---\n");
    log_dual("Líneas con alerta: ".$control_precio_tallos_lineas."\n");
    for($numero_alerta_control=1; $numero_alerta_control<=$control_precio_tallos_lineas; $numero_alerta_control++)
        log_dual("  ".$control_precio_tallos["TEXTOS"][$numero_alerta_control-1]."\n");
    if($control_precio_tallos_lineas > 0)
        log_dual("La factura queda en estado 4 (REVISAR).\n");
    }

// ----------------------------------------------------------------------------
// #090 c1 (PARTE 1): SEGUNDA LECTURA CON HAIKU 5.5. Solo si el JSON definitivo
// no salio del texto ordenado y el control de arriba dejo al menos una linea
// con alerta. La segunda lectura se acepta solo si se sostiene sola
// (corrige_con_segunda_lectura_dsft): entonces se toman de ella SOLO el precio,
// los tallos, los ramos, los tallos por ramo y la medida de las lineas que no
// cuadraban; esas lineas quedan sin la alerta del control y con el rastro en
// OBSERVACIONES, y la factura no se fuerza a REVISAR por este motivo. Si no se
// acepta (o la llamada falla), todo queda como lo dejo el #090: los valores de
// la primera lectura, con su alerta.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada:
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 9;
//   2. Total: restaurar este archivo y funciones_v2.php desde
//      respaldos_090/antes_del_090c1.
// ----------------------------------------------------------------------------
$segunda_lectura_estado     = "";     // ACEPTADA, RECHAZADA: <motivo> o NO_HIZO_FALTA
$segunda_lectura_corregidas = 0;      // lineas corregidas
$segunda_lectura_costo      = 0.0;
$segunda_lectura_tiempo     = 0.0;
if($segunda_lectura_activa)
    {
    $segunda_lectura_estado = "NO_HIZO_FALTA";
    if(!$texto_ordenado_usado && $control_precio_tallos_lineas > 0)
        {
        $error_previo_segunda = error_get_last();
        log_dual("\n--- SEGUNDA LECTURA CON HAIKU 5.5 (#090 c1) ---\n");
        // El texto que el PDF trae por dentro, aunque no tenga rejilla. Si ya
        // se preparo arriba (interruptor 6), se usa ese; si no, se saca aqui.
        $texto_segunda_lectura = "";
        $hoja_segunda_lectura  = "";
        if($es_pdf)
            $texto_segunda_lectura = texto_pdf_segunda_lectura_dsft($archivo, (isset($preparado_ordenado) && is_array($preparado_ordenado)) ? $preparado_ordenado : null);
        else
            $hoja_segunda_lectura = isset($texto_hoja) ? (string)$texto_hoja : "";
        if($es_pdf)
            log_dual("Se manda: el prompt, el PDF".($texto_segunda_lectura != "" ? " y el texto del PDF (".number_format(strlen($texto_segunda_lectura))." caracteres)" : " (el PDF no trae texto por dentro: va sin el bloque de texto)")."\n");
        else
            log_dual("Se manda: el prompt y la hoja de Excel volcada a texto\n");
        $lectura_segunda = ejecuta_haiku55_segunda_lectura($es_pdf ? $archivo : null, $hoja_segunda_lectura, ($texto_segunda_lectura != "") ? bloque_texto_pdf_dsft($texto_segunda_lectura) : "", $ANTHROPIC_API_KEY);
        if($lectura_segunda["respuesta_cruda"] != "")
            file_put_contents("/tmp/final_".$codigo."_".$fecha_corrida."_segunda_lectura_55.json", $lectura_segunda["respuesta_cruda"]);
        $segunda_lectura_costo  = (float)$lectura_segunda["costo"];
        $segunda_lectura_tiempo = (float)$lectura_segunda["tiempo"];
        log_dual("Tiempo: ".$segunda_lectura_tiempo." s, costo ~$".number_format($segunda_lectura_costo, 6)." USD\n");
        $motivo_segunda = "";
        if(!$lectura_segunda["ok"])
            $motivo_segunda = "la llamada falló: ".(string)$lectura_segunda["error"];
        else if($lectura_segunda["stop_reason"] == "refusal")
            $motivo_segunda = "la IA se negó a responder (refusal)";
        else if(!is_array($lectura_segunda["json"]))
            $motivo_segunda = "la respuesta no es JSON válido";
        else
            {
            $correccion_segunda = corrige_con_segunda_lectura_dsft($json_antes_del_control, $lectura_segunda["json"]);
            if($correccion_segunda["ACEPTADA"])
                {
                $segunda_lectura_corregidas = (int)$correccion_segunda["CORREGIDAS"];
                // La factura corregida: la primera lectura con los campos
                // corregidos, sin las alertas del control y con el rastro.
                $json_definitivo              = $correccion_segunda["JSON"];
                $control_precio_tallos_lineas = 0;
                $json_definitivo["METADATOS"]["CONTROL_PRECIO_TALLOS"] = 0;
                }
            else
                $motivo_segunda = (string)$correccion_segunda["MOTIVO"];
            }
        if($motivo_segunda == "")
            {
            $segunda_lectura_estado = "ACEPTADA";
            log_dual("ACEPTADA: ".$segunda_lectura_corregidas." línea(s) corregida(s)\n");
            for($numero_linea_corregida=1; $numero_linea_corregida<=$segunda_lectura_corregidas; $numero_linea_corregida++)
                log_dual("  ".$correccion_segunda["TEXTOS"][$numero_linea_corregida-1]."\n");
            log_dual("Ya no queda ninguna línea con alerta del control: la factura no se fuerza a REVISAR por este motivo.\n");
            }
        else
            {
            $segunda_lectura_estado = "RECHAZADA: ".$motivo_segunda;
            log_dual("RECHAZADA: ".$motivo_segunda."\n");
            log_dual("Quedan los valores de la primera lectura, con su alerta.\n");
            }
        // El costo y el tiempo de esta llamada entran en los totales.
        $costo_total += $segunda_lectura_costo;
        $tiempo_total = round(microtime(true) - $t_total_inicio, 2);
        $json_definitivo["METADATOS"]["COSTO_TOTAL_USD"]       = $costo_total;
        $json_definitivo["METADATOS"]["TIEMPO_TOTAL_SEGUNDOS"] = $tiempo_total;
        // Un aviso silenciado dentro de este bloque no debe quedar como
        // "ultimo error": la red de seguridad del final lo tomaria por una caida.
        if($error_previo_segunda === null && error_get_last() !== null && function_exists("error_clear_last"))
            error_clear_last();
        }
    $json_definitivo["METADATOS"]["SEGUNDA_LECTURA_55"]                = $segunda_lectura_estado;
    $json_definitivo["METADATOS"]["SEGUNDA_LECTURA_LINEAS_CORREGIDAS"] = $segunda_lectura_corregidas;
    $json_definitivo["METADATOS"]["SEGUNDA_LECTURA_COSTO_USD"]         = $segunda_lectura_costo;
    $json_definitivo["METADATOS"]["SEGUNDA_LECTURA_TIEMPO_SEG"]        = $segunda_lectura_tiempo;
    }

// ----------------------------------------------------------------------------
// #104 (B7): EL TOTAL DE FULLES QUE IMPRIME LA FINCA (TOTALCAJASEQUIVALENTES).
// Hasta aqui el RESUMEN_EMPAQUE trae el que devolvio el modelo, que muchas veces
// lo calcula de las cajas que leyo (STANDARD FLOWERS 00013198: el PDF dice
// "TOT.BOX | 16.50" y quedaba 8.000). Con el texto de la factura a la mano (el
// del PDF, con o sin rejilla, o el de la hoja de Excel) queda el que imprime la
// finca; si la factura no lo imprime, queda vacio. Sin texto (un PDF escaneado)
// no se puede comprobar y queda lo que devolvio el modelo. Va detras del
// interruptor de las reglas (CODIGO 11), en todos los caminos.
// PARA VOLVER ATRAS:
//   1. Rapido, sin subir nada (apaga tambien las reglas del #094 y del #101):
//        UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 11;
//   2. Solo este pedido: restaurar este archivo y funciones_v2.php desde
//      respaldos_104/.
// ----------------------------------------------------------------------------
if(isset($reglas_sin_rejilla_encendidas) && $reglas_sin_rejilla_encendidas && function_exists("fulles_de_la_factura_dsft"))
    {
    $error_previo_fulles = error_get_last();
    $texto_fulles        = "";
    if(isset($reglas_sin_rejilla_texto) && is_string($reglas_sin_rejilla_texto) && $reglas_sin_rejilla_texto != "")
        $texto_fulles = $reglas_sin_rejilla_texto;
    else if(isset($preparado_ordenado) && is_array($preparado_ordenado) && isset($preparado_ordenado["TEXTO"]) && is_string($preparado_ordenado["TEXTO"]) && $preparado_ordenado["TEXTO"] != "")
        $texto_fulles = $preparado_ordenado["TEXTO"];
    else if($es_pdf && function_exists("texto_pdf_segunda_lectura_dsft"))
        $texto_fulles = (string)texto_pdf_segunda_lectura_dsft($archivo, (isset($preparado_ordenado) && is_array($preparado_ordenado)) ? $preparado_ordenado : null);
    else if(!$es_pdf && isset($texto_hoja) && is_string($texto_hoja) && $texto_hoja != "" && function_exists("texto_excel_para_reglas_dsft"))
        {
        $forma_fulles = texto_excel_para_reglas_dsft($texto_hoja);
        $texto_fulles = (string)$forma_fulles["TEXTO"];
        }
    $fulles_factura  = fulles_de_la_factura_dsft($json_definitivo, $texto_fulles);
    $json_definitivo = $fulles_factura["JSON"];
    $json_definitivo["METADATOS"]["FULLES_DEL_MODELO"] = $fulles_factura["ANTES"];
    $json_definitivo["METADATOS"]["FULLES_IMPRESOS"]   = ($texto_fulles != "") ? $fulles_factura["AHORA"] : "SIN TEXTO";
    log_dual("\n--- TOTAL DE FULLES DE LA FACTURA (#104) ---\n");
    if($texto_fulles == "")
        log_dual("No hay texto de la factura para comprobarlo: queda lo que devolvió el modelo (".(($fulles_factura["ANTES"] === null) ? "vacío" : $fulles_factura["ANTES"]).").\n");
    else if($fulles_factura["AHORA"] === null)
        log_dual("La factura no imprime su total de fulles: queda vacío (el modelo devolvió ".(($fulles_factura["ANTES"] === null) ? "vacío" : $fulles_factura["ANTES"]).").\n");
    else
        log_dual("La factura imprime ".$fulles_factura["AHORA"]." fulles (el modelo devolvió ".(($fulles_factura["ANTES"] === null) ? "vacío" : $fulles_factura["ANTES"]).").\n");
    // Un aviso silenciado dentro de este bloque no debe quedar como "ultimo
    // error": la red de seguridad del final lo tomaria por una caida.
    if($error_previo_fulles === null && error_get_last() !== null && function_exists("error_clear_last"))
        error_clear_last();
    }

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
if($texto_ordenado_encendido && $es_pdf)
    log_dual("TEXTO_ORDENADO:                 ".($texto_ordenado_usado ? "USADO" : "NO_USADO (".$texto_ordenado_motivo.")")."\n");
// #090
if($escalera_55_encendida && $texto_ordenado_encendido && $es_pdf)
    {
    log_dual("TEXTO_ORDENADO_MODELO:          ".($texto_ordenado_usado ? ($escalera_55_aceptada ? "claude-haiku-5-5" : "claude-haiku-4-5-20251001") : "-")."\n");
    log_dual("TEXTO_ORDENADO_INTENTOS_55:     ".$escalera_55_intentos.(count($escalera_55_motivos) > 0 ? " (".implode("; ", $escalera_55_motivos).")" : "")."\n");
    }
if($control_precio_tallos_encendido)
    log_dual("CONTROL_PRECIO_TALLOS:          ".$control_precio_tallos_lineas."\n");
// #090 c1
if($segunda_lectura_activa)
    {
    log_dual("SEGUNDA_LECTURA_55:             ".$segunda_lectura_estado."\n");
    log_dual("SEGUNDA_LECTURA_CORREGIDAS:     ".$segunda_lectura_corregidas."\n");
    if($segunda_lectura_costo > 0 || $segunda_lectura_tiempo > 0)
        log_dual("SEGUNDA_LECTURA_COSTO/TIEMPO:   ~$".number_format($segunda_lectura_costo, 6)." USD, ".$segunda_lectura_tiempo." s (ya sumados en COSTO_TOTAL y TIEMPO_TOTAL)\n");
    if($alertas_rango_quitadas > 0)
        log_dual("ALERTAS_RANGO_QUITADAS:         ".$alertas_rango_quitadas."\n");
    }
// #090 c2
if($segunda_lectura_activa && function_exists("corrige_cajas_multiples_dsft"))
    log_dual("CAJAS_MULTIPLES_CORREGIDAS:     ".$cajas_multiples_corregidas."\n");
// #092 
if($lectura_55_encendida)
    log_dual("LECTURA_55_VERIFICADA:          ".$lectura_55_estado."\n");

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
// #088: MODO SIN GRABAR (--sin-grabar). Todo lo anterior ya se hizo (lectura,
// controles, verificacion, JSON definitivo en /tmp y log). Se termina aqui,
// ANTES de cualquier INSERT o UPDATE.
// ----------------------------------------------------------------------------
if($pide_sin_grabar)
    {
    log_dual("\n=== FIN ===\n");
    log_dual("Tiempo total: ".number_format($tiempo_total, 2)." s\n");
    log_dual("\nLog guardado en: ".$archivo_log."\n");
    log_dual("Copia de diagnostico del JSON definitivo en /tmp/: ".$nombre_definitivo."\n");
    log_dual("\nSIN GRABAR: no se insertó nada\n");
    if($fh_log) fclose($fh_log);
    exit(0);
    } 

// ----------------------------------------------------------------------------
// INSERT EN factura_finca
// ----------------------------------------------------------------------------
$modelo_haiku_doble  = "claude-haiku-4-5-20251001";
$se_disparo_fallback = ($resultado_fallback !== null);
$hubo_discrepancia   = (isset($resultado_haiku["estado"]) && (int)$resultado_haiku["estado"] == 4);
$estado_factura      = ($se_disparo_fallback || $hubo_discrepancia) ? 4 : 3;
// #090 (PARTE A): MODELOCLAUDE es el de la llamada aceptada.
if($escalera_55_aceptada)
    $modelo_haiku_doble = "claude-haiku-5-5";
// #092: tambien cuando la lectura aceptada es la verificada con Haiku 5.5.
if($lectura_55_aceptada)
    $modelo_haiku_doble = "claude-haiku-5-5";
// #090 (PARTE B): con al menos una alerta del control de precio x tallos, la
// factura queda en REVISAR aunque hubiera quedado en 3.
if($control_precio_tallos_lineas > 0)
    $estado_factura = 4;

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

    // ------------------------------------------------------------------------
    // #099: TRAZABILIDAD. Un evento tipo 7 (LECTURA AUTOMATICA DE FACTURA) por
    // factura leida, con el camino usado, las lineas y el total. Usuario 0: el
    // lector no tiene sesion. registra_transaccion nunca corta la lectura (si
    // falla, escribe en error_log y devuelve 0); si funciones_v2.php es el de
    // antes del #099, la funcion no existe y no se registra nada.
    // PARA VOLVER ATRAS: borrar este bloque (hasta la llave de cierre del if),
    // o restaurar este archivo desde respaldos_099.
    // ------------------------------------------------------------------------
    if(function_exists("registra_transaccion"))
        {
        $traza_metadatos = (is_array($json_definitivo) && isset($json_definitivo["METADATOS"]) && is_array($json_definitivo["METADATOS"])) ? $json_definitivo["METADATOS"] : array();
        $traza_camino    = "LECTURA DE SIEMPRE";
        if(isset($traza_metadatos["TEXTO_ORDENADO"]) && $traza_metadatos["TEXTO_ORDENADO"] !== "" && $traza_metadatos["TEXTO_ORDENADO"] !== "NO" && $traza_metadatos["TEXTO_ORDENADO"] !== 0 && $traza_metadatos["TEXTO_ORDENADO"] !== false)
            $traza_camino = "TEXTO ORDENADO";
        else if(isset($traza_metadatos["LECTURA_55_VERIFICADA"]) && $traza_metadatos["LECTURA_55_VERIFICADA"] !== "" && $traza_metadatos["LECTURA_55_VERIFICADA"] !== "NO" && $traza_metadatos["LECTURA_55_VERIFICADA"] !== 0 && $traza_metadatos["LECTURA_55_VERIFICADA"] !== false)
            $traza_camino = "LECTURA 5.5 VERIFICADA";
        if(isset($traza_metadatos["SEGUNDA_LECTURA_55"]) && $traza_metadatos["SEGUNDA_LECTURA_55"] !== "" && $traza_metadatos["SEGUNDA_LECTURA_55"] !== "NO" && $traza_metadatos["SEGUNDA_LECTURA_55"] !== 0 && $traza_metadatos["SEGUNDA_LECTURA_55"] !== false)
            $traza_camino .= " + SEGUNDA LECTURA";
        $traza_numero      = "";
        $traza_finca       = "";
        $traza_total       = "";
        $traza_consolidado = 0;
        $traza_resultado   = mysqli_query($link, "SELECT COALESCE(CODIGOCONSOLIDADO, 0) AS CODIGOCONSOLIDADO, NUMEROFACTURA AS NUMEROFACTURA, FINCA AS FINCA, TOTAL AS TOTAL FROM factura_finca WHERE CODIGO = ".(int)$codigo_factura);
        if($traza_resultado && mysqli_num_rows($traza_resultado) > 0)
            {
            $traza_fila        = mysqli_fetch_assoc($traza_resultado);
            $traza_consolidado = (int)$traza_fila["CODIGOCONSOLIDADO"];
            $traza_numero      = trim((string)$traza_fila["NUMEROFACTURA"]);
            $traza_finca       = trim((string)$traza_fila["FINCA"]);
            $traza_total       = ($traza_fila["TOTAL"] === null) ? "" : (string)$traza_fila["TOTAL"];
            }
        registra_transaccion(7, 0, $traza_consolidado, 0, (int)$codigo_factura, 0,
            "LECTURA AUTOMATICA: FACTURA ".$traza_numero." - ".$traza_finca,
            "CAMINO: [".$traza_camino."], LINEAS: [".(int)$lineas_det."], TOTAL: [".$traza_total."], ESTADO: [".(int)$estado_factura."], ADJUNTO: [".(int)$codigo."]",
            "", (int)$codigo_factura, (int)$codigo, 0, 0, 0, (float)$traza_total, 0, 0, "LECTURA", $traza_numero, "", "");
        log_dual("Trazabilidad: evento de lectura registrado (".$traza_camino.")\n");
        }
    }

// ----------------------------------------------------------------------------
// FIN
// ----------------------------------------------------------------------------
log_dual("\n=== FIN ===\n");
log_dual("Tiempo total: ".number_format($tiempo_total, 2)." s\n");
log_dual("\nLog guardado en: ".$archivo_log."\n");
log_dual("\n--- JSON DEFINITIVO ---\n");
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
        // #100 (parte 2): la sigla del octavo es siempre EB. Si la lectura
        // trae OB (el nombre viejo), se guarda EB; vale lo mismo (0.125).
        // PARA VOLVER ATRAS: restaurar este archivo desde respaldos_100/.
        if(is_string($tipo_caja) && strtoupper(trim($tipo_caja)) == "OB")
            $tipo_caja = "EB";
        $contenido   = isset($cajas[$i]["CONTENIDO"])   ? $cajas[$i]["CONTENIDO"]   : array();
        $total_lin   = count($contenido);
        // #088 (5b): si la caja viene de la lectura con el texto ordenado y
        // el PDF la trae como rango ("4-11"), sus lineas guardan cuantas
        // cajas son (CAMPOE4 = 8) y el rango (CAMPOC4 = "4-11"). Sin eso, el
        // INSERT es el de siempre.
        $cajas_rango = (!empty($GLOBALS["texto_ordenado_usado"]) && isset($cajas[$i]["CAJAS_RANGO"]) && (int)$cajas[$i]["CAJAS_RANGO"] > 1) ? (int)$cajas[$i]["CAJAS_RANGO"] : 0;
        $texto_rango = ($cajas_rango > 0 && isset($cajas[$i]["RANGO"])) ? (string)$cajas[$i]["RANGO"] : "";
        // #090 c2: la unica excepcion a "el rango solo se graba con texto
        // ordenado": la caja que quedo con rango por la regla de las cajas
        // multiples (RANGO_ORIGEN = "CAJAS_MULTIPLES"), con la misma validacion
        // de siempre (rango_guardado_caja_dsft).
        if($cajas_rango == 0 && isset($cajas[$i]["RANGO_ORIGEN"]) && $cajas[$i]["RANGO_ORIGEN"] === "CAJAS_MULTIPLES" && function_exists("rango_guardado_caja_dsft"))
            {
            $rango_multiple = rango_guardado_caja_dsft($cajas[$i]);
            if($rango_multiple !== null)
                {
                $cajas_rango = (int)$rango_multiple["CAJAS"];
                $texto_rango = (string)$rango_multiple["RANGO"];
                }
            }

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

            // #088 (5b): la misma linea, mas los dos campos del rango.
            if($cajas_rango > 0)
                {
                $sql = "INSERT INTO detalle_factura_finca (
                    CODIGO, ESTADO, CODIGOFACTURAFINCA, NUMEROCAJA, TIPOCAJA, INDICELINEA,
                    PRODUCTO, VARIEDAD, LARGO, GRADO,
                    TALLOSPORRAMO, RAMOS, TALLOSTOTAL,
                    PRECIOUNITARIO, PRECIOTOTAL, ALERTA,
                    CODIGOUSUARIOREGISTRA, FECHAREGISTRO,
                    CAMPOE4, CAMPOC4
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
                    0, NOW(),
                    ".sql_numero($cajas_rango).",
                    ".sql_string($texto_rango)."
                )";
                }

            $r = mysqli_query($link, $sql);
            if($r)
                $lineas_ok++;
            else
                log_dual("ERROR INSERT detalle linea ".$indice_linea.": ".mysqli_error($link)."\n");

            // #090 c1: la linea que corrigio la segunda lectura guarda su
            // rastro en OBSERVACIONES. Va en un UPDATE aparte, despues del
            // INSERT de siempre: si la columna no existiera o el texto no
            // entrara, la linea ya esta grabada y solo se avisa en el log (el
            // rastro queda igual en el JSON definitivo).
            if($r && !empty($GLOBALS["segunda_lectura_corregidas"]) && isset($L["OBSERVACIONES"]) && is_string($L["OBSERVACIONES"]) && strpos($L["OBSERVACIONES"], "Corregido por segunda lectura:") !== false)
                {
                $error_previo_rastro = error_get_last();
                $rastro_guardado     = false;
                try
                    {
                    $rastro_guardado = @mysqli_query($link, "UPDATE detalle_factura_finca SET OBSERVACIONES = ".sql_string(rastro_recortado_dsft($L["OBSERVACIONES"]))." WHERE CODIGO = ".(int)mysqli_insert_id($link));
                    }
                catch(Exception $error_rastro)
                    {
                    $rastro_guardado = false;
                    }
                catch(Throwable $error_rastro)
                    {
                    $rastro_guardado = false;
                    }
                if(!$rastro_guardado)
                    log_dual("AVISO: no se pudo guardar en OBSERVACIONES el rastro de la línea ".$indice_linea." (queda en el JSON definitivo): ".$L["OBSERVACIONES"]."\n");
                if($error_previo_rastro === null && error_get_last() !== null && function_exists("error_clear_last"))
                    error_clear_last();
                }

            // #090 c2: lo mismo con el rastro de los ramos corregidos por las
            // cajas multiples ("Ramos corregidos: 16 -> 64 ..."): UPDATE aparte,
            // y si no se puede, la linea ya esta grabada y se avisa en el log.
            if($r && !empty($GLOBALS["cajas_multiples_corregidas"]) && isset($L["OBSERVACIONES"]) && is_string($L["OBSERVACIONES"]) && strpos($L["OBSERVACIONES"], "Ramos corregidos:") !== false && strpos($L["OBSERVACIONES"], "Corregido por segunda lectura:") === false)
                {
                $error_previo_rastro = error_get_last();
                $rastro_guardado     = false;
                try
                    {
                    $rastro_guardado = @mysqli_query($link, "UPDATE detalle_factura_finca SET OBSERVACIONES = ".sql_string(rastro_recortado_dsft($L["OBSERVACIONES"]))." WHERE CODIGO = ".(int)mysqli_insert_id($link));
                    }
                catch(Exception $error_rastro)
                    {
                    $rastro_guardado = false;
                    }
                catch(Throwable $error_rastro)
                    {
                    $rastro_guardado = false;
                    }
                if(!$rastro_guardado)
                    log_dual("AVISO: no se pudo guardar en OBSERVACIONES el rastro de la línea ".$indice_linea." (queda en el JSON definitivo): ".$L["OBSERVACIONES"]."\n");
                if($error_previo_rastro === null && error_get_last() !== null && function_exists("error_clear_last"))
                    error_clear_last();
                }

            // #094: lo mismo con los rastros de las reglas para facturas sin
            // rejilla ("Se quito un renglon de resumen repetido del PDF.",
            // "Ramos corregidos: ..."): UPDATE aparte, y si no se puede, la
            // linea ya esta grabada y se avisa en el log. No se repite si
            // alguno de los dos bloques de arriba ya lo guardo.
            if($r && !empty($GLOBALS["reglas_sin_rejilla_observaciones"]) && isset($L["OBSERVACIONES"]) && is_string($L["OBSERVACIONES"]) && function_exists("observacion_sin_rejilla_dsft") && observacion_sin_rejilla_dsft($L["OBSERVACIONES"])
                && !(!empty($GLOBALS["segunda_lectura_corregidas"]) && strpos($L["OBSERVACIONES"], "Corregido por segunda lectura:") !== false)
                && !(!empty($GLOBALS["cajas_multiples_corregidas"]) && strpos($L["OBSERVACIONES"], "Ramos corregidos:") !== false && strpos($L["OBSERVACIONES"], "Corregido por segunda lectura:") === false))
                {
                $error_previo_rastro = error_get_last();
                $rastro_guardado     = false;
                try
                    {
                    $rastro_guardado = @mysqli_query($link, "UPDATE detalle_factura_finca SET OBSERVACIONES = ".sql_string(rastro_recortado_dsft($L["OBSERVACIONES"]))." WHERE CODIGO = ".(int)mysqli_insert_id($link));
                    }
                catch(Exception $error_rastro)
                    {
                    $rastro_guardado = false;
                    }
                catch(Throwable $error_rastro)
                    {
                    $rastro_guardado = false;
                    }
                if(!$rastro_guardado)
                    log_dual("AVISO: no se pudo guardar en OBSERVACIONES el rastro de la línea ".$indice_linea." (queda en el JSON definitivo): ".$L["OBSERVACIONES"]."\n");
                if($error_previo_rastro === null && error_get_last() !== null && function_exists("error_clear_last"))
                    error_clear_last();
                }
            }
        }

    return $lineas_ok;
    } 
