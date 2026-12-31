<?php
include("variables_globales.php"); 
include("funciones.php");  
include("valida_sesion.php"); 
// #093: ENTRADA A LA HOJA. Sin el permiso de esta hoja (62) vuelve a
// home.php, como las hojas de siempre. Antes solo se ocultaba en el menu.
// Para volver atras: restaurar este archivo desde respaldos_093.
verifica_permisos_url("consola_proveedores_dsft.php", $_SESSION['s_codigo']);
// CHEQUEO PERMISOS 
$permiso[] = NULL; 
consulta_permisos($_SESSION['s_codigo'], $permiso);
$usuario_web = $_SESSION['s_codigo'];
// Consola nueva de proveedores (#081). Misma tabla proveedor que
// consola_proveedores.php (que sigue en el menu como "Proveedores (anterior)",
// con la parte de productos). Los datos llegan y se graban por AJAX con las
// funciones _dsft de funciones_v2.php.
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1.0">
<title><?php echo $titulo_hoja;?> - Proveedores</title>
<?php include("css_v4.php"); ?>
<!-- Select2 -->
<link href="css/select2.min.css" rel="stylesheet" />
<script src="js/select2.min.js"></script>
<script src="js_comun_dsft.js?v=20270101"></script>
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

/* ===== Grid de proveedores ===== */
.grid_proveedores {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    table-layout: fixed;
    }
.grid_proveedores thead th {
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
    position: sticky;
    top: 0;
    z-index: 5;
    cursor: pointer;
    }
.grid_proveedores thead th:hover {
    background-color: #b01e1e;
    }
