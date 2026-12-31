<?php  
// =====================================================================
// consola_usuarios_conectados.php  (#105, parte 3)
// =====================================================================
// Quien esta conectado a la web, desde donde y en que pantalla; y dar de baja (cerrar) una sesion.
// VERSION 1: listado de sesion_web con el estado CONECTADO / INACTIVO / DESCONECTADO (sesiones abiertas)
//            o CERRO SESION / DADA DE BAJA / VENCIDA (cerradas); filtro MOSTRAR (conectados ahora, sesiones
//            abiertas, hoy, ultimos 7 dias), BUSCAR local y orden por columnas. Dar de baja con motivo: la
//            sesion se cierra en su siguiente renovacion y la persona ve el aviso con el motivo. Se actualiza
//            solo cada minuto.
// PERMISO DE LA HOJA: permiso con valor_sin_establecer_permiso = 'consola_usuarios_conectados.php' (65).
//                     Quien entra a la hoja puede dar de baja. La opcion del menu de la barra va con el mismo 65.
// PARAMETRO: parametros_generales 12 (VALOR1 horas para cerrar por inactividad, VALOR2 minutos entre
//            renovaciones, VALOR3 minutos para DESCONECTADO, VALOR4 minutos para INACTIVO)
// TABLA: sesion_web. FUNCIONES (funciones_v2.php): lista_usuarios_conectados_dsft, da_de_baja_sesion_web_dsft
// RENOVACION DE LA SESION: bloque SESIONES WEB del final de barra_navegacion.php + mantiene_sesion.php
// jQuery 4: .done() y .fail(). La negrita de los datos va con <strong> (con la fuente de las consolas,
// font-weight no se ve).
// =====================================================================
include("variables_globales.php");
include("funciones.php");
include("funciones_v2.php");
include("valida_sesion.php");
// CHEQUEO PERMISOS: sin el permiso de la hoja vuelve a home.php (verifica_permisos_url corta la pagina)
verifica_permisos_url("consola_usuarios_conectados.php", $_SESSION['s_codigo']);
if(!usuario_tiene_permiso_hoja_dsft("consola_usuarios_conectados.php", $_SESSION['s_codigo']))
    exit;
$permiso[] = NULL;
consulta_permisos($_SESSION['s_codigo'], $permiso);
$parametros_sesion = parametros_sesion_web_dsft();
$texto_cierre_inactividad = "NO";
if((float)$parametros_sesion['HORASINACTIVIDAD'] > 0)
    $texto_cierre_inactividad = texto_horas_sesion_web_dsft($parametros_sesion['HORASINACTIVIDAD'])." H SIN ACTIVIDAD";
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1.0">
<?php include("css_v4.php"); ?>
<title><?php echo $titulo_hoja;?> - Usuarios conectados</title>
<!-- Select2 -->
<link href="css/select2.min.css" rel="stylesheet" />
<script src="js/select2.min.js"></script>
<!-- Funciones comunes (avisos y confirmaciones siempre encima). -->
<script src="js_comun_dsft.js?v=20270103"></script>
<style>
body.metro {
    background-color: #edededff !important;
    background-image: none !important;
    }
/* La hoja NO hace scroll: solo hace scroll el listado. css_v4.php deja 45px arriba para la barra fija:
   con border-box esos 45px quedan dentro del alto de la ventana. */
html {
    height: 100%;
    overflow: hidden;
    }
body.metro {
    height: 100%;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    box-sizing: border-box;
    }
body.metro > header {
    flex-shrink: 0;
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
/* El dialogo no debe ocupar lugar en el body (flex): sin esto el listado se encoge al abrir un dialogo */
body.metro > .ui-dialog { position: absolute !important; }
.fg-darkRed { color: #88010e; }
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
/* ===== Select2 ===== */
.select2-selection__rendered {
    font-size: 12px !important;
    line-height: 28px !important;
    }
.select2-container .select2-selection--single {
    height: 30px !important;
    border: 1px solid #c0c0c0 !important;
    border-radius: 2px !important;
    }
.select2-container--default .select2-selection--single .select2-selection__arrow {
    height: 28px !important;
    }
.select2-results__option {
    font-size: 12px;
    padding: 5px 12px !important;
    }
.select2-container--open .select2-selection--single {
    border-color: #88010e !important;
    }
/* ===== Panel principal ===== */
#id_panel_usuarios {
    width: calc(100% - 16px);
    max-width: 1400px;
    margin: 0 8px;
    height: 100%;
    box-sizing: border-box;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    }
#id_listado_usuarios {
    flex: 1;
    overflow: auto;
    padding: 0;
    overscroll-behavior: contain;
    }
