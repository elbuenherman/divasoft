<?php
// Sesion obligatoria (401 sin sesion) y libera el bloqueo de la sesion: la
// lectura puede tardar minutos y no debe frenar las otras pestanas.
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
//  prueba_ia_modelos.php  (21 dic 2026)
//  PRUEBA de lectura de una factura PDF con distintos modelos de IA.
//  - NO graba nada en la base de datos (solo SELECT).
//  - NO lo usa el sistema: ni el cron ni los CLI de procesar lo llaman.
//  - Usa el MISMO prompt de produccion: lo lee como texto desde
//    procesa_factura_final_cli_haiku55.php (sin incluirlo ni ejecutarlo).
//  - Cada lectura es una llamada real y pagada a la API.
//
//  Uso:  prueba_ia_modelos.php?codigo=9638              (elige el modelo)
//        prueba_ia_modelos.php?codigo=9638&modelo=haiku55&esfuerzo=high
//        prueba_ia_modelos.php?codigo=9638&modelo=glm5v
//        prueba_ia_modelos.php?codigo=9638&modelo=glmv&id=glm-5.3-flash
//  codigo = CODIGO del adjunto (archivo_correo), el mismo de ver_adjunto.php.
//  La lectura corre aparte (CLI en segundo plano, como el boton de procesar)
//  para que el servidor no la corte; la pagina espera y luego la muestra.
//  Gemini y OpenAI: &modelo=gemini&id=gemini-...  /  &modelo=openai&id=gpt-...
//  ref=ia  compara contra la lectura original de la IA en vez del detalle.
// ============================================================================

ini_set("display_errors", "1");
error_reporting(E_ALL);
set_time_limit(600);
ini_set("memory_limit", "512M");
ini_set("serialize_precision", "14");
ini_set("precision", "14");

$ruta_anthropic = "/home/u154-6g3keph3vtcn/credenciales_claude/api_key.txt";
$ruta_zai       = "/home/u154-6g3keph3vtcn/credenciales_zai/api_key.txt";
$ruta_gemini    = "/home/u154-6g3keph3vtcn/credenciales_gemini/api_key.txt";
$ruta_openai    = "/home/u154-6g3keph3vtcn/credenciales_openai/api_key.txt";
$ruta_xai       = "/home/u154-6g3keph3vtcn/credenciales_xai/api_key.txt";
$ruta_deepseek  = "/home/u154-6g3keph3vtcn/credenciales_deepseek/api_key.txt";
$ruta_qwen      = "/home/u154-6g3keph3vtcn/credenciales_qwen/api_key.txt";
// Qwen (Alibaba Model Studio, Singapur). Si la consola de Alibaba da una direccion propia
// del espacio de trabajo, se guarda en credenciales_qwen/base_url.txt y se usa esa.
$ruta_qwen_url  = "/home/u154-6g3keph3vtcn/credenciales_qwen/base_url.txt";
$url_qwen       = "https://dashscope-intl.aliyuncs.com/compatible-mode/v1";
$url_deepseek   = "https://api.deepseek.com";
$archivo_prompt = __DIR__."/procesa_factura_final_cli_haiku55.php";
$archivo_prompt_45 = __DIR__."/procesa_factura_final_cli_haiku.php";
$instruccion_solo_json = "Responde únicamente con el objeto JSON de la estructura indicada: empieza con { y termina con }, sin texto antes ni después y sin markdown.";

// Modelos de la prueba. tipo: anthropic, gemini y openai (PDF directo),
// zai_vision (PDF a imagenes), zai_ocr (GLM-OCR + formateador de texto). Precios en USD por
// millon de tokens (entrada, salida); null = precio no cargado.
// Gemini 3.6/3.8 Flash: 0.75 / 3.75 hasta el 31 dic 2026; desde el 1 ene 2027, 1.50 / 7.50.
$modelos_prueba = array(
    "haiku45"  => array("nombre" => "Haiku 4.5 (el actual)",      "tipo" => "anthropic",  "id" => "claude-haiku-4-5-20251001", "entrada" => 1.00, "salida" => 5.00),
    // Mismo modelo, pero con el TEXTO que trae el PDF por dentro (con su alineacion), no solo la imagen.
    "haiku45t"  => array("nombre" => "Haiku 4.5 con texto ordenado del PDF (sin imagen)", "tipo" => "anthropic", "id" => "claude-haiku-4-5-20251001", "entrada" => 1.00, "salida" => 5.00, "texto_pdf" => "solo"),
    "haiku45pt" => array("nombre" => "Haiku 4.5 con PDF + texto ordenado",        "tipo" => "anthropic", "id" => "claude-haiku-4-5-20251001", "entrada" => 1.00, "salida" => 5.00, "texto_pdf" => "ambos"),
    "haiku55t"  => array("nombre" => "Haiku 5.5 con texto ordenado del PDF (sin imagen)", "tipo" => "anthropic", "id" => "claude-haiku-5-5", "entrada" => 0.10, "salida" => 0.50, "texto_pdf" => "solo"),
    "haiku55pt" => array("nombre" => "Haiku 5.5 con PDF + texto ordenado",        "tipo" => "anthropic", "id" => "claude-haiku-5-5", "entrada" => 0.10, "salida" => 0.50, "texto_pdf" => "ambos"),
    "haiku55"  => array("nombre" => "Haiku 5.5",                  "tipo" => "anthropic",  "id" => "claude-haiku-5-5", "entrada" => 0.10, "salida" => 0.50),
    "glm46v"   => array("nombre" => "GLM-4.6V (visión)",          "tipo" => "zai_vision", "id" => "glm-4.6v",         "entrada" => 0.30, "salida" => 0.90),
    "glm5v"    => array("nombre" => "GLM-5V-Turbo (visión)",      "tipo" => "zai_vision", "id" => "glm-5v-turbo",     "entrada" => 1.20, "salida" => 4.00),
    "glm53f"   => array("nombre" => "GLM-5.3-Flash (visión)",     "tipo" => "zai_vision", "id" => "glm-5.3-flash",    "entrada" => null, "salida" => null),
    "glmocr47" => array("nombre" => "GLM-OCR + GLM-4.7",          "tipo" => "zai_ocr",    "id" => "glm-4.7",          "entrada" => 0.40, "salida" => 1.75),
    "glmv"     => array("nombre" => "Otro GLM con visión (&id=)", "tipo" => "zai_vision", "id" => "",                 "entrada" => null, "salida" => null),
    "gem35fl"  => array("nombre" => "Gemini 3.5 Flash-Lite",      "tipo" => "gemini",     "id" => "gemini-3.5-flash-lite", "entrada" => null, "salida" => null),
    "gem36f"   => array("nombre" => "Gemini 3.6 Flash",           "tipo" => "gemini",     "id" => "gemini-3.6-flash",  "entrada" => 0.75, "salida" => 3.75),
    "gem38f"   => array("nombre" => "Gemini 3.8 Flash",           "tipo" => "gemini",     "id" => "gemini-3.8-flash",  "entrada" => 0.75, "salida" => 3.75),
    "gemini"   => array("nombre" => "Otro Gemini (&id=)",         "tipo" => "gemini",     "id" => "",                 "entrada" => null, "salida" => null),
    "gpt54n"   => array("nombre" => "GPT-5.4 nano",               "tipo" => "openai",     "id" => "gpt-5.4-nano",     "entrada" => 0.20, "salida" => 1.25),
    "gpt54m"   => array("nombre" => "GPT-5.4 mini",               "tipo" => "openai",     "id" => "gpt-5.4-mini",     "entrada" => 0.75, "salida" => 4.50),
    "grok47"   => array("nombre" => "Grok 4.7 (visión)",          "tipo" => "xai_vision", "id" => "grok-4.7",         "entrada" => 2.00, "salida" => 6.00),
    "openai"   => array("nombre" => "Otro OpenAI (&id=)",         "tipo" => "openai",     "id" => "",                 "entrada" => null, "salida" => null),
    // DeepSeek: precio de horario pico (fuera de pico cuesta la mitad). OCR: 0.225 por 1000 paginas.
    "dsflash"  => array("nombre" => "DeepSeek Flash (visión)",    "tipo" => "ds_vision",  "id" => "deepseek-flash",   "entrada" => 0.30, "salida" => 1.20),
    "dsocr"    => array("nombre" => "DeepSeek OCR + DeepSeek Flash", "tipo" => "ds_ocr",  "id" => "deepseek-flash",   "entrada" => 0.30, "salida" => 1.20),
    "dsflashsp" => array("nombre" => "DeepSeek Flash sin pensar (visión)", "tipo" => "ds_vision", "id" => "deepseek-flash", "entrada" => 0.30, "salida" => 1.20, "sin_pensar" => true),
    "dsocrsp"  => array("nombre" => "DeepSeek OCR + DeepSeek Flash sin pensar", "tipo" => "ds_ocr", "id" => "deepseek-flash", "entrada" => 0.30, "salida" => 1.20, "sin_pensar" => true),
    "deepseek" => array("nombre" => "Otro DeepSeek (&id=)",       "tipo" => "ds_vision",  "id" => "",                 "entrada" => null, "salida" => null),
    // Qwen: precios de lista de diciembre 2026 (aproximados). Qwen3.5 OCR: precio no cargado.
    "qwen38f"  => array("nombre" => "Qwen3.8 Flash (visión)",     "tipo" => "qwen_vision", "id" => "qwen3.8-flash",   "entrada" => 0.16, "salida" => 0.47),
    "qwen37p"  => array("nombre" => "Qwen3.7 Plus (visión)",      "tipo" => "qwen_vision", "id" => "qwen3.7-plus",    "entrada" => 0.32, "salida" => 1.28),
    "qwenocr"  => array("nombre" => "Qwen3.5 OCR + Qwen3.8 Flash", "tipo" => "qwen_ocr",  "id" => "qwen3.8-flash",    "entrada" => null, "salida" => null),
    "qwen"     => array("nombre" => "Otro Qwen (&id=)",           "tipo" => "qwen_vision", "id" => "",                "entrada" => null, "salida" => null)
    );

// ----------------------------------------------------------------------------
// #106: ADJUNTOS VIEJOS EN EL DISCO DEL SERVIDOR. Si el archivo ya no esta en
// la base, se lee del disco: la carpeta sale del parametro general 13 (VALOR2)
// y la ruta de archivo_correo.RUTA, y se comprueba contra el md5 de su nombre,
// igual que contenido_adjunto_dsft() de funciones_v2.php. (Esta pagina no puede
// incluir funciones_v2.php: repite diez de sus funciones.) Devuelve el archivo
// o "" y deja el motivo en $GLOBALS["error_adjunto_prueba_dsft"].
function contenido_adjunto_prueba_dsft($conexion, $codigo, $contenido_base)
    {
    $GLOBALS["error_adjunto_prueba_dsft"] = "";
    if($contenido_base !== null && (string)$contenido_base != "")
        return $contenido_base;
    $resultado = @mysqli_query($conexion, "SELECT RUTA AS RUTA, NOMBREARCHIVO AS NOMBREARCHIVO FROM archivo_correo WHERE CODIGO = ".(int)$codigo);
    if(!$resultado || mysqli_num_rows($resultado) == 0)
        return "";
    $fila = mysqli_fetch_assoc($resultado);
    $ruta = trim((string)$fila["RUTA"]);
    $partes = array();
    if(!preg_match('/^[0-9]{4}\/[0-9]{2}\/[0-9]+_([a-f0-9]{32})_[0-9]{8}\.bin$/', $ruta, $partes))
        return "";
    $carpeta = "";
    $resultado_carpeta = @mysqli_query($conexion, "SELECT VALOR2 AS VALOR2 FROM parametros_generales WHERE CODIGO = 13");
    if($resultado_carpeta && mysqli_num_rows($resultado_carpeta) > 0)
        {
        $fila_carpeta = mysqli_fetch_assoc($resultado_carpeta);
        $carpeta = rtrim(trim((string)$fila_carpeta["VALOR2"]), "/");
        }
    $contenido = ($carpeta == "") ? false : @file_get_contents($carpeta."/".$ruta);
    if($contenido === false || md5($contenido) !== $partes[1])
        {
        $GLOBALS["error_adjunto_prueba_dsft"] = "El archivo ya no está en el disco del servidor: ".(string)$fila["NOMBREARCHIVO"]." (adjunto ".(int)$codigo.")";
        return "";
        }
    return $contenido;
    }

function esc_dsft($texto)
    {
    return htmlspecialchars((string)$texto, ENT_QUOTES, "UTF-8");
    }

function numero_dsft($valor, $decimales)
    {
    if($valor === null || $valor === "" || !is_numeric($valor))
        return ($valor === null || $valor === "") ? "" : esc_dsft($valor);
    return number_format((float)$valor, $decimales, ".", ",");
    }

// Prompt de produccion, leido como texto del archivo del 5.5.
function lee_prompt_produccion_dsft($archivo)
    {
    if(!file_exists($archivo))
        return "";
    $contenido = (string)file_get_contents($archivo);
    $marca     = "\$PROMPT_GRANDE = <<<'PROMPT'";
    $inicio    = strpos($contenido, $marca);
    if($inicio === false)
        return "";
    $inicio = strpos($contenido, "\n", $inicio);
    $fin    = strpos($contenido, "\nPROMPT;", $inicio);
    if($inicio === false || $fin === false)
        return "";
    return substr($contenido, $inicio + 1, $fin - $inicio - 1);
    }

// Primer objeto JSON de un texto (quita fences; tolera texto alrededor).
function extraer_json_dsft($texto)
    {
    $texto = trim((string)$texto);
    $texto = preg_replace('/^```(?:json)?\s*/', '', $texto);
    $texto = preg_replace('/\s*```\s*$/', '', $texto);
    $inicio = strpos($texto, "{");
    $fin    = strrpos($texto, "}");
    if($inicio === false || $fin === false || $fin < $inicio)
        return null;
    $json = json_decode(substr($texto, $inicio, $fin - $inicio + 1), true);
    return is_array($json) ? $json : null;
    }

function post_json_dsft($url, $cabeceras, $cuerpo, $timeout)
    {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $cabeceras);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpo));
    $inicio    = microtime(true);
    $respuesta = curl_exec($ch);
    $http      = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error     = curl_error($ch);
    curl_close($ch);
    return array(
        "http"      => $http,
        "error"     => $error,
        "respuesta" => (string)$respuesta,
        "datos"     => json_decode((string)$respuesta, true),
        "tiempo"    => round(microtime(true) - $inicio, 1)
        );
    }

// Resultado comun de una lectura.
function resultado_vacio_dsft()
    {
    return array("ok" => false, "error" => "", "texto" => "", "json" => null, "tiempo" => 0, "tokens_entrada" => 0,
                 "tokens_salida" => 0, "costo" => null, "fin" => "", "pasos" => array(), "crudo" => "");
    }

// --- Anthropic: PDF directo, una sola lectura -------------------------------
// ============================================================================
//  Texto ORDENADO del PDF: usa la posicion exacta de cada texto (Ghostscript
//  txtwrite, TextFormat=1) para decidir POR CALCULO en que columna de medida
//  (30, 40, 50...) cae cada cantidad. No interviene ninguna IA.
// ============================================================================

