<?php
include("variables_globales.php");
include("funciones.php"); 
include("valida_sesion.php");
// #093: ENTRADA A LA HOJA. Sin el permiso de esta hoja (59) vuelve a
// home.php, como las hojas de siempre. Antes solo se ocultaba en el menu.
// Para volver atras: restaurar este archivo desde respaldos_093.
verifica_permisos_url("consola_gestion_correos_facturas.php", $_SESSION['s_codigo']);
// CHEQUEO PERMISOS        
$permiso[] = NULL;       
consulta_permisos($_SESSION['s_codigo'], $permiso);
$usuario_web = $_SESSION['s_codigo'];

// ===== SOLO GUI / MAQUETA - sin consultas de negocio, sin AJAX funcional todavia =====
// Los catalogos de FINCA y CONSOLIDADO, el listado real y el grabado se haran en la fase de funcionalidad.
$fecha_hoy      = date("Y-m-d");
$fecha_hora_hoy = date("Y-m-d H:i:s");
// Titulo de la pestana: css_v4.php lo define recien despues del <title>.
$titulo_hoja    = "DIVASOFT";

// Las opciones del selector de consolidado ya NO se arman aca: las trae por
// AJAX opciones_consolidado_filtro_dsft, atadas al rango del calendario. Es la
// unica fuente, y por eso esta pagina ya no abre conexion a la base al cargar.
?>
<!DOCTYPE html>
<html> 
<head>
<meta charset="UTF-8" /> 
<meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1.0">
<title><?php echo $titulo_hoja;?> - Correos / Facturas</title>
<?php include("css_v4.php"); ?>
<script language="javascript" src="controles_especiales.js"></script>
<script type="text/javascript" src="js/jquery.mask.min.js"></script>
<!-- Select2 -->
<link href="css/select2.min.css" rel="stylesheet" />
<script src="js/select2.min.js"></script>
<!-- JS compartido: aviso breve y selector de guias (asignar y transferir). -->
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

/* ===== Grid de correos (cada correo = 2 filas: datos + asunto) ===== */
.grid_correos {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    table-layout: fixed;
    }
.grid_correos thead {
    background-color: rgb(154, 22, 22);
    color: white;
    position: sticky;
    top: 0;
    z-index: 5;
    }