.grid_proveedores tbody td {
    font-size: 11px;
    padding: 5px 5px;
    border: none !important;
    border-bottom: 1px solid #e8e8e8 !important;
    background-color: #ffffff;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    }
.grid_proveedores tbody tr:nth-child(even) td {
    background-color: #f9f9f9;
    }
.grid_proveedores tbody .td_centro {
    text-align: center;
    }
.grid_proveedores tbody .td_vacio {
    text-align: center;
    color: #888;
    padding: 14px !important;
    }
.grid_proveedores tbody .fila_proveedor {
    cursor: pointer;
    transition: background-color 0.15s ease;
    }
.grid_proveedores tbody .fila_proveedor:hover td {
    background-color: rgba(255, 240, 240, 0.95) !important;
    }
.grid_proveedores tbody .fila_proveedor_seleccionada td {
    background-color: #ffe8e8 !important;
    color: #88010e !important;
    }
.grid_proveedores tbody .fila_proveedor_seleccionada td:first-child {
    box-shadow: inset 4px 0 0 #88010e !important;
    }
.texto_sin_tipo {
    color: #999999;
    font-style: italic;
    }
/* Columna del basurero: sin titulo y sin orden. */
.grid_proveedores thead th.th_sin_orden,
.grid_proveedores thead th.th_sin_orden:hover {
    cursor: default;
    background-color: rgb(154, 22, 22);
    }
/* Basurero de cada fila, como en "Nombres de fincas". */
.boton_basurero {
    color: #c62828;
    font-size: 14px;
    padding: 0 4px;
    cursor: pointer;
    }
.boton_basurero:hover {
    color: #88010e;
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
.input_pequeno:focus,
.textarea_proveedor:focus {
    outline: none;
    border-color: #88010e;
    box-shadow: 0 0 3px rgba(136, 1, 14, 0.3);
    }
/* Solo NOMBRE y NOMBRE COMERCIAL van en mayusculas (regla de la consola
   vieja); el resto se ve y se graba como se escribe. */
.texto_libre {
    text-transform: none !important;
    }
.textarea_proveedor {
    width: 100%;
    font-size: 12px;
    padding: 5px 6px;
    border: 1px solid #c0c0c0;
    border-radius: 2px;
    box-sizing: border-box;
    resize: vertical;
    font-family: inherit;
    }
/* OBSERVACIONES de una linea (sigue siendo textarea: no pierde los saltos de
   linea de los datos viejos); se puede agrandar hacia abajo. */
.textarea_una_linea {
    height: 30px;
    min-height: 30px;
    line-height: 28px;
    padding: 0 6px;
    overflow-y: auto;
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
.tabla_formulario_proveedor td {
    padding-bottom: 6px;
    vertical-align: middle;
    }
.tabla_formulario_proveedor .td_etiqueta {
    text-align: right;
    padding-right: 8px;
    white-space: nowrap;
    font-size: 12px;
    }
/* VENDEDOR y PAGOS: titulo girado (de abajo hacia arriba) a la izquierda de
   su grupo, con el alto del grupo, como CONTACTO y BANCO en la consola vieja. */
.tabla_formulario_proveedor td.titulo_vertical {
    position: relative;
    padding: 0;
    text-align: center;
    vertical-align: middle;
    }
/* Raya del grupo, con su alto (un poco mas corta, para separar los grupos). */
.tabla_formulario_proveedor td.titulo_vertical::after {
    content: "";
    position: absolute;
    right: 0;
    top: 6px;
    bottom: 10px;
    width: 2px;
    background: #e3c4c4;
    }
/* Metro pone font-weight normal en los span: la negrita es la familia
   'Open Sans Bold' (como .metro strong). */
.tabla_formulario_proveedor td.titulo_vertical span {
    display: inline-block;
    writing-mode: vertical-rl;
    transform: rotate(180deg);
    font-family: 'Segoe UI Semibold_', 'Open Sans Bold', Verdana, Arial, Helvetica, sans-serif;
    font-size: 11px;
    font-weight: bold;
    letter-spacing: .14em;
    color: #88010e;
    }
.tabla_formulario_proveedor tr.inicio_grupo td {
    padding-top: 4px;
    }
.fg-darkRed { color: #88010e; }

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
// ===== Variables globales =====
var global_proveedores = [];              // listado (lista_proveedores_dsft)
var global_listas_proveedor = null;       // TIPOS, PAISES, CIUDADES y BANCOS
var global_codigo_seleccionado = 0;       // proveedor cargado en el formulario
var global_valores_cargados = {};         // el formulario recien cargado (para saber que cambio)
var global_orden_proveedores = "NOMBRE";
var global_direccion_proveedores = "ASC";
var global_codigo_inicial = 0;            // ?codigo=N
var global_codigo_a_eliminar = 0;         // fila del basurero (SI / NO)

// Campos del formulario: clave (la de funciones_v2.php) e id del control.
// LISTA: select con los codigos de una tabla; OPCION: select 1, 2 o 3.
var CAMPOS_PROVEEDOR = [
    {CLAVE: "NOMBRE",             ID: "id_nombre_proveedor",         TIPO: "TEXTO"},
    {CLAVE: "CODIGOTIPO",         ID: "id_tipo_proveedor",           TIPO: "LISTA", LISTA: "TIPOS"},
    {CLAVE: "COMERCIAL",          ID: "id_comercial_proveedor",      TIPO: "TEXTO"},
    {CLAVE: "TELEFONO",           ID: "id_telefono_proveedor",       TIPO: "TEXTO"},
    {CLAVE: "DIRECCION",          ID: "id_direccion_proveedor",      TIPO: "TEXTO"},
    {CLAVE: "CODIGOPAIS",         ID: "id_pais_proveedor",           TIPO: "LISTA", LISTA: "PAISES"},
    {CLAVE: "CODIGOCIUDAD",       ID: "id_ciudad_proveedor",         TIPO: "LISTA", LISTA: "CIUDADES"},
    {CLAVE: "WEB",                ID: "id_web_proveedor",            TIPO: "TEXTO"},
    {CLAVE: "OBSERVACIONES",      ID: "id_observaciones_proveedor",  TIPO: "TEXTO"},
    {CLAVE: "VENDEDOR",           ID: "id_vendedor_proveedor",       TIPO: "TEXTO"},
    {CLAVE: "EMAILVENDEDOR",      ID: "id_email_vendedor",           TIPO: "TEXTO"},
    {CLAVE: "TELEFONOVENDEDOR",   ID: "id_telefono_vendedor",        TIPO: "TEXTO"},
    {CLAVE: "SKYPEVENDEDOR",      ID: "id_skype_vendedor",           TIPO: "TEXTO"},
    {CLAVE: "CODIGOBANCO",        ID: "id_banco_proveedor",          TIPO: "LISTA", LISTA: "BANCOS"},
    {CLAVE: "TIPOCUENTA",         ID: "id_tipo_cuenta_proveedor",    TIPO: "OPCION"},
    {CLAVE: "CUENTA",             ID: "id_cuenta_proveedor",         TIPO: "TEXTO"},
    {CLAVE: "BENEFICIARIO",       ID: "id_beneficiario_proveedor",   TIPO: "TEXTO"},
    {CLAVE: "TIPOIDENTIFICACION", ID: "id_tipo_identificacion",      TIPO: "OPCION"},
    {CLAVE: "IDENTIFICACION",     ID: "id_identificacion_proveedor", TIPO: "TEXTO"},
    {CLAVE: "EMAILPAGOS",         ID: "id_email_pagos",              TIPO: "TEXTO"}
    ];
// Valores de un proveedor NUEVO en las listas: los mismos que la consola vieja.
var VALORES_NUEVO_PROVEEDOR = {CODIGOTIPO: "", CODIGOBANCO: "7", TIPOCUENTA: "3", TIPOIDENTIFICACION: "3", CODIGOPAIS: "23", CODIGOCIUDAD: "17"};

function messageBox(texto)
    {
    $("#id_espera").hide();
    $("#dialog").html(texto);
    $("#dialog").dialog("open");
    }

// Mayusculas y sin tildes, para buscar.
function normalizar_busqueda_proveedor(texto)
    {
    return String(texto || "").normalize("NFD").replace(/[̀-ͯ]/g, "").toUpperCase();
    }

// ===== Listas del formulario =====
function cargar_listas_proveedor()
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=listas_proveedor_dsft";
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        var datos = JSON.parse(data);
        if(datos.ERROR)
            {
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        global_listas_proveedor = datos;
        llenar_select_lista_proveedor("id_tipo_proveedor", datos.TIPOS, false);
        llenar_select_lista_proveedor("id_pais_proveedor", datos.PAISES, false);
        llenar_select_lista_proveedor("id_ciudad_proveedor", datos.CIUDADES, true);
        llenar_select_lista_proveedor("id_banco_proveedor", datos.BANCOS, true);
        llenar_filtro_tipo_proveedor();
        boton_nuevo();
        actualiza_listado();
        if(global_codigo_inicial > 0)
            devuelve_proveedor(global_codigo_inicial);
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudieron cargar las listas del formulario");
        });
    }

// Opciones de una lista (texto con .text() via new Option: no se interpreta).
function llenar_select_lista_proveedor(id, lista, con_pais)
    {
    var select = $("#" + id);
    select.empty();
    for(var i=1; i<=lista.length; i++)
        {
        var texto = lista[i-1].NOMBRE + ((con_pais && lista[i-1].PAIS != "") ? " (" + lista[i-1].PAIS + ")" : "");
        select.append(new Option(texto, String(lista[i-1].CODIGO)));
        }
    }

// Pone un valor en un select de LISTA u OPCION. Si es NULL ("") o no esta en
// la lista, agrega la opcion "(sin dato)" o "(código N)" para mostrarlo y
// conservarlo tal cual.
function poner_valor_select_proveedor(id, valor, texto_vacio)
    {
    var select = $("#" + id);
    select.find("option.opcion_especial_proveedor").remove();
    valor = (valor === null || valor === undefined) ? "" : String(valor);
    var existe = select.find("option").filter(function()
        {
        return $(this).val() === valor;
        }).length > 0;
    if(!existe)
        {
        var texto = (valor === "") ? texto_vacio : "(código " + valor + ")";
        var opcion = new Option(texto, valor);
        $(opcion).addClass("opcion_especial_proveedor");
        select.prepend(opcion);
        }
    select.val(valor).trigger("change");
    }

// Lo que muestra el formulario, campo por campo (texto tal cual).
function leer_formulario_proveedor()
    {
    var valores = {};
    for(var i=1; i<=CAMPOS_PROVEEDOR.length; i++)
        {
        var campo = CAMPOS_PROVEEDOR[i-1];
        var valor = $("#" + campo.ID).val();
        valores[campo.CLAVE] = (valor === null || valor === undefined) ? "" : String(valor);
        }
    return valores;
    }

// ===== Listado =====
function actualiza_listado()
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=lista_proveedores_dsft";
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        var datos = JSON.parse(data);
        if(datos.ERROR)
            {
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        global_proveedores = datos;
        llenar_filtro_tipo_proveedor();
        pintar_listado_proveedores();
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo cargar el listado de proveedores");
        });
    }

