// ============================================================================
//  js_comun_dsft.js  -  JS compartido por las consolas (estilo v3).
//        
//  Vive aca lo que usan VARIAS pantallas: el aviso breve, el selector de guias
//  (asignar y transferir) y la ayuda del boton "?", para no duplicarlo en cada
//  consola.
//     
//  Lo que depende de cada pantalla NO se asume: despues de asignar o transferir
//  se llama a sel_guia_refrescar(), que delega en sel_guia_refrescar_consola()
//  si la consola la definio. Cada consola decide que redibujar.
// 
//  Requiere, ya cargados por la consola: jQuery, jQuery UI, Flatpickr, Select2,
//  messageBox() y la variable global_codigo_usuario.
// ============================================================================

// Enganche de refresco. El archivo comun no sabe que hay en pantalla; cada
// consola define sel_guia_refrescar_consola(info) con lo suyo.
//   info: { accion, nivel, codigo_ff, consolidado, destino }
function sel_guia_refrescar(info) {
    if (typeof sel_guia_refrescar_consola === "function")
        sel_guia_refrescar_consola(info);
}

// ===== TEXTOS DE DATOS EN HTML (#073) =====
// Escapa un texto de datos (nombre de un adjunto, finca, guia, variedad...) para
// insertarlo como HTML con .html(), messageBox o aviso_breve: se ve tal cual y
// no se interpreta. Un adjunto llamado "<img src=x onerror=...>.pdf" ejecutaba
// su codigo al armarse el dialogo.
function escapar_html_dsft(texto) {
    return String((texto === null || texto === undefined) ? "" : texto)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}

// ===== DIALOGO ENCIMA DE OTRO (#073) =====
// css/dienersoft_comun.css fija ".ui-dialog { z-index: 1000 !important; }" para
// todas las consolas: con todos en 1000 manda el orden en la pagina, y un
// dialogo creado antes (por ejemplo el de editar una guia) quedaba detras del
// de GUIAS aunque se abriera despues. jQuery UI no lo puede subir (pone el
// z-index sin !important). Aca se le pone con !important al propio dialogo,
// por encima del mas alto que este a la vista, y su capa modal justo debajo.
// La regla global no se toca. Se llama en el "open" del dialogo.
//   contenido: el div del dialogo (selector o elemento).
function poner_dialogo_encima_dsft(contenido) {
    var dialogo = $(contenido).dialog("widget");
    if (dialogo.length == 0)
        return;
    var maximo = 1000;
    $(".ui-dialog:visible").not(dialogo).each(function() {
        var z = parseInt($(this).css("z-index"), 10);
        if (!isNaN(z) && z > maximo)
            maximo = z;
    });
    dialogo[0].style.setProperty("z-index", String(maximo + 2), "important");
    if ($(contenido).dialog("option", "modal")) {
        var capa = $(".ui-widget-overlay").last()[0];
        if (capa)
            capa.style.setProperty("z-index", String(maximo + 1), "important");
    }
}

// ===== AVISO BREVE =====
// Cartel chico arriba al centro, justo debajo de la barra fija (45px de alto,
// z-index 90 en css_v4.php), que aparece y se disuelve solo. No hay que
// cerrarlo, no bloquea nada (pointer-events:none) y no es modal. Si llegan
// varios clics seguidos, el nuevo reemplaza al anterior en vez de apilarse.
// tipo: "verde" para confirmaciones; cualquier otro valor = gris oscuro.
// Aviso chico que sale JUNTO al elemento clicado y se disuelve solo. Imita el
// aspecto del messageBox del sistema (barra crimson + cuerpo blanco) pero NO es
// un dialog jQuery UI: uno real seria modal y robaria el foco. Las medidas
// salen de .ui-dialog / .myTitleClass en css/dienersoft_comun.css.
// No hay que cerrarlo, no bloquea (pointer-events:none) y no es modal. Si
// llegan varios clics seguidos, el nuevo reemplaza al anterior.
//   elemento: el <a> donde se hizo clic. Sin el, cae al respaldo arriba al centro.
function aviso_breve(texto, elemento) {
    // Nunca dos a la vez, ni dos elementos con el mismo id.
    $("#id_aviso_breve").stop(true, true).remove();

    // Nace transparente y fuera de pantalla: asi se puede medir (un display:none
    // no se deja medir) sin que llegue a verse en la esquina.
    // El padding derecho de la barra es 12px y no 36px como en el dialog real,
    // porque aca no hay boton X que dejar libre.
    var caja = '<div id="id_aviso_breve" style="' +
        'position:absolute; top:0; left:-9999px; opacity:0;' +
        ' z-index:95; pointer-events:none;' +
        ' background:#fff; border:1px solid #aaa; border-radius:4px;' +
        ' box-shadow:0 4px 12px rgba(0,0,0,0.3); overflow:hidden;' +
        ' min-width:220px; font-family:inherit;">' +
        '<div style="background:#88010e; color:#fff; font-weight:bold;' +
        ' font-size:13px; padding:8px 12px; box-sizing:border-box;">Alerta</div>' +
        '<div style="background:#fff; color:#000; font-size:14px;' +
        ' padding:16px 12px; text-align:left; white-space:nowrap;' +
        ' box-sizing:border-box;">' + texto + '</div>' +
        '</div>';

    $("body").append(caja);
    var aviso = $("#id_aviso_breve");

    // Respaldo: sin elemento de referencia, arriba al centro y fijo a la ventana.
    if (!elemento || $(elemento).length == 0) {
        aviso.css({ "position": "fixed", "top": "53px", "left": "50%", "margin-left": -(aviso.outerWidth() / 2) + "px" });
        aviso.animate({ "opacity": 1 }, 150, function() {
            $(this).delay(800).fadeOut(1000, function() { $(this).remove(); });
        });
        return;
    }

    var posicion = $(elemento).offset();
    var ancho_el = $(elemento).outerWidth();
    var alto_el = $(elemento).outerHeight();
    var ancho_av = aviso.outerWidth();
    var alto_av = aviso.outerHeight();
    var centro_x = posicion.left + (ancho_el / 2);

    // Por defecto encima del icono. Si ahi lo taparia la barra fija (45px de
    // alto, anclada a la ventana), se pasa abajo.
    var piso = $(window).scrollTop() + 45 + 4;
    var pos_y = posicion.top - alto_av - 8;
    if (pos_y < piso)
        pos_y = posicion.top + alto_el + 8;
    // Ni arriba ni abajo alcanza: pasa si el icono quedo bajo la barra por un
    // scroll con el dialogo abierto. Se deja apenas debajo de la barra.
    if (pos_y < piso)
        pos_y = piso;

    // Centrado sobre el icono, pero sin salirse por los costados de la ventana.
    var pos_x = centro_x - (ancho_av / 2);
    var minimo = $(window).scrollLeft() + 8;
    var maximo = $(window).scrollLeft() + $(window).width() - ancho_av - 8;
    if (pos_x > maximo)
        pos_x = maximo;
    if (pos_x < minimo)
        pos_x = minimo;

    // Entra con un leve empujon hacia arriba (5px), se deja leer 0,8 s y se
    // disuelve en 1 s antes de salir del DOM.
    aviso.css({ "left": pos_x + "px", "top": (pos_y + 5) + "px" });
    aviso.animate({ "top": pos_y + "px", "opacity": 1 }, 150, function() {
        $(this).delay(800).fadeOut(1000, function() { $(this).remove(); });
    });
}