.grid_correos thead th {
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
.grid_correos tbody td {
    font-size: 11px;
    padding: 5px 5px;
    border: none !important;
    border-bottom: 1px solid #e8e8e8 !important;
    background-color: #ffffff;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    }
.grid_correos tbody .grupo_correo:nth-child(even) td {
    background-color: #f9f9f9;
    }
.grid_correos tbody .td_centro {
    text-align: center;
    }
.grid_correos tbody .td_opc {
    text-align: center;
    white-space: nowrap;
    }
.grid_correos tbody .td_opc a {
    margin: 0 3px;
    text-decoration: none;
    font-size: 14px;
    }
/* Segunda fila de cada correo: el asunto ocupando todo el ancho */
.grid_correos tbody .fila_asunto td {
    font-size: 11px;
    font-style: italic;
    color: #555;
    padding: 4px 8px 8px 22px;
    border-bottom: 1px solid #d8d8d8 !important;
    white-space: normal;
    overflow: hidden;
    text-overflow: ellipsis;
    }
.grid_correos tbody .fila_asunto td .etiqueta_asunto {
    font-style: normal;
    font-weight: bold;
    color: #88010e;
    margin-right: 6px;
    }
.grid_correos tbody .grupo_correo {
    cursor: pointer;
    transition: background-color 0.15s ease;
    }
.grid_correos tbody .grupo_correo:hover td {
    background-color: rgba(255, 240, 240, 0.95) !important;
    }
.grid_correos tbody .grupo_correo_seleccionado td {
    background-color: #ffe8e8 !important;
    color: #88010e !important;
    }
.grid_correos tbody .grupo_correo_seleccionado td:first-child {
    box-shadow: inset 4px 0 0 #88010e !important;
    }
.grid_correos tbody .fila_adjunto td {
    background-color: #f4f4f4;
    font-size: 10px;
    color: #555;
    padding: 3px 6px;
    border-bottom: 1px dotted #ddd !important;
    }
.grid_correos tbody .fila_adjunto td:first-child {
    box-shadow: inset 3px 0 0 #cfa3a3;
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
/* Inputs de solo lectura (detalle del correo) */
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

/* ===== Opciones del DIV REPORTES/OPCIONES ===== */
.link_opcion {
    display: block;
    padding: 5px 6px;
    text-decoration: none;
    color: #333;
    font-size: 13px;
    cursor: pointer;
    transition: background-color 0.15s;
    }
.link_opcion:hover {
    background-color: rgba(255, 240, 240, 0.7);
    color: #88010e;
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

/* ===== Flatpickr - estilo crimson ===== */
.flatpickr-calendar {
    font-size: 11px !important;
    border: 2px solid #88010e !important;
    }
.flatpickr-months,
.flatpickr-months .flatpickr-month,
.flatpickr-weekdays {
    background: #88010e !important;
    }
.flatpickr-weekday {
    background: #88010e !important;
    color: #ffffff !important;
    font-weight: 500 !important;
    }
.flatpickr-day.selected,
.flatpickr-day.selected:hover {
    background: #88010e !important;
    border-color: #88010e !important;
    color: #ffffff !important;
    font-weight: bold !important;
    }
.flatpickr-day.today {
    border-color: #88010e !important;
    font-weight: bold !important;
    }
.flatpickr-day:hover:not(.selected) {
    background: #DC143C !important;
    border-color: #88010e !important;
    color: #fff !important;
    } 
.ui-tooltip {  
    background: #fff;
    color: #333;
    border: 1px solid #88010e;
    border-radius: 4px;
    padding: 6px 10px;
    font-size: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
    max-width: 400px; 
    white-space: pre-line;
    }  
.ui-helper-hidden-accessible,
div[id^="ui-tooltip"] {
    visibility: hidden !important;
    position: absolute !important;
    left: -9999px !important;
    top: -9999px !important;
    }
</style>
<script language="javascript">
// El selector de guias del JS comun necesita el usuario de sesion.
var global_codigo_usuario = <?php echo (int)$_SESSION['s_codigo']; ?>;
var global_codigo_correo_seleccionado = 0;
// Rango por defecto del calendario [desde, hasta], tal como lo da el servidor.
var global_rango_defecto     = null;
var flatpickr_rango_correos  = null;
// Para no recargar dos veces el selector cuando focus y visibilitychange
// llegan juntos al volver a la pestana.
var global_ultima_recarga_opciones = 0;
var global_ordenamiento = "FECHAHORA";
var global_direccion = "DESC";
// #096: valor de la opcion "(sin marcacion)" del selector MARCACION, y si la
// proxima recarga del listado debe volver arriba (al cambiar el orden) en vez
// de conservar la posicion.
var global_valor_sin_marcacion = "__SIN_MARCACION__";
var global_listado_volver_arriba = false;
var global_intervalo_progreso = null;

function messageBox(texto)
    {
    $("#id_espera").hide();
    $("#dialog").html(texto);
    $("#dialog").dialog("open");
    // Si ya habia otro dialogo abierto (el selector de guias, el de elegir
    // consolidado), el aviso quedaba detras: dienersoft_comun.css fija el mismo
    // z-index a todos y moveToTop no le gana (#096). poner_dialogo_encima_dsft
    // (js_comun_dsft.js) lo sube por encima del que este a la vista, igual que
    // en la consola de consolidados.
    poner_dialogo_encima_dsft("#dialog");
    }

// ===== Filtro local por texto (maqueta: recorre los grupos de correo del grid) =====
// Filtra el listado en el cliente, componiendo los dos filtros: el texto del
// buscador (sobre todo el grupo del correo) y el check "Solo sin consolidado"
// (por ADJUNTO, usando los data- que puso lista_correos_facturas). Como el check
// vive fuera del div del listado, su estado sobrevive a actualiza_listado(), que
// vuelve a llamar a esta funcion despues de recargar.
function filtrar_listado_local() 
    {
    var texto    = $("#id_busqueda_listado").val().toUpperCase();
    var solo_sin = $("#id_solo_sin_consolidado").is(":checked");
    // #096: la marcacion elegida ("" = Todas). Deja solo las facturas de esa
    // marcacion, cada una con la linea de su correo.
    var marcacion = $("#id_marcacion_filtro").val();
    if(marcacion == null)
        marcacion = "";

    $("#id_listado_correos .grupo_correo").each(function()
        {
        var grupo = $(this);

        // Filas de adjunto: se ocultan las ya asignadas y los packing/statement.
        var visibles = 0;
        grupo.find("tr.fila_adjunto").each(function()
            {
            var fila_adj = $(this);
            var ocultar  = solo_sin
                        && (fila_adj.attr("data-asignado") == "1"
                         || fila_adj.attr("data-excluido") == "1");
            if(!ocultar && marcacion != "")
                ocultar = (marcacion_de_fila(fila_adj) != marcacion);
            if(ocultar)
                {
                fila_adj.hide();
                }
            else
                {
                fila_adj.show();
                visibles++;
                }
            });

        // Grupo completo: texto del buscador, y con el check activo tiene que
        // quedarle al menos un adjunto visible (si no, se oculta tambien la fila
        // del correo, que vive en el mismo tbody).
        var coincide = (texto == "" || grupo.text().toUpperCase().indexOf(texto) > -1);
        if(coincide && ((!solo_sin && marcacion == "") || visibles > 0))
            grupo.show();
        else
            grupo.hide();
        });
    // #103 (punto 1): el pie cuenta lo que quedo a la vista.
    actualizar_pie_correos();
    }

// #103 (punto 1): el pie de la lista. Sin filtros dice "Total: 8 correos
// (rango)", que es lo que mando el servidor; con algun filtro activo (MARCACION,
// el texto de BUSCAR o "Solo sin consolidado") dice "Mostrando 1 de 8 correos
// (rango)", contando los correos que quedaron a la vista (un correo cuenta una
// vez aunque su linea se repita por el orden).
function actualizar_pie_correos()
    {
    var pie = $("#id_pie_correos");
    if(pie.length == 0)
        return;
    var total     = parseInt(pie.attr("data-total"), 10) || 0;
    var rango     = pie.attr("data-rango") || "";
    var marcacion = $("#id_marcacion_filtro").val();
    var filtrado  = ($("#id_busqueda_listado").val() != "" || $("#id_solo_sin_consolidado").is(":checked") || (marcacion != null && marcacion != ""));
    if(!filtrado)
        {
        pie.text("Total: " + total + " correos (" + rango + ")");
        return;
        }
    var vistos   = {};
    var a_la_vista = 0;
    $("#id_listado_correos .grupo_correo").each(function()
        {
        if($(this).css("display") == "none")
            return;
        var correo = $(this).attr("data-correo");
        if(vistos[correo])
            return;
        vistos[correo] = true;
        a_la_vista++;
        });
    pie.text("Mostrando " + a_la_vista + " de " + total + " correos (" + rango + ")");
    }

// #096: la marcacion de una fila de adjunto, tal como la usa el selector
// MARCACION: null si la fila no es una factura procesada, el valor de
// "(sin marcacion)" si la factura no tiene marcacion, y si no la marcacion en
// mayusculas.
function marcacion_de_fila(fila_adj)
    {
    if(fila_adj.attr("data-factura") != "1")
        return null;
    var marca = $.trim(fila_adj.attr("data-marca") || "").toUpperCase();
    if(marca == "")
        return global_valor_sin_marcacion;
    return marca;
    }

// #096: arma el selector MARCACION con lo que ya esta cargado en la lista (sin
// consultas): "Todas", cada marcacion en orden alfabetico con su cantidad de
// facturas, y "(sin marcacion)" si hay facturas sin marcacion. Si la marcacion
// elegida sigue existiendo, queda elegida; si no, vuelve a "Todas".
function reconstruir_marcaciones()
    {
    var select  = $("#id_marcacion_filtro");
    var elegida = select.val();
    var conteo  = {};
    var nombres = [];
    var sin_marcacion = 0;
    $("#id_listado_correos tr.fila_adjunto").each(function()
        {
        var marca = marcacion_de_fila($(this));
        if(marca == null)
            return;
        if(marca == global_valor_sin_marcacion)
            {
            sin_marcacion++;
            return;
            }
        if(!conteo.hasOwnProperty(marca))
            {
            conteo[marca] = 0;
            nombres.push(marca);
            }
        conteo[marca]++;
        });  
    nombres.sort(function(a, b)
        {
        return a.localeCompare(b, "es", {sensitivity: "base"});
        });

    select.empty();
    select.append($("<option></option>").attr("value", "").text("Todas"));
    var total = nombres.length;
    for(var i=1; i<=total; i++)
        select.append($("<option></option>").attr("value", nombres[i-1]).text(nombres[i-1] + " (" + conteo[nombres[i-1]] + ")"));
    if(sin_marcacion > 0)
        select.append($("<option></option>").attr("value", global_valor_sin_marcacion).text("(sin marcación) (" + sin_marcacion + ")"));

    var sigue = false;
    select.find("option").each(function()
        {
        if($(this).attr("value") == elegida)
            sigue = true;
        });
    select.val(sigue ? elegida : "");
    // change.select2 refresca solo el widget, sin disparar el filtro otra vez.
    select.trigger("change.select2");
    }

// ===== Marca visualmente el correo seleccionado =====
// #096: por data-correo, porque la linea de un correo puede repetirse cuando el
// orden separa sus facturas (el id solo va en la primera).
function marca_correo_seleccionado()
    {
    $("#id_listado_correos .grupo_correo").removeClass("grupo_correo_seleccionado");
    if(global_codigo_correo_seleccionado > 0)
       $("#id_listado_correos .grupo_correo[data-correo='"+global_codigo_correo_seleccionado+"']").addClass("grupo_correo_seleccionado");
    }
  
// ===== Placeholder: cargar el detalle del correo en el formulario (siguiente fase) =====
function devuelve_correo(codigo)
    {
    global_codigo_correo_seleccionado = codigo;
    marca_correo_seleccionado();
    // TODO: AJAX a devuelve_correo para llenar el formulario
    }
     
// ===== Trazabilidad del correo (#099): la tablita comun de js_comun_dsft.js =====
function muestra_trazabilidad_correo(codigo)
    {
    abrir_trazabilidad_dsft("CORREO", codigo, "");
    }

// ===== Placeholder: ver adjunto PDF/Excel completo (siguiente fase) =====
function ver_adjunto_correo(codigo)
    {
    messageBox("Visor de adjunto del correo " + codigo + " - pendiente implementar");
    }

// ===== Ver cuerpo del correo en modal (iframe a ver_cuerpo.php) =====
function ver_cuerpo_correo(codigo_correo, asunto)
    {
    var titulo = "Cuerpo del correo";
    if(asunto && asunto.length > 0)
        {
        titulo = titulo + " - " + asunto;
        }
    $("#id_dialog_cuerpo").dialog("option", "title", titulo);
    // sandbox (#073): el cuerpo lo escribe quien manda el correo; no ejecuta
    // nada y sus enlaces abren en otra pestana. ver_cuerpo.php manda ademas su
    // propia politica de aislamiento.
    $("#id_dialog_cuerpo").html('<iframe src="ver_cuerpo.php?codigo=' + parseInt(codigo_correo, 10) + '" sandbox="allow-popups allow-popups-to-escape-sandbox" style="width:100%; height:100%; border:none;"></iframe>');
    $("#id_dialog_cuerpo").dialog("open");
    }

// ===== Ver adjunto PDF en modal (iframe a ver_adjunto.php) =====
function ver_adjunto_pdf(codigo_adjunto, nombre_archivo)
    {
    var titulo = "Adjunto";
    if(nombre_archivo && nombre_archivo.length > 0)
        {
        titulo = titulo + ": " + nombre_archivo;
        }
    $("#id_dialog_pdf").dialog("option", "title", titulo);
    $("#id_dialog_pdf").html('<iframe src="ver_adjunto.php?codigo=' + parseInt(codigo_adjunto, 10) + '" style="width:100%; height:100%; border:none;"></iframe>');
    $("#id_dialog_pdf").dialog("open");
    }

// #103 (punto 4): la factura "como la entendio la IA" (ver_factura_finca.php)
// se abre en un dialogo grande de la misma hoja, dentro de un iframe (la hoja
// es del mismo sitio y la consola ya muestra asi el PDF y el cuerpo del
// correo). Un solo dialogo: abrir otra factura reemplaza el contenido. La hoja
// sigue pidiendo sus permisos (#093): sin permiso, el marco muestra su aviso.
function ver_factura_procesada(codigo, numero, finca)
    {
    codigo = parseInt(codigo, 10);
    if(isNaN(codigo) || codigo <= 0)
        return;
    numero = $.trim(String(numero || ""));
    finca  = $.trim(String(finca || ""));
    var titulo  = "Factura " + ((numero != "") ? numero : codigo) + ((finca != "") ? " — " + finca : "");
    var dialogo = $("#id_dialog_factura_procesada");
    var direccion = "ver_factura_finca.php?codigo=" + codigo;
    dialogo.dialog("option", "title", titulo);
    dialogo.dialog("option", "width", Math.max(600, Math.round($(window).width() * 0.9)));
    dialogo.dialog("option", "height", Math.max(400, Math.round($(window).height() * 0.85)));
    dialogo.html('<div style="text-align:right; font-size:11px; padding:0 6px 4px;"><a id="id_enlace_factura_procesada" href="' + direccion + '" target="_blank" style="color:#88010e; text-decoration:underline;">Abrir en otra pestaña</a></div>'
        + '<iframe id="id_marco_factura_procesada" src="' + direccion + '" style="width:100%; height:calc(100% - 24px); border:none;"></iframe>');
    // Esc tambien cierra cuando el foco esta dentro del marco.
    $("#id_marco_factura_procesada").on("load", function()
        {
        try
            {
            $(this.contentWindow.document).on("keydown", function(evento)
                {
                if((evento.which || evento.keyCode) == 27)
                    dialogo.dialog("close");
                });
            }
        catch(error)
            {
            }
        });
    dialogo.dialog("open");
    }

$(document).on("click", ".ver_factura_procesada_dsft", function(evento)
    {
    evento.preventDefault();
    // Si el enlace esta dentro de un aviso ("Ver factura procesada"), el aviso se cierra.
    var aviso = $(this).closest(".ui-dialog-content");
    var codigo = $(this).attr("data-codigo");
    var numero = $(this).attr("data-numero");
    var finca  = $(this).attr("data-finca");
    if(aviso.length > 0 && aviso.attr("id") != "id_dialog_factura_procesada")
        aviso.dialog("close");
    ver_factura_procesada(codigo, numero, finca);
    });

// ===== Placeholder: grabar (siguiente fase) =====
function grabar_correo()
    {
    messageBox("Grabado - pendiente implementar (maqueta)");
    }

// ===== Extraer correos desde Gmail por rango de fechas =====
// Lee el rango del Flatpickr de la barra (id_rango_filtro), no del input
// oculto del ex-panel derecho.
// EXTRAER consume cuota de Gmail. Como el calendario ya nunca esta vacio, un
// clic distraido podria disparar una extraccion grande: se confirma antes con
// el rango a la vista.
function extraer_correos()
    {
    var rango  = rango_calendario();
    if(rango == null)
        {
        messageBox("Seleccione un rango de fechas");
        return;
        }
    // Las mismas validaciones que extraer_correos_facturas en el servidor
    // (#073): desde no posterior a hasta y como mucho 31 dias.
    var mensaje = valida_rango_extraccion(rango[0], rango[1]);
    if(mensaje != "OK")
        {
        messageBox(mensaje);
        return;
        }
    $("#id_dialog_confirma_factura").html(
        "<p>&iquest;Extraer de Gmail los correos del <strong>" + rango[0]
        + "</strong> al <strong>" + rango[1] + "</strong>?</p>");
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 420,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "SI",
                class: 'cancelButton',
                click: function() 
                    {
                    $(this).dialog("close");
                    ejecutar_extraccion_correos(rango[0], rango[1]);
                    }
                },
                { 
                text: "NO",
                click: function() { $(this).dialog("close"); }
                }
            ]
        }); 
    }       

