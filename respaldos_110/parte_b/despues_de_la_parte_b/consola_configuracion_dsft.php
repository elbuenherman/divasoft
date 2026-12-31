<?php  
// =====================================================================
// consola_configuracion_dsft.php  (#106, parte 2)
// =====================================================================
// Configuracion del sistema, en tres bloques:
//   1. INTERRUPTORES DEL LECTOR: parametros generales 6 a 11, encendido / apagado.
//   2. PARAMETROS: las demas filas de parametros_generales, con sus valores.
//   3. ADJUNTOS DE CORREOS: cuantos hay en la base y en el disco, y el boton para
//      moverlos al disco ahora (lo mismo que hace cron_mueve_adjuntos.php cada noche).
// Cada cambio pide confirmacion SI / NO y queda en la trazabilidad (tipo de evento 20;
// las corridas de adjuntos, tipo 22).
// PERMISO DE LA HOJA: permiso con valor_sin_establecer_permiso = 'consola_configuracion_dsft.php' (66).
//                     Los pedidos al servidor exigen el mismo permiso. La opcion del menu, tambien.
// FUNCIONES (funciones_v2.php, bloques "#106"): lista_interruptores_configuracion_dsft,
//   cambiar_interruptor_configuracion_dsft, lista_parametros_configuracion_dsft,
//   grabar_parametro_configuracion_dsft, resumen_adjuntos_configuracion_dsft,
//   mover_adjuntos_configuracion_dsft, compactar_adjuntos_configuracion_dsft.
// Las validaciones son las mismas del servidor, con los mismos mensajes: la regla de cada valor
// viaja en su campo (data-tipo, data-minimo, data-maximo, data-obligatorio).
// jQuery 4: .done() y .fail(). La negrita de los datos va con <strong>.
// =====================================================================
include("variables_globales.php");
include("funciones.php");
include("funciones_v2.php");
include("valida_sesion.php");
// CHEQUEO PERMISOS: sin el permiso de la hoja vuelve a home.php (verifica_permisos_url corta la pagina)
verifica_permisos_url("consola_configuracion_dsft.php", $_SESSION['s_codigo']);
if(!usuario_tiene_permiso_hoja_dsft("consola_configuracion_dsft.php", $_SESSION['s_codigo']))
    exit;
