<?php
include("variables_globales.php");
include("funciones.php");
include("valida_sesion.php");    
// CHEQUEO PERMISOS: como las hojas de siempre. Sin el permiso de esta hoja
// (55) vuelve a home.php. El permiso 56 deja ingresar y anular AJUSTE y SALDO
// INICIAL: aqui solo decide que opciones se ven; el servidor lo vuelve a
// comprobar en cada pedido.
verifica_permisos_url("consola_balances_dsft.php", $_SESSION['s_codigo']);
$permiso[] = NULL;     
consulta_permisos($_SESSION['s_codigo'], $permiso);
$usuario_web = $_SESSION['s_codigo'];
// Consola de balances (#085): estados de cuenta de clientes y fincas sobre
// movimiento_balance. Los cargos los transmite cada consolidado (#083, #084);
// aqui se ven y se ingresan a mano los pagos, creditos, ajustes y saldos
// iniciales. Todo llega y se graba por AJAX con las funciones _dsft de
// funciones_v2.php; el usuario lo toma el servidor de la sesion.
// #085 complemento 1: los textos dicen de quien es cada cosa y nombran a la
// empresa (nombre_empresa_dsft, que llega con el resumen y con el estado de
// cuenta); el saldo dice a favor de quien es con la frase que arma el
// servidor (frase_saldo_balance_dsft), la misma del Excel y del PDF.
// #085 complemento 2: el PDF se ve en un dialogo de esta misma consola (visor
// con DESCARGAR y CERRAR) y los enlaces al consolidado usan siempre la misma
// pestana (consolidado_dsft).
// #086: tercera pestana, COMISIONISTAS. Sus cargos son las comisiones que
// entran al transmitir cada invoice (movimientos COMISION, con la base y el
// porcentaje); aqui se ven y se pagan con PAGAR COMISION (permiso 57).
$fecha_hoy     = date("Y-m-d");
// El <title> lo usa antes de incluir css_v4.php (que tambien lo define).
$titulo_hoja   = "DIVASOFT";
$puede_ajustar = (isset($permiso[56]) && (string)$permiso[56] == "1") ? 1 : 0;
// #086: el permiso 57 deja pagar a los comisionistas (boton PAGAR COMISION);
// el servidor lo vuelve a comprobar.
$puede_pagar_comision = (isset($permiso[57]) && (string)$permiso[57] == "1") ? 1 : 0;
// La pestana que pide la direccion (?pestana=FINCAS, CLIENTES o COMISIONISTAS).
$pestana_pedida  = isset($_GET["pestana"]) ? strtoupper(trim((string)$_GET["pestana"])) : "";
$pestana_inicial = "CLIENTE";
if($pestana_pedida == "FINCAS")
    $pestana_inicial = "FINCA";
if($pestana_pedida == "COMISIONISTAS")
    $pestana_inicial = "COMISIONISTA";
// #103 (punto 10): la cuenta que pide la direccion (?pestana=CLIENTES&cuenta=N),
// para abrir la consola ya parada en ella. Solo un entero; si no lo es, o la
// cuenta no existe, la consola abre como siempre.
$cuenta_pedida  = (isset($_GET["cuenta"]) && is_scalar($_GET["cuenta"])) ? trim((string)$_GET["cuenta"]) : "";
$cuenta_inicial = (preg_match('/^[0-9]{1,9}$/', $cuenta_pedida) == 1) ? (int)$cuenta_pedida : 0;
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1.0">
<title><?php echo $titulo_hoja;?> - Balances</title>
<?php include("css_v4.php"); ?>
<!-- Select2 -->
<link href="css/select2.min.css" rel="stylesheet" />
<script src="js/select2.min.js"></script>
<script src="js_comun_dsft.js?v=20270102"></script>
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
.fg-darkRed { color: #88010e; }
/* El detalle, el documento y el motivo se graban como se escriben. */
.texto_libre {
    text-transform: none !important;
    }

/* ===== Pestanas CLIENTES / FINCAS ===== */
.pestana_balance {
    display: inline-block;
    padding: 7px 26px;
    font-size: 13px;
    letter-spacing: .08em;
    color: #555;
    background: #dcdcdc;
    border: 1px solid #c8c8c8;
    border-bottom: none;
    border-radius: 4px 4px 0 0;
    cursor: pointer;
    user-select: none;
    }
.pestana_balance.pestana_activa {
    background: #88010e;
    border-color: #88010e;
    color: #ffffff;
    }

/* ===== Totales de la pestana ===== */
.total_balance {
    padding: 8px 12px;
    border-bottom: 1px solid #e0e0e0;
    background: #fff;
    }
/* #103 (punto 11): el resumen de la pestana, con el estilo de la caja resumen
   del estado de cuenta: dos datos lado a lado, rotulo chico arriba y valor
   grande abajo. */
.total_balance {
    display: flex;
    flex-direction: row;
    align-items: stretch;
    }
.total_balance .total_principal,
.total_balance .total_a_favor {
    display: flex;
    flex-direction: column;
    padding: 0 18px;
    cursor: default;
    }
.total_balance .total_principal {
    padding-left: 0;
    border-right: 1px solid #d0d0d0;
    color: #88010e;
    }
.total_balance .total_a_favor {
    color: #1565c0;
    }
.total_balance .rotulo_pestana {
    font-size: 11px;
    color: #555;
    white-space: nowrap;
    }
.total_balance .valor_pestana {
    font-size: 19px;
    white-space: nowrap;
    }
.total_balance .total_frase {
    font-size: 12px;
    color: #555;
    }
/* Saldo a favor (negativo): azul, con el signo; es normal, no un error. */
.monto_a_favor {
    color: #1565c0;
    }
/* #097: caja de resumen del estado de cuenta, en una sola fila: saldo
   anterior, lo cargado, lo pagado y los creditos del rango y, mas grande y con
   color, el saldo dicho sin signo. */
#id_caja_resumen_estado {
    display: none;
    flex-direction: row;
    align-items: center;
    flex-wrap: nowrap;
    gap: 0;
    padding: 6px 10px;
    border-bottom: 1px solid #e0e0e0;
    background: #ffffff;
    font-size: 12px;
    white-space: nowrap;
    }
#id_caja_resumen_estado .dato_resumen {
    padding: 0 12px;
    border-right: 1px solid #d0d0d0;
    color: #555;
    }
#id_caja_resumen_estado .dato_resumen:first-child {
    padding-left: 0;
    }
#id_caja_resumen_estado .dato_resumen strong {
    color: #000;
    margin-left: 4px;
    }
#id_saldo_actual {
    margin-left: auto;
    padding-left: 14px;
    font-size: 16px;
    }
.saldo_debe {
    color: #88010e;
    }
.saldo_a_favor {
    color: #1565c0;
    }
.saldo_al_dia {
    color: #2e7d32;
    }
/* La palabra corta junto al saldo de la columna ("debe", "a favor"). */
.palabra_saldo {
    color: #888;
    font-weight: normal;
    font-size: 11px;
    margin-left: 3px;
    }

/* ===== Grids (resumen y estado de cuenta) ===== */
.grid_balance {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    }
.grid_balance thead th {
    font-size: 11px;
    padding: 7px 5px;
    text-align: center;
    border-right: 1px solid white;
    background-color: rgb(154, 22, 22);
    color: white;
    white-space: nowrap;
    position: sticky;
    top: 0;
    z-index: 5;
    user-select: none;
    }
.grid_balance thead th[data-campo] {
    cursor: pointer;
    }
.grid_balance thead th[data-campo]:hover {
    background-color: #b01e1e;
    }
.grid_balance tbody td {
    font-size: 11px;
    padding: 5px 6px;
    border: none !important;
    border-bottom: 1px solid #e8e8e8 !important;
    background-color: #ffffff;
    vertical-align: top;
    }
.grid_balance tbody tr:nth-child(even) td {
    background-color: #f9f9f9;
    }
.grid_balance .td_monto {
    text-align: right;
    white-space: nowrap;
    }
.grid_balance .td_centro {
    text-align: center;
    white-space: nowrap;
    }
.grid_balance .td_vacio {
    text-align: center;
    color: #888;
    padding: 14px !important;
    }
.grid_balance tbody .fila_cuenta {
    cursor: pointer;
    }
.grid_balance tbody .fila_cuenta:hover td {
    background-color: rgba(255, 240, 240, 0.95) !important;
    }
.grid_balance tbody .fila_cuenta_abierta td {
    background-color: #ffe8e8 !important;
    color: #88010e;
    }
.grid_balance tbody .fila_cuenta_abierta td:first-child {
    box-shadow: inset 4px 0 0 #88010e !important;
    }
.grid_balance tbody .fila_saldo_anterior td,
.grid_balance tfoot td {
    background-color: #f0f0f0 !important;
    padding: 6px 6px;
    font-size: 11px;
    border-top: 2px solid #88010e;
    }
.grid_balance tbody .fila_saldo_anterior td {
    border-top: none;
    }
/* Debajo de los totales: el saldo del rango con su frase. */
.grid_balance tfoot .fila_frase_saldo td {
    border-top: none;
    text-align: right;
    font-size: 12px;
    }
/* Anulados: tachados; debajo, quien, cuando y por que (sin tachar). */
.grid_balance tbody .fila_anulada td {
    color: #9e9e9e;
    text-decoration: line-through;
    }
.grid_balance tbody .fila_motivo_anulado td {
    color: #8a6d6d;
    font-style: italic;
    padding-top: 0;
    padding-left: 22px;
    }
/* Con .metro delante: metro pinta los enlaces de azul, y aqui el azul es el
   saldo a favor. */
.metro .grid_balance a.enlace_consolidado {
    color: #88010e;
    text-decoration: underline;
    }
.metro .grid_balance a.anular_movimiento {
    color: #c62828;
    cursor: pointer;
    font-size: 13px;
    }
.metro .grid_balance a.anular_movimiento:hover {
    color: #88010e;
    }
/* Salidas del estado de cuenta (Excel y PDF), a la derecha de su titulo y de
   su mismo alto. */
#id_salidas_estado {
    display: none;
    position: absolute;
    top: 0;
    bottom: 0;
    right: 8px;
    align-items: stretch;
    gap: 2px;
    }
.metro a.salida_estado {
    cursor: pointer;
    padding: 0 6px;
    display: inline-flex;
    align-items: center;
    font-size: 16px;
    line-height: 1;
    }
