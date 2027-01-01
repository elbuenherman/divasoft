<?php
// Sesion obligatoria ANTES de cualquier dispatch (incluido el POST de
// subir_archivo_factura_dsft): sin sesion responde 401 y no ejecuta nada.
// No hay funciones que se llamen legitimamente sin sesion (todas las llamadas
// salen de consolas con sesion iniciada).  
// #105 (parte 3): la sesion se LEE SIN BLOQUEARLA (sin session_start): las
// llamadas en paralelo de una pantalla no se esperan entre si ni esperan a otra
// pagina o reporte del mismo usuario. $_SESSION queda igual que antes (se lee,
// no se escribe) y sin sesion la respuesta es la misma (401). La mantiene viva
// la barra (mantiene_sesion.php). PARA APAGARLO RAPIDO: poner 0 aqui abajo
// (vuelve al metodo de siempre, con session_start).
$sesion_sin_bloqueo_dsft = 1;
require(__DIR__."/sesion_requerida_dsft.php");
include("variables_globales.php");         
include("funciones.php");                
include("funciones_v2.php");    
// ini_set('display_errors', 1);  
// error_reporting(E_ALL); 
// #110 (parte B): PERMISO POR FUNCION. Antes de despachar (tambien antes del
// POST con archivo de aqui abajo) se comprueba que el usuario tenga uno de los
// permisos de las consolas que usan la funcion pedida. La tabla esta en
// permisos_funciones_dsft.php y la comprobacion en funciones_v2.php
// (exige_permiso_funcion_dsft). Segun el parametro general 14: 0 = no
// comprueba, 1 = solo registra, 2 = bloquea (403). Si falta el archivo de la
// tabla o la funcion, no comprueba nada (queda como antes).
// PARA APAGARLO RAPIDO, sin subir nada:
//     UPDATE parametros_generales SET VALOR1 = '0' WHERE CODIGO = 14;
if(is_file(__DIR__."/permisos_funciones_dsft.php"))
    include_once(__DIR__."/permisos_funciones_dsft.php");
if(function_exists("exige_permiso_funcion_dsft"))
    exige_permiso_funcion_dsft((isset($_POST["funcion"]) && $_POST["funcion"] == "subir_archivo_factura_dsft") ? "subir_archivo_factura_dsft" : (isset($_REQUEST['funcion']) ? $_REQUEST['funcion'] : ""));

// Dispatch POST con archivo: detectado antes del flujo normal porque
// usa $_FILES en vez de los $parametroN tradicionales.
if(isset($_POST["funcion"]) && $_POST["funcion"] == "subir_archivo_factura_dsft")
    {
    echo subir_archivo_factura_dsft();
    exit;
    }
 
$funcion = $_REQUEST['funcion'];
if (isset($_REQUEST['parametro1'])) $parametro1 = urldecode($_REQUEST['parametro1']);
if (isset($_REQUEST['parametro2'])) $parametro2 = $_REQUEST['parametro2'];
if (isset($_REQUEST['parametro3'])) $parametro3 = urldecode($_REQUEST['parametro3']);
if (isset($_REQUEST['parametro4'])) $parametro4 = urldecode($_REQUEST['parametro4']);
if (isset($_REQUEST['parametro5'])) $parametro5 = $_REQUEST['parametro5'];
if (isset($_REQUEST['parametro6'])) $parametro6 = $_REQUEST['parametro6'];
if (isset($_REQUEST['parametro7'])) $parametro7 = urldecode($_REQUEST['parametro7']);
if (isset($_REQUEST['parametro8'])) $parametro8 = $_REQUEST['parametro8'];
if (isset($_REQUEST['parametro9'])) $parametro9 = $_REQUEST['parametro9'];
if (isset($_REQUEST['parametro10'])) $parametro10 = $_REQUEST['parametro10'];
if (isset($_REQUEST['parametro11'])) $parametro11 = $_REQUEST['parametro11'];
if (isset($_REQUEST['parametro12'])) $parametro12 = $_REQUEST['parametro12'];
if (isset($_REQUEST['parametro13'])) $parametro13 = $_REQUEST['parametro13'];
if (isset($_REQUEST['parametro14'])) $parametro14 = $_REQUEST['parametro14'];
if (isset($_REQUEST['parametro15'])) $parametro15 = $_REQUEST['parametro15'];
if (isset($_REQUEST['parametro16'])) $parametro16 = $_REQUEST['parametro16'];
if (isset($_REQUEST['parametro17'])) $parametro17 = $_REQUEST['parametro17'];
if (isset($_REQUEST['parametro18'])) $parametro18 = urldecode($_REQUEST['parametro18']);
if (isset($_REQUEST['parametro19'])) $parametro19 = $_REQUEST['parametro19'];
if (isset($_REQUEST['parametro20'])) $parametro20 = $_REQUEST['parametro20'];
if (isset($_REQUEST['parametro21'])) $parametro21 = $_REQUEST['parametro21'];
if (isset($_REQUEST['parametro22'])) $parametro22 = $_REQUEST['parametro22'];


// Funciones XML
function array2xml($array, $xml = false){
    if($xml === false) $xml = new SimpleXMLElement('<root/>');
    foreach($array as $key => $value)
        {
        if(is_array($value))
            array2xml($value, $xml->addChild($key));
        else
            $xml->$key = $value;
        }
    return $xml->asXML();
}

// Funciones Ajax
// BUSQUEDAS PREDICTIVAS
// PRODUCTO
if($funcion == 'busqueda_predictiva_producto') echo busqueda_predictiva_producto($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6,$parametro7);
if($funcion == 'busqueda_producto_x_nombre') echo busqueda_producto_x_nombre($parametro1);
if($funcion == 'busqueda_producto_x_codigo') echo busqueda_producto_x_codigo($parametro1);
// PROVEEDORES
if($funcion == 'busqueda_predictiva_proveedor') echo busqueda_predictiva_proveedor($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6,$parametro7);
if($funcion == 'busqueda_proveedor_x_nombre') echo busqueda_proveedor_x_nombre($parametro1);
if($funcion == 'busqueda_proveedor_x_codigo') echo busqueda_proveedor_x_codigo($parametro1);
// PAISES
if($funcion == 'busqueda_predictiva_pais') echo busqueda_predictiva_pais($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6,$parametro7);
if($funcion == 'busqueda_pais_x_nombre') echo busqueda_pais_x_nombre($parametro1);
if($funcion == 'busqueda_pais_x_codigo') echo busqueda_pais_x_codigo($parametro1);
// BANCO
if($funcion == 'busqueda_predictiva_banco') echo busqueda_predictiva_banco($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6,$parametro7);
if($funcion == 'busqueda_banco_x_nombre') echo busqueda_banco_x_nombre($parametro1);
if($funcion == 'busqueda_banco_x_codigo') echo busqueda_banco_x_codigo($parametro1);
// PAIS
// funcion devuelve_pais por codigo
if($funcion == 'devuelve_pais')
    echo devuelve_pais_por_codigo($parametro1);
	
// Función busca_pais Devuelve 1 si econtro el pais
if($funcion == 'busca_pais')
	echo busca_pais($parametro1);

// Función inserta_pais Devuelve 1 si se inserta el país, 2 si estaba repetido
if($funcion == 'inserta_pais')
	echo inserta_pais($parametro1,$parametro2);	
	
