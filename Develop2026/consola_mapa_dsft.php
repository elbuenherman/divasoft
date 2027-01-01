<?php
include("variables_globales.php");
include("funciones.php");
include("valida_sesion.php");
// #111: MAPA DE RELACIONES. Pantalla de SOLO LECTURA: no cambia ningun dato.
// Entra por URL: consola_mapa_dsft.php?tipo=TIPO&codigo=N (tipos: CONSOLIDADO,
// FACTURA, GUIA, FINCA, CLIENTE, MARCACION, TRUCK, DAE, DESTINO, PRODUCTO,
// INVOICE). Sin parametros muestra el cuadro de busqueda grande.
// Exige sesion y el permiso 67 (hoja consola_mapa_dsft.php); sin el vuelve a
// home.php, como las demas hojas.
// Dos vistas: el mapa en columnas (un consolidado o una guia) y el mapa
// mental (cualquier tipo). Los datos llegan en UNA llamada AJAX por mapa
// (datos_mapa_dsft); el "+ N mas" de una rama pide rama_mapa_dsft.
// Las tecnicas del dibujo son las de consola_mapa_clientes.php (#080): curvas
// Bezier con los dos puntos de control a media distancia, reparto vertical de
// las tarjetas, resalte con el mouse, history.pushState y textos escapados.
// PARA VOLVER ATRAS: borrar este archivo y restaurar los demas desde respaldos_111.
// #112: una sola tarjeta por finca. La factura con la finca sin confirmar se
// agrupa en la tarjeta de la finca que el sistema le propone; la tarjeta queda
// normal con el indicador "N sin confirmar" y su linea sigue naranja punteada.
// PARA VOLVER ATRAS (#112): restaurar este archivo desde respaldos_112.
verifica_permisos_url("consola_mapa_dsft.php", $_SESSION['s_codigo']);
// CHEQUEO PERMISOS
$permiso[] = NULL;
consulta_permisos($_SESSION['s_codigo'], $permiso);
$usuario_web = $_SESSION['s_codigo'];
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1.0">
<?php include("css_v4.php"); ?>
<title><?php echo $titulo_hoja;?> - Mapa de relaciones</title>
<!-- Select2 -->
<link href="css/select2.min.css" rel="stylesheet" />
<script src="js/select2.min.js"></script>
<script src="js_comun_dsft.js?v=20270103"></script>
<style>
body.metro {
    background-color: #fdfdfd !important;
    background-image: none !important;
    }
