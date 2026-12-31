<?php
include("variables_globales.php"); 
include("funciones.php");
include("valida_sesion.php");   
// #093: ENTRADA A LA HOJA. Sin el permiso de esta hoja (61) vuelve a
// home.php, como las hojas de siempre. Antes solo se ocultaba en el menu.
// Para volver atras: restaurar este archivo desde respaldos_093.
verifica_permisos_url("consola_clientes_dsft.php", $_SESSION['s_codigo']);
// CHEQUEO PERMISOS    
$permiso[] = NULL;   
consulta_permisos($_SESSION['s_codigo'], $permiso);
$usuario_web = $_SESSION['s_codigo'];
 
$fecha_hoy      = date("Y-m-d");
$fecha_hora_hoy = date("Y-m-d H:i:s");

// Conectar a la BD para cargar el listado de paises inline en el SELECT del formulario.
$link = mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
mysqli_query($link, "SET CHARACTER SET utf8");

$sql_paises = "SELECT codigo_pais AS CODIGOPAIS, nombre_pais AS NOMBREPAIS FROM pais ORDER BY nombre_pais";
$resultado_paises = mysqli_query($link, $sql_paises);
$numero_paises    = $resultado_paises ? mysqli_num_rows($resultado_paises) : 0;
$arreglo_paises   = array();
for($i=0; $i<$numero_paises; $i++)
    {
    $fila = mysqli_fetch_array($resultado_paises);
    $arreglo_paises[$i]['CODIGOPAIS'] = $fila['CODIGOPAIS'];
    $arreglo_paises[$i]['NOMBREPAIS'] = $fila['NOMBREPAIS'];
    }

// Trucks del dialogo CAMBIAR TRUCK (#077): el mismo listado que
// consola_marcaciones.php (ESTADO >= 0, por nombre).
$sql_trucks = "SELECT CODIGO AS CODIGO,
    NOMBRETRUCK AS NOMBRETRUCK
    FROM truck
    WHERE ESTADO >= 0
    ORDER BY NOMBRETRUCK";
$resultado_trucks = mysqli_query($link, $sql_trucks);
$numero_trucks    = $resultado_trucks ? mysqli_num_rows($resultado_trucks) : 0;
$arreglo_trucks   = array();
for($i=1; $i<=$numero_trucks; $i++)
    {
    $fila = mysqli_fetch_array($resultado_trucks);
    $arreglo_trucks[$i]['CODIGO']      = $fila['CODIGO'];
    $arreglo_trucks[$i]['NOMBRETRUCK'] = $fila['NOMBRETRUCK'];
    }
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1.0">
<title><?php echo $titulo_hoja;?> - Clientes</title>
<?php include("css_v4.php"); ?>
<script language="javascript" src="controles_especiales.js"></script>
<script type="text/javascript" src="js/jquery.mask.min.js"></script>
<!-- Select2 -->
<link href="css/select2.min.css" rel="stylesheet" />
<script src="js/select2.min.js"></script>
<script src="js_comun_dsft.js?v=20261229"></script>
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

/* ===== Grid de clientes ===== */
.grid_clientes {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    table-layout: fixed;
    }
.grid_clientes thead {
    background-color: rgb(154, 22, 22);
    color: white;
    position: sticky;
    top: 0;
    z-index: 5;
    }
.grid_clientes thead th {
    font-size: 11px;
    padding: 8px 5px;
    text-align: center;
    border-right: 1px solid white;
    user-select: none;
    background-color: rgb(154, 22, 22);
    color: white;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    }