// Función inserta_pais Devuelve 1 si se inserta el país, 2 si estaba repetido
if($funcion == 'elimina_pais')
	echo elimina_pais($parametro1);	
	
// USUARIO
// funcion devuelve_usuario por codigo
if($funcion == 'devuelve_usuario')
	echo array2xml(devuelve_usuario_por_codigo($parametro1));
	
// Función busca_pais Devuelve 1 si econtro el usuario
if($funcion == 'busca_pais')
	echo busca_pais($parametro1);

// Función inserta_pais Devuelve 1 si se inserta el usuario, 2 si estaba repetido
if($funcion == 'inserta_usuario')
	echo inserta_usuario($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6);	
	
// Función inserta_pais Devuelve 1 si se inserta el usuario, 2 si estaba repetido
if($funcion == 'elimina_usuario')
	echo elimina_usuario($parametro1);	

	
	
// CIUDAD    
// funcion devuelve_ciudad por codigo
if($funcion == 'devuelve_ciudad')
	echo array2xml(devuelve_ciudad_por_codigo($parametro1));
	
// Función busca_ciudad Devuelve 1 si econtro el usuario
if($funcion == 'busca_ciudad')
	echo busca_ciudad($parametro1);

// Función inserta_ciudad Devuelve 1 si se inserta la ciudad, 2 si estaba repetido
if($funcion == 'inserta_ciudad')
	echo inserta_ciudad($parametro1,$parametro2,$parametro3);	
	
// Función elimina_ciudad Devuelve 1 si se inserta la ciudad, 2 si estaba repetido
if($funcion == 'elimina_ciudad')
	echo elimina_ciudad($parametro1);	
	
// BANCO
// funcion devuelve_banco por codigo
if($funcion == 'devuelve_banco')
	echo array2xml(devuelve_banco_por_codigo($parametro1));
	
// Función busca_banco Devuelve 1 si econtro el usuario
if($funcion == 'busca_banco')
	echo busca_banco($parametro1);

// Función inserta_banco inserta_banco 1 si se inserta la ciudad, 2 si estaba repetido
if($funcion == 'inserta_banco')
	echo inserta_banco($parametro1,$parametro2,$parametro3);	
	
// Función elimina_banco Devuelve 1 si se inserta la ciudad, 2 si estaba repetido
if($funcion == 'elimina_banco')
	echo elimina_banco($parametro1);	

// TIPO PROVEEDOR
// funcion devuelve_tipo_proveedor por codigo
if($funcion == 'devuelve_tipo_proveedor')
	echo array2xml(devuelve_tipo_proveedor_por_codigo($parametro1));
	
// Función busca_tipo_proveedor Devuelve 1 si econtro el registro
if($funcion == 'busca_tipo_proveedor')
	echo busca_tipo_proveedor($parametro1);

// Función inserta_tipo_proveedor inserta_banco 1 si se inserta, 2 si estaba repetido
if($funcion == 'inserta_tipo_proveedor')
	echo inserta_tipo_proveedor($parametro1,$parametro2);	
	
// Función elimina_tipo_proveedor
if($funcion == 'elimina_tipo_proveedor')
	echo elimina_tipo_proveedor($parametro1);

// PROVEEDOR
// funcion devuelve_banco por codigo
if($funcion == 'devuelve_proveedor')
	echo array2xml(devuelve_proveedor_por_codigo($parametro1));
//	
//// Función busca_banco Devuelve 1 si econtro el usuario
//if($funcion == 'busca_banco')
//	echo busca_banco($parametro1);
//
// Función inserta_banco inserta_banco 1 si se inserta la ciudad, 2 si estaba repetido
if($funcion == 'inserta_proveedor')
	echo inserta_proveedor($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6,$parametro7,$parametro8,$parametro9,$parametro10,$parametro11,$parametro12,$parametro13,$parametro14,$parametro15,$parametro16,$parametro17,$parametro18,$parametro19,$parametro20,$parametro21);		
// Función elimina_proveedor Devuelve 1 si se inserta el resgitsro, 2 si estaba repetido
if($funcion == 'elimina_proveedor')
	echo elimina_proveedor($parametro1);	

// CATEGORIA PRODUCTO
// funcion devuelve_banco por codigo
if($funcion == 'devuelve_categoria')
	echo array2xml(devuelve_categoria_por_codigo($parametro1));
//	
//// Función busca_banco Devuelve 1 si econtro el usuario
//if($funcion == 'busca_banco')
//	echo busca_banco($parametro1);
//
// Función inserta_categoria 1 si se inserta la ciudad, 2 si estaba repetido
if($funcion == 'inserta_categoria')
        echo inserta_categoria($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6);

//// Función elimina_categoria Devuelve 1 si se inserta el resgitsro, 2 si estaba repetido
if($funcion == 'elimina_categoria')
	echo elimina_categoria($parametro1);	

// CATEGORIA PRODUCTO
// funcion devuelve_banco por codigo
if($funcion == 'devuelve_producto')
	echo array2xml(devuelve_producto_por_codigo($parametro1));
//	
//// Función busca_banco Devuelve 1 si econtro el usuario
//if($funcion == 'busca_banco')
//	echo busca_banco($parametro1);
//
// Función inserta_producto 1 si se inserta la ciudad, 2 si estaba repetido
if($funcion == 'inserta_producto')
        echo inserta_producto($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6,$parametro7,$parametro8,$parametro9,$parametro10,$parametro11,$parametro12,$parametro13,$parametro14,$parametro15,$parametro16,$parametro17,$parametro18);
// Función inserta_producto_quick 1 si se inserta la ciudad, 2 si estaba repetido
if($funcion == 'inserta_producto_quick')
        echo inserta_producto_quick($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6,$parametro7,$parametro8,$parametro9,$parametro10,$parametro11,$parametro12,$parametro13,$parametro14,$parametro15,$parametro16,$parametro17,$parametro18);

//
////// Función elimina_producto Devuelve 1 si se inserta el resgitsro, 2 si estaba repetido
if($funcion == 'elimina_producto')
	echo elimina_producto($parametro1);

// PRODUCTOS POR FINCA
if($funcion == 'carga_productos')
	echo carga_productos($parametro1,$parametro2,$parametro3,$parametro4,$parametro5);

// Función para chequear y des-chequear los input ckeck de productos por proveedor/finca
if($funcion == 'check_productos')
	echo check_productos($parametro1,$parametro2,$parametro3);
// Función para cargar los filtros de productos por proveedor/finca
if($funcion == 'carga_productos_filtros')
	echo carga_productos_filtros();
// Función para filtrar los proveedores por filtro
if($funcion == 'actualiza_proveedores')
	actualiza_proveedores($parametro1,$parametro2);

// PERMISOS
// Función inserta_permiso 1 si se inserta, 2 si estaba repetido
if($funcion == 'inserta_permiso')
        echo inserta_permiso($parametro1,$parametro2,$parametro3,$parametro4,$parametro5);
// funcion devuelve_permiso por codigo
if($funcion == 'devuelve_permiso')
	echo array2xml(devuelve_permiso_por_codigo($parametro1));
// Función para cargar los permisos de usuarios 
if($funcion == 'carga_permisos_usuarios')
	echo carga_permisos_usuarios($parametro1);
// Función para chequear y des-chequear los input ckeck de permisos por usuairo
if($funcion == 'check_permisos')
	echo check_permisos($parametro1,$parametro2,$parametro3);