.metro a.salida_excel { color: #2e7d32; }
.metro a.salida_pdf   { color: #88010e; }
.metro a.salida_estado:hover { opacity: .7; }
.metro button.boton_barra {
    background-color: #ffffff;
    color: #000000;
    border: 1px solid #c0c0c0;
    padding: 4px 12px;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
    }
.input_pequeno {
    font-size: 12px;
    padding: 4px 6px;
    border: 1px solid #c0c0c0;
    border-radius: 2px;
    height: 28px;
    box-sizing: border-box;
    }
/* El buscador del resumen es angosto: su texto de ayuda va mas chico para
   que se lea entero. */
#id_busqueda_resumen::placeholder {
    font-size: 10.5px;
    }
.input_pequeno:focus {
    outline: none;
    border-color: #88010e;
    box-shadow: 0 0 3px rgba(136, 1, 14, 0.3);
    }
.metro label.etiqueta_casilla {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin: 0;
    font-size: 12px;
    cursor: pointer;
    white-space: nowrap;
    }
.tabla_movimiento td {
    padding-bottom: 7px;
    vertical-align: middle;
    font-size: 12px;
    }
.tabla_movimiento .td_etiqueta {
    text-align: right;
    padding-right: 8px;
    white-space: nowrap;
    }

/* ===== Select2 ===== */
.select2-selection__rendered {
    font-size: 12px !important;
    line-height: 26px !important;
    }
.select2-container .select2-selection--single {
    height: 28px !important;
    border: 1px solid #c0c0c0 !important;
    border-radius: 2px !important;
    }
.select2-container--default .select2-selection--single .select2-selection__arrow {
    height: 26px !important;
    }
.select2-results__option {
    font-size: 12px;
    padding: 4px 10px !important;
    }
.select2-container--open .select2-selection--single {
    border-color: #88010e !important;
    }
/* Los Select2 del dialogo AGREGAR abren su lista dentro del dialogo
   (dropdownParent): asi no queda detras ni pierde el foco del buscador. El
   dialogo la deja salir de su borde en vez de recortarla. */
.dialogo_movimiento.ui-dialog,
.dialogo_movimiento .ui-dialog-content {
    overflow: visible !important;
    }

/* ===== Dialogo del PDF (#085 complemento 2) ===== */
/* El visor ocupa todo el dialogo: sin relleno ni barras propias (las pone el
   visor del navegador). */
.dialogo_pdf .ui-dialog-content {
    padding: 0 !important;
    overflow: hidden !important;
    }
/* DESCARGAR apagado (generando o con error): que se note. */
.dialogo_pdf .ui-button.cancelButton.ui-state-disabled {
    opacity: .45;
    cursor: default;
    }
#id_visor_pdf {
    display: none;
    width: 100%;
    height: 100%;
    border: 0;
    }
/* Mientras se genera: el indicador de espera de siempre, dentro del dialogo. */
#id_espera_pdf {
    display: none;
    height: 100%;
    align-items: center;
    justify-content: center;
    padding-top: 90px;
    box-sizing: border-box;
    font-size: 14px;
    color: #555;
    background: rgba( 255, 255, 255, .8 ) url('http://i.stack.imgur.com/FhHRx.gif') 50% 42% no-repeat;
    }
#id_error_pdf {
    display: none;
    height: 100%;
    align-items: center;
    justify-content: center;
    padding: 30px;
    box-sizing: border-box;
    font-size: 14px;
    color: #88010e;
    text-align: center;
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
    }
.flatpickr-day.selected,
.flatpickr-day.selected:hover {
    background: #88010e !important;
    border-color: #88010e !important;
    color: #ffffff !important;
    font-weight: bold !important;
    }
</style>
<script language="javascript">
// ===== Variables globales =====
var global_pestana = "CLIENTE";           // CLIENTE, FINCA o COMISIONISTA
var global_resumen = null;                // respuesta de resumen_cuentas_balance_dsft
var global_orden_resumen = "NOMBRE";
var global_direccion_resumen = "ASC";
var global_cuenta = 0;                    // cuenta abierta en el estado de cuenta (0 = ninguna)
var global_estado_cuenta = null;          // respuesta de estado_cuenta_balance_dsft
var global_ocupado_balance = false;       // guardando o anulando: no se repite
var global_movimiento_anular = 0;         // movimiento del SI / NO
var global_fecha_hoy = "<?php echo $fecha_hoy; ?>";
var global_puede_ajustar = <?php echo (int)$puede_ajustar; ?>;   // permiso 56: AJUSTE y SALDO INICIAL (el servidor lo vuelve a comprobar)
var global_puede_pagar_comision = <?php echo (int)$puede_pagar_comision; ?>;   // permiso 57: PAGAR COMISION (el servidor lo vuelve a comprobar)
var global_pestana_inicial = "<?php echo $pestana_inicial; ?>";  // ?pestana=FINCAS, CLIENTES o COMISIONISTAS
var global_cuenta_inicial = <?php echo (int)$cuenta_inicial; ?>;   // #103: ?cuenta=N, la cuenta que se abre al cargar (0 = ninguna)
var flatpickr_desde = null;
var flatpickr_hasta = null;
var flatpickr_movimiento = null;

// PDF del estado de cuenta que se ve en el dialogo. CLAVE: de que cuenta, rango
// y datos es; BLOB: el PDF ya generado (sirve mientras la clave no cambie);
// DIRECCION: la que usa el visor (se suelta al cerrar); PEDIDO: el que esta en
// curso.
var global_pdf = {CLAVE: "", BLOB: null, NOMBRE: "", DIRECCION: "", PEDIDO: null};
var global_empresa = "";                  // nombre_empresa_dsft: llega con el resumen y con el estado de cuenta

// Textos de cada pestana. {EMPRESA} se cambia por el nombre de la empresa
// (texto_con_empresa). TIPOS: como se llama cada tipo en AGREGAR (lo que se
// graba no cambia: PAGO, CREDITO, AJUSTE, SALDOINICIAL); AYUDAS: el texto de
// debajo del formulario.
var TEXTOS_PESTANA = {
    CLIENTE:
        {
        TOTAL: "POR COBRAR A CLIENTES", FRASETOTAL: "los clientes deben a {EMPRESA}", AFAVOR: "A favor de clientes (pagaron de más), aparte",
        ROTULOTOTAL: "POR COBRAR", ROTULOAFAVOR: "A FAVOR DE CLIENTES", FRASEAFAVOR: "los clientes pagaron de más; va aparte de lo por cobrar",
        CUENTA: "CLIENTE", CUENTAS: "clientes", OTRA: "Abrir la cuenta de otro cliente…",
        TIPOS: {PAGO: "PAGO DEL CLIENTE", CREDITO: "CRÉDITO AL CLIENTE", AJUSTE: "AJUSTE", SALDOINICIAL: "SALDO INICIAL"},
        AYUDAS:
            {
            PAGO:         "Lo que pagó el cliente. Baja lo que el cliente le debe a {EMPRESA}.",
            CREDITO:      "Lo que {EMPRESA} le reconoce al cliente (un reclamo, un descuento). Baja lo que el cliente le debe a {EMPRESA}.",
            AJUSTE:       "Con signo, para cuadrar diferencias pequeñas: positivo sube lo que el cliente le debe a {EMPRESA}; negativo lo baja.",
            SALDOINICIAL: "Con signo: positivo es lo que el cliente ya le debía a {EMPRESA}; negativo, un saldo a favor del cliente. Uno solo por cuenta."
            }
        },
    FINCA:
        {
        TOTAL: "POR PAGAR A FINCAS", FRASETOTAL: "{EMPRESA} debe a las fincas", AFAVOR: "A favor de {EMPRESA} (anticipos a fincas), aparte",
        ROTULOTOTAL: "POR PAGAR A FINCAS", ROTULOAFAVOR: "A FAVOR DE {EMPRESA}", FRASEAFAVOR: "anticipos a fincas; va aparte de lo por pagar",
        CUENTA: "FINCA", CUENTAS: "fincas", OTRA: "Abrir la cuenta de otra finca…",
        TIPOS: {PAGO: "PAGO A LA FINCA", CREDITO: "CRÉDITO DE LA FINCA", AJUSTE: "AJUSTE", SALDOINICIAL: "SALDO INICIAL"},
        AYUDAS:
            {
            PAGO:         "Lo que {EMPRESA} le pagó a la finca. Baja lo que {EMPRESA} le debe a la finca.",
            CREDITO:      "Lo que la finca le reconoce a {EMPRESA} (un reclamo, un descuento). Baja lo que {EMPRESA} le debe a la finca.",
            AJUSTE:       "Con signo, para cuadrar diferencias pequeñas: positivo sube lo que {EMPRESA} le debe a la finca; negativo lo baja.",
            SALDOINICIAL: "Con signo: positivo es lo que {EMPRESA} ya le debía a la finca; negativo, un saldo a favor de {EMPRESA} (anticipo). Uno solo por cuenta."
            }
        },
    // #086: los comisionistas. No hay credito; el pago va con PAGAR COMISION.
    COMISIONISTA:
        {
        TOTAL: "POR PAGAR A COMISIONISTAS", FRASETOTAL: "{EMPRESA} debe a los comisionistas", AFAVOR: "A favor de {EMPRESA} (pagó de más), aparte",
        ROTULOTOTAL: "POR PAGAR A COMISIONISTAS", ROTULOAFAVOR: "A FAVOR DE {EMPRESA}", FRASEAFAVOR: "{EMPRESA} pagó de más; va aparte de lo por pagar",
        CUENTA: "COMISIONISTA", CUENTAS: "comisionistas", OTRA: "Abrir la cuenta de otro comisionista…",
        TIPOS: {PAGO: "PAGO AL COMISIONISTA", AJUSTE: "AJUSTE", SALDOINICIAL: "SALDO INICIAL"},
        AYUDAS:
            {
            PAGO:         "Lo que {EMPRESA} le pagó al comisionista. Baja lo que {EMPRESA} le debe.",
            AJUSTE:       "Con signo, para cuadrar diferencias pequeñas: positivo sube lo que {EMPRESA} le debe al comisionista; negativo lo baja.",
            SALDOINICIAL: "Con signo: positivo es lo que {EMPRESA} ya le debía al comisionista; negativo, un saldo a favor de {EMPRESA}. Uno solo por cuenta."
            }
        }
    };

// Un texto con el nombre de la empresa en lugar de {EMPRESA}. Es texto plano:
// quien lo pone con .html() lo escapa con escapar_html_dsft.
function texto_con_empresa(texto)
    {
    return String(texto).split("{EMPRESA}").join(global_empresa);
    }

function messageBox(texto)
    {
    $("#id_espera").hide();
    $("#dialog").html(texto);
    $("#dialog").dialog("open");
    }

// Lee la respuesta JSON del servidor; si no es JSON (sesion vencida, error),
// devuelve {ERROR: mensaje}.
function leer_json_balances(data, mensaje)
    {
    try
        {
        var datos = JSON.parse(data);
        if(datos && typeof datos === "object")
            return datos;
        }
    catch(e)
        {
        }
    return {ERROR: mensaje};
    }

// 1234.5 -> "$1234.50"; -50 -> lo mismo con el signo menos tipografico
// (U+2212) delante, como texto_monto_dsft en el servidor. #108: sin
// separador de miles, con formato_numero_dsft (js_comun_dsft.js).
function formato_monto(valor)
    {
    var numero = parseFloat(valor);
    if(isNaN(numero))
        numero = 0;
    var texto = formato_numero_dsft(Math.abs(numero), 2);
    return (numero < 0 ? "−$" : "$") + texto;
    }

// Un saldo donde no entra el texto completo: el monto, en azul y con el signo
// si es negativo, y en el title la frase que dice a favor de quien es (la arma
// el servidor: frase_saldo_balance_dsft).
function html_saldo(valor, frase)
    {
    if(valor === null || valor === undefined)
        return "";
    return '<span' + (parseFloat(valor) < 0 ? ' class="monto_a_favor"' : '') + ' title="' + escapar_html_dsft(frase || "") + '">' + formato_monto(valor) + '</span>';
    }

// #097: clase de color de un saldo dicho sin signo (saldo_claro_balance_dsft
// del servidor): rojo oscuro si se debe, azul a favor, verde al dia.
function clase_saldo_claro(claro)
    {
    if(!claro || claro.CLASE == "ALDIA")
        return "saldo_al_dia";
    return (claro.CLASE == "AFAVOR") ? "saldo_a_favor" : "saldo_debe";
    }