.grid_clientes tbody td {
    font-size: 11px;
    padding: 5px 5px;
    border: none !important;
    border-bottom: 1px solid #e8e8e8 !important;
    background-color: #ffffff;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    }
.grid_clientes tbody .grupo_cliente:nth-child(even) td {
    background-color: #f9f9f9;
    }
.grid_clientes tbody .td_centro {
    text-align: center;
    }
.grid_clientes tbody .td_opc {
    text-align: center;
    white-space: nowrap;
    }
.grid_clientes tbody .td_opc a {
    margin: 0 3px;
    text-decoration: none;
    font-size: 14px;
    }
.grid_clientes tbody .grupo_cliente {
    cursor: pointer;
    transition: background-color 0.15s ease;
    }
.grid_clientes tbody .grupo_cliente:hover td {
    background-color: rgba(255, 240, 240, 0.95) !important;
    }
.grid_clientes tbody .grupo_cliente_seleccionado td {
    background-color: #ffe8e8 !important;
    color: #88010e !important;
    }
.grid_clientes tbody .grupo_cliente_seleccionado td:first-child {
    box-shadow: inset 4px 0 0 #88010e !important;
    }

.input_pequeno {
    width: 100%;
    font-size: 13px;
    padding: 5px 6px;
    border: 1px solid #c0c0c0;
    border-radius: 2px;
    height: 30px;
    box-sizing: border-box;
    }
.input_pequeno:focus {
    outline: none;
    border-color: #88010e;
    box-shadow: 0 0 3px rgba(136, 1, 14, 0.3);
    }
.input_readonly {
    width: 100%;
    font-size: 12px;
    padding: 5px 6px;
    border: 1px solid #e0e0e0;
    border-radius: 2px;
    height: 28px;
    box-sizing: border-box;
    background-color: #f4f4f4;
    color: #555;
    text-transform: none;
    }
.fg-brown { color: #8a5048; }
.fg-darkRed { color: #88010e; }
.fg-teal { color: #155a60; }

/* ===== Tablita read-only de MARCACIONES DEL CLIENTE ===== */
.grid_marcaciones_cliente {
    width: 100%;
    border-collapse: collapse;
    font-size: 11px;
    table-layout: fixed;
    }
.grid_marcaciones_cliente thead {
    background-color: rgb(154, 22, 22);
    color: white;
    }
.grid_marcaciones_cliente thead th {
    font-size: 10px;
    padding: 5px 4px;
    text-align: center;
    border-right: 1px solid white;
    background-color: rgb(154, 22, 22);
    color: white;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    }
.grid_marcaciones_cliente tbody td {
    font-size: 11px;
    padding: 4px 4px;
    border-bottom: 1px solid #e8e8e8;
    background-color: #ffffff;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    }
.grid_marcaciones_cliente tbody tr:nth-child(even) td {
    background-color: #f9f9f9;
    }
.grid_marcaciones_cliente tbody .td_centro {
    text-align: center;
    }
.grid_marcaciones_cliente tbody .td_vacio {
    text-align: center;
    color: #888;
    padding: 12px !important;
    background-color: #ffffff !important;
    }
.grid_marcaciones_cliente tbody .grupo_marc_link {
    cursor: pointer;
    transition: background-color 0.15s ease;
    }
.grid_marcaciones_cliente tbody .grupo_marc_link:hover td {
    background-color: rgba(255, 240, 240, 0.95) !important;
    }
/* TRUCK es otra accion (cambiar el truck, #077): lapiz chico al pasar el mouse. */
.grid_marcaciones_cliente tbody .td_truck_marcacion {
    cursor: pointer;
    }
.grid_marcaciones_cliente tbody .icono_cambiar_truck {
    float: right;
    font-size: 10px;
    color: #8a5048;
    margin-left: 4px;
    visibility: hidden;
    }
.grid_marcaciones_cliente tbody .td_truck_marcacion:hover .icono_cambiar_truck {
    visibility: visible;
    }

/* Dialogo CAMBIAR TRUCK: que el listado de Select2 no se corte (regla del
   sistema para Select2 dentro de un dialogo), solo en este dialogo. */
.dialogo_cambiar_truck,
.dialogo_cambiar_truck .ui-dialog-content {
    overflow: visible !important;
    }
/* El listado se abre solo al mostrarse el dialogo: el cuerpo tiene alto para
   que quepa entero (buscador + 150px de opciones) sin tapar GRABAR y CANCELAR.
   Con muchos trucks, las opciones hacen scroll. */
#id_dialog_truck {
    min-height: 250px !important;
    }
.dialogo_cambiar_truck .select2-results > .select2-results__options {
    max-height: 150px;
    }

/* ===== Select2 ===== */
.select2-selection__rendered {
    font-size: 13px !important;
    line-height: 30px !important;
    }
.select2-container .select2-selection--single {
    height: 32px !important;
    border: 1px solid #c0c0c0 !important;
    border-radius: 2px !important;
    }
.select2-container--default .select2-selection--single .select2-selection__arrow {
    height: 30px !important;
    }
.select2-results__option {
    font-size: 13px;
    padding: 5px 12px !important;
    }
.select2-container--open .select2-selection--single {
    border-color: #88010e !important;
    }
</style>
<script language="javascript">
var global_codigo_seleccionado = 0;
var global_ordenamiento = "NOMBRECLIENTE";
var global_direccion = "ASC";
var global_codigo_usuario = <?php echo (int)$_SESSION['s_codigo']; ?>;

function messageBox(texto)
    {
    $("#id_espera").hide();
    $("#dialog").html(texto);
    $("#dialog").dialog("open");
    }

// ===== Filtro local por texto =====
function filtrar_listado_local()
    {
    var texto = $("#id_busqueda_listado").val().toUpperCase();
    $("#id_listado_clientes table tbody .grupo_cliente").each(function()
        {
        var fila = $(this).text().toUpperCase();
        if(fila.indexOf(texto) > -1)
            $(this).show();
        else
            $(this).hide();
        });
    }

// ===== Marca visualmente el cliente seleccionado =====
function marca_cliente_seleccionado()
    {
    $("#id_listado_clientes .grupo_cliente").removeClass("grupo_cliente_seleccionado");
    if(global_codigo_seleccionado > 0)
        $("#id_grupo_cliente_"+global_codigo_seleccionado).addClass("grupo_cliente_seleccionado");
    }

// ===== Carga la tablita read-only de marcaciones del cliente seleccionado =====
function carga_marcaciones_cliente(codigo)
    {
    var url = "funciones_ajax.php?funcion=lista_marcaciones_por_cliente_dsft&parametro1=" + codigo;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_tbody_marcaciones_cliente").html(data);
        });
    }

// ===== Tablita de marcaciones: abrir la marcacion o cambiar su truck (#077) =====
// Los datos de cada fila van en data-* (codigo, truck, nombre) y los clics se
// manejan aca, delegados en el tbody (las filas se recargan por AJAX).
var global_truck_marcacion = 0;
var global_truck_actual = 0;

// COD, MARCACION o EST: la marcacion en consola_marcaciones.php, pestana nueva.
function abrir_marcacion_cliente(fila)
    {
    var codigo = parseInt($(fila).attr("data-codigo")) || 0;
    if(codigo <= 0)
        return;
    window.open("consola_marcaciones.php?codigo=" + codigo, "_blank");
    }

// TRUCK: dialogo CAMBIAR TRUCK con el truck actual preseleccionado. El nombre
// de la marcacion se pone con .text(): comillas o tildes se ven tal cual.
function abrir_cambiar_truck(fila)
    {
    global_truck_marcacion = parseInt($(fila).attr("data-codigo")) || 0;
    global_truck_actual = parseInt($(fila).attr("data-truck")) || 0;
    if(global_truck_marcacion <= 0)
        return;
    $("#id_truck_nombre_marcacion").text($(fila).attr("data-nombre") || "");
    $("#id_truck_aviso").text("");
    var valor = "";
    if(global_truck_actual > 0 && $("#id_select_truck option[value='" + global_truck_actual + "']").length > 0)
        valor = String(global_truck_actual);
    $("#id_select_truck").val(valor).trigger("change");
    $("#id_dialog_truck").dialog("open");
    }

// GRABAR: el mismo truck solo cierra. Al grabar, recarga la tablita.
function grabar_truck_marcacion()
    {
    var codigo_truck = parseInt($("#id_select_truck").val()) || 0;
    if(codigo_truck <= 0)
        {
        $("#id_truck_aviso").text("Por favor seleccione un truck");
        return;
        }
    if(codigo_truck == global_truck_actual)
        {
        $("#id_dialog_truck").dialog("close");
        return;
        }
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=cambia_truck_marcacion_dsft"
        + "&parametro1=" + global_truck_marcacion
        + "&parametro2=" + codigo_truck;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        $("#id_dialog_truck").dialog("close");
        carga_marcaciones_cliente(global_codigo_seleccionado);
        if($.trim(data) == "OK")
            aviso_breve("Truck actualizado", $("#id_marcaciones_cliente_panel")[0]);
        else
            messageBox(escapar_html_dsft(data));
        });
    }