// Función para copiar un usuario los permisos de un usuario dentro de otro
if($funcion == 'copia_permisos')
	echo copia_permisos($parametro1,$parametro2);

// CATEGORIAS DE PRODUCTOS PARA FACTURACION
// funcion devuelve_categoria_producto_facturacion por codigo
if($funcion == 'devuelve_categoria_producto_facturacion')
	echo array2xml(devuelve_categoria_producto_facturacion($parametro1));
// Función inserta_categoria 1 si se inserta la ciudad, 2 si estaba repetido
if($funcion == 'inserta_categoria_producto_facturacion')
        echo inserta_categoria_producto_facturacion($parametro1,$parametro2,$parametro3);
////// Función elimina_catgeoria_producto_facturacion Devuelve 1 si se inserta el resgitsro, 2 si estaba repetido
if($funcion == 'elimina_catgeoria_producto_facturacion')
	echo elimina_catgeoria_producto_facturacion($parametro1);

// MARCACIONES
// funcion devuelve_marcacion por codigo
if($funcion == 'devuelve_marcacion')
	echo array2xml(devuelve_marcacion($parametro1));
// Función inserta_marcacion 1 si se inserta la ciudad, 2 si estaba repetido
if($funcion == 'inserta_marcacion')
        echo inserta_marcacion($parametro1,$parametro2,$parametro3);
////// Función elimina_marcacion Devuelve 1 si se inserta el resgitsro, 2 si estaba repetido
if($funcion == 'elimina_marcacion')
	echo elimina_marcacion($parametro1);

// CLIENTES
// funcion devuelve_cliente por codigo
if($funcion == 'devuelve_cliente')
	echo array2xml(devuelve_cliente($parametro1));
// Función inserta_cliente 1 si se inserta 2 si estaba repetido
if($funcion == 'inserta_cliente')
        echo inserta_cliente($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6,$parametro7,$parametro8,$parametro9);
////// Función elimina_cliente Devuelve 1 si se inserta el resgitsro, 2 si estaba repetido
if($funcion == 'elimina_cliente')
	echo elimina_cliente($parametro1);

//PAGOS
if($funcion == 'ingresa_pago')
	echo ingresa_pago($parametro1,$parametro2,$parametro3,$parametro4,$parametro5);
if($funcion == 'devuelve_pago')
	echo array2xml(devuelve_pago_por_codigo($parametro1));
if($funcion == 'devuelve_pago_proceso')
	echo array2xml(devuelve_pago_proceso($parametro1));
if($funcion == 'devuelve_pago_proceso_edicion')
	echo array2xml(devuelve_pago_proceso_edicion($parametro1));
if($funcion == 'elimina_pago')
	echo elimina_pago($parametro1);
if($funcion == 'carga_pagos_pendientes')
	echo carga_pagos_pendientes($parametro1);
if($funcion == 'modifica_pago')
	echo modifica_pago($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6);
if($funcion == 'procesa_pago')
	echo procesa_pago($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6,$parametro7);
if($funcion == 'retornar_pago')
	echo retornar_pago($parametro1);
if($funcion == 'carga_pagos_procesados')
	echo carga_pagos_procesados($parametro1,$parametro2,$parametro3);
// SUBSCRIPCIONES
if($funcion == 'devuelve_suscripcion')
    echo array2xml(devuelve_suscripcion($parametro1));
if($funcion == 'elimina_suscripcion')
    echo elimina_suscripcion($parametro1);
if($funcion == 'inserta_suscripcion')
    echo inserta_suscripcion($parametro1,$parametro2,$parametro3,$parametro4,$parametro5,$parametro6);
if($funcion == 'check_email') 
    echo check_email($parametro1,$parametro2);

////   
if($funcion == 'extraer_correos_facturas')
    echo extraer_correos_facturas($parametro1,$parametro2);
if($funcion == 'progreso_extraccion')
    {
    $ruta_progreso_extr = "/home/u154-6g3keph3vtcn/www/dienersoft.com/public_html/carpeta/divasoft1/Develop2026/tmp_progreso_extraccion.json";
    if(file_exists($ruta_progreso_extr))
        echo file_get_contents($ruta_progreso_extr);
    else
        echo '{"estado":"inactivo"}';
    }
if($funcion == 'procesar_factura_web')
    echo procesar_factura_web($parametro1);
if($funcion == 'asignar_factura_consolidado_dsft')
    echo asignar_factura_consolidado_dsft($parametro1, $parametro2);
if($funcion == 'desasignar_factura_consolidado_dsft')
    echo desasignar_factura_consolidado_dsft($parametro1);
if($funcion == 'progreso_factura')
    {
    $ruta_progreso_fac = "/home/u154-6g3keph3vtcn/www/dienersoft.com/public_html/carpeta/divasoft1/Develop2026/tmp_progreso_factura.json";
    $codigo_adj_fac    = isset($parametro1) ? (int)$parametro1 : 0;
    $ruta_output_fac   = "/home/u154-6g3keph3vtcn/www/dienersoft.com/public_html/carpeta/divasoft1/Develop2026/tmp_factura_output_".$codigo_adj_fac.".txt";

    // Si el archivo de output existe, el proceso CLI ya emitio algo. Buscar
    // marca de fin "=== FIN ===" o "Fatal error" para detectar si termino.
    if($codigo_adj_fac > 0 && file_exists($ruta_output_fac))
        {
        $contenido_out = file_get_contents($ruta_output_fac);
        if(strpos($contenido_out, "=== FIN ===") !== false)
            {
            // Buscar el CODIGO de factura_finca en el output.
            $codigo_ff_fac = 0;
            if(preg_match('/INSERT en factura_finca: CODIGO=(\d+)/', $contenido_out, $m_fac))
                $codigo_ff_fac = (int)$m_fac[1];
            echo json_encode(array(
                "estado"         => "finalizado",
                "mensaje"        => "Procesamiento completado",
                "codigo_factura" => $codigo_ff_fac
                ));
            // Limpiar archivo temporal para que la proxima corrida arranque limpia.
            unlink($ruta_output_fac);
            }
        else if(strpos($contenido_out, "Fatal error") !== false)
            {
            echo json_encode(array(
                "estado"  => "error",
                "mensaje" => "Error fatal en el procesamiento"
                ));
            unlink($ruta_output_fac);
            }
        else
            {
            // Proceso aun corriendo: devolver progreso normal.
            if(file_exists($ruta_progreso_fac))
                echo file_get_contents($ruta_progreso_fac);
            else
                echo '{"estado":"inactivo"}';
            }
        }
    else
        {
        // No hay archivo de output todavia (proceso recien lanzado o nunca).
        if(file_exists($ruta_progreso_fac))
            echo file_get_contents($ruta_progreso_fac);
        else
            echo '{"estado":"inactivo"}';
        }
    }
// Consola de correos: rango por defecto del calendario y opciones del selector.
if($funcion == 'texto_rango_correos_por_defecto_dsft')
    echo texto_rango_correos_por_defecto_dsft();
if($funcion == 'opciones_consolidado_filtro_dsft')
    echo opciones_consolidado_filtro_dsft($parametro1, $parametro2);
if($funcion == 'lista_correos_facturas')
    echo lista_correos_facturas($parametro1, $parametro2, $parametro3, $parametro4);

