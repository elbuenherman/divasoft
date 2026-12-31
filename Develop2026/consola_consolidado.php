<?php                
include("variables_globales.php");   
include("funciones.php");
include("valida_sesion.php");        
// #093: ENTRADA A LA HOJA. Sin el permiso de esta hoja (60) vuelve a
// home.php, como las hojas de siempre. Antes solo se ocultaba en el menu.
// Para volver atras: restaurar este archivo desde respaldos_093.
verifica_permisos_url("consola_consolidado.php", $_SESSION['s_codigo']);
// CHEQUEO PERMISOS         
$permiso[] = NULL;          
consulta_permisos($_SESSION['s_codigo'], $permiso);  
$usuario_web = $_SESSION['s_codigo'];
   
$fecha_hoy      = date("Y-m-d");
$fecha_hora_hoy = date("Y-m-d H:i:s");
// #109 (1): el rango de fechas de los inactivos arranca en la ultima semana.
$fecha_hace_semana = date("Y-m-d", strtotime("-7 days"));
// Titulo de la pestana: css_v4.php lo define recien despues del <title>.
$titulo_hoja    = "DIVASOFT";

// Conectar a la BD para cargar los catalogos inline en los Select2.
$link = mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
mysqli_query($link, "SET CHARACTER SET utf8");

// MARCACIONES: ya NO se precargan. El Select2 arranca vacio y se llena al
// seleccionar un CLIENTE (AJAX a opciones_marcaciones_por_cliente_dsft).

// CLIENTES.
$sql_clientes = "SELECT CODIGO, NOMBRECLIENTE FROM cliente WHERE ESTADO >= 0 ORDER BY NOMBRECLIENTE";
$resultado_clientes = mysqli_query($link, $sql_clientes);
$numero_clientes    = $resultado_clientes ? mysqli_num_rows($resultado_clientes) : 0;
$arreglo_clientes   = array();
for($i=0; $i<$numero_clientes; $i++)
    {
    $fila = mysqli_fetch_array($resultado_clientes);
    $arreglo_clientes[$i]['CODIGO']        = $fila['CODIGO'];
    $arreglo_clientes[$i]['NOMBRECLIENTE'] = $fila['NOMBRECLIENTE'];
    }

// TRUCKS.
$sql_trucks = "SELECT CODIGO, NOMBRETRUCK FROM truck WHERE ESTADO >= 0 ORDER BY NOMBRETRUCK";
$resultado_trucks = mysqli_query($link, $sql_trucks);
$numero_trucks    = $resultado_trucks ? mysqli_num_rows($resultado_trucks) : 0;
$arreglo_trucks   = array();
for($i=0; $i<$numero_trucks; $i++)
    {
    $fila = mysqli_fetch_array($resultado_trucks);
    $arreglo_trucks[$i]['CODIGO']      = $fila['CODIGO'];
    $arreglo_trucks[$i]['NOMBRETRUCK'] = $fila['NOMBRETRUCK'];
    }

// PAISES (legacy: minusculas con guion bajo).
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

// AGENCIAS = proveedor con codigo_tipo_proveedor = 3 (legacy).
$sql_agencias = "SELECT codigo_proveedor AS CODIGOAGENCIA, nombre_proveedor AS NOMBREAGENCIA
    FROM proveedor WHERE codigo_tipo_proveedor = 3 ORDER BY nombre_proveedor";
$resultado_agencias = mysqli_query($link, $sql_agencias);
$numero_agencias    = $resultado_agencias ? mysqli_num_rows($resultado_agencias) : 0;
$arreglo_agencias   = array();
for($i=0; $i<$numero_agencias; $i++)
    {
    $fila = mysqli_fetch_array($resultado_agencias);
    $arreglo_agencias[$i]['CODIGOAGENCIA'] = $fila['CODIGOAGENCIA'];
    $arreglo_agencias[$i]['NOMBREAGENCIA'] = $fila['NOMBREAGENCIA'];
    }

// GUIAS recientes (ultimos 15 dias) para el Select2 con tags.
// Las guias ya NO se cargan aca: cada consolidado tiene sus propias guias y la
// gestion vive en el dialogo GUIAS (render_guias_consolidado_dsft), que las pide
// por AJAX. Las sugerencias para escribir las da numeros_guia_recientes_dsft.
// FINCAS (proveedor con codigo_tipo_proveedor = 1) para el Select2 del
// dialog "Añadir factura". Se vuelca en una variable JS al inicio del
// script para no requerir AJAX al abrir el dialog.
$sql_fincas_js      = "SELECT codigo_proveedor AS CODIGO, nombre_proveedor AS NOMBRE
    FROM proveedor
    WHERE codigo_tipo_proveedor = 1
    ORDER BY nombre_proveedor";
$res_fincas_js      = mysqli_query($link, $sql_fincas_js);
$opciones_fincas_js = '<option value="0">-- SELECCIONE FINCA --</option>';
if($res_fincas_js)
    {
    $total_fincas_js = mysqli_num_rows($res_fincas_js);
    for($fi=1; $fi<=$total_fincas_js; $fi++)
        {
        $prov                = mysqli_fetch_assoc($res_fincas_js);
        $opciones_fincas_js .= '<option value="'.(int)$prov["CODIGO"].'">'
            .htmlspecialchars((string)$prov["NOMBRE"], ENT_QUOTES, "UTF-8")
            .'</option>';
        }
    }

// Opciones de tipo de producto (para el select inline del doble-click en PROD).
// Orden por CAMPOE1 (orden de seccion) y luego NOMBRE.
$sql_tipos_js      = "SELECT CODIGO, NOMBRE
    FROM tipo_producto
    WHERE ESTADO = 1
    ORDER BY CAMPOE1, NOMBRE";
$res_tipos_js      = mysqli_query($link, $sql_tipos_js);
$opciones_tipos_js = "";
if($res_tipos_js)
    {
    $total_tipos_js = mysqli_num_rows($res_tipos_js);
    for($ti=1; $ti<=$total_tipos_js; $ti++)
        {
        $tipo               = mysqli_fetch_assoc($res_tipos_js);
        $opciones_tipos_js .= '<option value="'.(int)$tipo["CODIGO"].'">'
            .htmlspecialchars((string)$tipo["NOMBRE"], ENT_QUOTES, "UTF-8")
            .'</option>';
        }
    }
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1.0">
<title><?php echo $titulo_hoja;?> - Consolidados</title>
<?php include("css_v4.php"); ?>
<script language="javascript" src="controles_especiales.js"></script>
<script type="text/javascript" src="js/jquery.mask.min.js"></script>
<!-- Select2 -->
<link href="css/select2.min.css" rel="stylesheet" />
<script src="js/select2.min.js"></script>
<!-- JS compartido con otras consolas: aviso breve y selector de guias. -->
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

/* ===== Grid de consolidados ===== */
.grid_consolidados { 
    width: 100%; 
    border-collapse: collapse; 
    font-size: 12px;
    table-layout: fixed;
    } 
.grid_consolidados thead {
    background-color: rgb(154, 22, 22);
    color: white;  
    position: sticky;  
    top: 0; 
    z-index: 5;      
    }                          
.grid_consolidados thead th {  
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
.grid_consolidados tbody td {
    font-size: 11px;
    padding: 5px 5px;
    border: none !important;
    border-bottom: 1px solid #e8e8e8 !important;
    background-color: #ffffff;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    }
.grid_consolidados tbody .grupo_consolidado:nth-child(even) td {
    background-color: #f9f9f9;
    }
.grid_consolidados tbody .td_centro {
    text-align: center;
    }
.grid_consolidados tbody .td_opc {
    text-align: center;
    white-space: nowrap;
    }
/* FECHA (completa, aaaa-mm-dd) y OPC (9 iconos desde el #083): poco relleno
   lateral, para que entren con margen aunque cambien la fuente (Segoe UI en
   Windows) o el zoom. Si no entraran, el navegador cortaria la fecha o
   cambiaria el ultimo icono por "...". */
.grid_consolidados tbody .td_fec,
.grid_consolidados tbody .td_opc {
    padding-left: 2px;
    padding-right: 2px;
    }
.grid_consolidados tbody .td_opc a {
    margin: 0 2px;
    text-decoration: none;
    font-size: 14px;
    }
/* Columnas de pendientes (P, F, E, G): angostas (unos 28 px cada una), con
   poco relleno lateral para que entren hasta tres cifras. */
.grid_consolidados thead th.th_pend,
.grid_consolidados tbody .td_pend {
    padding-left: 1px;
    padding-right: 1px;
    }
.grid_consolidados tbody .grupo_consolidado {
    cursor: pointer;
    transition: background-color 0.15s ease;
    }
.grid_consolidados tbody .grupo_consolidado:hover td {
    background-color: rgba(255, 240, 240, 0.95) !important;
    }
.grid_consolidados tbody .grupo_consolidado_seleccionado td {
    background-color: #ffe8e8 !important;
    color: #88010e !important;
    }
.grid_consolidados tbody .grupo_consolidado_seleccionado td:first-child {
    box-shadow: inset 4px 0 0 #88010e !important;
    }
/* #108 (2.2): el consolidado inactivo, con el texto atenuado (tambien cuando
   es el que esta abierto: conserva el fondo y la barra de la seleccion). Los
   iconos de OPC y los pendientes conservan su color. */
.grid_consolidados tbody .grupo_consolidado.consolidado_inactivo td,
.grid_consolidados tbody .grupo_consolidado.consolidado_inactivo td strong {
    color: #9e9e9e !important;
    }

/* Ayuda del listado (boton "?" junto al titulo). Secciones compactas; las
   muestras de pendientes con ancho fijo y los iconos de OPC alineados en una
   columna. */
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
.ayuda_consola ul.ayuda_iconos {
    list-style: none;
    margin-left: 2px;
    }
/* Sangria colgante: si la descripcion ocupa dos lineas, la segunda empieza
   debajo del texto y no debajo del icono. */
.ayuda_consola ul.ayuda_iconos li {
    padding-left: 22px;
    text-indent: -22px;
    }
.ayuda_consola ul.ayuda_iconos i {
    display: inline-block;
    width: 18px;
    text-align: center;
    text-indent: 0;
    font-size: 14px;
    }
/* #091: con "Mostrar PDF automaticamente" encendida, el panel del PDF reserva
   el alto del visor (500px), para que la pagina no salte al cargarlo o
   vaciarlo. Apagada, el panel queda como siempre. */
#id_detalle_consolidado.pdf_automatico .pdf_area_factura {
    min-height: 500px !important;
    }

.ayuda_consola .ayuda_muestra {
    display: inline-block;
    width: 16px;
    text-align: center;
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

/* Celdas editables del grid de detalle de factura. */
.celda_editable
    {
    cursor: pointer;
    }
.celda_editable:hover
    {
    background-color: rgba(136,1,14,0.08) !important;
    }
/* #095: la celda seleccionada de la grilla (se mueve con las flechas) y la
   columna FB, que se cambia con doble clic. */
.grid_factura_detalle td.celda_seleccionada
    {
    outline: 2px solid #1565c0;
    outline-offset: -2px;
    }
.celda_fb:hover
    {
    background-color: rgba(136,1,14,0.08) !important;
    }
/* Datos de la cabecera de la factura que se corrigen con un clic (#084
   complemento 1): No.FAC, SHIP, CAJAS y TOTAL CABECERA. */
.celda_cabecera_ff
    {
    padding: 0 2px;
    border-bottom: 1px dotted #c9a0a5;
    }
.celda_cabecera_ff:hover
    {
    background-color: rgba(136,1,14,0.08);
    }

/* #087: dialogo "Confirmar todo" de una factura. Lo que se va a hacer (o se
   hizo), en verde; lo que no, en gris; los errores y lo que fallo, en rojo. */
.lista_confirmar_todo {
    margin: 0 0 8px 0;
    padding: 0;
    list-style: none;
    font-size: 13px;
    line-height: 1.7;
    }
.lista_confirmar_todo li.parte_hace  { color: #2e7d32; }
.lista_confirmar_todo li.parte_no    { color: #8a8a8a; }
.lista_confirmar_todo li.parte_fallo { color: #c62828; }
/* Con .metro delante: la plantilla le pone su color a los li. */
.metro .errores_confirmar_todo,
.metro .errores_confirmar_todo li {
    color: #c62828;
    font-size: 13px;
    }
.errores_confirmar_todo {
    margin: 0 0 8px 0;
    }
.errores_confirmar_todo ul {
    margin: 4px 0 0 18px;
    padding: 0;
    }

/* #087 c1: dialogo de la alerta de una linea. El texto se ve tal cual, con
   sus saltos de linea; la nota de quien la reviso, en gris. */
.texto_alerta_linea {
    margin: 0;
    font-size: 13px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    max-height: 320px;
    overflow-y: auto;
    }
.metro .nota_alerta_revisada {
    margin: 10px 0 0 0;
    font-size: 12px;
    color: #8a8a8a;
    }

/* #086: la linea de la comision del comisionista en el dialogo del balance. */
.tabla_balance tr.fila_comision_balance td {
    color: #5d4037;
    font-style: italic;
    }

/* #085 complemento 1: la tarjeta a la que se llega con &factura= (cabecera y
   linea de totales) se resalta y se desvanece sola. */
@keyframes destello_factura_destacada {
    0%  { background-color: #ffe9a8; box-shadow: 0 0 0 3px rgba(136, 1, 14, 0.55); }
    65% { background-color: #ffe9a8; box-shadow: 0 0 0 3px rgba(136, 1, 14, 0.55); }
    }
.factura_destacada {
    animation: destello_factura_destacada 6s ease-out 1;
    position: relative;
    z-index: 1;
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
/* Select2 apagado (#083, #084: CLIENTE y MARCA con algo transmitido al
   balance, finca de una factura transmitida): el texto elegido no tapa el
   title del contenedor, que lleva el aviso. */
.select2-container--disabled .select2-selection__rendered {
    pointer-events: none;
    }
/* TRUCK auto-llenado segun MARCACION: visualmente readonly. */
.select2_truck_readonly + .select2-container .select2-selection--single {
    background-color: #f4f4f4 !important;
    color: #555 !important;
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
/* ===== MODO SELECCION (pasar lineas a otra medida) ===== */
/* Mientras el modo esta activo, el grid no deja seleccionar texto: si no, un
   Shift+clic para marcar un rango pintaria media tabla de azul. */
.grid_factura_detalle.modo_seleccion
    {
    user-select: none;
    -webkit-user-select: none;
    cursor: pointer;
    }
.grid_factura_detalle.modo_seleccion tr[data-codigo]:hover td
    {
    background-color: #fffaf0 !important;
    }
.grid_factura_detalle tr.fila_seleccionada td
    {
    background-color: #fff3cd !important;
    border-top: 1px solid #d4a017 !important;
    border-bottom: 1px solid #d4a017 !important;
    }
/* ===== BALANCE (#083, #084) ===== */
/* EN BALANCE: tarjeta de factura e invoice transmitidos. */
.etiqueta_balance
    {
    display: inline-block;
    margin-left: 8px;
    padding: 1px 6px;
    border-radius: 3px;
    background: #1565c0;
    color: #fff;
    font-size: 10px;
    font-weight: bold;
    line-height: 15px;
    vertical-align: middle;
    cursor: default;
    white-space: nowrap;
    }
/* EN BALANCE (con cambios): lo que iria hoy al balance ya no es lo
   transmitido; se actualiza con TRANSMITIR (el naranja del icono). */
.etiqueta_balance.etiqueta_balance_cambios
    {
    background: #d4890e;
    }
/* #104 (A7): la etiqueta EN BALANCE es un boton (un enlace) que abre Balances
   en la cuenta de la finca; conserva sus colores. */
a.etiqueta_balance,
a.etiqueta_balance:hover,
a.etiqueta_balance:visited,
a.etiqueta_balance:focus
    {
    color: #fff !important;
    cursor: pointer;
    text-decoration: none;
    flex-shrink: 0;
    }
/* #104 (A4): factura NO VOLO (carga no volada). La etiqueta de la cabecera y
   toda la tarjeta en gris: la factura se sigue viendo, pero se nota que no
   cuenta. */
.etiqueta_no_volo
    {
    display: inline-block;
    margin-left: 8px;
    padding: 1px 6px;
    border-radius: 3px;
    background: #616161;
    color: #fff;
    font-size: 10px;
    font-weight: bold;
    line-height: 15px;
    vertical-align: middle;
    cursor: default;
    white-space: nowrap;
    flex-shrink: 0;
    }
.factura_no_volo .grid_factura_detalle td
    {
    background: #dcdcdc !important;
    color: #555;
    }
div.factura_no_volo[id^="id_cabecera_factura_"]
    {
    background: #dcdcdc !important;
    }
/* #097: boton DEVOLVER TODO del dialogo del balance: a la izquierda de la
   botonera y en gris oscuro, lejos de TRANSMITIR. */
.dialogo_balance_consolidado .ui-dialog-buttonpane .ui-dialog-buttonset
    {
    float: none !important;
    display: flex;
    justify-content: flex-end;
    align-items: center;
    }
.dialogo_balance_consolidado .ui-dialog-buttonpane button.boton_devolver_todo
    {
    margin-right: auto !important;
    background: #555555 !important;
    color: #ffffff !important;
    border: 1px solid #444444 !important;
    }
.dialogo_balance_consolidado .ui-dialog-buttonpane button.boton_devolver_todo:hover
    {
    background: #3d3d3d !important;
    }
/* Tablas del dialogo de transmitir. */
.tabla_balance
    {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    margin-bottom: 10px;
    }
.tabla_balance th
    {
    background: #970202;
    color: #fff;
    padding: 3px 6px;
    font-weight: bold;
    }
.tabla_balance td
    {
    padding: 3px 6px;
    border-bottom: 1px solid #eee;
    vertical-align: top;
    }
/* #107 (1): la fila de titulos de la grilla de lineas de cada factura queda a
   la vista. Por que no funcionaba: esta grilla es otra tabla
   (grid_factura_detalle; el sticky de .grid_consolidados thead es de la lista
   de consolidados), no tiene <thead> (los titulos son un <tr> con <th>) y vive
   dentro de un recuadro con desplazamiento propio (max-height 500 px). Ahora
   los <th> se pegan arriba de ese recuadro; y cuando lo que baja es la pagina,
   acomodar_titulos_grillas() deja en --titulos_arriba cuanto quedo el recuadro
   por debajo de la barra de navegacion: asi los titulos quedan justo debajo de
   la barra, sin que ella los tape y sin tapar la cabecera de la tarjeta.
   Los 4 px que se restan son el relleno del recuadro: sin eso, las lineas que
   suben se verian en esa franja, por encima de los titulos.
   Para volver atras: quitar esta regla y la funcion acomodar_titulos_grillas. */
.grid_factura_detalle th
    {
    position: sticky;
    top: calc(var(--titulos_arriba, 0px) - 4px);
    z-index: 4;
    background: #88010e;
    }
/* Cabeceras de cm clicables solo cuando hay lineas marcadas. */
.grid_factura_detalle th.th_cm_sel.th_cm_activa
    {
    cursor: pointer;
    text-decoration: underline;
    }
.grid_factura_detalle th.th_cm_sel.th_cm_activa:hover
    {
    background-color: #d4a017 !important;
    color: #fff !important;
    }
</style>
<script language="javascript">
var global_codigo_seleccionado = 0;
var global_ordenamiento = "FECHACONSOLIDADO";
var global_direccion = "DESC";
var global_codigo_usuario = <?php echo (int)$_SESSION['s_codigo']; ?>;
var global_opciones_fincas = '<?php echo $opciones_fincas_js; ?>';
var global_opciones_tipos_producto = '<?php echo $opciones_tipos_js; ?>';
var flatpickr_fechaconsolidado = null;
var flatpickr_rango_filtro = null;
// Consolidado cuyas facturas estan cargadas en el detalle de abajo (0 = ninguno).
// Sirve para saber si una recarga es del MISMO consolidado (y conservar sus
// tarjetas contraidas) y si un clic en la fila es sobre la que ya esta abierta.
var global_codigo_detalle = 0;

function messageBox(texto)
    {
    $("#id_espera").hide();
    $("#dialog").html(texto);
    $("#dialog").dialog("open");
    // Si ya habia otro dialogo abierto (GUIAS, MEDIDAS, entrega...), el aviso
    // quedaba DETRAS: dienersoft_comun.css fija el mismo z-index a todos y
    // moveToTop no le gana. poner_dialogo_encima_dsft (js_comun_dsft.js) lo
    // sube por encima del que este a la vista (#073).
    poner_dialogo_encima_dsft("#dialog");
    }

// jQuery UI calcula la posicion de un dialogo UNA sola vez, al abrirlo. Si justo
// despues cambia el alto de la pagina (se vacia el detalle, se reemplaza el
// listado), esa posicion queda vieja y el dialogo puede terminar fuera de la
// pantalla: se ve la capa modal gris, no responde nada y el usuario no llega al
// boton Aceptar. Por eso, cada vez que termina una recarga de contenido se
// recentra lo que este abierto.
// La clase ui-dialog-content la pone jQuery UI solo en dialogos ya inicializados,
// asi que el selector no puede alcanzar un elemento sin dialog().
function recentrar_dialogos_abiertos()
    {
    $(".ui-dialog-content:visible").each(function()
        {
        $(this).dialog("option", "position", { my: "center", at: "center", of: window });
        });
    }

// ===== Filtro local por texto =====
// Las 4 celdas de pendientes (P, F, E, G; clase td_pend) quedan fuera de la
// comparacion: sus numeros harian coincidir cualquier busqueda de un digito.
function filtrar_listado_local_consolidado()
    {
    var texto = $("#id_busqueda_consolidado").val().toUpperCase();
    $("#id_listado_consolidados .grupo_consolidado").each(function()
        {
        var fila = $(this).children("td").not(".td_pend").text().toUpperCase();
        if(fila.indexOf(texto) > -1)
            $(this).show();
        else
            $(this).hide();
        });
    }

// ===== Marca visualmente el consolidado seleccionado =====
function marca_consolidado_seleccionado()
    {
    $("#id_listado_consolidados .grupo_consolidado").removeClass("grupo_consolidado_seleccionado");
    if(global_codigo_seleccionado > 0)
        $("#id_grupo_consolidado_"+global_codigo_seleccionado).addClass("grupo_consolidado_seleccionado");
    }

// ===== Clic en una fila del listado =====
// Cualquier parte de la fila abre el consolidado. Los iconos de OPC son <a> y
// hacen cada uno lo suyo: si el clic cae en uno de ellos, la fila no se abre.
// Clic otra vez en la fila que YA esta abierta: no se recarga; alterna sus
// facturas (si alguna esta expandida, contrae todas; si todas estan
// contraidas, expande todas). Si no tiene facturas, se abre como siempre.
// #108 (2.2): clic en ACT / INA del listado. Pide confirmacion SI / NO y
// cambia el estado en el servidor (cambiar_estado_consolidado_dsft, que deja
// la trazabilidad). Se repinta solo la celda, la fila queda atenuada si paso
// a inactivo y, si ese consolidado esta abierto en DATOS DEL CONSOLIDADO, su
// casilla ACTIVO acompana.
function pide_cambiar_estado_consolidado(enlace)
    {
    enlace = $(enlace);
    var codigo = parseInt(enlace.attr("data-codigo"), 10) || 0;
    var activo = (enlace.attr("data-activo") == "1");
    var fecha  = enlace.attr("data-fecha") || "";
    if(codigo <= 0)
        return;
    $("#id_dialog_confirma_factura").html("<p>" + (activo ? "¿Inactivar" : "¿Activar") + " el consolidado <strong>" + codigo + "</strong>"
        + (fecha != "" ? " del " + escapar_html_dsft(fecha) : "") + "?</p>"
        + (activo ? '<p style="font-size: 11px; color: #666;">Inactivo deja de salir en los selectores para asignar o transferir facturas. Sigue en este listado y se puede volver a activar.</p>' : ""));
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 420,
        // #109: sin titulo propio. Este dialogo es el de todas las
        // confirmaciones de la consola y el titulo que se le ponia en el #108
        // ("Inactivar consolidado") quedaba puesto en las siguientes.
        title: "Confirmar",
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); },
        buttons:
            [
                {
                text: "SI",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    cambiar_estado_consolidado(codigo, activo ? 0 : 1, enlace);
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

function cambiar_estado_consolidado(codigo, activo, enlace)
    {
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=cambiar_estado_consolidado_dsft", {codigo: codigo, activo: activo});
    obj_ajax.done(function(data)
        {
        $("#id_espera").hide();
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(error)
            {
            datos = null;
            }
        if(!datos || parseInt(datos.OK) != 1)
            {
            messageBox((datos && datos.MENSAJE) ? escapar_html_dsft(datos.MENSAJE) : "No se pudo cambiar el estado del consolidado");
            return;
            }
        $("#id_estado_listado_" + codigo).html(datos.HTML);
        $("#id_grupo_consolidado_" + codigo).toggleClass("consolidado_inactivo", parseInt(datos.ESTADO) != 1);
        if(parseInt($("#id_codigo_consolidado").val(), 10) == codigo)
            $("#id_estado_consolidado").prop("checked", parseInt(datos.ESTADO) == 1);
        // #109 (1): aviso breve y listado al dia: con la casilla "Mostrar
        // inactivos" apagada (o fuera del rango) la fila del que se inactivo
        // sale del listado, y el pie y los iconos de agregar facturas quedan
        // como corresponde. Si es el consolidado abierto, sigue abierto abajo.
        if(parseInt(datos.ESTADO) != 1 && global_consolidado_enlace == codigo)
            global_consolidado_enlace = 0;
        aviso_breve("Consolidado " + codigo + ((parseInt(datos.ESTADO) == 1) ? " activado" : " inactivado"), (enlace && $(enlace).closest("body").length > 0) ? enlace : null);
        actualiza_listado();
        });
    obj_ajax.fail(function()
        {
        $("#id_espera").hide();
        messageBox("No se pudo cambiar el estado del consolidado");
        });
    }

$(document).on("click", ".estado_consolidado_listado", function(evento)
    {
    evento.preventDefault();
    evento.stopPropagation();
    pide_cambiar_estado_consolidado(this);
    });

function clic_fila_consolidado(evento, codigo)
    {
    if($(evento.target).closest("a").length > 0)
        return;
    if(codigo == global_codigo_seleccionado && codigo == global_codigo_detalle && codigos_tarjetas_factura().length > 0)
        {
        if(hay_facturas_expandidas())
            contraer_todas_facturas();
        else
            expandir_todas_facturas();
        return;
        }
    devuelve_consolidado(codigo);
    }

// ===== Refresca solo las 4 celdas de pendientes (P, F, E, G) de un consolidado =====
// Se llama despues de cada cambio que afecta producto, finca, entrega, guia,
// cajas, lineas o facturas del consolidado, sin recargar todo el listado. Si
// esa fila no esta en pantalla (filtro de fechas), no hace nada. Las celdas se
// buscan de nuevo al llegar la respuesta, por si el listado se redibujo antes.
// El servidor devuelve, por letra, el contenido y el title de cada celda, y en
// GUIA el color y el title del icono # de OPC de la misma fila, que se repinta
// junto con la G, y en BALANCE los del icono de balance (#083). Tambien repinta el nombre de las tarjetas de factura del
// detalle (rojo o verde), aunque la fila no este en pantalla.
function actualizar_pendientes_consolidado(codigo_consolidado)
    {
    codigo_consolidado = parseInt(codigo_consolidado);
    if(!(codigo_consolidado > 0))
        return;
    actualizar_estado_tarjetas(codigo_consolidado);
    if($("#id_pend_p_" + codigo_consolidado).length == 0)
        return;
    var url = "funciones_ajax.php?funcion=render_pendientes_consolidado_dsft"
        + "&parametro1=" + codigo_consolidado;
    $.get(url, function(data)
        {
        if(!data || data.charAt(0) != "{")
            return;
        var celdas = JSON.parse(data);
        var letras = ["P", "F", "E", "G"];
        for(var i=1; i<=letras.length; i++)
            {
            var letra = letras[i-1];
            if(!celdas[letra])
                continue;
            $("#id_pend_" + letra.toLowerCase() + "_" + codigo_consolidado)
                .html(celdas[letra].HTML)
                .attr("title", celdas[letra].TITULO);
            }
        if(celdas.GUIA)
            {
            $("#id_guia_consolidado_" + codigo_consolidado)
                .css("color", celdas.GUIA.COLOR)
                .attr("title", celdas.GUIA.TITULO);
            }
        // #083: el icono de balance de la misma fila.
        if(celdas.BALANCE)
            pintar_icono_balance(codigo_consolidado, celdas.BALANCE);
        });
    }

// ===== Nombre de cada tarjeta de factura en rojo o verde =====
// En la cabecera de cada tarjeta, "FACTURA <numero> - <finca>" va en rojo si
// la factura tiene algo pendiente (P, F, E o G, por factura: las mismas
// definiciones del boton PENDIENTES) y en verde si esta todo listo; el title
// lleva el nombre completo y, debajo, que falta. El servidor lo dibuja al
// armar el detalle (detalle_consolidado_dsft) y aca se repinta sin recargar.

// Pinta el color y el title de las tarjetas con la respuesta de
// facturas_pendientes_consolidado_dsft: FACTURAS (con algo pendiente) y LISTAS
// (todo listo). Las facturas que no estan en pantalla se ignoran.
function pintar_estado_tarjetas(datos)
    {
    if(!datos || !datos.FACTURAS)
        return;
    for(var i=1; i<=datos.FACTURAS.length; i++)
        pintar_nombre_tarjeta(datos.FACTURAS[i-1].CODIGO, "#88010e", datos.FACTURAS[i-1].TITULO);
    var listas = datos.LISTAS || [];
    for(var j=1; j<=listas.length; j++)
        pintar_nombre_tarjeta(listas[j-1].CODIGO, "#2e7d32", listas[j-1].TITULO);
    // #084: la etiqueta EN BALANCE de las facturas transmitidas.
    var etiquetas = datos.BALANCE || [];
    for(var k=1; k<=etiquetas.length; k++)
        pintar_etiqueta_balance_factura(etiquetas[k-1]);
    }

// #104 (A4): marcar o desmarcar una factura como NO VOLO (carga no volada).
// Siempre la factura entera, con confirmacion SI / NO. Despues se repintan la
// tarjeta (etiqueta, icono y gris), su grilla y sus totales, los pendientes del
// listado, la etiqueta de balance y PACKING POR GUIA, sin recargar la pagina.
$(document).on("click", ".icono_no_volo_factura", function()
    {
    var icono     = $(this);
    var codigo_ff = parseInt(icono.attr("data-factura"), 10) || 0;
    var marcada   = (parseInt(icono.attr("data-novolo"), 10) == 1);
    var nombre    = $("#id_nombre_factura_" + codigo_ff).attr("data-nombre") || "";
    if(codigo_ff <= 0)
        return;
    var pregunta = marcada
        ? "<p>&iquest;Quitar la marca <strong>NO VOL&Oacute;</strong> de esta factura?</p><p>Vuelve a contar en los totales, el packing y el invoice.</p>"
        : "<p>&iquest;Marcar la factura como <strong>NO VOL&Oacute;</strong> (carga no volada)?</p><p>Es la factura entera: no entra en el packing ni en el invoice y al balance de la finca va con valor 0.</p>";
    $("#id_dialog_confirma_factura").html("<p><strong>" + escapar_html_dsft(nombre) + "</strong></p>" + pregunta);
    $("#id_dialog_confirma_factura").dialog(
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
                    marcar_no_volo_factura(codigo_ff, marcada ? 0 : 1, icono[0]);
                    }
                },
                {
                text: "NO",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    }
                }
            ]
        });
    });

function marcar_no_volo_factura(codigo_ff, marcar, elemento)
    {
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=marcar_no_volo_factura_dsft", {codigo: codigo_ff, marcar: marcar}, function(data, status){;});
    obj_ajax.done(function(data)
        {
        $("#id_espera").hide();
        var respuesta = null;
        try
            {
            respuesta = JSON.parse(data);
            }
        catch(error)
            {
            respuesta = null;
            }
        if(!respuesta || respuesta.OK != 1)
            {
            messageBox(escapar_html_dsft((respuesta && respuesta.ERROR) ? respuesta.ERROR : "No se pudo grabar la marca NO VOLÓ"));
            return;
            }
        pintar_no_volo_factura(codigo_ff, parseInt(respuesta.NOVOLO, 10) == 1);
        aviso_breve((parseInt(respuesta.NOVOLO, 10) == 1) ? "Factura marcada NO VOLÓ" : "Marca NO VOLÓ quitada", elemento);
        // La grilla recargada trae los totales, el contador, los pendientes del
        // listado, las etiquetas de balance y PACKING POR GUIA.
        recargar_grid_factura_por_codigo(codigo_ff);
        });
    obj_ajax.fail(function()
        {
        $("#id_espera").hide();
        messageBox("No se pudo grabar la marca NO VOLÓ");
        });
    }

// La tarjeta de una factura segun su marca NO VOLO: etiqueta, icono y gris.
function pintar_no_volo_factura(codigo_ff, marcada)
    {
    $("#id_no_volo_" + codigo_ff).toggle(marcada);
    $("#id_cabecera_factura_" + codigo_ff + ", #id_contenido_factura_" + codigo_ff).toggleClass("factura_no_volo", marcada);
    $(".icono_no_volo_factura[data-factura='" + codigo_ff + "']")
        .attr("data-novolo", marcada ? 1 : 0)
        .css("color", marcada ? "#424242" : "#9e9e9e")
        .attr("title", marcada ? "Quitar la marca NO VOLÓ de esta factura" : "Marcar la factura como NO VOLÓ (carga no volada)");
    }

// La etiqueta EN BALANCE de una tarjeta (la dibuja html_etiqueta_balance_dsft
// en el servidor): azul, o naranja "EN BALANCE (con cambios)" si lo que iria
// hoy al balance ya no es lo transmitido.
function pintar_etiqueta_balance_factura(etiqueta)
    {
    var span = $("#id_balance_factura_" + parseInt(etiqueta.CODIGO));
    if(span.length == 0)
        return;
    span.text(etiqueta.TEXTO)
        .toggleClass("etiqueta_balance_cambios", parseInt(etiqueta.CAMBIOS) == 1)
        .attr("title", etiqueta.TITULO);
    }

// El nombre de una tarjeta: color y title con el nombre completo (data-nombre,
// lo deja el servidor) y, debajo, que falta. Igual que detalle_consolidado_dsft.
function pintar_nombre_tarjeta(codigo_ff, color, pendientes)
    {
    var nombre = $("#id_nombre_factura_" + codigo_ff);
    if(nombre.length == 0)
        return;
    nombre.css("color", color);
    nombre.attr("title", nombre.attr("data-nombre") + "\n" + pendientes);
    }

// Repinta las tarjetas del consolidado que esta en el detalle, con una sola
// llamada para todas. Si es otro consolidado o el detalle no tiene tarjetas, no
// hace nada; si mientras tanto se abrio otro consolidado, la respuesta se
// descarta.
function actualizar_estado_tarjetas(codigo_consolidado)
    {
    codigo_consolidado = parseInt(codigo_consolidado);
    if(!(codigo_consolidado > 0) || codigo_consolidado != global_codigo_detalle || codigos_tarjetas_factura().length == 0)
        return;
    var url = "funciones_ajax.php?funcion=facturas_pendientes_consolidado_dsft"
        + "&parametro1=" + codigo_consolidado;
    $.get(url, function(data)
        {
        if(codigo_consolidado != global_codigo_detalle || !data || data.charAt(0) != "{")
            return;
        pintar_estado_tarjetas(JSON.parse(data));
        });
    }

// ===== Trae el consolidado y llena el formulario =====
function devuelve_consolidado(codigo)
    {
    global_codigo_seleccionado = codigo;
    marca_consolidado_seleccionado();
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=devuelve_consolidado_dsft&parametro1=" + codigo;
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
        $("#id_codigo_consolidado").val(datos.CODIGO || "");
        if(flatpickr_fechaconsolidado)
            {
            if(datos.FECHACONSOLIDADO)
                flatpickr_fechaconsolidado.setDate(datos.FECHACONSOLIDADO);
            else
                flatpickr_fechaconsolidado.clear();
            }
        var pais_val = (datos.CODIGOPAIS && parseInt(datos.CODIGOPAIS) > 0) ? datos.CODIGOPAIS.toString() : "0";
        $("#id_codigopais").val(pais_val).trigger('change');
        var ag_val = (datos.CODIGOAGENCIA && parseInt(datos.CODIGOAGENCIA) > 0) ? datos.CODIGOAGENCIA.toString() : "0";
        $("#id_codigoagencia").val(ag_val).trigger('change');
        $("#id_observaciones").val(datos.OBSERVACIONES || "");
        // ESTADO: checkbox checked = activo (1), unchecked = inactivo (0).
        $("#id_estado_consolidado").prop("checked", parseInt(datos.ESTADO) == 1);

        // CLIENTE primero: setear el select sin disparar el handler (para evitar
        // limpiar MARCACION/TRUCK). Luego pedir las marcaciones de ese cliente,
        // y en su callback setear MARCACION + TRUCK del consolidado.
        // #083: con algo transmitido al balance, CLIENTE y MARCA no se cambian.
        var transmitido = parseInt(datos.TRANSMITIDO) == 1;
        var cli_val = (datos.CODIGOCLIENTE && parseInt(datos.CODIGOCLIENTE) > 0) ? datos.CODIGOCLIENTE.toString() : "0";
        $("#id_codigocliente").val(cli_val).trigger('change.select2');
        poner_bloqueo_balance_formulario(transmitido, datos.AVISOBALANCE || "");
        if(parseInt(cli_val) > 0)
            {
            $.get("funciones_ajax.php?funcion=opciones_marcaciones_por_cliente_dsft&parametro1=" + cli_val, function(opts)
                {
                $("#id_codigomarcacion").html(opts);
                var marc_val = (datos.CODIGOMARCACION && parseInt(datos.CODIGOMARCACION) > 0) ? datos.CODIGOMARCACION.toString() : "0";
                $("#id_codigomarcacion").val(marc_val).trigger('change.select2');
                var truck_val = (datos.CODIGOTRUCK && parseInt(datos.CODIGOTRUCK) > 0) ? datos.CODIGOTRUCK.toString() : "0";
                $("#id_codigotruck").val(truck_val).trigger('change.select2');
                });
            }
        else
            {
            // Sin cliente -> MARCACION queda vacia y TRUCK en 0.
            $("#id_codigomarcacion").html('<option value="0">-- SELECCIONE --</option>').trigger('change.select2');
            $("#id_codigotruck").val("0").trigger('change.select2');
            poner_bloqueo_balance_formulario(transmitido, datos.AVISOBALANCE || "");
            }

        // Resumen corto de guias; la gestion esta en el boton GUIAS.
        cargar_resumen_guias(parseInt(datos.CODIGO));
        cargar_detalle_consolidado(parseInt(datos.CODIGO));

        // No hacer focus al campo de fecha (abre el Flatpickr).
        });
    }

// ===== Trazabilidad =====
// #099: la tablita comun (abrir_trazabilidad_dsft, js_comun_dsft.js).
function muestra_trazabilidad_consolidado(codigo)
    {
    abrir_trazabilidad_dsft("CONSOLIDADO", codigo, "");
    }

// ===== Eliminacion logica (ESTADO = -1) =====
function elimina_consolidado_dsft(codigo)
    {
    var r = confirm("Esta seguro de eliminar este consolidado?");
    if(r == true)
        {
        $("#id_espera").show();
        var url = "funciones_ajax.php?funcion=elimina_consolidado_dsft&parametro1=" + codigo + "&parametro2=" + global_codigo_usuario;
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
// FECHA y MARCACION son obligatorios. GUIA ya NO es campo del formulario
// (se maneja por la seccion GUIAS separada).
function valida_formulario()
    {
    if($("#id_fechaconsolidado").val().trim() == "")
        return "Por favor ingrese la FECHA del consolidado";
    var marc_sel = parseInt($("#id_codigomarcacion").val());
    if(isNaN(marc_sel) || marc_sel <= 0)
        return "Por favor seleccione la MARCACION";
    return "OK";
    }

// ===== Grabar (INSERT si codigo == 0, UPDATE si > 0) =====
function grabar_consolidado()
    {
    var mensaje = valida_formulario();
    if(mensaje != "OK")
        {
        messageBox(mensaje);
        return;
        }
    var estado_val = $("#id_estado_consolidado").is(":checked") ? "1" : "0";
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=graba_consolidado_dsft"
        + "&parametro1="  + global_codigo_seleccionado
        + "&parametro2="  + encodeURIComponent($("#id_fechaconsolidado").val())
        + "&parametro3="  + $("#id_codigomarcacion").val()
        + "&parametro4="  + $("#id_codigocliente").val()
        + "&parametro5="  + $("#id_codigotruck").val()
        + "&parametro6="  + $("#id_codigopais").val()
        + "&parametro7="  + $("#id_codigoagencia").val()
        + "&parametro8="  + encodeURIComponent($("#id_observaciones").val())
        + "&parametro9="  + estado_val
        + "&parametro10=" + global_codigo_usuario;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        if(data.substring(0, 2) == "OK")
            {
            // El aviso va DESPUES de limpiar y recargar: si se abriera antes,
            // boton_nuevo() vacia el detalle y la recarga reemplaza el listado,
            // la pagina cambia de alto y el dialogo queda fuera de la pantalla.
            boton_nuevo();
            actualiza_listado(function()
                {
                messageBox("Consolidado grabado correctamente");
                });
            }
        else
            {
            messageBox("Error al grabar: " + data);
            }
        });
    }

// ===== GUIAS DEL CONSOLIDADO (gestion: alta, edicion y baja) =====
// Cada guia pertenece a UN solo consolidado. Toda la gestion vive en el dialogo
// que abre el boton GUIAS; en el formulario queda solo un resumen.
// OJO con los nombres: dialog_gestion_guias() es ESTE dialogo, y
// dialog_guias_consolidado(codigo, elemento) es el del icono # del listado, que
// ASIGNA una guia a todas las cajas. Son dos cosas distintas y antes se
// llamaban igual: ganaba la declaracion mas tardia, asi que el boton terminaba
// llamando a la del icono sin argumentos y el codigo llegaba undefined.
var flatpickr_guia_nueva   = null;
var flatpickr_guia_filtro  = null;

function dialog_gestion_guias()
    {
    if(global_codigo_seleccionado <= 0)
        {
        messageBox("Primero grabe el consolidado antes de agregar guías.");
        return;
        }
    cargar_guias_dialogo();
    $("#id_dialog_guias_consolidado").dialog(
        {
        modal: true,
        width: 520,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "CERRAR",
                class: 'cancelButton',
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }

// Trae el contenido del dialogo y engancha los dos Flatpickr, que viven en el
// HTML que acaba de llegar por AJAX.
function cargar_guias_dialogo()
    {
    var url = "funciones_ajax.php?funcion=render_guias_consolidado_dsft"
        + "&parametro1=" + global_codigo_seleccionado;
    $.get(url, function(data)
        {
        $("#id_dialog_guias_consolidado").html(data);

        flatpickr_guia_nueva = flatpickr("#id_guia_fecha_nueva",
            {
            dateFormat: "Y-m-d",
            locale: "es",
            allowInput: false
            });
        // Rango desde/hasta, igual que el filtro del listado.
        flatpickr_guia_filtro = flatpickr("#id_guia_fecha_filtro",
            {
            mode: "range",
            dateFormat: "Y-m-d",
            locale: "es",
            allowInput: false,
            onChange: function(selectedDates)
                {
                if(selectedDates.length == 0 || selectedDates.length == 2)
                    filtrar_guias_por_fecha();
                },
            onClose: function(selectedDates)
                {
                filtrar_guias_por_fecha();
                }
            });
        });
    }

// Filtro por RANGO de fechas, en el cliente: compara contra el data-fecha de
// cada fila. Sin rango se ve todo, incluidas las guias sin fecha; con un rango
// activo las sin fecha se ocultan, porque no se puede saber si entran.
// El campo trae "2026-09-01 a 2026-09-30" (o un solo dia mientras se elige).
function filtrar_guias_por_fecha()
    {
    var texto  = $("#id_guia_fecha_filtro").val();
    var fechas = (texto || "").match(/\d{4}-\d{2}-\d{2}/g);
    var desde  = "";
    var hasta  = "";
    if(fechas && fechas.length >= 2)
        {
        desde = fechas[0];
        hasta = fechas[1];
        }
    else if(fechas && fechas.length == 1)
        {
        // Un solo dia elegido: se filtra por ese dia.
        desde = fechas[0];
        hasta = fechas[0];
        }

    $("#id_tabla_guias .fila_guia").each(function()
        {
        var fila  = $(this);
        var fecha = fila.attr("data-fecha");
        if(desde == "")
            {
            fila.show();
            return;
            }
        // Las fechas en Y-m-d se comparan bien como texto.
        if(fecha != "" && fecha >= desde && fecha <= hasta)
            fila.show();
        else
            fila.hide();
        });
    }

function limpiar_filtro_guias()
    {
    if(flatpickr_guia_filtro)
        flatpickr_guia_filtro.clear();
    $("#id_guia_fecha_filtro").val("");
    filtrar_guias_por_fecha();
    }

// Validacion identica a la del servidor.
function valida_numero_guia(numero)
    {
    numero = (numero || "").toString().trim();
    if(numero == "")
        return "Valor de guía vacío";
    if(!/^[0-9\-]{1,15}$/.test(numero))
        return "La guía solo admite números y guiones (máximo 15 caracteres)";
    return "OK";
    }

function agregar_guia_dialogo()
    {
    var numero  = $("#id_guia_numero_nueva").val();
    var fecha   = $("#id_guia_fecha_nueva").val();
    var mensaje = valida_numero_guia(numero);
    if(mensaje != "OK")
        {
        messageBox(mensaje);
        return;
        }
    var url = "funciones_ajax.php?funcion=agregar_guia_consolidado_dsft"
        + "&parametro1=" + global_codigo_seleccionado
        + "&parametro2=" + encodeURIComponent(numero)
        + "&parametro3=" + global_codigo_usuario
        + "&parametro4=" + encodeURIComponent(fecha);
    $.get(url, function(data)
        {
        if(data == "OK")
            refrescar_por_cambio_de_guias();
        else
            messageBox(data);
        });
    }

// Edicion en un mini dialogo con numero + fecha.
// Se abre encima del dialogo GUIAS (poner_dialogo_encima_dsft): antes quedaba
// detras y la pantalla parecia trabada. Los valores van escapados (#073).
function editar_guia_dialogo(codigo_guia, numero, fecha)
    {
    $("#id_dialog_confirma_factura").html(
        '<div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">'
        + '<input type="text" id="id_guia_numero_edit" maxlength="15" value="' + escapar_html_dsft(numero) + '"'
        + ' style="width:150px; font-size:12px;" />'
        + '<input type="text" id="id_guia_fecha_edit" placeholder="Sin fecha" readonly value="' + escapar_html_dsft(fecha) + '"'
        + ' style="width:120px; font-size:12px; background:#fff; cursor:pointer;" />'
        + '<a onclick="$(\'#id_guia_fecha_edit\').val(\'\');" style="cursor:pointer; color:#88010e;"'
        + ' title="Dejar sin fecha"><i class="icon-remove"></i></a>'
        + '</div>');
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 400,
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); },
        buttons:
            [
                {
                text: "GUARDAR",
                class: 'cancelButton',
                click: function()
                    {
                    var numero_nuevo = $("#id_guia_numero_edit").val();
                    var fecha_nueva  = $("#id_guia_fecha_edit").val();
                    var mensaje      = valida_numero_guia(numero_nuevo);
                    if(mensaje != "OK")
                        {
                        messageBox(mensaje);
                        return;
                        }
                    $(this).dialog("close");
                    var url = "funciones_ajax.php?funcion=editar_guia_dsft"
                        + "&parametro1=" + codigo_guia
                        + "&parametro2=" + global_codigo_seleccionado
                        + "&parametro3=" + encodeURIComponent(numero_nuevo)
                        + "&parametro4=" + encodeURIComponent(fecha_nueva)
                        + "&parametro5=" + global_codigo_usuario;
                    $.get(url, function(data)
                        {
                        if(data == "OK")
                            refrescar_por_cambio_de_guias();
                        else
                            messageBox(data);
                        });
                    }
                },
                {
                text: "CANCELAR",
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    flatpickr("#id_guia_fecha_edit",
        {
        dateFormat: "Y-m-d",
        locale: "es",
        allowInput: false
        });
    }

// Pregunta SI / NO antes de quitar la guia del consolidado (#073; antes no
// preguntaba). El dialogo se abre encima del de GUIAS.
function quitar_guia_dialogo(codigo_guia, numero)
    {
    $("#id_dialog_confirma_factura").html("<p>&iquest;Quitar la gu&iacute;a <strong>"
        + escapar_html_dsft(numero) + "</strong> de este consolidado?</p>");
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 400,
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); },
        buttons:
            [
                {
                text: "SI",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    var url = "funciones_ajax.php?funcion=quitar_guia_consolidado_dsft"
                        + "&parametro1=" + global_codigo_seleccionado
                        + "&parametro2=" + codigo_guia;
                    $.get(url, function(data)
                        {
                        if(data == "OK")
                            refrescar_por_cambio_de_guias();
                        else
                            messageBox(escapar_html_dsft(data));
                        });
                    }
                },
                {
                text: "NO",
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }

// Tras agregar, editar o quitar: el dialogo, el resumen del formulario, el
// detalle (titles e iconos de guia) y el listado (su columna de guias).
function refrescar_por_cambio_de_guias()
    {
    cargar_guias_dialogo();
    cargar_resumen_guias(global_codigo_seleccionado);
    cargar_detalle_consolidado(global_codigo_seleccionado);
    actualiza_listado();
    }

// Resumen corto de guias para el formulario.
function cargar_resumen_guias(codigo_consolidado)
    {
    if(codigo_consolidado <= 0)
        {
        $("#id_resumen_guias_consolidado").html("&mdash;");
        return;
        }
    var url = "funciones_ajax.php?funcion=render_resumen_guias_dsft"
        + "&parametro1=" + codigo_consolidado;
    $.get(url, function(data)
        {
        $("#id_resumen_guias_consolidado").html(data);
        });
    }

// Que redibujar en ESTA consola despues de asignar o transferir. Lo llama
// sel_guia_refrescar() del archivo comun, que no sabe que hay en pantalla.
function sel_guia_refrescar_consola(info)
    {
    if(info.accion == "transferir")
        {
        // Las facturas salen del ORIGEN y llegan al DESTINO. Se recarga siempre
        // el consolidado ABIERTO, nunca el de la fila donde se hizo clic: si se
        // transfirio desde el # de otra fila, recargar el origen dejaba abajo
        // las facturas de otro consolidado. Solo hace falta si el abierto es el
        // origen o el destino: su resumen AWB (en "con las mismas guias" se
        // crean guias en el destino), su detalle y su packing por guia. El
        // listado siempre, porque cambian conteos y colores.
        if(global_codigo_seleccionado > 0
            && (global_codigo_seleccionado == info.consolidado || global_codigo_seleccionado == info.destino))
            {
            cargar_resumen_guias(global_codigo_seleccionado);
            cargar_detalle_consolidado(global_codigo_seleccionado);
            }
        actualiza_listado();
        return;
        }
    // Asignar: alcanza con el grid de la factura, salvo en el nivel
    // consolidado, donde cambian todas sus tarjetas.
    if(info.nivel == "consolidado")
        {
        if(global_codigo_seleccionado == info.consolidado)
            cargar_detalle_consolidado(info.consolidado);
        }
    else
        {
        recargar_grid_factura_por_codigo(info.codigo_ff);
        }
    actualiza_listado();
    }

// ===== ENTREGA A LA CARGUERA (por caja) =====
// La marca es por CAJA y es solo informativa: no bloquea la edicion de las
// lineas. El contador "Entregadas X/Y" vive en la cabecera de la tarjeta, o
// sea FUERA del grid, asi que se refresca aparte.

// Lee "Entregadas X/Y" del contador de la tarjeta. El servidor es el que
// manda: si este numero quedara viejo, solo afecta el texto del dialogo. Y
// incluye la caja sin numero (#073); numeradas (las cajas que se pueden
// entregar) y lineas_sin_caja salen de los data-* del contador.
function numeros_entregas(codigo_ff)
    {
    var contador = $("#id_entregadas_" + codigo_ff);
    var texto    = contador.text();
    var partes   = texto.replace(/[^0-9\/]/g, "").split("/");
    var x = parseInt(partes[0]);
    var y = parseInt(partes[1]);
    var etiqueta  = contador.children("span").first();
    var numeradas = parseInt(etiqueta.attr("data-numeradas"));
    var sin_caja  = parseInt(etiqueta.attr("data-lineas-sin-caja"));
    return {
        entregadas:      isNaN(x) ? 0 : x,
        total:           isNaN(y) ? 0 : y,
        numeradas:       isNaN(numeradas) ? (isNaN(y) ? 0 : y) : numeradas,
        lineas_sin_caja: isNaN(sin_caja) ? 0 : sin_caja
        };
    }

// "1 línea" / "3 líneas", igual que texto_lineas_dsft en el servidor.
function texto_lineas(cantidad)
    {
    return (cantidad == 1) ? "1 línea" : cantidad + " líneas";
    }

function actualizar_contador_entregas(codigo_ff)
    {
    var url = "funciones_ajax.php?funcion=render_contador_entregas_dsft"
        + "&parametro1=" + codigo_ff;
    $.get(url, function(data)
        {
        $("#id_entregadas_" + codigo_ff).html(data);
        });
    }

// Clic en el icono de una caja: alterna sin dialogo (es una sola caja y se
// deshace con otro clic).
function alternar_entrega_caja(codigo_ff, numero_caja, elemento)
    {
    // Estado dibujado ahora, solo para elegir el texto del aviso. El que decide
    // el estado real es el servidor.
    var entregada_antes = $("#id_ship_" + codigo_ff + "_" + numero_caja).attr("data-entregada");
    var queda_entregada = (entregada_antes != "1");

    var url = "funciones_ajax.php?funcion=alternar_entrega_caja_dsft"
        + "&parametro1=" + codigo_ff
        + "&parametro2=" + numero_caja
        + "&parametro3=" + global_codigo_usuario;
    $.get(url, function(data)
        {
        if(data == "OK")
            {
            // #089: una caja con rango ("Cajas 6 a 9") se entrega completa.
            var caja = etiqueta_caja_dsft(codigo_ff, numero_caja);
            if(queda_entregada)
                aviso_breve(caja.TEXTO + (caja.VARIAS ? " entregadas a la carguera" : " entregada a la carguera"), elemento);
            else
                aviso_breve(caja.TEXTO + (caja.VARIAS ? " marcadas como no entregadas" : " marcada como no entregada"), elemento);
            recargar_grid_factura_por_codigo(codigo_ff);
            }
        else
            {
            messageBox(data);
            }
        });
    }

function confirmar_entrega_factura(codigo_ff, elemento)
    {
    // Guardar el boton ANTES de abrir el dialogo: cuando llega el OK el foco ya
    // no esta en el, pero el globo tiene que salir igual junto a el.
    var boton_origen = elemento;
    var conteo       = numeros_entregas(codigo_ff);
    // Solo se entregan las cajas con numero; las lineas sin numero de caja
    // (#073) se avisan y se entregan cuando se numeren.
    var nota_sin_caja = "";
    if(conteo.lineas_sin_caja > 0)
        nota_sin_caja = "<p style='color:#88010e;'>" + texto_lineas(conteo.lineas_sin_caja)
            + " sin número de caja: no se " + ((conteo.lineas_sin_caja == 1) ? "entrega" : "entregan")
            + " hasta que se " + ((conteo.lineas_sin_caja == 1) ? "numere" : "numeren") + ".</p>";
    if(conteo.numeradas <= 0)
        {
        if(conteo.lineas_sin_caja > 0)
            messageBox("<p>Esta factura no tiene cajas con número para confirmar.</p>" + nota_sin_caja);
        else
            messageBox("Esta factura no tiene cajas para confirmar");
        return;
        }
    var texto_cajas = (conteo.numeradas == 1) ? "la <strong>1</strong> caja" : "las <strong>" + conteo.numeradas + "</strong> cajas";
    $("#id_dialog_confirma_factura").html(
        "<p>&iquest;Confirmar la entrega de " + texto_cajas + " de esta factura?</p>" + nota_sin_caja);
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 400,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "SI",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    var url = "funciones_ajax.php?funcion=confirmar_entrega_factura_dsft"
                        + "&parametro1=" + codigo_ff
                        + "&parametro2=" + global_codigo_usuario;
                    $.get(url, function(data)
                        {
                        if(data == "OK")
                            {
                            aviso_breve("Factura confirmada: " + ((conteo.numeradas == 1) ? "1 caja entregada" : conteo.numeradas + " cajas entregadas"), boton_origen);
                            recargar_grid_factura_por_codigo(codigo_ff);
                            }
                        else
                            {
                            messageBox(data);
                            }
                        });
                    }
                },
                {
                text: "NO",
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }

function desconfirmar_entrega_factura(codigo_ff, elemento)
    {
    var boton_origen = elemento;
    var conteo       = numeros_entregas(codigo_ff);
    if(conteo.entregadas <= 0)
        {
        messageBox("Esta factura no tiene cajas confirmadas");
        return;
        }
    $("#id_dialog_confirma_factura").html(
        "<p>&iquest;Desconfirmar las <strong>" + conteo.entregadas
        + "</strong> cajas ya marcadas como entregadas?</p>");
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 400,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "SI",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    var url = "funciones_ajax.php?funcion=desconfirmar_entrega_factura_dsft"
                        + "&parametro1=" + codigo_ff
                        + "&parametro2=" + global_codigo_usuario;
                    $.get(url, function(data)
                        {
                        if(data == "OK")
                            {
                            aviso_breve("Factura desconfirmada", boton_origen);
                            recargar_grid_factura_por_codigo(codigo_ff);
                            }
                        else
                            {
                            messageBox(data);
                            }
                        });
                    }
                },
                {
                text: "NO",
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }

// ===== Entrega de TODO el consolidado (icono icon-shipping de OPC) =====
// Los numeros del SI / NO (cajas pendientes y de cuantas facturas) se piden al
// servidor en el momento del clic: el listado puede estar desactualizado. Sin
// cajas pendientes no hay pregunta, solo el aviso (y se refresca la fila, por
// si estaba vieja). Solo se marcan las cajas pendientes; las ya entregadas
// conservan su fecha y su usuario.
function confirmar_entrega_consolidado(codigo_consolidado, elemento)
    {
    // El icono se guarda antes de abrir el dialogo: el aviso sale junto a el.
    var icono_origen = elemento;
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=resumen_entrega_consolidado_dsft"
        + "&parametro1=" + codigo_consolidado;
    $.get(url, function(data)
        {
        $("#id_espera").hide();
        if(!data || data.charAt(0) != "{")
            {
            messageBox("No se pudieron contar las cajas del consolidado");
            return;
            }
        var datos = JSON.parse(data);
        if(datos.ERROR)
            {
            messageBox(datos.ERROR);
            return;
            }
        // Las lineas sin numero de caja (#073) no se pueden entregar hasta
        // que se numeren: se avisan con sus lineas.
        var lineas_sin_caja = parseInt(datos.LINEASSINCAJA) || 0;
        var nota_sin_caja   = "";
        if(lineas_sin_caja > 0)
            nota_sin_caja = "<p style='color:#88010e;'>" + texto_lineas(lineas_sin_caja)
                + " sin número de caja: no se " + ((lineas_sin_caja == 1) ? "entrega" : "entregan")
                + " hasta que se " + ((lineas_sin_caja == 1) ? "numere" : "numeren") + ".</p>";
        if(datos.CAJAS == 0 && lineas_sin_caja == 0)
            {
            aviso_breve("El consolidado no tiene cajas", icono_origen);
            actualizar_pendientes_consolidado(codigo_consolidado);
            return;
            }
        if(datos.PENDIENTES == 0)
            {
            if(lineas_sin_caja > 0)
                messageBox("<p>No hay cajas con número pendientes de entrega.</p>" + nota_sin_caja);
            else
                aviso_breve("Todas las cajas ya están entregadas", icono_origen);
            actualizar_pendientes_consolidado(codigo_consolidado);
            return;
            }
        var texto_cajas    = (datos.PENDIENTES == 1) ? "la caja pendiente" : "las <strong>" + datos.PENDIENTES + "</strong> cajas pendientes";
        var texto_facturas = datos.FACTURAS + ((datos.FACTURAS == 1) ? " factura" : " facturas");
        $("#id_dialog_confirma_factura").html("<p>&iquest;Confirmar la entrega a la carguera de " + texto_cajas
            + " (de " + texto_facturas + ") del consolidado " + codigo_consolidado + "?</p>" + nota_sin_caja);
        $("#id_dialog_confirma_factura").dialog(
            {
            modal: true,
            width: 430,
            dialogClass: 'myTitleClass',
            buttons:
                [
                    {
                    text: "SI",
                    class: 'cancelButton',
                    click: function()
                        {
                        $(this).dialog("close");
                        ejecutar_entrega_consolidado(codigo_consolidado, icono_origen);
                        }
                    },
                    {
                    text: "NO",
                    class: 'cancelButton',
                    click: function() { $(this).dialog("close"); }
                    }
                ]
            });
        });
    }

// SI del dialogo anterior. El servidor devuelve cuantas cajas marco: puede
// ser menos que lo preguntado si alguien entrego otras mientras tanto.
// Despues: la E de la fila pasa a ✓ y, si ese consolidado esta abierto, se
// recarga su detalle (contadores y camiones) con las tarjetas como estaban.
function ejecutar_entrega_consolidado(codigo_consolidado, icono_origen)
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=confirmar_entrega_consolidado_dsft"
        + "&parametro1=" + codigo_consolidado;
    $.get(url, function(data)
        {
        $("#id_espera").hide();
        var partes = data.split("|");
        if(partes[0] != "OK")
            {
            messageBox(data);
            return;
            }
        var marcadas = parseInt(partes[1]) || 0;
        if(marcadas == 0)
            aviso_breve("Todas las cajas ya están entregadas", icono_origen);
        else if(marcadas == 1)
            aviso_breve("1 caja entregada a la carguera", icono_origen);
        else
            aviso_breve(marcadas + " cajas entregadas a la carguera", icono_origen);
        actualizar_pendientes_consolidado(codigo_consolidado);
        // Solo si es el consolidado ABIERTO. Se compara con el abierto y no con
        // global_codigo_detalle, que NUEVO no limpia: despues de NUEVO, la
        // entrega desde el listado cargaba el detalle debajo de un formulario
        // vacio.
        if(codigo_consolidado == global_codigo_seleccionado)
            cargar_detalle_consolidado(codigo_consolidado);
        });
    }

// ===== BORRAR UNA CAJA COMPLETA =====
// El icono vive en la primera linea de la caja, junto al camion y a la guia.
// Los conteos y el estado de entrega/guia vienen en los data- del propio icono,
// que los puso el servidor al dibujar el grid: no hace falta otra consulta para
// armar el texto de la confirmacion.
function borrar_caja_detalle(codigo_ff, numero_caja, elemento)
    {
    var icono  = $(elemento);
    var lineas = parseInt(icono.attr("data-lineas"));
    var tallos = parseInt(icono.attr("data-tallos"));
    var entregada = (icono.attr("data-entregada") == "1");
    var guia      = icono.attr("data-guia");
    if(isNaN(lineas)) lineas = 0;
    if(isNaN(tallos)) tallos = 0;

    // El verbo concuerda con la cantidad: "Se eliminara 1 linea" / "Se eliminaran 4 lineas".
    var texto = "<p>&iquest;Borrar la caja <strong>" + numero_caja + "</strong> completa?"
        + " Se eliminar&aacute;" + ((lineas == 1) ? "" : "n")
        + " <strong>" + lineas + "</strong> l&iacute;nea" + ((lineas == 1) ? "" : "s")
        + " (" + tallos + " tallo" + ((tallos == 1) ? "" : "s") + ").</p>";

    // Si la caja ya estaba entregada o tenia guia, se avisa en el mismo texto.
    var avisos = [];
    if(entregada)
        avisos.push("est&aacute; marcada como entregada");
    if(guia && guia != "")
        avisos.push("tiene asignada la gu&iacute;a " + escapar_html_dsft(guia));
    if(avisos.length > 0)
        texto += "<p style='color:#88010e;'><strong>Atenci&oacute;n:</strong> esta caja "
              + avisos.join(" y ") + ".</p>";

    $("#id_dialog_confirma_factura").html(texto);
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
                    var url = "funciones_ajax.php?funcion=borrar_caja_detalle_dsft"
                        + "&parametro1=" + codigo_ff
                        + "&parametro2=" + numero_caja
                        + "&parametro3=" + global_codigo_usuario;
                    $.get(url, function(data)
                        {
                        if(data.substring(0, 2) != "OK")
                            {
                            messageBox(data);
                            return;
                            }
                        aviso_breve("Caja " + numero_caja + " eliminada", elemento);
                        // Refresca grid, contador de entregas e icono de guia.
                        recargar_grid_factura_por_codigo(codigo_ff);
                        // Y el listado, porque el color del icono de guia del
                        // consolidado depende de todas sus cajas.
                        actualiza_listado();
                        });
                    }
                },
                {
                text: "NO",
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }

// ===== MODO SELECCION: pasar varias lineas a otra medida =====
// Para corregir rapido las medidas que la IA leyo mal. Solo UNA factura puede
// estar en modo seleccion a la vez. Cambia solo el LARGO: precio, tallos y caja
// quedan iguales.
var global_seleccion_ff     = 0;    // factura en modo seleccion (0 = ninguna)
var global_seleccion_lineas = [];   // CODIGO de detalle marcados, en orden
var global_seleccion_ultima = 0;    // ultima marcada, para el Shift+clic

// true si el elemento pertenece al grid de la factura que esta en modo
// seleccion. Lo usan los handlers de edicion para no abrir el editor.
function en_modo_seleccion(elemento)
    {
    if(global_seleccion_ff <= 0)
        return false;
    return $(elemento).closest("#id_grid_factura_" + global_seleccion_ff).length > 0;
    }

function grid_seleccion()
    {
    return $("#id_grid_factura_" + global_seleccion_ff + " .grid_factura_detalle");
    }

// Apaga el modo en la factura que lo tenga y borra su seleccion.
function limpiar_modo_seleccion()
    {
    if(global_seleccion_ff > 0)
        {
        grid_seleccion().removeClass("modo_seleccion");
        grid_seleccion().find("tr").removeClass("fila_seleccionada");
        grid_seleccion().find("th.th_cm_sel").removeClass("th_cm_activa");
        $("#id_chk_seleccion_" + global_seleccion_ff).prop("checked", false);
        $("#id_ayuda_seleccion_" + global_seleccion_ff).html("");
        }
    global_seleccion_ff     = 0;
    global_seleccion_lineas = [];
    global_seleccion_ultima = 0;
    }

function toggle_modo_seleccion(codigo_ff, elemento)
    {
    var encender = $(elemento).is(":checked");

    // Solo una factura a la vez: al encender en otra, se apaga la anterior.
    if(global_seleccion_ff > 0 && global_seleccion_ff != codigo_ff)
        limpiar_modo_seleccion();

    if(!encender)
        {
        limpiar_modo_seleccion();
        return;
        }

    global_seleccion_ff     = codigo_ff;
    global_seleccion_lineas = [];
    global_seleccion_ultima = 0;
    $("#id_chk_seleccion_" + codigo_ff).prop("checked", true);
    grid_seleccion().addClass("modo_seleccion");
    actualizar_ayuda_seleccion();
    }

function actualizar_ayuda_seleccion()
    {
    if(global_seleccion_ff <= 0)
        return;
    var cuantas = global_seleccion_lineas.length;
    var texto   = (cuantas == 0)
                ? "Toque las l&iacute;neas y luego la medida destino"
                : cuantas + ((cuantas == 1) ? " seleccionada" : " seleccionadas");
    $("#id_ayuda_seleccion_" + global_seleccion_ff).html(texto);

    // Las cabeceras de cm solo se vuelven clicables con algo marcado.
    if(cuantas > 0)
        grid_seleccion().find("th.th_cm_sel").addClass("th_cm_activa");
    else
        grid_seleccion().find("th.th_cm_sel").removeClass("th_cm_activa");
    }

// Marca o desmarca una linea y repinta la fila.
function marcar_linea_seleccion(codigo_linea, fila, forzar_marcada)
    {
    var pos = global_seleccion_lineas.indexOf(codigo_linea);
    var marcar = (typeof forzar_marcada === "boolean") ? forzar_marcada : (pos < 0);

    if(marcar && pos < 0)
        {
        global_seleccion_lineas.push(codigo_linea);
        fila.addClass("fila_seleccionada");
        }
    else if(!marcar && pos >= 0)
        {
        global_seleccion_lineas.splice(pos, 1);
        fila.removeClass("fila_seleccionada");
        }
    }

// Clic sobre una linea del grid de la factura en modo seleccion.
$(document).on("click", ".grid_factura_detalle.modo_seleccion tr[data-codigo]", function(e)
    {
    // Los iconos y controles de la linea siguen funcionando normal.
    if($(e.target).closest("a, button, input, select, textarea").length > 0)
        return;

    var fila         = $(this);
    var codigo_linea = parseInt(fila.data("codigo"));
    if(isNaN(codigo_linea) || codigo_linea <= 0)
        return;

    // Shift+clic: marca el rango desde la ultima marcada.
    if(e.shiftKey && global_seleccion_ultima > 0)
        {
        var filas = grid_seleccion().find("tr[data-codigo]");
        var desde = filas.index(grid_seleccion().find("tr[data-codigo='" + global_seleccion_ultima + "']"));
        var hasta = filas.index(fila);
        if(desde >= 0 && hasta >= 0)
            {
            var ini = (desde < hasta) ? desde : hasta;
            var fin = (desde < hasta) ? hasta : desde;
            for(var k = ini; k <= fin; k++)
                {
                var f = filas.eq(k);
                marcar_linea_seleccion(parseInt(f.data("codigo")), f, true);
                }
            actualizar_ayuda_seleccion();
            return;
            }
        }

    marcar_linea_seleccion(codigo_linea, fila);
    global_seleccion_ultima = codigo_linea;
    actualizar_ayuda_seleccion();
    });

// Clic en la cabecera de una medida: pasa las lineas marcadas a esa medida.
$(document).on("click", ".grid_factura_detalle th.th_cm_sel.th_cm_activa", function()
    {
    var th        = $(this);
    var medida    = parseInt(th.data("cm"));
    var codigo_ff = parseInt(th.data("ff"));
    if(isNaN(medida) || medida <= 0 || codigo_ff != global_seleccion_ff)
        return;
    if(global_seleccion_lineas.length == 0)
        return;

    var cuantas = global_seleccion_lineas.length;
    var lineas  = global_seleccion_lineas.join(",");
    var origen  = this;

    $("#id_dialog_confirma_factura").html(
        "<p>&iquest;Pasar <strong>" + cuantas + "</strong> l&iacute;nea"
        + ((cuantas == 1) ? "" : "s") + " a <strong>" + medida + " cm</strong>?</p>");
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 380,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "SI",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    var url = "funciones_ajax.php?funcion=mover_lineas_medida_dsft"
                        + "&parametro1=" + codigo_ff
                        + "&parametro2=" + lineas
                        + "&parametro3=" + medida
                        + "&parametro4=" + global_codigo_usuario;
                    $.get(url, function(data)
                        {
                        if(data.substring(0, 2) != "OK")
                            {
                            messageBox(data);
                            return;
                            }
                        aviso_breve(cuantas + ((cuantas == 1) ? " linea pasada a " : " lineas pasadas a ")
                            + medida + " cm", origen);
                        limpiar_modo_seleccion();
                        recargar_grid_factura_por_codigo(codigo_ff);
                        });
                    }
                },
                {
                text: "NO",
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    });

// Esc borra la seleccion y apaga el modo.
$(document).on("keydown", function(e)
    {
    if(e.which == 27 && global_seleccion_ff > 0)
        limpiar_modo_seleccion();
    });

// El icono de guia de la cabecera vive fuera del grid, igual que el contador de
// entregas, asi que se refresca aparte.
function actualizar_icono_guia_factura(codigo_ff)
    {
    var url = "funciones_ajax.php?funcion=render_icono_guia_factura_dsft"
        + "&parametro1=" + codigo_ff;
    $.get(url, function(data)
        {
        $("#id_guia_factura_" + codigo_ff).html(data);
        });
    }

