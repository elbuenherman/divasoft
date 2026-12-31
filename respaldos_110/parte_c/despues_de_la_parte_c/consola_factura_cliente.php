<?php     
include("variables_globales.php");
include("funciones.php");
include("funciones_v2.php");
include("valida_sesion.php");
// #093: ENTRADA A LA HOJA. Sin el permiso de esta hoja (60, el del consolidado: el invoice se abre desde ahi) vuelve a
// home.php, como las hojas de siempre. Antes solo se ocultaba en el menu.
// Para volver atras: restaurar este archivo desde respaldos_093.
verifica_permisos_url("consola_consolidado.php", $_SESSION['s_codigo']);
// CHEQUEO PERMISOS (igual que consola_consolidado.php).
$permiso[] = NULL;
consulta_permisos($_SESSION['s_codigo'], $permiso);
$usuario_web = $_SESSION['s_codigo'];

$fecha_hoy      = date("Y-m-d");
$fecha_hora_hoy = date("Y-m-d H:i:s");
// El <title> lo usa antes de incluir css_v4.php (que tambien lo define).
$titulo_hoja    = "DIVASOFT";

// Conectar a la BD para leer la cabecera del invoice y los catalogos inline.
$link = mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
mysqli_query($link, "SET CHARACTER SET utf8");

$codigo_factura_cliente = isset($_GET["codigo"]) ? (int)$_GET["codigo"] : 0;

// Cabecera del invoice.
$sql_cab = "SELECT CODIGO AS CODIGO, NUMEROINVOICE AS NUMEROINVOICE,
    FECHAINVOICE AS FECHAINVOICE, FECHAVUELO AS FECHAVUELO,
    NOMBREMARCACION AS NOMBREMARCACION, PAIS AS PAIS, LABEL AS LABEL,
    AWB AS AWB, CODIGOCONSOLIDADO AS CODIGOCONSOLIDADO
    FROM factura_cliente
    WHERE CODIGO = ".$codigo_factura_cliente."
      AND ESTADO >= 0";
$res_cab   = mysqli_query($link, $sql_cab);
$cab       = ($res_cab && mysqli_num_rows($res_cab) > 0) ? mysqli_fetch_assoc($res_cab) : null;

// #083, #084: invoice transmitido al balance: etiqueta EN BALANCE (azul, o
// naranja "con cambios" si lo que iria hoy al balance ya no es lo
// transmitido). La cabecera, las lineas y los cobros se pueden corregir; la
// transmision siguiente actualiza el balance. Borrarlo no (lo frena el
// servidor). La etiqueta se repinta con cada recarga del detalle.
$estado_balance = ($cab !== null) ? estado_balance_invoice_dsft($codigo_factura_cliente) : array("TRANSMITIDO" => 0, "CAMBIOS" => 0, "TEXTO" => "", "TITULO" => "", "URL" => "");

// Title del sobre (#082): el ultimo envio por correo de este invoice.
$titulos_correo = ($cab !== null) ? titulos_envio_correo_dsft("INVOICE", "CODIGOFACTURACLIENTE", array($codigo_factura_cliente)) : array();
$titulo_correo  = isset($titulos_correo[$codigo_factura_cliente]) ? $titulos_correo[$codigo_factura_cliente] : "Enviar por correo";

// Opciones de tipo de cobro (para el dialog "Agregar cobro"). Se vuelcan inline
// en el <select> estatico del dialog (el placeholder ya es la primera opcion).
$sql_tipos_cobro          = "SELECT CODIGO, NOMBRE FROM tipo_cobro WHERE ESTADO = 1 ORDER BY NOMBRE";
$res_tipos_cobro          = mysqli_query($link, $sql_tipos_cobro);
$opciones_tipo_cobro_form = "";
if($res_tipos_cobro)
    {
    $total_tipos_cobro = mysqli_num_rows($res_tipos_cobro);
    for($i=1; $i<=$total_tipos_cobro; $i++)
        {
        $tc                        = mysqli_fetch_assoc($res_tipos_cobro);
        $opciones_tipo_cobro_form .= '<option value="'.(int)$tc["CODIGO"].'">'
            .htmlspecialchars((string)$tc["NOMBRE"], ENT_QUOTES, "UTF-8")
            .'</option>';
        }
    }