// Convierte la salida de Ghostscript en paginas -> renglones -> tramos (cada tramo con sus letras y posiciones).
function paginas_posiciones_dsft($xml)
    {
    $paginas = array();
    $partes  = explode("<page>", $xml);
    $total   = count($partes);
    for($p=2; $p<=$total; $p++)
        {
        $tramos = array();
        if(preg_match_all('/<span bbox="(-?\d+) (-?\d+) (-?\d+) (-?\d+)"[^>]*>(.*?)<\/span>/s', $partes[$p-1], $m, PREG_SET_ORDER))
            {
            $total_tramos = count($m);
            for($i=1; $i<=$total_tramos; $i++)
                {
                $letras = array();
                $texto  = "";
                if(preg_match_all('/<char bbox="(-?\d+) -?\d+ (-?\d+) -?\d+" c="([^"]*)"\/>/', $m[$i-1][5], $c, PREG_SET_ORDER))
                    {
                    $total_letras = count($c);
                    for($j=1; $j<=$total_letras; $j++)
                        {
                        $letra    = html_entity_decode($c[$j-1][3], ENT_QUOTES | ENT_HTML5, "UTF-8");
                        $letras[] = array("a" => (int)$c[$j-1][1], "b" => (int)$c[$j-1][2], "c" => $letra);
                        $texto   .= $letra;
                        }
                    }
                if(trim($texto) != "")
                    {
                    $nuevo = array("a" => (int)$m[$i-1][1], "y" => (int)$m[$i-1][2], "b" => (int)$m[$i-1][3], "texto" => trim(preg_replace('/\s+/', ' ', $texto)), "letras" => $letras);
                    // Algunos reportes dibujan el mismo texto dos veces en el mismo lugar (efecto negrita): se deja uno solo.
                    $repetido = false;
                    $ya       = count($tramos);
                    for($k=$ya; $k>=1 && $k>$ya-40 && !$repetido; $k--)
                        if($tramos[$k-1]["texto"] == $nuevo["texto"] && abs($tramos[$k-1]["a"] - $nuevo["a"]) <= 1 && abs($tramos[$k-1]["y"] - $nuevo["y"]) <= 1)
                            $repetido = true;
                    if(!$repetido)
                        $tramos[] = $nuevo;
                    }
                }
            }
        // Renglones: tramos con la misma altura (tolerancia de 3 puntos), de arriba abajo.
        usort($tramos, function($x, $y) { return ($x["y"] == $y["y"]) ? ($x["a"] - $y["a"]) : ($x["y"] - $y["y"]); });
        $renglones    = array();
        $total_tramos = count($tramos);
        for($i=1; $i<=$total_tramos; $i++)
            {
            $ultimo = count($renglones);
            if($ultimo > 0 && abs($tramos[$i-1]["y"] - $renglones[$ultimo-1]["y"]) <= 3)
                $renglones[$ultimo-1]["tramos"][] = $tramos[$i-1];
            else
                $renglones[] = array("y" => $tramos[$i-1]["y"], "tramos" => array($tramos[$i-1]));
            }
        $total_renglones = count($renglones);
        for($i=1; $i<=$total_renglones; $i++)
            usort($renglones[$i-1]["tramos"], function($x, $y) { return $x["a"] - $y["a"]; });
        $paginas[] = $renglones;
        }
    return $paginas;
    }

// Numeros enteros de un tramo, cada uno con su posicion (a = borde izquierdo, b = borde derecho).
function numeros_tramo_dsft($tramo)
    {
    $numeros = array();
    $actual  = null;
    $letras  = $tramo["letras"];
    $total   = count($letras);
    for($i=1; $i<=$total; $i++)
        {
        $l = $letras[$i-1];
        if(ctype_digit($l["c"]))
            {
            if($actual === null)
                $actual = array("a" => $l["a"], "b" => $l["b"], "t" => $l["c"]);
            else
                {
                $actual["b"]  = $l["b"];
                $actual["t"] .= $l["c"];
                }
            }
        else if($actual !== null)
            {
            $numeros[] = $actual;
            $actual    = null;
            }
        }
    if($actual !== null)
        $numeros[] = $actual;
    return $numeros;
    }

// Digitos seguidos de un tramo, cada grupo con la posicion de CADA digito (para poder partirlo).
function grupos_digitos_dsft($tramo)
    {
    $grupos = array();
    $actual = array();
    $letras = $tramo["letras"];
    $total  = count($letras);
    for($i=1; $i<=$total; $i++)
        {
        if(ctype_digit($letras[$i-1]["c"]))
            $actual[] = $letras[$i-1];
        else if(count($actual) > 0)
            {
            $grupos[] = $actual;
            $actual   = array();
            }
        }
    if(count($actual) > 0)
        $grupos[] = $actual;
    return $grupos;
    }

// Busca en un renglon el encabezado de medidas: 4 o mas numeros seguidos que suben de 10 en 10 o de 5 en 5 (30 35 40 50 60...).
// Si varias medidas vienen pegadas ("100110120130"), las separa siguiendo la serie.
function encabezado_medidas_dsft($renglon)
    {
    $numeros = array();
    $total   = count($renglon["tramos"]);
    for($i=1; $i<=$total; $i++)
        {
        $grupos  = grupos_digitos_dsft($renglon["tramos"][$i-1]);
        $cuantos = count($grupos);
        for($g=1; $g<=$cuantos; $g++)
            {
            $digitos = $grupos[$g-1];
            $largo   = count($digitos);
            $desde   = 0;
            while($desde < $largo)
                {
                // Lo que se espera a continuacion: la medida anterior + 5 o + 10.
                $ultimo    = count($numeros);
                $esperado5 = ($ultimo > 0) ? (string)((int)$numeros[$ultimo-1]["t"] + 5) : "";
                $esperado  = ($ultimo > 0) ? (string)((int)$numeros[$ultimo-1]["t"] + 10) : "";
                $resto     = "";
                for($d=$desde; $d<$largo; $d++)
                    $resto .= $digitos[$d]["c"];
                $toma = $largo - $desde;
                if($largo - $desde > 3)
                    {
                    if($esperado5 != "" && strpos($resto, $esperado5) === 0)
                        $toma = strlen($esperado5);
                    else if($esperado != "" && strpos($resto, $esperado) === 0)
                        $toma = strlen($esperado);
                    else
                        $toma = ((int)substr($resto, 0, 3) <= 200 && (int)substr($resto, 0, 3) >= 100) ? 3 : 2;
                    }
                $texto = substr($resto, 0, $toma);
                $numeros[] = array("a" => $digitos[$desde]["a"], "b" => $digitos[$desde+$toma-1]["b"], "t" => $texto);
                $desde += $toma;
                }
            }
        }
    $mejor  = array();
    $serie  = array();
    $total  = count($numeros);
    for($i=1; $i<=$total; $i++)
        {
        $valor  = (int)$numeros[$i-1]["t"];
        $sirve  = ($valor >= 20 && $valor <= 200 && $valor % 5 == 0);
        $ultimo = count($serie);
        if($sirve && $ultimo > 0 && ($valor == $serie[$ultimo-1]["cm"] + 10 || $valor == $serie[$ultimo-1]["cm"] + 5))
            $serie[] = array("cm" => $valor, "a" => $numeros[$i-1]["a"], "b" => $numeros[$i-1]["b"]);
        else
            $serie = $sirve ? array(array("cm" => $valor, "a" => $numeros[$i-1]["a"], "b" => $numeros[$i-1]["b"])) : array();
        if(count($serie) > count($mejor))
            $mejor = $serie;
        }
    return (count($mejor) >= 4) ? $mejor : null;
    }

function ancla_dsft($caja, $modo)
    {
    if($modo == "izquierda")
        return (float)$caja["a"];
    if($modo == "derecha")
        return (float)$caja["b"];
    return ($caja["a"] + $caja["b"]) / 2.0;
    }

function mediana_dsft($valores)
    {
    sort($valores);
    $total = count($valores);
    if($total == 0)
        return 0.0;
    return ($total % 2 == 1) ? (float)$valores[($total - 1) / 2] : ($valores[$total / 2 - 1] + $valores[$total / 2]) / 2.0;
    }

// Columna mas cercana a una cantidad, segun el modo de alineacion y el corrimiento habitual.
function columna_cercana_dsft($numero, $columnas, $modo, $corrimiento)
    {
    $mejor  = -1;
    $menor  = 0.0;
    $total  = count($columnas);
    for($i=1; $i<=$total; $i++)
        {
        $distancia = ancla_dsft($numero, $modo) - $corrimiento - ancla_dsft($columnas[$i-1], $modo);
        if($mejor < 0 || abs($distancia) < abs($menor))
            {
            $mejor = $i - 1;
            $menor = $distancia;
            }
        }
    return array("indice" => $mejor, "distancia" => $menor);
    }

// Arma el texto ordenado de todo el PDF. $notas recibe un resumen de lo que se calculo.
function texto_ordenado_pdf_dsft($xml, &$notas)
    {
    $notas   = array();
    $paginas = paginas_posiciones_dsft($xml);
    $total_paginas = count($paginas);
    if($total_paginas == 0)
        return "";

    // 1) Encabezado de medidas de cada pagina (si una pagina no lo trae, vale el de la anterior).
    $rejillas = array();
    $anterior = null;
    for($p=1; $p<=$total_paginas; $p++)
        {
        $rejilla = null;
        $total_renglones = count($paginas[$p-1]);
        for($i=1; $i<=$total_renglones && $rejilla === null; $i++)
            {
            $columnas = encabezado_medidas_dsft($paginas[$p-1][$i-1]);
            if($columnas !== null)
                $rejilla = array("columnas" => $columnas, "renglon" => $i - 1, "propia" => true);
            }
        if($rejilla === null && $anterior !== null)
            $rejilla = array("columnas" => $anterior["columnas"], "renglon" => -1, "propia" => false);
        $rejillas[] = $rejilla;
        if($rejilla !== null)
            $anterior = $rejilla;
        }

    // 2) Cantidades candidatas: tramos solo con enteros, debajo del encabezado y dentro del ancho de la rejilla.
    $candidatas = array();
    for($p=1; $p<=$total_paginas; $p++)
        {
        if($rejillas[$p-1] === null)
            continue;
        $columnas = $rejillas[$p-1]["columnas"];
        $cuantas  = count($columnas);
        $paso     = ($columnas[$cuantas-1]["b"] - $columnas[0]["b"]) / (float)($cuantas - 1);
        $desde    = $columnas[0]["a"] - $paso;
        $hasta    = $columnas[$cuantas-1]["b"] + $paso;
        $total_renglones = count($paginas[$p-1]);
        for($i=$rejillas[$p-1]["renglon"]+2; $i<=$total_renglones; $i++)
            {
            $total_tramos = count($paginas[$p-1][$i-1]["tramos"]);
            for($t=1; $t<=$total_tramos; $t++)
                {
                $tramo = $paginas[$p-1][$i-1]["tramos"][$t-1];
                if(!preg_match('/^[0-9 ]+$/', $tramo["texto"]) || $tramo["a"] < $desde || $tramo["b"] > $hasta)
                    continue;
                $numeros = numeros_tramo_dsft($tramo);
                $cuantos = count($numeros);
                for($n=1; $n<=$cuantos; $n++)
                    if((int)$numeros[$n-1]["t"] > 0)
                        $candidatas[] = array("p" => $p - 1, "i" => $i - 1, "t" => $t - 1, "n" => $n - 1, "a" => $numeros[$n-1]["a"], "b" => $numeros[$n-1]["b"], "valor" => $numeros[$n-1]["t"], "paso" => $paso);
                }
            }
        }

    // 3) Como estan alineados los numeros (izquierda, centro o derecha): el modo en que todos quedan
    //    a la misma distancia de su encabezado. Esa distancia habitual es el "corrimiento".
    $modos    = array("derecha", "centro", "izquierda");
    $modo     = "derecha";
    $corrimiento = 0.0;
    $menor_desorden = -1.0;
    $total_candidatas = count($candidatas);
    for($k=1; $k<=3 && $total_candidatas > 0; $k++)
        {
        $distancias = array();
        for($c=1; $c<=$total_candidatas; $c++)
            {
            $cerca = columna_cercana_dsft($candidatas[$c-1], $rejillas[$candidatas[$c-1]["p"]]["columnas"], $modos[$k-1], 0.0);
            $distancias[] = $cerca["distancia"];
            }
        $mediana  = mediana_dsft($distancias);
        $desorden = 0.0;
        for($c=1; $c<=$total_candidatas; $c++)
            $desorden += abs($distancias[$c-1] - $mediana);
        if($menor_desorden < 0 || $desorden < $menor_desorden)
            {
            $menor_desorden = $desorden;
            $modo           = $modos[$k-1];
            $corrimiento    = $mediana;
            }
        }

    // 4) Medida de cada cantidad. Si queda a mas de un tercio de columna de donde deberia, se marca dudosa.
    $marcas  = array();
    $dudosas = 0;
    $dispersion = 0.0;
    $paso_menor = 0.0;
    for($c=1; $c<=$total_candidatas; $c++)
        {
        $cand     = $candidatas[$c-1];
        $columnas = $rejillas[$cand["p"]]["columnas"];
        $cerca    = columna_cercana_dsft($cand, $columnas, $modo, $corrimiento);
        if(abs($cerca["distancia"]) > $cand["paso"] * 0.5)
            continue;
        if(abs($cerca["distancia"]) > $dispersion)
            $dispersion = abs($cerca["distancia"]);
        if($paso_menor == 0.0 || $cand["paso"] < $paso_menor)
            $paso_menor = $cand["paso"];
        $dudosa = (abs($cerca["distancia"]) > $cand["paso"] / 3.0);
        if($dudosa)
            $dudosas++;
        $clave = $cand["p"]."_".$cand["i"]."_".$cand["t"];
        if(!isset($marcas[$clave]))
            $marcas[$clave] = array();
        $marcas[$clave][] = $columnas[$cerca["indice"]]["cm"]."cm=".$cand["valor"].($dudosa ? "?" : "");
        }

    // 5) Texto final: un renglon por renglon de la pagina, celdas separadas por " | ".
    $texto = "";
    $ubicadas = 0;
    for($p=1; $p<=$total_paginas; $p++)
        {
        $texto .= "=== PAGINA ".$p." ===\n";
        $total_renglones = count($paginas[$p-1]);
        for($i=1; $i<=$total_renglones; $i++)
            {
            $celdas       = array();
            $total_tramos = count($paginas[$p-1][$i-1]["tramos"]);
            for($t=1; $t<=$total_tramos; $t++)
                {
                $clave = ($p - 1)."_".($i - 1)."_".($t - 1);
                if(isset($marcas[$clave]))
                    {
                    $celdas[]  = implode(" ", $marcas[$clave]);
                    $ubicadas += count($marcas[$clave]);
                    }
                else
                    $celdas[] = $paginas[$p-1][$i-1]["tramos"][$t-1]["texto"];
                }
            $texto .= implode(" | ", $celdas)."\n";
            }
        $texto .= "\n";
        }
    $con_rejilla = 0;
    for($p=1; $p<=$total_paginas; $p++)
        if($rejillas[$p-1] !== null)
            $con_rejilla++;
    $notas[] = $total_paginas." página(s), ".$con_rejilla." con rejilla de medidas";
    if($con_rejilla > 0)
        $notas[] = $ubicadas." cantidades ubicadas por posición (alineación: ".$modo.", corrimiento ".round($corrimiento, 1)." pt), ".$dudosas." dudosas";
    // TOPE DE DESFASE: el control de la suma no revisa la columna. Si el corrimiento entre los numeros y su
    // encabezado pasa del 40 % del ancho de la columna, o los numeros no estan parejos (mas de 4 pt), no es confiable.
    if($con_rejilla > 0 && $ubicadas > 0 && $paso_menor > 0)
        {
        $porcentaje = abs($corrimiento) / $paso_menor * 100.0;
        $pasa       = ($porcentaje <= 40.0 && $dispersion <= 4.0 && $dudosas == 0);
        $notas[]    = "desfase ".round($porcentaje)." % del ancho de columna (".round($paso_menor, 1)." pt), dispersión ".round($dispersion, 1)." pt: ".($pasa ? "DESFASE OK" : "DESFASE FUERA DE TOPE");
        }
    return $texto;
    }