// Validacion del rango de EXTRAER, identica a la del servidor.
function valida_rango_extraccion(fecha_desde, fecha_hasta)
    {
    var desde = new Date(fecha_desde + "T00:00:00Z");
    var hasta = new Date(fecha_hasta + "T00:00:00Z");
    if(isNaN(desde.getTime()) || isNaN(hasta.getTime()))
        return "Por favor seleccione un rango de fechas válido";
    if(desde > hasta)
        return "La fecha desde no puede ser posterior a la fecha hasta";
    var dias = Math.round((hasta - desde) / 86400000) + 1;
    if(dias > 31)
        return "El rango para extraer no puede superar 31 días";
    return "OK";
    }

function ejecutar_extraccion_correos(fecha_desde, fecha_hasta)
    {
    $("#id_espera").show();

    // Mostrar progreso e iniciar polling al endpoint progreso_extraccion.
    $("#id_progreso_extraccion").show().html("Iniciando extraccion...");
    if(global_intervalo_progreso != null)
        clearInterval(global_intervalo_progreso);
    global_intervalo_progreso = setInterval(function()
        { 
        $.get("funciones_ajax.php?funcion=progreso_extraccion", function(data)
            {
            try
                { 
                var p = JSON.parse(data);
                if(p.estado == "en_curso")
                    {
                    // Mientras se espera la cuota de Gmail el progreso trae un
                    // mensaje ("Esperando cuota de Gmail..."): mostrarlo para que
                    // no parezca colgado.
                    var html = "";
                    if(p.mensaje)
                        html += escapar_html_dsft(p.mensaje) + "<br>";
                    html += "Procesando dia: " + escapar_html_dsft(p.dia_actual || "...") + "<br>";
                    html += "Correos: " + p.procesados + " procesados<br>";
                    html += "Guardados: " + p.guardados + " | Saltados: " + p.saltados;
                    if(p.total_dias)
                        html += "<br>(Total dias: " + p.total_dias + ")";
                    $("#id_progreso_extraccion").html(html);
                    }
                }
            catch(e) {}
            });
        }, 2000);

    var url = "funciones_ajax.php?funcion=extraer_correos_facturas&parametro1="+fecha_desde+"&parametro2="+fecha_hasta;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        clearInterval(global_intervalo_progreso);
        global_intervalo_progreso = null;
        $("#id_progreso_extraccion").hide();
        $("#id_espera").hide();
        messageBox(data);
        actualiza_listado();
        });
    obj_ajax.fail(function(jqXHR, textStatus, errorThrown)
        {
        clearInterval(global_intervalo_progreso);
        global_intervalo_progreso = null;
        $("#id_progreso_extraccion").hide();
        $("#id_espera").hide();
        var msg = "Error en la extraccion:\n";
        msg += "Estado: " + textStatus + "\n";
        msg += "HTTP: " + jqXHR.status + "\n";
        if(errorThrown)
            msg += "Detalle: " + errorThrown;
        messageBox(msg);
        });
    } 
 