// CLIENTES (consola nueva _dsft - independiente del legacy)
if($funcion == 'lista_clientes_dsft')
    echo lista_clientes_dsft($parametro1, $parametro2);
if($funcion == 'devuelve_cliente_dsft')
    echo devuelve_cliente_dsft($parametro1);
if($funcion == 'graba_cliente_dsft')
    echo graba_cliente_dsft($parametro1, $parametro2, $parametro3, $parametro4, $parametro5, $parametro6, $parametro7, $parametro8, $parametro9, $parametro10, $parametro11, $parametro12, $parametro13);
if($funcion == 'elimina_cliente_dsft')
    echo elimina_cliente_dsft($parametro1, $parametro2);
// #099: la trazabilidad de un elemento (la tablita de eventos). Solo consulta.
// parametro1: CONSOLIDADO, FACTURA, CLIENTE, MARCACION, TRUCK, PROVEEDOR,
// INVOICE, CORREO, CUENTA, TIPOCOBRO o TIPOPRODUCTO; parametro2: su codigo;
// parametro3: solo en CUENTA (CLIENTE, FINCA o COMISIONISTA).
if($funcion == 'muestra_trazabilidad')
    echo muestra_trazabilidad(isset($parametro1) ? $parametro1 : "", isset($parametro2) ? $parametro2 : 0, isset($parametro3) ? $parametro3 : "");
if($funcion == 'trazabilidad_cliente_dsft')
    echo trazabilidad_cliente_dsft($parametro1);

// TRUCKS (consola nueva _dsft)
if($funcion == 'lista_trucks_dsft')
    echo lista_trucks_dsft($parametro1, $parametro2);
if($funcion == 'devuelve_truck_dsft')
    echo devuelve_truck_dsft($parametro1);
if($funcion == 'graba_truck_dsft')
    echo graba_truck_dsft($parametro1, $parametro2, $parametro3, $parametro4, $parametro5, $parametro6, $parametro7);
if($funcion == 'elimina_truck_dsft')
    echo elimina_truck_dsft($parametro1, $parametro2);
if($funcion == 'trazabilidad_truck_dsft')
    echo trazabilidad_truck_dsft($parametro1);

// MARCACIONES (consola nueva _dsft)
if($funcion == 'lista_marcaciones_dsft')
    echo lista_marcaciones_dsft($parametro1, $parametro2);
if($funcion == 'devuelve_marcacion_dsft')
    echo devuelve_marcacion_dsft($parametro1);
// #082: el usuario sale de la sesion (antes venia de la consola en parametro7,
// que ya no se usa); parametro11 a 14: correos y comisionista.
if($funcion == 'graba_marcacion_dsft')
    echo graba_marcacion_dsft($parametro1, $parametro2, $parametro3, $parametro4, $parametro5, $parametro6, (int)$_SESSION['s_codigo'], $parametro8, $parametro9, $parametro10,
        isset($parametro11) ? $parametro11 : "", isset($parametro12) ? $parametro12 : "", isset($parametro13) ? $parametro13 : 0, isset($parametro14) ? $parametro14 : "");
if($funcion == 'lista_comisionistas_dsft')
    echo lista_comisionistas_dsft();
// ENVIO POR CORREO (#082): invoice y packing por guia. Preparar arma lo que se
// muestra en el SI / NO; enviar (POST) vuelve a armar todo en el servidor. El
// usuario sale de la sesion, nunca del navegador.
if($funcion == 'preparar_envio_invoice_dsft')
    echo preparar_envio_invoice_dsft($parametro1);
if($funcion == 'enviar_invoice_correo_dsft')
    echo enviar_invoice_correo_dsft(isset($_POST['codigo']) ? $_POST['codigo'] : 0, (int)$_SESSION['s_codigo'], isset($_POST['huella']) ? (string)$_POST['huella'] : null);
// #098: alertas del invoice antes de generar o enviar, y el aviso de que la
// persona continuo con ellas (el usuario sale de la sesion).
if($funcion == 'alertas_invoice_json_dsft')
    echo alertas_invoice_json_dsft(isset($parametro1) ? $parametro1 : 0);
if($funcion == 'continuar_con_alertas_invoice_dsft')
    echo continuar_con_alertas_invoice_dsft(isset($_POST['codigo']) ? $_POST['codigo'] : 0, isset($_POST['accion']) ? $_POST['accion'] : "", isset($_POST['huella']) ? $_POST['huella'] : "", (int)$_SESSION['s_codigo']);
if($funcion == 'preparar_envio_packing_dsft')
    echo preparar_envio_packing_dsft($parametro1);
if($funcion == 'enviar_packing_correo_dsft')
    echo enviar_packing_correo_dsft(isset($_POST['codigo']) ? $_POST['codigo'] : 0, (int)$_SESSION['s_codigo']);
// BALANCE (#083, #084): el dialogo de transmitir (preparar, GET) y lo que
// graba (transmitir y devolver) solo por POST. Al transmitir, correo = 1 envia
// el invoice al cliente y packing = 1 el packing de cada guia al cliente y al
// truck. El usuario sale de la sesion, nunca del navegador.
if($funcion == 'preparar_transmision_balance_dsft')
    echo preparar_transmision_balance_dsft($parametro1);
if($funcion == 'transmitir_balance_consolidado_dsft')
    echo transmitir_balance_consolidado_dsft(isset($_POST['codigo']) ? $_POST['codigo'] : 0, (int)$_SESSION['s_codigo'],
        isset($_POST['correo']) ? $_POST['correo'] : 0, isset($_POST['packing']) ? $_POST['packing'] : 0);
// #084 complemento 1: corregir NUMEROFACTURA, FECHAFACTURACION, TOTAL o
// CARGOCAJAS de una factura de finca (solo por POST; el usuario sale de la
// sesion).
if($funcion == 'actualizar_cabecera_factura_finca_dsft')
    echo actualizar_cabecera_factura_finca_dsft(isset($_POST['codigo']) ? $_POST['codigo'] : 0, isset($_POST['campo']) ? $_POST['campo'] : "",
        isset($_POST['valor']) ? $_POST['valor'] : "", (int)$_SESSION['s_codigo']);
if($funcion == 'devolver_balance_dsft')
    echo devolver_balance_dsft(isset($_POST['consolidado']) ? $_POST['consolidado'] : 0, isset($_POST['movimiento']) ? $_POST['movimiento'] : 0,
        isset($_POST['motivo']) ? $_POST['motivo'] : "", (int)$_SESSION['s_codigo']);
// BALANCES, ETAPA 2 (#085, consola_balances_dsft.php): el resumen y el estado
// de cuenta por GET; lo que graba (agregar y anular), solo por POST. El
// usuario sale de la sesion, nunca del navegador, y cada funcion exige el
// permiso 55 (y el 56 para AJUSTE y SALDO INICIAL). El Excel y el PDF
// escriben sus headers y el archivo.
if($funcion == 'resumen_cuentas_balance_dsft')
    echo resumen_cuentas_balance_dsft(isset($parametro1) ? $parametro1 : "", (int)$_SESSION['s_codigo']);
if($funcion == 'estado_cuenta_balance_dsft')
    echo estado_cuenta_balance_dsft(isset($parametro1) ? $parametro1 : "", isset($parametro2) ? $parametro2 : 0, isset($parametro3) ? $parametro3 : "",
        isset($parametro4) ? $parametro4 : "", isset($parametro5) ? $parametro5 : 0, (int)$_SESSION['s_codigo']);