// Renglones de flor de la FACTURA ORIGINAL, sacados del texto ordenado del propio PDF (sin IA).
// Un renglon de flor = una sola cantidad con medida ("80cm=16") seguida de tallos, precio y total.
// Es la referencia contra la que se compara cada modelo. El rango de cajas "2-3" queda en la caja 2.
function lineas_factura_original_dsft($texto_ordenado)
    {
    $lineas    = array();
    $renglones = explode("\n", (string)$texto_ordenado);
    $total     = count($renglones);
    for($i=1; $i<=$total; $i++)
        {
        $celdas  = explode(" | ", trim($renglones[$i-1]));
        $cuantas = count($celdas);
        $marca   = -1;
        $marcas  = 0;
        for($c=1; $c<=$cuantas; $c++)
            if(preg_match('/^\d+cm=\d+\??$/', trim($celdas[$c-1])))
                {
                $marcas++;
                $marca = $c - 1;
                }
            else if(strpos($celdas[$c-1], "cm=") !== false)
                $marcas += 2;
        if($marcas != 1)
            continue;
        $numeros = array();
        // A veces dos numeros vecinos llegan en la misma celda ("0.30 1,440.00"): se separan por espacios.
        $sueltos = preg_split('/\s+/', trim(implode(" ", array_slice($celdas, $marca + 1))));
        $total_sueltos = count($sueltos);
        for($c=1; $c<=$total_sueltos; $c++)
            {
            $valor = str_replace(",", "", $sueltos[$c-1]);
            if(is_numeric($valor))
                $numeros[] = (float)$valor;
            }
        if(count($numeros) < 3)
            continue;
        preg_match('/^(\d+)cm=(\d+)/', trim($celdas[$marca]), $m);
        $caja     = null;
        $tipo     = null;
        $txr      = null;
        $variedad = "";
        for($c=1; $c<=$marca; $c++)
            {
            $celda = trim($celdas[$c-1]);
            if($c == 1 && preg_match('/^(\d+)(\s*-\s*\d+)?$/', $celda, $mc))
                $caja = (int)$mc[1];
            else if(preg_match('/^(\d+)\s*X$/i', $celda, $mx))
                $txr = (int)$mx[1];
            else if(preg_match('/^X$/i', $celda))
                continue;
            else if(preg_match('/^([FHQEO]B\d*|QUA|HALF|FULL|QUARTER)$/i', $celda))
                $tipo = strtoupper($celda);
            else if(preg_match('/^\d+$/', $celda))
                $txr = (int)$celda;
            else if(!preg_match('/^[\d.,]+$/', $celda))
                $variedad .= ($variedad == "" ? "" : " ").$celda;
            }
        if(preg_match('/^([FHQEO]B\d*|QUA)\s+(.+)$/', $variedad, $mt))
            {
            $tipo     = $mt[1];
            $variedad = $mt[2];
            }
        $cantidad = count($numeros);
        $lineas[] = array("CAJA" => $caja, "TIPO" => $tipo, "PRODUCTO" => null, "VARIEDAD" => $variedad, "LARGO" => (int)$m[1], "TXR" => $txr, "RAMOS" => (int)$m[2],
                          "TALLOS" => $numeros[$cantidad-3], "PRECIO" => $numeros[$cantidad-2], "TOTAL" => $numeros[$cantidad-1], "ALERTA" => null);
        }
    return $lineas;
    }

// Texto que el PDF trae por dentro, con su alineacion (cada cantidad queda bajo su columna).
// No es OCR: solo sirve si el PDF tiene texto real (no escaneado). Devuelve "" si no hay.
function texto_pdf_dsft($pdf, $codigo, &$herramienta)
    {
    $pdf_tmp = "/tmp/prueba_ia_".(int)$codigo."_".date("Ymd_His")."_".mt_rand(1000, 9999).".pdf";
    file_put_contents($pdf_tmp, $pdf);
    $texto       = "";
    $herramienta = "";
    // 1) Texto ordenado por posiciones (las medidas se deciden por calculo).
    $xml = (string)shell_exec("/bin/gs -q -dNOPAUSE -dBATCH -sDEVICE=txtwrite -dTextFormat=1 -sOutputFile=- ".escapeshellarg($pdf_tmp)." 2>/dev/null");
    if(strpos($xml, "<span") !== false)
        {
        if(!mb_check_encoding($xml, "UTF-8"))
            $xml = mb_convert_encoding($xml, "UTF-8", "ISO-8859-1");
        $notas = array();
        $texto = texto_ordenado_pdf_dsft($xml, $notas);
        $herramienta = "posiciones de Ghostscript; ".implode("; ", $notas);
        if(strpos($herramienta, "DESFASE FUERA DE TOPE") !== false)
            {
            // No es confiable: se devuelve el texto SIN las medidas calculadas (como si no hubiera rejilla).
            $texto       = preg_replace('/\b\d+cm=(\d+)\??/', '$1', $texto);
            $herramienta = str_replace("posiciones de Ghostscript", "posiciones de Ghostscript, MEDIDAS NO USADAS", $herramienta);
            }
        if(trim($texto) != "")
            {
            @unlink($pdf_tmp);
            return $texto;
            }
        }
    // 2) Si no se pudo, el texto simple de antes.
    $pdftotext   = trim((string)shell_exec("command -v pdftotext 2>/dev/null"));
    if($pdftotext != "")
        {
        $texto       = (string)shell_exec(escapeshellarg($pdftotext)." -layout ".escapeshellarg($pdf_tmp)." - 2>/dev/null");
        $herramienta = "pdftotext -layout";
        }
    if(trim($texto) == "")
        {
        $texto       = (string)shell_exec("/bin/gs -q -dNOPAUSE -dBATCH -sDEVICE=txtwrite -sOutputFile=- ".escapeshellarg($pdf_tmp)." 2>/dev/null");
        $herramienta = "Ghostscript txtwrite";
        }
    @unlink($pdf_tmp);
    if(trim($texto) == "")
        return "";
    if(!mb_check_encoding($texto, "UTF-8"))
        $texto = mb_convert_encoding($texto, "UTF-8", "ISO-8859-1");
    return $texto;
    }

function bloque_texto_pdf_dsft($texto_pdf)
    {
    return "TEXTO DEL PDF. Es el texto que el propio archivo trae por dentro (no es OCR), asi que los numeros son exactos: usalo como fuente principal. "
         . "Cada renglon del texto es un renglon de la pagina y las celdas van separadas por \" | \". "
         . "En las tablas con una columna por medida (30, 40, 50, 60, 70, 80, 90...), la cantidad de cada fila ya viene con su medida, calculada con la posicion exacta del numero en la pagina: "
         . "\"80cm=16\" significa 16 en la columna de 80 cm. Usa esa medida tal cual, sin cambiarla ni moverla a la columna vecina. "
         . "Si una cantidad trae un signo de pregunta (\"80cm=16?\"), la posicion era dudosa: usa esa medida y pon una ALERTA en esa linea. "
         . "Un renglon con varias cantidades con medida y sin variedad es la fila de totales por columna: no es una linea de la factura. "
         . "CADA RENGLON DE FLOR DEL TEXTO ES EXACTAMENTE UNA LINEA DEL JSON: no repitas, no repartas y no juntes renglones. "
         . "Si el numero de caja viene como rango (por ejemplo \"2-3\" o \"14-17\"), ese renglon sigue siendo UNA sola linea: va una sola vez, en la caja del PRIMER numero del rango (2 o 14), con sus ramos, tallos y total completos, tal como estan escritos; no crees lineas para las otras cajas del rango. "
         . "Varios renglones seguidos con el mismo numero o el mismo rango de caja van todos en esa misma caja. "
         . "Copia cada variedad letra por letra, sin corregir la ortografia (MONDIAL es MONDIAL). "
         . "Copia tallos, precio y total de cada renglon tal como estan: no los recalcules.\n\n"
         . "INICIO DEL TEXTO DEL PDF\n".$texto_pdf."\nFIN DEL TEXTO DEL PDF";
    }

function lee_con_anthropic_dsft($api_key, $modelo, $pdf, $prompt, $esfuerzo, $pensar, $codigo = 0)
    {
    global $instruccion_solo_json;
    $r = resultado_vacio_dsft();
    $modo_texto = isset($modelo["texto_pdf"]) ? $modelo["texto_pdf"] : "";
    $texto_pdf  = "";
    if($modo_texto != "")
        {
        $herramienta = "";
        $texto_pdf   = texto_pdf_dsft($pdf, $codigo, $herramienta);
        if($texto_pdf == "")
            {
            $r["error"] = "Este PDF no trae texto por dentro (es escaneado) o no se pudo extraer.";
            return $r;
            }
        $r["pasos"][]  = "Texto del PDF: ".number_format(strlen($texto_pdf))." caracteres (".$herramienta.")";
        $r["markdown"] = $texto_pdf;
        }
    $cuerpo = array(
        "model"         => $modelo["id"],
        "max_tokens"    => 64000,
        "output_config" => array("effort" => $esfuerzo),
        "thinking"      => array("type" => ($pensar ? "adaptive" : "disabled")),
        "messages"      => array(array("role" => "user", "content" => array(
            array("type" => "text", "text" => $prompt),
            array("type" => "document", "source" => array("type" => "base64", "media_type" => "application/pdf", "data" => base64_encode($pdf))),
            array("type" => "text", "text" => $instruccion_solo_json)
            )))
        );
    $es_45 = (strpos($modelo["id"], "claude-haiku-4-5") === 0);
    $con_texto = array();
    $con_texto[] = array("type" => "text", "text" => $prompt);
    if($modo_texto != "solo")
        $con_texto[] = array("type" => "document", "source" => array("type" => "base64", "media_type" => "application/pdf", "data" => base64_encode($pdf)));
    if($modo_texto != "")
        $con_texto[] = array("type" => "text", "text" => bloque_texto_pdf_dsft($texto_pdf));
    if(!$es_45)
        $con_texto[] = array("type" => "text", "text" => $instruccion_solo_json);
    if($modo_texto != "")
        $cuerpo["messages"][0]["content"] = $con_texto;
    if($es_45)
        $cuerpo = array(
            "model"       => $modelo["id"],
            "max_tokens"  => 32000,
            "temperature" => 0,
            "messages"    => array(
                array("role" => "user", "content" => array(
                    array("type" => "text", "text" => $prompt),
                    array("type" => "document", "source" => array("type" => "base64", "media_type" => "application/pdf", "data" => base64_encode($pdf)))
                    )),
                array("role" => "assistant", "content" => "{")
                )
            );
    if($es_45 && $modo_texto != "")
        $cuerpo["messages"][0]["content"] = $con_texto;
    $p = post_json_dsft("https://api.anthropic.com/v1/messages",
        array("x-api-key: ".$api_key, "anthropic-version: 2023-06-01", "content-type: application/json"), $cuerpo, 900);
    $r["tiempo"] = $p["tiempo"];
    $r["crudo"]  = $p["respuesta"];
    $r["pasos"][] = $modelo["id"].": ".$p["tiempo"]." s";
    if($p["error"] != "" || $p["http"] != 200 || !is_array($p["datos"]))
        {
        $r["error"] = error_api_dsft($p);
        return $r;
        }
    $datos   = $p["datos"];
    $bloques = (isset($datos["content"]) && is_array($datos["content"])) ? $datos["content"] : array();
    $total   = count($bloques);
    for($i=1; $i<=$total; $i++)
        if(isset($bloques[$i-1]["type"]) && $bloques[$i-1]["type"] == "text" && isset($bloques[$i-1]["text"]))
            $r["texto"] .= (string)$bloques[$i-1]["text"];
    if($es_45)
        $r["texto"] = "{".$r["texto"];
    $uso       = isset($datos["usage"]) ? $datos["usage"] : array();
    $entrada   = isset($uso["input_tokens"]) ? (int)$uso["input_tokens"] : 0;
    $escritura = isset($uso["cache_creation_input_tokens"]) ? (int)$uso["cache_creation_input_tokens"] : 0;
    $lectura   = isset($uso["cache_read_input_tokens"]) ? (int)$uso["cache_read_input_tokens"] : 0;
    $r["tokens_entrada"] = $entrada + $escritura + $lectura;
    $r["tokens_salida"]  = isset($uso["output_tokens"]) ? (int)$uso["output_tokens"] : 0;
    $factor      = (!$es_45 && $r["tokens_entrada"] > 100000) ? 5.0 : 1.0;
    $r["costo"]  = (($r["tokens_entrada"] / 1000000.0) * $modelo["entrada"] + ($r["tokens_salida"] / 1000000.0) * $modelo["salida"]) * $factor;
    $r["fin"]    = isset($datos["stop_reason"]) ? (string)$datos["stop_reason"] : "";
    $r["json"]   = extraer_json_dsft($r["texto"]);
    $r["ok"]     = is_array($r["json"]);
    if(!$r["ok"])
        $r["error"] = ($r["fin"] == "refusal") ? "La IA se negó a responder (refusal)." : "La respuesta no es un JSON válido.";
    return $r;
    }

// --- Z.ai chat (formato OpenAI): $contenido = texto o bloques ----------------
function chat_zai_dsft($api_key, $modelo, $contenido, &$r)
    {
    $cuerpo = array(
        "model"      => $modelo["id"],
        "max_tokens" => 64000,
        "messages"   => array(array("role" => "user", "content" => $contenido))
        );
    // Solo los modelos 4.x llevan temperature 0 (como en las pruebas de antes).
    if(strpos($modelo["id"], "glm-4") === 0)
        {
        $cuerpo["temperature"] = 0;
        $cuerpo["max_tokens"]  = ($modelo["id"] == "glm-4.6v") ? 16000 : 24000;
        }
    $url_chat = "https://api.z.ai/api/paas/v4/chat/completions";
    $p = post_json_dsft($url_chat,
        array("Authorization: Bearer ".$api_key, "Content-Type: application/json"), $cuerpo, 900);
    $r["tiempo"] += $p["tiempo"];
    $r["crudo"]   = $p["respuesta"];
    $r["pasos"][] = $modelo["id"].": ".$p["tiempo"]." s";
    if($p["error"] != "" || $p["http"] != 200 || !is_array($p["datos"]))
        {
        $r["error"] = $modelo["id"]." ".error_api_dsft($p);
        return;
        }
    $datos   = $p["datos"];
    $mensaje = isset($datos["choices"][0]["message"]["content"]) ? $datos["choices"][0]["message"]["content"] : "";
    if(is_array($mensaje))
        {
        $partes = $mensaje;
        $total  = count($partes);
        $mensaje = "";
        for($i=1; $i<=$total; $i++)
            if(isset($partes[$i-1]["text"]))
                $mensaje .= (string)$partes[$i-1]["text"];
        }
    $r["texto"] = (string)$mensaje;
    $uso        = isset($datos["usage"]) ? $datos["usage"] : array();
    $entrada    = isset($uso["prompt_tokens"]) ? (int)$uso["prompt_tokens"] : 0;
    $salida     = isset($uso["completion_tokens"]) ? (int)$uso["completion_tokens"] : 0;
    $r["tokens_entrada"] += $entrada;
    $r["tokens_salida"]  += $salida;
    if($modelo["entrada"] !== null)
        $r["costo"] = (float)$r["costo"] + ($entrada / 1000000.0) * $modelo["entrada"] + ($salida / 1000000.0) * $modelo["salida"];
    else
        $r["costo"] = null;
    $r["fin"]  = isset($datos["choices"][0]["finish_reason"]) ? (string)$datos["choices"][0]["finish_reason"] : "";
    $r["json"] = extraer_json_dsft($r["texto"]);
    $r["ok"]   = is_array($r["json"]);
    if(!$r["ok"])
        $r["error"] = "La respuesta no es un JSON válido.";
    }