// Filtro de tipo: "Todos los tipos", cada tipo y "Sin tipo" si hay proveedores
// sin tipo (NULL o un tipo que no existe).
function llenar_filtro_tipo_proveedor()
    {
    if(!global_listas_proveedor)
        return;
    var select = $("#id_filtro_tipo_proveedor");
    var elegido = select.val() || "TODOS";
    select.empty().append(new Option("Todos los tipos", "TODOS"));
    var tipos = global_listas_proveedor.TIPOS;
    for(var i=1; i<=tipos.length; i++)
        {
        select.append(new Option(tipos[i-1].NOMBRE, String(tipos[i-1].CODIGO)));
        }
    var hay_sin_tipo = false;
    for(var i=1; i<=global_proveedores.length; i++)
        {
        if(global_proveedores[i-1].CODIGOTIPO === null)
            {
            hay_sin_tipo = true;
            break;
            }
        }
    if(hay_sin_tipo)
        select.append(new Option("Sin tipo", "SINTIPO"));
    if(select.find("option").filter(function() { return $(this).val() === elegido; }).length == 0)
        elegido = "TODOS";
    select.val(elegido).trigger("change.select2");
    }

function flecha_orden_proveedor(campo)
    {
    if(global_orden_proveedores != campo)
        return "";
    return (global_direccion_proveedores == "ASC") ? " &#9650;" : " &#9660;";
    }