// ===== MEDIDAS (columnas cm) del consolidado =====
// Las columnas de cm del grid y de los Excel salen de consolidado.MEDIDASCM.
// Este dialog las edita; despues de cada cambio hay que redibujar TODAS las
// tarjetas de facturas porque comparten las mismas columnas.
function dialog_medidas_consolidado()
    {
    if(global_codigo_seleccionado <= 0)
        {
        messageBox("Por favor seleccione un consolidado");
        return;
        }
    cargar_medidas_consolidado();
    $("#id_dialog_medidas").dialog(
        {
        modal: true,
        width: 340,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "CERRAR",
                class: 'cancelButton',
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }

// Trae el contenido del dialog (lista de medidas + campo para agregar).
function cargar_medidas_consolidado()
    {
    var url = "funciones_ajax.php?funcion=render_medidas_consolidado_dsft"
        + "&parametro1=" + global_codigo_seleccionado;
    $.get(url, function(data)
        {
        $("#id_dialog_medidas").html(data);
        });
    }

// Validacion identica a la del servidor.
function valida_medida(medida)
    {
    if(medida == "" || isNaN(medida))
        return "Por favor ingrese una medida mayor a cero";
    var valor = parseInt(medida);
    if(isNaN(valor) || valor <= 0)
        return "Por favor ingrese una medida mayor a cero";
    if(valor > 500)
        return "La medida no puede ser mayor a 500 cm";
    return "OK";
    }

function agregar_medida_consolidado()
    {
    var medida  = $("#id_medida_nueva").val();
    var mensaje = valida_medida(medida);
    if(mensaje != "OK")
        {
        messageBox(mensaje);
        return;
        }
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=agregar_medida_consolidado_dsft"
        + "&parametro1=" + global_codigo_seleccionado
        + "&parametro2=" + parseInt(medida)
        + "&parametro3=" + global_codigo_usuario;
    $.get(url, function(data)
        {
        $("#id_espera").hide();
        if(data == "OK")
            refrescar_por_cambio_de_medidas();
        else
            messageBox(data);
        });
    }

function quitar_medida_consolidado(medida)
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=quitar_medida_consolidado_dsft"
        + "&parametro1=" + global_codigo_seleccionado
        + "&parametro2=" + medida
        + "&parametro3=" + global_codigo_usuario;
    $.get(url, function(data)
        {
        $("#id_espera").hide();
        if(data == "OK")
            refrescar_por_cambio_de_medidas();
        else
            messageBox(data);
        });
    }

// Tras agregar o quitar: recargar la lista del dialog Y el detalle completo,
// porque todas las tarjetas comparten las mismas columnas de cm.
function refrescar_por_cambio_de_medidas()
    {
    cargar_medidas_consolidado();
    cargar_detalle_consolidado(global_codigo_seleccionado);
    }

// ===== Detalle del consolidado (facturas asignadas) =====
// Carga el HTML del detalle (grids de cada factura + areas PDF) en el div
// inferior id_detalle_consolidado. Se invoca al seleccionar un consolidado y en
// cada recarga completa (quitar o regenerar una factura, crear una manual,
// ACTUALIZAR...). Si se vuelve a cargar el MISMO consolidado, sus facturas
// quedan contraidas o expandidas como estaban: las contraidas se anotan antes
// de reemplazar el HTML. Un consolidado distinto se abre con todas expandidas,
// y una factura que recien llega aparece expandida.
// Tambien refresca la seccion PACKING POR GUIA de los datos del consolidado
// abierto: toda recarga completa puede cambiar sus guias o sus cajas.
function cargar_detalle_consolidado(codigo_consolidado)
    {
    cargar_packing_guias();
    codigo_consolidado = parseInt(codigo_consolidado);
    var contraidas = (codigo_consolidado > 0 && codigo_consolidado == global_codigo_detalle) ? facturas_contraidas() : [];
    if(!(codigo_consolidado > 0))
        {
        global_codigo_detalle = 0;
        $("#id_detalle_consolidado").hide().html("");
        return;
        }
    $("#id_detalle_consolidado").show().html(
        "<center><i class='icon-clock'></i> Cargando facturas...</center>");
    var url = "funciones_ajax.php?funcion=detalle_consolidado_dsft"
        + "&parametro1=" + codigo_consolidado;
    $.get(url, function(data)
        {
        $("#id_detalle_consolidado").html(data);
        global_codigo_detalle = codigo_consolidado;
        for(var i=1; i<=contraidas.length; i++)
            pintar_tarjeta_factura(contraidas[i-1], false);
        // #091: los paneles del PDF son nuevos: se vuelven a observar y, con
        // la casilla encendida, los que esten en pantalla cargan su PDF solos.
        observar_pdf_facturas();
        // El detalle acaba de cambiar de alto: reubicar lo que este abierto.
        recentrar_dialogos_abiertos();
        // Inicializar Select2 en los selects de finca de cada tarjeta.
        $("[id^='id_select_finca_']").select2(
            {
            width: '220px',
            placeholder: '-- CONFIRMAR FINCA --'
            });
        // Inicializar Select2 en los selects de tipo de producto de cada tarjeta.
        $("[id^='id_select_tipo_']").select2(
            {
            width: '150px',
            placeholder: '-- TIPO --'
            });
        // #097: lista ancha tambien en la finca y el tipo de cada tarjeta.
        lista_ancha_dsft("[id^='id_select_finca_'], [id^='id_select_tipo_']");
        // #083, #084: la finca de una factura transmitida al balance sale
        // apagada (disabled); el aviso pasa al title del Select2. El tipo se
        // puede cambiar.
        var apagados = $("[id^='id_select_finca_']:disabled");
        for(var j=1; j<=apagados.length; j++)
            {
            var apagado = apagados.eq(j-1);
            apagado.next(".select2-container").attr("title", apagado.attr("title"));
            }
        // #085 complemento 1: si la direccion pidio una factura
        // (&factura=<codigo>), ir a su tarjeta. Una sola vez, y solo en el
        // consolidado de la direccion.
        if(global_factura_url.FACTURA > 0)
            {
            var factura_url = global_factura_url.FACTURA;
            var en_su_consolidado = (global_factura_url.CONSOLIDADO == codigo_consolidado);
            global_factura_url = {CONSOLIDADO: 0, FACTURA: 0};
            if(en_su_consolidado)
                {
                // #096: si la factura ya no esta en este consolidado (la
                // movieron o la quitaron), el consolidado queda abierto y
                // se avisa.
                if($("#id_cabecera_factura_" + factura_url).length == 0)
                    messageBox("La factura " + factura_url + " ya no está en este consolidado");
                else
                    destacar_factura_detalle(factura_url);
                }
            }
        });
    }

// #085 complemento 1: desde un estado de cuenta de finca (consola de balances)
// se llega con ?codigo=<consolidado>&factura=<codigo de la factura>. Con el
// detalle ya cargado: expande la tarjeta de ESA factura, baja hasta ella y la
// resalta unos segundos (la clase factura_destacada se desvanece sola). Si la
// factura ya no esta en el consolidado, esta funcion no hace nada; desde el
// #096 a quien llega con &factura= se le avisa al cargar el detalle (mas
// arriba). Tambien llega asi Correos / Facturas.
var global_factura_url = {CONSOLIDADO: 0, FACTURA: 0};
function destacar_factura_detalle(codigo_ff)
    {
    codigo_ff = parseInt(codigo_ff);
    var cabecera = $("#id_cabecera_factura_" + codigo_ff);
    if(!(codigo_ff > 0) || cabecera.length == 0)
        return;
    pintar_tarjeta_factura(codigo_ff, true);
    var partes = cabecera.add("#id_totales_factura_" + codigo_ff);
    partes.addClass("factura_destacada");
    setTimeout(function()
        {
        partes.removeClass("factura_destacada");
        }, 6500);
    ubicar_factura_destacada(codigo_ff, 1, -1);
    }

// Deja la cabecera de la tarjeta arriba de la ventana, justo debajo de la barra
// de navegacion (que queda fija y la taparia). Lo repite unas veces: lo que
// termina de cargarse encima (el packing por guia, los Select2) puede mover la
// tarjeta. Si la persona ya movio la pagina por su cuenta, no insiste.
function ubicar_factura_destacada(codigo_ff, intento, posicion_anterior)
    {
    var cabecera = $("#id_cabecera_factura_" + codigo_ff);
    if(cabecera.length == 0)
        return;
    if(posicion_anterior >= 0 && Math.abs($(window).scrollTop() - posicion_anterior) > 2)
        return;
    var barra = $("header").first();
    var alto_barra = (barra.length > 0 && barra.css("position") == "fixed") ? barra.outerHeight() : 0;
    window.scrollTo(0, Math.max(0, Math.round(cabecera.offset().top - alto_barra) - 10));
    var posicion = $(window).scrollTop();
    if(intento < 5)
        {
        setTimeout(function()
            {
            ubicar_factura_destacada(codigo_ff, intento + 1, posicion);
            }, 400);
        }
    }

// Persiste la finca elegida en factura_finca.CODIGOFINCA.
function confirmar_finca(codigo_ff)
    {
    var codigo_finca = $("#id_select_finca_" + codigo_ff).val();
    if(!codigo_finca || codigo_finca == "0")
        {
        messageBox("Seleccione una finca primero");
        return;
        }
    var url = "funciones_ajax.php?funcion=confirmar_finca_factura_dsft"
        + "&parametro1=" + codigo_ff
        + "&parametro2=" + codigo_finca;
    $.get(url, function(data)
        {
        if(data == "OK")
            {
            messageBox("Finca confirmada");
            // Cambiar el boton a "Cambiar" verde sin recargar el grid, y
            // activar el basurero para poder quitarla.
            var btn = $("#id_btn_finca_" + codigo_ff);
            btn.text("Cambiar");
            btn.css("background", "#2e7d32");
            pintar_quitar_confirmado("finca", codigo_ff, true);
            // La F del listado.
            actualizar_pendientes_consolidado(global_codigo_seleccionado);
            }
        else
            {
            messageBox("Error: " + data);
            }
        });
    }

// ===== Confirmar todo (#087) =====
// Icono del pulgar de la cabecera de cada tarjeta: producto, finca, guia y
// entrega de ESA factura en un solo paso. El servidor arma lo que se va a
// hacer (preparar_confirmar_todo_factura_dsft) y aqui solo se muestra; al
// aceptar, un solo pedido (confirmar_todo_factura_dsft), que lo vuelve a
// calcular y usa las funciones de los botones individuales. Si la factura
// tiene errores no se ofrece SI: se listan y, al cerrar, la pagina baja a la
// tarjeta para corregirla.
var global_confirmar_todo = {FACTURA: 0, CONERRORES: false, OCUPADO: false};

// La lista de errores de la factura, en rojo. Los textos vienen del servidor y
// van escapados.
function html_errores_confirmar_todo(errores)
    {
    var html = '<div class="errores_confirmar_todo"><strong>La factura tiene errores:</strong><ul>';
    for(var i=1; i<=errores.length; i++)
        {
        html += '<li>' + escapar_html_dsft(errores[i-1]) + '</li>';
        }
    html += '</ul></div>';
    html += '<p style="margin:0;"><strong>Corrija la factura antes de confirmar.</strong> No se confirmó nada.</p>';
    return html;
    }

// Abre el dialogo con los errores (solo CERRAR).
function mostrar_errores_confirmar_todo(codigo_ff, nombre, errores)
    {
    global_confirmar_todo.FACTURA    = codigo_ff;
    global_confirmar_todo.CONERRORES = true;
    $("#id_dialog_confirmar_todo")
        .html('<p style="margin:0 0 8px;"><strong>' + escapar_html_dsft(nombre) + '</strong></p>' + html_errores_confirmar_todo(errores))
        .dialog("option", "buttons", [{text: "CERRAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }}])
        .dialog("open");
    }

// Clic en el icono: pide al servidor que pasaria con esa factura y lo muestra.
function abrir_confirmar_todo(codigo_ff)
    {
    codigo_ff = parseInt(codigo_ff);
    if(!(codigo_ff > 0) || global_confirmar_todo.OCUPADO)
        return;
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=preparar_confirmar_todo_factura_dsft"
        + "&parametro1=" + codigo_ff;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        var datos = leer_json_balance(data, "No se pudo preparar el Confirmar todo");
        if(datos.ERROR)
            {
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        if(datos.ERRORES.length > 0)
            {
            mostrar_errores_confirmar_todo(codigo_ff, datos.FACTURA.NOMBRE, datos.ERRORES);
            return;
            }
        // Una linea por parte: en verde las que haran algo, en gris las que
        // no. El HTML de cada linea lo arma el servidor, ya escapado.
        var html = '<p style="margin:0 0 8px;"><strong>' + escapar_html_dsft(datos.FACTURA.NOMBRE) + '</strong></p>';
        html += '<ul class="lista_confirmar_todo">';
        for(var i=1; i<=datos.PARTES.length; i++)
            {
            html += '<li class="' + (datos.PARTES[i-1].ESTADO == "HACER" ? 'parte_hace' : 'parte_no') + '" data-parte="' + escapar_html_dsft(datos.PARTES[i-1].PARTE) + '">'
                + datos.PARTES[i-1].HTML + '</li>';
            }
        html += '</ul>';
        var botones = [];
        if(parseInt(datos.HACER) > 0)
            {
            html += '<p style="margin:0;">¿Confirmar?</p>';
            botones.push({text: "SI", class: 'cancelButton', click: function() { ejecutar_confirmar_todo(codigo_ff); }});
            botones.push({text: "NO", class: 'cancelButton', click: function() { $(this).dialog("close"); }});
            }
        else
            {
            html += '<p style="margin:0;"><strong>No hay nada por confirmar en esta factura.</strong></p>';
            botones.push({text: "CERRAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }});
            }
        global_confirmar_todo.FACTURA    = codigo_ff;
        global_confirmar_todo.CONERRORES = false;
        $("#id_dialog_confirmar_todo").html(html).dialog("option", "buttons", botones).dialog("open");
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo preparar el Confirmar todo");
        });
    }

// SI del dialogo: un solo pedido. El servidor decide que corresponde y toma el
// usuario de la sesion. Despues se repinta la tarjeta y el listado, sin
// recargar la pagina, y se dice parte por parte que se hizo y que no.
// ===== #098: "Confirmar todo" del consolidado entero =====
// Una fila por factura con sus cuatro partes, en los colores del #087 (verde:
// se hara; gris: ya estaba, no hay con que o bloqueado). Las facturas con
// errores van primero, en rojo, con su motivo: esas no se tocan. El HTML de
// cada parte lo arma el servidor, ya escapado.
function html_facturas_confirmar_todo(facturas, con_resultado)
    {
    var html = '<div id="id_lista_confirmar_consolidado" style="max-height: 420px; overflow-y: auto; border: 1px solid #e0e0e0; padding: 4px 8px;">';
    for(var i=1; i<=facturas.length; i++)
        {
        var factura = facturas[i-1];
        var con_error = (factura.ERRORES && factura.ERRORES.length > 0);
        html += '<div class="factura_confirmar_consolidado" data-factura="' + parseInt(factura.CODIGO) + '" data-grupo="' + escapar_html_dsft(con_resultado ? factura.RESULTADO : factura.GRUPO) + '" style="padding: 4px 0; border-bottom: 1px solid #eee;">';
        html += '<div style="font-size: 12px;' + (con_error ? ' color: #c62828;' : '') + '"><strong>' + escapar_html_dsft(factura.NOMBRE) + '</strong>';
        if(con_resultado && factura.RESULTADO == "SINCAMBIO")
            html += ' <span style="color: #8a8a8a; font-weight: normal;">ya estaba completa</span>';
        html += '</div>';
        if(con_error)
            {
            html += '<ul class="lista_confirmar_todo" style="margin-bottom: 0;">';
            for(var e=1; e<=factura.ERRORES.length; e++)
                html += '<li class="parte_fallo">' + escapar_html_dsft(factura.ERRORES[e-1]) + '</li>';
            html += '</ul>';
            }
        else if(factura.PARTES && factura.PARTES.length > 0)
            {
            html += '<ul class="lista_confirmar_todo" style="margin-bottom: 0;">';
            for(var p=1; p<=factura.PARTES.length; p++)
                {
                var parte = factura.PARTES[p-1];
                var clase = "parte_no";
                var marca = "";
                if(con_resultado)
                    {
                    clase = (parte.RESULTADO == "HECHO") ? "parte_hace" : ((parte.RESULTADO == "FALLO") ? "parte_fallo" : "parte_no");
                    marca = (parte.RESULTADO == "HECHO") ? "&#10003; " : ((parte.RESULTADO == "FALLO") ? "&#10007; " : "");
                    }
                else if(parte.ESTADO == "HACER")
                    clase = "parte_hace";
                html += '<li class="' + clase + '" data-parte="' + escapar_html_dsft(parte.PARTE) + '" data-estado="' + escapar_html_dsft(con_resultado ? parte.RESULTADO : parte.ESTADO) + '">' + marca + parte.HTML + '</li>';
                }
            html += '</ul>';
            }
        html += '</div>';
        }
    html += '</div>';
    return html;
    }

function abrir_confirmar_todo_consolidado(codigo_consolidado)
    {
    codigo_consolidado = parseInt(codigo_consolidado);
    if(!(codigo_consolidado > 0) || global_confirmar_todo.OCUPADO)
        return;
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=preparar_confirmar_todo_consolidado_dsft&parametro1=" + codigo_consolidado;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        var datos = leer_json_balance(data, "No se pudo preparar el Confirmar todo");
        if(datos.ERROR)
            {
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        var html = '<p id="id_resumen_confirmar_consolidado" style="margin: 0 0 8px;"><strong>' + escapar_html_dsft(datos.TEXTO) + '</strong></p>';
        html += html_facturas_confirmar_todo(datos.FACTURAS, false);
        var botones = [];
        if(parseInt(datos.RESUMEN.CONFIRMAR) > 0)
            {
            html += '<p style="margin: 8px 0 0;">¿Confirmar ' + (parseInt(datos.RESUMEN.CONFIRMAR) == 1 ? 'esa factura' : 'esas ' + parseInt(datos.RESUMEN.CONFIRMAR) + ' facturas') + '?'
                + (parseInt(datos.RESUMEN.NOPUEDEN) > 0 ? ' Las que están en rojo no se tocan.' : '') + '</p>';
            botones.push({text: "CONFIRMAR", class: 'cancelButton', click: function() { ejecutar_confirmar_todo_consolidado(codigo_consolidado); }});
            botones.push({text: "CANCELAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }});
            }
        else
            {
            html += '<p style="margin: 8px 0 0;"><strong>No hay nada por confirmar en este consolidado.</strong></p>';
            botones.push({text: "CERRAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }});
            }
        $("#id_dialog_confirmar_consolidado").html(html)
            .dialog("option", "title", "Confirmar todo el consolidado " + codigo_consolidado)
            .dialog("option", "buttons", botones)
            .dialog("open");
        recentrar_dialogos_abiertos();
        });
    obj_ajax.error(function()
        {
        $("#id_espera").hide();
        messageBox("No se pudo preparar el Confirmar todo");
        });
    }

// Un solo pedido: el servidor vuelve a calcular el plan y confirma factura por
// factura. Al volver se muestra lo hecho y lo que fallo, y se refrescan las
// tarjetas, los contadores y el listado sin recargar la pagina.
function ejecutar_confirmar_todo_consolidado(codigo_consolidado)
    {
    if(global_confirmar_todo.OCUPADO)
        return;
    global_confirmar_todo.OCUPADO = true;
    var botones = $("#id_dialog_confirmar_consolidado").dialog("widget").find(".ui-dialog-buttonpane button");
    botones.prop("disabled", true);
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=confirmar_todo_consolidado_dsft", {consolidado: codigo_consolidado}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        global_confirmar_todo.OCUPADO = false;
        botones.prop("disabled", false);
        $("#id_espera").hide();
        var datos = leer_json_balance(data, "No se pudo confirmar");
        if(datos.ERROR)
            {
            $("#id_dialog_confirmar_consolidado").dialog("close");
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        var html = '<p id="id_resultado_confirmar_consolidado" style="margin: 0 0 8px;"><strong>' + escapar_html_dsft(datos.TEXTO) + '</strong></p>';
        html += html_facturas_confirmar_todo(datos.FACTURAS, true);
        $("#id_dialog_confirmar_consolidado").html(html)
            .dialog("option", "buttons", [{text: "CERRAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }}]);
        recentrar_dialogos_abiertos();
        // Las tarjetas, los contadores y el listado, como quedaron en la base.
        if(parseInt(global_codigo_detalle) == parseInt(codigo_consolidado))
            cargar_detalle_consolidado(codigo_consolidado);
        actualizar_pendientes_consolidado(codigo_consolidado);
        cargar_packing_guias();
        });
    obj_ajax.error(function()
        {
        global_confirmar_todo.OCUPADO = false;
        botones.prop("disabled", false);
        $("#id_espera").hide();
        messageBox("No se pudo confirmar");
        });
    }

function ejecutar_confirmar_todo(codigo_ff)
    {
    if(global_confirmar_todo.OCUPADO)
        return;
    global_confirmar_todo.OCUPADO = true;
    var botones = $("#id_dialog_confirmar_todo").dialog("widget").find(".ui-dialog-buttonpane button");
    botones.prop("disabled", true);
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=confirmar_todo_factura_dsft", {factura: codigo_ff}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        global_confirmar_todo.OCUPADO = false;
        botones.prop("disabled", false);
        $("#id_espera").hide();
        var datos = leer_json_balance(data, "No se pudo confirmar");
        if(datos.ERROR)
            {
            // La factura cambio mientras tanto y ahora tiene errores: se
            // muestran, y no se confirmo nada.
            if(datos.ERRORES && datos.ERRORES.length > 0)
                {
                mostrar_errores_confirmar_todo(codigo_ff, $("#id_nombre_factura_" + codigo_ff).attr("data-nombre") || "", datos.ERRORES);
                return;
                }
            $("#id_dialog_confirmar_todo").dialog("close");
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        $("#id_dialog_confirmar_todo").dialog("close");
        repintar_tras_confirmar_todo(codigo_ff, datos);
        var html = '<p style="margin:0 0 8px;"><strong>' + escapar_html_dsft(datos.FACTURA.NOMBRE) + '</strong></p>';
        html += '<ul class="lista_confirmar_todo" id="id_resultado_confirmar_todo">';
        for(var i=1; i<=datos.PARTES.length; i++)
            {
            var parte = datos.PARTES[i-1];
            var clase = (parte.RESULTADO == "HECHO") ? "parte_hace" : ((parte.RESULTADO == "FALLO") ? "parte_fallo" : "parte_no");
            var marca = (parte.RESULTADO == "HECHO") ? "&#10003; " : ((parte.RESULTADO == "FALLO") ? "&#10007; " : "");
            html += '<li class="' + clase + '" data-parte="' + escapar_html_dsft(parte.PARTE) + '">' + marca + parte.HTML + '</li>';
            }
        html += '</ul>';
        if(parseInt(datos.FALLAS) > 0)
            html += '<p style="margin:0; color:#c62828;"><strong>' + (parseInt(datos.FALLAS) == 1 ? 'Una parte no se pudo hacer' : parseInt(datos.FALLAS) + ' partes no se pudieron hacer')
                + '</strong>; lo demás quedó hecho.</p>';
        messageBox(html);
        });
    obj_ajax.error(function()
        {
        global_confirmar_todo.OCUPADO = false;
        botones.prop("disabled", false);
        messageBox("No se pudo confirmar");
        });
    }

// Deja la tarjeta como quedo en la base: los selects y los botones de producto
// y finca (si se confirmaron ahora), y, con recargar_grid_factura_por_codigo,
// la grilla, los totales, el contador de entregas, el icono de la guia, el
// nombre en rojo o verde, las celdas P F E G y el icono de balance del listado
// y el packing por guia.
function repintar_tras_confirmar_todo(codigo_ff, datos)
    {
    var partes = [{QUE: "tipo", CODIGO: parseInt(datos.TIPO)}, {QUE: "finca", CODIGO: parseInt(datos.FINCA)}];
    for(var i=1; i<=partes.length; i++)
        {
        if(!(partes[i-1].CODIGO > 0))
            continue;
        $("#id_select_" + partes[i-1].QUE + "_" + codigo_ff).val(String(partes[i-1].CODIGO)).trigger("change");
        var boton = $("#id_btn_" + partes[i-1].QUE + "_" + codigo_ff);
        boton.text("Cambiar");
        boton.css("background", "#2e7d32");
        pintar_quitar_confirmado(partes[i-1].QUE, codigo_ff, true);
        }
    recargar_grid_factura_por_codigo(codigo_ff);
    }

// ===== Alerta de una linea (#087 c1) =====
// Clic en el triangulo de la columna A (naranja = pendiente, verde = revisada):
// el servidor da el texto y el estado (alerta_linea_dsft) y aqui se muestra
// escapado. MARCAR REVISADA / QUITAR REVISADA mandan un solo pedido
// (marcar_alerta_revisada_dsft: el usuario lo pone el servidor, de la sesion)
// y despues se repinta la grilla de esa factura y el listado, como en las
// demas ediciones de linea. El texto de la alerta nunca cambia.
var global_alerta_linea = {LINEA: 0, FACTURA: 0, OCUPADO: false};

function abrir_alerta_linea(codigo_linea, codigo_ff)
    {
    codigo_linea = parseInt(codigo_linea);
    if(!(codigo_linea > 0) || global_alerta_linea.OCUPADO)
        return;
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=alerta_linea_dsft"
        + "&parametro1=" + codigo_linea;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        var datos = leer_json_balance(data, "No se pudo leer la alerta");
        if(datos.ERROR)
            {
            // La linea ya no esta o ya no tiene alerta: la grilla quedo vieja.
            messageBox(escapar_html_dsft(datos.ERROR));
            if(parseInt(codigo_ff) > 0)
                recargar_grid_factura_por_codigo(codigo_ff);
            return;
            }
        var revisada = (parseInt(datos.REVISADA) == 1);
        var html = '<p class="texto_alerta_linea" id="id_texto_alerta_linea">' + escapar_html_dsft(datos.ALERTA) + '</p>';
        if(revisada)
            html += '<p class="nota_alerta_revisada" id="id_nota_alerta_revisada">' + escapar_html_dsft(datos.TEXTOREVISADA) + '</p>';
        var botones = [];
        if(revisada)
            botones.push({text: "QUITAR REVISADA", class: 'cancelButton', click: function() { marcar_alerta_revisada(0); }});
        else
            botones.push({text: "MARCAR REVISADA", class: 'cancelButton', click: function() { marcar_alerta_revisada(1); }});
        botones.push({text: "CERRAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }});
        global_alerta_linea.LINEA   = codigo_linea;
        global_alerta_linea.FACTURA = parseInt(datos.FACTURA);
        $("#id_dialog_alerta_linea").html(html)
            .dialog("option", "title", revisada ? "Alerta revisada" : "Alerta pendiente")
            .dialog("option", "buttons", botones)
            .dialog("open");
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo leer la alerta");
        });
    }

// Boton del dialogo: revisada = 1 la marca, 0 la vuelve a dejar pendiente.
function marcar_alerta_revisada(revisada)
    {
    if(global_alerta_linea.OCUPADO || !(global_alerta_linea.LINEA > 0))
        return;
    global_alerta_linea.OCUPADO = true;
    var codigo_ff = global_alerta_linea.FACTURA;
    var mensaje   = (revisada == 1) ? "No se pudo marcar la alerta como revisada" : "No se pudo quitar la revisada de la alerta";
    var botones   = $("#id_dialog_alerta_linea").dialog("widget").find(".ui-dialog-buttonpane button");
    botones.prop("disabled", true);
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=marcar_alerta_revisada_dsft",
        {linea: global_alerta_linea.LINEA, revisada: revisada}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        global_alerta_linea.OCUPADO = false;
        botones.prop("disabled", false);
        $("#id_espera").hide();
        var datos = leer_json_balance(data, mensaje);
        $("#id_dialog_alerta_linea").dialog("close");
        if(datos.ERROR)
            messageBox(escapar_html_dsft(datos.ERROR));
        // Con o sin error se repinta: la grilla (el triangulo en su color) y,
        // por el mismo camino de las demas ediciones de linea, el listado.
        if(codigo_ff > 0)
            recargar_grid_factura_por_codigo(codigo_ff);
        });
    obj_ajax.error(function()
        {
        global_alerta_linea.OCUPADO = false;
        botones.prop("disabled", false);
        messageBox(mensaje);
        });
    }

// Persiste el tipo de producto elegido en factura_finca.CODIGOTIPOPRODUCTO.
// Antes pregunta SI / NO con cuantas lineas cambian (lo arma el servidor, que
// ademas valida que el tipo exista) (#073).
function confirmar_tipo_producto(codigo_ff)
    {
    var codigo_tipo = $("#id_select_tipo_" + codigo_ff).val();
    if(!codigo_tipo || codigo_tipo == "0")
        {
        messageBox("Seleccione un tipo de producto");
        return;
        }
    var url = "funciones_ajax.php?funcion=render_confirma_tipo_producto_dsft"
        + "&parametro1=" + codigo_ff
        + "&parametro2=" + codigo_tipo;
    $.get(url, function(texto)
        {
        if(!texto || texto.substring(0, 6) == "ERROR:")
            {
            messageBox(escapar_html_dsft(texto || "ERROR: No se pudo confirmar el tipo de producto"));
            return;
            }
        confirmar_si_no_factura(texto, function()
            {
            ejecutar_confirmar_tipo_producto(codigo_ff, codigo_tipo);
            });
        });
    }

// SI del dialogo anterior: graba el tipo en la cabecera y en las lineas.
function ejecutar_confirmar_tipo_producto(codigo_ff, codigo_tipo)
    {
    var url = "funciones_ajax.php?funcion=confirmar_tipo_producto_dsft"
        + "&parametro1=" + codigo_ff
        + "&parametro2=" + codigo_tipo;
    $.get(url, function(data)
        {
        if(data == "OK")
            {
            messageBox("Tipo de producto confirmado");
            // Cambiar el boton a "Cambiar" verde y activar el basurero.
            var btn = $("#id_btn_tipo_" + codigo_ff);
            btn.text("Cambiar");
            btn.css("background", "#2e7d32");
            pintar_quitar_confirmado("tipo", codigo_ff, true);
            // Recargar el grid: el detalle ahora muestra el nuevo PROD en cada linea.
            var url2 = "funciones_ajax.php?funcion=render_grid_factura_dsft"
                + "&parametro1=" + codigo_ff;
            $.get(url2, function(data2)
                {
                $("#id_grid_factura_" + codigo_ff).html(data2);
                });
            // La P del listado.
            actualizar_pendientes_consolidado(global_codigo_seleccionado);
            }
        else
            {
            messageBox(escapar_html_dsft(data));
            }
        });
    }

// ===== Quitar la finca o el tipo de producto confirmados =====
// Basurero junto a cada boton Confirmar/Cambiar de la cabecera de la tarjeta.
// Activo solo si hay algo confirmado. Despues de quitar, la cabecera vuelve a
// mostrar el boton rojo "Confirmar" con la sugerencia del auto-match (como una
// factura recien leida) y cambia la F o la P de la fila del listado.

// Pinta el basurero activo o gris, igual que render_quitar_confirmado_dsft()
// en el servidor. que: "finca" o "tipo".
function pintar_quitar_confirmado(que, codigo_ff, activo)
    {
    var basurero = $("#id_quitar_" + que + "_" + codigo_ff);
    if(basurero.length == 0)
        return;
    if(activo)
        {
        basurero.attr("onclick", ((que == "finca") ? "quitar_finca_factura(" : "quitar_tipo_producto(") + codigo_ff + ");");
        basurero.attr("title", (que == "finca") ? "Quitar finca confirmada" : "Quitar tipo de producto");
        basurero.css({ "cursor": "pointer", "color": "#c62828" });
        }
    else
        {
        basurero.removeAttr("onclick");
        basurero.attr("title", (que == "finca") ? "No hay finca confirmada" : "No hay tipo de producto confirmado");
        basurero.css({ "cursor": "default", "color": "#bdbdbd" });
        }
    }

// Deja la cabecera como recien leida: el select con la sugerencia del
// auto-match, el boton rojo "Confirmar" y el basurero gris.
function cabecera_sin_confirmar(que, codigo_ff, codigo_sugerido)
    {
    $("#id_select_" + que + "_" + codigo_ff).val(String(codigo_sugerido)).trigger("change");
    var boton = $("#id_btn_" + que + "_" + codigo_ff);
    boton.text("Confirmar");
    boton.css("background", "#88010e");
    pintar_quitar_confirmado(que, codigo_ff, false);
    }

// Pregunta SI / NO y, si se confirma, ejecuta la accion recibida.
function confirmar_si_no_factura(texto, accion_si)
    {
    $("#id_dialog_confirma_factura").html(texto);
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 430,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "SI",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    accion_si();
                    }
                },
                {
                text: "NO",
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }

function quitar_finca_factura(codigo_ff)
    {
    confirmar_si_no_factura("<p>¿Quitar la finca confirmada de esta factura?</p>", function()
        {
        $("#id_espera").show();
        var url = "funciones_ajax.php?funcion=quitar_finca_factura_dsft"
            + "&parametro1=" + codigo_ff;
        $.get(url, function(data)
            {
            $("#id_espera").hide();
            var partes = data.split("|");
            if(partes[0] != "OK")
                {
                // El servidor ya manda "ERROR: ...": sin otro "Error: " delante.
                messageBox(data);
                return;
                }
            cabecera_sin_confirmar("finca", codigo_ff, parseInt(partes[1]) || 0);
            // OK|<codigo>|<motivo>: solo los dos primeros "|" separan; el
            // motivo puede traer "|" en el nombre de una finca.
            titulo_finca_sugerida(codigo_ff, partes.slice(2).join("|"));
            aviso_breve("Finca quitada", $("#id_btn_finca_" + codigo_ff)[0]);
            // La F del listado.
            actualizar_pendientes_consolidado(global_codigo_seleccionado);
            });
        });
    }

// Motivo de la finca sugerida ("Sugerida por ...", #075) en el title del
// selector de finca despues de quitar la confirmada. Select2 muestra el title
// de la opcion elegida, pero esa opcion pudo no tenerlo (al cargar, la factura
// tenia la finca confirmada y no se calculo la sugerida): se pone directo en
// el texto elegido de Select2. Si se elige otra finca, Select2 lo reemplaza.
function titulo_finca_sugerida(codigo_ff, motivo)
    {
    if(motivo == "")
        return;
    $("#id_select_finca_" + codigo_ff).next(".select2-container").find(".select2-selection__rendered").attr("title", motivo);
    }

// El texto del SI / NO lo arma el servidor: dice cuantas lineas pierden el tipo.
function quitar_tipo_producto(codigo_ff)
    {
    var url = "funciones_ajax.php?funcion=render_confirma_quitar_tipo_dsft"
        + "&parametro1=" + codigo_ff;
    $.get(url, function(texto)
        {
        confirmar_si_no_factura(texto, function()
            {
            $("#id_espera").show();
            var url_quitar = "funciones_ajax.php?funcion=quitar_tipo_producto_factura_dsft"
                + "&parametro1=" + codigo_ff;
            $.get(url_quitar, function(data)
                {
                $("#id_espera").hide();
                var partes = data.split("|");
                if(partes[0] != "OK")
                    {
                    // El servidor ya manda "ERROR: ...": sin otro "Error: " delante.
                    messageBox(data);
                    return;
                    }
                cabecera_sin_confirmar("tipo", codigo_ff, parseInt(partes[1]) || 0);
                aviso_breve("Tipo de producto quitado", $("#id_btn_tipo_" + codigo_ff)[0]);
                // Las lineas quedaron sin tipo: se redibuja el grid, que ademas
                // refresca la P del listado.
                recargar_grid_factura_por_codigo(codigo_ff);
                });
            });
        });
    }

// Mini-menu flotante (Excel / PDF) anclado al icono puzzle del listado.
function toggle_menu_formato(el, codigo)
    {
    var menu = $("#id_menu_formato");
    // Si ya esta visible para este codigo, cerrarlo.
    if(menu.is(":visible") && menu.data("codigo") == codigo)
        {
        menu.hide();
        return;
        }
    // Posicionar debajo del icono.
    var offset = $(el).offset();
    menu.css(
        {
        top: offset.top + 20,
        left: offset.left - 10,
        position: "absolute"
        });
    menu.data("codigo", codigo);
    // Asignar acciones a cada opcion.
    $("#id_menu_excel").attr("onclick",
        "descargar_consolidado(" + codigo + ", 'xlsx'); $('#id_menu_formato').hide();");
    $("#id_menu_pdf").attr("onclick",
        "descargar_consolidado(" + codigo + ", 'pdf'); $('#id_menu_formato').hide();");
    menu.show();
    }

// Cerrar el menu si se hace click fuera de el, del icono puzzle o del bus de
// PACKING POR GUIA (clase icono_packing), que lo abren.
$(document).on("click", function(e)
    {
    if(!$(e.target).closest("#id_menu_formato, .icon-puzzle, .icono_packing").length)
        $("#id_menu_formato").hide();
    });

// Abre el endpoint de descarga en pestana nueva con el formato elegido.
function descargar_consolidado(codigo_consolidado, formato)
    {
    window.open("funciones_ajax.php?funcion=generar_consolidado_dsft"
        + "&parametro1=" + codigo_consolidado
        + "&parametro2=" + formato, "_blank");
    }

// ===== PACKING POR GUIA (seccion al pie de los datos del consolidado) =====
// Una fila por guia del consolidado con sus cajas; la arma
// render_packing_guias_dsft() (funciones_v2.php). Se ve solo con un
// consolidado abierto y grabado: global_codigo_seleccionado > 0 (uno nuevo
// sin grabar tiene 0).
// Siempre al dia: todo lo que cambia las guias o sus cajas termina en
// cargar_detalle_consolidado() (abrir, ACTUALIZAR, dialogo GUIAS, asignar o
// quitar guias a todo el consolidado, transferir, quitar o crear facturas) o
// en recargar_grid_factura_por_codigo() (asignar o quitar guias a una caja o
// a una factura, borrar o agregar cajas y lineas, regenerar), y las dos
// llaman aca. boton_nuevo() la oculta, tambien despues de GRABAR, que limpia
// el formulario.
// Muestra siempre el consolidado ABIERTO (global_codigo_seleccionado), no el
// codigo con que se llamo a la recarga del detalle.
function cargar_packing_guias()
    {
    var seccion            = $("#id_seccion_packing_guias");
    var codigo_consolidado = parseInt(global_codigo_seleccionado);
    if(!(codigo_consolidado > 0))
        {
        seccion.hide().html("").attr("data-codigo", "0");
        return;
        }
    // Si es otro consolidado, no dejar a la vista las guias del anterior
    // mientras llega la respuesta.
    if(seccion.attr("data-codigo") != String(codigo_consolidado))
        seccion.hide().html("");
    var url = "funciones_ajax.php?funcion=render_packing_guias_dsft"
        + "&parametro1=" + codigo_consolidado;
    $.get(url, function(data)
        {
        // Llego tarde: mientras viajaba se abrio otro consolidado o se limpio
        // el formulario.
        if(codigo_consolidado != parseInt(global_codigo_seleccionado))
            return;
        if($.trim(data) == "")
            {
            seccion.hide().html("").attr("data-codigo", "0");
            return;
            }
        seccion.html(data).attr("data-codigo", codigo_consolidado).show();
        });
    }

// Clic en el bus de una guia: el mismo menu de formato (Excel / PDF) que el
// icono "Generar consolidado" del listado (id_menu_formato). La clave del menu
// lleva el prefijo "packing_" para no confundirse con el codigo de un
// consolidado. El bus esta en el borde derecho del panel: si el menu no entra
// en la ventana, se corre a la izquierda.
function toggle_menu_packing(elemento, codigo_consolidado, codigo_guia)
    {
    var menu  = $("#id_menu_formato");
    var clave = "packing_" + codigo_guia;
    if(menu.is(":visible") && menu.data("codigo") == clave)
        {
        menu.hide();
        return;
        }
    menu.data("codigo", clave);
    $("#id_menu_excel").attr("onclick",
        "generar_packing_guia(" + codigo_consolidado + ", " + codigo_guia + ", 'xlsx'); $('#id_menu_formato').hide();");
    $("#id_menu_pdf").attr("onclick",
        "generar_packing_guia(" + codigo_consolidado + ", " + codigo_guia + ", 'pdf'); $('#id_menu_formato').hide();");
    // Se muestra antes de ubicarlo para poder medir su ancho.
    menu.show();
    var posicion  = $(elemento).offset();
    var izquierda = posicion.left - 10;
    var maximo    = $(window).scrollLeft() + $(window).width() - menu.outerWidth() - 8;
    if(izquierda > maximo)
        izquierda = maximo;
    menu.css(
        {
        top: posicion.top + 20,
        left: izquierda,
        position: "absolute"
        });
    }

// Opcion Excel o PDF del menu del bus (#071). Primero el SI / NO con los numeros
// al dia, que se piden al servidor al hacer clic: cajas de ESTE consolidado con
// ESA guia y lo que tengan pendiente (lineas sin tipo de producto, que salen en
// OTRO, y cajas sin entregar a la carguera). Con SI se genera. Si se eligio
// PDF, la pestana donde se va a ver se abre en ese mismo clic de SI: abierta
// despues de esperar la generacion, el navegador la bloquearia.
function generar_packing_guia(codigo_consolidado, codigo_guia, formato)
    {
    var bus = $("#id_bus_packing_" + codigo_guia)[0];
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=resumen_packing_guia_dsft"
        + "&parametro1=" + codigo_consolidado
        + "&parametro2=" + codigo_guia;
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
        if(!datos)
            {
            messageBox("No se pudo preparar el packing");
            return;
            }
        if(datos.ERROR)
            {
            messageBox(datos.ERROR);
            return;
            }
        // La seccion pudo quedar vieja: si la guia ya no tiene cajas, no se
        // pregunta nada y se redibuja.
        if(datos.CAJAS == 0)
            {
            aviso_breve("Esta guía no tiene cajas", bus);
            cargar_packing_guias();
            return;
            }

        var numero = $("<span>").text(datos.NUMEROGUIA).html();
        var texto  = "<p>¿Generar el packing de la guía <strong>" + numero + "</strong> ("
            + ((datos.CAJAS == 1) ? "1 caja" : datos.CAJAS + " cajas") + ")?</p>";
        var avisos = [];
        if(datos.LINEASSINTIPO == 1)
            avisos.push("1 línea sin tipo de producto (saldrá en OTRO)");
        else if(datos.LINEASSINTIPO > 1)
            avisos.push(datos.LINEASSINTIPO + " líneas sin tipo de producto (saldrán en OTRO)");
        if(datos.SINENTREGAR == 1)
            avisos.push("1 caja sin entregar a la carguera");
        else if(datos.SINENTREGAR > 1)
            avisos.push(datos.SINENTREGAR + " cajas sin entregar a la carguera");
        if(avisos.length > 0)
            texto += "<p style='color:#88010e;'><strong>Atención:</strong> " + avisos.join(" y ") + ".</p>";

        $("#id_dialog_confirma_factura").html(texto);
        $("#id_dialog_confirma_factura").dialog(
            {
            modal: true,
            width: 430,
            dialogClass: 'myTitleClass',
            buttons:
                [
                    {
                    text: "SI",
                    class: 'cancelButton',
                    click: function()
                        {
                        var pestana = null;
                        if(formato == "pdf")
                            pestana = abrir_pestana_espera_packing();
                        $(this).dialog("close");
                        ejecutar_packing_guia(codigo_consolidado, codigo_guia, formato, pestana);
                        }
                    },
                    {
                    text: "NO",
                    click: function() { $(this).dialog("close"); }
                    }
                ]
            });
        });
    }

// Genera el packing en el servidor (Excel + PDF por Google Drive, guardados en
// packing_guia) y despues entrega el formato elegido: el Excel con una
// descarga; el PDF, en la pestana que se abrio en el clic de SI (pestana),
// que mientras tanto dice "Generando packing…". Si algo falla, esa pestana se
// cierra y se avisa en la consola. Si el PDF no se pudo generar, el Excel
// queda guardado igual y se avisa. Al final se redibuja la seccion: ULTIMO
// PACKING muestra el nuevo.
function ejecutar_packing_guia(codigo_consolidado, codigo_guia, formato, pestana)
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=generar_packing_guia_dsft"
        + "&parametro1=" + codigo_consolidado
        + "&parametro2=" + codigo_guia;
    var obj_ajax = $.get(url, function(data)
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
        cargar_packing_guias();
        if(!datos || datos.ERROR)
            {
            cerrar_pestana_packing(pestana);
            messageBox(datos ? datos.ERROR : "No se pudo generar el packing");
            return;
            }
        var bus = $("#id_bus_packing_" + codigo_guia)[0];
        if(datos.PDF != 1)
            {
            if(formato == "pdf")
                {
                cerrar_pestana_packing(pestana);
                messageBox("El packing se generó, pero no se pudo convertir a PDF. Quedó guardado el Excel: puede descargarlo desde ÚLTIMO PACKING.");
                return;
                }
            descargar_packing_guia(datos.CODIGO, formato, bus);
            messageBox("Se descargó el Excel del packing. No se pudo convertir a PDF: quedó guardado solo el Excel.");
            return;
            }
        if(formato == "pdf")
            {
            // El navegador no dejo abrir la pestana: el PDF quedo guardado y se
            // abre desde ULTIMO PACKING. Si la cerro la usuaria mientras
            // esperaba, solo se avisa que se genero.
            if(!pestana)
                {
                messageBox("El packing se generó, pero el navegador no dejó abrir la pestaña del PDF. Puede abrirlo desde ÚLTIMO PACKING.");
                return;
                }
            if(!pestana.closed)
                pestana.location.href = url_packing_guia(datos.CODIGO, "pdf");
            aviso_breve("Packing generado", bus);
            return;
            }
        descargar_packing_guia(datos.CODIGO, formato, bus);
        aviso_breve("Packing generado", bus);
        });
    // Sin respuesta util del servidor: no dejar la pestana esperando. Con 401
    // (sesion vencida) avisa el manejador global de js_sesion_dsft.js.
    obj_ajax.fail(function(jqxhr)
        {
        $("#id_espera").hide();
        cerrar_pestana_packing(pestana);
        if(jqxhr.status != 401)
            messageBox("No se pudo generar el packing");
        });
    }

// Pestana para ver el PDF del packing que se esta generando: se abre en blanco
// con el texto "Generando packing…" y ejecutar_packing_guia la lleva al PDF
// cuando esta listo. Devuelve la pestana, o null si el navegador no la dejo
// abrir.
function abrir_pestana_espera_packing()
    {
    var pestana = window.open("", "_blank");
    if(!pestana)
        return null;
    try
        {
        pestana.document.write('<!DOCTYPE html><html><head><meta charset="utf-8">'
            + '<title>Generando packing…</title></head>'
            + '<body style="margin: 0; background-color: #ededed; font-family: Arial, sans-serif;">'
            + '<p style="margin-top: 80px; text-align: center; font-size: 16px; font-weight: bold; color: #88010e;">Generando packing…</p>'
            + '</body></html>');
        pestana.document.close();
        }
    catch(e)
        {
        // Sin el texto la pestana igual sirve: solo queda en blanco.
        }
    return pestana;
    }

// Cierra la pestana de espera del PDF, si se abrio y sigue abierta.
function cerrar_pestana_packing(pestana)
    {
    if(pestana && !pestana.closed)
        pestana.close();
    }

// URL de un archivo guardado de un packing. El servidor manda el PDF para
// verlo en el navegador y el Excel como adjunto, que se descarga.
function url_packing_guia(codigo_packing, formato)
    {
    return "funciones_ajax.php?funcion=descargar_packing_guia_dsft"
        + "&parametro1=" + codigo_packing
        + "&parametro2=" + formato;
    }

// ===== Envio del packing por correo (#082, #084) =====
// Sobre de ULTIMO PACKING (celda_ultimo_packing_dsft, con el codigo en
// data-codigo): SI / NO con el correo (uno solo, al cliente, a la marcacion y
// al truck, con de donde sale cada direccion) y el aviso de modo prueba; SI
// envia el PDF guardado. Mientras envia, no se puede volver a apretar.
var global_enviando_correo_packing = false;
var global_packing_a_enviar        = 0;

function html_envio_correo_packing(datos)
    {
    var html = "";
    // #107 (3): si el peso de la guia cambio despues de generar este packing, va
    // arriba y en rojo, como las alertas del invoice (el dato lo decide el
    // servidor: AVISOPESO). Con esta alerta el boton es ENVIAR CON ALERTAS.
    // #108 (2.3): y si cambiaron las cajas (AVISOCAJAS), en el mismo recuadro.
    if(datos.AVISOPESO || datos.AVISOCAJAS)
        {
        html += '<div class="bloque_alertas_packing" id="id_aviso_peso_correo" style="margin: 0 0 8px; padding: 6px 10px; border: 1px solid #ef9a9a; background: #ffebee; color: #c62828; font-size: 12px;">';
        html += '<strong>ALERTAS DEL PACKING</strong><ul style="margin: 4px 0 0 18px; padding: 0;">';
        if(datos.AVISOPESO)
            html += '<li>' + escapar_html_dsft(datos.AVISOPESO) + '</li>';
        if(datos.AVISOCAJAS)
            html += '<li>' + escapar_html_dsft(datos.AVISOCAJAS) + '</li>';
        html += '</ul></div>';
        }
    if(parseInt(datos.MODOPRUEBA) == 1)
        html += '<p style="margin: 0 0 8px; color: #e65100; font-weight: bold;">MODO PRUEBA: se enviará solo a ' + escapar_html_dsft(datos.CORREOPRUEBA) + '</p>';
    html += '<p style="margin: 0 0 6px;">' + (datos.CORREOS.length == 1 ? "Un correo:" : datos.CORREOS.length + " correos aparte:") + '</p>';
    for(var i=1; i<=datos.CORREOS.length; i++)
        {
        var correo = datos.CORREOS[i-1];
        html += '<p style="margin: 0 0 6px; padding-left: 10px;"><strong>' + escapar_html_dsft(correo.ETIQUETA) + ':</strong> ' + escapar_html_dsft(correo.DESTINATARIOS.join(", ")) + '</p>';
        // #084: de donde sale cada direccion (cliente, marcacion y truck).
        var origenes = correo.ORIGENES || [];
        for(var o=1; o<=origenes.length; o++)
            html += '<p style="margin: 0 0 3px; padding-left: 20px; color: #666; font-size: 12px;">' + escapar_html_dsft(origenes[o-1].ETIQUETA) + ': ' + escapar_html_dsft(origenes[o-1].CORREOS.join(", ")) + '</p>';
        if(correo.DESCARTADOS.length > 0)
            html += '<p style="margin: 0 0 6px; padding-left: 10px; color: #c62828; font-size: 12px;">No son correos válidos y no se usan: ' + escapar_html_dsft(correo.DESCARTADOS.join(", ")) + '</p>';
        }
    for(var i=1; i<=datos.NOTAS.length; i++)
        {
        html += '<p style="margin: 0 0 6px; color: #8a4b00; font-size: 12px;">' + escapar_html_dsft(datos.NOTAS[i-1]) + '.</p>';
        }
    html += '<p style="margin: 0 0 6px;"><strong>Asunto:</strong> ' + escapar_html_dsft(datos.ASUNTO) + '</p>';
    // #105 (parte 1): por que el asunto lleva "CORRECT / ".
    if(parseInt(datos.CORRECCION) == 1)
        html += '<p id="id_nota_correccion_correo" style="margin: -4px 0 6px; color: #8a4b00; font-size: 12px;">Sale como corrección: el packing de esta guía cambió desde el envío del ' + escapar_html_dsft(datos.ENVIOANTERIOR || "") + '.</p>';
    // #098: todos los adjuntos (el Excel del packing y los documentos de la
    // guia) con su tamano y el total; y el aviso si el peso cambio.
    if(datos.ADJUNTOS && datos.ADJUNTOS.length > 0)
        {
        html += '<p style="margin: 0 0 2px;"><strong>Adjuntos (' + datos.ADJUNTOS.length + '):</strong></p><ul id="id_lista_adjuntos_packing" style="margin: 0 0 4px 18px; padding: 0;">';
        for(var a=1; a<=datos.ADJUNTOS.length; a++)
            html += '<li>' + escapar_html_dsft(datos.ADJUNTOS[a-1].NOMBRE) + ' <span style="color: #777;">(' + escapar_html_dsft(datos.ADJUNTOS[a-1].TAMANO) + ')</span></li>';
        html += '</ul><p id="id_total_adjuntos_packing" style="margin: 0 0 10px; font-size: 12px; color: #555;">Total: ' + escapar_html_dsft(datos.TOTALADJUNTOS) + '</p>';
        }
    else
        html += '<p style="margin: 0 0 10px;"><strong>Archivo:</strong> ' + escapar_html_dsft(datos.ARCHIVO) + '</p>';
    html += '<p style="margin: 0;">¿Enviar el packing por correo?</p>';
    return html;
    }

// ===== #098 (14.1): peso de la guia, editable con un clic =====
// Mismas reglas de la grilla: campo de texto, coma o punto decimal, Enter
// graba, Escape cancela, vacio = sin peso. Al grabar se redibuja la seccion
// (el aviso "peso cambiado" lo decide el servidor).
var global_peso_guia_editando = false;
var global_peso_guia_cerrando = false;

function editar_peso_guia(celda)
    {
    celda = $(celda);
    if(global_peso_guia_editando || celda.find("input").length > 0)
        return;
    global_peso_guia_editando = true;
    var anterior = celda.attr("data-peso") || "";
    var entrada  = $('<input type="text" class="input_peso_guia" inputmode="decimal" maxlength="14" autocomplete="off" style="width: 60px; font-size: 12px; text-align: right; padding: 1px 3px;" />');
    entrada.val(anterior);
    celda.html("").append(entrada);
    entrada.trigger("focus").trigger("select");
    }

function cerrar_peso_guia(celda, grabar)
    {
    celda = $(celda);
    var entrada = celda.find("input.input_peso_guia");
    // Al quitar el campo, el navegador dispara su "blur" y volveria a entrar
    // aqui para grabar (tambien despues de un Escape): se cierra una sola vez.
    // La marca va en una variable (jQuery borra los datos del campo antes de
    // quitarlo).
    if(entrada.length == 0 || global_peso_guia_cerrando)
        return;
    global_peso_guia_cerrando = true;
    var anterior = celda.attr("data-peso") || "";
    var valor    = $.trim(entrada.val());
    global_peso_guia_editando = false;
    if(!grabar || valor == anterior)
        {
        celda.html(anterior == "" ? "" : escapar_html_dsft(formato_numero_dsft(anterior, 2)));
        global_peso_guia_cerrando = false;
        return;
        }
    celda.html('<span style="color: #999;">…</span>');
    global_peso_guia_cerrando = false;
    var obj_ajax = $.post("funciones_ajax.php?funcion=grabar_peso_guia_dsft",
        {consolidado: celda.attr("data-consolidado"), guia: celda.attr("data-guia"), peso: valor}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = {OK: 0, MENSAJE: "No se pudo grabar el peso"};
            }
        if(parseInt(datos.OK) != 1)
            messageBox(escapar_html_dsft(datos.MENSAJE || "No se pudo grabar el peso"));
        cargar_packing_guias();
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo grabar el peso");
        cargar_packing_guias();
        });
    }