// #097: un saldo de la columna SALDO: sin signo menos y con su palabra corta
// en gris ("$400.00 a favor", "$1200.00 debe"); azul si es a favor. En el
// title, la frase completa. #109 (3): con el signo $ delante, como el resto de
// los montos de la pantalla (formato_monto).
function html_saldo_claro(claro)
    {
    if(!claro)
        return "";
    var monto = formato_monto(claro.MONTO);
    return '<span title="' + escapar_html_dsft(claro.TEXTO) + '"><strong' + (claro.CLASE == "AFAVOR" ? ' class="monto_a_favor"' : '') + '>' + monto + '</strong>'
        + (claro.CORTA != "" ? '<span class="palabra_saldo">' + escapar_html_dsft(claro.CORTA) + '</span>' : '') + '</span>';
    }

// #097: la caja de resumen del estado de cuenta: saldo anterior, los totales
// del rango (los mismos de la fila TOTALES DEL RANGO) y el saldo actual.
function html_caja_resumen_estado(datos)
    {
    var titulos = datos.TITULOSRESUMEN;
    var html = '<span class="dato_resumen" id="id_resumen_anterior">SALDO ANTERIOR' + html_saldo_claro(datos.CLAROANTERIOR).replace('<span title', '<span style="margin-left:4px;" title') + '</span>';
    html += '<span class="dato_resumen" id="id_resumen_cargos">' + escapar_html_dsft(titulos.CARGOS) + '<strong>' + formato_monto(datos.TOTALES.CARGOS) + '</strong></span>';
    html += '<span class="dato_resumen" id="id_resumen_pagos">' + escapar_html_dsft(titulos.PAGOS) + '<strong>' + formato_monto(datos.TOTALES.PAGOS) + '</strong></span>';
    if(titulos.CREDITOS != "")
        html += '<span class="dato_resumen" id="id_resumen_creditos">' + escapar_html_dsft(titulos.CREDITOS) + '<strong>' + formato_monto(datos.TOTALES.CREDITOS) + '</strong></span>';
    html += '<span id="id_saldo_actual" class="' + clase_saldo_claro(datos.CLAROACTUAL) + '" title="Saldo actual de la cuenta"><strong>' + escapar_html_dsft(datos.CLAROACTUAL.TEXTO) + '</strong></span>';
    return html;
    }

// Un saldo con su texto completo ("$X (raya) el cliente debe a ..."), en azul
// si es negativo.
function html_frase_saldo(valor, frase)
    {
    return '<strong' + (parseFloat(valor) < 0 ? ' class="monto_a_favor"' : '') + '>' + escapar_html_dsft(frase || "") + '</strong>';
    }

// Un monto de una columna: vacio si es 0.
function html_monto_columna(valor)
    {
    return (parseFloat(valor) == 0) ? "" : formato_monto(valor);
    }

// Fulls sin ceros de mas (1, 0.5, 0.25, 2.125).
function formato_fulls(valor)
    {
    return String(parseFloat(parseFloat(valor).toFixed(3)));
    }

// Mayusculas y sin tildes, para buscar.
function normalizar_busqueda_balance(texto)
    {
    return String(texto || "").normalize("NFD").replace(/[\u0300-\u036f]/g, "").toUpperCase();
    }

// ===== Pestanas =====
// despues (#103): funcion que se llama cuando el resumen de la pestana ya esta
// dibujado (para abrir la cuenta que pidio la direccion).
function cambiar_pestana(tipo, despues)
    {
    global_pestana = TEXTOS_PESTANA[tipo] ? tipo : "CLIENTE";
    // Cada pestana tiene sus columnas: el orden vuelve al nombre.
    global_orden_resumen = "NOMBRE";
    global_direccion_resumen = "ASC";
    if($("#id_dialog_pdf").hasClass("ui-dialog-content"))
        olvidar_pdf_estado();
    $(".pestana_balance").removeClass("pestana_activa");
    $(".pestana_balance[data-pestana=" + global_pestana + "]").addClass("pestana_activa");
    global_cuenta = 0;
    global_estado_cuenta = null;
    $("#id_busqueda_resumen").val("");
    pintar_estado_cuenta();
    cargar_resumen((typeof despues === "function") ? despues : null);
    }

// #103 (punto 10): abre la cuenta que pidio la direccion (?cuenta=N), una sola
// vez y solo si existe en la pestana: con movimientos, o en la lista de las
// demas cuentas. Si no existe, la consola queda como siempre.
function abrir_cuenta_inicial()
    {
    var codigo = parseInt(global_cuenta_inicial) || 0;
    global_cuenta_inicial = 0;
    if(!(codigo > 0) || !global_resumen)
        return;
    var existe = false;
    var listas = [global_resumen.CUENTAS || [], global_resumen.TODAS || []];
    for(var l=1; l<=listas.length; l++)
        {
        for(var i=1; i<=listas[l-1].length; i++)
            {
            if(parseInt(listas[l-1][i-1].CODIGO) == codigo)
                existe = true;
            }
        }
    if(!existe)
        return;
    abrir_cuenta(codigo);
    var fila = $("#id_resumen_cuentas .fila_cuenta[data-codigo=" + codigo + "]");
    if(fila.length > 0 && typeof fila[0].scrollIntoView == "function")
        fila[0].scrollIntoView({block: "nearest"});
    }

// ===== Resumen de cuentas =====
// Una consulta agrupada en el servidor para toda la pestana. despues: funcion
// que se llama con el resumen ya dibujado (o null).
function cargar_resumen(despues)
    {
    $("#id_espera").show();
    var pestana = global_pestana;
    var url = "funciones_ajax.php?funcion=resumen_cuentas_balance_dsft&parametro1=" + pestana;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        if(pestana != global_pestana)
            return; // se cambio de pestana mientras tanto
        var datos = leer_json_balances(data, "No se pudo cargar el resumen de cuentas");
        if(datos.ERROR)
            {
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        global_resumen = datos;
        global_empresa = String(datos.EMPRESA || "");
        $(".nombre_empresa").text(global_empresa);
        llenar_otras_cuentas();
        pintar_resumen();
        if(typeof despues === "function")
            despues();
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo cargar el resumen de cuentas");
        });
    }

// Selector para abrir una cuenta que todavia no tiene movimientos (texto con
// new Option: no se interpreta como HTML).
function llenar_otras_cuentas()
    {
    var select = $("#id_otra_cuenta");
    select.empty().append(new Option("", ""));
    var todas = global_resumen.TODAS;
    for(var i=1; i<=todas.length; i++)
        {
        select.append(new Option(todas[i-1].NOMBRE + " (" + todas[i-1].CODIGO + ")", String(todas[i-1].CODIGO)));
        }
    select.val("");
    iniciar_otras_cuentas();
    }

// Select2 del selector, siempre con buscador y con el texto de la pestana
// ("otro cliente" u "otra finca"): se vuelve a crear, porque el placeholder no
// se puede cambiar.
function iniciar_otras_cuentas()
    {
    var select = $("#id_otra_cuenta");
    if(select.data("select2"))
        select.select2("destroy");
    select.select2(
        {
        width: '100%',
        minimumResultsForSearch: 0,
        placeholder: TEXTOS_PESTANA[global_pestana].OTRA
        });
    }

function flecha_orden_resumen(campo)
    {
    if(global_orden_resumen != campo)
        return "";
    return (global_direccion_resumen == "ASC") ? " &#9650;" : " &#9660;";
    }

function comparar_cuentas(a, b)
    {
    var campo = global_orden_resumen;
    var resultado = 0;
    if(campo == "NOMBRE" || campo == "ULTIMAFECHA")
        resultado = String(a[campo]).localeCompare(String(b[campo]), "es", {sensitivity: "base", numeric: true});
    else
        resultado = a[campo] - b[campo];
    if(resultado == 0)
        resultado = String(a.NOMBRE).localeCompare(String(b.NOMBRE), "es", {sensitivity: "base", numeric: true});
    if(resultado == 0)
        resultado = a.CODIGO - b.CODIGO;
    return (global_direccion_resumen == "ASC") ? resultado : -resultado;
    }

function pintar_resumen()
    {
    if(!global_resumen)
        return;
    var textos = TEXTOS_PESTANA[global_pestana];
    // #103 (punto 11): el resumen de la pestana, en una caja con el estilo de la
    // caja resumen del estado de cuenta: dos datos lado a lado, cada uno con su
    // rotulo chico arriba y el valor grande abajo, los dos sin signo. La
    // aclaracion de cada uno ("los clientes deben a...", "pagaron de mas") va
    // en su title.
    $("#id_total_principal").attr("title", (parseFloat(global_resumen.PORCOBRAR) == 0) ? "al día" : texto_con_empresa(textos.FRASETOTAL))
        .html('<span class="rotulo_pestana">' + escapar_html_dsft(texto_con_empresa(textos.ROTULOTOTAL).toUpperCase()) + '</span><strong class="valor_pestana">' + formato_monto(Math.abs(parseFloat(global_resumen.PORCOBRAR) || 0)) + '</strong>');
    $("#id_total_a_favor").attr("title", texto_con_empresa(textos.FRASEAFAVOR))
        .html('<span class="rotulo_pestana">' + escapar_html_dsft(texto_con_empresa(textos.ROTULOAFAVOR).toUpperCase()) + '</span><strong class="valor_pestana">' + formato_monto(Math.abs(parseFloat(global_resumen.AFAVOR) || 0)) + '</strong>');
    $("#id_titulo_resumen").text("CUENTAS DE " + textos.CUENTAS.toUpperCase());

    var texto = normalizar_busqueda_balance($("#id_busqueda_resumen").val()).trim();
    var con_ceros = $("#id_mostrar_ceros").is(":checked");
    var visibles = [];
    var en_cero = 0;
    for(var i=1; i<=global_resumen.CUENTAS.length; i++)
        {
        var cuenta = global_resumen.CUENTAS[i-1];
        if(cuenta.SALDO == 0)
            {
            en_cero++;
            if(!con_ceros)
                continue;
            }
        if(texto != "" && normalizar_busqueda_balance(cuenta.CODIGO + " " + cuenta.NOMBRE).indexOf(texto) < 0)
            continue;
        visibles.push(cuenta);
        }
    visibles.sort(comparar_cuentas);

    // Columnas de montos: en comisionistas (#086) son COMISIONES, PAGOS y
    // AJUSTES (con signo).
    var montos = (global_pestana == "COMISIONISTA")
        ? [{CAMPO: "COMISIONES", TITULO: "COMISIONES", ORDEN: "comisiones"}, {CAMPO: "PAGOS", TITULO: "PAGOS", ORDEN: "pagos"}, {CAMPO: "AJUSTES", TITULO: "AJUSTES", ORDEN: "ajustes"}]
        : [{CAMPO: "CARGOS", TITULO: "CARGOS", ORDEN: "cargos"}, {CAMPO: "PAGOS", TITULO: "PAGOS", ORDEN: "pagos"}, {CAMPO: "CREDITOS", TITULO: "CRÉDITOS", ORDEN: "créditos"}];
    var html = '<table class="grid_balance"><thead><tr>'
        + '<th style="width: 30%;" data-campo="NOMBRE" title="Ordenar por nombre">' + textos.CUENTA + flecha_orden_resumen("NOMBRE") + '</th>';
    for(var m=1; m<=montos.length; m++)
        {
        html += '<th data-campo="' + montos[m-1].CAMPO + '" title="Ordenar por ' + montos[m-1].ORDEN + '">' + montos[m-1].TITULO + flecha_orden_resumen(montos[m-1].CAMPO) + '</th>';
        }
    html += '<th data-campo="SALDO" title="Ordenar por saldo">SALDO' + flecha_orden_resumen("SALDO") + '</th>'
        + '<th data-campo="ULTIMAFECHA" title="Ordenar por la fecha del último movimiento">ÚLT. MOV.' + flecha_orden_resumen("ULTIMAFECHA") + '</th>'
        + '<th style="width: 26px;"></th>'
        + '</tr></thead><tbody>';
    for(var i=1; i<=visibles.length; i++)
        {
        var cuenta = visibles[i-1];
        var nombre = escapar_html_dsft(cuenta.NOMBRE);
        html += '<tr class="fila_cuenta' + (cuenta.CODIGO == global_cuenta ? ' fila_cuenta_abierta' : '') + '" data-codigo="' + parseInt(cuenta.CODIGO) + '">'
            + '<td title="' + nombre + ' (' + parseInt(cuenta.CODIGO) + ')"><strong>' + nombre + '</strong></td>'
            + '<td class="td_monto">' + formato_monto(cuenta[montos[0].CAMPO]) + '</td>'
            + '<td class="td_monto">' + formato_monto(cuenta[montos[1].CAMPO]) + '</td>'
            + '<td class="td_monto">' + formato_monto(cuenta[montos[2].CAMPO]) + '</td>'
            // #103 (punto 11): el saldo sin signo y con su palabra ("2,200.99 debe",
            // "400.00 a favor"), como en el estado de cuenta. El orden por SALDO
            // sigue usando el valor real, con signo (comparar_cuentas).
            + '<td class="td_monto celda_saldo_cuenta" data-saldo="' + parseFloat(cuenta.SALDO) + '">' + (cuenta.CLARO ? html_saldo_claro(cuenta.CLARO) : '<strong>' + html_saldo(cuenta.SALDO, cuenta.FRASE) + '</strong>') + '</td>'
            + '<td class="td_centro">' + escapar_html_dsft(cuenta.ULTIMAFECHA) + '</td>'
            + '<td class="td_centro"><span class="boton_trazabilidad_cuenta" data-codigo="' + parseInt(cuenta.CODIGO) + '" style="cursor:pointer;" title="Trazabilidad de la cuenta"><i class="icon-accessibility fg-teal"></i></span></td>'
            + '</tr>';
        }
    if(visibles.length == 0)
        html += '<tr><td colspan="7" class="td_vacio">' + (global_resumen.CUENTAS.length == 0 ? 'Todavía no hay movimientos en el balance de ' + textos.CUENTAS : 'Ninguna cuenta para mostrar') + '</td></tr>';
    html += '</tbody></table>';
    $("#id_resumen_cuentas").html(html);
    $("#id_contador_cuentas").text(visibles.length + (visibles.length == 1 ? " cuenta" : " cuentas")
        + ((!con_ceros && en_cero > 0) ? " (" + en_cero + " en cero sin mostrar)" : ""));
    }