// ===== SELECTOR DE GUIAS (iconos #): asignar y transferir =====
// Un solo dialogo para los tres niveles. El destino se guarda en estas globales
// ANTES de abrirlo, porque las filas las dibuja el servidor y no lo conocen.
// Nombres con prefijo sel_ para que no choquen con los del dialogo GUIAS
// (dialog_gestion_guias) ni con nada previo.
var sel_nivel = "caja"; // "caja" | "factura" | "consolidado"
var sel_codigo_ff = 0;
var sel_numero_caja = 0;
var sel_consolidado = 0;
var sel_origen = null; // elemento clicado, para el aviso_breve
var sel_flat_rango = null;

function sel_guia_abrir_caja(codigo_ff, numero_caja, codigo_consolidado, codigo_guia_actual, elemento) {
    sel_nivel = "caja";
    sel_codigo_ff = codigo_ff;
    sel_numero_caja = numero_caja;
    sel_consolidado = codigo_consolidado;
    sel_origen = elemento;
    // #089: una caja con rango se nombra completa ("Guia de las cajas 6 a 9").
    var caja = etiqueta_caja_dsft(codigo_ff, numero_caja);
    sel_guia_cargar(codigo_guia_actual, caja.VARIAS ? "Guía de las " + caja.TEXTO.toLowerCase() : "Guía de la caja " + numero_caja);
}

function sel_guia_abrir_factura(codigo_ff, codigo_consolidado, elemento) {
    sel_nivel = "factura";
    sel_codigo_ff = codigo_ff;
    sel_numero_caja = 0;
    sel_consolidado = codigo_consolidado;
    sel_origen = elemento;
    sel_guia_cargar(0, "Guía de la factura " + codigo_ff);
}

function sel_guia_abrir_consolidado(codigo_consolidado, elemento) {
    sel_nivel = "consolidado";
    sel_codigo_ff = 0;
    sel_numero_caja = 0;
    sel_consolidado = codigo_consolidado;
    sel_origen = elemento;
    sel_guia_cargar(0, "Guía del consolidado " + codigo_consolidado);
}

function sel_guia_cargar(codigo_guia_actual, titulo) {
    var url = "funciones_ajax.php?funcion=render_selector_guias_dsft" +
        "&parametro1=" + sel_nivel +
        "&parametro2=" + sel_codigo_ff +
        "&parametro3=" + sel_numero_caja +
        "&parametro4=" + sel_consolidado +
        "&parametro5=" + codigo_guia_actual;
    $.get(url, function(data) {
        $("#id_dialog_selector_guias").html(data);
        $("#id_dialog_selector_guias").dialog({
            modal: true,
            width: 560,
            title: titulo,
            dialogClass: 'myTitleClass',
            buttons: [{
                text: "CERRAR",
                class: 'cancelButton',
                click: function() { $(this).dialog("close"); }
            }]
        });
        sel_guia_armar_filtros();
    });
}

// Flatpickr y Select2 de la seccion de transferir. dropdownParent apunta al
// dialogo: si no, el desplegable del Select2 queda detras del modal.
function sel_guia_armar_filtros() {
    if ($("#id_sel_rango_transferir").length == 0)
        return;
    sel_flat_rango = flatpickr("#id_sel_rango_transferir", {
        mode: "range",
        dateFormat: "Y-m-d",
        locale: "es",
        allowInput: false,
        onClose: function() { sel_guia_recargar_transferir(); }
    });
    $("#id_sel_marcacion_transferir").select2({
        width: '170px',
        dropdownParent: $("#id_dialog_selector_guias").closest(".ui-dialog"),
        minimumResultsForSearch: 3
    });
    // #097: lista ancha y sin recortar por el borde del dialogo.
    lista_ancha_dsft("#id_sel_marcacion_transferir");
    $("#id_sel_marcacion_transferir").on('change', function() {
        sel_guia_recargar_transferir();
    });
}

// Recarga SOLO la lista de consolidados de la seccion de transferir.
function sel_guia_recargar_transferir() {
    var texto = $("#id_sel_rango_transferir").val();
    var fechas = (texto || "").match(/\d{4}-\d{2}-\d{2}/g);
    var desde = (fechas && fechas.length >= 1) ? fechas[0] : "";
    var hasta = (fechas && fechas.length >= 2) ? fechas[1] : desde;
    var marcacion = $("#id_sel_marcacion_transferir").val();
    if (!marcacion)
        marcacion = 0;

    var url = "funciones_ajax.php?funcion=render_transferir_consolidados_dsft" +
        "&parametro1=" + sel_nivel +
        "&parametro2=" + sel_codigo_ff +
        "&parametro3=" + sel_consolidado +
        "&parametro4=" + desde +
        "&parametro5=" + hasta +
        "&parametro6=" + marcacion;
    $.get(url, function(data) {
        $("#id_sel_lista_transferir").html(data);
    });
}