// Valores de cabecera para el header (o vacios si no se encontro el invoice).
$num_invoice = ($cab !== null) ? htmlspecialchars((string)$cab["NUMEROINVOICE"], ENT_QUOTES, "UTF-8") : "";
$ship_date   = ($cab !== null) ? htmlspecialchars((string)$cab["FECHAVUELO"], ENT_QUOTES, "UTF-8") : "";
$customer    = ($cab !== null) ? htmlspecialchars(strtoupper((string)$cab["NOMBREMARCACION"]), ENT_QUOTES, "UTF-8") : "";
$address     = ($cab !== null) ? htmlspecialchars(strtoupper((string)$cab["PAIS"]), ENT_QUOTES, "UTF-8") : "";
$label       = ($cab !== null) ? htmlspecialchars(strtoupper((string)$cab["LABEL"]), ENT_QUOTES, "UTF-8") : "";
$awb         = ($cab !== null) ? htmlspecialchars((string)$cab["AWB"], ENT_QUOTES, "UTF-8") : "";
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1.0">
<title><?php echo $titulo_hoja;?> - Invoice Cliente</title>
<?php include("css_v4.php"); ?>
<script language="javascript" src="controles_especiales.js"></script>
<script type="text/javascript" src="js/jquery.mask.min.js"></script>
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
  
/* Fix para que Select2 no se corte dentro de dialogs jQuery UI */
.ui-dialog .ui-dialog-content { overflow: visible !important; }
 
/* Header del invoice. */ 
.invoice_wrap {
    max-width: 1150px;
    margin: 15px 0 15px 5px;
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 6px;
    padding: 18px 22px;
    box-shadow: 0 1px 4px rgba(0,0,0,0.08);
    }
.invoice_header {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    border-bottom: 2px solid #88010e;
    padding-bottom: 10px;
    margin-bottom: 6px;
    }
.invoice_empresa {
    font-size: 12px;
    color: #555;
    line-height: 1.5;
    }
.invoice_empresa .titulo {
    font-weight: bold;
    color: #88010e;
    font-size: 15px;
    }
.invoice_datos {
    font-size: 12px;
    line-height: 1.9;
    }
.invoice_datos .etq {
    font-weight: bold;
    color: #88010e;
    display: inline-block;
    min-width: 120px;
    }
.invoice_datos input[type="text"] {
    font-size: 12px;
    padding: 3px 6px;
    border: 1px solid #c0c0c0;
    border-radius: 2px;
    }
.celda_editable_fc:hover {
    background-color: rgba(136,1,14,0.08) !important;
    }
/* #083, #084: invoice transmitido al balance. */
.etiqueta_balance {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 3px;
    background: #1565c0;
    color: #fff;
    font-size: 11px;
    font-weight: bold;
    vertical-align: middle;
    cursor: default;
    }   
/* EN BALANCE (con cambios): se actualiza al transmitir el consolidado. */
.etiqueta_balance.etiqueta_balance_cambios {
    background: #d4890e;
    }
/* #104 (A7): la etiqueta es un boton (un enlace) que abre Balances en la
   cuenta del cliente; conserva sus colores. */
a.etiqueta_balance,
a.etiqueta_balance:hover,
a.etiqueta_balance:visited,
a.etiqueta_balance:focus {
    color: #fff !important;
    cursor: pointer;
    text-decoration: none;
    }
   
/* Select2. */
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

/* Flatpickr - estilo crimson. */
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
</style>
<script language="javascript">
var global_codigo_factura       = <?php echo (int)$codigo_factura_cliente; ?>;
// #103 (punto 7): el consolidado del invoice, para el boton CERRAR.
var global_consolidado_invoice  = <?php echo ($cab !== null) ? (int)$cab["CODIGOCONSOLIDADO"] : 0; ?>;
var global_cerrando_invoice     = false;   // #103: CERRAR ya esta en marcha
var global_codigo_usuario       = <?php echo (int)$_SESSION['s_codigo']; ?>;
var flatpickr_shipdate          = null;
var global_enviando_correo      = false;   // #082: mientras envia, el sobre no se puede volver a apretar
var global_huella_alertas_correo = "";     // #098: las alertas que la persona vio en el dialogo del correo
var global_alertas_cambiaron    = false;   // #098: el envio se detuvo porque las alertas cambiaron
var global_transmitido          = <?php echo (int)$estado_balance["TRANSMITIDO"]; ?>;   // #083, #084: en el balance (se puede corregir)

function messageBox(texto)
    {
    $("#id_espera").hide();
    $("#dialog").html(texto);
    $("#dialog").dialog("open");
    }

// ===== Cargar / recargar el detalle completo (grid + cobros + totales) =====
function cargar_detalle()
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=detalle_factura_cliente_dsft"
        + "&parametro1=" + global_codigo_factura;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        $("#id_detalle_invoice").html(data);
        pintar_etiqueta_balance_invoice();
        });
    }