function ordenar_resumen(campo)
    {
    if(global_orden_resumen == campo)
        global_direccion_resumen = (global_direccion_resumen == "ASC") ? "DESC" : "ASC";
    else
        {
        global_orden_resumen = campo;
        global_direccion_resumen = (campo == "NOMBRE") ? "ASC" : "DESC";
        }
    pintar_resumen();
    }

// ===== Estado de cuenta =====
function abrir_cuenta(codigo)
    {
    codigo = parseInt(codigo);
    if(!(codigo > 0))
        return;
    global_cuenta = codigo;
    $("#id_resumen_cuentas .fila_cuenta").removeClass("fila_cuenta_abierta");
    $("#id_resumen_cuentas .fila_cuenta[data-codigo=" + codigo + "]").addClass("fila_cuenta_abierta");
    cargar_estado_cuenta();
    }

// El rango va vacio la primera vez: el servidor pone los ultimos 90 dias y
// los devuelve.
function cargar_estado_cuenta()
    {
    if(!(global_cuenta > 0))
        {
        pintar_estado_cuenta();
        return;
        }
    $("#id_espera").show();
    var pestana = global_pestana;
    var cuenta  = global_cuenta;
    var url = "funciones_ajax.php?funcion=estado_cuenta_balance_dsft"
        + "&parametro1=" + pestana
        + "&parametro2=" + cuenta
        + "&parametro3=" + encodeURIComponent($("#id_fecha_desde").val())
        + "&parametro4=" + encodeURIComponent($("#id_fecha_hasta").val())
        + "&parametro5=" + ($("#id_ver_anulados").is(":checked") ? 1 : 0);
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        if(pestana != global_pestana || cuenta != global_cuenta)
            return; // se abrio otra cuenta mientras tanto
        var datos = leer_json_balances(data, "No se pudo cargar el estado de cuenta");
        if(datos.ERROR)
            {
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        global_estado_cuenta = datos;
        global_empresa = String(datos.EMPRESA || global_empresa);
        // El PDF guardado es de otra cuenta, otro rango u otros datos: fuera.
        if(global_pdf.CLAVE != "" && global_pdf.CLAVE != clave_pdf_estado() && !$("#id_dialog_pdf").dialog("isOpen"))
            olvidar_pdf_estado();
        // Las fechas que uso el servidor (sin disparar otra carga).
        flatpickr_desde.setDate(datos.DESDE, false);
        flatpickr_hasta.setDate(datos.HASTA, false);
        pintar_estado_cuenta();
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo cargar el estado de cuenta");
        });
    }

// Numero de un cargo (invoice o factura) como enlace a su consolidado, con el
// detalle expandido. Todos usan la MISMA pestana (consolidado_dsft): el primer
// clic la abre y los siguientes la reutilizan (abrir_enlace_consolidado). El de
// una factura de finca lleva ademas &factura=<codigo>: el consolidado baja
// hasta la tarjeta de ESA factura y la resalta unos segundos.
function html_numero_documento(fila)
    {
    var numero = escapar_html_dsft(fila.NUMERO != "" ? fila.NUMERO : "(sin número)");
    if((fila.TIPO == "INVOICE" || fila.TIPO == "FACTURAFINCA" || fila.TIPO == "COMISION") && parseInt(fila.CONSOLIDADO) > 0)
        {
        var a_la_factura = (fila.TIPO == "FACTURAFINCA" && parseInt(fila.FACTURA) > 0);
        return '<a class="enlace_consolidado" href="consola_consolidado.php?codigo=' + parseInt(fila.CONSOLIDADO)
            + (a_la_factura ? '&factura=' + parseInt(fila.FACTURA) : '') + '" target="consolidado_dsft" title="Abrir el consolidado '
            + parseInt(fila.CONSOLIDADO) + (a_la_factura ? ' en esta factura' : '') + '">' + numero + '</a>';
        }
    return (fila.NUMERO != "") ? numero : "";
    }

