<?php 
include("variables_globales.php");
include("funciones.php");    
include("valida_sesion.php");
// #093: ENTRADA A LA HOJA. Sin el permiso de esta hoja (61, el de la consola de clientes) vuelve a
// home.php, como las hojas de siempre. Antes solo se ocultaba en el menu.
// Para volver atras: restaurar este archivo desde respaldos_093.
verifica_permisos_url("consola_clientes_dsft.php", $_SESSION['s_codigo']);
// CHEQUEO PERMISOS
$permiso[] = NULL;
consulta_permisos($_SESSION['s_codigo'], $permiso);
$usuario_web = $_SESSION['s_codigo'];
// Mapa de clientes (#080): solo lectura, no cambia datos. Los datos llegan
// por AJAX (datos_mapa_clientes_dsft) y el dibujo se arma aca.
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1.0">
<title><?php echo $titulo_hoja;?> - Mapa de clientes</title>
<?php include("css_v4.php"); ?>
<!-- Select2 -->
<link href="css/select2.min.css" rel="stylesheet" />
<script src="js/select2.min.js"></script>
<script src="js_comun_dsft.js?v=20270103"></script>
<style>
body.metro {
    background-color: #edededff !important;
    background-image: none !important;
    }
textarea, input[type="text"] {
    text-transform: uppercase;
    }
::-webkit-scrollbar { display: none; }
* { scrollbar-width: none; }
#id_espera {
    display:    none;
    position:   fixed;
    z-index:    1000;
    top:        0;
    left:       0;
    height:     100%;
    width:      100%;
    background: rgba( 255, 255, 255, .8 ) url('http://i.stack.imgur.com/FhHRx.gif') 50% 50% no-repeat;
    }