if($funcion == 'excel_estado_cuenta_balance_dsft')
    excel_estado_cuenta_balance_dsft(isset($parametro1) ? $parametro1 : "", isset($parametro2) ? $parametro2 : 0, isset($parametro3) ? $parametro3 : "",
        isset($parametro4) ? $parametro4 : "", (int)$_SESSION['s_codigo']);
if($funcion == 'pdf_estado_cuenta_balance_dsft')
    pdf_estado_cuenta_balance_dsft(isset($parametro1) ? $parametro1 : "", isset($parametro2) ? $parametro2 : 0, isset($parametro3) ? $parametro3 : "",
        isset($parametro4) ? $parametro4 : "", (int)$_SESSION['s_codigo']);
if($funcion == 'agregar_movimiento_balance_dsft')
    echo agregar_movimiento_balance_dsft(isset($_POST['tipo_cuenta']) ? $_POST['tipo_cuenta'] : "", isset($_POST['cuenta']) ? $_POST['cuenta'] : 0,
        isset($_POST['tipo']) ? $_POST['tipo'] : "", isset($_POST['fecha']) ? $_POST['fecha'] : "", isset($_POST['monto']) ? $_POST['monto'] : "",
        isset($_POST['detalle']) ? $_POST['detalle'] : "", isset($_POST['documento']) ? $_POST['documento'] : "",
        isset($_POST['marcacion']) ? $_POST['marcacion'] : 0, (int)$_SESSION['s_codigo']);
if($funcion == 'anular_movimiento_balance_dsft')
    echo anular_movimiento_balance_dsft(isset($_POST['movimiento']) ? $_POST['movimiento'] : 0, isset($_POST['motivo']) ? $_POST['motivo'] : "", (int)$_SESSION['s_codigo']);
if($funcion == 'elimina_marcacion_dsft')
    echo elimina_marcacion_dsft($parametro1, $parametro2);
if($funcion == 'trazabilidad_marcacion_dsft')
    echo trazabilidad_marcacion_dsft($parametro1);
// Cambiar el truck de una marcacion desde consola_clientes_dsft.php (#077). El
// usuario que modifica sale de la sesion, no de un parametro.
if($funcion == 'cambia_truck_marcacion_dsft')
    echo cambia_truck_marcacion_dsft($parametro1, $parametro2, (int)$_SESSION['s_codigo']);

// CONSOLIDADOS (consola nueva _dsft)
if($funcion == 'lista_consolidados_dsft')
    echo lista_consolidados_dsft($parametro1, $parametro2, $parametro3, $parametro4, isset($parametro5) ? $parametro5 : 0, isset($parametro6) ? $parametro6 : 0);
// Las 4 celdas de pendientes (P, F, E, G) de un consolidado, en JSON (refresco
// sin recargar el listado).
if($funcion == 'render_pendientes_consolidado_dsft')
    echo render_pendientes_consolidado_dsft($parametro1);
// Facturas del consolidado con algo pendiente (P, F, E o G), en JSON: boton
// PENDIENTES del detalle.
if($funcion == 'facturas_pendientes_consolidado_dsft')
    echo facturas_pendientes_consolidado_dsft($parametro1);
if($funcion == 'devuelve_consolidado_dsft')
    echo devuelve_consolidado_dsft($parametro1);
if($funcion == 'graba_consolidado_dsft') 
    echo graba_consolidado_dsft($parametro1, $parametro2, $parametro3, $parametro4, $parametro5, $parametro6, $parametro7, $parametro8, $parametro9, $parametro10);
if($funcion == 'elimina_consolidado_dsft')
    echo elimina_consolidado_dsft($parametro1, $parametro2);
// #108 (2.2): clic en ACT / INA del listado (solo por POST; el usuario sale de la sesion).
if($funcion == 'cambiar_estado_consolidado_dsft')
    echo cambiar_estado_consolidado_dsft(isset($_POST['codigo']) ? $_POST['codigo'] : 0, isset($_POST['activo']) ? $_POST['activo'] : "", (int)$_SESSION['s_codigo']);
if($funcion == 'trazabilidad_consolidado_dsft') 
    echo trazabilidad_consolidado_dsft($parametro1);
if($funcion == 'opciones_marcaciones_por_cliente_dsft')
    echo opciones_marcaciones_por_cliente_dsft($parametro1);
if($funcion == 'detalle_consolidado_dsft')
    echo detalle_consolidado_dsft($parametro1);     
if($funcion == 'render_grid_factura_dsft') 
    echo render_grid_factura_dsft($parametro1); 
if($funcion == 'actualizar_celda_detalle_dsft')
    echo actualizar_celda_detalle_dsft($parametro1, $parametro2, $parametro3);
// #095: grabar una celda de la grilla (responde lo que hay que repintar) y
// cambiar el tipo de una caja desde la columna FB.
if($funcion == 'grabar_celda_grilla_dsft')
    echo grabar_celda_grilla_dsft($parametro1, $parametro2, isset($parametro3) ? $parametro3 : "", isset($parametro4) ? $parametro4 : 0);
if($funcion == 'cambiar_tipo_caja_dsft')
    echo cambiar_tipo_caja_dsft($parametro1, $parametro2, isset($parametro3) ? $parametro3 : "");
// #104 (A4): marcar o desmarcar una factura de finca como NO VOLO (por POST; el
// usuario sale de la sesion).
if($funcion == 'marcar_no_volo_factura_dsft')
    echo marcar_no_volo_factura_dsft(isset($_POST['codigo']) ? $_POST['codigo'] : 0, isset($_POST['marcar']) ? $_POST['marcar'] : 0, (int)$_SESSION['s_codigo']);
// #104 (A7): el dialogo del icono de trazabilidad de la etiqueta EN BALANCE
// (parametro1: FACTURA o INVOICE; parametro2: su codigo). Solo consulta.
if($funcion == 'detalle_balance_documento_dsft')
    echo detalle_balance_documento_dsft(isset($parametro1) ? $parametro1 : "", isset($parametro2) ? $parametro2 : 0);
// #104 (A2): la cantidad de cajas de un renglon, escrita en fulles en la celda FB.
if($funcion == 'cambiar_cantidad_cajas_dsft')
    echo cambiar_cantidad_cajas_dsft($parametro1, $parametro2, isset($parametro3) ? $parametro3 : "");
if($funcion == 'eliminar_linea_detalle_dsft')
    echo eliminar_linea_detalle_dsft($parametro1);
if($funcion == 'regenerar_detalle_factura_dsft')
    echo regenerar_detalle_factura_dsft($parametro1);
if($funcion == 'agregar_linea_a_caja_dsft')
    echo agregar_linea_a_caja_dsft($parametro1, $parametro2, $parametro3);
if($funcion == 'agregar_caja_detalle_dsft')
    echo agregar_caja_detalle_dsft($parametro1, $parametro2);
if($funcion == 'confirmar_finca_factura_dsft')
    echo confirmar_finca_factura_dsft($parametro1, $parametro2);
// #087: "Confirmar todo" de una factura del consolidado (producto, finca, guia
// y entrega en un paso). El dialogo lo arma el servidor; al aplicar, el usuario
// es el de la sesion.
if($funcion == 'preparar_confirmar_todo_factura_dsft')
    echo preparar_confirmar_todo_factura_dsft(isset($parametro1) ? $parametro1 : 0);