function pintar_estado_cuenta()
    {
    var textos = TEXTOS_PESTANA[global_pestana];
    if(!(global_cuenta > 0) || !global_estado_cuenta)
        {
        $("#id_titulo_estado").text("ESTADO DE CUENTA");
        $("#id_caja_resumen_estado").html("").hide();
        $("#id_salidas_estado").hide();
        $("#id_barra_estado").hide();
        $("#id_nota_estado").hide();
        $("#id_estado_cuenta").html('<div class="td_vacio" style="padding: 40px; color: #888; text-align: center; font-size: 13px;">Elija una cuenta del resumen para ver su estado de cuenta.</div>');
        return;
        }
    var datos    = global_estado_cuenta;
    var es_finca = (datos.CUENTA.TIPO == "FINCA");
    var es_comisionista = (datos.CUENTA.TIPO == "COMISIONISTA");
    // #086: PAGAR COMISION solo en un comisionista y con el permiso 57; ahi
    // AGREGAR queda para AJUSTE y SALDO INICIAL (permiso 56).
    $("#id_boton_pagar_comision").toggle(es_comisionista && global_puede_pagar_comision == 1);
    $("#id_boton_agregar").toggle(!es_comisionista || global_puede_ajustar == 1);
    $("#id_titulo_estado").text("ESTADO DE CUENTA - " + textos.CUENTA + ": " + datos.CUENTA.NOMBRE);
    // #097: la caja de resumen, en una sola fila, y el texto del boton segun
    // lo que el dialogo ofrece (en un comisionista, solo ajuste y saldo inicial).
    $("#id_caja_resumen_estado").html(html_caja_resumen_estado(datos)).css("display", "flex");
    $("#id_boton_agregar").text(es_comisionista ? "AGREGAR AJUSTE O SALDO INICIAL" : "AGREGAR PAGO O CRÉDITO");
    $("#id_salidas_estado").css("display", "flex");
    $("#id_barra_estado").css("display", "flex");
    if(parseInt(datos.POSTERIORES) > 0)
        $("#id_nota_estado").text((parseInt(datos.POSTERIORES) == 1 ? "Hay 1 movimiento con fecha posterior" : "Hay " + parseInt(datos.POSTERIORES) + " movimientos con fecha posterior")
            + " al rango: el saldo actual lo cuenta, el saldo del rango no.").show();
    else
        $("#id_nota_estado").hide();

    var columnas = (es_finca || es_comisionista) ? 11 : 8;
    var html = '<table class="grid_balance" id="id_tabla_estado"><thead><tr>';
    if(es_comisionista)
        html += '<th>FECHA</th><th>INVOICE</th><th>CLIENTE</th><th>MARCACIÓN</th><th>BASE FLORES</th><th>%</th><th>COMISIÓN</th><th>PAGO AL COMISIONISTA</th><th>DETALLE</th><th>SALDO</th><th></th>';
    else if(es_finca)
        html += '<th>FECHA</th><th># INV</th><th>MARCACIÓN</th><th>FULLBOXES</th><th>TALLOS</th><th>$ INV</th><th>PAGO A LA FINCA</th><th>DETALLE PAGO</th><th>CRÉDITO</th><th>SALDO</th><th></th>';
    else
        html += '<th>FECHA</th><th>TRANSACCIÓN</th><th>MARCACIÓN</th><th>INVOICE</th><th>PAGO DEL CLIENTE</th><th>CRÉDITO</th><th>SALDO</th><th></th>';
    html += '</tr></thead><tbody>';
    html += '<tr class="fila_saldo_anterior"><td></td><td colspan="' + (columnas - 3) + '"><strong>SALDO ANTERIOR</strong> (todo lo anterior al ' + escapar_html_dsft(datos.DESDE) + ')</td>'
        + '<td class="td_monto">' + html_saldo_claro(datos.CLAROANTERIOR) + '</td><td></td></tr>';
    for(var i=1; i<=datos.FILAS.length; i++)
        {
        var fila    = datos.FILAS[i-1];
        var vigente = (parseInt(fila.VIGENTE) == 1);
        var anular  = (parseInt(fila.ANULABLE) == 1)
            ? '<a class="anular_movimiento" data-movimiento="' + parseInt(fila.CODIGO) + '" title="Anular este movimiento"><i class="icon-cancel"></i></a>'
            : '';
        html += '<tr class="' + (vigente ? 'fila_movimiento' : 'fila_anulada') + '" data-movimiento="' + parseInt(fila.CODIGO) + '" title="' + escapar_html_dsft(fila.REGISTRO) + '">';
        html += '<td class="td_centro">' + (fila.FECHA != "" ? escapar_html_dsft(fila.FECHA) : 'sin fecha') + '</td>';
        if(es_comisionista)
            {
            // La comision lleva su invoice (enlace al consolidado), el cliente,
            // la base y el porcentaje con que se transmitio.
            var es_comision = (fila.TIPO == "COMISION");
            html += '<td>' + (es_comision ? html_numero_documento(fila) : '') + '</td>';
            html += '<td>' + escapar_html_dsft(fila.CLIENTE || "") + '</td>';
            html += '<td>' + escapar_html_dsft(fila.MARCACION) + '</td>';
            html += '<td class="td_monto">' + ((es_comision && fila.BASE !== null) ? formato_monto(fila.BASE) : '') + '</td>';
            html += '<td class="td_centro">' + ((es_comision && fila.PORCENTAJE !== null) ? parseFloat(fila.PORCENTAJE).toFixed(2) + '%' : '') + '</td>';
            html += '<td class="td_monto">' + html_monto_columna(fila.CARGO) + '</td>';
            html += '<td class="td_monto">' + html_monto_columna(fila.PAGO) + '</td>';
            html += '<td>' + escapar_html_dsft(fila.DETALLE) + '</td>';
            }
        else if(es_finca)
            {
            html += '<td>' + html_numero_documento(fila) + '</td>';
            html += '<td>' + escapar_html_dsft(fila.MARCACION) + '</td>';
            html += '<td class="td_centro">' + (fila.FULLS !== null ? formato_fulls(fila.FULLS) : '') + '</td>';
            html += '<td class="td_monto">' + (fila.TALLOS !== null ? formato_numero_dsft(parseInt(fila.TALLOS), 0) : '') + '</td>';
            html += '<td class="td_monto">' + html_monto_columna(fila.CARGO) + '</td>';
            html += '<td class="td_monto">' + html_monto_columna(fila.PAGO) + '</td>';
            html += '<td>' + escapar_html_dsft(fila.DETALLE) + '</td>';
            html += '<td class="td_monto">' + html_monto_columna(fila.CREDITO) + '</td>';
            }
        else
            {
            if(fila.TIPO == "INVOICE")
                html += '<td>INV ' + html_numero_documento(fila) + '</td>';
            else
                html += '<td>' + escapar_html_dsft(fila.TRANSACCION) + '</td>';
            html += '<td>' + escapar_html_dsft(fila.MARCACION) + '</td>';
            html += '<td class="td_monto">' + html_monto_columna(fila.CARGO) + '</td>';
            html += '<td class="td_monto">' + html_monto_columna(fila.PAGO) + '</td>';
            html += '<td class="td_monto">' + html_monto_columna(fila.CREDITO) + '</td>';
            }
        html += '<td class="td_monto">' + (vigente ? html_saldo_claro(fila.CLAROSALDO) : '') + '</td>';
        html += '<td class="td_centro">' + anular + '</td>';
        html += '</tr>';
        if(!vigente)
            html += '<tr class="fila_motivo_anulado"><td colspan="' + columnas + '">' + escapar_html_dsft(fila.ANULADO) + '</td></tr>';
        }
    if(datos.FILAS.length == 0)
        html += '<tr><td colspan="' + columnas + '" class="td_vacio">Sin movimientos entre el ' + escapar_html_dsft(datos.DESDE) + ' y el ' + escapar_html_dsft(datos.HASTA) + '</td></tr>';
    html += '</tbody><tfoot><tr><td></td>';
    if(es_comisionista)
        html += '<td colspan="5"><strong>TOTALES DEL RANGO</strong></td>'
            + '<td class="td_monto"><strong>' + formato_monto(datos.TOTALES.CARGOS) + '</strong></td>'
            + '<td class="td_monto"><strong>' + formato_monto(datos.TOTALES.PAGOS) + '</strong></td>'
            + '<td></td>';
    else if(es_finca)
        html += '<td colspan="2"><strong>TOTALES DEL RANGO</strong></td>'
            + '<td class="td_centro"><strong>' + formato_fulls(datos.TOTALES.FULLS) + '</strong></td>'
            + '<td class="td_monto"><strong>' + formato_numero_dsft(parseInt(datos.TOTALES.TALLOS), 0) + '</strong></td>'
            + '<td class="td_monto"><strong>' + formato_monto(datos.TOTALES.CARGOS) + '</strong></td>'
            + '<td class="td_monto"><strong>' + formato_monto(datos.TOTALES.PAGOS) + '</strong></td>'
            + '<td></td>'
            + '<td class="td_monto"><strong>' + formato_monto(datos.TOTALES.CREDITOS) + '</strong></td>';
    else
        html += '<td colspan="2"><strong>TOTALES DEL RANGO</strong></td>'
            + '<td class="td_monto"><strong>' + formato_monto(datos.TOTALES.CARGOS) + '</strong></td>'
            + '<td class="td_monto"><strong>' + formato_monto(datos.TOTALES.PAGOS) + '</strong></td>'
            + '<td class="td_monto"><strong>' + formato_monto(datos.TOTALES.CREDITOS) + '</strong></td>';
    html += '<td class="td_monto">' + html_saldo_claro(datos.CLAROFINAL) + '</td><td></td></tr>';
    // #097: el saldo ya no se repite debajo de los totales.
    html += '</tfoot></table>';
    $("#id_estado_cuenta").html(html);
    }

// Direccion de una salida (Excel o PDF) del rango que esta en pantalla (solo
// vigentes).
function url_salida_estado(funcion)
    {
    return "funciones_ajax.php?funcion=" + funcion
        + "&parametro1=" + global_pestana
        + "&parametro2=" + global_cuenta
        + "&parametro3=" + encodeURIComponent(global_estado_cuenta.DESDE)
        + "&parametro4=" + encodeURIComponent(global_estado_cuenta.HASTA)
        + "&t=" + (new Date()).getTime();
    }

// Excel, por un iframe oculto: el servidor lo manda como adjunto y la pagina
// no se mueve.
function descargar_excel_estado()
    {
    if(!(global_cuenta > 0) || !global_estado_cuenta)
        return;
    var marco = $("#id_marco_descargas");
    if(marco.length == 0)
        marco = $('<iframe id="id_marco_descargas" style="display: none;"></iframe>').appendTo("body");
    marco.attr("src", url_salida_estado("excel_estado_cuenta_balance_dsft"));
    }

// Abre el consolidado de un enlace del estado de cuenta en la pestana de
// consolidados (una sola, con nombre) y la trae al frente. Si el navegador no
// deja abrirla desde aqui, devuelve false y el enlace sigue su camino normal
// (su target es la misma pestana).
function abrir_enlace_consolidado(direccion)
    {
    var ventana = window.open(direccion, "consolidado_dsft");
    if(!ventana)
        return false;
    ventana.focus();
    return true;
    }

// ===== PDF en un dialogo (#085 complemento 2) =====
// De que es el PDF: la cuenta, el rango y lo que el estado de cuenta tiene
// ahora (solo vigentes, que es lo que lleva el PDF). Mientras no cambie, el
// PDF ya generado sirve; si cambia algo (otra cuenta, otro rango, un
// movimiento nuevo o anulado, el nombre de la empresa), se genera de nuevo.
function clave_pdf_estado()
    {
    if(!(global_cuenta > 0) || !global_estado_cuenta)
        return "";
    var datos    = global_estado_cuenta;
    var vigentes = 0;
    for(var i=1; i<=datos.FILAS.length; i++)
        {
        if(parseInt(datos.FILAS[i-1].VIGENTE) == 1)
            vigentes++;
        }
    return [datos.CUENTA.TIPO, datos.CUENTA.CODIGO, datos.CUENTA.NOMBRE, datos.DESDE, datos.HASTA, datos.SALDOANTERIOR, datos.SALDOFINAL, datos.SALDOACTUAL,
        datos.TOTALES.CARGOS, datos.TOTALES.PAGOS, datos.TOTALES.CREDITOS, vigentes, datos.EMPRESA].join("|");
    }

// Cerca del 90 % del ancho y del alto de la ventana.
function medida_dialogo_pdf()
    {
    return {ANCHO: Math.max(320, Math.round($(window).width() * 0.9)), ALTO: Math.max(240, Math.round($(window).height() * 0.9))};
    }

// Si la ventana cambia de tamano con el dialogo abierto, el dialogo la sigue.
function ajustar_dialogo_pdf()
    {
    var dialogo = $("#id_dialog_pdf");
    if(!dialogo.hasClass("ui-dialog-content") || !dialogo.dialog("isOpen"))
        return;
    var medida = medida_dialogo_pdf();
    dialogo.dialog("option", {width: medida.ANCHO, height: medida.ALTO});
    dialogo.dialog("option", "position", {my: "center", at: "center", of: window});
    }

// Lo que se ve dentro del dialogo: "ESPERA" (generando), "VISOR" (el PDF) o
// "ERROR" (el mensaje). DESCARGAR solo sirve con el PDF a la vista.
function pintar_dialogo_pdf(estado, mensaje)
    {
    $("#id_espera_pdf").css("display", estado == "ESPERA" ? "flex" : "none");
    $("#id_error_pdf").css("display", estado == "ERROR" ? "flex" : "none").text(estado == "ERROR" ? mensaje : "");
    $("#id_visor_pdf").css("display", estado == "VISOR" ? "block" : "none");
    $("#id_boton_descargar_pdf").prop("disabled", estado != "VISOR").toggleClass("ui-state-disabled", estado != "VISOR");
    }

// Suelta lo que el visor tiene cargado (el PDF sale de la memoria del visor y
// su direccion deja de servir).
function soltar_visor_pdf()
    {
    $("#id_visor_pdf").attr("src", "about:blank");
    if(global_pdf.DIRECCION != "")
        {
        URL.revokeObjectURL(global_pdf.DIRECCION);
        global_pdf.DIRECCION = "";
        }
    }

// Olvida el PDF generado y corta el pedido en curso, si lo hay.
function olvidar_pdf_estado()
    {
    if(global_pdf.PEDIDO)
        {
        var pedido = global_pdf.PEDIDO;
        global_pdf.PEDIDO = null;
        pedido.abort();
        }
    soltar_visor_pdf();
    global_pdf.CLAVE  = "";
    global_pdf.BLOB   = null;
    global_pdf.NOMBRE = "";
    }

// Nombre del archivo: el que manda el servidor (dice la cuenta y el rango); si
// no viene, se arma aqui igual.
function nombre_archivo_pdf(cabecera)
    {
    var partes = /filename="([^"]+)"/.exec(String(cabecera || ""));
    if(partes && partes[1] != "")
        return partes[1];
    var datos = global_estado_cuenta;
    return "ESTADO_CUENTA_" + String(datos.CUENTA.NOMBRE).replace(/[^A-Za-z0-9 _.\-]/g, "_") + "_" + datos.DESDE + "_" + datos.HASTA + ".pdf";
    }

// El PDF ya generado, en el visor.
function mostrar_pdf_estado()
    {
    if(!global_pdf.BLOB)
        return;
    if(global_pdf.DIRECCION == "")
        global_pdf.DIRECCION = URL.createObjectURL(global_pdf.BLOB);
    $("#id_visor_pdf").attr("src", global_pdf.DIRECCION);
    pintar_dialogo_pdf("VISOR", "");
    }

// El aviso que mando el servidor en lugar del PDF (texto), o el de siempre.
function error_pdf_estado(texto)
    {
    texto = $.trim($("<textarea></textarea>").html(String(texto || "")).text());
    if(texto == "" || texto.length > 300 || texto.charAt(0) == "<")
        texto = "No se pudo generar el PDF del estado de cuenta";
    pintar_dialogo_pdf("ERROR", texto);
    }