// ===== RANGO DEL CALENDARIO Y SELECTOR DE CONSOLIDADO =====

// Devuelve [desde, hasta] del calendario, o null si no hay un rango completo.
function rango_calendario()
    {
    var texto  = $("#id_rango_filtro").val();
    var fechas = texto ? texto.match(/\d{4}-\d{2}-\d{2}/g) : null;
    if(fechas == null || fechas.length < 1)
        return null;
    if(fechas.length == 1)
        return [fechas[0], fechas[0]];
    return [fechas[0], fechas[1]];
    }

// Vuelve a poner en el calendario el rango por defecto que dio el servidor.
function restaurar_rango_por_defecto()
    {
    if(global_rango_defecto == null || flatpickr_rango_correos == null)
        return;
    flatpickr_rango_correos.setDate(global_rango_defecto, false);
    }

// Lo que dispara el calendario y el boton ACTUALIZAR: los dos a la vez, para que
// listado y selector siempre muestren el mismo rango.
function actualizar_listado_y_opciones()
    {
    actualiza_listado();
    cargar_opciones_consolidado();
    }

// Reemplaza las opciones del selector con las del rango del calendario. Si el
// consolidado elegido sigue en la lista, queda elegido; si no, vuelve a
// "-- Consolidado --".
function cargar_opciones_consolidado()
    {
    var rango  = rango_calendario();
    var desde  = (rango != null) ? rango[0] : "";
    var hasta  = (rango != null) ? rango[1] : "";
    var elegido = $("#id_consolidado_filtro").val();

    global_ultima_recarga_opciones = new Date().getTime();
    var url = "funciones_ajax.php?funcion=opciones_consolidado_filtro_dsft"
        + "&parametro1=" + desde
        + "&parametro2=" + hasta;
    $.get(url, function(data)
        {
        var select = $("#id_consolidado_filtro");
        select.html(data);
        if(elegido && elegido != "0" && select.find("option[value='" + elegido + "']").length > 0)
            select.val(elegido);
        else
            select.val("0");
        // change.select2 refresca solo el widget: conserva ancho, buscador y
        // placeholder, y no dispara otros handlers de change.
        select.trigger("change.select2");
        });
    }

// Al volver a la pestana. focus y visibilitychange suelen llegar juntos: se
// ignora el segundo si la recarga anterior fue hace menos de 1,5 segundos.
function recargar_opciones_al_volver()
    {
    var ahora = new Date().getTime();
    if(ahora - global_ultima_recarga_opciones < 1500)
        return;
    cargar_opciones_consolidado();
    }

// Boton NUEVO: abre la consola de consolidados en otra pestana. Esa consola ya
// arranca en modo nuevo (formulario vacio) cuando no recibe ?codigo=N.
function nuevo_consolidado_otra_pestana()
    {
    window.open("consola_consolidado.php", "_blank");
    }

// ===== Asignar una factura ya procesada al consolidado seleccionado en la barra =====
// La flecha tiene dos comportamientos. Sin consolidado asignado: asigna al que
// este elegido en la barra, rapido. Ya asignada: abre el MISMO selector de la
// consola de consolidados en nivel FACTURA, para poder transferirla a otro
// consolidado o cambiarle la guia.
function transferir_desde_correos(codigo_factura, codigo_consolidado)
    {
    if(codigo_consolidado <= 0)
        {
        asignar_consolidado(codigo_factura);
        return;
        }
    sel_guia_abrir_factura(codigo_factura, codigo_consolidado, null);
    }

// Que redibujar en ESTA consola despues de asignar o transferir. El listado se
// recarga completo y actualiza_listado() reaplica el buscador y el check
// "Solo sin consolidado", asi que no se pierde el estado de los filtros.
function sel_guia_refrescar_consola(info)
    {
    actualiza_listado();
    }

function asignar_consolidado(codigo_factura)
    {
    // Leer el consolidado seleccionado en la barra superior.
    var cod_consolidado = $("#id_consolidado_filtro").val();
    if(!cod_consolidado || cod_consolidado == "0")
        {
        // #096: sin consolidado elegido arriba se elige aqui mismo.
        elegir_consolidado_para_factura(codigo_factura);
        return;
        }
    var texto_consolidado = $("#id_consolidado_filtro option:selected").text();

    $("#id_dialog_confirma_factura").html(
        "<p>Asignar factura <strong>" + codigo_factura + "</strong> al consolidado:</p>"
        + "<p><strong>" + texto_consolidado + "</strong></p>"
        );
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 450,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "Asignar",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    var url = "funciones_ajax.php?funcion=asignar_factura_consolidado_dsft"
                        + "&parametro1=" + codigo_factura
                        + "&parametro2=" + cod_consolidado;
                    $.get(url, function(data)
                        {
                        if(data == "OK")
                            actualiza_listado();
                        else
                            messageBox(data);
                        });
                    }
                },
                {
                text: "Cancelar",
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }

// #096 c1: arma en select_destino las mismas opciones de select_origen, cada
// una SOLO con su valor y su texto. No se copia el HTML del otro selector:
// Select2 deja en cada opcion un atributo data-select2-id (la llave de sus
// datos internos) y, copiado, la opcion del destino quedaba atada a la del
// origen: al elegirla se marcaba la del origen.
// PARA VOLVER ATRAS: restaurar este archivo desde respaldos_096c1/.
function copiar_opciones_select(select_origen, select_destino)
    {
    var opciones = select_origen.find("option");
    var total    = opciones.length;
    select_destino.empty();
    for(var i=1; i<=total; i++)
        {
        var opcion = opciones.eq(i-1);
        select_destino.append($("<option></option>").attr("value", opcion.attr("value")).text(opcion.text()));
        }
    }

// #096: dialogo para elegir el consolidado cuando no hay uno elegido en la
// barra. Es la misma lista del selector de la barra (mismos valores y textos,
// armados de nuevo: #096 c1), con buscador. Al aceptar asigna la factura y
// deja ese consolidado elegido en la barra, para las siguientes facturas.
function elegir_consolidado_para_factura(codigo_factura)
    {
    var dialogo = $("#id_dialog_elegir_consolidado");
    var select  = $("#id_consolidado_elegir");
    if(select.hasClass("select2-hidden-accessible"))
        select.select2("destroy");
    copiar_opciones_select($("#id_consolidado_filtro"), select);
    select.val("0");
    $("#id_factura_elegir_consolidado").text(codigo_factura);

    dialogo.dialog(
        {
        modal: true,
        width: 520,
        dialogClass: 'myTitleClass',
        open: function()
            {
            select.select2(
                {
                width: '100%',
                minimumResultsForSearch: 0,
                placeholder: '-- Consolidado --',
                dropdownParent: dialogo.closest(".ui-dialog")
                });
            // #097: lista ancha y sin recortar por el borde del dialogo.
            lista_ancha_dsft(select);
            },
        close: function()
            {
            if(select.hasClass("select2-hidden-accessible"))
                select.select2("close");
            },
        buttons:
            [
                {
                text: "ASIGNAR",
                class: 'cancelButton',
                click: function()
                    {
                    var cod_consolidado = select.val();
                    if(!cod_consolidado || cod_consolidado == "0")
                        {
                        // #097: al cerrar el aviso el foco vuelve al selector.
                        aviso_campo_dsft("Seleccione un consolidado.", select);
                        return;
                        }
                    $(this).dialog("close");
                    $("#id_espera").show();
                    var url = "funciones_ajax.php?funcion=asignar_factura_consolidado_dsft"
                        + "&parametro1=" + codigo_factura
                        + "&parametro2=" + cod_consolidado;
                    var obj_ajax = $.get(url, function(data, status){;});
                    obj_ajax.success(function(data, status)
                        {
                        $("#id_espera").hide();
                        if(data == "OK")
                            {
                            // El selector de la barra queda en ese consolidado.
                            var select_barra = $("#id_consolidado_filtro");
                            if(select_barra.find("option[value='" + cod_consolidado + "']").length > 0)
                                select_barra.val(cod_consolidado).trigger("change.select2");
                            actualiza_listado();
                            }
                        else
                            {
                            messageBox(data);
                            }
                        });
                    obj_ajax.fail(function()
                        {
                        $("#id_espera").hide();
                        messageBox("No se pudo asignar la factura. Intente de nuevo.");
                        });
                    }
                },
                {
                text: "CANCELAR",
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }

// ===== Quitar la factura del consolidado al que esta asignada =====
function desasignar_consolidado(codigo_factura)
    {
    $("#id_dialog_confirma_factura").html(
        "<p>Quitar la factura <strong>" + codigo_factura
        + "</strong> del consolidado asignado?</p>"
        );
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 420,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "Quitar",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    var url = "funciones_ajax.php?funcion=desasignar_factura_consolidado_dsft"
                        + "&parametro1=" + codigo_factura;
                    $.get(url, function(data)
                        {
                        if(data == "OK")
                            actualiza_listado();
                        else
                            messageBox(data);
                        });
                    }
                },
                {
                text: "Cancelar",
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }

// ===== Procesar una factura adjunta con IA (Claude/GLM via CLI) =====
function procesar_factura(codigo_adjunto, nombre_archivo)
    {
    $("#id_dialog_confirma_factura").html(
        "<p>Procesar factura con IA:</p>" +
        "<p><strong>" + escapar_html_dsft(nombre_archivo) + "</strong></p>" +
        "<p>Codigo adjunto: " + parseInt(codigo_adjunto, 10) + "</p>"
        );
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 420,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "Procesar",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    ejecutar_procesamiento_factura(codigo_adjunto, nombre_archivo);
                    }
                },
                {
                text: "Cancelar",
                click: function()
                    {
                    $(this).dialog("close");
                    }
                }
            ]
        });
    }

// ===== Ejecuta el procesamiento de la factura via AJAX + polling de progreso =====
function ejecutar_procesamiento_factura(codigo_adjunto, nombre_archivo)
    {
    var hora_inicio_proc = new Date();
    var hora_inicio_str = hora_inicio_proc.getHours().toString().padStart(2,'0') + ":"
                        + hora_inicio_proc.getMinutes().toString().padStart(2,'0') + ":"
                        + hora_inicio_proc.getSeconds().toString().padStart(2,'0');
    $("#id_progreso_extraccion").show().html(
        "Iniciando procesamiento de " + escapar_html_dsft(nombre_archivo) + "...<br>"
        + "<span style='font-size:12px; color:#555;'>Inicio: " + hora_inicio_str + "</span>"
        );
    $("#id_espera").show();

    // Polling: el script CLI corre en background. El endpoint progreso_factura
    // detecta cuando termina leyendo tmp_factura_output_<codigo>.txt.
    if(global_intervalo_progreso != null)
        clearInterval(global_intervalo_progreso);
    global_intervalo_progreso = setInterval(function()
        {
        $.get("funciones_ajax.php?funcion=progreso_factura&parametro1=" + codigo_adjunto, function(data)
            {
            try
                {
                var p = JSON.parse(data);
                if(p.estado == "en_curso")
                    {
                    var ahora2 = new Date();
                    var hora2 = ahora2.getHours().toString().padStart(2,'0') + ":"
                              + ahora2.getMinutes().toString().padStart(2,'0') + ":"
                              + ahora2.getSeconds().toString().padStart(2,'0');
                    var segs = Math.round((ahora2 - hora_inicio_proc) / 1000);
                    $("#id_progreso_extraccion").html(
                        (p.mensaje ? escapar_html_dsft(p.mensaje) : "Procesando...") + "<br>"
                        + "<span style='font-size:12px; color:#555;'>Inicio: "
                        + hora_inicio_str + " | Transcurrido: " + segs
                        + "s | Actualizado: " + hora2 + "</span>"
                        );
                    }
                else if(p.estado == "finalizado")
                    {
                    clearInterval(global_intervalo_progreso);
                    global_intervalo_progreso = null;
                    $("#id_progreso_extraccion").hide();
                    $("#id_espera").hide();
                    var msg = escapar_html_dsft(p.mensaje || "Procesamiento completado");
                    if(p.codigo_factura > 0)
                        // #103 (punto 4): abre el dialogo de la misma hoja, no otra pestana.
                        msg += '<br><a class="ver_factura_procesada_dsft" data-codigo="'
                             + parseInt(p.codigo_factura, 10)
                             + '" data-numero="" data-finca="" style="color:#88010e; font-weight:bold; cursor:pointer; text-decoration:underline;">Ver factura procesada</a>';
                    messageBox(msg);
                    actualiza_listado();
                    }
                else if(p.estado == "error")
                    {
                    clearInterval(global_intervalo_progreso);
                    global_intervalo_progreso = null;
                    $("#id_progreso_extraccion").hide();
                    $("#id_espera").hide();
                    messageBox("Error: " + escapar_html_dsft(p.mensaje || "Error desconocido"));
                    actualiza_listado();
                    }
                }
            catch(e) {}
            });
        }, 2000);

    // El AJAX solo dispara el proceso en background y retorna casi instantaneo.
    // El resultado real lo detecta el polling cuando aparece "=== FIN ===".
    var url = "funciones_ajax.php?funcion=procesar_factura_web&parametro1=" + codigo_adjunto;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        // El proceso ya esta corriendo en background. No hacer nada aqui;
        // el polling se encarga de detectar el fin y mostrar el resultado.
        });
    obj_ajax.fail(function(jqXHR, textStatus, errorThrown)
        {
        clearInterval(global_intervalo_progreso);
        global_intervalo_progreso = null;
        $("#id_progreso_extraccion").hide();
        $("#id_espera").hide();
        messageBox("Error al iniciar el proceso:\nEstado: " + textStatus + "\nHTTP: " + jqXHR.status);
        });
    }