/* ===== Resumen ===== */
.resumen_usuarios {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 6px;
    padding: 8px 12px 7px 12px;
    background-color: #ffffff;
    font-size: 12px;
    color: #333333;
    border-bottom: 1px solid #e8e8e8;
    flex-shrink: 0;
    }
.resumen_usuarios .texto_politica {
    color: #666666;
    font-size: 11px;
    }
.resumen_usuarios .texto_politica strong {
    color: #88010e;
    }
.resumen_usuarios .contador {
    margin-left: 18px;
    color: #555555;
    }
.resumen_usuarios .contador strong {
    font-size: 15px;
    color: #333333;
    }
.resumen_usuarios .contador_conectados strong {
    color: #197563;
    }
.resumen_usuarios .contador_inactivos strong {
    color: #B45309;
    }
.resumen_usuarios .contador_desconectados strong {
    color: #888888;
    }
.pie_listado {
    text-align: right;
    font-size: 11px;
    color: #888888;
    padding: 5px 10px;
    border-top: 1px solid #e8e8e8;
    background-color: #fafafa;
    flex-shrink: 0;
    }
.mensaje_listado {
    text-align: center;
    padding: 24px;
    color: #88010e;
    font-size: 13px;
    }
/* ===== Grid de sesiones (mismo estilo que las demas consolas) ===== */
.grid_usuarios {
    width: 100%;
    /* #107 (6): con 1230 la columna USUARIO (la unica sin ancho fijo) nunca baja de 180 px */
    min-width: 1230px;
    border-collapse: collapse;
    font-size: 12px;
    table-layout: fixed;
    }
.grid_usuarios thead th {
    position: sticky;
    top: 0;
    z-index: 5;
    font-size: 11px;
    padding: 8px 6px;
    text-align: center;
    border-right: 1px solid white;
    user-select: none;
    background-color: rgb(154, 22, 22);
    color: white;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    }
.grid_usuarios tbody td {
    font-size: 12px;
    padding: 7px 6px;
    border: none !important;
    border-bottom: 1px solid #e8e8e8 !important;
    background-color: #ffffff;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    vertical-align: middle;
    }
.grid_usuarios tbody tr.fila_sesion:hover td {
    background-color: rgba(255, 240, 240, 0.95) !important;
    }
/* Marca a la izquierda segun el estado */
.grid_usuarios tbody tr.fila_sesion td.td_usuario {
    padding-left: 12px;
    box-shadow: inset 3px 0 0 #c8c8c8;
    }
.grid_usuarios tbody tr.fila_sesion[data-estado="CONECTADO"] td.td_usuario {
    box-shadow: inset 3px 0 0 #197563;
    }
.grid_usuarios tbody tr.fila_sesion[data-estado="INACTIVO"] td.td_usuario {
    box-shadow: inset 3px 0 0 #B45309;
    }
.grid_usuarios tbody tr.fila_sesion[data-estado="BAJA"] td.td_usuario {
    box-shadow: inset 3px 0 0 #88010e;
    }
.grid_usuarios .nombre_usuario {
    font-size: 13px;
    color: #222222;
    overflow: hidden;
    text-overflow: ellipsis;
    /* #107 (6): el nombre y la etiqueta ESTA SESION en una fila: si no entran, se
       acorta el nombre (con puntos suspensivos) y la etiqueta se lee siempre entera */
    display: flex;
    align-items: center;
    }
.grid_usuarios .nombre_usuario > strong {
    overflow: hidden;
    text-overflow: ellipsis;
    min-width: 0;
    }
.grid_usuarios .marca_propia {
    font-size: 9.5px;
    color: #ffffff;
    background-color: #197563;
    padding: 1px 5px;
    border-radius: 2px;
    margin-left: 6px;
    vertical-align: 1px;
    flex-shrink: 0;
    white-space: nowrap;
    line-height: 13px;
    }