function comparar_proveedores(a, b)
    {
    var campo = global_orden_proveedores;
    var resultado = 0;
    if(campo == "CODIGO")
        resultado = a.CODIGO - b.CODIGO;
    else
        resultado = String(a[campo]).localeCompare(String(b[campo]), "es", {sensitivity: "base", numeric: true});
    if(resultado == 0 && campo != "NOMBRE")
        resultado = String(a.NOMBRE).localeCompare(String(b.NOMBRE), "es", {sensitivity: "base", numeric: true});
    if(resultado == 0)
        resultado = a.CODIGO - b.CODIGO;
    return (global_direccion_proveedores == "ASC") ? resultado : -resultado;
    }

function pintar_listado_proveedores()
    {
    var texto = normalizar_busqueda_proveedor($("#id_busqueda_listado").val()).trim();
    var tipo = $("#id_filtro_tipo_proveedor").val() || "TODOS";
    var visibles = [];
    for(var i=1; i<=global_proveedores.length; i++)
        {
        var proveedor = global_proveedores[i-1];
        if(tipo == "SINTIPO" && proveedor.CODIGOTIPO !== null)
            continue;
        if(tipo != "TODOS" && tipo != "SINTIPO" && String(proveedor.CODIGOTIPO) !== tipo)
            continue;
        if(texto != "")
            {
            var donde = normalizar_busqueda_proveedor(proveedor.CODIGO + " " + proveedor.NOMBRE + " " + proveedor.COMERCIAL + " " + proveedor.IDENTIFICACION);
            if(donde.indexOf(texto) < 0)
                continue;
            }
        visibles.push(proveedor);
        }
    visibles.sort(comparar_proveedores);

    var html = '<table class="grid_proveedores"><thead><tr>'
        + '<th style="width: 11%;" data-campo="CODIGO" title="Ordenar por código">CÓDIGO' + flecha_orden_proveedor("CODIGO") + '</th>'
        + '<th style="width: 36%;" data-campo="NOMBRE" title="Ordenar por nombre">NOMBRE' + flecha_orden_proveedor("NOMBRE") + '</th>'
        + '<th style="width: 28%;" data-campo="COMERCIAL" title="Ordenar por nombre comercial">NOMBRE COMERCIAL' + flecha_orden_proveedor("COMERCIAL") + '</th>'
        + '<th style="width: 17%;" data-campo="TIPO" title="Ordenar por tipo">TIPO' + flecha_orden_proveedor("TIPO") + '</th>'
        + '<th style="width: 8%;" class="th_sin_orden"></th>'
        + '</tr></thead><tbody>';
    for(var i=1; i<=visibles.length; i++)
        {
        var proveedor = visibles[i-1];
        var seleccionada = (proveedor.CODIGO == global_codigo_seleccionado) ? " fila_proveedor_seleccionada" : "";
        var nombre = escapar_html_dsft(proveedor.NOMBRE);
        var comercial = escapar_html_dsft(proveedor.COMERCIAL);
        var celda_tipo = (proveedor.CODIGOTIPO === null) ? '<span class="texto_sin_tipo">Sin tipo</span>' : escapar_html_dsft(proveedor.TIPO);
        html += '<tr class="fila_proveedor' + seleccionada + '" data-codigo="' + proveedor.CODIGO + '">'
            + '<td class="td_centro">' + proveedor.CODIGO + '</td>'
            + '<td title="' + nombre + '"><strong>' + nombre + '</strong></td>'
            + '<td title="' + comercial + '">' + comercial + '</td>'
            + '<td title="' + escapar_html_dsft(proveedor.TIPO) + '">' + celda_tipo + '</td>'
            + '<td class="td_centro" style="white-space:nowrap;"><span class="boton_trazabilidad_proveedor" data-codigo="' + proveedor.CODIGO + '" style="cursor:pointer; margin-right:6px;" title="Trazabilidad"><i class="icon-accessibility fg-teal"></i></span>'
            + '<span class="boton_basurero" data-codigo="' + proveedor.CODIGO + '" data-nombre="' + nombre + '" title="Eliminar proveedor"><i class="icon-remove"></i></span></td>'
            + '</tr>';
        }
    if(visibles.length == 0)
        html += '<tr><td colspan="5" class="td_vacio">Ningún proveedor coincide con la búsqueda</td></tr>';
    html += '</tbody></table>';
    $("#id_listado_proveedores").html(html);
    $("#id_contador_proveedores").text(visibles.length + (visibles.length == 1 ? " proveedor" : " proveedores"));
    }