$permiso[] = NULL;
consulta_permisos($_SESSION['s_codigo'], $permiso);
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1.0">
<?php include("css_v4.php"); ?>
<title><?php echo $titulo_hoja;?> - Configuración</title>
<!-- Funciones comunes (avisos y confirmaciones siempre encima). -->
<script src="js_comun_dsft.js?v=20270102"></script>
<style>
body.metro {
    background-color: #edededff !important;
    background-image: none !important;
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
.fg-darkRed { color: #88010e; }
/* ===== Bloques ===== */
#id_layout_configuracion {
    display: flex;
    flex-direction: row;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 8px;
    margin: 10px 8px 20px 8px;
    }
.bloque_configuracion {
    box-sizing: border-box;
    width: 690px;
    max-width: 100%;
    padding-bottom: 10px;
    }
.columna_configuracion {
    display: flex;
    flex-direction: column;
    gap: 8px;
    max-width: 100%;
    }
.contenido_bloque {
    padding: 8px 4px 0 4px;
    font-size: 12px;
    }
.mensaje_configuracion {
    text-align: center;
    padding: 18px;
    color: #88010e;
    font-size: 13px;
    }
.nota_bloque {
    font-size: 11px;
    color: #777777;
    padding: 2px 4px 6px 4px;
    line-height: 1.4;
    }
/* ===== Interruptores ===== */
.grid_configuracion {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    table-layout: fixed;
    }
.grid_configuracion thead th {
    font-size: 11px;
    padding: 7px 6px;
    text-align: center;
    border-right: 1px solid white;
    background-color: rgb(154, 22, 22);
    color: white;
    }
.grid_configuracion tbody td {
    font-size: 12px;
    padding: 7px 6px;
    border: none !important;
    border-bottom: 1px solid #e8e8e8 !important;
    background-color: #ffffff;
    vertical-align: middle;
    }
.grid_configuracion .td_centro { text-align: center; }
.grid_configuracion .td_descripcion { line-height: 1.4; }
.grid_configuracion .texto_apagado { color: #999999; }
.estado_encendido { color: #197563; font-size: 11px; letter-spacing: 0.3px; }
.estado_apagado { color: #888888; font-size: 11px; letter-spacing: 0.3px; }
a.control_interruptor {
    display: inline-block;
    width: 44px;
    height: 22px;
    border-radius: 11px;
    background-color: #c4c4c4;
    position: relative;
    vertical-align: middle;
    transition: background-color 0.15s ease;
    }
a.control_interruptor .perilla {
    position: absolute;
    top: 2px;
    left: 2px;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background-color: #ffffff;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
    transition: left 0.15s ease;
    }
a.control_interruptor.control_encendido { background-color: #197563; }
a.control_interruptor.control_encendido .perilla { left: 24px; }
/* ===== Parametros ===== */
.tarjeta_parametro {
    border: 1px solid #e0e0e0;
    background-color: #ffffff;
    padding: 8px 10px 10px 10px;
    margin-bottom: 8px;
    }
.tarjeta_parametro .titulo_parametro {
    font-size: 13px;
    color: #88010e;
    margin-bottom: 3px;
    }
.tarjeta_parametro .marca_solo_ver {
    font-size: 9.5px;
    color: #ffffff;
    background-color: #888888;
    padding: 1px 5px;
    border-radius: 2px;
    margin-left: 6px;
    vertical-align: 1px;
    }
.tarjeta_parametro .descripcion_parametro {
    font-size: 10.5px;
    color: #777777;
    line-height: 1.35;
    margin-bottom: 6px;
    word-wrap: break-word;
    }
.tarjeta_parametro .nota_parametro {
    font-size: 11px;
    color: #555555;
    background-color: #f7f7f7;
    border-left: 3px solid #88010e;
    padding: 4px 8px;
    margin-bottom: 6px;
    }
.valores_parametro {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    }
.valores_parametro td {
    padding: 3px 0;
    vertical-align: middle;
    }
.valores_parametro td.rotulo_valor {
    width: 46%;
    text-align: right;
    padding-right: 8px;
    color: #333333;
    }
.campo_parametro {
    width: 100%;
    font-size: 13px;
    font-family: inherit;
    padding: 5px 6px;
    border: 1px solid #c0c0c0;
    border-radius: 2px;
    box-sizing: border-box;
    text-transform: none;
    }
input.campo_parametro { height: 30px; }
textarea.campo_parametro { resize: vertical; }
.campo_parametro:focus {
    outline: none;
    border-color: #88010e;
    box-shadow: 0 0 3px rgba(136, 1, 14, 0.3);
    }
.campo_parametro[readonly] {
    background-color: #f4f4f4;
    color: #555555;
    border-color: #e0e0e0;
    }
.botones_parametro {
    text-align: right;
    margin-top: 8px;
    }
/* ===== Adjuntos ===== */
.resumen_adjuntos {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    }
.resumen_adjuntos td {
    padding: 4px 0;
    vertical-align: top;
    }
.resumen_adjuntos td.rotulo_resumen {
    width: 150px;
    color: #666666;
    }
.aviso_rojo {
    color: #ffffff;
    background-color: #88010e;
    padding: 8px 10px;
    margin-bottom: 8px;
    font-size: 12px;
    line-height: 1.4;
    word-wrap: break-word;
    }
#id_avance_adjuntos {
    display: none;
    margin-top: 10px;
    padding: 8px 10px;
    background-color: #f7f7f7;
    border-left: 3px solid #88010e;
    font-size: 12px;
    }
#id_barra_avance {
    height: 8px;
    background-color: #dddddd;
    margin: 6px 0;
    }
#id_barra_avance_llena {
    height: 8px;
    width: 0%;
    background-color: #197563;
    transition: width 0.3s ease;
    }
#id_fallas_avance {
    color: #88010e;
    font-size: 11px;
    margin-top: 4px;
    word-wrap: break-word;
    }
.lista_cambios {
    margin: 8px 0 0 0;
    padding-left: 18px;
    font-size: 12px;
    word-wrap: break-word;
    }
</style>
<script language="javascript">
var global_accion_confirmada = null;     // lo que se hace al tocar SI en la confirmacion
var global_moviendo_adjuntos = 0;        // 1 mientras el boton MOVER esta trabajando
var global_detener_adjuntos = 0;         // 1 cuando se toco DETENER: para al terminar la tanda en curso
var global_total_adjuntos = 0;           // los que habia listos al empezar (para el avance)
var global_movidos_adjuntos = 0;
var global_megas_adjuntos = 0;
var global_fallaron_adjuntos = 0;
var global_evento_adjuntos = 0;          // renglon de la corrida en la trazabilidad

function messageBox(texto)
    {
    $("#id_espera").hide();
    $("#dialog").html(texto);
    $("#dialog").dialog("open");
    }

function ancho_dialogo(ancho_maximo)
    {
    var ancho_disponible = $(window).width() - 20;
    if(ancho_disponible < ancho_maximo)
        return ancho_disponible;
    return ancho_maximo;
    }

// Confirmacion SI / NO: al tocar SI se ejecuta la accion
function pide_confirmacion(titulo, html, accion)
    {
    global_accion_confirmada = accion;
    $("#id_dialog_confirma").html(html);
    $("#id_dialog_confirma").dialog("option", "title", titulo);
    $("#id_dialog_confirma").dialog("open");
    }

$(document).ready(function()
    {
    $("#id_espera").hide();
    $("#id_dialog_confirma").dialog(
        {
        modal: true,
        width: ancho_dialogo(520),
        autoOpen: false,
        dialogClass: 'myTitleClass',
        buttons: [
            {text: "SI", class: 'cancelButton', click: function()
                {
                $(this).dialog("close");
                var accion = global_accion_confirmada;
                global_accion_confirmada = null;
                if(typeof accion == "function")
                    accion();
                }},
            {text: "NO", click: function() {global_accion_confirmada = null; $(this).dialog("close");}}
            ]
        });
    $("#dialog").dialog(
        {
        modal: true,
        width: ancho_dialogo(500),
        buttons: [{text: "Aceptar", class: 'cancelButton', click: function() {$(this).dialog("close");}}],
        autoOpen: false,
        dialogClass: 'myTitleClass'
        });
    carga_interruptores();
    carga_parametros();
    carga_resumen_adjuntos();
    carga_seguridad_funciones();
    });

// Carga un bloque (HTML del servidor) en su lugar
function carga_bloque(funcion, id_destino, al_terminar)
    {
    var obj_ajax = $.get("funciones_ajax.php?funcion=" + funcion);
    obj_ajax.done(function(data, status)
        {
        data = String(data);
        if(data.substring(0, 5) == "ERROR")
            $("#" + id_destino).html('<div class="mensaje_configuracion">' + escapar_html_dsft(data.substring(7)) + '</div>');
        else
            $("#" + id_destino).html(data);
        if(typeof al_terminar == "function")
            al_terminar();
        });
    obj_ajax.fail(function(jqxhr)
        {
        if(jqxhr.status != 401)
            $("#" + id_destino).html('<div class="mensaje_configuracion">No se pudo cargar. Intente de nuevo.</div>');
        });
    }

function carga_interruptores()
    {
    carga_bloque("lista_interruptores_configuracion_dsft", "id_lista_interruptores", null);
    }

function carga_parametros()
    {
    carga_bloque("lista_parametros_configuracion_dsft", "id_lista_parametros", null);
    }

function carga_resumen_adjuntos()
    {
    carga_bloque("resumen_adjuntos_configuracion_dsft", "id_resumen_adjuntos", actualiza_boton_mover);
    }

// ===== #110 (parte B): SEGURIDAD DE FUNCIONES (parametro 14) =====
function carga_seguridad_funciones()
    {
    carga_bloque("seguridad_funciones_configuracion_dsft", "id_seguridad_funciones", null);
    }

function pide_cambio_seguridad(modo)
    {
    var fila = $("#id_tabla_seguridad tr.fila_seguridad[data-modo='" + modo + "']");
    if(fila.length == 0 || $("#id_datos_seguridad").attr("data-existe") != "1")
        return;
    var html = "¿Pasar la seguridad de funciones a <strong>" + modo + " = " + escapar_html_dsft(fila.attr("data-titulo")) + "</strong>?";
    html += '<div style="margin-top: 8px; padding: 6px 10px; background-color: #f7f7f7; border-left: 3px solid #88010e; font-size: 12px; line-height: 1.4;">' + escapar_html_dsft($.trim(fila.find(".td_descripcion").text())) + '</div>';
    html += '<div style="margin-top: 8px; font-size: 11px; color: #777777;">Vale desde el próximo pedido de cada pantalla. Queda anotado en la trazabilidad.</div>';
    pide_confirmacion("Seguridad de funciones", html, function()
        {
        cambia_seguridad(modo);
        });
    }

function cambia_seguridad(modo)
    {
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=cambiar_seguridad_funciones_dsft", {modo: modo});
    obj_ajax.done(function(data, status)
        {
        $("#id_espera").hide();
        data = String(data);
        if(data.substring(0, 2) == "OK")
            {
            aviso_breve("Seguridad de funciones: " + escapar_html_dsft(data.replace("OK: ", "")), null);
            carga_seguridad_funciones();
            }
        else
            messageBox(escapar_html_dsft(data.replace("ERROR: ", "")));
        });
    obj_ajax.fail(function(jqxhr)
        {
        $("#id_espera").hide();
        messageBox((jqxhr && jqxhr.status == 403) ? "No tiene permiso para esta acción." : "No se pudo cambiar la seguridad de funciones");
        });
    }

// ===== INTERRUPTORES =====
function pide_cambio_interruptor(codigo)
    {
    var fila = $("#id_tabla_interruptores tr.fila_interruptor[data-codigo='" + codigo + "']");
    if(fila.length == 0 || fila.attr("data-existe") != "1")
        return;
    var encender = (fila.attr("data-encendido") == "1") ? "0" : "1";
    var html = "¿" + ((encender == "1") ? "<strong>ENCENDER</strong>" : "<strong>APAGAR</strong>") + " el interruptor <strong>" + codigo + "</strong> del lector?";
    html += '<div style="margin-top: 8px; padding: 6px 10px; background-color: #f7f7f7; border-left: 3px solid #88010e; font-size: 12px; line-height: 1.4;">' + escapar_html_dsft(fila.attr("data-descripcion")) + '</div>';
    html += '<div style="margin-top: 8px; font-size: 11px; color: #777777;">Vale para las facturas que se lean desde ahora. Queda anotado en la trazabilidad.</div>';
    pide_confirmacion((encender == "1") ? "Encender interruptor" : "Apagar interruptor", html, function()
        {
        cambia_interruptor(codigo, encender);
        });
    }

function cambia_interruptor(codigo, encender)
    {
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=cambiar_interruptor_configuracion_dsft", {codigo: codigo, encender: encender});
    obj_ajax.done(function(data, status)
        {
        $("#id_espera").hide();
        data = String(data);
        if(data.substring(0, 2) == "OK")
            {
            aviso_breve("Interruptor " + codigo + " " + ((encender == "1") ? "encendido" : "apagado"), $("#id_interruptor_" + codigo)[0]);
            carga_interruptores();
            }
        else
            messageBox(escapar_html_dsft(data.replace("ERROR: ", "")));
        });
    obj_ajax.fail(function(jqxhr)
        {
        $("#id_espera").hide();
        if(jqxhr.status != 401)
            messageBox("No se pudo cambiar el interruptor. Intente de nuevo.");
        });
    }

// ===== PARAMETROS =====
// Valida un valor contra su regla. Devuelve "OK" o el mensaje. Es la misma de
// valida_valor_configuracion_dsft (funciones_v2.php), con los mismos mensajes.
function valida_valor_configuracion(tipo, rotulo, valor, minimo, maximo, obligatorio)
    {
    valor = String(valor).trim();
    if(valor.length > 2000)
        return rotulo + ": no puede tener más de 2000 caracteres";
    if(tipo == "ENTERO")
        {
        if(!/^[0-9]{1,6}$/.test(valor) || parseInt(valor, 10) < minimo || parseInt(valor, 10) > maximo)
            return rotulo + ": debe ser un número entero entre " + minimo + " y " + maximo;
        return "OK";
        }
    if(tipo == "DECIMAL")
        {
        if(!/^[0-9]{1,4}(\.[0-9]{1,2})?$/.test(valor) || parseFloat(valor) < minimo || parseFloat(valor) > maximo)
            return rotulo + ": debe ser un número entre " + minimo + " y " + maximo + " (hasta 2 decimales, con punto)";
        return "OK";
        }
    if(tipo == "SINO")
        {
        if(valor !== "1" && valor !== "0")
            return rotulo + ": debe ser 1 o 0";
        return "OK";
        }
    if(tipo == "RUTA")
        {
        if(valor == "")
            return rotulo + ": no puede quedar vacía";
        if(valor.substring(0, 1) != "/")
            return rotulo + ": tiene que ser una ruta completa (empieza con /)";
        if(valor.indexOf("..") > -1)
            return rotulo + ": no puede tener \"..\"";
        return "OK";
        }
    if(obligatorio == 1 && valor == "")
        return rotulo + ": no puede quedar vacío";
    return "OK";
    }

function valida_parametro(codigo)
    {
    var campos = $("#id_parametro_" + codigo + " .campo_parametro");
    var total = campos.length;
    for(var i=1; i<=total; i++)
        {
        var campo = campos.eq(i-1);
        var mensaje = valida_valor_configuracion(campo.attr("data-tipo"), campo.attr("data-rotulo"), campo.val(), parseInt(campo.attr("data-minimo"), 10), parseInt(campo.attr("data-maximo"), 10), parseInt(campo.attr("data-obligatorio"), 10));
        if(mensaje != "OK")
            return mensaje;
        }
    // Sesiones web: DESCONECTADO nunca con menos de dos avisos de la barra
    if(codigo == 12)
        {
        var minutos_aviso = parseInt($("#id_valor_12_2").val(), 10);
        var minutos_desconectado = parseInt($("#id_valor_12_3").val(), 10);
        if(minutos_desconectado < minutos_aviso * 2)
            return "Minutos sin aviso para mostrar DESCONECTADO: no puede ser menos de dos avisos de la barra (" + (minutos_aviso * 2) + " minutos)";
        }
    return "OK";
    }

function pide_grabar_parametro(codigo)
    {
    var tarjeta = $("#id_parametro_" + codigo);
    if(tarjeta.length == 0 || tarjeta.attr("data-solo-ver") == "1")
        return;
    var mensaje = valida_parametro(codigo);
    if(mensaje != "OK")
        {
        messageBox(escapar_html_dsft(mensaje));
        return;
        }
    var campos = tarjeta.find(".campo_parametro");
    var total = campos.length;
    var valores = {};
    var cambios = "";
    for(var i=1; i<=total; i++)
        {
        var campo = campos.eq(i-1);
        var valor = String(campo.val()).trim();
        valores[campo.attr("data-numero")] = valor;
        if(valor !== String(campo.attr("data-original")))
            cambios += "<li><strong>" + escapar_html_dsft(campo.attr("data-rotulo")) + ":</strong> " + escapar_html_dsft(campo.attr("data-original")) + " &rarr; <strong>" + escapar_html_dsft(valor) + "</strong></li>";
        }
    if(cambios == "")
        {
        messageBox("No hay cambios para grabar");
        return;
        }
    var html = "¿Grabar estos cambios en <strong>" + escapar_html_dsft(tarjeta.attr("data-titulo")) + "</strong>?";
    html += '<ul class="lista_cambios">' + cambios + '</ul>';
    html += '<div style="margin-top: 8px; font-size: 11px; color: #777777;">Queda anotado en la trazabilidad.</div>';
    pide_confirmacion("Grabar parámetro", html, function()
        {
        graba_parametro(codigo, valores);
        });
    }

function graba_parametro(codigo, valores)
    {
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=grabar_parametro_configuracion_dsft", {codigo: codigo, valores: JSON.stringify(valores)});
    obj_ajax.done(function(data, status)
        {
        $("#id_espera").hide();
        data = String(data);
        if(data.substring(0, 2) == "OK")
            {
            aviso_breve("Parámetro " + codigo + " grabado", $("#id_parametro_" + codigo)[0]);
            carga_parametros();
            if(codigo == 13)
                carga_resumen_adjuntos();
            }
        else
            messageBox(escapar_html_dsft(data.replace("ERROR: ", "")));
        });
    obj_ajax.fail(function(jqxhr)
        {
        $("#id_espera").hide();
        if(jqxhr.status != 401)
            messageBox("No se pudo grabar el parámetro. Intente de nuevo.");
        });
    }

// ===== ADJUNTOS =====
function actualiza_boton_mover()
    {
    var datos = $("#id_datos_adjuntos");
    var listos = (datos.length == 1) ? parseInt(datos.attr("data-listos"), 10) : 0;
    var carpeta_ok = (datos.length == 1 && datos.attr("data-carpeta-ok") == "1");
    var se_puede = (listos > 0 && carpeta_ok && datos.attr("data-error") == "" && global_moviendo_adjuntos == 0);
    $("#id_boton_mover_adjuntos").prop("disabled", !se_puede).css("opacity", se_puede ? "1" : "0.45");
    }

function pide_mover_adjuntos()
    {
    if(global_moviendo_adjuntos == 1)
        return;
    var datos = $("#id_datos_adjuntos");
    if(datos.length == 0)
        return;
    if(datos.attr("data-carpeta-ok") != "1")
        {
        messageBox("La carpeta del disco no está lista: revise el aviso en rojo.");
        return;
        }
    var listos = parseInt(datos.attr("data-listos"), 10);
    if(listos <= 0)
        {
        messageBox("No hay adjuntos listos para moverse");
        return;
        }
    var html = "¿Mover ahora al disco del servidor <strong>" + formato_numero_dsft(listos, 0) + " adjuntos</strong> (" + escapar_html_dsft(datos.attr("data-megas-listos")) + " MB)?";
    html += '<div style="margin-top: 8px; font-size: 12px; line-height: 1.4;">Son los de correos con más de ' + parseInt(datos.attr("data-meses"), 10) + ' meses. Cada archivo se comprueba antes de quitarlo de la base. Se puede detener en cualquier momento: lo ya movido queda movido.</div>';
    pide_confirmacion("Mover adjuntos al disco", html, function()
        {
        empieza_mover_adjuntos(listos);
        });
    }

function empieza_mover_adjuntos(listos)
    {
    global_moviendo_adjuntos = 1;
    global_detener_adjuntos = 0;
    global_total_adjuntos = listos;
    global_movidos_adjuntos = 0;
    global_megas_adjuntos = 0;
    global_fallaron_adjuntos = 0;
    global_evento_adjuntos = 0;
    $("#id_fallas_avance").text("");
    $("#id_boton_detener_adjuntos").show().prop("disabled", false).text("DETENER");
    $("#id_avance_adjuntos").show();
    actualiza_boton_mover();
    muestra_avance_adjuntos("Moviendo…");
    tanda_mover_adjuntos(0);
    }

function muestra_avance_adjuntos(texto)
    {
    var hechos = global_movidos_adjuntos + global_fallaron_adjuntos;
    var porcentaje = (global_total_adjuntos > 0) ? Math.min(100, Math.round(hechos * 100 / global_total_adjuntos)) : 0;
    var linea = "<strong>" + formato_numero_dsft(global_movidos_adjuntos, 0) + "</strong> de <strong>" + formato_numero_dsft(global_total_adjuntos, 0) + "</strong> adjuntos movidos (" + global_megas_adjuntos.toFixed(1) + " MB)";
    if(global_fallaron_adjuntos > 0)
        linea += ", <strong>" + formato_numero_dsft(global_fallaron_adjuntos, 0) + "</strong> no se pudieron mover";
    $("#id_texto_avance").html(linea + ". " + escapar_html_dsft(texto));
    $("#id_barra_avance_llena").css("width", porcentaje + "%");
    }

function tanda_mover_adjuntos(desde)
    {
    var obj_ajax = $.post("funciones_ajax.php?funcion=mover_adjuntos_configuracion_dsft", {desde: desde, evento: global_evento_adjuntos});
    obj_ajax.done(function(data, status)
        {
        var tanda = null;
        try
            {
            tanda = JSON.parse(data);
            }
        catch(error)
            {
            tanda = null;
            }
        if(tanda === null || parseInt(tanda.OK, 10) != 1)
            {
            termina_mover_adjuntos((tanda !== null && tanda.ERROR) ? tanda.ERROR : "El servidor no respondió bien: se detuvo.", 0);
            return;
            }
        global_movidos_adjuntos += parseInt(tanda.MOVIDOS, 10);
        global_megas_adjuntos += parseFloat(tanda.BYTES) / 1048576;
        global_fallaron_adjuntos += parseInt(tanda.FALLARON, 10);
        global_evento_adjuntos = parseInt(tanda.EVENTO, 10);
        if(tanda.ERRORES && tanda.ERRORES.length > 0)
            $("#id_fallas_avance").text("Última falla: " + tanda.ERRORES[tanda.ERRORES.length - 1]);
        if(parseInt(tanda.TERMINO, 10) == 1)
            {
            termina_mover_adjuntos("", parseInt(tanda.COMPACTAR, 10));
            return;
            }
        if(global_detener_adjuntos == 1)
            {
            termina_mover_adjuntos("Detenido: lo ya movido queda movido. Faltan " + formato_numero_dsft(parseInt(tanda.FALTAN, 10), 0) + ".", 0);
            return;
            }
        muestra_avance_adjuntos("Moviendo…");
        tanda_mover_adjuntos(parseInt(tanda.ULTIMO, 10));
        });
    obj_ajax.fail(function(jqxhr)
        {
        if(jqxhr.status != 401)
            termina_mover_adjuntos("Se perdió la comunicación con el servidor: se detuvo. Lo ya movido queda movido.", 0);
        });
    }

function detiene_mover_adjuntos()
    {
    if(global_moviendo_adjuntos == 0)
        return;
    global_detener_adjuntos = 1;
    $("#id_boton_detener_adjuntos").prop("disabled", true).text("DETENIENDO…");
    }

function termina_mover_adjuntos(texto, compactar)
    {
    $("#id_boton_detener_adjuntos").hide();
    if(texto == "" && compactar == 1 && global_movidos_adjuntos > 0)
        {
        // Para que el espacio se libere de verdad en la base
        muestra_avance_adjuntos("Compactando la tabla para liberar el espacio…");
        var obj_ajax = $.post("funciones_ajax.php?funcion=compactar_adjuntos_configuracion_dsft", {evento: global_evento_adjuntos});
        obj_ajax.done(function(data, status)
            {
            var respuesta = null;
            try
                {
                respuesta = JSON.parse(data);
                }
            catch(error)
                {
                respuesta = null;
                }
            cierra_mover_adjuntos((respuesta !== null && parseInt(respuesta.OK, 10) == 1) ? "Terminado. " + respuesta.TEXTO + "." : "Terminado. La tabla no se pudo compactar ahora: lo hará el proceso de la noche.");
            });
        obj_ajax.fail(function(jqxhr)
            {
            if(jqxhr.status != 401)
                cierra_mover_adjuntos("Terminado. La tabla no se pudo compactar ahora: lo hará el proceso de la noche.");
            });
        return;
        }
    cierra_mover_adjuntos((texto == "") ? "Terminado." : texto);
    }

function cierra_mover_adjuntos(texto)
    {
    global_moviendo_adjuntos = 0;
    muestra_avance_adjuntos(texto);
    carga_resumen_adjuntos();
    }
</script>
</head>
<body class="metro">
    <header class="bg-dark" data-load="barra_navegacion.php"></header>

    <!-- LAYOUT PRINCIPAL: interruptores y adjuntos a la izquierda, parametros a la derecha -->
    <div id="id_layout_configuracion">

        <div class="columna_configuracion">
            <!-- ===== INTERRUPTORES DEL LECTOR ===== -->
            <div id="id_bloque_interruptores" class="aida bloque_configuracion">
                <div class="ribbed-crimson" style="height: 2px;"></div>
                <span><center><strong><i class="icon-switch fg-darkRed"></i> INTERRUPTORES DEL LECTOR</strong></center></span>
                <div class="contenido_bloque">
                    <div class="nota_bloque">Encienden o apagan partes del lector de facturas. Cada cambio pide confirmación y queda en la trazabilidad.</div>
                    <div id="id_lista_interruptores"><div style="text-align:center; padding:20px; color:#999;"><em>Cargando...</em></div></div>
                </div>
            </div>

            <!-- ===== #110 (parte B): SEGURIDAD DE FUNCIONES ===== -->
            <div id="id_bloque_seguridad" class="aida bloque_configuracion">
                <div class="ribbed-crimson" style="height: 2px;"></div>
                <span><center><strong><i class="icon-locked fg-darkRed"></i> SEGURIDAD DE FUNCIONES</strong></center></span>
                <div class="contenido_bloque">
                    <div class="nota_bloque">Cada función del servidor exige el permiso de una de las consolas que la usan (parámetro 14). Empieza solo registrando: cuando la lista de abajo esté limpia, se puede pasar a BLOQUEA. El cambio pide confirmación y queda en la trazabilidad.</div>
                    <div id="id_seguridad_funciones"><div style="text-align:center; padding:20px; color:#999;"><em>Cargando...</em></div></div>
                </div>
            </div>

            <!-- ===== ADJUNTOS DE CORREOS ===== -->
            <div id="id_bloque_adjuntos" class="aida bloque_configuracion">
                <div class="ribbed-crimson" style="height: 2px;"></div>
                <span><center><strong><i class="icon-cloud-2 fg-darkRed"></i> ADJUNTOS DE CORREOS</strong></center></span>
                <div class="contenido_bloque">
                    <div class="nota_bloque">Los PDF y Excel de los correos viejos pasan de la base al disco del servidor. Para quien usa el sistema no cambia nada: se abren igual. Cada noche lo hace solo el proceso programado.</div>
                    <div id="id_resumen_adjuntos"><div style="text-align:center; padding:20px; color:#999;"><em>Cargando...</em></div></div>
                    <div style="text-align: right; margin-top: 10px;">
                        <button type="button" id="id_boton_detener_adjuntos" class="button bg-gray bg-hover-darkGray fg-white" style="display: none; margin-right: 5px;" onclick="detiene_mover_adjuntos();">DETENER</button>
                        <button type="button" id="id_boton_mover_adjuntos" class="button bg-darkRed bg-hover-red fg-white" onclick="pide_mover_adjuntos();" disabled style="opacity: 0.45;">MOVER ADJUNTOS AL DISCO AHORA</button>
                    </div>
                    <div id="id_avance_adjuntos">
                        <div id="id_texto_avance"></div>
                        <div id="id_barra_avance"><div id="id_barra_avance_llena"></div></div>
                        <div id="id_fallas_avance"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===== PARAMETROS ===== -->
        <div id="id_bloque_parametros" class="aida bloque_configuracion">
            <div class="ribbed-crimson" style="height: 2px;"></div>
            <span><center><strong><i class="icon-cog fg-darkRed"></i> PARÁMETROS</strong></center></span>
            <div class="contenido_bloque">
                <div class="nota_bloque">Los demás parámetros generales del sistema. Cada cambio pide confirmación y queda en la trazabilidad.</div>
                <div id="id_lista_parametros"><div style="text-align:center; padding:20px; color:#999;"><em>Cargando...</em></div></div>
            </div>
        </div>

    </div>

    <!-- DIALOGOS -->
    <div id="id_dialog_confirma" title="Confirmar"></div>
    <div id="dialog" title="Alerta"></div>
    <div id="id_espera"><strong><i class="icon-clock fg-white"></i></strong></div>

</body>
</html>