// Icono de PDF: abre el dialogo con el estado de cuenta que esta en pantalla
// (solo vigentes). El servidor lo saca del Excel (exige el permiso 55) y aqui
// llega entero, para verlo y para DESCARGAR. Si el PDF de esta misma cuenta,
// rango y datos ya se genero, se muestra ese sin pedirlo otra vez.
function abrir_pdf_estado()
    {
    if(!(global_cuenta > 0) || !global_estado_cuenta)
        return;
    var datos   = global_estado_cuenta;
    var clave   = clave_pdf_estado();
    var medida  = medida_dialogo_pdf();
    var dialogo = $("#id_dialog_pdf");
    dialogo.dialog("option", {width: medida.ANCHO, height: medida.ALTO});
    dialogo.dialog("option", "title", "Estado de cuenta - " + datos.CUENTA.NOMBRE + " - " + datos.DESDE + " a " + datos.HASTA);
    dialogo.dialog("open");
    dialogo.dialog("option", "position", {my: "center", at: "center", of: window});
    if(global_pdf.BLOB && global_pdf.CLAVE == clave)
        {
        mostrar_pdf_estado();
        return;
        }
    olvidar_pdf_estado();
    global_pdf.CLAVE = clave;
    pintar_dialogo_pdf("ESPERA", "");
    var pedido = new XMLHttpRequest();
    global_pdf.PEDIDO = pedido;
    pedido.open("GET", url_salida_estado("pdf_estado_cuenta_balance_dsft"), true);
    pedido.responseType = "blob";
    pedido.onload = function()
        {
        if(global_pdf.PEDIDO !== pedido)
            return; // se cerro el dialogo o se pidio otro
        global_pdf.PEDIDO = null;
        var tipo = String(pedido.getResponseHeader("Content-Type") || "").toLowerCase();
        if(pedido.status == 200 && tipo.indexOf("application/pdf") == 0 && pedido.response && pedido.response.size > 0)
            {
            global_pdf.BLOB   = pedido.response;
            global_pdf.NOMBRE = nombre_archivo_pdf(pedido.getResponseHeader("Content-Disposition"));
            mostrar_pdf_estado();
            return;
            }
        global_pdf.CLAVE = "";
        if(pedido.status == 200 && pedido.response && pedido.response.size > 0 && pedido.response.size < 4000)
            {
            // No es un PDF: es el aviso del servidor (sin permiso, Drive...).
            var lector = new FileReader();
            lector.onload = function()
                {
                error_pdf_estado(lector.result);
                };
            lector.onerror = function()
                {
                error_pdf_estado("");
                };
            lector.readAsText(pedido.response);
            return;
            }
        error_pdf_estado(pedido.status == 401 ? "La sesión terminó: vuelva a ingresar para generar el PDF" : "");
        };
    pedido.onerror = function()
        {
        if(global_pdf.PEDIDO !== pedido)
            return;
        global_pdf.PEDIDO = null;
        global_pdf.CLAVE  = "";
        error_pdf_estado("");
        };
    pedido.send();
    }

// DESCARGAR: baja el mismo PDF que esta en el visor (no se genera otro).
function descargar_pdf_estado()
    {
    if(!global_pdf.BLOB || global_pdf.DIRECCION == "")
        return;
    var enlace = document.createElement("a");
    enlace.href = global_pdf.DIRECCION;
    enlace.download = global_pdf.NOMBRE;
    document.body.appendChild(enlace);
    enlace.click();
    document.body.removeChild(enlace);
    }

// Al cerrar el dialogo: se corta lo que estuviera en curso y el visor suelta
// el PDF. El archivo ya generado queda a mano solo mientras sirva (misma
// cuenta, rango y datos), para no generarlo otra vez al volver a abrir.
function cerrar_dialogo_pdf()
    {
    if(global_pdf.PEDIDO)
        {
        olvidar_pdf_estado();
        return;
        }
    soltar_visor_pdf();
    pintar_dialogo_pdf("", "");
    }

// ===== Ingreso a mano =====
// Las mismas validaciones (y los mismos mensajes) que el servidor
// (monto_balance_valido_dsft). "OK" o el mensaje.
function valida_monto_balance(texto, con_signo)
    {
    texto = $.trim(texto);
    if(/^-?\d+,\d+$/.test(texto))
        texto = texto.replace(",", ".");
    if(!/^-?\d+(\.\d+)?$/.test(texto))
        return "El monto tiene que ser un número (por ejemplo 1250.50)";
    if(/\.\d{3,}$/.test(texto))
        return "El monto puede tener hasta 2 decimales";
    var valor = parseFloat(texto);
    if(!con_signo && valor <= 0)
        return "El monto tiene que ser mayor a 0";
    if(con_signo && Math.abs(valor) < 0.005)
        return "El monto no puede ser 0";
    if(Math.abs(valor) > 9999999999.99)
        return "El monto es demasiado grande";
    return "OK";
    }

// Abre el dialogo AGREGAR para la cuenta abierta. AJUSTE y SALDO INICIAL solo
// aparecen con el permiso 56 (y el servidor los rechaza igual si se piden a
// mano sin el).
// #086: modo "PAGOCOMISION" (boton PAGAR COMISION de un comisionista, permiso
// 57): solo el pago, con el MONTO ya escrito con el saldo actual (se puede
// cambiar para pagar una parte; vacio si el saldo es 0 o negativo). En un
// comisionista, AGREGAR ofrece solo AJUSTE y SALDO INICIAL (no hay credito).
function abrir_dialogo_movimiento(modo)
    {
    if(!(global_cuenta > 0) || !global_estado_cuenta || global_ocupado_balance)
        return;
    var pago_comision   = (modo == "PAGOCOMISION");
    var es_comisionista = (global_pestana == "COMISIONISTA");
    if(pago_comision && (!es_comisionista || global_puede_pagar_comision != 1))
        return;
    if(es_comisionista && !pago_comision && global_puede_ajustar != 1)
        return;
    // Cada tipo dice de quien es (PAGO DEL CLIENTE, PAGO A LA FINCA...); el
    // valor que se graba es el de siempre.
    var tipos  = TEXTOS_PESTANA[global_pestana].TIPOS;
    var select = $("#id_tipo_movimiento");
    select.empty();
    if(pago_comision || !es_comisionista)
        select.append(new Option(tipos.PAGO, "PAGO"));
    if(!es_comisionista)
        select.append(new Option(tipos.CREDITO, "CREDITO"));
    if(global_puede_ajustar == 1 && !pago_comision)
        {
        select.append(new Option(tipos.AJUSTE, "AJUSTE"));
        select.append(new Option(tipos.SALDOINICIAL, "SALDOINICIAL"));
        }
    select.val(select.find("option").first().val()).trigger("change.select2");
    $("#id_dialog_movimiento").dialog("option", "title", pago_comision ? "Pagar comisión" : "Agregar movimiento");
    flatpickr_movimiento.setDate(global_fecha_hoy, false);
    var saldo = parseFloat(global_estado_cuenta.SALDOACTUAL);
    $("#id_monto_movimiento").val((pago_comision && saldo > 0) ? saldo.toFixed(2) : "");
    $("#id_detalle_movimiento").val("");
    $("#id_documento_movimiento").val("");
    $("#id_marcacion_movimiento").html('<option value="0">(sin marcación)</option>').val("0").trigger("change.select2");
    if(global_pestana == "CLIENTE")
        {
        // Las marcaciones de este cliente (opcional, solo en un credito).
        $.get("funciones_ajax.php?funcion=opciones_marcaciones_por_cliente_dsft&parametro1=" + global_cuenta, function(opciones)
            {
            $("#id_marcacion_movimiento").html(opciones);
            $("#id_marcacion_movimiento option[value=0]").text("(sin marcación)");
            $("#id_marcacion_movimiento").val("0").trigger("change.select2");
            });
        }
    pintar_campos_movimiento();
    $("#id_cuenta_movimiento").text(TEXTOS_PESTANA[global_pestana].CUENTA + ": " + global_estado_cuenta.CUENTA.NOMBRE);
    $("#id_dialog_movimiento").dialog("open");
    $("#id_monto_movimiento").focus().select();
    }

// Que campos lleva cada tipo.
function pintar_campos_movimiento()
    {
    var tipo = $("#id_tipo_movimiento").val();
    var con_signo = (tipo == "AJUSTE" || tipo == "SALDOINICIAL");
    $("#id_fila_detalle").toggle(tipo != "SALDOINICIAL");
    $("#id_fila_documento").toggle(tipo == "CREDITO");
    $("#id_fila_marcacion").toggle(tipo == "CREDITO" && global_pestana == "CLIENTE");
    $("#id_etiqueta_detalle").text(tipo == "AJUSTE" ? "DETALLE (obligatorio):" : "DETALLE:");
    $("#id_detalle_movimiento").attr("placeholder", tipo == "PAGO" ? "Banco o referencia" : "");
    $("#id_etiqueta_documento").text(global_pestana == "FINCA" ? "FACTURA (opcional):" : "INVOICE (opcional):");
    // La ayuda dice de quien es el movimiento y a quien le baja o le sube la
    // deuda, con el nombre de la empresa (.text(): no se interpreta como HTML).
    var ayudas = TEXTOS_PESTANA[global_pestana].AYUDAS;
    $("#id_ayuda_movimiento").text(texto_con_empresa(ayudas[tipo] ? ayudas[tipo] : ""));
    $("#id_monto_movimiento").attr("placeholder", con_signo ? "0.00 o -0.00" : "0.00");
    }

// "OK" o el mensaje (los mismos del servidor).
function valida_movimiento()
    {
    var tipo = $("#id_tipo_movimiento").val();
    var fecha = $("#id_fecha_movimiento").val();
    if(!/^\d{4}-\d{2}-\d{2}$/.test(fecha))
        return "La fecha tiene que ser aaaa-mm-dd y existir (por ejemplo 2026-12-16)";
    var mensaje = valida_monto_balance($("#id_monto_movimiento").val(), tipo == "AJUSTE" || tipo == "SALDOINICIAL");
    if(mensaje != "OK")
        return mensaje;
    var detalle = $.trim($("#id_detalle_movimiento").val());
    if(detalle.length > 255)
        return "El detalle puede tener hasta 255 caracteres";
    if(tipo == "AJUSTE" && detalle == "")
        return "El ajuste necesita un detalle";
    if(tipo == "CREDITO" && $.trim($("#id_documento_movimiento").val()).length > 64)
        return "El documento puede tener hasta 64 caracteres";
    return "OK";
    }

// GUARDAR: el servidor vuelve a validar todo y toma el usuario de la sesion.
function guardar_movimiento()
    {
    if(global_ocupado_balance)
        return;
    var mensaje = valida_movimiento();
    if(mensaje != "OK")
        {
        messageBox(escapar_html_dsft(mensaje));
        return;
        }
    var tipo = $("#id_tipo_movimiento").val();
    global_ocupado_balance = true;
    var botones = $("#id_dialog_movimiento").dialog("widget").find(".ui-dialog-buttonpane button");
    botones.prop("disabled", true);
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=agregar_movimiento_balance_dsft",
        {
        tipo_cuenta: global_pestana,
        cuenta:      global_cuenta,
        tipo:        tipo,
        fecha:       $("#id_fecha_movimiento").val(),
        monto:       $.trim($("#id_monto_movimiento").val()),
        detalle:     (tipo == "SALDOINICIAL") ? "" : $.trim($("#id_detalle_movimiento").val()),
        documento:   (tipo == "CREDITO") ? $.trim($("#id_documento_movimiento").val()) : "",
        marcacion:   (tipo == "CREDITO" && global_pestana == "CLIENTE") ? $("#id_marcacion_movimiento").val() : 0
        }, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        global_ocupado_balance = false;
        botones.prop("disabled", false);
        $("#id_espera").hide();
        var datos = leer_json_balances(data, "No se pudo grabar el movimiento");
        if(datos.ERROR)
            {
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        $("#id_dialog_movimiento").dialog("close");
        refrescar_tras_movimiento();
        aviso_breve(datos.MENSAJE, $("#id_boton_agregar")[0]);
        });
    obj_ajax.error(function()
        {
        global_ocupado_balance = false;
        botones.prop("disabled", false);
        messageBox("No se pudo grabar el movimiento");
        });
    }