if($funcion == 'confirmar_todo_factura_dsft')
    echo confirmar_todo_factura_dsft(isset($_POST['factura']) ? $_POST['factura'] : 0, (int)$_SESSION['s_codigo']);
// #098: "Confirmar todo" del consolidado entero (el plan por GET; confirmar
// solo por POST, con el usuario de la sesion).
if($funcion == 'preparar_confirmar_todo_consolidado_dsft')
    echo preparar_confirmar_todo_consolidado_dsft(isset($parametro1) ? $parametro1 : 0);
if($funcion == 'confirmar_todo_consolidado_dsft')
    echo confirmar_todo_consolidado_dsft(isset($_POST['consolidado']) ? $_POST['consolidado'] : 0, (int)$_SESSION['s_codigo']);
// #087 c1: alerta de una linea (leerla y marcarla revisada o pendiente). El
// usuario es el de la sesion.
if($funcion == 'alerta_linea_dsft')
    echo alerta_linea_dsft(isset($parametro1) ? $parametro1 : 0);
if($funcion == 'marcar_alerta_revisada_dsft')
    echo marcar_alerta_revisada_dsft(isset($_POST['linea']) ? $_POST['linea'] : 0, isset($_POST['revisada']) ? $_POST['revisada'] : '', (int)$_SESSION['s_codigo']);
// SI / NO con las lineas que cambian, antes de confirmar el tipo (#073).
if($funcion == 'render_confirma_tipo_producto_dsft')
    echo render_confirma_tipo_producto_dsft($parametro1, $parametro2);
if($funcion == 'confirmar_tipo_producto_dsft')
    echo confirmar_tipo_producto_dsft($parametro1, $parametro2);
// Quitar la finca o el tipo de producto confirmados de una factura. El usuario
// que modifica sale de la sesion, no de un parametro.
if($funcion == 'quitar_finca_factura_dsft')
    echo quitar_finca_factura_dsft($parametro1, (int)$_SESSION['s_codigo']);
if($funcion == 'render_confirma_quitar_tipo_dsft')
    echo render_confirma_quitar_tipo_dsft($parametro1);
if($funcion == 'quitar_tipo_producto_factura_dsft')
    echo quitar_tipo_producto_factura_dsft($parametro1, (int)$_SESSION['s_codigo']);
// Descarga del consolidado (xlsx o pdf): NO hace echo, manda headers binarios
// y termina con exit.
if($funcion == 'generar_consolidado_dsft')
    {
    generar_consolidado_dsft($parametro1, $parametro2);
    exit;
    }
// parametro4: CODIGO de la linea cuando no tiene numero de caja (#073).
if($funcion == 'cambiar_producto_caja_dsft')
    echo cambiar_producto_caja_dsft($parametro1, $parametro2, $parametro3, isset($parametro4) ? $parametro4 : 0);
// Numerar una linea sin numero de caja (#073): dialogo y grabacion. El usuario
// sale de la sesion.
if($funcion == 'render_numerar_linea_dsft')
    echo render_numerar_linea_dsft($parametro1);
if($funcion == 'numerar_linea_caja_dsft')
    echo numerar_linea_caja_dsft($parametro1, isset($parametro2) ? $parametro2 : "", isset($parametro3) ? $parametro3 : "", (int)$_SESSION['s_codigo']);
if($funcion == 'render_totales_factura_dsft')
    echo render_totales_factura_dsft($parametro1);
if($funcion == 'quitar_factura_consolidado_dsft')
    echo quitar_factura_consolidado_dsft($parametro1);
if($funcion == 'crear_factura_manual_dsft')
    echo crear_factura_manual_dsft($parametro1, $parametro2, $parametro3, $parametro4);
if($funcion == 'asignar_consolidado_factura_dsft')
    echo asignar_consolidado_factura_dsft($parametro1, $parametro2, $parametro3, $parametro4);
if($funcion == 'asignar_consolidado_post_ia_dsft')
    echo asignar_consolidado_post_ia_dsft($parametro1, $parametro2);
// Guias, transferencias y entregas: el usuario sale de la sesion y no del
// parametro que manda la consola (#073).
if($funcion == 'agregar_guia_consolidado_dsft') 
    echo agregar_guia_consolidado_dsft($parametro1, $parametro2, (int)$_SESSION['s_codigo'], isset($parametro4) ? $parametro4 : "");
if($funcion == 'render_guias_consolidado_dsft')
    echo render_guias_consolidado_dsft($parametro1);
if($funcion == 'editar_guia_dsft')
    echo editar_guia_dsft($parametro1, $parametro2, $parametro3, $parametro4, (int)$_SESSION['s_codigo']);
if($funcion == 'quitar_guia_consolidado_dsft')
    echo quitar_guia_consolidado_dsft($parametro1, $parametro2);
// Seccion PACKING POR GUIA de los datos del consolidado (#070).
if($funcion == 'render_packing_guias_dsft')
    echo render_packing_guias_dsft($parametro1);
// #098: documentos de la guia (lista por GET; quitar solo por POST) y peso de
// la guia (POST). El usuario sale de la sesion.
// Subir documentos (varios archivos, por POST): la funcion va en la direccion
// para poder avisar si el servidor descarta la subida por su tamano.
if($funcion == 'subir_documentos_guia_dsft' && $_SERVER['REQUEST_METHOD'] == 'POST')
    echo subir_documentos_guia_dsft((int)$_SESSION['s_codigo']);
if($funcion == 'lista_documentos_guia_dsft')
    echo lista_documentos_guia_dsft(isset($parametro1) ? $parametro1 : 0, isset($parametro2) ? $parametro2 : 0);
if($funcion == 'quitar_documento_guia_dsft')
    echo quitar_documento_guia_dsft(isset($_POST['codigo']) ? $_POST['codigo'] : 0, (int)$_SESSION['s_codigo']);
if($funcion == 'grabar_peso_guia_dsft')
    echo grabar_peso_guia_dsft(isset($_POST['consolidado']) ? $_POST['consolidado'] : 0, isset($_POST['guia']) ? $_POST['guia'] : 0, isset($_POST['peso']) ? $_POST['peso'] : "", (int)$_SESSION['s_codigo']);
// Packing por guia (#071): numeros para el SI / NO, generacion (Excel + PDF,
// guardados en packing_guia; el usuario sale de la sesion) y descarga de un
// packing guardado (NO hace echo: manda headers y el archivo, y termina).
if($funcion == 'resumen_packing_guia_dsft')
    echo resumen_packing_guia_dsft($parametro1, $parametro2);
if($funcion == 'generar_packing_guia_dsft')
    echo generar_packing_guia_dsft($parametro1, $parametro2, (int)$_SESSION['s_codigo']);
if($funcion == 'descargar_packing_guia_dsft')
    {
    descargar_packing_guia_dsft($parametro1, $parametro2);
    exit;
    }
if($funcion == 'lista_guias_consolidado_dsft')
    echo lista_guias_consolidado_dsft($parametro1);

// Borrar una caja completa (lineas + registro de entrega/guia).
if($funcion == 'borrar_caja_detalle_dsft')
    echo borrar_caja_detalle_dsft($parametro1, $parametro2, $parametro3);

