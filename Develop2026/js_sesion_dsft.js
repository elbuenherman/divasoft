// ============================================================================
//  js_sesion_dsft.js
//  Aviso unico de "Sesion expirada" para todas las consolas. Lo cargan
//  css_v4.php y css.php, despues de jQuery (y de jQuery UI en css_v4.php).
//
//  Desde el #063, funciones_ajax.php responde 401 cuando la sesion vencio.
//  Sin este aviso la consola no mostraba nada y, si estaba el "cargando"
//  (#id_espera, que tapa toda la pantalla), quedaba tapada y parecia colgada.
//  - Solo actua ante 401: los demas errores (500, tiempo agotado) siguen
//    como siempre.
//  - Muestra el aviso UNA sola vez: el sondeo de progreso de EXTRAER y de
//    procesar (cada 2 s) no lo abre en bucle.
//  - Al aceptar o cerrar el aviso, va a login.php.
//  - Con jQuery UI (css_v4.php): dialogo del sistema (myTitleClass, boton
//    ACEPTAR con cancelButton). Sin jQuery UI (css.php): un aviso equivalente
//    armado a mano. Nunca alert().
//  - No depende de messageBox() (cada consola tiene la suya).
//  - Sintaxis ES5 y $(document).on: funciona con jQuery 2 (css.php) y
//    jQuery 4 (css_v4.php).
//  - ajax/ajax.js (loadXMLDoc, pedidos sincronicos sin jQuery) llama a
//    sesion_expirada_dsft() cuando recibe 401.
// ============================================================================
var global_sesion_expirada_dsft = false;

function ir_al_login_dsft()
    {
    window.location.href = "login.php";
    }

function sesion_expirada_dsft()
    {
    if(global_sesion_expirada_dsft)
        return;
    global_sesion_expirada_dsft = true;

    var texto  = "Sesión expirada. Vuelva a ingresar.";
    var titulo = "Sesión expirada";

    // El "cargando" tapa toda la pantalla: ocultarlo si esta.
    var espera = document.getElementById("id_espera");
    if(espera)
        espera.style.display = "none";

    // Colores del sistema aunque la consola no tenga el CSS de myTitleClass.
    var estilo = document.createElement("style");
    estilo.appendChild(document.createTextNode(
        ".dialogo_sesion_dsft .ui-dialog-titlebar { background: #88010e; color: #ffffff; }"
        + " .dialogo_sesion_dsft .ui-button.cancelButton { background: #88010e; color: #ffffff; }"));
    document.getElementsByTagName("head")[0].appendChild(estilo);

    if(window.jQuery && jQuery.fn && typeof jQuery.fn.dialog == "function")
        {
        var dialogo = jQuery('<div id="id_dialogo_sesion_dsft"></div>').attr("title", titulo).text(texto).appendTo("body");
        dialogo.dialog(
            {
            modal: true,
            width: 380,
            dialogClass: "myTitleClass dialogo_sesion_dsft",
            buttons: [ { text: "ACEPTAR", "class": "cancelButton", click: function() { ir_al_login_dsft(); } } ],
            close: function() { ir_al_login_dsft(); }
            });
        // Por encima de todo: "cargando" (1000) y cuadros de progreso (1001).
        // dienersoft_comun.css fija .ui-dialog con z-index 1000 !important:
        // solo un !important en el propio elemento le gana.
        dialogo.dialog("widget")[0].style.setProperty("z-index", "20001", "important");
        var capa = jQuery(".ui-widget-overlay").last()[0];
        if(capa)
            capa.style.setProperty("z-index", "20000", "important");
        return;
        }

    // Sin jQuery UI: aviso equivalente, con el mismo aspecto.
    var fondo = document.createElement("div");
    fondo.id = "id_aviso_sesion_dsft";
    fondo.style.cssText = "position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.45); z-index:20000;";

    var caja = document.createElement("div");
    caja.style.cssText = "position:absolute; top:35%; left:50%; width:360px; margin-left:-180px; background:#ffffff; border:1px solid #88010e; box-shadow:0 4px 16px rgba(0,0,0,0.3); font-size:14px;";

    var barra = document.createElement("div");
    barra.style.cssText = "background:#88010e; color:#ffffff; padding:8px 12px; font-weight:bold;";
    barra.appendChild(document.createTextNode(titulo));

    var cuerpo = document.createElement("div");
    cuerpo.style.cssText = "padding:16px 12px; color:#000000;";
    cuerpo.appendChild(document.createTextNode(texto));

    var pie = document.createElement("div");
    pie.style.cssText = "padding:0 12px 12px 12px; text-align:right;";

    var boton = document.createElement("button");
    boton.type      = "button";
    boton.className = "cancelButton";
    boton.style.cssText = "background:#88010e; color:#ffffff; border:none; padding:6px 18px; cursor:pointer; font-weight:bold;";
    boton.appendChild(document.createTextNode("ACEPTAR"));
    boton.onclick = ir_al_login_dsft;

    pie.appendChild(boton);
    caja.appendChild(barra);
    caja.appendChild(cuerpo);
    caja.appendChild(pie);
    fondo.appendChild(caja);
    document.body.appendChild(fondo);
    boton.focus();
    }

// Manejador global: toda llamada AJAX de jQuery que reciba 401.
if(window.jQuery)
    {
    jQuery(document).on("ajaxError", function(evento, jqxhr)
        {
        if(jqxhr && jqxhr.status == 401)
            sesion_expirada_dsft();
        });
    }