.myTitleClass .ui-dialog-titlebar { background: #88010e; color: #FFFFFF; }
.ui-button.cancelButton { background: #88010e; color: #FFFFFF; }

/* ===== Mapa de clientes (#080): colores y medidas de la maqueta ===== */
.contenedor_mapa {
    max-width: 1400px;
    margin: 0 auto;
    padding: 16px;
    box-sizing: border-box;
    font-size: 12px;
    color: #222222;
    }
.contenedor_mapa a { color: #88010e; }
.contenedor_mapa a:hover { color: #5c000a; }
.vista_mapa {
    display: flex;
    flex-direction: column;
    gap: 12px;
    }
.panel_mapa {
    background: #ffffff;
    border: 1px solid #d6d6d6;
    border-top: 3px solid #9a1616;
    }
.contenedor_mapa .titulo_mapa {
    margin: 0 0 10px;
    color: #222222;
    letter-spacing: 0;
    font-size: 15px;
    font-weight: 700;
    line-height: 20px;
    text-align: center;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    }
.barra_filtros_mapa {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px 14px;
    font-size: 12px;
    }
.barra_filtros_mapa label,
.barra_filtros_mapa .rotulo_filtro_mapa {
    display: flex;
    align-items: center;
    gap: 6px;
    margin: 0;
    font-size: 12px;
    }
/* #104 (A10): el <select> nativo de un selector no se ve ni recibe clics nunca
   (ni antes de que el ready lo convierta a Select2): solo guarda el lugar del
   Select2, con su mismo ancho y alto, para que la barra no salte. */
.barra_filtros_mapa select {
    visibility: hidden;
    width: 190px;
    height: 28px;
    box-sizing: border-box;
    margin: 0;
    }
.barra_filtros_mapa select#id_cliente_mental_mapa {
    width: 260px;
    }
/* #107 (5): letra un poco mas pequena en los selectores CLIENTE y TRUCK. La
   lista desplegable, mas ancha que el control y con su letra, va con
   lista_ancha_dsft() (js_comun_dsft.js), como en las demas consolas. */
.barra_filtros_mapa .select2-container .select2-selection__rendered {
    font-size: 11px;
    }
.barra_filtros_mapa input[type="text"] {
    width: 220px;
    height: 28px;
    box-sizing: border-box;
    border: 1px solid #c0c0c0;
    border-radius: 2px;
    padding: 4px 8px;
    font-size: 12px;
    text-transform: none;
    }
.chips_mapa {
    margin-left: auto;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    }
.chip_mapa {
    border-radius: 12px;
    padding: 3px 10px;
    border: 1px solid #dddddd;
    background: #f3f3f3;
    white-space: nowrap;
    }
.chip_rojo { background: #fdecec; color: #9a1616; border-color: #f1b9b9; font-weight: 600; }
.chip_naranja { background: #fff4e5; color: #8a4b00; border-color: #f3cf9b; font-weight: 600; }
.chip_gris { background: #f2f2f2; color: #5f5f5f; border-color: #cfcfcf; font-weight: 600; }
.chip_verde { background: #e8f2f2; color: #155a60; border-color: #b9d3d5; font-weight: 600; }
.chip_problema_mapa { cursor: pointer; user-select: none; }
.chip_problema_mapa:hover { filter: brightness(0.97); }
.chip_activo_mapa { outline: 2px solid currentColor; outline-offset: 1px; }

/* Diagrama: un SVG detras con las lineas y las tarjetas en HTML encima. */
.lienzo_mapa {
    position: relative;
    margin: 0 auto;
    }
.lienzo_mapa > svg {
    position: absolute;
    left: 0;
    top: 0;
    fill: none;
    stroke-linecap: round;
    pointer-events: none;
    }
.linea_mapa { transition: opacity 0.12s; }
.cabecera_columna_mapa {
    position: absolute;
    top: 0;
    height: 30px;
    box-sizing: border-box;
    background: #9a1616;
    color: #ffffff;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .08em;
    display: flex;
    align-items: center;
    justify-content: center;
    }
.tarjeta_mapa {
    position: absolute;
    box-sizing: border-box;
    display: flex;
    align-items: center;
    background: #ffffff;
    font-size: 12px;
    cursor: pointer;
    transition: opacity 0.12s;
    }
.tarjeta_mapa svg { flex: none; }
.texto_tarjeta_mapa {
    min-width: 0;
    flex: 1;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
    }
.linea_texto_mapa {
    display: block;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
    }
.subtexto_mapa { font-size: 11px; color: #666666; }
.tarjeta_cliente_mapa {
    width: 260px;
    height: 44px;
    padding: 0 12px;
    gap: 10px;
    border: 1px solid #cfcfcf;
    border-radius: 6px;
    line-height: 15px;
    }
.tarjeta_marcacion_mapa {
    width: 230px;
    height: 30px;
    padding: 0 10px;
    gap: 8px;
    border: 1px solid #d9c0c0;
    border-radius: 15px;
    }
.tarjeta_truck_mapa {
    width: 260px;
    height: 56px;
    padding: 0 12px;
    gap: 10px;
    border: 1px solid #b9d3d5;
    border-radius: 6px;
    line-height: 15px;
    }
.estado_sin_marcaciones_mapa { background: #fff8ee; border: 1px dashed #d88a1f; }
.estado_sin_marcaciones_mapa .subtexto_mapa { color: #8a4b00; font-weight: 600; }
.estado_sin_truck_mapa { background: #fdecec; border: 1px dashed #c62828; }
.texto_rojo_mapa { color: #b71c1c; font-weight: 600; }
.estado_inactivo_mapa { background: #f2f2f2; border: 1px dashed #b5b5b5; color: #5f5f5f; }
.estado_inactivo_mapa .subtexto_mapa { color: #5f5f5f; }
.etiqueta_sin_cliente_mapa {
    position: absolute;
    width: 260px;
    text-align: right;
    font-size: 11px;
    font-weight: 600;
    color: #b71c1c;
    }

/* Negritas: Metro pone font-weight normal en div, span y p, y su negrita es
   la familia 'Open Sans Bold' (como .metro strong). */
.contenedor_mapa b,
.contenedor_mapa .titulo_mapa,
.contenedor_mapa .titulo_panel_mapa,
.contenedor_mapa .chip_rojo,
.contenedor_mapa .chip_naranja,
.contenedor_mapa .chip_gris,
.contenedor_mapa .chip_verde,
.contenedor_mapa .texto_rojo_mapa,
.contenedor_mapa .estado_sin_marcaciones_mapa .subtexto_mapa,
.contenedor_mapa .cabecera_columna_mapa,
.contenedor_mapa .etiqueta_sin_cliente_mapa,
.contenedor_mapa .punta_truck_mapa,
.contenedor_mapa .punta_truck_mapa .texto_tarjeta_mapa,
.contenedor_mapa .rotulo_columna_mental_mapa,
.contenedor_mapa .aviso_mental_mapa,
.contenedor_mapa #id_volver_mapa {
    font-family: 'Segoe UI Semibold_', 'Open Sans Bold', Verdana, Arial, Helvetica, sans-serif;
    font-weight: bold;
    }

/* Mouse encima: sus conexiones en el rojo del sistema; el resto atenuado. */
.mapa_resaltando .tarjeta_mapa:not(.resaltado_mapa) { opacity: 0.3; }
.mapa_resaltando .linea_mapa:not(.resaltado_mapa) { opacity: 0.12; }
.mapa_resaltando .etiqueta_sin_cliente_mapa { opacity: 0.3; }
.tarjeta_cliente_mapa.resaltado_mapa.estado_normal_mapa,
.tarjeta_truck_mapa.resaltado_mapa.estado_normal_mapa {
    background: #fdf1f1;
    border: 2px solid #9a1616;
    }
.tarjeta_marcacion_mapa.resaltado_mapa.estado_normal_mapa {
    background: #fdf1f1;
    border-color: #9a1616;
    }
.tarjeta_mapa.resaltado_mapa { box-shadow: 0 2px 8px rgba(154, 22, 22, .18); }
.linea_mapa.resaltado_mapa.linea_normal_mapa {
    stroke: #9a1616;
    stroke-width: 2.4;
    }
.vacio_mapa {
    padding: 40px 10px;
    text-align: center;
    color: #5f5f5f;
    font-size: 12px;
    }
.contenedor_mapa .leyenda_mapa {
    margin: 0;
    line-height: 15px;
    letter-spacing: 0;
    padding: 8px 16px 12px;
    border-top: 1px solid #eeeeee;
    font-size: 11px;
    color: #5f5f5f;
    display: flex;
    flex-wrap: wrap;
    gap: 6px 18px;
    }

/* Columna derecha */
.contenedor_mapa .titulo_panel_mapa {
    margin: 0 0 8px;
    color: #222222;
    line-height: 18px;
    letter-spacing: 0;
    font-size: 13px;
    font-weight: 700;
    text-align: center;
    }
.contenedor_mapa .lista_revisar_mapa {
    font-size: 12px;
    line-height: 16px;
    letter-spacing: 0;
    color: #222222;
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 8px;
    }
.contenedor_mapa .lista_revisar_mapa li {
    line-height: 16px;
    display: flex;
    gap: 8px;
    align-items: flex-start;
    margin: 0;
    word-break: break-word;
    }
.punto_revisar_mapa {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    margin-top: 4px;
    flex: none;
    }
.barras_trucks_mapa {
    display: flex;
    flex-direction: column;
    gap: 7px;
    }
.fila_barra_mapa {
    display: flex;
    align-items: center;
    gap: 8px;
    }
.nombre_barra_mapa {
    width: 112px;
    flex: none;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
    }
.fondo_barra_mapa {
    flex: 1;
    height: 8px;
    background: #eeeeee;
    border-radius: 4px;
    overflow: hidden;
    }
.relleno_barra_mapa {
    display: block;
    height: 8px;
    background: #155a60;
    }
.numero_barra_mapa {
    min-width: 16px;
    text-align: right;
    }

/* Mapa mental */
.nodo_centro_mapa {
    width: 220px;
    height: 80px;
    padding: 0 16px;
    gap: 12px;
    background: #9a1616;
    color: #ffffff;
    border-radius: 10px;
    line-height: 17px;
    box-shadow: 0 4px 14px rgba(154, 22, 22, .28);
    }
.nodo_centro_mapa.estado_inactivo_mapa {
    background: #8a8a8a;
    color: #ffffff;
    border: none;
    box-shadow: 0 4px 14px rgba(0, 0, 0, .2);
    }
.rama_marcacion_mapa {
    width: 150px;
    height: 34px;
    padding: 0 12px;
    gap: 8px;
    background: #fdf1f1;
    border: 1px solid #9a1616;
    border-radius: 17px;
    }
.punta_truck_mapa {
    width: 140px;
    height: 30px;
    padding: 0 10px;
    gap: 7px;
    background: #e8f2f2;
    border: 1px solid #9fc4c7;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
    color: #155a60;
    }
.punta_truck_mapa.estado_sin_truck_mapa {
    background: #fdecec;
    border: 1px dashed #c62828;
    color: #b71c1c;
    }
.rama_marcacion_mapa.estado_inactivo_mapa,
.punta_truck_mapa.estado_inactivo_mapa {
    background: #f2f2f2;
    border: 1px dashed #b5b5b5;
    color: #5f5f5f;
    }
.rotulo_columna_mental_mapa {
    position: absolute;
    top: 40px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .08em;
    }
.aviso_mental_mapa {
    position: absolute;
    left: 344px;
    width: 400px;
    text-align: center;
    font-size: 12px;
    font-weight: 600;
    color: #8a4b00;
    }
</style>
<script language="javascript">
// ===== Variables globales =====
var global_datos_mapa = null;            // {CLIENTES, MARCACIONES, TRUCKS} del servidor
var global_cliente_mapa = {};            // codigo -> cliente
var global_truck_mapa = {};              // codigo -> truck
var global_marcaciones_cliente_mapa = {};// codigo cliente -> [marcaciones] (todas)
var global_marcaciones_truck_mapa = {};  // codigo truck -> [marcaciones] (todas)
var global_orden_cliente_mapa = {};      // codigo cliente -> posicion (orden por nombre)
var global_problema_mapa = "";           // chip de problema elegido ("" = ninguno)
var global_scroll_mapa = 0;              // scroll del mapa completo al ir al mental
var global_dibujo_mapa = null;           // lo pintado: tarjetas, lineas y relaciones
var global_resaltados_mapa = [];         // elementos con resalte (mouse encima)
var global_base_mapa = null;             // base_mapa() vigente (cambia con "Ver inactivos")
var global_espera_buscar_mapa = null;    // pausa entre teclas de BUSCAR

// Medidas de la maqueta (px).
var MAPA_X_CLIENTE = 24, MAPA_X_MARCACION = 424, MAPA_X_TRUCK = 800, MAPA_ANCHO = 1088;
var MAPA_FILA = 38, MAPA_SEPARACION_GRUPO = 18, MAPA_PRIMERA_FILA = 79, MAPA_PASO_TRUCK = 80;

// Iconos de la maqueta.
function icono_cliente_mapa(color, tamano)
    {
    return '<svg aria-hidden="true" width="' + tamano + '" height="' + tamano + '" viewBox="0 0 24 24" fill="none" stroke="' + color + '" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"></circle><path d="M4 21c1-4 4-6 8-6s7 2 8 6"></path></svg>';
    }
function icono_marcacion_mapa(color)
    {
    return '<svg aria-hidden="true" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="' + color + '" stroke-width="2" stroke-linejoin="round"><path d="M3 12V4h8l10 10-8 8z"></path><circle cx="7.5" cy="8.5" r="1.5"></circle></svg>';
    }
function icono_truck_mapa(color, tamano)
    {
    return '<svg aria-hidden="true" width="' + tamano + '" height="' + tamano + '" viewBox="0 0 24 24" fill="none" stroke="' + color + '" stroke-width="2" stroke-linejoin="round"><path d="M2 6h11v10H2z"></path><path d="M13 9h5l3 3v4h-8"></path><circle cx="6" cy="18" r="2"></circle><circle cx="17" cy="18" r="2"></circle></svg>';
    }

// ===== Utilidades =====
function es_inactivo_mapa(objeto)
    {
    return parseInt(objeto.ESTADO) == 0;
    }

// Mayusculas y sin tildes, para BUSCAR.
function normalizar_texto_mapa(texto)
    {
    return String(texto || "").normalize("NFD").replace(/[̀-ͯ]/g, "").toUpperCase().trim();
    }

function plural_mapa(numero, singular, plural)
    {
    return numero + " " + (numero == 1 ? singular : plural);
    }

function abrir_consola_mapa(archivo, codigo)
    {
    window.open(archivo + "?codigo=" + codigo, "_blank");
    }

function messageBox(texto)
    {
    $("#id_espera").hide();
    $("#dialog").html(texto);
    $("#dialog").dialog("open");
    }

// ===== Datos =====
function cargar_datos_mapa()
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=datos_mapa_clientes_dsft";
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = {ERROR: "No se pudo cargar el mapa de clientes"};
            }
        if(datos.ERROR)
            {
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        global_datos_mapa = datos;
        indexar_datos_mapa();
        llenar_selects_mapa();
        pintar_mapa_completo(true);
        mostrar_segun_url_mapa();
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo cargar el mapa de clientes");
        });
    }

function indexar_datos_mapa()
    {
    var clientes = global_datos_mapa.CLIENTES;
    var marcaciones = global_datos_mapa.MARCACIONES;
    var trucks = global_datos_mapa.TRUCKS;
    global_cliente_mapa = {};
    global_truck_mapa = {};
    global_marcaciones_cliente_mapa = {};
    global_marcaciones_truck_mapa = {};
    global_orden_cliente_mapa = {};
    for(var i=1; i<=clientes.length; i++)
        {
        clientes[i-1].BUSCAR = normalizar_texto_mapa(clientes[i-1].NOMBRE);
        global_cliente_mapa[clientes[i-1].CODIGO] = clientes[i-1];
        global_orden_cliente_mapa[clientes[i-1].CODIGO] = i;
        global_marcaciones_cliente_mapa[clientes[i-1].CODIGO] = [];
        }
    for(var i=1; i<=trucks.length; i++)
        {
        trucks[i-1].BUSCAR = normalizar_texto_mapa(trucks[i-1].NOMBRE);
        global_truck_mapa[trucks[i-1].CODIGO] = trucks[i-1];
        global_marcaciones_truck_mapa[trucks[i-1].CODIGO] = [];
        }
    for(var i=1; i<=marcaciones.length; i++)
        {
        var marcacion = marcaciones[i-1];
        marcacion.BUSCAR = normalizar_texto_mapa(marcacion.NOMBRE);
        if(marcacion.CODIGOCLIENTE > 0)
            global_marcaciones_cliente_mapa[marcacion.CODIGOCLIENTE].push(marcacion);
        if(marcacion.CODIGOTRUCK > 0)
            global_marcaciones_truck_mapa[marcacion.CODIGOTRUCK].push(marcacion);
        }
    }

function llenar_selects_mapa()
    {
    var clientes = global_datos_mapa.CLIENTES;
    var trucks = global_datos_mapa.TRUCKS;
    var select_cliente = $("#id_filtro_cliente_mapa");
    var select_truck = $("#id_filtro_truck_mapa");
    var select_mental = $("#id_cliente_mental_mapa");
    select_cliente.empty().append(new Option("Todos", "0"));
    select_truck.empty().append(new Option("Todos", "0"));
    select_mental.empty();
    for(var i=1; i<=clientes.length; i++)
        {
        var texto_cliente = clientes[i-1].NOMBRE + (es_inactivo_mapa(clientes[i-1]) ? " (INACTIVO)" : "");
        select_cliente.append(new Option(texto_cliente, clientes[i-1].CODIGO));
        select_mental.append(new Option(texto_cliente, clientes[i-1].CODIGO));
        }
    for(var i=1; i<=trucks.length; i++)
        {
        var texto_truck = trucks[i-1].NOMBRE + (es_inactivo_mapa(trucks[i-1]) ? " (INACTIVO)" : "");
        select_truck.append(new Option(texto_truck, trucks[i-1].CODIGO));
        }
    select_cliente.val("0").trigger("change.select2");
    select_truck.val("0").trigger("change.select2");
    }

// Lo que entra con "Ver inactivos" y los problemas (sin los otros filtros).
// Sin "Ver inactivos" no entran los inactivos ni las marcaciones de un
// cliente inactivo.
function base_mapa()
    {
    var ver_inactivos = $("#id_ver_inactivos_mapa").prop("checked");
    var base = {clientes: [], marcaciones: [], trucks: [], cliente: {}, truck: {}, marcaciones_cliente: {}, marcaciones_truck: {},
        sin_truck: [], sin_cliente: [], sin_marcaciones: [], inactivos: []};
    var clientes = global_datos_mapa.CLIENTES;
    var marcaciones = global_datos_mapa.MARCACIONES;
    var trucks = global_datos_mapa.TRUCKS;
    for(var i=1; i<=clientes.length; i++)
        {
        var cliente = clientes[i-1];
        if(!ver_inactivos && es_inactivo_mapa(cliente))
            continue;
        base.clientes.push(cliente);
        base.cliente[cliente.CODIGO] = cliente;
        base.marcaciones_cliente[cliente.CODIGO] = [];
        }
    for(var i=1; i<=trucks.length; i++)
        {
        var truck = trucks[i-1];
        if(!ver_inactivos && es_inactivo_mapa(truck))
            continue;
        base.trucks.push(truck);
        base.truck[truck.CODIGO] = truck;
        base.marcaciones_truck[truck.CODIGO] = [];
        }
    for(var i=1; i<=marcaciones.length; i++)
        {
        var marcacion = marcaciones[i-1];
        if(!ver_inactivos && es_inactivo_mapa(marcacion))
            continue;
        if(marcacion.CODIGOCLIENTE > 0 && !base.cliente[marcacion.CODIGOCLIENTE])
            continue;
        base.marcaciones.push(marcacion);
        if(marcacion.CODIGOCLIENTE > 0)
            base.marcaciones_cliente[marcacion.CODIGOCLIENTE].push(marcacion);
        if(marcacion.CODIGOTRUCK > 0 && base.truck[marcacion.CODIGOTRUCK])
            base.marcaciones_truck[marcacion.CODIGOTRUCK].push(marcacion);
        if(marcacion.CODIGOCLIENTE == 0)
            base.sin_cliente.push(marcacion);
        if(marcacion.CODIGOTRUCK == 0 && !es_inactivo_mapa(marcacion))
            base.sin_truck.push(marcacion);
        }
    // Inactivos en el orden clientes, marcaciones, trucks.
    for(var i=1; i<=base.clientes.length; i++)
        {
        var cliente = base.clientes[i-1];
        if(es_inactivo_mapa(cliente))
            base.inactivos.push({TIPO: "C", OBJETO: cliente});
        else if(global_marcaciones_cliente_mapa[cliente.CODIGO].length == 0)
            base.sin_marcaciones.push(cliente);
        }
    for(var i=1; i<=base.marcaciones.length; i++)
        {
        if(es_inactivo_mapa(base.marcaciones[i-1]))
            base.inactivos.push({TIPO: "M", OBJETO: base.marcaciones[i-1]});
        }
    for(var i=1; i<=base.trucks.length; i++)
        {
        if(es_inactivo_mapa(base.trucks[i-1]))
            base.inactivos.push({TIPO: "T", OBJETO: base.trucks[i-1]});
        }
    return base;
    }

// ===== Filtros =====
// Cada marcacion es una "unidad" con su cliente y su truck; un cliente o un
// truck sin marcaciones es una unidad sola. Un filtro deja pasar la unidad si
// alguno de sus elementos coincide, asi se ven los que coinciden y sus
// conexiones.
function unidades_visibles_mapa(base)
    {
    var texto = normalizar_texto_mapa($("#id_buscar_mapa").val());
    var codigo_cliente = parseInt($("#id_filtro_cliente_mapa").val()) || 0;
    var codigo_truck = parseInt($("#id_filtro_truck_mapa").val()) || 0;
    var problema = global_problema_mapa;
    var coincide = function(normalizado)
        {
        return texto == "" || normalizado.indexOf(texto) >= 0;
        };
    var visibles = {marcaciones: [], clientes_solos: [], trucks_solos: []};
    for(var i=1; i<=base.marcaciones.length; i++)
        {
        var marcacion = base.marcaciones[i-1];
        var cliente = marcacion.CODIGOCLIENTE > 0 ? base.cliente[marcacion.CODIGOCLIENTE] : null;
        var truck = marcacion.CODIGOTRUCK > 0 ? (base.truck[marcacion.CODIGOTRUCK] || null) : null;
        if(!(coincide(marcacion.BUSCAR) || (cliente && coincide(cliente.BUSCAR)) || (truck && coincide(truck.BUSCAR))))
            continue;
        if(codigo_cliente > 0 && marcacion.CODIGOCLIENTE != codigo_cliente)
            continue;
        if(codigo_truck > 0 && marcacion.CODIGOTRUCK != codigo_truck)
            continue;
        if(problema == "SINTRUCK" && !(marcacion.CODIGOTRUCK == 0 && !es_inactivo_mapa(marcacion)))
            continue;
        if(problema == "SINCLIENTE" && marcacion.CODIGOCLIENTE != 0)
            continue;
        if(problema == "SINMARCACIONES")
            continue;
        if(problema == "INACTIVOS" && !(es_inactivo_mapa(marcacion) || (cliente && es_inactivo_mapa(cliente)) || (truck && es_inactivo_mapa(truck))))
            continue;
        visibles.marcaciones.push(marcacion);
        }
    for(var i=1; i<=base.clientes.length; i++)
        {
        var cliente = base.clientes[i-1];
        if(base.marcaciones_cliente[cliente.CODIGO].length > 0 || !coincide(cliente.BUSCAR) || codigo_truck > 0)
            continue;
        if(codigo_cliente > 0 && cliente.CODIGO != codigo_cliente)
            continue;
        if(problema == "SINTRUCK" || problema == "SINCLIENTE")
            continue;
        if(problema == "SINMARCACIONES" && !(global_marcaciones_cliente_mapa[cliente.CODIGO].length == 0 && !es_inactivo_mapa(cliente)))
            continue;
        if(problema == "INACTIVOS" && !es_inactivo_mapa(cliente))
            continue;
        visibles.clientes_solos.push(cliente);
        }
    for(var i=1; i<=base.trucks.length; i++)
        {
        var truck = base.trucks[i-1];
        if(base.marcaciones_truck[truck.CODIGO].length > 0 || !coincide(truck.BUSCAR) || codigo_cliente > 0)
            continue;
        if(codigo_truck > 0 && truck.CODIGO != codigo_truck)
            continue;
        if(problema != "" && !(problema == "INACTIVOS" && es_inactivo_mapa(truck)))
            continue;
        visibles.trucks_solos.push(truck);
        }
    return visibles;
    }

// ===== Textos de las tarjetas =====
function subtexto_cliente_mapa(cliente)
    {
    var todas = global_marcaciones_cliente_mapa[cliente.CODIGO];
    var inactivas = 0;
    for(var i=1; i<=todas.length; i++)
        {
        if(es_inactivo_mapa(todas[i-1]))
            inactivas++;
        }
    var texto = (todas.length == 0) ? "Sin marcaciones" : plural_mapa(todas.length, "marcación", "marcaciones");
    if(inactivas > 0)
        texto += " (" + plural_mapa(inactivas, "inactiva", "inactivas") + ")";
    if(es_inactivo_mapa(cliente))
        texto += " · INACTIVO";
    return texto;
    }

function subtexto_truck_mapa(truck)
    {
    var todas = global_marcaciones_truck_mapa[truck.CODIGO];
    var clientes = {};
    var numero_clientes = 0;
    for(var i=1; i<=todas.length; i++)
        {
        var codigo_cliente = todas[i-1].CODIGOCLIENTE;
        if(codigo_cliente > 0 && !clientes[codigo_cliente])
            {
            clientes[codigo_cliente] = 1;
            numero_clientes++;
            }
        }
    var texto = (todas.length == 0) ? "Sin marcaciones" : plural_mapa(todas.length, "marcación", "marcaciones") + " · " + plural_mapa(numero_clientes, "cliente", "clientes");
    if(es_inactivo_mapa(truck))
        texto += " · INACTIVO";
    return texto;
    }

function html_cliente_mapa(cliente, y)
    {
    var clase = "estado_normal_mapa";
    var color = "#88010e";
    if(es_inactivo_mapa(cliente))
        {
        clase = "estado_inactivo_mapa";
        color = "#8a8a8a";
        }
    else if(global_marcaciones_cliente_mapa[cliente.CODIGO].length == 0)
        {
        clase = "estado_sin_marcaciones_mapa";
        color = "#8a4b00";
        }
    var nombre = escapar_html_dsft(cliente.NOMBRE);
    return '<div class="tarjeta_mapa tarjeta_cliente_mapa ' + clase + '" data-tipo="C" data-codigo="' + cliente.CODIGO + '"'
        + ' title="' + nombre + ' · Clic: su mapa mental" style="left: ' + MAPA_X_CLIENTE + 'px; top: ' + (y - 22) + 'px;">'
        + icono_cliente_mapa(color, 16)
        + '<span class="texto_tarjeta_mapa"><b class="linea_texto_mapa">' + nombre + '</b>'
        + '<span class="linea_texto_mapa subtexto_mapa">' + escapar_html_dsft(subtexto_cliente_mapa(cliente)) + '</span></span></div>';
    }

function html_marcacion_mapa(marcacion, y, truck_oculto)
    {
    var nombre = escapar_html_dsft(marcacion.NOMBRE);
    var clase = "estado_normal_mapa";
    var color = "#9a1616";
    var detalle = '<span style="color: #666666;">· ' + marcacion.CODIGO + '</span>';
    var titulo = "Marcación " + marcacion.CODIGO + ": " + marcacion.NOMBRE;
    if(es_inactivo_mapa(marcacion))
        {
        clase = "estado_inactivo_mapa";
        color = "#8a8a8a";
        detalle = '· ' + marcacion.CODIGO + ' · INACTIVA' + (marcacion.CODIGOCLIENTE == 0 ? ' · SIN CLIENTE' : '');
        }
    else if(marcacion.CODIGOCLIENTE == 0)
        {
        clase = "estado_sin_truck_mapa";
        color = "#c62828";
        detalle = '<span class="texto_rojo_mapa">· SIN CLIENTE' + (marcacion.CODIGOTRUCK == 0 ? ' · SIN TRUCK' : '') + '</span>';
        }
    else if(marcacion.CODIGOTRUCK == 0)
        {
        clase = "estado_sin_truck_mapa";
        color = "#c62828";
        detalle = '<span class="texto_rojo_mapa">· SIN TRUCK</span>';
        }
    if(marcacion.CODIGOCLIENTE == 0)
        titulo += " · Sin cliente";
    if(marcacion.CODIGOTRUCK == 0)
        titulo += " · Sin truck";
    if(truck_oculto)
        titulo += " · Su truck (" + truck_oculto.NOMBRE + ") está inactivo";
    return '<div class="tarjeta_mapa tarjeta_marcacion_mapa ' + clase + '" data-tipo="M" data-codigo="' + marcacion.CODIGO + '"'
        + ' title="' + escapar_html_dsft(titulo + " · Clic: abrir la marcación") + '" style="left: ' + MAPA_X_MARCACION + 'px; top: ' + (y - 15) + 'px;">'
        + icono_marcacion_mapa(color)
        + '<span class="texto_tarjeta_mapa"><b>' + nombre + '</b> ' + detalle + '</span></div>';
    }

function html_truck_mapa(truck, y)
    {
    var inactivo = es_inactivo_mapa(truck);
    var nombre = escapar_html_dsft(truck.NOMBRE);
    return '<div class="tarjeta_mapa tarjeta_truck_mapa ' + (inactivo ? "estado_inactivo_mapa" : "estado_normal_mapa") + '" data-tipo="T" data-codigo="' + truck.CODIGO + '"'
        + ' title="' + nombre + ' · Clic: abrir el truck" style="left: ' + MAPA_X_TRUCK + 'px; top: ' + (y - 28) + 'px;">'
        + icono_truck_mapa(inactivo ? "#8a8a8a" : "#155a60", 20)
        + '<span class="texto_tarjeta_mapa"><b class="linea_texto_mapa">' + nombre + '</b>'
        + '<span class="linea_texto_mapa subtexto_mapa">' + escapar_html_dsft(subtexto_truck_mapa(truck)) + '</span></span></div>';
    }

// Linea curva de la maqueta entre dos puntos.
function curva_mapa(x1, y1, x2, y2)
    {
    var medio = Math.round((x1 + x2) / 2);
    return "M" + x1 + " " + y1 + " C" + medio + " " + y1 + " " + medio + " " + y2 + " " + x2 + " " + y2;
    }

function linea_svg_mapa(d, codigo_marcacion, tipo_linea)
    {
    var estilo = 'class="linea_mapa linea_normal_mapa" stroke="#dcbcbc" stroke-width="1.6"';
    if(tipo_linea == "MT")
        estilo = 'class="linea_mapa linea_normal_mapa" stroke="#a9c9cb" stroke-width="1.6"';
    if(tipo_linea == "GRIS")
        estilo = 'class="linea_mapa linea_normal_mapa" stroke="#c4c4c4" stroke-width="1.6" stroke-dasharray="5 5"';
    if(tipo_linea == "SINTRUCK")
        estilo = 'class="linea_mapa" stroke="#c62828" stroke-width="2" stroke-dasharray="4 4"';
    if(tipo_linea == "OCULTO")
        estilo = 'class="linea_mapa" stroke="#b5b5b5" stroke-width="2" stroke-dasharray="4 4"';
    return '<path d="' + d + '" data-m="' + codigo_marcacion + '" ' + estilo + '></path>';
    }

// Final de la linea de una marcacion sin truck: corta y con un circulo.
function punta_sin_truck_mapa(x, y, codigo_marcacion, color)
    {
    return '<path d="M' + x + ' ' + y + ' L' + (x + 46) + ' ' + y + '" data-m="' + codigo_marcacion + '" class="linea_mapa" stroke="' + color + '" stroke-width="2" stroke-dasharray="4 4"></path>'
        + '<circle cx="' + (x + 52) + '" cy="' + y + '" r="5" fill="#ffffff" stroke="' + color + '" stroke-width="2" data-m="' + codigo_marcacion + '" class="linea_mapa"></circle>';
    }

// ===== Posicion de los trucks =====
// Cada truck a la altura promedio de sus marcaciones; si dos se encimarian,
// el grupo se reparte alrededor de su promedio (sin encimarse).
function posicionar_trucks_mapa(trucks_objetivo, minimo)
    {
    trucks_objetivo.sort(function(a, b)
        {
        return (a.OBJETIVO - b.OBJETIVO) || (a.ORDEN - b.ORDEN);
        });
    var bloques = [];
    for(var i=1; i<=trucks_objetivo.length; i++)
        {
        bloques.push({INICIO: i - 1, CANTIDAD: 1, SUMA: trucks_objetivo[i-1].OBJETIVO});
        for(var intento=1; intento<=bloques.length; intento++)
            {
            if(bloques.length < 2)
                break;
            var ultimo = bloques[bloques.length - 1];
            var anterior = bloques[bloques.length - 2];
            var fin_anterior = anterior.SUMA / anterior.CANTIDAD + (anterior.CANTIDAD - 1) * MAPA_PASO_TRUCK;
            if(ultimo.SUMA / ultimo.CANTIDAD >= fin_anterior + MAPA_PASO_TRUCK)
                break;
            anterior.SUMA = anterior.SUMA + ultimo.SUMA - ultimo.CANTIDAD * anterior.CANTIDAD * MAPA_PASO_TRUCK;
            anterior.CANTIDAD += ultimo.CANTIDAD;
            bloques.pop();
            }
        }
    var previo = minimo - MAPA_PASO_TRUCK;
    for(var b=1; b<=bloques.length; b++)
        {
        var bloque = bloques[b-1];
        var inicio = bloque.SUMA / bloque.CANTIDAD;
        for(var k=1; k<=bloque.CANTIDAD; k++)
            {
            var y = Math.max(Math.round(inicio + (k - 1) * MAPA_PASO_TRUCK), previo + MAPA_PASO_TRUCK);
            trucks_objetivo[bloque.INICIO + k - 1].Y = y;
            previo = y;
            }
        }
    return previo;
    }

// ===== Mapa completo =====
// recalcular_base: al cargar y con "Ver inactivos" (PARA REVISAR y las
// barras solo cambian ahi); BUSCAR, CLIENTE, TRUCK y los chips solo redibujan.
function pintar_mapa_completo(recalcular_base)
    {
    if(!global_datos_mapa)
        return;
    if(recalcular_base || !global_base_mapa)
        {
        global_base_mapa = base_mapa();
        pintar_para_revisar_mapa(global_base_mapa);
        pintar_barras_trucks_mapa(global_base_mapa);
        }
    var base = global_base_mapa;
    // Si el chip elegido ya no tiene elementos (por "Ver inactivos"), se suelta.
    if((global_problema_mapa == "SINTRUCK" && base.sin_truck.length == 0)
        || (global_problema_mapa == "SINCLIENTE" && base.sin_cliente.length == 0)
        || (global_problema_mapa == "SINMARCACIONES" && base.sin_marcaciones.length == 0)
        || (global_problema_mapa == "INACTIVOS" && base.inactivos.length == 0))
        global_problema_mapa = "";
    pintar_chips_mapa(base);
    pintar_diagrama_mapa(base, unidades_visibles_mapa(base));
    }

function pintar_diagrama_mapa(base, visibles)
    {
    quitar_resalte_mapa();
    // Marcaciones visibles por cliente, en el orden del servidor (por nombre).
    var por_cliente = {};
    var sueltas = [];
    var clientes_dibujo = [];
    for(var i=1; i<=visibles.marcaciones.length; i++)
        {
        var marcacion = visibles.marcaciones[i-1];
        if(marcacion.CODIGOCLIENTE == 0)
            {
            sueltas.push(marcacion);
            continue;
            }
        if(!por_cliente[marcacion.CODIGOCLIENTE])
            {
            por_cliente[marcacion.CODIGOCLIENTE] = [];
            clientes_dibujo.push(base.cliente[marcacion.CODIGOCLIENTE]);
            }
        por_cliente[marcacion.CODIGOCLIENTE].push(marcacion);
        }
    for(var i=1; i<=visibles.clientes_solos.length; i++)
        {
        clientes_dibujo.push(visibles.clientes_solos[i-1]);
        por_cliente[visibles.clientes_solos[i-1].CODIGO] = [];
        }
    clientes_dibujo.sort(function(a, b)
        {
        return global_orden_cliente_mapa[a.CODIGO] - global_orden_cliente_mapa[b.CODIGO];
        });

    var dibujo = {tarjetas: {}, lineas: {}, marcaciones_cliente: {}, marcaciones_truck: {}, cliente_marcacion: {}, truck_marcacion: {}};
    var html_tarjetas = "";
    var html_lineas = "";
    var y_marcacion = {};
    var cursor = MAPA_PRIMERA_FILA;
    var fondo = 0;

    for(var i=1; i<=clientes_dibujo.length; i++)
        {
        var cliente = clientes_dibujo[i-1];
        var lista = por_cliente[cliente.CODIGO];
        var y_cliente = cursor;
        dibujo.marcaciones_cliente[cliente.CODIGO] = [];
        if(lista.length > 0)
            {
            for(var k=1; k<=lista.length; k++)
                {
                y_marcacion[lista[k-1].CODIGO] = cursor + (k - 1) * MAPA_FILA;
                dibujo.marcaciones_cliente[cliente.CODIGO].push(lista[k-1].CODIGO);
                dibujo.cliente_marcacion[lista[k-1].CODIGO] = cliente.CODIGO;
                }
            y_cliente = Math.round((cursor + cursor + (lista.length - 1) * MAPA_FILA) / 2);
            cursor += (lista.length - 1) * MAPA_FILA;
            }
        html_tarjetas += html_cliente_mapa(cliente, y_cliente);
        for(var k=1; k<=lista.length; k++)
            {
            var marcacion = lista[k-1];
            var gris = es_inactivo_mapa(marcacion) || es_inactivo_mapa(cliente);
            html_lineas += linea_svg_mapa(curva_mapa(MAPA_X_CLIENTE + 260, y_cliente, MAPA_X_MARCACION, y_marcacion[marcacion.CODIGO]), marcacion.CODIGO, gris ? "GRIS" : "CM");
            }
        fondo = Math.max(fondo, y_cliente + 22, cursor + 15);
        cursor += MAPA_FILA + MAPA_SEPARACION_GRUPO;
        }
    // Marcaciones sin cliente: al final de la columna, sin linea a la izquierda.
    if(sueltas.length > 0)
        {
        html_tarjetas += '<div class="etiqueta_sin_cliente_mapa" style="left: ' + MAPA_X_CLIENTE + 'px; top: ' + (cursor - 8) + 'px;">Marcaciones sin cliente &rarr;</div>';
        for(var k=1; k<=sueltas.length; k++)
            {
            y_marcacion[sueltas[k-1].CODIGO] = cursor + (k - 1) * MAPA_FILA;
            }
        cursor += (sueltas.length - 1) * MAPA_FILA;
        fondo = Math.max(fondo, cursor + 15);
        cursor += MAPA_FILA + MAPA_SEPARACION_GRUPO;
        }

    // Trucks: a la altura promedio de sus marcaciones visibles.
    var marcaciones_dibujo = [];
    for(var i=1; i<=clientes_dibujo.length; i++)
        {
        marcaciones_dibujo = marcaciones_dibujo.concat(por_cliente[clientes_dibujo[i-1].CODIGO]);
        }
    marcaciones_dibujo = marcaciones_dibujo.concat(sueltas);
    var objetivo_truck = {};
    var trucks_objetivo = [];
    for(var i=1; i<=marcaciones_dibujo.length; i++)
        {
        var marcacion = marcaciones_dibujo[i-1];
        var truck = marcacion.CODIGOTRUCK > 0 ? base.truck[marcacion.CODIGOTRUCK] : null;
        if(!truck)
            continue;
        if(!objetivo_truck[truck.CODIGO])
            {
            objetivo_truck[truck.CODIGO] = {TRUCK: truck, SUMA: 0, CANTIDAD: 0, ORDEN: trucks_objetivo.length + 1};
            trucks_objetivo.push(objetivo_truck[truck.CODIGO]);
            dibujo.marcaciones_truck[truck.CODIGO] = [];
            }
        objetivo_truck[truck.CODIGO].SUMA += y_marcacion[marcacion.CODIGO];
        objetivo_truck[truck.CODIGO].CANTIDAD++;
        dibujo.marcaciones_truck[truck.CODIGO].push(marcacion.CODIGO);
        dibujo.truck_marcacion[marcacion.CODIGO] = truck.CODIGO;
        }
    for(var i=1; i<=trucks_objetivo.length; i++)
        {
        trucks_objetivo[i-1].OBJETIVO = trucks_objetivo[i-1].SUMA / trucks_objetivo[i-1].CANTIDAD;
        }
    var ultimo_truck = posicionar_trucks_mapa(trucks_objetivo, MAPA_PRIMERA_FILA);
    var y_truck = {};
    for(var i=1; i<=trucks_objetivo.length; i++)
        {
        y_truck[trucks_objetivo[i-1].TRUCK.CODIGO] = trucks_objetivo[i-1].Y;
        html_tarjetas += html_truck_mapa(trucks_objetivo[i-1].TRUCK, trucks_objetivo[i-1].Y);
        fondo = Math.max(fondo, trucks_objetivo[i-1].Y + 28);
        }
    // Trucks sin marcaciones: debajo de los demas.
    var y_solo = Math.max(ultimo_truck + MAPA_PASO_TRUCK, MAPA_PRIMERA_FILA);
    for(var i=1; i<=visibles.trucks_solos.length; i++)
        {
        var truck = visibles.trucks_solos[i-1];
        dibujo.marcaciones_truck[truck.CODIGO] = [];
        html_tarjetas += html_truck_mapa(truck, y_solo);
        fondo = Math.max(fondo, y_solo + 28);
        y_solo += MAPA_PASO_TRUCK;
        }

    // Marcaciones y su linea al truck.
    for(var i=1; i<=marcaciones_dibujo.length; i++)
        {
        var marcacion = marcaciones_dibujo[i-1];
        var y = y_marcacion[marcacion.CODIGO];
        var truck_oculto = (marcacion.CODIGOTRUCK > 0 && !base.truck[marcacion.CODIGOTRUCK]) ? global_truck_mapa[marcacion.CODIGOTRUCK] : null;
        html_tarjetas += html_marcacion_mapa(marcacion, y, truck_oculto);
        if(marcacion.CODIGOTRUCK == 0)
            html_lineas += punta_sin_truck_mapa(MAPA_X_MARCACION + 230, y, marcacion.CODIGO, es_inactivo_mapa(marcacion) ? "#b5b5b5" : "#c62828");
        else if(truck_oculto)
            html_lineas += punta_sin_truck_mapa(MAPA_X_MARCACION + 230, y, marcacion.CODIGO, "#b5b5b5");
        else
            {
            var truck = base.truck[marcacion.CODIGOTRUCK];
            var gris = es_inactivo_mapa(marcacion) || es_inactivo_mapa(truck);
            html_lineas += linea_svg_mapa(curva_mapa(MAPA_X_MARCACION + 230, y, MAPA_X_TRUCK, y_truck[truck.CODIGO]), marcacion.CODIGO, gris ? "GRIS" : "MT");
            }
        }

    var lienzo = $("#id_diagrama_completo_mapa");
    if(clientes_dibujo.length == 0 && sueltas.length == 0 && visibles.trucks_solos.length == 0)
        {
        lienzo.css({width: "auto", height: "auto"});
        lienzo[0].innerHTML = '<div class="vacio_mapa">Ningún cliente, marcación o truck coincide con los filtros.</div>';
        global_dibujo_mapa = null;
        return;
        }
    var alto = fondo + 24;
    var html = '<svg aria-hidden="true" width="' + MAPA_ANCHO + '" height="' + alto + '" viewBox="0 0 ' + MAPA_ANCHO + ' ' + alto + '">' + html_lineas + '</svg>'
        + '<div class="cabecera_columna_mapa" style="left: ' + MAPA_X_CLIENTE + 'px; width: 260px;">CLIENTES</div>'
        + '<div class="cabecera_columna_mapa" style="left: ' + MAPA_X_MARCACION + 'px; width: 230px;">MARCACIONES</div>'
        + '<div class="cabecera_columna_mapa" style="left: ' + MAPA_X_TRUCK + 'px; width: 260px;">TRUCKS</div>'
        + html_tarjetas;
    // innerHTML directo: con cientos de tarjetas, .html() de jQuery tardaba en
    // limpiar uno por uno los nodos anteriores (no tienen datos de jQuery; los
    // eventos estan delegados en el lienzo).
    lienzo.css({width: MAPA_ANCHO + "px", height: alto + "px"});
    lienzo[0].innerHTML = html;

    // Indices de lo pintado, para el resalte con el mouse.
    var tarjetas = lienzo[0].querySelectorAll(".tarjeta_mapa");
    for(var i=1; i<=tarjetas.length; i++)
        {
        dibujo.tarjetas[tarjetas[i-1].getAttribute("data-tipo") + tarjetas[i-1].getAttribute("data-codigo")] = tarjetas[i-1];
        }
    var lineas = lienzo[0].querySelectorAll(".linea_mapa");
    for(var i=1; i<=lineas.length; i++)
        {
        var codigo_linea = lineas[i-1].getAttribute("data-m");
        if(!dibujo.lineas[codigo_linea])
            dibujo.lineas[codigo_linea] = [];
        dibujo.lineas[codigo_linea].push(lineas[i-1]);
        }
    global_dibujo_mapa = dibujo;
    }

// Mouse encima: el elemento, sus conexiones y sus lineas en rojo; lo demas atenuado.
function resaltar_mapa(tipo, codigo)
    {
    var dibujo = global_dibujo_mapa;
    if(!dibujo)
        return;
    quitar_resalte_mapa();
    var marcaciones = [];
    var clientes = {};
    var trucks = {};
    if(tipo == "C")
        {
        marcaciones = dibujo.marcaciones_cliente[codigo] || [];
        clientes[codigo] = 1;
        }
    if(tipo == "T")
        {
        marcaciones = dibujo.marcaciones_truck[codigo] || [];
        trucks[codigo] = 1;
        }
    if(tipo == "M")
        marcaciones = [codigo];
    var elementos = [];
    for(var i=1; i<=marcaciones.length; i++)
        {
        var codigo_marcacion = marcaciones[i-1];
        if(dibujo.cliente_marcacion[codigo_marcacion])
            clientes[dibujo.cliente_marcacion[codigo_marcacion]] = 1;
        if(dibujo.truck_marcacion[codigo_marcacion])
            trucks[dibujo.truck_marcacion[codigo_marcacion]] = 1;
        elementos.push(dibujo.tarjetas["M" + codigo_marcacion]);
        elementos = elementos.concat(dibujo.lineas[codigo_marcacion] || []);
        }
    var codigos_clientes = Object.keys(clientes);
    for(var i=1; i<=codigos_clientes.length; i++)
        {
        elementos.push(dibujo.tarjetas["C" + codigos_clientes[i-1]]);
        }
    var codigos_trucks = Object.keys(trucks);
    for(var i=1; i<=codigos_trucks.length; i++)
        {
        elementos.push(dibujo.tarjetas["T" + codigos_trucks[i-1]]);
        }
    for(var i=1; i<=elementos.length; i++)
        {
        var elemento = elementos[i-1];
        if(!elemento)
            continue;
        elemento.classList.add("resaltado_mapa");
        // Las lineas resaltadas pasan arriba de las demas.
        if(elemento.parentNode && elemento.parentNode.tagName && elemento.parentNode.tagName.toLowerCase() == "svg")
            elemento.parentNode.appendChild(elemento);
        global_resaltados_mapa.push(elemento);
        }
    $("#id_diagrama_completo_mapa").addClass("mapa_resaltando");
    }

function quitar_resalte_mapa()
    {
    for(var i=1; i<=global_resaltados_mapa.length; i++)
        {
        global_resaltados_mapa[i-1].classList.remove("resaltado_mapa");
        }
    global_resaltados_mapa = [];
    $("#id_diagrama_completo_mapa").removeClass("mapa_resaltando");
    }

// ===== Chips, PARA REVISAR y MARCACIONES POR TRUCK =====
function chip_problema_mapa(clave, clase, texto)
    {
    var activo = (global_problema_mapa == clave) ? " chip_activo_mapa" : "";
    var titulo = (global_problema_mapa == clave) ? "Clic: ver todos" : "Clic: ver solo estos";
    return '<span class="chip_mapa chip_problema_mapa ' + clase + activo + '" data-problema="' + clave + '" title="' + titulo + '">' + texto + '</span>';
    }

function pintar_chips_mapa(base)
    {
    var html = '<span class="chip_mapa"><b>' + base.clientes.length + '</b> ' + (base.clientes.length == 1 ? "cliente" : "clientes")
        + ' · <b>' + base.marcaciones.length + '</b> ' + (base.marcaciones.length == 1 ? "marcación" : "marcaciones")
        + ' · <b>' + base.trucks.length + '</b> ' + (base.trucks.length == 1 ? "truck" : "trucks") + '</span>';
    if(base.sin_truck.length > 0)
        html += chip_problema_mapa("SINTRUCK", "chip_rojo", plural_mapa(base.sin_truck.length, "marcación", "marcaciones") + " sin truck");
    if(base.sin_cliente.length > 0)
        html += chip_problema_mapa("SINCLIENTE", "chip_rojo", plural_mapa(base.sin_cliente.length, "marcación", "marcaciones") + " sin cliente");
    if(base.sin_marcaciones.length > 0)
        html += chip_problema_mapa("SINMARCACIONES", "chip_naranja", plural_mapa(base.sin_marcaciones.length, "cliente", "clientes") + " sin marcaciones");
    if(base.inactivos.length > 0)
        html += chip_problema_mapa("INACTIVOS", "chip_gris", plural_mapa(base.inactivos.length, "inactivo", "inactivos"));
    $("#id_chips_mapa").html(html);
    }

function item_revisar_mapa(color, nombre, texto, archivo, codigo, enlace)
    {
    return '<li><span aria-hidden="true" class="punto_revisar_mapa" style="background: ' + color + ';"></span>'
        + '<span><b>' + escapar_html_dsft(nombre) + '</b> ' + texto + '<br>'
        + '<a href="' + archivo + '?codigo=' + codigo + '" target="_blank">' + enlace + '</a></span></li>';
    }

function pintar_para_revisar_mapa(base)
    {
    var html = "";
    for(var i=1; i<=base.sin_truck.length; i++)
        {
        html += item_revisar_mapa("#c62828", base.sin_truck[i-1].NOMBRE, "no tiene truck.", "consola_marcaciones.php", base.sin_truck[i-1].CODIGO, "Asignar truck");
        }
    for(var i=1; i<=base.sin_cliente.length; i++)
        {
        html += item_revisar_mapa("#9a1616", base.sin_cliente[i-1].NOMBRE, "no tiene cliente.", "consola_marcaciones.php", base.sin_cliente[i-1].CODIGO, "Asignar cliente");
        }
    for(var i=1; i<=base.sin_marcaciones.length; i++)
        {
        html += item_revisar_mapa("#d88a1f", base.sin_marcaciones[i-1].NOMBRE, "no tiene marcaciones.", "consola_clientes_dsft.php", base.sin_marcaciones[i-1].CODIGO, "Abrir el cliente");
        }
    for(var i=1; i<=base.inactivos.length; i++)
        {
        var inactivo = base.inactivos[i-1];
        if(inactivo.TIPO == "C")
            html += item_revisar_mapa("#9a9a9a", inactivo.OBJETO.NOMBRE, "está inactivo.", "consola_clientes_dsft.php", inactivo.OBJETO.CODIGO, "Abrir el cliente");
        if(inactivo.TIPO == "M")
            html += item_revisar_mapa("#9a9a9a", inactivo.OBJETO.NOMBRE, "está inactiva.", "consola_marcaciones.php", inactivo.OBJETO.CODIGO, "Abrir la marcación");
        if(inactivo.TIPO == "T")
            html += item_revisar_mapa("#9a9a9a", inactivo.OBJETO.NOMBRE, "está inactivo.", "consola_trucks.php", inactivo.OBJETO.CODIGO, "Abrir el truck");
        }
    if(html == "")
        html = '<li><span aria-hidden="true" class="punto_revisar_mapa" style="background: #155a60;"></span><span>Todo en orden.</span></li>';
    $("#id_para_revisar_mapa").html(html);
    }

function pintar_barras_trucks_mapa(base)
    {
    var filas = [];
    var maximo = 0;
    for(var i=1; i<=base.trucks.length; i++)
        {
        var cantidad = base.marcaciones_truck[base.trucks[i-1].CODIGO].length;
        if(cantidad == 0)
            continue;
        filas.push({TRUCK: base.trucks[i-1], CANTIDAD: cantidad, ORDEN: i});
        maximo = Math.max(maximo, cantidad);
        }
    filas.sort(function(a, b)
        {
        return (b.CANTIDAD - a.CANTIDAD) || (a.ORDEN - b.ORDEN);
        });
    var html = "";
    for(var i=1; i<=filas.length; i++)
        {
        var nombre = escapar_html_dsft(filas[i-1].TRUCK.NOMBRE);
        var ancho = Math.max(2, Math.round(filas[i-1].CANTIDAD * 100 / maximo));
        html += '<div class="fila_barra_mapa"><span class="nombre_barra_mapa" title="' + nombre + '">' + nombre + '</span>'
            + '<span class="fondo_barra_mapa"><span class="relleno_barra_mapa" style="width: ' + ancho + '%;"></span></span>'
            + '<b class="numero_barra_mapa">' + filas[i-1].CANTIDAD + '</b></div>';
        }
    if(html == "")
        html = '<div style="text-align: center; color: #5f5f5f;">Ninguna marcación tiene truck.</div>';
    $("#id_barras_trucks_mapa").html(html);
    }

// ===== Mapa mental de un cliente =====
function pintar_mapa_mental(codigo_cliente)
    {
    var cliente = global_cliente_mapa[codigo_cliente];
    var lienzo = $("#id_diagrama_mental_mapa");
    if(!cliente)
        {
        $("#id_cliente_mental_mapa").val(null).trigger("change.select2");
        $("#id_chips_mental_mapa").html("");
        lienzo.css({width: "auto", height: "auto"}).html('<div class="vacio_mapa">El cliente ' + codigo_cliente + ' no existe o fue eliminado.</div>');
        document.title = "Mapa de clientes";
        return;
        }
    $("#id_cliente_mental_mapa").val(String(cliente.CODIGO)).trigger("change.select2");
    document.title = "Mapa mental - " + cliente.NOMBRE;

    var marcaciones = global_marcaciones_cliente_mapa[cliente.CODIGO];
    var total = marcaciones.length;
    var trucks = {};
    var numero_trucks = 0;
    var sin_truck = 0;
    var inactivas = 0;
    for(var i=1; i<=total; i++)
        {
        var marcacion = marcaciones[i-1];
        if(marcacion.CODIGOTRUCK > 0 && !trucks[marcacion.CODIGOTRUCK])
            {
            trucks[marcacion.CODIGOTRUCK] = 1;
            numero_trucks++;
            }
        if(es_inactivo_mapa(marcacion))
            inactivas++;
        else if(marcacion.CODIGOTRUCK == 0)
            sin_truck++;
        }

    // Chips: totales y "Todo en orden" o los problemas del cliente.
    var chips = '<span class="chip_mapa"><b>' + total + '</b> ' + (total == 1 ? "marcación" : "marcaciones")
        + ' · <b>' + numero_trucks + '</b> ' + (numero_trucks == 1 ? "truck" : "trucks") + '</span>';
    var problemas = "";
    if(sin_truck > 0)
        problemas += '<span class="chip_mapa chip_rojo">' + plural_mapa(sin_truck, "marcación", "marcaciones") + ' sin truck</span>';
    if(total == 0)
        problemas += '<span class="chip_mapa chip_naranja">Sin marcaciones</span>';
    if(es_inactivo_mapa(cliente))
        problemas += '<span class="chip_mapa chip_gris">Cliente inactivo</span>';
    if(inactivas > 0)
        problemas += '<span class="chip_mapa chip_gris">' + plural_mapa(inactivas, "marcación inactiva", "marcaciones inactivas") + '</span>';
    if(problemas == "")
        problemas = '<span class="chip_mapa chip_verde">Todo en orden</span>';
    $("#id_chips_mental_mapa").html(chips + problemas);

    // Ramas repartidas: la primera mitad a la izquierda y el resto a la derecha.
    var filas = Math.ceil(total / 2);
    var paso = (filas > 1) ? Math.max(48, Math.min(140, Math.round(400 / (filas - 1)))) : 0;
    var centro = Math.max(310, 110 + Math.round((filas - 1) * paso / 2));
    var alto = Math.max(620, centro + Math.round((filas - 1) * paso / 2) + 80);
    var html_lineas = "";
    var html_nodos = "";

    var nombre_cliente = escapar_html_dsft(cliente.NOMBRE);
    var pais = (cliente.PAIS != "") ? cliente.PAIS : "Sin país";
    html_nodos += '<div class="tarjeta_mapa nodo_centro_mapa' + (es_inactivo_mapa(cliente) ? " estado_inactivo_mapa" : "") + '" data-tipo="CC" data-codigo="' + cliente.CODIGO + '"'
        + ' title="' + nombre_cliente + ' · Clic: abrir el cliente" style="left: 434px; top: ' + (centro - 40) + 'px;">'
        + icono_cliente_mapa("#ffffff", 22)
        + '<span class="texto_tarjeta_mapa"><b class="linea_texto_mapa" style="font-size: 15px;">' + nombre_cliente + '</b>'
        + '<span class="linea_texto_mapa">' + escapar_html_dsft(pais) + ' · Cliente ' + cliente.CODIGO + (es_inactivo_mapa(cliente) ? " · INACTIVO" : "") + '</span></span></div>';

    if(total == 0)
        html_nodos += '<div class="aviso_mental_mapa" style="top: ' + (centro + 56) + 'px;">Este cliente no tiene marcaciones.</div>';
    else
        {
        html_nodos += '<div class="rotulo_columna_mental_mapa" style="left: 20px; color: #155a60;">TRUCK</div>'
            + '<div class="rotulo_columna_mental_mapa" style="left: 194px; color: #9a1616;">MARCACIÓN</div>';
        if(total > 1)
            html_nodos += '<div class="rotulo_columna_mental_mapa" style="left: 744px; color: #9a1616;">MARCACIÓN</div>'
                + '<div class="rotulo_columna_mental_mapa" style="left: 928px; color: #155a60;">TRUCK</div>';
        }

    for(var i=1; i<=total; i++)
        {
        var marcacion = marcaciones[i-1];
        var izquierda = (i <= filas);
        var indice = izquierda ? i : i - filas;
        var filas_lado = izquierda ? filas : total - filas;
        var y = Math.round(centro - (filas_lado - 1) * paso / 2 + (indice - 1) * paso);
        var inactiva = es_inactivo_mapa(marcacion);
        var x_marcacion = izquierda ? 194 : 744;
        var x_truck = izquierda ? 20 : 928;

        // Rama del cliente a la marcacion.
        var d_rama = izquierda ? curva_mapa(434, centro, 344, y) : curva_mapa(654, centro, 744, y);
        html_lineas += '<path d="' + d_rama + '" stroke="' + (inactiva ? "#c4c4c4" : "#9a1616") + '" stroke-width="' + (inactiva ? "1.6" : "2.4") + '"' + (inactiva ? ' stroke-dasharray="5 5"' : '') + '></path>';

        // Marcacion.
        var nombre_marcacion = escapar_html_dsft(marcacion.NOMBRE);
        var clase_marcacion = inactiva ? " estado_inactivo_mapa" : "";
        var detalle = inactiva ? '· ' + marcacion.CODIGO + ' · INACTIVA' : '<span style="color: #666666;">· ' + marcacion.CODIGO + '</span>';
        html_nodos += '<div class="tarjeta_mapa rama_marcacion_mapa' + clase_marcacion + '" data-tipo="M" data-codigo="' + marcacion.CODIGO + '"'
            + ' title="' + escapar_html_dsft("Marcación " + marcacion.CODIGO + ": " + marcacion.NOMBRE + (inactiva ? " · Inactiva" : "") + " · Clic: abrir la marcación") + '"'
            + ' style="left: ' + x_marcacion + 'px; top: ' + (y - 17) + 'px;">'
            + icono_marcacion_mapa(inactiva ? "#8a8a8a" : "#9a1616")
            + '<span class="texto_tarjeta_mapa"><b>' + nombre_marcacion + '</b> ' + detalle + '</span></div>';

        // Punta de la rama: su truck o "SIN TRUCK".
        var d_punta = izquierda ? "M194 " + y + " L160 " + y : "M894 " + y + " L928 " + y;
        var truck = marcacion.CODIGOTRUCK > 0 ? global_truck_mapa[marcacion.CODIGOTRUCK] : null;
        if(!truck)
            {
            html_lineas += '<path d="' + d_punta + '" stroke="' + (inactiva ? "#b5b5b5" : "#c62828") + '" stroke-width="2" stroke-dasharray="4 4"></path>';
            html_nodos += '<div class="tarjeta_mapa punta_truck_mapa ' + (inactiva ? "estado_inactivo_mapa" : "estado_sin_truck_mapa") + '" data-tipo="M" data-codigo="' + marcacion.CODIGO + '"'
                + ' title="Sin truck · Clic: abrir la marcación para asignarlo" style="left: ' + x_truck + 'px; top: ' + (y - 15) + 'px;">'
                + icono_truck_mapa(inactiva ? "#8a8a8a" : "#c62828", 15)
                + '<span class="texto_tarjeta_mapa">SIN TRUCK</span></div>';
            }
        else
            {
            var truck_gris = inactiva || es_inactivo_mapa(truck);
            var nombre_truck = escapar_html_dsft(truck.NOMBRE);
            html_lineas += '<path d="' + d_punta + '" stroke="' + (truck_gris ? "#b5b5b5" : "#155a60") + '" stroke-width="1.8"' + (truck_gris ? ' stroke-dasharray="4 4"' : '') + '></path>';
            html_nodos += '<div class="tarjeta_mapa punta_truck_mapa' + (es_inactivo_mapa(truck) ? " estado_inactivo_mapa" : "") + '" data-tipo="T" data-codigo="' + truck.CODIGO + '"'
                + ' title="' + nombre_truck + (es_inactivo_mapa(truck) ? " · Inactivo" : "") + ' · Clic: abrir el truck" style="left: ' + x_truck + 'px; top: ' + (y - 15) + 'px;">'
                + icono_truck_mapa(es_inactivo_mapa(truck) ? "#8a8a8a" : "#155a60", 15)
                + '<span class="texto_tarjeta_mapa">' + nombre_truck + '</span></div>';
            }
        }

    var html = '<svg aria-hidden="true" width="' + MAPA_ANCHO + '" height="' + alto + '" viewBox="0 0 ' + MAPA_ANCHO + ' ' + alto + '">' + html_lineas + '</svg>' + html_nodos;
    lienzo.css({width: MAPA_ANCHO + "px", height: alto + "px"}).html(html);
    }

// ===== Vistas y URL (?cliente=N) =====
function mostrar_segun_url_mapa()
    {
    if(!global_datos_mapa)
        return;
    var codigo = parseInt(new URLSearchParams(window.location.search).get("cliente")) || 0;
    if(codigo > 0)
        {
        $("#id_vista_completo_mapa").css("display", "none");
        $("#id_vista_mental_mapa").css("display", "flex");
        pintar_mapa_mental(codigo);
        window.scrollTo(0, 0);
        }
    else
        {
        quitar_resalte_mapa();
        $("#id_vista_mental_mapa").css("display", "none");
        $("#id_vista_completo_mapa").css("display", "flex");
        document.title = "Mapa de clientes";
        window.scrollTo(0, global_scroll_mapa);
        }
    }

function ir_a_mental_mapa(codigo_cliente)
    {
    if($("#id_vista_completo_mapa").css("display") != "none")
        global_scroll_mapa = window.scrollY;
    history.pushState({cliente: codigo_cliente}, "", window.location.pathname + "?cliente=" + codigo_cliente);
    mostrar_segun_url_mapa();
    }

function volver_completo_mapa()
    {
    history.pushState({cliente: 0}, "", window.location.pathname);
    mostrar_segun_url_mapa();
    }

$(document).ready(function()
    {
    $("#id_espera").hide();
    $("#dialog").dialog(
        {
        modal: true,
        width: 500,
        buttons: [{text: "Aceptar", class: 'cancelButton', click: function() {$(this).dialog("close");}}],
        autoOpen: false,
        dialogClass: 'myTitleClass'
        });
    if("scrollRestoration" in history)
        history.scrollRestoration = "manual";

    $("#id_filtro_cliente_mapa, #id_filtro_truck_mapa").select2(
        {
        width: '190px',
        minimumResultsForSearch: 3
        });
    $("#id_cliente_mental_mapa").select2(
        {
        width: '260px',
        minimumResultsForSearch: 3,
        placeholder: "-- SELECCIONE CLIENTE --"
        });
    // #107 (5): la lista desplegable mas ancha que el control (toma el ancho del
    // nombre mas largo) y con letra de 12 px, igual que en las demas consolas.
    lista_ancha_dsft("#id_filtro_cliente_mapa, #id_filtro_truck_mapa, #id_cliente_mental_mapa");

    // Filtros del mapa completo.
    $("#id_buscar_mapa").on("input", function()
        {
        clearTimeout(global_espera_buscar_mapa);
        global_espera_buscar_mapa = setTimeout(function() { pintar_mapa_completo(false); }, 120);
        });
    $("#id_filtro_cliente_mapa, #id_filtro_truck_mapa").on("change", function()
        {
        pintar_mapa_completo(false);
        });
    $("#id_ver_inactivos_mapa").on("change", function()
        {
        pintar_mapa_completo(true);
        });
    $("#id_chips_mapa").on("click", ".chip_problema_mapa", function()
        {
        var clave = $(this).attr("data-problema");
        global_problema_mapa = (global_problema_mapa == clave) ? "" : clave;
        pintar_mapa_completo(false);
        });

    // Tarjetas del mapa completo: mouse encima y clic.
    $("#id_diagrama_completo_mapa").on("mouseenter", ".tarjeta_mapa", function()
        {
        resaltar_mapa($(this).attr("data-tipo"), parseInt($(this).attr("data-codigo")));
        });
    $("#id_diagrama_completo_mapa").on("mouseleave", ".tarjeta_mapa", function()
        {
        quitar_resalte_mapa();
        });
    $("#id_diagrama_completo_mapa").on("click", ".tarjeta_mapa", function()
        {
        var tipo = $(this).attr("data-tipo");
        var codigo = parseInt($(this).attr("data-codigo"));
        if(tipo == "C")
            ir_a_mental_mapa(codigo);
        if(tipo == "M")
            abrir_consola_mapa("consola_marcaciones.php", codigo);
        if(tipo == "T")
            abrir_consola_mapa("consola_trucks.php", codigo);
        });

    // Mapa mental.
    $("#id_diagrama_mental_mapa").on("click", ".tarjeta_mapa", function()
        {
        var tipo = $(this).attr("data-tipo");
        var codigo = parseInt($(this).attr("data-codigo"));
        if(tipo == "CC")
            abrir_consola_mapa("consola_clientes_dsft.php", codigo);
        if(tipo == "M")
            abrir_consola_mapa("consola_marcaciones.php", codigo);
        if(tipo == "T")
            abrir_consola_mapa("consola_trucks.php", codigo);
        });
    $("#id_cliente_mental_mapa").on("change", function()
        {
        var codigo = parseInt($(this).val()) || 0;
        if(codigo > 0)
            ir_a_mental_mapa(codigo);
        });
    $("#id_volver_mapa").on("click", function(evento)
        {
        evento.preventDefault();
        volver_completo_mapa();
        });

    // Atras y adelante entre las dos vistas.
    window.addEventListener("popstate", function()
        {
        mostrar_segun_url_mapa();
        });

    cargar_datos_mapa();
    });
</script>
</head>
<body class="metro">
    <header class="bg-dark" data-load="barra_navegacion.php"></header>

    <div class="contenedor_mapa">

        <!-- ===== MAPA COMPLETO ===== -->
        <div id="id_vista_completo_mapa" class="vista_mapa">
            <section class="panel_mapa" style="padding: 10px 16px 14px;">
                <h1 class="titulo_mapa"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#88010e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="5" cy="12" r="3"></circle><circle cx="19" cy="5" r="3"></circle><circle cx="19" cy="19" r="3"></circle><path d="M8 12h4m0 0 4-5m-4 5 4 5"></path></svg>MAPA DE CLIENTES, MARCACIONES Y TRUCKS</h1>
                <div class="barra_filtros_mapa">
                    <label>BUSCAR:<input type="text" id="id_buscar_mapa" placeholder="Cliente, marcación o truck" autocomplete="off" /></label>
                    <!-- #104 (A10): rotulo en un span, no en un label. Dentro de un label, el clic
                         sobre el Select2 volvia como clic al <select> nativo oculto y el navegador
                         abria un instante su lista nativa. -->
                    <span class="rotulo_filtro_mapa">CLIENTE:<select id="id_filtro_cliente_mapa" aria-label="Cliente"><option value="0">Todos</option></select></span>
                    <span class="rotulo_filtro_mapa">TRUCK:<select id="id_filtro_truck_mapa" aria-label="Truck"><option value="0">Todos</option></select></span>
                    <label><input type="checkbox" id="id_ver_inactivos_mapa" checked style="accent-color: #9a1616; width: 15px; height: 15px;" />Ver inactivos</label>
                    <div id="id_chips_mapa" class="chips_mapa"></div>
                </div>
            </section>

            <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-start;">
                <section class="panel_mapa" style="flex: 999 1 760px; min-width: 0;">
                    <div style="overflow-x: auto; padding: 16px 0 6px;">
                        <div id="id_diagrama_completo_mapa" class="lienzo_mapa"><div class="vacio_mapa">Cargando...</div></div>
                    </div>
                    <p class="leyenda_mapa"><span><b style="color: #9a1616;">Clic</b> en un cliente: su mapa mental · en una marcación o un truck: su consola</span><span><b style="color: #9a1616;">Mouse encima</b>: resalta sus conexiones</span><span><b style="color: #c62828;">Rojo</b>: falta truck o cliente</span><span><b style="color: #8a4b00;">Naranja</b>: cliente sin marcaciones</span><span><b>Gris punteado</b>: inactivo</span></p>
                </section>

                <aside style="flex: 1 1 260px; display: flex; flex-direction: column; gap: 12px; min-width: 0;">
                    <section class="panel_mapa" style="padding: 10px 14px 12px;">
                        <h2 class="titulo_panel_mapa">PARA REVISAR</h2>
                        <ul id="id_para_revisar_mapa" class="lista_revisar_mapa"></ul>
                    </section>
                    <section class="panel_mapa" style="padding: 10px 14px 12px;">
                        <h2 class="titulo_panel_mapa">MARCACIONES POR TRUCK</h2>
                        <div id="id_barras_trucks_mapa" class="barras_trucks_mapa"></div>
                    </section>
                </aside>
            </div>
        </div>

        <!-- ===== MAPA MENTAL DE UN CLIENTE ===== -->
        <div id="id_vista_mental_mapa" class="vista_mapa" style="display: none;">
            <section class="panel_mapa" style="padding: 10px 16px 14px;">
                <h1 class="titulo_mapa"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#88010e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><circle cx="4" cy="5" r="2"></circle><circle cx="20" cy="5" r="2"></circle><circle cx="4" cy="19" r="2"></circle><circle cx="20" cy="19" r="2"></circle><path d="M6 6.5 9.6 10M18 6.5 14.4 10M6 17.5 9.6 14M18 17.5 14.4 14"></path></svg>MAPA MENTAL DEL CLIENTE</h1>
                <div class="barra_filtros_mapa">
                    <a href="consola_mapa_clientes.php" id="id_volver_mapa" style="font-weight: 600; text-decoration: none;">&larr; Volver al mapa completo</a>
                    <span class="rotulo_filtro_mapa">CLIENTE:<select id="id_cliente_mental_mapa" aria-label="Cliente"></select></span>
                    <div id="id_chips_mental_mapa" class="chips_mapa"></div>
                </div>
            </section>
            <section class="panel_mapa">
                <div style="overflow-x: auto; padding: 24px 0 8px;">
                    <div id="id_diagrama_mental_mapa" class="lienzo_mapa"></div>
                </div>
                <p class="leyenda_mapa"><span><b style="color: #9a1616;">Clic</b> en el cliente: consola de clientes · en una marcación o un truck: su consola</span><span>Se llega aquí con clic en un cliente del mapa completo</span></p>
            </section>
        </div>
    </div>

    <div id="dialog" title="Alerta"></div>
    <div id="id_espera"><strong><i class="icon-clock fg-white"></i></strong></div>
</body>
</html>
