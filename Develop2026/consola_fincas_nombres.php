<?php 
include("variables_globales.php");
include("funciones.php");
include("valida_sesion.php");    
// #093: ENTRADA A LA HOJA. Sin el permiso de esta hoja (63) vuelve a
// home.php, como las hojas de siempre. Antes solo se ocultaba en el menu.
// Para volver atras: restaurar este archivo desde respaldos_093.
verifica_permisos_url("consola_fincas_nombres.php", $_SESSION['s_codigo']);
// CHEQUEO PERMISOS (igual que consola_consolidado.php).
$permiso[] = NULL; 
consulta_permisos($_SESSION['s_codigo'], $permiso);
$usuario_web = $_SESSION['s_codigo'];
  
$fecha_hoy      = date("Y-m-d"); 
$fecha_hora_hoy = date("Y-m-d H:i:s");
// Titulo de la pestana: css_v4.php lo define recien despues del <title>.
$titulo_hoja    = "DIVASOFT";
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1.0">
<title><?php echo $titulo_hoja;?> - Nombres de fincas</title>
<?php include("css_v4.php"); ?>
<!-- JS compartido: escapar_html_dsft y la ayuda del boton "?". -->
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

/* ===== Listados de fincas y de nombres ===== */
.grid_nombres {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    table-layout: fixed;
    }
.grid_nombres thead th {
    position: sticky;
    top: 0;
    z-index: 5;
    font-size: 11px;
    padding: 8px 5px;
    text-align: center;
    border-right: 1px solid white;
    user-select: none;
    background-color: rgb(154, 22, 22);
    color: white;
    white-space: nowrap;
    }
.grid_nombres thead th.th_orden {
    cursor: pointer;
    }
.grid_nombres tbody td {
    font-size: 11px;
    padding: 5px 5px;
    border-bottom: 1px solid #e8e8e8;
    background-color: #ffffff;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    vertical-align: middle;
    }
.grid_nombres tbody .td_centro {
    text-align: center;
    }
.grid_nombres tbody .td_derecha {
    text-align: right;
    }
.grid_nombres tbody .fila_finca {
    cursor: pointer;
    }
.grid_nombres tbody .fila_finca:hover td,
.grid_nombres tbody .fila_nombre:hover td {
    background-color: rgba(255, 240, 240, 0.95);
    }
.grid_nombres tbody .fila_finca_seleccionada td {
    background-color: #ffe8e8 !important;
    color: #88010e;
    }
.grid_nombres tbody .fila_finca_seleccionada td:first-child {
    box-shadow: inset 4px 0 0 #88010e;
    }
.grid_nombres tbody .titulo_grupo td {
    background-color: #f3e3e3;
    color: #88010e;
    font-weight: bold;
    font-size: 11px;
    padding: 6px 8px;
    }
.grid_nombres tbody .grupo_vacio td {
    color: #9e9e9e;
    font-style: italic;
    }
.texto_comercial {
    color: #8a8a8a;
    font-size: 10px;
    overflow: hidden;
    text-overflow: ellipsis;
    }
.con_otra {
    color: #8a8a8a;
    margin-left: 4px;
    }
.etiqueta_sugerencia {
    display: inline-block;
    font-size: 9px;
    font-weight: bold;
    color: #ffffff;
    padding: 1px 5px;
    border-radius: 3px;
    margin-left: 6px;
    vertical-align: middle;
    }