// ----- A) ASIGNAR una guia de ESTE consolidado. codigo_guia 0 = quitar. -----
function sel_guia_asignar(codigo_guia, numero_guia, texto_fecha) {
    $("#id_dialog_selector_guias").dialog("close");

    // El destino se congela aca: si se leyeran las globales al confirmar, un
    // clic en otro icono mientras viaja el AJAX las cambiaria.
    var d = {
        nivel: sel_nivel,
        codigo_ff: sel_codigo_ff,
        numero_caja: sel_numero_caja,
        consolidado: sel_consolidado,
        origen: sel_origen
    };

    if (d.nivel == "caja") {
        sel_guia_guardar_caja(d, codigo_guia, numero_guia);
        return;
    }

    var codigo = (d.nivel == "factura") ? d.codigo_ff : d.consolidado;
    var url = "funciones_ajax.php?funcion=render_confirma_guia_dsft" +
        "&parametro1=" + d.nivel +
        "&parametro2=" + codigo +
        "&parametro3=" + codigo_guia;
    $.get(url, function(texto) {
        $("#id_dialog_confirma_factura").html(texto);
        $("#id_dialog_confirma_factura").dialog({
            modal: true,
            width: 430,
            dialogClass: 'myTitleClass',
            buttons: [{
                    text: "SI",
                    class: 'cancelButton',
                    click: function() {
                        $(this).dialog("close");
                        sel_guia_guardar_masivo(d, codigo_guia, numero_guia);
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

// Como nombrar una caja en un aviso: "Caja 6" o, si vale por un rango (#089),
// "Cajas 6 a 9". Lo dice el icono de entrega de esa caja en la grilla del
// consolidado (data-etiqueta y data-cajas); si no esta, "Caja N".
function etiqueta_caja_dsft(codigo_ff, numero_caja) {
    var icono = $("#id_ship_" + codigo_ff + "_" + numero_caja);
    var cajas = parseInt(icono.attr("data-cajas")) || 1;
    return { TEXTO: (cajas > 1 && icono.attr("data-etiqueta")) ? icono.attr("data-etiqueta") : "Caja " + numero_caja, VARIAS: (cajas > 1) };
}

function sel_guia_guardar_caja(d, codigo_guia, numero_guia) {
    var url = "funciones_ajax.php?funcion=asignar_guia_caja_dsft" +
        "&parametro1=" + d.codigo_ff +
        "&parametro2=" + d.numero_caja +
        "&parametro3=" + codigo_guia +
        "&parametro4=" + global_codigo_usuario;
    $.get(url, function(data) {
        if (data != "OK") {
            messageBox(data);
            return;
        }
        // #089: una caja con rango ("Cajas 6 a 9") recibe la guia completa.
        var caja = etiqueta_caja_dsft(d.codigo_ff, d.numero_caja);
        if (codigo_guia > 0)
            aviso_breve(caja.TEXTO + (caja.VARIAS ? " asignadas a la guía " : " asignada a la guía ") + escapar_html_dsft(numero_guia), d.origen);
        else
            aviso_breve(caja.TEXTO + " sin guía", d.origen);
        sel_guia_refrescar({
            accion: "asignar",
            nivel: d.nivel,
            codigo_ff: d.codigo_ff,
            consolidado: d.consolidado
        });
    });
}

function sel_guia_guardar_masivo(d, codigo_guia, numero_guia) {
    if (d.nivel != "factura" && d.nivel != "consolidado")
        return;

    var url = "";
    if (d.nivel == "factura") {
        url = "funciones_ajax.php?funcion=asignar_guia_factura_dsft" +
            "&parametro1=" + d.codigo_ff +
            "&parametro2=" + codigo_guia +
            "&parametro3=" + global_codigo_usuario;
    } else {
        url = "funciones_ajax.php?funcion=asignar_guia_consolidado_cajas_dsft" +
            "&parametro1=" + d.consolidado +
            "&parametro2=" + codigo_guia +
            "&parametro3=" + global_codigo_usuario;
    }

    $("#id_espera").show();
    $.get(url, function(data) {
        $("#id_espera").hide();
        if (data != "OK") {
            messageBox(data);
            return;
        }
        if (d.nivel == "factura") {
            aviso_breve((codigo_guia > 0) ? "Factura asignada a la guía " + escapar_html_dsft(numero_guia) :
                "Guía quitada de la factura", d.origen);
            sel_guia_refrescar({
                accion: "asignar",
                nivel: d.nivel,
                codigo_ff: d.codigo_ff,
                consolidado: d.consolidado
            });
            return;
        }
        aviso_breve((codigo_guia > 0) ? "Consolidado asignado a la guía " + escapar_html_dsft(numero_guia) :
            "Guía quitada de todas las cajas", d.origen);
        sel_guia_refrescar({
            accion: "asignar",
            nivel: d.nivel,
            codigo_ff: d.codigo_ff,
            consolidado: d.consolidado
        });
    });
}

// ----- Quitar UNA guia (basurero de su linea), en factura o consolidado -----
// Solo pierden la guia las cajas que tienen ESA guia; las demas no se tocan.
// En el nivel caja el basurero llama a sel_guia_asignar(0), como QUITAR GUÍA.
//   cajas: cuantas cajas del nivel la tienen (lo calcula el servidor al
//   dibujar el selector), para el texto del SI / NO.
function sel_guia_quitar_una(codigo_guia, numero_guia, cajas) {
    $("#id_dialog_selector_guias").dialog("close");

    // El destino se congela aca, igual que en sel_guia_asignar.
    var d = {
        nivel: sel_nivel,
        codigo_ff: sel_codigo_ff,
        numero_caja: sel_numero_caja,
        consolidado: sel_consolidado,
        origen: sel_origen
    };
    if (d.nivel != "factura" && d.nivel != "consolidado")
        return;

    var numero = $("<span>").text(numero_guia).html();
    var texto = (cajas == 1) ?
        "¿Quitar la guía <strong>" + numero + "</strong> de la única caja que la tiene?" :
        "¿Quitar la guía <strong>" + numero + "</strong> de las <strong>" + cajas + "</strong> cajas que la tienen?";
    $("#id_dialog_confirma_factura").html("<p>" + texto + "</p>");
    $("#id_dialog_confirma_factura").dialog({
        modal: true,
        width: 430,
        dialogClass: 'myTitleClass',
        buttons: [{
                text: "SI",
                class: 'cancelButton',
                click: function() {
                    $(this).dialog("close");
                    sel_guia_ejecutar_quitar_una(d, codigo_guia, numero_guia);
                }
            },
            {
                text: "NO",
                click: function() { $(this).dialog("close"); }
            }
        ]
    });
}

function sel_guia_ejecutar_quitar_una(d, codigo_guia, numero_guia) {
    var codigo = (d.nivel == "factura") ? d.codigo_ff : d.consolidado;
    var url = "funciones_ajax.php?funcion=quitar_guia_cajas_dsft" +
        "&parametro1=" + d.nivel +
        "&parametro2=" + codigo +
        "&parametro3=" + codigo_guia;
    $("#id_espera").show();
    $.get(url, function(data) {
        $("#id_espera").hide();
        if (data.substring(0, 2) != "OK") {
            messageBox(data);
            return;
        }
        var partes = data.split("|");
        var cajas = (partes.length > 1) ? parseInt(partes[1]) : 0;
        if (isNaN(cajas))
            cajas = 0;
        aviso_breve("Guía " + escapar_html_dsft(numero_guia) + " quitada de " + ((cajas == 1) ? "1 caja" : cajas + " cajas"), d.origen);
        // Mismo refresco que al asignar: grid o detalle, icon-hash y columna G.
        sel_guia_refrescar({
            accion: "asignar",
            nivel: d.nivel,
            codigo_ff: d.codigo_ff,
            consolidado: d.consolidado
        });
    });
}

// ----- B) TRANSFERIR a otro consolidado -----
// Clic en el encabezado de un consolidado: hay que elegir que pasa con las guias.
function sel_guia_transferir_a(codigo_destino) {
    var d = {
        nivel: sel_nivel,
        codigo_ff: sel_codigo_ff,
        consolidado: sel_consolidado,
        origen: sel_origen
    };
    $("#id_dialog_selector_guias").dialog("close");

    var url = "funciones_ajax.php?funcion=render_confirma_transferencia_dsft" +
        "&parametro1=" + d.nivel +
        "&parametro2=" + d.codigo_ff +
        "&parametro3=" + d.consolidado +
        "&parametro4=" + codigo_destino +
        "&parametro5=0";
    $.get(url, function(texto) {
        $("#id_dialog_confirma_factura").html(texto);
        $("#id_dialog_confirma_factura").dialog({
            modal: true,
            width: 470,
            dialogClass: 'myTitleClass',
            buttons: [{
                    text: "CON LAS MISMAS GUÍAS",
                    class: 'cancelButton',
                    click: function() {
                        $(this).dialog("close");
                        sel_guia_ejecutar_transferencia(d, codigo_destino, "mismas", 0);
                    }
                },
                {
                    text: "SIN GUÍA",
                    class: 'cancelButton',
                    click: function() {
                        $(this).dialog("close");
                        sel_guia_ejecutar_transferencia(d, codigo_destino, "sin_guia", 0);
                    }
                },
                {
                    text: "CANCELAR",
                    click: function() { $(this).dialog("close"); }
                }
            ]
        });
    });
}

// Clic en una guia de otro consolidado: transferir y asignar esa guia.
function sel_guia_transferir_con_guia(codigo_destino, codigo_guia, numero_guia, texto_fecha) {
    var d = {
        nivel: sel_nivel,
        codigo_ff: sel_codigo_ff,
        consolidado: sel_consolidado,
        origen: sel_origen
    };
    $("#id_dialog_selector_guias").dialog("close");

    var url = "funciones_ajax.php?funcion=render_confirma_transferencia_dsft" +
        "&parametro1=" + d.nivel +
        "&parametro2=" + d.codigo_ff +
        "&parametro3=" + d.consolidado +
        "&parametro4=" + codigo_destino +
        "&parametro5=" + codigo_guia;
    $.get(url, function(texto) {
        $("#id_dialog_confirma_factura").html(texto);
        $("#id_dialog_confirma_factura").dialog({
            modal: true,
            width: 470,
            dialogClass: 'myTitleClass',
            buttons: [{
                    text: "SI",
                    class: 'cancelButton',
                    click: function() {
                        $(this).dialog("close");
                        sel_guia_ejecutar_transferencia(d, codigo_destino, "guia", codigo_guia);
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

function sel_guia_ejecutar_transferencia(d, codigo_destino, modo, codigo_guia) {
    var url = "";
    if (d.nivel == "factura") {
        url = "funciones_ajax.php?funcion=transferir_factura_dsft" +
            "&parametro1=" + d.codigo_ff +
            "&parametro2=" + codigo_destino +
            "&parametro3=" + modo +
            "&parametro4=" + codigo_guia +
            "&parametro5=" + global_codigo_usuario;
    } else {
        url = "funciones_ajax.php?funcion=transferir_consolidado_dsft" +
            "&parametro1=" + d.consolidado +
            "&parametro2=" + codigo_destino +
            "&parametro3=" + modo +
            "&parametro4=" + codigo_guia +
            "&parametro5=" + global_codigo_usuario;
    }

    $("#id_espera").show();
    $.get(url, function(data) {
        $("#id_espera").hide();
        if (data.substring(0, 2) != "OK") {
            messageBox(data);
            return;
        }
        var partes = data.split("|");
        var facturas = (partes.length > 1) ? parseInt(partes[1]) : 0;
        if (isNaN(facturas))
            facturas = 0;
        aviso_breve((facturas == 1) ? "Factura transferida al consolidado " + codigo_destino :
            facturas + " facturas transferidas al consolidado " + codigo_destino,
            d.origen);
        sel_guia_refrescar({
            accion: "transferir",
            nivel: d.nivel,
            codigo_ff: d.codigo_ff,
            consolidado: d.consolidado,
            destino: codigo_destino
        });
    });
}

// ===== AYUDA DE LAS CONSOLAS (boton "?") =====
// Abre como dialogo el contenido fijo de un div oculto de la consola. El texto
// vive en la consola que lo usa (un solo lugar); aca solo se muestra, igual en
// todas las pantallas. No toca nada de la pantalla: solo abre el div.
// Si la ayuda no entra en la ventana, el contenido hace scroll dentro del
// dialogo. moveToTop la deja encima de cualquier otro dialogo abierto.
//   id_contenido: id del div oculto con la ayuda (sin #).
//   titulo: titulo del dialogo.
function abrir_ayuda_dsft(id_contenido, titulo) {
    var contenido = $("#" + id_contenido);
    if (contenido.length == 0)
        return;
    var alto_maximo = $(window).height() - 60;
    if (alto_maximo < 250)
        alto_maximo = 250;
    contenido.dialog({
        modal: true,
        width: 560,
        maxHeight: alto_maximo,
        title: titulo,
        dialogClass: 'myTitleClass',
        buttons: [{
            text: "CERRAR",
            class: 'cancelButton',
            click: function() { $(this).dialog("close"); }
        }]
    });
    contenido.dialog("moveToTop");
}
// ============================================================================
// #097: AVISOS Y CONFIRMACIONES SIEMPRE ENCIMA, Y LISTAS DESPLEGABLES (Select2)
// ----------------------------------------------------------------------------
// Vale para todas las consolas que cargan este archivo, sin tocar el messageBox
// de cada una: jQuery UI avisa en el documento cada vez que un dialogo se abre
// ("dialogopen"), y ahi se acomoda.
// PARA VOLVER ATRAS: borrar este bloque completo (hasta el final del archivo).
// ============================================================================

// Un dialogo que se abre con OTRO ya abierto (un aviso, un SI / NO):
//   - queda por encima del que estaba (poner_dialogo_encima_dsft);
//   - no empuja al de abajo: css/dienersoft_comun.css deja los dialogos en el
//     flujo de la pagina (position: relative) y el que se abre movia a los
//     demas; a este se lo saca del flujo y se lo vuelve a centrar;
//   - si habia una lista de Select2 desplegada, se cierra (quedaria encima);
//   - un aviso (#dialog) recibe el foco en su boton: Enter lo cierra.
function acomodar_dialogo_abierto_dsft(contenido) {
    contenido = $(contenido);
    if (!contenido.hasClass("ui-dialog-content"))
        return;
    var dialogo = contenido.dialog("widget");
    cerrar_listas_select2_dsft(dialogo);
    var otros = $(".ui-dialog:visible").not(dialogo);
    if (otros.length == 0)
        return;
    dialogo[0].style.setProperty("position", "absolute", "important");
    contenido.dialog("option", "position", contenido.dialog("option", "position"));
    poner_dialogo_encima_dsft(contenido);
    if (contenido.attr("id") == "dialog")
        dialogo.find(".ui-dialog-buttonpane button").first().trigger("focus");
}

// Cierra las listas de Select2 desplegadas, salvo las que viven dentro del
// dialogo que se indica (el que se acaba de abrir).
function cerrar_listas_select2_dsft(dialogo) {
    $("select.select2-hidden-accessible").each(function() {
        var select = $(this);
        if (dialogo && dialogo.length > 0 && select.closest(dialogo).length > 0)
            return;
        var instancia = select.data("select2");
        if (instancia && instancia.isOpen())
            select.select2("close");
    });
}

$(document).on("dialogopen", function(evento) {
    acomodar_dialogo_abierto_dsft(evento.target);
});

// Al cerrar un dialogo se cierran las listas de Select2 que tenga desplegadas
// (la lista puede estar dibujada en el <body> y quedaria suelta).
$(document).on("dialogbeforeclose", function(evento) {
    $(evento.target).find("select.select2-hidden-accessible").each(function() {
        var instancia = $(this).data("select2");
        if (instancia && instancia.isOpen())
            $(this).select2("close");
    });
});

// Aviso por un campo que falta: muestra el aviso y, al cerrarlo, devuelve el
// foco a ese campo (si es un Select2, a su caja). messageBox es el de cada
// consola.
//   campo: selector o elemento del campo que falta.
function aviso_campo_dsft(texto, campo) {
    messageBox(texto);
    $("#dialog").off("dialogclose.aviso_campo").one("dialogclose.aviso_campo", function() {
        enfocar_campo_dsft(campo);
    });
}

function enfocar_campo_dsft(campo) {
    campo = $(campo).first();
    if (campo.length == 0)
        return;
    if (campo.hasClass("select2-hidden-accessible"))
        campo.next(".select2-container").find(".select2-selection").trigger("focus");
    else
        campo.trigger("focus");
}

// ----------------------------------------------------------------------------
// Select2 dentro de un dialogo de jQuery UI. Un dialogo modal devuelve el foco
// a si mismo cuando algo de afuera lo recibe; la lista de Select2 se dibuja en
// el <body> (para que el borde del dialogo no la corte) y su buscador quedaba
// sin poder recibir el foco. Se le dice a jQuery UI que la lista de Select2 es
// parte permitida, como hace con su propio calendario.
// ----------------------------------------------------------------------------
// Se cambia solo ese metodo del dialogo, sin volver a definir el widget
// (redefinirlo con $.widget le quitaba el dialogClass a todos los dialogos:
// los titulos perdian su color).
if ($.ui && $.ui.dialog && $.ui.dialog.prototype._allowInteraction) {
    var global_allow_interaction_dialogo_dsft = $.ui.dialog.prototype._allowInteraction;
    $.ui.dialog.prototype._allowInteraction = function(evento) {
        if ($(evento.target).closest(".select2-container, .select2-dropdown, .flatpickr-calendar").length > 0)
            return true;
        return global_allow_interaction_dialogo_dsft.call(this, evento);
    };
}

// ----------------------------------------------------------------------------
// Lista desplegable ancha (#097, puntos 4 y 4.1). Para los Select2 marcados con
// lista_ancha_dsft(): la lista toma el ancho del nombre mas largo (minimo 260,
// maximo 420 px; el campo cerrado no cambia), cada opcion en un renglon (si no
// cabe, "..." y el nombre completo en el title), letra de 12 px, unas 12
// opciones a la vista, buscador a todo el ancho, por encima de los dialogos y,
// si no cabe hacia la derecha, alineada al borde derecho del campo.
// Las reglas van en una hoja propia que solo alcanza a las listas marcadas
// (clase lista_ancha_dsft): el CSS global no se toca.
// ----------------------------------------------------------------------------
var global_estilo_lista_ancha_dsft = false;

function estilo_lista_ancha_dsft() {
    if (global_estilo_lista_ancha_dsft)
        return;
    global_estilo_lista_ancha_dsft = true;
    var reglas = "" +
        ".select2-dropdown.lista_ancha_dsft { min-width: 260px !important; max-width: 420px !important; box-sizing: border-box; }" +
        ".select2-dropdown.lista_ancha_dsft .select2-results__option { font-size: 12px !important; line-height: 16px !important; padding: 3px 8px !important; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }" +
        ".select2-dropdown.lista_ancha_dsft .select2-results > .select2-results__options { max-height: 268px !important; }" +
        ".select2-dropdown.lista_ancha_dsft .select2-search--dropdown { padding: 4px; }" +
        ".select2-dropdown.lista_ancha_dsft .select2-search--dropdown .select2-search__field { width: 100% !important; box-sizing: border-box !important; font-size: 12px !important; height: 26px !important; min-height: 0 !important; padding: 2px 6px !important; margin: 0 !important; }";
    $("<style id='id_estilo_lista_ancha_dsft'></style>").text(reglas).appendTo("head");
}

// Marca uno o varios Select2 ya creados para que su lista sea la ancha.
function lista_ancha_dsft(selector) {
    estilo_lista_ancha_dsft();
    $(selector).attr("data-lista-ancha", "1");
}

// Acomoda la lista recien desplegada de un Select2 marcado.
function acomodar_lista_ancha_dsft(select) {
    var instancia = select.data("select2");
    if (!instancia || !instancia.$dropdown)
        return;
    var lista = instancia.$dropdown.find(".select2-dropdown").first();
    var contenedor = instancia.$dropdown;
    var campo = instancia.$container;
    if (lista.length == 0)
        return;
    lista.addClass("lista_ancha_dsft");
    // Select2 le pone a la lista el ancho del campo: aqui manda el contenido.
    lista[0].style.setProperty("width", "max-content", "important");
    lista[0].style.setProperty("margin-left", "0px", "important");
    // Por encima de cualquier dialogo abierto.
    var maximo = 1051;
    $(".ui-dialog:visible").each(function() {
        var z = parseInt($(this).css("z-index"), 10);
        if (!isNaN(z) && z + 2 > maximo)
            maximo = z + 2;
    });
    contenedor[0].style.setProperty("z-index", String(maximo), "important");
    // Lista que se dibuja DENTRO de un dialogo (dropdownParent): el dialogo
    // la recortaba en su borde (dienersoft_comun.css le pone overflow hidden).
    // Se la deja salir; al contenido solo si no tiene desplazamiento propio.
    var dialogo = contenedor.closest(".ui-dialog");
    if (dialogo.length > 0) {
        dialogo[0].style.setProperty("overflow", "visible", "important");
        var contenido = dialogo.children(".ui-dialog-content").first();
        if (contenido.length > 0 && contenido[0].scrollHeight <= contenido[0].clientHeight + 1)
            contenido[0].style.setProperty("overflow", "visible", "important");
    }
    // Si no cabe hacia la derecha, se alinea al borde derecho del campo.
    var caja_campo = campo[0].getBoundingClientRect();
    var ancho = lista.outerWidth();
    if (caja_campo.left + ancho > $(window).width() - 4 && caja_campo.right - ancho >= 0)
        lista[0].style.setProperty("margin-left", Math.round(caja_campo.width - ancho) + "px", "important");
}

$(document).on("select2:open", "select[data-lista-ancha='1']", function() {
    var select = $(this);
    acomodar_lista_ancha_dsft(select);
    // Select2 vuelve a ubicar la lista al terminar de abrirla y al filtrar.
    setTimeout(function() {
        acomodar_lista_ancha_dsft(select);
        var instancia = select.data("select2");
        if (instancia && instancia.$dropdown)
            instancia.$dropdown.find(".select2-search__field").trigger("focus");
    }, 0);
});

// El nombre completo en el title de la opcion que no cabe.
$(document).on("mouseenter", ".select2-dropdown.lista_ancha_dsft .select2-results__option", function() {
    if (this.scrollWidth > this.clientWidth)
        this.title = $(this).text();
    else if (this.title)
        this.removeAttribute("title");
});

// ============================================================================
// #099: TRAZABILIDAD (un solo dialogo para todas las consolas)
// ----------------------------------------------------------------------------
// Pide al servidor la tablita de un elemento (muestra_trazabilidad, en
// funciones_v2.php) y la muestra en un dialogo de unos 760 px con CERRAR. El
// servidor ya devuelve todo el texto escapado: aca no se arma nada. El div del
// dialogo se crea la primera vez (ninguna consola tiene que traerlo).
//   elemento: CONSOLIDADO, FACTURA, CLIENTE, MARCACION, TRUCK, PROVEEDOR,
//             INVOICE, CORREO, CUENTA, TIPOCOBRO o TIPOPRODUCTO.
//   codigo:   el codigo del elemento.
//   clase:    solo para CUENTA: CLIENTE, FINCA o COMISIONISTA.
// PARA VOLVER ATRAS: borrar este bloque completo (hasta el final del archivo).
// ============================================================================
// #103 (punto 9): el tamano del dialogo de trazabilidad: llena la pantalla
// (cerca del 96 % del ancho y del 92 % del alto de la ventana). La tabla se
// desplaza por dentro del dialogo, con su encabezado fijo.
function medidas_trazabilidad_dsft() {
    var ancho = Math.round($(window).width() * 0.96);
    var alto = Math.round($(window).height() * 0.92);
    if (ancho < 320)
        ancho = 320;
    if (alto < 250)
        alto = 250;
    return { ancho: ancho, alto: alto };
}

function abrir_trazabilidad_dsft(elemento, codigo, clase) {
    codigo = parseInt(codigo, 10);
    if (isNaN(codigo) || codigo <= 0)
        return;
    var contenido = $("#id_dialog_trazabilidad_dsft");
    if (contenido.length == 0) {
        contenido = $('<div id="id_dialog_trazabilidad_dsft" style="display:none;"></div>');
        $("body").append(contenido);
    }
    var url = "funciones_ajax.php?funcion=muestra_trazabilidad" +
        "&parametro1=" + encodeURIComponent(elemento) +
        "&parametro2=" + codigo +
        "&parametro3=" + encodeURIComponent((clase === null || clase === undefined) ? "" : clase);
    $("#id_espera").show();
    $.get(url, function(data) {
        $("#id_espera").hide();
        var medidas = medidas_trazabilidad_dsft();
        contenido.html(data);
        contenido.dialog({
            modal: true,
            width: medidas.ancho,
            height: medidas.alto,
            title: "Trazabilidad",
            dialogClass: 'myTitleClass',
            buttons: [{
                text: "CERRAR",
                class: 'cancelButton',
                click: function() { $(this).dialog("close"); }
            }]
        });
        // El encabezado de la tabla queda fijo contra el borde de arriba: sin
        // este margen interior en cero, las filas asomarian por encima de el.
        // Y la tabla se desplaza dentro del dialogo. Las dos cosas con
        // prioridad: hay consolas con reglas "!important" para sus dialogos.
        contenido[0].style.setProperty("padding-top", "0", "important");
        contenido[0].style.setProperty("overflow-y", "auto", "important");
        contenido[0].style.setProperty("overflow-x", "auto", "important");
        contenido.scrollTop(0);
    }).fail(function() {
        $("#id_espera").hide();
        if (typeof messageBox == "function")
            messageBox("No se pudo cargar la trazabilidad");
    });
}

// #103 (punto 9): si la ventana cambia de tamano con el dialogo abierto, el
// dialogo se adapta.
$(window).on("resize", function() {
    var contenido = $("#id_dialog_trazabilidad_dsft");
    if (contenido.length == 0 || !contenido.hasClass("ui-dialog-content") || !contenido.dialog("isOpen"))
        return;
    var medidas = medidas_trazabilidad_dsft();
    contenido.dialog("option", "width", medidas.ancho);
    contenido.dialog("option", "height", medidas.alto);
});

// #104 (A8): en la trazabilidad, la lista de alertas de un evento muestra 10 y
// el enlace "ver las N": el clic despliega el resto ahi mismo.
$(document).on("click", ".ver_alertas_trazabilidad", function(evento) {
    evento.preventDefault();
    evento.stopPropagation();
    var caja = $(this).closest(".alertas_trazabilidad");
    caja.find(".alerta_trazabilidad_resto").show();
    $(this).remove();
});

// #104 (A7): el icono de trazabilidad que va junto a la etiqueta EN BALANCE (de
// una factura de finca o del invoice): un dialogo del mismo estilo que la
// trazabilidad comun con cuando y quien transmitio y, si hay cambios, que
// cambio (el valor de antes y el de ahora). tipo: FACTURA o INVOICE.
function abrir_balance_documento_dsft(tipo, codigo) {
    codigo = parseInt(codigo, 10);
    if (isNaN(codigo) || codigo <= 0)
        return;
    var contenido = $("#id_dialog_balance_documento_dsft");
    if (contenido.length == 0) {
        contenido = $('<div id="id_dialog_balance_documento_dsft" style="display:none;"></div>');
        $("body").append(contenido);
    }
    var url = "funciones_ajax.php?funcion=detalle_balance_documento_dsft" +
        "&parametro1=" + encodeURIComponent(tipo) +
        "&parametro2=" + codigo;
    $("#id_espera").show();
    $.get(url, function(data) {
        $("#id_espera").hide();
        var respuesta = null;
        try {
            respuesta = JSON.parse(data);
        } catch (error) {
            respuesta = null;
        }
        if (!respuesta || respuesta.ERROR || !respuesta.HTML) {
            if (typeof messageBox == "function")
                messageBox(escapar_html_dsft((respuesta && respuesta.ERROR) ? respuesta.ERROR : "No se pudo cargar el detalle del balance"));
            return;
        }
        // El HTML viene armado y escapado por el servidor.
        contenido.html(respuesta.HTML);
        contenido.dialog({
            modal: true,
            width: Math.min(760, Math.round($(window).width() * 0.96)),
            title: respuesta.TITULO || "Trazabilidad del balance",
            dialogClass: 'myTitleClass',
            buttons: [{
                text: "CERRAR",
                class: 'cancelButton',
                click: function() { $(this).dialog("close"); }
            }]
        });
        if (typeof poner_dialogo_encima_dsft == "function")
            poner_dialogo_encima_dsft(contenido);
    }).fail(function() {
        $("#id_espera").hide();
        if (typeof messageBox == "function")
            messageBox("No se pudo cargar el detalle del balance");
    });
}

$(document).on("click", ".icono_balance_documento", function(evento) {
    evento.preventDefault();
    evento.stopPropagation();
    abrir_balance_documento_dsft($(this).attr("data-tipo"), $(this).attr("data-codigo"));
});

// Los iconos de trazabilidad que el servidor dibuja dentro de un listado
// llevan sus datos en data-: asi no hay texto dentro de un onclick.
$(document).on("click", ".icono_trazabilidad_dsft", function(evento) {
    evento.preventDefault();
    evento.stopPropagation();
    abrir_trazabilidad_dsft($(this).attr("data-elemento"), $(this).attr("data-codigo"), $(this).attr("data-clase"));
});

// =====================================================================
// #108: FORMATO UNICO DE LOS NUMEROS
// =====================================================================
// Todo numero que las consolas muestran sale sin separador de miles y con
// punto decimal: 1250.50, 18550, 700.00 (igual que numero_dsft en el
// servidor). decimales es la cantidad de decimales del dato (2 si no se
// indica; 0 para los enteros). Lo que no es un numero sale como 0.
function formato_numero_dsft(valor, decimales) {
    var numero = parseFloat(valor);
    if (isNaN(numero)) {
        numero = 0;
    }
    decimales = parseInt(decimales, 10);
    if (isNaN(decimales) || decimales < 0) {
        decimales = 2;
    }
    // El mismo redondeo que tenian las consolas (toLocaleString), sin agrupar.
    return numero.toLocaleString("en-US", { minimumFractionDigits: decimales, maximumFractionDigits: decimales, useGrouping: false });
}

// =====================================================================
// #110 (parte C): TECLAS EN LOS DIALOGOS DE CONFIRMACION Y DE AVISO
// =====================================================================
// Un solo manejador de teclado para todas las consolas, que mira el dialogo
// de jQuery UI que esta ENCIMA y a la vista (con dos abiertos responde solo
// el de arriba):
//   - Dialogo con los botones SI y NO (solo ese par; "SI", "Si" o con tilde):
//     la tecla S hace lo mismo que el clic en SI y la N que el clic en NO,
//     mayuscula o minuscula, sin Ctrl, Alt ni Cmd. Enter NO confirma (un Enter
//     de mas no confirma algo sin querer). Escape cierra como siempre.
//   - Dialogo con UN solo boton (ACEPTAR, CERRAR, OK...): Enter hace lo mismo
//     que el clic en ese boton, este donde este el foco: en el boton, en el
//     cuerpo del dialogo o en la pagina de atras (antes solo funcionaba si el
//     foco habia quedado justo en el boton).
// No interviene cuando el cursor esta en un campo para escribir (input,
// textarea, select: ahi S, N y Enter hacen lo de siempre), cuando el foco esta
// en otro control del contenido del dialogo (un boton o un enlace propio: Enter
// lo acciona a el), con una lista de Select2 o un calendario desplegados, ni
// cuando no hay ningun dialogo abierto (la grilla, el buscador y los Select2 de
// la pagina no cambian).
// En el boton queda subrayada la letra y un title ("Tecla S", "Tecla N",
// "Tecla Enter").

// El dialogo de jQuery UI que esta encima de los demas (o null).
function dialogo_de_arriba_dsft() {
    var arriba = null;
    var mayor = -1;
    $(".ui-dialog:visible").each(function() {
        var z = parseInt($(this).css("z-index"), 10);
        if (isNaN(z)) {
            z = 0;
        }
        if (z >= mayor) {
            mayor = z;
            arriba = $(this);
        }
    });
    return arriba;
}

// El rotulo de un boton, en mayusculas y sin tilde ("Sí" -> "SI").
function rotulo_boton_dsft(boton) {
    return $.trim($(boton).text()).toUpperCase().replace(/\u00cd/g, "I");
}

// Los botones de la barra de botones de un dialogo que se pueden pulsar.
function botones_dialogo_dsft(dialogo) {
    return dialogo.find(".ui-dialog-buttonpane button:visible").filter(function() {
        return !this.disabled;
    });
}

// Que clase de dialogo es por sus botones: {clase: "SINO", si, no},
// {clase: "UNO", boton} o {clase: ""}.
function clase_dialogo_dsft(dialogo) {
    var botones = botones_dialogo_dsft(dialogo);
    if (botones.length == 1) {
        return {clase: "UNO", boton: botones.eq(0)};
    }
    if (botones.length == 2) {
        var primero = rotulo_boton_dsft(botones[0]);
        var segundo = rotulo_boton_dsft(botones[1]);
        if (primero == "SI" && segundo == "NO") {
            return {clase: "SINO", si: botones.eq(0), no: botones.eq(1)};
        }
        if (primero == "NO" && segundo == "SI") {
            return {clase: "SINO", si: botones.eq(1), no: botones.eq(0)};
        }
    }
    return {clase: ""};
}

// Si el elemento es un campo para escribir o elegir.
function es_campo_de_texto_dsft(elemento) {
    if (!elemento || !elemento.tagName) {
        return false;
    }
    var nombre = elemento.tagName.toUpperCase();
    if (nombre == "TEXTAREA" || nombre == "SELECT" || elemento.isContentEditable) {
        return true;
    }
    if (nombre != "INPUT") {
        return false;
    }
    var tipo = String(elemento.type || "text").toLowerCase();
    return (tipo != "checkbox" && tipo != "radio" && tipo != "button" && tipo != "submit" && tipo != "reset" && tipo != "image" && tipo != "file");
}

// Subraya la letra y pone el title de la tecla en un boton (una sola vez).
function marca_tecla_boton_dsft(boton, letras, titulo) {
    boton = $(boton);
    if (boton.attr("data-tecla-dsft") == titulo) {
        return;
    }
    boton.attr("data-tecla-dsft", titulo);
    if (!boton.attr("title")) {
        boton.attr("title", titulo);
    }
    if (letras <= 0) {
        return;
    }
    var destino = boton.find(".ui-button-text").length > 0 ? boton.find(".ui-button-text").first() : boton;
    if (destino.children().length > 0) {
        return;
    }
    var texto = destino.text();
    var inicio = texto.search(/\S/);
    if (inicio < 0) {
        return;
    }
    destino.html(escapar_html_dsft(texto.substring(0, inicio)) + "<u>" + escapar_html_dsft(texto.substring(inicio, inicio + letras)) + "</u>" + escapar_html_dsft(texto.substring(inicio + letras)));
}

// Deja a la vista, en los botones del dialogo de arriba, la tecla de cada uno.
function marca_teclas_dialogo_dsft(dialogo) {
    if (!dialogo || dialogo.length == 0) {
        return;
    }
    var clase = clase_dialogo_dsft(dialogo);
    if (clase.clase == "SINO") {
        marca_tecla_boton_dsft(clase.si, 1, "Tecla S");
        marca_tecla_boton_dsft(clase.no, 1, "Tecla N");
    }
    if (clase.clase == "UNO") {
        marca_tecla_boton_dsft(clase.boton, 0, "Tecla Enter");
    }
}

function tecla_dialogo_dsft(evento) {
    if (evento.defaultPrevented || evento.ctrlKey || evento.altKey || evento.metaKey || evento.isComposing) {
        return;
    }
    var tecla = String(evento.key || "");
    var letra = (tecla.length == 1) ? tecla.toUpperCase() : "";
    var es_enter = (tecla == "Enter");
    if (!es_enter && letra != "S" && letra != "N") {
        return;
    }
    if (typeof $ != "function") {
        return;
    }
    var dialogo = dialogo_de_arriba_dsft();
    if (!dialogo) {
        return;
    }
    // Con una lista de Select2 o un calendario desplegados, las teclas son de ellos.
    if ($(".select2-container--open").length > 0 || $(".flatpickr-calendar.open").length > 0) {
        return;
    }
    var clase = clase_dialogo_dsft(dialogo);
    if (clase.clase == "") {
        return;
    }
    var objetivo = evento.target;
    // En un campo para escribir, las teclas escriben (y Enter hace lo suyo).
    if (es_campo_de_texto_dsft(objetivo)) {
        return;
    }
    // El foco en otro control del contenido del dialogo (un boton o un enlace
    // propio): Enter es de ese control.
    var en_contenido = (objetivo && $(objetivo).closest(".ui-dialog-content").length > 0 && $(objetivo).closest(".ui-dialog")[0] === dialogo[0]);
    var es_control = (objetivo && objetivo.tagName && /^(BUTTON|A)$/i.test(objetivo.tagName));
    if (clase.clase == "SINO") {
        evento.preventDefault();
        evento.stopPropagation();
        if (es_enter) {
            return;
        }
        if (letra == "S") {
            clase.si[0].click();
        } else {
            clase.no[0].click();
        }
        return;
    }
    if (clase.clase == "UNO" && es_enter) {
        if (en_contenido && es_control) {
            return;
        }
        evento.preventDefault();
        evento.stopPropagation();
        clase.boton[0].click();
    }
}

if (!window.global_teclas_dialogo_dsft) {
    window.global_teclas_dialogo_dsft = 1;
    // En captura: antes que los manejadores de cada consola y que el del propio boton.
    document.addEventListener("keydown", tecla_dialogo_dsft, true);
    // Al abrirse un dialogo (y al recibir el foco) se marcan las teclas de sus botones.
    $(document).on("dialogopen dialogfocus", function(evento) {
        var contenido = $(evento.target);
        if (contenido.hasClass("ui-dialog-content")) {
            marca_teclas_dialogo_dsft(contenido.closest(".ui-dialog"));
        }
    });
}