// ===== #098 (14): documentos de la guia =====
var global_documentos_guia = {CONSOLIDADO: 0, GUIA: 0, NUMERO: ""};
var global_documento_quitar = 0;

function abrir_documentos_guia(codigo_consolidado, codigo_guia, numero)
    {
    global_documentos_guia = {CONSOLIDADO: parseInt(codigo_consolidado), GUIA: parseInt(codigo_guia), NUMERO: String(numero || "")};
    $("#id_dialog_documentos_guia").dialog("option", "title", "Documentos de la guía " + global_documentos_guia.NUMERO);
    $("#id_resultado_documentos_guia").html("");
    $("#id_lista_documentos_guia").html('<div style="color: #888; padding: 8px 0;">Cargando…</div>');
    $("#id_dialog_documentos_guia").dialog("open");
    cargar_documentos_guia();
    }

function cargar_documentos_guia()
    {
    var pedido = global_documentos_guia;
    var url = "funciones_ajax.php?funcion=lista_documentos_guia_dsft&parametro1=" + pedido.CONSOLIDADO + "&parametro2=" + pedido.GUIA;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        if(pedido.GUIA != global_documentos_guia.GUIA || pedido.CONSOLIDADO != global_documentos_guia.CONSOLIDADO)
            return;
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = {ERROR: "No se pudieron leer los documentos de la guía"};
            }
        if(datos.ERROR)
            {
            $("#id_lista_documentos_guia").html('<div style="color: #c62828; padding: 8px 0;">' + escapar_html_dsft(datos.ERROR) + '</div>');
            return;
            }
        var html = "";
        if(datos.DOCUMENTOS.length == 0)
            html = '<div class="sin_documentos_guia" style="color: #888; padding: 8px 0;">Esta guía todavía no tiene documentos.</div>';
        else
            {
            html += '<table class="tabla_documentos_guia" style="width: 100%; border-collapse: collapse; font-size: 12px;">';
            html += '<tr style="background: #970202; color: #fff;"><th style="padding: 3px 6px; text-align: left;">DOCUMENTO</th><th style="padding: 3px 6px; text-align: right; width: 70px;">TAMAÑO</th><th style="padding: 3px 6px; text-align: left; width: 170px;">SUBIDO</th><th style="padding: 3px 6px; width: 50px;">OPC</th></tr>';
            for(var i=1; i<=datos.DOCUMENTOS.length; i++)
                {
                var documento = datos.DOCUMENTOS[i-1];
                html += '<tr data-documento="' + parseInt(documento.CODIGO) + '" style="background: ' + (i % 2 == 1 ? '#fff' : '#f9f9f9') + ';">';
                html += '<td style="padding: 3px 6px; border: 1px solid #ddd; word-break: break-all;">' + escapar_html_dsft(documento.NOMBRE) + '</td>';
                html += '<td style="padding: 3px 6px; border: 1px solid #ddd; text-align: right; white-space: nowrap;">' + escapar_html_dsft(documento.TAMANO) + '</td>';
                html += '<td style="padding: 3px 6px; border: 1px solid #ddd; white-space: nowrap;">' + escapar_html_dsft(documento.FECHA) + ' &middot; ' + escapar_html_dsft(documento.USUARIO || "—") + '</td>';
                html += '<td style="padding: 3px 6px; border: 1px solid #ddd; text-align: center; white-space: nowrap;">'
                    + '<a class="ver_documento_guia" href="ver_adjunto.php?documento=' + parseInt(documento.CODIGO) + '" target="_blank" style="color: #1565c0; margin-right: 6px;" title="Ver o descargar el documento"><i class="icon-eye"></i></a>'
                    + '<a class="quitar_documento_guia" data-documento="' + parseInt(documento.CODIGO) + '" style="cursor: pointer; color: #c62828;" title="Quitar el documento de la guía"><i class="icon-remove"></i></a></td>';
                html += '</tr>';
                }
            html += '</table><div id="id_total_documentos_guia" style="text-align: right; font-size: 11px; color: #666; padding: 3px 0;">' + datos.DOCUMENTOS.length + (datos.DOCUMENTOS.length == 1 ? ' documento, ' : ' documentos, ') + escapar_html_dsft(datos.TOTAL) + '</div>';
            }
        $("#id_lista_documentos_guia").html(html);
        pintar_cantidad_documentos_guia(pedido.GUIA, datos.DOCUMENTOS.length);
        recentrar_dialogos_abiertos();
        });
    obj_ajax.error(function()
        {
        $("#id_lista_documentos_guia").html('<div style="color: #c62828; padding: 8px 0;">No se pudieron leer los documentos de la guía</div>');
        });
    }

// La cantidad junto al icon-copy de la guia, sin recargar la seccion.
function pintar_cantidad_documentos_guia(codigo_guia, cantidad)
    {
    var numero = $("#id_cantidad_documentos_" + parseInt(codigo_guia));
    numero.text(cantidad > 0 ? cantidad : "");
    numero.closest("a").css("color", cantidad > 0 ? "#1565c0" : "#777");
    }

// Sube los archivos elegidos (o soltados) a la guia del dialogo abierto.
function subir_documentos_guia(archivos)
    {
    if(!archivos || archivos.length == 0)
        return;
    var formulario = new FormData();
    formulario.append("consolidado", global_documentos_guia.CONSOLIDADO);
    formulario.append("guia", global_documentos_guia.GUIA);
    for(var i=1; i<=archivos.length; i++)
        formulario.append("documentos[]", archivos[i-1]);
    $("#id_resultado_documentos_guia").html('<span style="color: #555;">Subiendo ' + archivos.length + (archivos.length == 1 ? ' archivo…' : ' archivos…') + '</span>');
    var obj_ajax = $.ajax({url: "funciones_ajax.php?funcion=subir_documentos_guia_dsft", type: "POST", data: formulario, processData: false, contentType: false});
    obj_ajax.done(function(data)
        {
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = {ERROR: "No se pudieron subir los documentos"};
            }
        var html = "";
        if(datos.ERROR)
            html = '<span style="color: #c62828;">' + escapar_html_dsft(datos.ERROR) + '</span>';
        else
            {
            for(var r=1; r<=datos.RESULTADOS.length; r++)
                {
                var resultado = datos.RESULTADOS[r-1];
                html += '<div class="resultado_documento_guia" style="color: ' + (parseInt(resultado.OK) == 1 ? '#2e7d32' : '#c62828') + ';">' + escapar_html_dsft(resultado.NOMBRE) + ': ' + escapar_html_dsft(resultado.MENSAJE) + '</div>';
                }
            }
        $("#id_resultado_documentos_guia").html(html);
        $("#id_archivos_documentos_guia").val("");
        cargar_documentos_guia();
        });
    obj_ajax.fail(function()
        {
        $("#id_resultado_documentos_guia").html('<span style="color: #c62828;">No se pudieron subir los documentos</span>');
        $("#id_archivos_documentos_guia").val("");
        });
    }

function quitar_documento_guia()
    {
    var codigo = global_documento_quitar;
    if(!(codigo > 0))
        return;
    var obj_ajax = $.post("funciones_ajax.php?funcion=quitar_documento_guia_dsft", {codigo: codigo}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = {ERROR: "No se pudo quitar el documento"};
            }
        if(datos.ERROR)
            messageBox(escapar_html_dsft(datos.ERROR));
        $("#id_resultado_documentos_guia").html("");
        cargar_documentos_guia();
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo quitar el documento");
        });
    }

function preparar_envio_packing(codigo_packing)
    {
    if(global_enviando_correo_packing)
        return;
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=preparar_envio_packing_dsft&parametro1=" + parseInt(codigo_packing);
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
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        global_packing_a_enviar = parseInt(codigo_packing);
        // #107 (3): con la alerta del peso hay que pulsar ENVIAR CON ALERTAS a
        // proposito; sin ella, el SI / NO de siempre.
        var botones_packing = (datos.AVISOPESO || datos.AVISOCAJAS)
            ? [
              {text: "ENVIAR CON ALERTAS", class: 'cancelButton', click: function() { $(this).dialog("close"); enviar_packing_correo(); }},
              {text: "CANCELAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
              ]
            : [
              {text: "SI", class: 'cancelButton', click: function() { $(this).dialog("close"); enviar_packing_correo(); }},
              {text: "NO", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
              ];
        $("#id_dialog_correo_packing").html(html_envio_correo_packing(datos)).dialog("option", "buttons", botones_packing).dialog("open");
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo preparar el envío");
        });
    }

function enviar_packing_correo()
    {
    var codigo_packing = global_packing_a_enviar;
    if(global_enviando_correo_packing || !(codigo_packing > 0))
        return;
    global_enviando_correo_packing = true;
    var sobre = $("#id_seccion_packing_guias .enviar_packing_correo[data-codigo=" + codigo_packing + "]");
    sobre.css({"opacity": "0.4", "cursor": "wait"});
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=enviar_packing_correo_dsft", {codigo: codigo_packing}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        global_enviando_correo_packing = false;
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
        if(datos.ERROR)
            {
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        if(datos.TITULO)
            $("#id_seccion_packing_guias .enviar_packing_correo[data-codigo=" + codigo_packing + "]").attr("title", datos.TITULO);
        var todos_bien = true;
        var texto = "";
        for(var i=1; i<=datos.RESULTADOS.length; i++)
            {
            var r = datos.RESULTADOS[i-1];
            if(parseInt(r.OK) != 1)
                todos_bien = false;
            texto += '<p style="margin: 0 0 6px; color: ' + (parseInt(r.OK) == 1 ? '#2e7d32' : '#c62828') + ';"><strong>' + escapar_html_dsft(r.ETIQUETA) + ':</strong> ' + escapar_html_dsft(r.MENSAJE) + '</p>';
            }
        if(todos_bien)
            aviso_breve(datos.RESULTADOS.length == 1 ? "Packing enviado" : "Packing enviado (" + datos.RESULTADOS.length + " correos)", sobre[0]);
        else
            messageBox(texto);
        });
    obj_ajax.error(function()
        {
        global_enviando_correo_packing = false;
        sobre.css({"opacity": "", "cursor": "pointer"});
        messageBox("No se pudo enviar el correo");
        });
    }

// Descarga del Excel de un packing guardado: icono de Excel de ULTIMO PACKING
// (lo dibuja celda_ultimo_packing_dsft; el de PDF es un enlace que abre una
// pestana nueva) y entrega despues de generar en Excel. Va por un iframe
// oculto: el servidor manda el archivo como adjunto y la pagina no se mueve.
// El parametro extra evita que el navegador reuse una descarga anterior.
function descargar_packing_guia(codigo_packing, formato, elemento)
    {
    var marco = $("#id_marco_descargas");
    if(marco.length == 0)
        marco = $('<iframe id="id_marco_descargas" style="display: none;"></iframe>').appendTo("body");
    marco.attr("src", url_packing_guia(codigo_packing, formato)
        + "&t=" + (new Date()).getTime());
    }

// ===== FACTURA CLIENTE (INVOICE) =====
// Un solo invoice por consolidado (#083). Si no hay, se crea y se abre en otra
// pestana. Si ya hay, el dialogo lo muestra (sin CREAR NUEVO) para abrirlo o
// borrarlo. Si un consolidado viejo tiene varios, salen todos con una nota: no
// se transmite al balance hasta que quede uno. Un invoice transmitido al
// balance no se borra: su basurero sale gris, con el aviso en el title. Los
// iconos llevan el codigo en data-* y los maneja un clic delegado (en
// document.ready), sin textos dentro de onclick.
function abrir_factura_cliente(codigo_consolidado)
    {
    codigo_consolidado = parseInt(codigo_consolidado);
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=verifica_factura_cliente_dsft&parametro1=" + codigo_consolidado;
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
            datos = null;
            }
        if(!datos)
            {
            messageBox("No se pudo leer el invoice del consolidado");
            return;
            }
        if(datos.EXISTE != "SI")
            {
            // No existe: se crea sin preguntar. Si mientras tanto otra persona
            // lo creo, el servidor no crea otro: devuelve ese y se abre.
            crear_invoice_nuevo(codigo_consolidado);
            return;
            }
        var invoices = datos.INVOICES;
        var total    = Object.keys(invoices).length;
        var html = "";
        if(total > 1)
            html += '<p style="margin:0 0 8px; color:#b26a00; font-size:12px;">Este consolidado tiene ' + total + ' invoices: debe quedar uno para transmitirlo al balance. Borre los que sobran.</p>';
        html += '<table style="width:100%; font-size:12px; border-collapse:collapse; margin-bottom:12px;">';
        html += '<tr style="background:#970202; color:#fff;">';
        html += '<th style="padding:4px 8px; text-align:center;">INVOICE</th>';
        html += '<th style="padding:4px 8px; text-align:center;">FECHA</th>';
        html += '<th style="padding:4px 8px; text-align:center;">OPC</th>';
        html += '</tr>';
        for(var i=1; i<=total; i++)
            {
            var inv = invoices[i];
            var num_display = (inv.NUMEROINVOICE != "") ? inv.NUMEROINVOICE : String(inv.CODIGO);
            // Usuario creador junto al numero (ej: "900012 - HDIENER"). Vacio si no hay.
            var usuario_display = (inv.USERNAME && inv.USERNAME != "") ? (" - " + inv.USERNAME) : "";
            // Fecha (solo la parte de fecha) + hora HH:MM:SS tomada de FECHAREGISTRO (datetime).
            var fecha_raw  = (inv.FECHAINVOICE != "" && inv.FECHAINVOICE != null) ? inv.FECHAINVOICE : inv.FECHAREGISTRO;
            var solo_fecha = (fecha_raw && fecha_raw.indexOf(" ") > -1) ? fecha_raw.split(" ")[0] : fecha_raw;
            var hora = "";
            if(inv.FECHAREGISTRO && inv.FECHAREGISTRO.indexOf(" ") > -1)
                {
                var hms = inv.FECHAREGISTRO.split(" ")[1].split(":");
                if(hms.length >= 3)
                    hora = hms[0] + ":" + hms[1] + ":" + hms[2];
                else if(hms.length == 2)
                    hora = hms[0] + ":" + hms[1];
                }
            var fecha_display = (solo_fecha || "") + (hora != "" ? " " + hora : "");
            var transmitido   = parseInt(inv.TRANSMITIDO) == 1;
            var bg = (i % 2 == 0) ? "#f9f9f9" : "#fff";
            html += '<tr style="background:' + bg + ';">';
            html += '<td style="padding:4px 8px; border-bottom:1px solid #eee; text-align:center;"><strong>' + escapar_html_dsft(num_display + usuario_display) + '</strong>';
            if(transmitido)
                html += ' <span class="etiqueta_balance" title="' + escapar_html_dsft(datos.AVISO) + '">EN BALANCE</span>';
            html += '</td>';
            html += '<td style="padding:4px 8px; border-bottom:1px solid #eee; text-align:center;">' + escapar_html_dsft(fecha_display) + '</td>';
            html += '<td style="padding:4px 8px; border-bottom:1px solid #eee; text-align:center;">';
            html += '<a class="abrir_invoice" data-codigo="' + parseInt(inv.CODIGO) + '" style="cursor:pointer; color:#2196F3; font-size:14px;" title="Abrir"><i class="icon-arrow-right-3"></i></a>';
            if(transmitido)
                html += '<span style="color:#ccc; font-size:14px; margin-left:8px;" title="' + escapar_html_dsft(datos.AVISO) + '"><i class="icon-remove"></i></span>';
            else
                html += '<a class="borrar_invoice" data-codigo="' + parseInt(inv.CODIGO) + '" data-consolidado="' + codigo_consolidado + '" style="cursor:pointer; color:#c62828; font-size:14px; margin-left:8px;" title="Borrar"><i class="icon-remove"></i></a>';
            html += '</td>';
            html += '</tr>';
            }
        html += '</table>';

        $("#id_dialog_invoice_cliente").html(html);
        $("#id_dialog_invoice_cliente").dialog(
            {
            modal: true,
            width: 450,
            title: (total > 1) ? "Invoices del consolidado" : "Invoice del consolidado",
            dialogClass: 'myTitleClass',
            buttons:
                [
                {
                text: "CANCELAR",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    }
                }
                ]
            });
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo leer el invoice del consolidado");
        });
    }

// Crea el invoice (o abre el que ya existe: el servidor no crea un segundo) y
// lo abre en otra pestana. El usuario lo toma el servidor de la sesion.
function crear_invoice_nuevo(codigo_consolidado)
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=crear_factura_cliente_nueva_dsft&parametro1=" + parseInt(codigo_consolidado);
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        var resp = data.trim();
        if(resp.indexOf("ERROR:") === 0)
            {
            messageBox(escapar_html_dsft(resp));
            return;
            }
        var codigo_nuevo = parseInt(resp);
        if(isNaN(codigo_nuevo) || codigo_nuevo <= 0)
            {
            messageBox("Error al crear el invoice. Respuesta del servidor: [" + escapar_html_dsft(resp) + "]");
            return;
            }
        // El icono de balance de la fila cambia (ya hay invoice).
        actualizar_pendientes_consolidado(codigo_consolidado);
        window.open("consola_factura_cliente.php?codigo=" + codigo_nuevo, "_blank");
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo crear el invoice");
        });
    }

// Confirmacion (dialog jQuery UI del sistema) para borrado FISICO de un invoice.
function confirmar_borrar_invoice(codigo, codigo_consolidado)
    {
    $("#id_dialog_confirma_factura").html("<p>&iquest;Desea borrar este invoice?</p>");
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 350,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "SI",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    borrar_invoice_fisico(codigo, codigo_consolidado);
                    }
                },
                {
                text: "NO",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    }
                }
            ]
        });
    }

// Borrado FISICO del invoice + recarga de la mini-lista. Si tras borrar no
// quedan invoices, NO reabrir el dialog (abrir_factura_cliente auto-crearia uno).
// Un invoice transmitido al balance no se borra: el servidor responde el aviso.
function borrar_invoice_fisico(codigo, codigo_consolidado)
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=eliminar_factura_cliente_fisico_dsft&parametro1=" + parseInt(codigo);
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        if(data.trim() != "OK")
            {
            messageBox("Error al borrar: " + escapar_html_dsft(data));
            return;
            }
        $("#id_dialog_invoice_cliente").dialog("close");
        // El icono de balance de la fila cambia (uno menos, o ninguno).
        actualizar_pendientes_consolidado(codigo_consolidado);
        // Verificar si quedan invoices para decidir si reabrir la mini-lista.
        var url_v = "funciones_ajax.php?funcion=verifica_factura_cliente_dsft&parametro1=" + parseInt(codigo_consolidado);
        $.get(url_v, function(data_v)
            {
            var datos_v = JSON.parse(data_v);
            if(datos_v.EXISTE == "SI")
                abrir_factura_cliente(codigo_consolidado);
            else
                messageBox("No quedan invoices para este consolidado.");
            });
        });
    }

// ===== BALANCE (#083, #084): transmitir el consolidado al balance =====
// El icono de calculadora de OPC (html_icono_balance_dsft) dice con su color
// como esta el consolidado: gris = algo impide transmitir (el title dice que;
// por ejemplo, una factura que no cuadra con su total), verde = listo, azul =
// todo transmitido y al dia, naranja = transmitido, pero hay algo nuevo sin
// transmitir o correcciones sin actualizar. El clic abre este dialogo: lo que
// se transmite (el invoice y cada factura, por el TOTAL de su cabecera), lo
// que se actualiza (antes -> ahora), las facturas que no cuadran, los correos
// (el invoice al cliente y el packing de cada guia al cliente y al truck) y
// lo que ya esta en el balance, con "Devolver del balance". El servidor
// vuelve a validar todo y toma el usuario de la sesion. Los enlaces de las
// filas llevan el codigo en data-* y los maneja un clic delegado
// (document.ready).
var global_balance_consolidado = 0;      // consolidado del dialogo abierto
var global_balance_ocupado     = false;  // transmitiendo o devolviendo: no se repite
var global_balance_movimiento  = 0;      // lo que se va a devolver (0 = todo)
var global_balance_diferencia  = null;   // #098: diferencia entre las fincas y el invoice ({CODIGO, DETALLE, HUELLA})

// Repinta el icono de una fila (si esta en pantalla) con {COLOR, TITULO}.
function pintar_icono_balance(codigo_consolidado, estado)
    {
    if(!estado || !estado.COLOR)
        return;
    $("#id_balance_consolidado_" + parseInt(codigo_consolidado))
        .css("color", estado.COLOR)
        .attr("title", estado.TITULO);
    }

// Lee la respuesta JSON del servidor; si no es JSON (sesion vencida, error),
// devuelve {ERROR: mensaje}.
function leer_json_balance(data, mensaje)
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

// 1234.5 -> "1234.50" (negativos con signo). #108: sin separador de miles,
// con formato_numero_dsft (js_comun_dsft.js).
function formato_monto_balance(valor)
    {
    return formato_numero_dsft(valor, 2);
    }

// Una factura que no cuadra, en palabras (sin HTML: se escapa al dibujarla).
function texto_no_cuadra_balance(factura)
    {
    var texto = "Factura " + (factura.NUMERO || factura.CODIGO) + " (" + factura.FINCA + "): líneas $" + formato_monto_balance(factura.SUBTOTAL);
    if(parseFloat(factura.CAJAS) != 0)
        texto += " + cajas $" + formato_monto_balance(factura.CAJAS) + " = $" + formato_monto_balance(factura.SUMA);
    if(parseInt(factura.SINTOTAL) == 1)
        texto += (factura.TOTALCABECERA === null) ? "; la cabecera no tiene TOTAL" : "; el TOTAL de la cabecera está en 0";
    else
        texto += "; el TOTAL es $" + formato_monto_balance(factura.TOTALCABECERA)
            + " (diferencia $" + formato_monto_balance(Math.abs(parseFloat(factura.DIFERENCIA))) + ")";
    if(factura.ENBALANCE !== null)
        texto += ". En el balance sigue con $" + formato_monto_balance(factura.ENBALANCE) + " hasta que cuadre";
    return texto;
    }