.etiqueta_ruc { background-color: #2e7d32; }
.etiqueta_nombre { background-color: #d4890e; }
/* Tipo de un proveedor que no es finca (#078): naranja con borde, distinta de
   la etiqueta NOMBRE de las sugerencias (que nunca son de estos proveedores). */
.etiqueta_tipo {
    display: inline-block;
    font-size: 9px;
    font-weight: bold;
    color: #e65100;
    background-color: #fff3e0;
    border: 1px solid #e65100;
    padding: 0 4px;
    border-radius: 3px;
    margin-left: 6px;
    vertical-align: middle;
    }

/* Ayuda del boton "?" */
.ayuda_consola,
.ayuda_consola li {
    font-size: 13px;
    line-height: 1.5;
    }
.ayuda_consola .ayuda_titulo {
    color: #88010e;
    font-weight: bold;
    font-size: 14px;
    margin: 12px 0 4px 0;
    border-bottom: 1px solid #f0d0d0;
    }
.ayuda_consola .ayuda_titulo:first-child {
    margin-top: 0;
    }
.ayuda_consola ul {
    margin: 0 0 0 18px;
    padding: 0;
    }
.ayuda_consola li {
    margin-bottom: 3px;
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
.fg-darkRed { color: #88010e; }

/* ===== Dos modos (#074 complemento 3) =====
   Los dos paneles miden lo mismo y el boton del medio los intercambia: el
   modo solo cambia el orden en pantalla (propiedad order), asi los buscadores,
   filtros y ordenes de cada panel se conservan. */
.contenedor_consola {
    margin: 0 16px;
    }
.panel_lista {
    flex: 1 1 0;
    min-width: 0;
    height: 640px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    }
.barra_panel {
    padding: 5px 8px;
    border-bottom: 1px solid #e0e0e0;
    background: #f9f9f9;
    }
.cuerpo_panel {
    flex: 1;
    overflow-y: auto;
    }
.select_filtro {
    min-width: 128px;
    font-size: 12px;
    height: 30px;
    border: 1px solid #c0c0c0;
    border-radius: 2px;
    vertical-align: middle;
    margin-left: 8px;
    }
.info_panel {
    font-size: 12px;
    color: #555;
    margin-top: 4px;
    min-height: 16px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    }
.columna_modo {
    display: flex;
    align-items: center;
    }
/* !important: los estilos de botones de metro le ganan sin el. */
.boton_modo {
    background-color: #88010e !important;
    color: #ffffff !important;
    border: none;
    border-radius: 4px;
    font-size: 20px;
    width: 38px;
    height: 38px;
    cursor: pointer;
    }
.boton_modo:hover {
    background-color: #a3011a !important;
    }
.texto_modo {
    font-size: 12px;
    font-weight: bold;
    color: #ffffff;
    background-color: #88010e;
    padding: 2px 8px;
    border-radius: 3px;
    }
.grid_nombres tbody .fila_nombre_seleccionado td {
    background-color: #ffe8e8 !important;
    color: #88010e;
    }
.grid_nombres tbody .fila_nombre_seleccionado td:first-child {
    box-shadow: inset 4px 0 0 #88010e;
    }
.grid_nombres tbody .fila_elegible {
    cursor: pointer;
    }
.grid_nombres tbody .fila_finca_asignada td {
    background-color: #e8f5e9 !important;
    }
.marca_asignada {
    color: #2e7d32;
    font-weight: bold;
    margin-right: 4px;
    }
.boton_basurero {
    float: right;
    color: #c62828;
    font-size: 14px;
    padding: 0 4px;
    cursor: pointer;
    }
.boton_basurero:hover {
    color: #88010e;
    }
</style>
<script language="javascript">
var global_codigo_usuario     = <?php echo (int)$_SESSION['s_codigo']; ?>;
// Datos del servidor (datos_fincas_nombres_dsft). Los listados se arman aca,
// asi la busqueda, el orden y los grupos se mantienen despues de cada cambio.
var global_fincas             = [];
var global_nombres            = [];
var global_indice_fincas      = {};
// Proveedores que no son finca (#078), para "Todos los proveedores". Las
// sugerencias nunca los incluyen. Al relacionarlos pasan a finca (con SI / NO).
var global_otros              = [];
var global_indice_otros       = {};
// Modo: "NOMBRE" (por defecto: nombres a la izquierda, se le asigna su finca)
// o "FINCA" (fincas a la izquierda, se le marcan sus nombres).
var global_modo               = "NOMBRE";
// Modo POR FINCA: finca elegida y sus sugerencias (NOMBRE => "RUC" o "NOMBRE",
// y el title de las de RUC: "RUC en N de M facturas").
var global_finca_seleccionada = 0;
var global_sugerencias        = {};
var global_titulos_sugerencia = {};
var global_buscando_sugerencias = false;
// Modo POR NOMBRE: nombre elegido (indice en global_nombres, -1 ninguno) y sus
// fincas sugeridas (CODIGO => "RUC" o "NOMBRE", y sus title).
var global_nombre_seleccionado = -1;
var global_sugerencias_fincas = {};
var global_titulos_fincas     = {};
var global_buscando_fincas    = false;
// Orden de cada listado: se conserva al cambiar de modo.
var global_orden_fincas       = "NOMBRE";
var global_direccion_fincas   = "ASC";
var global_orden_nombres      = "NOMBRE";
var global_direccion_nombres  = "ASC";

$(document).ready(function()
    {
    $("#id_espera").hide();
    $("#dialog").dialog(
        {
        modal: true,
        width: 460,
        buttons: [{text: "ACEPTAR", class: 'cancelButton', click: function() {$(this).dialog("close");}}],
        autoOpen: false,
        dialogClass: 'myTitleClass'
        });
    pintar_modo();
    cargar_datos();
    });

function messageBox(texto)
    {
    $("#id_espera").hide();
    $("#dialog").html(texto);
    $("#dialog").dialog("open");
    }

// ===== CARGA =====
function cargar_datos()
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=datos_fincas_nombres_dsft";
    $.get(url, function(data)
        {
        $("#id_espera").hide();
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = null;
            }
        if(!datos || datos.ERROR)
            {
            messageBox(escapar_html_dsft((datos && datos.ERROR) ? datos.ERROR : "No se pudieron cargar los nombres de fincas"));
            return;
            }
        global_fincas        = datos.FINCAS || [];
        global_otros         = datos.OTROS || [];
        global_nombres       = datos.NOMBRES || [];
        indexar_proveedores();
        pintar_todo();
        }).fail(function()
        {
        $("#id_espera").hide();
        messageBox("No se pudieron cargar los nombres de fincas");
        });
    }

function indexar_proveedores()
    {
    global_indice_fincas = {};
    for(var i=1; i<=global_fincas.length; i++)
        global_indice_fincas[global_fincas[i-1].CODIGO] = i - 1;
    global_indice_otros = {};
    for(var j=1; j<=global_otros.length; j++)
        global_indice_otros[global_otros[j-1].CODIGO] = j - 1;
    }

function finca_por_codigo(codigo)
    {
    var indice = global_indice_fincas[codigo];
    if(indice === undefined)
        return null;
    return global_fincas[indice];
    }

function es_finca(codigo)
    {
    return (global_indice_fincas[codigo] !== undefined);
    }

// Finca o, si no es finca, el proveedor (#078).
function proveedor_por_codigo(codigo)
    {
    var finca = finca_por_codigo(codigo);
    if(finca)
        return finca;
    var indice = global_indice_otros[codigo];
    if(indice === undefined)
        return null;
    return global_otros[indice];
    }

// Despues de pasarlo a finca en el servidor: el proveedor sale de global_otros
// y queda en global_fincas (filtro "Fincas"), sin recargar.
function pasar_proveedor_a_fincas(codigo)
    {
    var indice = global_indice_otros[codigo];
    if(indice === undefined)
        return;
    var proveedor = global_otros[indice];
    global_otros.splice(indice, 1);
    delete proveedor.TIPO;
    global_fincas.push(proveedor);
    indexar_proveedores();
    }

function pintar_todo()
    {
    pintar_contador();
    pintar_fincas();
    pintar_nombres();
    }

// "N de M nombres relacionados (X de Y facturas)"
function pintar_contador()
    {
    var relacionados = 0;
    var facturas = 0;
    var facturas_relacionadas = 0;
    for(var i=1; i<=global_nombres.length; i++)
        {
        var nombre = global_nombres[i-1];
        facturas += parseInt(nombre.FACTURAS) || 0;
        if(nombre.CODIGOFINCA > 0)
            {
            relacionados++;
            facturas_relacionadas += parseInt(nombre.FACTURAS) || 0;
            }
        }
    $("#id_contador").text(relacionados + " de " + global_nombres.length + " nombres relacionados ("
        + facturas_relacionadas + " de " + facturas + " facturas)");
    }

// ===== MODOS =====
// POR NOMBRE: nombres a la izquierda, fincas a la derecha. POR FINCA: al reves.
// Solo cambia el orden de los paneles en pantalla.
function pintar_modo()
    {
    var por_nombre = (global_modo == "NOMBRE");
    $("#id_panel_nombres").css("order", por_nombre ? 1 : 3);
    $("#id_panel_fincas").css("order", por_nombre ? 3 : 1);
    $("#id_texto_modo").text(por_nombre ? "POR NOMBRE" : "POR FINCA");
    $("#id_boton_modo").attr("title", por_nombre ? "Cambiar a POR FINCA (fincas a la izquierda)" : "Cambiar a POR NOMBRE (nombres a la izquierda)");
    }

function cambiar_modo()
    {
    global_modo = (global_modo == "NOMBRE") ? "FINCA" : "NOMBRE";
    pintar_modo();
    pintar_todo();
    }

// ===== ORDEN =====
function comparar_texto(a, b)
    {
    return String(a).localeCompare(String(b), "es");
    }

// RUC: los vacios siempre al final.
function comparar_ruc(a, b, direccion)
    {
    if(a == "" && b == "")
        return 0;
    if(a == "")
        return 1;
    if(b == "")
        return -1;
    return (direccion == "ASC") ? comparar_texto(a, b) : comparar_texto(b, a);
    }

function comparar_por(campo, direccion, a, b)
    {
    var resultado = 0;
    if(campo == "RUC")
        {
        resultado = comparar_ruc(a.RUC, b.RUC, direccion);
        if(resultado != 0)
            return resultado;
        return comparar_texto(a.NOMBRE, b.NOMBRE);
        }
    if(campo == "RELACIONADOS" || campo == "FACTURAS")
        resultado = (parseInt(a[campo]) || 0) - (parseInt(b[campo]) || 0);
    else
        resultado = comparar_texto(a.NOMBRE, b.NOMBRE);
    if(resultado == 0 && campo != "NOMBRE")
        return comparar_texto(a.NOMBRE, b.NOMBRE);
    return (direccion == "ASC") ? resultado : -resultado;
    }

function ordenar_fincas(campo)
    {
    if(global_orden_fincas == campo)
        global_direccion_fincas = (global_direccion_fincas == "ASC") ? "DESC" : "ASC";
    else
        {
        global_orden_fincas = campo;
        global_direccion_fincas = "ASC";
        }
    pintar_fincas();
    }

function ordenar_nombres(campo)
    {
    if(global_orden_nombres == campo)
        global_direccion_nombres = (global_direccion_nombres == "ASC") ? "DESC" : "ASC";
    else
        {
        global_orden_nombres = campo;
        global_direccion_nombres = "ASC";
        }
    pintar_nombres();
    }

function flecha_orden(campo, orden, direccion)
    {
    if(campo != orden)
        return "";
    return (direccion == "ASC") ? " &#9650;" : " &#9660;";
    }

function etiqueta_sugerencia(tipo, titulo)
    {
    if(tipo == "RUC")
        return '<span class="etiqueta_sugerencia etiqueta_ruc" title="' + escapar_html_dsft(titulo || "RUC de la finca") + '">RUC</span>';
    if(tipo == "NOMBRE")
        return '<span class="etiqueta_sugerencia etiqueta_nombre" title="El nombre se parece al de la finca">NOMBRE</span>';
    return "";
    }

function titulo_grupo(texto, cantidad, columnas)
    {
    return '<tr class="titulo_grupo"><td colspan="' + columnas + '">' + texto + ' (' + cantidad + ')</td></tr>';
    }

function fila_vacia(texto, columnas)
    {
    return '<tr class="grupo_vacio"><td colspan="' + columnas + '">' + texto + '</td></tr>';
    }

// ===== PROVEEDORES =====
// Filtro de tipo (#078): "Fincas" (al abrir) o "Todos los proveedores" (suma
// los que no son finca, con su tipo en una etiqueta). Filtro Todas /
// Relacionadas (con al menos un nombre) / Sin relacionar, en los dos modos. En
// POR NOMBRE, la finca del nombre elegido se ve siempre (grupo RELACIONADA),
// aunque el filtro la ocultaria.
function pintar_fincas()
    {
    var texto = $("#id_busqueda_fincas").val().toUpperCase().trim();
    var filtro = $("#id_filtro_fincas").val();
    var proveedores = ($("#id_filtro_tipo_proveedores").val() == "TODOS") ? global_fincas.concat(global_otros) : global_fincas;
    var por_nombre = (global_modo == "NOMBRE");
    var nombre_elegido = (por_nombre && global_nombre_seleccionado >= 0) ? global_nombres[global_nombre_seleccionado] : null;
    var asignada = nombre_elegido ? nombre_elegido.CODIGOFINCA : 0;

    $("#id_ind_fincas_NOMBRE").html(flecha_orden("NOMBRE", global_orden_fincas, global_direccion_fincas));
    $("#id_ind_fincas_RUC").html(flecha_orden("RUC", global_orden_fincas, global_direccion_fincas));
    $("#id_ind_fincas_RELACIONADOS").html(flecha_orden("RELACIONADOS", global_orden_fincas, global_direccion_fincas));
    if(por_nombre)
        {
        if(nombre_elegido)
            $("#id_info_fincas").html("Asignando: <strong>" + escapar_html_dsft(nombre_elegido.NOMBRE) + "</strong>. Clic en una finca para asignarla.");
        else
            $("#id_info_fincas").html("Elija un nombre de la izquierda para asignarle su finca.");
        }
    else
        $("#id_info_fincas").html("Clic en una finca para elegirla.");

    var lista = [];
    for(var i=1; i<=proveedores.length; i++)
        {
        var finca = proveedores[i-1];
        var donde = (finca.NOMBRE + " " + finca.COMERCIAL + " " + finca.RUC).toUpperCase();
        if(texto != "" && donde.indexOf(texto) < 0)
            continue;
        var relacionados = parseInt(finca.RELACIONADOS) || 0;
        if(finca.CODIGO != asignada && ((filtro == "REL" && relacionados == 0) || (filtro == "SIN" && relacionados > 0)))
            continue;
        lista.push(finca);
        }
    var orden = function(a, b) { return comparar_por(global_orden_fincas, global_direccion_fincas, a, b); };
    lista.sort(orden);

    var html = "";
    if(nombre_elegido)
        {
        var relacionada = [];
        var sugeridas = [];
        var resto = [];
        for(var j=1; j<=lista.length; j++)
            {
            var f = lista[j-1];
            if(f.CODIGO == asignada)
                relacionada.push(f);
            else if(global_sugerencias_fincas[f.CODIGO])
                sugeridas.push(f);
            else
                resto.push(f);
            }
        // Sugeridas: primero las de RUC, despues las de NOMBRE; dentro, el orden elegido.
        sugeridas.sort(function(a, b)
            {
            var ta = (global_sugerencias_fincas[a.CODIGO] == "RUC") ? 0 : 1;
            var tb = (global_sugerencias_fincas[b.CODIGO] == "RUC") ? 0 : 1;
            if(ta != tb)
                return ta - tb;
            return orden(a, b);
            });
        html += titulo_grupo("RELACIONADA", relacionada.length, 3);
        html += filas_fincas(relacionada, false, "Este nombre no tiene finca");
        html += titulo_grupo("SUGERIDAS", sugeridas.length, 3);
        if(global_buscando_fincas)
            html += fila_vacia("Buscando sugerencias…", 3);
        else
            html += filas_fincas(sugeridas, true, "Sin sugerencias");
        html += titulo_grupo("RESTO", resto.length, 3);
        html += filas_fincas(resto, false, "Ninguna finca");
        }
    else
        {
        html += filas_fincas(lista, false, "Ninguna finca coincide con la búsqueda");
        }
    $("#id_tbody_fincas").html(html);
    }

function filas_fincas(lista, con_sugerencia, vacio)
    {
    if(lista.length == 0)
        return fila_vacia(vacio, 3);
    var por_nombre = (global_modo == "NOMBRE");
    var nombre_elegido = (por_nombre && global_nombre_seleccionado >= 0) ? global_nombres[global_nombre_seleccionado] : null;
    var html = "";
    for(var i=1; i<=lista.length; i++)
        {
        var f = lista[i-1];
        var codigo = parseInt(f.CODIGO);
        var clase = "fila_finca";
        var accion = "";
        var titulo = f.NOMBRE + ((f.COMERCIAL != "") ? " / " + f.COMERCIAL : "");
        var asignada = (nombre_elegido && nombre_elegido.CODIGOFINCA == codigo);
        if(por_nombre)
            {
            if(asignada)
                {
                // La relacionada no se quita con un clic en la fila: solo con el basurero.
                clase += " fila_finca_asignada";
                titulo += " (relacionada con este nombre)";
                }
            else if(nombre_elegido)
                {
                clase += " fila_elegible";
                accion = ' onclick="clic_finca_asignar(' + codigo + ');"';
                titulo += " (clic para asignarla)";
                }
            }
        else
            {
            clase += " fila_elegible" + ((codigo == global_finca_seleccionada) ? " fila_finca_seleccionada" : "");
            accion = ' onclick="seleccionar_finca(' + codigo + ');"';
            }
        html += '<tr class="' + clase + '" id="id_finca_' + codigo + '"' + accion + ' title="' + escapar_html_dsft(titulo) + '">';
        html += '<td>';
        if(asignada)
            html += '<span class="boton_basurero" id="id_quitar_finca_' + codigo + '" title="Quitar la relación" onclick="preguntar_quitar(' + codigo + ');"><i class="icon-remove"></i></span>'
                + '<span class="marca_asignada">&#10003;</span>';
        html += '<strong>' + escapar_html_dsft(f.NOMBRE) + '</strong>';
        if(f.TIPO)
            html += '<span class="etiqueta_tipo" title="En el catálogo está como ' + escapar_html_dsft(f.TIPO) + ', no como finca">' + escapar_html_dsft(f.TIPO) + '</span>';
        if(con_sugerencia)
            html += etiqueta_sugerencia(global_sugerencias_fincas[codigo], global_titulos_fincas[codigo]);
        if(f.COMERCIAL != "" && f.COMERCIAL.toUpperCase() != f.NOMBRE.toUpperCase())
            html += '<div class="texto_comercial">' + escapar_html_dsft(f.COMERCIAL) + '</div>';
        html += '</td>';
        html += '<td class="td_centro">' + escapar_html_dsft(f.RUC) + '</td>';
        html += '<td class="td_centro"' + ((f.RELACIONADOS > 0) ? '' : ' style="color: #bdbdbd;"') + '>' + parseInt(f.RELACIONADOS) + '</td>';
        html += '</tr>';
        }
    return html;
    }

// ===== NOMBRES EN FACTURAS =====
// Filtro Sin relacionar / Relacionadas / Todas. En POR FINCA, con "Sin
// relacionar" siguen visibles los nombres de la finca elegida (RELACIONADAS).
function nombre_pasa_filtros(n, texto, filtro, finca)
    {
    if(texto != "" && (n.NOMBRE + " " + n.RUC).toUpperCase().indexOf(texto) < 0)
        return false;
    if(filtro == "SIN" && n.CODIGOFINCA > 0 && n.CODIGOFINCA != finca)
        return false;
    if(filtro == "REL" && n.CODIGOFINCA == 0)
        return false;
    return true;
    }

// Indices de los nombres que se ven en POR NOMBRE, en el orden de la pantalla.
function nombres_visibles_por_nombre()
    {
    var texto = $("#id_busqueda_nombres").val().toUpperCase().trim();
    var filtro = $("#id_filtro_nombres").val();
    var lista = [];
    for(var i=1; i<=global_nombres.length; i++)
        {
        if(nombre_pasa_filtros(global_nombres[i-1], texto, filtro, 0))
            lista.push(i - 1);
        }
    lista.sort(function(x, y) { return comparar_por(global_orden_nombres, global_direccion_nombres, global_nombres[x], global_nombres[y]); });
    return lista;
    }

function encabezado_nombres(con_casilla, con_finca)
    {
    var cols = (con_casilla ? '<col style="width: 34px;" />' : '') + '<col /><col style="width: 110px;" /><col style="width: 78px;" />'
        + (con_finca ? '<col style="width: 30%;" />' : '');
    $("#id_cols_nombres").html(cols);
    var html = '<tr>' + (con_casilla ? '<th></th>' : '')
        + '<th class="th_orden" onclick="ordenar_nombres(\'NOMBRE\');">NOMBRE LEÍDO' + flecha_orden("NOMBRE", global_orden_nombres, global_direccion_nombres) + '</th>'
        + '<th class="th_orden" onclick="ordenar_nombres(\'RUC\');">RUC' + flecha_orden("RUC", global_orden_nombres, global_direccion_nombres) + '</th>'
        + '<th class="th_orden" onclick="ordenar_nombres(\'FACTURAS\');">FACTURAS' + flecha_orden("FACTURAS", global_orden_nombres, global_direccion_nombres) + '</th>'
        + (con_finca ? '<th>FINCA</th>' : '') + '</tr>';
    $("#id_thead_nombres").html(html);
    }

function pintar_nombres()
    {
    if(global_modo == "NOMBRE")
        pintar_nombres_por_nombre();
    else
        pintar_nombres_por_finca();
    }

// POR NOMBRE: un clic en un nombre lo elige; a la derecha, sus fincas.
function pintar_nombres_por_nombre()
    {
    encabezado_nombres(false, true);
    $("#id_info_nombres").html("Clic en un nombre para elegirlo.");
    var lista = nombres_visibles_por_nombre();
    var html = "";
    for(var i=1; i<=lista.length; i++)
        {
        var indice = lista[i-1];
        var n = global_nombres[indice];
        var finca = (n.CODIGOFINCA > 0) ? finca_por_codigo(n.CODIGOFINCA) : null;
        var clase = "fila_nombre fila_elegible" + ((indice == global_nombre_seleccionado) ? " fila_nombre_seleccionado" : "");
        html += '<tr class="' + clase + '" id="id_nombre_' + indice + '" onclick="seleccionar_nombre(' + indice + ');">';
        html += '<td title="' + escapar_html_dsft(n.NOMBRE) + '">' + escapar_html_dsft(n.NOMBRE) + '</td>';
        html += '<td class="td_centro" title="' + escapar_html_dsft(n.RUCSLEIDOS) + '">' + escapar_html_dsft(n.RUC) + '</td>';
        html += '<td class="td_derecha">' + parseInt(n.FACTURAS) + '</td>';
        html += '<td title="' + escapar_html_dsft(finca ? finca.NOMBRE : "") + '">' + escapar_html_dsft(finca ? finca.NOMBRE : "") + '</td>';
        html += '</tr>';
        }
    if(lista.length == 0)
        html = fila_vacia("Ningún nombre coincide con la búsqueda y el filtro", 4);
    $("#id_tbody_nombres").html(html);
    }

// POR FINCA: casillas y grupos RELACIONADAS / SUGERIDAS / RESTO de la finca elegida.
function fila_nombre_casilla(indice, sugerencia)
    {
    var n = global_nombres[indice];
    var hay_finca = (global_finca_seleccionada > 0);
    var marcado = (hay_finca && n.CODIGOFINCA == global_finca_seleccionada);
    var html = '<tr class="fila_nombre" id="id_nombre_' + indice + '">';
    html += '<td class="td_centro"><input type="checkbox" class="casilla_nombre" data-indice="' + indice + '"'
        + (marcado ? ' checked' : '') + (hay_finca ? '' : ' disabled') + ' /></td>';
    html += '<td title="' + escapar_html_dsft(n.NOMBRE) + '">' + escapar_html_dsft(n.NOMBRE);
    html += etiqueta_sugerencia(sugerencia, global_titulos_sugerencia[n.NOMBRE]);
    if(n.CODIGOFINCA > 0 && n.CODIGOFINCA != global_finca_seleccionada)
        {
        var otra = finca_por_codigo(n.CODIGOFINCA);
        html += '<span class="con_otra">(con ' + escapar_html_dsft(otra ? otra.NOMBRE : "otra finca") + ')</span>';
        }
    html += '</td>';
    html += '<td class="td_centro" title="' + escapar_html_dsft(n.RUCSLEIDOS) + '">' + escapar_html_dsft(n.RUC) + '</td>';
    html += '<td class="td_derecha">' + parseInt(n.FACTURAS) + '</td>';
    html += '</tr>';
    return html;
    }

function filas_nombres_casilla(indices, sugerencias, vacio)
    {
    if(indices.length == 0)
        return fila_vacia(vacio, 4);
    var html = "";
    for(var i=1; i<=indices.length; i++)
        html += fila_nombre_casilla(indices[i-1], sugerencias ? global_sugerencias[global_nombres[indices[i-1]].NOMBRE] : "");
    return html;
    }

function pintar_nombres_por_finca()
    {
    encabezado_nombres(true, false);
    var texto = $("#id_busqueda_nombres").val().toUpperCase().trim();
    var filtro = $("#id_filtro_nombres").val();
    var finca = global_finca_seleccionada;

    var elegida = proveedor_por_codigo(finca);
    if(elegida)
        $("#id_info_nombres").html("Relacionando con: <strong>" + escapar_html_dsft(elegida.NOMBRE) + "</strong>");
    else
        $("#id_info_nombres").html("Elija una finca de la izquierda para relacionar nombres.");

    var relacionadas = [];
    var sugeridas = [];
    var resto = [];
    for(var i=1; i<=global_nombres.length; i++)
        {
        var n = global_nombres[i-1];
        if(!nombre_pasa_filtros(n, texto, filtro, finca))
            continue;
        if(finca > 0 && n.CODIGOFINCA == finca)
            relacionadas.push(i - 1);
        else if(finca > 0 && n.CODIGOFINCA == 0 && global_sugerencias[n.NOMBRE])
            sugeridas.push(i - 1);
        else
            resto.push(i - 1);
        }

    var orden = function(x, y) { return comparar_por(global_orden_nombres, global_direccion_nombres, global_nombres[x], global_nombres[y]); };
    relacionadas.sort(orden);
    resto.sort(orden);
    // Sugeridas: primero las de RUC, despues las de NOMBRE; dentro, el orden elegido.
    sugeridas.sort(function(x, y)
        {
        var tx = (global_sugerencias[global_nombres[x].NOMBRE] == "RUC") ? 0 : 1;
        var ty = (global_sugerencias[global_nombres[y].NOMBRE] == "RUC") ? 0 : 1;
        if(tx != ty)
            return tx - ty;
        return orden(x, y);
        });

    var html = "";
    if(finca > 0)
        {
        html += titulo_grupo("RELACIONADAS", relacionadas.length, 4);
        html += filas_nombres_casilla(relacionadas, false, "Ningún nombre relacionado con esta finca");
        html += titulo_grupo("SUGERIDAS", sugeridas.length, 4);
        if(global_buscando_sugerencias)
            html += fila_vacia("Buscando sugerencias…", 4);
        else
            html += filas_nombres_casilla(sugeridas, true, "Sin sugerencias");
        html += titulo_grupo("RESTO", resto.length, 4);
        html += filas_nombres_casilla(resto, false, "Ningún nombre");
        }
    else
        {
        html += filas_nombres_casilla(resto, false, "Ningún nombre coincide con la búsqueda y el filtro");
        }
    $("#id_tbody_nombres").html(html);
    }

// ===== ELEGIR =====
// POR FINCA: clic en una finca la elige y a la derecha aparecen sus grupos.
function seleccionar_finca(codigo)
    {
    codigo = parseInt(codigo) || 0;
    if(codigo <= 0 || codigo == global_finca_seleccionada)
        return;
    global_finca_seleccionada = codigo;
    global_sugerencias = {};
    global_titulos_sugerencia = {};
    pintar_fincas();
    pintar_nombres();
    cargar_sugerencias(codigo);
    }

function cargar_sugerencias(codigo)
    {
    // Las sugerencias son solo de fincas (#078): un proveedor que no es finca
    // no tiene.
    if(!es_finca(codigo))
        {
        global_buscando_sugerencias = false;
        pintar_nombres();
        return;
        }
    global_buscando_sugerencias = true;
    pintar_nombres();
    var url = "funciones_ajax.php?funcion=sugerencias_nombres_finca_dsft&parametro1=" + codigo;
    $.get(url, function(data)
        {
        // Si mientras tanto eligieron otra finca, esta respuesta ya no sirve.
        if(codigo != global_finca_seleccionada)
            return;
        global_buscando_sugerencias = false;
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = null;
            }
        if(!datos || datos.ERROR)
            {
            pintar_nombres();
            messageBox(escapar_html_dsft((datos && datos.ERROR) ? datos.ERROR : "No se pudieron buscar las sugerencias"));
            return;
            }
        global_sugerencias = datos.SUGERENCIAS || {};
        global_titulos_sugerencia = datos.TITULOS || {};
        pintar_nombres();
        }).fail(function()
        {
        if(codigo != global_finca_seleccionada)
            return;
        global_buscando_sugerencias = false;
        pintar_nombres();
        messageBox("No se pudieron buscar las sugerencias");
        });
    }

// POR NOMBRE: clic en un nombre lo elige y a la derecha aparecen sus fincas.
function seleccionar_nombre(indice)
    {
    indice = parseInt(indice);
    if(isNaN(indice) || indice < 0 || indice >= global_nombres.length)
        indice = -1;
    if(indice == global_nombre_seleccionado)
        return;
    global_nombre_seleccionado = indice;
    global_sugerencias_fincas = {};
    global_titulos_fincas = {};
    pintar_nombres();
    pintar_fincas();
    if(indice >= 0)
        cargar_sugerencias_fincas(indice);
    }

function cargar_sugerencias_fincas(indice)
    {
    global_buscando_fincas = true;
    pintar_fincas();
    var url = "funciones_ajax.php?funcion=sugerencias_fincas_nombre_dsft&parametro2=" + encodeURIComponent(global_nombres[indice].NOMBRE);
    $.get(url, function(data)
        {
        if(indice != global_nombre_seleccionado)
            return;
        global_buscando_fincas = false;
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = null;
            }
        if(!datos || datos.ERROR)
            {
            pintar_fincas();
            messageBox(escapar_html_dsft((datos && datos.ERROR) ? datos.ERROR : "No se pudieron buscar las sugerencias"));
            return;
            }
        global_sugerencias_fincas = datos.SUGERENCIAS || {};
        global_titulos_fincas = datos.TITULOS || {};
        pintar_fincas();
        }).fail(function()
        {
        if(indice != global_nombre_seleccionado)
            return;
        global_buscando_fincas = false;
        pintar_fincas();
        messageBox("No se pudieron buscar las sugerencias");
        });
    }