// ===== Ordenar el listado por una columna (alterna ASC/DESC) =====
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
    // #096: con otro orden la lista se muestra desde arriba.
    global_listado_volver_arriba = true;
    actualiza_listado();
    }

// ===== Actualizar listado: trae los correos reales por AJAX, con filtro por rango si esta seteado =====
function actualiza_listado(callback_post)
    {
    $("#id_espera").show();
    var fecha_desde = "";
    var fecha_hasta = "";
    // Mismo lector que el selector y EXTRAER: un solo dia cuenta como rango de
    // ese dia (Flatpickr muestra [d, d] como una sola fecha en el input).
    var rango = rango_calendario();
    if(rango != null)
        {
        fecha_desde = rango[0];
        fecha_hasta = rango[1];
        }
    var url = "funciones_ajax.php?funcion=lista_correos_facturas"
        +"&parametro1="+global_ordenamiento
        +"&parametro2="+global_direccion
        +"&parametro3="+fecha_desde
        +"&parametro4="+fecha_hasta;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        // #096: la lista no pierde la posicion al refrescar (salvo al
        // cambiar el orden, que vuelve arriba).
        var posicion = global_listado_volver_arriba ? 0 : $("#id_listado_correos").scrollTop();
        global_listado_volver_arriba = false;
        $("#id_listado_correos").html(data);
        // #096: el selector MARCACION se rearma con lo que llego.
        reconstruir_marcaciones();
        // Reaplicar el filtro de texto si el usuario tenia algo escrito,
        // asi un actualiza_listado() disparado tras procesar/extraer no
        // tira el estado del buscador.
        filtrar_listado_local();
        marca_correo_seleccionado();
        $("#id_listado_correos").scrollTop(posicion);
        if(typeof callback_post === "function")
            callback_post();
        });
    obj_ajax.fail(function(jqXHR, textStatus, errorThrown)
        {
        $("#id_espera").hide();
        global_listado_volver_arriba = false;
        var msg = "Error al actualizar listado:\n";
        msg += "Estado: " + textStatus + "\n";
        msg += "HTTP: " + jqXHR.status + "\n";
        if(errorThrown)
            msg += "Detalle: " + errorThrown;
        messageBox(msg);
        });
    }

// ===== boton_nuevo: limpia el formulario =====
function boton_nuevo()
    {
    global_codigo_correo_seleccionado = 0;
    $("#id_codigo_finca").val("0").trigger('change');
    $("#id_codigo_consolidado").val("0").trigger('change');
    $("#id_estado_correo").val("1").trigger('change');
    $("#id_observaciones_correo").val("");
    $("#id_messageid_correo").val("");
    $("#id_threadid_correo").val("");
    $("#id_cc_correo").val("");
    $("#id_bcc_correo").val("");
    $("#id_fecha_procesado_correo").val("");
    $("#id_listado_correos .grupo_correo").removeClass("grupo_correo_seleccionado");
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
    $("#id_dialog_cuerpo").dialog(
        {
        autoOpen: false, modal: true, width: 700, height: 800, resizable: true,
        dialogClass: 'myTitleClass',
        buttons: [{text: "Cerrar", class: 'cancelButton', click: function() {$(this).dialog("close");}}]
        });
    $("#id_dialog_pdf").dialog(
        {
        autoOpen: false, modal: true, width: 600, height: 800, resizable: true,
        dialogClass: 'myTitleClass',
        buttons: [{text: "Cerrar", class: 'cancelButton', click: function() {$(this).dialog("close");}}]
        });
    // #103 (punto 4): la factura procesada, en un dialogo grande de la misma hoja.
    $("#id_dialog_factura_procesada").dialog(
        {
        autoOpen: false, modal: true, width: 900, height: 600, resizable: true,
        dialogClass: 'myTitleClass',
        buttons: [{text: "CERRAR", class: 'cancelButton', click: function() {$(this).dialog("close");}}],
        close: function()
            {
            $(this).empty();
            }
        });

    // Tooltip de jQuery UI para las celdas DE / PARA (delegado, sirve para el listado cargado por AJAX)
    $(document).tooltip({
        items: "[data-tooltip]",
        content: function() {
            var raw = $(this).attr("data-tooltip");
            if(!raw) return "";
            var t = document.createElement("textarea");
            t.innerHTML = raw;
            var decoded = t.value;
            return decoded.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
            },
        track: true,
        hide: { effect: "fadeOut", duration: 100 },
        show: { effect: "fadeIn", duration: 150 }
        });

    // Select2 en los selects editables del formulario
    $('#id_codigo_finca').select2(
        {
        width: '100%',
        minimumResultsForSearch: 3,
        placeholder: "-- SELECCIONE --"
        });
    $('#id_codigo_consolidado').select2(
        {
        width: '100%',
        minimumResultsForSearch: 3,
        placeholder: "-- SELECCIONE --"
        });
    $('#id_estado_correo').select2(
        {
        width: '100%',
        minimumResultsForSearch: Infinity
        });

    // Rango de fechas ARRIBA (filtro del listado) - Flatpickr en modo range
    // El calendario NUNCA queda vacio y siempre coincide con el listado: si se
    // borra, vuelve al rango por defecto; si se elige un solo dia, ese dia.
    flatpickr_rango_correos = flatpickr("#id_rango_filtro",
        {
        mode: "range",
        dateFormat: "Y-m-d",
        locale: "es",
        onChange: function(selectedDates, dateStr, instance)
            {
            if(selectedDates.length == 2)
                actualizar_listado_y_opciones();
            },
        onClose: function(selectedDates, dateStr, instance)
            {
            if(selectedDates.length == 0)
                {
                restaurar_rango_por_defecto();
                actualizar_listado_y_opciones();
                }
            else if(selectedDates.length == 1)
                {
                instance.setDate([selectedDates[0], selectedDates[0]], false);
                actualizar_listado_y_opciones();
                }
            }
        });

    // Select2 visual del filtro de consolidado en la barra de arriba
    // (solo visual: no dispara filtrado por ahora).
    $('#id_consolidado_filtro').select2(
        {
        width: '440px',
        minimumResultsForSearch: 3,
        placeholder: '-- Consolidado --'
        });

    // #096: selector MARCACION, con buscador. Se llena en reconstruir_marcaciones().
    $('#id_marcacion_filtro').select2(
        {
        width: '210px',
        minimumResultsForSearch: 0
        });
    // #097: lista ancha (lista_ancha_dsft, js_comun_dsft.js).
    lista_ancha_dsft("#id_marcacion_filtro");
    $('#id_marcacion_filtro').on("change", function()
        {
        filtrar_listado_local();
        });

    boton_nuevo();

    // Al volver a esta pestana (por ejemplo despues de crear un consolidado
    // con NUEVO), recargar SOLO las opciones del selector, no el listado.
    document.addEventListener("visibilitychange", function()
        {
        if(document.visibilityState == "visible")
            recargar_opciones_al_volver();
        });
    window.addEventListener("focus", function()
        {
        recargar_opciones_al_volver();
        });

    // El rango por defecto lo decide el servidor (misma fuente que el listado).
    // Recien con el calendario cargado se piden el listado y el selector, asi
    // los tres arrancan mostrando lo mismo.
    var obj_ajax = $.get("funciones_ajax.php?funcion=texto_rango_correos_por_defecto_dsft", function(data)
        {
        var partes = (data || "").trim().split("|");
        if(partes.length == 2 && /^\d{4}-\d{2}-\d{2}$/.test(partes[0]) && /^\d{4}-\d{2}-\d{2}$/.test(partes[1]))
            global_rango_defecto = [partes[0], partes[1]];
        restaurar_rango_por_defecto();
        actualizar_listado_y_opciones();
        });
    // Si el rango no llega, el listado igual se carga como antes: el servidor
    // usa su rango por defecto y, si hay un error real, lo avisa actualiza_listado().
    obj_ajax.fail(function()
        {
        actualizar_listado_y_opciones();
        });
    });