// Modo seleccion: pasar varias lineas de una factura a otra medida.
if($funcion == 'mover_lineas_medida_dsft')
    echo mover_lineas_medida_dsft($parametro1, $parametro2, $parametro3, $parametro4);

// Guia (AWB) por caja: dialogo, asignacion en los tres niveles y textos.
// Selector de guias comun a los tres iconos # (asignar y transferir).
if($funcion == 'render_selector_guias_dsft')
    echo render_selector_guias_dsft($parametro1, $parametro2, $parametro3, $parametro4, $parametro5);
if($funcion == 'render_transferir_consolidados_dsft')
    echo render_transferir_consolidados_dsft($parametro1, $parametro2, $parametro3, $parametro4, $parametro5, $parametro6);
if($funcion == 'render_confirma_transferencia_dsft')
    echo render_confirma_transferencia_dsft($parametro1, $parametro2, $parametro3, $parametro4, $parametro5);
if($funcion == 'transferir_factura_dsft')
    echo transferir_factura_dsft($parametro1, $parametro2, $parametro3, $parametro4, (int)$_SESSION['s_codigo']);
if($funcion == 'transferir_consolidado_dsft')
    echo transferir_consolidado_dsft($parametro1, $parametro2, $parametro3, $parametro4, (int)$_SESSION['s_codigo']);
if($funcion == 'render_resumen_guias_dsft')
    echo render_resumen_guias_dsft($parametro1);
if($funcion == 'render_confirma_guia_dsft')
    echo render_confirma_guia_dsft($parametro1, $parametro2, $parametro3);
if($funcion == 'render_icono_guia_factura_dsft')
    echo render_icono_guia_factura_dsft($parametro1);
if($funcion == 'render_aviso_regenerar_dsft')
    echo render_aviso_regenerar_dsft($parametro1);
if($funcion == 'asignar_guia_caja_dsft')
    echo asignar_guia_caja_dsft($parametro1, $parametro2, $parametro3, (int)$_SESSION['s_codigo']);
if($funcion == 'asignar_guia_factura_dsft')
    echo asignar_guia_factura_dsft($parametro1, $parametro2, (int)$_SESSION['s_codigo']);
if($funcion == 'asignar_guia_consolidado_cajas_dsft')
    echo asignar_guia_consolidado_cajas_dsft($parametro1, $parametro2, (int)$_SESSION['s_codigo']);
// Quitar UNA guia de las cajas de una factura o de un consolidado (basurero de
// cada guia en el selector). El usuario sale de la sesion.
if($funcion == 'quitar_guia_cajas_dsft')
    echo quitar_guia_cajas_dsft($parametro1, $parametro2, $parametro3, (int)$_SESSION['s_codigo']);

// Confirmacion de entrega por caja (a la carguera).
if($funcion == 'alternar_entrega_caja_dsft')
    echo alternar_entrega_caja_dsft($parametro1, $parametro2, (int)$_SESSION['s_codigo']);
if($funcion == 'confirmar_entrega_factura_dsft')
    echo confirmar_entrega_factura_dsft($parametro1, (int)$_SESSION['s_codigo']);
if($funcion == 'desconfirmar_entrega_factura_dsft')
    echo desconfirmar_entrega_factura_dsft($parametro1, (int)$_SESSION['s_codigo']);
if($funcion == 'render_contador_entregas_dsft')
    echo render_contador_entregas_dsft($parametro1);
// Entrega a la carguera de todas las cajas pendientes de un consolidado (icono
// de OPC del listado): primero los numeros para el SI / NO y despues la
// confirmacion. El usuario sale de la sesion, no de un parametro.
if($funcion == 'resumen_entrega_consolidado_dsft')
    echo resumen_entrega_consolidado_dsft($parametro1);
if($funcion == 'confirmar_entrega_consolidado_dsft')
    echo confirmar_entrega_consolidado_dsft($parametro1, (int)$_SESSION['s_codigo']);

// Nombres de fincas (#074): relacionar los nombres que lee la IA con las fincas
// del sistema. El nombre va en parametro2 (sin el urldecode extra de los
// parametros 1 y 3, que cambiaria un "+" de un nombre por un espacio). El
// usuario sale de la sesion.
if($funcion == 'datos_fincas_nombres_dsft')
    echo datos_fincas_nombres_dsft();
if($funcion == 'sugerencias_nombres_finca_dsft')
    echo sugerencias_nombres_finca_dsft($parametro1);
// Modo POR NOMBRE: fincas sugeridas para un nombre (el nombre en parametro2).
if($funcion == 'sugerencias_fincas_nombre_dsft')
    echo sugerencias_fincas_nombre_dsft(isset($parametro2) ? $parametro2 : "");
if($funcion == 'relacionar_nombre_finca_dsft')
    echo relacionar_nombre_finca_dsft($parametro1, isset($parametro2) ? $parametro2 : "", isset($parametro3) ? $parametro3 : 0, (int)$_SESSION['s_codigo'], isset($parametro4) ? $parametro4 : 0);
// SI / NO antes de relacionar con un proveedor que no es finca (#078).
if($funcion == 'pregunta_pasar_a_finca_dsft')
    echo pregunta_pasar_a_finca_dsft($parametro1, isset($parametro2) ? $parametro2 : "");
if($funcion == 'quitar_nombre_finca_dsft')
    echo quitar_nombre_finca_dsft($parametro1, isset($parametro2) ? $parametro2 : "", (int)$_SESSION['s_codigo']);

// Medidas (columnas cm) del consolidado.
if($funcion == 'render_medidas_consolidado_dsft')
    echo render_medidas_consolidado_dsft($parametro1);
if($funcion == 'agregar_medida_consolidado_dsft')
    echo agregar_medida_consolidado_dsft($parametro1, $parametro2, $parametro3);
if($funcion == 'quitar_medida_consolidado_dsft')
    echo quitar_medida_consolidado_dsft($parametro1, $parametro2, $parametro3);
// Tablita read-only en consola_clientes_dsft.php
if($funcion == 'lista_marcaciones_por_cliente_dsft')
    echo lista_marcaciones_por_cliente_dsft($parametro1);
// Mapa de clientes (#080): clientes, marcaciones y trucks en JSON, solo lectura.
if($funcion == 'datos_mapa_clientes_dsft')
    echo datos_mapa_clientes_dsft();
// PROVEEDORES (#081, consola_proveedores_dsft.php). Los datos del proveedor
// llegan en JSON por POST (datos), sin pasar por los $parametroN (algunos se
// decodifican otra vez y se perderian los % y +).
if($funcion == 'lista_proveedores_dsft')
    echo lista_proveedores_dsft();
if($funcion == 'listas_proveedor_dsft')
    echo listas_proveedor_dsft();
if($funcion == 'devuelve_proveedor_dsft')
    echo devuelve_proveedor_dsft($parametro1);
if($funcion == 'graba_proveedor_dsft')
    echo graba_proveedor_dsft(isset($_POST['datos']) ? $_POST['datos'] : "");
if($funcion == 'eliminar_proveedor_dsft')
    echo eliminar_proveedor_dsft(isset($_POST['codigo']) ? $_POST['codigo'] : 0);

// TIPO DE PRODUCTO (consola nueva _dsft)
if($funcion == 'lista_tipo_producto_dsft')
    echo lista_tipo_producto_dsft($parametro1, $parametro2);
if($funcion == 'devuelve_tipo_producto_dsft')
    echo devuelve_tipo_producto_dsft($parametro1);