.grid_usuarios .detalle_tenue {
    font-size: 10.5px;
    color: #777777;
    margin-top: 1px;
    overflow: hidden;
    text-overflow: ellipsis;
    }
.grid_usuarios .texto_fuerte {
    color: #333333;
    }
.grid_usuarios .td_centro {
    text-align: center;
    }
.grid_usuarios .estado_sesion {
    font-size: 11px;
    letter-spacing: 0.3px;
    }
.grid_usuarios .estado_conectado { color: #197563; }
.grid_usuarios .estado_inactivo { color: #B45309; }
.grid_usuarios .estado_desconectado { color: #888888; }
.grid_usuarios .estado_cerro { color: #888888; }
.grid_usuarios .estado_vencida { color: #888888; }
.grid_usuarios .estado_baja { color: #88010e; }
.grid_usuarios tbody tr.fila_vacia td,
.grid_usuarios tbody tr.fila_sin_resultados td {
    text-align: center;
    padding: 20px;
    color: #999999;
    }
/* #107 (6): PANTALLA mas ancha (entra el nombre de la hoja mas largo); lo que
   gana sale de SERVIDOR y de unos pixeles de las columnas de fechas y estado. */
.grid_usuarios col.col_equipo { width: 150px; }
.grid_usuarios col.col_servidor { width: 140px; }
.grid_usuarios col.col_pantalla { width: 250px; }
.grid_usuarios col.col_fecha { width: 112px; }
.grid_usuarios col.col_tiempo { width: 120px; }
.grid_usuarios col.col_estado { width: 108px; }
.grid_usuarios col.col_opciones { width: 50px; }
/* Icono dar de baja */
.grid_usuarios tbody .td_opc {
    text-align: center;
    white-space: nowrap;
    }
.grid_usuarios tbody .td_opc a.icono_opcion {
    display: inline-block;
    font-size: 18px;
    padding: 3px 8px;
    border-radius: 3px;
    text-decoration: none;
    }
.grid_usuarios tbody .td_opc a.icono_opcion:hover {
    background-color: rgba(136, 1, 14, 0.08);
    }
/* Fila recien dada de baja: destello que se apaga */
@keyframes destello_baja {
    from { background-color: #f6d6d9; }
    to   { background-color: #ffffff; }
    }
.grid_usuarios tbody tr.fila_recien_cambiada td {
    animation: destello_baja 3s ease-out;
    }
/* ===== Dialogo DAR DE BAJA ===== */
.baja_cabecera {
    border-bottom: 1px solid #e5e5e5;
    padding-bottom: 8px;
    margin-bottom: 8px;
    }
.baja_usuario {
    font-size: 17px;
    color: #88010e;
    }
.baja_username {
    font-size: 11px;
    color: #777777;
    margin-top: 2px;
    }
.baja_datos {
    width: 100%;
    font-size: 12px;
    border-collapse: collapse;
    }
.baja_datos td {
    padding: 3px 0;
    vertical-align: top;
    }
.baja_datos td.etiqueta {
    width: 135px;
    color: #666666;
    font-size: 11px;
    }
.baja_etiqueta {
    font-size: 11px;
    color: #333333;
    letter-spacing: 0.4px;
    margin: 12px 0 5px 0;
    }
#id_motivo_baja {
    width: 100%;
    box-sizing: border-box;
    font-family: inherit;
    font-size: 13px;
    border: 1px solid #c0c0c0;
    border-radius: 2px;
    padding: 6px;
    resize: vertical;
    }
#id_motivo_baja:focus {
    outline: none;
    border-color: #88010e;
    box-shadow: 0 0 3px rgba(136, 1, 14, 0.3);
    }
.baja_nota {
    font-size: 11px;
    color: #777777;
    margin-top: 8px;
    line-height: 1.4;
    }
</style>
<script language="javascript">
var global_codigo_sesion_baja = 0;      // fila de sesion_web del dialogo DAR DE BAJA
var global_dando_baja = 0;              // evita el doble clic en "Dar de baja"
var global_codigo_destacado = 0;        // fila que destella despues de darla de baja
var global_ordenamiento = 0;            // columna elegida para ordenar (0 = el orden que manda el servidor)
var global_direccion = 'ASC';

function messageBox(texto)
    {
    $("#id_espera").hide();
    $("#dialog").html(texto);
    $("#dialog").dialog("open");
    }

function ancho_dialogo(ancho_maximo)
    {
    // El dialogo no debe salirse de la pantalla
    var ancho_disponible = $(window).width() - 20;
    if(ancho_disponible < ancho_maximo)
        return ancho_disponible;
    return ancho_maximo;
    }

$(document).ready(function()
    {
    $("#id_espera").hide();
    $("#dialog_baja").dialog(
        {
        modal: true,
        width: ancho_dialogo(520),
        autoOpen: false,
        dialogClass: 'myTitleClass',
        buttons: [
            {text: "Dar de baja", class: 'cancelButton', click: function() {da_de_baja_sesion_web();}},
            {text: "Cancelar", click: function() {$(this).dialog("close");}}
            ]
        });
    // El messageBox se crea al FINAL: todos los dialogos tienen el mismo z-index (dienersoft_comun.css)
    // y el ultimo creado queda encima, asi los mensajes se ven sobre DAR DE BAJA
    $("#dialog").dialog(
        {
        modal: true,
        width: ancho_dialogo(500),
        buttons: [{text: "Aceptar", class: 'cancelButton', click: function() {$(this).dialog("close");}}],
        autoOpen: false,
        dialogClass: 'myTitleClass'
        });
    $('#id_filtro_mostrar').select2(
        {
        width: '230px',
        minimumResultsForSearch: Infinity
        });
    $('#id_filtro_mostrar').on('change', function()
        {
        actualiza_listado_usuarios(1);
        });

    actualiza_listado_usuarios(1);

    // Al abrir la consola, la barra crea la fila de esta sesion al mismo tiempo que se pide el listado:
    // cuando la barra termina su renovacion, si esta sesion no salio en el listado se vuelve a pedir
    document.addEventListener("sesion_web_renovada", function()
        {
        if($("#id_listado_usuarios tr.fila_sesion[data-propia='1']").length == 0)
            actualiza_listado_usuarios(0);
        });

    // Actualizacion automatica cada minuto (no con un dialogo abierto)
    setInterval(function()
        {
        if($("#dialog_baja").dialog("isOpen") || $("#dialog").dialog("isOpen"))
            return;
        actualiza_listado_usuarios(0);
        }, 60000);
    });

function actualiza_listado_usuarios(muestra_espera)
    {
    if(muestra_espera == 1)
        $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=lista_usuarios_conectados_dsft&parametro1="+$("#id_filtro_mostrar").val();
    var obj_ajax = $.get(url);
    obj_ajax.done(function(data, status)
        {
        $("#id_espera").hide();
        data = String(data);
        if(data.substring(0, 5) == "ERROR")
            {
            $("#id_listado_usuarios").html('<div class="mensaje_listado">'+escapar_html_dsft(data.substring(7))+'</div>');
            actualiza_resumen_usuarios();
            return;
            }
        $("#id_listado_usuarios").html(data);
        prepara_orden_columnas();
        actualiza_resumen_usuarios();
        filtrar_usuarios();
        destaca_fila_cambiada();
        });
    obj_ajax.fail(function(jqxhr)
        {
        $("#id_espera").hide();
        // Con 401 la sesion termino: ya sale el aviso "Sesion cerrada" de la barra
        if(muestra_espera == 1 && jqxhr.status != 401)
            messageBox("No se pudo cargar el listado. Intente de nuevo.");
        });
    }

function actualiza_resumen_usuarios()
    {
    // Contadores y hora del servidor: vienen en la tabla del listado
    var tabla = $("#id_listado_usuarios table.grid_usuarios");
    if(tabla.length == 0)
        {
        $("#id_total_conectados").text("0");
        $("#id_total_inactivos").text("0");
        $("#id_total_desconectados").text("0");
        $("#id_total_usuarios").text("0");
        return;
        }
    $("#id_total_conectados").text(tabla.attr("data-conectados"));
    $("#id_total_inactivos").text(tabla.attr("data-inactivos"));
    $("#id_total_desconectados").text(tabla.attr("data-desconectados"));
    $("#id_total_usuarios").text(tabla.attr("data-usuarios"));
    $("#id_hora_actualizacion").text(tabla.attr("data-ahora"));
    if(tabla.attr("data-limite") == "1")
        $("#id_nota_limite").show();
    else
        $("#id_nota_limite").hide();
    }

function prepara_orden_columnas()
    {
    // Todas las columnas menos OPC se ordenan con un clic (otro clic invierte). El orden elegido se mantiene
    // cuando el listado se actualiza solo cada minuto.
    var columnas = $("#id_listado_usuarios table.grid_usuarios thead th");
    var total_columnas = columnas.length - 1;
    for(var i=1; i<=total_columnas; i++)
        {
        var columna = columnas.eq(i-1);
        columna.attr("data-columna", i);
        columna.css("cursor", "pointer");
        columna.off("click").on("click", function()
            {
            ordenar_por(parseInt($(this).attr("data-columna"), 10));
            });
        }
    aplica_orden_usuarios();
    }

function ordenar_por(campo)
    {
    if(global_ordenamiento == campo)
        {
        if(global_direccion == 'ASC')
            global_direccion = 'DESC';
        else
            global_direccion = 'ASC';
        }
    else
        {
        global_ordenamiento = campo;
        global_direccion = 'ASC';
        }
    aplica_orden_usuarios();
    filtrar_usuarios();
    }

function valor_orden_usuarios(fila, columna)
    {
    var estados = ["CONECTADO", "INACTIVO", "DESCONECTADO", "CERRO", "BAJA", "VENCIDA", "CERRADA"];
    if(columna == 1)
        return String(fila.attr("data-usuario")).toUpperCase();
    if(columna == 2)
        return String(fila.attr("data-equipo"));
    if(columna == 3)
        return String(fila.children("td").eq(2).text()).toUpperCase();
    if(columna == 4)
        return String(fila.attr("data-pantalla")).toUpperCase();
    if(columna == 5)
        return String(fila.attr("data-ingreso"));
    if(columna == 6)
        return String(fila.children("td").eq(5).attr("title"));
    if(columna == 7)
        return String(fila.children("td").eq(6).attr("title"));
    var posicion = estados.indexOf(String(fila.attr("data-estado")));
    return (posicion < 0) ? 99 : posicion;
    }

function aplica_orden_usuarios()
    {
    var tabla = $("#id_listado_usuarios table.grid_usuarios");
    tabla.find("thead th span.flecha_orden").remove();
    if(global_ordenamiento == 0)
        return;
    var filas = tabla.find("tbody tr.fila_sesion");
    var total_filas = filas.length;
    var lista = [];
    for(var i=1; i<=total_filas; i++)
        {
        var fila = filas.eq(i-1);
        lista.push({fila: fila, valor: valor_orden_usuarios(fila, global_ordenamiento), posicion: i});
        }
    var signo = (global_direccion == 'ASC') ? 1 : -1;
    lista.sort(function(a, b)
        {
        if(a.valor < b.valor)
            return -1 * signo;
        if(a.valor > b.valor)
            return 1 * signo;
        return a.posicion - b.posicion;
        });
    var cuerpo = tabla.find("tbody");
    for(var i=1; i<=total_filas; i++)
        cuerpo.append(lista[i-1].fila);
    var flecha = (global_direccion == 'ASC') ? " &#9650;" : " &#9660;";
    tabla.find("thead th[data-columna='"+global_ordenamiento+"']").append('<span class="flecha_orden">'+flecha+'</span>');
    }

function filtrar_usuarios()
    {
    // BUSCAR: busca en los datos de la fila (no en el icono)
    var texto = $("#id_filtro_usuarios").val().toUpperCase();
    var visibles = 0;
    var total = 0;
    $("#id_listado_usuarios tr.fila_sin_resultados").remove();
    $("#id_listado_usuarios tr.fila_sesion").each(function()
        {
        total++;
        var fila = $(this).find('td').not('.td_opc').text().toUpperCase();
        if(fila.indexOf(texto) > -1)
            {
            $(this).show();
            visibles++;
            }
        else
            $(this).hide();
        });
    if(total > 0 && visibles == 0)
        $("#id_listado_usuarios table.grid_usuarios tbody").append('<tr class="fila_sin_resultados"><td colspan="9">Ninguna sesión coincide con la búsqueda</td></tr>');
    }

function destaca_fila_cambiada()
    {
    if(global_codigo_destacado == 0)
        return;
    $("#id_listado_usuarios tr.fila_sesion[data-codigo='"+global_codigo_destacado+"']").addClass("fila_recien_cambiada");
    global_codigo_destacado = 0;
    }

function abre_baja_sesion(codigo)
    {
    var fila = $("#id_listado_usuarios tr.fila_sesion[data-codigo='"+codigo+"']");
    if(fila.length == 0)
        return;
    global_codigo_sesion_baja = codigo;
    $("#id_baja_usuario").text(fila.attr("data-usuario"));
    $("#id_baja_username").text(fila.attr("data-username"));
    $("#id_baja_equipo").text(fila.attr("data-equipo")+"  ("+fila.attr("data-navegador")+")");
    $("#id_baja_pantalla").text(fila.attr("data-pantalla"));
    $("#id_baja_ingreso").text(fila.attr("data-ingreso"));
    $("#id_baja_actividad").text(fila.attr("data-actividad"));
    $("#id_motivo_baja").val("");
    $("#dialog_baja").dialog("open");
    $("#id_motivo_baja").focus();
    }

function valida_baja_sesion()
    {
    // Mismas validaciones y mensajes que da_de_baja_sesion_web_dsft (funciones_v2.php)
    var motivo = $("#id_motivo_baja").val().trim();
    if(global_codigo_sesion_baja <= 0)
        return "Por favor seleccione una sesión";
    if(motivo == "")
        return "Por favor ingrese el motivo";
    if(motivo.length > 200)
        return "El motivo no puede tener más de 200 caracteres";
    if($("#id_listado_usuarios tr.fila_sesion[data-codigo='"+global_codigo_sesion_baja+"']").attr("data-propia") == "1")
        return "No puede dar de baja la sesión que está usando";
    return "OK";
    }

function da_de_baja_sesion_web()
    {
    if(global_dando_baja == 1)
        return;
    var mensaje = valida_baja_sesion();
    if(mensaje != "OK")
        {
        messageBox(mensaje);
        return;
        }
    global_dando_baja = 1;
    $("#id_espera").show();
    var motivo = $("#id_motivo_baja").val().trim().toUpperCase();
    var url = "funciones_ajax.php?funcion=da_de_baja_sesion_web_dsft&parametro1="+global_codigo_sesion_baja+"&parametro2="+encodeURIComponent(motivo);
    var obj_ajax = $.get(url);
    obj_ajax.done(function(data, status)
        {
        global_dando_baja = 0;
        $("#id_espera").hide();
        data = String(data);
        if(data.substring(0, 2) == "OK")
            {
            global_codigo_destacado = global_codigo_sesion_baja;
            var nombre_usuario = escapar_html_dsft($("#id_baja_usuario").text());
            $("#dialog_baja").dialog("close");
            messageBox("La sesión de <strong>"+nombre_usuario+"</strong> quedó dada de baja.<br>Se cierra en su próxima renovación y la persona verá el aviso con el motivo.");
            actualiza_listado_usuarios(0);
            }
        else
            {
            messageBox(escapar_html_dsft(data.replace("ERROR: ", "")));
            }
        });
    obj_ajax.fail(function(jqxhr)
        {
        global_dando_baja = 0;
        $("#id_espera").hide();
        // Con 401 la sesion termino: ya sale el aviso "Sesion cerrada" de la barra
        if(jqxhr.status != 401)
            messageBox("No se pudo dar de baja la sesión. Intente de nuevo.");
        });
    }
</script>
</head>
<body class="metro">
    <header class="bg-dark" data-load="barra_navegacion.php"></header>

    <!-- LAYOUT PRINCIPAL -->
    <div id="id_layout_principal" style="display: flex; flex-direction: row; align-items: flex-start; margin-top:10px; flex: 1; min-height: 0; padding-bottom: 10px; box-sizing: border-box;">

        <!-- LISTADO DE SESIONES -->
        <div id="id_panel_usuarios" class="aida">
            <div class="ribbed-crimson" style="height: 2px;"></div>
            <span><center><strong><i class="icon-user-3 fg-darkRed"></i> USUARIOS CONECTADOS</strong></center></span>

            <!-- Barra de controles: ACTUALIZAR + MOSTRAR (izquierda) y BUSCAR local (derecha) -->
            <div style="padding: 5px 0; border-bottom: 1px solid #e0e0e0; background: #f9f9f9; overflow: hidden; flex-shrink: 0;">
                <div style="float: left; display: flex; align-items: center; gap: 8px;">
                    <button type="button" onclick="actualiza_listado_usuarios(1);" style="margin: 0; background-color: #ffffff; color: #000000; border: 1px solid #c0c0c0; padding: 4px 12px; cursor: pointer; font-size: 12px; font-weight: bold;">ACTUALIZAR</button>
                    <select id="id_filtro_mostrar" title="Sesiones que se muestran">
                        <option value="1">CONECTADOS AHORA</option>
                        <option value="2">SESIONES ABIERTAS</option>
                        <option value="3">HOY (TODAS)</option>
                        <option value="4">ÚLTIMOS 7 DÍAS (TODAS)</option>
                    </select>
                </div>
                <div style="float: right; margin-right: 10px;">
                    <i class="icon-search" style="color: #88010e; vertical-align: middle;"></i>
                    <input type="text" id="id_filtro_usuarios" class="input_pequeno" autocomplete="off" style="width: 190px; display: inline-block; vertical-align: middle;" placeholder="Buscar..." onkeyup="filtrar_usuarios();" />
                </div>
            </div>

            <!-- Resumen: politica de cierre y contadores -->
            <div class="resumen_usuarios">
                <div class="texto_politica">
                    <i class="icon-clock fg-darkRed"></i> CIERRE POR INACTIVIDAD: <strong><?php echo $texto_cierre_inactividad; ?></strong>
                    &middot; CADA PANTALLA ABIERTA AVISA CADA <?php echo intval($parametros_sesion['MINUTOSSENAL']); ?> MIN
                    <span id="id_nota_limite" style="display: none; color: #88010e;"> &middot; SE MUESTRAN LAS 2000 MÁS RECIENTES</span>
                </div>
                <div>
                    <span class="contador contador_conectados">CONECTADOS: <strong id="id_total_conectados">0</strong></span>
                    <span class="contador contador_inactivos">INACTIVOS: <strong id="id_total_inactivos">0</strong></span>
                    <span class="contador contador_desconectados">DESCONECTADOS: <strong id="id_total_desconectados">0</strong></span>
                    <span class="contador" title="Usuarios distintos conectados o inactivos">USUARIOS: <strong id="id_total_usuarios">0</strong></span>
                </div>
            </div>

            <!-- Listado dinamico (se llena via AJAX) -->
            <div id="id_listado_usuarios">
                <div style="text-align:center; padding:20px; color:#999;"><em>Cargando...</em></div>
            </div>
            <div class="pie_listado">Actualizado: <span id="id_hora_actualizacion">--</span> &middot; se actualiza solo cada minuto</div>
        </div>
    </div>

    <!-- DIALOGO DAR DE BAJA -->
    <div id="dialog_baja" title="Dar de baja la sesión">
        <div class="baja_cabecera">
            <div class="baja_usuario"><strong id="id_baja_usuario"></strong></div>
            <div id="id_baja_username" class="baja_username"></div>
        </div>
        <table class="baja_datos">
            <tr><td class="etiqueta"><strong>EQUIPO:</strong></td><td id="id_baja_equipo"></td></tr>
            <tr><td class="etiqueta"><strong>PANTALLA:</strong></td><td id="id_baja_pantalla"></td></tr>
            <tr><td class="etiqueta"><strong>INGRESO:</strong></td><td id="id_baja_ingreso"></td></tr>
            <tr><td class="etiqueta"><strong>ÚLTIMA ACTIVIDAD:</strong></td><td id="id_baja_actividad"></td></tr>
        </table>
        <div class="baja_etiqueta"><strong>MOTIVO</strong></div>
        <textarea id="id_motivo_baja" rows="3" maxlength="200" autocomplete="off"></textarea>
        <div class="baja_nota">La sesión se cierra en su próxima renovación: apenas la persona abra cualquier pantalla o, si tiene una abierta, en máximo <?php echo intval($parametros_sesion['MINUTOSSENAL']); ?> minutos. Verá un aviso con el motivo.</div>
    </div>

    <div id="dialog" title="Alerta"></div>
    <div id="id_espera"><strong><i class="icon-clock fg-white"></i></strong></div>

</body>
</html>