// POR NOMBRE: clic en una finca. Si el nombre ya tenia otra, pregunta SI / NO;
// si no tenia, la asigna al instante. La suya no hace nada: la relacion se quita
// solo con el basurero (preguntar_quitar).
function clic_finca_asignar(codigo)
    {
    var indice = global_nombre_seleccionado;
    if(indice < 0)
        return;
    var nombre = global_nombres[indice];
    codigo = parseInt(codigo) || 0;
    if(codigo <= 0)
        return;
    if(nombre.CODIGOFINCA == codigo)
        return;
    // No es finca (#078): primero se pregunta si se cambia a finca; si el
    // nombre ya tenia otra, la pregunta de siempre viene despues (OTRA|).
    if(!es_finca(codigo))
        {
        preguntar_pasar_a_finca(indice, codigo);
        return;
        }
    if(nombre.CODIGOFINCA > 0)
        {
        preguntar_cambio(indice, nombre.CODIGOFINCA, codigo);
        return;
        }
    relacionar_nombre(indice, codigo, 0);
    }

// POR NOMBRE: despues de asignar, queda elegido el nombre que seguia en la
// lista. Con el filtro Sin relacionar el asignado sale de la lista (y los que
// tienen su misma clave, que se asignaron con el), asi que se busca el primero
// de los que seguian que todavia se ve.
function elegir_siguiente_nombre(antes, indice)
    {
    var despues = nombres_visibles_por_nombre();
    var posicion = antes.indexOf(indice);
    var siguiente = -1;
    for(var i=posicion+2; i<=antes.length; i++)
        {
        if(despues.indexOf(antes[i-1]) >= 0)
            {
            siguiente = antes[i-1];
            break;
            }
        }
    global_nombre_seleccionado = -1;
    if(siguiente < 0)
        {
        // Era el ultimo de la lista: no queda ninguno elegido.
        global_sugerencias_fincas = {};
        global_titulos_fincas = {};
        pintar_nombres();
        pintar_fincas();
        return;
        }
    seleccionar_nombre(siguiente);
    var fila = $("#id_nombre_" + siguiente);
    if(fila.length > 0)
        fila[0].scrollIntoView({block: "nearest"});
    }