// ===== Trae el cliente y llena el formulario =====
function devuelve_cliente(codigo)
    {
    global_codigo_seleccionado = codigo;
    marca_cliente_seleccionado();
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=devuelve_cliente_dsft&parametro1=" + codigo;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        var datos = JSON.parse(data);
        if(datos.ERROR)
            {
            messageBox(datos.ERROR);
            return;
            }
        $("#id_codigo_cliente").val(datos.CODIGO || "");
        $("#id_nombre_cliente").val(datos.NOMBRECLIENTE || "");
        $("#id_correo_facturas").val(datos.CORREOFACTURAS || "");
        $("#id_correo_estados").val(datos.CORREOESTADOSCUENTA || "");
        $("#id_telefono").val(datos.TELEFONO || "");
        $("#id_direccion").val(datos.DIRECCION || "");
        $("#id_ciudad").val(datos.CIUDAD || "");
        var pais_val = (datos.CODIGOPAIS && parseInt(datos.CODIGOPAIS) > 0) ? datos.CODIGOPAIS.toString() : "0";
        $("#id_codigopais").val(pais_val).trigger('change');
        $("#id_observaciones").val(datos.OBSERVACIONES || "");
        $("#id_datos_bancarios").val(datos.DATOSBANCARIOS || "");
        // Casilla ACTIVO: marcada si ESTADO != 0.
        $("#id_estado_activo").prop('checked', parseInt(datos.ESTADO) != 0);
        // Segundo AJAX: carga las marcaciones de este cliente en la tablita.
        carga_marcaciones_cliente(codigo);
        $("#id_nombre_cliente").focus();
        });
    }