// --- Z.ai vision: PDF a JPG por pagina (Ghostscript) + chat ------------------
function lee_con_zai_vision_dsft($api_key, $modelo, $pdf, $prompt, $codigo)
    {
    global $instruccion_solo_json;
    $r       = resultado_vacio_dsft();
    $base    = "/tmp/prueba_ia_".(int)$codigo."_".date("Ymd_His")."_".mt_rand(1000, 9999);
    $pdf_tmp = $base.".pdf";
    file_put_contents($pdf_tmp, $pdf);
    $salida_gs = shell_exec("/bin/gs -dNOPAUSE -dBATCH -sDEVICE=jpeg -r150 -dJPEGQ=90 -sOutputFile=".escapeshellarg($base."-%d.jpg")." ".escapeshellarg($pdf_tmp)." 2>&1");
    $imagenes  = glob($base."-*.jpg");
    if(!is_array($imagenes))
        $imagenes = array();
    sort($imagenes, SORT_NATURAL);
    $paginas   = count($imagenes);
    $contenido = array();
    for($i=1; $i<=$paginas; $i++)
        {
        $contenido[] = array("type" => "image_url", "image_url" => array("url" => "data:image/jpeg;base64,".base64_encode((string)file_get_contents($imagenes[$i-1]))));
        @unlink($imagenes[$i-1]);
        }
    @unlink($pdf_tmp);
    if($paginas == 0)
        {
        $r["error"] = "Ghostscript no generó imágenes: ".substr((string)$salida_gs, 0, 300);
        return $r;
        }
    $r["pasos"][] = "PDF a imágenes: ".$paginas." página(s)";
    $contenido[]  = array("type" => "text", "text" => $prompt."\n\n".$instruccion_solo_json);
    $r["costo"]   = 0.0;
    chat_zai_dsft($api_key, $modelo, $contenido, $r);
    return $r;
    }

// --- Z.ai OCR: GLM-OCR (markdown) + formateador de texto ----------------------
function lee_con_zai_ocr_dsft($api_key, $modelo, $pdf, $prompt)
    {
    global $instruccion_solo_json;
    $r = resultado_vacio_dsft();
    $p = post_json_dsft("https://api.z.ai/api/paas/v4/layout_parsing",
        array("Authorization: Bearer ".$api_key, "Content-Type: application/json"),
        array("model" => "glm-ocr", "file" => "data:application/pdf;base64,".base64_encode($pdf)), 300);
    $r["tiempo"]  = $p["tiempo"];
    $r["crudo"]   = $p["respuesta"];
    $r["pasos"][] = "glm-ocr: ".$p["tiempo"]." s";
    $markdown     = (is_array($p["datos"]) && isset($p["datos"]["md_results"])) ? (string)$p["datos"]["md_results"] : "";
    if($p["error"] != "" || $p["http"] != 200 || $markdown == "")
        {
        $r["error"] = "GLM-OCR falló (HTTP ".$p["http"].($p["error"] != "" ? " / ".$p["error"] : "").")";
        return $r;
        }
    $tokens_ocr  = isset($p["datos"]["usage"]["total_tokens"]) ? (int)$p["datos"]["usage"]["total_tokens"] : 0;
    $r["costo"]  = ($tokens_ocr / 1000000.0) * 0.03;
    $r["tokens_entrada"] = $tokens_ocr;
    $texto = "Te paso a continuacion el contenido en markdown de una factura de flores extraido por OCR. Tu tarea es interpretarlo y extraer la informacion en el JSON estructurado segun las reglas que te doy.\n\n"
           . "MARKDOWN DE LA FACTURA:\n".$markdown."\n\nFIN DEL MARKDOWN.\n\nAhora aplica estas reglas:\n\n".$prompt."\n\n".$instruccion_solo_json;
    chat_zai_dsft($api_key, $modelo, $texto, $r);
    $r["markdown"] = $markdown;
    return $r;
    }

// Mensaje de error de una API (para mostrarlo tal cual).
function error_api_dsft($p)
    {
    $detalle = "";
    if(is_array($p["datos"]) && isset($p["datos"]["error"]))
        $detalle = is_array($p["datos"]["error"]) ? (isset($p["datos"]["error"]["message"]) ? (string)$p["datos"]["error"]["message"] : json_encode($p["datos"]["error"])) : (string)$p["datos"]["error"];
    return "HTTP ".$p["http"].($p["error"] != "" ? " / ".$p["error"] : "").($detalle != "" ? " — ".$detalle : "");
    }

// --- Gemini: PDF directo ------------------------------------------------------
function lee_con_gemini_dsft($api_key, $modelo, $pdf, $prompt, $nivel)
    {
    global $instruccion_solo_json;
    $r = resultado_vacio_dsft();
    $cuerpo = array(
        "contents" => array(array("role" => "user", "parts" => array(
            array("inline_data" => array("mime_type" => "application/pdf", "data" => base64_encode($pdf))),
            array("text" => $prompt."\n\n".$instruccion_solo_json)
            ))),
        "generationConfig" => array("maxOutputTokens" => 60000)
        );
    // Nivel de pensamiento (minimal | low | medium | high); vacio = el del modelo.
    if($nivel != "")
        $cuerpo["generationConfig"]["thinkingConfig"] = array("thinkingLevel" => $nivel);
    $p = post_json_dsft("https://generativelanguage.googleapis.com/v1beta/models/".rawurlencode($modelo["id"]).":generateContent",
        array("x-goog-api-key: ".$api_key, "Content-Type: application/json"), $cuerpo, 500);
    $r["tiempo"] = $p["tiempo"];
    $r["crudo"]  = $p["respuesta"];
    if($p["error"] != "" || $p["http"] != 200 || !is_array($p["datos"]))
        {
        $r["error"] = error_api_dsft($p);
        return $r;
        }
    $datos  = $p["datos"];
    $partes = (isset($datos["candidates"][0]["content"]["parts"]) && is_array($datos["candidates"][0]["content"]["parts"])) ? $datos["candidates"][0]["content"]["parts"] : array();
    $total  = count($partes);
    for($i=1; $i<=$total; $i++)
        if(isset($partes[$i-1]["text"]) && empty($partes[$i-1]["thought"]))
            $r["texto"] .= (string)$partes[$i-1]["text"];
    $uso = isset($datos["usageMetadata"]) ? $datos["usageMetadata"] : array();
    $r["tokens_entrada"] = isset($uso["promptTokenCount"]) ? (int)$uso["promptTokenCount"] : 0;
    $r["tokens_salida"]  = (isset($uso["candidatesTokenCount"]) ? (int)$uso["candidatesTokenCount"] : 0) + (isset($uso["thoughtsTokenCount"]) ? (int)$uso["thoughtsTokenCount"] : 0);
    if($modelo["entrada"] !== null)
        $r["costo"] = ($r["tokens_entrada"] / 1000000.0) * $modelo["entrada"] + ($r["tokens_salida"] / 1000000.0) * $modelo["salida"];
    $r["fin"]  = isset($datos["candidates"][0]["finishReason"]) ? (string)$datos["candidates"][0]["finishReason"] : "";
    $r["json"] = extraer_json_dsft($r["texto"]);
    $r["ok"]   = is_array($r["json"]);
    if(!$r["ok"])
        $r["error"] = "La respuesta no es un JSON válido.";
    return $r;
    }

// --- OpenAI (Responses API): PDF directo --------------------------------------
function lee_con_openai_dsft($api_key, $modelo, $pdf, $prompt, $nombre_archivo)
    {
    global $instruccion_solo_json;
    $r = resultado_vacio_dsft();
    $cuerpo = array(
        "model"             => $modelo["id"],
        "max_output_tokens" => 60000,
        "input"             => array(array("role" => "user", "content" => array(
            array("type" => "input_file", "filename" => "factura.pdf", "file_data" => "data:application/pdf;base64,".base64_encode($pdf)),
            array("type" => "input_text", "text" => $prompt."\n\n".$instruccion_solo_json)
            )))
        );
    $p = post_json_dsft("https://api.openai.com/v1/responses",
        array("Authorization: Bearer ".$api_key, "Content-Type: application/json"), $cuerpo, 500);
    $r["tiempo"] = $p["tiempo"];
    $r["crudo"]  = $p["respuesta"];
    if($p["error"] != "" || $p["http"] != 200 || !is_array($p["datos"]))
        {
        $r["error"] = error_api_dsft($p);
        return $r;
        }
    $datos   = $p["datos"];
    $salidas = (isset($datos["output"]) && is_array($datos["output"])) ? $datos["output"] : array();
    $total   = count($salidas);
    for($i=1; $i<=$total; $i++)
        {
        $bloques = (isset($salidas[$i-1]["type"]) && $salidas[$i-1]["type"] == "message" && isset($salidas[$i-1]["content"]) && is_array($salidas[$i-1]["content"])) ? $salidas[$i-1]["content"] : array();
        $total_bloques = count($bloques);
        for($j=1; $j<=$total_bloques; $j++)
            if(isset($bloques[$j-1]["type"]) && $bloques[$j-1]["type"] == "output_text" && isset($bloques[$j-1]["text"]))
                $r["texto"] .= (string)$bloques[$j-1]["text"];
        }
    $uso = isset($datos["usage"]) ? $datos["usage"] : array();
    $r["tokens_entrada"] = isset($uso["input_tokens"]) ? (int)$uso["input_tokens"] : 0;
    $r["tokens_salida"]  = isset($uso["output_tokens"]) ? (int)$uso["output_tokens"] : 0;
    if($modelo["entrada"] !== null)
        $r["costo"] = ($r["tokens_entrada"] / 1000000.0) * $modelo["entrada"] + ($r["tokens_salida"] / 1000000.0) * $modelo["salida"];
    $r["fin"] = isset($datos["status"]) ? (string)$datos["status"] : "";
    if($r["fin"] == "incomplete")
        $r["fin"] = "max_tokens";
    $r["json"] = extraer_json_dsft($r["texto"]);
    $r["ok"]   = is_array($r["json"]);
    if(!$r["ok"])
        $r["error"] = "La respuesta no es un JSON válido.";
    return $r;
    }

// --- xAI (Grok), Responses API como en el ejemplo de su consola: PDF a JPG ----
function lee_con_xai_dsft($api_key, $modelo, $pdf, $prompt, $codigo)
    {
    global $instruccion_solo_json;
    $r       = resultado_vacio_dsft();
    $base    = "/tmp/prueba_ia_".(int)$codigo."_".date("Ymd_His")."_".mt_rand(1000, 9999);
    $pdf_tmp = $base.".pdf";
    file_put_contents($pdf_tmp, $pdf);
    $salida_gs = shell_exec("/bin/gs -dNOPAUSE -dBATCH -sDEVICE=jpeg -r150 -dJPEGQ=90 -sOutputFile=".escapeshellarg($base."-%d.jpg")." ".escapeshellarg($pdf_tmp)." 2>&1");
    $imagenes  = glob($base."-*.jpg");
    if(!is_array($imagenes))
        $imagenes = array();
    sort($imagenes, SORT_NATURAL);
    $paginas   = count($imagenes);
    $contenido = array();
    for($i=1; $i<=$paginas; $i++)
        {
        $contenido[] = array("type" => "input_image", "image_url" => "data:image/jpeg;base64,".base64_encode((string)file_get_contents($imagenes[$i-1])), "detail" => "high");
        @unlink($imagenes[$i-1]);
        }
    @unlink($pdf_tmp);
    if($paginas == 0)
        {
        $r["error"] = "Ghostscript no generó imágenes: ".substr((string)$salida_gs, 0, 300);
        return $r;
        }
    $r["pasos"][] = "PDF a imágenes: ".$paginas." página(s)";
    $contenido[]  = array("type" => "input_text", "text" => $prompt."\n\n".$instruccion_solo_json);
    $cuerpo = array(
        "model"     => $modelo["id"],
        "reasoning" => array("effort" => "low"),
        "input"     => array(array("role" => "user", "content" => $contenido))
        );
    $p = post_json_dsft("https://api.x.ai/v1/responses",
        array("Authorization: Bearer ".$api_key, "Content-Type: application/json"), $cuerpo, 420);
    $r["tiempo"] = $p["tiempo"];
    $r["crudo"]  = $p["respuesta"];
    if($p["error"] != "" || $p["http"] != 200 || !is_array($p["datos"]))
        {
        $r["error"] = error_api_dsft($p);
        return $r;
        }
    $datos   = $p["datos"];
    $salidas = (isset($datos["output"]) && is_array($datos["output"])) ? $datos["output"] : array();
    $total   = count($salidas);
    for($i=1; $i<=$total; $i++)
        {
        $bloques = (isset($salidas[$i-1]["type"]) && $salidas[$i-1]["type"] == "message" && isset($salidas[$i-1]["content"]) && is_array($salidas[$i-1]["content"])) ? $salidas[$i-1]["content"] : array();
        $total_bloques = count($bloques);
        for($j=1; $j<=$total_bloques; $j++)
            if(isset($bloques[$j-1]["type"]) && $bloques[$j-1]["type"] == "output_text" && isset($bloques[$j-1]["text"]))
                $r["texto"] .= (string)$bloques[$j-1]["text"];
        }
    $uso = isset($datos["usage"]) ? $datos["usage"] : array();
    $r["tokens_entrada"] = isset($uso["input_tokens"]) ? (int)$uso["input_tokens"] : 0;
    $r["tokens_salida"]  = isset($uso["output_tokens"]) ? (int)$uso["output_tokens"] : 0;
    if($modelo["entrada"] !== null)
        $r["costo"] = ($r["tokens_entrada"] / 1000000.0) * $modelo["entrada"] + ($r["tokens_salida"] / 1000000.0) * $modelo["salida"];
    $r["fin"]  = isset($datos["status"]) ? (string)$datos["status"] : "";
    $r["json"] = extraer_json_dsft($r["texto"]);
    $r["ok"]   = is_array($r["json"]);
    if(!$r["ok"])
        $r["error"] = "La respuesta no es un JSON válido.";
    return $r;
    }