// Despues de guardar o anular: el resumen (totales y saldos) y el estado de
// cuenta, sin recargar la pagina.
function refrescar_tras_movimiento()
    {
    cargar_resumen(function()
        {
        cargar_estado_cuenta();
        });
    }

// ===== Anular =====
// SI / NO con motivo obligatorio. La fila no se borra: queda anulada.
function preguntar_anular(codigo_movimiento)
    {
    if(global_ocupado_balance)
        return;
    global_movimiento_anular = parseInt(codigo_movimiento) || 0;
    var fila = null;
    for(var i=1; i<=global_estado_cuenta.FILAS.length; i++)
        {
        if(global_estado_cuenta.FILAS[i-1].CODIGO == global_movimiento_anular)
            fila = global_estado_cuenta.FILAS[i-1];
        }
    if(!fila)
        return;
    var monto = (parseFloat(fila.CARGO) != 0) ? fila.CARGO : -(parseFloat(fila.PAGO) + parseFloat(fila.CREDITO));
    var html = '<p style="margin:0 0 8px;">¿Anular este movimiento? Deja de sumar en la cuenta; no se borra.</p>'
        + '<p style="margin:0 0 8px;"><strong>' + escapar_html_dsft(fila.FECHA) + ' · ' + escapar_html_dsft(fila.TRANSACCION) + ' · ' + formato_monto(monto) + '</strong></p>'
        + '<label style="font-size:12px; display:block; margin-bottom:3px;">Motivo (obligatorio):</label>'
        + '<textarea id="id_motivo_anular" class="texto_libre" maxlength="255" rows="2" style="width:100%; font-size:12px; box-sizing:border-box;"></textarea>';
    $("#id_dialog_anular").html(html).dialog("open");
    $("#id_motivo_anular").focus();
    }

function anular_movimiento()
    {
    if(global_ocupado_balance || !(global_movimiento_anular > 0))
        return;
    var motivo = $.trim($("#id_motivo_anular").val());
    if(motivo == "")
        {
        // #097: al cerrar el aviso el foco vuelve al motivo.
        aviso_campo_dsft("Escriba el motivo de la anulación", "#id_motivo_anular");
        return;
        }
    global_ocupado_balance = true;
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=anular_movimiento_balance_dsft",
        {movimiento: global_movimiento_anular, motivo: motivo}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        global_ocupado_balance = false;
        $("#id_espera").hide();
        var datos = leer_json_balances(data, "No se pudo anular el movimiento");
        $("#id_dialog_anular").dialog("close");
        if(datos.ERROR)
            messageBox(escapar_html_dsft(datos.ERROR));
        refrescar_tras_movimiento();
        });
    obj_ajax.error(function()
        {
        global_ocupado_balance = false;
        messageBox("No se pudo anular el movimiento");
        });
    }

$(document).ready(function()
    {
    $("#id_espera").hide();
    // Todos los dialogos comparten el z-index: el que se abre sube encima de
    // los que ya estan a la vista (un aviso sobre el dialogo AGREGAR).
    $("#dialog").dialog(
        {
        modal: true,
        buttons: [{text: "Aceptar", class: 'cancelButton', click: function() {$(this).dialog("close");}}],
        autoOpen: false, dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); }
        });
    $("#id_dialog_movimiento").dialog(
        {
        modal: true,
        width: 470,
        autoOpen: false,
        dialogClass: 'myTitleClass dialogo_movimiento',
        open: function() { poner_dialogo_encima_dsft(this); },
        buttons:
            [
            {text: "GUARDAR", class: 'cancelButton', click: function() { guardar_movimiento(); }},
            {text: "CANCELAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
            ]
        });
    $("#id_dialog_anular").dialog(
        {
        modal: true,
        width: 430,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); },
        buttons:
            [
            {text: "SI", class: 'cancelButton', click: function() { anular_movimiento(); }},
            {text: "NO", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
            ]
        });

    // PDF del estado de cuenta: el visor ocupa el dialogo; la medida (90 % de
    // la ventana) se pone al abrir y sigue a la ventana si cambia.
    $("#id_dialog_pdf").dialog(
        {
        modal: true,
        width: 900,
        height: 600,
        autoOpen: false,
        dialogClass: 'myTitleClass dialogo_pdf',
        open: function() { poner_dialogo_encima_dsft(this); },
        close: function() { cerrar_dialogo_pdf(); },
        buttons:
            [
            {text: "DESCARGAR", id: "id_boton_descargar_pdf", class: 'cancelButton', click: function() { descargar_pdf_estado(); }},
            {text: "CERRAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
            ]
        });
    $(window).on("resize", function()
        {
        ajustar_dialogo_pdf();
        });

    // Fechas del rango y del movimiento.
    flatpickr_desde = flatpickr("#id_fecha_desde",
        {
        dateFormat: "Y-m-d",
        locale: "es",
        allowInput: false,
        onChange: function(selectedDates, dateStr, instance)
            {
            cargar_estado_cuenta();
            }
        });
    flatpickr_hasta = flatpickr("#id_fecha_hasta",
        {
        dateFormat: "Y-m-d",
        locale: "es",
        allowInput: false,
        onChange: function(selectedDates, dateStr, instance)
            {
            cargar_estado_cuenta();
            }
        });
    flatpickr_movimiento = flatpickr("#id_fecha_movimiento",
        {
        dateFormat: "Y-m-d",
        locale: "es",
        defaultDate: global_fecha_hoy,
        allowInput: false
        });

    // Select2 del dialogo AGREGAR: la lista se abre dentro del dialogo
    // (dropdownParent), para que no quede detras y el buscador reciba el foco.
    // El tipo tiene pocas opciones (sin buscador); la marcacion, con buscador.
    $("#id_tipo_movimiento").select2(
        {
        width: '100%',
        minimumResultsForSearch: Infinity,
        dropdownParent: $("#id_dialog_movimiento")
        });
    $("#id_marcacion_movimiento").select2(
        {
        width: '100%',
        minimumResultsForSearch: 0,
        dropdownParent: $("#id_dialog_movimiento")
        });

    // Selector de otra cuenta (una que todavia no tiene movimientos).
    iniciar_otras_cuentas();
    // #097: lista ancha en los selectores del dialogo AGREGAR y en el de otra
    // cuenta (lista_ancha_dsft, js_comun_dsft.js).
    lista_ancha_dsft("#id_tipo_movimiento, #id_marcacion_movimiento, #id_otra_cuenta");
    $("#id_otra_cuenta").on("change", function()
        {
        var codigo = parseInt($(this).val());
        if(codigo > 0)
            {
            abrir_cuenta(codigo);
            $(this).val("").trigger("change.select2");
            }
        });

    // Manejadores delegados (los datos van en data-*, nada de texto en onclick).
    $(".pestana_balance").on("click", function()
        {
        cambiar_pestana($(this).attr("data-pestana"));
        });
    $("#id_busqueda_resumen").on("input", function()
        {
        pintar_resumen();
        });
    $("#id_mostrar_ceros").on("change", function()
        {
        pintar_resumen();
        });
    $("#id_resumen_cuentas").on("click", "thead th[data-campo]", function()
        {
        ordenar_resumen($(this).attr("data-campo"));
        });
    // #099: la trazabilidad de la cuenta (sus movimientos de balance). Corta
    // el clic para no abrir el estado de cuenta.
    $("#id_resumen_cuentas").on("click", ".boton_trazabilidad_cuenta", function(evento)
        {
        evento.stopPropagation();
        abrir_trazabilidad_dsft("CUENTA", parseInt($(this).attr("data-codigo")), global_pestana);
        });
    $("#id_resumen_cuentas").on("click", ".fila_cuenta", function()
        {
        abrir_cuenta($(this).attr("data-codigo"));
        });
    $("#id_ver_anulados").on("change", function()
        {
        cargar_estado_cuenta();
        });
    $("#id_estado_cuenta").on("click", ".anular_movimiento", function()
        {
        preguntar_anular($(this).attr("data-movimiento"));
        });
    $("#id_tipo_movimiento").on("change", function()
        {
        pintar_campos_movimiento();
        });
    $("#id_boton_excel").on("click", function()
        {
        descargar_excel_estado();
        });
    $("#id_boton_pdf").on("click", function()
        {
        abrir_pdf_estado();
        });
    $("#id_boton_pagar_comision").on("click", function()
        {
        abrir_dialogo_movimiento("PAGOCOMISION");
        });
    // Enlaces al consolidado: siempre a la misma pestana, que pasa al frente.
    // Con Ctrl, Cmd, Shift o el boton del medio, el navegador hace lo suyo.
    $("#id_estado_cuenta").on("click", "a.enlace_consolidado", function(evento)
        {
        if(evento.which > 1 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey)
            return;
        if(abrir_enlace_consolidado($(this).attr("href")))
            evento.preventDefault();
        });
    $("#id_boton_ayuda_balances").on("click", function()
        {
        abrir_ayuda_dsft("id_ayuda_balances", "Cómo usar la consola de balances");
        });

    // #103 (punto 10): con ?cuenta=N, al terminar de cargar se abre esa cuenta.
    cambiar_pestana(global_pestana_inicial, abrir_cuenta_inicial);
    });