// ===== Trazabilidad =====
function muestra_trazabilidad_cliente(codigo)
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=trazabilidad_cliente_dsft&parametro1=" + codigo;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        messageBox(data);
        });
    }

// ===== Eliminacion logica (ESTADO = -1) =====
function elimina_cliente_dsft(codigo)
    {
    var r = confirm("Esta seguro de eliminar este cliente?");
    if(r == true)
        {
        $("#id_espera").show();
        var url = "funciones_ajax.php?funcion=elimina_cliente_dsft&parametro1=" + codigo + "&parametro2=" + global_codigo_usuario;
        var obj_ajax = $.get(url, function(data, status){;});
        obj_ajax.success(function(data, status)
            {
            $("#id_espera").hide();
            if(data.substring(0, 2) == "OK")
                {
                if(codigo == global_codigo_seleccionado)
                    boton_nuevo();
                actualiza_listado();
                }
            else
                {
                messageBox("Error al eliminar: " + data);
                }
            });
        }
    }

// ===== Validacion de formulario =====
// NOMBRE, MAIL FACTURACION y PAIS son obligatorios. Valida en ese orden,
// retorna el primer error encontrado.
function valida_formulario()
    {
    if($("#id_nombre_cliente").val().trim() == "")
        return "Por favor ingrese el NOMBRE del cliente";
    if($("#id_correo_facturas").val().trim() == "")
        return "Por favor ingrese el MAIL DE FACTURACION";
    var pais_sel = parseInt($("#id_codigopais").val());
    if(isNaN(pais_sel) || pais_sel <= 0)
        return "Por favor seleccione el PAIS";
    return "OK";
    }