// --- DeepSeek y Qwen: los dos usan el formato de chat de OpenAI ----------------
// PDF a JPG por pagina (Ghostscript). Devuelve las imagenes en base64.
function pdf_a_imagenes_dsft($pdf, $codigo, $puntos, &$error)
    {
    $base    = "/tmp/prueba_ia_".(int)$codigo."_".date("Ymd_His")."_".mt_rand(1000, 9999);
    $pdf_tmp = $base.".pdf";
    file_put_contents($pdf_tmp, $pdf);
    $salida_gs = shell_exec("/bin/gs -dNOPAUSE -dBATCH -sDEVICE=jpeg -r".(int)$puntos." -dJPEGQ=90 -sOutputFile=".escapeshellarg($base."-%d.jpg")." ".escapeshellarg($pdf_tmp)." 2>&1");
    $imagenes  = glob($base."-*.jpg");
    if(!is_array($imagenes))
        $imagenes = array();
    sort($imagenes, SORT_NATURAL);
    $paginas = count($imagenes);
    $lista   = array();
    for($i=1; $i<=$paginas; $i++)
        {
        $lista[] = base64_encode((string)file_get_contents($imagenes[$i-1]));
        @unlink($imagenes[$i-1]);
        }
    @unlink($pdf_tmp);
    if($paginas == 0)
        $error = "Ghostscript no generó imágenes: ".substr((string)$salida_gs, 0, 300);
    return $lista;
    }

// Un pedido de chat. Suma tiempo, tokens y costo en $r y devuelve el texto ("" si falla,
// con el motivo en $r["error"]). $precio = array(entrada, salida) o null si no se conoce.
function chat_compatible_dsft($url, $api_key, $id_modelo, $contenido, $extras, $precio, &$r)
    {
    $cuerpo = array("model" => $id_modelo, "messages" => array(array("role" => "user", "content" => $contenido)));
    $claves = array_keys($extras);
    $total  = count($claves);
    for($i=1; $i<=$total; $i++)
        $cuerpo[$claves[$i-1]] = $extras[$claves[$i-1]];
    $p = post_json_dsft($url."/chat/completions",
        array("Authorization: Bearer ".$api_key, "Content-Type: application/json"), $cuerpo, 900);
    $r["tiempo"] += $p["tiempo"];
    $r["crudo"]   = $p["respuesta"];
    $r["pasos"][] = $id_modelo.": ".$p["tiempo"]." s";
    if($p["error"] != "" || $p["http"] != 200 || !is_array($p["datos"]))
        {
        $r["error"] = $id_modelo." ".error_api_dsft($p);
        return "";
        }
    $datos   = $p["datos"];
    $mensaje = isset($datos["choices"][0]["message"]["content"]) ? $datos["choices"][0]["message"]["content"] : "";
    if(is_array($mensaje))
        {
        $partes  = $mensaje;
        $total   = count($partes);
        $mensaje = "";
        for($i=1; $i<=$total; $i++)
            if(isset($partes[$i-1]["text"]))
                $mensaje .= (string)$partes[$i-1]["text"];
        }
    $uso     = isset($datos["usage"]) ? $datos["usage"] : array();
    $entrada = isset($uso["prompt_tokens"]) ? (int)$uso["prompt_tokens"] : 0;
    $salida  = isset($uso["completion_tokens"]) ? (int)$uso["completion_tokens"] : 0;
    $r["tokens_entrada"] += $entrada;
    $r["tokens_salida"]  += $salida;
    if($precio === null || $precio[0] === null || $r["costo"] === null)
        $r["costo"] = null;
    else
        $r["costo"] = (float)$r["costo"] + ($entrada / 1000000.0) * $precio[0] + ($salida / 1000000.0) * $precio[1];
    $r["fin"] = isset($datos["choices"][0]["finish_reason"]) ? (string)$datos["choices"][0]["finish_reason"] : "";
    if((string)$mensaje == "")
        $r["error"] = $id_modelo.": respuesta vacía (fin: ".$r["fin"].").";
    return (string)$mensaje;
    }

// Parametros del pedido a DeepSeek: piensa por defecto; "sin_pensar" lo apaga.
function extras_deepseek_dsft($modelo)
    {
    $extras = array("max_tokens" => 64000);
    if(!empty($modelo["sin_pensar"]))
        $extras["thinking"] = array("type" => "disabled");
    return $extras;
    }

// Deja en $r el JSON de la lectura final.
function cierra_lectura_dsft($texto, &$r)
    {
    $r["texto"] = (string)$texto;
    if($r["texto"] == "")
        return;
    $r["json"] = extraer_json_dsft($r["texto"]);
    $r["ok"]   = is_array($r["json"]);
    $r["error"] = $r["ok"] ? "" : "La respuesta no es un JSON válido.";
    }

function texto_para_formatear_dsft($texto_ocr, $prompt, $nota)
    {
    global $instruccion_solo_json;
    return "Te paso a continuacion el contenido de una factura de flores extraido por OCR, pagina por pagina. ".$nota." Tu tarea es interpretarlo y extraer la informacion en el JSON estructurado segun las reglas que te doy.\n\n"
         . "CONTENIDO DE LA FACTURA:\n".$texto_ocr."\n\nFIN DEL CONTENIDO.\n\nAhora aplica estas reglas:\n\n".$prompt."\n\n".$instruccion_solo_json;
    }

// Direccion de Qwen: la del archivo base_url.txt si existe, o la general de Singapur.
function url_qwen_dsft()
    {
    global $ruta_qwen_url, $url_qwen;
    $propia = file_exists($ruta_qwen_url) ? rtrim(trim((string)file_get_contents($ruta_qwen_url)), "/") : "";
    return preg_match('/^https:\/\/[a-z0-9.\-]+\.aliyuncs\.com\/compatible-mode\/v1$/', $propia) ? $propia : $url_qwen;
    }

// DeepSeek Flash o Qwen con vision: las paginas como imagenes + el prompt de produccion.
function lee_con_vision_compatible_dsft($url, $api_key, $modelo, $pdf, $prompt, $codigo, $extras)
    {
    global $instruccion_solo_json;
    $r        = resultado_vacio_dsft();
    $error    = "";
    $imagenes = pdf_a_imagenes_dsft($pdf, $codigo, 150, $error);
    $paginas  = count($imagenes);
    if($paginas == 0)
        {
        $r["error"] = $error;
        return $r;
        }
    $r["pasos"][] = "PDF a imágenes: ".$paginas." página(s)";
    $contenido    = array();
    for($i=1; $i<=$paginas; $i++)
        $contenido[] = array("type" => "image_url", "image_url" => array("url" => "data:image/jpeg;base64,".$imagenes[$i-1]));
    $contenido[] = array("type" => "text", "text" => $prompt."\n\n".$instruccion_solo_json);
    $r["costo"]  = 0.0;
    $texto = chat_compatible_dsft($url, $api_key, $modelo["id"], $contenido, $extras, array($modelo["entrada"], $modelo["salida"]), $r);
    cierra_lectura_dsft($texto, $r);
    return $r;
    }

// DeepSeek OCR (el PDF entero, texto con coordenadas) + DeepSeek Flash como formateador.
function lee_con_deepseek_ocr_dsft($api_key, $modelo, $pdf, $prompt, $codigo)
    {
    global $url_deepseek;
    $r       = resultado_vacio_dsft();
    $pdf_tmp = "/tmp/prueba_ia_".(int)$codigo."_".date("Ymd_His")."_".mt_rand(1000, 9999).".pdf";
    file_put_contents($pdf_tmp, $pdf);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url_deepseek."/v1/tools/ocr");
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 200);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array("Authorization: Bearer ".$api_key));
    curl_setopt($ch, CURLOPT_POSTFIELDS, array("purpose" => "text_recognition", "file" => new CURLFile($pdf_tmp, "application/pdf", "factura.pdf")));
    $inicio    = microtime(true);
    $respuesta = (string)curl_exec($ch);
    $http      = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error     = curl_error($ch);
    curl_close($ch);
    @unlink($pdf_tmp);
    $tiempo       = round(microtime(true) - $inicio, 1);
    $r["tiempo"]  = $tiempo;
    $r["crudo"]   = $respuesta;
    $r["pasos"][] = "DeepSeek OCR: ".$tiempo." s";
    $datos   = json_decode($respuesta, true);
    $paginas = (is_array($datos) && isset($datos["pages"]) && is_array($datos["pages"])) ? $datos["pages"] : array();
    $total   = count($paginas);
    $texto_ocr = "";
    for($i=1; $i<=$total; $i++)
        $texto_ocr .= "=== PAGINA ".$i." ===\n".(isset($paginas[$i-1]["text"]) ? (string)$paginas[$i-1]["text"] : "")."\n\n";
    if($error != "" || $http != 200 || $total == 0)
        {
        $r["error"] = "DeepSeek OCR falló (HTTP ".$http.($error != "" ? " / ".$error : "")."): ".substr($respuesta, 0, 300);
        return $r;
        }
    $r["pasos"][]  = "Páginas reconocidas: ".$total;
    $r["markdown"] = $texto_ocr;
    $r["costo"]    = $total * 0.000225;
    $nota  = "Las marcas con cuatro numeros entre corchetes [[x1, y1, x2, y2]] son la posicion de cada texto en la pagina (de 0 a 1000, desde arriba a la izquierda): usalas para saber en que columna cae cada valor.";
    $texto = chat_compatible_dsft($url_deepseek, $api_key, $modelo["id"], texto_para_formatear_dsft($texto_ocr, $prompt, $nota),
        extras_deepseek_dsft($modelo), array($modelo["entrada"], $modelo["salida"]), $r);
    cierra_lectura_dsft($texto, $r);
    return $r;
    }

// Qwen3.5 OCR (pagina por pagina, tablas en HTML) + Qwen3.8 Flash como formateador.
function lee_con_qwen_ocr_dsft($api_key, $modelo, $pdf, $prompt, $codigo)
    {
    $r        = resultado_vacio_dsft();
    $url      = url_qwen_dsft();
    $error    = "";
    $imagenes = pdf_a_imagenes_dsft($pdf, $codigo, 200, $error);
    $paginas  = count($imagenes);
    if($paginas == 0)
        {
        $r["error"] = $error;
        return $r;
        }
    $r["pasos"][] = "PDF a imágenes: ".$paginas." página(s)";
    $r["costo"]   = 0.0;
    $pedido_ocr   = "Extrae todo el texto de esta pagina de una factura, en el orden en que se lee. Devuelve cada tabla en HTML con <table>, <tr> y <td>, una celda por cada columna de la tabla, y deja la celda vacia cuando la columna no tenga valor. No resumas ni omitas filas.";
    $texto_ocr    = "";
    for($i=1; $i<=$paginas; $i++)
        {
        $contenido = array(
            array("type" => "image_url", "image_url" => array("url" => "data:image/jpeg;base64,".$imagenes[$i-1])),
            array("type" => "text", "text" => $pedido_ocr)
            );
        $pagina = chat_compatible_dsft($url, $api_key, "qwen3.5-ocr", $contenido, array(), null, $r);
        if($pagina == "")
            return $r;
        if($r["fin"] == "length")
            $r["pasos"][] = "AVISO: la página ".$i." se cortó por el límite de salida del OCR";
        $texto_ocr .= "=== PAGINA ".$i." ===\n".$pagina."\n\n";
        }
    $r["markdown"] = $texto_ocr;
    $nota  = "Las tablas vienen en HTML: cada <td> es una columna, y un <td> vacio significa que esa columna no tiene valor en esa fila.";
    $texto = chat_compatible_dsft($url, $api_key, $modelo["id"], texto_para_formatear_dsft($texto_ocr, $prompt, $nota),
        array("max_tokens" => 64000, "enable_thinking" => false), null, $r);
    cierra_lectura_dsft($texto, $r);
    return $r;
    }

// Modelo elegido (con &id= para los genericos) o null si no es valido.
function modelo_elegido_dsft($clave_mod, $id_libre)
    {
    global $modelos_prueba;
    if(!isset($modelos_prueba[$clave_mod]))
        return null;
    $modelo = $modelos_prueba[$clave_mod];
    if($modelo["id"] != "")
        return $modelo;
    $patrones = array("zai_vision" => '/^glm-[a-z0-9.\-]{1,40}$/', "gemini" => '/^gemini-[a-z0-9.\-]{1,50}$/', "openai" => '/^(gpt|o[0-9])[a-z0-9.\-]{0,50}$/',
        "ds_vision" => '/^deepseek-[a-z0-9.\-]{1,40}$/', "qwen_vision" => '/^qwen[a-z0-9.\-]{1,40}$/');
    if(!preg_match($patrones[$modelo["tipo"]], $id_libre))
        return null;
    $modelo["id"]     = $id_libre;
    $modelo["nombre"] = $id_libre;
    return $modelo;
    }

// Hace la lectura completa (lee el PDF de la base, llama al modelo). Solo SELECT.
function ejecuta_lectura_dsft($codigo, $clave_mod, $esfuerzo, $pensar, $id_libre, $nivel)
    {
    global $ruta_anthropic, $ruta_zai, $ruta_gemini, $ruta_openai, $ruta_xai, $ruta_deepseek, $ruta_qwen, $url_deepseek, $archivo_prompt, $archivo_prompt_45;
    $r      = resultado_vacio_dsft();
    $modelo = modelo_elegido_dsft($clave_mod, $id_libre);
    if($modelo === null)
        {
        $r["error"] = "Modelo no válido.";
        return $r;
        }
    mysqli_report(MYSQLI_REPORT_OFF);
    include("variables_globales.php");
    $link = @mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
    if(!$link)
        {
        $r["error"] = "No se pudo conectar a la base.";
        return $r;
        }
    $stmt = mysqli_prepare($link, "SELECT NOMBREARCHIVO, ARCHIVO FROM archivo_correo WHERE CODIGO = ?");
    mysqli_stmt_bind_param($stmt, "i", $codigo);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    if(mysqli_stmt_num_rows($stmt) == 0)
        {
        $r["error"] = "El adjunto no existe.";
        return $r;
        }
    mysqli_stmt_bind_result($stmt, $nombre_archivo, $pdf);
    mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);
    // #106: si el archivo ya paso al disco del servidor, sale de ahi.
    $pdf = contenido_adjunto_prueba_dsft($link, $codigo, $pdf);
    if((string)$pdf == "" && $GLOBALS["error_adjunto_prueba_dsft"] != "")
        {
        mysqli_close($link);
        $r["error"] = $GLOBALS["error_adjunto_prueba_dsft"];
        return $r;
        }
    mysqli_close($link);

    // El 4.5 usa su propio prompt de produccion (el del archivo que corre hoy).
    $prompt = lee_prompt_produccion_dsft((strpos($modelo["id"], "claude-haiku-4-5") === 0) ? $archivo_prompt_45 : $archivo_prompt);
    if($prompt == "")
        {
        $r["error"] = "No se pudo leer el prompt de producción.";
        return $r;
        }
    $rutas    = array("anthropic" => $ruta_anthropic, "zai_vision" => $ruta_zai, "zai_ocr" => $ruta_zai, "gemini" => $ruta_gemini, "openai" => $ruta_openai, "xai_vision" => $ruta_xai,
        "ds_vision" => $ruta_deepseek, "ds_ocr" => $ruta_deepseek, "qwen_vision" => $ruta_qwen, "qwen_ocr" => $ruta_qwen);
    $ruta_key = $rutas[$modelo["tipo"]];
    $api_key  = file_exists($ruta_key) ? trim((string)file_get_contents($ruta_key)) : "";
    if($api_key == "")
        {
        $r["error"] = "No se encontró la API key para este modelo (".$ruta_key.").";
        return $r;
        }
    if($modelo["tipo"] == "anthropic")
        return lee_con_anthropic_dsft($api_key, $modelo, (string)$pdf, $prompt, $esfuerzo, $pensar, $codigo);
    if($modelo["tipo"] == "xai_vision")
        return lee_con_xai_dsft($api_key, $modelo, (string)$pdf, $prompt, $codigo);
    if($modelo["tipo"] == "ds_vision")
        return lee_con_vision_compatible_dsft($url_deepseek, $api_key, $modelo, (string)$pdf, $prompt, $codigo, extras_deepseek_dsft($modelo));
    if($modelo["tipo"] == "ds_ocr")
        return lee_con_deepseek_ocr_dsft($api_key, $modelo, (string)$pdf, $prompt, $codigo);
    if($modelo["tipo"] == "qwen_vision")
        return lee_con_vision_compatible_dsft(url_qwen_dsft(), $api_key, $modelo, (string)$pdf, $prompt, $codigo, array("max_tokens" => 64000, "enable_thinking" => false));
    if($modelo["tipo"] == "qwen_ocr")
        return lee_con_qwen_ocr_dsft($api_key, $modelo, (string)$pdf, $prompt, $codigo);
    if($modelo["tipo"] == "zai_vision")
        return lee_con_zai_vision_dsft($api_key, $modelo, (string)$pdf, $prompt, $codigo);
    if($modelo["tipo"] == "zai_ocr")
        return lee_con_zai_ocr_dsft($api_key, $modelo, (string)$pdf, $prompt);
    if($modelo["tipo"] == "gemini")
        return lee_con_gemini_dsft($api_key, $modelo, (string)$pdf, $prompt, $nivel);
    return lee_con_openai_dsft($api_key, $modelo, (string)$pdf, $prompt, (string)$nombre_archivo);
    }