function ordenar_proveedores(campo)
    {
    if(global_orden_proveedores == campo)
        global_direccion_proveedores = (global_direccion_proveedores == "ASC") ? "DESC" : "ASC";
    else
        {
        global_orden_proveedores = campo;
        global_direccion_proveedores = "ASC";
        }
    pintar_listado_proveedores();
    }

function marca_proveedor_seleccionado()
    {
    $("#id_listado_proveedores .fila_proveedor").removeClass("fila_proveedor_seleccionada");
    if(global_codigo_seleccionado > 0)
        $("#id_listado_proveedores .fila_proveedor[data-codigo=" + global_codigo_seleccionado + "]").addClass("fila_proveedor_seleccionada");
    }

// ===== Formulario =====
function devuelve_proveedor(codigo)
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=devuelve_proveedor_dsft&parametro1=" + parseInt(codigo);
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        var datos = JSON.parse(data);
        if(datos.ERROR)
            {
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        global_codigo_seleccionado = parseInt(datos.CODIGO);
        $("#id_codigo_proveedor").val(datos.CODIGO);
        for(var i=1; i<=CAMPOS_PROVEEDOR.length; i++)
            {
            var campo = CAMPOS_PROVEEDOR[i-1];
            var valor = datos[campo.CLAVE];
            if(campo.TIPO == "TEXTO")
                $("#" + campo.ID).val((valor === null) ? "" : valor);
            else
                poner_valor_select_proveedor(campo.ID, valor, "(sin dato)");
            }
        global_valores_cargados = leer_formulario_proveedor();
        marca_proveedor_seleccionado();
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo cargar el proveedor");
        });
    }

function boton_nuevo()
    {
    global_codigo_seleccionado = 0;
    $("#id_codigo_proveedor").val("0");
    for(var i=1; i<=CAMPOS_PROVEEDOR.length; i++)
        {
        var campo = CAMPOS_PROVEEDOR[i-1];
        if(campo.TIPO == "TEXTO")
            $("#" + campo.ID).val("");
        else
            poner_valor_select_proveedor(campo.ID, VALORES_NUEVO_PROVEEDOR[campo.CLAVE], "-- SELECCIONE --");
        }
    global_valores_cargados = {};
    marca_proveedor_seleccionado();
    $("#id_nombre_proveedor").focus();
    }

// Mismas reglas que el servidor (graba_proveedor_dsft), con los mismos textos.
function valida_formulario_proveedor(nuevo, valores)
    {
    if(nuevo || valores.NOMBRE !== global_valores_cargados.NOMBRE)
        {
        if(valores.NOMBRE.trim().length < 4)
            return "El nombre del proveedor debe tener al menos 4 caracteres";
        }
    if(nuevo && valores.CODIGOTIPO === "")
        return "Por favor seleccione el TIPO de proveedor";
    return "OK";
    }