// #084: la etiqueta EN BALANCE se repinta con el dato que trae el detalle
// (html_estado_balance_invoice_dsft): azul, naranja "con cambios" o nada.
function pintar_etiqueta_balance_invoice()
    {
    var estado = $("#id_estado_balance_invoice");
    if(estado.length == 0)
        return;
    global_transmitido = parseInt(estado.attr("data-transmitido")) || 0;
    var etiqueta = $("#id_etiqueta_balance_invoice");
    if(global_transmitido != 1)
        {
        etiqueta.hide();
        $("#id_icono_balance_invoice").hide();
        return;
        }
    etiqueta.text(estado.attr("data-texto"))
        .attr("title", estado.attr("data-titulo"))
        .toggleClass("etiqueta_balance_cambios", parseInt(estado.attr("data-cambios")) == 1)
        .show();
    // #104 (A7): la etiqueta abre Balances en la cuenta del cliente, y al lado
    // va el icono de trazabilidad del balance.
    var url = estado.attr("data-url") || "";
    if(url != "")
        etiqueta.attr("href", url);
    else
        etiqueta.removeAttr("href");
    $("#id_icono_balance_invoice").show();
    }

// ===== Edicion inline de celdas del grid =====
$(document).on("click", ".celda_editable_fc", function()
    {
    var td = $(this);
    if(td.find("input").length > 0)
        return; // ya editando

    var valor_actual = td.text().trim();
    var alinear      = (td.hasClass("celda_cm_fc") || td.data("campo") == "PRECIOUNITARIO") ? "right" : "left";
    // El valor se pone con .val() y .attr(), no dentro del HTML: una variedad
    // con comillas o "<" rompia el input o se interpretaba como HTML (#073).
    var input = $('<input type="text" style="width:90%; font-size:11px;">');
    input.css("text-align", alinear).val(valor_actual).attr("data-orig", valor_actual);
    td.empty().append(input);
    td.find("input").focus().select();
    });

$(document).on("blur", ".celda_editable_fc input", function()
    {
    var input  = $(this);
    var td     = input.closest(".celda_editable_fc");
    var codigo = td.data("codigo");
    var campo  = td.data("campo");
    var valor  = input.val().trim();
    var orig   = String(input.data("orig"));

    if(valor == orig)
        {
        cargar_detalle(); // sin cambios: restaurar vista
        return;
        }
    guardar_celda(codigo, campo, valor);
    });

$(document).on("keydown", ".celda_editable_fc input", function(e)
    {
    if(e.which == 13)
        $(this).blur();
    else if(e.which == 27)
        cargar_detalle();
    });

function guardar_celda(codigo, campo, valor)
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=actualizar_celda_detalle_factura_cliente_dsft"
        + "&parametro1=" + codigo
        + "&parametro2=" + encodeURIComponent(campo)
        + "&parametro3=" + encodeURIComponent(valor);
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        var resp = data.trim();
        if(resp.indexOf("ERROR:") === 0)
            messageBox(resp);
        cargar_detalle();
        });
    }

// ===== Header editable: INVOICE NUM y SHIP DATE =====
function guardar_cabecera(campo, valor)
    {
    var url = "funciones_ajax.php?funcion=actualizar_cabecera_factura_cliente_dsft"
        + "&parametro1=" + global_codigo_factura
        + "&parametro2=" + encodeURIComponent(campo)
        + "&parametro3=" + encodeURIComponent(valor);
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        var resp = data.trim();
        if(resp.indexOf("ERROR:") === 0)
            messageBox(resp);
        else if(global_transmitido == 1)
            cargar_detalle(); // #084: el numero puede dejarlo "con cambios"
        });
    }

// ===== Cobros =====
// El dialog es un div estatico inicializado en document.ready (autoOpen:false).
// Aqui solo se limpian los campos y se abre.
// #103 (punto 7): boton CERRAR. Primero termina lo que este en edicion (al
// quitarle el foco, la celda o el dato de cabecera se graba) y espera a que no
// quede ningun pedido en curso. Despues cierra la pestana, que es como abre el
// invoice la consola de Consolidados (window.open). Si la pestana no se puede
// cerrar (se abrio escribiendo la direccion, o el navegador no lo permite), va
// a la consola de Consolidados en el consolidado de este invoice.
function cerrar_invoice()
    {
    // Una sola vez: el boton llama al apretar y al soltar (ver su comentario).
    if(global_cerrando_invoice)
        return;
    global_cerrando_invoice = true;
    if(document.activeElement && document.activeElement !== document.body && typeof document.activeElement.blur == "function")
        document.activeElement.blur();
    var intentos = 0;
    var espera   = setInterval(function()
        {
        intentos++;
        if($.active > 0 && intentos < 100)
            return;
        clearInterval(espera);
        var destino = "consola_consolidado.php" + ((global_consolidado_invoice > 0) ? "?codigo=" + global_consolidado_invoice : "");
        if(window.opener && !window.opener.closed)
            window.close();
        // Si la pestana sigue abierta, se navega.
        setTimeout(function()
            {
            window.location.href = destino;
            }, 300);
        }, 100);
    }