if($funcion == 'grabar_tipo_producto_dsft')
    echo grabar_tipo_producto_dsft($parametro1, $parametro2, $parametro3, $parametro4, $parametro5, $parametro6, $parametro7);
if($funcion == 'elimina_tipo_producto_dsft')
    echo elimina_tipo_producto_dsft($parametro1, $parametro2);

// TIPO DE COBRO (consola nueva _dsft)
if($funcion == 'lista_tipo_cobro_dsft')
    echo lista_tipo_cobro_dsft($parametro1, $parametro2);
if($funcion == 'devuelve_tipo_cobro_dsft')
    echo devuelve_tipo_cobro_dsft($parametro1);
if($funcion == 'grabar_tipo_cobro_dsft')
    echo grabar_tipo_cobro_dsft($parametro1, $parametro2, $parametro3, $parametro4, $parametro5, $parametro6, $parametro7);
if($funcion == 'elimina_tipo_cobro_dsft')
    echo elimina_tipo_cobro_dsft($parametro1, $parametro2);

// INVOICE CLIENTE (factura_cliente)
if($funcion == 'verifica_factura_cliente_dsft')
    echo verifica_factura_cliente_dsft($parametro1);
// #083: un solo invoice por consolidado (si ya existe, devuelven ese). El
// usuario sale de la sesion, nunca del navegador.
if($funcion == 'crear_o_abrir_factura_cliente_dsft')
    echo crear_o_abrir_factura_cliente_dsft($parametro1, (int)$_SESSION['s_codigo']);
if($funcion == 'crear_factura_cliente_nueva_dsft')
    echo crear_factura_cliente_nueva_dsft($parametro1, (int)$_SESSION['s_codigo']);
if($funcion == 'eliminar_factura_cliente_fisico_dsft')
    echo eliminar_factura_cliente_fisico_dsft($parametro1);
if($funcion == 'detalle_factura_cliente_dsft')
    echo detalle_factura_cliente_dsft($parametro1);
if($funcion == 'actualizar_celda_detalle_factura_cliente_dsft')
    echo actualizar_celda_detalle_factura_cliente_dsft($parametro1, $parametro2, $parametro3);
if($funcion == 'actualizar_cabecera_factura_cliente_dsft')
    echo actualizar_cabecera_factura_cliente_dsft($parametro1, $parametro2, $parametro3);
if($funcion == 'lista_cobros_factura_cliente_dsft')
    echo lista_cobros_factura_cliente_dsft($parametro1);
if($funcion == 'agregar_cobro_factura_cliente_dsft')
    echo agregar_cobro_factura_cliente_dsft($parametro1, $parametro2, $parametro3);
if($funcion == 'eliminar_cobro_factura_cliente_dsft')
    echo eliminar_cobro_factura_cliente_dsft($parametro1);
if($funcion == 'recalcular_totales_factura_cliente_dsft')
    echo recalcular_totales_factura_cliente_dsft($parametro1);
// Descarga del invoice (xlsx o pdf): NO hacen echo, mandan headers y exit.
if($funcion == 'generar_excel_factura_cliente_dsft')
    {
    generar_excel_factura_cliente_dsft($parametro1);
    exit;
    }
if($funcion == 'generar_pdf_factura_cliente_dsft')
    {
    generar_pdf_factura_cliente_dsft($parametro1);
    exit;
    }

// #105 (parte 3): SESIONES WEB (consola_usuarios_conectados.php). El motivo de
// la baja va en parametro2, que no pasa por urldecode(): $_REQUEST ya viene
// decodificado y un segundo urldecode danaria los textos con % o +.
if($funcion == 'lista_usuarios_conectados_dsft')
    echo lista_usuarios_conectados_dsft(isset($parametro1) ? $parametro1 : 1);
if($funcion == 'da_de_baja_sesion_web_dsft')
    echo da_de_baja_sesion_web_dsft(isset($parametro1) ? $parametro1 : 0, isset($parametro2) ? $parametro2 : "");

// #106: CONSOLA DE CONFIGURACION (consola_configuracion_dsft.php). Todas
// exigen el permiso 66 dentro de la funcion. Las que graban van por POST.
if($funcion == 'lista_interruptores_configuracion_dsft')
    echo lista_interruptores_configuracion_dsft();
if($funcion == 'lista_parametros_configuracion_dsft')
    echo lista_parametros_configuracion_dsft();
if($funcion == 'resumen_adjuntos_configuracion_dsft')
    echo resumen_adjuntos_configuracion_dsft();
// #110 (parte B): bloque SEGURIDAD DE FUNCIONES de Configuracion (el cambio, solo por POST).
if($funcion == 'seguridad_funciones_configuracion_dsft')
    echo seguridad_funciones_configuracion_dsft();
if($funcion == 'cambiar_seguridad_funciones_dsft')
    echo cambiar_seguridad_funciones_dsft(isset($_POST['modo']) ? $_POST['modo'] : "");
if($funcion == 'cambiar_interruptor_configuracion_dsft')
    echo cambiar_interruptor_configuracion_dsft(isset($_POST['codigo']) ? $_POST['codigo'] : 0, isset($_POST['encender']) ? $_POST['encender'] : "");
if($funcion == 'grabar_parametro_configuracion_dsft')
    echo grabar_parametro_configuracion_dsft(isset($_POST['codigo']) ? $_POST['codigo'] : 0, isset($_POST['valores']) ? $_POST['valores'] : "");
if($funcion == 'mover_adjuntos_configuracion_dsft')
    echo mover_adjuntos_configuracion_dsft(isset($_POST['desde']) ? $_POST['desde'] : 0, isset($_POST['evento']) ? $_POST['evento'] : 0);
if($funcion == 'compactar_adjuntos_configuracion_dsft')
    echo compactar_adjuntos_configuracion_dsft(isset($_POST['evento']) ? $_POST['evento'] : 0);

// #111: BUSCADOR DE LA BARRA Y MAPA DE RELACIONES (consola_mapa_dsft.php). Las
// tres son de solo lectura y exigen el permiso 67 dentro de la funcion. El
// texto del buscador llega en "texto" (sin el urldecode de parametro1, que
// romperia un "%" o un "+").
if($funcion == 'buscar_mapa_dsft')
    echo buscar_mapa_dsft(isset($_REQUEST['texto']) ? $_REQUEST['texto'] : "", isset($_REQUEST['tipo']) ? $_REQUEST['tipo'] : "", (int)$_SESSION['s_codigo']);
if($funcion == 'datos_mapa_dsft')
    echo datos_mapa_dsft(isset($parametro1) ? $parametro1 : "", isset($parametro2) ? $parametro2 : 0, isset($parametro3) ? $parametro3 : "",
        isset($parametro4) ? $parametro4 : 90, isset($parametro5) ? $parametro5 : 0, (int)$_SESSION['s_codigo']);
if($funcion == 'rama_mapa_dsft')
    echo rama_mapa_dsft(isset($parametro1) ? $parametro1 : "", isset($parametro2) ? $parametro2 : 0, isset($parametro3) ? $parametro3 : "",
        isset($parametro4) ? $parametro4 : 0, isset($parametro5) ? $parametro5 : 90, isset($parametro6) ? $parametro6 : 0, (int)$_SESSION['s_codigo']);

mysqli_close($link);

?>