</script>
</head>
<body class="metro">
    <header class="bg-dark" data-load="barra_navegacion.php"></header>

    <!-- PESTANAS -->
    <div style="margin: 10px 0 0 0;">
        <span class="pestana_balance pestana_activa" data-pestana="CLIENTE" id="id_pestana_cliente">CLIENTES</span>
        <span class="pestana_balance" data-pestana="FINCA" id="id_pestana_finca">FINCAS</span>
        <span class="pestana_balance" data-pestana="COMISIONISTA" id="id_pestana_comisionista">COMISIONISTAS</span>
    </div>

    <!-- LAYOUT PRINCIPAL: resumen de cuentas a la izquierda + estado de cuenta a la derecha -->
    <div style="display: flex; flex-direction: row; align-items: flex-start; margin-left: 0; gap: 8px;">

        <!-- ===== COLUMNA IZQUIERDA: RESUMEN DE CUENTAS ===== -->
        <div id="id_panel_resumen" class="aida" style="width: 560px; height: 830px; overflow: hidden; display: flex; flex-direction: column; margin-top: 0;">
            <div class="ribbed-crimson" style="height: 2px;"></div>
            <span><center><strong><i class="icon-calculate fg-darkRed"></i> <span id="id_titulo_resumen">CUENTAS</span></strong>
                <i class="icon-help fg-darkRed" id="id_boton_ayuda_balances" style="cursor: pointer; margin-left: 6px;" title="Cómo usar esta consola"></i></center></span>

            <!-- Total de la pestana -->
            <div class="total_balance">
                <div class="total_principal" id="id_total_principal"></div>
                <div class="total_a_favor" id="id_total_a_favor"></div>
            </div>

            <!-- Buscador, cuentas en cero y otra cuenta -->
            <div style="padding: 5px 8px; border-bottom: 1px solid #e0e0e0; background: #f9f9f9; display: flex; align-items: center; gap: 10px;">
                <button type="button" class="boton_barra" onclick="cargar_resumen(null);">ACTUALIZAR</button>
                <label class="etiqueta_casilla" title="Mostrar también las cuentas con saldo cero"><input type="checkbox" id="id_mostrar_ceros" style="margin: 0;" />Mostrar cuentas en cero</label>
                <span style="margin-left: auto;">
                    <i class="icon-search" style="color: #88010e; vertical-align: middle;"></i>
                    <input type="text" id="id_busqueda_resumen" class="input_pequeno texto_libre" style="width: 96px; padding: 4px 4px; display: inline-block; vertical-align: middle;" placeholder="Código o nombre" title="Buscar por código o nombre" autocomplete="off" />
                </span>
            </div>
            <div style="padding: 5px 8px; border-bottom: 1px solid #e0e0e0; background: #f9f9f9; display: flex; align-items: center; gap: 10px;">
                <span style="flex: 1; min-width: 0;"><select id="id_otra_cuenta" style="width: 100%;"><option value=""></option></select></span>
                <span id="id_contador_cuentas" style="font-size: 11px; color: #555; white-space: nowrap;"></span>
            </div>

            <!-- Resumen -->
            <div id="id_resumen_cuentas" style="flex: 1; overflow-y: auto; padding: 0;">
                <!-- Se llena via AJAX -->
            </div>
        </div>

        <!-- ===== COLUMNA DERECHA: ESTADO DE CUENTA ===== -->
        <div id="id_panel_estado" class="aida" style="width: 960px; height: 830px; overflow: hidden; display: flex; flex-direction: column; margin-top: 0;">
            <div class="ribbed-crimson" style="height: 2px;"></div>
            <!-- Titulo y, a su derecha y de su mismo alto, las salidas: Excel y PDF -->
            <div style="position: relative;">
                <span><center><strong><i class="icon-list fg-darkRed"></i> <span id="id_titulo_estado">ESTADO DE CUENTA</span></strong></center></span>
                <span id="id_salidas_estado">
                    <a id="id_boton_excel" class="salida_estado salida_excel" title="Descargar el estado de cuenta en Excel"><i class="icon-file-excel"></i></a>
                    <a id="id_boton_pdf" class="salida_estado salida_pdf" title="Ver el estado de cuenta en PDF"><i class="icon-file-pdf"></i></a>
                </span>
            </div>

            <!-- Rango, anulados, saldo actual y agregar -->
            <div id="id_barra_estado" style="padding: 5px 8px; border-bottom: 1px solid #e0e0e0; background: #f9f9f9; display: none; align-items: center; gap: 10px; flex-wrap: wrap; row-gap: 5px;">
                <span style="font-size: 12px;">DESDE:</span>
                <input type="text" id="id_fecha_desde" class="input_pequeno" style="width: 96px; background-color: #fff; cursor: pointer;" autocomplete="off" />
                <span style="font-size: 12px;">HASTA:</span>
                <input type="text" id="id_fecha_hasta" class="input_pequeno" style="width: 96px; background-color: #fff; cursor: pointer;" autocomplete="off" />
                <label class="etiqueta_casilla" title="Mostrar también los movimientos anulados, tachados"><input type="checkbox" id="id_ver_anulados" style="margin: 0;" />Ver anulados</label>
                <!-- #097: el saldo actual paso a la caja de resumen de abajo. -->
                <!-- #103 (punto 11): los botones van juntos y pegados al borde derecho de
                     la barra. La clase del boton trae "margin: auto", que repartia el
                     espacio libre a sus dos lados y lo dejaba en el medio: se les
                     quita ese margen. Si no entran en el renglon (dos botones en
                     COMISIONISTAS con la ventana angosta), bajan juntos a un segundo
                     renglon, tambien a la derecha; antes se salian del panel. -->
                <span id="id_botones_estado" style="margin-left: auto; display: flex; align-items: center; gap: 10px; flex-shrink: 0;">
                <button type="button" id="id_boton_pagar_comision" class="button bg-darkRed bg-hover-red fg-white" style="flex-shrink: 0; margin: 0; display: none;" title="Pagar al comisionista: propone el saldo actual y se puede cambiar para pagar una parte">PAGAR COMISIÓN</button>
                <button type="button" id="id_boton_agregar" class="button bg-darkRed bg-hover-red fg-white" style="flex-shrink: 0; margin: 0;" onclick="abrir_dialogo_movimiento();" title="Ingresar un pago, un crédito, un ajuste o el saldo inicial">AGREGAR PAGO O CRÉDITO</button>
                </span>
            </div>
            <!-- #097: caja de resumen del estado de cuenta (html_caja_resumen_estado). -->
            <div id="id_caja_resumen_estado"></div>
            <div id="id_nota_estado" style="display: none; padding: 4px 10px; font-size: 11px; color: #8a4b00; background: #fff8e1; border-bottom: 1px solid #f0e0b0;"></div>

            <!-- Estado de cuenta -->
            <div id="id_estado_cuenta" style="flex: 1; overflow-y: auto; padding: 0;">
                <!-- Se llena via AJAX -->
            </div>
        </div>
    </div>

    <!-- DIALOGOS -->
    <div id="dialog" title="Alerta"></div>
    <div id="id_espera"><strong><i class="icon-clock fg-white"></i></strong></div>
    <div id="id_dialog_anular" title="Anular movimiento" style="display: none;"></div>
    <div id="id_dialog_pdf" title="Estado de cuenta" style="display: none;">
        <div id="id_espera_pdf"><strong><i class="icon-clock"></i> Generando PDF…</strong></div>
        <div id="id_error_pdf"></div>
        <iframe id="id_visor_pdf" title="Estado de cuenta en PDF" src="about:blank"></iframe>
    </div>
    <div id="id_dialog_movimiento" title="Agregar movimiento" style="display: none;">
        <div id="id_cuenta_movimiento" style="font-size: 13px; font-weight: bold; color: #88010e; margin-bottom: 8px;"></div>
        <table class="tabla_movimiento" style="width: 100%;">
            <colgroup>
                <col style="width: 36%;">
                <col style="width: 64%;">
            </colgroup>
            <tr>
                <td class="td_etiqueta">TIPO:</td>
                <td><select id="id_tipo_movimiento" style="width: 100%;"></select></td>
            </tr>
            <tr>
                <td class="td_etiqueta">FECHA:</td>
                <td><input type="text" id="id_fecha_movimiento" class="input_pequeno" style="width: 110px; background-color: #fff; cursor: pointer;" autocomplete="off" /></td>
            </tr>
            <tr>
                <td class="td_etiqueta">MONTO (USD):</td>
                <td><input type="text" id="id_monto_movimiento" class="input_pequeno" style="width: 110px; text-align: right;" maxlength="16" autocomplete="off" /></td>
            </tr>
            <tr id="id_fila_detalle">
                <td class="td_etiqueta" id="id_etiqueta_detalle">DETALLE:</td>
                <td><input type="text" id="id_detalle_movimiento" class="input_pequeno texto_libre" style="width: 100%;" maxlength="255" autocomplete="off" /></td>
            </tr>
            <tr id="id_fila_documento">
                <td class="td_etiqueta" id="id_etiqueta_documento">DOCUMENTO (opcional):</td>
                <td><input type="text" id="id_documento_movimiento" class="input_pequeno" style="width: 100%;" maxlength="64" autocomplete="off" /></td>
            </tr>
            <tr id="id_fila_marcacion">
                <td class="td_etiqueta">MARCACIÓN (opcional):</td>
                <td><select id="id_marcacion_movimiento" style="width: 100%;"><option value="0">(sin marcación)</option></select></td>
            </tr>
        </table>
        <div id="id_ayuda_movimiento" style="font-size: 11px; color: #666;"></div>
    </div>

    <!-- AYUDA -->
    <div id="id_ayuda_balances" style="display: none; font-size: 12px; line-height: 1.6;">
        <ul style="margin: 0 0 0 16px; padding: 0;">
            <li>Cada pestaña muestra una fila por cuenta con movimientos: lo cargado (invoices o facturas transmitidos desde los consolidados), los pagos, los créditos y el saldo. Arriba está el total de la pestaña; los saldos a favor van aparte.</li>
            <li>Cada saldo dice a favor de quién es. En <strong>CLIENTES</strong>, un saldo positivo es lo que el cliente debe a <span class="nombre_empresa"></span>; uno <span class="monto_a_favor">en azul y con signo menos</span> es a favor del cliente (pagó de más). En <strong>FINCAS</strong>, un saldo positivo es lo que <span class="nombre_empresa"></span> debe a la finca; uno <span class="monto_a_favor">en azul y con signo menos</span> es a favor de <span class="nombre_empresa"></span> (un anticipo). Donde no entra el texto completo, se ve al pasar el mouse por el saldo. Esto vale para el resumen de cuentas; el estado de cuenta dice el saldo sin signo.</li>
            <li>Las cuentas con saldo cero no se muestran, salvo con la casilla <strong>Mostrar cuentas en cero</strong>. Para ingresar algo en una cuenta que todavía no tiene movimientos, elíjala en <strong>Abrir la cuenta de…</strong></li>
            <li>El clic en una cuenta abre su estado de cuenta: por defecto, los últimos 90 días, con el <strong>SALDO ANTERIOR</strong> en la primera fila. Arriba, en una fila, van el saldo anterior, lo cargado, lo pagado y los créditos del rango y, más grande, el saldo actual dicho sin signo: en rojo oscuro si se debe, <span class="monto_a_favor">en azul</span> si es a favor y en verde si la cuenta está al día. En la columna SALDO cada saldo lleva su palabra ("debe", "por pagar", "a favor"). El número de un invoice abre su consolidado; el de una factura de finca lo abre además en la tarjeta de esa factura, resaltada unos segundos. Todos usan la misma pestaña de consolidados: el primer clic la abre y los siguientes la reutilizan. Esos cargos no se cambian aquí.</li>
            <li><strong>AGREGAR PAGO O CRÉDITO</strong> ingresa un pago o un crédito; cada tipo dice de quién es (pago del cliente, pago a la finca, crédito al cliente, crédito de la finca). Con el permiso de ajustes también se puede ingresar un ajuste o el saldo inicial de la cuenta (uno solo).</li>
            <li>La pestaña <strong>COMISIONISTAS</strong> lleva lo que <span class="nombre_empresa"></span> le debe a cada comisionista: al transmitir un invoice entra su comisión (el porcentaje de la marcación sobre el total de flores), con la base y el porcentaje a la vista. El porcentaje queda fijo en cada comisión; si después cambia en la marcación, vale para lo que se transmita desde entonces. <strong>PAGAR COMISIÓN</strong> (con su permiso) propone el saldo y deja pagar una parte. Una comisión no se anula aquí: se devuelve desde su consolidado.</li>
            <li>Un movimiento ingresado a mano no se edita ni se borra: se anula con la <i class="icon-cancel" style="color: #c62828;"></i> (pide el motivo) y se ingresa de nuevo. <strong>Ver anulados</strong> los muestra tachados.</li>
            <li>A la derecha del título del estado de cuenta: <i class="icon-file-excel" style="color: #2e7d32;"></i> lo descarga en Excel y <i class="icon-file-pdf" style="color: #88010e;"></i> lo muestra en PDF aquí mismo, en un diálogo con <strong>DESCARGAR</strong>; los dos con el rango que está en pantalla, la fecha de emisión y el saldo actual.</li>
        </ul>
    </div>
</body>
</html>