// ===== MARCAR Y DESMARCAR (POR FINCA) =====
// Marcar guarda al instante; si el nombre ya esta con otra finca, pregunta
// SI / NO antes. Desmarcar quita la relacion sin preguntar.
$(document).on("change", ".casilla_nombre", function()
    {
    var indice = parseInt($(this).attr("data-indice"));
    var nombre = global_nombres[indice];
    var finca = global_finca_seleccionada;
    if(!nombre || finca <= 0)
        {
        this.checked = false;
        return;
        }
    $(this).prop("disabled", true);
    if(this.checked && !es_finca(finca))
        {
        // No es finca (#078): SI / NO antes; la casilla se marca al relacionar.
        this.checked = false;
        $(this).prop("disabled", false);
        preguntar_pasar_a_finca(indice, finca);
        return;
        }
    if(this.checked)
        {
        if(nombre.CODIGOFINCA > 0 && nombre.CODIGOFINCA != finca)
            {
            this.checked = false;
            $(this).prop("disabled", false);
            preguntar_cambio(indice, nombre.CODIGOFINCA, finca);
            return;
            }
        relacionar_nombre(indice, finca, 0);
        }
    else
        {
        quitar_nombre(indice, finca);
        }
    });

// Actualiza los datos en memoria: la relacion del nombre y el # de cada finca.
// Los nombres con la misma CLAVE (escritos distinto, como "VALLEVERDE-FARMS
// S.A.S." y "VALLEVERDE FARMS S.A.S.") son una sola relacion: cambian juntos y
// cuentan una sola vez en el # de la finca.
function cambiar_relacion_local(indice, nueva)
    {
    var nombre = global_nombres[indice];
    var anterior = proveedor_por_codigo(nombre.CODIGOFINCA);
    if(nombre.CODIGOFINCA > 0 && anterior)
        anterior.RELACIONADOS = Math.max(0, (parseInt(anterior.RELACIONADOS) || 0) - 1);
    var clave = nombre.CLAVE;
    for(var i=1; i<=global_nombres.length; i++)
        {
        if(global_nombres[i-1].CLAVE == clave)
            global_nombres[i-1].CODIGOFINCA = nueva;
        }
    var nueva_finca = proveedor_por_codigo(nueva);
    if(nueva > 0 && nueva_finca)
        nueva_finca.RELACIONADOS = (parseInt(nueva_finca.RELACIONADOS) || 0) + 1;
    }