// Lineas del JSON de la IA (CAJAS[].CONTENIDO[]).
function lineas_json_dsft($json)
    {
    $lineas = array();
    $cajas  = (is_array($json) && isset($json["CAJAS"]) && is_array($json["CAJAS"])) ? $json["CAJAS"] : array();
    $total_cajas = count($cajas);
    for($i=1; $i<=$total_cajas; $i++)
        {
        $caja      = is_array($cajas[$i-1]) ? $cajas[$i-1] : array();
        $contenido = (isset($caja["CONTENIDO"]) && is_array($caja["CONTENIDO"])) ? $caja["CONTENIDO"] : array();
        $total     = count($contenido);
        for($j=1; $j<=$total; $j++)
            {
            $l = is_array($contenido[$j-1]) ? $contenido[$j-1] : array();
            $lineas[] = array(
                "CAJA"     => isset($caja["NUMERO_CAJA"]) ? $caja["NUMERO_CAJA"] : null,
                "TIPO"     => isset($caja["TIPO_CAJA"]) ? $caja["TIPO_CAJA"] : null,
                "PRODUCTO" => isset($l["PRODUCTO"]) ? $l["PRODUCTO"] : null,
                "VARIEDAD" => isset($l["VARIEDAD"]) ? $l["VARIEDAD"] : null,
                "LARGO"    => isset($l["LARGO"]) ? $l["LARGO"] : null,
                "TXR"      => isset($l["TALLOS_POR_RAMO"]) ? $l["TALLOS_POR_RAMO"] : null,
                "RAMOS"    => isset($l["RAMOS"]) ? $l["RAMOS"] : null,
                "TALLOS"   => isset($l["TALLOS_TOTAL"]) ? $l["TALLOS_TOTAL"] : null,
                "PRECIO"   => isset($l["PRECIO_UNITARIO"]) ? $l["PRECIO_UNITARIO"] : null,
                "TOTAL"    => isset($l["PRECIO_TOTAL"]) ? $l["PRECIO_TOTAL"] : null,
                "ALERTA"   => isset($l["ALERTA"]) ? $l["ALERTA"] : null
                );
            }
        }
    return $lineas;
    }

// Valor comparable de un campo de linea.
function valor_comparable_dsft($campo, $valor)
    {
    if($valor === null || $valor === "")
        return "-";
    if($campo == "VARIEDAD")
        return strtoupper(trim(preg_replace('/\s+/', ' ', (string)$valor)));
    if($campo == "CAJA")
        return trim((string)$valor);
    if(is_numeric($valor))
        return number_format((float)$valor, ($campo == "PRECIO") ? 4 : 2, ".", "");
    return strtoupper(trim((string)$valor));
    }

function clave_linea_dsft($linea, $campos)
    {
    $clave = "";
    $total = count($campos);
    for($i=1; $i<=$total; $i++)
        $clave .= valor_comparable_dsft($campos[$i-1], $linea[$campos[$i-1]])."|";
    return $clave;
    }

// Empareja las lineas del modelo con las de referencia: primero las iguales
// (variedad, largo, tallos, precio, total), luego las que quedan, en orden,
// pero solo con lineas de la MISMA caja (asi no compara lineas sin relacion).
// Devuelve array(pareja por linea del modelo (indice de referencia o -1), sobrantes de referencia).
function empareja_lineas_dsft($lineas, $referencia, $campos = null)
    {
    if($campos === null)
        $campos = array("VARIEDAD", "LARGO", "TALLOS", "PRECIO", "TOTAL");
    $total      = count($lineas);
    $total_ref  = count($referencia);
    $usada      = array();
    $pareja     = array();
    $claves_ref = array();
    for($j=1; $j<=$total_ref; $j++)
        {
        $usada[$j-1]      = false;
        $claves_ref[$j-1] = clave_linea_dsft($referencia[$j-1], $campos);
        }
    for($i=1; $i<=$total; $i++)
        {
        $pareja[$i-1] = -1;
        $clave        = clave_linea_dsft($lineas[$i-1], $campos);
        for($j=1; $j<=$total_ref; $j++)
            if(!$usada[$j-1] && $claves_ref[$j-1] == $clave)
                {
                $pareja[$i-1] = $j-1;
                $usada[$j-1]  = true;
                break;
                }
        }
    for($i=1; $i<=$total; $i++)
        {
        if($pareja[$i-1] >= 0)
            continue;
        $caja = valor_comparable_dsft("CAJA", $lineas[$i-1]["CAJA"]);
        for($j=1; $j<=$total_ref; $j++)
            if(!$usada[$j-1] && valor_comparable_dsft("CAJA", $referencia[$j-1]["CAJA"]) == $caja)
                {
                $pareja[$i-1] = $j-1;
                $usada[$j-1]  = true;
                break;
                }
        }
    $sobrantes = array();
    for($j=1; $j<=$total_ref; $j++)
        if(!$usada[$j-1])
            $sobrantes[] = $j-1;
    return array($pareja, $sobrantes);
    }

function suma_lineas_dsft($lineas)
    {
    $suma  = 0.0;
    $total = count($lineas);
    for($i=1; $i<=$total; $i++)
        if(is_numeric($lineas[$i-1]["TOTAL"]))
            $suma += (float)$lineas[$i-1]["TOTAL"];
    return $suma;
    }

// ============================================================================
//  PRINCIPAL
// ============================================================================
$dir_trabajos = "/tmp";

// --- Modo CLI: hace la lectura en segundo plano y deja el resultado ----------
//  php prueba_ia_modelos.php <trabajo> <codigo> <modelo> <esfuerzo> <pensar> <id> <nivel>
if(php_sapi_name() == "cli")
    {
    set_time_limit(0);
    $trabajo = isset($argv[1]) ? (string)$argv[1] : "";
    if(!preg_match('/^[a-f0-9]{24}$/', $trabajo))
        exit(1);
    $r = ejecuta_lectura_dsft((int)$argv[2], (string)$argv[3], (string)$argv[4], ((string)$argv[5] == "1"), isset($argv[6]) ? (string)$argv[6] : "",
        (isset($argv[7]) && in_array($argv[7], array("minimal", "low", "medium", "high"), true)) ? (string)$argv[7] : "");
    $r["crudo"] = substr((string)$r["crudo"], 0, 20000);
    file_put_contents($dir_trabajos."/prueba_ia_res_".$trabajo.".tmp", json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    rename($dir_trabajos."/prueba_ia_res_".$trabajo.".tmp", $dir_trabajos."/prueba_ia_res_".$trabajo.".json");
    exit(0);
    }

$codigo      = (isset($_GET["codigo"]) && ctype_digit((string)$_GET["codigo"])) ? (int)$_GET["codigo"] : 0;
$clave_mod   = isset($_GET["modelo"]) ? (string)$_GET["modelo"] : "";
$esfuerzo    = (isset($_GET["esfuerzo"]) && in_array($_GET["esfuerzo"], array("low", "medium", "high"), true)) ? $_GET["esfuerzo"] : "medium";
$pensar      = (isset($_GET["pensar"]) && $_GET["pensar"] == "1");
$ref_ia      = (isset($_GET["ref"]) && $_GET["ref"] == "ia");
$ref_guardado = (isset($_GET["ref"]) && $_GET["ref"] == "guardado");
$ref_param   = $ref_ia ? "&ref=ia" : ($ref_guardado ? "&ref=guardado" : "");
$id_libre    = isset($_GET["id"]) ? strtolower(trim((string)$_GET["id"])) : "";
$nivel       = (isset($_GET["nivel"]) && in_array($_GET["nivel"], array("minimal", "low", "medium", "high"), true)) ? (string)$_GET["nivel"] : "";
$trabajo     = (isset($_GET["trabajo"]) && preg_match('/^[a-f0-9]{24}$/', (string)$_GET["trabajo"])) ? (string)$_GET["trabajo"] : "";
if(!isset($modelos_prueba[$clave_mod]))
    $clave_mod = "";

// Consulta del avance (la pagina de espera pregunta cada 3 s).
if(isset($_GET["listo"]))
    {
    header("Content-Type: text/plain; charset=UTF-8");
    echo ($trabajo != "" && file_exists($dir_trabajos."/prueba_ia_res_".$trabajo.".json")) ? "1" : "0";
    exit;
    }

header("Content-Type: text/html; charset=UTF-8");
// &ver=texto : muestra el texto que el PDF trae por dentro, tal como lo entrega Ghostscript
// (con posiciones). No llama a ninguna IA, no cuesta nada y no graba nada.
if(isset($_GET["ver"]) && ($_GET["ver"] == "texto" || $_GET["ver"] == "ordenado") && $codigo > 0)
    {
    mysqli_report(MYSQLI_REPORT_OFF);
    include("variables_globales.php");
    $link_ver = @mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
    header("Content-Type: text/plain; charset=UTF-8");
    if(!$link_ver)
        {
        echo "No se pudo conectar a la base.";
        exit;
        }
    $stmt = mysqli_prepare($link_ver, "SELECT ARCHIVO FROM archivo_correo WHERE CODIGO = ?");
    mysqli_stmt_bind_param($stmt, "i", $codigo);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    $pdf_ver = "";
    mysqli_stmt_bind_result($stmt, $pdf_ver);
    $hay = mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);
    // #106: si el archivo ya paso al disco del servidor, sale de ahi.
    if($hay)
        {
        $pdf_ver = contenido_adjunto_prueba_dsft($link_ver, $codigo, $pdf_ver);
        if((string)$pdf_ver == "" && $GLOBALS["error_adjunto_prueba_dsft"] != "")
            {
            mysqli_close($link_ver);
            echo $GLOBALS["error_adjunto_prueba_dsft"];
            exit;
            }
        }
    mysqli_close($link_ver);
    if(!$hay || (string)$pdf_ver == "")
        {
        echo "El adjunto no existe.";
        exit;
        }
    if($_GET["ver"] == "ordenado")
        {
        $herramienta = "";
        $ordenado    = texto_pdf_dsft((string)$pdf_ver, $codigo, $herramienta);
        echo "Texto ordenado del adjunto ".$codigo." (sin IA, sin costo). ".$herramienta."\n\n".$ordenado;
        exit;
        }
    $formato = (isset($_GET["formato"]) && ctype_digit((string)$_GET["formato"])) ? (int)$_GET["formato"] : 0;
    if($formato > 3)
        $formato = 3;
    $desde   = (isset($_GET["desde"]) && ctype_digit((string)$_GET["desde"])) ? (int)$_GET["desde"] : 0;
    $largo   = (isset($_GET["largo"]) && ctype_digit((string)$_GET["largo"])) ? min(200000, (int)$_GET["largo"]) : 30000;
    $pdf_tmp = "/tmp/prueba_ia_".(int)$codigo."_".date("Ymd_His")."_".mt_rand(1000, 9999).".pdf";
    file_put_contents($pdf_tmp, $pdf_ver);
    $salida = (string)shell_exec("/bin/gs -q -dNOPAUSE -dBATCH -sDEVICE=txtwrite -dTextFormat=".$formato." -dFirstPage=1 -dLastPage=1 -sOutputFile=- ".escapeshellarg($pdf_tmp)." 2>&1");
    $version = trim((string)shell_exec("/bin/gs --version 2>&1"));
    @unlink($pdf_tmp);
    if(!mb_check_encoding($salida, "UTF-8"))
        $salida = mb_convert_encoding($salida, "UTF-8", "ISO-8859-1");
    echo "Ghostscript ".$version." · txtwrite TextFormat=".$formato." · pagina 1 · ".strlen($salida)." bytes · desde ".$desde."\n";
    echo "pdftotext: ".trim((string)shell_exec("command -v pdftotext 2>&1"))." · mutool: ".trim((string)shell_exec("command -v mutool 2>&1"))." · python3: ".trim((string)shell_exec("command -v python3 2>&1"))."\n\n";
    echo substr($salida, $desde, $largo);
    exit;
    }

echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8" />';
echo '<title>Prueba IA'.($clave_mod != "" ? " - ".esc_dsft($id_libre != "" ? $id_libre : $clave_mod) : "").' - adjunto '.$codigo.'</title>';
echo '<style>
body { font-family: -apple-system, "Segoe UI", Arial, sans-serif; margin: 0; color: #222; background: #fff; font-size: 13px; }
#izquierda { position: fixed; top: 0; left: 0; bottom: 0; width: 62%; overflow: auto; padding: 12px 16px; box-sizing: border-box; }
#derecha { position: fixed; top: 0; right: 0; bottom: 0; width: 38%; border-left: 1px solid #ccc; }
#derecha iframe { width: 100%; height: 100%; border: 0; }
h1 { font-size: 17px; margin: 0 0 8px 0; }
h2 { font-size: 14px; color: #88010e; margin: 16px 0 6px 0; border-bottom: 1px solid #eee; padding-bottom: 3px; }
a.modelo { display: inline-block; margin: 2px 4px 2px 0; padding: 4px 9px; border: 1px solid #1565c0; border-radius: 3px; color: #1565c0; text-decoration: none; }
a.modelo.actual { background: #1565c0; color: #fff; }
table { border-collapse: collapse; width: 100%; font-size: 12px; }
th, td { border: 1px solid #ccc; padding: 3px 6px; }
th { background: #f0f0f0; text-align: left; position: sticky; top: 0; }
td.num { text-align: right; white-space: nowrap; }
td.dif { background: #fde0e0; }
tr.falta td { background: #fff3cd; }
tr.nueva td { background: #e3f0ff; }
td.estado { text-align: center; font-weight: bold; white-space: nowrap; }
tr.igual td.estado { color: #2e7d32; }
tr.distinta td.estado, tr.nueva td.estado { color: #c62828; }
.ok { color: #2e7d32; font-weight: bold; }
.mal { color: #c62828; font-weight: bold; }
.gris { color: #777; }
.espera { font-size: 16px; margin: 30px 0; }
pre { background: #f5f5f5; border: 1px solid #ddd; padding: 8px; overflow: auto; max-height: 50vh; font-size: 11px; white-space: pre-wrap; }
small.ref { color: #c62828; display: block; }
</style></head><body><div id="izquierda">';

if($codigo <= 0)
    {
    echo '<h1>Prueba de modelos de IA</h1><p>Falta el código del adjunto: <b>prueba_ia_modelos.php?codigo=9638</b></p></div></body></html>';
    exit;
    }

// Barra de modelos (cada uno se abre en su pestana).
echo '<h1>Prueba de modelos de IA — adjunto '.$codigo.'</h1><div>';
$base_url = "prueba_ia_modelos.php?codigo=".$codigo.$ref_param;
$enlaces  = array(
    array("haiku45", "", "Haiku 4.5 (el actual)"), array("haiku55", "&esfuerzo=low", "Haiku 5.5 low"), array("haiku55", "&esfuerzo=medium", "Haiku 5.5 medium"),
    array("haiku55", "&esfuerzo=high", "Haiku 5.5 high"), array("haiku55", "&esfuerzo=high&pensar=1", "Haiku 5.5 high + pensar"),
    array("haiku45t", "", "Haiku 4.5 con texto ordenado"), array("haiku45pt", "", "Haiku 4.5 con PDF + texto ordenado"), array("haiku55t", "&esfuerzo=high", "Haiku 5.5 high con texto ordenado"), array("haiku55pt", "&esfuerzo=high", "Haiku 5.5 high con PDF + texto ordenado"),
    array("glm46v", "", "GLM-4.6V"), array("glm5v", "", "GLM-5V-Turbo"), array("glm53f", "", "GLM-5.3-Flash"), array("glmocr47", "", "GLM-OCR + GLM-4.7"),
    array("gem35fl", "", "Gemini 3.5 Flash-Lite"), array("gem36f", "", "Gemini 3.6 Flash"), array("gem38f", "", "Gemini 3.8 Flash"), array("gem38f", "&nivel=low", "Gemini 3.8 Flash, pensar poco"), array("gem38f", "&nivel=minimal", "Gemini 3.8 Flash, pensar mínimo"),
    array("gpt54n", "", "GPT-5.4 nano"), array("gpt54m", "", "GPT-5.4 mini"), array("grok47", "", "Grok 4.7"),
    array("dsflash", "", "DeepSeek Flash"), array("dsflashsp", "", "DeepSeek Flash sin pensar"), array("dsocr", "", "DeepSeek OCR + DeepSeek Flash"), array("dsocrsp", "", "DeepSeek OCR + Flash sin pensar"),
    array("qwen38f", "", "Qwen3.8 Flash"), array("qwen37p", "", "Qwen3.7 Plus"), array("qwenocr", "", "Qwen3.5 OCR + Qwen3.8 Flash")
    );
$total_enlaces = count($enlaces);
for($i=1; $i<=$total_enlaces; $i++)
    {
    $e      = $enlaces[$i-1];
    $actual = ($e[0] == $clave_mod && ($e[0] != "haiku55" || $e[1] == "&esfuerzo=".$esfuerzo.($pensar ? "&pensar=1" : "")) && ($e[0] != "gem38f" || $e[1] == ($nivel != "" ? "&nivel=".$nivel : "")));
    echo '<a class="modelo'.($actual ? " actual" : "").'" target="_blank" href="'.esc_dsft($base_url."&modelo=".$e[0].$e[1]).'">'.esc_dsft($e[2]).'</a>';
    if($i == 5 || $i == 8 || $i == 12 || $i == 17 || $i == 20 || $i == 24)
        echo '<br>';
    }
echo '</div><div class="gris">Cada botón abre una pestaña y hace una lectura real (pagada). No se graba nada en DivaSOFT. Otro modelo: agrega a la dirección &amp;modelo=gemini&amp;id=gemini-..., &amp;modelo=openai&amp;id=gpt-..., &amp;modelo=glmv&amp;id=glm-..., &amp;modelo=deepseek&amp;id=deepseek-... o &amp;modelo=qwen&amp;id=qwen...</div>';

// Conexion (solo lectura).
mysqli_report(MYSQLI_REPORT_OFF);
include("variables_globales.php");
$link = @mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
if(!$link)
    {
    echo '<p class="mal">No se pudo conectar a la base.</p></div></body></html>';
    exit;
    }
mysqli_query($link, "SET CHARACTER SET utf8");

$sql  = "SELECT NOMBREARCHIVO, MIMETYPE, TAMANOBYTES FROM archivo_correo WHERE CODIGO = ?";
$stmt = mysqli_prepare($link, $sql);
mysqli_stmt_bind_param($stmt, "i", $codigo);
mysqli_stmt_execute($stmt);
mysqli_stmt_store_result($stmt);
if(mysqli_stmt_num_rows($stmt) == 0)
    {
    echo '<p class="mal">El adjunto '.$codigo.' no existe.</p></div></body></html>';
    exit;
    }
mysqli_stmt_bind_result($stmt, $nombre_archivo, $mimetype, $tamano);
mysqli_stmt_fetch($stmt);
mysqli_stmt_close($stmt);
$es_pdf = (stripos((string)$mimetype, "pdf") !== false || strtolower(pathinfo((string)$nombre_archivo, PATHINFO_EXTENSION)) == "pdf");

// FACTURA ORIGINAL: los renglones que trae el propio PDF (texto ordenado por posiciones, sin IA).
// Es la referencia principal: contra esto se compara lo que lee cada modelo.
$lineas_original = array();
$nota_original   = "";
if($es_pdf)
    {
    $stmt = mysqli_prepare($link, "SELECT ARCHIVO FROM archivo_correo WHERE CODIGO = ?");
    mysqli_stmt_bind_param($stmt, "i", $codigo);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    $pdf_original = "";
    mysqli_stmt_bind_result($stmt, $pdf_original);
    mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);
    // #106: si el archivo ya paso al disco del servidor, sale de ahi.
    $pdf_original = contenido_adjunto_prueba_dsft($link, $codigo, $pdf_original);
    $herramienta_original = "";
    $texto_original = texto_pdf_dsft((string)$pdf_original, $codigo, $herramienta_original);
    $pdf_original   = "";
    if(strpos($herramienta_original, "posiciones") === 0)
        {
        $lineas_original = lineas_factura_original_dsft($texto_original);
        $nota_original   = $herramienta_original;
        }
    }

// Referencia: lo que esta guardado hoy en DivaSOFT para este adjunto.
$referencia  = array();
$factura     = null;
$json_ref    = null;
$origen_ref  = "";
$resultado   = mysqli_query($link, "SELECT CODIGO AS CODIGO, NUMEROFACTURA AS NUMEROFACTURA, TOTAL AS TOTAL, FECHAFACTURACION AS FECHAFACTURACION, MODELOCLAUDE AS MODELOCLAUDE, RESPUESTACLAUDE2 AS RESPUESTACLAUDE2 FROM factura_finca WHERE CODIGOADJUNTO = ".$codigo." ORDER BY CODIGO DESC LIMIT 1");
if($resultado && mysqli_num_rows($resultado) > 0)
    {
    $factura  = mysqli_fetch_assoc($resultado);
    $json_ref = json_decode((string)$factura["RESPUESTACLAUDE2"], true);
    if($ref_ia && is_array($json_ref))
        {
        $referencia = lineas_json_dsft($json_ref);
        $origen_ref = "la primera lectura de la IA guardada, sin correcciones a mano";
        }
    else
        {
        $resultado_detalle = mysqli_query($link, "SELECT NUMEROCAJA AS NUMEROCAJA, VARIEDAD AS VARIEDAD, LARGO AS LARGO, TALLOSTOTAL AS TALLOSTOTAL, PRECIOUNITARIO AS PRECIOUNITARIO, PRECIOTOTAL AS PRECIOTOTAL FROM detalle_factura_finca WHERE CODIGOFACTURAFINCA = ".(int)$factura["CODIGO"]." AND ESTADO >= 0 ORDER BY NUMEROCAJA, INDICELINEA");
        if(!$resultado_detalle)
            $resultado_detalle = mysqli_query($link, "SELECT NUMEROCAJA AS NUMEROCAJA, VARIEDAD AS VARIEDAD, LARGO AS LARGO, TALLOSTOTAL AS TALLOSTOTAL, PRECIOUNITARIO AS PRECIOUNITARIO, PRECIOTOTAL AS PRECIOTOTAL FROM detalle_factura_finca WHERE CODIGOFACTURAFINCA = ".(int)$factura["CODIGO"]." ORDER BY NUMEROCAJA, INDICELINEA");
        $total_detalle = $resultado_detalle ? mysqli_num_rows($resultado_detalle) : 0;
        for($i=1; $i<=$total_detalle; $i++)
            {
            $d = mysqli_fetch_assoc($resultado_detalle);
            $referencia[] = array("CAJA" => $d["NUMEROCAJA"], "TIPO" => null, "PRODUCTO" => null, "VARIEDAD" => $d["VARIEDAD"], "LARGO" => $d["LARGO"], "TXR" => null,
                                  "RAMOS" => null, "TALLOS" => $d["TALLOSTOTAL"], "PRECIO" => $d["PRECIOUNITARIO"], "TOTAL" => $d["PRECIOTOTAL"], "ALERTA" => null);
            }
        $origen_ref = "las líneas que tiene hoy la factura en DivaSOFT (con las correcciones hechas a mano)";
        }
    }
mysqli_close($link);
// Por defecto la referencia es la FACTURA ORIGINAL (si el PDF trae texto). Lo guardado solo con &ref=guardado o &ref=ia.
$guardadas       = $referencia;
$contra_factura  = (!$ref_ia && !$ref_guardado && count($lineas_original) > 0);
if($contra_factura)
    {
    $referencia = $lineas_original;
    $origen_ref = "la FACTURA ORIGINAL (los renglones del propio PDF)";
    }
$etiqueta_ref    = $contra_factura ? "factura" : "guardado";
$nombre_guardado = ($factura !== null && trim((string)$factura["MODELOCLAUDE"]) != "") ? (string)$factura["MODELOCLAUDE"] : "IA";

$url_actual = "prueba_ia_modelos.php?codigo=".$codigo.($clave_mod != "" ? "&modelo=".$clave_mod."&esfuerzo=".$esfuerzo.($pensar ? "&pensar=1" : "").($id_libre != "" ? "&id=".rawurlencode($id_libre) : "").($nivel != "" ? "&nivel=".$nivel : "") : "");
echo '<h2>Adjunto</h2><div>'.esc_dsft($nombre_archivo).' — '.number_format((float)$tamano / 1024, 0).' KB';
if(count($lineas_original) > 0)
    echo '<br><b>Factura original</b> (texto del propio PDF, sin IA): <b>'.count($lineas_original).'</b> renglones de flor · suma <b>$'.number_format(suma_lineas_dsft($lineas_original), 2).'</b>. <span class="gris">'.esc_dsft($nota_original).'</span>';
else if($es_pdf)
    echo '<br><span class="mal">De este PDF no se pudieron sacar los renglones por posición (es escaneado o tiene otro formato): la comparación es contra lo guardado en DivaSOFT.</span>';
if($factura !== null)
    echo '<br>Guardado en DivaSOFT: factura <b>'.esc_dsft($factura["NUMEROFACTURA"]).'</b>, total <b>$'.numero_dsft($factura["TOTAL"], 2).'</b>, '.count($guardadas).' líneas, leída con <b>'.esc_dsft($nombre_guardado).'</b>.';
else
    echo '<br><span class="gris">Este adjunto no tiene factura guardada en DivaSOFT.</span>';
$url_ref = $url_actual.($trabajo != "" ? "&trabajo=".$trabajo : "");
echo '<br>Comparar contra: '
   . ($contra_factura ? '<b>la factura original</b>' : '<a href="'.esc_dsft($url_ref).'">la factura original</a>').' · '
   . ($ref_guardado ? '<b>lo guardado en DivaSOFT</b>' : '<a href="'.esc_dsft($url_ref."&ref=guardado").'">lo guardado en DivaSOFT</a>').' · '
   . ($ref_ia ? '<b>la primera lectura de la IA</b>' : '<a href="'.esc_dsft($url_ref."&ref=ia").'">la primera lectura de la IA</a>');
echo '</div>';

$derecha = '</div><div id="derecha"><iframe src="ver_adjunto.php?codigo='.$codigo.'"></iframe></div></body></html>';

if(!$es_pdf)
    {
    echo '<p class="mal">Este adjunto no es PDF. Esta prueba solo lee PDF por ahora.</p>'.$derecha;
    exit;
    }
if($clave_mod == "")
    {
    echo '<p>Elige un modelo arriba para leer esta factura.</p>'.$derecha;
    exit;
    }
$modelo = modelo_elegido_dsft($clave_mod, $id_libre);
if($modelo === null)
    {
    echo '<p class="mal">Falta el modelo o no es válido: agrega &amp;id=... a la dirección (por ejemplo &amp;id=gemini-3.6-flash).</p>'.$derecha;
    exit;
    }
$titulo_modelo = $modelo["nombre"].($clave_mod == "haiku55" ? " — esfuerzo ".$esfuerzo.($pensar ? ", pensando" : ", sin pensar") : "").(($modelo["tipo"] == "gemini" && $nivel != "") ? " — pensamiento ".$nivel : "");

// Sin trabajo: lanzar la lectura aparte (CLI en segundo plano) y esperar.
$archivo_resultado = $dir_trabajos."/prueba_ia_res_".$trabajo.".json";
if($trabajo == "")
    {
    $trabajo = bin2hex(random_bytes(12));
    $comando = "nohup php ".escapeshellarg(__FILE__)." ".$trabajo." ".(int)$codigo." ".escapeshellarg($clave_mod)." ".escapeshellarg($esfuerzo)." ".($pensar ? "1" : "0")." ".escapeshellarg($id_libre)." ".escapeshellarg($nivel)
             . " > ".escapeshellarg($dir_trabajos."/prueba_ia_log_".$trabajo.".txt")." 2>&1 &";
    exec($comando);
    $archivo_resultado = "";
    }
if($archivo_resultado == "" || !file_exists($archivo_resultado))
    {
    $url_trabajo = $url_actual.$ref_param."&trabajo=".$trabajo;
    echo '<h2>'.esc_dsft($titulo_modelo).'</h2>';
    echo '<div class="espera">Leyendo con <b>'.esc_dsft($modelo["id"]).'</b>… <span id="segundos">0</span> s</div>';
    echo '<div class="gris">Puede tardar varios minutos en facturas grandes. No hace falta recargar: la página se actualiza sola. Si recargas, no se vuelve a cobrar.</div>';
    echo '<div id="aviso" class="mal"></div>';
    echo '<script>
var inicio = Date.now();
var url_trabajo = '.json_encode($url_trabajo).';
if(window.history && window.history.replaceState)
    window.history.replaceState(null, "", url_trabajo);
setInterval(function()
    {
    var segundos = Math.round((Date.now() - inicio) / 1000);
    document.getElementById("segundos").textContent = segundos;
    if(segundos > 1200)
        document.getElementById("aviso").textContent = "Lleva más de 20 minutos: probablemente la lectura falló.";
    }, 1000);
setInterval(function()
    {
    var pedido = new XMLHttpRequest();
    pedido.open("GET", url_trabajo + "&listo=1&t=" + Date.now(), true);
    pedido.onload = function()
        {
        if(pedido.status == 200 && pedido.responseText == "1")
            window.location.href = url_trabajo;
        if(pedido.status == 401)
            document.getElementById("aviso").textContent = "La sesión expiró. Vuelve a ingresar a DivaSOFT y recarga esta página.";
        };
    pedido.send();
    }, 3000);
</script>'.$derecha;
    exit;
    }

$r = json_decode((string)file_get_contents($archivo_resultado), true);
if(!is_array($r))
    {
    echo '<p class="mal">No se pudo leer el resultado de la lectura.</p>'.$derecha;
    exit;
    }
$r = array_merge(resultado_vacio_dsft(), $r);

echo '<h2>'.esc_dsft($titulo_modelo).'</h2><div>';
echo 'Modelo <b>'.esc_dsft($modelo["id"]).'</b> · tiempo <b>'.numero_dsft($r["tiempo"], 1).' s</b> · tokens entrada '.number_format((float)$r["tokens_entrada"]).', salida '.number_format((float)$r["tokens_salida"]);
echo ' · costo <b>'.($r["costo"] === null ? "precio no cargado" : "$".number_format((float)$r["costo"], 4)).'</b>';
echo ' · fin: '.esc_dsft($r["fin"] == "" ? "-" : $r["fin"]);
if(is_array($r["pasos"]) && count($r["pasos"]) > 0)
    echo '<br><span class="gris">'.esc_dsft(implode(" · ", $r["pasos"])).'</span>';
if(in_array(strtolower((string)$r["fin"]), array("max_tokens", "length"), true))
    echo '<br><span class="mal">La respuesta se cortó por el límite de tokens: puede estar incompleta.</span>';
echo ' <a href="'.esc_dsft($url_actual.$ref_param).'">Volver a leer</a> <span class="gris">(se cobra de nuevo)</span></div>';

if(!$r["ok"])
    {
    echo '<p class="mal">Falló: '.esc_dsft($r["error"]).'</p>';
    echo '<details open><summary>Respuesta</summary><pre>'.esc_dsft(substr($r["texto"] != "" ? (string)$r["texto"] : (string)$r["crudo"], 0, 20000)).'</pre></details>'.$derecha;
    exit;
    }

$json     = $r["json"];
$lineas   = lineas_json_dsft($json);
$cabecera = (isset($json["CABECERA"]) && is_array($json["CABECERA"])) ? $json["CABECERA"] : array();
$logis    = (isset($json["LOGISTICA"]) && is_array($json["LOGISTICA"])) ? $json["LOGISTICA"] : array();
$cab_ref  = (is_array($json_ref) && isset($json_ref["CABECERA"]) && is_array($json_ref["CABECERA"])) ? $json_ref["CABECERA"] : array();
$log_ref  = (is_array($json_ref) && isset($json_ref["LOGISTICA"]) && is_array($json_ref["LOGISTICA"])) ? $json_ref["LOGISTICA"] : array();

// Control: suma de lineas + cargos - descuento + IVA contra el TOTAL leido.
$suma      = suma_lineas_dsft($lineas);
$total_cab = (isset($cabecera["TOTAL"]) && is_numeric($cabecera["TOTAL"])) ? (float)$cabecera["TOTAL"] : null;
$extras    = 0.0;
$campos_extra = array("CARGO_FLETE", "CARGO_CAJAS", "CARGO_OTROS", "IVA_VALOR", "DESCUENTO");
for($i=1; $i<=5; $i++)
    if(isset($cabecera[$campos_extra[$i-1]]) && is_numeric($cabecera[$campos_extra[$i-1]]))
        $extras += (($i == 5) ? -1 : 1) * abs((float)$cabecera[$campos_extra[$i-1]]);
echo '<h2>Control</h2><div>Este modelo: '.count($lineas).' líneas · suma de líneas <b>$'.number_format($suma, 2).'</b>';
if(abs($extras) >= 0.005)
    echo ' · cargos − descuento + IVA $'.number_format($extras, 2);
if($total_cab !== null)
    {
    $cuadra = (abs($suma + $extras - $total_cab) < 0.015);
    echo ' · TOTAL de la factura <b>$'.number_format($total_cab, 2).'</b> '.($cuadra ? '<span class="ok">✓ cuadra</span>' : '<span class="mal">✗ diferencia $'.number_format($suma + $extras - $total_cab, 2).'</span>');
    }
if(count($lineas_original) > 0)
    {
    $campos_estrictos = array("CAJA", "VARIEDAD", "LARGO", "TALLOS", "PRECIO", "TOTAL");
    echo '<br><b>Factura original: '.count($lineas_original).' renglones · suma $'.number_format(suma_lineas_dsft($lineas_original), 2).'</b>';
    if($factura !== null)
        {
        list($pareja_g, $sobrantes_g) = empareja_lineas_dsft($guardadas, $lineas_original, $campos_estrictos);
        $identicas_g   = 0;
        $total_guardadas = count($guardadas);
        for($i=1; $i<=$total_guardadas; $i++)
            if($pareja_g[$i-1] >= 0 && clave_linea_dsft($guardadas[$i-1], $campos_estrictos) == clave_linea_dsft($lineas_original[$pareja_g[$i-1]], $campos_estrictos))
                $identicas_g++;
        echo '<br>Guardado en DivaSOFT: '.$total_guardadas.' líneas · suma $'.number_format(suma_lineas_dsft($guardadas), 2).' · total $'.numero_dsft($factura["TOTAL"], 2)
           . ' · <b>'.$identicas_g.' idénticas a la factura original</b> (caja, variedad, medida, tallos, precio y total)';
        }
    }
else if($factura !== null)
    echo '<br>Guardado en DivaSOFT: '.count($guardadas).' líneas · suma $'.number_format(suma_lineas_dsft($guardadas), 2).' · total $'.numero_dsft($factura["TOTAL"], 2);
echo '</div>';

// Cabecera y logistica, al lado de la lectura original guardada.
echo '<h2>Cabecera</h2><table><tr><th>Campo</th><th>'.esc_dsft($modelo["nombre"]).'</th><th>Guardado ('.esc_dsft($nombre_guardado).', lectura original)</th></tr>';
$campos_cab = array("FINCA_PROVEEDOR", "NUMERO_FACTURA", "FECHA_FACTURACION", "CLIENTE_MARCACION", "SUBTOTAL", "DESCUENTO", "IVA_VALOR", "CARGO_FLETE", "CARGO_CAJAS", "CARGO_OTROS", "TOTAL");
$campos_log = array("PAIS_DESTINO", "MAWB", "HAWB", "DAE", "AEROLINEA", "FORWARDER");
$total_campos = count($campos_cab) + count($campos_log);
for($i=1; $i<=$total_campos; $i++)
    {
    $es_cab = ($i <= count($campos_cab));
    $campo  = $es_cab ? $campos_cab[$i-1] : $campos_log[$i-1-count($campos_cab)];
    $origen = $es_cab ? $cabecera : $logis;
    $origen_r = $es_cab ? $cab_ref : $log_ref;
    $v  = (isset($origen[$campo]) && !is_array($origen[$campo])) ? $origen[$campo] : null;
    $vr = (isset($origen_r[$campo]) && !is_array($origen_r[$campo])) ? $origen_r[$campo] : null;
    $distinto = (is_array($json_ref) && valor_comparable_dsft("X", $v) != valor_comparable_dsft("X", $vr));
    echo '<tr><td>'.esc_dsft($campo).'</td><td'.($distinto ? ' class="dif"' : '').'>'.esc_dsft($v === null ? "" : $v).'</td><td>'.esc_dsft($vr === null ? "" : $vr).'</td></tr>';
    }
echo '</table>';

// Detalle, linea por linea contra lo guardado.
list($pareja, $sobrantes) = empareja_lineas_dsft($lineas, $referencia, $contra_factura ? array("CAJA", "VARIEDAD", "LARGO", "RAMOS", "TALLOS", "PRECIO", "TOTAL") : null);
$hay_ref   = (count($referencia) > 0);
$iguales   = 0;
$distintas = 0;
$nuevas    = 0;
$filas     = "";
$campos_comp = array("VARIEDAD", "LARGO", "TALLOS", "PRECIO", "TOTAL");
$decimales_comp = array(0, 0, 0, 4, 2);
$total_lineas = count($lineas);
for($i=1; $i<=$total_lineas; $i++)
    {
    $l    = $lineas[$i-1];
    $ref  = ($pareja[$i-1] >= 0) ? $referencia[$pareja[$i-1]] : null;
    $difs = 0;
    $celdas = "";
    for($k=1; $k<=5; $k++)
        {
        $campo     = $campos_comp[$k-1];
        $decimales = $decimales_comp[$k-1];
        $dif = ($hay_ref && $ref !== null && valor_comparable_dsft($campo, $l[$campo]) != valor_comparable_dsft($campo, $ref[$campo]));
        if($dif)
            $difs++;
        $texto = ($campo == "VARIEDAD") ? esc_dsft($l[$campo]) : numero_dsft($l[$campo], $decimales);
        if($dif) 
            $texto .= '<small class="ref">'.$etiqueta_ref.': '.(($campo == "VARIEDAD") ? esc_dsft($ref[$campo]) : numero_dsft($ref[$campo], $decimales)).'</small>';
        $celdas .= '<td class="'.($campo == "VARIEDAD" ? "" : "num").($dif ? " dif" : "").'">'.$texto.'</td>';
        if($campo == "LARGO")
            {
            $dif_ramos = ($contra_factura && $ref !== null && valor_comparable_dsft("RAMOS", $l["RAMOS"]) != valor_comparable_dsft("RAMOS", $ref["RAMOS"]));
            if($dif_ramos)
                $difs++;
            $celdas .= '<td class="num">'.numero_dsft($l["TXR"], 0).'</td><td class="num'.($dif_ramos ? " dif" : "").'">'.numero_dsft($l["RAMOS"], 0).($dif_ramos ? '<small class="ref">factura: '.numero_dsft($ref["RAMOS"], 0).'</small>' : '').'</td>';
            }
        }
    $dif_caja = ($contra_factura && $ref !== null && valor_comparable_dsft("CAJA", $l["CAJA"]) != valor_comparable_dsft("CAJA", $ref["CAJA"]));
    if($dif_caja)
        $difs++;
    $clase  = "igual";
    $estado = "✓";
    if(!$hay_ref)
        $estado = "";
    else if($ref === null)
        {
        $nuevas++;
        $clase  = "nueva";
        $estado = $contra_factura ? "no está en la factura" : "no está guardada";
        }
    else if($difs > 0)
        {
        $distintas++;
        $clase  = "distinta";
        $estado = "✗";
        }
    else
        $iguales++;
    $filas .= '<tr class="'.$clase.'"><td class="num">'.$i.'</td><td'.($dif_caja ? ' class="dif"' : '').'>'.esc_dsft($l["CAJA"]).($dif_caja ? '<small class="ref">factura: '.esc_dsft($ref["CAJA"]).'</small>' : '').'</td><td>'.esc_dsft($l["TIPO"]).'</td><td>'.esc_dsft($l["PRODUCTO"]).'</td>'
            . $celdas.'<td>'.esc_dsft($l["ALERTA"]).'</td><td class="estado">'.$estado.'</td></tr>';
    }
$total_sobrantes = count($sobrantes);
for($i=1; $i<=$total_sobrantes; $i++)
    {
    $ref = $referencia[$sobrantes[$i-1]];
    $filas .= '<tr class="falta"><td></td><td>'.esc_dsft($ref["CAJA"]).'</td><td></td><td></td><td>'.esc_dsft($ref["VARIEDAD"]).'</td><td class="num">'.numero_dsft($ref["LARGO"], 0).'</td><td></td><td class="num">'.numero_dsft($ref["RAMOS"], 0).'</td>'
            . '<td class="num">'.numero_dsft($ref["TALLOS"], 0).'</td><td class="num">'.numero_dsft($ref["PRECIO"], 4).'</td><td class="num">'.numero_dsft($ref["TOTAL"], 2).'</td><td>'.($contra_factura ? 'Está en la factura original y este modelo no la leyó' : 'Está guardada en DivaSOFT y este modelo no la leyó').'</td><td class="estado mal">falta</td></tr>';
    }
echo '<h2>Detalle</h2>';
if($hay_ref)
    {
    echo '<div>Comparado contra '.esc_dsft($origen_ref).': <span class="ok">'.$iguales.' iguales</span> · <span class="mal">'.$distintas.' distintas</span> · <span class="mal">'.$nuevas.($contra_factura ? ' que no están en la factura' : ' que no están guardadas').'</span> · <span class="mal">'.$total_sobrantes.' que faltan</span>.</div>';
    if($contra_factura)
        echo '<div class="gris">Número grande = lo que leyó este modelo. "factura:" = lo que dice la factura original (texto del propio PDF, con la medida calculada por posición). Rojo = el modelo se equivocó en ese dato. Azul = línea que el modelo escribió y no está en la factura. Amarillo = renglón de la factura que el modelo se saltó. Se compara caja, variedad, medida, ramos, tallos, precio y total.</div>';
    else
        echo '<div class="gris">Número grande = lo que leyó este modelo. "guardado:" = lo que tiene DivaSOFT ('.esc_dsft($nombre_guardado).'). OJO: lo guardado puede tener errores; esta comparación NO es contra la factura. Azul = línea que este modelo leyó y no está guardada. Amarillo = línea guardada que este modelo no leyó.</div>';
    }
echo '<table><tr><th>#</th><th>CAJA</th><th>TIPO</th><th>PROD</th><th>VARIEDAD</th><th>CM</th><th>T/R</th><th>RAMOS</th><th>TALLOS</th><th>PRECIO</th><th>TOTAL</th><th>ALERTA</th><th></th></tr>'.$filas.'</table>';

if(isset($json["ALERTAS"]) && is_array($json["ALERTAS"]) && count($json["ALERTAS"]) > 0)
    {
    echo '<h2>Alertas del modelo</h2><ul>';
    $total_alertas = count($json["ALERTAS"]);
    for($i=1; $i<=$total_alertas; $i++)
        echo '<li>'.esc_dsft(is_array($json["ALERTAS"][$i-1]) ? json_encode($json["ALERTAS"][$i-1]) : $json["ALERTAS"][$i-1]).'</li>';
    echo '</ul>';
    }
if(isset($r["markdown"]))
    echo '<details><summary>Texto que se le pasó al modelo (OCR o texto ordenado del PDF)</summary><pre>'.esc_dsft($r["markdown"]).'</pre></details>';
echo '<details><summary>JSON completo del modelo</summary><pre>'.esc_dsft(json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)).'</pre></details>';
echo $derecha;