body.metro.fondo_inicio_mapa {
    background-color: #ececec !important;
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

/* ===== Mapa de relaciones (#111): colores y medidas de la maqueta ===== */
.contenedor_relaciones {
    box-sizing: border-box;
    font-size: 12px;
    color: #222222;
    padding-bottom: 20px;
    }
.contenedor_relaciones a { color: #88010e; }
.contenedor_relaciones a:hover { color: #5c0009; }
.contenedor_relaciones .fila_mapa {
    padding: 10px 24px 0;
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    }
.contenedor_relaciones .titulo_mapa {
    margin: 0;
    font-size: 16px;
    line-height: 22px;
    letter-spacing: 0;
    color: #222222;
    }
.contenedor_relaciones .titulo_mapa span { color: #9a1616; }
.contenedor_relaciones .separador_mapa { flex-grow: 1; }
.contenedor_relaciones .boton_mapa {
    display: inline-block;
    padding: 5px 12px;
    border: 1px solid #bdbdbd;
    background: #ffffff;
    font-size: 11px;
    line-height: 15px;
    color: #222222;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    }
.contenedor_relaciones .boton_mapa:hover { border-color: #9a1616; color: #9a1616; }
.contenedor_relaciones .volver_mapa {
    font-size: 12px;
    color: #88010e;
    text-decoration: none;
    white-space: nowrap;
    }
.contenedor_relaciones .fila_filtros_mapa { gap: 10px; font-size: 11px; }
.contenedor_relaciones .fila_filtros_mapa input[type="text"] {
    width: 200px;
    height: 26px;
    min-height: 0;
    box-sizing: border-box;
    border: 1px solid #bdbdbd;
    padding: 4px 8px;
    margin: 0;
    font-size: 11px;
    text-transform: none;
    }
/* El <select> nativo solo guarda el lugar del Select2 (#104, A10). */
.contenedor_relaciones .fila_filtros_mapa select.select_oculto_mapa {
    visibility: hidden;
    width: 240px;
    height: 26px;
    margin: 0;
    }
.contenedor_relaciones .fila_filtros_mapa .select2-container .select2-selection--single { height: 26px; border-color: #bdbdbd; border-radius: 0; }
.contenedor_relaciones .fila_filtros_mapa .select2-container .select2-selection__rendered { font-size: 11px; line-height: 24px; }
.contenedor_relaciones .fila_filtros_mapa .select2-container .select2-selection__arrow { height: 24px; }
.contenedor_relaciones .fila_columnas_mapa { gap: 6px; font-size: 11px; }
.contenedor_relaciones .pildora_columna_mapa {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin: 0;
    padding: 3px 10px;
    border-radius: 12px;
    border: 1px solid #dddddd;
    background: #f6f6f6;
    color: #444444;
    font-size: 11px;
    line-height: 15px;
    cursor: pointer;
    user-select: none;
    }
.contenedor_relaciones .pildora_columna_mapa input {
    width: 12px;
    height: 12px;
    margin: 0;
    accent-color: #9a1616;
    cursor: pointer;
    }
.contenedor_relaciones .pildora_columna_mapa.marcada_columna_mapa {
    border-color: #f1b9b9;
    background: #fdecec;
    color: #9a1616;
    }
.contenedor_relaciones .franja_totales_mapa {
    margin-top: 10px;
    padding: 8px 24px;
    border-top: 1px solid #e6e6e6;
    border-bottom: 1px solid #e6e6e6;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    font-size: 11px;
    }
.contenedor_relaciones .chip_mapa {
    border-radius: 12px;
    padding: 3px 10px;
    border: 1px solid #dddddd;
    background: #f3f3f3;
    white-space: nowrap;
    line-height: 15px;
    font-size: 11px;
    }
.contenedor_relaciones .chip_rojo { background: #fdecec; color: #9a1616; border-color: #f1b9b9; }
.contenedor_relaciones .chip_naranja { background: #fff4e5; color: #8a4b00; border-color: #f3cf9b; }
.contenedor_relaciones .chip_gris { background: #f2f2f2; color: #5f5f5f; border-color: #cfcfcf; }
.contenedor_relaciones .chip_verde { background: #e8f2f2; color: #155a60; border-color: #b9d3d5; }
.contenedor_relaciones .chip_aviso_mapa { cursor: pointer; user-select: none; }
.contenedor_relaciones .chip_aviso_mapa:hover { filter: brightness(0.97); }
.contenedor_relaciones .chip_activo_mapa { outline: 2px solid currentColor; outline-offset: 1px; }

/* Lienzo: un SVG detras con las lineas y las tarjetas en HTML encima. */
.contenedor_relaciones .marco_lienzo_mapa {
    overflow-x: auto;
    padding: 14px 0 6px;
    }
.contenedor_relaciones .lienzo_mapa {
    position: relative;
    margin: 0 auto;
    }
.contenedor_relaciones .lienzo_mapa > svg {
    position: absolute;
    left: 0;
    top: 0;
    fill: none;
    stroke-linecap: round;
    pointer-events: none;
    }
.contenedor_relaciones .linea_mapa { transition: opacity 0.12s; }
.contenedor_relaciones .cabecera_columna_mapa {
    position: absolute;
    top: 0;
    height: 28px;
    box-sizing: border-box;
    background: #8f1616;
    color: #ffffff;
    font-size: 11px;
    letter-spacing: .08em;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 5px rgba(0, 0, 0, .18);
    white-space: nowrap;
    }
.contenedor_relaciones .tarjeta_mapa {
    position: absolute;
    box-sizing: border-box;
    height: 46px;
    padding: 5px 10px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    gap: 8px;
    background: #ffffff;
    border: 1px solid #cfcfcf;
    font-size: 12px;
    line-height: 16px;
    cursor: default;
    transition: opacity 0.12s;
    }
.contenedor_relaciones .tarjeta_mapa.con_mapa_mental { cursor: pointer; }
.contenedor_relaciones .tarjeta_mapa svg { flex: none; }
.contenedor_relaciones .tarjeta_mapa.familia_r_mapa { border-color: #d9c0c0; }
.contenedor_relaciones .tarjeta_mapa.familia_t_mapa { border-color: #b9d3d5; }
.contenedor_relaciones .tarjeta_mapa.columna_fincas_mapa { border-color: #cfcfcf; }
.contenedor_relaciones .texto_tarjeta_mapa { min-width: 0; flex: 1; }
.contenedor_relaciones .linea_texto_mapa {
    display: block;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
    }
.contenedor_relaciones .subtexto_mapa { font-size: 11px; color: #5f5f5f; line-height: 15px; }
/* Lo que falta: naranja punteado (pedido expreso). */
.contenedor_relaciones .tarjeta_mapa.estado_naranja_mapa {
    background: #fff8ee;
    border: 1px dashed #d88a1f;
    color: #8a4b00;
    }
.contenedor_relaciones .estado_naranja_mapa .subtexto_mapa { color: #8a4b00; }
/* NO VOLO e inactivos: gris punteado. */
.contenedor_relaciones .tarjeta_mapa.estado_gris_mapa {
    background: #f2f2f2;
    border: 1px dashed #b5b5b5;
    color: #5f5f5f;
    }
/* Indicador de lo que le falta a una factura (su tarjeta no cambia de color). */
.contenedor_relaciones .falta_factura_mapa {
    flex: none;
    min-width: 18px;
    height: 18px;
    box-sizing: border-box;
    padding: 0 4px;
    border-radius: 9px;
    background: #fff4e5;
    border: 1px dashed #d88a1f;
    color: #8a4b00;
    font-size: 10px;
    line-height: 16px;
    text-align: center;
    }
/* #112: la finca que el sistema propone para facturas que la tienen sin
   confirmar: la tarjeta queda normal y lleva este indicador. */
.contenedor_relaciones .sin_confirmar_mapa {
    display: inline-block;
    box-sizing: border-box;
    padding: 0 6px;
    border-radius: 8px;
    background: #fff4e5;
    border: 1px dashed #d88a1f;
    color: #8a4b00;
    font-size: 10px;
    line-height: 13px;
    vertical-align: 1px;
    }
.contenedor_relaciones .etiqueta_mapa {
    display: inline-block;
    margin-left: 6px;
    padding: 0 6px;
    border-radius: 8px;
    background: #ffffff;
    border: 1px solid #b5b5b5;
    color: #5f5f5f;
    font-size: 10px;
    line-height: 14px;
    vertical-align: 1px;
    }
/* Mouse encima: sus conexiones en el rojo del sistema; el resto atenuado. */
.contenedor_relaciones .mapa_resaltando .tarjeta_mapa:not(.resaltado_mapa) { opacity: 0.4; }
.contenedor_relaciones .mapa_resaltando .linea_mapa:not(.resaltado_mapa) { opacity: 0.35; }
.contenedor_relaciones .tarjeta_mapa.resaltado_mapa { box-shadow: 0 2px 8px rgba(154, 22, 22, .18); }
.contenedor_relaciones .tarjeta_mapa.resaltado_mapa.estado_normal_mapa {
    background: #fdf1f1;
    border: 2px solid #9a1616;
    padding: 4px 9px;
    }
.contenedor_relaciones .linea_mapa.resaltado_mapa.linea_normal_mapa {
    stroke: #9a1616;
    stroke-width: 2.4;
    }
.contenedor_relaciones .vacio_mapa {
    padding: 40px 10px;
    text-align: center;
    color: #5f5f5f;
    font-size: 12px;
    }
.contenedor_relaciones .leyenda_mapa {
    margin: 8px 24px 0;
    padding-top: 8px;
    border-top: 1px solid #e6e6e6;
    font-size: 11px;
    line-height: 15px;
    letter-spacing: 0;
    color: #5f5f5f;
    display: flex;
    flex-wrap: wrap;
    gap: 6px 22px;
    }
.contenedor_relaciones .leyenda_mapa b { color: #222222; }
.contenedor_relaciones .leyenda_mapa b.naranja_leyenda_mapa { color: #8a4b00; }

/* Mapa mental */
.contenedor_relaciones .centro_mapa {
    position: absolute;
    width: 280px;
    height: 96px;
    box-sizing: border-box;
    border-radius: 10px;
    background: #fdecec;
    border: 2px solid #9a1616;
    box-shadow: 0 4px 14px rgba(154, 22, 22, .22);
    padding: 12px 16px;
    }
.contenedor_relaciones .centro_mapa .nombre_centro_mapa {
    font-size: 18px;
    line-height: 24px;
    color: #9a1616;
    }
.contenedor_relaciones .centro_mapa .linea1_centro_mapa { margin-top: 2px; line-height: 16px; }
.contenedor_relaciones .centro_mapa .linea2_centro_mapa { margin-top: 2px; font-size: 11px; line-height: 15px; color: #444444; }
.contenedor_relaciones .pildora_rama_mapa {
    position: absolute;
    width: 150px;
    height: 26px;
    box-sizing: border-box;
    border-radius: 13px;
    border: 1px solid #9a1616;
    background: #ffffff;
    color: #9a1616;
    font-size: 10px;
    letter-spacing: .08em;
    display: flex;
    align-items: center;
    justify-content: center;
    white-space: nowrap;
    }
.contenedor_relaciones .pildora_rama_mapa.familia_t_mapa { border-color: #155a60; color: #155a60; }
.contenedor_relaciones .pildora_rama_mapa.estado_naranja_mapa { border: 1px solid #d88a1f; color: #8a4b00; background: #ffffff; }
.contenedor_relaciones .punta_mapa {
    position: absolute;
    width: 250px;
    height: 40px;
    box-sizing: border-box;
    border-radius: 8px;
    padding: 4px 12px;
    background: #fdf1f1;
    border: 1px solid #d9a3a3;
    display: flex;
    align-items: center;
    gap: 6px;
    line-height: 16px;
    }
.contenedor_relaciones .punta_mapa.familia_t_mapa { background: #e8f2f2; border-color: #9fc4c7; }
.contenedor_relaciones .punta_mapa.estado_naranja_mapa {
    background: #fff8ee;
    border: 1px dashed #d88a1f;
    color: #8a4b00;
    }
.contenedor_relaciones .punta_mapa.estado_naranja_mapa .subtexto_mapa,
.contenedor_relaciones .punta_mapa.estado_naranja_mapa .nombre_punta_mapa { color: #8a4b00; }
.contenedor_relaciones .punta_mapa.estado_gris_mapa {
    background: #f2f2f2;
    border: 1px dashed #b5b5b5;
    color: #5f5f5f;
    }
.contenedor_relaciones .punta_mapa .nombre_punta_mapa { color: #222222; }
.contenedor_relaciones .punta_mapa .nombre_punta_mapa.con_mapa_mental { cursor: pointer; }
.contenedor_relaciones .punta_mapa .nombre_punta_mapa.con_mapa_mental:hover { color: #9a1616; text-decoration: underline; }
.contenedor_relaciones .punta_mapa .abrir_punta_mapa {
    flex: none;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    border-radius: 4px;
    cursor: pointer;
    }
.contenedor_relaciones .punta_mapa .abrir_punta_mapa:hover { background: rgba(0, 0, 0, .07); }
.contenedor_relaciones .mas_rama_mapa {
    position: absolute;
    width: 250px;
    height: 30px;
    box-sizing: border-box;
    border-radius: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    background: #ffffff;
    border: 1px dashed #b5b5b5;
    color: #5f5f5f;
    cursor: pointer;
    user-select: none;
    }
.contenedor_relaciones .mas_rama_mapa:hover { border-color: #9a1616; color: #9a1616; }
.contenedor_relaciones select.rango_mapa {
    height: 26px;
    min-height: 0;
    margin: 0;
    padding: 2px 6px;
    border: 1px solid #bdbdbd;
    font-size: 11px;
    }

/* Sin parametros: el cuadro de busqueda grande y la ayuda. */
.contenedor_relaciones .inicio_mapa {
    display: flex;
    justify-content: center;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 40px;
    padding: 50px 24px 0;
    font-size: 13px;
    }
.contenedor_relaciones .inicio_mapa .texto_inicio_mapa { width: 300px; display: flex; flex-direction: column; gap: 14px; line-height: 1.55; }
.contenedor_relaciones .inicio_mapa .texto_inicio_mapa h1 { margin: 0; font-size: 22px; line-height: 1.25; letter-spacing: 0; color: #88010e; }
.contenedor_relaciones .inicio_mapa .centro_inicio_mapa { width: 520px; max-width: 100%; }
.contenedor_relaciones .caja_buscador_inicio_mapa {
    height: 46px;
    box-sizing: border-box;
    background: #ffffff;
    border: 2px solid #c9a227;
    border-radius: 4px;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0 14px;
    }
.contenedor_relaciones .caja_buscador_inicio_mapa input[type="text"].entrada_buscador_mapa,
.contenedor_relaciones .caja_buscador_inicio_mapa input[type="text"] {
    flex: 1;
    min-width: 0;
    height: 30px;
    min-height: 0;
    margin: 0;
    padding: 0;
    border: none;
    outline: none;
    box-shadow: none;
    background: transparent;
    font-size: 15px;
    line-height: 30px;
    text-transform: none;
    }
.contenedor_relaciones .nota_inicio_mapa { margin-top: 10px; font-size: 11px; color: #5f5f5f; line-height: 1.5; text-align: center; }
.contenedor_relaciones .rotulo_donde_mapa { font-size: 11px; letter-spacing: .08em; color: #5f5f5f; }
.contenedor_relaciones .donde_mapa { background: #ffffff; border: 1px solid #d6d6d6; border-top: 3px solid #9a1616; padding: 12px 14px; line-height: 1.9; }
.contenedor_relaciones .mensaje_mapa {
    margin: 60px auto 0;
    max-width: 560px;
    background: #ffffff;
    border: 1px solid #d6d6d6;
    border-top: 3px solid #9a1616;
    padding: 18px 22px;
    font-size: 13px;
    line-height: 1.5;
    text-align: center;
    }

/* Negritas: Metro pone font-weight normal en div, span y p, y su negrita es
   la familia 'Open Sans Bold' (igual que en consola_mapa_clientes.php). */
.contenedor_relaciones b,
.contenedor_relaciones strong,
.contenedor_relaciones h1,
.contenedor_relaciones h1 span,
.contenedor_relaciones .boton_mapa,
.contenedor_relaciones .volver_mapa,
.contenedor_relaciones .marcada_columna_mapa,
.contenedor_relaciones .falta_factura_mapa,
.contenedor_relaciones .sin_confirmar_mapa,
.contenedor_relaciones .chip_rojo,
.contenedor_relaciones .chip_naranja,
.contenedor_relaciones .chip_gris,
.contenedor_relaciones .chip_verde,
.contenedor_relaciones .cabecera_columna_mapa,
.contenedor_relaciones .pildora_rama_mapa,
.contenedor_relaciones .nombre_centro_mapa,
.contenedor_relaciones .linea1_centro_mapa,
.contenedor_relaciones .nombre_punta_mapa,
.contenedor_relaciones .rotulo_donde_mapa {
    font-family: 'Segoe UI Semibold_', 'Open Sans Bold', Verdana, Arial, Helvetica, sans-serif;
    font-weight: bold;
    }
</style>
<script language="javascript">
// ===== Variables globales =====
var global_mapa = null;              // la respuesta del servidor de la vista vigente
var global_pedido_mapa = 0;          // numero del pedido: las respuestas viejas se descartan
var global_columnas_mapa = {};       // columna -> 1 si esta marcada
var global_aviso_mapa = "";          // chip de aviso elegido ("" = ninguno)
var global_dibujo_mapa = null;       // lo pintado en columnas: tarjetas, lineas y sus facturas
var global_resaltados_mapa = [];     // elementos con resalte (mouse encima)
var global_espera_buscar_mapa = null;// pausa entre teclas de BUSCAR
var global_ultimo_dibujo_ms = 0;     // cuanto tardo el ultimo dibujo en columnas (para las pruebas)

// Columnas del mapa, en su orden fijo. MARCADA: las que van marcadas al entrar.
var COLUMNAS_MAPA = [
    {CLAVE: "CLIENTES",    TITULO: "CLIENTES",    COLOR: "R", ANCHO: 240, MARCADA: 0, UNO: "cliente",   VARIOS: "clientes"},
    {CLAVE: "MARCACIONES", TITULO: "MARCACIONES", COLOR: "R", ANCHO: 230, MARCADA: 1, UNO: "marcación", VARIOS: "marcaciones"},
    {CLAVE: "FINCAS",      TITULO: "FINCAS",      COLOR: "R", ANCHO: 250, MARCADA: 1, UNO: "finca",     VARIOS: "fincas"},
    {CLAVE: "FACTURAS",    TITULO: "FACTURAS",    COLOR: "R", ANCHO: 280, MARCADA: 1, UNO: "factura",   VARIOS: "facturas"},
    {CLAVE: "GUIAS",       TITULO: "GUÍAS",       COLOR: "T", ANCHO: 260, MARCADA: 1, UNO: "guía",      VARIOS: "guías"},
    {CLAVE: "DAE",         TITULO: "DAE",         COLOR: "T", ANCHO: 240, MARCADA: 0, UNO: "DAE",       VARIOS: "DAE"},
    {CLAVE: "TRUCKS",      TITULO: "TRUCKS",      COLOR: "T", ANCHO: 230, MARCADA: 0, UNO: "truck",     VARIOS: "trucks"},
    {CLAVE: "DESTINOS",    TITULO: "DESTINOS",    COLOR: "R", ANCHO: 220, MARCADA: 0, UNO: "destino",   VARIOS: "destinos"},
    {CLAVE: "PRODUCTOS",   TITULO: "PRODUCTOS",   COLOR: "T", ANCHO: 230, MARCADA: 1, UNO: "producto",  VARIOS: "productos"},
    {CLAVE: "INVOICES",    TITULO: "INVOICES",    COLOR: "R", ANCHO: 240, MARCADA: 1, UNO: "invoice",   VARIOS: "invoices"},
    {CLAVE: "BALANCE",     TITULO: "BALANCE",     COLOR: "T", ANCHO: 250, MARCADA: 0, UNO: "estado",    VARIOS: "estados"}
    ];
// Medidas de la maqueta (px).
var MAPA_ALTO_TARJETA = 46, MAPA_PASO_TARJETA = 62, MAPA_PRIMERA_TARJETA = 51, MAPA_MARGEN = 36;
var MENTAL_ANCHO = 1280, MENTAL_X_CENTRO = 500, MENTAL_ANCHO_CENTRO = 280, MENTAL_ALTO_CENTRO = 96;
var MENTAL_ANCHO_PILDORA = 150, MENTAL_ANCHO_PUNTA = 250, MENTAL_ALTO_PUNTA = 40, MENTAL_PASO_PUNTA = 48, MENTAL_SEPARACION_RAMA = 30;
// Lo que le falta a una factura: texto del chip (una y varias) y su color.
var AVISOS_MAPA = [
    {CLAVE: "INVOICE",   UNA: "factura sin invoice",                    VARIAS: "facturas sin invoice",                    CLASE: "chip_naranja"},
    {CLAVE: "FINCA",     UNA: "factura sin finca confirmada",           VARIAS: "facturas sin finca confirmada",           CLASE: "chip_rojo"},
    {CLAVE: "BALANCE",   UNA: "factura sin transmitir al balance",      VARIAS: "facturas sin transmitir al balance",      CLASE: "chip_naranja"},
    {CLAVE: "CAMBIOS",   UNA: "factura en el balance con cambios",      VARIAS: "facturas en el balance con cambios",      CLASE: "chip_naranja"},
    {CLAVE: "GUIA",      UNA: "factura sin guía",                       VARIAS: "facturas sin guía",                       CLASE: "chip_naranja"},
    {CLAVE: "PRODUCTO",  UNA: "factura sin producto confirmado",        VARIAS: "facturas sin producto confirmado",        CLASE: "chip_naranja"},
    {CLAVE: "MARCACION", UNA: "factura sin marcación",                  VARIAS: "facturas sin marcación",                  CLASE: "chip_naranja"},
    {CLAVE: "ENTREGA",   UNA: "factura con cajas sin entregar",         VARIAS: "facturas con cajas sin entregar",         CLASE: "chip_naranja"},
    {CLAVE: "CAJASGUIA", UNA: "factura con cajas sin guía confirmada",  VARIAS: "facturas con cajas sin guía confirmada",  CLASE: "chip_naranja"}
    ];
var TEXTO_FALTA_MAPA = {INVOICE: "Todavía no está en ningún invoice", BALANCE: "Sin transmitir al balance", CAMBIOS: "En el balance, con cambios", GUIA: "Sin guía",
    FINCA: "Sin finca confirmada", PRODUCTO: "Sin producto confirmado", MARCACION: "Sin marcación", ENTREGA: "Cajas sin entregar", CAJASGUIA: "Cajas sin guía confirmada"};

// ===== Iconos =====
function icono_mapa(clave, color, tamano)
    {
    var trazos = {
        CLIENTES:    '<circle cx="12" cy="8" r="4"></circle><path d="M4 21c1-4 4-6 8-6s7 2 8 6"></path>',
        MARCACIONES: '<path d="M3 12V4h8l10 10-8 8z"></path><circle cx="7.5" cy="8.5" r="1.5"></circle>',
        FINCAS:      '<path d="M3 21V10l9-6 9 6v11z"></path><path d="M9 21v-6h6v6"></path>',
        FACTURAS:    '<path d="M6 3h9l4 4v14H6z"></path><path d="M9 12h7M9 16h7"></path>',
        GUIAS:       '<path d="M2 16l20-7-6 12-3-6z"></path>',
        DAE:         '<path d="M6 3h9l4 4v14H6z"></path><path d="M9 14l2 2 4-4"></path>',
        TRUCKS:      '<path d="M2 6h11v10H2z"></path><path d="M13 9h5l3 3v4h-8"></path><circle cx="6" cy="18" r="2"></circle><circle cx="17" cy="18" r="2"></circle>',
        DESTINOS:    '<path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z"></path><circle cx="12" cy="10" r="2.5"></circle>',
        PRODUCTOS:   '<circle cx="12" cy="8" r="3.5"></circle><path d="M12 11.5V21M12 17c-2-2.5-4-2.5-5.5-1.5M12 15c2-2.5 4-2.5 5.5-1.5"></path>',
        INVOICES:    '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"></path><path d="M9 8h6M9 12h6"></path>',
        BALANCE:     '<path d="M12 4v16M7 20h10M5 8h14"></path><path d="M5 8l-3 6h6zM19 8l-3 6h6z"></path>',
        ABRIR:       '<path d="M14 4h6v6M20 4l-9 9"></path><path d="M18 14v6H4V6h6"></path>'
        };
    return '<svg aria-hidden="true" width="' + tamano + '" height="' + tamano + '" viewBox="0 0 24 24" fill="none" stroke="' + color + '" stroke-width="2" stroke-linejoin="round" stroke-linecap="round">' + (trazos[clave] || "") + '</svg>';
    }

// ===== Utilidades =====
// Mayusculas y sin tildes, para BUSCAR.
function normalizar_texto_mapa(texto)
    {
    return String(texto || "").normalize("NFD").replace(/[\u0300-\u036f]/g, "").toUpperCase().trim();
    }

// Orden de dos textos (los numeros dentro del texto, como numeros). Un solo
// comparador para toda la pantalla: crearlo en cada comparacion (localeCompare
// con opciones) hacia lentos los dibujos.
var global_comparador_mapa = (window.Intl && Intl.Collator) ? new Intl.Collator("es", {numeric: true}) : null;
function comparar_textos_mapa(a, b)
    {
    if(global_comparador_mapa)
        return global_comparador_mapa.compare(String(a), String(b));
    return String(a).localeCompare(String(b));
    }

function plural_mapa(numero, singular, plural)
    {
    return numero + " " + (numero == 1 ? singular : plural);
    }

// "$1250.50": el formato unico de los numeros (regla #108: sin separador de
// miles, punto decimal). Da lo mismo que formato_numero_dsft(valor, 2), con
// sus mismas opciones, pero con UN formateador para toda la pantalla y cada
// monto armado una sola vez: formato_numero_dsft crea un formateador en cada
// llamada y el primer dibujo de un mapa grande pide cientos de montos.
var global_formato_monto_mapa = (window.Intl && Intl.NumberFormat) ? new Intl.NumberFormat("en-US", {minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: false}) : null;
var global_montos_mapa = {};
function monto_mapa(valor)
    {
    var centavos = Math.round(parseFloat(valor) * 100);
    if(isNaN(centavos))
        centavos = 0;
    if(global_montos_mapa[centavos] === undefined)
        global_montos_mapa[centavos] = (centavos < 0 ? "-" : "") + "$"
            + (global_formato_monto_mapa ? global_formato_monto_mapa.format(Math.abs(centavos) / 100) : formato_numero_dsft(Math.abs(centavos) / 100, 2));
    return global_montos_mapa[centavos];
    }

function messageBox(texto)
    {
    $("#id_espera").hide();
    $("#dialog").html(texto);
    $("#dialog").dialog("open");
    }

// Curva Bezier con los dos puntos de control a media distancia horizontal
// (la de consola_mapa_clientes.php).
function curva_mapa(x1, y1, x2, y2)
    {
    var medio = Math.round((x1 + x2) / 2);
    return "M" + x1 + " " + y1 + " C" + medio + " " + y1 + " " + medio + " " + y2 + " " + x2 + " " + y2;
    }

// Cada tarjeta a la altura promedio de sus conexiones; si dos se encimarian,
// el grupo se reparte alrededor de su promedio (posicionar_trucks_mapa de
// consola_mapa_clientes.php, con el paso como parametro).
function posicionar_tarjetas_mapa(tarjetas, minimo, paso)
    {
    tarjetas.sort(function(a, b)
        {
        return (a.OBJETIVO - b.OBJETIVO) || (a.ORDEN - b.ORDEN);
        });
    var bloques = [];
    for(var i=1; i<=tarjetas.length; i++)
        {
        bloques.push({INICIO: i - 1, CANTIDAD: 1, SUMA: tarjetas[i-1].OBJETIVO});
        for(var intento=1; intento<=bloques.length; intento++)
            {
            if(bloques.length < 2)
                break;
            var ultimo = bloques[bloques.length - 1];
            var anterior = bloques[bloques.length - 2];
            var fin_anterior = anterior.SUMA / anterior.CANTIDAD + (anterior.CANTIDAD - 1) * paso;
            if(ultimo.SUMA / ultimo.CANTIDAD >= fin_anterior + paso)
                break;
            anterior.SUMA = anterior.SUMA + ultimo.SUMA - ultimo.CANTIDAD * anterior.CANTIDAD * paso;
            anterior.CANTIDAD += ultimo.CANTIDAD;
            bloques.pop();
            }
        }
    var previo = minimo - paso;
    for(var b=1; b<=bloques.length; b++)
        {
        var bloque = bloques[b-1];
        var inicio = bloque.SUMA / bloque.CANTIDAD;
        for(var k=1; k<=bloque.CANTIDAD; k++)
            {
            var y = Math.max(Math.round(inicio + (k - 1) * paso), previo + paso);
            tarjetas[bloque.INICIO + k - 1].Y = y;
            previo = y;
            }
        }
    return previo;
    }

// ===== URL y navegacion (pushState) =====
function estado_url_mapa()
    {
    var parametros = new URLSearchParams(window.location.search);
    var dias = parametros.get("dias");
    return {
        TIPO:   String(parametros.get("tipo") || "").toUpperCase().replace(/[^A-Z]/g, ""),
        CODIGO: parseInt(parametros.get("codigo")) || 0,
        LINEA:  parseInt(parametros.get("linea")) || 0,
        VISTA:  (String(parametros.get("vista") || "").toUpperCase() == "MENTAL") ? "MENTAL" : "",
        DIAS:   (dias === null || isNaN(parseInt(dias))) ? 90 : parseInt(dias),
        VT:     String(parametros.get("vt") || "").toUpperCase().replace(/[^A-Z]/g, ""),
        VC:     parseInt(parametros.get("vc")) || 0,
        HAYTIPO: parametros.has("tipo")
        };
    }

function url_mapa(estado)
    {
    var url = "consola_mapa_dsft.php?tipo=" + encodeURIComponent(estado.TIPO) + "&codigo=" + (parseInt(estado.CODIGO) || 0);
    if(parseInt(estado.LINEA) > 0)
        url += "&linea=" + parseInt(estado.LINEA);
    if(estado.VISTA == "MENTAL")
        url += "&vista=MENTAL";
    if(estado.DIAS !== undefined && parseInt(estado.DIAS) != 90)
        url += "&dias=" + parseInt(estado.DIAS);
    if((estado.VT == "CONSOLIDADO" || estado.VT == "GUIA") && parseInt(estado.VC) > 0)
        url += "&vt=" + estado.VT + "&vc=" + parseInt(estado.VC);
    return url;
    }

// Cambia de mapa sin recargar la pagina. La usa tambien el buscador de la barra.
function ir_a_url_mapa_dsft(url)
    {
    history.pushState({}, "", url);
    cargar_segun_url_mapa();
    }

// Abre el mapa mental de un elemento. Desde el mapa en columnas anota de donde
// se viene (vt y vc), para el enlace "Volver al mapa del consolidado N".
function ir_a_mental_mapa(tipo, codigo, linea)
    {
    var actual = estado_url_mapa();
    var estado = {TIPO: tipo, CODIGO: codigo, LINEA: linea, VISTA: (tipo == "CONSOLIDADO" || tipo == "GUIA") ? "MENTAL" : "", DIAS: actual.DIAS, VT: actual.VT, VC: actual.VC};
    if(global_mapa && global_mapa.VISTA == "COLUMNAS")
        {
        estado.VT = global_mapa.TIPO;
        estado.VC = global_mapa.CODIGO;
        }
    ir_a_url_mapa_dsft(url_mapa(estado));
    }

function mostrar_vista_mapa(vista)
    {
    $("#id_vista_inicio_mapa").css("display", vista == "INICIO" ? "block" : "none");
    $("#id_vista_columnas_mapa").css("display", vista == "COLUMNAS" ? "block" : "none");
    $("#id_vista_mental_mapa").css("display", vista == "MENTAL" ? "block" : "none");
    $("#id_vista_mensaje_mapa").css("display", vista == "MENSAJE" ? "block" : "none");
    $("body").toggleClass("fondo_inicio_mapa", vista == "INICIO");
    }

function mostrar_mensaje_mapa(texto)
    {
    global_mapa = null;
    $("#id_texto_mensaje_mapa").text(texto);
    mostrar_vista_mapa("MENSAJE");
    document.title = "Mapa de relaciones";
    }

// Una sola llamada AJAX por mapa: trae todo en JSON.
function cargar_segun_url_mapa()
    {
    var estado = estado_url_mapa();
    quitar_resalte_mapa();
    global_pedido_mapa++;
    var pedido = global_pedido_mapa;
    if(!estado.HAYTIPO)
        {
        global_mapa = null;
        $("#id_espera").hide();
        mostrar_vista_mapa("INICIO");
        document.title = "Mapa de relaciones";
        return;
        }
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=datos_mapa_dsft&parametro1=" + encodeURIComponent(estado.TIPO) + "&parametro2=" + estado.CODIGO
        + "&parametro3=" + estado.VISTA + "&parametro4=" + estado.DIAS + "&parametro5=" + estado.LINEA;
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        if(pedido != global_pedido_mapa)
            return;
        $("#id_espera").hide();
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = {ERROR: "No se pudo cargar el mapa"};
            }
        if(datos.ERROR)
            {
            mostrar_mensaje_mapa(datos.ERROR);
            return;
            }
        if(parseInt(datos.EXISTE) != 1)
            {
            mostrar_mensaje_mapa(datos.MENSAJE || "Ese elemento no existe.");
            return;
            }
        global_mapa = datos;
        global_aviso_mapa = "";
        window.scrollTo(0, 0);
        if(datos.VISTA == "COLUMNAS")
            {
            $("#id_buscar_mapa").val("");
            llenar_detalle_mapa();
            mostrar_vista_mapa("COLUMNAS");
            pintar_columnas_mapa();
            }
        else
            {
            mostrar_vista_mapa("MENTAL");
            pintar_mental_mapa();
            }
        });
    obj_ajax.error(function(xhr)
        {
        if(pedido != global_pedido_mapa)
            return;
        $("#id_espera").hide();
        // Sin sesion o sin permiso: el aviso lo pone la barra.
        if(xhr && (xhr.status == 401 || xhr.status == 403))
            return;
        mostrar_mensaje_mapa("No se pudo cargar el mapa");
        });
    }

// ===== Mapa en columnas =====
// Columnas marcadas: se recuerdan en el navegador de cada persona.
function leer_columnas_mapa()
    {
    var guardadas = null;
    try
        {
        guardadas = JSON.parse(window.localStorage.getItem("dsft_mapa_columnas"));
        }
    catch(e)
        {
        guardadas = null;
        }
    global_columnas_mapa = {};
    for(var i=1; i<=COLUMNAS_MAPA.length; i++)
        {
        var columna = COLUMNAS_MAPA[i-1];
        if(guardadas && typeof guardadas == "object" && guardadas.length !== undefined)
            global_columnas_mapa[columna.CLAVE] = (guardadas.indexOf(columna.CLAVE) >= 0) ? 1 : 0;
        else
            global_columnas_mapa[columna.CLAVE] = columna.MARCADA;
        }
    }

function guardar_columnas_mapa()
    {
    var marcadas = [];
    for(var i=1; i<=COLUMNAS_MAPA.length; i++)
        {
        if(global_columnas_mapa[COLUMNAS_MAPA[i-1].CLAVE] == 1)
            marcadas.push(COLUMNAS_MAPA[i-1].CLAVE);
        }
    try
        {
        window.localStorage.setItem("dsft_mapa_columnas", JSON.stringify(marcadas));
        }
    catch(e)
        {
        }
    }

function pintar_pildoras_columnas_mapa()
    {
    var html = '<strong>COLUMNAS:</strong>';
    for(var i=1; i<=COLUMNAS_MAPA.length; i++)
        {
        var columna = COLUMNAS_MAPA[i-1];
        var marcada = (global_columnas_mapa[columna.CLAVE] == 1);
        html += '<label class="pildora_columna_mapa' + (marcada ? " marcada_columna_mapa" : "") + '"><input type="checkbox" data-columna="' + columna.CLAVE + '"' + (marcada ? " checked" : "") + ' />' + columna.TITULO + '</label>';
        }
    $("#id_columnas_mapa").html(html);
    }

// VER DETALLE DE: todos los elementos del mapa que tienen mapa mental.
function llenar_detalle_mapa()
    {
    var html = '<option value=""></option>';
    var elementos = global_mapa.ELEMENTOS;
    var claves = Object.keys(elementos);
    for(var c=1; c<=COLUMNAS_MAPA.length; c++)
        {
        var columna = COLUMNAS_MAPA[c-1];
        var opciones = [];
        for(var i=1; i<=claves.length; i++)
            {
            var elemento = elementos[claves[i-1]];
            if(elemento.COLUMNA == columna.CLAVE && elemento.TIPO != "" && global_mapa.TIPOS[elemento.TIPO])
                opciones.push(elemento);
            }
        if(opciones.length == 0)
            continue;
        opciones.sort(function(a, b)
            {
            return comparar_textos_mapa(a.NOMBRE, b.NOMBRE);
            });
        html += '<optgroup label="' + escapar_html_dsft(columna.TITULO) + '">';
        for(var i=1; i<=opciones.length; i++)
            {
            html += '<option value="' + escapar_html_dsft(opciones[i-1].CLAVE) + '">' + escapar_html_dsft(opciones[i-1].NOMBRE) + '</option>';
            }
        html += '</optgroup>';
        }
    $("#id_detalle_mapa").html(html).val("").trigger("change.select2");
    }

// El texto de todo lo que conecta una factura, para BUSCAR.
function texto_factura_mapa(factura)
    {
    if(factura.TEXTOBUSCAR !== undefined)
        return factura.TEXTOBUSCAR;
    var texto = factura.NUMERO + " " + factura.FINCA + " " + factura.MARCA;
    var columnas = Object.keys(factura.REL);
    for(var c=1; c<=columnas.length; c++)
        {
        var claves = factura.REL[columnas[c-1]];
        for(var k=1; k<=claves.length; k++)
            {
            if(global_mapa.ELEMENTOS[claves[k-1]])
                texto += " " + global_mapa.ELEMENTOS[claves[k-1]].NOMBRE;
            }
        }
    factura.TEXTOBUSCAR = normalizar_texto_mapa(texto);
    return factura.TEXTOBUSCAR;
    }

// Las facturas que se ven: todas, o las de BUSCAR y del chip de aviso elegido.
function facturas_visibles_mapa()
    {
    var buscado = normalizar_texto_mapa($("#id_buscar_mapa").val());
    var visibles = [];
    for(var i=1; i<=global_mapa.FACTURAS.length; i++)
        {
        var factura = global_mapa.FACTURAS[i-1];
        if(buscado != "" && texto_factura_mapa(factura).indexOf(buscado) < 0)
            continue;
        if(global_aviso_mapa == "NOVOLO" && parseInt(factura.NOVOLO) != 1)
            continue;
        if(global_aviso_mapa != "" && global_aviso_mapa != "NOVOLO" && factura.FALTA.indexOf(global_aviso_mapa) < 0)
            continue;
        visibles.push(factura);
        }
    return visibles;
    }

function chip_aviso_mapa(clave, clase, texto)
    {
    var activo = (global_aviso_mapa == clave) ? " chip_activo_mapa" : "";
    var titulo = (global_aviso_mapa == clave) ? "Clic: ver todo" : "Clic: ver solo esto";
    return '<span class="chip_mapa chip_aviso_mapa ' + clase + activo + '" data-aviso="' + clave + '" title="' + titulo + '">' + texto + '</span>';
    }

// Franja de totales (de lo que se ve, sin las NO VOLO) y chips de avisos (de
// todo el mapa: un clic deja ver solo lo que tiene ese aviso).
function pintar_totales_mapa(visibles)
    {
    var fincas = {}, guias = {};
    var facturas = 0, cajas = 0, tallos = 0, valor = 0;
    for(var i=1; i<=visibles.length; i++)
        {
        var factura = visibles[i-1];
        if(parseInt(factura.NOVOLO) == 1)
            continue;
        facturas++;
        cajas += parseInt(factura.CAJAS);
        tallos += parseInt(factura.TALLOS);
        valor += Math.round(parseFloat(factura.VALOR) * 100);
        var claves_fincas = factura.REL.FINCAS || [];
        for(var k=1; k<=claves_fincas.length; k++)
            fincas[claves_fincas[k-1]] = 1;
        var claves_guias = factura.REL.GUIAS || [];
        for(var k=1; k<=claves_guias.length; k++)
            {
            // "SIN GUIA" no es una guia.
            if(claves_guias[k-1] != "GUIAS-0")
                guias[claves_guias[k-1]] = 1;
            }
        }
    var numero_fincas = Object.keys(fincas).length;
    var numero_guias = Object.keys(guias).length;
    var html = '<span class="chip_mapa" id="id_totales_mapa" data-fincas="' + numero_fincas + '" data-facturas="' + facturas + '" data-guias="' + numero_guias + '" data-cajas="' + cajas + '" data-tallos="' + tallos + '" data-valor="' + formato_numero_dsft(valor / 100, 2) + '">'
        + '<b>' + numero_fincas + '</b> ' + (numero_fincas == 1 ? "finca" : "fincas")
        + ' · <b>' + facturas + '</b> ' + (facturas == 1 ? "factura" : "facturas")
        + ' · <b>' + numero_guias + '</b> ' + (numero_guias == 1 ? "guía" : "guías")
        + ' · <b>' + cajas + '</b> ' + (cajas == 1 ? "caja" : "cajas")
        + ' · <b>' + tallos + '</b> ' + (tallos == 1 ? "tallo" : "tallos")
        + ' · <b>' + monto_mapa(valor / 100) + '</b></span>';
    var cuenta = {};
    var no_volo = 0;
    for(var i=1; i<=global_mapa.FACTURAS.length; i++)
        {
        var factura = global_mapa.FACTURAS[i-1];
        if(parseInt(factura.NOVOLO) == 1)
            no_volo++;
        for(var k=1; k<=factura.FALTA.length; k++)
            cuenta[factura.FALTA[k-1]] = (cuenta[factura.FALTA[k-1]] || 0) + 1;
        }
    for(var a=1; a<=AVISOS_MAPA.length; a++)
        {
        var aviso = AVISOS_MAPA[a-1];
        if(cuenta[aviso.CLAVE] > 0)
            html += chip_aviso_mapa(aviso.CLAVE, aviso.CLASE, plural_mapa(cuenta[aviso.CLAVE], aviso.UNA, aviso.VARIAS));
        }
    if(no_volo > 0)
        html += chip_aviso_mapa("NOVOLO", "chip_gris", plural_mapa(no_volo, "factura NO VOLÓ", "facturas NO VOLÓ") + " (no suman)");
    if(global_mapa.FACTURAS.length > 0 && Object.keys(cuenta).length == 0)
        html += '<span class="chip_mapa chip_verde">Nada por resolver</span>';
    $("#id_franja_mapa").html(html);
    }

// Orden de los nombres: lo que falta ("SIN ...") al final.
function comparar_elementos_mapa(a, b)
    {
    if(parseInt(a.NARANJA) != parseInt(b.NARANJA) && (a.CODIGO == 0 || b.CODIGO == 0) && (a.TIPO == "" || b.TIPO == ""))
        return parseInt(a.NARANJA) - parseInt(b.NARANJA);
    return comparar_textos_mapa(a.NOMBRE, b.NOMBRE) || String(a.CLAVE).localeCompare(String(b.CLAVE));
    }

function pintar_columnas_mapa()
    {
    if(!global_mapa || global_mapa.VISTA != "COLUMNAS")
        return;
    var inicio = (window.performance && performance.now) ? performance.now() : 0;
    // El ancho disponible se lee antes de escribir nada en la pagina: leerlo
    // despues obligaba al navegador a acomodarla dos veces en cada dibujo.
    var disponible = Math.max(600, document.getElementById("id_marco_columnas_mapa").clientWidth);
    quitar_resalte_mapa();
    var datos = global_mapa;
    var elementos = datos.ELEMENTOS;
    document.title = datos.TITULO + " " + datos.SUBTITULO;
    $("#id_titulo_columnas_mapa").html(escapar_html_dsft(datos.TITULO) + ' <span>' + escapar_html_dsft(datos.SUBTITULO) + '</span>'
        + (datos.ETIQUETA != "" ? '<span class="etiqueta_mapa">' + escapar_html_dsft(datos.ETIQUETA) + '</span>' : ''));
    if(datos.ABRIR && datos.ABRIR.URL != "")
        $("#id_abrir_columnas_mapa").attr("href", datos.ABRIR.URL).text(datos.ABRIR.TEXTO).css("display", "inline-block");
    else
        $("#id_abrir_columnas_mapa").css("display", "none");
    $("#id_mental_columnas_mapa").text(datos.TIPO == "GUIA" ? "VER EL MAPA MENTAL DE LA GUÍA" : "VER EL MAPA MENTAL DEL CONSOLIDADO");
    pintar_pildoras_columnas_mapa();
    var visibles = facturas_visibles_mapa();
    pintar_totales_mapa(visibles);

    var lienzo = $("#id_lienzo_columnas_mapa");
    var columnas = [];
    for(var c=1; c<=COLUMNAS_MAPA.length; c++)
        {
        if(global_columnas_mapa[COLUMNAS_MAPA[c-1].CLAVE] == 1)
            columnas.push({DEF: COLUMNAS_MAPA[c-1], TARJETAS: [], POR_CLAVE: {}});
        }
    global_dibujo_mapa = {tarjetas: {}, facturas_de: {}, lineas: []};
    if(datos.FACTURAS.length == 0)
        {
        lienzo.css({width: "auto", height: "auto"}).html('<div class="vacio_mapa">' + (datos.TIPO == "GUIA" ? "Esta guía no tiene facturas." : "Este consolidado no tiene facturas.") + '</div>');
        return;
        }
    if(columnas.length == 0)
        {
        lienzo.css({width: "auto", height: "auto"}).html('<div class="vacio_mapa">Marque al menos una columna.</div>');
        return;
        }
    if(visibles.length == 0)
        {
        lienzo.css({width: "auto", height: "auto"}).html('<div class="vacio_mapa">Ninguna factura coincide con lo que se busca.</div>');
        return;
        }

    // Los elementos de cada columna, con lo que juntan sus facturas visibles.
    for(var c=1; c<=columnas.length; c++)
        {
        var columna = columnas[c-1];
        for(var i=1; i<=visibles.length; i++)
            {
            var factura = visibles[i-1];
            var claves = factura.REL[columna.DEF.CLAVE] || [];
            for(var k=1; k<=claves.length; k++)
                {
                var clave = claves[k-1];
                var elemento = elementos[clave];
                if(!elemento)
                    continue;
                var tarjeta = columna.POR_CLAVE[clave];
                if(!tarjeta)
                    {
                    tarjeta = {CLAVE: clave, ELEMENTO: elemento, FACTURAS: [], INDICES: {}, NUMERO: 0, CAJAS: 0, VALOR: 0, OBJETIVO: 0, ORDEN: 0, Y: 0};
                    columna.POR_CLAVE[clave] = tarjeta;
                    columna.TARJETAS.push(tarjeta);
                    }
                tarjeta.FACTURAS.push(factura);
                tarjeta.INDICES[factura.CODIGO] = 1;
                if(parseInt(factura.NOVOLO) != 1)
                    {
                    tarjeta.NUMERO++;
                    var cajas_guia = (columna.DEF.CLAVE == "GUIAS" && factura.CAJASGUIA && parseInt(factura.CAJASGUIA[clave]) > 0) ? parseInt(factura.CAJASGUIA[clave]) : parseInt(factura.CAJAS);
                    tarjeta.CAJAS += cajas_guia;
                    tarjeta.VALOR += Math.round(parseFloat(factura.VALOR) * 100);
                    }
                }
            }
        }

    // La columna que manda el orden vertical: FACTURAS si se ve; si no, la
    // que tiene mas elementos.
    var guia_vertical = null;
    for(var c=1; c<=columnas.length; c++)
        {
        if(columnas[c-1].DEF.CLAVE == "FACTURAS")
            guia_vertical = columnas[c-1];
        }
    if(!guia_vertical)
        {
        guia_vertical = columnas[0];
        for(var c=1; c<=columnas.length; c++)
            {
            if(columnas[c-1].TARJETAS.length > guia_vertical.TARJETAS.length)
                guia_vertical = columnas[c-1];
            }
        }
    if(guia_vertical.DEF.CLAVE == "FACTURAS")
        guia_vertical.TARJETAS.sort(function(a, b)
            {
            return comparar_textos_mapa(a.FACTURAS[0].FINCA, b.FACTURAS[0].FINCA)
                || comparar_textos_mapa(a.ELEMENTO.NOMBRE, b.ELEMENTO.NOMBRE) || (a.ELEMENTO.CODIGO - b.ELEMENTO.CODIGO);
            });
    else
        guia_vertical.TARJETAS.sort(function(a, b)
            {
            return comparar_elementos_mapa(a.ELEMENTO, b.ELEMENTO);
            });
    // Altura de cada factura segun la columna guia (promedio de sus elementos en ella).
    var altura_factura = {};
    var suma_factura = {}, cuenta_factura = {};
    for(var i=1; i<=guia_vertical.TARJETAS.length; i++)
        {
        var tarjeta = guia_vertical.TARJETAS[i-1];
        tarjeta.Y = MAPA_PRIMERA_TARJETA + (i - 1) * MAPA_PASO_TARJETA;
        for(var k=1; k<=tarjeta.FACTURAS.length; k++)
            {
            var codigo = tarjeta.FACTURAS[k-1].CODIGO;
            suma_factura[codigo] = (suma_factura[codigo] || 0) + tarjeta.Y;
            cuenta_factura[codigo] = (cuenta_factura[codigo] || 0) + 1;
            }
        }
    for(var i=1; i<=visibles.length; i++)
        {
        var codigo = visibles[i-1].CODIGO;
        altura_factura[codigo] = cuenta_factura[codigo] ? suma_factura[codigo] / cuenta_factura[codigo] : MAPA_PRIMERA_TARJETA;
        }
    var alto = MAPA_PRIMERA_TARJETA + (guia_vertical.TARJETAS.length - 1) * MAPA_PASO_TARJETA + MAPA_ALTO_TARJETA;
    for(var c=1; c<=columnas.length; c++)
        {
        var columna = columnas[c-1];
        if(columna == guia_vertical)
            continue;
        columna.TARJETAS.sort(function(a, b)
            {
            return comparar_elementos_mapa(a.ELEMENTO, b.ELEMENTO);
            });
        for(var i=1; i<=columna.TARJETAS.length; i++)
            {
            var tarjeta = columna.TARJETAS[i-1];
            var suma = 0;
            for(var k=1; k<=tarjeta.FACTURAS.length; k++)
                suma += altura_factura[tarjeta.FACTURAS[k-1].CODIGO];
            tarjeta.OBJETIVO = suma / tarjeta.FACTURAS.length;
            tarjeta.ORDEN = i;
            }
        var ultimo = posicionar_tarjetas_mapa(columna.TARJETAS, MAPA_PRIMERA_TARJETA, MAPA_PASO_TARJETA);
        alto = Math.max(alto, ultimo + MAPA_ALTO_TARJETA);
        }

    // Ancho: las medidas de la maqueta. Si no entran todas, el lienzo crece a
    // lo ancho (scroll horizontal) en vez de encimar o achicar las tarjetas.
    var suma_anchos = 0;
    for(var c=1; c<=columnas.length; c++)
        {
        columnas[c-1].ANCHO = columnas[c-1].DEF.ANCHO;
        suma_anchos += columnas[c-1].ANCHO;
        }
    var separacion = (columnas.length > 1) ? Math.round((disponible - 2 * MAPA_MARGEN - suma_anchos) / (columnas.length - 1)) : 0;
    separacion = Math.max(70, Math.min(190, separacion));
    var x = MAPA_MARGEN;
    if(columnas.length == 1)
        x = Math.round((disponible - columnas[0].ANCHO) / 2);
    for(var c=1; c<=columnas.length; c++)
        {
        columnas[c-1].X = x;
        x += columnas[c-1].ANCHO + separacion;
        }
    var ancho = (columnas.length == 1) ? disponible : x - separacion + MAPA_MARGEN;
    if(ancho < disponible && columnas.length > 1)
        {
        // Sobra lugar: el dibujo va centrado.
        var corrimiento = Math.round((disponible - ancho) / 2);
        for(var c=1; c<=columnas.length; c++)
            columnas[c-1].X += corrimiento;
        ancho = disponible;
        }
    alto += 14;

    // Lineas entre cada columna y la visible siguiente. Con FACTURAS a un
    // lado, una linea por factura; entre otras dos columnas, una por par de
    // elementos que comparten facturas, con el grosor segun las cajas.
    var html_lineas = "";
    var lineas = [];
    for(var c=1; c<=columnas.length-1; c++)
        {
        var izquierda = columnas[c-1];
        var derecha = columnas[c];
        var pares = {};
        var orden_pares = [];
        var mayor = 1;
        for(var i=1; i<=visibles.length; i++)
            {
            var factura = visibles[i-1];
            var claves_a = factura.REL[izquierda.DEF.CLAVE] || [];
            var claves_b = factura.REL[derecha.DEF.CLAVE] || [];
            for(var a=1; a<=claves_a.length; a++)
                {
                for(var b=1; b<=claves_b.length; b++)
                    {
                    var nombre = claves_a[a-1] + "|" + claves_b[b-1];
                    if(!pares[nombre])
                        {
                        pares[nombre] = {A: izquierda.POR_CLAVE[claves_a[a-1]], B: derecha.POR_CLAVE[claves_b[b-1]], FACTURAS: {}, CAJAS: 0, VOLARON: 0, SINCONFIRMAR: 0};
                        orden_pares.push(nombre);
                        }
                    // #112: la factura tiene sin confirmar la finca de esta union.
                    if(factura.SINCONFIRMAR && (factura.SINCONFIRMAR[claves_a[a-1]] || factura.SINCONFIRMAR[claves_b[b-1]]))
                        pares[nombre].SINCONFIRMAR = 1;
                    pares[nombre].FACTURAS[factura.CODIGO] = 1;
                    if(parseInt(factura.NOVOLO) != 1)
                        {
                        pares[nombre].CAJAS += parseInt(factura.CAJAS);
                        pares[nombre].VOLARON++;
                        }
                    mayor = Math.max(mayor, pares[nombre].CAJAS);
                    }
                }
            }
        var con_facturas = (izquierda.DEF.CLAVE == "FACTURAS" || derecha.DEF.CLAVE == "FACTURAS");
        for(var p=1; p<=orden_pares.length; p++)
            {
            var par = pares[orden_pares[p-1]];
            if(!par.A || !par.B)
                continue;
            var d = curva_mapa(izquierda.X + izquierda.ANCHO, par.A.Y + MAPA_ALTO_TARJETA / 2, derecha.X, par.B.Y + MAPA_ALTO_TARJETA / 2);
            var grosor = con_facturas ? 1.6 : Math.round((1.6 + 4.4 * par.CAJAS / mayor) * 10) / 10;
            // Naranja punteada: la linea que llega a algo que falta, y la que une
            // una finca con una factura que la tiene sin confirmar (#112).
            var falta = (parseInt(par.B.ELEMENTO.NARANJA) == 1 && par.B.ELEMENTO.COLUMNA != "FACTURAS") || (parseInt(par.A.ELEMENTO.NARANJA) == 1 && par.A.ELEMENTO.COLUMNA != "FACTURAS") || par.SINCONFIRMAR == 1;
            var estilo = 'class="linea_mapa linea_normal_mapa" stroke="' + ((derecha.DEF.CLAVE == "FACTURAS" ? izquierda.DEF.COLOR : derecha.DEF.COLOR) == "T" ? "#a9c9cb" : "#dcbcbc") + '" stroke-width="' + grosor + '"';
            if(falta)
                estilo = 'class="linea_mapa linea_naranja_mapa" stroke="#d88a1f" stroke-width="' + Math.min(3, Math.max(1.6, grosor)) + '" stroke-dasharray="4 4"';
            else if(par.VOLARON == 0)
                estilo = 'class="linea_mapa linea_gris_mapa" stroke="#c4c4c4" stroke-width="1.6" stroke-dasharray="5 5"';
            html_lineas += '<path d="' + d + '" data-linea="' + lineas.length + '" data-a="' + escapar_html_dsft(par.A.CLAVE) + '" data-b="' + escapar_html_dsft(par.B.CLAVE) + '" ' + estilo + '></path>';
            lineas.push(par.FACTURAS);
            }
        }

    // Cabeceras y tarjetas.
    var html_nodos = "";
    for(var c=1; c<=columnas.length; c++)
        {
        var columna = columnas[c-1];
        html_nodos += '<div class="cabecera_columna_mapa" data-columna="' + columna.DEF.CLAVE + '" style="left: ' + columna.X + 'px; width: ' + columna.ANCHO + 'px;">' + columna.DEF.TITULO + ' · ' + columna.TARJETAS.length + '</div>';
        for(var i=1; i<=columna.TARJETAS.length; i++)
            {
            var tarjeta = columna.TARJETAS[i-1];
            var elemento = tarjeta.ELEMENTO;
            var es_factura = (columna.DEF.CLAVE == "FACTURAS");
            var con_mental = (elemento.TIPO != "" && datos.TIPOS[elemento.TIPO]) ? true : false;
            // La tarjeta de una factura no cambia de color por lo que le falta
            // (como en la maqueta): lleva un indicador con cuantas cosas son.
            var naranja = (parseInt(elemento.NARANJA) == 1 && !es_factura);
            var gris = (parseInt(elemento.GRIS) == 1);
            var indicador = "";
            var subtexto = "";
            var titulo = elemento.NOMBRE;
            if(es_factura)
                {
                var factura = tarjeta.FACTURAS[0];
                subtexto = (factura.MARCA != "" ? escapar_html_dsft(factura.MARCA) + ' · ' : '') + plural_mapa(parseInt(factura.CAJAS), "caja", "cajas") + ' · ' + monto_mapa(factura.VALOR);
                titulo = "Factura " + factura.NUMERO + " · " + factura.FINCA + (factura.FECHA != "" ? " · " + factura.FECHA : "");
                if(gris)
                    titulo += "\nNO VOLÓ: no suma en los totales";
                for(var k=1; k<=factura.FALTA.length; k++)
                    titulo += "\n" + (TEXTO_FALTA_MAPA[factura.FALTA[k-1]] || factura.FALTA[k-1]);
                if(factura.FALTA.length > 0)
                    indicador = '<span class="falta_factura_mapa">' + factura.FALTA.length + '</span>';
                }
            else
                {
                // #112: cuantas de sus facturas la tienen sin confirmar (solo
                // pasa en la tarjeta de una finca propuesta por el sistema).
                var sin_confirmar = [];
                for(var k=1; k<=tarjeta.FACTURAS.length; k++)
                    {
                    if(tarjeta.FACTURAS[k-1].SINCONFIRMAR && tarjeta.FACTURAS[k-1].SINCONFIRMAR[tarjeta.CLAVE])
                        sin_confirmar.push(tarjeta.FACTURAS[k-1].NUMERO);
                    }
                var tercero = (elemento.SUFIJO != "" ? escapar_html_dsft(elemento.SUFIJO) : monto_mapa(tarjeta.VALOR / 100));
                if(sin_confirmar.length > 0)
                    tercero = '<span class="sin_confirmar_mapa">' + sin_confirmar.length + ' sin confirmar</span>';
                subtexto = plural_mapa(tarjeta.NUMERO, "factura", "facturas") + ' · <span class="cajas_tarjeta_mapa">' + plural_mapa(tarjeta.CAJAS, "caja", "cajas") + ' · </span>' + tercero;
                titulo += (elemento.SUFIJO != "" ? " · " + elemento.SUFIJO : "") + "\n" + plural_mapa(tarjeta.NUMERO, "factura", "facturas") + " · " + plural_mapa(tarjeta.CAJAS, "caja", "cajas") + " · " + monto_mapa(tarjeta.VALOR / 100);
                if(sin_confirmar.length > 0)
                    titulo += "\nSin confirmar: " + (sin_confirmar.length == 1 ? "factura " : "facturas ") + sin_confirmar.join(", ");
                }
            if(con_mental)
                titulo += "\nClic: abre su mapa mental";
            var clases = "tarjeta_mapa familia_" + (columna.DEF.COLOR == "T" ? "t" : "r") + "_mapa columna_" + columna.DEF.CLAVE.toLowerCase() + "_mapa"
                + (gris ? " estado_gris_mapa" : (naranja ? " estado_naranja_mapa" : " estado_normal_mapa")) + (con_mental ? " con_mapa_mental" : "");
            var color_icono = gris ? "#8a8a8a" : (naranja ? "#d88a1f" : (columna.DEF.COLOR == "T" ? "#155a60" : (es_factura ? "#9a1616" : "#88010e")));
            html_nodos += '<div class="' + clases + '" data-clave="' + escapar_html_dsft(tarjeta.CLAVE) + '" title="' + escapar_html_dsft(titulo) + '"'
                + ' style="left: ' + columna.X + 'px; top: ' + tarjeta.Y + 'px; width: ' + columna.ANCHO + 'px;">'
                + icono_mapa(columna.DEF.CLAVE, color_icono, es_factura ? 15 : 16)
                + '<span class="texto_tarjeta_mapa"><b class="linea_texto_mapa">' + escapar_html_dsft(elemento.NOMBRE) + (gris && es_factura ? '<span class="etiqueta_mapa">NO VOLÓ</span>' : '') + '</b>'
                + '<span class="linea_texto_mapa subtexto_mapa">' + subtexto + '</span></span>' + indicador + '</div>';
            global_dibujo_mapa.facturas_de[tarjeta.CLAVE] = tarjeta.INDICES;
            }
        }
    // El lienzo se escribe de una vez, directo (sus tarjetas no guardan datos
    // ni eventos propios: los eventos son delegados).
    var nodo_lienzo = lienzo[0];
    nodo_lienzo.style.width = ancho + "px";
    nodo_lienzo.style.height = alto + "px";
    nodo_lienzo.innerHTML = '<svg aria-hidden="true" width="' + ancho + '" height="' + alto + '" viewBox="0 0 ' + ancho + ' ' + alto + '">' + html_lineas + '</svg>' + html_nodos;
    // #112: si el indicador "N sin confirmar" no entra entero en su renglon
    // (numeros largos), se le quitan las cajas, que siguen en el title. Solo
    // se mide cuando hay algun indicador.
    var indicadores = nodo_lienzo.getElementsByClassName("sin_confirmar_mapa");
    for(var i=1; i<=indicadores.length; i++)
        {
        var renglon = indicadores[i-1].parentNode;
        var cajas_renglon = renglon.getElementsByClassName("cajas_tarjeta_mapa");
        if(cajas_renglon.length == 1 && renglon.scrollWidth > renglon.clientWidth)
            cajas_renglon[0].style.display = "none";
        }
    // Indice de lo pintado, para el resalte.
    var nodos_tarjetas = nodo_lienzo.getElementsByClassName("tarjeta_mapa");
    for(var i=1; i<=nodos_tarjetas.length; i++)
        global_dibujo_mapa.tarjetas[nodos_tarjetas[i-1].getAttribute("data-clave")] = nodos_tarjetas[i-1];
    var nodos_lineas = nodo_lienzo.getElementsByClassName("linea_mapa");
    for(var i=1; i<=nodos_lineas.length; i++)
        global_dibujo_mapa.lineas.push({ELEMENTO: nodos_lineas[i-1], FACTURAS: lineas[parseInt(nodos_lineas[i-1].getAttribute("data-linea"))]});
    global_ultimo_dibujo_ms = (window.performance && performance.now) ? Math.round((performance.now() - inicio) * 10) / 10 : 0;
    }

// Mouse encima: la tarjeta, sus lineas y todo lo que conecta (en todas las
// columnas) a traves de sus facturas; el resto se atenua.
function resaltar_mapa(clave)
    {
    var dibujo = global_dibujo_mapa;
    if(!dibujo || !dibujo.facturas_de[clave])
        return;
    quitar_resalte_mapa();
    var facturas = dibujo.facturas_de[clave];
    var elementos = [];
    var claves = Object.keys(dibujo.tarjetas);
    for(var i=1; i<=claves.length; i++)
        {
        var suyas = dibujo.facturas_de[claves[i-1]];
        var codigos = Object.keys(suyas);
        for(var k=1; k<=codigos.length; k++)
            {
            if(facturas[codigos[k-1]])
                {
                elementos.push(dibujo.tarjetas[claves[i-1]]);
                break;
                }
            }
        }
    for(var i=1; i<=dibujo.lineas.length; i++)
        {
        var codigos = Object.keys(dibujo.lineas[i-1].FACTURAS);
        for(var k=1; k<=codigos.length; k++)
            {
            if(facturas[codigos[k-1]])
                {
                elementos.push(dibujo.lineas[i-1].ELEMENTO);
                break;
                }
            }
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
    $("#id_lienzo_columnas_mapa").addClass("mapa_resaltando");
    }

function quitar_resalte_mapa()
    {
    for(var i=1; i<=global_resaltados_mapa.length; i++)
        {
        global_resaltados_mapa[i-1].classList.remove("resaltado_mapa");
        }
    global_resaltados_mapa = [];
    $("#id_lienzo_columnas_mapa").removeClass("mapa_resaltando");
    }

// ===== Mapa mental =====
// Altura que ocupa una rama: sus puntas y, si hay mas, la pildora "+ N mas".
function alto_rama_mapa(rama)
    {
    var puntas = rama.PUNTAS.length;
    var alto = Math.max(1, puntas) * MENTAL_PASO_PUNTA - (MENTAL_PASO_PUNTA - MENTAL_ALTO_PUNTA);
    if(parseInt(rama.TOTAL) > puntas)
        alto += MENTAL_PASO_PUNTA - 5;
    return alto;
    }

function html_punta_mapa(punta, rama, x, y, lado)
    {
    var naranja = (parseInt(punta.NARANJA) == 1);
    var gris = (parseInt(punta.GRIS) == 1);
    var con_mental = (punta.TIPO != "");
    var clases = "punta_mapa familia_" + (rama.COLOR == "T" ? "t" : "r") + "_mapa" + (naranja ? " estado_naranja_mapa" : (gris ? " estado_gris_mapa" : ""));
    var titulo = punta.NOMBRE + (punta.DETALLE != "" ? "\n" + punta.DETALLE : "") + (punta.TITULO != "" ? "\n" + punta.TITULO : "")
        + (con_mental ? "\nClic en el nombre: pasa a ser el centro" : "");
    var nombre = '<b class="linea_texto_mapa nombre_punta_mapa' + (con_mental ? " con_mapa_mental" : "") + '"'
        + (con_mental ? ' data-tipo="' + escapar_html_dsft(punta.TIPO) + '" data-codigo="' + parseInt(punta.CODIGO) + '" data-linea="' + parseInt(punta.LINEA) + '"' : '') + '>' + escapar_html_dsft(punta.NOMBRE) + '</b>';
    var abrir = "";
    if(punta.URL != "")
        abrir = '<a class="abrir_punta_mapa" href="' + escapar_html_dsft(punta.URL) + '" target="_blank" title="Abrir su pantalla en otra pestaña">'
            + icono_mapa("ABRIR", naranja ? "#8a4b00" : (rama.COLOR == "T" ? "#155a60" : "#9a1616"), 14) + '</a>';
    return '<div class="' + clases + '" data-rama="' + escapar_html_dsft(rama.CLAVE) + '" title="' + escapar_html_dsft(titulo) + '" style="left: ' + x + 'px; top: ' + y + 'px;">'
        + '<span class="texto_tarjeta_mapa">' + nombre + '<span class="linea_texto_mapa subtexto_mapa">' + escapar_html_dsft(punta.DETALLE)
        + (punta.AVISO ? (punta.DETALLE != "" ? ' · ' : '') + '<span class="sin_confirmar_mapa">' + escapar_html_dsft(punta.AVISO) + '</span>' : '') + '</span></span>' + abrir + '</div>';
    }

function pintar_mental_mapa()
    {
    if(!global_mapa || global_mapa.VISTA != "MENTAL")
        return;
    var datos = global_mapa;
    var estado = estado_url_mapa();
    document.title = datos.TITULOTIPO + " " + datos.TITULO;
    $("#id_titulo_mental_mapa").html(escapar_html_dsft(datos.TITULOTIPO) + ' <span>' + escapar_html_dsft(datos.TITULO) + '</span>');
    // Volver al mapa en columnas del que se vino.
    if((estado.VT == "CONSOLIDADO" || estado.VT == "GUIA") && estado.VC > 0)
        $("#id_volver_mental_mapa").attr("href", url_mapa({TIPO: estado.VT, CODIGO: estado.VC})).html("&larr; Volver al mapa " + (estado.VT == "GUIA" ? "de la guía" : "del consolidado " + estado.VC)).css("display", "inline");
    else
        $("#id_volver_mental_mapa").css("display", "none");
    // El mapa en columnas de un consolidado o de una guia.
    if(parseInt(datos.COLUMNAS) == 1)
        $("#id_columnas_mental_mapa").attr("href", url_mapa({TIPO: datos.TIPO, CODIGO: datos.CODIGO})).css("display", "inline-block");
    else
        $("#id_columnas_mental_mapa").css("display", "none");
    if(parseInt(datos.HISTORIA) == 1)
        {
        $("#id_rango_mapa").val(String(parseInt(datos.DIAS)));
        $("#id_caja_rango_mapa").css("display", "inline-flex");
        }
    else
        $("#id_caja_rango_mapa").css("display", "none");
    var chip = "";
    if(parseInt(datos.AVISOS) > 0)
        chip = '<span class="chip_mapa chip_naranja" id="id_chip_avisos_mapa">' + plural_mapa(parseInt(datos.AVISOS), "cosa por resolver", "cosas por resolver") + '</span>';
    else if(parseInt(datos.HISTORIA) != 1)
        chip = '<span class="chip_mapa chip_verde" id="id_chip_avisos_mapa">Nada por resolver</span>';
    $("#id_avisos_mental_mapa").html(chip);
    if(datos.ABRIR && datos.ABRIR.URL != "")
        $("#id_abrir_mental_mapa").attr("href", datos.ABRIR.URL).text(datos.ABRIR.TEXTO).css("display", "inline-block");
    else
        $("#id_abrir_mental_mapa").css("display", "none");

    // Ramas de cada lado: se reparten a lo alto, con el centro a la mitad.
    var lados = {I: [], D: []};
    for(var r=1; r<=datos.RAMAS.length; r++)
        lados[datos.RAMAS[r-1].LADO == "I" ? "I" : "D"].push(datos.RAMAS[r-1]);
    var natural = {I: 0, D: 0};
    var nombres_lados = ["I", "D"];
    for(var l=1; l<=2; l++)
        {
        var ramas = lados[nombres_lados[l-1]];
        for(var r=1; r<=ramas.length; r++)
            natural[nombres_lados[l-1]] += alto_rama_mapa(ramas[r-1]) + (r > 1 ? MENTAL_SEPARACION_RAMA : 0);
        }
    var arriba = 24;
    var alto_ramas = Math.max(natural.I, natural.D, MENTAL_ALTO_CENTRO + 40, 420);
    var centro_y = arriba + Math.round(alto_ramas / 2);
    var alto = arriba + alto_ramas + 24;
    var html_lineas = "";
    var html_nodos = "";
    for(var l=1; l<=2; l++)
        {
        var lado = nombres_lados[l-1];
        var ramas = lados[lado];
        if(ramas.length == 0)
            continue;
        var izquierda = (lado == "I");
        var x_punta = izquierda ? 40 : MENTAL_ANCHO - 40 - MENTAL_ANCHO_PUNTA;
        var x_pildora = izquierda ? MENTAL_X_CENTRO - 30 - MENTAL_ANCHO_PILDORA : MENTAL_X_CENTRO + MENTAL_ANCHO_CENTRO + 30;
        var sobra = alto_ramas - natural[lado];
        var separacion = MENTAL_SEPARACION_RAMA + (ramas.length > 1 ? sobra / (ramas.length - 1) : 0);
        var y = arriba + (ramas.length > 1 ? 0 : sobra / 2);
        for(var r=1; r<=ramas.length; r++)
            {
            var rama = ramas[r-1];
            var alto_rama = alto_rama_mapa(rama);
            var y_rama = Math.round(y);
            var y_pildora = y_rama + Math.round(alto_rama / 2);
            var rama_naranja = (parseInt(rama.NARANJA) == 1);
            var color_rama = (rama.COLOR == "T") ? "#8ab4b7" : "#cf9a9a";
            // Del centro a la pildora de la rama.
            var d_centro = izquierda ? curva_mapa(MENTAL_X_CENTRO, centro_y, x_pildora + MENTAL_ANCHO_PILDORA, y_pildora) : curva_mapa(MENTAL_X_CENTRO + MENTAL_ANCHO_CENTRO, centro_y, x_pildora, y_pildora);
            html_lineas += '<path d="' + d_centro + '" stroke="' + (rama_naranja ? "#d88a1f" : "#9a1616") + '" stroke-width="1.8"' + (rama_naranja ? ' stroke-dasharray="4 4"' : '') + '></path>';
            html_nodos += '<div class="pildora_rama_mapa familia_' + (rama.COLOR == "T" ? "t" : "r") + '_mapa' + (rama_naranja ? " estado_naranja_mapa" : "") + '" data-rama="' + escapar_html_dsft(rama.CLAVE) + '"'
                + ' style="left: ' + x_pildora + 'px; top: ' + (y_pildora - 13) + 'px;">' + escapar_html_dsft(rama.TITULO) + '</div>';
            for(var p=1; p<=rama.PUNTAS.length; p++)
                {
                var punta = rama.PUNTAS[p-1];
                var y_punta = y_rama + (p - 1) * MENTAL_PASO_PUNTA;
                var d_punta = izquierda ? curva_mapa(x_pildora, y_pildora, x_punta + MENTAL_ANCHO_PUNTA, y_punta + MENTAL_ALTO_PUNTA / 2) : curva_mapa(x_pildora + MENTAL_ANCHO_PILDORA, y_pildora, x_punta, y_punta + MENTAL_ALTO_PUNTA / 2);
                var punta_naranja = (parseInt(punta.NARANJA) == 1);
                html_lineas += '<path d="' + d_punta + '" stroke="' + (punta_naranja ? "#d88a1f" : color_rama) + '" stroke-width="2"' + (punta_naranja ? ' stroke-dasharray="4 4"' : '') + '></path>';
                html_nodos += html_punta_mapa(punta, rama, x_punta, y_punta, lado);
                }
            if(parseInt(rama.TOTAL) > rama.PUNTAS.length)
                {
                var y_mas = y_rama + rama.PUNTAS.length * MENTAL_PASO_PUNTA + 3;
                var d_mas = izquierda ? curva_mapa(x_pildora, y_pildora, x_punta + MENTAL_ANCHO_PUNTA, y_mas + 15) : curva_mapa(x_pildora + MENTAL_ANCHO_PILDORA, y_pildora, x_punta, y_mas + 15);
                html_lineas += '<path d="' + d_mas + '" stroke="' + color_rama + '" stroke-width="2" stroke-dasharray="4 4"></path>';
                html_nodos += '<div class="mas_rama_mapa" data-rama="' + escapar_html_dsft(rama.CLAVE) + '" title="Clic: muestra 20 más" style="left: ' + x_punta + 'px; top: ' + y_mas + 'px;">+ '
                    + (parseInt(rama.TOPE) == 1 ? "más de " : "") + (parseInt(rama.TOTAL) - rama.PUNTAS.length) + ' más</div>';
                }
            y += alto_rama + separacion;
            }
        }
    // El centro.
    var centro = datos.CENTRO;
    html_nodos += '<div class="centro_mapa" id="id_centro_mapa" title="' + escapar_html_dsft(centro.NOMBRE + "\n" + centro.LINEA1 + "\n" + centro.LINEA2) + '" style="left: ' + MENTAL_X_CENTRO + 'px; top: ' + (centro_y - MENTAL_ALTO_CENTRO / 2) + 'px;">'
        + '<div class="linea_texto_mapa nombre_centro_mapa">' + escapar_html_dsft(centro.NOMBRE) + (centro.ETIQUETA != "" ? '<span class="etiqueta_mapa">' + escapar_html_dsft(centro.ETIQUETA) + '</span>' : '') + '</div>'
        + '<div class="linea_texto_mapa linea1_centro_mapa">' + escapar_html_dsft(centro.LINEA1) + '</div>'
        + '<div class="linea_texto_mapa linea2_centro_mapa">' + escapar_html_dsft(centro.LINEA2) + '</div></div>';
    if(datos.RAMAS.length == 0)
        html_nodos += '<div class="vacio_mapa" style="position: absolute; left: 0; width: ' + MENTAL_ANCHO + 'px; top: ' + (centro_y + 60) + 'px;">No tiene nada relacionado en este rango.</div>';
    $("#id_lienzo_mental_mapa").css({width: MENTAL_ANCHO + "px", height: alto + "px"})
        .html('<svg aria-hidden="true" width="' + MENTAL_ANCHO + '" height="' + alto + '" viewBox="0 0 ' + MENTAL_ANCHO + ' ' + alto + '">' + html_lineas + '</svg>' + html_nodos);
    }

// "+ N mas": trae las 20 siguientes de esa rama y las despliega en ella.
function mas_rama_mapa(clave)
    {
    if(!global_mapa || global_mapa.VISTA != "MENTAL")
        return;
    var rama = null;
    for(var r=1; r<=global_mapa.RAMAS.length; r++)
        {
        if(global_mapa.RAMAS[r-1].CLAVE == clave)
            rama = global_mapa.RAMAS[r-1];
        }
    if(!rama)
        return;
    var pedido = global_pedido_mapa;
    $("#id_espera").show();
    var url = "funciones_ajax.php?funcion=rama_mapa_dsft&parametro1=" + encodeURIComponent(global_mapa.TIPO) + "&parametro2=" + parseInt(global_mapa.CODIGO)
        + "&parametro3=" + encodeURIComponent(clave) + "&parametro4=" + rama.PUNTAS.length + "&parametro5=" + (parseInt(global_mapa.HISTORIA) == 1 ? parseInt(global_mapa.DIAS) : 90)
        + "&parametro6=" + (parseInt(global_mapa.LINEA) || 0);
    var obj_ajax = $.get(url, function(data, status){;});
    obj_ajax.success(function(data, status)
        {
        $("#id_espera").hide();
        if(pedido != global_pedido_mapa)
            return;
        var datos = null;
        try
            {
            datos = JSON.parse(data);
            }
        catch(e)
            {
            datos = {ERROR: "No se pudo cargar el resto de la rama"};
            }
        if(datos.ERROR)
            {
            messageBox(escapar_html_dsft(datos.ERROR));
            return;
            }
        for(var p=1; p<=datos.PUNTAS.length; p++)
            rama.PUNTAS.push(datos.PUNTAS[p-1]);
        rama.TOTAL = Math.max(parseInt(datos.TOTAL), rama.PUNTAS.length);
        if(datos.PUNTAS.length == 0)
            rama.TOTAL = rama.PUNTAS.length;
        var scroll = window.scrollY;
        pintar_mental_mapa();
        window.scrollTo(0, scroll);
        });
    obj_ajax.error(function(xhr)
        {
        $("#id_espera").hide();
        if(xhr && (xhr.status == 401 || xhr.status == 403))
            return;
        messageBox("No se pudo cargar el resto de la rama");
        });
    }

// El cuadro grande de la pantalla sin parametros usa el buscador de la barra
// (crea_buscador_mapa llega con ella): se espera a que este cargada.
function iniciar_buscador_inicio_mapa(intento)
    {
    if(typeof window.crea_buscador_mapa == "function")
        {
        crea_buscador_mapa(document.getElementById("id_texto_inicio_mapa"), document.getElementById("id_caja_inicio_mapa"));
        if(!estado_url_mapa().HAYTIPO)
            $("#id_texto_inicio_mapa").focus();
        return;
        }
    if(intento < 100)
        setTimeout(function() { iniciar_buscador_inicio_mapa(intento + 1); }, 150);
    }

$(document).ready(function()
    {
    $("#id_espera").hide();
    $("#dialog").dialog(
        {
        modal: true,
        width: 460,
        buttons: [{text: "Aceptar", class: 'cancelButton', click: function() {$(this).dialog("close");}}],
        autoOpen: false,
        dialogClass: 'myTitleClass'
        });
    if("scrollRestoration" in history)
        history.scrollRestoration = "manual";
    leer_columnas_mapa();

    $("#id_detalle_mapa").select2(
        {
        width: '240px',
        minimumResultsForSearch: 3,
        placeholder: "Factura, finca, guía, cliente…"
        });
    lista_ancha_dsft("#id_detalle_mapa");

    // Mapa en columnas: filtros.
    $("#id_buscar_mapa").on("input", function()
        {
        clearTimeout(global_espera_buscar_mapa);
        global_espera_buscar_mapa = setTimeout(function() { pintar_columnas_mapa(); }, 120);
        });
    $("#id_detalle_mapa").on("change", function()
        {
        var clave = String($(this).val() || "");
        if(clave == "" || !global_mapa || !global_mapa.ELEMENTOS || !global_mapa.ELEMENTOS[clave])
            return;
        var elemento = global_mapa.ELEMENTOS[clave];
        ir_a_mental_mapa(elemento.TIPO, parseInt(elemento.CODIGO), parseInt(elemento.LINEA) || 0);
        });
    $("#id_columnas_mapa").on("change", "input[type=checkbox]", function()
        {
        global_columnas_mapa[$(this).attr("data-columna")] = this.checked ? 1 : 0;
        guardar_columnas_mapa();
        pintar_columnas_mapa();
        });
    $("#id_franja_mapa").on("click", ".chip_aviso_mapa", function()
        {
        var clave = $(this).attr("data-aviso");
        global_aviso_mapa = (global_aviso_mapa == clave) ? "" : clave;
        pintar_columnas_mapa();
        });

    // Mapa en columnas: mouse encima y clic (eventos delegados, con data-).
    $("#id_lienzo_columnas_mapa").on("mouseenter", ".tarjeta_mapa", function()
        {
        resaltar_mapa($(this).attr("data-clave"));
        });
    $("#id_lienzo_columnas_mapa").on("mouseleave", ".tarjeta_mapa", function()
        {
        quitar_resalte_mapa();
        });
    $("#id_lienzo_columnas_mapa").on("click", ".tarjeta_mapa.con_mapa_mental", function()
        {
        var elemento = global_mapa.ELEMENTOS[$(this).attr("data-clave")];
        if(elemento)
            ir_a_mental_mapa(elemento.TIPO, parseInt(elemento.CODIGO), parseInt(elemento.LINEA) || 0);
        });

    // Mapa mental.
    $("#id_lienzo_mental_mapa").on("click", ".nombre_punta_mapa.con_mapa_mental", function()
        {
        ir_a_mental_mapa($(this).attr("data-tipo"), parseInt($(this).attr("data-codigo")), parseInt($(this).attr("data-linea")) || 0);
        });
    $("#id_lienzo_mental_mapa").on("click", ".mas_rama_mapa", function()
        {
        mas_rama_mapa($(this).attr("data-rama"));
        });
    $("#id_rango_mapa").on("change", function()
        {
        var estado = estado_url_mapa();
        estado.DIAS = parseInt($(this).val());
        ir_a_url_mapa_dsft(url_mapa(estado));
        });
    // Enlaces que cambian de mapa sin recargar la pagina.
    $("#id_volver_mental_mapa, #id_columnas_mental_mapa").on("click", function(evento)
        {
        evento.preventDefault();
        ir_a_url_mapa_dsft($(this).attr("href"));
        });
    $("#id_mental_columnas_mapa").on("click", function(evento)
        {
        evento.preventDefault();
        if(global_mapa)
            ir_a_mental_mapa(global_mapa.TIPO, parseInt(global_mapa.CODIGO), 0);
        });
    $(window).on("resize", function()
        {
        if(global_mapa && global_mapa.VISTA == "COLUMNAS")
            pintar_columnas_mapa();
        });

    // Atras y adelante.
    window.addEventListener("popstate", function()
        {
        cargar_segun_url_mapa();
        });

    iniciar_buscador_inicio_mapa(1);
    cargar_segun_url_mapa();
    });
</script>
</head>
<body class="metro">
    <header class="bg-dark" data-load="barra_navegacion.php"></header>

    <div class="contenedor_relaciones" id="id_contenedor_mapa">

        <!-- ===== SIN PARAMETROS: el cuadro de busqueda grande ===== -->
        <div id="id_vista_inicio_mapa" style="display: none;">
            <div class="inicio_mapa">
                <div class="texto_inicio_mapa">
                    <h1>Un solo buscador, en la barra de todas las pantallas</h1>
                    <div>Se escribe cualquier cosa: un número de factura, una guía, una finca, un cliente, una marcación, un truck, un DAE, un destino o una variedad.</div>
                    <div>Los resultados salen agrupados por tipo. Lo que coincide va en negrita.</div>
                    <div><strong>Enter</strong> o clic abre el <strong>mapa</strong> de ese elemento, con todo lo que tiene conectado.</div>
                </div>
                <div class="centro_inicio_mapa">
                    <div class="caja_buscador_inicio_mapa" id="id_caja_inicio_mapa">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#88010e" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-4-4"></path></svg>
                        <input type="text" id="id_texto_inicio_mapa" maxlength="60" autocomplete="off" spellcheck="false" aria-label="Buscar" placeholder="Buscar factura, guía, finca, cliente, marcación…" />
                    </div>
                    <div class="nota_inicio_mapa">Desde 2 letras · &uarr; &darr; para moverse · Enter para abrir · Esc para cerrar</div>
                </div>
                <div class="texto_inicio_mapa" style="gap: 10px;">
                    <div class="rotulo_donde_mapa">DÓNDE BUSCA</div>
                    <div class="donde_mapa">Facturas de finca<br>Consolidados<br>Guías (AWB) y DAE<br>Invoices del cliente<br>Fincas<br>Clientes y marcaciones<br>Trucks<br>Destinos<br>Productos y variedades</div>
                    <div style="font-size: 11px; color: #5f5f5f; line-height: 1.5;">Cada persona ve solo los tipos de las pantallas para las que tiene permiso.</div>
                </div>
            </div>
        </div>

        <!-- ===== MAPA EN COLUMNAS (un consolidado o una guia) ===== -->
        <div id="id_vista_columnas_mapa" style="display: none;">
            <div class="fila_mapa">
                <h1 class="titulo_mapa" id="id_titulo_columnas_mapa"></h1>
                <div class="separador_mapa"></div>
                <a class="boton_mapa" id="id_mental_columnas_mapa" href="#">VER EL MAPA MENTAL DEL CONSOLIDADO</a>
                <a class="boton_mapa" id="id_abrir_columnas_mapa" href="#" target="_blank" style="display: none;">ABRIR EL CONSOLIDADO</a>
            </div>
            <div class="fila_mapa fila_filtros_mapa">
                <strong>BUSCAR:</strong><input type="text" id="id_buscar_mapa" placeholder="Factura, finca, guía, marca…" autocomplete="off" />
                <!-- Rotulo en un strong suelto, no en un label: dentro de un label el clic
                     sobre el Select2 volvia como clic al <select> nativo oculto (#104, A10). -->
                <strong style="margin-left: 8px;">VER DETALLE DE:</strong><select id="id_detalle_mapa" class="select_oculto_mapa" aria-label="Ver detalle de"></select>
            </div>
            <div class="fila_mapa fila_columnas_mapa" id="id_columnas_mapa"></div>
            <div class="franja_totales_mapa" id="id_franja_mapa"></div>
            <div class="marco_lienzo_mapa" id="id_marco_columnas_mapa">
                <div id="id_lienzo_columnas_mapa" class="lienzo_mapa"><div class="vacio_mapa">Cargando...</div></div>
            </div>
            <p class="leyenda_mapa">
                <span><b>Mouse encima</b>: resalta sus conexiones</span>
                <span><b>Clic</b>: abre su mapa mental</span>
                <span><b>Columnas</b>: se marcan las que se quieren ver, en cualquier combinación</span>
                <span><b class="naranja_leyenda_mapa">Naranja punteado</b>: falta ese paso</span>
                <span><b>Gris punteado</b>: NO VOLÓ (no suma)</span>
            </p>
        </div>

        <!-- ===== MAPA MENTAL (cualquier tipo) ===== -->
        <div id="id_vista_mental_mapa" style="display: none;">
            <div class="fila_mapa">
                <a class="volver_mapa" id="id_volver_mental_mapa" href="#" style="display: none;"></a>
                <h1 class="titulo_mapa" id="id_titulo_mental_mapa"></h1>
                <span id="id_caja_rango_mapa" style="display: none; align-items: center; gap: 6px; font-size: 11px;"><strong>RANGO:</strong>
                    <select id="id_rango_mapa" class="rango_mapa" aria-label="Rango">
                        <option value="30">Últimos 30 días</option>
                        <option value="90">Últimos 90 días</option>
                        <option value="180">Últimos 180 días</option>
                        <option value="365">Último año</option>
                        <option value="0">Todo</option>
                    </select>
                </span>
                <div class="separador_mapa"></div>
                <span id="id_avisos_mental_mapa"></span>
                <a class="boton_mapa" id="id_columnas_mental_mapa" href="#" style="display: none;">VER EN COLUMNAS</a>
                <a class="boton_mapa" id="id_abrir_mental_mapa" href="#" target="_blank" style="display: none;"></a>
            </div>
            <div class="marco_lienzo_mapa">
                <div id="id_lienzo_mental_mapa" class="lienzo_mapa"></div>
            </div>
            <p class="leyenda_mapa">
                <span><b>Clic en el nombre de una punta</b>: pasa a ser el centro · <b>clic en su icono</b>: abre su pantalla en otra pestaña</span>
                <span><b class="naranja_leyenda_mapa">Naranja punteado</b>: falta ese paso</span>
                <span>Sirve igual para una finca, una guía, un cliente, una marcación, un truck o un DAE.</span>
            </p>
        </div>

        <!-- ===== MENSAJE (no existe, tipo invalido, error) ===== -->
        <div id="id_vista_mensaje_mapa" style="display: none;">
            <div class="mensaje_mapa">
                <div id="id_texto_mensaje_mapa" style="margin-bottom: 12px;"></div>
                <a class="boton_mapa" href="consola_mapa_dsft.php">IR AL BUSCADOR</a>
            </div>
        </div>
    </div>

    <div id="dialog" title="Alerta"></div>
    <div id="id_espera"><strong><i class="icon-clock fg-white"></i></strong></div>
</body>
</html>