// ===== Grabar (INSERT si codigo == 0, UPDATE si > 0) =====
function grabar_cliente()
    {
    var mensaje = valida_formulario();
    if(mensaje != "OK")
        {
        messageBox(mensaje);
        return;
        }
    $("#id_espera").show();
    // Casilla ACTIVO: marcada = 1, sin marcar = 0.
    var estado_val = $("#id_estado_activo").prop('checked') ? "1" : "0";
    var url = "funciones_ajax.php?funcion=graba_cliente_dsft"
        + "&parametro1=" + global_codigo_seleccionado
        + "&parametro2=" + encodeURIComponent($("#id_nombre_cliente").val())
        + "&parametro3="
        + "&parametro4=" + encodeURIComponent($("#id_correo_facturas").val())
        + "&parametro5=" + encodeURIComponent($("#id_correo_estados").val())
        + "&parametro6=" + encodeURIComponent($("#id_telefono").val())
        + "&parametro7=" + encodeURIComponent($("#id_direccion").val())
        + "&parametro8=" + encodeURIComponent($("#id_ciudad").val())
        + "&parametro9=" + encodeURIComponent($("#id_observaciones").val())
        + "&parametro10=" + estado_val
        + "&parametro11=" + global_codigo_usuario
        + "&parametro12=" + $("#id_codigopais").val()
        + "&parametro13=" + encodeURIComponent($("#id_datos_bancarios").val());
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        if(data.substring(0, 2) == "OK")
            {
            messageBox("Cliente grabado correctamente");
            boton_nuevo();
            actualiza_listado();
            }
        else
            {
            messageBox("Error al grabar: " + data);
            }
        });
    }

// ===== Ordenar por columna =====
function ordenar_por(campo)
    {
    if(global_ordenamiento == campo)
        {
        if(global_direccion == "ASC")
            global_direccion = "DESC";
        else
            global_direccion = "ASC";
        }
    else
        {
        global_ordenamiento = campo;
        global_direccion = "ASC";
        }
    actualiza_listado();
    }

// ===== Trae el listado y lo pega en el div =====
function actualiza_listado()
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=lista_clientes_dsft&parametro1=" + global_ordenamiento + "&parametro2=" + global_direccion;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        $("#id_listado_clientes").html(data);
        // El cliente pudo cargarse antes que el listado (?codigo=N).
        marca_cliente_seleccionado();
        });
    }