// pasar_a_finca = 1 (#078): el proveedor no es finca y ya se dijo SI a
// cambiarlo; el servidor lo cambia y relaciona en una sola transaccion.
function relacionar_nombre(indice, finca, confirmar, pasar_a_finca)
    {
    var nombre = global_nombres[indice];
    var url = "funciones_ajax.php?funcion=relacionar_nombre_finca_dsft"
        + "&parametro1=" + finca
        + "&parametro2=" + encodeURIComponent(nombre.NOMBRE)
        + "&parametro3=" + (confirmar ? 1 : 0)
        + "&parametro4=" + (pasar_a_finca ? 1 : 0);
    $.get(url, function(data)
        {
        var respuesta = String(data).trim();
        if(respuesta == "OK")
            {
            // POR NOMBRE: la lista de antes del cambio, para elegir el siguiente.
            var antes = (global_modo == "NOMBRE" && indice == global_nombre_seleccionado) ? nombres_visibles_por_nombre() : null;
            var paso_a_finca = !es_finca(finca);
            if(paso_a_finca)
                pasar_proveedor_a_fincas(finca);
            cambiar_relacion_local(indice, finca);
            pintar_todo();
            // POR FINCA con ese proveedor elegido: ahora es finca y tiene sugerencias.
            if(paso_a_finca && global_modo == "FINCA" && global_finca_seleccionada == finca)
                cargar_sugerencias(finca);
            if(antes)
                elegir_siguiente_nombre(antes, indice);
            return;
            }
        if(respuesta.substring(0, 5) == "OTRA|")
            {
            // Otra persona lo relaciono con otra finca: se muestra como esta y se pregunta.
            var actual = parseInt(respuesta.substring(5)) || 0;
            if(actual != nombre.CODIGOFINCA)
                cambiar_relacion_local(indice, actual);
            pintar_todo();
            preguntar_cambio(indice, actual, finca, pasar_a_finca);
            return;
            }
        pintar_todo();
        messageBox(escapar_html_dsft(respuesta));
        }).fail(function()
        {
        pintar_todo();
        messageBox("No se pudo guardar la relación");
        });
    }