// Graba: un proveedor nuevo manda todos los campos; uno existente, solo los
// que cambiaron desde que se cargo (asi abrir y grabar sin tocar nada no
// cambia la fila). Va por POST: comillas, & y # llegan tal cual.
function grabar_proveedor()
    {
    var nuevo = (global_codigo_seleccionado == 0);
    var valores = leer_formulario_proveedor();
    var mensaje = valida_formulario_proveedor(nuevo, valores);
    if(mensaje != "OK")
        {
        messageBox(mensaje);
        return;
        }
    var cambios = {};
    for(var i=1; i<=CAMPOS_PROVEEDOR.length; i++)
        {
        var clave = CAMPOS_PROVEEDOR[i-1].CLAVE;
        if(nuevo || valores[clave] !== global_valores_cargados[clave])
            cambios[clave] = valores[clave];
        }
    $("#id_espera").show();
    var datos = JSON.stringify({CODIGO: global_codigo_seleccionado, CAMBIOS: cambios});
    var obj_ajax = $.post("funciones_ajax.php?funcion=graba_proveedor_dsft", {datos: datos}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        var respuesta = $.trim(data);
        if(respuesta.substring(0, 3) == "OK|")
            {
            aviso_breve(nuevo ? "Proveedor creado" : "Proveedor grabado", $("#id_formulario_proveedor")[0]);
            devuelve_proveedor(parseInt(respuesta.substring(3)));
            actualiza_listado();
            }
        else
            messageBox(escapar_html_dsft(respuesta));
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo grabar el proveedor");
        });
    }

// Basurero de una fila: SI / NO con el nombre y el codigo de ESA fila (no la
// carga en el formulario); el servidor revisa si el proveedor se usa antes de
// borrar.
function preguntar_eliminar_proveedor(codigo, nombre)
    {
    global_codigo_a_eliminar = codigo;
    $("#id_texto_eliminar").html("¿Eliminar el proveedor <strong>" + escapar_html_dsft(nombre) + "</strong> (código " + codigo + ")?"
        + '<p style="margin: 8px 0 0; font-size: 12px; color: #5f5f5f;">Se borra de la tabla. Si se usa en facturas, consolidados, guías, pagos, productos, nombres de fincas, correos o adjuntos, no se borra y se avisa dónde.</p>');
    $("#id_dialog_eliminar").dialog("open");
    }

function eliminar_proveedor()
    {
    var codigo = global_codigo_a_eliminar;
    if(codigo <= 0)
        return;
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=eliminar_proveedor_dsft", {codigo: codigo}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        var respuesta = $.trim(data);
        if(respuesta == "OK")
            {
            aviso_breve("Proveedor eliminado", $("#id_panel_listado")[0]);
            // Si era el que estaba en el formulario, el formulario queda en NUEVO.
            if(global_codigo_seleccionado == codigo)
                boton_nuevo();
            actualiza_listado();
            }
        else
            messageBox(escapar_html_dsft(respuesta));
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo eliminar el proveedor");
        });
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
    $("#id_dialog_eliminar").dialog(
        {
        modal: true,
        width: 420,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        buttons:
            [
            {text: "SI", class: 'cancelButton', click: function() { $(this).dialog("close"); eliminar_proveedor(); }},
            {text: "NO", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
            ]
        });

    // Select2 en las listas del formulario y en el filtro de tipo.
    $("#id_tipo_proveedor, #id_pais_proveedor, #id_ciudad_proveedor, #id_banco_proveedor").select2(
        {
        width: '100%',
        minimumResultsForSearch: 3
        });
    $("#id_tipo_cuenta_proveedor, #id_tipo_identificacion").select2(
        {
        width: '100%',
        minimumResultsForSearch: Infinity
        });
    $("#id_filtro_tipo_proveedor").select2(
        {
        width: '170px',
        minimumResultsForSearch: Infinity
        });
    // #097: lista ancha en las listas del formulario y en el filtro
    // (lista_ancha_dsft, js_comun_dsft.js).
    lista_ancha_dsft("#id_tipo_proveedor, #id_pais_proveedor, #id_ciudad_proveedor, #id_banco_proveedor, #id_tipo_cuenta_proveedor, #id_tipo_identificacion, #id_filtro_tipo_proveedor");

    // Listado: buscar, filtro de tipo, orden y clic en una fila.
    $("#id_busqueda_listado").on("input", function()
        {
        pintar_listado_proveedores();
        });
    $("#id_filtro_tipo_proveedor").on("change", function()
        {
        pintar_listado_proveedores();
        });
    $("#id_listado_proveedores").on("click", "thead th[data-campo]", function()
        {
        ordenar_proveedores($(this).attr("data-campo"));
        });
    // #099: la trazabilidad del proveedor (y de sus nombres de finca). Igual
    // que el basurero, corta el clic para no cargar la fila.
    $("#id_listado_proveedores").on("click", ".boton_trazabilidad_proveedor", function(evento)
        {
        evento.stopPropagation();
        abrir_trazabilidad_dsft("PROVEEDOR", parseInt($(this).attr("data-codigo")), "");
        });
    // El basurero va antes que la fila y corta el clic: no la carga.
    $("#id_listado_proveedores").on("click", ".boton_basurero", function(evento)
        {
        evento.stopPropagation();
        preguntar_eliminar_proveedor(parseInt($(this).attr("data-codigo")), $(this).attr("data-nombre"));
        });
    $("#id_listado_proveedores").on("click", ".fila_proveedor", function()
        {
        devuelve_proveedor(parseInt($(this).attr("data-codigo")));
        });

    // Si la URL trae ?codigo=N, se carga ese proveedor (cuando esten las listas).
    var codigo_url = new URLSearchParams(window.location.search).get("codigo");
    if(codigo_url && parseInt(codigo_url) > 0)
        global_codigo_inicial = parseInt(codigo_url);
    cargar_listas_proveedor();
    });