// El HTML del dialogo (datos de preparar_transmision_balance_dsft). Todo lo
// que viene de la base va escapado. mensaje: aviso verde arriba (despues de
// devolver), o "".
function html_balance_consolidado(datos, mensaje)
    {
    var estado      = datos.ESTADO;
    var consolidado = datos.CONSOLIDADO;
    var correo      = datos.CORREO;
    var html = '<div style="font-size:12px;">';
    if(mensaje)
        html += '<p style="margin:0 0 8px; color:#2e7d32; font-weight:bold;">' + escapar_html_dsft(mensaje) + '</p>';
    html += '<p style="margin:0 0 4px;"><strong>Cliente:</strong> ' + escapar_html_dsft(consolidado.CLIENTE || "—")
        + ' &nbsp; <strong>Marcación:</strong> ' + escapar_html_dsft(consolidado.MARCACION || "—") + '</p>';
    html += '<p style="margin:0 0 10px;"><i class="icon-calculate" style="color:' + escapar_html_dsft(estado.COLOR) + ';"></i> '
        + escapar_html_dsft(estado.TITULO) + '</p>';

    // Lo que impide transmitir: se dice que falta y no hay boton TRANSMITIR.
    // Las facturas que no cuadran van una por una, con su cuenta.
    if(estado.BLOQUEOS.length > 0)
        {
        html += '<div style="background:#fdecea; border:1px solid #f5c2c0; color:#88010e; padding:6px 8px; margin-bottom:10px;">';
        html += '<strong>No se puede transmitir:</strong><ul style="margin:4px 0 0 18px; padding:0;">';
        for(var b=1; b<=estado.BLOQUEOS.length; b++)
            html += '<li>' + escapar_html_dsft(estado.BLOQUEOS[b-1]) + '</li>';
        html += '</ul>';
        if(datos.NOCUADRAN.length > 0)
            {
            html += '<div style="margin-top:6px; font-weight:bold;">Cada factura tiene que cuadrar: líneas + cajas = TOTAL de la cabecera.</div>';
            html += '<ul style="margin:2px 0 0 18px; padding:0; font-size:11px;">';
            for(var n=1; n<=datos.NOCUADRAN.length; n++)
                html += '<li>' + escapar_html_dsft(texto_no_cuadra_balance(datos.NOCUADRAN[n-1])) + '.</li>';
            html += '</ul>';
            }
        html += '<div style="margin-top:4px; font-size:11px;">No pasa nada al balance hasta resolverlo'
            + (datos.TRANSMITIDOS.length > 0 ? '; lo ya transmitido queda como está.' : '.') + '</div>';
        html += '</div>';
        }

    // Lo que falta transmitir. Las facturas van por el TOTAL de su cabecera.
    // #086: tambien la comision del comisionista de la marcacion, si le
    // corresponde (con el invoice, o sola si el invoice ya esta en el balance).
    if(datos.INVOICE !== null || datos.FACTURAS.length > 0 || datos.COMISION)
        {
        html += '<div style="font-weight:bold; color:#88010e; margin:0 0 3px;">PARA TRANSMITIR</div>';
        html += '<table class="tabla_balance">';
        html += '<tr><th style="text-align:left;">DOCUMENTO</th><th style="text-align:left;">CUENTA</th>'
            + '<th style="text-align:right;">LÍNEAS + CAJAS</th><th style="text-align:right;">MONTO</th><th></th></tr>';
        if(datos.INVOICE !== null)
            {
            html += '<tr>';
            html += '<td>Invoice <strong>' + escapar_html_dsft(datos.INVOICE.NUMERO || datos.INVOICE.CODIGO) + '</strong></td>';
            html += '<td>' + escapar_html_dsft(datos.INVOICE.CLIENTE) + '</td>';
            html += '<td></td>';
            html += '<td style="text-align:right;">$' + formato_monto_balance(datos.INVOICE.MONTO) + '</td>';
            html += '<td></td>';
            html += '</tr>';
            }
        if(datos.COMISION)
            html += '<tr class="fila_comision_balance"><td colspan="5" title="Entra a la cuenta del comisionista. El porcentaje queda fijo: un cambio posterior en la marcación no lo toca.">'
                + escapar_html_dsft(datos.COMISION.TEXTO) + '</td></tr>';
        for(var i=1; i<=datos.FACTURAS.length; i++)
            {
            var factura = datos.FACTURAS[i-1];
            var finca = escapar_html_dsft(factura.FINCA);
            if(parseInt(factura.SINFINCA) == 1)
                finca = '<span style="color:#c62828;" title="Confirme la finca en la tarjeta de la factura">' + finca + ' (sin finca confirmada)</span>';
            var monto  = '<span style="color:#999;">&mdash;</span>';
            var cuadra = '';
            if(parseInt(factura.SINTOTAL) == 1)
                cuadra = '<span style="color:#c62828; white-space:nowrap;" title="La cabecera no tiene TOTAL: no cuadra">Sin TOTAL</span>';
            else
                {
                monto = '$' + formato_monto_balance(factura.MONTO);
                if(parseInt(factura.CUADRA) == 1)
                    cuadra = '<span style="color:#2e7d32; font-weight:bold;" title="Líneas + cajas = TOTAL de la cabecera">&#10003;</span>';
                else
                    cuadra = '<span style="color:#c62828; white-space:nowrap;" title="Líneas + cajas no da el TOTAL de la cabecera: no se puede transmitir">Dif. '
                        + (parseFloat(factura.DIFERENCIA) > 0 ? '+' : '&minus;') + '$' + formato_monto_balance(Math.abs(parseFloat(factura.DIFERENCIA))) + '</span>';
                }
            html += '<tr>';
            html += '<td>Factura <strong>' + escapar_html_dsft(factura.NUMERO || factura.CODIGO) + '</strong></td>';
            html += '<td>' + finca + '</td>';
            html += '<td style="text-align:right;">$' + formato_monto_balance(factura.SUMA) + '</td>';
            html += '<td style="text-align:right;">' + monto + '</td>';
            html += '<td style="text-align:center;">' + cuadra + '</td>';
            html += '</tr>';
            if(factura.AVISOS.length > 0)
                html += '<tr><td colspan="5" style="color:#b26a00; font-size:11px; padding-top:0;">&#9888; ' + escapar_html_dsft(factura.AVISOS.join("; ")) + '</td></tr>';
            }
        html += '</table>';
        }

    // Lo transmitido que cambio: con TRANSMITIR, el movimiento anterior sale
    // del balance ("Actualizado por correccion") y entra el nuevo.
    if(datos.ACTUALIZAR.length > 0)
        {
        html += '<div style="font-weight:bold; color:#d4890e; margin:0 0 3px;">' + (estado.PUEDE ? 'SE ACTUALIZARÁ' : 'CON CAMBIOS SIN ACTUALIZAR') + '</div>';
        html += '<table class="tabla_balance">';
        html += '<tr><th style="text-align:left;">DOCUMENTO</th><th style="text-align:left;">CUENTA</th><th style="text-align:left;">CAMBIO</th></tr>';
        for(var a=1; a<=datos.ACTUALIZAR.length; a++)
            {
            var cambio = datos.ACTUALIZAR[a-1];
            var otros  = [];
            if(cambio.CAMBIOS.DOCUMENTO)
                otros.push("número " + (cambio.ANTES.DOCUMENTO || "(vacío)") + " → " + (cambio.AHORA.DOCUMENTO || "(vacío)"));
            if(cambio.CAMBIOS.FECHA)
                otros.push("fecha " + (cambio.ANTES.FECHA || "(vacía)") + " → " + (cambio.AHORA.FECHA || "(vacía)"));
            // #086: en una comision cambia la base; el comisionista y el
            // porcentaje siguen siendo los del movimiento.
            // (#087: tambien se actualiza si solo cambio el numero o la fecha
            // del invoice; la cuenta se muestra cuando cambio el monto.)
            if(cambio.TIPO == "COMISION" && cambio.CAMBIOS.MONTO)
                otros.unshift(cambio.ANTES.CUENTACOMISION + " → " + cambio.AHORA.CUENTACOMISION);
            html += '<tr' + (cambio.TIPO == "COMISION" ? ' class="fila_comision_balance"' : '') + '>';
            html += '<td>' + (cambio.TIPO == "INVOICE" ? "Invoice" : (cambio.TIPO == "COMISION" ? "Comisión del invoice" : "Factura")) + ' <strong>' + escapar_html_dsft(cambio.DOCUMENTO) + '</strong></td>';
            html += '<td>' + escapar_html_dsft(cambio.CUENTA) + '</td>';
            html += '<td style="white-space:nowrap;">antes $' + formato_monto_balance(cambio.ANTES.CARGO) + ' &rarr; ahora <strong>$' + formato_monto_balance(cambio.AHORA.CARGO) + '</strong>';
            if(otros.length > 0)
                html += '<br><span style="font-size:11px; color:#666; white-space:normal;">' + escapar_html_dsft(otros.join("; ")) + '</span>';
            html += '</td>';
            html += '</tr>';
            }
        html += '</table>';
        }

    // Correos: el invoice al cliente (solo si se transmite o se actualiza
    // ahora) y el packing de cada guia al cliente y al truck.
    if(parseInt(correo.INVOICE.MOSTRAR) == 1 || parseInt(correo.PACKING.MOSTRAR) == 1)
        {
        html += '<div style="margin:0 0 10px; padding:6px 8px; background:#f7f7f7; border:1px solid #e0e0e0;">';
        if(parseInt(correo.INVOICE.MOSTRAR) == 1)
            {
            html += '<label style="cursor:pointer; margin:0;"><input type="checkbox" id="id_chk_correo_balance"'
                + (parseInt(correo.INVOICE.MARCADA) == 1 ? ' checked' : '') + ' style="vertical-align:middle; margin:0 5px 0 0;" />Enviar el invoice al cliente</label>';
            if(correo.INVOICE.YAENVIADO != "")
                html += '<div style="color:#666; font-size:11px; margin:2px 0 0 18px;">Ya se envió el ' + escapar_html_dsft(correo.INVOICE.YAENVIADO) + '.</div>';
            // #105 (parte 1): cambio desde el ultimo envio: sale como correccion.
            if(parseInt(correo.INVOICE.CORRECCION) == 1)
                html += '<div id="id_correccion_invoice_balance" style="color:#8a4b00; font-size:11px; margin:2px 0 0 18px;">El invoice cambió desde ese envío: saldrá con el asunto <strong>CORRECT / </strong>…</div>';
            }
        if(parseInt(correo.PACKING.MOSTRAR) == 1)
            {
            var apagada = parseInt(correo.PACKING.APAGADA) == 1;
            html += '<label style="margin:' + (parseInt(correo.INVOICE.MOSTRAR) == 1 ? '6px' : '0') + ' 0 0; cursor:' + (apagada ? 'default; color:#999;' : 'pointer;') + '"'
                + (apagada ? ' title="' + escapar_html_dsft(correo.PACKING.MOTIVO) + '"' : '') + '>'
                + '<input type="checkbox" id="id_chk_packing_balance"' + (apagada ? ' disabled' : (parseInt(correo.PACKING.MARCADA) == 1 ? ' checked' : ''))
                + ' style="vertical-align:middle; margin:0 5px 0 0;" />Enviar el packing al cliente y al truck</label>';
            if(apagada)
                html += '<div style="color:#999; font-size:11px; margin:2px 0 0 18px;">' + escapar_html_dsft(correo.PACKING.MOTIVO) + '</div>';
            else
                {
                html += '<div style="color:#666; font-size:11px; margin:2px 0 0 18px;">Un correo por guía, con su packing en PDF.';
                if(correo.PACKING.YAENVIADO != "")
                    html += ' Ya se enviaron todos; el último, el ' + escapar_html_dsft(correo.PACKING.YAENVIADO) + '.';
                html += '</div>';
                html += '<ul style="margin:2px 0 0 34px; padding:0; color:#666; font-size:11px;">';
                for(var g=1; g<=correo.PACKING.GUIAS.length; g++)
                    {
                    var guia  = correo.PACKING.GUIAS[g-1];
                    var envio = "sin enviar";
                    if(guia.ENVIADO != "")
                        envio = "enviado el " + guia.ENVIADO;
                    else if(parseInt(guia.GENERAR) == 1)
                        envio = "sin packing: se genera al enviar";
                    // #105 (parte 1): el packing guardado ya no dice lo mismo que el ultimo enviado.
                    var nota_correccion = (parseInt(guia.CORRECCION) == 1) ? ' <span class="correccion_packing_balance" style="color:#8a4b00;">(cambió desde el último envío: saldrá con el asunto <strong>CORRECT / </strong>…)</span>' : '';
                    html += '<li>AWB ' + escapar_html_dsft(guia.NUMERO) + ': ' + escapar_html_dsft(envio) + nota_correccion + '</li>';
                    }
                html += '</ul>';
                }
            }
        if(parseInt(correo.MODOPRUEBA) == 1)
            html += '<div style="color:#e65100; font-size:11px; font-weight:bold; margin-top:4px;">MODO PRUEBA: se enviará solo a ' + escapar_html_dsft(correo.CORREOPRUEBA) + '</div>';
        html += '</div>';
        }

    // Lo que ya esta en el balance, con Devolver.
    if(datos.TRANSMITIDOS.length > 0)
        {
        // #097: "Devolver todo" dejo de ser un enlace aqui: es el boton
        // DEVOLVER TODO de la botonera del dialogo (abrir_balance_consolidado).
        html += '<div style="margin:0 0 3px;">';
        // #103 (punto 10): "YA EN EL BALANCE" es un boton que abre la consola de
        // Balances en la cuenta del cliente de este consolidado, siempre en la
        // misma pestana (balances_dsft). Si el cliente todavia no tiene cuenta
        // en el balance, queda como texto.
        var cliente_balance = parseInt(datos.CONSOLIDADO.CODIGOCLIENTE) || 0;
        if(cliente_balance > 0 && parseInt(datos.CONSOLIDADO.CUENTACLIENTE) == 1)
            html += '<a id="id_boton_ya_en_balance" href="consola_balances_dsft.php?pestana=CLIENTES&amp;cuenta=' + cliente_balance + '" target="balances_dsft"'
                + ' title="Abrir el balance de ' + escapar_html_dsft(datos.CONSOLIDADO.CLIENTE) + '"'
                + ' style="display:inline-block; background:#1565c0; color:#fff; font-weight:bold; padding:2px 8px; border-radius:2px; text-decoration:none; cursor:pointer;">'
                + 'YA EN EL BALANCE <i class="icon-new-tab" style="font-size:11px; margin-left:3px;"></i></a>';
        else
            html += '<span id="id_texto_ya_en_balance" style="font-weight:bold; color:#1565c0;">YA EN EL BALANCE</span>';
        html += '</div>';
        html += '<table class="tabla_balance">';
        html += '<tr><th style="text-align:left;">DOCUMENTO</th><th style="text-align:left;">CUENTA</th><th style="text-align:right;">CARGO</th>'
            + '<th>FECHA</th><th style="text-align:left;">TRANSMITIDO</th><th></th></tr>';
        for(var t=1; t<=datos.TRANSMITIDOS.length; t++)
            {
            var movimiento = datos.TRANSMITIDOS[t-1];
            // #086: la comision dice su cuenta ("3.00% de $2,500.00") y se
            // puede devolver sola; al devolver el invoice se va con el.
            var es_comision = (movimiento.TIPO == "COMISION");
            html += '<tr' + (es_comision ? ' class="fila_comision_balance"' : '') + '>';
            html += '<td>' + (movimiento.TIPO == "INVOICE" ? "Invoice" : (es_comision ? "Comisión" : "Factura")) + ' <strong>' + escapar_html_dsft(es_comision ? movimiento.CUENTACOMISION : movimiento.DOCUMENTO) + '</strong></td>';
            html += '<td>' + escapar_html_dsft(movimiento.CUENTA) + '</td>';
            html += '<td style="text-align:right;">$' + formato_monto_balance(movimiento.CARGO) + '</td>';
            html += '<td style="white-space:nowrap; text-align:center;">' + escapar_html_dsft(movimiento.FECHA) + '</td>';
            html += '<td style="white-space:nowrap; font-size:11px; color:#666;">' + escapar_html_dsft(movimiento.CUANDO) + '</td>';
            html += '<td style="text-align:center;"><a class="devolver_balance" data-movimiento="' + parseInt(movimiento.CODIGO) + '" style="cursor:pointer; color:#88010e; white-space:nowrap; font-size:11px;"'
                + ' title="' + (es_comision ? 'Devolver solo esta comisión del balance: al volver a transmitir se calcula con el comisionista y el porcentaje que tenga la marcación en ese momento'
                    : (movimiento.TIPO == "INVOICE" ? 'Devolver este invoice del balance, con su comisión si la tiene: el balance deja de contarlo hasta que se vuelva a transmitir'
                    : 'Devolver este documento del balance: el balance deja de contarlo hasta que se vuelva a transmitir')) + '">Devolver del balance</a></td>';
            html += '</tr>';
            }
        html += '</table>';
        }
    html += '</div>';
    return html;
    }

// Abre (o refresca, si ya esta abierto) el dialogo del balance de un
// consolidado. mensaje: aviso verde arriba (o ""). despues: funcion que se
// llama con el dialogo ya dibujado (o null).
function abrir_balance_consolidado(codigo_consolidado, mensaje, despues)
    {
    codigo_consolidado = parseInt(codigo_consolidado);
    if(!(codigo_consolidado > 0) || global_balance_ocupado)
        return;
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=preparar_transmision_balance_dsft&parametro1=" + codigo_consolidado;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        var datos = leer_json_balance(data, "No se pudo leer el balance del consolidado");
        if(datos.ERROR)
            {
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        global_balance_consolidado = codigo_consolidado;
        global_balance_diferencia  = datos.DIFERENCIAINVOICE || null;
        // El icono de la fila queda igual que el dialogo.
        pintar_icono_balance(codigo_consolidado, datos.ESTADO);
        var botones = [];
        // #097: DEVOLVER TODO como boton, a la izquierda y en gris oscuro
        // (separado de TRANSMITIR), solo si hay algo transmitido. Pide la
        // misma confirmacion SI / NO de antes.
        if(datos.TRANSMITIDOS && datos.TRANSMITIDOS.length > 0)
            botones.push({text: "DEVOLVER TODO", class: 'boton_devolver_todo', title: "Devolver del balance todo lo transmitido de este consolidado", click: function() { confirmar_devolver_balance(0); }});
        if(datos.ESTADO.PUEDE)
            botones.push({text: "TRANSMITIR", class: 'cancelButton', click: function() { transmitir_balance(); }});
        botones.push({text: "CANCELAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }});
        // Con muchas facturas el contenido se desplaza dentro del dialogo y
        // los botones quedan siempre a la vista.
        $("#id_dialog_balance")
            .html(html_balance_consolidado(datos, mensaje || ""))
            .dialog("option", "title", "Balance del consolidado " + codigo_consolidado)
            .dialog("option", "buttons", botones)
            .dialog("option", "maxHeight", Math.max(300, $(window).height() - 40))
            .dialog("open");
        // jQuery UI enfoca la primera casilla de correo (abajo): el contenido
        // vuelve arriba, donde esta el resumen.
        $("#id_dialog_balance").scrollTop(0);
        recentrar_dialogos_abiertos();
        if(typeof despues === "function")
            despues();
        });
    obj_ajax.error(function()
        {
        messageBox("No se pudo leer el balance del consolidado");
        });
    }

// Despues de transmitir o devolver: la fila del listado (P F E G, guia y
// balance) y, si ese consolidado esta abierto, sus datos y sus facturas (las
// etiquetas EN BALANCE y los controles que dependen del balance).
function refrescar_tras_balance(codigo_consolidado)
    {
    actualizar_pendientes_consolidado(codigo_consolidado);
    if(codigo_consolidado == global_codigo_seleccionado)
        devuelve_consolidado(codigo_consolidado);
    else if(codigo_consolidado == global_codigo_detalle)
        cargar_detalle_consolidado(codigo_consolidado);
    }

// Lo que salio por correo al transmitir: "Correo: invoice enviado a ... -
// Packing AWB ... enviado a ..." y, en rojo, lo que no salio (la transmision
// queda igual). correos: [{ETIQUETA, OK, MENSAJE}].
function html_correos_balance(correos)
    {
    if(!correos || correos.length == 0)
        return "";
    var enviados = [];
    var fallidos = [];
    for(var i=1; i<=correos.length; i++)
        {
        var correo = correos[i-1];
        if(parseInt(correo.OK) == 1)
            enviados.push(correo.ETIQUETA + " " + correo.MENSAJE);
        else
            fallidos.push((correo.ETIQUETA == "invoice" ? "Invoice" : correo.ETIQUETA) + ": " + correo.MENSAJE);
        }
    var html = "";
    if(enviados.length > 0)
        html += '<p style="margin:0 0 6px; color:#2e7d32;">Correo: ' + escapar_html_dsft(enviados.join(" · ")) + '</p>';
    if(fallidos.length > 0)
        {
        html += '<p style="margin:0 0 6px; color:#c62828;"><strong>No salió:</strong>';
        for(var f=1; f<=fallidos.length; f++)
            html += '<br>' + escapar_html_dsft(fallidos[f-1]);
        html += '</p>';
        html += '<p style="margin:0; color:#c62828;">La transmisión quedó hecha. El invoice se puede enviar desde su consola y el packing desde PACKING POR GUÍA (sobre de correo).</p>';
        }
    return html;
    }

// TRANSMITIR (sin confirm: el dialogo ya muestra lo que pasa). El servidor
// vuelve a validar todo dentro de una transaccion; los correos salen despues
// y, si alguno falla, lo transmitido queda y se avisa cual.
// #098: si el invoice no coincide con las facturas de finca, antes de
// transmitir sale el detalle con CONTINUAR CON DIFERENCIA o CANCELAR. Al
// continuar queda dicho en el servidor (su evento de trazabilidad).
function transmitir_balance(con_diferencia_aceptada)
    {
    var codigo_consolidado = global_balance_consolidado;
    if(global_balance_ocupado || !(codigo_consolidado > 0))
        return;
    var diferencia = global_balance_diferencia;
    if(con_diferencia_aceptada !== true && diferencia && diferencia.DETALLE && diferencia.DETALLE.length > 0)
        {
        var html = '<p style="margin:0 0 6px; color:#c62828;"><strong>DIFERENCIA CON LAS FINCAS</strong></p><ul style="margin:0 0 8px 18px; padding:0; font-size:12px; color:#c62828;">';
        for(var d=1; d<=diferencia.DETALLE.length; d++)
            html += '<li>' + escapar_html_dsft(diferencia.DETALLE[d-1]) + '</li>';
        html += '</ul><p style="margin:0;">¿Transmitir al balance de todas formas?</p>';
        $("#id_dialog_diferencia_balance").html(html).dialog("open");
        return;
        }
    global_balance_ocupado = true;
    var correo  = $("#id_chk_correo_balance").is(":checked") ? 1 : 0;
    var packing = $("#id_chk_packing_balance").is(":checked") ? 1 : 0;
    var botones = $("#id_dialog_balance").dialog("widget").find(".ui-dialog-buttonpane button");
    botones.prop("disabled", true);
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=transmitir_balance_consolidado_dsft",
        {codigo: codigo_consolidado, correo: correo, packing: packing}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        global_balance_ocupado = false;
        botones.prop("disabled", false);
        $("#id_espera").hide();
        var datos = leer_json_balance(data, "No se pudo transmitir al balance");
        if(datos.ERROR)
            {
            // Algo cambio mientras tanto: el dialogo se redibuja con lo de ahora.
            abrir_balance_consolidado(codigo_consolidado, "", function()
                {
                messageBox(escapar_html_dsft(datos.ERROR));
                });
            return;
            }
        $("#id_dialog_balance").dialog("close");
        pintar_icono_balance(codigo_consolidado, datos.BALANCE);
        refrescar_tras_balance(codigo_consolidado);
        messageBox('<p style="margin:0 0 6px; color:#2e7d32;"><strong>' + escapar_html_dsft(datos.MENSAJE) + '.</strong></p>'
            + html_correos_balance(datos.CORREOS));
        });
    obj_ajax.error(function()
        {
        global_balance_ocupado = false;
        botones.prop("disabled", false);
        messageBox("No se pudo transmitir al balance");
        });
    }

// "Devolver del balance" (un documento) o "Devolver todo" (codigo 0): SI / NO
// con un motivo opcional.
function confirmar_devolver_balance(codigo_movimiento)
    {
    if(global_balance_ocupado)
        return;
    global_balance_movimiento = parseInt(codigo_movimiento) || 0;
    var texto = (global_balance_movimiento > 0)
        ? "¿Devolver este documento del balance? El balance deja de contarlo hasta que se vuelva a transmitir."
        : "¿Devolver del balance todo lo transmitido de este consolidado? El balance deja de contarlo hasta que se vuelva a transmitir.";
    var html = '<p style="margin:0 0 8px;">' + texto + '</p>';
    html += '<label style="font-size:12px; display:block; margin-bottom:3px;">Motivo (opcional):</label>';
    html += '<textarea id="id_motivo_devolucion" maxlength="255" rows="2" style="width:100%; font-size:12px; box-sizing:border-box;"></textarea>';
    $("#id_dialog_devolver_balance").html(html).dialog("open");
    }

function devolver_balance(codigo_movimiento, motivo)
    {
    var codigo_consolidado = global_balance_consolidado;
    if(global_balance_ocupado || !(codigo_consolidado > 0))
        return;
    global_balance_ocupado = true;
    $("#id_espera").show();
    var obj_ajax = $.post("funciones_ajax.php?funcion=devolver_balance_dsft",
        {consolidado: codigo_consolidado, movimiento: codigo_movimiento, motivo: motivo}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        global_balance_ocupado = false;
        $("#id_espera").hide();
        var datos = leer_json_balance(data, "No se pudo devolver del balance");
        if(datos.ERROR)
            {
            abrir_balance_consolidado(codigo_consolidado, "", function()
                {
                messageBox(escapar_html_dsft(datos.ERROR));
                });
            return;
            }
        pintar_icono_balance(codigo_consolidado, datos.BALANCE);
        refrescar_tras_balance(codigo_consolidado);
        // El dialogo se redibuja: lo devuelto pasa a "para transmitir".
        abrir_balance_consolidado(codigo_consolidado, datos.MENSAJE, null);
        });
    obj_ajax.error(function()
        {
        global_balance_ocupado = false;
        messageBox("No se pudo devolver del balance");
        });
    }

// Formulario: con algo transmitido al balance no se cambian CLIENTE ni MARCA.
// Los dos selects quedan apagados, con el aviso en el title del Select2 (el
// CSS hace que el texto elegido no tape ese title).
function poner_bloqueo_balance_formulario(transmitido, aviso)
    {
    var ids = ["#id_codigocliente", "#id_codigomarcacion"];
    for(var i=1; i<=ids.length; i++)
        {
        var select     = $(ids[i-1]);
        var contenedor = select.next(".select2-container");
        select.prop("disabled", transmitido);
        if(transmitido)
            contenedor.attr("title", aviso);
        else
            contenedor.removeAttr("title");
        }
    }

// ===== AÑADIR FACTURA A UN CONSOLIDADO =====
// Dialog con dos opciones: "Crear a mano" (forma rapida) y "Subir archivo"
// (proximamente). Se invoca desde el icono "+" verde de la columna OPC.
// ===== DIALOG CREAR FACTURA MANUAL =====
// Solo finca + numero de factura. Boton habilitado cuando ambos estan
// completos. Llama a crear_factura_manual() que persiste la cabecera.
function dialog_crear_factura_manual(codigo_consolidado)
    {
    var html = '<div style="text-align:center; padding:10px;">'
        + '<p>Crear factura manual en consolidado <strong>#'
        + codigo_consolidado + '</strong></p>'
        + '<hr style="margin:10px 0;">'
        + '<div style="margin-bottom:15px; text-align:left;">'
        + '<label style="font-size:12px; display:block; margin-bottom:4px;">Finca / Proveedor:</label>'
        + '<select id="id_nueva_finca_select" style="width:90%;">'
        + global_opciones_fincas
        + '</select>'
        + '</div>'
        + '<div style="margin-bottom:15px; text-align:left;">'
        + '<label style="font-size:12px; display:block; margin-bottom:4px;">Numero de factura:</label>'
        + '<input type="text" id="id_nuevo_nfac" onkeyup="validar_dialog_crear_manual();" style="width:90%; text-transform:uppercase; font-size:12px; padding:4px;" placeholder="Ej: F001234" autocomplete="off">'
        + '</div>'
        + '<hr style="margin:10px 0;">'
        + '<button type="button" id="id_btn_crear_manual" onclick="crear_factura_manual('
        + codigo_consolidado + ');"'
        + ' class="button bg-darkRed bg-hover-red fg-white"'
        + ' disabled style="margin-right:10px; opacity:0.5; cursor:not-allowed;">'
        + '<i class="icon-pencil"></i> Crear</button>'
        + '<button type="button" onclick="$(\'#id_dialog_confirma_factura\').dialog(\'close\');"'
        + ' class="button bg-gray bg-hover-darkGray fg-white">'
        + 'Cancelar</button>'
        + '</div>';
    $("#id_dialog_confirma_factura").html(html);
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 420,
        dialogClass: 'myTitleClass',
        buttons: []
        });
    setTimeout(function()
        {
        $("#id_nueva_finca_select").select2(
            {
            width: '90%',
            placeholder: '-- SELECCIONE FINCA --',
            dropdownParent: $("#id_dialog_confirma_factura")
            });
        // #097: lista ancha y sin recortar por el borde del dialogo.
        lista_ancha_dsft("#id_nueva_finca_select");
        $("#id_nueva_finca_select").on("change", function()
            {
            validar_dialog_crear_manual();
            });
        }, 100);
    }

// Habilita/deshabilita el boton "Crear" segun finca + nfac.
function validar_dialog_crear_manual()
    {
    var finca_ok = false;
    var nfac_ok  = false;

    var val_finca = $("#id_nueva_finca_select").val();
    if(val_finca && val_finca != "0")
        finca_ok = true;

    var val_nfac = $("#id_nuevo_nfac").val();
    if(val_nfac && val_nfac.trim() != "")
        nfac_ok = true;

    if(finca_ok && nfac_ok)
        $("#id_btn_crear_manual").prop("disabled", false).css({"opacity":"1", "cursor":"pointer"});
    else
        $("#id_btn_crear_manual").prop("disabled", true).css({"opacity":"0.5", "cursor":"not-allowed"});
    }
  
// Crea una factura "a mano" en la BD y, si el consolidado destino es el
// seleccionado actualmente, recarga el detalle para verla.
function crear_factura_manual(codigo_consolidado)
    {
    var codigo_finca = $("#id_nueva_finca_select").val();
    var nombre_finca = $("#id_nueva_finca_select option:selected").text().trim();
    var nfac         = $("#id_nuevo_nfac").val().trim().toUpperCase();
    $("#id_dialog_confirma_factura").dialog("close");

    var url = "funciones_ajax.php?funcion=crear_factura_manual_dsft"
        + "&parametro1=" + codigo_consolidado
        + "&parametro2=" + codigo_finca
        + "&parametro3=" + encodeURIComponent(nombre_finca)
        + "&parametro4=" + encodeURIComponent(nfac);
    $.get(url, function(data)
        {
        var partes = data.split("|");
        if(partes[0] == "OK")
            {
            messageBox("Factura creada. Codigo: " + partes[1]);
            if(global_codigo_seleccionado == codigo_consolidado)
                cargar_detalle_consolidado(codigo_consolidado);
            // Factura nueva (sin lineas): cambia la celda PEND. de ESE
            // consolidado, este o no seleccionado.
            actualizar_pendientes_consolidado(codigo_consolidado);
            }
        else
            {
            messageBox("Error: " + data);
            }
        });
    }

// ===== DIALOG SUBIR ARCHIVO (sin finca: la IA la extrae) =====
function dialog_subir_archivo(codigo_consolidado)
    {
    var html = '<div style="text-align:center; padding:10px;">'
        + '<p>Subir archivo al consolidado <strong>#'
        + codigo_consolidado + '</strong></p>'
        + '<p style="font-size:11px; color:#666;">La IA extraera '
        + 'automaticamente los datos de la factura.</p>'
        + '<hr style="margin:10px 0;">'
        + '<div id="id_zona_drop" style="border:2px dashed #ccc; border-radius:6px; padding:20px; text-align:center; color:#888; font-size:12px; cursor:pointer; margin-bottom:8px; transition:all 0.2s;">'
        + '<i class="icon-upload" style="font-size:24px; display:block; margin-bottom:6px;"></i>'
        + 'Arrastre un archivo aqui<br>o haga click para seleccionar'
        + '<input type="file" id="id_archivo_factura" accept=".pdf,.xlsx,.xls" style="display:none;">'
        + '<div id="id_nombre_archivo_sel" style="margin-top:8px; color:#88010e; font-weight:bold; display:none;"></div>'
        + '</div>'
        + '<button type="button" id="id_btn_subir_procesar"'
        + ' onclick="subir_archivo_factura(' + codigo_consolidado + ');"'
        + ' class="button bg-darkRed bg-hover-red fg-white"'
        + ' disabled style="opacity:0.5; cursor:not-allowed;">'
        + '<i class="icon-upload"></i> Subir y procesar con IA</button>'
        + ' <button type="button" onclick="$(\'#id_dialog_confirma_factura\').dialog(\'close\');"'
        + ' class="button bg-gray bg-hover-darkGray fg-white">'
        + 'Cancelar</button>'
        + '</div>';
    $("#id_dialog_confirma_factura").html(html);
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 420,
        dialogClass: 'myTitleClass',
        buttons: []
        });

    // Handlers drag-and-drop. off().on() para idempotencia si el dialog
    // se abre y cierra varias veces.
    setTimeout(function()
        {
        $(document).off("click", "#id_zona_drop");
        $(document).on("click", "#id_zona_drop", function(e)
            {
            if(e.target.tagName != "INPUT")
                $("#id_archivo_factura").click();
            });

        $(document).off("dragover", "#id_zona_drop");
        $(document).on("dragover", "#id_zona_drop", function(e)
            {
            e.preventDefault();
            $(this).css({"border-color":"#88010e", "background":"#fff5f5"});
            });

        $(document).off("dragleave", "#id_zona_drop");
        $(document).on("dragleave", "#id_zona_drop", function(e)
            {
            e.preventDefault();
            $(this).css({"border-color":"#ccc", "background":"transparent"});
            });

        $(document).off("drop", "#id_zona_drop");
        $(document).on("drop", "#id_zona_drop", function(e)
            {
            e.preventDefault();
            $(this).css({"border-color":"#ccc", "background":"transparent"});
            var files = e.originalEvent.dataTransfer.files;
            if(files.length > 0)
                {
                var archivo = files[0];
                var ext = archivo.name.split(".").pop().toLowerCase();
                if(ext != "pdf" && ext != "xlsx" && ext != "xls")
                    {
                    messageBox("Solo archivos PDF o Excel");
                    return;
                    }
                var dt = new DataTransfer();
                dt.items.add(archivo);
                document.getElementById("id_archivo_factura").files = dt.files;
                $("#id_nombre_archivo_sel").text(archivo.name).show();
                $("#id_btn_subir_procesar").prop("disabled", false)
                    .css({"opacity":"1", "cursor":"pointer"});
                }
            });

        $(document).off("change", "#id_archivo_factura");
        $(document).on("change", "#id_archivo_factura", function()
            {
            var archivo = this.files[0];
            if(archivo)
                {
                var ext = archivo.name.split(".").pop().toLowerCase();
                if(ext != "pdf" && ext != "xlsx" && ext != "xls")
                    {
                    messageBox("Solo archivos PDF o Excel");
                    this.value = "";
                    $("#id_nombre_archivo_sel").hide();
                    return;
                    }
                $("#id_nombre_archivo_sel").text(archivo.name).show();
                $("#id_btn_subir_procesar").prop("disabled", false)
                    .css({"opacity":"1", "cursor":"pointer"});
                }
            });
        }, 100);
    }

// ===== PROGRESO FLOTANTE MODAL =====
// Overlay translucido + caja crimson centrada. Bloquea la interaccion
// durante upload + procesamiento con IA. Mismo patron que la consola
// de correos.
function mostrar_progreso_flotante(html)
    {
    $("#id_flotante_contenido").html(html);
    $("#id_overlay_procesando").show();
    $("#id_flotante_procesando").show();
    }

function ocultar_progreso_flotante()
    {
    $("#id_overlay_procesando").hide();
    $("#id_flotante_procesando").hide();
    }

// ===== SUBIR ARCHIVO PDF/EXCEL Y PROCESAR CON IA =====
// 1) Cierra el dialog.
// 2) Muestra el progreso flotante modal.
// 3) POST multipart con codigo_consolidado + archivo.
// 4) Lanza procesar_factura_web (CLI background).
// 5) Polling a progreso_factura cada 3s, actualizando el contador.
// 6) Al "finalizado": asignar_consolidado_post_ia_dsft + recarga detalle.
function subir_archivo_factura(codigo_consolidado)
    {
    var archivo = document.getElementById("id_archivo_factura").files[0];
    if(!archivo)
        return;

    var ext = archivo.name.split(".").pop().toLowerCase();
    if(ext != "pdf" && ext != "xlsx" && ext != "xls")
        return;

    $("#id_dialog_confirma_factura").dialog("close");

    var formData = new FormData();
    formData.append("funcion", "subir_archivo_factura_dsft");
    formData.append("archivo", archivo);
    formData.append("codigo_consolidado", codigo_consolidado);

    mostrar_progreso_flotante(
        '<strong style="color:#88010e;">'
        + '<i class="icon-upload"></i> Subiendo '
        + archivo.name + '...</strong>');

    $.ajax(
        {
        url: "funciones_ajax.php",
        type: "POST",
        data: formData,
        processData: false,
        contentType: false,
        success: function(data)
            {
            var partes = data.split("|");
            if(partes[0] == "OK")
                {
                var codigo_adj = parseInt(partes[1]);

                var hora_inicio = new Date();
                var hora_str    = hora_inicio.toTimeString().substr(0, 8);
                mostrar_progreso_flotante(
                    '<strong style="color:#88010e;">'
                    + '<i class="icon-clock"></i> Procesando con IA...</strong><br>'
                    + '<span style="font-size:12px; color:#555;">'
                    + archivo.name + '</span><br>'
                    + '<span id="id_tiempo_progreso" style="font-size:12px; color:#555;">'
                    + 'Inicio: ' + hora_str + ' | Transcurrido: 0s</span>');

                // Disparar procesamiento background.
                $.get("funciones_ajax.php?funcion=procesar_factura_web"
                    + "&parametro1=" + codigo_adj, function() {});

                // Polling de progreso cada 3s.
                var intervalo = setInterval(function()
                    {
                    var ahora = new Date();
                    var segs  = Math.round((ahora - hora_inicio) / 1000);
                    // Refrescar contador inmediatamente.
                    $("#id_tiempo_progreso").text(
                        'Inicio: ' + hora_str + ' | Transcurrido: ' + segs + 's');
                    $.get("funciones_ajax.php?funcion=progreso_factura"
                        + "&parametro1=" + codigo_adj, function(data3)
                        {
                        try
                            {
                            var p = JSON.parse(data3);
                            if(p.estado == "finalizado")
                                {
                                clearInterval(intervalo);
                                // Asignar consolidado al factura_finca creado por la IA.
                                $.get("funciones_ajax.php"
                                    + "?funcion=asignar_consolidado_post_ia_dsft"
                                    + "&parametro1=" + codigo_adj
                                    + "&parametro2=" + codigo_consolidado,
                                    function(data4)
                                    {
                                    ocultar_progreso_flotante();
                                    messageBox("Factura " + archivo.name
                                        + " procesada (" + segs + "s).");
                                    // Se recarga el consolidado ABIERTO solo
                                    // si es al que se subio el archivo. Si se
                                    // subio desde el icono de otra fila, el
                                    // abierto no cambio y el detalle no tiene
                                    // que pasar a mostrar otro consolidado.
                                    if(global_codigo_seleccionado == codigo_consolidado)
                                        cargar_detalle_consolidado(codigo_consolidado);
                                    // Factura nueva de la IA: celda PEND.
                                    // del consolidado al que se subio.
                                    actualizar_pendientes_consolidado(codigo_consolidado);
                                    });
                                }
                            else if(p.estado == "error")
                                {
                                clearInterval(intervalo);
                                ocultar_progreso_flotante();
                                messageBox("Error: " + (p.mensaje || "desconocido"));
                                }
                            }
                        catch(e) {}
                        });
                    }, 3000);
                }
            else
                {
                ocultar_progreso_flotante();
                messageBox("Error: " + data);
                }
            },
        error: function()
            {
            ocultar_progreso_flotante();
            messageBox("Error de conexion al subir el archivo");
            }
        });
    }