function quitar_nombre(indice, finca)
    {
    var nombre = global_nombres[indice];
    var url = "funciones_ajax.php?funcion=quitar_nombre_finca_dsft"
        + "&parametro1=" + finca
        + "&parametro2=" + encodeURIComponent(nombre.NOMBRE);
    $.get(url, function(data)
        {
        var respuesta = String(data).trim();
        if(respuesta == "OK")
            {
            cambiar_relacion_local(indice, 0);
            pintar_todo();
            return;
            }
        pintar_todo();
        messageBox(escapar_html_dsft(respuesta));
        }).fail(function()
        {
        pintar_todo();
        messageBox("No se pudo quitar la relación");
        });
    }

// SI / NO para pasar un nombre de una finca a otra. pasar_a_finca: se sigue
// mandando si la nueva no es finca y ya se dijo SI a cambiarla (#078).
function preguntar_cambio(indice, finca_actual, finca_nueva, pasar_a_finca)
    {
    var actual = proveedor_por_codigo(finca_actual);
    var nueva = proveedor_por_codigo(finca_nueva);
    $("#id_dialog_confirmar").html("<p>Este nombre está relacionado con <strong>"
        + escapar_html_dsft(actual ? actual.NOMBRE : "otra finca") + "</strong>. ¿Lo cambias a <strong>"
        + escapar_html_dsft(nueva ? nueva.NOMBRE : "esta finca") + "</strong>?</p>"
        + "<p style=\"color: #8a8a8a;\">" + escapar_html_dsft(global_nombres[indice].NOMBRE) + "</p>");
    $("#id_dialog_confirmar").dialog(
        {
        modal: true,
        width: 440,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "SI",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    relacionar_nombre(indice, finca_nueva, 1, pasar_a_finca);
                    }
                },
                {
                text: "NO",
                class: 'cancelButton',
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }

// Relacionar un nombre con un proveedor que no es finca (#078), en los dos
// modos: SI / NO con el texto del servidor ("<proveedor> está como CARGUERA.
// ¿Cambiarla a FINCA DE FLOR y relacionar el nombre?", con el aviso si es la
// agencia de consolidados). SI: el servidor lo cambia a finca y relaciona en
// una sola transaccion; si el nombre ya tenia otra finca, sigue la pregunta de
// siempre. NO: no cambia nada.
function preguntar_pasar_a_finca(indice, codigo)
    {
    var nombre = global_nombres[indice];
    if(!nombre || codigo <= 0)
        return;
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=pregunta_pasar_a_finca_dsft"
        + "&parametro1=" + codigo
        + "&parametro2=" + encodeURIComponent(nombre.NOMBRE);
    $.get(url, function(data)
        {
        $("#id_espera").hide();
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = null;
            }
        if(!datos || datos.ERROR)
            {
            pintar_todo();
            messageBox(escapar_html_dsft((datos && datos.ERROR) ? datos.ERROR : "No se pudo leer el proveedor"));
            return;
            }
        // Otra persona ya la paso a finca: se relaciona como cualquier finca.
        if(datos.ESFINCA)
            {
            relacionar_nombre(indice, codigo, 0, 1);
            return;
            }
        $("#id_dialog_tipo").html(datos.PREGUNTA);
        $("#id_dialog_tipo").dialog(
            {
            modal: true,
            width: 460,
            dialogClass: 'myTitleClass',
            buttons:
                [
                    {
                    text: "SI",
                    class: 'cancelButton',
                    click: function()
                        {
                        $(this).dialog("close");
                        relacionar_nombre(indice, codigo, 0, 1);
                        }
                    },
                    {
                    text: "NO",
                    class: 'cancelButton',
                    click: function() { $(this).dialog("close"); }
                    }
                ]
            });
        }).fail(function()
        {
        $("#id_espera").hide();
        messageBox("No se pudo leer el proveedor");
        });
    }