</script>
</head>
<body class="metro">
    <header class="bg-dark" data-load="barra_navegacion.php"></header>

    <!-- LAYOUT PRINCIPAL: listado a la izquierda + formulario a la derecha -->
    <div style="display: flex; flex-direction: row; align-items: flex-start; margin-top:10px; margin-left:0; gap: 8px;">

        <!-- ===== COLUMNA IZQUIERDA: LISTADO DE PROVEEDORES ===== -->
        <div id="id_panel_listado" class="aida" style="width: 760px; height: 850px; overflow: hidden; display: flex; flex-direction: column;">
            <div class="ribbed-crimson" style="height: 2px;"></div>
            <span><center><strong><i class="icon-truck fg-darkRed"></i> LISTADO DE PROVEEDORES</strong></center></span>

            <!-- Buscador y filtro de tipo -->
            <div style="padding: 5px 8px; border-bottom: 1px solid #e0e0e0; background: #f9f9f9; display: flex; align-items: center; gap: 10px;">
                <button type="button" onclick="actualiza_listado();" style="background-color: #ffffff; color: #000000; border: 1px solid #c0c0c0; padding: 4px 12px; cursor: pointer; font-size: 12px; font-weight: bold;">ACTUALIZAR</button>
                <select id="id_filtro_tipo_proveedor"><option value="TODOS">Todos los tipos</option></select>
                <span id="id_contador_proveedores" style="font-size: 12px; color: #555;"></span>
                <span style="margin-left: auto;">
                    <i class="icon-search" style="color: #88010e; vertical-align: middle;"></i>
                    <input type="text" id="id_busqueda_listado" class="input_pequeno texto_libre" style="width: 220px; display: inline-block; vertical-align: middle;" placeholder="Código, nombre, comercial o ID" autocomplete="off" />
                </span>
            </div>

            <!-- Listado -->
            <div id="id_listado_proveedores" style="flex: 1; overflow-y: auto; padding: 0;">
                <!-- Se llena via AJAX -->
            </div>
        </div>

        <!-- ===== COLUMNA DERECHA: FORMULARIO ===== -->
        <div id="id_formulario_proveedor" class="aida" style="width: 460px; height: auto;">
            <div class="ribbed-crimson" style="height: 2px;"></div>
            <span><center><strong><i class="icon-user fg-darkRed"></i> DATOS DEL PROVEEDOR</strong></center></span>

            <div style="padding: 10px 12px 12px;">
                <table class="tabla_formulario_proveedor" style="width: 100%; font-size: 13px;">
                    <colgroup>
                        <col style="width: 22px;">
                        <col style="width: 31%;">
                        <col>
                    </colgroup>
                    <tr>
                        <td rowspan="10"></td>
                        <td class="td_etiqueta">CÓDIGO:</td>
                        <td><input type="text" id="id_codigo_proveedor" class="input_readonly" readonly style="width: 80px;" /></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">NOMBRE:</td>
                        <td><input type="text" id="id_nombre_proveedor" class="input_pequeno" maxlength="255" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">TIPO:</td>
                        <td><select id="id_tipo_proveedor" style="width: 100%;"></select></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">NOMBRE COMERCIAL:</td>
                        <td><input type="text" id="id_comercial_proveedor" class="input_pequeno" maxlength="255" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">TELÉFONO:</td>
                        <td><input type="text" id="id_telefono_proveedor" class="input_pequeno texto_libre" maxlength="255" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">DIRECCIÓN:</td>
                        <td><input type="text" id="id_direccion_proveedor" class="input_pequeno texto_libre" maxlength="255" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">PAÍS:</td>
                        <td><select id="id_pais_proveedor" style="width: 100%;"></select></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">CIUDAD:</td>
                        <td><select id="id_ciudad_proveedor" style="width: 100%;"></select></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">DIRECCIÓN WEB:</td>
                        <td><input type="text" id="id_web_proveedor" class="input_pequeno texto_libre" maxlength="255" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">OBSERVACIONES:</td>
                        <td><textarea id="id_observaciones_proveedor" class="textarea_proveedor textarea_una_linea texto_libre" rows="1"></textarea></td>
                    </tr>
                    <!-- VENDEDOR -->
                    <tr class="inicio_grupo">
                        <td class="titulo_vertical" rowspan="4"><span>VENDEDOR</span></td>
                        <td class="td_etiqueta">NOMBRE:</td>
                        <td><input type="text" id="id_vendedor_proveedor" class="input_pequeno texto_libre" maxlength="255" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">EMAIL:</td>
                        <td><input type="text" id="id_email_vendedor" class="input_pequeno texto_libre" maxlength="255" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">TELÉFONO:</td>
                        <td><input type="text" id="id_telefono_vendedor" class="input_pequeno texto_libre" maxlength="255" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">SKYPE:</td>
                        <td><input type="text" id="id_skype_vendedor" class="input_pequeno texto_libre" maxlength="255" autocomplete="off" /></td>
                    </tr>
                    <!-- PAGOS -->
                    <tr class="inicio_grupo">
                        <td class="titulo_vertical" rowspan="7"><span>PAGOS</span></td>
                        <td class="td_etiqueta">BANCO:</td>
                        <td><select id="id_banco_proveedor" style="width: 100%;"></select></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">TIPO DE CUENTA:</td>
                        <td>
                            <select id="id_tipo_cuenta_proveedor" style="width: 100%;">
                                <option value="1">CTA AHORROS</option>
                                <option value="2">CTA CORRIENTE</option>
                                <option value="3">Sin definir</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">NÚMERO DE CUENTA:</td>
                        <td><input type="text" id="id_cuenta_proveedor" class="input_pequeno texto_libre" maxlength="255" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">BENEFICIARIO:</td>
                        <td><input type="text" id="id_beneficiario_proveedor" class="input_pequeno texto_libre" maxlength="255" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">TIPO DE ID:</td>
                        <td>
                            <select id="id_tipo_identificacion" style="width: 100%;">
                                <option value="1">RUC</option>
                                <option value="2">Cédula</option>
                                <option value="3">Otro</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">ID BENEFICIARIO:</td>
                        <td><input type="text" id="id_identificacion_proveedor" class="input_pequeno texto_libre" maxlength="255" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <td class="td_etiqueta">EMAIL PARA PAGOS:</td>
                        <td><input type="text" id="id_email_pagos" class="input_pequeno texto_libre" maxlength="255" autocomplete="off" /></td>
                    </tr>
                </table>

                <div style="text-align: right; margin-top: 6px;">
                    <button type="button" class="button bg-darkRed bg-hover-red fg-white" onclick="grabar_proveedor();">GRABAR</button>
                    <button type="button" class="button bg-gray bg-hover-darkGray fg-white" onclick="boton_nuevo();" style="margin-left: 5px;">NUEVO</button>
                </div>
            </div>
        </div>
    </div>

    <!-- DIALOGOS -->
    <div id="dialog" title="Alerta"></div>
    <div id="id_espera"><strong><i class="icon-clock fg-white"></i></strong></div>
    <div id="id_dialog_eliminar" title="Eliminar proveedor" style="display: none;">
        <div id="id_texto_eliminar" style="font-size: 13px;"></div>
    </div>
</body>
</html>