// Desasocia una factura del consolidado actual (UPDATE CODIGOCONSOLIDADO = NULL).
// La factura no se elimina, solo se quita del consolidado.
function quitar_factura_consolidado(codigo_ff, descripcion)
    {
    $("#id_dialog_confirma_factura").html(
        "<p>Quitar factura <strong>" + escapar_html_dsft(descripcion)
        + "</strong> de este consolidado?</p>"
        + "<p>La factura no se elimina, solo se desasocia.</p>");
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 400,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "Quitar",
                class: 'cancelButton',
                click: function()
                    { 
                    $(this).dialog("close");
                    var url = "funciones_ajax.php?funcion=quitar_factura_consolidado_dsft"
                        + "&parametro1=" + codigo_ff;
                    $.get(url, function(data)
                        {
                        if(data == "OK")
                            {
                            cargar_detalle_consolidado(global_codigo_seleccionado);
                            // La factura sale del consolidado: cambian sus
                            // pendientes.
                            actualizar_pendientes_consolidado(global_codigo_seleccionado);
                            }
                        else
                            messageBox("Error: " + data);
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

// Minimiza/expande el contenido (metadata + grid + PDF) de una tarjeta de
// factura. La linea de totales queda siempre visible (esta fuera del div).
function toggle_tarjeta_factura(codigo_ff)
    {
    var contenido = $("#id_contenido_factura_" + codigo_ff);
    var icono     = $("#id_toggle_icon_" + codigo_ff);
    if(contenido.is(":visible"))
        {
        contenido.slideUp(200);
        icono.removeClass("icon-arrow-up").addClass("icon-arrow-down");
        pdf_factura_plegada(codigo_ff);   // #091
        }
    else
        {
        contenido.slideDown(200);
        icono.removeClass("icon-arrow-down").addClass("icon-arrow-up");
        }
    }

// ===== Expandir / contraer TODAS las tarjetas de factura =====
// Botones PENDIENTES, EXPANDIR y CONTRAER de la linea "N facturas" del detalle
// y clic otra vez en la fila abierta del listado. Igual que la flecha de cada
// tarjeta: contraida oculta el contenido y deja a la vista la cabecera y la
// linea de totales. Sin animacion: con muchas facturas se haria lenta.

// Expande o contrae UNA tarjeta al instante y deja su flecha como corresponde
// (arriba = expandida, abajo = contraida). stop() termina una animacion de la
// flecha individual que estuviera en curso.
function pintar_tarjeta_factura(codigo_ff, expandida)
    {
    var contenido = $("#id_contenido_factura_" + codigo_ff);
    var icono     = $("#id_toggle_icon_" + codigo_ff);
    contenido.stop(true, true);
    if(expandida)
        {
        contenido.show();
        icono.removeClass("icon-arrow-down").addClass("icon-arrow-up");
        }
    else
        {
        contenido.hide();
        icono.removeClass("icon-arrow-up").addClass("icon-arrow-down");
        pdf_factura_plegada(codigo_ff);   // #091
        }
    }

// Codigos de las facturas que tienen tarjeta en el detalle.
function codigos_tarjetas_factura()
    {
    var codigos    = [];
    var contenidos = $("#id_detalle_consolidado [id^='id_contenido_factura_']");
    for(var i=1; i<=contenidos.length; i++)
        codigos.push(contenidos.eq(i-1).attr("id").replace("id_contenido_factura_", ""));
    return codigos;
    }

// Codigos de las facturas con la tarjeta contraida (contenido oculto). Se mira
// el display de cada contenido y no :visible, para que sirva aunque el detalle
// entero estuviera oculto.
function facturas_contraidas()
    {
    var contraidas = [];
    var codigos    = codigos_tarjetas_factura();
    for(var i=1; i<=codigos.length; i++)
        {
        if($("#id_contenido_factura_" + codigos[i-1]).css("display") == "none")
            contraidas.push(codigos[i-1]);
        }
    return contraidas;
    }

function hay_facturas_expandidas()
    {
    return facturas_contraidas().length < codigos_tarjetas_factura().length;
    }

function expandir_todas_facturas()
    {
    var codigos = codigos_tarjetas_factura();
    for(var i=1; i<=codigos.length; i++)
        pintar_tarjeta_factura(codigos[i-1], true);
    }

function contraer_todas_facturas()
    {
    var codigos = codigos_tarjetas_factura();
    for(var i=1; i<=codigos.length; i++)
        pintar_tarjeta_factura(codigos[i-1], false);
    }

// Boton PENDIENTES: expande solo las facturas que tienen algo pendiente y
// contrae las demas. Lo pendiente lo calcula el servidor en cada clic
// (facturas_pendientes_consolidado_dsft: P, F, E y G del listado, pero por
// factura), asi esta al dia aunque algo haya cambiado desde que se abrio el
// detalle. Si ninguna factura en pantalla tiene pendientes, quedan todas
// contraidas y se avisa junto al boton. Si mientras tanto se abrio otro
// consolidado, la respuesta se descarta. Con la misma respuesta repinta el
// nombre de las tarjetas (rojo o verde).
function expandir_facturas_pendientes(codigo_consolidado)
    {
    codigo_consolidado = parseInt(codigo_consolidado);
    if(!(codigo_consolidado > 0))
        return;
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=facturas_pendientes_consolidado_dsft"
        + "&parametro1=" + codigo_consolidado;
    $.get(url, function(data)
        {
        $("#id_espera").hide();
        if(codigo_consolidado != global_codigo_detalle)
            return;
        if(!data || data.charAt(0) != "{")
            {
            messageBox("No se pudieron calcular los pendientes");
            return;
            }
        var datos = JSON.parse(data);
        if(datos.ERROR)
            {
            messageBox(datos.ERROR);
            return;
            }
        pintar_estado_tarjetas(datos);
        var con_pendientes = [];
        for(var i=1; i<=datos.FACTURAS.length; i++)
            con_pendientes.push(String(datos.FACTURAS[i-1].CODIGO));
        var codigos    = codigos_tarjetas_factura();
        var expandidas = 0;
        for(var j=1; j<=codigos.length; j++)
            {
            var pendiente = (con_pendientes.indexOf(codigos[j-1]) > -1);
            pintar_tarjeta_factura(codigos[j-1], pendiente);
            if(pendiente)
                expandidas++;
            }
        if(expandidas == 0)
            aviso_breve("Ninguna factura tiene pendientes", $("#id_boton_facturas_pendientes")[0]);
        });
    }

// Pinta el PDF en el area derecha de la tarjeta de factura (clic en el icono
// PDF de la cabecera). Funciona siempre, con la casilla "Mostrar PDF
// automaticamente" encendida o apagada. Encendida, este visor tambien cuenta
// para el maximo de 3.
function ver_pdf_consolidado(codigo_adjunto, nombre_archivo, codigo_ff)
    {
    cargar_pdf_factura(codigo_ff, codigo_adjunto, "clic");
    if(pdf_automatico_disponible() && global_pdf_automatico.ENCENDIDO)
        limitar_pdf_cargados(codigo_ff, {});
    }

// ===== PDF AUTOMATICO (#091) =====
// Con la casilla "Mostrar PDF automaticamente" encendida, el PDF de cada
// factura se carga solo cuando su panel entra en pantalla (IntersectionObserver
// con 200 px de margen), con el mismo visor del clic (ver_adjunto.php en un
// iframe). Nunca se cargan todos: quedan cargados como maximo 3, los mas
// cercanos al centro de la pantalla; al cargar otro se vacia primero el que
// hace mas tiempo salio de pantalla. Una factura plegada no carga su PDF, y al
// plegarla su visor se vacia. Solo facturas con adjunto PDF (paneles con la
// clase pdf_area_factura): un Excel o una factura sin adjunto quedan como
// siempre. Apagada, o en un navegador sin IntersectionObserver, todo funciona
// con el clic, como antes.
// ENCENDIDO: el valor de la casilla (lo recuerda el navegador).
// OBSERVADOR: el IntersectionObserver de los paneles del detalle abierto.
// EN_PANTALLA: por codigo de factura, si su panel esta en la zona visible.
// ULTIMA_VEZ: por codigo de factura, cuando estuvo en pantalla por ultima vez
//             (un contador, RELOJ: el menor es el mas antiguo).
var global_pdf_automatico = { ENCENDIDO: true, OBSERVADOR: null, EN_PANTALLA: {}, ULTIMA_VEZ: {}, RELOJ: 0, MAXIMO: 3 };

function pdf_automatico_disponible()
    {
    return (typeof window.IntersectionObserver == "function");
    }

// Lee del navegador si la casilla quedo apagada. Encendida por defecto: si no
// hay nada guardado o localStorage falla (bloqueado), vale encendida.
function leer_pdf_automatico()
    {
    var valor = null;
    try
        {
        valor = window.localStorage.getItem("dsft_consolidado_pdf_automatico");
        }
    catch(error)
        {
        valor = null;
        }
    return (valor !== "0");
    }

// Recuerda la casilla en el navegador. Si localStorage falla, el valor queda
// solo para esta pagina.
function guardar_pdf_automatico(encendido)
    {
    try
        {
        window.localStorage.setItem("dsft_consolidado_pdf_automatico", encendido ? "1" : "0");
        }
    catch(error)
        {
        }
    }

// Pone el visor en el panel de una factura. origen: "clic" (el usuario) o
// "auto" (la carga automatica). El texto del panel vacio se guarda la primera
// vez, para devolverlo igual al vaciar.
function cargar_pdf_factura(codigo_ff, codigo_adjunto, origen)
    {
    var area = $("#id_pdf_area_" + codigo_ff);
    if(area.length == 0)
        return;
    if(area.find("iframe").length == 0)
        area.data("vacio", area.html());
    area.html('<iframe src="ver_adjunto.php?codigo=' + parseInt(codigo_adjunto, 10)
        + '" style="width:100%; height:500px; border:none;"></iframe>');
    area.attr("data-origen", origen);
    }

// Vacia el visor de una factura: el panel vuelve al texto de siempre.
function vaciar_pdf_factura(codigo_ff)
    {
    var area = $("#id_pdf_area_" + codigo_ff);
    if(area.length == 0 || area.find("iframe").length == 0)
        return;
    var vacio = area.data("vacio");
    area.html((vacio !== undefined) ? vacio : '<i class="icon-file-pdf" style="font-size:40px;"></i><br>Click en el icono PDF para ver');
    area.removeAttr("data-origen");
    }

// Al plegar una factura con la casilla encendida, su visor se vacia. Apagada,
// el PDF abierto con clic se queda, como siempre.
function pdf_factura_plegada(codigo_ff)
    {
    if(pdf_automatico_disponible() && global_pdf_automatico.ENCENDIDO)
        vaciar_pdf_factura(codigo_ff);
    }

// Deja como maximo MAXIMO visores cargados sin tocar el de la factura conserva
// ni los de elegidos (codigos que deben quedar). Se vacia primero el que hace
// mas tiempo salio de pantalla; si todos estan en pantalla, el mas lejano al
// centro. Devuelve cuantos quedan cargados.
function limitar_pdf_cargados(conserva, elegidos)
    {
    var cargados = $("#id_detalle_consolidado .pdf_area_factura").has("iframe");
    var total    = cargados.length;
    var sobran   = total - global_pdf_automatico.MAXIMO;
    for(var vuelta=1; vuelta<=sobran; vuelta++)
        {
        var victima = "";
        var peor    = null;
        var centro  = window.innerHeight / 2;
        for(var i=1; i<=cargados.length; i++)
            {
            var panel  = cargados.eq(i-1);
            var codigo = panel.attr("data-factura");
            if(codigo == String(conserva) || elegidos[codigo] === true || panel.find("iframe").length == 0)
                continue;
            // Fuera de pantalla: cuanto mas antiguo, antes se va (valores
            // negativos grandes). En pantalla: cuanto mas lejos del centro.
            var caja  = panel[0].getBoundingClientRect();
            var valor = (global_pdf_automatico.EN_PANTALLA[codigo] === true)
                ? Math.abs((caja.top + caja.bottom) / 2 - centro)
                : 1000000000 - (global_pdf_automatico.ULTIMA_VEZ[codigo] || 0);
            if(peor === null || valor > peor)
                {
                peor    = valor;
                victima = codigo;
                }
            }
        if(victima == "")
            break;
        vaciar_pdf_factura(victima);
        total--;
        }
    return total;
    }

// Decide que PDF se cargan: de los paneles en pantalla (y desplegados), los
// MAXIMO mas cercanos al centro. Los que ya estan cargados fuera de pantalla
// se quedan mientras haya lugar. Se llama cada vez que un panel entra o sale
// de pantalla, al encender la casilla y despues de repintar el detalle.
function revisar_pdf_automatico()
    {
    if(!pdf_automatico_disponible() || !global_pdf_automatico.ENCENDIDO)
        return;
    var paneles    = $("#id_detalle_consolidado .pdf_area_factura");
    var centro     = window.innerHeight / 2;
    var candidatos = [];
    global_pdf_automatico.RELOJ++;
    for(var i=1; i<=paneles.length; i++)
        {
        var panel  = paneles.eq(i-1);
        var codigo = panel.attr("data-factura");
        if(global_pdf_automatico.EN_PANTALLA[codigo] !== true || !panel.is(":visible"))
            continue;
        var caja    = panel[0].getBoundingClientRect();
        var cargado = (panel.find("iframe").length > 0);
        global_pdf_automatico.ULTIMA_VEZ[codigo] = global_pdf_automatico.RELOJ;
        // El que el usuario abrio con clic y sigue en pantalla va primero: no
        // se lo quita uno automatico.
        candidatos.push({ CODIGO: codigo, ADJUNTO: panel.attr("data-adjunto"), CARGADO: cargado,
            DISTANCIA: (cargado && panel.attr("data-origen") == "clic") ? -1 : Math.abs((caja.top + caja.bottom) / 2 - centro) });
        }
    candidatos.sort(function(a, b)
        {
        return a.DISTANCIA - b.DISTANCIA;
        });
    var elegidos = {};
    var cuantos  = Math.min(candidatos.length, global_pdf_automatico.MAXIMO);
    for(var j=1; j<=cuantos; j++)
        elegidos[candidatos[j-1].CODIGO] = true;
    for(var k=1; k<=cuantos; k++)
        {
        if(candidatos[k-1].CARGADO)
            continue;
        // Se carga y, si con este pasan de MAXIMO, se vacia el que sobra.
        cargar_pdf_factura(candidatos[k-1].CODIGO, candidatos[k-1].ADJUNTO, "auto");
        limitar_pdf_cargados(candidatos[k-1].CODIGO, elegidos);
        }
    }

// Observa los paneles del PDF del detalle que se acaba de pintar y deja la
// casilla como la recuerda el navegador. En un navegador sin
// IntersectionObserver la casilla no se muestra y todo queda con el clic.
function observar_pdf_facturas()
    {
    if(!pdf_automatico_disponible())
        return;
    if(global_pdf_automatico.OBSERVADOR !== null)
        global_pdf_automatico.OBSERVADOR.disconnect();
    global_pdf_automatico.EN_PANTALLA = {};
    global_pdf_automatico.ULTIMA_VEZ  = {};
    $("#id_etiqueta_pdf_automatico").css("display", "inline-flex");
    $("#id_pdf_automatico").prop("checked", global_pdf_automatico.ENCENDIDO);
    $("#id_detalle_consolidado").toggleClass("pdf_automatico", global_pdf_automatico.ENCENDIDO);
    global_pdf_automatico.OBSERVADOR = new IntersectionObserver(function(entradas)
        {
        for(var i=1; i<=entradas.length; i++)
            {
            var panel  = $(entradas[i-1].target);
            var codigo = panel.attr("data-factura");
            global_pdf_automatico.EN_PANTALLA[codigo] = (entradas[i-1].isIntersecting === true);
            // Salio de pantalla porque la plegaron: su visor se vacia.
            if(!entradas[i-1].isIntersecting && !panel.is(":visible"))
                pdf_factura_plegada(codigo);
            }
        revisar_pdf_automatico();
        }, { root: null, rootMargin: "200px 0px", threshold: 0 });
    var paneles = $("#id_detalle_consolidado .pdf_area_factura");
    for(var j=1; j<=paneles.length; j++)
        global_pdf_automatico.OBSERVADOR.observe(paneles[j-1]);
    }

// Cambio de la casilla. Encendida: se cargan los PDF que esten en pantalla.
// Apagada: se vacian los que se cargaron solos; los que el usuario abrio con
// clic se quedan.
function cambiar_pdf_automatico(encendido)
    {
    global_pdf_automatico.ENCENDIDO = encendido;
    guardar_pdf_automatico(encendido);
    $("#id_detalle_consolidado").toggleClass("pdf_automatico", encendido);
    if(encendido)
        {
        revisar_pdf_automatico();
        return;
        }
    var automaticos = $("#id_detalle_consolidado .pdf_area_factura[data-origen='auto']");
    for(var i=1; i<=automaticos.length; i++)
        vaciar_pdf_factura(automaticos.eq(i-1).attr("data-factura"));
    }

// ===== EDICION CELDA POR CELDA DEL GRID DE DETALLE =====
// Delegacion: el HTML del grid se carga por AJAX (id_detalle_consolidado),
// por eso usamos $(document).on() en vez de bind directo.

// Persiste un cambio: PHP valida el campo contra una lista blanca
// (VARIEDAD/LARGO/TALLOSTOTAL/PRECIOUNITARIO).
function guardar_celda_detalle(codigo, campo, valor, callback)
    {
    var url = "funciones_ajax.php?funcion=actualizar_celda_detalle_dsft"
        + "&parametro1=" + codigo
        + "&parametro2=" + encodeURIComponent(campo)
        + "&parametro3=" + encodeURIComponent(valor);
    $.get(url, function(data)
        {
        if(data != "OK")
            messageBox("Error al guardar: " + data);
        if(typeof callback === "function")
            callback();
        });
    }

// Recalculo del PRECIOTOTAL lo hace el servidor en el mismo UPDATE.
// Aqui solo recargamos el grid de esa factura para mostrar el nuevo total.
function recalcular_total_linea(codigo, tr)
    {
    recargar_grid_factura(tr);
    }

// Recarga SOLO el grid de la factura afectada (no todas las tarjetas).
// elemento puede ser un tr, td o cualquier hijo del grid: buscamos hacia
// arriba el ancestro con id="id_grid_factura_*" y extraemos el CODIGO_FF.
function recargar_grid_factura(elemento) 
    {
    var wrapper = $(elemento).closest("[id^='id_grid_factura_']");
    if(wrapper.length == 0)
        return;
    var codigo_ff = wrapper.attr("id").replace("id_grid_factura_", "");
    if(!codigo_ff)
        return;
    recargar_grid_factura_por_codigo(codigo_ff);
    }

// Helper: recargar el grid + los totales (que estan fuera del colapsable)
// de una factura por codigo_ff.
function recargar_grid_factura_por_codigo(codigo_ff)
    {
    // #095: si hay una celda en edicion (o una grabacion en camino) en esta
    // grilla, la recarga espera: nunca le quita el campo al usuario.
    if(grilla_ocupada(codigo_ff))
        {
        global_grilla_recarga[codigo_ff] = true;
        return;
        }
    var url = "funciones_ajax.php?funcion=render_grid_factura_dsft"
        + "&parametro1=" + codigo_ff;
    $.get(url, function(data)
        {
        // Si mientras llegaba la respuesta se abrio una celda, tambien espera.
        if(grilla_ocupada(codigo_ff))
            {
            global_grilla_recarga[codigo_ff] = true;
            return;
            }
        $("#id_grid_factura_" + codigo_ff).html(data);
        // El FULL de la cabecera sale de la grilla recien cargada, y la celda
        // seleccionada se vuelve a pintar (si su linea sigue existiendo).
        var dato_full = $("#id_grid_factura_" + codigo_ff + " .dato_full_factura");
        if(dato_full.length > 0)
            $("#id_full_factura_" + codigo_ff).html(dato_full.html());
        grilla_pintar_seleccion();
        // Refrescar tambien los totales (estan fuera del grid).
        var url_tot = "funciones_ajax.php?funcion=render_totales_factura_dsft"
            + "&parametro1=" + codigo_ff;
        $.get(url_tot, function(data_tot)
            {
            $("#id_totales_factura_" + codigo_ff).html(data_tot);
            });
        actualizar_contador_entregas(codigo_ff);
        actualizar_icono_guia_factura(codigo_ff);
        // Y la celda PEND. del listado: todo lo que pasa por aca (entregas,
        // edicion de lineas, agregar/borrar caja o linea, producto por caja,
        // regenerar, mover medidas) puede cambiar los pendientes.
        actualizar_pendientes_consolidado(global_codigo_seleccionado);
        // Y la seccion PACKING POR GUIA: asignar o quitar la guia de una caja o
        // de una factura, borrar o agregar cajas y regenerar cambian las cajas
        // de cada guia.
        cargar_packing_guias();
        });
    }

function eliminar_linea_detalle(codigo_detalle, codigo_ff)
    {
    $("#id_dialog_confirma_factura").html(
        "<p>Eliminar esta linea del detalle?</p>");
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 350,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "Eliminar",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    var url = "funciones_ajax.php?funcion=eliminar_linea_detalle_dsft"
                        + "&parametro1=" + codigo_detalle;
                    $.get(url, function(data)
                        {
                        if(data == "OK")
                            {
                            // Si era la ultima linea de la caja, se borro tambien
                            // su registro (y con el su entrega y su guia), asi que
                            // hay que refrescar el contador y el icono de guia.
                            recargar_grid_factura_por_codigo(codigo_ff);
                            }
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

// Agrega una linea adicional a una caja existente (mismo NUMEROCAJA y
// TIPOCAJA). Se invoca desde el icono "+" verde en la primera linea de
// cada caja.
function agregar_linea_a_caja(codigo_ff, numero_caja, tipo_caja)
    {
    var url = "funciones_ajax.php?funcion=agregar_linea_a_caja_dsft"
        + "&parametro1=" + codigo_ff
        + "&parametro2=" + numero_caja
        + "&parametro3=" + encodeURIComponent(tipo_caja);
    $.get(url, function(data)
        {
        // Por recargar_grid_factura_por_codigo: refresca tambien los totales,
        // el contador de entregas, el icono de guia y la celda PEND.
        if(data == "OK")
            recargar_grid_factura_por_codigo(codigo_ff);
        else
            messageBox(data);
        });
    }

// Agrega una caja NUEVA: abre un dialog para que la usuaria elija el
// tipo (HB/QB/EB; #100: el octavo es siempre EB; #104: ya no hay FB, el full
// es una medida y no una caja), y luego crea la primera linea de esa caja.
function agregar_caja_detalle(codigo_ff)
    {
    var html_dialog = '<p>Tipo de caja:</p>'
        + '<select id="id_select_tipo_caja_nueva" style="width:100%;">'
        + '<option value="HB">HB (Half Box = 0.5)</option>'
        + '<option value="QB">QB (Quarter Box = 0.25)</option>'
        + '<option value="EB">EB (Eighth Box = 0.125)</option>'
        + '</select>';
    $("#id_dialog_confirma_factura").html(html_dialog);
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 350,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "Crear",
                class: 'cancelButton',
                click: function()
                    {
                    var tipo = $("#id_select_tipo_caja_nueva").val();
                    $(this).dialog("close");
                    var url = "funciones_ajax.php?funcion=agregar_caja_detalle_dsft"
                        + "&parametro1=" + codigo_ff
                        + "&parametro2=" + encodeURIComponent(tipo);
                    $.get(url, function(data)
                        {
                        // Caja nueva: cambia el contador X/Y de entregas, el
                        // icono de guia y la celda PEND., no solo el grid.
                        if(data == "OK")
                            recargar_grid_factura_por_codigo(codigo_ff);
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

// ===== NUMERAR UNA LINEA SIN NUMERO DE CAJA (#073) =====
// Doble clic en el "S/N" de la columna FB. El servidor arma el contenido (las
// cajas de la factura y "Caja nueva"); la linea toma el TIPOCAJA de la caja
// elegida, o el tipo elegido si es una caja nueva.
$(document).on("dblclick", ".celda_sin_caja", function()
    {
    if(en_modo_seleccion(this))
        return;
    numerar_linea_caja($(this).data("codigo"), $(this).data("ff"));
    });

function numerar_linea_caja(codigo_linea, codigo_ff)
    {
    codigo_linea = parseInt(codigo_linea);
    codigo_ff    = parseInt(codigo_ff);
    if(!(codigo_linea > 0) || !(codigo_ff > 0))
        return;
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=render_numerar_linea_dsft"
        + "&parametro1=" + codigo_linea;
    $.get(url, function(data)
        {
        $("#id_espera").hide();
        if(!data || data.substring(0, 6) == "ERROR:")
            {
            messageBox(escapar_html_dsft(data || "ERROR: No se pudo leer la línea"));
            recargar_grid_factura_por_codigo(codigo_ff);
            return;
            }
        $("#id_dialog_numerar_linea").html(data);
        $("#id_dialog_numerar_linea").dialog(
            {
            modal: true,
            width: 400,
            dialogClass: 'myTitleClass',
            buttons:
                [
                    {
                    text: "Grabar",
                    class: 'cancelButton',
                    click: function()
                        {
                        var mensaje = valida_numerar_linea();
                        if(mensaje != "OK")
                            {
                            messageBox(mensaje);
                            return;
                            }
                        var numero_caja = $("#id_numerar_caja").val();
                        var tipo_caja   = (numero_caja == "0") ? $("#id_numerar_tipo").val() : "";
                        $(this).dialog("close");
                        ejecutar_numerar_linea(codigo_linea, codigo_ff, numero_caja, tipo_caja);
                        }
                    },
                    {
                    text: "Cancelar",
                    click: function() { $(this).dialog("close"); }
                    }
                ]
            });
        });
    }

// El tipo de caja solo se pide para la caja nueva.
function numerar_linea_cambio_caja()
    {
    if($("#id_numerar_caja").val() == "0")
        $("#id_numerar_fila_tipo").show();
    else
        $("#id_numerar_fila_tipo").hide();
    }

// Mismos mensajes que numerar_linea_caja_dsft en el servidor.
function valida_numerar_linea()
    {
    var numero_caja = $("#id_numerar_caja").val();
    if(numero_caja == null || numero_caja == "")
        return "Por favor seleccione una caja";
    if(numero_caja == "0" && ($("#id_numerar_tipo").val() == null || $("#id_numerar_tipo").val() == ""))
        return "Por favor seleccione el tipo de la caja nueva";
    return "OK";
    }

// Graba la numeracion y recarga la factura: la caja sin numero deja de contar
// en E y G, y el contador X/Y, el icono # y los pendientes se repintan.
function ejecutar_numerar_linea(codigo_linea, codigo_ff, numero_caja, tipo_caja)
    {
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=numerar_linea_caja_dsft"
        + "&parametro1=" + codigo_linea
        + "&parametro2=" + encodeURIComponent(numero_caja)
        + "&parametro3=" + encodeURIComponent(tipo_caja);
    $.get(url, function(data)
        {
        $("#id_espera").hide();
        var partes = data.split("|");
        if(partes[0] != "OK")
            messageBox(escapar_html_dsft(data));
        recargar_grid_factura_por_codigo(codigo_ff);
        });
    }

// ===== RESTAURAR FACTURA AL ORIGINAL DE LA IA =====
// Reusa el JSON guardado en factura_finca.RESPUESTACLAUDE (no llama de
// nuevo a Claude): elimina el detalle actual y lo recrea desde el JSON.
// Es instantaneo, no requiere polling.
// Antes de regenerar: si la factura tiene cajas confirmadas, avisar, porque
// al rehacer las lineas se pueden perder esas confirmaciones.
function regenerar_factura(codigo_ff, codigo_adj, nombre_adj)
    {
    // El texto lo arma el servidor: cuenta las cajas entregadas Y las que tienen
    // guia asignada. Respuesta vacia = no hay nada que advertir.
    var url = "funciones_ajax.php?funcion=render_aviso_regenerar_dsft"
        + "&parametro1=" + codigo_ff;
    $.get(url, function(aviso)
        {
        if($.trim(aviso) == "")
            {
            dialog_restaurar_factura(codigo_ff, codigo_adj, nombre_adj);
            return;
            }
        $("#id_dialog_confirma_factura").html(aviso);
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
                        dialog_restaurar_factura(codigo_ff, codigo_adj, nombre_adj);
                        }
                    },
                    {
                    text: "NO",
                    click: function() { $(this).dialog("close"); }
                    }
                ]
            });
        });
    }

function dialog_restaurar_factura(codigo_ff, codigo_adj, nombre_adj)
    {
    $("#id_dialog_confirma_factura").html(
        "<p>Restaurar factura <strong>" + escapar_html_dsft(nombre_adj) + "</strong> al original de la IA?</p>"
        + "<p style='color:#88010e;'>Esto eliminara las modificaciones manuales y restaurara "
        + "los datos exactos que extrajo la IA originalmente.</p>"
        + "<p>Las ediciones manuales se perderan.</p>"
        ); 
    $("#id_dialog_confirma_factura").dialog(
        {
        modal: true,
        width: 450,
        dialogClass: 'myTitleClass',
        buttons:
            [
                {
                text: "Restaurar",
                class: 'cancelButton',
                click: function()
                    {
                    $(this).dialog("close");
                    ejecutar_regeneracion(codigo_ff, codigo_adj, nombre_adj);
                    }
                },
                {
                text: "Cancelar",
                click: function() { $(this).dialog("close"); }
                }
            ]
        });
    }
 
function ejecutar_regeneracion(codigo_ff, codigo_adj, nombre_adj)
    {
    var url = "funciones_ajax.php?funcion=regenerar_detalle_factura_dsft"
        + "&parametro1=" + codigo_ff;
    $.get(url, function(data)
        {
        var partes = data.split("|");
        if(partes[0] == "OK")
            {
            messageBox("Factura restaurada al original de la IA ("
                + partes[1] + " lineas).");
            // Recargar el grid de esta factura. Por recargar_grid_factura_por_codigo
            // y no a mano, para que se refresquen tambien el contador de entregas
            // y el icono de guia, que viven FUERA del grid y acaban de cambiar.
            recargar_grid_factura_por_codigo(codigo_ff);
            // Scroll al grid restaurado.
            $("html, body").animate(
                {
                scrollTop: $("#id_grid_factura_" + codigo_ff).offset().top - 50
                }, 300);
            }
        else
            {
            // El servidor ya manda "ERROR: ...": sin otro "Error: " delante.
            messageBox(escapar_html_dsft(data));
            }
        });
    }

// Doble-click en celda PROD: abre un Select2 inline con los tipos de producto.
// Al elegir, cambia el PRODUCTO de TODAS las lineas de esa caja; en una linea
// sin numero de caja, solo el de esa linea.
$(document).on("dblclick", ".celda_prod", function()
    {
    // En modo seleccion el clic marca la linea: no se abre el editor.
    if(en_modo_seleccion(this))
        return;
    var td = $(this);
    if(td.find("select").length > 0)
        return; // ya editando

    var select_html = '<select class="select_prod_inline" style="width:100%; font-size:10px;">'
        + '<option value="">-- TIPO --</option>'
        + global_opciones_tipos_producto
        + '</select>';
    td.html(select_html);
    td.find(".select_prod_inline").select2(
        {
        width: '100%',
        dropdownAutoWidth: true
        }).select2("open");
    });

// Al elegir un tipo en el select inline: guardar y recargar el grid.
$(document).on("change", ".select_prod_inline", function()
    {
    var td          = $(this).closest(".celda_prod");
    var codigo_ff   = td.data("ff");
    var numero_caja = td.data("caja");
    var codigo_tipo = $(this).val();

    if(!codigo_tipo || codigo_tipo == "")
        {
        recargar_grid_factura_por_codigo(codigo_ff);
        return;
        }

    // Una linea sin numero de caja (data-caja 0) cambia sola: va su CODIGO
    // en parametro4 (#073).
    var url = "funciones_ajax.php?funcion=cambiar_producto_caja_dsft"
        + "&parametro1=" + codigo_ff
        + "&parametro2=" + numero_caja
        + "&parametro3=" + codigo_tipo
        + "&parametro4=" + (parseInt(td.data("codigo")) || 0);
    $.get(url, function(data)
        {
        if(data == "OK")
            recargar_grid_factura_por_codigo(codigo_ff);
        else
            {
            messageBox(escapar_html_dsft(data));
            recargar_grid_factura_por_codigo(codigo_ff);
            }
        });
    });

// ===== #095: EDICION DE LA GRILLA DE UNA FACTURA =====
// Una sola celda en edicion a la vez (global_grilla_edicion). Al abrir otra, la
// anterior termina primero (graba si cambio). La respuesta de una grabacion
// repinta solo las celdas de su linea y la linea de totales: nunca reemplaza
// la grilla. Si otra accion necesita recargar la grilla entera
// (recargar_grid_factura_por_codigo), espera a que no haya ninguna celda en
// edicion ni grabaciones en camino en esa factura. Los campos son de texto: el
// programa valida (numero_grilla), con coma o punto decimal.
// Ademas, una celda "seleccionada" que se mueve con las flechas, como en una
// hoja de calculo (#095, punto 8): entran FB (en la primera linea de cada
// caja), VARIETY, las medidas y ST PR.
var global_grilla_edicion   = null;   // {td, codigo, ff, campo, cm, original, origen, origen_texto}
var global_grilla_seleccion = null;   // {ff, codigo, campo, cm}
var global_grilla_grabando  = {};     // codigo de factura -> grabaciones en camino
var global_grilla_recarga   = {};     // codigo de factura -> hay una recarga esperando
var global_grilla_orden     = {};     // codigo de linea -> numero de su ultima grabacion
var global_grilla_cola      = {};     // codigo de factura -> grabaciones que esperan su turno
var global_grilla_enviando  = {};     // codigo de factura -> hay un pedido de grabacion en camino

// Valida un numero escrito o pegado en una celda: tipo "PRECIO" (coma o punto
// decimal) o "CANTIDAD" (entero). Se quitan los espacios y el "$" de alrededor.
// Los mismos mensajes que numero_grilla_dsft en el servidor.
function numero_grilla(texto, tipo)
    {
    var respuesta = {error: "", vacio: false, valor: 0, texto: ""};
    texto = String(texto === null || texto === undefined ? "" : texto).replace(/[\s\u00a0$]/g, "");
    if(texto == "")
        {
        respuesta.vacio = true;
        return respuesta;
        }
    if(tipo == "PRECIO")
        {
        if(!/^-?(?:[0-9]+(?:[.,][0-9]*)?|[.,][0-9]+)$/.test(texto))
            {
            respuesta.error = "Escriba un precio válido";
            return respuesta;
            }
        respuesta.valor = parseFloat(texto.replace(",", "."));
        if(respuesta.valor < 0)
            {
            respuesta.error = "El precio no puede ser negativo";
            return respuesta;
            }
        respuesta.texto = texto.replace(",", ".");
        return respuesta;
        }
    if(!/^-?[0-9]+(?:[.,]0*)?$/.test(texto))
        {
        respuesta.error = "Escriba una cantidad válida";
        return respuesta;
        }
    respuesta.valor = parseInt(texto, 10);
    if(respuesta.valor < 0 || texto.charAt(0) == "-")
        {
        respuesta.error = "La cantidad no puede ser negativa";
        return respuesta;
        }
    respuesta.texto = String(respuesta.valor);
    return respuesta;
    }

// El codigo de la factura de una celda (sale del envoltorio de su grilla).
function grilla_factura_de(elemento)
    {
    var envoltura = $(elemento).closest("[id^='id_grid_factura_']");
    if(envoltura.length == 0)
        return 0;
    return parseInt(envoltura.attr("id").replace("id_grid_factura_", ""), 10) || 0;
    }

// Que celda es: {campo, cm}. campo: FB, VARIEDAD, CM o PRECIOUNITARIO.
function grilla_clave_celda(td)
    {
    if(td.hasClass("celda_fb"))
        return {campo: "FB", cm: 0};
    return {campo: String(td.data("field")), cm: parseInt(td.data("cm"), 10) || 0};
    }

// Las celdas del recorrido de una fila, de izquierda a derecha.
function grilla_celdas_fila(tr)
    {
    return tr.children("td.celda_fb, td.celda_editable");
    }

// La celda (codigo de linea, campo, medida) dentro de la grilla de una factura.
function grilla_buscar_celda(codigo_ff, codigo, campo, cm)
    {
    var tr = $("#id_grid_factura_" + codigo_ff + " tr[data-codigo='" + codigo + "']");
    if(tr.length == 0)
        return $();
    if(campo == "FB")
        return tr.children("td.celda_fb");
    if(campo == "CM")
        return tr.children("td.celda_cm[data-cm='" + cm + "']");
    return tr.children("td.celda_editable[data-field='" + campo + "']");
    }

function grilla_celda_seleccionada()
    {
    if(!global_grilla_seleccion)
        return $();
    return grilla_buscar_celda(global_grilla_seleccion.ff, global_grilla_seleccion.codigo, global_grilla_seleccion.campo, global_grilla_seleccion.cm);
    }

// Deja una celda como la seleccionada (borde) y la trae a la vista si hace falta.
function grilla_seleccionar(td)
    {
    $(".celda_seleccionada").removeClass("celda_seleccionada");
    if(!td || td.length == 0)
        {
        global_grilla_seleccion = null;
        return;
        }
    var clave = grilla_clave_celda(td);
    global_grilla_seleccion = {ff: grilla_factura_de(td), codigo: parseInt(td.closest("tr").data("codigo"), 10) || 0, campo: clave.campo, cm: clave.cm};
    td.addClass("celda_seleccionada");
    if(td[0].scrollIntoView)
        td[0].scrollIntoView({block: "nearest", inline: "nearest"});
    }

// Despues de recargar una grilla: vuelve a pintar la seleccion. Si la linea ya
// no existe, queda sin seleccion.
function grilla_pintar_seleccion()
    {
    if(!global_grilla_seleccion)
        return;
    var td = grilla_celda_seleccionada();
    $(".celda_seleccionada").removeClass("celda_seleccionada");
    if(td.length == 0)
        {
        global_grilla_seleccion = null;
        return;
        }
    td.addClass("celda_seleccionada");
    }

// Mueve la seleccion una celda (columnas, filas). En el borde no hace nada.
function grilla_mover(columnas, filas)
    {
    var td = grilla_celda_seleccionada();
    if(td.length == 0)
        return false;
    var tr = td.closest("tr");
    if(columnas != 0)
        {
        var celdas = grilla_celdas_fila(tr);
        var indice = celdas.index(td) + columnas;
        if(indice < 0 || indice >= celdas.length)
            return false;
        grilla_seleccionar(celdas.eq(indice));
        return true;
        }
    var lineas   = tr.closest("table").find("tr[data-codigo]");
    var posicion = lineas.index(tr);
    var clave    = grilla_clave_celda(td);
    var codigo_ff = grilla_factura_de(td);
    for(var paso=1; paso<=lineas.length; paso++)
        {
        var destino = posicion + filas * paso;
        if(destino < 0 || destino >= lineas.length)
            return false;
        var celda = grilla_buscar_celda(codigo_ff, lineas.eq(destino).data("codigo"), clave.campo, clave.cm);
        if(celda.length > 0)
            {
            grilla_seleccionar(celda);
            return true;
            }
        // La columna FB solo existe en la primera linea de cada caja: se sigue
        // hasta la proxima. En las demas columnas no deberia pasar.
        if(clave.campo != "FB")
            return false;
        }
    return false;
    }

// Tab: a la celda con valor de la derecha (VARIETY, la medida donde estan los
// tallos, ST PR); al final de la fila, a la primera de la fila siguiente.
// Mayus+Tab, lo mismo hacia la izquierda.
function grilla_mover_tab(atras)
    {
    var td = grilla_celda_seleccionada();
    if(td.length == 0)
        return false;
    var tr     = td.closest("tr");
    var lineas = tr.closest("table").find("tr[data-codigo]");
    var fila   = lineas.index(tr);
    var celdas = grilla_celdas_fila(tr);
    var indice = celdas.index(td);
    for(var vuelta=1; vuelta<=2; vuelta++)
        {
        for(var paso=1; paso<=celdas.length; paso++)
            {
            indice += atras ? -1 : 1;
            if(indice < 0 || indice >= celdas.length)
                break;
            var celda = celdas.eq(indice);
            if(celda.hasClass("celda_fb"))
                continue;
            if(celda.data("field") != "CM" || $.trim(celda.text()) != "")
                {
                grilla_seleccionar(celda);
                return true;
                }
            }
        // Fin de la fila: a la fila de al lado, por su primer o su ultimo extremo.
        fila += atras ? -1 : 1;
        if(fila < 0 || fila >= lineas.length)
            return false;
        celdas = grilla_celdas_fila(lineas.eq(fila));
        indice = atras ? celdas.length : -1;
        }
    return false;
    }

// Si la grilla de una factura esta ocupada: una celda en edicion o una
// grabacion en camino. Mientras tanto no se la recarga.
function grilla_ocupada(codigo_ff)
    {
    if(global_grilla_edicion && global_grilla_edicion.ff == codigo_ff)
        return true;
    return (global_grilla_grabando[codigo_ff] || 0) > 0;
    }

// Cuando la grilla queda libre: se hace la recarga que estaba esperando.
function grilla_quedo_libre(codigo_ff)
    {
    if(grilla_ocupada(codigo_ff) || !global_grilla_recarga[codigo_ff])
        return;
    delete global_grilla_recarga[codigo_ff];
    recargar_grid_factura_por_codigo(codigo_ff);
    }

// Abre la edicion de una celda (VARIETY, una medida o ST PR). texto_inicial:
// sin el, el campo trae el valor actual seleccionado; con el, lo reemplaza
// (cuando se empieza a escribir sobre la celda seleccionada).
function grilla_abrir(td, texto_inicial)
    {
    if(!td || td.length == 0 || en_modo_seleccion(td))
        return;
    if(global_grilla_edicion && global_grilla_edicion.td[0] === td[0])
        return;
    // La anterior termina primero.
    if(global_grilla_edicion)
        grilla_cerrar(true);
    // Si la celda ya no esta en la pagina (se recargo la grilla), nada.
    if(!$.contains(document.documentElement, td[0]))
        return;
    var clave   = grilla_clave_celda(td);
    var tr      = td.closest("tr");
    var edicion = {td: td, codigo: parseInt(tr.data("codigo"), 10) || 0, ff: grilla_factura_de(td), campo: clave.campo, cm: clave.cm,
                   original: $.trim(td.text()), origen: null, origen_texto: ""};
    var valor   = edicion.original;
    var campo_html = "";
    if(clave.campo == "CM")
        {
        // La linea tiene sus tallos en UNA sola medida: al abrir otra columna,
        // los tallos se mueven a ella (si se cancela, vuelven a su medida).
        var celdas = tr.children("td.celda_cm");
        for(var i=1; i<=celdas.length; i++)
            {
            var celda = celdas.eq(i-1);
            var texto = $.trim(celda.text());
            if(celda[0] !== td[0] && texto != "" && !isNaN(texto))
                {
                edicion.origen       = celda;
                edicion.origen_texto = texto;
                }
            }
        if(edicion.origen)
            {
            valor = edicion.origen_texto;
            edicion.origen.text("");
            }
        campo_html = '<input type="text" inputmode="numeric" autocomplete="off" class="input_grilla" style="width:45px; font-size:11px; text-align:center;">';
        }
    else if(clave.campo == "PRECIOUNITARIO")
        campo_html = '<input type="text" inputmode="decimal" autocomplete="off" class="input_grilla" style="width:60px; font-size:11px; text-align:right;">';
    else if(clave.campo == "VARIEDAD")
        campo_html = '<input type="text" autocomplete="off" class="input_grilla" style="width:100%; font-size:11px;">';
    else if(clave.campo == "FB" && texto_inicial !== undefined)
        {
        // #104 (A2): escribir los fulles sobre la celda FB corrige por cuantas
        // cajas vale el renglon (con el tipo que ya tiene la caja).
        edicion.cantidad = true;
        edicion.tipo     = String(td.attr("data-tipo") || "").toUpperCase();
        edicion.caja     = parseInt(td.attr("data-caja"), 10) || 0;
        edicion.cajas    = parseInt(td.attr("data-cajas"), 10) || 1;
        campo_html = '<input type="text" inputmode="decimal" autocomplete="off" class="input_grilla" style="width:40px; font-size:11px; text-align:center;">';
        }
    else
        return;
    global_grilla_edicion = edicion;
    grilla_seleccionar(td);
    td.html(campo_html);
    var campo = td.find("input");
    campo.val((texto_inicial !== undefined) ? texto_inicial : valor);
    campo.focus();
    if(texto_inicial === undefined)
        campo.select();
    }

// Termina la edicion abierta. grabar = true: valida y graba si el valor
// cambio; false: cancela y deja todo como estaba.
function grilla_cerrar(grabar)
    {
    var edicion = global_grilla_edicion;
    if(!edicion)
        return;
    // Antes que nada: asi el blur que provoca quitar el campo no hace nada.
    global_grilla_edicion = null;
    var texto    = edicion.td.find("input, select").val();
    // #104 (A2): los fulles escritos en la celda FB tienen su propia grabacion.
    if(edicion.campo == "FB" && edicion.cantidad)
        {
        grilla_cerrar_cantidad_cajas(edicion, grabar, texto);
        return;
        }
    var mensaje  = "";
    var valor    = null;
    var mostrado = "";
    if(grabar && edicion.campo == "VARIEDAD")
        {
        mostrado = $.trim(String(texto === null || texto === undefined ? "" : texto)).toUpperCase();
        if(mostrado != "" && mostrado != edicion.original)
            valor = mostrado;
        }
    else if(grabar && edicion.campo == "PRECIOUNITARIO")
        {
        var precio = numero_grilla(texto, "PRECIO");
        mensaje = precio.error;
        if(!precio.vacio && precio.error == "" && $.trim(String(texto)) != edicion.original)
            {
            valor    = precio.texto;
            mostrado = formato_numero_dsft(precio.valor, 2);
            }
        }
    else if(grabar && edicion.campo == "CM")
        {
        var cantidad = numero_grilla(texto, "CANTIDAD");
        mensaje = cantidad.error;
        // Sin mover de medida y con el mismo numero: no cambio nada.
        if(!cantidad.vacio && cantidad.error == "" && (edicion.origen || cantidad.texto != edicion.original))
            {
            valor    = cantidad.texto;
            mostrado = (cantidad.valor == 0) ? "" : cantidad.texto;
            }
        }
    if(valor === null)
        {
        // Cancelado, vacio, sin cambios o no valido: vuelve el valor anterior
        // (y los tallos a su medida).
        edicion.td.text(edicion.original);
        if(edicion.origen)
            edicion.origen.text(edicion.origen_texto);
        if(mensaje != "")
            messageBox(mensaje);
        grilla_quedo_libre(edicion.ff);
        return;
        }
    edicion.td.text(mostrado);
    grilla_grabar(edicion, valor);
    }

// Graba una celda. La respuesta trae la linea y los totales: se repintan sin
// tocar ninguna celda que este en edicion.
function grilla_grabar(edicion, valor)
    {
    // Las grabaciones de una factura salen de a una y en el orden en que se
    // hicieron: si dos pedidos viajaran a la vez podrian llegar al servidor
    // cruzados y quedaria grabado el valor mas viejo.
    var codigo_ff = edicion.ff;
    global_grilla_grabando[codigo_ff] = (global_grilla_grabando[codigo_ff] || 0) + 1;
    global_grilla_orden[edicion.codigo] = (global_grilla_orden[edicion.codigo] || 0) + 1;
    if(!global_grilla_cola[codigo_ff])
        global_grilla_cola[codigo_ff] = [];
    global_grilla_cola[codigo_ff].push({edicion: edicion, valor: valor, orden: global_grilla_orden[edicion.codigo]});
    grilla_enviar_siguiente(codigo_ff);
    }

// Envia la grabacion que sigue en la cola de una factura, si no hay otra en camino.
function grilla_enviar_siguiente(codigo_ff)
    {
    if(global_grilla_enviando[codigo_ff] || !global_grilla_cola[codigo_ff] || global_grilla_cola[codigo_ff].length == 0)
        return;
    global_grilla_enviando[codigo_ff] = true;
    var turno   = global_grilla_cola[codigo_ff].shift();
    var edicion = turno.edicion;
    var valor   = turno.valor;
    var orden   = turno.orden;
    var url = "funciones_ajax.php?funcion=grabar_celda_grilla_dsft"
        + "&parametro1=" + edicion.codigo
        + "&parametro2=" + encodeURIComponent(edicion.campo)
        + "&parametro3=" + encodeURIComponent(valor)
        + "&parametro4=" + edicion.cm;
    $.get(url)
        .done(function(data)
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
            if(!respuesta || respuesta.OK != 1)
                {
                // No se grabo: se avisa y la grilla vuelve a su estado real en
                // cuanto quede libre.
                messageBox(escapar_html_dsft((respuesta && respuesta.MENSAJE) ? respuesta.MENSAJE : "No se pudo grabar el cambio"));
                global_grilla_recarga[codigo_ff] = true;
                return;
                }
            // Solo la respuesta de la ultima grabacion de esa linea la repinta.
            if(orden == global_grilla_orden[edicion.codigo])
                grilla_pintar_linea(respuesta.LINEA, respuesta.TOTALES);
            })
        .fail(function()
            {
            messageBox("No se pudo grabar el cambio");
            global_grilla_recarga[codigo_ff] = true;
            })
        .always(function()
            {
            global_grilla_grabando[codigo_ff] = Math.max(0, (global_grilla_grabando[codigo_ff] || 0) - 1);
            global_grilla_enviando[codigo_ff] = false;
            grilla_enviar_siguiente(codigo_ff);
            grilla_quedo_libre(codigo_ff);
            // PEND. del listado, el icono de balance y la etiqueta de la
            // tarjeta (lineas sin medida, factura que deja de cuadrar...): en
            // cuanto no queda ninguna grabacion en camino.
            var en_camino = 0;
            var facturas  = Object.keys(global_grilla_grabando);
            for(var i=1; i<=facturas.length; i++)
                en_camino += global_grilla_grabando[facturas[i-1]] || 0;
            if(en_camino == 0 && typeof actualizar_pendientes_consolidado === "function")
                actualizar_pendientes_consolidado(global_codigo_seleccionado);
            });
    }

// Repinta las celdas de UNA linea con lo que devolvio el servidor, y la linea
// de totales de su factura. No toca la celda que este en edicion ni, si se
// estan moviendo los tallos de esa linea, sus celdas de medida.
function grilla_pintar_linea(linea, totales)
    {
    if(!linea)
        return;
    var tr = $("#id_grid_factura_" + linea.FF + " tr[data-codigo='" + linea.CODIGO + "']");
    if(tr.length > 0)
        {
        var en_edicion = (global_grilla_edicion && global_grilla_edicion.codigo == linea.CODIGO) ? global_grilla_edicion : null;
        var celdas     = tr.children("td");
        for(var i=1; i<=celdas.length; i++)
            {
            var td    = celdas.eq(i-1);
            var campo = td.data("field");
            if(en_edicion && en_edicion.td[0] === td[0])
                continue;
            if(campo == "VARIEDAD")
                td.text(linea.VARIEDAD);
            else if(campo == "PRECIOUNITARIO")
                td.text(linea.PRECIO);
            else if(campo == "PRECIOTOTAL")
                td.text(linea.TOTAL);
            else if(campo == "CM" && !(en_edicion && en_edicion.campo == "CM"))
                td.text((parseInt(td.data("cm"), 10) == parseInt(linea.LARGO, 10)) ? linea.TALLOS : "");
            }
        }
    // La linea de totales trae dos datos que se editan con un clic (CAJAS y
    // TOTAL): si uno esta abierto, no se la reemplaza.
    var bloque = $("#id_totales_factura_" + linea.FF);
    if(totales && bloque.length > 0 && bloque.find("input").length == 0)
        bloque.html(totales);
    }

// La lista de tipos de caja sobre la celda FB: "HB - 0.5", "QB - 0.25",
// "EB - 0.125" (#104: sin FB, que no es una caja). Enter o clic en una opcion
// graba; Escape o salir de la lista cancela. El tipo es de la caja: cambia en
// todas sus lineas. Una caja guardada como FB no trae ninguna opcion elegida.
function grilla_abrir_tipo_caja(td)
    {
    if(!td || td.length == 0 || en_modo_seleccion(td))
        return;
    if(global_grilla_edicion && global_grilla_edicion.td[0] === td[0])
        return;
    if(global_grilla_edicion)
        grilla_cerrar(true);
    if(!$.contains(document.documentElement, td[0]))
        return;
    var tipo = String(td.data("tipo") || "").toUpperCase();
    if(tipo == "OB")
        tipo = "EB";
    var tipos = [["HB", "0.5"], ["QB", "0.25"], ["EB", "0.125"]];
    var lista = '<span style="position:relative; display:inline-block; width:100%; height:14px;">'
        + '<select class="select_fb_inline" size="3" style="position:absolute; left:0; top:-2px; z-index:50; font-size:11px; min-width:86px; background:#fff; border:1px solid #88010e;">';
    for(var i=1; i<=tipos.length; i++)
        lista += '<option value="' + tipos[i-1][0] + '"' + (tipos[i-1][0] == tipo ? ' selected' : '') + '>' + tipos[i-1][0] + ' \u2014 ' + tipos[i-1][1] + '</option>';
    lista += '</select></span>';
    global_grilla_edicion = {td: td, codigo: parseInt(td.closest("tr").data("codigo"), 10) || 0, ff: grilla_factura_de(td), campo: "FB", cm: 0,
                             original: $.trim(td.text()), origen: null, origen_texto: "", tipo: tipo, caja: parseInt(td.data("caja"), 10) || 0};
    grilla_seleccionar(td);
    td.html(lista);
    td.find("select").focus();
    }

// Graba el tipo elegido en la lista de la celda FB (o cierra sin grabar).
function grilla_cerrar_tipo_caja(grabar)
    {
    var edicion = global_grilla_edicion;
    if(!edicion || edicion.campo != "FB" || edicion.cantidad)
        return;
    global_grilla_edicion = null;
    var tipo = String(edicion.td.find("select").val() || "");
    edicion.td.text(edicion.original);
    if(!grabar || tipo == "" || tipo == edicion.tipo)
        {
        grilla_quedo_libre(edicion.ff);
        return;
        }
    var codigo_ff = edicion.ff;
    global_grilla_grabando[codigo_ff] = (global_grilla_grabando[codigo_ff] || 0) + 1;
    var url = "funciones_ajax.php?funcion=cambiar_tipo_caja_dsft"
        + "&parametro1=" + codigo_ff
        + "&parametro2=" + edicion.caja
        + "&parametro3=" + encodeURIComponent(tipo);
    $.get(url)
        .done(function(data)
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
            if(!respuesta || respuesta.OK != 1)
                messageBox(escapar_html_dsft((respuesta && respuesta.MENSAJE) ? respuesta.MENSAJE : "No se pudo cambiar el tipo de caja"));
            // La columna FB de la caja, el FULL de la cabecera, el contador de
            // cajas y PACKING POR GUIA salen de la grilla recargada.
            global_grilla_recarga[codigo_ff] = true;
            })
        .fail(function()
            {
            messageBox("No se pudo cambiar el tipo de caja");
            global_grilla_recarga[codigo_ff] = true;
            })
        .always(function()
            {
            global_grilla_grabando[codigo_ff] = Math.max(0, (global_grilla_grabando[codigo_ff] || 0) - 1);
            grilla_quedo_libre(codigo_ff);
            });
    }

// #104 (A2): revisa los fulles escritos en la celda FB contra el tipo de la
// caja: cajas = fulles / valor del tipo (HB 0.5, QB 0.25, EB 0.125; FB 1 en las
// cajas viejas), un entero de 1 a 60. Devuelve {error, cajas, escrito}. Los
// mismos mensajes que cambiar_cantidad_cajas_dsft en el servidor.
function fulles_grilla(texto, tipo, caja)
    {
    var respuesta = {error: "", cajas: 0, escrito: ""};
    var escrito   = String(texto === null || texto === undefined ? "" : texto).replace(/[\s\u00a0$]/g, "");
    var valores   = {FB: 1, HB: 0.5, QB: 0.25, EB: 0.125, OB: 0.125};
    respuesta.escrito = escrito.replace(",", ".");
    if(!/^(?:[0-9]+(?:[.,][0-9]*)?|[.,][0-9]+)$/.test(escrito) || !(parseFloat(respuesta.escrito) > 0))
        {
        respuesta.error = "Escriba los fulles de la caja (por ejemplo 2.5)";
        return respuesta;
        }
    if(!valores[tipo])
        {
        respuesta.error = "La caja " + caja + " no tiene tipo: elija primero el tipo (doble clic).";
        return respuesta;
        }
    var cajas  = parseFloat(respuesta.escrito) / valores[tipo];
    var entero = Math.round(cajas);
    if(Math.abs(cajas - entero) > 0.0005 || entero < 1)
        {
        respuesta.error = respuesta.escrito + " no es un número entero de cajas " + tipo + ". Si son cajas de otro tipo, cambie primero el tipo.";
        return respuesta;
        }
    if(entero > 60)
        {
        respuesta.error = respuesta.escrito + " serían " + entero + " cajas " + tipo + ": un renglón vale por 60 cajas como máximo.";
        return respuesta;
        }
    respuesta.cajas = entero;
    return respuesta;
    }

// #104 (A2): termina la edicion de los fulles de la celda FB. Si el numero es
// valido y cambia la cantidad de cajas, la graba; la columna FB, Pzs, el FULL y
// las PIEZAS de los totales, el contador de cajas y PACKING POR GUIA salen de
// la grilla recargada.
function grilla_cerrar_cantidad_cajas(edicion, grabar, texto)
    {
    edicion.td.text(edicion.original);
    var escrito = String(texto === null || texto === undefined ? "" : texto).replace(/[\s\u00a0$]/g, "");
    if(!grabar || escrito == "")
        {
        grilla_quedo_libre(edicion.ff);
        return;
        }
    var revision = fulles_grilla(escrito, edicion.tipo, edicion.caja);
    if(revision.error != "")
        {
        messageBox(escapar_html_dsft(revision.error));
        grilla_quedo_libre(edicion.ff);
        return;
        }
    if(revision.cajas == edicion.cajas)
        {
        grilla_quedo_libre(edicion.ff);
        return;
        }
    var codigo_ff = edicion.ff;
    global_grilla_grabando[codigo_ff] = (global_grilla_grabando[codigo_ff] || 0) + 1;
    var url = "funciones_ajax.php?funcion=cambiar_cantidad_cajas_dsft"
        + "&parametro1=" + codigo_ff
        + "&parametro2=" + edicion.caja
        + "&parametro3=" + encodeURIComponent(revision.escrito);
    $.get(url)
        .done(function(data)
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
            if(!respuesta || respuesta.OK != 1)
                messageBox(escapar_html_dsft((respuesta && respuesta.MENSAJE) ? respuesta.MENSAJE : "No se pudo cambiar la cantidad de cajas"));
            global_grilla_recarga[codigo_ff] = true;
            })
        .fail(function()
            {
            messageBox("No se pudo cambiar la cantidad de cajas");
            global_grilla_recarga[codigo_ff] = true;
            })
        .always(function()
            {
            global_grilla_grabando[codigo_ff] = Math.max(0, (global_grilla_grabando[codigo_ff] || 0) - 1);
            grilla_quedo_libre(codigo_ff);
            });
    }

// Si las teclas pueden mover la grilla: sin un dialogo abierto, sin una lista
// de Select2 desplegada y con el foco fuera de cualquier otro campo.
function grilla_teclado_libre(e)
    {
    if($(".ui-dialog:visible").length > 0 || $(".select2-container--open").length > 0)
        return false;
    var foco = document.activeElement;
    if(foco && foco !== document.body)
        {
        var etiqueta = String(foco.tagName || "").toUpperCase();
        if(etiqueta == "INPUT" || etiqueta == "TEXTAREA" || etiqueta == "SELECT" || foco.isContentEditable)
            return false;
        }
    return true;
    }

// Clic en VARIETY o ST PR: la selecciona y abre su edicion, como siempre. Clic
// en una medida o en FB: solo la selecciona (su edicion es con doble clic).
$(document).on("click", ".celda_editable, .celda_fb", function()
    {
    if(en_modo_seleccion(this))
        return;
    var td = $(this);
    if(td.find("input, select").length > 0)
        return; // ya editando
    if(td.hasClass("celda_fb") || td.data("field") == "CM")
        {
        grilla_seleccionar(td);
        return;
        }
    grilla_abrir(td);
    });

// Doble clic en una medida: edita los tallos; si estan en otra medida, los
// mueve a esta. Doble clic en FB: la lista de tipos de caja.
$(document).on("dblclick", ".celda_cm", function()
    {
    if(en_modo_seleccion(this))
        return;
    grilla_abrir($(this));
    });

$(document).on("dblclick", ".celda_fb", function()
    {
    if(en_modo_seleccion(this))
        return;
    grilla_abrir_tipo_caja($(this));
    });

// Salir del campo graba (si cambio). El blur de un campo que ya se cerro por
// programa no hace nada: para entonces global_grilla_edicion es otro o ninguno.
// #104 (A9): si hay algun visor de PDF en la pagina, antes de cerrar se mira (un
// instante despues, cuando el navegador ya dice donde quedo el foco) si el
// campo perdio el foco porque el visor termino de cargar y se lo quedo: en ese
// caso el foco vuelve al campo y la edicion sigue como estaba, sin grabar nada
// a medias. Sin visores en la pagina todo es igual que siempre.
$(document).on("blur", ".input_grilla", function()
    {
    var campo = this;
    if(!(global_grilla_edicion && global_grilla_edicion.td.find("input")[0] === campo))
        return;
    if($("[id^='id_pdf_area_'] iframe").length == 0)
        {
        grilla_cerrar(true);
        return;
        }
    setTimeout(function()
        {
        if(!(global_grilla_edicion && global_grilla_edicion.td.find("input")[0] === campo))
            return;
        if(grilla_visor_con_foco_ajeno())
            {
            grilla_devolver_foco();
            return;
            }
        grilla_cerrar(true);
        }, 0);
    });

$(document).on("blur", ".select_fb_inline", function()
    {
    var lista = this;
    if(!(global_grilla_edicion && global_grilla_edicion.campo == "FB" && global_grilla_edicion.td.find("select")[0] === lista))
        return;
    if($("[id^='id_pdf_area_'] iframe").length == 0)
        {
        grilla_cerrar_tipo_caja(false);
        return;
        }
    setTimeout(function()
        {
        if(!(global_grilla_edicion && global_grilla_edicion.campo == "FB" && global_grilla_edicion.td.find("select")[0] === lista))
            return;
        if(grilla_visor_con_foco_ajeno())
            {
            grilla_devolver_foco();
            return;
            }
        grilla_cerrar_tipo_caja(false);
        }, 0);
    });

// ===== #104 (A9): el visor de PDF no le quita el teclado a la grilla =====
// Cuando el PDF de una factura termina de cargar (solo, o con su icono), el
// visor del navegador se queda con el foco y las teclas dejan de llegar a la
// grilla. Si hay una celda seleccionada o en edicion, el foco vuelve a ella.
// Si el usuario hizo clic dentro del visor a proposito (el puntero estaba
// sobre el visor cuando tomo el foco), el foco se queda en el visor hasta que
// salga de el.
var global_grilla_visor_usuario = null;   // el visor donde el usuario hizo clic

// El visor de PDF que tiene el foco sin que el usuario se lo haya dado, o null.
function grilla_visor_con_foco_ajeno()
    {
    var foco = document.activeElement;
    if(!foco || String(foco.tagName || "").toUpperCase() != "IFRAME" || $(foco).closest("[id^='id_pdf_area_']").length == 0)
        {
        global_grilla_visor_usuario = null;
        return null;
        }
    if(global_grilla_visor_usuario === foco)
        return null;
    var encima = false;
    try
        {
        encima = $(foco).is(":hover");
        }
    catch(error)
        {
        encima = false;
        }
    if(encima)
        {
        global_grilla_visor_usuario = foco;
        return null;
        }
    return foco;
    }

// Devuelve el foco a la grilla: al campo en edicion (con lo escrito tal cual y
// el cursor al final) o, si solo hay una celda seleccionada, a la pagina, para
// que las teclas vuelvan a llegar a la grilla.
function grilla_devolver_foco()
    {
    if(global_grilla_edicion)
        {
        var campo = global_grilla_edicion.td.find("input, select");
        if(campo.length > 0)
            {
            campo.focus();
            if(campo.is("input") && campo[0].setSelectionRange)
                {
                var largo = String(campo.val()).length;
                try
                    {
                    campo[0].setSelectionRange(largo, largo);
                    }
                catch(error)
                    {
                    }
                }
            return;
            }
        }
    var foco = document.activeElement;
    if(foco && foco.blur)
        foco.blur();
    window.focus();
    }

// Revisa si el visor se quedo con el foco y, si corresponde, lo devuelve.
function grilla_vigilar_foco_visor()
    {
    if(!global_grilla_seleccion && !global_grilla_edicion)
        {
        if(global_grilla_visor_usuario && document.activeElement !== global_grilla_visor_usuario)
            global_grilla_visor_usuario = null;
        return;
        }
    if(grilla_visor_con_foco_ajeno())
        grilla_devolver_foco();
    }

// El aviso del navegador (la ventana pierde el foco cuando entra al visor)
// puede llegar tarde: por eso tambien se revisa cinco veces por segundo, que es
// una sola comparacion mientras no haya nada que devolver.
$(window).on("blur", function()
    {
    setTimeout(grilla_vigilar_foco_visor, 0);
    });
setInterval(grilla_vigilar_foco_visor, 200);

$(document).on("click", ".select_fb_inline option", function(e)
    {
    e.stopPropagation();
    grilla_cerrar_tipo_caja(true);
    });

$(document).on("click dblclick", ".select_fb_inline", function(e)
    {
    e.stopPropagation();
    });

$(document).on("keydown", ".select_fb_inline", function(e)
    {
    var tecla = e.which || e.keyCode;
    if(tecla == 13)
        {
        e.preventDefault();
        e.stopPropagation();
        grilla_cerrar_tipo_caja(true);
        }
    else if(tecla == 27)
        {
        e.preventDefault();
        e.stopPropagation();
        grilla_cerrar_tipo_caja(false);
        }
    else
        e.stopPropagation();
    });

// Mientras se edita: Enter graba y baja; Tab graba y pasa a la de la derecha
// (Mayus+Tab, a la izquierda); las flechas de arriba y abajo graban y suben o
// bajan; las de los lados mueven el cursor dentro del texto; Escape cancela y
// deja la celda seleccionada.
$(document).on("keydown", ".input_grilla", function(e)
    {
    if(!global_grilla_edicion || global_grilla_edicion.td.find("input")[0] !== this)
        return;
    var tecla = e.which || e.keyCode;
    if(tecla == 27)
        {
        e.preventDefault();
        e.stopPropagation();
        grilla_cerrar(false);
        return;
        }
    if(tecla == 13 || tecla == 9 || tecla == 38 || tecla == 40)
        {
        e.preventDefault();
        e.stopPropagation();
        grilla_cerrar(true);
        if(tecla == 9)
            grilla_mover_tab(e.shiftKey);
        else
            grilla_mover(0, (tecla == 38) ? -1 : 1);
        return;
        }
    // El resto se queda en el campo (no mueve la grilla ni apaga nada).
    e.stopPropagation();
    });

// Con una celda seleccionada y sin editar: las flechas mueven la seleccion;
// Enter o F2 abren la edicion; escribir sobre una celda con valor la abre
// reemplazandolo; Supr y Retroceso no hacen nada.
$(document).on("keydown", function(e)
    {
    if(!global_grilla_seleccion || global_grilla_edicion)
        return;
    if(e.ctrlKey || e.metaKey || e.altKey || !grilla_teclado_libre(e))
        return;
    var td = grilla_celda_seleccionada();
    if(td.length == 0 || en_modo_seleccion(td))
        return;
    var tecla = e.which || e.keyCode;
    if(tecla >= 37 && tecla <= 40)
        {
        e.preventDefault();
        grilla_mover((tecla == 37) ? -1 : ((tecla == 39) ? 1 : 0), (tecla == 38) ? -1 : ((tecla == 40) ? 1 : 0));
        return;
        }
    if(tecla == 9)
        {
        e.preventDefault();
        grilla_mover_tab(e.shiftKey);
        return;
        }
    if(tecla == 8 || tecla == 46)
        {
        e.preventDefault();
        return;
        }
    var clave = grilla_clave_celda(td);
    if(tecla == 13 || tecla == 113)
        {
        e.preventDefault();
        if(clave.campo == "FB")
            grilla_abrir_tipo_caja(td);
        else
            grilla_abrir(td);
        return;
        }
    var letra = (typeof e.key === "string" && e.key.length == 1) ? e.key : "";
    // #103 (punto 2): sobre una celda de medida VACIA, un digito tambien abre la
    // edicion, empezando por ese digito (no copia los tallos de la linea, como
    // si hacen Enter y el doble clic). Al aceptar, la linea pasa a esa medida
    // con los tallos escritos; Esc la deja como estaba. En las demas celdas
    // vacias (precio, variedad) escribir sigue sin abrir nada.
    var celda_vacia = ($.trim(td.text()) == "");
    // #104 (A2): sobre la celda FB, un digito (o coma o punto decimal) abre la
    // edicion de los fulles empezando por esa tecla. Las letras no abren nada.
    if(clave.campo == "FB")
        {
        if(/[0-9.,]/.test(letra))
            {
            e.preventDefault();
            grilla_abrir(td, letra);
            }
        return;
        }
    if(letra == "" || (celda_vacia && !(clave.campo == "CM" && /[0-9]/.test(letra))))
        return;
    if(clave.campo != "VARIEDAD" && !/[0-9.,]/.test(letra))
        return;
    e.preventDefault();
    grilla_abrir(td, letra);
    });

// Pegar sobre la celda seleccionada (sin abrirla antes): se abre con lo pegado,
// listo para Enter. En una medida vacia no hace nada, igual que escribir.
$(document).on("paste", function(e)
    {
    if(!global_grilla_seleccion || global_grilla_edicion || !grilla_teclado_libre(e))
        return;
    var td = grilla_celda_seleccionada();
    if(td.length == 0 || en_modo_seleccion(td) || td.hasClass("celda_fb") || $.trim(td.text()) == "")
        return;
    var portapapeles = (e.originalEvent && e.originalEvent.clipboardData) ? e.originalEvent.clipboardData : window.clipboardData;
    var texto = portapapeles ? $.trim(String(portapapeles.getData("text") || "")) : "";
    if(texto == "")
        return;
    e.preventDefault();
    grilla_abrir(td, texto.replace(/[\r\n\t]+/g, " "));
    });

// Un clic fuera de las grillas suelta la seleccion (las flechas vuelven a
// desplazar la pagina).
$(document).on("mousedown", function(e)
    {
    if(global_grilla_seleccion && $(e.target).closest(".grid_factura_detalle").length == 0 && $(e.target).closest(".ui-dialog").length == 0)
        grilla_seleccionar(null);
    });

// ===== Cabecera de la factura (#084 complemento 1) =====
// No.FAC, SHIP (la fecha de la factura), CAJAS y TOTAL CABECERA de cada
// tarjeta se corrigen con un clic, como las celdas de la grilla: se abre un
// input con el valor crudo (data-valor); Enter o salir del campo graba y
// Escape cancela. Despues se repintan la linea de totales, la etiqueta de
// balance de la tarjeta y el icono del listado, sin recargar. Se puede aunque
// la factura este transmitida: queda "EN BALANCE (con cambios)" hasta
// TRANSMITIR. El TOTAL se escribe a mano, mirando la factura.

// Las mismas validaciones (y los mismos mensajes) que el servidor
// (actualizar_cabecera_factura_finca_dsft). "OK" o el mensaje.
function valida_dato_cabecera_ff(campo, valor)
    {
    valor = $.trim(valor);
    if(campo == "NUMEROFACTURA")
        {
        if(valor == "")
            return "El número de factura no puede quedar vacío";
        if(valor.length > 64)
            return "El número de factura puede tener hasta 64 caracteres";
        return "OK";
        }
    if(campo == "FECHAFACTURACION")
        {
        var partes = valor.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        var anio   = partes ? parseInt(partes[1], 10) : 0;
        var fecha  = partes ? new Date(anio, parseInt(partes[2], 10) - 1, parseInt(partes[3], 10)) : null;
        if(!partes || anio < 1900 || anio > 2100 || fecha.getFullYear() != anio || fecha.getMonth() != parseInt(partes[2], 10) - 1 || fecha.getDate() != parseInt(partes[3], 10))
            return "La fecha tiene que ser aaaa-mm-dd y existir (por ejemplo 2026-12-16)";
        return "OK";
        }
    var nombre = (campo == "TOTAL") ? "El TOTAL" : "El valor de CAJAS";
    if(/^-?\d+,\d+$/.test(valor))
        valor = valor.replace(",", ".");
    if(/^-\s*\d+(\.\d+)?$/.test(valor))
        return nombre + " no puede ser negativo";
    if(!/^\d+(\.\d+)?$/.test(valor))
        return nombre + " tiene que ser un número (por ejemplo 1250.50)";
    if(/\.\d{3,}$/.test(valor))
        return nombre + " puede tener hasta 2 decimales";
    if(parseFloat(valor) > 9999999999.99)
        return nombre + " es demasiado grande";
    return "OK";
    }

$(document).on("click", ".celda_cabecera_ff", function()
    {
    var dato = $(this);
    if(dato.find("input").length > 0 || dato.hasClass("grabando_cabecera_ff"))
        return; // ya editando o grabando
    var campo  = dato.attr("data-campo");
    var monto  = (campo == "TOTAL" || campo == "CARGOCAJAS");
    var ancho  = (campo == "NUMEROFACTURA") ? "130px" : (monto ? "80px" : "90px");
    // El valor va con .val() y .attr(), no dentro del HTML (comillas, "<").
    var input = $('<input type="text" style="font-size:11px; padding:0 3px; font-weight:normal;">');
    input.css({"width": ancho, "text-align": monto ? "right" : "left"})
        .val(dato.attr("data-valor"))
        .attr("data-orig", dato.attr("data-valor"));
    if(campo == "FECHAFACTURACION")
        input.attr("placeholder", "aaaa-mm-dd");
    dato.data("html_original", dato.html());
    dato.empty().append(input);
    input.focus().select();
    });

$(document).on("keydown", ".celda_cabecera_ff input", function(e)
    {
    if(e.keyCode == 13)
        $(this).blur();
    else if(e.keyCode == 27)
        cerrar_dato_cabecera_ff($(this).closest(".celda_cabecera_ff"));
    });

// Deja el dato como estaba (sin el input).
function cerrar_dato_cabecera_ff(dato)
    {
    dato.html(dato.data("html_original"));
    }

$(document).on("blur", ".celda_cabecera_ff input", function()
    {
    var input = $(this);
    var dato  = input.closest(".celda_cabecera_ff");
    if(dato.length == 0)
        return; // ya se cerro (Escape)
    var valor = $.trim(input.val());
    if(valor == String(input.attr("data-orig")))
        {
        cerrar_dato_cabecera_ff(dato);
        return;
        }
    var mensaje = valida_dato_cabecera_ff(dato.attr("data-campo"), valor);
    if(mensaje != "OK")
        {
        cerrar_dato_cabecera_ff(dato);
        messageBox(escapar_html_dsft(mensaje));
        return;
        }
    grabar_dato_cabecera_ff(dato, valor);
    });

// Graba (POST; el usuario lo toma el servidor de la sesion) y repinta.
function grabar_dato_cabecera_ff(dato, valor)
    {
    var codigo_ff = parseInt(dato.attr("data-ff"));
    var campo     = dato.attr("data-campo");
    dato.addClass("grabando_cabecera_ff").html('<span style="color:#999; font-weight:normal;">grabando…</span>');
    var obj_ajax = $.post("funciones_ajax.php?funcion=actualizar_cabecera_factura_finca_dsft",
        {codigo: codigo_ff, campo: campo, valor: valor}, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        dato.removeClass("grabando_cabecera_ff");
        var datos = leer_json_balance(data, "No se pudo grabar el cambio");
        if(datos.ERROR)
            {
            cerrar_dato_cabecera_ff(dato);
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        if(campo == "NUMEROFACTURA" || campo == "FECHAFACTURACION")
            dato.attr("data-valor", datos.VALOR).text(datos.VALOR);
        if(campo == "NUMEROFACTURA")
            pintar_numero_tarjeta(codigo_ff, datos.VALOR, datos.FINCA);
        // TOTAL y CAJAS viven en la linea de totales: se redibuja entera.
        refrescar_totales_factura(codigo_ff);
        actualizar_pendientes_consolidado(global_codigo_detalle);
        });
    obj_ajax.error(function()
        {
        dato.removeClass("grabando_cabecera_ff");
        cerrar_dato_cabecera_ff(dato);
        messageBox("No se pudo grabar el cambio");
        });
    }

// El nombre de la tarjeta ("FACTURA <numero> - <finca>") con el numero nuevo.
function pintar_numero_tarjeta(codigo_ff, numero, finca)
    {
    var nombre = $("#id_nombre_factura_" + codigo_ff);
    if(nombre.length == 0)
        return;
    nombre.attr("data-nombre", "FACTURA " + numero + " - " + finca);
    nombre.find("strong").first().text(numero + " - " + finca);
    }

// La linea de totales de una factura (render_totales_factura_dsft).
function refrescar_totales_factura(codigo_ff)
    {
    var url = "funciones_ajax.php?funcion=render_totales_factura_dsft"
        + "&parametro1=" + parseInt(codigo_ff);
    $.get(url, function(data)
        {
        $("#id_totales_factura_" + parseInt(codigo_ff)).html(data);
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

// #109 (1): el consolidado que llego por un enlace directo (?codigo=N): su
// fila sale en el listado aunque este inactivo y la casilla este apagada. Se
// olvida si la persona lo inactiva con el clic (0 = ninguno).
var global_consolidado_enlace = 0;

// #109 (1): vacia el rango de fechas de los inactivos y recarga el listado.
function vaciar_rango_filtro_consolidado()
    {
    if(flatpickr_rango_filtro)
        flatpickr_rango_filtro.clear();
    actualiza_listado();
    }

// ===== Trae el listado y lo pega en el div =====
function actualiza_listado(callback_post)
    {
    $("#id_espera").show();

    // Leer rango de fechas del filtro Flatpickr; si esta vacio se envia "".
    var fecha_desde = "";
    var fecha_hasta = "";
    var rango = $("#id_rango_filtro_consolidado").val();
    if(rango)
        {
        var fechas = rango.match(/\d{4}-\d{2}-\d{2}/g);
        if(fechas && fechas.length >= 2)
            {
            fecha_desde = fechas[0];
            fecha_hasta = fechas[1];
            }
        }

    // #109 (1): los activos salen siempre; la casilla suma los inactivos del
    // rango (sin rango, todos). El consolidado abierto por un enlace directo
    // sale aunque este inactivo (global_consolidado_enlace).
    var url = "funciones_ajax.php?funcion=lista_consolidados_dsft"
        + "&parametro1=" + global_ordenamiento
        + "&parametro2=" + global_direccion
        + "&parametro3=" + fecha_desde
        + "&parametro4=" + fecha_hasta
        + "&parametro5=" + ($("#id_mostrar_inactivos").is(":checked") ? 1 : 0)
        + "&parametro6=" + global_consolidado_enlace;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        $("#id_listado_consolidados").html(data);
        // La fila del consolidado abierto vuelve a quedar marcada: el listado
        // llega nuevo del servidor, que no sabe cual esta abierto.
        marca_consolidado_seleccionado();
        // Reaplicar el filtro de texto si el usuario tenia algo escrito.
        filtrar_listado_local_consolidado();
        // El listado acaba de cambiar de alto: reubicar lo que este abierto.
        recentrar_dialogos_abiertos();
        if(typeof callback_post === "function")
            callback_post();
        });
    }

// ===== Boton ACTUALIZAR =====
// Vuelve a cargar el listado y, si hay un consolidado abierto, tambien el
// consolidado (sus datos, guias y facturas): asi aparecen, por ejemplo, las
// facturas que llegaron desde la consola de correos. Como es el MISMO
// consolidado, sus facturas quedan contraidas o expandidas como estaban.
function boton_actualizar()
    {
    actualiza_listado();
    if(global_codigo_seleccionado > 0)
        devuelve_consolidado(global_codigo_seleccionado);
    }

// ===== Limpia el formulario =====
function boton_nuevo()
    {
    global_codigo_seleccionado = 0;
    $("#id_codigo_consolidado").val("");
    if(flatpickr_fechaconsolidado)
        flatpickr_fechaconsolidado.clear();
    // CLIENTE a 0 sin disparar el handler (para no encadenar un AJAX inutil).
    $("#id_codigocliente").val("0").trigger('change.select2');
    // MARCACION vuelve a solo "-- SELECCIONE --" (sin opciones de ningun cliente).
    $("#id_codigomarcacion").html('<option value="0">-- SELECCIONE --</option>').trigger('change.select2');
    $("#id_codigotruck").val("0").trigger('change.select2');
    $("#id_codigopais").val("0").trigger('change.select2');
    $("#id_codigoagencia").val("0").trigger('change.select2');
    $("#id_observaciones").val("");
    // #083: CLIENTE y MARCA vuelven a quedar habilitados.
    poner_bloqueo_balance_formulario(false, "");
    // Nuevo registro = activo por defecto.
    $("#id_estado_consolidado").prop("checked", true);
    $("#id_listado_consolidados .grupo_consolidado").removeClass("grupo_consolidado_seleccionado");
    // Limpiar el resumen de guias del formulario.
    $("#id_resumen_guias_consolidado").html("&mdash;");
    // Ocultar el detalle inferior de facturas.
    $("#id_detalle_consolidado").hide().html("");
    // Y la seccion PACKING POR GUIA: sin consolidado abierto, se oculta.
    cargar_packing_guias();
    // No hacer focus al campo de fecha (abre el Flatpickr).
    }

// ===== #107 (1): TITULOS DE LA GRILLA DE LINEAS A LA VISTA AL BAJAR LA PAGINA =====
// Cada grilla vive en un recuadro con desplazamiento propio y sus titulos se
// pegan arriba de ese recuadro (regla .grid_factura_detalle th). Cuando la
// pagina baja y el borde de arriba del recuadro queda escondido bajo la barra
// de navegacion, aqui se le dice cuanto (--titulos_arriba): los titulos bajan
// esa misma medida y quedan justo debajo de la barra mientras haya lineas de
// esa grilla en pantalla. Un calculo por cuadro de pantalla, sin tocar nada mas.
var global_titulos_grillas_pendiente = false;

function acomodar_titulos_grillas()
    {
    global_titulos_grillas_pendiente = false;
    var barra = document.querySelector("header.bg-dark");
    var borde_barra = barra ? barra.getBoundingClientRect().bottom : 0;
    var grillas = document.querySelectorAll("[id^='id_grid_factura_']");
    var total = grillas.length;
    for(var i=1; i<=total; i++)
        {
        var recuadro = grillas[i-1].parentNode;
        if(!recuadro || !recuadro.style)
            continue;
        var caja = recuadro.getBoundingClientRect();
        var baja = 0;
        if(caja.top < borde_barra && caja.bottom > borde_barra)
            baja = Math.round(borde_barra - caja.top);
        var valor = baja + "px";
        if(recuadro.style.getPropertyValue("--titulos_arriba") != valor)
            recuadro.style.setProperty("--titulos_arriba", valor);
        }
    }

function pide_acomodar_titulos_grillas()
    {
    if(global_titulos_grillas_pendiente)
        return;
    global_titulos_grillas_pendiente = true;
    if(window.requestAnimationFrame)
        window.requestAnimationFrame(acomodar_titulos_grillas);
    else
        setTimeout(acomodar_titulos_grillas, 16);
    }
window.addEventListener("scroll", pide_acomodar_titulos_grillas, false);
window.addEventListener("resize", pide_acomodar_titulos_grillas, false);

$(document).ready(function()
    {
    $("#id_espera").hide();
    // #082: envio del packing por correo (sobre de ULTIMO PACKING, delegado).
    $("#id_dialog_correo_packing").dialog(
        {
        modal: true,
        width: 560,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); },
        buttons:
            [
            {text: "SI", class: 'cancelButton', click: function() { $(this).dialog("close"); enviar_packing_correo(); }},
            {text: "NO", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
            ]
        });
    // #098: "Confirmar todo" del consolidado entero.
    $("#id_dialog_confirmar_consolidado").dialog(
        {
        modal: true,
        width: 720,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); },
        buttons: []
        });
    $("#id_seccion_packing_guias").on("click", ".enviar_packing_correo", function()
        {
        preparar_envio_packing($(this).attr("data-codigo"));
        });
    // #098 (14.1): peso de la guia. Clic abre; Enter o salir del campo graba;
    // Escape cancela.
    $("#id_seccion_packing_guias").on("click", ".celda_peso_guia", function()
        {
        editar_peso_guia(this);
        });
    $("#id_seccion_packing_guias").on("keydown", ".input_peso_guia", function(e)
        {
        var tecla = e.which || e.keyCode;
        if(tecla == 13)
            {
            e.preventDefault();
            cerrar_peso_guia($(this).closest("td"), true);
            }
        else if(tecla == 27)
            {
            e.preventDefault();
            e.stopPropagation();
            cerrar_peso_guia($(this).closest("td"), false);
            }
        });
    $("#id_seccion_packing_guias").on("blur", ".input_peso_guia", function()
        {
        cerrar_peso_guia($(this).closest("td"), true);
        });
    // #098 (14): documentos de la guia (icon-copy de la columna OPC).
    $("#id_dialog_documentos_guia").dialog(
        {
        modal: true,
        width: 640,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); },
        buttons: [{text: "CERRAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }}]
        });
    $("#id_dialog_quitar_documento").dialog(
        {
        modal: true,
        width: 420,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); },
        buttons:
            [
            {text: "SI", class: 'cancelButton', click: function() { $(this).dialog("close"); quitar_documento_guia(); }},
            {text: "NO", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
            ]
        });
    $("#id_seccion_packing_guias").on("click", ".documentos_guia", function()
        {
        abrir_documentos_guia($(this).attr("data-consolidado"), $(this).attr("data-guia"), $(this).attr("data-numero"));
        });
    $("#id_boton_subir_documento_guia").on("click", function()
        {
        $("#id_archivos_documentos_guia").trigger("click");
        });
    $("#id_archivos_documentos_guia").on("change", function()
        {
        subir_documentos_guia(this.files);
        });
    $("#id_zona_documentos_guia").on("dragover dragenter", function(e)
        {
        e.preventDefault();
        e.stopPropagation();
        $(this).css("background", "#fff3f3");
        });
    $("#id_zona_documentos_guia").on("dragleave drop", function(e)
        {
        e.preventDefault();
        e.stopPropagation();
        $(this).css("background", "#fafafa");
        if(e.type == "drop" && e.originalEvent && e.originalEvent.dataTransfer)
            subir_documentos_guia(e.originalEvent.dataTransfer.files);
        });
    $("#id_lista_documentos_guia").on("click", ".quitar_documento_guia", function()
        {
        global_documento_quitar = parseInt($(this).attr("data-documento"));
        $("#id_texto_quitar_documento").text($(this).closest("tr").find("td").first().text());
        $("#id_dialog_quitar_documento").dialog("open");
        });
    $("#dialog").dialog(
        {
        modal: true,
        width: 500,
        buttons: [{text: "Aceptar", class: 'cancelButton', click: function() {$(this).dialog("close");}}],
        autoOpen: false,
        dialogClass: 'myTitleClass'
        });

    // #083: invoice (abrir / borrar) y balance (icono de OPC, transmitir,
    // devolver). Clics delegados: el codigo va en data-*.
    $("#id_dialog_invoice_cliente").on("click", ".abrir_invoice", function()
        {
        $("#id_dialog_invoice_cliente").dialog("close");
        window.open("consola_factura_cliente.php?codigo=" + parseInt($(this).attr("data-codigo")), "_blank");
        });
    $("#id_dialog_invoice_cliente").on("click", ".borrar_invoice", function()
        {
        confirmar_borrar_invoice(parseInt($(this).attr("data-codigo")), parseInt($(this).attr("data-consolidado")));
        });
    $("#id_dialog_balance").dialog(
        {
        modal: true,
        width: 760,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); }
        });
    // #097: clase propia en el marco del dialogo, para ubicar el boton
    // DEVOLVER TODO a la izquierda de la botonera.
    $("#id_dialog_balance").dialog("widget").addClass("dialogo_balance_consolidado");
    // #087: "Confirmar todo" de una factura. Los botones (SI / NO o CERRAR)
    // se ponen al abrir, segun lo que haya por hacer. Si se abrio con los
    // errores de la factura, al cerrar la pagina baja a su tarjeta (la
    // expande y la resalta) para corregirla.
    $("#id_dialog_confirmar_todo").dialog(
        {
        modal: true,
        width: 560,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); },
        close: function()
            {
            if(global_confirmar_todo.CONERRORES)
                {
                global_confirmar_todo.CONERRORES = false;
                destacar_factura_detalle(global_confirmar_todo.FACTURA);
                }
            }
        });
    $("#id_detalle_consolidado").on("click", ".confirmar_todo_factura", function()
        {
        abrir_confirmar_todo($(this).attr("data-factura"));
        });
    // #087 c1: la alerta de una linea. El titulo y los botones (MARCAR
    // REVISADA o QUITAR REVISADA, y CERRAR) se ponen al abrir, segun este
    // pendiente o revisada.
    $("#id_dialog_alerta_linea").dialog(
        {
        modal: true,
        width: 480,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); }
        });
    $("#id_detalle_consolidado").on("click", ".alerta_linea", function()
        {
        abrir_alerta_linea($(this).attr("data-codigo"), $(this).attr("data-ff"));
        });
    // #091: la casilla "Mostrar PDF automaticamente" (la pinta el servidor en
    // la barra del detalle). El valor inicial es el que recuerda el navegador.
    global_pdf_automatico.ENCENDIDO = leer_pdf_automatico();
    $("#id_detalle_consolidado").on("change", "#id_pdf_automatico", function()
        {
        cambiar_pdf_automatico($(this).prop("checked"));
        });
    // #098: aviso de diferencia entre las fincas y el invoice antes de transmitir.
    $("#id_dialog_diferencia_balance").dialog(
        {
        modal: true,
        width: 620,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); },
        buttons:
            [
            {text: "CONTINUAR CON DIFERENCIA", class: 'cancelButton', click: function()
                {
                $(this).dialog("close");
                if(global_balance_diferencia && global_balance_diferencia.CODIGO > 0)
                    $.post("funciones_ajax.php?funcion=continuar_con_alertas_invoice_dsft", {codigo: global_balance_diferencia.CODIGO, accion: "TRANSMITIR", huella: global_balance_diferencia.HUELLA});
                transmitir_balance(true);
                }},
            {text: "CANCELAR", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
            ]
        });
    $("#id_dialog_devolver_balance").dialog(
        {
        modal: true,
        width: 420,
        autoOpen: false,
        dialogClass: 'myTitleClass',
        open: function() { poner_dialogo_encima_dsft(this); },
        buttons:
            [
            {text: "SI", class: 'cancelButton', click: function()
                {
                var motivo = $("#id_motivo_devolucion").val();
                $(this).dialog("close");
                devolver_balance(global_balance_movimiento, motivo);
                }},
            {text: "NO", class: 'cancelButton', click: function() { $(this).dialog("close"); }}
            ]
        });
    $("#id_listado_consolidados").on("click", ".icono_balance", function()
        {
        abrir_balance_consolidado($(this).attr("data-codigo"), "", null);
        });
    $("#id_dialog_balance").on("click", ".devolver_balance", function()
        {
        confirmar_devolver_balance($(this).attr("data-movimiento"));
        });

    // Flatpickr para FECHA del consolidado (formulario). clickOpens controla que solo
    // se abra al clickear el input, no al recibir focus programatico.
    flatpickr_fechaconsolidado = flatpickr("#id_fechaconsolidado",
        {
        dateFormat: "Y-m-d",
        locale: "es",
        clickOpens: true,
        allowInput: false
        });

    // Flatpickr modo range para filtrar el grid por FECHACONSOLIDADO.
    // Al elegir 2 fechas o al limpiar, redispara actualiza_listado().
    flatpickr_rango_filtro = flatpickr("#id_rango_filtro_consolidado",
        {
        mode: "range",
        dateFormat: "Y-m-d",
        locale: "es",
        // #109 (1): arranca en la ultima semana (solo filtra a los inactivos).
        defaultDate: ["<?php echo $fecha_hace_semana; ?>", "<?php echo $fecha_hoy; ?>"],
        onChange: function(selectedDates, dateStr, instance)
            {
            if(selectedDates.length == 2)
                actualiza_listado();
            },
        onClose: function(selectedDates, dateStr, instance)
            {
            if(selectedDates.length == 2)
                actualiza_listado();
            else if(selectedDates.length == 0)
                actualiza_listado();
            }
        });

    // Select2 para los 5 catalogos.
    $('#id_codigomarcacion').select2({width: '100%', minimumResultsForSearch: 3, placeholder: "-- SELECCIONE --"});
    $('#id_codigocliente').select2(  {width: '100%', minimumResultsForSearch: 3, placeholder: "-- SELECCIONE --"});
    $('#id_codigotruck').select2(    {width: '100%', minimumResultsForSearch: 3, placeholder: "-- SELECCIONE --"});
    // TRUCK es readonly: el valor se hereda de la MARCACION elegida y el
    // usuario no puede abrir el dropdown. Setear por JS sigue funcionando
    // ($('#id_codigotruck').val(N).trigger('change.select2')).
    $('#id_codigotruck').on('select2:opening', function(e)
        {
        e.preventDefault();
        });
    $('#id_codigopais').select2(     {width: '100%', minimumResultsForSearch: 3, placeholder: "-- SELECCIONE --"});
    $('#id_codigoagencia').select2(  {width: '100%', minimumResultsForSearch: 3, placeholder: "-- SELECCIONE --"});
    // #097: la lista desplegada es mas ancha que el campo, un renglon por
    // opcion y unas 12 a la vista (lista_ancha_dsft, js_comun_dsft.js).
    lista_ancha_dsft("#id_codigomarcacion, #id_codigocliente, #id_codigotruck, #id_codigopais, #id_codigoagencia");
    // El Select2 de guias se quito junto con el bloque del formulario: ahora el
    // numero se escribe en el dialogo GUIAS, en un input con datalist de
    // sugerencias (numeros_guia_recientes_dsft).

    // Cuando cambia CLIENTE: cargar marcaciones de ese cliente via AJAX,
    // limpiar TRUCK. Si cliente == 0, vaciar marcaciones.
    $('#id_codigocliente').on('change', function()
        {
        var codigo_cliente = parseInt($(this).val());
        $("#id_codigotruck").val("0").trigger('change.select2');
        if(isNaN(codigo_cliente) || codigo_cliente <= 0)
            {
            $("#id_codigomarcacion").html('<option value="0">-- SELECCIONE --</option>').trigger('change.select2');
            return;
            }
        $.get("funciones_ajax.php?funcion=opciones_marcaciones_por_cliente_dsft&parametro1=" + codigo_cliente, function(opts)
            {
            $("#id_codigomarcacion").html(opts).trigger('change.select2');
            });
        }); 

    // Cuando cambia MARCACION: leer data-truck de la option seleccionada
    // y setear TRUCK automaticamente.
    $('#id_codigomarcacion').on('change', function()
        {
        var truck = $(this).find('option:selected').data('truck');
        if(truck == null || truck == undefined)
            truck = 0;
        $("#id_codigotruck").val(truck.toString()).trigger('change.select2');
        });

    boton_nuevo();
    // Si viene ?codigo=N por URL, seleccionar ese consolidado automaticamente.
    // Esperar un momento para que actualiza_listado termine de renderizar.
    var params = new URLSearchParams(window.location.search);
    var codigo_param = params.get("codigo");
    // #109 (1): se sabe antes de pedir el listado, para que su fila salga
    // aunque el consolidado este inactivo.
    if(codigo_param && parseInt(codigo_param) > 0)
        global_consolidado_enlace = parseInt(codigo_param);
    actualiza_listado();

    if(codigo_param && parseInt(codigo_param) > 0)
        {
        // &factura=<codigo>: al terminar de cargar el detalle se va a la
        // tarjeta de esa factura (destacar_factura_detalle).
        var factura_param = params.get("factura");
        if(factura_param && parseInt(factura_param) > 0)
            global_factura_url = {CONSOLIDADO: parseInt(codigo_param), FACTURA: parseInt(factura_param)};
        setTimeout(function()
            {
            devuelve_consolidado(parseInt(codigo_param));
            }, 600);
        }
    });