function dialog_agregar_cobro()
    {
    $("#id_select_tipo_cobro").val("0").trigger("change");
    $("#id_monto_cobro").val("0.00");
    $("#id_dialog_agregar_cobro").dialog("open");
    }

function ejecutar_agregar_cobro()
    {
    var tipo  = $("#id_select_tipo_cobro").val();
    var monto = $("#id_monto_cobro").val();
    if(tipo == null || tipo == "" || tipo == "0")
        {
        // #097: al cerrar el aviso el foco vuelve al selector que faltaba.
        aviso_campo_dsft("Por favor seleccione un tipo de cobro", "#id_select_tipo_cobro");
        return;
        }
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=agregar_cobro_factura_cliente_dsft"
        + "&parametro1=" + global_codigo_factura
        + "&parametro2=" + tipo
        + "&parametro3=" + encodeURIComponent(monto);
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        var resp = data.trim();
        if(resp.indexOf("ERROR:") === 0)
            {
            messageBox(resp);
            return;
            }
        $("#id_dialog_agregar_cobro").dialog("close");
        cargar_detalle();
        });
    }

function eliminar_cobro_fc(codigo_cobro)
    {
    $("#id_dialog_confirma").html("¿Eliminar este cobro?");
    $("#id_dialog_confirma").dialog(
        {
        modal: true,
        width: 320,
        title: "Confirmar",
        dialogClass: 'myTitleClass',
        buttons: [
            {
            text: "Eliminar",
            class: 'cancelButton',
            click: function()
                {
                var d = $(this);
                $("#id_espera").show();
                var url = "funciones_ajax.php?funcion=eliminar_cobro_factura_cliente_dsft"
                    + "&parametro1=" + codigo_cobro;
                var obj_ajax = $.get(url, function(data, status){;});
                obj_ajax.success(function(data, status)
                    {
                    $("#id_espera").hide();
                    d.dialog("close");
                    var resp = data.trim();
                    if(resp.indexOf("ERROR:") === 0)
                        {
                        messageBox(resp);
                        return;
                        }
                    cargar_detalle();
                    });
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
    $("#id_dialog_confirma").dialog("open");
    }

// ===== Alertas del invoice (#098) =====
// Las mismas alertas del TRANSMITIR al balance y la diferencia con las fincas.
// Vienen ocultas dentro del detalle (id_alertas_invoice), asi que estan al dia
// con lo que se ve: {ALERTAS: [...], DIFERENCIA: [...], HUELLA}.
function alertas_del_invoice()
    {
    var datos = null;
    try
        {
        datos = JSON.parse($("#id_alertas_invoice").attr("data-alertas") || "");
        }
    catch(e)
        {
        datos = null;
        }
    if(!datos || !datos.ALERTAS)
        datos = {ALERTAS: [], DIFERENCIA: [], HUELLA: ""};
    return datos;
    }

// El bloque rojo con las alertas y, debajo, la diferencia con las fincas.
// Todo escapado: son textos armados con datos de la base.
function html_alertas_invoice(datos)
    {
    var html = "";
    if(datos.ALERTAS.length > 0)
        {
        html += '<div class="bloque_alertas_invoice" style="margin: 0 0 8px; padding: 6px 10px; border: 1px solid #ef9a9a; background: #ffebee; color: #c62828; font-size: 12px;">';
        html += '<strong>ALERTAS DEL CONSOLIDADO</strong><ul style="margin: 4px 0 0 18px; padding: 0;">';
        for(var i=1; i<=datos.ALERTAS.length; i++)
            html += '<li>' + escapar_html_dsft(datos.ALERTAS[i-1]) + '</li>';
        html += '</ul></div>';
        }
    if(datos.DIFERENCIA.length > 0)
        {
        html += '<div class="bloque_diferencia_invoice" style="margin: 0 0 8px; padding: 6px 10px; border: 1px solid #ef9a9a; background: #ffebee; color: #c62828; font-size: 12px;">';
        html += '<strong>DIFERENCIA CON LAS FINCAS</strong><ul style="margin: 4px 0 0 18px; padding: 0;">';
        for(var j=1; j<=datos.DIFERENCIA.length; j++)
            html += '<li>' + escapar_html_dsft(datos.DIFERENCIA[j-1]) + '</li>';
        html += '</ul></div>';
        }
    return html;
    }

// Deja dicho en el servidor que la persona continuo con alertas (quien,
// cuando, la accion y la lista: su evento de trazabilidad). Si las alertas ya
// no son las que vio, se recarga el detalle y se le avisa.
function avisar_continuar_con_alertas(accion, huella)
    {
    var obj_ajax = $.post("funciones_ajax.php?funcion=continuar_con_alertas_invoice_dsft", {codigo: global_codigo_factura, accion: accion, huella: huella}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = null;
            }
        if(datos && parseInt(datos.CAMBIARON) == 1)
            {
            cargar_detalle();
            messageBox("Las alertas del invoice cambiaron desde que se cargó esta pantalla: revise la franja de arriba.");
            }
        });
    }

// ===== Descarga Excel / PDF =====
// #098: con alertas o con diferencia, antes sale un solo aviso con la lista y
// CONTINUAR (CONTINUAR CON DIFERENCIA si la hay) o CANCELAR. Sin nada que
// avisar, descarga directo como siempre.
function descargar_invoice(formato)
    {
    var datos = alertas_del_invoice();
    if(datos.ALERTAS.length == 0 && datos.DIFERENCIA.length == 0)
        {
        abrir_descarga_invoice(formato);
        return;
        }
    var texto_boton = (datos.DIFERENCIA.length > 0) ? "CONTINUAR CON DIFERENCIA" : "CONTINUAR";
    var html = html_alertas_invoice(datos)
        + '<p style="margin: 0;">¿Generar el ' + (formato == "pdf" ? "PDF" : "Excel") + ' del invoice de todas formas?</p>';
    $("#id_dialog_alertas_invoice").html(html)
        .dialog("option", "buttons",
            [
            {text: texto_boton, class: 'cancelButton', click: function()
                {
                $(this).dialog("close");
                abrir_descarga_invoice(formato);
                avisar_continuar_con_alertas(formato == "pdf" ? "PDF" : "EXCEL", datos.HUELLA);
                }},
            {text: "CANCELAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
            ])
        .dialog("open");
    }

function abrir_descarga_invoice(formato)
    {
    if(formato == "pdf")
        window.open("funciones_ajax.php?funcion=generar_pdf_factura_cliente_dsft&parametro1=" + global_codigo_factura, "_blank");
    else
        window.open("funciones_ajax.php?funcion=generar_excel_factura_cliente_dsft&parametro1=" + global_codigo_factura, "_blank");
    }

// ===== Envio del invoice por correo (#082) =====
// Lo que va a pasar, para el SI / NO (datos de preparar_envio_invoice_dsft).
// Todo escapado: los correos y el asunto vienen de la base.
function html_envio_correo_invoice(datos)
    {
    // #098: arriba y en rojo, las alertas del TRANSMITIR y la diferencia con
    // las fincas (si las hay).
    // #107 (3): en el mismo recuadro, la alerta del peso que cambio despues del
    // ultimo Excel o PDF (ALERTASPESO: la decide el servidor con la misma
    // condicion del aviso "peso cambiado: generar de nuevo").
    var html = html_alertas_invoice({ALERTAS: (datos.ALERTAS || []).concat(datos.ALERTASPESO || []), DIFERENCIA: datos.DIFERENCIA || []});
    if(parseInt(datos.MODOPRUEBA) == 1)
        html += '<p style="margin: 0 0 8px; color: #e65100; font-weight: bold;">MODO PRUEBA: se enviará solo a ' + escapar_html_dsft(datos.CORREOPRUEBA) + '</p>';
    for(var i=1; i<=datos.CORREOS.length; i++)
        {
        var correo = datos.CORREOS[i-1];
        html += '<p style="margin: 0 0 6px;"><strong>Para:</strong> ' + escapar_html_dsft(correo.DESTINATARIOS.join(", ")) + '</p>';
        if(correo.DESCARTADOS.length > 0)
            html += '<p style="margin: 0 0 6px; color: #c62828; font-size: 12px;">No son correos válidos y no se usan: ' + escapar_html_dsft(correo.DESCARTADOS.join(", ")) + '</p>';
        }
    html += '<p style="margin: 0 0 6px;"><strong>Asunto:</strong> ' + escapar_html_dsft(datos.ASUNTO) + '</p>';
    // #105 (parte 1): por que el asunto lleva "CORRECT / ".
    if(parseInt(datos.CORRECCION) == 1)
        html += '<p id="id_nota_correccion_correo" style="margin: -4px 0 6px; color: #8a4b00; font-size: 12px;">Sale como corrección: el invoice cambió desde el envío del ' + escapar_html_dsft(datos.ENVIOANTERIOR || "") + '.</p>';
    // #098: los adjuntos que van a salir (el Excel y el PDF).
    if(datos.ADJUNTOS && datos.ADJUNTOS.length > 0)
        {
        html += '<p style="margin: 0 0 2px;"><strong>Adjuntos (' + datos.ADJUNTOS.length + '):</strong></p><ul id="id_lista_adjuntos_correo" style="margin: 0 0 10px 18px; padding: 0;">';
        for(var a=1; a<=datos.ADJUNTOS.length; a++)
            html += '<li>' + escapar_html_dsft(datos.ADJUNTOS[a-1].NOMBRE) + (datos.ADJUNTOS[a-1].TAMANO ? ' <span style="color: #777;">(' + escapar_html_dsft(datos.ADJUNTOS[a-1].TAMANO) + ')</span>' : '') + '</li>';
        html += '</ul>';
        }
    else
        html += '<p style="margin: 0 0 10px;"><strong>Archivo:</strong> ' + escapar_html_dsft(datos.ARCHIVO) + '</p>';
    html += '<p style="margin: 0;">¿Enviar el invoice por correo?</p>';
    return html;
    }

function preparar_envio_invoice()
    {
    if(global_enviando_correo)
        return;
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=preparar_envio_invoice_dsft&parametro1=" + global_codigo_factura;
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
            datos = {ERROR: "No se pudo preparar el envío"};
            }
        if(datos.ERROR)
            {
            var texto = escapar_html_dsft(datos.ERROR);
            if(datos.DESCARTADOS && datos.DESCARTADOS.length > 0)
                texto += "<br><br>No son correos válidos: " + escapar_html_dsft(datos.DESCARTADOS.join(", "));
            messageBox(texto);
            return;
            }
        // #098: con alertas el envio no se bloquea, pero hay que pulsar
        // ENVIAR CON ALERTAS a proposito; sin alertas, el SI / NO de siempre.
        var con_alertas = ((datos.ALERTAS && datos.ALERTAS.length > 0) || (datos.DIFERENCIA && datos.DIFERENCIA.length > 0) || (datos.ALERTASPESO && datos.ALERTASPESO.length > 0));
        global_huella_alertas_correo = datos.HUELLA || "";
        var botones = con_alertas
            ? [
              {text: "ENVIAR CON ALERTAS", class: 'cancelButton', click: function() { $(this).dialog("close"); enviar_invoice_correo(); }},
              {text: "CANCELAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
              ]
            : [
              {text: "SI", class: 'cancelButton', click: function() { $(this).dialog("close"); enviar_invoice_correo(); }},
              {text: "NO", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
              ];
        $("#id_dialog_correo").html((global_alertas_cambiaron ? '<p style="margin: 0 0 8px; color: #e65100;"><strong>Las alertas cambiaron mientras tanto: revíselas de nuevo.</strong></p>' : '') + html_envio_correo_invoice(datos))
            .dialog("option", "buttons", botones)
            .dialog("open");
        global_alertas_cambiaron = false;
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo preparar el envío");
        });
    }

// SI: el servidor vuelve a armar todo, genera el PDF, envia y registra.
function enviar_invoice_correo()
    {
    if(global_enviando_correo)
        return;
    global_enviando_correo = true;
    var sobre = $("#id_enviar_invoice_correo");
    sobre.css({"opacity": "0.4", "cursor": "wait"});
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=enviar_invoice_correo_dsft", {codigo: global_codigo_factura, huella: global_huella_alertas_correo}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        global_enviando_correo = false;
        sobre.css({"opacity": "", "cursor": "pointer"});
        $("#id_espera").hide();
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = {ERROR: "No se pudo enviar el correo"};
            }
        if(datos.TITULO)
            sobre.attr("title", datos.TITULO);
        // #098: las alertas cambiaron entre el dialogo y el envio: no se
        // envio nada y el dialogo se muestra otra vez con las de ahora.
        if(parseInt(datos.CAMBIARON) == 1)
            {
            global_alertas_cambiaron = true;
            cargar_detalle();
            preparar_envio_invoice();
            return;
            }
        if(datos.ERROR)
            messageBox(escapar_html_dsft(datos.ERROR));
        else
            aviso_breve(datos.MENSAJE, sobre[0]);
        });
    obj_ajax.error(function()
        {
        global_enviando_correo = false;
        sobre.css({"opacity": "", "cursor": "pointer"});
        messageBox("No se pudo enviar el correo");
        });
    }