// ===== Limpia el formulario =====
function boton_nuevo()
    {
    global_codigo_seleccionado = 0;
    $("#id_codigo_cliente").val("");
    $("#id_nombre_cliente").val("");
    $("#id_correo_facturas").val("");
    $("#id_correo_estados").val("");
    $("#id_telefono").val("");
    $("#id_direccion").val("");
    $("#id_ciudad").val("");
    $("#id_codigopais").val("0").trigger('change');
    $("#id_observaciones").val("");
    $("#id_datos_bancarios").val("");
    $("#id_estado_activo").prop('checked', true);
    $("#id_tbody_marcaciones_cliente").html('<tr><td colspan="4" class="td_vacio">Seleccione un cliente para ver sus marcaciones</td></tr>');
    $("#id_listado_clientes .grupo_cliente").removeClass("grupo_cliente_seleccionado");
    $("#id_nombre_cliente").focus();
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

    // Select2 en el select de pais (con buscador)
    $('#id_codigopais').select2(
        {
        width: '100%',
        minimumResultsForSearch: 3,
        placeholder: "-- SELECCIONE --"
        });

    // Tablita de marcaciones (#077): COD, MARCACION y EST abren la marcacion;
    // TRUCK cambia el truck.
    $("#id_tbody_marcaciones_cliente").on("click", ".td_abrir_marcacion", function()
        {
        abrir_marcacion_cliente($(this).closest("tr"));
        });
    $("#id_tbody_marcaciones_cliente").on("click", ".td_truck_marcacion", function()
        {
        abrir_cambiar_truck($(this).closest("tr"));
        });

    // Dialogo CAMBIAR TRUCK: el listado de trucks se abre solo al mostrarse.
    $("#id_dialog_truck").dialog(
        {
        modal: true,
        width: 380,
        autoOpen: false,
        dialogClass: 'myTitleClass dialogo_cambiar_truck',
        buttons:
            [
            {text: "GRABAR", class: 'cancelButton', click: function() { grabar_truck_marcacion(); }},
            {text: "CANCELAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
            ],
        open: function()
            {
            setTimeout(function() { $("#id_select_truck").select2("open"); }, 0);
            },
        beforeClose: function()
            {
            $("#id_select_truck").select2("close");
            }
        });
    $("#id_select_truck").select2(
        {
        width: '100%',
        minimumResultsForSearch: 3,
        placeholder: "-- SELECCIONE TRUCK --",
        dropdownParent: $("#id_dialog_truck")
        });
    // #097: lista ancha en el pais y en el truck del dialogo (lista_ancha_dsft,
    // js_comun_dsft.js).
    lista_ancha_dsft("#id_codigopais, #id_select_truck");

    boton_nuevo();
    actualiza_listado();

    // Si la URL trae ?codigo=N, cargar ese cliente (#080): lo usa el mapa
    // de clientes para abrirlo en pestana nueva.
    var codigo_url = new URLSearchParams(window.location.search).get("codigo");
    if(codigo_url && parseInt(codigo_url) > 0)
        devuelve_cliente(parseInt(codigo_url));
    });