</script>
</head>
<body class="metro">
    <header class="bg-dark" data-load="barra_navegacion.php"></header>
 
    <!-- LAYOUT PRINCIPAL: listado a la izquierda + formulario a la derecha -->
    <div style="display: flex; flex-direction: row; align-items: flex-start; margin-top:10px; margin-left:0; gap: 8px;">
 
        <!-- ===== COLUMNA IZQUIERDA: LISTADO DE CONSOLIDADOS =====
             460px de alto (antes 400): dos filas mas a la vista (cada fila mide
             unos 30px). El panel de datos de la derecha mide lo mismo. -->
        <div id="id_panel_listado" class="aida" style="width: 728px; height: 460px; overflow: hidden; display: flex; flex-direction: column;">
            <div class="ribbed-crimson" style="height: 2px;"></div>
            <span><center><strong><i class="icon-clipboard fg-darkRed"></i> LISTADO DE CONSOLIDADOS</strong>
                <i class="icon-help fg-darkRed" id="id_boton_ayuda_listado" style="cursor: pointer; margin-left: 6px;" title="Cómo usar este listado"
                    onclick="abrir_ayuda_dsft('id_ayuda_listado_consolidados', 'Cómo usar el listado de consolidados');"></i>
            </center></span>

            <!-- Buscador -->
            <div style="padding: 5px 8px; border-bottom: 1px solid #e0e0e0; background: #f9f9f9; overflow: hidden;">
                <div style="float: left;">
                    <button type="button" onclick="boton_actualizar();" title="Vuelve a cargar el listado y el consolidado abierto" style="background-color: #ffffff; color: #000000; border: 1px solid #c0c0c0; padding: 4px 12px; cursor: pointer; font-size: 12px; font-weight: bold; vertical-align: middle;">ACTUALIZAR</button>
                </div>
                <div style="float: right;">
                    <!-- #109 (1): los activos salen siempre; la casilla suma los inactivos
                         del rango de fechas (vacio = todos los inactivos). -->
                    <label id="id_rotulo_mostrar_inactivos" style="display:inline-block; vertical-align:middle; margin:0 6px 0 0; font-size:11px; white-space:nowrap; cursor:pointer;" title="Suma al listado los consolidados inactivos del rango de fechas (con el rango vacío, todos los inactivos)">
                        <input type="checkbox" id="id_mostrar_inactivos" style="vertical-align:middle; margin:0 2px 0 0;" onchange="actualiza_listado();" />Mostrar inactivos</label>
                    <i class="icon-calendar" style="color:#88010e; vertical-align:middle;" title="Rango de fechas de los inactivos (los activos salen siempre)"></i>
                    <input type="text" id="id_rango_filtro_consolidado" autocomplete="off"
                        style="width:168px; font-size:12px; display:inline-block; vertical-align:middle; margin-right:0; padding:5px 4px; border:1px solid #c0c0c0; border-radius:2px; height:30px; box-sizing:border-box;"
                        placeholder="Filtrar por fecha" title="Rango de fechas de los inactivos (los activos salen siempre)" readonly>
                    <a id="id_vaciar_rango_filtro" onclick="vaciar_rango_filtro_consolidado();" style="cursor:pointer; color:#88010e; vertical-align:middle; margin-right:8px; text-decoration:none;" title="Vaciar el rango: con la casilla marcada salen todos los inactivos"><i class="icon-cancel-2" style="font-size:11px;"></i></a>
                    <i class="icon-search" style="color: #88010e; vertical-align: middle;"></i>
                    <input type="text" id="id_busqueda_consolidado" autocomplete="off" class="input_pequeno" style="width: 150px; display: inline-block; vertical-align: middle;" placeholder="Buscar..." onkeyup="filtrar_listado_local_consolidado();" />
                </div>
            </div>

            <!-- Listado -->
            <div id="id_listado_consolidados" style="flex: 1; overflow-y: auto; padding: 0;">
                <!-- Se llena via AJAX -->
            </div>
        </div>
 
        <!-- ===== COLUMNA DERECHA: FORMULARIO =====
             #103 (punto 8): 536 px (antes 440) y el listado 728 (antes 760), para
             que la tabla PACKING POR GUIA se lea completa. Los dos paneles suman
             1272 px con su separacion (antes 1208): entran en 1280 sin barra
             horizontal. Con menos de 728 el listado ya no muestra todos los
             iconos de OPC.
             Mismo alto que el listado. Debajo de los botones queda lugar para
             la seccion PACKING POR GUIA (unas 4 guias sin desplazar). -->
        <div id="id_formulario_consolidado" class="aida" style="width: 536px; height: 460px !important; overflow-y: auto;">
            <div class="ribbed-crimson" style="height: 2px;"></div>
            <span><center><strong><i class="icon-clipboard fg-darkRed"></i> DATOS DEL CONSOLIDADO</strong>
                <input type="text" id="id_codigo_consolidado" class="input_readonly" readonly
                    style="height:22px; padding:2px 4px; width:50px; margin-left:10px; font-size:13px; display:inline-block; vertical-align:middle;"
                    autocomplete="off" />
            </center></span>

            <div style="padding: 12px;">
                <!-- Layout 2 columnas con ancho identico. Cada fila tiene 2 campos lado a lado. -->
                <table style="width: 100%; font-size: 13px; border-collapse: separate; border-spacing: 0; table-layout:fixed;">
                    <colgroup>
                        <col style="width: 65px;">
                        <col style="width: 50%;">
                        <col style="width: 65px;">
                        <col style="width: 50%;"> 
                    </colgroup>
                    <!-- Fila 1: FECHA + ACTIVO (checkbox) -->
                    <tr>
                        <td style="text-align: right; padding-right: 4px; padding-bottom: 5px; white-space: nowrap;">FECHA:</td>
                        <td style="padding-right: 6px; padding-bottom: 5px;">
                            <input type="text" id="id_fechaconsolidado" autocomplete="off" class="input_pequeno" placeholder="aaaa-mm-dd" style="background-color:#fff; cursor:pointer; text-transform: none;" />
                        </td>
                        <td style="text-align: right; padding-right: 4px; padding-bottom: 5px; white-space: nowrap;">ACTIVO:</td>
                        <td style="padding-bottom: 5px;">
                            <input type="checkbox" id="id_estado_consolidado" checked />
                        </td>
                    </tr>
                    <!-- Fila 2: CLIENTE + MARCA -->
                    <tr>
                        <td style="text-align: right; padding-right: 4px; padding-bottom: 5px; white-space: nowrap;">CLIENTE:</td>
                        <td style="padding-right: 6px; padding-bottom: 5px;">
                            <select id="id_codigocliente" style="width: 100%;">
                                <option value="0">-- SELECCIONE --</option>
                                <?php
                                for($i=0; $i<$numero_clientes; $i++)
                                    {
                                    echo '<option value="'.(int)$arreglo_clientes[$i]['CODIGO'].'">'.htmlspecialchars((string)$arreglo_clientes[$i]['NOMBRECLIENTE'], ENT_QUOTES, 'UTF-8').'</option>';
                                    }
                                ?>
                            </select>
                        </td>
                        <td style="text-align: right; padding-right: 4px; padding-bottom: 5px; white-space: nowrap;">MARCA:</td>
                        <td style="padding-bottom: 5px;">
                            <select id="id_codigomarcacion" style="width: 100%;">
                                <option value="0">-- SELECCIONE --</option>
                            </select>
                        </td>
                    </tr>
                    <!-- Fila 3: TRUCK + AGN -->
                    <tr>
                        <td style="text-align: right; padding-right: 4px; padding-bottom: 5px; white-space: nowrap;">TRUCK:</td>
                        <td style="padding-right: 6px; padding-bottom: 5px;">
                            <select id="id_codigotruck" style="width: 100%;" class="select2_truck_readonly">
                                <option value="0">-- SELECCIONE --</option>
                                <?php
                                for($i=0; $i<$numero_trucks; $i++)
                                    {
                                    echo '<option value="'.(int)$arreglo_trucks[$i]['CODIGO'].'">'.htmlspecialchars((string)$arreglo_trucks[$i]['NOMBRETRUCK'], ENT_QUOTES, 'UTF-8').'</option>';
                                    }
                                ?>
                            </select>
                        </td>
                        <td style="text-align: right; padding-right: 4px; padding-bottom: 5px; white-space: nowrap;">AGN:</td>
                        <td style="padding-bottom: 5px;">
                            <select id="id_codigoagencia" style="width: 100%;">
                                <option value="0">-- SELECCIONE --</option>
                                <?php
                                for($i=0; $i<$numero_agencias; $i++)
                                    {
                                    echo '<option value="'.(int)$arreglo_agencias[$i]['CODIGOAGENCIA'].'">'.htmlspecialchars((string)$arreglo_agencias[$i]['NOMBREAGENCIA'], ENT_QUOTES, 'UTF-8').'</option>';
                                    }
                                ?>
                            </select>
                        </td>
                    </tr>
                    <!-- Fila 4: PAIS + OBS -->
                    <tr>
                        <td style="text-align: right; padding-right: 4px; padding-bottom: 5px; white-space: nowrap;">PAIS:</td>
                        <td style="padding-right: 6px; padding-bottom: 5px;">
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
                        <td style="text-align: right; padding-right: 4px; padding-bottom: 5px; vertical-align: top; white-space: nowrap;">OBS:</td>
                        <td style="padding-bottom: 5px;">
                            <textarea id="id_observaciones" maxlength="500" rows="2"
                                style="width: 100%; text-transform: uppercase; font-size: 12px; padding: 5px 6px; border: 1px solid #c0c0c0; border-radius: 2px; box-sizing: border-box; resize: none; font-family: inherit;"></textarea>
                        </td>
                    </tr>
                    <!-- Fila 5: resumen de guias. La gestion esta en el boton GUIAS. -->
                    <tr>
                        <td style="text-align: right; padding-right: 4px; padding-bottom: 5px; white-space: nowrap;">AWB:</td>
                        <td colspan="3" style="padding-bottom: 5px;">
                            <span id="id_resumen_guias_consolidado" style="font-size:12px; color:#555;">&mdash;</span>
                        </td>
                    </tr>
                </table>

                <!-- Botones MEDIDAS / GRABAR / NUEVO -->
                <div style="text-align: right; margin-top: 10px;">
                    <button type="button" class="button bg-gray bg-hover-darkGray fg-white" onclick="dialog_medidas_consolidado();">MEDIDAS</button>
                    <button type="button" class="button bg-gray bg-hover-darkGray fg-white" onclick="dialog_gestion_guias();" style="margin-left: 5px;">GUÍAS</button>
                    <button type="button" class="button bg-darkRed bg-hover-red fg-white" onclick="grabar_consolidado();" style="margin-left: 5px;">GRABAR</button>
                    <button type="button" class="button bg-gray bg-hover-darkGray fg-white" onclick="boton_nuevo();" style="margin-left: 5px;">NUEVO</button>
                </div>

                <!-- PACKING POR GUIA: la llena cargar_packing_guias() con el HTML de
                     render_packing_guias_dsft(). Oculta mientras no haya un
                     consolidado abierto y grabado. -->
                <div id="id_seccion_packing_guias" data-codigo="0" style="display: none;"></div>
                <div id="id_dialog_correo_packing" title="Enviar packing por correo" style="display: none;"></div>
                <!-- #098: "Confirmar todo" del consolidado entero. -->
                <div id="id_dialog_confirmar_consolidado" title="Confirmar todo el consolidado" style="display: none;"></div>
                <!-- #098: documentos de la guia (se adjuntan al correo del packing). -->
                <div id="id_dialog_documentos_guia" title="Documentos de la guía" style="display: none;">
                    <div id="id_lista_documentos_guia"></div>
                    <div id="id_zona_documentos_guia" style="margin-top: 10px; padding: 12px; border: 2px dashed #c0c0c0; background: #fafafa; text-align: center; font-size: 12px; color: #555;">
                        <button type="button" id="id_boton_subir_documento_guia" class="button bg-darkRed bg-hover-red fg-white" title="Elegir uno o varios archivos para subir a la guía">SUBIR DOCUMENTO</button>
                        <div style="margin-top: 6px;">o arrastre aquí uno o varios archivos (PDF, PNG, JPG, XLSX, XLS, DOCX, DOC, TXT, CSV; hasta 15 MB cada uno)</div>
                        <input type="file" id="id_archivos_documentos_guia" multiple style="display: none;" accept=".pdf,.png,.jpg,.jpeg,.xlsx,.xls,.docx,.doc,.txt,.csv" />
                    </div>
                    <div id="id_resultado_documentos_guia" style="margin-top: 8px; font-size: 12px;"></div>
                </div>
                <div id="id_dialog_quitar_documento" title="Quitar documento" style="display: none;">
                    <p style="margin: 0 0 6px;">¿Quitar este documento de la guía?</p>
                    <p style="margin: 0; word-break: break-all;"><strong><span id="id_texto_quitar_documento"></span></strong></p>
                </div>
            </div>
        </div>

    </div>

    <!-- DETALLE INFERIOR: facturas asignadas al consolidado seleccionado. -->
    <div id="id_detalle_consolidado" style="width:100%; margin-top:10px; display:none;">
    </div>

    <!-- DIALOGOS -->
    <div id="dialog" title="Alerta"></div>
    <div id="id_dialog_confirma_factura" title="Confirmar"></div>
    <div id="id_dialog_numerar_linea" title="Numerar línea"></div>
    <div id="id_dialog_invoice_cliente" title="Invoice Cliente"></div>
    <div id="id_dialog_balance" title="Balance del consolidado" style="display: none;"></div>
    <div id="id_dialog_confirmar_todo" title="Confirmar todo" style="display: none;"></div>
    <div id="id_dialog_alerta_linea" title="Alerta" style="display: none;"></div>
    <div id="id_dialog_devolver_balance" title="Devolver del balance" style="display: none;"></div>
    <!-- #098: diferencia entre las fincas y el invoice, antes de transmitir. -->
    <div id="id_dialog_diferencia_balance" title="Diferencia con las fincas" style="display: none;"></div>
    <div id="id_dialog_medidas" title="Medidas (cm) del consolidado"></div>
    <div id="id_dialog_selector_guias" title="Guías"></div>
    <div id="id_dialog_guias_consolidado" title="Guías del consolidado"></div>
    <div id="id_espera"><strong><i class="icon-clock fg-white"></i></strong></div>

    <!-- ===== AYUDA DEL LISTADO DE CONSOLIDADOS (boton "?" junto al titulo) =====
         Si cambian las columnas o los íconos del listado, actualizar esta ayuda.
         La abre abrir_ayuda_dsft() de js_comun_dsft.js. Los iconos llevan las
         mismas clases y colores que lista_consolidados_dsft() y las muestras de
         pendientes los mismos colores que celdas_pendientes_dsft() (funciones_v2.php). -->
    <div id="id_ayuda_listado_consolidados" class="ayuda_consola" style="display: none;">
        <div class="ayuda_titulo">Barra de arriba</div>
        <ul>
            <li><strong>ACTUALIZAR:</strong> vuelve a cargar el listado y el consolidado abierto.</li>
            <li><strong>Mostrar inactivos:</strong> los consolidados activos salen siempre. Con la casilla marcada se suman los inactivos del rango de fechas.</li>
            <li><strong>Rango de fechas:</strong> solo filtra a los inactivos; arranca en la última semana. Con la <strong>x</strong> se vacía: salen todos los inactivos.</li>
            <li><strong>Buscar:</strong> filtra al instante las filas que contienen el texto (código, fecha, guía, marca, cliente…).</li>
        </ul>

        <div class="ayuda_titulo">Columnas</div>
        <ul>
            <li><strong>COD:</strong> código del consolidado.</li>
            <li><strong>FECHA:</strong> fecha del consolidado (no es la fecha de vuelo).</li>
            <li><strong>GUIA:</strong> guías cargadas en el consolidado.</li>
            <li><strong>MARCA</strong> y <strong>CLIENTE:</strong> marcación y cliente.</li>
            <li><strong>EST:</strong> ACT = activo, INA = inactivo.</li>
            <li><strong>P, F, E y G (pendientes):</strong> cuánto falta en cada consolidado. P y F cuentan facturas; E y G cuentan cajas.
                <ul>
                    <li><strong>P</strong> = producto: facturas con líneas sin tipo de producto confirmado o sin medida (una línea sin tipo y sin medida cuenta una sola vez).</li>
                    <li><strong>F</strong> = finca: facturas sin finca confirmada.</li>
                    <li><strong>E</strong> = entrega: cajas no marcadas como entregadas a la carguera.</li>
                    <li><strong>G</strong> = guía: cajas sin guía asignada.</li>
                    <li><strong>Caja sin número:</strong> las líneas de una factura sin número de caja (vacío o 0) cuentan como <strong>1 caja</strong> pendiente en E y en G hasta que se numeren; nunca cuentan como entregadas ni con guía. En el grid se ven con <strong style="color: #c62828;">S/N</strong> en la columna FB: doble clic para pasarlas a una caja de la factura o a una caja nueva. No salen en ningún packing.</li>
                    <li><strong>Línea sin medida:</strong> sus tallos suman en los totales del packing y del Excel del consolidado (por producto y en TOTAL STEMS), aunque no tengan columna de medida.</li>
                </ul>
                <ul class="ayuda_colores">
                    <li><span class="ayuda_muestra" style="color: #c62828; font-weight: bold;">3</span> número en rojo = cuántas faltan.</li>
                    <li><span class="ayuda_muestra" style="color: #2e7d32;">&#10003;</span> en verde = completo.</li>
                    <li><span class="ayuda_muestra" style="color: #bdbdbd;">&ndash;</span> guion gris = no aplica (P: facturas sin líneas; E y G: sin cajas).</li>
                    <li><span class="ayuda_muestra" style="color: #bdbdbd;">&mdash;</span> en las cuatro = consolidado sin facturas.</li>
                </ul>
                Al pasar el mouse sobre una celda se ve el detalle (por ejemplo, "Entrega: 5 de 12 cajas sin entregar").
            </li>
            <li><strong>Ordenar:</strong> clic en el encabezado de COD, FECHA, GUIA, MARCA, CLIENTE o EST; la flecha (&#9650; o &#9660;) indica el orden.</li>
        </ul>

        <div class="ayuda_titulo">Opciones (OPC)</div>
        <ul class="ayuda_iconos">
            <li><i class="icon-clipboard-2" style="color: #2e7d32;"></i> <strong>Crear factura manual:</strong> agrega una factura al consolidado con su finca y su número.</li>
            <li><i class="icon-upload" style="color: #88010e;"></i> <strong>Subir archivo y procesar con IA:</strong> sube el PDF o Excel de la factura y la IA extrae sus datos.</li>
            <li><i class="icon-puzzle" style="color: #2e7d32;"></i> <strong>Generar consolidado:</strong> elija Excel o PDF; se genera en una pestaña nueva.</li>
            <li><i class="icon-dollar" style="color: #2196F3;"></i> <strong>Factura cliente (invoice):</strong> hay un solo invoice por consolidado. Si todavía no hay, lo crea y lo abre en otra pestaña; si ya hay, lo muestra para abrirlo (o borrarlo, si no está transmitido al balance).</li>
            <li><i class="icon-calculate" style="color: #2e7d32;"></i> <strong>Balance:</strong> transmite al balance el invoice (a la cuenta del cliente, por su TOTAL INVOICE) y cada factura (a la cuenta de su finca, por el TOTAL de su cabecera). Una factura tiene que cuadrar: líneas + cajas = TOTAL de la cabecera; si una no cuadra (o no tiene TOTAL), no se transmite nada del consolidado. El número, la fecha (SHIP), las CAJAS y el TOTAL de cada factura se corrigen con un clic en su tarjeta; el TOTAL se escribe mirando la factura. El color dice cómo está:
                <ul class="ayuda_colores">
                    <li><span class="ayuda_muestra"><i class="icon-calculate" style="color: #bdbdbd;"></i></span> gris = no se puede transmitir; al pasar el mouse se ve qué falta (sin invoice, más de un invoice, sin cliente, sin facturas, facturas sin finca confirmada o facturas que no cuadran con su total). Lo ya transmitido queda como está.</li>
                    <li><span class="ayuda_muestra"><i class="icon-calculate" style="color: #2e7d32;"></i></span> verde = listo para transmitir.</li>
                    <li><span class="ayuda_muestra"><i class="icon-calculate" style="color: #1565c0;"></i></span> azul = todo transmitido y al día.</li>
                    <li><span class="ayuda_muestra"><i class="icon-calculate" style="color: #d4890e;"></i></span> naranja = ya transmitido, pero hay algo nuevo sin transmitir (una factura que llegó después o un documento devuelto) o hay correcciones sin actualizar (se cambió un documento transmitido).</li>
                </ul>
                El clic abre el detalle: lo que se transmite, lo que se actualiza (antes &rarr; ahora), los avisos (líneas sin tipo de producto, moneda que no es USD, facturas sin líneas, flete, descuento o IVA en la cabecera, que no entran en la cuenta) y el botón <strong>TRANSMITIR</strong>, con dos casillas: enviar el invoice al cliente (si el invoice se transmite o se actualiza en ese momento) y enviar el packing de cada guía al cliente y al truck.
                Lo transmitido se puede corregir (líneas, cajas, tipo, regenerar, cabecera y cobros del invoice): queda en naranja, con la etiqueta <strong>EN BALANCE (con cambios)</strong>, y <strong>TRANSMITIR</strong> lo actualiza (el movimiento anterior sale del balance y entra el nuevo). Lo que quita un documento o le cambia la cuenta (quitar o transferir una factura, cambiarle la finca, borrar el invoice, eliminar el consolidado o cambiarle el cliente o la marca) no se puede: primero use <strong>Devolver del balance</strong> en ese mismo detalle.
            </li>
            <li><i class="icon-calculate" style="color: #5d4037;"></i> <strong>Comisión del comisionista:</strong> si la marcación del invoice tiene comisionista y porcentaje, al transmitir entra además su comisión (ese porcentaje sobre el total de flores) a la cuenta del comisionista. El porcentaje queda fijo en lo transmitido: un cambio posterior en la marcación vale para lo que se transmita después. Si se corrigen las flores, o el número o la fecha del invoice, el ícono pasa a naranja y la comisión se actualiza al transmitir (con el mismo comisionista y porcentaje). Al devolver el invoice se devuelve también su comisión.</li>
            <li><i class="icon-hash" style="color: #f9a825;"></i><i class="icon-hash" style="color: #9e9e9e;"></i> <strong>Guías:</strong> asignar una guía a todas las cajas, quitar una guía (o todas) o transferir las facturas a otro consolidado. Amarillo = todas las cajas tienen guía; gris = falta alguna o no hay cajas.</li>
            <li><i class="icon-shipping" style="color: #2e7d32;"></i> <strong>Entrega:</strong> confirma la entrega a la carguera de todas las cajas pendientes del consolidado (pregunta antes).</li>
            <li><i class="icon-thumbs-up" style="color: #88010e;"></i> <strong>Confirmar todo:</strong> confirma el producto, la finca, la guía y la entrega de todas las facturas del consolidado (muestra antes qué se va a confirmar y pregunta).</li>
            <li><i class="icon-accessibility fg-teal"></i> <strong>Trazabilidad:</strong> quién y cuándo creó el consolidado, y quién lo modificó por última vez.</li>
        </ul>
        <div style="margin: 4px 0 0 2px;">El packing por guía se genera desde la sección <strong>PACKING POR GUÍA</strong>, en los datos del consolidado.</div>

        <div class="ayuda_titulo">Filas</div>
        <ul>
            <li>Clic en cualquier parte de una fila abre ese consolidado: sus datos a la derecha y sus facturas abajo. Los íconos de OPC hacen cada uno lo suyo.</li>
            <li>Clic otra vez en la fila abierta: contrae o expande todas sus facturas.</li>
            <li>En el detalle: <strong>PENDIENTES</strong> expande solo las facturas con algo pendiente; <strong>EXPANDIR</strong> y <strong>CONTRAER</strong>, todas. El nombre de cada factura sale en rojo si le falta algo y en verde si está todo listo; al pasar el mouse se ve qué falta.</li>
            <li>La fila abierta queda marcada.</li>
            <li><i class="icon-thumbs-up" style="color: #2e7d32;"></i> <strong>Confirmar todo</strong> (en la cabecera de cada factura): hace en un paso lo que se pueda de esa factura. Confirma el producto y la finca sugeridos si todavía no están confirmados; asigna la guía a las cajas que no tienen, solo si el consolidado tiene una sola guía; y marca como entregadas las cajas que faltan. Antes muestra qué va a pasar (en verde lo que hará, en gris lo que no) y pregunta. Lo ya confirmado, asignado o entregado no se toca. Si la factura tiene errores (líneas sin medida, con alerta pendiente, sin número de caja, con tallos o precio en 0, o no cuadra con su TOTAL) no confirma nada: los lista y baja a la tarjeta para corregirla. Los botones de siempre siguen igual.</li>
            <li><i class="icon-warning" style="color: #cc7700;"></i> <i class="icon-warning" style="color: #2e7d32;"></i> Triángulo naranja: alerta de la lectura, pendiente de revisar. Triángulo verde: alerta ya revisada.</li>
            <li><strong>Mostrar PDF automáticamente</strong> (casilla sobre las facturas): encendida, el PDF de cada factura desplegada aparece solo cuando la factura está en pantalla, y se mantienen cargados como máximo 3 a la vez. Apagada, el PDF se abre con clic en su ícono <i class="icon-file-pdf" style="color: #88010e;"></i>, que funciona siempre. La casilla se recuerda en este navegador. Las facturas con Excel o sin adjunto no cambian.</li>
            <li><strong>Caja con rango:</strong> cuando la finca escribe varias cajas iguales en un renglón (por ejemplo "4-11"), queda una sola línea en la caja 4 que vale por todas sus cajas (8). Así cuenta en el FB de la grilla (4.0 en vez de 0.5), en las entregas, en las guías, en el packing, en el Excel y en el invoice; los tallos y los precios de la línea no cambian. Se entrega y recibe guía completa, con un solo clic. Al pasar el mouse por su FB dice "Cajas 4 a 11".</li>
        </ul>
    </div>

    <!-- Mini-menu flotante de formato (Excel / PDF): lo abren el icono puzzle del
         listado (toggle_menu_formato) y el bus de PACKING POR GUIA
         (toggle_menu_packing). -->
    <div id="id_menu_formato" style="display:none; position:absolute; background:#fff; border:1px solid #ccc; border-radius:4px; box-shadow:0 2px 8px rgba(0,0,0,0.15); padding:4px; z-index:9999; white-space:nowrap;">
        <a id="id_menu_excel" onclick="" style="cursor:pointer; color:#2e7d32; padding:4px 8px; display:inline-block;" title="Excel"><i class="icon-file-excel" style="font-size:16px;"></i></a>
        <a id="id_menu_pdf" onclick="" style="cursor:pointer; color:#88010e; padding:4px 8px; display:inline-block;" title="PDF"><i class="icon-file-pdf" style="font-size:16px;"></i></a>
    </div>

    <!-- Progreso flotante modal: overlay + caja crimson centrada. Bloquea
         la interaccion del usuario durante upload+procesamiento con IA. -->
    <div id="id_overlay_procesando" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.4); z-index:9998;"></div>
    <div id="id_flotante_procesando" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%, -50%); background:#fff; border:2px solid #88010e; border-radius:8px; padding:20px 30px; z-index:9999; min-width:350px; text-align:center; box-shadow:0 4px 20px rgba(0,0,0,0.3);">
        <div id="id_flotante_contenido"></div>
    </div>

</body>
</html>