$(document).ready(function()
    {
    $("#id_espera").hide();
    $("#dialog").dialog(
        {
        modal: true,
        buttons: [{text: "Aceptar", class: 'cancelButton', click: function() {$(this).dialog("close");}}],
        autoOpen: false,
        dialogClass: 'myTitleClass'
        });

    // #082: envio por correo (sobre junto a Excel y PDF; SI / NO antes).
    $("#id_dialog_correo").dialog(
        {
        modal: true,
        width: 620,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        buttons:
            [
            {text: "SI", class: 'cancelButton', click: function() { $(this).dialog("close"); enviar_invoice_correo(); }},
            {text: "NO", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
            ]
        });
    // #098: aviso de alertas antes de generar el Excel o el PDF.
    $("#id_dialog_alertas_invoice").dialog(
        {
        modal: true,
        width: 620,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        buttons: []
        });
    $(document).on("click", "#id_enviar_invoice_correo", function()
        {
        preparar_envio_invoice();
        });

    // Dialog de "Agregar cobro" (estatico, se abre desde dialog_agregar_cobro()).
    $("#id_dialog_agregar_cobro").dialog(
        {
        modal: true,
        width: 420,
        autoOpen: false,
        title: "Agregar cobro",
        dialogClass: 'myTitleClass',
        buttons:
            [
            {text: "Agregar", class: 'cancelButton', click: function() { ejecutar_agregar_cobro(); }},
            {text: "Cancelar", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
            ]
        });

    // Select2 del tipo de cobro. dropdownParent evita que el dropdown se corte
    // dentro del dialog.
    $('#id_select_tipo_cobro').select2(
        {
        width: '100%',
        minimumResultsForSearch: 3,
        placeholder: "-- SELECCIONE TIPO COBRO --",
        dropdownParent: $("#id_dialog_agregar_cobro")
        });
    // #097: la lista sale completa por encima del borde del dialogo, ancha,
    // un renglon por opcion y con el foco en su buscador (lista_ancha_dsft,
    // js_comun_dsft.js).
    lista_ancha_dsft("#id_select_tipo_cobro");

    // SHIP DATE = fecha de vuelo del invoice (FECHAVUELO), la que muestran el
    // Excel y el PDF. FECHAINVOICE es la fecha de creacion y no se edita.
    flatpickr_shipdate = flatpickr("#id_fechavuelo",
        {
        dateFormat: "Y-m-d",
        locale: "es",
        allowInput: false,
        onChange: function(selectedDates, dateStr, instance)
            {
            guardar_cabecera("FECHAVUELO", dateStr);
            }
        });

    <?php if($cab !== null): ?>
    cargar_detalle();
    <?php endif; ?>
    });
</script>
</head>
<body class="metro">
    <header class="bg-dark" data-load="barra_navegacion.php"></header>

<?php if($cab === null): ?>
    <div class="invoice_wrap">
        <div style="text-align:center; color:#88010e; padding:40px; font-size:14px;">
            <i class="icon-warning" style="font-size:28px;"></i><br><br>
            No se encontro el invoice solicitado (codigo <?php echo (int)$codigo_factura_cliente; ?>).
        </div>
    </div>
<?php else: ?>
    <div class="invoice_wrap">

        <!-- HEADER DEL INVOICE -->
        <div class="invoice_header">
            <div class="invoice_empresa">
                <span class="titulo">DIVA FLOREX S.A.S.</span><br>
                RUC 1793189840001<br>
                Av. 6 de Diciembre N34-155 Dpt 84, Quito, Ecuador<br>
                Phone: +593999135857, +59326010256
            </div>
            <div style="text-align:right;">
                <!-- #103 (punto 7): CERRAR vuelve a Consolidados. Los cuatro iconos
                     bajaron: van debajo de la linea roja (id_iconos_invoice). Responde
                     ya al apretar el boton (onmousedown), ademas del clic: con una
                     celda en edicion, apretar el boton la manda a grabar y sale la
                     pantalla de espera; el clic ya no llegaba al boton y habia que
                     pulsarlo dos veces. -->
                <button type="button" id="id_boton_cerrar_invoice" class="button bg-darkRed bg-hover-red fg-white" onmousedown="if(event.button == 0) cerrar_invoice();" onclick="cerrar_invoice();" title="Cerrar el invoice y volver a Consolidados">CERRAR</button>
                <div style="margin-top:6px;"><?php /* #104 (A7): la etiqueta es un enlace a Balances (pestana balances_dsft) y al lado va el icono de trazabilidad del balance. */ ?><a id="id_etiqueta_balance_invoice" class="etiqueta_balance<?php echo ((int)$estado_balance["CAMBIOS"] == 1) ? ' etiqueta_balance_cambios' : ''; ?>" target="balances_dsft"<?php echo ($estado_balance["URL"] != "") ? ' href="'.htmlspecialchars($estado_balance["URL"], ENT_QUOTES, 'UTF-8').'"' : ''; ?>
                    title="<?php echo htmlspecialchars($estado_balance["TITULO"], ENT_QUOTES, 'UTF-8'); ?>"<?php echo ((int)$estado_balance["TRANSMITIDO"] == 1) ? '' : ' style="display:none;"'; ?>><?php echo htmlspecialchars($estado_balance["TEXTO"], ENT_QUOTES, 'UTF-8'); ?></a><?php echo html_icono_balance_documento_dsft("INVOICE", $codigo_factura_cliente, "id_icono_balance_invoice", (int)$estado_balance["TRANSMITIDO"] == 1); ?></div>
            </div>
        </div>
        <div id="id_iconos_invoice" style="text-align:right; margin:4px 0 2px;">
            <a onclick="descargar_invoice('xlsx');" style="cursor:pointer; color:#2e7d32; font-size:20px; margin-right:8px;" title="Descargar Excel"><i class="icon-file-excel"></i></a>
            <a onclick="descargar_invoice('pdf');" style="cursor:pointer; color:#88010e; font-size:20px;" title="Descargar PDF"><i class="icon-file-pdf"></i></a>
            <a id="id_enviar_invoice_correo" style="cursor:pointer; color:#155a60; font-size:20px; margin-left:8px;" title="<?php echo htmlspecialchars($titulo_correo, ENT_QUOTES, 'UTF-8'); ?>"><i class="icon-mail"></i></a>
            <a id="id_trazabilidad_invoice" class="icono_trazabilidad_dsft" data-elemento="INVOICE" data-codigo="<?php echo (int)$codigo_factura_cliente; ?>" style="cursor:pointer; font-size:20px; margin-left:8px;" title="Trazabilidad del invoice"><i class="icon-accessibility fg-teal"></i></a>
        </div>

        <div style="display:flex; gap:40px; flex-wrap:wrap; margin-top:6px;">
            <div class="invoice_datos">
                <div><span class="etq">INVOICE NUM:</span>
                    <input type="text" id="id_numeroinvoice" value="<?php echo $num_invoice; ?>"
                        style="width:150px;" maxlength="32"
                        onblur="guardar_cabecera('NUMEROINVOICE', this.value);" />
                </div>
                <div><span class="etq">SHIP DATE:</span>
                    <input type="text" id="id_fechavuelo" value="<?php echo $ship_date; ?>"
                        style="width:150px; background:#fff; cursor:pointer;" placeholder="Click para fecha" />
                </div>
            </div>
            <div class="invoice_datos">
                <div><span class="etq">CUSTOMER NAME:</span> <?php echo $customer; ?></div>
                <div><span class="etq">ADDRESS:</span> <?php echo $address; ?></div>
                <div><span class="etq">LABEL:</span> <?php echo $label; ?></div>
                <div><span class="etq">AWB NUMBER:</span> <?php echo $awb; ?></div>
            </div>
        </div>

        <!-- DETALLE (grid + cobros + totales + datos bancarios) via AJAX -->
        <div id="id_detalle_invoice" style="margin-top:10px;"></div>

    </div>
<?php endif; ?>

    <!-- Dialogs y overlays -->
    <div id="dialog" title="Alerta"></div>
    <div id="id_dialog_confirma" title="Confirmar"></div>
    <div id="id_dialog_correo" title="Enviar por correo" style="display: none;"></div>
    <!-- #098: alertas del invoice antes de generar el Excel o el PDF. -->
    <div id="id_dialog_alertas_invoice" title="Alertas del invoice" style="display: none;"></div>

    <!-- Dialog "Agregar cobro" (estatico; el select se llena inline con PHP). -->
    <div id="id_dialog_agregar_cobro" style="display:none;">
        <div style="margin-bottom: 12px;">
            <label style="font-size: 13px; font-weight: bold;">Tipo de cobro:</label>
            <select id="id_select_tipo_cobro" style="width: 100%;">
                <option value="0">-- SELECCIONE TIPO COBRO --</option>
                <?php echo $opciones_tipo_cobro_form; ?>
            </select>
        </div>
        <div>
            <label style="font-size: 13px; font-weight: bold;">Monto (USD):</label>
            <input type="text" id="id_monto_cobro" class="input_pequeno" style="width: 150px; text-align: right;" placeholder="0.00" />
        </div>
    </div>

    <div id="id_espera"><strong><i class="icon-clock fg-white"></i></strong></div>

</body>
</html>