</script>
</head>
<body class="metro">
    <header class="bg-dark" data-load="barra_navegacion.php"></header>

    <!-- LAYOUT PRINCIPAL: listado a la izquierda + formulario a la derecha -->
    <div style="display: flex; flex-direction: row; align-items: flex-start; margin-top:10px; margin-left:0; gap: 8px;">

        <!-- ===== COLUMNA IZQUIERDA: LISTADO DE CLIENTES ===== -->
        <div id="id_panel_listado" class="aida" style="width: 760px; height: 850px; overflow: hidden; display: flex; flex-direction: column;">
            <div class="ribbed-crimson" style="height: 2px;"></div>
            <span><center><strong><i class="icon-users fg-darkRed"></i> LISTADO DE CLIENTES</strong></center></span>

            <!-- Buscador -->
            <div style="padding: 5px 8px; border-bottom: 1px solid #e0e0e0; background: #f9f9f9; overflow: hidden;">
                <div style="float: left;">
                    <button type="button" onclick="actualiza_listado();" style="background-color: #ffffff; color: #000000; border: 1px solid #c0c0c0; padding: 4px 12px; cursor: pointer; font-size: 12px; font-weight: bold; vertical-align: middle;">ACTUALIZAR</button>
                </div>
                <div style="float: right;">
                    <i class="icon-search" style="color: #88010e; vertical-align: middle;"></i>
                    <input type="text" id="id_busqueda_listado" class="input_pequeno" style="width: 200px; display: inline-block; vertical-align: middle;" placeholder="Buscar..." onkeyup="filtrar_listado_local();" />
                </div>
            </div>

            <!-- Listado -->
            <div id="id_listado_clientes" style="flex: 1; overflow-y: auto; padding: 0;">
                <!-- Se llena via AJAX -->
            </div>
        </div>

        <!-- ===== COLUMNA DERECHA: wrapper vertical (formulario + tablita marcaciones) ===== -->
        <div style="display: flex; flex-direction: column; gap: 8px; width: 440px;">

        <div id="id_formulario_cliente" class="aida" style="width: 100%; height: auto;">
            <div class="ribbed-crimson" style="height: 2px;"></div>
            <span><center><strong><i class="icon-user fg-darkRed"></i> DATOS DEL CLIENTE</strong></center></span>

            <div style="padding: 12px;">
                <table style="width: 100%; font-size: 13px;">
                    <colgroup>
                        <col style="width: 35%;">
                        <col style="width: 65%;">
                    </colgroup>
                    <!-- CODIGO (readonly) -->
                    <tr>
                        <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">CODIGO:</td>
                        <td style="padding-bottom: 8px; white-space: nowrap;">
                            <input type="text" id="id_codigo_cliente" class="input_readonly" readonly style="width: 70px; display: inline-block; vertical-align: middle;" />
                            <div class="input-control checkbox default-style" data-role="input-control" style="display: inline-block; vertical-align: middle; margin: 0 0 0 14px;">
                                <label><input type="checkbox" id="id_estado_activo" autocomplete="off" checked /><span class="check"></span>ACTIVO</label>
                            </div>
                        </td>
                    </tr>
                    <!-- NOMBRE -->
                    <tr>
                        <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">NOMBRE:</td>
                        <td style="padding-bottom: 8px;">
                            <input type="text" id="id_nombre_cliente" class="input_pequeno" maxlength="255" />
                        </td>
                    </tr>
                    <!-- CORREO FACTURAS -->
                    <tr>
                        <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">MAIL FACTURACION:</td>
                        <td style="padding-bottom: 8px;">
                            <input type="text" id="id_correo_facturas" class="input_pequeno" maxlength="255" style="text-transform: none;" />
                        </td>
                    </tr>
                    <!-- CORREO ESTADOS CUENTA -->
                    <tr>
                        <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">MAIL ESTADO CUENTA:</td>
                        <td style="padding-bottom: 8px;">
                            <input type="text" id="id_correo_estados" class="input_pequeno" maxlength="255" style="text-transform: none;" />
                        </td>
                    </tr>
                    <!-- TELEFONO -->
                    <tr>
                        <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">TELEFONO:</td>
                        <td style="padding-bottom: 8px;">
                            <input type="text" id="id_telefono" class="input_pequeno" maxlength="128" style="text-transform: none;" />
                        </td>
                    </tr>
                    <!-- DIRECCION -->
                    <tr>
                        <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; vertical-align: top; white-space: nowrap;">DIRECCION:</td>
                        <td style="padding-bottom: 8px;">
                            <textarea id="id_direccion" maxlength="255" rows="2"
                                style="width: 100%; text-transform: uppercase; font-size: 12px; padding: 5px 6px; border: 1px solid #c0c0c0; border-radius: 2px; box-sizing: border-box; resize: none; font-family: inherit;"></textarea>
                        </td>
                    </tr>
                    <!-- CIUDAD -->
                    <tr>
                        <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">CIUDAD:</td>
                        <td style="padding-bottom: 8px;">
                            <input type="text" id="id_ciudad" class="input_pequeno" maxlength="100" />
                        </td>
                    </tr>
                    <!-- PAIS -->
                    <tr>
                        <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">PAIS:</td>
                        <td style="padding-bottom: 8px;">
                            <select id="id_codigopais" style="width: 100%;">
                                <option value="0">-- SELECCIONE --</option>
                                <?php
                                for($i=0; $i<$numero_paises; $i++)
                                    {
                                    echo '<option value="'.(int)$arreglo_paises[$i]['CODIGOPAIS'].'">'.htmlspecialchars((string)$arreglo_paises[$i]['NOMBREPAIS'], ENT_QUOTES, 'UTF-8').'</option>';
                                    }
                                ?>
                            </select>
                        </td>
                    </tr>
                    <!-- OBSERVACIONES -->
                    <tr>
                        <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; vertical-align: top; white-space: nowrap;">OBSERVAC:</td>
                        <td style="padding-bottom: 8px;">
                            <textarea id="id_observaciones" maxlength="500" rows="2"
                                style="width: 100%; text-transform: uppercase; font-size: 12px; padding: 5px 6px; border: 1px solid #c0c0c0; border-radius: 2px; box-sizing: border-box; resize: none; font-family: inherit;"></textarea>
                        </td>
                    </tr>
                    <!-- DATOS BANCARIOS -->
                    <tr>
                        <td style="text-align: right; padding-right: 8px; padding-bottom: 0; vertical-align: top; white-space: nowrap;">DATOS BANCO:</td>
                        <td style="padding-bottom: 0;">
                            <textarea id="id_datos_bancarios" maxlength="2000" rows="3"
                                style="display: block; width: 100%; font-size: 11px; padding: 5px 6px; border: 1px solid #c0c0c0; border-radius: 2px; box-sizing: border-box; resize: vertical; font-family: monospace; text-transform: uppercase;"
                                placeholder="BANK: ...&#10;SWIFT CODE: ...&#10;BENEFICIARY: ...&#10;ACCOUNT: ..."></textarea>
                        </td>
                    </tr>
                </table>

                <!-- Botones GRABAR / NUEVO, a 6px del ultimo campo -->
                <div style="text-align: right; margin-top: 6px;">
                    <button type="button" class="button bg-darkRed bg-hover-red fg-white" onclick="grabar_cliente();">GRABAR</button>
                    <button type="button" class="button bg-gray bg-hover-darkGray fg-white" onclick="boton_nuevo();" style="margin-left: 5px;">NUEVO</button>
                </div>
            </div>
        </div>

        <!-- ===== TERCER PANEL: MARCACIONES DEL CLIENTE (solo lectura) ===== -->
        <div id="id_marcaciones_cliente_panel" class="aida" style="width: 100%; height: auto;">
            <div class="ribbed-crimson" style="height: 2px;"></div>
            <span><center><strong><i class="icon-tag fg-darkRed"></i> MARCACIONES DEL CLIENTE</strong></center></span>
            <div style="padding: 8px 12px;">
                <table class="grid_marcaciones_cliente">
                    <thead>
                        <tr>
                            <th style="width: 10%;">COD</th>
                            <th style="width: 45%;">MARCACION</th>
                            <th style="width: 30%;">TRUCK</th>
                            <th style="width: 15%;">EST</th>
                        </tr>
                    </thead>
                    <tbody id="id_tbody_marcaciones_cliente">
                        <tr><td colspan="4" class="td_vacio">Seleccione un cliente para ver sus marcaciones</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        </div><!-- /wrapper vertical panel derecho -->

    </div>

    <!-- DIALOGOS -->
    <div id="dialog" title="Alerta"></div>
    <div id="id_espera"><strong><i class="icon-clock fg-white"></i></strong></div>

    <!-- CAMBIAR TRUCK de una marcacion (#077). Sin title del cliente: el nombre
         de la marcacion se pone con .text() en abrir_cambiar_truck(). -->
    <div id="id_dialog_truck" title="CAMBIAR TRUCK" style="display: none;">
        <div style="font-size: 12px; margin-bottom: 8px;">Marcación: <strong id="id_truck_nombre_marcacion"></strong></div>
        <select id="id_select_truck" style="width: 100%;">
            <option value=""></option>
            <?php
            for($i=1; $i<=$numero_trucks; $i++)
                {
                echo '<option value="'.(int)$arreglo_trucks[$i]['CODIGO'].'">'.htmlspecialchars((string)$arreglo_trucks[$i]['NOMBRETRUCK'], ENT_QUOTES, 'UTF-8').'</option>';
                }
            ?>
        </select>
        <div id="id_truck_aviso" style="font-size: 12px; color: #c62828; margin-top: 6px;"></div>
    </div>

</body>
</html>