</script>
</head>
<body class="metro">
    <header class="bg-dark" data-load="barra_navegacion.php"></header>

    <!-- LAYOUT PRINCIPAL: solo el listado, ancho completo. -->
    <div style="margin-top:10px; margin-left:0; margin-right:0;">

        <!-- ===== PANEL UNICO: LISTADO DE CORREOS ===== -->
        <div id="id_panel_listado" class="aida" style="width: 100%; height: 850px; overflow: hidden; display: flex; flex-direction: column; box-sizing: border-box;">
            <div class="ribbed-crimson" style="height: 2px;"></div>
            <span><center><strong><i class="icon-mail fg-darkRed"></i> LISTADO DE CORREOS DE FACTURAS</strong></center></span>

            <!-- Barra de controles: calendario + rango + ACTUALIZAR + EXTRAER + consolidado + buscar -->
            <div style="padding: 6px 10px; border-bottom: 1px solid #e0e0e0; background: #f9f9f9;">
                <div style="display: flex; flex-direction: row; align-items: center; flex-wrap: wrap; gap: 8px;">
                    <i class="icon-calendar" style="color:#88010e; font-size:16px;" title="Rango de fechas (filtra el listado y se usa al EXTRAER)"></i>
                    <input type="text" id="id_rango_filtro" autocomplete="off"
                        style="width:170px; font-size:13px; padding:5px 6px; border:1px solid #c0c0c0; border-radius:2px; height:30px; box-sizing:border-box;"
                        placeholder="Rango de fechas" readonly />
                    <button type="button" onclick="actualizar_listado_y_opciones();"
                        style="background-color:#ffffff; color:#000; border:1px solid #c0c0c0; padding:4px 12px; cursor:pointer; font-size:12px; font-weight:bold; height:30px;">ACTUALIZAR</button>
                    <button type="button" class="button bg-darkRed bg-hover-red fg-white" onclick="extraer_correos();"
                        style="padding:4px 12px; font-size:12px; font-weight:bold; height:30px;">EXTRAER</button>
                    <!-- Opciones por AJAX (cargar_opciones_consolidado), atadas al rango. -->
                    <select id="id_consolidado_filtro" style="width:440px;">
                        <option value="0">-- Consolidado --</option>
                    </select>
                    <button type="button" class="button bg-gray bg-hover-darkGray fg-white" onclick="nuevo_consolidado_otra_pestana();"
                        title="Crear un consolidado nuevo (se abre en otra pestaña)"
                        style="padding:4px 12px; font-size:12px; font-weight:bold; height:30px; white-space:nowrap;">NUEVO</button>
                    <i class="icon-search" style="color:#88010e; font-size:14px; margin-left:6px;"></i>
                    <input type="text" id="id_busqueda_listado" autocomplete="off" class="input_pequeno"
                        style="width:200px; flex: 0 0 200px;" placeholder="Buscar..." onkeyup="filtrar_listado_local();" />
                    <!-- #096: marcaciones de las facturas cargadas (reconstruir_marcaciones).
                         La etiqueta y el selector van juntos: si la barra no entra en una
                         linea (pantallas angostas), bajan los dos a la segunda. -->
                    <div style="display: flex; flex-direction: row; align-items: center; flex-wrap: nowrap; gap: 8px; margin-left:6px;">
                        <span style="font-size:12px; white-space:nowrap;"><strong>MARCACIÓN</strong></span>
                        <select id="id_marcacion_filtro" style="width:210px;" title="Muestra solo las facturas de una marcación">
                            <option value="">Todas</option>
                        </select>
                    </div>
                    <label style="font-size:12px; white-space:nowrap; cursor:pointer; margin-left:6px;"
                        title="Oculta los adjuntos ya asignados a un consolidado y los packing/statement">
                        <input type="checkbox" id="id_solo_sin_consolidado" onchange="filtrar_listado_local();"
                            style="vertical-align:middle; margin-right:4px;" />Solo sin consolidado</label>
                </div>
            </div>

            <!-- Listado de correos -->
            <div id="id_listado_correos" style="flex: 1; overflow-y: auto; padding: 0;">
                <table class="grid_correos">
                    <thead>
                        <tr>
                            <th style="width: 5%;">COD</th>
                            <th style="width: 12%;">FINCA</th>
                            <th style="width: 8%;">CONS</th>
                            <th style="width: 6%;">ID</th>
                            <th style="width: 14%;">FH REC</th>
                            <th style="width: 18%;">DE</th>
                            <th style="width: 15%;">PARA</th>
                            <th style="width: 9%;">EST</th>
                            <th style="width: 13%;">OPC</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>

        <!-- ===== PANEL DERECHO ELIMINADO (datos del correo + reportes/opciones). Las
             funciones JS asociadas (devuelve_correo, grabar_correo, etc.) se mantienen
             en el codigo por ahora pero no se invocan desde la UI. ===== -->
        <div style="display: none;">

            <!-- ZONA 2: DATOS DEL CORREO -->
            <div id="id_formulario_correo" class="aida" style="width: 360px;">
                <div class="ribbed-crimson" style="height: 2px;"></div>
                <span><center><strong><i class="icon-box fg-darkRed"></i> DATOS DEL CORREO</strong></center></span>

                <div style="padding: 12px;">
                    <table style="width: 100%; font-size: 13px;">
                        <colgroup>
                            <col style="width: 35%;">
                            <col style="width: 65%;">
                        </colgroup>
                        <!-- FINCA (editable) -->
                        <tr>
                            <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">FINCA:</td>
                            <td style="padding-bottom: 8px;">
                                <select id="id_codigo_finca" style="width: 100%;">
                                    <option value="0">-- SELECCIONE --</option>
                                </select>
                            </td>
                        </tr>
                        <!-- CONSOLIDADO (editable) -->
                        <tr>
                            <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">CONSOLIDADO:</td>
                            <td style="padding-bottom: 8px;">
                                <select id="id_codigo_consolidado" style="width: 100%;">
                                    <option value="0">-- SELECCIONE --</option>
                                </select>
                            </td>
                        </tr>
                        <!-- ESTADO (editable) -->
                        <tr>
                            <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">ESTADO:</td>
                            <td style="padding-bottom: 8px;">
                                <select id="id_estado_correo" style="width: 100%;">
                                    <option value="1">PENDIENTE</option>
                                    <option value="2">PROCESADO</option>
                                    <option value="3">IGNORADO</option>
                                    <option value="4">ERROR</option>
                                </select>
                            </td>
                        </tr>
                        <!-- OBSERVACIONES (editable, ~4 lineas) -->
                        <tr>
                            <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; vertical-align: top; white-space: nowrap;">OBSERVAC.:</td>
                            <td style="padding-bottom: 8px;">
                                <textarea id="id_observaciones_correo" maxlength="255" rows="4"
                                    style="width: 100%; text-transform: uppercase; font-size: 12px; padding: 5px 6px; border: 1px solid #c0c0c0; border-radius: 2px; box-sizing: border-box; resize: none; font-family: inherit;"
                                    oninput="this.value = this.value.toUpperCase().replace(/[^A-Z0-9\s\.\,\-\/\(\)\#]/g, '');"></textarea>
                            </td>
                        </tr>

                        <!-- ===== Detalle del correo (SOLO LECTURA) ===== -->
                        <tr>
                            <td colspan="2" style="padding: 6px 0 4px 0;">
                                <div style="border-top: 1px dashed #ccc; padding-top: 6px; font-size: 11px; color: #999;">DETALLE DEL CORREO (solo lectura)</div>
                            </td>
                        </tr>
                        <!-- MESSAGEID -->
                        <tr>
                            <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">MESSAGEID:</td>
                            <td style="padding-bottom: 8px;">
                                <input type="text" id="id_messageid_correo" class="input_readonly" readonly />
                            </td>
                        </tr>
                        <!-- THREADID -->
                        <tr>
                            <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">THREADID:</td>
                            <td style="padding-bottom: 8px;">
                                <input type="text" id="id_threadid_correo" class="input_readonly" readonly />
                            </td>
                        </tr>
                        <!-- CC -->
                        <tr>
                            <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">CC:</td>
                            <td style="padding-bottom: 8px;">
                                <input type="text" id="id_cc_correo" class="input_readonly" readonly />
                            </td>
                        </tr>
                        <!-- BCC -->
                        <tr>
                            <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">BCC:</td>
                            <td style="padding-bottom: 8px;">
                                <input type="text" id="id_bcc_correo" class="input_readonly" readonly />
                            </td>
                        </tr>
                        <!-- FH PRO (FECHAPROCESADO) -->
                        <tr>
                            <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">FH PRO:</td>
                            <td style="padding-bottom: 8px;">
                                <input type="text" id="id_fecha_procesado_correo" class="input_readonly" readonly />
                            </td>
                        </tr>
                    </table>

                    <!-- Botones GRABAR / NUEVO -->
                    <div style="text-align: right; margin-top: 10px;">
                        <button type="button" class="button bg-darkRed bg-hover-red fg-white" onclick="grabar_correo();">GRABAR</button>
                        <button type="button" class="button bg-gray bg-hover-darkGray fg-white" onclick="boton_nuevo();" style="margin-left: 5px;">NUEVO</button>
                    </div>
                </div>
            </div>

            <!-- ZONA 3: REPORTES / OPCIONES -->
            <div id="id_reportes_opciones" class="aida" style="width: 360px; flex: 1; display: flex; flex-direction: column;">
                <div class="ribbed-crimson" style="height: 2px;"></div>
                <span><center><strong><i class="icon-cog fg-darkRed"></i> REPORTES / OPCIONES</strong></center></span>

                <div style="padding: 12px;">
                    <table style="width: 100%; font-size: 13px;">
                        <colgroup>
                            <col style="width: 30%;"> 
                            <col style="width: 70%;">
                        </colgroup> 
                        <!-- RANGO DE FECHAS (un solo campo) -->
                        <tr>
                            <td style="text-align: right; padding-right: 8px; padding-bottom: 8px; white-space: nowrap;">RANGO:</td>
                            <td style="padding-bottom: 8px;">
                                <input type="text" id="id_rango_fechas" name="rango_fechas" style="width: 95%; font-size: 14px;" placeholder="Seleccione rango" />
                            </td>
                        </tr>
                    </table>

                    <!-- Boton EXTRAER -->
                    <div style="text-align: right; margin-top: 10px;">
                        <button type="button" class="button bg-darkRed bg-hover-red fg-white" onclick="extraer_correos();">EXTRAER</button>
                    </div>
                </div>
            </div>

        </div>

    </div>
 
    <!-- DIALOGOS -->
    <div id="dialog" title="Alerta"></div>
    <div id="id_dialog_cuerpo" title=""></div>
    <!-- #103 (punto 4): la factura procesada (ver_factura_finca.php) en la misma hoja. -->
    <div id="id_dialog_factura_procesada" title="" style="display:none;"></div>
    <div id="id_dialog_pdf" title=""></div>
    <div id="id_dialog_confirma_factura" title="Confirmar"></div>
    <!-- #096: elegir el consolidado al asignar sin uno elegido en la barra. -->
    <div id="id_dialog_elegir_consolidado" title="Elegir consolidado" style="display:none;">
        <p>Asignar factura <strong><span id="id_factura_elegir_consolidado"></span></strong> al consolidado:</p>
        <select id="id_consolidado_elegir" style="width:100%;">
            <option value="0">-- Consolidado --</option>
        </select>
    </div>
    <div id="id_dialog_selector_guias" title="Guías"></div>
    <div id="id_espera"><strong><i class="icon-clock fg-white"></i></strong></div>
    <div id="id_progreso_extraccion" style="position:fixed; z-index:1001; top:50%; left:50%; transform:translate(-50%,-50%); background:rgba(255,255,255,0.95); padding:20px 30px; border-radius:8px; border:2px solid #88010e; font-size:14px; font-weight:bold; color:#88010e; display:none; text-align:center; min-width:280px;"></div>

</body>
</html> 
 