// POR NOMBRE: basurero de la finca RELACIONADA. SI / NO antes de quitar la
// relacion; despues el nombre sigue elegido.
function preguntar_quitar(codigo)
    {
    var indice = global_nombre_seleccionado;
    codigo = parseInt(codigo) || 0;
    if(indice < 0 || codigo <= 0 || global_nombres[indice].CODIGOFINCA != codigo)
        return;
    var finca = proveedor_por_codigo(codigo);
    $("#id_dialog_quitar").html("<p>¿Quitar la relación de <strong>"
        + escapar_html_dsft(global_nombres[indice].NOMBRE) + "</strong> con <strong>"
        + escapar_html_dsft(finca ? finca.NOMBRE : "esta finca") + "</strong>?</p>");
    $("#id_dialog_quitar").dialog(
        {
        modal: true,
        width: 440,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "SI",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    quitar_nombre(indice, codigo);
                    }
                },
                {
                text: "NO",
                class: 'cancelButton',
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }
</script>
</head>
<body class="metro">
    <header class="bg-dark" data-load="barra_navegacion.php"></header>

    <div class="contenedor_consola">
        <!-- Titulo, modo, ayuda y contador -->
        <div style="margin: 10px 0 6px 0; display: flex; align-items: center; gap: 14px;">
            <span style="font-size: 15px;"><strong><i class="icon-tree-view fg-darkRed"></i> NOMBRES DE FINCAS</strong>
                <i class="icon-help fg-darkRed" id="id_boton_ayuda" style="cursor: pointer; margin-left: 6px;" title="Cómo usar esta consola"
                    onclick="abrir_ayuda_dsft('id_ayuda_fincas_nombres', 'Cómo relacionar los nombres de fincas');"></i>
            </span>
            <span id="id_texto_modo" class="texto_modo">POR NOMBRE</span>
            <span id="id_contador" style="font-size: 13px; color: #88010e; font-weight: bold;"></span>
        </div>

        <!-- Los dos paneles y el boton que los intercambia. El orden en pantalla
             lo pone pintar_modo() con la propiedad order. -->
        <div style="display: flex; flex-direction: row; align-items: stretch; gap: 8px;">

            <!-- ===== NOMBRES EN FACTURAS ===== -->
            <div id="id_panel_nombres" class="aida panel_lista" style="order: 1;">
                <div class="ribbed-crimson" style="height: 2px;"></div>
                <span><center><strong>NOMBRES EN FACTURAS</strong></center></span>
                <div class="barra_panel">
                    <i class="icon-search" style="color: #88010e; vertical-align: middle;"></i>
                    <input type="text" id="id_busqueda_nombres" autocomplete="off" class="input_pequeno" style="width: 230px; display: inline-block; vertical-align: middle;"
                        placeholder="Nombre o RUC" onkeyup="pintar_nombres();" />
                    <select id="id_filtro_nombres" class="select_filtro" onchange="pintar_nombres();" title="Qué nombres mostrar">
                        <option value="SIN" selected>Sin relacionar</option>
                        <option value="REL">Relacionadas</option>
                        <option value="TODAS">Todas</option>
                    </select>
                    <div id="id_info_nombres" class="info_panel"></div>
                </div>
                <div class="cuerpo_panel">
                    <table class="grid_nombres">
                        <colgroup id="id_cols_nombres"></colgroup>
                        <thead id="id_thead_nombres"></thead>
                        <tbody id="id_tbody_nombres"></tbody>
                    </table>
                </div>
            </div>

            <div class="columna_modo" style="order: 2;">
                <button type="button" id="id_boton_modo" class="boton_modo" onclick="cambiar_modo();">&#8644;</button>
            </div>

            <!-- ===== PROVEEDORES (fincas o todos, #078) ===== -->
            <div id="id_panel_fincas" class="aida panel_lista" style="order: 3;">
                <div class="ribbed-crimson" style="height: 2px;"></div>
                <span><center><strong>PROVEEDORES</strong></center></span>
                <div class="barra_panel">
                    <i class="icon-search" style="color: #88010e; vertical-align: middle;"></i>
                    <input type="text" id="id_busqueda_fincas" autocomplete="off" class="input_pequeno" style="width: 230px; display: inline-block; vertical-align: middle;"
                        placeholder="Nombre, comercial o RUC" onkeyup="pintar_fincas();" />
                    <select id="id_filtro_tipo_proveedores" class="select_filtro" onchange="pintar_fincas();" title="Qué proveedores mostrar">
                        <option value="FINCAS" selected>Fincas</option>
                        <option value="TODOS">Todos los proveedores</option>
                    </select>
                    <select id="id_filtro_fincas" class="select_filtro" onchange="pintar_fincas();" title="Qué fincas mostrar">
                        <option value="TODAS" selected>Todas</option>
                        <option value="REL">Relacionadas</option>
                        <option value="SIN">Sin relacionar</option>
                    </select>
                    <div id="id_info_fincas" class="info_panel"></div>
                </div>
                <div class="cuerpo_panel">
                    <table class="grid_nombres">
                        <colgroup>
                            <col />
                            <col style="width: 110px;" />
                            <col style="width: 44px;" />
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="th_orden" onclick="ordenar_fincas('NOMBRE');">NOMBRE<span id="id_ind_fincas_NOMBRE"></span></th>
                                <th class="th_orden" onclick="ordenar_fincas('RUC');">RUC<span id="id_ind_fincas_RUC"></span></th>
                                <th class="th_orden" onclick="ordenar_fincas('RELACIONADOS');" title="Nombres relacionados">#<span id="id_ind_fincas_RELACIONADOS"></span></th>
                            </tr>
                        </thead>
                        <tbody id="id_tbody_fincas"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div id="dialog" title="Alerta"></div>
    <div id="id_dialog_confirmar" title="Cambiar de finca"></div>
    <div id="id_dialog_quitar" title="Quitar la relación"></div>
    <div id="id_dialog_tipo" title="Cambiar a finca"></div>
    <div id="id_espera"><strong><i class="icon-clock fg-white"></i></strong></div>

    <!-- ===== AYUDA (boton "?") =====
         La abre abrir_ayuda_dsft() de js_comun_dsft.js. Si cambia la consola,
         actualizar este texto. -->
    <div id="id_ayuda_fincas_nombres" class="ayuda_consola" style="display: none;">
        <div class="ayuda_titulo">Para qué sirve</div>
        <ul>
            <li>La IA lee el nombre de la finca tal como viene en cada factura, y a veces lo escribe distinto. Aquí se relaciona, una sola vez, cada nombre leído con su finca del sistema. Un nombre tiene una sola finca; una finca puede tener varios nombres.</li>
        </ul>
        <div class="ayuda_titulo">Dos modos (botón &#8644;)</div>
        <ul>
            <li>El botón &#8644; entre los dos listados los intercambia y cambia el modo. Las búsquedas, los filtros y el orden de cada listado se conservan.</li>
            <li><strong>POR NOMBRE</strong> (al abrir): nombres a la izquierda, fincas a la derecha. Para ir nombre por nombre.</li>
            <li><strong>POR FINCA</strong>: fincas a la izquierda, nombres a la derecha. Para juntar de una vez todos los nombres de una finca.</li>
        </ul>
        <div class="ayuda_titulo">POR NOMBRE</div>
        <ul>
            <li>Haga clic en un nombre de la izquierda. A la derecha aparecen las fincas: <strong>RELACIONADA</strong> (la suya, con &#10003;), <strong>SUGERIDAS</strong> y el <strong>RESTO</strong>.</li>
            <li>Un clic en una finca se la asigna al instante y queda elegido el nombre siguiente. Si el nombre ya tenía otra finca, se pregunta antes.</li>
            <li>Para quitar la relación, use el basurero (<i class="icon-remove" style="color: #c62828;"></i>) de la finca RELACIONADA; se pregunta antes y el nombre sigue elegido.</li>
        </ul>
        <div class="ayuda_titulo">POR FINCA</div>
        <ul>
            <li>Haga clic en una finca de la izquierda. A la derecha aparecen sus nombres <strong>RELACIONADAS</strong>, las <strong>SUGERIDAS</strong> y el <strong>RESTO</strong>.</li>
            <li>Marque la casilla de un nombre para relacionarlo: se guarda al instante. Desmarque para quitar la relación. Si el nombre ya está con otra finca (se ve "(con ...)"), se pregunta antes.</li>
        </ul>
        <div class="ayuda_titulo">Sugerencias y listados</div>
        <ul>
            <li>Sugeridas <strong>RUC</strong>: el RUC de la finca está en al menos la mitad de las facturas de ese nombre (al pasar el mouse se ve en cuántas). Sugeridas <strong>NOMBRE</strong>: el nombre se parece al de la finca. Revíselas antes de asignar.</li>
            <li>Nombres: filtro <strong>Sin relacionar</strong> (al abrir), <strong>Relacionadas</strong> o <strong>Todas</strong>. En POR FINCA, con "Sin relacionar" se siguen viendo los nombres de la finca elegida.</li>
            <li>Proveedores: filtro <strong>Fincas</strong> (al abrir) o <strong>Todos los proveedores</strong>, y filtro <strong>Todas</strong> (al abrir), <strong>Relacionadas</strong> (con al menos un nombre) o <strong>Sin relacionar</strong>.</li>
            <li>Los buscadores filtran al instante. Clic en el encabezado de una columna para ordenar; la flecha (&#9650; o &#9660;) indica el orden.</li>
            <li># = cuántos nombres tiene relacionados cada finca. Arriba, cuántos nombres y cuántas facturas ya quedaron relacionados.</li>
            <li>El RUC de un nombre se muestra solo si está en al menos la mitad de sus facturas. Al pasar el mouse sobre esa columna se ven todos los RUC leídos en sus facturas.</li>
        </ul>
        <div class="ayuda_titulo">Proveedores que no son finca</div>
        <ul>
            <li>Si una finca no aparece, puede estar en el catálogo con otro tipo (por ejemplo CARGUERA). Elija <strong>Todos los proveedores</strong>: los que no son finca muestran su tipo en una etiqueta naranja (<span class="etiqueta_tipo" style="margin-left: 0;">CARGUERA</span>).</li>
            <li>Al relacionar un nombre con uno de ellos, en cualquiera de los dos modos, se pregunta si se cambia a finca. <strong>SI</strong>: pasa a finca y queda relacionado, todo junto; desde ahí aparece con el filtro "Fincas". <strong>NO</strong>: no cambia nada.</li>
            <li>Si ese proveedor es la agencia de consolidados, la pregunta lo avisa: en esos consolidados ya no va a aparecer en el selector de AGENCIA.</li>
            <li>Las sugerencias son solo de fincas: un proveedor que no es finca nunca aparece como sugerido.</li>
        </ul>
    </div>
</body>
</html>
